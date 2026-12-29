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

// erechnung.php --- elektronische Rechnung (XML) lesbar anzeigen und drucken
//
// Alles passiert im Browser (js/erechnung.js): Die Datei wird weder uebertragen noch gespeichert.

assert( $angemeldet ) or exit();

setWikiHelpTopic( 'foodsoft:erechnung' );
setWindowSubtitle( 'E-Rechnung anzeigen' );

?>
<style type='text/css'>
  .erechnung h1 { font-size:1.4em; margin:1em 0 0.5em 0; }
  .erechnung .parteien { display:flex; flex-wrap:wrap; gap:1em 3em; margin:1em 0; }
  .erechnung .partei { max-width:22em; }
  .erechnung table.angaben td { padding:0.1ex 1em 0.1ex 0; vertical-align:top; overflow-wrap:anywhere; }
  .erechnung .bemerkung { white-space:pre-line; margin:0.5em 0; }
  .erechnung table.positionen { width:100%; margin:1em 0; }
  .erechnung table.positionen tbody th { text-align:left; }
  .erechnung tr { break-inside:avoid; }
  .erechnung .fuss { margin-top:2em; }
  @media print {
    #header, .auswahl, .erechnung .ok { display:none !important; }
  }
</style>
<script type='text/javascript' src='<?php echo $foodsoftdir . '/' . mit_version( "js/erechnung.js" ); ?>'></script>
<?php

open_div( 'auswahl' );
  ?>
    <label>Rechnungsdatei (XML):
      <input type='file' id='erechnung_datei' accept='.xml,text/xml,application/xml'></label>
    <div class='small'>XRechnung oder ZUGFeRD als XML. Die Datei wird nur in deinem Browser gelesen, nicht hochgeladen oder gespeichert.</div>
  <?php
close_div();
open_div( '', "id='erechnung'" );
close_div();

open_javascript( "
  document.getElementById( 'erechnung_datei' ).addEventListener( 'change', function() {
    if( this.files.length )
      ERechnung.dateiAnzeigen( this.files[0], document.getElementById( 'erechnung' ) );
  } );
" );

?>
