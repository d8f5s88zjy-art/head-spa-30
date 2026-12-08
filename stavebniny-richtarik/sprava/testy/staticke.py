#!/usr/bin/env python3
"""Čo na webe ešte nie je v správe: každý viditeľný text a každý obrázok verejných stránok mimo označených oblastí
(<!--s:ID-->…<!--/s:ID-->) musí byť v zozname sprava/testy/staticke.json. Zoznam začína dnešným stavom (všetko, čo
majiteľ v správe zmeniť nevie) a každá etapa opravy 4 z neho odoberie, čo sprístupnila; na konci v ňom ostane len to, čo
ostáva programátorovi (logo a ikony, menu a päta hlavných stránok, uvítanie, prechádzka predajňou).

  python3 -I sprava/testy/staticke.py <koreň webu> [--presne] [--zapis]

<koreň webu>: repozitár (stránky po príprave všetkých vĺn, python3 build.py) alebo kópia balíka po príprave.
Chyba (kód 1): text alebo obrázok mimo oblastí, ktorý v zozname nie je – pribudol statický obsah, alebo stránka prišla
o oblasť. Položky zoznamu, ktoré už statické nie sú, len vypíše počtom; s --presne sú tiež chybou (etapa, ktorá časť
sprístupnila, musí svoje položky zo zoznamu odobrať: --zapis zoznam prepíše podľa webu).
Text = súvislý text medzi značkami v <body> (bez skriptov a štýlov), medzery zjednotené. Obrázok = adresa v <img src>
od koreňa webu. Zoznam: {"texty": {text: stránky}, "obrazky": {obrázok: stránky}}; stránky sú zoznam ciest alebo "*"
(všetky stránky webu).
"""
import json, os, re, sys
from html.parser import HTMLParser

OBL = re.compile(r'<!--s:([a-z0-9-]+)-->(.*?)<!--/s:\1-->', re.S)
VYNECHAT = ('sprava', 'asistent', 'assets', 'subory', 'pdf', 'img', 'zdroj', 'nasadenie', 'data', 'nastroje', '__pycache__', '.git')


class Zber(HTMLParser):
    def __init__(self, cesta):
        super().__init__(convert_charrefs=True)
        self.texty, self.obrazky, self.skip, self.cesta = set(), set(), 0, cesta
    def handle_starttag(self, tag, a):
        if tag in ('script', 'style', 'noscript', 'template'): self.skip += 1
        if tag == 'img' and not self.skip:
            src = dict(a).get('src') or ''
            if src and not re.match(r'(https?:|data:|//)', src): src = os.path.normpath(os.path.join(os.path.dirname(self.cesta), src.split('?')[0])).replace(os.sep, '/')
            if src: self.obrazky.add(src)
    def handle_endtag(self, tag):
        if tag in ('script', 'style', 'noscript', 'template') and self.skip: self.skip -= 1
    def handle_data(self, d):
        t = re.sub(r'\s+', ' ', d).strip()
        if t and not self.skip: self.texty.add(t)


def stranky(koren):
    von = []
    for kor, dirs, subory in os.walk(koren):
        dirs[:] = sorted(d for d in dirs if d not in VYNECHAT and not d.startswith('sprava-data'))
        von += [os.path.relpath(os.path.join(kor, f), koren).replace(os.sep, '/') for f in sorted(subory) if f.endswith('.html')]
    return sorted(von)


def staticke(koren):
    """({text: {stránky}}, {obrázok: {stránky}}, zoznam stránok)"""
    texty, obrazky, zoz = {}, {}, stranky(koren)
    for p in zoz:
        h = open(os.path.join(koren, p), encoding='utf-8', newline='').read().replace('\r', '')
        m = re.search(r'<body[^>]*>(.*)</body>', h, re.S)
        z = Zber(p); z.feed(OBL.sub(' ', m.group(1) if m else h))
        for t in z.texty: texty.setdefault(t, set()).add(p)
        for o in z.obrazky: obrazky.setdefault(o, set()).add(p)
    return texty, obrazky, zoz


def main():
    if len(sys.argv) < 2 or not os.path.isfile(os.path.join(sys.argv[1], 'index.html')): sys.exit(__doc__)
    koren = sys.argv[1]; presne = '--presne' in sys.argv; zapis = '--zapis' in sys.argv
    subor = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'staticke.json')
    texty, obrazky, zoz = staticke(koren)
    vsetky = set(zoz)
    if zapis:
        zbal = lambda d: {k: ('*' if v == vsetky else sorted(v)) for k, v in sorted(d.items())}
        with open(subor, 'w', encoding='utf-8', newline='\n') as f:
            f.write(json.dumps({'texty': zbal(texty), 'obrazky': zbal(obrazky)}, ensure_ascii=False, indent=0, sort_keys=True) + '\n')
        print(f'staticke.json zapísaný: {len(texty)} textov a {len(obrazky)} obrázkov mimo oblastí na {len(zoz)} stránkach')
        return 0
    Z = json.load(open(subor, encoding='utf-8'))
    rozbal = lambda d: {k: (vsetky if v == '*' else set(v)) for k, v in d.items()}
    navyse, zbytocne = [], 0
    for meno, teraz, zoznam in (('text', texty, rozbal(Z['texty'])), ('obrázok', obrazky, rozbal(Z['obrazky']))):
        for k, str_ in sorted(teraz.items()):
            for p in sorted(str_ - zoznam.get(k, set())): navyse.append(f'{meno} mimo oblastí, ktorý nie je v zozname: {p}: {k[:90]}')
        for k, str_ in zoznam.items(): zbytocne += len((str_ & vsetky) - teraz.get(k, set()))
    slov = sum(len(t.split()) * len(s) for t, s in texty.items())
    print(f'statické časti webu: {len(zoz)} stránok, mimo oblastí {len(texty)} rôznych textov ({slov} slov) a {len(obrazky)} obrázkov; mimo zoznamu {len(navyse)}, v zozname navyše {zbytocne}')
    for x in navyse[:20]: print('  ' + x)
    if zbytocne and presne: print('  zoznam má položky, ktoré už statické nie sú: odoberte ich (--zapis)')
    return 1 if navyse or (presne and zbytocne) else 0


if __name__ == '__main__':
    sys.exit(main())
