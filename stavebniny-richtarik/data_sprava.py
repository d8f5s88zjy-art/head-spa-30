"""Načítanie obsahu, ktorý spravuje správa webu (data/*.json), pre build.py.

data/ je jediný zdroj pravdy pre: firmu a otváracie hodiny (firma.json), cenník akcií a letáky na stránke Akcie
(cennik.json), akcie s kartami, cenami, letákmi a väzbami na katalóg (akcie.json), časté otázky (caste.json), novinky
(novinky.json), fotky galérie Predajňa a Areál (galeria.json), vybrané texty Služieb, O nás, Dopravy a úvodu (texty.json)
a revíziu dát (verzia.json). Novinky, galéria a texty sa preniesli z build.py nástrojom nastroje/export_obsah.py. Na hostingu tie isté súbory mení správa (sprava/, kópia v sprava-data/data/); zmeny sa do repozitára
vracajú exportom zo správy a nástrojom nastroje/sprava_import.py (README, časť Správa webu).

Pôvod faktov (pôvodný web zdroj/pages.json, cenník akcií pdf/662.pdf z 28. 1. 2026, údaje majiteľa) je opísaný
v README v častiach Texty a SEO a Akcie; dáta sa sem preniesli jednorazovo nástrojom nastroje/export_dat.py.
Texty v dátach sú bez typografie (nezlomiteľné medzery, pomlčky); doplní ich vykreslenie (nastroje/vykreslenie.py).
"""
import json, os, re

SUBORY = ('firma', 'cennik', 'akcie', 'caste', 'novinky', 'galeria', 'texty', 'verzia')
ID = re.compile(r'^[a-z0-9-]{1,60}$')


class ChybaDat(Exception):
    pass


def nacitaj(koren):
    """{'firma', 'cennik', 'akcie', 'caste', 'verzia'} z <koren>/data/*.json; pri chybe ChybaDat so zrozumiteľnou vetou."""
    D = {}
    for meno in SUBORY:
        cesta = os.path.join(koren, 'data', meno + '.json')
        if not os.path.exists(cesta): raise ChybaDat(f'chýba {os.path.relpath(cesta, koren)} (dáta správy webu, README časť Správa webu)')
        try:
            with open(cesta, encoding='utf-8') as f: D[meno] = json.load(f)
        except ValueError as e:
            raise ChybaDat(f'{os.path.relpath(cesta, koren)} nie je platný JSON: {e}')
    over(D)
    return D


ZNACKY = re.compile(r'[<>{}\\]')                      # tie isté znaky odmieta správa (Kontrola::chybaTextu)
PREMENNE = re.compile(r'\{(hodiny_veta|Hodiny_veta|cennik_datum|datum|telefon|hotovost|karta|zlava_hotovost|zlava_karta)\}')   # premenné v textoch, ktoré dopĺňa vykreslenie
DATUM = re.compile(r'\d{1,2}\. \d{1,2}\. \d{4}')                 # Kontrola::datum (napr. 28. 1. 2026)


def _texty(o, cesta=''):
    if isinstance(o, str): yield cesta, o
    elif isinstance(o, list):
        for i, x in enumerate(o): yield from _texty(x, f'{cesta}[{i}]')
    elif isinstance(o, dict):
        for k, x in o.items(): yield from _texty(x, f'{cesta}.{k}')


def over_texty(D):
    """Texty z hostingu (import zo správy) nesmú obsahovať značky HTML ani šablón a dátumy musia mať tvar zo správy –
    aj keby niekto zmenil súbory na hostingu mimo správy, do repozitára a build.py sa nič také nedostane."""
    for meno, obsah in D.items():
        if meno == 'verzia': continue
        for cesta, t in _texty(obsah):
            if ZNACKY.search(PREMENNE.sub('', t)): raise ChybaDat(f'data/{meno}.json{cesta}: nepovolené znaky < > {{ }} \\')
            if '\x00' in t or re.search(r'[\x01-\x08\x0b\x0c\x0e-\x1f]', t): raise ChybaDat(f'data/{meno}.json{cesta}: riadiace znaky')
            kluc = cesta.rsplit('.', 1)[-1]
            if kluc.startswith('datum') and t and not DATUM.fullmatch(t): raise ChybaDat(f'data/{meno}.json{cesta}: dátum „{t}“ nemá tvar 28. 1. 2026')


# Schéma 2 (príprava starých stránok, sprava/jadro/Migracia.php): obsah novinky v blokoch (sprava/jadro/Bloky.php), karta
# s najnižšou cenou z cenníka (karta.auto), ručne písané texty pre Google (seo.rucne), odpoveď asistenta (asistent).
BLOKY = ('nadpis', 'text', 'zoznam', 'cennik', 'fotky', 'pdf', 'tabulka', 'vyrobky', 'medzera')
DLZKY = {'nadpis': 150, 'odsek': 2000, 'polozka': 300, 'cena': 60, 'parameter': 120, 'bunka': 200}   # Bloky.php
CESTA_SUBORU = re.compile(r'(img|pdf)/[a-z0-9/_-]+\.(webp|avif|pdf)')


def over_bloky(nid, bloky):
    """Bloky jednej novinky: typy, polia, dĺžky, cesty k súborom, jedinečné id (6 šestnástkových znakov)."""
    def chyba(t): raise ChybaDat(f'data/novinky.json: novinka {nid}, bloky: {t}')
    def text(x, druh, prazdny=True):
        if not isinstance(x, str) or len(x) > DLZKY[druh] or (not prazdny and not x): chyba(f'text „{str(x)[:40]}“ ({druh})')
        if x.count('**') % 2: chyba(f'nespárované ** v „{x[:40]}“')
    def zoznam(x, n=200):
        if not isinstance(x, list) or len(x) > n: chyba('zoznam')
        return x
    def cesta(c, pdf=False):
        if not isinstance(c, str) or not CESTA_SUBORU.fullmatch(c) or '..' in c or c.endswith('.pdf') != pdf: chyba(f'cesta {c}')
    def foto(f):
        if not isinstance(f, dict) or not isinstance(f.get('w'), int) or not isinstance(f.get('h'), int) or f['w'] <= 0 or f['h'] <= 0: chyba('fotka bez rozmerov')
        cesta(f.get('src'))
        if f.get('zdroj') == 'sprava':
            cesta(f.get('velka'))
            for w, c in zoznam(f.get('webp') or []) + zoznam(f.get('avif') or []): cesta(c)
            text(f.get('popis') or '', 'polozka')
        else:
            if f.get('lupa') not in ('a', 'cap', 'span'): chyba(f'fotka {f.get("src")}: lupa')
            text(f.get('alt', ''), 'polozka')
            for k in ('cap', 'popis'):
                if k in f: text(f[k], 'polozka')
    def pdf(p):
        if not isinstance(p, dict) or p.get('typ') not in (None, 'DOC', 'VIDEO'): chyba('PDF')
        cesta(p.get('subor'), True); text(p.get('text'), 'polozka', False)
    if not isinstance(bloky, list) or len(bloky) > 150: chyba('nie je zoznam alebo priveľa blokov')
    ids = set()
    for b in bloky:
        if not isinstance(b, dict) or b.get('typ') not in BLOKY: chyba(f'typ {b.get("typ") if isinstance(b, dict) else b}')
        if not re.fullmatch(r'[a-f0-9]{6}', str(b.get('id'))) or b['id'] in ids: chyba(f'id {b.get("id")}')
        ids.add(b['id']); t = b['typ']
        if t == 'nadpis':
            if b.get('velkost') not in (1, 2, 3): chyba('veľkosť nadpisu')
            text(b.get('text'), 'nadpis', False)
            if b.get('podnadpis') is not None: text(b['podnadpis'], 'nadpis')
        elif t == 'text':
            if b.get('obal') not in ('div', 'p') or not zoznam(b.get('odseky'), 50): chyba('text')
            for x in b['odseky']: text(x, 'odsek', False)
        elif t == 'zoznam':
            for x in zoznam(b.get('polozky')): text(x, 'polozka', False)
        elif t == 'cennik':
            for k in ('nadpis', 'podnadpis'):
                if b.get(k) is not None: text(b[k], 'nadpis')
            if b.get('poznamka') is not None: text(b['poznamka'], 'polozka')
            for r in zoznam(b.get('polozky')):
                if not isinstance(r, dict): chyba('riadok cenníka')
                text(r.get('nazov'), 'polozka'); text(r.get('pozn'), 'polozka'); text(r.get('cena'), 'cena')
        elif t == 'fotky':
            for f in zoznam(b.get('fotky'), 60): foto(f)
        elif t == 'pdf':
            for p in zoznam(b.get('odkazy'), 30): pdf(p)
        elif t == 'tabulka':
            for r in zoznam(b.get('riadky')):
                for c in zoznam(r, 30):
                    if not isinstance(c, dict) or any(k not in ('t', 'h', 'cs', 'rs') for k in c): chyba('bunka tabuľky')
                    text(c.get('t'), 'bunka')
                    if any(k in c and (not isinstance(c[k], int) or c[k] < 1) for k in ('cs', 'rs')): chyba('zlúčenie buniek')
        elif t == 'vyrobky':
            if b.get('styl') not in ('prods', 'prods noimg', 'arts'): chyba('štýl výrobkov')
            for it in zoznam(b.get('polozky')):
                if not isinstance(it, dict) or it.get('druh') not in ('karta', 'ikona', 'clanok') or it.get('nadpis') not in ('h2', 'h3'): chyba('výrobok')
                if it.get('nazov') is not None: text(it['nazov'], 'nadpis')
                for x in zoznam(it.get('texty'), 50):
                    if not isinstance(x, dict): chyba('text výrobku')
                    text(x.get('t'), 'odsek')
                for x in zoznam(it.get('zoznam')): text(x, 'polozka')
                for kv in zoznam(it.get('parametre')):
                    if not isinstance(kv, list) or len(kv) != 2: chyba('parameter')
                    text(kv[0], 'parameter', False); text(kv[1], 'parameter')
                for f in zoznam(it.get('fotky'), 60): foto(f)
                for p in zoznam(it.get('pdf'), 30): pdf(p)


def over_schema2(D):
    V = D['verzia']
    if V.get('schema', 1) not in (1, 2): raise ChybaDat(f'data/verzia.json: schéma {V.get("schema")}')
    m = V.get('migracia')
    if m is not None and (not isinstance(m, dict) or m.get('stav') not in ('hotova', 'caka', 'vratena')): raise ChybaDat('data/verzia.json: migracia')
    for n in D['novinky'].get('novinky', []):
        if 'bloky' in n: over_bloky(n['id'], n['bloky'])
        if 'auto' in n['karta'] and not isinstance(n['karta']['auto'], bool): raise ChybaDat(f'data/novinky.json: novinka {n["id"]}, karta.auto')
        if 'rucne' in n['seo'] and not isinstance(n['seo']['rucne'], bool): raise ChybaDat(f'data/novinky.json: novinka {n["id"]}, seo.rucne')
        a = n.get('asistent')
        if a is not None and (not isinstance(a, dict) or not ID.match(str(a.get('id'))) or not isinstance(a.get('odpoved'), str) or len(a['odpoved']) > 1200):
            raise ChybaDat(f'data/novinky.json: novinka {n["id"]}, asistent')


def over_faza2(D):
    """Fáza 2: zľavy so zákazníckou kartou (cennik.zlavy a premenné percent vo vete a v častých otázkach), doprava pri
    akciách (texty.doprava_akcie), prepínače akcie (zlava_veta, cennik_odkaz) a časté otázky (témy, id, väzba)."""
    c = D['cennik']; z = c.get('zlavy')
    if z is not None:
        if not isinstance(z, dict) or any(not re.fullmatch(r'\d{1,2}(,\d{1,2})?', str(z.get(k, ''))) for k in ('hotovost', 'karta')) \
           or any(not isinstance(z.get(k, ''), str) or len(z.get(k, '')) > 80 for k in ('firmy_nadpis', 'firmy')):
            raise ChybaDat('data/cennik.json: zlavy')
    premenne = re.compile(r'\{(hotovost|karta|zlava_hotovost|zlava_karta)\}')
    if z is None and (premenne.search(c['zlava']) or any(premenne.search(o.get('odpoved', '')) for o in D['caste'].get('otazky', []))):
        raise ChybaDat('data/cennik.json: premenné zliav bez cennik.zlavy')
    if re.search(r'\{(zlava_hotovost|zlava_karta)\}', c['zlava']) or any(re.search(r'\{(hotovost|karta)\}', o.get('odpoved', '')) for o in D['caste'].get('otazky', [])):
        raise ChybaDat('data/caste.json: premenná zľavy na nesprávnom mieste')
    da = D['texty'].get('doprava_akcie')
    if da is not None:
        if not isinstance(da, dict) or not isinstance(da.get('dalsie_uvod'), str): raise ChybaDat('data/texty.json: doprava_akcie')
        for k in ('cennik', 'dalsie'):
            zoz = da.get(k)
            if not isinstance(zoz, list) or len(zoz) > 40: raise ChybaDat(f'data/texty.json: doprava_akcie.{k}')
            for x in zoz:
                if not isinstance(x, dict) or not isinstance(x.get('nazov'), str) or not x['nazov'] or not isinstance(x.get('text'), str) or not x['text']:
                    raise ChybaDat(f'data/texty.json: doprava_akcie.{k}: položka')
                o = x.get('odkaz')
                if o is not None and (not isinstance(o, str) or not re.fullmatch(r'[a-z0-9][a-z0-9/-]*\.html', o) or '..' in o): raise ChybaDat(f'data/texty.json: doprava_akcie.{k}: odkaz {o}')
                if x.get('akcia') is not None and not ID.match(str(x['akcia'])): raise ChybaDat(f'data/texty.json: doprava_akcie.{k}: akcia')
    for a in D['akcie'].get('akcie', []):
        for k in ('zlava_veta', 'cennik_odkaz'):
            if k in a and not isinstance(a[k], bool): raise ChybaDat(f'data/akcie.json: akcia {a["id"]}, {k}')
        if a.get('plati_do') is not None and not re.fullmatch(r'\d{4}-\d{2}-\d{2}', str(a['plati_do'])): raise ChybaDat(f'data/akcie.json: akcia {a["id"]}, plati_do')
        if not a.get('stranka'):
            o = a.get('odkaz') or {}
            if not isinstance(o.get('text'), str) or not o['text'] or not re.fullmatch(r'(katalog|novinky)/[a-z0-9/-]+\.html', str(o.get('stranka', ''))): raise ChybaDat(f'data/akcie.json: akcia {a["id"]}, odkaz')
    C = D['caste']; temy = [t[0] for t in C.get('temy', [])]
    if len(set(temy)) != len(temy) or any(not ID.match(t) for t in temy): raise ChybaDat('data/caste.json: témy')
    ids = set()
    for o in C.get('otazky', []):
        if not ID.match(o.get('id', '')) or o['id'] in ids or o.get('tema') not in temy: raise ChybaDat(f'data/caste.json: otázka {o.get("id")}')
        ids.add(o['id'])
        v = o.get('vazba')
        if v is not None and (not isinstance(v, dict) or not isinstance(v.get('ceny'), list) or not isinstance(v.get('nahrada'), str) or not v['nahrada']):
            raise ChybaDat(f'data/caste.json: otázka {o["id"]}, väzba')


def over(D):
    """Základná kontrola tvaru dát (podrobné kontroly robí správa pred zverejnením)."""
    over_texty(D)
    f = D['firma']
    for k in ('majitel', 'ulica', 'mesto', 'mobil', 'mobil_tel', 'pevna', 'pevna_tel', 'email', 'ico', 'dic', 'mapa', 'kontakt_popis'):
        if not isinstance(f.get(k), str) or not f[k]: raise ChybaDat(f'data/firma.json: chýba {k}')
    if not f.get('hodiny'): raise ChybaDat('data/firma.json: chýbajú otváracie hodiny')
    for s in f['hodiny']:
        d = s.get('dni') or []
        if not d or d != list(range(d[0], d[-1] + 1)) or d[0] < 1 or d[-1] > 7: raise ChybaDat(f'data/firma.json: dni {d} nie sú za sebou')
        for c in (s.get('od'), s.get('do')):
            if not isinstance(c, str) or not re.fullmatch(r'([01]\d|2[0-3]):[0-5]\d', c): raise ChybaDat(f'data/firma.json: čas {c}')
    c = D['cennik']
    if not any(x['id'] == c.get('aktualny') for x in c.get('cenniky', [])): raise ChybaDat('data/cennik.json: aktuálny cenník nie je v zozname')
    ids = set()
    for a in D['akcie'].get('akcie', []):
        if not ID.match(a.get('id', '')) or a['id'] in ids: raise ChybaDat(f'data/akcie.json: zlé alebo dvojité id {a.get("id")}')
        ids.add(a['id'])
        if a.get('stranka') and a['stranka'] != f'akcie/{a["id"]}.html': raise ChybaDat(f'data/akcie.json: stránka akcie {a["id"]}')
        if a.get('stranka') and not a.get('seo'): raise ChybaDat(f'data/akcie.json: akcia {a["id"]} bez SEO')
    if not isinstance(D['verzia'].get('revizia'), int): raise ChybaDat('data/verzia.json: revízia')
    for v in f.get('vynimky') or []:
        for k in ('od', 'do'):
            if not re.fullmatch(r'\d{4}-\d{2}-\d{2}', v.get(k) or ''): raise ChybaDat(f'data/firma.json: oznam k hodinám, dátum {v.get(k)}')
        if v['od'] > v['do']: raise ChybaDat('data/firma.json: oznam k hodinám končí skôr, ako začína')
        if not v.get('zatvorene'):
            for c in (v.get('cas_od'), v.get('cas_do')):
                if not isinstance(c, str) or not re.fullmatch(r'([01]\d|2[0-3]):[0-5]\d', c): raise ChybaDat(f'data/firma.json: oznam k hodinám, čas {c}')
    ids = set()
    for n in D['novinky'].get('novinky', []):
        if not ID.match(n.get('id', '')) or n['id'] in ids: raise ChybaDat(f'data/novinky.json: zlé alebo dvojité id {n.get("id")}')
        ids.add(n['id'])
        if n.get('stranka') != f'novinky/{n["id"]}.html' or not n.get('seo') or not n.get('karta'): raise ChybaDat(f'data/novinky.json: novinka {n["id"]}')
    over_schema2(D)
    over_faza2(D)
    for kat, zoz in D['novinky'].get('kategorie', {}).items():
        if not re.fullmatch(r'katalog/[a-z0-9-]+\.html', kat) or any(i not in ids for i in zoz): raise ChybaDat(f'data/novinky.json: kategória {kat}')
    for a in D['galeria'].get('albumy', []):
        if a.get('id') not in ('predajna', 'letaky', 'grafika'): raise ChybaDat(f'data/galeria.json: album {a.get("id")}')
        for f in a.get('fotky', []):   # údaje v obrázku (Máriove grafiky): len známe kľúče (vykreslenie.udaje_platia)
            if any(k not in ('hodiny', 'mobil', 'pevna', 'email', 'ulica', 'psc', 'majitel', 'zlava') for k in f.get('plati_pri') or []):
                raise ChybaDat(f'data/galeria.json: fotka {f.get("id")}, plati_pri {f.get("plati_pri")}')
    cesta = re.compile(r'(img|pdf)/[a-z0-9/_-]+\.(webp|avif|pdf)')
    for meno in ('novinky', 'galeria', 'akcie'):
        for c, t in _texty(D[meno]):
            k = c.rsplit('.', 1)[-1].split('[')[0]
            if k in ('src', 'velka', 'subor') or (k in ('webp', 'avif', 'sirky') and t.startswith(('img/', 'pdf/'))):
                if not cesta.fullmatch(t) or '..' in t: raise ChybaDat(f'data/{meno}.json{c}: cesta k súboru „{t}“')
    T = D['texty']
    for k in ('uvod_lede', 'sluzby_uvod'):
        if not isinstance(T.get(k), str) or not T[k]: raise ChybaDat(f'data/texty.json: {k}')
    for k in ('sluzby', 'doprava'):
        if not T.get(k) or any(len(x) != 2 for x in T[k]): raise ChybaDat(f'data/texty.json: {k}')
