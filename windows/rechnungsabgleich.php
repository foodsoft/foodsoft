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

// rechnungsabgleich.php --- Rechnung des Lieferanten mit Liefermengen und Preisen einer Abrechnung vergleichen, schreibt nichts
//
// Gelesen und verglichen wird im Browser (js/rechnungsabgleich.js), die Datei wird nicht uebertragen.

assert( $angemeldet ) or exit();

need_http_var( 'abrechnung_id', 'U', true );

$bestell_id_set = sql_abrechnung_set( $abrechnung_id );
need( $bestell_id_set, 'Abrechnung nicht gefunden' );
foreach( $bestell_id_set as $b_id ) {
  need( sql_bestellung_status( $b_id ) >= STATUS_VERTEILT, 'Bestellung ist noch nicht verteilt!' );
}

setWikiHelpTopic( 'foodsoft:rechnungsabgleich' );
setWindowSubtitle( 'Rechnung mit Bestellung vergleichen' );

$bestellung = sql_bestellung( $abrechnung_id );

?>
<style type='text/css'>
  #abgleich_ausgabe > * { margin:0.7em 0; }
  #abgleich_ausgabe .abweichend { background-color:#ffffa0; }
  #abgleich_ausgabe input.button { margin-left:1em; }
  #abgleich_ausgabe label.haken { margin-right:1em; }
  @media print { .auswahl, #abgleich_ausgabe input, #abgleich_ausgabe label.haken { display:none !important; } }
</style>
<?php

echo '<h1>Rechnung vergleichen: ' . sql_lieferant_name( $bestellung['lieferanten_id'] ) . '</h1>';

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
    open_td( '', '', fc_link( 'lieferschein', "bestell_id=$b_id,class=href,text=zum Lieferschein..." ) );
  foreach( sql_bestellung_produkte( [ 'bestell_id' => $b_id ] ) as $p ) {
    $js_produkte[] = array(
      'id' => (int) $p['produkt_id']
    , 'bestell_id' => (int) $b_id
    , 'nummer' => $p['artikelnummer'] ? (string) $p['artikelnummer'] : ''
    , 'bestellnummer' => html_entity_decode( $p['bestellnummer'], ENT_QUOTES, 'UTF-8' )
    , 'name' => trim( html_entity_decode( $p['produkt_name'], ENT_QUOTES, 'UTF-8' ) )
    , 'menge' => $p['liefermenge'] / $p['lv_faktor']
    , 'preis' => (float) $p['lieferpreis']
    , 'mwst' => (float) $p['mwst']
    , 'einheit' => $p['kan_liefereinheit']
    , 'mass' => (float) $p['kan_liefermult']
    , 'anzeige' => $p['liefereinheit_anzeige']
    , 'lv_faktor' => (float) $p['lv_faktor']
    );
    $links .= "<span id='abgleich_{$b_id}_{$p['produkt_id']}'>" . fc_link( 'produktpreise', array(
      'produkt_id' => $p['produkt_id'], 'bestell_id' => $b_id, 'text' => trim( $p['produkt_name'] ), 'class' => 'href'
    ) ) . '</span>';
  }
}
close_table();
open_div( '', "style='display:none;'", $links );

medskip();
open_div( 'auswahl' );
  ?>
    <label>Rechnungsdatei (E-Rechnung als XML oder Terra-Rechnung als PDF):
      <input type='file' id='abgleich_datei' accept='.xml,.pdf,text/xml,application/xml,application/pdf' multiple></label>
    <div class='small'>Die Datei wird nur in deinem Browser gelesen, nicht hochgeladen oder gespeichert. In der Foodsoft wird hier nichts
      geändert.</div>
  <?php
close_div();
open_div( '', "id='abgleich_ausgabe'" );
close_div();

$js_optionen = json_encode( array(
  'abrechnung_id' => (int) $abrechnung_id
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
