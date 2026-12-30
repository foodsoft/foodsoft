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

// export_anonym.php --- Datenbankabzug ohne persönliche Angaben, für Testumgebungen
//
// Aufruf auf der Kommandozeile, im Foodsoft-Verzeichnis:
//
//   php sql/export_anonym.php ~/foodsoft-test.sql
//
// Zugangsdaten kommen aus code/config.php. Stehen sie dort nicht, als Umgebungsvariablen setzen:
// mysql_db_server, mysql_db_name, mysql_db_user, mysql_db_password
//
// - Die Datenbank wird nur gelesen. Ersetzt wird beim Schreiben der Ausgabedatei.
// - Texte werden nur übernommen, wenn sie unten ausdrücklich als 'behalten' eingetragen sind.
//   Unbekannte Spalten fehlen in der Ausgabe, unbekannte Tabellen sind leer; beides wird gemeldet.
// - Alle Gruppen bekommen das Passwort "test".
// - Erhalten bleiben Gruppennummern, Mengen, Beträge und Zeitpunkte. Wer die Foodcoop kennt, kann
//   Gruppen daran wiedererkennen: Die Datei ist pseudonymisiert, nicht anonym. Nicht veröffentlichen!

if( PHP_SAPI !== 'cli' ) {
  exit( 1 );
}

const TEST_PASSWORT = 'test';

// Tabellen, von denen nur die Struktur übernommen wird:
$nur_struktur = [ 'logbook', 'sessions', 'transactions' ];

// Regeln für alle Textspalten. Mögliche Werte:
//   'behalten': übernehmen, dabei E-Mail-Adressen und IBANs ersetzen
//   'leeren': leerer Text
//   sonst: Ersatztext, {id} = Datensatz-ID, {nr} = Gruppennummer. Leere Texte bleiben leer.
$regeln = [
  'bankkonten' => [
    'name' => 'Konto {id}', 'kontonr' => 'leeren', 'blz' => 'leeren', 'url' => 'leeren'
  , 'kommentar' => 'leeren', 'buchungsregeln' => 'leeren'
  ]
, 'bankkonto' => [ 'kommentar' => 'Buchung {id}' ]
, 'bestellgruppen' => [
    'name' => 'Gruppe {nr}', 'passwort' => 'leeren' /* siehe unten */, 'salt' => 'leeren'
  , 'notiz_gruppe' => 'leeren', 'buchungsregeln' => 'leeren'
  ]
, 'catalogue_acronyms' => [
    'context' => 'behalten', 'acronym' => 'behalten', 'definition' => 'behalten'
  , 'comment' => 'behalten', 'url' => 'behalten'
  ]
, 'dienste' => [ 'bemerkung' => 'leeren' ]
, 'dienstkontrollblatt' => [ 'name' => 'Dienst {id}', 'telefon' => 'leeren', 'notiz' => 'leeren' ]
, 'gesamtbestellungen' => [ 'name' => 'behalten', 'rechnungsnummer' => 'behalten', 'extra_text' => 'Extra {id}' ]
, 'gruppen_transaktion' => [ 'notiz' => 'Notiz {id}' ]
, 'gruppenmitglieder' => [
    'name' => 'Nachname{id}', 'vorname' => 'Vorname{id}', 'telefon' => 'leeren'
  , 'email' => 'mitglied{id}@example.org', 'slogan' => 'leeren', 'url' => 'leeren', 'photo_url' => 'leeren'
  , 'notiz' => 'leeren'
  ]
, 'leitvariable' => [ 'name' => 'behalten', 'value' => 'leeren' /* siehe unten */, 'comment' => 'leeren' ]
, 'lieferanten' => [
    'name' => 'behalten', 'strasse' => 'leeren', 'ort' => 'leeren', 'ansprechpartner' => 'leeren'
  , 'telefon' => 'leeren', 'fax' => 'leeren', 'mail' => 'lieferant{id}@example.org', 'grussformel' => 'leeren'
  , 'anrede' => 'leeren', 'fc_name' => 'leeren', 'fc_strasse' => 'leeren', 'fc_ort' => 'leeren'
  , 'liefertage' => 'leeren', 'bestellmodalitaeten' => 'leeren', 'url' => 'leeren', 'kundennummer' => 'leeren'
  , 'sonstiges' => 'leeren', 'katalogformat' => 'behalten', 'buchungsregeln' => 'leeren'
  ]
, 'lieferantenkatalog' => [
    'name' => 'behalten', 'liefereinheit' => 'behalten', 'verband' => 'behalten', 'herkunft' => 'behalten'
  , 'katalogdatum' => 'behalten', 'katalogtyp' => 'behalten', 'katalogformat' => 'behalten'
  , 'hersteller' => 'behalten', 'bemerkung' => 'behalten', 'ean_einzeln' => 'behalten'
  ]
, 'pfandverpackungen' => [ 'name' => 'behalten' ]
, 'produkte' => [ 'name' => 'behalten', 'notiz' => 'leeren' ]
, 'produktgruppen' => [ 'name' => 'behalten' ]
, 'produktpreise' => [
    'bestellnummer' => 'behalten', 'verteileinheit' => 'behalten', 'liefereinheit' => 'behalten'
  , 'verband' => 'behalten', 'herkunft' => 'behalten', 'hersteller' => 'behalten', 'bemerkung' => 'behalten'
  , 'ean_einzeln' => 'behalten'
  ]
, 'lieferanten_produktnamen' => [ 'schluessel' => 'behalten', 'name' => 'behalten' ]
];

// Leitvariable: Zahlen werden übernommen, von den übrigen nur diese:
$leitvariable_behalten = [ 'login_lifetime' ];
$leitvariable_ersetzen = [ 'foodcoop_name' => 'Testkopie', 'foodsoftserver' => 'Testkopie', 'exportDB' => '0', 'readonly' => '0' ];

function abbruch( $text ) {
  fwrite( STDERR, "FEHLER: $text\n" );
  exit( 1 );
}

function warnung( $text ) {
  fwrite( STDERR, "Hinweis: $text\n" );
}

function text_bereinigen( $text ) {
  $neu = preg_replace(
    [ '/[\w.+-]+(@|&#0*64;)[\w-]+(\.[\w-]+)+/u', '/\b[A-Z]{2}\d{2}( ?[A-Z0-9]{4}){3,7}( ?[A-Z0-9]{1,3})?\b/u' ]
  , [ 'mail@example.org', '(IBAN)' ]
  , $text
  );
  // null bei ungueltigem UTF-8: dann lieber nichts uebernehmen
  return $neu ?? '';
}

if( $argc != 2 || $argv[1][0] === '-' ) {
  abbruch( "Aufruf: php sql/export_anonym.php <Ausgabedatei>" );
}
$datei = $argv[1];

$basis = dirname( __DIR__ );
$ziel = realpath( dirname( $datei ) );
$ziel or abbruch( 'Zielverzeichnis nicht gefunden: ' . dirname( $datei ) );
if( strpos( "$ziel/", realpath( $basis ) . '/' ) === 0 ) {
  abbruch( 'Bitte eine Datei ausserhalb des Foodsoft-Verzeichnisses angeben, sonst waere sie eventuell im Netz abrufbar.' );
}

extension_loaded( 'mysqli' ) or abbruch( 'PHP-Erweiterung mysqli fehlt.' );

ob_start();  // config.php endet teils mit Leerzeilen
require( "$basis/code/config.php" );
require( "$basis/structure.php" );
ob_end_clean();

$db_name or abbruch( 'Kein Datenbankname: weder in code/config.php noch in der Umgebungsvariable mysql_db_name.' );

mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
set_exception_handler( function( $e ) {
  abbruch( $e->getMessage() . ' (Ausgabedatei ggf. unvollstaendig)' );
} );
$db = mysqli_connect( $db_server, $db_user, $db_pwd, $db_name );
$db->set_charset( 'utf8mb4' );
$db->query( 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
$db->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY' );

$spezialgruppen = [];
foreach( $db->query( "SELECT name, value FROM leitvariable WHERE name IN ('basar_id','muell_id')" ) as $row ) {
  $spezialgruppen[(int)$row['value']] = ( $row['name'] == 'basar_id' ? 'Basar' : 'Bad Bank' );
}

umask( 0077 );
$out = @fopen( $datei, 'x' );
$out or abbruch( "Kann $datei nicht anlegen (existiert die Datei schon?)" );
$schreiben = function( $text ) use( $out ) {
  if( fwrite( $out, $text ) !== strlen( $text ) )
    abbruch( 'Schreibfehler, Ausgabedatei unvollstaendig' );
};

$schreiben( "-- Foodsoft-Testdaten, pseudonymisiert. Nicht veroeffentlichen!\n"
  . "SET NAMES utf8mb4;\nSET sql_mode='NO_AUTO_VALUE_ON_ZERO';\nSET foreign_key_checks=0;\n" );

$passwort_hash = password_hash( TEST_PASSWORT, PASSWORD_DEFAULT );

$tabellen = [];
foreach( $db->query( "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'" )->fetch_all( MYSQLI_NUM ) as $row ) {
  $tabellen[] = $row[0];
}

foreach( $tabellen as $tabelle ) {
  $create = $db->query( "SHOW CREATE TABLE `$tabelle`" )->fetch_row()[1];
  $schreiben( "\nDROP TABLE IF EXISTS `$tabelle`;\n$create;\n" );

  if( in_array( $tabelle, $nur_struktur ) )
    continue;
  if( ! isset( $tables[$tabelle] ) ) {
    warnung( "Tabelle $tabelle ist unbekannt, nur Struktur uebernommen" );
    continue;
  }

  // Regel je Spalte bestimmen:
  $spalten = [];
  foreach( $db->query( "SHOW COLUMNS FROM `$tabelle`" ) as $row ) {
    $spalte = $row['Field'];
    if( isset( $regeln[$tabelle][$spalte] ) ) {
      $spalten[$spalte] = $regeln[$tabelle][$spalte];
    } elseif( isset( $tables[$tabelle]['cols'][$spalte] )
              && preg_match( '/^(tinyint|smallint|int|bigint|decimal|date|datetime|time|timestamp|enum)\b/', $row['Type'] ) ) {
      $spalten[$spalte] = 'roh';
    } else {
      warnung( "Spalte $tabelle.$spalte ist unbekannt und wird weggelassen" );
    }
  }
  if( ! $spalten )
    continue;

  $namen = '`' . implode( '`, `', array_keys( $spalten ) ) . '`';
  $result = $db->query( "SELECT $namen FROM `$tabelle`", MYSQLI_USE_RESULT );
  $anzahl = 0;
  $puffer = '';
  while( $row = $result->fetch_assoc() ) {
    $id = $row['id'] ?? 0;
    $werte = [];
    foreach( $spalten as $spalte => $regel ) {
      $wert = $row[$spalte];
      if( $wert !== null ) {
        if( $regel === 'behalten' ) {
          $wert = text_bereinigen( $wert );
        } elseif( $regel === 'leeren' ) {
          $wert = '';
        } elseif( $regel !== 'roh' && $wert !== '' ) {
          $wert = strtr( $regel, [ '{id}' => $id, '{nr}' => $id % 1000 ] );
        }
      }
      $werte[$spalte] = $wert;
    }
    if( $tabelle === 'bestellgruppen' ) {
      $werte['passwort'] = $passwort_hash;
      if( isset( $spezialgruppen[(int)$id] ) )
        $werte['name'] = $spezialgruppen[(int)$id];
    }
    if( $tabelle === 'leitvariable' ) {
      if( isset( $leitvariable_ersetzen[$row['name']] ) )
        $werte['value'] = $leitvariable_ersetzen[$row['name']];
      elseif( is_numeric( $row['value'] ) || in_array( $row['name'], $leitvariable_behalten ) )
        $werte['value'] = $row['value'];
    }
    foreach( $werte as $spalte => $wert ) {
      $werte[$spalte] = ( $wert === null ? 'NULL' : "'" . $db->real_escape_string( $wert ) . "'" );
    }
    $puffer .= ( $puffer === '' ? "INSERT INTO `$tabelle` ($namen) VALUES\n(" : ",\n(" ) . implode( ',', $werte ) . ')';
    $anzahl++;
    if( strlen( $puffer ) > 500000 ) {
      $schreiben( "$puffer;\n" );
      $puffer = '';
    }
  }
  $result->free();
  if( $puffer !== '' )
    $schreiben( "$puffer;\n" );
  fwrite( STDERR, sprintf( "%-22s %8d Zeilen\n", $tabelle, $anzahl ) );
}

$schreiben( "\n-- Ende\n" );
fclose( $out ) or abbruch( 'Schreibfehler, Ausgabedatei unvollstaendig' );
fwrite( STDERR, "\nFertig: $datei\n"
  . "Bitte vor der Weitergabe kurz durchsehen, vor allem Bestell-, Produkt- und Lieferantennamen.\n" );
