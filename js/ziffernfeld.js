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

// ziffernfeld.js --- Menge eingeben, ohne dass die Systemtastatur die Seite verdeckt: großes 3x4-Ziffernfeld, dazu Plus und Minus
//
// Eigener Baustein, damit ihn mehrere Fenster benutzen können; Aussehen in css/foodsoft.css (div.mengeneingabe).
//
//   var eingabe = new Mengeneingabe( element, { bei_aenderung: function( menge ) {...}, bei_enter: function() {...} } );
//   eingabe.oeffnen( { einheit: 'g', schritt: 500, wert: null, ziffernfeld: true } );
//   eingabe.menge(); // Zahl oder null, solange nichts eingegeben ist
//
// oeffnen():
//   einheit      Einheit der Menge; g und ml zusätzlich in kg und l anzeigen
//   schritt      Schrittweite von Plus und Minus
//   wert         Anfangswert, null = leer
//   min          kleinster mit Minus erreichbarer Wert
//   ziffernfeld  true: Wiegeware, Ziffernfeld sofort offen, kein Plus/Minus; false: erst Plus und Minus, Ziffernfeld beim Tippen auf "123" oder die Menge
//
// Gramm und Milliliter tippt man als ganze Zahl; alles andere darf Nachkommastellen haben (halber Salat), dann ersetzt der Punkt die
// Taste "Löschen". Die erste Taste nach dem Öffnen ersetzt einen vorgegebenen Wert.

function menge_text( menge ) {
  // höchstens drei Nachkommastellen, mit Dezimalpunkt; "+ 0" macht aus -0 eine 0
  return String( Math.round( menge * 1000 ) / 1000 + 0 );
}

// wandelt eine Eingabe von der echten Tastatur in das um, was auch das Ziffernfeld erzeugen könnte
function menge_saeubern( text, komma ) {
  text = String( text ).replace( /,/g, '.' ).replace( /[^0-9.]/g, '' );
  var teile = text.split( '.' );
  var ganze = teile[0].replace( /^0+(?=\d)/, '' ).slice( 0, 5 );
  if( ! komma || teile.length < 2 )
    return ganze;
  return ( ganze || '0' ) + '.' + teile.slice( 1 ).join( '' ).slice( 0, 3 );
}

// neuer Text nach einem Tastendruck; taste: Ziffer, '.', 'zurueck' oder 'leeren'
function menge_taste( text, taste, komma ) {
  if( taste === 'leeren' )
    return '';
  if( taste === 'zurueck' )
    return text.slice( 0, -1 );
  if( taste === '.' && text.indexOf( '.' ) >= 0 )
    return text;
  return menge_saeubern( text + taste, komma );
}

function menge_lesen( text ) {
  return /\d/.test( text ) ? parseFloat( text ) : null;
}

function menge_umrechnen( menge, einheit ) {
  var gross = { g: 'kg', ml: 'l' }[einheit];
  if( ! gross || menge === null )
    return '';
  return menge_text( menge ) + ' ' + einheit + ' = ' + ( menge / 1000 ).toFixed( 3 ) + ' ' + gross;
}

function Mengeneingabe( element, optionen ) {
  var self = this;
  this.optionen = optionen || {};
  this.element = element;
  element.classList.add( 'mengeneingabe' );
  element.innerHTML =
      '<div class="mengenzeile">'
    +   '<label><input type="text" inputmode="none" autocomplete="off" aria-label="Menge" size="6"> <span class="menge_einheit"></span></label>'
    + '</div>'
    + '<div class="menge_umrechnung"></div>'
    + '<div class="ziffernfeld">'
    +   '<button type="button" class="menge_plus" aria-label="mehr">+</button>'
    +   '<button type="button" class="menge_ziffern" aria-label="Ziffernfeld öffnen">123</button>'
    +   '<button type="button" class="menge_minus" aria-label="weniger">\u2212</button>'
    + '</div>';
  this.feld = element.querySelector( 'input' );
  this.minus = element.querySelector( '.menge_minus' );
  this.plus = element.querySelector( '.menge_plus' );
  this.einheit = element.querySelector( '.menge_einheit' );
  this.umrechnung = element.querySelector( '.menge_umrechnung' );
  this.tasten = element.querySelector( '.ziffernfeld' );
  this.ziffern = element.querySelector( '.menge_ziffern' );

  [ '1', '2', '3', '4', '5', '6', '7', '8', '9', 'links', '0', 'zurueck' ].forEach( function( taste ) {
    var knopf = document.createElement( 'button' );
    knopf.type = 'button';
    knopf.dataset.taste = taste;
    knopf.textContent = taste;
    if( taste === 'zurueck' ) {
      knopf.textContent = '\u232b';
      knopf.setAttribute( 'aria-label', 'letzte Ziffer löschen' );
    }
    self.tasten.appendChild( knopf );
  } );
  this.links = this.tasten.querySelector( '[data-taste="links"]' );

  this.tasten.addEventListener( 'click', function( event ) {
    var knopf = event.target.closest( '[data-taste]' );
    // Wer doppelt auf "123" tippt, soll nicht gleich eine 5 eingeben
    if( knopf && Date.now() - self.geoeffnet > 300 )
      self.druecken( knopf.dataset.taste );
  } );
  this.minus.addEventListener( 'click', function() { self.schritt( -1 ); } );
  this.plus.addEventListener( 'click', function() { self.schritt( 1 ); } );
  function oeffnen() {
    if( self.tasten.classList.contains( 'schritte' ) ) {
      self.geoeffnet = Date.now();
      self.ziffernfeld_zeigen( true );
    }
  }
  this.geoeffnet = 0;
  this.ziffern.addEventListener( 'click', oeffnen );
  this.feld.addEventListener( 'click', oeffnen );
  this.feld.addEventListener( 'input', function() {
    var sauber = menge_saeubern( self.feld.value, self.komma );
    if( sauber !== self.feld.value )
      self.feld.value = sauber;
    self.neu = false;
    self.geaendert();
  } );
  this.feld.addEventListener( 'keydown', function( event ) {
    if( event.key !== 'Enter' )
      return;
    event.preventDefault();
    if( self.optionen.bei_enter )
      self.optionen.bei_enter();
  } );
}

Mengeneingabe.prototype = {
  oeffnen: function( p ) {
    this.schrittweite = p.schritt || 1;
    this.min = p.min || 0;
    this.komma = p.einheit !== 'g' && p.einheit !== 'ml';
    this.einheit.textContent = p.einheit;
    this.name = p.einheit;
    this.links.dataset.taste = this.komma ? '.' : 'leeren';
    this.links.textContent = this.komma ? '.' : 'Löschen';
    this.links.classList.toggle( 'wort', ! this.komma );
    this.ziffernfeld_zeigen( !! p.ziffernfeld );
    this.setzen( p.wert === undefined ? null : p.wert );
  },

  menge: function() {
    return menge_lesen( this.feld.value );
  },

  setzen: function( menge ) {
    this.feld.value = menge === null ? '' : menge_text( menge );
    this.neu = true; // die nächste Ziffer beginnt eine neue Zahl
    this.geaendert();
  },

  // Am Rechner gleich lostippen können. Am Smartphone nicht nötig, dort stören nur Cursor und Auswahlmenü.
  fokus: function() {
    if( ! window.matchMedia( '(hover: hover)' ).matches )
      return;
    this.feld.focus( { preventScroll: true } );
    this.feld.select();
  },

  // Plus, "123" und Minus liegen im selben Raster auf den Plätzen von 2, 5 und 8, damit darunter nichts springt
  ziffernfeld_zeigen: function( zeigen ) {
    this.tasten.classList.toggle( 'schritte', ! zeigen );
  },

  druecken: function( taste ) {
    this.feld.value = menge_taste( this.neu && taste !== 'zurueck' ? '' : this.feld.value, taste, this.komma );
    this.neu = false;
    this.geaendert();
  },

  schritt: function( richtung ) {
    this.setzen( Math.max( this.min, ( this.menge() || 0 ) + richtung * this.schrittweite ) );
  },

  geaendert: function() {
    var menge = this.menge();
    this.minus.disabled = menge === null || menge <= this.min;
    this.umrechnung.textContent = menge_umrechnen( menge, this.name );
    if( this.optionen.bei_aenderung )
      this.optionen.bei_aenderung( menge );
  }
};
