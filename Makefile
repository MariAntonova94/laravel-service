.PHONY: init up down logs seed test analyse style fix-style quality clean

init:
	@test -f .env || cp .env.example .env
	docker compose up -d --build
	docker compose exec app php artisan db:seed --force

up:
	docker compose up -d

down:
	docker compose down

logs:
	docker compose logs -f --tail=200

seed:
	docker compose exec app php artisan db:seed --force

test:
	docker compose exec app php artisan test

analyse:
	docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G

style:
	docker compose exec app vendor/bin/pint --test

fix-style:
	docker compose exec app vendor/bin/pint

quality:
	docker compose exec app composer quality

clean:
	docker compose down -v --remove-orphans
