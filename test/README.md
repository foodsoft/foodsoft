# Lokale Testumgebung

Apache mit PHP und MariaDB in Docker. Der Arbeitsordner ist nur lesend eingebunden, Änderungen am Code wirken beim Neuladen der Seite.

```sh
test/umgebung.sh start                  # bauen und starten, zeigt die Adresse
test/umgebung.sh daten                  # Datenbank mit erfundenen Daten neu anlegen
test/umgebung.sh daten ~/abzug.sql      # oder mit einem Abzug aus sql/export_anonym.php
test/umgebung.sh sql -e 'SHOW TABLES'   # SQL ausführen
test/umgebung.sh test                   # automatische Prüfungen (nur mit erfundenen Daten)
test/umgebung.sh stop                   # anhalten, Daten bleiben
test/umgebung.sh weg                    # Container und Datenbank löschen
```

Alle Gruppen haben das Passwort `test`.

- `daten` löscht die Testdatenbank vorher vollständig. Ein Abzug muss zur Datenbankversion des Branches passen.
- Jeder Arbeitsordner (`git worktree`) bekommt eine eigene Umgebung. Laufen mehrere gleichzeitig, braucht jede einen eigenen Port:
  `FOODSOFT_PORT=8081` in `test/.env`. Dort gehen auch `PHP_VERSION` und `MARIADB_VERSION`.
- Erreichbar ist die Testkopie nur vom eigenen Rechner, mit `FOODSOFT_BIND=0.0.0.0` auch aus dem lokalen Netz.
- Nicht enthalten: LaTeX (Bestellfax) und Perl (XLS-Kataloge).
