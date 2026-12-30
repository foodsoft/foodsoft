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
nur_fuer_dienst(4);

need_http_var( 'abrechnung_id', 'U', true );

get_http_var( 'action', 'w', '' );
if( $action == 'zusammenfassen' && ! $readonly ) {
  need_http_var( 'message', 'U' );         // die andere Abrechnung
  need_http_var( 'wieder_oeffnen', 'u' );  // 1: sie war beim Klick als abgerechnet angezeigt
  sql_abrechnungen_zusammenfassen( $abrechnung_id, $message, $wieder_oeffnen );
  div_msg( 'ok', 'Zusammengefasst. Verglichen wird jetzt mit allen Bestellungen dieser Abrechnung.' );
  $action = 'rechnungsnummer';
}
// Namen gelten fuer alle Rechnungen des Lieferanten, deshalb auch bei abgeschlossener Abrechnung:
$namen_editable = ! $readonly;
if( $action == 'namen' && $namen_editable ) {
  need_http_var( 'zuordnungen', 'R' );
  sql_lieferanten_produktnamen_merken( sql_bestellung_lieferant_id( $abrechnung_id ), json_decode( $zuordnungen, true ) );
  div_msg( 'ok', 'Zuordnung gemerkt. Sie gilt für alle, auch bei den nächsten Rechnungen dieses Lieferanten.' );
}

$bestell_id_set = sql_abrechnung_set( $abrechnung_id );
need( $bestell_id_set, 'Abrechnung nicht gefunden' );
$editable = ! $readonly;
foreach( $bestell_id_set as $b_id ) {
  $status = sql_bestellung_status( $b_id );
  need( $status >= STATUS_VERTEILT, 'Bestellung ist noch nicht verteilt!' );
  if( $status != STATUS_VERTEILT )
    $editable = false;
}

setWikiHelpTopic( 'foodsoft:rechnungsabgleich' );
setWindowSubtitle( 'Rechnung mit Bestellung vergleichen' );

$bestellung = sql_bestellung( $abrechnung_id );

$editable or $action = '';

if( $action == 'rechnungsnummer' ) {
  need_http_var( 'rechnungsnummer', 'H' );
  need( $rechnungsnummer !== '', 'keine Rechnungsnummer' );
  foreach( $bestell_id_set as $b_id )
    sql_update( 'gesamtbestellungen', $b_id, array( 'rechnungsnummer' => $rechnungsnummer ) );
  logger( "Abrechnung $abrechnung_id: Rechnungsnummer $rechnungsnummer eingetragen" );
  // das Fenster Abrechnung wuerde beim Speichern sonst seinen alten Wert zurueckschreiben:
  div_msg( 'ok', "Rechnungsnummer $rechnungsnummer eingetragen. Ist das Fenster „Abrechnung“ noch offen, bitte dort neu laden." );
}
if( $action == 'aufnehmen' )
  action_lieferung_aufnehmen( $bestell_id_set );
if( $action == 'nummer' ) {
  need_http_var( 'message', '/^\d+_\d+$/' );
  list( $b_id, $p_id ) = explode( '_', $message );
  need( in_array( $b_id, $bestell_id_set ), 'Bestellung gehört nicht zu dieser Abrechnung' );
  foreach( sql_ausgeborgte_produkte( array( 'bestell_id' => $b_id ) ) as $p ) {
    if( $p['produkt_id'] == $p_id )  // frühestens nach der letzten Lieferung unter der fremden Nummer
      ausgeborgtes_zuruecksetzen( $p, date( 'Y-m-d', strtotime( max( $p['liefertag'], (string) $p['letzte_lieferung'] ) . ' +1 day' ) ) );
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
      sql_change_liefermenge( $bestell_id, $produkt_id, round( $wert * $lv_faktor, 6 ) );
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
<link rel='stylesheet' type='text/css' href='<?php echo $foodsoftdir . '/' . mit_version( 'css/erechnung.css' ); ?>'>
<style type='text/css'>
  /* links der Vergleich, rechts die Rechnung; in schmalen Fenstern oben und unten, je zur Haelfte und getrennt zu scrollen */
  #abgleich_beleg { display:none; box-sizing:border-box; }
  #abgleich_beleg.sichtbar { display:flex; flex-direction:column; }
  #abgleich_beleg .kopfzeile { padding-bottom:0.5em; }
  #abgleich_beleg .kopfzeile select { max-width:100%; }
  #abgleich_beleg .blatt { flex:1 1 0; min-height:0; overflow:auto; border:1px solid #808080; }
  #abgleich_beleg iframe { display:block; width:100%; height:100%; border:none; }
  #abgleich_beleg .erechnung { padding:0 1em; }
  /* mit Rechnung fuellt die Seite genau das Fenster, gescrollt wird nur in den beiden Bereichen */
  @media screen {
    html.mit_beleg body { display:flex; flex-direction:column; height:100vh; box-sizing:border-box; overflow:hidden; }
    html.mit_beleg #header { flex:none; }
    html.mit_beleg #payload { flex:1 1 0; min-height:0; display:flex; flex-direction:column; overflow:auto; }
    html.mit_beleg #payload > * { flex-shrink:0; }
    html.mit_beleg #abgleich_spalten { flex:1 1 0; min-height:20em; display:flex; flex-direction:column; gap:1ex; }
    html.mit_beleg #abgleich_links, #abgleich_beleg.sichtbar { flex:1 1 0; min-width:0; min-height:0; }
    html.mit_beleg #abgleich_links { overflow:auto; }
    #abgleich_beleg.sichtbar { border-top:3px solid #808080; padding-top:1ex; }
  }
  @media screen and (min-width:1500px) {
    html.mit_beleg #abgleich_spalten { flex-direction:row; gap:1em; }
    html.mit_beleg #abgleich_links { flex-grow:2; }  /* die Tabelle braucht gut 1000 Pixel */
    #abgleich_beleg.sichtbar { border-top:none; padding-top:0; }
  }
  @media screen and (min-width:1750px) {
    html.mit_beleg #abgleich_links { flex-grow:3; }
    #abgleich_beleg.sichtbar { flex-grow:2; }
  }
  #abgleich_ausgabe > * { margin:0.7em 0; }
  #abgleich_ausgabe .abweichend { background-color:#ffffa0; }
  #abgleich_ausgabe input.button { margin-left:1em; }
  #abgleich_ausgabe td input.button { display:block; margin:0.3em 0 0 0; }
  #abgleich_ausgabe textarea { display:block; width:50em; max-width:95%; }
  #abgleich_ausgabe label.haken { margin-right:1em; }
  @media print { .auswahl, #abgleich_beleg.sichtbar, #abgleich_ausgabe input, #abgleich_ausgabe label.haken { display:none !important; } }
</style>
<?php

open_div( '', "id='abgleich_spalten'" );
open_div( '', "id='abgleich_links'" );

echo '<h1>Rechnung vergleichen: ' . sql_lieferant_name( $bestellung['lieferanten_id'] ) . '</h1>';

if( $action == 'aufnehmen_formular' ) {
  formular_lieferung_aufnehmen( $bestell_id_set );
  medskip();
}

// ein Produkt einer Bestellung fuer Rechnungsabgleich.vergleichen()
$js_produkt = function( $b_id, $p ) {
  return array(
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
};

$js_produkte = array();
$js_bestellungen = array();
$js_rechnungsnummern = array();
$links = '';
open_table( 'list' );
  open_tr();
    open_th( '', '', 'Bestellung' );
    open_th( '', '', 'Lieferung' );
    open_th( '', '', 'Korrigieren' );
foreach( $bestell_id_set as $b_id ) {
  $b = sql_bestellung( $b_id );
  $js_bestellungen[$b_id] = html_entity_decode( $b['name'], ENT_QUOTES, 'UTF-8' );
  $js_rechnungsnummern[] = trim( html_entity_decode( $b['rechnungsnummer'], ENT_QUOTES, 'UTF-8' ) );
  open_tr();
    open_td( '', '', $b['name'] );
    open_td( '', '', $b['lieferdatum_trad'] );
    open_td( '', '', fc_link( 'lieferschein', "bestell_id=$b_id,class=href,text=zum Lieferschein..." ) . ' '
      . fc_link( 'verteilliste', "bestell_id=$b_id,class=href,text=zur Verteilliste..." ) );
  foreach( sql_bestellung_produkte( [ 'bestell_id' => $b_id ] ) as $p ) {
    $js_produkte[] = $js_produkt( $b_id, $p );
    $links .= "<span id='abgleich_{$b_id}_{$p['produkt_id']}'>" . fc_link( 'produktpreise', array(
      'produkt_id' => $p['produkt_id'], 'bestell_id' => $b_id, 'text' => trim( $p['produkt_name'] ), 'class' => 'href'
    ) ) . '</span>';
    $links .= "<span id='verteilung_{$b_id}_{$p['produkt_id']}'>" . fc_link( 'produktverteilung', array(
      'produkt_id' => $p['produkt_id'], 'bestell_id' => $b_id, 'text' => trim( $p['produkt_name'] ), 'class' => 'href'
    ) ) . '</span>';
  }
}
close_table();
open_div( '', "style='display:none;'", $links );

$ausgeborgt = array();
foreach( $bestell_id_set as $b_id ) {
  foreach( sql_ausgeborgte_produkte( array( 'bestell_id' => $b_id ) ) as $p )
    $ausgeborgt[] = array( 'bestell_id' => $b_id ) + $p;
}
if( $ausgeborgt ) {
  medskip();
  open_div( '', '', 'Unter einer anderen als der eigentlichen Artikelnummer bestellt, vermutlich für eine Ersatzlieferung ('
    . fc_link( 'produkte', "lieferanten_id={$bestellung['lieferanten_id']},class=href,text=alle in der Produkte-Ansicht" ) . '):' );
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
          . ( $p['katalog_a'] !== null ? '' : " <span class='small'>steht zurzeit nicht im Katalog</span>" ) );
      }
  }
  close_table();
}

medskip();
open_div( 'auswahl' );
  ?>
    <label>Rechnungsdatei (E-Rechnung als XML, Terra-Rechnung oder einfache Tabelle als PDF):
      <input type='file' id='abgleich_datei' accept='.xml,.pdf,text/xml,application/xml,application/pdf' multiple></label>
    <div class='small'>Die Datei wird nur in deinem Browser gelesen, nicht hochgeladen. Er merkt sie sich, bis du
      dieses Fenster schließt. In der Foodsoft ändert sich nur etwas, wenn du einen Wert mit seinem Knopf übernimmst.</div>
  <?php
close_div();
open_div( '', "id='abgleich_ausgabe'" );
close_div();

close_div();  // abgleich_links
open_div( '', "id='abgleich_beleg'" );
close_div();
close_div();  // abgleich_spalten

if( $editable ) {
  $uebernahme_form_id = open_form( '', 'action=uebernehmen,art=,bestell_id=,produkt_id=,wert=,alt=,stueck=0' );
  close_form();
  $aufnahme_form_id = open_form( '', 'action=aufnehmen_formular,ziel=,nummer=,name=,menge=,liefereinheit=,lieferpreis=,mwst=' );
  close_form();
}

// Enthaelt die Rechnung weitere Lieferscheine, sucht der Browser hier die passende Lieferung:
$js_andere = array();
foreach( sql_benachbarte_abrechnungen( $abrechnung_id, 45 ) as $a_id => $bestellungen ) {
  $produkte = array();
  $namen = array();
  $nummern = array();
  foreach( $bestellungen as $b ) {
    $namen[] = html_entity_decode( $b['name'], ENT_QUOTES, 'UTF-8' );
    $nummern[] = trim( html_entity_decode( $b['rechnungsnummer'], ENT_QUOTES, 'UTF-8' ) );
    foreach( sql_bestellung_produkte( [ 'bestell_id' => $b['id'] ] ) as $p ) {
      if( $p['liefermenge'] > 0 )
        $produkte[] = $js_produkt( $b['id'], $p );
    }
  }
  if( $produkte )
    $js_andere[] = array(
      'abrechnung_id' => (int) $a_id
    , 'namen' => $namen
    , 'lieferungen' => array_map( function( $b ) { return substr( $b['lieferung'], 0, 10 ); }, $bestellungen )
    , 'abgerechnet' => $bestellungen[0]['rechnungsstatus'] == STATUS_ABGERECHNET
    , 'rechnungsnummer' => implode( ', ', array_unique( array_filter( $nummern ) ) )
    , 'produkte' => $produkte
    );
}

if( $editable ) {
  $zusammen_form_id = open_form( '', 'action=zusammenfassen,message=,wieder_oeffnen=0,rechnungsnummer=' );
  close_form();
  $nummer_form_id = open_form( '', 'action=rechnungsnummer,rechnungsnummer=' );
  close_form();
}

// Fuer Rechnungen ohne Artikelnummern: was der Lieferant sonst noch hat, falls etwas nicht Bestelltes berechnet wurde
$js_weitere = array();
$bestellte_ids = array_column( $js_produkte, 'id' );
foreach( sql_produkte_letzte_einheit( $bestellung['lieferanten_id'] ) as $p ) {
  $einheit = kanonische_einheit( $p['liefereinheit'], false );
  if( ! $einheit || in_array( $p['id'], $bestellte_ids ) )
    continue;
  $js_weitere[] = array(
    'id' => (int) $p['id']
  , 'name' => trim( html_entity_decode( $p['name'], ENT_QUOTES, 'UTF-8' ) )
  , 'einheit' => $einheit[1]
  , 'mass' => (float) $einheit[0]
  , 'preis' => (float) $p['lieferpreis']
  );
}

if( $namen_editable ) {
  $namen_form_id = open_form( '', 'action=namen,zuordnungen=' );
  close_form();
}

$js_optionen = json_encode( array(
  'abrechnung_id' => (int) $abrechnung_id
, 'namen_form_id' => $namen_editable ? (int) $namen_form_id : 0
, 'gemerkt' => (object) sql_lieferanten_produktnamen( $bestellung['lieferanten_id'] )
, 'weitere' => $js_weitere
, 'form_id' => $editable ? (int) $uebernahme_form_id : 0
, 'aufnahme_form_id' => $editable ? (int) $aufnahme_form_id : 0
, 'zusammen_form_id' => $editable ? (int) $zusammen_form_id : 0
, 'nummer_form_id' => $editable ? (int) $nummer_form_id : 0
, 'rechnungsnummern' => $js_rechnungsnummern
, 'abgeschlossen' => $status != STATUS_VERTEILT
, 'bestellungen' => (object) $js_bestellungen
, 'andere' => $js_andere
, 'produkte' => $js_produkte
, 'adressen' => array(
    'worker' => $foodsoftdir . '/' . mit_version( 'js/terra_worker.js' )
  , 'terra' => $foodsoftdir . '/' . mit_version( 'js/terra.js' )
  , 'tabelle' => $foodsoftdir . '/' . mit_version( 'js/tabellenrechnung.js' )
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
  abgleich_optionen.beleg = document.getElementById( 'abgleich_beleg' );
  Rechnungsabgleich.starten( abgleich_optionen );
" );

?>
