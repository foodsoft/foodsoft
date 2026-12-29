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

// erechnung_test.js --- prueft Lesen und Nachrechnen aus js/erechnung.js in Node, mit einer erfundenen Rechnung

const fs = require('fs');
const path = require('path');
const ERechnung = require('../js/erechnung.js');
const beispiel = fs.readFileSync(path.join(__dirname, 'erechnung_beispiel.xml'), 'utf8');

// Node hat keinen DOMParser; fuer die Testdatei reicht diese Nachbildung:
function parse(xml) {
  const klartext = t => t.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&amp;/g, '&');
  const neu = (name, attribute) => ({
    localName: name.replace(/^.*:/, ''), children: [], textContent: ''
  , getAttribute: a => a in attribute ? attribute[a] : null
  });
  const stapel = [neu('dokument', {})];
  for (const m of xml.replace(/<!--[^]*?-->|<\?[^]*?\?>/g, '').matchAll(/<(\/?)([\w:]+)([^>]*?)(\/?)>|([^<]+)/g)) {
    if (m[5] !== undefined) {
      for (const e of stapel)
        e.textContent += klartext(m[5]);
    } else if (m[1]) {
      stapel.pop();
    } else {
      const attribute = {};
      for (const a of m[3].matchAll(/([\w:]+)="([^"]*)"/g))
        attribute[a[1]] = klartext(a[2]);
      const e = neu(m[2], attribute);
      stapel[stapel.length - 1].children.push(e);
      if (!m[4])
        stapel.push(e);
    }
  }
  return { documentElement: stapel[0].children[0], getElementsByTagName: () => [] };
}

let fehler = 0;
function gleich(was, ist, soll) {
  const ok = JSON.stringify(ist) === JSON.stringify(soll);
  console.log((ok ? 'ok      ' : 'FEHLER  ') + was + (ok ? '' : ': ' + JSON.stringify(ist) + ' statt ' + JSON.stringify(soll)));
  if (!ok)
    ++fehler;
}

function hinweise(suche, ersatz) {
  if (!beispiel.includes(suche))
    throw new Error('nicht im Beispiel: ' + suche);
  return ERechnung.pruefen(ERechnung.lesen(parse(beispiel.replace(suche, ersatz))));
}

const r = ERechnung.lesen(parse(beispiel));
gleich('Kopf', [r.art, r.nummer, r.datum, r.verkaeufer.name, r.verkaeufer.ort], ['Rechnung', 'TEST-1', '31.01.2026', 'Testhof', '12345 Musterdorf']);
gleich('Lieferscheine je Position', r.positionen.map(p => p.lieferschein), ['LS-1', 'LS-1', 'LS-2']);
gleich('Mengen', r.positionen.map(p => [p.menge, p.einheit, p.preis, p.preisBasis, p.summe]),
  [[2.5, 'KGM', 1.8, 1, 4.5], [10, 'EA', 1.2, 1, 11.5], [500, 'MLT', 4, 1000, 2]]);
gleich('Name bleibt reiner Text', r.positionen[1].name, 'Kohlrabi <img src=x onerror=alert(1)> & Co');
gleich('Fälligkeit', r.bedingungen[0].faellig, '14.02.2026');
gleich('nicht erkannte Felder werden gemeldet', r.weitere.map(w => w[1]), ['nicht vergessen']);
gleich('richtige Rechnung: keine Hinweise', ERechnung.pruefen(r), []);

gleich('falsche Positionssumme', hinweise('<ram:LineTotalAmount>4.50<', '<ram:LineTotalAmount>5.50<').length, 3);
gleich('falsche Steuer', hinweise('<ram:CalculatedAmount>1.12<', '<ram:CalculatedAmount>1.32<').length, 2);
gleich('falscher Bruttobetrag', hinweise('<ram:GrandTotalAmount>23.07<', '<ram:GrandTotalAmount>24.07<').length, 2);
gleich('fehlender Zuschlag', hinweise('<ram:ActualAmount>3.00<', '<ram:ActualAmount>2.00<').length, 2);

function meldung(xml) {
  try {
    ERechnung.lesen(parse(xml));
  } catch (e) {
    return e.message;
  }
}
gleich('UBL wird erkannt', /Format UBL/.test(meldung('<Invoice></Invoice>')), true);
gleich('anderes XML wird abgelehnt', /keine E-Rechnung/.test(meldung('<rss></rss>')), true);
gleich('ungültige Zahl wird abgelehnt', /Keine gültige Zahl/.test(meldung(beispiel.replace('>4.50<', '>4,50<'))), true);
process.exit(fehler ? 1 : 0);
