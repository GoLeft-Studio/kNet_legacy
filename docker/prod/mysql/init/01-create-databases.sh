#!/bin/bash
# ============================================================
# kNet (legacy) — inizializzazione del DB MySQL applicativo
#
# Gira UNA SOLA VOLTA, al primo avvio del volume `knet-db-prod`
# (docker-entrypoint-initdb.d di mysql:5.7). Il database principale
# `$MYSQL_DATABASE` viene creato dall'immagine; qui creiamo quelli per ditta
# e l'audit, che `config/database.php` e `app/Helpers/RedisUser.php` si
# aspettano di trovare.
#
# NB: l'ERP Arca (doctes, scadenze, anagrafe, magart, …) NON è qui: vive nel
# PostgreSQL esterno. Questi DB contengono solo utenti/ruoli, WebModels (w_*)
# e l'audit.
# ============================================================
set -euo pipefail

DB_IT="${DB_IT:-kNet_it}"
DB_ES="${DB_ES:-kNet_es}"
DB_FR="${DB_FR:-kNet_fr}"
DB_AUDIT="${DB_AUDIT:-kNet_Audit}"

for db in "$DB_IT" "$DB_ES" "$DB_FR" "$DB_AUDIT"; do
    echo "Creating database $db ..."
    mysql --protocol=socket -uroot -p"$MYSQL_ROOT_PASSWORD" <<-EOSQL
		CREATE DATABASE IF NOT EXISTS \`$db\`
			CHARACTER SET utf8 COLLATE utf8_unicode_ci;
		GRANT ALL PRIVILEGES ON \`$db\`.* TO '$MYSQL_USER'@'%';
EOSQL
done

echo "kNet databases ready."
