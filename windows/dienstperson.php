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


// dienstperson.php
//
// "Wer und was?" nach der Anmeldung mit Dienst und beim Dienstwechsel ($person_waehlen, siehe code/login.php);
// im laufenden Dienst: Person wechseln und Notiz ins Dienstkontrollblatt eintragen
//
assert( $angemeldet ) or exit();

get_http_var( 'zieldienst', 'u', $person_waehlen, true );
if( $person_waehlen )
  $zieldienst = $self_fields['zieldienst'] = $person_waehlen;
$dienst = ( in_array( $zieldienst, array( 1, 3, 4, 5 ) ) ? (int) $zieldienst : (int) $login_dienst );
if( ! $dienst ) {
  div_msg( 'kommentar', 'Du bist ohne Dienst angemeldet. ' . fc_link( 'menu', 'class=button,text=Weiter' ) );
  return;
}
$laufend = ( $dienst == $login_dienst );

get_http_var( 'action', 'w', '' );
if( $laufend && $action == 'notiz' ) {
  fail_if_readonly();
  need_http_var( 'notiz', 'H' );
  dienstkontrollblatt_eintrag( $dienstkontrollblatt_id, $login_gruppen_id, $login_dienst, $coopie_name, '', trim( $notiz ) );
  $notiz = '';
  div_msg( 'ok', 'Notiz gespeichert.' );
}

if( $laufend ) {
  $eintrag = current( sql_dienstkontrollblatt( $dienstkontrollblatt_id ) );
  echo '<h1 class="buendig">Dienstkontrollblatt: ' . dienst_name( $dienst ) . ", $coopie_name</h1>";
  open_form( '', 'action=notiz' );
    if( $eintrag['notiz'] !== '' )
      open_div( 'smallskip', '', "Bisherige Notiz: {$eintrag['notiz']}" );
    open_div( 'smallskip', '', "<label for='notiz'>Notiz erg&auml;nzen:</label>" );
    echo "<textarea cols='80' rows='3' name='notiz' id='notiz'></textarea>";
    open_div( 'smallskip' );
      echo "<button type='submit' class='button' style='margin-left:0;'>Notiz speichern</button>";
    close_div();
  close_form();
  echo '<h2 class="buendig" style="margin:2.5em 0 0 0;">Person wechseln</h2>';
} else {
  echo '<h1 class="buendig">Wer und was?</h1>';
  open_div( 'kommentar', "style='margin-left:0;padding-left:0;'", 'Du wirst f&uuml;r ' . dienst_name( $dienst ) . ' ins Dienstkontrollblatt eingetragen. '
    . ( wiki_rueckweg()
      ? "<a class='href' href='" . wiki_rueckweg() . "'>Doch ohne Dienst weiter</a>"
      : fc_link( 'menu', array( 'class' => 'href', 'text' => $login_dienst ? 'Doch bei ' . dienst_name( $login_dienst ) . ' bleiben' : 'Doch ohne Dienst weiter' ) ) ) );
}

$personen = sql_dienst_personen( $login_gruppen_id );
open_form( array( 'window' => 'menu', 'zieldienst' => NULL ), array( 'login' => 'dienstwechsel', 'dienst' => $dienst, 'wiki_seite' => $wiki_seite ) );
  if( ! $laufend ) {
    open_div( 'smallskip', '', "<label for='notiz'>Notiz f&uuml;rs Dienstkontrollblatt (freiwillig):</label>" );
    // nach einem Fehler steht hier die schon eingegebene Notiz:
    echo "<textarea cols='80' rows='2' name='notiz' id='notiz'>$notiz</textarea>";
  }
  if( $personen && ! $laufend )
    echo '<h2 class="buendig" style="margin:1.5em 0 0 0;">Eintragen als</h2>';
  open_div( 'medskip' );
    foreach( $personen as $p ) {
      $aktuell = ( $login_dienst > 0 && $p['name'] === $coopie_name );
      if( $laufend && $aktuell )
        continue;
      $class = 'button person' . ( $aktuell || count( $personen ) == 1 ? ' vorschlag' : '' );
      echo "<button type='submit' class='$class' name='person' value='{$p['wahl']}' data-name='{$p['name']}' data-kurz='{$p['kurz']}'
              onclick=\"person_merken( this.readAttribute( 'data-name' ) );\">{$p['name']}</button> ";
    }
  close_div();
  open_div( 'medskip' );
    // Enter wuerde sonst den ersten Knopf des Formulars ausloesen:
    $enter = "onkeydown=\"if( event.keyCode == 13 ) { \$('person_frei').click(); return false; }\"";
    echo ( $personen ? 'Jemand anderes: ' : ( $laufend ? '' : 'Eintragen als ' ) ) . "
      <label>Name: <input type='text' size='20' maxlength='50' name='coopie_name' value='' $enter></label>
      <label>Telefon: <input type='text' size='16' name='telefon' value='' $enter></label>
      <button type='submit' class='button' name='person' value='frei' id='person_frei' onclick='return person_frei_pruefen( this.form );'>Weiter</button>";
  close_div();
close_form();
if( ! $laufend ) {
  $js_on_exit[] = 'person_vorschlagen();';
  // die Seite erscheint nach einem POST unter anderer Adresse; so fuehrt auch Neuladen wieder hierher:
  $js_on_exit[] = "if( window.history.replaceState ) window.history.replaceState( null, null, 'index.php?window=dienstperson&window_id=main&zieldienst=$dienst' );";
}

?>
