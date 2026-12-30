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

// verteilliste_test.js --- prueft Deutung und Summenkontrolle aus js/verteilliste.js in Node

const fs = require('fs');
const path = require('path');
const quelle = fs.readFileSync(path.join(__dirname, '../js/verteilliste.js'), 'utf8');
const { deuten, auffaellig, rest, basar, basartext, toleranz, vorschlag, fragen } = new Function(quelle
  + '\nreturn { deuten: verteilmenge_deuten, auffaellig: verteilmenge_auffaellig, rest: verteilrest_text, basar: verteilrest_basar, basartext: verteilbasar_text, toleranz: verteilrest_toleranz, vorschlag: verteilnotiz_vorschlag, fragen: verteilfragen_text };')();

let fehler = 0;
function gleich(was, ist, soll) {
  const ok = JSON.stringify(ist) === JSON.stringify(soll);
  console.log((ok ? 'ok      ' : 'FEHLER  ') + was + ': ' + JSON.stringify(ist) + (ok ? '' : ' statt ' + JSON.stringify(soll)));
  if (!ok) ++fehler;
}
const menge = (...a) => { const e = deuten(...a); return e && e.menge; };

gleich('kg mit Komma', deuten('1,97', 'g', 2000), { menge: 1970, umgerechnet: true });
gleich('kg wie auf der Waage', menge('2,000', 'g', 2000), 2000);
gleich('kg mit Punkt', menge('0.47', 'g', 500), 470);
gleich('Gramm bleiben', deuten('1970', 'g', 2000), { menge: 1970, umgerechnet: false });
gleich('krumme Gramm bleiben', menge('99,9', 'g', 99.99), 99.9);
gleich('kg ohne bekannte Menge', menge('1,5', 'g', 0), 1500);
gleich('krumme Gramm ohne bekannte Menge', menge('333,3', 'g', undefined), 333.3);
gleich('negativer Müll', menge('-0,25', 'g', 0), -250);
gleich('Stück nicht umrechnen', menge('0,5', 'ST', 1), 0.5);
gleich('nichts', menge('0,0', 'g', 500), 0);
gleich('leer', deuten('', 'g', 500), null);
gleich('keine Zahl', deuten('12x', 'g', 500), null);
gleich('zwei Kommas', deuten('1,2,3', 'g', 500), null);

gleich('Ziffer vergessen', auffaellig(250, 2500), true);
gleich('Wiegedifferenz', auffaellig(2480, 2500), false);
gleich('nichts bekommen', auffaellig(0, 2500), false);
gleich('nichts erwartet', auffaellig(500, 0), false);

gleich('Summe stimmt', rest(0.0001, 1000, 0, 'g'), 'Summe stimmt.');
gleich('Rest', rest(230, 10000, 0, 'g'), '230 g (2.3 %) übrig, bleibt im Basar.');
gleich('zu viel', rest(-230, 10000, 0, 'g'), '230 g (2.3 %) mehr verteilt als geliefert.');
gleich('Basarkauf', rest(-1, 4, 2, 'ST'), '1 ST (25.0 %) mehr verteilt als geliefert. Darin 2 ST schon im Basar gekauft.');
gleich('ohne Lieferung', rest(-1, 0, 0, 'ST'), '1 ST mehr verteilt als geliefert.');
gleich('Basar hat bestellt', [basar(500, 500, 0), rest(500, 3000, 0, 'g', 500)], [500, '500 g für den Basar (hat bestellt). Summe stimmt.']);
gleich('und mehr ist übrig', [basar(600, 500, 0), rest(600, 3000, 0, 'g', 500)],
  [500, '500 g für den Basar (hat bestellt). 100 g (3.3 %) übrig, bleibt im Basar.']);
gleich('schon aus dem Basar gekauft', basar(100, 500, 400), 100);
gleich('Basar bekommt nichts bei Fehlmenge', basar(-50, 500, 0), 0);
gleich('mehr im Basar als berechnet', basartext(376, 310, 3000, 'g'),
  'Basar 376 statt rechnerisch 310 g: 66 g (2.2 %) mehr verteilt als geliefert.');
gleich('weniger im Basar', basartext(300, 310, 3000, 'g'), 'Basar 300 statt rechnerisch 310 g: 10 g (0.3 %) fehlen.');
gleich('Rundungsrest', rest(-1, 13500, 0, 'g', 0, toleranz(1500, 8)), 'Summe stimmt.');
gleich('mehr als Rundung', rest(-10, 13500, 0, 'g', 0, toleranz(1500, 8)), '10 g (0.1 %) mehr verteilt als geliefert.');
gleich('ein Stück ist nie Rundung', rest(1, 4, 0, 'ST', 0, toleranz(1, 40)), '1 ST (25.0 %) übrig, bleibt im Basar.');
gleich('Rundung der Datenbank nicht zeigen', rest(100.02, 300, 0, 'g', 0, 0.05), '100 g (33.3 %) übrig, bleibt im Basar.');
gleich('Notiz beginnt mit der Zeile', vorschlag('', '\n2 Gruppe 2 '), '2 Gruppe 2: ');
gleich('Beschriftung mit Doppelpunkt', vorschlag('', 'Müll:'), 'Müll: ');
gleich('zweite Frage', vorschlag('2 Gruppe 2: 3 oder 9?', '3 Gruppe 3'), '2 Gruppe 2: 3 oder 9?; 3 Gruppe 3: ');
gleich('Gruppe 1 ist nicht Gruppe 11', vorschlag('11 Süd: 3 oder 9?', '1 Süd'), '11 Süd: 3 oder 9?; 1 Süd: ');
gleich('Strichpunkt am Ende', vorschlag('allgemein; ', '1 Süd'), 'allgemein; 1 Süd: ');
gleich('Zeile schon genannt', vorschlag('2 Gruppe 2: 3 oder 9?', '2 Gruppe 2'), '2 Gruppe 2: 3 oder 9?');
gleich('Fragen als Text', fragen('Testhof', [{ name: 'Möhren', stand: { notiz: '3 oder 9?' } }, { name: 'Kohl', stand: { notiz: '' } }]),
  'Offene Fragen zur Verteilung „Testhof“:\n- Möhren: 3 oder 9?\n- Kohl');
process.exit(fehler ? 1 : 0);
