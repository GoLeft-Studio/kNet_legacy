# ============================================================
# kNet (legacy) — Production image (multi-stage)
# Runtime: nginx 1.30.x + PHP-FPM 7.4 + supervisord
#
# --- Perché PHP 7.4 e non 8.x ---
# Il progetto è Laravel 5.6 (composer.json: php ^7.1.3) e su PHP 8 non compila:
#   PHP Fatal error: During inheritance of ArrayAccess: Uncaught ErrorException:
#   Return type of Illuminate\Support\Collection::offsetExists($key) ...
#
# --- Perché Debian 12 (bookworm) e non bullseye ---
# `bullseye` è fuori supporto dal 2026-08-31 e i suoi pacchetti vivono ormai solo
# in archive.debian.org (l'ultima revisione php7.4 è 7.4.33-1+deb11u12, build
# agosto 2026): non arriveranno più patch di sicurezza. `bookworm` (oldstable) è
# invece ancora supportata, quindi il sistema base continua a ricevere
# aggiornamenti per libc/openssl/curl/ecc.
#
# --- Da dove arriva PHP 7.4 patchato, allora? ---
# PHP 7.4 è EOL upstream dal 2022-11-28; Debian 12 non lo pacchettizza. Usiamo il
# repository di Ondřej Surý (packages.sury.org, lo stesso maintainer PHP di
# Debian), che mantiene 7.4 per bookworm con i backport di sicurezza. Al
# momento della scrittura: 1:7.4.33-38+debsuryorg12.1+1 (build 2026-11-20).
# Le estensioni sono già compilate (`php7.4-pgsql`, `php7.4-mysql`, ...): niente
# `docker-php-ext-install`, quindi il build non compila PHP.
#
# --- Perché nginx non è quello di Debian ---
# Il pacchetto Debian bookworm è nginx 1.22.1: le correzioni della serie CVE
# 2025/2026 (ngx_http_rewrite, HTTP/2, map, slice, ...) sono nel ramo 1.26+/1.30.
# Usiamo il repository ufficiale nginx.org (`nginx` stable, oggi 1.30.8) e lo
# fissiamo con apt pin così Debian non lo sovrascrive.
# ============================================================

ARG DEBIAN_RELEASE=bookworm

# ---------- Stage 1: dipendenze PHP (composer) ----------
FROM debian:${DEBIAN_RELEASE}-slim AS vendor

ARG DEBIAN_RELEASE
ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update -qq \
    && apt-get install -y --no-install-recommends ca-certificates curl gnupg \
    && rm -rf /var/lib/apt/lists/*

# PHP 7.4 CLI da Sury: serve solo a `composer install` / `dump-autoload`.
RUN curl -fsSL -o /usr/share/keyrings/deb.sury.org-php.gpg https://packages.sury.org/php/apt.gpg \
    && echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ ${DEBIAN_RELEASE} main" \
        > /etc/apt/sources.list.d/sury-php.list \
    && apt-get update -qq \
    && apt-get install -y --no-install-recommends \
        php7.4-cli php7.4-mbstring php7.4-xml php7.4-zip \
        # richieste da composer: alexpechkarev/google-maps (ext-curl) e
        # phpoffice/phpspreadsheet via maatwebsite/excel (ext-gd)
        php7.4-curl php7.4-gd \
        git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
# `--no-scripts`: gli script di post-autoload-dump richiamano artisan, che qui
# non ha ancora il codice applicativo.
RUN composer install --no-dev --no-scripts --no-autoloader \
        --prefer-dist --no-interaction --no-progress

COPY . .
RUN composer dump-autoload --optimize --no-dev


# ---------- Stage 2: runtime ----------
# NB: NESSUNO stage di build degli asset frontend. `public/css`, `public/js` e
# `public/mix-manifest.json` sono COMMITTATI in git (output dell'ultimo build
# laravel-mix): ricompilarli in immagine fallisce sulle dipendenze dev del 2018
# (node-gyp richiede python) e non serve. Per aggiornarli: `npm run production`
# in locale + commit.
FROM debian:${DEBIAN_RELEASE}-slim AS runtime

ARG DEBIAN_RELEASE
ENV DEBIAN_FRONTEND=noninteractive

# --- Repo PHP 7.4 (Sury) + nginx ufficiale, con pin ---
RUN apt-get update -qq \
    && apt-get install -y --no-install-recommends ca-certificates curl gnupg \
    && curl -fsSL -o /usr/share/keyrings/deb.sury.org-php.gpg https://packages.sury.org/php/apt.gpg \
    && echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ ${DEBIAN_RELEASE} main" \
        > /etc/apt/sources.list.d/sury-php.list \
    && curl -fsSL https://nginx.org/keys/nginx_signing.key \
        | gpg --dearmor -o /usr/share/keyrings/nginx-archive-keyring.gpg \
    && echo "deb [signed-by=/usr/share/keyrings/nginx-archive-keyring.gpg] https://nginx.org/packages/debian/ ${DEBIAN_RELEASE} nginx" \
        > /etc/apt/sources.list.d/nginx.list \
    && printf 'Package: nginx*\nPin: origin nginx.org\nPin-Priority: 1001\n' \
        > /etc/apt/preferences.d/nginx-org

RUN apt-get update -qq \
    && apt-get install -y --no-install-recommends \
        nginx supervisor git \
        php7.4-fpm php7.4-cli php7.4-pgsql php7.4-mysql \
        php7.4-mbstring php7.4-xml php7.4-zip php7.4-bcmath php7.4-intl \
        php7.4-gd php7.4-curl php7.4-opcache \
        default-mysql-client postgresql-client \
        # Librerie richieste dal binario vendor/h4cc/wkhtmltopdf-amd64 (export PDF):
        # senza libXrender carica fallisce con
        # "error while loading shared libraries: libXrender.so.1".
        libxrender1 libxext6 libx11-6 libfontconfig1 fontconfig fonts-dejavu-core \
    && rm -rf /var/lib/apt/lists/*

# Configurazione applicativa del container.
# Path diversi rispetto a bullseye: PHP viene dal pacchetto Debian/Sury
# (/etc/php/7.4/...) e nginx da nginx.org (/etc/nginx/conf.d/, utente `nginx`).
COPY docker/prod/php.ini          /etc/php/7.4/fpm/conf.d/zz-knet.ini
COPY docker/prod/php-fpm.conf     /etc/php/7.4/fpm/pool.d/zz-knet.conf
COPY docker/prod/nginx.conf       /etc/nginx/conf.d/default.conf
COPY docker/prod/supervisord.conf /etc/supervisor/conf.d/knet.conf
COPY docker/prod/supervisord-queue-jobs.conf   /etc/supervisor/workers/queue-jobs.conf
COPY docker/prod/supervisord-queue-emails.conf /etc/supervisor/workers/queue-emails.conf
COPY docker/prod/entrypoint.sh    /entrypoint.sh
RUN chmod +x /entrypoint.sh \
    # il pool Debian ascolta su socket unix: il nostro `zz-knet.conf` ridefinisce
    # `listen = 127.0.0.1:9000`, quindi `www.conf` va disattivato per non avere
    # due pool con lo stesso nome.
    && rm -f /etc/php/7.4/fpm/pool.d/www.conf \
    && printf '#!/bin/sh\nexit 101\n' > /usr/sbin/policy-rc.d && chmod +x /usr/sbin/policy-rc.d \
    && rm -f /var/log/nginx/access.log /var/log/nginx/error.log

WORKDIR /var/www/html

COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor

ENV APP_ENV=production \
    APP_DEBUG=false

EXPOSE 80

ENTRYPOINT ["/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/knet.conf"]
