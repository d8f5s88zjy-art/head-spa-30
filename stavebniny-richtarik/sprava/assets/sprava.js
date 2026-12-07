/* Správa webu: zmenšenie fotky v telefóne pred odoslaním (zmizne EXIF aj GPS, HEIC sa zmení na JPEG), kontrola veľkosti
   súborov pred odoslaním, potvrdenia, ďalší riadok ceny, počítadlá znakov. Bez knižníc; bez JS funguje všetko okrem
   zmenšenia fotky v telefóne (veľkosti a typy súborov vždy kontroluje aj server). */
(function () {
  'use strict';
  var d = document, MB = 1048576;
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
  function pripravuje(f, o) {
    if (!f) return;
    f._pripravuje = Math.max(0, (f._pripravuje || 0) + o);
    if (f.hasAttribute('data-odoslane')) return;
    Array.prototype.forEach.call(f.querySelectorAll('button[type=submit]'), function (b) { b.disabled = f._pripravuje > 0; });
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
    var b = f.querySelector('button[type=submit]');
    if (b && !f.hasAttribute('data-odoslane')) { f.setAttribute('data-odoslane', '1'); setTimeout(function () { b.disabled = true; b.textContent = 'Čakajte…'; }, 0); }
    else if (b) e.preventDefault();
  });
  // ďalší riadok v tabuľke cien
  d.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-pridaj-riadok]');
    if (!b) return;
    var fs = b.closest('fieldset'), riadky = fs.querySelector('.riadky'), posl = riadky.lastElementChild;
    if (!posl) return;
    var novy = posl.cloneNode(true), n = riadky.children.length;
    Array.prototype.forEach.call(novy.querySelectorAll('input'), function (i) { i.value = ''; i.name = i.name.replace(/\[r\]\[\d+\]/, '[r][' + n + ']'); });
    riadky.appendChild(novy);
    novy.querySelector('input').focus();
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
  // riadky na obrazovke bloku (cenník, tabuľka, fotky, výrobky, parametre): ↑ ↓ posunú riadok medzi susedmi (poradie
  // posiela formulár v poradí na obrazovke), „+“ pridá nový riadok zo vzoru <template> – kľúč vo vzore (__N__) dostane
  // nové číslo n1, n2, …; zaškrtnuté „Odstrániť“ riadok len zosvetlí (odstráni sa až pri uložení)
  d.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-hore],[data-dole],[data-pridaj]');
    if (!t) return;
    if (t.hasAttribute('data-pridaj')) {
      var zoz = d.getElementById(t.getAttribute('data-pridaj')), vzor = zoz && zoz.querySelector('template[data-kluc]');
      if (!vzor) return;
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
  // fotka: zmenšenie v telefóne na najviac 2400 px a JPEG 0,9
  Array.prototype.forEach.call(d.querySelectorAll('input[data-fotka]'), function (inp) {
    var stav = null, poradie = 0;
    inp.addEventListener('change', function () {
      var f = inp.files && inp.files[0], form = inp.form, moje = ++poradie, hotovo = false, cas, slub;
      if (stav) stav.textContent = '';
      if (!f || !window.createImageBitmap || !window.DataTransfer || f.size < 400000 && /jpe?g|png|webp/.test(f.type)) return;
      if (!stav) { stav = d.createElement('small'); inp.parentNode.appendChild(stav); }
      stav.textContent = 'Pripravujem fotku…';
      pripravuje(form, 1);
      // koniec prípravy (aj neúspešnej): formulár sa odomkne; výsledok staršieho výberu sa už nepoužije
      function koniec(text) {
        if (hotovo) return;
        hotovo = true; clearTimeout(cas); pripravuje(form, -1);
        if (moje === poradie) stav.textContent = text;
      }
      cas = setTimeout(function () { koniec(''); }, 30000);   // prehliadač neodpovedá: odošle sa pôvodná fotka
      try { slub = createImageBitmap(f, { imageOrientation: 'from-image' }); } catch (e) { koniec(''); return; }   // starý prehliadač
      slub.then(function (bmp) {
        var k = Math.min(1, 2400 / Math.max(bmp.width, bmp.height)), c = d.createElement('canvas'), x;
        c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
        x = c.getContext('2d');
        // JPEG nemá priehľadnosť: priehľadné miesta (PNG, WebP) by boli čierne, preto je pod fotkou biela (ako na serveri)
        x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
        x.drawImage(bmp, 0, 0, c.width, c.height);
        c.toBlob(function (blob) {
          if (!blob || hotovo || moje !== poradie) { koniec(''); return; }
          var dt = new DataTransfer();
          dt.items.add(new File([blob], (f.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
          inp.files = dt.files;
          koniec('Fotka je pripravená (' + Math.round(blob.size / 1024) + ' kB).');
        }, 'image/jpeg', 0.9);
      }).catch(function () {
        // fotku z iPhonu (HEIC), ktorú prehliadač nevie otvoriť, by server odmietol: povie sa to hneď a pole sa vyprázdni
        if (moje === poradie && !hotovo && (/hei[cf]/i.test(f.type) || /\.hei[cf]$/i.test(f.name || ''))) { inp.value = ''; hlas(inp, VETA_HEIC); }
        koniec('');
      });
    });
  });
})();
