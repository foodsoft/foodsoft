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

//
// verteilung.php
//
// zeigt verteilung eines oder aller produkte einer bestellung auf die gruppen an
// und erlaubt aenderung der verteilmengen.

//error_reporting(E_ALL); // alle Fehler anzeigen

assert( $angemeldet ) or exit();
need_http_var('bestell_id','u',true);
get_http_var('produkt_id','u',0, true);

$status = sql_bestellung_status( $bestell_id );

$editable = ( $status == STATUS_VERTEILT and hat_dienst(1,3,4,5) );

nur_fuer_dienst(1,3,4,5);

get_http_var( 'druck', 'u', 0, true );
if( $druck or $readonly )
  $editable = false;
if( !$editable && $status < STATUS_ABGERECHNET )
  $druck = 1;

// ein einzelnes Produkt speichern, ohne die Seite neu zu laden (js/verteilliste.js, Aufruf ueber download=produktverteilung)
//
get_http_var( 'action', 'w', '' );
if( $action === 'produkt_speichern' ) {
  header( 'Content-Type: application/json' );
  need( $editable, 'Die Verteilung kann nicht mehr geändert werden.' );
  need_http_var( 'nur_produkt_id', 'U' );
  $ergebnis = update_distribution( $bestell_id, $nur_produkt_id );
  echo json_encode( [
    'success' => true
  , 'werte' => (object) $ergebnis['werte']
  , 'konflikte' => array_map( function( $k ) { return html_entity_decode( $k, ENT_QUOTES, 'UTF-8' ); }, $ergebnis['konflikte'] )
  , 'next_itan' => get_itan()
  ] );
  exit();
}

setWikiHelpTopic( "foodsoft:verteilung" );

if( $status < STATUS_LIEFERANT ) {
  ?> <h1>Bestellmengen</h1> <?php
} else {
  if( $produkt_id ) {
    ?> <h1>Produktverteilung</h1> <?php
  } else {
    ?> <h1>Verteilliste</h1> <?php
  }
}
bestellung_overview( $bestell_id );


// aktionen verarbeiten; hier: liefer/verteilmengen aendern:
//
$editable or $action = '';
switch( $action ) {
  case 'update_distribution':
    $konflikte = update_distribution( $bestell_id, $produkt_id )['konflikte'];
    if( $konflikte ) {
      div_msg( 'warn', 'Nicht gespeichert, weil jemand anderes die Menge inzwischen geändert hat. Bitte prüfen:<ul><li>'
                       . implode( '</li><li>', $konflikte ) . '</li></ul>' );
    }
    break;
}

// Das Formular schickt alle Mengen zurueck, auch die unveraenderten. Gespeichert wird nur, was gegenueber der Anzeige
// geaendert wurde: sonst wuerden Basarkaeufe und Aenderungen anderer rueckgaengig gemacht, die nach dem Oeffnen der
// Liste dazugekommen sind.
//
// rueckgabe: 'konflikte': Meldungen zu nicht gespeicherten Mengen; 'werte': jetzt gueltiger Wert je geaendertem Feld
//
function update_distribution( $bestell_id, $produkt_id ) {
  $konflikte = [];
  $werte = [];

  foreach( sql_bestellung_produkte( [
      'bestell_id' => $bestell_id
    , 'produkt_id' => $produkt_id] )
    as $produkt ) {
    $produkt_id = $produkt['produkt_id'];
    $verteilmult = $produkt['kan_verteilmult'];
    $verteileinheit = $produkt['kan_verteileinheit'];

    $feldname = "ausgangswerte_{$bestell_id}_{$produkt_id}";
    if( ! get_http_var( $feldname, 'R' ) )
      continue;  // Produkt war nicht im Formular
    $ausgangswerte = json_decode( $GLOBALS[$feldname], true );
    need( is_array( $ausgangswerte ), 'fehlerhaftes Formular uebergeben' );

    // liefert [ angezeigter Wert, neuer Wert ], oder null falls das Feld fehlt oder nicht geaendert wurde:
    $aenderung = function( $feldname ) use( & $ausgangswerte ) {
      if( ! isset( $ausgangswerte[$feldname] ) || ! get_http_var( $feldname, 'f' ) )
        return null;
      $alt = (float) $ausgangswerte[$feldname];
      $neu = (float) $GLOBALS[$feldname];
      return abs( $neu - $alt ) < 0.0005 ? null : [ $alt, $neu ];
    };

    // hat inzwischen jemand anderes dieselbe Menge geaendert?
    $konflikt = function( $was, $alt, $neu, $aktuell ) use( & $konflikte, $produkt, $verteileinheit ) {
      if( abs( $aktuell - $alt ) < 0.0005 )
        return false;
      if( abs( $aktuell - $neu ) >= 0.0005 )
        $konflikte[] = "{$produkt['produkt_name']}, $was: inzwischen " . mult2string( $aktuell )
                       . " $verteileinheit statt " . mult2string( $alt ) . ", deine Eingabe war " . mult2string( $neu );
      return true;
    };

    if( $a = $aenderung( "liefermenge_{$bestell_id}_{$produkt_id}" ) ) {
      [ $alt, $neu ] = $a;
      $liefermenge = $produkt['liefermenge'];
      if( ! $konflikt( 'Liefermenge', $alt, $neu, (float) sprintf( '%d', $liefermenge * $verteilmult ) ) ) {
        sql_change_liefermenge( $bestell_id, $produkt_id, $neu / $verteilmult );
        $liefermenge = round( $neu / $verteilmult, 3 );
      }
      $werte["liefermenge_{$bestell_id}_{$produkt_id}"] = sprintf( '%d', $liefermenge * $verteilmult );
    }

    $gruppen = sql_gruppen( array( 'bestell_id' => $bestell_id, 'produkt_id' => $produkt_id ) );
    $gruppen[] = array( 'id' => sql_muell_id() );
    // in der Liste hinzugefuegte Gruppen: angezeigt war 0. Hat die Gruppe inzwischen etwas, ist sie schon in $gruppen, und
    // $konflikt() verhindert das Ueberschreiben.
    if( get_http_var( "neue_gruppen_{$bestell_id}_{$produkt_id}", '/^[0-9,]*$/' ) ) {
      foreach( array_unique( explode( ',', $GLOBALS["neue_gruppen_{$bestell_id}_{$produkt_id}"] ) ) as $id ) {
        if( ! (int) $id || isset( $ausgangswerte["menge_{$bestell_id}_{$produkt_id}_{$id}"] ) )
          continue;
        need( sql_gruppe_aktiv( $id ) && $id != sql_basar_id(), 'keine aktive Gruppe' );
        $ausgangswerte["menge_{$bestell_id}_{$produkt_id}_{$id}"] = 0;
        $ausgangswerte["basarmenge_{$bestell_id}_{$produkt_id}_{$id}"] = 0;
        if( ! in_array( $id, array_column( $gruppen, 'id' ) ) )
          $gruppen[] = array( 'id' => $id );
      }
    }
    foreach( $gruppen as $gruppe ) {
      $gruppen_id = $gruppe['id'];

      if( $a = $aenderung( "menge_{$bestell_id}_{$produkt_id}_{$gruppen_id}" ) ) {
        [ $alt, $neu ] = $a;
        $mengen = sql_select_single_row( select_bestellung_produkte( [
              'bestell_id' => $bestell_id
            , 'produkt_id' => $produkt_id
            , 'gruppen_id' => $gruppen_id
            ] )
          , true );
        $ist_muell = ( $gruppen_id == sql_muell_id() );
        $aktuell = $mengen ? $mengen[ $ist_muell ? 'muellmenge' : 'verteilmenge' ] * $verteilmult : 0;
        $was = $ist_muell ? 'Müll' : 'Gruppe ' . $gruppen_id % 1000;
        if( ! $konflikt( $was, $alt, $neu, (float) mult2string( $aktuell ) ) ) {
          sql_change_verteilmenge( $bestell_id, $produkt_id, $gruppen_id, $neu / $verteilmult );
          // die Datenbank rundet auf drei Nachkommastellen einer V-Einheit:
          $aktuell = round( $neu / $verteilmult, 3 ) * $verteilmult;
        }
        $werte["menge_{$bestell_id}_{$produkt_id}_{$gruppen_id}"] = mult2string( $aktuell );
      }

      if( $a = $aenderung( "basarmenge_{$bestell_id}_{$produkt_id}_{$gruppen_id}" ) ) {
        [ $alt, $neu ] = $a;
        // Alte Basarbuchungen bleiben erhalten, buche Differenz zur Anzeige:
        sql_basar2group( $gruppen_id, $produkt_id, $bestell_id, ( $neu - $alt ) / $verteilmult );
        $werte["basarmenge_{$bestell_id}_{$produkt_id}_{$gruppen_id}"] = mult2string( $neu );
      }
    }
  }

  return [ 'konflikte' => $konflikte, 'werte' => $werte ];
}

medskip();

if( $editable ) {
  // autocomplete=off: sonst behaelt der Browser beim Neuladen alte Mengen in den Feldern
  // nur geaenderte Mengen abschicken: grosse Bestellungen haben sonst mehr Felder, als PHP annimmt (max_input_vars)
  open_javascript( "
    function nur_geaenderte_senden( form ) {
      var unveraendert = \$A( form.elements ).filter( function( e ) {
        return e.name && ! e.disabled && ( e.type == 'text' || e.type == 'number' ) && e.value === e.defaultValue;
      } );
      unveraendert.each( function( e ) { e.disabled = true; } );
      // nach dem Abschicken wieder freigeben, falls die Seite stehen bleibt:
      setTimeout( function() { unveraendert.each( function( e ) { e.disabled = false; } ); }, 0 );
    }
  " );
  $auswahl = array();
  foreach( sql_gruppen( array( 'aktiv' => 'true' ) ) as $gruppe ) {
    if( $gruppe['id'] != sql_basar_id() && $gruppe['id'] != sql_muell_id() )
      $auswahl[] = array( (int) $gruppe['id'], html_entity_decode( "{$gruppe['gruppennummer']} {$gruppe['name']}", ENT_QUOTES, 'UTF-8' ) );
  }
  open_javascript( 'var verteilliste_gruppen = ' . json_encode( $auswahl, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ) . ';' );
  open_tag( 'script', '', "type='text/javascript' src='$foodsoftdir/" . mit_version( 'js/verteilliste.js' ) . "'" );
  close_tag( 'script' );
  $url = preg_replace( '/&amp;/', '&', fc_link( 'self', [ 'download' => 'produktverteilung', 'context' => 'action' ] ) );
  open_javascript( 'verteilliste.start( ' . json_encode( [ 'url' => $url, 'bestell_id' => (int) $bestell_id ], JSON_HEX_TAG ) . ' );' );
  open_div( 'verteil_stand', "id='verteil_stand'", '' );
  open_form( [ 'attr' => "autocomplete='off' onsubmit='nur_geaenderte_senden( this );'" ], 'action=update_distribution' );
  floating_submission_button();
}

if( $druck ) {
  $lieferant_id = sql_bestellung_lieferant_id( $bestell_id );
  $lieferant = sql_lieferant( $lieferant_id );

  $druck = $lieferant['distribution_druck_preisspalte'] ? Distribution_Druck::Menge_Preis : Distribution_Druck::Menge;
} else {
  $druck = Distribution_Druck::Nein;
}

open_table('list');
  distribution_tabellenkopf($status, $druck);

  // Reihenfolge haengt nicht von den Mengen ab, sonst wandern Produkte beim Uebertragen gegenueber dem Ausdruck
  $einzelprodukt_id = $produkt_id;
  $einmal_zugeteilt = array();
  if( $editable ) {
    foreach( sql_bestellzuordnungen( array( 'bestell_id' => $bestell_id, 'art' => BESTELLZUORDNUNG_ART_ZUTEILUNGEN ) ) as $zuteilung )
      $einmal_zugeteilt[ $zuteilung['produkt_id'] ] = true;
  }
  foreach( sql_bestellung_produkte( [
      'bestell_id' => $bestell_id
    , 'produkt_id' => $einzelprodukt_id]
    , 'produktgruppen.name, produkte.name' )
    as $produkt ) {
    if( $status < STATUS_LIEFERANT) {
      if ( $produkt['gesamtbestellmenge'] < 0.001 )
        continue;
    } else {
      if( ( $produkt['liefermenge'] < 0.001 ) and ( $produkt['verteilmenge'] < 0.001 ) and ! ( $editable and $einzelprodukt_id ) ) {
        // stand das Produkt mit einer Menge auf dem Zettel, bleibt beim Uebertragen sein Platz sichtbar
        if( isset( $einmal_zugeteilt[ $produkt['produkt_id'] ] ) )
          distribution_nicht_geliefert( $bestell_id, $produkt );
        continue;
      }
    }

    $produkt_id = $produkt['produkt_id'];

    open_tag( 'tbody' );
      distribution_produktdaten( $status, $bestell_id, $produkt_id, $druck );
      distribution_view( $status, $bestell_id, $produkt_id, $editable, $druck );
      open_tr();
        open_td( 'medskip noleft noright notop nobottom', "colspan='".(6 + ($druck !== Distribution_Druck::Nein ? $druck->value + 2 : 0) )."'", '' );
      close_tr();
    close_tag( 'tbody' );
  }
close_table();

if( $editable ) {
  close_form();
  bigskip();  // unten liegt der Stand ueber der Seite
  bigskip();
}

?>
