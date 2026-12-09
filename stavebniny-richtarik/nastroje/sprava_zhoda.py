#!/usr/bin/env python3
"""Brány správy webu.

  python3 nastroje/sprava_zhoda.py                 Python = PHP: všetky oblasti, typografia na textoch webu a dát,
                                                   šablóny, popisy akcií, záznamy hľadania (potrebuje php v PATH)
  python3 nastroje/sprava_zhoda.py --referencia D  verejné súbory bez značiek oblastí = referenčný výstup v D
                                                   (bez lastmod v sitemap.xml; index.html: karty akcií s typografiou)
Návratový kód 0 = zhoda. build.py volá prvú bránu na konci, ak je php dostupné (inak len upozorní).
"""
import html, json, os, re, shutil, subprocess, sys, tempfile
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, ROOT)


def pripady():
    import texty
    from nastroje import sablona, vykreslenie as V
    import data_sprava
    D = data_sprava.nacitaj(ROOT)
    P = {'typografia': [], 'txt': [], 'sablona': [], 'popis': [], 'hladanie': [], 'json': [], 'quote': []}
    texty_webu = set()
    for kor, dirs, subory in os.walk(ROOT):
        dirs[:] = [x for x in dirs if x not in ('img', 'pdf', 'subory', 'zdroj', 'nasadenie', '__pycache__', '.git', 'sprava', 'data', 'nastroje', 'asistent')]
        for f in subory:
            if f.endswith('.html'):
                t = open(os.path.join(kor, f), encoding='utf-8').read()
                for c in re.split(r'<script\b.*?</script>|<style\b.*?</style>|<[^>]+>', t, flags=re.S):
                    c = html.unescape(c)
                    if c.strip(): texty_webu.add(c)
    def zber(o):
        if isinstance(o, str): yield o
        elif isinstance(o, list):
            for x in o: yield from zber(x)
        elif isinstance(o, dict):
            for x in o.values(): yield from zber(x)
    data = set(zber([D['akcie'], D['cennik'], D['caste'], D['firma']]))
    navyse = ['CEMENT PORTLAND 42,5 R, VÁPNO A PIESOK', 'Cena 5,- Eur s dph', 'Rozmer 50x25x20 cm, 12m2 a 3m3', 'Super cena!!! Volajte...',
              'Vy aj Vám ponúkame - Vaše', 'TONDACH FIGARO, BOBROVKA', 'dlažba 20 x 10 x 4  ,cena 10.45 €', 'Platí do 31.12.2026 !', '( zátvorka )',
              'mm2 m3 +5 oC 3kg 4ks', 'Porfix alebo PORFIX a YTONG', 'V SUPER CENÁCH aj v super cene',
              # text, aký napíše majiteľ v správe: značky veľkými písmenami (v texte z údajov ostávajú, vo vykreslení starých textov nie)
              'Omietky KNAUF a WEBER', 'Na sklade máme omietky WEBER a KNAUF, strešné okná VELUX a FAKRO aj tehly POROTHERM.',
              'Tehly POROTHERM, tvárnice YTONG, lepidlá BAUMIT a MAPEI. Cement CEMEX a omietky HASIT máme skladom.', 'AKCIA na dlažbu CITY STONE DESIGN']
    for s in sorted(texty_webu) + navyse:
        P['typografia'].append([s, texty._typografia(s)])
    for s in sorted(data) + navyse:
        P['txt'].append([s, V.txt(s)])
    for t, d in json.load(open(os.path.join(ROOT, 'sprava', 'testy', 'sablona-pripady.json'), encoding='utf-8')):
        P['sablona'].append([t, d, sablona.vyplnit(t, d)])
    for a in D['akcie']['akcie']:
        if a['stranka']:
            P['popis'].append([a['seo']['h1'], 'akcia', a['karta'], None, texty.popis('neexistuje.html', a['seo']['h1'], 'akcia', a['karta'])])
            P['popis'].append([a['nazov'], 'akcia', '', None, texty.popis('neexistuje.html', a['nazov'], 'akcia', '')])
    P['popis'].append(['Hutný materiál', 'kategoria', 'Oceľ a siete.', None, texty.popis('x.html', 'Hutný materiál', 'kategoria', 'Oceľ a siete.')])
    for e in json.load(open(os.path.join(ROOT, 'assets', 'index.json'), encoding='utf-8')):
        P['hladanie'].append([e['p'], json.dumps(e, ensure_ascii=False, separators=(',', ':'))])
    for o, k in ([D['firma'], False], [{'a': 'x\n"\\\x01/</'}, True], [[1, None, True, 'ž'], False]):
        P['json'].append([o, json.dumps(o, ensure_ascii=False, separators=(',', ':') if k else None), k])
    from urllib.parse import quote
    for s in ['Akcia Cement 325 R a 425 R', 'a/b ž&?#~_.-', 'Okná a schody Fakro so zľavou 20 %']:
        P['quote'].append([s, quote(s)])
    P['oblasti'] = oblasti_varianty(D)
    P['asistent'] = asistent_varianty(D)
    P['bloky'] = bloky_varianty()
    P['hlavicky'] = hlavicky_varianty()
    P['pravidla'] = pravidla_blokov()
    return P


def bloky_varianty():
    """Rozšírenia blokov pre katalóg (oprava 4): hviezdička ako \\* vedľa tučného písma, odkaz na PDF mimo webu, celá
    adresa v odkaze, spájanie blokov bez nového riadka. [[bloky, cesta, spoj, výstup Pythonu], …]"""
    from nastroje import vykreslenie as V
    hv = [{'id': 'aaaaaa', 'typ': 'nadpis', 'velkost': 2, 'text': 'UNI\\*\\*\\* PLUS'},
          {'id': 'bbbbbb', 'typ': 'text', 'obal': 'div', 'odseky': ['Norma DIN 5034-1\\* a **tučné** slovo', '\\***tučné** hneď za hviezdičkou', 'Bez hviezdičky & „úvodzovky“']},
          {'id': 'cccccc', 'typ': 'zoznam', 'polozky': ['5 \\* 3 = 15', '**a** \\* **b**', '\\*\\*\\*\\*']},
          {'id': 'dddddd', 'typ': 'tabulka', 'riadky': [[{'t': '**Parameter**\\*', 'h': True}, {'t': 'hodnota\\*'}]]},
          {'id': 'eeeeee', 'typ': 'cennik', 'nadpis': 'Cenník\\*', 'polozky': [{'nazov': 'Tvárnica\\*', 'pozn': '\\* bez palety', 'cena': '2,40 €/ks'}], 'poznamka': '\\* cena bez palety'}]
    pdf = [{'id': 'ffffff', 'typ': 'pdf', 'odkazy': [{'subor': 'http://www.tondach.sk/obrazky/download/prehlad-produktov-2009.pdf', 'text': 'Prehľad výrobkov (PDF)'},
                                                      {'subor': 'pdf/662.pdf', 'text': 'Cenník\\* (PDF)'}, {'subor': 'subory/navod.doc', 'typ': 'DOC', 'text': 'Návod'},
                                                      {'subor': 'https://www.schiedel.sk/a?b=1&c=2', 'text': 'Adresa so znakom &'}]},
           {'id': 'abcdef', 'typ': 'vyrobky', 'styl': 'arts', 'polozky': [{'druh': 'clanok', 'nazov': 'Komín UNI\\*\\*\\* PLUS', 'nadpis': 'h3', 'fotky': [], 'texty': [{'t': 'Text\\*'}], 'zoznam': ['bod\\*'],
                                                                        'parametre': [['Norma\\*', 'DIN\\*']], 'pdf': [{'subor': 'http://www.tondach.sk/x.pdf', 'text': 'List'}]}]}]
    von = []
    for bl in (hv, pdf, hv + pdf):
        for cesta in ('letak.html', 'katalog/stresne-kritiny/tondach.html', 'katalog/a/b/c.html'):
            for spoj in ('\n', ''):
                von.append([bl, cesta, spoj, V.bloky_html(bl, cesta, spoj)])
    return von


NAHRATA_HLAVICKA = {'zdroj': 'sprava', 'ucel': 'hlavicka', 'id': '1a2b3c4d', 'src': 'img/s/2026/12/strecha-1a2b3c4d-2400.webp', 'velka': 'img/s/2026/12/strecha-1a2b3c4d-2400.webp',
                    'webp': [[600, 'img/s/2026/12/strecha-1a2b3c4d-600.webp'], [1200, 'img/s/2026/12/strecha-1a2b3c4d-1200.webp'], [2400, 'img/s/2026/12/strecha-1a2b3c4d-2400.webp']],
                    'avif': [[600, 'img/s/2026/12/strecha-1a2b3c4d-600.avif'], [1200, 'img/s/2026/12/strecha-1a2b3c4d-1200.avif'], [2400, 'img/s/2026/12/strecha-1a2b3c4d-2400.avif']],
                    'w': 2400, 'h': 1601, 'pos': '30% 70%', 'popis': 'Strecha „Kingas“ & plech',
                    'vyrezy': {'tel': {'src': 'img/s/2026/12/strecha-1a2b3c4d-tel-720.webp', 'w': 720, 'h': 468, 'avif': [[720, 'img/s/2026/12/strecha-1a2b3c4d-tel-720.avif']]}}}


def nahrate_hlavicky():
    """Veľká fotka hore nahratá v správe v tvaroch, aké vyrobí Subory::fotkaUcel: všetky šírky s AVIF a výrezom pre telefón,
    server bez AVIF, úzka fotka (jedna šírka, výrez užší než 720 px), bez miesta pos a bez popisu, poškodený objekt."""
    import copy
    h = NAHRATA_HLAVICKA
    bez_avif = copy.deepcopy(h); del bez_avif['avif']; del bez_avif['vyrezy']['tel']['avif']; bez_avif['pos'] = ''; bez_avif['popis'] = ''
    uzka = {'zdroj': 'sprava', 'ucel': 'hlavicka', 'id': '5e6f7a8b', 'src': 'img/s/2026/12/mala-5e6f7a8b-500.webp', 'velka': 'img/s/2026/12/mala-5e6f7a8b-500.webp',
            'webp': [[500, 'img/s/2026/12/mala-5e6f7a8b-500.webp']], 'w': 500, 'h': 333, 'pos': '', 'popis': '',
            'vyrezy': {'tel': {'src': 'img/s/2026/12/mala-5e6f7a8b-tel-500.webp', 'w': 500, 'h': 325}}}
    stvorec = dict(copy.deepcopy(h), w=2400, h=2399, pos='100% 0%')   # výška obrázka 1200 px sa ráta rovnako v PHP aj v Pythone
    return [h, bez_avif, uzka, stvorec, dict(copy.deepcopy(h), vyrezy={}), {'zdroj': 'sprava', 'webp': []}, {'zdroj': 'web'}]


def hlavicky_varianty():
    """Veľká fotka hore (oprava 4, etapa 2): každá pripravená fotka z konštánt a fotky nahraté v správe pre stránku
    v hĺbke 0, 1 a 2; pripravená fotka v hĺbke 1 musí byť do bajtu hotové HTML z konštánt. [[fotka, cesta, výstup Pythonu], …]"""
    from nastroje import vykreslenie as V
    K = json.load(open(os.path.join(ROOT, 'sprava', 'kostry', 'konstanty.json'), encoding='utf-8'))
    D = {'k': K}; von = []
    for sp, x in K['hlavicky'].items():
        for cesta in ('sluzby.html', 'akcie/cement-325-r.html', 'katalog/murovaci-material/ytong.html'):
            v = V.hlavicka_foto(D, sp, cesta)
            if cesta.count('/') == 1 and v != x['html']: raise SystemExit(f'sprava_zhoda: pripravená fotka hlavičky {sp} sa v hĺbke 1 líši od hotového HTML v konštantách')
            von.append([sp, cesta, v])
    for h in nahrate_hlavicky() + ['neexistuje', None, '']:
        for cesta in ('index.html', 'novinky/nova.html', 'katalog/a/b.html'):
            von.append([h, cesta, V.hlavicka_foto(D, h, cesta)])
    return von


def pravidla_blokov():
    """Dĺžky textov podľa kontextu a zoznamy ciest a adries, ktoré údaje prijmú alebo odmietnu (data_sprava = Bloky.php).
    {'limity': {kontext: {…}}, 'cesty': [[cesta, prijatá], …], 'adresy': [[adresa, prijatá], …]}"""
    import data_sprava
    cesty = ['img/p/571.webp', 'img/s/2026/12/a-1a2b3c4d-1200.avif', 'img/loga/ytong.png', 'img/p/12.jpg', 'pdf/662.pdf', 'subory/navod.doc', 'subory/video.mp4',
             '../img/p/1.webp', 'img/../sprava/index.php', 'img/a.php', 'img/a.svg', 'IMG/a.webp', 'img/a.WEBP', 'sprava/index.php', 'subory/a.exe', 'http://x.sk/img/a.webp',
             'img/a b.webp', 'img/a.webp?x=1', '/img/a.webp', 'img/a.webp\n', '']
    adresy = ['http://www.ytong.sk', 'https://www.murexin.com/', 'https://www.schiedel.sk/a?b=1&c=2', 'HTTPS://WWW.FAKRO.SK/x.pdf', 'http://www.tondach.sk/obrazky/download/prehlad-produktov-2009.pdf',
              'javascript:alert(1)', 'JaVaScRiPt:alert(1)', ' javascript:alert(1)', 'data:text/html,<script>', '//evil.sk/x', 'http://x"onerror=alert(1)', 'https://x.sk/a b',
              'https://x.sk/<script>', 'https://', 'ftp://x.sk/a', 'mailto:a@b.sk', 'www.ytong.sk', 'https://x.sk/a\n', 'http://x.sk/' + 'a' * 300, '']
    return {'limity': {k: data_sprava.limity(k) for k in ('novinka', 'cast', 'katalog')},
            'cesty': [[c, bool(data_sprava.CESTA_SUBORU.fullmatch(c))] for c in cesty], 'adresy': [[a, data_sprava.je_url(a)] for a in adresy]}


def chybajuce_udaje():
    """prepis: oblasť, ktorej údaje chýbajú (ChybajuUdaje), ostáva do bajtu, ako je; ostatné oblasti sa vykreslia. Vráti
    zoznam chýb (to isté skúša v PHP sprava/testy/jednotky.php na skúšobnej oblasti)."""
    from nastroje import vykreslenie as V
    povodne = V.vykresli; zle = []
    def vykresli(oid, cesta, D):
        if oid == 'bez-udajov': raise V.ChybajuUdaje(oid)
        return 'NOVÉ' if oid == 's-udajmi' else povodne(oid, cesta, D)
    V.vykresli = vykresli
    try:
        for konce in ('\n', '\r\n'):
            t = konce.join(['<h1>', '<!--s:bez-udajov--><span>Nadpis', 'ostáva</span><!--/s:bez-udajov-->', '<!--s:s-udajmi-->staré<!--/s:s-udajmi-->', '</h1>', ''])
            n = V.prepis(t, 'x.html', {})
            if n != t.replace('staré', 'NOVÉ'): zle.append('prepis zmenil oblasť bez údajov alebo nevykreslil oblasť s údajmi (' + repr(konce) + ')')
            # osamelý CR na konci oblasti (staršia správa 7c2e3cd6): ostáva aj v zmenenej oblasti (Vykreslenie::prepis rovnako)
            t = t.replace('staré<!--/s:s-udajmi-->', 'staré\r<!--/s:s-udajmi-->')
            n = V.prepis(t, 'x.html', {})
            if n != t.replace('staré', 'NOVÉ'): zle.append('prepis: osamelý CR na konci zmenenej oblasti sa stratil (' + repr(konce) + ')')
    finally:
        V.vykresli = povodne
    return zle


def velke_pismena(P):
    """Text z údajov správy napísaný veľkými písmenami ostáva veľkými: vo vykreslení oblasti (vykreslenie.txt) aj po úprave
    celej stránky pri zápise v build.py (opravy_stranky, texty.uprav) – inak by sa stránka z build.py líšila od správy.
    Mimo oblastí platí pravidlo starých textov webu ďalej. Vráti (počet kontrol, zoznam chýb)."""
    import texty
    from nastroje import vykreslenie as V
    zle = []; n = 0
    def over(co, podm):
        nonlocal n
        n += 1
        if not podm: zle.append(co)
    veta = 'Omietky KNAUF a WEBER, tvárnice YTONG a PORFIX, dlažba CITY STONE DESIGN'
    over('vykreslenie.txt mení veľké písmená', V.txt(veta) == veta)
    over('pravidlo starých textov sa zmenilo', texty._typografia(texty.opravy(veta)) == 'Omietky knauf a weber, tvárnice Ytong a Porfix, dlažba City Stone Design')
    stranka = f'<title>{veta}</title><p>{veta}</p><img alt="{veta}">'
    v_oblasti = V.oblast('skuska', stranka)
    po = texty.uprav(texty.opravy_stranky(stranka + v_oblasti + stranka))
    over('zápis stránky mení veľké písmená v oblasti správy', v_oblasti in po)
    over('zápis stránky mimo oblasti nepoužil pravidlo starých textov', po.count('<p>Omietky knauf a weber, tvárnice Ytong a Porfix, dlažba City Stone Design</p>') == 2)
    for oid, c, von, *_ in P['oblasti'][0]:
        if 'KNAUF' not in von: continue
        over(f'oblasť {oid} ({c}): text s veľkými písmenami sa pri zápise stránky zmenil', texty.uprav(texty.opravy_stranky(V.oblast(oid, von))) == V.oblast(oid, von))
        over(f'oblasť {oid} ({c}): veľké písmená sa stratili', not re.search(r'\b(knauf|weber|porotherm|mapei|cemex|Ytong|Porfix|Baumit|Velux)\b', re.sub(r'(?:href|src|srcset|content)="[^"]*(?:/|\.html|\.webp)[^"]*"', '', von)))
    return n, zle


def asistent_varianty(D):
    """Znalosti a okno asistenta po zmene hodín (R-1) a odpovede k novinkám (zmenená odpoveď o cene, skrytá novinka, nová
    novinka v zozname noviniek): Python aj PHP musia vyrobiť ten istý text z tých istých súborov."""
    import copy
    from nastroje import vykreslenie as V
    K = json.load(open(os.path.join(ROOT, 'sprava', 'kostry', 'konstanty.json'), encoding='utf-8'))
    X = copy.deepcopy(dict(D, k=K)); X.pop('verzia', None)
    X['firma']['hodiny'][-1]['do'] = '11:30'
    von = []
    for c in V.ASISTENT_OTAZKY + (V.ASISTENT_ZNALOSTI,) + V.ASISTENT_JS:
        f = os.path.join(ROOT, c)
        if not os.path.exists(f): continue
        t = open(f, encoding='utf-8').read()
        n = V.asistent_znalosti(X, t) if c.endswith('.md') else V.asistent_js(X, t) if c.endswith('.js') else V.asistent_otazky(X, t)
        von.append([c, t, n])
    N = copy.deepcopy(dict(D, k=K)); N.pop('verzia', None)
    for n in N['novinky']['novinky']:
        if n['id'] == 'dekoracne-kamene': n['asistent'] = dict(n.get('asistent') or {'id': 'novinky-kamene'}, odpoved='Dekoračné kamene „biele“ & iné: 11,90 € za vrece, kôra od 7,90 €.')
        if n['id'] in ('delap-ohybny-kamenny-obklad', 'ekostyren'): n['viditelna'] = False
    N['novinky']['novinky'].insert(0, {'id': 'palety-eur', 'stranka': 'novinky/palety-eur.html', 'zdroj': 'sprava', 'viditelna': True, 'nazov': 'Palety EUR & „iné“', 'popis': 'Palety.',
                                      'karta': {'druh': 'prazdna'}, 'seo': {'h1': 'Palety EUR', 'titulok': 'Palety EUR', 'popis': 'Palety.'}, 'bloky': []})
    for c in V.ASISTENT_OTAZKY:
        f = os.path.join(ROOT, c)
        if not os.path.exists(f): continue
        t = open(f, encoding='utf-8').read()
        von.append([c, t, V.asistent_otazky(N, t), N])
    # fáza 2: zmenené percentá zliav so zákazníckou kartou – odpovede chatu o zľavách (časté otázky s premennými) ich prevezmú
    if V.zlavy(D):
        Z = copy.deepcopy(dict(D, k=K)); Z.pop('verzia', None)
        Z['cennik']['zlavy'] = dict(Z['cennik']['zlavy'], hotovost='6', karta='3')
        for c in V.ASISTENT_OTAZKY:
            f = os.path.join(ROOT, c)
            if os.path.exists(f): t = open(f, encoding='utf-8').read(); von.append([c, t, V.asistent_otazky(Z, t), Z])
    return [von, X]


def oblasti_varianty(D):
    """Oblasti vykreslené z pozmenených dát, aké vyrobí správa (oznam k hodinám, ceny zadané v správe, nová novinka
    s textom, fotkami a PDF, skrytá novinka, nahratá fotka v galérii, zmenené texty a telefón): [oid, cesta, D, výstup]."""
    import copy, json as _j
    from nastroje import vykreslenie as V
    K = _j.load(open(os.path.join(ROOT, 'sprava', 'kostry', 'konstanty.json'), encoding='utf-8'))
    X = copy.deepcopy(dict(D, k=K)); X.pop('verzia', None)
    X['firma']['vynimky'] = [{'od': '2026-12-31', 'do': '2026-12-31', 'zatvorene': False, 'cas_od': '07:00', 'cas_do': '11:30', 'nazov': 'Silvester'},
                             {'od': '2026-12-24', 'do': '2027-01-01', 'zatvorene': True, 'nazov': ''}]
    a = next(x for x in X['akcie']['akcie'] if x['ceny'])
    a['ceny_zadane'] = '13. 11. 2026'; a['cennik'] = None; a['ceny'][0]['riadky'][0][1] = '4,59 €/vrece'
    f = {'id': 'f1', 'popis': 'Nová fotka „predajne“ & <skúška>', 'velka': 'img/s/2026/11/foto-1a2b3c4d-1200.webp', 'src': 'img/s/2026/11/foto-1a2b3c4d-1200.webp',
         'w': 1200, 'h': 900, 'pos': '', 'webp': [[600, 'img/s/2026/11/foto-1a2b3c4d-600.webp'], [1200, 'img/s/2026/11/foto-1a2b3c4d-1200.webp']], 'avif': [], 'viditelna': True, 'zdroj': 'sprava'}
    X['galeria']['albumy'][0]['fotky'].insert(0, dict(f)); X['galeria']['albumy'][0]['fotky'][3]['viditelna'] = False
    # názov, popis a text novinky so značkami napísanými veľkými písmenami: na webe ostávajú, ako ich majiteľ napísal
    nova = {'id': 'nova-novinka', 'stranka': 'novinky/nova-novinka.html', 'zdroj': 'sprava', 'viditelna': True, 'verzia': 1, 'nazov': 'Omietky KNAUF a WEBER',
            'popis': 'Krátky popis novej novinky s cenou 4,59 € za vrece, tehly POROTHERM a tvárnice YTONG.', 'na_uvode': True, 'popis_uvod': None,
            'karta': {'druh': 'foto', 'src': f['src'], 'w': 1200, 'h': 900}, 'hlavicka': 'zahrada',
            'seo': {'h1': 'Omietky KNAUF a WEBER', 'titulok': 'Omietky KNAUF a PORFIX', 'popis': 'Popis pre Google: omietky WEBER a tvárnice YTONG'},
            'odseky': ['Prvý odsek „s úvodzovkami“ a 25 kg.', 'Druhý odsek: lepidlá BAUMIT a MAPEI, cement CEMEX, strešné okná VELUX.'], 'fotky': [dict(f), dict(f, id='f2', avif=[[600, 'img/s/2026/11/foto-1a2b3c4d-600.avif']])],
            'pdf': [{'subor': 'pdf/s/2026/11/letak-1a2b3c4d.pdf', 'text': 'Leták novinky (PDF, 13. 11. 2026)'}]}
    X['novinky']['novinky'].insert(0, nova); X['novinky']['novinky'][2]['viditelna'] = False
    X['novinky']['kategorie']['katalog/dlazby.html'] = ['nova-novinka'] + X['novinky']['kategorie']['katalog/dlazby.html']
    X['texty']['sluzby'][0] = ['Nový názov služby', 'Nový popis so {telefon} a „úvodzovkami“.']
    X['texty']['onas'] = ['Jeden odsek o nás.']; X['texty']['uvod_lede'] = 'Iná veta na úvode.'
    X['firma']['mobil'] = '0911 222 333'; X['firma']['mobil_tel'] = '+421911222333'
    von = []
    skryta = X['novinky']['novinky'][2]['stranka']
    for oid, c in [('hodiny-pata', 'kontakt.html'), ('hodiny-kontakt', 'kontakt.html'), ('hodiny-uvod', 'index.html'), ('ld-firma', 'kontakt.html'),
                   ('akcia-telo', a['stranka']), ('faq', 'caste-otazky.html'), ('faq-ld', 'caste-otazky.html'), ('novinky-index', 'novinky/index.html'),
                   ('uvod-novinky', 'index.html'), ('novinky-kat', 'katalog/dlazby.html'), ('hlavicka', 'novinky/nova-novinka.html'), ('meta', 'novinky/nova-novinka.html'),
                   ('ld-omrvinky', 'novinky/nova-novinka.html'), ('novinka-doplnok', 'novinky/nova-novinka.html'), ('hlavicka', skryta), ('meta', skryta),
                   ('galeria-predajna', 'galeria/index.html'), ('sluzby-polozky', 'sluzby.html'), ('sluzby-kontakt', 'sluzby.html'),
                   ('uvod-karta', 'index.html'), ('uvod-karta-mini', 'index.html'), ('kontakt-tabula', 'kontakt.html'), ('pata-grafika', 'kontakt.html'), ('pata-grafika', 'katalog/dlazby.html'), ('pata-grafika', '404.html'),
                   ('doprava-polozky', 'doprava.html'), ('onas-text', 'o-nas.html'), ('uvod-lede', 'index.html'), ('sluzby-lede', 'sluzby.html'),
                   # Máriove grafiky s údajom v obrázku: zmenený mobil skryje tabuľu s kontaktom, vizitku, kartu a leták so sortimentom
                   ('galeria-letaky', 'letak.html'), ('galeria-grafika', 'galeria/index.html'), ('sluzby-zlavy', 'sluzby.html')]:
        von.append([oid, c, V.vykresli(oid, c, X)])
    # karty Kontaktu: zmenený mobil (obrázok Zavolajte nám zmizne) a zvlášť zmenený e-mail (zmizne obrázok Napíšte nám)
    von.append(['kontakt-karty', 'kontakt.html', V.vykresli('kontakt-karty', 'kontakt.html', X)])
    E = copy.deepcopy(dict(D, k=K)); E.pop('verzia', None); E['firma']['email'] = 'predajna@stavebniny.example'
    von.append(['kontakt-karty', 'kontakt.html', V.vykresli('kontakt-karty', 'kontakt.html', E), E])
    # zmenené hodiny: obrázok hodín na Kontakte, leták „Prečo nakupovať“ a tabuľa s otváracou dobou zmiznú
    H = copy.deepcopy(dict(D, k=K)); H.pop('verzia', None); H['firma']['hodiny'][-1]['do'] = '11:30'
    for oid, c in [('hodiny-kontakt', 'kontakt.html'), ('galeria-letaky', 'letak.html'), ('galeria-grafika', 'galeria/index.html'), ('kontakt-tabula', 'kontakt.html')]:
        von.append([oid, c, V.vykresli(oid, c, H), H])
    # zmenená ulica: 3D karta na úvode a na Službách ustúpi plochej karte, tabuľa na Kontakte zmizne (pokyny majiteľa 17. 11. 2026)
    U = copy.deepcopy(dict(D, k=K)); U.pop('verzia', None); U['firma']['ulica'] = 'Novozámocká 70'
    for oid, c in [('uvod-karta', 'index.html'), ('uvod-karta-mini', 'index.html'), ('sluzby-zlavy', 'sluzby.html'), ('kontakt-tabula', 'kontakt.html'), ('sluzby-kontakt', 'sluzby.html'), ('pata-grafika', 'katalog/dlazby.html'), ('pata-grafika', 'index.html')]:
        von.append([oid, c, V.vykresli(oid, c, U), U])
    # služby: premenovaná služba bez slova piktogramu je bez obrázka; slovo „výpočet“ v dvoch službách – obrázok len pri prvej
    S = copy.deepcopy(dict(D, k=K)); S.pop('verzia', None)
    S['texty']['sluzby'][1][0] = 'Spotreba materiálu zadarmo'; S['texty']['sluzby'][0][0] = 'Výpočet a doprava'; S['texty']['sluzby'][2][0] = 'Výpočet tepelných strát'
    von.append(['sluzby-polozky', 'sluzby.html', V.vykresli('sluzby-polozky', 'sluzby.html', S), S])
    # zmenená zľava (bez 3,3 %): karta zliav na Službách bez obrázka; skryté všetky letáky: časť Letáky a bannery zmizne celá
    Z = copy.deepcopy(dict(D, k=K)); Z.pop('verzia', None); Z['cennik']['zlava'] = 'Zľava so zákazníckou kartou: 5 % pri platbe v hotovosti, 3 % pri platbe kartou (cenník {datum}).'
    for f in next(a for a in Z['galeria']['albumy'] if a['id'] == 'letaky')['fotky']: f['viditelna'] = False
    for oid, c in [('sluzby-zlavy', 'sluzby.html'), ('galeria-letaky', 'letak.html'), ('sluzby-polozky', 'sluzby.html')]:
        von.append([oid, c, V.vykresli(oid, c, Z), Z])
    # karty akcií (Mário 18. 11. 2026): fotka tovaru (nahlad.foto) aj miniatúra letáku, karta bez stránky s obrázkom aj bez
    A = copy.deepcopy(dict(D, k=K)); A.pop('verzia', None)
    for x in A['akcie']['akcie']:
        if x['id'] == 'pezinska-tehla-termobrik': x['nahlad'] = {'src': 'img/p/1078-400.webp', 'w': 400, 'h': 566}
        if x['id'] == 'dlazby': x['nahlad'] = {'src': 'img/akcie/garaz-karta-300.webp', 'w': 300, 'h': 305, 'foto': True}
        if x['id'] == 'garaze-zahradne-domceky': x['nahlad'] = None
    for oid, c in [('akcie-index', 'akcie/index.html'), ('uvod-akcie', 'index.html')]:
        von.append([oid, c, V.vykresli(oid, c, A), A])
    # obsah novinky v blokoch (schéma 2): upravený cenník (nový riadok, cena s „od“, **tučné**, &, „úvodzovky“), karta
    # s najnižšou cenou z cenníka (auto), skrytá novinka s blokmi (prázdny obsah) a nová novinka zo správy so všetkými
    # druhmi blokov vrátane nahratých fotiek (vo fotkách aj vo výrobku a v článku); riadok cenníka bez € („5 %“) karta nepočíta
    B = copy.deepcopy(dict(D, k=K)); B.pop('verzia', None)
    kam = next(n for n in B['novinky']['novinky'] if n['id'] == 'dekoracne-kamene')
    cen = next(b for b in kam['bloky'] if b['typ'] == 'cennik')
    cen['polozky'][0]['cena'] = '11,90 €'
    cen['polozky'].append({'nazov': 'Kamenná kôra **10-20 cm** & „biela“', 'pozn': 'vrece 25 kg, cena s DPH', 'cena': 'od 7,40 €/m²'})
    cen['poznamka'] = 'Ceny s DPH, **platia do vypredania** & „kým trvá zásoba“.'
    kam['karta']['auto'] = True
    kam['popis_uvod'] = 'Text na úvodnej stránke „kamene“ & kôra za 7,40 €.'   # 1b: text na úvode z vlastného poľa
    bet = next(n for n in B['novinky']['novinky'] if n['id'] == 'betonove-vyrobky')
    bet['karta'] = {'druh': 'cena', 'nad': 'Betónové „výrobky“', 'cena': 'od 12 €', 'pod': '', 'auto': False}   # ručná cena na karte, bez textu pod cenou
    next(n for n in B['novinky']['novinky'] if n['id'] == 'ekostyren')['viditelna'] = False
    nf = {'zdroj': 'sprava', 'velka': 'img/s/2026/11/foto-1a2b3c4d-1200.webp', 'src': 'img/s/2026/11/foto-1a2b3c4d-1200.webp', 'w': 1200, 'h': 900,
          'webp': [[600, 'img/s/2026/11/foto-1a2b3c4d-600.webp'], [1200, 'img/s/2026/11/foto-1a2b3c4d-1200.webp']], 'avif': [[600, 'img/s/2026/11/foto-1a2b3c4d-600.avif']],
          'popis': 'Nová fotka „palety“ & iné'}
    stara = {'src': 'img/p/660.webp', 'w': 640, 'h': 480, 'alt': 'Šalovacie diely „DT“', 'lupa': 'cap', 'cap': 'Betónové výrobky & iné'}
    bloky = [{'id': 'a1b2c3', 'typ': 'cennik', 'nadpis': 'Cenník palety', 'podnadpis': 'ceny za kus', 'polozky': [{'nazov': 'Paleta EUR', 'pozn': 'kus, cena s DPH', 'cena': '12,50 €'},
              {'nazov': 'Paleta **nevratná**', 'pozn': '', 'cena': 'na dopyt'}, {'nazov': 'Paleta 1 200 kg', 'pozn': 'kus', 'cena': '1 250,00 €'},
              {'nazov': 'Zľava pri odbere', 'pozn': '', 'cena': '5 %'}], 'poznamka': 'Ceny platia pri odbere nad 10 kusov.'},
             {'id': 'b2c3d4', 'typ': 'fotky', 'fotky': [dict(nf), dict(nf, avif=[], popis=''), dict(stara, siroka=True, popis='Popis **pod** fotkou'), dict(stara, lupa='span', siroka=False)]},
             {'id': 'c3d4e5', 'typ': 'text', 'obal': 'div', 'odseky': ['**Tučný** začiatok & „úvodzovky“.', 'Druhý odsek.']},
             {'id': 'c3d4e6', 'typ': 'text', 'obal': 'p', 'odseky': ['Jediný odsek v obale p.']},
             {'id': 'd4e5f6', 'typ': 'medzera'},
             {'id': 'e5f6a7', 'typ': 'nadpis', 'velkost': 2, 'text': 'Stredný nadpis & „iné“'}, {'id': 'e5f6a8', 'typ': 'nadpis', 'velkost': 3, 'text': 'Malý nadpis'},
             {'id': 'f6a7b8', 'typ': 'zoznam', 'polozky': ['Prvá **položka**', 'Druhá položka']},
             {'id': 'a7b8c9', 'typ': 'pdf', 'odkazy': [{'subor': 'pdf/51.pdf', 'text': 'Leták & cenník'}, {'subor': 'pdf/52.pdf', 'text': 'Návod', 'typ': 'DOC'}]},
             {'id': 'b8c9d0', 'typ': 'tabulka', 'riadky': [[{'t': 'Hlavička', 'h': True, 'cs': 2}], [{'t': 'a & b'}, {'t': '**c**', 'rs': 2}], [{'t': 'd'}]]},
             {'id': 'c9d0e1', 'typ': 'vyrobky', 'styl': 'prods', 'polozky': [
                 {'druh': 'karta', 'nazov': 'Paleta s fotkou', 'nadpis': 'h3', 'fotky': [dict(nf), dict(stara, lupa='a')], 'texty': [{'t': 'Štítok', 'stitok': True}, {'t': 'Text výrobku.'}],
                  'zoznam': ['bod'], 'parametre': [['Rozmer', '1200 × 800 mm'], ['Nosnosť', '']], 'pdf': [{'subor': 'pdf/51.pdf', 'text': 'List'}]},
                 {'druh': 'karta', 'nazov': None, 'nadpis': 'h3', 'fotky': [], 'texty': [{'t': 'Krok bez názvu.'}], 'zoznam': [], 'parametre': [], 'pdf': []},
                 {'druh': 'ikona', 'nazov': 'Ikona', 'nadpis': 'h2', 'fotky': [dict(stara, lupa='span'), dict(nf)], 'texty': [], 'zoznam': [], 'parametre': [], 'pdf': []}]},
             {'id': 'd0e1f2', 'typ': 'vyrobky', 'styl': 'arts', 'polozky': [{'druh': 'clanok', 'nazov': 'Článok', 'nadpis': 'h2', 'fotky': [dict(nf), dict(stara, siroka=False)], 'texty': [{'t': 'Text článku.'}], 'zoznam': [], 'parametre': [], 'pdf': []}]}]
    B['novinky']['novinky'].insert(0, {'id': 'blokova-novinka', 'stranka': 'novinky/blokova-novinka.html', 'zdroj': 'sprava', 'viditelna': True, 'verzia': 3, 'nazov': 'Palety EUR',
        'popis': 'Palety EUR a nevratné palety s cenníkom priamo na stránke novinky.', 'na_uvode': True, 'popis_uvod': None,
        'karta': {'druh': 'cena', 'nad': 'Palety', 'cena': 'od 99 €', 'pod': 'za kus s DPH', 'auto': True}, 'hlavicka': None,
        'seo': {'h1': 'Palety EUR a nevratné', 'titulok': 'Palety EUR', 'popis': 'Palety EUR', 'rucne': True}, 'odseky': [], 'fotky': [], 'pdf': [], 'bloky': bloky})
    for oid, c in [('novinka-obsah', 'novinky/dekoracne-kamene.html'), ('novinka-obsah', 'novinky/ekostyren.html'), ('novinka-obsah', 'novinky/blokova-novinka.html'),
                   ('novinky-index', 'novinky/index.html'), ('uvod-novinky', 'index.html'), ('hlavicka', 'novinky/ekostyren.html')]:
        von.append([oid, c, V.vykresli(oid, c, B), B])
    # fáza 2: zmenené zľavy so zákazníckou kartou (zoznam na úvode a v O nás, veta, časté otázky, obrázok zliav), zoznam bez
    # textu pre firmy, veta bez premenných; doprava pri akciách so skrytou akciou, skrytou novinkou, skrytou kartou a zmenenými
    # riadkami; akcia bez vety o zľavách, bez odkazu na cenník, s dátumom Platí do a s textom odkazu na PDF; skrytá karta bez
    # stránky; časté otázky s novými premennými ({telefon}, {zlava_*}) a novou témou
    if V.zlavy(D):
        Z2 = copy.deepcopy(dict(D, k=K)); Z2.pop('verzia', None)
        Z2['cennik']['zlavy'] = dict(Z2['cennik']['zlavy'], hotovost='7', karta='2,5', firmy='pre firmy & „živnostníkov“')
        Z2['caste']['otazky'].append({'id': 'otazka-nova', 'tema': 'nova-tema', 'otazka': 'Nová „otázka“ & iné?', 'odpoved': 'Zavolajte na {telefon}, zľava {zlava_hotovost} a {zlava_karta}, cenník {cennik_datum}.'})
        Z2['caste']['temy'].append(['nova-tema', 'Nová téma & „iné“'])
        for oid, c in [('karta-zlavy', 'index.html'), ('karta-zlavy', 'o-nas.html'), ('zlava-lede', 'akcie/index.html'), ('sluzby-zlavy', 'sluzby.html'), ('letak-cennik', 'letak.html'),
                       ('faq', 'caste-otazky.html'), ('faq-ld', 'caste-otazky.html'), ('uvod-karta', 'index.html'), ('akcia-telo', 'akcie/cement-325-r.html')]:
            von.append([oid, c, V.vykresli(oid, c, Z2), Z2])
        Z3 = copy.deepcopy(dict(D, k=K)); Z3.pop('verzia', None)
        Z3['cennik']['zlavy'] = dict(Z3['cennik']['zlavy'], firmy_nadpis='', firmy='')
        Z3['cennik']['zlava'] = 'Zľava so zákazníckou kartou: 6 % v hotovosti ({datum}).'
        for oid, c in [('karta-zlavy', 'o-nas.html'), ('sluzby-zlavy', 'sluzby.html'), ('zlava-lede', 'akcie/index.html')]:
            von.append([oid, c, V.vykresli(oid, c, Z3), Z3])
    if isinstance(D['texty'].get('doprava_akcie'), dict):
        P = copy.deepcopy(dict(D, k=K)); P.pop('verzia', None)
        for a in P['akcie']['akcie']:
            if a['id'] in ('krytina-blachotrapez', 'garaze-zahradne-domceky'): a['viditelna'] = False
        for n in P['novinky']['novinky']:
            if n['id'] == 'vyrobky-z-plastu': n['viditelna'] = False
        da = P['texty']['doprava_akcie']
        da['cennik'].append({'nazov': 'Nový tovar & „iný“', 'odkaz': None, 'text': 'doprava 19 € s DPH, vykládka 45 €.'})
        da['dalsie_uvod'] = 'Ďalšie akcie zo stránky [Akcie] & „iné“:'
        for oid, c in [('doprava-akcie', 'doprava.html')]:
            von.append([oid, c, V.vykresli(oid, c, P), P])
        P2 = copy.deepcopy(P); P2['texty']['doprava_akcie']['dalsie'] = []; P2['texty']['doprava_akcie']['cennik'] = P2['texty']['doprava_akcie']['cennik'][:1]
        von.append(['doprava-akcie', 'doprava.html', V.vykresli('doprava-akcie', 'doprava.html', P2), P2])
        P3 = copy.deepcopy(P); P3['texty']['doprava_akcie']['cennik'] = []
        von.append(['doprava-akcie', 'doprava.html', V.vykresli('doprava-akcie', 'doprava.html', P3), P3])
    Q = copy.deepcopy(dict(D, k=K)); Q.pop('verzia', None)
    for a in Q['akcie']['akcie']:
        if a['id'] == 'okna-schody-fakro': a['zlava_veta'] = False; a['plati_do'] = '2026-12-31'
        if a['id'] == 'cement-325-r': a['cennik_odkaz'] = False; a['pdf'][0]['text'] = 'Leták „cement“ & iné (PDF)'
        if a['id'] == 'stavebne-naradie': a['cennik_odkaz'] = False; a['pdf'] = []; a['zlava_veta'] = False
        if a['id'] == 'dlazby': a['viditelna'] = False
        if a['id'] == 'garaze-zahradne-domceky': a['plati_do'] = '2027-01-15'; a['odkaz'] = {'stranka': 'katalog/dlazby.html', 'text': 'Dlažby „v katalógu“'}
        if a['id'] == 'krytina-blachotrapez': a['ceny'][0]['riadky'][0][1] = 'od 9,22 – 12,36 €/m²'; a['ceny_zadane'] = '7. 12. 2026'; a['plati_do'] = '2026-12-24'
    for oid, c in [('akcia-telo', 'akcie/okna-schody-fakro.html'), ('akcia-telo', 'akcie/cement-325-r.html'), ('akcia-telo', 'akcie/stavebne-naradie.html'), ('akcia-telo', 'akcie/krytina-blachotrapez.html'),
                   ('akcie-index', 'akcie/index.html'), ('uvod-akcie', 'index.html'), ('doprava-akcie', 'doprava.html')]:
        von.append([oid, c, V.vykresli(oid, c, Q), Q])
    # fáza 2e až 2g: vety v katalógu a pri novinkách (vlastné, prázdne, zložené z názvov), časti stránok zo stranky.json
    # (staršie letáky s letákmi zo stránky Akcie aj bez nich, nový blok, nahratá fotka; leták Schiedel nahradený a odstránený),
    # spôsoby platby, texty pre Google (titulok bez prípony na úvode, 404 s noindex za titulkom), adresa v ld-firma
    if isinstance(D['texty'].get('stranky'), dict) and D['texty']['stranky']:
        G = copy.deepcopy(dict(D, k=K)); G.pop('verzia', None)
        G['texty']['katalog_lede']['katalog/stresne-okna.html'] = 'Strešné okná „Velux“ & Fakro, výlezy a 20 % zľava.'
        G['texty']['katalog_lede']['katalog/dlazby.html'] = ''
        G['texty']['uvod_novinky_lede'] = None; G['texty']['novinky_lede'] = 'Novinky „v sortimente“ & iné.'
        G['texty']['stranky']['katalog/stresne-okna.html'] = {'titulok': 'Strešné okná „Velux“ & Fakro', 'popis': 'Popis pre Google so zľavou 20 % & „úvodzovkami“ a pomlčkou - v texte, dosť dlhý na kontrolu dĺžky textov pre Google.'}
        G['texty']['stranky']['index.html'] = dict(G['texty']['stranky']['index.html'], titulok='Stavebniny „Richtárik“ & doprava')
        G['texty']['stranky']['404.html'] = dict(G['texty']['stranky']['404.html'], popis='Stránka sa nenašla & „iná“. Zavolajte 0905 622 223.')
        G['texty']['stranky']['kontakt.html'] = {'titulok': 'Kontakt „predajne“ & hodiny'}
        G['cennik']['letak_popis'] = 'Letáky „akcií“ z {datum} & staršie.'
        G['firma']['platby'] = [{'nazov': 'Platba kartou & „Apple Pay“', 'pozn': ''}, {'nazov': 'Hotovosť', 'pozn': 'aj eurá „v minciach“'}]
        G['firma']['mesto'] = '949 01 Nitra - Chrenová'; G['firma']['nazov'] = 'Stavebniny „Richtárik“ & syn'
        G['novinky']['novinky'][0]['viditelna'] = False
        ls = G['stranky']['letak.html']['letak-stare']
        ls['bloky'].insert(1, {'id': 'a0b1c2', 'typ': 'text', 'obal': 'div', 'odseky': ['Nový text **tučne** & „iné“.']})
        ls['bloky'][-1]['fotky'].append({'zdroj': 'sprava', 'velka': 'img/s/2026/12/letak-1a2b3c4d-1200.webp', 'src': 'img/s/2026/12/letak-1a2b3c4d-600.webp', 'w': 600, 'h': 400,
                                         'webp': [[600, 'img/s/2026/12/letak-1a2b3c4d-600.webp']], 'avif': [], 'popis': 'Nový leták „jeseň“ & iné'})
        G['stranky']['katalog/kominove-systemy.html']['kat-obr-571']['bloky'][0]['fotky'] = [{'zdroj': 'sprava', 'velka': 'img/s/2026/12/schiedel-1a2b3c4d-1200.webp', 'src': 'img/s/2026/12/schiedel-1a2b3c4d-600.webp',
                                                                                          'w': 600, 'h': 860, 'webp': [], 'avif': [], 'popis': 'Leták „Schiedel“ & jeseň'}]
        G['stranky']['katalog/kominove-systemy/schiedel.html']['kat-obr-571']['bloky'][0]['fotky'] = []
        for oid, c in [('kat-lede', 'katalog/stresne-okna.html'), ('kat-lede', 'katalog/dlazby.html'), ('uvod-novinky-lede', 'index.html'), ('novinky-lede', 'novinky/index.html'),
                       ('meta', 'katalog/stresne-okna.html'), ('meta', 'index.html'), ('meta', '404.html'), ('meta', 'kontakt.html'), ('meta', 'letak.html'), ('meta', 'o-nas.html'),
                       ('letak-stare', 'letak.html'), ('letak-reklama', 'letak.html'), ('kat-obr-571', 'katalog/kominove-systemy.html'), ('kat-obr-571', 'katalog/kominove-systemy/schiedel.html'),
                       ('kontakt-platby', 'kontakt.html'), ('ld-firma', 'kontakt.html'), ('pata-grafika', 'index.html'), ('kontakt-tabula', 'kontakt.html')]:
            von.append([oid, c, V.vykresli(oid, c, G), G])
        G2 = copy.deepcopy(G)
        G2['stranky']['letak.html']['letak-stare']['akcie_letaky'] = False; G2['stranky']['letak.html']['letak-reklama']['bloky'] = []
        G2['stranky']['katalog/kominove-systemy.html']['kat-obr-571']['bloky'][0]['fotky'] = []
        G2['texty']['novinky_lede'] = None; G2['firma']['platby'] = []; G2['firma']['mesto'] = 'Nitra'
        for n in G2['novinky']['novinky']: n['viditelna'] = False
        for oid, c in [('letak-stare', 'letak.html'), ('letak-reklama', 'letak.html'), ('kat-obr-571', 'katalog/kominove-systemy.html'), ('novinky-lede', 'novinky/index.html'),
                       ('uvod-novinky-lede', 'index.html'), ('kontakt-platby', 'kontakt.html'), ('ld-firma', 'index.html')]:
            von.append([oid, c, V.vykresli(oid, c, G2), G2])
        G3 = copy.deepcopy(G)   # staršie letáky bez bloku PDF: letáky zo stránky Akcie v novom bloku pod nadpisom
        G3['stranky']['letak.html']['letak-stare']['bloky'] = [b for b in G3['stranky']['letak.html']['letak-stare']['bloky'] if b['typ'] != 'pdf']
        von.append(['letak-stare', 'letak.html', V.vykresli('letak-stare', 'letak.html', G3), G3])
    # oprava 4, etapa 2: veľká fotka hore nahratá v správe (akcia aj novinka, v každom tvare z nahrate_hlavicky), fotky tovaru
    # akcie (jedna aj tri, s popisom aj bez, akcia s letákom aj bez neho, skrytá akcia), malá karta novinky s nahratou fotkou
    # (srcset 320 a 640 px) vedľa karty s fotkou z obsahu novinky (bez srcset)
    foto = lambda i, popis: {'zdroj': 'sprava', 'velka': f'img/s/2026/12/tovar-{i}a2b3c4d-1200.webp', 'src': f'img/s/2026/12/tovar-{i}a2b3c4d-1200.webp', 'w': 1200, 'h': 900,
                             'webp': [[600, f'img/s/2026/12/tovar-{i}a2b3c4d-600.webp'], [1200, f'img/s/2026/12/tovar-{i}a2b3c4d-1200.webp']],
                             'avif': [[600, f'img/s/2026/12/tovar-{i}a2b3c4d-600.avif']] if i % 2 else [], 'popis': popis}
    for i, h in enumerate(nahrate_hlavicky()):
        E2 = copy.deepcopy(dict(D, k=K)); E2.pop('verzia', None)
        a = next(x for x in E2['akcie']['akcie'] if x['id'] == 'krytina-blachotrapez'); a['hlavicka'] = h
        a['fotky'] = [foto(1, 'Krytina „Kingas“ & lesklá')] if i % 2 else [foto(1, 'Krytina „Kingas“ & lesklá'), foto(2, ''), foto(3, 'Tretia fotka')]
        b = next(x for x in E2['akcie']['akcie'] if x['id'] == 'porfix'); b['fotky'] = [foto(4, '')]; b['letak'] = None if i % 2 else b['letak']
        c = next(x for x in E2['akcie']['akcie'] if x['id'] == 'cement-325-r'); c['fotky'] = [foto(5, 'Skrytá')]; c['viditelna'] = False
        n = next(x for x in E2['novinky']['novinky'] if x['id'] == 'dekoracne-kamene'); n['hlavicka'] = h
        n['karta'] = {'druh': 'foto', 'src': 'img/s/2026/12/karta-9a8b7c6d-640.webp', 'w': 640, 'h': 480, 'vlastna': True,
                      'sirky': [[320, 'img/s/2026/12/karta-9a8b7c6d-320.webp'], [640, 'img/s/2026/12/karta-9a8b7c6d-640.webp']]}
        if i % 2: n['karta'] = dict(n['karta'], src='img/s/2026/12/karta-9a8b7c6d-300.webp', w=300, h=225, sirky=[[300, 'img/s/2026/12/karta-9a8b7c6d-300.webp']])
        for oid, c2 in [('hlavicka', 'akcie/krytina-blachotrapez.html'), ('akcia-telo', 'akcie/krytina-blachotrapez.html'), ('akcia-telo', 'akcie/porfix.html'), ('akcia-telo', 'akcie/cement-325-r.html'),
                        ('hlavicka', 'novinky/dekoracne-kamene.html'), ('novinky-index', 'novinky/index.html'), ('uvod-novinky', 'index.html')]:
            von.append([oid, c2, V.vykresli(oid, c2, E2), E2])
    e3, e4 = uplne_udaje(D)
    if e3: von += varianty_etapy3(D, K)
    else: VYNECHANE.append('vrch stránok, albumy, služby a fotky na stránkach (etapa 3)')
    if e4: von += varianty_katalogu(D, K)
    else: VYNECHANE.append('katalóg (etapa 4)')
    return [von, X]


VYNECHANE = []   # varianty vynechané pre neúplné údaje (oblasti_varianty), vypíšu sa v zhoda()


def uplne_udaje(D):
    """Majú údaje všetko, na čom stoja varianty etapy 3 a etáp 4a a 4b (vlny 5 a 6 prešli všetkými stránkami)? Údaje
    živého webu, na ktorom sa niektorá stránka nepripravila (export zo správy → sprava_import.py → build.py), také nie sú:
    varianty sa vtedy vynechajú a skontrolujú sa len oblasti na stránkach (kód variantov skúšajú údaje repozitára).
    Údaje pred vlnou 5 alebo 6 varianty vynechajú samy (prázdny zoznam)."""
    T = D['texty']
    e3 = not isinstance(T.get('uvod_sluzby'), list) or (isinstance(T.get('sluzby_doprava'), dict)
         and all(m in (T.get('foto_stranok') or {}) for m in ('kontakt-dvor', 'onas-foto', 'onas-tabula', 'doprava-foto')))
    K = D.get('katalog')
    e4 = not isinstance(K, dict) or not isinstance(K.get('stranky'), list) or all(isinstance(s, dict) and isinstance(s.get('bloky'), list) for s in K['stranky'])
    return e3, e4


def varianty_etapy3(D, K):
    """Oprava 4, etapa 3: vrch stránky v hĺbke 0 až 2 (pripravená, nahratá a žiadna fotka; veta skladaná, vlastná a bez vety),
    albumy galérie (0, 1, 5 a 6 albumov majiteľa, skrytá fotka, stará fotka výstavy s popiskou), karty služieb na úvode,
    Vlastná doprava, grafiky s údajom vymenené v Galérii (aj skryté) a fotky na pevných miestach stránok nahraté v správe."""
    import copy
    from nastroje import vykreslenie as V
    if not isinstance(D['texty'].get('uvod_sluzby'), list): return []
    von = []
    nah = lambda meno, w=1200, h=900, popis='Fotka „predajne“ & dvor', mini=False: dict({'zdroj': 'sprava', 'id': 'foto-' + meno, 'velka': f'img/s/2026/12/{meno}-1a2b3c4d-1920.webp', 'src': f'img/s/2026/12/{meno}-1a2b3c4d-{w}.webp',
        'w': w, 'h': h, 'pos': '30% 70%', 'popis': popis, 'viditelna': True, 'webp': [[600, f'img/s/2026/12/{meno}-1a2b3c4d-600.webp'], [w, f'img/s/2026/12/{meno}-1a2b3c4d-{w}.webp'], [1920, f'img/s/2026/12/{meno}-1a2b3c4d-1920.webp']],
        'avif': [[600, f'img/s/2026/12/{meno}-1a2b3c4d-600.avif']]}, **({'vyrezy': {'mini': {'src': f'img/s/2026/12/{meno}-1a2b3c4d-mini-312.webp', 'w': 312, 'h': 234,
        'sirky': [[208, f'img/s/2026/12/{meno}-1a2b3c4d-mini-208.webp'], [312, f'img/s/2026/12/{meno}-1a2b3c4d-mini-312.webp']], 'avif': []}}} if mini else {}))
    E = copy.deepcopy(dict(D, k=K)); E.pop('verzia', None)
    E['k']['omrvinky']['galeria/x/y.html'] = [['index.html', 'Úvod'], ['katalog/index.html', 'Katalóg'], [None, 'Skúška „Y“']]
    fotky = [list(K['hlavicky'])[0], NAHRATA_HLAVICKA, None]
    for i, p in enumerate(['sluzby.html', 'akcie/index.html', 'novinky/index.html', 'letak.html', 'kontakt.html', 'galeria/index.html', 'galeria/x/y.html']):
        for j, lede in enumerate(['auto', 'Vlastná „veta“ & <b>tučná</b> – 3,5 t', None]):
            X = copy.deepcopy(E)
            X['texty']['stranky'].setdefault(p, {})['hlava'] = {'nad': 'Malý „nápis“', 'h1': f'Nadpis {i} & <spol.> 3,5 t', 'lede': lede, 'foto': fotky[(i + j) % 3]}
            von.append(['hlava-stranky', p, V.vykresli('hlava-stranky', p, X), X])
    # albumy: 0, 1, 5 a 6 albumov majiteľa, skrytá a nahratá fotka v starom albume
    st = [a for a in E['galeria']['albumy'] if a.get('zdroj') == 'stary-web']
    for n in [0, 1, 5, 6]:
        X = copy.deepcopy(E)
        moje = copy.deepcopy(st[:min(n, len(st))])
        if n == 6: moje.append({'id': 'novy', 'nadpis': 'Nový „album“ & spol.', 'fotky': [nah('album'), dict(nah('album2'), viditelna=False)]})
        if moje: moje[0]['fotky'][1]['viditelna'] = False; moje[0]['fotky'][2]['cap'] = 'Popiska „stará“'; moje[0]['fotky'].insert(0, nah('vystava'))
        X['galeria']['albumy'] = [a for a in X['galeria']['albumy'] if a.get('zdroj') != 'stary-web'] + moje
        von.append(['galeria-albumy', 'galeria/index.html', V.vykresli('galeria-albumy', 'galeria/index.html', X), X])
    # karty služieb na úvode a Vlastná doprava
    X = copy.deepcopy(E)
    X['texty']['uvod_sluzby'] = [['Doprava „na stavbu“ & <x>', 'Zavolajte {telefon}, dovezieme 3,5 t.']] + [[f'Služba {k}', f'Text služby {k} s {{telefon}}.'] for k in range(8)]
    X['texty']['sluzby_doprava'] = dict(X['texty']['sluzby_doprava'], nadpis='Vlastná „doprava“', text='Podmienky sú na stránke [Doprava] a v [Časté otázky] – 3,5 t & viac.', obr=nah('rozvoz', 905, 598))
    for oid, c in [('uvod-sluzby', 'index.html'), ('sluzby-doprava', 'sluzby.html')]: von.append([oid, c, V.vykresli(oid, c, X), X])
    # grafiky s údajom vymenené v Galérii (viditeľné aj skryté) a fotky na stránkach nahraté v správe
    for skryta in [False, True]:
        X = copy.deepcopy(E)
        for a in X['galeria']['albumy']:
            for k, f in enumerate(a['fotky']):
                if (a['id'], f['id']) in [('grafika', 'vizitka'), ('grafika', 'tabula-vysoka'), ('grafika', 'karta'), ('na-webe', 'zavolajte'), ('na-webe', 'napiste'), ('na-webe', 'hodiny')]:
                    a['fotky'][k] = dict(nah(f['id'], 960, 640, f.get('popis', ''), mini=f['id'] == 'karta'), id=f['id'], viditelna=not (skryta and f['id'] in ('vizitka', 'zavolajte')))
        for m in ['kontakt-dvor', 'onas-foto', 'onas-tabula', 'doprava-foto']: X['texty']['foto_stranok'][m] = nah(m, 1200, 800, f'Fotka {m} „x“ & y')
        for oid, c in [('pata-grafika', 'kontakt.html'), ('pata-grafika', 'katalog/dlazby.html'), ('pata-grafika', '404.html'), ('kontakt-tabula', 'kontakt.html'), ('uvod-karta', 'index.html'),
                       ('uvod-karta-mini', 'index.html'), ('sluzby-zlavy', 'sluzby.html'), ('kontakt-karty', 'kontakt.html'), ('sluzby-kontakt', 'sluzby.html'), ('hodiny-kontakt', 'kontakt.html'),
                       ('kontakt-dvor', 'kontakt.html'), ('onas-foto', 'o-nas.html'), ('onas-tabula', 'o-nas.html'), ('doprava-foto', 'doprava.html')]:
            von.append([oid, c, V.vykresli(oid, c, X), X])
    return von



def varianty_katalogu(D, K):
    """Oprava 4, etapa 4a: katalóg z údajov – hviezdička a tučné písmo, PDF u výrobcu, každý tvar karty značky (fotka
    cover a contain, AVIF, logo na fotke, len logo, bez obrázka, fotka a logo nahraté v správe), dlaždica výrobku s logom
    a s písmenom, skrytá stránka (nikam na ňu nevedie odkaz), premenovaná kategória so znakmi &, úvodzovkami, päta stránky
    404, pás značiek s logom nahratým v správe, veta pod výrobkami a text pod dlaždicami."""
    import copy
    from nastroje import vykreslenie as V
    if not V.katalog(D): return []
    von = []
    E = copy.deepcopy(dict(D, k=K)); E.pop('verzia', None)
    S = lambda X, c: next(x for x in X['katalog']['stranky'] if x['cesta'] == c)
    nah = lambda meno, w=800, h=600: {'zdroj': 'sprava', 'velka': f'img/s/2026/12/{meno}-1a2b3c4d-{w}.webp', 'src': f'img/s/2026/12/{meno}-1a2b3c4d-{w}.webp', 'w': w, 'h': h,
                                      'webp': [[160, f'img/s/2026/12/{meno}-1a2b3c4d-160.webp'], [320, f'img/s/2026/12/{meno}-1a2b3c4d-320.webp'], [w, f'img/s/2026/12/{meno}-1a2b3c4d-{w}.webp']],
                                      'avif': [[320, f'img/s/2026/12/{meno}-1a2b3c4d-320.avif']], 'popis': f'Logo „{meno}“ & spol.'}
    X = copy.deepcopy(E)
    yt = S(X, 'katalog/murovaci-material/ytong.html')
    vb = next(b for b in yt['bloky'] if b['typ'] == 'vyrobky')
    vb['polozky'][0]['nazov'] = 'Ytong **Lambda** a 5 \\* hviezdička & „úvodzovky“'
    vb['polozky'][0]['texty'] = [{'t': 'Text s **tučným** slovom, \\* hviezdičkou a 3,5 t & <x>.'}]
    vb['polozky'][0]['pdf'] = [{'subor': 'https://www.ytong.sk/dokumenty/technicky-list.pdf', 'text': 'Technický list u výrobcu (PDF)'}, {'subor': 'pdf/s/2026/12/list-1a2b3c4d.pdf', 'text': 'Náš **list**'}]
    vb['polozky'].append({'id': 'v0a0b0c', 'druh': 'karta', 'nazov': 'Nový výrobok', 'nadpis': vb['polozky'][0]['nadpis'], 'fotky': [dict(nah('vyrobok'), popis='Nový výrobok')], 'texty': [{'t': 'Krátky text.'}], 'zoznam': ['bod „1“', 'bod 2'], 'parametre': [['Hrúbka', '37,5 cm'], ['Balenie', '']], 'pdf': []})
    sz = S(X, 'katalog/sypke-zmesy.html')
    zb = next(b for b in sz['bloky'] if b['typ'] == 'znacky')
    f0 = next(z['foto'] for z in zb['polozky'] if z.get('foto')); l0 = next(z['logo'] for z in zb['polozky'] if z.get('logo'))
    tvary = [dict(foto=dict(f0, fit='cover'), logo=None), dict(foto=dict(f0, fit='contain'), logo=l0), dict(foto=dict(f0, avif='img/p/162.avif'), logo=None), dict(foto=None, logo=l0),
             dict(foto=None, logo=None), dict(foto=nah('znacka'), logo=nah('logo', 320, 120)), dict(foto=None, logo=nah('logo2', 320, 120))]
    for k, t in enumerate(tvary):
        if k < len(zb['polozky']): zb['polozky'][k].update(t); zb['polozky'][k].pop('bez', None)
    zb['polozky'][0]['popis'] = 'Popis s **tučným** & „úvodzovkami“'; zb['polozky'][1]['popis'] = None; zb['polozky'][2]['web'] = 'https://www.example.sk/cesta?a=1&b=2'
    zb['polozky'][3]['stranka'] = 'katalog/sypke-zmesy/holcim.html'
    S(X, 'katalog/sypke-zmesy/holcim.html')['viditelna'] = False   # skrytá: bez odkazu z karty, z bočného menu ani z kariet
    ba = S(X, 'katalog/sypke-zmesy/baumit.html')
    for b in ba['bloky']:
        for it in (b.get('polozky') or []) if b['typ'] == 'vyrobky' else []:
            if it.get('druh') == 'dlazdica': it['logo'] = None; it['pozadie'] = None; it['nazov'] = '**Zmes** „X“ & spol.'; break
    mm = S(X, 'katalog/murovaci-material.html'); mm['menu'] = 'Murivo & „tvárnice“'; mm['nadpis'] = 'Murovací „materiál“ & tvárnice'
    X['katalog']['cta_veta'] = 'Zavolajte „nám“ & poradíme – 3,5 t.'; X['katalog']['uvod']['sortiment'] = 'Sortiment „všetkého“ & spol.'; X['katalog']['pata'] = 5
    X['katalog']['uvod']['znacky_pas'] = X['katalog']['uvod']['znacky_pas'][:3] + [{'z': None, 'nazov': 'Nová „značka“ & spol.', 'logo': nah('pas', 640, 240)}]
    for oid, c in [('kat-obsah', 'katalog/murovaci-material/ytong.html'), ('kat-obsah', 'katalog/sypke-zmesy.html'), ('kat-obsah', 'katalog/sypke-zmesy/baumit.html'),
                   ('kat-bocny', 'katalog/sypke-zmesy/cemmac.html'), ('kat-bocny', 'katalog/murovaci-material/ytong.html'), ('kat-podstranky', 'katalog/sypke-zmesy.html'),
                   ('kat-cta', 'katalog/sypke-zmesy.html'), ('kat-dlazdice', 'index.html'), ('kat-dlazdice', 'katalog/index.html'), ('kat-sortiment', 'katalog/index.html'),
                   ('pata-katalog', 'index.html'), ('pata-katalog', '404.html'), ('pata-katalog', 'katalog/murovaci-material/ytong.html'), ('pata-katalog', 'novinky/dekoracne-kamene.html'),
                   ('uvod-znacky', 'index.html'), ('hlava-stranky', 'katalog/murovaci-material.html'), ('hlava-stranky', 'katalog/murovaci-material/ytong.html'),
                   ('ld-omrvinky', 'katalog/murovaci-material/ytong.html'), ('meta', 'katalog/murovaci-material/ytong.html')]:
        von.append([oid, c, V.vykresli(oid, c, X), X])
    # kategória, ktorá sa pri príprave vlny 6 nepripravila, nemá opis ilustrácie (alt je z výzvy na jej stránke): údaje ju
    # prijmú (inak by sprava_import.py odmietol export zo živého webu) a výzva aj dlaždice sa vykreslia v PHP rovnako
    import data_sprava
    Z = copy.deepcopy(E)
    S(Z, 'katalog/murovaci-material.html')['dlazdica']['ilustracia'].pop('alt', None)
    data_sprava.over_katalog(Z)
    for oid, c in [('kat-cta', 'katalog/murovaci-material.html'), ('kat-dlazdice', 'index.html'), ('kat-dlazdice', 'katalog/index.html')]:
        von.append([oid, c, V.vykresli(oid, c, Z), Z])
    von += varianty_struktury(E)
    return von


def varianty_struktury(E):
    """Oprava 4, etapa 4b: štruktúra katalógu – nová kategória a nová stránka značky v druhej aj tretej úrovni (ako ich
    pridá správa: prázdny obsah, veľká fotka hore nahratá v správe, texty pre Google), skrytá stránka (noindex a veta
    namiesto vety pod nadpisom, vlastná veta v texty.vety aj pôvodná), skrytý celý podstrom, iné poradie kategórií a
    súrodencov, odkaz z dopravy pri akciách na skrytú stránku (riadok bez odkazu)."""
    import copy
    from nastroje import vykreslenie as V
    von = []
    X = copy.deepcopy(E)
    S = lambda c: next(x for x in X['katalog']['stranky'] if x['cesta'] == c)
    foto = dict(NAHRATA_HLAVICKA, popis='Strecha „Bramac“ & spol.')
    sk = S('katalog/stresne-kritiny.html'); bl = S('katalog/stresne-kritiny/blachotrapez.html')
    nove = [{'id': 'k43', 'cesta': 'katalog/zahrada.html', 'rodic': None, 'menu': 'Záhrada & „terasa“', 'viditelna': True, 'verzia': 0, 'nadpis': 'Záhrada a terasa',
             'lede': 'Všetko pre „záhradu“ & terasu.', 'dlazdica': {'popis': 'Dlažba, obrubníky & „palisády“.', 'znacky': ''}, 'foto': None, 'spoj': '\n', 'bloky': []},
            {'id': 'k44', 'cesta': 'katalog/stresne-kritiny/bramac.html', 'rodic': sk['id'], 'menu': 'Bramac', 'viditelna': True, 'verzia': 0, 'nadpis': 'Bramac – betónové strešné krytiny',
             'lede': None, 'karta': 'Betónové „škridly“ & príslušenstvo.', 'foto': foto, 'spoj': '\n', 'bloky': [{'id': 'a0b1c2', 'typ': 'text', 'obal': 'div', 'odseky': ['Text „novej“ stránky & **tučné**.']}]},
            {'id': 'k45', 'cesta': 'katalog/stresne-kritiny/blachotrapez/plech-novy.html', 'rodic': bl['id'], 'menu': 'Plech nový', 'viditelna': True, 'verzia': 0, 'nadpis': 'Plech nový – tretia úroveň',
             'lede': None, 'karta': '', 'foto': 'kat:stresne-okno-fakro', 'spoj': '\n', 'bloky': []}]
    X['katalog']['stranky'] += nove
    for n in nove: X['texty']['stranky'][n['cesta']] = {'titulok': n['nadpis'], 'popis': 'Popis „novej“ stránky & pre Google, ktorý je dosť dlhý na to, aby prešiel kontrolou dĺžky popisu.'}
    # poradie: Strešné krytiny prvé medzi kategóriami, Bramac pred Blachotrapez
    st = X['katalog']['stranky']
    i, j = st.index(sk), 0
    st[i], st[j] = st[j], st[i]
    i, j = st.index(S('katalog/stresne-kritiny/bramac.html')), st.index(bl)
    st[i], st[j] = st[j], st[i]
    S('katalog/sypke-zmesy/calmit.html')['viditelna'] = False
    S('katalog/kominove-systemy/qatro.html')['viditelna'] = False   # skrytý podstrom (aj Komín nerezový a šamotový)
    if isinstance(X['texty'].get('doprava_akcie'), dict):
        for x in X['texty']['doprava_akcie'].get('cennik') or []:
            if x.get('odkaz'): x['odkaz'] = 'katalog/kominove-systemy/qatro.html'
    for oid, c in [(o, p) for p in ('katalog/zahrada.html', 'katalog/stresne-kritiny/bramac.html', 'katalog/stresne-kritiny/blachotrapez/plech-novy.html')
                   for o in ('meta', 'ld-omrvinky', 'hlava-stranky', 'kat-bocny', 'kat-obsah', 'kat-podstranky', 'v-akcii', 'novinky-kat', 'kat-cta', 'pata-katalog', 'hodiny-pata', 'pata-grafika')] + [
            ('meta', 'katalog/sypke-zmesy/calmit.html'), ('hlava-stranky', 'katalog/sypke-zmesy/calmit.html'), ('kat-bocny', 'katalog/sypke-zmesy/calmit.html'),
            ('meta', 'katalog/kominove-systemy/qatro/komin-nerezovy.html'), ('hlava-stranky', 'katalog/kominove-systemy/qatro/komin-nerezovy.html'),
            ('kat-podstranky', 'katalog/kominove-systemy.html'), ('kat-podstranky', 'katalog/stresne-kritiny.html'), ('kat-bocny', 'katalog/stresne-kritiny/blachotrapez/plech-trapezovy.html'),
            ('kat-dlazdice', 'index.html'), ('kat-dlazdice', 'katalog/index.html'), ('pata-katalog', 'kontakt.html'), ('doprava-akcie', 'doprava.html'), ('kat-obsah', 'katalog/sypke-zmesy.html')]:
        von.append([oid, c, V.vykresli(oid, c, X), X])
    Y = copy.deepcopy(X)
    Y['texty']['vety'] = {'kat_skryta': 'Tento „tovar“ & spol. už nepredávame.'}
    for oid, c in [('hlava-stranky', 'katalog/sypke-zmesy/calmit.html'), ('hlava-stranky', 'katalog/kominove-systemy/qatro.html'), ('meta', 'katalog/sypke-zmesy/calmit.html')]:
        von.append([oid, c, V.vykresli(oid, c, Y), Y])
    return von


def zhoda():
    if not shutil.which('php'):
        print('UPOZORNENIE: php nie je v PATH, brána zhody Python = PHP sa preskočila'); return 0
    P = pripady()
    with tempfile.NamedTemporaryFile('w', suffix='.json', delete=False, encoding='utf-8') as f:
        json.dump(P, f, ensure_ascii=False); meno = f.name
    try:
        r = subprocess.run(['php', os.path.join(ROOT, 'sprava', 'testy', 'zhoda.php'), ROOT, meno], capture_output=True, text=True)
    finally:
        os.unlink(meno)
    n, zle = velke_pismena(P)
    chyb = chybajuce_udaje()
    print('zhoda Python = PHP:', ' · '.join(r.stdout.strip().splitlines() + [f'veľké písmená z údajov: {n} kontrol, rozdielov {len(zle)}', f'oblasť bez údajov ostáva: rozdielov {len(chyb)}']))
    if VYNECHANE: print('UPOZORNENIE: údaje majú stránky, ktoré sa na webe nepripravili; vynechané varianty:', '; '.join(VYNECHANE))
    if r.returncode: print(r.stderr[-3000:])
    if zle: print('veľké písmená z údajov:\n  ' + '\n  '.join(zle[:10]))
    if chyb: print('oblasť bez údajov:\n  ' + '\n  '.join(chyb))
    return r.returncode or (1 if zle or chyb else 0)


def referencia(ref):
    zle = []; n = 0
    for kor, dirs, subory in os.walk(ref):
        for f in subory:
            if not f.endswith(('.html', '.json', '.xml', '.txt', '.js', '.css', '.webmanifest')): continue
            rp = os.path.relpath(os.path.join(kor, f), ref).replace(os.sep, '/')
            if rp.startswith(('zdroj/', 'nasadenie/', 'asistent/testy', 'asistent/nastroje', 'data/', 'sprava/', 'nastroje/')): continue
            a = open(os.path.join(ref, rp), encoding='utf-8').read()
            cesta = os.path.join(ROOT, rp)
            if not os.path.exists(cesta): zle.append(f'{rp}: chýba'); continue
            b = re.sub(r'<!--/?s:[a-z0-9-]+-->', '', open(cesta, encoding='utf-8').read())
            n += 1
            if rp == 'sitemap.xml':
                a, b = (re.sub(r'<lastmod>[^<]*</lastmod>', '', x) for x in (a, b))
            if rp == 'index.html':   # karty akcií na úvode majú typografiu ako stránka Akcie (nezlomiteľné medzery)
                a, b = (html.unescape(x).replace(' ', ' ') for x in (a, b))
            if a != b: zle.append(rp)
    print(f'bez značiek = referencia: {n} súborov, rozdielnych {len(zle)}', zle[:10])
    return 1 if zle else 0


if __name__ == '__main__':
    if len(sys.argv) > 2 and sys.argv[1] == '--referencia': sys.exit(referencia(sys.argv[2]))
    sys.exit(zhoda())
