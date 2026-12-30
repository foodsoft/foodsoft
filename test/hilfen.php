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


// hilfen.php --- gemeinsame Funktionen der PHP-Tests: Datenbank, Aufrufe ueber HTTP wie im Browser, Anmeldung mit Dienst 4

if( PHP_SAPI !== 'cli' || getenv( 'mysql_db_name' ) !== 'foodsoft_test' ) {
  exit( "nur fuer die Testumgebung\n" );
}
mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$db = mysqli_connect( getenv( 'mysql_db_server' ), getenv( 'mysql_db_user' ), getenv( 'mysql_db_password' ), 'foodsoft_test' );
if( wert( "SELECT value FROM leitvariable WHERE name='foodcoop_name'" ) !== 'Testdaten' ) {
  exit( "Der Test veraendert Daten und laeuft nur mit den erfundenen: erst 'test/umgebung.sh daten' aufrufen.\n" );
}

const URL = 'http://localhost/foodsoft/index.php';

function wert( $sql ) {
  global $db;
  return $db->query( $sql )->fetch_row()[0] ?? null;
}

function http( $url, $post = null ) {
  global $curl;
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

// neue Sitzung, 0 = ohne Dienst; mit Dienst folgt die Seite "Wer bist du?", dort mit freiem Namen oder $angaben['person']
function anmelden( $dienst, $angaben = [] ) {
  global $curl;
  $curl = null;
  $login = formular( http( URL ), 'passwort' );
  $html = http( URL, [ 'login' => 'login', 'login_gruppen_id' => 1, 'passwort' => 'test', 'dienst' => $dienst ] + $login );
  if( ! $dienst )
    return $html;
  $wahl = formular( $html, 'coopie_name' );
  $wahl['dienst'] == $dienst or pruefe( 'Seite "Wer bist du?" nach der Anmeldung', false );
  return http( URL, $angaben + [ 'person' => 'frei', 'coopie_name' => 'Test' ] + $wahl );
}

anmelden( 4 );
