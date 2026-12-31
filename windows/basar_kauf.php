<?php
error_reporting(E_ALL); // alle Fehler anzeigen

assert( $angemeldet ) or exit();  // aufruf nur per index.php?window=basar...

global $foodsoftdir;

get_http_var( 'action','w','' );

if( $action === 'basarzuteilung' ) {
  header( 'Content-Type: application/json' );

  nur_fuer_dienst( 0 );

  need_ajax_http_var( "produkt", 'U' );
  need_ajax_http_var( "bestellung", 'U' );
  need_ajax( sql_bestellung_status( $bestellung ) < STATUS_ABGERECHNET, 'Bestellung schon abgerechnet!', 400 );
  need_ajax_http_var( "menge", "f" );
  $pr = sql_produkt( array( 'bestell_id' => $bestellung, 'produkt_id' => $produkt ) );
  $gruppen_menge = $menge / $pr['kan_verteilmult'];
  need_ajax( $gruppen_menge > 0, 'Menge muss positiv sein!', 400 );
  sql_basar2group( $login_gruppen_id, $produkt, $bestellung, $gruppen_menge );

  $response = [
    'gruppen_id' => $login_gruppen_id
  , 'produkt_id' => $produkt
  , 'bestell_id' => $bestellung
  , 'menge' => $gruppen_menge * $pr['kan_verteilmult']
  , 'success' => true
  , 'itan' => $_POST['itan']
  , 'next_itan' => get_itan()
  ];

  echo json_encode($response);
  exit(0);
}
if( $action === 'inventur' ) {
  header( 'Content-Type: application/json' );

  nur_fuer_dienst( 4 );

  need_ajax_http_var( "produkt", 'U' );
  need_ajax_http_var( "bestellung", 'U' );
  need_ajax( sql_bestellung_status( $bestellung ) < STATUS_ABGERECHNET, 'Bestellung schon abgerechnet!', 400 );
  need_ajax_http_var( "menge", "f" );
  $pr = sql_produkt( array( 'bestell_id' => $bestellung, 'produkt_id' => $produkt ) );
  $rest_menge = $menge / $pr['kan_verteilmult'];
  need_ajax( $rest_menge >= 0, 'Menge darf nicht negativ sein!', 400 );
  sql_basarinventur( $login_gruppen_id, $produkt, $bestellung, $rest_menge );

  $response = [
    'gruppen_id' => $login_gruppen_id
  , 'produkt_id' => $produkt
  , 'bestell_id' => $bestellung
  , 'menge' => $rest_menge * $pr['kan_verteilmult']
  , 'success' => true
  , 'itan' => $_POST['itan']
  , 'next_itan' => get_itan()
  ];

  echo json_encode($response);
  exit(0);
}

if( $action === 'nop' )
  $action = '';

need( $action === '', "Unbekannte Aktion $action !" );

nur_fuer_dienst( 0, 4 );

$nur_inventur = hat_dienst( 4 );
if( $nur_inventur )
  setWikiHelpTopic( 'foodsoft:basar_inventur' );

?>
<link
  rel="preload"
  href='<?php echo $foodsoftdir; ?>/fonts/MaterialSymbolsRounded[FILL,GRAD,opsz,wght].woff2'
  as="font"
  type="font/woff2"
  crossorigin></link>
<link rel="stylesheet" href='<?php echo $foodsoftdir; ?>/fonts/material-symbols.css'></link>
<script type="text/javascript" src='<?php echo $foodsoftdir . '/' . mit_version( "js/lib/quagga.min.js" ); ?>'></script>
<script type="text/javascript" src='<?php echo $foodsoftdir . '/' . mit_version( "js/ziffernfeld.js" ); ?>'></script>
<?php

$ajax_url = preg_replace( '/&amp;/', '&', fc_link('self', ['download' => 'basar_kauf', 'context' => 'action'] ) );
open_javascript( toJavaScript( 'var ajax', [ 'url' => $ajax_url, 'itan' => get_itan() ] ) );

$verfuegbar_nach_ean = [];
$verfuegbar_alle = [];

foreach( sql_basar( [ 'lieferanty' => true, 'inventur' => $nur_inventur ] ) as $produkt ) {
  global $mysqlheute;
  if( $produkt['lieferung'] > $mysqlheute )
    continue;
  $basarmenge = $produkt['basarmenge'];
  $verteilmult = $produkt['kan_verteilmult'];
  if( $basarmenge <= 0.1 ) // ignoriere alles was kleiner als 10% einer Verteileinheit ist (oder negativ)
    continue;
  // Packungen haben meist gleiche Einheiten (150 g / 150 g), lose Ware wird je kg geliefert (500 g / 1 kg):
  $wiegeware = ( $produkt['kan_verteileinheit'] === 'g' )
    && ( $produkt['kan_liefereinheit'] !== 'g' || $produkt['kan_liefermult'] != $verteilmult || $verteilmult == 1000 );
  $ean = $produkt['ean_einzeln'];
  $produkt_daten = [
    'produkt_name' => html_entity_decode( $produkt['produkt_name'], ENT_QUOTES, 'UTF-8' )
  , 'basarmenge' => verteilmenge2string( $basarmenge * $verteilmult ) / $verteilmult  // ohne Rundungsrest
  , 'verteileinheit' => $produkt['kan_verteileinheit']
  , 'verteilmult' => $verteilmult
  , 'wiegeware' => $wiegeware
  , 'endpreis' => $produkt['endpreis']
  , 'bestell_id' => $produkt['gesamtbestellung_id']
  , 'bestellung' => $produkt['bestellung_name']
  , 'lieferanty' => $produkt['lieferanty']
  , 'lieferdatum' => $produkt['lieferung']
  , 'produkt_id' => $produkt['produkt_id']
  , 'ean' => $ean
  ];
  if( $nur_inventur ) {
    $produkt_daten['inventur_menge'] = is_null( $produkt['inventur_menge'] ) ? null
      : verteilmenge2string( $produkt['inventur_menge'] * $verteilmult ) / $verteilmult;
    $produkt_daten['inventur_zeitpunkt'] = $produkt['inventur_zeitpunkt'];
    $produkt_daten['inventur_gruppen_id'] = $produkt['inventur_gruppen_id'];
  }
  if( $ean ) {
    $verfuegbar_nach_ean[$ean][] = $produkt_daten or $verfuegbar_nach_ean[$ean] = [ $produkt_daten ];
  }
  $verfuegbar_alle[$produkt['produkt_id']][] = $produkt_daten
    or $verfuegbar_alle[$produkt['produkt_id']] = [ $produkt_daten ];
}
open_javascript( toJavaScript( 'var onlyInventory', $nur_inventur ) );
open_javascript( toJavaScript( 'var availableByEan', (object) $verfuegbar_nach_ean ) );

// sortiere die Lieferungen jedes Produkts absteigend nach Datum
foreach( $verfuegbar_alle as &$lieferungen ) {
  usort( $lieferungen, function( $a, $b ) {
    // absteigend nach Lieferdatum, dann aufsteigend alphabetisch (selten)
    return -($a['lieferdatum']  <=> $b['lieferdatum'])
          ?: $a['produkt_name'] <=> $b['produkt_name'];
  } );
}

// sortiere Produkte nach absteigend nach jüngster Lieferung und Namen
usort( $verfuegbar_alle, function( $a, $b ) {
  // absteigend nach Lieferdatum, dann aufsteigend alphabetisch
  return -($a[0]['lieferdatum']  <=> $b[0]['lieferdatum'])
        ?: $a[0]['produkt_name'] <=> $b[0]['produkt_name'];
} );

open_javascript( toJavaScript( 'var allAvailable', $verfuegbar_alle ) );

open_div( '', 'id="top"', '' );
open_div( 'tab', 'id="scan-product"' );
  open_div( 'max10 hcenter' );
    open_tag( 'a', 'max10 hcenter floatright', 'href="#bonliste"' );
      open_div( 'touch_button notranslate material-symbols-rounded'
          , 'id="button_receipt" style="background-color:rgba(252, 219, 169, 1); color:rgba(0, 0, 0, 1);"'
          , 'receipt_long' );
    close_tag( 'a' );
    open_tag( 'p', 'max10 hcenter', '', 'Produkt scannen:' );
  close_div();
  open_div( 'scanner', 'id="scanner-viewport"' );
    open_tag( 'video', '', '', '' );
  close_div();
  open_div( 'max10 hcenter' );
    open_span( '', 'style="display:flex; align-items:center;"' );
      echo 'Suche:&nbsp;' . string_view('', 20, 'search', 'style="flex:2;" autocomplete=off', true, '') . "&nbsp;";
      open_div( 'touch_only touch_button notranslate material-symbols-rounded'
      , 'id="button_search_clear" style="background-color:darkorange;"'
      , 'backspace' );
      open_div( 'touch_button notranslate material-symbols-rounded'
      , 'id="button_search_speech" style="background-color:rgb(15,33,139);"'
      , 'mic' );
    close_span();
    open_tag( 'p', 'medskip', 'id="products-list-title"',
      $nur_inventur ? 'Alle Produkte im Basar:' : 'Produkte ohne Barcode:');
    open_tag( 'p', 'medskip', 'id="products-search-results-title" style="display:none"',
      'Suchergebnisse:');
    open_div( 'max10 medskip', 'id="products-list"', '' );
    open_table( 'max10 list hfill', 'id="no-products-label"' );
      open_tr();
        open_td( 'large', '', 'Keine Produkte' );
    close_table();
  close_div();
close_div();
open_div( 'tab max10', 'id="recording-speech" style="text-align:center;"' );
  open_div( 'touch_button notranslate material-symbols-rounded breathing'
  , 'id="button_search_abort_speech" style="font-size: xxx-large; width:80%; max-width:none; background-color:rgb(15,33,139);"'
  , 'mic' );
close_div();
open_div( 'tab max10', 'id="pick-delivery"' );
  open_tag( 'h1', '', 'id="pick-delivery-produkt_name"', '');
  open_tag( 'p', '', '', 'Bitte Lieferung wählen:');
  open_div( '', 'id="delivery-list"', '');
  open_div( 'center', 'width="100%"' );
    open_div( 'touch_button_text notranslate hcenter'
    , 'id="button_pick-delivery_cancel" style="background-color:red;"'
    , 'Abbrechen' );
  close_div();
close_div();
open_div( 'tab max10', 'id="enter-amount"' );
  open_tag( 'h1', '', 'id="produkt_name"', '' );
  open_div( 'smalll', 'id="lieferung"', '' );
  if( ! $nur_inventur ) // damit man ungefähr passende Reste ganz nehmen kann, statt krumme Grammreste übrig zu lassen
    open_div( 'mengenbestand', 'id="bestand"', '' );
  open_div( '', 'id="mengeneingabe"', '' );
  // Kauf: Preis; Inventur: Vergleich mit dem berechneten Bestand
  open_div( 'mengenergebnis', 'id="mengenergebnis"', '' );
  open_div( 'mengenknoepfe' );
    open_div( 'touch_button_text'
    , 'id="button_cancel" style="background-color:red;"'
    , 'Abbrechen' );
    open_div( 'touch_button_text'
    , 'id="button_confirm" style="background-color:darkgreen;"'
    , $nur_inventur ? 'Eintragen' : 'Zahlen' );
  close_div();
close_div();
open_div( 'tab max10', 'id="confirm-amount"' );
  open_tag( 'h1', '', 'id="confirm-amount-produkt_name"', '' );
  open_tag( 'p', 'large', 'id="confirm-amount-frage"', '' );
  open_div( 'mengenknoepfe' );
    open_div( 'touch_button_text'
    , 'id="button_confirm-amount_change" style="background-color:red;"'
    , 'Menge ändern' );
    open_div( 'touch_button_text'
    , 'id="button_confirm-amount_buy" style="background-color:darkgreen;"'
    , 'Trotzdem zahlen' );
  close_div();
close_div();
// Bis Dezember 2026 gab es hier die (zuletzt abgeschaltete) Frage "Wieviel ist noch übrig?" nach jedem Kauf, also eine laufende Inventur
// durch alle. Zum Nachschlagen: git show afec5fa:windows/basar_kauf.php, dort withInventory, openCheckRemaining() und der Bereich
// "check-remaining". Zum Wiedereinführen muss auch die Aktion 'inventur' oben wieder Dienst 0 zulassen. Siehe BACKLOG.md, V12.
open_div( 'tab max10', 'id="error"' );
  open_tag( 'h1', '', 'id="error_title"', 'Fehler' );
  open_div( 'error_icon', '', '');
  open_div( '', 'id="error_description"', '' );
  open_div( 'touch_only medskip', 'style="text-align:center"');
    open_div( 'touch_button_text notranslate'
            , 'id="button_error_reset" style="background-color:darkgreen;"'
            , 'Nochmal probieren!' );
  close_div();
  open_div( '', 'id="error_details"', '' );
close_div();
open_div( 'tab max10', 'id="success"' );
  open_tag( 'h1', '', '', $nur_inventur ? 'Danke!' : 'Kauf eingetragen!' );
  open_div( $nur_inventur ? 'thanks_icon' : 'success_icon', '', '');
close_div();

open_tag( 'hr', '', '', '' );

open_table( 'list max10 hcenter', 'id="bonliste"' );
close_table();

open_javascript(<<<'JS'

function getCookies() {
  return Object.fromEntries(document.cookie.split(/; */).map(function(c) {
    var index = c.indexOf("=");     // Find the index of the first equal sign
    var key   = c.slice(0, index);  // Everything upto the index is the key
    var value = c.slice(index + 1); // Everything after the index is the value

    // Return the key and value
    return [ decodeURIComponent(key), decodeURIComponent(value) ];
  }));
}

function setCookie(key, value, maxAge = null) {
  maxAge = maxAge ? `; MaxAge=${maxAge}` : '';
  document.cookie = encodeURIComponent(key)+"="+encodeURIComponent(value)+"; SameSite=Strict" + maxAge;
}

function datediff(first, second) {
  return Math.round((second - first) / (1000 * 60 * 60 * 24));
}

function monitorEvents(element, log) {
  var events = [];

  for(var i in element) {
    if(i.startsWith("on")) events.push(i.substr(2));
  }
  events.forEach(function(eventName) {
    element.addEventListener(eventName, log);
  });
}

var tab_ids;

var dom_top;
var mengeneingabe;
var dom_bonliste;
var dom_bonliste_kopf;
var dom_search;
var dom_products_list_title;
var dom_products_search_results_title;
var dom_products_list;

var scannerOffView = false;
var documentHidden = false;

var speechRecognition;

var currentProduct;
var wirdGebucht = false;
var basarkaufbon;

function evaluateDom() {
  dom_top = $('top');
  dom_bonliste = $('bonliste');
  dom_search = $('search');
  dom_products_list_title = $('products-list-title');
  dom_products_search_results_title = $('products-search-results-title');
  dom_products_list = $('products-list');

  tab_ids = $$('div.tab').map( tab => tab.id );
}

function tab( id, dom_focus = dom_top ) {
  tab_ids.forEach(candidate =>  {
    candidate == id ? $(candidate).show() : $(candidate).hide();
  });

  dom_focus.scrollIntoView();
  if( dom_focus === dom_top )
    window.scrollTo( 0, 0 );
}

var productListTemplate = new Template(`
<tr>
  <td style="vertical-align:middle">
    <div class="touch_button_text"
         style="background-color:darkgreen;"
         onclick='offerDeliveries( #{id} )'>
      Wählen
    </div>
  </td>
  <td style="vertical-align:middle">
    <table class="list" width="100%">
      <tr>
        <td colspan=3>#{produkt_name}</td>
      </tr>
      <tr>
        <td colspan=3 class="smalll">#{lieferanty}</td>
      </tr>
      #{lieferungen}
    </table>
  </td>
</tr>
`);

var deliveryTemplate = new Template(`
<tr>
  <td style="vertical-align:middle">
    <div class="touch_button_text"
         style="background-color:darkgreen;"
         onclick='pickDelivery(#{id}, #{index})'>
      Wählen
    </div>
  </td>
  <td style="vertical-align:middle">
    <table class="list" width="100%">
      <tr>
        <td colspan=2>#{bestellung}</td>
      </tr>
      <tr>
        <td>Lieferdatum:</td>
        <td>#{lieferdatum}</td>
      </tr>
      <tr>
        <td>Menge:</td>
        <td>#{basarmenge}</td>
      </tr>
    </table>
  </td>
</tr>
`);

var bonTemplate = new Template(`
  <tr id="bon-#{index}-a">
    <td rowspan=2>#{datum}</td>
    <td class="number">#{menge}</td>
    <td>#{produkt}</td>
    ${onlyInventory ? '' : '<td>#{preis}</td>'}
  </tr>
  <tr id="bon-#{index}-b">
    <td colspan=${onlyInventory ? 2 : 3} class="smalll">#{lieferdatum}: #{bestellung}</td>
  </tr>
`);

function formatDate( date ) {
  return date.toLocaleDateString(undefined, {day:'2-digit', month:'2-digit', year:'2-digit'});
}

function sqlFormatDate( date ) {
  return date.toISOString().replace( 'T', ' ' ).replace( /\..*$/, '' );
}

function mult_view( value ) {
  return menge_text( value );
}

function displayBon(bon) {
  if( !dom_bonliste.childElementCount ) {
    dom_bonliste.insert( bonTemplate.evaluate( {
      index: 0
    , datum:       '<b>Datum</b>'
    , menge:       '<b>Menge</b>'
    , produkt:     '<b>Produkt</b>'
    , bestellung:  '<b>Bestellung</b>'
    , lieferdatum: '<b>Lieferdatum</b>'
    , preis:       '<b>Preis</b>'
    } ) );
    dom_bonliste_kopf = $('bon-0-b');
  }

  bon = { index: dom_bonliste.childElementCount / 2, ...bon };
  bon.datum = formatDate(bon.datum);
  if (bon.lieferdatum)
    bon.lieferdatum = formatDate(bon.lieferdatum) ?? '';
  dom_bonliste_kopf.insert( {after: bonTemplate.evaluate(bon)} );
}

function initBasarkaufbon() {
  // read from cookie and make proper dates
  basarkaufbon = JSON.parse( localStorage.getItem( onlyInventory ? 'basarinventurbon' : 'basarkaufbon' ) ?? '[]' );
  basarkaufbon.forEach( bon => {
    bon.datum = new Date( bon.datum );
    if( bon.lieferdatum )
      bon.lieferdatum = new Date( bon.lieferdatum );
  } );

  // expire old entries
  var heute = new Date();
  basarkaufbon = basarkaufbon.filter( bon => {
    return datediff(bon.datum, heute) <= 28;
  });
  saveBasarkaufbon();

  basarkaufbon.forEach(displayBon);
}

// Liste neu aufbauen, auch nach jedem Kauf; liefert die Wörter aller Produktnamen für die Spracherkennung
function showProductsList() {
  var list = new Element('table', { 'class': 'layout', 'width': '100%' });

  var words = [];

  allAvailable.forEach((product, index) => {
    let latestDelivery = product[0];
    var templateData = {
      id: `{type: "product", index: ${index}}`
    , ...latestDelivery
    , lieferungen: product.reduce( (l, p) =>
      l + `
      <tr>
        <td class="smalll noright">${formatDate(new Date(p.lieferdatum))}:</td>
        <td class="smalll noleft mult">${mult_view(p.basarmenge * p.verteilmult)}</td>
        <td class="smalll unit" width="10%">${p.verteileinheit}</td>
      </tr>`
      + ( onlyInventory && p.inventur_zeitpunkt
        ? `
        <tr>
          <td class="smalll noright">&gt; ${formatDate(new Date(p.inventur_zeitpunkt))} Inventur(${p.inventur_gruppen_id % 1000}):</td>
          <td class="smalll noleft mult">${mult_view(p.inventur_menge * p.verteilmult)}</td>
          <td class="smalll unit" width="10%">${p.verteileinheit}</td>
        </tr>`
        : '' )
      , '' )
    };
    words.push(...latestDelivery.produkt_name.split(/\s/));
    list.insert(productListTemplate.evaluate(templateData));
  });
  $('products-list').update(list);

  search();
  return words;
}

function initProductsList() {
  let dom_button_search_speech = $('button_search_speech');
  dom_button_search_speech.hide();

  var words = showProductsList();

  let SpeechRecognition;
  let SpeechGrammarList;
  let SpeechRecognitionEvent;

  try {
    SpeechRecognition = window.SpeechRecognition || webkitSpeechRecognition;
  } catch (e) {
    SpeechRecognitionEvent = null;
  }

  if (!SpeechRecognition)
  {
    console.log("No speech recognition");
    return;
  }

  try {
    SpeechGrammarList = window.SpeechGrammarList || webkitSpeechGrammarList;
  } catch (e) {
    SpeechGrammarList = null;
  }

  try {
    SpeechRecognitionEvent = window.SpeechRecognitionEvent || webkitSpeechRecognitionEvent;
  } catch (e) {
    SpeechRecognitionEvent = null;
  }

  speechRecognition = new SpeechRecognition();
  if (SpeechGrammarList) {
    // SpeechGrammarList is not currently available in Safari, and does not have any effect in any other browser.
    // This code is provided as a demonstration of possible capability. You may choose not to use it.

    words = words.map( (word) => word.replaceAll(/[^-a-zA-ZäüöÄÖÜß]/g, '') );
    words = words.filter( (word) => ! /\d/.test(word) && word.length > 3 );

    var speechRecognitionList = new SpeechGrammarList();
    var grammar = '#JSGF V1.0; grammar words; public <words> = ' + words.join(' | ') + ' ;'
    speechRecognitionList.addFromString(grammar, 1);
    speechRecognition.grammars = speechRecognitionList;
  }
  speechRecognition.continuous = false;
  speechRecognition.lang = 'de-DE';
  speechRecognition.interimResults = false;
  speechRecognition.maxAlternatives = 1;

  speechRecognition.onaudiostart = function( event ) {
    tab( 'recording-speech' );
  };

  speechRecognition.onresult = function( event ) {
    // The SpeechRecognitionEvent results property returns a SpeechRecognitionResultList object
    // The SpeechRecognitionResultList object contains SpeechRecognitionResult objects.
    // It has a getter so it can be accessed like an array
    // The first [0] returns the SpeechRecognitionResult at the last position.
    // Each SpeechRecognitionResult object contains SpeechRecognitionAlternative objects that contain individual results.
    // These also have getters so they can be accessed like arrays.
    // The second [0] returns the SpeechRecognitionAlternative at position 0.
    // We then return the transcript property of the SpeechRecognitionAlternative object
    var word = event.results[0][0].transcript;
    // diagnostic.textContent = 'Result received: ' + color + '.';
    // bg.style.backgroundColor = color;
    // console.log('word: '+ word +', confidence: ' + event.results[0][0].confidence);
    dom_search.value = word;
    search();
  };

  speechRecognition.onspeechend = function( event ) {
    speechRecognition.stop();
    tab( 'scan-product', dom_products_list );
  };

  speechRecognition.onnomatch = function( event ) {
    console.log('No match.');
  };

  speechRecognition.onerror = function( event ) {
    error('Fehler bei Spracherkennung', event.error);
  };

  dom_button_search_speech.observe( 'click', function( event ) {
    speechRecognition.start();
  } );

  dom_button_search_speech.show();

  $('button_search_abort_speech').observe( 'click', function( event ) {
    speechRecognition.stop();
    tab( 'scan-product' );
  } );
}

function saveBasarkaufbon() {
  localStorage.setItem( onlyInventory ? 'basarinventurbon' : 'basarkaufbon', JSON.stringify(basarkaufbon) );
}

function error( title, description = '' ) {
  $('error_title').update( title );
  $('error_description').update( description );
  $('error_details').update();
  tab( 'error' );
}

function ajax_error( response ) {
  let json = response.responseJSON;
  ajax.itan = response.responseJSON.next_itan;

  $('error_title').update( response.statusText );

  let description = $('error_description');
  description.update( json.comment );
  let details = $('error_details');
  details.update();
  if( json.stack )
    details.update( `
      <fieldset>
        <legend>Stack Trace</legend>
        <pre>${json.stack}</pre>
      </fieldset>
    ` );

  tab( 'error' );
}

function resumeScanning() {
  CodeScanner.resume();
  tab('scan-product');
}
/**
 * Fuzzy "and" search
 *
 * Versucht Einzahl/Mehrzahl zu ignorieren:
 * Apfel ~ Äpfel
 * Kartoffel ~ Kartoffeln
 * Keks ~ Kekse
 * Saft ~ Säfte
 * ...
 */
function search() {
  function canonify( string ) {
    return string.normalize( 'NFD' )
      .replace( /[\u0300-\u036f]/g, "" ) // ersetze diakritische Zeichen äöü -> aou
      .toLowerCase();
  }

  tableRows = dom_products_list.childElements()[0].childElements();
  let searchStrings = dom_search.value.split( /\s/ );

  const showAll = searchStrings.every( s => s === '' );

  if( showAll ) {
    dom_products_list_title.show();
    dom_products_search_results_title.hide();
  } else {
    dom_products_list_title.hide();
    dom_products_search_results_title.show();
  }

  searchStrings = searchStrings.map( s =>
    canonify(s.trim())
      .replace( /[sen]$/, '' ) // vermutliche Mehrzahl weg
  );

  let count = 0;
  allAvailable.forEach( function( product, index ) {
    let visible;
    if( showAll )
      visible = onlyInventory || product[0].ean === null;
    else {
      let target = canonify(product[0].produkt_name);
      // and-search
      visible = searchStrings.every( searchString => target.includes( searchString ) );
    }
    if( visible ) {
      tableRows[index].show();
      ++count;
    } else
      tableRows[index].hide();
  } );

  if( count )
    $('no-products-label').hide();
  else
    $('no-products-label').show();
}

function offerDeliveries( id ) {
  let deliveries = id.type === 'ean'
    ? availableByEan[id.ean]
    : allAvailable[id.index];

  if ( deliveries.length == 1 ) {
    pickDelivery(id, 0);
    return;
  }

  $('pick-delivery-produkt_name').textContent = deliveries[0].produkt_name;
  var deliveryList = new Element('table', { 'class': 'layout', 'width': '100%' });

  deliveries.forEach((candidate, index) => {
    var templateData = {
      id: JSON.stringify( id )
    , index: index
    , ...candidate
    };
    templateData.basarmenge
      = mult_view( candidate.basarmenge * candidate.verteilmult ) + ' ' + candidate.verteileinheit;
    templateData.lieferdatum = formatDate(new Date(templateData.lieferdatum));
    deliveryList.insert(deliveryTemplate.evaluate(templateData));
  });
  $('delivery-list').update(deliveryList);

  tab('pick-delivery');

}

function bestandText() {
  return mult_view( currentProduct.basarmenge * currentProduct.verteilmult ) + ' ' + currentProduct.verteileinheit;
}

function openEnterAmount() {
  let verteilmult = currentProduct.verteilmult;
  let bestand = currentProduct.basarmenge * verteilmult;
  $('produkt_name').textContent = currentProduct.produkt_name;
  $('lieferung').textContent = 'Lieferung vom ' + formatDate(new Date(currentProduct.lieferdatum)) + ': ' + currentProduct.bestellung;

  if( !onlyInventory )
    $('bestand').textContent = 'Rechnerisch im Basar: ' + ( bestand > 0 ? bestandText() : 'nichts mehr' );

  // Wiegeware: Menge leer lassen, damit wirklich gewogen wird. Sonst beim Kauf eine Einheit, bei der Inventur den Bestand vorgeben.
  let wert = null;
  if( onlyInventory ) {
    if( !currentProduct.wiegeware )
      wert = Math.max( bestand, 0 );
  } else if( !currentProduct.wiegeware )
    wert = bestand > 0 ? Math.min( verteilmult, bestand ) : verteilmult;
  mengeneingabe.oeffnen( {
    einheit: currentProduct.verteileinheit
  , schritt: verteilmult
  , wert: wert
  , min: onlyInventory ? 0 : wert
  , ziffernfeld: currentProduct.wiegeware
  } );
  tab( 'enter-amount', $('enter-amount') ); // ohne Seitenkopf, damit alles auf ein kleines Smartphone passt
  mengeneingabe.fokus();
}

// Dieselbe Lieferung steht in allAvailable und, falls sie einen Barcode hat, noch einmal in availableByEan
function updateDelivery( werte ) {
  Object.assign( currentProduct, werte );
  Object.values( availableByEan ).concat( allAvailable ).forEach( deliveries => {
    deliveries.forEach( delivery => {
      if( delivery.produkt_id === currentProduct.produkt_id && delivery.bestell_id === currentProduct.bestell_id )
        Object.assign( delivery, werte );
    } );
  } );
}

function amountPrice( menge ) {
  return (menge / currentProduct.verteilmult * currentProduct.endpreis).toFixed( 2 );
}

function amountValid( menge ) {
  return menge !== null && ( menge > 0 || onlyInventory );
}

function amountChanged( menge ) {
  let ergebnis = '';
  if( onlyInventory ) {
    ergebnis = 'Laut Foodsoft: ' + bestandText();
    if( menge !== null ) {
      let differenz = mult_view( menge - currentProduct.basarmenge * currentProduct.verteilmult );
      ergebnis += ' (' + ( differenz === '0' ? 'stimmt'
        : 'Unterschied: ' + ( differenz > 0 ? '+' : '' ) + differenz + ' ' + currentProduct.verteileinheit ) + ')';
    }
  } else
    ergebnis = 'Preis: ' + ( amountValid( menge ) ? amountPrice( menge ) : '–' );
  $('mengenergebnis').textContent = ergebnis;
  $('button_confirm').toggleClassName( 'disabled', !amountValid( menge ) );
}

function confirmAmount() {
  let menge = mengeneingabe.menge();
  if( !amountValid( menge ) )
    return;
  if( onlyInventory ) {
    book( 'inventur', menge, inventorySuccess );
    return;
  }
  // Gramm lassen sich nur ganz eingeben, also bei 212.5 g auch 213 g ohne Frage annehmen:
  let bestand = Math.round( currentProduct.basarmenge * currentProduct.verteilmult * 1000 ) / 1000;
  if( bestand > 0 && [ 'g', 'ml' ].includes( currentProduct.verteileinheit ) )
    bestand = Math.ceil( bestand );
  // Der Bestand stimmt nicht immer, also nur nachfragen:
  if( menge > bestand + 0.001 ) {
    $('confirm-amount-produkt_name').textContent = currentProduct.produkt_name;
    $('confirm-amount-frage').textContent
      = ( currentProduct.basarmenge > 0 ? `Im Basar sind rechnerisch nur ${bestandText()}.` : 'Laut Foodsoft ist davon nichts mehr im Basar.' )
      + ` Trotzdem ${mult_view( menge )} ${currentProduct.verteileinheit}?`;
    tab( 'confirm-amount' );
    return;
  }
  book( 'basarzuteilung', menge, buySuccess );
}

function book( action, menge, onBooked ) {
  if( wirdGebucht ) // doppelt getippt
    return;
  wirdGebucht = true;
  new Ajax.Request( ajax.url, {
    parameters: {
      action: action,
      produkt: currentProduct.produkt_id,
      bestellung: currentProduct.bestell_id,
      menge: menge,
      itan: ajax.itan
    },
    onSuccess: function(response) {
      let json = response.responseJSON;
      ajax.itan = json.next_itan;
      if( !ajax.itan ) {
        error( 'Keine neue ITAN erhalten!', JSON.stringify(json) );
        return;
      }
      if( !json.success ) {
        error( 'Unerwarteter Fehler!', JSON.stringify(json) );
        return;
      }
      onBooked( json, menge );
    },
    onFailure: function(response) {
      ajax_error( response );
    },
    onComplete: function() {
      wirdGebucht = false;
    }
  } ); // ajax
}

function pickDelivery( id, index ) {
  let chosenProduct = id.type === 'ean'
    ? availableByEan[id.ean][index]
    : allAvailable[id.index][index];
  currentProduct = { id: id, index: index, ...chosenProduct };
  openEnterAmount();
}

function addToBon( menge ) {
  let bon = {
    datum: new Date()
  , produkt: currentProduct.produkt_name
  , bestellung: currentProduct.bestellung
  , lieferdatum: new Date(currentProduct.lieferdatum)
  , menge: mult_view( menge ) + ' ' + currentProduct.verteileinheit
  , preis: amountPrice( menge )
  };

  displayBon(bon);
  basarkaufbon.push(bon);
  saveBasarkaufbon();
}

function bookingDone() {
  showProductsList();
  tab( 'success' );
  window.setTimeout(resumeScanning, 1500);
}

function buySuccess( json, menge ) {
  let verteilmult = currentProduct.verteilmult;
  // ohne Rundungsrest, sonst bleiben scheinbar 0.0001 g übrig
  let rest = Math.round( ( currentProduct.basarmenge * verteilmult - menge ) * 1000 ) / 1000;
  updateDelivery( { basarmenge: rest / verteilmult } );
  addToBon( menge );
  bookingDone();
}

function inventorySuccess( json, menge ) {
  updateDelivery( {
    inventur_menge: json.menge / currentProduct.verteilmult
  , inventur_zeitpunkt: sqlFormatDate(new Date())
  , inventur_gruppen_id: json.gruppen_id
  } );
  addToBon( menge );
  bookingDone();
}

var CodeScanner = {
  RunState: {
    UnInit: -1
  , Stopped: 0
  , Running: 1
  , Paused: 2
  },

  start: function() {
    if( this.runState === this.RunState.Running )
      return;
    if( this.runState === this.RunState.Paused ) {
      this.resume();
      return;
    }

    var self = this;
    Quagga.init(this.state, function(err) {
      if (err) {
        self.runState = self.RunState.UnInit;
        return self.handleError(err);
      }
      self.runState = self.RunState.Running;
      //Quagga.registerResultCollector(resultCollector);
      //App.attachListeners();
      self.checkCapabilities();
      Quagga.start();
    });
  },
  handleError: function(err) {
    console.log(err);
  },
  checkCapabilities: function() {
    var track = Quagga.CameraAccess.getActiveTrack();
    if( ! track )
      return;
    var capabilities = {};
    if (typeof track.getCapabilities === 'function') {
        capabilities = track.getCapabilities();
    }
    // window.alert( 'capabilities: '+ JSON.stringify(capabilities) );
    // this.applySettingsVisibility('zoom', capabilities.zoom);
    // this.applySettingsVisibility('torch', capabilities.torch);
    track.applyConstraints( {advanced:[{focusMode: 'continuous'}]} );
    track.applyConstraints( {advanced:[{zoom: 2}]} );
  },
  resume: function() {
    if( this.runState === this.RunState.UnInit )
      return;
    if( this.runState === this.RunState.Stopped ) {
      this.start();
      return;
    }
    if( this.runState === this.RunState.Running )
      return;
    this.runState = this.RunState.Running;
    this.checkCapabilities();
    Quagga.start();
  },
  pause: function() {
    if( this.runState !== this.RunState.Running )
      return;
    this.runState = this.RunState.Paused;
    Quagga.pause();
  },
  stop: function() {
    if( this.runState === this.RunState.UnInit )
      return;
    if( this.runState === this.RunState.Stopped )
      return;
    this.runState = this.RunState.Stopped;
    Quagga.stop();
  },
  runState: -1 /* RunState.UnInit */,
  state: {
    inputStream: {
      type : "LiveStream",
      constraints: {
        width: {min: 600},
        height: {min: 600},
        facingMode: "environment",
        aspectRatio: {min: 0.5, max: 1}
      },
    },
    locator: {
      patchSize: "medium",
      halfSample: true
    },
    numOfWorkers: 2,
    frequency: 10,
    decoder: {
      readers : [
        "ean_reader"
      , "ean_8_reader"
      ]
    },
    locate: true
  },
};

function handleQuaggaDetected( result ) {
  var code = result.codeResult.code;
  if( ! (code in availableByEan) ) {
    console.log(code + " NOT FOUND");
    return;
  }
  Quagga.pause();
  offerDeliveries( {type: 'ean', ean: code} );
}

let visibilityApi = null;
if( typeof document.hidden !== "undefined" ) { // Opera 12.10 and Firefox 18 and later support
  visibilityApi = {
    hidden: "hidden"
  , visibilityChange: "visibilitychange"
  };
} else if( typeof document.msHidden !== "undefined" ) {
  visibilityApi = {
    hidden: "msHidden"
  , visibilityChange: "msvisibilitychange"
  };
} else if( typeof document.webkitHidden !== "undefined" ) {
  visibilityApi = {
    hidden: "webkitHidden"
  , visibilityChange: "webkitvisibilitychange"
  };
}

function updateScannerPaused() {
  if( documentHidden )
    CodeScanner.stop();
  else if( scannerOffView ) {
    CodeScanner.pause();
  } else {
    CodeScanner.resume();
  }
}

function handleVisibilityChange() {
  documentHidden = document[visibilityApi.hidden];
  updateScannerPaused();
}

function onDomReady() {
  evaluateDom();
  initBasarkaufbon();
  initProductsList();

  if (visibilityApi)
    document.observe(visibilityApi.visibilityChange, handleVisibilityChange);

  tab('scan-product');

  dom_search.observe( 'keyup', search );
  dom_search.observe( 'change', search );

  $('button_search_clear').observe( 'click', function( event ) {
    dom_search.value = '';
    search();
  } );

  $('button_pick-delivery_cancel').observe('click', resumeScanning);

  $('button_cancel').observe('click', resumeScanning);
  $('button_error_reset').observe('click', resumeScanning);

  mengeneingabe = new Mengeneingabe( $('mengeneingabe'), { bei_aenderung: amountChanged, bei_enter: confirmAmount } );
  $('button_confirm').observe( 'click', confirmAmount );
  $('button_confirm-amount_change').observe( 'click', () => tab( 'enter-amount', $('enter-amount') ) );
  $('button_confirm-amount_buy').observe( 'click', () => book( 'basarzuteilung', mengeneingabe.menge(), buySuccess ) );

  var target = $('scanner-viewport');
  CodeScanner.state.inputStream.target = target;
  CodeScanner.start();

  // define an observer instance
  var scannerVisibleObserver = new IntersectionObserver(function( entries, opts ) {
    scannerOffView = !entries[0].isIntersecting;
    updateScannerPaused();
  }, {
    root: null,
    threshold: 0.8
  });

  scannerVisibleObserver.observe( $('scanner-viewport') );

  Quagga.onProcessed(function(result) {
    var drawingCtx = Quagga.canvas.ctx.overlay,
        drawingCanvas = Quagga.canvas.dom.overlay;

    if (result) {
      drawingCtx.clearRect(0, 0, parseInt(drawingCanvas.getAttribute("width")), parseInt(drawingCanvas.getAttribute("height")));
      if (result.boxes) {
          // window.alert('drawingCanvas: ' + drawingCanvas.getAttribute("width") + ' x ' + drawingCanvas.getAttribute("height"));
          result.boxes.filter(function (box) {
              return box !== result.box;
          }).forEach(function (box) {
              Quagga.ImageDebug.drawPath(box, {x: 0, y: 1}, drawingCtx, {color: "orange", lineWidth: 2});
          });
      }

      if (result.box) {
          Quagga.ImageDebug.drawPath(result.box, {x: 0, y: 1}, drawingCtx, {color: "green", lineWidth: 5});
      }

      if (result.codeResult && result.codeResult.code) {
          Quagga.ImageDebug.drawPath(result.line, {x: 'x', y: 'y'}, drawingCtx, {color: 'red', lineWidth: 10});
      }
    }
  } )

  Quagga.onDetected(handleQuaggaDetected);
}

if (document.readyState === 'loading') {  // Loading hasn't finished yet
  document.observe('DOMContentLoaded', onDomReady);
} else {  // `DOMContentLoaded` has already fired
  onDomReady();
}
JS);
?>
