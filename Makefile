.PHONY: test stan cs cs-fix check db fixtures up stop

test:
	docker compose run --rm -e APP_ENV=test php vendor/bin/phpunit $(T)

stan:
	docker compose run --rm --no-deps php vendor/bin/phpstan analyse --no-progress

cs:
	docker compose run --rm --no-deps php vendor/bin/php-cs-fixer check --diff

cs-fix:
	docker compose run --rm --no-deps php vendor/bin/php-cs-fixer fix

check: stan cs test

db:
	docker compose up -d --wait db
	docker compose run --rm php bin/console doctrine:database:create --if-not-exists
	docker compose run --rm php bin/console doctrine:migrations:migrate --no-interaction
	docker compose run --rm -e APP_ENV=test php bin/console doctrine:database:create --if-not-exists
	docker compose run --rm -e APP_ENV=test php bin/console doctrine:migrations:migrate --no-interaction

fixtures:
	docker compose up -d --wait db
	docker compose run --rm php bin/console app:fixtures:load

up:
	docker compose up -d --wait php db

stop:
	docker compose stop php db
