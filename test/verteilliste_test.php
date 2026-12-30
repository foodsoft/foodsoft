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

echo "-- Muell; die Liefermenge laesst sich hier nicht aendern\n";
$form = formular( http( LISTE ), 'menge_1_1_1' );
$form['liefermenge_1_1'] = 6000;
$form['menge_1_1_13'] = -250;
http( LISTE, $form );
gleich( 'Liefermenge unveraendert', wert( 'SELECT liefermenge FROM bestellvorschlaege WHERE produkt_id = 1' ), 10 );
gleich( 'Muell', menge( 1, 13, 30 ), -0.5 );

echo "-- Krumme Muellmenge aendern: kein Konflikt mit sich selbst\n";
$form = formular( http( LISTE ), 'menge_1_1_1' );
$form['menge_1_1_13'] = -265.3;
pruefe( 'ohne Hinweis', ! str_contains( http( LISTE, $form ), 'inzwischen' ) );
gleich( 'Muell gespeichert', menge( 1, 13, 30 ), -0.5306 );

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

echo "-- Ein Produkt einzeln speichern (js/verteilliste.js)\n";
// wie im Browser: nur geaenderte Felder des Produkts
function einzeln( $html, $produkt, $aenderungen ) {
  preg_match( '/verteilliste\.start\( (\{.*?\}) \);/', $html, $m );
  $form = formular( $html, 'menge_1_1_1' );
  return http( dirname( URL ) . '/' . json_decode( $m[1], true )['url'], $aenderungen + [
    'action' => 'produkt_speichern', 'nur_produkt_id' => $produkt, 'verteilstand' => 1, 'itan' => $form['itan']
  , "ausgangswerte_1_$produkt" => $form["ausgangswerte_1_$produkt"]
  ] );
}
$html = http( LISTE );
$antwort = json_decode( einzeln( $html, 1, [ 'menge_1_1_2' => 1970, 'menge_1_2_2' => 3 ] ), true );
pruefe( 'Antwort ist JSON mit neuer iTAN', ! empty( $antwort['success'] ) && ! empty( $antwort['next_itan'] ) );
gleich( 'Menge gespeichert', menge( 1, 2, 30 ), 3.94 );
gleich( 'Antwort nennt den neuen Wert', $antwort['werte']['menge_1_1_2'], 1970 );
gleich( 'anderes Produkt unberuehrt', menge( 2, 2, 30 ), 1 );
$antwort = json_decode( einzeln( $html, 1, [ 'menge_1_1_2' => 1000 ] ), true );
pruefe( 'verbrauchte iTAN speichert nichts', $antwort === null && menge( 1, 2, 30 ) == 3.94 );
$html = http( LISTE );
$db->query( 'UPDATE bestellzuordnung SET menge = 4 WHERE art = 30 AND produkt_id = 1 AND gruppenbestellung_id = 2' );
$antwort = json_decode( einzeln( $html, 1, [ 'menge_1_1_2' => 1000 ] ), true );
pruefe( 'Konflikt gemeldet', count( $antwort['konflikte'] ) == 1 );
gleich( 'Konflikt nennt den aktuellen Wert', $antwort['werte']['menge_1_1_2'], 2000 );
gleich( 'Konflikt ueberschreibt nichts', menge( 1, 2, 30 ), 4 );

echo "-- Stand je Produkt\n";
function stand( $produkt ) {
  return wert( "SELECT CONCAT( verteilstand, '|', verteilstand_notiz ) FROM bestellvorschlaege WHERE gesamtbestellung_id = 1 AND produkt_id = $produkt" );
}
pruefe( 'nach dem Konflikt wieder offen', stand( 1 ) === '0|' );
$antwort = json_decode( einzeln( http( LISTE ), 1, [ 'verteilstand' => 2, 'verteilstand_notiz' => 'Gruppe 2: "3390" oder 3990 & mehr?', 'menge_1_1_2' => 1990 ] ), true );
pruefe( 'Notiz in der Antwort lesbar', $antwort['staende'][1]['notiz'] === 'Gruppe 2: "3390" oder 3990 & mehr?' && $antwort['staende'][1]['stand'] === 2 );
pruefe( 'mit Namen und Zeit', $antwort['staende'][1]['wer'] === 'Test' && $antwort['staende'][1]['zeit'] );
gleich( 'Mengen sind trotzdem gespeichert', menge( 1, 2, 30 ), 3.98 );
pruefe( 'Seite kennt den Stand', str_contains( http( LISTE ), '"staende":{"1":{"stand":2' ) );
$abrechnung = URL . '?window=abrechnung&window_id=abrechnung&abrechnung_id=1';
pruefe( 'Hinweis in der Abrechnung', str_contains( http( $abrechnung ), 'Vor dem Abschluss zu klären' ) );
pruefe( 'ohne Basarmenge', $antwort['staende'][1]['basar'] === null );
$antwort = json_decode( einzeln( http( LISTE ), 1, [ 'verteilstand' => 2, 'verteilstand_basarmenge' => 0 ] ), true );
pruefe( 'Basar laut Zettel: 0 ist nicht leer', $antwort['staende'][1]['basar'] == 0 && $antwort['staende'][1]['basar'] !== null );
einzeln( http( LISTE ), 1, [ 'verteilstand' => 2, 'verteilstand_basarmenge' => 750 ] );
gleich( 'Basar in V-Einheiten', wert( 'SELECT verteilstand_basarmenge FROM bestellvorschlaege WHERE produkt_id = 1' ), 1.5 );
pruefe( 'in der Abrechnung in g', str_contains( http( $abrechnung ), 'Basar laut Zettel: 750 g' ) );
json_decode( einzeln( http( LISTE ), 1, [ 'verteilstand_basarmenge' => 750 ] ), true );
pruefe( 'geprüft löscht die Basarmenge', wert( 'SELECT verteilstand_basarmenge FROM bestellvorschlaege WHERE produkt_id = 1' ) === null );
pruefe( 'geprüft ohne Änderung, Notiz bleibt', str_starts_with( stand( 1 ), '1|Gruppe 2' ) );
pruefe( 'kein Hinweis mehr', ! str_contains( http( $abrechnung ), 'Vor dem Abschluss zu klären' ) );
http( LISTE, [ 'menge_1_1_2' => 2000 ] + formular( http( LISTE ), 'menge_1_1_1' ) );
pruefe( 'mit dem ganzen Formular geändert: wieder offen', str_starts_with( stand( 1 ), '0|' ) );
einzeln( http( LISTE ), 1, [ 'verteilstand' => 7 ] );
pruefe( 'unbekannter Stand abgelehnt', str_starts_with( stand( 1 ), '0|' ) );

echo "-- Mengen auf das Gramm genau, auch bei grossen V-Einheiten\n";
$db->query( "UPDATE produktpreise SET verteileinheit = '1500 g', lv_faktor = 0.666667 WHERE id = 1" );
$db->query( 'UPDATE bestellvorschlaege SET liefermenge = 6.667 WHERE produkt_id = 1' );
$db->query( 'DELETE FROM bestellzuordnung WHERE produkt_id = 1 AND art BETWEEN 30 AND 39' );
$antwort = json_decode( einzeln( http( LISTE ), 1, [ 'menge_1_1_1' => 2050, 'menge_1_1_2' => 1970, 'menge_1_1_3' => 5980 ] ), true );
gleich( 'gespeichert', menge( 1, 1, 30 ) * 1500, 2050.0005 );
$form = formular( http( LISTE ), 'menge_1_1_1' );
pruefe( 'angezeigt', $form['menge_1_1_1'] === '2050' && $form['menge_1_1_2'] === '1970' );
$lieferschein = http( URL . '?window=bestellschein&window_id=bestellschein&bestell_id=1&gruppen_id=2' );
pruefe( 'Gruppenansicht zeigt 1970, nicht 1969', preg_match( '/>\s*1970</', $lieferschein ) && ! str_contains( $lieferschein, '1969' ) );
$basar = URL . '?window=basar&window_id=basar';
pruefe( 'Rundungsrest steht nicht im Basar', ! str_contains( http( $basar ), 'Möhren' ) );
einzeln( http( LISTE ), 1, [ 'menge_1_1_3' => 5480 ] );
pruefe( 'ein echter Rest schon', str_contains( http( $basar ), 'Möhren' ) );
$db->query( 'UPDATE bestellzuordnung SET menge = 1.367 WHERE produkt_id = 1 AND gruppenbestellung_id = 1 AND art = 30' );
pruefe( 'alte krumme Menge bleibt sichtbar', formular( http( LISTE ), 'menge_1_1_1' )['menge_1_1_1'] === '2050.5' );
$db->query( "UPDATE produktpreise SET verteileinheit = '500 g', lv_faktor = 2 WHERE id = 1" );
$db->query( 'UPDATE bestellvorschlaege SET liefermenge = 10 WHERE produkt_id = 1' );

echo "-- Rundung der Datenbank ergibt beim naechsten Speichern keinen Konflikt\n";
$antwort = json_decode( einzeln( http( LISTE ), 3, [ 'menge_1_3_1' => 112 ] ), true );
$html = http( LISTE );
$ausgang = json_decode( formular( $html, 'menge_1_1_1' )['ausgangswerte_1_3'], true );
pruefe( 'Antwort gleicht der neu geladenen Seite: ' . $antwort['werte']['menge_1_3_1'], $antwort['werte']['menge_1_3_1'] === $ausgang['menge_1_3_1'] );

echo "-- Reihenfolge wie auf dem Zettel\n";
$db->query( 'INSERT INTO gruppenbestellungen (id, bestellgruppen_id, gesamtbestellung_id) VALUES (905, 5, 1)' );
$db->query( "UPDATE bestellgruppen SET aktiv = 1 WHERE id = 5" );
basarkauf( 1, 4, 0.5 );
$db->query( 'INSERT INTO bestellzuordnung (produkt_id, gruppenbestellung_id, menge, art) VALUES (1, 905, 0.5, 30)' );
$html = http( LISTE );
pruefe( 'Gruppe 4 (nur Basarkauf) steht unter Gruppe 5', strpos( $html, "name='menge_1_1_4'" ) > strpos( $html, "name='menge_1_1_5'" ) );
pruefe( 'und wird mit Tab uebersprungen', (bool) preg_match( "/name='menge_1_1_4'[^>]*tabindex=\"-1\"/", $html ) );
$db->query( 'UPDATE bestellvorschlaege SET liefermenge = 0 WHERE produkt_id = 3' );
$db->query( 'UPDATE bestellzuordnung SET menge = 0 WHERE produkt_id = 3 AND art = 30' );
$html = http( LISTE );
$platz = strpos( $html, 'nichts geliefert, nichts zugeteilt' );
pruefe( 'Produkt ohne Lieferung bleibt an seinem Platz', $platz && $platz < strpos( $html, "id='produkt_1_2'" ) );
pruefe( 'einzeln geoeffnet laesst es sich bearbeiten', str_contains( http( LISTE . '&produkt_id=3' ), "name='menge_1_3_1'" ) );
$db->query( 'DELETE FROM bestellzuordnung WHERE gruppenbestellung_id = 905 OR ( art = 31 AND gruppenbestellung_id = 4 )' );
$db->query( 'DELETE FROM gruppenbestellungen WHERE id = 905' );
$db->query( 'UPDATE bestellvorschlaege SET liefermenge = 10 WHERE produkt_id = 3' );
$db->query( 'UPDATE bestellzuordnung SET menge = 3.333 WHERE produkt_id = 3 AND art = 30' );

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
