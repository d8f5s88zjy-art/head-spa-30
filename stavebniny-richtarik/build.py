#!/usr/bin/env python3
"""Generátor webu Stavebniny Richtárik.

Zo záložného obsahu pôvodnej stránky (zdroj/pages.json, 83 podstránok stiahnutých
z www.stavebninyrichtarik.sk) postaví viacstránkový statický web: úvod, akcie,
katalóg so 14 kategóriami a podstránkami značiek, novinky, galériu, služby, o nás
a kontakt. Spustenie: python3 build.py (potrebuje lxml).
"""
import json, os, re, html, shutil
from urllib.parse import quote
from lxml import html as LH, etree
import obsah, texty, data_sprava
from popisy import ZNACKY
from nastroje import vykreslenie as V
from nastroje.vykreslenie import oblast

ROOT = os.path.dirname(os.path.abspath(__file__))
OUT = ROOT
SRC = json.load(open(os.path.join(ROOT, 'zdroj/pages.json'), encoding='utf-8'))
IMG_SIZES = json.load(open(os.path.join(ROOT, 'zdroj/obrazky.json')))

# Úpravy zdrojového HTML pred rozborom (len značky, text sa nemení): na pôvodnej stránke Topstone sú dva zoznamy odrážok
# celé tučné, rozbor obsahu (obsah.py: „tučná odrážka je nadpis“) z nich robil šesť samostatných nadpisov (KF-15). Odrážky
# sa odtučnia a otázka „Prečo zvoliť povrchy Bianka?“ je označená ako nadpis, takže vyjde nadpis, odsek a pod ním zoznam.
ZDROJ_UPRAVY = {
    'novinky__topstone-oprava-starych-chodnikov': [
        ('</span></strong></u><strong><span style="color: rgb(178, 34, 34);">&bull; schodísk', '</span></strong></u><br />\n\t<span>&bull; schodísk'),
        ('&bull; podláh altánov a pergol</span></strong></p>', '&bull; podláh altánov a pergol</span></p>'),
        ('<u><strong><span style="color: rgb(0, 0, 0);">Prečo zvoliť povrchy BIANKA?</span></strong></u><br />', '</p><h3>Prečo zvoliť povrchy BIANKA?</h3><p>'),
        ('<u><strong><span style="color: rgb(178, 34, 34);">&bull; mrazuvzdorný', '<span>&bull; mrazuvzdorný'),
        ('&bull; je nenáročný na údržbu v lete aj v zime<br />\n\t</span></strong></u><br />', '&bull; je nenáročný na údržbu v lete aj v zime</span></p>\n<p>'),
    ],
}
for _slug, _upravy in ZDROJ_UPRAVY.items():
    for _a, _b in _upravy:
        assert SRC[_slug]['html'].count(_a) == 1, (_slug, _a)   # zdroj sa zmenil: úpravu treba prejsť znova
        SRC[_slug]['html'] = SRC[_slug]['html'].replace(_a, _b)
PDF_LOCAL = set(os.listdir(os.path.join(ROOT, 'pdf')))
OLD = 'http://www.stavebninyrichtarik.sk'
# produkčná adresa webu (koreň hostingu); canonical, og:url, og:image a sitemap.xml sú absolútne na túto doménu.
# Náhľad v podpriečinku (GitHub Pages) funguje ďalej, lebo všetky odkazy v stránkach ostávajú relatívne.
DOMENA = 'https://www.stavebninyrichtarik.sk/'
OG_IMG = ('img/og-stavebniny-richtarik.jpg', 1200, 630)   # nové logo RS a názov na papieri webu (majitel/podklady/assets/og, 9. 11. 2026)
OG_ALT = 'Logo RS a názov Stavebniny Richtárik, predaj stavebného materiálu v celom sortimente, Nitra – Horné Krškany'


def webp_rozmer(cesta):
    """Šírka a výška obrázka WebP z hlavičky súboru (bez knižnice na obrázky)."""
    with open(cesta, 'rb') as f: b = f.read(40)
    if b[12:16] == b'VP8X': return 1 + int.from_bytes(b[24:27], 'little'), 1 + int.from_bytes(b[27:30], 'little')
    if b[12:16] == b'VP8 ': return int.from_bytes(b[26:28], 'little') & 0x3fff, int.from_bytes(b[28:30], 'little') & 0x3fff
    if b[12:16] == b'VP8L':
        v = int.from_bytes(b[21:25], 'little'); return (v & 0x3fff) + 1, ((v >> 14) & 0x3fff) + 1
    return None


def obr_rozmer(cesta):
    """Šírka a výška obrázka WebP alebo PNG z hlavičky súboru; None, ak sa nedá zistiť."""
    if cesta.endswith('.webp'): return webp_rozmer(cesta)
    if cesta.endswith('.png'):
        with open(cesta, 'rb') as f: b = f.read(24)
        if b[12:16] == b'IHDR': return int.from_bytes(b[16:20], 'big'), int.from_bytes(b[20:24], 'big')
    return None


def jpeg_rozmer(cesta):
    """Šírka a výška obrázka JPEG zo značky SOF (panorámy prechádzky v img/panorama); None, ak sa nedá zistiť."""
    with open(cesta, 'rb') as f:
        if f.read(2) != b'\xff\xd8': return None
        while True:
            b = f.read(4)
            if len(b) < 4 or b[0] != 0xff: return None
            dlzka = int.from_bytes(b[2:4], 'big')
            if 0xc0 <= b[1] <= 0xcf and b[1] not in (0xc4, 0xc8, 0xcc):
                d = f.read(5); return int.from_bytes(d[3:5], 'big'), int.from_bytes(d[1:3], 'big')
            f.seek(dlzka - 2, 1)


def rozmery(t, path):
    """Každý <img> s miestnym súborom dostane width a height (miesto pre obrázok je rezervované, obsah neposkočí).
    Výnimka: prázdny obrázok lightboxu (src="" sa plní skriptom)."""
    base = os.path.dirname(os.path.join(OUT, path))
    def f(m):
        tag = m.group(0)
        if re.search(r'\swidth=', tag) and re.search(r'\sheight=', tag): return tag
        src = re.search(r'\ssrc="([^"]+)"', tag)
        if not src or src.group(1).startswith(('http', 'data:')): return tag
        s = src.group(1)
        cesta = os.path.join(OUT, s.lstrip('/')) if s.startswith('/') else os.path.normpath(os.path.join(base, s))
        wh = obr_rozmer(cesta) if os.path.exists(cesta) else None
        if not wh: return tag
        tag = re.sub(r'\s(width|height)=("[^"]*"|\S+)', '', tag)
        return tag[:-1].rstrip('/ ') + f' width="{wh[0]}" height="{wh[1]}">'
    return re.sub(r'<img\b[^>]*>', f, t)


def url_abs(path):
    """Absolútna adresa stránky; úvod je koreň domény."""
    return DOMENA + ('' if path == 'index.html' else path)

# Obsah, ktorý spravuje správa webu (README, časť Správa webu): firma a otváracie hodiny, cenník akcií, akcie, časté
# otázky. Jediný zdroj je data/*.json (data_sprava.py); konštanty, ktoré tu boli, sa preniesli nástrojom nastroje/export_dat.py.
try:
    DATA = data_sprava.nacitaj(ROOT)
except data_sprava.ChybaDat as _e:
    raise SystemExit(f'build.py: {_e}')
FIRMA = {k: v for k, v in DATA['firma'].items() if k not in ('hodiny', 'kontakt_popis', 'kontakt_popis_kratky', 'vynimky', 'platby')}
# Katalóg výrobkov (oprava 4, vlna 6): po príprave je jediný zdroj stránok katalógu data/katalog.json (strom, obsah
# v blokoch, karty značiek, dlaždice, stĺpec v päte, pás značiek na úvode), ktorý mení majiteľ v správe. Zdroj pôvodného
# webu (zdroj/pages.json), popisy.py a KATEGORIE potom stránky katalógu nekŕmia: stará cesta (stara_cesta_katalogu)
# skončí chybou, inak by ďalší build potichu prepísal majiteľove úpravy katalógu.
KATALOG = V.katalog(DATA)


def stara_cesta_katalogu(co):
    """Stará cesta (zdroj pôvodného webu, KATEGORIE) smie stránky katalógu vyrábať len pred prípravou vlny 6."""
    if KATALOG: raise SystemExit(f'build.py: {co} – katalóg sa vykresľuje len z data/katalog.json (oprava 4, vlna 6); zdroj/pages.json, popisy.py ani KATEGORIE ho už nekŕmia')
# Prehliadka predajne priamo na stránke (majiteľ 9. 11. 2026: panoramatický pohľad z Googlu „keby sa dal použiť aj v našej
# stránke“; Lajo 10. 11. 2026: „urob to podľa fotiek, ktoré som poslal, a zachovaj to, čo Google, že sa tam vieš pohybovať“;
# nikoho neposielame von na Google). Komponent .pp (prehliadka_blok, site.css, site.js, zdroj/prechadzka.js) má dve záložky:
#  1. „Prechádzka predajňou“ – zastávky PRECHADZKA zo skutočných fotiek majiteľa (img/predajna), medzi nimi šípky na zemi.
#     Fotky zastávok sa načítajú až po kliknutí. Slovo 360° sa používa len pri skutočnej panoráme (zastávka s 'panorama').
#  2. „Pohľad z ulice (Google)“ – rám Street View v našej stránke, vytvorený až po kliknutí (pred ním 0 požiadaviek na Google).
#     ULICA_GOOGLE = False záložku vypne na celom webe (jeden prepínač; potom build a blok vložiť aj do index.html).
#     PANORAMA['src'] – kód „Vložiť mapu“ od majiteľa (src rámu https://www.google.com/maps/embed?pb=…) má prednosť pred
#     bezkľúčovou adresou podľa súradníc predajne ULICA_SURADNICE (OpenStreetMap, majitel/dodavatelia/ZAPIS.md časť 2).
ULICA_GOOGLE = True
ULICA_SURADNICE = '48.2827877,18.0893607'
ULICA_SRC = f'https://www.google.com/maps?q=&layer=c&cbll={ULICA_SURADNICE}&cbp=11,0,0,0,0&hl=sk&output=svembed'
PANORAMA = {'src': ''}
# Zastávky prechádzky v poradí cesty zákazníka (poradie je odhad podľa fotiek, potvrdí majiteľ). Každá zastávka je jedna fotka:
#  id      – krátke meno (odkazujú naň šípky),
#  foto    – fotka z img/predajna (šírky 720–1720, AVIF + WebP; náhľad 160 px v img/prechadzka, nástroj
#            richtarik/majitel/prehliadka/nastroje/nahlady.py),
#  nazov   – názov zastávky pod oknom (len to, čo je na fotke vidieť; „dvor“ sa nepoužíva),
#  zdroj   – skutočné rozlíšenie fotky od majiteľa po oreze (šírka, výška v bodoch): fotka sa na obrazovke nikdy neukáže väčšia
#            než PRECHADZKA_LIMIT-násobok (1 bod zdroja najviac 1,6 CSS bodu); s originálmi sa číslo zmení a limit sa posunie sám,
#  stred   – bod fotky v % (x, y), ktorý je pri príchode v strede okna,
#  sipky   – šípky na zemi: (cieľová zastávka, x %, y % na fotke, smer v stupňoch: 0 = dopredu, kladný doprava, 180 = späť).
#            Šípka sa drží v zábere: keď je jej miesto po posune fotky mimo okna, ostane pri najbližšom okraji,
#  ulica   – len zastávka pri ceste: (x %, y %, smer) šípky „Pohľad z ulice (Google)“, ktorá prepne na druhú záložku
#            (Lajo 10. 11. 2026: obe časti prepojiť); bez záložky Googlu (ULICA_GOOGLE = False) sa nekreslí. Opačným smerom
#            vedie tlačidlo „Vojsť do predajne“ pod pohľadom z ulice (zdroj/prechadzka.js).
# Zastávka typu panoráma (skutočná 360° fotka alebo Pano z telefónu) má namiesto 'foto' a 'zdroj' kľúče
#  'panorama': 'img/panorama/<súbor>.jpg', 'uhol': vodorovný rozsah v stupňoch (360 pri guli 2 : 1, inak napr. 180),
#  'nahlad': fotka z img/predajna pre pás náhľadov a galériu bez JS, 'alt': opis; 'stred' je (yaw, pitch) v stupňoch
#  a šípky (cieľ, yaw, pitch, smer). Návod: README, časť Prehliadka predajne.
PRECHADZKA_LIMIT = 1.6
PRECHADZKA = [
    dict(id='prichod', foto='09-tabula-ulica', nazov='Príchod – tabuľa pri ceste', zdroj=(1296, 930), stred=(52, 48),
         sipky=[('cesta', 42, 69, 25)], ulica=(13, 90, -120)),
    dict(id='cesta', foto='11-tvarnice-porfix-cesta', nazov='Areál – betónové tvárnice pri ceste', zdroj=(1296, 990), stred=(60, 59),
         sipky=[('porobeton', 74, 68, 55), ('prichod', 38, 84, 180)]),
    dict(id='porobeton', foto='04-ytong-porfix', nazov='Areál – pórobetón Ytong a Porfix', zdroj=(1296, 962), stred=(38, 60),
         sipky=[('dlazba', 20, 75, -35), ('cesta', 52, 84, 180)]),
    dict(id='dlazba', foto='13-dlazba-sklad', nazov='Areál – palety dlažby', zdroj=(1296, 990), stred=(42, 50),
         sipky=[('profily', 40, 41, 55), ('porobeton', 24, 50, 215)]),
    dict(id='profily', foto='06-regal-profily', nazov='Areál – regál s oceľovými profilmi', zdroj=(1132, 1366), stred=(35, 60),
         sipky=[('sklad', 13, 62, -5), ('dlazba', 13, 78, 180)]),
    dict(id='sklad', foto='05-hala-vozik', nazov='Krytý sklad – vrecované zmesi', zdroj=(1296, 982), stred=(60, 60),
         sipky=[('naradie', 78, 84, 35), ('profily', 42, 86, 180)]),
    dict(id='naradie', foto='01-predajna-naradie', nazov='Predajňa – náradie', zdroj=(1296, 990), stred=(60, 59),
         sipky=[('regaly', 68, 62, 0), ('sklad', 72, 84, 180)]),
    dict(id='regaly', foto='12-predajna-regaly', nazov='Predajňa – regály s náradím', zdroj=(1296, 990), stred=(58, 59),
         sipky=[('pult', 64, 63, 0), ('naradie', 70, 84, 180)]),
    dict(id='pult', foto='08-predajna-pult', nazov='Predajňa – pult', zdroj=(1296, 990), stred=(48, 58),
         sipky=[('regaly', 62, 84, 180)]),
]
PP_ULICA = PANORAMA['src'] or (ULICA_SRC if ULICA_GOOGLE else '')
PP_NADPIS = 'Prezrite si predajňu'
PP_LEDE = 'Prejdite sa predajňou na fotkách: od tabule pri ceste cez sklad až k pultu.'
PP_ODKAZ = 'Prezrieť predajňu'
# Stavebná firma FIZO SK (brat majiteľa; majiteľ 9. 11. 2026: „odkaz aj na bratovu stránku – www.fizosk.sk“). Popis len
# z adresára a titulku stránky (majitel/dodavatelia/ZAPIS.md časť 3), rodinný vzťah ani odber materiálu sa neuvádzajú.
FIZOSK = 'https://www.fizosk.sk/'

# Kategórie katalógu: slug pôvodného webu -> pekný názov, popis, značky, fotka na karte
KATEGORIE = [
    ('sypke-zmesy', 'Sypké zmesi', 'Cement, vápno, malty, omietky, lepidlá, stierky a samonivelačné hmoty.', 'Baumit, Cemmac, Calmit, Holcim, Murexin, Univerbau', 'cement'),
    ('murovaci-material', 'Murovací materiál', 'Tehly, pórobetónové a betónové tvárnice, preklady a stropné systémy.', 'Pezinské tehelne, Ytong, Porfix, Betonárka Nadlice', 'tehla'),
    ('stresne-kritiny', 'Strešné krytiny', 'Pálené a betónové škridly, plechové krytiny, asfaltové pásy a príslušenstvo.', 'Tondach, Bramac, Mediterran, Onduline, Icopal, Blachotrapez', 'strecha'),
    ('dlazby', 'Dlažby a ploty', 'Zámkové dlažby, terasové platne, obrubníky, palisády a plotové systémy.', 'City Stone Design, Premac, Stadreko', 'dlazba'),
    ('izolacny-material', 'Izolačný materiál', 'Minerálna vlna, polystyrén, asfaltové pásy a izolácie proti vode a radónu.', 'Knauf Insulation, Isover, Nobasil, Icopal, Den Braven, Climowool', 'izolacia'),
    ('kominove-systemy', 'Komínové systémy', 'Certifikované komíny so šamotovou alebo nerezovou vložkou.', 'Stadreko, Schiedel', 'komin-strecha'),
    ('stresne-okna', 'Strešné okná', 'Kyvné a výklopné strešné okná, výlezy, svetlíky, podkrovné schody a doplnky.', 'Velux, Fakro, RoofLITE', 'okno-strecha'),
    ('hutny-material', 'Hutný materiál', 'Betonárska oceľ, siete, plechy, profily, rúry, zárubne a garážové brány.', 'Yssel Steel', 'hutny'),
    ('dvere---okna', 'Dvere a okná', 'Interiérové, vchodové, bezpečnostné a posuvné dvere, drevené okná s dvojsklom.', 'Masonite', 'dvere'),
    ('stavebne-rezivo', 'Stavebné rezivo', 'Dosky, hranoly, foršne, strešné laty, tatranský profil a krovy na mieru.', 'Drepex', 'rezivo'),
    ('stavebne-naradie-doplnky', 'Náradie a doplnky', 'Stavebné, elektrické a záhradné náradie, spojovací materiál, mriežky a poklopy.', 'Slovakia Trend, DS Haco', 'naradie'),
    ('podhlady---pvc', 'Podhľady a PVC', 'Plastové zatrávňovacie dlažby, plotovky, profily, platne a káblové žľaby.', 'Transform Recykling', 'zahrada'),
    ('sadrokartonovy---zateplovaci-system', 'Sadrokartón a zateplenie', 'Suchá výstavba, profily, polystyrén, sklotex, fólie a strešné doplnky.', 'Stavebné profily, Masterplast', 'sadrokarton-montaz'),
    ('fasadny-system', 'Fasádny systém', 'Silikónové, silikátové a mozaikové omietky, fasádne farby a zatepľovacie systémy.', 'Baumit, Univerbau', 'fasada'),
    ('farby---laky', 'Farby a laky', 'Interiérové a fasádne farby, laky, lepidlá, riedidlá a tónovacie systémy.', 'Het, Chemolak, Chemos, Elastik', 'farby'),
]
KAT = {k[0]: k for k in KATEGORIE}

# Cenník akcií (data/cennik.json; pôvodne files/662.pdf z 28. 1. 2026, podmienky zliav doslova podľa jeho hlavičky) a akcie
# (data/akcie.json: karty v poradí pôvodnej stránky Akcie, ceny prepísané z cenníka, letáky a väzby na katalóg).
CENNIK_PDF = V.cennik_aktualny(DATA)['pdf']
CENNIK_TEXT = V.cennik_text(DATA)
CENNIK_LETAK = V.cennik_text(DATA, True)
ZLAVA_AKCIE = V.zlava(DATA)
AKCIE = DATA['akcie']['akcie']
# stránky akcií z dát (aj nové zo správy, ktoré nie sú v zdroji): SEO z data/akcie.json
for _a in AKCIE:
    if _a['stranka']: texty.STRANKY[_a['stranka']] = {'h1': _a['seo']['h1'], 't': _a['seo']['titulok'], 'd': _a['seo']['popis']}
texty.STRANKY['kontakt.html']['d'] = V.kontakt_popis(DATA)
texty.STRANKY['akcie/index.html']['d'] = DATA['cennik']['akcie_popis'].replace('{datum}', V.cennik_aktualny(DATA)['datum'])
texty.STRANKY['letak.html']['d'] = DATA['cennik']['letak_popis'].replace('{datum}', V.cennik_aktualny(DATA)['datum'])
AKCIE_STRANKY = {a['stranka'] for a in AKCIE if a['stranka']}               # všetky stránky akcií (aj skryté)
AKCIE_VIDITELNE = {a['stranka'] for a in AKCIE if a['stranka'] and a['viditelna']}
# Novinky (data/novinky.json, správa webu): názov, popis, SEO, kategórie a doplnky (texty, fotky, PDF) z dát; obsah
# pôvodných noviniek zo zdroja ostáva statický. Stránka novinky má oblasti meta, hlavicka, ld-omrvinky, novinka-doplnok.
NOVINKY = DATA['novinky']['novinky']
for _n in NOVINKY: texty.STRANKY[_n['stranka']] = {'h1': _n['seo']['h1'], 't': _n['seo']['titulok'], 'd': _n['seo']['popis']}
NOVINKY_STRANKY = {n['stranka'] for n in NOVINKY}
NOVINKY_VIDITELNE = {n['stranka'] for n in NOVINKY if n['viditelna']}
SPRAVOVANE = AKCIE_STRANKY | NOVINKY_STRANKY           # stránky, ktoré celé (okrem pôvodného obsahu novinky) vyrába správa

# Sortiment z úvodnej stránky pôvodného webu (zdroj „uvod“, časť „Tovar ktorý máme v ponuke“), doslova, opravený len
# pravopis. Na kategóriách, ktorých podstránky tieto položky nemajú (OBS-13), aby ich našlo aj vyhľadávanie.
PONUKA_NADPIS = 'Tovar, ktorý máme v ponuke'
PONUKA_UVOD = {
    'sypke-zmesy': 'Cement – portlandský troskový cement, portlandský cement, portlandský zmesný cement – CEM II/A-S 32,5 R, CEM II/B-S 32,5 R, '
                   'CEM I 32,5 R, CEM I 42,5 R, vápno, brizolit, omietky, lepidlá, šparovačky, malta murovacia, omietková – stierky, '
                   'samonivelačná hmota – Nivelit na vyrovnávanie betónových podláh. Baumit, Cemmac, Calmit, Murexin, Styrcon, Univerbau.',
    'murovaci-material': 'Pezinská tehelňa – murovací materiál pre obvodové murivo, murovací materiál pre akustické priečky, murovací materiál '
                         'pre deliace a nosné priečky, materiál pre ostatné murivo, keramické nosníky s priestorovou výstužou, keramické stropné '
                         'vložky, keramické preklady, tehla biela, žltá, šamotová 29, 25, plátky, tehla pálená – plná 25, 30, tehla ľahčená 29, 25, '
                         'tehla 2-dierová, CV-14, CDm, tehla obvodová, priečkovky. Presné tvárnice pórobetónové – kvádre, priečkovky 5; 7,5; 10; '
                         '12,5; 15; 20, obvodové 25; 30; 37,5 Ytong, Porfix. Betónové tvárnice – murovacie 10; 25, šalovacie 15; 20; 30; 40 '
                         'Betonárka Nadlice.',
    'dlazby': 'Prvky vonkajšej architektúry – betónové zámkové dlažby – Háčko, Dvojvlna, Top Zóna systém, Top Zóna Delgado, Top Zóna Antiko, '
              'Blok, Slepecký blok, Eko Cuadro, zatrávňovacia dlažba, Kyjak, Šesťhran, Romana, betónové platne. Prvky záhradnej architektúry – '
              'Romana palisády, guľa z vymývaného betónu. Prvky pre cestné komunikácie – obrubník cestný, obrubník parkový, obrubník bariérový, '
              'prídlažba, žľabovka. Plotový systém – plotové prvky štiepané Casser, zákrytové dosky, debniace betónové tvárnice. '
              'Stavebniny Richtárik Nitra ponúkajú dlažby a doplnky v rôznych farbách – šedá, čierna, biela, žltá, zelená, červená, hnedá, '
              'piesková, terakota – City Stone Design, Premac, Stadreko.',
    'stavebne-naradie-doplnky': 'Odlučovače ropných látok, lapače tukov a škrobov, neutralizačné nádrže, kalové nádrže, regulátory prietoku, '
                                'nástenné stavidlá, dažďové nádrže, prečerpávacie stanice, odvodňovacie žľaby, nerezový program, plastové '
                                'poklopy, liatinové poklopy, plastové mreže, poklopy pre zadláždenie, zatrávňovacie panely, odľahčené stropy, '
                                'prevetrané podlahy, pivničné svetlíky, vetracie šachty, mrežové rošty – Slovakia Trend, DS Haco.',
}
# úvodný text pôvodného webu o sortimente a nákupe (zdroj „uvod“), doslova; na stránke Katalóg
SORTIMENT_UVOD = ('V našich stavebninách nájdete produkty popredných slovenských aj svetových výrobcov. Systém zliav dohodnutý '
                  's výrobcami nám dovoľuje predávať za výhodné ceny stavebným firmám, individuálnym stavebníkom aj spolupracujúcim '
                  'stavebninám. Materiál dopravíme vlastnou nákladnou dopravou na miesto stavby, ktoré určíte, po celom Slovensku. '
                  'Stavebný materiál môžete kúpiť aj na splátky cez Quatro a platiť platobnou kartou cez terminál. Cenové ponuky '
                  'a poradenstvo sú u nás zadarmo.')

# Popisy noviniek sú v data/novinky.json (popis), správa webu ich mení; prenesené nástrojom export_obsah.py.


# Podtitul kategórie s predajným hookom. Len fakty z pôvodného webu (sklad, zľavy, doprava, poradenstvo).
HOOKY = {
    'sypke-zmesy': 'Cement, vápno, malty, omietky a lepidlá Baumit, Cemmac, Calmit a Holcim. Spotrebu materiálu vám spočítame zadarmo.',
    'murovaci-material': 'Tehly TermoBRIK, tvárnice Ytong a Porfix, preklady a stropné systémy. Spotrebu na celý dom vám spočítame zadarmo.',
    'stresne-kritiny': 'Pálené a betónové škridly, plechové krytiny, asfaltové pásy a príslušenstvo. Výpočet krytiny je zadarmo.',
    'dlazby': 'Zámková dlažba, terasové platne, obrubníky, palisády a ploty. Pri väčšom odbere poskytujeme množstevné zľavy.',
    'izolacny-material': 'Minerálna vlna, polystyrén, asfaltové pásy a izolácie proti vode a radónu. Spotrebu materiálu vám spočítame zadarmo.',
    'kominove-systemy': 'Certifikované komíny Stadreko a Schiedel so šamotovou alebo nerezovou vložkou. Komín Stadreko máme priamo na sklade, odber možný ihneď.',
    'stresne-okna': 'Strešné okná Velux, Fakro a RoofLITE, výlezy, svetlíky a podkrovné schody. Akcia: okná a schody Fakro so zľavou 20 %.',
    'hutny-material': 'Betonárska oceľ, siete, plechy, profily, rúry, oceľové zárubne a garážové brány. Materiál vám dovezieme na miesto stavby, ktoré určíte.',
    'dvere---okna': 'Interiérové, vchodové a bezpečnostné dvere Masonite v siedmich dekoroch. Bežné druhy máme priamo na sklade, ostatné na objednávku.',
    'stavebne-rezivo': 'Dosky, hranoly, foršne, strešné laty, tatranský profil a krovy na mieru. Rezivo máme priamo na sklade, v ponuke je aj palivové drevo agát.',
    'stavebne-naradie-doplnky': 'Náradie na stavbu, do dielne aj do záhrady, spojovací materiál, mriežky a poklopy. Náradie máme priamo na sklade.',
    'podhlady---pvc': 'Zatrávňovacie dlažby, chodníky, plotovky, profily a palety z recyklovaného plastu. Sme výhradný predajca Transform Recykling pre Nitru a okolie.',
    'sadrokartonovy---zateplovaci-system': 'Sadrokartón, profily, polystyrén, sklotex, fólie a strešné doplnky. Polystyrén vám dovezieme domov zdarma.',
    'fasadny-system': 'Omietky a fasádne farby Baumit, Univerbau a Delap, zatepľovacie systémy. Spotrebu na vašu fasádu vám spočítame zadarmo.',
    'farby---laky': 'Interiérové a fasádne farby, laky, lepidlá a riedidlá Het, Chemolak, Chemos a Elastik. Čo nie je na sklade, zabezpečíme na požiadanie.',
}


# Opravy preklepov a jednotné názvy značiek (OPRAVY, ODKAZY_OPRAVY, opravy) sú v texty.py: používa ich aj správa webu
# (sprava/jadro/Typografia.php číta ich prepis sprava/kostry/typografia.json, ktorý vyrába build.py).
from texty import OPRAVY, ODKAZY_OPRAVY, opravy


def nadpisy(t):
    """V <main> zmení h3, pred ktorými od h1 nie je žiadne h2, na <h2 class="h3"> (rovnaký vzhľad, bez skoku úrovne)."""
    i, j = t.find('<main'), t.find('</main>')
    if i < 0 or j < 0: return t
    videl_h2 = False
    def f(m):
        nonlocal videl_h2
        if m.group(1) == '2': videl_h2 = True; return m.group(0)
        if videl_h2: return m.group(0)
        at = m.group(2)
        at = re.sub(r'class="([^"]*)"', r'class="\1 h3"', at) if 'class="' in at else at + ' class="h3"'
        return f'<h2{at}>{m.group(3)}</h2>'
    return t[:i] + re.sub(r'<h([23])\b([^>]*)>(.*?)</h\1>', f, t[i:j], flags=re.S) + t[j:]


def drazky(t):
    """Nadpisy sekcií (h2.sh s triedou rv) dostanú text v drážke <span class="dr"><span>…</span></span>: pri odhalení
    pri posune vyjde zdola ako riadok H1 (RP2-06, site.css Pohybový systém časť 4A). Text ani poradie sa nemenia."""
    return re.sub(r'(<h2 class="sh rv"[^>]*>)<span>((?:(?!</?span\b).)*?)</span>', r'\1<span class="dr"><span>\2</span></span>', t, flags=re.S)


def nice_slug(s):
    return re.sub(r'-{2,}', '-', s)


def nice_title(t):
    t = re.sub(r'\s+', ' ', html.unescape(t)).strip()
    if t.isupper():
        t = t.capitalize()
        t = t.replace(' + ', ' a ').replace('Sádrokartónový', 'Sadrokartónový')
    t = t.replace('DELAP- OHYBNÝ KAMENNÝ OBKLAD', 'Delap, ohybný kamenný obklad')
    return t


def path_for(slug):
    """Cesta novej stránky pre slug pôvodného webu; None = stránka sa nevytvára."""
    parts = slug.split('__')
    if slug == 'uvod': return 'index.html'
    if parts[0] == 'katalog-roduktov':
        if len(parts) == 1: return 'katalog/index.html'
        return 'katalog/' + '/'.join(nice_slug(p) for p in parts[1:]) + '.html'
    if parts[0] == 'akcie':
        return 'akcie/index.html' if len(parts) == 1 else 'akcie/' + nice_slug(parts[1]) + '.html'
    if parts[0] == 'novinky':
        return 'novinky/index.html' if len(parts) == 1 else 'novinky/' + nice_slug(parts[1]) + '.html'
    if parts[0] == 'fotogaleria':
        return 'galeria/index.html' if len(parts) == 1 else 'galeria/' + nice_slug(parts[1]) + '.html'
    if slug == 'o-nas': return 'o-nas.html'
    if slug == 'sluzby': return 'sluzby.html'
    if slug == 'kontakt': return 'kontakt.html'
    if slug == 'akciovy-letak': return 'letak.html'
    return None


SKIP = {'error-page', 'kontakt__kontaktny-formular', 'kontakt__googlemap', 'mapa', 'sluzby__poradenstvo', 'katalog-roduktov__stresne-okna__velux', 'novinky'}
PAGES = {s: path_for(s) for s in SRC if s not in SKIP and path_for(s)}
URL2PATH = {SRC[s]['url']: p for s, p in PAGES.items()}
URL2PATH[OLD + '/sk.aspx'] = 'index.html'
URL2PATH[OLD + '/'] = 'index.html'


def rel(from_path, to_path):
    depth = from_path.count('/')
    return '../' * depth + to_path


def prefix(from_path):
    return '../' * from_path.count('/')


def children(slug):
    return sorted([s for s in PAGES if s.startswith(slug + '__') and s.count('__') == slug.count('__') + 1])


def text_of(h):
    t = re.sub(r'<[^>]+>', ' ', h)
    return re.sub(r'\s+', ' ', html.unescape(t)).strip()


def _sub(parent, tag):
    e = LH.Element(tag); parent.append(e); return e


def _drop(el):
    p = el.getparent()
    if p is not None:
        if el.tail:
            prev = el.getprevious()
            if prev is not None: prev.tail = (prev.tail or '') + el.tail
            else: p.text = (p.text or '') + el.tail
        p.remove(el)


# ---------- čistenie obsahu pôvodného webu ----------
def clean(raw, page_path):
    pre = prefix(page_path)
    try:
        root = LH.fragment_fromstring(raw, create_parent='div')
    except Exception:
        return ''
    # preč: skripty, iframy, navigácia galérie, prázdne a servisné prvky
    for el in root.xpath('.//script|.//iframe|.//hr|.//*[@class="clear"]|.//*[@id="content_gallery_navigation"]|.//a[@class="nodisplay"]|.//*[@id="panContent"]'):
        el.drop_tree()
    for el in root.xpath('.//h5'):
        if text_of(etree.tostring(el, encoding='unicode')).strip().lower() == 'galéria': el.drop_tree()
    # galéria fotiek: tabuľka content_gallery -> mriežka
    for tb in root.xpath('.//table[contains(@class,"content_gallery")]'):
        g = LH.Element('div'); g.set('class', 'galeria')
        for a in tb.xpath('.//a[@href]'):
            href = a.get('href'); m = re.search(r'images/gallery/(\d+)\.jpg', href)
            if not m: continue
            i = m.group(1)
            if not os.path.exists(os.path.join(ROOT, 'img/g', i + '.webp')): continue
            na = _sub(g, 'a'); na.set('href', pre + f'img/g/{i}.webp'); na.set('data-lb', '1')
            im = _sub(na, 'img'); im.set('src', pre + f'img/gt/{i}.webp'); im.set('alt', a.get('title') or 'Fotografia'); im.set('loading', 'lazy')
        tb.getparent().replace(tb, g)
    # obrázky
    for im in root.xpath('.//img'):
        src = im.get('src') or ''
        if src.startswith(pre + 'img/'): continue  # náhľady galérie vytvorené vyššie
        m = re.search(r'img=(\d+)', src)
        gm = re.search(r'images/gallery/_?(\d+)\.jpg', src)
        i = m.group(1) if m else (gm.group(1) if gm else None)
        for a in ('style', 'width', 'height', 'align', 'hspace', 'vspace', 'border', 'title'):
            if a in im.attrib: del im.attrib[a]
        if i and i in IMG_SIZES:
            w, h = IMG_SIZES[i]
            im.set('src', pre + f'img/p/{i}.webp'); im.set('width', str(w)); im.set('height', str(h)); im.set('loading', 'lazy')
            if not im.get('alt'): im.set('alt', '')
            if w >= 300:
                im.set('class', 'big')
                par = im.getparent()
                if par.tag != 'a':  # veľký obrázok sa dá otvoriť v plnej veľkosti
                    a = LH.Element('a'); a.set('href', pre + f'img/p/{i}.webp'); a.set('data-lb', '1')
                    par.replace(im, a); a.append(im)
            elif h <= 60 and w <= 200:
                im.set('class', 'logo')
        elif i and os.path.exists(os.path.join(ROOT, 'img/g', i + '.webp')):
            im.set('src', pre + f'img/g/{i}.webp'); im.set('class', 'big'); im.set('loading', 'lazy')
        else:
            _drop(im)
    # odkazy
    for a in root.xpath('.//a'):
        href = (a.get('href') or '').strip()
        if not href or href.startswith('javascript'):
            a.drop_tag(); continue
        if href.endswith('.pdf'):
            b = os.path.basename(href)
            if b not in PDF_LOCAL:  # súbor na pôvodnom webe už nie je – odkaz preč, text ostáva
                a.drop_tag(); continue
            a.set('href', rel(page_path, 'pdf/' + b))
            a.set('class', 'pdf'); a.set('target', '_blank'); a.set('rel', 'noopener')
            if not text_of(etree.tostring(a, encoding='unicode')): a.text = 'Stiahnuť PDF'
            continue
        if re.search(r'images/gallery/(\d+)\.jpg', href):
            i = re.search(r'images/gallery/(\d+)\.jpg', href).group(1)
            loc = f'img/p/{i}.webp' if i in IMG_SIZES else f'img/g/{i}.webp'
            a.set('href', pre + loc); a.set('data-lb', '1'); continue
        if href in URL2PATH:
            a.set('href', rel(page_path, URL2PATH[href])); continue
        if href.startswith(OLD):
            a.set('href', rel(page_path, 'index.html')); continue
        if href.startswith('http'):
            a.set('target', '_blank'); a.set('rel', 'noopener')
        for at in ('title', 'style'):
            if at in a.attrib: del a.attrib[at]
    # tabuľky značiek (logo + text) -> zoznam značiek; ostatné tabuľky ostávajú
    for tb in root.xpath('.//table'):
        rows = tb.xpath('./tbody/tr|./tr')
        two = rows and all(len(r.xpath('./td')) == 2 for r in rows)
        brandy = two and all(text_of(etree.tostring(r.xpath('./td')[1], encoding='unicode')) for r in rows) and all(not r.xpath('./td[1]//img[@class="big"]') for r in rows)
        if brandy:
            box = LH.Element('div'); box.set('class', 'znacky')
            for r in rows:
                c1, c2 = r.xpath('./td')
                it = _sub(box, 'div'); it.set('class', 'znacka')
                lg = _sub(it, 'div'); lg.set('class', 'lg')
                for im in c1.xpath('.//img'):
                    ln = c1.xpath('.//a[@href]')
                    if ln:
                        a = _sub(lg, 'a'); a.set('href', ln[0].get('href')); a.set('target', '_blank'); a.set('rel', 'noopener'); a.append(im)
                    else: lg.append(im)
                tx = _sub(it, 'div'); tx.set('class', 'tx')
                for ch in list(c2): tx.append(ch)
                tx.text = (c2.text or '') + (tx.text or '')
            tb.getparent().replace(tb, box)
        else:
            for at in list(tb.attrib): del tb.attrib[at]
            tb.set('class', 'tbl')
            wrap = LH.Element('div'); wrap.set('class', 'scroll')
            tb.getparent().replace(tb, wrap); wrap.append(tb)
    # atribúty a obalové značky
    for el in root.iter():
        if not isinstance(el.tag, str): continue
        for at in ('style', 'align', 'border', 'cellpadding', 'cellspacing', 'id', 'lang', 'dir', 'valign', 'bgcolor', 'nowrap'):
            if at in el.attrib: del el.attrib[at]
        if el.tag in ('span', 'font', 'u', 'center') or (el.tag == 'div' and el.get('class') not in ('znacky', 'znacka', 'lg', 'tx', 'galeria', 'scroll') and el is not root):
            el.drop_tag()
    for el in root.xpath('.//td|.//th|.//li|.//p'):
        if 'class' in el.attrib and el.get('class') not in ('big',): del el.attrib['class']
    out = etree.tostring(root, encoding='unicode', method='html')
    out = re.sub(r'^<div>|</div>$', '', out.strip())
    out = re.sub(r'<p>(\s|&#160;|&nbsp;|<br>|<br/>|<br />)*</p>', '', out)
    out = re.sub(r'(<br>\s*){3,}', '<br><br>', out)
    out = out.replace('&#160;', ' ')
    out = re.sub(r'<p>\s*/f(?=<img)', '<p>', out)  # preklep z pôvodného webu
    return out


def parser(path, ctx=None):
    return obsah.Parser(IMG_SIZES, PDF_LOCAL, URL2PATH, path, rel, ctx)


def first_big(slug, minw=180, minh=100):
    """Prvý väčší obrázok podstránky (na kartu značky, novinky)."""
    for i, e in SRC[slug]['imgs']:
        if i in IMG_SIZES and IMG_SIZES[i][0] >= minw and IMG_SIZES[i][1] >= minh: return i
    return None


def ctx_for(slug):
    """Súvislosti pre katalógovú stránku: kategória, jej fotka, podstránky značiek."""
    parts = slug.split('__')
    if parts[0] != 'katalog-roduktov' or len(parts) < 2: return {}
    cat = KAT[parts[1]]; catslug = 'katalog-roduktov__' + parts[1]
    subs = {c.split('__')[2]: (PAGES[c], nice_title(SRC[c]['title'])) for c in children(catslug)}
    sub_img = {PAGES[c]: ('p/' + first_big(c)) for c in children(catslug) if first_big(c)}
    return {'kat': parts[1], 'kat_img': cat[4], 'subs': subs, 'sub_img': sub_img}


def content(slug, path):
    """Obsah pôvodnej stránky prerobený do moderných blokov."""
    p = parser(path, ctx_for(slug))
    return p.render(p.blocks(SRC[slug]['html']))


def snippet(slug, n=110):
    p = parser('x.html')
    t = p.plain(p.blocks(SRC[slug]['html']))
    return (t[:n].rsplit(' ', 1)[0] + '…') if len(t) > n else t


# ---------- šablóna ----------
NAV = [('index.html', 'Úvod'), ('akcie/index.html', 'Akcie'), ('katalog/index.html', 'Katalóg'), ('novinky/index.html', 'Novinky'), ('sluzby.html', 'Služby'), ('doprava.html', 'Doprava'), ('galeria/index.html', 'Galéria'), ('o-nas.html', 'O nás'), ('kontakt.html', 'Kontakt')]


def breadcrumb_ld(path, crumbs):
    """BreadcrumbList pre Google: tie isté položky ako viditeľná navigačná cesta."""
    if not crumbs: return ''
    items = [{"@type": "ListItem", "position": i + 1, "name": texty._typografia(html.unescape(re.sub(r'<[^>]+>', '', opravy(t)))), "item": url_abs(p or path)} for i, (p, t) in enumerate(crumbs)]
    return '<script type="application/ld+json">' + json.dumps({"@context": "https://schema.org", "@type": "BreadcrumbList", "itemListElement": items}, ensure_ascii=False) + '</script>\n'


FARBA = '#b42226'   # farba lišty prehliadača (theme-color, manifest): červená lišta webu vo všetkých témach (Mário 18. 11. 2026: „vrchná aj spodná časť stránky bude červená“; 16. – 18. 11. biela #ffffff, pri ?tema=tmava #111111)
TEMA = 'farebna'    # predvolená téma v atribúte data-tema na <html> každej stránky (farebná aj bez JS; zdroj/tema-head.js)


def zmensi_js(s):
    """Zmenší zdroj skriptu zo zdroj/: bez komentárov /* */ a // (za kódom len s medzerou pred aj za //), medzery okolo
    interpunkcie preč; reťazce v úvodzovkách ostávajú bez zmeny. Zdroj musí mať bodkočiarky všade (riadky sa spoja)."""
    s = re.sub(r'/\*.*?\*/', '', s, flags=re.S)
    riadky = []
    for r in s.split('\n'):
        r = re.sub(r'\s+//\s.*$', '', r).strip()
        if r and not r.startswith('//'): riadky.append(r)
    casti = re.split(r"('(?:\\.|[^'\\])*'|\"(?:\\.|[^\"\\])*\")", ' '.join(riadky))
    for i in range(0, len(casti), 2):
        casti[i] = re.sub(r'\s*([{}()\[\];,=:+\-*/<>!?&|])\s*', r'\1', re.sub(r'\s+', ' ', casti[i]))
    return ''.join(casti).strip()


def zmensi_css(s):
    """Zmenší zdroj štýlu zo zdroj/: bez komentárov, medzery okolo { } ; , > a za dvojbodkou preč (medzery okolo + a -
    v calc() ostávajú). Zdroj nemá dvojbodku s medzerou v selektore."""
    s = re.sub(r'\s+', ' ', re.sub(r'/\*.*?\*/', '', s, flags=re.S))
    return re.sub(r':\s+', ':', re.sub(r'\s*([{};,>])\s*', r'\1', s)).replace(';}', '}').strip()


def prechody_head():
    """Skript prechodov medzi stránkami (zdroj zdroj/prechody.js bez komentárov) a pravidlá prípravy stránky
    (Speculation Rules): cieľ dlaždice katalógu, akcie alebo novinky sa začne pripravovať pri dotyku
    (eagerness conservative = pointerdown), takže fotka hlavičky je pri prechode načítaná. Len stránky .html
    toho istého webu, nikdy PDF, subory/, mailto: ani tel:. Rovnaký blok je ručne v index.html (kontrola_uvodu)."""
    js = zmensi_js(open(os.path.join(ROOT, 'zdroj', 'prechody.js'), encoding='utf-8').read())
    pravidla = {"prerender": [{"where": {"and": [{"selector_matches": "a.cat, a.deal, a.nov"}, {"href_matches": "/*.html"}]}, "eagerness": "conservative"}]}
    return '<script>' + js + '</script>\n<script type="speculationrules">' + json.dumps(pravidla, separators=(',', ':')) + '</script>\n'


PRECHODY_HEAD = prechody_head()


def tema_head():
    """Skript témy podkladu (zdroj zdroj/tema-head.js). Predvolená farebná téma je v HTML (data-tema="farebna" na <html>,
    konštanta TEMA), skript ju pred štýlom každej stránky len prepne na porovnanie: ?tema=svetla (bez atribútu) alebo
    ?tema=tmava, voľba sa pamätá v localStorage, ?tema=farebna ju zruší; všetko pred prvým vykreslením (bez bliku).
    Rovnaký blok je ručne v index.html (kontrola_uvodu) a medzi značkami <!--tema--> v asistent/ochrana-udajov.html
    (ochrana_prechody). Tokeny: site.css, časti Tmavá téma a Farebná téma."""
    return '<script>' + zmensi_js(open(os.path.join(ROOT, 'zdroj', 'tema-head.js'), encoding='utf-8').read()) + '</script>\n'


TEMA_HEAD = tema_head()


def uvitanie_bloky():
    """Uvítanie „Brána“ pred úvodom (len index.html): štyri bloky zo zdroj/uvitanie-head.js, uvitanie.css,
    uvitanie.html a uvitanie.js. Úvod je ručný, build.py ho neprepisuje: bloky sa vložia ručne (zdroj/uvitanie_vloz.py:
    head a style pred skript uv-ide v <head>, prekryv ako prvý prvok <body>, aby bol pozdrav v prvom vykreslení, skript
    za hlavičkou a menu tesne pred <main>) a kontrola_uvodu() overí, že sú v index.html
    práve raz a zhodujú sa so zdrojom. Vypnutie: VYP = 1 v uvitanie-head.js alebo zmazať štyri bloky (README, Úvod)."""
    z = lambda n: open(os.path.join(ROOT, 'zdroj', n), encoding='utf-8').read()
    tpl = ''.join(r.strip() for r in re.sub(r'<!--.*?-->', '', z('uvitanie.html'), flags=re.S).split('\n'))
    return {'style': '<style>' + zmensi_css(z('uvitanie.css')) + '</style>',
            'head': '<script>' + zmensi_js(z('uvitanie-head.js')) + '</script>',
            'sablona': tpl,
            'skript': '<script>' + zmensi_js(z('uvitanie.js')) + '</script>'}


# Fotka v hlavičke podstránky: ostrá, v ráme (počítač vpravo do 520 px, telefón pod textom celou šírkou obsahu, výška 230 px),
# bez stmavenia a bez paralaxy. Skutočné fotky areálu predajne (img/uvod, existujúce šírky AVIF a WebP) a áut firmy (img/p) tam, kde
# ukazujú presne ten tovar alebo firmu; ilustračné fotky img/hd (verzia 1200 px, q80) len pri kategóriách tovaru.
# Výrez: object-position drží palety a tovar v zábere.
UVOD_FOTO = {   # názov: (šírky v názvoch súborov, skutočný rozmer najväčšieho, object-position)
    # pas-dvor-1920 má po vyrovnaní horizontu (elegantná úprava 5. 11. 2026, nič nezväčšené) 1848 × 1040: deskriptor
    # najväčšieho súboru v srcset je jeho skutočná šírka, názov súboru ostáva.
    'zasoba-tehly': ((480, 720, 856), (856, 1070), '50% 42%'),
    'zasoba-porfix': ((480, 720, 900), (900, 1125), '50% 56%'),
    'zasoba-stadreko': ((480, 720, 900), (900, 1125), '50% 45%'),
    'zasoba-rezivo': ((480, 720, 900), (900, 1125), '50% 52%'),
    'pas-dvor': ((1280, 1920), (1848, 1040), '20% 55%'),
    'dvor-predajna': ((800, 1200), (1200, 800), '28% 55%'),
}
FOTO_SIZES = '(max-width:700px) calc(100vw - 36px), (max-width:1000px) 40vw, 520px'
# Fotky od majiteľa (e-mail 8./9. 11. 2026, snímky ~1320 px upravené vzhľadom Svetlé ráno; zápis majitel/podklady/assets/ZAPIS.md):
# img/predajna/<názov>-<šírka>.avif|webp, šírky 480/720/960/1290 (1290 ≈ 1:1 so zdrojom) a 1720 (zväčšenie 1,33×, len na celú
# šírku okna); zvislé výrezy -t- pre telefón. Výrezy (object-position) držia tovar a predajňu v zábere. Úvodná fotka 11 je
# provizórna, kým majiteľ nepotvrdí „fotku číslo 5“ (hárok majitel/podklady/fotky-cislovane.jpg). Dve autá (10) sú len
# v Doprave a Službách, nie na úvode.
PREDAJNA_POS = {'01-predajna-naradie': '50% 50%', '02-tvarnice-obloha': '50% 55%', '03-baumit-sklad': '50% 55%', '04-ytong-porfix': '55% 50%',
                '05-hala-vozik': '50% 55%', '06-regal-profily': '50% 45%', '07-univer-bau-sklad': '50% 55%', '08-predajna-pult': '50% 45%',
                '09-tabula-ulica': '58% 45%', '10-auta-firmy': '50% 55%', '11-tvarnice-porfix-cesta': '50% 55%', '12-predajna-regaly': '50% 50%',
                '13-dlazba-sklad': '50% 60%'}
PREDAJNA_ALT = {   # opis toho, čo je na fotke (STYL §10); značky len tie, ktoré sú na obaloch čitateľné
    '01-predajna-naradie': 'Predajňa Stavebnín Richtárik zvnútra: náradie, rezné kotúče a vedrá na regáloch',
    '02-tvarnice-obloha': 'Palety betónových tvárnic v areáli predajne Stavebnín Richtárik pod modrou oblohou',
    '03-baumit-sklad': 'Palety omietok a mált Baumit v sklade predajne',
    '04-ytong-porfix': 'Palety pórobetónu Ytong a Porfix v areáli predajne v Nitre',
    '05-hala-vozik': 'Krytá hala s vrecovanými zmesami a vysokozdvižným vozíkom',
    '06-regal-profily': 'Regál s oceľovými profilmi v areáli predajne',
    '07-univer-bau-sklad': 'Palety lepidiel a omietok Univer Bau v sklade predajne',
    '08-predajna-pult': 'Predajňa Stavebnín Richtárik s pultom a regálmi, nad vchodom tabuľa Richtárik Stavebniny',
    '09-tabula-ulica': 'Tabuľa Stavebniny Richtárik pri ceste pred predajňou v Nitre – Horných Krškanoch',
    '10-auta-firmy': 'Dve nákladné autá Stavebnín Richtárik s nápisom firmy, jedno s mechanickou rukou',
    '11-tvarnice-porfix-cesta': 'Predajňa Stavebnín Richtárik v Nitre: rad paliet betónových tvárnic a materiál v červenej fólii pri ceste k predajni',
    '12-predajna-regaly': 'Predajňa zvnútra: lopaty, násady a náradie na regáloch',
    '13-dlazba-sklad': 'Palety betónovej dlažby v areáli predajne, v pozadí sklad',
}


def predajna_sirky(meno):
    """Existujúce šírky fotky z img/predajna (podľa súborov, nie podľa zoznamu)."""
    z = os.path.join(ROOT, 'img', 'predajna')
    return sorted(int(m.group(1)) for f in os.listdir(z) for m in [re.fullmatch(re.escape(meno) + r'-(\d+)\.webp', f)] if m)


def predajna_picture(pre, meno, sizes, alt=None, lazy=True, max_sirka=1290, pos=None, cls='', fetch=False, tel=''):
    """<picture> fotky od majiteľa: AVIF a WebP srcset do max_sirka, src najväčšia WebP, width a height zo súboru.
    tel: zdroje <source media> pre telefón pred ostatnými (výrez hlavičky, telefon_zdroje)."""
    sir = [s for s in predajna_sirky(meno) if s <= max_sirka] or predajna_sirky(meno)[:1]
    w, h = webp_rozmer(os.path.join(ROOT, f'img/predajna/{meno}-{sir[-1]}.webp'))
    ss = lambda ext: ', '.join(f'{pre}img/predajna/{meno}-{s}.{ext} {s}w' for s in sir)
    a = PREDAJNA_ALT[meno] if alt is None else alt
    p = pos or PREDAJNA_POS.get(meno, '50% 50%')
    extra = ' fetchpriority="high"' if fetch else (' loading="lazy" decoding="async"' if lazy else ' decoding="async"')
    return (f'<picture{" class=" + chr(34) + cls + chr(34) if cls else ""}>{tel}<source type="image/avif" srcset="{ss("avif")}" sizes="{sizes}">'
            f'<img src="{pre}img/predajna/{meno}-{sir[-1]}.webp" srcset="{ss("webp")}" sizes="{sizes}" width="{w}" height="{h}" alt="{html.escape(a, quote=True)}" style="object-position:{p}"{extra}></picture>')
# Fotka hlavičky podľa stránky (prednosť pred head_img volajúceho): fotky od majiteľa (img/predajna) pri prehľadových stránkach,
# Kontakte, O nás, Službách a Doprave a pri kategóriách s tým istým tovarom, skutočný tovar z img/uvod pri tehlách, Porfixe,
# dlažbe a rezive; ostatné akcie a novinky
# fotka kategórie tovaru (img/hd). Leták je bez fotky.
HLAVICKA_FOTO = {
    'katalog/index.html': 'predajna:11-tvarnice-porfix-cesta', 'akcie/index.html': 'predajna:04-ytong-porfix', 'galeria/index.html': 'predajna:02-tvarnice-obloha',
    'kontakt.html': 'predajna:13-dlazba-sklad', 'o-nas.html': 'predajna:08-predajna-pult', 'sluzby.html': 'predajna:10-auta-firmy',
    'katalog/sypke-zmesy/baumit.html': 'predajna:03-baumit-sklad',
    'katalog/murovaci-material/ytong.html': 'predajna:04-ytong-porfix',
    'katalog/stavebne-naradie-doplnky.html': 'predajna:12-predajna-regaly', 'katalog/murovaci-material/pezinske-tehelne.html': 'uvod:zasoba-tehly',
    'katalog/murovaci-material/porfix.html': 'porfix-stavba',
    # Lajko 13. 11. 2026 („fotky zmeniť, Porfix odtiaľ ber fotky, sadrokartón fotka“): Porfix – stavba z pórobetónu Porfix z webu
    # výrobcu (porfix.sk; pred spustením súhlas Porfixu, img/FOTKY.md), sadrokartón – montáž dosiek (Pexels), komín – pálená
    # strecha s komínom (Pexels), betónové tvárnice – Máriova fotka 02 namiesto keramických tehál, vinylová podlaha – kladenie
    # podlahy (Pexels) namiesto sadrokartónu; 13. 11. 2026 po kontrole hotová miestnosť s podlahou (podlaha-izba, Pexels 7031616)
    # namiesto kladenia podlahy s holým telom montéra (podlaha-montaz pôsobila lacno a cudzo).
    'novinky/index.html': 'zahrada', 'novinky/betonove-vyrobky.html': 'predajna:02-tvarnice-obloha', 'novinky/dekoracne-kamene.html': 'dlazba',
    'novinky/topstone-oprava-starych-chodnikov.html': 'dlazba', 'novinky/delap-ohybny-kamenny-obklad.html': 'fasada',
    'novinky/ekostyren.html': 'beton', 'novinky/garaze-zahradne-domceky.html': 'kat:garaz',   # Máriova fotka garáže (18. 11. 2026)
    'novinky/magic-floor-vynilova-podlaha.html': 'podlaha-izba', 'novinky/vyrobky-z-plastu.html': 'zahrada',
    'letak.html': None, 'caste-otazky.html': None, 'doprava.html': 'predajna:10-auta-firmy',
    # strešné okná: Máriova fotka otvoreného strešného okna (príloha e-mailu 18. 11. 2026, poslaná k oknám Fakro) aj na
    # podstránkach Fakro; hlavná stránka Strešné okná ju má z KAT_FOTO (do 18. 11. 2026 Pexels okno-strecha)
    'katalog/stresne-okna/fakro.html': 'kat:stresne-okno-fakro',
    'katalog/stresne-okna/fakro/fakro-schody-vylezy.html': 'kat:stresne-okno-fakro',
}
# Majiteľ 17. 11. 2026 („katalóg výrobkov – vymeniť fotky za tie, čo som poslal v prílohe“): hlavné stránky 10 kategórií majú
# jeho fotky (img/kat, nastroje/foto_maria.sh, img/FOTKY.md). Dlaždice skupín na úvode a v Katalógu ostávajú ilustrácie (Lajko
# 16. 11. 2026); podstránky značiek si nechávajú doterajšiu fotku, aby nedostali tovar inej značky.
KAT_FOTO = {
    'katalog/stresne-kritiny.html': 'stresne-kritiny-strecha', 'katalog/sypke-zmesy.html': 'sypke-zmesy-univer-bau',
    'katalog/stavebne-rezivo.html': 'stavebne-rezivo-hranoly', 'katalog/murovaci-material.html': 'murovaci-material-porotherm',
    'katalog/hutny-material.html': 'hutny-material-rury', 'katalog/izolacny-material.html': 'izolacny-material-podkrovie',
    'katalog/fasadny-system.html': 'fasadny-system-rez', 'katalog/farby-laky.html': 'farby-laky-chemolak',
    'katalog/dlazby.html': 'dlazby-vzorkova-plocha', 'katalog/podhlady-pvc.html': 'podhlady-pvc-pergola',
    # Mário 18. 11. 2026 („vymeníte obrázky v katalógu výrobkov za nové, čo som Vám poslal: … strešné okná, dvere okná,
    # sadrokartón“; prílohy e-mailu 10:38): namiesto Pexels okno-strecha, dvere a sadrokarton-montaz. Sypké zmesi nový obrázok
    # v prílohách nemajú – ostáva Univer Bau (README Čaká na podklady).
    'katalog/stresne-okna.html': 'stresne-okno-fakro', 'katalog/dvere-okna.html': 'dvere-okna-predajna',
    'katalog/sadrokartonovy-zateplovaci-system.html': 'sadrokarton-podhlad',
}
HLAVICKA_FOTO.update({p: 'kat:' + m for p, m in KAT_FOTO.items()})
KAT_FOTO_ALT = {   # opis toho, čo je na fotke (značky len tie, ktoré sú na obaloch čitateľné)
    'stresne-kritiny-strecha': 'Strecha z pálených škridiel, na nej kôpka škridiel a ruka s výkresom',
    'sypke-zmesy-univer-bau': 'Palety vriec Univer Bau v sklade: lepidlá, omietky a suchý betón',
    'stavebne-rezivo-hranoly': 'Stohy stavebných hranolov na snehu',
    'murovaci-material-porotherm': 'Keramické tehly na základovej doske, za nimi zabalené palety tehál',
    'hutny-material-rury': 'Oceľové rúry a profily uložené v regáli',
    'izolacny-material-podkrovie': 'Podkrovie zateplené minerálnou vlnou pod fóliou, role izolácie Isover a rebrík',
    'fasadny-system-rez': 'Rez zatepľovacím systémom: tehlové murivo, izolačné dosky s kotvami, sieťka a omietka',
    'farby-laky-chemolak': 'Regály s plechovkami farieb Chemolak a vzorkovníky farieb',
    'dlazby-vzorkova-plocha': 'Vzorková plocha betónových dlažieb a múrikov pod holým nebom',
    'podhlady-pvc-pergola': 'Pergola s lavicami a stolom, v pozadí farebné plotovky',
    'stresne-okno-fakro': 'Otvorené strešné okno v streche z pálených škridiel',
    'dvere-okna-predajna': 'Ukážky interiérových dverí, zárubní a kľučiek vo vzorkovej predajni',
    'sadrokarton-podhlad': 'Rošt podhľadu z kovových profilov pod OSB doskami, časť už zakrytá sadrokartónom',
    # hlavičky akcií a novinky (Mário 18. 11. 2026: „akcie tovaru treba vymeniť obrázky“; data/akcie.json, data/novinky.json)
    'tehla-termobrik': 'Paleta tehál zabalená v červenej fólii s nápisom TermoBRIK',
    'komin-stadreko': 'Schéma komínového systému v reze s napojenou krbovou vložkou a kotlom',
    'krytina-blachotrapez': 'Detail plechovej strešnej krytiny v červenej farbe',
    'garaz': 'Plechová garáž s otvorenými dverami',
}
# fotky, ktoré sa v hlavičke ukazujú celé na bielom (object-fit contain), nie orezané na rám 4 : 3: schéma komína na výšku
KAT_FOTO_CELA = {'komin-stadreko': '(max-width:700px) 160px, 260px'}
# fotky hlavičiek akcií sú v data/akcie.json (pole hlavicka; nová akcia zo správy si vyberá z existujúcich hlavičiek,
# sprava/kostry/konstanty.json → hlavicky). Akcia môže mať aj vlastnú veľkú fotku hore nahratú v správe (objekt namiesto
# názvu): tú vykreslí oblasť hlavicka z údajov (vykreslenie.hlavicka_foto), page() ju neskladá.
HLAVICKA_FOTO.update({a['stranka']: a['hlavicka'] if isinstance(a['hlavicka'], str) else None for a in AKCIE if a['stranka']})


# Telefón (do 480 px): rám fotky je celá šírka obsahu × 230 px, preto dostane výrez 720 × 468 (zdroj/hlavicky.sh) namiesto
# celej fotky na výšku. Menej bajtov pred LCP na pomalej sieti; 720 px je aspoň 1,6-násobok šírky rámu (README).
# Máriove fotky (img/predajna/hlavicka, 13. 11. 2026): ten istý výrez z -1290 v polohe PREDAJNA_POS – bez neho si telefón
# s DPR 3 bral -1290 (napr. akcia Betónové tvárnice 98,8 kB namiesto 40,5 kB; AVIF crf 32, zdroj je snímka obrazovky).
FOTO_TEL = '(max-width:480px)'


def telefon_zdroje(pre, druh, meno):
    """<source> s výrezom pre telefón, ak výrez existuje (img/uvod/hlavicka/, img/hd/hlavicka/)."""
    zlozka = {'uvod': 'img/uvod/hlavicka', 'hd': 'img/hd/hlavicka', 'predajna': 'img/predajna/hlavicka', 'kat': 'img/kat/hlavicka'}.get(druh)
    if not zlozka or not os.path.exists(os.path.join(ROOT, f'{zlozka}/{meno}-720.avif')): return ''
    return ''.join(f'<source media="{FOTO_TEL}" type="image/{ext}" srcset="{pre}{zlozka}/{meno}-720.{ext} 720w" sizes="calc(100vw - 36px)">'
                   for ext in ('avif', 'webp'))


def foto_hlavicky(path, spec):
    """<figure> s fotkou hlavičky. spec: 'predajna:<názov>' (fotka od majiteľa, img/predajna), 'uvod:<názov>' (skutočná fotka
    areálu predajne, img/uvod), 'kat:<názov>' (fotka kategórie od majiteľa, img/kat), 'p:<číslo>' (fotka z pôvodného webu),
    inak '<názov>' alebo 'hd:<názov>' (img/hd, -1200 so srcset 2400 px)."""
    pre = prefix(path)
    druh, meno = spec.split(':', 1) if ':' in spec else ('hd', spec)
    tel = telefon_zdroje(pre, druh, meno)
    if druh == 'predajna':
        img = predajna_picture(pre, meno, FOTO_SIZES, alt='', lazy=False, fetch=True, tel=tel)
    elif druh == 'kat':
        # fotka od majiteľa (img/kat): šírky podľa súborov, najväčšia = skutočná šírka výrezu; opis z KAT_FOTO_ALT
        z = os.path.join(ROOT, 'img', 'kat')
        sir = sorted(int(m.group(1)) for f in os.listdir(z) for m in [re.fullmatch(re.escape(meno) + r'-(\d+)\.webp', f)] if m)
        w, h = webp_rozmer(os.path.join(z, f'{meno}-{sir[-1]}.webp'))
        ss = lambda ext: ', '.join(f'{pre}img/kat/{meno}-{s}.{ext} {s}w' for s in sir)
        sz = KAT_FOTO_CELA.get(meno, FOTO_SIZES)   # celá fotka na výšku je v ráme užšia
        img = (f'<picture>{tel}<source type="image/avif" srcset="{ss("avif")}" sizes="{sz}">'
               f'<img src="{pre}img/kat/{meno}-{sir[-1]}.webp" srcset="{ss("webp")}" sizes="{sz}" width="{w}" height="{h}" '
               f'alt="{html.escape(KAT_FOTO_ALT[meno], quote=True)}" fetchpriority="high"></picture>')
        if meno in KAT_FOTO_CELA: return f'<figure class="ph-foto cela">{img}</figure>'
    elif druh == 'uvod':
        sir, (w, h), pos = UVOD_FOTO[meno]
        ss = lambda ext: ', '.join(f'{pre}img/uvod/{meno}-{s}.{ext} {w if s == sir[-1] else s}w' for s in sir)
        img = (f'<picture>{tel}<source type="image/avif" srcset="{ss("avif")}" sizes="{FOTO_SIZES}">'
               f'<img src="{pre}img/uvod/{meno}-{sir[-1]}.webp" srcset="{ss("webp")}" sizes="{FOTO_SIZES}" width="{w}" height="{h}" alt="" style="object-position:{pos}" fetchpriority="high"></picture>')
    elif druh == 'p':
        w, h = IMG_SIZES[meno]
        img = f'<img src="{pre}img/p/{meno}.webp" width="{w}" height="{h}" alt="" fetchpriority="high">'
    else:
        if os.path.exists(os.path.join(ROOT, f'img/hd/{meno}-1200.webp')):
            w, h = webp_rozmer(os.path.join(ROOT, f'img/hd/{meno}-1200.webp'))
            w2 = webp_rozmer(os.path.join(ROOT, f'img/hd/{meno}.webp'))[0]   # skutočná šírka (fotka výrobcu má 1613 px, nie 2400)
            # -600 len pri fotkách s jemnou štruktúrou (zdroj/hlavicky.sh, KVALITA): rám na počítači má 520 px (A-3, 17. 11. 2026)
            s600 = f'{pre}img/hd/{meno}-600.webp 600w, ' if os.path.exists(os.path.join(ROOT, f'img/hd/{meno}-600.webp')) else ''
            img = f'<img src="{pre}img/hd/{meno}-1200.webp" srcset="{s600}{pre}img/hd/{meno}-1200.webp 1200w, {pre}img/hd/{meno}.webp {w2}w" sizes="{FOTO_SIZES}" width="{w}" height="{h}" alt="" fetchpriority="high">'
        else:
            w, h = webp_rozmer(os.path.join(ROOT, f'img/hd/{meno}.webp'))
            img = f'<img src="{pre}img/hd/{meno}.webp" width="{w}" height="{h}" alt="" fetchpriority="high">'
        if tel: img = f'<picture>{tel}{img}</picture>'
    return f'<figure class="ph-foto">{img}</figure>'


def pp_foto(z):
    """Fotka zastávky z img/predajna (zastávka typu panoráma má vlastný kľúč 'nahlad')."""
    return z.get('foto') or z['nahlad']


def pp_pocet(n):
    return f'{n} ' + ('zastávka' if n == 1 else 'zastávky' if n < 5 else 'zastávok')


def prehliadka_blok(pre, sizes='(max-width:700px) 100vw, 1184px'):
    """Komponent „Prechádzka predajňou“ (.pp; site.css, site.js, zdroj/prechadzka.js). Náhľad je fotka prvej zastávky; tlačidlo
    „Prejsť sa predajňou“ a záložky sú skryté (hidden), kým ich site.js neodkryje – bez JS ostáva fotka prvej zastávky a pod ňou
    galéria ostatných zastávok s popismi (<noscript>). Modul prechádzky, fotky zastávok ani rám Googlu sa nenačítajú pred
    kliknutím. Záložka „Pohľad z ulice (Google)“ je v bloku len s ULICA_GOOGLE alebo PANORAMA['src'] (atribúty data-ulica,
    data-panorama-src). Ten istý blok je na úvode (ručne, kontrola_uvodu overí zhodu) a na Kontakte. Okno nemá triedu rvimg
    (pásy okna kina viazané na posun by po skoku odkazom #prehliadka ostali na fotke; fotka tu stojí)."""
    z0, n = PRECHADZKA[0], len(PRECHADZKA)
    zalozky = (f'<div class="pp-hlava" role="tablist" aria-label="Spôsob prehliadky" hidden>'
               f'<button class="pp-t1" type="button" role="tab" id="pp-t1" aria-selected="true" aria-controls="pp-p1">Prechádzka predajňou</button>'
               f'<button class="pp-t2" type="button" role="tab" id="pp-t2" aria-selected="false" aria-controls="pp-p2" tabindex="-1">Pohľad z ulice (Google)</button></div>') if PP_ULICA else ''
    panel = ' role="tabpanel" aria-labelledby="pp-t1"' if PP_ULICA else ''
    veta = ('Fotku posúvajte ťahaním prstom alebo myšou; dva prsty, dvojité ťuknutie alebo tlačidlá + a − ju priblížia. Medzi '
            'zastávkami prejdete šípkami na fotke, pásom náhľadov alebo klávesmi ← → ↑. Fotky zastávok sa načítajú až po kliknutí.')
    if PP_ULICA: veta += (' Pohľad z ulice načíta obsah z Google Máp – tiež až po kliknutí na záložku alebo na šípku „Pohľad z ulice '
                          '(Google)“; dovtedy sa Googlu nič neodosiela.')
    galeria = ''.join(f'<li><figure>{predajna_picture(pre, pp_foto(z), "(max-width:700px) 50vw, 380px", max_sirka=720)}<figcaption>{i}. {z["nazov"]}</figcaption></figure></li>'
                      for i, z in enumerate(PRECHADZKA[1:], 2))
    return (f'<figure class="pp" id="prehliadka" data-panorama-src="{html.escape(PANORAMA["src"], quote=True)}" data-ulica="{html.escape(ULICA_SRC if ULICA_GOOGLE else "", quote=True)}">'
            f'<div class="pp-okno">{zalozky}<div class="pp-ram">'
            f'<div class="pp-javisko" id="pp-p1"{panel}>{predajna_picture(pre, pp_foto(z0), sizes, max_sirka=1720)}'
            f'<span class="pp-znak" aria-hidden="true">Prechádzka · {pp_pocet(n)}</span>'
            f'<div class="pp-stred"><button class="btn primary pp-start" type="button" hidden>Prejsť sa predajňou</button></div></div>'
            f'<div class="pp-ulica" id="pp-p2"{" role=" + chr(34) + "tabpanel" + chr(34) + " aria-labelledby=" + chr(34) + "pp-t2" + chr(34) if PP_ULICA else ""} hidden></div>'
            f'<div class="pp-lista" hidden><button class="pp-cela" type="button">Celá obrazovka</button>'
            f'<button class="pp-zavri" type="button">Zavrieť</button></div></div>'
            f'<div class="pp-pata" hidden></div></div>'
            f'<p class="pp-stav" role="status"></p>'
            f'<noscript><p class="pp-prva">1. {z0["nazov"]}</p><ol class="pp-galeria" start="2">{galeria}</ol></noscript>'
            f'<figcaption class="pp-info">Skutočné fotky predajne v {n} zastávkach. <span class="pp-rada" hidden>{veta}</span></figcaption></figure>')


def prehliadka_sekcia(pre):
    """Nadpis a komponent prechádzky (Kontakt; na úvode je nadpis v sekcii úvodu ručne)."""
    return (f'<div class="pp-sek"><div class="head"><div class="eyebrow">Predajňa</div><h2><span class="dr"><span>{PP_NADPIS}</span></span></h2>'
            f'<p class="lede">{PP_LEDE}</p></div>{prehliadka_blok(pre)}</div>')


def prechadzka_data():
    """Zoznam zastávok pre zdroj/prechadzka.js (var DATA): cesty súborov celé a doslovné, aby ich nasadenie/balik.sh našiel
    ako odkazované (obrázok bez odkazu v stránke, štýle alebo skripte do balíka nejde)."""
    ids = [z['id'] for z in PRECHADZKA]
    assert len(set(ids)) == len(ids), 'PRECHADZKA: dve zastávky s rovnakým id'
    von = []
    for z in PRECHADZKA:
        foto = pp_foto(z)
        for ciel, *_ in z['sipky']: assert ciel in ids and ciel != z['id'], f'PRECHADZKA: šípka zo zastávky {z["id"]} na neznámu zastávku {ciel}'
        for ext in ('avif', 'webp'): assert os.path.exists(os.path.join(ROOT, f'img/prechadzka/{foto}-160.{ext}')), f'chýba náhľad img/prechadzka/{foto}-160.{ext} (nahlady.py)'
        o = {'id': z['id'], 'n': z['nazov'], 'c': list(z['stred']), 's': [list(x) for x in z['sipky']],
             't': [f'img/prechadzka/{foto}-160.avif', f'img/prechadzka/{foto}-160.webp']}
        if z.get('ulica') and PP_ULICA: o['g'] = list(z['ulica'])   # šípka „Pohľad z ulice (Google)“ – len so záložkou Googlu
        if z.get('panorama'):
            assert os.path.exists(os.path.join(ROOT, z['panorama'])), f'PRECHADZKA: chýba súbor panorámy {z["panorama"]}'
            rozmer = jpeg_rozmer(os.path.join(ROOT, z['panorama'])) if z['panorama'].lower().endswith(('.jpg', '.jpeg')) else obr_rozmer(os.path.join(ROOT, z['panorama']))
            assert rozmer, f'PRECHADZKA: panoráma {z["panorama"]} musí byť JPEG, WebP alebo PNG'
            w, h = rozmer
            o.update({'p': z['panorama'], 'u': z.get('uhol', 360 if abs(w / h - 2) < 0.06 else 180), 'w': w, 'h': h, 'a': z.get('alt') or z['nazov']})
        else:
            sir = [x for x in predajna_sirky(foto) if x >= 720]
            o.update({'w': z['zdroj'][0], 'h': z['zdroj'][1], 'a': PREDAJNA_ALT[foto], 'm': max(x for x in sir if x <= 1290),
                      'f': [[x, f'img/predajna/{foto}-{x}.avif', f'img/predajna/{foto}-{x}.webp'] for x in sir]})
        von.append(o)
    return {'lim': PRECHADZKA_LIMIT, 'z': von}


def prechadzka_js():
    """Prechádzka predajňou: zdroj/prechadzka.js zmenšený do assets/prechadzka.js so zoznamom zastávok na začiatku (modul,
    site.js ho importuje až po kliknutí) a prehliadač panorám zdroj/panorama.js do assets/panorama.js (importuje ho
    prechádzka, len keď má zastávku typu panoráma)."""
    von = []
    data = 'var DATA=' + json.dumps(prechadzka_data(), ensure_ascii=False, separators=(',', ':')) + ';'
    for meno, pred in (('prechadzka', data), ('panorama', '')):
        t = pred + zmensi_js(open(os.path.join(ROOT, 'zdroj', meno + '.js'), encoding='utf-8').read())
        open(os.path.join(OUT, 'assets', meno + '.js'), 'w', encoding='utf-8').write(t + '\n')
        von.append(f'assets/{meno}.js {len(t.encode("utf-8"))} B')
    return ', '.join(von)


META_OBLAST = {'kontakt.html', 'akcie/index.html', 'letak.html'}   # stránky, ktorých titulok a popis závisia od dát správy
# Vrch hlavných stránok (malý nápis, nadpis, veta pod ním a veľká fotka hore) je po príprave vlny 5 v data/texty.json
# (stranky[stránka].hlava, oblasť hlava-stranky; mení ho správa: Vrch stránky). Omrvinky ostávajú programátorovi (tie isté
# názvy ako v menu): sú v konštantách vykreslenia (omrvinky) a page() overí, že sedia s omrvinkami stránky.
OMRVINKY_HLAVNE = {'sluzby.html': 'Služby', 'doprava.html': 'Doprava', 'caste-otazky.html': 'Časté otázky', 'o-nas.html': 'O nás', 'kontakt.html': 'Kontakt',
                   'letak.html': 'Akciové letáky', 'galeria/index.html': 'Galéria', 'akcie/index.html': 'Akcie', 'novinky/index.html': 'Novinky',
                   'katalog/index.html': 'Katalóg'}


def page(path, title, body, crumbs=None, extra_head='', head=None, home=False, head_img=None, druh='', cta_obr='', hlava=None, ld=None):
    """Šablóna stránky. H1, titulok a popis pre vyhľadávače sú z texty.STRANKY; kde stránka nie je, H1 ostáva od
    volajúceho a popis zloží generátor texty.popis podľa druhu stránky (kategoria, znacka, akcia, novinka).
    Hlavička stránky (omrvinky, H1, fotka) je prvá časť <main>. cta_obr: obrázok do výzvy pred pätou (len Služby)."""
    pre = prefix(path)
    st = texty.stranka(path)
    if head and st.get('h1'): head = (head[0], st['h1'], head[2])
    def _nav_a(p, t):
        cur = ' aria-current="page"' if (path == p or (p != "index.html" and path.startswith(p.split("/")[0] + "/"))) else ''
        # podčiarknutie aktívnej položky je samostatný prvok: pri prechode medzi stránkami sa presunie k novej položke
        return f'<a href="{rel(path, p)}"{cur}>{t}<span class="nav-ciara" aria-hidden="true"></span></a>' if cur else f'<a href="{rel(path, p)}">{t}</a>'
    nav = ''.join(_nav_a(p, t) for p, t in NAV)
    dnav = ''.join(f'<a href="{rel(path, p)}">{t}</a>' for p, t in NAV)
    crumb = ''
    if crumbs:
        items = ''.join(f'<li><a href="{rel(path, p)}">{t}</a></li>' if p else f'<li aria-current="page">{t}</li>' for p, t in crumbs)
        crumb = f'<nav class="crumbs" aria-label="Navigačná cesta"><ol>{items}</ol></nav>'
    band = ''
    if head:
        kicker, h1, lede = head
        head_img = HLAVICKA_FOTO.get(path, head_img)
        foto = foto_hlavicky(path, head_img) if head_img else ''
        lede_html = lede if lede and lede.startswith('<!--s:') else (f'<p class=lede>{lede}</p>' if lede else '')   # oblasť správy je už hotová
        # H1 v drážke (span.dr, RP2-04): na telefóne po prechode vyjde zdola (site.css, Pohybový systém časť 2), text sa nemení
        band = f'<section class="page-head{" has-img" if foto else ""}"><div class="wrap">{crumb}<div class="ph-in"><div class="head"><div class="eyebrow">{kicker}</div><h1><span class="dr"><span>{h1}</span></span></h1>{lede_html}</div>{foto}</div></div></section>'
    elif crumb:
        band = f'<section class="page-head"><div class="wrap">{crumb}</div></section>'
    akcia = path in SPRAVOVANE   # akcia alebo novinka: hlavička, titulok a omrvinky z dát správy
    if akcia: band = oblast('hlavicka', band)
    if hlava is not None: band = hlava   # stránka katalógu z dát (vlna 6): vrch stránky je hotová oblasť hlava-stranky
    if path in OMRVINKY_HLAVNE and V.hlava(VD, path) is not None:   # vrch hlavnej stránky z dát správy (vlna 5)
        if [tuple(x) for x in crumbs or []] != [('index.html', 'Úvod'), (None, OMRVINKY_HLAVNE[path])]: raise SystemExit(f'build.py: omrvinky {path} sa líšia od OMRVINKY_HLAVNE')
        band = oblast('hlava-stranky', V.vykresli('hlava-stranky', path, VD))
    crumb = band
    titul = html.escape(texty.titulok(path, title))
    # texty pre Google každej stránky sú v data/texty.json (stranky), majiteľ ich mení v správe (Texty pre Google): oblasť meta;
    # stránka bez nich (nová v repozitári) má titulok a popis z texty.py, kým ich nastroje/migracia_repo.php neprenesie do dát
    m0, m1 = (('<!--s:meta-->', '<!--/s:meta-->') if path in META_OBLAST or akcia or V.stranka_google(VD, path) else ('', ''))
    if akcia and path not in AKCIE_VIDITELNE | NOVINKY_VIDITELNE: m0 += '<meta name="robots" content="noindex">\n'
    omrvinky = breadcrumb_ld(path, crumbs)
    if akcia: omrvinky = oblast('ld-omrvinky', omrvinky[:-1]) + '\n'
    if ld is not None: omrvinky = ld + '\n'
    d = html.escape(texty.popis(path, head[1] if head else title, druh, head[2] if head and head[2] else ''))
    return f'''<!doctype html>
<html lang="sk" data-tema="{TEMA}" data-asistent="ukazka">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
{m0}<title>{titul}</title>
<meta name="description" content="{d}">
<meta name="theme-color" content="{FARBA}">
<meta property="og:title" content="{titul}">
<meta property="og:description" content="{d}">{m1}
<link rel="canonical" href="{url_abs(path)}">
<meta property="og:type" content="website">
<meta property="og:locale" content="sk_SK">
<meta property="og:site_name" content="Stavebniny Richtárik">
<meta property="og:url" content="{url_abs(path)}">
<meta property="og:image" content="{DOMENA}{OG_IMG[0]}">
<meta property="og:image:width" content="{OG_IMG[1]}">
<meta property="og:image:height" content="{OG_IMG[2]}">
<meta property="og:image:alt" content="{OG_ALT}">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="{pre}img/favicon-32.png" sizes="32x32" type="image/png">
<link rel="icon" href="{pre}img/ikona-192.png" sizes="192x192" type="image/png">
<link rel="apple-touch-icon" href="{pre}img/apple-touch-icon.png">
<link rel="manifest" href="{pre}manifest.webmanifest">
<link rel="preload" href="{pre}assets/fonts/BarlowCondensed-800-latin-ext.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="{pre}assets/fonts/BarlowCondensed-800-latin.woff2" as="font" type="font/woff2" crossorigin>
{TEMA_HEAD}<link rel="stylesheet" href="{pre}assets/site.css">
{PRECHODY_HEAD}{omrvinky}{extra_head}
</head>
<body{' class="home"' if home else ''}>
<a class="skip" href="#obsah">Preskočiť na obsah</a>
<header class="top">
  <div class="wrap">
    <a class="brand" href="{pre}index.html" aria-label="Stavebniny Richtárik, úvod"><picture><source type="image/webp" srcset="{pre}img/logo-rs-360.webp 360w, {pre}img/logo-rs-720.webp 720w" sizes="99px"><img class="lg-znak" src="{pre}img/logo-rs-360.png" srcset="{pre}img/logo-rs-360.png 360w, {pre}img/logo-rs-720.png 720w" sizes="99px" width="360" height="175" alt=""></picture><span class="lg-nazov"><span>Stavebniny</span><span>Richtárik</span></span></a>
    <nav class="nav" aria-label="Hlavné menu">{nav}</nav>
    <a class="tel" href="tel:{FIRMA['mobil_tel']}">{FIRMA['mobil']}</a>
    <button class="menu-btn" type="button" aria-label="Otvoriť menu" aria-expanded="false" aria-controls="drawer"><span></span></button>
  </div>
</header>
<div class="drawer" id="drawer" role="dialog" aria-modal="true" aria-label="Menu" inert>
  <button class="close" type="button" aria-label="Zavrieť menu">&times;</button>
  <nav aria-label="Menu">{dnav}</nav>
  <div class="dtel"><a href="tel:{FIRMA['mobil_tel']}">{FIRMA['mobil']}</a><a href="tel:{FIRMA['pevna_tel']}">{FIRMA['pevna']}</a></div>
</div>
<main id="obsah">
{crumb}{body}
</main>
<section class="cta-pas{' s-obr' if cta_obr else ''}">
  <div class="wrap">{cta_obr}
    <div><div class="eyebrow light">Cenová ponuka zadarmo</div><h2><span class="dr"><span>Pošlite nám projekt alebo zoznam materiálu</span></span></h2><p>Spočítame spotrebu, pripravíme cenovú ponuku a dohodneme dopravu na stavbu.</p></div>
    <div class="cta"><a class="btn primary" href="mailto:{FIRMA['email']}?subject=Cenov%C3%A1%20ponuka">Poslať dopyt e-mailom</a><a class="btn light" href="tel:{FIRMA['mobil_tel']}">Zavolať {FIRMA['mobil']}</a></div>
  </div>
</section>
<footer>
  <div class="wrap grid">
    <div class="f-firma"><img src="{pre}img/logo-rs-360.png" alt="Stavebniny Richtárik" width="360" height="175" class="flogo" loading="lazy" decoding="async"><p>{FIRMA['majitel']}<br>{FIRMA['ulica']}<br>{FIRMA['mesto']}</p><p>IČO {FIRMA['ico']} · DIČ {FIRMA['dic']}</p></div>
    <details class="f-zb" open><summary>Stránky</summary>{dnav}<a href="{rel(path, 'caste-otazky.html')}">Časté otázky</a></details>
    {pata_katalog(path)}
    <div class="f-kontakt"><h3>Kontakt</h3><a href="tel:{FIRMA['mobil_tel']}">{FIRMA['mobil']}</a><a href="tel:{FIRMA['pevna_tel']}">{FIRMA['pevna']}</a><a class="mail" href="mailto:{FIRMA['email']}">{FIRMA['email']}</a>{oblast('hodiny-pata', V.vykresli('hodiny-pata', path, VD))}</div>
  </div>
  {oblast('pata-grafika', V.vykresli('pata-grafika', path, VD))}
  <div class="wrap bottom"><span>© <span id="rok">2026</span> {FIRMA['majitel']}, Nitra</span><a href="{rel(path, 'letak.html')}">Akciový leták</a><a href="{rel(path, 'asistent/ochrana-udajov.html')}" data-asistent-odkaz>Ochrana údajov</a><a href="{FIZOSK}" target="_blank" rel="noopener">Stavebná firma FIZO SK – www.fizosk.sk</a></div>
</footer>
<div class="mbar" aria-label="Rýchly kontakt"><a class="btn primary" href="tel:{FIRMA['mobil_tel']}">Zavolať</a><a class="btn ghost" href="{rel(path, 'kontakt.html')}">Cenová ponuka</a></div>
<div class="lb" id="lb" role="dialog" aria-modal="true" aria-label="Fotografia" hidden><button class="lb-x" type="button" aria-label="Zavrieť">&times;</button></div>
<script src="{pre}assets/site.js" defer></script>
</body>
</html>
'''


def pata_katalog(path):
    """Stĺpec Katalóg v päte: po príprave vlny 6 oblasť zo stromu katalógu, predtým prvých 8 kategórií zo zdroja."""
    if KATALOG: return oblast('pata-katalog', V.vykresli('pata-katalog', path, VD))
    pol = ''.join('<a href="%s">%s</a>' % (rel(path, 'katalog/' + nice_slug(k[0]) + '.html'), k[1]) for k in KATEGORIE[:8])
    return '<details class="f-zb" open><summary>Katalóg</summary>' + pol + '<a href="%s">Celý katalóg</a></details>' % rel(path, 'katalog/index.html')


def head_block(kicker, h, lede=None, light=False):
    return f'<div class="head"><div class="eyebrow{" light" if light else ""}">{kicker}</div><h1>{h}</h1>{f"<p class=lede>{lede}</p>" if lede else ""}</div>'


CUR = ' aria-current="page"'

def sidebar(path, current_slug):
    """Bočný zoznam kategórií katalógu s podstránkami značiek."""
    stara_cesta_katalogu('bočný zoznam zo zdroja')
    items = ''
    for k in KATEGORIE:
        slug = 'katalog-roduktov__' + k[0]
        p = PAGES.get(slug)
        act = current_slug == slug or current_slug.startswith(slug + '__')
        subs = ''
        if act:
            ch = children(slug)
            if ch:
                def _li(c):
                    vnor = ''
                    if current_slug.startswith(c + '__'):   # stránka 3. úrovne: jej súrodenci pod rodičom, rodič len zvýraznený
                        vnor = '<ul>' + ''.join('<li><a href="%s"%s>%s</a></li>' % (rel(path, PAGES[g]), CUR if g == current_slug else '', nice_title(SRC[g]["title"])) for g in children(c)) + '</ul>'
                    return '<li%s><a href="%s"%s>%s</a>%s</li>' % (' class="act"' if vnor else '', rel(path, PAGES[c]), CUR if c == current_slug else '', nice_title(SRC[c]["title"]), vnor)
                subs = '<ul>' + ''.join(_li(c) for c in ch) + '</ul>'
        items += '<li%s><a href="%s"%s>%s</a>%s</li>' % (' class="act"' if act else '', rel(path, p), CUR if current_slug == slug else '', k[1], subs)
    return f'<aside class="side"><div class="side-in"><h2>Katalóg</h2><ul class="kat">{items}</ul><a class="btn ghost small" href="{rel(path, "katalog/index.html")}">Všetky kategórie</a></div></aside>'


ZAPISANE = set()   # vygenerované stránky HTML (výpis na konci behu)


def mimo_oblasti(t, fn, obsah):
    """fn(t) s výsledkom len mimo oblastí správy: obsah každej oblasti (<!--s:ID-->…<!--/s:ID-->) je potom obsah(ID),
    konečný výstup vykreslenia z dát – ten istý, aký zapíše správa v PHP, ktorá stránku nijako dodatočne neupravuje.
    fn vidí celú stránku (nadpisy počítajú aj h2 v oblastiach), jej zmeny vnútri oblastí sa zahodia. Niektoré oblasti
    skladá page() ako surový text (meta, hlavička, omrvinky), ich konečný tvar je práve vykreslenie z dát."""
    ids = [m.group(1) for m in V.ZNACKA.finditer(t)]
    von = fn(t)
    if [m.group(1) for m in V.ZNACKA.finditer(von)] != ids:
        raise SystemExit('build.py: úprava stránky zmenila značky oblastí správy')
    return V.ZNACKA.sub(lambda m: V.oblast(m.group(1), obsah(m.group(1))), von)


def uprav_vystup(path, content):
    """Úpravy celej stránky pred zápisom (opravy názvov, typografia, nadpisy, drážky, rozmery obrázkov) – len mimo oblastí
    správy (mimo_oblasti): obsah oblasti je to, čo vykreslí aj správa v PHP (napr. blok s nadpisom h3 pred prvým h2
    ostane h3, typografia sa na hotový text novinky nepoužije druhýkrát)."""
    def uprav(t):
        if path.endswith('.html'): t = texty.opravy_stranky(t)
        elif path.endswith('.json'): t = opravy(t)
        if path.endswith('.html'): t = rozmery(drazky(nadpisy(texty.uprav(t))), path)
        return t
    return mimo_oblasti(content, uprav, lambda oid: V.vykresli(oid, path, VD)) if path.endswith('.html') else uprav(content)


def write(path, content):
    if path == 'index.html':  # poistka: úvod sa udržiava ručne (README, časť Úvod), generátor ho nikdy neprepíše
        raise SystemExit('build.py: index.html (úvod) sa negeneruje, upravuje sa ručne')
    content = uprav_vystup(path, content)
    if path.endswith('.html'): ZAPISANE.add(path)
    full = os.path.join(OUT, path)
    os.makedirs(os.path.dirname(full), exist_ok=True)
    open(full, 'w', encoding='utf-8').write(content)


# ---------- jednotlivé typy stránok ----------
# Ilustrácie skupín tovaru od majiteľa (Mário, e-maily zo 16. 11. 2026; img/FOTKY.md): jedna séria (sivá postavička pri práci
# na podstavci s nápisom skupiny). Lajko 16. 11. 2026: ilustrácia skupiny je všade, kde sa skupina ukazuje s obrázkom –
# v dlaždiciach skupín na úvode a v Katalógu (dlazdice) a vo výzve „Potrebujete cenu…“ (.kat-cta) na stránke kategórie
# (nie na podstránkach značiek); po rozkliknutí skupiny ostávajú skutočné fotky (hlavička KAT[..][4] a HLAVICKA_FOTO, fotky
# tovaru). 15. kus Poradenstvo je vo výzve „Nenašli ste…“ v Katalógu. Dlažby a ploty majú zatiaľ Máriov obrázok dlažby
# iného štýlu (súbory dlazby-*), kým nepošle ilustráciu v štýle série – výmena 1 : 1 pod tým istým menom. Súbory
# img/ilu/<názov>-200|400|480.avif|webp vyrobí nastroje/grafika_maria.sh, opis (alt) je v texty.OBR_ALT ('ilu:<názov>').
KAT_ILUSTRACIA = {'sypke-zmesy': 'sypke-zmesi', 'murovaci-material': 'murovaci-material', 'stresne-kritiny': 'stresne-krytiny',
                  'dlazby': 'dlazby', 'izolacny-material': 'izolacny-material', 'kominove-systemy': 'kominovy-system',
                  'stresne-okna': 'stresne-okna', 'hutny-material': 'hutny-material', 'dvere---okna': 'okna-dvere',
                  'stavebne-rezivo': 'rezivo', 'stavebne-naradie-doplnky': 'stavebne-naradie', 'podhlady---pvc': 'podhlady',
                  'sadrokartonovy---zateplovaci-system': 'sadrokarton', 'fasadny-system': 'fasadny-system', 'farby---laky': 'farby-laky'}
# šírka obrázka dlaždice (site.css .cats): 2 stĺpce do 720 px, 3 do 1000 px, potom 5 stĺpcov (najviac 228 px)
DLAZDICA_SIZES = '(max-width:720px) calc(50vw - 20px), (max-width:1000px) 31vw, 228px'


def dlazdice(path, cisla=False):
    """Dlaždice skupín tovaru (úvod ručne aj Katalóg): jednotná mriežka, hore celá štvorcová ilustrácia skupiny (nič sa
    neorezáva), pod ňou názov a značky. Prvá dlaždica (.big) je na telefóne naležato cez oba stĺpce, aby 15 dlaždíc vyšlo
    bez osamotenej poslednej. Obrázky AVIF + WebP 200/400/480 px (viac detailu snímky nenesú), lenivo, alt prázdny
    (názov skupiny je v nadpise dlaždice)."""
    stara_cesta_katalogu('dlaždice kategórií zo zdroja')
    pre = prefix(path); out = ''
    for n, k in enumerate(KATEGORIE):
        m = KAT_ILUSTRACIA[k[0]]
        sady = {x: ', '.join(f'{pre}img/ilu/{m}-{w}.{x} {w}w' for w in (200, 400, 480)) for x in ('avif', 'webp')}
        img = (f'<picture><source type="image/avif" srcset="{sady["avif"]}" sizes="{DLAZDICA_SIZES}">'
               f'<img src="{pre}img/ilu/{m}-400.webp" srcset="{sady["webp"]}" sizes="{DLAZDICA_SIZES}" width="480" height="480" '
               f'alt="" loading="lazy" decoding="async"></picture>')
        num = f'<span class="n">{n + 1:02d}</span>' if cisla else ''
        out += f'<a class="cat{" big" if n == 0 else ""}" href="{rel(path, "katalog/" + nice_slug(k[0]) + ".html")}"><div class="ph">{img}</div>{num}<div class="tx"><h3>{k[1]}</h3><p>{k[2]}</p><span class="brands">{k[3]}</span></div></a>'
    return out


def ilustracia(path, meno):
    """<picture> ilustrácie z img/ilu (AVIF prvý, WebP záloha) pre výzvu s obrázkom (.ilu): 200 CSS px na počítači,
    112 px na telefóne, 88 px pod 360 px; lenivo, nikdy nie LCP."""
    pre = prefix(path); s = '(max-width:359px) 88px, (max-width:700px) 112px, 200px'
    sady = {x: ', '.join(f'{pre}img/ilu/{meno}-{w}.{x} {w}w' for w in (200, 400)) for x in ('avif', 'webp')}
    return (f'<picture><source type="image/avif" srcset="{sady["avif"]}" sizes="{s}">'
            f'<img src="{pre}img/ilu/{meno}-400.webp" srcset="{sady["webp"]}" sizes="{s}" width="400" height="400" '
            f'alt="{html.escape(texty.OBR_ALT["ilu:" + meno])}" loading="lazy" decoding="async"></picture>')


def build_katalog_index():
    path = 'katalog/index.html'
    if KATALOG:   # po príprave vlny 6: dlaždice a text o sortimente z data/katalog.json
        cards = oblast('kat-dlazdice', V.vykresli('kat-dlazdice', path, VD))
        sortiment = oblast('kat-sortiment', V.vykresli('kat-sortiment', path, VD))
    else:
        cards = dlazdice(path)
        sortiment = f'<div class="txt rv" style="margin-top:32px"><p>{SORTIMENT_UVOD}</p></div>'
    body = f'''<section class="sec"><div class="wrap">
<div class="search"><label for="q" class="vh">Hľadať v katalógu</label><input id="q" type="search" placeholder="Hľadajte: cement, Ytong, škridla…" autocomplete="off" aria-controls="res" aria-expanded="false" aria-describedby="res-stav"><div class="res" id="res" role="region" aria-label="Výsledky hľadania" hidden></div><p class="vh" id="res-stav" role="status" aria-live="polite"></p></div>
<div class="cats">{cards}</div>
{sortiment}
<div class="sort-note ilu">{ilustracia(path, 'poradenstvo')}<div class="ilu-tx"><p>Nenašli ste, čo hľadáte? Zavolajte, poradíme vám.</p><a class="btn primary" href="tel:{FIRMA['mobil_tel']}">Zavolať {FIRMA['mobil']}</a></div></div>
</div></section>'''
    write(path, page(path, 'Katalóg stavebného materiálu', body, [('index.html', 'Úvod'), (None, 'Katalóg')], head=('Katalóg', 'Katalóg stavebného materiálu', '15 kategórií a viac ako 40 značiek popredných slovenských aj svetových výrobcov. Vyberte kategóriu alebo hľadajte podľa výrobku alebo značky.'), head_img='uvod:pas-dvor'))


def build_katalog_z_dat(s):
    """Stránka katalógu z data/katalog.json (po príprave vlny 6): všetko, čo závisí od katalógu, sú oblasti vykreslené
    z údajov – omrvinky pre Google, vrch stránky, bočný zoznam, obsah, karty Podrobnejšie, výzva Cenová ponuka a päta."""
    path = s['cesta']
    o = lambda oid: oblast(oid, V.vykresli(oid, path, VD))
    crumbs = [('index.html', 'Úvod'), ('katalog/index.html', 'Katalóg')] + [(x['cesta'], x['menu']) for x in V.kat_rad(VD, s)[:-1]] + [(None, s['menu'])]
    body = f'''<section class="sec kat-page"><div class="wrap two">
{o('kat-bocny')}
<div class="main">
{o('kat-obsah')}
{o('kat-podstranky')}{o('v-akcii')}{o('novinky-kat')}
{o('kat-cta')}
</div></div></section>'''
    # titulok pre page(): je v oblasti meta (z texty.stranky v údajoch); stránka pridaná v správe (etapa 4b) nemá záznam
    # v texty.STRANKY a jej nadpis môže byť dlhší ako titulok, preto sa berie titulok z údajov
    titulok = (V.stranka_google(VD, path) or {}).get('titulok') or s.get('nadpis') or s['menu']
    write(path, page(path, titulok, body, crumbs, hlava=o('hlava-stranky'), ld=o('ld-omrvinky'), druh='znacka' if s.get('rodic') else 'kategoria'))


def karta_podstranky(c):
    """Karta „Podrobnejšie“: názov = H1 cieľovej stránky (text odkazu hovorí, kam vedie), text = prvá veta jej popisu
    z texty.STRANKY (overené fakty, bez reklamných viet výrobcu zo zdroja). Úvod vety pred dvojbodkou, ktorý len
    opakuje názov („Baumit: …“), sa vynechá. Stránka bez ručného popisu: začiatok textu zo zdroja (snippet)."""
    st = texty.stranka(PAGES[c])
    nazov = st.get('h1') or nice_title(SRC[c]['title'])
    if not st.get('d'): return nazov, snippet(c)
    veta = re.split(r'(?<=[.])\s+(?=[A-ZÁÄČĎÉÍĽĹŇÓÔŔŠŤÚÝŽ])', st['d'])[0]
    m = re.match(r'([^:]{2,60}):\s+(.+)$', veta)
    if m and all(w.lower() in nazov.lower() for w in re.findall(r'[^\W\d_]+', m.group(1))):
        veta = m.group(2)[:1].upper() + m.group(2)[1:]
    return nazov, veta


def build_katalog_page(slug):
    stara_cesta_katalogu(f'stránka {slug} zo zdroja')
    path = PAGES[slug]
    parts = slug.split('__')[1:]
    cat = KAT[parts[0]]
    title = cat[1] if len(parts) == 1 else nice_title(SRC[slug]['title'])
    crumbs = [('index.html', 'Úvod'), ('katalog/index.html', 'Katalóg')]
    acc = 'katalog-roduktov'
    for i, p in enumerate(parts):
        acc += '__' + p
        crumbs.append((PAGES[acc], nice_title(SRC[acc]['title']) if i else KAT[p][1]) if acc != slug else (None, title))
    cont = obr_v_katalogu(path, content(slug, path))
    ch = children(slug)
    subs = ''
    if ch:
        subs = '<div class="subs"><h2>Podrobnejšie</h2><div class="sub-grid">' + ''.join(f'<a class="sub rv" href="{rel(path, PAGES[c])}"><b>{html.escape(n)}</b> <span>{html.escape(t)}</span></a>' for c in ch for n, t in [karta_podstranky(c)]) + '</div></div>'
    lede = HOOKY.get(parts[0], cat[2]) if len(parts) == 1 else None
    # úvodnú vetu kategórie mení majiteľ v správe (Texty stránok → Katalóg; data/texty.json katalog_lede, oblasť kat-lede)
    if len(parts) == 1 and path in (VD['texty'].get('katalog_lede') or {}): lede = oblast('kat-lede', V.vykresli('kat-lede', path, VD))
    if len(parts) == 1 and cont.strip():
        cont = '<h2 class="sh rv"><span>Značky, ktoré máme v ponuke</span></h2>' + cont
    if len(parts) == 1 and parts[0] in PONUKA_UVOD:
        cont += f'<h2 class="sh rv"><span>{PONUKA_NADPIS}</span></h2><div class="txt rv"><p>{html.escape(PONUKA_UVOD[parts[0]])}</p></div>'
    ilu = ilustracia(path, KAT_ILUSTRACIA[parts[0]]) if len(parts) == 1 and parts[0] in KAT_ILUSTRACIA else ''
    cta_tx = f'''<p>Potrebujete cenu na konkrétne množstvo? Zavolajte alebo napíšte, cenovú ponuku pripravíme zadarmo.</p><div class="cta"><a class="btn primary" href="tel:{FIRMA['mobil_tel']}">Zavolať {FIRMA['mobil']}</a><a class="btn ghost" href="mailto:{FIRMA['email']}?subject={quote(title)}">Napísať e-mail</a></div>'''
    kat_cta = f'<div class="kat-cta ilu">{ilu}<div class="ilu-tx">{cta_tx}</div></div>' if ilu else f'<div class="kat-cta">{cta_tx}</div>'
    body = f'''<section class="sec kat-page"><div class="wrap two">
{sidebar(path, slug)}
<div class="main">
<div class="content">{cont}</div>
{subs}{oblast('v-akcii', V.vykresli('v-akcii', path, VD))}{oblast('novinky-kat', V.vykresli('novinky-kat', path, VD)) if len(parts) == 1 else ''}
{kat_cta}
</div></div></section>'''
    write(path, page(path, title, body, crumbs, head=('Katalóg' if len(parts) == 1 else cat[1], title, lede), head_img=cat[4], druh='kategoria' if len(parts) == 1 else 'znacka'))


def build_akcie():
    """Akcie z data/akcie.json: prehľad akcie/index.html a stránka každej akcie (aj nových zo správy a skrytých so správou
    „akcia sa skončila“). Obsah, ktorý mení správa, je v oblastiach zo spoločných šablón sprava/sablony (rovnaký výstup
    vyrába správa v PHP); stránka akcie je kostra z page() + oblasti, kostru zapíše zapis_kostry()."""
    path = 'akcie/index.html'
    body = oblast('akcie-index', V.vykresli('akcie-index', path, VD))
    write(path, page(path, 'Akcie', body, [('index.html', 'Úvod'), (None, 'Akcie')], head=('Akcie', 'Aktuálne akcie na vybrané druhy výrobkov', oblast('zlava-lede', V.vykresli('zlava-lede', path, VD))), head_img='uvod:pas-dvor'))
    for a in AKCIE:
        if a['stranka']: write(a['stranka'], stranka_akcie(a['stranka'], a))


def stranka_akcie(p, a):
    """HTML stránky akcie p = akcie/<id>.html: page() + oblasti. Kostra pre správu (sprava/kostry/akcia.html) je táto
    stránka s prázdnymi oblasťami a adresou @@ADRESA@@; zapis_kostry() overí, že je rovnaká pre všetky akcie."""
    O = lambda oid: oblast(oid, V.vykresli(oid, p, VD))
    body = f'''<section class="sec akcia"><div class="wrap two">
<div class="main">
{O('akcia-telo')}
</div>
<aside class="side"><div class="side-in"><h2>Ďalšie akcie</h2><div class="others">{O('akcie-bocny')}</div><a class="btn ghost small" href="{rel(p, 'akcie/index.html')}">Všetky akcie</a></div></aside>
</div></section>'''
    h = a['nazov']
    lede = a['karta'] if a['viditelna'] else 'Táto akcia sa už skončila. Aktuálne akcie nájdete na stránke Akcie.'
    return page(p, h + ' v akcii', body, [('index.html', 'Úvod'), ('akcie/index.html', 'Akcie'), (None, h)], head=('Akcia', h, lede), head_img=None, druh='akcia')


def obr_v_katalogu(path, cont):
    """Leták Schiedel (img/p/571.webp, jarná akcia) na karte značky v Komínových systémoch a vedľa loga na stránke Schiedel je
    oblasť správy kat-obr-571 z data/stranky.json (blok fotiek): majiteľ ho v Ďalšie časti stránok odstráni alebo nahradí."""
    if not V.cast(VD, path, 'kat-obr-571'): return cont
    rx = (r'<div class="zm [a-z]+"><img src="(?:\.\./)*img/p/571\.webp"[^<>]*><div class="badge"><img class="lg" [^<>]*></div></div>'
          if V.cast(VD, path, 'kat-obr-571').get('tvar') == 'znacka' else r'<span class=""><img src="(?:\.\./)*img/p/571\.webp"[^<>]*></span>')
    n = len(re.findall(rx, cont))
    if n != 1: raise SystemExit(f'build.py: {path}: leták Schiedel (oblasť kat-obr-571) je na stránke {n}×')
    return re.sub(rx, lambda m: oblast('kat-obr-571', m.group(0)), cont)


def build_novinky():
    """Novinky z data/novinky.json: prehľad (oblasť novinky-index) a stránka každej novinky (aj skrytej s vetou, že už nie je
    v ponuke, a novej zo správy). Obsah stránky novinky je oblasť novinka-obsah z blokov v údajoch (aj pôvodný obsah
    starého webu; do blokov ho previedol nastroje/migracia_repo.php, na živom webe sprava/jadro/Migracia.php), doplnky
    zo správy sú v oblasti novinka-doplnok."""
    path = 'novinky/index.html'
    body = f'''<section class="sec"><div class="wrap">
{oblast('novinky-index', V.vykresli('novinky-index', path, VD))}
</div></section>'''
    lede = 'Dekoračné kamene, ohybný kamenný obklad Delap, plnivo Ekostyrén, montované garáže, vinylové podlahy a výrobky z recyklovaného plastu.'
    if 'novinky_lede' in VD['texty']: lede = oblast('novinky-lede', V.vykresli('novinky-lede', path, VD))   # veta z data/texty.json (správa)
    write(path, page(path, 'Novinky', body, [('index.html', 'Úvod'), (None, 'Novinky')], head=('Novinky', 'Novinky v sortimente', lede), head_img=None))
    for n in NOVINKY:
        # pôvodná novinka bez blokov by stratila celý obsah: najprv php nastroje/migracia_repo.php . (README, Správa webu)
        if n['zdroj'] != 'sprava' and 'bloky' not in n:
            raise SystemExit(f'build.py: novinka {n["id"]} nemá bloky obsahu – spustite php nastroje/migracia_repo.php .')
        write(n['stranka'], stranka_novinky(n['stranka'], n))


def stranka_novinky(p, n):
    """HTML stránky novinky: page() + oblasti; obsah stránky je oblasť novinka-obsah (bloky), doplnky novinka-doplnok.
    Kostra sprava/kostry/novinka.html je táto stránka s prázdnymi oblasťami; zapis_kostry() overí, že je rovnaká pre
    všetky novinky (aj pôvodné)."""
    O = lambda oid: oblast(oid, V.vykresli(oid, p, VD))
    body = f'''<section class="sec novinka-page"><div class="wrap">
{O('novinka-obsah')}{O('novinka-doplnok')}
<p class="back"><a href="{rel(p, 'novinky/index.html')}">Všetky novinky</a></p>
</div></section>'''
    lede = n['popis'] if n['viditelna'] else V.NOVINKA_SKONCILA
    return page(p, n['nazov'], body, [('index.html', 'Úvod'), ('novinky/index.html', 'Novinky'), (None, n['nazov'])], head=('Novinka', n['nazov'], lede), head_img=None, druh='novinka')


GALERIA_ALBUMY = [  # (slug zdroja, názov albumu v nadpise a v popisku fotky)
    ('fotogaleria', 'Predajňa a sklad'),
    ('fotogaleria__fotky---vystava-domexpo-nitra-2010', 'Výstava Domexpo Nitra 2010'),
    ('fotogaleria__vystava-agrokomplex-2011', 'Výstava Agrokomplex 2011'),
    ('fotogaleria__vystava-agrokomplex-2012', 'Výstava Agrokomplex 2012'),
    ('fotogaleria__vystava-gardenia-2012', 'Výstava Gardenia 2012'),
]


# Prvá sekcia galérie (fotky od majiteľa z img/predajna) je v data/galeria.json: správa webu v nej fotky pridáva, nahrádza
# a skrýva (oblasť galeria-predajna). Prenesené nástrojom export_obsah.py. Album „Materiál v areáli predajne“ (fotky z img/uvod)
# je preč podľa majiteľa (e-mail 17. 11. 2026: „galéria – materiál v areáli predajne, fotky vymazať“); fotky ostávajú na úvode.
# Posledný album Galérie „Logo a firemná grafika“ (oblasť galeria-grafika, za fotkami predajne a výstav) a album „Letáky a bannery“ na stránke Leták (oblasť
# galeria-letaky) sú Máriove grafiky zo 16. 11. 2026 (img/grafika, nastroje/export_grafika.py): náhľady v rámikoch, po kliknutí
# veľký obrázok; položky s údajom v obrázku majú plati_pri (GRAFIKA_UDAJE) a správa ich vie skryť, nahradiť a popísať.


def build_galeria():
    """Galéria: najprv predajňa a sklad (hlavná fotogaléria pôvodného webu, 28 fotiek), potom výstavy. Popisok fotky
    je názov albumu (pôvodné popisky sú názvy súborov z fotoaparátu, napr. P4250213, DSCN0436)."""
    path = 'galeria/index.html'
    secs = ''
    for s, t in GALERIA_ALBUMY:
        ids = list(dict.fromkeys(re.findall(r'<a [^>]*href="[^"]*images/gallery/(\d+)\.jpg"', SRC[s]['html'])))
        ids = [i for i in ids if os.path.exists(os.path.join(ROOT, 'img/g', i + '.webp')) and os.path.exists(os.path.join(ROOT, 'img/gt', i + '.webp'))]
        g = ''
        for n, i in enumerate(ids, 1):
            w, h = webp_rozmer(os.path.join(ROOT, 'img/gt', i + '.webp'))
            g += (f'<a href="{rel(path, "img/g/" + i + ".webp")}" data-lb="1" data-cap="{html.escape(t)}">'
                  f'<img src="{rel(path, "img/gt/" + i + ".webp")}" alt="{html.escape(texty.GALERIA_ALT.get(i, t))}" loading="lazy" width="{w}" height="{h}"></a>')
        g = f'<div class="galeria rv">{g}</div>'
        n = g.count("data-lb")   # riadky mriežky pri 4 a 2 stĺpcoch: odhad výšky albumu pod prvým (content-visibility, RP2-09)
        secs += f'<div class="album" style="--r:{-(-n // 4)};--rt:{-(-n // 2)}"><h2 class="sh rv"><span>{t}</span><small>{n} fotografií</small></h2>{g}</div>'
    # po príprave vlny 5 sú staré albumy výstav v data/galeria.json (majiteľ ich premenuje, dopĺňa, pridáva nové albumy)
    if VD['galeria'].get('dalsie_albumy'): secs = oblast('galeria-albumy', V.vykresli('galeria-albumy', path, VD))
    body = f'''<section class="sec"><div class="wrap">
{oblast('galeria-predajna', V.vykresli('galeria-predajna', path, VD))}
{secs}
{oblast('galeria-grafika', V.vykresli('galeria-grafika', path, VD))}
</div></section>'''
    write(path, page(path, 'Galéria', body, [('index.html', 'Úvod'), (None, 'Galéria')], head=('Galéria', 'Z predajne, skladu a výstav', 'Naša predajňa a sklad v Horných Krškanoch a naše stánky na výstavách Domexpo, Agrokomplex a Gardenia v Nitre.'), head_img='predajna:02-tvarnice-obloha'))


def build_simple(slug, kicker, h1, lede=None, extra='', head_img=None):
    p = PAGES[slug]; t = nice_title(SRC[slug]['title'])
    body = f'''<section class="sec {slug}-page"><div class="wrap{" narrow" if slug not in ("sluzby", "o-nas") else ""}">
<div class="content">{content(slug, p)}</div>
{extra}
</div></section>'''
    write(p, page(p, t.capitalize() if t.isupper() else t, body, None, [('index.html', 'Úvod'), (None, h1)], head=(kicker, h1, lede), head_img=head_img))


# Služby: celý text zdroja „sluzby“ (úvodná veta, zoznam služieb ako číslované položky, odsek o doprave), popisy položiek
# len z textov, ktoré na webe sú (Katalóg, výzva pred pätou, O nás a úvod pôvodného webu – zdroj „uvod“, úvod nového webu);
# všetky vykajú alebo sú neutrálne ako zdroj. Texty Služieb (úvodná veta a sedem služieb) sú v data/texty.json (sluzby_uvod,
# sluzby), mení ich správa webu; prenesené nástrojom export_obsah.py doslova z pôvodných konštánt.
# Pokyny majiteľa zo 17. 11. 2026 (e-mail, IMG_0347–0348): „služby – použiť všetky piktogramy 3D“ a „vlastná doprava:
# vymazať fotky áut, staré fotky“. Staré fotky áut z pôvodnej stránky (img/p/883–885, modrý LIAZ) sú preč, v časti Vlastná
# doprava je auto z Máriovej grafiky Rozvoz (to isté ako na Doprave, bez nápisu s „AVIA 3t“). Piktogramy: pri službách
# (SLUZBY_OBR, oblasť sluzby-polozky), 3D zákaznícka karta v karte zliav (oblasť sluzby-zlavy) a Zavolajte nám / Napíšte
# nám vo výzve pred pätou (oblasť sluzby-kontakt; výzva má tlačidlá Poslať dopyt e-mailom a Zavolať). Každý obrázok je na
# stránke raz: auto je v časti Vlastná doprava (nie aj pri službe Doprava na stavbu hneď nad ňou), „Zdarma výpočet“ pri
# službe Výpočet spotreby (výzva pred pätou ho už nemá). Otváracie hodiny na Službách nie sú, ich piktogram ostáva na Kontakte.
def rozvoz_figura(p):
    """Máriova grafika „Rozvoz stavebného materiálu“ (IMG_0312): len auto, výrez bez nápisu – jeho druhý riadok má nosnosť
    „AVIA 3t“, majiteľ a web hovoria 3,5 t (Lajko 16. 11. 2026); výrez robí nastroje/grafika_maria.sh (img/ilu/rozvoz-*).
    Doprava (vedľa štyroch bodov) a Služby (časť Vlastná doprava); lenivo, nikdy nie LCP."""
    sady = {x: ', '.join(f'{rel(p, "img/ilu/rozvoz-")}{w}.{x} {w}w' for w in (452, 905)) for x in ('avif', 'webp')}
    s = '(max-width:488px) calc(100vw - 36px), 452px'
    return (f'<figure class="rozvoz rv"><picture><source type="image/avif" srcset="{sady["avif"]}" sizes="{s}"><img src="{rel(p, "img/ilu/rozvoz-905.webp")}" '
            f'srcset="{sady["webp"]}" sizes="{s}" width="905" height="598" alt="{html.escape(texty.OBR_ALT["ilu:rozvoz"])}" '
            f'loading="lazy" decoding="async"></picture></figure>')


def build_sluzby():
    p = PAGES['sluzby']
    # 8 t auto je Iveco: Máriove grafiky z 16. 11. 2026 (IMG_0312 rozvoz, IMG_0310 leták „Prečo nakupovať u nás“), README.
    # Dnešné biele Iveco je na Máriovej fotke predajna:10-auta-firmy (hlavička Služieb a Dopravy, HLAVICKA_FOTO).
    veta = 'Na rozvoz tovaru máme auto Avia 3,5 t a nákladné auto Iveco 8 t s mechanickou rukou'
    doprava = f'''<h2 class="sh rv"><span>Vlastná doprava</span><small><a href="{rel(p, 'doprava.html')}">Doprava a podmienky</a></small></h2>
<div class="sl-doprava"><div class="txt rv"><p>{veta}. Podmienky dopravy pri jednotlivých akciách nájdete na stránke <a href="{rel(p, 'doprava.html')}">Doprava</a>, ďalšie odpovede na stránke <a href="{rel(p, 'caste-otazky.html')}">Časté otázky</a>.</p></div>
{rozvoz_figura(p)}</div>'''
    # po príprave vlny 5 je Vlastná doprava v data/texty.json (sluzby_doprava, oblasť sluzby-doprava)
    if 'sluzby_doprava' in VD['texty']: doprava = oblast('sluzby-doprava', V.vykresli('sluzby-doprava', p, VD))
    body = f'''<section class="sec sluzby-page"><div class="wrap">
<div class="srv-grid"><div class="srvs">{oblast('sluzby-polozky', V.vykresli('sluzby-polozky', p, VD))}</div></div>
{oblast('sluzby-zlavy', V.vykresli('sluzby-zlavy', p, VD))}
{doprava}
</div></section>'''
    # výzva pred pätou: piktogramy Zavolajte nám a Napíšte nám (oblasť správy sluzby-kontakt; číslo a e-mail sú v obrázku,
    # preto len pri zhode s data/firma.json – ako karty Kontaktu; bez nich je výzva bez obrázka ako na ostatných stránkach)
    write(p, page(p, 'Služby', body, [('index.html', 'Úvod'), (None, 'Služby')], head=('Služby', 'Výpočet materiálu, poradenstvo a doprava', oblast('sluzby-lede', V.vykresli('sluzby-lede', p, VD))), head_img='predajna:10-auta-firmy', cta_obr=oblast('sluzby-kontakt', V.vykresli('sluzby-kontakt', p, VD))))


# O nás: pás faktov z úvodu (index.html, pás „V skratke“; texty doslova)
# (Lajko 13. 11. 2026: zľava so zákazníckou kartou je jeden prvok, nie dva rovnaké riadky; site.css .facts.fk)
# Znenie karty podľa majiteľa (e-mail 17. 11. 2026): zľava z cien 5 % v hotovosti, 3,3 % platobnou kartou, stavebné firmy
# a živnostníci špeciálne zľavy (tretí riadok .f-firmy). Ten istý blok je ručne v index.html. Zoznam zliav je oblasť správy
# karta-zlavy z data/cennik.json (zlavy): percentá a text pre firmy mení majiteľ v Cenník a letáky (fáza 2).
def fakty_onas(p):
    return ('<div class="facts n3 fk rv" aria-label="V skratke"><div><b>1997</b><span>rodinná firma v Nitre</span></div>'
            '<div class="f-karta"><span class="f-nad">Zákaznícka karta</span><span class="f-co">Zľava z cien</span>'
            + oblast('karta-zlavy', V.vykresli('karta-zlavy', p, VD)) + '</div>'
            '<div><b><i>40</i>+</b><span>značiek v 15 kategóriách</span></div></div>')
# Text O nás (pôvodný web PW:2720–2722, STYL P8) je v data/texty.json (onas), mení ho správa webu.
# Majiteľ 17. 11. 2026 („do stránky dať … naše tabule 3D“): široká tabuľa RICHTÁRIK Stavebniny (výrez tabula-siroka z IMG_0311,
# bez údajov – preto bez podmienky) pod fotkou predajne vedľa textu o firme; po kliknutí veľký obrázok. Ostáva aj v Galérii.
TABULA_ONAS = ('<figure class="fig ftab"><a href="img/grafika/tabula-siroka-v.webp" data-lb="1" data-cap="Firemná tabuľa Richtárik Stavebniny">'
               '<picture><source type="image/avif" srcset="img/ilu/tabula-siroka-o-480.avif 480w, img/ilu/tabula-siroka-o-820.avif 820w" sizes="(max-width:760px) calc(100vw - 36px), 380px">'
               '<img src="img/ilu/tabula-siroka-o-480.webp" srcset="img/ilu/tabula-siroka-o-480.webp 480w, img/ilu/tabula-siroka-o-820.webp 820w" sizes="(max-width:760px) calc(100vw - 36px), 380px" '
               'alt="Firemná tabuľa s logom RS a nápisom Richtárik Stavebniny" loading="lazy" decoding="async" width="820" height="421"></picture></a></figure>')


def foto_stranky(p, miesto, html_dnes):
    """Fotka na pevnom mieste stránky: po príprave vlny 5 z data/texty.json (foto_stranok, oblasť miesta; majiteľ ju vymení
    z telefónu alebo počítača), inak dnešné HTML."""
    return oblast(miesto, V.vykresli(miesto, p, VD)) if V.foto_stranky(VD, miesto) is not None else html_dnes


def build_o_nas():
    p = PAGES['o-nas']
    foto = foto_stranky(p, 'onas-foto', '<a href="img/p/110.webp" data-lb="1" data-cap="Predajňa Stavebniny Richtárik, Novozámocká 62/68"><img src="img/p/110.webp" alt="Predajňa Stavebniny Richtárik v Nitre" loading="lazy" width="533" height="400"></a>')
    a, b = TABULA_ONAS.index('<a '), TABULA_ONAS.rindex('</a>') + 4
    tabula = TABULA_ONAS[:a] + foto_stranky(p, 'onas-tabula', TABULA_ONAS[a:b]) + TABULA_ONAS[b:]
    body = f'''<section class="sec o-nas-page"><div class="wrap">
<div class="content"><div class="figs rv n1"><figure class="fig">{foto}</figure>{tabula}</div>
<div class="txt rv">{oblast('onas-text', V.vykresli('onas-text', p, VD))}</div></div>
{fakty_onas(p)}
</div></section>'''
    write(p, page(p, 'O nás', body, [('index.html', 'Úvod'), (None, 'O nás')], head=('O nás', 'Rodinná firma od roku 1997', None), head_img='uvod:dvor-predajna'))


def build_letak():
    """Akciový leták: aktuálny cenník akcií (662) a staršie letáky z pôvodnej stránky Akciový leták (386, 385, 197)
    s náhľadmi 886 a 887 (každý raz), reklama v Spravodaji a reklamná tabuľa."""
    p = PAGES['akciovy-letak']
    def fig(i, cap, href=None):
        w, h = IMG_SIZES[i]
        return f'<figure class="fig"><a href="{href or rel(p, f"img/p/{i}.webp")}" data-lb="1" data-cap="{html.escape(cap)}"><img src="{rel(p, f"img/p/{i}.webp")}" alt="{html.escape(cap)}" loading="lazy" width="{w}" height="{h}"></a><figcaption>{html.escape(cap)}</figcaption></figure>'
    def pdf(f, t):
        return f'<a class="pdf" href="{rel(p, f)}" target="_blank" rel="noopener"><span>{html.escape(t)}</span></a>'
    stare = f'''<h2 class="sh rv"><span>Staršie letáky</span></h2>
<div class="pdfs rv">{pdf('pdf/386.pdf', 'Akciový leták 1 (PDF, 27. 4. 2012)')}{pdf('pdf/385.pdf', 'Akciový leták 2 (PDF, 10. 4. 2012)')}{pdf('pdf/197.pdf', 'Leták Stavebniny Richtárik (PDF, 30. 11. 2009)')}</div>
<div class="figs rv n2">{fig('886', 'Akciový leták 1')}{fig('887', 'Akciový leták 2')}</div>'''
    reklama = f'''<h2 class="sh rv"><span>Reklama</span></h2>
<div class="figs rv n2">{fig('360', 'Reklama Spravodaj Nitra 2010')}{fig('361', 'Reklamná tabuľa na plote')}</div>'''
    # staršie letáky (aj tie zo stránky Akcie, cennik.stare_letaky) a reklama sú bloky v data/stranky.json (správa: Ďalšie časti stránok)
    if V.cast(VD, p, 'letak-stare'): stare = oblast('letak-stare', V.vykresli('letak-stare', p, VD))
    if V.cast(VD, p, 'letak-reklama'): reklama = oblast('letak-reklama', V.vykresli('letak-reklama', p, VD))
    body = f'''<section class="sec"><div class="wrap narrow">
<div class="content">
{oblast('letak-cennik', V.vykresli('letak-cennik', p, VD))}
{stare}
{oblast('galeria-letaky', V.vykresli('galeria-letaky', p, VD))}
{reklama}
</div>
</div></section>'''
    write(p, page(p, 'Akciový leták', body, [('index.html', 'Úvod'), (None, 'Akciové letáky')],
                  head=('Akciový leták', 'Akciové letáky na stiahnutie', oblast('letak-lede', V.vykresli('letak-lede', p, VD))), head_img=None))


def build_404():
    """Stránka 404 pre hosting v koreni domény: odkazy a zdroje od koreňa (/…), aby fungovala na každej neexistujúcej
    adrese (aj /a/b/c.html). Bez canonical, s noindex; nastavenie servera je v nasadenie/ (ErrorDocument, httpErrors)."""
    p = '404.html'
    body = f'''<section class="sec"><div class="wrap narrow">
<div class="head" style="margin-bottom:28px"><div class="eyebrow">Chyba 404</div><h1>Stránka sa nenašla</h1><p class="lede">Stránka na tejto adrese neexistuje. Hľadajte v katalógu, pokračujte na akcie alebo nám zavolajte.</p></div>
<div class="search"><label for="q" class="vh">Hľadať v katalógu</label><input id="q" type="search" placeholder="Hľadajte: cement, Ytong, škridla…" autocomplete="off" aria-controls="res" aria-expanded="false" aria-describedby="res-stav"><div class="res" id="res" role="region" aria-label="Výsledky hľadania" hidden></div><p class="vh" id="res-stav" role="status" aria-live="polite"></p></div>
<div class="cta" style="margin-top:28px"><a class="btn primary" href="index.html">Úvod</a><a class="btn ghost" href="katalog/index.html">Katalóg</a><a class="btn ghost" href="akcie/index.html">Akcie</a><a class="btn ghost" href="kontakt.html">Kontakt</a></div>
<p style="margin-top:28px">Poradíme vám aj po telefóne <a href="tel:{FIRMA['mobil_tel']}">{FIRMA['mobil']}</a>.</p>
</div></section>'''
    t = page(p, 'Stránka sa nenašla', body)   # svetlá stránka bez tmavej hlavičky
    t = re.sub(r'<link rel="canonical"[^>]*>\n|<meta property="og:url"[^>]*>\n', '', t)
    t = t.replace('<meta name="description"', '<meta name="robots" content="noindex">\n<meta name="description"', 1)   # v oblasti meta ho vykreslí šablóna (noindex_po)
    # relatívne adresy na adresy od koreňa domény – aj každá adresa v srcset (logo v lište: na vnorenej adrese, napr.
    # /katalog/nic/zle.html, by relatívny srcset načítal /katalog/nic/img/… a logo by bolo rozbité; skeptik M5 D1)
    t = re.sub(r'(\s(?:href|src)=")(?!https?:|/|#|mailto:|tel:|data:)([^"]+)"', r'\1/\2"', t)
    t = re.sub(r'(\ssrcset=")([^"]+)"', lambda m: m.group(1) + ', '.join(
        c if re.match(r'(https?:|/|data:)', c) else '/' + c for c in (x.strip() for x in m.group(2).split(','))) + '"', t)
    write(p, t)


def adresy_404_relativne(t):
    """Adresy na stránke 404, ktoré nie sú od koreňa domény (href, src, action, poster a každá adresa v srcset); 404 sa
    servíruje na ľubovoľnej hĺbke, relatívna adresa by sa tam rozbila. Prázdny zoznam = v poriadku."""
    zle = []
    for a, v in re.findall(r'\s(href|src|srcset|action|poster)="([^"]*)"', t):
        for u in ([c.strip().split()[0] for c in v.split(',') if c.strip()] if a == 'srcset' else [v]):
            if not re.match(r'(https?:|/|#|mailto:|tel:|data:|$)', u): zle.append(f'{a}={u}')
    return zle


# Kontakt: karty Zavolajte nám a Napíšte nám s Máriovými grafikami (e-mail 16. 11. 2026, IMG_0313 a IMG_0309; img/ilu/kontakt-*,
# nastroje/grafika_maria.sh) v oblasti správy kontakt-karty (šablóna sprava/sablony/kontakt-karty.html, Python aj PHP).
# Údaje, ktoré grafiky ukazujú (mobil a pevná linka ako číslice bez medzier, e-mail rozdelený pri @ – v tejto podobe ich
# zmena kontaktu v správe ani nastroje/kontakt.py nenahradí): keď ich majiteľ v správe zmení, obrázok z karty
# zmizne a karta ostane so správnym textom. Nová grafika s novým číslom = nové súbory a nové hodnoty tu.
KONTAKT_OBR = {'zavolajte': {'mobil': '0905622223', 'pevna': '0376511777'}, 'napiste': {'email': ['info', 'stavebninyrichtarik.sk']}}
# Ostatné Máriove grafiky s údajom v obrázku (16. 11. 2026): hodiny v karte Otváracie hodiny na Kontakte, karta zliav na
# Službách a položky albumov grafiky (data/galeria.json, pole plati_pri: tabuľa s kontaktom, vizitka, zákaznícka karta,
# dva letáky). Obrázok nesmie klamať: ukáže sa len vtedy, keď údaje v data/firma.json a data/cennik.json sú tie, ktoré
# má v sebe (nastroje/vykreslenie.py udaje_platia, to isté v PHP); inak zmizne a text stránky ostane. Hodnoty sú prepísané
# z obrázkov: hodiny „Po – Pi 7:00 – 16:00, So 7:00 – 12:00“, mobil, pevná linka a e-mail (tie isté ako v KONTAKT_OBR),
# ulica, PSČ, meno majiteľa a zľava „hotovosť 5 % | karta 3,3 %“ (kontrolujú sa celé spojenia vety o zľave, aby obrázok
# zmizol aj pri zmene jediného čísla; druhé „5 %“ vo vete o cenníku nestačí). Telefónne čísla sú len ako číslice bez medzier a e-mail
# rozdelený pri @ (v komentároch ich nepíšeme): zmena kontaktu v správe ani nastroje/kontakt.py ich tak nenahradí.
# Ulica a meno majiteľa sú rozdelené (ulica spojená medzerou, meno pomlčkou s medzerami), mesto je len obec: zmena adresy
# v správe (Kontakt a firma) ani nastroje/kontakt.py ich tak nenahradí.
GRAFIKA_UDAJE = {'hodiny': [[[1, 2, 3, 4, 5], '7:00', '16:00'], [[6], '7:00', '12:00']], 'mobil': '0905622223', 'pevna': '0376511777',
                 'email': ['info', 'stavebninyrichtarik.sk'], 'ulica': ['Novozámocká', '62/68'], 'psc': '949 05', 'mesto': 'Nitra',
                 'majitel': ['Ing. Mário Richtárik', 'Stavebniny'],
                 'zlava': ['5 % pri platbe v hotovosti', '3,3 % pri platbe platobnou kartou']}
# Pokyny majiteľa zo 17. 11. 2026 (e-mail, IMG_0347–0348): 3D zákaznícka karta (výrez „karta“ z IMG_0312, img/ilu/karta-3d-*)
# namiesto plochej karty img/karta-nova-* na úvode (oblasť uvod-karta) a na Službách (oblasť sluzby-zlavy) a vysoká tabuľa
# (výrez tabula-vysoka z IMG_0311, img/ilu/tabula-vysoka-k-*) na Kontakte (oblasť kontakt-tabula). Majú v obrázku adresu,
# telefóny a e-mail, tabuľa aj otváraciu dobu, preto sa ukážu len pri zhode s data/firma.json (udaje_platia; kľúče ako
# plati_pri tých istých obrázkov v data/galeria.json). Inak je na úvode a na Službách náhradou doterajšia plochá karta
# (Mário ju poslal 8. 11. 2026; má tie isté údaje – nová adresa či číslo znamená novú kartu od majiteľa), na Kontakte nič.
GRAFIKA_PRI = {'karta': ['ulica', 'psc', 'mesto', 'pevna', 'mobil', 'email'], 'tabula': ['ulica', 'psc', 'mesto', 'pevna', 'mobil', 'email', 'hodiny'],
               # 3D vizitka v päte každej stránky (Mário 18. 11. 2026: „celkom dole moju vizitku dať v 3D prevedení“): meno,
               # adresa, telefóny a e-mail ako plati_pri položky vizitka v data/galeria.json; oblasť pata-grafika
               'vizitka': ['majitel', 'ulica', 'psc', 'mesto', 'pevna', 'mobil', 'email']}
# Služby: 3D piktogramy pri službách (oblasť sluzby-polozky; img/ilu, nastroje/grafika_maria.sh, rámik 4 : 3). Služby mení
# správa (nadpis, poradie, nové aj zmazané), preto sa obrázok priraďuje podľa slova v nadpise (malými písmenami), každý
# najviac raz – premenovaná služba bez toho slova je bez obrázka, nikdy s cudzím. Ikona zliav má v obrázku „hotovosť 5 % |
# karta 3,3 %“: len pri zhode vety o zľave (plati_pri zlava). Šírky súborov 240 a 480 px (rámik 160 px, telefón 200 px).
# Mário 18. 11. 2026 („Služby – doplniť piktogramy… 3D: stavebný materiál v celom sortimente, Doprava na stavbu, platba platobnou
# kartou“): 01 mriežka ikon skupín z jeho letáku, 05 jeho 3D žlté auto, 07 ikona VÚB terminálu z letáku „Prečo nakupovať
# u nás“ (zdroj má len 180 px: jediný súbor bez zväčšenia, rámik „mala“ najviac 180 px aj na telefóne). Dočasné výrezy, kým
# nepošle samostatné piktogramy (README Čaká na podklady). Kľúč 07 je „kart“, nie „platb“ – „platbe“ nie je v nadpise zliav.
def _sluzba_obr(meno, h, kluce, alt, plati_pri=(), sirky=(240, 480), mala=False):
    return {'kluce': list(kluce), 'plati_pri': list(plati_pri), 'w': sirky[-1], 'h': h, 'alt': alt, 'src': f'img/ilu/{meno}-{sirky[-1]}.webp',
            'webp': ', '.join(f'img/ilu/{meno}-{w}.webp {w}w' for w in sirky), 'avif': ', '.join(f'img/ilu/{meno}-{w}.avif {w}w' for w in sirky),
            'mala': mala}
SLUZBY_OBR = [_sluzba_obr('sluzba-sortiment', 360, ['sortiment'], texty.OBR_ALT['ilu:sluzba-sortiment']),
              _sluzba_obr('sluzba-vypocet', 360, ['výpočet'], texty.OBR_ALT['ilu:zdarma-vypocet']),
              _sluzba_obr('sluzba-poradenstvo', 364, ['poradenstv'], texty.OBR_ALT['ilu:poradenstvo']),
              _sluzba_obr('zlavy', 360, ['zľav'], texty.OBR_ALT['ilu:zlavy'], ['zlava'], (288, 480)),
              _sluzba_obr('sluzba-doprava', 360, ['doprav'], texty.OBR_ALT['ilu:sluzba-doprava']),
              _sluzba_obr('sluzba-platba', 135, ['kart'], texty.OBR_ALT['ilu:sluzba-platba'], sirky=(180,), mala=True)]


def build_kontakt():
    p = 'kontakt.html'
    # spôsoby platby v karte Firemné údaje a platba: firma.platby (správa: Kontakt a firma), oblasť kontakt-platby
    platby = oblast('kontakt-platby', V.vykresli('kontakt-platby', p, VD)) if 'platby' in DATA['firma'] else '<br>Platba kartou (terminál VÚB banky)<br>Nákup na splátky (Quatro)'
    # nadpisy .kbox sú priamo <h2 class="h3">: nad nimi sú h2 kariet kontakt-karty, takže nadpisy() by ich nechala ako h3
    # pod „Napíšte nám“ (kontrola regresií R-1, 16. 11. 2026)
    # tabuľa s adresou, telefónmi, e-mailom a otváracou dobou (Mário 17. 11. 2026: „naše tabule 3D“) vpravo v karte Predajňa
    # a sklad, vedľa karty Otváracie hodiny; oblasť kontakt-tabula, len pri zhode údajov (GRAFIKA_PRI['tabula'])
    # fotka predajne .kdvor: na počítači pás cez celú šírku pod kartami, Navigovať len raz v karte Predajňa a sklad (KV-3, 17. 11. 2026)
    body = f'''<section class="sec kontakt-page"><div class="wrap">
{oblast('kontakt-karty', V.vykresli('kontakt-karty', p, VD))}
<div class="kgrid">
  <div class="kbox kpred"><h2 class="h3">Predajňa a sklad</h2><address>{FIRMA['majitel']}<br>{FIRMA['ulica']}<br>{FIRMA['mesto']}</address><a class="btn ghost small" href="{FIRMA['mapa']}" target="_blank" rel="noopener">Navigovať do predajne</a>{oblast('kontakt-tabula', V.vykresli('kontakt-tabula', p, VD))}</div>
  <div class="kbox khod"><h2 class="h3">Otváracie hodiny</h2>{oblast('hodiny-kontakt', V.vykresli('hodiny-kontakt', p, VD))}</div>
  <div class="kbox kfir"><h2 class="h3">Firemné údaje a platba</h2><address>IČO {FIRMA['ico']}<br>DIČ {FIRMA['dic']}{platby}</address></div>
  <figure class="kdvor">{foto_stranky(p, 'kontakt-dvor', predajna_picture('', '02-tvarnice-obloha', '(max-width:700px) calc(100vw - 36px), (max-width:900px) 600px, 1200px'))}<figcaption><span>Novozámocká 62/68, Nitra, Horné Krškany</span><span class="cta"><a class="btn ghost small" href="#prehliadka">{PP_ODKAZ}</a></span></figcaption></figure>
</div>
{prehliadka_sekcia('')}
<div class="txt rv kpartner"><p>Odkaz na stavebnú firmu z Nitry: <a href="{FIZOSK}" target="_blank" rel="noopener">Stavebná firma FIZO SK – www.fizosk.sk</a>.</p></div>

</div></section>'''
    write(p, page(p, 'Kontakt', body, [('index.html', 'Úvod'), (None, 'Kontakt')], head=('Kontakt', 'Predajňa a sklad v Nitre – Horných Krškanoch', 'Príďte do predajne na Novozámockej 62/68, poradíme vám s výberom materiálu a cenovú ponuku pripravíme zadarmo.'), head_img='uvod:pas-dvor', extra_head=firma_ld()))

# ---------- údaje o firme pre vyhľadávače (JSON-LD) ----------
def firma_ld():
    """HardwareStore s @id (nastroje/vykreslenie.firma_ld z data/firma.json): ten istý blok je na úvode (oblasť ld-firma)
    a na Kontakte. Bez geo (poloha špendlíka nie je v zdroji), sameAs (profily nie sú v zdroji) a Offer (cenník nemá platnosť do)."""
    return oblast('ld-firma', V.vykresli('ld-firma', 'kontakt.html', VD)) + '\n'


# ---------- prelinkovanie akcia ↔ katalóg a novinky z kategórií ----------
# Akcia -> stránky katalógu s tým istým tovarom: data/akcie.json (pole katalog); oblasť v-akcii na každej stránke katalógu.
# Novinky na stránkach kategórií (oblasť novinky-kat) sú v data/novinky.json → kategorie.


# ---------- ceny akcií ----------
# Tabuľky cien akcií sú v data/akcie.json (pole ceny, prepis z cenníka, ku ktorému patria – pole cennik). Keď je aktuálny
# iný cenník, tabuľka sa na webe nezobrazí (namiesto nej veta s odkazom na cenník), kým ju správa nepotvrdí.


# ---------- Doprava (len fakty z pôvodného webu a cenníka akcií) ----------
def build_doprava():
    p = 'doprava.html'
    # podmienky dopravy pri akciách (za cenníkom a pri ďalších akciách) sú oblasť správy doprava-akcie z data/texty.json
    # (doprava_akcie, fáza 2): mení ich majiteľ v Texty stránok → Doprava pri akciách; položka skrytej akcie sa nevykreslí
    auto = rozvoz_figura(p)   # Máriova grafika Rozvoz: na počítači vpravo od štyroch bodov, na telefóne pod nimi
    a, b = auto.index('<picture>'), auto.rindex('</picture>') + 10   # po príprave vlny 5 obrázok z údajov (oblasť doprava-foto)
    auto = auto[:a] + foto_stranky(p, 'doprava-foto', auto[a:b]) + auto[b:]
    body = f'''<section class="sec doprava-page s-autom"><div class="wrap">
<div class="srv-grid"><div class="srvs">
{oblast('doprava-polozky', V.vykresli('doprava-polozky', p, VD))}</div>{auto}</div>
<h2 class="sh rv"><span>Doprava pri akciách</span>{oblast('doprava-cennik-odkaz', V.vykresli('doprava-cennik-odkaz', p, VD))}</h2>
<div class="txt rv">{oblast('doprava-cennik-veta', V.vykresli('doprava-cennik-veta', p, VD))}{oblast('doprava-akcie', V.vykresli('doprava-akcie', p, VD))}</div>
<div class="txt rv"><p>Ďalšie odpovede sú na stránke <a href="{rel(p, 'caste-otazky.html')}">Časté otázky</a>, prehľad služieb na stránke <a href="{rel(p, 'sluzby.html')}">Služby</a>.</p></div>
</div></section>'''
    write(p, page(p, 'Doprava', body, [('index.html', 'Úvod'), (None, 'Doprava')],
                  head=('Doprava', 'Doprava materiálu po celom Slovensku', 'Materiál dovezieme vlastnými autami na miesto stavby, ktoré určíte, aj autom s mechanickou rukou.'), head_img='uvod:pas-dvor'))


# ---------- Časté otázky ----------
# Otázky a odpovede sú v data/caste.json (doslova z overenej databázy asistenta, vetva richtarik-asistent 2eda9c90);
# odpovede s hodinami a dátumom cenníka sa skladajú z dát, odpoveď s cenou akcie, ktorá sa zmenila, nahradí veta bez čísla.
def build_caste_otazky():
    p = 'caste-otazky.html'
    body = f'''<section class="sec caste-page"><div class="wrap narrow">
<div class="content">{oblast('faq', V.vykresli('faq', p, VD))}</div>
<div class="txt rv kat-cta"><p>Nenašli ste odpoveď? Zavolajte na <a href="tel:{FIRMA['mobil_tel']}">{FIRMA['mobil']}</a> alebo napíšte na <a href="mailto:{FIRMA['email']}">{FIRMA['email']}</a>.</p></div>
</div></section>'''
    write(p, page(p, 'Časté otázky', body, [('index.html', 'Úvod'), (None, 'Časté otázky')],
                  head=('Časté otázky', 'Časté otázky', 'Doprava, zľavy, platba a cenová ponuka. Ďalšie otázky vám zodpovieme na 0905 622 223.'), head_img=None,
                  extra_head=oblast('faq-ld', V.vykresli('faq-ld', p, VD)) + '\n'))



def build_search_index():
    """Index hľadania z vygenerovaných stránok (okrem úvodu a 404): titulok z H1, kategória, text = úvodný odstavec
    hlavičky (pri akciách text karty s cenami) + obsah stránky bez bočného menu a navigácie (sortiment zo zdroja „uvod“,
    cenníky, kontakty). Text je skrátený na 1600 znakov."""
    idx = []
    stranky = sorted(verejne_stranky() - {'index.html'})
    for p in stranky:
        h = open(os.path.join(OUT, p), encoding='utf-8').read()
        doc = LH.fromstring(h)
        h1 = doc.xpath('//h1')
        t = re.sub(r'\s+', ' ', h1[0].text_content()).strip() if h1 else nice_title(p)
        lede = ' '.join(re.sub(r'\s+', ' ', e.text_content()).strip() for e in doc.xpath('//section[contains(@class,"page-head")]//p[contains(@class,"lede")]'))
        main = doc.xpath('//main')
        for e in (main[0].xpath('.//aside|.//nav|.//script|.//*[contains(@class,"search")]|.//*[contains(@class,"kat-cta")]|.//section[contains(@class,"page-head")]') if main else []):
            e.getparent().remove(e)
        # <wbr> (e-mail na Kontakte) nie je medzera: text pred a za ním je jedno slovo. Parser libxml2 nepozná <wbr> ako prázdny
        # prvok a text za ním vloží dovnútra, preto drop_tag (ponechá obsah), nie drop_tree
        for e in (main[0].xpath('.//wbr') if main else []):
            e.drop_tag()
        txt = re.sub(r'\s+', ' ', ' '.join(main[0].itertext()) if main else '').strip()
        ponuka = ''
        info = VD['k']['hladanie'].get(p)   # kategória katalógu a sortiment zo zdroja „uvod“ vpredu, aby sa našiel (konstanty)
        if info: k, ponuka = info['k'], info['ponuka']
        else:
            k = {'akcie': 'Akcie', 'novinky': 'Novinky', 'galeria': 'Galéria'}.get(p.split('/')[0], 'Stránka')
        x = re.sub(r'\s+', ' ', ' '.join((lede, ponuka, txt))).strip()[:1600]
        idx.append({'t': t, 'k': k, 'p': p, 'x': x})
    write('assets/index.json', json.dumps(idx, ensure_ascii=False, separators=(',', ':')))


NOVE_STRANKY = ['doprava.html', 'caste-otazky.html']   # stránky, ktoré nie sú v zdroji (len z faktov)


def verejne_stranky():
    """Stránky v sitemap.xml a v hľadaní: stránky zo zdroja okrem akcií, k nim viditeľné akcie z data/akcie.json (aj nové
    zo správy). Skrytá akcia má stránku „akcia sa skončila“ s noindex, v sitemap ani v hľadaní nie je. Tú istú množinu
    počíta správa (sprava/jadro/Hladanie.php, Sitemap.php)."""
    zdroj = {p for p in PAGES.values() if os.path.exists(os.path.join(OUT, p)) and not (p.startswith('akcie/') and p != 'akcie/index.html')}
    zdroj = {p for p in zdroj if not (p.startswith('novinky/') and p != 'novinky/index.html')}
    if KATALOG:   # stránky katalógu zo stromu (skrytá stránka v sitemap ani v hľadaní nie je)
        sk = V.kat_skryte(DATA)
        zdroj = {p for p in zdroj if not V.je_kat_podstranka(p)} | {x['cesta'] for x in KATALOG['stranky'] if x['cesta'] not in sk}
    return zdroj | {'index.html', 'katalog/index.html', 'novinky/index.html'} | set(NOVE_STRANKY) | AKCIE_VIDITELNE | NOVINKY_VIDITELNE


def datum_zmeny(path):
    """Dátum poslednej zmeny stránky pre sitemap: dátum posledného commitu súboru; ak sa súbor od neho zmenil alebo
    ešte nie je v gite, dnešný dátum. Bez gitu (napr. na hostingu) dátum úpravy súboru."""
    import subprocess, datetime
    full = os.path.join(OUT, path)
    try:
        zmena = subprocess.run(['git', 'status', '--porcelain', '--', full], cwd=ROOT, capture_output=True, text=True, check=True).stdout.strip()
        if zmena: return datetime.date.today().isoformat()
        d = subprocess.run(['git', 'log', '-1', '--format=%cs', '--', full], cwd=ROOT, capture_output=True, text=True, check=True).stdout.strip()
        if d: return d
    except (OSError, subprocess.CalledProcessError):
        pass
    return datetime.date.fromtimestamp(os.path.getmtime(full)).isoformat()


def build_sitemap():
    """sitemap.xml so všetkými HTML stránkami (aj úvodom, ktorý sa negeneruje) s dátumom zmeny a robots.txt s odkazom
    naň. Priečinok asistent/ (server asistenta, ak sa zapne) sa neprehľadáva."""
    stranky = sorted(verejne_stranky())
    xml = '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n'
    xml += ''.join(f'  <url><loc>{html.escape(url_abs(p))}</loc><lastmod>{datum_zmeny(p)}</lastmod></url>\n' for p in stranky) + '</urlset>\n'
    write('sitemap.xml', xml)
    write('robots.txt', f'User-agent: *\nAllow: /\nDisallow: /asistent/\n\nSitemap: {DOMENA}sitemap.xml\n')
    return len(stranky)


def kontrola_textov():
    """Kontrola textov vo všetkých stránkach (README, Texty a SEO): titulok najviac 60 znakov vo vzore
    „… | Stavebniny Richtárik Nitra“, popis 120 – 155 znakov bez „…“ na konci, žiadne dva rovnaké titulky, popisy ani H1,
    na stránke práve jeden H1 s 2 až 7 slovami a najviac 45 znakmi (okrem úvodu) a stránky bez ručného popisu."""
    chyby = []; tit = {}; pop = {}; h1s = {}
    for kor, dirs, subory in os.walk(OUT):
        dirs[:] = [x for x in dirs if x not in ('img', 'pdf', 'subory', 'zdroj', 'nasadenie', '__pycache__', '.git', 'asistent', 'sprava', 'data', 'nastroje')]
        for f in subory:
            if not f.endswith('.html'): continue
            rp = os.path.relpath(os.path.join(kor, f), OUT)
            doc = LH.parse(os.path.join(kor, f)).getroot()
            t = (doc.findtext('.//title') or '').strip()
            d = (doc.xpath('//meta[@name="description"]/@content') or [''])[0]
            h1 = [re.sub(r'\s+', ' ', e.text_content()).strip() for e in doc.xpath('//h1')]
            if rp != 'index.html':
                if len(t) > 60 or not t.endswith(texty.PRIPONA): chyby.append(f'{rp}: titulok {len(t)} znakov „{t}“')
                if len(h1) != 1: chyby.append(f'{rp}: H1 {len(h1)}×')
                elif not (2 <= len(re.findall(r'[\w]+', h1[0])) <= 7 and len(h1[0]) <= 45): chyby.append(f'{rp}: H1 „{h1[0]}“')
                if rp != '404.html' and not texty.stranka(rp).get('d'): chyby.append(f'{rp}: popis zložil generátor (doplňte ručný do texty.STRANKY)')
            if not (120 <= len(d) <= 155) or d.endswith(('…', '...')): chyby.append(f'{rp}: popis {len(d)} znakov')
            tit.setdefault(t, []).append(rp); pop.setdefault(d, []).append(rp)
            if h1: h1s.setdefault(h1[0], []).append(rp)
    for nazov, slovnik in (('titulok', tit), ('popis', pop), ('H1', h1s)):
        chyby += [f'rovnaký {nazov} na {", ".join(v)}' for k, v in slovnik.items() if len(v) > 1]
    if chyby: print('POZOR: kontrola textov:', *chyby, sep='\n  ')
    else: print('kontrola textov: OK (titulky, popisy a H1 všetkých stránok)')
    return not chyby


# priečinok odstráneného videa s autom a jeho obrázok pri zdieľaní (skladá sa z častí, aby kontrola nenašla samu seba)
STARE_VIDEO = 'img/' + 'fi' + 'lm' + '|' + 'uvod/' + r'og\.jpg'


def ochrana_prechody():
    """Stránka asistenta asistent/ochrana-udajov.html je ručná (vlastný štýl, noindex), prechody má ako celý web:
    medzi značky <!--prechody…--> a <!--/prechody--> sa vloží ten istý skript ako do <head> ostatných stránok
    (bez pravidiel prípravy stránok, z nej nevedú dlaždice). Ak stránka v strome nie je, nič sa nerobí."""
    p = os.path.join(OUT, 'asistent', 'ochrana-udajov.html')
    if not os.path.exists(p): return
    s = open(p, encoding='utf-8').read()
    n = s
    for znacka, skript in (('prechody', PRECHODY_HEAD.split('</script>')[0] + '</script>'), ('tema', TEMA_HEAD.strip())):
        m = re.sub(r'(<!--' + znacka + r'[^>]*-->).*?(<!--/' + znacka + r'-->)', lambda x: x.group(1) + skript + x.group(2), n, count=1, flags=re.S)
        if m == n and skript not in n: print(f'POZOR: asistent/ochrana-udajov.html bez značiek <!--{znacka}--> (skript {znacka})')
        n = m
    if n != s: open(p, 'w', encoding='utf-8').write(n)


def kontrola_uvodu():
    """Úvod (index.html) je ručne udržiavaný, build.py ho neprepisuje. Upozorní, keď sa menu alebo údaje firmy
    v build.py zmenili a v úvode nie sú (treba ich doplniť ručne), a skontroluje celý web: žiadny odkaz na staré
    video s autom ani na jeho obrázok pri zdieľaní, og obrázok (logo a názov) na každej stránke, na úvode práve jeden H1
    s miestom a heslom „Predajňa plná materiálu“, bez znaku a názvu firmy (Lajko 16. 11. 2026: logo a názov sú v lište,
    v úvode sa neopakujú; názov firmy nesie titulok, lišta, og a JSON-LD) a og aj JSON-LD obrázok."""
    s = open(os.path.join(OUT, 'index.html'), encoding='utf-8').read()
    chyba = [p for p, t in NAV if p != 'index.html' and f'href="{p}">{t}<' not in s]
    if 'data-asistent="ukazka"' not in s: chyba.append('data-asistent="ukazka" na <html> (asistent v náhľade)')
    chyba += [v for k, v in FIRMA.items() if k not in ('mapa',) and v not in s and html.escape(v) not in s]
    stranky = bez_og = 0; stare = []; bez_prechodu = []; bez_temy = []; von360 = []
    for kor, dirs, subory in os.walk(OUT):
        dirs[:] = [x for x in dirs if x not in ('img', 'pdf', 'subory', 'zdroj', 'nasadenie', '__pycache__', '.git', 'sprava', 'data', 'nastroje')]
        for f in subory:
            if not f.endswith(('.html', '.css', '.js', '.json', '.webmanifest', '.xml')): continue
            t = open(os.path.join(kor, f), encoding='utf-8', errors='replace').read()
            if re.search(STARE_VIDEO, t): stare.append(os.path.relpath(os.path.join(kor, f), OUT))
            # prehliadka je v stránke (Lajo 9. 11. 2026): žiadny odkaz von na záznam v Google Mapách, starý odkaz-360, skúšobná
            # panoráma ani starý komponent p360
            if 'google.com/maps?cid' in t or 'odkaz-360' in t or 'p360' in t or 'data-panorama-skusobna' in t: von360.append(os.path.relpath(os.path.join(kor, f), OUT))
            if f.endswith('.html'):
                stranky += 1
                if f'{DOMENA}{OG_IMG[0]}' not in t: bez_og += 1
                if t.count("'pagereveal'") != 1: bez_prechodu.append(os.path.relpath(os.path.join(kor, f), OUT))
                if t.count('tema=(farebna|svetla|tmava)') != 1 or len(re.findall(r'<html lang="sk" data-tema="' + TEMA + '"[ >]', t)) != 1 or t.count(f'<meta name="theme-color" content="{FARBA}">') > 1: bez_temy.append(os.path.relpath(os.path.join(kor, f), OUT))
    if firma_ld().strip() not in s: chyba.append('úvod: JSON-LD HardwareStore sa nezhoduje s firma_ld() (vlož výstup firma_ld())')
    if PRECHODY_HEAD not in s: chyba.append('úvod: skript prechodov v <head> sa nezhoduje so zdroj/prechody.js (vlož výstup prechody_head())')
    if bez_prechodu: chyba.append('skript prechodov nie je práve raz: ' + ', '.join(bez_prechodu[:5]))
    if bez_temy: chyba.append('skript témy (zdroj/tema-head.js) nie je práve raz alebo <html> nemá predvolenú tému data-tema="' + TEMA + '": ' + ', '.join(bez_temy[:5]))
    if s.split('<link rel="stylesheet"')[0].count(TEMA_HEAD.strip()) != 1: chyba.append('úvod: skript témy v <head> pred štýlom sa nezhoduje so zdroj/tema-head.js (vlož výstup tema_head())')
    if stare: chyba.append('odkaz na staré video alebo og.jpg: ' + ', '.join(stare[:5]))
    if von360: chyba.append('odkaz von na 360° v Google Mapách, starý komponent p360 alebo skúšobná panoráma: ' + ', '.join(von360[:5]))
    if s.count(f'<h2><span class="dr"><span>{PP_NADPIS}</span></span></h2><p class="lede">{PP_LEDE}</p>') != 1 or s.count(f' <a href="#prehliadka">{PP_ODKAZ}</a>') != 1:
        chyba.append('úvod: sekcia prechádzky nemá nadpis PP_NADPIS s odsekom PP_LEDE alebo odkaz PP_ODKAZ na #prehliadka v sekcii Kontakt')
    if s.count(prehliadka_blok('')) != 1: chyba.append("úvod: komponent prechádzky predajňou nie je v index.html práve raz alebo sa nezhoduje s prehliadka_blok('') (vlož jeho výstup)")
    if bez_og: chyba.append(f'og obrázok {OG_IMG[0]} chýba na {bez_og} z {stranky} stránok')
    h1 = re.findall(r'<h1[ >].*?</h1>', s, re.S)
    # H1 ako na pôvodnom webe (Lajko 17. 11. 2026: zachovať štýl písma a prvú obrazovku): „Stavebný materiál v celom
    # sortimente. Za super ceny.“, slová v .w (postupný nábeh), riadok „Stavebniny Richtárik, Nitra. Od roku 1997“ je nad
    # nadpisom mimo H1 (.uv-nad); v H1 nie je znak RS ani názov firmy
    h1t = re.sub(r'<[^>]+>', '', h1[0]) if h1 else ''
    h1_ok = len(h1) == 1 and ' '.join(h1t.split()) == 'Stavebný materiál v celom sortimente. Za super ceny.' and h1[0].count('class="w"') == 8 and not re.search(r'<img|<picture|Stavebniny|Richtárik', h1[0])
    if not h1_ok or 'h1-znacka' in s or 'h1-nazov' in s or s.count('<p class="uv-nad">') != 1: chyba.append(f'úvod: H1 {len(h1)}× (má byť 1×: „Stavebný materiál v celom sortimente. Za super ceny.“ po slovách .w a nad ním .uv-nad, bez znaku RS a názvu firmy)')
    # dvojice „v celom“ a „Za super“ nelámať (.nz), aby mal nadpis vždy 6 riadkov ako pôvodný
    if [' '.join(re.sub(r'<[^>]+>', '', x).split()) for x in re.findall(r'<span class="nz">(.*?</span>)</span>', h1[0] if h1 else '')] != ['v celom', 'Za super']:
        chyba.append('úvod: H1 nemá nezlomiteľné dvojice <span class="nz"> „v celom“ a „Za super“')
    # rad fotiek „Skutočné fotografie – V našej predajni v Nitre“ (section.zasoba, dlaždice .zt) je z úvodu preč (Lajko 17. 11.
    # 2026: „tento rad fotiek daj preč“): pod prvou obrazovkou (.uv) ide hneď pás faktov; fotky zasoba-* ostávajú len pre hlavičky
    if re.search(r'class="(zasoba|zas|zt)"|h-zasoba|V našej predajni v Nitre|uv-pocka|img/uvod/zasoba-', s) or not re.search(r'<div class="uv-cue"[^>]*>Skroluj</div>\n</section>\n<div class="facts', s):
        chyba.append('úvod: rad fotiek „V našej predajni v Nitre“ (section.zasoba, .zt, uv-pocka) má byť preč a pod úvodom (.uv) má ísť hneď pás faktov')
    # prvá obrazovka (17. 11. 2026): fotky img/uvod sa striedajú (prvá v HTML s fetchpriority, ďalšie štyri v <template>),
    # fotka predajne 11, štítok „Naša predajňa“, rám a šikmý panel starého úvodu ani film/auto tam už nie sú
    sek = re.search(r'<section class="uv"[^>]*>.*?</section>', s, re.S)
    sek = sek.group(0) if sek else ''
    if not sek: chyba.append('úvod: chýba sekcia <section class="uv">')
    else:
        zakaz = [z for z in ('11-tvarnice', 'uv-dvor', 'uv-ram', 'uv-stitok', 'Naša predajňa', 'img/film', '<video', 'nakladiak') if z in sek]
        if zakaz: chyba.append('úvod: v prvej obrazovke je ' + ', '.join(zakaz))
        f0 = re.findall(r'<picture class="uv-f uv-f0">.*?</picture>', sek, re.S)
        dalsie = re.search(r'<template class="uv-dalsie">(.*?)</template>', sek, re.S)
        if len(f0) != 1 or 'fetchpriority="high"' not in f0[0] or 'loading="lazy"' in f0[0]: chyba.append('úvod: prvá fotka .uv-f0 nie je práve raz v HTML s fetchpriority="high"')
        if not dalsie or [int(x) for x in re.findall(r'<picture class="uv-f uv-f(\d)">', dalsie.group(1))] != [1, 2, 3, 4]: chyba.append('úvod: ďalšie štyri fotky .uv-f1 až .uv-f4 nie sú v <template class="uv-dalsie">')
        # Mário 18. 11. 2026: „k tým úvodným fotkám … pridať jednu aj našich stavebnín, tú čo vidieť celý stavebný materiál“ –
        # prvá fotka (LCP) je jeho fotka celého dvora (img/uvod/uvod-predajna-*, výrezy bez áut v zdroj/uvod_snimky.py) a v CSS
        # má každá z piatich fotiek svoje oneskorenie v 30 s cykle
        if 'img/uvod/uvod-predajna-' not in (f0[0] if f0 else '') or 'img/uvod/uvod-palety-' not in (dalsie.group(1) if dalsie else ''):
            chyba.append('úvod: prvá fotka .uv-f0 má byť fotka dvora predajne (uvod-predajna) a palety majú byť v <template class="uv-dalsie">')
        _css = open(os.path.join(OUT, 'assets', 'site.css'), encoding='utf-8').read()
        if [re.search(rf'\.uv-bg\.uv-stridaj \.uv-f{i}\{{animation:uv-slide 30s ease-in-out {6 * i}s infinite\}}', _css) is not None for i in (1, 2, 3, 4)] != [True] * 4:
            chyba.append('úvod: v site.css nie je striedanie piatich fotiek (.uv-f1 až .uv-f4, uv-slide 30s, oneskorenie 6/12/18/24 s)')
        chybajuce = sorted({u for u in re.findall(r'(img/uvod/[\w.-]+)', sek) if not os.path.exists(os.path.join(OUT, u))})
        if chybajuce: chyba.append('úvod: chýbajú súbory ' + ', '.join(chybajuce))
    import importlib.util as _iu   # výrezy fotiek úvodu nesmú zasiahnuť žiadne vozidlo ani palmu (zdroj/uvod_snimky.py)
    _sp = _iu.spec_from_file_location('uvod_snimky', os.path.join(OUT, 'zdroj', 'uvod_snimky.py')); _us = _iu.module_from_spec(_sp); _sp.loader.exec_module(_us)
    chyba += ['úvod: ' + c for c in _us.kontrola()]
    if s.count('<title>Stavebniny Richtárik') != 1 or len(re.findall(r'<a class="brand"[^>]*aria-label="Stavebniny Richtárik', s)) != 1: chyba.append('úvod: názov firmy nie je v titulku alebo v lište (a.brand) práve raz')
    if s.count(f'{DOMENA}{OG_IMG[0]}') < 2: chyba.append('úvod: og:image alebo JSON-LD image nie je og obrázok webu')
    # uvítanie Brána (zdroj/uvitanie.*): štyri bloky zo zdroja práve raz, prekryv ako prvý prvok <body> (bez triedy br-ide
    # skrytý), mimo čítačky (aria-hidden, vnútro inert), bez nadpisu, odkazu, prvku s fokusom, výkričníka a štítku označenia asistenta
    # (skratka z assets/asistent.js, patrí len k oknu asistenta); rozhodnutie
    # v <head> práve raz a dnešný pohyb úvodu (uv-ide) sa pri uvítaní nespustí; bez otáčania, perspektívy a clip-path
    hlava, uv = s.split('</head>')[0], uvitanie_bloky()
    oznacenie = re.search(r"\bai: '([^']+)'", open(os.path.join(OUT, 'assets', 'asistent.js'), encoding='utf-8').read()).group(1)
    chyba += [f'úvod: blok uvítania {n} nie je v index.html práve raz alebo sa nezhoduje so zdrojom (vlož výstup uvitanie_bloky())'
              for n, b in uv.items() if s.count(b) != 1]
    sab = uv['sablona']
    if not re.search(r'<body[^>]*>\n' + re.escape(sab), s): chyba.append('úvod: prekryv uvítania nie je prvý prvok <body>')
    elif not sab.startswith('<div class="br" aria-hidden="true"><div class="br-in" inert>'): chyba.append('úvod: prekryv uvítania bez aria-hidden alebo vnútro bez inert')
    elif re.search(r'<h[1-6][\s>]|<a[\s>]|<button|<input|tabindex|!|\b' + re.escape(oznacenie) + r'\b', sab): chyba.append('úvod: prekryv uvítania má nadpis, odkaz, prvok s fokusom, výkričník alebo označenie asistenta')
    if '.br{display:none;' not in uv['style'] or '.br-ide .br{display:block}' not in uv['style']: chyba.append('úvod: prekryv uvítania nie je bez triedy br-ide skrytý')
    if hlava.count("classList.add('br-ide')") != 1: chyba.append('úvod: rozhodnutie uvítania (br-ide) nie je v <head> práve raz')
    if '.matches&&!h.classList.contains("br-ide"))h.classList.add("uv-ide")' not in hlava: chyba.append('úvod: pohyb úvodu uv-ide sa spustí aj pri uvítaní')
    if re.search(r'rotate|perspective|clip-path', uv['style'] + uv['skript']): chyba.append('úvod: uvítanie otáča, má perspektívu alebo clip-path')
    if chyba: print('POZOR: kontrola úvodu (doplň ručne):', chyba)
    else: print(f'kontrola úvodu: OK (stránok {stranky}, og obrázok na všetkých, H1 1×, bez starého videa, skript prechodov a témy 1× na každej, uvítanie zo zdroja 1×)')
    return not chyba


# Paleta rozhrania verejného webu (Lajko 17. 11. 2026: „urob to celé do čierno-bielo-červenej“): biela, čierna a neutrálne
# šedé (R = G = B, aj priesvitné), a štyri odtiene červenej z loga RS (zmeraná z img/logo-rs-720.png): #d93439 loga
# (tlačidlá s bielym písmom, veľké písmo, linky), #b42226 malé písmo na svetlom a tlačidlo pod myšou, #e57679 malé písmo na
# čiernom, #921b1f tmavší stav pod myšou. Fotky, grafiky majiteľa, logá značiek a mapa sú obrázky, kontrola ich nečíta.
PALETA_CERVENE = {'#d93439', '#b42226', '#e57679', '#921b1f'}
# Výnimka: podklad .rozvoz pod priehľadným rohom grafiky Rozvoz (odtiene podlahy obrázka, patria k obrázku). Pri výmene
# obrázka podklad prepočítať z jeho okraja a výnimku tu upraviť.
PALETA_VYNIMKY = ('.rozvoz{',)


def kontrola_farieb():
    """Verejné CSS, JS a HTML (stránky, zdroje vkladaných blokov, kostry stránok zo správy, manifest) nesmú mať farbu
    rozhrania mimo palety: každá zapísaná farba (#rgb, #rrggbb, #rrggbbaa, %23… v dátových SVG, rgb()/rgba()) je neutrálna
    R = G = B, úplne priehľadná alebo z PALETA_CERVENE. Rozhranie správy (sprava/jadro, sprava/assets) sa nekontroluje."""
    rx = re.compile(r'(?<![&\w])(?:#|%23)([0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b(?![\w-])|rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+%?)\s*)?\)')
    subory = []
    for kor, dirs, fs in os.walk(OUT):
        rel = os.path.relpath(kor, OUT)
        dirs[:] = [x for x in dirs if x not in ('img', 'pdf', 'subory', 'nasadenie', '__pycache__', '.git', 'data', 'nastroje', 'testy', 'lib', 'znalosti', 'foto-maria', 'grafika-maria')
                   and not (rel == 'sprava' and x != 'kostry') and not (rel == 'asistent' and x not in ('',))]
        subory += [os.path.join(kor, f) for f in fs if f.endswith(('.css', '.js', '.html', '.webmanifest')) and not (rel == '.' and f.endswith('.js'))]
    zle, farieb = [], set()
    for cesta in subory:
        t = open(cesta, encoding='utf-8', errors='replace').read()
        for i, r in enumerate(t.split('\n'), 1):
            if any(v in r for v in PALETA_VYNIMKY): continue
            for m in rx.finditer(r):
                h = m.group(1)
                if h:
                    # kotvy a id (href="#…", url(#…)) nie sú farby
                    if r[max(0, m.start() - 6):m.start()].endswith(('href="', "href='", 'url(')): continue
                    h = ''.join(x * 2 for x in h) if len(h) == 3 else h
                    c, a = tuple(int(h[j:j + 2], 16) for j in (0, 2, 4)), (int(h[6:8], 16) if len(h) == 8 else 255)
                else:
                    c, a = tuple(int(m.group(j)) for j in (2, 3, 4)), (0 if (m.group(5) or '1').rstrip('%') in ('0', '0.0', '.0') else 1)
                hx = '#%02x%02x%02x' % c; farieb.add(hx)
                if a == 0 or c[0] == c[1] == c[2] or hx in PALETA_CERVENE: continue
                zle.append(f'{os.path.relpath(cesta, OUT)}:{i} {m.group(0)}')
    if zle: print(f'POZOR: kontrola farieb: {len(zle)} farieb rozhrania mimo palety (čierna, biela, neutrálna šedá, červená loga):', zle[:12])
    else: print(f'kontrola farieb: OK ({len(subory)} súborov, {len(farieb)} rôznych farieb, len čierna, biela, neutrálne šedé a červené z loga {", ".join(sorted(PALETA_CERVENE))})')
    return not zle


# Lišta a päta (Mário 18. 11. 2026: „vrchná aj spodná časť stránky bude červená“; „celkom dole moju vizitku dať v 3D
# prevedení“): podklad lišty a päty má byť vo všetkých troch témach a na všetkých šírkach červená z loga #b42226, spodná
# lišta telefónu čierna; 3D vizitka (oblasť pata-grafika) je v päte každej stránky, kým údaje platia.
LISTA_PATA = {'header.top': '#b42226', 'footer': '#b42226', '.mbar': '#141414'}


def _css_pravidla(t):
    """Pravidlá site.css ako (media, selektor, deklarácie, poradie); komentáre preč, @media sa vnárajú."""
    t = re.sub(r'/\*.*?\*/', '', t, flags=re.S)
    zas, von, buf = [], [], ''
    for ch in t:
        if ch == '{':
            zas.append(buf.strip()); buf = ''
        elif ch == '}':
            s = zas.pop()
            if not s.startswith('@') and buf.strip(): von.append((tuple(x for x in zas if x.startswith('@')), s, buf.strip(), len(von)))
            buf = ''
        else: buf += ch
    return von


def _specificita(sel):
    """Špecificita (a, b, c) jedného selektora; :is()/:not() berú najvyššiu z argumentov, :where() nulu."""
    a = b = c = 0
    while True:   # vnútro :is/:not/:where nahradí jeho najvyššou špecificitou (od najvnútornejších)
        m = re.search(r':(is|not|where)\(([^()]*)\)', sel)
        if not m: break
        sp = (0, 0, 0) if m.group(1) == 'where' else max(_specificita(x.strip()) for x in m.group(2).split(','))
        a, b, c = a + sp[0], b + sp[1], c + sp[2]; sel = sel[:m.start()] + ' ' + sel[m.end():]
    a += len(re.findall(r'#[\w-]+', sel))
    b += len(re.findall(r'\.[\w-]+|\[[^\]]*\]|:(?!:)[\w-]+', sel))
    c += len(re.findall(r'(?:^|[\s>+~(])([a-z][\w-]*)', sel)) + len(re.findall(r'::[\w-]+', sel))
    return (a, b, c)


def _media_plati(media, sirka):
    for m in media:
        if re.search(r'\bprint\b', m) and 'screen' not in m: return False
        for k, v in re.findall(r'\((min|max)-width:\s*(\d+)px\)', m):
            if (k == 'min' and sirka < int(v)) or (k == 'max' and sirka > int(v)): return False
    return True


def _selektor_plati(sel, prvok, tema, stav):
    """Zodpovedá selektor prvku lišty, päty alebo spodnej lišty v danej téme a stave? Neznáme predky (napr. html.vt)
    berie ako možnú zhodu, aby kontrola nič neprehliadla."""
    casti = sel.replace('>', ' ').split()
    if not casti: return False
    pod = casti[-1]
    if prvok == 'header.top':
        if not re.fullmatch(r'(header)?\.top(\.scrolled)?', pod) or ('.scrolled' in pod and not stav['posun']): return False
    elif prvok == 'footer':
        if pod != 'footer': return False
    elif pod != '.mbar': return False
    for x in casti[:-1]:
        t = re.findall(r'data-tema="(\w+)"', x)
        if x.startswith('html'):
            if ':not([data-tema])' in x and not x.startswith(':is') and tema != 'svetla': return False
            if t and not x.startswith(':is') and tema not in t: return False
        elif x.startswith('body'):
            if '.home' in x and not stav['uvod']: return False
        elif x.startswith(':is(html'):
            if t and tema not in t and tema != 'svetla': return False
    return True


def kontrola_listy_paty():
    """Podklad lišty (header.top, aj lepkavej po posune), päty a spodnej lišty telefónu podľa kaskády site.css (špecificita,
    poradie, @media podľa šírky 360 / 800 / 1440 px) vo všetkých troch témach a na úvode aj podstránke; theme-color všetkých
    stránok a manifestu = FARBA; 3D vizitka (oblasť pata-grafika) v päte každej stránky tesne pred pásom s copyrightom, s
    rozmermi (bez posunu rozloženia), lazy a s existujúcimi súbormi, kým platia údaje GRAFIKA_PRI['vizitka']."""
    css = open(os.path.join(OUT, 'assets', 'site.css'), encoding='utf-8').read()
    prav = _css_pravidla(css)
    prem = dict(re.findall(r'(--b-[\w-]+):\s*(#[0-9a-f]{6})', css))
    chyba = []
    for prvok, chce in LISTA_PATA.items():
        for tema in ('farebna', 'svetla', 'tmava'):
            for sirka in (360, 800, 1440):
                if prvok == '.mbar' and sirka > 980: continue
                for uvod in (True, False):
                    for posun in (False, True):
                        stav, vitaz = {'uvod': uvod, 'posun': posun}, None
                        for media, sel, dekl, por in prav:
                            if not _media_plati(media, sirka): continue
                            bg = re.findall(r'(?:^|;)\s*background(?:-color)?\s*:\s*([^;]+)', dekl)
                            if not bg: continue
                            for s in sel.split(','):
                                s = s.strip()
                                if not _selektor_plati(s, prvok, tema, stav): continue
                                k = (_specificita(s), por)
                                if not vitaz or k >= vitaz[0]: vitaz = (k, bg[-1].strip(), s)
                        hod = vitaz and re.sub(r'var\((--b-[\w-]+)\)', lambda m: prem.get(m.group(1), m.group(0)), vitaz[1]).lower()
                        if hod != chce: chyba.append(f'{prvok} {tema} {sirka} px{" úvod" if uvod else ""}{" po posune" if posun else ""}: {vitaz and vitaz[2]} {{background:{vitaz and vitaz[1]}}} (má byť {chce})')
    man = json.load(open(os.path.join(OUT, 'manifest.webmanifest'), encoding='utf-8'))
    if FARBA != LISTA_PATA['header.top'] or man.get('theme_color') != FARBA: chyba.append(f'theme-color (FARBA {FARBA}, manifest {man.get("theme_color")}) nie je farba lišty {LISTA_PATA["header.top"]}')
    viz = V.udaje_platia(VD, VD['k']['grafika_pri']['vizitka'])
    stranky = 0
    for kor, dirs, subory in os.walk(OUT):
        dirs[:] = [x for x in dirs if x not in ('img', 'pdf', 'subory', 'zdroj', 'nasadenie', '__pycache__', '.git', 'sprava', 'data', 'nastroje', 'asistent')]
        for f in subory:
            if not f.endswith('.html'): continue
            c = os.path.relpath(os.path.join(kor, f), OUT); t = open(os.path.join(kor, f), encoding='utf-8').read()
            if f'<meta name="theme-color" content="{FARBA}">' not in t: chyba.append(f'{c}: theme-color nie je {FARBA}')
            if '<footer' not in t: continue
            stranky += 1
            pata = t[t.index('<footer'):t.index('</footer>')]
            m = re.search(r'<!--s:pata-grafika-->(.*?)<!--/s:pata-grafika-->\n  <div class="wrap bottom">', pata, re.S)
            if not m: chyba.append(f'{c}: v päte nie je oblasť pata-grafika tesne pred pásom s copyrightom'); continue
            if not viz:
                if m.group(1): chyba.append(f'{c}: vizitka v päte, hoci údaje GRAFIKA_PRI["vizitka"] neplatia')
                continue
            img = re.search(r'<img [^>]*>', m.group(1))
            if not img or not re.search(r'width="\d+" height="\d+"', img.group(0)) or 'loading="lazy"' not in img.group(0) or 'alt=""' in img.group(0):
                chyba.append(f'{c}: vizitka v päte bez rozmerov, bez loading="lazy" alebo bez popisu'); continue
            pre = '' if c == '404.html' else os.path.relpath(OUT, kor) + '/'
            for u in re.findall(r'(?:src|srcset|href)="([^"]+)"', m.group(1)) + re.findall(r'([^\s",]+\.(?:webp|avif)) \d+w', m.group(1)):
                u = u.split()[0]; u = u[1:] if c == '404.html' and u.startswith('/') else os.path.normpath(os.path.join(os.path.dirname(c), u))
                if not os.path.exists(os.path.join(OUT, u)): chyba.append(f'{c}: vizitka – chýba {u}')
    # 404 (aj s oblasťami správy, ktoré PHP prekresľuje): všetky adresy od koreňa, aj srcset loga v lište (D1)
    for c in ('404.html',):
        zle = adresy_404_relativne(open(os.path.join(OUT, c), encoding='utf-8').read())
        if zle: chyba.append(f'{c}: relatívne adresy (na vnorenej adrese rozbité): {", ".join(zle[:6])}')
    och = open(os.path.join(OUT, 'asistent', 'ochrana-udajov.html'), encoding='utf-8').read()
    if f'<meta name="theme-color" content="{FARBA}">' not in och or not re.search(r'body::before \{[^}]*background: #b42226;[^}]*\} body::after \{[^}]*background: #b42226;', och):
        chyba.append('asistent/ochrana-udajov.html: chýba theme-color FARBA alebo červený pás hore a dole (body::before, body::after)')
    if chyba: print(f'POZOR: kontrola lišty a päty ({len(chyba)}):', chyba[:12])
    else: print(f'kontrola lišty a päty: OK (lišta a päta {LISTA_PATA["footer"]}, spodná lišta telefónu {LISTA_PATA[".mbar"]} v 3 témach × 3 šírkach × úvod/podstránka × pred/po posune; theme-color {FARBA}; 3D vizitka v päte {stranky} stránok' + ('' if viz else ', údaje sa zmenili – vizitka skrytá') + '; 404 len s adresami od koreňa, aj srcset loga)')
    return not chyba


# Všeobecná odpoveď asistenta „Čo máte nové v ponuke?“ (id novinky v assets/asistent-otazky.json) sa skladá zo zoznamu
# viditeľných noviniek (vykreslenie.asistent_novinky): pôvodné novinky týmito slovami, nové novinky zo správy názvom.
# Pri dnešných údajoch dajú presne doterajšiu odpoveď; skrytá novinka z nej zmizne.
ASISTENT_NOVINKY = {'betonove-vyrobky': 'betónové výrobky', 'dekoracne-kamene': 'dekoračné kamene', 'delap-ohybny-kamenny-obklad': 'ohybný obklad Delap',
                    'ekostyren': 'Ekostyrén', 'garaze-zahradne-domceky': 'garáže a záhradné domčeky', 'magic-floor-vynilova-podlaha': 'vinylové podlahy Magic Floor',
                    'topstone-oprava-starych-chodnikov': 'kamenný koberec Bianka', 'vyrobky-z-plastu': 'výrobky z recyklovaného plastu'}


def hlavicka_struktura(h):
    """Fotka hlavičky (foto_hlavicky pre stránku v hĺbke 1, cesty s ../) ako štruktúra s cestami od koreňa webu. Správa aj
    nastroje/vykreslenie.py z nej vykreslia tú istú fotku pre stránku v ľubovoľnej hĺbke (šablóna hlavicka-foto.html,
    vykreslenie.hlavicka_foto); hotové HTML v poli html ostáva na porovnanie do bajtu (konstanty()).
    {'cela', 'picture', 'tel': [[typ, cesta, šírka]], 'avif': [[šírka, cesta]], 'sirky': [[šírka, cesta]], 'sizes', 'src', 'w', 'h', 'alt', 'pos'}"""
    m = re.fullmatch(r'<figure class="ph-foto( cela)?">(<picture>)?((?:<source [^>]*>)*)<img ([^>]*)>(</picture>)?</figure>', h)
    assert m and bool(m.group(2)) == bool(m.group(5)), f'neznámy tvar fotky hlavičky: {h}'
    def cesta(c):
        assert c.startswith('../') and '..' not in c[3:], c
        return c[3:]
    def sirky(ss): return [[int(x.rsplit(' ', 1)[1][:-1]), cesta(x.rsplit(' ', 1)[0])] for x in ss.split(', ')]
    tel, avif, sizes = [], [], None
    for s in re.findall(r'<source ([^>]*)>', m.group(3)):
        a = dict(re.findall(r'([a-z]+)="([^"]*)"', s))
        if 'media' in a:
            assert a['media'] == FOTO_TEL and a['sizes'] == 'calc(100vw - 36px)' and a['type'] in ('image/avif', 'image/webp'), s
            (w, c), = sirky(a['srcset']); tel.append([a['type'][6:], c, w])
        else:
            assert a['type'] == 'image/avif' and not avif, s
            avif = sirky(a['srcset']); sizes = a['sizes']
    a = dict(re.findall(r'([a-z]+)="([^"]*)"', m.group(4)))
    assert set(a) <= {'src', 'srcset', 'sizes', 'width', 'height', 'alt', 'style', 'fetchpriority'} and a.get('sizes', sizes) == (sizes or a.get('sizes')), m.group(4)
    pos = None
    if 'style' in a:
        assert a['style'].startswith('object-position:'), a['style']
        pos = a['style'][len('object-position:'):]
    return {'cela': bool(m.group(1)), 'picture': bool(m.group(2)), 'tel': tel, 'avif': avif, 'sirky': sirky(a['srcset']) if 'srcset' in a else [],
            'sizes': a.get('sizes'), 'src': cesta(a['src']), 'w': int(a['width']), 'h': int(a['height']), 'alt': html.unescape(a['alt']), 'pos': pos}


def konstanty():
    """Konštanty pre vykreslenie oblastí (nastroje/vykreslenie.py aj sprava/jadro/Vykreslenie.php): doména, farba, titulky
    stránok s oblasťou meta, názvy stránok katalógu (odkazy „Tento tovar v katalógu“) a hotové fotky hlavičiek, z ktorých
    si nová akcia vyberá (správa ich na hostingu nevie vyrobiť: výrez pre telefón robí zdroj/hlavicky.sh). Každá fotka
    hlavičky je tu dvakrát: ako hotové HTML pre stránku v hĺbke 1 (html) a ako štruktúra (foto), z ktorej ju vykreslenie
    zloží pre ľubovoľnú hĺbku – obe musia dať tie isté bajty."""
    # pripravené fotky hore z pôvodného katalógu ostávajú na výber (aj keď ich stránka katalógu už nemá)
    kat_povodne = {c: HLAVICKA_FOTO.get(c, KAT[s.split('__')[1]][4]) for s, c in PAGES.items() if c.startswith('katalog/') and s.count('__') >= 1}
    if KATALOG:   # po príprave vlny 6: názvy, fotky hore a kategórie v hľadaní zo stromu katalógu (data/katalog.json)
        nazvy = {x['cesta']: x.get('nadpis') or x['menu'] for x in KATALOG['stranky']}
        kat_hlavicka = {x['cesta']: x['foto'] for x in KATALOG['stranky'] if isinstance(x.get('foto'), str)}
    else:
        nazvy = {}
        for s, c in PAGES.items():
            if not c.startswith('katalog/') or c == 'katalog/index.html': continue
            nazvy[c] = texty.stranka(c).get('h1') or (KAT[s.split('__')[1]][1] if s.count('__') == 1 else nice_title(SRC[s]['title']))
        kat_hlavicka = kat_povodne
    specy = sorted({v for v in HLAVICKA_FOTO.values() if v} | set(kat_povodne.values()) | set(kat_hlavicka.values()) | {'uvod:pas-dvor'})
    hlavicky = {}
    for sp in specy:
        h = foto_hlavicky('akcie/x.html', sp)
        src = re.search(r'<img src="\.\./([^"]+)"', h).group(1)
        hlavicky[sp] = {'html': h, 'nahlad': src, 'foto': hlavicka_struktura(h)}
        for cesta in ('akcie/x.html', 'sluzby.html', 'katalog/a/b.html'):   # štruktúra = hotová fotka, v každej hĺbke
            if V.sablona('hlavicka-foto', V.hlavicka_foto_vm(hlavicky[sp]['foto'], cesta)) != foto_hlavicky(cesta, sp):
                raise SystemExit(f'build.py: fotka hlavičky {sp} zo štruktúry sa líši od hotovej fotky ({cesta})')
    if V.HLAVICKA_SIZES != FOTO_SIZES: raise SystemExit('build.py: vykreslenie.HLAVICKA_SIZES sa líši od FOTO_SIZES')
    hladanie = {'katalog/index.html': {'k': 'Katalóg', 'ponuka': ''}}   # kategória a sortiment v hľadaní (build_search_index)
    if KATALOG:
        ponuka = {'katalog/' + nice_slug(k) + '.html': v for k, v in PONUKA_UVOD.items()}
        for x in KATALOG['stranky']: hladanie[x['cesta']] = {'k': V.kat_rad(DATA, x)[0]['menu'], 'ponuka': ponuka.get(x['cesta'], '') if not x.get('rodic') else ''}
    else:
        for s, c in PAGES.items():
            sl = s.split('__')
            if sl[0] == 'katalog-roduktov' and len(sl) > 1: hladanie[c] = {'k': KAT[sl[1]][1], 'ponuka': PONUKA_UVOD.get(sl[1], '') if len(sl) == 2 else ''}
    return {'domena': DOMENA, 'og_img': OG_IMG[0], 'farba': FARBA, 'pripona': texty.PRIPONA, 'hladanie': hladanie, 'kontakt_obr': KONTAKT_OBR, 'grafika_udaje': GRAFIKA_UDAJE,
            'grafika_pri': GRAFIKA_PRI, 'sluzby_obr': SLUZBY_OBR, 'asistent_novinky': ASISTENT_NOVINKY,
            'stranky': {p: texty.STRANKY[p]['t'] for p in sorted(META_OBLAST)}, 'nazvy': nazvy, 'hlavicky': hlavicky,
            'kat_hlavicka': kat_hlavicka, 'predvolena_hlavicka': HLAVICKA_FOTO['akcie/index.html'],
            'omrvinky': {p: [['index.html', 'Úvod'], [None, t]] for p, t in OMRVINKY_HLAVNE.items()}}


VD = dict(DATA, k=konstanty())   # dáta + konštanty pre vykreslenie oblastí
try: data_sprava.over_etapa2(DATA, set(VD['k']['hlavicky'])); data_sprava.over_etapa3(DATA, set(VD['k']['hlavicky']))   # pripravená fotka hlavičky v údajoch musí existovať
except data_sprava.ChybaDat as _e: raise SystemExit(f'build.py: {_e}')


def subory_webu():
    """Relatívne cesty verejných súborov HTML (bez zdrojov, nástrojov, správy a asistenta)."""
    von = []
    for kor, dirs, subory in os.walk(OUT):
        dirs[:] = sorted(x for x in dirs if x not in ('img', 'pdf', 'subory', 'zdroj', 'nasadenie', '__pycache__', '.git', 'asistent', 'sprava', 'data', 'nastroje'))
        von += [os.path.relpath(os.path.join(kor, f), OUT).replace(os.sep, '/') for f in sorted(subory) if f.endswith('.html')]
    return sorted(von)


def obnov_oblasti_uvodu():
    """Úvod (index.html) je ručný, ale jeho označené oblasti (hodiny, údaje pre Google, karty akcií, veta o cenníku) sú
    z dát: build.py ich prepíše z data/ (zvyšok súboru nemení). Tak sa zmena zo správy dostane aj do repozitára."""
    p = os.path.join(OUT, 'index.html')
    s = open(p, encoding='utf-8').read()
    n = V.prepis(s, 'index.html', VD)
    if n != s:
        open(p, 'w', encoding='utf-8').write(n)
        return 'prepísané z dát'
    return 'bez zmeny'


KOSTRA_S_OBSAHOM = ('pata-katalog',)   # oblasti, ktoré ostávajú v kostrách stránok vyplnené (zapis_kostry)


def zapis_kostry():
    """Podklady správy webu v sprava/kostry/ (vyrába ich len build.py, správa ich iba číta):
    akcia.html – stránka akcie s prázdnymi oblasťami a adresou @@ADRESA@@ (z nej správa skladá novú akciu),
    novinka.html – to isté pre novinku, katalog.html – stránka katalógu s predponou ciest @@PRE@@ (nová stránka katalógu),
    konstanty.json – konštanty vykreslenia, oblasti.json – ktoré oblasti sú v ktorom súbore,
    typografia.json – pravidlá opráv a typografie z texty.py pre sprava/jadro/Typografia.php."""
    kostry = os.path.join(OUT, 'sprava', 'kostry'); os.makedirs(kostry, exist_ok=True)
    def daj(meno, obsah):
        with open(os.path.join(kostry, meno), 'w', encoding='utf-8') as f: f.write(obsah)
    # oblasti sú v kostre prázdne (správa ich vyplní z údajov), okrem tých, ktorých údaje na webe so staršou správou ešte
    # nemusia byť: stĺpec Katalóg v päte (katalóg pred vlnou 6). Nová akcia alebo novinka má potom pätu ako ostatné
    # stránky (prepis nechá obsah, ktorý sa nedá vykresliť) a po vlne 6 ju vykreslí katalóg.
    def bez_obsahu(t):
        return V.ZNACKA.sub(lambda m: V.oblast(m.group(1), m.group(2) if m.group(1) in KOSTRA_S_OBSAHOM else ''), t)
    akcie = [a['stranka'] for a in AKCIE if a['stranka']]
    vzor = None
    for p in akcie:
        t = bez_obsahu(open(os.path.join(OUT, p), encoding='utf-8').read()).replace(url_abs(p), '@@ADRESA@@')
        if vzor is None: vzor = t
        elif t != vzor: raise SystemExit(f'build.py: stránka {p} sa líši od kostry akcie mimo oblastí (oblasti musia pokryť všetko, čo závisí od akcie)')
    daj('akcia.html', vzor)
    # novinka zo správy: stránka bez pôvodného obsahu, len s oblasťami (vzor z vymyslenej novinky, nič sa nezapíše na web)
    vz = {'id': 'kostra-novinky', 'stranka': 'novinky/kostra-novinky.html', 'zdroj': 'sprava', 'viditelna': True, 'verzia': 0, 'nazov': 'Kostra novinky',
          'popis': 'Kostra novinky pre správu webu.', 'na_uvode': False, 'popis_uvod': None, 'karta': {'druh': 'prazdna'}, 'hlavicka': None,
          'seo': {'h1': 'Kostra novinky', 'titulok': 'Kostra novinky', 'popis': 'Kostra novinky pre správu webu.'}, 'odseky': [], 'fotky': [], 'pdf': [], 'bloky': []}
    VD['novinky']['novinky'].append(vz); SPRAVOVANE.add(vz['stranka']); NOVINKY_VIDITELNE.add(vz['stranka'])
    try:
        t = uprav_vystup(vz['stranka'], stranka_novinky(vz['stranka'], vz))
    finally:
        VD['novinky']['novinky'].remove(vz); SPRAVOVANE.discard(vz['stranka']); NOVINKY_VIDITELNE.discard(vz['stranka'])
    vzor_n = bez_obsahu(t).replace(url_abs(vz['stranka']), '@@ADRESA@@')
    for n in NOVINKY:   # všetky novinky, aj pôvodné: celý ich obsah je v oblastiach (novinka-obsah z blokov)
        t = bez_obsahu(open(os.path.join(OUT, n['stranka']), encoding='utf-8').read()).replace(url_abs(n['stranka']), '@@ADRESA@@')
        if t != vzor_n: raise SystemExit(f'build.py: stránka {n["stranka"]} sa líši od kostry novinky mimo oblastí')
    daj('novinka.html', vzor_n)
    # stránka katalógu (oprava 4, etapa 4b): z kostry katalog.html správa skladá novú stránku katalógu v každej hĺbke –
    # okrem adresy (@@ADRESA@@) sa líši len predpona ciest k súborom webu (../ podľa hĺbky, @@PRE@@). Všetky stránky
    # katalógu sa na ňu musia dať zredukovať (všetko, čo závisí od stránky, je v oblastiach)
    if KATALOG:
        vzor_k = None
        for x in KATALOG['stranky']:
            p = x['cesta']; pre = prefix(p)
            t = bez_obsahu(open(os.path.join(OUT, p), encoding='utf-8').read()).replace(url_abs(p), '@@ADRESA@@')
            if '@@PRE@@' in t: raise SystemExit(f'build.py: stránka {p} obsahuje @@PRE@@')
            ine = sorted({m.group(0) for m in re.finditer(r'(?:\.\./)+', t) if m.group(0) != pre})
            if ine: raise SystemExit(f'build.py: stránka {p} má cesty s inou predponou ako {pre}: {ine}')
            t = re.sub(r'(?:\.\./)+', '@@PRE@@', t)
            if vzor_k is None: vzor_k = t
            elif t != vzor_k: raise SystemExit(f'build.py: stránka {p} sa líši od kostry stránky katalógu mimo oblastí')
        daj('katalog.html', vzor_k)
    elif os.path.exists(os.path.join(kostry, 'katalog.html')): os.remove(os.path.join(kostry, 'katalog.html'))
    daj('konstanty.json', json.dumps(VD['k'], ensure_ascii=False, indent=1, sort_keys=True) + '\n')
    obl = {p: [i for i, _ in V.oblasti_v(open(os.path.join(OUT, p), encoding='utf-8').read())] for p in subory_webu()}
    daj('oblasti.json', json.dumps({p: v for p, v in obl.items() if v}, ensure_ascii=False, indent=1, sort_keys=True) + '\n')
    daj('typografia.json', json.dumps({'opravy': [list(x) for x in texty.OPRAVY], 'odkazy': texty.ODKAZY_OPRAVY,
        'opravy_velke': sorted(texty.OPRAVY_VELKE),
        'preklepy': [list(x) for x in texty.PREKLEPY], 'super': [list(x) for x in texty.SUPER], 'skratky': sorted(texty.SKRATKY),
        'mena': texty.MENA, 'velke': texty.VELKE, 'male': texty.MALE, 'pripona': texty.PRIPONA, 'doplnky': texty.DOPLNKY},
        ensure_ascii=False, indent=1, sort_keys=True) + '\n')
    return len(akcie)


def asistent_zosulad():
    """Znalosti asistenta z tých istých dát ako web (R-1): odpovede na časté otázky a otváracie hodiny. Vráti zoznam
    zmenených súborov; potom kontrola, či v súboroch asistenta neostali staré hodiny alebo skryté akcie (len upozornenie,
    asistent je v balíku vypnutý, kým ho majiteľ neschváli)."""
    zmenene = []
    for c in V.ASISTENT_OTAZKY + (V.ASISTENT_ZNALOSTI,) + V.ASISTENT_JS:
        f = os.path.join(OUT, c)
        if not os.path.exists(f): continue
        t = open(f, encoding='utf-8').read()
        n = V.asistent_znalosti(VD, t) if c.endswith('.md') else V.asistent_js(VD, t) if c.endswith('.js') else V.asistent_otazky(VD, t)
        if n != t:
            open(f, 'w', encoding='utf-8').write(n); zmenene.append(c)
    pozor = []
    veta = V.hodiny_veta(DATA)
    for c in ('asistent/znalosti/richtarik.md', 'assets/asistent.js', 'assets/asistent-ukazka.js'):
        f = os.path.join(OUT, c)
        if os.path.exists(f) and veta not in open(f, encoding='utf-8').read().replace('\u00a0', ' '): pozor.append(f'{c}: chýbajú aktuálne hodiny „{veta}“')
    md = open(os.path.join(OUT, V.ASISTENT_ZNALOSTI), encoding='utf-8').read() if os.path.exists(os.path.join(OUT, V.ASISTENT_ZNALOSTI)) else ''
    for a in AKCIE:
        if a['stranka'] and a['viditelna'] and a['zdroj'] == 'sprava' and a['nazov'] not in md: pozor.append(f'znalosti: chýba nová akcia „{a["nazov"]}“')
    for n in NOVINKY:
        if n['zdroj'] == 'sprava' and n['viditelna'] and n['nazov'] not in md: pozor.append(f'znalosti: chýba nová novinka „{n["nazov"]}“')
    if pozor: print('POZOR: znalosti asistenta treba pred jeho zapnutím zosúladiť (asistent/README.md):\n  ' + '\n  '.join(pozor))
    return ', '.join(zmenene) or 'bez zmeny'


def kontrola_oblasti():
    """Každá oblasť v každom súbore webu (aj v ručnom index.html) je presne to, čo vykreslí šablóna z dát (teda aj write()
    ju nezmenil), značky sú v pároch, v súbore najviac raz a nie sú v <title>, <script> ani v atribúte. Pri chybe build spadne."""
    chyby = []; n = 0
    for p in subory_webu():
        t = open(os.path.join(OUT, p), encoding='utf-8').read()
        ids = [i for i, _ in V.oblasti_v(t)]
        if len(re.findall(r'<!--/?s:', t)) != 2 * len(ids): chyby.append(f'{p}: značky oblastí nie sú v pároch')
        if len(set(ids)) != len(ids): chyby.append(f'{p}: oblasť dvakrát')
        vnutri = [m.group(0) for m in re.finditer(r'<(script|title)\b[^>]*>.*?</\1>', t, re.S) if '<!--s:' in m.group(0) or '<!--/s:' in m.group(0)]
        v_znacke = [x for x in re.findall(r'<!--.*?-->|<[^>]*>', t, re.S) if not x.startswith('<!--') and ('<!--s:' in x or '<!--/s:' in x)]
        if vnutri or v_znacke:
            chyby.append(f'{p}: značka oblasti vnútri <title>, <script> alebo značky')
        for i, obsah in V.oblasti_v(t):
            n += 1
            try: nove = V.vykresli(i, p, VD)
            except KeyError: chyby.append(f'{p}: neznáma oblasť {i}'); continue
            if nove != obsah: chyby.append(f'{p}: oblasť {i} sa líši od vykreslenia z dát (šablóna nemá konečný tvar alebo index.html upravený ručne)')
    if chyby: raise SystemExit('build.py: kontrola oblastí správy webu:\n  ' + '\n  '.join(chyby[:20]))
    print(f'kontrola oblastí správy: OK ({n} oblastí v {len(subory_webu())} súboroch zhodných s dátami)')


if __name__ == '__main__':
    import sys
    # úvod (index.html) je ručne udržiavaný, build.py ho neprepisuje (kontrola_uvodu na konci)
    build_katalog_index()
    if KATALOG:
        bez = [s['cesta'] for s in KATALOG['stranky'] if not isinstance(s.get('bloky'), list)]
        if bez: raise SystemExit('build.py: stránky katalógu bez obsahu v data/katalog.json (na webe sa nepripravili): ' + ', '.join(bez[:10]) + ' – opravte ich na webe, v správe Skúsiť znova a export znova')
        for s in KATALOG['stranky']: build_katalog_z_dat(s)
    else:
        for s in PAGES:
            if s.startswith('katalog-roduktov__'): build_katalog_page(s)
    build_akcie()
    build_novinky()
    build_galeria()
    build_o_nas()
    build_sluzby()
    build_doprava()
    build_caste_otazky()
    build_letak()
    build_kontakt()
    build_404()
    build_search_index()
    print('prechádzka predajňou:', len(PRECHADZKA), 'zastávok, pohľad z ulice', 'zapnutý' if PP_ULICA else 'vypnutý', '–', prechadzka_js())
    ochrana_prechody()
    print('stránok v sitemap.xml:', build_sitemap())
    if obsah.CHYBAJUCE: print('vynechané odkazy na súbory, ktoré už neexistujú:', ' '.join(sorted(obsah.CHYBAJUCE)))
    print('oblasti úvodu (index.html):', obnov_oblasti_uvodu())
    print('kostra akcie a podklady správy (sprava/kostry):', zapis_kostry(), 'akcií')
    print('znalosti asistenta z dát:', asistent_zosulad())
    kontrola_oblasti()
    from nastroje import sprava_zhoda   # Python = PHP (správa webu); bez php v PATH len upozornenie, build nespadne
    if sprava_zhoda.zhoda(): raise SystemExit('build.py: vykreslenie v PHP (sprava/jadro) sa líši od build.py')
    kontrola_uvodu()
    kontrola_textov()
    kontrola_farieb()
    kontrola_listy_paty()
    print('vygenerovaných stránok HTML:', len(ZAPISANE), '(úvod index.html sa upravuje ručne)')
