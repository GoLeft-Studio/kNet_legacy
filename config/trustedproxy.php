<?php

/*
|--------------------------------------------------------------------------
| Trusted proxies (nginx-proxy-manager / reverse proxy TLS)
|--------------------------------------------------------------------------
|
| In produzione il traffico arriva da nginx-proxy-manager, che termina il TLS
| e inoltra la richiesta in HTTP con gli header X-Forwarded-*.
|
| Con `proxies` valorizzato, Laravel si fida di quegli header: `$request->ip()`
| torna l'IP reale del client, `isSecure()` è true (quindi i cookie di sessione
| marcati `secure` funzionano) e gli URL generati sono https.
|
| Default `*`: il container `app` è raggiungibile solo dalla rete Docker
| `webproxy` (o dalla porta 8090 su localhost), quindi fidarsi del chiamante
| non apre buchi. Per restringere, impostare TRUSTED_PROXIES nel .env con
| l'IP/CIDR del proxy (es. `172.18.0.0/16`).
|
*/

return [

    'proxies' => env('TRUSTED_PROXIES', '*'),

    // Header da considerare. Il default di Fideloper (HEADER_X_FORWARDED_ALL)
    // è già impostato in app/Http/Middleware/TrustProxies.php.
    'headers' => null,

];
