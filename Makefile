.PHONY: test up stop

test:
	docker compose run --rm -e APP_ENV=test php vendor/bin/phpunit $(T)

up:
	docker compose up -d php

stop:
	docker compose stop php
