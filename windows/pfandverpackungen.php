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

setWikiHelpTopic( 'foodsoft:pfandzettel' );
setWindowSubtitle( 'Pfandzettel Lieferant' );

$editable = ( hat_dienst(4) and ! $readonly );

get_http_var( 'abrechnung_id', 'u', 0, true );
if( $abrechnung_id ) {
  $bestell_id_set = sql_abrechnung_set( $abrechnung_id );
  $bestell_id_count = count( $bestell_id_set );
}

if( $abrechnung_id ) {
  $lieferanten_id = sql_bestellung_lieferant_id( $abrechnung_id );
  $lieferant_name = sql_lieferant_name( $lieferanten_id );
} else {
  get_http_var( 'lieferanten_id', 'u', 0, true );
}

get_http_var( 'optionen', 'u', 0, true );


//////////////////////////////////
//  menu und auswahl lieferanten:
//

open_table( 'layout hfill' );
  open_td();
    open_table( 'menu' );
        open_th('', '', 'Optionen');
      if( $lieferanten_id) {
        open_tr();
          open_td('', '',  fc_link( 'edit_verpackung',
                            "class=bigbutton,title=Neue Pfandverpackung erfassen,text=Neue Verpackung,lieferanten_id=$lieferanten_id" ) );
        if( $editable ) {
          open_tr();
            open_td('', '',  fc_link( 'pfand_dubletten', "lieferanten_id=$lieferanten_id" ) );
        }
      }
    close_table();
  open_td('floatright');
    if( $abrechnung_id ) {
      if( $bestell_id_count > 1 ) {
        echo "<h3>Pfandabrechnung: $bestell_id_count zusammengefasste Bestellungen:</h3>";
        abrechnung_overview( $abrechnung_id );
      } else {
        echo "<h3>Pfandabrechnung: Bestellung" . fc_link( 'abrechnung', array(
                 'abrechnung_id' => $abrechnung_id, 'class' => 'href'
               , 'text' => sql_bestellung_name( $abrechnung_id )
             ) ) . "</h3>";
      }
    } else {
      ?> <h3>Pfandverpackungen</h3> <?php
      auswahl_lieferant( $lieferanten_id );
   }
close_table();
medskip();

// ab hier muss ein Lieferant ausgewaehlt sein, sonst Ende:
//
if( ! $lieferanten_id )
  return;

$lieferant_name = sql_lieferant_name( $lieferanten_id );


//////////////////////////
// aktionen verarbeiten:
//

get_http_var('action','w','');
$editable or $action = '';

// Nach der Abrechnung ist der Pfandzettel nur noch Ansicht; Stammdaten und Reihenfolge lassen sich beim Lieferanten aendern:
$abgerechnet = ( $abrechnung_id && ( sql_bestellung_status( $abrechnung_id ) >= STATUS_ABGERECHNET ) );
// vor allen Schreibzugriffen pruefen, falls das Formular beim Abrechnen noch offen war:
need( ! ( $abgerechnet and $action == 'save' ), 'Pfandzuordnung nicht mehr möglich: Bestellung ist abgerechnet!' );

if( $abrechnung_id and ( $action == 'save' ) ) {
  // aus der Rechnung uebernommene neue Verpackungen; erst alles pruefen, dann schreiben:
  $neue = array();
  if( get_http_var( 'neu_name[]', 'H' ) ) {
    need_http_var( 'neu_nummer[]', 'H' );
    need_http_var( 'neu_wert[]', 'f' );
    need_http_var( 'neu_mwst[]', 'f' );
    need_http_var( 'neu_voll[]', 'u' );
    need_http_var( 'neu_leer[]', 'u' );
    foreach( $neu_name as $i => $name ) {
      need( trim( $name ) !== '', 'Die neue Verpackung muss eine Bezeichnung haben!' );
      need( isset( $neu_nummer[$i], $neu_wert[$i], $neu_mwst[$i], $neu_voll[$i], $neu_leer[$i] ), 'Angaben zur neuen Verpackung unvollständig' );
      $neue[] = array( trim( $neu_nummer[$i] ), trim( $name ), $neu_wert[$i], $neu_mwst[$i], $neu_voll[$i], $neu_leer[$i] );
    }
  }
  foreach( sql_lieferantenpfand( $lieferanten_id, $abrechnung_id ) as $row ) {
    $id = $row['verpackung_id'];
    if( get_http_var( "name_$id", 'H' ) and trim( ${"name_$id"} ) !== '' and ${"name_$id"} !== $row['name'] ) {
      sql_update( 'pfandverpackungen', $id, array( 'name' => trim( ${"name_$id"} ) ) );
      logger( "Pfandverpackung $id umbenannt: {$row['name']} -> " . ${"name_$id"} );
    }
    if( get_http_var( "nummer_$id", 'H' ) and trim( ${"nummer_$id"} ) !== '' and $row['artikelnummer'] === '' ) {
      sql_update( 'pfandverpackungen', $id, array( 'artikelnummer' => trim( ${"nummer_$id"} ) ) );
      logger( "Pfandverpackung $id ({$row['name']}): Artikelnummer " . ${"nummer_$id"} . ' eingetragen' );
    }
    if( get_http_var( "anzahl_voll_$id", 'u' ) and get_http_var( "anzahl_leer_$id", 'u' ) ) {
      sql_pfandzuordnung_lieferant( $abrechnung_id, $id, ${"anzahl_voll_$id"}, ${"anzahl_leer_$id"} );
    }
  }
  foreach( $neue as list( $nummer, $name, $wert, $mwst, $voll, $leer ) ) {
    $id = sql_insert_pfandverpackung( array(
      'artikelnummer' => $nummer, 'name' => $name, 'wert' => $wert, 'mwst' => $mwst, 'lieferanten_id' => $lieferanten_id
    ) );
    logger( "Pfandverpackung $id angelegt: $nummer $name" );
    sql_pfandzuordnung_lieferant( $abrechnung_id, $id, $voll, $leer );
  }
}
if( $action == 'delete' ) {
  need_http_var( 'delete_id', 'U' );
  need( in_array( $delete_id, array_column( sql_lieferantenpfand( $lieferanten_id ), 'verpackung_id' ) ), 'Pfandverpackung gehört zu einem anderen Lieferanten!' );
  sql_delete_pfandverpackung( $delete_id );
}
if( $action == 'save' ) {
  // eigene Reihenfolge, nur wenn etwas verschoben wurde; neue Verpackungen kommen ans Ende:
  if( get_http_var( 'reihenfolge', '/^\d+(,\d+)*$/' ) )
    sql_pfandverpackungen_reihenfolge( $lieferanten_id, explode( ',', $reihenfolge ) );
}

/////////////////////////////
// Pfandzettel anzeigen:
//

// Terra-Rechnung (PDF) im Browser lesen und das Formular vorausfuellen; gespeichert wird wie sonst von Hand:
//
$vorfuellen = ( $abrechnung_id && $editable && ( stripos( $lieferant_name, 'terra' ) !== false )
                && ! $abgerechnet );
if( $vorfuellen ) {
  ?>
    <style type='text/css'>
      input.vorgefuellt { background-color:#ffffa0; }
      #pfand_ausgabe > * { margin:0.5em 0; }
    </style>
    <div>
      <label>Pfand aus Terra-Rechnung vorausfüllen (PDF):
        <input type='file' id='pfand_rechnung' accept='.pdf,application/pdf' multiple></label>
      <div class='small'>Die Datei wird nur in deinem Browser gelesen, nicht hochgeladen oder gespeichert.</div>
    </div>
    <div id='pfand_ausgabe'></div>
  <?php
  medskip();
}

$pfand_form_id = 0;
$formular = ( $editable && ! $abgerechnet );
if( $abgerechnet )
  open_div( 'kommentar', '', 'Die Bestellung ist abgerechnet, die Mengen lassen sich nicht mehr ändern.' );
if( $formular ) {
  $pfand_form_id = open_form( '', 'action=save' );
  hidden_input( 'reihenfolge', '', "id='pfand_reihenfolge'" );
}

$verpackungen = sql_lieferantenpfand( $lieferanten_id, $abrechnung_id );
// Loeschen nur in der Uebersicht des Lieferanten, im Pfandzettel gingen dabei eingetippte Mengen verloren:
$loeschbar = ( ( $editable && ! $abrechnung_id ) ? sql_pfandverpackungen_unbenutzt( $lieferanten_id ) : array() );

// Deaktivierte ohne Mengen stehen in der Tabelle, sind aber ausgeblendet:
// Pos. ist der Platz in der eigenen Reihenfolge, angezeigt wird zunächst nach Artikelnummer (Einträge ohne Nummer danach).
$verborgen = 0;
$pos = 0;
// Summen je Artikelnummer ueber alle Preise: Kisten werden zum alten Wert geliefert und zum neuen gutgeschrieben.
$artikel = array();
$summenspalten = array( 'pfand_voll_anzahl', 'pfand_voll_netto_soll', 'pfand_voll_brutto_soll'
                      , 'pfand_leer_anzahl', 'pfand_leer_netto_soll', 'pfand_leer_brutto_soll' );
foreach( $verpackungen as & $row ) {
  // Anzahlen kommen als Text, "0.0" waere wahr:
  $row['verborgen'] = ( ! $row['aktiv'] and $row['pfand_voll_anzahl'] == 0 and $row['pfand_leer_anzahl'] == 0 );
  if( ( $nummer = $row['artikelnummer'] ) !== '' ) {
    isset( $artikel[$nummer] ) or $artikel[$nummer] = array( 'preise' => 0 ) + array_fill_keys( $summenspalten, 0 );
    foreach( $summenspalten as $s )
      $artikel[$nummer][$s] += $row[$s];
    $artikel[$nummer]['preise'] += ( $row['verborgen'] ? 0 : 1 );
  }
  $row['pos'] = ( $row['verborgen'] ? '' : ++$pos );
  $verborgen += ( $row['verborgen'] ? 1 : 0 );
}
unset( $row );
// stabil, bei Gleichstand bleibt also die eigene Reihenfolge:
usort( $verpackungen, function( $a, $b ) {
  return ( $a['artikelnummer'] === '' ) <=> ( $b['artikelnummer'] === '' ) ?: strnatcasecmp( $a['artikelnummer'], $b['artikelnummer'] );
} );
if( $verborgen ) {
  ?>
    <style type='text/css'>
      #pfand_tabelle:not(.alle) tr.pfand_verborgen { display:none; }
    </style>
    <label><input type='checkbox' class='checkbox' autocomplete='off'
      onclick="document.getElementById( 'pfand_tabelle' ).classList.toggle( 'alle', this.checked );">
      auch deaktivierte Verpackungen zeigen (<?php echo $verborgen; ?>)</label>
  <?php
}

open_table( 'list greywhite', "id='pfand_tabelle'" );
  open_th( '', "data-sortierung='pos'", 'Pos.' );
  open_th( '', "data-sortierung='nummer'", 'Art.-Nr.' );
  open_th( '', "data-sortierung='name'", 'Bezeichnung' );
  open_th( '', "data-sortierung='wert'", 'Einzelwert' );
  open_th( '', '', 'MWSt' );
  open_th( '', '', 'geliefert' );
  open_th( '', '', 'Netto' );
  open_th( '', '', 'Brutto' );
  open_th( '', '', 'gutgeschrieben' );
  open_th( '', '', 'Netto' );
  open_th( '', '', 'Brutto' );
  open_th( '', '', 'Bestand' );
  open_th( '', '', 'Netto' );
  open_th( '', '', 'Brutto' );
  if( $editable )
    open_th( '', '', 'Aktionen' );

$summe_voll_anzahl = 0;
$summe_voll_netto = 0;
$summe_voll_brutto = 0;
$summe_leer_anzahl = 0;
$summe_leer_netto = 0;
$summe_leer_brutto = 0;

foreach( $verpackungen as $row ) {
  $verpackung_id = $row['verpackung_id'];
  open_tr( 'pfand_zeile' . ( $row['verborgen'] ? ' pfand_verborgen' : '' )
         , "data-id='$verpackung_id' data-pos='{$row['pos']}' data-nummer='{$row['artikelnummer']}' data-name='{$row['name']}' data-wert='{$row['wert']}'" );
    if( $formular and $row['pos'] )
      open_td( 'number', '', "<input type='text' class='int number pfand_pos' size='3' value='{$row['pos']}' autocomplete='off' title='verschieben nach Pos. ...'>" );
    else
      open_td( 'number', '', $row['pos'] );
    open_td( '', "id='pfand_nummer_$verpackung_id'", $row['artikelnummer'] );
    open_td( $row['aktiv'] ? '' : 'inactive', "id='pfand_name_$verpackung_id'" . ( $row['aktiv'] ? '' : " title='deaktiviert'" ), $row['name'] );
    open_td( 'number', '', price_view( $row['wert'], false, true, true, 4 ) );
    open_td( 'number', '', price_view( $row['mwst'] ) );

    open_td( 'number', '', int_view( $row['pfand_voll_anzahl'], ( ($formular and $abrechnung_id) ? "anzahl_voll_$verpackung_id" : false ) ) );
    open_td( 'number', '', price_view( $row['pfand_voll_netto_soll'] ) );
    open_td( 'number', '', price_view( $row['pfand_voll_brutto_soll'] ) );

    open_td( 'number', '', int_view( $row['pfand_leer_anzahl'], ( ($formular and $abrechnung_id) ? "anzahl_leer_$verpackung_id" : false ) ) );
    open_td( 'number', '', price_view( $row['pfand_leer_netto_soll'] ) );
    open_td( 'number', '', price_view( $row['pfand_leer_brutto_soll'] ) );

    open_td( 'number', '', int_view( $row['pfand_voll_anzahl'] - $row['pfand_leer_anzahl'] ) );
    open_td( 'number', '', price_view( $row['pfand_voll_netto_soll'] + $row['pfand_leer_netto_soll'] ) );
    open_td( 'number', '', price_view( $row['pfand_voll_brutto_soll'] + $row['pfand_leer_brutto_soll'] ) );

    if( $editable ) {
      open_td();
        echo fc_link( 'edit_verpackung', "verpackung_id=$verpackung_id" );
        if( in_array( $verpackung_id, $loeschbar ) ) {
          // der Name steht in JavaScript in einer Adresse, also nur unverfaengliche Zeichen:
          $name = preg_replace( '/[^\p{L}\p{N} .,()\/-]/u', '', html_entity_decode( $row['name'], ENT_QUOTES, 'UTF-8' ) );
          echo fc_action( array( 'class' => 'drop', 'text' => '', 'title' => 'Nie benutzte Verpackung löschen'
                               , 'confirm' => "Soll die Verpackung $name wirklich GELÖSCHT werden?" )
                        , array( 'action' => 'delete', 'delete_id' => $verpackung_id ) );
        }
    }

  $summe_voll_anzahl += $row['pfand_voll_anzahl'];
  $summe_voll_netto += $row['pfand_voll_netto_soll'];
  $summe_voll_brutto += $row['pfand_voll_brutto_soll'];
  $summe_leer_anzahl += $row['pfand_leer_anzahl'];
  $summe_leer_netto += $row['pfand_leer_netto_soll'];
  $summe_leer_brutto += $row['pfand_leer_brutto_soll'];
}

// Artikel mit mehreren Preisen: Summenzeile, js/pfand_tabelle.js setzt sie unter die Preise des Artikels
//
if( ! $abrechnung_id ) {
  foreach( $artikel as $nummer => $row ) {
    if( $row['preise'] < 2 )
      continue;
    open_tr( 'pfand_artikel', "data-nummer='$nummer' style='display:none;'" );
      open_td();
      open_td( 'italic', '', $nummer );
      open_td( 'italic', "colspan='3'", 'Artikelsummen:' );
      open_td( 'italic number', '', int_view( $row['pfand_voll_anzahl'] ) );
      open_td( 'italic number', '', price_view( $row['pfand_voll_netto_soll'] ) );
      open_td( 'italic number', '', price_view( $row['pfand_voll_brutto_soll'] ) );
      open_td( 'italic number', '', int_view( $row['pfand_leer_anzahl'] ) );
      open_td( 'italic number', '', price_view( $row['pfand_leer_netto_soll'] ) );
      open_td( 'italic number', '', price_view( $row['pfand_leer_brutto_soll'] ) );
      open_td( 'italic number', '', int_view( $row['pfand_voll_anzahl'] - $row['pfand_leer_anzahl'] ) );
      open_td( 'italic number', '', price_view( $row['pfand_voll_netto_soll'] + $row['pfand_leer_netto_soll'] ) );
      open_td( 'italic number', '', price_view( $row['pfand_voll_brutto_soll'] + $row['pfand_leer_brutto_soll'] ) );
      if( $editable ) open_td();
  }
}

// zwischensummen nach MWSt-Saetzen ausgeben (erleichtert Abgleich mit Terra-Rechnungen):
//
if( $abrechnung_id ) {
  foreach( sql_lieferantenpfand( $lieferanten_id, $abrechnung_id, 'mwst' ) as $row ) {
    open_tr('summe');
      open_td( '', "colspan='5'", "Teilsumme {$row['mwst']}%:" );

      open_td( 'number', '', int_view( $row['pfand_voll_anzahl'] ) );
      open_td( 'number', '', price_view( $row['pfand_voll_netto_soll'] ) );
      open_td( 'number', '', price_view( $row['pfand_voll_brutto_soll'] ) );

      open_td( 'number', '', int_view( $row['pfand_leer_anzahl'] ) );
      open_td( 'number', '', price_view( $row['pfand_leer_netto_soll'] ) );
      open_td( 'number', '', price_view( $row['pfand_leer_brutto_soll'] ) );

      open_td( 'number', '', int_view( $row['pfand_voll_anzahl'] - $row['pfand_leer_anzahl'] ) );
      open_td( 'number', '', price_view( $row['pfand_voll_netto_soll'] + $row['pfand_leer_netto_soll'] ) );
      open_td( 'number', '', price_view( $row['pfand_voll_brutto_soll'] + $row['pfand_leer_brutto_soll'] ) );

      if( $editable) open_td();
  }
}

open_tr('summe');
  open_td( '', "colspan='5'", "Summe:" );

    open_td( 'number', '', int_view( $summe_voll_anzahl ) );
    open_td( 'number', '', price_view( $summe_voll_netto ) );
    open_td( 'number', '', price_view( $summe_voll_brutto ) );

    open_td( 'number', '', int_view( $summe_leer_anzahl ) );
    open_td( 'number', '', price_view( $summe_leer_netto ) );
    open_td( 'number', '', price_view( $summe_leer_brutto ) );

    open_td( 'number', '', int_view( $summe_voll_anzahl - $summe_leer_anzahl ) );
    open_td( 'number', '', price_view( $summe_voll_netto + $summe_leer_netto ) );
    open_td( 'number', '', price_view( $summe_voll_brutto + $summe_leer_brutto ) );

    if( $editable) open_td();

close_table();

if( $formular ) {
  floating_submission_button();
  close_form();
}

?> <script type='text/javascript' src='<?php echo $foodsoftdir . '/' . mit_version( 'js/pfand_tabelle.js' ); ?>'></script> <?php
open_javascript( "
  PfandTabelle.starten( {
    tabelle: document.getElementById( 'pfand_tabelle' )
  , form_id: $pfand_form_id
  , feld: document.getElementById( 'pfand_reihenfolge' )
  , merkname: 'pfand_sortierung_$lieferanten_id'
  } );
" );

if( $vorfuellen ) {
  $js_verpackungen = array();
  foreach( $verpackungen as $row ) {
    $js_verpackungen[] = array(
      'id' => (int) $row['verpackung_id']
    , 'nummer' => html_entity_decode( $row['artikelnummer'], ENT_QUOTES, 'UTF-8' )
    , 'name' => html_entity_decode( $row['name'], ENT_QUOTES, 'UTF-8' )
    , 'wert' => (float) $row['wert']
    , 'mwst' => (float) $row['mwst']
    , 'aktiv' => (bool) $row['aktiv']
    );
  }
  $lieferungen = array();
  foreach( $bestell_id_set as $id ) {
    $lieferungen[] = substr( sql_bestellung( $id )['lieferung'], 0, 10 );
  }
  $js_optionen = json_encode( array(
    'form_id' => $pfand_form_id
  , 'abrechnung_id' => (int) $abrechnung_id
  , 'verpackungen' => $js_verpackungen
  , 'lieferungen' => array_values( array_unique( $lieferungen ) )
  , 'adressen' => array(
      'worker' => $foodsoftdir . '/' . mit_version( 'js/terra_worker.js' )
    , 'terra' => $foodsoftdir . '/' . mit_version( 'js/terra.js' )
    , 'pdf' => $foodsoftdir . '/' . mit_version( 'js/lib/pdfjs/pdf.min.js' )
    , 'pdfworker' => $foodsoftdir . '/' . mit_version( 'js/lib/pdfjs/pdf.worker.min.js' )
    )
  ), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE );
  ?>
    <script type='text/javascript' src='<?php echo $foodsoftdir . '/' . mit_version( 'js/terra_lesen.js' ); ?>'></script>
    <script type='text/javascript' src='<?php echo $foodsoftdir . '/' . mit_version( 'js/pfand_vorfuellen.js' ); ?>'></script>
  <?php
  open_javascript( "
    var pfand_optionen = $js_optionen;
    pfand_optionen.auswahl = document.getElementById( 'pfand_rechnung' );
    pfand_optionen.ausgabe = document.getElementById( 'pfand_ausgabe' );
    PfandVorfuellen.starten( pfand_optionen );
  " );
}

?>
