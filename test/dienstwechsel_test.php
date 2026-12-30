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


// dienstwechsel_test.php --- Dienst wechseln ohne neue Anmeldung, veraltete Formulare ablehnen (Backlog B11)
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten).

require __DIR__ . '/hilfen.php';

function sitzung( $spalte = "CONCAT_WS( '|', dienst, dienstkontrollblatt_id )" ) {
  return wert( "SELECT $spalte FROM sessions ORDER BY id DESC LIMIT 1" );
}
function eintrag() {
  return wert( 'SELECT CONCAT_WS( "|", dienst, name, telefon ) FROM dienstkontrollblatt WHERE id = ' . (int) sitzung( 'dienstkontrollblatt_id' ) );
}
function text( $was, $ist, $soll ) {
  pruefe( "$was: '$ist'" . ( $ist === $soll ? '' : " statt '$soll'" ), $ist === $soll );
}
// iTAN einer frischen Seite, wie sie jedes Formular darauf mitschickt
function itan( $url = URL ) {
  preg_match( "/name='itan' value='([^']+)'/", http( $url ), $m ) or exit( "keine iTAN\n" );
  return $m[1];
}
function wechseln( $dienst, $angaben = [], $itan = null ) {
  if( isset( $angaben['coopie_name'] ) )
    $angaben['person'] = 'frei';
  return http( URL, $angaben + [ 'login' => 'dienstwechsel', 'dienst' => $dienst, 'itan' => $itan ?? itan() ] );
}
function status() {
  global $curl;
  return curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
}
function tafel() {
  return wert( "SELECT value FROM leitvariable WHERE name = 'bulletinboard'" );
}
$db->query( 'DELETE FROM dienstkontrollblatt WHERE gruppen_id = 1 AND datum = CURDATE()' );
$sitzungen = wert( 'SELECT COUNT(*) FROM sessions' );

echo "-- Wechsel\n";
anmelden( 0 );
pruefe( 'erst die Person abfragen', str_contains( wechseln( 4 ), 'Wer und was?' ) );
pruefe( 'ohne Name abgelehnt', str_contains( wechseln( 4, [ 'coopie_name' => '' ] ), 'kein Name angegeben' ) );
text( 'weiter ohne Dienst', sitzung(), '0|0' );
$html = wechseln( 4, [ 'coopie_name' => 'Wanda', 'telefon' => '333' ] );
text( 'kein Dienst -> 4', eintrag(), '4|Wanda|333' );
pruefe( 'Kopfzeile', str_contains( $html, 'Hallo Wanda (Gruppe 1) vom Dienst 4' ) );
$vier = sitzung( 'dienstkontrollblatt_id' );
$html = wechseln( 3 );
pruefe( 'erstmals heute Dienst 3: Person und Notiz abfragen', str_contains( $html, 'Wer und was?' ) && str_contains( $html, "name='notiz'" ) );
text( 'bis dahin bleibt Dienst 4', eintrag(), '4|Wanda|333' );
wechseln( 3, [ 'coopie_name' => 'Wanda', 'telefon' => '333', 'notiz' => 'Keller' ] );
text( '4 -> 3', eintrag(), '3|Wanda|333' );
text( 'Notiz', wert( 'SELECT notiz FROM dienstkontrollblatt WHERE id = ' . sitzung( 'dienstkontrollblatt_id' ) ), 'Keller' );
wechseln( 4 );
text( '3 -> 4, heute schon da: ohne Abfrage', eintrag(), '4|Wanda|333' );
wechseln( 3 );
wechseln( 0 );
gleich( '3 -> kein Dienst', sitzung( 'dienst' ), 0 );
wechseln( 4, [ 'coopie_name' => 'Wanda' ] );
gleich( 'zurueck zu 4: derselbe Eintrag', sitzung( 'dienstkontrollblatt_id' ), $vier );
wechseln( 2 );
text( 'unbekannter Dienst abgelehnt', eintrag(), '4|Wanda|333' );
gleich( 'keine weiteren Sitzungen', wert( 'SELECT COUNT(*) FROM sessions' ), $sitzungen + 1 );

echo "-- aus 'kein Dienst' ohne Abfrage, wenn die Person in dieser Anmeldung heute schon Dienst hatte\n";
wechseln( 0 );
$html = wechseln( 4 );
text( 'zurueck zu 4', eintrag(), '4|Wanda|333' );
pruefe( 'mit Hinweis', str_contains( $html, 'Weiter als Wanda.' ) );
wechseln( 0 );
pruefe( 'heute noch nicht in Dienst 5: Seite mit Notizfeld', str_contains( wechseln( 5 ), "name='notiz'" ) );
$db->query( "UPDATE dienstkontrollblatt SET datum = CURDATE() - INTERVAL 1 DAY WHERE name = 'Wanda'" );
pruefe( 'Eintraege von gestern zaehlen nicht', str_contains( wechseln( 4 ), 'Wer und was?' ) );
$db->query( "UPDATE dienstkontrollblatt SET datum = CURDATE() WHERE name = 'Wanda'" );
$wanda = $curl;
anmelden( 0 );  // jemand anderes aus der Gruppe am eigenen Rechner
pruefe( 'andere Anmeldung: abfragen', str_contains( wechseln( 4 ), 'Wer und was?' ) );
gleich( 'dort weiter ohne Dienst', sitzung( 'dienst' ), 0 );
wechseln( 4, [ 'coopie_name' => 'Bernd' ] );
text( 'eigener Eintrag', eintrag(), '4|Bernd|' );
$curl = $wanda;
pruefe( 'Wanda bleibt in ihrer Anmeldung Wanda', str_contains( wechseln( 4 ), 'Weiter als Wanda.' ) );
// weiter mit einer neuen Anmeldung, denn sitzung() liest immer die juengste:
anmelden( 4, [ 'coopie_name' => 'Wanda', 'telefon' => '333' ] );

echo "-- Formulare aus einem veralteten Fenster\n";
[ $a, $b, $c, $d ] = [ itan(), itan(), itan(), itan() ];
wechseln( 0 );
$vorher = tafel();
$html = http( URL, [ 'action' => 'save', 'bulletinboard' => 'veraltet', 'itan' => $a ] );
pruefe( 'Meldung', str_contains( $html, 'NICHT gespeichert: Diese Seite war mit Dienst IV' ) && str_contains( $html, 'inzwischen bist du ohne Dienst' ) );
text( 'nichts gespeichert', tafel(), $vorher );
pruefe( 'auch im Unterfenster', str_contains( http( URL . '?window=bilanz&window_id=bilanz', [ 'action' => 'x', 'itan' => $b ] ), 'NICHT gespeichert' ) );
$html = http( URL, [ 'action' => 'nop', 'message' => '', 'itan' => $c ] );
pruefe( 'Neu laden ohne Meldung', ! str_contains( $html, 'NICHT gespeichert' ) && str_contains( $html, 'Hallo Gruppe' ) );
wechseln( 3, [ 'coopie_name' => 'Wanda' ], $d );
text( 'Dienstwechsel aus veraltetem Fenster', eintrag(), '3|Wanda|333' );
http( URL, [ 'action' => 'save', 'bulletinboard' => 'aktuell', 'itan' => itan() ] );
text( 'aktuelles Fenster speichert', trim( tafel() ), 'aktuell' );
$teile = explode( '_', itan() );
http( URL, [ 'action' => 'save', 'bulletinboard' => 'altes Format', 'itan' => "$teile[0]_$teile[1]" ] );
text( 'iTAN von vor dem Update gilt noch', trim( tafel() ), 'altes Format' );
$db->query( "UPDATE leitvariable SET value = '" . $db->real_escape_string( $vorher ) . "' WHERE name = 'bulletinboard'" );

echo "-- Aufruf aus JavaScript\n";
const VERTEILUNG = URL . '?download=produktverteilung&bestell_id=1';
wechseln( 4, [ 'coopie_name' => 'Wanda' ] );
$itan = itan();
wechseln( 1, [ 'coopie_name' => 'Wanda' ] );
foreach( [ 'erster', 'zweiter' ] as $versuch ) {
  $json = json_decode( http( VERTEILUNG, [ 'action' => 'produkt_speichern', 'nur_produkt_id' => 1, 'verteilstand' => 1, 'itan' => $itan ] ), true );
  pruefe( "$versuch Versuch abgelehnt", status() === 409 && $json && ! $json['success'] && str_contains( $json['comment'], 'NICHT gespeichert' ) );
  $itan = $json['next_itan'] ?? '';
}

echo "-- Abmelden aus einem veralteten Fenster\n";
wechseln( 0 );
$itan = itan();
wechseln( 4, [ 'coopie_name' => 'Wanda' ] );
pruefe( 'abgemeldet', str_contains( http( URL, [ 'login' => 'logout', 'itan' => $itan ] ), 'Abgemeldet' ) );
pruefe( 'Wechsel ohne Anmeldung bewirkt nichts', str_contains( wechseln( 4, [ 'coopie_name' => 'Falsch' ] ), "name='passwort'" ) );
gleich( 'kein Eintrag dafuer', wert( "SELECT COUNT(*) FROM dienstkontrollblatt WHERE name = 'Falsch'" ), 0 );

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
