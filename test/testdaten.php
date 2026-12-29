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

// testdaten.php --- legt in der Testumgebung alle Tabellen an und fuellt sie mit erfundenen Daten
//
// Aufruf ueber test/umgebung.sh daten. Alle Gruppen haben das Passwort "test".

if( PHP_SAPI !== 'cli' || getenv( 'mysql_db_name' ) !== 'foodsoft_test' ) {
  exit( "nur fuer die Testumgebung\n" );
}

chdir( dirname( __DIR__ ) );
require( 'structure.php' );
require( 'leitvariable.php' );
mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$db = mysqli_connect( getenv( 'mysql_db_server' ), getenv( 'mysql_db_user' ), getenv( 'mysql_db_password' ), 'foodsoft_test' );
$db->set_charset( 'utf8mb4' );
$db->query( "SET sql_mode=''" );

function einfuegen( $tabelle, $werte ) {
  global $db;
  $spalten = implode( '`,`', array_keys( $werte ) );
  $fragezeichen = implode( ',', array_fill( 0, count( $werte ), '?' ) );
  $db->prepare( "INSERT INTO `$tabelle` (`$spalten`) VALUES ($fragezeichen)" )->execute( array_values( $werte ) );
  return $db->insert_id;
}

foreach( $tables as $tabelle => $def ) {
  $teile = [];
  foreach( $def['cols'] as $spalte => $s ) {
    $d = $s['default'] ?? null;
    if( $d !== null && $d !== 'null' )
      $d = "DEFAULT " . ( stripos( $d, 'current_timestamp' ) === 0 ? $d : "'$d'" );
    else
      $d = '';
    $teile[] = "`$spalte` {$s['type']} " . ( $s['null'] == 'NO' ? 'NOT NULL' : 'NULL' ) . " $d {$s['extra']}";
  }
  foreach( $def['indices'] as $name => $i ) {
    $teile[] = ( $name == 'PRIMARY' ? 'PRIMARY KEY' : ( $i['unique'] ? 'UNIQUE ' : '' ) . "KEY `$name`" ) . " ({$i['collist']})";
  }
  $db->query( "CREATE TABLE `$tabelle` (" . implode( ', ', $teile ) . ') ENGINE=MyISAM DEFAULT CHARSET=utf8mb3' );
}

foreach( $leitvariable as $name => $def ) {
  einfuegen( 'leitvariable', [ 'name' => $name, 'value' => $def['default'], 'comment' => '' ] );
}
$db->query( "UPDATE leitvariable SET value = 'Testdaten' WHERE name = 'foodcoop_name'" );

$passwort = password_hash( 'test', PASSWORD_DEFAULT );
foreach( [ 1, 2, 3, 4, 5, 13, 99 ] as $id ) {
  einfuegen( 'bestellgruppen', [
    'id' => $id, 'name' => [ 13 => 'Bad Bank', 99 => 'Basar' ][$id] ?? "Gruppe $id", 'aktiv' => 1, 'passwort' => $passwort
  ] );
  if( $id < 13 ) {
    einfuegen( 'gruppenmitglieder', [
      'gruppen_id' => $id, 'name' => "Nachname$id", 'vorname' => "Vorname$id", 'aktiv' => 1
    , 'diensteinteilung' => 'freigestellt', 'rotationsplanposition' => $id
    ] );
  }
}

einfuegen( 'lieferanten', [ 'id' => 1, 'name' => 'Testhof' ] );
einfuegen( 'produktgruppen', [ 'id' => 1, 'name' => 'Gemüse' ] );
einfuegen( 'gesamtbestellungen', [
  'id' => 1, 'name' => 'Testhof verteilt', 'lieferanten_id' => 1, 'abrechnung_id' => 1, 'rechnungsstatus' => 30, 'aufschlag_prozent' => 3
, 'bestellstart' => date( 'Y-m-d H:i:s', time() - 7 * 86400 ), 'bestellende' => date( 'Y-m-d H:i:s', time() - 2 * 86400 )
, 'lieferung' => date( 'Y-m-d', time() - 86400 )
] );
foreach( [ 1, 2, 3, 4, 13, 99 ] as $gruppe ) {
  einfuegen( 'gruppenbestellungen', [ 'id' => $gruppe, 'bestellgruppen_id' => $gruppe, 'gesamtbestellung_id' => 1 ] );
}

// Mengen in V-Einheiten: Name, V-Einheit, L-Einheit, L/V, Gebinde, Preis je L-Einheit, geliefert, Zuteilung je Gruppe
$produkte = [
  1 => [ 'Möhren', '500 g', '1 kg', 2, 10, 1.80, 10, [ 1 => 2, 2 => 4, 3 => 3 ] ]
, 2 => [ 'Kohlrabi', '1 ST', '1 ST', 1, 4, 1.20, 4, [ 1 => 0, 2 => 1, 3 => 1, 4 => 1 ] ]
, 3 => [ 'Drittelkäse', '30 g', '1 kg', 33.333333, 10, 18.00, 10, [ 1 => 3.333, 2 => 3.333 ] ]
];
foreach( $produkte as $id => [ $name, $v, $l, $faktor, $gebinde, $preis, $geliefert, $zuteilung ] ) {
  einfuegen( 'produkte', [ 'id' => $id, 'artikelnummer' => 1000 + $id, 'name' => $name, 'lieferanten_id' => 1, 'produktgruppen_id' => 1 ] );
  einfuegen( 'produktpreise', [
    'id' => $id, 'produkt_id' => $id, 'lieferpreis' => $preis, 'zeitstart' => '2026-01-01', 'mwst' => 7
  , 'verteileinheit' => $v, 'liefereinheit' => $l, 'lv_faktor' => $faktor, 'gebindegroesse' => $gebinde
  ] );
  einfuegen( 'bestellvorschlaege', [ 'produkt_id' => $id, 'gesamtbestellung_id' => 1, 'produktpreise_id' => $id, 'liefermenge' => $geliefert ] );
  foreach( $zuteilung as $gruppe => $menge ) {
    einfuegen( 'bestellzuordnung', [ 'produkt_id' => $id, 'gruppenbestellung_id' => $gruppe, 'menge' => max( 1, round( $menge ) ), 'art' => 20 ] );
    einfuegen( 'bestellzuordnung', [ 'produkt_id' => $id, 'gruppenbestellung_id' => $gruppe, 'menge' => $menge, 'art' => 30 ] );
  }
}
echo "Testdaten angelegt, Datenbankversion {$leitvariable['database_version']['default']}\n";
