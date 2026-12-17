<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for all database work. Of course
    | you may use many connections at once using the Database library.
    |
    */

    'default' => env('DB_CNCT_DEFAULT', 'kNet'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Here are each of the database connections setup for your application.
    | Of course, examples of configuring each database platform that is
    | supported by Laravel is shown below to make development simple.
    |
    |
    | All database work in Laravel is done through the PHP PDO facilities
    | so make sure you have the driver for your particular database of
    | choice installed on your machine before you begin development.
    |
    */

    'connections' => [

        'kNet' => [
            'driver'    => 'mysql',
            'host'      => env('DB_HOST', 'localhost'),
            'database'  => env('DB_APP', 'kNet'),
            'username'  => env('DB_USERNAME', ''),
            'password'  => env('DB_PASSWORD', ''),
            'charset'   => 'utf8',
            'collation' => 'utf8_unicode_ci',
            'prefix'    => '',
            'strict'    => false,
            'engine'    => null,
        ],

        'kNet_it' => [
            'driver'    => 'mysql',
            'host'      => env('DB_HOST', 'localhost'),
            'database'  => env('DB_IT', 'kNet_it'),
            'username'  => env('DB_USERNAME', 'forge'),
            'password'  => env('DB_PASSWORD', ''),
            'charset'   => 'utf8',
            'collation' => 'utf8_unicode_ci',
            'prefix'    => '',
            'strict'    => false,
            'engine'    => null,
        ],

        'kNet_es' => [
            'driver'    => 'mysql',
            'host'      => env('DB_HOST', 'localhost'),
            'database'  => env('DB_ES', 'kNet_es'),
            'username'  => env('DB_USERNAME', 'forge'),
            'password'  => env('DB_PASSWORD', ''),
            'charset'   => 'utf8',
            'collation' => 'utf8_unicode_ci',
            'prefix'    => '',
            'strict'    => false,
            'engine'    => null,
        ],

        'kNet_fr' => [
            'driver'    => 'mysql',
            'host'      => env('DB_HOST', 'localhost'),
            'database'  => env('DB_FR', 'kNet_fr'),
            'username'  => env('DB_USERNAME', 'forge'),
            'password'  => env('DB_PASSWORD', ''),
            'charset'   => 'utf8',
            'collation' => 'utf8_unicode_ci',
            'prefix'    => '',
            'strict'    => false,
            'engine'    => null,
        ],

        'kNet_Audit' => [
            'driver'    => 'mysql',
            'host'      => env('DB_HOST', 'localhost'),
            'database'  => env('DB_AUDIT', 'kNet_Audit'),
            'username'  => env('DB_USERNAME', 'forge'),
            'password'  => env('DB_PASSWORD', ''),
            'charset'   => 'utf8',
            'collation' => 'utf8_unicode_ci',
            'prefix'    => '',
            'strict'    => false,
            'engine'    => null,
        ],

        'kNet_Audit_Dev' => [
            'driver'    => 'mysql',
            'host'      => env('DB_HOST', 'localhost'),
            'database'  => env('DB_AUDIT_DEV', 'kNet_Audit_Dev'),
            'username'  => env('DB_USERNAME', 'forge'),
            'password'  => env('DB_PASSWORD', ''),
            'charset'   => 'utf8',
            'collation' => 'utf8_unicode_ci',
            'prefix'    => '',
            'strict'    => false,
            'engine'    => null,
        ],

        /*
        |----------------------------------------------------------------------
        | ERP Arca — PostgreSQL (sola lettura, per modelli App\ArcaModels)
        |----------------------------------------------------------------------
        | Mirror di kNet2. La ditta dell'utente (it/fr/es) seleziona la
        | connessione arca_it / arca_fr / arca_es (vedi config/knet.php e
        | knet\Support\DittaConnection). I WebModels restano su MySQL.
        */

        'arca_it' => [
            'driver'    => env('ARCA_IT_DRIVER', 'pgsql'),
            'host'      => env('ARCA_IT_HOST', '172.16.2.111'),
            'port'      => env('ARCA_IT_PORT', '5432'),
            'database'  => env('ARCA_IT_DATABASE', 'italia'),
            'username'  => env('ARCA_IT_USERNAME', env('ARCA_USERNAME', '')),
            'password'  => env('ARCA_IT_PASSWORD', env('ARCA_PASSWORD', '')),
            'charset'   => env('ARCA_IT_CHARSET', 'utf8'),
            'prefix'    => '',
            // Lista, non stringa: il PostgresConnector di questa versione di
            // Laravel sa quotare solo un array (formatSchema). Con
            // "knet_stats,public" come stringa diventerebbe un unico
            // identificatore e il search_path non risolverebbe.
            // knet_stats PRIMA di public: u_statfatt/u_statabc/u_statfatt_art
            // sono viste calcolate in knet_stats, non le tabelle ERP.
            'schema'    => preg_split('/\s*,\s*/', env('ARCA_IT_SCHEMA', 'knet_stats,public')),
            'sslmode'   => env('ARCA_IT_SSLMODE', 'prefer'),
        ],

        'arca_fr' => [
            'driver'    => env('ARCA_FR_DRIVER', 'pgsql'),
            'host'      => env('ARCA_FR_HOST', env('ARCA_IT_HOST', '172.16.2.111')),
            'port'      => env('ARCA_FR_PORT', '5432'),
            'database'  => env('ARCA_FR_DATABASE', 'francia'),
            'username'  => env('ARCA_FR_USERNAME', env('ARCA_USERNAME', '')),
            'password'  => env('ARCA_FR_PASSWORD', env('ARCA_PASSWORD', '')),
            'charset'   => env('ARCA_FR_CHARSET', 'utf8'),
            'prefix'    => '',
            'schema'    => preg_split('/\s*,\s*/', env('ARCA_FR_SCHEMA', 'knet_stats,public')),
            'sslmode'   => env('ARCA_FR_SSLMODE', 'prefer'),
        ],

        'arca_es' => [
            'driver'    => env('ARCA_ES_DRIVER', 'pgsql'),
            'host'      => env('ARCA_ES_HOST', env('ARCA_IT_HOST', '172.16.2.111')),
            'port'      => env('ARCA_ES_PORT', '5432'),
            'database'  => env('ARCA_ES_DATABASE', 'spagna'),
            'username'  => env('ARCA_ES_USERNAME', env('ARCA_USERNAME', '')),
            'password'  => env('ARCA_ES_PASSWORD', env('ARCA_PASSWORD', '')),
            'charset'   => env('ARCA_ES_CHARSET', 'utf8'),
            'prefix'    => '',
            'schema'    => preg_split('/\s*,\s*/', env('ARCA_ES_SCHEMA', 'knet_stats,public')),
            'sslmode'   => env('ARCA_ES_SSLMODE', 'prefer'),
        ],

        'mysql' => [
            'driver' => 'mysql',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run in the database.
    |
    */

    'migrations' => 'migrations',

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer set of commands than a typical key-value systems
    | such as APC or Memcached. Laravel makes it easy to dig right in.
    |
    */

    'redis' => [

        'client' => 'predis',

        'default' => [
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'password' => env('REDIS_PASSWORD', null),
            'port' => env('REDIS_PORT', 6379),
            'database' => 0,
        ],

    ],

];
