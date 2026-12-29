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

// pfand_vorfuellen.js --- Pfandmengen aus Terra-Rechnungen (PDF) in das Formular des Pfandzettels eintragen
//
// Laeuft vollstaendig im Browser, die Datei wird nicht uebertragen; gespeichert wird erst mit dem Knopf im Formular.
// Verwendet von windows/pfandverpackungen.php. Gelesen wird die Rechnung in js/terra_worker.js.
//
// Prototype 1.7 ersetzt Array.from(), reduce(), filter() u. a. durch eigene Fassungen: Array.from() und reduce() hier nicht
// benutzen, und bei filter() usw. nur die ersten beiden Parameter (Wert, Index).

var PfandVorfuellen = (function() {
  'use strict';

  const gleich = ( a, b ) => Math.abs( a - b ) < 0.00005;
  const euro = x => ( Math.abs( x ) < 0.005 ? 0 : x ).toFixed( 2 ).replace( '.', ',' );
  const deutsch = datum => datum.split( '-' ).reverse().join( '.' );
  const prozent = x => String( x ).replace( '.', ',' ) + ' %';

  // Bisher steht die Artikelnummer nur am Anfang des Namens:
  function nummerAusName( name ) {
    const m = name.match( /^\s*(\d{5,6})\s/ );
    return m ? m[1] : null;
  }

  // Positionen mehrerer Rechnungen zusammenzaehlen und den Verpackungen zuordnen.
  // positionen: [ { nummer, name, wert, mwst, voll, leer } ], verpackungen: [ { id, name, wert, mwst } ]
  // Ergebnis: mengen: { id: { voll, leer } }, offen: [ position mit grund ]
  function zuordnen( positionen, verpackungen ) {
    const summen = {}, mengen = {}, offen = [];
    positionen.forEach( function( p ) {
      const key = [ p.nummer, p.wert, p.mwst ].join( '|' );
      if( ! summen[key] )
        summen[key] = { nummer: p.nummer, name: p.name, wert: p.wert, mwst: p.mwst, voll: 0, leer: 0 };
      summen[key].voll += p.voll;
      summen[key].leer += p.leer;
    } );
    Object.keys( summen ).sort().forEach( function( key ) {
      const p = summen[key];
      const bekannt = verpackungen.filter( v => nummerAusName( v.name ) === p.nummer );
      const passend = bekannt.filter( v => gleich( v.wert, p.wert ) && gleich( v.mwst, p.mwst ) );
      if( passend.length === 1 && Number.isInteger( p.voll ) && Number.isInteger( p.leer ) ) {
        mengen[passend[0].id] = { voll: p.voll, leer: p.leer };
        return;
      }
      if( passend.length > 1 )
        p.grund = 'passt auf mehrere Einträge: ' + passend.map( v => v.name ).join( '; ' );
      else if( passend.length )
        p.grund = 'keine ganze Anzahl';
      else if( bekannt.length )
        p.grund = 'Wert oder MwSt weichen ab, im Pfandzettel: '
                  + bekannt.map( v => euro( v.wert ) + ' € mit ' + prozent( v.mwst ) ).join( '; ' );
      else
        p.grund = 'Nummer steht bei keinem Eintrag am Anfang der Bezeichnung';
      offen.push( p );
    } );
    return { mengen: mengen, offen: offen };
  }

  function knoten( name, klasse, inhalt ) {
    const e = document.createElement( name );
    if( klasse )
      e.className = klasse;
    if( inhalt !== undefined )
      e.textContent = inhalt;
    return e;
  }

  function tabelle( kopf, zeilen ) {
    const t = knoten( 'table', 'list' );
    const r = t.appendChild( knoten( 'tr' ) );
    kopf.forEach( k => { r.appendChild( knoten( 'th', '', k ) ); } );
    zeilen.forEach( function( z ) {
      const tr = t.appendChild( knoten( 'tr', z.klasse ) );
      z.zellen.forEach( c => { tr.appendChild( knoten( 'td', typeof c === 'number' ? 'number' : '', c ) ); } );
    } );
    return t;
  }

  // Web Worker: dort gibt es kein Prototype, das pdf.js stoert
  function lesen( datei, adressen ) {
    return datei.arrayBuffer().then( daten => new Promise( function( fertig, fehler ) {
      const absolut = {};
      Object.keys( adressen ).forEach( k => { absolut[k] = new URL( adressen[k], location.href ).href; } );
      const worker = new Worker( absolut.worker );
      worker.onmessage = function( m ) {
        worker.terminate();
        if( m.data.ergebnis )
          fertig( m.data.ergebnis );
        else
          fehler( new Error( m.data.fehler ) );
      };
      worker.onerror = function( e ) {
        worker.terminate();
        fehler( new Error( e.message || 'Leseprogramm konnte nicht geladen werden' ) );
      };
      worker.postMessage( { daten: daten, adressen: absolut }, [ daten ] );
    } ) );
  }

  // o: { auswahl (Dateifeld), ausgabe (Element), form_id, verpackungen, lieferungen: [ 'JJJJ-MM-TT' ], adressen }
  function starten( o ) {
    const form = document.getElementById( 'form_' + o.form_id );
    let rechnungen = {};   // schon gelesene Rechnungen nach Rechnungsnummer
    let vorgefuellt = {};  // Feldname -> von hier eingetragener Wert
    let kontrolle = null;

    const feld = ( art, id ) => form.elements[ 'anzahl_' + art + '_' + id ];
    const anzahl = f => parseInt( f.value, 10 ) || 0;

    // Formular gegen die Rechnung, je MwSt-Satz; aktualisiert sich bei jeder Aenderung im Formular
    function kontrolleZeigen() {
      if( ! kontrolle )
        return;
      const saetze = {};
      const satz = mwst => saetze[mwst] || ( saetze[mwst] = { rechnung: [ 0, 0 ], formular: [ 0, 0 ] } );
      Object.keys( rechnungen ).forEach( nr => rechnungen[nr].positionen.forEach( function( p ) {
        satz( p.mwst ).rechnung[0] += p.voll * p.wert;
        satz( p.mwst ).rechnung[1] -= p.leer * p.wert;
      } ) );
      o.verpackungen.forEach( function( v ) {
        const voll = anzahl( feld( 'voll', v.id ) ), leer = anzahl( feld( 'leer', v.id ) );
        if( voll || leer ) {
          satz( v.mwst ).formular[0] += voll * v.wert;
          satz( v.mwst ).formular[1] -= leer * v.wert;
        }
      } );
      let stimmt = true;
      const zeilen = [];
      Object.keys( saetze ).sort( ( a, b ) => b - a ).forEach( function( mwst ) {
        const r = saetze[mwst].rechnung, f = saetze[mwst].formular;
        const ok = Math.abs( r[0] - f[0] ) < 0.005 && Math.abs( r[1] - f[1] ) < 0.005;
        stimmt = stimmt && ok;
        zeilen.push( { zellen: [ 'Rechnung ' + prozent( mwst ), euro( r[0] ), euro( r[1] ), euro( r[0] + r[1] ) ] } );
        zeilen.push( { klasse: ok ? 'ok' : 'alert'
                     , zellen: [ 'Formular ' + prozent( mwst ), euro( f[0] ), euro( f[1] ), euro( f[0] + f[1] ) ] } );
      } );
      kontrolle.textContent = '';
      kontrolle.appendChild( knoten( 'div', stimmt ? 'ok' : 'alert'
      , stimmt ? 'Das Formular stimmt mit der Rechnung überein.' : 'Das Formular stimmt noch nicht mit der Rechnung überein.' ) );
      const t = tabelle( [ 'Pfand netto', 'geliefert', 'gutgeschrieben', 'Saldo' ], zeilen );
      kontrolle.appendChild( t );
      t.querySelectorAll( 'td:not(:first-child)' ).forEach( td => { td.className = 'number'; } );
    }

    function eintragen() {
      const nummern = Object.keys( rechnungen );
      let positionen = [];
      nummern.forEach( nr => { positionen = positionen.concat( rechnungen[nr].positionen ); } );
      const z = zuordnen( positionen, o.verpackungen );
      const konflikte = [], zusaetzlich = [];
      let eingetragen = 0;
      o.verpackungen.forEach( function( v ) {
        const felder = [ feld( 'voll', v.id ), feld( 'leer', v.id ) ];
        // was von einer vorher gelesenen Rechnung stammt und nicht geaendert wurde, darf ersetzt werden:
        const vonHier = felder.every( f => vorgefuellt[f.name] === f.value );
        const alt = vonHier ? [ 0, 0 ] : felder.map( f => anzahl( f ) );
        const m = z.mengen[v.id];
        if( ! m ) {
          if( alt[0] || alt[1] )
            zusaetzlich.push( { zellen: [ v.name, alt[0], alt[1] ] } );
          return;
        }
        const neu = [ m.voll, m.leer ];
        if( alt[0] === neu[0] && alt[1] === neu[1] )
          return;
        if( alt[0] || alt[1] ) {
          konflikte.push( { zellen: [ v.name, alt[0], neu[0], alt[1], neu[1] ] } );
          return;
        }
        felder.forEach( function( f, i ) {
          f.value = String( neu[i] );
          vorgefuellt[f.name] = f.value;
          if( neu[i] )
            f.classList.add( 'vorgefuellt' );
        } );
        ++eingetragen;
      } );
      if( eingetragen )
        on_change( o.form_id );

      o.ausgabe.textContent = '';
      nummern.forEach( function( nr ) {
        const datum = rechnungen[nr].datum;
        o.ausgabe.appendChild( knoten( 'div', '', 'Rechnung ' + nr + ( datum ? ', Lieferung ' + deutsch( datum ) : '' ) ) );
      } );
      o.ausgabe.appendChild( knoten( 'div', '', eingetragen
        ? eingetragen + ( eingetragen === 1 ? ' Eintrag' : ' Einträge' ) + ' vorausgefüllt und gelb markiert. Bitte prüfen und dann speichern.'
        : 'Nichts Neues einzutragen.' ) );
      if( z.offen.length ) {
        o.ausgabe.appendChild( knoten( 'h4', '', 'Nicht zugeordnet, bitte von Hand eintragen, falls noch nicht geschehen' ) );
        o.ausgabe.appendChild( tabelle( [ 'Nummer', 'Bezeichnung', 'Wert', 'MwSt', 'geliefert', 'gutgeschrieben', 'Grund' ]
        , z.offen.map( p => ( { zellen: [ p.nummer, p.name, euro( p.wert ), prozent( p.mwst ), p.voll, p.leer, p.grund ] } ) ) ) );
        o.ausgabe.appendChild( knoten( 'div', 'small'
        , 'Fehlt die Verpackung, erst speichern, dann „Neue Verpackung“ anlegen und diese Seite neu laden.' ) );
      }
      if( konflikte.length ) {
        o.ausgabe.appendChild( knoten( 'h4', '', 'Schon andere Mengen eingetragen, nicht geändert' ) );
        o.ausgabe.appendChild( tabelle( [ 'Bezeichnung', 'geliefert', 'laut Rechnung', 'gutgeschrieben', 'laut Rechnung' ], konflikte ) );
      }
      if( zusaetzlich.length ) {
        o.ausgabe.appendChild( knoten( 'h4', '', 'Eingetragen, aber nicht auf der Rechnung gefunden' ) );
        o.ausgabe.appendChild( tabelle( [ 'Bezeichnung', 'geliefert', 'gutgeschrieben' ], zusaetzlich ) );
      }
      kontrolle = o.ausgabe.appendChild( knoten( 'div', 'kontrolle' ) );
      kontrolleZeigen();
    }

    async function dateienLesen( dateien ) {
      const meldungen = [];
      o.auswahl.disabled = true;
      o.ausgabe.textContent = 'Rechnung wird gelesen ...';
      for( let i = 0; i < dateien.length; ++i ) {
        const name = dateien[i].name;
        try {
          const r = await lesen( dateien[i], o.adressen );
          const falsch = r.pruefung.filter( p => ! p.ok );
          if( ! r.zeilen || r.nummer === '?' )
            meldungen.push( name + ': keine Terra-Rechnung erkannt.' );
          else if( falsch.length )
            meldungen.push( name + ': nicht übernommen, denn das gelesene Pfand passt nicht zur Steuertabelle der Rechnung ('
              + falsch.map( p => prozent( p.mwst ) + ': gelesen ' + euro( p.gelesen ) + ' €, laut Rechnung ' + euro( p.laut ) + ' €' ).join( '; ' )
              + '). Bitte von Hand eintragen.' );
          else if( ! r.positionen.length )
            meldungen.push( name + ': kein Pfand auf der Rechnung.' );
          else if( rechnungen[r.nummer] )
            meldungen.push( name + ': Rechnung ' + r.nummer + ' ist schon berücksichtigt.' );
          else if( r.datum && o.lieferungen.indexOf( r.datum ) < 0
                   && ! confirm( 'Rechnung ' + r.nummer + ' gehört zur Lieferung vom ' + deutsch( r.datum ) + ', diese Bestellung aber zum '
                                 + o.lieferungen.map( d => deutsch( d ) ).join( ', ' ) + '. Trotzdem eintragen?' ) )
            meldungen.push( name + ': nicht übernommen, anderes Lieferdatum (' + deutsch( r.datum ) + ').' );
          else
            rechnungen[r.nummer] = r;
        } catch( e ) {
          meldungen.push( name + ': konnte nicht gelesen werden (' + e.message + ').' );
        }
      }
      o.auswahl.disabled = false;
      o.auswahl.value = '';  // damit dieselbe Datei noch einmal gewaehlt werden kann
      if( Object.keys( rechnungen ).length )
        eintragen();
      else
        o.ausgabe.textContent = '';
      meldungen.slice().reverse().forEach( m => { o.ausgabe.insertBefore( knoten( 'div', 'warn', m ), o.ausgabe.firstChild ); } );
    }

    o.auswahl.addEventListener( 'change', function() {
      if( this.files.length )
        dateienLesen( this.files );
    } );
    form.addEventListener( 'input', kontrolleZeigen );
    form.addEventListener( 'reset', function() {
      rechnungen = {};
      vorgefuellt = {};
      kontrolle = null;
      o.ausgabe.textContent = '';
      form.querySelectorAll( '.vorgefuellt' ).forEach( f => { f.classList.remove( 'vorgefuellt' ); } );
    } );
  }

  return { starten: starten, zuordnen: zuordnen };
})();

if( typeof module !== 'undefined' )
  module.exports = PfandVorfuellen;
