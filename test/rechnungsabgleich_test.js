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

// rechnungsabgleich_test.js --- prueft js/rechnungsabgleich.js, Terra.waren() und js/tabellenrechnung.js in Node, mit erfundenen Rechnungen

const Terra = require('../js/terra.js');
const Tabelle = require('../js/tabellenrechnung.js');
const { vergleichen, passendeLieferscheine, weitereLieferungen, nummerFehlt, rueckfrage, produktText, ausTerra, ausERechnung } = require('../js/rechnungsabgleich.js');

let fehler = 0;
function gleich(was, ist, soll) {
  const ok = JSON.stringify(ist) === JSON.stringify(soll);
  console.log((ok ? 'ok      ' : 'FEHLER  ') + was + (ok ? '' : ': ' + JSON.stringify(ist) + ' statt ' + JSON.stringify(soll)));
  if (!ok)
    ++fehler;
}

let id = 0;
const produkt = (nummer, name, menge, preis, mehr) => ({
  id: ++id, bestell_id: 1, nummer, bestellnummer: '', name, menge, preis, mwst: 7, einheit: 'ST', mass: 1, anzeige: '1 ST', lv_faktor: 1, ...mehr
});
const position = (nummer, name, menge, einheit, preis, mehr) => ({
  nummer, name, menge, einheit, preis, summe: Math.round(menge * preis * 100) / 100, mwst: 7, bemerkung: '', lieferschein: '', ...mehr
});
const kg = { einheit: 'g', mass: 1000, anzeige: '1 kg' };
const eine = (po, pr) => vergleichen([].concat(po), [].concat(pr)).zeilen.map(z => z.gruende.join('; '));

// Terra-PDF, Text so wie von pdf.js:
const text = `
Rechnung: RG99/000001
Kd-Nr.     Auftr.-Nr.    Tour  Lieferdatum       Ext. Belegnr.
12345      67890         1     02.01.26
Art.-Nr.    Hrk.  IK    Artikel                          Herst. Gebinde   Preis Menge  Menge    Menge       Preis
111111     DE    DD    Testmilch 3,5%                   abc    6 FL      1,00      1      1       6 FL     6,00   7
999010                 -PFAND: Milch-Kiste 6er voll            1 KI      2,40             1       1 KI     2,40  P7  N
222222     DE    DD    Testkäse ca.1,6kg                abc  1,6 KG     10,00      1      1    1,75 KG    17,50   7
333333     DE    DD    Testpilze                        abc    1 KG      5,00      1      0         KG            7
                 Pause - Ersatz: 444444 Edelpilze
444444     DE    DD    Edelpilze                        abc    1 KG      6,00             1       1 KG     6,00   7
Zwischensumme (EUR)                                                                                       31,90
7       7,00     29,50     0,00    29,50    2,07   31,57
P7      7,00      2,40     0,00     2,40    0,17    2,57
`;
const waren = Terra.waren(text);
gleich('Terra: Waren ohne Pfand', waren.positionen.map(p => [p.nummer, p.menge, p.einheit, p.preis, p.summe]), [
  ['111111', 6, 'FL', 1, 6], ['222222', 1.75, 'KG', 10, 17.5], ['333333', 0, 'KG', 5, 0], ['444444', 1, 'KG', 6, 6]
]);
gleich('Terra: Waren passen zur Steuertabelle', waren.pruefung.map(p => p.ok), [true]);
gleich('Terra: fehlende Zeile fällt auf', Terra.waren(text.replace(/^222222.*\n/m, '')).pruefung.map(p => p.ok), [false]);

let v = vergleichen(ausTerra(waren).positionen, [
  produkt('111111', 'Testmilch', 6, 1), produkt('222222', 'Testkäse', 1.6, 10, { ...kg, lv_faktor: 5 })
, produkt('333333', 'Testpilze', 1, 5, kg), produkt('555555', 'Brot', 1, 4), produkt('666666', 'nicht geliefert', 0, 4)
]);
gleich('Abweichungen, Ersatz und Fehlendes', v.zeilen.map(z => [z.nummer, z.gruende.join('; ')]), [
  ['111111', ''], ['222222', 'Menge'], ['333333', 'nicht geliefert']
, ['444444', 'nicht in der Bestellung, Ersatz für Testpilze'], ['555555', 'nicht auf der Rechnung']
]);
gleich('Differenzen erklären den Unterschied', Math.round(v.zeilen.map(z => z.differenz).reduce((a, b) => a + b) * 100)
  , Math.round((v.netto[1] - v.netto[0]) * 100));

gleich('kg gegen 500 g', eine(position('1', 'A', 1.5, 'KGM', 4), produkt('1', 'A', 3, 2, { einheit: 'g', mass: 500, anzeige: '500 g' })), ['']);
gleich('Liter gegen Stück', eine(position('1', 'A', 10, 'LT', 1.49), produkt('1', 'A', 10, 1.49)), ['']);
gleich('Gewicht gegen Stück wird benannt', eine(position('1', 'A', 2, 'KG', 10), produkt('1', 'A', 4, 5))
  , ['andere Einheit: Rechnung in kg, Foodsoft in 1 ST, gleicher Betrag']);
gleich('mehrere Nachkommastellen im Preis', eine(position('1', 'A', 1, 'EA', 1.23), produkt('1', 'A', 1, 1.2346)), ['']);
gleich('1 Cent Preisunterschied', eine(position('1', 'A', 1, 'EA', 1.24), produkt('1', 'A', 1, 1.23)), ['Preis']);
gleich('MwSt', eine(position('1', 'A', 1, 'EA', 1, { mwst: 19 }), produkt('1', 'A', 1, 1)), ['MwSt laut Rechnung 19 %, Foodsoft 7 %']);
const kiste = { einheit: 'KI', anzeige: '1 KI', lv_faktor: 8, v_einheit: 'ST', v_mass: 1 };
gleich('andere Stückzahl je Kiste', eine(position('1', 'Salat 12 St', 1, 'KI', 9), produkt('1', 'Salat', 1, 9, kiste))
  , ['laut Rechnung 12 St je 1 KI, Foodsoft 8']);
gleich('gleiche Stückzahl je Kiste', eine(position('1', 'Salat 8 St', 1, 'KI', 9), produkt('1', 'Salat', 1, 9, kiste)), ['']);
gleich('in der Foodsoft auf 0', eine(position('1', 'A', 2, 'EA', 1), produkt('1', 'A', 0, 1)), ['in der Foodsoft nicht geliefert']);
gleich('beide Seiten 0', eine(position('1', 'A', 0, 'EA', 1), produkt('1', 'A', 0, 1)), ['']);
gleich('zwei Zeilen, zwei Bestellungen zusammengezählt'
  , eine([position('1', 'A', 2, 'EA', 1), position('1', 'A', 3, 'EA', 1)], [produkt('1', 'A', 4, 1), produkt('1', 'A', 1, 1)]), ['']);
gleich('ohne Artikelnummer über den Namen', eine(position('7', 'Rote  Bete', 2, 'EA', 1), produkt('', 'Rote Bete', 2, 1)), ['']);
gleich('ohne Artikelnummer über die Bestellnummer', eine(position('7', 'X', 2, 'EA', 1), produkt('', 'Y', 2, 1, { bestellnummer: '7' })), ['']);

const verschieden = vergleichen([position('1', 'A', 2, 'EA', 2.62), position('1', 'A', 4, 'EA', 2.62)]
  , [produkt('1', 'A', 2, 2.62, { bestell_id: 12 }), produkt('1', 'A', 4, 2.66, { bestell_id: 16 })]).zeilen[0];
gleich('zwei Bestellungen: nur die mit falschem Preis', [verschieden.gruende, verschieden.preisFalsch], [['Preis'], [16]]);

const zwei = [position('1', 'A', 2, 'EA', 1, { lieferschein: 'L1' }), position('1', 'A', 3, 'EA', 1, { lieferschein: 'L2' })];
gleich('passender Lieferschein', passendeLieferscheine(zwei, [produkt('1', 'A', 3, 1)]), ['|L2']);
gleich('beide Lieferscheine', passendeLieferscheine(zwei, [produkt('1', 'A', 5, 1)]), ['|L1', '|L2']);

const aktionen = (po, pr) => vergleichen([].concat(po), [].concat(pr)).zeilen[0].aktionen.map(a => [a.art, a.bestell_id, a.wert, a.alt]);
gleich('Übernahme: Preis und Menge, umgerechnet auf 500 g'
  , aktionen(position('1', 'A', 1.5, 'KG', 4), produkt('1', 'A', 2, 1.5, { einheit: 'g', mass: 500, anzeige: '500 g' })), [['preis', 1, 2, 1.5], ['menge', 1, 3, 2]]);
gleich('Übernahme: nicht geliefert', aktionen(position('1', 'A', 0, 'EA', 4), produkt('1', 'A', 2, 4)), [['null', 1, 0, 2]]);
gleich('nicht berechnet: auf 0 nur mit Rückfrage', vergleichen([], [produkt('1', 'A', 2, 4)]).zeilen.map(z => [z.fehlt, z.aktionen.length, z.aktionen[0].art, !!z.aktionen[0].frage]), [[true, 1, 'null', true]]);
gleich('nicht berechnet, zwei Bestellungen: je ein Knopf, nur wo geliefert', vergleichen([], [produkt('1', 'A', 2, 4), produkt('1', 'A', 3, 4, { bestell_id: 2 }), produkt('1', 'A', 0, 4, { bestell_id: 3 })])
  .zeilen[0].aktionen.map(a => [a.bestell_id, a.alt]), [[1, 2], [2, 3]]);
gleich('andere Einheit: keine Übernahme', aktionen(position('1', 'A', 2, 'KG', 10), produkt('1', 'A', 4, 4)), []);
gleich('zwei Preise auf der Rechnung: keine Übernahme'
  , aktionen([position('1', 'A', 1, 'EA', 1), position('1', 'A', 1, 'EA', 2)], produkt('1', 'A', 2, 3)), []);
gleich('zwei Bestellungen: Preis nur für die falsche, Menge gar nicht', aktionen(position('1', 'A', 7, 'EA', 2.62)
  , [produkt('1', 'A', 2, 2.62, { bestell_id: 12 }), produkt('1', 'A', 4, 2.66, { bestell_id: 16 })]), [['preis', 16, 2.62, 2.66]]);
const salat = (preis, name) => vergleichen([position('1', name, 1, 'KI', 17.52)], [produkt('1', 'Salat', 1, preis, kiste)]).zeilen[0].aktionen
  .map(a => [a.text, a.wert, a.stueck || 0]);
gleich('Preis und Stückzahl', salat(17.38, 'Salat 12 St')
  , [['Preis 17.52 und 12 St je 1 KI übernehmen', 17.52, 12], ['nur Preis 17.52 übernehmen', 17.52, 0]]);
gleich('nur Stückzahl', salat(17.52, 'Salat 12 St'), [['12 St je 1 KI übernehmen', 17.52, 12]]);
gleich('nur Preis', salat(17.38, 'Salat 8 St'), [['Preis 17.52 übernehmen', 17.52, 0]]);
gleich('Rückfrage', rueckfrage('R1', vergleichen([position('1', 'Kohl', 5.5, 'KG', 2.45)]
  , [produkt('1', 'Spitzkohl', 6, 2.1, kg), produkt('2', 'Wirsing', 1, 2.89, kg)]).zeilen).split('\n').filter(x => x.startsWith('-')), [
  '- Kohl: 6 kg erhalten, 5.5 kg berechnet; Preis je 1 kg 2.45 €, erwartet 2.10 €', '- Wirsing: 1 kg erhalten, aber nicht berechnet'
]);

const rechnung = {
  art: 'Rechnung', nummer: 'R1', datum: '02.01.2026', zuschlaege: [{ istZuschlag: false, betrag: 1.5 }]
, positionen: [{ artikelnummer: '1', name: 'A', menge: 2, einheit: 'EA', preis: 5, preisBasis: 1, zuschlaege: [{}], satz: 7, summe: 9, lieferschein: '' }]
};
const e = ausERechnung(rechnung, []);
gleich('E-Rechnung: Rabatte', [e.positionen[0].preis, e.zusatz], [4.5, -1.5]);
let abgelehnt = false;
try { ausERechnung({ ...rechnung, art: 'Gutschrift' }, []); } catch (x) { abgelehnt = true; }
gleich('Gutschrift abgelehnt', abgelehnt, true);

// Ersatz aufnehmen
v = vergleichen([position('300', 'Pilze', 0, 'KG', 5, { bemerkung: 'Pause - Ersatz: 400000 Edelpilze' }), position('400000', 'Edelpilze', 1.5, 'KG', 6)]
  , [produkt('300', 'Pilze', 3, 5, { ...kg, bestell_id: 7, id: 70 })]);
gleich('Ersatz: Original und Einheit', v.zeilen.map(z => z.aufnehmen)
  , [null, { ziel: '7_70', nummer: '400000', name: 'Edelpilze', menge: 1.5, liefereinheit: '1000 g', lieferpreis: 6, mwst: 7 }]);
v = vergleichen([position('500', 'Neu', 2, 'KI', 6)], [produkt('300', 'Pilze', 3, 5)]);
gleich('nicht bestellt: Original offen', [v.zeilen[0].aufnehmen.ziel, v.zeilen[0].aufnehmen.liefereinheit], ['', '1 KI']);
v = vergleichen([position('300', 'Pilze', 3, 'ST', 5)], [produkt('300', 'Pilze', 3, 5)]);
gleich('geliefert: nichts aufzunehmen', v.zeilen[0].aufnehmen, null);

// ausgeborgtes Produkt: Artikelnummer 600, bestellt als 601
const geborgt = produkt('600', 'Spinat', 4, 2, { bestellnummer: '601' });
gleich('ausgeborgt: über die Bestellnummer', eine(position('601', 'Spinat TK', 4, 'ST', 2), geborgt), ['']);
v = vergleichen([position('600', 'Spinat', 0, 'ST', 2, { bemerkung: 'Ersatz: 601000 x' }), position('601', 'Spinat TK', 4, 'ST', 2)], [geborgt]);
gleich('ausgeborgt: Original mit 0 und Ersatz in einer Zeile', v.zeilen.map(z => [z.gleich, z.rechnungsname, z.menge]), [[true, 'Spinat TK', [4, 4]]]);
gleich('Nummer gehört einem gelieferten Produkt: das hat Vorrang'
  , vergleichen([position('601', 'Anderes', 1, 'ST', 9)], [geborgt, produkt('601', 'Anderes', 1, 9)]).zeilen.map(z => z.name), ['Anderes', 'Spinat']);
gleich('... nicht geliefertes nicht'
  , vergleichen([position('601', 'Anderes', 4, 'ST', 2)], [geborgt, produkt('601', 'Anderes', 0, 9)]).zeilen.map(z => z.name), ['Spinat']);

// Sammelrechnung: Lieferung zum uebrigen Lieferschein suchen
const pos2 = (nr, menge, schein) => position(nr, 'P' + nr, menge, 'EA', 2, { lieferschein: schein, rechnung: 'R1' });
const lieferung = (id, tag, produkte, mehr) => ({ abrechnung_id: id, namen: ['B' + id], lieferungen: [tag], abgerechnet: false, rechnungsnummer: '', produkte, ...mehr });
const sammel = (positionen, andere) => weitereLieferungen(positionen, andere, { R1: '20.01.2026' }).map(t => [t.andere.abrechnung_id, t.scheine, t.abweichungen]);
const gut = [produkt('1', 'P1', 5, 2), produkt('2', 'P2', 5, 2)], maessig = [produkt('1', 'P1', 2, 2), produkt('2', 'P2', 5, 2)], falsch = [produkt('3', 'P3', 5, 2)];
const l1 = [pos2('1', 5, 'L1'), pos2('2', 5, 'L1')];
gleich('beste Lieferung', sammel(l1, [lieferung(1, '2026-01-02', maessig), lieferung(2, '2026-01-09', gut), lieferung(3, '2026-01-16', falsch)]), [[2, ['R1|L1'], 0]]);
gleich('mäßig passend: nur wenn noch nicht abgerechnet', [false, true].map(abgerechnet => sammel(l1, [lieferung(1, '2026-01-02', maessig, { abgerechnet })]).length), [1, 0]);
gleich('gut passend: auch abgerechnet', sammel(l1, [lieferung(2, '2026-01-09', gut, { abgerechnet: true })]).length, 1);
gleich('Lieferung nach der Rechnung oder lange davor', sammel(l1, [lieferung(1, '2026-01-30', gut), lieferung(2, '2025-11-01', gut)]), []);
gleich('nichts passt', sammel(l1, [lieferung(1, '2026-01-02', falsch)]), []);
gleich('drei Lieferungen auf einer Rechnung', sammel(l1.concat([pos2('3', 5, 'L2')]), [lieferung(1, '2026-01-02', falsch), lieferung(2, '2026-01-09', gut)]), [[1, ['R1|L2'], 0], [2, ['R1|L1'], 0]]);
gleich('schon zusammengefasste Lieferungen als Ganzes', sammel(l1.concat([pos2('3', 5, 'L2')]), [lieferung(1, '2026-01-02', gut.concat(falsch))]), [[1, ['R1|L1', 'R1|L2'], 0]]);
gleich('Rechnungsnummer fehlt', [['R1'], ['R1 vom 2.1.26'], ['R1', ''], ['R12'], ['Lieferschein'], ['R1, R2']].map(e => nummerFehlt(['R1'], e)), [false, false, true, true, true, false]);
gleich('eine von zwei fehlt', nummerFehlt(['R1', 'R2'], ['R1']), true);
// einfache Tabelle ohne Artikelnummern, Text so wie von pdf.js:
const tabelle = `Sheet1
Testhof                                          Musterdorf, den                      3.01.26
Steuer-Nr. 000/000/00000
Rechnung Nr.                       26-1-7      Lieferung vom 2.01.26
Menge              Produkt                              Einzelpreis €/kg     Summe €
8 kg               Zwiebeln                                      2,35            18,80 €
5,5 kg             Weisskohl                                     2,45            13,48 €
20 kg              Kartoffeln „Berta“ fk                         1,89            37,80 €
4 St               Kohlrabi                                      1,60             6,40 €
3 kg               Sellerie                                      2,10             6,30 €
600 kg             Futterrüben                                   2,00         1.200,00 €
alles Bio
Gesamt:                      1.282,78 €
Zzgl.7% Ust                     89,79 €
Endsumme:                    1.372,57 €
Bitte innerhalb von 14 Tagen überweisen.
`;
const t = Tabelle.waren(tabelle);
gleich('Tabelle erkannt, Terra nicht', [Tabelle.passt(tabelle), Tabelle.passt(text)], [true, false]);
gleich('Tabelle: Kopf', [t.nummer, t.datum, t.pruefung[0].mwst, t.pruefung[0].ok, t.hinweise], ['26-1-7', '2026-01-03', 7, true, []]);
gleich('Tabelle: Positionen', t.positionen.map(p => [p.name, p.menge, p.einheit, p.preis, p.summe]), [
  ['Zwiebeln', 8, 'KG', 2.35, 18.8], ['Weisskohl', 5.5, 'KG', 2.45, 13.48], ['Kartoffeln „Berta“ fk', 20, 'KG', 1.89, 37.8]
, ['Kohlrabi', 4, 'ST', 1.6, 6.4], ['Sellerie', 3, 'KG', 2.1, 6.3], ['Futterrüben', 600, 'KG', 2, 1200]
]);
const verlesen = Tabelle.waren(tabelle.replace(/8 kg .*\n/, '8 kg Zwiebeln 18,80 €\n'));
gleich('Tabelle: nicht erkannte Zeile fällt zweifach auf', [verlesen.hinweise.length, verlesen.pruefung[0].ok, ausTerra(verlesen).hinweise.length], [1, false, 2]);
gleich('Tabelle: falsch gerechnet', Tabelle.waren(tabelle.replace('18,80', '19,80')).hinweise.length, 1);

const hof = [
  produkt('', 'Zwiebeln gelb', 8, 2.35, kg), produkt('', 'Zwiebeln rot', 0, 2.9, kg), produkt('', 'Lauchzwiebeln', 2, 1.5)
, produkt('', 'Weißkohl', 5.5, 2.45, kg), produkt('120', 'Kartoffel "Berta" fk', 2, 18.9, { einheit: 'g', mass: 10000, anzeige: '10 kg' })
, produkt('', 'Kartoffel "Anna" fk', 0, 1.89, kg), produkt('200', 'Kohlrabi', 4, 1.6)
, produkt('', 'Knollensellerie', 3, 2.1, kg), produkt('', 'Sellerie (mit Grün)', 0, 1.95)
];
const weitere = [{ id: 901, name: 'Futterrüben', einheit: 'g', mass: 1000, preis: 2 }];
const zuordnung = (positionen, produkte, namen) => {
  const r = [];
  vergleichen(positionen, produkte, namen).namen.forEach(e => r.push([e.position.name, e.art, (produkte.concat(weitere).find(p => p.id === e.id) || {}).name || '']));
  return r;
};
gleich('Namen zugeordnet', zuordnung(t.positionen, hof, { weitere }), [
  ['Zwiebeln', 'aehnlich', 'Zwiebeln gelb'], ['Weisskohl', 'gleich', 'Weißkohl'], ['Kartoffeln „Berta“ fk', 'aehnlich', 'Kartoffel "Berta" fk']
, ['Kohlrabi', 'gleich', 'Kohlrabi'], ['Sellerie', 'aehnlich', 'Knollensellerie'], ['Futterrüben', 'gleich', 'Futterrüben']
]);
gleich('nur nicht Bestelltes und Vergessenes weichen ab', vergleichen(t.positionen, hof, { weitere }).zeilen.filter(z => !z.gleich).map(z => [z.name, z.gruende[0], z.aufnehmen && z.aufnehmen.name])
  , [['Futterrüben', 'nicht in der Bestellung', 'Futterrüben'], ['Lauchzwiebeln', 'nicht auf der Rechnung', null]]);
const zwiebel = position('', 'Zwiebeln', 3, 'KG', 2), rot = position('', 'Zwiebeln rot', 1, 'KG', 2);
const beide = [produkt('', 'Zwiebeln gelb', 3, 2, kg), produkt('', 'Zwiebeln rot', 1, 2, kg)];
gleich('mehrdeutig: nichts geraten', zuordnung([zwiebel], beide), [['Zwiebeln', '', '']]);
gleich('gleicher Name geht vor', zuordnung([zwiebel, rot], beide), [['Zwiebeln', 'aehnlich', 'Zwiebeln gelb'], ['Zwiebeln rot', 'gleich', 'Zwiebeln rot']]);
gleich('gemerkt', zuordnung([zwiebel], beide, { gemerkt: { 'zwiebeln|g': beide[1].id } }), [['Zwiebeln', 'gemerkt', 'Zwiebeln rot']]);
gleich('gemerkt: nicht bestellt', zuordnung([zwiebel], beide, { weitere, gemerkt: { 'zwiebeln|g': 901 } }), [['Zwiebeln', 'gemerkt', 'Futterrüben']]);
gleich('gemerktes Produkt gibt es nicht mehr', zuordnung([zwiebel, rot], beide, { gemerkt: { 'zwiebeln|g': 999 } })[0], ['Zwiebeln', 'aehnlich', 'Zwiebeln gelb']);
gleich('keins davon', vergleichen([zwiebel], beide, { gemerkt: { 'zwiebeln|g': 0 } }).zeilen.map(z => [z.name, z.gruende[0]]), [
  ['Zwiebeln', 'nicht in der Bestellung'], ['Zwiebeln gelb', 'nicht auf der Rechnung'], ['Zwiebeln rot', 'nicht auf der Rechnung']]);
const zehn = { einheit: 'g', mass: 10000 }, inKg = position('', 'x', 1, 'KG', 1);
gleich('Auswahltext', [
  produktText([produkt('', 'Kartoffel', 4, 18.9, zehn)], inKg), produktText([produkt('', 'Rübe', 3, 2.1, kg)], inKg)
, produktText([produkt('', 'Pilze', 3, 2, { einheit: 'g', mass: 250 })], inKg), produktText([produkt('', 'Kohlrabi', 4, 1.6)], inKg)
, produktText([produkt('', 'Rübe', 3, 2.1, kg), produkt('', 'Rübe', 2, 2.1, kg)], inKg), produktText([weitere[0]], inKg)
], [
  'Kartoffel: 1.89 / kg (18.90 / 10 kg), Liefermenge 40 kg', 'Rübe: 2.10 / kg, Liefermenge 3 kg'
, 'Pilze: 8.00 / kg (2.00 / 250 g), Liefermenge 0.75 kg', 'Kohlrabi: 1.60 / ST, Liefermenge 4 ST'
, 'Rübe: 2.10 / kg, Liefermenge 5 kg', 'Futterrüben: 2.00 / kg'
]);
gleich('kg und Stück nicht verwechselt', zuordnung([position('', 'Rote Bete', 1, 'KG', 2)], [produkt('', 'Rote Bete im Bund', 1, 2)]), [['Rote Bete', '', '']]);

process.exit(fehler ? 1 : 0);
