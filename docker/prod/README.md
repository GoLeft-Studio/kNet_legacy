# kNet (legacy) — ambiente di produzione Docker

Stack di produzione del **legacy Laravel 5.6** (`kNet/`), da eseguire **a fianco**
del nuovo `kNet2/`: nessuna porta pubblicata si sovrappone.

## Coesistenza delle porte

| Servizio | kNet2 (nuovo) | kNet (legacy) |
|---|---|---|
| web / nginx | **8088** (`APP_PORT`) | **8090** (`APP_PORT`) |
| PostgreSQL | 5432 | — (ERP esterno) |
| MySQL | — | **3307** (`DB_PUBLISH_PORT`) → 3306 del container |
| Redis | 6379 | non pubblicato (solo rete `knet`) |
| Meilisearch | 7700 | — |
| Vite | 5173 | — |
| Mailpit SMTP / UI | 1025 / 8025 | 1026 / 8026 (profilo `mail`) |

MySQL è pubblicato sulla **3307** dell'host (la 3306 è già usata dal PostgreSQL
di kNet2 e da altri MySQL eventualmente presenti) per poterlo popolare da
DBeaver dalla LAN durante la migrazione. `make mysql-lan` stampa
host/porta/utente.
Per richiuderla dopo l'import, mettere `DB_PORT_BIND=127.0.0.1` nel `.env` e
riavviare il servizio `mysql`.

Redis **non espone porte**: ci si arriva dai container o via `make redis-cli`.

L'**ERP Arca** (PostgreSQL `172.16.2.111`: db `italia` / `francia` / `spagna`) è
**esterno e condiviso** dai due progetti: non è un servizio di questo compose.
Il compose legacy si chiama `knet-legacy-prod` e usa la rete `knet` e i volumi
`knet-db-prod` / `knet-redis-prod` / `knet-storage`: niente collisioni con
`kapp-prod`.

## Servizi

| Servizio | Container | Cosa fa |
|---|---|---|
| `app` | `knet-prod-app` | nginx + php-fpm (supervisord), pubblica `:8090`, healthcheck su `/login` |
| `queue-jobs` | `knet-prod-queue-jobs` | **2 processi** `queue:work redis --queue=jobs,default` (replica `[program:knet-jobs]`, `numprocs=2`) |
| `queue-emails` | `knet-prod-queue-emails` | **2 processi** `queue:work redis --queue=emails` (replica `[program:knet-emails]`, `numprocs=2`) |
| `scheduler` | `knet-prod-scheduler` | loop `schedule:run` ogni 60s (Laravel 5.6 non ha `schedule:work`) |
| `mysql` | `knet-prod-db` | MySQL 8.4 — DB applicativo legacy (`kNet`, `kNet_it`, `kNet_es`, `kNet_fr`, `kNet_Audit`), pubblicato su `:3307` |
| `redis` | `knet-prod-redis` | cache + code + sessioni di `RedisUser` (TTL 1800) |
| `mailpit` | `knet-prod-mailpit` | **opzionale**, profilo `mail` — cattura email |

## Primo avvio

Il modo previsto è il `deploy.sh` alla radice di `kNet/`: normalizza il `.env`,
fa build, avvia lo stack, crea i database mancanti, applica le migrazioni,
verifica schema e connessioni, rigenera le cache e chiude con un health check
HTTP.

```bash
cd kNet
./deploy.sh                             # → http://localhost:8090
./deploy.sh --url https://knet.example.com
./deploy.sh --with-proxy                # dietro nginx-proxy-manager
make deploy                             # equivalente a ./deploy.sh
```

Riferimento completo (opzioni, fasi, variabili `.env`, errori, HTTPS):
**[`../../DEPLOY.md`](../../DEPLOY.md)**.

Passi manuali equivalenti, se serve farlo a mano:

1. **`.env`**: NON sovrascrivere quello esistente (serve anche in sviluppo).
   Aggiungere a mano le voci mancanti prendendo `docker/prod/env.prod.example`
   come riferimento — in particolare:
   * `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` con la porta 8090, `APP_KEY`
   * `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD` (nuove: servono a creare il
     container MySQL e i DB per ditta)
   * blocco `ARCA_*` (host/utente/password ERP) — stessi valori di kNet2
   * `ARCA_FALLBACK_CONNECTION=arca_it`, `KNET_ARCA_READ_ONLY=true`
   * `QUEUE_DRIVER=redis`
2. **Build + avvio**:

   ```bash
   cd kNet
   make build          # docker compose -f docker-compose.prod.yml build
   make up             # up -d
   make ps             # stato (app deve essere "healthy")
   ```

3. **Dati**: il volume `knet-db-prod` nasce vuoto. Lo schema applicativo si
   crea con `make migrate` (o `RUN_MIGRATIONS=true` al primo `up`); i **dati**
   (utenti, ruoli, `w_*`, audit) vanno importati dal dump del vecchio MySQL
   (procedura completa in `howto.DumpImportDB.md`).
   Le tabelle Arca (`doctes`, `docrig`, `scadenze`, `anagrafe`, `magart`, …) NON
   sono qui: vivono nell'ERP PostgreSQL.
   NB: `make migrate` esegue sia le migrazioni del DB applicativo sia quelle di
   `database/migrations/kNet_Audit` sul DB audit. La cartella
   `database/migrations/kNet_DB/` NON va eseguita: creerebbe le tabelle ERP su
   MySQL.
4. **Cache di configurazione**: dopo un cambio di `.env`/config → `make optimize`
   (Laravel 5.6 non ricarica `config:cache` automaticamente).

## Dietro nginx-proxy-manager (HTTPS)

Il TLS lo termina nginx-proxy-manager: l'app resta in HTTP sulla porta 80 del
container. L'override `docker-compose.proxy.yml` collega il container alla rete
Docker esterna `webproxy` con l'alias **`knet-legacy-app`**.

```bash
./deploy.sh --with-proxy --url https://knet.example.com
# oppure: make deploy-proxy
```

In NPM creare un **Proxy Host**:

| Campo | Valore |
|---|---|
| Domain Names | `knet.example.com` |
| Scheme | `http` |
| Forward Hostname / IP | `knet-legacy-app` |
| Forward Port | `80` |
| Block Common Exploits | sì |
| Websockets Support | non necessario (il legacy non usa websocket) |
| SSL | Let's Encrypt, Force SSL |

Per non esporre anche la 8090 sull'host:

```bash
APP_PORT_BIND=127.0.0.1 ./deploy.sh --with-proxy --url https://knet.example.com
```

**Come il legacy riconosce HTTPS** (due meccanismi, entrambi attivi):

* `config/trustedproxy.php` + `app/Http/Middleware/TrustProxies.php`
  (`fideloper/proxy`): gli header `X-Forwarded-Proto/For/Host` sono considerati
  attendibili (`TRUSTED_PROXIES`, default `*` — il container è raggiungibile solo
  dalle reti `knet`/`webproxy`). Serve per IP client reali, `isSecure()` e cookie
  `secure`.
* `app/Providers/AppServiceProvider.php`: se `APP_URL` inizia con `https://`
  viene chiamato `URL::forceScheme('https')`, così i link generati dai template
  Blade sono `https://…` anche senza header (es. da CLI).

## Cosa NON fa l'immagine

* **Nessun build degli asset frontend** (`laravel-mix`): `public/css`,
  `public/js`, `public/mix-manifest.json` sono committati in git. Ricompilarli
  in immagine richiede le dipendenze dev del 2018 (`node-gyp` + python) e non
  serve in produzione. Per aggiornarli: `npm run production` in locale e commit.
* **`route:cache` non è usato**: `routes/web.php` contiene closure non
  serializzabili in Laravel 5.6.
* **Nessuna migrazione automatica**: solo con `RUN_MIGRATIONS=true`.

## Note sul build Debian

L'immagine parte da **`debian:bookworm-slim`** e installa PHP 7.4 dal repo
**Sury** (`packages.sury.org/php`) e nginx dal repo **nginx.org**, con un pin
(`Pin-Priority: 1001` su `origin nginx.org`) perché Debian bookworm ferma nginx
alla 1.22.1.

Perché non `php:7.4-fpm-bullseye`: bullseye è EOL e non riceve più patch (PHP
fermo ad agosto 2026, repo `.deb` spostati su `archive.debian.org`); bookworm è
oldstable ancora supportata e Sury pubblica 7.4 con i backport di sicurezza.
Versioni verificate: **nginx 1.30.8**, **PHP 7.4.33** (build novembre 2026),
`apt-get -s upgrade` → 0 pacchetti da aggiornare.

`ARG DEBIAN_RELEASE=bookworm` è l'unico parametro della base.

## Verifiche fatte in locale

* `docker build` completo OK; `php -m` include `pdo_pgsql`, `pdo_mysql`, `gd`,
  `intl`, `zip`, `opcache`; `wkhtmltopdf 0.12.4` esegue (servono `libxrender1`
  &co., installate). Runtime: `nginx/1.30.8`, `PHP 7.4.33`.
* Stack su: `app healthy` su `:8090` (`/login` 200), `scheduler` `Up`,
  DB per ditta creati dall'init script, `public/storage` linkato.
* `queue-jobs` e `queue-emails`: 2 processi `queue:work` ciascuno, entrambi in
  `RUNNING` (verificato con `ps` dentro i container).
* MySQL raggiungibile dalla LAN su `host:3307` con l'utente applicativo
  (verificato con un client `mysql:8.4` in un container separato: `SELECT 1` e
  `SHOW DATABASES` → 5 DB `kNet*`).
* I modelli Arca puntano a `arca_it` e generano SQL PostgreSQL con gli scope di
  visibilità Documenti/Scadenze; il guard read-only risponde
  `RuntimeException: knet\ArcaModels\DocCli è read-only: ...`.
* `deploy.sh` eseguito end-to-end da volume vuoto: 5 DB creati, 21 tabelle in
  `kNet` + 5 in `kNet_Audit`, `/login` 200, esito 0. Rieseguito: idempotente
  ("Nothing to migrate").
* Con `--with-proxy`: `knet-prod-app` sulle reti `knet-legacy-prod_knet` e
  `webproxy`; da un container sulla rete `webproxy` → `http://knet-legacy-app/login`
  risponde **200**.
* HTTPS: con `APP_URL=https://…` gli asset generati sono `https://…`; con
  `APP_URL=http://…` restano `http://…` (nessuna forzatura indesiderata).
* Relazioni cross-connessione (`whereHas`/`doesntHave` fra WebModels su MySQL e
  ArcaModels su PostgreSQL) verificate per i ruoli `admin`, `agent`,
  `superAgent`, `client`: nessuna sottoquery `exists` cross-database residua.

## Code: `jobs` e `emails`

Fedeli alla produzione storica (supervisord con due program, `numprocs=2`),
qui diventano due servizi separati con 2 processi ciascuno:

| | coda | cosa ci finisce |
|---|---|---|
| `queue-jobs` | `jobs,default` | `FetchReportToSend` (report pianificati da `app/Console/Kernel.php`), `MakeStat*ToSend`, e `ImportUsersExcel` (che usa la coda di default) |
| `queue-emails` | `emails` | le `SendReport` con allegato (`->onQueue('emails')` in `app/Jobs/emails/*`) |

Config: `docker/prod/supervisord-queue-jobs.conf` e
`docker/prod/supervisord-queue-emails.conf` (montati in
`/etc/supervisor/workers/`). Ripartono da soli (`autorestart=true`,
`stopasgroup`/`killasgroup`) e `stopwaitsecs=3600`: a un `down` i job lunghi
hanno un'ora per finire, come in produzione.

`queue-jobs` ascolta anche `default`; la produzione storica no, e
`ImportUsersExcel` (che è dispatchato senza `onQueue`, quindi su `default`)
restava in coda per sempre.

Log: `make logs-queue` / `make logs-emails` (o
`docker compose ... logs -f queue-jobs`).
