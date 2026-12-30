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

// verteilliste.js --- Verteilzettel uebertragen (windows/produktverteilung.php)
//
// Enter speichert das Produkt, merkt es als geprueft und springt zum naechsten. Unter jedem Produkt steht, was von der
// Liefermenge uebrig ist oder fehlt, mit Knoepfen fuer die ueblichen Wege, eine Wiegedifferenz auszugleichen.
// Ist etwas auf dem Zettel unklar, haelt Taste U die Frage fest, und es geht mit dem naechsten Produkt weiter.
// Der Stand je Produkt (offen, geprueft, unklar) liegt auf dem Server. Jede Antwort bringt auch mit, was andere inzwischen
// geprueft haben.

var VERTEILSTAND = { offen: 0, geprueft: 1, unklar: 2 }; // wie in code/zuordnen.php

// Eingabe deuten. Bei Produkten in g oder ml ist eine kleine Zahl mit Komma meist vom Zettel in kg abgeschrieben (1,97 -> 1970).
// erwartet: bisher eingetragene Menge, 0 oder undefined falls unbekannt
// liefert null, wenn die Eingabe keine Zahl ist
function verteilmenge_deuten( text, einheit, erwartet ) {
  text = text.trim().replace( ',', '.' );
  if( ! /^-?(\d+\.?\d*|\.\d+)$/.test( text ) )
    return null;
  var zahl = parseFloat( text );
  var betrag = Math.abs( zahl );
  if( ( einheit !== 'g' && einheit !== 'ml' ) || text.indexOf( '.' ) < 0 || ! betrag )
    return { menge: zahl, umgerechnet: false };
  var e = Math.abs( erwartet || 0 );
  var tausendfach = e ? Math.abs( Math.log( betrag * 1000 / e ) ) < Math.abs( Math.log( betrag / e ) ) : betrag < 100;
  return tausendfach ? { menge: Math.round( zahl * 1000 ), umgerechnet: true } : { menge: zahl, umgerechnet: false };
}

// weit neben der bisher eingetragenen Menge? 0 heisst "nichts bekommen" und ist nicht auffaellig.
function verteilmenge_auffaellig( menge, erwartet ) {
  return erwartet > 0 && menge != 0 && ( menge < erwartet * 0.5 || menge > erwartet * 1.5 );
}

// Zahl zum Anzeigen; bei groesseren Mengen ohne die krummen Stellen, die nur vom Runden in der Datenbank kommen
function verteilzahl( x ) {
  var faktor = Math.abs( x ) < 10 ? 1000 : 10;
  return String( Math.round( x * faktor ) / faktor + 0 );
}

// So viel kann die Summe allein durch Runden abweichen: Aeltere Liefermengen sind auf 1/1000 V-Einheit gerundet gespeichert, die
// Mengen der Gruppen werden gerundet angezeigt (verteilmenge2string() in code/zuordnen.php). Bruchteile von g und ml zaehlen nicht.
function verteilrest_toleranz( verteilmult, anzahl ) {
  if( verteilmult < 10 )
    return verteilmult / 2000 + ( anzahl + 1 ) * 0.0005;
  return Math.max( 0.55, verteilmult / 2000 + anzahl * 0.05 );
}

// Vorschlag fuer die Notiz zu einem unklaren Produkt. zeile: Beschriftung der Zeile, in der die Taste gedrueckt wurde.
// Fragen zu mehreren Gruppen stehen mit Strichpunkt hintereinander.
function verteilnotiz_vorschlag( notiz, zeile ) {
  zeile = zeile.trim().replace( /:$/, '' );
  var teile = notiz.split( '; ' ).filter( function( teil ) { return teil.trim(); } );
  if( ! zeile || teile.filter( function( teil ) { return teil.indexOf( zeile + ':' ) === 0; } ).length )
    return notiz;
  return teile.concat( zeile + ': ' ).join( '; ' );
}

// Text der offenen Fragen fuer das Verteilteam
function verteilfragen_text( bestellung, produkte ) {
  return [ 'Offene Fragen zur Verteilung „' + bestellung + '“:' ].concat( produkte.map( function( p ) {
    return '- ' + p.name + ( p.frage ? ': ' + p.frage : '' );
  } ) ).join( '\n' );
}

// Wie viel vom Rest hat der Basar selbst bestellt? Das ist kein Ueberschuss und wird nicht verteilt oder weggeworfen.
function verteilrest_basar( rest, basar_bestellt, basarkaeufe ) {
  return Math.min( Math.max( 0, basar_bestellt - basarkaeufe ), Math.max( 0, rest ) );
}

// Text zur Summenkontrolle; rest: Liefermenge minus Zuteilungen, Muell und Basarkaeufe; fuer_basar: siehe oben
function verteilrest_text( rest, liefermenge, basarkaeufe, einheit, fuer_basar, toleranz ) {
  var davor = '';
  if( fuer_basar > 0 ) {
    davor = verteilzahl( fuer_basar ) + ' ' + einheit + ' für den Basar (hat bestellt). ';
    rest -= fuer_basar;
  }
  if( Math.abs( rest ) < ( toleranz || 0.0005 ) )
    return davor + 'Summe stimmt.';
  var prozent = liefermenge > 0 ? ' (' + ( Math.abs( rest ) / liefermenge * 100 ).toFixed( 1 ) + ' %)' : '';
  var menge = verteilzahl( Math.abs( rest ) ) + ' ' + einheit + prozent;
  if( rest > 0 )
    return davor + menge + ' übrig, bleibt im Basar.';
  return menge + ' mehr verteilt als geliefert' + ( basarkaeufe > 0
    ? '. Darin ' + verteilzahl( basarkaeufe ) + ' ' + einheit + ' schon im Basar gekauft.' : '.' );
}

// Text, wenn beim Basar eine andere Menge eingetragen ist, als sich rechnerisch ergibt
function verteilbasar_text( ziel, basar, liefermenge, einheit ) {
  var abweichung = Math.abs( ziel - basar );
  return 'Basar ' + verteilzahl( ziel ) + ' statt rechnerisch ' + verteilzahl( basar ) + ' ' + einheit + ': ' + verteilzahl( abweichung ) + ' ' + einheit
    + ( liefermenge > 0 ? ' (' + ( abweichung / liefermenge * 100 ).toFixed( 1 ) + ' %)' : '' )
    + ( ziel > basar ? ' mehr verteilt als geliefert.' : ' fehlen.' );
}

var verteilliste = {
  produkte: [],
  erwartet: {},
  kette: Promise.resolve(),
  laufend: 0,
  gestoert: false,

  start: function( einstellungen ) {
    var self = this;
    this.url = einstellungen.url;
    this.bestell_id = einstellungen.bestell_id;
    this.bestellung = einstellungen.bestellung;
    this.staende = einstellungen.staende;

    // capture: vor den Handlern der Felder, damit diese schon mit der gedeuteten Zahl rechnen
    document.addEventListener( 'change', function( ev ) {
      var p = self.produkt_von( ev.target );
      if( p )
        self.geaendert( p, ev.target );
    }, true );
    document.addEventListener( 'keydown', function( ev ) {
      var p = self.produkt_von( ev.target );
      if( ! p || self.taste( p, ev ) )
        return;
      if( ev.key === 'Enter' ) {
        ev.preventDefault();
        ev.stopPropagation();
        if( ! ev.repeat )
          self.fertig( p );
      } else if( ( ev.key === 'ArrowUp' || ev.key === 'ArrowDown' ) && ev.target.step ) {
        ev.preventDefault();
        self.schritt( ev.target, ev.key === 'ArrowUp' ? 1 : -1 );
      }
    }, true );
    document.addEventListener( 'DOMContentLoaded', function() { self.stand_zeigen(); } );
    window.addEventListener( 'beforeunload', function( ev ) {
      if( self.laufend || self.produkte.some( function( p ) { return self.notiz_offen( p ); } ) )
        ev.preventDefault();
    } );

    // "Speichern" fuer alles erst, wenn kein einzelnes Produkt mehr unterwegs ist: beide brauchen dieselbe iTAN
    var alle_speichern = window.submit_form;
    window.submit_form = function( form_id ) {
      self.kette.then( function() {
        // eine abweichende Basarmenge wird nur mit "unklar" gespeichert, sonst ueber Muell oder Glattziehen ausgeglichen
        var offen = self.produkte.filter( function( p ) { return self.basar_ungespeichert( p ); } )[0];
        if( offen )
          self.basar_nachfragen( offen );
        else if( ! self.gestoert )
          alle_speichern( form_id );
      } );
    };
  },

  // aufgerufen je Produkt am Ende der Seite, in der Reihenfolge der Liste
  produkt: function( p ) {
    var self = this;
    p.schluessel = this.bestell_id + '_' + p.id;
    p.rechner = window[ 'magicCalculator_' + p.schluessel ];
    p.form = document.getElementById( 'form_' + p.form_id );
    p.kopf = document.getElementById( 'produkt_' + p.schluessel );
    p.wartet = 0; // noch nicht beantwortete Speicherungen
    p.server = this.staende[ p.id ] || { stand: VERTEILSTAND.offen, notiz: '' };
    p.stand = p.server;
    p.info = document.createElement( 'div' );
    p.kopf.firstElementChild.appendChild( p.info );
    this.produkte.push( p );

    this.felder( p ).forEach( function( feld ) {
      self.feld_einrichten( feld );
      self.erwartet[ feld.name ] = parseFloat( feld.defaultValue ) || 0;
    } );
    // Tab geht von Feld zu Feld, nicht ueber die Links dazwischen
    [ p.kopf, document.getElementById( 'liefermenge_' + p.schluessel ), document.getElementById( 'neue_gruppen_' + p.schluessel ),
      document.getElementById( 'menge_' + p.schluessel + '_' + p.basar_id ) ].forEach( function( e ) {
      if( ! e )
        return;
      var links = e.closest( 'tr' ).getElementsByTagName( 'a' );
      for( var i = 0; i < links.length; ++i )
        links[i].tabIndex = -1;
    } );

    this.basarfeld_bauen( p );
    this.kontrolle_bauen( p );
    // jede Neuberechnung (Eingabe, Zauberstab, neue Gruppe, Zuruecksetzen) zeigt auch die Kontrolle neu
    var rechnen = p.rechner.handleChangedDistribution;
    p.rechner.handleChangedDistribution = function() {
      rechnen.call( p.rechner );
      self.zeigen( p );
    };
    var uebernehmen = p.rechner.applyResult;
    p.rechner.applyResult = function() {
      uebernehmen.call( p.rechner );
      p.fertig_knopf.focus();
    };
    p.rechner.handleChangedDistribution();
  },

  // Zahlenfelder als Text, sonst verschluckt der Browser das Komma in "2,000"
  feld_einrichten: function( feld ) {
    if( feld.type === 'number' )
      feld.type = 'text';
    feld.inputMode = 'decimal';
  },

  // Eingabefelder des Produkts: alle Zeilen vom Kopf bis zur Summenkontrolle
  felder: function( p ) {
    var ergebnis = [];
    var ende = document.getElementById( 'kontrolle_' + p.schluessel ).parentNode;
    for( var zeile = p.kopf.parentNode; zeile && zeile !== ende; zeile = zeile.nextElementSibling ) {
      var felder = zeile.getElementsByTagName( 'input' );
      for( var i = 0; i < felder.length; ++i ) {
        if( /^(menge|basarmenge)_\d+_\d+_\d+$/.test( felder[i].name ) )
          ergebnis.push( felder[i] );
      }
    }
    return ergebnis;
  },

  produkt_von: function( feld ) {
    var treffer = /^(?:menge|basarmenge)_\d+_(\d+)_\d+$/.exec( feld.name || '' );
    if( ! treffer )
      return null;
    for( var i = 0; i < this.produkte.length; ++i ) {
      if( this.produkte[i].id == treffer[1] )
        return this.produkte[i];
    }
    return null;
  },

  geaendert: function( p, feld ) {
    this.deuten( p, feld );
    // nach Enter meldet der Browser die schon gespeicherte Eingabe noch einmal, wenn das Feld den Fokus verliert
    if( feld.value !== feld.geprueft )
      this.wieder_offen( p );
  },

  deuten: function( p, feld ) {
    if( feld.type === 'number' )
      this.feld_einrichten( feld ); // Zeile einer neuen Gruppe
    var ergebnis = feld.value === feld.defaultValue ? { menge: parseFloat( feld.value ) }
      : verteilmenge_deuten( feld.value, p.einheit, this.erwartet[ feld.name ] );
    feld.classList.toggle( 'verteil_unlesbar', ! ergebnis );
    if( ergebnis ) {
      if( feld.value !== feld.defaultValue ) {
        if( ergebnis.umgerechnet )
          p.hinweis = feld.value.trim() + ' gelesen als ' + ergebnis.menge + ' ' + p.einheit + '.';
        feld.value = String( ergebnis.menge );
      }
      this.faerben( feld );
    }
    return !! ergebnis;
  },

  faerben: function( feld ) {
    var auffaellig = verteilmenge_auffaellig( parseFloat( feld.value ), this.erwartet[ feld.name ] );
    feld.classList.toggle( 'verteil_auffaellig', auffaellig );
    feld.title = auffaellig ? 'weit neben der bisherigen Menge ' + this.erwartet[ feld.name ] : '';
  },

  // Eine Taste je Ausgleich, in jedem Feld und auf den Knoepfen des Produkts: Buchstabe oder Ziffernblock.
  // liefert true, wenn die Taste hier eine Bedeutung hat
  taste: function( p, ev ) {
    if( ev.ctrlKey || ev.altKey || ev.metaKey )
      return false;
    var knopf = { g: p.glatt_knopf, '/': p.glatt_knopf, m: p.muell_knopf, '*': p.muell_knopf, escape: p.verwerfen_knopf,
      u: p.unklar_knopf, '+': p.unklar_knopf }[ ev.key.toLowerCase() ];
    if( ! knopf )
      return false;
    ev.preventDefault();
    if( ev.repeat )
      return true;
    // erst die Eingabe im aktuellen Feld uebernehmen
    if( ev.target === p.basar_feld ) {
      if( knopf !== p.verwerfen_knopf )
        this.basar_eingabe( p );
    } else if( ev.target.name && ev.target.value !== ev.target.defaultValue ) {
      ev.target.dispatchEvent( new Event( 'change', { bubbles: true } ) );
    }
    if( knopf === p.verwerfen_knopf && ev.target === p.basar_feld )
      this.basar_verwerfen( p ); // auch wenn die Eingabe noch nicht uebernommen ist
    else if( knopf === p.unklar_knopf )
      this.unklar_fragen( p, ev.target === p.basar_feld || /^(basar)?menge_/.test( ev.target.name || '' ) ? ev.target.closest( 'tr' ).cells[0].textContent : '' );
    else if( knopf.style.display !== 'none' )
      knopf.click();
    return true;
  },

  schritt: function( feld, richtung ) {
    var alt = parseFloat( feld.value.replace( ',', '.' ) ) || 0;
    feld.value = String( Math.round( ( alt + richtung * ( parseFloat( feld.step ) || 1 ) ) * 1000 ) / 1000 );
    feld.dispatchEvent( new Event( 'change', { bubbles: true } ) );
  },

  // Feld fuer die Basarmenge (vor Basarkaeufen) wie auf dem Zettel. p.basar_ziel: eingetragene Menge, null = rechnerische Menge.
  // Das Feld hat keinen Namen und wird nicht abgeschickt.
  basarfeld_bauen: function( p ) {
    var self = this;
    var anzeige = document.getElementById( 'menge_' + p.schluessel + '_' + p.basar_id );
    var feld = document.createElement( 'input' );
    p.basar_ziel = this.basar_gespeichert( p );
    p.basar_feld = feld;
    feld.type = 'text';
    feld.inputMode = 'decimal';
    feld.size = 8;
    feld.className = 'number';
    feld.title = 'Menge im Basar nach dem Verteilen, vor Basarkäufen';
    anzeige.style.display = 'none'; // braucht der Zauberstab
    anzeige.parentNode.insertBefore( feld, anzeige );
    feld.addEventListener( 'change', function() { self.basar_eingabe( p ); } );
    feld.addEventListener( 'keydown', function( ev ) {
      if( self.taste( p, ev ) || ev.key !== 'Enter' )
        return;
      ev.preventDefault();
      if( ! ev.repeat ) {
        self.basar_eingabe( p );
        self.fertig( p );
      }
    } );
    $( p.form ).observe( 'form:afterReset', function() {
      p.basar_ziel = self.basar_gespeichert( p );
      self.zeigen( p );
    } );
    // das Symbol des Zauberstabs tut dasselbe wie "Glattziehen"
    var oeffnen = p.rechner.initUi;
    p.rechner.initUi = function() {
      if( p.basar_ziel !== null && isNaN( p.basar_ziel ) ) {
        feld.focus(); // unlesbar
        return;
      }
      oeffnen.call( p.rechner, self.basar_ziel( p ) );
      document.getElementById( 'magic_' + p.schluessel + '_apply' ).getElementsByTagName( 'a' )[0].focus();
    };
    var null_knopf = document.createElement( 'button' );
    null_knopf.type = 'button';
    null_knopf.tabIndex = -1;
    null_knopf.textContent = '0 \u2192';
    null_knopf.title = 'nichts im Basar';
    null_knopf.addEventListener( 'click', function() {
      feld.value = '0';
      self.basar_eingabe( p );
      feld.focus();
      feld.select();
    } );
    feld.parentNode.insertBefore( null_knopf, feld );
  },

  // Was soll beim Glattziehen im Basar bleiben? Die eingetragene Menge, sonst was dort schon gekauft wurde und was er selbst
  // bestellt hat.
  basar_ziel: function( p ) {
    if( p.basar_ziel !== null )
      return p.basar_ziel;
    var ziel = Math.round( ( this.basarkaeufe( p ) + p.fuer_basar ) * 1000 ) / 1000;
    return p.rechner.mNotInteger ? ziel : Math.round( ziel );
  },

  basar_eingabe: function( p ) {
    if( p.basar_ziel === null && p.basar_feld.value === verteilzahl( p.basar_rechnerisch ) )
      return; // unveraendert, nur gerundet angezeigt
    var ergebnis = verteilmenge_deuten( p.basar_feld.value, p.einheit, p.basar_rechnerisch );
    p.basar_ziel = ergebnis ? ergebnis.menge : NaN;
    if( ergebnis )
      p.basar_feld.value = String( ergebnis.menge );
    // ein offener Vorschlag des Zauberstabs richtet sich gleich nach der neuen Menge
    if( p.rechner.mUiEnabled && ergebnis ) {
      p.rechner.mBazaarTarget = ergebnis.menge;
      p.rechner.handleChangedDistribution();
    } else {
      this.zeigen( p );
    }
    if( this.basar_offen( p ) )
      this.wieder_offen( p );
  },

  basar_verwerfen: function( p ) {
    p.basar_ziel = null;
    this.zeigen( p );
    p.basar_feld.focus();
    p.basar_feld.select();
  },

  // weicht die eingetragene Basarmenge noch vom rechnerischen Ergebnis ab?
  basar_offen: function( p ) {
    return p.basar_ziel !== null;
  },

  // mit "unklar" gespeicherte Basarmenge, sonst null
  basar_gespeichert: function( p ) {
    return p.stand.stand === VERTEILSTAND.unklar && typeof p.stand.basar === 'number' ? p.stand.basar : null;
  },

  basar_ungespeichert: function( p ) {
    var gespeichert = this.basar_gespeichert( p );
    // der Server rundet zur Anzeige auf eine Nachkommastelle
    return this.basar_offen( p ) && ( gespeichert === null || ! ( Math.abs( p.basar_ziel - gespeichert ) < 0.06 ) );
  },

  // Enter heisst immer nur "geprueft" und bucht nichts; ausgeglichen wird mit einer eigenen Taste, siehe taste()
  basar_nachfragen: function( p ) {
    p.kopf.scrollIntoView( { block: 'start' } );
    p.basar_feld.focus();
    p.basar_feld.select();
    p.meldung.className = 'warn';
    p.meldung.textContent = 'Noch nicht gespeichert: Bitte erst die Abweichung beim Basar ausgleichen (G, M oder Esc) oder als unklar merken (U).';
  },

  kontrolle_bauen: function( p ) {
    var self = this;
    var zelle = document.getElementById( 'kontrolle_' + p.schluessel );
    var knopf = function( text, title, aktion ) {
      var k = document.createElement( 'button' );
      k.type = 'button';
      k.textContent = text;
      k.title = title;
      k.addEventListener( 'click', aktion );
      zelle.appendChild( k );
      return k;
    };
    p.text = document.createElement( 'span' );
    zelle.appendChild( p.text );
    p.glatt_knopf = knopf( 'Glattziehen (G)', 'alle Gruppen anteilig anpassen, bis die Summe stimmt. Taste G oder /', function() {
      self.glattziehen( p );
    } );
    p.muell_knopf = knopf( '', '', function() { self.auf_muell( p ); } );
    p.verwerfen_knopf = knopf( 'Basarmenge verwerfen (Esc)', 'wieder die rechnerische Menge einsetzen', function() {
      self.basar_verwerfen( p );
    } );
    p.fertig_knopf = knopf( 'Geprüft (Enter)', 'Produkt speichern und weiter zum nächsten', function() { self.fertig( p ); } );
    p.unklar_knopf = knopf( 'Unklar (U)', 'Frage notieren und weiter zum nächsten Produkt. Taste U oder +', function() {
      self.unklar_fragen( p, '' );
    } );
    zelle.addEventListener( 'keydown', function( ev ) { self.taste( p, ev ); } );
    this.notiz_bauen( p, zelle );
    p.meldung = document.createElement( 'div' );
    zelle.appendChild( p.meldung );
  },

  notiz_bauen: function( p, zelle ) {
    var self = this;
    var bereich = document.createElement( 'div' );
    var feld = document.createElement( 'input' );
    var knopf = function( text, aktion ) {
      var k = document.createElement( 'button' );
      k.type = 'button';
      k.textContent = text;
      k.addEventListener( 'click', aktion );
      bereich.appendChild( k );
    };
    p.notiz_bereich = bereich;
    p.notiz_feld = feld; // ohne Namen, wird nicht mit dem Formular abgeschickt
    bereich.className = 'verteil_notiz';
    bereich.style.display = 'none';
    bereich.appendChild( document.createTextNode( 'Was ist unklar? ' ) );
    feld.type = 'text';
    feld.size = 60;
    feld.maxLength = 500;
    bereich.appendChild( feld );
    var merken = function() {
      self.unklar_merken( p );
    };
    var abbrechen = function() {
      bereich.style.display = 'none';
      self.zeigen( p );
      self.springen( p );
    };
    knopf( 'Merken und weiter (Enter)', merken );
    knopf( 'Abbrechen (Esc)', abbrechen );
    bereich.addEventListener( 'keydown', function( ev ) {
      ev.stopPropagation(); // hier sind G, M und U normale Buchstaben
      if( ev.target !== feld && ev.key !== 'Escape' )
        return;
      if( ev.key === 'Enter' || ev.key === 'Escape' ) {
        ev.preventDefault();
        if( ! ev.repeat )
          ( ev.key === 'Enter' ? merken : abbrechen )();
      }
    } );
    zelle.appendChild( bereich );
  },

  notiz_offen: function( p ) {
    return p.notiz_bereich.style.display !== 'none';
  },

  // Jeder weitere Aufruf ergaenzt die offene Notiz um die naechste Zeile.
  // zeile: Beschriftung der Zeile, um die es wohl geht
  unklar_fragen: function( p, zeile ) {
    if( ! this.notiz_offen( p ) ) {
      p.notiz_feld.value = p.stand.notiz;
      p.notiz_bereich.style.display = '';
    }
    p.notiz_feld.value = verteilnotiz_vorschlag( p.notiz_feld.value, zeile );
    this.zeigen( p );
    p.notiz_feld.focus();
    p.notiz_feld.setSelectionRange( p.notiz_feld.value.length, p.notiz_feld.value.length );
  },

  unklar_merken: function( p ) {
    return this.fertig( p, VERTEILSTAND.unklar, p.notiz_feld.value.trim().replace( /[:;]$/, '' ) );
  },

  // Frage samt abweichender Basarmenge, fuer Anzeige und Liste
  frage: function( p ) {
    var basar = this.basar_offen( p ) && ! isNaN( p.basar_ziel )
      ? verteilbasar_text( p.basar_ziel, p.basar_rechnerisch, p.rechner.mTotal, p.einheit ) : '';
    return [ p.stand.notiz, basar ].filter( function( teil ) { return teil; } ).join( '; ' );
  },

  // Prototype ersetzt Array.reduce()
  summe: function( werte ) {
    var summe = 0;
    werte.forEach( function( x ) { summe += x; } );
    return summe;
  },

  basarkaeufe: function( p ) {
    return Math.round( this.summe( p.rechner.mGroupBazaarValues ) * 1000 ) / 1000;
  },

  zeigen: function( p ) {
    var r = p.rechner;
    var rest = Math.round( r.mBazaarRestValue * 1000 ) / 1000;
    var summe = this.summe( r.mGroupValues );
    var kaeufe = this.basarkaeufe( p );
    var mengen = r.mGroupValues.concat( r.mGroupBazaarValues, [ r.mTrashValue ] ).filter( function( x ) { return x != 0; } );
    var toleranz = verteilrest_toleranz( r.mDistMult, mengen.length );
    p.fuer_basar = isNaN( rest ) ? 0 : verteilrest_basar( rest, p.basar_bestellt, kaeufe );
    p.rest = rest - p.fuer_basar;

    p.basar_rechnerisch = Math.round( r.mBazaarValue * 1000 ) / 1000;
    if( p.basar_ziel !== null && Math.abs( p.basar_ziel - p.basar_rechnerisch ) < toleranz )
      p.basar_ziel = null; // geht auf
    var ziel = p.basar_ziel;
    if( ziel === null )
      p.basar_feld.value = isNaN( p.basar_rechnerisch ) ? '' : verteilzahl( p.basar_rechnerisch );
    else {
      p.rest = Math.round( ( p.basar_rechnerisch - ziel ) * 1000 ) / 1000;
      if( ! isNaN( ziel ) ) // unlesbare Eingabe stehen lassen
        p.basar_feld.value = String( ziel );
    }
    p.basar_feld.classList.toggle( 'verteil_unlesbar', ziel !== null && isNaN( ziel ) );
    p.verwerfen_knopf.style.display = ziel === null ? 'none' : '';
    p.fertig_knopf.disabled = ziel !== null || this.notiz_offen( p );
    if( ziel === null && ! p.problem ) {
      p.meldung.textContent = '';
      p.meldung.className = '';
    }
    p.text.textContent = ( p.hinweis ? p.hinweis + ' ' : '' )
      + ( isNaN( rest ) || isNaN( p.rest ) ? 'Eine Menge ist leer oder keine Zahl.' : ziel !== null ? verteilbasar_text( ziel, p.basar_rechnerisch, r.mTotal, p.einheit )
        : verteilrest_text( rest, r.mTotal, kaeufe, p.einheit, p.fuer_basar, toleranz ) );
    p.text.className = p.rest <= -toleranz ? 'verteil_zuviel' : '';
    var offen = Math.abs( p.rest ) >= toleranz; // bei NaN falsch
    p.glatt_knopf.style.display = offen && summe > 0 ? '' : 'none';
    p.muell_knopf.style.display = offen ? '' : 'none';
    p.muell_knopf.textContent = p.rest > 0 ? 'Rest auf Müll (M)' : 'Als negativer Müll (M)';
    p.muell_knopf.title = p.rest > 0
      ? 'verdorben oder zu wenig da: die ganze FC trägt den Rest. Taste M oder *'
      : 'großzügige Lieferung: Gruppen zahlen ihre Menge, der Überschuss kommt der ganzen FC zugute. Taste M oder *';
    this.felder( p ).forEach( this.faerben, this );
    this.info_zeigen( p );
  },

  // Vorschlag des Zauberstabs; uebernommen wird er erst mit dessen Knopf "OK"
  glattziehen: function( p ) {
    p.rechner.initUi();
  },

  auf_muell: function( p ) {
    var feld = document.getElementById( 'menge_' + p.schluessel + '_' + p.muell_id );
    var r = p.rechner;
    var menge = Math.round( ( parseFloat( feld.value ) + p.rest ) * 1000 ) / 1000;
    if( r.mDistMult >= 10 ) // keine Bruchteile von g und ml
      menge = Math.round( menge );
    feld.value = String( menge );
    feld.dispatchEvent( new Event( 'change', { bubbles: true } ) );
    p.fertig_knopf.focus();
  },

  // nach einer Aenderung ist ein gepruefter Stand hinfaellig; auf dem Server bleibt er, bis die Aenderung gespeichert ist
  wieder_offen: function( p ) {
    if( p.stand.stand === VERTEILSTAND.geprueft )
      this.stand_setzen( p, VERTEILSTAND.offen );
  },

  stand_setzen: function( p, stand, notiz, basar ) {
    p.stand = { stand: stand, notiz: notiz === undefined ? p.stand.notiz : notiz, basar: basar === undefined ? null : basar };
    this.stand_zeigen();
  },

  // Antwort des Servers nach dem Speichern von "gespeichert": bringt auch mit, was andere inzwischen gemacht haben
  staende_uebernehmen: function( staende, gespeichert ) {
    var self = this;
    this.produkte.forEach( function( p ) {
      if( p.wartet )
        return; // hier schon weiter als die Antwort
      var neu = staende[ p.id ] || { stand: VERTEILSTAND.offen, notiz: '' };
      var gleich = JSON.stringify( neu ) === JSON.stringify( p.server );
      p.server = neu;
      if( p === gespeichert )
        p.fremd = false;
      else if( gleich )
        return;
      else
        p.fremd = true;
      var basar_folgt = p !== gespeichert && ! self.basar_ungespeichert( p );
      p.stand = neu;
      if( basar_folgt ) {
        p.basar_ziel = self.basar_gespeichert( p );
        self.zeigen( p );
      }
      if( neu.stand === VERTEILSTAND.geprueft && self.ungespeichert( p ) )
        p.stand = { stand: VERTEILSTAND.offen, notiz: neu.notiz };
    } );
    this.stand_zeigen();
  },

  ungespeichert: function( p ) {
    return this.basar_ungespeichert( p ) || this.felder( p ).filter( function( feld ) { return feld.value !== feld.defaultValue; } ).length > 0;
  },

  offene: function() {
    return this.produkte.filter( function( p ) { return p.stand.stand === VERTEILSTAND.offen; } );
  },

  unklare: function() {
    return this.produkte.filter( function( p ) { return p.stand.stand === VERTEILSTAND.unklar; } );
  },

  info_zeigen: function( p ) {
    var s = p.stand;
    p.kopf.classList.toggle( 'verteil_geprueft', s.stand === VERTEILSTAND.geprueft );
    p.kopf.classList.toggle( 'verteil_unklar', s.stand === VERTEILSTAND.unklar );
    var text = s.stand === VERTEILSTAND.unklar ? 'Unklar' + ( this.frage( p ) ? ': ' + this.frage( p ) : '' )
      : ( s.stand === VERTEILSTAND.geprueft ? 'Geprüft' : '' ) + ( s.notiz ? ( s.stand ? '. ' : '' ) + 'Notiz: ' + s.notiz : '' );
    if( s.wer && s.stand !== VERTEILSTAND.offen )
      text += ' (' + s.wer + ', ' + s.zeit + ')';
    if( p.fremd )
      text += ' Inzwischen von jemand anderem bearbeitet, aktuelle Mengen erst nach dem Neuladen der Seite.';
    p.info.textContent = text;
  },

  link: function( text, klasse, aktion ) {
    var link = document.createElement( 'a' );
    link.href = '#';
    link.className = klasse;
    link.textContent = text;
    link.addEventListener( 'click', function( ev ) { ev.preventDefault(); aktion(); } );
    return link;
  },

  stand_zeigen: function() {
    var self = this;
    var offen = this.offene();
    var unklar = this.unklare();
    this.produkte.forEach( this.info_zeigen, this );
    var stand = document.getElementById( 'verteil_stand' );
    stand.textContent = '';
    if( this.fragen_offen && unklar.length )
      stand.appendChild( this.fragen_bauen( unklar ) );
    stand.appendChild( document.createTextNode( ( this.produkte.length - offen.length - unklar.length ) + ' von ' + this.produkte.length
      + ' Produkten geprüft' + ( unklar.length ? ', ' + unklar.length + ' unklar. ' : '. ' ) ) );
    if( offen.length )
      stand.appendChild( this.link( 'Zum nächsten offenen', 'href', function() { self.springen( offen[0] ); } ) );
    if( unklar.length ) {
      stand.appendChild( document.createTextNode( ' ' ) );
      stand.appendChild( this.link( this.fragen_offen ? 'Offene Fragen ausblenden' : 'Offene Fragen zeigen', 'href', function() {
        self.fragen_offen = ! self.fragen_offen;
        self.stand_zeigen();
      } ) );
    }
    this.produkte.forEach( function( p ) {
      if( ! p.problem )
        return;
      stand.appendChild( self.link( p.name + ': nicht alles gespeichert', 'warn', function() { self.springen( p ); } ) );
    } );
    if( this.gestoert ) {
      var warnung = document.createElement( 'div' );
      warnung.className = 'warn';
      warnung.textContent = this.gestoert;
      stand.appendChild( warnung );
    }
  },

  // Liste der unklaren Produkte, zum Anspringen und zum Kopieren fuer das Verteilteam
  fragen_bauen: function( unklar ) {
    var self = this;
    var liste = document.createElement( 'div' );
    liste.className = 'verteil_fragen';
    unklar.forEach( function( p ) {
      var zeile = document.createElement( 'div' );
      zeile.appendChild( self.link( p.name, 'href', function() { self.springen( p ); } ) );
      zeile.appendChild( document.createTextNode( self.frage( p ) ? ': ' + self.frage( p ) : '' ) );
      liste.appendChild( zeile );
    } );
    var knopf = document.createElement( 'button' );
    knopf.type = 'button';
    knopf.textContent = 'Als Text kopieren';
    knopf.addEventListener( 'click', function() {
      // navigator.clipboard gibt es nur mit https
      var feld = document.createElement( 'textarea' );
      feld.value = verteilfragen_text( self.bestellung, unklar.map( function( p ) {
        return { name: p.name, frage: self.frage( p ) };
      } ) );
      liste.appendChild( feld );
      feld.select();
      var kopiert = document.execCommand( 'copy' );
      if( kopiert )
        liste.removeChild( feld );
      knopf.textContent = kopiert ? 'Kopiert' : 'Bitte mit Strg+C kopieren';
    } );
    liste.appendChild( knopf );
    return liste;
  },

  springen: function( p ) {
    var felder = this.felder( p ).filter( function( feld ) { return /^menge_/.test( feld.name ) && feld.tabIndex >= 0; } );
    p.kopf.scrollIntoView( { block: 'start' } ); // Abstand nach oben: scroll-margin in css/foodsoft.css
    felder[0].focus( { preventScroll: true } );
    felder[0].select();
  },

  // Produkt speichern und weiter zum naechsten offenen; stand: geprueft, wenn nicht angegeben
  // liefert false, wenn vorher noch etwas zu korrigieren ist
  fertig: function( p, stand, notiz ) {
    var self = this;
    if( ! stand && this.notiz_offen( p ) )
      return this.unklar_merken( p ); // Enter in einem Mengenfeld: die offene Frage nicht verlieren
    stand = stand || VERTEILSTAND.geprueft;
    var unlesbar = this.felder( p ).filter( function( feld ) { return ! self.deuten( p, feld ); } );
    p.rechner.handleChangedDistribution();
    if( unlesbar.length ) {
      unlesbar[0].focus();
      unlesbar[0].select();
      return false;
    }
    if( this.basar_offen( p ) && ( stand !== VERTEILSTAND.unklar || isNaN( p.basar_ziel ) ) ) {
      this.basar_nachfragen( p );
      return false;
    }
    if( this.gestoert )
      return false;
    p.notiz_bereich.style.display = 'none';
    p.fertig_knopf.disabled = false;
    p.meldung.textContent = '';
    p.meldung.className = '';
    p.problem = false;
    this.felder( p ).forEach( function( feld ) { feld.geprueft = feld.value; } );
    var basar = p.basar_ziel;
    this.stand_setzen( p, stand, notiz, basar );
    p.wartet++;
    this.laufend++;
    this.kette = this.kette.then( function() { return self.speichern( p, stand, notiz, basar ); } ).then( function() { self.laufend--; } );

    var start = this.produkte.indexOf( p );
    var reihe = this.produkte.slice( start + 1 ).concat( this.produkte.slice( 0, start ) );
    var naechstes = reihe.filter( function( q ) { return q.stand.stand === VERTEILSTAND.offen; } )[0];
    if( naechstes )
      this.springen( naechstes );
    else
      p.fertig_knopf.focus();
    return true;
  },

  speichern: function( p, neuer_stand, notiz, basar ) {
    var self = this;
    p.wartet--;
    if( this.gestoert ) {
      this.stand_setzen( p, VERTEILSTAND.offen );
      return;
    }
    var gesendet = {};
    this.felder( p ).forEach( function( feld ) {
      if( feld.value !== feld.defaultValue )
        gesendet[ feld.name ] = feld.value;
    } );
    var ausgang = p.form.elements[ 'ausgangswerte_' + p.schluessel ];
    var neue = p.form.elements[ 'neue_gruppen_' + p.schluessel ];
    var daten = new URLSearchParams();
    daten.append( 'action', 'produkt_speichern' );
    daten.append( 'nur_produkt_id', p.id );
    daten.append( 'itan', p.form.elements.itan.value );
    daten.append( 'verteilstand', neuer_stand );
    if( notiz !== undefined )
      daten.append( 'verteilstand_notiz', notiz );
    if( basar !== null )
      daten.append( 'verteilstand_basarmenge', basar );
    if( Object.keys( gesendet ).length ) {
      daten.append( ausgang.name, ausgang.value );
      if( neue && neue.value )
        daten.append( neue.name, neue.value );
    }
    Object.keys( gesendet ).forEach( function( name ) { daten.append( name, gesendet[ name ] ); } );

    return fetch( this.url, { method: 'POST', body: daten, credentials: 'same-origin' } ).then( function( antwort ) {
      return antwort.json();
    } ).then( function( json ) {
      if( ! json.next_itan )
        throw new Error( 'keine neue iTAN' );
      p.form.elements.itan.value = json.next_itan;
      if( ! json.success ) {
        self.stand_setzen( p, VERTEILSTAND.offen );
        self.melden( p, [ 'Nicht gespeichert: ' + ( json.comment || json.reason ) ] );
        return;
      }
      self.gespeichert( p, json.werte, gesendet );
      self.staende_uebernehmen( json.staende, p );
      if( json.konflikte.length ) {
        self.melden( p, [ 'Nicht gespeichert, weil jemand anderes die Menge inzwischen geändert hat. Bitte prüfen:' ]
          .concat( json.konflikte ) );
      }
    } ).catch( function() {
      // Ob gespeichert wurde, ist unklar, und die iTAN ist womoeglich verbraucht: nicht noch einmal senden.
      self.gestoert = 'Speichern von „' + p.name + '“ fehlgeschlagen. Bitte die Seite neu laden (falls nötig neu anmelden) und '
        + 'dieses Produkt prüfen. Bis dahin wird nichts mehr gespeichert.';
      self.stand_setzen( p, VERTEILSTAND.offen );
    } );
  },

  // die gespeicherten Werte sind der neue Ausgangspunkt, wie nach einem Neuladen
  gespeichert: function( p, werte, gesendet ) {
    var ausgang = p.form.elements[ 'ausgangswerte_' + p.schluessel ];
    var neue = p.form.elements[ 'neue_gruppen_' + p.schluessel ];
    var stand = JSON.parse( ausgang.value );
    if( neue && neue.value ) {
      var bleibt = neue.value.split( ',' ).filter( function( id ) {
        var menge = 'menge_' + p.schluessel + '_' + id;
        if( ! ( menge in werte ) && ! ( 'basar' + menge in werte ) )
          return true;
        stand[ menge ] = '0';
        stand[ 'basar' + menge ] = '0';
        return false;
      } );
      neue.value = bleibt.join( ',' );
    }
    Object.keys( werte ).forEach( function( name ) {
      var feld = p.form.elements[ name ];
      stand[ name ] = werte[ name ];
      // waehrend des Speicherns schon weitergetippt? dann stehen lassen
      var unberuehrt = feld.value === gesendet[ name ];
      feld.defaultValue = werte[ name ];
      if( unberuehrt )
        feld.value = feld.geprueft = werte[ name ];
    } );
    ausgang.value = JSON.stringify( stand );
    p.rechner.handleChangedDistribution();
    for( var i = 0; i < p.form.elements.length; ++i ) {
      var e = p.form.elements[i];
      if( e.type === 'text' && e.name && e.value !== e.defaultValue )
        return;
    }
    on_reset( p.form_id ); // Hinweis "noch nicht gespeichert" ausblenden
  },

  melden: function( p, zeilen ) {
    p.meldung.className = 'warn';
    p.meldung.textContent = '';
    zeilen.forEach( function( zeile ) {
      var div = document.createElement( 'div' );
      div.textContent = zeile;
      p.meldung.appendChild( div );
    } );
    p.problem = true;
    this.stand_zeigen();
  }
};
