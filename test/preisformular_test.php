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

// preisformular_test.php --- Formular "Neuer Preiseintrag" bei einem Produkt ohne Katalogtreffer
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten).

require __DIR__ . '/hilfen.php';

const FENSTER = URL . '?window=produktpreise&window_id=produktpreise&bestell_id=1&produkt_id=1';
const ANGABEN = [ 'herkunft' => 'DE', 'verband' => 'DD', 'hersteller' => 'TST', 'ean_einzeln' => '4000000000001', 'bemerkung' => 'neue Ernte' ];

function setzen( $angaben ) {
  global $db;
  foreach( $angaben as $feld => $wert )
    $db->prepare( "UPDATE produktpreise SET $feld = ? WHERE produkt_id = 1" )->execute( [ $wert ] );
}

echo "-- Vorbelegung aus dem letzten Preiseintrag\n";
setzen( ANGABEN );
$form = formular( http( FENSTER ), 'ean_einzeln' );
foreach( ANGABEN as $feld => $wert )
  pruefe( "$feld übernommen", $form[$feld] === $wert );

echo "-- Alter Preiseintrag ohne diese Angaben (NULL)\n";
setzen( array_fill_keys( array_keys( ANGABEN ), null ) );
$form = formular( http( FENSTER ), 'ean_einzeln' );
foreach( ANGABEN as $feld => $wert )
  pruefe( "$feld leer", $form[$feld] === '' );

echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
