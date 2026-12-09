/* Správa webu: fotky z telefónu alebo počítača (viac naraz, každá sa pred odoslaním zmenší – zmizne EXIF aj GPS, HEIC sa
   zmení na JPEG – a nahrá sa zvlášť; formulár potom posiela len jej značku), kontrola veľkosti súborov pred odoslaním,
   potvrdenia, ďalší riadok cenníka, tučné písmo tlačidlom B, počítadlá znakov. Bez knižníc, v ECMAScript 5 (starší
   počítač v predajni); bez JS funguje všetko, fotky vtedy pošle formulár sám (veľkosti a typy súborov vždy kontroluje
   aj server). */
(function () {
  'use strict';
  var d = document, MB = 1048576;
  d.documentElement.className += ' js';   // prvky len pre JS (tlačidlo B, + Ďalší riadok) sa ukážu, vety pre prehliadač bez JS skryjú
  // limity nahrávania povie server (atribúty na <body>, Ui::stranka): najväčšie PDF, najväčšia fotka a najväčšia celá
  // požiadavka. Tá je vždy pod 28 MB: server Windows (IIS) väčšiu odmietne vlastnou chybovou stránkou skôr, než sa
  // dostane k správe, a majiteľ by namiesto vety videl cudziu stránku.
  function limit(meno, inak) { var v = +(d.body.getAttribute('data-max-' + meno) || 0); return v > 0 ? v : inak; }
  var MAX = { pdf: limit('pdf', 25 * MB), fotka: limit('fotka', 15 * MB), spolu: limit('spolu', 28 * MB) };
  var VETA_HEIC = 'Toto je fotka z iPhonu vo formáte HEIC a tento prehliadač ju nevie pripraviť. Pošlite si ju z iPhonu e-mailom – príde ako JPEG – a nahrajte tú. Alebo ju nahrajte v správe priamo z iPhonu.';

  // veta pri poli so súborom (namiesto odoslania, ktoré by server odmietol); prázdny text ju zmaže
  function hlas(inp, text) {
    var p = inp.parentNode, s = p.querySelector('small.zle');
    if (!text) { if (s) p.removeChild(s); return; }
    if (!s) { s = d.createElement('small'); s.className = 'zle'; s.setAttribute('role', 'alert'); p.appendChild(s); }
    s.textContent = text;
    if (p.scrollIntoView) p.scrollIntoView({ block: 'center' });
  }
  // veľkosti vybraných súborov: vráti [pole, veta], keď by ich server neprijal
  function privelke(f) {
    var spolu = 0, pocet = 0, zle = null, prve = null;
    Array.prototype.forEach.call(f.querySelectorAll('input[type=file]'), function (i) {
      var s = i.files && i.files[0], fotka = i.hasAttribute('data-fotka'), max = fotka ? MAX.fotka : MAX.pdf;
      hlas(i, '');
      if (!s) return;
      prve = prve || i; spolu += s.size; pocet++;
      if (!zle && s.size > max) zle = [i, (fotka ? 'Fotka je väčšia ako ' : 'PDF je väčšie ako ') + Math.floor(max / MB) + ' MB. '
        + (fotka ? 'Vyberte menšiu fotku.' : 'Vyberte menší súbor – na web stačí PDF uložené v nižšej kvalite.')];
    });
    // rezerva 100 kB na texty formulára
    if (!zle && prve && spolu + 100000 > MAX.spolu) zle = [prve, pocet > 1
      ? 'Súbory sú spolu príliš veľké (najviac ' + Math.floor(MAX.spolu / MB) + ' MB naraz). Nechajte vybraný len jeden, zmenu uložte a ďalší pridajte potom.'
      : 'Súbor je príliš veľký, server prijme najviac ' + Math.floor((MAX.spolu - 100000) / MB) + ' MB. Vyberte menší súbor.'];
    return zle;
  }
  // kým sa fotka pripravuje, formulár sa nedá odoslať (inak by odišla pôvodná, nezmenšená fotka)
  // tlačidlá, ktoré formulár odosielajú: vo formulári aj mimo neho (lišta dole patrí k formuláru atribútom form)
  function tlacidla(f) {
    // (id formulára atribútom: f.id by pri formulári s poľom menom „id“ vrátilo to pole)
    var von = Array.prototype.slice.call(f.querySelectorAll('button[type=submit]')), id = f.getAttribute('id');
    if (id) Array.prototype.forEach.call(d.querySelectorAll('button[type=submit][form="' + id + '"]'), function (b) { if (von.indexOf(b) < 0) von.push(b); });
    return von;
  }
  function pripravuje(f, o) {
    if (!f) return;
    f._pripravuje = Math.max(0, (f._pripravuje || 0) + o);
    if (f.hasAttribute('data-odoslane')) return;
    tlacidla(f).forEach(function (b) { b.disabled = f._pripravuje > 0; });
  }

  // mená polí, ktoré majiteľ zmenil (proti hodnotám, s ktorými sa formulár otvoril). Keď sa úprava neuloží, lebo ju
  // medzitým zmenilo iné okno alebo zariadenie, server ich vráti (data-obnovit) a doplnia sa do formulára, ktorý už
  // ukazuje aktuálny stav; ostatné polia ostanú aktuálne, takže druhé odoslanie cudziu zmenu neprepíše.
  function zmenene(f) {
    var m = {};
    Array.prototype.forEach.call(f.elements, function (el) {
      if (!el.name || /^_|^a$|\[\]$/.test(el.name) || /^(file|hidden|submit|button)$/.test(el.type)) return;
      var zm = el.type === 'checkbox' || el.type === 'radio' ? el.checked !== el.defaultChecked
        : el.tagName === 'SELECT' ? Array.prototype.some.call(el.options, function (o) { return o.selected !== o.defaultSelected; })
        : el.value !== el.defaultValue;
      if (zm) m[el.name] = 1;
    });
    return Object.keys(m);
  }

  // potvrdenie pred nebezpečným úkonom, kontrola súborov, ochrana pred dvojitým odoslaním
  d.addEventListener('submit', function (e) {
    var f = e.target, t = f.getAttribute('data-potvrdit'), z, zm;
    if (f._pripravuje) { e.preventDefault(); return; }
    if ((z = privelke(f))) { e.preventDefault(); hlas(z[0], z[1]); return; }
    if (t && !window.confirm(t)) { e.preventDefault(); return; }
    if ((zm = zmenene(f)).length) {
      z = f.querySelector('input[name=_zmenene]');
      if (!z) { z = d.createElement('input'); z.type = 'hidden'; z.name = '_zmenene'; f.appendChild(z); }
      z.value = zm.join('\n');
    }
    // tlačidlo, ktorým sa odosiela (formulár s dvoma tlačidlami uloženia: Pozrieť a zverejniť / Uložiť a zmeniť ešte niečo)
    var b = e.submitter && e.submitter.type === 'submit' ? e.submitter : tlacidla(f)[0];
    if (b && !f.hasAttribute('data-odoslane')) {
      f.setAttribute('data-odoslane', '1');
      setTimeout(function () { tlacidla(f).forEach(function (x) { x.disabled = true; }); b.textContent = 'Čakajte…'; }, 0);
    }
    else if (b) e.preventDefault();
  });
  // počítadlo znakov: text sa nikdy neoreže (S7); nad limitom počítadlo zčervená a povie, o koľko skrátiť
  function pocitadla(koren) {
    Array.prototype.forEach.call(koren.querySelectorAll('[data-pocitadlo]'), function (p) {
      var s = d.createElement('small'), max = +(p.getAttribute('data-max') || p.getAttribute('maxlength'));
      if (!max) return;
      s.className = 'pocet'; s.setAttribute('aria-live', 'polite');
      p.parentNode.appendChild(s);
      function obnov() {
        var n = p.value.length, nad = n - max;
        s.textContent = n + ' / ' + max + ' znakov' + (nad > 0 ? ' – skráťte o ' + nad : '');
        s.classList.toggle('prilis', nad > 0);
      }
      p.addEventListener('input', obnov); obnov();
    });
  }
  pocitadla(d);
  // riadky cenníka (akcia aj novinka) a riadky na obrazovke časti stránky (tabuľka, výrobky, parametre): ↑ ↓ posunú riadok medzi susedmi (poradie
  // posiela formulár v poradí na obrazovke), „+“ pridá nový riadok zo vzoru <template> – kľúč vo vzore (__N__) dostane
  // nové číslo n1, n2, …; zaškrtnuté „Odstrániť“ riadok len zosvetlí (odstráni sa až pri uložení)
  d.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-hore],[data-dole],[data-pridaj]');
    if (!t) return;
    if (t.hasAttribute('data-pridaj')) {
      var zoz = d.getElementById(t.getAttribute('data-pridaj')), vzor = zoz && zoz.querySelector('template[data-kluc]');
      if (!vzor) return;
      // cenník: prázdny riadok navyše (bez JS viditeľný, s JS skrytý) sa najprv len ukáže
      var skryty = zoz.querySelector('.navyse');
      if (skryty) { skryty.className = skryty.className.replace(/\s*navyse/, ''); var prve = skryty.querySelector('input:not([type=hidden])'); if (prve) prve.focus(); return; }
      var k = +(zoz.getAttribute('data-dalsi') || 1), obal = d.createElement('div');
      zoz.setAttribute('data-dalsi', k + 1);
      obal.innerHTML = vzor.innerHTML.split(vzor.getAttribute('data-kluc')).join('n' + k);
      var novy = obal.firstElementChild;
      zoz.appendChild(novy);
      pocitadla(novy);
      var pole = novy.querySelector('input:not([type=hidden]),textarea');
      if (pole) pole.focus();
      return;
    }
    var r = t.closest('[data-riadok]'), dalsi = function (x, smer) { do { x = smer < 0 ? x.previousElementSibling : x.nextElementSibling; } while (x && !x.hasAttribute('data-riadok')); return x; };
    if (!r) return;
    var s = dalsi(r, t.hasAttribute('data-hore') ? -1 : 1);
    if (!s) return;
    if (t.hasAttribute('data-hore')) r.parentNode.insertBefore(r, s); else r.parentNode.insertBefore(s, r);
    t.focus();
    if (r.scrollIntoView) r.scrollIntoView({ block: 'nearest' });
  });
  d.addEventListener('change', function (e) {
    var c = e.target;
    if (c.hasAttribute && c.hasAttribute('data-zmazat')) { var r = c.closest('[data-riadok]'); if (r) r.classList.toggle('zmazany', c.checked); }
  });
  // tlačidlo B pri texte: označené slová dostanú z každej strany dve hviezdičky (na webe tučné písmo); pri slovách,
  // ktoré už tučné sú, ich odoberie. Výber cez viac riadkov sa označí po riadkoch (tučné písmo nejde cez odsek).
  d.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-tucne]');
    if (!b) return;
    var p = d.getElementById(b.getAttribute('data-tucne')), rada = b.parentNode.querySelector('small');
    if (!p || typeof p.selectionStart !== 'number') return;
    var z = p.selectionStart, k = p.selectionEnd, v = p.value;
    while (z < k && /\s/.test(v.charAt(z))) z++;
    while (k > z && /\s/.test(v.charAt(k - 1))) k--;
    if (z === k) { if (rada) rada.textContent = 'Najprv v texte označte slová, ktoré majú byť tučné. Potom ťuknite na B.'; p.focus(); return; }
    var pred = v.slice(0, z), vyber = v.slice(z, k), za = v.slice(k), nove;
    if (/^\*\*[^\n]*\*\*$/.test(vyber) && vyber.length > 4) nove = vyber.slice(2, -2);
    else if (/\*\*$/.test(pred) && /^\*\*/.test(za) && vyber.indexOf('\n') < 0) { pred = pred.slice(0, -2); za = za.slice(2); nove = vyber; }
    else nove = vyber.split('\n').map(function (r) { var t = r.replace(/^\s+|\s+$/g, ''); return t ? r.replace(t, '**' + t.replace(/\*\*/g, '') + '**') : r; }).join('\n');
    p.value = pred + nove + za;
    p.focus();
    if (p.setSelectionRange) p.setSelectionRange(pred.length, pred.length + nove.length);
    if (rada) rada.textContent = 'Slová medzi hviezdičkami budú na webe tučné.';
    p.dispatchEvent(new Event('input', { bubbles: true }));
  });
  // tlačidlá so slovom v hranatých zátvorkách ([otváracie hodiny], [zľava kartou] …): vložia ho do textu na miesto kurzora
  d.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-vloz]');
    if (!b) return;
    var p = d.getElementById(b.getAttribute('data-pole')), s = b.getAttribute('data-vloz');
    if (!p) return;
    var z = typeof p.selectionStart === 'number' ? p.selectionStart : p.value.length, k = typeof p.selectionEnd === 'number' ? p.selectionEnd : z;
    var pred = p.value.slice(0, z), medzera = pred && !/\s$/.test(pred) ? ' ' : '';
    p.value = pred + medzera + s + p.value.slice(k);
    var n = z + medzera.length + s.length;
    p.focus();
    if (p.setSelectionRange) p.setSelectionRange(n, n);
    p.dispatchEvent(new Event('input', { bubbles: true }));
  });
  // úprava, ktorá sa neuložila: zmenené polia späť do toho istého formulára (rovnaký úkon a rovnaká akcia, album či fotka)
  (function () {
    var ob = d.body.getAttribute('data-obnovit');
    if (!ob) return;
    try { ob = JSON.parse(ob); } catch (e) { return; }
    Array.prototype.some.call(d.forms, function (f) {
      var a = f.querySelector('input[name=a]');
      if (!a || a.value !== ob.a) return false;
      for (var k in ob.kluc) { var x = f.querySelector('input[name="' + k + '"]'); if (!x || x.value !== ob.kluc[k]) return false; }
      Object.keys(ob.polia).forEach(function (meno) {
        var v = ob.polia[meno];
        Array.prototype.forEach.call(f.elements, function (el) {
          if (el.name !== meno) return;
          if (el.type === 'checkbox' || el.type === 'radio') el.checked = v !== null && el.value === v;
          else if (v !== null) el.value = v;
          el.dispatchEvent(new Event('input', { bubbles: true }));
        });
      });
      return true;
    });
  })();
  // vybraný súbor: stará veta o veľkosti zmizne
  Array.prototype.forEach.call(d.querySelectorAll('input[type=file]'), function (inp) {
    inp.addEventListener('change', function () { hlas(inp, ''); });
  });

  // ---------- fotky: zmenšenie a nahrávanie po jednej ----------
  // Fotka sa pripraví v prehliadači (najviac 2400 px, JPEG 0,9, biela pod priehľadnosťou) a nahrá sa hneď, každá vlastnou
  // požiadavkou (index.php?s=fotka-nahrat). Server vráti značku; tá ide do skrytého poľa a formulár ju pošle pri uložení.
  // Starý prehliadač bez FormData: fotky pošle formulár sám (najviac 3 naraz, veta pri poli ostane viditeľná).
  var FRONTA = !!(window.FormData && window.XMLHttpRequest && window.File && window.URL && URL.createObjectURL);
  if (FRONTA) d.documentElement.className += ' js-fronta';
  function jeHeic(f) { return /hei[cf]/i.test(f.type || '') || /\.hei[cf]$/i.test(f.name || ''); }
  // zmenší fotku; hotovo(blob alebo null, veta): null s vetou = fotka sa nedá pripraviť (HEIC), blob = čo sa má nahrať
  function zmensi(f, hotovo) {
    var koniec = false, cas, slub;
    function von(b, veta) { if (koniec) return; koniec = true; clearTimeout(cas); hotovo(b, veta); }
    if (!window.createImageBitmap || !d.createElement('canvas').toBlob) { von(f); return; }                    // starý prehliadač: pôvodná fotka
    if (f.size < 400000 && /jpe?g|png|webp/.test(f.type || '')) { von(f); return; }                              // malá fotka ide tak, ako je
    cas = setTimeout(function () { von(f); }, 30000);                                                            // prehliadač neodpovedá: pôvodná fotka
    try { slub = createImageBitmap(f, { imageOrientation: 'from-image' }); } catch (e) { von(f); return; }
    slub.then(function (bmp) {
      var k = Math.min(1, 2400 / Math.max(bmp.width, bmp.height)), c = d.createElement('canvas'), x;
      c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
      x = c.getContext('2d');
      // JPEG nemá priehľadnosť: priehľadné miesta (PNG, WebP) by boli čierne, preto je pod fotkou biela (ako na serveri)
      x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
      x.drawImage(bmp, 0, 0, c.width, c.height);
      c.toBlob(function (blob) { von(blob || f); }, 'image/jpeg', 0.9);
    })['catch'](function () {
      // fotku z iPhonu (HEIC), ktorú prehliadač nevie otvoriť, by server odmietol: povie sa to hneď a nič sa neodošle
      if (jeHeic(f)) von(null, VETA_HEIC); else von(f);
    });
  }
  function meno(f) { return (f.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg'; }
  // otočí pripravenú fotku o štvrť kruhu doprava (leták odfotený naležato); hotovo(blob alebo null)
  var OTOC = !!(window.createImageBitmap && d.createElement('canvas').toBlob);
  function otocBlob(b, hotovo) {
    var slub;
    try { slub = createImageBitmap(b, { imageOrientation: 'from-image' }); } catch (e) { hotovo(null); return; }
    slub.then(function (bmp) {
      var c = d.createElement('canvas'), x;
      c.width = bmp.height; c.height = bmp.width;
      x = c.getContext('2d');
      x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
      x.translate(c.width, 0); x.rotate(Math.PI / 2);
      x.drawImage(bmp, 0, 0);
      c.toBlob(function (blob) { hotovo(blob || null); }, 'image/jpeg', 0.9);
    })['catch'](function () { hotovo(null); });
  }

  function Nahrat(obal) {
    var inp = obal.querySelector('input[type=file]'), form = inp.form, zoz = obal.querySelector('.fotky-mriezka.nove');
    var viac = obal.getAttribute('data-nahrat') === 'viac', povinne = inp.required, fronta = [], bezi = false, spolu = 0, hotove = 0;
    // pole, ktoré prijme fotku aj PDF (leták akcie): PDF sa odovzdá poľu na PDF v tom istom formulári (data-aj-pdf = jeho
    // meno) a odíde s formulárom; fotka ide frontou ako inde. Len v prehliadači, ktorý vie súbor do poľa vložiť.
    var pdfPole = null;
    (function () {
      var m = obal.getAttribute('data-aj-pdf'), x = m && form && form.elements ? form.elements[m] : null;
      if (!x || x.type !== 'file' || !window.DataTransfer) return;
      try { new DataTransfer(); } catch (e) { return; }
      pdfPole = x; inp.multiple = true;
      inp.setAttribute('accept', inp.getAttribute('accept') + ',application/pdf,.pdf');
      var rada = d.createElement('small'); rada.className = 'aj-pdf-veta'; rada.textContent = 'Môžete naraz vybrať fotku letáku aj leták v PDF.';
      inp.parentNode.appendChild(rada);
    })();
    function jePdf(f) { return f.type === 'application/pdf' || /\.pdf$/i.test(f.name || ''); }
    // z výberu vyberie PDF (prvé odovzdá poľu na PDF) a vráti ostatné súbory
    function odovzdajPdf(subory) {
      var zoznam = Array.prototype.slice.call(subory || []);
      if (!pdfPole) return zoznam;
      var pdf = zoznam.filter(jePdf);
      if (pdf.length) {
        try {
          var dt = new DataTransfer(); dt.items.add(pdf[0]); pdfPole.files = dt.files;
          pdfPole.dispatchEvent(new Event('change', { bubbles: true }));
          var v = obal.querySelector('.pdf-vybrane');
          if (!v) { v = d.createElement('small'); v.className = 'pdf-vybrane fronta-stav'; v.setAttribute('role', 'status'); obal.appendChild(v); }
          v.textContent = 'PDF je vybrané: ' + (pdf[0].name || 'leták.pdf') + '. Uloží sa spolu s akciou.';
        } catch (e) { hlas(inp, 'PDF vyberte v poli na PDF nižšie.'); }
      }
      return zoznam.filter(function (f) { return !jePdf(f); });
    }
    var stav = obal.querySelector('.fronta-stav');   // veta o fotkách, ktoré ostali vybrané po neuloženom formulári (Ui.php), sa prepíše
    function povedz(text) {
      if (!stav) { stav = d.createElement('small'); stav.className = 'fronta-stav'; stav.setAttribute('role', 'status'); zoz.parentNode.insertBefore(stav, zoz.nextSibling); }
      stav.textContent = text;
    }
    // koľko fotiek čaká na uloženie: podľa toho pole nie je povinné a formulár ukáže tlačidlá uloženia
    function prepocitaj() {
      var n = zoz.querySelectorAll('li.hotova').length;
      inp.required = povinne && n === 0;
      if (form) { if (form.querySelectorAll('.fotky-mriezka.nove li.hotova').length) form.classList.add('ma-nove'); else form.classList.remove('ma-nove'); }
      return n;
    }
    function dlazdica(f) {
      var li = d.createElement('li'), img = d.createElement('img'), s = d.createElement('span');
      li.className = 'caka'; s.className = 'priebeh'; s.textContent = 'čaká';
      img.alt = ''; img.width = 104; img.height = 104;   // popis dostane až s náhľadom (fotka, ktorú prehliadač neotvorí, ostane bez obrázka)
      li.appendChild(img); li.appendChild(s);
      zoz.appendChild(li);
      return li;
    }
    function zla(p, veta, znova) {
      p.li.className = 'caka zla';
      var s = p.li.querySelector('.priebeh'); s.textContent = veta; s.setAttribute('role', 'alert');
      if (znova) {
        var b = d.createElement('button'); b.type = 'button'; b.className = 'tl maly'; b.textContent = 'Skúsiť znova';
        b.addEventListener('click', function () { p.li.className = 'caka'; s.textContent = 'čaká'; s.removeAttribute('role'); p.li.removeChild(b); spolu++; fronta.push(p); pripravuje(form, 1); dalsia(); });
        p.li.appendChild(b);
      }
      var x = d.createElement('button'); x.type = 'button'; x.className = 'zrus'; x.setAttribute('data-zrus', ''); x.setAttribute('aria-label', 'Zrušiť túto fotku'); x.textContent = '×';
      if (!p.li.querySelector('.zrus')) p.li.appendChild(x);
    }
    function posli(p) {
      // názov z formulára (aj z poľa, ktoré k formuláru patrí atribútom form) dá súboru zrozumiteľné meno
      var x = new XMLHttpRequest(), fd = new FormData(), t = form && form.querySelector('input[name=_t]'), n = form && form.elements ? form.elements.nazov : null;
      fd.append('a', 'fotka-nahrat'); fd.append('_t', t ? t.value : '');
      fd.append('miesto', obal.getAttribute('data-miesto')); fd.append('pole', obal.getAttribute('data-pole'));
      if (n && typeof n.value === 'string' && n.value) fd.append('nazov', n.value);
      fd.append('foto', p.blob, p.meno);
      x.open('POST', 'index.php?s=fotka-nahrat');
      x.timeout = 180000;
      if (x.upload) x.upload.onprogress = function (e) { if (e.lengthComputable) p.li.querySelector('.priebeh').textContent = 'nahrávam ' + Math.round(e.loaded / e.total * 100) + ' %'; };
      x.onload = function () {
        var o = null;
        try { o = JSON.parse(x.responseText); } catch (e) {}
        if (!o || typeof o.ok !== 'boolean') { zla(p, 'Fotku sa nepodarilo nahrať.', true); hotovo(p, false); return; }
        if (!o.ok) { zla(p, o.veta || 'Fotku sa nepodarilo nahrať.', false); hotovo(p, false); return; }
        var h = d.createElement('input'); h.type = 'hidden'; h.name = obal.getAttribute('data-znacka'); h.value = o.t;
        p.li.className = 'caka hotova'; p.li.setAttribute('data-kb', Math.round(p.blob.size / 1024));   // koľko sa naozaj nahralo
        var pr = p.li.querySelector('.priebeh'); if (pr) p.li.removeChild(pr);
        p.li.appendChild(h);
        Array.prototype.forEach.call(p.li.querySelectorAll('.zrus,.otoc'), function (b) { p.li.removeChild(b); });   // (po Skúsiť znova ostalo staré ×)
        var z = d.createElement('button'); z.type = 'button'; z.className = 'zrus'; z.setAttribute('data-zrus', ''); z.setAttribute('aria-label', 'Zrušiť túto fotku'); z.textContent = '×';
        p.li.appendChild(z);
        if (OTOC) {
          var ot = d.createElement('button'); ot.type = 'button'; ot.className = 'otoc'; ot.setAttribute('aria-label', 'Otočiť fotku doprava'); ot.title = 'Otočiť fotku doprava'; ot.textContent = '↻';
          ot.addEventListener('click', function () { otoc(p); });
          p.li.appendChild(ot);
        }
        if (o.varovanie) { var v = d.createElement('small'); v.className = 'varovanie'; v.textContent = o.varovanie; zoz.parentNode.insertBefore(v, zoz.nextSibling); }
        p.kB = Math.round(p.blob.size / 1024);
        hotovo(p, true);
      };
      x.onerror = x.ontimeout = function () { zla(p, 'Fotku sa nepodarilo nahrať. Skontrolujte pripojenie.', true); hotovo(p, false); };
      x.send(fd);
    }
    // Otočiť: značka neotočenej fotky sa zahodí, fotka sa vo fronte otočí a nahrá znova
    function otoc(p) {
      Array.prototype.forEach.call(p.li.querySelectorAll('input[type=hidden],.zrus,.otoc,.priebeh'), function (x) { p.li.removeChild(x); });
      var s = d.createElement('span'); s.className = 'priebeh'; s.textContent = 'čaká';
      p.li.className = 'caka'; p.li.appendChild(s);
      p.otocit = true; spolu++; pripravuje(form, 1); prepocitaj();
      fronta.push(p); dalsia();
    }
    function hotovo(p, ok) {
      if (ok) hotove++;
      pripravuje(form, -1);
      bezi = false;
      var n = prepocitaj();
      if (fronta.length) { dalsia(); return; }
      // (n = všetky pripravené fotky tohto poľa, aj z predošlého výberu)
      povedz(spolu === 1 && ok && n < 2 ? 'Fotka je pripravená (' + p.kB + ' kB).' + (OTOC && !viac && !(form && form.hasAttribute('data-po-nahrati')) ? ' Ak leží nabok, otočte ju šípkou ↻.' : '') : hotove === spolu ? 'Fotky sú pripravené (' + n + ').' : hotove ? 'Pripravené fotky: ' + hotove + ' z ' + spolu + '. Ostatné sa nepodarili.' : '');
      spolu = 0; hotove = 0;
      // hárok fotky: po výbere sa fotka hneď vymení (formulár sa odošle sám)
      if (ok && n && form && form.hasAttribute('data-po-nahrati') && !form._pripravuje) { if (form.requestSubmit) form.requestSubmit(); else form.submit(); }
    }
    function dalsia() {
      if (bezi || !fronta.length) return;
      bezi = true;
      var p = fronta.shift();
      povedz(spolu > 1 ? 'Nahrávam fotky: ' + (spolu - fronta.length) + ' z ' + spolu + '…' : 'Pripravujem fotku…');
      p.li.querySelector('.priebeh').textContent = p.otocit ? 'otáčam' : 'pripravujem';
      if (p.otocit) {
        p.otocit = false;
        otocBlob(p.blob, function (blob) {
          if (!blob) { zla(p, 'Fotku sa nepodarilo otočiť. Vyberte ju znova.', false); hotovo(p, false); return; }
          p.blob = blob; p.meno = meno({ name: p.meno });
          try { p.li.querySelector('img').src = URL.createObjectURL(blob); } catch (e) {}
          posli(p);
        });
        return;
      }
      if (p.blob) { posli(p); return; }
      zmensi(p.subor, function (blob, veta) {
        if (!blob) { zla(p, veta, false); hotovo(p, false); return; }
        if (blob.size > MAX.fotka) { zla(p, 'Fotka je väčšia ako ' + Math.floor(MAX.fotka / MB) + ' MB. Vyberte menšiu fotku.', false); hotovo(p, false); return; }
        p.blob = blob; p.meno = blob === p.subor ? (p.subor.name || 'foto.jpg') : meno(p.subor);
        try { var im = p.li.querySelector('img'); im.src = URL.createObjectURL(blob); im.alt = 'Vybraná fotka'; } catch (e) {}
        posli(p);
      });
    }
    function pridaj(subory) {
      var zoznam = Array.prototype.slice.call(subory || []);
      if (!zoznam.length) return;
      if (!viac) {   // jedna fotka: nový výber nahradí predošlý
        zoznam = zoznam.slice(0, 1);
        Array.prototype.forEach.call(zoz.querySelectorAll('li'), function (li) { zoz.removeChild(li); });
      }
      zoznam.forEach(function (f) { spolu++; pripravuje(form, 1); fronta.push({ subor: f, li: dlazdica(f) }); });
      dalsia();
    }
    inp.addEventListener('change', function () {
      var f = Array.prototype.slice.call(inp.files || []);
      inp.value = '';   // fotky idú frontou, nie s formulárom; ten istý súbor sa dá vybrať znova
      pridaj(odovzdajPdf(f));
    });
    // počítač: fotky sa dajú na pole pretiahnuť myšou
    obal.addEventListener('dragover', function (e) { e.preventDefault(); obal.classList.add('nad'); });
    obal.addEventListener('dragleave', function () { obal.classList.remove('nad'); });
    obal.addEventListener('drop', function (e) {
      e.preventDefault(); obal.classList.remove('nad');
      pridaj(Array.prototype.filter.call(odovzdajPdf((e.dataTransfer && e.dataTransfer.files) || []), function (f) { return /^image\//.test(f.type) || jeHeic(f); }));
    });
    obal._pridaj = pridaj; obal._prepocitaj = prepocitaj;
    prepocitaj();
    // fotka vybraná skôr, než sa pole pripravilo (prehliadač ju po návrate na stránku nechal v poli): ide do fronty tiež
    if (inp.files && inp.files.length) { var uz = Array.prototype.slice.call(inp.files); inp.value = ''; pridaj(uz); }
  }
  // pripraví všetky polia na fotky, ktoré ešte frontu nemajú
  function pripravPolia() {
    Array.prototype.forEach.call(d.querySelectorAll('.nahrat[data-nahrat]'), function (o) { if (!o._pridaj && o.querySelector('input[type=file]') && o.querySelector('.fotky-mriezka.nove')) Nahrat(o); });
  }
  if (FRONTA) {
    pripravPolia();
    // riadky pridané tlačidlom „+“ (nový výrobok) majú vlastné pole na fotku: pripraví sa hneď pri tom istom ťuknutí
    // (obsluha, ktorá riadok pridáva, je zapísaná vyššie, takže beží pred touto)
    d.addEventListener('click', function (e) {
      var t = e.target.closest && e.target.closest('[data-pridaj]');
      if (t) pripravPolia();
    });
    // počítač: obrázok zo schránky (Ctrl+V) ide do poľa na fotky, v ktorom je kurzor, alebo do jediného na obrazovke
    d.addEventListener('paste', function (e) {
      var f = Array.prototype.filter.call((e.clipboardData && e.clipboardData.files) || [], function (x) { return /^image\//.test(x.type); });
      if (!f.length) return;
      var vsetky = d.querySelectorAll('.nahrat[data-nahrat]'), o = d.activeElement && d.activeElement.closest ? d.activeElement.closest('.nahrat[data-nahrat]') : null;
      if (!o && vsetky.length === 1) o = vsetky[0];
      if (o && o._pridaj) { e.preventDefault(); o._pridaj(f); }
    });
  }
  // Zrušiť vybranú fotku, ktorá čaká na uloženie
  d.addEventListener('click', function (e) {
    var z = e.target.closest && e.target.closest('[data-zrus]');
    if (!z) return;
    var kus = z.closest('li'), o = z.closest('.nahrat');
    if (kus && kus.parentNode) kus.parentNode.removeChild(kus);
    if (o && o._prepocitaj) o._prepocitaj();
    // nič vybrané neostalo: veta o pripravených fotkách už neplatí
    var st = o && o.querySelector('.fronta-stav');
    if (st && !o.querySelector('.fotky-mriezka.nove li')) st.textContent = '';
  });
  // náhľady v mriežke: výrez okolo najdôležitejšieho miesta fotky (štýl sa nastavuje tu, stránka vložené štýly nemá)
  Array.prototype.forEach.call(d.querySelectorAll('img[data-pos]'), function (i) { i.style.objectPosition = i.getAttribute('data-pos'); });
  // hárok fotky: ťuknutie na veľkú fotku označí, čo musí byť vždy vidieť (bod); výber hore / v strede / dole ostáva.
  // Miesto patrí k formuláru s popisom fotky: uloží ho Uložiť miesto aj obe tlačidlá uloženia dole.
  Array.prototype.forEach.call(d.querySelectorAll('[data-stred]'), function (obal) {
    var img = obal.querySelector('img'), bod = obal.querySelector('.bod'), f = d.getElementById('f-popis');
    if (!img || !bod || !f || !f.elements.bx || !f.elements.x) return;
    function ukaz(x, y) { bod.style.left = x + '%'; bod.style.top = y + '%'; bod.hidden = false; }
    function blizko(v) { return v < 34 ? '0' : v > 66 ? '100' : '50'; }
    ukaz(+bod.getAttribute('data-x'), +bod.getAttribute('data-y'));
    obal.classList.add('tukaci');
    img.addEventListener('click', function (e) {
      var r = img.getBoundingClientRect();
      var x = Math.max(0, Math.min(100, Math.round((e.clientX - r.left) / r.width * 100))), y = Math.max(0, Math.min(100, Math.round((e.clientY - r.top) / r.height * 100)));
      ukaz(x, y);
      f.elements.bx.value = x; f.elements.by.value = y;
      f.elements.x.value = blizko(x); f.elements.y.value = blizko(y);
    });
    // ručný výber má prednosť pred skorším ťuknutím
    ['x', 'y'].forEach(function (k) { f.elements[k].addEventListener('change', function () { f.elements.bx.value = ''; f.elements.by.value = ''; ukaz(+f.elements.x.value, +f.elements.y.value); }); });
  });
})();
