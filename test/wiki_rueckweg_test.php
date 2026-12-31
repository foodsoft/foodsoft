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


// wiki_rueckweg_test.php --- nach der Anmeldung aus dem DokuWiki zurueck auf die Wiki-Seite (Backlog B12)
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten und wikibase=/wiki (test/compose.yml), aber kein DokuWiki.

require __DIR__ . '/hilfen.php';

// Ziel der Weiterleitung, '' = keine
function ziel() {
  global $curl;
  return str_replace( 'http://localhost', '', (string) curl_getinfo( $curl, CURLINFO_REDIRECT_URL ) );
}
function anmelden_aus_wiki( $seite, $dienst = 0, $passwort = 'test' ) {
  global $curl;
  $curl = null;
  $login = formular( http( URL ), 'passwort' );
  return http( URL, [ 'login' => 'login', 'login_gruppen_id' => 1, 'passwort' => $passwort, 'dienst' => $dienst, 'wiki_seite' => $seite ] + $login );
}
function ziel_ist( $was, $soll ) {
  pruefe( "$was: '" . ziel() . "'", ziel() === $soll );
}

anmelden_aus_wiki( 'foodsoft:bestellen' );
ziel_ist( 'ohne Dienst sofort zurueck', '/wiki/doku.php?id=foodsoft%3Abestellen' );
anmelden_aus_wiki( 'äpfel_und_öl' );
ziel_ist( 'Umlaute', '/wiki/doku.php?id=' . rawurlencode( 'äpfel_und_öl' ) );
$html = anmelden_aus_wiki( '' );
ziel_ist( 'Anmeldung in der Foodsoft selbst', '' );
pruefe( 'dann ins Hauptmenue', str_contains( $html, 'Hallo Gruppe' ) );

$html = anmelden_aus_wiki( 'foodsoft:bestellen', 0, 'falsch' );
ziel_ist( 'falsches Passwort', '' );
$felder = formular( $html, 'passwort' );
pruefe( 'Formular kennt die Seite noch', $felder['wiki_seite'] === 'foodsoft:bestellen' );

$html = anmelden_aus_wiki( 'foodsoft:bestellen', 4 );
ziel_ist( 'mit Dienst erst "Wer und was?"', '' );
pruefe( 'Link "ohne Dienst weiter" fuehrt ins Wiki', str_contains( $html, "href='/wiki/doku.php?id=foodsoft%3Abestellen'>Doch ohne Dienst" ) );
$html = http( URL, [ 'person' => 'frei', 'coopie_name' => '' ] + formular( $html, 'coopie_name' ) );
ziel_ist( 'kein Name', '' );
http( URL, [ 'person' => 'frei', 'coopie_name' => 'Test' ] + formular( $html, 'coopie_name' ) );
ziel_ist( 'danach zurueck', '/wiki/doku.php?id=foodsoft%3Abestellen' );
http( URL );
ziel_ist( 'spaeterer Aufruf bleibt in der Foodsoft', '' );

foreach( [ 'https://example.org/', '//example.org', "x'><script>", "a\r\nX-Test: 1", 'a&do=logout' ] as $boese ) {
  $html = anmelden_aus_wiki( $boese );
  ziel_ist( 'abgelehnt: ' . json_encode( $boese ), '' );
}

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
