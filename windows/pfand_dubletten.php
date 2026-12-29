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


// pfand_dubletten.php --- doppelt angelegte Pfandverpackungen eines Lieferanten zusammenführen
//
// Zusammen gezeigt werden Verpackungen mit gleichem Wert und gleicher MwSt, denn nur dann bleiben alle Beträge gleich.
// Das heißt nicht, dass es dieselbe Kiste ist; vorausgewählt wird nur bei gleicher Artikelnummer am Anfang des Namens.

assert( $angemeldet ) or exit();

nur_fuer_dienst(4);

setWikiHelpTopic( 'foodsoft:pfandzettel' );
setWindowSubtitle( 'Pfand-Dubletten' );

need_http_var( 'lieferanten_id', 'U', true );
$lieferant_name = sql_lieferant_name( $lieferanten_id );

echo "<h3>Doppelt angelegte Pfandverpackungen: $lieferant_name</h3>";

get_http_var( 'action', 'w', '' );
$readonly and $action = '';

if( $action == 'zusammenfuehren' ) {
  need_http_var( 'wert_mwst', 'w' );
  need( get_http_var( "ziel_$wert_mwst", 'U' ), 'Bitte die Verpackung auswählen, die bleiben soll!' );
  need( get_http_var( "alt_{$wert_mwst}[]", 'U' ), 'Bitte die Verpackungen auswählen, die umgebucht werden sollen!' );
  $ziel_id = ${"ziel_$wert_mwst"};
  $alt_ids = array_diff( array_unique( ${"alt_$wert_mwst"} ), array( $ziel_id ) );
  foreach( array_merge( array( $ziel_id ), $alt_ids ) as $id ) {
    need( sql_select_single_field( "SELECT lieferanten_id FROM pfandverpackungen WHERE id = $id", 'lieferanten_id' ) == $lieferanten_id
        , 'Verpackung gehört zu einem anderen Lieferanten!' );
  }
  $konto_vorher = lieferantenkontostand( $lieferanten_id );
  $pfand_vorher = lieferantenpfandkontostand( $lieferanten_id );
  sql_pfandverpackungen_zusammenfuehren( $ziel_id, $alt_ids );
  $konto = lieferantenkontostand( $lieferanten_id );
  $pfand = lieferantenpfandkontostand( $lieferanten_id );
  $gleich = ( abs( $konto - $konto_vorher ) < 0.0001 and abs( $pfand - $pfand_vorher ) < 0.0001 );
  logger( "Pfandverpackungen " . implode( ', ', $alt_ids ) . " mit $ziel_id zusammengeführt. Kontostand $konto_vorher -> $konto, Pfand $pfand_vorher -> $pfand" );
  if( $gleich ) {
    open_div( 'ok', '', 'Zusammengeführt. Kontostand (' . price_view( $konto ) . ') und Pfandkonto (' . price_view( $pfand )
                        . ') des Lieferanten sind unverändert.' );
  } else {
    open_div( 'warn', '', 'Achtung, die Beträge haben sich geändert! Kontostand vorher ' . price_view( $konto_vorher ) . ', jetzt ' . price_view( $konto )
                          . '; Pfandkonto vorher ' . price_view( $pfand_vorher ) . ', jetzt ' . price_view( $pfand )
                          . '. Hat gleichzeitig jemand gebucht? Die bisherigen Buchungen stehen im Logbuch.' );
  }
  medskip();
}

// nach Wert und MwSt gruppieren; Deaktivierte nur, wenn dort noch etwas gebucht ist:
$gruppen = array();
foreach( sql_pfandverpackungen_verwendung( $lieferanten_id ) as $row ) {
  if( $row['aktiv'] or $row['n'] ) {
    $row['nummer'] = ( preg_match( '/^\s*(\d{5,6})\s/', $row['name'], $m ) ? $m[1] : '' );
    $gruppen[ preg_replace( '/\D/', '_', "{$row['wert']}_{$row['mwst']}" ) ][] = $row;
  }
}
$gruppen = array_filter( $gruppen, function( $g ) { return count( $g ) > 1; } );

// Erste mehrfach vorhandene Nummer suchen. Bleiben soll der zuletzt benutzte Eintrag, bei gleichem Datum der häufigere, dann der ältere:
$vorschlag = array();
foreach( $gruppen as $key => $g ) {
  $anzahl = array_count_values( array_filter( array_column( $g, 'nummer' ) ) );
  $nummer = array_search( true, array_map( function( $n ) { return $n > 1; }, $anzahl ), true );
  if( $nummer === false )
    continue;
  $doppelt = array_filter( $g, function( $row ) use( $nummer ) { return $row['nummer'] == $nummer; } );
  usort( $doppelt, function( $a, $b ) {
    return array( $b['aktiv'], $b['letzte'], $b['n'], $a['id'] ) <=> array( $a['aktiv'], $a['letzte'], $a['n'], $b['id'] );
  } );
  $vorschlag[$key] = array_column( $doppelt, 'id' );
}
$gruppen = array_intersect_key( $gruppen, $vorschlag ) + $gruppen;  // mit Vorschlag zuerst

if( ! $gruppen ) {
  open_div( '', '', 'Keine zwei Verpackungen haben gleichen Wert und gleiche MwSt.' );
  return;
}

?>
  <p>Alle Buchungen der angekreuzten Verpackungen werden auf die Verpackung umgebucht, die bleiben soll, auch in schon abgerechneten
  Bestellungen. Die angekreuzten werden danach deaktiviert. Beträge ändern sich dadurch nicht.</p>
  <p>Gleicher Wert heißt noch nicht gleiche Verpackung: vorausgewählt ist nur, was dieselbe Artikelnummer hat.</p>
<?php

foreach( $gruppen as $key => $g ) {
  $ids = adefault( $vorschlag, $key, array() );
  medskip();
  open_form( '', "action=zusammenfuehren,wert_mwst=$key" );
    echo "<h4>" . price_view( $g[0]['wert'], false, true, true, 4 ) . ' € mit ' . price_view( $g[0]['mwst'] ) . ' % MwSt'
         . ( $ids ? ': gleiche Artikelnummer' : '' ) . '</h4>';
    open_table( 'list greywhite' );
      foreach( array( 'bleibt', 'umbuchen', 'Bezeichnung', 'Buchungen', 'erste Lieferung', 'letzte Lieferung', 'geliefert', 'gutgeschrieben' ) as $titel )
        open_th( '', '', $titel );
      foreach( $g as $row ) {
        $id = $row['id'];
        $bleibt = ( $ids && $ids[0] == $id ? 'checked' : '' );
        $alt = ( in_array( $id, array_slice( $ids, 1 ) ) ? 'checked' : '' );
        open_tr();
          open_td( 'center', '', $row['aktiv'] ? "<input type='radio' name='ziel_$key' value='$id' autocomplete='off' $bleibt>" : '' );
          open_td( 'center', '', "<input type='checkbox' name='alt_{$key}[]' value='$id' autocomplete='off' $alt>" );
          open_td( '', '', $row['name'] . ( $row['aktiv'] ? '' : ' (deaktiviert)' ) );
          open_td( 'number', '', $row['n'] );
          open_td( '', '', $row['erste'] );
          open_td( '', '', $row['letzte'] );
          open_td( 'number', '', $row['voll'] );
          open_td( 'number', '', $row['leer'] );
      }
      if( ! $readonly ) {
        open_tr();
          open_td( 'right', "colspan='8'" );
            submission_button( 'Zusammenführen', true, 'Die angekreuzten Verpackungen umbuchen und deaktivieren?' );
      }
    close_table();
  close_form();
}

?>
