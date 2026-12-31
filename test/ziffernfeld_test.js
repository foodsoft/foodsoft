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

// ziffernfeld_test.js --- prueft Tasten, Eingaben von der Tastatur und Umrechnung aus js/ziffernfeld.js in Node

const fs = require('fs');
const path = require('path');
const quelle = fs.readFileSync(path.join(__dirname, '../js/ziffernfeld.js'), 'utf8');
const { text, saeubern, taste, lesen, umrechnen } = new Function(quelle
  + '\nreturn { text: menge_text, saeubern: menge_saeubern, taste: menge_taste, lesen: menge_lesen, umrechnen: menge_umrechnen };')();

let fehler = 0;
function gleich(was, ist, soll) {
  const ok = JSON.stringify(ist) === JSON.stringify(soll);
  console.log((ok ? 'ok      ' : 'FEHLER  ') + was + ': ' + JSON.stringify(ist) + (ok ? '' : ' statt ' + JSON.stringify(soll)));
  if (!ok) ++fehler;
}
const tippen = (tasten, komma) => tasten.reduce((t, x) => taste(t, x, komma), '');

console.log('-- Gewicht');
gleich('285', tippen(['2', '8', '5'], false), '285');
gleich('0285 wie auf der Waage', tippen(['0', '2', '8', '5'], false), '285');
gleich('0 bleibt', tippen(['0'], false), '0');
gleich('Rücktaste', tippen(['2', '8', '5', 'zurueck'], false), '28');
gleich('Rücktaste auf leer', tippen(['zurueck'], false), '');
gleich('Löschen', tippen(['2', '8', 'leeren'], false), '');
gleich('höchstens fünf Stellen', tippen(['1', '2', '3', '4', '5', '6'], false), '12345');
gleich('Umrechnung', umrechnen(285, 'g'), '285 g = 0.285 kg');
gleich('Umrechnung ml', umrechnen(1500, 'ml'), '1500 ml = 1.500 l');
gleich('leer: keine Umrechnung', umrechnen(null, 'g'), '');
gleich('Stück: keine Umrechnung', umrechnen(2, 'ST'), '');

console.log('-- Stück');
gleich('halber Salat', tippen(['0', '.', '5'], true), '0.5');
gleich('Punkt zuerst', tippen(['.', '5'], true), '0.5');
gleich('zweiter Punkt', tippen(['1', '.', '5', '.', '2'], true), '1.52');
gleich('drei Nachkommastellen', tippen(['0', '.', '3', '3', '3', '3'], true), '0.333');

console.log('-- Tastatur');
gleich('Komma', saeubern('0,5', true), '0.5');
gleich('Buchstaben und Minus', saeubern('-12a', true), '12');
gleich('Gramm ohne Nachkommastellen', saeubern('285.7', false), '285');

console.log('-- Zahl und Text');
gleich('leer', lesen(''), null);
gleich('nur Punkt', lesen('.'), null);
gleich('angefangen', lesen('1.'), 1);
gleich('Rundungsrest', text(37.4 * 3), '112.2');
gleich('minus null', text(-0.0001), '0');

if (fehler) {
  console.log(fehler + ' Fehler');
  process.exit(1);
}
