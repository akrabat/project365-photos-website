.PHONY: *

# Set SERVER, SSH_USER and SITE_DIR in deploy.mk (see deploy.mk.dist).
-include deploy.mk

UPDATE = sudo -u www-data php $(SITE_DIR)/app/bin/update.php --env-file=$(SITE_DIR)/project365.env

list:
	@grep -E '^[a-zA-Z%_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-30s\033[0m %s\n", $$1, $$2}'

check-config:
	@if [ -z "$(SERVER)" ] || [ -z "$(SSH_USER)" ] || [ -z "$(SITE_DIR)" ]; then \
		echo "Set SERVER, SSH_USER and SITE_DIR in deploy.mk (copy deploy.mk.dist)"; \
		exit 1; \
	fi

update: ## Install composer dependencies
	composer install --no-dev --optimize-autoloader

deploy: check-config update ## Copy this directory's code and vendor/ to the server and rebuild this year's page
	rsync -avz --delete \
		--exclude='.DS_Store' \
		--include='/assets/***' \
		--include='/bin/***' \
		--include='/src/***' \
		--include='/templates/***' \
		--include='/vendor/***' \
		--exclude='*' \
		./ $(SSH_USER)@$(SERVER):$(SITE_DIR)/app/
	ssh -t $(SSH_USER)@$(SERVER) "$(UPDATE)"

refresh: check-config ## Rebuild this year's page on the server, or the years in YEARS="2024 2025"
	ssh -t $(SSH_USER)@$(SERVER) "$(UPDATE) $(YEARS)"
