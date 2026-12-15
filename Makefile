#shellcheck disable=code
.PHONY: test-fresh init test lint

init:
	docker compose exec api bash -c ' \
		php artisan migrate:fresh \
		&& su -s /bin/sh www-data -c "php artisan passport:install --no-interaction" \
		&& php artisan key:generate \
	'

seed:
	docker compose exec api php artisan db:seed

seed-fresh: init seed

# Example: make test FILTER=tests/Jobs/ElasticSearchIndexInitTest.php
test:
	docker compose exec api bash -c 'LOG_CHANNEL=stderr LOG_LEVEL=debug vendor/bin/phpunit ${FILTER}'

test-fresh: init test

lint:
	docker compose exec api vendor/bin/pint --test -v

lint-fix:
	docker compose exec api vendor/bin/pint -v
