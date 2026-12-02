#!/usr/bin/env bash
# Návod správy webu pre majiteľa: PDF z navod.html a snímok v snimky/ (README, časť Návod pre majiteľa) a kontrola textu.
# Použitie (v priečinku webu): bash nasadenie/navod-sprava/vyrob-pdf.sh [<výstup.pdf>]
# Predvolený výstup je ../na-stiahnutie/richtarik/navod-sprava.pdf. Ten súbor leží vedľa častí balíka, v žiadnom ZIPe nie je
# (balik-forpsi.sh ho s NAVOD_SPRAVA=<pdf> len skopíruje vedľa častí).
# Kontrola: v texte PDF nesmú byť pomlčky ani zátvorky, mená hostingu, slová o prenose súborov a prvom nastavení, veta
# o „10 minútach“ (živý server neposiela hlavičku kešu), ani technické slová. PDF najviac 6 MB.
set -euo pipefail
D="$(cd "$(dirname "$0")" && pwd)"
OUT="$(realpath -m "${1:-$D/../../../na-stiahnutie/richtarik/navod-sprava.pdf}")"
command -v pdftotext >/dev/null || { echo "CHYBA: chýba pdftotext (balík poppler-utils)"; exit 1; }
NODE_PATH="${NODE_PATH:-$(npm root -g 2>/dev/null || true)}" node "$D/../navod-pdf.cjs" "$D/navod.html" "$OUT"
T="$(pdftotext -layout "$OUT" -)"
zle=0
for vzor in '–' '—' '(' ')' 'Forpsi' 'FTP' 'FileZill' 'webftp' '10 minút' 'kód' 'Kód' 'overovac' 'prvé nastavenie' 'Prvé nastavenie' \
            'PHP' 'IIS' 'CRLF' 'Windows' 'server' 'Server' 'Kontrola servera' 'Skontrolovať server'; do
  if grep -qF -- "$vzor" <<<"$T"; then echo "CHYBA: v texte PDF je „$vzor“:"; grep -nF -- "$vzor" <<<"$T" | head -3; zle=1; fi
done
V=$(stat -c %s "$OUT"); S=$(pdfinfo "$OUT" 2>/dev/null | awk '/^Pages:/ {print $2}')
[ "$V" -le 6291456 ] || { echo "CHYBA: PDF má $V B, najviac 6 MB"; zle=1; }
[ "$zle" = 0 ] || exit 1
echo "návod pre majiteľa: $OUT, $S strán, $(du -h "$OUT" | cut -f1), text bez zakázaných slov"
