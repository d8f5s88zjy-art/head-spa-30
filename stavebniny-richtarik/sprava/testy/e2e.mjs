// End-to-end test správy webu v Chromiu (Playwright) proti php -S na KÓPII webu (spúšťa ho sprava/testy/e2e.sh).
//   node sprava/testy/e2e.mjs <url koreňa> <priečinok údajov> <priečinok vstupov> <šírka> <výška> <priečinok snímok>
// Postup ako Mário: prvé nastavenie s kódom zo súboru, prihlásenie, otváracie hodiny, nová akcia s fotkou a cenou
// (pomalé písanie 3 znaky/s, 2 s rozmýšľania na obrazovke, nahrávanie 1,5 Mbit/s – len na telefóne), úprava ceny,
// skrytie akcie, nový leták PDF, krok späť, novinka, sviatok, fotka v galérii, text, telefón, e-mail a pevná linka
// s vrátením, obrázok do albumu grafiky, skrytie všetkých letákov, odhlásenie. K tomu: Vrátiť pri rozpracovanej zmene,
// dve zariadenia naraz, balík so starým telefónom nahratý cez zmenený web, oznam po prerušenom zverejnení a web, ktorý
// sa nepodarilo vrátiť celý, zmena len v údajoch (dátum „Platí do“ a tlačidlo Uložiť zmenu), úprava akcie s cenami
// z cenníka, cena s medzerou medzi tisíckami, obrázok na karte, nová akcia s rovnakým názvom, nahrávanie (priveľké PDF a priveľa
// súborov naraz bez odoslania, požiadavka nad limit servera, odoslanie až po príprave fotky, priehľadné pozadie, fotka HEIC),
// záloha pre programátora, napísaný text pri dvoch zariadeniach naraz ostane vo formulári, neúplne nahratá správa (503).
// Fotky z vlastného zariadenia (oprava 4, etapa 1): fronta nahrávania (každá fotka zvlášť, značka vo formulári), päť fotiek
// naraz s jednou HEIC, hárok fotky (vymeniť na tom istom mieste, popis, poradie, čo musí byť vidieť, odstrániť; bez zmeny
// nič nerozpracuje), fotky v časti stránky novinky, fotka k výrobku, pretiahnutie myšou a vloženie zo schránky na počítači, otočenie
// pripravenej fotky, dve zariadenia naraz (vybraná fotka ostane vybraná) a to isté bez JavaScriptu (najviac 3 fotky naraz).
// Akcie a novinky (oprava 4, etapa 2): nová novinka v troch krokoch (8a), obrazovka akcie po častiach s Cenami hore,
// nová akcia z Domova s letákom (fotka aj PDF jedným výberom), tromi fotkami tovaru a tromi cenami, veľká fotka hore
// z telefónu alebo počítača (srcset a výrez pre telefón, hárok fotky), akcia s cenami len na letáku → Pridať tabuľku cien,
// poradie letákov PDF, vlastná fotka malej karty novinky a so START=oprava3 novinka z opravy 3 na nových obrazovkách (8p).
// Web je pred aktualizáciou správy (e2e.sh: odmigruj.php): po prihlásení oznam o príprave starých noviniek, potom cena
// v pôvodnej novinke (Ceny na tejto stránke → zmena ceny, nový riadok, posun riadka → Uložiť → náhľad so starou cenou
// v texte pre Google a „Nahradiť starú cenu aj tam“ → Zverejniť; karta „od …“) a cenník v novinke pridanej v správe. Po každom úkone overí verejnú stránku,
// hľadanie a sitemap a že verejné stránky nemajú žiadny kód správy. Na každej obrazovke: bez vodorovného posúvania, polia ≥ 16 px,
// ťukacie plochy ≥ 48 px, bez chýb v konzole, bez anglických slov.
import { createRequire } from 'module';
import fs from 'fs';
const require = createRequire('/opt/node22/lib/node_modules/');
const { chromium } = require('playwright');

const [URL, DATA, VST, W, H, SNIMKY] = process.argv.slice(2);
const TELEFON = +W < 600;
const PREFIX = `${W}`;
// START=oprava3 (e2e.sh): web so správou opravy 3, ktorú majiteľ už používal (sprava/testy/stary.mjs: účet Mário, heslo
// v súbore HESLO_SUBOR, jeho úpravy), a nová správa nahratá cez ňu. Scenár je ten istý, len bez prvého nastavenia.
const START = process.env.START || 'schema1';
const HESLO = START === 'oprava3' ? fs.readFileSync(process.env.HESLO_SUBOR, 'utf8').trim() : 'tri-slova-' + Math.random().toString(36).slice(2, 10);   // náhodné heslo len pre tento beh
let ok = 0, zle = 0, tuknutia = 0, snimka = 0;
const vysledky = [];
const t = (nazov, podm, detail = '') => { if (podm) ok++; else zle++; vysledky.push(`${podm ? 'ok  ' : 'ZLE '} ${nazov}${detail ? ' – ' + detail : ''}`); console.log(`${podm ? '  ok ' : '  ZLE'} ${nazov} ${detail}`); };
const cakaj = (ms) => new Promise((r) => setTimeout(r, ms));
const ZAKAZANE = /\b(Save|Submit|Cancel|Upload|Error|Login|Password|Settings|Delete|Preview|Publish)\b/;
// U2 (oprava 4): slová, ktoré na obrazovkách správy nemajú byť (tabuľka slov v pláne opravy 4)
const SLOVA = /\b[Bb]lok(u|y|ov|om|mi|och)?\b|[Šš]títok|[Hh]lavičk|\bSEO\b|\*\*takto|Stĺpec 1|[Rr]ozpracovan|Pozrieť náhľad|Upraviť ďalej|Texty pre Google|Ďalšie časti stránok|História a Vrátiť/;
// kópia webu vedľa priečinka údajov (ako ju pripraví e2e.sh): tri stránky tak, ako sú v balíku, na skúšku „niekto nahral balík znova“
const WWW = DATA.replace(/\/+$/, '').replace(/[^/]+$/, 'www');
const BALIK = fs.existsSync(`${WWW}/kontakt.html`) ? Object.fromEntries(['index.html', 'kontakt.html', 'katalog/dlazby.html'].map((c) => [c, fs.readFileSync(`${WWW}/${c}`)])) : null;

const prehliadac = await chromium.launch();
const kontext = await prehliadac.newContext({ viewport: { width: +W, height: +H }, deviceScaleFactor: TELEFON ? 3 : 1, isMobile: TELEFON, hasTouch: TELEFON, locale: 'sk-SK' });
const s = await kontext.newPage();
const konzola = [];
s.on('console', (m) => { if (m.type() === 'error') konzola.push(m.text()); });
s.on('pageerror', (e) => konzola.push(String(e)));
s.on('dialog', (d) => d.accept());

async function obrazovka(meno) {
  // kontrola obrazovky správy + snímka; meria sa až po načítaní stránky a všetkých štýlov (inak pri záťaži občas namerala
  // predvolených 13,33 px prehliadača namiesto 18 px zo sprava.css – kontrola regresií R-3, 16. 11. 2026). Ak sa štýly
  // nenačítajú do 5 s, meria sa aj tak a skutočná chyba sa ukáže.
  await s.waitForLoadState('load').catch(() => {});
  await s.waitForFunction(() => document.readyState === 'complete'
    && [...document.querySelectorAll('link[rel=stylesheet]')].every((l) => l.sheet), null, { timeout: 5000 }).catch(() => {});
  const r = await s.evaluate(() => {
    const d = document.documentElement, zle = [];
    const vod = d.scrollWidth > window.innerWidth + 1;
    for (const el of document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea, select')) {
      const fs = parseFloat(getComputedStyle(el).fontSize); if (fs < 16) zle.push('pole ' + (el.name || el.type) + ' ' + fs + 'px');
    }
    for (const el of document.querySelectorAll('button, a.tl, .dlazdica, .riadok, .cip, .prepinac, .karty a, .caka-lista')) {
      const b = el.getBoundingClientRect(); if (b.width && b.height && (b.height < 44 || b.width < 44)) zle.push((el.textContent || '').trim().slice(0, 20) + ' ' + Math.round(b.width) + '×' + Math.round(b.height));
    }
    // rámec správy (oprava 4, etapa 7a): na počítači (od 1000 px) panel vľavo na každej obrazovke, na telefóne lišta dole
    // len na hlavných obrazovkách (v úprave a v náhľade nie je)
    const b = document.body, k = document.querySelector('nav.karty'), kr = k ? k.getBoundingClientRect() : null, m = document.querySelector('main').getBoundingClientRect();
    const ram = !b.classList.contains('prihlaseny') ? 'bez' : innerWidth >= 1000 ? (kr && kr.left === 0 && kr.width >= 200 && kr.height >= innerHeight - 1 && m.left >= kr.right ? 'ok' : 'panel') :
      b.classList.contains('druh-hub') ? (kr && kr.height > 0 && Math.abs(kr.bottom - innerHeight) <= 1 && kr.width === innerWidth ? 'ok' : 'lista') : (!kr || kr.height === 0 ? 'ok' : 'lista navyse');
    return { vod, zle, text: document.body.innerText, ram };
  });
  t(`${meno}: bez vodorovného posúvania`, !r.vod);
  t(`${meno}: polia ≥ 16 px a plochy ≥ 44 px`, r.zle.length === 0, r.zle.slice(0, 3).join(', '));
  t(`${meno}: po slovensky (bez anglických slov)`, !ZAKAZANE.test(r.text), (r.text.match(ZAKAZANE) || [''])[0]);
  t(`${meno}: slová ako na webe (bez blok, štítok, hlavička, SEO, rozpracovaná zmena, Pozrieť náhľad…)`, !SLOVA.test(r.text), (r.text.match(SLOVA) || [''])[0]);
  if (r.ram !== 'bez') t(`${meno}: ${TELEFON ? 'lišta Domov | Zmeny | Viac len na hlavných obrazovkách' : 'panel vľavo, obsah vedľa neho'}`, r.ram === 'ok', r.ram);
  snimka++;
  await s.screenshot({ path: `${SNIMKY}/${PREFIX}-${String(snimka).padStart(2, '0')}-${meno}.png`, fullPage: TELEFON ? false : true });
}

async function tuk(loc) { tuknutia++; await (typeof loc === 'string' ? s.locator(loc) : loc).first().click(); }
// tlačidlo, ktoré úpravu uloží a otvorí náhľad: „Pozrieť a zverejniť“ (každá úprava má dve tlačidlá, oprava 4)
const NAHLAD = '.par button[name=po][value=nahlad]';
const SPAT = '.dole.par button[name=po][value=spat]';   // „Uložiť a zmeniť ešte niečo“
// nový rámec správy (oprava 4, etapa 7a): počet zmien, ktoré čakajú na zverejnenie, nesie body (data-caka); lišta
// „Čakajú zmeny (N) – Pozrieť a zverejniť“ je na hlavných obrazovkách; Domov | Zmeny | Viac dole (na počítači vľavo)
const nicNecaka = async (str = s) => (await str.locator('body[data-caka="0"]').count()) === 1;
const nieciCaka = async (str = s) => (await str.locator('body[data-caka]:not([data-caka="0"])').count()) === 1;
const konceptPopis = () => { try { return JSON.parse(fs.readFileSync(`${DATA}/koncept/navrh.json`, 'utf8')).popis.join(', '); } catch (e) { return ''; } };
// cesta z Domova k obrazovke tak, ako ju ťuká Mário (Rýchlo, stránky webu, Ďalšie stránky, Viac)
const DALSIE = '.stranky-webu a:has-text("Ďalšie stránky")', VIAC = 'nav.karty a:has-text("Viac")';
const CESTY = { 'Otváracie hodiny': ['.rychlo a:has-text("Hodiny a sviatky")'], 'Kontakt a firma': ['.rychlo a:has-text("Telefón a adresa")'],
  'Akcie': ['.stranky-webu a:has-text("Akcie")'], 'Novinky': ['.stranky-webu a:has-text("Novinky")'], 'Texty stránok': ['.stranky-webu a:has-text("Úvod")'],
  'Cenník a letáky': [DALSIE, 'a.riadok:has-text("Cenník akcií a letáky")'], 'Fotky v galérii': [DALSIE, 'a.riadok:has(b:text-is("Galéria"))'],
  'Časté otázky': [DALSIE, 'a.riadok:has(b:text-is("Časté otázky"))'], 'Ďalšie časti stránok': [DALSIE], 'História': ['nav.karty a:has-text("Zmeny")'],
  'Texty pre Google': [VIAC, 'a.riadok:has-text("Ako stránky ukáže Google")'], 'Nastavenia': [VIAC, 'a.riadok:has(b:text-is("Nastavenia"))'], 'Pomoc': [VIAC, 'a.riadok:has(b:text-is("Pomoc"))'] };
async function dom(co) { await s.goto(URL + 'sprava/'); for (const l of CESTY[co]) await tuk(l); }
// náhľad zmien, ktoré čakajú: z hlavnej obrazovky lištou Čakajú zmeny, z úpravy (lišta tam nie je) cez Domov
async function tukNahlad() { if (await s.locator('a.caka-lista').count()) await tuk('a.caka-lista'); else { tuknutia++; await s.goto(URL + 'sprava/index.php?s=nahlad'); } }
// Odhlásiť je vo Viac
async function odhlas() { if (!(await s.locator(VIAC).isVisible())) await s.goto(URL + 'sprava/'); await tuk(VIAC); await tuk('main button:has-text("Odhlásiť")'); }
// obrazovka akcie a novinky: zložená časť (Názov a text, Leták a PDF, Fotky tovaru, Ďalšie nastavenia…) sa otvorí ťuknutím
async function otvor(id, strana = s) {
  const d = strana.locator('details#' + id);
  if ((await d.count()) && !(await d.evaluate((e) => e.open))) { if (strana === s) tuknutia++; await d.locator('> summary').click(); }
}
// ťuknutie na prvok, ktorý môže byť práve pod lištou s tlačidlami dole: najprv sa posunie do stredu obrazovky (ako prstom)
async function tukS(loc, strana = s) { const l = (typeof loc === 'string' ? strana.locator(loc) : loc).first(); await l.evaluate((e) => e.scrollIntoView({ block: 'center' })); if (strana === s) tuknutia++; await l.click(); }
// vyberie fotky v poli na fotky (Ui::fotka, Ui::fotky) a počká, kým ich fronta nahrá; vráti počet pripravených fotiek
async function vyberFotky(obal, subory, pripravenych = Array.isArray(subory) ? subory.length : 1, zlych = 0) {
  await obal.locator('input[type=file][data-fotka]').first().setInputFiles(subory); tuknutia++;
  const nove = obal.locator('.fotky-mriezka.nove');
  for (let i = 0; i < 600 && ((await nove.locator('li.hotova').count()) < pripravenych || (await nove.locator('li.zla').count()) < zlych || (await nove.locator('li.caka:not(.hotova):not(.zla)').count()) > 0); i++) await cakaj(100);
  return nove.locator('li.hotova').count();
}
async function pis(loc, text, pomaly) {
  const l = s.locator(loc).first();
  await l.fill('');
  if (pomaly) await l.pressSequentially(text, { delay: 333 }); else await l.fill(text);
}
async function rozmyslaj(pomaly) { if (pomaly) await cakaj(2000); }
async function verejna(cesta) { const r = await s.request.get(URL + cesta); return { kod: r.status(), text: await r.text() }; }
// 3D vizitka v päte (Mário 18. 11. 2026; oblasť pata-grafika): koľko z týchto stránok ju má v HTML
const PATA_VIZ = ['index.html', 'kontakt.html', 'katalog/dlazby.html', '404.html'];
async function vizitkyVPate() { let n = 0; for (const c of PATA_VIZ) { const x = (await verejna(c)).text; if (/<!--s:pata-grafika--><div class="wrap f-viz">[^]*?vizitka-p-960\.webp[^]*?<!--\/s:pata-grafika-->/.test(x)) n++; } return n; }
// vizitka sa v päte naozaj vykreslí: obrázok načítaný, s rozmermi, pod obsahom päty a nad pásom s copyrightom
async function vizitkaVidno(c) { await s.goto(URL + c); const v = s.locator('footer .f-viz img'); if (await v.count() !== 1) return false; await v.scrollIntoViewIfNeeded(); await s.waitForFunction(() => { const i = document.querySelector('footer .f-viz img'); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 8000 }).catch(() => 0);
  return s.evaluate(() => { const i = document.querySelector('footer .f-viz img'), b = document.querySelector('footer .bottom').getBoundingClientRect(), g = document.querySelector('footer .grid').getBoundingClientRect(), r = i.getBoundingClientRect();
    return i.naturalWidth > 0 && i.getAttribute('width') && i.getAttribute('height') && i.loading === 'lazy' && r.width > 200 && r.top >= g.bottom && r.top < b.top && r.bottom > b.top; }); }
async function bezKoduSpravy(cesty) {
  for (const c of cesty) {
    const v = await verejna(c);
    t(`verejná ${c}: bez kódu správy`, v.kod === 200 && !/sprava\/|rs_sprava|sprava-data|index\.php/.test(v.text.replace(/<!--\/?s:[a-z0-9-]+-->/g, '')));
  }
}
// náhľad jednej stránky v novom okne (ako po ťuknutí na „náhľad ↗“): stav, chyby konzoly (aj skript zablokovaný pravidlami CSP), pás Náhľad
async function nahladStranky(p) {
  const n = await kontext.newPage(); const chyby = [];
  n.on('console', (m) => { if (m.type() === 'error') chyby.push(m.text()); });
  n.on('pageerror', (e) => chyby.push(String(e)));
  const r = await n.goto(URL + 'sprava/index.php?s=stranka&p=' + p);
  await n.waitForLoadState('load').catch(() => {});
  const von = { kod: r.status(), chyby, pas: (await n.locator('body').innerText()).includes('Náhľad – zatiaľ nie je na webe') };
  await n.close();
  return von;
}
const otvoritWeb = async () => (await s.locator('a:has-text("Otvoriť web")').getAttribute('href')) || '';
async function zverejni(popis) {
  await obrazovka(`nahlad-${popis}`);
  t(`${popis}: náhľad bez chýb`, (await s.locator('.hlaska.chyba').count()) === 0, (await s.locator('.hlaska.chyba').allInnerTexts()).join(' '));
  await tuk('button:has-text("Zverejniť na webe")');
  await s.waitForLoadState('domcontentloaded');
  t(`${popis}: zverejnené`, (await s.locator('.hlaska.ok').innerText()).includes('Zmena je na webe'));
  t(`${popis}: nič nečaká na zverejnenie, hláška ponúka Vrátiť túto zmenu`, (await nicNecaka()) && (await s.locator('.hlaska.ok button:has-text("Vrátiť túto zmenu")').count()) === 1);
}

try {
  if (START === 'oprava3') {
  // ---------- 1. nová správa nahratá cez správu opravy 3: účet, údaje aj úpravy majiteľa ostali ----------
  await s.goto(URL + 'sprava/');
  t('nová správa cez starú: prihlásenie tým istým účtom, žiadne prvé nastavenie ani „Správa sa aktualizuje“', (await s.locator('input[name=heslo]').count()) === 1 && (await s.locator('input[name=heslo2]').count()) === 0
    && (await s.locator('h1').innerText()) !== 'Správa sa aktualizuje', await s.locator('h1').innerText());
  await pis('input[name=meno]', 'Mário'); await pis('input[name=heslo]', HESLO);
  await tuk('button:has-text("Prihlásiť sa")');
  // „Čo je nové v správe“: účet z opravy 3 ju po aktualizácii uvidí raz, hneď po prihlásení; potom Domov
  await s.waitForSelector('.domov, h1:has-text("Čo je nové v správe")');
  { const h1 = await s.locator('h1').innerText(), nove = (await s.locator('ul.nove li b').allInnerTexts()).join('|');
    await obrazovka('co-je-nove');
    await tuk('a:has-text("Pokračovať na Domov")');
    await s.goto(URL + 'sprava/');
    t('nová správa cez starú: po prvom prihlásení raz „Čo je nové v správe“ (Domov, Zmeny a Viac, Vrátiť, fotky, dve tlačidlá), potom Domov', h1 === 'Čo je nové v správe' && nove.includes('Zmeny a Vrátiť') && nove.includes('Fotky z telefónu aj z počítača')
      && nove.includes('Dve tlačidlá pri každej úprave') && !nove.includes('Hľadať') && (await s.locator('.domov').count()) === 1 && fs.existsSync(`${DATA}/videl.json`), `${h1} | ${nove}`); }
  t('nová správa cez starú: Domov, staré stránky sú už pripravené (bez nového oznamu o príprave)', (await s.locator('h1').innerText()).startsWith('Dobrý deň') && !(await s.locator('.hlaska').allInnerTexts()).join(' ').includes('Správa je aktualizovaná'));
  { const nov = (await verejna('novinky/index.html')).text;
    t('nová správa cez starú: novinka, ktorú majiteľ pridal starou správou, je na webe a dá sa otvoriť v novej', nov.includes('Plotové tvárnice Premac') && (await (await s.request.get(URL + 'sprava/index.php?s=novinka&id=plotove-tvarnice-premac')).text()).includes('Cenník tvárnic')); }
  await s.goto(URL + 'sprava/index.php?s=kontrola');
  t('nová správa cez starú: kontrola servera bez chyby, príprava Hotovo', (await s.locator('ul.body li.chyba').count()) === 0 && /Hotovo: (\d+) z \1 strán/.test(await s.locator('main').innerText()), (await s.locator('ul.body li.chyba').allInnerTexts()).join(' | ').slice(0, 300));
  await s.goto(URL + 'sprava/index.php');
  await obrazovka('domov');
  } else {
  // ---------- 1. prvé nastavenie s kódom zo súboru ----------
  await s.goto(URL + 'sprava/');
  t('bez účtu: obrazovka prvého nastavenia', (await s.locator('h1').innerText()) === 'Prvé nastavenie');
  t('žiadne predvolené prihlásenie', (await s.locator('input[name=heslo]').count()) === 0);
  await obrazovka('prve-nastavenie');
  await tuk('button:has-text("Vytvoriť overovací kód")');
  await s.waitForSelector('input[name=kod]');
  await obrazovka('prve-kod');
  const subor = fs.readFileSync(`${DATA}/PRVY-KOD.txt`, 'utf8');
  const kod = subor.match(/Kód: ([A-Z0-9-]+)/)[1];
  t('kód je v súbore na hostingu', /^[A-Z0-9]{4}(-[A-Z0-9]{4}){3}$/.test(kod));
  await pis('input[name=kod]', 'AAAA-BBBB-CCCC-DDDD');
  await tuk('button:has-text("Overiť kód")');
  t('zlý kód odmietnutý', (await s.locator('.hlaska.chyba').innerText()).includes('nie je správny'));
  await pis('input[name=kod]', kod.toLowerCase());
  await tuk('button:has-text("Overiť kód")');
  await s.waitForSelector('input[name=heslo2]');
  t('súbor s kódom sa po použití zmazal', !fs.existsSync(`${DATA}/PRVY-KOD.txt`));
  await pis('input[name=meno]', 'Mário');
  await pis('input[name=heslo]', 'richtarik12');
  await pis('input[name=heslo2]', 'richtarik12');
  await obrazovka('prve-heslo');
  await tuk('button:has-text("Uložiť a pokračovať")');
  t('slabé heslo odmietnuté', (await s.locator('.hlaska.chyba').count()) === 1);
  await s.goto(URL + 'sprava/');
  await s.waitForSelector('input[name=heslo2]');
  await pis('input[name=meno]', 'Mário');
  await pis('input[name=heslo]', HESLO);
  await pis('input[name=heslo2]', HESLO);
  await tuk('button:has-text("Uložiť a pokračovať")');
  await s.waitForSelector('.domov');
  t('po nastavení prihlásený na Domove (účet z tejto správy „Čo je nové“ nevidí)', (await s.locator('h1').innerText()) === 'Dobrý deň, Mário.');
  // web pred aktualizáciou správy (schéma 1, e2e.sh: odmigruj.php): prvé otvorenie po prihlásení pripraví staré novinky
  t('Domov po aktualizácii správy: oznam, že staré novinky sa dajú meniť celé', (await s.locator('.hlaska').allInnerTexts()).join(' ').includes('Správa je aktualizovaná. Staré novinky (napríklad Dekoračné kamene) teraz zmeníte celé'));
  await obrazovka('domov');
  }

  // ---------- 2. odhlásenie a prihlásenie ----------
  await odhlas();
  await s.waitForSelector('input[name=heslo]');
  await pis('input[name=meno]', 'Mário'); await pis('input[name=heslo]', 'zle-heslo-123');
  await tuk('button:has-text("Prihlásiť sa")');
  t('zlé heslo odmietnuté', (await s.locator('.hlaska.chyba').innerText()).includes('nie je správne'));
  await pis('input[name=meno]', 'mário'); await pis('input[name=heslo]', HESLO);
  await obrazovka('prihlasenie');
  await tuk('button:has-text("Prihlásiť sa")');
  await s.waitForSelector('.domov');
  t('prihlásenie heslom (bez zdvojeného pozdravu, pokusy po slovensky – D3)', (await s.locator('h1').innerText()).startsWith('Dobrý deň') && (await s.locator('main').innerText()).match(/Dobrý deň/g).length === 1
    && (await s.locator('.hlaska').first().innerText()).includes('bol 1 nesprávny pokus'));

  // odkaz na web má číslo revízie údajov: po zverejnení je adresa iná a prehliadač neukáže starú stránku z pamäte
  const web0 = await otvoritWeb();
  t('Domov: odkaz Otvoriť web má číslo revízie', /^\.\.\/index\.html\?v=\d+$/.test(web0), web0);
  // manifest správy pod menom, ktoré podá každý server (pre príponu .webmanifest IIS nemá typ)
  { const mh = await s.locator('link[rel=manifest]').getAttribute('href'), m = await s.request.get(URL + 'sprava/' + mh); let mj = {}; try { mj = JSON.parse(await m.text()); } catch (e) {}
    t('manifest správy: stránka odkazuje na assets/manifest.json a súbor sa načíta', mh === 'assets/manifest.json' && m.status() === 200 && mj.display === 'standalone' && (await s.request.get(URL + 'sprava/assets/manifest.webmanifest')).status() === 200, mh + ' ' + m.status()); }

  // ---------- 2a. čerstvo nahratý web (aj s koncami riadkov CRLF po FTP v textovom režime) zodpovedá údajom ----------
  await s.goto(URL + 'sprava/index.php?s=kontrola');
  t('po nahratí: kontrola servera nehlási rozdiel medzi webom a údajmi', (await s.locator('.body li.ok:has-text("Web zodpovedá uloženým údajom")').count()) === 1, (await s.locator('.body li:has-text("Web zodpovedá")').allInnerTexts()).join(' | ').slice(0, 200));
  // prvá malá zmena (jedna veta v Službách) ukáže v náhľade jednu stránku, nie všetky; zmena sa zahodí
  await s.goto(URL + 'sprava/index.php?s=texty');
  await pis('textarea[name=sluzby_uvod]', 'Prvá skúšobná veta pod nadpisom Služieb: poradíme a tovar dovezieme na stavbu.');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  { const m = await s.locator('main').innerText();
    t('prvá zmena jednej vety: náhľad hlási 1 stránku (Služby)', m.includes('Zmení sa 1 stránka. Pozrite si ju:') && (await s.locator('ul.stranky li').allInnerTexts()).join(' ').includes('Služby'), (m.match(/Zmen[íi]a? sa \d+ strán\S*/) || [''])[0]); }
  await tuk('button:has-text("Zahodiť zmenu")');
  await s.waitForSelector('.domov');
  t('prvá zmena zahodená, web bez zmeny', (await nicNecaka()) && !(await verejna('sluzby.html')).text.includes('Prvá skúšobná veta'));

  // Máriove grafiky s údajom v obrázku: pred zmenami sú všetky na webe
  const pocetFig = async c => ((await verejna(c)).text.match(/<figure class="fig"><a href="[^"]*img\/grafika\//g) || []).length;
  t('grafiky: pred zmenami obrázok hodín, 4 letáky a bannery, 7 obrázkov albumu bez piktogramov', (await verejna('kontakt.html')).text.includes('kontakt-hodiny-288') && (await pocetFig('letak.html')) === 4 && (await pocetFig('galeria/index.html')) === 7 && (await verejna('galeria/index.html')).text.includes('7 obrázkov') && !(await verejna('galeria/index.html')).text.includes('img/grafika/alt-'));
  // Mário 18. 11. 2026: karty akcií s fotkou tovaru (6 na Akciách, 4 na úvode), súbory sa načítajú; každá fotka má 300 a 600 px
  // (srcset pre náhľad na telefóne, D2) – 12 súborov
  { const ak = (await verejna('akcie/index.html')).text, uv = (await verejna('index.html')).text, fs = [...new Set(ak.match(/img\/akcie\/[a-z0-9-]+\.webp/g) || [])];
    t('akcie: karty s fotkou tovaru na Akciách a na úvode (srcset 300 a 600 px), súbory sa načítajú', (ak.match(/class="thumb foto"/g) || []).length === 6 && (uv.match(/class="thumb foto"/g) || []).length === 4
      && (ak.match(/ srcset="[^"]*-karta-\d+\.webp \d+w, [^"]*-karta-\d+\.webp \d+w" sizes=/g) || []).length === 6
      && fs.length === 12 && (await Promise.all(fs.map(async f => (await verejna(f)).kod))).every(k => k === 200)); }
  // pokyny majiteľa 17. 11. 2026: 3D karta (úvod, Služby), tabuľa na Kontakte, piktogramy na Službách
  { const u = (await verejna('index.html')).text, sl = (await verejna('sluzby.html')).text, ko = (await verejna('kontakt.html')).text;
    t('grafiky: pred zmenami 3D karta na úvode (aj miniatúra v páse faktov) a na Službách, tabuľa na Kontakte, piktogramy na Službách', u.includes('karta-3d-820') && u.includes('karta-3d-mini-208') && !u.includes('karta-nova') && sl.includes('karta-3d-480')
      && ko.includes('tabula-vysoka-k-240') && sl.includes('kontakt-zavolajte-480') && sl.includes('kontakt-napiste-480') && sl.includes('zlavy-480') && sl.includes('sluzba-vypocet-480') && sl.includes('sluzba-poradenstvo-480')
      && sl.includes('sluzba-sortiment-480') && sl.includes('sluzba-doprava-480') && sl.includes('sluzba-platba-180')); }

  // ---------- 3. otváracie hodiny ----------
  await dom('Otváracie hodiny');
  await s.locator('input[name="den[6][do]"]').fill('11:00');
  await obrazovka('hodiny');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  // náhľad Úvodu: jeho vložený skript sa spustí aj na webe s koncami riadkov CRLF (odtlačok pre CSP ako ho ráta prehliadač)
  { const n = await nahladStranky('index.html');
    t('náhľad Úvodu: otvorí sa s pásom Náhľad a bez chýb v konzole (žiadny zablokovaný skript)', n.kod === 200 && n.pas && n.chyby.length === 0, n.chyby.slice(0, 2).join(' | ').slice(0, 300)); }
  await zverejni('hodiny');
  { const hl = await s.locator('.hlaska.ok').innerText(), web1 = await otvoritWeb(), v = +(web1.split('?v=')[1] || 0);
    t('po zverejnení: správa nesľubuje 10 minút na serveri, ktorý neposiela hlavičky kešu', !hl.includes('10 minút') && hl.includes('načíta znova'), hl);
    t('po zverejnení: odkaz Otvoriť web má nové číslo revízie a ukáže novú stránku', v === +(web0.split('?v=')[1] || 0) + 1 && (await verejna('index.html?v=' + v)).text.includes('So 7:00 – 11:00'), web0 + ' → ' + web1); }
  for (const [c, vzor] of [['kontakt.html', '<td>Sobota</td><td>7:00 – 12:00</td>'.replace('12', '11')], ['index.html', 'So 7:00 – 11:00'], ['akcie/cement-325-r.html', 'So 7:00 – 11:00'], ['caste-otazky.html', 'sobota 7:00 – 11:00']]) {
    const v = await verejna(c); t(`hodiny na ${c}`, v.text.includes(vzor));
  }
  t('hodiny v údajoch pre Google', (await verejna('kontakt.html')).text.includes('"dayOfWeek": "Saturday", "opens": "07:00", "closes": "11:00"'));
  t('hodiny v hľadaní', (await verejna('assets/index.json')).text.includes('sobota 7:00 – 11:00'));
  // obrázky s pôvodnými hodinami (ikona na Kontakte, leták Prečo nakupovať, tabuľa s otváracou dobou) po zmene hodín zmiznú, text ostane
  const kh = (await verejna('kontakt.html')).text;
  t('grafiky: zmena hodín skryje obrázok hodín na Kontakte, tabuľka ostane', !kh.includes('kontakt-hodiny') && !kh.includes('khod-obr') && /<!--s:hodiny-kontakt--><table class="hours">/.test(kh));
  t('grafiky: zmena hodín skryje leták Prečo nakupovať a tabuľu s otváracou dobou', !(await verejna('letak.html')).text.includes('letak-preco-nakupovat') && (await pocetFig('letak.html')) === 3
    && !(await verejna('galeria/index.html')).text.includes('tabula-vysoka') && (await verejna('galeria/index.html')).text.includes('6 obrázkov'));
  t('grafiky: zmena hodín skryje tabuľu s otváracou dobou na Kontakte, 3D karta ostane', !kh.includes('tabula-vysoka') && (await verejna('index.html')).text.includes('karta-3d-820'));
  await s.goto(URL + 'kontakt.html'); await s.locator('.khod').scrollIntoViewIfNeeded();
  t('grafiky: karta Otváracie hodiny bez obrázka sa zobrazí', (await s.locator('.khod .hours').isVisible()) && (await s.locator('.khod picture').count()) === 0);
  await s.goto(URL + 'sprava/');
  await bezKoduSpravy(['index.html', 'kontakt.html', 'caste-otazky.html']);

  // ---------- 4. nová akcia s fotkou a cenou (časovaný test na telefóne) ----------
  const cdp = await kontext.newCDPSession(s);
  if (TELEFON) await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 150, downloadThroughput: 1.6e6 / 8 * 10, uploadThroughput: 1.5e6 / 8 });
  const tuk0 = tuknutia, t0 = Date.now();
  await s.goto(URL + 'sprava/');
  await dom('Akcie');
  await rozmyslaj(TELEFON);
  await obrazovka('akcie');
  await tuk('a:has-text("+ Pridať akciu")');
  await rozmyslaj(TELEFON);
  await pis('input[name=nazov]', 'Skúšobná akcia OSB', TELEFON);
  await tuk('label.cip:has-text("Znížené ceny")');
  await pis('textarea[name=karta]', 'OSB dosky na podlahy a steny za znížené ceny, priamo zo skladu v Nitre. Ceny s DPH.', TELEFON);
  await s.locator('input[name=letak_foto]').setInputFiles(`${VST}/velky.jpg`);
  tuknutia++;
  await s.waitForSelector('text=Fotka je pripravená', { timeout: 20000 }).catch(() => {});
  t('fotka zmenšená v telefóne pred odoslaním', (await s.locator('text=Fotka je pripravená').count()) === 1);
  await rozmyslaj(TELEFON);
  await pis('input[name="ceny[0][r][0][polozka]"]', 'OSB doska 12 mm', TELEFON);
  await pis('input[name="ceny[0][r][0][cena]"]', '16,58 €/ks', TELEFON);
  await tuk('label.prepinac:has-text("Ukázať na úvode")');
  await obrazovka('akcia-nova');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('upozornenie: z úvodu ustúpi posledná akcia', (await s.locator('.hlaska.var').count()) >= 1);
  await rozmyslaj(TELEFON);
  await zverejni('akcia-nova');
  const trvanie = (Date.now() - t0) / 1000, tukov = tuknutia - tuk0;
  if (TELEFON) await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  t(`nová akcia s fotkou a cenou: ${trvanie.toFixed(0)} s${TELEFON ? ' (≤ 180 s)' : ''}`, !TELEFON || trvanie <= 180);
  t(`nová akcia: ${tukov} ťuknutí (≤ 15)`, tukov <= 15);
  const nova = 'akcie/skusobna-akcia-osb.html';
  let v = await verejna(nova);
  t('nová stránka akcie existuje', v.kod === 200 && v.text.includes('<h1><span class="dr"><span>Skúšobná akcia OSB v akcii</span></span></h1>'));
  t('cena na stránke akcie', v.text.replace(/\u00a0/g, ' ').includes('<td>OSB doska 12 mm</td><td>16,58 €/ks</td>'), (v.text.match(/<td>OSB[^]*?<\/tr>/) || [''])[0]);
  const foto = (v.text.match(/img\/s\/\d{4}\/\d{2}\/skusobna-akcia-osb-[0-9a-f]{8}-1200\.webp/) || [''])[0];
  t('leták je WebP zo správy v šírkach 600 a 1200', !!foto && v.text.includes(foto.replace('-1200.', '-600.')));
  const f = await s.request.get(URL + foto);
  t('fotka sa načíta (WebP, bez EXIF)', f.status() === 200 && !(await f.body()).includes(Buffer.from('Exif')));
  t('karta na stránke Akcie', (await verejna('akcie/index.html')).text.includes('<h2 class="h3">Skúšobná akcia OSB</h2>'));
  t('karta na úvode', (await verejna('index.html')).text.includes('<h3>Skúšobná akcia OSB</h3>'));
  t('v bočnom zozname inej akcie', (await verejna('akcie/porfix.html')).text.includes('<b>Skúšobná akcia OSB</b>'));
  t('v hľadaní', (await verejna('assets/index.json')).text.includes('"p":"' + nova + '"'));
  t('v sitemap', (await verejna('sitemap.xml')).text.includes(nova));
  await bezKoduSpravy([nova, 'akcie/index.html', 'index.html']);
  await s.goto(URL + nova);
  await s.screenshot({ path: `${SNIMKY}/${PREFIX}-web-nova-akcia.png` });

  // ---------- 5. úprava ceny ----------
  await s.goto(URL + 'sprava/index.php?s=akcia&id=skusobna-akcia-osb');
  await pis('input[name="ceny[0][r][0][cena]"]', '15,90 €/ks');
  await obrazovka('akcia-uprava');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('cena');
  v = await verejna(nova);
  t('nová cena na webe, stará preč', v.text.includes('15,90 €/ks') && !v.text.includes('16,58'));
  t('nová cena v hľadaní', (await verejna('assets/index.json')).text.includes('15,90'));

  // ---------- 6. nový leták PDF na stránke Akcie ----------
  await s.goto(URL + 'sprava/');
  await dom('Cenník a letáky');
  await obrazovka('cennik');
  await s.locator('input[name=letak_pdf]').setInputFiles(`${VST}/letak.pdf`);
  await pis('input[name=text]', 'Leták akcie: skúšobný leták');
  await tuk('form:has(input[name=a][value=letak-pridat]) button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('letak');
  v = await verejna('akcie/index.html');
  const pdf = (v.text.match(/pdf\/s\/\d{4}\/\d{2}\/letak-akcie-skusobny-letak-[0-9a-f]{8}\.pdf/) || [''])[0];
  t('leták na stránke Akcie', !!pdf && v.text.includes('Leták akcie: skúšobný leták (PDF,'));
  const p = await s.request.get(URL + pdf);
  t('PDF sa dá stiahnuť', p.status() === 200 && (await p.body()).subarray(0, 5).toString() === '%PDF-');

  // ---------- 7. zmazanie (skrytie) akcie ----------
  await s.goto(URL + 'sprava/index.php?s=akcia&id=skusobna-akcia-osb');
  await tuk('button:has-text("Skryť akciu z webu")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('skrytie');
  v = await verejna(nova);
  t('stránka ostala s vetou, že akcia skončila, a noindex', v.text.includes('Táto akcia sa už skončila') && v.text.includes('<meta name="robots" content="noindex">'));
  t('karta zmizla zo stránky Akcie a z úvodu', !(await verejna('akcie/index.html')).text.includes('Skúšobná akcia OSB') && !(await verejna('index.html')).text.includes('Skúšobná akcia OSB'));
  t('zmizla z hľadania a sitemap', !(await verejna('assets/index.json')).text.includes(nova) && !(await verejna('sitemap.xml')).text.includes(nova));

  // ---------- 8. krok späť (vrátiť skrytie) ----------
  await s.goto(URL + 'sprava/');
  await dom('História');
  await obrazovka('historia');
  await tuk('button:has-text("Vrátiť")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('vratenie');
  t('po vrátení je akcia znova na webe', (await verejna('akcie/index.html')).text.includes('Skúšobná akcia OSB') && !(await verejna(nova)).text.includes('noindex'));

  // ---------- 8-1. Vrátiť v Histórii nezahodí rozpracovanú zmenu; dve zariadenia naraz ----------
  const nb = (x) => x.replace(/ /g, ' ');
  const jr = (x) => nb(x).replace(/\s+/g, ' ').trim();   // text prvku v jednom riadku
  await s.goto(URL + 'sprava/index.php?s=texty');
  await pis('textarea[name=sluzby_uvod]', 'Čakajúca veta Služieb, ktorá čaká na zverejnenie a nesmie sa stratiť.');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await s.goto(URL + 'sprava/index.php?s=historia');
  t('História pri rozpracovanej zmene: povie, že vrátiť sa dá až po zverejnení alebo zahodení', (await s.locator('main').innerText()).includes('Vrátiť sa dá až potom, keď zmeny, ktoré čakajú, zverejníte alebo zahodíte.'));
  await obrazovka('historia-s-rozpracovanou');
  await tuk('button:has-text("Vrátiť")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('Vrátiť pri rozpracovanej zmene: zmenu nezahodí a povie, čo urobiť', (await s.locator('.hlaska').allInnerTexts()).join(' ').includes('Najprv zverejnite alebo zahoďte zmeny, ktoré čakajú')
    && (await s.locator('p.vela').first().innerText()).includes('Texty stránok') && nb(await s.locator('.zmeny').innerText()).includes('Čakajúca veta Služieb'), (await s.locator('p.vela').first().innerText()).slice(0, 80));
  // druhé zariadenie (počítač) s tým istým účtom
  const k2 = await prehliadac.newContext({ viewport: { width: 1280, height: 800 }, locale: 'sk-SK' });
  const p2 = await k2.newPage();
  p2.on('dialog', (d) => d.accept());
  await p2.goto(URL + 'sprava/');
  await p2.locator('input[name=meno]').fill('Mário'); await p2.locator('input[name=heslo]').fill(HESLO);
  await p2.locator('button:has-text("Prihlásiť sa")').click();
  await p2.waitForSelector('.domov');
  // prvé zariadenie má otvorený formulár hodín; druhé medzitým rozpracovanú zmenu upraví
  await s.goto(URL + 'sprava/index.php?s=hodiny');
  await s.locator('input[name="den[6][do]"]').fill('10:00');
  await p2.goto(URL + 'sprava/index.php?s=texty');
  await p2.locator('textarea[name=sluzby_uvod]').fill('Veta Služieb upravená z druhého zariadenia, kým prvé malo otvorený formulár.');
  await p2.locator(NAHLAD).first().click();
  await p2.waitForSelector('h1:has-text("Náhľad zmeny")');
  await tuk(NAHLAD);
  await s.waitForLoadState('domcontentloaded');
  t('dve zariadenia: formulár zo starej obrazovky sa neuloží a správa povie prečo', (await s.locator('.hlaska.chyba').allInnerTexts()).join(' ').includes('Medzitým') && (await s.locator('h1').innerText()).startsWith('Otváracie hodiny'),
    (await s.locator('h1').innerText()) + ' ' + (await s.locator('.hlaska').allInnerTexts()).join(' ').slice(0, 120));
  t('dve zariadenia: čo majiteľ zmenil, ostalo vo formulári a veta povie, že ho stačí odoslať znova', await s.locator('input[name="den[6][do]"]').inputValue() === '10:00'
    && (await s.locator('.hlaska.chyba').allInnerTexts()).join(' ').includes('ostalo vo formulári'), await s.locator('input[name="den[6][do]"]').inputValue());
  await obrazovka('hodiny-medzitym');
  await s.goto(URL + 'sprava/index.php?s=nahlad');
  { const zm = nb(await s.locator('.zmeny').innerText());
    t('dve zariadenia: zmena z druhého zariadenia ostala celá, úprava zo starej obrazovky v nej nie je', zm.includes('upravená z druhého zariadenia') && !zm.includes('10:00'), zm.slice(0, 200)); }
  await s.goto(URL + 'sprava/index.php?s=hodiny');
  await s.locator('input[name="den[6][do]"]').fill('10:00');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  { const zm = nb(await s.locator('.zmeny').innerText());
    t('dve zariadenia: tá istá úprava z novej obrazovky sa k zmene pridá', zm.includes('upravená z druhého zariadenia') && zm.includes('10:00'), zm.slice(0, 200)); }
  // druhé zariadenie má ešte starý náhľad (bez hodín): jeho Zverejniť nesmie zverejniť zmenu, ktorú neukazoval
  await p2.locator('button:has-text("Zverejniť na webe")').click();
  await p2.waitForLoadState('domcontentloaded');
  t('dve zariadenia: Zverejniť zo starého náhľadu nič nezverejní', (await p2.locator('.hlaska.chyba').allInnerTexts()).join(' ').includes('Pozrite si náhľad znova') && !(await verejna('sluzby.html')).text.includes('upravená z druhého zariadenia')
    && (await verejna('kontakt.html')).text.includes('<td>Sobota</td><td>7:00 – 11:00</td>'), (await p2.locator('.hlaska').allInnerTexts()).join(' ').slice(0, 120));
  // tá istá obrazovka, iné pole (R1-3): napísaný text sa nestratí a pole, ktoré medzitým zmenilo druhé zariadenie, sa
  // druhým odoslaním neprepíše starým textom
  await s.goto(URL + 'sprava/index.php?s=texty');
  await p2.goto(URL + 'sprava/index.php?s=texty');
  const vetaUvod = 'Veta úvodu napísaná na prvom zariadení, kým druhé menilo inú vetu.';
  const vetaDruhe = 'Veta Služieb z druhého zariadenia, ktorá sa nesmie prepísať.';
  await s.locator('textarea[name=uvod_lede]').fill(vetaUvod);
  await p2.locator('textarea[name=sluzby_uvod]').fill(vetaDruhe);
  await p2.locator(NAHLAD).first().click();
  await p2.waitForSelector('h1:has-text("Náhľad zmeny")');
  await tuk(NAHLAD);
  await s.waitForLoadState('domcontentloaded');
  t('dve zariadenia, tá istá obrazovka: napísaný text ostal, pole zmenené druhým zariadením ukazuje nový stav', (await s.locator('h1').innerText()).startsWith('Texty')
    && await s.locator('textarea[name=uvod_lede]').inputValue() === vetaUvod && await s.locator('textarea[name=sluzby_uvod]').inputValue() === vetaDruhe,
    (await s.locator('.hlaska').allInnerTexts()).join(' ').slice(0, 160));
  await obrazovka('texty-medzitym');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  { const zm = nb(await s.locator('.zmeny').innerText());
    // zoznam zmien text skracuje (60 znakov): stačí začiatok oboch viet
    t('dve zariadenia, tá istá obrazovka: po druhom odoslaní sú v zmene obe vety', zm.includes(vetaUvod.slice(0, 40)) && zm.includes(vetaDruhe.slice(0, 40)), zm.slice(0, 300)); }
  await k2.close();
  await s.goto(URL + 'sprava/index.php?s=nahlad');
  await tuk('button:has-text("Zahodiť zmenu")');
  await s.waitForSelector('.domov');
  t('po skúške dvoch zariadení: zmena zahodená, web bez zmeny', (await nicNecaka()) && (await verejna('kontakt.html')).text.includes('<td>Sobota</td><td>7:00 – 11:00</td>'));

  // ---------- 8a. nová novinka v troch krokoch (V1; oprava 4, etapa 2) ----------
  await s.goto(URL + 'sprava/');
  await dom('Novinky');
  await obrazovka('novinky');
  const tukN = tuknutia;
  await tuk('a:has-text("+ Pridať novinku")');
  await s.waitForSelector('p.krok');
  t('nová novinka, krok 1 z 3: len názov a krátky popis', (await s.locator('p.krok').innerText()).includes('Krok 1 z 3') && (await s.locator('main input:not([type=hidden]), main textarea, main select').count()) === 2 && (await s.locator('input[type=file]').count()) === 0);
  await obrazovka('novinka-krok1');
  await pis('input[name=nazov]', 'Novinka', TELEFON);
  await pis('textarea[name=popis]', 'Nová skúšobná dlažba v ponuke predajne, popis len na overenie správy webu.');
  await tuk('button:has-text("Ďalej: fotky")');
  await s.waitForSelector('.hlaska.chyba');
  t('nová novinka: názov z jedného slova sa odmietne hneď v prvom kroku, napísané ostane vo formulári', (await s.locator('.hlaska.chyba').innerText()).includes('2 až 7 slov') && (await s.locator('input[name=nazov]').inputValue()) === 'Novinka'
    && (await s.locator('textarea[name=popis]').inputValue()).startsWith('Nová skúšobná dlažba') && (await nicNecaka()));
  await pis('input[name=nazov]', 'Skúšobná novinka dlažba');
  await tuk('button:has-text("Ďalej: fotky")');
  await s.waitForSelector('p.krok:has-text("Krok 2 z 3")');
  t('nová novinka: po prvom kroku je v rozpracovanej zmene (lišta Nezverejnené), na webe ešte nie je', (await nieciCaka()) && konceptPopis().includes('Nová novinka: Skúšobná novinka dlažba') && (await verejna('novinky/skusobna-novinka-dlazba.html')).kod === 404);
  await vyberFotky(s.locator('main'), `${VST}/letak.jpg`);
  await obrazovka('novinka-krok2');
  await tuk('button:has-text("Ďalej: ceny a obsah")');
  await s.waitForSelector('p.krok:has-text("Krok 3 z 3")');
  t('nová novinka, krok 3: fotka je časť Fotky s malým náhľadom; cenník sa píše priamo na obrazovke (tri prázdne riadky); Pridať ponúka Text, Fotky, Nadpis, Zoznam a PDF',
    jr(await s.locator('ul.zoznam.bloky').innerText()).includes('Fotky 1 fotka') && (await s.locator('ul.zoznam.bloky img.nahlad-casti').count()) === 1 && (await s.locator('#riadky .cena-riadok').count()) === 3
    && (await s.locator('.pridat button').allInnerTexts()).join(',') === 'Text,Fotky,Nadpis,Zoznam,PDF' && (await s.locator('a:has-text("na webe ↗")').count()) === 0);
  // text novinky je časť Text (tlačidlo Pridať odošle aj to, čo je na obrazovke rozpísané v cenníku)
  await pis('input[name="r[n0][nazov]"]', 'Dlažba Holland sivá');
  await pis('input[name="r[n0][pozn]"]', 'm², cena s DPH');
  await pis('input[name="r[n0][cena]"]', 'od 9,22 €/m2');
  await tuk('.pridat button:has-text("Text")');
  await s.waitForSelector('h1:has-text("Nový text")');
  t('obrazovka časti Text: tlačidlo B na tučné písmo a dve tlačidlá uloženia', (await s.locator('button[data-tucne]').count()) === 1 && (await s.locator('.dole.par button').count()) === 2 && !(await s.locator('main').innerText()).includes('**'));
  await pis('textarea[name=text]', 'Prvý odsek skúšobnej novinky.\n\nDruhý odsek skúšobnej novinky.');
  // označené slovo a tlačidlo B: slovo dostane z každej strany dve hviezdičky
  await s.locator('textarea[name=text]').evaluate((e) => { const i = e.value.indexOf('skúšobnej'); e.focus(); e.setSelectionRange(i, i + 'skúšobnej'.length); });
  await tuk('button[data-tucne]');
  t('tlačidlo B: označené slovo je medzi dvoma hviezdičkami', (await s.locator('textarea[name=text]').inputValue()).startsWith('Prvý odsek **skúšobnej** novinky.'), await s.locator('textarea[name=text]').inputValue());
  await obrazovka('novinka-novy-text');
  await tuk(SPAT);
  await s.waitForSelector('p.krok:has-text("Krok 3 z 3")');
  t('nová novinka: po uložení časti sa vráti na tretí krok; rozpísaný cenník je prvá časť stránky, Text posledná', (await s.locator('.hlaska.ok').innerText()).includes('Uložené. Na webe to bude')
    && jr(await s.locator('ul.zoznam.bloky li').first().innerText()).includes('Cenník 1 cena · od 9,22 €/m²') && (await s.locator('ul.zoznam.bloky li').count()) === 3
    && jr(await s.locator('ul.zoznam.bloky li').last().innerText()).includes('„Prvý odsek skúšobnej novinky.“') && (await s.locator('#riadky').count()) === 0, jr(await s.locator('ul.zoznam.bloky').innerText()).slice(0, 200));
  await tuk('details.dalsie-nast > summary');
  await tuk('label.prepinac:has-text("Ukázať na úvodnej stránke")');
  await obrazovka('novinka-krok3');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t(`nová novinka s fotkou, cenníkom a textom: ${tuknutia - tukN} ťuknutí (≤ 20), na piatich obrazovkách`, tuknutia - tukN <= 20);
  t('novinka: náhľad ukazuje, čo sa zmení (S8)', nb(await s.locator('.zmeny').innerText()).includes('Nová novinka „Skúšobná novinka dlažba“: 1 cena, 1 fotka'), nb(await s.locator('.zmeny').innerText()).slice(0, 200));
  // Upraviť ďalej z náhľadu vedie späť na tretí krok; krok sa nedá preskočiť adresou
  await tuk('a:has-text("Späť k úprave")');
  await s.waitForSelector('p.krok:has-text("Krok 3 z 3")');
  await s.goto(URL + 'sprava/index.php?s=novinka&id=nova&krok=3');
  t('nová novinka: krok 3 bez založenej novinky ukáže prvý krok', (await s.locator('p.krok').innerText()).includes('Krok 1 z 3'));
  await s.goto(URL + 'sprava/index.php?s=novinky');
  t('zoznam Novinky: rozpracovaná novinka má poznámku „ešte nie je na webe“ a otvorí sa na treťom kroku', nb(await s.locator('ul.zoznam li').first().innerText()).includes('ešte nie je na webe')
    && (await s.locator('ul.zoznam li a.riadok').first().getAttribute('href')).includes('krok=3'));
  await s.goto(URL + 'sprava/index.php?s=nahlad');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  await zverejni('novinka');
  const nn = 'novinky/skusobna-novinka-dlazba.html';
  v = await verejna(nn);
  t('novinka: stránka s nadpisom, cenníkom, fotkou a textom (tučné slovo)', v.kod === 200 && v.text.includes('<h1><span class="dr"><span>Skúšobná novinka dlažba</span></span></h1>') && v.text.includes('Druhý odsek skúšobnej novinky.') && v.text.includes('Prvý odsek <strong>skúšobnej</strong> novinky.')
    && /img\/s\/\d{4}\/\d{2}\/skusobna-novinka-dlazba-[0-9a-f]{8}-600\.webp/.test(v.text) && nb(v.text).includes('<!--s:novinka-obsah--><div class="content"><div class="cennik"><article class="cen rv"><div><b>Dlažba Holland sivá</b><span>m², cena s DPH</span></div><strong>od 9,22 €/m²</strong>'), (v.text.match(/<!--s:novinka-obsah-->.{0,300}/s) || [''])[0]);
  await s.goto(URL + 'sprava/index.php?s=novinka&id=skusobna-novinka-dlazba&krok=3');
  await s.waitForSelector('h1:has-text("Skúšobná novinka dlažba")');
  t('novinka na webe: krok sprievodcu v adrese už neplatí, otvorí sa jej obrazovka s odkazom na web', !s.url().includes('krok=') && (await s.locator('p.krok').count()) === 0 && (await s.locator('a:has-text("Otvoriť novinku na webe")').count()) === 1);
  t('novinka: v zozname Noviniek a na úvode', (await verejna('novinky/index.html')).text.includes('Skúšobná novinka dlažba') && (await verejna('index.html')).text.includes('Skúšobná novinka dlažba'));
  t('novinka: v hľadaní a sitemap', (await verejna('assets/index.json')).text.includes('"p":"' + nn + '"') && (await verejna('sitemap.xml')).text.includes(nn));
  await bezKoduSpravy([nn, 'novinky/index.html']);

  // ---------- 8a-1. cena v pôvodnej novinke (obsah stránky v blokoch) ----------
  await s.goto(URL + 'sprava/');
  await dom('Novinky');
  await tuk('a.riadok:has-text("Dekoračné kamene")');
  await s.waitForSelector('h2:has-text("Ceny na tejto stránke")');
  t('novinka: Ceny na tejto stránke a Obsah stránky s blokmi', nb(await s.locator('#ceny ~ ul').first().innerText()).includes('Cenník – Dekoračné kamene: od 8,95 € (5 položiek)')
    && (await s.locator('h2:has-text("Obsah stránky")').count()) === 1 && (await s.locator('button:has-text("Cenník")').count()) === 1);
  await obrazovka('novinka-obsah-stranky');
  await tuk(s.locator('#ceny ~ ul a.riadok').first());
  await s.waitForSelector('input[name="r[r0][cena]"]');
  await obrazovka('cennik-editor');
  await pis('input[name="r[r0][cena]"]', '11,90 €', TELEFON);
  await pis('input[name="r[r1][cena]"]', '11,90');
  await tuk('button:has-text("+ Ďalší riadok")');
  await s.waitForSelector('input[name="r[n1][nazov]"]');
  await pis('input[name="r[n1][nazov]"]', 'Kamenná kôra 10-20 cm');
  await pis('input[name="r[n1][pozn]"]', 'vrece 25 kg, cena s DPH');
  await pis('input[name="r[n1][cena]"]', '7,90');
  await tuk('[data-riadok]:has(input[name="poradie[]"][value="r0"]) button[data-dole]');
  t('cenník: ↓ posunie riadok (poradie na obrazovke)', (await s.locator('input[name="poradie[]"]').evaluateAll((x) => x.map((i) => i.value).slice(0, 2).join(','))) === 'r1,r0');
  await obrazovka('cennik-editor-zmeneny');
  t('cenník: riadky hore, dve tlačidlá uloženia v lište dole', (await s.locator('.dole.par button').allInnerTexts()).join('|') === 'Pozrieť a zverejniť|Uložiť a zmeniť ešte niečo');
  await tuk(SPAT);
  await s.waitForSelector('h2:has-text("Ceny na tejto stránke")');
  t('cenník uložený do rozpracovanej zmeny, späť na novinke', (await s.locator('.hlaska.ok').innerText()).includes('Uložené. Na webe to bude') && (await nieciCaka())
    && nb(await s.locator('#ceny ~ ul').first().innerText()).includes('od 7,90 € (6 položiek)'));
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  { const z = nb(await s.locator('.zmeny').innerText());
    t('náhľad: Čo sa zmení – nová cena, nový riadok, poradie, karta', z.includes('cenník: M16 Mramor okruhliak 2-4 cm, biely 11,20 € → 11,90 €') && z.includes('pribudol riadok Kamenná kôra 10-20 cm 7,90 €')
      && z.includes('iné poradie riadkov') && z.includes('karta v zozname noviniek od 8,95 € → od 7,90 €'), z.slice(0, 400)); }
  t('náhľad: stará cena 11,20 € je ešte v popise pre Google', nb(await s.locator('.hlaska.var').allInnerTexts().then((x) => x.join(' '))).includes('Stará cena 11,20 € je ešte v: popis pre Google.'));
  await tuk('button:has-text("Nahradiť starú cenu aj tam")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('náhľad: stará cena nahradená jedným ťuknutím', (await s.locator('.hlaska.var').allInnerTexts()).join(' ').includes('Stará cena je nahradená novou') && !nb((await s.locator('main').innerText())).includes('Stará cena 11,20 € je ešte v'));
  await zverejni('novinka-cena');
  { const p = nb((await verejna('novinky/dekoracne-kamene.html')).text), uv = nb((await verejna('index.html')).text), ni = nb((await verejna('novinky/index.html')).text);
    t('verejná novinka: nová cena, nový riadok, nové poradie, nový popis pre Google', p.includes('<strong>11,90 €</strong>') && !p.includes('11,20') && p.includes('<b>Kamenná kôra 10-20 cm</b>')
      && p.indexOf('M16 Mramor okruhliak 4-6') < p.indexOf('M16 Mramor okruhliak 2-4') && /<meta name="description" content="[^"]*11,90 €/.test(p));
    t('karta na úvode a v Novinkách: od 7,90 €', uv.includes('<b>od 7,90 €</b>') && ni.includes('<b>od 7,90 €</b>')); }
  await bezKoduSpravy(['novinky/dekoracne-kamene.html']);
  // novinka pridaná v správe dostane ďalší cenník tlačidlom Pridať: Cenník (nový cenník má tri prázdne riadky; uloží ho aj Pozrieť a zverejniť)
  await s.goto(URL + 'sprava/index.php?s=novinka&id=skusobna-novinka-dlazba');
  await tuk('.pridat button:has-text("Cenník")');
  await s.waitForSelector('h1:has-text("Nový cenník")');
  t('nový cenník: tri prázdne riadky hneď hore, nadpis pod nimi', (await s.locator('#riadky .cena-riadok').count()) === 3 && await s.evaluate(() => document.querySelector('input[name="r[n0][cena]"]').getBoundingClientRect().top < document.querySelector('input[name=nadpis]').getBoundingClientRect().top));
  await pis('input[name=nadpis]', 'Cenník dlažby');
  await pis('input[name="r[n0][nazov]"]', 'Dlažba Holland červená');
  await pis('input[name="r[n0][pozn]"]', 'm², cena s DPH');
  await pis('input[name="r[n0][cena]"]', 'od 9,80 €/m2');
  await obrazovka('cennik-novy');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('nová novinka: náhľad – nový blok Cenník', nb(await s.locator('.zmeny').innerText()).includes('Novinka „Skúšobná novinka dlažba“: nová časť Cenník „Cenník dlažby · 1 cena · od 9,80 €/m²“'), nb(await s.locator('.zmeny').innerText()).slice(0, 300));
  await zverejni('novinka-novy-cennik');
  t('nová novinka: druhý cenník je na konci obsahu stránky', nb((await verejna(nn)).text).includes('<h2 class="sh rv"><span class="dr"><span>Cenník dlažby</span></span></h2><div class="cennik"><article class="cen rv"><div><b>Dlažba Holland červená</b><span>m², cena s DPH</span></div><strong>od 9,80 €/m²</strong>'));
  await s.goto(URL + 'sprava/index.php?s=novinka&id=skusobna-novinka-dlazba');
  t('novinka: Ceny na tejto stránke majú oba cenníky', nb(await s.locator('#ceny ~ ul').first().innerText()).includes('Cenník – Cenník dlažby: od 9,80 €/m² (1 položka)') && (await s.locator('#ceny ~ ul').first().locator('li').count()) === 2);

  // ---------- 8b. sviatok bez zmeny bežných hodín (V2) ----------
  await s.goto(URL + 'sprava/');
  await dom('Otváracie hodiny');
  await s.locator('form.vynimka input[name=od]').fill('2026-12-24');
  await s.locator('form.vynimka input[name=do]').fill('2026-12-26');
  await pis('form.vynimka input[name=nazov]', 'Vianoce');
  await obrazovka('hodiny-oznam');
  await tuk('form:has(input[name=a][value=vynimka-pridat]) button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('oznam: náhľad „pred → po“', nb(await s.locator('.zmeny').innerText()).includes('Vianoce 24. 12. – 26. 12. 2026: zatvorené'));
  // S3: z náhľadu späť do formulára, zmena ostane
  await tuk('a:has-text("Späť k úprave")');
  t('Upraviť ďalej vedie do formulára hodín (S3)', (await s.locator('h1').innerText()).startsWith('Otváracie hodiny') && (await nieciCaka()));
  await tukNahlad();
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('oznam');
  for (const [c, bezne] of [['kontakt.html', '<td>Sobota</td><td>7:00 – 11:00</td>'], ['index.html', 'So 7:00 – 11:00'], ['akcie/porfix.html', 'So 7:00 – 11:00']]) {
    const x = nb((await verejna(c)).text); t(`oznam na ${c}, bežné hodiny ostali`, x.includes('Vianoce 24. 12. – 26. 12. 2026: zatvorené') && x.includes(bezne));
  }
  t('oznam v údajoch pre Google', (await verejna('kontakt.html')).text.includes('"specialOpeningHoursSpecification": [{"@type": "OpeningHoursSpecification", "validFrom": "2026-12-24", "validThrough": "2026-12-26"'));
  await s.goto(URL + 'kontakt.html');
  t('oznam je na webe viditeľný (pred koncom)', await s.locator('[data-do="2026-12-26"]').first().isVisible());

  // ---------- 8c. fotka v galérii (V3) ----------
  await s.goto(URL + 'sprava/');
  await dom('Fotky v galérii');
  await obrazovka('galeria');
  const gt = nb(await s.locator('main').innerText());
  t('galéria v správe: albumy grafiky a poznámka pri obrázku so starými hodinami', gt.includes('Letáky a bannery') && gt.includes('Logo a firemná grafika') && gt.includes('nie je na webe')
    && (await s.locator('.fotky-mriezka li.skryta:has(img[alt^="Leták Prečo nakupovať"])').count()) === 1 && (await s.locator('.fotky-mriezka li.skryta:has(img[alt^="Firemná tabuľa s adresou"])').count()) === 1);
  // fotka z telefónu: vybrať → pripraví a nahrá sa sama → Uložiť a zmeniť ešte niečo → ťuknúť na ňu a napísať, čo na nej je
  const fg = s.locator('form.nove-fotky').first();
  t('galéria: po výbere je fotka pripravená (zmenšená v telefóne) a ukážu sa dve tlačidlá uloženia', (await vyberFotky(fg, `${VST}/letak.jpg`)) === 1 && (await fg.locator('.fronta-stav').innerText()).includes('Fotka je pripravená')
    && (await fg.locator('.dole button:visible').allInnerTexts()).join('|') === 'Pozrieť a zverejniť|Uložiť a zmeniť ešte niečo' && +(await fg.locator('li.hotova').getAttribute('data-kb')) > 20 && +(await fg.locator('li.hotova').getAttribute('data-kb')) < 1500, await fg.locator('.fronta-stav').innerText().catch(() => ''));
  await tukS(fg.locator('button[name=po][value=spat]'));
  await s.waitForSelector('.hlaska.ok');
  t('galéria: Uložiť a zmeniť ešte niečo vráti na Fotky v galérii; fotka je prvá v albume s predvoleným popisom', (await s.locator('h1').innerText()) === 'Galéria' && (await s.locator('.hlaska.ok').innerText()).includes('Fotka je pridaná')
    && (await nieciCaka()) && (await s.locator('.fotky-mriezka:not(.nove) img').first().getAttribute('alt')) === 'Naša predajňa a sklad – fotka 14', await s.locator('.fotky-mriezka:not(.nove) img').first().getAttribute('alt'));
  await tukS(s.locator('.fotky-mriezka:not(.nove) a.nahlad-fotky').first());
  await s.waitForSelector('h1:has-text("Fotka")');
  t('hárok fotky: fotka 1 z 14, pole Čo je na fotke a dve tlačidlá uloženia', nb(await s.locator('p.vela').first().innerText()).includes('Naša predajňa a sklad. Fotka 1 z 14.') && (await s.locator('input[name=popis]').inputValue()) === 'Naša predajňa a sklad – fotka 14'
    && (await s.locator('.dole.par button').allInnerTexts()).join('|') === 'Pozrieť a zverejniť|Uložiť a zmeniť ešte niečo');
  await obrazovka('harok-fotky');
  await pis('input[name=popis]', 'Skúšobná fotka regálu v predajni');
  await tuk('.dole.par button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  await zverejni('galeria');
  v = await verejna('galeria/index.html');
  t('galéria: nová fotka s popisom a počet', v.text.includes('alt="Skúšobná fotka regálu v predajni"') && v.text.includes('14 fotografií'));

  // ---------- 8d. text stránky (V4) ----------
  await s.goto(URL + 'sprava/');
  await dom('Texty stránok');
  await obrazovka('texty');
  await pis('textarea[name=sluzby_uvod]', 'Skúšobná veta pod nadpisom Služieb: poradenstvo a cenová ponuka sú zadarmo.');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('texty: náhľad „pred → po“', nb(await s.locator('.zmeny').innerText()).includes('Služby – veta pod nadpisom'));
  await zverejni('texty');
  t('texty: nová veta na stránke Služby', nb((await verejna('sluzby.html')).text).includes('Skúšobná veta pod nadpisom Služieb'));

  // ---------- 8e. telefón a e-mail (V4) a vrátenie ----------
  await s.goto(URL + 'sprava/');
  await dom('Kontakt a firma');
  await obrazovka('kontakt');
  await pis('input[name=mobil]', '0905 111 222');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('kontakt: náhľad „pred → po“', nb(await s.locator('.zmeny').innerText()).includes('Mobil: 0905 622 223 → 0905 111 222'));
  await zverejni('kontakt');
  let stare = 0;
  for (const c of ['index.html', 'kontakt.html', 'akcie/porfix.html', 'katalog/dlazby.html', nn, 'sluzby.html']) {
    const x = nb((await verejna(c)).text); if (x.includes('0905 622 223') || x.includes('421905622223')) stare++;
    t(`kontakt: nový mobil na ${c}`, x.includes('0905 111 222') && x.includes('tel:+421905111222'));
  }
  t('kontakt: starý mobil nikde', stare === 0);
  // karty Kontaktu: grafika „Zavolajte nám“ má staré číslo v obrázku, preto zmizne; karta ostane s novým číslom
  const kk = (await verejna('kontakt.html')).text;
  t('kontakt: zmena mobilu skryje obrázok Zavolajte nám, karta ostane', !kk.includes('kontakt-zavolajte') && kk.includes('kontakt-napiste-480') && /<h2 class="kk-n">Zavolajte nám<\/h2><a class="big kk-hl" href="tel:\+421905111222">/.test(kk));
  t('grafiky: zmena mobilu skryje aj vizitku, kartu a leták so sortimentom', (await pocetFig('galeria/index.html')) === 4 && (await verejna('galeria/index.html')).text.includes('4 obrázky')
    && !(await verejna('galeria/index.html')).text.includes('vizitka') && !(await verejna('letak.html')).text.includes('letak-stavebniny-richtarik') && (await pocetFig('letak.html')) === 2);
  t('päta: zmena mobilu skryje 3D vizitku v päte (úvod, Kontakt, Dlažby, 404), päta ostane', (await vizitkyVPate()) === 0
    && PATA_VIZ.length === (await Promise.all(PATA_VIZ.map(async c => (await verejna(c)).text))).filter(x => /<!--s:pata-grafika--><!--\/s:pata-grafika-->\r?\n  <div class="wrap bottom">/.test(x)).length);
  { const u = (await verejna('index.html')).text, sl = (await verejna('sluzby.html')).text;
    t('grafiky: zmena mobilu – na úvode a na Službách plochá karta namiesto 3D (miniatúra v páse faktov zmizne), na Službách bez Zavolajte nám, Napíšte nám ostane', u.includes('karta-nova-671') && !u.includes('karta-3d')
      && sl.includes('karta-nova-671') && !sl.includes('karta-3d') && !sl.includes('kontakt-zavolajte') && sl.includes('kontakt-napiste-480')); }
  await s.goto(URL + 'sluzby.html'); await s.locator('.cta-pas').scrollIntoViewIfNeeded();
  t('Služby: výzva pred pätou s jedným piktogramom sa zobrazí', (await s.locator('.cta-ik picture').count()) === 1 && (await s.locator('.cta-ik picture img').first().isVisible()));
  await s.goto(URL + 'kontakt.html'); await s.locator('.kk2').scrollIntoViewIfNeeded();
  t('kontakt: karta bez obrázka sa zobrazí', (await s.locator('.kk.bez-obr .big').first().isVisible()) && (await s.locator('.kk.bez-obr picture').count()) === 0);
  await s.goto(URL + 'sprava/');
  await dom('História');
  t('História ukazuje, čo sa zmenilo (S8)', nb(await s.locator('.zmeny-h').first().textContent()).includes('0905 111 222'));
  await tuk('button:has-text("Vrátiť")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('kontakt-vratenie');
  t('kontakt: po vrátení pôvodný mobil', nb((await verejna('kontakt.html')).text).includes('0905 622 223') && !nb((await verejna('index.html')).text).includes('0905 111 222'));
  t('kontakt: po vrátení je obrázok Zavolajte nám späť', (await verejna('kontakt.html')).text.includes('kontakt-zavolajte-480'));
  t('grafiky: po vrátení mobilu je 3D karta späť (aj miniatúra) a na Službách oba piktogramy', (await verejna('index.html')).text.includes('karta-3d-820') && (await verejna('index.html')).text.includes('karta-3d-mini-208') && (await verejna('sluzby.html')).text.includes('karta-3d-480')
    && (await verejna('sluzby.html')).text.includes('kontakt-zavolajte-480'));
  t('grafiky: po vrátení mobilu sú vizitka, karta a leták so sortimentom späť', (await pocetFig('galeria/index.html')) === 6 && (await verejna('galeria/index.html')).text.includes('vizitka-n') && (await pocetFig('letak.html')) === 3);
  t('päta: po vrátení mobilu je 3D vizitka späť v päte (úvod, Kontakt, Dlažby, 404)', (await vizitkyVPate()) === PATA_VIZ.length);
  t('päta: 3D vizitka sa na Kontakte vykreslí medzi obsahom päty a pásom s copyrightom', await vizitkaVidno('kontakt.html'));

  // ---------- 8f. e-mail a pevná linka: obrázok s údajom zmizne, po vrátení je späť ----------
  // (hodiny sú od kroku 3 zmenené, preto je v albume grafiky 6 obrázkov a na Letáku 3)
  for (const [pole, hodnota, popis, zmizne, ostane] of [['email', 'predajna@stavebniny-test.sk', 'e-mail', 'kontakt-napiste', 'kontakt-zavolajte-480'],
    ['pevna', '037 111 22 33', 'pevná linka', 'kontakt-zavolajte', 'kontakt-napiste-480']]) {
    await s.goto(URL + 'sprava/');
    await dom('Kontakt a firma');
    await pis(`input[name=${pole}]`, hodnota);
    await tuk(NAHLAD);
    await s.waitForSelector('h1:has-text("Náhľad zmeny")');
    t(`kontakt (${popis}): náhľad ukazuje novú hodnotu`, nb(await s.locator('.zmeny').innerText()).includes(hodnota));
    await zverejni(`kontakt-${pole}`);
    const k2 = (await verejna('kontakt.html')).text, g2 = (await verejna('galeria/index.html')).text;
    t(`kontakt (${popis}): zmena skryje len obrázok s týmto údajom, karta ostane s novou hodnotou`, !k2.includes(zmizne) && k2.includes(ostane) && nb(k2).includes(hodnota));
    t(`grafiky (${popis}): zmena skryje vizitku, kartu a leták so sortimentom`, (await pocetFig('galeria/index.html')) === 4 && !g2.includes('vizitka') && !g2.includes('karta-n')
      && !(await verejna('letak.html')).text.includes('letak-stavebniny-richtarik') && (await pocetFig('letak.html')) === 2);
    t(`päta (${popis}): zmena skryje 3D vizitku v päte`, (await vizitkyVPate()) === 0);
    await s.goto(URL + 'sprava/');
    await dom('História');
    await tuk('button:has-text("Vrátiť")');
    await s.waitForSelector('h1:has-text("Náhľad zmeny")');
    await zverejni(`kontakt-${pole}-vratenie`);
    const k3 = (await verejna('kontakt.html')).text;
    t(`kontakt (${popis}): po vrátení sú oba obrázky a pôvodná hodnota späť`, k3.includes('kontakt-zavolajte-480') && k3.includes('kontakt-napiste-480') && !nb(k3).includes(hodnota));
    t(`grafiky (${popis}): po vrátení sú vizitka, karta a leták so sortimentom späť`, (await pocetFig('galeria/index.html')) === 6 && (await verejna('galeria/index.html')).text.includes('vizitka-n') && (await pocetFig('letak.html')) === 3);
    t(`päta (${popis}): po vrátení je 3D vizitka späť v päte`, (await vizitkyVPate()) === PATA_VIZ.length);
  }

  // ---------- 8g. obrázok pridaný do albumu grafiky: v rámiku má obe šírky, na Galérii sa vykreslí a otvorí ----------
  await s.goto(URL + 'sprava/');
  await dom('Fotky v galérii');
  const fgg = s.locator('form.nove-fotky:has(input[name=miesto][value="galeria:grafika"])');
  await vyberFotky(fgg, `${VST}/letak.jpg`);
  await tukS(fgg.locator('button[name=po][value=spat]'));
  await s.waitForSelector('.hlaska.ok');
  await tukS(s.locator('form.nove-fotky:has(input[name=miesto][value="galeria:grafika"]) .fotky-mriezka:not(.nove) a.nahlad-fotky').first());
  await s.waitForSelector('h1:has-text("Fotka")');
  await pis('input[name=popis]', 'Skúšobný obrázok do albumu grafiky');
  await tuk('.dole.par button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  await zverejni('galeria-grafika');
  v = await verejna('galeria/index.html');
  // účel grafika: v rámiku šírky 480, 720 a 960 px (a veľký obrázok v srcset), ťuk otvorí veľký obrázok
  const mg = v.text.match(/<a href="\.\.\/(img\/s\/[^"]+-\d+\.webp)" data-lb="1"[^>]*><picture>(?:<source[^>]*>)?<img src="\.\.\/img\/s\/[^"]+-960\.webp" srcset="\.\.\/(img\/s\/[^"]+-480\.webp) 480w, \.\.\/img\/s\/[^"]+-720\.webp 720w, \.\.\/img\/s\/[^"]+-960\.webp 960w, \.\.\/img\/s\/[^"]+\.webp \d+w" sizes="[^"]+" alt="Skúšobný obrázok do albumu grafiky"/);
  t('grafiky: pridaný obrázok je v albume so šírkami 480, 720 a 960 px a s veľkým obrázkom', !!mg && v.text.includes('7 obrázkov'));
  t('grafiky: súbory pridaného obrázka sa načítajú', !!mg && (await verejna(mg[1])).kod === 200 && (await verejna(mg[2])).kod === 200);
  await s.goto(URL + 'galeria/index.html');
  const ob = s.locator('img[alt="Skúšobný obrázok do albumu grafiky"]');
  await ob.scrollIntoViewIfNeeded();
  await s.waitForFunction(() => { const i = document.querySelector('img[alt="Skúšobný obrázok do albumu grafiky"]'); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 10000 }).catch(() => {});
  t('grafiky: pridaný obrázok sa na Galérii vykreslí (menší súbor do rámika)', await ob.evaluate((i) => i.naturalWidth > 0 && i.getBoundingClientRect().width > 40 && /-(480|720)\.(webp|avif)$/.test(i.currentSrc)), await ob.evaluate((i) => i.currentSrc.split('/').pop()));
  await ob.click();
  await s.waitForSelector('#lb:not([hidden]) img', { timeout: 5000 }).catch(() => {});
  t('grafiky: ťuk na pridaný obrázok otvorí veľký obrázok', (await s.locator('#lb:not([hidden]) img').count()) === 1 && !!mg && (await s.locator('#lb img').getAttribute('src') || '').endsWith(mg[1].split('/').pop()) && !/-(480|720|960)\.webp$/.test(mg[1]));
  await s.keyboard.press('Escape');

  // ---------- 8h. skrytie všetkých letákov: časť Letáky a bannery zmizne aj s nadpisom, po zobrazení jedného je späť ----------
  for (const meno of ['Leták Prečo nakupovať', 'Leták so sortimentom', 'Reklamný banner so sortimentom', 'Široký reklamný banner']) {
    await s.goto(URL + 'sprava/index.php?s=galeria');
    await tukS(s.locator(`form.nove-fotky:has(input[name=miesto][value="galeria:letaky"]) a.nahlad-fotky:has(img[alt^="${meno}"])`));
    await s.waitForSelector('h1:has-text("Fotka")');
    await tukS('button:has-text("Skryť fotku z webu")');
    await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  }
  await zverejni('letaky-skryte');
  v = await verejna('letak.html');
  t('letáky: po skrytí všetkých zmizne časť aj s nadpisom, stránka ostane', v.kod === 200 && !v.text.includes('Letáky a bannery') && (await pocetFig('letak.html')) === 0 && /<!--s:galeria-letaky--><!--\/s:galeria-letaky-->/.test(v.text) && v.text.includes('Staršie letáky'));
  await s.goto(URL + 'sprava/index.php?s=galeria');
  t('letáky: skryté letáky sú v správe označené „skrytá“', (await s.locator('form.nove-fotky:has(input[name=miesto][value="galeria:letaky"]) li.skryta .znak:has-text("skrytá")').count()) >= 3);
  await tukS(s.locator('form.nove-fotky:has(input[name=miesto][value="galeria:letaky"]) a.nahlad-fotky:has(img[alt^="Široký reklamný banner"])'));
  await s.waitForSelector('h1:has-text("Fotka")');
  await tukS('button:has-text("Znova zobraziť fotku")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('letaky-zobrazeny');
  v = await verejna('letak.html');
  t('letáky: po zobrazení jedného je časť s nadpisom späť', v.text.includes('Letáky a bannery') && (await pocetFig('letak.html')) === 1 && v.text.includes('banner-super-ceny'));

  // ---------- 8i. balík so starým telefónom nahratý cez web, na ktorom majiteľ telefón zmenil ----------
  if (BALIK) {
    await s.goto(URL + 'sprava/');
    await dom('Kontakt a firma');
    await pis('input[name=mobil]', '0905 111 222');
    await tuk(NAHLAD);
    await s.waitForSelector('h1:has-text("Náhľad zmeny")');
    await zverejni('balik-kontakt');
    for (const [c, x] of Object.entries(BALIK)) fs.writeFileSync(`${WWW}/${c}`, x);   // niekto nahral tri stránky z balíka znova
    await s.goto(URL + 'sprava/');
    t('balík so starým telefónom: Domov upozorní a ponúkne Vrátiť na web moje zmeny', (await s.locator('.hlaska.var:has-text("Web bol nahratý zo staršej verzie")').count()) === 1);
    await tuk('button:has-text("Vrátiť na web moje zmeny")');
    await s.waitForSelector('h1:has-text("Náhľad zmeny")');
    await zverejni('balik-obnovenie');
    let st = 0, nv = 0;
    for (const c of Object.keys(BALIK)) { const x = nb((await verejna(c)).text); if (x.includes('0905 622 223') || x.includes('421905622223')) st++; if (x.includes('tel:+421905111222')) nv++; }
    t('balík so starým telefónom: po obnovení nie je staré číslo ani v lište, päte a na tlačidlách', st === 0 && nv === Object.keys(BALIK).length, `staré na ${st}, nové na ${nv} stránkach`);
    await s.goto(URL + 'sprava/');
    t('balík so starým telefónom: upozornenie na Domove zmizlo, až keď je web v poriadku', (await s.locator('.hlaska.var:has-text("Web bol nahratý")').count()) === 0);
    await dom('Kontakt a firma');
    await pis('input[name=mobil]', '0905 622 223');
    await tuk(NAHLAD);
    await s.waitForSelector('h1:has-text("Náhľad zmeny")');
    await zverejni('balik-kontakt-spat');
    t('balík so starým telefónom: pôvodný mobil späť', nb((await verejna('kontakt.html')).text).includes('0905 622 223') && !nb((await verejna('index.html')).text).includes('0905 111 222'));
  }

  // ---------- 8j. oznam po prerušenom zverejnení; web, ktorý sa nepodarilo vrátiť celý ----------
  fs.writeFileSync(`${DATA}/oznam.json`, JSON.stringify({ druh: 'vratene', cas: 0 }));   // prerušený zápis vrátila iná požiadavka
  await s.goto(URL + 'sprava/');
  t('prerušené zverejnenie: správa po prihlásení povie, že web je celý v pôvodnom stave', (await s.locator('.hlaska.var').allInnerTexts()).join(' ').includes('Web je celý v pôvodnom stave'));
  await obrazovka('domov-oznam');
  await s.goto(URL + 'sprava/');
  t('prerušené zverejnenie: oznam sa ukáže raz', !(await s.locator('main').innerText()).includes('Posledné zverejnenie sa nedokončilo'));
  await s.goto(URL + 'sprava/index.php?s=texty');
  await pis('textarea[name=sluzby_uvod]', 'Veta Služieb na skúšku webu, ktorý sa nepodarilo vrátiť celý.');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  fs.writeFileSync(`${DATA}/zurnal.json`, JSON.stringify({ zaloha: '20000101-000000-000000', ciele: {} }));   // zápis, ktorý sa nedá vrátiť (záloha chýba)
  await s.goto(URL + 'sprava/index.php?s=nahlad');
  await obrazovka('nahlad-nevrateny');
  t('nevrátený web: náhľad to povie a nedá sa zverejniť', (await s.locator('.hlaska.chyba').allInnerTexts()).join(' ').includes('nepodarilo vrátiť celý') && (await s.locator('button:has-text("Zverejniť na webe")').count()) === 0);
  await tuk('button:has-text("Zahodiť zmenu")');
  await s.waitForSelector('.domov');
  { const hz = (await s.locator('.hlaska').allInnerTexts()).join(' | ');
    t('nevrátený web: po zahodení správa netvrdí „Web ostal bez zmeny“ a upozornenie trvá', hz.includes('Zmeny, ktoré čakali, sú zahodené.') && !hz.includes('Web ostal bez zmeny') && hz.includes('nepodarilo vrátiť celý'), hz.slice(0, 200)); }
  fs.rmSync(`${DATA}/zurnal.json`, { force: true });
  await s.goto(URL + 'sprava/');
  t('nevrátený web: keď prekážka zmizne, upozornenie odíde', (await s.locator('.hlaska.chyba').count()) === 0 && (await nicNecaka()));

  // ---------- 8k. akcie a ceny: zmena len v údajoch, tabuľka cien z cenníka, zoznam zmien, rovnaký názov, veľké písmená ----------
  // dátum „Platí do“ skrytej akcie sa na webe neukazuje (stránka má len vetu, že akcia skončila; dátum viditeľnej akcie je od
  // fázy 2 na webe): zmena sa dá uložiť vlastným tlačidlom a zoznam „Čo sa zmení“ ju pomenuje
  await s.goto(URL + 'sprava/index.php?s=akcia&id=stavebne-naradie');
  await tuk('button:has-text("Skryť akciu z webu")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('skryta-naradie');
  await s.goto(URL + 'sprava/index.php?s=akcia&id=stavebne-naradie');
  await otvor('dalsie');
  await s.locator('input[name=plati_do]').fill('2031-12-31');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  { const zm = (await s.locator('.zmeny').count()) ? nb(await s.locator('.zmeny').innerText()) : '', hl = (await s.locator('.hlaska.ok').allInnerTexts()).join(' ');
    t('len dátum Platí do: zoznam „Čo sa zmení“ ho pomenuje a nič iné (žiadne texty pre Google)', zm.trim() === 'Akcia „Stavebné náradie“: platí do 31. 12. 2031', zm);
    t('len dátum Platí do: náhľad povie, že stránky webu sa nezmenia, a ponúkne Uložiť zmenu', hl.includes('Stránky webu sa nezmenia') && (await s.locator('button:has-text("Uložiť zmenu")').count()) === 1 && (await s.locator('button:has-text("Zverejniť na webe")').count()) === 0, hl); }
  await obrazovka('nahlad-len-udaje');
  if (await s.locator('button:has-text("Uložiť zmenu")').count()) { await tuk('button:has-text("Uložiť zmenu")'); await s.waitForLoadState('domcontentloaded'); }
  t('len dátum Platí do: uložené, nič nezostalo rozpracované', (await s.locator('.hlaska.ok').allInnerTexts()).join(' ').includes('Zmena je uložená') && (await nicNecaka()), (await s.locator('.hlaska').allInnerTexts()).join(' | ').slice(0, 200));
  await s.goto(URL + 'sprava/index.php?s=akcia&id=stavebne-naradie');
  t('len dátum Platí do: formulár akcie ho po uložení ukazuje', (await s.locator('input[name=plati_do]').inputValue()) === '2031-12-31');
  if (await nieciCaka()) { await s.goto(URL + 'sprava/index.php?s=nahlad'); await tuk('button:has-text("Zahodiť zmenu")'); await s.waitForSelector('.domov'); }
  // úprava textu akcie s cenami z cenníka: nad tabuľkou ostáva odkaz na cenník (nie „zadané dnes“); text s veľkými písmenami ostáva
  await s.goto(URL + 'sprava/index.php?s=akcia&id=komin-qatro');
  await otvor('texty');
  await pis('textarea[name=karta]', 'Komínový systém STADREKO Qatro a tvárnice KNAUF za akciové ceny priamo zo skladu v Nitre.');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  { const zm = nb(await s.locator('.zmeny').innerText()), var_ = (await s.locator('.hlaska.var').allInnerTexts()).join(' ');
    t('úprava textu akcie: v zozname zmien je len text (žiadne texty pre Google) a žiadne upozornenie na cenu na letáku', zm.includes('Text akcie „Komín Stadreko“') && !zm.includes('texty pre Google') && !var_.includes('fotke letáku'), zm + ' | ' + var_); }
  await zverejni('akcia-len-text');
  v = await verejna('akcie/komin-qatro.html');
  { const x = nb(v.text.replace(/&nbsp;/g, ' '));
    t('úprava textu akcie: nad cenami ostal odkaz na cenník z 28. 1. 2026, nie „zadané dnes“', />Cenník akcií z 28\. 1\. 2026 \(PDF\)<\/a>/.test(x) && !x.includes('Akciové ceny (zadané'), (x.match(/<h2 class="sh rv" id="ceny-[^]*?<\/h2>/) || [''])[0].slice(0, 200));
    t('text napísaný veľkými písmenami je na webe veľkými (stránka akcie aj karta na Akciách)', x.includes('Komínový systém STADREKO Qatro a tvárnice KNAUF za akciové ceny')
      && nb((await verejna('akcie/index.html')).text).includes('Komínový systém STADREKO Qatro a tvárnice KNAUF za akciové ceny'), (x.match(/<p class=lede>[^<]*/) || [''])[0]); }
  // cena s medzerou medzi tisíckami a nový obrázok na karte akcie; veta na Cenníku ráta len akcie s cenami z aktuálneho cenníka
  await s.goto(URL + 'sprava/index.php?s=akcia&id=skusobna-akcia-osb');
  await pis('input[name="ceny[0][r][0][cena]"]', '1 250,50 €/paleta');
  await otvor('fotky');
  await s.locator('input[name=karta_foto]').setInputFiles(`${VST}/letak.jpg`);
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  { const chyba = (await s.locator('.hlaska.chyba').allInnerTexts()).join(' '), zm = (await s.locator('.zmeny').count()) ? nb(await s.locator('.zmeny').innerText()) : '';
    t('cena „1 250,50 €/paleta“ s medzerou medzi tisíckami sa prijme', chyba === '' && zm.includes('→ 1250,50 €/paleta'), chyba + zm);
    t('nový obrázok na karte akcie je v zozname „Čo sa zmení“', zm.includes('Akcia „Skúšobná akcia OSB“: nový obrázok na karte') && !zm.includes('texty pre Google'), zm); }
  await zverejni('akcia-cena-obrazok');
  t('cena s medzerou medzi tisíckami je na webe', nb((await verejna(nova)).text).includes('<td>OSB doska 12 mm</td><td>1250,50 €/paleta</td>') && /class="thumb foto" src="\.\.\/img\/s\//.test((await verejna('akcie/index.html')).text));
  await s.goto(URL + 'sprava/index.php?s=cennik');
  { const leg = nb(await s.locator('fieldset.pole legend').first().innerText());
    t('Cenník: veta ráta len akcie s cenami z aktuálneho cenníka (10, bez cien zadaných v správe)', leg.includes('pri 10 akciách sú z cenníka z 28. 1. 2026'), leg); }
  // nová akcia s názvom, aký už má iná viditeľná akcia: chyba hneď v prvom náhľade, rada vedie do časti Ďalšie nastavenia
  await s.goto(URL + 'sprava/index.php?s=akcia&id=nova');
  await pis('input[name=nazov]', 'Ytong');
  await pis('textarea[name=karta]', 'Nový leták na pórobetónové tvárnice a preklady, ceny s DPH do vypredania zásob.');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  { const ch = (await s.locator('.hlaska.chyba').allInnerTexts()).join(' ');
    t('rovnaký názov akcie: chyba už pri vytvorení, s radou, čo pomôže', ch.includes('Rovnaký nadpis „Ytong v akcii“') && ch.includes('„Ďalšie nastavenia“') && ch.includes('pole „Nadpis stránky“') && !ch.includes('Zmeňte názov.')
      && (await s.locator('button:has-text("Zverejniť na webe")').count()) === 0, ch.slice(0, 300)); }
  await obrazovka('nahlad-rovnaky-nazov');
  await tuk('a:has-text("Späť k úprave")');
  await s.waitForSelector('input[name=seo_h1]');
  t('rovnaký názov akcie: Upraviť ďalej otvorí formulár s rozbalenou časťou Ďalšie nastavenia', await s.locator('details.dalsie-nast').evaluate((d) => d.open) && (await s.locator('input[name=seo_h1]').inputValue()) === 'Ytong v akcii');
  await pis('input[name=seo_h1]', 'Ytong nový leták v akcii');
  await pis('input[name=seo_titulok]', 'Ytong nový leták v akcii');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('rovnaký názov akcie: po prepísaní polí podľa rady sa dá zverejniť', (await s.locator('.hlaska.chyba').count()) === 0 && (await s.locator('button:has-text("Zverejniť na webe")').count()) === 1, (await s.locator('.hlaska.chyba').allInnerTexts()).join(' ').slice(0, 300));
  await tuk('button:has-text("Zahodiť zmenu")');
  await s.waitForSelector('.domov');
  t('po skúškach akcií nič nezostalo rozpracované', (await nicNecaka()));

  // ---------- 8l. nahrávanie: veľkosť súborov, odoslanie až po príprave fotky, priehľadné pozadie, fotka HEIC ----------
  {
    const MB = 1048576, posty = [];
    const pocuvaj = (r) => { if (r.method() === 'POST') posty.push(r.url()); };
    s.on('request', pocuvaj);
    const vety = async (form) => (await form.locator('small.zle').allInnerTexts()).join(' ');
    // priveľké PDF: veta hneď v prehliadači, nič sa neodošle a vyplnený formulár ostane
    await s.goto(URL + 'sprava/index.php?s=cennik');
    const fl = s.locator('form:has(input[name=a][value=letak-pridat])');
    t('pole na PDF hovorí, aký veľký súbor smie byť', (await fl.locator('label.subor small').first().innerText()).includes('Najviac 25 MB'));
    await fl.locator('input[name=text]').fill('Skúšobný priveľký leták');
    await fl.locator('input[name=letak_pdf]').setInputFiles({ name: 'velky-letak.pdf', mimeType: 'application/pdf', buffer: Buffer.concat([Buffer.from('%PDF-1.4\n'), Buffer.alloc(26 * MB, 32), Buffer.from('\n%%EOF\n')]) });
    await fl.locator('button[name=po][value=nahlad]').click();
    await cakaj(500);
    t('PDF nad 25 MB: veta o veľkosti hneď, bez odoslania, formulár ostal vyplnený', posty.length === 0 && (await vety(fl)).includes('PDF je väčšie ako 25 MB') && (await fl.locator('input[name=text]').inputValue()) === 'Skúšobný priveľký leták'
      && (await s.locator('h1').innerText()) === 'Cenník a letáky' && !(await fl.locator('button[name=po][value=nahlad]').isDisabled()), `${await vety(fl)} | odoslaní ${posty.length}`);
    await obrazovka('cennik-privelke-pdf');
    await fl.locator('input[name=letak_pdf]').setInputFiles(`${VST}/letak.pdf`);
    t('po výbere menšieho PDF veta o veľkosti zmizne', (await fl.locator('small.zle').count()) === 0);
    // požiadavka nad limit servera (testovací server prijme 34 MB; takto dopadne odoslanie bez skriptu): veta o veľkosti
    // na obrazovke, z ktorej sa odosielalo – nie „Formulár vypršal“
    { const r = await s.request.post(URL + 'sprava/index.php?s=cennik', { multipart: { a: 'letak-pridat', text: 'Skúšobný leták', letak_pdf: { name: 'obrovsky.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(35 * MB, 32) } }, timeout: 120000 });
      const x = await r.text();
      t('požiadavka nad limit servera: veta o veľkosti súborov na obrazovke Cenník, nie „Formulár vypršal“', r.status() === 200 && x.includes('<h1>Cenník a letáky</h1>') && x.includes('Odoslané súbory sú príliš veľké') && x.includes('PDF môže mať najviac 25 MB') && !x.includes('Formulár vypršal'),
        `${r.status()} ${(x.match(/<div class="hlaska[^>]*>[^<]*/) || x.match(/<p class="vela">[^<]*/) || [''])[0].slice(0, 200)}`); }
    // fotka a veľké PDF v jednom formulári: fotka sa nahrá hneď a zvlášť (vlastná požiadavka), s formulárom ide len jej
    // značka – spolu už nenarazia na 28 MB, ktoré prijme server Windows (predtým veta „Súbory sú spolu príliš veľké“)
    posty.length = 0;
    await s.goto(URL + 'sprava/index.php?s=akcia&id=nova');
    const fa = s.locator('form.akcia');
    await pis('input[name=nazov]', 'Skúšobná akcia so súbormi');
    await pis('textarea[name=karta]', 'Skúšobná akcia na overenie, že fotka ide zvlášť a veľké PDF s ňou už nenarazí na limit servera.');
    await fa.locator('input[name=pdf_novy]').setInputFiles({ name: 'letak.pdf', mimeType: 'application/pdf', buffer: Buffer.concat([Buffer.from('%PDF-1.4\n'), Buffer.alloc(24 * MB, 32), Buffer.from('\n%%EOF\n')]) });
    const fl2 = fa.locator('.nahrat[data-pole=letak_foto]');
    await vyberFotky(fl2, `${VST}/velky.jpg`);
    { const velkost = await fa.evaluate((f) => { let n = 0; for (const i of f.querySelectorAll('input[type=file]')) for (const x of i.files) n += x.size; return n; });
      t('fotka a veľké PDF v jednom formulári: fotka sa nahrala zvlášť (značka v skrytom poli), s formulárom pôjde len PDF pod 28 MB', posty.length === 1 && posty[0].includes('s=fotka-nahrat') && (await fl2.locator('input[type=hidden][name=letak_foto_t]').count()) === 1
        && /^[0-9a-f]{32}$/.test(await fl2.locator('input[name=letak_foto_t]').inputValue()) && velkost > 24 * MB && velkost < 25 * MB && (await fa.locator('input[name=letak_foto]').evaluate((i) => i.files.length)) === 0, `odoslaní ${posty.length}, vo formulári ${Math.round(velkost / MB)} MB`); }
    posty.length = 0;
    await s.locator('.dole.par button[name=po][value=nahlad]').click();
    await s.waitForLoadState('domcontentloaded');
    t('fotka a veľké PDF v jednom formulári: formulár sa odošle (žiadna veta o veľkosti súborov spolu)', posty.length === 1 && !posty[0].includes('fotka-nahrat') && !(await s.locator('main').innerText()).includes('príliš veľké'), (await s.locator('.hlaska').allInnerTexts()).join(' ').slice(0, 200));
    if (await nieciCaka()) { await s.goto(URL + 'sprava/index.php?s=nahlad'); await tuk('button:has-text("Zahodiť zmenu")'); await s.waitForSelector('.domov'); }
    // kým sa fotka pripravuje a nahráva, formulár sa nedá odoslať (odišiel by bez nej); príprava je tu spomalená o 1,5 s
    posty.length = 0;
    await s.goto(URL + 'sprava/index.php?s=galeria');
    await s.evaluate(() => { const p = window.createImageBitmap; window.createImageBitmap = (...a) => new Promise((r) => setTimeout(r, 1500)).then(() => p(...a)); });
    const fg = s.locator('form.nove-fotky').first();
    await fg.locator('input[type=file]').setInputFiles(`${VST}/velky.jpg`);
    const pocas = await fg.evaluate((f) => { const b = f.querySelector('button[type=submit]'), von = { vypnute: b.disabled, stav: f.innerText.includes('Pripravujem fotku'), dlazdic: f.querySelectorAll('.fotky-mriezka.nove li.caka').length }; f.requestSubmit(); return von; });
    await cakaj(300);
    t('počas prípravy fotky je tlačidlo vypnuté a formulár sa neodošle', pocas.vypnute && pocas.stav && pocas.dlazdic === 1 && posty.length === 0 && (await s.locator('h1').innerText()) === 'Galéria', JSON.stringify(pocas) + ` | odoslaní ${posty.length}`);
    await s.waitForSelector('text=Fotka je pripravená', { timeout: 30000 }).catch(() => {});
    const po = await fg.evaluate((f) => ({ vypnute: f.querySelector('button[type=submit]').disabled, kb: +f.querySelector('li.hotova').getAttribute('data-kb'), znacka: (f.querySelector('input[name="foto_t[]"]') || {}).value || '', nahlad: f.querySelector('li.hotova img').src.slice(0, 5) }));
    t('po príprave fotky sa tlačidlo zapne, fotka je zmenšená (menej než pôvodných ' + Math.round(fs.statSync(`${VST}/velky.jpg`).size / 1024) + ' kB) a formulár nesie jej značku', !po.vypnute && po.kb > 100 && po.kb < fs.statSync(`${VST}/velky.jpg`).size / 1024
      && /^[0-9a-f]{32}$/.test(po.znacka) && po.nahlad === 'blob:' && posty.length === 1 && posty[0].includes('s=fotka-nahrat'), JSON.stringify(po));
    // Zrušiť (×) vybranú fotku: dlaždica aj značka zmiznú, tlačidlá uloženia sa skryjú
    await tukS(fg.locator('li.hotova button.zrus'));
    t('Zrušiť vybranú fotku: značka zmizne z formulára a tlačidlá uloženia sa skryjú', (await fg.locator('input[name="foto_t[]"]').count()) === 0 && (await fg.locator('.dole button:visible').count()) === 0);
    // obrázok tovaru s priehľadným pozadím (PNG nad 400 kB): prehliadač ho mení na JPEG, pozadie musí byť biele, nie čierne
    await s.goto(URL + 'sprava/index.php?s=galeria');
    const png = await s.evaluate(() => { const c = document.createElement('canvas'); c.width = 1400; c.height = 1000; const x = c.getContext('2d'), o = x.createImageData(700, 500);
      for (let i = 0; i < o.data.length; i += 4) { o.data[i] = Math.random() * 256; o.data[i + 1] = Math.random() * 256; o.data[i + 2] = Math.random() * 256; o.data[i + 3] = 255; }
      x.putImageData(o, 350, 250); return c.toDataURL('image/png').split(',')[1]; });
    const fg2 = s.locator('form.nove-fotky').first();
    // čo naozaj odišlo na server: meno a typ súboru v požiadavke nahrávania
    await s.evaluate(() => { const p = XMLHttpRequest.prototype.send; window.__foto = null;
      XMLHttpRequest.prototype.send = function (b) { try { const f = b && b.get && b.get('foto'); if (f) window.__foto = { meno: f.name, typ: f.type, kb: Math.round(f.size / 1024) }; } catch (e) {} return p.apply(this, arguments); }; });
    await vyberFotky(fg2, { name: 'tovar-priehladny.png', mimeType: 'image/png', buffer: Buffer.from(png, 'base64') });
    const odoslane = await s.evaluate(() => window.__foto) || {};
    // náhľad dlaždice je presne to, čo sa nahralo (fotka pripravená v prehliadači)
    const roh = await fg2.evaluate(async (f) => { const i = f.querySelector('li.hotova img'); await i.decode(); const c = document.createElement('canvas'); c.width = i.naturalWidth; c.height = i.naturalHeight;
      const x = c.getContext('2d'); x.drawImage(i, 0, 0); return { nahlad: i.src.slice(0, 5), roh: [...x.getImageData(5, 5, 1, 1).data], stred: [...x.getImageData(700, 500, 1, 1).data].slice(3) }; });
    t(`priehľadný obrázok PNG (${Math.round(Buffer.from(png, 'base64').length / 1024)} kB) pripravený v prehliadači ide na server ako JPEG s bielym pozadím`, png.length * 0.75 > 400000 && roh.nahlad === 'blob:' && Math.min(...roh.roh.slice(0, 3)) >= 250
      && odoslane.meno === 'tovar-priehladny.jpg' && odoslane.typ === 'image/jpeg' && odoslane.kb > 0, JSON.stringify(roh) + ' ' + JSON.stringify(odoslane));
    // fotka z iPhonu vo formáte HEIC, ktorú prehliadač nevie otvoriť: veta, čo urobiť, hneď pri fotke a nič sa neodošle
    posty.length = 0;
    await s.goto(URL + 'sprava/index.php?s=galeria');
    const fg3 = s.locator('form.nove-fotky').first();
    await vyberFotky(fg3, { name: 'IMG_0001.HEIC', mimeType: 'image/heic', buffer: Buffer.concat([Buffer.from([0, 0, 0, 0x18]), Buffer.from('ftypheic'), Buffer.alloc(4), Buffer.from('mif1heic'), Buffer.alloc(2000)]) }, 0, 1);
    { const veta = (await fg3.locator('li.zla .priebeh').allInnerTexts()).join(' ');
      t('fotka HEIC: veta povie, čo urobiť, nič sa neodošle a formulár ostane bez fotky', veta.includes('HEIC') && veta.includes('iPhonu') && veta.includes('JPEG') && posty.length === 0
        && await fg3.evaluate((f) => f.querySelector('input[type=file]').files.length === 0 && !f.querySelector('input[name="foto_t[]"]') && !f.querySelector('button[type=submit]').disabled)
        && await fg3.evaluate((f) => { const i = f.querySelector('li.zla img'); return i.alt === '' && !i.getAttribute('src'); }), veta); }   // bez náhľadu nie je ani popis obrázka (len veta)
    await obrazovka('galeria-heic');
    s.off('request', pocuvaj);
    await s.goto(URL + 'sprava/');
    t('po skúškach nahrávania nič nezostalo rozpracované', (await nicNecaka()));
  }

  // ---------- 8m. fáza 2: časté otázky, zľavy so zákazníckou kartou, doprava pri akciách, karta akcie, Platí do ----------
  const nh = (x) => nb(x.replace(/&nbsp;/g, ' '));
  // časté otázky: odpoveď s tlačidlom [telefón], posun, nová otázka v novej téme
  await s.goto(URL + 'sprava/index.php?s=dalsie');
  t('Ďalšie stránky: riadok Časté otázky s počtom otázok', /Časté otázky\s*15 otázok/.test(nb(await s.locator('a.riadok:has(b:text-is("Časté otázky"))').innerText())));
  await dom('Časté otázky');
  await obrazovka('caste');
  t('časté otázky: zoznam po témach so slovami namiesto premenných', (await s.locator('main h2:has-text("Zľavy a platba")').count()) === 1 && !(await s.locator('main').innerText()).includes('{') && (await s.locator('main').innerText()).includes('[zľava v hotovosti]'));
  await tuk('a.riadok:has-text("Aký je váš e-mail?")');
  await s.waitForSelector('textarea#odpoved');
  await obrazovka('otazka');
  await pis('textarea#odpoved', 'Napíšte nám na info@stavebninyrichtarik.sk alebo zavolajte na');
  await s.locator('textarea#odpoved').evaluate((p) => p.setSelectionRange(p.value.length, p.value.length));
  await tuk('button[data-vloz="[telefón]"]');
  t('otázka: tlačidlo vloží slovo [telefón] na koniec odpovede', (await s.locator('textarea#odpoved').inputValue()) === 'Napíšte nám na info@stavebninyrichtarik.sk alebo zavolajte na [telefón]', await s.locator('textarea#odpoved').inputValue());
  await tuk('button:has-text("Uložiť")');
  await s.waitForSelector('h1:has-text("Časté otázky")');
  t('otázka: uložená do rozpracovanej zmeny, späť na zozname', (await s.locator('.hlaska.ok').innerText()).includes('Uložené. Na webe to bude') && (await nieciCaka()));
  await tuk(s.locator('li:has(a.riadok:has-text("Aký je váš e-mail?")) button:has-text("↑")'));
  await s.waitForSelector('h1:has-text("Časté otázky")');
  t('otázka: ↑ posunie otázku v téme', (await s.locator('main ul.zoznam').first().locator('a.riadok b').first().innerText()) === 'Aký je váš e-mail?');
  await tuk('a:has-text("+ Pridať otázku")');
  await s.waitForSelector('textarea#odpoved');
  await pis('input[name=otazka]', 'Dá sa tovar vrátiť?');
  await pis('textarea#odpoved', 'Áno, nepoškodený tovar vrátime s dokladom o kúpe. Podrobnosti na ');
  await tuk('button[data-vloz="[telefón]"]');
  await s.selectOption('select[name=tema]', 'nova');
  await pis('input[name=tema_nova]', 'Reklamácie a vrátenie');
  await tuk('button:has-text("Uložiť")');
  await s.waitForSelector('h1:has-text("Časté otázky")');
  t('nová otázka v novej téme je v zozname', (await s.locator('main h2:has-text("Reklamácie a vrátenie")').count()) === 1 && (await s.locator('a.riadok:has-text("Dá sa tovar vrátiť?")').count()) === 1);
  await s.goto(URL + 'sprava/index.php?s=nahlad');
  { const zm = nb(await s.locator('.zmeny').innerText());
    t('časté otázky: náhľad – nová otázka, nová téma, zmenená odpoveď a poradie', zm.includes('Časté otázky: nová otázka „Dá sa tovar vrátiť?“') && zm.includes('Časté otázky: nová téma „Reklamácie a vrátenie“')
      && zm.includes('Časté otázky: odpoveď na „Aký je váš e-mail?“') && zm.includes('Časté otázky: iné poradie otázok'), zm.slice(0, 400)); }
  await zverejni('caste');
  { const x = nh((await verejna('caste-otazky.html')).text);
    t('časté otázky na webe: nová téma a otázka, telefón s odkazom, údaje pre Google', x.includes('<span>Reklamácie a vrátenie</span>') && x.includes('<h3>Dá sa tovar vrátiť?</h3>') && /zavolajte na <a href="tel:\+421\d+">[\d ]+<\/a><\/p>/.test(x)
      && x.includes('"name": "Dá sa tovar vrátiť?"') && x.indexOf('id="kontakt-email"') < x.indexOf('id="kontakt-telefon"'), (x.match(/id="kontakt-email"[^]*?<\/p>/) || [''])[0]); }
  await bezKoduSpravy(['caste-otazky.html']);

  // zľavy so zákazníckou kartou: 5 % → 6 % v hotovosti, staré percento v popisoch pre Google jedným ťuknutím
  await s.goto(URL + 'sprava/');
  await dom('Cenník a letáky');
  await s.locator('#zlavy').scrollIntoViewIfNeeded();
  await obrazovka('cennik-zlavy');
  await pis('input[name=hotovost]', '6', TELEFON);
  await tuk('form:has(input[name=a][value=zlavy]) button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  { const zm = nb(await s.locator('.zmeny').innerText()), hv = nb((await s.locator('.hlaska.var').allInnerTexts()).join(' '));
    // obrázky, ktoré sa skryjú, sú rad malých obrázkov pod zoznamom (oprava 4, etapa 7a), nie veta v zozname
    t('zľavy: náhľad – 5 % → 6 %, obrázok zliav sa skryje, staré percento v popise pre Google', zm.includes('Zľava so zákazníckou kartou v hotovosti: 5 % → 6 %') && !zm.includes('Z webu sa skryjú obrázky')
      && nb(await s.locator('.obrazky-zmiznu').innerText()).includes('Ikona zliav (Služby)')
      && hv.includes('Zľavy so zákazníckou kartou (5 % → 6 %)') && hv.includes('popis pre Google pri akcii „Betónové tvárnice“'), zm.slice(0, 300) + ' | ' + hv.slice(0, 300)); }
  await tuk('button:has-text("Nahradiť staré percento aj tam")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('zľavy: staré percento nahradené jedným ťuknutím', nb((await s.locator('.hlaska.var').allInnerTexts()).join(' ')).includes('Staré percento zľavy je nahradené') && (await s.locator('button:has-text("Nahradiť staré percento aj tam")').count()) === 0);
  await zverejni('zlavy');
  { const uv = nh((await verejna('index.html')).text), on = nh((await verejna('o-nas.html')).text), fq = nh((await verejna('caste-otazky.html')).text), ak = nh((await verejna('akcie/okna-schody-fakro.html')).text), bt = nh((await verejna('akcie/betonove-tvarnice.html')).text);
    t('zľavy na webe: úvod a O nás 6 %, veta pri akcii, časté otázky, popis pre Google', uv.includes('<li><b><i>6</i> %</b><span>pri platbe v hotovosti</span>') && on.includes('<li><b><i>6</i> %</b>')
      && ak.includes('6 % pri platbe v hotovosti') && fq.includes('zľavu z cien: 6 % pri platbe v hotovosti') && bt.includes('zľava z cien 6 % v hotovosti') && !uv.includes('<i>5</i> %'), (uv.match(/<ul class="f-zlavy">.{0,80}/) || [''])[0]); }
  // akcia s vlastnou zľavou (Fakro, Zľava 20 %): veta o zľavách so zákazníckou kartou sa vypne
  await s.goto(URL + 'sprava/index.php?s=akcia&id=okna-schody-fakro');
  await otvor('dalsie');
  await s.locator('input[name=zlava_veta]').uncheck();
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('akcia: náhľad – bez vety o zľavách', nb(await s.locator('.zmeny').innerText()).includes('Akcia „Okná a schody Fakro“: bez vety o zľavách so zákazníckou kartou'));
  await zverejni('fakro-bez-vety');
  t('akcia Fakro na webe: štítok Zľava 20 % bez vety o 6 % zľave', /<div class="akcia-tag"><span class="tag">Zľava 20 %<\/span><\/div>/.test(nh((await verejna('akcie/okna-schody-fakro.html')).text)));

  // akcia: zmenená vykládka (40 € → 45 €) v texte a poznámke, ďalšia tabuľka s cenou „od“, text odkazu na PDF, Platí do;
  // stará suma v Doprave pri akciách a v Častých otázkach sa nahradí jedným ťuknutím
  await s.goto(URL + 'sprava/index.php?s=akcia&id=krytina-blachotrapez');
  t('akcia s cenami: Ceny sú prvá časť a otvorené, ostatné časti zložené; tretia cena je vidieť bez posunu', (await s.locator('form.akcia > details').first().getAttribute('id')) === 'ceny' && await s.locator('details#ceny').evaluate((d) => d.open)
    && (await s.locator('form.akcia > details[open]').count()) === 1 && (await s.locator('details#ceny > summary').innerText()).includes('Ceny (13)')
    && await s.locator('input[name="ceny[0][r][2][cena]"]').evaluate((e) => { const r = e.getBoundingClientRect(); return r.top > 0 && r.bottom < window.innerHeight; }));
  await otvor('texty');
  await s.locator('textarea[name=karta]').fill((await s.locator('textarea[name=karta]').inputValue()).replace('Vykládka 40 €', 'Vykládka 45 €'));
  await tuk('details#ceny fieldset[data-tabulka="0"] details.vnutri > summary');   // Nadpis a poznámka tabuľky
  await s.locator('input[name="ceny[0][poznamka]"]').fill((await s.locator('input[name="ceny[0][poznamka]"]').inputValue()).replace('Vykládka tovaru 40 €', 'Vykládka tovaru 45 €'));
  await tuk('details.nova-tabulka > summary');
  await pis('input[name="ceny[1][nadpis]"]', 'Strešné doplnky');
  await pis('input[name="ceny[1][r][0][polozka]"]', 'Hrebenáč');
  await pis('input[name="ceny[1][r][0][cena]"]', 'od 8,50 €/ks');
  await otvor('letak');
  await pis('input[name="pdf_text[0]"]', 'Leták krytiny Blachotrapez (PDF)');
  await otvor('dalsie');
  await s.locator('input[name=plati_do]').fill('2031-06-30');
  await obrazovka('akcia-tabulky');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  { const hv = nb((await s.locator('.hlaska.var').allInnerTexts()).join(' '));
    t('súlad: stará suma 40 € je ešte v Doprave pri akciách a v Častých otázkach', hv.includes('Stará suma 40 € je ešte v: doprava pri akciách (Krytina Blachotrapez), časté otázky („Máte auto s hydraulickou rukou?“). Nová je 45 €.'), hv.slice(0, 400)); }
  await tuk('button:has-text("Nahradiť starú sumu aj tam")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('súlad: stará suma nahradená jedným ťuknutím', nb((await s.locator('.hlaska.var').allInnerTexts()).join(' ')).includes('Stará suma je nahradená novou aj v doprave pri akciách a v častých otázkach'));
  await zverejni('akcia-blachotrapez');
  { const a = nh((await verejna('akcie/krytina-blachotrapez.html')).text), d = nh((await verejna('doprava.html')).text), q = nh((await verejna('caste-otazky.html')).text), ix = nh((await verejna('akcie/index.html')).text);
    t('akcia na webe: druhá tabuľka s cenou „od“, text odkazu na PDF, Platí do na stránke aj na karte', a.includes('<caption>Strešné doplnky</caption>') && a.includes('<td>od 8,50 €/ks</td>') && a.includes('<span>Leták krytiny Blachotrapez (PDF)</span>')
      && a.includes('<span>Akcia platí do 30. 6. 2031.</span>') && ix.includes('<p>Akcia platí do 30. 6. 2031</p>'));
    t('súlad na webe: vykládka 45 € v Doprave pri akciách aj v Častých otázkach', d.includes('vykládka tovaru 45 € s DPH') && !d.includes('vykládka tovaru 40 €') && q.includes('Blachotrapez 45 € s DPH')); }

  // doprava pri akciách: nový riadok s odkazom na akciu; skrytá akcia z Dopravy zmizne
  await s.goto(URL + 'sprava/');
  await dom('Texty stránok');
  await tuk('a:has-text("Upraviť dopravu pri akciách")');
  await s.waitForSelector('h1:has-text("Doprava pri akciách")');
  await obrazovka('doprava');
  await pis('input[name="c[n0][nazov]"]', 'Betónové tvárnice');
  await s.selectOption('select[name="c[n0][odkaz]"]', 'akcia:betonove-tvarnice');
  await pis('textarea[name="c[n0][text]"]', 'pri odbere nad dve palety doprava zdarma.');
  await tuk('[data-riadok]:has(input[name="poradie_c[]"][value="n0"]) button[data-hore]');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('doprava: náhľad – nový riadok', nb(await s.locator('.zmeny').innerText()).includes('Doprava pri akciách: nový riadok „Betónové tvárnice“'));
  await zverejni('doprava');
  { const d = nh((await verejna('doprava.html')).text);
    t('doprava na webe: nový riadok s odkazom pred posledným riadkom', d.includes('<li><strong><a href="akcie/betonove-tvarnice.html">Betónové tvárnice</a>:</strong> pri odbere nad dve palety doprava zdarma.</li><li><strong><a href="novinky/vyrobky-z-plastu.html">')); }
  await s.goto(URL + 'sprava/index.php?s=akcia&id=porfix');
  // Porfix má ceny len na letáku: karta to povie, Pridať tabuľku cien otvorí Ceny s prázdnymi riadkami (tabuľku cien
  // takejto akcie uloží a zverejní časť 8p na akcii Pezinská tehla; Porfix sa tu skrýva a ďalej slúži skúškam letáku)
  t('Porfix: ceny len na letáku – karta s Pridať tabuľku cien a Vymeniť leták', (await s.locator('.hlaska.len-letak a.tl').allInnerTexts()).join('|') === 'Pridať tabuľku cien|Vymeniť leták');
  await tuk('a:has-text("Pridať tabuľku cien")');
  await s.waitForSelector('details#ceny[open]');
  t('Porfix → Pridať tabuľku cien: časť Ceny je otvorená s tromi prázdnymi riadkami, karta zmizla', (await s.locator('#ceny-0 .cena-riadok').count()) === 3 && await s.locator('input[name="ceny[0][r][0][polozka]"]').isVisible()
    && (await s.locator('.hlaska.len-letak').count()) === 0);
  await obrazovka('porfix-tabulka-cien');
  await s.goto(URL + 'sprava/index.php?s=akcia&id=porfix');
  await tuk('button:has-text("Skryť akciu z webu")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('skryty-porfix');
  t('skrytá akcia zmizla z Dopravy pri akciách, ostatné riadky ostali', !(await verejna('doprava.html')).text.includes('akcie/porfix.html') && (await verejna('doprava.html')).text.includes('akcie/ytong.html">Ytong</a>'));
  await s.goto(URL + 'sprava/index.php?s=doprava');
  t('doprava: pri riadku skrytej akcie je poznámka', (await s.locator('[data-riadok]:has(input[value="Porfix"]) .pomocka').innerText()).includes('neukazuje'));

  // karta bez vlastnej stránky: text odkazu, skrytie; nová „Len karta“ s odkazom do katalógu a dátumom
  await s.goto(URL + 'sprava/index.php?s=akcia&id=dlazby');
  await obrazovka('akcia-karta');
  await pis('input[name=odkaz_text]', 'Dlažby v katalógu');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('karta-odkaz');
  t('karta bez stránky: nový text odkazu na stránke Akcie', (await verejna('akcie/index.html')).text.includes('<span class="more">Dlažby v katalógu</span>'));
  await s.goto(URL + 'sprava/index.php?s=akcia&id=dlazby');
  await tuk('button:has-text("Skryť kartu z webu")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  await zverejni('karta-skryta');
  t('skrytá karta bez stránky zmizla zo stránky Akcie', !(await verejna('akcie/index.html')).text.includes('City Stone Design'));
  await s.goto(URL + 'sprava/index.php?s=akcia&id=nova');
  await tuk('a:has-text("Len karta")');
  await s.waitForSelector('select[name=odkaz_ciel]');
  await obrazovka('akcia-len-karta');
  await pis('input[name=nazov]', 'Strešné okná Velux');
  await pis('textarea[name=karta]', 'Strešné okná Velux so zľavou do konca sezóny, viac v katalógu.');
  await s.selectOption('select[name=odkaz_ciel]', 'katalog/stresne-okna.html');
  await pis('input[name=odkaz_text]', 'Okná v katalógu');
  await s.locator('input[name=plati_do]').fill('2031-01-31');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('Len karta: náhľad bez novej stránky', nb(await s.locator('.zmeny').innerText()).includes('Nová akcia „Strešné okná Velux“') && !(await s.locator('main').innerText()).includes('nová stránka'));
  await zverejni('len-karta');
  { const ix = nh((await verejna('akcie/index.html')).text);
    t('Len karta na webe: karta s odkazom do katalógu a dátumom, bez vlastnej stránky', /<a class="deal" href="\.\.\/katalog\/stresne-okna\.html">[^]*?<h2 class="h3">Strešné okná Velux<\/h2>[^]*?<p>Akcia platí do 31\. 1\. 2031<\/p><span class="more">Okná v katalógu<\/span>/.test(ix)
      && (await verejna('akcie/stresne-okna-velux.html')).kod === 404); }
  await bezKoduSpravy(['akcie/index.html', 'doprava.html', 'index.html', 'o-nas.html']);

  // ---------- 8n. fáza 2e až 2g: vety v katalógu a pri novinkách, staršie letáky a reklama, leták Schiedel, Kontakt a firma, texty pre Google ----------
  await s.goto(URL + 'sprava/');
  { const rychlo = (await s.locator('.rychlo a').allInnerTexts()).join('|');
    await s.goto(URL + 'sprava/index.php?s=viac'); const viac = (await s.locator('main a.riadok b').allInnerTexts()).join('|');
    await s.goto(URL + 'sprava/index.php?s=dalsie'); const dalsie = (await s.locator('main a.riadok b').allInnerTexts()).join('|');
    // leták Schiedel je po vlne 6 v obsahu stránky katalógu (Katalóg → Komínové systémy), v Ďalších stránkach už nie je
    t('Domov: Telefón a adresa v Rýchlo; Viac: Ako stránky ukáže Google; Ďalšie stránky: staršie letáky a reklama (leták Schiedel je v Katalógu)', rychlo.includes('Telefón a adresa') && viac.includes('Ako stránky ukáže Google')
      && dalsie.includes('Akciový leták – Staršie letáky') && dalsie.includes('Akciový leták – Reklama') && !dalsie.includes('Komínové systémy'), `${rychlo} / ${viac} / ${dalsie}`); }
  // veta pod nadpisom v katalógu (po vlne 6 vo vrchu stránky katalógu): pri Strešných oknách zmizne stará veta o akcii Fakro so zľavou 20 %
  t('katalóg na webe pred zmenou: veta o akcii Fakro 20 % je vo vrchu stránky', /<!--s:hlava-stranky-->[^]*?<p class=lede>[^<]*Fakro so zľavou 20[^]*?<!--\/s:hlava-stranky-->/.test(nh((await verejna('katalog/stresne-okna.html')).text)));
  await s.goto(URL + 'sprava/');
  await tuk('.stranky-webu a:has-text("Katalóg")');
  await s.waitForSelector('h1:text-is("Katalóg")');
  await obrazovka('katalog-strom');
  await tuk('ul.strom a.riadok:has(b:text-is("Strešné okná"))');
  await s.waitForSelector('h1:text-is("Strešné okná")');
  await s.locator('summary:has-text("Vrch stránky")').click();
  await obrazovka('katalog-stranka');
  await pis('textarea[name=lede]', 'Strešné okná Velux, Fakro a RoofLITE. Poradíme vám s výberom.', TELEFON);
  await tuk('details[open] button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('veta v katalógu: náhľad pomenuje stránku a mení jednu stránku', nb(await s.locator('.zmeny').innerText()).includes('Katalóg – Strešné okná: veta pod nadpisom „Strešné okná Velux, Fakro a RoofLITE') && nb(await s.locator('main').innerText()).includes('Zmení sa 1 stránka'), nb(await s.locator('main').innerText()).slice(0, 300));
  await zverejni('katalog-veta');
  { const x = nh((await verejna('katalog/stresne-okna.html')).text);
    t('katalóg na webe: nová veta, bez Fakro 20 %, rámček V akcii ostal', x.includes('<p class=lede>Strešné okná Velux, Fakro a RoofLITE. Poradíme vám s výberom.</p>') && !x.includes('so zľavou 20') && x.includes('<!--s:v-akcii-->')); }
  // veta pod nadpisom Novinky na úvode: automaticky z názvov noviniek na úvode
  await s.goto(URL + 'sprava/index.php?s=texty');
  await s.locator('input[name=uvod_novinky_lede_auto]').check();
  await obrazovka('texty-novinky');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('veta o novinkách: náhľad – zložená z názvov noviniek', nb(await s.locator('.zmeny').innerText()).includes('Úvod – veta pod nadpisom Novinky: zložená z názvov noviniek'));
  await zverejni('novinky-veta');
  { const x = nh((await verejna('index.html')).text), m = x.match(/<!--s:uvod-novinky-lede--><p class="lede">([^<]*)<\/p>/);
    t('úvod na webe: veta pod Novinkami z názvov noviniek (nie ručná veta)', !!m && m[1].endsWith('.') && m[1].includes(' a ') && m[1].includes('Betónové výrobky') && !m[1].includes('plnivo Ekostyrén'), m ? m[1] : ''); }
  // staršie letáky: letáky zo stránky Akcie na Akciovom letáku vypnúť; reklama: nový text a posun vyššie
  t('Akciový leták pred zmenou: staršie letáky aj zo stránky Akcie', (await verejna('letak.html')).text.replace(/\r/g, '').includes('<!--s:letak-stare--><h2 class="sh rv"><span class="dr"><span>Staršie letáky</span></span></h2>\n<div class="pdfs rv"><a class="pdf" href="pdf/'));
  await s.goto(URL + 'sprava/');
  await dom('Ďalšie časti stránok');
  await s.waitForSelector('h1:has-text("Ďalšie stránky")');
  await obrazovka('casti');
  await tuk('a.riadok:has-text("Akciový leták – Staršie letáky")');
  await s.waitForSelector('h1:has-text("Akciový leták – Staršie letáky")');
  await obrazovka('cast-letaky');
  await tuk('button:has-text("Neukazovať ich na tejto stránke")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('staršie letáky: náhľad – letáky zo stránky Akcie sa tu neukážu', nb(await s.locator('.zmeny').innerText()).includes('Akciový leták – Staršie letáky: letáky zo stránky Akcie sa tu neukážu'));
  await zverejni('letaky-akcie');
  { const l = (await verejna('letak.html')).text, a = (await verejna('akcie/index.html')).text;
    t('Akciový leták na webe: bez letákov zo stránky Akcie, pôvodné staršie letáky ostali; na stránke Akcie ostali', !/<!--s:letak-stare-->[^]*?pdf\/63[13]\.pdf[^]*?<!--\/s:letak-stare-->/.test(l) && l.includes('pdf/386.pdf') && a.includes('pdf/631.pdf')); }
  await s.goto(URL + 'sprava/index.php?s=casti');
  await tuk('a.riadok:has-text("Akciový leták – Reklama")');
  await s.waitForSelector('h1:has-text("Akciový leták – Reklama")');
  await tuk('.pridat button:has-text("Text")');
  await s.waitForSelector('textarea[name=text]');
  await obrazovka('cast-blok-text');
  await pis('textarea[name=text]', 'Reklamu pripravujeme aj do **Nitrianskych novín**.', TELEFON);
  await tuk('button:has-text("Uložiť")');
  await s.waitForSelector('h1:has-text("Akciový leták – Reklama")');
  t('reklama: text uložený do rozpracovanej zmeny, späť na časti stránky', (await s.locator('.hlaska.ok').innerText()).includes('Uložené. Na webe to bude') && (await s.locator('ul.zoznam.bloky li').count()) === 3);
  await tuk(s.locator('li:has(a.riadok b:text-is("Text")) button:has-text("↑")'));
  await s.waitForSelector('h1:has-text("Akciový leták – Reklama")');
  t('reklama: ↑ posunie text nad fotky', (await s.locator('ul.zoznam.bloky li a.riadok b').nth(1).innerText()) === 'Text');
  await obrazovka('cast-reklama');
  await tukNahlad();
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  { const z = nb(await s.locator('.zmeny').innerText()); t('reklama: náhľad – nová časť Text (veľké písmeno textu ostane)', z.includes('Akciový leták – Reklama: nová časť Text „Reklamu pripravujeme aj do Nitrianskych novín.“'), z); }
  await zverejni('reklama');
  t('Akciový leták na webe: text v Reklame pred fotkami, tučné písmo', (await verejna('letak.html')).text.replace(/\r/g, '').includes('<span>Reklama</span></span></h2>\n<div class="txt rv"><p>Reklamu pripravujeme aj do <strong>Nitrianskych novín</strong>.</p></div>\n<div class="figs rv n2">'));
  // leták Schiedel (po vlne 6 fotka karty značky Schiedel na stránke Komínové systémy): odstrániť obrázok
  await s.goto(URL + 'sprava/index.php?s=katalog');
  await tuk('ul.strom a.riadok:has(b:text-is("Komínové systémy"))');
  await s.waitForSelector('h1:text-is("Komínové systémy")');
  await tuk('a.riadok:has(b:has-text("Značky ·"))');
  await tuk('ul.zoznam a.riadok:has-text("Schiedel")');
  await s.waitForSelector('input[name=foto_zmazat]');
  await obrazovka('schiedel');
  await s.locator('input[name=foto_zmazat]').check();
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('leták Schiedel: náhľad – zmenená karta značky Schiedel', nb(await s.locator('.zmeny').innerText()).includes('Katalóg – Komínové systémy: zmenená karta značky „Schiedel“'), nb(await s.locator('.zmeny').innerText()));
  await zverejni('schiedel');
  { const x = (await verejna('katalog/kominove-systemy.html')).text;
    t('Komínové systémy na webe: karta Schiedel len s logom, bez letáku', !x.includes('img/p/571.webp') && x.includes('<div class="zm logo"><img class="lg" src="../img/p/53.webp"')); }
  // Kontakt a firma: nová ulica a spôsob platby; adresa sa zmení všade, potom Vrátiť v Histórii
  await s.goto(URL + 'sprava/');
  await dom('Kontakt a firma');
  await s.waitForSelector('h1:has-text("Kontakt a firma")');
  await obrazovka('kontakt-firma');
  await pis('input[name=ulica]', 'Novozámocká 70', TELEFON);
  await pis('input[name="p[n0][nazov]"]', 'Platba mobilom');
  await pis('input[name="p[n0][pozn]"]', 'Apple Pay a Google Pay');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  { const zm = nb(await s.locator('.zmeny').innerText());
    t('Kontakt a firma: náhľad – nová ulica, spôsoby platby, obrázky s adresou sa skryjú', zm.includes('Ulica a číslo: Novozámocká 62/68 → Novozámocká 70 (na všetkých stránkach)') && zm.includes('Spôsoby platby na Kontakte: Platba kartou (terminál VÚB banky), Nákup na splátky (Quatro), Platba mobilom (Apple Pay a Google Pay)')
      && (await s.locator('.obrazky-zmiznu .obrazky-rad li').count()) >= 1 && nb(await s.locator('.obrazky-zmiznu details').textContent()).includes('Z webu sa skryjú obrázky so starým údajom'), zm.slice(0, 400)); }
  await zverejni('kontakt-firma');
  { let stare = 0;
    for (const c of ['index.html', 'kontakt.html', 'o-nas.html', 'katalog/dlazby.html', '404.html']) { const x = nh((await verejna(c)).text); if (x.includes('Novozámocká 62/68')) stare++; t(`Kontakt a firma: nová ulica na ${c}`, x.includes('Novozámocká 70')); }
    const k = nh((await verejna('kontakt.html')).text);
    t('Kontakt a firma: stará ulica nikde, nový spôsob platby a údaje pre Google, 3D vizitka v päte skrytá', stare === 0 && k.includes('<br>Platba mobilom (Apple Pay a Google Pay)<!--/s:kontakt-platby-->') && k.includes('"streetAddress": "Novozámocká 70"')
      && (await vizitkyVPate()) === 0); }
  await s.goto(URL + 'sprava/');
  await dom('História');
  t('História: zmena ulice', nb(await s.locator('.zmeny-h').first().textContent()).includes('Novozámocká 70'));
  await tuk('button:has-text("Vrátiť")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  await zverejni('kontakt-firma-vratenie');
  t('Kontakt a firma: po vrátení pôvodná ulica a spôsoby platby, 3D vizitka v päte späť', nh((await verejna('kontakt.html')).text).includes('Novozámocká 62/68') && !(await verejna('kontakt.html')).text.includes('Platba mobilom')
    && (await vizitkyVPate()) === PATA_VIZ.length);
  // texty pre Google: názov a popis stránky katalógu s počítadlom
  await s.goto(URL + 'sprava/');
  await dom('Texty pre Google');
  await s.waitForSelector('h1:has-text("Ako stránky ukáže Google")');
  await obrazovka('google');
  t('ako stránky ukáže Google: hlavné stránky a katalóg', (await s.locator('main h2:has-text("Hlavné stránky")').count()) === 1 && (await s.locator('main h2:has-text("Katalóg")').count()) === 1 && (await s.locator('main a.riadok').count()) >= 50);
  await tuk('a.riadok:has(b:text-is("Strešné okná"))');
  await s.waitForSelector('input[name=titulok]');
  await obrazovka('google-stranka');
  await pis('input[name=titulok]', 'Strešné okná Velux a Fakro', TELEFON);
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('texty pre Google: náhľad – jedna stránka', nb(await s.locator('.zmeny').innerText()).includes('Ako ukáže Google: Strešné okná') && nb(await s.locator('main').innerText()).includes('Zmení sa 1 stránka'));
  await zverejni('google');
  t('texty pre Google na webe: nový titulok s príponou', (await verejna('katalog/stresne-okna.html')).text.includes('<!--s:meta--><title>Strešné okná Velux a Fakro | Stavebniny Richtárik Nitra</title>'));
  await s.goto(URL + 'sprava/index.php?s=google&p=katalog/stresne-okna.html');
  await pis('input[name=titulok]', 'Strešné okná Velux, Fakro a RoofLITE v Nitre a okolí');
  await tuk(NAHLAD);
  await s.waitForSelector('.hlaska.chyba');
  t('texty pre Google: dlhý názov odmietnutý s vetou pre majiteľa', (await s.locator('.hlaska.chyba').innerText()).includes('Názov pre Google je dlhý (najviac 31 znakov).'));
  await bezKoduSpravy(['katalog/stresne-okna.html', 'letak.html', 'katalog/kominove-systemy.html', 'kontakt.html', 'index.html']);

  // ---------- 8o. oprava 4, etapa 1: fotky z vlastného zariadenia ----------
  {
    const HEIC = { name: 'IMG_0002.HEIC', mimeType: 'image/heic', buffer: Buffer.concat([Buffer.from([0, 0, 0, 0x18]), Buffer.from('ftypheic'), Buffer.alloc(4), Buffer.from('mif1heic'), Buffer.alloc(2000)]) };
    const galeriaWeb = async () => (await verejna('galeria/index.html')).text;
    const pocetFotiek = (x) => +((x.match(/<small>(\d+) fotograf/) || [0, 0])[1]);
    const novychNaWebe = (x) => (x.match(/<img src="\.\.\/img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+-720\.webp" srcset="\.\.\/img\/s\/[^"]+-480\.webp 480w, \.\.\/img\/s\/[^"]+-720\.webp 720w, \.\.\/img\/s\/[^"]+-1290\.webp 1290w"/g) || []).length;
    const predajna = () => s.locator('form.nove-fotky').first();
    const mriezka = () => predajna().locator('.fotky-mriezka:not(.nove)');
    const g0 = await galeriaWeb(), n0 = pocetFotiek(g0), s0 = novychNaWebe(g0);
    // päť fotiek naraz, jedna z iPhonu vo formáte HEIC: štyri sa nahrajú (každá vlastnou požiadavkou), piata povie prečo nie
    await s.goto(URL + 'sprava/index.php?s=galeria');
    await s.evaluate(() => { window.__stav = []; new MutationObserver(() => { const x = document.querySelector('form.nove-fotky .fronta-stav'); if (x && window.__stav[window.__stav.length - 1] !== x.textContent) window.__stav.push(x.textContent); })
      .observe(document.querySelector('form.nove-fotky'), { subtree: true, childList: true, characterData: true }); });
    const nahrate = [];
    const pocuvaj5 = (r) => { if (r.method() === 'POST' && r.url().includes('s=fotka-nahrat')) nahrate.push(r.url()); };
    s.on('request', pocuvaj5);
    const jpg = (m) => ({ name: m, mimeType: 'image/jpeg', buffer: fs.readFileSync(`${VST}/${m}`) });
    const hotovych = await vyberFotky(predajna(), [jpg('foto-1.jpg'), jpg('foto-2.jpg'), HEIC, jpg('foto-3.jpg'), jpg('velky.jpg')], 4, 1);
    s.off('request', pocuvaj5);
    { const stavy = await s.evaluate(() => window.__stav), zla = (await predajna().locator('li.zla .priebeh').allInnerTexts()).join(' ');
      t('5 fotiek naraz: priebeh „N z 5“ je vidieť, 4 sú pripravené (4 požiadavky, každá fotka zvlášť), fotka HEIC povie, čo urobiť', hotovych === 4 && nahrate.length === 4 && stavy.some((x) => /Nahrávam fotky: [2-5] z 5/.test(x))
        && (stavy[stavy.length - 1] || '').includes('Pripravené fotky: 4 z 5') && zla.includes('HEIC') && zla.includes('iPhonu') && (await predajna().locator('input[name="foto_t[]"]').count()) === 4, JSON.stringify(stavy).slice(0, 300) + ' | ' + zla.slice(0, 80)); }
    await obrazovka('galeria-5-fotiek');
    await tukS(predajna().locator('button[name=po][value=nahlad]'));
    await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
    t('5 fotiek naraz: náhľad vymenuje 4 nové fotky', (nb(await s.locator('.zmeny').innerText()).match(/Galéria Naša predajňa a sklad: nová fotka/g) || []).length === 4 && (await s.locator('p.vela').first().innerText()).includes('Nové fotky v galérii'), nb(await s.locator('.zmeny').innerText()).slice(0, 300));
    await zverejni('galeria-5-fotiek');
    { const g = await galeriaWeb();
      t('5 fotiek naraz: na webe pribudli 4 fotky so srcset (480, 720, 1290) a počet v albume sedí', pocetFotiek(g) === n0 + 4 && novychNaWebe(g) === s0 + 4, `${n0} → ${pocetFotiek(g)}, so srcset ${s0} → ${novychNaWebe(g)}`); }
    // vymeniť tretiu fotku na tom istom mieste: po výbere sa hneď vymení, ostane tretia a s tým istým popisom
    await s.goto(URL + 'sprava/index.php?s=galeria');
    const tretia = { alt: await mriezka().locator('img').nth(2).getAttribute('alt'), src: await mriezka().locator('img').nth(2).getAttribute('src') };
    const druha = await mriezka().locator('img').nth(1).getAttribute('alt');
    await tukS(mriezka().locator('a.nahlad-fotky').nth(2));
    await s.waitForSelector('h1:has-text("Fotka")');
    // majiteľ si fotku len pozrel: Uložiť a zmeniť ešte niečo ho vráti späť a prázdna rozpracovaná zmena nevznikne
    await tuk('.dole.par button[name=po][value=spat]');
    await s.waitForSelector('h1:text-is("Galéria")');
    t('hárok fotky bez zmeny: späť na Fotky v galérii, nič sa nerozpracovalo', (await nicNecaka()) && (await s.locator('.hlaska').count()) === 0, String(await s.locator('body').getAttribute('data-caka')));
    await tukS(mriezka().locator('a.nahlad-fotky').nth(2));
    await s.waitForSelector('h1:has-text("Fotka")');
    const velkaPred = await s.locator('.foto-velka img').getAttribute('src');
    await s.locator('form.vymenit input[type=file]').setInputFiles(`${VST}/foto-4.jpg`); tuknutia++;
    await s.waitForSelector('.hlaska.ok', { timeout: 60000 });
    t('vymeniť fotku: po výbere sa vymení sama, hárok ostane na tretej fotke s tým istým popisom', (await s.locator('.hlaska.ok').innerText()).includes('Fotka je vymenená') && nb(await s.locator('p.vela').first().innerText()).includes('Fotka 3 z ')
      && (await s.locator('input[name=popis]').inputValue()) === tretia.alt && (await s.locator('.foto-velka img').getAttribute('src')) !== velkaPred, await s.locator('.hlaska').allInnerTexts().then((x) => x.join(' ')));
    // čo musí byť na fotke vždy vidieť: ťuknutie na fotku označí miesto, galéria podľa neho fotku oreže
    { const bx = await s.locator('.foto-velka img').boundingBox();
      await s.mouse.click(bx.x + bx.width * 0.2, bx.y + bx.height * 0.7); tuknutia++;
      t('čo musí byť na fotke vidieť: ťuknutie na fotku posunie bod a nastaví výber (dole, vľavo)', await s.evaluate(() => { const f = document.getElementById('f-popis'), b = document.querySelector('.foto-velka .bod');
        return !b.hidden && Math.abs(parseFloat(b.style.left) - 20) <= 2 && Math.abs(parseFloat(b.style.top) - 70) <= 2 && f.elements.x.value === '0' && f.elements.y.value === '100' && Math.abs(+f.elements.bx.value - 20) <= 2; }));
      await obrazovka('harok-miesto');
      // miesto patrí k formuláru hárka: uloží ho aj tlačidlo uloženia dole (netreba ťuknúť Uložiť miesto)
      await tuk('.dole.par button[name=po][value=spat]');
      await s.waitForSelector('h1:text-is("Galéria")');
      t('čo musí byť na fotke vidieť: uloží sa tlačidlom uloženia a náhľad v mriežke sa oreže okolo toho miesta', await mriezka().locator('img').nth(2).evaluate((i) => /^(1[89]|2[0-2])% (6[89]|7[0-2])%$/.test(i.getAttribute('data-pos') || '') && /^(1[89]|2[0-2])% (6[89]|7[0-2])%$/.test(i.style.objectPosition))
        && (await s.locator('.hlaska.ok').count()) === 1, await mriezka().locator('img').nth(2).getAttribute('data-pos')); }
    // odstrániť druhú fotku (naozaj zmizne z údajov; súbor ostane, kým ho drží záloha v Histórii)
    await s.goto(URL + 'sprava/index.php?s=galeria');
    const pred = await mriezka().locator('li').count();
    await tukS(mriezka().locator('a.nahlad-fotky').nth(1));
    await s.waitForSelector('h1:has-text("Fotka")');
    await tukS('button:has-text("Odstrániť fotku")');
    await s.waitForSelector('.hlaska.ok');
    t('odstrániť fotku: späť na Fotky v galérii, v albume je o fotku menej a tretia je teraz druhá (vymenená, s pôvodným popisom)', (await s.locator('h1').innerText()) === 'Galéria' && (await s.locator('.hlaska.ok').innerText()).includes('Fotka je odstránená')
      && (await mriezka().locator('li').count()) === pred - 1 && (await mriezka().locator('img').nth(1).getAttribute('alt')) === tretia.alt && (await mriezka().locator('img').nth(1).getAttribute('src')) !== tretia.src);
    await tukNahlad();
    await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
    { const z = nb(await s.locator('.zmeny').innerText());
      t('náhľad: nahradená a odstránená fotka sú v zozname Čo sa zmení', z.includes('Galéria Naša predajňa a sklad: nahradená fotka „' + tretia.alt.slice(0, 20)) && z.includes('Galéria Naša predajňa a sklad: odstránená fotka „' + druha.slice(0, 20)), z.slice(0, 400)); }
    await zverejni('galeria-vymena-odstranenie');
    { const g = await galeriaWeb(), i = g.indexOf(`alt="${tretia.alt}"`), kus = g.slice(Math.max(0, i - 700), i + 200);
      t('web: vymenená fotka je na svojom mieste s novým súborom a výrezom okolo označeného miesta, odstránená zmizla', pocetFotiek(g) === n0 + 3 && i > 0 && /src="\.\.\/img\/s\/[^"]+-720\.webp"/.test(kus) && /style="object-position:(1[89]|2[0-2])% (6[89]|7[0-2])%"/.test(kus)
        && !g.includes(`alt="${druha}"`), kus.slice(-420)); }
    // fotky v časti stránky novinky: nová časť Fotky s dvoma fotkami naraz, popis na hárku fotky
    await s.goto(URL + 'sprava/index.php?s=novinka&id=skusobna-novinka-dlazba');
    await tukS('.pridat button:has-text("Fotky")');
    await s.waitForSelector('h1:has-text("Nové fotky")');
    await vyberFotky(s.locator('form.blok'), [`${VST}/foto-1.jpg`, `${VST}/foto-2.jpg`]);
    await obrazovka('blok-fotky-nove');
    await tukS(SPAT);
    await s.waitForSelector('h2:has-text("Obsah stránky")');
    t('fotky v novinke: nová časť Fotky s 2 fotkami je v Obsahu stránky', nb(await s.locator('ul.zoznam.bloky').last().innerText()).includes('2 fotky'), nb(await s.locator('ul.zoznam.bloky').last().innerText()).slice(0, 200));
    await tukS(s.locator('ul.zoznam.bloky a.riadok:has-text("Fotky")').last());
    await s.waitForSelector('.fotky-mriezka a.nahlad-fotky');
    // počítač: obrázok zo schránky (Ctrl+V) pribudne do poľa na fotky
    if (!TELEFON) {
      await s.evaluate(async (b64) => { const u = Uint8Array.from(atob(b64), (c) => c.charCodeAt(0)), dt = new DataTransfer(); dt.items.add(new File([u], 'zo-schranky.jpg', { type: 'image/jpeg' }));
        document.dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true })); }, fs.readFileSync(`${VST}/foto-3.jpg`).toString('base64'));
      for (let i = 0; i < 300 && (await s.locator('form.blok .fotky-mriezka.nove li.hotova').count()) < 1; i++) await cakaj(100);
      t('počítač: obrázok vložený zo schránky sa nahrá do poľa na fotky', (await s.locator('form.blok input[name="foto_t[]"]').count()) === 1);
      await tukS(SPAT);
      await s.waitForSelector('h2:has-text("Obsah stránky")');
      await tukS(s.locator('ul.zoznam.bloky a.riadok:has-text("Fotky")').last());
      await s.waitForSelector('.fotky-mriezka a.nahlad-fotky');
    }
    await tukS(s.locator('.fotky-mriezka:not(.nove) a.nahlad-fotky').first());
    await s.waitForSelector('h1:has-text("Fotka")');
    t('fotka v časti stránky: hárok bez výberu miesta (web ju neorezáva), popis je nepovinný', (await s.locator('.stred-pole').count()) === 0 && (await s.locator('select[name=x]').count()) === 0 && (await s.locator('input[name=popis][required]').count()) === 0 && nb(await s.locator('p.vela').first().innerText()).includes('Fotka 1 z ' + (TELEFON ? 2 : 3)));
    await pis('input[name=popis]', 'Skúšobná dlažba na dvore predajne');
    await tuk('.dole.par button[name=po][value=spat]');
    await s.waitForSelector('h1:has-text("Fotky na stránke novinky")');
    t('fotka v časti stránky: Uložiť a zmeniť ešte niečo vráti na fotky tejto časti', (await s.locator('.hlaska.ok').count()) === 1 && (await s.locator('.fotky-mriezka:not(.nove) img').first().getAttribute('alt')) === 'Skúšobná dlažba na dvore predajne');
    await tukNahlad();
    await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
    await zverejni('novinka-fotky');
    { const x = nb((await verejna('novinky/skusobna-novinka-dlazba.html')).text);
      const cast = (x.match(/<!--s:novinka-obsah-->[^]*?<!--\/s:novinka-obsah-->/) || [''])[0];
      t('web: novinka má v obsahu stránky nové fotky v šírkach 600 a 1200 a popis pod prvou', new Set(cast.match(/img\/s\/\d{4}\/\d{2}\/skusobna-novinka-dlazba-[0-9a-f]{8}-600\.webp/g) || []).size === (TELEFON ? 3 : 4)
        && new Set(cast.match(/img\/s\/\d{4}\/\d{2}\/skusobna-novinka-dlazba-[0-9a-f]{8}-1200\.webp/g) || []).size === (TELEFON ? 3 : 4) && cast.includes('Skúšobná dlažba na dvore predajne'), cast.slice(-500)); }
    await bezKoduSpravy(['galeria/index.html', 'novinky/skusobna-novinka-dlazba.html']);
    // počítač: fotka pretiahnutá myšou na pole fotiek albumu
    if (!TELEFON) {
      await s.goto(URL + 'sprava/index.php?s=galeria');
      const dt = await s.evaluateHandle((b64) => { const u = Uint8Array.from(atob(b64), (c) => c.charCodeAt(0)), dt = new DataTransfer(); dt.items.add(new File([u], 'pretiahnuta.jpg', { type: 'image/jpeg' })); return dt; }, fs.readFileSync(`${VST}/foto-5.jpg`).toString('base64'));
      await predajna().locator('.nahrat').dispatchEvent('dragover', { dataTransfer: dt });
      const nad = await predajna().locator('.nahrat.nad').count();
      await predajna().locator('.nahrat').dispatchEvent('drop', { dataTransfer: dt });
      for (let i = 0; i < 300 && (await predajna().locator('li.hotova').count()) < 1; i++) await cakaj(100);
      t('počítač: fotka pretiahnutá myšou na album sa nahrá (pole sa pri ťahaní zvýrazní) a čaká na uloženie', nad === 1 && (await predajna().locator('input[name="foto_t[]"]').count()) === 1 && (await predajna().locator('.dole button:visible').count()) === 2);
      await obrazovka('galeria-pretiahnuta');
      await tukS(predajna().locator('li.hotova button.zrus'));
    }
    // fotka k výrobku v časti Výrobky pôvodnej novinky: pri výrobku, ktorý už je, aj pri novom riadku pridanom tlačidlom +
    {
      await s.goto(URL + 'sprava/index.php?s=novinka&id=magic-floor-vynilova-podlaha');
      await tukS(s.locator('ul.zoznam.bloky a.riadok:has-text("Výrobky")').first());
      await s.waitForSelector('details.vyrobok');
      const prvy = s.locator('details.vyrobok').first(), vyrobkov = await s.locator('details.vyrobok').count();
      await tukS(prvy.locator('summary'));
      await vyberFotky(prvy, `${VST}/foto-1.jpg`);
      await tukS('[data-pridaj=vyrobky]');
      const novy = s.locator('details.vyrobok').last();
      await novy.locator('input[name$="[nazov]"]').fill('Skúšobný výrobok s fotkou');
      await vyberFotky(novy, `${VST}/foto-2.jpg`);
      const znacky = [await prvy.locator('li.hotova input[name="vf_t[r0]"]').count(), await novy.locator('li.hotova input[name^="vf_t[n"]').count()];
      await novy.locator('.nahrat').evaluate((e) => e.scrollIntoView({ block: 'center' }));
      await obrazovka('vyrobok-fotka');
      await tukS(SPAT);
      await s.waitForSelector('h2:has-text("Obsah stránky")');
      { const kon = JSON.parse(fs.readFileSync(`${DATA}/koncept/navrh.json`, 'utf8')).data.novinky.novinky.find((x) => x.id === 'magic-floor-vynilova-podlaha');
        const vb = kon.bloky.find((x) => x.typ === 'vyrobky'), posl = vb.polozky[vb.polozky.length - 1], zoSpravy = (it) => (it.fotky || []).filter((f) => f.zdroj === 'sprava' && /^img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+-1200\.webp$/.test(f.src));
        t('fotka k výrobku: pole každého výrobku nesie vlastnú značku (aj nový riadok) a po uložení má prvý aj nový výrobok fotku zo správy', znacky.join() === '1,1' && vb.polozky.length === vyrobkov + 1 && zoSpravy(vb.polozky[0]).length === 1
          && nb(posl.nazov || '') === 'Skúšobný výrobok s fotkou' && zoSpravy(posl).length === 1 && zoSpravy(posl)[0].src !== zoSpravy(vb.polozky[0])[0].src, `${znacky.join()} | výrobkov ${vb.polozky.length} | ${posl.nazov}`); }
      await tukNahlad();
      await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
      await tuk('button:has-text("Zahodiť zmenu")');
      await s.waitForSelector('.domov');
    }
    // otočiť pripravenú fotku (leták odfotený naležato): otočí sa v prehliadači a nahrá znova, formulár nesie novú značku
    {
      const lf = s.locator('.nahrat[data-pole=letak_foto]'), odp = [];
      await s.goto(URL + 'sprava/index.php?s=akcia&id=porfix');
      const pocuvajO = async (r) => { if (r.request().method() === 'POST' && r.url().includes('s=fotka-nahrat')) odp.push(await r.json().catch(() => null)); };
      s.on('response', pocuvajO);
      await vyberFotky(lf, `${VST}/foto-2.jpg`);
      const zn1 = await lf.locator('input[name=letak_foto_t]').inputValue().catch(() => ''), veta = await lf.locator('.fronta-stav').innerText();
      await tukS(lf.locator('li.hotova button.otoc'));
      for (let i = 0; i < 300 && (odp.length < 2 || (await lf.locator('li.hotova input[name=letak_foto_t]').count()) < 1); i++) await cakaj(100);
      s.off('response', pocuvajO);
      const zn2 = await lf.locator('input[name=letak_foto_t]').inputValue().catch(() => '');
      t('otočiť fotku: fotka na šírku je po ťuknutí na šípku na výšku (otočená v prehliadači, nahratá znova), formulár nesie len novú značku', veta.includes('otočte ju šípkou') && odp.length === 2 && !!odp[0] && !!odp[1] && odp[0].ok === true && odp[1].ok === true
        && odp[0].w > odp[0].h && odp[1].h > odp[1].w && zn1 !== '' && zn2 !== '' && zn2 !== zn1 && (await lf.locator('li').count()) === 1 && (await lf.locator('input[name=letak_foto_t]').count()) === 1 && (await lf.locator('button.zrus').count()) === 1
        && (await lf.locator('li.hotova img').evaluate((i) => i.naturalHeight > i.naturalWidth)), `${veta} | ${JSON.stringify(odp).slice(0, 200)}`);
      await lf.evaluate((e) => e.scrollIntoView({ block: 'center' }));
      await obrazovka('akcia-letak-otoceny');
    }
    // dve zariadenia naraz: vybraná fotka letáku ostane vybraná, aj keď sa úprava neuloží (netreba ju vyberať znova)
    {
      const k2 = await prehliadac.newContext({ viewport: { width: 1280, height: 800 }, locale: 'sk-SK' });
      const p2 = await k2.newPage();
      p2.on('dialog', (d) => d.accept());
      await p2.goto(URL + 'sprava/');
      await p2.locator('input[name=meno]').fill('Mário'); await p2.locator('input[name=heslo]').fill(HESLO);
      await p2.locator('button:has-text("Prihlásiť sa")').click();
      await p2.waitForSelector('.domov');
      // značka nahratej fotky patrí prihláseniu, ktoré ju nahralo: druhé zariadenie (ten istý účet) ju nepoužije
      await s.goto(URL + 'sprava/index.php?s=galeria');
      await vyberFotky(predajna(), `${VST}/foto-5.jpg`);
      const znacka = await predajna().locator('input[name="foto_t[]"]').inputValue();
      await p2.goto(URL + 'sprava/index.php?s=galeria');
      { const f2 = p2.locator('form.nove-fotky').first(), pocet2 = await f2.locator('.fotky-mriezka:not(.nove) li').count();
        const r2 = await p2.request.post(URL + 'sprava/index.php?s=galeria', { form: { _t: await f2.locator('input[name=_t]').getAttribute('value'), _z: await f2.locator('input[name=_z]').getAttribute('value'), a: 'fotky-pridat', miesto: 'galeria:predajna', 'foto_t[]': znacka, po: 'spat' } });
        const x2 = await r2.text();
        await p2.goto(URL + 'sprava/index.php?s=galeria');
        t('značka nahratej fotky z iného prihlásenia sa nepoužije (album ostane, ako bol, nič sa nerozpracuje)', r2.status() === 200 && x2.includes('Nevybrali ste fotku') && (await p2.locator('form.nove-fotky').first().locator('.fotky-mriezka:not(.nove) li').count()) === pocet2
          && (await nicNecaka(p2)), x2.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(200, 400)); }
      const lf = s.locator('.nahrat[data-pole=letak_foto]');
      await s.goto(URL + 'sprava/index.php?s=akcia&id=porfix');
      await vyberFotky(lf, `${VST}/foto-2.jpg`);
      await otvor('dalsie');
      await pis('input[name=plati_do]', '2031-06-30');
      await p2.goto(URL + 'sprava/index.php?s=texty');
      await p2.locator('textarea[name=sluzby_uvod]').fill('Veta Služieb z druhého zariadenia, kým prvé vyberalo fotku letáku akcie.');
      await p2.locator(NAHLAD).first().click();
      await p2.waitForSelector('h1:has-text("Náhľad zmeny")');
      await tukS('.dole.par button[name=po][value=nahlad]');
      await s.waitForLoadState('domcontentloaded');
      { const ch = (await s.locator('.hlaska.chyba').allInnerTexts()).join(' ');
        t('dve zariadenia a fotka: úprava sa neuloží, veta nežiada vybrať fotku znova a vybraná fotka ostala vo formulári', ch.includes('Medzitým') && ch.includes('ostalo vo formulári') && !ch.includes('vyberte znova') && (await s.locator('h1').innerText()) === 'Porfix'
          && (await lf.locator('li.hotova input[name=letak_foto_t]').count()) === 1 && (await lf.locator('li.hotova img').getAttribute('src')).includes('img/s/')
          && (await lf.locator('.fronta-stav').innerText()) === 'Fotka ostala vybraná. Netreba ju vyberať znova.', ch.slice(0, 200)); }
      await obrazovka('akcia-fotka-ostala');
      await tukS('.dole.par button[name=po][value=nahlad]');
      await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
      { const z = nb(await s.locator('.zmeny').innerText());
        t('dve zariadenia a fotka: druhé odoslanie bez nového výberu použije tú istú fotku (nová fotka letáku v zozname zmien)', z.includes('Akcia „Porfix“: nová fotka letáku') && z.includes('druhého zariadenia'), z.slice(0, 300)); }
      await k2.close();
      await tuk('button:has-text("Zahodiť zmenu")');
      await s.waitForSelector('.domov');
    }
    // bez JavaScriptu (starý prehliadač): fotky pošle formulár sám, najviac 3 naraz; vymeniť a odstrániť na hárku fotky
    {
      const kb = await prehliadac.newContext({ viewport: { width: +W, height: +H }, locale: 'sk-SK', javaScriptEnabled: false });
      const b = await kb.newPage();
      const stred = async (l) => { await l.first().evaluate((e) => e.scrollIntoView({ block: 'center' })).catch(() => {}); return l.first(); };
      await b.goto(URL + 'sprava/');
      await b.locator('input[name=meno]').fill('Mário'); await b.locator('input[name=heslo]').fill(HESLO);
      await Promise.all([b.waitForNavigation(), b.locator('button:has-text("Prihlásiť sa")').click()]);
      await b.goto(URL + 'sprava/index.php?s=galeria');
      const fb = b.locator('form.nove-fotky').first(), mb = () => b.locator('form.nove-fotky').first().locator('.fotky-mriezka:not(.nove)');
      const predB = await mb().locator('li').count();
      t('bez JS: pole na fotky je obyčajné pole prehliadača s vetou o 3 fotkách a tlačidlá uloženia sú vidieť', (await fb.locator('input[type=file][multiple]').isVisible()) && (await fb.innerText()).includes('Naraz najviac 3 fotky.') && (await fb.locator('.dole button:visible').count()) === 2);
      await fb.locator('input[type=file]').setInputFiles([`${VST}/foto-1.jpg`, `${VST}/foto-2.jpg`, `${VST}/foto-3.jpg`, `${VST}/foto-4.jpg`]);
      await Promise.all([b.waitForNavigation(), (await stred(fb.locator('button[name=po][value=spat]'))).click()]);
      t('bez JS: štvrtú fotku server odmietne vetou, prvé tri ostanú vybrané (netreba ich posielať znova)', (await b.locator('.hlaska.chyba').innerText()).includes('najviac 3 fotky') && (await fb.locator('input[name="foto_t[]"]').count()) === 3
        && (await fb.locator('input[type=file]').evaluate((i) => !i.required)) && (await mb().locator('li').count()) === predB, (await b.locator('.hlaska').allInnerTexts()).join(' ').slice(0, 200));
      await Promise.all([b.waitForNavigation(), (await stred(fb.locator('button[name=po][value=spat]'))).click()]);
      t('bez JS: druhé odoslanie pridá tri vybrané fotky na začiatok albumu', (await b.locator('.hlaska.ok').innerText()).includes('Fotky sú pridané') && (await mb().locator('li').count()) === predB + 3
        && (await mb().locator('img').first().getAttribute('alt')).startsWith('Naša predajňa a sklad – fotka '), (await b.locator('.hlaska').allInnerTexts()).join(' ').slice(0, 200));
      // vymeniť tretiu fotku: vybrať súbor a ťuknúť Vymeniť
      const alt3 = await mb().locator('img').nth(2).getAttribute('alt'), src3 = await mb().locator('img').nth(2).getAttribute('src');
      await Promise.all([b.waitForNavigation(), (await stred(mb().locator('a.nahlad-fotky').nth(2))).click()]);
      await b.locator('form.vymenit input[type=file]').setInputFiles(`${VST}/foto-5.jpg`);
      await Promise.all([b.waitForNavigation(), (await stred(b.locator('form.vymenit button[type=submit]'))).click()]);
      t('bez JS: vymeniť fotku tlačidlom Vymeniť; ostane tretia s tým istým popisom', (await b.locator('.hlaska.ok').innerText()).includes('Fotka je vymenená') && (await b.locator('p.vela').first().innerText()).replace(/\s+/g, ' ').includes('Fotka 3 z ')
        && (await b.locator('input[name=popis]').inputValue()) === alt3 && (await b.locator('.foto-velka img').getAttribute('src')) !== src3);
      // čo musí byť vidieť: bez JS dve výberové polia
      await b.locator('.stred-pole select[name=y]').selectOption('0'); await b.locator('.stred-pole select[name=x]').selectOption('100');
      await Promise.all([b.waitForNavigation(), (await stred(b.locator('.stred-pole button[type=submit]'))).click()]);
      t('bez JS: čo musí byť na fotke vidieť sa vyberie dvoma poľami (hore, vpravo) a uloží tlačidlom Uložiť miesto', (await b.locator('.hlaska.ok').innerText()).includes('oreže okolo tohto miesta') && (await b.locator('h1').innerText()) === 'Fotka'
        && (await b.locator('.stred-pole select[name=y]').inputValue()) === '0' && (await b.locator('.stred-pole select[name=x]').inputValue()) === '100' && (await b.locator('.foto-velka .bod').getAttribute('data-x')) === '100' && (await b.locator('.foto-velka .bod').getAttribute('data-y')) === '0');
      // odstrániť: bez JS bez potvrdzovacieho okna, fotka zmizne zo zoznamu
      await Promise.all([b.waitForNavigation(), (await stred(b.locator('button:has-text("Odstrániť fotku")'))).click()]);
      t('bez JS: odstrániť fotku', (await b.locator('h1').innerText()) === 'Galéria' && (await mb().locator('li').count()) === predB + 2 && (await b.locator('.hlaska.ok').innerText()).includes('Fotka je odstránená'));
      // leták akcie bez JS: fotku pošle formulár akcie sám (akcia Ytong je na webe; Porfix je v tomto scenári skrytý)
      await b.goto(URL + 'sprava/index.php?s=akcia&id=ytong');
      await b.locator('input[name=letak_foto]').setInputFiles(`${VST}/foto-1.jpg`);
      await Promise.all([b.waitForNavigation({ timeout: 60000 }), (await stred(b.locator('.dole.par button[name=po][value=nahlad]'))).click()]);
      { const z = (await b.locator('.zmeny').innerText().catch(() => '')).replace(/ /g, ' ');
        t('bez JS: leták akcie z vlastného zariadenia a fotky galérie sú v náhľade', (await b.locator('h1').innerText()) === 'Náhľad zmeny' && z.includes('Akcia „Ytong“: nová fotka letáku') && (z.match(/Galéria Naša predajňa a sklad: nová fotka/g) || []).length === 2 && (await b.locator('.hlaska.chyba').count()) === 0, z.slice(0, 300)); }
      await Promise.all([b.waitForNavigation({ timeout: 60000 }), b.locator('button:has-text("Zverejniť na webe")').click()]);
      { const g = await galeriaWeb(), ap = (await verejna('akcie/ytong.html')).text;
        t('bez JS: zverejnené – v galérii pribudli 2 fotky, akcia Ytong má leták zo správy (600 a 1200 px)', (await b.locator('.hlaska.ok').innerText()).includes('Zmena je na webe') && pocetFotiek(g) === n0 + 5
          && /img\/s\/\d{4}\/\d{2}\/ytong-[0-9a-f]{8}-600\.webp/.test(ap) && /img\/s\/\d{4}\/\d{2}\/ytong-[0-9a-f]{8}-1200\.webp/.test(ap), `${pocetFotiek(g)} fotiek, ${(ap.match(/img\/s\/[^" ]+/g) || []).slice(0, 2).join(' ')}`); }
      await kb.close();
      await s.goto(URL + 'sprava/');
      t('po skúškach fotiek nič nezostalo rozpracované', (await nicNecaka()));
    }
  }

  // ---------- 8p. oprava 4, etapa 2: akcie a novinky (nová akcia s fotkami tovaru, veľká fotka hore, ceny len na letáku, karta novinky) ----------
  await s.goto(URL + 'sprava/');
  if (await nieciCaka()) { await s.goto(URL + 'sprava/index.php?s=nahlad'); await tuk('button:has-text("Zahodiť zmenu")'); await s.waitForSelector('.domov'); }
  t('Domov: Rýchlo 2 × 3 (Zmeniť cenu, Pridať fotky, Nová akcia, Nová novinka, Hodiny a sviatky, Telefón a adresa)', (await s.locator('.rychlo a').allInnerTexts()).join('|') === 'Zmeniť cenu|Pridať fotky|Nová akcia|Nová novinka|Hodiny a sviatky|Telefón a adresa');
  await obrazovka('domov-rychlo');
  // nová akcia: tri kroky na jednej obrazovke; leták (fotka aj PDF jedným výberom), tri fotky tovaru naraz, tri ceny
  await tuk('.rychlo a:has-text("Nová akcia")');
  await s.waitForSelector('form.akcia');
  t('nová akcia: tri očíslované kroky na jednej obrazovke, tri prázdne riadky cien, Ďalšie nastavenia zložené', (await s.locator('form.akcia > h2').allInnerTexts()).join('|') === '1. Názov a text|2. Leták a fotky|3. Ceny (nepovinné)'
    && (await s.locator('#ceny-0 .cena-riadok').count()) === 3 && !(await s.locator('details.dalsie-nast').evaluate((d) => d.open)), (await s.locator('form.akcia > h2').allInnerTexts()).join('|'));
  await pis('input[name=nazov]', 'Skúšobná akcia tvárnice');
  await pis('textarea[name=karta]', 'Tvárnice na ploty a múry za akciové ceny do vypredania zásob, ceny s DPH.');
  const lfN = s.locator('.nahrat[data-pole=letak_foto]');
  await lfN.locator('input[type=file]').setInputFiles([`${VST}/foto-1.jpg`, `${VST}/letak.pdf`]); tuknutia++;
  for (let i = 0; i < 300 && (await lfN.locator('li.hotova').count()) < 1; i++) await cakaj(100);
  t('leták: jedno pole prijme fotku aj PDF – fotka sa nahrá hneď, PDF sa odovzdá poľu na PDF a veta to povie', (await lfN.locator('li.hotova input[name=letak_foto_t]').count()) === 1
    && (await s.locator('input[name=pdf_novy]').evaluate((i) => (i.files.length === 1 ? i.files[0].name : ''))) === 'letak.pdf' && (await lfN.locator('.pdf-vybrane').innerText()).includes('letak.pdf'),
    await s.locator('input[name=pdf_novy]').evaluate((i) => i.files.length + ''));
  t('nová akcia: fotky tovaru – tri naraz, prvá pôjde aj na malú kartu (zaškrtnuté)', (await vyberFotky(s.locator('.nahrat[data-pole=fotky]'), [`${VST}/foto-2.jpg`, `${VST}/foto-3.jpg`, `${VST}/foto-4.jpg`])) === 3
    && await s.locator('input[name=fotka_na_kartu]').isChecked());
  { const r = [['Tvárnica štiepaná sivá', '2,95 €/ks'], ['Tvárnica štiepaná piesková', '3,45 €/ks'], ['Strieška na plot', '4,85 €/ks']];
    for (let i = 0; i < 3; i++) { await pis(`input[name="ceny[0][r][${i}][polozka]"]`, r[i][0]); await pis(`input[name="ceny[0][r][${i}][cena]"]`, r[i][1]); } }
  await obrazovka('akcia-nova-fotky-tovaru');
  // Uložiť a zmeniť ešte niečo: akcia je v rozpracovanej zmene, obrazovka ju už ukazuje po častiach a bez odkazu na web
  await tuk(SPAT);
  await s.waitForSelector('details#ceny');
  { const sum = jr((await s.locator('form.akcia > details > summary').allInnerTexts()).join(' | '));
    t('nová akcia po uložení: Ceny (3) sú prvé a otvorené, časti Leták a PDF (1 obrázok, 1 PDF) a Fotky tovaru a malá karta (3) zložené', sum.startsWith('Ceny (3) | Názov, text a nálepka | Leták a PDF (1 obrázok, 1 PDF) | Fotky tovaru a malá karta (3) | Ďalšie nastavenia')
      && await s.locator('details#ceny').evaluate((d) => d.open) && (await s.locator('form.akcia > details[open]').count()) === 1, sum);
    t('akcia, ktorá ešte nie je na webe: žiadny odkaz „na webe“, veta to povie', (await s.locator('a:has-text("na webe ↗")').count()) === 0 && (await s.locator('main').innerText()).includes('Táto akcia ešte nie je na webe')
      && (await s.locator('.hlaska.ok').innerText()).includes('Uložené. Na webe to bude') && (await verejna('akcie/skusobna-akcia-tvarnice.html')).kod === 404); }
  await obrazovka('akcia-rozpracovana');
  // hárok fotky tovaru: popis pod fotkou; fotka je na stránke, ktorá ešte nie je na webe (meno bez odkazu)
  await otvor('fotky');
  await tukS(s.locator('details#fotky .fotky-mriezka:not(.nove) a.nahlad-fotky').first());
  await s.waitForSelector('h1:has-text("Fotka")');
  t('hárok fotky tovaru: fotka 1 z 3, stránka akcie je menom bez odkazu (ešte nie je na webe)', jr(await s.locator('p.vela').first().innerText()).includes('Akcia Skúšobná akcia tvárnice. Fotka 1 z 3.')
    && jr(await s.locator('main').innerText()).includes('Skúšobná akcia tvárnice (ešte nie je na webe)') && (await s.locator('main a[href*="skusobna-akcia-tvarnice.html"]').count()) === 0);
  await pis('input[name=popis]', 'Tvárnica štiepaná sivá na palete');
  await tuk(SPAT);
  await s.waitForSelector('form.akcia');
  await tukNahlad();
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('nová akcia: Čo sa zmení vymenuje, čo v nej je', nb(await s.locator('.zmeny').innerText()).includes('Nová akcia „Skúšobná akcia tvárnice“: 3 ceny, 3 fotky, leták, 1 PDF'), nb(await s.locator('.zmeny').innerText()).slice(0, 300));
  await zverejni('akcia-fotky-tovaru');
  { const st = (await verejna('akcie/skusobna-akcia-tvarnice.html')).text, x = nb(st), ix = (await verejna('akcie/index.html')).text;
    const telo = (st.match(/<!--s:akcia-telo-->[^]*?<!--\/s:akcia-telo-->/) || [''])[0];
    const fotky = (telo.match(/<div class="akcia-fotky"[^]*?<\/div><\/div>/) || [''])[0];
    t('web: stránka novej akcie má tabuľku troch cien, leták, za ním tri fotky tovaru (600 a 1200 px, popis pod prvou) a odkaz na PDF', x.includes('<td>Strieška na plot</td><td>4,85 €/ks</td>')
      && (fotky.match(/<figure class="fig">/g) || []).length === 3 && new Set(fotky.match(/img\/s\/\d{4}\/\d{2}\/[a-z0-9-]+-600\.webp/g) || []).size === 3 && fotky.includes('<figcaption>Tvárnica štiepaná sivá na palete</figcaption>')
      && telo.indexOf('class="letak') < telo.indexOf('akcia-fotky') && telo.indexOf('akcia-fotky') < telo.indexOf('class="pdfs') && /href="\.\.\/pdf\/s\/\d{4}\/\d{2}\/[a-z0-9-]+\.pdf"/.test(telo), fotky.slice(0, 300));
    const karta = (ix.match(/<a class="[^"]*" href="[^"]*skusobna-akcia-tvarnice\.html">[^]*?<\/a>/) || [''])[0];
    t('web: malá karta novej akcie má prvú fotku tovaru (celú, nie výrez letáku)', /class="thumb foto" src="\.\.\/img\/s\//.test(karta), karta.slice(0, 300)); }
  await bezKoduSpravy(['akcie/skusobna-akcia-tvarnice.html']);
  await s.goto(URL + 'akcie/skusobna-akcia-tvarnice.html');
  await s.screenshot({ path: `${SNIMKY}/${PREFIX}-web-akcia-fotky-tovaru.png`, fullPage: true });

  // veľká fotka hore z telefónu alebo počítača (Krytina Blachotrapez): na webe srcset a <source> s výrezom pre telefón
  await s.goto(URL + 'sprava/index.php?s=akcia&id=krytina-blachotrapez');
  await otvor('dalsie');
  t('veľká fotka hore: súčasná pripravená fotka, pole na fotku z telefónu alebo počítača, pripravené fotky zložené', (await s.locator('.velka-fotka figure.nahlad-letaku img').count()) === 1
    && (await s.locator('.velka-fotka .nahrat[data-pole=hlavicka_foto]').count()) === 1 && !(await s.locator('.velka-fotka details.pripravene').evaluate((d) => d.open))
    && /\(\d+\)/.test(await s.locator('.velka-fotka details.pripravene > summary').innerText()));
  await vyberFotky(s.locator('.nahrat[data-pole=hlavicka_foto]'), `${VST}/velky.jpg`);
  await obrazovka('akcia-velka-fotka');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('veľká fotka hore: Čo sa zmení „nová veľká fotka hore“', nb(await s.locator('.zmeny').innerText()).includes('Akcia „Krytina Blachotrapez“: nová veľká fotka hore'), nb(await s.locator('.zmeny').innerText()).slice(0, 300));
  await zverejni('velka-fotka-hore');
  { const st = (await verejna('akcie/krytina-blachotrapez.html')).text, hl = (st.match(/<figure class="ph-foto">[^]*?<\/figure>/) || [''])[0];
    // (skúšobná fotka je z telefónu držaného na výšku: po príprave v prehliadači má 1800 px na šírku, šírku 2400 px web
    // vyrába len z fotky, ktorá ju má – tú overujú jednotky)
    t('web: veľká fotka hore má <source> s výrezom pre telefón (720 px) a srcset 600 a 1200 px', /<source media="\(max-width:480px\)" type="image\/webp" srcset="\.\.\/img\/s\/[^"]+-tel-720\.webp 720w"/.test(hl)
      && /<img src="\.\.\/img\/s\/[^"]+-1200\.webp" srcset="[^"]+-600\.webp 600w, [^"]+-1200\.webp 1200w(, [^"]+-2400\.webp 2400w)?"/.test(hl) && hl.includes('fetchpriority="high"'), hl.slice(0, 700));
    await s.goto(URL + 'akcie/krytina-blachotrapez.html');
    await s.waitForFunction(() => { const i = document.querySelector('.ph-foto img'); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 15000 }).catch(() => {});
    const src = await s.locator('.ph-foto img').evaluate((i) => i.currentSrc);
    t(TELEFON ? 'web na telefóne: prehliadač vezme výrez pre telefón' : 'web na počítači: prehliadač vezme fotku zo srcset, nie výrez pre telefón', TELEFON ? /-tel-720\.(webp|avif)$/.test(src) : /-(600|1200|2400)\.(webp|avif)$/.test(src), src);
    await s.screenshot({ path: `${SNIMKY}/${PREFIX}-web-velka-fotka-hore.png` }); }
  await bezKoduSpravy(['akcie/krytina-blachotrapez.html']);
  // hárok veľkej fotky hore: čo musí byť vždy vidieť (výrez pre telefón sa vyrobí znova), bez časti Poradie
  await s.goto(URL + 'sprava/index.php?s=akcia&id=krytina-blachotrapez&otvor=dalsie');
  await tukS(s.locator('.velka-fotka a.nahlad-fotky').first());
  await s.waitForSelector('h1:has-text("Fotka")');
  { const telPred = await s.locator('figure.vyrez img').first().getAttribute('src');
    t('hárok veľkej fotky hore: výber miesta, náhľad „Takto ju uvidí telefón“, bez poradia', (await s.locator('.stred-pole').count()) === 1 && (await s.locator('figure.vyrez figcaption').first().innerText()) === 'Takto ju uvidí telefón'
      && (await s.locator('h2:has-text("Poradie")').count()) === 0 && (await s.locator('main').innerText()).includes('čítajú to nevidiaci a Google'));
    await obrazovka('harok-velka-fotka');
    await s.locator('.stred-pole select[name=y]').selectOption('0');
    await tukS('.stred-pole button[type=submit]');
    await s.waitForSelector('.hlaska.ok');
    t('hárok veľkej fotky hore: Uložiť miesto vyrobí nový výrez pre telefón', (await s.locator('.hlaska.ok').innerText()).includes('Web fotku oreže okolo tohto miesta') && (await s.locator('figure.vyrez img').first().getAttribute('src')) !== telPred); }
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('veľká fotka hore: Čo sa zmení „iný výrez veľkej fotky hore“', nb(await s.locator('.zmeny').innerText()).includes('Akcia „Krytina Blachotrapez“: iný výrez veľkej fotky hore'), nb(await s.locator('.zmeny').innerText()).slice(0, 300));
  await zverejni('velka-fotka-vyrez');
  t('web: veľká fotka hore má označené miesto (object-position 50 % 0 %)', /<figure class="ph-foto">[^]*?style="object-position:50% 0%"/.test((await verejna('akcie/krytina-blachotrapez.html')).text));
  // späť na pripravenú fotku: výber z pripravených ju nahradí (zmena sa zahodí, na webe ostáva nahratá)
  await s.goto(URL + 'sprava/index.php?s=akcia&id=krytina-blachotrapez&otvor=dalsie');
  await tukS('.velka-fotka details.pripravene > summary');
  t('veľká fotka hore: pri nahratej fotke je predvolené Nechať nahratú fotku', await s.locator('input[name=hlavicka][value=ponechat]').isChecked());
  await tukS(s.locator('.velka-fotka label.hl:not(.bez)').nth(2));
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('veľká fotka hore: pripravená fotka nahradí nahratú („iná veľká fotka hore“)', nb(await s.locator('.zmeny').innerText()).includes('Akcia „Krytina Blachotrapez“: iná veľká fotka hore'), nb(await s.locator('.zmeny').innerText()).slice(0, 300));
  await tuk('button:has-text("Zahodiť zmenu")');
  await s.waitForSelector('.domov');

  // akcia s cenami len na letáku: karta to povie, Pridať tabuľku cien otvorí Ceny s prázdnymi riadkami
  await s.goto(URL + 'sprava/index.php?s=akcia&id=pezinska-tehla-termobrik');
  { const karta = s.locator('.hlaska.len-letak');
    t('akcia s cenami len na letáku: karta to povie a ponúkne Pridať tabuľku cien a Vymeniť leták; Ceny sú zložené, Leták a PDF otvorený', (await karta.count()) === 1 && jr(await karta.innerText()).includes('Ceny tejto akcie sú len na letáku (obrázok alebo PDF). Na letáku ich v správe zmeniť nejde.')
      && (await karta.locator('a.tl').allInnerTexts()).join('|') === 'Pridať tabuľku cien|Vymeniť leták' && !(await s.locator('details#ceny').evaluate((d) => d.open)) && await s.locator('details#letak').evaluate((d) => d.open)
      && (await s.locator('details#ceny > summary').innerText()).includes('zatiaľ žiadne'), jr(await s.locator('main').innerText()).slice(0, 300)); }
  await obrazovka('akcia-len-letak');
  await tuk('a:has-text("Pridať tabuľku cien")');
  await s.waitForSelector('details#ceny[open]');
  t('Pridať tabuľku cien: časť Ceny je otvorená s tromi prázdnymi riadkami, karta zmizla', (await s.locator('#ceny-0 .cena-riadok').count()) === 3 && (await s.locator('.hlaska.len-letak').count()) === 0
    && await s.locator('input[name="ceny[0][r][0][polozka]"]').isVisible());
  await pis('input[name="ceny[0][r][0][polozka]"]', 'Skúšobná tehla 44');
  await pis('input[name="ceny[0][r][0][cena]"]', '2,15 €/ks');
  await pis('input[name="ceny[0][r][1][polozka]"]', 'Skúšobná tehla 30');
  await pis('input[name="ceny[0][r][1][cena]"]', '1,55 €/ks');
  await obrazovka('akcia-tabulka-cien');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  await zverejni('tabulka-cien');
  t('web: akcia má tabuľku cien nad letákom', nb((await verejna('akcie/pezinska-tehla-termobrik.html')).text).includes('<td>Skúšobná tehla 44</td><td>2,15 €/ks</td>') && nb((await verejna('akcie/pezinska-tehla-termobrik.html')).text).includes('<td>Skúšobná tehla 30</td><td>1,55 €/ks</td>'));
  await s.goto(URL + 'sprava/index.php?s=akcia&id=pezinska-tehla-termobrik');
  t('akcia s tabuľkou cien: Ceny (2) sú otvorené, karta o letáku už nie je; s JS je prázdny riadok navyše skrytý a ukáže ho + Ďalší riadok', (await s.locator('details#ceny > summary').innerText()).includes('Ceny (2)') && await s.locator('details#ceny').evaluate((d) => d.open)
    && (await s.locator('.hlaska.len-letak').count()) === 0 && !(await s.locator('#ceny-0 .cena-riadok.navyse').isVisible()));
  await tuk('#ceny button[data-pridaj=ceny-0]');
  t('+ Ďalší riadok: ukáže prázdny riadok (tretí v poradí)', await s.locator('input[name="ceny[0][r][2][polozka]"]').isVisible() && (await s.locator('#ceny-0 .cena-riadok.navyse').count()) === 0);
  if (TELEFON) {
    await s.goto(URL + 'sprava/index.php?s=akcia&id=stavebne-rezivo');
    const vysky = await s.evaluate(() => document.documentElement.scrollHeight / window.innerHeight);
    t(`obrazovka akcie s jednou cenou má ${vysky.toFixed(2)} výšky telefónu (< 1,5)`, vysky < 1.5);
  }

  // poradie letákov PDF akcie: šípka ↑ pri druhom PDF ho dá pred prvé (Strešné okná RoofLITE majú dve)
  await s.goto(URL + 'sprava/index.php?s=akcia&id=stresne-okna-rooflite&otvor=letak');
  { const riadky = s.locator('details#letak .pdf-zoznam [data-riadok]');
    t('akcia s dvoma PDF: pri každom sú šípky poradia a veta, čo robia', (await riadky.count()) === 2 && (await riadky.nth(1).locator('button[data-hore]').isVisible()) && (await s.locator('details#letak .pdf-zoznam').innerText()).includes('Šípkami ↑ ↓ zmeníte poradie'));
    await tukS(riadky.nth(1).locator('button[data-hore]'));
    t('poradie PDF: ↑ posunie riadok na obrazovke', (await s.locator('details#letak .pdf-zoznam input[name="pdf_poradie[]"]').evaluateAll((p) => p.map((x) => x.value).join(','))) === '1,0');
    await obrazovka('akcia-poradie-pdf'); }
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('poradie PDF: Čo sa zmení „iné poradie letákov PDF“', nb(await s.locator('.zmeny').innerText()).includes('Akcia „Strešné okná RoofLITE“: iné poradie letákov PDF'), nb(await s.locator('.zmeny').innerText()).slice(0, 300));
  await zverejni('poradie-pdf');
  { const st = (await verejna('akcie/stresne-okna-rooflite.html')).text;
    t('web: starší leták PDF je pred novším', st.indexOf('pdf/471.pdf') > 0 && st.indexOf('pdf/471.pdf') < st.indexOf('pdf/641.pdf'), `${st.indexOf('pdf/471.pdf')} ${st.indexOf('pdf/641.pdf')}`); }

  // malá karta novinky s vlastnou fotkou z telefónu alebo počítača (výrez 4 : 3, na webe srcset 320 a 640 px)
  await s.goto(URL + 'sprava/index.php?s=novinka&id=skusobna-novinka-dlazba');
  t('obrazovka novinky: zoznam častí s malým náhľadom alebo znakom druhu a súhrnom, Pridať hore, tlačidlá uloženia v lište dole', (await s.locator('ul.zoznam.bloky .nahlad-casti').count()) >= 3 && (await s.locator('ul.zoznam.bloky img.nahlad-casti').count()) >= 1
    && (await s.locator('.pridat').first().evaluate((p) => p.getBoundingClientRect().top < document.querySelector('#obsah-stranky ~ ul.zoznam.bloky').getBoundingClientRect().top))
    && (await s.locator('main > .dole.par button').count()) === 2 && (await s.locator('textarea[name=text]').count()) === 0 && (await s.locator('input[type=file][name="foto[]"]').count()) === 0);
  await obrazovka('novinka-obrazovka');
  await otvor('karta');
  await vyberFotky(s.locator('.nahrat[data-pole=karta_vlastna]'), `${VST}/foto-5.jpg`);
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  await zverejni('karta-novinky-vlastna');
  { const ix = (await verejna('novinky/index.html')).text, karta = (ix.match(/<a class="nov" href="[^"]*skusobna-novinka-dlazba\.html">[^]*?<\/a>/) || [''])[0];
    t('web: karta novinky má vlastnú fotku 4 : 3 so srcset 320 a 640 px', /<img src="\.\.\/img\/s\/[^"]+-640\.webp" srcset="\.\.\/img\/s\/[^"]+-320\.webp 320w, \.\.\/img\/s\/[^"]+-640\.webp 640w" sizes="[^"]+" alt="" loading="lazy" width="640" height="480">/.test(karta), karta.slice(0, 400)); }
  await s.goto(URL + 'sprava/index.php?s=novinka&id=skusobna-novinka-dlazba');
  await otvor('karta');
  t('obrazovka novinky: vlastná fotka karty je vybraná medzi fotkami na kartu', (await s.locator('#karta > summary').innerText()).includes('(fotka)') && (await s.locator('#karta input[name=karta_foto]:checked').getAttribute('aria-label')) === 'Vlastná fotka na kartu');
  await obrazovka('novinka-karta-vlastna');

  if (START === 'oprava3') {
    // novinka, ktorú majiteľ pridal správou opravy 3 (text a fotka na konci stránky, cenník v obsahu): otvorí sa a upraví na nových obrazovkách
    await s.goto(URL + 'sprava/index.php?s=novinka&id=plotove-tvarnice-premac');
    await s.waitForSelector('h1:has-text("Plotové tvárnice Premac")');
    { const zoz = jr(await s.locator('#obsah-stranky ~ ul.zoznam.bloky').first().innerText());
      t('novinka zo správy opravy 3: cenník je v Obsahu stránky a text s fotkou z konca stránky jedna časť so súhrnom', zoz.includes('Cenník Cenník tvárnic · 3 ceny · od 2,95 €/ks') && zoz.includes('Text, fotky a PDF na konci stránky 2 odseky, 1 fotka')
        && (await s.locator('a:has-text("Otvoriť novinku na webe")').count()) === 1, zoz.slice(0, 300)); }
    await obrazovka('novinka-oprava3');
    await tukS('a.riadok:has-text("Text, fotky a PDF na konci stránky")');
    await s.waitForSelector('h1:has-text("Koniec stránky novinky")');
    t('koniec stránky novinky: text, mriežka s jednou fotkou a pole na PDF na vlastnej obrazovke', (await s.locator('textarea[name=text]').inputValue()).includes('Tvárnice máme na sklade v troch farbách.') && (await s.locator('.fotky-mriezka:not(.nove) a.nahlad-fotky').count()) === 1
      && (await s.locator('input[type=file][name=pdf]').count()) === 1);
    await obrazovka('novinka-koniec');
    await pis('textarea[name=text]', 'Tvárnice máme na sklade v štyroch farbách.\n\nPri väčšom odbere vám pripravíme cenovú ponuku.');
    await tuk(SPAT);
    await s.waitForSelector('h1:has-text("Plotové tvárnice Premac")');
    t('koniec stránky novinky: Uložiť a zmeniť ešte niečo vráti na novinku', (await s.locator('.hlaska.ok').innerText()).includes('Uložené. Na webe to bude') && (await nieciCaka()));
    await tuk(s.locator('#ceny ~ ul a.tl:has-text("Upraviť")').first());
    await s.waitForSelector('input[name="r[r0][cena]"]');
    await pis('input[name="r[r0][cena]"]', '3,05 €/ks');
    await tuk(NAHLAD);
    await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
    await zverejni('novinka-oprava3-uprava');
    { const x = nb((await verejna('novinky/plotove-tvarnice-premac.html')).text);
      t('web: novinka zo správy opravy 3 má nový text na konci stránky aj novú cenu v cenníku', x.includes('Tvárnice máme na sklade v štyroch farbách.') && x.includes('<strong>3,05 €/ks</strong>') && !x.includes('2,95 €/ks')); }
  }

  // ---------- 8q. oprava 4, etapa 7a: nový rámec správy (Domov, lišta Čakajú zmeny, Zmeny, Vrátiť túto zmenu, Viac, Pridať fotky, bez JS) ----------
  await s.goto(URL + 'sprava/');
  if (await nieciCaka()) { await s.goto(URL + 'sprava/index.php?s=nahlad'); await tuk('button:has-text("Zahodiť zmenu")'); await s.waitForSelector('.domov'); }
  { const d = await s.evaluate(() => ({ vyska: document.documentElement.scrollHeight, okno: innerHeight, cipy: [...document.querySelectorAll('.stranky-webu a')].map((a) => a.textContent.trim()),
      nadpisy: [...document.querySelectorAll('main h2')].map((h) => h.textContent.trim()), verzia: ((document.querySelector('.verzia') || {}).textContent || '').trim(), naposledy: document.querySelectorAll('.naposledy li').length }));
    t('Domov: pozdrav s menom, Rýchlo, stránky webu s počtami, Naposledy zmenené (3 riadky s Vrátiť), verzia správy dole', /^Úvod\|Akcie \(\d+\)\|Novinky \(\d+\)\|Katalóg \(43\)\|Ďalšie stránky$/.test(d.cipy.join('|'))
      && d.nadpisy.join('|') === 'Rýchlo|Upraviť stránku webu|Naposledy zmenené' && d.naposledy === 3 && (await s.locator('.naposledy li form button').count()) === 3
      && /^Verzia správy: (?!neznáma)\S+, aktualizovaná \d{1,2}\. \d{1,2}\. \d{4}$/.test(d.verzia) && (await s.locator('h1').innerText()) === 'Dobrý deň, Mário.', JSON.stringify(d));
    t('Domov sa zmestí na jednu obrazovku', d.vyska <= d.okno + 1, `${d.vyska} > ${d.okno}`); }
  await obrazovka('domov-7a');
  // hodiny a telefón v jednom zverejnení (úloha 8): Uložiť a zmeniť ešte niečo vráti na Domov s lištou Čakajú zmeny
  await tuk('.rychlo a:has-text("Hodiny a sviatky")');
  await s.locator('input[name="den[6][do]"]').fill('12:45');
  t('hodiny: dve tlačidlá dole (Pozrieť a zverejniť, Uložiť a zmeniť ešte niečo)', (await s.locator('.dole.par button').allInnerTexts()).join('|') === 'Pozrieť a zverejniť|Uložiť a zmeniť ešte niečo');
  await tuk(SPAT);
  await s.waitForSelector('.domov');
  { const l = s.locator('a.caka-lista');
    t('Uložiť a zmeniť ešte niečo: späť na Domov s hláškou, lišta „Čakajú zmeny (N) – Pozrieť a zverejniť“ a odznak pri Zmenách', (await s.locator('.hlaska.ok').innerText()).includes('Uložené. Na webe to bude') && (await l.count()) === 1
      && /^Čakajú zmeny \(\d+\) – Pozrieť a zverejniť ›$/.test((await l.innerText()).trim()) && (await s.locator('nav.karty a:has-text("Zmeny") .odznak').count()) === 1, await l.innerText().catch(() => '')); }
  await obrazovka('domov-caka');
  await tuk('nav.karty a:has-text("Zmeny")');
  await obrazovka('zmeny-caka');
  t('Zmeny: čo čaká (pred → po), stránky, ktoré sa zmenia, Pozrieť a zverejniť a Zahodiť', nb(await s.locator('ul.zmeny').innerText()).includes('12:45') && (await s.locator('.zmeni-sa a').count()) >= 1
    && (await s.locator('.par-tl a:has-text("Pozrieť a zverejniť")').count()) === 1 && (await s.locator('.par-tl button:has-text("Zahodiť")').count()) === 1 && (await s.locator('a.caka-lista').count()) === 0);
  await s.goto(URL + 'sprava/');
  await tuk('.rychlo a:has-text("Telefón a adresa")');
  await pis('input[name=mobil]', '0905 444 555');
  await tuk(NAHLAD);
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  { const zm = nb(await s.locator('.zmeny').innerText()), rad = s.locator('.obrazky-zmiznu .obrazky-rad li');
    t('náhľad: hodiny aj telefón v jednej zmene, hore Domov', zm.includes('12:45') && zm.includes('0905 444 555') && (await s.locator('header a.hore-domov').count()) === 1, zm.slice(0, 200));
    t('náhľad: obrázky s číslom, ktoré zmiznú, ako rad malých obrázkov (z Galérie Nahradiť teraz, ostatné vymení programátor)', (await rad.count()) >= 1
      && (await rad.count()) === (await s.locator('.obrazky-rad li a:has-text("Nahradiť teraz"), .obrazky-rad li small:has-text("vymení programátor")').count()), `${await rad.count()}`); }
  await zverejni('hodiny-telefon');
  t('hodiny aj telefón na webe jedným zverejnením', (await verejna('kontakt.html')).text.includes('12:45') && nb((await verejna('kontakt.html')).text).includes('0905 444 555'));
  // Vrátiť túto zmenu hneď z hlášky (úloha 9): náhľad vrátenia a Zverejniť
  await tuk('.hlaska.ok button:has-text("Vrátiť túto zmenu")');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")');
  t('Vrátiť túto zmenu: náhľad vrátenia (hodiny aj telefón späť)', nb(await s.locator('.zmeny').innerText()).includes('0905 444 555 →'), nb(await s.locator('.zmeny').innerText()).slice(0, 200));
  await zverejni('vratit-hned');
  t('po vrátení: pôvodné hodiny aj telefón', !(await verejna('kontakt.html')).text.includes('12:45') && !nb((await verejna('kontakt.html')).text).includes('0905 444 555'));
  await s.goto(URL + 'sprava/');
  t('Domov: Naposledy zmenené – vrátenie s tlačidlom Znova zverejniť, pod ním zverejnenie s Vrátiť', (await s.locator('.naposledy li').first().locator('button').innerText()) === 'Znova zverejniť' && (await s.locator('.naposledy li').nth(1).locator('button').innerText()) === 'Vrátiť');
  await tuk('nav.karty a:has-text("Zmeny")');
  await obrazovka('zmeny');
  { const hist = await s.request.get(URL + 'sprava/index.php?s=historia');
    t('Zmeny: nič nečaká, Zverejnené predtým (Vrátiť alebo Znova zverejniť), Technické záznamy zložené; stará adresa Histórie vedie sem', (await s.locator('.nic-necaka').count()) === 1 && (await s.locator('ul.zverejnene > li').count()) >= 3
      && (await s.locator('ul.zverejnene > li').first().locator('button').innerText()) === 'Znova zverejniť' && (await s.locator('details.technicke').count()) === 1 && !(await s.locator('details.technicke').evaluate((d) => d.open))
      && hist.url().includes('s=zmeny') && (await hist.text()).includes('<h1>Zmeny</h1>')); }
  // Viac: nastavenia, Google, pomoc, čo je nové, kontrola, záloha a Odhlásiť (v hlavičke už nie je)
  await tuk(VIAC);
  await obrazovka('viac');
  { const r = (await s.locator('main a.riadok b').allInnerTexts()).join('|');
    t('Viac: Nastavenia, Ako stránky ukáže Google, Pomoc, Čo je nové, Skontrolovať server, Záloha; Odhlásiť len tu', ['Nastavenia', 'Ako stránky ukáže Google', 'Pomoc', 'Čo je nové v správe', 'Skontrolovať server', 'Záloha pre programátora'].every((x) => r.includes(x))
      && (await s.locator('main button:has-text("Odhlásiť")').count()) === 1 && (await s.locator('header button').count()) === 0, r); }
  await tuk('a.riadok:has(b:text-is("Nastavenia"))');
  { const fe = () => s.locator('form:has(input[name=a][value=email-programatora])');
    t('Nastavenia: E-mail programátora je prázdny (žiadna predvolená adresa)', (await fe().locator('input[name=email]').inputValue()) === '');
    await fe().locator('input[name=email]').fill('zla@adresa');
    await tuk(fe().locator('button'));
    t('E-mail programátora: zlá adresa sa neuloží, veta povie prečo', (await s.locator('.hlaska.chyba').innerText()).includes('E-mail nie je napísaný správne') && (await fe().locator('input[name=email]').inputValue()) === '');
    await fe().locator('input[name=email]').fill('programator@example.sk');
    await tuk(fe().locator('button'));
    t('E-mail programátora: uložený', (await s.locator('.hlaska.ok').innerText()).includes('E-mail programátora je uložený') && (await fe().locator('input[name=email]').inputValue()) === 'programator@example.sk');
    await s.goto(URL + 'sprava/index.php?s=pomoc');
    t('Pomoc: s e-mailom programátora tlačidlo Poslať programátorovi (otvorí poštu, správa nič neposiela)', (await s.locator('a[href^="mailto:programator@example.sk?subject="]:has-text("Poslať programátorovi")').count()) === 1);
    await s.goto(URL + 'sprava/index.php?s=nastavenia');
    await fe().locator('input[name=email]').fill('');
    await tuk(fe().locator('button'));
    t('E-mail programátora: prázdne pole ho zruší', (await s.locator('.hlaska.ok').innerText()).includes('zrušený') && (await fe().locator('input[name=email]').inputValue()) === '');
    await s.goto(URL + 'sprava/index.php?s=pomoc');
    t('Pomoc: bez e-mailu programátora tlačidlo Poslať programátorovi nie je', (await s.locator('a[href^="mailto:"]').count()) === 0 && !(await s.locator('main').innerText()).includes('Poslať programátorovi')); }
  // Pridať fotky: Kam? → album → dve fotky → Uložiť a zmeniť ešte niečo (späť na Kam?) → lišta → Zverejniť
  await s.goto(URL + 'sprava/');
  { const pocetG = (x) => +((x.match(/<small>(\d+) fotograf/) || [0, 0])[1]), predG = pocetG((await verejna('galeria/index.html')).text);
    await tuk('.rychlo a:has-text("Pridať fotky")');
    await obrazovka('fotky-pridat-kam');
    t('Pridať fotky: Kam? – albumy Galérie, akcie a novinky', (await s.locator('a.riadok:has(b:text-is("Naša predajňa a sklad"))').count()) === 1 && (await s.locator('details#kam-akcia').count()) === 1 && (await s.locator('details#kam-novinka').count()) === 1
      && /^Akcie \(\d+\)$/.test((await s.locator('details#kam-akcia > summary').innerText()).trim()) && /^Novinky \(\d+\)$/.test((await s.locator('details#kam-novinka > summary').innerText()).trim()));
    await tuk('a.riadok:has(b:text-is("Naša predajňa a sklad"))');
    await obrazovka('fotky-pridat-album');
    const fp = s.locator('form.nove-fotky');
    t('Pridať fotky: dve fotky naraz pripravené', (await vyberFotky(fp, [`${VST}/foto-1.jpg`, `${VST}/foto-2.jpg`])) === 2);
    await tukS(fp.locator('button[name=po][value=spat]'));
    await s.waitForSelector('.hlaska.ok');
    t('Pridať fotky: Uložiť a zmeniť ešte niečo vráti na Kam? s lištou Čakajú zmeny', (await s.locator('h1').innerText()) === 'Pridať fotky' && (await s.locator('.hlaska.ok').innerText()).includes('Fotky sú pridané') && (await s.locator('a.caka-lista').count()) === 1);
    await tukNahlad();
    await s.waitForSelector('h1:has-text("Náhľad zmeny")');
    await zverejni('pridat-fotky');
    t('Pridať fotky: dve nové fotky v Galérii na webe', pocetG((await verejna('galeria/index.html')).text) === predG + 2, `${predG} → ${pocetG((await verejna('galeria/index.html')).text)}`); }
  // bez JavaScriptu (starý počítač): Domov s lištou, úprava s dvoma tlačidlami, Zmeny a Zahodiť
  { const kn = await prehliadac.newContext({ viewport: { width: +W, height: +H }, locale: 'sk-SK', javaScriptEnabled: false, isMobile: TELEFON, hasTouch: TELEFON });
    const b = await kn.newPage();
    await b.goto(URL + 'sprava/');
    await b.locator('input[name=meno]').fill('Mário'); await b.locator('input[name=heslo]').fill(HESLO);
    await Promise.all([b.waitForNavigation(), b.locator('button:has-text("Prihlásiť sa")').click()]);
    const domov = (await b.locator('.domov').count()) === 1 && await b.locator('nav.karty').isVisible();
    await b.goto(URL + 'sprava/index.php?s=hodiny');
    await b.locator('input[name="den[6][do]"]').fill('12:15');
    await Promise.all([b.waitForNavigation(), b.locator(SPAT).click()]);
    const lista = (await b.locator('a.caka-lista').count()) === 1;
    await b.goto(URL + 'sprava/index.php?s=zmeny');
    const zmena = nb(await b.locator('ul.zmeny').innerText()).includes('12:15');
    await Promise.all([b.waitForNavigation(), b.locator('.par-tl button:has-text("Zahodiť")').click()]);
    t('bez JS: Domov s lištou dole alebo panelom, hodiny Uložiť a zmeniť ešte niečo, Zmeny a Zahodiť', domov && lista && zmena && (await nicNecaka(b)), JSON.stringify({ domov, lista, zmena }));
    await kn.close(); }
  await s.goto(URL + 'sprava/');
  t('po skúškach rámca nič nečaká', await nicNecaka());

  // ---------- 8r. oprava 4, etapa 3: vrch stránok, albumy galérie, vizitka, služby na úvode ----------
  await s.goto(URL + 'sprava/');
  if (await nieciCaka()) { await s.goto(URL + 'sprava/index.php?s=nahlad'); await tuk('button:has-text("Zahodiť zmenu")'); await s.waitForSelector('.domov'); }
  // veľká fotka hore na Službách z telefónu: Ďalšie stránky → Vrch stránok → Služby
  await s.goto(URL + 'sprava/index.php?s=dalsie');
  await tuk('a.riadok:has-text("Vrch stránok")');
  await s.waitForSelector('h1:text-is("Vrch stránok")');
  t('Vrch stránok: zoznam 10 hlavných stránok', (await s.locator('ul.zoznam li a.riadok').count()) === 10, String(await s.locator('ul.zoznam li a.riadok').count()));
  await obrazovka('vrch-stranok');
  await tuk('a.riadok:has-text("Služby")');
  await s.waitForSelector('h1:has-text("Vrch stránky Služby")');
  t('vrch stránky Služby: fotka z telefónu sa pripraví', (await vyberFotky(s.locator('.nahrat[data-pole=hlava_foto]'), `${VST}/foto-2.jpg`)) === 1);
  await obrazovka('vrch-stranky-sluzby');
  await tuk('.dole.par button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('vrch stránky Služby: náhľad povie inú veľkú fotku a jednu stránku (Služby)', nb(await s.locator('.zmeny').innerText()).includes('Vrch stránky Služby: iná veľká fotka') && nb(await s.locator('main').innerText()).includes('Zmení sa 1 stránka'), nb(await s.locator('main').innerText()).slice(0, 400));
  await zverejni('vrch-sluzby');
  { const x = (await verejna('sluzby.html')).text;
    t('vrch stránky Služby na webe: nahratá fotka so srcset (img/s/)', /<section class="page-head has-img">[^]*?srcset="img\/s\/[^"]+ \d+w/.test(x.split('<!--/s:hlava-stranky-->')[0])); }
  // fotka hore pre Časté otázky (doteraz bez fotky)
  await s.goto(URL + 'sprava/index.php?s=hlava&p=caste-otazky');
  await vyberFotky(s.locator('.nahrat[data-pole=hlava_foto]'), `${VST}/foto-3.jpg`);
  await tuk('.dole.par button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  await zverejni('vrch-caste');
  t('Časté otázky dostali veľkú fotku hore (has-img)', (await verejna('caste-otazky.html')).text.includes('<section class="page-head has-img">'));
  // album: premenovanie
  await s.goto(URL + 'sprava/index.php?s=galeria');
  await obrazovka('galeria-albumy');
  await tuk('a.riadok:has-text("Výstava Agrokomplex 2011")');
  await s.waitForSelector('h1:has-text("Album Výstava Agrokomplex 2011")');
  await obrazovka('album');
  await pis('input[name=nadpis]', 'Agrokomplex Nitra 2011');
  await tuk('form:has(input[name=nadpis]) button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('album premenovaný: náhľad to povie', nb(await s.locator('.zmeny').innerText()).includes('Galéria: album „Výstava Agrokomplex 2011“ sa volá „Agrokomplex Nitra 2011“'), nb(await s.locator('.zmeny').innerText()).slice(0, 300));
  await zverejni('album-nazov');
  t('album premenovaný na webe (nadpis aj popisky fotiek)', (await verejna('galeria/index.html')).text.includes('<span>Agrokomplex Nitra 2011</span>'));
  // nový album s tromi fotkami
  await s.goto(URL + 'sprava/index.php?s=galeria');
  await tuk('details.nova-tabulka > summary:has-text("Nový album")');
  await pis('input[name=nadpis]', 'Výstava Stavebné dni 2027');
  await tuk('button:has-text("Vytvoriť album")');
  await s.waitForSelector('h1:has-text("Album Výstava Stavebné dni 2027")');
  t('nový album: po vytvorení obrazovka albumu, tri fotky naraz', (await vyberFotky(s.locator('.nahrat[data-pole=foto]'), [`${VST}/foto-1.jpg`, `${VST}/foto-2.jpg`, `${VST}/foto-3.jpg`])) === 3);
  await tuk('form.nove-fotky button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  t('nový album: náhľad povie nový album', nb(await s.locator('.zmeny').innerText()).includes('Galéria: nový album „Výstava Stavebné dni 2027“'), nb(await s.locator('.zmeny').innerText()).slice(0, 300));
  await zverejni('album-novy');
  t('nový album na webe s 3 fotografiami', (await verejna('galeria/index.html')).text.includes('<span>Výstava Stavebné dni 2027</span></span><small>3 fotografie</small>'));
  // vizitka vymenená v Galérii: zmení sa päta každej stránky
  await s.goto(URL + 'sprava/index.php?s=galeria');
  await tukS(s.locator('a.nahlad-fotky[href*="foto=vizitka"]'));
  await s.waitForSelector('h1:has-text("Fotka")');
  await s.locator('form.vymenit input[type=file]').setInputFiles(`${VST}/foto-4.jpg`); tuknutia++;
  await s.waitForSelector('.hlaska.ok', { timeout: 60000 });
  await tukNahlad();
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  { const m = nb(await s.locator('main').innerText()), n = +((m.match(/Zmení sa (\d+) stránok/) || [0, 0])[1]);
    t('vizitka vymenená: Zmení sa 77 stránok (päta každej stránky)', n >= 77, (m.match(/Zmen[íi]a? sa \d+ strán\S*/) || [''])[0]); }
  await zverejni('vizitka');
  t('vizitka na webe: v päte nová fotka namiesto pôvodnej', (await vizitkyVPate()) === 0 && /<!--s:pata-grafika--><div class="wrap f-viz">[^]*?img\/s\//.test((await verejna('kontakt.html')).text));
  // služby na úvode rovnako ako na stránke Služby
  await s.goto(URL + 'sprava/index.php?s=texty');
  await tukS(s.locator('input[name=uvod_ako_sluzby]'));
  await tuk('.dole.par button[name=po][value=nahlad]');
  await s.waitForSelector('h1:has-text("Náhľad zmeny")', { timeout: 60000 });
  await zverejni('uvod-sluzby');
  { const ix = (await verejna('index.html')).text, sl = (await verejna('sluzby.html')).text;
    const h3 = [...ix.matchAll(/<article class="srv"><i>\d+<\/i><div><h3>([^<]+)<\/h3>/g)].map((m) => m[1]);
    t('karty na úvode = služby zo stránky Služby', h3.length >= 3 && h3.every((x) => sl.includes(x)), h3.join(' | ')); }
  await s.goto(URL + 'sprava/index.php?s=fotky-stranok');
  await obrazovka('fotky-na-strankach');

  // ---------- 9. ostatné obrazovky ----------
  for (const [odkaz, meno] of [['Nastavenia', 'nastavenia'], ['Pomoc', 'pomoc']]) {
    await dom(odkaz); await obrazovka(meno);
  }
  // záloha pre programátora: obrazovka sľubuje ten druh súboru, aký sa naozaj stiahne (ZIP, bez rozšírenia zip na serveri TAR)
  await s.goto(URL + 'sprava/index.php?s=nastavenia');
  { const fz = s.locator('form:has(input[name=a][value=export])');
    await fz.locator('input[name=heslo]').fill(HESLO);
    const [dl] = await Promise.all([s.waitForEvent('download', { timeout: 60000 }), fz.locator('button[type=submit]').click()]);
    const meno = dl.suggestedFilename(), druh = (meno.match(/\.(zip|tar)$/) || ['', ''])[1].toUpperCase();
    t('záloha: stiahne sa súbor a obrazovka hovorí jeho druh', /^richtarik-obsah-\d{4}-\d{2}-\d{2}-r\d+\.(zip|tar)$/.test(meno) && (await s.locator('main').innerText()).includes(`Súbor ${druh} s údajmi webu`), meno); }
  await s.goto(URL + 'sprava/index.php?s=kontrola'); await obrazovka('kontrola');
  t('kontrola servera: žiadna povinná chyba', (await s.locator('.body li.chyba').count()) === 0, (await s.locator('.body li.chyba').allInnerTexts()).join(' | '));
  // web = údaje aj na webe nahratom s koncami riadkov CRLF; skúška nahradenia stránky nenechá na webe dočasný súbor
  t('kontrola servera: web zodpovedá uloženým údajom', (await s.locator('.body li.ok:has-text("Web zodpovedá uloženým údajom")').count()) === 1, (await s.locator('.body li:has-text("Web zodpovedá")').allInnerTexts()).join(' | ').slice(0, 200));
  { const www = DATA.replace(/\/+$/, '').replace(/[^/]+$/, 'www'), zv = fs.existsSync(www) ? fs.readdirSync(www).filter((f) => /\.tmp-|^\.sprava-test-/.test(f)) : ['?'];
    t('kontrola servera: zápis do súborov webu v poriadku, stránka 404 ostala a nezostal dočasný súbor', (await s.locator('.body li.ok:has-text("Zápis do súborov webu")').count()) === 1 && (await verejna('404.html')).kod === 200 && zv.length === 0, zv.join(' ')); }
  t('kontrola servera: ukáže verziu správy (commit z balíka)', /Verzia správy: (?!neznáma)\S+/.test(await s.locator('main').innerText()), ((await s.locator('main').innerText()).match(/Verzia správy: \S+/) || [''])[0]);
  // neúplne nahratá správa (R3-1): jeden súbor jadra iný než v balíku → správa nič nespustí, povie čo urobiť, web sa nezmení
  if (fs.existsSync(`${WWW}/sprava/jadro/Ulozisko.php`)) {
    const f = `${WWW}/sprava/jadro/Ulozisko.php`, povodny = fs.readFileSync(f), web0 = (await verejna('sluzby.html')).text;
    fs.writeFileSync(f, Buffer.concat([povodny, Buffer.from('\n// staršia verzia\n')]));
    const r = await s.request.get(URL + 'sprava/index.php?s=kontrola'), txt = await r.text();
    fs.writeFileSync(f, povodny);
    t('neúplne nahratá správa: 503 s vetou, čo urobiť; web sa nezmenil', r.status() === 503 && txt.includes('Správa sa práve aktualizuje alebo sa nenahrala celá') && !ZAKAZANE.test(txt)
      && (await verejna('sluzby.html')).text === web0, `${r.status()} ${txt.replace(/<[^>]+>/g, ' ').slice(0, 120)}`);
    const r2 = await s.request.get(URL + 'sprava/index.php?s=kontrola');
    t('neúplne nahratá správa: po nahratí celej správy funguje znova', r2.status() === 200 && (await r2.text()).includes('Kontrola servera'));
  }

  // ---------- 10. odhlásenie ----------
  await odhlas();
  await s.waitForSelector('input[name=heslo]');
  const po = await s.request.get(URL + 'sprava/index.php?s=akcie');
  t('po odhlásení správa nedostupná', (await po.text()).includes('<h1>Prihlásenie</h1>'));
  t('bez chýb v konzole', konzola.length === 0, konzola.slice(0, 3).join(' | '));
} catch (e) {
  t('priebeh testu', false, String(e).slice(0, 300));
  await s.screenshot({ path: `${SNIMKY}/${PREFIX}-chyba.png`, fullPage: true }).catch(() => {});
}
await prehliadac.close();
fs.writeFileSync(`${SNIMKY}/${PREFIX}-vysledky.txt`, vysledky.join('\n') + `\n\nSpolu: ${ok} ok, ${zle} zlých\n`);
console.log(`\n${W}×${H}: ${ok} ok, ${zle} zlých`);
process.exit(zle ? 1 : 0);
