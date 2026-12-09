// End-to-end test vĺn prípravy starých stránok v Chromiu (Playwright) na KÓPII webu (spúšťa ho sprava/testy/e2e.sh).
//   node sprava/testy/vlny.mjs <kópia webu> <priečinok údajov> <port> <šírka> <výška> <priečinok snímok>
// Správa má v prevádzke vlny 4, 5 a 6 (katalóg); ďalšie vlny tu zastupujú skúšobné vlny 7 a 8 (sprava/testy/skusobne-vlny.php,
// zapína ich router.php premennou RS_VLNY; RS_PO_VLNU=4 je správa opravy 3, ktorá pozná len vlnu 4, RS_PO_VLNU=5 správa
// s vlnami 4 a 5). Server php -S si test
// spúšťa sám, lebo ho medzi krokmi nahrádza „novšou správou“ – presne ako keď pomocník nahrá na hosting ďalší balík:
//   1. web so starou správou, správa s vlnou 4: prvé nastavenie, po prihlásení príprava vlny 4;
//   2. správa s vlnou 5 (vrch stránok, albumy, služby na úvode, fotky): príprava vlny 5 a majiteľ si rozpracuje zmenu
//      hodín (rozpracovaná zmena medzi dvoma vlnami);
//   3. správa s vlnami 5 až 8 na pomalom serveri (jedna vlna na jedno otvorenie): vlny čakajú, Domov povie prečo;
//      po zverejnení pokračujú samy cez obrazovku „Pripravujem správu“ (načíta sa znova sama) až po Domov;
//   4. História: Technické záznamy, „Vrátiť prípravu opravy 4“ vráti vlny 8, 7 a 6 a zastaví sa pri zverejnení majiteľa
//      s vetou prečo; Domov povie, čo sa nedá upravovať; Skontrolovať server → Pripraviť znova.
// Na každej obrazovke: bez vodorovného posúvania, polia ≥ 16 px, ťukacie plochy ≥ 44 px, bez chýb v konzole, po slovensky.
import { createRequire } from 'module';
import { spawn, execFileSync } from 'child_process';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';
const require = createRequire('/opt/node22/lib/node_modules/');
const { chromium } = require('playwright');

const [WWW, DATA, PORT, W, H, SNIMKY] = process.argv.slice(2);
const TU = path.dirname(fileURLToPath(import.meta.url));
const URL = `http://127.0.0.1:${PORT}/`;
if (!WWW || fs.existsSync(path.join(WWW, 'build.py')) || !fs.existsSync(path.join(WWW, 'sprava/kostry/akcia.html'))) { console.error('Zadajte kópiu webu so správou (nie repozitár).'); process.exit(2); }
const TELEFON = +W < 600;
const HESLO = 'tri-slova-' + Math.random().toString(36).slice(2, 10);
let ok = 0, zle = 0, snimka = 0;
const t = (nazov, podm, detail = '') => { if (podm) ok++; else zle++; console.log(`${podm ? '  ok ' : '  ZLE'} vlny ${nazov} ${podm ? '' : detail}`); };
const cakaj = (ms) => new Promise((r) => setTimeout(r, ms));
const ZAKAZANE = /\b(Save|Submit|Cancel|Upload|Error|Login|Password|Settings|Delete|Preview|Publish|Loading|Refresh)\b/;

// ---------- server ----------
let server = null;
async function spusti(env = {}) {
  if (server) { server.kill(); await cakaj(400); }
  server = spawn('php', ['-d', 'upload_max_filesize=32M', '-d', 'post_max_size=34M', '-d', 'memory_limit=256M', '-S', `127.0.0.1:${PORT}`, '-t', WWW, path.join(TU, 'router.php')],
    { cwd: WWW, env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4', ...env }, stdio: 'ignore' });
  for (let i = 0; i < 50; i++) { try { const r = await fetch(URL + 'robots.txt'); if (r.status < 500) return; } catch (e) { /* ešte nebeží */ } await cakaj(100); }
  throw new Error('server sa nespustil');
}
const oblasti = (vlny) => execFileSync('php', [path.join(TU, 'skusobne-vlny.php'), WWW, vlny], { encoding: 'utf8' });
const verzia = () => JSON.parse(fs.readFileSync(path.join(DATA, 'data/verzia.json'), 'utf8'));
const zalohy = () => fs.readdirSync(path.join(DATA, 'zalohy')).map((d) => JSON.parse(fs.readFileSync(path.join(DATA, 'zalohy', d, 'manifest.json'), 'utf8')))
  .sort((a, b) => (b.poradie || b.cas) - (a.poradie || a.cas)).map((m) => `${m.druh || 'zverejnenie'}:${m.vlna || ''}`);
const web = (p) => fs.readFileSync(path.join(WWW, p), 'utf8');

const prehliadac = await chromium.launch();
const kontext = await prehliadac.newContext({ viewport: { width: +W, height: +H }, deviceScaleFactor: TELEFON ? 3 : 1, isMobile: TELEFON, hasTouch: TELEFON, locale: 'sk-SK' });
const s = await kontext.newPage();
const konzola = [];
s.on('console', (m) => { if (m.type() === 'error') konzola.push(m.text()); });
s.on('pageerror', (e) => konzola.push(String(e)));
s.on('dialog', (d) => d.accept());
// stránky správy, ktoré prehliadač dostal pri otvorení (obrazovka Pripravujem sa načíta znova sama a hneď ju nahradí ďalšia)
const stranky = [];
s.on('response', (r) => { if (r.request().resourceType() === 'document' && /\/sprava\/(index\.php)?(\?|$)/.test(r.url()) && r.status() === 200) r.text().then((x) => stranky.push(x)).catch(() => {}); });

async function obrazovka(meno, strana = s) {
  await strana.waitForLoadState('load').catch(() => {});
  await strana.waitForFunction(() => document.readyState === 'complete' && [...document.querySelectorAll('link[rel=stylesheet]')].every((l) => l.sheet), null, { timeout: 5000 }).catch(() => {});
  const r = await strana.evaluate(() => {
    const d = document.documentElement, zle = [];
    for (const el of document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea, select')) { const f = parseFloat(getComputedStyle(el).fontSize); if (f < 16) zle.push('pole ' + (el.name || el.type) + ' ' + f + 'px'); }
    for (const el of document.querySelectorAll('button, a.tl, .dlazdica, .riadok')) { const b = el.getBoundingClientRect(); if (b.width && b.height && (b.height < 44 || b.width < 44)) zle.push((el.textContent || '').trim().slice(0, 20) + ' ' + Math.round(b.width) + '×' + Math.round(b.height)); }
    return { vod: d.scrollWidth > window.innerWidth + 1, zle, text: document.body.innerText };
  });
  t(`${meno}: bez vodorovného posúvania, polia ≥ 16 px a plochy ≥ 44 px, po slovensky`, !r.vod && r.zle.length === 0 && !ZAKAZANE.test(r.text), [r.vod ? 'vodorovné posúvanie' : '', ...r.zle.slice(0, 3), (r.text.match(ZAKAZANE) || [''])[0]].join(' '));
  snimka++;
  await strana.screenshot({ path: `${SNIMKY}/${W}-vlny-${String(snimka).padStart(2, '0')}-${meno}.png`, fullPage: !TELEFON });
  return r.text;
}
const hlasky = async () => (await s.locator('.hlaska').allInnerTexts()).join(' ');

try {
  // ---------- 1. správa s vlnou 4 (ako oprava 3): prvé nastavenie, príprava po prihlásení ----------
  await spusti({ RS_PO_VLNU: '4' });
  await s.goto(URL + 'sprava/');
  await s.click('button:has-text("Vytvoriť overovací kód")');
  await s.waitForSelector('input[name=kod]');
  await s.fill('input[name=kod]', fs.readFileSync(`${DATA}/PRVY-KOD.txt`, 'utf8').match(/Kód: ([A-Z0-9-]+)/)[1]);
  await s.click('button:has-text("Overiť kód")');
  await s.waitForSelector('input[name=heslo2]');
  await s.fill('input[name=meno]', 'Mário'); await s.fill('input[name=heslo]', HESLO); await s.fill('input[name=heslo2]', HESLO);
  await s.click('button:has-text("Uložiť a pokračovať")');
  await s.waitForSelector('.domov');
  t('správa s jednou vlnou: po prihlásení príprava vlny 4, bez obrazovky Pripravujem', verzia().migracia.verzia === 4 && (await hlasky()).includes('Správa je aktualizovaná') && !stranky.some((x) => x.includes('Pripravujem správu')), JSON.stringify(zalohy()));

  // ---------- 2. správa s vlnou 5: príprava vlny 5; majiteľ si rozpracuje zmenu ----------
  await spusti({ RS_PO_VLNU: '5' });
  stranky.length = 0;
  await s.goto(URL + 'sprava/index.php');
  await s.waitForSelector('.domov');
  t('nová vlna 5: pripraví sa pri otvorení správy, jediná vlna ide bez obrazovky Pripravujem, oznam hovorí len o novej časti', verzia().migracia.verzia === 5 && !stranky.some((x) => x.includes('Pripravujem správu'))
    && (await hlasky()).includes('Teraz zmeníte aj nadpis a veľkú fotku hore na hlavných stránkach') && !(await hlasky()).includes('Staré novinky') && web('sluzby.html').includes('<!--s:hlava-stranky-->') && !web('sluzby.html').includes('sluzby-lede')
    && web('galeria/index.html').includes('<!--s:galeria-albumy-->') && web('index.html').includes('<!--s:uvod-sluzby-->'), await hlasky());
  await s.goto(URL + 'sprava/index.php?s=hodiny');
  await s.fill('input[name="den[6][do]"]', '12:30');
  await s.locator('.dole.par button[name=po][value=nahlad]').first().click();
  await s.waitForSelector('button:has-text("Zverejniť na webe")');
  t('rozpracovaná zmena hodín po vlne 5 je uložená (web sa nezmenil)', fs.existsSync(`${DATA}/koncept/navrh.json`) && !web('kontakt.html').includes('12:30'));

  // ---------- 3. správa s vlnami 5 až 8 na pomalom serveri: čaká na rozpracovanú zmenu, potom pokračuje sama ----------
  oblasti('7,8'); await spusti({ RS_VLNY: '7,8', RS_CAS_VLNY: '0' });
  stranky.length = 0;
  await s.goto(URL + 'sprava/index.php');
  await s.waitForSelector('.domov');
  const cakaVeta = await obrazovka('domov-caka');
  t('vlny 6 až 8 čakajú na rozpracovanú zmenu: nič sa nepripraví, Domov povie, čo urobiť', verzia().migracia.verzia === 5 && verzia().migracia.stav === 'caka' && cakaVeta.includes('najprv zverejnite alebo zahoďte zmeny, ktoré čakajú')
    && !stranky.some((x) => x.includes('Pripravujem správu')) && !web('index.html').includes('test-pas') && !web('katalog/murovaci-material/ytong.html').includes('kat-obsah'), JSON.stringify(verzia().migracia.verzia));
  await s.goto(URL + 'sprava/index.php?s=kontrola');
  t('kontrola servera pri čakajúcich vlnách: Najprv zverejnite alebo zahoďte', (await s.locator('main').innerText()).includes('Najprv zverejnite alebo zahoďte zmeny, ktoré čakajú'));
  await s.goto(URL + 'sprava/index.php?s=nahlad');
  // zverejnenie odoslaním formulára náhľadu bez sledovania presmerovania; prvé otvorenie správy po ňom pripraví vlnu 6
  // a vráti obrazovku Pripravujem (zachytí sa presne tak, ako ju server poslal)
  const polia = Object.fromEntries(await s.locator('form:has(button:has-text("Zverejniť na webe")) input[type=hidden]').evaluateAll((els) => els.map((e) => [e.name, e.value])));
  const rz = await s.request.post(URL + 'sprava/index.php?s=nahlad', { form: polia, maxRedirects: 0 });
  const rp = await s.request.get(URL + 'sprava/index.php', { maxRedirects: 0 });
  const pripravujem = [await rp.text()].filter((x) => x.includes('<h1>Pripravujem správu</h1>'));
  t('po zverejnení pokračuje príprava vlnou 6 (katalóg): správa odpovie obrazovkou Pripravujem', rz.status() === 303 && rp.status() === 200 && pripravujem.length === 1 && verzia().migracia.verzia === 6 && web('kontakt.html').includes('12:30')
    && web('katalog/murovaci-material/ytong.html').includes('<!--s:kat-obsah-->'), `${rz.status()} ${rp.status()} vlna ${verzia().migracia.verzia}`);
  // prehliadač dostane tú istú stránku a ďalej pokračuje sám: načíta sa znova (meta refresh), správa pripraví vlny 7 a 8 a otvorí Domov
  let raz = true;
  await s.route('**/sprava/index.php', async (route) => { if (raz && pripravujem.length) { raz = false; return route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: pripravujem[0] }); } return route.continue(); });
  await s.goto(URL + 'sprava/index.php');
  const videl = (await s.locator('h1').innerText().catch(() => '')) === 'Pripravujem správu';
  await s.waitForSelector('.domov', { timeout: 30000 });
  await s.unroute('**/sprava/index.php');
  t('obrazovka Pripravujem sa načíta znova sama (bez ťuknutia) a po poslednej vlne otvorí Domov', videl && verzia().migracia.verzia === 8 && verzia().migracia.stav === 'hotova'
    && JSON.stringify(zalohy()) === JSON.stringify(['migracia:8', 'migracia:7', 'migracia:6', 'zverejnenie:', 'migracia:5', 'migracia:4']), `videl ${videl}, ${JSON.stringify(zalohy())}`);
  t('obrazovka Pripravujem: veta s krokom, pokračuje sama bez skriptu (meta refresh), bez formulára', pripravujem.length > 0 && /Pripravujem správu na novú verziu \(krok 4 z 5\)\. Nič netreba robiť, pokračuje sama\./.test(pripravujem[0])
    && pripravujem[0].includes('<meta http-equiv="refresh" content="1">') && !pripravujem[0].includes('<script') && !pripravujem[0].includes('<form'), (pripravujem[0] || '').slice(0, 300));
  const domov = await obrazovka('domov-po-vlnach');
  t('Domov po vlnách: zmena hodín je na webe, jeden oznam o nových častiach, web sa inak nezmenil', domov.includes('Zmena je na webe') && domov.includes('menu na úvode (skúška)') && domov.includes('päta stránky Galéria (skúška)') && domov.includes('katalóg výrobkov')
    && web('kontakt.html').includes('12:30') && web('index.html').includes('<!--s:test-pas-->') && web('galeria/index.html').includes('<!--s:test-vrch-->'), domov.slice(0, 600));
  // obrazovka Pripravujem tak, ako ju vidí majiteľ (stránka sa v teste zastaví, aby sa dala odmerať a odfotiť)
  if (pripravujem.length) {
    const p = await kontext.newPage();
    await p.route('**/sprava/index.php*', (route) => route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: pripravujem[0].replace('<meta http-equiv="refresh" content="1">', '') }));
    await p.goto(URL + 'sprava/index.php');
    const text = await obrazovka('pripravujem', p);
    t('obrazovka Pripravujem: nadpis, veta a tlačidlo Pokračovať pre prípad, že sa nenačíta sama', text.includes('Pripravujem správu') && text.includes('Na webe sa pri tom nič nemení') && (await p.locator('a.tl:has-text("Pokračovať")').count()) === 1);
    await p.close();
  }
  for (const c of ['index.html', 'sluzby.html', 'galeria/index.html', 'kontakt.html', 'katalog/index.html', 'katalog/murovaci-material/ytong.html']) {
    const r = await s.request.get(URL + c); const x = await r.text();
    t(`verejná stránka ${c} po vlnách: 200, bez kódu a značiek správy`, r.status() === 200 && !/<!--[bv]:|sprava\/index\.php|name="_t"/.test(x));
  }

  // ---------- 4. Zmeny (predtým História): zložené Technické záznamy a Vrátiť prípravu opravy 4 ----------
  await s.goto(URL + 'sprava/index.php?s=historia');   // stará adresa vedie na Zmeny
  const zlozene = (await s.locator('h1').innerText()) === 'Zmeny' && !(await s.locator('details.technicke').evaluate((d) => d.open));
  await s.click('details.technicke > summary');
  const hist = await obrazovka('zmeny-technicke-zaznamy');
  t('Zmeny: Technické záznamy sú zložené, po otvorení s jedným tlačidlom Vrátiť prípravu opravy 4', zlozene && hist.includes('Technické záznamy') && (await s.locator('button:has-text("Vrátiť prípravu opravy 4")').count()) === 1
    && hist.includes('Príprava starých stránok na úpravy: skúška: päta galérie'));
  await s.locator('button:has-text("Vrátiť prípravu opravy 4")').scrollIntoViewIfNeeded();
  await s.screenshot({ path: `${SNIMKY}/${W}-vlny-technicke-zaznamy.png` });
  await s.click('button:has-text("Vrátiť prípravu opravy 4")');
  await s.waitForSelector('.hlaska');
  const veta = await hlasky();
  t('Vrátiť prípravu opravy 4: vráti vlny 8, 7 a 6, zastaví sa pri zverejnení majiteľa a povie prečo', veta.includes('Vrátené sú 3 časti prípravy') && veta.includes('Ďalšia časť sa vrátiť nedá') && veta.includes('lebo po nej ste zverejnili ďalšie zmeny')
    && verzia().migracia.verzia === 5 && verzia().migracia.stav === 'vratena' && !web('index.html').includes('test-pas') && !web('galeria/index.html').includes('test-vrch') && web('sluzby.html').includes('<!--s:hlava-stranky-->')
    && !web('katalog/murovaci-material/ytong.html').includes('kat-obsah') && !web('index.html').includes('kat-dlazdice')
    && web('kontakt.html').includes('12:30'), veta);
  await obrazovka('zmeny-po-vrateni');
  await s.goto(URL + 'sprava/index.php');
  await s.waitForSelector('.domov');
  t('po vrátení sa príprava sama nespustí', verzia().migracia.verzia === 5 && verzia().migracia.stav === 'vratena');
  const domovVr = await obrazovka('domov-po-vrateni');
  t('Domov po vrátení: povie, čo sa zatiaľ nedá upravovať, a kde prípravu spustiť znova', domovVr.includes('Príprava je vrátená') && domovVr.includes('menu na úvode (skúška)') && domovVr.includes('katalóg výrobkov')
    && domovVr.includes('Znova ju spustíte vo Viac → Skontrolovať server') && (await s.locator('.hlaska a[href="index.php?s=kontrola"]').count()) === 1, domovVr.slice(0, 500));
  await s.goto(URL + 'sprava/index.php?s=kontrola');
  const kon = await obrazovka('kontrola-po-vrateni');
  t('kontrola servera po vrátení: povie, čo sa nedá upravovať, a ponúkne Pripraviť znova', kon.includes('Príprava je vrátená') && kon.includes('menu na úvode (skúška)') && (await s.locator('button:has-text("Pripraviť znova")').count()) === 1);
  stranky.length = 0;
  await s.click('button:has-text("Pripraviť znova")');
  await s.waitForSelector('ul.body', { timeout: 30000 });
  t('Pripraviť znova: vlna 6 hneď, vlny 7 a 8 samy pri ďalších otvoreniach; kontrola servera Hotovo', verzia().migracia.verzia === 8 && verzia().migracia.stav === 'hotova' && /Hotovo: (\d+) z \1 strán/.test(await s.locator('main').innerText())
    && web('index.html').includes('<!--s:test-pas-->') && web('galeria/index.html').includes('<!--s:test-vrch-->') && web('katalog/murovaci-material/ytong.html').includes('<!--s:kat-obsah-->'), (await s.locator('main').innerText()).slice(0, 400));
  t('bez chýb v konzole prehliadača', konzola.length === 0, konzola.slice(0, 3).join(' | '));
} catch (e) {
  zle++; console.log('  ZLE vlny: test spadol –', String(e && e.stack || e).slice(0, 800));
  try { await s.screenshot({ path: `${SNIMKY}/${W}-vlny-chyba.png` }); } catch (x) { /* nič */ }
} finally {
  await prehliadac.close();
  if (server) server.kill();
}
console.log(`\n${W}×${H} vlny: ${ok} ok, ${zle} zlých`);
process.exit(zle ? 1 : 0);
