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


// dienstplan_test.php --- Vorgaben fuer die Personenzahl je Dienst aus den Leitvariablen
//
// Aufruf ueber test/umgebung.sh test. Braucht die erfundenen Daten (test/umgebung.sh daten).

require __DIR__ . '/hilfen.php';

const FENSTER = URL . '?window=dienstplan&window_id=dienstplan';
const NAMEN = "'dienstplan_personen_1','dienstplan_personen_3','dienstplan_personen_4'";

function personen( $html ) {
  $form = formular( $html, 'personen_1' );
  return "$form[personen_1]/$form[personen_3]/$form[personen_4]";
}

function vorgabe( $was, $ist, $soll ) {
  pruefe( "$was: $ist" . ( $ist === $soll ? '' : " statt $soll" ), $ist === $soll );
}

// Dienste erstellen darf nur Dienst 5:
$db->query( 'UPDATE sessions SET dienst = 5 ORDER BY id DESC LIMIT 1' );

echo "-- Vorgaben im Dienstplan\n";
$db->query( 'DELETE FROM leitvariable WHERE name IN (' . NAMEN . ')' );
vorgabe( 'ohne Eintrag in der Datenbank', personen( http( FENSTER ) ), '2/1/2' );
$db->query( "INSERT INTO leitvariable (name, value, comment) VALUES ('dienstplan_personen_1','4',''), ('dienstplan_personen_4','1','')" );
vorgabe( 'mit Eintrag', personen( http( FENSTER ) ), '4/1/1' );
// ohne action, es werden also keine Dienste erstellt:
$form = formular( http( FENSTER ), 'personen_1' );
vorgabe( 'Eingabe 0 bleibt 0', personen( http( FENSTER, [ 'action' => '', 'personen_1' => 0 ] + $form ) ), '0/1/1' );

$db->query( 'DELETE FROM leitvariable WHERE name IN (' . NAMEN . ')' );
echo $fehler ? "\n$fehler Fehler\n" : "\nalles in Ordnung\n";
exit( $fehler ? 1 : 0 );
