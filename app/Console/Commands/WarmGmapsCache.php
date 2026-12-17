<?php

namespace knet\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use knet\WebModels\wVisit;

/**
 * Precarica la cache di geocoding/directions usata dai report visite.
 *
 * Perché serve: VisitController::mapVisitWithDistance chiama Google una volta
 * per ogni indirizzo distinto (geocoding) e una per ogni tratta (directions).
 * A cache fredda un report annuale di un relatore fa ~850 chiamate e impiega
 * ~90s; nginx-proxy-manager chiude la connessione a 60s (proxy_read_timeout)
 * e l'utente vede HTTP 504. Dopo il warm-up lo stesso report si apre in <1s.
 *
 * Uso:
 *   php artisan visit:warm-gmaps-cache                 # tutte le ditte, ultimi 12 mesi
 *   php artisan visit:warm-gmaps-cache --from=2024-01-01
 *   php artisan visit:warm-gmaps-cache --ditta=es      # una sola ditta
 *   php artisan visit:warm-gmaps-cache --user=4998     # un solo relatore (id)
 *
 * Nota: i WebModels leggono la connessione da RedisUser, che dipende
 * dall'utente autenticato. Il comando quindi impersona un admin per ogni
 * ditta (o l'utente indicato con --user) prima di leggere w_visite.
 */
class WarmGmapsCache extends Command
{
    protected $signature = 'visit:warm-gmaps-cache
                            {--from= : Data di inizio (Y-m-d), default: 12 mesi fa}
                            {--ditta= : Solo una ditta (it|es|fr)}
                            {--user= : Solo un relatore (id)}';

    protected $description = 'Precarica la cache Google Maps (geocoding + directions) usata dai report visite';

    public function handle()
    {
        $from = $this->option('from')
            ? \Carbon\Carbon::parse($this->option('from'))
            : \Carbon\Carbon::now()->subYear();
        $to = \Carbon\Carbon::now();
        $cacheDays = (int) (config('googlemaps.cache_ttl', 15552000) / 86400);

        if (!config('googlemaps.key')) {
            $this->error('GOOGLE_API_KEY non impostata: le chiamate a Google fallirebbero.');
            return 1;
        }

        // utenti da impersonare: uno per ditta (admin) oppure quello richiesto
        if ($userId = $this->option('user')) {
            $users = \knet\User::where('id', $userId)->get();
            if ($users->isEmpty()) {
                $this->error('Utente ' . $userId . ' non trovato.');
                return 1;
            }
        } else {
            $ditte = $this->option('ditta') ? [$this->option('ditta')] : ['it', 'es', 'fr'];
            $users = collect();
            foreach ($ditte as $ditta) {
                $admin = \knet\User::where('ditta', $ditta)
                    ->whereHas('roles', function ($q) {
                        $q->where('name', 'admin');
                    })->first();
                if ($admin) {
                    $users->push($admin);
                } else {
                    $this->warn('Nessun admin per la ditta ' . $ditta . ': saltata.');
                }
            }
        }

        foreach ($users as $user) {
            $this->login($user);
            $dittaDb = Redis::hget('user_config:' . $user->id, 'ditta_DB');
            $this->line('');
            $this->info(sprintf('=== %s (%s, utente %d) ===', $user->name, $dittaDb, $user->id));

            $visits = wVisit::select('*')
                ->addSelect(DB::raw('CONCAT(YEAR(data),"/",LPAD(DATE_FORMAT(data, "%v"),2,"0")) as periodo'))
                ->addSelect(DB::raw('LPAD(DATE_FORMAT(data, "%d"),3,"0") as giorno'))
                ->addSelect(DB::raw('IF(ISNULL(codicecf), "PC", IF(LEFT(codicecf, 1)="C", "C", "F")) as tipologia'))
                ->whereBetween('data', [$from, $to])
                ->with(['client', 'rubri', 'supplier', 'user'])
                ->orderBy('user_id', 'desc')->orderBy('data', 'desc')->orderBy('id', 'desc')
                ->get();

            if (!$visits->count()) {
                $this->warn('Nessuna visita nel periodo: nulla da precaricare.');
                continue;
            }

            $this->line(sprintf(
                '%d visite (%s → %s), stima %d chiamate Google non ancora in cache...',
                $visits->count(),
                $from->format('Y-m-d'),
                $to->format('Y-m-d'),
                $this->estimateCalls($visits)
            ));

            $start = microtime(true);
            $mapped = (new \knet\Http\Controllers\VisitController())->mapVisitWithDistance($visits);
            $elapsed = microtime(true) - $start;

            $n = 0;
            $withDistance = 0;
            foreach ($mapped as $groupUser) {
                foreach ($groupUser as $groupPeriodo) {
                    foreach ($groupPeriodo as $visite) {
                        foreach ($visite as $item) {
                            $n++;
                            if ($item['distanceKm'] > 0) {
                                $withDistance++;
                            }
                        }
                    }
                }
            }

            $this->info(sprintf('Fatto: %d visite mappate (%d con distanza) in %.1fs.', $n, $withDistance, $elapsed));
        }

        $this->line('');
        $this->info('Cache valida per ' . $cacheDays . ' giorni (config googlemaps.cache_ttl).');
        return 0;
    }

    /**
     * Conta geocoding per indirizzo distinto + directions per tratta distinta:
     * è il numero di chiamate che verrebbero fatte a cache fredda.
     */
    protected function estimateCalls($visits)
    {
        $addresses = [];
        $pairs = [];
        foreach ($visits->groupBy('user_id') as $groupUser) {
            foreach ($groupUser->sortBy('data')->groupBy(function ($v) {
                return $v->data->format('Y-m-d');
            }) as $groupDay) {
                $prev = null;
                foreach ($groupDay->sortBy('id') as $visit) {
                    $contact = $visit->tipologia == 'PC' ? $visit->rubri
                        : ($visit->tipologia == 'C' ? $visit->client : $visit->supplier);
                    $address = $contact
                        ? trim($contact->localita . ',' . $contact->cap . ',' . $contact->prov . ',' . $contact->codnazione)
                        : '';
                    if ($address !== '' && $address !== ',,,') {
                        $addresses[$address] = true;
                        if ($prev) {
                            $pairs[$prev . '|' . $address] = true;
                        }
                        $prev = $address;
                    }
                }
            }
        }
        return count($addresses) + count($pairs);
    }

    /**
     * Impersona l'utente: RedisUser (letto dai WebModels) dipende da Auth.
     */
    protected function login($user)
    {
        Auth::login($user);
        $connection = [
            'it' => env('DB_CNCT_IT', 'kNet_it'),
            'es' => env('DB_CNCT_ES', 'kNet_es'),
            'fr' => env('DB_CNCT_FR', 'kNet_fr'),
        ][$user->ditta] ?? 'kNet_' . $user->ditta;

        Redis::hmset('user_config:' . $user->id, [
            'ditta_DB' => $connection,
            'location' => (string) $user->ditta,
            'role' => optional($user->roles()->first())->name ?? 'admin',
            'codag' => (string) $user->codag,
            'codcli' => (string) $user->codcli,
            'codforn' => (string) $user->codfor,
            'lang' => (string) $user->lang,
            'isActive' => (bool) $user->isActive,
        ]);
        Redis::expire('user_config:' . $user->id, 1800);
    }
}
