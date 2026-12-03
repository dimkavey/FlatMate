#!/bin/sh
set -e

case "$1" in
  test)
    # Testy: Pest, baza SQLite w pamięci (phpunit.xml)
    shift
    exec php artisan test "$@"
    ;;
  serve)
    # Aplikacja: baza SQLite w pliku, migracje przy starcie
    php artisan migrate --force
    exec php artisan serve --host=0.0.0.0 --port=8000
    ;;
  *)
    exec "$@"
    ;;
esac
