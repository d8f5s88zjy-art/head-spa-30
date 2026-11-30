#!/usr/bin/env python3
"""Prevedie textové súbory v KÓPII balíka na konce riadkov CRLF tak, ako to urobí prenos FTP v textovom režime (takto
je nahratý živý web: .html, .php, .css, .js, .txt, .xml a súbory s bodkou na začiatku majú CRLF). Testy správy sa púšťajú
na kópii s LF aj na kópii prevedenej týmto nástrojom (README, časť Správa webu).
  python3 -I sprava/testy/crlf.py <kópia balíka> [json]     s „json“ aj .json, .webmanifest, .config a .ini
"""
import os, sys
if len(sys.argv) < 2 or not os.path.isfile(os.path.join(sys.argv[1], 'sprava', 'kostry', 'akcia.html')) or os.path.exists(os.path.join(sys.argv[1], 'build.py')):
    sys.exit('Zadajte kópiu balíka so správou (nie repozitár).')
PRIPONY = set('asp bat c cgi conf css htm html inc java js md5 php phtml pl py sh shtml sql svg txt xhtml xml'.split())
if len(sys.argv) > 2 and sys.argv[2] == 'json': PRIPONY |= {'json', 'webmanifest', 'config', 'ini'}
n = 0
for kor, _, subory in os.walk(sys.argv[1]):
    for f in subory:
        p = os.path.join(kor, f)
        pripona = f.rsplit('.', 1)[1].lower() if '.' in f[1:] else ''
        if not (pripona in PRIPONY or f.startswith('.') or pripona == ''): continue
        b = open(p, 'rb').read()
        if b'\0' in b[:4096]: continue   # binárny súbor
        c = b.replace(b'\r\n', b'\n').replace(b'\n', b'\r\n')
        if c != b:
            open(p, 'wb').write(c); n += 1
print('prevedených súborov:', n)
