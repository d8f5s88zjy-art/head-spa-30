# zmensi.py [<snimky>]: zmenší súbory snímok návodu bez zmeny obsahu: PNG s paletou 256 farieb, bez rozptylu bodov.
# Rozmery, orez ani obsah sa nemenia. Snímka, ktorá už paletu má, sa preskočí. Spúšťa sa po snimky.cjs:
#   /usr/bin/python3 -I nasadenie/navod-sprava/zmensi.py
import glob, os, sys
from PIL import Image

d = sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(os.path.abspath(__file__)), 'snimky')
pred = po = 0
for f in sorted(glob.glob(os.path.join(d, '*.png'))):
    im = Image.open(f)
    pred += os.path.getsize(f)
    if im.mode != 'P':
        q = im.convert('RGB').quantize(colors=256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE)
        q.save(f + '.tmp', 'PNG', optimize=True)
        os.replace(f + '.tmp', f)
    po += os.path.getsize(f)
print(f'snímky: {pred / 1e6:.1f} MB -> {po / 1e6:.1f} MB')
