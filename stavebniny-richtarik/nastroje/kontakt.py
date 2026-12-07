"""Zmena telefónu alebo e-mailu zo správy webu v repozitári (sprava_import.py): rovnaké podoby ako sprava/jadro/Kontakt.php
(0905 622 223, s nezlomiteľnými medzerami, s &nbsp;, 037/651 17 77, +421…, 421…). Nahradí ich vo všetkých textových
zdrojoch a výstupoch (index.html, zdroj/pages.json, assets/*.js, znalosti asistenta…); build.py potom vyrobí ostatné."""
import os, re

POLIA = ('mobil', 'pevna', 'email', 'majitel', 'ulica', 'mesto', 'ico', 'dic', 'mapa')
PRIPONY = ('.html', '.js', '.json', '.xml', '.txt', '.md', '.webmanifest', '.py', '.css', '.tsv', '.php')
VYNECHAT = {'img', 'pdf', 'subory', '.git', '__pycache__', 'data', 'vendor'}


def podoby(pole, v):
    """Podoby údaja na webe; pri údajoch firmy slovník (nové sa párujú podľa kľúča), ako Kontakt::podoby v PHP."""
    if pole in ('email', 'ulica', 'ico', 'dic'): return [v]
    if pole == 'majitel': return {'plny': v, 'pomlcka': v.replace(' - ', ' – ')}
    if pole == 'mapa': return {'plny': v, 'html': v.replace('&', '&amp;')}
    if pole == 'mesto':
        bez = re.sub(r'^[0-9]{3} ?[0-9]{2} +', '', v, count=1)
        return {'plny': v, 'pomlcka': v.replace(', ', ' – '), 'bez': bez, 'bez_pomlcka': bez.replace(', ', ' – ')}
    p = [v, v.replace(' ', ' '), v.replace(' ', '&nbsp;')]
    lomka = re.sub(r'^(\d+) ', r'\1/', v, count=1)
    if lomka != v: p.append(lomka)
    return p


def pary(stara, nova):
    von = []
    for pole in POLIA:
        if stara.get(pole, '') == nova.get(pole, '') or not stara.get(pole) or not nova.get(pole): continue
        s, n = podoby(pole, stara[pole]), podoby(pole, nova[pole])
        if isinstance(s, dict):
            if pole == 'mesto' and ',' not in s['bez']: s = {k: x for k, x in s.items() if not k.startswith('bez')}   # samotné „Nitra“ nie
            von += [(x, n[k]) for k, x in s.items() if x and x not in [a for a, _ in von]]
        else: von += [(x, n[min(i, len(n) - 1)]) for i, x in enumerate(s)]
        if pole in ('mobil', 'pevna'):
            von += [(stara[pole + '_tel'], nova[pole + '_tel']), (stara[pole + '_tel'].lstrip('+'), nova[pole + '_tel'].lstrip('+'))]
    return sorted(von, key=lambda x: -len(x[0].encode('utf-8')))


def nahrad(t, p):
    for a, b in p: t = t.replace(a, b)
    return t


def nahrad_v_strome(koren, p):
    """Nahradí staré podoby kontaktu vo všetkých textových súboroch pod koreňom; vráti zoznam zmenených."""
    zmenene = []
    for kor, dirs, subory in os.walk(koren):
        dirs[:] = [d for d in dirs if d not in VYNECHAT]
        for f in subory:
            if not f.endswith(PRIPONY): continue
            c = os.path.join(kor, f)
            try: t = open(c, encoding='utf-8').read()
            except UnicodeDecodeError: continue
            n = nahrad(t, p)
            if n != t:
                open(c, 'w', encoding='utf-8').write(n); zmenene.append(os.path.relpath(c, koren))
    return zmenene
