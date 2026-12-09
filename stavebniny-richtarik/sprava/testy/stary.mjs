// Web so staršou správou tak, ako ho nechal majiteľ: prvé nastavenie, prihlásenie a pár jeho úprav – robí ich STARŠIA
// správa (balík staršieho commitu, sprava/testy/predchodca.sh) v Chromiu (Playwright) proti php -S na KÓPII webu.
// Potom sa cez ňu nahrá nová správa a testy pokračujú na webe, aký naozaj je na hostingu (e2e.sh START=oprava3,
// počítanie úloh ulohy.mjs, suché behy).
//   node sprava/testy/stary.mjs <url koreňa> <priečinok údajov> <vstupy> <súbor na heslo> [<úpravy>]
// Účet je Mário, heslo sa zapíše do súboru. Úpravy (zoznam oddelený čiarkou; predvolene žiadne):
//   novinka   nová novinka „Plotové tvárnice Premac“ s textom, fotkou a cenníkom (3 riadky)      [správa od opravy 3]
//             (iný názov, popis aj ceny než v úlohách ulohy.mjs a v scenári e2e.mjs: dve novinky s rovnakým názvom
//             správa nezverejní)
//   faq       iná odpoveď na prvú častú otázku                                                    [správa od opravy 3]
//   cena      cena prvého riadka cenníka v novinke Dekoračné kamene                               [správa od opravy 3]
//   schiedel  leták Schiedel v katalógu nahradený nahratou fotkou                                 [správa od opravy 3]
//   hodiny    sobota do 12:30                                                                     [každá správa]
//   akcia     cena v 3. riadku akcie Krytina Blachotrapez                                         [každá správa]
//   mobil     mobil 0905 622 224                                                                  [každá správa]
// Každá úprava sa zverejní zvlášť (vlastný záznam Histórie). Chyba = kód 1.
import { createRequire } from 'module';
import fs from 'fs';
import path from 'path';
const require = createRequire('/opt/node22/lib/node_modules/');
const { chromium } = require('playwright');

const [URL, DATA, VST, HESLO_SUBOR, UPRAVY = ''] = process.argv.slice(2);
if (!/^http:\/\/127\.0\.0\.1:\d+\/$/.test(URL || '') || !DATA || !HESLO_SUBOR) { console.error('Použitie: node stary.mjs http://127.0.0.1:<port>/ <priečinok údajov> <vstupy> <súbor na heslo> [úpravy]'); process.exit(2); }
const HESLO = 'tri-slova-' + Math.random().toString(36).slice(2, 10);
const F = (f) => path.join(VST, f);
const prehliadac = await chromium.launch();
const kontext = await prehliadac.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'sk-SK' });
const s = await kontext.newPage();
s.on('dialog', (d) => d.accept());
const q = (x) => URL + 'sprava/index.php' + (x ? '?' + x : '');
const klik = async (loc) => { await Promise.all([s.waitForNavigation({ waitUntil: 'load', timeout: 60000 }), (typeof loc === 'string' ? s.locator(loc) : loc).first().click()]); };
// (staršia správa: „Pozrieť náhľad“; nová správa od opravy 4: „Pozrieť a zverejniť“ v lište dole)
const nahlad = async () => { await klik('.dole button:has-text("Pozrieť náhľad"), .dole button[name=po][value=nahlad]'); };
async function zverejni(co) {
  if (!(await s.locator('button:has-text("Zverejniť na webe")').count())) throw new Error(`${co}: náhľad nemá tlačidlo Zverejniť – ${(await s.locator('.hlaska').allInnerTexts()).join(' ').slice(0, 300)}`);
  if (await s.locator('.hlaska.chyba').count()) throw new Error(`${co}: náhľad hlási chybu – ${(await s.locator('.hlaska.chyba').first().innerText()).slice(0, 300)}`);
  await klik('button:has-text("Zverejniť na webe")');
  if (!(await s.locator('main').innerText()).includes('Zmena je na webe')) throw new Error(`${co}: zverejnenie sa nepodarilo`);
  console.log('  úprava zverejnená:', co);
}

const UPRAVA = {
  async novinka() {
    await s.goto(q('s=novinka&id=nova'));
    await s.fill('input[name=nazov]', 'Plotové tvárnice Premac');
    await s.fill('textarea[name=popis]', 'Nové plotové tvárnice v troch farbách máme priamo na sklade v Nitre, aj s dovozom.');
    await s.fill('textarea[name=text]', 'Tvárnice máme na sklade v troch farbách.\n\nPri väčšom odbere vám pripravíme cenovú ponuku.');
    await s.setInputFiles('input[name=foto]', F('foto-3.jpg')); await s.waitForTimeout(1500);
    await nahlad();
    await klik('a:has-text("Upraviť ďalej")');
    await klik(s.locator('.pridat button', { hasText: 'Cenník' }));
    await s.fill('input[name=nadpis]', 'Cenník tvárnic');
    const riadky = [['Tvárnica štiepaná sivá', 'výška 20 cm', '2,95 €/ks'], ['Tvárnica štiepaná piesková', 'výška 20 cm', '3,45 €/ks'], ['Strieška na plot', 'dĺžka 50 cm', '4,85 €/ks']];
    for (let i = 0; i < riadky.length; i++) {
      if ((await s.locator('input[name$="[nazov]"]').count()) <= i) { await s.locator('button', { hasText: '+ Ďalší riadok' }).first().click(); await s.waitForTimeout(200); }
      await s.locator('input[name$="[nazov]"]').nth(i).fill(riadky[i][0]);
      await s.locator('input[name$="[pozn]"]').nth(i).fill(riadky[i][1]);
      await s.locator('input[name$="[cena]"]').nth(i).fill(riadky[i][2]);
    }
    await klik('.dole button:has-text("Uložiť")');
    await nahlad();
    await zverejni('nová novinka Plotové tvárnice Premac s cenníkom');
  },
  async faq() {
    await s.goto(q('s=caste'));
    await klik(s.locator('a.riadok').first());
    const pole = s.locator('textarea[name=odpoved]');
    await pole.fill((await pole.inputValue()).replace(/\s*$/, '') + ' Radi poradíme aj osobne v predajni.');
    await klik('.dole button:has-text("Uložiť")');
    await s.goto(q('s=nahlad'));
    await zverejni('odpoveď na prvú častú otázku');
  },
  async cena() {
    await s.goto(q('s=novinka&id=dekoracne-kamene'));
    await klik(s.locator('#ceny + p + ul a.tl', { hasText: 'Upraviť' }));
    const pole = s.locator('input[name$="[cena]"]').first();
    await pole.fill((await pole.inputValue()).replace(/(\d+),(\d\d)/, (m, a, b) => `${a},${String((+b + 40) % 100).padStart(2, '0')}`));
    await klik('.dole button:has-text("Uložiť")');
    await nahlad();
    if (await s.locator('button:has-text("Nahradiť starú cenu aj tam")').count()) await klik('button:has-text("Nahradiť starú cenu aj tam")');
    await zverejni('cena v novinke Dekoračné kamene');
  },
  async schiedel() {
    await s.goto(q('s=casti'));
    await klik(s.locator('main a.riadok', { hasText: 'Komínové systémy' }));
    const zm = s.locator('input[type=checkbox][name$="[zmazat]"]').first();
    if (await zm.count()) await zm.check();
    await s.setInputFiles('input[name=foto]', F('foto-2.jpg')); await s.waitForTimeout(1500);
    await s.fill('input[name=foto_popis]', 'Leták Schiedel – jesenná akcia');
    await klik('.dole button:has-text("Uložiť")');
    if (!(await s.locator('button:has-text("Zverejniť na webe")').count())) { await s.goto(q('s=nahlad')); }
    await zverejni('leták Schiedel nahradený fotkou');
  },
  async hodiny() {
    await s.goto(q('s=hodiny'));
    await s.fill('input[name="den[6][do]"]', '12:30');
    await nahlad();
    await zverejni('otváracie hodiny: sobota do 12:30');
  },
  async akcia() {
    await s.goto(q('s=akcia&id=krytina-blachotrapez'));
    const pole = s.locator('input[name="ceny[0][r][2][cena]"]');
    await pole.fill((await pole.inputValue()).replace(/(\d+),(\d\d)/, (m, a, b) => `${a},${String((+b + 30) % 100).padStart(2, '0')}`));
    await nahlad();
    await zverejni('cena v akcii Krytina Blachotrapez');
  },
  async mobil() {
    await s.goto(q('s=kontakt'));
    await s.fill('input[name=mobil]', '0905 622 224');
    await nahlad();
    await zverejni('mobil 0905 622 224');
  },
};

try {
  // prvé nastavenie s kódom zo súboru, účet Mário
  await s.goto(URL + 'sprava/');
  if ((await s.locator('h1').innerText()) !== 'Prvé nastavenie') throw new Error('správa už má účet (čakalo sa prvé nastavenie)');
  await s.click('button:has-text("Vytvoriť overovací kód")');
  await s.waitForSelector('input[name=kod]');
  await s.fill('input[name=kod]', fs.readFileSync(`${DATA}/PRVY-KOD.txt`, 'utf8').match(/Kód: ([A-Z0-9-]+)/)[1]);
  await s.click('button:has-text("Overiť kód")');
  await s.waitForSelector('input[name=heslo2]');
  await s.fill('input[name=meno]', 'Mário'); await s.fill('input[name=heslo]', HESLO); await s.fill('input[name=heslo2]', HESLO);
  await s.click('button:has-text("Uložiť a pokračovať")');
  await s.waitForSelector('.dlazdice, .domov');   // Domov staršej správy (dlaždice) aj novej (opravy 4)
  fs.writeFileSync(HESLO_SUBOR, HESLO + '\n');
  const kontrola = await (await s.request.get(q('s=kontrola'))).text();
  console.log('staršia správa: účet Mário vytvorený;', (kontrola.match(/Verzia správy: [^<]*/) || ['verzia správy neznáma'])[0]);
  for (const u of UPRAVY.split(',').map((x) => x.trim()).filter(Boolean)) {
    if (!UPRAVA[u]) throw new Error('neznáma úprava ' + u);
    await UPRAVA[u]();
  }
  // odhlásenie: nová správa sa nahráva, keď majiteľ nič nerozpracoval a je odhlásený (návod k oprave)
  await s.goto(q(''));
  // staršia správa má Odhlásiť v hlavičke, nová (od opravy 4) vo Viac
  if (!(await s.locator('header button:has-text("Odhlásiť")').count())) await s.goto(q('s=viac'));
  await s.locator('header button:has-text("Odhlásiť"), main button:has-text("Odhlásiť")').first().click();
  await s.waitForSelector('input[name=heslo]');
} catch (e) {
  console.error('stary.mjs:', String(e && e.stack || e).slice(0, 1200));
  await prehliadac.close();
  process.exit(1);
}
await prehliadac.close();
