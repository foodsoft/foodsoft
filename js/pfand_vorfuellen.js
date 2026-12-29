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
// Beim Speichern merkt sich der Browser-Tab die gelesenen Pfandposten (nicht das PDF) bis zum naechsten Laden der Seite und
// zeigt dann einmal, ob die gespeicherten Mengen zur Rechnung passen.
//
// Prototype 1.7 ersetzt Array.from(), reduce(), filter() u. a. durch eigene Fassungen: Array.from() und reduce() hier nicht
// benutzen, und bei filter() usw. nur die ersten beiden Parameter (Wert, Index).

var PfandVorfuellen = (function() {
  'use strict';

  const gleich = ( a, b ) => Math.abs( a - b ) < 0.00005;
  const euro = x => ( Math.abs( x ) < 0.005 ? 0 : x ).toFixed( 2 );
  const deutsch = datum => datum.split( '-' ).reverse().join( '.' );
  const prozent = x => String( x ) + ' %';

  const bezeichnung = v => ( v.nummer ? v.nummer + ' ' : '' ) + v.name;

  // Bezeichnung laut Rechnung. Terra kuerzt lange Namen; fehlt dadurch "voll" oder "leer", aus dem alten uebernehmen:
  function rechnungsname( p, alt ) {
    const wort = /(^|\s)(voll|leer)(?=\s|$)/i;
    const m = ( alt || '' ).match( wort );
    return p.name + ( m && ! wort.test( p.name ) ? ' ' + m[2] : '' );
  }

  // Positionen mehrerer Rechnungen zusammenzaehlen und den Verpackungen zuordnen.
  // positionen: [ { nummer, name, wert, mwst, voll, leer } ], verpackungen: [ { id, nummer (oder ''), name, wert, mwst, aktiv } ]
  // wahl: { key: 'neu' oder id } fuer Positionen, die sich nicht von selbst zuordnen lassen
  // vorhanden: { id: { voll, leer } } schon eingetragene Mengen; erklaeren sie eine offene Position genau, gilt sie als zugeordnet
  // Ergebnis: mengen: { id: { voll, leer } }, namen: { id: { nummer, name } } laut Rechnung
  //           erledigt: [ position mit ziel ], durch vorhandene Mengen erklaert
  //           offen: [ position mit key, grund, moeglich (Verpackungen mit gleichem Wert), wahl ]
  function zuordnen( positionen, verpackungen, wahl, vorhanden ) {
    const summen = {}, mengen = {}, namen = {}, offen = [], erledigt = [], unklar = [];
    wahl = wahl || {};
    vorhanden = vorhanden || {};
    // Deaktivierte nur, wenn dort schon Mengen stehen oder es zur selben Nummer keinen aktiven Eintrag gibt (statt neu anzulegen):
    verpackungen = verpackungen.filter( function( v ) {
      const m = vorhanden[v.id];
      return v.aktiv !== false || ( m && ( m.voll || m.leer ) )
             || ( v.nummer && ! verpackungen.some( w => w.aktiv !== false && w.nummer === v.nummer
                                                           && gleich( w.wert, v.wert ) && gleich( w.mwst, v.mwst ) ) );
    } );
    positionen.forEach( function( p ) {
      const key = [ p.nummer, p.wert, p.mwst ].join( '|' );
      if( ! summen[key] )
        summen[key] = { key: key, nummer: p.nummer, name: p.name, wert: p.wert, mwst: p.mwst, voll: 0, leer: 0 };
      summen[key].voll += p.voll;
      summen[key].leer += p.leer;
    } );
    function buchen( p, v ) {
      const m = mengen[v.id] || ( mengen[v.id] = { voll: 0, leer: 0 } );
      m.voll += p.voll;
      m.leer += p.leer;
      if( ! v.nummer || v.nummer === p.nummer )
        namen[v.id] = { nummer: p.nummer, name: rechnungsname( p, v.name ) };
    }
    // Steht bei v genau das, was dort schon zugeordnet ist, plus diese Position?
    function schonGebucht( p, v ) {
      const alt = vorhanden[v.id], m = mengen[v.id] || { voll: 0, leer: 0 };
      return alt && alt.voll === m.voll + p.voll && alt.leer === m.leer + p.leer;
    }
    // erst alles Eindeutige, denn davon haengt ab, was von den vorhandenen Mengen uebrig bleibt
    Object.keys( summen ).sort().forEach( function( key ) {
      const p = summen[key];
      const bekannt = verpackungen.filter( v => v.nummer === p.nummer );
      const wertgleich = verpackungen.filter( v => gleich( v.wert, p.wert ) && gleich( v.mwst, p.mwst ) );
      const passend = wertgleich.filter( v => v.nummer === p.nummer );
      const ganz = Number.isInteger( p.voll ) && Number.isInteger( p.leer );
      if( passend.length === 1 && ganz ) {
        buchen( p, passend[0] );
        return;
      }
      unklar.push( { p: p, bekannt: bekannt, wertgleich: wertgleich, passend: passend, ganz: ganz } );
    } );
    unklar.forEach( function( u ) {
      const p = u.p, key = p.key, bekannt = u.bekannt, wertgleich = u.wertgleich, passend = u.passend, ganz = u.ganz;
      // zur Auswahl: gleiche Nummer, dann ohne Nummer, dann andere
      const ohneNummer = wertgleich.filter( v => ! v.nummer && ! /^\s*DUBLETTE/i.test( v.name ) );
      const andere = wertgleich.filter( v => v.nummer && v.nummer !== p.nummer );
      p.moeglich = ganz ? passend.concat( ohneNummer, andere ) : [];
      p.neuMoeglich = ganz && ! passend.length;
      if( ! ( key in wahl ) ) {
        const gleicheNummer = passend.filter( v => schonGebucht( p, v ) );
        const gebucht = gleicheNummer.length ? gleicheNummer : p.moeglich.filter( v => schonGebucht( p, v ) );
        if( gebucht.length === 1 ) {
          p.ziel = gebucht[0];
          buchen( p, p.ziel );
          erledigt.push( p );
          return;
        }
      }
      if( ! ganz )
        p.grund = 'keine ganze Anzahl';
      else if( passend.length )
        p.grund = 'Nummer ist mehrfach vorhanden';
      else if( bekannt.length )
        p.grund = 'Wert oder MwSt weichen ab, im Pfandzettel: '
                  + bekannt.map( v => euro( v.wert ) + ' € mit ' + prozent( v.mwst ) ).join( '; ' );
      else
        p.grund = 'Nummer unbekannt' + ( ohneNummer.length ? ', vielleicht ein Eintrag ohne Nummer' : '' );
      // Vorschlag "neu" nur, wenn nichts Vorhandenes gemeint sein kann:
      p.wahl = key in wahl ? wahl[key] : ( p.neuMoeglich && ! bekannt.length && ! ohneNummer.length ? 'neu' : '' );
      const ziel = p.moeglich.filter( v => String( v.id ) === String( p.wahl ) );
      if( ziel.length )
        buchen( p, ziel[0] );
      offen.push( p );
    } );
    return { mengen: mengen, namen: namen, offen: offen, erledigt: erledigt };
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
      z.zellen.forEach( function( c ) {
        const inhalt = c instanceof Node;
        const td = tr.appendChild( knoten( 'td', typeof c === 'number' ? 'number' : '', inhalt ? undefined : c ) );
        if( inhalt )
          td.appendChild( c );
      } );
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

  // o: { auswahl (Dateifeld), ausgabe (Element), form_id, abrechnung_id, verpackungen, lieferungen: [ 'JJJJ-MM-TT' ], adressen }
  function starten( o ) {
    const form = document.getElementById( 'form_' + o.form_id );
    let rechnungen = {};   // schon gelesene Rechnungen nach Rechnungsnummer
    let vorgefuellt = {};  // Feldname -> von hier eingetragener Wert
    let wahl = {};         // Auswahl bei nicht zugeordneten Positionen
    let neueNamen = {};    // von Hand geaenderte Bezeichnungen neuer Verpackungen
    let namenUebernehmen = true;
    let neue = [];         // anzulegende Verpackungen
    let bereinigt = {};      // auf 0 gesetzte Eintraege: id -> [ geliefert, gutgeschrieben ] vorher
    let uebernommen = {};    // durch die Rechnung ersetzte Mengen: id -> [ geliefert, gutgeschrieben ] vorher
    let nurPruefen = false;  // nach dem Speichern: vergleichen, aber nichts eintragen
    let kontrolle = null;

    const merkname = 'pfand_rechnungen_' + o.abrechnung_id;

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
      neue.forEach( function( p ) {
        satz( p.mwst ).formular[0] += p.voll * p.wert;
        satz( p.mwst ).formular[1] -= p.leer * p.wert;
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

    // Feld ausserhalb des Formulars, das trotzdem mit ihm abgeschickt wird
    function eingabe( typ, name, wert ) {
      const f = document.createElement( 'input' );
      f.type = typ;
      f.name = name;
      f.value = wert;
      f.setAttribute( 'form', form.id );
      return f;
    }

    function auswahlfeld( p ) {
      const s = document.createElement( 'select' );
      const option = ( wert, text ) => s.appendChild( new Option( text, wert, false, String( p.wahl ) === String( wert ) ) );
      option( '', '-- bitte wählen oder von Hand eintragen --' );
      if( p.neuMoeglich )
        option( 'neu', 'neu anlegen' );
      p.moeglich.forEach( v => { option( v.id, bezeichnung( v ) ); } );
      s.addEventListener( 'change', function() {
        wahl[p.key] = s.value;
        nurPruefen = false;
        on_change( o.form_id );
        eintragen();
      } );
      return s;
    }

    // bei neuen Verpackungen: Bezeichnung zum Aendern, dazu alle Angaben fuer den Server
    function neueVerpackung( p ) {
      const span = knoten( 'span', '', p.nummer + ' ' );
      const name = span.appendChild( eingabe( 'text', 'neu_name[]', p.key in neueNamen ? neueNamen[p.key] : rechnungsname( p ) ) );
      name.size = 45;
      name.addEventListener( 'input', function() { neueNamen[p.key] = name.value; } );
      [ 'nummer', 'wert', 'mwst', 'voll', 'leer' ].forEach( function( k ) {
        span.appendChild( eingabe( 'hidden', 'neu_' + k + '[]', p[k] ) );
      } );
      return span;
    }

    function knopf( text, aktion ) {
      const k = knoten( 'button', 'button', text );
      k.type = 'button';
      k.addEventListener( 'click', function() {
        aktion();
        on_change( o.form_id );
        eintragen();
      } );
      return k;
    }

    // Eintrag, der nicht auf der Rechnung steht, auf 0 setzen; geloescht wird er erst beim Speichern
    function bereinigen( id ) {
      const felder = [ feld( 'voll', id ), feld( 'leer', id ) ];
      bereinigt[id] = felder.map( f => anzahl( f ) );
      felder.forEach( function( f ) {
        if( anzahl( f ) )
          f.classList.add( 'vorgefuellt' );
        f.value = '0';
      } );
    }

    function bereinigenZuruecknehmen( id ) {
      [ feld( 'voll', id ), feld( 'leer', id ) ].forEach( function( f, i ) {
        f.value = String( bereinigt[id][i] );
        f.classList.remove( 'vorgefuellt' );
      } );
      delete bereinigt[id];
    }

    // abweichende Mengen durch die der Rechnung ersetzen
    function uebernehmen( id, neu ) {
      const felder = [ feld( 'voll', id ), feld( 'leer', id ) ];
      uebernommen[id] = felder.map( f => anzahl( f ) );
      felder.forEach( function( f, i ) {
        f.value = String( neu[i] );
        vorgefuellt[f.name] = f.value;
        f.classList.toggle( 'vorgefuellt', neu[i] !== uebernommen[id][i] );
      } );
    }

    function uebernehmenZuruecknehmen( id ) {
      [ feld( 'voll', id ), feld( 'leer', id ) ].forEach( function( f, i ) {
        f.value = String( uebernommen[id][i] );
        delete vorgefuellt[f.name];
        f.classList.remove( 'vorgefuellt' );
      } );
      delete uebernommen[id];
    }

    function namenZeigen( namen ) {
      const anders = o.verpackungen.filter( v => namen[v.id] && ( namen[v.id].name !== v.name || namen[v.id].nummer !== v.nummer ) );
      o.verpackungen.forEach( function( v ) {
        document.getElementById( 'pfand_name_' + v.id ).textContent = v.name;
        document.getElementById( 'pfand_nummer_' + v.id ).textContent = v.nummer;
      } );
      if( ! anders.length )
        return 0;
      const label = o.ausgabe.appendChild( knoten( 'div' ) ).appendChild( knoten( 'label' ) );
      const haken = label.appendChild( document.createElement( 'input' ) );
      haken.type = 'checkbox';
      haken.checked = namenUebernehmen;
      haken.addEventListener( 'change', function() {
        namenUebernehmen = haken.checked;
        eintragen();
      } );
      label.appendChild( document.createTextNode( ' Bezeichnungen und fehlende Artikelnummern aus der Rechnung übernehmen (' + anders.length + ' weichen ab)' ) );
      if( ! namenUebernehmen )
        return 0;
      anders.forEach( function( v ) {
        const neu = namen[v.id], zelle = document.getElementById( 'pfand_name_' + v.id );
        if( neu.name !== v.name ) {
          zelle.textContent = neu.name;
          zelle.appendChild( knoten( 'div', 'small', 'bisher: ' + v.name ) );
          o.ausgabe.appendChild( eingabe( 'hidden', 'name_' + v.id, neu.name ) );
        }
        if( neu.nummer !== v.nummer ) {
          document.getElementById( 'pfand_nummer_' + v.id ).textContent = neu.nummer;
          o.ausgabe.appendChild( eingabe( 'hidden', 'nummer_' + v.id, neu.nummer ) );
        }
      } );
      return anders.length;
    }

    function eintragen() {
      const nummern = Object.keys( rechnungen );
      let positionen = [];
      nummern.forEach( nr => { positionen = positionen.concat( rechnungen[nr].positionen ); } );
      // was von einer vorher gelesenen Rechnung stammt und nicht geaendert wurde, darf ersetzt werden:
      const vonHier = v => [ 'voll', 'leer' ].every( art => vorgefuellt[ feld( art, v.id ).name ] === feld( art, v.id ).value );
      const vorhanden = {};
      o.verpackungen.forEach( function( v ) {
        vorhanden[v.id] = vonHier( v ) ? { voll: 0, leer: 0 } : { voll: anzahl( feld( 'voll', v.id ) ), leer: anzahl( feld( 'leer', v.id ) ) };
      } );
      const z = zuordnen( positionen, o.verpackungen, wahl, vorhanden );
      if( nurPruefen )
        z.offen.forEach( function( p ) {
          if( p.wahl === 'neu' )
            p.wahl = '';
        } );
      neue = z.offen.filter( p => p.wahl === 'neu' );
      const konflikte = [], zusaetzlich = [];
      let eingetragen = 0;
      o.verpackungen.forEach( function( v ) {
        const felder = [ feld( 'voll', v.id ), feld( 'leer', v.id ) ];
        const alt = [ vorhanden[v.id].voll, vorhanden[v.id].leer ];
        const m = z.mengen[v.id];
        if( ! vonHier( v ) || ! m )
          delete uebernommen[v.id];
        if( ! m ) {
          if( vonHier( v ) )
            felder.forEach( function( f ) {  // Auswahl wurde zurueckgenommen
              f.value = f.defaultValue;
              f.classList.remove( 'vorgefuellt' );
              delete vorgefuellt[f.name];
            } );
          if( alt[0] || alt[1] ) {
            delete bereinigt[v.id];
            zusaetzlich.push( { id: v.id, zellen: [ bezeichnung( v ), alt[0], alt[1], knopf( 'auf 0 setzen', () => bereinigen( v.id ) ) ] } );
          } else if( bereinigt[v.id] ) {
            zusaetzlich.push( { zellen: [ bezeichnung( v ) ].concat( bereinigt[v.id].map( n => n ? n + ' → 0' : 0 )
                                                    , [ knopf( 'rückgängig', () => bereinigenZuruecknehmen( v.id ) ) ] ) } );
          }
          return;
        }
        document.getElementById( 'pfand_name_' + v.id ).parentNode.classList.remove( 'pfand_verborgen' );
        delete bereinigt[v.id];
        const neu = [ m.voll, m.leer ];
        if( uebernommen[v.id] ) {
          const vorher = uebernommen[v.id];
          if( neu.some( ( n, i ) => String( n ) !== felder[i].value ) ) {  // Zuordnung hat sich inzwischen geaendert
            uebernehmen( v.id, neu );
            uebernommen[v.id] = vorher;
          }
          const zeige = i => vorher[i] === neu[i] ? neu[i] : vorher[i] + ' → ' + neu[i];
          konflikte.push( { zellen: [ bezeichnung( v ), zeige( 0 ), neu[0], zeige( 1 ), neu[1]
                                    , knopf( 'rückgängig', () => uebernehmenZuruecknehmen( v.id ) ) ] } );
          return;
        }
        if( alt[0] === neu[0] && alt[1] === neu[1] )
          return;
        if( alt[0] || alt[1] || nurPruefen ) {
          konflikte.push( { id: v.id, neu: neu, zellen: [ bezeichnung( v ), alt[0], neu[0], alt[1], neu[1]
                                                        , knopf( 'Menge der Rechnung übernehmen', () => uebernehmen( v.id, neu ) ) ] } );
          return;
        }
        felder.forEach( function( f, i ) {
          f.value = String( neu[i] );
          vorgefuellt[f.name] = f.value;
          f.classList.toggle( 'vorgefuellt', neu[i] !== 0 );
        } );
        ++eingetragen;
      } );

      o.ausgabe.textContent = '';
      nummern.forEach( function( nr ) {
        const datum = rechnungen[nr].datum;
        o.ausgabe.appendChild( knoten( 'div', '', 'Rechnung ' + nr + ( datum ? ', Lieferung ' + deutsch( datum ) : '' ) ) );
      } );
      o.ausgabe.appendChild( knoten( 'div', '', eingetragen
        ? eingetragen + ( eingetragen === 1 ? ' Eintrag' : ' Einträge' ) + ' vorausgefüllt und gelb markiert. Bitte prüfen und dann speichern.'
        : z.offen.length || konflikte.length ? ( nurPruefen ? 'Vergleich der gespeicherten Mengen mit der Rechnung:' : 'Nichts Neues einzutragen.' )
        : 'Alle Pfandposten der Rechnung sind schon eingetragen.' ) );
      const umbenannt = nurPruefen ? 0 : namenZeigen( z.namen );
      if( eingetragen || umbenannt || neue.length )
        on_change( o.form_id );
      // nur erwaehnen, was anders gebucht ist als auf der Rechnung:
      z.erledigt.filter( p => p.ziel.nummer !== p.nummer ).forEach( function( p ) {
        o.ausgabe.appendChild( knoten( 'div', '', 'Unter anderer Bezeichnung eingetragen: ' + p.nummer + ' ' + p.name + ' zu ' + euro( p.wert )
          + ' € (geliefert ' + p.voll + ', gutgeschrieben ' + p.leer + ') bei „' + bezeichnung( p.ziel ) + '“.' ) );
      } );
      if( z.offen.length ) {
        o.ausgabe.appendChild( knoten( 'h4', '', 'Nicht von selbst zuzuordnen, bitte wählen' ) );
        o.ausgabe.appendChild( tabelle( [ 'Bezeichnung', 'Wert', 'MwSt', 'geliefert', 'gutgeschrieben', 'Grund', 'Zuordnung' ]
        , z.offen.map( p => ( { zellen: [ p.wahl === 'neu' ? neueVerpackung( p ) : p.nummer + ' ' + p.name, euro( p.wert ), prozent( p.mwst )
                                        , p.voll, p.leer, p.grund, auswahlfeld( p ) ] } ) ) ) );
      }
      if( konflikte.length ) {
        o.ausgabe.appendChild( knoten( 'h4', '', nurPruefen ? 'Gespeicherte Mengen weichen von der Rechnung ab'
                                                                   : 'Schon andere Mengen eingetragen' ) );
        o.ausgabe.appendChild( tabelle( [ 'Bezeichnung', 'geliefert', 'laut Rechnung', 'gutgeschrieben', 'laut Rechnung', '' ], konflikte ) );
        const offene = konflikte.filter( k => k.id );
        if( offene.length > 1 )
          o.ausgabe.appendChild( knopf( 'alle ' + offene.length + ' Mengen der Rechnung übernehmen'
                                      , () => offene.forEach( k => { uebernehmen( k.id, k.neu ); } ) ) );
      }
      if( zusaetzlich.length ) {
        o.ausgabe.appendChild( knoten( 'h4', '', 'Eingetragen, aber nicht auf der Rechnung gefunden' ) );
        o.ausgabe.appendChild( tabelle( [ 'Bezeichnung', 'geliefert', 'gutgeschrieben', '' ], zusaetzlich ) );
        const offene = zusaetzlich.filter( z => z.id );
        if( offene.length > 1 )
          o.ausgabe.appendChild( knopf( 'alle ' + offene.length + ' auf 0 setzen', () => offene.forEach( z => { bereinigen( z.id ); } ) ) );
      }
      kontrolle = o.ausgabe.appendChild( knoten( 'div', 'kontrolle' ) );
      kontrolleZeigen();
    }

    async function dateienLesen( dateien ) {
      const meldungen = [];
      nurPruefen = false;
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
      wahl = {};
      neueNamen = {};
      namenUebernehmen = true;
      neue = [];
      bereinigt = {};
      uebernommen = {};
      nurPruefen = false;
      kontrolle = null;
      namenZeigen( {} );
      o.ausgabe.textContent = '';
      form.querySelectorAll( '.vorgefuellt' ).forEach( f => { f.classList.remove( 'vorgefuellt' ); } );
    } );

    // submit_form() loest kein submit-Ereignis aus, sondern ruft nur onsubmit auf:
    const vorher = form.onsubmit;
    form.onsubmit = function( ereignis ) {
      try {
        if( Object.keys( rechnungen ).length )
          sessionStorage.setItem( merkname, JSON.stringify( rechnungen ) );
      } catch( e ) {
        // ohne Speicher im Browser entfaellt nur die Kontrolle nach dem Speichern
      }
      return vorher ? vorher.call( form, ereignis ) : true;
    };
    try {
      const gemerkt = sessionStorage.getItem( merkname );
      sessionStorage.removeItem( merkname );
      if( gemerkt ) {
        rechnungen = JSON.parse( gemerkt );
        nurPruefen = true;
        eintragen();
      }
    } catch( e ) {
      rechnungen = {};
      nurPruefen = false;
      o.ausgabe.textContent = '';
    }
  }

  return { starten: starten, zuordnen: zuordnen };
})();

if( typeof module !== 'undefined' )
  module.exports = PfandVorfuellen;
