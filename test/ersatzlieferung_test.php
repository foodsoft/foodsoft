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

// ersatzlieferung_test.php --- Ware aus der Rechnung in die Bestellung aufnehmen, als Ersatz verteilen, ausgeborgte Nummern zuruecksetzen
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten), stellt sie am Ende wieder her.

require __DIR__ . '/hilfen.php';

const FENSTER = URL . '?window=rechnungsabgleich&window_id=rechnungsabgleich&abrechnung_id=1';
$db->query( "SET sql_mode=''" );

$sicherung = [];
foreach( [ 'produkte', 'produktpreise', 'bestellvorschlaege', 'bestellzuordnung', 'gruppenbestellungen', 'lieferantenkatalog', 'lieferanten', 'lieferanten_produktnamen' ] as $t )
  $sicherung[$t] = $db->query( "SELECT * FROM $t" )->fetch_all( MYSQLI_ASSOC );
function wiederherstellen() {
  global $db, $sicherung;
  foreach( $sicherung as $t => $zeilen ) {
    $db->query( "DELETE FROM $t" );
    foreach( $zeilen as $z )
      $db->prepare( "INSERT INTO $t (" . implode( ',', array_keys( $z ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $z ), '?' ) ) . ')' )
         ->execute( array_values( $z ) );
  }
}
register_shutdown_function( 'wiederherstellen' );

// wie im Browser: Knopf in der Tabelle, dann Formular ausfuellen und abschicken
function vorschlag( $ware ) {
  return http( FENSTER, $ware + [ 'action' => 'aufnehmen_formular' ] + formular( http( FENSTER ), 'ziel' ) );
}
function gewaehlt( $html, $name ) {
  return preg_match( "/<select [^>]*name='$name'(?:(?!<\/select>).)*?<option value='([^']*)'\s+selected/s", $html, $m ) ? $m[1] : null;
}
function aufnehmen( $ware, $aenderungen = [] ) {
  $html = vorschlag( $ware );
  $form = formular( $html, 'lv_faktor' );
  $form['ziel'] = $ware['ziel'];
  if( preg_match( "/<select name='produktgruppen_id'>.*?value='(\d+)'\s+selected/s", $html, $m ) )
    $form['produktgruppen_id'] = $m[1];
  $form['liefereinheit'] = gewaehlt( $html, 'liefereinheit' );
  $form['verteileinheit'] = gewaehlt( $html, 'verteileinheit' );
  $form = array_merge( $form, $aenderungen );
  return http( FENSTER, array_filter( $form, fn( $x ) => $x !== null ) );
}
function zeile( $sql ) {
  global $db;
  return $db->query( $sql )->fetch_assoc();
}
// "gruppe:art:menge ..."
function verteilung( $produkt_id ) {
  return (string) wert( "SELECT GROUP_CONCAT( gruppenbestellung_id, ':', art, ':', CAST( menge AS DOUBLE ) ORDER BY gruppenbestellung_id, art SEPARATOR ' ' )
                         FROM bestellzuordnung WHERE produkt_id = $produkt_id AND art BETWEEN 30 AND 39" );
}
function text_gleich( $was, $ist, $soll ) {
  pruefe( "$was: $ist" . ( $ist === $soll ? '' : " statt $soll" ), $ist === $soll );
}
function liefermenge( $produkt_id ) {
  return (float) wert( "SELECT liefermenge FROM bestellvorschlaege WHERE gesamtbestellung_id = 1 AND produkt_id = $produkt_id" );
}
function neueste() {
  return (int) wert( 'SELECT MAX(id) FROM produkte' );
}

$tag = substr( wert( 'SELECT lieferung FROM gesamtbestellungen WHERE id = 1' ), 0, 10 );
$db->query( 'DELETE FROM bestellzuordnung WHERE art BETWEEN 30 AND 39' );
$db->query( 'INSERT INTO bestellzuordnung (produkt_id, gruppenbestellung_id, menge, art)
             VALUES (1,1,2,30), (1,2,4,30), (1,3,0,30), (1,4,1,31), (1,13,1,30), (2,1,1,30), (2,2,2,30)' );
$db->query( 'UPDATE bestellvorschlaege SET liefermenge = IF( produkt_id = 1, 10, 4 ) WHERE produkt_id IN (1,2)' );
$db->query( "INSERT INTO lieferantenkatalog (lieferanten_id, artikelnummer, bestellnummer, name, liefereinheit, gebinde, mwst, preis, herkunft, verband, gueltig)
             VALUES (1, 5001, 5001, 'Möhren bunt Kiste', '1000 g', 5, 7, 2.1, 'DE', 'DD', 1)" );
$bestellt = wert( "SELECT GROUP_CONCAT( id, ':', menge ORDER BY id ) FROM bestellzuordnung WHERE art BETWEEN 20 AND 29" );
$ware = [ 'ziel' => '1_1', 'nummer' => '5001', 'name' => 'Möhren "bunt"', 'menge' => '4', 'liefereinheit' => '1000 g', 'lieferpreis' => '2.5', 'mwst' => '7' ];

echo "-- Vorschlag\n";
$html = vorschlag( $ware );
$form = formular( $html, 'lv_faktor' );
text_gleich( 'Verteileinheit wie beim Original', $form['verteilmult'] . ' ' . gewaehlt( $html, 'verteileinheit' ), '500 g' );
gleich( 'L/V-Faktor', $form['lv_faktor'], 2 );
gleich( 'Gebinde aus dem Katalog, in Liefereinheiten', $form['gebindegroesse'], 5 );
gleich( 'V-Preis mit MwSt', $form['vpreis'], 1.3375 );
pruefe( 'Preisvergleich mit Warnung', str_contains( $html, '+39 %' ) && str_contains( $html, 'abgesprochen' ) );
gleich( 'Verteilung vorbelegt, in g', $form['neu_2_30'], 2000 );
gleich( '... auch Basarkäufe', $form['neu_4_31'], 500 );
pruefe( 'JavaScript kennt das Formular', preg_match( "/preisform = '(form_\d+)'/", $html, $m ) && str_contains( $html, "id='{$m[1]}'" ) );
$db->query( "INSERT INTO lieferantenkatalog (lieferanten_id, artikelnummer, bestellnummer, name, liefereinheit, gebinde, mwst, preis, pfand, gueltig)
             VALUES (1, 5010, 5010, 'Saft', '1 FL', 6, 19, 2, 0.25, 1)" );
$html = vorschlag( [ 'ziel' => '1_0', 'nummer' => '5010', 'name' => 'Saft', 'menge' => 6, 'liefereinheit' => '1 FL', 'lieferpreis' => 2, 'mwst' => 19 ] );
gleich( 'Pfand aus dem Katalog', formular( $html, 'lv_faktor' )['pfand'], 0.25 );
pruefe( 'nur das Formular schreibt nichts', neueste() === 3 );

echo "-- Ersatz mit umrechenbarer Einheit, andere Packung\n";
$html = aufnehmen( $ware, [ 'verteilmult' => 250, 'lv_faktor' => 1 ] );
$neu = neueste();
$p = zeile( "SELECT * FROM produkte WHERE id = $neu" );
text_gleich( 'neues Produkt', "{$p['artikelnummer']} {$p['name']} {$p['lieferanten_id']} {$p['produktgruppen_id']}", '5001 Möhren &quot;bunt&quot; 1 1' );
$pr = zeile( "SELECT * FROM produktpreise WHERE produkt_id = $neu" );
text_gleich( 'Preiseintrag', implode( ' ', [ (float) $pr['lieferpreis'], $pr['bestellnummer'], $pr['verteileinheit'], (float) $pr['lv_faktor'], $pr['gebindegroesse']
  , $pr['zeitstart'], $pr['herkunft'], $pr['verband'], var_export( $pr['zeitende'], true ) ] ), "2.5 5001 250 g 4 20 $tag 00:00:00 DE DD NULL" );
gleich( 'Liefermenge 4 kg in 250 g', liefermenge( $neu ), 16 );
text_gleich( 'Zuteilungen, Basarkauf und Müll umgerechnet', verteilung( $neu ), '1:30:4 2:30:8 3:30:0 4:31:2 13:30:2' );
gleich( 'Original: Menge 0', liefermenge( 1 ), 0 );
text_gleich( 'Original: keine Zuteilungen', verteilung( 1 ), '' );
text_gleich( 'Bestellungen unverändert', wert( "SELECT GROUP_CONCAT( id, ':', menge ORDER BY id ) FROM bestellzuordnung WHERE art BETWEEN 20 AND 29" ), $bestellt );
$liste = http( URL . "?window=produktverteilung&window_id=produktverteilung&bestell_id=1&produkt_id=$neu" );
pruefe( 'Verteilliste zeigt auch die Gruppe mit 0', str_contains( $liste, "name='menge_1_{$neu}_3'" ) );
$html = aufnehmen( [ 'ziel' => '1_0' ] + $ware );
gleich( 'zweites Mal abgelehnt', liefermenge( $neu ), 16 );
gleich( 'kein doppeltes Produkt', neueste(), $neu );

echo "-- Ersatz in anderer Einheit: Gruppen mit 0\n";
$ware = [ 'ziel' => '1_2', 'nummer' => '5002', 'name' => 'Kohlrabi lose', 'menge' => '3', 'liefereinheit' => '1000 g', 'lieferpreis' => '3', 'mwst' => '7' ];
$html = vorschlag( $ware );
$db->query( 'INSERT INTO bestellzuordnung (produkt_id, gruppenbestellung_id, menge, art) VALUES (2,3,1,31)' );
$antwort = http( FENSTER, [ 'ziel' => '1_2', 'liefereinheit' => 'g', 'verteileinheit' => 'g', 'produktgruppen_id' => 1 ] + formular( $html, 'lv_faktor' ) );
pruefe( 'Basarkauf inzwischen: nichts übernommen', str_contains( $antwort, 'inzwischen geändert' ) && neueste() === $neu );
$db->query( 'DELETE FROM bestellzuordnung WHERE produkt_id = 2 AND art = 31' );
$html = aufnehmen( $ware, [ 'neu_1_30' => 750, 'neu_13_30' => 250 ] );
$lose = neueste();
gleich( 'Liefermenge', liefermenge( $lose ), 3 );
text_gleich( 'eingetragene Mengen, übrige Besteller mit 0', verteilung( $lose ), '1:30:0.75 2:30:0 3:30:0 4:30:0 13:30:0.25' );
gleich( 'Original: Menge 0', liefermenge( 2 ), 0 );

echo "-- Ohne Haken bleibt das Original, vorhandenes Produkt wird benutzt\n";
$db->query( "INSERT INTO produkte (artikelnummer, name, lieferanten_id, produktgruppen_id) VALUES (5003, 'Käse jung', 1, 1)" );
$kaese = $db->insert_id;
$db->query( "INSERT INTO produktpreise (produkt_id, lieferpreis, zeitstart, bestellnummer, mwst, verteileinheit, liefereinheit, lv_faktor, gebindegroesse)
             VALUES ($kaese, 20, '2026-01-01', '5003', 7, '100 g', '1000 g', 10, 5)" );
$ware = [ 'ziel' => '1_3', 'nummer' => '5003', 'name' => 'Käse', 'menge' => '1', 'liefereinheit' => '1000 g', 'lieferpreis' => '20', 'mwst' => '7' ];
$db->query( 'INSERT INTO bestellzuordnung (produkt_id, gruppenbestellung_id, menge, art) VALUES (3,1,3,30), (3,2,3,30)' );
$vorher = verteilung( 3 );
aufnehmen( $ware, [ 'umziehen' => null, 'neu_1_30' => 0, 'neu_2_30' => 0 ] );
gleich( 'kein neues Produkt', neueste(), $kaese );
gleich( 'vorhandener Preiseintrag', wert( "SELECT COUNT(*) FROM produktpreise WHERE produkt_id = $kaese" ), 1 );
gleich( 'Menge in seiner Verteileinheit', liefermenge( $kaese ), 10 );
text_gleich( 'Gruppen mit 0', verteilung( $kaese ), '1:30:0 2:30:0' );
text_gleich( 'Original behält Zuteilungen', verteilung( 3 ), $vorher );
gleich( 'Original behält Menge', liefermenge( 3 ), 10 );

echo "-- Preiseintrag beginnt erst nach der Lieferung\n";
$db->query( "DELETE FROM bestellvorschlaege WHERE produkt_id = $kaese" );
$db->query( "DELETE FROM bestellzuordnung WHERE produkt_id = $kaese" );
$db->query( "UPDATE produktpreise SET zeitstart = '$tag' + INTERVAL 5 DAY, liefereinheit = '1 kg' WHERE produkt_id = $kaese" );
aufnehmen( [ 'ziel' => '1_0' ] + $ware );
gleich( 'kein zweiter Eintrag', wert( "SELECT COUNT(*) FROM produktpreise WHERE produkt_id = $kaese" ), 1 );
text_gleich( 'er gilt nun ab Lieferdatum', wert( "SELECT zeitstart FROM produktpreise WHERE produkt_id = $kaese" ), "$tag 00:00:00" );
$db->query( "UPDATE produktpreise SET zeitstart = '2026-01-01' WHERE produkt_id = $kaese" );

echo "-- Kein Ersatz, und falsche Eingaben schreiben nichts\n";
$ware = [ 'ziel' => '1_0', 'nummer' => '', 'name' => 'Überraschung', 'menge' => '2', 'liefereinheit' => '1 ST', 'lieferpreis' => '1', 'mwst' => '7' ];
aufnehmen( $ware, [ 'produktgruppen_id' => 0 ] );
aufnehmen( $ware, [ 'produktgruppen_id' => 1, 'verteilmult' => 100, 'verteileinheit' => 'g' ] );
$html = vorschlag( [ 'liefereinheit' => '1 XBX' ] + $ware );
pruefe( 'unbekannte Einheit: nichts vorausgewählt', gewaehlt( $html, 'liefereinheit' ) === '' && str_contains( $html, 'unbekannt: 1 XBX' ) );
aufnehmen( [ 'liefereinheit' => '1 XBX' ] + $ware, [ 'produktgruppen_id' => 1 ] );
aufnehmen( $ware, [ 'produktgruppen_id' => 1, 'lieferpreis' => 0 ] );
aufnehmen( $ware, [ 'produktgruppen_id' => 1, 'ziel' => '777_0' ] );
aufnehmen( $ware, [ 'produktgruppen_id' => 1, 'ziel' => '1_777' ] );
gleich( 'kein Produkt angelegt', neueste(), $kaese );
aufnehmen( $ware, [ 'produktgruppen_id' => 1 ] );
gleich( 'dann doch', neueste(), $kaese + 1 );
gleich( 'Menge', liefermenge( $kaese + 1 ), 2 );
text_gleich( 'niemand zugeteilt, alles im Basar', verteilung( $kaese + 1 ), '' );

echo "-- Ausgeborgte Produkte\n";
$spaeter = date( 'Y-m-d', strtotime( $tag ) + 1.5 * 86400 );
$db->query( "UPDATE produktpreise SET zeitende = '2026-02-01 23:59:59', bestellnummer = '5003', lieferpreis = 19 WHERE produkt_id = $kaese" );
$db->query( "INSERT INTO produktpreise (produkt_id, lieferpreis, zeitstart, bestellnummer, mwst, verteileinheit, liefereinheit, lv_faktor, gebindegroesse)
             VALUES ($kaese, 22, '$tag', '5999', 7, '100 g', '1000 g', 10, 5)" );
$html = http( FENSTER );
pruefe( 'wird angezeigt', str_contains( $html, 'wieder 5003 bestellen' ) );
pruefe( 'mit Hinweis in derselben Zelle', (bool) preg_match( '~wieder 5003 bestellen(?:(?!</td>).)*nicht im Katalog~s', $html ) );
$form = formular( $html, 'message' );
$html = http( FENSTER, [ 'action' => 'nummer', 'message' => "1_$kaese" ] + $form );
$p = zeile( "SELECT * FROM produktpreise WHERE produkt_id = $kaese AND zeitende IS NULL" );
text_gleich( 'neuer Eintrag ab dem Tag danach, Preis vom alten', "{$p['bestellnummer']} " . (float) $p['lieferpreis'] . " {$p['zeitstart']}", "5003 19 $spaeter 00:00:00" );
text_gleich( 'ausgeborgter endet am Liefertag', wert( "SELECT zeitende FROM produktpreise WHERE produkt_id = $kaese AND bestellnummer = '5999'" ), "$tag 23:59:59" );
pruefe( 'danach nicht mehr angezeigt', ! str_contains( $html, 'wieder 5003 bestellen' ) );


$db->query( "DELETE FROM produktpreise WHERE produkt_id = $kaese AND zeitstart > '$tag'" );
$db->query( "UPDATE produktpreise SET zeitende = NULL WHERE produkt_id = $kaese AND bestellnummer = '5999'" );
$geborgt = wert( "SELECT id FROM produktpreise WHERE produkt_id = $kaese AND bestellnummer = '5999'" );
$woche = date( 'Y-m-d', strtotime( $tag ) + 7.5 * 86400 );
$db->query( "INSERT INTO gesamtbestellungen (id, name, lieferanten_id, rechnungsstatus, lieferung) VALUES (900, 'später', 1, 30, '$woche')" );
$db->query( "INSERT INTO bestellvorschlaege (produkt_id, gesamtbestellung_id, produktpreise_id, liefermenge) VALUES ($kaese, 900, $geborgt, 1)" );
http( FENSTER, [ 'action' => 'nummer', 'message' => "1_$kaese" ] + formular( http( FENSTER ), 'message' ) );
$db->query( 'DELETE FROM gesamtbestellungen WHERE id = 900' );
text_gleich( 'spätere Lieferung mit der fremden Nummer: erst danach', wert( "SELECT DATE( zeitstart ) FROM produktpreise WHERE produkt_id = $kaese AND zeitende IS NULL" )
, date( 'Y-m-d', strtotime( $woche ) + 1.5 * 86400 ) );

echo "-- Ausgeborgte Produkte in der Produkte-Ansicht\n";
const PRODUKTE = URL . '?window=produkte&window_id=produkte&lieferanten_id=1';
function geborgt( $beginn, $nummer = '5999' ) {
  global $db, $kaese;
  $db->query( "DELETE FROM produktpreise WHERE produkt_id = $kaese" );
  $db->query( "INSERT INTO produktpreise (produkt_id, lieferpreis, zeitstart, zeitende, bestellnummer, mwst, verteileinheit, liefereinheit, lv_faktor, gebindegroesse)
               VALUES ($kaese, 19, '2026-01-01', '2026-02-01 23:59:59', '5003', 7, '100 g', '1000 g', 10, 5)
                    , ($kaese, 22, '$beginn', NULL, '$nummer', 7, '100 g', '1000 g', 10, 5)" );
}
function nummer( $action ) {
  global $kaese;
  return http( PRODUKTE, [ 'action' => $action, 'message' => $kaese ] + formular( http( PRODUKTE ), 'message' ) );
}
function aktueller() {
  global $kaese;
  $p = zeile( "SELECT * FROM produktpreise WHERE produkt_id = $kaese AND zeitende IS NULL" );
  return $p['bestellnummer'] . ' ' . (float) $p['lieferpreis'] . ' ' . $p['zeitstart'];
}
$heute = date( 'Y-m-d' );  // wie $mysqlheute; die Datenbank kann eine andere Zeitzone haben
$morgen = date( 'Y-m-d', strtotime( '+1 day' ) );
geborgt( '2026-02-02' );
$html = http( PRODUKTE );
pruefe( 'wird angezeigt', str_contains( $html, 'wieder 5003 bestellen' ) && str_contains( $html, 'wird als 5999 statt 5003 bestellt' ) );
pruefe( 'nicht im Katalog: Nummer setzen und Suche', str_contains( $html, '5999 als Artikelnummer setzen' ) && str_contains( $html, 'im Katalog suchen...' ) );
foreach( [ 0 => 'ohne Dienst nicht zu sehen', 1 => 'Dienst 1 sieht es, aber ohne Knöpfe' ] as $dienst => $was ) {
  anmelden( $dienst );
  $html = http( PRODUKTE );
  pruefe( $was, str_contains( $html, 'Käse' ) && ! str_contains( $html, 'wieder 5003 bestellen' )
    && str_contains( $html, 'Unter fremder Nummer bestellt' ) == ( $dienst > 0 )
    && str_contains( $html, 'wird als 5999 statt 5003 bestellt' ) == ( $dienst > 0 ) );
}
anmelden( 4 );
nummer( 'nummer_zurueck' );
text_gleich( 'zurück ab heute, ohne Katalog zum alten Preis', aktueller(), "5003 19 $heute 00:00:00" );
geborgt( "$heute 23:59:00" );
nummer( 'nummer_zurueck' );
text_gleich( 'beginnt der ausgeborgte erst später: nach ihm', aktueller(), "5003 19 $morgen 00:00:00" );

geborgt( '2026-02-02' );
$db->query( "INSERT INTO lieferantenkatalog (lieferanten_id, artikelnummer, bestellnummer, name, liefereinheit, gebinde, mwst, preis, gueltig, katalogformat)
             VALUES (1, 5003, 5003, 'Käse, jung', '1 kg', 5, 7, 20, 1, 'bnn')" );
$db->query( "UPDATE lieferanten SET katalogformat = 'bnn', katalogaufschlag = 10 WHERE id = 1" );
$html = http( PRODUKTE );
pruefe( 'im Katalog: mit Name, ohne Nummer setzen', str_contains( $html, 'Käse, jung' ) && ! str_contains( $html, 'als Artikelnummer setzen' ) );
$suche = URL . '?window=artikelsuche&window_id=artikelsuche&lieferanten_id=1';
pruefe( 'Suche wortweise', str_contains( http( $suche, [ 'action' => 'search', 'name' => 'Käse jung' ] + formular( $html, 'message' ) ), 'Käse, jung' ) );
nummer( 'nummer_zurueck' );
text_gleich( 'Katalogpreis mit Aufschlag', aktueller(), "5003 22 $heute 00:00:00" );
$db->query( 'DELETE FROM lieferantenkatalog WHERE artikelnummer = 5003' );

geborgt( '2026-02-02', '5001' );
pruefe( 'Nummer gehört anderem Produkt: Link statt Knopf', ! str_contains( $html = http( PRODUKTE ), 'als Artikelnummer setzen' ) && str_contains( $html, 'gehört zu' ) );
nummer( 'nummer_setzen' );
gleich( '... und wird abgelehnt', wert( "SELECT artikelnummer FROM produkte WHERE id = $kaese" ), 5003 );
geborgt( '2026-02-02' );
$html = nummer( 'nummer_setzen' );
gleich( 'sonst neue Artikelnummer', wert( "SELECT artikelnummer FROM produkte WHERE id = $kaese" ), 5999 );
pruefe( 'danach nicht mehr angezeigt', ! str_contains( $html, 'Unter fremder Nummer' ) );

echo "-- Rechnung ohne Artikelnummern: vorhandenes Produkt über den Namen\n";
$db->query( "INSERT INTO produkte (artikelnummer, name, lieferanten_id, produktgruppen_id) VALUES (0, 'Kartoffel &quot;Berta&quot; fk', 1, 1)" );
$berta = $db->insert_id;
$db->query( "INSERT INTO produktpreise (produkt_id, lieferpreis, zeitstart, bestellnummer, mwst, verteileinheit, liefereinheit, lv_faktor, gebindegroesse)
             VALUES ($berta, 1.8, '2026-01-01', '', 7, '500 g', '1000 g', 2, 20)" );
$html = http( FENSTER );
pruefe( 'Seite kennt nicht bestellte Produkte', preg_match( '/"weitere":(\[.*?\])/', $html, $m )
  && in_array( 'Kartoffel "Berta" fk', array_column( json_decode( $m[1], true ), 'name' ) )
  && ! in_array( 'Möhren', array_column( json_decode( $m[1], true ), 'name' ) ) );
$ware = [ 'ziel' => '1_0', 'nummer' => '', 'name' => 'Kartoffel "Berta" fk', 'menge' => '10', 'liefereinheit' => '1000 g', 'lieferpreis' => '1.89', 'mwst' => '7' ];
$html = aufnehmen( $ware );
gleich( 'kein neues Produkt', neueste(), $berta );
gleich( 'Liefermenge 10 kg in 500 g', liefermenge( $berta ), 20 );

echo "-- Namen auf der Rechnung merken\n";
function merken( $zuordnungen ) {
  return http( FENSTER, [ 'zuordnungen' => json_encode( $zuordnungen ) ] + formular( http( FENSTER ), 'zuordnungen' ) );
}
function namen() {
  return (string) wert( "SELECT GROUP_CONCAT( lieferanten_id, ':', schluessel, ':', name, ':', produkt_id ORDER BY id SEPARATOR ' ' ) FROM lieferanten_produktnamen" );
}
$html = merken( [ [ 'schluessel' => 'möhrenlose|g', 'name' => 'Möhren "lose"', 'id' => 1 ], [ 'schluessel' => 'kohlrabigrün|st', 'name' => 'Kohlrabi grün', 'id' => 2 ] ] );
text_gleich( 'gespeichert', namen(), '1:möhrenlose|g:Möhren &quot;lose&quot;:1 1:kohlrabigrün|st:Kohlrabi grün:2' );
pruefe( 'Seite kennt sie', preg_match( '/"gemerkt":(\{.*?\})/', $html, $m ) && json_decode( $m[1], true ) == [ 'möhrenlose|g' => 1, 'kohlrabigrün|st' => 2 ] );
merken( [ [ 'schluessel' => 'möhrenlose|g', 'name' => 'Möhren lose', 'id' => $berta ] ] );
$soll = "1:möhrenlose|g:Möhren lose:$berta 1:kohlrabigrün|st:Kohlrabi grün:2";
text_gleich( 'ersetzt statt verdoppelt', namen(), $soll );
$db->query( "INSERT INTO produkte (artikelnummer, name, lieferanten_id, produktgruppen_id) VALUES (0, 'Fremd', 77, 1)" );
$fremd = $db->insert_id;
$gut = [ 'schluessel' => 'x|g', 'name' => 'x', 'id' => 1 ];
merken( [ $gut, [ 'schluessel' => 'y|g', 'name' => 'y', 'id' => $fremd ] ] );
merken( [ $gut, [ 'schluessel' => "y' OR 1|g", 'name' => 'y', 'id' => 1 ] ] );
merken( [ $gut, [ 'schluessel' => 'y|g', 'name' => 'y', 'id' => '1 OR 1' ] ] );
merken( 'unsinn' );
text_gleich( 'Ungültiges: nichts gespeichert, auch nicht der gültige Teil', namen(), $soll );
$db->query( 'UPDATE gesamtbestellungen SET rechnungsstatus = 40 WHERE id = 1' );
merken( [ $gut ] );
$db->query( 'UPDATE gesamtbestellungen SET rechnungsstatus = 30 WHERE id = 1' );
text_gleich( 'auch bei abgeschlossener Abrechnung', namen(), "$soll 1:x|g:x:1" );

echo "-- Rechnungen sind Sache von Dienst 4\n";
const ABRECHNUNG = URL . '?window=abrechnung&window_id=abrechnung&abrechnung_id=1';
const ERECHNUNG = URL . '?window=erechnung&window_id=erechnung';
$gesperrt = fn( $url ) => str_contains( $html = http( $url ), 'Keine Berechtigung' ) && ! str_contains( $html, "type='file'" );
// -1: Seite nicht angezeigt
$verlinkt = fn() => str_contains( $html = http( ABRECHNUNG ), 'zum Lieferschein...' )
  ? preg_match_all( '/window=(rechnungsabgleich|erechnung)\b/', $html ) : -1;
$post = [ 'zuordnungen' => json_encode( [ [ 'schluessel' => 'z|g', 'name' => 'z', 'id' => 1 ] ] ) ] + formular( http( FENSTER ), 'zuordnungen' );
gleich( 'Dienst 4: beide Links in der Abrechnung', $verlinkt(), 2 );
pruefe( 'Dienst 4: beide Fenster offen', ! $gesperrt( FENSTER ) && ! $gesperrt( ERECHNUNG ) );
$soll = namen();
foreach( [ 0, 1, 3, 5 ] as $dienst ) {
  anmelden( $dienst );
  pruefe( "Dienst $dienst: Fenster gesperrt, keine Links", $gesperrt( FENSTER ) && $gesperrt( ERECHNUNG ) && $verlinkt() === 0 );
}
http( FENSTER, $post );
text_gleich( 'auch nicht per POST', namen(), $soll );
anmelden( 4 );

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
