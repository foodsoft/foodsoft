<?php
// foodsoft: Order system for Food-Coops
// Copyright (C) 2024  Tilman Vogel <tilman.vogel@web.de>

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

assert( $angemeldet ) or exit();

$editable = ( hat_dienst(4) and ! $readonly );

$msg = "";
$problems = "";
$done = "";

setWikiHelpTopic( 'foodsoft:pfandverpackungen' );

get_http_var( 'verpackung_id', 'u', 0, true );
if( $verpackung_id ) {
  $row = sql_select_single_row( "SELECT * FROM pfandverpackungen WHERE id=$verpackung_id" );
  setWindowSubtitle( 'Pfandverpackung - Daten' );
  $lieferanten_id = $row['lieferanten_id'];
} else {
  need_http_var( 'lieferanten_id', 'u', true );
  setWindowSubtitle( 'Neue Pfandverpackung eintragen' );
  $row = array( 'artikelnummer' => '', 'name' => '', 'wert' => 0.00, 'mwst' => 7.00, 'aktiv' => 1 );
}
$lieferant_name = sql_lieferant_name( $lieferanten_id );

get_http_var('artikelnummer','H',$row);
$artikelnummer = trim( $artikelnummer );
get_http_var('name','H',$row);
get_http_var('wert','f',$row);
get_http_var('mwst','f',$row);

get_http_var( 'action', 'w', '' );
get_http_var( 'aktiv', 'u', $action == 'save' ? 0 : $row );
$editable or $action  = '';
if( $action == 'save' ) {
  $values = array(
    'artikelnummer' => $artikelnummer
  , 'name' => $name
  , 'wert' => $wert
  , 'mwst' => $mwst
  , 'aktiv' => ( $aktiv ? 1 : 0 )
  , 'lieferanten_id' => $lieferanten_id
  );

  if( ! $name ) $problems .= "<div class='warn'>Die neue Verpackung muss eine Bezeichnung haben!</div>";

  if( strlen( $artikelnummer ) > 20 ) $problems .= "<div class='warn'>Die Artikelnummer ist zu lang!</div>";

  // Wenn keine Fehler, dann einfügen...
  global $db_handle;
  if( ! $problems ) {
    if( $verpackung_id ) {
      if( sql_update( 'pfandverpackungen', $verpackung_id, $values ) ) {
        $msg .= "<div class='ok'>&Auml;nderungen gespeichert</div>";
        $done = true;
      } else {
        $problems .= "<div class='warn'>Änderung fehlgeschlagen: " . mysqli_error( $db_handle ) . '</div>';
      }
    } else {
      if( ( $verpackung_id = sql_insert( 'pfandverpackungen', $values ) ) ) {
        $self_fields['verpackung_id'] = $verpackung_id;
        sql_update( 'pfandverpackungen', $verpackung_id, array( 'sort_id' => $verpackung_id ) );
        $msg .= "<div class='ok'>Verpackung erfolgreich eingetragen:</div>";
        $done = true;
      } else {
        $problems .= "<div class='warn'>Eintrag fehlgeschlagen: " .mysqli_error( $db_handle ). "</div>";
      }
    }
  }
}

open_form( '', 'action=save' );
  open_fieldset( 'small_form', '', ( $verpackung_id ? 'Stammdaten Verpackung' : 'Neue Verpackung' ) );
    echo $msg . $problems;
    open_table('small_form hfill');
      form_row_lieferant( 'Lieferant:', false, $lieferanten_id );
      form_row_text( 'Artikelnummer:', 'artikelnummer', 10, $artikelnummer );
      form_row_text( 'Bezeichnung:', 'name', 30, $name );
      form_row_betrag( 'Wert:', 'wert', $wert, 4 );
      form_row_betrag( 'MWSt:', 'mwst', $mwst );
      open_tr();
        open_td( 'label', '', 'aktiv:' );
        open_td( 'kbd', "title='Deaktivierte Verpackungen erscheinen im Pfandzettel nur, wenn dort Mengen eingetragen sind'" );
          echo "<input type='checkbox' name='aktiv' value='1'" . ( $aktiv ? ' checked' : '' ) . ( $editable ? " $input_event_handlers" : ' disabled' ) . '>';
      open_tr();
        open_td('right smallskip', "colspan='2'");
          if( $editable ) {
            reset_button(); submission_button();
          } else {
            close_button();
          }
    close_table();

    if( $verpackung_id and $editable and ! $done )
      open_div( 'kommentar', '', "Hinweis: Änderungen (Preis, MWSt) wirken sich auch rückwirkend auch auf alte Abrechnungen aus!" );

  close_fieldset();
close_form();

?>
