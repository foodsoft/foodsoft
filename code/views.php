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

//This file defines views for foodsoft data


function number_selector($name, $min, $max, $selected, $format, $to_stdout = true ){
  global $input_event_handlers;
  $s = "<select name='$name' $input_event_handlers>";
  for ($i=$min; $i <= $max; $i++) {
         if ($i == $selected) $select_str="selected";
              else $select_str = "";
         $s .= "<option value='".$i."' ".$select_str.">".sprintf($format,$i)."</option>\n";
  }
  $s .= "</select>";
  if( $to_stdout )
    echo $s;
  return $s;
}
/**
 * Stellt eine komplette Editiermöglichkeit für
 * Datum und Uhrzeit zur Verfügung.
 * Muss in ein Formluar eingebaut werden
 * Die Elemente des Datums stehen dann zur Verfügung als
 *   <prefix>_minute
 *   <prefix>_stunde
 *   <prefix>_tag
 *   <prefix>_monat
 *   <prefix>_jahr
 */
function date_time_selector($sql_date, $prefix, $show_time=true, $to_stdout = true ) {
  echo "<!-- sql_date :$sql_date -->";
  $datum = date_parse($sql_date);

  $s = "
    <table class='inner'>
                  <tr>
                     <td><label>Datum:</label></td>
                      <td style='white-space:nowrap;'>
    ". date_selector($prefix."_tag", $datum['day'],$prefix."_monat", $datum['month'], $prefix."_jahr", $datum['year'], false) ."
                   </td>
       </tr>
  ";
  if( $show_time ) {
    $s .= "
         <tr>
                   <td><label>Zeit:</label></td>
                           <td style='white-space:nowrap;'>
      ". time_selector($prefix."_stunde", $datum['hour'],$prefix."_minute", $datum['minute'], false ) ."
                           </td>
                       </tr>
    ";
  }
  $s .= "</table>";
  if( $to_stdout )
    echo $s;
  return $s;
}

function date_selector($tag_feld, $tag, $monat_feld, $monat, $jahr_feld, $jahr, $to_stdout = true ){
  $s = number_selector($tag_feld, 1, 31, $tag,"%02d",false);
  $s .= '.';
  $s .= number_selector($monat_feld,1, 12, $monat,"%02d",false);
  $s .= '.';
  $s .=  number_selector($jahr_feld, 2009, date("Y")+1, $jahr,"%04d",false);
  if( $to_stdout )
    echo $s;
  return $s;
}
function time_selector($stunde_feld, $stunde, $minute_feld, $minute, $to_stdout = true ){
  $s =  number_selector($stunde_feld, 0, 23, $stunde,"%02d",false);
  $s .= '.';
  $s .= number_selector($minute_feld,0, 59, $minute,"%02d",false);
  if( $to_stdout )
    echo $s;
  return $s;
}

//////////////////
//
// views for "primitive" types:
// they will return a suitable string, not print to stdout directly!
//

function int_view( $num, $fieldname = false, $size = 6, $transmit = true, $edit_if_fieldname = true, $attr = '' ) {
  global $input_event_handlers;
  $num = sprintf( "%d", $num );
  $transmit = $transmit ? "name='$fieldname'" : '';
  $id = $fieldname ? "id='$fieldname'" : '';
  if( $fieldname && $edit_if_fieldname)
    return "<input type='text' class='int number' size='$size' $transmit $id value='$num' $attr $input_event_handlers>";
  else
    return "<span class='int number' $id>$num</span>";
}

function price_view( $price, $fieldname = false, $transmit = true, $edit_if_fieldname = true, $decimals = 2, $id = NULL ) {
  global $input_event_handlers;
  $price = price2string( $price, $decimals );
  $transmit = $transmit ? "name='$fieldname'" : '';
  if( is_null( $id ) ) {
    $id = $fieldname;
  }
  if( $id ) {
    $id = "id='$id'";
  }
  if( $fieldname && $edit_if_fieldname )
    return "<input type='text' class='price number' size='8' placeholder='0.00' $transmit $id value='$price' $input_event_handlers>";
  else
    return "<span class='price number' $id>$price</span>";
}

// mult_view: erlaube bis zu 3 nachkommastellen; aber nur anzeigen, wenn noetig:
//
function mult_view( $mult, $fieldname = false, $transmit = true, $edit_if_fieldname = true, $attr = '', $step = 1 ) {
  global $input_event_handlers;
  $mult = mult2string( $mult );
  $transmit = $transmit ? "name='$fieldname'" : '';
  $id = $fieldname ? "id='$fieldname'" : '';
  if( $fieldname && $edit_if_fieldname )
    return "<input type='number' class='number' size='8' step='$step' $transmit $id value='$mult' $attr $input_event_handlers>";
  else
    return "<span class='number' $id>$mult</span>";
}

function gebindegroesse_view( $pr /* a row from table produktpreise */ ) {
   $s = "{$pr['gebindegroesse']} * {$pr['verteileinheit_anzeige']}";
   if( $pr['verteileinheit_anzeige'] != $pr['liefereinheit_anzeige'] ) {
     $s .= "<span class='quad small'>(" . mult_view( $pr['gebindegroesse'] / $pr['lv_faktor'] ) . " * {$pr['liefereinheit_anzeige']})</span>";
   }
   return $s;
}

function string_view( $text, $length = 20, $fieldname = false, $attr = '', $edit_if_fieldname = true, $extra_class = '' ) {
  global $input_event_handlers;
  $id = $fieldname ? "id='$fieldname'" : '';
  if( $fieldname && $edit_if_fieldname )
    return "<input type='text' class='string $extra_class' size='$length' name='$fieldname' value='$text' $id $attr $input_event_handlers>";
  else
    return "<span class='string $extra_class' $id>$text</span>";
}

function code_view( $code, $cols = 40, $rows = 10, $fieldname = false, $attr = '', $edit_if_fieldname = true, $extra_class = '' ) {
  global $input_event_handlers;
  $id = $fieldname ? "id='$fieldname'" : '';
  $readonly = !($fieldname && $edit_if_fieldname) ? 'readonly' : '';
  return "<textarea class='code $extra_class' cols='$cols' rows='$rows' spellcheck='false' $readonly name='$fieldname' $id $attr $input_event_handlers>"
  . htmlspecialchars( $code, ENT_QUOTES, 'UTF-8' )
  . "</textarea>";
}

function flag_view( $flag, $fieldname = false, $attr = '', $edit_if_fieldname = true, $extra_class = '' ) {
  global $input_event_handlers;
  $id = $fieldname ? "id='$fieldname'" : '';
  if( $fieldname && $edit_if_fieldname )
    return "<input type='checkbox' class='flag $extra_class' name='$fieldname' value='1' ".($flag ? 'checked ' : '')."$id $attr $input_event_handlers>";
  else
    return "<input type='checkbox' class='flag $extra_class' disabled ".($flag ? 'checked ' : '')."$id $attr>";
}

function ean_view( $ean, $length = 20, $fieldname = false, $attr = '', $with_links = false ) {
  global $input_event_handlers;
  if ( $fieldname )
    return "<input type='text' class='ean' size='$length' name='$fieldname' value='$ean' $attr $input_event_handlers>";

  $s = "<span class='ean'>$ean</span> ";
  if ($with_links)
    $s .= ean_links ($ean);
  return $s;
}

function ean_links( $ean ) {
  if (!$ean)
    return '';
  $s = '';
  $s .= "<a title='Google' target='_blank' href='http://google.de/search?q=$ean'>[g]</a>";
  $s .= "<a title='Google Images' target='_blank' href='http://google.de/search?tbm=isch&q=$ean'>[i]</a>";
  // $s .= "<a target='_blank' href='http://upcdatabase.com/item/$ean'>[u]</a>";
  return $s;
}

function date_time_view( $datetime, $fieldname = '' ) {
  global $mysqljetzt;
  if( ! $datetime )
    $datetime = $mysqljetzt;
  if( $fieldname ) {
    sscanf( $datetime, '%u-%u-%u %u:%u', $year, $month, $day, $hour, $minute );
    return date_selector( $fieldname.'_day', $day, $fieldname.'_month', $month, $fieldname.'_year', $year, false )
           .' '. time_selector( $fieldname.'_hour', $hour, $fieldname.'_minute', $minute, false );
  } else {
    return "<span class='datetime'>$datetime</span>";
  }
}
function date_view( $date, $fieldname = '' ) {
  global $mysqlheute;
  if( ! $date )
    $date = $mysqlheute;
  if( $fieldname ) {
    sscanf( $date, '%u-%u-%u', $year, $month, $day );
    return date_selector( $fieldname.'_day', $day, $fieldname.'_month', $month, $fieldname.'_year', $year, false );
  } else {
    return "<span class='date'>$date</span>";
  }
}

function produktgruppe_view( $produktgruppen_id = 0, $fieldname = false ) {
  global $input_event_handlers, $window_id;
  if( $fieldname ) {
    return "<select name='$fieldname' $input_event_handlers>".optionen_produktgruppen( $produktgruppen_id )."</select>";
  } else {
    $text = ( $produktgruppen_id ? sql_produktgruppen_name( $produktgruppen_id ) : '-' );
    if( $produktgruppen_id and ( $window_id != 'produktgruppen' ) )
      return fc_link( 'produktgruppen', array( 'class' => 'href', 'text' => $text ) );
    else
      return $text;
  }
}

function gruppe_view( $gruppen_id = 0, $fieldname = '', $keys = array( 'aktiv' => 'true' ), $option_0 = '' ) {
  global $input_event_handlers, $window_id;
  if( $fieldname ) {
    return "<select name='$fieldname' $input_event_handlers>".optionen_gruppen( $gruppen_id, $keys, $option_0 )."</select>";
  } else {
    $text = ( $gruppen_id ? sql_gruppenname( $gruppen_id )." (".sql_gruppennummer( $gruppen_id ).")" : $option_0 );
    if(  $gruppen_id and ( $window_id != 'gruppenmitglieder' ) )
      return fc_link( 'gruppenmitglieder', array( 'class' => 'href', 'gruppen_id' => $gruppen_id, 'text' => $text ) );
    else
      return $text;
  }
}

function konto_view( $konto_id = 0, $fieldname = '' ) {
  global $input_event_handlers, $window;
  if( $fieldname ) {
    return "<select name='$fieldname' $input_event_handlers>".optionen_konten( $konto_id )."</select>";
  } else {
    $text = ( $konto_id ? sql_kontoname( $konto_id ) : '-' );
    if( $window != 'konto' )
      return fc_link( 'konto', array( 'class' => 'href', 'konto_id' => $konto_id, 'text' => $text ) );
    else
      return $text;
  }
}

function kontoauszug_view( $konto_id = 0, $auszug_jahr = '', $auszug_nr = '', $fieldname = '' ) {
  global $input_event_handlers, $window;
  if( $fieldname ) {
    return "Jahr: ".int_view( $auszug_jahr, $fieldname.'_jahr' )
         . " / Nr.: " .int_view( $auszug_nr, $fieldname.'_nr' );
  } else {
    $text = "$auszug_jahr / $auszug_nr";
    if( $konto_id and ( $window != 'konto' ) )
      return fc_link( 'kontoauszug', array( 'class' => 'href', 'konto_id' => $konto_id, 'text' => $text
                                          , 'auszug_jahr' => $auszug_jahr, 'auszug_nr' => $auszug_nr ) );
    else
      return $text;
  }
}

function lieferant_view( $lieferant_id, $fieldname = '', $option_0 = '' ) {
  global $input_event_handlers, $window_id;
  if( $fieldname ) {
    return "<select name='$fieldname' $input_event_handlers>".optionen_lieferanten( $lieferant_id, $option_0 )."</select>";
  } else {
    $text = ( $lieferant_id ? sql_lieferant_name( $lieferant_id ) : $option_0 );
    if( $window_id != 'edit_lieferant' )
      return fc_link( 'edit_lieferant', array( 'class' => 'href', 'lieferanten_id' => $lieferant_id, 'text' => $text ) );
    else
      return $text;
  }
}

function gruppenkonto_view($gruppen_id, $meinkonto) {
  $kontostand = kontostand($gruppen_id);
  $pfandkontostand = pfandkontostand($gruppen_id);

  $aufschlag_anzeigen = ( sql_bestellungen( 'aufschlag_prozent > 0' ) ? true : false );
  benchmarkTimestamp();
  $cols = 9;
  open_table('list');
    open_tr( 'groupofrows_top' );
      open_th( '', '', 'Typ' );
      open_th( '', '', 'Valuta' );
      open_th( '', '', 'Buchung' );
      open_th( 'solidright', '', 'Informationen' );
      open_th( 'center solidright', "colspan='3'", 'Pfand' );
      open_th( 'solidright', ( $aufschlag_anzeigen ? "colspan='2'" : '' ), 'Waren' );
      open_th( 'solidright', '', 'Buchung' );
      open_th( 'solidright', '', 'Kontostand' );
    open_tr( 'groupofrows_bottom' );
      open_th();
      open_th();
      open_th();
      open_th( 'solidright' );
      open_th( '', '', 'Kauf' );
      open_th( '', '', 'Rückgabe' );
      open_th( 'solidright', '', 'Konto' );
      if( $aufschlag_anzeigen ) {
        open_th( '', '', 'Wert' );
        open_th( 'solidright', '', 'Aufschlag' );
        $cols++;
      } else {
        open_th( 'solidright', '', 'Wert' );
      }
      open_th();
      open_th( 'solidright' );
    open_tr( 'summe' );
      open_td( 'left solidright', "colspan='6'", 'Kontostand:' );
      open_td( 'number solidright', '', price_view( $pfandkontostand ) );
      open_td( 'solidright', ( $aufschlag_anzeigen ? "colspan='3'" : "colspan='2'" ) );
      open_td( 'number solidright', '', price_view( $kontostand ) );

    $konto_result = sql_transactions( $gruppen_id, 0 );
    benchmarkTimestamp(__LINE__);

    $vert_result = sql_bestellungen_soll_gruppe( $gruppen_id );
    benchmarkTimestamp(__LINE__);

    $summe = $kontostand;
    $pfandsumme = $pfandkontostand;
    $konto_row = current($konto_result);
    $vert_row = current($vert_result);
    while( $vert_row or $konto_row ) {
      open_tr();

      //Mische Einträge aus Kontobewegungen und Verteilzuordnung zusammen
      if( ( $vert_row ? $vert_row['valuta_kan'] : '0' ) > ( $konto_row ? $konto_row['valuta_kan'] : '0' ) ) {

        $pfand_leer_soll = $vert_row['pfand_leer_brutto_soll'];
        $pfand_voll_soll = $vert_row['pfand_voll_brutto_soll'];
        $pfand_soll = $pfand_leer_soll + $pfand_voll_soll;
        $waren_soll = $vert_row['waren_brutto_soll'];
        $aufschlag_soll = $vert_row['aufschlag_soll'];
        $soll = $pfand_soll + $waren_soll + $aufschlag_soll;
        $have_pfand = false;

        open_td('bold', '', 'Bestellung' );
        open_td('', '', $vert_row['valuta_trad'] );
        open_td('', '', $vert_row['lieferdatum_trad'] );
        open_td('solidright', '', 'Bestellung '. fc_link( 'lieferschein', array(
          'class' => 'href', 'text' => $vert_row['name'], 'title' => 'zum Lieferschein...'
        , 'bestell_id' => $vert_row['gesamtbestellung_id'] , 'gruppen_id' => $gruppen_id
        , 'spalten' => ( PR_COL_NAME | PR_COL_BESTELLMENGE | PR_COL_VPREIS | PR_COL_ENDPREIS | PR_COL_LIEFERMENGE | PR_COL_BASARMENGE | PR_COL_VSUMME | PR_COL_ENDSUMME )
        ) ) );
        open_td( 'number' );
          if( abs( $pfand_voll_soll ) > 0.005 ) {
            echo price_view( $pfand_voll_soll );
            $have_pfand = true;
          }
        open_td( 'number' );
          if( abs( $pfand_leer_soll ) > 0.005 ) {
            echo price_view( $pfand_leer_soll );
            $have_pfand = true;
          }
        open_td( 'number solidright', '', $have_pfand ? price_view( $pfandsumme ) : '' );
        open_td( 'number', '', price_view( $waren_soll ) );
        if( $aufschlag_anzeigen ) {
          open_td( 'number', '', price_view( $aufschlag_soll ) );
        }
        open_td( 'solidleft solidright number bold', '', price_view( $soll ) );
        open_td( 'solidright number', '', price_view( $summe ) );

        $summe -= $soll;
        $pfandsumme -= $pfand_soll;
        $vert_row = next($vert_result);

      } else {

        $k_id = $konto_row['konterbuchung_id'];
        open_td( 'bold' );
          if( $k_id >= 0 ) {
            $text = ( $konto_row['summe'] > 0 ? 'Einzahlung' : 'Auszahlung' );
          } else {
            $text = 'Verrechnung';
          }
          echo $k_id ? fc_link( 'edit_buchung', "class=href,transaktion_id={$konto_row['id']},text=$text" ) : $text;
        open_td('', '', $konto_row['valuta_trad'] );
        open_td( '', '', $konto_row['date'] ."<div class='small'>{$konto_row['dienst_name']}</div>" );
        open_td( 'solidright' );
          open_div( '', '', $konto_row['notiz'] );
          if( $k_id ) {
            buchung_kurzinfo( $k_id );
          } else {
            if( $meinkonto ) {
              div_msg( 'alert', 'noch nich verbucht' );
            } else {
              form_finish_transaction( $konto_row['id'], $konto_row['valuta'] );
            }
          }
          if( $konto_row['type'] == TRANSAKTION_TYP_PFANDSALDO ) {
            open_td( 'solidright', "colspan='2'" );
            $pfand_soll = $konto_row['summe'];
            open_td( 'solidright', '', price_view( $pfand_summe ) );
            $pfand_summe -= $pfand_soll;
            open_td( 'solidright', ( $aufschlag_anzeigen ? "colspan='2'" : "colspan='1'" ) );
          } else {
            open_td( 'solidright', ( $aufschlag_anzeigen ? "colspan='5'" : "colspan='4'" ) );
          }
          open_td( 'number bold solidright', '', price_view( $konto_row['summe'] ) );
          open_td( 'number solidright', '', price_view( $summe ) );

        $summe -= $konto_row['summe'];
        $konto_row = next($konto_result);
      }
    }
    open_tr( 'summe' );
      open_td( 'left solidright', "colspan='6'", 'Startsaldo:' );
      open_td( 'number solidright', '', price_view( $pfandsumme ) );
      open_td( 'solidright', ( $aufschlag_anzeigen ? "colspan='3'" : "colspan='2'" ) );
      open_td( 'solidright number', '', price_view( $summe ) );

  close_table();
}

function basarbuchungen_view($gruppen_id) {
  $aufschlag_anzeigen = ( sql_bestellungen( 'aufschlag_prozent > 0' ) ? true : false );
  benchmarkTimestamp();
  $dienst_4 = hat_dienst(4);
  $menge_cols = $dienst_4 ? 3 : 2;
  open_table('list');
    open_tr( 'groupofrows_top' );
      open_th( '', '', 'Typ' );
      open_th( '', '', 'Valuta' );
      open_th( '', '', 'Buchung' );
  if (!$gruppen_id)
      open_th( '', '', 'Gruppe' );
      open_th( 'solidright', '', 'Produkt' );
      open_th( 'solidright', "colspan='$menge_cols'", 'Menge' );
      open_th( '', 'colspan="2"', 'L-Preis' );
      open_th( 'solidright', 'colspan="2"', 'Endpreis' );
      open_th( 'center solidright', '', 'Pfand' );
      open_th( 'solidright', ( $aufschlag_anzeigen ? "colspan='2'" : '' ), 'Waren' );
      open_th( 'solidright', '', 'Buchung' );
    open_tr( 'groupofrows_bottom' );
      open_th();
      open_th();
      open_th();
  if (!$gruppen_id)
      open_th( '', '', '' );
      open_th( 'solidright', '', 'Bestellung' );
      open_th( 'solidright', "colspan='$menge_cols'", '');
      open_th( '', 'colspan="2"', '');
      open_th( 'solidright', 'colspan="2"', '');
      open_th( 'solidright', '', '' );
      if( $aufschlag_anzeigen ) {
        open_th( '', '', 'Wert' );
        open_th( 'solidright', '', 'Aufschlag' );
      } else {
        open_th( 'solidright', '', 'Wert' );
      }
      open_th( 'solidright' );

    benchmarkTimestamp(__LINE__);
    $keys = [
      'min_status' => STATUS_LIEFERANT,
      'art' => BESTELLZUORDNUNG_ART_ZUTEILUNG_BASAR,
    ];
    if ($gruppen_id)
      $keys['gruppen_id'] = $gruppen_id;
    $vert_result = sql_bestellung_produkte($keys, 'bestellzuordnung.zeitpunkt DESC', 'bestellzuordnung.id');
    benchmarkTimestamp(__LINE__);

    foreach( $vert_result as $vert_row ) {
      open_tr();

      $pfand_voll_soll = - $vert_row['pfand'] * $vert_row['basarmenge'];
      $pfand_soll = $pfand_voll_soll;
      $waren_soll = - $vert_row['bruttopreis'] * $vert_row['basarmenge'];
      $aufschlag_soll = - $vert_row['preisaufschlag'] * $vert_row['basarmenge'];
      $soll = $pfand_soll + $waren_soll + $aufschlag_soll;

      $bestell_id = $vert_row['gesamtbestellung_id'];
      $produkt_id = $vert_row['produkt_id'];
      $row_gruppen_id = $gruppen_id ?: $vert_row['gruppen_id'];
      if (!$gruppen_id)
        $gruppen_name = sql_gruppenname($row_gruppen_id);

      open_td('bold', '', 'Basarkauf' );
      open_td('', '', $vert_row['valuta_trad'] );
      open_td('', '', $vert_row['zeitpunkt_trad'] );
      if (!$gruppen_id)
        open_td('', '', fc_link( 'gruppenkonto', array(
                                'gruppen_id' => $row_gruppen_id , 'class' => 'href', 'text' => $gruppen_name ) ) );
      open_td('solidright', '',
          $vert_row['produkt_name']
        . '<br>'. fc_link( 'lieferschein', array(
            'class' => 'href', 'text' => $vert_row['gesamtbestellung_name'], 'title' => 'zum Lieferschein...'
          , 'bestell_id' => $bestell_id , 'gruppen_id' => $row_gruppen_id
          , 'spalten' => ( PR_COL_NAME | PR_COL_BESTELLMENGE | PR_COL_VPREIS | PR_COL_ENDPREIS | PR_COL_LIEFERMENGE | PR_COL_BASARMENGE | PR_COL_VSUMME | PR_COL_ENDSUMME )
      ) ) );
      open_td( 'mult', '', roundAmount( $vert_row['basarmenge'] * $vert_row['kan_verteilmult_anzeige'] ) );
      open_td( 'unit noright', '', $vert_row['kan_verteileinheit_anzeige'] );
      if ($dienst_4)
        open_td('noleft', '', fc_link( 'produktverteilung', "class=question,text=,bestell_id=$bestell_id,produkt_id=$produkt_id" ));
      open_td( 'mult solidleft', '', fc_link( 'produktdetails',
        "class=href,bestell_id=$bestell_id,produkt_id=$produkt_id,text=".sprintf( "%.2lf", $vert_row['nettolieferpreis'] ) ) );
      open_td( 'unit' );
        echo "/ {$vert_row['liefereinheit_anzeige']}";
        if( $vert_row['kan_liefereinheit'] != $vert_row['kan_verteileinheit'] ) {
          $m = $vert_row['lv_faktor'] * $vert_row['kan_verteilmult'];
          echo " (".mult2string($m)." ".$vert_row['kan_verteileinheit'].")";
        }
      close_td();
      open_td( 'mult', '', price_view( $vert_row['endpreis'] ) );
      open_td( 'unit solidright', '', "/ {$vert_row['verteileinheit_anzeige']}" );
      open_td( 'number solidright' );
        if( abs( $pfand_voll_soll ) > 0.005 ) {
          echo price_view( $pfand_voll_soll );
        }
      open_td( 'number', '', price_view( $waren_soll ) );
      if( $aufschlag_anzeigen ) {
        open_td( 'number', '', price_view( $aufschlag_soll ) );
      }
      open_td( 'solidleft solidright number bold', '', price_view( $soll ) );
    }
  close_table();
}

/**
 *  Zeigt einen Dienst um in mit einem Dienstkontrollblatt-Eintrag zu
 *  verknüpfen (Als Abschluss sozusagen).
 */
function dienst_view3($row){
  echo("<p>".$row['lieferdatum'].", Dienst ".$row['dienst'].": ".$row['vorname']."Geleistet (ja/nein); Auswahl Logbucheintrag; ggf. neuer Logbucheintrag </p>");
  $kontrollblatt = sql_dienstkontrollblatt(0,0,$row['gruppen_id'], $row['dienst']);
  open_form( sprintf( 'aktion=akzeptieren_%u', $row["id"] ) );
  ?>
       <select name="kontrollblatt" >
     <option value='new'>Kein passender Eintrag</option>
  <?php
  foreach($kontrollblatt as $eintrag){
    printf( "<option value='%u'>%s %s</option>", $eintrag['id'], $eintrag['datum'], $eintrag['notiz'] );
  }
  ?>
               </select>
         <br> Notiz: <input type="text"  size="30" name="notiz">
  <?php
  submission_button( 'Dienst abschliessen' );
  close_form();
}

/**
 *  Zeigt einen Dienst und die möglichen Aktionen
 */
function dienstplan_eintrag_view( $dienst_id, $show_buttons = true, $tausch_id = false ) {
  global $login_gruppen_id, $readonly;

  $dienst = sql_dienst( $dienst_id );
  $status = $dienst['status'];

  $soon = $dienst['soon'];
  $over = $dienst['over'];
  $historic = $dienst['historic'];
  $geleistet = $dienst['geleistet'];

  $show_buttons = $show_buttons && ! ( $readonly || $geleistet || hat_dienst(5) || $historic );
  $swap_only = $show_buttons && $tausch_id;
  $dienst_view_editable = ( ! $readonly and ! $geleistet and $dienst['editable'] );
  // $geleistet_button = ( $over and ! $readonly and ! $geleistet );

  $gruppen_nr = sql_gruppennummer( $dienst['gruppen_id'] );

  if( $tausch_id )
    $tausch_dienst = sql_dienst( $tausch_id );

  if( hat_dienst(5) ) {
    if( $soon ) {
      $class = ( ( $status == 'Bestaetigt' ) ? 'ok' : 'warn' );
    } else {
      $class = ( ( $status == 'Akzeptiert' || $status == 'Bestaetigt' ) ? 'ok' : 'crit' );
    }
  } else {
    if( $dienst['gruppen_id'] == $login_gruppen_id ) {
      $class = 'bold alert';
    } else {
      if( $soon ) {
        $class = ( ( $status == 'Bestaetigt' ) ? 'ok' : 'warn' );
      } else {
        $class = ( ( $status == 'Akzeptiert' || $status == 'Bestaetigt' ) ? 'ok' : 'crit' );
      }
    }
  }

  open_table( "hfill smallskip" );
    open_td( $class, "colspan='2'" );
      dienst_view( $dienst_id, $dienst_view_editable );

    open_tr();
    switch( $dienst['status'] ) {
      case "Offen":
        open_td( "left $class", '', 'offen' );
          smallskip();
        open_td( "right $class" );
        // smallskip();
        if( $show_buttons ) {
          if( $swap_only )
            echo fc_action( 'update,class=button,text=hierher tauschen,'
                          . 'confirm=Diesen offenen Dienst zum Tausch bestätigen?\n'
                          . "Alter Termin: {$tausch_dienst['lieferdatum']}\\n"
                          . "Neuer Termin: {$dienst['lieferdatum']}"
                          , sprintf( 'action=abtauschen_%u_%u,message=1', $tausch_id, $dienst_id ) );
          else
            echo fc_action( 'update,class=button smalll,text=&uuml;bernehmen,'
                          . 'confirm=Diesen offenen Dienst ZUSÄTZLICH &uuml;bernehmen?,'
                          . 'extra_confirm=JA'
                          , sprintf( 'action=uebernehmen_%u,message=1', $dienst_id ) );
        }
          smallskip();
        break;
      case "Vorgeschlagen":
        if( $login_gruppen_id == $dienst['gruppen_id'] ) {
          if( $show_buttons ) {
            open_tr();
              open_td( "left $class", "colspan='2'", 'Dieser Dienst ist euch zugeteilt:' );
             open_tr();
              open_td( "$class smallskip", "colspan='2'", '&nbsp;' );
            open_tr();
              open_td( "left $class" );
              if( $dienst['soon'] )
                echo fc_action( 'update,class=button,text=bestaetigen', sprintf( 'action=bestaetigen_%u', $dienst_id ) );
              else
                echo fc_action( 'update,class=button,text=akzeptieren', sprintf( 'action=akzeptieren_%u', $dienst_id ) );
              open_td( "right $class" );
              if( ! $dienst['soon'] )
                echo fc_action( 'update,class=button,text=geht nicht', sprintf( 'action=abtauschen_%u', $dienst_id ) );
             open_tr();
               open_td( "$class", "colspan='2'", '&nbsp;' );
          } else {
            open_td( "left $class", '', 'vorgeschlagen' );
            open_td( "right $class" );
            smallskip();
          }
        } else {
          open_td( "left $class", '', 'vorgeschlagen' );
          open_td( "right $class" );
          // smallskip();
          if( $show_buttons ) {
            if( $swap_only )
              echo fc_action( 'update,class=button,text=hierher tauschen,'
                            . 'confirm=Diesen Dienst zum Tausch bestätigen?\n'
                            . "Alter Termin: {$tausch_dienst['lieferdatum']}\\n"
                            . "Neuer Termin: {$dienst['lieferdatum']}\\n"
                            . "Tausch mit {$dienst['vorname']} ($gruppen_nr)"
                              , sprintf( 'action=abtauschen_%u_%u,message=1', $tausch_id, $dienst_id ) );
            else
              echo fc_action( 'update,class=button smalll,text=&uuml;bernehmen,'
              . "confirm=Dieser Dienst ist für Gruppe $gruppen_nr vorgeschlagen. "
              . 'Das wäre ein ZUSÄTZLICHER Dienst. --- WIRKLICH übernehmen?\n'
              . 'Oder lieber über &quot;geht nicht&quot; tauschen?,'
              . 'extra_confirm=WIRKLICH'
              , sprintf( 'action=uebernehmen_%u,message=1', $dienst_id ) );
          }
        }
        break;
      case "Akzeptiert":
        if( $show_buttons and $dienst['soon'] and ( $login_gruppen_id == $dienst['gruppen_id'] ) ) {
          open_td( "$class smallskip", "colspan='2'", '&nbsp;' );
           open_tr();
          open_td( "left $class" );
          echo fc_action( 'update,class=button,text=bestaetigen', sprintf( 'action=bestaetigen_%u', $dienst_id ) );
          smallskip();
        } else {
          open_td( "left $class", '', 'akzeptiert' );
        }
        open_td( "right $class" );
        // smallskip();
        if( $show_buttons and ( $login_gruppen_id != $dienst['gruppen_id'] ) ) {
          echo fc_action( 'update,class=button smalll,text=&uuml;bernehmen,'
                        . "confirm=Bereits akzeptierten Dienst von Gruppe $gruppen_nr ZUSÄTZLICH &uuml;bernehmen: ist das mit der anderen Gruppe abgesprochen?,"
                        . 'extra_confirm=JA'
                         , sprintf( 'action=uebernehmen_%u,message=1', $dienst_id ) );
        }
        // if( $show_buttons and ( $login_gruppen_id == $dienst['gruppen_id'] ) ) {
        //  echo fc_action( 'update,class=button smalll,text=geht doch nicht,confirm=Diesen bereits akzeptierten Dienst wieder ablehnen?', sprintf( 'action=wirdOffen_%u', $dienst_id ) );
        // }
        break;
      case "Bestaetigt":
        open_td( "left $class", '', 'bestaetigt' );
        open_td( "right $class" );
        if( $show_buttons and ( $login_gruppen_id != $dienst['gruppen_id'] ) and ( ! $dienst['over'] ) ) {
          echo fc_action( 'update,class=button smalll,text=&uuml;bernehmen,'
                        . "confirm=Diesen bereits BESTAETIGTEN Dienst von Gruppe $gruppen_nr ZUSÄTZLICH &uuml;bernehmen: ist das mit der anderen Gruppe abgesprochen?,"
                        . 'extra_confirm=JA'
                         , sprintf( 'action=uebernehmen_%u,message=1', $dienst_id ) );
        }
        // smallskip();
        // if( $show_buttons and ( $login_gruppen_id == $dienst['gruppen_id'] ) ) {
        //   echo fc_action( 'update,class=button smalll,text=geht doch nicht,confirm=Diesen bereits BESTAETIGTEN Dienst wieder ablehnen? (bitte unbedingt Ersatz suchen!)'
        //                 , sprintf( 'action=wirdOffen_%u', $dienst_id ) );
        // }
        break;
    } // switch( $dienst['status'] )
    if( $dienst_id === $tausch_id )
      html_button('ursprünglicher Dienst', 'disabled' );
    // if( $geleistet_button ) {
    //   if( hat_dienst(5) or ( $dienst['gruppen_id'] == $login_gruppen_id ) ) {
    //     open_tr
    //  }
    // }
    if( hat_dienst(5) ) {
      smallskip();
      if( ( ( $dienst['status'] == 'Offen') or $dienst['editable'] ) && ! $readonly ) {
        echo fc_action( "update,title=Dienst loeschen,class=drop,text=,confirm=Dienst wirklich loeschen?"
                                              , "action=dienstLoeschen,message=$dienst_id" );
      }
    }
  close_table();
}

function dienst_view( $dienst_id, $editable = false ) {
  global $login_gruppen_id;

  $dienst = sql_dienst( $dienst_id );

  // echo "[ soon:{$dienst['soon']}, over: {$dienst['over']}, historic:{$dienst['historic']} ]";
  $edit_gruppe = ( $editable && hat_dienst(5) );

  $gruppen_id = $dienst['gruppen_id'];
  if( $gruppen_id ) {
    $gruppe = sql_gruppe( $gruppen_id );
    $gruppenmitglieder_id = $dienst['gruppenmitglieder_id'];
    $edit_mitglieder = ( $editable && ( hat_dienst(5) || ( $gruppen_id == $login_gruppen_id ) ) );
    $mitglieder = sql_gruppe_mitglieder( $gruppen_id );
    if( count( $mitglieder ) <= 1 ) {
      // bei ein (oder 0) -Personen-Gruppe ist Auswahl sinnlos...
      $edit_mitglieder = false;
    }
  } else {
    $gruppenmitglieder_id = 0;
    $edit_mitglieder = false;
  }

  if( $dienst['geleistet'] ) {
    $edit_mitglieder = false;
    $edit_gruppe = false;
  }

  if( $edit_gruppe ) {
    open_div( 'oneline smallskip' );
    if( $gruppenmitglieder_id || ! $gruppen_id ) {
      ?> Gruppe: <?php
    } else {
      echo fc_link( 'gruppenmitglieder'
                 , array( 'gruppen_id' => $gruppen_id, 'img' => false, 'class' => 'href'
                        , 'text' => "Gruppe: " ) );
    }
    open_select( sprintf( 'gruppeAendern_%u', $dienst_id ), 'autopost' );
      echo optionen_gruppen( $gruppen_id );
    close_select();
    close_div();
  }

  open_div( 'oneline smallskip' );
    if( $edit_mitglieder ) {
      echo fc_link( 'gruppenmitglieder'
                 , array( 'gruppen_id' => $gruppen_id, 'img' => false , 'class' => 'href'
                        , 'text' => ( $edit_gruppe ? 'Mitglied: ' : "G {$gruppe['gruppennummer']}: " )
                 )
      );
      open_select( sprintf( 'personAendern_%u', $dienst_id ), 'autopost' );
        $option_0 = "<option value='0' selected>(bitte Mitglied waehlen)</option>";
        $s = '';
        foreach( sql_gruppe_mitglieder( $gruppen_id ) as $mitglied ) {
          $selected = '';
          if( $gruppenmitglieder_id == $mitglied['gruppenmitglieder_id'] ) {
            $selected = 'selected';
            $option_0 = '';
          }
          $s .= "<option value='{$mitglied['gruppenmitglieder_id']}' $selected>{$mitglied['vorname']} {$mitglied['name']}</option>";
        }
        echo $option_0 . $s;
      close_select();
    } else if( $gruppenmitglieder_id ) {
      if( $edit_gruppe ) {
        echo fc_link( 'gruppenmitglieder'
                   , array( 'gruppen_id' => $gruppen_id, 'img' => false, 'class' => 'href'
                          , 'text' => "Mitglied: {$dienst['vorname']}" ) );
      } else {
        echo fc_link( 'gruppenmitglieder'
                   , array( 'gruppen_id' => $gruppen_id, 'img' => false, 'class' => 'href'
                          , 'text' => "G {$gruppe['gruppennummer']}: {$dienst['vorname']}" ) );
      }
    } else if( $gruppen_id ) {
      if( ! $edit_gruppe ) {
        echo fc_link( 'gruppenmitglieder'
                     , array( 'gruppen_id' => $dienst['gruppen_id'], 'img' => false, 'class' => 'href'
                            , 'text' => "Gruppe {$gruppe['gruppennummer']} / kein Mitglied gewaehlt" ) );
      }
    }
  close_div();
}

function dienst_liste( $gruppen_id, $rueckbestaetigen_lassen = 0 ) {
  global $login_gruppen_id, $action, $dienst_id, $session_id
    , $reconfirmation_muted;

  if( $rueckbestaetigen_lassen ) {
    get_http_var( 'action', 'w', '' );
    get_http_var( 'dienst_id', 'U', 0 );
    if( ( $action == 'dienstBestaetigen' ) and ( $dienst_id > 0 ) ) {
      sql_dienst_akzeptieren( $dienst_id, 0, false, 'Bestaetigt' );
    } else if ( $action == 'muteReconfirmation' ) {
      sql_dienst_mute_reconfirmation( $session_id );
      $reconfirmation_muted = TRUE;
    }
  }

  $dienste = sql_dienste( "( dienste.gruppen_id = $gruppen_id ) and not geleistet" );
  $show_dienste = array();
  if( $rueckbestaetigen_lassen ) {
    foreach( $dienste as $dienst ) {
      switch( $dienst['status'] ) {
        case 'Akzeptiert':
        case 'Vorgeschlagen':
          if( $dienst['soon'] and ! $dienst['historic'] )
            $show_dienste[] = $dienst;
          break;
        default:
          break;
      }
    }
  } else {
    foreach( $dienste as $dienst ) {
      if( ! $dienst['over'] ) {
        $show_dienste[] = $dienst;
      }
    }
  }
  if( ! $show_dienste )
    return false;

  if( $rueckbestaetigen_lassen ) {
    echo "<h1> Deine Gruppe hat bald " . fc_link( 'dienstplan', 'text=Dienst:,class=href' ) ."</h1>";
  } else {
    echo "<h4> Eure naechsten ". fc_link( 'dienstplan', 'text=Dienste:,class=href' ) ."</h4>";
  }

  open_table( 'smallskip list' );
    $gruppennummer = sql_gruppennummer( $gruppen_id );
    $gruppenname = sql_gruppenname( $gruppen_id );
    foreach( $show_dienste as $dienst ) {
      open_tr();
      open_th( 'wide', '', $dienst['lieferdatum'] );
      open_td( 'wide' );
         echo "Dienst {$dienst['dienst']}: ";
          if( $dienst['gruppenmitglieder_id'] ) {
            echo $dienst['vorname'];
          } else {
            echo "(kein Mitglied ausgewaehlt)";
          }
          if( $rueckbestaetigen_lassen ) {
            echo fc_action( 'class=button,text=geht klar!', "action=dienstBestaetigen,dienst_id={$dienst['id']}" );
          }
    }
  close_table();

  if( $rueckbestaetigen_lassen ) {
    smallskip();
    if( !$reconfirmation_muted )
      open_div( '', '', fc_action( 'class=button,text=Kann ich leider nicht sagen!', "action=muteReconfirmation" ) );
    else
      open_div( 'warn', '', 'Bitte bald abklären!' );
  }

  if( $reconfirmation_muted )
    return false;

  return true;
}



/**
 * Ausgabe der Links im Hauptmenue und im Foodsoft-Kopf
 */
function areas_in_menu($area){
  open_tr();
    open_td('', '', fc_link( $area['area'], array(
      'window_id' => $area['window_id'] ?? 'main', 'text' => $area['title'], 'title' => $area['hint'] , 'class' => 'bigbutton'
    ) ) );
    // open_td( 'small middle', '', $area['hint'] );
}

function areas_in_head($area){
  global $angemeldet;
  if( $angemeldet ) {
    open_li( '', '', fc_link( $area['area'], array(
      'window_id' => $area['window_id'] ?? 'main' , 'text' => $area['title'] , 'title' => $area['hint'] , 'class' => 'href'
    ) ) );
  } else {
    open_li( '', 'title="bitte erst Anmelden!"', "<span class='href inactive'>{$area['title']}</span>" );
  }
}


function basar_view( $bestell_id = 0, $order = 'produktname', $editAmounts = false ) {
  global $muell_id, $input_event_handlers;

  if( $editAmounts ) {
    $form_id = open_form( '', 'action=basarzuteilung' );
    $cols=18;

    open_javascript(<<<JS
      document.observe('dom:loaded', function() {
        let form = $('form_{$form_id}');
        if (!form) return;
        form.observe('formdata', function(event) {
          let formData = event.formData;
          let fieldCount = formData.get('fieldcount');
          let compactFieldCount = 0;
          for (let i = 0; i < fieldCount; ++i) {
            let produkt = formData.get('produkt' + i);
            let bestellung = formData.get('bestellung' + i);
            let menge = formData.get('menge' + i);
            formData.delete('produkt' + i);
            formData.delete('bestellung' + i);
            formData.delete('menge' + i);
            if (!menge) continue;
            formData.set('produkt' + compactFieldCount, produkt);
            formData.set('bestellung' + compactFieldCount, bestellung);
            formData.set('menge' + compactFieldCount, menge);
            ++compactFieldCount;
          }
          formData.set('fieldcount', compactFieldCount);
        });
      });
      JS);

    open_javascript(<<<'JS'
      function pick_group_dropdown() {
        var source = $('gruppen_id');
        var text = $('gruppen_id_text');

        text.value = source.value % 1000;
      }

      function pick_group_text() {
        var source = $('gruppen_id_text');
        var dropdown = $('gruppen_id');

        var options = dropdown.options;
        var group_id = 0;
        for (var i = 0; i < options.length; ++i) {
          if (options.item(i).value % 1000 == source.value) {
            group_id = options.item(i).value;
            break;
          }
        }
        dropdown.value = group_id;
      }
      JS);
  } else {
    $cols=16;
  }

  $basar = sql_basar( [ 'bestell_id' => $bestell_id, 'inventur' => true ], $order );
  if( count( $basar ) < 1 ) {
    open_div( 'alert', '', 'Basar ist leer!' );
    if ( $editAmounts ) {
      close_form();
    }
    return;
  }
  $have_aufschlag = false;
  foreach( $basar as $b ) {
    if( $b['aufschlag_prozent'] > 0 ) {
      $have_aufschlag = true;
      break;
    }
  }

  open_table('list');

  $legend = array(
    "<th>" . fc_link( 'self', "orderby=produktname,text=Produkt,title=Sortieren nach Produkten" ) ."</th>"
  , "<th>" . fc_link( 'self', "orderby=bestellung,text=Bestellung,title=Sortieren nach Bestellung" ) ."</th>"
  , "<th>" . fc_link( 'self', "orderby=datum,text=Lieferdatum,title=Sortieren nach Lieferdatum" ) ."</th>"
  , "<th colspan='2' title='Nettopreis des Lieferanten'>L-Preis</th>
     <th colspan='2' title='Bruttopreis: mit MWSt.'>Brutto</th>
     <th colspan='3'>Menge im Basar</th>
     <th colspan='1' title='Wert (Brutto, also mit MWSt., ohne Pfand und Aufschlag)'>Wert</th>
     " . ( $have_aufschlag ?
             "<th title='Aufschlag der FC in Prozent'>Aufschlag</th>
              <th colspan='2' title='mit MWSt und ggf. Pfand und Aufschlag der FC'>Endpreis</th>"
           : "<th colspan='2' title='mit MWSt und ggf. Pfand'>V-Preis</th>" ) ."
    <th colspan='3'>Inventur</th>"
  , ( $editAmounts ? "<th colspan='2'>Zuteilung</th>" : "" )
  );
  if( $have_aufschlag )
    $cols++;
  switch( $order ) {
    case 'bestellung':
      $rowformat='%2$s%5$s%1$s%3$s%4$s';
      $keyfield=1;
      break;
    case 'datum':
      $rowformat='%3$s%5$s%1$s%2$s%4$s';
      $keyfield=2;
      break;
    default:
    case 'produktname':
      $rowformat='%5$s%1$s%2$s%3$s%4$s';
      $keyfield=0;
      break;
  }
  vprintf( "<tr class='legende'>$rowformat</tr>", $legend );

  $last_key = '';
  $fieldcount = 0;
  $gesamtwert = 0;
  $output = '';
  $rowspan = 1;
  foreach( $basar as $basar_row ) {
    list( $kan_verteilmult, $kan_verteileinheit ) = kanonische_einheit( $basar_row['verteileinheit'] );
    $menge = $basar_row['basarmenge'];

    // wir geben den brutto-wert an (wie im basar!)
    $wert = $menge * $basar_row['bruttopreis'];
    $gesamtwert += $wert;

    // wir zeigen den Endpreis: vpreis + aufschlag:
    $preis = $basar_row['vpreis'] + $basar_row['preisaufschlag'];

    // umrechnen, z.B. Brokkoli von: x * (500g) nach (x * 500) g:
    $menge = roundAmount($menge * $kan_verteilmult);

    $row = array(
      "<td>{$basar_row['produkt_name']}</td>"
    , "<td>" . fc_link( 'bestellschein', array(
         'bestell_id' => $basar_row['gesamtbestellung_id'], 'text' => $basar_row['bestellung_name'], 'class' => 'href'
       ) ) . "</td>"
    , "<td>{$basar_row['lieferung']}</td>"
    , "<td class='mult'>"
        . fc_link( 'produktdetails', array(
            'class' => 'href', 'produkt_id' => $basar_row['produkt_id']
          , 'text' => sprintf( "%.2lf", $basar_row['nettolieferpreis'] )
          ) )
        ." </td>
          <td class='unit'>/ {$basar_row['liefereinheit_anzeige']} </td>
          <td class='mult'>" . sprintf( "%8.2lf", $basar_row['bruttopreis'] ) . "</td>
          <td class='unit'>/ {$basar_row['verteileinheit_anzeige']} </td>

          <td class='mult'><b>$menge</b></td>
          <td class='unit' style='border-right-style:none;'>$kan_verteileinheit</td>
          <td class='unit'>"
            . fc_link( 'produktverteilung', array( 'class' => 'question', 'text' => false
               , 'bestell_id' => $basar_row['gesamtbestellung_id'], 'produkt_id' => $basar_row['produkt_id']
            ) ) . "</td>

          <td class='number'><b>" . sprintf( "%8.2lf", $wert ) . "</b></td>"
            . ( $have_aufschlag ? "<td class='center'>".sprintf( "%.2lf%%", $basar_row['aufschlag_prozent'] )."</td>" : '' ) ."
          <td class='mult'>" .sprintf( "%.2lf", $preis ). "</td>
          <td class='unit'>/ $kan_verteilmult $kan_verteileinheit</td>
          " . ( is_null($basar_row['inventur_menge'] )
                ? "<td class='mult'></td>
                   <td class='unit'></td>
                   <td></td>"
                : (function() use ($basar_row, $kan_verteileinheit, $kan_verteilmult) {
                    $tooltip = $basar_row['inventur_zeitpunkt'] . ' (Gruppe ' . $basar_row['inventur_gruppen_id'] % 1000 . ')';
                    return "
          <td title='$tooltip' class='mult small'>" . $basar_row['inventur_menge'] * $kan_verteilmult . "</td>
          <td title='$tooltip' class='unit small'>$kan_verteileinheit</td>
          <td title='$tooltip' class='small'>" . explode(' ', $basar_row['inventur_zeitpunkt'])[0] . "</td>";
                })() ) . "
          "
    , ( $editAmounts ?
                   "<td class='mult' style='padding:0pt 1ex 0pt 1ex;'>
                    <input type='hidden' name='produkt$fieldcount' value='{$basar_row['produkt_id']}'>
                    <input type='hidden' name='bestellung$fieldcount' value='{$basar_row['gesamtbestellung_id']}'>
                    <input name='menge$fieldcount' type='text' size='5' $input_event_handlers></td>
                    <td class='unit'>$kan_verteileinheit</td>"
                : '' )
    );
    $fieldcount++;

    // sortierschluessel nur einmal ausgeben:
    //
    if( $last_key == $row[$keyfield] ) {
      $rowspan++;
      $row[$keyfield] = '';
    } else {
      if( $output )
        echo preg_replace('/&rowspan&/', $rowspan, $output, 1);
      $output = '';
      $last_key = $row[$keyfield];
      $rowspan = 1;
      $row[$keyfield] = preg_replace( "/^<td/", "<td rowspan='&rowspan&' ", $row[$keyfield], 1 );
    }
    $output .= vsprintf( "<tr>$rowformat</tr>\n", $row );

  }
  if( $output )
    echo preg_replace('/&rowspan&/', $rowspan, $output, 1);

  open_tr('summe');
    open_td( 'right', $editAmounts ? "colspan='12'" : "colspan='10'", 'Summe:' );
    open_td( 'number', '', price_view( $gesamtwert ) );
    open_td( '', $have_aufschlag ? "colspan='6'" : "colspan='5'" );

  if( $editAmounts ) {
    open_tr();
      open_td( 'medskip', "colspan='$cols'" );
        open_tag('input', '', "type='text' size='4' name='gruppen_id_text' id='gruppen_id_text' value='' onkeyup='pick_group_text();'");
        close_tag('input');
        open_select( 'gruppen_id', 'id="gruppen_id" onchange="pick_group_dropdown();"' );
          echo optionen_gruppen( false, array( 'where' => "aktiv or ( bestellgruppen.id = $muell_id )" ) );
        close_select();
        hidden_input( 'fieldcount', $fieldcount );
        qquad();
        submission_button('Zuteilen');
    close_table();
    open_javascript("\$('form_$form_id').onsubmit = pick_group_text;");
    close_form();
  } else {
    close_table();
  }

}

// bestellschein_view:
// uebersicht ueber bestellte und gelieferte mengen einer Bestellung anzeigen
// moegliche Tabellenspalten:
// die terminologie:
//   nettopreis (wie im katalog)
//   bruttopreis = netto + mwst
//   vpreis = bruttopreis + pfand
//   endpreis = vpreis + aufschlag
define( 'PR_COL_NAME' , 0x1 );           // produktname
define( 'PR_COL_ANUMMER', 0x2 );      // Artikelnummer
define( 'PR_COL_BNUMMER', 0x4 );      // Bestellnummer
define( 'PR_COL_LPREIS', 0x8 );          // Netto-L-Preis
define( 'PR_COL_MWST', 0x10 );            // Mehrwertsteuersatz
define( 'PR_COL_PFAND', 0x20 );           // Pfand
define( 'PR_COL_VPREIS', 0x40 );      // Aufschlag (prozentual vom Nettopreis)
define( 'PR_COL_AUFSCHLAG', 0x80 );      // Aufschlag (prozentual vom Nettopreis)
define( 'PR_COL_ENDPREIS', 0x100 );         // V-Preis
define( 'PR_COL_BESTELLMENGE', 0x200 );   // bestellte menge (1)
define( 'PR_COL_BESTELLGEBINDE', 0x400 ); // bestellte Gebinde (1)
define( 'PR_COL_LIEFERMENGE', 0x800 );    // gelieferte Menge (1,2)
define( 'PR_COL_LIEFERGEBINDE', 0x1000 ); // gelieferte Gebinde(1,2)
define( 'PR_COL_BASARMENGE', 0x2000 );    // über Basar gekaufte Menge (1)
define( 'PR_COL_NETTOSUMME', 0x4000 );    // Gesamtpreis Netto (1,3)
define( 'PR_COL_BRUTTOSUMME', 0x8000 );   // Gesamtpreis Brutto ohne Pfand (1,3)
define( 'PR_COL_VSUMME', 0x10000 );      // V-Summe: brutto mit Pfand (1,3)
define( 'PR_COL_ENDSUMME', 0x20000 );   // Endsumme: V-summe mit aufschlag (1,3)
define( 'PR_COL_END', PR_COL_ENDSUMME );
//
// (1) mit $gruppen_id: Anzeige nur fuer diese gruppe
// (2) nur moeglich ab STATUS_LIEFERANT
// (3) bei STATUS_BESTELLEN: berechnet aus Bestellmenge, sonst aus Liefermenge
//
define( 'PR_ROWS_NICHTGELIEFERT', 0x40000 ); // nicht gelieferte Produkte auch anzeigen
define( 'PR_ROWS_NICHTGEFUELLT', 0x80000 ); // nicht gefuellte gebinde auch anzeigen?

define( 'PR_FAXANSICHT', 0x100000 ); // faxansicht: mehr eingabefelder / link .pdf download

// FAXOPTIONS: optionen, die in der faxansicht verfuegbar sind:
//
define( 'PR_FAXOPTIONS'
  , PR_COL_NAME | PR_COL_ANUMMER | PR_COL_BNUMMER | PR_COL_LPREIS | PR_COL_NETTOSUMME
    | PR_COL_LIEFERMENGE | PR_COL_LIEFERGEBINDE | PR_FAXANSICHT );

// $select_columns: menue zur auswahl der (moeglichen) Tabellenspalten generieren.
// $select_nichtgeliefert: option anzeigen, ob auch nichtgelieferte angezeigt werden
//
function bestellschein_view(
    $bestell_id, $editAmounts = FALSE, $editPrice = FALSE, $spalten = 0xfffff, $gruppen_id = false,
    $select_columns = false, $select_nichtgeliefert = false
  ) {
  global $input_event_handlers;

  $basar_id = sql_basar_id();
  $muell_id = sql_muell_id();

  $produkte = sql_bestellung_produkte( [
      'bestell_id' => $bestell_id
    , 'gruppen_id' => $gruppen_id] );

  $bestellung = sql_bestellung( $bestell_id );

  $status = $bestellung['rechnungsstatus'];
  $aufschlag_prozent = $gruppen_id === $muell_id ? 0 : $bestellung['aufschlag_prozent'];

  $warnung_vorlaeufig = "";
  if( $gruppen_id and ( $status == STATUS_BESTELLEN ) ) {
    $warnung_vorlaeufig = " (vorläufige obere Abschätzung!)";
  }
  $col[PR_COL_NAME] = array(
    'header' => "Produkt", 'title' => "Produktname", 'cols' => 1
  );
  $col[PR_COL_ANUMMER] = array(
    'header' => "A-Nr.", 'title' => "Artikelnummer", 'cols' => 1
  );
  $col[PR_COL_BNUMMER] = array(
    'header' => "B-Nr.", 'title' => "Bestellnummer", 'cols' => 1
  );
  $col[PR_COL_LPREIS] = array(
    'header' => "L-Preis", 'title' => "Nettopreis (ohne MWSt, ohne Pfand) beim Lieferanten", 'cols' => 2
  );
  $col[PR_COL_MWST] = array(
    'header' => "MWSt", 'title' => "Mehrwertsteuersatz in Prozent", 'cols' => 1
  );
  $col[PR_COL_PFAND] = array(
    'header' => "Pfand", 'title' => "Pfand pro V-Einheit", 'cols' => 1
  );
  $col[PR_COL_VPREIS] = array(
    'header' => "V-Preis", 'title' => "V-Preis (mit MWSt und ggf. Pfand) pro V-Einheit", 'cols' => 2
  );
  if( $aufschlag_prozent > 0 ) {
    $col[PR_COL_AUFSCHLAG] = array(
      'header' => "Aufschlag<br>$aufschlag_prozent %", 'cols' => 2,
      'title' => "Aufschlag der FC auf den Netto-Preis"
    );
    $col[PR_COL_ENDPREIS] = array(
      'header' => "Endpreis", 'title' => "Endpreis: V-Preis mit Aufschlag der FC", 'cols' => 2
    );
  }
  $col[PR_COL_NETTOSUMME] = array(
    'header' => "Gesamt<br>Netto", 'cols' => 1,
    'title' => "Gesamtpreis Netto (ohne MWSt, ohne Pfand)$warnung_vorlaeufig"
  );
  $col[PR_COL_BRUTTOSUMME] = array(
    'header' => "Gesamt<br>Brutto", 'cols' => 1,
    'title' => "Gesamtpreis Brutto (mit MWSt, ohne Pfand)$warnung_vorlaeufig"
  );
  $col[PR_COL_VSUMME] = array(
    'header' => "Gesamt<br>V-Preis", 'cols' => 1,
    'title' => "V-Preis Summe: mit MWSt und ggf. Pfand $warnung_vorlaeufig"
  );
  if( $aufschlag_prozent > 0 ) {
    $col[PR_COL_ENDSUMME] = array(
      'header' => "Gesamt<br>Endpreis", 'cols' => 1,
      'title' => "Konsumenten-Gesamtpreis: mit MWSt und ggf. Pfand und Aufschlag der FC $warnung_vorlaeufig"
    );
  }

  if( $gruppen_id ) {
    $col[PR_COL_BESTELLMENGE] = array(
     'title' => "von der Gruppe bestellte Mengen: fest/Toleranz",
     'header' => "bestellt<br>fest/Toleranz", 'cols' => 2
    );
    $col[PR_COL_BESTELLGEBINDE] = array(
     'title' => "von der Gruppe bestellte Gebinde: fest / maximal",
     'header' => "bestellt Gebinde<br>fest/maximal</th>", 'cols' => 2
    );
    if( $status != STATUS_BESTELLEN ) {
      if( $gruppen_id == $basar_id ) {
        $col[PR_COL_LIEFERMENGE] = array(
          'title' => "Basarbestand", 'header' => "Basarbestand", 'cols' => 2
        );
      } else {
        $col[PR_COL_LIEFERMENGE] = array(
          'title' => "der Gruppe zugeteilte Menge", 'header' => "Zuteilung", 'cols' => 2
        );
      }
    }
    if ($status >= STATUS_VERTEILT && $gruppen_id !== $basar_id && $gruppen_id !== $muell_id)
      $col[PR_COL_BASARMENGE] = [
        'title' => "vom Basar gekaufte Menge",
        'header' => "Basarkäufe",
        'cols' => 2
      ];
    $option_nichtgefuellt = false;
  } else {
    $col[PR_COL_BESTELLMENGE] = array(
     'title' => "von Konsumenten bestellte Mengen: fest/Toleranz/Basar",
     'header' => "bestellt<br>fest/Toleranz/Basar",
     'cols' => ($status == STATUS_BESTELLEN ? 3 : 2)
    );
    if( $status == STATUS_BESTELLEN ) {
      $col[PR_COL_BESTELLGEBINDE] = array(
        'title' => "von Konsumenten und Basar bestellte Gebinde: aufgefüllt / fest /maximal",
        'header' => "bestellt Gebinde<br>voll / fest / max", 'cols' => 2
      );
      $option_nichtgefuellt = true;
    } else {
      $col[PR_COL_BESTELLGEBINDE] = array(
        'title' => "von Konsumenten und Basar bestellte Gebinde: fest /maximal",
        'header' => "bestellt Gebinde<br>fest / max", 'cols' => 2
      );
      if( $status == STATUS_LIEFERANT ) {
        $col[PR_COL_LIEFERMENGE] = array(
          'title' => "beim Lieferanten bestellte Menge", 'header' => "L-Menge", 'cols' => ( $editAmounts ? 4 : 3 )
        );
        $col[PR_COL_LIEFERGEBINDE] = array(
          'title' => "beim Lieferanten bestellte Gebinde", 'header' => "L-Gebinde", 'cols' => 2
        );
        $option_nichtgefuellt = true;
      } else {
        $col[PR_COL_LIEFERMENGE] = array(
          'title' => "vom Lieferanten gelieferte Menge", 'header' => "L-Menge", 'cols' => ( $editAmounts ? 4 : 3 )
        );
        $col[PR_COL_LIEFERGEBINDE] = array(
          'title' => "vom Lieferanten gelieferte Gebinde", 'header' => "L-Gebinde", 'cols' => 2
        );
        $option_nichtgefuellt = false;
      }
    }
  }

  if( $aufschlag_prozent === 0 )
  {
    if( $spalten & PR_COL_ENDSUMME ) // habe keine Endsumme, zeige V-Summe
      $spalten |= PR_COL_VSUMME;
  }

  if( $select_columns ) {
    $opts_insert="";
    $opts_drop="";
    for( $n=1 ; $n <= PR_COL_END; $n *= 2 ) {
      if( array_key_exists( $n, $col ) ) {
        $c = $col[$n];
        if( $spalten & $n ) {
          $opts_drop .= "<option title='{$c['title']}' value='$n'>"
          . preg_replace( '/<br>/', ' ', $c['header'] ) . "</option>";
        } else {
          if( $spalten & PR_FAXANSICHT )
            if( ! ( $n & PR_FAXOPTIONS ) )
              continue;
          $opts_insert .= "<option title='{$c['title']}' value='$n'>"
            . preg_replace( '/<br>/', ' ', $c['header'] ) . "</option>";
        }
      }
    }
    if( $opts_insert ) {
      open_option_menu_row();
        open_td( '', '', 'Spalten einblenden:' );
        open_td( '', '', "<select id='select_insert_cols'
            onchange=\"insert_col('" . fc_link( '', array( 'context' => 'action', 'spalten' => NULL ) ) . "',$spalten);\"
            ><option selected>(bitte wählen)</option>$opts_insert</select></td>
        " );
      close_option_menu_row();
    }
    if( $opts_drop ) {
      open_option_menu_row();
        open_td( '', '', 'Spalten ausblenden:' );
        open_td( '', '', "<select id='select_drop_cols'
          onchange=\"drop_col('" . fc_link( '', array( 'context' => 'action', 'spalten' => NULL ) ) . "',$spalten);\"
           ><option selected>(bitte wählen)</option>$opts_drop</select></td>
        " );
      close_option_menu_row();
    }
  }

  if( $editAmounts ) {
    open_form( '', 'action=update' );
    floating_submission_button();
  }

  open_table( 'list hfill greywhite' );

    open_tr('legende');
      open_th('', "title='Zeilennummer'", '#');
      $cols = 1;
      $cols_vor_summe = 1;
      for( $n=1 ; $n <= PR_COL_END; $n *= 2 ) {
        if( $spalten & $n ) {
          if( array_key_exists( $n, $col ) ) {
            $c = $col[$n];
            echo "<th colspan='{$c['cols']}' title='{$c['title']}'>{$c['header']}</th>";
            $cols += $c['cols'];
            if( $n < PR_COL_NETTOSUMME )
              $cols_vor_summe += $c['cols'];
          } else {
            $spalten = ($spalten & ~$n);  // nicht definiert: bit loeschen!
          }
        }
      }
    close_tr();

    if( $cols > $cols_vor_summe ) { // mindestens eine summenspalte ist aktiv
      $summenzeile = "
        open_tr( 'summe', \"id='row_total'\" );
          open_td( 'right', \"colspan='$cols_vor_summe'\", 'Summe:' );
          if( $spalten & PR_COL_NETTOSUMME )
            open_td( 'number', '', price_view( \$netto_summe ) );
          if( $spalten & PR_COL_BRUTTOSUMME )
            open_td( 'number', '', price_view( \$brutto_summe ) );
          if( $spalten & PR_COL_VSUMME )
            open_td( 'number', '', price_view( \$vpreis_summe ) );
          if( $spalten & PR_COL_ENDSUMME )
            open_td( 'number', '', price_view( \$endpreis_summe ) );
      ";
    } else {
      $summenzeile = '';
    }
    switch( $status ) {
      case STATUS_BESTELLEN:
      case STATUS_LIEFERANT:
        $nichtgeliefert_header = 'Nicht bestellte Produkte';
      break;
      case STATUS_VERTEILT:
      default:
        $nichtgeliefert_header = ( $gruppen_id ?
          'Nicht gelieferte oder zugeteilte Produkte' : 'Nicht gelieferte Produkte' );
      break;
    }

    $netto_summe = 0;
    $brutto_summe = 0;
    $vpreis_summe = 0;
    $endpreis_summe = 0;
    $haben_nichtgeliefert = false;
    $haben_nichtgefuellt = false;

    $zeile = 1;

    // Gruppenmenge: Wenn  nur eine der beiden Spalten "Zuteilung" oder "Basarkäufe" gewählt ist, verwende nur die betreffende
    // Menge für Preisberechnungen. Ansonsten verwende beide zusammen.
    $gruppenmenge = $spalten & (PR_COL_LIEFERMENGE | PR_COL_BASARMENGE);
    if (!$gruppenmenge) $gruppenmenge = PR_COL_LIEFERMENGE | PR_COL_BASARMENGE;

    foreach( $produkte as $produkte_row ) {
      $produkt_id = $produkte_row['produkt_id'];

      if( $produkte_row['menge_ist_null'] && ! $haben_nichtgeliefert ) {
        $haben_nichtgeliefert = true;
        eval( $summenzeile );
        $summenzeile = '';
        if( $spalten & PR_ROWS_NICHTGELIEFERT ) {
          echo "<tr><th colspan='$cols'>$nichtgeliefert_header:</th></tr>";
        } else {
          break;
        }
      }

      // preise je V-einheit:
      $nettopreis = $produkte_row['nettopreis'];
      $bruttopreis = $produkte_row['bruttopreis'];
      $vpreis = $produkte_row['vpreis'];
      $aufschlag = $produkte_row['preisaufschlag'];
      $endpreis = $produkte_row['endpreis'];

      $nettolieferpreis = $produkte_row['nettolieferpreis'];
      $lv_faktor = $produkte_row['lv_faktor'];

      $gesamtbestellmenge = $produkte_row['gesamtbestellmenge'];
      $basarbestellmenge = $produkte_row['basarbestellmenge'];
      $toleranzbestellmenge = $produkte_row['toleranzbestellmenge'];

      // festbestellmenge enthaelt auch die "festen" basarbestellungen!
      $festbestellmenge = $gesamtbestellmenge - $toleranzbestellmenge - $basarbestellmenge;

      $gebindegroesse = $produkte_row['gebindegroesse'];
      $kan_verteilmult = $produkte_row['kan_verteilmult'];

      switch($status) {
        case STATUS_BESTELLEN:
          if( $gruppen_id ) {
            $liefermenge = $gesamtbestellmenge;  // obere abschaetzung...
            $gebinde = "ERROR";  // nicht sinnvoll
          } else {
            // voraussichtliche liefermenge berechnen:
            $gebinde = (int)($festbestellmenge / $gebindegroesse);
            $festmengenrest = $festbestellmenge - $gebinde * $gebindegroesse;
            if( $festmengenrest > 0 ) { // zu wenig: versuche aufzurunden...
              if( $festmengenrest + $basarbestellmenge + $toleranzbestellmenge >= $gebindegroesse ) {
                $gebinde += 1;
              }
            }
            $liefermenge = $gebinde * $gebindegroesse;
          }
          break;
        case STATUS_LIEFERANT:  // verteilmengen sollten jetzt zugewiesen sein:
        default:  // rien ne va plus...
          if( $gruppen_id ) {
            if( $gruppen_id == $muell_id ) {
              $liefermenge = $produkte_row['muellmenge'];
            } else if ( $gruppen_id == $basar_id ) {
              $liefermenge = sql_basar_verteilmenge( $bestell_id, $produkt_id );
              if( $liefermenge < 0.5 )
                continue 2;
            } else {
              $liefermenge = 0;
              if ($gruppenmenge & PR_COL_LIEFERMENGE)
                $liefermenge += $produkte_row['verteilmenge'];
              if ($gruppenmenge & PR_COL_BASARMENGE)
                $liefermenge += $produkte_row['basarmenge'];
            }
          } else {
            $liefermenge = $produkte_row['liefermenge'];
          }
          $gebinde = $liefermenge / $gebindegroesse;  // nicht unbedingt integer!
          break;
      }
      $liefermenge_scaled = $liefermenge / $lv_faktor;

      $nettogesamtpreis = $nettopreis * $liefermenge;
      $bruttogesamtpreis = $bruttopreis * $liefermenge;
      $endgesamtpreis = $endpreis * $liefermenge;
      $vgesamtpreis = $vpreis * $liefermenge;

      $netto_summe += $nettogesamtpreis;
      $brutto_summe += $bruttogesamtpreis;
      $endpreis_summe += $endgesamtpreis;
      $vpreis_summe += $vgesamtpreis;

      if( $option_nichtgefuellt ) {
        if( $gebinde < 1 ) {
          $haben_nichtgefuellt = true;
          if( ! ( $spalten & PR_ROWS_NICHTGEFUELLT ) ) {
            continue;
          }
        }
      }

      open_tr();
        open_td( 'right', '', $zeile++ );
        if( $spalten & PR_COL_NAME )
          open_td( 'left', '', $produkte_row['produkt_name'] );

        if( $spalten & PR_COL_ANUMMER )
          open_td( 'right', '', $produkte_row['artikelnummer'] );

        if( $spalten & PR_COL_BNUMMER )
          open_td( 'right', '', $produkte_row['bestellnummer'] );

        if( $spalten & PR_COL_LPREIS ) {
          open_td( 'mult', '', fc_link( 'produktdetails',
            "class=href,bestell_id=$bestell_id,produkt_id=$produkt_id,text=".sprintf( "%.2lf", $nettolieferpreis ) ) );
          open_td( 'unit' );
            echo "/ {$produkte_row['liefereinheit_anzeige']}";
            if( $produkte_row['kan_liefereinheit'] != $produkte_row['kan_verteileinheit'] ) {
              $m = $produkte_row['lv_faktor'] * $produkte_row['kan_verteilmult'];
              echo " (".mult2string($m)." ".$produkte_row['kan_verteileinheit'].")";
            }
          close_td();
        }

        if( $spalten & PR_COL_MWST )
          open_td( 'number', '', $produkte_row['mwst'] );

        if( $spalten & PR_COL_PFAND )
          open_td( 'number', '', $produkte_row['pfand'] );

        if( $spalten & PR_COL_VPREIS ) {
          open_td( 'mult', '', price_view( $vpreis ) );
          open_td( 'unit', '', "/ {$produkte_row['verteileinheit_anzeige']}" );
        }

        if( $spalten & PR_COL_AUFSCHLAG ) {
          open_td( 'mult', '', price_view( $aufschlag ) );
          open_td( 'unit', '', "/ {$produkte_row['verteileinheit_anzeige']}" );
        }

        if( $spalten & PR_COL_ENDPREIS ) {
          open_td( 'mult', '', price_view( $endpreis ) );
          open_td( 'unit', '', "/ {$produkte_row['verteileinheit_anzeige']}" );
        }

        if( $spalten & PR_COL_BESTELLMENGE ) {
          open_td( 'mult' );
            printf( '%u / %u', $festbestellmenge * $kan_verteilmult
                  , ( ( $gruppen_id == $basar_id ) ? $basarbestellmenge : $toleranzbestellmenge ) * $kan_verteilmult );
            if( ! $gruppen_id )
              printf( ' / %u', $basarbestellmenge * $kan_verteilmult );
          open_td( 'unit', "style='border-right-style:none;'", $produkte_row['kan_verteileinheit'] );
          if( $status < STATUS_LIEFERANT and !$gruppen_id )
            open_td( '', "style='border-left-style:none;'", fc_link( 'produktverteilung', "class=question,text=,bestell_id=$bestell_id,produkt_id=$produkt_id" ) );
        }

        if( $spalten & PR_COL_BESTELLGEBINDE ) {
          open_td( 'mult' );
            if( $status == STATUS_BESTELLEN and ! $gruppen_id ) {
              open_span( 'bold', '', $gebinde );
              echo ' / ';
            }
            printf( '%.2lf / %.2lf', $festbestellmenge / $gebindegroesse , $gesamtbestellmenge / $gebindegroesse );
          open_td( 'unit' );
            printf( ' * (%s %s)', $produkte_row['kan_verteilmult'] * $produkte_row['gebindegroesse'], $produkte_row['kan_verteileinheit'] );
        }

        if( $spalten & PR_COL_LIEFERMENGE ) {
          if ($gruppen_id == $basar_id || $gruppen_id == $muell_id) {
            open_td( 'mult', '', sprintf( '%d', $liefermenge * $kan_verteilmult ) );
            open_td( 'unit', '', $produkte_row['kan_verteileinheit'] );
          } else if( $gruppen_id ) {    // Gruppenansicht: 2 spalten, V-Einheit benutzen:
            open_td( 'mult', '', sprintf( '%d', $produkte_row['verteilmenge'] * $kan_verteilmult ) );
            open_td( 'unit', '', $produkte_row['kan_verteileinheit'] );
          } else {               // Gesamtansicht: 4 spalten, Liefer-Einheit benutzen:
            open_td( 'mult' );
              $m = roundAmount($liefermenge_scaled, 4);
              if( $editAmounts ) {
                printf( "
                  <input name='liefermenge$produkt_id' class='right' type='text' size='6' value='%s'
                    title='tats&auml;chliche Liefermenge eingeben' $input_event_handlers >"
                , $m
                );
              } else {
                echo $m;
              }
              echo " *";
            open_td( 'unit', "style='border-right-style:none;'", $produkte_row['liefereinheit_anzeige'] );
            if( $editAmounts ) {
              open_td( '', "style='border-left-style:none;border-right-style:none;'" );
                //Checkbox für fehlende Lieferung. Löscht auch gleich Einträge in der Verteiltabelle
                ?> <input  title='Wurde nicht geliefert' type='checkbox' name='nichtGeliefert[]' value='<?php echo $produkt_id; ?>'
                     <?php echo $input_event_handlers; ?> > <?php
            }
            open_td( '', "style='border-left-style:none;'", fc_link( 'produktverteilung', "class=question,text=,bestell_id=$bestell_id,produkt_id=$produkt_id" ) );
          }
        }

        if ($spalten & PR_COL_BASARMENGE) {
          if ($gruppen_id) {
            open_td( 'mult', '', sprintf( '%d', $produkte_row['basarmenge'] * $kan_verteilmult ) );
            open_td( 'unit', '', $produkte_row['kan_verteileinheit'] );
          }
        }

        if( $spalten & PR_COL_LIEFERGEBINDE ) {
          open_td( 'mult', '', mult2string( $gebinde ) );  //  <- sic: ggf. auch bruchteile anzeigen!
          open_td( 'unit', '', sprintf( ' &times; (%s %s)'
                                      , $produkte_row['kan_liefermult_anzeige'] * $produkte_row['gebindegroesse'] / $lv_faktor
                                      , $produkte_row['kan_liefereinheit_anzeige'] ) );
        }

        if( $spalten & PR_COL_NETTOSUMME )
          open_td( 'number', '', price_view( $nettogesamtpreis ) );

        if( $spalten & PR_COL_BRUTTOSUMME )
          open_td( 'number', '', price_view( $bruttogesamtpreis ) );

        if( $spalten & PR_COL_VSUMME )
          open_td( 'number', '', price_view( $vgesamtpreis ) );

        if( $spalten & PR_COL_ENDSUMME )
          open_td( 'number', '', price_view( $endgesamtpreis ) );

    } //end while produkte array

    eval( $summenzeile );

  close_table();
  if($editAmounts){
    floating_submission_button();
    close_form();
  };

  if( $haben_nichtgeliefert && $select_nichtgeliefert ) {
    open_option_menu_row();
      open_td( '', "colspan='2'" );
        option_checkbox( 'spalten', PR_ROWS_NICHTGELIEFERT, "$nichtgeliefert_header zeigen"
                       , "$nichtgeliefert_header vorhanden; diese auch anzeigen?" );
    close_option_menu_row();
  }
  if( $option_nichtgefuellt && $haben_nichtgefuellt ) {
    open_option_menu_row();
      open_td( '', "colspan='2'" );
        option_checkbox( 'spalten', PR_ROWS_NICHTGEFUELLT, "nicht-volle Gebinde zeigen"
                       , 'nicht gefuellte Gebinde vorhanden; diese auch anzeigen?' );
    close_option_menu_row();
  }
}


function bestellfax_tex( $bestell_id, $spalten = 0xfffff ) {
  $produkte = sql_bestellung_produkte( ['bestell_id' => $bestell_id] );
  $bestellung = sql_bestellung( $bestell_id );

  $status = $bestellung['rechnungsstatus'];
  need( $status >= STATUS_LIEFERANT );

  $format = '\vrule width0.3pt height6mm depth3mm #';
  $header = '';

  if( $spalten & PR_COL_NAME ) {
    $format .= '&\hskip2ex\truncHBox{65mm}{#}\box\truncHBoxOut\hskip1ex plus1fil\vrule width0.3pt';
    $header .= '&Artikel';
  }
  if( $spalten & PR_COL_ANUMMER ) {
    $format .= '&\hskip2ex plus1fil#\hskip1ex\vrule width0.3pt';
    $header .= '&Artikel-Nr';
  }
  if( $spalten & PR_COL_BNUMMER ) {
    $format .= '&\hskip2ex plus1fil#\hskip1ex\vrule width0.3pt';
    $header .= '&Bestell-Nr';
  }
  if( $spalten & PR_COL_LIEFERMENGE ) {
    $format .= '&\hskip2ex plus1fil#\hskip3pt&#\hskip1ex plus1fil\vrule width0.3pt';
    $header .= '&\span Menge';
  }
  if( $spalten & PR_COL_LIEFERGEBINDE ) {
    $format .= '&\hskip2ex plus1fil#\hskip3pt&{\scriptsize #}\hskip1ex plus1fil\vrule width0.3pt';
    $header .= '&\span\normalsize Gebinde';
  }
  if( $spalten & PR_COL_LPREIS ) {
    $format .= '&\hskip2ex plus1fil#\hskip3pt&{\scriptsize #}\hskip1ex plus1fil\vrule width0.3pt';
    $header .= '&\span\normalsize\hskip-1ex Einzelpreis';
  };
  if( $spalten & PR_COL_NETTOSUMME ) {
    $format .= '&\hskip1ex plus1fil#\hskip1ex\vrule width0.3pt';
    $header .= '&Gesamtpreis';
  };
  $tabstart = '\halign{'.$format.'\cr'.$header.'\cr';

  $tex = $tabstart;

  $netto_summe = 0;

  foreach( $produkte as $produkte_row ) {
    $produkt_id = $produkte_row['produkt_id'];

    // preise je V-einheit:
    $nettopreis = $produkte_row['nettopreis'];

    $nettolieferpreis = $produkte_row['nettolieferpreis'];
    $lv_faktor = $produkte_row['lv_faktor'];

    $gesamtbestellmenge = $produkte_row['gesamtbestellmenge'];

    $gebindegroesse = $produkte_row['gebindegroesse'];
    $kan_verteilmult = $produkte_row['kan_verteilmult'];

    $liefermenge = $produkte_row['liefermenge'];
    $gebinde = $liefermenge / $gebindegroesse;
    $liefermenge_scaled = $liefermenge / $lv_faktor;

    if( $gebinde < 1 ) {
      continue;
    }

    $nettogesamtpreis = $nettopreis * $liefermenge;

    $netto_summe += $nettogesamtpreis;

    $zeile = '';
    if( $spalten & PR_COL_NAME ) {
      $name = $produkte_row['produkt_name'];
      $zeile .= '&' . tex_encode( $name );
    }
    if( $spalten & PR_COL_ANUMMER ) {
      $zeile .= '&' . $produkte_row['artikelnummer'];
    }
    if( $spalten & PR_COL_BNUMMER ) {
      $zeile .= '&' . $produkte_row['bestellnummer'];
    }
    if( $spalten & PR_COL_LIEFERMENGE ) {
      $zeile .= '&' . mult2string( $liefermenge_scaled * $produkte_row['kan_liefermult_anzeige'] )
                    . '&' . tex_encode( $produkte_row['kan_liefereinheit_anzeige'] );
    }
    if( $spalten & PR_COL_LIEFERGEBINDE ) {
      $zeile .= '&' . mult2string( $gebinde )
                    . '& $\times$ (' . mult2string( $produkte_row['kan_liefermult_anzeige'] * $produkte_row['gebindegroesse'] / $lv_faktor )
                              . '\,' . $produkte_row['kan_liefereinheit_anzeige'] . ')' ;
    }
    if( $spalten & PR_COL_LPREIS ) {
      $zeile .= '&' . sprintf( '%.2lf', $nettolieferpreis )
                    . '& / ' . tex_encode( $produkte_row['liefereinheit_anzeige'] );
    }
    if( $spalten & PR_COL_NETTOSUMME ) {
      $zeile .= '&' . sprintf( '%.2lf', $nettogesamtpreis );
    }

    $zeile .= '\cr';

    $tex .= $zeile;
  }

  $tex .= '}';
  return $tex;
}

function bestellcsv( $bestell_id, $spalten = 0xfffff, $sep = ';' ) {
  $produkte = sql_bestellung_produkte( ['bestell_id' => $bestell_id] );
  $bestellung = sql_bestellung( $bestell_id );

  $status = $bestellung['rechnungsstatus'];
  need( $status >= STATUS_LIEFERANT );

  $header = '';
/*
  if( $spalten & PR_COL_NAME ) {
    $header .= 'artikel' . $sep;
  }
*/
  if( $spalten & PR_COL_ANUMMER ) {
    $header .= 'artnr' . $sep;
  }
/*
  if( $spalten & PR_COL_BNUMMER ) {
    $header .= 'bestellnr' . $sep;
  }
  if( $spalten & PR_COL_LIEFERMENGE ) {
    $header .= 'menge' . $sep;
  }
*/
  if( $spalten & PR_COL_LIEFERGEBINDE ) {
    $header .= 'menge' . $sep; // Terra verlangt "menge"!
  }
/*
  if( $spalten & PR_COL_LPREIS ) {
    $header .= 'einzelpreis' . $sep;
  }
  if( $spalten & PR_COL_NETTOSUMME ) {
    $header .= 'gesamtpreis' . $sep;
  }
*/
  $header .= "kommentar\n";

  $csv = $header;

  $netto_summe = 0;

  foreach( $produkte as $produkte_row ) {
    $produkt_id = $produkte_row['produkt_id'];

    // preise je V-einheit:
    $nettopreis = $produkte_row['nettopreis'];

    $nettolieferpreis = $produkte_row['nettolieferpreis'];
    $lv_faktor = $produkte_row['lv_faktor'];

    $gesamtbestellmenge = $produkte_row['gesamtbestellmenge'];

    $gebindegroesse = $produkte_row['gebindegroesse'];
    $kan_verteilmult = $produkte_row['kan_verteilmult'];

    $liefermenge = $produkte_row['liefermenge'];
    $gebinde = $liefermenge / $gebindegroesse;
    $liefermenge_scaled = $liefermenge / $lv_faktor;

    if( $gebinde < 1 ) {
      continue;
    }

    $nettogesamtpreis = $nettopreis * $liefermenge;

    $netto_summe += $nettogesamtpreis;

    $zeile = '';
/*
    if( $spalten & PR_COL_NAME ) {
      $name = $produkte_row['produkt_name'];
      $zeile .= csv_encode( $name ) . $sep;
    }
*/
    if( $spalten & PR_COL_ANUMMER ) {
      $zeile .= $produkte_row['artikelnummer'] . $sep;
    }
/*
    if( $spalten & PR_COL_BNUMMER ) {
      $zeile .= $produkte_row['bestellnummer'] . $sep;
    }
    if( $spalten & PR_COL_LIEFERMENGE ) {
      $zeile .= mult2string( $liefermenge_scaled * $produkte_row['kan_liefermult_anzeige'] ) . $sep;
    }
*/
    if( $spalten & PR_COL_LIEFERGEBINDE ) {
      $zeile .= mult2string( $gebinde ) . $sep;
    }
/*
    if( $spalten & PR_COL_LPREIS ) {
      $zeile .= sprintf( '%.2lf', $nettolieferpreis ) . $sep;
    }
    if( $spalten & PR_COL_NETTOSUMME ) {
      $zeile .= sprintf( '%.2lf', $nettogesamtpreis ) . $sep;
    }
*/
    $zeile .= csv_encode( mult2string( $gebinde )
           . ' x ' . mult2string( $produkte_row['kan_liefermult_anzeige'] * $produkte_row['gebindegroesse'] / $lv_faktor ) . ' ' . $produkte_row['kan_liefereinheit_anzeige']
           . ' ' . $produkte_row['produkt_name'] );
    $zeile .= "\n";

    $csv .= $zeile;
  }

  return $csv;
}

/* unused
function select_products_not_in_list( $bestell_id ) {
  $bestellung = sql_bestellung( $bestell_id );
  $lieferanten_id = $bestellung['lieferanten_id'];
  $produkte = sql_produkte( array( 'lieferanten_id' => $lieferanten_id ) );

  ?> Produkt: <?php
  open_select( 'produkt_id' );
    echo "<option value='0' selected>(Bitte Produkt wählen)</option>";
    foreach( $produkte as $p ) {
      $produkt_id = $p['produkt_id'];
      $preis_id = sql_aktueller_produktpreis_id( $produkt_id );
      if( $preis_id ) {
        $p = sql_produkt( array( 'produkt_id' => $produkt_id, 'preis_id' => $preis_id ) );
      } else if( ! hat_dienst(4) ) {
        continue;
      }
      if( sql_produkte_anzahl( array( 'produkt_id' => $produkt_id, 'bestell_id' => $bestell_id ) ) ) {
        continue;
      }
      echo "<option value='{$p['produkt_id']}'>{$p['name']} (";
      if( $preis_id ) {
        echo "V-Preis: " . price_view( $p['vpreis'] ) ." / {$p['verteileinheit_anzeige']}";
      } else {
        echo "kein aktueller Preiseintrag";
      }
      echo ")</option>";
    }
  close_select();
}
*/

enum Distribution_Druck: int
{
  case Nein = 0;
  case Menge = 1;
  case Menge_Preis = 2;
}

function distribution_tabellenkopf( $status, Distribution_Druck $druck = Distribution_Druck::Nein ) {
  open_tr('legende');
    open_th('bottom', 'rowspan="2"', 'Gruppe');
    open_th('bottom oneline', 'colspan="2" rowspan="2"', 'bestellt (Toleranz)');
    if( $status >= STATUS_LIEFERANT ) {
      open_th('bottom', 'colspan="2" rowspan="2"', 'zugeteilt');
      if ($status >= STATUS_VERTEILT && $druck === Distribution_Druck::Nein) {
        open_th('bottom', 'colspan="2" rowspan="2"', 'Basarkäufe');
      }
      open_th('bottom', "title='Endpreis: mit MWSt. und ggf. Pfand und FC-Aufschlag (nur bei Gruppen)' rowspan='2'", 'Gesamtpreis');
      if( $druck !== Distribution_Druck::Nein )
        open_th('', 'colspan="'.($druck->value+2).'"', 'verteilt');
    }
  open_tr('legende');
    if( $status >= STATUS_LIEFERANT ) {
      if( $druck !== Distribution_Druck::Nein ) {
        open_th(''
                , 'colspan="'.($druck->value+2).'"');
        open_div('small', '', '&check;: wie erwartet');
        open_div('small', '', '&empty;: nichts');
        open_div('small', '', 'sonst: Menge');
      }
    }
  close_tr();
}

// Verteilliste: bestelltes Produkt, von dem nichts geliefert und nichts zugeteilt ist
//
function distribution_nicht_geliefert( $bestell_id, $produkt ) {
  open_tr( 'verteil_nicht_geliefert' );
    open_td( '', "colspan='8'" );
      echo $produkt['produkt_name'] . ': nichts geliefert, nichts zugeteilt ';
      echo fc_link( 'self', array( 'class' => 'href', 'text' => 'Mengen eintragen...', 'bestell_id' => $bestell_id
                                 , 'produkt_id' => $produkt['produkt_id'] ) );
    close_td();
  close_tr();
}

function distribution_produktdaten( $status, $bestell_id, $produkt_id, Distribution_Druck $druck = Distribution_Druck::Nein ) {
  $produkt = sql_produkt( array( 'bestell_id' => $bestell_id, 'produkt_id' => $produkt_id ) );
  open_tr();
    open_th( '', "id='produkt_{$bestell_id}_{$produkt_id}' " . ($status < STATUS_LIEFERANT ? "colspan='3'" : ($status >= STATUS_VERTEILT && $druck === Distribution_Druck::Nein ? "colspan='8'" : "colspan='6'"))
      . ($druck === Distribution_Druck::Menge ? ' rowspan="2"' : ''));
      if( $druck !== Distribution_Druck::Nein ) {
        open_div('', 'style="position:relative; margin:1ex; border:3px solid; border-radius:5px; float:left; width:10mm; height:10mm;"');
          open_span('hfill small', 'style="font-weight:normal; position:absolute; bottom:0; left:0;"', 'fertig');
        close_div();
      }
      open_div();
        open_div( '', "style='font-size:1.2em; margin:5px;'" );
          echo fc_link( 'produktpreise', array(
          'text' => $produkt['name'], 'class' => 'href', 'produkt_id' => $produkt_id, 'bestell_id' => $bestell_id ) );
        close_div();
        if ( $produkt['notiz'] ) {
          open_div('small');
            echo "Notiz: ", $produkt['notiz'];
          close_div();
        }
        open_div('small');
          printf( 'Gruppe %s', $produkt['produktgruppen_name'] );
          if( $produkt['artikelnummer'] ) {
            printf( '/ A-Nr: %s ', $produkt['artikelnummer'] );
          }
          printf( "/  Netto: %.2lf/%s / Endpreis: %.2lf/%s"
            , $produkt['nettopreis']
            , $produkt['verteileinheit']
            , $produkt['endpreis']
            , $produkt['verteileinheit']
          );
        close_div();
      close_div();

  if( $druck === Distribution_Druck::Menge ) {
      open_td('bottom', 'colspan="'.($druck->value + 2).'"');
      open_div('oneline', '', flag_view(false) . 'alles wie erwartet ' );
    open_tr();
  }
  if( $druck !== Distribution_Druck::Nein ) {
      open_th('bottom', '', '&check;' );
      open_th('bottom', '', '&empty;');
      open_th('bottom', 'style="min-width:4em"', 'Menge');
  }
  if( $druck === Distribution_Druck::Menge_Preis )
      open_th('bottom', 'style="min-width:4em"', 'Preis');

  close_tr();
}

function distribution_view( $status, $bestell_id, $produkt_id, $editable = false, Distribution_Druck $druck = Distribution_Druck::Nein  ) {
  global $js_on_exit;
  global $input_event_handlers;
  global $form_id;

  $mit_basarspalte = $status >= STATUS_VERTEILT && $druck == Distribution_Druck::Nein;

  $skip_basar_column = $mit_basarspalte ? function() { open_td('', 'colspan="2"', ''); } : function() {};

  $form_event_handlers = $input_event_handlers;

  $produkt = sql_produkt( array( 'bestell_id' => $bestell_id, 'produkt_id' => $produkt_id ) );
  $verteilmult = $produkt['kan_verteilmult'];
  $verteileinheit = $produkt['kan_verteileinheit'];
  $vpreis = $produkt['vpreis'];
  $endpreis = $produkt['endpreis'];
  $liefermenge = $produkt['liefermenge'] * $verteilmult;

  // angezeigte Werte der Eingabefelder: werden mitgeschickt, damit beim Speichern erkennbar ist, was wirklich
  // geaendert wurde (siehe update_distribution() in windows/produktverteilung.php)
  $ausgangswerte = [];

  $magicCalculator = "window.magicCalculator_{$bestell_id}_{$produkt_id}";
  $js_on_exit[] = "$magicCalculator = new MagicCalculator($bestell_id, $produkt_id, $verteilmult, $vpreis, $endpreis);";
  $js_on_exit[] = "\$('form_$form_id').observe('form:afterReset', function(event) { $magicCalculator.handleChangedDistribution(); });";

  $magic_style = "magic_{$bestell_id}_{$produkt_id}";

  open_tag('style', '', "id='{$magic_style}_style' type='text/css'");
  echo(".$magic_style { display: none; }");
  close_tag('style');

  $input_event_handlers = textfield_on_change_handler("on_change($form_id); $magicCalculator.handleChangedDistribution();");
  open_tr('summe');
    if( $status < STATUS_LIEFERANT ) {
      open_th('', "colspan='3'", 'Bestellte Mengen' );
    } else {
      open_th('', "colspan='3'", $editable
        ? fc_link( 'lieferschein', array( 'class' => 'href', 'text' => 'Liefermenge:', 'bestell_id' => $bestell_id
                                        , 'title' => 'Liefermenge laut Rechnung, zu ändern im Lieferschein...' ) )
        : 'Liefermenge:' );
      // nur Anzeige: die Liefermenge richtet sich nach der Rechnung und wird im Lieferschein geaendert
      open_td( 'mult', '', mult_view( $liefermenge ) );
        if( $editable )  // fuer MagicCalculator (js/foodsoft.js), wird nicht abgeschickt
          echo "<input type='hidden' id='liefermenge_{$bestell_id}_{$produkt_id}' value='" . mult2string( $liefermenge ) . "'>";
      open_td('unit','',$verteileinheit );
      $skip_basar_column();
      open_td('number','', price_view( $vpreis * $liefermenge / $verteilmult, ($editable ? "preis_{$bestell_id}_{$produkt_id}" : false), false, false) );
      if( $druck !== Distribution_Druck::Nein ) {
        open_td( '', '', flag_view(false) );
        open_td( '', '', flag_view(false) );
        open_td( '', '', '');
    }
      if( $druck === Distribution_Druck::Menge_Preis )
        open_td('', '', '');

      if ($editable) {
        open_td("right $magic_style", "colspan='2' id='magic_{$bestell_id}_{$produkt_id}_apply'",
            alink("javascript:$magicCalculator.applyResult(); on_change($form_id);", 'button', '&larr; OK' ));
      }
    }
  close_tr();

  // Zeile einer Gruppe. $vorlage: unsichtbare Zeile, aus der neue_gruppe() (js/foodsoft.js) die Zeile fuer eine neue Gruppe macht
  // $nur_basar: steht nicht auf dem Zettel und wird deshalb mit Tab uebersprungen
  $gruppenzeile = function( $gruppen_id, $name, $festmenge, $toleranzmenge, $verteilmenge, $basarmenge, $vorlage = false, $nur_basar = false )
    use( $status, $bestell_id, $produkt_id, $editable, $mit_basarspalte, $verteilmult, $verteileinheit, $endpreis, $magicCalculator, $magic_style, $druck ) {
    global $js_on_exit;
    open_tr( '', $vorlage ? "id='neue_gruppe_{$bestell_id}_{$produkt_id}' style='display:none;'" : '' );
      open_td( '', '', $name );
      open_td( 'mult', '', mult_view($festmenge) . " (".mult_view($toleranzmenge) .")" );
      open_td( 'unit', '', $verteileinheit );
      if( $status >= STATUS_LIEFERANT ) {
        open_td( 'mult', '', mult_view( $verteilmenge, ( $editable ? "menge_{$bestell_id}_{$produkt_id}_{$gruppen_id}" : false ), true, true, $nur_basar ? 'tabindex="-1"' : '', $verteilmult ) );
        open_td( 'unit', '', $verteileinheit );
        if ($mit_basarspalte) {
          open_td( 'mult', '', mult_view( $basarmenge, ( $editable ? "basarmenge_{$bestell_id}_{$produkt_id}_{$gruppen_id}" : false ), true, true, 'tabindex="-1"', $verteilmult ) );
          open_td( 'unit', '', $verteileinheit );
          open_td( 'number', '', price_view( $endpreis * ($verteilmenge + $basarmenge) / $verteilmult, ( $editable ? "preis_{$bestell_id}_{$produkt_id}_{$gruppen_id}" : false ), false, false ) );
        } else {
          open_td( 'number', '', price_view( $endpreis * $verteilmenge / $verteilmult, ( $editable ? "preis_{$bestell_id}_{$produkt_id}_{$gruppen_id}" : false ), false, false ) );
        }
        if( $druck !== Distribution_Druck::Nein ) {
          open_td( '', '', flag_view(false) );
          open_td( '', '', flag_view(false) );
          open_td( '', '', '');
        }
        if( $druck === Distribution_Druck::Menge_Preis )
          open_td( '', '', '' );
        if ($editable) {
          open_td( "mult $magic_style", '', mult_view( $verteilmenge, "magic_{$bestell_id}_{$produkt_id}_{$gruppen_id}", false, false ) );
          open_td( "unit $magic_style", '', $verteileinheit );
          if( ! $vorlage )
            $js_on_exit[] = "$magicCalculator.addGroupField('{$bestell_id}_{$produkt_id}_{$gruppen_id}');";
        }
      }
    close_tr();
  };

  $basar_id = sql_basar_id();
  $muell_id = sql_muell_id();
  $basar_festmenge = 0;
  $basar_toleranzmenge = 0;
  $basar_verteilmenge = sql_basar_verteilmenge( $bestell_id, $produkt_id ) * $verteilmult;
  $basar_restmenge = $basar_verteilmenge;
  $muellmenge = 0;
  $basarkaeufer = array();

  foreach( sql_gruppen( array( 'bestell_id' => $bestell_id, 'produkt_id' => $produkt_id ) ) as $gruppe ) {
    $gruppen_id = $gruppe['id'];
    $mengen = sql_select_single_row( select_bestellung_produkte( [
            'bestell_id' => $bestell_id
          , 'produkt_id' => $produkt_id
          , 'gruppen_id' => $gruppen_id
        ] )
      , true );
    if( $mengen ) {
      $mengen = preisdatenSetzen( $mengen );
      $toleranzmenge = $mengen['toleranzbestellmenge'] * $verteilmult;
      $festmenge = $mengen['gesamtbestellmenge'] * $verteilmult - $toleranzmenge;
      $verteilmenge = $mengen['verteilmenge'] * $verteilmult;
      $basarmenge = $mengen['basarmenge'] * $verteilmult;
    } else {
      $toleranzmenge = 0;
      $festmenge = 0;
      $verteilmenge = 0;
      $basarmenge = 0;
    }
    switch( $gruppen_id ) {
      case $muell_id:
        $muellmenge = $mengen['muellmenge'] * $verteilmult;
        continue 2;
      case $basar_id;
        $basar_toleranzmenge = $mengen['toleranzbestellmenge'] * $verteilmult;
        $basar_festmenge = $mengen['gesamtbestellmenge'] * $verteilmult - $basar_toleranzmenge;
        continue 2;
    }
    if (!$mit_basarspalte && $festmenge < 0.005 && $toleranzmenge < 0.005 && $verteilmenge < 0.005)
      continue;
    $basar_restmenge -= $basarmenge;
    $ausgangswerte["menge_{$bestell_id}_{$produkt_id}_{$gruppen_id}"] = mult2string( $verteilmenge );
    $ausgangswerte["basarmenge_{$bestell_id}_{$produkt_id}_{$gruppen_id}"] = mult2string( $basarmenge );
    $zeile = array( $gruppen_id, "{$gruppe['gruppennummer']} {$gruppe['name']}", $festmenge, $toleranzmenge, $verteilmenge, $basarmenge );
    if( $festmenge < 0.005 && $toleranzmenge < 0.005 && abs( $verteilmenge ) < 0.005 )
      $basarkaeufer[] = $zeile;
    else
      $gruppenzeile( ...$zeile );
  }

  if( $editable and $mit_basarspalte ) {
    $gruppenzeile( 'GRUPPE', 'NAME', 0, 0, 0, 0, true );
    open_tr();
      open_td( '', "colspan='8'", alink( "javascript:neue_gruppe( $bestell_id, $produkt_id, $form_id );", 'href', 'Gruppe hinzufügen...' )
        . "<input type='hidden' name='neue_gruppen_{$bestell_id}_{$produkt_id}' id='neue_gruppen_{$bestell_id}_{$produkt_id}' value='' disabled>" );
    close_tr();
  }
  // Gruppen, die nur im Basar gekauft haben, stehen nicht auf dem Zettel: getrennt darunter
  if( $basarkaeufer ) {
    open_tr();
      open_td( 'small', "colspan='8'", 'weder bestellt noch zugeteilt (Basarkäufe):' );
    close_tr();
    foreach( $basarkaeufer as $zeile )
      $gruppenzeile( ...array_merge( $zeile, array( false, true ) ) );
  }

  if( $status >= STATUS_LIEFERANT ) {
    open_tr('summe');
      open_td('', "colspan='3'", "M&uuml;ll:" );
      if( $editable ) {
        $ausgangswerte["menge_{$bestell_id}_{$produkt_id}_{$muell_id}"] = mult2string( $muellmenge );
        // ein Feld je Produkt statt eines je Menge, wegen max_input_vars:
        echo "<input type='hidden' name='ausgangswerte_{$bestell_id}_{$produkt_id}' value='" . json_encode( $ausgangswerte ) . "'>";
      }
      open_td( 'mult', '', mult_view( $muellmenge, ( $editable ? "menge_{$bestell_id}_{$produkt_id}_{$muell_id}" : false ), true, true, '', $verteilmult ) );
      open_td( 'unit', '', $verteileinheit );
      $skip_basar_column();
      open_td( 'number', '', price_view( $vpreis * $muellmenge / $verteilmult, ( $editable ? "preis_{$bestell_id}_{$produkt_id}_{$muell_id}" : false ), false, false ) );
      if( $druck !== Distribution_Druck::Nein ) {
        open_td( '', '', '' );
        open_td( '', '', flag_view(false) );
        open_td( '', '', '');
      }
      if( $druck === Distribution_Druck::Menge_Preis )
        open_td('', '', '');
      if ($editable) {
        open_td( "mult $magic_style", '', mult_view( $muellmenge, "magic_{$bestell_id}_{$produkt_id}_{$muell_id}", false, false ) );
        open_td( "unit $magic_style", '', $verteileinheit );
        $js_on_exit[] = "$magicCalculator.setTrashField('{$bestell_id}_{$produkt_id}_{$muell_id}');";
      }
    close_tr();
  }

  open_tr('summe');
    open_td('', '', fc_link( 'basar', 'class=href,text=Basar:' ) );
    open_td( 'mult', '', mult_view($basar_festmenge) . " (".int_view($basar_toleranzmenge).")" );
    open_td( 'unit', '', $verteileinheit );
    if( $status >= STATUS_LIEFERANT ) {
      open_td( 'mult', '');
      if ($editable) {
        echo alink("javascript:$magicCalculator.initUi();", 'magic').' ';
      }
      open_span('', "id='menge_{$bestell_id}_{$produkt_id}_{$basar_id}'", $basar_verteilmenge );
      close_td();
      open_td( 'unit', '', $verteileinheit );
      if ($mit_basarspalte) {
        open_td( 'mult', '', mult_view( $basar_restmenge, ( $editable ? "basarmenge_{$bestell_id}_{$produkt_id}_{$basar_id}" : false ), false, false, '', $verteilmult ) );
        open_td( 'unit', '', $verteileinheit );
        open_td( 'number', '', price_view( $vpreis * $basar_restmenge / $verteilmult, ($editable ? "preis_{$bestell_id}_{$produkt_id}_{$basar_id}" : false ), false, false) );
      } else {
        open_td( 'number', '', price_view( $vpreis * $basar_verteilmenge / $verteilmult, ($editable ? "preis_{$bestell_id}_{$produkt_id}_{$basar_id}" : false ), false, false) );
      }
      if ($druck !== Distribution_Druck::Nein) {
        open_td( '', '', flag_view(false) );
        open_td( '', '', flag_view(false) );
        open_td( '', '', '');
      }
      if( $druck === Distribution_Druck::Menge_Preis )
        open_td('', '', '');
      if ($editable) {
        $input_event_handlers = textfield_on_change_handler("$magicCalculator.updateUi();");
        open_td( "mult $magic_style" );
        echo alink("javascript:\$('magic_{$bestell_id}_{$produkt_id}_{$basar_id}').value = 0; $magicCalculator.updateUi();", 'button', '0 &rarr;').' ';
        echo(mult_view( $basar_verteilmenge, "magic_{$bestell_id}_{$produkt_id}_{$basar_id}", false, true, '', $verteilmult ) );
        close_td();
        open_td( "unit $magic_style", '', $verteileinheit );
        $js_on_exit[] = "$magicCalculator.setBazaarField('{$bestell_id}_{$produkt_id}_{$basar_id}');";
        $input_event_handlers = $form_event_handlers;
      }
    }
  close_tr();

  if( $editable ) {
    // Summenkontrolle und Knoepfe, gefuellt von js/verteilliste.js
    open_tr( 'verteil_kontrolle' );
      open_td( '', "colspan='8' id='kontrolle_{$bestell_id}_{$produkt_id}'", '' );
    close_tr();
    $js_on_exit[] = 'verteilliste.produkt( ' . json_encode( array(
        'id' => (int) $produkt_id
      , 'name' => html_entity_decode( $produkt['name'], ENT_QUOTES, 'UTF-8' )
      , 'einheit' => $verteileinheit
      , 'muell_id' => (int) $muell_id
      , 'basar_id' => (int) $basar_id
      , 'basar_bestellt' => round( $basar_festmenge, 3 )
      , 'form_id' => $form_id
      ), JSON_HEX_TAG ) . ' );';
  }
}

function abrechnung_overview( $abrechnung_id, $bestell_id_current = 0 ) {
  global $window;
  $bestell_id_set = sql_abrechnung_set( $abrechnung_id );
  $lieferanten_id = sql_bestellung_lieferant_id( current( $bestell_id_set ) );

  open_table('list');
    open_th('left',"colspan='5'" );
      echo count( $bestell_id_set ) .' Bestellungen bei ' . fc_link( 'edit_lieferant',
        array( 'text' => sql_lieferant_name( $lieferanten_id ) , 'class' => 'href' , 'lieferanten_id' => $lieferanten_id ) ) . ':';

    foreach( $bestell_id_set as $bestell_id ) {
      $bestellung = sql_bestellung( $bestell_id );
      open_tr();
        open_th( 'qquad', '', '&nbsp;' );
        open_td( '', '', $bestellung['name'] );
        open_td( '', '', $bestellung['lieferung'] );
        open_td( ( $window == 'bestellschein' && $bestell_id_current == $bestell_id ) ? 'highlight' : '', ''
          , fc_link( 'bestellschein', "class=browse,bestell_id=$bestell_id,text=Einzel-Lieferschein" ) );
        open_td( ( $window == 'abrechnung' && $bestell_id_current == $bestell_id ) ? 'highlight' : '', ''
          , fc_link( 'abrechnung', "class=browse,abrechnung_id=$abrechnung_id,bestell_id=$bestell_id,text=Einzel-Abrechnung" ) );
    }
    open_tr( 'summe' );
        open_th( 'qquad', '', '&nbsp;' );
        open_td();
        open_td();
        open_td( ( $window == 'gesamtlieferschein' && $bestell_id_current == 0 ) ? 'highlight' : '', ''
          , fc_link( 'gesamtlieferschein', "class=browse,abrechnung_id=$abrechnung_id,text=Gesamt-Lieferschein" ) );
        open_td( ( $window == 'abrechnung' && $bestell_id_current == 0 ) ? 'highlight' : '', ''
          , fc_link( 'abrechnung', "class=browse,abrechnung_id=$abrechnung_id,text=Gesamt-Abrechnung" ) );

  close_table();
}

function bestellung_overview( $bestell_id, $gruppen_id = 0 ) {
  global $login_gruppen_id, $window_id;

  $bestellung = sql_bestellung( $bestell_id );

  open_table('list');
      open_th('left','','Bestellung:');
      open_td('bold large');
        echo fc_link( 'lieferschein', array(
          'class' => 'href', 'text' => $bestellung['name'], 'bestell_id' => $bestell_id
          , 'title' => 'zum Bestellschein/Lieferschein...'
        ) );
        if( hat_dienst(4) and sql_bestellung_status( $bestell_id ) < STATUS_ABGERECHNET )
          echo fc_link( 'edit_bestellung', "bestell_id=$bestell_id,text=" );
        if( sql_dienste_nicht_bestaetigt( $bestellung['lieferung'] ) )
          div_msg( 'warn', "Vorsicht: ". fc_link( 'dienstplan', 'class=href,text=Dienstegruppen abwesend?' ) );
    open_tr();
      open_th('left','','Lieferant:');
      open_td('','', fc_link( 'edit_lieferant', array( 'text' => sql_lieferant_name( $bestellung['lieferanten_id'] )
                                                     , 'class' => 'href' , 'lieferanten_id' => $bestellung['lieferanten_id'] ) ) );
    open_tr();
      open_th('left','','Bestellzeitraum:');
      open_td('','', $bestellung['bestellstart'] .' - '. $bestellung['bestellende'] );
  if( $bestellung['aufschlag_prozent'] ) {
    open_tr();
      open_th('left', "title='prozentualer Aufschlag auf den Nettopreis aller Produkte'", 'Aufschlag der FC:');
      open_td('','', sprintf( "%.2lf %%", $bestellung['aufschlag_prozent'] ) );
  }
    open_tr();
      open_th('left','','Lieferung:');
      open_td('','', $bestellung['lieferung'] );
  if( $window_id != 'abrechnung' ) {
    open_tr();
      open_th('left','','Status:');
      open_td();
        abrechnung_kurzinfo( $bestell_id );
  }
  if( $gruppen_id ){
    open_tr();
      open_th('left','','Gruppe:');
        if( $gruppen_id == sql_basar_id() ) {
          open_td( 'alert', '', 'Basar' );
        } elseif( $gruppen_id == sql_muell_id() ) {
          // need( $gruppen_id != sql_muell_id() );
          open_td( 'alert', '', 'BadBank' );
        } else {
          open_td( '', '', gruppe_view( $gruppen_id ) );
          if( hat_dienst(4) or ( $gruppen_id == $login_gruppen_id ) ) {
            $kontostand = kontostand( $gruppen_id );
            open_tr();
              open_th('left','','Kontostand:');
              open_td( $kontostand < 0 ? 'crit' : '' );
                echo fc_link( hat_dienst(4) ? 'gruppenkonto' : 'meinkonto'
                            , array( 'gruppen_id' => $gruppen_id, 'class' => 'href', 'text' => price_view( $kontostand ) ) );
          }
        }
  }
  close_table();
}

function abrechnung_kurzinfo( $bestell_id ) {
  global $window;
  $row = sql_bestellung( $bestell_id );
  $status = $row['rechnungsstatus'];
  switch( $status ) {
    case STATUS_BESTELLEN:
      if( $window != 'bestellen' )
        echo fc_link( 'bestellen', array( 'bestell_id' => $bestell_id, 'class' => 'href' , 'text' => 'Bestellen...', 'window_id' => 'top' ) );
      else
        echo 'Bestellen';
      break;
    case STATUS_ABGERECHNET:
      $text = "abgerechnet
       <div class='quad smallskip'>
       <table class='layout hfill' style='color:#ed0000;'>
        <tr>
          <td class='small'>Rechnungsnummer:</td>
          <td class='small right'>". $row['rechnungsnummer'] ."</td>
        </tr>
        <tr>
          <td class='small'>Rechnungssumme:</td>
          <td class='small right'>". sprintf( '%.2lf', sql_bestellung_rechnungssumme($bestell_id) ) ."</td>
        </tr>
        <tr>
          <td class='small'>abgerechnet von:</td>
          <td class='small right'>". sql_dienstkontrollblatt_name( $row['abrechnung_dienstkontrollblatt_id'] ) ."</td>
        </tr>
      </table>
      </div>";
      echo fc_link( 'abrechnung', array( 'abrechnung_id' => $bestell_id, 'class' => 'href' , 'text' => $text ) );
      break;
    default:
      echo rechnung_status_string( $status );
      break;
  }
}

function buchung_kurzinfo( $id ) {
  global $muell_id, $login_gruppen_id;
  $row = sql_get_transaction( $id );
  $dir = ( ( $row['haben'] > 0 ) ? 'durch' : 'an' );
  if( $id > 0 ) { // bankueberweisung oder lastschrift
    $konto_id = $row['konto_id'];
    $auszug_nr = $row['kontoauszug_nr'];
    $auszug_jahr = $row['kontoauszug_jahr'];
    echo "Auszug: " . fc_link( 'kontoauszug', array(
                'konto_id' => $konto_id, 'auszug_jahr' => $auszug_jahr, 'auszug_nr' => $auszug_nr
              , 'text' => "$auszug_jahr / $auszug_nr ({$row['kontoname']})", 'class' => 'href' ) );
  } elseif( ( $gruppen_id = $row['gruppen_id'] ) > 0 ) {  // zahlung gruppe
    if( $gruppen_id == $muell_id ) {
      $typ = $row['transaktionstyp'];
      echo "interne Verrechnung: ";
      echo fc_link( 'verluste', array( 'class' => 'href', 'detail' => 0, 'text' => transaktion_typ_string( $typ )
                                     , 'title' => 'zur &Uuml;bersicht der Verluste...' ) );
    } else {
       $gruppen_name = sql_gruppenname($gruppen_id);
       if( ($gruppen_id == $login_gruppen_id) or hat_dienst(4,5) )
         echo "Zahlung $dir Gruppe " . fc_link( 'gruppenkonto', array(
                'gruppen_id' => $gruppen_id, 'class' => 'href', 'text' => sql_gruppenname( $gruppen_id ) ) );
       else
         echo "Zahlung $dir Gruppe $gruppen_name";
    }
  } else { // zahlung lieferant:
     $lieferanten_id = $row['lieferanten_id'];
     echo "Zahlung $dir Lieferant: " . fc_link( 'lieferantenkonto', array(
          'class' => 'href', 'lieferanten_id' => $lieferanten_id, 'text' => sql_lieferant_name( $lieferanten_id ) ) );
  }
}

function produktpreise_konsistenztest_problem_view( $probleme, $editable = false ) {
  foreach( $probleme as $problem ) {
    $show_button = false;
    if( $problem['error'] == 2 ) {
      echo "<div class='warn'>FEHLER: Preisintervall {$problem['produktpreis_id1']} nicht aktuell aber nicht abgeschlossen.</div>";
      $show_button = true;
    } else if( $problem['error'] == 1 ) {
      echo "<div class='warn'>FEHLER: Ueberlapp in Preishistorie: {$problem['produktpreis_id1']} und {$problem['produktpreis_id2']}.</div>";
      $show_button = true;
    }
    if( $editable && $show_button ) {
      $date = date_parse( $problem['vorschlag_ende'] );
      $jahr = $date['year'];
      $monat = sprintf("%02d", $date['month']);
      $tag = sprintf("%02d", $date['day']);
      div_msg( 'warn', fc_action( array( 'text' => "Eintrag {$problem['produktpreis_id1']} zum $jahr-$monat-$tag enden lassen"
                                      , 'title' => "Eintrag {$problem['produktpreis_id1']} zum $jahr-$monat-$tag enden lassen" )
                                , array(  'action' => 'zeitende_setzen', 'vortag' => '1', 'preis_id' => $problem['produktpreis_id1']
                                      , 'day' => "$tag", 'month' => "$monat", 'year' => "$jahr" ) ) );
    }
    if( $problem['error'] == 5 ) {
      div_msg( 'alert', 'HINWEIS: kein Preiseintrag fuer diesen Artikel vorhanden!' );
    } else if ($problem['error'] == 3) {
      div_msg('alert', 'HINWEIS: kein aktuell g&uuml;ltiger Preiseintrag fuer diesen Artikel vorhanden!');
    } else if ($problem['error'] == 4) {
      div_msg('alert', 'HINWEIS: aktueller Preis l&auml;uft aus!');
    }
  }
}

// preishistorie_view:
//  - kann preishistorie anzeigen
//  - kann preisauswahl fuer eine bestellung erlauben
//
function preishistorie_view( $produkt_id, $bestell_id = 0, $editable = false ) {
  global $mysqljetzt;
  need( $produkt_id );

  if( $bestell_id ) {
    $bestellvorschlag = sql_produkt( array( 'bestell_id' => $bestell_id, 'produkt_id' => $produkt_id ) );
    $preisid_in_bestellvorschlag = $bestellvorschlag['preis_id'];
    $rechnungsstatus = sql_bestellung_status( $bestell_id );
    $bestellung_name = sql_bestellung_name( $bestell_id );
    $legend = "Preiseintrag wählen für Bestellung $bestellung_name";
  } else {
    $legend = "Preis-Historie";
  }

  $produktpreis_probleme = sql_produktpreise_konsistenztest( false, $produkt_id )[$produkt_id] ?? [];

  if( sql_aktueller_produktpreis_id( $produkt_id ) and ! $bestell_id and ! $produktpreis_probleme ) {
    $initial = 'off';
  } else {
    $initial = 'on';
  }
  open_fieldset( 'big_form', '', $legend, $initial );
  open_div( 'price_history' );
    open_table( 'list hfill' );
      if( $bestell_id )
        open_th( '', "title='Preiseintrag für Bestellung $bestellung_name'", 'Aktiv' );
      open_th( '', "title='Interne eindeutige ID-Nummer des Preiseintrags'", 'Preis-ID' );
      open_th( '', "title='Bestellnummer'", 'B-Nr' );
      open_th( '', "title='Preiseintrag gültig ab'", 'von' );
      open_th( '', "title='Preiseintrag gültig bis'", 'bis' );
      open_th( '', "title='Nettopreis beim Lieferanten pro Liefer-Einheit' colspan='2'", 'L-Preis / L-Einheit' );
      open_th( '', '', 'MWSt' );
      open_th( '', "title='Pfand je V-Einheit'", 'Pfand' );
      open_th( '', "title='Gebindegröße'", 'Gebindegröße' );
      open_th( '', "title='Endpreis je V-Einheit' colspan='2'", 'V-Preis / V-Einheit' );
      open_th( '', "title='Herkunft'", 'Hrk');
      open_th( '', "title='Verband'", 'Vbd');
      open_th( '', "title='Hersteller'", 'Hst');
      open_th( '', "title='EAN (einzeln)'", 'EAN (einzeln)');
      open_th( '', "title='Bemerkung'", 'Bemerkung');

  $first = true;
  foreach( sql_produktpreise( $produkt_id, false, true ) as $pr1 ) {
    $references = references_produktpreis( $pr1['id'] );
    open_tr();
      if( $bestell_id ) {
        open_td( 'center', "style='padding:1ex 1em 1ex 1em;'" );
        if( $pr1['id'] == $preisid_in_bestellvorschlag ) {
          echo fc_link( '', array( 'class' => 'buttondown', 'text' => ' aktiv ', 'url' => ''
                               , 'title' => "gilt momentan f&uuml;r Bestellung $bestellung_name" ) );
        } else {
          if( $editable and ( $rechnungsstatus < STATUS_ABGERECHNET ) ) {
            echo fc_action( array( 'class' => 'buttonup', 'text' => ' setzen '
                                 , 'title' => "Preiseintrag für Bestellung $bestellung_name auswählen" )
                          , array( 'action' => 'preiseintrag_waehlen', 'preis_id' => $pr1['id'] ) );
          } else {
            echo " - ";
          }
        }
      }
      open_td( 'center oneline' );
        echo $pr1['id'];
        if( $editable and ( $references == 0 ) and $pr1['zeitende'] ) {
          echo fc_action( array( 'class' => 'drop', 'text' => ''
                               , 'title' => 'Dieser Preiseintrag wird nicht verwendet; löschen?' )
                          , "action=delete_price,preis_id={$pr1['id']}" );
        }
      open_td( 'center', '', $pr1['bestellnummer'] );
      open_td( 'center', '', $pr1['datum_start'] );
      open_td( 'center' );
        if( $pr1['zeitende'] ) {
          if ($first && $editable) {
            echo fc_action( array( 'class' => 'button', 'text' => 'Öffnen'
                                 , 'title' => "Preisintervall wieder öffnen" )
                          , array( 'action' => 'zeitende_loeschen', 'preis_id' => $pr1['id'] ) );
          }
          echo "{$pr1['datum_ende']}";
        } else {
          if( $editable ) {
            echo fc_action( array( 'class' => 'button', 'text' => 'Abschließen'
                                 , 'title' => "Preisintervall abschließen (z.B. falls Artikel nicht lieferbar)" )
                          , array( 'action' => 'zeitende_setzen', 'preis_id' => $pr1['id']
                                 , 'day' => date('d'), 'month' => date('m'), 'year' => date('Y') ) );
          } else {
            echo " - ";
          }
        }
      open_td( 'mult', '', price_view( $pr1['nettolieferpreis'] ) );
      open_td( 'unit', '', "/ {$pr1['liefereinheit_anzeige']}" );
      open_td( 'number', '', $pr1['mwst'] );
      open_td( 'number', '', $pr1['pfand'] );
      open_td( 'center oneline', '', gebindegroesse_view( $pr1 ) );
      open_td( 'mult', '', price_view( $pr1['vpreis'] ) );
      open_td( 'unit', '', "/ {$pr1['kan_verteilmult']} {$pr1['kan_verteileinheit']}" );
      open_td( 'center', '', $pr1['herkunft']);
      open_td( 'center', '', $pr1['verband']);
      open_td( 'center', '', $pr1['hersteller']);
      open_td( 'center', '', ean_view($pr1['ean_einzeln']).ean_links($pr1['ean_einzeln']));
      open_td( 'center', '', $pr1['bemerkung']);
    $first = false;
  }
  close_table();
  close_div();

  produktpreise_konsistenztest_problem_view( $produktpreis_probleme, $editable );

  close_fieldset();
}

/**
 * Zeige Bestellungen, bei denen das Produkt angeboten oder bestellt wurde
 *
 * @param[in] $produkt_id
 * @param[in] $bestell_id,
 *            optional: markiere Bestellung, aus der die Ansicht heraus aufgerufen wurde
 */
function bestellhistorie_view( $produkt_id, $bestell_id = 0, $initial = false ) {
  global $mysqljetzt;
  need( $produkt_id );

  $legend = "Bestell-Historie";
  open_fieldset( 'big_form', '', $legend, $initial ? 'on' : 'off' );
  open_div( 'order_history' );
    open_table( 'list hfill' );
      if( $bestell_id ) {
        open_th( '', "title='Aktuelle Bestellung'" );
        open_tag( 'input', '', "type='checkbox' disabled", '');
      }
      open_th( '', "title='Interne eindeutige ID-Nummer des Preiseintrags'", 'Preis-ID' );
      open_th( '', "title='Name der Bestellung'", 'Bestellung' );
      open_th( '', "title='Lieferdatum'", 'Lieferdatum' );
      open_th( '', "title='Status der Bestellung'", 'Status' );
      open_th( '', "title='Liefermenge' colspan=3", 'L-Menge' );

  foreach( sql_produkt_bestellhistorie( [ 'id' => $produkt_id] ) as $row ) {
    open_tr();
      if( $bestell_id ) {
        open_td( 'center', "style='padding:1ex 1em 1ex 1em;'" );
        open_tag( 'input', '', "type='checkbox' ".($row['bestellung_id'] == $bestell_id ? 'checked' : '').' disabled', '');
      }
      open_td( 'center' );
        echo fc_link( '', [ 'class' => 'href', 'text' => $row['preis_id'], 'bestell_id' => $row['bestellung_id'], 'detail' => 'bestellhistorie' ] );
      open_td( 'oneline' );
        echo fc_link( 'lieferschein', array(
          'class' => 'href', 'text' => $row['bestellung_name'], 'bestell_id' => $row['bestellung_id']
          , 'title' => 'zum Bestellschein/Lieferschein...'
        ) );
      open_td( 'center', '', $row['lieferdatum'] );
      open_td( 'center', '', rechnung_status_string( $row['rechnungsstatus'] ) );
      open_td( 'mult', '', mult2string( $row['liefermenge'] / $row['lv_faktor'] ).' *' );
      open_td( 'unit', "style='border-right-style:none;'", $row['liefereinheit_anzeige'] );
      open_td( '', "style='border-left-style:none;'", fc_link( 'produktverteilung', "class=question,text=,bestell_id={$row['bestellung_id']},produkt_id={$row['produkt_id']}" ) );
  }
    close_table();
  close_div();
  close_fieldset();
}



function auswahl_lieferant( $selected = 0 ) {
  $lieferanten = sql_lieferanten();
  if( ! $lieferanten ) {
    div_msg( 'warn left', "noch keine " . fc_link( 'lieferanten', 'text=Lieferanten,window_id=main,class=href' ). ' eingetragen!' );
    return;
  } else if( ! $selected ) {
    ?> <h4> Bitte Lieferant auswählen: </h4> <?php
  } else {
    ?> <h4> Lieferanten der Foodcoop: </h4> <?php
  }
  open_table('list',"width:600px;");
      open_th( '', '', 'Lieferanten' );
      open_th( '', '', 'Produkte' );
      open_th( '', '', 'Pfandverpackungen' );
    foreach( $lieferanten as $row ) {
      open_tr( ( $row['id'] == $selected ) ? 'active' : '' );
        open_td( '', '', fc_link( '', array( 'title' => 'Lieferant auswählen', 'lieferanten_id' => $row['id'], 'text' => $row['name'] ) ) );
        open_td( '', '', $row['anzahl_produkte'] );
        open_td( '', '', $row['anzahl_pfandverpackungen'] );
    }
  close_table();
}

function auswahl_konto( $selected = 0 ) {
  $konten = sql_konten();
  if( ! $konten ) {
    div_msg( 'warn left', 'noch keine Konten eingetragen!' );
    return;
  } else if( ! $selected ) {
    ?> <h4> Bitte Bankkonto auswählen: </h4> <?php
  } else {
    ?> <h4> Bankkonten der Foodcoop: </h4> <?php
  }
  open_table('list');
    open_th('','','Name');
    open_th('','','BLZ');
    open_th('','','Konto-Nr');
    open_th('','','Saldo');
    open_th('','','Online-Banking');
    open_th('','','Kommentar');
    if( hat_dienst(4) )
      open_th('','','Aktionen');
  foreach( sql_konten() as $row ) {
    open_tr( ( $row['id'] == $selected ) ? 'active' : '' );
      open_td( 'bold', '', fc_link( '', array( 'title' => 'Konto auswählen', 'konto_id' => $row['id'], 'text' => $row['name']
                                             , 'auszug_nr' => NULL, 'auszug_jahr' => NULL ) ) );
      open_td( '', '', $row['blz'] );
      open_td( '', '', $row['kontonr'] );
      open_td( 'number', '', price_view( sql_bankkonto_saldo( $row['id'] ) ) );
      if( ( $url = $row['url'] ) ) {
        open_td( '', '',"<a href=\"javascript:window.open('$url','onlinebanking').focus();\">$url</a></td>" );
      } else {
        open_td( '', '', '-' );
      }
      open_td( '', '', $row['kommentar'] );
      if( hat_dienst(4) )
        open_td( '', '', fc_link( 'edit_konto', "class=edit,text=,konto_id={$row['id']}" ) );
  }
  close_table();
}

function auswahl_bestellung( $bestell_id = 0 ) {
  global $mysqljetzt, $mysqlheute, $login_gruppen_id, $window;
  $laufende_bestellungen = sql_bestellungen( '( rechnungsstatus = '. STATUS_BESTELLEN.' )
                                                            and ( bestellstart <= NOW() ) ' );
  if( !  $laufende_bestellungen ) {
    div_msg( 'kommentar', 'Zur Zeit laufen leider keine Bestellungen!' );
    return;
  }
  $have_aufschlag = false;
  foreach( $laufende_bestellungen as $b ) {
    if( $b['aufschlag_prozent'] > 0 ) {
      $have_aufschlag = true;
      break;
    }
  }
  open_table( 'list', "style='width:600px;'" );
      open_th( '', '', 'Bestellung' );
      open_th( '', '', 'Lieferant' );
      open_th( '', '', 'Bestellschluss' );
      open_th( '', '', 'Lieferung' );
      open_th( '', '', 'Produkte' );
      if( $have_aufschlag ) {
        open_th( '', "title='Aufschlag der Foodcoop (Prozent vom Nettopreis)'", 'Aufschlag' );
      }

    foreach( $laufende_bestellungen as $row ) {
      $id = $row['id'];
      //jetzt die anzahl der produkte bestimmen ...
      $num = sql_select_single_field(
        "SELECT COUNT(*) as num FROM bestellvorschlaege WHERE gesamtbestellung_id=$id", 'num'
      );
      open_tr( $id == $bestell_id ? 'active' : '' );
      if( $id != $bestell_id )
        open_td( '', '', fc_link( 'bestellen', array( 'bestell_id' => $id, 'text' => $row['name'] ) ) );
      else
        open_td( 'bold', '', $row['name'] );
      open_td( '', '', lieferant_view($row['lieferanten_id']) );
      open_td( ( $row['bestellende'] < $mysqljetzt ? 'bold' : '' ), '', $row['bestellende'] );
      $link = fc_link( 'bestellschein', array( 'title' => 'zum Bestellschein'
                    , 'class' => 'href', 'bestell_id' => $id, 'text' => $row['lieferung'] ) );
      if( hat_dienst(4) && ( $row['lieferung'] < $mysqlheute ) ) {
        open_td( 'Alert', "title='Lieferdatum in der Vergangenheit --- bitte korrigieren!'" );
        $link = "<blink>$link</blink";
      } else {
        open_td();
      }
        echo $link;
      open_td( '', '', $num );
      if( $have_aufschlag ) {
        open_td( 'number', '', $row['aufschlag_prozent'] . '%' );
      }
    }
    if( ( $window != 'bestellen' ) && ! sql_gruppe_letzte_bestellung( $login_gruppen_id ) ) {
      open_tr();
        open_th( 'left', $have_aufschlag ? "colspan='6'" : "colspan='5'" );
          open_span( 'bold alert', '', "<img src='img/arrow.up.blue.png'><blink> HIER </blink><img src='img/arrow.up.blue.png'>" );
          echo " klicken zum Mitbestellen! ";
          open_span( 'small', '', '(this message will appear once)' );
    }
  close_table();
}

/**
 * Produziert ein neues select-Feld mit den möglichen
 * Diensten.
 */
function dienst_selector($pre_select, $id=""){
  $s = "<select name='dienst_$id'>";

    //var_dump($_SESSION['DIENSTEINTEILUNG']);
    foreach ($_SESSION['DIENSTEINTEILUNG'] as $key => $i) {
         if ($i == $pre_select) $select_str="selected";
              else $select_str = "";
         $s .= "<option value='".$i."' ".$select_str.">".$i."</option>\n"; }
  $s .= "</select>";
  return $s;
}

/*
 * Zeigt die Gruppenmitglieder einer Gruppe als Tabellenansicht an.
 * Argument: sql_members($group_id)
 */
function membertable_view( $gruppen_id, $editable = FALSE, $super_edit = FALSE, $head = TRUE ) {
  $gruppendaten = sql_gruppe( $gruppen_id );
  if( $editable or $super_edit )
    open_form( '', 'action=edit' );

  open_fieldset( 'small_form', '', $super_edit ? 'Gruppendaten:' : 'Mitglieder:' );
    if( $super_edit ) {
      open_div( 'medskip bold' );
        open_span( 'left', '', "Gruppenname: " . string_view( sql_gruppenname( $gruppen_id ), 24, 'gruppenname' ) );
        open_span( 'qquad', '', "Sockeleinlage für Gruppe: " . price_view( $gruppendaten['sockeleinlage_gruppe'] ) );
      close_div();
      medskip();
    }
    open_table('list');
    if( $head ) {
      open_th( '', '', 'Vorname' );
      open_th( '', '', 'Name' );
      open_th( '', '', 'Mail' );
      open_th( '', '', 'Telefon' );
      open_th( '', '', 'Diensteinteilung' );
      if($super_edit) {
        open_th( '', '', 'Sockeleinlage' );
        open_th( '', '', 'Aktionen' );
      }
      if( hat_dienst(5) ) {
        open_th( '', 'Notiz' );
      }
    }

    foreach( sql_gruppe_mitglieder( $gruppen_id ) as $row ) {
      open_tr();
        $id = $row['gruppenmitglieder_id'];
        open_td( '', '', string_view( $row['vorname'], 10, $editable ? "vorname_$id" : false ) );
        open_td( '', '', string_view( $row['name'], 16, $editable ? "name_$id" : false ) );
        open_td( '', '', string_view( $row['email'], 20, $editable ? "email_$id" : false ) );
        open_td( '', '', string_view( $row['telefon'], 12, $editable ? "telefon_$id" : false ) );

        if($super_edit){
          open_td( '', '', dienst_selector( $row['diensteinteilung'], $id ) );
          open_td( '', '', price_view( $row['sockeleinlage'] ) );
          open_td( '', '', fc_action( array( 'class' => 'drop', 'title' => 'Gruppenmitglied löschen'
                                           , 'confirm' => 'Soll das Gruppenmitglied wirklich GELÖSCHT werden?' )
                                    , array( 'action' => 'delete', 'person_id' => $id ) ) );
        } else {
          open_td( '', '',  $row['diensteinteilung'] );
        }
        if( hat_dienst(5) ) {
          open_td( '', '', $row['notiz'] );
        }
    }
    close_table();

    if($super_edit or $editable) {
      open_div( 'right medskip' );
        submission_button();
      close_div();
    }

  close_fieldset();

  if( $editable or $super_edit )
    close_form();
}

/*
 * Zeigt die Gruppenmitglieder einer Gruppe als Formularansicht an.
 * Argument: sql_members($group_id)
 */
function memberform_view( $gruppen_id, $editable = FALSE, $super_edit = FALSE) {

  $gruppendaten = sql_gruppe( $gruppen_id );
  if( ! $editable && ! $gruppendaten['avatars_count'] ) {
    // no photos - fallback to compact view:
    return membertable_view( $gruppen_id );
  }

  if( $editable or $super_edit )
    open_form( array( 'attr' => 'enctype="multipart/form-data"' ), 'action=edit' );

  open_fieldset( 'small_form', '', $super_edit ? 'Gruppendaten:' : 'Mitglieder:' );
    if( $super_edit ) {
      open_div( 'medskip bold' );
        open_span( 'left', '', "Gruppenname: " . string_view( $gruppendaten['name'], 24, 'gruppenname' ) );
        open_span( 'qquad', '', "Sockeleinlage für Gruppe: " . price_view( $gruppendaten['sockeleinlage_gruppe'] ) );
      close_div();
      open_div( 'top', '', "Notiz: <textarea style='display:block;' name='notiz_gruppe' id='notiz_gruppe' rows='3' cols='80'>{$gruppendaten['notiz_gruppe']}</textarea>" );
      medskip();
    }

    foreach( sql_gruppe_mitglieder( $gruppen_id ) as $row ) {
      $id = $row['gruppenmitglieder_id'];
      $row['avatar_url'] = get_avatar_url($row);
      open_div( 'floatright' );
        avatar_view($row);
      close_div();

      open_table('form');
        open_tag('col', '', '', '');
        open_tag('col', 'hfill', '', '');
        open_tr();
          open_td( '', '', 'Vorname: ');
          open_td( 'hfill', '', string_view( $row['vorname'], 10, $editable ? "vorname_$id" : false ) );
        open_tr();
          open_td( '', '', 'Name: ' );
          open_td( 'hfill', '', string_view( $row['name'], 16, $editable ? "name_$id" : false ) );
        open_tr();
          open_td( '', '', 'Mail: ' );
          open_td( 'hfill', '', string_view( $row['email'], 20, $editable ? "email_$id" : false ) );
        open_tr();
          open_td( '', '', 'Telefon: ' );
          open_td( 'hfill', '', string_view( $row['telefon'], 12, $editable ? "telefon_$id" : false ) );
        if ($editable) {
          open_tr();
            open_td( '', '', 'Slogan: ' );
            open_td( 'hfill', '', string_view( $row['slogan'], 80, $editable ? "slogan_$id" : false ) );
          open_tr();
            open_td( '', '', 'URL: ' );
            open_td( 'hfill', '', string_view( $row['url'], 255, $editable ? "url_$id" : false ) );
          open_tr();
            open_td( '', '', 'Bild: ' );
            open_td( '', '');
              open_tag('input', '', "name='avatar_$id' type='file' size='40' maxlength='256000' accept='image/jpg,image/png'", '');
              open_tag('input', '', "name='avatar_delete_$id' type='checkbox' value='1'", 'löschen');
        }
        open_tr();
          open_td( '', '', 'Diensteinteilung: ' );
          if($super_edit){
            open_td( '', '', dienst_selector( $row['diensteinteilung'], $id ) );
          } else {
            open_td( '', '',  $row['diensteinteilung'] );
          }
        if($super_edit) {
          open_tr();
            open_td( '', '', 'Sockeleinlage: ' );
            open_td( '', '', price_view( $row['sockeleinlage'] ) );
          open_tr();
            open_td( '', '', 'Notiz: ' );
            open_td( '', '', "<textarea name='notiz_$id' id='notiz_$id' rows='3' cols='80'>{$row['notiz']}</textarea>" );
          open_tr();
            open_td( '', '', 'Aktionen: ' );
            open_td( '', '', fc_action( array( 'class' => 'drop', 'title' => 'Gruppenmitglied löschen'
                                             , 'confirm' => 'Soll das Gruppenmitglied wirklich GELÖSCHT werden?' )
                                      , array( 'action' => 'delete', 'person_id' => $id ) ) );
        }
      close_table();
      medskip();
    }

    if($super_edit or $editable) {
      open_div( 'right medskip' );
        submission_button();
      close_div();
    }

  close_fieldset();

  if( $editable or $super_edit )
    close_form();
}

function avatar_view( $member_row ) {
  $url = $member_row['url'];
  $slogan = $member_row['slogan'];

  if( ! $member_row['avatar_url'] )
    return;

  open_div( 'center' );
    if ($url)
      open_tag( 'a', '', "href='$url'" );
    open_tag( 'img', 'avatar', "src='{$member_row['avatar_url']}'", '');
    open_div('', "title='{$member_row['gruppenname']}'", "{$member_row['vorname']} ({$member_row['gruppennummer']})");
    if ($url)
      close_tag( 'a' );
    open_div('small', '', "Dienst {$member_row['diensteinteilung']}");
    open_div('small italic', 'style="width:150px;"', $slogan);
  close_div();

}

function join_details( &$details, $prefix, $value, $context = false, $catalogue_record = array() ) {
  if( $value )
  {
    if( $context ) {
      $acronym_details = unalias_columns( $catalogue_record, $context );
      if( !$acronym_details ) {
        $acronym_details = current( sql_catalogue_acronym( $context, $value ) );
      }
      if ( $acronym_details['definition'] ) {
        if( $acronym_details['url'] ) {
          $value = "<a title='$value' "
              . "href='{$acronym_details['url']}'>{$acronym_details['definition']}</a>";
        } else {
          $value = "<span title='$value'>{$acronym_details['definition']}</span>";
        }
      }
    }
    $details[] = "$prefix$value";
  }
}


function catalogue_product_details( $catalogue_record ) {
  if( !is_array($catalogue_record) || empty($catalogue_record) )
    return '';

  $details = array();

  join_details( $details, '', $catalogue_record['bemerkung']);
  join_details( $details
          , '<span title="Herkunft">Hrk:</span> '
          , $catalogue_record['herkunft']
          , 'hrk'
          , $catalogue_record);
  join_details( $details
          , '<span title="Verband">Vbd:</span> '
          , $catalogue_record['verband']
          , 'vbd'
          , $catalogue_record);
  join_details( $details
          , '<span title="Hersteller">Hst:</span> '
          , $catalogue_record['hersteller']
          , 'hst'
          , $catalogue_record);
  join_details( $details
          , '<span title="European Article Number">EAN</span> ',
          ean_links($catalogue_record['ean_einzeln']));

  return join('; ', $details);
}

function catalogue_acronym_view( $editable ) {
  global $input_event_handlers, $foodsoftdir;

  $acronyms = mysql2array( doSql ("SELECT * from catalogue_acronyms "
          . "ORDER BY context, acronym") );

  // $decoder = function($string) { return html_entity_decode($string, ENT_QUOTES, 'UTF-8' ); };
  foreach( $acronyms as $n => $row )
    foreach( $row as $name => $val )
      $acronyms_decoded[ $n ][ $name ] = html_entity_decode( $val, ENT_QUOTES, 'UTF-8' );

  open_javascript(toJavaScript("var acronymParameters", $acronyms_decoded ));

  $ui_form = open_form();
    $input_event_handlers = '';
    open_fieldset('small_form', '', 'Auswahl');
      open_table('small_form hfill');
        open_tag('col', '', '', '');
        open_tag('col', 'hfill', '', '');
        open_tr();
          open_td('', '', 'Suche:');
          open_td('', '', string_view('', 20, 'search', 'id=search', true, 'hfill'));
        open_tr();
          open_td('', '', 'Akronym:');
          open_td('');
            open_select('', 'size=8 id="acronymSelect" class="hfill"');
            close_select();
      close_table();
    close_fieldset();
    open_fieldset('small_form', 'id=edit', $editable ? 'Bearbeiten' : 'Details');
      open_table('small_form hfill', '');
        open_tag('col', '', '', '');
        open_tag('col', '', 'style="width:50%"', '');
        open_tag('col', '', 'style="width:50%"', '');
        open_tr();
          open_td('', '', 'Akronym:');
          open_td('', '', string_view('', 20, 'acronym', 'tabindex=1', $editable, 'hfill'));
          open_td('right');
            echo ('Kontext: ');
            if ($editable) {
              open_select('context', 'id="context" tabindex=3');
                ?>
                <option value='hrk'>Herkunft</option>
                <option value='vbd'>Verband</option>
                <option value='hst'>Hersteller</option>
                <?php
              close_select();
            } else {
              echo string_view('', 20, 'context', 'tabindex=3', $editable, 'hfill');
            }
        open_tr();
          open_td('', '', 'Definition:');
          open_td('', 'colspan=2', string_view('', 60, 'definition', 'tabindex=2', $editable, 'hfill'));
        open_tr();
          open_td('', '"', 'Bemerkung:');
          open_td('', 'colspan=2', string_view('', 60, 'comment', 'tabindex=4', $editable, 'hfill'));
        open_tr();
          open_td('', '', 'URL:');
          open_td('', 'colspan=2', string_view('', 60, 'url', 'tabindex=5', $editable, 'hfill'));
      close_table();
      if ($editable) {
        medskip();
        open_div();
          html_button('Neu', '', 'addAcronym();');
          html_button('Zurücksetzen', '', 'resetEditData();');
          html_button('Löschen', '', 'deleteAcronym();');
        close_div();
      }
    close_fieldset();
  close_form();

  $update_form = open_form('action=update');
    floating_submission_button();
    hidden_input('changes', '', "id='changes'");
    /* ?><textarea name='changes' id='changes' rows=10 cols=80></textarea> <?php */
  close_form();

  ?><script type='text/javascript' src='<?php echo $foodsoftdir . '/' . mit_version( "js/Acronyms.js" ); ?>' language='javascript'></script><?php
  open_javascript();
  ?>

  var acronyms;
  var changes;

  var updateFormIndex = <?php echo $update_form; ?>;
  var uiFormId = <?php echo $ui_form; ?>;
  var editable = <?php echo $editable ? 'true' : 'false'; ?>;

  var acronymSelect = $('acronymSelect');
  var searchableSelect = new SearchableSelect(acronymSelect, $('search'));

  var acronymInput = $('acronym');
  var contextInput = $('context');
  var definitionInput = $('definition');
  var commentInput = $('comment');
  var urlInput = $('url');

  disableAutocomplete(acronymInput);
  disableAutocomplete(definitionInput);
  disableAutocomplete(commentInput);
  disableAutocomplete(urlInput);

  var currentEditData = null;

  function reset() {
    acronyms = acronymParameters.collect(function(p) {
      return new Acronym.fromParameters(p);
    });
    changes = new AcronymChanges($('changes'), updateFormIndex);
    changes.setOriginalData(acronyms);
    searchableSelect.setEntries(acronyms);

    currentEditData = null;
    displayEditData();
    changes.publish();
  }

  function readEditData() {
    if (currentEditData === null)
      return;

    currentEditData.set(
        currentEditData.id,
        contextInput.value,
        acronymInput.value,
        definitionInput.value,
        commentInput.value,
        urlInput.value);

    currentEditDataChanged();
  }

  function currentEditDataChanged() {
    searchableSelect.updateEntry(currentEditData);
    changes.check(currentEditData);
  }

  function selectAcronym(data) {
    if (editable)
      readEditData();

    if (data.id === undefined)
      data = null;

    currentEditData = data;

    displayEditData();
  }

  function setField(element, value) {
    if (editable)
      element.value = value;
    else
      element.textContent = value;
  }

  function setDisplayContext(value) {
    if (editable)
      contextInput.value = value;
    else {
      switch (value) {
        case 'hrk': value = 'Herkunft'; break;
        case 'vbd': value = 'Verband'; break;
        case 'hst': value = 'Hersteller'; break;
      }
      contextInput.textContent = value;
    }
  }

  function displayEditData() {
    if (currentEditData !== null) {
      setField(acronymInput, currentEditData.acronym);
      setDisplayContext(currentEditData.context);
      setField(definitionInput, currentEditData.definition);
      setField(commentInput, currentEditData.comment);
      setField(urlInput, currentEditData.url);
    } else {
      setField(acronymInput, '');
      <?php
      // leave for new acronym
      // setField(contextInput, ''); ?>
      setField(definitionInput, '');
      setField(commentInput, '');
      setField(urlInput, '');
    }
  }

  function addAcronym() {
    var a = Acronym.makeNew();
    if (currentEditData !== null)
      a.context = currentEditData.context;
    acronyms.push(a);
    changes.check(a);
    searchableSelect.appendEntry(a);
    searchableSelect.select(a);
    acronymInput.select();
  }

  function deleteAcronym() {
    if (currentEditData === null)
      return;
    if (currentEditData.isDeleted())
      return;
    if (currentEditData.isNew()) {
      var oldData = currentEditData;
      currentEditData = null;
      changes.remove(oldData.id);
      acronyms = acronyms.without(oldData);
      searchableSelect.remove(oldData);
    } else {
      currentEditData.markDeleted();
    }
    currentEditDataChanged();
    displayEditData();
  }

  function resetEditData() {
    if (currentEditData === null)
      return;

    if (currentEditData.isDeleted()) {
      changes.remove(currentEditData.id);
      currentEditData.unmarkDeleted();
    }
    changes.revert(currentEditData);
    currentEditDataChanged();
    displayEditData();
  }

  function onFieldChange(enterPressed) {
    if (!editable)
      return;
    if (currentEditData === null) {
      var a = Acronym.makeNew();
      currentEditData = a;
      acronyms.push(a);
      searchableSelect.appendEntry(a);
      searchableSelect.select(a); // will call readEditData()
      return;
    }
    readEditData();
    if (enterPressed) {
      <?php // addAcronym(); ?>
      currentEditData = null;
      displayEditData();
      acronymInput.select();
      searchableSelect.selectIndex(-1);
      acronymSelect.scrollTop = acronymSelect.scrollHeight;
    }
  }

  function updownHandler(event) {
    if (event.target == contextInput)
      return;

    var delta = 0;
    if (event.keyCode === Event.KEY_UP)
      delta = -1;
    else if (event.keyCode === Event.KEY_DOWN)
      delta = 1;

    if (!delta)
      return;

    event.stop();
    searchableSelect.moveSelection(delta);
  }

  reset();

  $('edit').on('keypress', updownHandler);
  acronymSelect.observe('option:selected', function(event) { selectAcronym(event.memo); });
  installTextFieldChangeHandler($('edit'), onFieldChange);
  $('form_'+updateFormIndex).on('form:afterReset', reset);

  <?php
  close_javascript();

  return $update_form;
}

function unlisted_products_view( array $gesamtbestellung, string $action, bool $amount_input = false, string $confirmation = '') {
  open_form( '', "action=$action");
    open_table('small_form');
      open_tr();
        open_td('', '', 'Suche:');
        open_td('', 'colspan=2', string_view('', 20, 'search', 'id=search', true, 'hfill'));
      open_tr();
        open_td();
          open_div('', '', 'Produkt:');
        open_td('', 'colspan=2');
          open_select('produkt_id', 'size=8 id="productSelect" class="hfill"');
          close_select();
      open_tr();
        open_td('', '', 'Produktgruppe:');
        open_td('', 'id="productGroup",colspan=2', '');
      if( $amount_input ) {
        open_tr();
          open_td('', '', 'Menge:');
          open_td('', 'colspan=2');
            echo mult_view( 0, 'menge', true, true, 'disabled' );
            open_span('unit', 'id="suppUnit"');
            close_span();
          close_td();
      }
      open_tr();
        open_td('', '', '');
        open_td('', 'id="productLink"', '');
        open_td('right');
          submission_button( 'Produkt hinzuf&uuml;gen', true, $confirmation );
    close_table();
  close_form();

  $unlisted_products = sql_produkte( array(
    (hat_dienst( 4 ) ? 'price_on_date_or_null' : 'price_on_date')
        => $gesamtbestellung['lieferung']
  , 'not_in_order' => $gesamtbestellung['id']
  , 'lieferanten_id' => $gesamtbestellung['lieferanten_id']  ));

  $json_list = [];
  foreach ($unlisted_products as $p) {
    $json = array();
    $json['id'] = $p['produkt_id'];
    $json['name'] = $p['name'];
    $price = $p['vpreis'] ?? null;
    if (!is_null($price))
      $price = price_view($price);
    $json['price'] = $price;
    $json['distUnit'] = $p['verteileinheit_anzeige'] ?? null;
    $json['suppUnit'] = $p['liefereinheit_anzeige'] ?? null;
    $json['suppBundle'] = is_null($price) ? null : ($p['lv_faktor'] ? $p['gebindegroesse'] / $p['lv_faktor'] : 0);
    $json['group'] = $p['produktgruppen_name'];
    $json['link'] = fc_link('produktdetails', array(
          'produkt_id' => $p['produkt_id']
        , 'text' => 'Produktdetails'
        , 'class' => 'button noleftmargin'));
    $json_list[] = $json;
  }

  open_javascript();
    echo toJavaScript('var unlistedProducts', $json_list);
  ?>
  var UnlistedProduct = Class.create({
    initialize: function(other) {
      this.id = other.id;
      this.name = other.name;
      this.price = other.price;
      this.distUnit = other.distUnit;
      this.suppUnit = other.suppUnit;
      this.suppBundle = other.suppBundle;
      this.group = other.group;
      this.link = other.link;
    },
    setOption: function(option) {
      option.value = this.id;
      option.innerHTML = this.name;
      option.innerHTML += ' (';
      if (this.price === null) {
        option.innerHTML += 'kein aktueller Preiseintrag';
      } else {
        option.innerHTML += 'V-Preis: ' + this.price + ' / ' + this.distUnit;
      }
      option.innerHTML += ')';
    }
  });

  var searchableSelect = new SearchableSelect($('productSelect'), $('search'));
  var productGroupCell = $('productGroup');
  var productLinkCell = $('productLink');
  var suppUnitCell = $('suppUnit');
  var amountInput = $('menge');

  unlistedProducts = unlistedProducts.collect(function(product) {
    return new UnlistedProduct(product);
  });

  function showDetails(unlistedProduct) {
    productGroupCell.innerHTML = unlistedProduct.group;
    productLinkCell.innerHTML = unlistedProduct.link;
    if (amountInput) {
      amountInput.value = unlistedProduct.suppUnit ? unlistedProduct.suppBundle : 0;
      amountInput.disabled = !unlistedProduct.suppUnit;
      suppUnitCell.innerHTML = unlistedProduct.suppUnit
        ? " * " + unlistedProduct.suppUnit
        : "";
    }
  }

  searchableSelect.setEntries(unlistedProducts);

  $('productSelect').on('option:selected', function(event) { showDetails(event.memo); } );

  <?php
  close_javascript();
}


?>
