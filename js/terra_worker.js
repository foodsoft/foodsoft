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

// terra_worker.js --- liest Rechnungen (PDF) im Hintergrund, aufgerufen von js/terra_lesen.js
//
// Als Web Worker, weil Prototype 1.7 auf der Seite Funktionen ersetzt, die pdf.js und terra.js brauchen.
// Nachricht: { daten: ArrayBuffer, adressen: { pdf, pdfworker, terra, tabelle }, funktion: Name in Terra }, Antwort: { ergebnis } oder { fehler }
// Mit adressen.tabelle werden auch einfache Rechnungen gelesen, siehe js/tabellenrechnung.js.

self.onmessage = async function( nachricht ) {
  const { daten, adressen, funktion } = nachricht.data;
  try {
    const pdfjs = await import( adressen.pdf );
    await import( adressen.terra );
    if( ! pdfjs.GlobalWorkerOptions.workerPort )
      pdfjs.GlobalWorkerOptions.workerPort = new Worker( adressen.pdfworker, { type: 'module' } );
    const text = await Terra.pdfToText( pdfjs, daten );
    if( adressen.tabelle ) {
      await import( adressen.tabelle );
      if( Tabellenrechnung.passt( text ) ) {
        self.postMessage( { ergebnis: Tabellenrechnung[funktion]( text ) } );
        return;
      }
    }
    self.postMessage( { ergebnis: Terra[funktion]( text ) } );
  } catch( e ) {
    self.postMessage( { fehler: String( e && e.message || e ) } );
  }
};
