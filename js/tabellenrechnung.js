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

// tabellenrechnung.js --- einfache Rechnungen aus der Tabellenkalkulation (PDF) lesen: Menge, Produkt, Einzelpreis, Summe
//
// So schreiben kleine Höfe ihre Rechnungen: keine Artikelnummern, Nettopreise, ein Steuersatz. Der Text kommt von Terra.pdfToText(),
// zugeordnet wird in js/rechnungsabgleich.js über die Namen. Laeuft in js/terra_worker.js und in Node (Test), nicht direkt auf
// der Seite: Prototype 1.7 ersetzt dort filter(), reduce() u. a.

const Tabellenrechnung = (() => {
  const ZAHL = "-?\\d{1,3}(?:\\.\\d{3})+(?:,\\d+)?|-?\\d+(?:,\\d+)?";
  const KOPF_RE = /^\s*Menge\s+Produkt\s+Einzelpreis\b.*\bSumme\b/i;
  const POSITION_RE = new RegExp(`^\\s*(${ZAHL})\\s*([A-Za-zÄÖÜäöü]+)\\.?\\s+(\\S.*?)\\s+(${ZAHL})\\s*€?\\s+(${ZAHL})\\s*€?\\s*$`);
  const GESAMT_RE = new RegExp(`^\\s*Gesamt:?\\s+(${ZAHL})\\s*€?\\s*$`, "im");
  const STEUER_RE = new RegExp(`^\\s*zzgl\\.?\\s*(\\d+(?:,\\d+)?)\\s*%\\s*(?:Ust|USt|MwSt)\\.?:?\\s+(${ZAHL})\\s*€?\\s*$`, "im");
  const DATUM = "(\\d{1,2})\\.(\\d{1,2})\\.(\\d{4}|\\d{2})(?!\\d)";

  const deNum = s => parseFloat(s.replace(/\./g, "").replace(",", "."));
  const r2 = x => Math.round((x + Number.EPSILON * Math.sign(x)) * 100) / 100;

  function datum(text, davor) {
    const m = text.match(new RegExp(davor + "\\s+" + DATUM));
    return m ? `${m[3].length === 2 ? "20" : ""}${m[3]}-${m[2].padStart(2, "0")}-${m[1].padStart(2, "0")}` : null;
  }

  const passt = text => text.split(/\n|\f/).some(z => KOPF_RE.test(z));

  // Ergebnis wie Terra.waren(), dazu hinweise: [ Text ]
  function waren(text) {
    const nummer = text.match(/Rechnung\s*(?:Nr|Nummer)\.?:?\s+(\S+)/i);
    if (!nummer)
      throw new Error("keine Rechnungsnummer gefunden");
    const steuer = text.match(STEUER_RE), gesamt = text.match(GESAMT_RE);
    const mwst = steuer ? deNum(steuer[1]) : 7;
    const positionen = [], hinweise = [];
    let inTabelle = false, gelesen = 0;
    for (const zeile of text.split(/\n|\f/)) {
      if (KOPF_RE.test(zeile)) { inTabelle = true; continue; }
      if (GESAMT_RE.test(zeile)) inTabelle = false;
      if (!inTabelle || !zeile.trim()) continue;
      const m = zeile.match(POSITION_RE);
      if (!m) {
        // Bemerkungen wie "alles Bio" sind harmlos, mit Ziffern kann es eine Position sein
        if (/\d/.test(zeile)) hinweise.push("Zeile nicht erkannt: " + zeile.trim().replace(/\s+/g, " "));
        continue;
      }
      const menge = deNum(m[1]), preis = deNum(m[4]), summe = deNum(m[5]), name = m[3].replace(/\s+/g, " ");
      // von Hand geschrieben: einen Cent Rundung durchgehen lassen
      if (Math.abs(menge * preis - summe) > 0.0101)
        hinweise.push(`${name}: ${menge} × ${preis.toFixed(2)} ergibt ${r2(menge * preis).toFixed(2)} €, laut Rechnung ${summe.toFixed(2)} €.`);
      gelesen += summe;
      positionen.push({ nummer: "", name, menge, einheit: m[2].toUpperCase(), preis, summe, mwst, bemerkung: "", lieferschein: "" });
    }
    if (!steuer) hinweise.push("Kein Steuersatz gefunden, gerechnet wird mit 7 % auf Nettopreise.");
    const laut = gesamt ? deNum(gesamt[1]) : 0;
    // Summen aus der Tabellenkalkulation sind aus ungerundeten Betraegen addiert, je Zeile bis zu einem halben Cent
    const ok = Math.abs(gelesen - laut) < 0.005 * positionen.length + 0.001;
    if (steuer && gesamt && Math.abs(laut * mwst / 100 - deNum(steuer[2])) > 0.0101)
      hinweise.push(`${mwst} % von ${laut.toFixed(2)} € sind ${r2(laut * mwst / 100).toFixed(2)} €, laut Rechnung ${deNum(steuer[2]).toFixed(2)} €.`);
    return { nummer: nummer[1], datum: datum(text, "\\bden") || datum(text, "Lieferung vom"), positionen, hinweise
           , pruefung: [{ mwst, gelesen: r2(gelesen), laut, ok }] };
  }

  return { passt, waren };
})();
if (typeof module !== "undefined") module.exports = Tabellenrechnung; else globalThis.Tabellenrechnung = Tabellenrechnung;
