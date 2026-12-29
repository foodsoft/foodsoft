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


// pfand_dubletten_test.php --- prueft das Zusammenfuehren doppelter Pfandverpackungen, Ausblenden und Reihenfolge im Pfandzettel
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten).

require __DIR__ . '/hilfen.php';

const FENSTER = URL . '?window=pfand_dubletten&window_id=pfand_dubletten&lieferanten_id=1';
const ZETTEL = URL . '?window=pfandverpackungen&window_id=pfandzettel&lieferanten_id=1&abrechnung_id=1';

function mengen() {
  return wert( 'SELECT GROUP_CONCAT( verpackung_id, ":", bestell_id, ":", anzahl_voll, "/", anzahl_leer ORDER BY verpackung_id, bestell_id SEPARATOR " " ) FROM lieferantenpfand' );
}
function gleicher_text( $was, $ist, $soll ) {
  pruefe( $was . ( $ist === $soll ? '' : ": $ist statt $soll" ), $ist === $soll );
}
function aufraeumen() {
  global $db;
  $db->query( 'DELETE FROM lieferantenpfand' );
  $db->query( 'DELETE FROM pfandverpackungen' );
  $db->query( 'DELETE FROM gesamtbestellungen WHERE id IN (901, 902)' );
}

aufraeumen();
// 901 ist aelter und abgerechnet, 902 noch aelter; 1 ist die offene Bestellung aus den Testdaten
foreach( [ 901 => [ 40, '2026-01-09' ], 902 => [ 40, '2026-01-02' ] ] as $id => [ $status, $datum ] )
  $db->query( "INSERT INTO gesamtbestellungen (id, name, lieferanten_id, abrechnung_id, rechnungsstatus, bestellstart, bestellende, lieferung)
               VALUES ($id, 'Pfandtest', 1, $id, $status, '$datum', '$datum', '$datum')" );
$db->query( 'UPDATE gesamtbestellungen SET abrechnung_id = 1 WHERE id = 1' );
$db->query( "INSERT INTO pfandverpackungen (id, lieferanten_id, artikelnummer, name, wert, mwst, sort_id) VALUES
  (1, 1, '998408', 'alt', 2.4, 19, 1), (2, 1, '998408', 'neu', 2.4, 19, 2), (3, 1, '', 'andere Kiste', 2.4, 19, 3), (4, 1, '998408', 'teurer', 3, 19, 4)" );
$db->query( 'INSERT INTO lieferantenpfand (verpackung_id, bestell_id, anzahl_voll, anzahl_leer) VALUES
  (1, 901, 2, 1), (1, 902, 5, 0), (2, 901, 3, 4), (2, 1, 1, 0), (3, 901, 7, 7), (4, 901, 1, 1)' );
$vorher = mengen();

echo "-- Vorschlag\n";
$html = http( FENSTER );
$auswahl = [];
preg_match_all( "/<input type='(radio|checkbox)' name='([^']*)' value='(\d+)'[^>]*checked/", $html, $treffer, PREG_SET_ORDER );
foreach( $treffer as $t )
  $auswahl[] = "$t[2]=$t[3]";
gleicher_text( 'zuletzt benutzter Eintrag soll bleiben, obwohl der andere gleich oft vorkommt', implode( ' ', $auswahl ), 'alt_2_4000_19_00[]=1 ziel_2_4000_19_00=2' );
pruefe( 'anderer Wert wird nicht angeboten', ! str_contains( $html, 'teurer' ) );

echo "-- Ungueltige Auswahl aendert nichts\n";
function absenden( $ziel, $alt ) {
  $form = formular( http( FENSTER ), 'wert_mwst' );
  $k = $form['wert_mwst'];
  unset( $form["alt_{$k}[]"] );
  return http( FENSTER, [ "ziel_$k" => $ziel, "alt_$k" => $alt ] + $form );
}
absenden( 2, [ 1, 4 ] );
gleicher_text( 'anderer Wert abgelehnt, auch der passende bleibt', mengen(), $vorher );
absenden( 2, [ 2 ] );
gleicher_text( 'nur sich selbst abgelehnt', mengen(), $vorher );
gleicher_text( 'alle noch aktiv', wert( 'SELECT SUM(aktiv) FROM pfandverpackungen' ), '4' );

echo "-- Zusammenfuehren\n";
$html = absenden( 2, [ 1 ] );
gleicher_text( 'gemeinsame Bestellung addiert, uebrige umgehaengt', mengen(), '2:1:1/0 2:901:5/5 2:902:5/0 3:901:7/7 4:901:1/1' );
gleicher_text( 'nur der alte Eintrag ist deaktiviert', wert( 'SELECT GROUP_CONCAT(id) FROM pfandverpackungen WHERE NOT aktiv' ), '1' );
pruefe( 'Kontostaende unveraendert gemeldet', str_contains( $html, 'sind unverändert' ) );
pruefe( 'alte Buchungen im Logbuch', wert( "SELECT COUNT(*) FROM logbook WHERE notiz LIKE '%901:2/1 902:5/0%'" ) > 0 );

echo "-- Pfandzettel\n";
$html = http( ZETTEL );
pruefe( 'deaktivierter Eintrag ist ausgeblendet', (bool) preg_match( "/<tr[^>]*pfand_verborgen[^>]*data-id='1'/", $html ) );
gleicher_text( 'sonst keiner', (string) preg_match_all( '/<tr[^>]*pfand_verborgen/', $html ), '1' );
$form = formular( $html, 'anzahl_voll_2' );
$form['anzahl_voll_1'] = 2;
http( ZETTEL, $form );
$html = http( ZETTEL );
gleicher_text( 'mit Mengen ist er wieder zu sehen', (string) preg_match_all( '/<tr[^>]*pfand_verborgen/', $html ), '0' );

echo "-- Von Hand aktivieren und deaktivieren\n";
$stamm = URL . '?window=editVerpackung&window_id=edit_verpackung&verpackung_id=1';
$form = formular( http( $stamm ), 'wert' );
http( $stamm, [ 'aktiv' => 1 ] + $form );
gleicher_text( 'aktiviert', wert( 'SELECT aktiv FROM pfandverpackungen WHERE id = 1' ), '1' );
$form = formular( http( $stamm ), 'wert' );
unset( $form['aktiv'] );
http( $stamm, $form );
gleicher_text( 'deaktiviert', wert( 'SELECT aktiv FROM pfandverpackungen WHERE id = 1' ), '0' );

echo "-- Sortierung, Reihenfolge und Artikelnummer\n";
function reihenfolge() {
  return wert( 'SELECT GROUP_CONCAT( id ORDER BY sort_id ) FROM pfandverpackungen' );
}
function zeilen( $html ) {
  preg_match_all( "/<tr[^>]*pfand_zeile[^>]*data-id='(\\d+)' data-pos='(\\d*)'/", $html, $m, PREG_SET_ORDER );
  return implode( ' ', array_map( fn( $z ) => "$z[1]:$z[2]", $m ) );
}
$lieferant = URL . '?window=pfandverpackungen&window_id=pfandzettel&lieferanten_id=1';
gleicher_text( 'nach Artikelnummer, ohne Nummer zuletzt', zeilen( http( $lieferant ) ), '1:1 2:2 4:4 3:3' );
http( $lieferant, [ 'reihenfolge' => '4,2' ] + formular( http( $lieferant ), 'reihenfolge' ) );
gleicher_text( 'genannte zuerst, übrige wie bisher', reihenfolge(), '4,2,1,3' );
http( $lieferant, [ 'reihenfolge' => '3,999' ] + formular( http( $lieferant ), 'reihenfolge' ) );
gleicher_text( 'fremde Verpackung abgelehnt', reihenfolge(), '4,2,1,3' );
$vorher = mengen();
http( ZETTEL, [ 'reihenfolge' => '3,4,2,1' ] + formular( http( ZETTEL ), 'anzahl_voll_2' ) );
gleicher_text( 'im Pfandzettel mitgespeichert', reihenfolge(), '3,4,2,1' );
gleicher_text( 'Mengen dabei unverändert', mengen(), $vorher );
http( ZETTEL, formular( http( ZETTEL ), 'anzahl_voll_2' ) );
gleicher_text( 'ohne Verschieben bleibt die Reihenfolge', reihenfolge(), '3,4,2,1' );
http( ZETTEL, [ 'nummer_3' => '998300', 'nummer_4' => '111111' ] + formular( http( ZETTEL ), 'anzahl_voll_2' ) );
gleicher_text( 'nur fehlende Nummer wird ergänzt', wert( 'SELECT GROUP_CONCAT( artikelnummer ORDER BY id ) FROM pfandverpackungen' ), '998408,998408,998300,998408' );

echo "-- Abgerechnete Bestellung\n";
$alt = str_replace( 'abrechnung_id=1', 'abrechnung_id=901', ZETTEL );
$html = http( $alt );
pruefe( 'zeigt Mengen, aber keine Eingabefelder', str_contains( $html, 'pfand_zeile' ) && ! str_contains( $html, 'anzahl_voll_' )
                                                  && ! str_contains( $html, "name='reihenfolge'" ) );
// Formular war noch offen, waehrend abgerechnet wurde:
$form = [ 'anzahl_voll_2' => 50, 'name_2' => 'umbenannt', 'reihenfolge' => '1,2,3,4' ] + formular( http( ZETTEL ), 'anzahl_voll_2' );
$vorher = mengen();
pruefe( 'Speichern wird abgelehnt', str_contains( http( $alt, $form ), 'Pfandzuordnung nicht mehr möglich' ) );
gleicher_text( 'Mengen unverändert', mengen(), $vorher );
gleicher_text( 'nichts umbenannt', wert( 'SELECT name FROM pfandverpackungen WHERE id = 2' ), 'neu' );
gleicher_text( 'Reihenfolge unverändert', reihenfolge(), '3,4,2,1' );

aufraeumen();
echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
