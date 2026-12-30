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

// terra_lesen.js --- Terra-Rechnung (PDF) von der Seite aus lesen, die Arbeit macht js/terra_worker.js
//
// Als Web Worker, denn dort gibt es kein Prototype, das pdf.js stoert.
// daten: ArrayBuffer der Datei (danach nicht mehr benutzbar)
// adressen: { worker, terra, pdf, pdfworker }, dazu tabelle, wenn auch einfache Rechnungen gelesen werden sollen (nur 'waren')
// funktion: 'auswerten' (Pfand) oder 'waren', siehe js/terra.js

function terraLesen( daten, adressen, funktion ) {
  return new Promise( function( fertig, fehler ) {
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
    worker.postMessage( { daten: daten, adressen: absolut, funktion: funktion }, [ daten ] );
  } );
}
