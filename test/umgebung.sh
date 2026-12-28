#!/bin/sh
# Lokale Testumgebung bedienen, siehe README.md
set -eu
cd "$(dirname "$0")"

# je Arbeitsordner eine eigene Umgebung; Port aus test/.env oder FOODSOFT_PORT
: "${COMPOSE_PROJECT_NAME:=foodsoft-test-$(basename "$(dirname "$PWD")" | tr 'A-Z' 'a-z' | tr -cd 'a-z0-9_-')}"
export COMPOSE_PROJECT_NAME

datenbank() {
  docker compose exec -T db mariadb -ufoodsoft -pfoodsoft --default-character-set=utf8mb4 foodsoft_test "$@"
}

case "${1:-}" in
  start)
    docker compose up -d --build --wait
    echo "Foodsoft: http://$(docker compose port web 80)/foodsoft/index.php"
    ;;
  daten)
    # erst leeren, damit keine Reste einer anderen Version bleiben
    docker compose exec -T db mariadb -uroot -pfoodsoft \
      -e 'DROP DATABASE IF EXISTS foodsoft_test; CREATE DATABASE foodsoft_test CHARACTER SET utf8mb3;'
    if [ $# -ge 2 ]; then
      datenbank < "$2"
      echo "eingespielt: $2"
    else
      docker compose exec -T -w /var/www/html/foodsoft web php test/testdaten.php
    fi
    ;;
  sql)
    shift
    datenbank "$@"
    ;;
  test)
    docker compose exec -T -w /var/www/html/foodsoft web php test/verteilliste_test.php
    if command -v node >/dev/null; then node zauberstab_test.js; else echo "node fehlt, Zauberstab nicht getestet"; fi
    ;;
  stop)
    docker compose stop
    ;;
  weg)
    docker compose down --volumes
    ;;
  *)
    echo "Aufruf: $0 start | daten [Abzug.sql] | sql [Optionen] | test | stop | weg" >&2
    exit 1
    ;;
esac
