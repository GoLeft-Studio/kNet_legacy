<?php

/*
|--------------------------------------------------------------------------
| Configurazione specifica kNet (legacy)
|--------------------------------------------------------------------------
|
| Mirror della configurazione di kNet2 (config/knet2.php) per l'accesso al
| DB PostgreSQL dell'ERP Arca. I modelli in App\ArcaModels leggono da queste
| connessioni (vedi knet\ArcaModels\BaseArcaModel + knet\Support\DittaConnection).
|
| ATTENZIONE: i WebModels e il resto del legacy continuano a usare
| RedisUser::get('ditta_DB') e le connessioni MySQL (kNet, kNet_it, ...).
|
*/

return [

    /*
    |----------------------------------------------------------------------
    | Mapping ditta → connessione ERP Arca (sola lettura)
    |----------------------------------------------------------------------
    | La chiave è il valore della colonna `users.ditta`, il valore è il nome
    | della connessione definita in config/database.php.
    */
    'ditta_connections' => [
        'it' => 'arca_it',
        'fr' => 'arca_fr',
        'es' => 'arca_es',
    ],

    /*
    |----------------------------------------------------------------------
    | Connessione ERP di fallback
    |----------------------------------------------------------------------
    | Usata quando nessun utente è autenticato (comandi console, queue worker).
    */
    'fallback_connection' => env('ARCA_FALLBACK_CONNECTION', 'arca_it'),

    /*
    |----------------------------------------------------------------------
    | DB ERP in sola lettura
    |----------------------------------------------------------------------
    | L'ERP è gestito dalla sincronizzazione aziendale: i tentativi di
    | scrittura dai modelli ArcaModels vengono bloccati (saving/deleting).
    | Impostare a false SOLO per manutenzione straordinaria.
    */
    'arca_read_only' => env('KNET_ARCA_READ_ONLY', true),

];
