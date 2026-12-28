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

if( PHP_SAPI !== 'cli' || getenv( 'mysql_db_name' ) !== 'foodsoft_test' ) {
  exit( "nur fuer die Testumgebung\n" );
}
mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$db = mysqli_connect( getenv( 'mysql_db_server' ), getenv( 'mysql_db_user' ), getenv( 'mysql_db_password' ), 'foodsoft_test' );
if( wert( "SELECT value FROM leitvariable WHERE name='foodcoop_name'" ) !== 'Testdaten' ) {
  exit( "Der Test veraendert Daten und laeuft nur mit den erfundenen: erst 'test/umgebung.sh daten' aufrufen.\n" );
}

const URL = 'http://localhost/foodsoft/index.php';
const LISTE = URL . '?window=produktverteilung&window_id=produktverteilung&bestell_id=1';

function wert( $sql ) {
  global $db;
  return $db->query( $sql )->fetch_row()[0] ?? null;
}

// Mengen in V-Einheiten, art 30 = Zuteilung, 31 = Basar
function menge( $produkt, $gruppe, $art ) {
  return (float) wert( "SELECT SUM(menge) FROM bestellzuordnung WHERE produkt_id=$produkt AND gruppenbestellung_id=$gruppe AND art=$art" );
}

function http( $url, $post = null ) {
  static $curl = null;
  $curl ??= curl_init();
  curl_setopt_array( $curl, [ CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => ''
  , CURLOPT_USERAGENT => 'Mozilla/5.0 (Test)' ] );
  if( $post === null )
    curl_setopt( $curl, CURLOPT_HTTPGET, true );
  else
    curl_setopt( $curl, CURLOPT_POSTFIELDS, http_build_query( $post ) );
  $html = curl_exec( $curl );
  if( preg_match( '/<b>(Warning|Fatal error|Deprecated)<\/b>.*/', $html, $m ) )
    pruefe( 'keine PHP-Meldung: ' . strip_tags( $m[0] ), false );
  return $html;
}

// alle abgeschickten Felder des Formulars, das $feld enthaelt
function formular( $html, $feld ) {
  // jede Seite hat mehrere Formulare; nur das richtige auswerten
  foreach( preg_split( '/(?=<form\b)/', $html ) as $teil ) {
    if( str_contains( $teil, "name='$feld'" ) )
      $html = $teil;
  }
  $doc = new DOMDocument();
  @$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
  $felder = [];
  foreach( $doc->getElementsByTagName( 'input' ) as $i ) {
    if( $i->getAttribute( 'name' ) !== '' && $i->getAttribute( 'type' ) !== 'radio' )
      $felder[$i->getAttribute( 'name' )] = $i->getAttribute( 'value' );
  }
  isset( $felder[$feld] ) or exit( "Feld $feld nicht gefunden\n" . strip_tags( $html ) );
  return $felder;
}

$fehler = 0;
function pruefe( $was, $ok ) {
  global $fehler;
  echo ( $ok ? 'ok      ' : 'FEHLER  ' ) . $was . "\n";
  $ok or $fehler++;
}

function gleich( $was, $ist, $soll ) {
  pruefe( "$was: $ist" . ( $ist == $soll ? '' : " statt $soll" ), abs( $ist - $soll ) < 0.0001 );
}

function basarkauf( $produkt, $gruppe, $menge ) {
  global $db;
  $db->query( "INSERT INTO bestellzuordnung (produkt_id, gruppenbestellung_id, menge, art) VALUES ($produkt, $gruppe, $menge, 31)" );
}

$login = formular( http( URL ), 'passwort' );
http( URL, [ 'login' => 'login', 'login_gruppen_id' => 1, 'passwort' => 'test', 'dienst' => 4, 'coopie_name' => 'Test' ] + $login );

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

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
