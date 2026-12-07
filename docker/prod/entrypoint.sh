#!/bin/sh
# ============================================================
# kNet (legacy) — entrypoint del container applicativo
# Laravel 5.6 / PHP 7.4
# ============================================================

set -e

cd /var/www/html

# ------------------------------------------------------------------
# Attesa del DB MySQL applicativo (best effort, bounded).
# Il DB ERP PostgreSQL è ESTERNO (172.16.2.111): non lo aspettiamo qui,
# un eventuale disallineamento non deve impedire l'avvio del web server.
# ------------------------------------------------------------------
if [ -n "$DB_HOST" ]; then
    echo "Waiting for MySQL at ${DB_HOST}:${DB_PORT:-3306}..."
    i=0
    until php -r "exit(@fsockopen('$DB_HOST', '${DB_PORT:-3306}', \$e, \$s, 2) ? 0 : 1);" 2>/dev/null; do
        i=$((i + 1))
        if [ "$i" -ge 30 ]; then
            echo "MySQL not reachable after 30 attempts, continuing anyway."
            break
        fi
        sleep 2
    done
fi

# ------------------------------------------------------------------
# Ottimizzazioni solo se esplicitamente richiesto (primo deploy / dopo
# un cambio di configurazione). Il container `app` non le rifà ad ogni
# riavvio: `deploy.sh` / `make prod-deploy` le eseguono una volta.
#
# NB: `route:cache` NON è usato — routes/web.php contiene closure e
# Laravel 5.6 non le serializza (fallirebbe con
# "Unable to prepare route [...] for serialization").
# ------------------------------------------------------------------
if [ "${RUN_OPTIMIZE:-false}" = "true" ]; then
    php artisan config:cache
    php artisan view:cache
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
    # Le migrazioni di database/migrations/kNet_Audit non sono nella cartella
    # principale: `migrate` senza --path non le vede.
    php artisan migrate --force --database="${DB_AUDIT:-kNet_Audit}" \
        --path=database/migrations/kNet_Audit || true
fi

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# storage/app/public → public/storage (allegati, PDF generati). Idempotente.
php artisan storage:link 2>/dev/null || true

exec "$@"
