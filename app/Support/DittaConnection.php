<?php

namespace knet\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;

/*
|--------------------------------------------------------------------------
| knet\Support\DittaConnection
|--------------------------------------------------------------------------
|
| Risolve la connessione al DB PostgreSQL dell'ERP Arca in base alla ditta
| dell'utente autenticato (`users.ditta` → it/fr/es).
|
| Sostituisce, SOLO per i modelli ArcaModels, il vecchio pattern
| `$this->setConnection(RedisUser::get('ditta_DB'))` che puntava alle copie
| MySQL dell'ERP. I WebModels continuano a usare RedisUser.
|
*/

class DittaConnection
{
    /**
     * Nome della connessione ERP per la ditta dell'utente dato
     * (default: utente autenticato). Senza utente usa il fallback.
     */
    public static function forUser(?Authenticatable $user = null): string
    {
        if ($user === null) {
            $user = Auth::user();
        }

        if ($user === null) {
            return (string) config('knet.fallback_connection', 'arca_it');
        }

        $connections = (array) config('knet.ditta_connections', []);
        $ditta = (string) ($user->ditta ?? '');

        if ($ditta === '' || ! isset($connections[$ditta])) {
            abort(412, "Ditta '{$ditta}' non configurata in knet.ditta_connections.");
        }

        return (string) $connections[$ditta];
    }
}
