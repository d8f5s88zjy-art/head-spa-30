// End-to-end test katalógu v správe (oprava 4, etapa 4a) v Chromiu (Playwright) na KÓPII webu po príprave vlny 6
// (spúšťa ho sprava/testy/e2e.sh; účet Mário s heslom zo súboru, ako pri ulohy.mjs):
//   node sprava/testy/katalog.mjs <url> <súbor s heslom> <priečinok vstupov> <šírka> <výška> <priečinok snímok>
// Scenáre: fotka k výrobku Spracovanie na Ytongu najviac 9 ťuknutiami; nový výrobok s 2 fotkami a PDF; cenník na stránke
// katalógu; krátky popis karty značky; nové logo v páse značiek na úvode; veta pod výrobkami. Po každom zverejnení je
// zmena na verejnej stránke. Na každej obrazovke: bez vodorovného posúvania, polia ≥ 16 px, ťukacie plochy ≥ 44 px,
// menej ako 300 polí formulára, po slovensky, bez chýb v konzole.
import { createRequire } from 'module';
import fs from 'fs';
import path from 'path';
const require = createRequire('/opt/node22/lib/node_modules/');
const { chromium } = require('playwright');

const [URL, HESLO_SUBOR, VST, W, H, SNIMKY] = process.argv.slice(2);
if (!/^http:\/\/127\.0\.0\.1:\d+\/$/.test(URL || '')) { console.error('Len lokálna kópia (http://127.0.0.1:<port>/).'); process.exit(2); }
const HESLO = fs.readFileSync(HESLO_SUBOR, 'utf8').trim();
const TEL = +W < 600;
const F = (f) => path.join(VST, f);
const ZAKAZANE = /\b(Save|Submit|Cancel|Upload|Error|Login|Password|Settings|Delete|Preview|Publish|Loading|Refresh)\b/;
let ok = 0, zle = 0, snimka = 0, tuky = 0;
const t = (nazov, podm, detail = '') => { if (podm) ok++; else zle++; console.log(`${podm ? '  ok ' : '  ZLE'} katalóg ${nazov} ${podm ? '' : detail}`); };

const prehliadac = await chromium.launch();
const kontext = await prehliadac.newContext({ viewport: { width: +W, height: +H }, deviceScaleFactor: TEL ? 3 : 1, isMobile: TEL, hasTouch: TEL, locale: 'sk-SK' });
const s = await kontext.newPage();
const konzola = [];
s.on('console', (m) => { if (m.type() === 'error') konzola.push(m.text()); });
s.on('pageerror', (e) => konzola.push(String(e)));
s.on('dialog', (d) => { tuky++; d.accept(); });

async function obrazovka(meno) {
  await s.waitForLoadState('load').catch(() => {});
  const r = await s.evaluate(() => {
    const d = document.documentElement, zle = [];
    const vid = (el) => { const b = el.getBoundingClientRect(); return b.width > 0 && b.height > 0; };
    for (const el of document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea, select')) { const f = parseFloat(getComputedStyle(el).fontSize); if (vid(el) && f < 16) zle.push('pole ' + (el.name || el.type) + ' ' + f + 'px'); }
    for (const el of document.querySelectorAll('button, a.tl, .riadok')) { const b = el.getBoundingClientRect(); if (b.width && b.height && (b.height < 44 || b.width < 44)) zle.push((el.textContent || '').trim().slice(0, 20) + ' ' + Math.round(b.width) + '×' + Math.round(b.height)); }
    // polí v jednom formulári (aj tlačidlá s form=…): limit servera max_input_vars platí pre jedno odoslanie
    const polia = Math.max(0, ...[...document.forms].map((f) => f.elements.length));
    return { vod: d.scrollWidth > window.innerWidth + 1, zle, polia, text: document.body.innerText, h1: (document.querySelector('h1') || {}).textContent || '' };
  });
  t(`${meno}: bez vodorovného posúvania, polia ≥ 16 px a plochy ≥ 44 px, menej ako 300 polí vo formulári, po slovensky`, !r.vod && !r.zle.length && r.polia < 300 && !ZAKAZANE.test(r.text),
    [r.vod ? 'vodorovné posúvanie' : '', ...r.zle.slice(0, 3), `${r.polia} polí`, (r.text.match(ZAKAZANE) || [''])[0]].join(' '));
  snimka++;
  await s.screenshot({ path: `${SNIMKY}/${W}-katalog-${String(snimka).padStart(2, '0')}-${meno}.png`, fullPage: !TEL });
  return r;
}
const tuk = async (loc, meno) => { tuky++; await Promise.all([s.waitForNavigation({ waitUntil: 'load', timeout: 60000 }), loc.first().click()]); return meno ? obrazovka(meno) : null; };
const pis = async (loc, text) => { tuky++; await loc.first().fill(text); };
const subory = async (loc, zoz) => {
  tuky += 2 + zoz.length;
  await loc.first().setInputFiles(zoz);
  await s.waitForTimeout(300);
  for (let i = 0; i < 600 && (await s.locator('.fotky-mriezka.nove li.caka:not(.hotova):not(.zla)').count().catch(() => 0)) > 0; i++) await s.waitForTimeout(100);
};
const zverejni = async (meno) => {
  await tuk(s.locator('.dole.par button[name=po][value=nahlad]'), `${meno}-nahlad`);
  const nah = await s.locator('main').innerText();
  await tuk(s.locator('button:has-text("Zverejniť na webe")'));
  return [(await s.locator('main').innerText()).includes('Zmena je na webe'), nah];
};
const web = async (p) => (await s.request.get(URL + p + '?x=' + Date.now())).text();
// Domov; obrazovka Pripravujem správu (vlny po prihlásení) sa načíta znova sama, Čo je nové v správe sa ukáže raz
const domov = async () => {
  await s.goto(URL + 'sprava/index.php'); await s.waitForLoadState('load');
  await s.waitForSelector('.domov, h1:has-text("Čo je nové v správe")', { timeout: 60000 });
  if ((await s.locator('h1').innerText().catch(() => '')) === 'Čo je nové v správe') {
    t('Čo je nové v správe hovorí o celom katalógu', (await s.locator('main').innerText()).includes('Celý katalóg'));
    await Promise.all([s.waitForNavigation(), s.click('a:has-text("Pokračovať na Domov")')]);
  }
};
const katalog = async () => { await domov(); await tuk(s.locator('.stranky-webu a', { hasText: 'Katalóg' })); };

try {
  await s.goto(URL + 'sprava/');
  await s.fill('input[name=meno]', 'Mário'); await s.fill('input[name=heslo]', HESLO);
  await Promise.all([s.waitForNavigation(), s.click('button:has-text("Prihlásiť sa")')]);
  await domov();

  // 1. fotka k výrobku Spracovanie na Ytongu (najviac 9 ťuknutí)
  tuky = 0;
  await katalog(); await obrazovka('strom');
  await tuk(s.locator('ul.strom a.riadok', { hasText: 'Ytong' }), 'ytong');
  await tuk(s.locator('a.riadok', { has: s.locator('b', { hasText: /^Výrobky/ }) }), 'ytong-vyrobky');
  await tuk(s.locator('ul.zoznam a.riadok', { hasText: 'Spracovanie' }), 'spracovanie');
  await subory(s.locator('input[name="kf[]"]'), [F('foto-3.jpg')]);
  let [je, nah] = await zverejni('spracovanie');
  let w = await web('katalog/murovaci-material/ytong.html');
  const iS = w.indexOf('<h3>Spracovanie</h3>');   // fotky výrobku sú pred jeho nadpisom
  t(`fotka k výrobku Spracovanie: ${tuky} ťuknutí (najviac 9), náhľad povie, čo sa zmení, na webe nahratá fotka pri výrobku`, je && tuky <= 9 && nah.includes('zmenený výrobok „Spracovanie“') && iS > 0 && /img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+\.webp/.test(w.slice(Math.max(0, iS - 2500), iS)), `${tuky} ${nah.slice(0, 300)}`);

  // 2. nový výrobok s 2 fotkami a PDF na stránke Porfix
  await katalog();
  await tuk(s.locator('ul.strom a.riadok', { hasText: 'Porfix' }), 'porfix');
  await tuk(s.locator('a.riadok', { has: s.locator('b', { hasText: /^Výrobky/ }) }));
  await tuk(s.locator('a.tl', { hasText: '+ Pridať výrobok' }), 'novy-vyrobok');
  t('nový výrobok: obrazovka povie, ako sa výrobok ukáže', (await s.locator('main').innerText()).includes('Ako sa ukáže'));
  const meno = TEL ? 'Porfix Plus 30' : 'Porfix Plus 25';
  await pis(s.locator('input[name="v[n0][nazov]"]'), meno);
  await subory(s.locator('input[name="kf[]"]'), [F('foto-1.jpg'), F('foto-2.jpg')]);
  await pis(s.locator('textarea[name="v[n0][text]"]'), 'Pórobetónová tvárnica **Plus** na obvodové murivo.');
  await s.locator('input[name="v[n0][par][n0][n]"]').fill('Hrúbka'); await s.locator('input[name="v[n0][par][n0][h]"]').fill('30 cm');
  await s.locator('input[name=kpdf]').setInputFiles(F('letak.pdf'));
  await s.locator('input[name=kpdf_text]').fill('Technický list (PDF)');
  [je, nah] = await zverejni('novy-vyrobok');
  w = await web('katalog/murovaci-material/porfix.html');
  const iP = w.lastIndexOf(`<h3>${meno}</h3>`);
  t('nový výrobok s 2 fotkami a PDF: na webe na konci výrobkov, tučné slovo, parameter, odkaz na PDF', je && iP > 0 && w.includes('<strong>Plus</strong>') && /pdf\/s\/\d{4}\/\d{2}\/[a-z0-9-]+\.pdf/.test(w.slice(iP))
    && new Set(w.slice(Math.max(0, iP - 3000), iP).match(/img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+\.webp/g) || []).size >= 2 && nah.includes(`nový výrobok „${meno}“`), nah.slice(0, 300));

  // 3. cenník na stránke katalógu (Ytong)
  await katalog();
  await tuk(s.locator('ul.strom a.riadok', { hasText: 'Ytong' }));
  await tuk(s.locator('.pridat button', { hasText: 'Cenník' }), 'novy-cennik');
  await s.locator('input[name="nadpis"]').first().fill('Ceny Ytong');
  const r0 = s.locator('input[name$="[nazov]"]').first(); await r0.fill('Ytong P2-500 tvárnica 30 cm');
  await s.locator('input[name$="[cena]"]').first().fill('4,59 €/ks');
  [je, nah] = await zverejni('cennik');
  w = await web('katalog/murovaci-material/ytong.html');
  t('cenník na stránke katalógu: na webe s cenou', je && w.includes('Ytong P2-500 tvárnica 30') && w.includes('4,59') && nah.includes('nová časť Cenník'), nah.slice(0, 300));

  // 4. karta značky: krátky popis (Sypké zmesi → Cemmac)
  await katalog();
  await tuk(s.locator('ul.strom a.riadok', { hasText: 'Sypké zmesi' }));
  await tuk(s.locator('a.riadok', { has: s.locator('b', { hasText: /^Značky/ }) }), 'znacky');
  await tuk(s.locator('ul.zoznam a.riadok', { hasText: 'Cemmac' }), 'cemmac');
  await s.locator('textarea[name=popis]').fill('Cementy **CEM II** a CEM I vo vreciach aj na palete.');
  // web výrobcu bez https:// (ako ho majiteľ napíše): prehliadač ho nesmie odmietnuť, správa doplní https://
  await s.locator('input[name=web]').fill('www.cemmac.sk');
  [je, nah] = await zverejni('cemmac');
  w = await web('katalog/sypke-zmesy.html');
  t('karta značky Cemmac: nový krátky popis na webe', je && w.includes('Cementy <strong>CEM II</strong> a CEM I vo vreciach') && nah.includes('zmenená karta značky „Cemmac“'), nah.slice(0, 300));
  t('karta značky Cemmac: web výrobcu napísaný bez https:// sa uloží s https://', je && w.includes('href="https://www.cemmac.sk"'), (w.match(/href="[^"]*cemmac[^"]*"/g) || []).join(' '));

  // 5. nové logo v páse značiek na úvode
  await katalog();
  await tuk(s.locator('a.riadok', { hasText: 'Pás značiek na úvode' }), 'pas');
  await subory(s.locator('input[name=pas_logo]'), [F('foto-4.jpg')]);
  await s.locator('input[name=pas_nazov]').fill('Nová značka');
  [je, nah] = await zverejni('pas');
  w = await web('index.html');
  t('pás značiek: nové logo na úvode (aj v kópii pre plynulý pohyb)', je && (w.match(/<img src="img\/s\/[^"]+" alt="Nová značka"/g) || []).length === 1 && w.includes('alt="" width') && nah.includes('Pás značiek na úvode: pribudne Nová značka'), nah.slice(0, 300));

  // 6. veta pod výrobkami
  await katalog();
  await tuk(s.locator('a.riadok', { hasText: 'Veta pod výrobkami' }), 'texty');
  await s.locator('textarea[name=cta_veta]').fill('Zavolajte nám, poradíme a materiál spočítame zadarmo.');
  [je, nah] = await zverejni('texty');
  t('veta pod výrobkami: na každej stránke katalógu', je && (await web('katalog/dlazby.html')).includes('materiál spočítame zadarmo') && (await web('katalog/murovaci-material/ytong.html')).includes('materiál spočítame zadarmo'));

  // etapa 4b: 7. nová stránka značky Bramac pod Strešné krytiny (sprievodca v 3 krokoch, náhľad vymenuje 9 stránok)
  await katalog();
  await tuk(s.locator('a.tl', { hasText: '+ Nová stránka' }), 'nova-kam');
  await tuk(s.locator('ul.strom a.riadok', { hasText: 'Pod Strešné krytiny' }), 'nova-texty');
  await pis(s.locator('input[name=menu]'), 'Bramac');
  await pis(s.locator('input[name=nadpis]'), 'Bramac – betónové strešné krytiny');
  await pis(s.locator('textarea[name=karta]'), 'Betónové a keramické škridly Bramac s príslušenstvom.');
  await tuk(s.locator('button', { hasText: 'Ďalej: obsah stránky' }), 'nova-obsah');
  t('nová stránka: tretí krok sprievodcu, stránka ešte nie je na webe', (await s.locator('main').innerText()).includes('Krok 3 z 3') && (await s.locator('main').innerText()).includes('Stránka ešte nie je na webe'));
  await tuk(s.locator('.pridat button', { hasText: 'Text' }), 'nova-text');
  await s.locator('textarea[name=text]').first().fill('Betónové škridly **Bramac** Classic, Tegalit a Max s príslušenstvom na celú strechu.');
  [je, nah] = await zverejni('bramac');
  w = await web('katalog/stresne-kritiny/bramac.html');
  t('nová stránka Bramac: náhľad vymenuje 9 stránok (nová, kategória, súrodenci), na webe s nadpisom, textom a v bočnom menu súrodencov', je && /Zmen\S+ sa 9 stránok \(1 nová\)/.test(nah) && nah.includes('Nová stránka katalógu „Bramac“ v Strešné krytiny')
    && w.includes('Bramac – betónové strešné krytiny</span></span></h1>') && w.includes('<strong>Bramac</strong> Classic') && (await web('katalog/stresne-kritiny/icopal.html')).includes('>Bramac</a>')
    && (await web('katalog/stresne-kritiny.html')).includes('Betónové a keramické škridly Bramac s príslušenstvom.') && (await web('sitemap.xml')).includes('katalog/stresne-kritiny/bramac.html'), nah.slice(0, 400));
  // verejná stránka Bramac v tej istej veľkosti: bez vodorovného posúvania a bez chýb
  {
    const v = await kontext.newPage(); const ch = [];
    v.on('pageerror', (e) => ch.push(String(e))); v.on('console', (m) => { if (m.type() === 'error') ch.push(m.text()); });
    await v.goto(URL + 'katalog/stresne-kritiny/bramac.html?brana=0', { waitUntil: 'load' }); await v.waitForTimeout(500);
    const r = await v.evaluate(() => ({ vod: document.documentElement.scrollWidth > window.innerWidth + 1, h1: document.querySelectorAll('h1').length, omr: document.querySelector('.crumbs')?.innerText || '' }));
    await v.screenshot({ path: `${SNIMKY}/${W}-katalog-bramac-web.png`, fullPage: !TEL });
    t('verejná stránka Bramac: bez vodorovného posúvania, jeden nadpis, omrvinky Katalóg › Strešné krytiny, bez chýb', !r.vod && r.h1 === 1 && r.omr.includes('Strešné krytiny') && !ch.length, JSON.stringify(r) + ch.join(' | '));
    await v.close();
  }

  // 8. skryť Calmit: noindex a veta na jej adrese, odkazy zmiznú
  await katalog();
  await tuk(s.locator('ul.strom a.riadok', { hasText: 'Calmit' }), 'calmit');
  await tuk(s.locator('button', { hasText: 'Skryť stránku' }), 'calmit-skryt');
  await s.goto(URL + 'sprava/index.php?s=nahlad'); await obrazovka('calmit-nahlad');
  nah = await s.locator('main').innerText();
  await tuk(s.locator('button:has-text("Zverejniť na webe")'));
  je = (await s.locator('main').innerText()).includes('Zmena je na webe');
  w = await web('katalog/sypke-zmesy/calmit.html');
  t('skryť Calmit: náhľad 5 stránok, na jej adrese noindex a veta, z kategórie a sitemap zmizne', je && /Zmen\S+ sa 5 stránok/.test(nah) && w.includes('<meta name="robots" content="noindex">') && w.includes('Tento tovar už nemáme v ponuke')
    && !(await web('katalog/sypke-zmesy.html')).includes('sypke-zmesy/calmit.html') && !(await web('sitemap.xml')).includes('calmit'), nah.slice(0, 300));
  await katalog(); t('strom katalógu: Calmit je označená ako skrytá', (await s.locator('ul.strom li', { hasText: 'Calmit' }).innerText()).includes('skrytá'));

  // 9. poradie kategórií: Murovací materiál o jedno vyššie (všetky stránky s pätou a dlaždice)
  await katalog();
  await tuk(s.locator('ul.strom > li', { has: s.locator('b', { hasText: /^Murovací materiál$/ }) }).locator('button', { hasText: '↑' }), 'strom-posun');
  await s.goto(URL + 'sprava/index.php?s=nahlad'); await obrazovka('posun-nahlad');
  nah = await s.locator('main').innerText();
  await tuk(s.locator('button:has-text("Zverejniť na webe")'));
  je = (await s.locator('main').innerText()).includes('Zmena je na webe');
  w = await web('index.html');
  const iM = w.indexOf('katalog/murovaci-material.html'), iSz = w.indexOf('katalog/sypke-zmesy.html');
  t('poradie kategórií: Murovací materiál prvý v dlaždiciach na úvode, zmení sa viac ako 77 stránok', je && iM > 0 && iSz > iM && nah.includes('iné poradie kategórií') && +((nah.match(/Zmen\S+ sa (\d+) stránok/) || [])[1] || 0) >= 78, nah.slice(0, 300));
  // vyhľadanie v strome katalógu
  await s.goto(URL + 'sprava/index.php?s=katalog&q=ytong'); await obrazovka('strom-hladat');
  t('hľadať v katalógu: Ytong nájde jednu stránku s cestou', (await s.locator('ul.strom li').count()) === 1 && (await s.locator('ul.strom li').innerText()).includes('Murovací materiál'));

  for (const c of ['katalog/index.html', 'katalog/murovaci-material/ytong.html', 'index.html', 'katalog/stresne-kritiny/bramac.html']) {
    const x = await web(c);
    t(`verejná stránka ${c}: bez kódu a značiek správy`, !/<!--[bv]:|sprava\/index\.php|name="_t"/.test(x));
  }
  t('bez chýb v konzole prehliadača', konzola.length === 0, konzola.slice(0, 3).join(' | '));
} catch (e) {
  zle++; console.log('  ZLE katalóg: test spadol –', String(e && e.stack || e).slice(0, 800));
  try { await s.screenshot({ path: `${SNIMKY}/${W}-katalog-chyba.png` }); } catch (x) { /* nič */ }
} finally {
  await prehliadac.close();
}
console.log(`\n${W}×${H} katalóg: ${ok} ok, ${zle} zlých`);
process.exit(zle ? 1 : 0);
