"""Príprava dát pre šablóny kúskov a vykreslenie označených oblastí (<!--s:ID-->…<!--/s:ID-->).

Ten istý obsah do bajtu vyrába sprava/jadro/Vykreslenie.php (brána nastroje/sprava_zhoda.py). Funkcie tu a v PHP majú
rovnaké mená; nová funkcia sa smie pridať len spolu s PHP verziou a testom zhody.
Text z dát si necháva veľké písmená tak, ako ich napísal majiteľ v správe: všade tu sa volá texty.opravy(…, velke=False)
a texty._typografia(…, verzalky=False); pravidlá pre verzálky starého webu platia len mimo oblastí (build.py).
D (dáta) = {'firma', 'cennik', 'akcie', 'caste', 'novinky', 'galeria', 'texty', 'k'}: obsah data/*.json a konštanty
z sprava/kostry/konstanty.json.
"""
import html, json, re
from urllib.parse import quote
import texty
from nastroje.sablona import sablona

ZNACKA = re.compile(r'<!--s:([a-z0-9-]+)-->(.*?)<!--/s:\1-->', re.S)
DNI_KRATKO = ['', 'Po', 'Ut', 'St', 'Št', 'Pi', 'So', 'Ne']
DNI_DLHO = ['', 'Pondelok', 'Utorok', 'Streda', 'Štvrtok', 'Piatok', 'Sobota', 'Nedeľa']
DNI_LD = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']


# ---------- pomocné ----------
def txt(s):
    """Text z dát v konečnom tvare: opravy názvov a typografia (to isté, čo urobí write() v build.py v oblasti správy).
    Veľké písmená ostávajú, ako sú v údajoch (verzalky=False): text napísal majiteľ v správe."""
    return texty._typografia(texty.opravy(s or '', velke=False), verzalky=False)


def json_py(o, kompakt=False):
    """json.dumps(o, ensure_ascii=False) s predvolenými (alebo kompaktnými) oddeľovačmi."""
    return json.dumps(o, ensure_ascii=False, separators=(',', ':') if kompakt else None)


def rel(cesta, ciel):
    """Relatívna cesta zo stránky cesta k súboru ciel; celá adresa (https://…, web výrobcu, PDF mimo webu) ostáva."""
    if re.match(r'https?://', ciel, re.I): return ciel
    return '../' * cesta.count('/') + ciel


class ChybajuUdaje(Exception):
    """Údaje oblasti v dátach chýbajú (rozpracovaná zmena zo staršej správy, staršia záloha): vykreslenie oblasti ju
    vyhodí namiesto prázdneho obsahu a prepis oblasť nechá, ako je v súbore (to isté ako ChybajuUdaje v PHP)."""


def datum_html(d):
    """Dátum s nezlomiteľnými medzerami ako entity &nbsp; (ručne písané vety v index.html a doprava.html)."""
    return html.escape(txt(d), quote=True).replace('\u00a0', '&nbsp;')


def strany(n):
    return f'{n} strana' if n == 1 else (f'{n} strany' if 2 <= n <= 4 else f'{n} strán')


# ---------- otváracie hodiny ----------
def cas(c):
    h, m = c.split(':')
    return f'{int(h)}:{m}'


def hodiny_riadky(D):
    von = []
    for i, s in enumerate(D['firma']['hodiny']):
        d = s['dni']; a, b = d[0], d[-1]
        kratko = DNI_KRATKO[a] if a == b else f'{DNI_KRATKO[a]} – {DNI_KRATKO[b]}'
        dlho = DNI_DLHO[a] if a == b else f'{DNI_DLHO[a]} – {DNI_DLHO[b].lower()}'
        von.append({'prvy': i == 0, 'kratko': kratko, 'dlho': dlho, 'uvod': dlho if a == b else kratko,
                    'dni': str(a) if a == b else f'{a}-{b}', 'cas': f'{cas(s["od"])} – {cas(s["do"])}'})
    return von


def hodiny_veta(D, velke=False):
    v = ', '.join(f'{r["dlho"].lower()} {r["cas"]}' for r in hodiny_riadky(D))
    return v[:1].upper() + v[1:] if velke else v


def datum_sk(iso, rok=True):
    """2026-12-24 → 24. 12. 2026 (bez roka: 24. 12.)."""
    r, m, d = iso.split('-')
    return f'{int(d)}. {int(m)}. {r}' if rok else f'{int(d)}. {int(m)}.'


def vynimka_text(v):
    """Oznam k otváracím hodinám: „Vianoce 24. 12. – 26. 12. 2026: zatvorené“ alebo „… : otvorené 7:00 – 12:00“."""
    od, do = v['od'], v['do']
    if od == do: rozsah = datum_sk(od)
    elif od[:4] == do[:4]: rozsah = f'{datum_sk(od, False)} – {datum_sk(do)}'
    else: rozsah = f'{datum_sk(od)} – {datum_sk(do)}'
    stav = 'zatvorené' if v.get('zatvorene') else f'otvorené {cas(v["cas_od"])} – {cas(v["cas_do"])}'
    return txt(f'{v.get("nazov") or "Mimoriadne"} {rozsah}: {stav}')


def vynimky(D):
    """Oznamy k hodinám v poradí dátumu; na webe zmiznú samy po poslednom dni (site.js podľa data-do)."""
    return [{'do': v['do'], 'text': vynimka_text(v)} for v in sorted(D['firma'].get('vynimky') or [], key=lambda x: (x['od'], x['do']))]


def hodiny_ld(D):
    von = []
    for s in D['firma']['hodiny']:
        dni = [DNI_LD[x] for x in s['dni']]
        von.append({'@type': 'OpeningHoursSpecification', 'dayOfWeek': dni if len(dni) > 1 else dni[0], 'opens': s['od'], 'closes': s['do']})
    return von


def psc_mesto(m):
    """PSČ a obec z poľa „PSČ a mesto“ (firma.mesto, „949 05 Nitra, Horné Krškany“ → („949 05“, „Nitra“)); bez PSČ ('', m)."""
    x = re.fullmatch(r'([0-9]{3} ?[0-9]{2}) +([^,]+?) *(?:,.*)?', m, re.S)
    return (x.group(1), x.group(2)) if x else ('', m)


def firma_ld(D):
    f, k = D['firma'], D['k']
    psc, obec = psc_mesto(f['mesto'])
    d = {"@context": "https://schema.org", "@type": "HardwareStore", "@id": k['domena'] + "#predajna", "name": f.get('nazov', 'Stavebniny Richtárik'),
         "alternateName": f['majitel'], "telephone": [f['mobil_tel'], f['pevna_tel']], "email": f['email'],
         "foundingDate": "1997",
         "address": {"@type": "PostalAddress", "streetAddress": f['ulica'], "addressLocality": obec, **({"postalCode": psc} if psc else {}), "addressCountry": "SK"},
         "openingHoursSpecification": hodiny_ld(D),
         **({"specialOpeningHoursSpecification": [
             {"@type": "OpeningHoursSpecification", "validFrom": v['od'], "validThrough": v['do'],
              "opens": "00:00" if v.get('zatvorene') else v['cas_od'], "closes": "00:00" if v.get('zatvorene') else v['cas_do']}
             for v in sorted(f['vynimky'], key=lambda x: (x['od'], x['do']))]} if f.get('vynimky') else {}),
         "paymentAccepted": "Cash, Credit Card", "areaServed": "Slovensko", "url": k['domena'], "logo": k['domena'] + "img/logo-rs-720.png",
         "image": k['domena'] + k['og_img'], "hasMap": "https://maps.google.com/?cid=137067579998285540", "taxID": f['dic']}
    return json_py(d)


# ---------- cenník a akcie ----------
def cennik_aktualny(D):
    c = D['cennik']
    return next(x for x in c['cenniky'] if x['id'] == c['aktualny'])


def cennik_text(D, dlhy=False):
    c = cennik_aktualny(D)
    return txt(f'Cenník akcií z {c["datum"]} (PDF, {strany(c["strany"])})' if dlhy else f'Cenník akcií z {c["datum"]} (PDF)')


def zlavy(D):
    """Zľavy so zákazníckou kartou (cennik.zlavy, schéma 2: hotovost, karta, firmy_nadpis, firmy) alebo None."""
    z = D['cennik'].get('zlavy')
    return z if isinstance(z, dict) and isinstance(z.get('hotovost'), str) and isinstance(z.get('karta'), str) else None


def zlava_surova(D):
    """Veta o zľavách s doplnenými percentami ({hotovost} → „5 %“, {karta} → „3,3 %“), dátum cenníka ({datum}) ešte nie."""
    z = zlavy(D); t = D['cennik']['zlava']
    return t.replace('{hotovost}', z['hotovost'] + ' %').replace('{karta}', z['karta'] + ' %') if z else t


def zlava(D):
    return txt(zlava_surova(D).replace('{datum}', cennik_aktualny(D)['datum']))


def karta_zlavy_vm(z):
    """Zoznam zliav v páse faktov (úvod, O nás; oblasť karta-zlavy). Texty sú konečné (typografia pri uložení v správe)."""
    return {'hotovost': z['hotovost'], 'karta': z['karta'],
            'firmy': {'nadpis': z['firmy_nadpis'], 'text': z.get('firmy') or ''} if z.get('firmy_nadpis') else None}


def plati_do(a):
    """Dátum „Platí do“ akcie (ISO) na webe: „31.&nbsp;12.&nbsp;2026“, bez dátumu None."""
    return datum_html(datum_sk(a['plati_do'])) if a.get('plati_do') else None


def akcie_so_strankou(D):
    return [a for a in D['akcie']['akcie'] if a['stranka']]


def viditelne(D):
    return [a for a in D['akcie']['akcie'] if a['viditelna']]


def akcia(D, cesta):
    return next((a for a in D['akcie']['akcie'] if a['stranka'] == cesta), None)


def karta_akcie(D, a, cesta, uvod=False):
    if a['stranka']: href, viac = rel(cesta, a['stranka']), 'Leták akcie'
    else: href, viac = rel(cesta, a['odkaz']['stranka']), a['odkaz']['text']
    # obrázok na karte: miniatúra letáku, alebo fotka tovaru (foto: celá, bez orezu – Mário 18. 11. 2026); aj pri karte bez
    # vlastnej stránky (Garáže vedú na novinku)
    n = a.get('nahlad')
    return {'href': href, 'stitok': txt(a['stitok']), 'nazov': txt(a['nazov']), 'karta': txt(a['karta']), 'viac': txt(viac), 'plati_do': plati_do(a),
            'nahlad': {'src': rel(cesta, n['src']), 'w': n['w'], 'h': n['h'], 'foto': bool(n.get('foto')), 'srcset': nahlad_srcset(n, cesta)} if n else None}


def nahlad_srcset(n, cesta):
    """srcset obrázka na karte akcie, ak má viac šírok (fotka tovaru 300 a 600 px: na telefóne s hustotou 2–3 je náhľad vedľa
    textu karty, site.css); sizes je v šablóne. Jedna šírka → None (len src)."""
    s = n.get('sirky') or []
    return ', '.join(f'{rel(cesta, x[1])} {x[0]}w' for x in s) if len(s) > 1 else None


def pdf_text(a, p):
    if p.get('text'): return txt(p['text'])
    return txt(f'Leták akcie: {a["nazov"]} (PDF, {p["datum"]})' if p.get('datum') else f'Leták akcie: {a["nazov"]} (PDF)')


def akcia_vm(D, cesta):
    a = akcia(D, cesta); f = D['firma']; c = cennik_aktualny(D)
    # veta o zľavách so zákazníckou kartou a odkaz na cenník akcií sa pri akcii dajú vypnúť (zlava_veta, cennik_odkaz)
    vm = {'id': a['id'], 'stitok': txt(a['stitok']), 'zlava': zlava(D) if a.get('zlava_veta', True) else None, 'plati_do': plati_do(a),
          'cennik_odkaz': bool(a.get('cennik_odkaz', True)), 'cennik_href': rel(cesta, c['pdf']),
          'cennik_text': cennik_text(D), 'mobil': f['mobil'], 'mobil_tel': f['mobil_tel'], 'email': f['email'],
          'predmet': quote('Akcia ' + a['nazov']), 'skoncila': not a['viditelna'], 'akcie_href': rel(cesta, 'akcie/index.html')}
    kat = [k for k in a['katalog'] if k not in kat_skryte(D)]   # skrytá stránka katalógu nemá odkaz
    vm['katalog'] = {'odkazy': [{'href': rel(cesta, k), 'text': txt(kat_nazov(D, k))} for k in kat]} if kat else None
    if a['ceny']:
        tab = [{'nadpis': txt(t['nadpis']), 'poznamka': txt(t['poznamka']), 'riadky': [{'a': txt(r[0]), 'b': txt(r[1])} for r in t['riadky']]} for t in a['ceny']]
        if a.get('ceny_zadane'):   # ceny zadané v správe: nadpis s dátumom zadania, nie dátum cenníka (cenník ich nemusí obsahovať)
            stare = bool(a.get('skryt_ceny'))
            vm['ceny_zadane'] = txt(f'Akciové ceny (zadané {a["ceny_zadane"]})')
        else:
            stare = a.get('cennik') != D['cennik']['aktualny'] or a.get('skryt_ceny')
            vm['ceny_zadane'] = None
        vm['ceny_sekcia'] = {'tabulky': [] if stare else tab, 'stare': bool(stare)}
    else: vm['ceny_sekcia'] = None; vm['ceny_zadane'] = None
    l = a.get('letak')
    if l:
        vm['letak'] = {'nazov': txt(a['nazov']), 'src': rel(cesta, l['src']), 'w': l['w'], 'h': l['h'], 'velka': rel(cesta, l.get('velka') or l['src']),
                       'srcset': ', '.join(f'{rel(cesta, s)} {w}w' for w, s in l['sirky']) if l.get('sirky') else '',
                       'avif': ', '.join(f'{rel(cesta, s)} {w}w' for w, s in l['avif']) if l.get('avif') else ''}
    else: vm['letak'] = None
    vm['pdf'] = [{'href': rel(cesta, p['subor']), 'text': pdf_text(a, p)} for p in a['pdf']]
    vm['pdfs'] = bool(vm['pdf']) or vm['cennik_odkaz']
    # fotky tovaru nahraté v správe (akcie[].fotky): za letákom, tou istou šablónou ako časť Fotky na stránke novinky;
    # akcia bez nich (aj staršie údaje bez kľúča fotky) nemá na stránke nič navyše
    fotky = a.get('fotky') or []
    vm['fotky'] = sablona('blok-fotky', blok_vm({'typ': 'fotky', 'fotky': fotky}, cesta)) if fotky else ''
    return vm


# ---------- veľká fotka hore (hlavička akcie a novinky; šablóna hlavicka-foto.html) ----------
HLAVICKA_SIZES = '(max-width:700px) calc(100vw - 36px), (max-width:1000px) 40vw, 520px'   # build.py FOTO_SIZES


def hlavicka_z_nahravky(o):
    """Fotka nahratá v správe (účel hlavicka: šírky 600, 1200 a 2400 px, výrez tel pre telefón) v tom istom tvare, aký
    majú pripravené fotky v konštantách (hlavicky[…]['foto']). Obrázok je 1200 px ako pri pripravených; None = bez fotky."""
    webp = [x for x in (o.get('webp') or []) if isinstance(x, list) and len(x) == 2]
    if not webp or not o.get('w') or not o.get('h'): return None
    w, src = max([x for x in webp if x[0] <= 1200] or webp[:1], key=lambda x: x[0])
    t = (o.get('vyrezy') or {}).get('tel') or None
    tel = ([['avif', c, tw] for tw, c in (t.get('avif') or [])[:1]] + [['webp', t['src'], t['w']]]) if t else []
    pos = o.get('pos') or ''
    return {'cela': False, 'picture': True, 'tel': tel, 'avif': o.get('avif') or [], 'sirky': webp, 'sizes': HLAVICKA_SIZES, 'src': src, 'w': w,
            'h': (o['h'] * w * 2 + o['w']) // (2 * o['w']), 'alt': o.get('popis') or '', 'pos': pos if re.fullmatch(r'\d{1,3}% \d{1,3}%', pos) else None}


def hlavicka_foto_vm(f, cesta):
    ss = lambda l: ', '.join(f'{rel(cesta, c)} {w}w' for w, c in l or [])
    return {'cela': bool(f.get('cela')), 'picture': bool(f.get('picture')), 'tel': [{'typ': typ, 'src': rel(cesta, c), 'w': w} for typ, c, w in f.get('tel') or []],
            'avif': ss(f.get('avif')), 'srcset': ss(f.get('sirky')), 'sizes': f.get('sizes') or '', 'src': rel(cesta, f['src']), 'w': f['w'], 'h': f['h'],
            'alt': f.get('alt') or '', 'pos': f.get('pos') or None}


def hlavicka_foto(D, h, cesta):
    """<figure> s veľkou fotkou hore pre stránku cesta (v ľubovoľnej hĺbke). h: názov pripravenej fotky (konštanty
    hlavicky), fotka nahratá v správe (objekt so zdroj: sprava), alebo nič (bez fotky → '')."""
    if isinstance(h, str):
        x = D['k']['hlavicky'].get(h)
        if not x: return ''
        f = x.get('foto')
        if not isinstance(f, dict): return x.get('html', '')   # konštanty bez štruktúry (staršie): hotová fotka pre hĺbku 1
    elif isinstance(h, dict) and h.get('zdroj') == 'sprava': f = hlavicka_z_nahravky(h)
    else: f = None
    return sablona('hlavicka-foto', hlavicka_foto_vm(f, cesta)) if f else ''


# ---------- vrch hlavných stránok (oblasť hlava-stranky; texty.stranky[stránka].hlava, šablóna hlava-stranky.html) ----------
def hlava_auto(D, cesta):
    """Veta pod nadpisom, ktorú stránka skladá z iných údajov (hlava.lede = 'auto'): to isté, čo dávala oblasť, ktorú vrch
    stránky prevzal (sluzby-lede, zlava-lede, novinky-lede, letak-lede). Iná stránka None. To isté v PHP."""
    if cesta == 'sluzby.html': return txt(D['texty'].get('sluzby_uvod') or '')
    if cesta == 'akcie/index.html': return zlava(D)
    if cesta == 'novinky/index.html': return novinky_lede(D, False)
    if cesta == 'letak.html': return txt(f'Cenník akcií z {cennik_aktualny(D)["datum"]} a staršie akciové letáky na stiahnutie.')
    return None


def hlava(D, cesta):
    """Vrch stránky z údajov {nad, h1, lede (text, None = bez vety, 'auto'), foto}, alebo None (pred prípravou vlny 5)."""
    s = D['texty'].get('stranky')
    s = s.get(cesta) if isinstance(s, dict) else None
    return s['hlava'] if isinstance(s, dict) and isinstance(s.get('hlava'), dict) else None


def hlava_stranky_vm(D, cesta):
    h = hlava(D, cesta)
    o = (D['k'].get('omrvinky') or {}).get(cesta)
    if h is None or not o: raise ChybajuUdaje(f'vrch stránky {cesta}')
    l = h.get('lede')
    lede = (hlava_auto(D, cesta) or '') if l == 'auto' else (txt(l) if isinstance(l, str) else '')
    return {'nad': txt(h.get('nad') or ''), 'h1': txt(h.get('h1') or ''), 'lede': lede, 'foto': hlavicka_foto(D, h.get('foto'), cesta),
            'omrvinky': [{'href': rel(cesta, x[0]), 'text': x[1]} for x in o[:-1]], 'posledna': o[-1][1]}


# ---------- obrázok nahratý v správe na pevnom mieste stránky (šablóna obrazok.html) ----------
def obrazok_vm(f, pre, sizes, o=None):
    """Obrázok v tvare fotkaUcel (aj vymenená položka albumu); pre ide pred každú cestu (relatívna cesta stránky, na 404
    '/'), sizes rám na stránke; o: lupa, a_trieda, trieda, alt, pos, vyrez. Šírky väčšie než obrázok do srcset nejdú.
    To isté ako Vykreslenie::obrazok_vm v PHP."""
    o = o or {}
    v = (f.get('vyrezy') or {}).get(o['vyrez']) if o.get('vyrez') else None
    v = v if isinstance(v, dict) else None
    src = v['src'] if v else f['src']; w = int(v['w'] if v else f['w']); h = int(v['h'] if v else f['h'])
    sir = (v.get('sirky') or []) if v else [x for x in (f.get('webp') or []) if x[0] <= w]
    if not sir: sir = [[w, src]]
    av = (v.get('avif') or []) if v else [x for x in (f.get('avif') or []) if x[0] <= w]
    ss = lambda l: ', '.join(f'{pre}{c} {s}w' for s, c in l)
    pos = f.get('pos') or ''
    popis = txt(f.get('popis') or '')
    return {'lupa': bool(o.get('lupa')), 'a_trieda': o.get('a_trieda') or '', 'trieda': o.get('trieda') or '', 'velka': pre + (f.get('velka') or f['src']), 'popis': popis,
            'avif': ss(av), 'sizes': sizes, 'src': pre + src, 'webp': ss(sir), 'w': w, 'h': h, 'alt': popis if o.get('alt') else '',
            'pos': pos if o.get('pos') and not v and re.fullmatch(r'\d{1,3}% \d{1,3}%', pos) else None}


def polozka(D, album, id):
    """Položka albumu galérie podľa id (vizitka, tabuľa, karta v albume grafika; zavolajte, napiste, hodiny v na-webe), alebo None."""
    for a in D['galeria'].get('albumy') or []:
        if a.get('id') == album:
            return next((f for f in a.get('fotky') or [] if f.get('id') == id), None)
    return None


def grafika_html(D, album, id, pre, sizes, o=None):
    """Obrázok, ktorý majiteľ nahral namiesto grafiky s údajom (zdroj sprava): HTML zo šablóny obrazok, '' keď je skrytý,
    None keď nie je vymenený (vtedy dnešné bajty a podmienka údajov)."""
    f = polozka(D, album, id)
    if not f or f.get('zdroj') != 'sprava' or not f.get('webp') or not f.get('src') or not f.get('w') or not f.get('h'): return None
    if not f.get('viditelna', True): return ''
    return sablona('obrazok', obrazok_vm(f, pre, sizes, o))


# ---------- fotky na stránkach (šablóna foto-miesto.html; texty.foto_stranok, obrázok vo Vlastnej doprave) ----------
FOTO_MIESTA = {'kontakt-dvor': ('(max-width:700px) calc(100vw - 36px), (max-width:900px) 600px, 1200px', False),
               'onas-foto': ('(max-width:760px) calc(100vw - 36px), 380px', True),
               'onas-tabula': ('(max-width:760px) calc(100vw - 36px), 380px', True),
               'doprava-foto': ('(max-width:488px) calc(100vw - 36px), 452px', False),
               'sluzby-doprava': ('(max-width:488px) calc(100vw - 36px), 452px', False)}


def srcset_rel(s, cesta):
    von = []
    for x in s.split(','):
        x = x.strip(); i = x.rfind(' ')
        von.append(rel(cesta, x) if i < 0 else rel(cesta, x[:i]) + x[i:])
    return ', '.join(von)


def foto_miesto_vm(f, cesta, miesto):
    """Fotka na pevnom mieste stránky: pôvodná (zdroj web: atribúty dnešného obrázka) alebo nahratá v správe."""
    if not isinstance(f, dict): raise ChybajuUdaje(f'fotka {miesto}')
    if f.get('zdroj') == 'web':
        img = [{'n': a[0], 'v': rel(cesta, a[1]) if a[0] == 'src' else (srcset_rel(a[1], cesta) if a[0] == 'srcset' else a[1])} for a in f.get('img') or []]
        o = f.get('odkaz') if isinstance(f.get('odkaz'), dict) else None; av = f.get('avif') if isinstance(f.get('avif'), dict) else None
        return {'web': {'odkaz': {'href': rel(cesta, o['href']), 'cap': o['cap']} if o else None,
                        'avif': {'srcset': srcset_rel(av['srcset'], cesta), 'sizes': av['sizes']} if av else None, 'img': img}, 'nahrata': ''}
    if f.get('zdroj') != 'sprava' or not f.get('src') or not f.get('w') or not f.get('h'): raise ChybajuUdaje(f'fotka {miesto}')
    sizes, lupa = FOTO_MIESTA.get(miesto, ('100vw', False))
    return {'web': None, 'nahrata': sablona('obrazok', obrazok_vm(f, rel(cesta, ''), sizes, {'lupa': lupa, 'alt': True, 'pos': True}))}


def foto_stranky(D, miesto):
    f = (D['texty'].get('foto_stranok') or {}).get(miesto) if isinstance(D['texty'].get('foto_stranok'), dict) else None
    return f if isinstance(f, dict) else None


# ---------- služby na úvode a Vlastná doprava na Službách ----------
def uvod_sluzby_vm(D):
    """Karty služieb na úvode (texty.uvod_sluzby): úvod je písaný ručne bez typografie, text ide na web, ako je (escapovaný)."""
    z = D['texty'].get('uvod_sluzby')
    if not isinstance(z, list): raise ChybajuUdaje('služby na úvode')
    f = D['firma']
    return {'polozky': [{'prva': i == 0, 'n': f'{i + 1:02d}', 'nazov': x[0] if len(x) > 0 else '',
                         'popis': html.escape(x[1] if len(x) > 1 else '', quote=True).replace('{telefon}', f'<a href="tel:{f["mobil_tel"]}">{f["mobil"]}</a>')} for i, x in enumerate(z)]}


def sluzby_doprava_vm(D, cesta):
    """Vlastná doprava na Službách (texty.sluzby_doprava): [Doprava] a [Časté otázky] sú odkazy, obrázok pôvodný alebo nahratý."""
    s = D['texty'].get('sluzby_doprava')
    if not isinstance(s, dict): raise ChybajuUdaje('vlastná doprava')
    d = rel(cesta, 'doprava.html')
    t = html.escape(txt(s.get('text') or ''), quote=True).replace('[Doprava]', f'<a href="{d}">Doprava</a>').replace('[Časté otázky]', f'<a href="{rel(cesta, "caste-otazky.html")}">Časté otázky</a>')
    return {'nadpis': txt(s.get('nadpis') or ''), 'odkaz': txt(s.get('odkaz') or ''), 'doprava_href': d, 'text': t,
            'obr': sablona('foto-miesto', foto_miesto_vm(s.get('obr'), cesta, 'sluzby-doprava'))}


# ---------- ďalšie albumy na stránke Galéria (oblasť galeria-albumy) ----------
ALBUMY_PEVNE = ('predajna', 'letaky', 'grafika', 'na-webe')


def galeria_albumy_vm(D, cesta):
    if not D['galeria'].get('dalsie_albumy'): raise ChybajuUdaje('ďalšie albumy galérie')
    von = []
    for a in D['galeria']['albumy']:
        if a['id'] in ALBUMY_PEVNE or a.get('verejny', True) is False: continue
        fotky = []
        for f in a['fotky']:
            if not fotka_na_webe(D, f): continue
            if f.get('zdroj') == 'stary-web':
                fotky.append({'stara': True, 'velka': rel(cesta, f['velka']), 'src': rel(cesta, f['src']), 'w': f['w'], 'h': f['h'], 'popis': f.get('popis') or '', 'cap': f.get('cap', a['nadpis'])})
            else: fotky.append(dict(fotka_vm(f, cesta), stara=False))
        if not fotky: continue
        n = len(fotky)
        von.append({'nadpis': txt(a['nadpis']), 'pocet': fotografie(n), 'r': (n + 3) // 4, 'rt': (n + 1) // 2, 'fotky': fotky})
    return {'albumy': von}


def ostatne(D, cesta):
    return [{'href': rel(cesta, a['stranka']), 'stitok': txt(a['stitok']), 'nazov': txt(a['nazov'])}
            for a in viditelne(D) if a['stranka'] and a['stranka'] != cesta]


def v_akcii_vm(D, cesta):
    ak = sorted([a for a in viditelne(D) if a['stranka'] and cesta in a['katalog']], key=lambda a: a['katalog_poradie'])
    if not ak: return {'blok': None}
    return {'blok': {'nadpis': 'V akcii z tejto kategórie' if cesta.count('/') == 1 else 'Táto značka je v akcii',
                     'polozky': [{'href': rel(cesta, a['stranka']), 'stitok': txt(a['stitok']), 'nazov': txt(a['nazov'])} for a in ak]}}


def breadcrumb_ld(D, cesta, polozky):
    k = D['k']
    it = [{"@type": "ListItem", "position": i + 1, "name": texty._typografia(html.unescape(re.sub(r'<[^>]+>', '', texty.opravy(t, velke=False))), verzalky=False),
           "item": k['domena'] + ('' if p == 'index.html' else p)} for i, (p, t) in enumerate(polozky)]
    return texty.opravy(json_py({"@context": "https://schema.org", "@type": "BreadcrumbList", "itemListElement": it}), velke=False)


# ---------- SEO (meta) ----------
def stranka_google(D, cesta):
    """Texty pre Google stránky z data/texty.json (stranky: titulok, popis; pri úvode aj pripona: False), alebo None."""
    s = (D['texty'].get('stranky') or {}).get(cesta)
    return s if isinstance(s, dict) and isinstance(s.get('titulok'), str) else None


def seo(D, cesta):
    """(titulok bez prípony, popis) stránky s oblasťou meta."""
    st = stranka_google(D, cesta) or {}
    if cesta == 'kontakt.html': return st.get('titulok', D['k']['stranky']['kontakt.html']), kontakt_popis(D)
    if cesta == 'akcie/index.html':
        return st.get('titulok', D['k']['stranky']['akcie/index.html']), D['cennik']['akcie_popis'].replace('{datum}', cennik_aktualny(D)['datum'])
    if cesta == 'letak.html':
        return st.get('titulok', D['k']['stranky']['letak.html']), D['cennik']['letak_popis'].replace('{datum}', cennik_aktualny(D)['datum'])
    a = akcia(D, cesta) if cesta.startswith('akcie/') else (novinka(D, cesta) if cesta.startswith('novinky/') else None)
    if a: return a['seo']['titulok'], a['seo']['popis']
    if isinstance(st.get('popis'), str): return st['titulok'], st['popis']
    raise KeyError(f'texty pre Google chýbajú: {cesta}')


def kontakt_popis(D):
    """Popis Kontaktu pre vyhľadávače s otváracími hodinami; ak by bol dlhší ako 155 znakov, kratšia veta bez telefónu."""
    d = D['firma']['kontakt_popis'].replace('{hodiny_veta}', hodiny_veta(D))
    if len(txt(d)) > 155 and D['firma'].get('kontakt_popis_kratky'): d = D['firma']['kontakt_popis_kratky'].replace('{hodiny_veta}', hodiny_veta(D))
    return d


def meta_vm(D, cesta):
    t, d = seo(D, cesta)
    a = akcia(D, cesta) if cesta.startswith('akcie/') else (novinka(D, cesta) if cesta.startswith('novinky/') else None)
    st = stranka_google(D, cesta)
    pr = '' if st and st.get('pripona', True) is False else D['k']['pripona']
    # stránka 404 má riadok noindex za titulkom (build_404), akcia a novinka pred ním
    return {'titulok': texty.opravy(t + pr, velke=False), 'titulok_og': txt(t + pr), 'popis': txt(d),
            'farba': D['k']['farba'], 'noindex': bool(a and not a['viditelna']) or kat_je_skryta(D, cesta), 'noindex_po': cesta == '404.html'}


# ---------- časté otázky ----------
def caste_odpovede(D):
    """(id, téma, otázka, odpoveď) s dosadenými hodinami a dátumom cenníka; odpoveď s cenou akcie, ktorá sa zmenila
    alebo je skrytá, sa nahradí vetou bez čísla."""
    von = []; z = zlavy(D)
    for o in D['caste']['otazky']:
        a = o['odpoved'].replace('{hodiny_veta}', hodiny_veta(D)).replace('{Hodiny_veta}', hodiny_veta(D, True))
        a = a.replace('{cennik_datum}', cennik_aktualny(D)['datum']).replace('{telefon}', D['firma']['mobil'])
        if z: a = a.replace('{zlava_hotovost}', z['hotovost'] + ' %').replace('{zlava_karta}', z['karta'] + ' %')
        v = o.get('vazba')
        if v:
            ak = next((x for x in D['akcie']['akcie'] if x['id'] == v['akcia']), None)
            ceny = [r[1] for t in (ak['ceny'] if ak else []) for r in t['riadky']]
            platne = ak and ak['viditelna'] and (ak.get('cennik') == D['cennik']['aktualny'] or ak.get('ceny_zadane')) and not ak.get('skryt_ceny')
            if not platne or any(c not in ceny for c in v['ceny']): a = v['nahrada']
        von.append((o['id'], o['tema'], o['otazka'], a))
    return von


def odkazy_v_odpovedi(D, t):
    f = D['firma']
    t = html.escape(t)
    t = t.replace(f['mobil'], f'<a href="tel:{f["mobil_tel"]}">{f["mobil"]}</a>').replace(f['pevna'], f'<a href="tel:{f["pevna_tel"]}">{f["pevna"]}</a>')
    return t.replace(f['email'], f'<a href="mailto:{f["email"]}">{f["email"]}</a>')


def faq_vm(D):
    qa = caste_odpovede(D); bloky = []
    for tema, nadpis in D['caste']['temy']:
        if not nadpis: continue
        temy = [tema] + (['hodiny'] if tema == 'kontakt' else [])
        pol = [{'id': i, 'otazka': txt(q), 'odpoved': odkazy_v_odpovedi(D, txt(a))} for i, t, q, a in qa if t in temy]
        if pol: bloky.append({'nadpis': txt(nadpis), 'polozky': pol})
    return {'bloky': bloky}


def faq_ld(D):
    ld = {"@context": "https://schema.org", "@type": "FAQPage",
          "mainEntity": [{"@type": "Question", "name": q, "acceptedAnswer": {"@type": "Answer", "text": a}} for i, t, q, a in caste_odpovede(D)]}
    return texty.opravy(json_py(ld), velke=False)


# ---------- novinky ----------
NOVINKA_SKONCILA = 'Táto novinka už nie je v ponuke. Aktuálne novinky nájdete na stránke Novinky.'


def novinka(D, cesta):
    return next((n for n in D['novinky']['novinky'] if n['stranka'] == cesta), None)


def novinky_viditelne(D):
    return [n for n in D['novinky']['novinky'] if n['viditelna']]


def karta_novinky(n, cesta, uvod=False):
    k = n['karta']
    # karta s cenou „Najnižšia cena z cenníka“ (auto): cena z prvého cenníka v obsahu novinky, inak uložená cena
    suma = ((karta_auto(n) or k['cena']) if k.get('auto') else k['cena']) if k['druh'] == 'cena' else None
    return {'href': rel(cesta, n['stranka']), 'nazov': txt(n['nazov']), 'popis': txt((n.get('popis_uvod') if uvod else None) or n['popis']),
            'foto': {'src': rel(cesta, k['src']), 'w': k['w'], 'h': k['h'], 'srcset': nahlad_srcset(k, cesta)} if k['druh'] == 'foto' else None,
            'dlazdica': {'nad': txt(k['nad']), 'suma': txt(suma), 'pod': txt(k['pod'])} if k['druh'] == 'cena' else None,
            'prazdna': k['druh'] == 'prazdna'}


def karta_auto(n):
    """Najnižšia cena z prvého cenníka v blokoch novinky („od 8,95 €“), alebo None. Riadok podľa čísla na začiatku ceny
    (bez „od “), vypíše sa jeho vlastný text – nič sa neprepočítava (starý nov_tile dával z 11.2 text „11,2“). Riadok bez
    znaku € („na dopyt“, zľava „5 %“) sa nepočíta."""
    for b in n.get('bloky') or []:
        if b.get('typ') != 'cennik': continue
        naj = text = None
        for r in b.get('polozky') or []:
            c = re.sub(r'^od[  ]+', '', r.get('cena') or '')
            m = re.match(r'([0-9]{1,3}(?:[  ][0-9]{3})+|[0-9]+)(?:,([0-9]+))?', c)
            if '€' not in c or not m: continue
            v = float(m.group(1).replace(' ', '').replace(' ', '') + '.' + (m.group(2) or '0'))
            if naj is None or v < naj: naj, text = v, c
        return None if text is None else 'od ' + text
    return None


# ---------- obsah novinky z blokov (sprava/jadro/Bloky.php; šablóny blok-*.html; to isté ako Vykreslenie.php) ----------
BLOKY = ('nadpis', 'text', 'zoznam', 'cennik', 'fotky', 'pdf', 'tabulka', 'vyrobky')
BLOKY_KATALOG = ('znacky', 'loga')   # len na stránkach katalógu (karty značiek, rad lôg)


def tucne(t):
    """Konečný text bloku pre HTML: escapovaný, **…** → <strong>…</strong>. Typografia sa robí pri uložení, nie tu.
    Hviezdička, ktorá má ostať hviezdičkou, je v údajoch ako \\* (Bloky::hviezdicky): schová sa, kým sa hľadá tučné písmo."""
    t = html.escape(t, quote=True)
    if '\\*' not in t: return re.sub(r'\*\*(.+?)\*\*', r'<strong>\1</strong>', t)
    return re.sub(r'\*\*(.+?)\*\*', r'<strong>\1</strong>', t.replace('\\*', '\x01')).replace('\x01', '*')


def blok_obrazok_vm(f, poz, cesta):
    if f.get('zdroj') == 'sprava':
        return {'lupa_a': True, 'lupa_cap': False, 'lupa_span': False, 'href': rel(cesta, f['velka']), 'poz': poz, 'cap': '',
                'src': rel(cesta, f['src']), 'alt': f.get('popis') or '', 'w': f['w'], 'h': f['h'], 'q': ''}
    l = f.get('lupa', 'span')
    return {'lupa_a': l == 'a', 'lupa_cap': l == 'cap', 'lupa_span': l not in ('a', 'cap'), 'href': rel(cesta, f['src']), 'poz': poz,
            'cap': f.get('cap', ''), 'src': rel(cesta, f['src']), 'alt': f.get('alt', ''), 'w': f['w'], 'h': f['h'], 'q': '"' if f.get('uvodzovky') else ''}


def blok_figura_vm(f, cesta):
    vm = {'nahrata': False, 'velka': None, 'src': None, 'srcset': None, 'avif': None, 'w': None, 'h': None, 'popis': None, 'siroka': False, 'obr': '', 'popisok': None}
    if f.get('zdroj') == 'sprava':
        ss = lambda l: ', '.join(f'{rel(cesta, x)} {w}w' for w, x in l or [])
        return dict(vm, nahrata=True, velka=rel(cesta, f['velka']), src=rel(cesta, f['src']), srcset=ss(f.get('webp')), avif=ss(f.get('avif')), w=f['w'], h=f['h'], popis=f.get('popis') or '')
    return dict(vm, siroka=bool(f.get('siroka')), obr=sablona('blok-obrazok', blok_obrazok_vm(f, '', cesta)),
                popisok={'t': tucne(f['popis'])} if f.get('popis') is not None else None)


def blok_pdf_vm(odkazy, cesta):
    return [{'href': rel(cesta, p['subor']), 'typ': p.get('typ'), 'text': tucne(p.get('text') or '')} for p in odkazy]


def vyrobok_vm(it, cesta):
    d = it.get('druh', 'karta'); f = it.get('fotky') or []; karta = d not in ('clanok', 'ikona')
    telo = sablona('blok-vyrobok-telo', {'texty': [{'t': tucne(x.get('t') or ''), 'stitok': bool(x.get('stitok'))} for x in it.get('texty') or []],
        'ma_zoznam': bool(it.get('zoznam')), 'zoznam': [{'t': tucne(x)} for x in it.get('zoznam') or []],
        'ma_parametre': bool(it.get('parametre')), 'parametre': [{'k': tucne(k), 'v': tucne(v) if v != '' else ''} for k, v in it.get('parametre') or []],
        'ma_pdf': bool(it.get('pdf')), 'pdf': blok_pdf_vm(it.get('pdf') or [], cesta)})
    obr = lambda x, poz: sablona('blok-obrazok', blok_obrazok_vm(x, poz, cesta))
    return {'clanok': d == 'clanok', 'ikona': d == 'ikona', 'karta': karta,
            'nazov': {'t': tucne(it['nazov']), 'h2': it.get('nadpis', 'h3') == 'h2'} if it.get('nazov') is not None else None,
            'telo': telo, 'viac': len(f) > 1, 'krok': it.get('nazov') is None,
            'figs': ''.join(sablona('blok-figura', blok_figura_vm(x, cesta)) for x in f) if d == 'clanok' else '',
            'obrazky': ''.join(obr(x, '') for x in f) if d == 'ikona' else '',
            'hlavna': obr(f[0], 'main') if karta and f else '',
            'nahlady': ''.join(obr(x, 'th') for x in f[1:]) if karta else ''}


def blok_vm(b, cesta):
    t = b.get('typ')
    if t == 'nadpis':
        v = int(b.get('velkost', 1))
        return {'v1': v == 1, 'v2': v == 2, 'v3': v == 3, 'text': tucne(b.get('text') or ''),
                'podnadpis': {'t': tucne(b['podnadpis'])} if v == 1 and b.get('podnadpis') is not None else None}
    if t == 'text':
        o = b.get('odseky') or []
        return {'p': b.get('obal', 'div') == 'p' and len(o) == 1, 'prvy': tucne(o[0]) if o else '', 'odseky': [{'t': tucne(x)} for x in o]}
    if t == 'zoznam': return {'polozky': [{'t': tucne(x)} for x in b.get('polozky') or []]}
    if t == 'cennik':
        hlava = sablona('blok-nadpis', blok_vm({'typ': 'nadpis', 'velkost': 1, 'text': b['nadpis'], 'podnadpis': b.get('podnadpis')}, cesta)) if b.get('nadpis') is not None else ''
        return {'hlava': hlava, 'polozky': [{'nazov': tucne(r.get('nazov') or ''), 'pozn': tucne(r.get('pozn') or ''), 'cena': tucne(r.get('cena') or '')} for r in b.get('polozky') or []],
                'poznamka': {'t': tucne(b['poznamka'])} if b.get('poznamka') not in (None, '') else None}
    if t == 'fotky':
        f = b.get('fotky') or []
        return {'n': min(len(f), 4), 'fotky': [{'html': sablona('blok-figura', blok_figura_vm(x, cesta))} for x in f]}
    if t == 'pdf': return {'odkazy': blok_pdf_vm(b.get('odkazy') or [], cesta)}
    if t == 'tabulka':
        return {'riadky': [{'bunky': [{'tag': 'th' if c.get('h') else 'td', 'cs': int(c['cs']) if c.get('cs') else None, 'rs': int(c['rs']) if c.get('rs') else None,
                                       't': tucne(c.get('t') or '')} for c in r]} for r in b.get('riadky') or []]}
    if t == 'vyrobky':
        return {'styl': b.get('styl', 'prods'), 'polozky': [{'html': sablona('blok-vyrobok-dlazdica', dlazdica_vm(it, cesta)) if it.get('druh') == 'dlazdica' else sablona('blok-vyrobok', vyrobok_vm(it, cesta))}
                                                           for it in b.get('polozky') or []]}
    if t == 'znacky': return znacky_vm(b, cesta)
    if t == 'loga': return {'fotky': [{'html': sablona('blok-obrazok', logo_vm(f, cesta))} for f in b.get('fotky') or []]}
    return {}


def logo_vm(f, cesta):
    """Logo v rade lôg (blok loga): bez lupy; nahraté v správe (účel logo) obrázkom 320 px."""
    if f.get('zdroj') == 'sprava':
        src, w, h = logo_pasu(f)
        return {'lupa_a': False, 'lupa_cap': False, 'lupa_span': True, 'href': rel(cesta, src), 'poz': '', 'cap': '', 'src': rel(cesta, src), 'alt': f.get('popis') or '', 'w': w, 'h': h, 'q': ''}
    return blok_obrazok_vm(f, '', cesta)


def bloky_html(bloky, cesta, spoj='\n'):
    """Bloky spojené znakom nového riadka (spoj; stránky katalógu, ktoré mali bloky tesne za sebou, majú ''); medzera
    (a neznámy typ) je prázdny riadok. Značky blokov pre obrazovku Upraviť stránku vyrába len správa (PHP), nikdy build."""
    return spoj.join(sablona('blok-' + b['typ'], blok_vm(b, cesta)) if b.get('typ') in BLOKY + BLOKY_KATALOG else '' for b in bloky)


def novinka_obsah_vm(D, cesta, aj_skryta=False):
    """Obsah stránky novinky (oblasť novinka-obsah); bez blokov alebo pri skrytej novinke prázdny."""
    n = novinka(D, cesta)
    if not n or not n.get('bloky') or (not n['viditelna'] and not aj_skryta): return {'obsah': ''}
    return {'obsah': bloky_html(n['bloky'], cesta)}


def novinky_kat_vm(D, cesta):
    ids = D['novinky'].get('kategorie', {}).get(cesta, [])
    nov = [n for i in ids for n in novinky_viditelne(D) if n['id'] == i]
    if not nov: return {'blok': None}
    return {'blok': {'polozky': [{'href': rel(cesta, n['stranka']), 'nadpis': txt(n['seo']['h1']), 'popis': txt(n['popis'])} for n in nov]}}


def fotka_vm(f, cesta, sirky_kluc='webp'):
    """Fotka z dát (galéria, novinka): srcset WebP a AVIF, rozmery, popis."""
    return {'velka': rel(cesta, f['velka']), 'popis': txt(f.get('popis') or ''), 'src': rel(cesta, f['src']), 'w': f['w'], 'h': f['h'],
            'pos': f.get('pos') or '', 'webp': ', '.join(f'{rel(cesta, x)} {w}w' for w, x in f[sirky_kluc]),
            'srcset': ', '.join(f'{rel(cesta, x)} {w}w' for w, x in f[sirky_kluc]),
            'avif': ', '.join(f'{rel(cesta, x)} {w}w' for w, x in f.get('avif') or [])}


def novinka_doplnok_vm(D, cesta):
    n = novinka(D, cesta)
    fotky = [fotka_vm(f, cesta) for f in n.get('fotky') or [] if f.get('viditelna', True)]
    return {'text': {'odseky': [{'t': txt(x)} for x in n['odseky']]} if n.get('odseky') else None,
            'galeria': {'trieda': 'n2' if len(fotky) > 1 else 'n1', 'fotky': fotky} if fotky else None,
            'pdf_blok': {'pdf': [{'href': rel(cesta, p['subor']), 'text': txt(p['text'])} for p in n['pdf']]} if n.get('pdf') else None}


def fotografie(n):
    return f'{n} fotografia' if n == 1 else (f'{n} fotografie' if 2 <= n <= 4 else f'{n} fotografií')


def obrazky(n):
    return f'{n} obrázok' if n == 1 else (f'{n} obrázky' if 2 <= n <= 4 else f'{n} obrázkov')


def fotka_na_webe(D, f):
    """Položka albumu je na webe, keď je viditeľná a údaje, ktoré má v obrázku (plati_pri), platia (udaje_platia)."""
    return bool(f.get('viditelna', True)) and udaje_platia(D, f.get('plati_pri') or [])


def galeria_vm(D, album, cesta):
    a = next(x for x in D['galeria']['albumy'] if x['id'] == album)
    fotky = [fotka_vm(f, cesta) for f in a['fotky'] if fotka_na_webe(D, f)]
    return {'nadpis': txt(a['nadpis']), 'pocet': fotografie(len(fotky)), 'fotky': fotky}


def grafika_vm(D, album, cesta):
    """Albumy Máriových grafík (data/galeria.json: letaky na stránke Leták, grafika v Galérii): náhľady v rámikoch s celým
    obrázkom, po kliknutí veľký obrázok. Bez položiek na webe sa nevykreslí nič (ani nadpis). Letáky sú dva v rade ako
    susedné časti stránky Leták, album v Galérii šesť v rade; sizes je šírka obrázka v rámiku (obrázok nahraný v správe
    má šírky 600 a 1200 px, prehliadač si vyberie menšiu)."""
    a = next(x for x in D['galeria']['albumy'] if x['id'] == album)
    fotky = [fotka_vm(f, cesta) for f in a['fotky'] if fotka_na_webe(D, f)]
    if not fotky: return {'blok': None}
    v_galerii = album == 'grafika'
    return {'blok': {'nadpis': txt(a['nadpis']), 'album': v_galerii, 'pocet': obrazky(len(fotky)) if v_galerii else '',
                     'trieda': 'n6 gg' if v_galerii else 'n2 lb4', 'fotky': fotky,
                     'sizes': '(max-width:700px) 30vw, (max-width:1000px) 23vw, 180px' if v_galerii else '(max-width:700px) 42vw, 400px'}}


# ---------- texty stránok ----------
def odkaz_telefon(D, t):
    """Text s premennou {telefon}: escapovaný, telefón ako odkaz (ako v pôvodnej šablóne Dopravy)."""
    f = D['firma']
    return html.escape(txt(t), quote=True).replace('{telefon}', f'<a href="tel:{f["mobil_tel"]}">{f["mobil"]}</a>')


def polozky_vm(D, zoznam):
    return {'polozky': [{'n': f'{i:02d}', 'nazov': txt(t), 'popis': odkaz_telefon(D, d)} for i, (t, d) in enumerate(zoznam, 1)]}


def sluzby_polozky_vm(D):
    """Služby s Máriovými 3D piktogramami (konštanty sluzby_obr z build.py SLUZBY_OBR): obrázok patrí službe, v ktorej
    nadpise (malými písmenami) je jeho slovo; každý obrázok najviac raz (prvá zhoda v poradí služieb). Obrázok s údajom
    (plati_pri, napr. zľava) je na webe len pri zhode údajov; inak je služba bez obrázka. To isté v PHP."""
    vm = polozky_vm(D, D['texty']['sluzby']); pouzite = set()
    for p in vm['polozky']:
        p['obr'] = None
        n = p['nazov'].lower()
        for i, o in enumerate(D['k']['sluzby_obr']):
            if i in pouzite or not any(k in n for k in o['kluce']): continue
            pouzite.add(i)
            if udaje_platia(D, o['plati_pri']):
                p['obr'] = dict({k: o[k] for k in ('src', 'webp', 'avif', 'w', 'h', 'mala')}, alt=txt(o['alt']))
            break
    return vm


# ---------- Kontakt: karty Zavolajte nám a Napíšte nám ----------
def cislice(s):
    return re.sub(r'\D', '', s or '')


def udaje_platia(D, kluce):
    """Máriove grafiky s údajom v obrázku (hodiny, telefón, e-mail, adresa, zľava) sa ukazujú len dovtedy, kým údaje
    v data/*.json sú tie, ktoré obrázok ukazuje (konštanty grafika_udaje z build.py; čísla bez medzier a e-mail rozdelený
    pri @, aby ich zmena kontaktu v správe nenahradila). Vráti True, keď platia všetky vymenované údaje (kľúče hodiny,
    mobil, pevna, email, ulica, psc, majitel, zlava); prázdny zoznam platí vždy. Oznamy k hodinám (vynimky) obrázok
    neskrývajú: ukazuje bežné hodiny a oznam je text hneď pri ňom."""
    f, o = D['firma'], D['k']['grafika_udaje']
    for k in kluce:
        if k == 'hodiny': ok = [[x['dni'], cas(x['od']), cas(x['do'])] for x in f['hodiny']] == o['hodiny']
        elif k in ('mobil', 'pevna'): ok = cislice(f[k]) == o[k]
        elif k == 'email': ok = f['email'].lower() == '@'.join(o['email'])
        elif k in ('ulica', 'majitel'): ok = f[k].lower() == ((' ' if k == 'ulica' else ' - ').join(o[k]) if isinstance(o[k], list) else o[k]).lower()
        elif k == 'psc': ok = o['psc'] in f['mesto']
        elif k == 'mesto': ok = o['mesto'].lower() in f['mesto'].lower()
        elif k == 'zlava':
            # veta o zľavách aj zoznam zliav (cennik.zlavy, pás faktov na úvode) musia mať čísla, aké sú na obrázku
            z = zlavy(D)
            tx = [zlava_surova(D).replace('\u00a0', ' ')] + ([f"{z['hotovost']} % pri platbe v hotovosti, {z['karta']} % pri platbe platobnou kartou"] if z else [])
            ok = all(re.search(r'(?<![0-9,])' + re.escape(x), t) for t in tx for x in o['zlava'])
        else: ok = False
        if not ok: return False
    return True


def kontakt_karty_vm(D):
    """Karty Kontaktu s Máriovými grafikami (img/ilu/kontakt-*). Grafika má číslo a e-mail v obrázku, preto sa ukáže len
    vtedy, keď údaje v data/firma.json sú tie, ktoré obrázok ukazuje (konštanty kontakt_obr z build.py: čísla bez medzier
    a e-mail rozdelený pri @, aby ich zmena kontaktu v správe nenahradila). Inak je karta bez obrázka, text je vždy z dát."""
    f, o = D['firma'], D['k']['kontakt_obr']
    meno, _, domena = f['email'].partition('@')
    # obrázok s číslom a e-mailom (dnešný, len kým údaje platia), alebo obrázok, ktorý ho v Galérii nahradil (album na-webe)
    web_tel = cislice(f['mobil']) == o['zavolajte']['mobil'] and cislice(f['pevna']) == o['zavolajte']['pevna']
    web_mail = [meno, domena] == o['napiste']['email']
    nt = grafika_html(D, 'na-webe', 'zavolajte', '', '(max-width:900px) 132px, 240px')
    nm = grafika_html(D, 'na-webe', 'napiste', '', '(max-width:900px) 132px, 240px')
    return {'mobil': f['mobil'], 'mobil_tel': f['mobil_tel'], 'pevna': f['pevna'], 'pevna_tel': f['pevna_tel'], 'email': f['email'],
            'email_meno': meno, 'email_domena': domena, 'obr_tel': nt is None and web_tel, 'obr_mail': nm is None and web_mail,
            'tel_nahrata': nt or '', 'mail_nahrata': nm or '', 'web_tel': web_tel, 'web_mail': web_mail}


def karta3d(D):
    """3D zákaznícka karta (úvod, Služby) má v obrázku adresu, telefóny a e-mail: len pri zhode, inak plochá karta."""
    return udaje_platia(D, D['k']['grafika_pri']['karta'])


def sluzby_kontakt_vm(D):
    """Výzva pred pätou na Službách: piktogramy Zavolajte nám a Napíšte nám s tou istou podmienkou ako karty Kontaktu."""
    k = kontakt_karty_vm(D)
    s = '(max-width:640px) calc(50vw - 24px), 160px'
    nt = grafika_html(D, 'na-webe', 'zavolajte', '', s) or ''; nm = grafika_html(D, 'na-webe', 'napiste', '', s) or ''
    return {'obr': k['obr_tel'] or k['obr_mail'] or nt != '' or nm != '', 'obr_tel': k['obr_tel'], 'obr_mail': k['obr_mail'], 'tel_nahrata': nt, 'mail_nahrata': nm}


def grafika_miesta_vm(D, oid, cesta):
    """Grafiky s údajom v obrázku na stránkach (vizitka v päte, tabuľa na Kontakte, 3D karta, obrázok hodín): dnešný
    obrázok s podmienkou údajov, alebo obrázok, ktorý ho v Galérii nahradil. To isté v PHP."""
    if oid == 'pata-grafika':
        pre = '/' if cesta == '404.html' else rel(cesta, '')   # 404 má adresy od koreňa (build_404)
        n = grafika_html(D, 'grafika', 'vizitka', pre, '(max-width:520px) calc(100vw - 36px), 440px', {'lupa': True, 'alt': True})
        return {'obr': n is None and udaje_platia(D, D['k']['grafika_pri']['vizitka']), 'pre': pre, 'nahrata': n or ''}
    if oid == 'kontakt-tabula':
        n = grafika_html(D, 'grafika', 'tabula-vysoka', '', '112px', {'lupa': True, 'a_trieda': 'ktab', 'alt': True})
        return {'obr': n is None and udaje_platia(D, D['k']['grafika_pri']['tabula']), 'nahrata': n or ''}
    if oid == 'uvod-karta':
        return {'karta3d': karta3d(D), 'nahrata': grafika_html(D, 'grafika', 'karta', '', '(max-width:700px) calc(100vw - 36px), 520px', {'trieda': 'k3d', 'alt': True}) or ''}
    if oid == 'uvod-karta-mini':
        return {'karta3d': karta3d(D), 'nahrata': grafika_html(D, 'grafika', 'karta', '', '(max-width:700px) 84px, 104px', {'trieda': 'f-kmini', 'vyrez': 'mini'}) or ''}
    if oid == 'sluzby-zlavy':
        return {'zlava': zlava(D), 'karta3d': karta3d(D), 'akcie_href': rel(cesta, 'akcie/index.html'),
                'nahrata': grafika_html(D, 'grafika', 'karta', '', '(max-width:700px) min(100vw - 72px, 320px), 240px', {'trieda': 'k3d', 'alt': True}) or ''}
    if oid == 'hodiny-kontakt':
        n = grafika_html(D, 'na-webe', 'hodiny', '', '96px', {'trieda': 'khod-obr'})
        return {'riadky': hodiny_riadky(D), 'vynimky': vynimky(D), 'obr': n is None and udaje_platia(D, ['hodiny']), 'nahrata': n or ''}
    raise KeyError(f'neznáma grafika {oid}')


# ---------- znalosti asistenta (R-1) ----------
# Odpovede asistenta na otázky, ktoré sú aj na stránke Časté otázky, a riadok s otváracími hodinami v znalostiach sa
# skladajú z tých istých dát ako web; správa ich na hostingu prepíše spolu so stránkami (ak tam asistent je).
# ---------- doprava pri akciách (doprava.html, oblasť doprava-akcie) ----------
def doprava_polozka_na_webe(D, x):
    """Položka sa na webe ukáže, len kým akcia (akcia, alebo stránka akcie v odkaze) a novinka v odkaze sú viditeľné."""
    o = x.get('odkaz') or ''
    for a in D['akcie']['akcie']:
        if (x.get('akcia') is not None and a['id'] == x['akcia']) or (a['stranka'] and a['stranka'] == o):
            if not a['viditelna']: return False
    if x.get('akcia') is not None and x['akcia'] not in [a['id'] for a in D['akcie']['akcie']]: return False
    if o.startswith('akcie/') and o != 'akcie/index.html' and o not in [a['stranka'] for a in D['akcie']['akcie']]: return False
    if o.startswith('novinky/') and o != 'novinky/index.html':
        n = novinka(D, o)
        if not n or not n['viditelna']: return False
    return True


def doprava_uvod(t, cesta):
    """Úvodná veta ďalších akcií: [Akcie] je odkaz na stránku Akcie."""
    return html.escape(t).replace('[Akcie]', f'<a href="{rel(cesta, "akcie/index.html")}">Akcie</a>')


def doprava_akcie_vm(D, cesta):
    da = D['texty'].get('doprava_akcie')
    if not isinstance(da, dict): return {'cennik': None, 'dalsie': None}
    # odkaz na skrytú stránku katalógu sa nekreslí (riadok ostane bez odkazu)
    pol = lambda zoz: [{'nazov': x['nazov'], 'text': x['text'], 'href': rel(cesta, x['odkaz']) if x.get('odkaz') and not kat_je_skryta(D, x['odkaz']) else None} for x in zoz if doprava_polozka_na_webe(D, x)]
    c = pol(da.get('cennik') or []); d = pol(da.get('dalsie') or [])
    return {'cennik': {'polozky': c} if c else None, 'dalsie': {'uvod': doprava_uvod(da.get('dalsie_uvod') or '', cesta), 'polozky': d} if d else None}


# ---------- vety pod nadpisom (fáza 3): katalóg, novinky na úvode a v Novinkách ----------
def kat_lede(D, cesta):
    """Úvodná veta kategórie katalógu (texty.katalog_lede, oblasť kat-lede); prázdna = bez vety."""
    return txt((D['texty'].get('katalog_lede') or {}).get(cesta) or '')


def novinky_lede(D, uvod):
    """Veta pod nadpisom Novinky (uvod_novinky_lede, novinky_lede): text od majiteľa, alebo (None) zložená z názvov
    viditeľných noviniek – na úvode tých, ktoré sú na úvode (ako karty, najviac 4)."""
    t = D['texty'].get('uvod_novinky_lede' if uvod else 'novinky_lede')
    if isinstance(t, str): return txt(t)
    n = novinky_viditelne(D)
    if uvod: n = [x for x in n if x.get('na_uvode')][:4]
    m = [x['nazov'] for x in n]
    if not m: return ''
    return txt((m[0] if len(m) == 1 else ', '.join(m[:-1]) + ' a ' + m[-1]) + '.')


# ---------- ďalšie časti stránok (data/stranky.json): staršie letáky, reklama, leták Schiedel ----------
def cast(D, cesta, oid):
    c = ((D.get('stranky') or {}).get(cesta) or {}).get(oid)
    return c if isinstance(c, dict) and isinstance(c.get('bloky'), list) else None


def letak_stare_bloky(D, c):
    """Letáky zo stránky Akcie (cennik.stare_letaky) na začiatku prvého bloku PDF, bez neho v novom bloku pod prvým nadpisom."""
    bl = [dict(b) for b in c['bloky']]
    l = [{'subor': x['pdf'], 'text': txt(x['text'])} for x in D['cennik'].get('stare_letaky') or []] if c.get('akcie_letaky', True) else []
    if not l: return bl
    for b in bl:
        if b.get('typ') == 'pdf':
            b['odkazy'] = l + list(b.get('odkazy') or [])
            return bl
    bl.insert(1 if bl and bl[0].get('typ') == 'nadpis' else 0, {'id': 'letaky', 'typ': 'pdf', 'odkazy': l})
    return bl


def cast_html(D, cesta, oid):
    c = cast(D, cesta, oid)
    if not c: return ''
    return bloky_html(letak_stare_bloky(D, c) if oid == 'letak-stare' else c['bloky'], cesta)


def kat_obr_vm(D, cesta):
    c = cast(D, cesta, 'kat-obr-571') or {}
    f = next((b['fotky'][0] for b in c.get('bloky') or [] if b.get('typ') == 'fotky' and b.get('fotky')), None)
    l = c.get('logo')
    return {'znacka': c.get('tvar') == 'znacka', 'logos': c.get('tvar') == 'logos',
            'foto': {'src': rel(cesta, f['src']), 'alt': (f.get('popis') or '') if f.get('zdroj') == 'sprava' else (f.get('alt') or ''), 'w': f['w'], 'h': f['h']} if f else None,
            'logo': {'src': rel(cesta, l['src']), 'alt': l['alt'], 'w': l['w'], 'h': l['h']} if isinstance(l, dict) else None}


def platby_vm(D):
    return {'platby': [{'nazov': txt(x['nazov']), 'pozn': txt(x['pozn']) if x.get('pozn') else None} for x in D['firma'].get('platby') or []]}


# ---------- katalóg výrobkov (data/katalog.json, vlna 6; to isté ako Vykreslenie.php) ----------
# Strom stránok (poradie v zozname = poradie súrodencov, rodic = id rodiča) kreslí bočný zoznam, omrvinky (aj pre Google),
# malý nápis nad nadpisom, karty „Podrobnejšie“, stĺpec Katalóg v päte, dlaždice kategórií a odkazy kariet značiek.
# Texty katalógu sú konečné (typografia pri uložení, nie tu), ako texty blokov. Skrytá stránka (viditelna: false, aj
# celý jej podstrom) sa nikde nevykreslí ako odkaz.
ILU_CTA = '(max-width:359px) 88px, (max-width:700px) 112px, 200px'
ILU_DLAZDICA = '(max-width:720px) calc(50vw - 20px), (max-width:1000px) 31vw, 228px'


def je_kat_podstranka(cesta):
    """Stránka katalógu okrem prehľadu Katalóg (katalog/index.html má vrch stránky z texty.stranky ako hlavné stránky)."""
    return cesta.startswith('katalog/') and cesta != 'katalog/index.html'


def katalog(D):
    """Údaje katalógu so stromom stránok, alebo None (pred prípravou vlny 6)."""
    K = D.get('katalog')
    return K if isinstance(K, dict) and isinstance(K.get('stranky'), list) else None


def kat_stranka(D, cesta):
    K = katalog(D)
    return next((s for s in K['stranky'] if s.get('cesta') == cesta), None) if K else None


def kat_nazov(D, cesta):
    """Názov stránky katalógu (nadpis) zo stromu, pred prípravou vlny 6 z konštánt build.py."""
    s = kat_stranka(D, cesta)
    return (s.get('nadpis') or s['menu']) if s else D['k']['nazvy'].get(cesta, cesta)


def kat_pripravena(D, cesta):
    """Stránka katalógu s obsahom v údajoch (pripravená), alebo ChybajuUdaje."""
    s = kat_stranka(D, cesta)
    if not s or not isinstance(s.get('bloky'), list): raise ChybajuUdaje(f'katalóg {cesta}')
    return s


def kat_rad(D, s):
    """[koreň, …, s] podľa rodičov (najviac 4 úrovne)."""
    ids = {x['id']: x for x in katalog(D)['stranky']}
    r = [s]
    while r[0].get('rodic') and r[0]['rodic'] in ids and len(r) < 5: r.insert(0, ids[r[0]['rodic']])
    return r


def kat_skryte(D):
    """Cesty skrytých stránok katalógu (aj podstrom skrytej stránky)."""
    K = katalog(D)
    if not K: return set()
    return {s['cesta'] for s in K['stranky'] if any(not x.get('viditelna', True) for x in kat_rad(D, s))}


# Skrytá stránka katalógu ostáva na svojej adrese s noindex a namiesto vety pod nadpisom má túto vetu (texty.vety.kat_skryta,
# kým ju majiteľ nezmení, táto); v strome, menu, odkazoch, sitemap a hľadaní nie je
KAT_SKRYTA = 'Tento tovar už nemáme v ponuke. Zavolajte nám, poradíme náhradu.'


def kat_skryta_veta(D):
    v = (D['texty'].get('vety') or {}).get('kat_skryta') if isinstance(D['texty'].get('vety'), dict) else None
    return v if isinstance(v, str) and v.strip() else KAT_SKRYTA


def kat_je_skryta(D, cesta):
    """Podstránka katalógu, ktorá je skrytá (aj v skrytom podstrome)."""
    return je_kat_podstranka(cesta) and katalog(D) is not None and cesta in kat_skryte(D)


def kat_deti(D, rodic, skryte=None):
    """Viditeľné deti stránky s id rodic (None = kategórie) v poradí údajov."""
    skryte = kat_skryte(D) if skryte is None else skryte
    return [x for x in katalog(D)['stranky'] if x.get('rodic') == rodic and x['cesta'] not in skryte]


def kat_hlava_vm(D, cesta):
    """Vrch stránky katalógu (šablóna hlava-stranky): omrvinky zo stromu, malý nápis = kategória (pri kategórii Katalóg)."""
    s = kat_pripravena(D, cesta)
    r = kat_rad(D, s)
    om = [{'href': rel(cesta, 'index.html'), 'text': 'Úvod'}, {'href': rel(cesta, 'katalog/index.html'), 'text': 'Katalóg'}] + [{'href': rel(cesta, x['cesta']), 'text': x['menu']} for x in r[:-1]]
    return {'nad': 'Katalóg' if len(r) == 1 else r[0]['menu'], 'h1': s.get('nadpis') or '', 'lede': kat_skryta_veta(D) if kat_je_skryta(D, cesta) else (s.get('lede') or ''), 'foto': hlavicka_foto(D, s.get('foto'), cesta),
            'omrvinky': om, 'posledna': s['menu']}


def kat_omrvinky_ld(D, cesta):
    s = kat_pripravena(D, cesta)
    return breadcrumb_ld(D, cesta, [('index.html', 'Úvod'), ('katalog/index.html', 'Katalóg')] + [(x['cesta'], x['menu']) for x in kat_rad(D, s)])


def kat_bocny_vm(D, cesta):
    s = kat_pripravena(D, cesta)
    sk = kat_skryte(D); rad = {x['id'] for x in kat_rad(D, s)}
    kat = []
    for k in kat_deti(D, None, sk):
        act = k['id'] in rad
        d = None
        if act and kat_deti(D, k['id'], sk):
            pol = []
            for x in kat_deti(D, k['id'], sk):
                vnor = x['id'] in rad and x['id'] != s['id']
                pol.append({'act': vnor, 'href': rel(cesta, x['cesta']), 'cur': x['id'] == s['id'], 'menu': x['menu'], 'deti': None,
                            'vnuci': {'polozky': [{'href': rel(cesta, g['cesta']), 'cur': g['id'] == s['id'], 'menu': g['menu'], 'act': False, 'deti': None, 'vnuci': None}
                                                  for g in kat_deti(D, x['id'], sk)]} if vnor else None})
            d = {'polozky': pol}
        kat.append({'act': act, 'href': rel(cesta, k['cesta']), 'cur': k['id'] == s['id'], 'menu': k['menu'], 'deti': d, 'vnuci': None})
    return {'kategorie': kat, 'vsetky': rel(cesta, 'katalog/index.html')}


def kat_podstranky_vm(D, cesta):
    s = kat_pripravena(D, cesta)
    d = kat_deti(D, s['id'])
    return {'karty': {'polozky': [{'href': rel(cesta, x['cesta']), 'nazov': x.get('nadpis') or x['menu'], 'text': x.get('karta') or ''} for x in d]} if d else None}


def kat_ilustracia(cesta, ilu, sizes, sirky):
    pre = '../' * cesta.count('/'); m = ilu['meno']
    ss = lambda x: ', '.join(f'{pre}img/ilu/{m}-{w}.{x} {w}w' for w in sirky)
    return sablona('kat-ilustracia', {'avif': ss('avif'), 'webp': ss('webp'), 'sizes': sizes, 'src': f'{pre}img/ilu/{m}-400.webp', 'w': sirky[-1], 'alt': ilu.get('alt') or ''})


def kat_cta_vm(D, cesta):
    s = kat_pripravena(D, cesta)
    K = katalog(D); F = D['firma']
    ilu = (s.get('dlazdica') or {}).get('ilustracia') if isinstance(s.get('dlazdica'), dict) else None
    return {'ilu': {'obr': kat_ilustracia(cesta, ilu, ILU_CTA, (200, 400))} if ilu else None, 'veta': K.get('cta_veta') or '',
            'tel': F['mobil_tel'], 'mobil': F['mobil'], 'email': F['email'], 'predmet': quote(s['predmet'] if s.get('predmet') is not None else s['menu'])}


def kat_dlazdice_vm(D, cesta, cisla, h2):
    """Dlaždice kategórií: na úvode s číslami 01 až 15 a nadpisom h3, v Katalógu bez čísel s h2.h3."""
    K = katalog(D)
    if not K or not K['stranky']: raise ChybajuUdaje('katalóg')
    von = []
    for n, k in enumerate(kat_deti(D, None)):
        d = k.get('dlazdica') if isinstance(k.get('dlazdica'), dict) else {}
        # kategória bez vlastnej ilustrácie (nová zo správy, etapa 4b): postavička Poradenstvo, ktorá je len v šírkach 200 a 400
        vlastna = isinstance(d.get('ilustracia'), dict)
        ilu = d['ilustracia'] if vlastna else {'meno': 'poradenstvo'}
        von.append({'prva': n == 0, 'href': rel(cesta, k['cesta']), 'obr': kat_ilustracia(cesta, dict(ilu, alt=''), ILU_DLAZDICA, (200, 400, 480) if vlastna else (200, 400)),
                    'cislo': f'{n + 1:02d}' if cisla else None, 'h2': h2, 'menu': k['menu'], 'popis': d.get('popis') or '', 'znacky': d.get('znacky') or ''})
    return {'dlazdice': von}


def pata_katalog_vm(D, cesta):
    """Stĺpec Katalóg v päte: prvých K['pata'] viditeľných kategórií. Stránka 404 má adresy od koreňa (ako pata-grafika)."""
    K = katalog(D)
    if not K or not K['stranky']: raise ChybajuUdaje('katalóg')
    h = (lambda c: '/' + c) if cesta == '404.html' else (lambda c: rel(cesta, c))
    return {'polozky': [{'href': h(k['cesta']), 'menu': k['menu']} for k in kat_deti(D, None)[:int(K.get('pata') or 8)]], 'vsetky': h('katalog/index.html')}


def kat_sortiment(D):
    K = katalog(D)
    t = (K.get('uvod') or {}).get('sortiment') if K else None
    if not isinstance(t, str): raise ChybajuUdaje('sortiment')
    return {'t': tucne(t)}


def logo_pasu(l):
    """Logo v páse značiek: pôvodné {src, w, h}, alebo nahraté v správe (účel logo: 160 a 320 px) – obrázok 320 px."""
    if l.get('zdroj') == 'sprava':
        w, src = max([x for x in l.get('webp') or [] if x[0] <= 320] or (l.get('webp') or [[l['w'], l['src']]])[:1], key=lambda x: x[0])
        return src, w, (l['h'] * w * 2 + l['w']) // (2 * l['w'])
    return l['src'], l['w'], l['h']


def uvod_znacky_vm(D):
    K = katalog(D)
    p = ((K.get('uvod') or {}).get('znacky_pas')) if K else None
    if not isinstance(p, list): raise ChybajuUdaje('pás značiek')
    pol = []
    for x in p:
        if not isinstance(x.get('logo'), dict): continue
        src, w, h = logo_pasu(x['logo'])
        pol.append({'src': src, 'alt': x.get('nazov') or '', 'w': w, 'h': h})
    return {'polozky': pol}


def kat_media_vm(it, cesta):
    """Fotka a logo karty značky (šablóna kat-znacka-media)."""
    # pôvodný obrázok {src, alt, w, h, fit, avif}, alebo nahratý v správe (opis obrázka je jeho popis, AVIF je zoznam šírok)
    def o(x):
        return {'src': rel(cesta, x['src']), 'alt': (x['alt'] if 'alt' in x else x.get('popis')) or '', 'wh': 'w' in x, 'w': x.get('w'), 'h': x.get('h')}
    f, l = it.get('foto'), it.get('logo')
    return {'foto': dict(o(f), fit=f.get('fit') or 'cover', avif=rel(cesta, f['avif']) if isinstance(f.get('avif'), str) and f['avif'] else None) if f else None, 'logo': o(l) if l else None}


def znacky_vm(b, cesta, skryte=frozenset(), cesty=None):
    """Blok znacky (karty značiek): odkaz Podrobnosti a výrobky len na viditeľnú stránku katalógu."""
    pol = []
    for it in b.get('polozky') or []:
        st = it.get('stranka')
        pol.append({'bez': it.get('bez', it.get('foto') is None and it.get('logo') is None), 'media': sablona('kat-znacka-media', kat_media_vm(it, cesta)),
                    'nazov': tucne(it.get('nazov') or ''), 'popis': {'t': tucne(it['popis'])} if it.get('popis') is not None else None,
                    'sortiment': tucne(it.get('sortiment') or ''),
                    'stranka': {'href': rel(cesta, st)} if st and st not in skryte and (cesty is None or st in cesty) else None,
                    'web': {'href': it['web']} if it.get('web') else None})
    return {'polozky': pol}


def dlazdica_vm(it, cesta):
    """Výrobok bez fotky s dlaždicou: pozadie (fotka kategórie), logo značky alebo začiatočné písmeno názvu."""
    l = it.get('logo')
    return {'nazov': tucne(it.get('nazov') or ''), 'telo': vyrobok_vm(dict(it, druh='karta'), cesta)['telo'],
            'pozadie': rel(cesta, it['pozadie']) if it.get('pozadie') else None,
            'logo': {'src': rel(cesta, l['src']), 'alt': l.get('alt') or '', 'wh': 'w' in l, 'w': l.get('w'), 'h': l.get('h')} if l else None,
            'pismeno': re.sub(r'\*\*|\\', '', it.get('nazov') or '')[:1]}


def kat_bloky_html(D, bloky, cesta, spoj):
    """Obsah stránky katalógu: bloky s kartami značiek (odkazy len na viditeľné stránky)."""
    K = katalog(D)
    sk = kat_skryte(D); cesty = {s['cesta'] for s in K['stranky']} if K else set()
    return spoj.join(sablona('blok-' + b['typ'], znacky_vm(b, cesta, sk, cesty) if b['typ'] == 'znacky' else blok_vm(b, cesta)) if b.get('typ') in BLOKY + BLOKY_KATALOG else ''
                     for b in bloky)


def kat_obsah(D, cesta):
    s = kat_pripravena(D, cesta)
    return '<div class="content">' + kat_bloky_html(D, s['bloky'], cesta, s.get('spoj', '\n')) + '</div>'


ASISTENT_OTAZKY = ('asistent/znalosti/richtarik-otazky.json', 'assets/asistent-otazky.json')
ASISTENT_ZNALOSTI = 'asistent/znalosti/richtarik.md'
ZNALOSTI_HODINY = re.compile(r'^(- Otváracie hodiny: )[^\n(]*?( \(v odpovedi)', re.M)


# časy v ostatných odpovediach asistenta („v sobotu máme otvorené 7:00 – 12:00, v pracovné dni 7:00 – 16:00“); len pri
# rozvrhu pondelok – piatok + sobota, inak ich build.py nahlási (POZOR) a treba ich upraviť ručne
CAS_ROZSAH = r'\d{1,2}:\d\d – \d{1,2}:\d\d'
ODPOVED_CASY = [(re.compile(r'((?:[Pp]ondelok – piatok|v pracovné dni) )' + CAS_ROZSAH), '1-5'),
                (re.compile(r'((?:[Ss]obota|v sobotu|[Vv] sobotu máme otvorené) )' + CAS_ROZSAH), '6')]


def odpoved_casy(D, a):
    r = {x['dni']: x['cas'] for x in hodiny_riadky(D)}
    if set(r) != {'1-5', '6'}: return a
    for vzor, k in ODPOVED_CASY: a = vzor.sub(lambda m: m.group(1) + r[k], a)
    return a


NOVINKA_CHAT_SKRYTA = 'Táto novinka už nie je v ponuke. Aktuálne novinky: '


def asistent_novinky(D):
    """Odpovede asistenta k novinkám (to isté ako Vykreslenie::asistent_novinky): odpoveď na otázku o cene novinky
    (asistent.id → asistent.odpoved, pri skrytej novinke veta, že už nie je v ponuke) a všeobecná odpoveď „novinky“ zo
    zoznamu viditeľných noviniek (pôvodné novinky slovami z konštánt asistent_novinky, nové názvom)."""
    k = D.get('k') or {}
    url = k.get('domena', '') + 'novinky/index.html'
    odp = {}
    for n in D['novinky']['novinky']:
        a = n.get('asistent')
        if isinstance(a, dict) and isinstance(a.get('id'), str) and isinstance(a.get('odpoved'), str):
            odp[a['id']] = a['odpoved'] if n['viditelna'] else NOVINKA_CHAT_SKRYTA + url
    frazy = k.get('asistent_novinky')
    if isinstance(frazy, dict) and 'domena' in k:
        m = [str(frazy.get(n['id'], n['nazov'])) for n in novinky_viditelne(D)]
        odp['novinky'] = ('Novinky: ' + (m[0] if len(m) == 1 else ', '.join(m[:-1]) + ' a ' + m[-1]) + '. Viac: ' + url) if m else 'Aktuálne novinky nájdete na stránke ' + url
    return odp


def asistent_otazky(D, text):
    z = json.loads(text)
    odp = {i: a for i, t, q, a in caste_odpovede(D)}
    nov = asistent_novinky(D)
    for o in z.get('otazky', []):
        if o.get('id') in odp: o['a'] = odp[o['id']]
        elif o.get('id') in nov: o['a'] = nov[o['id']]
        elif isinstance(o.get('a'), str): o['a'] = odpoved_casy(D, o['a'])
    return json.dumps(z, ensure_ascii=False, indent=1) + ('\n' if text.endswith('\n') else '')


def asistent_znalosti(D, md):
    return ZNALOSTI_HODINY.sub(lambda m: m.group(1) + hodiny_veta(D) + m.group(2), md, count=1)


# vety „Zavolajte nám na … (pondelok – piatok …)“ v okne asistenta (assets/asistent.js, asistent-ukazka.js)
ASISTENT_JS = ('assets/asistent.js', 'assets/asistent-ukazka.js')
JS_HODINY = re.compile(r'(Zavolajte nám na [^(\n]{5,40} \()pondelok[^)\n]*?(\))')


def asistent_js(D, js):
    return JS_HODINY.sub(lambda m: m.group(1) + hodiny_veta(D) + m.group(2), js)


# ---------- oblasti ----------
def vykresli(oid, cesta, D):
    """Obsah oblasti oid v súbore cesta (relatívna cesta od koreňa webu)."""
    if oid == 'hodiny-pata': return sablona('hodiny-pata', {'riadky': hodiny_riadky(D), 'vynimky': vynimky(D)})
    if oid in ('hodiny-kontakt', 'pata-grafika', 'kontakt-tabula', 'uvod-karta', 'uvod-karta-mini', 'sluzby-zlavy'): return sablona(oid, grafika_miesta_vm(D, oid, cesta))
    if oid == 'kontakt-karty': return sablona('kontakt-karty', kontakt_karty_vm(D))
    if oid == 'hodiny-uvod-info': return sablona('hodiny-uvod-info', {'riadky': hodiny_riadky(D)})
    if oid == 'hodiny-uvod': return sablona('hodiny-uvod', {'riadky': hodiny_riadky(D), 'vynimky': vynimky(D)})
    if oid == 'ld-firma': return sablona('ld', {'json': firma_ld(D)})
    if oid == 'faq': return sablona('faq', faq_vm(D))
    if oid == 'faq-ld': return sablona('ld', {'json': faq_ld(D)})
    if oid == 'meta': return sablona('meta', meta_vm(D, cesta))
    if oid == 'zlava-lede': return sablona('lede', {'text': zlava(D)})
    if oid == 'karta-zlavy': return sablona('karta-zlavy', karta_zlavy_vm(zlavy(D))) if zlavy(D) else ''
    if oid == 'doprava-akcie': return sablona('doprava-akcie', doprava_akcie_vm(D, cesta))
    if oid == 'akcie-index':
        return sablona('akcie-index', {'cennik_href': rel(cesta, cennik_aktualny(D)['pdf']), 'cennik_text': cennik_text(D), 'letak_href': rel(cesta, 'letak.html'),
                                       'karty': [karta_akcie(D, a, cesta) for a in viditelne(D)],
                                       'letaky': [{'href': rel(cesta, l['pdf']), 'text': txt(l['text'])} for l in D['cennik']['stare_letaky']]})
    if oid == 'ld-omrvinky' and je_kat_podstranka(cesta): return sablona('ld', {'json': kat_omrvinky_ld(D, cesta)})
    if oid == 'ld-omrvinky' and cesta.startswith('novinky/'):
        n = novinka(D, cesta)
        return sablona('ld', {'json': breadcrumb_ld(D, cesta, [('index.html', 'Úvod'), ('novinky/index.html', 'Novinky'), (cesta, n['nazov'])])})
    if oid == 'ld-omrvinky':
        a = akcia(D, cesta)
        return sablona('ld', {'json': breadcrumb_ld(D, cesta, [('index.html', 'Úvod'), ('akcie/index.html', 'Akcie'), (cesta, a['nazov'])])})
    if oid == 'hlavicka' and cesta.startswith('novinky/'):
        n = novinka(D, cesta)
        foto = hlavicka_foto(D, n.get('hlavicka'), cesta)
        return sablona('hlavicka-novinka', {'nazov': txt(n['nazov']), 'h1': txt(n['seo']['h1']), 'lede': txt(n['popis'] if n['viditelna'] else NOVINKA_SKONCILA),
                                            'foto': foto, 'uvod_href': rel(cesta, 'index.html'), 'novinky_href': rel(cesta, 'novinky/index.html')})
    if oid == 'novinka-obsah': return sablona('novinka-obsah', novinka_obsah_vm(D, cesta))
    if oid == 'novinka-doplnok': return sablona('novinka-doplnok', novinka_doplnok_vm(D, cesta))
    if oid == 'novinky-index': return sablona('novinky-index', {'karty': [karta_novinky(n, cesta) for n in novinky_viditelne(D)]})
    if oid == 'uvod-novinky': return sablona('uvod-novinky', {'karty': [karta_novinky(n, cesta, True) for n in novinky_viditelne(D) if n.get('na_uvode')][:4]})
    if oid == 'novinky-kat': return sablona('novinky-kat', novinky_kat_vm(D, cesta))
    if oid == 'galeria-predajna': return sablona(oid, galeria_vm(D, 'predajna', cesta))
    if oid in ('galeria-letaky', 'galeria-grafika'): return sablona('galeria-grafika', grafika_vm(D, oid[8:], cesta))
    if oid == 'sluzby-kontakt': return sablona('sluzby-kontakt', sluzby_kontakt_vm(D))
    if oid == 'sluzby-lede': return sablona('lede', {'text': txt(D['texty']['sluzby_uvod'])})
    if oid == 'sluzby-polozky': return sablona('sluzby-polozky', sluzby_polozky_vm(D))
    if oid == 'doprava-polozky': return sablona('doprava-polozky', polozky_vm(D, D['texty']['doprava']))
    if oid == 'onas-text': return sablona('odseky', {'odseky': [{'t': txt(x)} for x in D['texty']['onas']]})
    if oid == 'uvod-onas': return sablona('odseky', {'odseky': [{'t': txt(x)} for x in D['texty']['uvod_onas']]})
    if oid == 'uvod-lede': return sablona('lede-uvod', {'text': txt(D['texty']['uvod_lede'])})
    if oid == 'hlavicka':
        a = akcia(D, cesta)
        foto = hlavicka_foto(D, a.get('hlavicka'), cesta)
        lede = 'Táto akcia sa už skončila. Aktuálne akcie nájdete na stránke Akcie.' if not a['viditelna'] else a['karta']
        return sablona('hlavicka-akcia', {'nazov': txt(a['nazov']), 'h1': txt(a['seo']['h1']), 'lede': txt(lede), 'foto': foto,
                                          'uvod_href': rel(cesta, 'index.html'), 'akcie_href': rel(cesta, 'akcie/index.html')})
    if oid == 'akcia-telo': return sablona('akcia-telo', akcia_vm(D, cesta))
    if oid == 'akcie-bocny': return sablona('akcie-bocny', {'ostatne': ostatne(D, cesta)})
    if oid == 'v-akcii': return sablona('v-akcii', v_akcii_vm(D, cesta))
    if oid == 'uvod-akcie':
        ak = [a for a in viditelne(D) if a['stranka'] and a['na_uvode']][:6]
        return sablona('uvod-akcie', {'karty': [karta_akcie(D, a, cesta) for a in ak]})
    if oid == 'uvod-cennik-veta': return sablona('uvod-cennik-veta', {'datum': datum_html(cennik_aktualny(D)['datum'])})
    if oid == 'doprava-cennik-odkaz': return sablona('doprava-cennik-odkaz', {'href': rel(cesta, cennik_aktualny(D)['pdf']), 'text': cennik_text(D)})
    if oid == 'doprava-cennik-veta': return sablona('doprava-cennik-veta', {'datum': datum_html(cennik_aktualny(D)['datum'])})
    if oid == 'letak-lede': return sablona('lede', {'text': txt(f'Cenník akcií z {cennik_aktualny(D)["datum"]} a staršie akciové letáky na stiahnutie.')})
    if oid == 'letak-cennik': return sablona('letak-cennik', {'href': rel(cesta, cennik_aktualny(D)['pdf']), 'text': cennik_text(D, True), 'zlava': zlava(D)})
    if oid == 'kat-lede': return sablona('lede-volitelna', {'text': kat_lede(D, cesta)})
    if oid == 'novinky-lede': return sablona('lede-volitelna', {'text': novinky_lede(D, False)})
    if oid == 'uvod-novinky-lede': return sablona('lede-uvod-volitelna', {'text': novinky_lede(D, True)})
    if oid in ('letak-stare', 'letak-reklama'): return cast_html(D, cesta, oid)
    if oid == 'kat-obr-571': return sablona('kat-obr', kat_obr_vm(D, cesta))
    if oid == 'kontakt-platby': return sablona('kontakt-platby', platby_vm(D))
    # oprava 4, vlna 5: vrch stránok, ďalšie albumy galérie, služby na úvode, Vlastná doprava, fotky na stránkach
    if oid == 'hlava-stranky': return sablona('hlava-stranky', kat_hlava_vm(D, cesta) if je_kat_podstranka(cesta) else hlava_stranky_vm(D, cesta))
    if oid == 'galeria-albumy': return sablona('galeria-albumy', galeria_albumy_vm(D, cesta))
    if oid == 'uvod-sluzby': return sablona('uvod-sluzby', uvod_sluzby_vm(D))
    if oid == 'sluzby-doprava': return sablona('sluzby-doprava', sluzby_doprava_vm(D, cesta))
    if oid in ('kontakt-dvor', 'onas-foto', 'onas-tabula', 'doprava-foto'): return sablona('foto-miesto', foto_miesto_vm(foto_stranky(D, oid), cesta, oid))
    # oprava 4, vlna 6: katalóg výrobkov (strom, obsah stránok, päta, dlaždice) a pás značiek na úvode
    if oid == 'kat-bocny': return sablona('kat-bocny', kat_bocny_vm(D, cesta))
    if oid == 'kat-obsah': return kat_obsah(D, cesta)
    if oid == 'kat-podstranky': return sablona('kat-podstranky', kat_podstranky_vm(D, cesta))
    if oid == 'kat-cta': return sablona('kat-cta', kat_cta_vm(D, cesta))
    if oid == 'kat-dlazdice': return sablona('kat-dlazdice', kat_dlazdice_vm(D, cesta, cesta == 'index.html', cesta != 'index.html'))
    if oid == 'kat-sortiment': return sablona('kat-sortiment', kat_sortiment(D))
    if oid == 'pata-katalog': return sablona('pata-katalog', pata_katalog_vm(D, cesta))
    if oid == 'uvod-znacky': return sablona('uvod-znacky', uvod_znacky_vm(D))
    raise KeyError(f'neznáma oblasť {oid}')


def oblast(oid, obsah):
    return f'<!--s:{oid}-->{obsah}<!--/s:{oid}-->'


def oblasti_v(text):
    """[(id, obsah)] v poradí výskytu."""
    return [(m.group(1), m.group(2)) for m in ZNACKA.finditer(text)]


def prepis(text, cesta, D):
    """Text súboru s oblasťami vykreslenými z dát. Oblasť, ktorá sa od vykreslenia líši len znakmi CR (súbor s koncami
    riadkov CRLF, čítaný bez prevodu), ostáva, ako je; zmenená oblasť dostane konce riadkov súboru. Oblasť, ktorej údaje
    chýbajú (ChybajuUdaje), ostáva tiež, ako je. To isté robí
    Vykreslenie::prepis v PHP (správa na hostingu, kam sa web nahral cez FTP v textovom režime)."""
    n = text.count('\r\n'); crlf = n > 0 and 2 * n > text.count('\n')
    def nahrad(m):
        try: nove = vykresli(m.group(1), cesta, D)
        except ChybajuUdaje: return m.group(0)   # údaje oblasti chýbajú: ostáva, ako je (nikdy prázdny nadpis ani fotka)
        if m.group(2).replace('\r', '') == nove.replace('\r', ''): return m.group(0)
        nove = nove.replace('\r\n', '\n').replace('\n', '\r\n') if crlf else nove
        # osamelý CR na konci oblasti (staršia správa 7c2e3cd6 na webe s CRLF) ostáva aj v zmenenej oblasti: zmena a jej
        # vrátenie dajú stránku do bajtu ako predtým (to isté robí Vykreslenie::prepis v PHP)
        if m.group(2).endswith('\r') and not nove.endswith('\r'): nove += '\r'
        return oblast(m.group(1), nove)
    return ZNACKA.sub(nahrad, text)


def bez_znaciek(text):
    return re.sub(r'<!--/?s:[a-z0-9-]+-->', '', text)
