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


// zauberstab_test.js --- prueft MagicCalculator.calculate() aus js/foodsoft.js in Node

const fs = require('fs');
const path = require('path');
const quelle = fs.readFileSync(path.join(__dirname, '../js/foodsoft.js'), 'utf8');
const start = quelle.indexOf('var MagicCalculator');
const klasse = quelle.slice(start, quelle.indexOf('\n});', start) + 4);
Array.prototype.each = Array.prototype.forEach;
Array.prototype.collect = Array.prototype.map;
const MagicCalculator = new Function('Class', '$', klasse + '\nreturn MagicCalculator;')(
  { create: methoden => { const f = function() { this.initialize(); }; f.prototype = methoden; return f; } });

const summe = werte => werte.reduce((a, b) => a + b, 0);

function rechne(gesamt, muell, ziel, gruppen) {
  const c = new MagicCalculator();
  c.mTotal = gesamt;
  c.mTrashValue = muell;
  c.mBazaarTarget = ziel;
  c.mGroupValues = c.mResultGroupValues = gruppen;
  c.mNotInteger = [gesamt, muell, ziel, ...gruppen].some(x => !Number.isInteger(x));
  // Endlosschleifen abbrechen:
  let runden = 0;
  const abs = Math.abs;
  Math.abs = x => { if (++runden > 1e6) throw new Error('Endlosschleife'); return abs(x); };
  const zufall = Math.random;
  Math.random = () => { if (++runden > 1e6) throw new Error('Endlosschleife'); return zufall(); };
  try {
    c.calculate();
    return c.mResultGroupValues;
  } catch (e) {
    return e.message;
  } finally {
    Math.abs = abs;
    Math.random = zufall;
  }
}

let fehler = 0;
function pruefe(was, ergebnis, ok) {
  console.log((ok ? 'ok      ' : 'FEHLER  ') + was + ': ' + ergebnis);
  if (!ok) ++fehler;
}

let e;
for (let i = 0; i < 20 && !fehler; ++i) {
  e = rechne(4, 0, 0, [0, 1, 1, 1]);
  if (e[0] !== 0 || summe(e) !== 4) ++fehler;
}
pruefe('Gruppe mit 0 bekommt nichts', e, !fehler);
let gerecht = true;
for (let i = 0; i < 50; ++i) {
  e = rechne(8, 0, 0, [1, 1, 1, 1, 1, 1]);
  gerecht &&= summe(e) === 8 && Math.max(...e) === 2;
}
pruefe('zwei Reststuecke gehen an zwei Gruppen', e, gerecht);
e = rechne(4, 0, 0, [2, 2, 2, 1]);
pruefe('Kuerzen trifft die Summe', e, summe(e) === 4);
e = rechne(5000, 0, 0, [1000, 2000, 1500]);
pruefe('Gramm anteilig', e, summe(e) === 5000 && Math.abs(e[0] - 1111) <= 1);
e = rechne(1.5, 0, 0, [0.4, 0.8]);
pruefe('Nachkommastellen', e, Math.abs(summe(e) - 1.5) < 1e-9 && Math.abs(e[0] - 0.5) < 1e-9);
e = rechne(3, 0, 0, [0, 0, 0]);
pruefe('alle Mengen 0: bleibt so, ohne Haenger', e, String(e) === '0,0,0');
e = rechne(3, 0, 0, [NaN, 1, 1]);
pruefe('leeres Feld: kein Haenger', e, Array.isArray(e));
// Rechnung wie in der Datenbank: Kuerbis zu 1500 g, angezeigt sind gerundete Mengen (2051 statt 2050.5)
const k = new MagicCalculator();
k.mDistMult = 1500;
k.mTotal = 13500;
k.mTrashValue = -590;
k.mGroupValues = [2400, 2051, 2430, 1640, 1700, 2400, 0, 1470, 0];
k.mGroupBazaarValues = k.mGroupValues.map(() => 0);
k.recalcCurrentBazaar();
pruefe('Basar trotz gerundeter Anzeige 0', k.mBazaarValue + ' / ' + k.mBazaarRestValue, k.mBazaarValue === 0 && k.mBazaarRestValue === 0);
k.mBazaarTarget = 1500;
k.calculate();
pruefe('Vorschlag ändert den aktuellen Basarwert nicht', k.mBazaarValue, k.mBazaarValue === 0);
process.exit(fehler ? 1 : 0);
