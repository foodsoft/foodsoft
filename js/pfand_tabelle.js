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

// pfand_tabelle.js --- Pfandzettel sortieren und Einträge auf eine bestimmte Position verschieben
//
// Sortiert wird nur die Anzeige, eingetippte Mengen bleiben stehen. Die eigene Reihenfolge (Spalte "Pos.") wird erst mit dem
// Formular gespeichert, im Feld "reihenfolge" als Liste der IDs. Verwendet von windows/pfandverpackungen.php.
//
// Nach Artikelnummer sortiert stehen alle Preise mit derselben Nummer zusammen, darunter seine Summenzeile (tr.pfand_artikel); sonst
// ist die Summenzeile ausgeblendet.
//
// Zeilen: tr.pfand_zeile mit data-id, data-pos (leer: ausgeblendet), data-nummer, data-name, data-wert
// Kopf: th mit data-sortierung = pos, nummer, name oder wert

var PfandTabelle = (function() {
  'use strict';

  const vergleiche = ( a, b ) => a.localeCompare( b, 'de', { numeric: true, sensitivity: 'base' } );
  const pos = z => z.dataset.pos === '' ? Infinity : Number( z.dataset.pos );
  const nachPos = ( a, b ) => pos( a ) === pos( b ) ? 0 : pos( a ) - pos( b );
  const ordnung = {
    pos: nachPos
  , nummer: ( a, b ) => ( a.dataset.nummer === '' ) - ( b.dataset.nummer === '' )
                        || vergleiche( a.dataset.nummer, b.dataset.nummer ) || nachPos( a, b )
  , name: ( a, b ) => vergleiche( a.dataset.name, b.dataset.name ) || nachPos( a, b )
  , wert: ( a, b ) => a.dataset.wert - b.dataset.wert || ordnung.nummer( a, b )
  };

  // o: { tabelle, form_id (0: nur Anzeige), feld (verstecktes Feld "reihenfolge" oder null), merkname }
  function starten( o ) {
    const zeilen = [].slice.call( o.tabelle.querySelectorAll( 'tr.pfand_zeile' ) );
    if( ! zeilen.length )
      return;
    const koepfe = [].slice.call( o.tabelle.querySelectorAll( 'th[data-sortierung]' ) );
    const summen = [].slice.call( o.tabelle.querySelectorAll( 'tr.pfand_artikel' ) );
    const danach = ( summen.length ? summen : zeilen ).slice( -1 )[0].nextSibling;  // die Gesamtsummen bleiben unten
    const anfang = zeilen.map( z => z.dataset.pos );
    let sortierung = 'nummer';

    function zeigen() {
      const eltern = zeilen[0].parentNode;
      let n = 0;
      const liste = zeilen.slice().sort( ordnung[sortierung] );
      liste.forEach( function( z ) {
        eltern.insertBefore( z, danach );
        if( ! z.classList.contains( 'pfand_verborgen' ) )
          ++n;
        z.classList.toggle( 'odd', n % 2 === 1 );
        z.classList.toggle( 'even', n % 2 === 0 );
      } );
      summen.forEach( function( s ) {
        const preise = liste.filter( z => z.dataset.nummer === s.dataset.nummer );
        s.style.display = sortierung === 'nummer' ? '' : 'none';
        eltern.insertBefore( s, sortierung === 'nummer' ? preise[ preise.length - 1 ].nextSibling : danach );
      } );
      koepfe.forEach( function( k ) {
        k.querySelector( 'span' ).textContent = k.dataset.sortierung === sortierung ? ' ▲' : '';
      } );
    }

    function sortieren( nach ) {
      sortierung = nach;
      try {
        sessionStorage.setItem( o.merkname, nach );
      } catch( e ) {
        // ohne Speicher im Browser gilt die Sortierung nur bis zum naechsten Laden
      }
      zeigen();
    }

    function posZeigen() {
      zeilen.forEach( function( z ) {
        const f = z.querySelector( 'input.pfand_pos' );
        if( f )
          f.value = z.dataset.pos;
      } );
    }

    function verschieben( zeile, eingabe ) {
      const liste = zeilen.filter( z => z.dataset.pos !== '' ).sort( nachPos );
      const alt = liste.indexOf( zeile );
      let neu = parseInt( eingabe, 10 );
      if( ! isNaN( neu ) ) {
        neu = Math.min( Math.max( neu, 1 ), liste.length ) - 1;
        if( neu !== alt ) {
          liste.splice( alt, 1 );
          liste.splice( neu, 0, zeile );
          liste.forEach( ( z, i ) => { z.dataset.pos = String( i + 1 ); } );
          o.feld.value = liste.map( z => z.dataset.id ).join( ',' );
          on_change( o.form_id );
          sortieren( 'pos' );
          zeile.scrollIntoView( { block: 'center' } );  // oben steht der Speichern-Kasten
        }
      }
      posZeigen();
    }

    koepfe.forEach( function( k ) {
      k.style.cursor = 'pointer';
      k.title = 'danach sortieren';
      k.appendChild( document.createElement( 'span' ) );
      k.addEventListener( 'click', () => sortieren( k.dataset.sortierung ) );
    } );
    if( o.feld ) {
      zeilen.forEach( function( z ) {
        const f = z.querySelector( 'input.pfand_pos' );
        if( ! f )
          return;
        f.addEventListener( 'click', () => f.select() );  // damit die neue Zahl die alte ersetzt
        f.addEventListener( 'change', () => verschieben( z, f.value ) );
        f.addEventListener( 'keydown', function( e ) {
          if( e.key === 'Enter' ) {  // nicht das Formular abschicken
            e.preventDefault();
            verschieben( z, f.value );
          }
        } );
      } );
      o.feld.form.addEventListener( 'reset', function() {
        o.feld.value = '';
        zeilen.forEach( ( z, i ) => { z.dataset.pos = anfang[i]; } );
        setTimeout( posZeigen, 0 );
        zeigen();
      } );
    }

    try {
      const gemerkt = sessionStorage.getItem( o.merkname );
      if( gemerkt && ordnung[gemerkt] )
        sortierung = gemerkt;
    } catch( e ) {
      // siehe oben
    }
    zeigen();
  }

  return { starten: starten };
})();
