"""Načítanie obsahu, ktorý spravuje správa webu (data/*.json), pre build.py.

data/ je jediný zdroj pravdy pre: firmu a otváracie hodiny (firma.json), cenník akcií a letáky na stránke Akcie
(cennik.json), akcie s kartami, cenami, letákmi a väzbami na katalóg (akcie.json), časté otázky (caste.json), novinky
(novinky.json), fotky galérie Predajňa a Areál (galeria.json), vybrané texty Služieb, O nás, Dopravy a úvodu (texty.json),
časti stránok v blokoch (stranky.json), katalóg výrobkov (katalog.json: strom stránok katalógu, ich obsah v blokoch, karty
značiek a pás značiek na úvode; na webe so staršou správou prázdny, napĺňa ho príprava starých stránok vo vlne 6) a revíziu
dát (verzia.json). Novinky, galéria a texty sa preniesli z build.py nástrojom nastroje/export_obsah.py. Na hostingu tie isté súbory mení správa (sprava/, kópia v sprava-data/data/); zmeny sa do repozitára
vracajú exportom zo správy a nástrojom nastroje/sprava_import.py (README, časť Správa webu).

Pôvod faktov (pôvodný web zdroj/pages.json, cenník akcií pdf/662.pdf z 28. 1. 2026, údaje majiteľa) je opísaný
v README v častiach Texty a SEO a Akcie; dáta sa sem preniesli jednorazovo nástrojom nastroje/export_dat.py.
Texty v dátach sú bez typografie (nezlomiteľné medzery, pomlčky); doplní ich vykreslenie (nastroje/vykreslenie.py).
"""
import json, os, re

SUBORY = ('firma', 'cennik', 'akcie', 'caste', 'novinky', 'galeria', 'texty', 'stranky', 'katalog', 'verzia')   # Nastavenie::DATA
PRAZDNE = ('stranky', 'katalog')   # súbory, ktoré pribudli neskôr a správa ich vie založiť prázdne (Nastavenie::PRAZDNE)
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
HVIEZDICKA = '\\*'                                    # obyčajná hviezdička v texte bloku (Bloky::hviezdicky): jediná povolená lomka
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
            if ZNACKY.search(PREMENNE.sub('', t).replace(HVIEZDICKA, '')): raise ChybaDat(f'data/{meno}.json{cesta}: nepovolené znaky < > {{ }} \\')
            if '\x00' in t or re.search(r'[\x01-\x08\x0b\x0c\x0e-\x1f]', t): raise ChybaDat(f'data/{meno}.json{cesta}: riadiace znaky')
            kluc = cesta.rsplit('.', 1)[-1]
            if kluc.startswith('datum') and t and not DATUM.fullmatch(t): raise ChybaDat(f'data/{meno}.json{cesta}: dátum „{t}“ nemá tvar 28. 1. 2026')


# Schéma 2 (príprava starých stránok, sprava/jadro/Migracia.php): obsah novinky v blokoch (sprava/jadro/Bloky.php), karta
# s najnižšou cenou z cenníka (karta.auto), ručne písané texty pre Google (seo.rucne), odpoveď asistenta (asistent).
BLOKY = ('nadpis', 'text', 'zoznam', 'cennik', 'fotky', 'pdf', 'tabulka', 'vyrobky', 'medzera')
BLOKY_KATALOG = ('znacky', 'loga')   # len v katalógu: karty značiek, rad lôg
DLZKY = {'nadpis': 150, 'odsek': 2000, 'polozka': 300, 'cena': 60, 'parameter': 120, 'bunka': 200}   # Bloky.php
# dĺžky textov podľa toho, kde blok je (Bloky::LIMITY): katalóg má dlhšie položky zoznamu a texty na karte značky
LIMITY = {'novinka': DLZKY, 'katalog': {'polozka': 600, 'znacka_popis': 600, 'sortiment': 2000}}
# cesta k súboru v údajoch (Bloky::CESTA): pôvodné súbory webu vrátane katalógu; nové nahrávky sú len img/s a pdf/s
CESTA_SUBORU = re.compile(r'(img|pdf|subory)/[a-z0-9/_-]+\.(webp|avif|png|jpg|pdf|doc|mp4)')
DOKUMENT = ('.pdf', '.doc', '.mp4')
# odkaz mimo webu v údajoch (Bloky::URL): web výrobcu, PDF u výrobcu; javascript:, data: ani //server neprejdú
URL = re.compile(r'https?://[a-z0-9.-]+(?:/[^\s"<>]*)?', re.I)


def limity(kontext):
    """Dĺžky textov pre kontext novinka, cast alebo katalog (Bloky::limity)."""
    return dict(LIMITY['novinka'], **(LIMITY['katalog'] if kontext == 'katalog' else {}))


def je_url(u):
    return isinstance(u, str) and len(u) <= 300 and bool(URL.fullmatch(u))


def over_bloky(nid, bloky, kde=None, kontext='novinka'):
    """Bloky jednej novinky (alebo časti stránky v data/stranky.json, kde): typy, polia, dĺžky, cesty k súborom, jedinečné
    id (6 šestnástkových znakov). Dĺžka textu sa ráta tak, ako ho vidí majiteľ (\\* je jedna hviezdička)."""
    L = limity(kontext)
    def chyba(t): raise ChybaDat(f'{kde or "data/novinky.json: novinka " + str(nid)}, bloky: {t}')
    def text(x, druh, prazdny=True):
        if not isinstance(x, str) or len(x.replace(HVIEZDICKA, '*')) > L[druh] or (not prazdny and not x): chyba(f'text „{str(x)[:40]}“ ({druh})')
        if x.replace(HVIEZDICKA, '').count('**') % 2: chyba(f'nespárované ** v „{x[:40]}“')
    def zoznam(x, n=200):
        if not isinstance(x, list) or len(x) > n: chyba('zoznam')
        return x
    def cesta(c, pdf=False):
        if pdf and je_url(c): return   # dokument mimo webu (PDF u výrobcu)
        if not isinstance(c, str) or not CESTA_SUBORU.fullmatch(c) or '..' in c or c.endswith(DOKUMENT) != pdf: chyba(f'cesta {c}')
    def foto(f):
        if not isinstance(f, dict) or not isinstance(f.get('w'), int) or not isinstance(f.get('h'), int) or f['w'] <= 0 or f['h'] <= 0: chyba('fotka bez rozmerov')
        cesta(f.get('src'))
        if f.get('zdroj') == 'sprava':
            cesta(f.get('velka'))
            for w, c in zoznam(f.get('webp') or []) + zoznam(f.get('avif') or []): cesta(c)
            text(f.get('popis') or '', 'polozka')
        else:
            if f.get('lupa') not in ('a', 'cap', 'span'): chyba(f'fotka {f.get("src")}: lupa')
            if 'uvodzovky' in f and f['uvodzovky'] is not True: chyba(f'fotka {f.get("src")}: uvodzovky')
            text(f.get('alt', ''), 'polozka')
            for k in ('cap', 'popis'):
                if k in f: text(f[k], 'polozka')
    def pdf(p):
        if not isinstance(p, dict) or p.get('typ') not in (None, 'DOC', 'VIDEO'): chyba('PDF')
        cesta(p.get('subor'), True); text(p.get('text'), 'polozka', False)
    kat = kontext == 'katalog'
    def obrazok(o, co):
        # fotka alebo logo značky, logo v dlaždici: pôvodný obrázok webu {src, alt, w, h} alebo nahratý v správe
        if isinstance(o, dict) and o.get('zdroj') == 'sprava': return _nahrata_fotka(o, f'{kde or "katalóg"}, {co}')
        if not isinstance(o, dict) or not isinstance(o.get('alt'), str) or len(o['alt']) > L['polozka'] or ('w' in o) != ('h' in o) \
           or any(k in o and (not isinstance(o[k], int) or o[k] <= 0) for k in ('w', 'h')) or any(k not in ('src', 'alt', 'w', 'h', 'fit', 'avif') for k in o):
            chyba(co)
        cesta(o.get('src'))
        if 'avif' in o: cesta(o['avif'])
    if not isinstance(bloky, list) or len(bloky) > 150: chyba('nie je zoznam alebo priveľa blokov')
    ids = set()
    for b in bloky:
        if not isinstance(b, dict) or b.get('typ') not in BLOKY + (BLOKY_KATALOG if kat else ()): chyba(f'typ {b.get("typ") if isinstance(b, dict) else b}')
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
        elif t == 'znacky':
            for it in zoznam(b.get('polozky')):
                if not isinstance(it, dict) or not re.fullmatch(r'z[a-f0-9]{6}', str(it.get('id'))) or it['id'] in ids: chyba(f'karta značky {it.get("id") if isinstance(it, dict) else it}')
                ids.add(it['id'])
                text(it.get('nazov'), 'nadpis', False)
                if it.get('popis') is not None: text(it['popis'], 'znacka_popis')
                text(it.get('sortiment'), 'sortiment')
                if it.get('foto') is not None:
                    obrazok(it['foto'], 'fotka karty značky')
                    if it['foto'].get('zdroj') != 'sprava' and it['foto'].get('fit') not in ('contain', 'cover'): chyba('fotka karty značky: orezanie')
                if it.get('logo') is not None: obrazok(it['logo'], 'logo karty značky')
                st = it.get('stranka')
                if st is not None and (not isinstance(st, str) or not re.fullmatch(r'katalog/[a-z0-9/-]+\.html', st) or '..' in st or '//' in st): chyba(f'stránka karty značky {st}')
                if it.get('web') is not None and not je_url(it['web']): chyba(f'web výrobcu {str(it["web"])[:60]}')
                if 'bez' in it and not isinstance(it['bez'], bool): chyba('karta značky: bez')
        elif t == 'loga':
            for f in zoznam(b.get('fotky'), 60): foto(f)
        elif t == 'vyrobky':
            if b.get('styl') not in ('prods', 'prods noimg', 'arts'): chyba('štýl výrobkov')
            for it in zoznam(b.get('polozky')):
                if not isinstance(it, dict) or it.get('druh') not in ('karta', 'ikona', 'clanok') + (('dlazdica',) if kat else ()) or it.get('nadpis') not in ('h2', 'h3'): chyba('výrobok')
                if kat:   # výrobok v katalógu má id (v + 6 znakov), aby sa dal upravovať po jednom
                    if not re.fullmatch(r'v[a-f0-9]{6}', str(it.get('id'))) or it['id'] in ids: chyba(f'id výrobku {it.get("id")}')
                    ids.add(it['id'])
                if it['druh'] == 'dlazdica':
                    text(it.get('nazov'), 'nadpis', False)
                    if it.get('pozadie') is not None: cesta(it['pozadie'])
                    if it.get('logo') is not None: obrazok(it['logo'], 'logo v dlaždici')
                    if it.get('fotky'): chyba('dlaždica s fotkami')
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


CESTA_STRANKY = re.compile(r'[a-z0-9][a-z0-9/-]*\.html')
OBLASTI_CASTI = {'letak-stare': ('letak.html',), 'letak-reklama': ('letak.html',), 'kat-obr-571': ('katalog/kominove-systemy.html', 'katalog/kominove-systemy/schiedel.html')}


def over_faza3(D):
    """Fáza 2e až 2g (príprava verzie 4): vety v katalógu a pri novinkách (texty.katalog_lede, uvod_novinky_lede,
    novinky_lede), texty pre Google stránok (texty.stranky), spôsoby platby (firma.platby) a časti stránok v data/stranky.json
    (staršie letáky a reklama na Akciovom letáku, leták Schiedel; bloky ako v novinke)."""
    T = D['texty']
    kl = T.get('katalog_lede')
    if kl is not None:
        if not isinstance(kl, dict) or any(not re.fullmatch(r'katalog/[a-z0-9-]+\.html', p) or not isinstance(x, str) or len(x) > 250 for p, x in kl.items()):
            raise ChybaDat('data/texty.json: katalog_lede')
    for k in ('uvod_novinky_lede', 'novinky_lede'):
        if k in T and T[k] is not None and (not isinstance(T[k], str) or len(T[k]) > 250): raise ChybaDat(f'data/texty.json: {k}')
    st = T.get('stranky')
    if st is not None:
        if not isinstance(st, (dict, list)) or (isinstance(st, list) and st): raise ChybaDat('data/texty.json: stranky')
        for p, s in (st.items() if isinstance(st, dict) else []):
            # záznam stránky má texty pre Google (vlna 4), vrch stránky (vlna 5, kľúč hlava) alebo oboje; Kontakt, Akcie a Leták
            # majú titulok v konštantách, preto len hlava
            google = not isinstance(s, dict) or 'titulok' in s or 'hlava' not in s
            if not CESTA_STRANKY.fullmatch(p) or '..' in p or not isinstance(s, dict) or (google and (not isinstance(s.get('titulok'), str) or not s['titulok'] or len(s['titulok']) > 70)) \
               or ('popis' in s and (not isinstance(s['popis'], str) or not 50 <= len(s['popis']) <= 300)) or s.get('pripona', False) not in (False,) or any(k not in ('titulok', 'popis', 'pripona', 'hlava') for k in s):
                raise ChybaDat(f'data/texty.json: stranky {p}')
    pl = D['firma'].get('platby')
    if pl is not None:
        if not isinstance(pl, list) or len(pl) > 8: raise ChybaDat('data/firma.json: platby')
        for x in pl:
            if not isinstance(x, dict) or not isinstance(x.get('nazov'), str) or not x['nazov'] or not isinstance(x.get('pozn'), str) or len(x['nazov']) > 60 or len(x['pozn']) > 60 or set(x) != {'nazov', 'pozn'}:
                raise ChybaDat('data/firma.json: platby, položka')
    S = D.get('stranky', {})
    if not isinstance(S, (dict, list)) or (isinstance(S, list) and S): raise ChybaDat('data/stranky.json: nie je objekt')
    for p, casti in (S.items() if isinstance(S, dict) else []):
        if not isinstance(casti, dict): raise ChybaDat(f'data/stranky.json: {p}')
        for o, c in casti.items():
            kde = f'data/stranky.json: {p} {o}'
            if p not in OBLASTI_CASTI.get(o, ()) or not isinstance(c, dict) or not isinstance(c.get('verzia', 0), int): raise ChybaDat(kde)
            over_bloky(None, c.get('bloky'), kde)
            if 'akcie_letaky' in c and (o != 'letak-stare' or not isinstance(c['akcie_letaky'], bool)): raise ChybaDat(f'{kde}: akcie_letaky')
            if o == 'kat-obr-571':
                if c.get('tvar') not in ('znacka', 'logos') or any(b.get('typ') != 'fotky' for b in c['bloky']) or sum(len(b.get('fotky') or []) for b in c['bloky']) > 1: raise ChybaDat(f'{kde}: leták')
                l = c.get('logo')
                if l is not None and (not isinstance(l, dict) or not CESTA_SUBORU.fullmatch(str(l.get('src'))) or not isinstance(l.get('w'), int) or not isinstance(l.get('h'), int) or not isinstance(l.get('alt'), str)):
                    raise ChybaDat(f'{kde}: logo')


KAT_HLBKA = 3   # najviac úrovní stromu katalógu (Katalóg → kategória → značka → výrobok)
KAT_DLZKY = {'menu': 80, 'nadpis': 150, 'lede': 300, 'karta': 300, 'predmet': 150, 'cta_veta': 300, 'dlazdica_popis': 300, 'dlazdica_znacky': 200}


def over_katalog(D, hlavicky=None):
    """Katalóg výrobkov (data/katalog.json): prázdny ({} alebo [], pred prípravou vlny 6), alebo strom stránok (id kNN,
    cesta podľa rodiča, najviac 3 úrovne, bez cyklov), ich vrch (názov v menu, nadpis, veta, fotka), karta a dlaždica,
    obsah v blokoch s kartami značiek a výrobkami s id, veta pod výrobkami, sortiment a pás značiek na úvode. Texty sú hotové
    (s typografiou, bez HTML)."""
    K = D.get('katalog', {})
    if isinstance(K, list) and not K or K == {}: return
    if not isinstance(K, dict): raise ChybaDat('data/katalog.json: nie je objekt')
    def chyba(t): raise ChybaDat(f'data/katalog.json: {t}')
    def text(x, dlzka, co, prazdny=False):
        if not isinstance(x, str) or len(x) > dlzka or (not prazdny and not x.strip()) or '<' in x or '>' in x: chyba(f'{co} „{str(x)[:40]}“')
    if any(k not in ('verzia', 'pata', 'cta_veta', 'uvod', 'stranky') for k in K): chyba('neznámy kľúč')
    if not isinstance(K.get('verzia'), int) or not isinstance(K.get('pata'), int) or not 1 <= K['pata'] <= 20: chyba('verzia alebo počet kategórií v päte')
    text(K.get('cta_veta'), KAT_DLZKY['cta_veta'], 'veta pod výrobkami')
    S = K.get('stranky')
    if not isinstance(S, list) or len(S) > 400: chyba('stránky')
    podla_id, cesty = {}, set()
    for s in S:
        if not isinstance(s, dict) or not re.fullmatch(r'k[0-9]{2,4}', str(s.get('id'))) or s['id'] in podla_id: chyba(f'stránka {s.get("id") if isinstance(s, dict) else s}')
        c = s.get('cesta')
        if not isinstance(c, str) or not re.fullmatch(r'katalog/[a-z0-9-]+(/[a-z0-9-]+){0,%d}\.html' % (KAT_HLBKA - 1), c) or c == 'katalog/index.html' or c in cesty: chyba(f'stránka {s["id"]}: cesta {c}')
        podla_id[s['id']] = s; cesty.add(c)
    for s in S:
        kde = f'stránka {s["cesta"]}'
        if any(k not in ('id', 'cesta', 'rodic', 'menu', 'viditelna', 'verzia', 'nadpis', 'karta', 'dlazdica', 'lede', 'foto', 'predmet', 'spoj', 'bloky') for k in s): chyba(f'{kde}: neznámy kľúč')
        # rodič: existuje, cesta stránky je v jeho priečinku, bez cyklu a najviac KAT_HLBKA úrovní
        r, hlbka, videne = s.get('rodic'), 1, {s['id']}
        if r is None:
            if s['cesta'].count('/') != 1: chyba(f'{kde}: stránka bez rodiča nie je na prvej úrovni')
        elif r not in podla_id or s['cesta'].rsplit('/', 1)[0] != podla_id[r]['cesta'][:-5]: chyba(f'{kde}: rodič {r}')
        while r is not None:
            if r in videne: chyba(f'{kde}: cyklus v strome')
            videne.add(r); hlbka += 1; r = podla_id[r].get('rodic')
        if hlbka > KAT_HLBKA: chyba(f'{kde}: priveľa úrovní')
        if not isinstance(s.get('viditelna'), bool) or not isinstance(s.get('verzia'), int): chyba(f'{kde}: viditeľnosť alebo verzia')
        text(s.get('menu'), KAT_DLZKY['menu'], f'{kde}: názov v menu')
        if 'karta' in s: text(s['karta'], KAT_DLZKY['karta'], f'{kde}: text na karte', True)   # prázdny: karta len s nadpisom
        if 'predmet' in s: text(s['predmet'], KAT_DLZKY['predmet'], f'{kde}: predmet správy')
        d = s.get('dlazdica')
        if d is not None:
            il = d.get('ilustracia') if isinstance(d, dict) else None
            # opis ilustrácie (alt) je z výzvy Cenová ponuka na stránke kategórie: kategória, ktorá sa pri príprave vlny 6
            # nepripravila, ho nemá (KrokKatalog ho doplní, keď sa stránka po oprave pripraví)
            if not isinstance(d, dict) or set(d) - {'popis', 'znacky', 'ilustracia'} or (il is not None and (not isinstance(il, dict) or not re.fullmatch(r'[a-z0-9-]{1,40}', str(il.get('meno'))) or not isinstance(il.get('alt', ''), str) or set(il) - {'meno', 'alt'})):
                chyba(f'{kde}: dlaždica')
            text(d.get('popis'), KAT_DLZKY['dlazdica_popis'], f'{kde}: popis dlaždice')
            text(d.get('znacky'), KAT_DLZKY['dlazdica_znacky'], f'{kde}: značky v dlaždici', True)
        if 'bloky' not in s: continue   # stránka, ktorú príprava ešte nerozobrala: len strom
        text(s.get('nadpis'), KAT_DLZKY['nadpis'], f'{kde}: nadpis')
        if s.get('lede') is not None: text(s['lede'], KAT_DLZKY['lede'], f'{kde}: veta pod nadpisom', True)
        if s.get('spoj') not in ('', '\n'): chyba(f'{kde}: oddeľovač')
        f = s.get('foto')
        if isinstance(f, str):
            if not re.fullmatch(r'[a-z0-9:-]{1,60}', f) or (hlavicky is not None and f not in hlavicky): chyba(f'{kde}: neznáma fotka hore „{f}“')
        elif f is not None:
            _nahrata_fotka(f, f'data/katalog.json: {kde}, fotka hore')
            if not f.get('webp'): chyba(f'{kde}: fotka hore bez šírok')
        over_bloky(None, s['bloky'], f'data/katalog.json: {kde}', 'katalog')
    U = K.get('uvod')
    if not isinstance(U, dict) or set(U) - {'sortiment', 'znacky_pas'}: chyba('úvod')
    if 'sortiment' in U: text(U['sortiment'], 2000, 'sortiment')
    p = U.get('znacky_pas')
    if p is not None:
        if not isinstance(p, list) or len(p) > 60: chyba('pás značiek')
        for x in p:
            if not isinstance(x, dict) or set(x) - {'z', 'nazov', 'logo'} or (x.get('z') is not None and not re.fullmatch(r'z[a-f0-9]{6}', str(x['z']))): chyba('pás značiek: značka')
            text(x.get('nazov'), 150, 'pás značiek: názov')
            l = x.get('logo')
            if isinstance(l, dict) and l.get('zdroj') == 'sprava': _nahrata_fotka(l, 'data/katalog.json: pás značiek, logo')
            elif not isinstance(l, dict) or not CESTA_SUBORU.fullmatch(str(l.get('src'))) or '..' in str(l.get('src')) or not all(isinstance(l.get(k), int) and l[k] > 0 for k in ('w', 'h')) or set(l) - {'src', 'w', 'h'}:
                chyba(f'pás značiek: logo {x.get("nazov")}')


POS = re.compile(r'\d{1,3}% \d{1,3}%')   # najdôležitejšie miesto fotky (Subory::posPlati)


def _nahrata_fotka(f, kde, sirky='webp'):
    """Fotka nahratá v správe (tvar Subory::fotkaUcel alebo fotka v časti stránky): rozmery, cesty len k obrázkom webu."""
    def obr(c): return isinstance(c, str) and bool(CESTA_SUBORU.fullmatch(c)) and '..' not in c and not c.endswith(DOKUMENT)
    def zoznam(l): return isinstance(l, list) and len(l) <= 8 and all(isinstance(x, list) and len(x) == 2 and isinstance(x[0], int) and x[0] > 0 and obr(x[1]) for x in l)
    if not isinstance(f, dict) or f.get('zdroj') != 'sprava' or not all(isinstance(f.get(k), int) and f[k] > 0 for k in ('w', 'h')) or not obr(f.get('src')) or not obr(f.get('velka', f.get('src'))) \
       or not zoznam(f.get(sirky) or []) or not zoznam(f.get('avif') or []) or not isinstance(f.get('popis', ''), str) or len(f.get('popis', '')) > 300 \
       or (f.get('pos') or '') != '' and not POS.fullmatch(f['pos']):
        raise ChybaDat(f'{kde}: fotka nahratá v správe')
    for meno, v in (f.get('vyrezy') or {}).items():
        if not re.fullmatch(r'[a-z]{2,10}', meno) or not isinstance(v, dict) or not obr(v.get('src')) or not all(isinstance(v.get(k), int) and v[k] > 0 for k in ('w', 'h')) \
           or not zoznam(v.get('sirky') or []) or not zoznam(v.get('avif') or []):
            raise ChybaDat(f'{kde}: výrez fotky {meno}')


def over_etapa2(D, hlavicky=None):
    """Oprava 4, etapa 2: veľká fotka hore akcie a novinky (hlavicka: názov pripravenej fotky, fotka nahratá v správe alebo
    nič), fotky tovaru akcie (akcie[].fotky) a malá karta novinky s vlastnou nahratou fotkou (karta.vlastna, karta.sirky).
    hlavicky: názvy pripravených fotiek (sprava/kostry/konstanty.json), ak ich volajúci má."""
    def hlavicka(h, kde):
        if h is None or h == '': return
        if isinstance(h, str):
            if not re.fullmatch(r'[a-z0-9:-]{1,60}', h) or (hlavicky is not None and h not in hlavicky): raise ChybaDat(f'{kde}: neznáma fotka hlavičky „{h}“')
            return
        _nahrata_fotka(h, f'{kde}, hlavicka')
        if not h.get('webp'): raise ChybaDat(f'{kde}, hlavicka: fotka bez šírok')
    for a in D['akcie'].get('akcie', []):
        kde = f'data/akcie.json: akcia {a.get("id")}'
        hlavicka(a.get('hlavicka'), kde)
        fotky = a.get('fotky', [])
        if not isinstance(fotky, list) or len(fotky) > 40: raise ChybaDat(f'{kde}: fotky')
        for f in fotky: _nahrata_fotka(f, f'{kde}, fotky')
    for n in D['novinky'].get('novinky', []):
        kde = f'data/novinky.json: novinka {n.get("id")}'
        hlavicka(n.get('hlavicka'), kde)
        k = n.get('karta') or {}
        if 'vlastna' in k and (k['vlastna'] is not True or k.get('druh') != 'foto'): raise ChybaDat(f'{kde}: karta.vlastna')
        s = k.get('sirky')
        if s is not None and (k.get('druh') != 'foto' or not isinstance(s, list) or not 1 <= len(s) <= 4 or any(not isinstance(x, list) or len(x) != 2 or not isinstance(x[0], int) or x[0] <= 0 for x in s)):
            raise ChybaDat(f'{kde}: karta.sirky')


WEB_ATRIBUTY = ('src', 'srcset', 'sizes', 'width', 'height', 'alt', 'style', 'loading', 'decoding', 'fetchpriority')   # pôvodný obrázok (zdroj web)


def _foto_miesta(f, kde, hlavicky=None):
    """Fotka na pevnom mieste stránky (texty.foto_stranok, obrázok Vlastnej dopravy): pôvodná (zdroj web: atribúty dnešného
    obrázka, cesty len k obrázkom webu) alebo nahratá v správe."""
    def obr(c): return isinstance(c, str) and bool(CESTA_SUBORU.fullmatch(c)) and '..' not in c and not c.endswith(DOKUMENT)
    def hodnota(v): return isinstance(v, str) and len(v) <= 600 and not re.search(r'["<>]', v)
    if not isinstance(f, dict): raise ChybaDat(f'{kde}: fotka')
    if f.get('zdroj') == 'sprava': return _nahrata_fotka(f, kde)
    img = f.get('img')
    if f.get('zdroj') != 'web' or set(f) - {'zdroj', 'odkaz', 'avif', 'img'} or not isinstance(img, list) or not 1 <= len(img) <= 12 \
       or any(not isinstance(a, list) or len(a) != 2 or a[0] not in WEB_ATRIBUTY or not hodnota(a[1]) for a in img) or not any(a[0] == 'src' and obr(a[1]) for a in img):
        raise ChybaDat(f'{kde}: pôvodná fotka')
    for a in img:
        if a[0] == 'srcset' and not all(obr(x.strip().rsplit(' ', 1)[0]) for x in a[1].split(',')): raise ChybaDat(f'{kde}: pôvodná fotka, srcset')
    o, av = f.get('odkaz'), f.get('avif')
    if o is not None and (not isinstance(o, dict) or set(o) != {'href', 'cap'} or not obr(o['href']) or not hodnota(o['cap'])): raise ChybaDat(f'{kde}: pôvodná fotka, odkaz')
    if av is not None and (not isinstance(av, dict) or set(av) != {'srcset', 'sizes'} or not hodnota(av['srcset']) or not hodnota(av['sizes'])
                           or not all(obr(x.strip().rsplit(' ', 1)[0]) for x in av['srcset'].split(','))): raise ChybaDat(f'{kde}: pôvodná fotka, avif')


def over_etapa3(D, hlavicky=None):
    """Oprava 4, etapa 3 (vlna 5): vrch hlavných stránok (texty.stranky[stránka].hlava), služby na úvode (uvod_sluzby),
    Vlastná doprava (sluzby_doprava), fotky na stránkach (foto_stranok), obrázok pri službe (sluzby[i][2]), staré albumy
    galérie (zdroj stary-web), album na-webe (verejny false) a značka dalsie_albumy."""
    T = D['texty']
    for p, s in (T.get('stranky') or {}).items() if isinstance(T.get('stranky'), dict) else []:
        h = s.get('hlava') if isinstance(s, dict) else None
        if h is None: continue
        kde = f'data/texty.json: stranky {p}, hlava'
        if not isinstance(h, dict) or set(h) - {'nad', 'h1', 'lede', 'foto'} or not isinstance(h.get('nad', ''), str) or len(h.get('nad', '')) > 60 \
           or not isinstance(h.get('h1'), str) or not 1 <= len(h['h1']) <= 80 or (h.get('lede') is not None and (not isinstance(h['lede'], str) or len(h['lede']) > 300)):
            raise ChybaDat(kde)
        f = h.get('foto')
        if isinstance(f, str):
            if not re.fullmatch(r'[a-z0-9:-]{1,60}', f) or (hlavicky is not None and f not in hlavicky): raise ChybaDat(f'{kde}: neznáma fotka „{f}“')
        elif f is not None:
            _nahrata_fotka(f, f'{kde}, foto')
            if not f.get('webp'): raise ChybaDat(f'{kde}, foto: fotka bez šírok')
    us = T.get('uvod_sluzby')
    if us is not None and (not isinstance(us, list) or len(us) > 12 or any(not isinstance(x, list) or len(x) != 2 or not all(isinstance(y, str) and 0 < len(y) <= 300 for y in x) for x in us)):
        raise ChybaDat('data/texty.json: uvod_sluzby')
    sd = T.get('sluzby_doprava')
    if sd is not None:
        if not isinstance(sd, dict) or set(sd) != {'nadpis', 'text', 'odkaz', 'obr'} or any(not isinstance(sd[k], str) or not sd[k] or len(sd[k]) > 400 for k in ('nadpis', 'text', 'odkaz')):
            raise ChybaDat('data/texty.json: sluzby_doprava')
        _foto_miesta(sd['obr'], 'data/texty.json: sluzby_doprava.obr')
    fs = T.get('foto_stranok')
    if fs is not None:
        if not isinstance(fs, dict) or any(k not in ('kontakt-dvor', 'onas-foto', 'onas-tabula', 'doprava-foto') for k in fs): raise ChybaDat('data/texty.json: foto_stranok')
        for k, f in fs.items(): _foto_miesta(f, f'data/texty.json: foto_stranok.{k}')
    for i, x in enumerate(T.get('sluzby') or []):
        if len(x) == 3 and x[2] is not None: _nahrata_fotka(x[2], f'data/texty.json: sluzby[{i}], obrázok')
    G = D['galeria']; ids = set()
    if not isinstance(G.get('dalsie_albumy', False), bool): raise ChybaDat('data/galeria.json: dalsie_albumy')
    for a in G.get('albumy', []):
        kde = f'data/galeria.json: album {a.get("id")}'
        if not ID.match(str(a.get('id'))) or a['id'] in ids or not isinstance(a.get('nadpis'), str) or not 1 <= len(a['nadpis']) <= 80 or not isinstance(a.get('fotky'), list) \
           or a.get('zdroj') not in (None, 'stary-web') or not isinstance(a.get('verejny', True), bool) or (a['id'] == 'na-webe') == a.get('verejny', True):
            raise ChybaDat(kde)
        ids.add(a['id']); fid = set()
        for f in a['fotky']:
            if not isinstance(f, dict) or not isinstance(f.get('id', ''), str) or f.get('id') in fid: raise ChybaDat(f'{kde}: fotka {f.get("id") if isinstance(f, dict) else f}')
            fid.add(f.get('id'))
            if f.get('zdroj') == 'stary-web' and (not all(isinstance(f.get(k), int) and f[k] > 0 for k in ('w', 'h')) or not isinstance(f.get('popis'), str) or not isinstance(f.get('cap', ''), str)):
                raise ChybaDat(f'{kde}: fotka {f.get("id")}')


def over(D):
    """Základná kontrola tvaru dát (podrobné kontroly robí správa pred zverejnením)."""
    over_texty(D)
    f = D['firma']
    for k in ('majitel', 'ulica', 'mesto', 'mobil', 'mobil_tel', 'pevna', 'pevna_tel', 'email', 'ico', 'dic', 'mapa', 'kontakt_popis'):
        if not isinstance(f.get(k), str) or not f[k]: raise ChybaDat(f'data/firma.json: chýba {k}')
    # údaje firmy sa nahrádzajú aj v HTML mimo oblastí (Kontakt::pary): odkaz na mapu len bez úvodzoviek a zátvoriek < >
    if not re.fullmatch(r'https://[a-z0-9.-]+\.[a-z]{2,}(/[A-Za-z0-9._~:/?#@!$&()*+,;=%-]*)?', f['mapa']): raise ChybaDat('data/firma.json: mapa')
    if not re.fullmatch(r'[0-9]{3} [0-9]{2} \S.*', f['mesto']) or not re.fullmatch(r'[0-9]{6,8}', f['ico']) or not re.fullmatch(r'(SK)?[0-9]{10}', f['dic']): raise ChybaDat('data/firma.json: PSČ a mesto, IČO alebo DIČ')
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
    over_faza3(D)
    over_etapa2(D)
    over_etapa3(D)
    for kat, zoz in D['novinky'].get('kategorie', {}).items():   # stránka katalógu v hocijakej hĺbke stromu
        if not re.fullmatch(r'katalog/[a-z0-9-]+(/[a-z0-9-]+){0,2}\.html', kat) or any(i not in ids for i in zoz): raise ChybaDat(f'data/novinky.json: kategória {kat}')
    for a in D['galeria'].get('albumy', []):
        if not ID.match(str(a.get('id'))): raise ChybaDat(f'data/galeria.json: album {a.get("id")}')
        for f in a.get('fotky', []):   # údaje v obrázku (Máriove grafiky): len známe kľúče (vykreslenie.udaje_platia)
            if any(k not in ('hodiny', 'mobil', 'pevna', 'email', 'ulica', 'psc', 'mesto', 'majitel', 'zlava') for k in f.get('plati_pri') or []):
                raise ChybaDat(f'data/galeria.json: fotka {f.get("id")}, plati_pri {f.get("plati_pri")}')
    for meno in ('novinky', 'galeria', 'akcie', 'stranky', 'katalog'):
        for c, t in _texty(D[meno]):
            k = c.rsplit('.', 1)[-1].split('[')[0]
            if k in ('src', 'velka', 'subor') or (k in ('webp', 'avif', 'sirky') and t.startswith(('img/', 'pdf/'))):
                if k == 'subor' and je_url(t): continue   # dokument mimo webu (PDF u výrobcu)
                if not CESTA_SUBORU.fullmatch(t) or '..' in t: raise ChybaDat(f'data/{meno}.json{c}: cesta k súboru „{t}“')
    over_katalog(D)
    T = D['texty']
    for k in ('uvod_lede', 'sluzby_uvod'):
        if not isinstance(T.get(k), str) or not T[k]: raise ChybaDat(f'data/texty.json: {k}')
    for k in ('sluzby', 'doprava'):   # služba môže mať aj vlastný obrázok (tretí prvok, etapa 3)
        if not T.get(k) or any(len(x) not in ((2, 3) if k == 'sluzby' else (2,)) for x in T[k]): raise ChybaDat(f'data/texty.json: {k}')
