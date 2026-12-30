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

// erechnung.js --- elektronische Rechnungen im Format CII (XRechnung, ZUGFeRD) lesen, nachrechnen und anzeigen
//
// Laeuft vollstaendig im Browser, die Datei wird nicht uebertragen. Verwendet von windows/erechnung.php.
//
// Prototype 1.7 ersetzt Array.from(), reduce(), filter() u. a. durch eigene Fassungen: Array.from() und reduce() hier nicht
// benutzen, und bei filter() usw. nur die ersten beiden Parameter (Wert, Index).

var ERechnung = (function() {
  'use strict';

  const ARTEN = {
    326: 'Teilrechnung', 380: 'Rechnung', 381: 'Gutschrift', 384: 'Rechnungskorrektur', 386: 'Vorauszahlungsrechnung'
  , 389: 'Gutschrift im Gutschriftverfahren', 875: 'Teilrechnung', 876: 'Teilschlussrechnung', 877: 'Schlussrechnung'
  };
  const EINHEITEN = {
    EA: 'Stück', H87: 'Stück', C62: 'Stück', PCE: 'Stück', XPP: 'Stück', NAR: 'Stück', KGM: 'kg', GRM: 'g', LTR: 'l', MLT: 'ml'
  , MTR: 'm', PR: 'Paar', HUR: 'Std.', DAY: 'Tage', XBX: 'Karton', XCT: 'Karton', XCR: 'Kiste', XBO: 'Flasche', XPK: 'Packung'
  , XBG: 'Beutel', XSA: 'Sack', XPX: 'Palette', LS: 'pauschal'
  };
  const ZAHLUNGSARTEN = {
    10: 'Bar', 20: 'Scheck', 30: 'Überweisung', 31: 'Überweisung', 48: 'Kartenzahlung', 49: 'Lastschrift', 57: 'Dauerauftrag'
  , 58: 'SEPA-Überweisung', 59: 'SEPA-Lastschrift', 97: 'Verrechnung'
  };

  function istGesetzt(x) {
    return x !== null && x !== undefined && x !== '';
  }

  // Liest Werte aus dem XML und merkt sich, was gelesen wurde. Namensraeume werden nicht beachtet, nur die Elementnamen.
  function Leser() {
    this.gelesen = new Set();
  }
  Leser.prototype = {
    alle: function(element, pfad) {
      let ergebnis = element ? [element] : [];
      for (const name of pfad.split('/')) {
        const naechste = [];
        for (const e of ergebnis)
          for (const kind of e.children)
            if (kind.localName === name)
              naechste.push(kind);
        ergebnis = naechste;
      }
      return ergebnis;
    }
  , eins: function(element, pfad) {
      return this.alle(element, pfad)[0] || null;
    }
  , wert: function(element) {
      if (!element)
        return '';
      this.gelesen.add(element);
      return element.textContent.trim();
    }
  , text: function(element, pfad) {
      return this.wert(this.eins(element, pfad));
    }
  , texte: function(element, pfad) {
      const ergebnis = [];
      for (const e of this.alle(element, pfad)) {
        const t = this.wert(e);
        if (t !== '')
          ergebnis.push(t);
      }
      return ergebnis;
    }
  , zahl: function(element, pfad) {
      const t = this.text(element, pfad);
      if (t === '')
        return null;
      const z = Number(t);
      if (isNaN(z))
        throw new Error('Keine gültige Zahl in ' + pfad + ': ' + t);
      return z;
    }
  , datum: function(element, pfad) {
      const e = this.eins(element, pfad);
      const t = e && e.children.length ? this.wert(e.children[0]) : this.wert(e);
      const m = t.match(/^(\d{4})-?(\d\d)-?(\d\d)/);
      return m ? m[3] + '.' + m[2] + '.' + m[1] : t;
    }
    // Elemente mit Inhalt, die niemand gelesen hat:
  , rest: function(element, pfad) {
      let ergebnis = [];
      for (const kind of element.children) {
        const p = pfad ? pfad + ' / ' + kind.localName : kind.localName;
        if (this.gelesen.has(kind))
          continue;
        if (kind.children.length)
          ergebnis = ergebnis.concat(this.rest(kind, p));
        else if (kind.textContent.trim() !== '')
          ergebnis.push([p, kind.textContent.trim()]);
      }
      return ergebnis;
    }
  };

  function partei(l, e) {
    if (!e)
      return null;
    const adresse = l.eins(e, 'PostalTradeAddress');
    const kontakt = l.eins(e, 'DefinedTradeContact');
    return {
      name: l.text(e, 'Name')
    , handelsname: l.text(e, 'SpecifiedLegalOrganization/TradingBusinessName')
    , beschreibung: l.text(e, 'Description')
    , nummern: l.texte(e, 'ID').concat(l.texte(e, 'GlobalID'))
    , register: l.text(e, 'SpecifiedLegalOrganization/ID')
    , strasse: l.texte(adresse, 'LineOne').concat(l.texte(adresse, 'LineTwo'), l.texte(adresse, 'LineThree'))
    , ort: [l.text(adresse, 'PostcodeCode'), l.text(adresse, 'CityName')].filter(istGesetzt).join(' ')
    , land: [l.text(adresse, 'CountrySubDivisionName'), l.text(adresse, 'CountryID')].filter(istGesetzt).join(', ')
    , kontakt: [
        l.text(kontakt, 'PersonName'), l.text(kontakt, 'DepartmentName')
      , l.text(kontakt, 'TelephoneUniversalCommunication/CompleteNumber')
      , l.text(kontakt, 'EmailURIUniversalCommunication/URIID')
      ].filter(istGesetzt)
    , elektronisch: l.text(e, 'URIUniversalCommunication/URIID')
    , steuernummern: l.texte(e, 'SpecifiedTaxRegistration/ID')
    };
  }

  function zuschlag(l, e) {
    const satz = l.zahl(e, 'CategoryTradeTax/RateApplicablePercent');
    l.text(e, 'CategoryTradeTax/TypeCode');
    const code = l.text(e, 'ReasonCode');
    return {
      istZuschlag: l.text(e, 'ChargeIndicator/Indicator') === 'true'
    , betrag: l.zahl(e, 'ActualAmount') || 0
    , prozent: l.zahl(e, 'CalculationPercent')
    , basis: l.zahl(e, 'BasisAmount')
    , grund: l.text(e, 'Reason') || code
    , kategorie: l.text(e, 'CategoryTradeTax/CategoryCode')
    , satz: satz
    };
  }

  function mitVorzeichen(z) {
    return z.istZuschlag ? z.betrag : -z.betrag;
  }

  // Manche Programme schreiben Felder als <Name>Wert</Name> in den Bemerkungstext, z. B. die Lieferscheinnummer.
  function zerlegeBemerkung(text) {
    const felder = {};
    const rest = text.replace(/<(\w+)>([^<]*)<\/\1>;?/g, function(ganz, name, wert) {
      felder[name] = wert.trim().replace(/\b(\d{4})-(\d\d)-(\d\d)\b/g, '$3.$2.$1').replace('..', ' bis ');
      return '';
    }).trim();
    return { felder: felder, rest: rest };
  }

  function position(l, e) {
    const produkt = l.eins(e, 'SpecifiedTradeProduct');
    const vertrag = l.eins(e, 'SpecifiedLineTradeAgreement');
    const lieferung = l.eins(e, 'SpecifiedLineTradeDelivery');
    const abrechnung = l.eins(e, 'SpecifiedLineTradeSettlement');
    const menge = l.eins(lieferung, 'BilledQuantity');
    const p = {
      nr: l.text(e, 'AssociatedDocumentLineDocument/LineID')
    , artikelnummer: l.text(produkt, 'SellerAssignedID')
    , kundenArtikelnummer: l.text(produkt, 'BuyerAssignedID')
    , ean: l.text(produkt, 'GlobalID')
    , name: l.text(produkt, 'Name')
    , beschreibung: l.text(produkt, 'Description')
    , merkmale: []
    , bemerkungen: []
    , menge: l.zahl(lieferung, 'BilledQuantity')
    , einheit: menge ? menge.getAttribute('unitCode') || '' : ''
    , preis: l.zahl(vertrag, 'NetPriceProductTradePrice/ChargeAmount')
    , preisBasis: l.zahl(vertrag, 'NetPriceProductTradePrice/BasisQuantity') || 1
    , listenpreis: l.zahl(vertrag, 'GrossPriceProductTradePrice/ChargeAmount')
    , zuschlaege: l.alle(abrechnung, 'SpecifiedTradeAllowanceCharge').map(z => zuschlag(l, z))
    , kategorie: l.text(abrechnung, 'ApplicableTradeTax/CategoryCode')
    , satz: l.zahl(abrechnung, 'ApplicableTradeTax/RateApplicablePercent')
    , summe: l.zahl(abrechnung, 'SpecifiedTradeSettlementLineMonetarySummation/LineTotalAmount')
    , lieferschein: l.text(lieferung, 'DespatchAdviceReferencedDocument/IssuerAssignedID')
    , lieferdatum: l.datum(lieferung, 'ActualDeliverySupplyChainEvent/OccurrenceDateTime')
    };
    l.text(abrechnung, 'ApplicableTradeTax/TypeCode');
    for (const m of l.alle(produkt, 'ApplicableProductCharacteristic'))
      p.merkmale.push(l.text(m, 'Description') + ': ' + l.text(m, 'Value'));
    const herkunft = l.text(produkt, 'OriginTradeCountry/ID');
    if (herkunft)
      p.merkmale.push('Herkunft: ' + herkunft);
    for (const text of l.texte(e, 'AssociatedDocumentLineDocument/IncludedNote/Content')) {
      const b = zerlegeBemerkung(text);
      for (const name of Object.keys(b.felder)) {
        if (name === 'ShipmentNo' && !p.lieferschein)
          p.lieferschein = b.felder[name];
        else
          p.bemerkungen.push(name + ': ' + b.felder[name]);
      }
      if (b.rest)
        p.bemerkungen.push(b.rest);
    }
    return p;
  }

  // XML-Dokument in ein Rechnungsobjekt umsetzen. Wirft einen Fehler mit lesbarem Text, wenn das nicht geht.
  function lesen(dokument) {
    const wurzel = dokument.documentElement;
    if (!wurzel || wurzel.localName === 'parsererror' || dokument.getElementsByTagName('parsererror').length)
      throw new Error('Die Datei ist kein gültiges XML, vielleicht ist sie beschädigt.');
    if (wurzel.localName === 'Invoice' || wurzel.localName === 'CreditNote')
      throw new Error('Diese E-Rechnung ist im Format UBL. Das kann die Foodsoft noch nicht anzeigen, bisher nur CII.');
    if (wurzel.localName !== 'CrossIndustryInvoice')
      throw new Error('Das ist keine E-Rechnung im Format XRechnung oder ZUGFeRD (gefunden: ' + wurzel.localName + ').');

    const l = new Leser();
    const kopf = l.eins(wurzel, 'ExchangedDocument');
    const geschaeft = l.eins(wurzel, 'SupplyChainTradeTransaction');
    const vertrag = l.eins(geschaeft, 'ApplicableHeaderTradeAgreement');
    const lieferung = l.eins(geschaeft, 'ApplicableHeaderTradeDelivery');
    const abrechnung = l.eins(geschaeft, 'ApplicableHeaderTradeSettlement');
    const summen = l.eins(abrechnung, 'SpecifiedTradeSettlementHeaderMonetarySummation');
    if (!kopf || !abrechnung || !summen)
      throw new Error('Die E-Rechnung ist unvollständig: Kopfdaten oder Summen fehlen.');

    const waehrung = l.text(abrechnung, 'InvoiceCurrencyCode') || 'EUR';
    const art = l.text(kopf, 'TypeCode');
    const r = {
      nummer: l.text(kopf, 'ID')
    , art: ARTEN[art] || 'Beleg (Art ' + art + ')'
    , datum: l.datum(kopf, 'IssueDateTime')
    , waehrung: waehrung
    , format: l.text(wurzel, 'ExchangedDocumentContext/GuidelineSpecifiedDocumentContextParameter/ID')
    , bemerkungen: []
    , verkaeufer: partei(l, l.eins(vertrag, 'SellerTradeParty'))
    , kaeufer: partei(l, l.eins(vertrag, 'BuyerTradeParty'))
    , steuervertreter: partei(l, l.eins(vertrag, 'SellerTaxRepresentativeTradeParty'))
    , empfaenger: partei(l, l.eins(lieferung, 'ShipToTradeParty'))
    , zahlungsempfaenger: partei(l, l.eins(abrechnung, 'PayeeTradeParty'))
    , angaben: []
    , positionen: l.alle(geschaeft, 'IncludedSupplyChainTradeLineItem').map(e => position(l, e))
    , zuschlaege: l.alle(abrechnung, 'SpecifiedTradeAllowanceCharge').map(z => zuschlag(l, z))
    , steuern: l.alle(abrechnung, 'ApplicableTradeTax').map(function(e) {
        l.text(e, 'TypeCode');
        const datum = l.datum(e, 'TaxPointDate');
        const grundCode = l.text(e, 'ExemptionReasonCode');
        return {
          datum: datum
        , kategorie: l.text(e, 'CategoryCode')
        , satz: l.zahl(e, 'RateApplicablePercent')
        , basis: l.zahl(e, 'BasisAmount')
        , steuer: l.zahl(e, 'CalculatedAmount')
        , grund: l.text(e, 'ExemptionReason') || grundCode
        };
      })
    , zahlungen: l.alle(abrechnung, 'SpecifiedTradeSettlementPaymentMeans').map(function(e) {
        const code = l.text(e, 'TypeCode');
        return {
          art: l.text(e, 'Information') || ZAHLUNGSARTEN[code] || 'Zahlungsart ' + code
        , lastschrift: code === '49' || code === '59'
        , inhaber: l.text(e, 'PayeePartyCreditorFinancialAccount/AccountName')
        , iban: l.text(e, 'PayeePartyCreditorFinancialAccount/IBANID') || l.text(e, 'PayeePartyCreditorFinancialAccount/ProprietaryID')
        , bic: l.text(e, 'PayeeSpecifiedCreditorFinancialInstitution/BICID')
        , abbuchungVon: l.text(e, 'PayerPartyDebtorFinancialAccount/IBANID')
        };
      })
    , bedingungen: l.alle(abrechnung, 'SpecifiedTradePaymentTerms').map(function(e) {
        return {
          text: l.text(e, 'Description')
        , faellig: l.datum(e, 'DueDateDateTime')
        , mandat: l.text(e, 'DirectDebitMandateID')
        };
      })
    , verwendungszweck: l.text(abrechnung, 'PaymentReference')
    , glaeubigerId: l.text(abrechnung, 'CreditorReferenceID')
    , summen: {
        positionen: l.zahl(summen, 'LineTotalAmount')
      , zuschlaege: l.zahl(summen, 'ChargeTotalAmount') || 0
      , abschlaege: l.zahl(summen, 'AllowanceTotalAmount') || 0
      , netto: l.zahl(summen, 'TaxBasisTotalAmount')
      , steuer: null
      , brutto: l.zahl(summen, 'GrandTotalAmount')
      , angezahlt: l.zahl(summen, 'TotalPrepaidAmount') || 0
      , rundung: l.zahl(summen, 'RoundingAmount') || 0
      , zahlbetrag: l.zahl(summen, 'DuePayableAmount')
      }
    };

    // Die Steuer kann zusaetzlich in einer zweiten Waehrung angegeben sein, die bleibt dann bei "Weitere Angaben":
    for (const e of l.alle(summen, 'TaxTotalAmount'))
      if (r.summen.steuer === null && (e.getAttribute('currencyID') || waehrung) === waehrung)
        r.summen.steuer = Number(l.wert(e));

    for (const text of l.texte(kopf, 'IncludedNote/Content')) {
      const b = zerlegeBemerkung(text);
      for (const name of Object.keys(b.felder))
        r.bemerkungen.push((name === 'AccountingDate' ? 'Abrechnungszeitraum' : name) + ': ' + b.felder[name]);
      if (b.rest)
        r.bemerkungen.push(b.rest);
    }

    const von = l.datum(abrechnung, 'BillingSpecifiedPeriod/StartDateTime');
    const bis = l.datum(abrechnung, 'BillingSpecifiedPeriod/EndDateTime');
    r.angaben = [
      ['Lieferdatum', l.datum(lieferung, 'ActualDeliverySupplyChainEvent/OccurrenceDateTime')]
    , ['Leistungszeitraum', [von, bis].filter(istGesetzt).join(' bis ')]
    , ['Steuerdatum', [...new Set(r.steuern.map(t => t.datum))].filter(istGesetzt).join(', ')]
    , ['Lieferscheine', l.texte(lieferung, 'DespatchAdviceReferencedDocument/IssuerAssignedID').join(', ').replace(/;\s*/g, ', ')]
    , ['Bestellnummer', l.text(vertrag, 'BuyerOrderReferencedDocument/IssuerAssignedID')]
    , ['Auftragsnummer', l.text(vertrag, 'SellerOrderReferencedDocument/IssuerAssignedID')]
    , ['Vertragsnummer', l.text(vertrag, 'ContractReferencedDocument/IssuerAssignedID')]
    , ['Kundenreferenz', l.text(vertrag, 'BuyerReference')]
    , ['Bezug auf Rechnung', l.texte(abrechnung, 'InvoiceReferencedDocument/IssuerAssignedID').join(', ')]
    ].filter(a => a[1] !== '');

    l.texte(kopf, 'IncludedNote/SubjectCode');
    l.text(wurzel, 'ExchangedDocumentContext/BusinessProcessSpecifiedDocumentContextParameter/ID');
    r.weitere = l.rest(wurzel, '');
    return r;
  }

  function runde(x) {
    return Math.round((x + Number.EPSILON * Math.sign(x)) * 100) / 100;
  }

  function istGleich(a, b, toleranz) {
    return Math.abs(a - b) < toleranz + 0.0001;
  }

  function schluessel(x) {
    return x.kategorie + ' ' + (x.satz || 0);
  }

  // Rechnung nachrechnen, liefert Hinweistexte
  function pruefen(r) {
    const hinweise = [];
    const s = r.summen;
    const vergleiche = function(was, angegeben, berechnet, toleranz) {
      if (angegeben === null)
        hinweise.push(was + ': Betrag fehlt, berechnet ' + betrag(berechnet));
      else if (!istGleich(angegeben, berechnet, toleranz))
        hinweise.push(was + ': angegeben ' + betrag(angegeben) + ', berechnet ' + betrag(berechnet));
    };

    let summe = 0;
    const jeSatz = {};
    const zaehle = function(x, wert) {
      jeSatz[schluessel(x)] = (jeSatz[schluessel(x)] || 0) + wert;
    };
    for (const p of r.positionen) {
      if (p.menge !== null && p.preis !== null) {
        let soll = p.menge * p.preis / p.preisBasis;
        for (const z of p.zuschlaege)
          soll += mitVorzeichen(z);
        vergleiche('Position ' + p.nr + ' (' + p.name + ')', p.summe, runde(soll), 0.01);
      }
      summe += p.summe || 0;
      zaehle(p, p.summe || 0);
    }
    if (r.positionen.length)
      vergleiche('Summe der Positionen', s.positionen, runde(summe), 0);

    let zu = 0;
    let ab = 0;
    for (const z of r.zuschlaege) {
      if (z.istZuschlag)
        zu += z.betrag;
      else
        ab += z.betrag;
      zaehle(z, mitVorzeichen(z));
    }
    vergleiche('Zuschläge', s.zuschlaege, runde(zu), 0);
    vergleiche('Abschläge', s.abschlaege, runde(ab), 0);
    vergleiche('Nettobetrag', s.netto, runde((s.positionen === null ? summe : s.positionen) + s.zuschlaege - s.abschlaege), 0);

    let steuer = 0;
    for (const t of r.steuern) {
      const name = 'MwSt ' + zahl(t.satz || 0) + ' %';
      if (r.positionen.length && t.basis !== null)
        vergleiche(name + ', Netto', t.basis, runde(jeSatz[schluessel(t)] || 0), 0);
      if (t.basis !== null)
        vergleiche(name + ', Steuer', t.steuer, runde(t.basis * (t.satz || 0) / 100), 0.01);
      delete jeSatz[schluessel(t)];
      steuer += t.steuer || 0;
    }
    if (r.steuern.length)
      for (const k of Object.keys(jeSatz))
        if (!istGleich(jeSatz[k], 0, 0))
          hinweise.push('Steuersatz ' + k + ' % kommt in Positionen vor, aber nicht in der Steuertabelle');
    vergleiche('Mehrwertsteuer', s.steuer === null && !steuer ? 0 : s.steuer, runde(steuer), 0);
    if (s.netto !== null)
      vergleiche('Bruttobetrag', s.brutto, runde(s.netto + (s.steuer || 0)), 0);
    if (s.brutto !== null)
      vergleiche('Zahlbetrag', s.zahlbetrag, runde(s.brutto - s.angezahlt + s.rundung), 0);
    return hinweise;
  }

  function betrag(x) {
    return x === null ? '' : x.toLocaleString('en-US', { useGrouping: false, minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function zahl(x) {
    return x === null ? '' : x.toLocaleString('en-US', { useGrouping: false, maximumFractionDigits: 6 });
  }

  function preis(x) {
    return x === null ? '' : x.toLocaleString('en-US', { useGrouping: false, minimumFractionDigits: 2, maximumFractionDigits: 6 });
  }

  // HTML-Element bauen. Texte werden immer als Text eingesetzt, nie als HTML: Der Inhalt kommt von aussen.
  function el(name, klasse, inhalt) {
    const e = document.createElement(name);
    if (klasse)
      e.className = klasse;
    for (const i of [].concat(istGesetzt(inhalt) ? inhalt : []))
      e.appendChild(typeof i === 'object' ? i : document.createTextNode(i));
    return e;
  }

  function zeile(zellen, name) {
    const tr = el('tr');
    for (const z of zellen) {
      const td = el(name || 'td', z[1], z[0]);
      if (z[2])
        td.colSpan = z[2];
      tr.appendChild(td);
    }
    return tr;
  }

  function parteiAnzeigen(titel, p) {
    const d = el('div', 'partei', el('div', 'small', titel));
    d.appendChild(el('div', 'bold', p.name || p.handelsname));
    const zeilen = p.strasse.concat([p.ort, p.land]);
    if (p.handelsname && p.handelsname !== p.name)
      zeilen.unshift(p.handelsname);
    for (const z of zeilen.concat(p.kontakt).filter(istGesetzt))
      d.appendChild(el('div', '', z));
    const klein = [];
    if (p.steuernummern.length)
      klein.push('Steuernummer: ' + p.steuernummern.join(', '));
    if (p.register)
      klein.push('Register: ' + p.register);
    if (p.nummern.length)
      klein.push('Kennung: ' + p.nummern.join(', '));
    if (p.elektronisch && p.nummern.indexOf(p.elektronisch) < 0)
      klein.push('Elektronische Adresse: ' + p.elektronisch);
    if (p.beschreibung)
      klein.push(p.beschreibung);
    for (const k of klein)
      d.appendChild(el('div', 'small', k));
    return d;
  }

  function zuschlagText(z) {
    let t = (z.istZuschlag ? 'Zuschlag' : 'Abschlag') + (z.grund ? ': ' + z.grund : '');
    if (z.prozent !== null)
      t += ' (' + zahl(z.prozent) + ' %' + (z.basis !== null ? ' von ' + betrag(z.basis) : '') + ')';
    return t;
  }

  function positionenAnzeigen(r) {
    const tabelle = el('table', 'list positionen');
    tabelle.appendChild(el('thead', '', zeile([
      ['Pos.'], ['Art.-Nr.'], ['Bezeichnung'], ['Menge', '', 2], ['Einzelpreis'], ['MwSt'], ['Netto']
    ], 'th')));

    const gruppen = new Map();
    for (const p of r.positionen) {
      if (!gruppen.has(p.lieferschein))
        gruppen.set(p.lieferschein, []);
      gruppen.get(p.lieferschein).push(p);
    }
    let nr = 0;
    gruppen.forEach(function(positionen, lieferschein) {
      const koerper = el('tbody');
      if (lieferschein || gruppen.size > 1)
        koerper.appendChild(zeile([[lieferschein ? 'Lieferschein ' + lieferschein : 'ohne Lieferschein', 'left', 8]], 'th'));
      let summe = 0;
      for (const p of positionen) {
        const name = el('td', '', p.name);
        const zusatz = [];
        if (p.beschreibung && p.beschreibung !== p.name)
          zusatz.push(p.beschreibung);
        if (p.ean)
          zusatz.push('EAN: ' + p.ean);
        if (p.kundenArtikelnummer)
          zusatz.push('Eigene Nummer: ' + p.kundenArtikelnummer);
        if (p.lieferdatum)
          zusatz.push('geliefert: ' + p.lieferdatum);
        for (const z of p.zuschlaege)
          zusatz.push(zuschlagText(z) + ': ' + betrag(mitVorzeichen(z)));
        for (const z of zusatz.concat(p.merkmale))
          name.appendChild(el('div', 'small', z));
        // steht hinter dem Namen, spart beim Drucken viele Zeilen:
        if (p.bemerkungen.length)
          name.insertBefore(el('span', '', [' ', el('span', p.bemerkungen.join().length < 40 ? 'small zusatz' : 'small'
                                              , '(' + p.bemerkungen.join(', ') + ')')]), name.childNodes[1] || null);
        let preistext = preis(p.preis);
        if (p.preisBasis !== 1)
          preistext += ' / ' + zahl(p.preisBasis);
        const tr = zeile([[String(++nr), 'number'], [p.artikelnummer, 'number']]);
        tr.title = 'Positionsnummer im Original: ' + p.nr;
        tr.appendChild(name);
        for (const z of [[zahl(p.menge), 'mult'], [EINHEITEN[p.einheit] || p.einheit, 'unit'], [preistext, 'number']
                       , [p.satz === null ? '' : zahl(p.satz) + ' %', 'number'], [betrag(p.summe), 'number']])
          tr.appendChild(el('td', z[1], z[0]));
        koerper.appendChild(tr);
        summe += p.summe || 0;
      }
      if (gruppen.size > 1) {
        const tr = zeile([['Summe ' + (lieferschein || 'ohne Lieferschein'), 'right', 7], [betrag(runde(summe)), 'number']]);
        tr.className = 'summe';
        koerper.appendChild(tr);
      }
      tabelle.appendChild(koerper);
    });
    return tabelle;
  }

  function summenAnzeigen(r) {
    const s = r.summen;
    const t = el('tbody');
    const neu = function(text, wert, klasse) {
      const tr = zeile([[text], [betrag(wert), 'number']]);
      if (klasse)
        tr.className = klasse;
      t.appendChild(tr);
    };
    if (r.zuschlaege.length) {
      neu('Summe Positionen', s.positionen);
      for (const z of r.zuschlaege)
        neu(zuschlagText(z), mitVorzeichen(z));
    }
    neu('Netto', s.netto);
    for (const x of r.steuern)
      neu('MwSt ' + zahl(x.satz || 0) + ' % auf ' + betrag(x.basis) + (x.grund ? ' (' + x.grund + ')' : ''), x.steuer);
    neu('Brutto', s.brutto, 'summe');
    if (s.angezahlt)
      neu('bereits bezahlt', -s.angezahlt);
    if (s.rundung)
      neu('Rundung', s.rundung);
    if (s.zahlbetrag !== s.brutto)
      neu('Zahlbetrag', s.zahlbetrag, 'summe');
    const tabelle = el('table', 'list', el('caption', '', 'Beträge in ' + r.waehrung));
    tabelle.appendChild(t);
    return tabelle;
  }

  function zahlungAnzeigen(r) {
    const angaben = [];
    for (const b of r.bedingungen) {
      angaben.push(['Fällig', b.faellig], ['Bedingungen', b.text], ['Mandat', b.mandat]);
    }
    for (const z of r.zahlungen) {
      angaben.push(['Zahlungsart', z.art], ['Kontoinhaber', z.inhaber], ['IBAN', z.iban], ['BIC', z.bic]
                 , ['Abbuchung von', z.abbuchungVon]);
    }
    angaben.push(['Verwendungszweck', r.verwendungszweck], ['Gläubiger-ID', r.glaeubigerId]);
    return angabenAnzeigen(angaben);
  }

  function angabenAnzeigen(angaben) {
    const t = el('tbody');
    for (const a of angaben)
      if (istGesetzt(a[1]))
        t.appendChild(zeile([[a[0] + ':'], [a[1]]]));
    return el('table', 'angaben', t);
  }

  // imAbgleich: neben dem Vergleich mit der Bestellung (js/rechnungsabgleich.js), sonst Hinweis, dass der noch fehlt
  function anzeigen(r, ziel, dateiname, imAbgleich) {
    const hinweise = pruefen(r);
    const a = el('div', 'erechnung');
    a.appendChild(el('h1', '', r.art + ' ' + r.nummer + ' vom ' + r.datum));

    if (hinweise.length) {
      const liste = el('ul');
      for (const h of hinweise)
        liste.appendChild(el('li', '', h));
      a.appendChild(el('div', 'warn', ['Beim Nachrechnen sind Abweichungen aufgefallen:', liste]));
    } else {
      a.appendChild(el('div', 'ok', 'Die Rechnung ist in sich richtig gerechnet (Menge × Preis, Steuer, Summen).'
        + (imAbgleich ? '' : ' Mit der Bestellung wurde sie nicht verglichen.')));
    }

    const parteien = el('div', 'parteien');
    const gleicheAdresse = r.empfaenger && r.kaeufer
      && ['name', 'ort'].every(k => !r.empfaenger[k] || r.empfaenger[k] === r.kaeufer[k])
      && (!r.empfaenger.strasse.length || r.empfaenger.strasse.join() === r.kaeufer.strasse.join());
    for (const p of [['Von', r.verkaeufer], ['An', r.kaeufer], ['Lieferadresse', gleicheAdresse ? null : r.empfaenger]
                   , ['Zahlung an', r.zahlungsempfaenger], ['Steuervertretung', r.steuervertreter]])
      if (p[1])
        parteien.appendChild(parteiAnzeigen(p[0], p[1]));
    a.appendChild(parteien);

    const kopf = angabenAnzeigen(r.angaben);
    kopf.className += ' kopf';
    a.appendChild(kopf);
    for (const b of r.bemerkungen)
      a.appendChild(el('div', 'bemerkung', b));
    if (r.positionen.length)
      a.appendChild(positionenAnzeigen(r));
    else
      a.appendChild(el('div', 'warn', 'Die Datei enthält keine einzelnen Positionen.'));
    a.appendChild(el('div', 'parteien abschluss', [zahlungAnzeigen(r), summenAnzeigen(r)]));

    if (r.weitere.length) {
      a.appendChild(el('h3', '', 'Weitere Angaben in der Datei'));
      const w = angabenAnzeigen(r.weitere);
      w.className += ' small';
      a.appendChild(w);
    }
    a.appendChild(el('div', 'small fuss', 'Lesbare Ansicht der Datei ' + dateiname
      + '. Das Original der Rechnung ist die XML-Datei.' + (r.format ? ' Format: ' + r.format : '')));
    ziel.replaceChildren(a);
  }

  function dekodieren(puffer) {
    const bytes = new Uint8Array(puffer);
    let zeichensatz = 'utf-8';
    if (bytes[0] === 0xff && bytes[1] === 0xfe)
      zeichensatz = 'utf-16le';
    else if (bytes[0] === 0xfe && bytes[1] === 0xff)
      zeichensatz = 'utf-16be';
    else {
      const m = new TextDecoder('latin1').decode(bytes.subarray(0, 200)).match(/^[^>]*encoding=["']([\w-]+)["']/);
      if (m)
        zeichensatz = m[1];
    }
    return new TextDecoder(zeichensatz).decode(bytes);
  }

  function pufferLesen(puffer) {
    const text = dekodieren(puffer);
    if (text.startsWith('%PDF'))
      throw new Error('Das ist eine PDF-Datei. Bitte die XML-Datei auswählen; Rechnungen im PDF lassen sich direkt öffnen.');
    return lesen(new DOMParser().parseFromString(text, 'text/xml'));
  }

  function dateiAnzeigen(datei, ziel) {
    return datei.arrayBuffer().then(function(puffer) {
      const r = pufferLesen(puffer);
      anzeigen(r, ziel, datei.name);
      // wird beim Drucken in eine PDF-Datei als Dateiname vorgeschlagen:
      document.title = r.art + ' ' + r.nummer + (r.verkaeufer ? ' ' + r.verkaeufer.name : '');
    }).catch(function(fehler) {
      ziel.replaceChildren(el('div', 'warn', 'Die Datei ' + datei.name + ' kann nicht angezeigt werden. ' + fehler.message));
    });
  }

  return { lesen: lesen, pruefen: pruefen, pufferLesen: pufferLesen, anzeigen: anzeigen, dateiAnzeigen: dateiAnzeigen };
})();

if (typeof module !== 'undefined')
  module.exports = ERechnung;
