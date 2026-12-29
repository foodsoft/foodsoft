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

// pfand_preise_test.php --- Pfandverpackungen: Preissperre nach der Abrechnung, neuer Preis zum selben Artikel, Loeschen
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten).

require __DIR__ . '/hilfen.php';

const STAMM = URL . '?window=editVerpackung&window_id=edit_verpackung';
const LIEFERANT = URL . '?window=pfandverpackungen&window_id=pfandzettel&lieferanten_id=1';

function text( $was, $ist, $soll ) {
  pruefe( $was . ( (string) $ist === (string) $soll ? '' : ": $ist statt $soll" ), (string) $ist === (string) $soll );
}
function spalte( $spalte, $id ) {
  return wert( "SELECT $spalte FROM pfandverpackungen WHERE id = $id" );
}
function speichern( $id, $werte ) {
  $url = STAMM . "&verpackung_id=$id";
  return http( $url, $werte + formular( http( $url ), 'name' ) );
}
function aufraeumen() {
  global $db;
  $db->query( 'DELETE FROM lieferantenpfand' );
  $db->query( 'DELETE FROM pfandverpackungen' );
  $db->query( 'DELETE FROM gesamtbestellungen WHERE id = 901' );
}

aufraeumen();
$db->query( "INSERT INTO gesamtbestellungen (id, name, lieferanten_id, abrechnung_id, rechnungsstatus, bestellstart, bestellende, lieferung)
             VALUES (901, 'Pfandtest', 1, 901, 40, '2026-01-09', '2026-01-09', '2026-01-09')" );
$db->query( "INSERT INTO pfandverpackungen (id, lieferanten_id, artikelnummer, name, wert, mwst, sort_id) VALUES
  (1, 1, '999900', 'Rolli', 60, 19, 1), (2, 1, '', 'nur in offener Bestellung', 1, 19, 2), (3, 1, '', 'nie benutzt', 1, 19, 3)" );
$db->query( 'INSERT INTO lieferantenpfand (verpackung_id, bestell_id, anzahl_voll, anzahl_leer) VALUES (1, 901, 5, 1), (2, 1, 1, 0)' );

echo "-- Preissperre\n";
$html = http( STAMM . '&verpackung_id=1' );
pruefe( 'abgerechnet: kein Eingabefeld fuer Wert und MwSt', ! preg_match( "/name='(wert|mwst)'/", $html ) && str_contains( $html, 'gesperrt' ) );
$html = speichern( 1, [ 'wert' => 120, 'name' => 'Rolli neu', 'aktiv' => 1 ] );
text( 'anderer Wert abgelehnt', spalte( 'wert', 1 ), '60.0000' );
text( 'dann auch der Name nicht geaendert', spalte( 'name', 1 ), 'Rolli' );
pruefe( 'mit Begruendung', str_contains( $html, 'Bitte einen neuen Preis anlegen' ) );
speichern( 1, [ 'name' => 'Rollwagen', 'aktiv' => 1 ] );
text( 'Name allein bleibt aenderbar', spalte( 'CONCAT( name, " ", wert, " ", mwst )', 1 ), 'Rollwagen 60.0000 19.00' );
speichern( 2, [ 'wert' => 1.5, 'aktiv' => 1 ] );
text( 'nur in offener Bestellung: Wert aenderbar', spalte( 'wert', 2 ), '1.5000' );

echo "-- Neuer Preis\n";
$url = STAMM . '&vorgaenger_id=1';
$form = formular( http( $url ), 'wert' );
http( $url, [ 'aktiv' => 1 ] + $form );
text( 'gleicher Preis abgelehnt', wert( 'SELECT COUNT(*) FROM pfandverpackungen' ), 3 );
$form = formular( http( $url ), 'wert' );
http( $url, [ 'wert' => 120, 'aktiv' => 1, 'alt_deaktivieren' => 1 ] + $form );
$neu = wert( 'SELECT MAX(id) FROM pfandverpackungen' );
text( 'neuer Eintrag zum selben Artikel', spalte( 'CONCAT_WS( "|", artikelnummer, name, wert, mwst, aktiv )', $neu ), '999900|Rollwagen|120.0000|19.00|1' );
text( 'alter Preis unveraendert, aber deaktiviert', spalte( 'CONCAT_WS( "|", wert, aktiv )', 1 ), '60.0000|0' );
$form = formular( http( STAMM . "&vorgaenger_id=$neu" ), 'wert' );
unset( $form['alt_deaktivieren'] );
http( STAMM . "&vorgaenger_id=$neu", [ 'wert' => 130, 'aktiv' => 1 ] + $form );
text( 'zweiter bleibt ohne Haken aktiv', spalte( 'aktiv', $neu ), 1 );

echo "-- Bestand je Artikel\n";
$db->query( "INSERT INTO lieferantenpfand (verpackung_id, bestell_id, anzahl_voll, anzahl_leer) VALUES ($neu, 1, 0, 3)" );
preg_match_all( "/<tr[^>]*pfand_artikel[^>]*data-nummer='999900'.*?Artikelsummen(.*?)<\/tr>/s", http( LIEFERANT ), $m, PREG_SET_ORDER );
text( 'eine Summenzeile', count( $m ), 1 );
preg_match_all( '/<span[^>]*>(-?[\d.]+)</', $m[0][1] ?? '', $zahlen );
text( '5 zu 60 geliefert, 1 zu 60 und 3 zu 120 gutgeschrieben', implode( ' ', $zahlen[1] ), '5 300.00 357.00 4 -420.00 -499.80 1 -120.00 -142.80' );

echo "-- Nummer aendern verbindet und trennt\n";
function summenzeilen() {
  return preg_match_all( '/<tr[^>]*pfand_artikel/', http( LIEFERANT ) );
}
$db->query( "DELETE FROM pfandverpackungen WHERE wert = 130" );
speichern( $neu, [ 'artikelnummer' => '555555', 'aktiv' => 1 ] );
text( 'andere Nummer: getrennt', summenzeilen(), 0 );
speichern( $neu, [ 'artikelnummer' => '', 'aktiv' => 1 ] );
text( 'ohne Nummer: keine Summe', summenzeilen(), 0 );
speichern( 1, [ 'artikelnummer' => 'Rolli', 'aktiv' => 1 ] );
speichern( $neu, [ 'artikelnummer' => 'Rolli', 'aktiv' => 1 ] );
text( 'gleiche Kennung: zusammen', summenzeilen(), 1 );

echo "-- Loeschen\n";
function loeschen( $id ) {
  $html = http( STAMM . "&verpackung_id=$id" );
  preg_match( "/name='itan' value='([^']+)'/", $html, $m );
  http( STAMM . "&verpackung_id=$id", [ 'action' => 'delete', 'itan' => $m[1] ] );
  return str_contains( $html, 'Löschen' );
}
pruefe( 'gebucht: nicht angeboten', ! loeschen( 2 ) );
text( 'und auch direkt abgelehnt', wert( 'SELECT COUNT(*) FROM pfandverpackungen WHERE id = 2' ), 1 );
pruefe( 'nie benutzt: angeboten', loeschen( 3 ) );
text( 'und geloescht', wert( 'SELECT COUNT(*) FROM pfandverpackungen WHERE id = 3' ), 0 );
$db->query( 'DELETE FROM lieferantenpfand WHERE verpackung_id = 1' );
pruefe( 'Buchung entfernt: auch loeschbar, wenn es weitere Preise gibt', loeschen( 1 ) );
$db->query( "INSERT INTO pfandverpackungen (id, lieferanten_id, artikelnummer, name, wert, mwst, sort_id) VALUES
  (904, 1, '', 'O&#039;Kiste &quot;x&quot;', 1, 19, 4), (905, 2, '', 'fremder Lieferant', 1, 19, 1)" );
function liste_loeschen( $id ) {
  $html = http( LIEFERANT );
  preg_match( "/name='itan' value='([^']+)'/", $html, $m );
  http( LIEFERANT, [ 'action' => 'delete', 'delete_id' => $id, 'itan' => $m[1] ] );
  return str_contains( $html, "name='delete_id' value='$id'" );
}
pruefe( 'Liste, gebucht: nicht angeboten', ! liste_loeschen( 2 ) );
text( 'und abgelehnt', wert( 'SELECT COUNT(*) FROM pfandverpackungen WHERE id = 2' ), 1 );
pruefe( 'Liste, Sonderzeichen in der Rueckfrage entfernt', str_contains( http( LIEFERANT ), 'Verpackung OKiste x wirklich' ) );
pruefe( 'Liste, nie benutzt: angeboten', liste_loeschen( 904 ) );
text( 'und geloescht', wert( 'SELECT COUNT(*) FROM pfandverpackungen WHERE id = 904' ), 0 );
liste_loeschen( 905 );
text( 'anderer Lieferant: abgelehnt', wert( 'SELECT COUNT(*) FROM pfandverpackungen WHERE id = 905' ), 1 );
pruefe( 'im Pfandzettel nicht angeboten', ! str_contains( http( URL . '?window=pfandverpackungen&window_id=pfandzettel&abrechnung_id=901' ), 'delete_id' ) );
text( 'der andere Preis bleibt', wert( 'SELECT GROUP_CONCAT( id ) FROM pfandverpackungen WHERE artikelnummer = "Rolli"' ), $neu );

aufraeumen();
echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
