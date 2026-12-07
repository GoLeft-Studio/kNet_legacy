<?php

namespace knet\ArcaModels;

use Illuminate\Database\Eloquent\Model;
use knet\Support\DittaConnection;
use knet\Support\UsesCrossConnectionBuilder;

/*
|--------------------------------------------------------------------------
| knet\ArcaModels\BaseArcaModel
|--------------------------------------------------------------------------
|
| Classe base per i modelli ERP (ArcaModels). Mirror di App\Arca\BaseArcaModel
| di kNet2.
|
| - I modelli Arca NON hanno migration: puntano direttamente al DB PostgreSQL
|   dell'ERP, risolto per-ditta dall'utente autenticato.
| - Nessun timestamp (public $timestamps = false).
| - Lettura: il DB ERP è SOLO LETTURA (config knet.arca_read_only): i tentativi
|   di scrittura lanciano eccezione.
|
*/

abstract class BaseArcaModel extends Model
{
    use UsesCrossConnectionBuilder;

    public $timestamps = false;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        // Connessione ERP per-ditta (sostituisce RedisUser::get('ditta_DB'))
        $this->setConnection(DittaConnection::forUser());
    }

    protected static function boot()
    {
        parent::boot();

        if (! (bool) config('knet.arca_read_only', true)) {
            return;
        }

        static::saving(function (Model $model) {
            throw new \RuntimeException(static::class.' è read-only: il DB ERP è gestito dalla sincronizzazione aziendale.');
        });

        static::deleting(function (Model $model) {
            throw new \RuntimeException(static::class.' è read-only: il DB ERP è gestito dalla sincronizzazione aziendale.');
        });
    }
}
