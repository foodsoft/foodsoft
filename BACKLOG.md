# Backlog

Stand: 2026-12-31. Aufwand grob: S (Stunden), M (Tage), L (Wochen). Hintergrund zu Architektur und Begriffen:
[CLAUDE.md](CLAUDE.md).

Dieses Repo ist öffentlich. Ausnutzbare Sicherheitslücken hier nur allgemein benennen, Details privat halten.

## Zielbild und Reihenfolge

Ziele: Logik hinter einer klaren API, UI im Frontend und tauglich fürs Smartphone, weitgehend automatisierte Abrechnung,
Benachrichtigungen per E-Mail und später Signal.

Größte Probleme im Alltag: die **Handarbeit bei der Abrechnung** (Rechnungen, Lieferscheine, Verteillisten, Pfand) und die
**veraltete, nicht für Smartphones gebaute Oberfläche**. Dienstplanung und Zahlungszuordnung funktionieren.

**Erste Runde** (Vorschlag 2026-12-28): kleine Schritte ohne Schemaänderung, sofort in einer laufenden Abrechnung zu erproben.

1. **Testumgebung** lokal mit Testdaten (kleiner Teil von B1), damit nichts ungetestet auf eine echte Instanz kommt.
   Testdaten liefert `sql/export_anonym.php`: liest die echte Datenbank nur und schreibt einen Abzug ohne persönliche Angaben.
2. **A10 und A9**: Verteilliste überschreibt Basarkäufe nicht mehr, Zauberstab verteilt Reste richtig.
3. **E-Rechnung anzeigen und drucken** (G11 Stufe 1), schreibt nichts.
4. **Terra-Pfand vorfüllen** (G2, kleine Fassung; gepusht 2026-12-29 auf `stable` und `guteluise`): füllt nur das vorhandene Formular, gespeichert wird von Hand. Zuordnung vorerst über
   die Nummer am Namensanfang, Wert und MwSt; nicht Zuzuordnendes wird aufgelistet. Neue Spalten erst mit G8.
5. **Rechnungsabgleich nur lesend** (Teil von G5; gebaut 2026-12-29, gepusht 2026-12-30): Terra-PDF und XRechnung gegen die Bestellung, zeigt nur Abweichungen.
6. **Verteilmodus, kleinste Version** (V4), bereit für eine der nächsten Verteilungen.

**Danach**, mit Schemaänderungen und deshalb nach B3 (InnoDB, Transaktionen) und Tests (B2):

7. **Stammdaten historisieren** (B9, G8, B10) in einer gemeinsamen Migration, dann Pfand vollständig (G2).
8. **Lieferavis Terra** (G13), dann Übernahme aus Rechnungen (G6) und **Belegarchiv** (G10).
9. **Verteilmodus ausbauen** (V1, V8, V5), je nach Erfahrung.
10. **Benachrichtigungen** (D1, D8, D5). **Kataloge** (H) im Wechsel.
11. **Branches zusammenführen** (C) und **API/Frontend** (F) schrittweise, jeweils dort, wo ohnehin gearbeitet wird.

### Offene Entscheidungen

| # | Frage | Vorschlag |
|---|---|---|
| 1 | Wie erreichen wir andere Instanzen? | Hinweis in README und Release Notes, Bitte um Rückmeldung per GitHub-Issue. |
| 2 | Pfandwerte: nur sperren oder eigene Preishistorie? | Sperren, neuer Wert als weiterer Eintrag zum selben Artikel (G8). |

### Festgelegt

- **Anmeldung bleibt bei Gruppe und Passwort** (2026-12-24), auch für die API. Familien und WGs teilen sich bewusst einen
  Account, und die Nutzer:innen sind daran gewöhnt.
- **Dienst wird beim Login weiter frei gewählt** (2026-12-24). Das ist bewährt, die Vertrauensbasis besteht.
- **Handelnde Person** (2026-12-30, B11): Mitglied antippen statt Namen tippen, andere Namen bleiben möglich (z. B. Jugendliche in der
  Familie). An jedem Tag, an dem jemand im Dienst arbeitet, entsteht ein Eintrag im Dienstkontrollblatt.
- **MariaDB bleibt, die API entsteht in PHP** (2026-12-24). Es gibt unbekannte Instanzen, die einfach aktualisieren können
  sollen. Die API liegt im selben Repo und braucht keinen Zusatzprozess. Alte und neue Oberfläche nutzen dieselbe Fachlogik.
- **Keine zwei Datenbanken parallel unterstützen** (2026-12-24).
- **Hosting**: `guteluise` und `nahrungskette` laufen auf Uberspace; Cronjobs und Dauerprozesse sind dort möglich.
- **Belege möglichst nicht an externe Dienste geben** (2026-12-24). Regelbasiertes Auslesen im Browser hat Vorrang, KI nur selbst
  gehostet und optional.
- **Verteilen geht digital und auf Papier** (2026-12-24), auch gemischt innerhalb einer Lieferung. Papier erlaubt paralleles
  Arbeiten, und nicht alle sind mit Smartphones vertraut.
- **Stammdatenänderungen dürfen alte Abrechnungen nicht verändern** (2026-12-24). Betrifft Pfandwerte (G8) und Produktnamen (B9).
- **Wiegedifferenzen bleiben Ermessenssache** (2026-12-27): glattziehen, Müll oder negativer Müll, siehe V8.
- **Basar klein halten** (2026-12-28): Mehrmengen füllen erst Festbestellungen, dann Toleranzen, erst der Rest geht in den Basar. Im
  Basar drohen Verlust durch Verderb und vergessene Buchungen. In der FC gibt es dazu verschiedene Meinungen, weil der Basar auch als
  Laden vor Ort geschätzt wird.
- **Ersatz bis 15 % Aufpreis je Einheit** geht an die Besteller, darüber in den Basar (2026-12-28), einstellbar, siehe G13.
- **Cent-Abweichungen bei Fisch sind in Ordnung** (2026-12-24), siehe V6.

## A. Fehler

Alle durch Lesen des Codes gefunden. Nur bei A1 ist die Ursache nachgestellt (Datumsvergleich in MariaDB 13.0).

- [ ] **A1 Mitglied löschen verändert vergangene Dienste** (S, `stable`). In `sql_delete_group_member()` und
      `sql_insert_group_member()` fehlen Anführungszeichen: `lieferdatum >= $mysqlheute` rechnet 2026-12-23 = 1991 und
      trifft jedes Datum. Beim Löschen eines Mitglieds werden so auch alte Dienste auf „Vorgeschlagen“ gesetzt und
      umgehängt; verlässt das letzte Mitglied die Gruppe, werden alte nicht geleistete Dienste „Offen“.
      Prüfen, ob Bestandsdaten betroffen sind.
- [ ] **A2 Erstes Mitglied einer Gruppe mit vorhandenen Diensten** (S, `stable`). `sql_insert_group_member()` nutzt
      `$dienst['dienst_id']`; `sql_dienste()` liefert aber `id`. Das ergibt ein ungültiges UPDATE, nachdem Mitglied und
      Sockelbetrag schon gebucht sind.
- [ ] **A3 Katalog löschen trifft andere Lieferanten** (S, `stable`). `windows/artikelsuche.php` löscht nach
      `katalogdatum` und `katalogtyp`, ohne `lieferanten_id`.
- [ ] **A4 Kontoauszug doppelt importierbar** (M, `guteluise`). Es gibt keine Prüfung auf bereits verbuchte Zeilen. Der
      Import bucht zeilenweise per AJAX; nach einem Abbruch verbucht ein zweiter Versuch die ersten Zeilen noch einmal.
      Idee: Fingerabdruck je Bankzeile speichern und Import als eine Transaktion auf dem Server.
- [ ] **A5 Abrechnung mit Dienst 3/4** (M, `nahrungskette`, `windows/abrechnung.php`).
      Dienst 3 sieht seine Checkbox, kann aber nicht speichern (`$editable` nur für Dienst 4). Jedes Speichern mit
      gesetztem Haken schaltet Status 36 → 33 → 36 und verschickt die Mail erneut. Ohne Haken führt Status 36 → 30 zu
      „Ungültiger Statuswechsel“.
- [ ] **A6 Gesamtabrechnung prüft Basarreste nur bei einer Bestellung** (S, `stable`). Vor dem Abschluss wird
      `basar_wert_brutto( $bestell_id )` nur für die führende Bestellung geprüft, angezeigt wird die Summe aller.
      Außerdem abweichende Schwellen (0,01 gegen 0,05).
- [ ] **A7 `basardruck`** (S, `nahrungskette`) ruft `sql_basar( 0, ... )` auf; erwartet wird inzwischen ein Array.
- [ ] **A8 Toter Code** (S): `fcck.php` und `windows/abschluss.php` enthalten Syntaxfehler. Entfernen oder fertigstellen
      (siehe B6).
- [x] **A9 Zauberstab verteilt Reste falsch** (S, `stable`, `MagicCalculator.calculate()` in `js/foodsoft.js`). Nachgestellt:
      - Rundungsreste landen bevorzugt bei der ersten Gruppe, selbst wenn sie 0 hat (0, 1, 1, 1 auf 4 → 1, 1, 1, 1). Ursache: `iMinBadness`
        wird beim ersten Kandidaten nicht gesetzt, `minBadness` zwischen den Durchläufen nicht zurückgesetzt. Bei Gramm belanglos,
        bei Stückware ein ganzes Stück.
      - Sind alle Gruppenmengen 0, endet die Schleife nie (0/0) und der Browser-Tab hängt.
- [x] **A10 Offene Verteilliste macht Basarkäufe rückgängig** (S–M, `stable`, `update_distribution()`; in der Testumgebung nachgestellt). Das
      Formular schickt alle Mengen samt Basarspalte zurück und bucht jede Differenz zum aktuellen Stand. Kauft eine Gruppe, die das
      Produkt auch bestellt hat, im Basar ein, während das Formular offen ist, wird ihr Kauf beim Speichern wieder abgezogen. Nur
      Felder verarbeiten, die wirklich geändert wurden, und den angezeigten Ausgangswert mitschicken und vergleichen (siehe V2).

## B. Fundament

- [x] (Ordner `test/`) **B1 Reproduzierbare Entwicklungsumgebung** (M): Compose-Setup mit aktuellem PHP und MariaDB sowie anonymisierten
      Testdaten, auf `stable`. Ersetzt `Docker/` auf `nahrungskette`.
- [ ] **B2 Charakterisierungstests** (M): heutiges Verhalten festhalten, bevor sich etwas ändert. Zuerst
      `zuteilungen_berechnen()`, `preisdatenSetzen()`, `kanonische_einheit()`, dann Kontostände, Bilanz und Statuswechsel gegen
      eine Test-DB.
- [ ] **B3 InnoDB und Transaktionen** (M): Engine der Produktivsysteme prüfen, Migration schreiben, `setup.php` umstellen.
      Danach jede Aktion in eine Transaktion fassen, mit Rollback in `need()` und `error()`.
- [ ] **B4 CI** (S): `php -l`, Tests und statische Analyse (PHPStan mit Baseline) für alle drei Branches.
- [ ] **B5 Härtung von Sessions, Requests und Fehlerausgabe** (M): aktuelle Best Practices nachziehen.
- [ ] **B6 Jahresabschluss** (L): Salden festschreiben und alte Bestellungen einfrieren, damit Kontostände nicht dauerhaft
      aus der ganzen Historie berechnet werden. Transaktionstypen 11 und 12 sind dafür schon vorgesehen.
- [ ] **B7 Aufräumen von Betriebstabellen** (S): `sessions` und `transactions` (iTANs) wachsen unbegrenzt.
- [ ] **B8 Entities aus der Datenbank entfernen** (M): Text roh speichern, erst bei der Ausgabe maskieren. Umstellung von
      Daten und Ausgabe muss zusammen erfolgen; spätestens mit F nötig.
- [ ] **B9 Produktname in die Historie** (M, `stable`): Der Name steht nur in `produkte.name`, eine Umbenennung ändert daher auch
      alte Rechnungen. `editProdukt.php` warnt bisher nur davor.
      - Neue Spalte `produktpreise.name`, bei der Migration aus `produkte.name` befüllt. `produkte.name` bleibt der aktuelle Name
        für Produktliste, Suche und Katalogabgleich.
      - Umbenennen legt einen neuen Preiseintrag ab heute mit sonst gleichen Daten an. Bestellungen in der Bestellzeit
        (Status 10) wechseln auf ihn, alle späteren behalten den alten Namen.
      - Alles mit Bezug auf eine Bestellung liest den Namen aus dem verknüpften Preiseintrag: `select_bestellung_produkte()`
        (samt Sortierung), `query_produkte()` bei `bestell_id` und `preis_id`, die Basarabfrage und
        `query_produkt_bestellhistorie()` (dort auch die Suche nach Namen).
      - Alle Wege zu neuen Preiseinträgen (`action_form_produktpreis()`, `update_preis()`) müssen den Namen mitschreiben, am
        besten zentral in `sql_insert_produktpreis()`.
      - Sonderfälle: Produkt ohne Preiseintrag, Preiseintrag beginnt erst heute oder in der Zukunft.
      - Grenze: Frühere Umbenennungen stehen nicht in der Datenbank. Die Migration friert den heutigen Namen ein.
- [ ] **B10 Lieferanten inaktiv schalten** (S, `stable`): Lieferanten mit alten Bestellungen lassen sich nicht löschen und bleiben in
      allen Listen. Behelf bisher über den Namen („X …“). Neue Spalte `aktiv`: Inaktive erscheinen nicht mehr bei neuen Bestellungen,
      in der Produktpflege und der Katalogsuche; Konto, alte Abrechnungen und offene Zahlungen bleiben erreichbar. Vor dem
      Abschalten auf offene Bestellungen und Kontostand ungleich null hinweisen. Zusammen mit `aktiv` aus G8 migrieren.
- [x] **B11 Person und Dienst wechseln, richtige Namen im Dienstkontrollblatt** (M–L in vier Schritten, `stable`; mit dem Maintainer
      besprochen 2026-12-30; alle vier Schritte erledigt und gepusht, DB 50/10007). Anmeldung mit Gruppe und Passwort und freie Dienstwahl bleiben.
      - **Anlass**: Mitglieder einer Gruppe revidieren oft gleichzeitig an eigenen Rechnern alte Rechnungen, danach steht beim Abschluss
        der falsche Name. Den Namen jedes Mal zu tippen ist lästig. Für Dienst 4 behilft man sich mit einem eigenen Browser-Profil und
        meldet sich kaum neu an, deshalb gibt es auch fast nie eine Notiz im Dienstkontrollblatt.
      - **Ursache**: Das Dienstkontrollblatt hat genau einen Eintrag je Dienst, Gruppe und Tag. Ein zweites Mitglied überschreibt Name
        und Uhrzeit des ersten, rückwirkend auch bei Buchungen, Abrechnungen und Verteilstand dieses Tages. Auch das Abmeldeformular
        kann den Namen ändern. Eine Anmeldung gilt je nach `login_lifetime` z. B. 28 Tage, und alles darin hängt am ersten Tag.
      - **Schritt 1, Namen nicht mehr überschreiben** (S, Migration): `name` als `varchar(100)` in den eindeutigen Schlüssel
        aufnehmen (Dienst, Gruppe, Tag, Name; Groß- und Kleinschreibung zählt nicht). Beim Abmelden lassen sich nur noch Telefon
        und Notiz ergänzen. Alle Verweise auf `dienstkontrollblatt_id` bleiben. Der Browser merkt sich den zuletzt getippten Namen.
        - Neuer Tag in einer laufenden Anmeldung: beim ersten Aufruf im Dienst automatisch ein neuer Eintrag für dieselbe Person.
        - Nebenbei: Im Anmeldeformular bleibt „Telefon“ immer leer, weil `echo` fehlt; mehrfaches Anmelden hängt leere „ --- “ an die Notiz.
      - **Schritt 2, Basarbestellung absichern** (S, ohne Migration, auch allein sinnvoll): Mit Dienst 4 bestellt `windows/bestellen.php` immer
        für den Basar, erkennbar nur an der Überschrift. Alle anderen Dienste (auch 3) bestellen für die eigene Gruppe.
        - Seite deutlich anders einfärben, Knopf „Für den Basar bestellen“, vor dem Speichern nachfragen.
        - Das Ziel (Gruppe oder Basar) steht im Formular, und der Server lehnt ab, wenn es nicht mehr zum Dienst passt. Heute
          entscheidet allein der Dienst beim Speichern. **Voraussetzung für Schritt 3**, sonst landet nach einem Wechsel in
          einem anderen Tab eine Gruppenbestellung ohne Rückfrage beim Basar oder umgekehrt.
      - **Schritt 3, Dienst wechseln ohne neue Anmeldung** (M): Auswahl in der Kopfzeile, auch „kein Dienst“. Wer aus „kein Dienst“ kommt, wählt
        dabei die Person. Der Wechsel erzeugt bzw. nutzt den passenden Eintrag im Dienstkontrollblatt.
        - Der Dienst gilt für die ganze Anmeldung, also für alle Tabs. Jedes Formular schickt mit, unter welchem Dienst es geöffnet wurde (zentral
          neben der iTAN in `code/html.php`, auch bei JSON-Aufrufen). Passt er nicht mehr, wird nichts gespeichert, mit Hinweis auf den Wechsel.
        - Auf der Bestellseite im Dienst 4 zusätzlich „Für meine Gruppe bestellen“: wechselt zu „kein Dienst“ und öffnet dieselbe Bestellung.
        - Folge (vom Maintainer bestätigt 2026-12-30): Eine offene Anmeldung ohne Dienst reicht dann für alle Dienste, bisher war dafür noch einmal das Gruppenpasswort nötig. Passt
          zum Vertrauensmodell, an einem gemeinsamen Rechner aber wichtig: abmelden.
      - **Schritt 4, Mitglied antippen** (M, Migration): „Wer und was?“ mit einem Knopf je aktivem Mitglied und „jemand anderes“ mit Freitext, bei der
        Anmeldung und als „Person wechseln“ in der Kopfzeile. Frühere Freitextnamen der Gruppe erscheinen ebenfalls als Knopf. Der
        Browser schlägt die letzte Wahl vor, bei nur einem Mitglied ist es vorausgewählt. Die Namen erscheinen erst nach dem Passwort.
        - Neue Spalte `dienstkontrollblatt.gruppenmitglied_id` (0 = Freitext oder alter Eintrag). `name` bleibt als Kopie, damit alte
          Einträge lesbar bleiben, wenn jemand umbenannt wird oder ausscheidet.
        - Notiz fürs Dienstkontrollblatt jederzeit über die Kopfzeile, nicht nur beim An- und Abmelden.
        - Beim ersten Wechsel in einen Dienst am jeweiligen Tag die Notiz gleich mit abfragen (Wunsch des Maintainers 2026-12-30), freiwillig;
          auch beim Wechsel von Dienst zu Dienst. Gibt es für Person, Dienst und Tag schon einen Eintrag, ohne Abfrage wechseln.
          Aus „kein Dienst“ gilt das nur für die Person, die in derselben Anmeldung zuletzt Dienst hatte (Maintainer 2026-12-30).
      - Zu beachten: DokuWiki nutzt dieselbe Anmeldung (`code/login.php`), kommt ohne die Wahl der Person aus und muss mitgetestet werden.
        `nahrungskette` hat zusätzlich Dienst 6 und mehr Rechte für Dienst 3.
      - Alte Einträge bleiben unverändert, überschriebene Namen sind nicht wiederherstellbar.
      - Bewusst nicht: persönliche Passwörter, Prüfung gegen den Dienstplan. Die Angabe bleibt Vertrauenssache.
- [x] **B12 DokuWiki: doppelte Anmeldung vermeiden** (S, `stable`, `dokuwiki_auth_plugin/`; gebaut 2026-12-31): Darf man das Wiki nur
      angemeldet lesen, zeigte es nach dem Abmelden oder beim Öffnen eines Links das eigene Anmeldeformular von DokuWiki, das niemand
      auswertet, und erst danach das der Foodsoft. Jetzt steht dort nur ein Knopf „Mit der Foodsoft anmelden“ (`action.php`).
      - **Einspielen**: Liegt das Plugin als Kopie im Wiki, den ganzen Ordner `authfoodsoft` neu kopieren (`action.php` und `lang/` sind neu).
      - **Rückweg**: Nach der Anmeldung geht es zur Wiki-Seite zurück, von der man kam, mit Dienst erst nach „Wer und was?“. Das Plugin gibt dafür
        nur die ID der Seite weiter; die Adresse kommt aus `wikibase`.

## C. Branches zusammenführen

- [ ] **C1 Unterschiede als Konfiguration** (M): Dienst 6, Zwischenstatus der Abrechnung, Rechte von Dienst 3, zweites
      Schwarzes Brett, Basarkauf und Kontoimport als Leitvariablen statt als Branches.
- [ ] **C2 Dienste als Tabelle statt `enum`** (M): Name, Rechte und Teilnahme am Rotationsplan je Coop einstellbar.
- [ ] **C4 Dienst im Dienstplan = Dienst bei der Anmeldung** (S–M je Schritt, nach C1): In der `guteluise` steht der Bestelldienst als Dienst 3 im
      Dienstplan, muss sich aber mit Dienst IV anmelden, weil Bestellungen, Kataloge, Preise und Bestellen für den Basar nur dort gehen. Im
      Dienstkontrollblatt sind Bestelldienst und Abrechnung darum nicht zu unterscheiden, und III heißt in der Auswahl „Kellerdienst“.
      - **Die Leute sind daran gewöhnt**: Nummern bleiben, niemandem wird etwas weggenommen, IV darf weiter alles.
      - **Schritt 1**: Aufgabe neben der Nummer anzeigen, bei Anmeldung, Wechsel und im Dienstplan („III Bestellen“, „IV Abrechnung“). Texte je
        Coop als Leitvariable. Hilft sofort, solange dort auch steht, dass zum Bestellen noch IV nötig ist.
      - **Schritt 2**: III darf zusätzlich, was der Bestelldienst braucht. Statt `hat_dienst(4)` an den betroffenen Stellen ein benanntes
        Recht prüfen (z. B. „bestellungen“, „basarbestellung“, „kataloge“), Zuordnung Recht → Dienste je Coop einstellbar (C2).
      - **Vorsicht**: Mit IV bestellt man für den Basar; III müsste sich genauso verhalten, samt blauer Seite. Bei der `nahrungskette`
        bedeutet Dienst 3 etwas anderes (Basar, Pfandzettel, Vorbereitung der Abrechnung), also nicht fest einbauen.
- [ ] **C3 Ein gemeinsamer Versionsraum für das Schema** (M): Versionen 45, 10002 und 20002 zusammenführen und auf nummerierte
      Migrationsdateien umstellen, bewusst beim Deployment ausgeführt.

## D. Benachrichtigungen

Voraussetzungen im Bestand: E-Mail je Mitglied, Diensteinteilung, Dienststatus. Priorität haben D4 und D5;
die Dienste organisieren sich gut selbst. Es fehlen Versand, Zeitsteuerung und Einwilligung. Den bisherigen Mailversand (`nahrungskette`, `abrechnung.php`) und `print_dienst_mail.php` ersetzen.

- [ ] **D1 Postausgang und Versand** (M): Tabelle `nachrichten` (Empfänger, Kanal, Anlass, eindeutiger Schlüssel gegen
      Doppelversand, Status), PHP-CLI-Skript per Cron, SMTP über eine Bibliothek. Fachlogik schreibt nur in den Postausgang.
- [ ] **D2 Einstellungen je Mitglied** (M): Kanal und Anlässe wählbar, Abmeldelink, Datenschutzhinweis.
      Pflege über den Gruppen-Account, wie heute bei den Mitgliedsdaten.
- [ ] **D3 Diensterinnerung** (S nach D1, niedrige Priorität): einige Tage vorher, mit Link zum Bestätigen; offene Dienste an alle Passenden.
- [ ] **D4 Bestellungen** (S nach D1): neue Bestellung, baldiges Bestellende, Lieferung eingetroffen.
- [ ] **D5 Konto** (S nach D1): Abrechnung fertig, Einzahlung verbucht, Kontostand unter Schwellwert (neue Leitvariable).
- [ ] **D8 Änderungen vor der Lieferung** (S, braucht D1 und G13): eine Mail je Gruppe am Vortag, sobald das Avis angewendet ist, nur wenn
      sich für sie etwas ändert: Ausfall, Kürzung, mehr als erwartet aus der Toleranz, Ersatz mit altem und neuem Preis, deutliche
      Preisänderung. Hinweis, wie man einen Ersatz ablehnt. Optional: was dadurch im Basar landet, damit es schnell Abnehmer findet.
      Nach einer Korrektur nur eine kurze Berichtigung, keine Mail im Probelauf.
- [ ] **D6 Mailinglisten je Dienst** (S): aus der Diensteinteilung erzeugen, Inaktive ausschließen.
- [ ] **D7 Signal** (M nach D1/D2): als weiterer Kanal, voraussichtlich über `signal-cli`. Braucht eigene Rufnummer und
      Dauerbetrieb; auf Uberspace grundsätzlich möglich.

- [ ] **D9 Mail nach der Abrechnung** (S als Textvorschlag, Versand nach D1): Heute schreibt der Abrechnungsdienst jede Woche von Hand an
      alle: Mengen kontrollieren, wer die nächsten Dienste hat, welche Gruppen mehr als einen bestimmten Betrag (z. B. 50 €) im Soll sind.
      - **Stufe 1**: Foodsoft stellt den Text zusammen, zum Kopieren oder als `mailto:`. Betrag als Leitvariable, gemeinsam mit D5.
      - **Stufe 2**: Foodsoft verschickt ihn selbst, nach Vorschau und Klick. Auslöser ist „Rechnung geprüft“ (G14), nicht der Abschluss.
      - Zu klären: Schulden weiter namentlich an alle oder nur an die betroffene Gruppe.

- [ ] **D10 Mail nach dem Bestellen („Mittwochsmail“)** (S als Textvorschlag, Versand nach D1): Der Bestelldienst schreibt sie
      wöchentlich von Hand. Sie bereitet den Verteildienst auf den Umfang vor und nennt allen Ausfälle und Ersatz. Aufbau eines Beispiels:
      - Bestellwert je Lieferant und ob beim Verteilen noch Leute fehlen: kann die Foodsoft aus Bestellungen und Dienstplan füllen.
      - Ersatz (Nummer und Name alt → neu) und „liefert nicht“ (Nummer und Name): heute von Hand. Besser einmal in der Foodsoft je
        Produkt vermerken („fällt aus“, „Ersatz: Nummer“); daraus entstehen Mailtext, Hinweis auf der Verteilliste und die Vorarbeit für
        die Abrechnung. Dieselben Regeln wie G13, nur früher und von Hand ausgelöst.
      - Quelle bei Terra: Der Webshop lehnt manche Produkte schon beim Hochladen der CSV-Datei ab, weitere Ausfälle stehen evtl. erst im
        Avis (G13). Ausprobieren, ob sich die Meldung kopieren und in der Foodsoft einfügen lässt; das Hochladen füllt nur den
        Warenkorb, ist also gefahrlos. Bei Absprachen am Telefon bleibt die Eingabe von Hand.
      - Freitext bleibt möglich. Abgrenzung zu D8: D10 geht einmal an alle, D8 am Vortag nur an betroffene Gruppen.
- [ ] **D11 Erinnerung an den Verteildienst** (S, mit D3): wöchentliche Mail an die Eingeteilten. Heute bewusst ausführlich, damit alles
      Nötige an einer Stelle steht. Lange Mails werden aber ebenso leicht überlesen wie Links. Darum beides: oben höchstens fünf Zeilen,
      jede Woche neu aus der Foodsoft (Eingeteilte, Umfang, Besonderes, Aufgaben für den Vortag), darunter die vollständige Anleitung.
      Hinweise zu einzelnen Lieferungen zusätzlich auf die ausgedruckte Verteilliste, dort liest man sie im richtigen Moment (z. B.
      bei Fisch „Gewicht und Preis je Päckchen“, Text am Lieferanten hinterlegt). Keine Zugangsdaten in Mails.

## E. Datenbankschicht

- [ ] **E1 Datenbankzugriff kapseln** (M): `mysqli_*` nur noch an einer Stelle (heute auch in elf Fensterskripten), dabei
      gebundene Parameter ermöglichen.
- [ ] **E2 Schema bereinigen** (M, schrittweise): Fremdschlüssel statt `0` als „kein Wert“, `konterbuchung_id` mit
      Vorzeichentrick ablösen, `gruppen_transaktion` für Gruppen und Lieferanten sauber modellieren.

## F. API und neues Frontend

- [ ] **F1 Fachlogik herauslösen** (L, modulweise): Funktionen ohne HTML, ohne Zugriff auf Request-Globals, mit Rückgabewerten
      und Exceptions statt `need()`. Rechte und Transaktion an einer Stelle. Die alten Fenster rufen dieselben Funktionen auf.
- [ ] **F2 API-Einstieg** (M): eigener Einstiegspunkt mit JSON, festen Fehlerformaten und OpenAPI-Beschreibung. Endpunkte sind
      fachliche Aktionen (bestellen, Basarkauf, buchen, abschließen), kein CRUD auf Tabellen. Beispielkonfiguration für Apache
      anpassen, da dort nur `index.php` und `setup.php` erlaubt sind.
- [ ] **F3 Anmeldung** (M): Gruppe, Passwort, Dienst über die bestehende Session; DokuWiki unverändert. Gruppen- und Dienstrechte
      zentral in PHP prüfen, da MariaDB keine Row Level Security hat.
- [ ] **F4 Basarkauf umstellen** (M): läuft schon weitgehend im Browser.
- [ ] **F5 Bestellen auf dem Smartphone** (L): größter Nutzen für alle Mitglieder.
- [ ] **F6 Weitere Module** (L): Gruppenkonto → Abrechnung → Kontoimport → Rest.
- [ ] **F7 Frontend-Technik festlegen** (S): wenig Abhängigkeiten, langfristig durch wenige Leute wartbar. Fertige Dateien
      ausliefern, damit Instanzen weiter ohne Build-Schritt aktualisieren können.
- [ ] **F9 Dezimalzeichen einstellbar** (M, niedrige Priorität): Punkt oder Komma als Leitvariable, für Anzeige und Eingabe, in PHP
      und JavaScript an je einer Stelle. Bis dahin überall Dezimalpunkt.
- [ ] **F8 Prototype.js ablösen** (S–M, unabhängig): durch normales JavaScript ersetzen, keine neue Bibliothek. Prototype 1.7 ersetzt
      `reduce()`, `filter()` u. a. und stört damit moderne Bibliotheken. Betroffen auf `stable`: `js/foodsoft.js` und Stellen in `index.php`,
      `code/login.php`, `code/html.php`, `code/views.php`, `windows/gruppenkonto.php`, grob 50 Aufrufe von `$()`, 6 Klassen, kein Ajax.
      `guteluise` und `nahrungskette` nutzen es zusätzlich in eigenen Fenstern, dort vorher zählen.
- [ ] **F10 Kalenderwoche aus dem Lieferdatum anzeigen** (S, `stable`, ohne Schemaänderung, unabhängig): heute steht sie von Hand im Namen der
      Bestellung, in vielen Schreibweisen („(KW 48)“, „kw50_zum261211“, „06.11_kw45“) oder gar nicht, teils mit Tippfehler („kw450“) oder
      nach verschobener Lieferung veraltet (Name sagt KW 48, geliefert wurde in KW 52).
      - Eine Funktion für „KW 51, 18.12.2026“ (ISO-Woche, `date( 'W' )`; am Jahreswechsel gehört das Jahr aus `date( 'o' )` dazu, also
        nicht mit `Y` kombinieren). Immer berechnen, nie speichern.
      - Zuerst in der Liste der Bestellungen, dann überall, wo das Lieferdatum schon steht (Bestellung, Abrechnung, Verteilliste, Basar).
      - Wo nur der Name steht (Auswahllisten, Buchungstexte, Mails), Lieferdatum und KW ergänzen, sonst fehlt sie dort, sobald sie niemand
        mehr eintippt.
      - Beim Anlegen einer Bestellung den Namen vorschlagen (Lieferant) und darauf hinweisen, dass Datum und KW von selbst erscheinen.
        Alte Namen nicht automatisch ändern.

## V. Verteilen: Assistent und Papier

Heute wird die Liste gedruckt, jede Person nimmt sich eine Seite und notiert je Gruppe „wie erwartet“, „nichts“ oder eine Menge.
Jemand überträgt das später in `produktverteilung`; die Zettel sind oft unleserlich oder uneinheitlich ausgefüllt. Direktes
Eintragen am einen Rechner im Raum war ein Engpass. Netz ist vorhanden.

Ausgewertet an 19 gescannten Blättern einer Woche (fünf Lieferanten, nicht im Repo):

- **Stückware** stimmt fast immer und braucht nur eine Bestätigung je Produkt. Die Arbeit steckt in der **Wiegeware** (Obst, Gemüse,
  Käse): fast jede Gruppe hat ein eigenes Gewicht.
- Dieselbe Sache wird verschieden notiert: Haken je Zeile, ein Haken quer über alles, Haken in der Mengenspalte. Mengen teils in kg
  („1,97“), teils in g („470“). „Nichts“ als Kreuz, Strich, Null oder „n. g.“.
- „Alles wie erwartet“ ist oft angehakt, obwohl daneben abweichende Gewichte stehen. **Die Zahl gilt, nicht der Haken.**
- Die Summe der Gewichte weicht bei Wiegeware meist bis etwa 5 % von der Rechnung ab, nach oben wie nach unten.
- Auch Gruppen ohne Zuteilung bekommen manchmal etwas. Absprachen und geänderte Liefermengen stehen als freier Text daneben.

- [ ] **V1 Stand je Produkt** (M; offen/geprüft/unklar gebaut 2026-12-30, siehe V5; „in Arbeit“ und „digital erfasst“ kommen mit V4): offen, in Arbeit, digital erfasst, vom Papier übertragen, jeweils mit wem und wann. Grundlage für
      gemischtes Arbeiten: Was noch offen ist, bleibt sichtbar, doppelt Erfasstes fällt auf.
- [ ] **V2 Einzeln speichern** (M): Heute sendet das Formular alle Mengen auf einmal und überschreibt damit Änderungen, die
      andere inzwischen gespeichert haben.
- [ ] **V3 Papierliste bleibt, wie sie ist** (S, optional): muss kompakt sein (oft über 20 Seiten, 2-auf-1). Eine einzige Spalte „Menge“
      gab es früher schon: leer, Haken und Strich ließen sich nicht deuten, daher die Spalten „✓“ und „Ø“, mit gemischtem Erfolg. Am
      Papier ist also wenig zu gewinnen, die Lösung ist V4. Klein und unstrittig: Einheit in den Spaltentitel („Menge in g“) und ein
      QR-Code auf Seite 1, der diese Bestellung im Verteilmodus öffnet. Keine Codes je Produkt.
- [ ] **V4 Verteilmodus am Smartphone** (L, das eigentliche Ziel): Produkt per EAN, Suche (Name, Artikelnummer) oder „nächstes offenes“ wählen; Obst, Gemüse und
      Käse haben oft keine EAN. Dann Gruppe für Gruppe: erwartete Menge groß anzeigen, bestätigen oder ändern. Rest und Summe sofort
      sehen.
      - Stückware: „alles wie erwartet“ mit einem Tippen. Wiegeware: Gewicht je Gruppe, Zahlentastatur, automatisch weiter.
      - Bei starker Abweichung vom Erwarteten nachfragen (z. B. 25 statt 2500 getippt).
      - Alle Gruppen zeigen, die bestellt haben, auch bei Zuteilung 0. „Nicht geliefert“ für das ganze Produkt, geänderte
        Liefermenge, Notiz je Produkt.
      - **Akzeptanz entscheidet.** Vom besseren Ablauf profitiert bisher nur die Abrechnung, das Verteilteam hat mit Papier keine Mühe. Der
        Verteilmodus muss für das Team selbst mindestens so schnell sein und ihm etwas bringen: laufender Rest, Überblick über
        Offenes, Vorschlag bei zu wenig Ware, keine Rückfragen später.
      - Mehrere Geräte zugleich, jedes Produkt zeigt, wer daran arbeitet. Große Tasten, wenig Text, alles rückgängig zu machen, kurze
        Netzausfälle überbrücken. Auch ein gemeinsames Tablet an der Waage, damit niemand ein eigenes Smartphone braucht.
      - Papier bleibt je Produkt jederzeit möglich, V1 zeigt, was noch zu übertragen ist.
      - **Ablauf wie heute**: Gebinde vom Rollgitterwagen nehmen, Menge prüfen, direkt an alle Gruppen verteilen. Also Produkt für
        Produkt: 1. Produkt finden, 2. Liefermenge bestätigen oder ändern, 3. Gruppen der Reihe nach, 4. Rest klären (V8), fertig.
      - Schritt 3 für eine Person (wiegen, tippen, weiter) und für zwei (eine portioniert und sagt an, eine tippt). Deshalb aktuelle und
        nächste Gruppe zeigen, Reihenfolge frei wählbar.
      - Zwei Waagen ohne Datenanschluss: Gewichte werden getippt. Bei Wiegeware an die Tara erinnern und melden, wenn alle Gewichte um
        etwa denselben Betrag abweichen.
      - **Jede Woche ein anderes Team**: Fast alle benutzen es zum ersten Mal. Muss sich ohne Einweisung selbst erklären, höchstens
        ein kurzer Hinweis je Schritt. Rückmeldung direkt aus der App („Das hat genervt“).
      - **Erster Versuch** nach Lieferung statt nach Team: über mehrere Wochen dieselbe kleine Lieferung mit viel Wiegeware (etwa 14
        Produkte), anfangs mit einer Person dabei, die das System kennt. Der Großhandel bleibt zunächst auf Papier.
      - **Hände frei**: Beim Verteilen legt man das Gerät ständig weg. Darum fester Platz an der Waage (Tablet oder Smartphone im
        Ständer), Bildschirm bleibt an, große Tasten auch für feuchte Finger, höchstens eine Eingabe je Gruppe. Auch erst mehrere
        Portionen wiegen und dann eintippen. Nichts geht verloren, wenn man mittendrin aufhört.
      - **Eingabe**: Die vorhandene Ansicht taugt nicht einmal zum Ausprobieren (Felder einzeln antippen, kleine Systemtastatur).
        Nötig ist ein eigenes großes 3×4-Zahlenfeld fest auf dem Schirm, nie die Systemtastatur. Es geht
        immer um genau eine Gruppe, nach jeder Aktion springt die Ansicht zur nächsten.
      - **Knöpfe je Gruppe**: ein großer Hauptknopf, der sagt, was er tut: ohne Eingabe „Wie erwartet: 2.500 g“, nach dem Tippen
        „2.480 g übernehmen“. Dazu „Nichts“, „Später“ und „Zurück“. Die Waagen zeigen kg
        mit festen drei Nachkommastellen: Man tippt die Ziffern ab und lässt das Komma weg (2,480 → 2480), das sind genau die Gramm.
        Anzeige läuft wie an der Kasse von rechts ein („2,480 kg“). Keine Komma-Taste.
      - **Kleinste Version zum Erproben** (M, ohne Schemaänderung): Produktliste der Bestellung mit Suche, Liefermenge prüfen, Gruppen
        nacheinander, am Ende Summe und Differenz. Speichert jede Gruppe einzeln über `sql_change_verteilmenge()` in die normale
        Verteilung, betrifft also weder A10 noch die Abrechnung. Papier läuft mit. Bearbeitungsstand (V1), Knöpfe aus V8, Scannen und
        Vorschläge erst, wenn sich das an der Waage bewährt. Ob ein Produkt schon dran war, merkt sich vorerst nur das Gerät.
      - Kein Entwurf zum Trockenüben: Ob es taugt, zeigt sich nur beim echten Verteilen.
- [ ] **V5 Schnelles Übertragen vom Papier** (M; erster Teil gebaut und gepusht 2026-12-30):
      - Gebaut, ohne Schemaänderung: feste Reihenfolge, Tab nur über Zeilen des Zettels, Enter speichert das Produkt und springt zum nächsten
        offenen, Komma bei g und ml als kg bzw. l, auffällige Mengen farbig, Summenkontrolle. Liefermenge
        nur noch Anzeige, zu ändern im Lieferschein. „Geprüft“ steht seit dem zweiten Teil auf dem Server.
      - Zweiter Teil, gebaut 2026-12-30 mit Schemaänderung (DB 48 bzw. 10005), gepusht 2026-12-30: Stand je Produkt auf dem Server mit wem
        und wann. „Unklar“ mit Notiz (Taste U bzw. +), Liste der offenen Fragen zum Kopieren, Hinweis in der Abrechnung (sperrt nicht).
        Mehrere Gruppen: weitere Zeile anklicken und wieder U, die Fragen sammeln sich in einer Notiz.
        Abweichende Basarmenge laut Zettel wird mitgespeichert (`verteilstand_basarmenge`), der Basarbestand bleibt berechnet.
        Mengen mit sechs Nachkommastellen, Reste unter 1/1000 V-Einheit erscheinen nicht im Basar.

      Hintergrund: Macht der Abrechnungsdienst ab Freitagabend, meist am Wochenende oder in
      der Folgewoche: Zettel durchgehen, Abweichungen suchen, mit Ziffernblock und Tabulator eintragen. Am meisten halten
      unleserliche Zahlen und unklare Markierungen auf.
      - **Reihenfolge immer wie auf dem Zettel.** Heute verschiebt sie sich: Gruppen, die nur im Basar gekauft haben, erscheinen als
        zusätzliche Zeilen mittendrin, und Produkte ohne Lieferung und Zuteilung verschwinden. Künftig nur Zeilen des Zettels in der
        Tab-Folge; Basarkäufe getrennt darunter, Produkte mit Menge 0 grau an ihrem Platz.
      - Bedienung bleibt: vorausgefüllt, nur Abweichungen tippen, Tab zum nächsten Feld. Neu: Enter = Produkt geprüft, speichern,
        weiter zum nächsten. Man sieht, wie weit man ist, und kann später oder zu zweit weitermachen (V1, V2).
      - Bei Produkten in g eine Eingabe mit Komma als kg deuten („1,97“ → 1970) und die gedeutete Menge zeigen.
      - **Hilfe bei unleserlichen Zahlen**: Summe und Differenz zur Liefermenge laufend anzeigen, Werte weit neben der erwarteten Menge
        hervorheben. Oft zeigt die Summe, ob 3390 oder 3990 gemeint ist. Danach die Knöpfe aus V8.
      - **„Unklar“** je Zeile mit Notiz: weiterarbeiten statt hängen bleiben, am Ende eine Liste der offenen Fragen. Vor dem Abschluss
        der Abrechnung müssen sie geklärt sein.
      - Warnen, wenn der Basarrest durch eine Korrektur negativ wird, weil inzwischen schon etwas gekauft wurde.
      - Handschrift automatisch zu lesen lohnt nicht: Ziffern wie 3 und 9 sind selbst vergrößert kaum zu unterscheiden.
- [ ] **V8 Wiegedifferenz** (S–M; Knöpfe und Eingabefeld für die Basarmenge gebaut und gepusht 2026-12-30 zusammen mit V5; offen ist die Idee mit der Waage): Summe der Gewichte gegen die Rechnungsmenge zeigen (in g und %) und die üblichen Wege als Knöpfe
      anbieten. Der Mensch entscheidet, die Software schlägt höchstens nach Größe vor. Die Liefermenge bleibt die der Rechnung.
      - **Glattziehen** (kleine Abweichung): vorhandener Zauberstab, skaliert alle Gruppen anteilig. Vorher A9 beheben.
      - **Auf Müll** (verdorben oder zu wenig da): Rest als Verlust der ganzen FC.
      - **Als negativer Müll** (großzügige Lieferung): Gruppen zahlen die tatsächliche Menge, der Überschuss kommt der ganzen FC zugute.
      - **In den Basar**: nur wenn wirklich Ware übrig ist.
      - Idee: Weicht jede Gruppe um etwa gleich viel ab, war vermutlich die Waage falsch tariert. Dann wäre ein gleicher Abzug je Wiegung
        gerechter als anteiliges Kürzen.
- [ ] **V6 Fisch und Fleisch nach Gewicht** (M): Der Händler schreibt Gewicht und Gesamtpreis auf jede Packung; beides muss notiert sein, bevor die Ware an die
      Gruppen geht. Die Rechnung ist nur summarisch, der Kilopreis kann je Lieferung neu sein und durch Rundung auch innerhalb
      einer Lieferung leicht schwanken.
      - Erfassen je Packung: Sorte, Gewicht, Preis, Gruppe. Kilopreis nie eintippen, sondern berechnen.
      - Je Sorte und Lieferung ein Preiseintrag mit mittlerem Kilopreis (Summe Preise / Summe Gewichte). So passt die Gesamtsumme,
        einzelne Gruppen weichen um Rundungsbeträge ab (ist in Ordnung). Originalpreis je Packung mitspeichern.
      - Sofort warnen, wenn der Kilopreis einer Packung deutlich vom Mittel abweicht (Tippfehler, falsche Sorte).
      - Summe aller Packungen gegen den Rechnungsbetrag prüfen. Brutto/netto beachten: `lieferpreis` ist netto.
      - Eigenständig nutzbar, auch wenn sonst auf Papier verteilt wird; guter erster Versuch vor V4.
- [ ] **V7 Versuch auswerten** (S): Dauer, Fehler und Akzeptanz mit Papier vergleichen, erst dann ausbauen.

- [ ] **V9 Ungeplante Ware sofort im Basar** (M): Ersatz und Unerwartetes legt erst die Abrechnung an, Tage nach dem Verteilen. Bis dahin
      geht der digitale Basarkauf dafür nicht, obwohl der Bestand sonst schon ab dem Lieferdatum da ist.
      - Beim Verteilen am Smartphone anlegen: EAN scannen (Treffer im Katalog übernimmt Name, Einheit, Preis), sonst Name, Menge und
        geschätzter Preis. Gilt als „vorläufig“; die Abrechnung ordnet es im Rechnungsabgleich der Position zu (wie „In Lieferschein
        übernehmen“), Preis und Menge folgen dann der Rechnung.
      - Nicht bestellte Trockenware geht heute ungeöffnet zurück und gehört nicht in den Basar. Betroffen sind Ersatz und zu viel
        gelieferte Frischware. Sinnvoll ist daher auch „geht zurück“ als Auswahl, als Merkposten für die Reklamation.
      - Mit dem Avis (G13) entfällt das für den Großhandel weitgehend, für die anderen Lieferanten nicht.
- [ ] **V10 Basarkauf ohne Papierliste** (M, `guteluise`): Die Papierlisten werden nur alle paar Wochen nachgetragen und sind oft schwer zu lesen.
      Schwund fällt dadurch spät auf. Papier braucht es vor allem, wenn das Produkt nicht zu finden ist (EAN falsch, fehlt oder noch nicht angelegt).
      - Knopf „Nicht gefunden“ im Basarkauf: Name, Menge, wenn möglich EAN oder Foto. Landet als offener Kauf bei der Abrechnung bzw.
        dem Basardienst und wird mit einem Klick einem Basarprodukt zugeordnet, erst dann gebucht. Der Gruppe als „noch offen“ zeigen.
      - Dabei gleich lernen: unbekannte EAN dem zugeordneten Produkt dauerhaft zuweisen, damit der nächste Scan trifft.
      - Danach Schwund laufend zeigen: Bestand gegen letzte Zählung, älteste Reste zuerst. Erst sinnvoll, wenn kaum noch Papier aussteht.
      - Für Leute ohne Smartphone einfache Ansicht am Rechner im Raum.

- [x] **V11 Ziffernfeld im Basarkauf** (S–M, `guteluise`, `windows/basar_kauf.php`; gebaut 2026-12-31): Gewichte einzugeben war unbequem: in das
      kleine Feld tippen, alte Zahl löschen, Systemtastatur verdeckt die Seite.
      - Baustein `js/ziffernfeld.js` (3×4-Ziffernfeld, Plus/Minus, Umrechnung „285 g = 0.285 kg“) für Kauf und Inventur, gedacht auch für
        den Verteilmodus (V4). Die Systemtastatur bleibt zu, eine echte Tastatur geht weiter.
      - Wiegeware: Ziffernfeld sofort offen, Menge leer. Als Wiegeware gilt Ware in g, deren V-Einheit von der L-Einheit abweicht oder
        1000 g ist; das trifft 714 der 725 krummen Basarkäufe in g. Packungen (150 g / 150 g) und Stückware behalten Plus/Minus,
        das Ziffernfeld kommt dort beim Tippen auf die Menge.
      - Mehr als im Basar: Der Browser fragt nach, der Server verbietet nichts. Er kennt den Bestand vom Laden der Seite.
      - Inventur: zeigt den Unterschied zum Bestand; nur noch mit Dienst 4.
      - Nebenbei behoben: Nach einem Kauf sank der Bestand nur in einer der beiden Listen (Barcode oder Suche).
- [ ] **V12 Laufende Inventur beim Kauf** (S–M, `guteluise`, offen, ob gewünscht): Nach jedem Kauf fragte der Basarkauf früher „Wieviel ist
      noch übrig?“. Das verwirrte viele und war zuletzt abgeschaltet, manche vermissen es aber. Falls es wiederkommt, dann verbessert, z. B. nur
      bei wenig Rest oder lange nicht gezählter Ware, und klar als freiwillig erkennbar.
      - Mit V11 aus dem Code entfernt. Nachschlagen: `git show afec5fa:windows/basar_kauf.php`, dort `withInventory`,
        `openCheckRemaining()` und der Bereich `check-remaining`.
      - Zum Wiedereinführen: `openEnterAmount()` für die Zählung nach dem Kauf mitbenutzen, die Aktion `inventur` wieder für Dienst 0 zulassen.

## G. Rechnungen und Pfand

Heute gleicht Dienst 4 Liefermengen, Preise und Pfand von Hand ab (`lieferschein`, `pfandzettel`, `abrechnung`). Rechnungen kommen
meist als PDF, selten als E-Rechnung, teils nur auf Papier (z. B. Fisch). BNN gibt es nur für Kataloge.

Vorarbeit: das externe Projekt „Terra-Pfandrechner“ (JavaScript, im Browser). Es liest aus Terra-PDFs **alle** Positionen mit
Artikelnummer, Einzelpreis, bestellter und gelieferter Menge, nicht gelieferte Ware samt Grund sowie Pfand, und prüft gegen die
MwSt-Tabelle der Rechnung. Bei drei Rechnungen (67, 110 und 133 Zeilen, April bis Dezember 2026) stimmen im Browser alle Summen. Mit
`pdftotext` statt pdf.js fiel bei der dritten eine Zeile weg, weil „6 D“ als „6D“ gelesen wurde; die Summenkontrolle hat es gemeldet.

- [ ] **G1 Beispiele sammeln** (S, teilweise erledigt): Eine Abrechnungswoche mit vier Lieferanten liegt vor, nicht im öffentlichen Repo:

      | Beleg | Form | Artikelnummern | Preise | Besonderheit |
      |---|---|---|---|---|
      | Großhandel (Terra) | PDF mit Text, 6 Seiten | ja | netto | Pfand, Fehlmengen, Ersatzartikel |
      | Bäckerei | nur XML (XRechnung, CII) | ja | netto | zwei Lieferscheine in einer Rechnung |
      | Gemüsehof | PDF mit Text, aus Tabelle | nein | netto | nur Produktnamen, halbe Kilo |
      | Fleisch | PDF mit Text, eine Zeile | nein | brutto | Stück und Gesamtgewicht, kein Einzelgewicht |

      Keine Texterkennung nötig. Es fehlen noch Fisch und andere Papierbelege.
- [x] **G8 Pfandverpackungen: Artikelnummer und feste Werte** (`stable`; gebaut und gepusht 2026-12-29):
      - Gepusht: Spalten `artikelnummer` und `aktiv`, Dubletten zusammenführen, Sortieren, Feld „Pos.“ (DB-Version 47 bzw. 10004).
      - Gepusht, ohne neue DB-Version: Wert und MwSt gesperrt ab der ersten abgerechneten Bestellung; „Neuer Preis“ als
        weiterer Eintrag mit derselben Artikelnummer; Artikelsummen über gleiche Artikelnummern in der Übersicht des Lieferanten (bei
        Sortierung nach Art.-Nr.); nie Benutztes löschen, auch direkt in der Liste. Bewusst keine eigene Verbindungsspalte: Nummer ändern löst die Verbindung.
      - Kein Gültigkeitszeitraum: Es zählt der Wert auf der Rechnung, nicht das Datum. Alter und neuer Wert können in der
        Übergangszeit nebeneinander vorkommen, und ein Stichtag müsste gepflegt werden.
- [ ] **G9 Freie Rechnungsposten** (M, niedrige Priorität): mehrere „Sonstiges“-Posten je Abrechnung mit Titel, MwSt und Netto, auch
      negativ; Brutto berechnet. Bisher gibt es ein einziges Feld „Sonstiges“. Nur angehen, wenn Beispielrechnungen (G1) den Bedarf
      zeigen.
- [ ] **G2 Terra-Pfand in den Pfandzettel** (M, braucht G8): PDF im Browser auswählen, `core.js` füllt „berechnet“ → `anzahl_voll`
      und „gutgeschrieben“ → `anzahl_leer` vor, Mensch prüft und speichert.
      - Zuordnung über Artikelnummer, Wert und MwSt. Drei Fälle:
        alles gleich → Mengen vorfüllen; Nummer bekannt, Wert oder MwSt neu → neuer Preis **oder** Fehler des Lieferanten, dann
        anderem Eintrag zuordnen; Nummer unbekannt → vorhandenen Eintrag zuordnen oder neu anlegen.
      - Zuordnungen merken, in eigener Tabelle: Lieferant, Artikelnummer, Wert, MwSt → Verpackung. Beispiel: Terra führt 999470
        (EuroPool-Kiste) fälschlich auch mit 3,50 €; das wird als 999480 (IFCO Lift Lock) gebucht. Gemerkte Zuordnungen beim
        Vorfüllen kenntlich machen und wieder löschbar halten.
      - Nichts wird ohne Bestätigung angelegt. Schon eingetragene Mengen nicht stillschweigend überschreiben.
      - Kontrolle: Pfandsummen je MwSt-Satz gegen die Rechnung, passend zu den Teilsummen im Pfandzettel.
      - Mehrere Rechnungen je Abrechnung zulassen und addieren; dieselbe Rechnungsnummer nicht doppelt.
      - Kleine Fassung (gebaut 2026-12-29, ohne G8): `js/terra.js`, `js/terra_worker.js`, `js/pfand_vorfuellen.js`, pdf.js 6.5.438. An drei
        Rechnungen geprüft. Fehlende
        Verpackungen neu anlegen oder zuordnen und Bezeichnungen aus der Rechnung übernehmen geht auch schon. Offen: Zuordnungen merken.
      - **Dubletten zusammenführen** (gebaut 2026-12-29, vom User getestet): Fenster `windows/pfand_dubletten.php`, Spalte `aktiv` aus G8
        vorgezogen (DB-Version 46 bzw. 10003). Nur bei gleichem Lieferanten, Wert und MwSt. Vorausgewählt bei gleicher Nummer: es bleibt
        der zuletzt benutzte Eintrag, bei gleichem Datum der häufigere, dann der ältere. Alte Buchungen stehen im Logbuch.
- [ ] **G10 Belegarchiv** (M, `stable`, unabhängig von G2–G6): Rechnungen lagen bisher ausgedruckt im Ordner. Bei reinen
      XML-Rechnungen ist die Datei das Original, ein Ausdruck ersetzt sie nicht.
      - Neue Tabelle `belege`: Datei unverändert, Dateiname, Typ, SHA-256, Zeitpunkt, hochladender Dienst, Abrechnung. Mehrere
        Belege je Abrechnung. In der Datenbank statt als Datei: kommt ohne weitere Einrichtung in jede Sicherung. Größenordnung
        einer Instanz: etwa 400 KB je Woche.
      - Nach der Abrechnung weder ändern noch löschen; Korrekturen als weiterer Beleg. Gleiche Datei nicht doppelt.
      - Anzeige und Download für Dienst 4 im Abrechnungsfenster. Fremde Dateien nur als Download ausliefern, nie direkt im Browser
        darstellen.
      - Lesbare Druckansicht für XML-Rechnungen (G11), damit der Papierordner weiter funktioniert.
      - Prüfen: `mysqldump`-Download und Uploadgrenzen, Aufbewahrungsdauer. Food-Coops haben verschiedene
        Rechtsformen; das Original unverändert aufzuheben passt für alle.
- [ ] **G3 Gemeinsames Zwischenformat** (S): Ausgabe von `core.js` verallgemeinern (Kopf, Positionen, Pfand, Summen je Steuersatz,
      Prüfergebnis). Tests mit anonymisierten Textauszügen.
      - Nötig laut G1: Lieferschein je Position, Artikelnummer optional, Netto- oder Bruttopreise, Datum als Text statt `Date`
        (sonst verschiebt die Zeitzone den Tag).
      - Jede Rechnung muss gegen ihre eigenen Summen geprüft sein, sonst keine Übernahme ohne ausdrückliche Bestätigung.
- [ ] **G11 E-Rechnung anzeigen und lesen** (`stable`, vorgezogen): XRechnung und ZUGFeRD, ein Leser für alle Lieferanten.
      - **Stufe 1, Anzeige und Druck** (fertig; S–M, ohne Schemaänderung und ohne Abhängigkeiten): neues Fenster, erreichbar aus der
        Abrechnung. XML-Datei auswählen, Auslesen und Darstellen ganz im Browser, kein Upload. Zeigt Kopf, Positionen nach
        Lieferschein gruppiert, Steuertabelle, Zahlungsangaben und Fälligkeit. Druckansicht mit Dateiname und dem Hinweis, dass die
        XML-Datei das Original ist.
      - Rechnet Positionen, Steuer und Endbetrag nach und zeigt Abweichungen als Hinweis, ohne zu blockieren. Auch Zu- und
        Abschläge auf Positions- und Rechnungsebene berücksichtigen.
      - Nicht erkannte Felder am Ende auflisten statt still weglassen. Inhalte nur als Text einsetzen, nie als HTML.
      - **Stufe 2, Archiv** (G10): Datei an der Abrechnung ablegen, dieselbe Ansicht öffnet auch archivierte Belege.
      - **Stufe 3, ZUGFeRD** (S): XML-Anhang per pdf.js aus dem PDF holen (pdf.js kommt auch mit G2). Eilt weniger, weil das PDF schon
        lesbar ist.
      - **Stufe 4, Import** (G3, G5, G6): dieselben Daten für den Abgleich mit der Bestellung.
      - Zuerst CII (deckt ZUGFeRD und das vorliegende Beispiel ab), UBL erst bei Bedarf, aber mit verständlicher Meldung. Eigene
        Darstellung statt der offiziellen KoSIT-Stylesheets, denn die bräuchten einen zusätzlichen XSLT-Prozessor.
      - Tests mit öffentlichen Beispielrechnungen, nicht mit echten.
- [ ] **G4 Weitere Lieferanten** (je S–M): Regeln je Lieferant nur, wo es sich lohnt, also bei vielen Positionen oder jeder Woche.
      Einzeilige Rechnungen von Hand. Papier und Scans von Hand oder über V6.
- [ ] **G5 Abgleich mit der Bestellung** (L): Positionen über Artikelnummer zuordnen, sonst Bestellnummer oder Name, und Zuordnungen
      merken. Nur Abweichungen anzeigen: Menge, Preis, Einheit, nicht geliefert, Ersatzartikel. Eine Rechnung kann mehrere Bestellungen
      umfassen (`abrechnung_id`); dann über den Lieferschein trennen.
      - An einer Woche mit Terra geprüft (22 von 29 Seiten der Liste): Von rund 65 Positionen weichen etwa 12 ab, durch Preis,
        Stückzahl, tatsächliches Käsegewicht, Ausfall oder Ersatz. „Nur Abweichungen zeigen“ spart also viel.
      - Auch umgekehrt prüfen: verteilt, aber nicht auf der Rechnung.
      - Bei Terra zuerst das Avis vom Vortag abgleichen (G13), die Rechnung ergänzt dann nur noch Käsegewichte und Pfand.
      - Lesende Fassung (gebaut 2026-12-29): Fenster `windows/rechnungsabgleich.php` mit `js/rechnungsabgleich.js`, schreibt nur auf Knopfdruck (G6). Zuordnung über
        Artikelnummer, bei Produkten ohne Nummer über Bestellnummer oder gleichen Namen. Bei mehreren Lieferscheinen sind die
        passenden vorausgewählt. Geprüft an einer Bäckereirechnung (4 von 22 Produkten weichen ab, der zweite Lieferschein passt ganz zur
        Vorwoche) und einer Terra-Rechnung (13 von 92).
      - Rechnungen ohne Artikelnummern (gepusht 2026-12-30): `js/tabellenrechnung.js` liest einfache PDF-Tabellen (Menge,
        Produkt, Einzelpreis, Summe). Zuordnung über den Namen, Abweichendes zum Prüfen; Bestätigtes steht je Lieferant in der
        Tabelle `lieferanten_produktnamen` (DB 51 bzw. 10008) und gilt für alle. An vier Rechnungen des Gemüsehofs geprüft: alle 52 Positionen richtig, übrig nur echte Abweichungen.
      - Weitere Lieferanten mit PDF-Tabelle: ab dem zweiten Beispiel Beschreibung (Spalten, Überschriften, Steuer) und Leser trennen, mit
        Synonymen und Rechenprobe; Spalten selbst zuweisen erst bei mehreren solchen Lieferanten.
      - Rechnung neben bzw. unter dem Vergleich (gepusht 2026-12-30): PDF im Betrachter des Browsers, E-Rechnung wie im eigenen Fenster; die
        Datei liegt nur im Browser-Tab. Fenster nur für Dienst 4.
      - Offen: Übernahme ausbauen (G6), eventuell ohne Neuladen, damit das PDF nicht auf die erste Seite springt.
- [ ] **G13 Lieferavis vor dem Verteilen** (L, braucht B3, G3 und G5): Terra schickt am Vortag ein Avis als PDF per E-Mail, fast gleich
      aufgebaut wie die Rechnung. Andere Lieferanten schicken vorab nichts (Stand 2026-12-28), daher bewusst nur für Terra bauen.
      - Geprüft an einer Woche (92 Warenpositionen): Preise, Mengen, Ausfälle und Ersatz stimmen mit der späteren Rechnung überein. Nur
        vier Käse stehen mit Nenngewicht statt gewogenem Gewicht da, und Pfand fehlt als Position.
      - **Kein Dienst ist zuständig**: Der Bestelldienst ist nach der Bestellung fertig, der Verteildienst druckt nur, der
        Abrechnungsdienst kommt danach. Darum automatisch nach festen Regeln anwenden, der Verteildienst sieht das Ergebnis.
      - **Regeln** (immer von den bestehenden Zuteilungen aus ändern, nicht alles neu berechnen):

        | Fall | Automatisch |
        |---|---|
        | Ausfall | Liefermenge und Zuteilungen auf 0 |
        | Neuer Preis | neuer Preiseintrag; ab einstellbarer Grenze zusätzlich markieren |
        | Mehrmenge | zuerst nicht voll bediente Festbestellungen, dann offene Toleranzen, Rest in den Basar |
        | Mindermenge | zuerst Basaranteil, dann Toleranzanteile, dann Festbestellungen kürzen (siehe unten) |
        | Ersatz, Preis je Einheit höchstens 15 % teurer (einstellbar), gleiche Einheit | an die Besteller des Originals, als „Ersatz für …“ markiert |
        | Ersatz, deutlich teurer oder andere Einheit | ganz in den Basar |
        | Nicht bestellt, nicht zuzuordnen | in den Basar und als offen markieren |

      - **Kürzen von Festbestellungen**: Jede Gruppe behält möglichst eine Verteileinheit, der Rest wird nach offener Bestellmenge
        aufgeteilt; übrige Einheiten nach größtem Rest, bei Gleichstand per Los. Reicht es nicht für alle, entscheidet das Los, wer etwas bekommt. Beispiel: bestellt
        1, 1, 2, 4, 4, geliefert 9 → 1, 1, 1, 3, 3. Losergebnis speichern, damit ein zweiter Lauf nichts ändert.
      - Bei Wiegeware kleine Abweichungen vom Nenngewicht nicht umverteilen, das klärt sich beim Wiegen (V8).
      - An einer Woche gegen die tatsächlichen Entscheidungen geprüft: Kokosmilch (Ausfall), Kräuterseitling (Ersatz, 2 % teurer),
        Bataviasalat (12 statt 8, Rest in den Basar) und Duschbad (3 statt 2, Rest in den Basar) kämen genauso heraus. Eine Mindermenge
        war nicht dabei.
      - **Sicherheit**: Nur anwenden, wenn Kundennummer, Lieferdatum und die meisten Artikel zur Bestellung passen; Absender prüfen. Alles
        protokollieren, je Produkt rückgängig zu machen. Von Hand geänderte Produkte nie überschreiben. Die spätere Rechnung ist die
        zweite Kontrolle.
      - **Anzeige**: Oben auf der Verteilliste „Änderungen laut Avis“ mit offenen Punkten. Kam keins oder ließ es sich nicht lesen, steht
        auch das dort.
      - Abweichung zur eigenen Bestellung melden, z. B. 2 bestellt, 3 geliefert. Terra wiederholt je Position die bestellte Menge mit
        einem gekürzten Produktnamen.
      - **Stufe 1**: Regeln bauen, PDF von Hand auswählen. **Stufe 2**: Mailabruf mit Probelauf, der einige Wochen nur Vorschläge
        zeigt. **Stufe 3**: automatisch anwenden.
      - Mailabruf aus einem eigenen Postfach, an das die Avise weitergeleitet werden; nicht das Passwort des Hauptpostfachs hinterlegen.
        Auf dem Server denselben Parser (`core.js`) mit Node nutzen, nicht zweimal pflegen. Instanzen ohne Node nutzen Stufe 1.
      - Am Parser zu ändern: Kopf ohne Rechnungsnummer, Tabellenkopf nur auf Seite 1, umbrochene Spalten („0,7“ / „5 KG“), Summe enthält
        Artikelpfand ohne eigene Zeile. Mit einer Probeänderung wurden 91 von 92 Positionen gelesen.
- [ ] **G12 Sammelrechnungen** (M): Manche Lieferanten rechnen erst nach langer Zeit mehrere Lieferungen gemeinsam ab. Je Lieferant
      offene Lieferungen ohne Rechnung mit Datum und erwartetem Betrag auflisten, die zur Rechnung passenden ankreuzen und die Summe
      vergleichen. Technisch reicht `abrechnung_id`; das Zusammenfassen geht heute nur paarweise.
      - Gebaut 2026-12-29, gepusht 2026-12-30: Nennt eine lesbare Rechnung mehrere Lieferscheine, findet der Rechnungsabgleich die
        passende Lieferung nach Datum und Inhalt und fasst auf Knopfdruck zusammen. Irrtümlich abgerechnete werden dabei wieder geöffnet,
        aber nur vorgeschlagen, wenn höchstens 20 % des Werts abweichen (sonst 50 %).
      - Offen: Ankreuzliste für Lieferanten ohne lesbare Rechnung oder ohne Lieferscheinnummern.
        Fall Eier: Rechnung nach bis zu drei Monaten über 1 bis 12 Wochenlieferungen, alle fast gleich, also nicht über den Inhalt
        zuzuordnen. Meist sind es aufeinanderfolgende Lieferungen, selten ein Nachzügler. Entwurf für ein Fenster „Sammelrechnung“ je Lieferant:
        1. Alle verteilten, nicht abgerechneten Lieferungen ab der ältesten, mit Datum, Betrag, Notiz und laufender Summe. Schon
           zusammengefasste als eine Zeile, irrtümlich abgerechnete einblendbar und wieder zu öffnen.
        2. Rechnungsbetrag oder „Lieferungen von/bis“ eingeben: Der passende Block wird angekreuzt, die Differenz angezeigt. Passt keiner
           genau, der nächstliegende; Haken von Hand änderbar.
        3. Ein Knopf fasst alle zusammen (`sql_abrechnungen_zusammenfassen()`) und trägt die Rechnungsnummer ein.
        „Ohne Rechnung“ lässt sich nicht am Feld Rechnungsnummer erkennen, dort stehen oft Notizen. Hilfreich wäre eine Beispielrechnung:
        Führt sie die Lieferungen einzeln auf, lässt sich eine Differenz der Woche zuordnen.
- [ ] **G6 Übernahme** (M, Schritt 4 braucht B3): Mensch bestätigt, dann Liefermengen, Preise, Pfand und Rechnungsnummer in einer Transaktion.
      - Schritt 1 (gebaut 2026-12-29, gepusht 2026-12-30): Knöpfe im Rechnungsabgleich für Preis, Menge und „auf 0“, je Produkt. Neuer Preis gilt ab
        Lieferdatum bis zum nächsten Eintrag. Zuteilungen bleiben, zu viel Verteiltes wird gemeldet.
        Andere Stückzahl je Kiste (Salat 12 statt 8) nach Rückfrage zusammen mit dem Preis, samt Liefermenge und Gebindegröße.
      - **Rechnung nie blind übernehmen**: Lieferanten vergessen auch Positionen. Geliefert, aber nicht berechnet, hat deshalb keinen
        Knopf, sondern kommt in den Text für eine Rückfrage.
      - Schritt 2 und 3 (gebaut 2026-12-29, gepusht 2026-12-30): nicht bestellte Ware aufnehmen, unbekannte wird dabei angelegt. Ersatz
        bekommt immer ein eigenes Produkt. Das Formular zeigt Bestellung und Zuteilung des Originals und nimmt daneben die neue
        Verteilung auf, vorbelegt bei passender Einheit. In der Verteilliste lassen sich jetzt auch Gruppen ohne Bestellung eintragen.
      - Für Ersatz „ausgeborgte“ Produkte (Bestellnummer weicht von der Artikelnummer ab) werden angezeigt; ein Knopf legt den
        Preiseintrag an, der ab dem Tag nach der letzten Lieferung wieder die eigentliche Nummer bestellt.
        Dieselbe Liste steht für den Bestelldienst in der Produkte-Ansicht, dort auch mit „als Artikelnummer setzen“ und Katalogsuche.
      - Offen, Schritt 4: alle Preise auf einmal.
      Rechnungssumme gegen das Ergebnis der Foodsoft prüfen. Beleg an der Bestellung ablegen.
- [ ] **G7 Zahlungsabgleich mit Rechnungen** (S, niedrige Priorität): Kontoimport ist schon bequem.

- [ ] **G14 „Rechnung geprüft“ und offene Zahlungen** (M, Schemaänderung): Abschließen geht erst, wenn der Basar dieser Bestellung leer ist,
      oft Wochen später. Bezahlt werden muss vorher. Die Rechnungssumme hängt nicht von der Verteilung ab, nur von Liefermengen,
      Preisen, Pfand und „Sonstiges“, steht also schon fest, sobald die Rechnung geprüft ist.
      - **Vorbild `nahrungskette`**: Status 33 (Dienst 3 fertig) und 36 (Dienst 4 fertig) gehen ohne leeren Basar, bei 36 geht eine Mail mit
        Link an den Kontodienst. Nachteile: Reihenfolge fest an Dienste gebunden, jede Abfrage auf `STATUS_VERTEILT` muss die
        neuen Werte kennen, und jedes Speichern löst Statuswechsel und Mail erneut aus (A5).
      - **Vorschlag**: kein Status, sondern ein Vermerk an der Abrechnung (geprüft am, von wem, Betrag). Verteilen und Basar bleiben
        davon unberührt. Ändert sich die Rechnungssumme danach, Hinweis „geprüft waren 412.30, jetzt 409.80“ und neu bestätigen.
        Deckt 36 mit ab; ob die Nahrungskette 33 noch braucht, vor C1 klären.
      - **Offene Zahlungen**: Liste aller geprüften Rechnungen von Lieferanten ohne Lastschrift (neues Merkmal am Lieferanten, dazu IBAN): Betrag,
        Rechnungsnummer, Fälligkeit, Status offen / überwiesen / auf dem Kontoauszug gefunden. Ersetzt die bisher getrennt geführte Tabelle.
      - Überweisen per QR-Code (EPC, wie bei den Einzahlungen) oder Sammeldatei (SEPA `pain.001`). Der Kontoimport erkennt die Zahlung
        an der Rechnungsnummer (G7).
      - Vor dem ersten Einsatz: IBAN-Änderungen protokollieren und beim Überweisen anzeigen, damit niemand unbemerkt ein Konto austauscht.

- [ ] **G15 Eingetragen, aber nicht überwiesen** (S–M, `stable`): Häufig trägt eine Gruppe eine Einzahlung ein, um bestellen zu können, und
      vergisst die Überweisung. Beim Kontoabgleich wird der Eintrag gelöscht (`cancel_payment` in `windows/konto.php`), die Gruppe
      rutscht ins Minus und erfährt nicht, warum.
      - **Zwei Knöpfe** beim Eintragen: „Ich habe überwiesen“ und „Ich überweise noch“. Beide geben sofort Guthaben. Nur beim zweiten bleibt
        ein Hinweis mit QR-Code unter „Mein Konto“ und beim Bestellen, bis die Gruppe „jetzt überwiesen“ anklickt oder zurücknimmt.
        Kein Hinweis auf alle unbestätigten Einzahlungen: Abgeglichen wird höchstens monatlich, er stünde auch bei allen anderen dauernd da.
      - **Storno sichtbar** statt `DELETE`: Eintrag bleibt mit Betrag 0, ursprünglichem Betrag, Datum und Grund im Konto stehen. Er darf
        danach nicht mehr als ungebuchte Einzahlung gelten (`konterbuchung_id = 0`).
- [ ] **G16 Häufiger abgleichen** (offen, erst mit dem Kontodienst klären): Überwiesen wird öfter als abgeglichen.
      - **Kurzabgleich**: CSV einlesen und nur Einzahlungen bestätigen, ohne den Auszug zu buchen. Braucht A4. Fraglich, ob der
        CSV-Export dafür zumutbar ist.
      - **Mail der Bank** bei Zahlungseingang auswerten, falls die Bank das anbietet.
      - **FinTS**: Umsätze selbst abrufen. Die Banking-PIN gehört nicht auf den Webserver; der Abruf liefe beim Kontodienst (eigenes Programm
        oder Banking-Software) und schickt nur Umsätze an die Foodsoft. Regelmäßig ist eine TAN nötig.

## H. Kataloge

`update_preis()` übernimmt nur geänderte Bestellnummern automatisch; jede Preis- oder Pfandänderung braucht eine Bestätigung. Beim
BNN-Import wird Pfand nur geschätzt: Pfandfeld gefüllt und Einheit FL, GL oder ml ergibt pauschal den `gruppenpfand` des
Lieferanten. Eine bewusste Korrektur wird nicht gemerkt und bei jedem Abgleich erneut als Abweichung gemeldet.

- [ ] **H1 Korrekturen merken** (M): je Produkt festhalten, welche Felder (Pfand, Gebinde, Einheit, MwSt) bewusst vom Katalog
      abweichen und für welchen Katalogwert das gilt. Erst wenn sich dieser ändert, erneut nachfragen.
- [ ] **H2 Unkritisches automatisch übernehmen** (M): reine Preisänderung innerhalb einer einstellbaren Grenze bei sonst gleichen
      Daten. Alles protokollieren.
- [ ] **H3 Sammelprüfung** (M): alle Abweichungen eines Katalogs auf einer Seite, nach Art gruppiert, gemeinsam bestätigen.
- [ ] **H4 Pfand genauer bestimmen** (M): Pfandangaben aus BNN auswerten statt pauschal schätzen; mit Pfand aus Rechnungen (G)
      gegenprüfen.
- [ ] **H5 Falsche Katalogdaten erkennen** (S): Preissprünge, ungewöhnliche Gebinde, Einheitenwechsel vor der Übernahme markieren.
- [ ] **H6 Katalog automatisch abholen** (M): aus Mailanhang oder Download, je nach Lieferant.

- [ ] **H7 Preislisten kleiner Lieferanten** (M, wartet auf Beispiele): Die Listen (PDF, Tabelle oder Text in der Mail) arbeitet der Bestelldienst jede
      Woche von Hand ein. Einlesen, gegen die Produkte abgleichen und nur Änderungen zeigen: neuer Preis, neu im Angebot, entfallen.
      Zuordnung über Namen merken wie beim Rechnungsabgleich. Gebraucht werden je Lieferant zwei bis drei aufeinanderfolgende Listen.

## Übernommen aus ToDo.txt

Alter Stand, noch zu prüfen, ob gewünscht.

- [ ] Preishistorie in Scrollbox
- [ ] Neuen Preiseintrag sofort aktivieren
- [ ] Gruppenkontostand und Daten wöchentlich in ein Archiv mailen (passt zu D)
- [ ] „Wunderrechner“: Verteilmengen an bekannten Basarbestand anpassen
