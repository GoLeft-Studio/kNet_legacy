# ============================================================
# kNet (legacy) — Comandi rapidi Docker (produzione)
#
# Il progetto nuovo (kNet2) ha il suo Makefile: qui ci sono solo i comandi
# del legacy, da eseguire da `kNet/`.
# ============================================================
PROD_COMPOSE := docker compose -f docker-compose.prod.yml
DEV_COMPOSE  := docker compose -f docker-compose.dev.yml

.PHONY: help deploy build up up-proxy down restart ps logs logs-app logs-queue logs-emails \
        logs-scheduler shell artisan optimize migrate storage-link mysql-shell \
        mysql-lan redis-cli mailpit clean \
        dev-up dev-down dev-build dev-logs dev-shell dev-artisan dev-migrate \
        dev-optimize dev-mysql-shell dev-fresh dev-ps

help: ## Mostra questo help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}'

deploy: ## Deploy completo: build + up + DB + migrazioni + cache + health check
	./deploy.sh

deploy-proxy: ## Come `deploy` ma collega il container alla rete `webproxy` (nginx-proxy-manager)
	./deploy.sh --with-proxy

build: ## Build dell'immagine di produzione (multi-stage)
	$(PROD_COMPOSE) build

up: ## Avvia lo stack legacy (app + queue-jobs + queue-emails + scheduler + mysql + redis)
	$(PROD_COMPOSE) up -d

up-proxy: ## Come `up` + rete `webproxy` per nginx-proxy-manager
	$(PROD_COMPOSE) -f docker-compose.proxy.yml up -d

down: ## Ferma lo stack (i volumi restano)
	$(PROD_COMPOSE) -f docker-compose.proxy.yml down

restart: ## Riavvia i container applicativi
	$(PROD_COMPOSE) restart app queue-jobs queue-emails scheduler

ps: ## Stato dei servizi
	$(PROD_COMPOSE) ps

logs: ## Log di tutti i servizi (follow)
	$(PROD_COMPOSE) logs -f

logs-app: ## Log applicativo Laravel (storage/logs/laravel.log), follow
	@$(PROD_COMPOSE) exec -T app sh -c 'mkdir -p storage/logs; touch storage/logs/laravel.log; tail -n 200 -F storage/logs/laravel.log'

logs-queue: ## Log dei worker della coda `jobs` (knet-jobs)
	$(PROD_COMPOSE) logs -f queue-jobs

logs-emails: ## Log dei worker della coda `emails` (knet-emails)
	$(PROD_COMPOSE) logs -f queue-emails

logs-scheduler: ## Log dello scheduler
	$(PROD_COMPOSE) logs -f scheduler

shell: ## Shell sh nel container app
	$(PROD_COMPOSE) exec app sh

artisan: ## Esegue artisan nel container (make artisan ARGS="route:list")
	$(PROD_COMPOSE) exec app php artisan $(ARGS)

optimize: ## Rigenera config/view cache (dopo un cambio di config o .env)
	$(PROD_COMPOSE) exec app php artisan config:cache
	$(PROD_COMPOSE) exec app php artisan view:cache

migrate: ## Migrazioni forzate (DB applicativo MySQL + DB audit)
	$(PROD_COMPOSE) exec app php artisan migrate --force
	$(PROD_COMPOSE) exec app php artisan migrate --force --database=$${DB_AUDIT:-kNet_Audit} --path=database/migrations/kNet_Audit

warm-gmaps: ## Precarica la cache Google Maps dei report visite (evita il 504)
	$(PROD_COMPOSE) exec app php artisan visit:warm-gmaps-cache $(ARGS)

storage-link: ## Ricrea il symlink public/storage
	$(PROD_COMPOSE) exec app php artisan storage:link

mysql-shell: ## Shell MySQL sul DB applicativo
	$(PROD_COMPOSE) exec mysql sh -c 'mysql -u"$$MYSQL_USER" -p"$$MYSQL_PASSWORD" "$$MYSQL_DATABASE"'

mysql-lan: ## Stampa host/porta/utente per collegarsi da DBeaver in LAN
	@printf 'Host: %s\nPorta: %s\nUtente: %s\nPassword: (vedi DB_PASSWORD in .env)\nDB: kNet, kNet_it, kNet_es, kNet_fr, kNet_Audit\n\n' \
		"$$(hostname -I | awk '{print $$1}')" "$${DB_PUBLISH_PORT:-3307}" \
		"$$($(PROD_COMPOSE) exec -T mysql sh -c 'printf %s "$$MYSQL_USER"')"; \
	printf 'Per chiudere la porta: aggiungi DB_PORT_BIND=127.0.0.1 al .env e riavvia mysql.\n'

redis-cli: ## redis-cli sul container redis
	$(PROD_COMPOSE) exec redis redis-cli

mailpit: ## Avvia Mailpit (profilo `mail`, UI su :8026)
	$(PROD_COMPOSE) --profile mail up -d mailpit

clean: ## Rimuove container, RETI e VOLUMI della produzione legacy
	@echo "ATTENZIONE: cancella i dati del DB applicativo legacy."
	$(PROD_COMPOSE) down -v

# ------------------------------------------------------------------
# Ambiente di SVILUPPO (docker-compose.dev.yml, porta 8091)
# Il codice è montato dal disco: le modifiche sono immediate, niente rebuild.
# ------------------------------------------------------------------
dev-up: ## [dev] Avvia lo stack di sviluppo su http://localhost:8091
	$(DEV_COMPOSE) up -d
	@printf '\nApp:      http://localhost:%s\nMailpit:  http://localhost:%s\nMySQL:    localhost:%s\n\n' \
		"$${DEV_APP_PORT:-8091}" "$${DEV_MAILPIT_UI_PORT:-8027}" "$${DEV_DB_PORT:-3308}"

dev-down: ## [dev] Ferma lo stack di sviluppo (i volumi restano)
	$(DEV_COMPOSE) down

dev-build: ## [dev] Ricostruisce l'immagine di sviluppo
	$(DEV_COMPOSE) build

dev-ps: ## [dev] Stato dei servizi di sviluppo
	$(DEV_COMPOSE) ps

dev-logs: ## [dev] Log di tutti i servizi di sviluppo (follow)
	$(DEV_COMPOSE) logs -f

dev-shell: ## [dev] Shell sh nel container app di sviluppo
	$(DEV_COMPOSE) exec app sh

dev-artisan: ## [dev] Esegue artisan (make dev-artisan ARGS="route:list")
	$(DEV_COMPOSE) exec app php artisan $(ARGS)

dev-migrate: ## [dev] Migrazioni (DB applicativo + DB audit)
	$(DEV_COMPOSE) exec app php artisan migrate --force
	$(DEV_COMPOSE) exec app php artisan migrate --force --database=$${DB_AUDIT:-kNet_Audit} --path=database/migrations/kNet_Audit

dev-optimize: ## [dev] Rigenera config/view cache
	$(DEV_COMPOSE) exec app php artisan config:cache
	$(DEV_COMPOSE) exec app php artisan view:cache

dev-mysql-shell: ## [dev] Shell MySQL sul DB di sviluppo
	$(DEV_COMPOSE) exec mysql sh -c 'mysql -u"$$MYSQL_USER" -p"$$MYSQL_PASSWORD" "$$MYSQL_DATABASE"'

dev-fresh: ## [dev] RICREA il DB di sviluppo da zero (cancella i dati)
	@echo "ATTENZIONE: cancella il DB di sviluppo."
	$(DEV_COMPOSE) down -v
	$(DEV_COMPOSE) up -d
	@sleep 15
	$(MAKE) dev-migrate

%:
	@: # catch-all per argomenti extra
