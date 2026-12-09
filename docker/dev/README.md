# kNet (legacy) — ambiente di sviluppo locale

Stack Docker per far girare il gestionale legacy **Laravel 5.6 / PHP 7.4** sul
proprio computer, senza installare PHP, Composer, MySQL o Redis sull'host.

Per la **produzione** vedi [`../DEPLOY.md`](../DEPLOY.md); per i dettagli
dell'immagine [`../docker/prod/README.md`](../docker/prod/README.md).

---

## 1. Avvio rapido

```bash
cd kNet

# serve un .env: copialo da uno dei due esempi
cp .env.example .env          # oppure: cp docker/prod/env.prod.example .env

make dev-up                   # oppure: docker compose -f docker-compose.dev.yml up -d
```

| Cosa | URL |
|---|---|
| Applicazione | <http://localhost:8091> |
| Mailpit (email catturate) | <http://localhost:8027> |
| MySQL (DBeaver / TablePlus) | `127.0.0.1:3308`, utente `knet`, password = `DB_PASSWORD` del `.env` |
| Redis | solo interno alla rete Docker |

Al primo avvio le tabelle non esistono ancora: **`make dev-migrate`**.

```bash
make dev-migrate      # DB applicativo + DB audit
```

Il login usa gli utenti della tabella `users` (MySQL). Su un DB vuoto non ce ne
sono: creali con

```bash
make dev-artisan ARGS="tinker"
>>> $u = new App\User; ...      # oppure importa un dump (vedi howto.DumpImportDB.md)
```

---

## 2. Comandi

| Comando | Cosa fa |
|---|---|
| `make dev-up` | Avvia lo stack (app, worker, scheduler, mysql, redis, mailpit) |
| `make dev-down` | Ferma lo stack — i volumi restano, i dati non si perdono |
| `make dev-ps` | Stato dei servizi |
| `make dev-logs` | Log in tempo reale di tutti i servizi |
| `make dev-shell` | Shell `sh` nel container `app` |
| `make dev-artisan ARGS="route:list"` | Qualsiasi comando artisan |
| `make dev-migrate` | Migrazioni (applicativo + audit) |
| `make dev-optimize` | Rigenera `config:cache` e `view:cache` |
| `make dev-mysql-shell` | Shell `mysql` sul DB di sviluppo |
| `make dev-fresh` | **Cancella** il volume MySQL e ricrea tutto da zero |
| `make dev-build` | Ricostruisce l'immagine (dopo un cambio di `composer.json`) |

Senza `make`, gli stessi comandi sono `docker compose -f docker-compose.dev.yml …`.

---

## 3. Come è fatto

```
┌────────────┐   ┌─────────────┐   ┌───────────┐
│ app :8091  │   │ worker      │   │ scheduler │   ← stessa immagine
│ php artisan│   │ queue:work  │   │ loop 60s  │
│ serve      │   │ jobs,emails │   │           │
└─────┬──────┘   └──────┬──────┘   └─────┬─────┘
      │                 │                │
      └────────┬────────┴────────┬───────┘
               │                 │
        ┌──────▼─────┐    ┌──────▼──────┐   ┌──────────┐
        │ mysql:8.4  │    │ redis:7     │   │ mailpit  │
        │ :3308      │    │ interna     │   │ :8027    │
        └────────────┘    └─────────────┘   └──────────┘

        ERP Arca (PostgreSQL 172.16.2.111) ← ESTERNO, non è un servizio
```

Punti importanti:

* **Il codice è bind-montato** (`.:/var/www/html`): modifichi un file sul disco
  e la modifica è subito attiva. Nessun rebuild.
* **`vendor/` e `bootstrap/cache/` NON sono bind-montati**: si usano quelli
  dell'immagine, costruita con `composer install --no-dev`. Se si montassero
  quelli dell'host (dove ci sono le dipendenze di sviluppo) il boot fallirebbe
  con `Class 'Barryvdh\Debugbar\ServiceProvider' not found` o
  `Class 'Laravel\Dusk\DuskServiceProvider' not found`.
* **L'ERP è esterno**: le tabelle `anagrafe`, `doctes`, `Agent`, ecc. vengono
  lette dal PostgreSQL Arca via `ARCA_*` nel `.env`. Senza quelle credenziali
  l'app parte ma le pagine che leggono l'ERP danno errore di connessione.
* **`php artisan serve`** invece di nginx/php-fpm. `PHP_CLI_SERVER_WORKERS=8`
  perché `php -S` è single-thread per default e una pagina con molti asset
  verrebbe servita in serie.

### Perché un entrypoint dedicato

`docker/dev/entrypoint-dev.sh` rimuove `bootstrap/cache/{packages,services,config,routes}.php`
prima di avviare l'app. Quei file sono generati da `php artisan` **sull'host** e
finiscono nel container tramite il bind mount: elencano i provider delle
dipendenze di sviluppo, assenti nell'immagine `--no-dev`. Poi delega a
`/entrypoint.sh` (quello di produzione) per l'attesa di MySQL e lo
`storage:link`.

---

## 4. Porte: perché 8091 / 3308 / 8027

Lo stack di sviluppo può girare **in parallelo** a quello di produzione legacy e
a kNet2 sullo stesso host, quindi le porte sono diverse da entrambi:

| | kNet dev | kNet prod | kNet2 dev |
|---|---|---|---|
| App | **8091** | 8090 | 8088 |
| MySQL / PG | **3308** | 3307 | 5432 |
| Mailpit UI | **8027** | 8026 | 8025 |
| Redis | interna | interna | 6379 |

Si cambiano da `.env` (o da variabile d'ambiente):

```dotenv
DEV_APP_PORT=8091
DEV_DB_PORT=3308
DEV_MAILPIT_PORT=1027
DEV_MAILPIT_UI_PORT=8027
```

---

## 5. Email in sviluppo

Tutto quello che l'app invia finisce in Mailpit: <http://localhost:8027>.
Il compose forza `MAIL_HOST=mailpit`, `MAIL_PORT=1025`, `MAIL_DRIVER=smtp`.
Nessuna email esce verso l'esterno.

---

## 6. Problemi frequenti

| Sintomo | Causa / rimedio |
|---|---|
| `Class 'Barryvdh\Debugbar\ServiceProvider' not found` | `bootstrap/cache/packages.php` dell'host montato nel container. `make dev-down && make dev-up` (l'entrypoint lo rimuove). |
| `Class 'Laravel\Dusk\DuskServiceProvider' not found` | `APP_ENV=local` con vendor `--no-dev`. Risolto in `app/Providers/AppServiceProvider.php` con `class_exists()`; se hai il file vecchio, svuota `bootstrap/cache/`. |
| `SQLSTATE[HY000] [1045] Access denied` | `DB_PASSWORD` del `.env` diversa da quella con cui è stato inizializzato il volume MySQL. `make dev-fresh` (cancella i dati) o allinea il `.env`. |
| `SQLSTATE[08006] … could not connect to server` sulle pagine ERP | mancano o sono errati gli `ARCA_*` nel `.env`. |
| `Table 'kNet.users' doesn't exist` | non hai eseguito `make dev-migrate`. |
| Pagina bianca / 500 | `docker logs knet-dev-app` e `storage/logs/laravel.log`. |
| La porta 8091 è occupata | `DEV_APP_PORT=8092 make dev-up`. |

---

## 7. Differenze rispetto alla produzione

| | dev (`docker-compose.dev.yml`) | prod (`docker-compose.prod.yml`) |
|---|---|---|
| Web server | `php artisan serve` | nginx 1.30 + PHP-FPM |
| Codice | bind mount dal disco | copiato nell'immagine |
| `APP_ENV` / `APP_DEBUG` | `local` / `true` | `production` / `false` |
| Cache config/view | spenta | `config:cache` + `view:cache` da `deploy.sh` |
| Worker | 1 container, code `jobs,emails,default` | 2 container (2 processi ciascuno) |
| Migrazioni | `make dev-migrate` a mano | `deploy.sh` |
| Email | Mailpit sempre attivo | Mailpit solo con `--profile mail` |
| Porta app | 8091 | 8090 |
