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

// rechnungsabgleich.php --- Rechnung des Lieferanten mit Liefermengen und Preisen einer Abrechnung vergleichen
//
// Gelesen und verglichen wird im Browser (js/rechnungsabgleich.js), die Datei wird nicht uebertragen. Geschrieben wird nur auf
// Knopfdruck, je Produkt ein Wert.

assert( $angemeldet ) or exit();

need_http_var( 'abrechnung_id', 'U', true );

$bestell_id_set = sql_abrechnung_set( $abrechnung_id );
need( $bestell_id_set, 'Abrechnung nicht gefunden' );
$editable = ( hat_dienst(4) and ! $readonly );
foreach( $bestell_id_set as $b_id ) {
  $status = sql_bestellung_status( $b_id );
  need( $status >= STATUS_VERTEILT, 'Bestellung ist noch nicht verteilt!' );
  if( $status != STATUS_VERTEILT )
    $editable = false;
}

setWikiHelpTopic( 'foodsoft:rechnungsabgleich' );
setWindowSubtitle( 'Rechnung mit Bestellung vergleichen' );

$bestellung = sql_bestellung( $abrechnung_id );

get_http_var( 'action', 'w', '' );
$editable or $action = '';

if( $action == 'aufnehmen' )
  action_lieferung_aufnehmen( $bestell_id_set );
if( $action == 'nummer' ) {
  need_http_var( 'message', '/^\d+_\d+$/' );
  list( $b_id, $p_id ) = explode( '_', $message );
  need( in_array( $b_id, $bestell_id_set ), 'Bestellung gehört nicht zu dieser Abrechnung' );
  if( $eintrag = sql_ausgeborgtes_zuruecksetzen( $b_id, $p_id ) ) {
    div_msg( 'ok', sql_produkt( array( 'produkt_id' => $p_id ) )['name'] . ": wird ab {$eintrag['zeitstart']} wieder unter {$eintrag['bestellnummer']} bestellt, Preis "
      . price_view( $eintrag['lieferpreis'] ) . " € je {$eintrag['liefereinheit']}." );
    // Bestellungen behalten den Preiseintrag, mit dem das Produkt aufgenommen wurde:
    foreach( mysql2array( doSql( "
      SELECT gesamtbestellungen.name FROM bestellvorschlaege
      JOIN gesamtbestellungen ON gesamtbestellungen.id = bestellvorschlaege.gesamtbestellung_id
      JOIN produktpreise ON produktpreise.id = bestellvorschlaege.produktpreise_id
      WHERE bestellvorschlaege.produkt_id = $p_id AND rechnungsstatus = " . STATUS_BESTELLEN . "
        AND produktpreise.bestellnummer != '{$eintrag['bestellnummer']}'
    " ) ) as $offen )
      div_msg( 'warn', "In der laufenden Bestellung {$offen['name']} steht noch die andere Nummer. Bitte dort den neuen Preiseintrag auswählen." );
  }
}
if( $action == 'uebernehmen' ) {
  need_http_var( 'art', 'w' );
  need_http_var( 'bestell_id', 'U' );
  need_http_var( 'produkt_id', 'U' );
  need_http_var( 'wert', 'f' );  // Preis netto bzw. Menge, je Liefereinheit
  need_http_var( 'alt', 'f' );   // was beim Klick angezeigt war
  need_http_var( 'stueck', 'u' ); // nur bei Preis: neue Stückzahl je Liefereinheit, 0: unverändert
  need( in_array( $bestell_id, $bestell_id_set ), 'Bestellung gehört nicht zu dieser Abrechnung' );
  $produkt = current( sql_bestellung_produkte( [ 'bestell_id' => $bestell_id, 'produkt_id' => $produkt_id ] ) );
  need( $produkt, 'Produkt gehört nicht zu dieser Bestellung' );
  $lv_faktor = $produkt['lv_faktor'];
  $jetzt = ( $art == 'preis' ) ? $produkt['lieferpreis'] : $produkt['liefermenge'] / $lv_faktor;
  if( abs( $jetzt - $alt ) > 0.0005 ) {
    div_msg( 'warn', "{$produkt['produkt_name']}: nichts geändert, denn der Wert in der Foodsoft ist inzwischen ein anderer." );
  } else switch( $art ) {
    case 'preis':
      $neu = sql_bestellung_lieferpreis_setzen( $bestell_id, $produkt_id, $wert, $stueck );
      div_msg( 'ok', "{$produkt['produkt_name']}: Preis auf " . (float) $wert
        . ( $stueck ? " und $stueck Stück je {$produkt['liefereinheit_anzeige']}" : '' ) . ' gesetzt ('
        . ( $neu ? 'neuer Preiseintrag ab Lieferdatum' : 'vorhandener Preiseintrag' ) . ').' );
      break;
    case 'menge':
      need( $wert > 0, 'keine gültige Menge' );
      sql_change_liefermenge( $bestell_id, $produkt_id, round( $wert * $lv_faktor, 3 ) );
      div_msg( 'ok', "{$produkt['produkt_name']}: Liefermenge auf " . (float) $wert . " × {$produkt['liefereinheit_anzeige']} gesetzt." );
      break;
    case 'null':
      nichtGeliefert( $bestell_id, $produkt_id );
      div_msg( 'ok', "{$produkt['produkt_name']}: Liefermenge und Zuteilungen auf 0 gesetzt." );
      break;
    default:
      error( 'unbekannte Übernahme' );
  }
}

?>
<style type='text/css'>
  #abgleich_ausgabe > * { margin:0.7em 0; }
  #abgleich_ausgabe .abweichend { background-color:#ffffa0; }
  #abgleich_ausgabe input.button { margin-left:1em; }
  #abgleich_ausgabe td input.button { display:block; margin:0.3em 0 0 0; }
  #abgleich_ausgabe textarea { display:block; width:50em; max-width:95%; }
  #abgleich_ausgabe label.haken { margin-right:1em; }
  @media print { .auswahl, #abgleich_ausgabe input, #abgleich_ausgabe label.haken { display:none !important; } }
</style>
<?php

echo '<h1>Rechnung vergleichen: ' . sql_lieferant_name( $bestellung['lieferanten_id'] ) . '</h1>';

if( $action == 'aufnehmen_formular' ) {
  formular_lieferung_aufnehmen( $bestell_id_set );
  medskip();
}

$js_produkte = array();
$js_bestellungen = array();
$links = '';
open_table( 'list' );
  open_tr();
    open_th( '', '', 'Bestellung' );
    open_th( '', '', 'Lieferung' );
    open_th( '', '', 'Korrigieren' );
foreach( $bestell_id_set as $b_id ) {
  $b = sql_bestellung( $b_id );
  $js_bestellungen[$b_id] = html_entity_decode( $b['name'], ENT_QUOTES, 'UTF-8' );
  open_tr();
    open_td( '', '', $b['name'] );
    open_td( '', '', $b['lieferdatum_trad'] );
    open_td( '', '', fc_link( 'lieferschein', "bestell_id=$b_id,class=href,text=zum Lieferschein..." ) . ' '
      . fc_link( 'verteilliste', "bestell_id=$b_id,class=href,text=zur Verteilliste..." ) );
  foreach( sql_bestellung_produkte( [ 'bestell_id' => $b_id ] ) as $p ) {
    $js_produkte[] = array(
      'id' => (int) $p['produkt_id']
    , 'bestell_id' => (int) $b_id
    , 'nummer' => $p['artikelnummer'] ? (string) $p['artikelnummer'] : ''
    , 'bestellnummer' => html_entity_decode( $p['bestellnummer'], ENT_QUOTES, 'UTF-8' )
    , 'name' => trim( html_entity_decode( $p['produkt_name'], ENT_QUOTES, 'UTF-8' ) )
    , 'menge' => $p['liefermenge'] / $p['lv_faktor']
    , 'verteilt' => ( $p['verteilmenge'] + $p['basarmenge'] + $p['muellmenge'] ) / $p['lv_faktor']
    , 'preis' => (float) $p['lieferpreis']
    , 'mwst' => (float) $p['mwst']
    , 'einheit' => $p['kan_liefereinheit']
    , 'mass' => (float) $p['kan_liefermult']
    , 'anzeige' => $p['liefereinheit_anzeige']
    , 'lv_faktor' => (float) $p['lv_faktor']
    , 'v_einheit' => $p['kan_verteileinheit']
    , 'v_mass' => (float) $p['kan_verteilmult']
    );
    $links .= "<span id='abgleich_{$b_id}_{$p['produkt_id']}'>" . fc_link( 'produktpreise', array(
      'produkt_id' => $p['produkt_id'], 'bestell_id' => $b_id, 'text' => trim( $p['produkt_name'] ), 'class' => 'href'
    ) ) . '</span>';
  }
}
close_table();
open_div( '', "style='display:none;'", $links );

$ausgeborgt = array();
foreach( $bestell_id_set as $b_id ) {
  foreach( sql_ausgeborgte_produkte( $b_id ) as $p )
    $ausgeborgt[] = array( 'bestell_id' => $b_id ) + $p;
}
if( $ausgeborgt ) {
  medskip();
  open_div( '', '', 'Unter einer anderen als der eigentlichen Artikelnummer bestellt, vermutlich für eine Ersatzlieferung:' );
  open_table( 'list' );
    open_tr();
      open_th( '', '', 'Produkt' );
      open_th( '', '', 'Artikelnummer' );
      open_th( '', '', 'zuletzt bestellt als' );
      if( $editable )
        open_th( '', '', 'nach dieser Lieferung' );
  foreach( $ausgeborgt as $p ) {
    open_tr();
      open_td( '', '', fc_link( 'produktpreise', array(
        'produkt_id' => $p['produkt_id'], 'bestell_id' => $p['bestell_id'], 'text' => $p['name'], 'class' => 'href' ) ) );
      open_td( 'number', '', $p['artikelnummer'] );
      open_td( 'number', '', $p['bestellnummer'] );
      if( $editable ) {
        open_td( '', '', fc_action( array( 'update' => 1, 'text' => "wieder {$p['artikelnummer']} bestellen" )
        , array( 'action' => 'nummer', 'message' => "{$p['bestell_id']}_{$p['produkt_id']}" ) )
          . ( $p['im_katalog'] ? '' : " <span class='small'>steht zurzeit nicht im Katalog</span>" ) );
      }
  }
  close_table();
}

medskip();
open_div( 'auswahl' );
  ?>
    <label>Rechnungsdatei (E-Rechnung als XML oder Terra-Rechnung als PDF):
      <input type='file' id='abgleich_datei' accept='.xml,.pdf,text/xml,application/xml,application/pdf' multiple></label>
    <div class='small'>Die Datei wird nur in deinem Browser gelesen, nicht hochgeladen oder gespeichert. In der Foodsoft ändert
      sich nur etwas, wenn du einen Wert mit seinem Knopf übernimmst.</div>
  <?php
close_div();
open_div( '', "id='abgleich_ausgabe'" );
close_div();

if( $editable ) {
  $uebernahme_form_id = open_form( '', 'action=uebernehmen,art=,bestell_id=,produkt_id=,wert=,alt=,stueck=0' );
  close_form();
  $aufnahme_form_id = open_form( '', 'action=aufnehmen_formular,ziel=,nummer=,name=,menge=,liefereinheit=,lieferpreis=,mwst=' );
  close_form();
}

$js_optionen = json_encode( array(
  'abrechnung_id' => (int) $abrechnung_id
, 'form_id' => $editable ? (int) $uebernahme_form_id : 0
, 'aufnahme_form_id' => $editable ? (int) $aufnahme_form_id : 0
, 'bestellungen' => (object) $js_bestellungen
, 'produkte' => $js_produkte
, 'adressen' => array(
    'worker' => $foodsoftdir . '/' . mit_version( 'js/terra_worker.js' )
  , 'terra' => $foodsoftdir . '/' . mit_version( 'js/terra.js' )
  , 'pdf' => $foodsoftdir . '/' . mit_version( 'js/lib/pdfjs/pdf.min.js' )
  , 'pdfworker' => $foodsoftdir . '/' . mit_version( 'js/lib/pdfjs/pdf.worker.min.js' )
  )
), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE );
foreach( array( 'js/erechnung.js', 'js/terra_lesen.js', 'js/rechnungsabgleich.js' ) as $datei ) {
  ?> <script type='text/javascript' src='<?php echo $foodsoftdir . '/' . mit_version( $datei ); ?>'></script> <?php
}
open_javascript( "
  var abgleich_optionen = $js_optionen;
  abgleich_optionen.auswahl = document.getElementById( 'abgleich_datei' );
  abgleich_optionen.ausgabe = document.getElementById( 'abgleich_ausgabe' );
  Rechnungsabgleich.starten( abgleich_optionen );
" );

?>
