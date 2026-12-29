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

setWikiHelpTopic( 'foodsoft:pfandverpackungen' );

get_http_var( 'verpackung_id', 'u', 0, true );
get_http_var( 'vorgaenger_id', 'u', 0, true );  // neuer Preis fuer diese Verpackung
$vorgaenger = false;
$gesperrt = 0;
if( $verpackung_id ) {
  $row = sql_select_single_row( "SELECT * FROM pfandverpackungen WHERE id=$verpackung_id" );
  setWindowSubtitle( 'Pfandverpackung - Daten' );
  $lieferanten_id = $row['lieferanten_id'];
  $gesperrt = sql_pfandverpackung_abgerechnet( $verpackung_id );
} else if( $vorgaenger_id ) {
  $vorgaenger = sql_select_single_row( "SELECT * FROM pfandverpackungen WHERE id=$vorgaenger_id" );
  setWindowSubtitle( 'Neuer Preis für Pfandverpackung' );
  $lieferanten_id = $vorgaenger['lieferanten_id'];
  $row = array( 'aktiv' => 1 ) + $vorgaenger;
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
get_http_var( 'alt_deaktivieren', 'u', 0 );
$editable or $action  = '';

if( $action == 'delete' and $verpackung_id ) {
  sql_delete_pfandverpackung( $verpackung_id );
  open_div( 'ok', '', 'Verpackung gelöscht: ' . $row['name'] );
  medskip();
  close_button();
  return;
}

$gleicher_preis = function( $alt ) use( $wert, $mwst ) {
  return abs( $alt['wert'] - $wert ) < 0.00005 && abs( $alt['mwst'] - $mwst ) < 0.005;
};

if( $action == 'save' ) {
  $values = array(
    'artikelnummer' => $artikelnummer
  , 'name' => $name
  , 'aktiv' => ( $aktiv ? 1 : 0 )
  );
  if( ! $gesperrt ) {
    $values['wert'] = $wert;
    $values['mwst'] = $mwst;
  }

  if( ! $name ) $problems .= "<div class='warn'>Die neue Verpackung muss eine Bezeichnung haben!</div>";

  if( strlen( $artikelnummer ) > 20 ) $problems .= "<div class='warn'>Die Artikelnummer ist zu lang!</div>";

  if( $gesperrt and ! $gleicher_preis( $row ) )
    $problems .= "<div class='warn'>Wert und MwSt sind gesperrt, denn die Verpackung kommt in abgerechneten Bestellungen vor. Bitte einen neuen Preis anlegen!</div>";

  if( $vorgaenger and $gleicher_preis( $vorgaenger ) )
    $problems .= "<div class='warn'>Wert und MwSt sind dieselben wie bisher!</div>";

  // Wenn keine Fehler, dann einfügen...
  global $db_handle;
  if( ! $problems ) {
    if( $verpackung_id ) {
      if( sql_update( 'pfandverpackungen', $verpackung_id, $values ) ) {
        $msg .= "<div class='ok'>&Auml;nderungen gespeichert</div>";
      } else {
        $problems .= "<div class='warn'>Änderung fehlgeschlagen: " . mysqli_error( $db_handle ) . '</div>';
      }
    } else {
      if( ( $verpackung_id = sql_insert_pfandverpackung( $values + array( 'lieferanten_id' => $lieferanten_id ) ) ) ) {
        $self_fields['verpackung_id'] = $verpackung_id;
        $msg .= "<div class='ok'>Verpackung erfolgreich eingetragen:</div>";
        if( $vorgaenger ) {
          logger( "Pfandverpackung $verpackung_id angelegt: neuer Preis für $vorgaenger_id" );
          if( $alt_deaktivieren ) {
            sql_update( 'pfandverpackungen', $vorgaenger_id, array( 'aktiv' => 0 ) );
            $msg .= "<div class='ok'>Der Eintrag mit dem alten Preis ist deaktiviert.</div>";
          }
          unset( $self_fields['vorgaenger_id'] );
          $vorgaenger = false;
        }
      } else {
        $problems .= "<div class='warn'>Eintrag fehlgeschlagen: " .mysqli_error( $db_handle ). "</div>";
      }
    }
  }
}

if( $gesperrt ) {  // auch nach einem abgelehnten Versuch die gueltigen Werte zeigen
  $wert = $row['wert'];
  $mwst = $row['mwst'];
}

open_form( '', 'action=save' );
  open_fieldset( 'small_form', '', ( $verpackung_id ? 'Stammdaten Verpackung' : ( $vorgaenger ? 'Neuer Preis' : 'Neue Verpackung' ) ) );
    echo $msg . $problems;
    open_table('small_form hfill');
      form_row_lieferant( 'Lieferant:', false, $lieferanten_id );
      form_row_text( 'Artikelnummer:', 'artikelnummer', 10, $artikelnummer );
      form_row_text( 'Bezeichnung:', 'name', 30, $name );
      if( $vorgaenger ) {
        open_tr();
          open_td( 'label', '', 'bisher:' );
          open_td( 'kbd', '', price_view( $vorgaenger['wert'], false, true, true, 4 ) . ' mit ' . price_view( $vorgaenger['mwst'] ) . ' % MwSt' );
      }
      form_row_betrag( 'Wert:', ( $gesperrt ? false : 'wert' ), $wert, 4 );
      form_row_betrag( 'MWSt:', ( $gesperrt ? false : 'mwst' ), $mwst );
      open_tr();
        open_td( 'label', '', 'aktiv:' );
        open_td( 'kbd', "title='Deaktivierte Verpackungen erscheinen im Pfandzettel nur, wenn dort Mengen eingetragen sind'" );
          echo "<input type='checkbox' name='aktiv' value='1'" . ( $aktiv ? ' checked' : '' ) . ( $editable ? " $input_event_handlers" : ' disabled' ) . '>';
      if( $vorgaenger ) {
        open_tr();
          open_td( 'label', '', 'alter Preis:' );
          open_td( 'kbd' );
            echo "<label><input type='checkbox' name='alt_deaktivieren' value='1'" . ( $alt_deaktivieren ? ' checked' : '' )
                 . "> wird nicht mehr gebraucht, deaktivieren</label>";
      }
      open_tr();
        open_td('right smallskip', "colspan='2'");
          if( $editable ) {
            reset_button(); submission_button();
          } else {
            close_button();
          }
    close_table();

    if( $gesperrt )
      open_div( 'kommentar', '', "Wert und MwSt sind gesperrt: Die Verpackung kommt in $gesperrt abgerechneten Bestellungen vor, deren Beträge sich sonst ändern würden." );
    if( $vorgaenger and $vorgaenger['artikelnummer'] === '' )
      open_div( 'kommentar', '', 'Gemeinsame Artikelsummen gibt es nur bei gleicher Artikelnummer. Hat der Lieferant keine, genügt eine beliebige Kennung, die bei beiden Einträgen steht.' );
    if( $vorgaenger )
      open_div( 'kommentar', '', 'Kommen auf Rechnungen noch beide Preise vor, den alten Eintrag aktiv lassen.' );

    if( $verpackung_id and $editable ) {
      open_div( 'smallskip' );
        echo fc_link( 'edit_verpackung', "vorgaenger_id=$verpackung_id,class=button,text=Neuer Preis...,title=Weiteren Preis für denselben Artikel anlegen" );
        if( sql_pfandverpackung_loeschbar( $verpackung_id ) ) {
          qquad();
          echo fc_action( array( 'class' => 'drop', 'text' => 'Löschen', 'title' => 'Nie benutzte Verpackung löschen'
                               , 'confirm' => 'Soll die Verpackung wirklich GELÖSCHT werden?' )
                        , array( 'action' => 'delete' ) );
        }
      close_div();
    }

  close_fieldset();
close_form();

?>
