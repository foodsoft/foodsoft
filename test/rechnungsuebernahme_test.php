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

// rechnungsuebernahme_test.php --- Preise und Mengen aus dem Rechnungsabgleich uebernehmen
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten), stellt sie am Ende wieder her.

require __DIR__ . '/hilfen.php';

const FENSTER = URL . '?window=rechnungsabgleich&window_id=rechnungsabgleich&abrechnung_id=1';

function uebernehmen( $art, $produkt_id, $wert, $alt, $bestell_id = 1, $stueck = 0 ) {
  $form = formular( http( FENSTER ), 'art' );
  return http( FENSTER, compact( 'art', 'bestell_id', 'produkt_id', 'wert', 'alt', 'stueck' ) + $form );
}
function preis( $produkt_id ) {
  global $db;
  return $db->query( "SELECT p.* FROM produktpreise p JOIN bestellvorschlaege v ON v.produktpreise_id = p.id
                      WHERE v.gesamtbestellung_id = 1 AND v.produkt_id = $produkt_id" )->fetch_assoc();
}
function preise( $produkt_id ) {
  global $db;
  $r = [];
  foreach( $db->query( "SELECT * FROM produktpreise WHERE produkt_id = $produkt_id ORDER BY zeitstart, id" ) as $p )
    $r[] = (float) $p['lieferpreis'] . ' ' . substr( $p['zeitstart'], 0, 10 ) . '..' . $p['zeitende'];
  return implode( ' | ', $r );
}
function zuteilungen( $produkt_id ) {
  return (float) wert( "SELECT SUM(menge) FROM bestellzuordnung WHERE produkt_id = $produkt_id AND art BETWEEN 30 AND 39" );
}
function text_gleich( $was, $ist, $soll ) {
  pruefe( "$was: $ist" . ( $ist === $soll ? '' : " statt $soll" ), $ist === $soll );
}

// Ausgangszustand sichern
$sicherung = [];
foreach( [ 'produktpreise', 'bestellvorschlaege', 'bestellzuordnung' ] as $t )
  $sicherung[$t] = $db->query( "SELECT * FROM $t" )->fetch_all( MYSQLI_ASSOC );
function wiederherstellen() {
  global $db, $sicherung;
  foreach( $sicherung as $t => $zeilen ) {
    $db->query( "DELETE FROM $t" );
    foreach( $zeilen as $z )
      $db->prepare( "INSERT INTO $t (" . implode( ',', array_keys( $z ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $z ), '?' ) ) . ')' )
         ->execute( array_values( $z ) );
  }
  $db->query( 'UPDATE gesamtbestellungen SET rechnungsstatus = 30 WHERE id = 1' );
}
register_shutdown_function( 'wiederherstellen' );

$tag = substr( wert( 'SELECT lieferung FROM gesamtbestellungen WHERE id = 1' ), 0, 10 );
$vortag = date( 'Y-m-d', strtotime( $tag ) - 43200 ) . ' 23:59:59';
$db->query( "DELETE FROM produktpreise WHERE produkt_id IN (1,2) AND id > 3" );
$db->query( "UPDATE produktpreise SET zeitstart = '2026-01-01', zeitende = NULL, herkunft = 'DE' WHERE id IN (1,2)" );

$db->query( "UPDATE bestellvorschlaege SET liefermenge = IF( produkt_id = 1, 10, 4 ) WHERE produkt_id IN (1,2)" );

echo "-- Preis\n";
$alt = preis( 1 );
uebernehmen( 'preis', 1, '1.95', '1.8' );
$neu = preis( 1 );
gleich( 'neuer Preis in der Bestellung', $neu['lieferpreis'], 1.95 );
text_gleich( 'alter endet am Vortag, neuer gilt ab Lieferdatum', preise( 1 ), "1.8 2026-01-01..$vortag | 1.95 $tag.." );
$ohne = array_flip( [ 'id', 'lieferpreis', 'zeitstart', 'zeitende' ] );
pruefe( 'alles Übrige wie vorher', array_diff_key( $neu, $ohne ) === array_diff_key( $alt, $ohne ) );

uebernehmen( 'preis', 1, '2.10', '1.95' );
gleich( 'zweite Korrektur am selben Tag', preis( 1 )['lieferpreis'], 2.10 );
gleich( 'nur ein Preis gilt am Liefertag'
, wert( "SELECT COUNT(*) FROM produktpreise WHERE produkt_id = 1 AND zeitstart <= '$tag' AND (zeitende IS NULL OR zeitende >= '$tag')" ), 1 );

$db->query( "UPDATE bestellvorschlaege SET produktpreise_id = 1 WHERE produkt_id = 1" );
$anzahl = wert( 'SELECT COUNT(*) FROM produktpreise' );
uebernehmen( 'preis', 1, '2.1', '1.8' );
gleich( 'vorhandener Preis wird ausgewählt', preis( 1 )['lieferpreis'], 2.10 );
gleich( 'ohne neuen Eintrag', wert( 'SELECT COUNT(*) FROM produktpreise' ), $anzahl );

$spaeter = date( 'Y-m-d', strtotime( $tag ) + 5.5 * 86400 );
$davor = date( 'Y-m-d', strtotime( $spaeter ) - 43200 ) . ' 23:59:59';
$db->query( "UPDATE produktpreise SET zeitende = '$davor' WHERE id = 2" );
$db->query( "INSERT INTO produktpreise (produkt_id, lieferpreis, zeitstart, bestellnummer, mwst) VALUES (2, 1.5, '$spaeter', '', 7)" );
uebernehmen( 'preis', 2, '1.3', '1.2' );
text_gleich( 'neuer Preis endet vor dem nächsten', preise( 2 ), "1.2 2026-01-01..$vortag | 1.3 $tag..$davor | 1.5 $spaeter.." );

echo "-- Stückzahl je Kiste\n";
$db->query( "INSERT INTO produktpreise (produkt_id, lieferpreis, zeitstart, bestellnummer, mwst, verteileinheit, liefereinheit, lv_faktor, gebindegroesse)
             VALUES (3, 17.38, '2026-02-01', '', 7, '1 ST', '1 KI', 8, 8)" );
$kiste = $db->insert_id;
$db->query( "UPDATE produktpreise SET zeitende = '2026-01-31 23:59:59' WHERE id = 3" );
$db->query( "UPDATE bestellvorschlaege SET produktpreise_id = $kiste, liefermenge = 16 WHERE produkt_id = 3" );
$verteilt = zuteilungen( 3 );
uebernehmen( 'preis', 3, '17.52', '17.38', 1, 12 );
$neu = preis( 3 );
gleich( 'Preis', $neu['lieferpreis'], 17.52 );
gleich( 'Stück je Kiste', $neu['lv_faktor'], 12 );
gleich( 'Gebindegröße', $neu['gebindegroesse'], 12 );
gleich( 'zwei Kisten sind jetzt 24 Stück', wert( 'SELECT liefermenge FROM bestellvorschlaege WHERE produkt_id = 3' ), 24 );
gleich( 'Zuteilungen unverändert', zuteilungen( 3 ), $verteilt );
gleich( 'alter Preiseintrag behält 8', wert( "SELECT lv_faktor FROM produktpreise WHERE id = $kiste" ), 8 );
uebernehmen( 'preis', 3, '17.6', '17.52' );
gleich( 'nur Preis: Stückzahl bleibt', preis( 3 )['lv_faktor'], 12 );
gleich( 'nur Preis: Menge bleibt', wert( 'SELECT liefermenge FROM bestellvorschlaege WHERE produkt_id = 3' ), 24 );
uebernehmen( 'preis', 1, '2.1', '2.1', 1, 12 );
gleich( 'bei Gewicht abgelehnt', preis( 1 )['lv_faktor'], 2 );

echo "-- Menge\n";
$verteilt = zuteilungen( 1 );
uebernehmen( 'menge', 1, '4.5', '5' );
gleich( 'Liefermenge in Verteileinheiten (500 g)', wert( 'SELECT liefermenge FROM bestellvorschlaege WHERE produkt_id = 1' ), 9 );
gleich( 'Zuteilungen unverändert', zuteilungen( 1 ), $verteilt );
$html = uebernehmen( 'menge', 1, '7', '5' );
gleich( 'inzwischen geändert: nichts überschrieben', wert( 'SELECT liefermenge FROM bestellvorschlaege WHERE produkt_id = 1' ), 9 );
pruefe( 'mit Hinweis', str_contains( $html, 'inzwischen ein anderer' ) );
uebernehmen( 'null', 2, '0', '4' );
gleich( 'nicht geliefert: Menge', wert( 'SELECT liefermenge FROM bestellvorschlaege WHERE produkt_id = 2' ), 0 );
gleich( 'nicht geliefert: Zuteilungen', zuteilungen( 2 ), 0 );

echo "-- Nicht erlaubt\n";
$form = formular( http( FENSTER ), 'art' );
uebernehmen( 'menge', 1, '1', '4.5', 777 );
$db->query( 'UPDATE gesamtbestellungen SET rechnungsstatus = 40 WHERE id = 1' );
$html = http( FENSTER, [ 'art' => 'menge', 'bestell_id' => 1, 'produkt_id' => 1, 'wert' => 1, 'alt' => 4.5 ] + $form );
pruefe( 'abgerechnet: kein Formular', ! str_contains( $html, "name='art'" ) );
$db->query( 'UPDATE gesamtbestellungen SET rechnungsstatus = 30 WHERE id = 1' );
$form = formular( http( FENSTER ), 'art' );
$db->query( 'UPDATE sessions SET dienst = 0, dienstkontrollblatt_id = 0 ORDER BY id DESC LIMIT 1' );
$html = http( FENSTER, [ 'art' => 'menge', 'bestell_id' => 1, 'produkt_id' => 1, 'wert' => 1, 'alt' => 4.5 ] + $form );
pruefe( 'ohne Dienst 4: kein Formular', ! str_contains( $html, "name='art'" ) );
gleich( 'Menge blieb in allen Fällen', wert( 'SELECT liefermenge FROM bestellvorschlaege WHERE produkt_id = 1' ), 9 );

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
