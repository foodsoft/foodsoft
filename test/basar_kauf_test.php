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


// basar_kauf_test.php --- Basarkauf und Inventur: Daten der Seite, Buchung, Rechte (Backlog V11)
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten).

require __DIR__ . '/hilfen.php';

const SEITE = URL . '?window=basar_kauf&window_id=basar_kauf';

$itan = $adresse = '';
function seite() {
  global $itan, $adresse;
  $html = http( SEITE );
  preg_match( '/var ajax = (\{.*?\});/', $html, $m ) or exit( "Basarkauf nicht geladen\n" . strip_tags( $html ) );
  [ 'url' => $adresse, 'itan' => $itan ] = json_decode( $m[1], true );
  $adresse = dirname( URL ) . '/' . $adresse;
  preg_match( '/var allAvailable = (\[.*?\]);\s*$/m', $html, $m ) or exit( "keine Produkte\n" );
  $produkte = [];
  foreach( json_decode( $m[1], true ) as $lieferungen )
    $produkte[$lieferungen[0]['produkt_name']] = $lieferungen[0];
  return [ $html, $produkte ];
}
function buchen( $aktion, $produkt, $menge ) {
  global $curl, $itan, $adresse;
  $text = http( $adresse, [ 'action' => $aktion, 'produkt' => $produkt, 'bestellung' => 1, 'menge' => $menge, 'itan' => $itan ] );
  $json = json_decode( $text, true ) ?? [];
  $itan = $json['next_itan'] ?? $itan;
  return [ curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), $json ];
}
function summe( $art, $produkt, $was = 'SUM(menge)' ) {
  return (float) wert( "SELECT $was FROM bestellzuordnung JOIN gruppenbestellungen ON gruppenbestellungen.id = gruppenbestellung_id
    WHERE art = $art AND produkt_id = $produkt AND bestellgruppen_id = 1" );
}


echo "-- Kauf\n";
anmelden( 0 );
[ $html, $p ] = seite();
pruefe( 'Knopf "Zahlen"', str_contains( $html, 'Zahlen' ) && ! str_contains( $html, 'Eintragen' ) );
pruefe( 'keine Frage nach dem Rest', ! str_contains( $html, 'noch übrig' ) );
$vorher = $p['Möhren']['basarmenge'] * $p['Möhren']['verteilmult']; // haengt von den Tests davor ab
pruefe( "Möhren im Basar: $vorher g", $vorher > 285 );
pruefe( 'lose Ware mit Ziffernfeld', $p['Möhren']['wiegeware'] && $p['Drittelkäse']['wiegeware'] );
pruefe( 'Stückware mit Plus/Minus', ! $p['Kohlrabi']['wiegeware'] );
[ $code, $json ] = buchen( 'basarzuteilung', 1, 285 );
pruefe( '285 g gebucht', $code === 200 && ( $json['success'] ?? false ) );
gleich( 'in V-Einheiten', summe( 31, 1 ), 0.57 );
[ , $p ] = seite();
gleich( 'Rest (g)', $p['Möhren']['basarmenge'] * 500, $vorher - 285 );
buchen( 'basarzuteilung', 1, 5000 );
gleich( 'mehr als im Basar bleibt erlaubt', summe( 31, 1 ), 10.57 );
buchen( 'basarzuteilung', 2, 0.5 );
gleich( 'halbes Stück', summe( 31, 2 ), 0.5 );
[ $code ] = buchen( 'basarzuteilung', 2, 0 );
pruefe( '0 abgelehnt', $code === 400 );
gleich( 'nichts dazugebucht', summe( 31, 2 ), 0.5 );
seite();
[ , $json ] = buchen( 'inventur', 2, 1 );
pruefe( 'Inventur ohne Dienst abgelehnt', empty( $json['success'] ) );
gleich( 'nichts notiert', summe( 40, 2, 'COUNT(*)' ), 0 );

echo "-- Packungen\n";
foreach( [ [ '150 g', '150 g', false ], [ '1 kg', '1 kg', true ], [ '250 g', '1 KI', true ], [ '750 ml', '750 ml', false ] ] as [ $v, $l, $soll ] ) {
  $db->query( "UPDATE produktpreise SET verteileinheit = '$v', liefereinheit = '$l', lv_faktor = 1 WHERE id = 3" );
  pruefe( "$v / $l " . ( $soll ? 'mit Ziffernfeld' : 'mit Plus/Minus' ), seite()[1]['Drittelkäse']['wiegeware'] === $soll );
}
$db->query( "UPDATE produktpreise SET verteileinheit = '30 g', liefereinheit = '1 kg', lv_faktor = 33.333333 WHERE id = 3" );

echo "-- Inventur\n";
anmelden( 4 );
[ $html ] = seite();
pruefe( 'Knopf "Eintragen"', str_contains( $html, 'Eintragen' ) );
buchen( 'inventur', 3, 95 );
gleich( '95 g notiert', summe( 40, 3 ), 95 / 30 );
[ $code ] = buchen( 'inventur', 2, 0 );
pruefe( '0 ist erlaubt', $code === 200 );
gleich( '0 notiert', summe( 40, 2, 'COUNT(*)' ), 1 );
[ , $p ] = seite();
gleich( 'Bestand unverändert (g)', $p['Drittelkäse']['basarmenge'] * 30, 100 );
gleich( 'Inventurmenge auf der Seite (g)', $p['Drittelkäse']['inventur_menge'] * 30, 95 );

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
