#!/bin/sh
# Lokale Testumgebung bedienen, siehe README.md
set -eu
abzug=
if [ "${1:-}" = daten ] && [ $# -ge 2 ]; then
  # vor dem Verzeichniswechsel und vor dem Leeren der Datenbank pruefen:
  [ -r "$2" ] || { echo "nicht lesbar: $2" >&2; exit 1; }
  abzug=$(realpath "$2")
fi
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
    if [ -n "$abzug" ]; then
      datenbank < "$abzug"
      echo "eingespielt: $abzug"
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
    docker compose exec -T -w /var/www/html/foodsoft web php test/pfand_dubletten_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/gruppenpfand_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/pfand_preise_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/preisformular_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/rechnungsuebernahme_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/ersatzlieferung_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/sammelrechnung_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/dienstplan_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/dienst_person_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/dienstwechsel_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/wiki_rueckweg_test.php
    docker compose exec -T -w /var/www/html/foodsoft web php test/basar_kauf_test.php
    if command -v node >/dev/null; then
      node zauberstab_test.js
      node verteilliste_test.js
      node ziffernfeld_test.js
      node erechnung_test.js
      node pfand_test.js
      node rechnungsabgleich_test.js
    else
      echo "node fehlt: Zauberstab, Verteilliste, Ziffernfeld, E-Rechnung, Terra-Pfand und Rechnungsabgleich nicht getestet"
    fi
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
