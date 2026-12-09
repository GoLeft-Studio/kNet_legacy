#!/bin/sh
# ============================================================
# kNet (legacy) — entrypoint dell'ambiente di SVILUPPO
#
# Perché esiste:
# in dev il codice è bind-montato dal disco (`.:/var/www/html`), quindi dentro
# il container finiscono anche i file generati sull'HOST da `php artisan`:
#   * `bootstrap/cache/packages.php` / `services.php` (`package:discover`)
#   * `bootstrap/cache/config.php` (se si è fatto `config:cache` in locale)
# L'host ha le dipendenze di SVILUPPO installate, l'immagine è costruita con
# `composer install --no-dev`: la cache dell'host elenca provider che
# nell'immagine non esistono e il boot muore con
#   Class 'Barryvdh\Debugbar\ServiceProvider' not found
#   Class 'Laravel\Dusk\DuskServiceProvider' not found
#
# Rimuovendo quei file, Laravel 5.6 li rigenera da solo leggendo
# `vendor/composer/installed.json` del vendor DELL'IMMAGINE (quello corretto).
# ============================================================

set -e

cd /var/www/html

rm -f bootstrap/cache/packages.php \
      bootstrap/cache/services.php \
      bootstrap/cache/config.php \
      bootstrap/cache/routes.php 2>/dev/null || true

# Poi si comporta come l'entrypoint di produzione (attesa MySQL, storage:link).
exec /entrypoint.sh "$@"
