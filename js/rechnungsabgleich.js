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

// rechnungsabgleich.js --- Rechnung des Lieferanten mit den Liefermengen und Preisen der Foodsoft vergleichen, auf Knopfdruck Werte uebernehmen
//
// Laeuft vollstaendig im Browser, die Datei wird nicht uebertragen. Verwendet von windows/rechnungsabgleich.php.
// Liest E-Rechnungen (js/erechnung.js) sowie Terra-Rechnungen und einfache Tabellen als PDF (js/terra_lesen.js). Der Browser-Tab merkt sich
// Positionen und Datei, damit nach Korrekturen in der Foodsoft neu verglichen und die Rechnung daneben gezeigt werden kann.
//
// Prototype 1.7 ersetzt Array.from(), reduce(), filter() u. a. durch eigene Fassungen: Array.from() und reduce() hier nicht
// benutzen, und bei filter() usw. nur die ersten beiden Parameter (Wert, Index).

var Rechnungsabgleich = (function() {
  'use strict';

  // Einheiten auf Rechnungen (Terra und UN/ECE-Codes), die sich in g oder ml umrechnen lassen; alles andere zaehlt als Stueck:
  const MASSE = {
    KG: [ 'g', 1000 ], KGM: [ 'g', 1000 ], G: [ 'g', 1 ], GR: [ 'g', 1 ], GRM: [ 'g', 1 ]
  , L: [ 'ml', 1000 ], LT: [ 'ml', 1000 ], LTR: [ 'ml', 1000 ], ML: [ 'ml', 1 ], MLT: [ 'ml', 1 ]
  };
  const STUECK = [ 'ST', 'STK', 'EA', 'H87', 'C62', 'PCE', 'XPP', 'NAR' ];
  const EINHEIT_ANZEIGE = { KGM: 'kg', KG: 'kg', GRM: 'g', LTR: 'l', LT: 'l', MLT: 'ml' };

  const runde = ( x, stellen ) => { const f = Math.pow( 10, stellen ); return Math.round( x * f + 1e-7 * Math.sign( x ) ) / f; };
  const euro = x => ( Math.abs( x ) < 0.005 ? 0 : runde( x, 2 ) ).toFixed( 2 );
  const mitZeichen = x => ( x > 0.005 ? '+' : '' ) + euro( x );
  const zahl = x => String( runde( x, 3 ) );
  const preisText = x => ( Math.abs( x - runde( x, 2 ) ) < 0.00005 ? x.toFixed( 2 ) : String( runde( x, 4 ) ) );
  const einheitText = e => STUECK.indexOf( e ) >= 0 ? 'ST' : ( EINHEIT_ANZEIGE[e] || e );
  const deutsch = datum => /^\d{4}-/.test( datum || '' ) ? datum.split( '-' ).reverse().join( '.' ) : ( datum || '' );
  const nurName = s => s.toLowerCase().replace( /ß/g, 'ss' ).replace( /[^a-z0-9äöü]/g, '' );
  // 'g', 'ml' oder '' (Stueck, Bund, Kiste, ...)
  const massVon = e => ( MASSE[ e.toUpperCase() ] || [ '' ] )[0];
  const massProdukt = p => p.einheit === 'g' || p.einheit === 'ml' ? p.einheit : '';

  // Fuer Rechnungen ohne Artikelnummern: 3 gleicher Name, 2 alle Woerter des kuerzeren Namens kommen im anderen vor
  // ("Zwiebeln", "Zwiebeln gelb"), 1 nur als Wortende ("Sellerie", "Knollensellerie"), 0 nichts davon
  function aehnlich( a, b ) {
    if( nurName( a ) === nurName( b ) )
      return nurName( a ) ? 3 : 0;
    const woerter = s => s.toLowerCase().replace( /ß/g, 'ss' ).split( /[^a-z0-9äöü]+/ ).filter( w => w !== '' );
    const stamm = w => w.length > 4 ? w.replace( /(en|n|e)$/, '' ) : w;
    let kurz = woerter( a ), lang = woerter( b ), stufe = 2;
    if( kurz.length > lang.length )
      [ kurz, lang ] = [ lang, kurz ];
    if( ! kurz.length )
      return 0;
    const endet = ( x, y ) => y.length >= 5 && x.length > y.length && x.slice( -y.length ) === y;
    const alle = kurz.every( function( k ) {
      if( lang.some( l => stamm( l ) === stamm( k ) ) )
        return true;
      stufe = 1;
      return lang.some( l => endet( l, k ) || endet( k, l ) );
    } );
    return alle ? stufe : 0;
  }

  // So heisst eine Position ohne Artikelnummer in den gemerkten Zuordnungen; kg und Stueck getrennt
  const namensschluessel = p => nurName( p.name ).slice( 0, 150 ) + '|' + ( massVon( p.einheit ) || 'st' );

  // Positionen ohne Artikelnummer ueber den Namen zuordnen.
  // gruppen: Produkte der Bestellung, siehe vergleichen(). namen: { gemerkt: { Namensschluessel: Produkt-ID, 0: keins davon }
  //   , weitere: nicht bestellte Produkte des Lieferanten [ { id, name, einheit, mass, preis } ] }
  // Ergebnis: Namensschluessel -> { schluessel, position, id (Produkt oder 0), key (Gruppe) oder bekannt (aus weitere)
  //   , art: 'gleich', 'gemerkt', 'aehnlich' oder '' }
  function nachNamen( positionen, gruppen, namen ) {
    const gemerkt = namen.gemerkt || {}, weitere = namen.weitere || [];
    const ergebnis = new Map(), belegt = {}, alleGruppen = [];
    gruppen.forEach( g => { alleGruppen.push( g ); } );
    positionen.forEach( function( p ) {
      if( ! p.nummer && ! ergebnis.has( namensschluessel( p ) ) )
        ergebnis.set( namensschluessel( p ), { schluessel: namensschluessel( p ), position: p, id: 0, key: '', bekannt: null, art: '' } );
    } );
    const setzen = function( e, art, g, bekannt ) {
      e.art = art;
      e.key = g ? g.key : '';
      e.bekannt = bekannt || null;
      e.id = g ? g.produkte[0].id : ( bekannt ? bekannt.id : 0 );
      if( g )
        belegt[ g.key ] = true;
    };
    // von den Kandidaten schrittweise die besten behalten, nur ein einzelner zaehlt
    const bester = function( kandidaten, kriterien ) {
      kriterien.forEach( function( wert ) {
        let max = -Infinity;
        kandidaten.forEach( k => { max = Math.max( max, Number( wert( k ) ) ); } );
        kandidaten = kandidaten.filter( k => Number( wert( k ) ) === max );
      } );
      return kandidaten.length === 1 ? kandidaten[0] : null;
    };
    const suchen = function( e, stufen, art ) {
      const p = e.position;
      const passt = q => massProdukt( q ) === massVon( p.einheit );
      const preisGleich = q => passt( q ) && Math.abs( umrechnen( p, q ).preis - q.preis ) < 0.005;
      const g = bester( alleGruppen.filter( g => ! belegt[ g.key ] && stufen.indexOf( aehnlich( p.name, g.produkte[0].name ) ) >= 0
                                                 && ( art === 'gleich' || passt( g.produkte[0] ) ) )
      , [ g => passt( g.produkte[0] ), g => aehnlich( p.name, g.produkte[0].name ), g => g.produkte.some( preisGleich )
        , g => g.produkte.some( q => Math.abs( q.menge ) > 0.0005 ) ] );
      if( g )
        setzen( e, art, g );
    };

    ergebnis.forEach( function( e ) {
      if( ! ( e.schluessel in gemerkt ) )
        return;
      const id = Number( gemerkt[ e.schluessel ] );
      const g = alleGruppen.filter( g => g.produkte.some( p => p.id === id ) )[0], bekannt = weitere.filter( p => p.id === id )[0];
      if( ! id || g || bekannt ) {
        setzen( e, 'gemerkt', g, bekannt );
        if( g )
          e.id = id;
      }
    } );
    // erst die gleichen Namen, damit "Zwiebeln" nicht wegschnappt, was als "Zwiebeln rot" auf der Rechnung steht
    ergebnis.forEach( e => { if( ! e.art ) suchen( e, [ 3 ], 'gleich' ); } );
    ergebnis.forEach( e => { if( ! e.art ) suchen( e, [ 1, 2 ], 'aehnlich' ); } );
    // nicht bestellt, aber beim Lieferanten bekannt: nur bei gleichem Namen, alles andere waere geraten
    ergebnis.forEach( function( e ) {
      if( e.art )
        return;
      const b = weitere.filter( p => aehnlich( e.position.name, p.name ) === 3 && massProdukt( p ) === massVon( e.position.einheit ) )[0];
      if( b )
        setzen( e, 'gleich', null, b );
    } );
    return ergebnis;
  }

  // Menge und Preis einer Rechnungsposition auf die Liefereinheit der Foodsoft umrechnen, z. B. kg auf 500 g
  function umrechnen( position, produkt ) {
    const m = MASSE[ position.einheit.toUpperCase() ] || [ '', 1 ];
    const mass = ( produkt.einheit === 'g' || produkt.einheit === 'ml' ) ? produkt.einheit : '';
    // Gewicht gegen Stueck laesst sich nicht umrechnen: unveraendert vergleichen und kennzeichnen
    // (Liter gegen Stueck ist harmlos, etwa Milch im 1-l-Karton)
    const faktor = m[0] === mass ? m[1] / produkt.mass : 1;
    return { menge: position.menge * faktor, preis: position.preis / faktor
           , fremd: m[0] !== mass && ( m[0] === 'g' || mass === 'g' || mass === 'ml' ) };
  }

  // Text fuer die Auswahl der Zuordnung: Preis in der Einheit der Rechnung, damit er sich direkt vergleichen laesst, dahinter der je
  // Liefereinheit, wenn die anders ist; bei bestellten Produkten auch die Liefermenge.
  // eintraege: dasselbe Produkt, mehrfach nur bei zusammengefassten Bestellungen
  function produktText( eintraege, position ) {
    const q = eintraege[0], mass = massProdukt( q );
    const gross = { g: 'kg', ml: 'l' };
    const einheit = x => mass && x >= 1000 ? zahl( x / 1000 ) + ' ' + gross[ mass ] : zahl( x ) + ' ' + q.einheit;
    const je = ( preis, e ) => preisText( preis ) + ' / ' + e.replace( /^1 /, '' );
    let text = je( q.preis, einheit( q.mass ) );
    if( mass && mass === massVon( position.einheit ) ) {
      const basis = MASSE[ position.einheit.toUpperCase() ][1];
      if( Math.abs( q.mass - basis ) > 0.0005 )
        text = je( q.preis * basis / q.mass, einheit( basis ) ) + ' (' + text + ')';
    }
    text = q.name + ': ' + text;
    if( q.menge === undefined )
      return text;
    let menge = 0;
    eintraege.forEach( p => { menge += p.menge * p.mass; } );
    return text + ', Liefermenge ' + ( mass ? zahl( menge / 1000 ) + ' ' + gross[ mass ] : zahl( menge ) + ' ' + q.einheit );
  }

  // Rechnungspositionen den Produkten zuordnen und vergleichen.
  // positionen: [ { nummer, name, menge, einheit, preis, summe, mwst, bemerkung, lieferschein } ]
  // produkte: je Bestellung und Produkt { id, bestell_id, nummer, bestellnummer, name, menge und verteilt (in Liefereinheiten),
  //   preis (netto je Liefereinheit), mwst, einheit ('g', 'ml', 'ST', ...), mass (z. B. 500 bei 500 g), anzeige ('500 g'), lv_faktor,
  //   v_einheit und v_mass (Verteileinheit, z. B. 'ST' und 1) }
  // namen (freiwillig): gemerkte Zuordnungen und weitere Produkte, siehe nachNamen()
  // Ergebnis: { zeilen, netto: [ foodsoft, rechnung ], brutto: [ foodsoft, rechnung ], anzahl, zugeordnet, namen: Ergebnis von nachNamen() }
  function vergleichen( positionen, produkte, namen ) {
    const gruppen = new Map(), nachBestellnummer = {}, nachName = {};
    produkte.forEach( function( p ) {
      const key = p.nummer ? 'n' + p.nummer : 'p' + p.id;
      if( ! gruppen.has( key ) )
        gruppen.set( key, { key: key, produkte: [], positionen: [] } );
      gruppen.get( key ).produkte.push( p );
      // Bestellnummer: bei Produkten ohne Artikelnummer, und wenn ein Produkt fuer eine Ersatzlieferung "ausgeborgt" wurde
      if( p.bestellnummer && p.bestellnummer !== p.nummer && ( Math.abs( p.menge ) > 0.0005 || ! nachBestellnummer[ p.bestellnummer ] ) )
        nachBestellnummer[ p.bestellnummer ] = key;
      if( ! p.nummer ) {
        if( nurName( p.name ) )
          nachName[ nurName( p.name ) ] = key;
      }
    } );

    const reihenfolge = [];
    const ueberNamen = nachNamen( positionen, gruppen, namen || {} );
    let zugeordnet = 0;
    positionen.forEach( function( p ) {
      const e = p.nummer ? null : ueberNamen.get( namensschluessel( p ) );
      const eigene = gruppen.get( 'n' + p.nummer ), ausgeborgt = p.nummer && nachBestellnummer[ p.nummer ];
      let key = 'n' + p.nummer;
      if( e )
        key = e.key || ( e.bekannt ? 'b' + e.bekannt.id : 'r' + e.schluessel );
      else if( ! eigene || ( ausgeborgt && ! eigene.produkte.some( q => Math.abs( q.menge ) > 0.0005 ) ) )
        key = ausgeborgt || nachName[ nurName( p.name ) ] || key;
      if( ! gruppen.has( key ) )
        gruppen.set( key, { key: key, produkte: [], positionen: [] } );
      const g = gruppen.get( key );
      if( e && e.bekannt )
        g.bekannt = e.bekannt;
      if( g.produkte.length )
        ++zugeordnet;
      if( ! g.positionen.length )
        reihenfolge.push( g );
      g.positionen.push( p );
    } );

    // Ersatzartikel direkt hinter den ausgefallenen stellen
    reihenfolge.slice().forEach( function( g ) {
      g.positionen.forEach( function( p ) {
        const m = p.menge ? null : p.bemerkung.match( /ersatz:?\s*(\d{5,8})/i );
        const ersatz = m && gruppen.get( 'n' + m[1] );
        if( ! ersatz || ersatz === g || ! ersatz.positionen.length )
          return;
        ersatz.ersatzFuer = ( g.produkte[0] || p ).name;
        ersatz.original = g.produkte.filter( q => Math.abs( q.menge ) > 0.0005 )[0] || g.produkte[0];
        reihenfolge.splice( reihenfolge.indexOf( ersatz ), 1 );
        reihenfolge.splice( reihenfolge.indexOf( g ) + 1, 0, ersatz );
      } );
    } );
    gruppen.forEach( function( g ) {
      if( ! g.positionen.length && g.produkte.some( p => Math.abs( p.menge ) > 0.0005 ) )
        reihenfolge.push( g );
    } );

    const netto = [ 0, 0 ], brutto = [ 0, 0 ], jeSatz = {};
    positionen.forEach( function( p ) {
      netto[1] += p.summe;
      jeSatz[ p.mwst ] = ( jeSatz[ p.mwst ] || 0 ) + p.summe;
    } );
    Object.keys( jeSatz ).forEach( satz => { brutto[1] += runde( jeSatz[satz] * ( 1 + satz / 100 ), 2 ); } );
    produkte.forEach( function( p ) {
      netto[0] += p.menge * p.preis;
      brutto[0] += p.menge * p.preis * ( 1 + p.mwst / 100 );
    } );
    return { zeilen: reihenfolge.map( zeile ), netto: netto, brutto: brutto, anzahl: positionen.length, zugeordnet: zugeordnet
           , namen: ueberNamen };
  }

  function zeile( g ) {
    const geliefert = g.produkte.filter( p => Math.abs( p.menge ) > 0.0005 );
    const produkte = geliefert.length ? geliefert : g.produkte.slice( 0, 1 );
    const erstes = produkte[0], position = g.positionen.filter( p => p.menge )[0] || g.positionen[0];
    const z = {
      nummer: erstes && erstes.nummer ? erstes.nummer : ( position ? position.nummer : '' )
    , name: erstes ? erstes.name : ( g.bekannt || position ).name
    , rechnungsname: position ? position.name : ''
    , produkte: produkte
    , einheit: erstes ? erstes.anzeige : einheitText( position.einheit )
    , menge: [ null, null ], preis: [ [], [] ], netto: [ 0, 0 ]
    , abweichend: { menge: false, preis: false, mwst: false }
    , gruende: [], bemerkungen: []
    , aktionen: []      // zum Uebernehmen: { art, bestell_id, produkt_id, wert, alt, text }, nur wenn eindeutig;
                        // mit stueck und frage, wenn sich die Stückzahl je Kiste ändert
    , fehlt: false      // geliefert, aber nicht berechnet: entweder doch nicht gekommen oder vom Lieferanten vergessen
    , aufnehmen: null   // Ware in die Bestellung aufnehmen: Felder fuer lieferung_aufnehmen_parameter() (code/forms.php)
    , preisFalsch: []   // Bestellungen, deren Preis nicht auf der Rechnung steht
    };
    const preisDazu = ( liste, x ) => { if( ! liste.some( y => Math.abs( x - y ) < 0.00005 ) ) liste.push( x ); };

    produkte.forEach( function( p ) {
      const faktor = p.einheit === erstes.einheit ? p.mass / erstes.mass : 1;
      z.menge[0] += p.menge * faktor;
      z.netto[0] += p.menge * p.preis;
      preisDazu( z.preis[0], p.preis / faktor );
    } );
    let fremd = false;
    g.positionen.forEach( function( p ) {
      const u = erstes ? umrechnen( p, erstes ) : p;
      z.menge[1] += u.menge;
      z.netto[1] += p.summe;
      fremd = fremd || !! u.fremd;
      if( p.menge )
        preisDazu( z.preis[1], u.preis );
      if( p.bemerkung )
        z.bemerkungen.push( p.bemerkung );
    } );
    z.differenz = z.netto[1] - z.netto[0];

    const aktion = ( art, p, wert, alt, text ) => z.aktionen.push(
      { art: art, bestell_id: p.bestell_id, produkt_id: p.id, wert: wert, alt: alt, text: text } );
    const berechnet = g.positionen.some( p => p.menge );
    if( berechnet && ! geliefert.length && z.menge[1] > 0 && z.netto[1] > 0 ) {
      const mass = MASSE[ position.einheit.toUpperCase() ];
      let menge = 0;
      g.positionen.forEach( p => { menge += p.menge; } );
      z.aufnehmen = {
        ziel: g.original ? g.original.bestell_id + '_' + g.original.id : ''
      , nummer: position.nummer, name: ( g.bekannt || position ).name, menge: runde( menge, 6 )
      , liefereinheit: mass ? mass[1] + ' ' + mass[0] : '1 ' + einheitText( position.einheit )
      , lieferpreis: runde( g.positionen.length > 1 ? z.netto[1] / menge : position.preis, 4 ), mwst: position.mwst
      };
    }
    if( ! erstes ) {
      if( berechnet )
        z.gruende.push( g.ersatzFuer ? 'nicht in der Bestellung, Ersatz für ' + g.ersatzFuer : 'nicht in der Bestellung' );
      // weder bestellt noch geliefert: nichts zu tun
    } else if( ! position ) {
      z.gruende.push( 'nicht auf der Rechnung' );
      z.fehlt = true;
      geliefert.forEach( function( p ) {
        aktion( 'null', p, 0, p.menge, 'doch nicht gekommen, auf 0 setzen' );
        z.aktionen[ z.aktionen.length - 1 ].frage = p.name + ' steht nicht auf der Rechnung. Lieferanten vergessen auch mal etwas.\n\n'
          + 'Ist es wirklich nicht gekommen? Dann Liefermenge und alle Zuteilungen an Gruppen auf 0 setzen.';
      } );
    } else if( ! berechnet ) {
      if( geliefert.length ) {
        z.gruende.push( 'nicht geliefert' );
        geliefert.forEach( p => { aktion( 'null', p, 0, p.menge, 'auf 0 setzen' ); } );
      }
    } else {
      // Wiegeware: die Foodsoft rundet auf 3 Stellen in Verteileinheiten
      z.abweichend.menge = Math.abs( z.menge[0] - z.menge[1] ) > 0.0025;
      // Preise auf der Rechnung haben meist nur zwei Stellen
      const fehlt = ( a, b ) => a.some( x => ! b.some( y => Math.abs( x - y ) < 0.005 ) );
      z.abweichend.preis = fehlt( z.preis[0], z.preis[1] ) || fehlt( z.preis[1], z.preis[0] );
      // "Salat 12 St" als eine Kiste berechnet, die Foodsoft teilt die Kiste aber in 8 auf:
      const m = position.name.match( /(?:^|\s)(\d+)\s*(?:St|Stk|Stück)\.?(?=\s|$)/i );
      const jeKiste = m && ! fremd && STUECK.indexOf( position.einheit.toUpperCase() ) < 0 && ! MASSE[ position.einheit.toUpperCase() ]
                      ? Number( m[1] ) : 0;
      const stueck = p => p.lv_faktor * p.v_mass;
      const andereStueckzahl = p => jeKiste > 0 && p.v_einheit === 'ST' && p.einheit !== 'ST'
                                    && stueck( p ) > 1.0005 && Math.abs( jeKiste - stueck( p ) ) > 0.0005;
      produkte.forEach( function( p ) {
        const faktor = p.einheit === erstes.einheit ? p.mass / erstes.mass : 1;
        const falsch = fehlt( [ p.preis / faktor ], z.preis[1] );
        if( falsch )
          z.preisFalsch.push( p.bestell_id );
        const wert = falsch ? runde( z.preis[1][0] * faktor, 4 ) : p.preis;
        const moeglich = ! falsch || ( ! fremd && z.preis[1].length === 1 && wert > 0 );
        if( andereStueckzahl( p ) && moeglich ) {
          const je = jeKiste + ' St je ' + p.anzeige;
          aktion( 'preis', p, wert, p.preis, falsch ? 'Preis ' + preisText( wert ) + ' und ' + je + ' übernehmen' : je + ' übernehmen' );
          const a = z.aktionen[ z.aktionen.length - 1 ];
          a.stueck = jeKiste;
          a.frage = p.name + ': ' + je + ' statt ' + zahl( stueck( p ) ) + '?\n\n'
                    + 'Geliefert: ' + zahl( p.menge * jeKiste ) + ' statt ' + zahl( p.menge * stueck( p ) ) + ' St. Netto je St: '
                    + euro( wert / jeKiste ) + ' statt ' + euro( p.preis / stueck( p ) ) + ' €.\n'
                    + 'Die Zuteilungen bleiben, der Rest steht dann im Basar.';
        }
        if( falsch && moeglich )
          aktion( 'preis', p, wert, p.preis, ( andereStueckzahl( p ) ? 'nur ' : '' ) + 'Preis ' + preisText( wert ) + ' übernehmen' );
      } );
      // sind mehrere Bestellungen zusammengefasst, ist sonst unklar, welche Menge falsch ist:
      if( z.abweichend.menge && ! fremd && z.menge[1] > 0 && ( geliefert.length === 1 || g.produkte.length === 1 ) )
        aktion( 'menge', erstes, runde( z.menge[1], 6 ), erstes.menge, 'Menge ' + zahl( z.menge[1] ) + ' übernehmen' );
      if( fremd && ( z.abweichend.menge || z.abweichend.preis ) )
        z.gruende.push( 'andere Einheit: Rechnung in ' + einheitText( position.einheit ) + ', Foodsoft in ' + erstes.anzeige
                        + ( Math.abs( z.differenz ) < 0.015 ? ', gleicher Betrag' : '' ) );
      else {
        if( z.abweichend.menge )
          z.gruende.push( geliefert.length ? 'Menge' : 'in der Foodsoft nicht geliefert' );
        if( z.abweichend.preis )
          z.gruende.push( 'Preis' );
      }
      const satz = g.positionen.filter( p => ! produkte.some( q => Math.abs( p.mwst - q.mwst ) < 0.005 ) );
      if( satz.length ) {
        z.abweichend.mwst = true;
        z.gruende.push( 'MwSt laut Rechnung ' + satz[0].mwst + ' %, Foodsoft ' + erstes.mwst + ' %' );
      }
      const kisten = produkte.filter( andereStueckzahl );
      if( kisten.length )
        z.gruende.push( 'laut Rechnung ' + jeKiste + ' St je ' + erstes.anzeige + ', Foodsoft ' + zahl( stueck( kisten[0] ) ) );
    }
    z.gleich = ! z.gruende.length;
    return z;
  }

  // Nachricht an den Lieferanten zu den ausgewaehlten Zeilen
  function rueckfrage( rechnungen, zeilen ) {
    const menge = ( x, z ) => /^1 /.test( z.einheit ) ? zahl( x ) + z.einheit.slice( 1 ) : zahl( x ) + ( /^\d/.test( z.einheit ) ? ' × ' : ' ' ) + z.einheit;
    return 'Hallo,\n\nbeim Prüfen der Rechnung ' + rechnungen + ' sind uns Abweichungen aufgefallen:\n\n'
      + zeilen.map( function( z ) {
        const teile = [];
        if( z.fehlt )
          teile.push( menge( z.menge[0], z ) + ' erhalten, aber nicht berechnet' );
        else if( ! z.produkte.length )
          teile.push( menge( z.menge[1], z ) + ' berechnet, von uns aber nicht bestellt' );
        else {
          if( Math.abs( z.menge[0] - z.menge[1] ) > 0.0025 )
            teile.push( menge( z.menge[0], z ) + ' erhalten, ' + menge( z.menge[1], z ) + ' berechnet' );
          if( z.abweichend.preis )
            teile.push( 'Preis je ' + z.einheit + ' ' + z.preis[1].map( preisText ).join( ' / ' ) + ' €, erwartet '
                        + z.preis[0].map( preisText ).join( ' / ' ) + ' €' );
          if( z.abweichend.mwst || ! teile.length )
            teile.push( z.gruende.join( '; ' ) );
        }
        return '- ' + ( z.rechnungsname || z.name ) + ': ' + teile.join( '; ' );
      } ).join( '\n' )
      + '\n\nKönnt ihr das bitte prüfen und uns bei Bedarf eine korrigierte Rechnung schicken?\n\nViele Grüße\n';
  }

  const schein = p => ( p.rechnung || '' ) + '|' + p.lieferschein;

  function lieferscheine( positionen ) {
    const liste = [];
    positionen.forEach( p => { if( liste.indexOf( schein( p ) ) < 0 ) liste.push( schein( p ) ); } );
    return liste;
  }

  // Eine Rechnung kann Lieferungen enthalten, die in der Foodsoft getrennt abgerechnet werden. Vorauswahl: die Lieferscheine, mit
  // denen insgesamt am wenigsten abweicht.
  function passendeLieferscheine( positionen, produkte, namen ) {
    const alle = lieferscheine( positionen );
    if( alle.length < 2 || alle.length > 8 )
      return alle;
    let beste = alle, abweichung = Infinity;
    for( let maske = ( 1 << alle.length ) - 1; maske > 0; --maske ) {
      const auswahl = alle.filter( ( s, i ) => maske & ( 1 << i ) );
      let summe = 0;
      vergleichen( positionen.filter( p => auswahl.indexOf( schein( p ) ) >= 0 ), produkte, namen ).zeilen.forEach( function( z ) {
        summe += Math.abs( z.differenz );
      } );
      if( summe < abweichung - 0.005 ) {
        beste = auswahl;
        abweichung = summe;
      }
    }
    return beste;
  }

  // Zu uebrigen Lieferscheinen die passende Lieferung aus anderen Abrechnungen desselben Lieferanten suchen.
  // andere: [ { abrechnung_id, namen, lieferungen ('JJJJ-MM-TT'), abgerechnet, rechnungsnummer, produkte } ]
  // datum: Rechnungsnummer -> Rechnungsdatum ('TT.MM.JJJJ')
  // Ergebnis: [ { andere, scheine, anzahl, abweichungen, betrag } ], jede Lieferung und jeder Lieferschein hoechstens einmal
  function weitereLieferungen( positionen, andere, datum, namen ) {
    const tag = text => Date.parse( text ) / 86400000;
    // Rechnungen kommen hoechstens einen guten Monat nach der Lieferung; das Lieferdatum in der Foodsoft kann etwas spaeter liegen
    const zeitlich = ( nr, a ) => a.lieferungen.every( function( l ) {
      const alter = tag( ( datum[nr] || '' ).split( '.' ).reverse().join( '-' ) ) - tag( l );
      return alter >= -3 && alter <= 45;
    } );
    const treffer = [];
    for( ;; ) {
      let beste = null;
      andere.forEach( function( a ) {
        if( treffer.some( t => t.andere === a ) )
          return;
        const offen = positionen.filter( p => zeitlich( p.rechnung, a ) && ! treffer.some( t => t.scheine.indexOf( schein( p ) ) >= 0 ) );
        if( ! offen.length )
          return;
        const scheine = passendeLieferscheine( offen, a.produkte, namen );
        const v = vergleichen( offen.filter( p => scheine.indexOf( schein( p ) ) >= 0 ), a.produkte, namen );
        let betrag = 0;
        v.zeilen.forEach( z => { betrag += Math.abs( z.differenz ); } );
        const anteil = betrag / Math.max( v.netto[0], v.netto[1], 0.01 );
        // Abgerechnetes wieder zu oeffnen nur vorschlagen, wenn es gut passt
        if( anteil <= ( a.abgerechnet ? 0.2 : 0.5 ) && ( ! beste || anteil < beste.anteil ) )
          beste = { andere: a, scheine: scheine, anteil: anteil, betrag: betrag, anzahl: v.zeilen.length
                  , abweichungen: v.zeilen.filter( z => ! z.gleich ).length };
      } );
      if( ! beste )
        return treffer;
      treffer.push( beste );
    }
  }

  // Steht die Rechnungsnummer schon bei allen Bestellungen, vielleicht mit Zusatz wie "vom 20.12.26"?
  // nummern: gelesene Rechnungen, eingetragen: Feld Rechnungsnummer je Bestellung
  function nummerFehlt( nummern, eingetragen ) {
    return eingetragen.some( e => nummern.some( nr => ( ' ' + e.replace( /[,;()]/g, ' ' ) + ' ' ).indexOf( ' ' + nr + ' ' ) < 0 ) );
  }

  // Ergebnis von ERechnung.lesen() vereinheitlichen
  function ausERechnung( r, hinweise ) {
    if( /^Gutschrift/.test( r.art ) )
      throw new Error( 'das ist eine Gutschrift, keine Rechnung' );
    if( ! r.positionen.length )
      throw new Error( 'die Datei enthält keine einzelnen Positionen' );
    let zusatz = 0;
    r.zuschlaege.forEach( z => { zusatz += z.istZuschlag ? z.betrag : -z.betrag; } );
    return {
      nummer: r.nummer, datum: r.datum, hinweise: hinweise, zusatz: zusatz
    , positionen: r.positionen.map( function( p ) {
        const menge = p.menge || 0, summe = p.summe || 0;
        return { nummer: p.artikelnummer, name: p.name, menge: menge, einheit: p.einheit
               , preis: ( p.zuschlaege.length || p.preis === null ) && menge ? summe / menge : ( p.preis || 0 ) / p.preisBasis
               , summe: summe, mwst: p.satz || 0, bemerkung: '', lieferschein: p.lieferschein, rechnung: r.nummer };
      } )
    };
  }

  // Ergebnis von Terra.waren() oder Tabellenrechnung.waren() vereinheitlichen
  function ausTerra( r ) {
    if( ! r.positionen.length || r.nummer === '?' )
      throw new Error( 'keine Positionen gefunden. Als PDF lassen sich bisher nur Terra-Rechnungen und einfache Tabellen (Menge, Produkt, Einzelpreis, Summe) lesen' );
    r.positionen.forEach( p => { p.rechnung = r.nummer; } );
    return {
      nummer: r.nummer, datum: deutsch( r.datum ), zusatz: 0, positionen: r.positionen
    , hinweise: r.pruefung.filter( p => ! p.ok ).map( p => 'Waren mit ' + p.mwst + ' % MwSt: gelesen ' + euro( p.gelesen )
        + ' €, laut Rechnung ' + euro( p.laut ) + ' €. Vielleicht wurde eine Position nicht erkannt.' ).concat( r.hinweise || [] )
    };
  }

  function knoten( name, klasse, inhalt ) {
    const e = document.createElement( name );
    if( klasse )
      e.className = klasse;
    [].concat( inhalt === undefined ? [] : inhalt ).forEach( function( i ) {
      e.appendChild( i instanceof Node ? i : document.createTextNode( i ) );
    } );
    return e;
  }

  function reihe( name, zellen ) {
    return knoten( 'tr', '', zellen.map( function( z ) {
      const td = knoten( name, z[1], z[0] );
      if( z[2] )
        td.colSpan = z[2];
      return td;
    } ) );
  }

  // Die Rechnung selbst neben dem Vergleich zeigen: PDF im Betrachter des Browsers, E-Rechnung wie in windows/erechnung.php.
  // Die Dateien liegen im sessionStorage, also nur in diesem Browser-Tab und nur, bis er geschlossen wird.
  function belegspalte( element, merkname ) {
    const dateiname = nr => merkname + '_datei_' + nr;
    let gezeigt = null, adresse = '', versteckt = false, nummern = [];
    try {
      versteckt = localStorage.getItem( 'rechnungsabgleich_beleg' ) === 'aus';
    } catch( e ) { /* dann eben sichtbar */ }

    // Dateien, die nicht in den Speicher passen, bleiben bis zum naechsten Laden der Seite sichtbar
    const imFenster = {};
    function holen( nr ) {
      try {
        return imFenster[nr] || JSON.parse( sessionStorage.getItem( dateiname( nr ) ) );
      } catch( e ) {
        return null;
      }
    }

    // daten: ArrayBuffer
    function ablegen( nr, name, daten ) {
      const bytes = new Uint8Array( daten );
      let text = '';
      for( let i = 0; i < bytes.length; i += 8192 )
        text += String.fromCharCode.apply( null, bytes.subarray( i, i + 8192 ) );
      imFenster[nr] = { name: name, daten: btoa( text ) };
      try {
        sessionStorage.setItem( dateiname( nr ), JSON.stringify( imFenster[nr] ) );
      } catch( e ) { /* zu gross */ }
      if( gezeigt === nr )
        gezeigt = null;
    }

    function entfernen( liste ) {
      liste.forEach( function( nr ) {
        delete imFenster[nr];
        sessionStorage.removeItem( dateiname( nr ) );
      } );
      gezeigt = null;
    }

    function blatt( nr ) {
      const b = knoten( 'div', 'blatt' ), datei = holen( nr );
      if( adresse )
        URL.revokeObjectURL( adresse );
      adresse = '';
      if( ! datei ) {
        b.appendChild( knoten( 'div', 'kommentar', 'Die Datei liegt nicht mehr vor. Wähle sie links noch einmal aus, um sie hier zu sehen.' ) );
        return b;
      }
      const text = atob( datei.daten ), bytes = new Uint8Array( text.length );
      for( let i = 0; i < text.length; ++i )
        bytes[i] = text.charCodeAt( i );
      if( text.slice( 0, 5 ) === '%PDF-' ) {
        adresse = URL.createObjectURL( new Blob( [ bytes ], { type: 'application/pdf' } ) );
        const f = b.appendChild( knoten( 'iframe' ) );
        f.title = 'Rechnung ' + nr;
        // ohne Seitenleiste, die sonst die Rechnung verdeckt (Firefox: pagemode, Chrome: navpanes). Neben dem Vergleich in
        // Spaltenbreite, darunter (Grenze wie in windows/rechnungsabgleich.php) in 100 %, sonst passt nur der Briefkopf hin
        f.src = adresse + '#pagemode=none&navpanes=0&'
                + ( matchMedia( '(min-width:1500px)' ).matches ? 'zoom=page-width&view=FitH' : 'zoom=100' );
      } else {
        try {
          ERechnung.anzeigen( ERechnung.pufferLesen( bytes.buffer ), b, datei.name, true );
        } catch( e ) {
          b.appendChild( knoten( 'div', 'warn', e.message ) );
        }
      }
      return b;
    }

    // Beim Neuzeichnen des Vergleichs bleibt die Rechnung stehen, sonst spraenge sie jedesmal auf die erste Seite
    function zeigen( liste ) {
      if( liste )
        nummern = liste;
      const sichtbar = nummern.length > 0 && ! versteckt;
      element.className = sichtbar ? 'sichtbar' : '';
      document.documentElement.classList.toggle( 'mit_beleg', sichtbar );  // haelt in schmalen Fenstern unten Platz frei
      if( ! sichtbar ) {
        element.textContent = '';
        gezeigt = null;
        return;
      }
      const nr = nummern.indexOf( gezeigt ) >= 0 ? gezeigt : nummern[0];
      const kopf = knoten( 'div', 'kopfzeile', nummern.length > 1 ? 'Rechnung ' : '' );
      if( nummern.length > 1 ) {
        const wahl = kopf.appendChild( knoten( 'select' ) );
        nummern.forEach( function( n ) {
          const x = wahl.appendChild( knoten( 'option', '', n ) );
          x.value = n;
          x.selected = n === nr;
        } );
        wahl.addEventListener( 'change', function() {
          element.replaceChild( blatt( wahl.value ), element.lastChild );
          gezeigt = wahl.value;
        } );
      }
      if( nr === gezeigt && element.childNodes.length === 2 ) {
        element.replaceChild( kopf, element.firstChild );
        return;
      }
      element.textContent = '';
      element.appendChild( kopf );
      element.appendChild( blatt( nr ) );
      gezeigt = nr;
    }

    return {
      ablegen: ablegen, entfernen: entfernen, zeigen: zeigen
    , vorhanden: nr => !! holen( nr )
    , versteckt: () => versteckt
    , verstecken: function( ja ) {
        versteckt = ja;
        try {
          localStorage.setItem( 'rechnungsabgleich_beleg', ja ? 'aus' : 'an' );
        } catch( e ) { /* gilt dann nur bis zum naechsten Laden */ }
        zeigen();
      }
    };
  }

  // o: { auswahl (Dateifeld), ausgabe (Element), beleg (Element), abrechnung_id, bestellungen: { id: Name }, produkte, weitere, gemerkt, adressen }
  // Fuer die Links zu Preis und Verteilung gibt es Elemente mit id "abgleich_<bestell_id>_<produkt_id>" und "verteilung_...".
  function starten( o ) {
    const merkname = 'rechnungsabgleich_' + o.abrechnung_id;
    const beleg = belegspalte( o.beleg, merkname );
    let rechnungen = {};      // nach Rechnungsnummer
    let ausgewaehlt = null;   // Lieferscheine, null: Vorauswahl
    let alleZeigen = false;
    let nachfragen = {};      // Zeile -> ja/nein, sonst: ja bei nicht berechneten Produkten
    let vorlaeufig = {};      // Namensschluessel -> Produkt-ID, nur fuer diese Abrechnung; 0: gehoert zu keinem Produkt
    let namenZeigen = false;  // auch die gemerkten Zuordnungen
    const namen = () => ( { gemerkt: Object.assign( {}, o.gemerkt, vorlaeufig ), weitere: o.weitere } );
    const zeilenname = z => z.nummer + '|' + z.name;
    const wirdGefragt = z => ! z.gleich && ( zeilenname( z ) in nachfragen ? nachfragen[ zeilenname( z ) ] : z.fehlt );

    function merken() {
      try {
        sessionStorage.setItem( merkname, JSON.stringify( { rechnungen: rechnungen, ausgewaehlt: ausgewaehlt, alleZeigen: alleZeigen
        , nachfragen: nachfragen, vorlaeufig: vorlaeufig } ) );
      } catch( e ) { /* dann eben beim naechsten Mal neu auswaehlen */ }
    }

    function knopf( text, tun ) {
      const k = knoten( 'input' );
      k.type = 'button';
      k.className = 'button';
      k.value = text;
      k.addEventListener( 'click', tun );
      return k;
    }

    function haken( text, an, tun ) {
      const f = knoten( 'input' );
      f.type = 'checkbox';
      f.checked = an;
      f.addEventListener( 'change', () => tun( f.checked ) );
      return knoten( 'label', 'haken', [ f, ' ' + text ] );
    }

    // art: 'abgleich' (Preis) oder 'verteilung'
    function produktLink( art, p, text ) {
      const vorlage = document.getElementById( art + '_' + p.bestell_id + '_' + p.id );
      if( ! vorlage || ! vorlage.firstElementChild )
        return text;
      const a = vorlage.firstElementChild.cloneNode( true );
      a.textContent = text;
      return a;
    }

    // Der Preis wird je Bestellung gewaehlt. Sind mehrere zusammengefasst, bekommt deshalb jede ihren eigenen Link.
    function produktZelle( z ) {
      if( ! z.produkte.length )
        return knoten( 'td', '', z.name );
      if( Object.keys( o.bestellungen ).length < 2 )
        return knoten( 'td', '', produktLink( 'abgleich', z.produkte[0], z.name ) );
      const td = knoten( 'td', '', z.name );
      z.produkte.forEach( function( p ) {
        td.appendChild( knoten( 'div', 'small', [ produktLink( 'abgleich', p, o.bestellungen[ p.bestell_id ] ), ': '
        , knoten( 'span', z.preisFalsch.indexOf( p.bestell_id ) >= 0 ? 'abweichend' : ''
                , zahl( p.menge ) + ' × ' + preisText( p.preis ) ) ] ) );
      } );
      return td;
    }

    function uebernehmen( a ) {
      const unsicher = Object.keys( rechnungen ).some( nr => rechnungen[nr].hinweise.length );
      if( a.art === 'null' && ! a.frage && ! confirm( 'Nicht geliefert: Liefermenge und alle Zuteilungen an Gruppen auf 0 setzen?' ) )
        return;
      if( a.frage && ! confirm( a.frage ) )
        return;
      if( unsicher && ! confirm( 'Die Rechnung geht beim Nachrechnen nicht auf, vielleicht wurde sie falsch gelesen. Trotzdem übernehmen?' ) )
        return;
      const f = document.getElementById( 'form_' + o.form_id );
      [ 'art', 'bestell_id', 'produkt_id', 'wert', 'alt' ].forEach( name => { f.elements[name].value = a[name]; } );
      f.elements.stueck.value = a.stueck || 0;
      submit_form( o.form_id );
    }

    function aufnehmen( a ) {
      const f = document.getElementById( 'form_' + o.aufnahme_form_id );
      Object.keys( a ).forEach( name => { f.elements[name].value = a[name]; } );
      if( ! a.ziel )
        f.elements.ziel.value = Object.keys( o.bestellungen )[0] + '_0';
      submit_form( o.aufnahme_form_id );
    }

    // nummern: Rechnungen, die zu den verglichenen Lieferscheinen gehoeren
    function nummerZeigen( nummern ) {
      if( ! nummern.length || ! nummerFehlt( nummern, o.rechnungsnummern ) )
        return;
      const neu = nummern.join( ', ' );
      const alt = [ ...new Set( o.rechnungsnummern ) ].filter( e => e ).map( e => '„' + e + '“' ).join( ' und ' );
      const d = o.ausgabe.appendChild( knoten( 'div', '', 'Rechnungsnummer in der Foodsoft: ' + ( alt || 'noch keine' ) + ' ' ) );
      if( o.nummer_form_id )
        d.appendChild( knopf( neu + ' eintragen', function() {
          if( alt && ! confirm( 'Bisher steht dort ' + alt + '. Durch „' + neu + '“ ersetzen?' ) )
            return;
          document.getElementById( 'form_' + o.nummer_form_id ).elements.rechnungsnummer.value = neu;
          submit_form( o.nummer_form_id );
        } ) );
    }

    function weitereZeigen( positionen ) {
      const datum = {};
      Object.keys( rechnungen ).forEach( nr => { datum[nr] = rechnungen[nr].datum; } );
      const treffer = weitereLieferungen( positionen, o.andere, datum, namen() );
      treffer.forEach( function( t ) {
        const a = t.andere, name = a.namen.map( n => '„' + n + '“' ).join( ' und ' );
        const eingetragen = a.rechnungsnummer ? ' Als Rechnungsnummer ist dort „' + a.rechnungsnummer + '“ eingetragen.' : '';
        const d = o.ausgabe.appendChild( knoten( 'div', 'ok', 'Lieferschein ' + t.scheine.map( s => s.split( '|' )[1] || '(ohne Nummer)' ).join( ', ' )
          + ' passt zu ' + name + ', geliefert ' + a.lieferungen.map( deutsch ).join( ' und ' ) + ': '
          + ( t.abweichungen ? t.abweichungen + ' von ' + t.anzahl + ' Produkten weichen ab, zusammen ' + euro( t.betrag ) + ' € netto.'
                             : 'alle ' + t.anzahl + ' Produkte stimmen überein.' )
          + ( a.abgerechnet ? ' Diese Lieferung ist schon als abgerechnet markiert.' : '' ) + eingetragen ) );
        if( o.zusammen_form_id )
          d.appendChild( knopf( a.abgerechnet ? 'wieder öffnen und gemeinsam abrechnen' : 'gemeinsam abrechnen', function() {
            if( ! confirm( name + ' zusammen mit dieser Bestellung abrechnen?\n\n'
                + ( a.abgerechnet ? 'Die Lieferung ist als abgerechnet markiert und wird wieder geöffnet, bis die gemeinsame Abrechnung '
                                    + 'abgeschlossen ist.' + eingetragen + '\n\n' : '' )
                + 'Als Rechnungsnummer wird bei allen „' + Object.keys( rechnungen ).join( ', ' ) + '“ eingetragen.\n\n'
                + 'Pfand und Extra-Posten beider Abrechnungen werden zusammengezählt. Beim späteren Trennen werden sie nicht wieder aufgeteilt.' ) )
              return;
            ausgewaehlt = null;
            merken();
            const f = document.getElementById( 'form_' + o.zusammen_form_id );
            f.elements.message.value = a.abrechnung_id;
            f.elements.wieder_oeffnen.value = a.abgerechnet ? 1 : 0;
            f.elements.rechnungsnummer.value = Object.keys( rechnungen ).join( ', ' );
            submit_form( o.zusammen_form_id );
          } ) );
      } );
      if( treffer.length && o.abgeschlossen )
        o.ausgabe.appendChild( knoten( 'div', 'warn', 'Diese Abrechnung ist abgeschlossen. Zum Zusammenfassen bitte erst hier wieder öffnen (Fenster „Abrechnung“).' ) );
      return treffer;
    }

    // Produkte merkt sich die Foodsoft fuer alle; "keins davon" gilt nur hier, naechstes Mal kann es bestellt sein.
    // Ist die Foodsoft schreibgeschuetzt, bleibt auch die Wahl eines Produkts vorlaeufig.
    function namenMerken( zuordnungen ) {
      const dauerhaft = [];
      zuordnungen.forEach( function( z ) {
        if( z.id && o.namen_form_id ) {
          delete vorlaeufig[ z.schluessel ];
          dauerhaft.push( { schluessel: z.schluessel, name: z.name, id: z.id } );
        } else
          vorlaeufig[ z.schluessel ] = z.id;
      } );
      merken();
      if( dauerhaft.length ) {
        document.getElementById( 'form_' + o.namen_form_id ).elements.zuordnungen.value = JSON.stringify( dauerhaft );
        submit_form( o.namen_form_id );
      } else
        zeigen();
    }

    // Positionen ohne Artikelnummer, deren Name anders lautet als in der Foodsoft
    function namenAnzeigen( v ) {
      const offen = [], fertig = [];
      v.namen.forEach( function( e ) {
        if( e.art === 'gemerkt' )
          fertig.push( e );
        else if( e.art !== 'gleich' )
          offen.push( e );
      } );
      if( ! offen.length && ! fertig.length )
        return;
      const d = o.ausgabe.appendChild( knoten( 'div' ) );
      const zeigenListe = namenZeigen ? offen.concat( fertig ) : offen;
      if( zeigenListe.length ) {
        d.appendChild( knoten( 'div', '', 'Die Rechnung nennt keine Artikelnummern. Diese Namen lauten anders als in der Foodsoft, bitte prüfen:' ) );
        const t = d.appendChild( knoten( 'table', 'list', reihe( 'th', [ [ 'Rechnung' ], [ 'Menge' ], [ 'Preis' ], [ 'Produkt in der Foodsoft' ] ] ) ) );
        zeigenListe.forEach( function( e ) {
          const p = e.position, wahl = knoten( 'select' );
          const dazu = function( ziel, id, text ) {
            const x = ziel.appendChild( knoten( 'option', '', text ) );
            x.value = id;
            x.selected = id === e.id && ( id !== 0 || e.art === 'gemerkt' );
          };
          if( ! e.art )
            dazu( wahl, '', '(bitte wählen)' );
          dazu( wahl, 0, 'keins davon' );
          const gruppe = function( titel, liste ) {
            const og = knoten( 'optgroup' ), schon = {};
            og.label = titel;
            liste.slice().sort( ( a, b ) => a.name.localeCompare( b.name, 'de' ) ).forEach( function( q ) {
              if( ! schon[ q.id ] )
                dazu( og, q.id, produktText( liste.filter( x => x.id === q.id ), p ) );
              schon[ q.id ] = true;
            } );
            if( og.firstChild )
              wahl.appendChild( og );
          };
          gruppe( 'in dieser Bestellung', o.produkte );
          gruppe( 'nicht bestellt', o.weitere );
          wahl.addEventListener( 'change', () => { if( wahl.value !== '' ) namenMerken( [ { schluessel: e.schluessel, name: p.name, id: Number( wahl.value ) } ] ); } );
          t.appendChild( reihe( 'td', [ [ p.name ], [ zahl( p.menge ) + ' ' + einheitText( p.einheit ), 'number' ]
          , [ preisText( p.preis ) + ' / ' + einheitText( p.einheit ), 'number' ]
          , [ wahl, e.art ? '' : 'abweichend' ] ] ) );
        } );
      }
      const vorschlaege = offen.filter( e => e.art === 'aehnlich' );
      if( vorschlaege.length && o.namen_form_id ) {
        d.appendChild( knopf( vorschlaege.length === offen.length ? 'stimmt so, merken' : 'Vorschläge stimmen, merken', () => namenMerken( vorschlaege.map( e => ( { schluessel: e.schluessel, name: e.position.name, id: e.id } ) ) ) ) )
          .title = 'gilt für alle, auch bei den nächsten Rechnungen dieses Lieferanten';
      }
      if( fertig.length )
        d.appendChild( haken( ( fertig.length === 1 ? '1 gemerkte Zuordnung' : fertig.length + ' gemerkte Zuordnungen' ) + ' zeigen', namenZeigen, function( an ) {
          namenZeigen = an;
          zeigen();
        } ) );
    }

    function rueckfrageZeigen( v ) {
      const zeilen = v.zeilen.filter( wirdGefragt );
      if( ! zeilen.length )
        return;
      const text = knoten( 'textarea' );
      text.rows = zeilen.length + 9;
      text.value = rueckfrage( Object.keys( rechnungen ).map( nr => nr + ' vom ' + rechnungen[nr].datum ).join( ' und ' ), zeilen );
      const kopieren = knopf( 'Text kopieren', function() {
        text.select();
        document.execCommand( 'copy' );
      } );
      o.ausgabe.appendChild( knoten( 'div', '', [ 'Rückfrage an den Lieferanten, zu den angekreuzten Zeilen:', kopieren, text ] ) );
    }

    function tabelle( v, zusatz ) {
      const abweichungen = v.zeilen.filter( z => ! z.gleich );
      const t = knoten( 'table', 'list', reihe( 'th', [
        [ 'Art.-Nr.' ], [ 'Produkt' ], [ 'Menge Foodsoft' ], [ 'Menge Rechnung' ], [ 'Einheit' ], [ 'Preis Foodsoft' ]
      , [ 'Preis Rechnung' ], [ 'Differenz netto' ], [ 'Abweichung' ], [ 'Nachfragen' ]
      ] ) );
      let summe = 0;
      ( alleZeigen ? v.zeilen : abweichungen ).forEach( function( z ) {
        const name = produktZelle( z );
        if( ! z.gleich && z.rechnungsname && nurName( z.rechnungsname ) !== nurName( z.name ) )
          name.appendChild( knoten( 'div', 'small', 'Rechnung: ' + z.rechnungsname ) );
        const klasse = art => 'number' + ( z.abweichend[art] ? ' abweichend' : '' );
        const tr = reihe( 'td', [ [ z.nummer, 'number' ] ] );
        tr.appendChild( name );
        const menge = x => x === null ? '–' : zahl( x );
        const preise = liste => liste.length ? liste.map( preisText ).join( ' / ' ) : '–';
        [ [ menge( z.menge[0] ), klasse( 'menge' ) ], [ menge( z.menge[1] ), klasse( 'menge' ) ], [ z.einheit ]
        , [ preise( z.preis[0] ), klasse( 'preis' ) ], [ preise( z.preis[1] ), klasse( 'preis' ) ]
        , [ z.gleich ? '' : mitZeichen( z.differenz ), 'number' ]
        ].forEach( c => { tr.appendChild( knoten( 'td', c[1], c[0] ) ); } );
        const grund = tr.appendChild( knoten( 'td', '', z.gruende.join( '; ' ) ) );
        if( ! z.gleich )
          z.bemerkungen.forEach( b => { grund.appendChild( knoten( 'div', 'small', 'Rechnung: ' + b ) ); } );
        if( o.form_id )
          z.aktionen.forEach( function( a ) {
            const bestellung = z.produkte.length > 1 ? o.bestellungen[ a.bestell_id ] + ': ' : '';
            grund.appendChild( knopf( bestellung + a.text, () => uebernehmen( a ) ) );
          } );
        if( o.form_id && z.aufnehmen )
          grund.appendChild( knopf( 'In Lieferschein übernehmen...', () => aufnehmen( z.aufnehmen ) ) );
        if( z.fehlt )
          grund.appendChild( knoten( 'div', 'small', 'Ist es gekommen, bitte beim Lieferanten nachfragen.' ) );
        tr.appendChild( knoten( 'td', 'center', z.gleich ? '' : haken( '', wirdGefragt( z ), function( an ) {
          nachfragen[ zeilenname( z ) ] = an;
          merken();
          zeigen();
        } ) ) );
        t.appendChild( tr );
      } );
      abweichungen.forEach( z => { summe += z.differenz; } );
      const fuss = function( text, wert ) {
        const tr = reihe( 'td', [ [ text, 'right', 7 ], [ mitZeichen( wert ), 'number' ], [ '', '', 2 ] ] );
        tr.className = 'summe';
        t.appendChild( tr );
      };
      fuss( 'Summe der Abweichungen', summe );
      const rest = v.netto[1] - v.netto[0] - summe;
      if( Math.abs( rest ) >= 0.005 )
        fuss( 'Rundung in den übrigen Zeilen', rest );
      if( zusatz )
        fuss( 'Zu- und Abschläge auf die ganze Rechnung', zusatz );
      return t;
    }

    function zeigen() {
      const nummern = Object.keys( rechnungen );
      o.ausgabe.textContent = '';
      beleg.zeigen( nummern );
      if( ! nummern.length )
        return;
      let positionen = [], zusatz = 0;
      nummern.forEach( function( nr ) {
        positionen = positionen.concat( rechnungen[nr].positionen );
        zusatz += rechnungen[nr].zusatz;
      } );
      const alle = lieferscheine( positionen );
      const auswahl = ausgewaehlt ? alle.filter( s => ausgewaehlt.indexOf( s ) >= 0 ) : passendeLieferscheine( positionen, o.produkte, namen() );
      const gewaehlt = positionen.filter( p => auswahl.indexOf( schein( p ) ) >= 0 );
      if( auswahl.length < alle.length )
        zusatz = 0;
      const v = vergleichen( gewaehlt, o.produkte, namen() );
      const abweichungen = v.zeilen.filter( z => ! z.gleich ).length;

      const kopf = o.ausgabe.appendChild( knoten( 'div', '', nummern.map( nr => 'Rechnung ' + nr + ' vom ' + rechnungen[nr].datum ).join( ', ' ) + ' ' ) );
      kopf.appendChild( knopf( 'Neu vergleichen', () => { location.href = location.href; } ) ).title = 'nach Korrekturen in der Foodsoft';
      kopf.appendChild( knopf( 'Rechnung entfernen', function() {
        beleg.entfernen( Object.keys( rechnungen ) );
        rechnungen = {};
        ausgewaehlt = null;
        nachfragen = {};
        vorlaeufig = {};
        merken();
        zeigen();
      } ) );
      kopf.appendChild( haken( 'Rechnung anzeigen', ! beleg.versteckt(), an => beleg.verstecken( ! an ) ) ).style.marginLeft = '1em';

      nummern.forEach( function( nr ) {
        if( rechnungen[nr].hinweise.length )
          o.ausgabe.appendChild( knoten( 'div', 'warn', [ 'Rechnung ' + nr + ' geht beim Nachrechnen nicht auf:'
          , knoten( 'ul', '', rechnungen[nr].hinweise.map( h => knoten( 'li', '', h ) ) ) ] ) );
      } );

      if( alle.length > 1 ) {
        const d = o.ausgabe.appendChild( knoten( 'div', '', 'Verglichene Lieferscheine: ' ) );
        alle.forEach( function( s ) {
          const teile = s.split( '|' );
          const text = ( teile[1] || 'ohne Lieferschein' ) + ( nummern.length > 1 ? ' (' + teile[0] + ')' : '' );
          d.appendChild( haken( text, auswahl.indexOf( s ) >= 0, function( an ) {
            ausgewaehlt = auswahl.filter( x => x !== s ).concat( an ? [ s ] : [] );
            merken();
            zeigen();
          } ) );
        } );
        if( ! ausgewaehlt && auswahl.length < alle.length )
          d.appendChild( knoten( 'div', 'small', 'Vorausgewählt ist, was am besten zur Bestellung passt. Die übrigen Lieferscheine '
                                 + 'gehören vermutlich zu einer anderen Abrechnung.' ) );
        if( v.zugeordnet )
          weitereZeigen( positionen.filter( p => auswahl.indexOf( schein( p ) ) < 0 ) );
      }

      if( v.anzahl && v.zugeordnet < v.anzahl / 2 )
        o.ausgabe.appendChild( knoten( 'div', 'warn', 'Nur ' + v.zugeordnet + ' von ' + v.anzahl
          + ' Positionen gehören zu Produkten dieser Bestellung. Ist das die richtige Rechnung?' ) );
      if( v.anzahl && ! v.zugeordnet && ! v.namen.size )
        return;
      namenAnzeigen( v );

      nummerZeigen( nummern.filter( nr => gewaehlt.some( p => p.rechnung === nr ) ) );

      const summen = knoten( 'table', 'list', reihe( 'th', [ [ 'Waren ohne Pfand' ], [ 'netto' ], [ 'brutto' ] ] ) );
      [ [ 'Foodsoft', v.netto[0], v.brutto[0], euro ], [ 'Rechnung', v.netto[1], v.brutto[1], euro ]
      , [ 'Differenz', v.netto[1] - v.netto[0], v.brutto[1] - v.brutto[0], mitZeichen ]
      ].forEach( z => { summen.appendChild( reihe( 'td', [ [ z[0] ], [ z[3]( z[1] ), 'number' ], [ z[3]( z[2] ), 'number' ] ] ) ); } );
      summen.lastElementChild.className = 'summe';
      o.ausgabe.appendChild( summen );

      if( abweichungen )
        o.ausgabe.appendChild( knoten( 'div', '', ( abweichungen === 1 ? '1 Abweichung' : abweichungen + ' Abweichungen' )
          + ', ' + ( v.zeilen.length - abweichungen ) + ' Produkte stimmen überein.' ) );
      else
        o.ausgabe.appendChild( knoten( 'div', 'ok', 'Alle ' + v.zeilen.length + ' Produkte stimmen in Menge und Preis überein.' ) );
      o.ausgabe.appendChild( haken( 'auch Übereinstimmungen zeigen', alleZeigen, function( an ) {
        alleZeigen = an;
        merken();
        zeigen();
      } ) );
      if( abweichungen || alleZeigen || zusatz )
        o.ausgabe.appendChild( tabelle( v, zusatz ) );
      rueckfrageZeigen( v );

      const zuviel = o.produkte.filter( p => ( p.verteilt - p.menge ) * p.lv_faktor > 0.01 );
      if( zuviel.length )
        o.ausgabe.appendChild( knoten( 'div', 'warn', [ 'Mehr verteilt als geliefert, bitte in der Verteilliste prüfen:'
        , knoten( 'ul', '', zuviel.map( p => knoten( 'li', '', [ produktLink( 'verteilung', p, p.name )
          , ( Object.keys( o.bestellungen ).length > 1 ? ' (' + o.bestellungen[ p.bestell_id ] + ')' : '' )
            + ': verteilt ' + zahl( p.verteilt ) + ', geliefert ' + zahl( p.menge ) + ' × ' + p.anzeige ] ) ) ) ] ) );
    }

    async function lesen( daten ) {
      const anfang = String.fromCharCode.apply( null, new Uint8Array( daten, 0, Math.min( 5, daten.byteLength ) ) );
      if( anfang === '%PDF-' )
        return ausTerra( await terraLesen( daten, o.adressen, 'waren' ) );
      const r = ERechnung.pufferLesen( daten );
      return ausERechnung( r, ERechnung.pruefen( r ) );
    }

    o.auswahl.addEventListener( 'change', async function() {
      const dateien = [ ...o.auswahl.files ], meldungen = [];
      o.ausgabe.textContent = 'Rechnung wird gelesen ...';
      for( const datei of dateien ) {
        try {
          const daten = await datei.arrayBuffer(), kopie = daten.slice( 0 );  // der Worker uebernimmt daten
          const r = await lesen( daten );
          const fehlte = ! beleg.vorhanden( r.nummer );
          if( fehlte )
            beleg.ablegen( r.nummer, datei.name, kopie );
          if( rechnungen[ r.nummer ] && fehlte )
            continue;
          if( rechnungen[ r.nummer ] )
            meldungen.push( datei.name + ': Rechnung ' + r.nummer + ' ist schon dabei.' );
          else {
            rechnungen[ r.nummer ] = r;
            ausgewaehlt = null;
          }
        } catch( e ) {
          meldungen.push( datei.name + ': ' + e.message.replace( /\.$/, '' ) + '.' );
        }
      }
      o.auswahl.value = '';   // dieselbe Datei laesst sich so noch einmal auswaehlen
      merken();
      zeigen();
      meldungen.reverse().forEach( m => { o.ausgabe.insertBefore( knoten( 'div', 'warn', m ), o.ausgabe.firstChild ); } );
    } );

    try {
      const alt = JSON.parse( sessionStorage.getItem( merkname ) );
      if( alt ) {
        rechnungen = alt.rechnungen;
        ausgewaehlt = alt.ausgewaehlt;
        alleZeigen = alt.alleZeigen;
        nachfragen = alt.nachfragen || {};
        vorlaeufig = alt.vorlaeufig || {};
      }
    } catch( e ) { /* unlesbar: von vorn */ }
    zeigen();
  }

  return { starten: starten, vergleichen: vergleichen, passendeLieferscheine: passendeLieferscheine, weitereLieferungen: weitereLieferungen, nummerFehlt: nummerFehlt
         , rueckfrage: rueckfrage, produktText: produktText, ausERechnung: ausERechnung, ausTerra: ausTerra };
})();

if( typeof module !== 'undefined' )
  module.exports = Rechnungsabgleich;
