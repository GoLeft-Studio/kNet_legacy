#!/usr/bin/env bash
#
# kNet (legacy) — deploy di produzione (Laravel 5.6 / PHP 7.4 / MySQL 8.4).
# Idempotente: rilanciabile a ogni aggiornamento (dopo `git pull`).
#
# Uso:
#   ./deploy.sh                          # build + avvio + migrazioni + cache
#   ./deploy.sh --url https://knet.example.com
#                                        # imposta APP_URL e attiva HTTPS
#   ./deploy.sh --with-proxy             # collega il container alla rete `webproxy`
#                                        # (nginx-proxy-manager)
#   ./deploy.sh --no-build               # salta la build dell'immagine
#   ./deploy.sh --skip-health            # non attende l'health check HTTP
#   ./deploy.sh --warm-gmaps             # precarica la cache Google Maps dei
#                                        # report visite (lento, una volta)
#   ./deploy.sh --help
#
# Cosa fa:
#   1. normalizza `.env` (APP_KEY, DB_PASSWORD, DB_ROOT_PASSWORD, porte) e, se
#      mancano, chiede i dati di connessione all'ERP Arca (host/utente/password)
#   2. build dell'immagine + avvio container (app, queue-jobs, queue-emails,
#      scheduler, mysql, redis)
#   3. crea i database applicativi mancanti (kNet, kNet_it, kNet_es, kNet_fr,
#      kNet_Audit) — l'init script li crea solo al primo avvio del volume
#   4. `migrate --force` (utenti, ruoli, jobs, audit, report)
#   5. verifica dello schema (fail-fast) e delle connessioni: MySQL applicativo
#      e PostgreSQL ERP raggiungibili
#   6. cache config/view + storage:link
#   7. (solo con --warm-gmaps) precarica la cache Google Maps usata dai report
#      visite: a cache fredda un report annuale supera i 60s di proxy_read_timeout
#      di nginx-proxy-manager → HTTP 504
#   8. health check HTTP su /login
#
# NON importa i dati: il dump/import dal vecchio server è descritto in
# `howto.DumpImportDB.md`.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

COMPOSE=(docker compose -f docker-compose.prod.yml)

DO_BUILD=1
DO_HEALTH=1
WITH_PROXY=0
APP_URL_OVERRIDE=""
DO_WARM_GMAPS=0

log() { printf '\n\033[1;32m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m[!]\033[0m %s\n' "$*"; }
die() {
    printf '\033[1;31m[x]\033[0m %s\n' "$*" >&2
    exit 1
}

usage() {
    local end
    end="$(grep -n '^set -euo pipefail' "$0" | head -n1 | cut -d: -f1)"
    sed -n "3,$((end - 1))p" "$0"
}

while [ $# -gt 0 ]; do
    case "$1" in
    --url)
        APP_URL_OVERRIDE="${2:-}"
        shift 2
        ;;
    --url=*)
        APP_URL_OVERRIDE="${1#*=}"
        shift
        ;;
    --no-build)
        DO_BUILD=0
        shift
        ;;
    --skip-health)
        DO_HEALTH=0
        shift
        ;;
    --with-proxy)
        WITH_PROXY=1
        shift
        ;;
    --warm-gmaps)
        DO_WARM_GMAPS=1
        shift
        ;;
    -h | --help)
        usage
        exit 0
        ;;
    *)
        die "Opzione sconosciuta: $1 (usa --help)"
        ;;
    esac
done

if [ "$WITH_PROXY" -eq 1 ]; then
    COMPOSE+=(-f docker-compose.proxy.yml)
fi

# ---- helper .env ---------------------------------------------------------------
env_get() { # env_get KEY [default]
    local key="$1" default="${2-}" value
    value="$(grep -E "^${key}=" .env 2>/dev/null | tail -n1 | cut -d= -f2-)" || true
    printf '%s' "${value:-$default}"
}

env_set() { # env_set KEY VALUE
    # Riscrive sempre il file per intero (via ENVIRON, non -v: i valori contengono
    # '=', '/' e a volte '\', che awk -v interpreterebbe come escape).
    # Chiudere anche il caso di .env senza newline finale: un append con `>>`
    # incollerebbe la chiave all'ultima riga (bug visto con MYSQL_ROOT_PASSWORD).
    local key="$1" value="$2"
    KEY="$key" VALUE="$value" awk '
        BEGIN { key = ENVIRON["KEY"]; val = ENVIRON["VALUE"]; found = 0 }
        $0 ~ "^" key "=" { print key "=" val; found = 1; next }
        { print }
        END { if (!found) print key "=" val }
    ' .env >.env.tmp && mv .env.tmp .env
}

# Backup del .env prima della prima modifica (i dati sensibili restano fuori da git:
# .gitignore del workspace ignora /kNet/, quello interno ignora .env).
env_backup() {
    if [ ! -f .env.bak ]; then
        cp .env .env.bak && warn "Backup del .env salvato in .env.bak"
    fi
}

rand_hex() { openssl rand -hex 16 2>/dev/null || head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n'; }

ask() { # ask VAR "Etichetta" [default]
    local var="$1" label="$2" default="${3-}" value=""
    [ -t 0 ] || return 0
    if [ -n "$default" ]; then
        printf '%s [%s]: ' "$label" "$default" >&2
    else
        printf '%s: ' "$label" >&2
    fi
    IFS= read -r value || true
    [ -n "$value" ] || value="$default"
    printf -v "$var" '%s' "$value"
}

ask_secret() { # ask_secret VAR "Etichetta"
    local var="$1" label="$2" value=""
    [ -t 0 ] || return 0
    printf '%s: ' "$label" >&2
    IFS= read -r -s value || true
    printf '\n' >&2
    printf -v "$var" '%s' "$value"
}

# ---- prerequisiti ---------------------------------------------------------------
command -v docker >/dev/null 2>&1 || die "Docker non installato."
docker info >/dev/null 2>&1 || die "Docker daemon non raggiungibile."
docker compose version >/dev/null 2>&1 || die "Plugin 'docker compose' (v2) non disponibile."

# ---- .env -----------------------------------------------------------------------
if [ ! -f .env ]; then
    log "Primo deploy: creo .env da .env.example"
    [ -f .env.example ] || die "Manca .env.example: impossibile creare .env."
    cp .env.example .env
fi
env_backup

[ -n "$(env_get APP_KEY)" ] || env_set APP_KEY "base64:$(openssl rand -base64 32)"
[ -n "$(env_get DB_PASSWORD)" ] || env_set DB_PASSWORD "$(rand_hex)"
[ -n "$(env_get DB_ROOT_PASSWORD)" ] || env_set DB_ROOT_PASSWORD "$(rand_hex)"
[ -n "$(env_get DB_USERNAME)" ] || env_set DB_USERNAME knet
[ -n "$(env_get DB_APP)" ] || env_set DB_APP kNet
[ -n "$(env_get DB_IT)" ] || env_set DB_IT kNet_it
[ -n "$(env_get DB_ES)" ] || env_set DB_ES kNet_es
[ -n "$(env_get DB_FR)" ] || env_set DB_FR kNet_fr
[ -n "$(env_get DB_AUDIT)" ] || env_set DB_AUDIT kNet_Audit
[ -n "$(env_get APP_PORT)" ] || env_set APP_PORT 8090

# La connessione di default del legacy è il DB applicativo MySQL.
env_set DB_CONNECTION mysql
env_set DB_CNCT_DEFAULT "$(env_get DB_APP kNet)"
env_set DB_DATABASE "$(env_get DB_APP kNet)"
# Host/porta interni al compose: le credenziali restano quelle del .env.
env_set DB_HOST mysql
env_set DB_PORT 3306
env_set REDIS_HOST redis
env_set REDIS_PORT 6379
env_set APP_ENV production
env_set APP_DEBUG false
# Il legacy usa la coda `jobs` su Redis per i report pianificati.
env_set QUEUE_DRIVER redis

if [ -n "$APP_URL_OVERRIDE" ]; then
    env_set APP_URL "$APP_URL_OVERRIDE"
fi
if [ -z "$(env_get APP_URL)" ]; then
    env_set APP_URL "http://localhost:$(env_get APP_PORT 8090)"
    warn "APP_URL non impostato: usato $(env_get APP_URL). Correggilo con --url."
fi

# ---- ERP Arca: chiedi host/utente/password se mancanti --------------------------
if [ -z "$(env_get ARCA_IT_HOST)" ]; then
    if [ -t 0 ]; then
        printf '\n' >&2
        log "Connessione al database ERP Arca (PostgreSQL, sola lettura)"
        ask ARCA_HOST "Host Arca"
        ask ARCA_DATABASE "Database Arca (Italia)" "italia"
        ask ARCA_USERNAME "Utente Arca"
        ask_secret ARCA_PASSWORD "Password Arca"
        if [ -n "${ARCA_HOST:-}" ]; then
            # Stesso server/credenziali per le tre ditte: cambia solo il database.
            env_set ARCA_IT_HOST "$ARCA_HOST"
            env_set ARCA_IT_DATABASE "${ARCA_DATABASE:-italia}"
            env_set ARCA_IT_USERNAME "${ARCA_USERNAME:-}"
            env_set ARCA_IT_PASSWORD "${ARCA_PASSWORD:-}"
            env_set ARCA_FR_HOST "$ARCA_HOST"
            env_set ARCA_FR_DATABASE "francia"
            env_set ARCA_FR_USERNAME "${ARCA_USERNAME:-}"
            env_set ARCA_FR_PASSWORD "${ARCA_PASSWORD:-}"
            env_set ARCA_ES_HOST "$ARCA_HOST"
            env_set ARCA_ES_DATABASE "spagna"
            env_set ARCA_ES_USERNAME "${ARCA_USERNAME:-}"
            env_set ARCA_ES_PASSWORD "${ARCA_PASSWORD:-}"
            log "Dati ERP Arca salvati nel .env (it/es/fr)"
        else
            warn "Host Arca non inserito: le pagine ERP non saranno raggiungibili."
        fi
    else
        warn "ARCA_IT_HOST non impostato (input non interattivo): pagine ERP non raggiungibili."
    fi
fi
[ -n "$(env_get ARCA_FALLBACK_CONNECTION)" ] || env_set ARCA_FALLBACK_CONNECTION arca_it
[ -n "$(env_get KNET_ARCA_READ_ONLY)" ] || env_set KNET_ARCA_READ_ONLY true
# Driver/porta ERP: default fissi, ereditati da kNet2.
for ditta in IT FR ES; do
    [ -n "$(env_get "ARCA_${ditta}_DRIVER")" ] || env_set "ARCA_${ditta}_DRIVER" pgsql
    [ -n "$(env_get "ARCA_${ditta}_PORT")" ] || env_set "ARCA_${ditta}_PORT" 5432
done

# ---- rete del reverse proxy -----------------------------------------------------
if [ "$WITH_PROXY" -eq 1 ]; then
    if docker network inspect webproxy >/dev/null 2>&1; then
        log "Rete 'webproxy' presente: l'app sarà raggiungibile da nginx-proxy-manager"
    else
        die "Rete Docker 'webproxy' inesistente: avvia prima nginx-proxy-manager, oppure ometti --with-proxy."
    fi
fi

# ---- build + avvio --------------------------------------------------------------
if [ "$DO_BUILD" -eq 1 ]; then
    log "Build immagine di produzione"
    "${COMPOSE[@]}" build
fi

log "Avvio container"
"${COMPOSE[@]}" up -d --remove-orphans

# ---- attesa applicazione --------------------------------------------------------
log "Attendo che l'applicazione risponda"
READY=0
for _ in $(seq 1 60); do
    if "${COMPOSE[@]}" exec -T app php artisan --version >/dev/null 2>&1; then
        READY=1
        break
    fi
    sleep 2
done
if [ "$READY" -ne 1 ]; then
    "${COMPOSE[@]}" logs --tail 80 app || true
    die "L'app non risponde dopo l'attesa (vedi i log sopra)."
fi

# ---- database applicativi -------------------------------------------------------
# L'init script del container MySQL li crea SOLO al primo avvio del volume:
# su un volume già esistente (o dopo un --no-build su dati presenti) i DB delle
# ditte possono mancare. Li creiamo qui, in modo idempotente.
DB_USER="$(env_get DB_USERNAME knet)"
DB_PASS="$(env_get DB_PASSWORD)"
DB_ROOT="$(env_get DB_ROOT_PASSWORD)"

mysql_root() { # mysql_root <sql>...
    "${COMPOSE[@]}" exec -T mysql mysql -uroot -p"$DB_ROOT" -N -e "$*" 2>/dev/null
}

# Se il volume MySQL esiste già, la password di root è quella impostata al
# primo avvio: se il .env è stato rigenerato (o copiato da un altro ambiente)
# l'accesso fallisce. Meglio dirlo subito che far fallire 20 comandi dopo.
if ! mysql_root "SELECT 1" >/dev/null 2>&1; then
    printf '\033[1;31m[x]\033[0m Accesso root a MySQL fallito con DB_ROOT_PASSWORD del .env.\n' >&2
    printf '    Se il volume `knet-db-prod` esiste già, la password valida è quella\n' >&2
    printf '    usata al PRIMO avvio: ripristinala nel .env.\n' >&2
    printf '    Se stai ripartendo da zero puoi rimuovere solo i dati locali con:\n' >&2
    printf '      docker compose -f docker-compose.prod.yml down\n' >&2
    printf '      docker volume rm knet-legacy-prod_knet-db-prod\n' >&2
    printf '    poi rilanciare ./deploy.sh.\n' >&2
    exit 1
fi

log "Verifico i database applicativi"
DB_APP_NAME="$(env_get DB_APP kNet)"
DB_AUDIT_NAME="$(env_get DB_AUDIT kNet_Audit)"
for db in \
    "$DB_APP_NAME" \
    "$(env_get DB_IT kNet_it)" \
    "$(env_get DB_ES kNet_es)" \
    "$(env_get DB_FR kNet_fr)" \
    "$DB_AUDIT_NAME"; do
    EXISTS="$(mysql_root "SELECT 1 FROM information_schema.schemata WHERE schema_name='${db}'" | tr -d '[:space:]')"
    if [ "$EXISTS" != "1" ]; then
        log "  creo database '${db}'"
        mysql_root "CREATE DATABASE \`${db}\` CHARACTER SET utf8 COLLATE utf8_unicode_ci" >/dev/null
        mysql_root "GRANT ALL PRIVILEGES ON \`${db}\`.* TO '${DB_USER}'@'%'" >/dev/null
        mysql_root "FLUSH PRIVILEGES" >/dev/null
    fi
done

# ---- migrazioni -----------------------------------------------------------------
# NB: `migrate` senza --path esegue SOLO `database/migrations/*.php` (non entra
# nelle sottocartelle). Quindi:
#   - `database/migrations/kNet_DB/` NON viene eseguita: creerebbe le tabelle
#     Arca su MySQL, che ora vivono sul PostgreSQL ERP.
#   - `database/migrations/kNet_Audit/` va eseguita a parte, sul DB audit.
log "Migrazioni (DB applicativo MySQL: ${DB_APP_NAME})"
MIGRATED=0
for _ in $(seq 1 10); do
    if "${COMPOSE[@]}" exec -T app php artisan migrate --force; then
        MIGRATED=1
        break
    fi
    sleep 3
done
[ "$MIGRATED" -eq 1 ] || die "Migrazioni fallite (vedi output sopra)."

log "Migrazioni audit (DB ${DB_AUDIT_NAME})"
if ! "${COMPOSE[@]}" exec -T app \
    php artisan migrate --force --database="${DB_AUDIT_NAME}" \
    --path=database/migrations/kNet_Audit; then
    warn "Migrazioni audit non applicate: le pagine di audit potrebbero non funzionare."
fi

# ---- verifica schema (fail-fast) ------------------------------------------------
# Se una migrazione non è passata il container parte lo stesso e l'errore si vede
# solo a runtime (500 al login): meglio bloccarsi subito.
schemas_ok() {
    local sql="SELECT COUNT(*) FROM information_schema.tables
               WHERE table_schema IN ('$(env_get DB_APP kNet)','$(env_get DB_AUDIT kNet_Audit)')
                 AND table_name IN ('users','roles','activity_log','jobs','failed_jobs','AuditDomande')"
    mysql_root "$sql" | tr -d '[:space:]'
}

log "Verifica schema"
TABLES="$(schemas_ok)"
if [ "$TABLES" != "6" ]; then
    die "Tabelle mancanti (attese 6 fra users/roles/activity_log/jobs/failed_jobs/AuditDomande, trovate ${TABLES:-0}): 'migrate' non è stato applicato."
fi

# ---- verifica connessioni (MySQL + ERP) -----------------------------------------
log "Verifica connessioni applicative"
# NB: serve `require vendor/autoload.php` prima di `bootstrap/app.php`, altrimenti
# "Class Illuminate\Foundation\Application not found".
check_conn() { # check_conn <connection>...
    local conns="" c
    for c in "$@"; do conns="${conns}'${c}',"; done
    "${COMPOSE[@]}" exec -T app php -r "
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\$ok = true;
foreach ([${conns}] as \$db) {
    try { DB::connection(\$db)->getPdo(); } catch (Throwable \$e) { fwrite(STDERR, \$db.': '.\$e->getMessage().PHP_EOL); \$ok = false; }
}
exit(\$ok ? 0 : 1);
"
}

if ! check_conn "$(env_get DB_APP kNet)" "$(env_get DB_IT kNet_it)" \
    "$(env_get DB_ES kNet_es)" "$(env_get DB_FR kNet_fr)" "$(env_get DB_AUDIT kNet_Audit)"; then
    die "Il DB applicativo MySQL non è raggiungibile (vedi errore sopra)."
fi

if ! check_conn "$(env_get ARCA_FALLBACK_CONNECTION arca_it)"; then
    warn "Il DB ERP PostgreSQL non è raggiungibile: le pagine Documenti/Clienti/Scadenze daranno errore finché non lo è."
fi

# ---- cache e permessi -----------------------------------------------------------
log "Ottimizzazioni (config/view cache) e storage link"
"${COMPOSE[@]}" exec -T app php artisan config:cache >/dev/null
"${COMPOSE[@]}" exec -T app php artisan view:cache >/dev/null
"${COMPOSE[@]}" exec -T app php artisan storage:link >/dev/null 2>&1 || true

# ---- warm-up cache Google Maps --------------------------------------------------
if [ "$DO_WARM_GMAPS" -eq 1 ]; then
    log "Precarico la cache Google Maps dei report visite (può richiedere minuti)"
    if "${COMPOSE[@]}" exec -T app php artisan visit:warm-gmaps-cache; then
        log "Cache Google Maps precaricata"
    else
        warn "Warm-up della cache Google Maps fallito: i report visite resteranno lenti al primo accesso."
    fi
fi

# ---- health check ---------------------------------------------------------------
if [ "$DO_HEALTH" -eq 1 ]; then
    log "Health check HTTP su /login"
    HEALTHY=0
    for _ in $(seq 1 30); do
        if "${COMPOSE[@]}" exec -T app php -r 'exit(@get_headers("http://127.0.0.1/login") === false ? 1 : 0);' 2>/dev/null; then
            HEALTHY=1
            break
        fi
        sleep 2
    done
    if [ "$HEALTHY" -ne 1 ]; then
        "${COMPOSE[@]}" logs --tail 60 app || true
        die "Health check fallito: /login non risponde."
    fi
fi

# ---- riepilogo ------------------------------------------------------------------
APP_PORT_VAL="$(env_get APP_PORT 8090)"
APP_URL_VAL="$(env_get APP_URL)"

log "Deploy completato"
printf '  URL locale      : http://localhost:%s\n' "$APP_PORT_VAL"
printf '  APP_URL         : %s\n' "$APP_URL_VAL"
if [ "$WITH_PROXY" -eq 1 ]; then
    printf '  Reverse proxy   : raggiungibile da NPM su http://knet-legacy-app:80\n'
    printf '                    (Proxy Host → Forward Hostname: knet-legacy-app, Port: 80)\n'
fi
printf '  Migrazioni      : applicate\n'
printf '  Dati            : NON importati (vedi howto.DumpImportDB.md)\n'
printf '\n  Log:  ./deploy.sh non li segue — usa `docker compose -f docker-compose.prod.yml logs -f`\n'
