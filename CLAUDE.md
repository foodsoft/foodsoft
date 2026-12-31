# Foodsoft

Webbasiertes Bestell-, Verteil- und Abrechnungssystem für Food-Coops. PHP (≥ 8.1) ohne Framework, ohne
Composer, ohne Build-Schritt; MariaDB/MySQL; serverseitig erzeugtes HTML mit Prototype.js. Gewachsen seit 2007,
AGPL-3, öffentliches Repo. Code, Kommentare, UI und Commit-Messages sind deutsch.

Geplante Arbeiten und bekannte Fehler: [BACKLOG.md](BACKLOG.md).
Ältere, weiterhin gültige Entwicklerdoku: [files_und_skripte](files_und_skripte), [links_und_parameter](links_und_parameter), [INSTALL](INSTALL).

## Branches

Merge-Richtung immer `stable` → `guteluise` → `nahrungskette`, nie zurück. Eine Änderung gehört auf den
**allgemeinsten** Branch, für den sie sinnvoll ist, und wird dann hochgemergt.

| Branch | DB-Version | Inhalt gegenüber der Basis |
|---|---|---|
| `stable` | 51 | Grundfunktionalität |
| `guteluise` | 10008 | `windows/basar_kauf.php` (Basarkauf/-inventur mit Barcode-Scanner), CSV-Kontoauszug-Import in `windows/konto.php` mit `buchungsregeln`, Preisspalte im Verteildruck |
| `nahrungskette` | 20002 | Dienst 6, Zwischenstatus 33/36 in der Abrechnung samt Mail an den Kontodienst, mehr Rechte für Dienst 3, `basardruck`, zweites Schwarzes Brett, `scripts/print_dienst_mail.php` (Mailadressen je Dienst), `Docker/` |

Vor Vergleichen `origin/*` verwenden: lokale Branches hinken teils hinterher.

## Aufbau

Einziger Einstieg im Betrieb ist `index.php?window=<name>&window_id=<fenster>`; es inkludiert `windows/<name>.php`.
`window_id=main` ist das Hauptfenster, alles andere öffnet als Popup. `download=<name>` inkludiert dasselbe
Skript **ohne** HTML-Kopf (für PDF, CSV und JSON).

| Datei | Rolle |
|---|---|
| `code/common.php` | Bootstrap: DB-Verbindung, Leitvariablen als Globals, `update_database()` bei jedem Request |
| `code/login.php` | Session-Cookie, Login-Formular, `hat_dienst()`, `nur_fuer_dienst()` |
| `code/zuordnen.php` | Der Kern (knapp 5900 Zeilen, gut 230 Funktionen): SQL-Helfer, gesamte Fachlogik, Input-Prüfung, Migrationen |
| `code/views.php` | Wiederverwendbare HTML-Ansichten (`*_view`) |
| `code/forms.php` | Buchungsformulare, je Paar `formular_x()` / `action_x()` |
| `code/html.php` | HTML-Erzeugung (`open_div`, `open_table`, `open_form`, ...) |
| `code/inlinks.php` | Interne Links: `fc_link()` (GET), `fc_action()` (POST); Fensterdefaults |
| `code/katalogsuche.php` | Abgleich Produkte ↔ Lieferantenkatalog |
| `js/erechnung.js` | E-Rechnung (CII) lesen, nachrechnen, anzeigen; nur im Browser, Fenster `windows/erechnung.php` |
| `js/terra.js` | Terra-Rechnungen (PDF-Text) lesen; läuft in `js/terra_worker.js` mit pdf.js, weil Prototype auf der Seite stört |
| `js/tabellenrechnung.js` | Einfache Rechnungen (PDF-Tabelle ohne Artikelnummern) lesen; ebenfalls in `js/terra_worker.js` |
| `js/terra_lesen.js` | Ruft `js/terra_worker.js` von der Seite aus auf |
| `js/rechnungsabgleich.js` | Rechnung (XML, Terra-PDF oder PDF-Tabelle) mit der Bestellung vergleichen, Werte auf Knopfdruck übernehmen; Fenster `windows/rechnungsabgleich.php` |
| `js/verteilliste.js` | Verteilzettel übertragen: je Produkt speichern, Summenkontrolle, Wiegedifferenzen; Fenster `windows/produktverteilung.php` |
| `js/ziffernfeld.js` | Menge eingeben mit 3×4-Ziffernfeld statt Systemtastatur (ab `guteluise`); Fenster `windows/basar_kauf.php` |
| `js/pfand_tabelle.js` | Pfandzettel sortieren, Einträge auf eine Position verschieben |
| `js/pfand_vorfuellen.js` | Pfandzettel aus Terra-Rechnung vorausfüllen (`windows/pfandverpackungen.php`), nur im Browser |
| `structure.php` | Soll-Schema als PHP-Array, genutzt von `setup.php` |
| `leitvariable.php` | Definition und Defaults der Konfiguration (Werte in Tabelle `leitvariable`) |

Ein Skript in `windows/` prüft typischerweise erst Rechte, liest Parameter, führt dann `switch( $action )` aus und
gibt danach HTML aus. UI und Logik sind hier vermischt: Statusregeln stehen teils in `zuordnen.php`, teils im Fenster.

JSON-Endpunkte gibt es nur in `basar_kauf.php`, `konto.php` und `produktverteilung.php` (Aufruf über `download=`; auf `stable` nur
letzterer, dort liefert `need()` noch HTML). Der
`Content-Type`-Header muss **vor** jedem `need()` gesetzt sein, denn daran erkennt `is_ajax()`, ob Fehler als JSON
ausgegeben werden. Jede Antwort liefert `next_itan` für den Folge-Request.

## Fachmodell

- **Gruppe** (`bestellgruppen`) ist Konto- und Login-Einheit mit gemeinsamem Passwort. **Mitglieder**
  (`gruppenmitglieder`) haben E-Mail, Telefon und Diensteinteilung, aber keinen eigenen Login.
  Gruppennummer = `id % 1000`.
- **Spezialgruppen**: `basar_id` (99, kauft für den Basar) und `muell_id` (13, „Bad Bank“: trägt Verluste).
  Für beide ist `kontostand()` nicht definiert.
- **Dienste** steuern die Rechte: 0 = keiner, 1 = I/II Verteilung, 3 = Keller, 4 = Abrechnung, 5 =
  Mitgliederverwaltung. Der Dienst wird **beim Login selbst gewählt**, lässt sich in der Kopfzeile wechseln und wird nicht gegen den Dienstplan geprüft; er wird
  nur im `dienstkontrollblatt` protokolliert (ein Eintrag je Dienst, Gruppe, Tag und Person; Auswahl in `windows/dienstperson.php`). Das ist ein Vertrauensmodell, keine echte Autorisierung.
- **Bestellablauf** (`gesamtbestellungen.rechnungsstatus`, Übergänge in `sql_change_bestellung_status()`):
  10 Bestellen → 20 beim Lieferanten → 30 verteilt → 40 abgerechnet → 50 archiviert. Bei 10 → 20 werden die Mengen
  zugeteilt. 45 (abgeschlossen) wird abgefragt, aber von keinem Übergang gesetzt. Mehrere Bestellungen eines
  Lieferanten lassen sich über `abrechnung_id` gemeinsam abrechnen.
- **`bestellzuordnung.art`**: 10/11 Vormerkung fest/Toleranz, 20/21 Bestellung fest/Toleranz, 30 Zuteilung,
  31 Zuteilung aus dem Basar, 40 Inventur. Abfragen laufen meist über Bereiche (`BETWEEN 30 AND 39`).
- **Basarbestand** wird nicht gespeichert, sondern berechnet: Liefermenge minus Zuteilungen.
- **Zuteilung** (`zuteilungen_berechnen()`): ganze Gebinde, Festbestellungen in Bestellreihenfolge mit
  „Negativ-Toleranz“, dann Toleranzen. Siehe `doc/zuteilung-negativ-toleranz.svg` (ab `guteluise`).

### Mengen und Preise

- Mengen sind Vielfache der **V-Einheit** (Verteileinheit), der `lieferpreis` ist netto je **L-Einheit** (Liefereinheit).
  `lv_faktor` = L / V, `gebindegroesse` in V-Einheiten (ganzzahlig). Beispiele im Kommentar „produktpreise“ in `zuordnen.php`.
- Abgeleitete Preise immer über `preisdatenSetzen()`: `nettopreis` → `bruttopreis` (+ MwSt) → `vpreis` (+ Pfand) →
  `endpreis` (+ Aufschlag auf netto).
- `produktpreise` ist eine Historie (`zeitstart`/`zeitende`). Eine Bestellung verweist über
  `bestellvorschlaege.produktpreise_id` auf den damals gültigen Preis. Alte Preise daher nie ändern.

### Buchhaltung

- „Soll“ und „Haben“ gelten aus Sicht der FC. `gruppen_transaktion.summe` > 0 heißt: die FC schuldet der Gruppe Geld
  (Guthaben).
- Doppelte Buchung über `sql_doppelte_transaktion()`. Beide Seiten verweisen per `konterbuchung_id` aufeinander:
  **positive** ID = `bankkonto`, **negative** ID = `gruppen_transaktion`. `konterbuchung_id = 0` = noch nicht bestätigte
  Einzahlung.
- `gruppen_transaktion` enthält auch Lieferantenbuchungen (`lieferanten_id > 0`).
- Kontostände werden **immer** aus allen Bestellungen und Transaktionen berechnet (`select_soll_gruppen()`,
  `select_soll_lieferanten()`). Es gibt keine gespeicherten Salden und keinen funktionierenden Jahresabschluss. Eine
  nachträgliche Änderung an alten Mengen oder Preisen ändert daher heutige Kontostände.

## Konventionen

- Stil: 2 Leerzeichen, `if( $x )`, führende Kommas in mehrzeiligen Arrays.
- Eingaben nur über `get_http_var()` / `need_http_var()` mit Typ (`u`, `U`, `d`, `f`, `w`, `W`, `H`, `R`, Regex). Sie
  setzen **globale Variablen**; in Funktionen ist also `global` nötig.
- GET ist nur für Ansichten, Schreibzugriffe nur per POST mit iTAN. Neue GET-Parameter in `$foodsoft_get_vars` eintragen.
- Die iTAN (`id_tan_dienst`) nennt den Dienst, unter dem die Seite geöffnet wurde. Nach einem Dienstwechsel verwirft
  `sanitize_http_input()` Formulare veralteter Fenster; Aufrufe über `download=` bekommen 409 mit JSON (`index.php`).
- Typ `H` maskiert **bei der Eingabe**: In der DB stehen HTML-Entities (`&amp;`, `&quot;`). Für JSON, CSV, Mail oder
  Vergleiche mit Fremddaten erst `html_entity_decode( ..., ENT_QUOTES, 'UTF-8' )`; bei HTML-Ausgabe nicht erneut maskieren.
- Schreiben über `sql_insert()` / `sql_update()` (maskieren, prüfen `$readonly`). `doSql()` maskiert nichts und prüft nichts;
  Datumswerte und Strings dort selbst quoten.
- `need( $bedingung, $text )` bricht ab, `error( $text )` ebenso. `logger()` schreibt ins `logbook`.
- Zahlen mit **Dezimalpunkt** anzeigen, nicht mit Komma, auch in neuem Code und in JavaScript.
- Umlaute: neuer Code in UTF-8, alter teils `&auml;` oder `ae`.

## Fallstricke

- **Keine Transaktionen**: Der Code nutzt nirgends welche, und `setup.php` legt Tabellen als MyISAM an. Ein Abbruch
  durch `need()` mitten im Ablauf hinterlässt halbe Buchungen. Alle Prüfungen vor den ersten Schreibzugriff ziehen.
- **Migrationen laufen automatisch** beim ersten Request nach dem Deployment (`update_database()`), ohne Sperre.
- **Formulare mit vielen Feldern**: PHP nimmt nur `max_input_vars` (1000) Felder an, der Rest fällt weg, auch `itan`. Die Verteilliste schickt
  deshalb nur geänderte Mengen und vergleicht mit den angezeigten Ausgangswerten.
- **Prototype.js 1.7** ersetzt `Array.from()`, `reduce()`, `filter()` u. a.: `filter()` übergibt nur Wert und Index. Fällt in Node nicht auf,
  also JS auch im Browser prüfen.
- Installierte Git-Hooks (siehe [GITHOOKS](GITHOOKS)) erzeugen `deploy.sh` neu; es ist eine generierte Datei, nicht
  von Hand ändern. Neue Dateien tauchen dort erst durch den `pre-commit`-Hook auf.
- `code/config.php` ist versioniert: niemals Zugangsdaten committen.
- `windows/abschluss.php` und `fcck.php` sind unfertig und enthalten Syntaxfehler. Bei Lint-Läufen ignorieren.
- Eigene js- und css-Dateien immer über `mit_version()` (`code/html.php`) einbinden: hängt den Änderungszeitpunkt an die Adresse, damit
  Browser neu laden. Nicht mehr umbenennen.
- `foodsoft.class.php` und `dokuwiki_auth_plugin/` binden die Foodsoft-Anmeldung ins DokuWiki ein. Änderungen an Login,
  Cookie oder `sessions` betreffen auch das Wiki.

### Schemaänderung

1. `structure.php` anpassen (Spalte bzw. Index und Versionskommentar).
2. `patch_database_<n>()` anlegen und in `update_database()` einhängen; die Strategie für mehrere Branches steht im
   Kommentar darüber.
3. Default von `database_version` in `leitvariable.php` erhöhen.
4. Beim Hochmergen auf `guteluise` (1xxxx) und `nahrungskette` (2xxxx) dort jeweils eine eigene Version ergänzen.

## Entwickeln und Prüfen

Lokale Testumgebung mit Docker und erste automatische Tests: [test/README.md](test/README.md) (`test/umgebung.sh start | daten | test`).
Die Tests decken nur Verteilliste, Zauberstab, E-Rechnung, Pfand, Rechnungsabgleich, Ersatzlieferungen, Sammelrechnungen, Dienstkontrollblatt, Dienstwechsel, Rückweg ins Wiki, Bestellziel (Basar/Gruppe) und (ab `guteluise`) Basarkauf ab, CI gibt es nicht. Mindestprüfung nach Änderungen:

```sh
git diff --name-only | grep '\.php$' | xargs -r -n1 php -l
```

Zum Ausführen braucht es Apache mit `mod_rewrite` ([apache.sample.conf](apache.sample.conf)) und eine MariaDB, eingerichtet
über `setup.php`. Weitere externe Programme: `pdflatex` (Bestellfax), Perl mit `Spreadsheet::ParseExcel`
(XLS-Kataloge), `mysqldump` (Download). Das Docker-Setup auf `nahrungskette` stammt von 2018 und ist mit dem heutigen
Code ungetestet.
