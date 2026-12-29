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


// verteilliste_test.php --- prueft das Speichern der Verteilliste ueber HTTP, wie im Browser
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten).

require __DIR__ . '/hilfen.php';

const LISTE = URL . '?window=produktverteilung&window_id=produktverteilung&bestell_id=1';

// Mengen in V-Einheiten, art 30 = Zuteilung, 31 = Basar
function menge( $produkt, $gruppe, $art ) {
  return (float) wert( "SELECT SUM(menge) FROM bestellzuordnung WHERE produkt_id=$produkt AND gruppenbestellung_id=$gruppe AND art=$art" );
}

function basarkauf( $produkt, $gruppe, $menge ) {
  global $db;
  $db->query( "INSERT INTO bestellzuordnung (produkt_id, gruppenbestellung_id, menge, art) VALUES ($produkt, $gruppe, $menge, 31)" );
}

// Ausgangslage: Moehren (Produkt 1, 1 V-Einheit = 500 g) Gruppen 1-3: 1000, 2000, 1500 g
$db->query( 'DELETE FROM bestellzuordnung WHERE art = 31' );
$db->query( 'UPDATE bestellzuordnung SET menge = gruppenbestellung_id * 1.5 WHERE art = 30 AND produkt_id = 1' );
$db->query( 'UPDATE bestellvorschlaege SET liefermenge = 10 WHERE produkt_id = 1' );

echo "-- Basarkauf waehrend die Liste offen ist\n";
$form = formular( http( LISTE ), 'menge_1_1_1' );
basarkauf( 1, 1, 1 );
$form['menge_1_1_2'] = 1400;
$antwort = http( LISTE, $form );
gleich( 'Basarkauf Gruppe 1 bleibt', menge( 1, 1, 31 ), 1 );
gleich( 'Zuteilung Gruppe 1 unveraendert', menge( 1, 1, 30 ), 1.5 );
gleich( 'geaenderte Zuteilung Gruppe 2', menge( 1, 2, 30 ), 2.8 );

echo "-- Unveraendertes Speichern aendert nichts, auch nicht durch Rundung\n";
$vorher = wert( 'SELECT GROUP_CONCAT(id, ":", menge ORDER BY id) FROM bestellzuordnung' );
http( LISTE, formular( http( LISTE ), 'menge_1_1_1' ) );
pruefe( 'alle Zuordnungen unveraendert', $vorher === wert( 'SELECT GROUP_CONCAT(id, ":", menge ORDER BY id) FROM bestellzuordnung' ) );

echo "-- Basarmenge korrigieren, waehrend ein weiterer Kauf dazukommt\n";
$form = formular( http( LISTE ), 'menge_1_1_1' );
basarkauf( 1, 1, 2 );
$form['basarmenge_1_1_1'] = 0;  // angezeigt waren 500 g
http( LISTE, $form );
gleich( 'nur die Korrektur ist gebucht', menge( 1, 1, 31 ), 2 );

echo "-- Zwei Personen aendern dieselbe Zuteilung\n";
$erste = formular( http( LISTE ), 'menge_1_1_1' );
$zweite = formular( http( LISTE ), 'menge_1_1_1' );
$erste['menge_1_1_3'] = 1000;
$zweite['menge_1_1_3'] = 1250;
$zweite['menge_1_1_1'] = 800;
http( LISTE, $erste );
$antwort = http( LISTE, $zweite );
gleich( 'erste Aenderung bleibt', menge( 1, 3, 30 ), 2 );
gleich( 'andere Aenderung der zweiten Person ist gespeichert', menge( 1, 1, 30 ), 1.6 );
pruefe( 'Hinweis erscheint', str_contains( $antwort, 'inzwischen' ) );

echo "-- Liefermenge und Muell\n";
$form = formular( http( LISTE ), 'menge_1_1_1' );
$form['liefermenge_1_1'] = 6000;
$form['menge_1_1_13'] = -250;
http( LISTE, $form );
gleich( 'Liefermenge', wert( 'SELECT liefermenge FROM bestellvorschlaege WHERE produkt_id = 1' ), 12 );
gleich( 'Muell', menge( 1, 13, 30 ), -0.5 );

echo "-- Gruppe ohne Bestellung eintragen\n";
$db->query( 'DELETE FROM gruppenbestellungen WHERE bestellgruppen_id = 5' );
$html = http( LISTE );
pruefe( 'Produktlink nennt die Bestellung', (bool) preg_match( '/window=produktpreise[^"\']*bestell_id=1/', $html ) );
pruefe( 'Gruppe 5 steht zur Auswahl', str_contains( $html, '[5,"5 Gruppe 5"]' ) );
pruefe( 'Basar und Bad Bank nicht', ! str_contains( $html, '[99,' ) && ! str_contains( $html, '[13,' ) );
$form = formular( $html, 'menge_1_1_1' );
$form['neue_gruppen_1_1'] = '5';
$form['menge_1_1_5'] = 250;
http( LISTE, $form );
$gb = wert( 'SELECT id FROM gruppenbestellungen WHERE bestellgruppen_id = 5' );
gleich( 'Gruppe 5 hat 250 g', menge( 1, (int) $gb, 30 ), 0.5 );
$form = [ 'neue_gruppen_1_1' => '5', 'menge_1_1_5' => 750 ] + formular( http( LISTE ), 'menge_1_1_1' );
$ausgang = json_decode( $form['ausgangswerte_1_1'], true );
unset( $ausgang['menge_1_1_5'], $ausgang['basarmenge_1_1_5'] );  // als waere die Liste aelter
$form['ausgangswerte_1_1'] = json_encode( $ausgang );
$antwort = http( LISTE, $form );
gleich( 'inzwischen eingetragen: nicht überschrieben', menge( 1, (int) $gb, 30 ), 0.5 );
pruefe( 'mit Hinweis', str_contains( $antwort, 'inzwischen' ) );
http( LISTE, [ 'neue_gruppen_1_1' => '99', 'menge_1_1_99' => 500 ] + formular( http( LISTE ), 'menge_1_1_1' ) );
gleich( 'Basar abgelehnt', menge( 1, 99, 30 ), 0 );
$db->query( "DELETE FROM bestellzuordnung WHERE gruppenbestellung_id = $gb" );
$db->query( "DELETE FROM gruppenbestellungen WHERE id = $gb" );

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
