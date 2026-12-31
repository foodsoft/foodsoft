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
// login.php
//
// anmeldescript:
//  - prueft, ob benutzer schon angemeldet (per cookie)
//  - verarbeitet neuanmeldungen
//  - per "login=dienstwechsel" wird der dienst innerhalb der laufenden anmeldung gewechselt
//  - per "login=logout" wird ein logout (loeschen des cookie) erzwungen
//  - falls nicht angemeldet: anmeldeformular wird ausgegeben
//  - kommt die anmeldung aus dem DokuWiki ($wiki_seite), leitet index.php danach dorthin zurueck
//
// bei erfolgreicher anmeldung werden global gesetzt:
//  - $angemeldet == TRUE
//  - $login_gruppen_id
//  - $login_gruppen_name
//  - $session_id
//  - $login_dienst (0, 1, 3, 4 oder 5)
// falls $login_dienst > 0 ausserdem:
//  - $coopie_name
//  - $dienstkontrollblatt_id

function init_login() {
  global $angemeldet, $session_id, $login_gruppen_id, $login_gruppen_name
       , $login_dienst, $dienstkontrollblatt_id, $coopie_name
       , $reconfirmation_muted;
  $angemeldet=FALSE;
  $session_id = 0;
  $login_gruppen_id = FALSE;
  $login_gruppen_name = FALSE;
  $login_dienst = 0;
  $dienstkontrollblatt_id = FALSE;
  $coopie_name= FALSE;
  $reconfirmation_muted = FALSE;
}

function login_lifetime() {
  global $login_lifetime;
  if( $login_lifetime === 'session' )
    return 0;
  if( preg_match('/(\d+)\s*h/', $login_lifetime, $matches) )
    return $matches[1] * 60 * 60;
  if( preg_match('/(\d+)\s*d/', $login_lifetime, $matches) )
    return $matches[1] * 24 * 60 * 60;
  // otherwise, it's something broken which we'll treat as 'session', too:
  return 0;
}

// Adresse der Wiki-Seite, von der die Anmeldung kam, sonst ''
function wiki_rueckweg() {
  global $wiki_seite;
  $wikibase = getenv( 'wikibase' );
  return ( $wikibase && ( $wiki_seite ?? '' ) !== '' ) ? "$wikibase/doku.php?id=" . rawurlencode( $wiki_seite ) : '';
}

function set_foodsoftkeks( $keks, $lifetime ) {
  return setcookie( 'foodsoftkeks', $keks, $lifetime ? time() + $lifetime : 0, '/' );
}

function logout() {
  init_login();
  unset( $_COOKIE['foodsoftkeks'] );
  setcookie( 'foodsoftkeks', '0', time() - 60, '/' );
}

// IDs aus cleanID() von DokuWiki enthalten keines dieser Zeichen:
const WIKI_SEITE_MUSTER = '/^[^\s<>"\'&?#%\/\\\\]*$/';

init_login();
global $dienstwechsel_problem, $dienstwechsel_hinweis, $person_waehlen;
$dienstwechsel_problem = '';
$dienstwechsel_hinweis = '';
$person_waehlen = 0;  // sonst: Dienst, fuer den erst noch "Wer und was?" zu klaeren ist (windows/dienstperson.php)
global $login, $from_dokuwiki, $readonly;  // im DokuWiki laeuft dieses Skript innerhalb einer Funktion

// Seite im DokuWiki, von der die Anmeldung kommt (vom Plugin gesetzt, danach im Formular): dorthin geht es zurueck, siehe
// wiki_rueckweg(). Nur die ID, keine Adresse, damit das Formular nicht auf fremde Seiten weiterleiten kann.
global $wiki_seite, $window, $window_id;
if( $from_dokuwiki ) {
  $window = 'menu';      // sonst setzt das index.php; fuer die Links im Anmeldeformular
  $window_id = 'main';
}

$problems = '';

$telefon ='';
$name ='';
$notiz ='';
$eintrag_von_heute = true;

$login_lifetime_seconds = login_lifetime();

// pruefen, ob schon eingeloggt:
//
if( isset( $_COOKIE['foodsoftkeks'] ) && ( strlen( $_COOKIE['foodsoftkeks'] ) > 1 ) ) {
  sscanf( $_COOKIE['foodsoftkeks'], "%u_%s", $session_id, $cookie );
  $row = sql_select_single_row( "SELECT *, TIMESTAMPDIFF(MINUTE, muteReconfirmation_timestamp, NOW()) AS muteReconfirmation_elapsed FROM sessions WHERE id=$session_id", true );
  if( ! $row ) {
    $problems .= "<div class='warn'>nicht angemeldet</div>";
  } elseif( $cookie != $row['cookie'] ) {
    $problems .= "<div class='warn'>Fehler im Keks: nicht angemeldet</div>";
  } else {
    // anmeldung ist gueltig:
    $login_gruppen_id = $row['login_gruppen_id'];
    $login_dienst = $row['dienst'];
    // ohne Dienst steht in der Sitzung noch der letzte Eintrag, siehe login=dienstwechsel; Buchungen duerfen ihn nicht verwenden:
    $letzter_eintrag_id = $row['dienstkontrollblatt_id'];
    $dienstkontrollblatt_id = ( $login_dienst > 0 ? $letzter_eintrag_id : 0 );
    $login_gruppen_name = sql_gruppenname( $login_gruppen_id );

    if (! is_null($row['muteReconfirmation_elapsed']) && $row['muteReconfirmation_elapsed'] < 60 )
        $reconfirmation_muted = TRUE;
  }
  if( ! in_array( $login_dienst, array( 0, 1, 3, 4, 5 ) ) )
    $problems = $problems .  "<div class='warn'>interner fehler: ungueltiger dienst</div>";
  if( $login_dienst > 0 ) {
    if( $dienstkontrollblatt_id > 0 ) {
      ( $row =  current( sql_dienstkontrollblatt( $dienstkontrollblatt_id ) ) )
        or $problems = $problems .  "<div class='warn'>Dienstkontrollblatt-Eintrag nicht gefunden</div>";
      if( $row ) {
        $coopie_name = $row['name'];
        $eintrag_von_heute = $row['von_heute'];
      }
    } else {
      $problems = $problems .  "<div class='warn'>interner fehler: ungueltige dienstkontrollblatt_id</div>";
    }
  }
  if( ! $problems ) {  // login ok, weitermachen...
    $angemeldet = TRUE;
  } else {  // irgendwas war falsch... zurueck auf los:
    logout();
  }
}

// pruefen, ob neue login daten uebergeben werden:
//
get_http_var( 'login', 'w', '' );
if( ! $from_dokuwiki )
  get_http_var( 'wiki_seite', WIKI_SEITE_MUSTER, '' ) or $wiki_seite = '';
switch( $login ) {
  case 'login':
    get_http_var( 'login_gruppen_id', 'u' )
      or $problems .= "<div class='warn'>FEHLER: keine Gruppe ausgewaehlt</div>";
    get_http_var( 'passwort','R' )
      or $problems .= "<div class='warn'>FEHLER: kein Passwort angegeben</div>";
    get_http_var( 'dienst', 'u' )
      or $problems .= "<div class='warn'>FEHLER: kein Dienst ausgewaehlt</div>";

    if( ! in_array( $dienst, array( 0, 1, 3, 4, 5 ) ) ) {
      $problems .= "<div class='warn'>FEHLER: kein gueltiger Dienst angegeben</div>";
    }

    if( ! $problems ) {
      if( $gruppe = check_password( $login_gruppen_id, $passwort ) ) {
        $login_gruppen_name = $gruppe['name'];
      } else {
        $problems .= "<div class='warn'>FEHLER: Passwort leider falsch</div>";
      }
    }

    if( ! $problems ) {
      // alles ok: neue session erzeugen, zunaechst ohne Dienst. Die Namen der Mitglieder erscheinen erst nach dem
      // Passwort; mit der Wahl der Person beginnt dann der Dienst (login=dienstwechsel).
      $login_dienst = 0;
      $dienstkontrollblatt_id = 0;
      $coopie_name = false;
      $person_waehlen = $dienst;
      $cookie = random_hex_string( 5 );
      $session_id = sql_insert( 'sessions', array(
        'cookie' => $cookie
      , 'login_gruppen_id' => $login_gruppen_id
      , 'dienst' => 0
      , 'dienstkontrollblatt_id' => 0
      ) );
      $keks = $session_id.'_'.$cookie;
      need( set_foodsoftkeks( $keks, $login_lifetime_seconds ), "setcookie() fehlgeschlagen" );
      $angemeldet = TRUE;
      $eintrag_von_heute = true;
      logger( "successful login. client: {$_SERVER['HTTP_USER_AGENT']} {$activate_mozilla_kludges} {$activate_safari_kludges} {$activate_exploder_kludges}" );
    }
    break;
  case 'dienstwechsel':
    // Wechsel innerhalb der laufenden Anmeldung; gilt fuer alle Fenster, siehe set_itan()
    if( ! $angemeldet )
      break;
    need_http_var( 'dienst', 'u' );
    need( in_array( $dienst, array( 0, 1, 3, 4, 5 ) ), 'kein gueltiger Dienst angegeben' );
    get_http_var( 'person', '/^([mt][0-9]+|frei)$/', '' ) or $person = '';
    get_http_var( 'notiz', 'H', '' );
    if( $dienst == $login_dienst && ! $person )
      break;
    if( $dienst > 0 ) {
      if( $person ) {
        $wer = person_einlesen( $person );
        if( is_string( $wer ) ) {
          $dienstwechsel_problem = "Nicht &uuml;bernommen: $wer";
          $person_waehlen = $dienst;
          break;
        }
      } else {
        // dieselbe Person wie bisher; aus "kein Dienst": wer in dieser Anmeldung heute zuletzt Dienst hatte
        // (nicht: in der Gruppe, denn andere Mitglieder arbeiten oft gleichzeitig an eigenen Rechnern)
        if( $login_dienst > 0 )
          $wer = $row;
        else
          $wer = ( $letzter_eintrag_id > 0 ? current( sql_dienstkontrollblatt( $letzter_eintrag_id ) ) : false );
        if( ! $wer || ! $wer['von_heute'] || ! sql_dienstkontrollblatt_heute( $login_gruppen_id, $dienst, $wer['name'] ) ) {
          $person_waehlen = $dienst;  // Person und Notiz abfragen
          break;
        }
        if( ! $login_dienst )
          $dienstwechsel_hinweis = "Weiter als {$wer['name']}.";
      }
    }
    logger( "Dienstwechsel: $login_dienst -> $dienst" );
    $login_dienst = $dienst;
    if( $login_dienst > 0 ) {
      $coopie_name = $wer['name'];
      $dienstkontrollblatt_id = dienstkontrollblatt_eintrag(
        false, $login_gruppen_id, $login_dienst, $coopie_name, $wer['telefon'], $notiz, $wer['gruppenmitglied_id']
      );
      $notiz = '';
    } else {
      $letzter_eintrag_id = $dienstkontrollblatt_id;
      $dienstkontrollblatt_id = 0;
      $coopie_name = false;
    }
    sql_update( 'sessions', $session_id, array(
      'dienst' => $login_dienst
    , 'dienstkontrollblatt_id' => ( $login_dienst > 0 ? $dienstkontrollblatt_id : $letzter_eintrag_id )
    ) );
    $eintrag_von_heute = true;
    break;
  case 'logout':
    $problems .= "<div class='ok'>Abgemeldet!</div>";
  case 'silentlogout':
    // ggf. noch  dienstkontrollblatt-Eintrag aktualisieren:
    if( $login_dienst > 0 and $dienstkontrollblatt_id > 0 ) {
      get_http_var( 'telefon', 'H', '' );
      get_http_var( 'notiz', 'H', '' );
      dienstkontrollblatt_eintrag(
        $dienstkontrollblatt_id, $login_gruppen_id, $login_dienst, $coopie_name, $telefon, $notiz
      );
      // nicht ins Anmeldeformular fuer die naechste Person uebernehmen:
      $telefon = $notiz = '';
    }
    logout();
    break;
}

// Anmeldung laeuft ueber Mitternacht hinaus: neuer Eintrag im Dienstkontrollblatt fuer dieselbe Person.
// Erst nach der Abmeldung oben, damit deren Notiz beim alten Tag landet; reines Lesen im Wiki ist kein Dienst.
//
if( $angemeldet && ! $eintrag_von_heute && ! $from_dokuwiki && ! $readonly ) {
  $dienstkontrollblatt_id = dienstkontrollblatt_eintrag(
    false, $login_gruppen_id, $login_dienst, $coopie_name, $row['telefon'], '', $row['gruppenmitglied_id']
  );
  sql_update( 'sessions', $session_id, array( 'dienstkontrollblatt_id' => $dienstkontrollblatt_id ) );
}

if( $angemeldet ) {
  if( $login_lifetime_seconds && array_key_exists( 'foodsoftkeks', $_COOKIE ) ) // bump expiry
    set_foodsoftkeks( $_COOKIE['foodsoftkeks'], $login_lifetime_seconds );
  return;
}

// ab hier: benutzer ist nicht eingeloggt; wir setzen alles zurueck und zeigen das anmeldeformular:

logout();  // nicht korrekt angemeldet: alles zuruecksetzen...
require_once("head.php");
setWikiHelpTopic( ':' );

open_div( 'kommentar', '', $motd );

open_javascript();
?>
function pick_login_dropdown() {
  var source = $('login_gruppen_id');
  var text = $('login_gruppen_id_text');

  text.value = source.value % 1000;
}

function pick_login_text() {
  var source = $('login_gruppen_id_text');
  var dropdown = $('login_gruppen_id');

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
<?php
close_javascript();

// we need $foodsoftdir in form action to allow login from DokuWiki:
//
open_form( "url=$foodsoftdir/index.php", array( 'login' => 'login', 'wiki_seite' => $wiki_seite ?? '' ) );
  open_fieldset( 'small_form', "style='padding:2em;width:800px;'", 'Anmelden' );
    if( "$problems" )
      echo "$problems";
    open_div( 'kommentar', "style='padding:1em;'", 'Anmeldung für die Foodsoft und fürs Doku-Wiki der Foodsoft:' );
    open_div( 'newfield', '', "
      <label> ". ( $FC_acronym == 'LS' ? 'Kunde:' : 'Gruppe:' ) ."</label>
      <input type='text' size='4' name='login_gruppen_id_text' id='login_gruppen_id_text' value=''
          onkeyup='pick_login_text();'>
      <select size='1' name='login_gruppen_id' id='login_gruppen_id'
          onchange='pick_login_dropdown();'>
        ". optionen_gruppen() ."
      </select>
      <label style='padding-left:4em;'>Passwort:</label>
        <input type='password' size='8' name='passwort' value=''>
    " );
    open_div( 'newfield', '', 'Ich mache gerade...' );
    open_table();
      open_tr();
        open_td();
          echo " <input class='checkbox' type='radio' name='dienst' value='0'
                 onclick='dienstform_off();' ";
          echo ( $login_dienst ? '>' : 'checked>' );
          echo ( $FC_acronym == 'LS' ? '<label>keine Aktion</label>' : '<label>keinen Dienst</label>' );
        open_td();
          echo " <input class='checkbox' type='radio' name='dienst' value='1'
                 onclick='dienstform_on();' ";
          echo ( $login_dienst == 1 ) ? ' checked>' : '>';
          echo "<label title='Verteiler'>" . ( $FC_acronym == 'LS' ? 'Aktion' : 'Dienst' ) . " I/II </label>";
        open_td();
          echo " <input class='checkbox' type='radio' name='dienst' value='3'
                 onclick='dienstform_on();' ";
          echo ( $login_dienst == 3 ) ? ' checked>' : '>';
          echo "<label title='Kellerdienst'>" . ( $FC_acronym == 'LS' ? 'Aktion' : 'Dienst' ) . " III</label>";
        open_td();
          echo " <input class='checkbox' type='radio' name='dienst' value='4'
                 onclick='dienstform_on();' ";
          echo ( $login_dienst == 4 ) ? ' checked>' : '>';
          echo "<label title='Abrechnung'>" . ( $FC_acronym == 'LS' ? 'Aktion' : 'Dienst' ) . " IV</label>";
        open_td();
          echo " <input class='checkbox' type='radio' name='dienst' value='5'
              onclick='dienstform_on();' ";
          echo ( $login_dienst == 5 ) ? ' checked>' : '>';
          echo "<label title='Mitgliederverwaltung'>" . ( $FC_acronym == 'LS' ? 'Aktion' : 'Dienst' ) . " V</label>";
    close_table();
    open_div( 'kommentar', "id='nodienstform' style='display:" . ( $login_dienst ? 'none' : 'block' ) .";'" );
      if( $FC_acronym == 'LS' ) {
        echo "Wenn du nur bestellen oder dein Konto einsehen m&ouml;chtest, brauchst Du hier keine Aktion auszuw&auml;hlen.";
      } else {
        echo "Wenn du nur bestellen oder dein Gruppenkonto einsehen m&ouml;chtest, brauchst Du hier keinen Dienst auszuw&auml;hlen.";
      }
    close_div();
    open_div( '', "id='dienstform' style='display:" . ( $login_dienst ? 'block' : 'none' ) .";'" );
      open_div( 'kommentar', '', "
        Wenn Du Dich f&uuml;r " . ( $FC_acronym == 'LS' ? 'eine Aktion' : 'einen Dienst' ) . " anmeldest,
        kannst Du zus&auml;tzliche Funktionen der Foodsoft nutzen; au&szlig;erdem wirst Du
        automatisch ins " . ( $FC_acronym == 'LS' ? 'Kontrollblatt' : 'Dienstkontrollblatt' ) . " eingetragen.
        Wer du bist, fragt die Foodsoft im n&auml;chsten Schritt.
      " );
    close_div();
    open_div( 'newfield right' );
      submission_button('OK');
    close_div();
  close_fieldset();
  $login_form_id = "form_$form_id";
close_form();

open_javascript( "
  function dienstform_on() {
    document.getElementById('dienstform').style.display = 'block';
    document.getElementById('nodienstform').style.display = 'none';
  }
  function dienstform_off() {
    document.getElementById('dienstform').style.display = 'none';
    document.getElementById('nodienstform').style.display = 'block';
  }
  \$('$login_form_id').onsubmit = pick_login_text;
  document.observe('dom:loaded', pick_login_text);
" );

// Auswahl aus windows/dienstperson.php: 'm<id>', 't<id>' (siehe sql_dienst_personen()) oder 'frei' mit Name und Telefon
// rueckgabe: array mit 'name', 'telefon', 'gruppenmitglied_id' oder Fehlermeldung
//
function person_einlesen( $wahl ) {
  global $login_gruppen_id, $coopie_name, $telefon;
  if( $wahl !== 'frei' ) {
    $personen = sql_dienst_personen( $login_gruppen_id );
    return $personen[ $wahl ] ?? 'diese Person geh&ouml;rt nicht (mehr) zur Gruppe';
  }
  $bisher = $coopie_name;
  get_http_var( 'telefon', 'H', '' );
  get_http_var( 'coopie_name', 'H', '' );
  $name = trim( $coopie_name );
  $coopie_name = $bisher;
  if( strlen( $name ) < 2 )
    return 'kein Name angegeben';
  if( strlen( $name ) > 100 )
    return 'Name ist zu lang';
  return array( 'name' => $name, 'telefon' => $telefon, 'gruppenmitglied_id' => 0 );
}

// $form: '' fuer 'Dienst IV', 'mit' fuer 'mit Dienst IV' bzw. 'ohne Dienst'
function dienst_name( $dienst, $form = '' ) {
  global $FC_acronym;
  $wort = ( $FC_acronym ?? '' ) == 'LS' ? 'Aktion' : 'Dienst';
  if( ! $dienst )
    return $form ? "ohne $wort" : ( $wort == 'Aktion' ? 'keine Aktion' : 'kein Dienst' );
  $nummern = array( 1 => 'I/II', 3 => 'III', 4 => 'IV', 5 => 'V' );
  return ( $form ? "$form " : '' ) . "$wort " . $nummern[ $dienst ];
}

// Knopf und ausklappbare Auswahl fuer die Kopfzeile
function dienstwechsel_view() {
  global $login_dienst;
  $titel = array( 0 => 'nur bestellen und Konto einsehen', 1 => 'Verteiler', 3 => 'Kellerdienst', 4 => 'Abrechnung', 5 => 'Mitgliederverwaltung' );
  open_div( 'oneline', "style='padding-top:4px;margin-left:-0.8em;'" );  // aeusserer Abstand der Knoepfe
  echo "<a class='button' id='dienstwechsel_knopf' href='javascript:dienstwechsel_zeigen();'
          title='ohne neue Anmeldung, gilt f&uuml;r alle offenen Fenster'>Dienst wechseln</a>";
  if( $login_dienst )
    echo ' ' . fc_link( 'dienstperson', 'class=button' );
  close_div();
  open_div( '', "id='dienstwechsel' style='display:none;'" );
    open_form( array( 'window' => 'menu', 'attr' => "onsubmit='return dienstwechsel_pruefen( this );'" ), 'login=dienstwechsel' );
      open_div( 'smallskip' );
        foreach( $titel as $dienst => $text ) {
          if( $dienst != $login_dienst )
            echo "<button type='submit' class='button' name='dienst' value='$dienst' title='$text'>" . dienst_name( $dienst ) . "</button> ";
        }
      close_div();
    close_form();
  close_div();
}

function nur_fuer_dienst() {
  global $login_dienst;
  for( $i = 0; $i < func_num_args(); $i++ ) {
    if( $login_dienst == func_get_arg($i) )
      return TRUE;
  }
  div_msg( 'warn', 'Keine Berechtigung' );
  exit();
}
function hat_dienst() {
  global $login_dienst;
  for( $i = 0; $i < func_num_args(); $i++ ) {
    if( $login_dienst == func_get_arg($i) )
      return true;
  }
  return false;
}

exit();

?>
