// foodsoft: Order system for Food-Coops
// Copyright (C) 2024  Tilman Vogel <tilman.vogel@web.de>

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

// das  javascript der foodsoft
// copyright Fc Schinke09 2006

function checkAll( form_id ) {
  var o = document.forms[ 'form_'+form_id ].elements;
  if (o) {
    for (i=0; i<o.length; i++) {
      if (o[i].type == 'checkbox')
        o[i].checked = 1;
    }
  }
  on_change( form_id );
  // if( s = document.getElementById('checkall_'+form_id) )
  //   s.className = 'button inactive';
  // if( s = document.getElementById('uncheckall_'+form_id) )
  //   s.className = 'button';
}

function uncheckAll( form_id ) {
  var o = document.forms[ 'form_'+form_id ].elements;
  if (o){
    for (i=0; i<o.length; i++) {
      if (o[i].type == 'checkbox')
        o[i].checked = 0;
    }
  }
  on_change( form_id );
  // if( s = document.getElementById('uncheckall_'+form_id) )
  //   s.className = 'button inactive';
  // if( s = document.getElementById('checkall_'+form_id) )
  //   s.className = 'button';
}

// neuesfenster: neues (grosses) Fenster oeffnen (fuer wiki)
//
function neuesfenster(url,name) {
  f=window.open(url,name,"dependent=yes,toolbar=yes,menubar=yes,location=yes,resizable=yes,scrollbars=yes");
  f.focus();
}

function drop_col(self,spalten) {
  i = document.getElementById('select_drop_cols').selectedIndex;
  s = document.getElementById('select_drop_cols').options[i].value;
  window.location.href = self + '&spalten=' + ( spalten - parseInt(s) );
}
function insert_col(self,spalten) {
  i = document.getElementById('select_insert_cols').selectedIndex;
  s = document.getElementById('select_insert_cols').options[i].value;
  window.location.href = self + '&spalten=' + ( spalten + parseInt(s) );
}

function closeCurrentWindow() {
  // this function is a workaround for the spurious " 'window.close()' is not a function" -bug
  // (occurring in some uses of onClick='window.close();'; strangely, the following works:):
  window.close();
}

function on_change( id ) {
  if( id ) {
    if( s = document.getElementById( 'submit_button_'+id ) )
      s.className = 'button';
    if( s = document.getElementById( 'reset_button_'+id ) )
      s.className = 'button';
    if( s = document.getElementById( 'floating_submit_button_'+id ) )
      s.style.display = 'inline';
  }
}

function on_reset( id ) {
  if( id ) {
    if( s = document.getElementById( 'submit_button_'+id ) )
      s.className = 'button inactive';
    if( s = document.getElementById( 'reset_button_'+id ) )
      s.className = 'button inactive';
    if( s = document.getElementById( 'floating_submit_button_'+id ) )
      s.style.display = 'none';
  }
}

function submit_form( form_id ) {
  f = document.getElementById( 'form_'+form_id );
  // calling f.submit() explicitely will not trigger the onsubmit() handler, so we call it explicitely:
  if( f.onsubmit )
    f.onsubmit();
  f.submit();
}

// Der Browser merkt sich zuletzt eingetragenen Namen und Telefon fuers Dienstkontrollblatt (Anmeldung, Dienstwechsel);
// ohne localStorage bleiben die Felder eben leer.
//
function person_merken( form ) {
  var name = form.elements.coopie_name.value.strip();
  try {
    if( name ) {
      window.localStorage.setItem( 'foodsoft_coopie_name', name );
      window.localStorage.setItem( 'foodsoft_telefon', form.elements.telefon.value.strip() );
    }
  } catch( e ) {}
}

function person_vorschlagen( form ) {
  var name = form.elements.coopie_name, telefon = form.elements.telefon;
  var gemerkt = { name: '', telefon: '' };
  try {
    gemerkt.name = window.localStorage.getItem( 'foodsoft_coopie_name' ) || '';
    gemerkt.telefon = window.localStorage.getItem( 'foodsoft_telefon' ) || '';
  } catch( e ) {}
  // die gemerkte Nummer gehoert zum gemerkten Namen: bei anderem Namen wieder entfernen
  function telefon_vorschlagen() {
    if( name.value.strip().toLowerCase() == gemerkt.name.toLowerCase() )
      telefon.value = telefon.value || gemerkt.telefon;
    else if( telefon.value == gemerkt.telefon )
      telefon.value = '';
  }
  name.value = name.value || gemerkt.name;
  telefon_vorschlagen();
  name.oninput = telefon_vorschlagen;
}

// Auswahl in der Kopfzeile auf- und zuklappen, siehe dienstwechsel_view()
//
function dienstwechsel_zeigen() {
  var auswahl = $('dienstwechsel');
  auswahl.toggle();
  var form = auswahl.down( 'form' );
  if( auswahl.visible() && form.elements.coopie_name )
    person_vorschlagen( form );
  updateWindowHeight();
}

function dienstwechsel_pruefen( form ) {
  if( form.elements.coopie_name && form.gewaehlt ) {
    if( form.elements.coopie_name.value.strip().length < 2 ) {
      alert( 'Bitte deinen Namen eintragen.' );
      form.elements.coopie_name.focus();
      return false;
    }
    person_merken( form );
  }
  // auf der Bestellseite: Leiste "Aenderungen sind noch nicht gespeichert" ist offen
  var leiste = document.getElementById( 'footbar' );
  return ! ( leiste && leiste.style.display == 'block' )
    || confirm( 'Nicht gespeicherte Änderungen gehen verloren. Trotzdem den Dienst wechseln?' );
}

function post_action( action, message ) {
  f = document.forms['update_form'];
  f.action.value = action;
  f.message.value = message;
  if( f.onsubmit )
    f.onsubmit();
  f.submit();
}

function set_footbar( enabled ) {
  var footbar = document.getElementById( 'footbar' );
  if (enabled)
  {
    footbar.style.display="block";
  }
  else
  {
    footbar.style.display="none";
  }
  updateWindowHeight();
}

function updateWindowHeight() {
  var spaceForScrollbar = 16;
  var overlap = 0.05;
  var footbar = $('footbar');
  var footbarHeight = footbar.offsetHeight;
  var windowHeight = document.viewport.getHeight();

  scroller.setPageHeight((1-overlap) * (windowHeight - footbarHeight - spaceForScrollbar));
}

function set_class( node, className, enabled ) {
  if (enabled) {
    if (node.className.match(RegExp('\\b'+className+'\\b')))
      return;
    node.className += ' ' + className;
    return;
  }
  // removal
  node.className = node.className.replace(RegExp(' *\\b'+className+'\\b *'), ' ');
}

function handleTextFieldKeyPress(event, onEnter) {
    if (event.keyCode != Event.KEY_RETURN) {
      return;
    }
    event.stop(); // no submit
    event.findElement().select();
    onEnter(true);
}

function installTextFieldChangeHandler(element, handler, captureEnter) {
  captureEnter = typeof captureEnter === 'undefined' ? true : captureEnter;
  element.on('change', function() {handler(false);} );
  if (captureEnter)
    element.on(
        'keypress',
        function(event) {handleTextFieldKeyPress(event, handler);});
}

// experimenteller code - funktioniert noch nicht richtig...
//
// var child_windows = new Array();
// var child_counter = 0;
//
// function window_open( url, name, options, focus ) {
//   var w, i;
//   w = window.open( url, name, options );
//   if( focus )
//     w.focus();
//   for( i = 0; i < child_counter; i++ ) {
//     if( child_windows[i].name == name )
//       return w;
//   }
//   child_windows[ child_counter++ ] = w;
//   return w;
// }
//
//
// function notify_down() {
//   var m;
//   m = document.forms['update_form'].message.value;
//   for( i = 0; i < child_counter; i++ ) {
//     child_windows[i].document.forms['update_form'].message.value = m;
//     if( confirm( 'down to: ' + i + ' ' + child_windows[i].name ) )
//       child_windows[i].notify_down();
//   }
// }
//
// function notify_up() {
//   var m;
//   m = document.forms['update_form'].message.value;
//   if( opener && ( opener != window ) && opener.document.forms ) {
//     opener.document.forms['update_form'].message.value = m;
//     if( confirm( 'weitermachen: ' + opener.name ) )
//       opener.notify_up();
//   } else {
//     alert( 'top reached: passing message down...' );
//     notify_down();
//   }
// }


var Scroller = Class.create({
  initialize: function() {
    this.mPageHeight = window.innerHeight;
    this.mKeyState = Scroller.UP;
    this.mKeyCode = 0;
    // generate closures
    var self = this;
    this.mKeyPressHandler = function(event) {self.handleKey(event, Scroller.PRESS);};
    this.mKeyDownHandler = function(event) {self.handleKey(event, Scroller.DOWN);};
    this.mKeyUpHandler = function(event) {self.handleKey(event, Scroller.UP);};
  },
  setPageHeight: function(pageHeight) {
    this.mPageHeight = pageHeight;
  },
  scrollPage: function(direction) {
    window.scrollBy(0, direction * this.mPageHeight);
  },
  handleKey: function(event, what) {
    // capture only page up / down
    if (event.keyCode !== Event.KEY_PAGEUP
        && event.keyCode !== Event.KEY_PAGEDOWN
        || event.altKey || event.ctrlKey || event.shiftKey) {
      return;
    }

    // check target, only want top-level scrolls
    if (this.isInNestedScrollview(event.target)) {
      return;
    }

    event.stop();

    if (this.mKeyCode === event.keyCode
        && this.mKeyState === Scroller.DOWN
        && what === Scroller.PRESS) {
      // discard first press after down:
      // firefox fires: "down, press, up" on single press, "down, press, press, ... , up" on auto-repeat
      // webkit fires: "down" on single press, "down, down, ..." on auto-repeat
      this.mKeyState = what;
      return;
    }

    this.mKeyState = what;
    this.mKeyCode = event.keyCode;

    if (what === Scroller.UP) {
      return;
    }

    this.scrollPage(event.keyCode === Event.KEY_PAGEUP ? -1 : 1);
  },
  register: function(element) {
    if (element === null) {
      element = document;
    }
    Event.observe(element, 'keypress', this.mKeyPressHandler);
    Event.observe(element, 'keydown', this.mKeyDownHandler);
    Event.observe(element, 'keyup', this.mKeyUpHandler);
  },
  unregister: function(element) {
    if (element === null) {
      element = document;
    }
    Event.stopObserving(element, 'keypress', this.mKeyPressHandler);
    Event.stopObserving(element, 'keydown', this.mKeyDownHandler);
    Event.stopObserving(element, 'keyup', this.mKeyUpHandler);
  },
  isInNestedScrollview: function(node) {
    switch(node) {
      case null:
      case document.documentElement: // firefox
      case document.body: // webkit
        // top-level element: not nested
        return false;
    }
    if (node.nodeType === Node.ELEMENT_NODE) {
      if (node.nodeName === "FORM") { // have bogus sizes on IE
        return this.isInNestedScrollview(node.parentNode);
      }
      if (node.scrollHeight > node.offsetHeight) {
        return true;
      }
    }
    return this.isInNestedScrollview(node.parentNode);
  }
});

Scroller.UP = 0;
Scroller.DOWN = 1;
Scroller.PRESS = 2;

window.scroller = new Scroller();

var MagicCalculator = Class.create(
{
  initialize: function(orderId, productId, distMult, vPrice, endPrice)
  {
    this.mOrderId = orderId;
    this.mProductId = productId;
    this.mDistMult = distMult;
    this.mVPrice = vPrice;
    this.mEndPrice = endPrice;
    this.mGroupFields = new Array();
    this.mGroupValues = new Array();
    this.mGroupBazaarValues = new Array();
    this.mResultGroupValues = new Array();
    this.mTrashField = '';
    this.mTrashValue = 0;
    this.mBazaarField = '';
    this.mBazaarValue = 0;
    this.mBazaarRestValue = 0;
    this.mBazaarTarget = 0;
    this.mTotal = 0;
    this.mUiEnabled = false;
    this.mNotInteger = false;
  },
  addGroupField: function(id)
  {
    this.mGroupFields.push(id);
  },
  setTrashField: function(id)
  {
    this.mTrashField = id;
  },
  setBazaarField: function(id)
  {
    this.mBazaarField = id;
  },
  parseValue: function(string) {
    var resultInt = parseInt(string, 10);
    var resultFloat = parseFloat(string);
    if (isNaN(resultInt) || resultInt !== resultFloat || string.indexOf('.') >= 0) {
      this.mNotInteger = true;
      return Math.round(resultFloat*1000)/1000;
    }
    return resultInt;
  },
  fetchValues: function()
  {
    this.mNotInteger = false;
    this.mTotal = this.parseValue($('liefermenge_' + this.mOrderId + '_' + this.mProductId).value);
    this.mGroupValues.length = this.mGroupFields.length;
    for (var i = 0; i < this.mGroupFields.length; ++i)
    {
      this.mGroupValues[i] = this.parseValue($('menge_' + this.mGroupFields[i]).value);
      this.mGroupBazaarValues[i] = this.parseValue($('basarmenge_' + this.mGroupFields[i]).value);
    }
    this.mResultGroupValues = this.mGroupValues;
    this.mTrashValue = this.parseValue($('menge_' + this.mTrashField).value);
    this.mBazaarValue = parseFloat($('menge_' + this.mBazaarField).textContent);
    if (this.mDistMult >= 10) {
      // g or ml: distribute whole units, even if an older amount was stored with fractions
      this.mNotInteger = false;
    }
  },
  recalcCurrentBazaar: function() {
    this.mBazaarValue = this.mTotal;
    for (var i = 0; i < this.mGroupValues.length; ++i)
    {
      this.mBazaarValue -= this.mGroupValues[i];
    }
    this.mBazaarValue -= this.mTrashValue;
    this.mBazaarValue = Math.round(this.mBazaarValue * 1000) / 1000 + 0; // + 0: no negative zero
    this.mBazaarRestValue = this.mBazaarValue;
    for (var i = 0; i < this.mGroupValues.length; ++i)
    {
      this.mBazaarRestValue -= this.mGroupBazaarValues[i];
    }
    this.mBazaarRestValue = Math.round(this.mBazaarRestValue * 1000) / 1000 + 0;
  },
  formatNumber: function(number, precision) {
    var string = number.toFixed(precision);
    return string.replace(/\.?0+$/, '');
  },
  publishCurrentBazaar: function() {
    // larger amounts: hide what is only due to rounding
    var format = x => this.formatNumber(x, Math.abs(x) < 10 ? 3 : 1);
    $('menge_' + this.mBazaarField).textContent = format(this.mBazaarValue);
    $('basarmenge_' + this.mBazaarField).textContent = format(this.mBazaarRestValue);
  },
  calculate: function()
  {
    if (isNaN(this.mBazaarTarget)) {
      return;
    }

    var fixPointFactor = (this.mNotInteger || this.mBazaarTarget % 1 !== 0) ? 1000 : 1;

    var groupsSum = 0;
    this.mGroupValues.each(function(x) {groupsSum += x});
    var groupsTarget = this.mTotal - this.mBazaarTarget - this.mTrashValue;
    var ratio = groupsTarget / groupsSum;
    if (!isFinite(ratio)) {
      // nothing to scale (all amounts zero) or an empty field: leave amounts as they are
      return;
    }
    groupsSum = 0;
    var groupValuesExact = this.mGroupValues.collect(function(x) {
      return x * ratio;
    });
    this.mResultGroupValues = groupValuesExact.collect(function(x) {
      var newX = Math.round(x*fixPointFactor) / fixPointFactor;
      groupsSum += newX;
      return newX;
    });


    // in case of decimals, do the rounding on 1e-3, scale up, do it in integer, then scale down
    // local: mBazaarValue still belongs to the amounts currently entered
    var bazaarValue = Math.round((this.mTotal - this.mTrashValue - groupsSum) * fixPointFactor);
    this.mBazaarTarget = Math.round(this.mBazaarTarget * fixPointFactor);
    // rounding fix-up: make array with same length initialized to zero
    var roundingDistribution = this.mGroupValues.collect(function(x) {return 0;});
    while (bazaarValue != this.mBazaarTarget) {
      // bazaar rest from rounding
      // direction +1: need to distribute more to groups
      var direction = (bazaarValue - this.mBazaarTarget > 0) ? 1 : -1;

      const shuffleArray /* Fisher-Yates */ = array => {
        for (let i = array.length - 1; i > 0; --i) {
          const j = Math.floor(Math.random() * (i + 1));
          [array[i], array[j]] = [array[j], array[i]];
        }
        return array;
      }

      var minBadness = Infinity;
      var iMinBadness = -1;
      for (const i of shuffleArray([...this.mGroupValues.keys()])) {
        if (this.mGroupValues[i] == 0) {
          // do not involve new groups
          continue;
        }
        var badness = Math.abs(
            (this.mResultGroupValues[i] + (roundingDistribution[i] + direction)/fixPointFactor - groupValuesExact[i])
                / groupValuesExact[i]);
        if (badness < minBadness) {
          iMinBadness = i;
          minBadness = badness;
        }
      }
      if (iMinBadness < 0) {
        break;
      }
      roundingDistribution[iMinBadness] += direction;
      bazaarValue -= direction;
    }

    for (var i = 0; i < this.mGroupValues.length; ++i) {
      this.mResultGroupValues[i] += roundingDistribution[i] / fixPointFactor;
    }
    this.mBazaarTarget /= fixPointFactor;
  },
  setUi: function(enabled) {
    $('magic_' + this.mOrderId + '_' + this.mProductId + '_style').sheet.cssRules[0].style.display = enabled ? '' : 'none';
    this.mUiEnabled = enabled;
  },
  displayResult: function() {
    for (var i = 0; i < this.mGroupFields.length; ++i) {
      $('magic_' + this.mGroupFields[i]).textContent = this.formatNumber(this.mResultGroupValues[i], 3);
    }
    $('magic_' + this.mTrashField).textContent = this.formatNumber(this.mTrashValue, 3);
    $('magic_' + this.mBazaarField).textContent = this.formatNumber(this.mBazaarTarget, 3);
  },
  applyResult: function() {
    this.setUi(false);
    for (var i = 0; i < this.mGroupFields.length; ++i) {
      $('menge_' + this.mGroupFields[i]).value = this.formatNumber(this.mResultGroupValues[i], 3);
    }
    this.handleChangedDistribution();
  },
  // target: amount to be left for the bazaar
  initUi: function(target) {
    this.fetchValues();
    this.recalcCurrentBazaar();
    this.publishCurrentBazaar();
    this.mBazaarTarget = target;
    this.calculate();
    this.displayResult();
    this.setUi(true);
  },
  calcPrice: function(price, amount) {
    return price * amount / this.mDistMult;
  },
  formatPrice: function(price) {
    return price.toFixed(2);
  },
  recalcAndShowPrices: function() {
    $('preis_' + this.mOrderId + '_' + this.mProductId).textContent = this.formatPrice(this.calcPrice(this.mVPrice, this.mTotal));
    for (var i = 0; i < this.mGroupFields.length; ++i) {
      $('preis_' + this.mGroupFields[i]).textContent = this.formatPrice(this.calcPrice(this.mEndPrice, this.mGroupValues[i] + this.mGroupBazaarValues[i]));
    }
    $('preis_' + this.mTrashField).textContent = this.formatPrice(this.calcPrice(this.mVPrice, this.mTrashValue));
    $('preis_' + this.mBazaarField).textContent = this.formatPrice(this.calcPrice(this.mVPrice, this.mBazaarRestValue));
  },
  handleChangedDistribution: function() {
    this.fetchValues();
    this.recalcCurrentBazaar();
    this.publishCurrentBazaar();
    this.recalcAndShowPrices();
    if (this.mUiEnabled) {
      this.calculate();
      this.displayResult();
    }
  }
});

// Verteilliste: Gruppe eintragen, die das Produkt weder bestellt noch bekommen hat. Die Zeile entsteht aus der unsichtbaren
// Vorlage "neue_gruppe_<bestell_id>_<produkt_id>" (distribution_view() in code/views.php); gespeichert wird mit dem Formular.
function neue_gruppe( bestell_id, produkt_id, form_id ) {
  var produkt = bestell_id + '_' + produkt_id;
  var vorlage = $( 'neue_gruppe_' + produkt );
  var liste = $( 'neue_gruppen_' + produkt );
  var zelle = liste.parentNode;
  if( zelle.getElementsByTagName( 'select' ).length )
    return;
  var auswahl = document.createElement( 'select' );
  auswahl.options.add( new Option( '(bitte Gruppe wählen)', '' ) );
  verteilliste_gruppen.each( function( g ) {
    if( ! $( 'menge_' + produkt + '_' + g[0] ) )
      auswahl.options.add( new Option( g[1], g[0] ) );
  } );
  auswahl.onchange = function() {
    if( ! auswahl.value )
      return;
    var id = auswahl.value;
    var zeile = vorlage.cloneNode( true );
    zeile.removeAttribute( 'id' );
    zeile.style.display = '';
    zeile.cells[0].textContent = auswahl.options[ auswahl.selectedIndex ].text;
    $A( zeile.getElementsByTagName( '*' ) ).each( function( e ) {
      [ 'id', 'name' ].each( function( a ) {
        if( e.getAttribute( a ) )
          e.setAttribute( a, e.getAttribute( a ).replace( 'GRUPPE', id ) );
      } );
    } );
    vorlage.parentNode.insertBefore( zeile, vorlage );
    liste.disabled = false;
    liste.value += ( liste.value ? ',' : '' ) + id;
    window[ 'magicCalculator_' + produkt ].addGroupField( produkt + '_' + id );
    window[ 'magicCalculator_' + produkt ].handleChangedDistribution();
    zelle.removeChild( auswahl );
    on_change( form_id );
    $( 'menge_' + produkt + '_' + id ).select();
  };
  zelle.appendChild( auswahl );
  auswahl.focus();
}

// Formular "In Lieferschein uebernehmen": bricht das Abschicken ab, solange die Produktgruppe fehlt, sonst waeren alle Eingaben weg
function lieferung_aufnehmen_pruefen( form ) {
  var gruppe = form.elements.produktgruppen_id;
  if( form.elements.action.value != 'aufnehmen' || ! gruppe || gruppe.value != '0' )
    return true;
  alert( 'Bitte noch eine Produktgruppe wählen.' );
  gruppe.focus();
  return false;
}

// Ersatzlieferung (formular_lieferung_aufnehmen() in code/forms.php): Verteilung an Einheit und Haken anpassen, Rest ausrechnen.
// Selbst eingetragene Mengen bleiben stehen.
function ersatz_verteilung( form_id ) {
  var form = $( 'form_' + form_id );
  var tabelle = $( 'ersatz_verteilung' );
  var felder = $A( tabelle.getElementsByTagName( 'input' ) );
  felder.each( function( e, i ) {
    e.onkeydown = function( event ) {  // Eingabetaste: naechstes Feld statt Abschicken
      if( event.keyCode != Event.KEY_RETURN )
        return;
      event.preventDefault();
      ( felder[ i + 1 ] || felder[ 0 ] ).select();
    };
  } );
  function anpassen() {
    var einheit = form.elements.verteileinheit.value;
    var passt = form.elements.umziehen.checked && einheit == tabelle.getAttribute( 'data-einheit' );
    var rest = parseFloat( form.elements.menge.value ) * ( einheit == form.elements.liefereinheit.value
      ? parseFloat( form.elements.liefermult.value )
      : parseFloat( form.elements.lv_faktor.value ) * parseFloat( form.elements.verteilmult.value ) );
    felder.each( function( e ) {
      if( ! e.selbst_eingetragen )
        e.value = passt ? e.getAttribute( 'data-original' ) : '0';
      rest -= parseFloat( e.value ) || 0;
    } );
    $$( '#ersatz_verteilung .ersatz_einheit' ).each( function( e ) { e.textContent = einheit; } );
    $( 'ersatz_rest' ).textContent = isNaN( rest ) ? '?' : String( Math.round( rest * 1000 ) / 1000 );
    $( 'ersatz_rest' ).className = rest < -0.0005 ? 'warn' : '';
  }
  // erst nach preisberechnung_vorwaerts(), das die Felder noch aendert:
  form.addEventListener( 'change', function() { setTimeout( anpassen, 0 ); } );
  tabelle.addEventListener( 'input', function( event ) {
    event.target.selbst_eingetragen = ( event.target.value.strip() != '' );  // geleert: beim Verlassen wieder der Vorschlag
    if( event.target.selbst_eingetragen )
      anpassen();
  } );
  anpassen();
}

function bound(min, x, max) {
  x = x < min ? min : x;
  x = x > max ? max : x;
  return x;
}

var SearchableSelect = Class.create({
  initialize: function(selectElement, searchInput) {
    var self = this;
    this.mSelectElement = selectElement;
    this.mSearchInput = searchInput;
    this.mListEntries = [];
    this.mVisibleEntries = [];
    this.mCaseSensitive = false;

    installTextFieldChangeHandler(
        this.mSearchInput,
        function() {self.filterList();});
    this.mSelectElement.on('change', function() {self.emitSelection();});
  },
  updateText: function(entry) {
    entry.data.setOption(entry.option);
    entry.option.memo = entry.data;
    if (this.mCaseSensitive)
      entry.searchText = entry.option.text;
    else
      entry.searchText = entry.option.text.toLowerCase();
  },
  setEntries: function(entries) {
    var self = this;
    this.mListEntries = entries.collect(function(entry) {
      return {
        data: entry,
        option: document.createElement('option')
      };
    });
    this.mListEntries.each(function(entry) {
      self.updateText(entry);
    });
    this.mVisibleEntries = this.mListEntries.clone();
    this.updateSelectElement();
  },
  appendEntry: function(entry) {
    var newListEntry = {
      data: entry,
      option: document.createElement('option')
    };
    this.mListEntries.push(newListEntry);
    this.updateText(newListEntry);
    this.filterList();
  },
  remove: function(entry) {
    var listEntry = this.mListEntries.detect(function(it) {
      return it.data === entry;
    });
    this.mListEntries = this.mListEntries.without(listEntry);
    this.mVisibleEntries = this.mVisibleEntries.without(listEntry);
    var i = this.mSelectElement.selectedIndex;
    this.updateSelectElement();
    i = bound(0, i, this.mSelectElement.options.length - 1);
    this.selectIndex(i);
  },
  selectIndex: function(index) {
    if (index === this.mSelectElement.selectedIndex)
      return;
    this.mSelectElement.selectedIndex = index;
    this.emitSelection();
  },
  select: function(entry) {
    var self = this;
    var found = false;
    this.mVisibleEntries.each(function (listEntry, index) {
      if (listEntry.data === entry) {
        self.selectIndex(index);
        found = true;
        throw $break;
      }
    });
    if (!found) {
      // remove filter
      if (this.mSearchInput.value !== '') {
        this.mSearchInput.value = '';
        this.filterList();
        this.select(entry);
      }
      /*
      // force append to visible list
      this.mListEntries.each(function (listEntry) {
        if (listEntry.data === entry) {
          self.mVisibleEntries.push(listEntry);
          self.updateSelectElement();
          self.select(entry);
          found = true;
          throw $break;
        }
      });
      */
    }
  },
  moveSelection: function(delta) {
    var oldIndex = this.mSelectElement.selectedIndex;
    var newIndex = bound(
        0,
        oldIndex + delta,
        this.mSelectElement.options.length - 1);
    if (newIndex !== oldIndex) {
      this.mSelectElement.selectedIndex = newIndex;
      this.emitSelection();
      return true;
    }
    return false;
  },
  updateEntry: function(entry) {
    var listEntry = this.mListEntries.detect(function (x) {
      return x.data === entry;
    })
    this.updateText(listEntry);
  },
  filterList: function() {
    var searchText = this.mSearchInput.value;
    if (!this.mCaseSensitive)
      searchText = searchText.toLowerCase();
    this.mVisibleEntries = this.mListEntries.findAll(function(entry) {
      return ! (searchText.length && entry.searchText.indexOf(searchText) < 0);
    });
    this.updateSelectElement();
  },
  updateSelectElement: function() {
    var self = this;
    var currentMemo = this.currentMemo();
    this.mSelectElement.innerHTML = '';
    this.mVisibleEntries.each(function(entry) {
      self.mSelectElement.appendChild(entry.option);
      if (currentMemo === entry.option.memo) {
        self.mSelectElement.selectedIndex
            = self.mSelectElement.options.length - 1;
        self.emitSelection();
      }
    });
  },
  currentMemo: function() {
    var selectedIndex = this.mSelectElement.selectedIndex;
    return selectedIndex < 0
        ? null
        : this.mSelectElement.options[selectedIndex].memo;
  },
  emitSelection: function() {
    this.mSelectElement.fire('option:selected', this.currentMemo());
  }
});

function disableAutocomplete(element) {
  element.setAttribute('autocomplete', 'off');
}

function extra_confirm(prompt, requiredConfirmation) {
  requiredConfirmation = requiredConfirmation.trim();
  const confirmation = window.prompt(prompt + `\nZur Bestätigung bitte "${requiredConfirmation}" eingeben:`)?.trim();
  if( confirmation === null )
    return false;
  const result = confirmation.toLocaleUpperCase() === requiredConfirmation.toLocaleUpperCase();
  if( !result )
    if( confirmation === '' )
      window.alert(`Nicht bestätigt! Bestätigung "${requiredConfirmation.toLocaleUpperCase()}" fehlte.`);
    else
      window.alert(`Nicht bestätigt! "${confirmation.toLocaleUpperCase()}" ist nicht "${requiredConfirmation.toLocaleUpperCase()}".`);
  return result;
}
