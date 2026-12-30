<?php
// foodsoft: Order system for Food-Coops
// Copyright (C) 2026  Tilman Vogel <tilman.vogel@web.de>

// This program is free software: you can redistribute it and/or modify
// it under the terms of the GNU Affero General Public License as
// published by the Free Software Foundation, either version 3 of the
// License, or (at your option) any later version.

// This program is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU Affero General Public License for more details.

// You should have received a copy of the GNU Affero General Public License
// along with this program.  If not, see <https://www.gnu.org/licenses/>.


// dienst_person_test.php --- Namen im Dienstkontrollblatt und Bestellung fuer Basar oder Gruppe (Backlog B11)
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten).

require __DIR__ . '/hilfen.php';

const EINTRAEGE = 'FROM dienstkontrollblatt WHERE gruppen_id = 1 AND dienst = 3';

function text( $was, $ist, $soll ) {
  pruefe( "$was: '$ist'" . ( $ist === $soll ? '' : " statt '$soll'" ), $ist === $soll );
}
function sitzung( $spalte ) {
  return wert( "SELECT $spalte FROM sessions ORDER BY id DESC LIMIT 1" );
}
function abmeldeformular() {
  return formular( http( URL . '?window=dienstkontrollblatt&action=abmelden' ), 'telefon' );
}

echo "-- zwei Personen derselben Gruppe am selben Tag\n";
$db->query( 'DELETE ' . EINTRAEGE );
anmelden( 3, [ 'coopie_name' => 'Anna', 'telefon' => '111' ] );
$anna = sitzung( 'dienstkontrollblatt_id' );
anmelden( 3, [ 'coopie_name' => ' Bernd ' ] );
$bernd = sitzung( 'dienstkontrollblatt_id' );
pruefe( 'eigener Eintrag', $anna != $bernd );
text( 'erster Name bleibt', wert( "SELECT name FROM dienstkontrollblatt WHERE id = $anna" ), 'Anna' );
text( 'Name ohne Leerzeichen am Rand', wert( "SELECT name FROM dienstkontrollblatt WHERE id = $bernd" ), 'Bernd' );
anmelden( 3, [ 'coopie_name' => 'anna' ] );
gleich( 'wieder Anna, Schreibweise egal', sitzung( 'dienstkontrollblatt_id' ), $anna );
text( 'Notiz bleibt leer', wert( "SELECT notiz FROM dienstkontrollblatt WHERE id = $anna" ), '' );
text( 'Telefon bleibt', wert( "SELECT telefon FROM dienstkontrollblatt WHERE id = $anna" ), '111' );
gleich( 'Eintraege', wert( 'SELECT COUNT(*) ' . EINTRAEGE ), 2 );
pruefe( 'zu langer Name abgelehnt', str_contains( anmelden( 3, [ 'coopie_name' => str_repeat( 'x', 101 ) ] ), 'Name ist zu lang' ) );
gleich( 'kein Dienst dafuer', sitzung( 'dienst' ), 0 );

echo "-- Wer und was?\n";
$mitglied = wert( 'SELECT id FROM gruppenmitglieder WHERE gruppen_id = 1' );
$fremd = wert( 'SELECT id FROM gruppenmitglieder WHERE gruppen_id = 2' );
$db->query( "UPDATE gruppenmitglieder SET telefon = '555' WHERE id = $mitglied" );
anmelden( 0 );
$html = http( URL, [ 'login' => 'dienstwechsel', 'dienst' => 3, 'itan' => formular( http( URL ), 'login' )['itan'] ] );
pruefe( 'Mitglied und frueherer Name als Knopf', str_contains( $html, ">Vorname1 Nachname1</button>" ) && str_contains( $html, ">Bernd</button>" ) );
pruefe( 'keine fremden Mitglieder', ! str_contains( $html, 'Vorname2' ) );
anmelden( 3, [ 'person' => "m$mitglied", 'notiz' => 'hallo' ] );
text( 'Mitglied', wert( 'SELECT CONCAT_WS( "|", gruppenmitglied_id, name, telefon, notiz ) FROM dienstkontrollblatt WHERE id = ' . sitzung( 'dienstkontrollblatt_id' ) )
  , "$mitglied|Vorname1 Nachname1|555|hallo" );
pruefe( 'fremdes Mitglied abgelehnt', str_contains( anmelden( 3, [ 'person' => "m$fremd" ] ), 'nicht (mehr) zur Gruppe' ) );
gleich( 'kein Dienst dafuer', sitzung( 'dienst' ), 0 );
anmelden( 3, [ 'person' => "t$bernd" ] );
gleich( 'frueherer Name', sitzung( 'dienstkontrollblatt_id' ), $bernd );
$form = formular( http( URL . '?window=dienstperson' ), 'coopie_name' );
http( URL, [ 'person' => "m$mitglied" ] + $form );
text( 'Person gewechselt', wert( 'SELECT name FROM dienstkontrollblatt WHERE id = ' . sitzung( 'dienstkontrollblatt_id' ) ), 'Vorname1 Nachname1' );
$form = formular( http( URL . '?window=dienstperson' ), 'action' );
http( URL . '?window=dienstperson', [ 'action' => 'notiz', 'notiz' => 'spaeter', 'itan' => $form['itan'] ] );
text( 'Notiz ergaenzt', wert( 'SELECT notiz FROM dienstkontrollblatt WHERE id = ' . sitzung( 'dienstkontrollblatt_id' ) ), 'hallo --- spaeter' );
$db->query( 'UPDATE dienstkontrollblatt SET datum = CURDATE() - INTERVAL 1 DAY WHERE id = ' . sitzung( 'dienstkontrollblatt_id' ) );
http( URL );
text( 'am naechsten Tag dasselbe Mitglied, ohne Notiz', wert( 'SELECT CONCAT_WS( "|", gruppenmitglied_id, notiz, datum = CURDATE() ) FROM dienstkontrollblatt WHERE id = '
  . sitzung( 'dienstkontrollblatt_id' ) ), "$mitglied||1" );
$db->query( "UPDATE gruppenmitglieder SET telefon = '' WHERE id = $mitglied" );

echo "-- Abmelden ergaenzt nur Telefon und Notiz\n";
anmelden( 3, [ 'coopie_name' => 'Anna' ] );
$form = abmeldeformular();
pruefe( 'kein Namensfeld', ! isset( $form['coopie_name'] ) );
text( 'Telefon vorausgefuellt', $form['telefon'], '111' );
$html = http( URL, [ 'telefon' => '222', 'notiz' => 'Kuehlschrank defekt', 'coopie_name' => 'Falsch' ] + $form );
text( 'Eintrag', wert( "SELECT CONCAT_WS( '|', name, telefon, notiz ) FROM dienstkontrollblatt WHERE id = $anna" ), 'Anna|222|Kuehlschrank defekt' );
pruefe( 'Anmeldeformular ohne alte Angaben', str_contains( $html, 'Abgemeldet' ) && ! str_contains( $html, '222' ) && ! str_contains( $html, 'Kuehlschrank' ) );
anmelden( 3, [ 'coopie_name' => 'Anna', 'notiz' => 'zweite' ] );
text( 'weitere Notiz angehaengt', wert( "SELECT notiz FROM dienstkontrollblatt WHERE id = $anna" ), 'Kuehlschrank defekt --- zweite' );

echo "-- Anmeldung laeuft ueber Mitternacht\n";
$db->query( 'DELETE ' . EINTRAEGE );
anmelden( 3, [ 'coopie_name' => 'Anna', 'telefon' => '111' ] );
$gestern = sitzung( 'dienstkontrollblatt_id' );
$form = abmeldeformular();
$db->query( "UPDATE dienstkontrollblatt SET datum = CURDATE() - INTERVAL 1 DAY WHERE id = $gestern" );
http( URL );
$heute = sitzung( 'dienstkontrollblatt_id' );
pruefe( 'neuer Eintrag', $heute != $gestern );
text( 'dieselbe Person, heute', wert( "SELECT CONCAT_WS( '|', name, telefon, datum = CURDATE() ) FROM dienstkontrollblatt WHERE id = $heute" ), 'Anna|111|1' );
http( URL );
gleich( 'nur einer je Tag', wert( 'SELECT COUNT(*) ' . EINTRAEGE ), 2 );
$db->query( "DELETE FROM dienstkontrollblatt WHERE id = $heute" );
$db->query( "UPDATE sessions SET dienstkontrollblatt_id = $gestern ORDER BY id DESC LIMIT 1" );
http( URL, [ 'notiz' => 'spaet' ] + $form );
gleich( 'Abmelden legt keinen neuen Tag an', wert( 'SELECT COUNT(*) ' . EINTRAEGE ), 1 );
text( 'Notiz beim alten Tag', wert( "SELECT notiz FROM dienstkontrollblatt WHERE id = $gestern" ), 'spaet' );

echo "-- Bestellen fuer Basar oder Gruppe\n";
const BESTELLUNG = 950;
const SEITE = URL . '?window=bestellen&bestell_id=' . BESTELLUNG;
function aufraeumen() {
  global $db;
  $db->query( 'DELETE FROM bestellzuordnung WHERE gruppenbestellung_id IN (SELECT id FROM gruppenbestellungen WHERE gesamtbestellung_id = ' . BESTELLUNG . ')' );
  $db->query( 'DELETE FROM gruppenbestellungen WHERE gesamtbestellung_id = ' . BESTELLUNG );
  $db->query( 'DELETE FROM bestellvorschlaege WHERE gesamtbestellung_id = ' . BESTELLUNG );
  $db->query( 'DELETE FROM gesamtbestellungen WHERE id = ' . BESTELLUNG );
  $db->query( "DELETE FROM gruppen_transaktion WHERE notiz = 'dienst_person_test'" );
}
function bestellt( $gruppe ) {
  return (float) wert( 'SELECT SUM(menge) FROM bestellzuordnung JOIN gruppenbestellungen ON gruppenbestellungen.id = gruppenbestellung_id
                        WHERE art = 20 AND gesamtbestellung_id = ' . BESTELLUNG . " AND bestellgruppen_id = $gruppe" );
}
aufraeumen();
$db->query( "INSERT INTO gesamtbestellungen (id, abrechnung_id, name, lieferanten_id, rechnungsstatus, bestellstart, bestellende, lieferung)
             VALUES (" . BESTELLUNG . ", " . BESTELLUNG . ", 'Testhof offen', 1, 10, NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 1 DAY, CURDATE() + INTERVAL 2 DAY)" );
$db->query( 'INSERT INTO bestellvorschlaege (produkt_id, gesamtbestellung_id, produktpreise_id) VALUES (2, ' . BESTELLUNG . ', 2)' );
$db->query( "INSERT INTO gruppen_transaktion (gruppen_id, summe, valuta, notiz) VALUES (1, 1000, CURDATE(), 'dienst_person_test')" );

anmelden( 4 );
$html = http( SEITE );
pruefe( 'Seite fuer den Basar erkennbar', str_contains( $html, "' basarbestellung'" ) && str_contains( $html, 'Für den Basar bestellen' ) );
$basar = formular( $html, 'bestellen_fuer' );
gleich( 'Formular nennt den Basar', $basar['bestellen_fuer'], 99 );
http( SEITE, [ 'fest_2' => 2 ] + $basar );
gleich( 'Basar bestellt', bestellt( 99 ), 2 );

$basar = formular( http( SEITE ), 'bestellen_fuer' );
$db->query( 'UPDATE sessions SET dienst = 0, dienstkontrollblatt_id = 0 ORDER BY id DESC LIMIT 1' );
$html = http( SEITE, [ 'fest_2' => 3 ] + $basar );
pruefe( 'Basarformular ohne Dienst abgelehnt', str_contains( $html, 'NICHT gespeichert' ) );
gleich( 'Basar unveraendert', bestellt( 99 ), 2 );
gleich( 'nichts bei der Gruppe', bestellt( 1 ), 0 );

$html = http( SEITE );
pruefe( 'Seite der Gruppe nicht eingefaerbt', ! str_contains( $html, 'basarbestellung' ) && ! str_contains( $html, 'Für den Basar bestellen' ) );
$gruppe = formular( $html, 'bestellen_fuer' );
gleich( 'Formular nennt die Gruppe', $gruppe['bestellen_fuer'], 1 );
http( SEITE, [ 'fest_2' => 1 ] + $gruppe );
gleich( 'Gruppe bestellt', bestellt( 1 ), 1 );
$ohne = array_diff_key( [ 'fest_2' => 4 ] + formular( http( SEITE ), 'bestellen_fuer' ), [ 'bestellen_fuer' => 1 ] );
pruefe( 'ohne Ziel abgelehnt', str_contains( http( SEITE, $ohne ), 'NICHT gespeichert' ) );

anmelden( 0 );
$gruppe = formular( http( SEITE ), 'bestellen_fuer' );
$db->query( "UPDATE sessions SET dienst = 4, dienstkontrollblatt_id = (SELECT MAX(id) FROM dienstkontrollblatt WHERE dienst = 4) ORDER BY id DESC LIMIT 1" );
pruefe( 'Gruppenformular mit Dienst 4 abgelehnt', str_contains( http( SEITE, [ 'fest_2' => 4 ] + $gruppe ), 'NICHT gespeichert' ) );
gleich( 'Gruppe unveraendert', bestellt( 1 ), 1 );
gleich( 'Basar unveraendert', bestellt( 99 ), 2 );

aufraeumen();

echo "-- Telefon ersatzweise aus frueheren Eintraegen\n";
function telefon() {
  return wert( 'SELECT telefon FROM dienstkontrollblatt WHERE id = ' . sitzung( 'dienstkontrollblatt_id' ) );
}
$db->query( 'DELETE FROM dienstkontrollblatt WHERE gruppen_id = 1' );
$db->query( "UPDATE gruppenmitglieder SET telefon = '555' WHERE id = $mitglied" );
$db->query( "INSERT INTO dienstkontrollblatt (gruppen_id, gruppenmitglied_id, dienst, datum, name, telefon, notiz) VALUES
  (1, $mitglied, 1, CURDATE() - INTERVAL 9 DAY, 'Vorname1 Nachname1', '100', ''), (1, $mitglied, 1, CURDATE() - INTERVAL 8 DAY, 'Vorname1 Nachname1', '', '')
, (1, 0, 1, CURDATE() - INTERVAL 7 DAY, 'Kim', '200', ''), (1, 0, 1, CURDATE() - INTERVAL 6 DAY, 'Kim', '201', ''), (1, 0, 1, CURDATE() - INTERVAL 5 DAY, 'kim', '', '')" );
$kim = wert( "SELECT MAX(id) FROM dienstkontrollblatt WHERE name = 'Kim'" );
anmelden( 3, [ 'person' => "t$kim" ] );
text( 'freier Name: juengste vorhandene Nummer', telefon(), '201' );
anmelden( 3, [ 'person' => "m$mitglied" ] );
text( 'Mitglied: Liste geht vor', telefon(), '555' );
$db->query( "UPDATE gruppenmitglieder SET telefon = '' WHERE id = $mitglied" );
$db->query( 'DELETE FROM dienstkontrollblatt WHERE id = ' . sitzung( 'dienstkontrollblatt_id' ) );
anmelden( 3, [ 'person' => "m$mitglied" ] );
text( 'Mitglied ohne Nummer in der Liste', telefon(), '100' );
$db->query( 'DELETE FROM dienstkontrollblatt WHERE gruppen_id = 1 AND datum < CURDATE()' );


echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
