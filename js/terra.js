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

// terra.js --- Text von Terra-Rechnungen (PDF) in Positionen zerlegen und Pfand auswerten
//
// Uebernommen aus dem Projekt "Terra-Pfandrechner" (dort web/core.js). Laeuft in js/terra_worker.js und in Node (Test), nicht
// direkt auf der Seite: Prototype 1.7 ersetzt dort filter(), reduce() u. a.

const Terra = (() => {
  const NUM = "-?\\d{1,3}(?:\\.\\d{3})*(?:,\\d+)?|-?\\d+(?:,\\d+)?";
  const TAIL_RE = new RegExp(
    `\\s+(?<geb_qty>${NUM})\\s+(?<geb_unit>[A-Za-z]{1,3})` +
    `\\s+(?<price>${NUM})` +
    `(?<qtys>(?:\\s+(?:${NUM}))*)` +
    `\\s+(?<unit>[A-Za-z]{1,3})` +
    `(?:\\s+(?<total>-?[\\d.]+,\\d\\d))?` +
    `\\s+(?<mwst>P?\\d{1,2})(?:\\s+(?<n>N))?\\s*$`);
  const BARE_RE = /\s+(?<unit>[A-Za-z]{1,3})\s+(?<mwst>P?\d{1,2})(?:\s+N)?\s*$/;
  const ITEM_RE = /^\s*(?<art>\d{5,8})\s+(?<rest>.*)$/;
  const ARTNR_ONLY_RE = /^\s*(\d{5,8})(\s+[A-Z]{2,3})?\s*$/;
  const PREFIX_RE = /^(?:(?<hrk>REG|EU|[A-Z]{2})(?=\s|[A-Z0-9%#]{2}\s)\s*)?(?:(?<ik>[A-Z0-9%#]{2})\s+)?(?<rest>.*)$/;
  const REF_RE = /\s+(\d{2}\.\d{3}\.\d{3})\s*$/;
  const HERST_RE = /^(.*\S)\s+([A-Za-zÄÖÜäöü]{2,3})$/;
  const VAT_RE = new RegExp(`^(P?\\d{1,2})\\s+(\\d+,\\d\\d)\\s+(${NUM})\\s+(${NUM})\\s+(${NUM})\\s+(${NUM})\\s+(${NUM})\\s*$`);

  const r2 = x => Math.round((x + Number.EPSILON * Math.sign(x)) * 100) / 100;
  const deNum = s => (s == null || s === "") ? null : parseFloat(s.replace(/\./g, "").replace(",", "."));
  const squeeze = s => s.replace(/\s{2,}/g, " ").trim();

  // ---- PDF -> Text wie "pdftotext -layout": Seiten durch \f getrennt
  async function pdfToText(pdfjs, data) {
    const doc = await pdfjs.getDocument({ data, isEvalSupported: false, disableFontFace: true, verbosity: 0 }).promise;
    const pages = [];
    for (let p = 1; p <= doc.numPages; p++) {
      const tc = await (await doc.getPage(p)).getTextContent();
      const lines = [];
      for (const it of tc.items) {
        if (it.str === "" && !it.width) continue;
        const y = it.transform[5];
        let line = lines.find(l => Math.abs(l.y - y) < 2);
        if (!line) lines.push(line = { y, items: [] });
        line.items.push({ x: it.transform[4], w: it.width, s: it.str });
      }
      lines.sort((a, b) => b.y - a.y);
      pages.push(lines.map(l => {
        l.items.sort((a, b) => a.x - b.x);
        let out = "", end = null;
        for (const it of l.items) {
          if (end !== null && it.x - end > 1.5) out += " ".repeat(Math.max(1, Math.round((it.x - end) / 2.5)));
          if (/^\s+$/.test(it.s)) out += " ".repeat(Math.max(1, Math.round(it.w / 2.5)));
          else out += it.s;
          end = it.x + it.w;
        }
        return out.replace(/\s+$/, "");
      }).join("\n"));
    }
    return pages.join("\f");
  }

  function parseHeader(text) {
    let m = text.match(/Rechnung:\s*(RG\S+)/);
    const rg = m ? m[1] : "?";
    m = text.match(/Kd-Nr\..*Lieferdatum.*\n\s*\d+\s+\S+\s+\d+\s+(\d\d\.\d\d\.\d\d)/) || text.match(/Belegdatum\s+(\d\d\.\d\d\.\d\d)/);
    let datum = null;
    if (m) { const [d, mo, y] = m[1].split("."); datum = `20${y}-${mo}-${d}`; }
    return [rg, datum];
  }

  function splitQtys(qtys, hasTotal) {
    const nums = qtys.split(/\s+/).filter(Boolean).map(deNum);
    let best = null, lief = null, ges = null;
    if (nums.length >= 3) [best, lief, ges] = nums.slice(-3);
    else if (nums.length === 2) {
      // "1 0 ST" (bestellt, nicht geliefert) vs. "1 6 KG" (geliefert, Gesamtmenge)
      if (nums[1] === 0 && !hasTotal) [best, lief] = nums; else [lief, ges] = nums;
    } else if (nums.length === 1) lief = nums[0];
    return [best, lief, ges];
  }

  function parseMiddle(text, pfandHint) {
    text = text.trim();
    let ref = "";
    const m = (" " + text).match(REF_RE);
    if (m) { ref = m[1]; text = (" " + text).slice(0, m.index).trim(); }
    if (text.toUpperCase().startsWith("PFAND-GUTSCHRIFTEN")) return ["", "", squeeze(text), "", ref, false];
    const isPfand = pfandHint || text.toUpperCase().includes("PFAND");
    let hrk, ik, rest, herst = "";
    if (isPfand) {
      const m2 = text.match(/^(?:(REG|EU|[A-Z]{2})\s+)?(.*)$/);
      hrk = m2[1] || ""; ik = ""; rest = m2[2];
    } else {
      const g = text.match(PREFIX_RE).groups;
      hrk = g.hrk || ""; ik = g.ik || ""; rest = g.rest;
      const h = rest.match(HERST_RE);
      if (h) { rest = h[1]; herst = h[2]; }
    }
    return [hrk, ik, squeeze(rest), herst, ref, isPfand];
  }

  function parseText(text, warn = () => {}) {
    const [rg, datum] = parseHeader(text);
    const rows = [], vat = [];
    let lastProduct = null, pendingArt = null;
    text.split("\f").forEach((page, idx) => {
      const pageNo = idx + 1;
      let inTable = false;
      for (const raw of page.split("\n")) {
        let line = raw.replace(/\s+$/, "");
        if (/^\s*Art\.-Nr\.\s+Hrk/.test(line)) { inTable = true; continue; }
        if (!inTable) continue;
        if (/Zwischensumme \(EUR\)/.test(line) || /^\s*(Commerzbank|Geschäftsführung)/.test(line)) { inTable = false; continue; }
        if (!line.trim() || line.includes("Übertrag")) continue;

        let m = line.match(ARTNR_ONLY_RE);
        if (m) { pendingArt = (m[1] + (m[2] || "")).trim(); continue; }
        if (pendingArt && !ITEM_RE.test(line)) { line = pendingArt + " " + line.trim(); pendingArt = null; }

        m = line.match(ITEM_RE);
        const tail = m ? line.match(TAIL_RE) : null;
        if (m && tail) {
          const t = tail.groups;
          const restStart = line.length - m.groups.rest.length;
          const middle = line.slice(restStart, tail.index);
          const [hrk, ik, name, herst, ref, isPfand] = parseMiddle(middle, t.mwst.startsWith("P"));
          const [best, lief, ges] = splitQtys(t.qtys || "", t.total != null);
          const row = {
            "Rechnung": rg, "Lieferdatum": datum, "Seite": pageNo, "Art.-Nr.": m.groups.art,
            "Herkunft": hrk, "IK": ik, "Artikel": name, "Hersteller": herst,
            "Pfand": isPfand ? "ja" : "", "Pfand-Art": "", "Pfand zu Artikel": "", "Gutschrift-Beleg": ref,
            "Gebinde": deNum(t.geb_qty), "Gebinde-Einheit": t.geb_unit, "Einzelpreis": deNum(t.price),
            "Best. Menge": best, "Lief. Menge": lief, "Gesamtmenge": ges, "Einheit": t.unit,
            "Gesamtpreis": deNum(t.total), "MwSt": t.mwst, "Bemerkung": "",
          };
          if (isPfand) {
            const sign = (ges != null ? ges : lief) || 0;
            row["Pfand-Art"] = sign < 0 || ref ? "gutgeschrieben" : "berechnet";
            if (lastProduct && !ref && !lastProduct._pfandDone) {
              row["Pfand zu Artikel"] = `${lastProduct["Art.-Nr."]} ${lastProduct["Artikel"]}`;
              lastProduct._pfandDone = true;
            }
          } else if (name.startsWith("PFAND-GUTSCHRIFTEN")) {
            row["Bemerkung"] = "Kopfzeile Pfandrückgabe";
            lastProduct = null;
          } else lastProduct = row;
          rows.push(row);
          continue;
        }

        const bare = m ? line.match(BARE_RE) : null;
        if (m && bare) {
          const restStart = line.length - m.groups.rest.length;
          rows.push({
            "Rechnung": rg, "Lieferdatum": datum, "Seite": pageNo, "Art.-Nr.": m.groups.art,
            "Artikel": squeeze(line.slice(restStart, bare.index)), "Pfand": "",
            "Einheit": bare.groups.unit, "MwSt": bare.groups.mwst, "Bemerkung": "Infozeile ohne Betrag",
          });
          lastProduct = null;
          continue;
        }

        const note = line.trim();
        if (/^\d+ x /.test(note)) continue; // Wiederholung der Gebindeangabe
        if (lastProduct) lastProduct["Bemerkung"] = (lastProduct["Bemerkung"] ? lastProduct["Bemerkung"] + " / " : "") + note;
        else warn(`Seite ${pageNo}: nicht erkannt: ${note}`);
      }
    });
    for (const line of text.split(/\n|\f/)) {
      const mv = line.trim().match(VAT_RE);
      if (mv) vat.push([mv[1], deNum(mv[3]), deNum(mv[7])]);
    }
    const mz = text.match(new RegExp("Zwischensumme \\(EUR\\)\\s+(" + NUM + ")"));
    rows.forEach(r => delete r._pfandDone);
    return { rg, datum, rows, vat, netto: mz ? deNum(mz[1]) : null };
  }

  // Pfand je Artikelnummer, Wert und MwSt zusammenfassen und je MwSt-Satz gegen die Tabelle auf der Rechnung pruefen.
  // Gerechnet wird mit Menge mal Wert, denn genau das bucht der Pfandzettel.
  function pfand(inv) {
    const gruppen = new Map(), gelesen = {}, laut = {};
    for (const r of inv.rows) {
      if (!r["Pfand"]) continue;
      const satz = r["MwSt"].replace("P", "");
      // manche Zeilen nennen nur die Liefermenge
      const menge = (r["Gesamtmenge"] != null ? r["Gesamtmenge"] : r["Lief. Menge"]) || 0;
      const wert = r["Einzelpreis"] || 0;
      gelesen[satz] = (gelesen[satz] || 0) + menge * wert;
      if (!menge || !wert) continue; // z. B. Kommissionier-Karton, 0,00 EUR
      const key = [r["Art.-Nr."], wert, satz].join("|");
      if (!gruppen.has(key))
        gruppen.set(key, { nummer: r["Art.-Nr."], name: r["Artikel"].replace(/^-?PFAND:\s*/i, ""), wert, mwst: +satz, voll: 0, leer: 0 });
      if (menge > 0) gruppen.get(key).voll += menge;
      else gruppen.get(key).leer -= menge;
    }
    for (const [k, netto] of inv.vat)
      if (k.startsWith("P")) laut[k.slice(1)] = (laut[k.slice(1)] || 0) + netto;
    const pruefung = [...new Set([...Object.keys(gelesen), ...Object.keys(laut)])].sort().map(k => {
      const g = r2(gelesen[k] || 0), l = r2(laut[k] || 0);
      return { mwst: +k, gelesen: g, laut: l, ok: Math.abs(g - l) < 0.005 };
    });
    return { positionen: [...gruppen.values()], pruefung };
  }

  function auswerten(text) {
    const inv = parseText(text);
    return { nummer: inv.rg, datum: inv.datum, zeilen: inv.rows.length, ...pfand(inv) };
  }

  // Warenpositionen ohne Pfand, je MwSt-Satz gegen die Tabelle auf der Rechnung geprueft.
  // menge und preis gelten je einheit; menge 0: nicht geliefert
  function waren(text) {
    const inv = parseText(text), gelesen = {}, laut = {};
    const positionen = [];
    for (const r of inv.rows) {
      if (r["Pfand"] || r["Artikel"].startsWith("PFAND-GUTSCHRIFTEN") || r["Einzelpreis"] == null) continue;
      const menge = (r["Gesamtmenge"] != null ? r["Gesamtmenge"] : r["Lief. Menge"]) || 0;
      gelesen[r["MwSt"]] = (gelesen[r["MwSt"]] || 0) + (r["Gesamtpreis"] || 0);
      positionen.push({
        nummer: r["Art.-Nr."], name: r["Artikel"], menge, einheit: r["Einheit"], preis: r["Einzelpreis"], summe: r["Gesamtpreis"] || 0
      , mwst: +r["MwSt"], bemerkung: r["Bemerkung"], lieferschein: "" });
    }
    for (const [k, netto] of inv.vat)
      if (!k.startsWith("P")) laut[k] = (laut[k] || 0) + netto;
    const pruefung = [...new Set([...Object.keys(gelesen), ...Object.keys(laut)])].sort().map(k => {
      const g = r2(gelesen[k] || 0), l = r2(laut[k] || 0);
      return { mwst: +k, gelesen: g, laut: l, ok: Math.abs(g - l) < 0.005 };
    });
    return { nummer: inv.rg, datum: inv.datum, positionen, pruefung };
  }

  return { pdfToText, parseText, auswerten, waren };
})();
if (typeof module !== "undefined") module.exports = Terra; else globalThis.Terra = Terra;
