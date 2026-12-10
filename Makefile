# JobBrew: every command runs in Docker. "make" alone lists them.

SHELL := /bin/bash
.DEFAULT_GOAL := help

COMPOSE := docker compose
EXEC := $(COMPOSE) exec app
ARTISAN := $(EXEC) php artisan

# Reads a value from .env, falling back to a default (usage: $(call env,KEY,default)).
env = $(or $(shell grep -E '^$(1)=' .env 2>/dev/null | tail -1 | cut -d= -f2-),$(2))

.PHONY: help up down restart build logs ps shell artisan user seed-profile seed-demo test docs backup smoke

help: ## List the available commands
	@grep -hE '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  make %-9s %s\n", $$1, $$2}'

.env:
	@./docker/bin/init-env.sh

up: .env ## Build if needed, start every service and wait until they are ready
	$(COMPOSE) up -d --build --wait --wait-timeout 1200
	@echo ""
	@echo "JobBrew  : http://127.0.0.1:$(call env,WEB_PORT,8460)"
	@echo "n8n      : http://127.0.0.1:$(call env,N8N_PORT,8461)"
	@echo "Mailpit  : http://127.0.0.1:$(call env,MAILPIT_PORT,8462)"
	@echo "Premier démarrage ? Créez votre compte avec : make user"

down: ## Stop every service (data is kept in the Docker volumes)
	$(COMPOSE) down

restart: ## Restart every service (after a change to .env, or to reload the queue worker)
	$(COMPOSE) restart

build: ## Rebuild the application image
	$(COMPOSE) build

logs: ## Follow the logs of every service (one service: make logs s=queue)
	$(COMPOSE) logs -f --tail=100 $(s)

ps: ## Show the state of every service
	$(COMPOSE) ps

shell: ## Open a shell in the app container
	$(EXEC) bash

artisan: ## Run an artisan command (example: make artisan c="migrate:status")
	$(ARTISAN) $(c)

user: ## Create the Filament account, or change its e-mail and password
	$(COMPOSE) exec -it app php artisan app:account

seed-profile: ## Load the real master profile from storage/app/private/profile.json (once)
	$(ARTISAN) db:seed --class=ProfileSeeder --force

seed-demo: ## Load the fictional demonstration (profile, offers), into an empty database only
	$(ARTISAN) db:seed --class=DemoSeeder --force

test: up ## Run every test: Pest, then Pest browser tests (example: make test f=LoginTest)
	$(EXEC) ./vendor/bin/pest $(if $(f),--filter=$(f),)

docs: up ## Regenerate the schema document, the screenshots and the 7 PDF of DOCS/
	$(ARTISAN) docs:schema
	$(EXEC) ./vendor/bin/pest --group=docs
	$(EXEC) node scripts/build-docs.mjs

backup: ## Back up MySQL and n8n into backups/ (14 kept)
	$(ARTISAN) app:backup

smoke: ## Check that Filament, n8n, Mailpit and the Claude Code CLI answer
	@./docker/bin/smoke.sh
