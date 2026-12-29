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

// gruppenpfand_test.php --- Pfandabrechnung der Gruppen: nur Dienst 3 und 4 duerfen aendern
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten).

require __DIR__ . '/hilfen.php';

const FENSTER = URL . '?window=gruppenpfand&window_id=gruppenpfand&bestell_id=1';

function rueckgabe() {
  return (int) wert( 'SELECT SUM(anzahl_leer) FROM gruppenpfand WHERE bestell_id = 1 AND gruppen_id = 2' );
}

$db->query( 'DELETE FROM gruppenpfand WHERE bestell_id = 1' );

echo "-- Pfandrueckgabe der Gruppen\n";
$form = formular( http( FENSTER ), 'anzahl_leer_2' );
http( FENSTER, [ 'anzahl_leer_2' => 3 ] + $form );
gleich( 'Dienst 4 darf eintragen', rueckgabe(), 3 );

// eigene Sitzung zu einer ohne Dienst machen:
$db->query( 'UPDATE sessions SET dienst = 0, dienstkontrollblatt_id = 0 ORDER BY id DESC LIMIT 1' );
$html = http( FENSTER );
pruefe( 'ohne Dienst: Ansicht', str_contains( $html, 'Gruppe 2' ) );
pruefe( 'ohne Dienst: keine Eingabefelder', ! str_contains( $html, "name='anzahl_leer_2'" ) );
preg_match( "/name='itan' value='([^']+)'/", $html, $m ) or pruefe( 'iTAN gefunden', false );
http( FENSTER, [ 'action' => 'save', 'anzahl_leer_2' => 9, 'itan' => $m[1] ?? '' ] );
gleich( 'ohne Dienst: direkt abgeschickte Menge wird ignoriert', rueckgabe(), 3 );

$db->query( 'DELETE FROM gruppenpfand WHERE bestell_id = 1' );
echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
