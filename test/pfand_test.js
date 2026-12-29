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

// pfand_test.js --- prueft js/terra.js und die Zuordnung aus js/pfand_vorfuellen.js in Node, mit einer erfundenen Rechnung

const Terra = require('../js/terra.js');
const { zuordnen } = require('../js/pfand_vorfuellen.js');

// so aufgebaut, wie pdf.js den Text einer Rechnung liefert:
const beispiel = `
Rechnung: RG99/000001
Kd-Nr.     Auftr.-Nr.    Tour  Lieferdatum       Ext. Belegnr.
12345      67890         1     02.01.26
Art.-Nr.    Hrk.  IK    Artikel                          Herst. Gebinde   Preis Menge  Menge    Menge       Preis
111111     DE    DD    Testmilch 3,5%                   abc    6 FL      1,00      1      1       6 FL     6,00   7
999010                 -PFAND: Milch-Kiste 6er voll            1 KI      2,40             1       1 KI     2,40  P7  N
999470                 -PFAND: EuroPool-Kiste                  1 KI      3,86             2       2 KI     7,72 P19  N
Zwischensumme (EUR)                                                                                       16,12
\fArt.-Nr.    Hrk.  IK    Artikel                          Herst. Gebinde   Preis Menge  Menge    Menge       Preis
Übertrag                          16,12
999470                 -PFAND: EuroPool-Kiste                  1 KI      3,86             1       1 KI     3,86 P19  N
999470                 -PFAND: EuroPool-Kiste                  1 KI      3,50             1       1 KI     3,50 P19  N
999960                 -PFAND: Kommissionier-Karton            1 ST      0,00             1       1 ST     0,00 P19  N
999470                 -PFAND: EuroPool-Kiste      26.123.456  1 KI      3,86            -2      -2 KI    -7,72 P19  N
Zwischensumme (EUR)                                                                                       15,76
7       7,00      6,00     0,00     6,00    0,42    6,42
P7      7,00      2,40     0,00     2,40    0,17    2,57
P19    19,00      7,36     0,00     7,36    1,40    8,76
`;

let fehler = 0;
function gleich(was, ist, soll) {
  const ok = JSON.stringify(ist) === JSON.stringify(soll);
  console.log((ok ? 'ok      ' : 'FEHLER  ') + was + (ok ? '' : ': ' + JSON.stringify(ist) + ' statt ' + JSON.stringify(soll)));
  if (!ok)
    ++fehler;
}

const r = Terra.auswerten(beispiel);
gleich('Rechnungsnummer', r.nummer, 'RG99/000001');
gleich('Lieferdatum', r.datum, '2026-01-02');
gleich('Pfand zusammengefasst, nach Wert getrennt, ohne Wert 0', r.positionen.map(p => [p.nummer, p.wert, p.mwst, p.voll, p.leer]), [
  ['999010', 2.4, 7, 1, 0], ['999470', 3.86, 19, 3, 2], ['999470', 3.5, 19, 1, 0]
]);
gleich('Pfand passt zur Steuertabelle', r.pruefung.map(p => p.ok), [true, true]);
gleich('fehlende Zeile fällt auf', Terra.auswerten(beispiel.replace(/^999010.*\n/m, '')).pruefung.map(p => p.ok), [true, false]);

const verpackungen = [
  { id: 1, nummer: '999010', name: 'Milch-Kiste', wert: 2.4, mwst: 7 }
, { id: 2, nummer: '999470', name: 'EuroPool-Kiste', wert: 3.86, mwst: 19 }
, { id: 3, nummer: '', name: 'EuroPool ohne Nummer', wert: 3.5, mwst: 19 }
];
const z = zuordnen(r.positionen, verpackungen);
gleich('zugeordnete Mengen', z.mengen, { 1: { voll: 1, leer: 0 }, 2: { voll: 3, leer: 2 } });
gleich('anderer Wert bleibt offen', z.offen.map(p => [p.nummer, p.wert, /Wert oder MwSt/.test(p.grund)]), [['999470', 3.5, true]]);
gleich('zwei Rechnungen werden addiert', zuordnen(r.positionen.concat(r.positionen), verpackungen).mengen[2], { voll: 6, leer: 4 });
const doppelt = zuordnen(r.positionen, verpackungen.concat({ id: 4, nummer: '999010', name: 'Dublette', wert: 2.4, mwst: 7 }));
gleich('Dublette wird nicht geraten', [doppelt.mengen[1], /mehrfach/.test(doppelt.offen[0].grund)], [undefined, true]);
gleich('unbekannte Nummer', /Nummer unbekannt/.test(zuordnen(r.positionen, []).offen[0].grund), true);
gleich('Unbekanntes wird als neu vorgeschlagen', zuordnen(r.positionen, []).offen.map(p => p.wahl), ['neu', 'neu', 'neu']);
gleich('bei anderem Wert kein Vorschlag', z.offen[0].wahl, '');
const gewaehlt = zuordnen(r.positionen, verpackungen, { '999470|3.5|19': '3' });
gleich('Auswahl wird gebucht', gewaehlt.mengen[3], { voll: 1, leer: 0 });
gleich('Bezeichnungen aus der Rechnung', gewaehlt.namen, {
  1: { nummer: '999010', name: 'Milch-Kiste 6er voll' }, 2: { nummer: '999470', name: 'EuroPool-Kiste' }, 3: { nummer: '999470', name: 'EuroPool-Kiste' }
});
const ifco = { id: 5, nummer: '999480', name: 'IFCO leer', wert: 3.5, mwst: 19 };
const p480 = { nummer: '999480', name: 'IFCO', wert: 3.5, mwst: 19, voll: 4, leer: 2 };
const falsch = zuordnen(r.positionen.concat(p480), [ifco], { '999470|3.5|19': '5' });
gleich('Auswahl wird zur eigenen Menge addiert', falsch.mengen[5], { voll: 5, leer: 2 });
gleich('fremde Nummer benennt nicht um, „leer“ bleibt', falsch.namen[5], { nummer: '999480', name: 'IFCO leer' });
const zwei = verpackungen.concat({ id: 4, nummer: '999010', name: 'Dublette', wert: 2.4, mwst: 7 }, ifco);
const erneut = zuordnen(r.positionen.concat(p480), zwei, {}, { 4: { voll: 1, leer: 0 }, 5: { voll: 5, leer: 2 } });
gleich('schon Gebuchtes löst offene Positionen auf', [erneut.erledigt.map(p => p.ziel.id), erneut.offen.length], [[4, 5], 0]);
const andereMenge = zuordnen(r.positionen.concat(p480), zwei, {}, { 4: { voll: 2, leer: 0 }, 5: { voll: 4, leer: 2 } });
gleich('andere Menge löst nichts auf', [andereMenge.erledigt.length, andereMenge.offen.length], [0, 2]);
const inaktiv = zwei.map(v => v.id === 4 ? { ...v, aktiv: false } : v);
gleich('deaktivierte Dublette stört nicht', zuordnen(r.positionen, inaktiv).mengen[1], { voll: 1, leer: 0 });
gleich('deaktiviert, aber einziger Eintrag zur Nummer', zuordnen(r.positionen, [inaktiv[3]]).mengen[4], { voll: 1, leer: 0 });
process.exit(fehler ? 1 : 0);
