# `deploy.sh` — deploy di produzione (kNet legacy)

Script unico per portare su un server lo stack legacy: Laravel 5.6 / PHP 7.4 /
nginx 1.30 su Docker, con MySQL 8.4 per il DB applicativo e PostgreSQL ERP
esterno in sola lettura.

```bash
cd kNet
./deploy.sh                            # deploy completo → http://localhost:8090
./deploy.sh --url https://knet.k-group.com --with-proxy
```

È **idempotente**: rilanciarlo dopo un `git pull` applica solo ciò che manca.

---

## 1. Cosa fa, in ordine

| # | Fase | Dettaglio |
|---|---|---|
| 1 | Prerequisiti | `docker`, daemon raggiungibile, plugin `docker compose` (v2) |
| 2 | `.env` | crea da `.env.example` se assente; backup in `.env.bak`; genera i valori mancanti |
| 3 | ERP Arca | se manca `ARCA_IT_HOST` e c'è un terminale, chiede host/DB/utente/password |
| 4 | Reverse proxy | con `--with-proxy` verifica che la rete Docker `webproxy` esista |
| 5 | Build + up | `docker compose -f docker-compose.prod.yml build` e `up -d --remove-orphans` |
| 6 | Attesa app | fino a 60×2s su `php artisan --version` |
| 7 | Database | crea i DB mancanti (`kNet`, `kNet_it`, `kNet_es`, `kNet_fr`, `kNet_Audit`) con grant all'utente applicativo |
| 8 | Migrazioni | `migrate --force` + `migrate --force --database=kNet_Audit --path=database/migrations/kNet_Audit` |
| 9 | Verifica schema | fail-fast: devono esistere 6 tabelle chiave (`users`, `roles`, `activity_log`, `jobs`, `failed_jobs`, `AuditDomande`) |
| 10 | Verifica connessioni | apre una connessione reale ai 5 DB MySQL (bloccante) e a `arca_it` (solo warning) |
| 11 | Cache | `config:cache`, `view:cache`, `storage:link` |
| 12 | Cache Google Maps | solo con `--warm-gmaps`: `visit:warm-gmaps-cache` (vedi §8.1) |
| 13 | Health check | `GET /login` dall'interno del container, 30×2s |

**Non** importa i dati: la migrazione dei dump è in
[`howto.DumpImportDB.md`](howto.DumpImportDB.md).

---

## 2. Opzioni

| Opzione | Effetto |
|---|---|
| *(nessuna)* | deploy completo: build, up, DB, migrazioni, cache, health check |
| `--url <URL>` | imposta `APP_URL` nel `.env`. Se è `https://…` gli URL generati diventano https (vedi §6) |
| `--with-proxy` | aggiunge `-f docker-compose.proxy.yml`: collega il container alla rete esterna `webproxy` con alias `knet-legacy-app`, per nginx-proxy-manager |
| `--no-build` | salta `docker compose build` (usa l'immagine già presente). Utile per riavvii veloci |
| `--skip-health` | non attende il health check finale |
| `--warm-gmaps` | precarica la cache Google Maps dei report visite (un minuto o più; vedi §10) |
| `-h`, `--help` | stampa l'intestazione dello script |

Le opzioni si combinano liberamente; una sconosciuta termina con
`Opzione sconosciuta: … (usa --help)`.

---

## 3. Cosa scrive nel `.env`

Lo script **non sovrascrive** i valori esistenti: aggiunge solo le chiavi
mancanti e forza quelle strutturali (host/porta dei servizi, che devono
puntare ai nomi dei container).

**Generati se vuoti**

| Chiave | Valore |
|---|---|
| `APP_KEY` | `base64:` + 32 byte random |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | 16 byte hex |
| `DB_USERNAME` | `knet` |
| `DB_APP` / `DB_IT` / `DB_ES` / `DB_FR` / `DB_AUDIT` | `kNet` / `kNet_it` / `kNet_es` / `kNet_fr` / `kNet_Audit` |
| `APP_PORT` | `8090` |
| `ARCA_FALLBACK_CONNECTION` | `arca_it` |
| `KNET_ARCA_READ_ONLY` | `true` |
| `ARCA_{IT,FR,ES}_DRIVER` / `_PORT` | `pgsql` / `5432` |

**Sempre forzati** (devono corrispondere ai servizi del compose)

```
DB_CONNECTION=mysql      DB_HOST=mysql          DB_PORT=3306
DB_CNCT_DEFAULT=<DB_APP> DB_DATABASE=<DB_APP>   REDIS_HOST=redis  REDIS_PORT=6379
APP_ENV=production       APP_DEBUG=false        QUEUE_DRIVER=redis
```

**Chiesti a terminale** (solo se `ARCA_IT_HOST` è vuoto): host, database
Italia, utente e password dell'ERP. Host e credenziali vengono replicati su
IT/FR/ES cambiando solo il database (`italia` / `francia` / `spagna`).
In un contesto non interattivo (CI, `</dev/null`) viene stampato solo un
warning e il deploy prosegue: le pagine ERP non funzioneranno finché i valori
non sono nel `.env`.

Il backup `.env.bak` viene creato **una volta sola** (non sovrascrive un backup
precedente) ed è in `.gitignore`.

---

## 4. Primo deploy su un server nuovo

```bash
# 1. codice e .env
git clone <repo> && cd kNet
cp .env.example .env          # oppure lascia che lo crei deploy.sh
vi .env                       # MAIL_*, ARCA_* se non vuoi rispondere ai prompt

# 2. deploy
./deploy.sh --url https://knet.example.com

# 3. dati (a stack avviato)
#    vedi howto.DumpImportDB.md — il MySQL è pubblicato su :3307
```

Tempi misurati da zero: ~4 minuti con la build dell'immagine, ~40 secondi con
`--no-build`.

---

## 5. Deploy di un aggiornamento

```bash
cd kNet
git pull
./deploy.sh                     # rebuild + migrate + cache + health check
```

Se hai toccato solo template o codice PHP e non `Dockerfile`/`composer.json`,
`./deploy.sh --no-build` è più rapido (ma le modifiche ai file dentro
l'immagine **non** vengono applicate: l'immagine contiene il codice).

---

## 6. Dietro nginx-proxy-manager (HTTPS)

```bash
./deploy.sh --with-proxy --url https://knet.example.com
```

Lo script verifica che la rete `webproxy` esista e fallisce con
`Rete Docker 'webproxy' inesistente…` se manca.

In NPM, Proxy Host:

| Campo | Valore |
|---|---|
| Domain Names | `knet.example.com` |
| Scheme | `http` |
| Forward Hostname / IP | `knet-legacy-app` |
| Forward Port | `80` |
| SSL | Let's Encrypt + Force SSL |

L'hostname `knet-legacy-app` è un alias di rete: funziona **solo** se NPM gira
su questo host ed è collegato alla rete `webproxy`. Se NPM sta su un'altra
macchina, usa IP del server + porta **8090** e avvia **senza** `--with-proxy`.

Meccanismi HTTPS lato applicazione (entrambi attivi):

* `config/trustedproxy.php` + `app/Http/Middleware/TrustProxies.php`:
  gli header `X-Forwarded-*` di NPM sono considerati attendibili →
  IP client reali, `isSecure()`, cookie `secure`.
* `app/Providers/AppServiceProvider.php`: se `APP_URL` inizia con `https://`
  chiama `URL::forceScheme('https')`, così i link nei template sono https.

Per non esporre anche la 8090:

```bash
APP_PORT_BIND=127.0.0.1 ./deploy.sh --with-proxy --url https://knet.example.com
```

---

## 7. Errori e cosa significano

| Messaggio | Causa | Rimedio |
|---|---|---|
| `Docker non installato` / `daemon non raggiungibile` | Docker assente o spento | installare/avviare Docker |
| `Plugin 'docker compose' (v2) non disponibile` | c'è solo `docker-compose` v1 | aggiornare Docker |
| `Accesso root a MySQL fallito con DB_ROOT_PASSWORD del .env.` | il volume `knet-db-prod` esiste e la password di root è quella del **primo** avvio | ripristinare la vecchia password nel `.env`, oppure `docker compose … down && docker volume rm knet-legacy-prod_knet-db-prod` per ripartire da zero |
| `L'app non risponde dopo l'attesa` | container `app` in crash loop | lo script stampa gli ultimi 80 log; spesso è `.env` incompleto |
| `Tabelle mancanti (attese 6 …)` | `migrate` fallita o DB sbagliato | vedere l'output delle migrazioni sopra; controllare `DB_APP`/`DB_AUDIT` |
| `Il DB applicativo MySQL non è raggiungibile` | credenziali o DB inesistenti | controllare `DB_USERNAME`/`DB_PASSWORD`, poi `make mysql-shell` |
| `[!] Il DB ERP PostgreSQL non è raggiungibile` | **warning**, non blocca | inserire `ARCA_*` corretti nel `.env`; le pagine Documenti/Clienti/Scadenze restano in errore |
| `Rete Docker 'webproxy' inesistente` | `--with-proxy` senza NPM attivo | avviare NPM o omettere `--with-proxy` |
| `Health check fallito: /login non risponde` | nginx/php-fpm non servono la pagina | `docker compose -f docker-compose.prod.yml logs app` |
| `504 Gateway Time-out` sui report visite in PDF | nginx-proxy-manager chiude a 60s (`proxy_read_timeout`); a cache Google fredda il report supera i 5 minuti | `./deploy.sh --warm-gmaps` una volta, poi i report si aprono in <1s (vedi §8.1) |

Lo script si ferma al **primo** errore (`set -euo pipefail`): non lascia mai un
deploy a metà silenzioso. Gli unici passi "tolleranti" sono la connessione ERP
(warning) e `storage:link` (ignora l'errore se il link c'è già).

---

## 8. Note tecniche

* **Log applicativo**: `storage/` è un volume condiviso da `app`, `queue-jobs`,
  `queue-emails` e `scheduler`, quindi `storage/logs/laravel.log` contiene anche
  gli errori dei job e dei comandi schedulati. Si legge con `make logs-app`
  (equivalente a `tail -F` nel container `app`). L'access log e gli errori di
  PHP-FPM invece vanno su stdout, quindi `make logs`.
* **Migrazioni**: `artisan migrate` non entra nelle sottocartelle. Le
  migrazioni di `database/migrations/kNet_Audit/` sono eseguite a parte
  (`--path`), su `--database=kNet_Audit`. La cartella
  `database/migrations/kNet_DB/` **non** viene eseguita: creerebbe su MySQL le
  tabelle Arca, che vivono nel PostgreSQL ERP.
* **`mysql_root()`** scarta stderr (`2>/dev/null`) per non sporcare l'output
  con il warning `Using a password on the command line interface can be
  insecure`; gli errori reali sono gestiti dai controlli espliciti.
* **`check_conn()`** esegue `require 'vendor/autoload.php'` prima di
  `bootstrap/app.php`: senza autoloader PHP fallisce con
  `Class 'Illuminate\Foundation\Application' not found`.
* **`env_set()`** riscrive il `.env` intero con `awk` passando i valori via
  `ENVIRON` (non `-v`, che interpreta i backslash) e chiude anche il caso di
  file senza newline finale.
* **Health check** usa `php -r 'exit(@get_headers(...) === false ? 1 : 0);'`:
  Laravel 5.6 non ha l'endpoint `/up` e l'immagine non contiene `curl`.
* **`route:cache` non è usato**: `routes/web.php` contiene closure non
  serializzabili.

---

## 8.1 Report visite: cache Google Maps e timeout del proxy

I report visite in PDF (`/visit_reportPDF`, `/visit_reportDistancePDF`,
`/visit_reportCompletoPDF`, `/visit_countPDF`) calcolano le distanze percorse
con `GoogleMaps::load('geocoding')` e `('directions')`. Senza cache ogni visita
costa **due** chiamate HTTP: il report annuale di un solo relatore (724 visite)
fà ~1450 chiamate e impiega **oltre 8 minuti**.

Conseguenza in produzione: **HTTP 504**. nginx-proxy-manager chiude la
connessione dopo **60 secondi** (`proxy_read_timeout`, default) e l'utente vede
`504 Gateway Time-out` — anche se nginx e php-fpm dell'app sono configurati a
300s (`docker/prod/nginx.conf:42-43`, `docker/prod/php-fpm.conf:20`).

Rimedio: le risposte di Google sono messe in cache persistente
(`VisitController::mapVisitWithDistance`, chiavi `gmap_geo:<md5>` e
`gmap_dist:<md5>`, TTL `googlemaps.cache_ttl`, default 180 giorni).

| Situazione | Tempo del report annuale |
|---|---|
| cache fredda, senza cache in memoria | ~507 s → 504 |
| cache in memoria (stessa richiesta) | 86 s (833 chiamate uniche) → 504 |
| cache persistente precaricata | **0,3-0,6 s** |

Il primo accesso resta lento finché la cache non è calda, quindi dopo il deploy
si lancia una volta:

```bash
./deploy.sh --warm-gmaps     # oppure: make warm-gmaps
make warm-gmaps ARGS="--ditta=es --from=2025-01-01"
```

Il comando `visit:warm-gmaps-cache` impersona un admin per ogni ditta (o
l'utente passato con `--user=<id>`) perché `w_visite` è su MySQL e la
connessione viene da `RedisUser`. Il TTL è in `config/googlemaps.php`
(`cache_ttl`, sovrascrivibile con `GOOGLE_MAPS_CACHE_TTL`).

> Se non si vuole la cache: alzare `proxy_read_timeout` a 600s nel Proxy Host di
> nginx-proxy-manager (Advanced → Custom Nginx Configuration) e gli stessi 300s
> restano già lato app.

---

## 9. Comandi collegati

```bash
make deploy            # = ./deploy.sh
make deploy-proxy      # = ./deploy.sh --with-proxy
make logs              # log di tutti i servizi (follow)
make logs-app          # log applicativo di Laravel (storage/logs/laravel.log)
make logs-queue        # worker coda `jobs`   (2 processi)
make logs-emails       # worker coda `emails` (2 processi)
make ps                # stato dei container
make mysql-lan         # host/porta/utente per DBeaver (porta 3307)
make warm-gmaps        # precarica la cache Google Maps (evita il 504 sui report)
make down              # ferma lo stack (volumi intatti)
make clean             # ferma e rimuove anche reti e volumi ⚠️
```

---

## 9.1 Ambiente di sviluppo locale

Per far girare il legacy sul proprio computer c'è uno stack separato, con il
codice montato dal disco (modifiche immediate, nessun rebuild):

```bash
cp .env.example .env          # oppure docker/prod/env.prod.example
make dev-up                   # http://localhost:8091
make dev-migrate              # crea le tabelle (primo avvio)
make dev-logs                 # log in tempo reale
make dev-down                 # ferma (i dati restano)
```

Porte dedicate (`8091` app, `3308` MySQL, `8027` Mailpit) così può girare in
parallelo alla produzione legacy (`8090`/`3307`). Dettagli e troubleshooting:
**[`docker/dev/README.md`](docker/dev/README.md)**.

---

## 10. File coinvolti

| File | Ruolo |
|---|---|
| `deploy.sh` | lo script |
| `docker-compose.prod.yml` | stack di produzione (`app`, `queue-jobs`, `queue-emails`, `scheduler`, `mysql`, `redis`) |
| `docker-compose.proxy.yml` | override per la rete `webproxy` |
| `docker/prod/Dockerfile` | immagine (bookworm + PHP 7.4 Sury + nginx.org) |
| `docker/prod/entrypoint.sh` | attesa MySQL, cache/migrazioni opzionali, `storage:link` |
| `docker/prod/supervisord*.conf` | processi dentro i container |
| `docker/prod/env.prod.example` | modello del `.env` |
| `docker/prod/README.md` | dettagli dell'ambiente e delle porte |
| `docker-compose.dev.yml` | stack di sviluppo locale (porta 8091) |
| `docker/dev/README.md` | guida all'ambiente di sviluppo |
| `docker/dev/entrypoint-dev.sh` | pulizia della cache host prima dell'avvio in dev |
| `howto.DumpImportDB.md` | dump dal vecchio server e import |
| `app/Console/Commands/WarmGmapsCache.php` | `visit:warm-gmaps-cache` (warm-up cache Google) |
| `config/googlemaps.php` | `key`, `cache_ttl`, `decodePolyline` |
