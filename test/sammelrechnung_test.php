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

// sammelrechnung_test.php --- Abrechnungen zusammenfassen, aus dem Rechnungsabgleich und aus der Bestelluebersicht
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten), stellt sie am Ende wieder her.

require __DIR__ . '/hilfen.php';

const FENSTER = URL . '?window=rechnungsabgleich&window_id=rechnungsabgleich&abrechnung_id=1';
$db->query( "SET sql_mode=''" );
$alt = $db->query( 'SELECT * FROM gesamtbestellungen WHERE id = 1' )->fetch_assoc();

function aufraeumen() {
  global $db, $alt;
  foreach( [ 'gesamtbestellungen WHERE id >= 900', 'bestellvorschlaege WHERE gesamtbestellung_id >= 900', 'pfandverpackungen WHERE id >= 900'
           , 'lieferantenpfand WHERE verpackung_id >= 900', 'lieferanten WHERE id >= 900' ] as $was )
    $db->query( "DELETE FROM $was" );
  $db->prepare( 'UPDATE gesamtbestellungen SET ' . implode( '=?,', array_keys( $alt ) ) . '=? WHERE id = 1' )->execute( array_values( $alt ) );
}
register_shutdown_function( 'aufraeumen' );

// Bestellungen 901 bis 905: abgerechnet, verteilt, archiviert, lange her, anderer Lieferant
function anlegen() {
  global $db, $alt;
  aufraeumen();
  $db->query( "INSERT INTO lieferanten (id, name) VALUES (900, 'Anderer')" );
  foreach( [ [ 901, 40, 7, 1 ], [ 902, 30, 14, 1 ], [ 903, 50, 7, 1 ], [ 904, 30, 100, 1 ], [ 905, 30, 7, 900 ] ] as [ $id, $status, $tage, $lieferant ] ) {
    $db->query( "INSERT INTO gesamtbestellungen (id, abrechnung_id, name, lieferanten_id, rechnungsstatus, lieferung, rechnungsnummer, extra_soll, extra_text, abrechnung_dienstkontrollblatt_id)
                 VALUES ($id, $id, 'Bestellung $id', $lieferant, $status, '{$alt['lieferung']}' - INTERVAL $tage DAY, 'RE $id', 1.5, 'extra $id', (SELECT MAX(id) FROM dienstkontrollblatt))" );
    $db->query( "INSERT INTO bestellvorschlaege (produkt_id, gesamtbestellung_id, produktpreise_id, liefermenge) SELECT 1, $id, MIN(id), 4 FROM produktpreise WHERE produkt_id = 1" );
  }
  $db->query( "INSERT INTO pfandverpackungen (id, lieferanten_id, name, wert, mwst) VALUES (900, 1, 'Kiste', 3, 19)" );
  $db->query( 'INSERT INTO lieferantenpfand (verpackung_id, bestell_id, anzahl_voll, anzahl_leer) VALUES (900, 1, 2, 1), (900, 901, 3, 4)' );
}
function andere() {
  preg_match( '/abgleich_optionen = (\{.*\});/', http( FENSTER ), $m );
  return json_decode( $m[1], true );
}
function zusammenfassen( $andere_id, $oeffnen ) {
  return http( FENSTER, [ 'action' => 'zusammenfassen', 'message' => $andere_id, 'wieder_oeffnen' => $oeffnen, 'rechnungsnummer' => 'R&1' ] + formular( http( FENSTER ), 'wieder_oeffnen' ) );
}
function stand() {
  return wert( 'SELECT GROUP_CONCAT( id, ":", abrechnung_id, ":", rechnungsstatus, ":", CAST( extra_soll AS DOUBLE ) ORDER BY id SEPARATOR " " )
                FROM gesamtbestellungen WHERE id = 1 OR id >= 900' );
}
function text_gleich( $was, $ist, $soll ) {
  pruefe( "$was: $ist" . ( $ist === $soll ? '' : " statt $soll" ), $ist === $soll );
}
$anfang = '1:1:30:0 901:901:40:1.5 902:902:30:1.5 903:903:50:1.5 904:904:30:1.5 905:905:30:1.5';

echo "-- Welche Lieferungen in Frage kommen\n";
anlegen();
text_gleich( 'Ausgangslage', stand(), $anfang );
$o = andere();
text_gleich( 'verteilte und abgerechnete aus der Nähe', implode( ' ', array_map( fn( $a ) => $a['abrechnung_id'] . ( $a['abgerechnet'] ? 'a' : '' )
  . '/' . $a['rechnungsnummer'] . '/' . $a['produkte'][0]['menge'], $o['andere'] ) ), '902/RE 902/2 901a/RE 901/2' );

echo "-- Nicht erlaubt\n";
zusammenfassen( 901, 0 );
text_gleich( 'abgerechnete nur ausdrücklich', stand(), $anfang );
zusammenfassen( 903, 1 );
text_gleich( 'archivierte nie', stand(), $anfang );
zusammenfassen( 905, 0 );
text_gleich( 'anderer Lieferant', stand(), $anfang );
zusammenfassen( 1, 0 );
text_gleich( 'mit sich selbst', stand(), $anfang );

echo "-- Zusammenfassen\n";
$html = zusammenfassen( 901, 1 );
text_gleich( 'abgerechnete geöffnet und zusammengefasst', stand(), '1:1:30:1.5 901:1:30:0 902:902:30:1.5 903:903:50:1.5 904:904:30:1.5 905:905:30:1.5' );
text_gleich( 'Pfand addiert', wert( 'SELECT GROUP_CONCAT( bestell_id, ":", anzahl_voll, ":", anzahl_leer ) FROM lieferantenpfand WHERE verpackung_id = 900' ), '1:5:5' );
pruefe( 'Vergleich mit beiden', str_contains( $html, 'Zusammengefasst' ) && count( (array) andere()['bestellungen'] ) === 2 );
function nummern() {
  return wert( 'SELECT GROUP_CONCAT( rechnungsnummer ORDER BY id SEPARATOR "|" ) FROM gesamtbestellungen WHERE id IN (1,901,902)' );
}
text_gleich( 'Rechnungsnummer bei beiden, sonst nirgends', nummern(), 'R&amp;1|R&amp;1|RE 902' );
http( FENSTER, [ 'action' => 'rechnungsnummer', 'rechnungsnummer' => 'R2' ] + formular( http( FENSTER ), 'rechnungsnummer' ) );
text_gleich( 'Rechnungsnummer einzeln eintragen', nummern(), 'R2|R2|RE 902' );
$uebersicht = URL . '?window=bestellungen&window_id=main';
http( $uebersicht, [ 'action' => 'combine', 'message' => '1,902' ] + formular( http( $uebersicht ), 'message' ) );
text_gleich( 'Kombinieren in der Übersicht', stand(), '1:1:30:3 901:1:30:0 902:1:30:0 903:903:50:1.5 904:904:30:1.5 905:905:30:1.5' );

echo "-- Diese Abrechnung ist selbst schon abgeschlossen\n";
anlegen();
$db->query( 'UPDATE gesamtbestellungen SET rechnungsstatus = 40 WHERE id = 1' );
$o = andere();
pruefe( 'kein Knopf, aber Hinweis', $o['zusammen_form_id'] === 0 && $o['abgeschlossen'] === true && count( $o['andere'] ) === 2 );

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
