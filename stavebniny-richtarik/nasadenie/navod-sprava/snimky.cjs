// snimky.cjs: snímky do návodu správy pre majiteľa (navod.html). Fotí LEN na lokálnej kópii webu, nikdy na živom webe.
//
// Použitie:
//   NAVOD_HESLO=<heslo testovacieho účtu> NODE_PATH=$(npm root -g) node snimky.cjs <adresa kópie> <meno účtu> <vstupy> [<snimky>] [<záznam>]
//   <adresa kópie>  napríklad http://127.0.0.1:9873/ (iná ako 127.0.0.1 alebo localhost sa odmietne)
//   <vstupy>        palety-dlazby-sklad.jpg (fotka nad 400 kB), letak-porfix.png, letak-porfix.pdf,
//                   fotka-z-iphonu.heic (stačí hlavička súboru HEIC, prehliadač ho nevie otvoriť)
//   <snimky>        predvolene priečinok snimky/ vedľa skriptu; zapíše *.png a ramiky.js (rámiky v percentách snímky)
//   <záznam>        nepovinný priečinok, kam sa uloží text obrazoviek (na kontrolu viet v návode)
//
// Kópia webu: priečinok www so správou a s účtom <meno>, spustený ako na živom serveri Windows:
//   RS_SERVER="Microsoft-IIS/10.0" php -S 127.0.0.1:9873 -t www sprava/testy/router.php
// Správa musí mať staré stránky pripravené na úpravy (schéma údajov 2: po aktualizácii sa raz prihlásiť), inak chýbajú
// obrazovky Ceny na tejto stránke, Obsah stránky, Časté otázky, Zľavy, Doprava pri akciách a Texty pre Google.
// Skript urobí ukážkové zmeny (všetky označené slovom Ukážka), nafotí ich a na konci ich vráti v Histórii
// (Vrátiť pri prvej ukážke). Skončí chybou, ak niektorý krok nesedí s tým, čo návod opisuje.
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const [URL, MENO, VSTUPY, OUT0, ZAZNAM] = process.argv.slice(2);
const HESLO = process.env.NAVOD_HESLO || '';
if (!URL || !MENO || !VSTUPY || !HESLO) { console.error('použitie: NAVOD_HESLO=… node snimky.cjs <adresa kópie> <meno> <vstupy> [<snimky>] [<záznam>]'); process.exit(2); }
if (!/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?\/$/.test(URL)) { console.error('Snímky sa robia len na lokálnej kópii (http://127.0.0.1:port/).'); process.exit(2); }
const OUT = OUT0 || path.join(__dirname, 'snimky');
fs.mkdirSync(OUT, { recursive: true });
if (ZAZNAM) fs.mkdirSync(ZAZNAM, { recursive: true });
const V = (f) => path.join(VSTUPY, f);

const RAMIKY = {};
const UA_TELEFON = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';
const datum = (posun = 0) => new Date(Date.now() + posun * 86400000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Bratislava' });
const DNES = datum(0), VCERA = datum(-1);
const ROK = +DNES.slice(0, 4) + (DNES > `${DNES.slice(0, 4)}-12-20` ? 1 : 0);

function over(podm, veta) { if (!podm) throw new Error('NESEDÍ: ' + veta); console.log('  ok ' + veta); }

(async () => {
  // plný Chromium so slovenským prostredím: dátum 24. 12. 2026, čas 16:00 a tlačidlo „Vybrať súbor“ ako v telefóne po slovensky
  const b = await chromium.launch({ channel: 'chromium', args: ['--lang=sk'], env: { ...process.env, LANG: 'sk_SK.UTF-8', LANGUAGE: 'sk' } });
  const tel = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'sk-SK', timezoneId: 'Europe/Bratislava', userAgent: UA_TELEFON });
  const pc = await b.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, locale: 'sk-SK', timezoneId: 'Europe/Bratislava' });
  const s = await tel.newPage();
  const p = await pc.newPage();
  const chyby = [];
  for (const st of [s, p]) {
    st.on('dialog', (d) => d.accept());
    st.on('pageerror', (e) => chyby.push(String(e)));
    st.on('console', (m) => { if (m.type() === 'error') chyby.push(m.text()); });
  }

  const sprava = (q = '') => URL + 'sprava/index.php' + (q ? '?s=' + q : '');
  async function klik(l, st = s) { await Promise.all([st.waitForNavigation({ waitUntil: 'load' }), l.click()]); }
  async function text(st = s) { return (await st.locator('body').innerText()).replace(/[ \t]+/g, ' '); }
  async function zaznam(meno, st = s) { if (ZAZNAM) fs.writeFileSync(path.join(ZAZNAM, meno + '.txt'), await text(st)); }
  const tl = (t, st = s) => st.locator(`button:has-text("${t}")`).last();
  const nahladTl = (st = s) => st.locator('.dole button:has-text("Pozrieť náhľad")');

  // snímka okna (tak, ako ho vidí telefón, aj s lištami, ktoré ostávajú hore a dole); o.vyska oreže spodok, o.od vrch
  async function foto(meno, o = {}) {
    const st = o.st || s;
    const vw = st.viewportSize();
    const posun = o.posun ?? 120;
    if (o.y !== undefined) await st.evaluate((y) => window.scrollTo({ top: y === 'dole' ? document.documentElement.scrollHeight : y, behavior: 'instant' }), o.y);
    else if (o.hore) await o.hore.first().evaluate((el, pz) => window.scrollTo({ top: Math.max(0, el.getBoundingClientRect().top + window.scrollY - pz), behavior: 'instant' }), posun);
    else if (o.stred) await o.stred.first().evaluate((el) => { const r = el.getBoundingClientRect(); window.scrollTo({ top: Math.max(0, r.top + window.scrollY - (window.innerHeight - r.height) / 2), behavior: 'instant' }); });
    else await st.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    await st.evaluate(() => document.activeElement && document.activeElement.blur && document.activeElement.blur());   // bez rámika aktívneho poľa
    await st.waitForLoadState('networkidle').catch(() => {});
    await st.waitForTimeout(250);
    let y0 = o.od ?? 0, h = Math.min(o.vyska ?? vw.height, vw.height - y0);
    if (o.orez) {   // len časť okna od prvého po druhý prvok (alebo okolo jedného), s okrajom
      const [a, z] = Array.isArray(o.orez) ? o.orez : [o.orez, o.orez];
      const r = await a.first().boundingBox(), r2 = await z.first().boundingBox(), k = o.okraj ?? 40;
      y0 = o.odVrchu ? 0 : Math.max(0, Math.floor(r.y - k));
      h = Math.min(vw.height, Math.ceil(r2.y + r2.height + k)) - y0;
    }
    const x0 = o.x ?? 0, w = o.w ?? vw.width;
    const boxy = [];
    for (const l of o.ramiky || []) {
      const r = await l.first().boundingBox();
      if (!r) throw new Error(`rámik na snímke ${meno} nemá prvok`);
      boxy.push(r);
      // orez nikdy neodreže prvok s rámikom: snímka sa predĺži, najviac po spodok okna
      if (r.y + r.height + 16 > y0 + h) h = Math.min(vw.height - y0, Math.ceil(r.y + r.height + 16 - y0));
    }
    const ram = [];
    for (const r of boxy) {
      const pad = 5, x1 = Math.max(0, r.x - pad - x0), y1 = Math.max(0, r.y - pad - y0);
      const x2 = Math.min(w, r.x + r.width + pad - x0), y2 = Math.min(h, r.y + r.height + pad - y0);
      if (x2 - x1 < 8 || y2 - y1 < 8) throw new Error(`rámik na snímke ${meno} je mimo snímky`);
      ram.push([x1 / w, y1 / h, (x2 - x1) / w, (y2 - y1) / h].map((v) => +(v * 100).toFixed(2)));
    }
    await st.screenshot({ path: path.join(OUT, meno + '.png'), clip: { x: x0, y: y0, width: w, height: h } });
    RAMIKY[meno] = ram;
    console.log('snímka', meno);
  }
  const PC = { st: p, x: 360, w: 720 };   // počítač: stĺpec správy (najviac 720 px) v strede okna 1440 px

  async function prihlas(st) {
    await st.goto(sprava());
    if (await st.locator('.dlazdice').count()) return;
    await st.fill('input[name=meno]', MENO);
    await st.fill('input[name=heslo]', HESLO);
    if (st === s) await foto('01-prihlasenie', { vyska: 540, ramiky: [st.locator('button:has-text("Prihlásiť sa")')] });
    await klik(st.locator('button:has-text("Prihlásiť sa")'), st);
    over(await st.locator('.dlazdice').count() === 1, 'prihlásenie: Domov');
  }

  // ---------- 1. Prihlásenie a Domov ----------
  await prihlas(s);
  over((await text()).includes('Všetko je na webe ✓'), 'na začiatku nič nečaká na zverejnenie');
  await foto('02-domov', { vyska: 600, ramiky: [s.locator('.stav')] });
  await foto('03-domov-dole', { y: 'dole', orez: [s.locator('a.dlazdica', { hasText: 'Texty stránok' }), s.locator('a:has-text("Otvoriť web")')], okraj: 20, ramiky: [s.locator('a:has-text("Otvoriť web")')] });
  await prihlas(p);

  // ---------- 2. Text na stránke, náhľad a Zverejniť ----------
  await s.goto(sprava('texty'));
  const lede = s.locator('textarea[name=uvod_lede]');
  const ledePred = await lede.inputValue();
  await lede.fill(ledePred + ' Ukážka zmeny textu pre návod.');
  await foto('10-texty', { hore: s.locator('label.pole', { has: lede }), ramiky: [lede, nahladTl()] });
  await klik(nahladTl());
  await zaznam('11-nahlad-text');
  over((await text()).includes('Čo sa zmení'), 'náhľad textu: zoznam Čo sa zmení');
  await foto('11-nahlad', { vyska: 560, ramiky: [tl('Zverejniť na webe')] });
  await p.goto(sprava('nahlad'));
  await foto('11p-nahlad-pocitac', { ...PC, vyska: 560, ramiky: [tl('Zverejniť na webe', p)] });
  await s.goto(sprava('stranka') + '&p=index.html');
  const ukText = s.getByText('Ukážka zmeny textu pre návod.').first();
  await foto('12-nahlad-stranky', { stred: ukText, orez: ukText, okraj: 60, odVrchu: true, ramiky: [ukText] });
  await s.goto(sprava('nahlad'));
  await klik(tl('Zverejniť na webe'));
  const hotovo = await text();
  await zaznam('13-hotovo');
  over(hotovo.includes('Hotovo. Zmena je na webe.') && hotovo.includes('Kto si web nedávno pozeral, môže ešte vidieť starú stránku, kým si ju nenačíta znova.'), 'zverejnené, veta pre server Windows');
  await foto('13-hotovo', { vyska: 430, ramiky: [s.locator('.hlaska.ok')] });
  await s.goto(URL + 'index.html?v=' + Date.now());
  const webText = s.getByText('Ukážka zmeny textu pre návod.').first();
  await foto('14-web-text', { stred: webText, orez: webText, okraj: 60, ramiky: [webText] });

  // ---------- 3. Zmena ceny ----------
  await s.goto(sprava('akcie'));
  await foto('20-akcie-zoznam', { vyska: 520, ramiky: [s.locator('a:has-text("+ Pridať akciu")')] });
  const cement = s.locator('a.riadok', { hasText: 'Cement 325 R a 425 R' });
  await foto('21-akcie-cement', { stred: cement, orez: cement, okraj: 230, ramiky: [cement] });
  await klik(cement);
  const cena = s.locator('input[name="ceny[0][r][0][cena]"]');
  over(await cena.inputValue() === '4,42 €/vrece', 'cena cementu pred ukážkou 4,42 €/vrece');
  await cena.fill('4,59 €/vrece');
  await foto('22-cena', { vyska: 600, hore: s.locator('h2:has-text("4. Ceny")'), ramiky: [cena] });
  await p.goto(s.url());
  await p.locator('input[name="ceny[0][r][0][cena]"]').fill('4,59 €/vrece');
  await foto('22p-cena-pocitac', { ...PC, vyska: 480, hore: p.locator('h2:has-text("4. Ceny")'), posun: 70, ramiky: [p.locator('input[name="ceny[0][r][0][cena]"]')] });
  await klik(nahladTl());
  await zaznam('23-nahlad-cena');
  const nahr = tl('Nahradiť starú cenu novou všade');
  over(await nahr.count() === 1, 'náhľad ponúka nahradiť starú cenu v textoch');
  await foto('23-nahlad-cena', { vyska: 600, hore: s.locator('.hlaska.var', { hasText: 'Cena na fotke' }), posun: 130, ramiky: [nahr] });
  await klik(nahr);
  await zaznam('24-nahlad-nahradene');
  over((await text()).includes('Stará cena je nahradená novou'), 'stará cena nahradená v textoch');
  await foto('24-nahlad-nahradene', { vyska: 560, ramiky: [tl('Zverejniť na webe')] });
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'nová cena zverejnená');
  await s.goto(URL + 'akcie/cement-325-r.html?v=' + Date.now());
  const bunka = s.locator('td', { hasText: '4,59' }).first();
  const tab = s.locator('table', { has: bunka });
  await foto('25-web-cena', { stred: tab, orez: tab, okraj: 70, ramiky: [bunka] });

  // ---------- 4. Nová akcia, Platí do, skryť ----------
  await s.goto(sprava('akcie'));
  await klik(s.locator('a:has-text("+ Pridať akciu")'));
  await s.fill('input[name=nazov]', 'Ukážka: Porfix tvárnice');
  await s.fill('textarea[name=karta]', 'Ukážka pre návod. Tvárnice Porfix za akciovú cenu, ceny sú s DPH. Táto akcia na vašom webe nie je.');
  await foto('31-nova-akcia', { vyska: 770, hore: s.locator('h2:has-text("1. Názov")'), ramiky: [s.locator('input[name=nazov]'), s.locator('.cipy')] });
  await foto('31b-nova-akcia-text', { vyska: 440, hore: s.locator('h2:has-text("2. Text akcie")'), ramiky: [s.locator('textarea[name=karta]')] });
  await s.setInputFiles('input[name=letak_foto]', V('letak-porfix.png'));
  await foto('32-nova-akcia-letak', { vyska: 450, hore: s.locator('h2:has-text("3. Leták")'), ramiky: [s.locator('input[name=letak_foto]')] });
  await s.fill('input[name="ceny[0][nadpis]"]', 'Ukážka: tvárnice Porfix');
  await s.fill('input[name="ceny[0][r][0][polozka]"]', 'Porfix P2-440, hrúbka 25 cm');
  await s.fill('input[name="ceny[0][r][0][cena]"]', '12,34 €/ks');
  await s.locator('[data-pridaj-riadok]').first().click();
  await foto('33-nova-akcia-ceny', { vyska: 740, hore: s.locator('h2:has-text("4. Ceny")'), ramiky: [s.locator('.cena-riadok').first(), s.locator('[data-pridaj-riadok]')] });
  await foto('34-nova-akcia-kde', { vyska: 560, hore: s.locator('h2:has-text("5. Kde sa zobrazí")'), ramiky: [s.locator('label.prepinac', { has: s.locator('input[name=na_uvode]') })] });
  await klik(nahladTl());
  await zaznam('35-nahlad-nova-akcia');
  over(/Zmen[ií] sa \d+ str[aá]n[a-z]* \(1 nová\)/.test(await text()), 'náhľad novej akcie: 1 nová stránka');
  await foto('35-nahlad-nova-akcia', { vyska: 560, ramiky: [tl('Zverejniť na webe')] });
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'nová akcia zverejnená');
  await s.goto(URL + 'akcie/index.html?v=' + Date.now());
  const karta = s.locator('a, article, li', { hasText: 'Ukážka: Porfix tvárnice' }).last();
  await foto('36-web-akcie', { stred: karta, orez: karta, okraj: 40, ramiky: [karta] });
  // Platí do: na webe veta „Akcia platí do …“ (stránka akcie a karta na Akciách), zverejňuje sa ako iné zmeny
  await s.goto(sprava('akcie'));
  await klik(s.locator('a.riadok', { hasText: 'Ukážka: Porfix tvárnice' }));
  const ukazkaUrl = s.url();
  await s.fill('input[name=plati_do]', VCERA);
  await foto('37-plati-do', { stred: s.locator('input[name=plati_do]'), orez: s.locator('label.pole', { has: s.locator('input[name=plati_do]') }), okraj: 150, ramiky: [s.locator('label.pole', { has: s.locator('input[name=plati_do]') })] });
  await klik(nahladTl());
  await zaznam('38-nahlad-plati-do');
  const zverPlati = tl('Zverejniť na webe');
  over(await zverPlati.count() === 1 && /platí do \d/.test(await text()), 'Platí do: náhľad ukáže dátum a Zverejniť na webe');
  await foto('38-nahlad-plati-do', { vyska: 560, ramiky: [s.locator('ul.zmeny'), zverPlati] });
  await klik(zverPlati);
  await zaznam('39-domov-plati-do');
  const upoz = s.locator('.hlaska.var', { hasText: 'mala platiť do' });
  over(await upoz.count() === 1, 'Domov pripomína akciu po dátume Platí do');
  await foto('39-domov-plati-do', { vyska: 520, ramiky: [upoz.locator('a:has-text("Otvoriť a skryť")')] });
  await s.goto(sprava('akcie'));
  const ukRiadok = s.locator('li', { has: s.locator('a.riadok', { hasText: 'Ukážka: Porfix tvárnice' }) });
  await foto('39b-akcie-platila', { stred: ukRiadok, orez: ukRiadok, okraj: 150, ramiky: [ukRiadok.locator('.znak.cerveny')] });
  await s.goto(ukazkaUrl);
  const skryt = tl('Skryť akciu z webu');
  await foto('40-skryt', { y: 'dole', orez: skryt, okraj: 220, ramiky: [skryt] });
  await klik(skryt);
  await zaznam('41-nahlad-skryt');
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'akcia skrytá a zverejnené');
  await s.goto(sprava('akcie'));
  await foto('42-akcie-skryta', { stred: ukRiadok, orez: ukRiadok, okraj: 220, ramiky: [ukRiadok.locator('.znak.sivy')] });

  // ---------- 5. Otváracie hodiny a oznam ----------
  await s.goto(sprava('hodiny'));
  const sobota = s.locator('fieldset.den', { hasText: 'Sobota' });
  await s.fill('input[name="den[6][do]"]', '11:00');
  await foto('50-hodiny', { stred: sobota, orez: sobota, okraj: 120, ramiky: [s.locator('label.cas', { has: s.locator('input[name="den[6][do]"]') })] });
  await foto('50-hodiny-hore', { vyska: 500, ramiky: [s.locator('.teraz')] });
  await klik(nahladTl());
  await zaznam('51-nahlad-hodiny');
  await foto('51-nahlad-hodiny', { vyska: 640 });
  await klik(tl('Zahodiť zmenu'));
  const zah = await text();
  await zaznam('52-zahodene');
  over(zah.includes('Rozpracovaná zmena je zahodená.') && zah.includes('Všetko je na webe ✓'), 'zmena hodín zahodená');
  await foto('52-zahodene', { vyska: 380, ramiky: [s.locator('.hlaska.ok')] });
  await s.goto(sprava('hodiny'));
  const fv = s.locator('form.vynimka');
  await fv.locator('input[name=od]').fill(`${ROK}-12-24`);
  await fv.locator('input[name=do]').fill(`${ROK}-12-26`);
  await fv.locator('input[name=druh][value=zatvorene]').check();
  await fv.locator('input[name=nazov]').fill('Ukážka: Vianoce');
  await foto('53-oznam', { hore: s.locator('h2:has-text("Sviatok, dovolenka")'), posun: 110, ramiky: [fv.locator('.dva-stlpce').first(), fv.locator('input[name=nazov]'), fv.locator('button:has-text("Pridať oznam a pozrieť náhľad")')] });
  await klik(fv.locator('button:has-text("Pridať oznam a pozrieť náhľad")'));
  await zaznam('54-nahlad-oznam');
  const pocet = (await text()).match(/Zmen[ií] sa (\d+) str[aá]n/);
  over(pocet && +pocet[1] > 20, `oznam mení veľa stránok (${pocet ? pocet[1] : '?'}), lebo je v päte`);
  await foto('54-nahlad-oznam', { vyska: 560, stred: s.locator('p', { hasText: /Zmen[ií] sa \d+ str/ }), ramiky: [s.locator('p', { hasText: /Zmen[ií] sa \d+ str/ }), tl('Zverejniť na webe')] });
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'oznam zverejnený');
  await s.goto(URL + 'kontakt.html?v=' + Date.now());
  const oznamWeb = s.locator('main p, main b', { hasText: 'Ukážka: Vianoce' }).first();
  await foto('55-web-oznam', { stred: oznamWeb, orez: oznamWeb, okraj: 200, ramiky: [oznamWeb] });
  const pata = s.locator('footer', { hasText: 'Ukážka: Vianoce' }).locator('p', { hasText: 'Ukážka: Vianoce' }).first();
  await foto('55b-web-oznam-pata', { stred: pata, orez: pata, okraj: 160, ramiky: [pata] });
  await s.goto(sprava('hodiny'));
  const oznamRiadok = s.locator('ul.zoznam li', { hasText: 'Ukážka: Vianoce' });
  await foto('56-oznam-odstranit', { stred: oznamRiadok, orez: oznamRiadok, okraj: 160, ramiky: [oznamRiadok.locator('button:has-text("Odstrániť")')] });

  // ---------- 6. Fotky v galérii ----------
  await s.goto(sprava('galeria'));
  let fg = s.locator('form.nova-fotka').first();
  await fg.locator('input[name=foto]').setInputFiles(V('fotka-z-iphonu.heic'));
  const zle = fg.locator('small.zle');
  await zle.waitFor();
  over((await zle.innerText()).includes('vo formáte HEIC'), 'fotka HEIC: veta pri poli');
  if (ZAZNAM) fs.writeFileSync(path.join(ZAZNAM, '61-heic.txt'), await zle.innerText());
  await foto('61-heic', { stred: fg, orez: fg, okraj: 30, ramiky: [zle] });
  await s.goto(sprava('galeria'));
  fg = s.locator('form.nova-fotka').first();
  await fg.locator('input[name=foto]').setInputFiles(V('palety-dlazby-sklad.jpg'));
  await s.waitForFunction(() => [...document.querySelectorAll('form.nova-fotka small')].some((x) => /Fotka je pripravená/.test(x.textContent)));
  await fg.locator('input[name=popis]').fill('Ukážka: palety dlažby v sklade');
  await foto('60-galeria-pridat', { vyska: 540, hore: s.locator('main h2').first(), posun: 110, ramiky: [fg.locator('label.subor'), fg.locator('input[name=popis]'), fg.locator('button')] });
  await klik(fg.locator('button:has-text("Pridať fotku a pozrieť náhľad")'));
  await zaznam('62-nahlad-fotka');
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'nová fotka zverejnená');
  await s.goto(URL + 'galeria/index.html?v=' + Date.now());
  const fotoWeb = s.locator('img[alt="Ukážka: palety dlažby v sklade"]').first();
  await fotoWeb.scrollIntoViewIfNeeded();
  await foto('63-web-galeria', { stred: fotoWeb, orez: fotoWeb, okraj: 60, ramiky: [fotoWeb] });
  await s.goto(sprava('galeria'));
  const det = s.locator('details.foto-uprava', { hasText: 'Ukážka: palety dlažby' });
  await det.locator('summary').click();
  await foto('64-fotka-uprava', { vyska: 660, hore: s.locator('li', { has: det }), posun: 110, ramiky: [det.locator('button:has-text("Uložiť popis")'), det.locator('label.subor'), det.locator('.posun')] });
  await foto('65-galeria-letaky', { vyska: 520, hore: s.locator('h2:has-text("Letáky a bannery")'), posun: 110 });

  // ---------- 7. Leták v PDF ----------
  await s.goto(sprava('cennik'));
  await foto('70-cennik', { vyska: 700 });
  const fl = s.locator('form', { has: s.locator('input[name=letak_pdf]') });
  await fl.locator('input[name=letak_pdf]').setInputFiles(V('letak-porfix.pdf'));
  await fl.locator('input[name=text]').fill('Ukážka: leták Porfix');
  await foto('71-letak', { vyska: 600, hore: s.locator('h2:has-text("Letáky na stránke Akcie")'), posun: 110, ramiky: [fl.locator('label.subor'), fl.locator('input[name=text]'), fl.locator('button')] });
  await klik(fl.locator('button:has-text("Pridať leták a pozrieť náhľad")'));
  await zaznam('72-nahlad-letak');
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'leták zverejnený');
  await s.goto(URL + 'akcie/index.html?v=' + Date.now());
  const letWeb = s.locator('a', { hasText: 'Ukážka: leták Porfix' }).first();
  await foto('73-web-letak', { stred: letWeb, orez: letWeb, okraj: 160, ramiky: [letWeb] });

  // ---------- 8. Novinky a telefón (len obrazovky, nič sa nemení) ----------
  await s.goto(sprava('novinky'));
  await foto('80-novinky', { vyska: 600, ramiky: [s.locator('a:has-text("+ Pridať novinku")')] });
  await klik(s.locator('a:has-text("+ Pridať novinku")'));
  await foto('81-novinka-nova', { vyska: 600 });

  // ---------- 8a. Cena v novinke (Dekoračné kamene, kamenná kôra: 8,95 € → Ukážka 9,40 €) ----------
  await s.goto(sprava('novinky'));
  await klik(s.locator('a.riadok', { hasText: 'Dekoračné kamene' }));
  const cenyRiadok = s.locator('#ceny + p + ul.bloky li').first();
  over((await cenyRiadok.innerText()).includes('5 položiek'), 'novinka Dekoračné kamene: Ceny na tejto stránke');
  await foto('100-novinka-ceny', { hore: s.locator('h2#ceny'), posun: 150, vyska: 560, ramiky: [cenyRiadok.locator('a.tl:has-text("Upraviť")')] });
  await klik(cenyRiadok.locator('a.tl:has-text("Upraviť")'));
  const cenaKamene = s.locator('input[name="r[r3][cena]"]');
  over((await cenaKamene.inputValue()).replace(/\u00a0/g, ' ') === '8,95 €' && (await s.locator('input[name="r[r4][cena]"]').inputValue()).replace(/\u00a0/g, ' ') === '8,95 €', 'cenník kameňov: kamenná kôra 8,95 €');
  await cenaKamene.fill('9,40 €');
  await s.locator('input[name="r[r4][cena]"]').fill('9,40 €');
  await foto('101-cennik-novinky', { hore: s.locator('input[name="r[r3][nazov]"]'), posun: 160, vyska: 540, ramiky: [cenaKamene] });
  await klik(s.locator('.dole button:has-text("Uložiť")'));
  over((await text()).includes('Uložené do rozpracovanej zmeny'), 'cenník kameňov uložený do rozpracovanej zmeny');
  await klik(nahladTl());
  await zaznam('102-nahlad-novinka');
  const nahrNov = tl('Nahradiť starú cenu aj tam');
  over((await text()).replace(/\u00a0/g, ' ').includes('8,95 € → 9,40 €') && await nahrNov.count() === 1, 'náhľad novinky: stará a nová cena, Nahradiť starú cenu aj tam');
  await foto('102-nahlad-novinka', { vyska: 600, hore: s.locator('.hlaska.var', { has: nahrNov }), posun: 130, ramiky: [nahrNov] });
  await klik(nahrNov);
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'nová cena v novinke zverejnená');
  await s.goto(URL + 'novinky/dekoracne-kamene.html?v=' + Date.now());
  const cenaWeb = s.locator('article.cen', { hasText: '9,40' }).first();
  await foto('103-web-novinka', { stred: cenaWeb, orez: s.locator('div.cennik'), okraj: 50, ramiky: [cenaWeb.locator('strong')] });

  // ---------- 8b. Obsah novinky (len obrazovky, nič sa nemení) ----------
  await s.goto(sprava('novinky'));
  await klik(s.locator('a.riadok', { hasText: 'Delap' }));
  const obsahH = s.locator('h2#obsah-stranky');
  const prvaCast = s.locator('#obsah-stranky + p + ul.bloky li').first();
  await foto('110-obsah-stranky', { hore: obsahH, posun: 110, vyska: 560, ramiky: [prvaCast.locator('a.riadok'), prvaCast.locator('.posun')] });
  await foto('111-pridat', { stred: s.locator('.pridat'), orez: s.locator('.pridat'), okraj: 90, ramiky: [s.locator('.pridat')] });
  const textCast = s.locator('#obsah-stranky + p + ul.bloky li', { has: s.locator('b:text-is("Text")') }).first();
  await klik(textCast.locator('a.riadok'));
  over(await s.locator('main textarea').first().inputValue() !== '', 'časť Text: obrazovka s textom');
  await foto('112-blok-text', { vyska: 560, ramiky: [s.locator('main textarea').first()] });

  // ---------- 8c. Časté otázky ----------
  await s.goto(sprava('caste'));
  const otazka = s.locator('a.riadok', { hasText: 'Aký je váš e-mail?' });
  await foto('120-caste', { vyska: 560, ramiky: [s.locator('a:has-text("+ Pridať otázku")'), s.locator('a.riadok').first()] });
  await klik(otazka);
  const odp = s.locator('textarea#odpoved');
  await odp.fill((await odp.inputValue()) + ' Ukážka zmeny odpovede pre návod.');
  await foto('121-otazka', { hore: s.locator('label.pole', { has: odp }), posun: 130, vyska: 600, ramiky: [odp, s.locator('.cipy.vloz')] });
  await klik(s.locator('.dole button:has-text("Uložiť")'));
  await s.goto(sprava('nahlad'));
  await zaznam('122-nahlad-caste');
  over((await text()).includes('Aký je váš e-mail?'), 'náhľad odpovede: Čo sa zmení');
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'nová odpoveď zverejnená');

  // ---------- 8d. Zľavy so zákazníckou kartou (Ukážka: 6 % v hotovosti) ----------
  await s.goto(sprava('cennik'));
  const fz = s.locator('form', { has: s.locator('input[name=hotovost]') });
  const hot = fz.locator('input[name=hotovost]');
  over(await hot.inputValue() === '5', 'zľava v hotovosti pred ukážkou 5 %');
  await hot.fill('6');
  await foto('130-zlavy', { hore: s.locator('h2#zlavy'), posun: 110, vyska: 560, ramiky: [hot, fz.locator('input[name=karta]')] });
  await klik(fz.locator('button:has-text("Pozrieť náhľad")'));
  await zaznam('131-nahlad-zlavy');
  const nahrPerc = tl('Nahradiť staré percento aj tam');
  if (await nahrPerc.count()) {
    await foto('131-nahlad-zlavy', { vyska: 600, hore: s.locator('.hlaska.var', { has: nahrPerc }), posun: 130, ramiky: [nahrPerc] });
    await klik(nahrPerc);
  } else await foto('131-nahlad-zlavy', { vyska: 600, ramiky: [tl('Zverejniť na webe')] });
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'nové percento zverejnené');

  // ---------- 8e. Doprava pri akciách ----------
  await s.goto(sprava('texty'));
  await klik(s.locator('a:has-text("Upraviť dopravu pri akciách")'));
  const dopr = s.locator('textarea[name="c[r0][text]"]');
  await dopr.fill((await dopr.inputValue()) + ' Ukážka pre návod.');
  await foto('140-doprava', { hore: s.locator('main h2').first(), posun: 110, vyska: 580, ramiky: [s.locator('[data-riadok]', { has: dopr }).locator('input[name$="[nazov]"]'), s.locator('[data-riadok]', { has: dopr }).locator('select'), dopr] });
  await klik(nahladTl());
  await zaznam('141-nahlad-doprava');
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'doprava pri akciách zverejnená');

  // ---------- 8f. Kontakt a firma (len obrazovka, nič sa nemení) ----------
  await s.goto(sprava('kontakt'));
  await foto('150-kontakt', { hore: s.locator('h2:has-text("Telefón a e-mail")'), posun: 110, vyska: 844, ramiky: [s.locator('input[name=mobil]'), s.locator('input[name=ulica]')] });

  // ---------- 8g. Texty pre Google (Ukážka v názve stránky O nás) ----------
  await s.goto(sprava('google'));
  const onas = s.locator('a.riadok', { has: s.locator('b:text-is("O nás")') });
  await foto('160-google', { stred: onas, orez: onas, okraj: 260, ramiky: [onas] });
  await klik(onas);
  const tit = s.locator('input[name=titulok]');
  await tit.fill('Ukážka: O nás, firma od 1997');
  await foto('161-google-stranka', { vyska: 560, ramiky: [tit, s.locator('textarea[name=popis]')] });
  await klik(nahladTl());
  await zaznam('162-nahlad-google');
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'názov pre Google zverejnený');

  // ---------- 9. História a Vrátiť ----------
  await s.goto(sprava('historia'));
  await zaznam('90-historia');
  const riadky = s.locator('ul.zoznam li');
  over(await riadky.count() >= 7, 'História: všetky ukážkové zverejnenia');
  await foto('90-historia', { vyska: 600, ramiky: [riadky.first().locator('button:has-text("Vrátiť")')] });
  await p.goto(sprava('historia'));
  await foto('90p-historia-pocitac', { ...PC, vyska: 520, ramiky: [p.locator('ul.zoznam li').first().locator('button:has-text("Vrátiť")')] });
  await klik(riadky.first().locator('button:has-text("Vrátiť")'));
  await zaznam('91-nahlad-vratenie');
  over((await text()).includes('Vrátenie zmeny z'), 'Vrátiť: náhľad vrátenia');
  await foto('91-nahlad-vratenie', { vyska: 560, ramiky: [s.locator('ul.zmeny'), tl('Zverejniť na webe')] });
  await klik(tl('Zverejniť na webe'));
  await zaznam('92-hotovo-vratenie');
  over((await text()).includes('Zmena je na webe'), 'vrátenie zverejnené');
  await foto('92-hotovo-vratenie', { vyska: 430, ramiky: [s.locator('.hlaska.ok')] });
  // upratanie: Vrátiť pri prvej ukážke (zmena textu) vráti údaje do stavu pred ňou, teda aj všetky neskoršie ukážky
  await s.goto(sprava('historia'));
  const prva = s.locator('ul.zoznam li', { hasText: 'Texty stránok' }).filter({ hasNotText: 'Príprava starých stránok' }).last();
  await klik(prva.locator('button:has-text("Vrátiť")'));
  await zaznam('93-nahlad-vratenie-prvej');
  await klik(tl('Zverejniť na webe'));
  over((await text()).includes('Zmena je na webe'), 'ukážky vrátené');

  // ---------- 10. Nastavenia a odhlásenie ----------
  await s.goto(sprava('nastavenia'));
  await foto('95-nastavenia', { vyska: 640, ramiky: [tl('Zmeniť heslo')] });
  await s.goto(sprava());
  await foto('96-odhlasit', { vyska: 110, ramiky: [s.locator('header.hore button:has-text("Odhlásiť")')] });
  await klik(s.locator('header.hore button:has-text("Odhlásiť")'));
  over((await text()).includes('Boli ste odhlásený.'), 'odhlásenie');
  await foto('97-odhlaseny', { vyska: 380, ramiky: [s.locator('.hlaska.ok')] });

  // kontrola po vrátení: ukážky nie sú na webe
  for (const [str, t] of [['index.html', 'Ukážka zmeny textu'], ['akcie/cement-325-r.html', '4,59'], ['akcie/index.html', 'Ukážka'], ['kontakt.html', 'Ukážka: Vianoce'], ['galeria/index.html', 'Ukážka: palety'],
                          ['novinky/dekoracne-kamene.html', '9,40'], ['caste-otazky.html', 'Ukážka'], ['index.html', '<i>6</i> %'], ['doprava.html', 'Ukážka'], ['o-nas.html', 'Ukážka']]) {
    const html = await (await s.request.get(URL + str + '?v=' + Date.now())).text();
    over(!html.includes(t), `po vrátení na ${str} nie je „${t}“`);
  }
  over(chyby.length === 0, 'bez chýb v konzole prehliadača' + (chyby.length ? ': ' + chyby.slice(0, 3).join(' | ') : ''));
  fs.writeFileSync(path.join(OUT, 'ramiky.js'), '// Rámiky na snímkach (x, y, šírka, výška v percentách snímky). Vyrobil snimky.cjs, ručne nemeniť.\nwindow.RAMIKY = ' + JSON.stringify(RAMIKY, null, 1) + ';\n');
  await b.close();
  console.log('hotovo:', Object.keys(RAMIKY).length, 'snímok v', OUT);
})().catch((e) => { console.error(String(e && e.stack || e)); process.exit(1); });
