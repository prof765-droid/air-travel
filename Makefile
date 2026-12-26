.PHONY: test db up stop

test:
	docker compose run --rm -e APP_ENV=test php vendor/bin/phpunit $(T)

db:
	docker compose up -d --wait db
	docker compose run --rm php bin/console doctrine:database:create --if-not-exists
	docker compose run --rm php bin/console doctrine:migrations:migrate --no-interaction
	docker compose run --rm -e APP_ENV=test php bin/console doctrine:database:create --if-not-exists
	docker compose run --rm -e APP_ENV=test php bin/console doctrine:migrations:migrate --no-interaction

up:
	docker compose up -d --wait php db

stop:
	docker compose stop php db
