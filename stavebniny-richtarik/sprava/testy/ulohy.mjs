// Počítanie práce majiteľa: koľko ťuknutí, obrazoviek, písania a posúvania stojí 11 bežných úloh (pravidlo U8: nová
// správa nesmie byť v žiadnej úlohe horšia než dnešná). Chromium (Playwright) proti php -S na KÓPII webu, nikdy nie
// na hostingu.
//   node sprava/testy/ulohy.mjs <url koreňa> <súbor s heslom> <vstupy> <telefon|pc> <výstup.json> [<ulohy-dnes.json>] [<úlohy 1,2,…>]
// Účet Mário s heslom zo súboru musí existovať (sprava/testy/stary.mjs). Počíta sa takto: ťuknutie na tlačidlo, odkaz
// alebo do poľa = 1 (pole, do ktorého sa píše, je 1 ťuknutie bez ohľadu na dĺžku textu), výber súboru = 2 ťuknutia
// + 1 za každý súbor (otvoriť výber, ťuknúť na každý súbor, potvrdiť), potvrdenie okna = 1. Obrazovka = každé načítanie
// stránky správy. Posun = pri prvku, ktorý je pri ťuknutí aspoň o jednu výšku okna nižšie.
// Výstup: [{kod, nazov, zariadenie, mozne, tuky, obrazovky, polia, znaky, subory, posun (najväčší, vo výškach okna),
// vysledok}]. S <ulohy-dnes.json> (sprava/testy/ulohy-dnes.json: dnešné počty namerané na správe opravy 3, commit
// 1c76a831) porovná: úloha, ktorá sa dnes dá, sa musí dať aj teraz a nesmie mať viac ťuknutí ani obrazoviek. Inak kód 1.
// Úlohy píšu do webu (zverejňujú), preto bežia na vlastnej kópii. Každá ďalšia etapa opravy 4 tu upraví kroky úloh
// podľa nových obrazoviek; počty v ulohy-dnes.json sa nemenia. Ciele etáp (LIMITY: najviac ťuknutí a obrazoviek v úlohe,
// krok, ktorý musí byť na dosah bez posunu) sa strážia navyše. Etapa 1: tri fotky do galérie najviac 10 ťuknutiami.
// Etapa 2: cena v akcii najviac 5 ťuknutiami a pole ceny je vidieť bez posunu, nová akcia s letákom (fotka aj PDF), tromi
// fotkami tovaru a tromi cenami najviac 20, nová novinka s cenníkom a tromi fotkami najviac 26 ťuknutí a 6 obrazoviek,
// výmena letáku akcie (fotka aj PDF) najviac ako dnes (11). Etapa 7a (nový Domov, Zmeny, Pridať fotky): hodiny a telefón
// v jednom zverejnení najviac 8 ťuknutí a 6 obrazoviek (Uložiť a zmeniť ešte niečo vráti na Domov), vrátenie omylu
// z Domova (Naposledy zmenené → Vrátiť → Zverejniť) najviac 2 ťuknutiami; tri fotky do galérie cez Pridať fotky.
// Etapa 4a (katalóg): text výrobku Spracovanie na Ytongu najviac 9 ťuknutiami, nový výrobok s 2 fotkami najviac 14.
import { createRequire } from 'module';
import fs from 'fs';
import path from 'path';
const require = createRequire('/opt/node22/lib/node_modules/');
const { chromium } = require('playwright');
const [URL, HESLO_SUBOR, VST, ZAR, VYSTUP, DNES, LEN] = process.argv.slice(2);
if (!/^http:\/\/127\.0\.0\.1:\d+\/$/.test(URL || '')) { console.error('Len lokálna kópia (http://127.0.0.1:<port>/).'); process.exit(2); }
const HESLO = fs.readFileSync(HESLO_SUBOR, 'utf8').trim();
const TEL = ZAR === 'telefon';
const VW = TEL ? { width: 390, height: 844 } : { width: 1366, height: 768 };
const F = (f) => path.join(VST, f);
const UA_TEL = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';
const UA_PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
// úloha → ciele plánu opravy 4 (pribúdajú s etapami): najviac ťuknutí, najviac obrazoviek, krok bez posunu (jeho popis)
const LIMITY = { 1: { tuky: 5, bezPosunu: 'cena v 3. riadku tabuľky' }, 2: { tuky: 20 }, 4: { tuky: 26, obrazovky: 6 }, 5: { tuky: 9 }, 7: { tuky: 10 }, 8: { tuky: 8, obrazovky: 6 }, 9: { tuky: 2 }, 10: { tuky: 11 }, 11: { tuky: 14 } };
const ulohy = [], chyby = [];
let U = null, s = null, kontext = null, prehliadac = null;

function vypis(...a) { console.log(...a); }

async function zmeraj() {
  return s.evaluate(() => {
    const d = document.documentElement, vh = window.innerHeight;
    const vid = (el) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden'; };
    const polia = [...document.querySelectorAll('input:not([type=hidden]), textarea, select')].filter(vid);
    const tl = [...document.querySelectorAll('button, a.tl, a.dlazdica, a.riadok, summary')].filter(vid);
    const hl = [...document.querySelectorAll('.dole button, .dole a.tl')].filter(vid).map((b) => ({ t: b.textContent.trim(), y: Math.round((b.getBoundingClientRect().top + window.scrollY) / vh * 10) / 10 }));
    return {
      h1: (document.querySelector('h1') || {}).textContent || '',
      vyska_obrazoviek: Math.round(d.scrollHeight / vh * 10) / 10,
      polia: polia.length, subory: polia.filter((p) => p.type === 'file').length, tlacidla: tl.length,
      hlavne: hl, hlasky: [...document.querySelectorAll('.hlaska')].map((x) => x.innerText.replace(/\s+/g, ' ').slice(0, 400)),
      vodorovne: d.scrollWidth > window.innerWidth + 1,
      nadpisy: [...document.querySelectorAll('main h2, main legend, main summary')].map((x) => x.textContent.trim().replace(/\s+/g, ' ').slice(0, 80)),
      text: document.body.innerText.slice(0, 4000),
    };
  });
}

async function snimka(meno) {
  await s.waitForLoadState('load').catch(() => {});
  await s.waitForTimeout(150);
  const m = await zmeraj();
  if (m.vodorovne) chyby.push(`${U ? U.kod : ''} ${meno}: vodorovné posúvanie`);
  if (U) U.kroky.push(`  [obrazovka] ${m.h1} – ${m.vyska_obrazoviek} výšok okna, ${m.polia} polí, ${m.tlacidla} ťukacích prvkov`);
  return m;
}

async function hlbka(loc) {
  const l = loc.first();
  await l.waitFor({ state: 'attached', timeout: 8000 });
  return l.evaluate((el) => {
    const vh = window.innerHeight;
    if (el.closest('.hore, .karty, .caka-lista')) return 0;   // lišta hore, lišta Domov | Zmeny | Viac (panel vľavo) a lišta Čakajú zmeny sú stále viditeľné
    if (el.closest('.dole')) {           // lepkavá lišta dole: viditeľná, keď je začiatok jej formulára na obrazovke
      const f = el.closest('form:not(.inline)') || el.closest('.dole').parentElement;
      const top = f.getBoundingClientRect().top + window.scrollY;
      return Math.max(0, Math.round((top + 80 - vh) / vh * 10) / 10);
    }
    return Math.round((el.getBoundingClientRect().top + window.scrollY) / vh * 10) / 10;
  });
}

async function tuk(loc, popis, o = {}) {
  const l = typeof loc === 'string' ? s.locator(loc) : loc;
  const y = await hlbka(l);
  U.tuky++; U.hlbky[popis] = y;
  if (y >= 1) { U.posuny.push(`${popis}: ${y} výšky okna nadol`); U.posun = Math.max(U.posun, y); }
  U.kroky.push(`tuk: ${popis}${y >= 1 ? ` (posunúť ${y}× výšku okna)` : ''}`);
  if (o.nav === false) { await l.first().click(); await s.waitForTimeout(300); return; }
  await Promise.all([s.waitForNavigation({ waitUntil: 'load', timeout: 60000 }), l.first().click()]);
  U.obrazovky++;
  return snimka(o.meno || popis);
}

async function pis(loc, text, popis) {
  const l = typeof loc === 'string' ? s.locator(loc) : loc;
  const y = await hlbka(l);
  U.tuky++; U.polia++; U.znaky += text.length; U.hlbky[popis] = y;
  if (y >= 1) { U.posuny.push(`${popis}: ${y} výšky okna nadol`); U.posun = Math.max(U.posun, y); }
  U.kroky.push(`píše: ${popis} = „${text.slice(0, 60)}“${y >= 1 ? ` (posunúť ${y}×)` : ''}`);
  await l.first().fill(text);
}

async function subor(loc, subory, popis) {
  const l = typeof loc === 'string' ? s.locator(loc) : loc;
  const y = await hlbka(l);
  const zoz = Array.isArray(subory) ? subory : [subory];
  U.tuky += 2 + zoz.length;   // ťuknúť pole, ťuknúť fotku (každú), potvrdiť výber
  U.subory += zoz.length;
  U.kroky.push(`vyberie súbor: ${popis} (${zoz.map((f) => path.basename(f)).join(', ')})${y >= 1 ? ` (posunúť ${y}×)` : ''}`);
  await l.first().setInputFiles(zoz);
  // sprava.js fotku zmenší a nahrá (fronta, každá fotka zvlášť): počká sa, kým žiadna nečaká; PDF ide s formulárom
  await s.waitForTimeout(300);
  for (let i = 0; i < 600 && (await s.locator('.fotky-mriezka.nove li.caka:not(.hotova):not(.zla)').count().catch(() => 0)) > 0; i++) await s.waitForTimeout(100);
  const zle = await s.locator('.fotky-mriezka.nove li.zla').allInnerTexts().catch(() => []);   // (hárok fotky sa po výmene načíta znova)
  if (zle.length) pozn('Fotka sa nenahrala: ' + zle.join(' | ').replace(/\s+/g, ' ').slice(0, 200));
}

function pozn(t) { U.poznamky.push(t); U.kroky.push('POZNÁMKA: ' + t); vypis('   pozn:', t); }

async function domov() { await s.goto(URL + 'sprava/index.php'); await s.waitForLoadState('load'); }

async function zacni(kod, nazov) {
  U = { kod, nazov, zariadenie: ZAR, mozne: true, tuky: 0, obrazovky: 1, polia: 0, znaky: 0, subory: 0, posun: 0, posuny: [], hlbky: {}, kroky: [], poznamky: [], vysledok: '' };
  ulohy.push(U);
  vypis(`\n== ${kod} ${nazov}`);
  await domov();
  await snimka('domov');
}
function koniec(vysledok) { U.vysledok = vysledok; U.mozne = !/^NEDÁ SA/.test(vysledok); U.hotovo = /^hotovo/.test(vysledok); vypis(`   => ${vysledok}; ťuknutí ${U.tuky}, obrazoviek ${U.obrazovky}, polí ${U.polia}, znakov ${U.znaky}, súborov ${U.subory}`); }

async function verejna(cesta) { const r = await s.request.get(URL + cesta + '?x=' + Date.now()); return await r.text(); }
const text = async () => (await s.locator('main').innerText()).replace(/\s+/g, ' ');
const tlac = (t) => s.locator(`button:has-text("${t}")`);
// nový Domov (oprava 4, etapa 7a): Rýchlo a stránky webu
const rychlo = (t) => s.locator('.rychlo a', { hasText: t });
const cip = (t) => s.locator('.stranky-webu a', { hasText: t });
// obrazovky s dvoma tlačidlami uloženia (akcia, novinka, časť stránky, fotka): „Pozrieť a zverejniť“ v lište dole
const zverejnitTl = () => s.locator('.dole.par button[name=po][value=nahlad]');

async function zverejni() {
  if (await s.locator('.hlaska.chyba').count()) { pozn('Náhľad hlási chybu: ' + (await s.locator('.hlaska.chyba').first().innerText()).replace(/\s+/g, ' ').slice(0, 400)); return false; }
  await tuk(tlac('Zverejniť na webe'), 'Zverejniť na webe', { meno: 'po-zverejneni' });
  return (await text()).includes('Zmena je na webe');
}

// ---------------------------------------------------------------- úlohy
const ULOHY = {
  async 1() {
    await zacni('1', 'Zmeniť cenu v akcii (Krytina Blachotrapez, 3. riadok)');
    await tuk(rychlo('Zmeniť cenu'), 'Zmeniť cenu (Domov → Akcie)');
    await tuk(s.locator('a.riadok', { hasText: 'Krytina Blachotrapez' }), 'Krytina Blachotrapez');
    const pole = s.locator('input[name="ceny[0][r][2][cena]"]');
    const stara = await pole.inputValue();
    const nova = stara.replace(/(\d+),(\d\d)/, (m, a, b) => `${a},${String((+b + 30) % 100).padStart(2, '0')}`);
    pozn(`Stará cena v 3. riadku: ${stara}; riadok: ${await s.locator('input[name="ceny[0][r][2][polozka]"]').inputValue()}`);
    await pis(pole, nova, 'cena v 3. riadku tabuľky');
    await tuk(zverejnitTl(), 'Pozrieť a zverejniť');
    if (await tlac('Nahradiť starú cenu novou všade').count()) pozn('Náhľad ponúka „Nahradiť starú cenu novou všade“');
    const ok = await zverejni();
    const web = await verejna('akcie/krytina-blachotrapez.html');
    koniec(ok && web.includes(nova.replace(' ', ' ').split(' ')[0]) ? `hotovo, ${stara} → ${nova} na webe` : 'nepodarilo sa');
  },

  async 2() {
    const meno = TEL ? 'Tvárnice Presbeton zima' : 'Dlažba Semmelrock zima';
    await zacni('2', `Nová akcia „${meno}“ s letákom (fotka aj PDF), 3 fotkami tovaru a 3 cenami`);
    await tuk(rychlo('Nová akcia'), 'Nová akcia (Domov, Rýchlo)');
    await pis('input[name=nazov]', meno, 'Názov akcie');
    await pis('textarea[name=karta]', 'Zimná akcia na celý sortiment do konca februára. Pri odbere celej palety doprava po Nitre zdarma. Ceny s DPH.', 'Čo je v akcii a za akých podmienok');
    await subor('input[name=letak_foto]', [F('foto-1.jpg'), F('letak-akcia.pdf')], 'Vybrať leták: fotka aj PDF jedným výberom');
    if (!(await s.locator('input[name=pdf_novy]').evaluate((i) => i.files.length))) pozn('PDF sa z poľa letáku neodovzdalo poľu na PDF');
    await subor('input[name="fotky[]"]', [F('foto-2.jpg'), F('foto-3.jpg'), F('foto-4.jpg')], '+ Pridať fotky tovaru (3 naraz; prvá ide aj na malú kartu)');
    const riadky = [['Tvárnica 50 cm', '2,40 €/ks'], ['Tvárnica 40 cm', '2,10 €/ks'], ['Tvárnica 30 cm', '1,80 €/ks']];
    for (let i = 0; i < riadky.length; i++) {
      await pis(`input[name="ceny[0][r][${i}][polozka]"]`, riadky[i][0], `Výrobok ${i + 1}`);
      await pis(`input[name="ceny[0][r][${i}][cena]"]`, riadky[i][1], `Cena ${i + 1}`);
    }
    await snimka('nova-akcia-vyplnena');
    await tuk(zverejnitTl(), 'Pozrieť a zverejniť');
    const ok = await zverejni();
    const slug = TEL ? 'tvarnice-presbeton-zima' : 'dlazba-semmelrock-zima';
    const web = await verejna('akcie/index.html'), stranka = await verejna(`akcie/${slug}.html`);
    const fotiek = new Set(stranka.match(/img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+-600\.webp/g) || []).size;   // leták a tri fotky tovaru
    const karta = (web.match(new RegExp(`<a class="[^"]*" href="[^"]*${slug}\\.html">[^]*?</a>`)) || [''])[0];
    koniec(ok && web.includes(meno) && fotiek === 4 && /pdf\/s\/\d{4}\/\d{2}\/[a-z0-9-]+\.pdf/.test(stranka) && stranka.includes('1,80') && /class="thumb foto"/.test(karta)
      ? 'hotovo, akcia s letákom, PDF, 3 fotkami tovaru a 3 cenami na webe' : `nepodarilo sa (fotiek na stránke ${fotiek})`);
  },

  async 3() {
    await zacni('3', 'Zmeniť cenu v novinke Dekoračné kamene');
    await tuk(cip('Novinky'), 'Novinky (Domov)');
    await tuk(s.locator('a.riadok', { hasText: 'Dekoračné kamene' }), 'Dekoračné kamene');
    await tuk(s.locator('#ceny + p + ul a.tl', { hasText: 'Upraviť' }), 'Ceny na tejto stránke → Upraviť');
    const pole = s.locator('input[name$="[cena]"]').first();
    const stara = await pole.inputValue();
    const nova = stara.replace(/(\d+),(\d\d)/, (m, a, b) => `${a},${String((+b + 40) % 100).padStart(2, '0')}`);
    pozn(`Prvá cena v cenníku: ${stara} → ${nova}`);
    await pis(pole, nova, 'prvá cena v cenníku');
    await tuk(zverejnitTl(), 'Pozrieť a zverejniť (priamo z cenníka)');
    if (await tlac('Nahradiť starú cenu aj tam').count()) { pozn('Náhľad: stará cena ostala v texte karty/Google – ponúka „Nahradiť starú cenu aj tam“'); await tuk(tlac('Nahradiť starú cenu aj tam'), 'Nahradiť starú cenu aj tam'); }
    const ok = await zverejni();
    const web = await verejna('novinky/dekoracne-kamene.html');
    koniec(ok && web.includes(nova.split(' ')[0]) ? `hotovo, ${stara} → ${nova}` : 'nepodarilo sa');
  },

  async 4() {
    const meno = TEL ? 'Zámková dlažba Premac' : 'Obklad Stegu novinka';
    await zacni('4', `Nová novinka „${meno}“ s cenníkom a 3 fotkami`);
    await tuk(rychlo('Nová novinka'), 'Nová novinka (Domov, Rýchlo)');
    await pis('input[name=nazov]', meno, 'Názov novinky');
    await pis('textarea[name=popis]', 'Nová zámková dlažba v piatich farbách priamo na sklade v Nitre, aj s dovozom.', 'Krátky popis');
    await tuk(tlac('Ďalej: fotky'), 'Ďalej: fotky', { meno: 'krok-2' });
    await subor('input[name="foto[]"]', [F('foto-3.jpg'), F('foto-4.jpg'), F('foto-5.jpg')], '+ Pridať fotky (3 naraz)');
    await tuk(tlac('Ďalej: ceny a obsah'), 'Ďalej: ceny a obsah', { meno: 'krok-3' });
    const riadky = [['Premac sivá', 'hrúbka 6 cm', '12,90 €/m²'], ['Premac červená', 'hrúbka 6 cm', '13,50 €/m²'], ['Premac antracit', 'hrúbka 8 cm', '15,20 €/m²']];
    for (let i = 0; i < riadky.length; i++) {
      await pis(s.locator('input[name$="[nazov]"]').nth(i), riadky[i][0], `Výrobok ${i + 1}`);
      await pis(s.locator('input[name$="[pozn]"]').nth(i), riadky[i][1], `Text pod názvom ${i + 1}`);
      await pis(s.locator('input[name$="[cena]"]').nth(i), riadky[i][2], `Cena ${i + 1}`);
    }
    await pis('input[name=nadpis]', 'Cenník dlažby', 'Nadpis cenníka');
    await snimka('krok-3-vyplneny');
    await tuk(zverejnitTl(), 'Pozrieť a zverejniť');
    if (await s.locator('.hlaska.chyba').count()) pozn('Chyba: ' + (await s.locator('.hlaska.chyba').first().innerText()));
    const ok = await zverejni();
    const web = await verejna('novinky/index.html');
    const stranka = await verejna('novinky/' + (TEL ? 'zamkova-dlazba-premac' : 'obklad-stegu-novinka') + '.html');
    const fotiek = new Set(stranka.match(/img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+-600\.webp/g) || []).size;
    koniec(ok && web.includes(meno) && fotiek === 3 && stranka.includes('12,90') && stranka.includes('Cenník dlažby') ? 'hotovo, novinka s cenníkom a fotkami na webe' : `nepodarilo sa (fotiek na stránke ${fotiek})`);
  },

  async 5() {
    await zacni('5', 'Zmeniť text alebo fotku výrobku v katalógu (Ytong / Porfix)');
    await tuk(cip('Katalóg'), 'Katalóg (Domov)');
    await tuk(s.locator('ul.strom a.riadok', { hasText: 'Ytong' }), 'Ytong');
    await tuk(s.locator('a.riadok', { has: s.locator('b', { hasText: /^Výrobky/ }) }), 'časť Výrobky');
    await tuk(s.locator('ul.zoznam a.riadok', { hasText: 'Spracovanie' }), 'výrobok Spracovanie');
    const novy = 'Jednoduché spracovanie skracuje dobu výstavby. Tvárnice sa ľahko režú bežnou pílou ' + (TEL ? 'na stavbe.' : 'aj ručne.');
    await pis('textarea[name="v[r0][text]"]', novy, 'text výrobku');
    await tuk(zverejnitTl(), 'Pozrieť a zverejniť');
    const ok = await zverejni();
    const web = await verejna('katalog/murovaci-material/ytong.html');
    koniec(ok && web.includes(novy.slice(-30)) ? 'hotovo, nový text výrobku Spracovanie na webe' : 'nepodarilo sa');
  },

  async 6() {
    await zacni('6', 'Vymeniť fotku na stránke (Magic Floor, prvá fotka v galérii dekorov) fotkou z telefónu');
    await tuk(cip('Novinky'), 'Novinky (Domov)');
    await tuk(s.locator('a.riadok', { hasText: 'Magic Floor' }), 'Magic Floor');
    const m = await zmeraj();
    pozn(`Obrazovka novinky Magic Floor: ${m.vyska_obrazoviek} výšok okna; časti stránky majú malý náhľad a súhrn`);
    await tuk(s.locator('ul.zoznam.bloky a.riadok', { hasText: 'Fotky' }).first(), 'prvá časť Fotky');
    const pocet = await s.locator('.fotky-mriezka:not(.nove) li').count();
    const prva = await s.locator('.fotky-mriezka:not(.nove) img').first().getAttribute('src');
    pozn(`Časť má ${pocet} fotiek v mriežke náhľadov; výmena = ťuknúť na fotku a vybrať novú (ostane na tom istom mieste)`);
    await tuk(s.locator('.fotky-mriezka:not(.nove) a.nahlad-fotky').first(), 'prvá fotka (hárok fotky)');
    // výber novej fotky ju hneď vymení (formulár sa odošle sám) a hárok sa načíta znova
    const nav = s.waitForNavigation({ waitUntil: 'load', timeout: 60000 });
    await subor('form.vymenit input[type=file]', F('foto-1.jpg'), 'Vymeniť z telefónu alebo počítača');
    await nav; U.obrazovky++; await snimka('harok-po-vymene');
    await tuk(s.locator('.dole.par button[name=po][value=nahlad]'), 'Pozrieť a zverejniť');
    const ok = await zverejni();
    const web = await verejna('novinky/magic-floor-vynilova-podlaha.html');
    const vymenena = /img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+-600\.webp/.test(web) && !web.includes(prva.replace(/^\.\.\//, ''));
    koniec(ok && vymenena ? 'hotovo (fotka v obsahu novinky vymenená)' : 'nepodarilo sa');
    // ostatné miesta: úvod, katalóg (veľkú fotku hore akcie a novinky už možno nahrať z telefónu alebo počítača)
    pozn('Fotky na úvode, pri jednotlivých službách a v katalógu sa zatiaľ nedajú vymeniť.');
  },

  async 7() {
    await zacni('7', 'Pridať 3 fotky do galérie (album Predajňa)');
    await tuk(rychlo('Pridať fotky'), 'Pridať fotky (Domov, Rýchlo)');
    await tuk(s.locator('a.riadok', { hasText: 'Naša predajňa a sklad' }), 'Kam: Naša predajňa a sklad');
    const pocet = (x) => +((x.match(/<small>(\d+) fotograf/) || [0, 0])[1]);
    const pred = pocet(await verejna('galeria/index.html'));
    const f = s.locator('form.nove-fotky').first();
    await subor(f.locator('input[type=file]'), [F('foto-1.jpg'), F('foto-2.jpg'), F('foto-3.jpg')], '+ Pridať fotky (3 naraz, popis je nepovinný)');
    await tuk(f.locator('button[name=po][value=nahlad]'), 'Pozrieť a zverejniť');
    const ok = await zverejni();
    const web = await verejna('galeria/index.html');
    koniec(ok && pocet(web) === pred + 3 ? 'hotovo, 3 fotky v galérii' : `nepodarilo sa (fotiek ${pred} → ${pocet(web)})`);
  },

  async 8() {
    await zacni('8', 'Zmeniť otváracie hodiny (sobota do 12:30) a telefón');
    await tuk(rychlo('Hodiny a sviatky'), 'Hodiny a sviatky (Domov, Rýchlo)');
    await pis('input[name="den[6][do]"]', '12:30', 'Sobota do');
    await tuk(s.locator('.dole.par button[name=po][value=spat]'), 'Uložiť a zmeniť ešte niečo (späť na Domov)');
    if (!(await s.locator('a.caka-lista').count())) pozn('Domov po uložení hodín nemá lištu Čakajú zmeny');
    await tuk(rychlo('Telefón a adresa'), 'Telefón a adresa (Domov, Rýchlo)');
    const stary = await s.locator('input[name=mobil]').inputValue();
    await pis('input[name=mobil]', '0905 622 224', 'Mobil');
    await tuk(zverejnitTl(), 'Pozrieť a zverejniť (hodiny aj telefón)');
    const ok = await zverejni();
    const web = await verejna('kontakt.html');
    koniec(ok && web.includes('622 224') ? `hotovo, hodiny a telefón (${stary} → 0905 622 224)` : 'nepodarilo sa');
  },

  async 9() {
    await zacni('9', 'Vrátiť omyl (posledné zverejnenie: hodiny a telefón)');
    const prva = await s.locator('.naposledy li').first().innerText();
    pozn('Prvý riadok Naposledy zmenené na Domove: ' + prva.replace(/\s+/g, ' ').slice(0, 300));
    await tuk(s.locator('.naposledy li').first().locator('button', { hasText: 'Vrátiť' }), 'Vrátiť (Domov, Naposledy zmenené, posledná zmena)');
    const ok = await zverejni();
    const web = await verejna('kontakt.html');
    koniec(ok && !web.includes('622 224') ? 'hotovo, vrátené' : 'nepodarilo sa');
  },

  async 10() {
    await zacni('10', 'Vymeniť leták akcie Porfix: nová fotka letáku a nové PDF');
    await tuk(cip('Akcie'), 'Akcie (Domov)');
    await tuk(s.locator('a.riadok', { hasText: 'Porfix' }), 'Porfix');
    if (!(await s.locator('details#letak').evaluate((d) => d.open))) await tuk(s.locator('details#letak > summary'), 'Leták a PDF (otvoriť časť)', { nav: false });
    await subor('input[name=letak_foto]', [F('foto-1.jpg'), F('letak-akcia.pdf')], 'Vybrať leták: nová fotka aj nové PDF jedným výberom');
    await tuk(s.locator('input[name="pdf_zmazat[0]"]'), 'Odstrániť toto PDF (staré)', { nav: false });
    await tuk(zverejnitTl(), 'Pozrieť a zverejniť');
    const ok = await zverejni();
    const web = await verejna('akcie/porfix.html');
    koniec(ok && /img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+\.webp/.test(web) && /pdf\/s\/\d{4}\/\d{2}\/[a-z0-9-]+\.pdf/.test(web) && !web.includes('pdf/434.pdf') ? 'hotovo, nová fotka letáku aj PDF na webe' : 'nepodarilo sa');
  },

  async 11() {
    await zacni('11', 'Nový výrobok s 2 fotkami v katalógu (Ytong)');
    await tuk(cip('Katalóg'), 'Katalóg (Domov)');
    await tuk(s.locator('ul.strom a.riadok', { hasText: 'Ytong' }), 'Ytong');
    await tuk(s.locator('a.riadok', { has: s.locator('b', { hasText: /^Výrobky/ }) }), 'časť Výrobky');
    await tuk(s.locator('a.tl', { hasText: '+ Pridať výrobok' }), '+ Pridať výrobok');
    const meno = TEL ? 'Ytong Lambda YQ 37,5' : 'Ytong Statik 30';
    await pis('input[name="v[n0][nazov]"]', meno, 'názov výrobku');
    await subor('input[name="kf[]"]', [F('foto-1.jpg'), F('foto-2.jpg')], '2 fotky výrobku');
    await pis('textarea[name="v[n0][text]"]', 'Tvárnica pre obvodové murivo bez ďalšieho zateplenia.', 'text výrobku');
    await tuk(zverejnitTl(), 'Pozrieť a zverejniť');
    const ok = await zverejni();
    const web = await verejna('katalog/murovaci-material/ytong.html');
    const i = web.indexOf(meno), kus = i < 0 ? '' : web.slice(Math.max(0, i - 3000), i + 500);
    const fotiek = new Set(kus.match(/img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+-(?:400|800)\.webp/g) || []).size;
    koniec(ok && i >= 0 && fotiek >= 2 ? 'hotovo, nový výrobok s 2 fotkami na webe' : `nepodarilo sa (fotiek pri výrobku ${fotiek})`);
  },
};

(async () => {
  prehliadac = await chromium.launch();
  const opts = TEL ? { viewport: VW, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'sk-SK', timezoneId: 'Europe/Bratislava', userAgent: UA_TEL }
                   : { viewport: VW, deviceScaleFactor: 1, locale: 'sk-SK', timezoneId: 'Europe/Bratislava', userAgent: UA_PC };
  kontext = await prehliadac.newContext(opts);
  s = await kontext.newPage();
  s.on('dialog', async (d) => { if (U) { U.tuky++; U.kroky.push('potvrdí okno: „' + d.message().slice(0, 120) + '“'); } await d.accept(); });
  s.on('pageerror', (e) => chyby.push(String(e)));
  s.on('console', (m) => { if (m.type() === 'error') chyby.push(m.text()); });
  await s.goto(URL + 'sprava/');
  await s.fill('input[name=meno]', 'Mário'); await s.fill('input[name=heslo]', HESLO);
  await Promise.all([s.waitForNavigation(), s.click('button:has-text("Prihlásiť sa")')]);
  // účet zo staršej správy: po aktualizácii raz „Čo je nové v správe“ (nepočíta sa do úloh)
  if ((await s.locator('h1').innerText().catch(() => '')) === 'Čo je nové v správe') await Promise.all([s.waitForNavigation(), s.click('a:has-text("Pokračovať na Domov")')]);
  if (!(await s.locator('.domov').count())) throw new Error('prihlásenie zlyhalo');
  for (const k of (LEN ? LEN.split(',') : Object.keys(ULOHY))) {
    try { await ULOHY[k](); }
    catch (e) { vypis('CHYBA v úlohe', k, String(e).slice(0, 500)); if (U) { U.vysledok = 'CHYBA skriptu: ' + String(e).slice(0, 300); U.hotovo = false; } }
    // rozpracovaná zmena po nedokončenej úlohe sa zahodí, aby ďalšia úloha začínala z čistého stavu
    await domov();
    if (await s.locator('body[data-caka]:not([data-caka="0"])').count()) { await s.goto(URL + 'sprava/index.php?s=nahlad'); const z = s.locator('button:has-text("Zahodiť")'); if (await z.count()) await Promise.all([s.waitForNavigation(), z.first().click()]); }
  }
  await prehliadac.close();
  const von = ulohy.map((u) => ({ kod: u.kod, nazov: u.nazov, zariadenie: u.zariadenie, mozne: u.mozne, tuky: u.tuky, obrazovky: u.obrazovky, polia: u.polia, znaky: u.znaky, subory: u.subory, posun: u.posun, vysledok: u.vysledok }));
  if (VYSTUP) fs.writeFileSync(VYSTUP, JSON.stringify(von, null, 1) + '\n');
  for (const u of ulohy) vypis(`${u.kod}\t${u.tuky} ťuk\t${u.obrazovky} obr\t${u.polia} polí\t${u.subory} súb\tposun ${u.posun}\t${u.vysledok}`);
  let zle = chyby.length ? 1 : 0;
  if (chyby.length) vypis('chyby v konzole alebo vodorovné posúvanie:', chyby.slice(0, 5).join(' | '));
  for (const u of ulohy) if (u.mozne && !u.hotovo) { zle = 1; vypis(`ZLE úloha ${u.kod}: ${u.vysledok}`); }
  if (DNES && fs.existsSync(DNES)) {
    const dnes = JSON.parse(fs.readFileSync(DNES, 'utf8')).ulohy.filter((d) => d.zariadenie === ZAR);
    for (const u of von) {
      const d = dnes.find((x) => x.kod === u.kod);
      if (!d) continue;
      const horsie = d.mozne && (!u.mozne || u.tuky > d.tuky || u.obrazovky > d.obrazovky);
      vypis(`${horsie ? 'ZLE' : 'ok '} U8 úloha ${u.kod}: dnes ${d.mozne ? `${d.tuky} ťuknutí, ${d.obrazovky} obrazoviek` : 'nedá sa'}; teraz ${u.mozne ? `${u.tuky} ťuknutí, ${u.obrazovky} obrazoviek` : 'nedá sa'}`);
      if (horsie) zle = 1;
    }
  }
  for (const u of von) {
    const l = LIMITY[u.kod], cela = ulohy.find((x) => x.kod === u.kod);
    if (!l) continue;
    const nad = !u.mozne || u.tuky > l.tuky || (l.obrazovky && u.obrazovky > l.obrazovky);
    vypis(`${nad ? 'ZLE' : 'ok '} cieľ úlohy ${u.kod}: najviac ${l.tuky} ťuknutí${l.obrazovky ? ` a ${l.obrazovky} obrazoviek` : ''}; teraz ${u.mozne ? `${u.tuky} ťuknutí, ${u.obrazovky} obrazoviek` : 'nedá sa'}`);
    if (nad) zle = 1;
    if (l.bezPosunu) {
      const y = cela.hlbky[l.bezPosunu];
      const posun = y === undefined || y >= 1;
      vypis(`${posun ? 'ZLE' : 'ok '} cieľ úlohy ${u.kod}: „${l.bezPosunu}“ bez posunu; teraz ${y === undefined ? 'krok chýba' : y + ' výšky okna'}`);
      if (posun) zle = 1;
    }
  }
  process.exit(zle);
})().catch((e) => { console.error(e); process.exit(1); });
