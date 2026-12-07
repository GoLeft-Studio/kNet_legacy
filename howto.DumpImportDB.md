# Migrazione dati: vecchio server → nuovo MySQL (kNet legacy)

Guida operativa per portare i **dati applicativi** del vecchio impianto kNet
sul nuovo stack Docker (`kNet/docker-compose.prod.yml`).

## 1. Cosa si migra e cosa no

Il legacy ora legge da **due** sorgenti:

| Dati | Dove vivono ORA | Si migrano? |
|---|---|---|
| Tabelle ERP Arca (`anagrafe`, `doctes`, `docrig`, `scadenze`, `listini`, …) | PostgreSQL esterno `172.16.2.111` (`italia`/`francia`/`spagna`) | **NO** — già lette dal nuovo stack via connessioni `arca_it`/`arca_fr`/`arca_es` |
| Tabelle web `w_*` (`w_visite`, `w_rubrica`, `w_doctes`, `w_ddtok`, `w_listok`, `w_modricfat`, `w_mod_carp_01`, `w_mcarp01_sys*`, `w_cont_sysmkt`, `w_system_mkt`, `w_docrig`) | MySQL, un DB per ditta | **SÌ** |
| Utenti, ruoli/permessi (Laratrust), `jobs`, `failed_jobs`, `activity_log`, `log_location`, `user_events`, `listReports`, `userAutoReports`, `currency`, `password_resets` | MySQL, DB `kNet` | **SÌ** |
| Audit (`AuditDomande`, `AuditModels`, `AuditRisposteRighe`, `AuditRisposteTeste`) | MySQL, DB `kNet_Audit` | **SÌ** |

I database MySQL del vecchio impianto sono 5 (+1 di sviluppo, da **non** migrare):

```
kNet        → utenti, ruoli, code, log, report
kNet_it     → w_* della ditta IT   (+ tabelle Arca: da ESCLUDERE)
kNet_es     → w_* della ditta ES   (+ tabelle Arca: da ESCLUDERE)
kNet_fr     → w_* della ditta FR   (+ tabelle Arca: da ESCLUDERE)
kNet_Audit  → audit
kNet_Audit_Dev → NON migrare
```

Le tabelle Arca dentro `kNet_it`/`kNet_es`/`kNet_fr` sono **51** e vanno
escluse: il nuovo stack le legge dal PostgreSQL ERP, quindi una copia locale
sarebbe solo peso morto e fonte di dati stantii.

```
agenti anagclas anagrafe aspbeni cligrp codalt crediti_st destinaz dipendenti
distbase docrig doctes isocause isornc isornt listini lotti magalias magana
magart magcls maggiac maggiacl maggrp maglang magmov magoi nazioni pagament
provinc rit_ana rit_enasarco rit_mov scadenze settori sollec staticf u_anagnote
u_budgana u_budget_perc u_codalt u_listin u_promo u_promolis u_rncart u_rncartst
u_rncdoc u_scadcre u_statabc u_statfatt u_statfatt_art u_targetag vettori zone
```

---

## 2. Comandi da eseguire sul VECCHIO server

Servono le credenziali di root (o di un utente con `SELECT` + `LOCK TABLES` su
tutti i DB). Sostituire `VECCHIO_HOST`, `UTENTE`, `PASSWORD`.

> Il vecchio server è MariaDB 10.3/MySQL 5.x: usare il **suo** `mysqldump`
> (versione client uguale o superiore al server), non quello del nuovo stack.

### 2.1 Preparazione

```bash
# Directory di lavoro con spazio sufficiente (i dump pesano qualche centinaio di MB)
mkdir -p ~/knet-dump-$(date +%Y%m%d) && cd ~/knet-dump-$(date +%Y%m%d)

# Verifica di quali DB dispone il vecchio server
mysql -h VECCHIO_HOST -u UTENTE -p -N -e "SHOW DATABASES;" | grep -i knet
```

### 2.2 Dump del DB applicativo `kNet` (utenti, ruoli, code, log, report)

```bash
mysqldump -h VECCHIO_HOST -u UTENTE -p \
  --single-transaction --quick --no-tablespaces \
  --default-character-set=utf8 \
  --routines --triggers \
  --set-gtid-purged=OFF \
  kNet > 01-kNet.sql
```

`--set-gtid-purged=OFF` non esiste in MariaDB: se il comando si lamenta,
toglierlo (nessun problema, il nuovo server non usa GTID).
`--no-tablespaces` evita `Access denied ... PROCESS` sui server vecchi.

### 2.3 Dump delle ditte, **escludendo** le 51 tabelle Arca

```bash
# Elenco delle tabelle da escludere (una riga, riusato nei 3 comandi)
ARCA="agenti anagclas anagrafe aspbeni cligrp codalt crediti_st destinaz dipendenti distbase docrig doctes isocause isornc isornt listini lotti magalias magana magart magcls maggiac maggiacl maggrp maglang magmov magoi nazioni pagament provinc rit_ana rit_enasarco rit_mov scadenze settori sollec staticf u_anagnote u_budgana u_budget_perc u_codalt u_listin u_promo u_promolis u_rncart u_rncartst u_rncdoc u_scadcre u_statabc u_statfatt u_statfatt_art u_targetag vettori zone"

for DITTA in it es fr; do
  DB="kNet_${DITTA}"
  IGN=""
  for T in $ARCA; do IGN="$IGN --ignore-table=${DB}.${T}"; done

  mysqldump -h VECCHIO_HOST -u UTENTE -p \
    --single-transaction --quick --no-tablespaces \
    --default-character-set=utf8 \
    --routines --triggers \
    $IGN \
    "$DB" > "02-${DB}.sql"
done
```

Verifica che i tre file contengano **solo** tabelle `w_*`:

```bash
for DITTA in it es fr; do
  echo "== kNet_${DITTA} =="
  grep -oE "^CREATE TABLE \`[^\`]+\`" "02-kNet_${DITTA}.sql" | sed 's/.*`\(.*\)`/\1/' | tr '\n' ' '
  echo
done
```

Atteso: tutte le tabelle iniziano con `w_`. Se compare `anagrafe`, `doctes`,
… il ciclo di esclusione non è passato.

### 2.4 Dump dell'audit

```bash
mysqldump -h VECCHIO_HOST -u UTENTE -p \
  --single-transaction --quick --no-tablespaces \
  --default-character-set=utf8 \
  kNet_Audit > 03-kNet_Audit.sql
```

### 2.5 Trasferimento sul nuovo server

```bash
# Dal vecchio verso il nuovo (oppure via scp dal proprio PC)
scp 0*.sql NUOVO_UTENTE@NUOVO_HOST:/tmp/knet-import/
```

Se i dump vengono passati per Windows, trasferirli in **binario**
(`scp`/`WinSCP` modalità binaria): un fine-riga convertito `CRLF` rompe le
`INSERT` con `\n` nei campi di testo.

---

## 3. Comandi da eseguire sul NUOVO server

Tutti i comandi si lanciano dalla cartella `kNet/` (dove sta
`docker-compose.prod.yml`), salvo diversa indicazione.

> ⚠️ Lo script `docker/prod/mysql/init/01-create-databases.sh` crea i DB
> **solo al primo avvio**, quando il volume `knet-db-prod` è vuoto.
> L'import va fatto **dopo** il primo `up`, con i container già attivi.

### 3.1 Avvio dello stack e creazione dei database

```bash
cd kNet

# Allineare .env alle chiavi attese (vedi docker/prod/env.prod.example):
#   APP_KEY, DB_APP/DB_IT/DB_ES/DB_FR/DB_AUDIT,
#   DB_USERNAME, DB_PASSWORD, DB_ROOT_PASSWORD,
#   ARCA_IT_*/ARCA_ES_*/ARCA_FR_*, REDIS_HOST, QUEUE_DRIVER
vi .env

./deploy.sh                    # build + up + 5 DB + migrazioni + cache + health check
# oppure, se l'app è dietro nginx-proxy-manager:
# ./deploy.sh --with-proxy --url https://knet.example.com
```

`deploy.sh` crea i database mancanti e applica le migrazioni in modo
idempotente: è il percorso consigliato anche al posto di `make build && make up`
(che resta disponibile come equivalente manuale).

```bash
make build
make up
make migrate

# Verifica
make mysql-shell
```

Dentro la shell MySQL:

```sql
SHOW DATABASES LIKE 'kNet%';
-- atteso: kNet, kNet_Audit, kNet_es, kNet_fr, kNet_it
```

### 3.2 Import dei dump

Dal **nuovo server** (fuori dai container), con i file in `/tmp/knet-import/`:

```bash
cd /tmp/knet-import
MYSQL="docker exec -i knet-prod-db mysql -uroot -p$DB_ROOT_PASSWORD"
```

`DB_ROOT_PASSWORD` è quello scritto in `kNet/.env`: esportarlo nella shell
prima di procedere (`export DB_ROOT_PASSWORD='...'`) oppure incollare la
password nel comando.

> **Da DBeaver (LAN)**: il servizio `mysql` pubblica la porta **3307**
sull'host (`DB_PUBLISH_PORT`, default 3307). Collegarsi con
> Host = IP del server, Porta = `3307`, Utente = `DB_USERNAME` del `.env`,
> Password = `DB_PASSWORD`. `make mysql-lan` stampa i valori. Da DBeaver si
> possono importare i `.sql`: *Database Navigator → tasto destro sul DB →
> Execute SQL script* (i file grandi conviene comunque passarli da `mysql`,
> vedi sotto: la CLI è più veloce e non va in timeout).
>
> Finito l'import, per richiudere la porta: `DB_PORT_BIND=127.0.0.1` nel `.env`
> e `docker compose -f docker-compose.prod.yml up -d mysql`.

```bash
# 1) DB applicativo
$MYSQL kNet < 01-kNet.sql

# 2) Ditte (solo tabelle w_*)
$MYSQL kNet_it < 02-kNet_it.sql
$MYSQL kNet_es < 02-kNet_es.sql
$MYSQL kNet_fr < 02-kNet_fr.sql

# 3) Audit
$MYSQL kNet_Audit < 03-kNet_Audit.sql
```

Se compare `ERROR 1273 (HY000): Unknown collation: 'utf8mb4_...'`, il dump
viene da un server più recente: rigenerarlo aggiungendo
`--default-character-set=utf8` (già presente nei comandi sopra). Il nuovo
MySQL 8.4 accetta `utf8`/`utf8_unicode_ci` senza problemi.

### 3.3 Verifica post-import

```bash
docker exec knet-prod-db mysql -uroot -p"$DB_ROOT_PASSWORD" -N -e "
  SELECT 'kNet.users',        COUNT(*) FROM kNet.users
  UNION ALL SELECT 'kNet.roles',       COUNT(*) FROM kNet.roles
  UNION ALL SELECT 'kNet.activity_log',COUNT(*) FROM kNet.activity_log
  UNION ALL SELECT 'kNet_it.w_rubrica',COUNT(*) FROM kNet_it.w_rubrica
  UNION ALL SELECT 'kNet_it.w_visite', COUNT(*) FROM kNet_it.w_visite
  UNION ALL SELECT 'kNet_es.w_rubrica',COUNT(*) FROM kNet_es.w_rubrica
  UNION ALL SELECT 'kNet_fr.w_rubrica',COUNT(*) FROM kNet_fr.w_rubrica
  UNION ALL SELECT 'kNet_Audit.AuditDomande', COUNT(*) FROM kNet_Audit.AuditDomande;"
```

Confrontare i numeri con il vecchio server (`SELECT COUNT(*)` sugli stessi
DB). Il conteggio deve coincidere riga per riga.

Controllo che **nessuna** tabella Arca sia finita su MySQL:

```bash
docker exec knet-prod-db mysql -uroot -p"$DB_ROOT_PASSWORD" -N -e "
  SELECT table_schema, table_name
  FROM information_schema.tables
  WHERE table_schema IN ('kNet','kNet_it','kNet_es','kNet_fr','kNet_Audit')
    AND table_name IN ('anagrafe','doctes','docrig','scadenze','listini','magart','agenti','zone','vettori');"
```

Atteso: **nessuna riga**.

### 3.4 Cache, permessi e accesso

Se si è usato `deploy.sh`, cache e storage link sono già a posto: ri-eseguire
`make optimize` solo dopo aver toccato `.env` o `config/`.

```bash
make optimize   # config:cache + view:cache dentro il container app
make logs       # controlla che non ci siano errori di connessione
```

Poi un login reale su `http://NUOVO_HOST:8090/login` con un utente migrato.

Se l'app sta dietro nginx-proxy-manager, in NPM creare un Proxy Host
(Scheme `http`, Forward Hostname `knet-legacy-app`, Port `80`, SSL
Let's Encrypt + Force SSL) e impostare `APP_URL=https://<dominio>` nel `.env`
seguito da `make optimize`: con `APP_URL` https i link generati sono `https://`.
Dettagli in `docker/prod/README.md`, sezione «Dietro nginx-proxy-manager».

---

## 4. Differenze attese rispetto al vecchio impianto

- **Utenti**: la tabella `users` ha una colonna `ditta` (`it`/`es`/`fr`) e
  `is_active`. Un utente disattivato resta disattivato.
- **Permessi**: Laratrust (`roles`, `permissions`, `role_user`,
  `permission_role`, `permission_user`) viene copiato integralmente.
- **Sessioni**: non si migrano. Tutti gli utenti rifanno il login.
- **Password**: hash bcrypt invariati — le credenziali continuano a funzionare.
- **Code**: `jobs` e `failed_jobs` si possono migrare (fatto sopra) ma i job
  pendenti del vecchio impianto non hanno senso nel nuovo: se danno problemi
  svuotarli con `TRUNCATE jobs; TRUNCATE failed_jobs;`.
- **Email**: `MAIL_HOST` deve puntare all'SMTP reale. Il servizio `mailpit`
  (profilo `mail`) è solo per verifica e *cattura* i messaggi.

---

## 5. Rollback

Il vecchio impianto resta intatto: questa procedura **non scrive** nulla sul
vecchio server (solo `SELECT`/dump). In caso di problemi si torna al vecchio
host senza perdita di dati; per ripartire da zero sul nuovo:

```bash
cd kNet
make down
docker volume rm knet-legacy-prod_knet-db-prod   # ⚠️ distrugge i dati MySQL
./deploy.sh          # ricrea DB, schema e cache
```

(`make clean` fa la stessa cosa ma rimuove **anche** i volumi dello storage:
usarlo solo se si vuole ripartire davvero da zero.)
