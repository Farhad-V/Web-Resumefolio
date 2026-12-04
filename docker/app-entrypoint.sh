#!/bin/sh
set -eu
# Secrets are local Compose files, never baked into the image.
export APP_KEY="$(cat /run/secrets/app_key)"
export DB_PASSWORD="$(cat /run/secrets/db_password)"
case "${1:-serve}" in
  identity-serve|identity-fixture|native-broker-fixture)
    export APP_ENV=testing
    export APP_KEY="$(cat /run/secrets/test_key)"
    export DB_DATABASE="$TEST_DB_DATABASE"
    export DB_USERNAME="$TEST_DB_USERNAME"
    export DB_PASSWORD="$(cat /run/secrets/test_password)"
    export MAIL_MAILER=array
    php /app/docker-target-guard.php test
    if [ "$1" = native-broker-fixture ]; then
      [ -f tests/Support/native-broker-fixture.php ] || exit 2
      exec php tests/Support/native-broker-fixture.php
    fi
    if [ "$1" = identity-serve ]; then
      exec php artisan serve --host=0.0.0.0 --port=8000
    fi
    if [ -f tests/Support/identity-fixture.php ]; then
      exec php tests/Support/identity-fixture.php
    fi
    exec php tests/Support/identity-journey.php
    ;;
esac
case "${1:-serve}" in
  serve)
    exec php artisan serve --host=0.0.0.0 --port=8000
    ;;
  migrate)
    php /app/docker-target-guard.php dev
    exec php artisan migrate --force --no-interaction
    ;;
  submissions-once)
    php /app/docker-target-guard.php dev
    php artisan submissions:dispatch-outbox
    exec php artisan queue:work database --queue=submissions --stop-when-empty --timeout=30 --tries=5 --max-time=30
    ;;
  check)
    export APP_ENV=testing
    export APP_KEY="$(cat /run/secrets/test_key)"
    export DB_DATABASE="$TEST_DB_DATABASE"
    export DB_USERNAME="$TEST_DB_USERNAME"
    export DB_PASSWORD="$(cat /run/secrets/test_password)"
    export MAIL_MAILER=array
    export SESSION_COOKIE="${SESSION_COOKIE}_test"
    export CACHE_PREFIX="${CACHE_PREFIX}_test"
    php /app/docker-target-guard.php test
    php artisan migrate --force --no-interaction
    # I38-T01a exercises the unmodified package schema only in the guarded
    # synthetic Core test database. Passport auto-discovery/routes stay disabled.
    if [ -d vendor/laravel/passport/database/migrations ]; then
      php /app/docker-target-guard.php test
      php artisan migrate --path=vendor/laravel/passport/database/migrations --force --no-interaction
    fi
    php vendor/bin/phpunit
    php vendor/bin/pint --test
    php vendor/bin/phpstan analyse --memory-limit=512M --no-progress
    ;;
  *) exec "$@" ;;
esac
