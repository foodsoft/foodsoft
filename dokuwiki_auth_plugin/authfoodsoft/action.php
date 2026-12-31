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

/**
 * DokuWiki Plugin authfoodsoft (Action Component)
 *
 * Gesperrte Seite ohne Anmeldung: statt des Anmeldeformulars von DokuWiki, das authentication.php nicht auswertet,
 * nur ein Knopf zum Anmeldeformular der Foodsoft (do=login).
 */

// must be run within Dokuwiki
if(!defined('DOKU_INC')) die();

class action_plugin_authfoodsoft extends DokuWiki_Action_Plugin {

    public function register(Doku_Event_Handler $controller) {
        $controller->register_hook('ACTION_DENIED_TPLCONTENT', 'BEFORE', $this, 'handleDenied');
    }

    public function handleDenied(Doku_Event $event, $param) {
        global $conf, $ID;

        // Plugin ist installiert, aber die Anmeldung laeuft anders:
        if( strpos( $conf['authtype'], 'authfoodsoft' ) !== 0 )
          return;
        // Angemeldeten fehlt das Recht, dann bleibt es bei der Meldung von DokuWiki:
        if( ! empty( $_SERVER['REMOTE_USER'] ) || ! actionOK( 'login' ) )
          return;

        $event->preventDefault();
        echo '<p>' . hsc( $this->getLang( 'denied_hint' ) ) . '</p>';
        echo html_btn( 'login', $ID, '', array( 'do' => 'login' ), 'get', '', $this->getLang( 'denied_login' ) );
    }
}
