#!/usr/bin/env bash
# Testovací nástroj: balík staršej verzie webu a správy z histórie repozitára (git archive), aby sa dalo skúšať, čo sa
# stane, keď sa nová správa nahrá cez staršiu. Nič nenahráva, nič v repozitári nemení.
#   bash sprava/testy/predchodca.sh <commit> <prázdny pracovný priečinok>
# Napr. 1c76a831 (oprava 3, správa b7e620a3), e70c6d21 (oprava 2), 7c2e3cd6 (správa na živom webe pred opravami).
# Do <priečinok>/zdroj rozbalí strom toho commitu, jeho vlastným nasadenie/balik.sh postaví balík do <priečinok>/balik
# a na posledný riadok vypíše cestu k jeho priečinku sprava (<priečinok>/balik/web/sprava). Testy odtiaľ berú starú
# správu (sprava/), jej nástroj odmigruj.php (ak ho ten commit má) a celý starý web (<priečinok>/balik/web).
set -euo pipefail
R="$(cd "$(dirname "$0")/../.." && pwd)"
[ $# -ge 2 ] || { echo "Použitie: bash sprava/testy/predchodca.sh <commit> <pracovný priečinok>" >&2; exit 2; }
C="$1"; mkdir -p "$2"; D="$(cd "$2" && pwd)"
case "$D" in "$R"|"$R"/*) echo "CHYBA: pracovný priečinok nesmie byť v priečinku webu" >&2; exit 2;; esac
KOREN="$(git -C "$R" rev-parse --show-toplevel)"; PRIECINOK="$(basename "$R")"
git -C "$KOREN" cat-file -e "$C^{commit}" 2>/dev/null || { echo "CHYBA: commit $C v repozitári nie je" >&2; exit 2; }
rm -rf "$D/zdroj" "$D/balik"; mkdir -p "$D/zdroj"
git -C "$KOREN" archive --format=tar "$C" "$PRIECINOK" | tar -x -C "$D/zdroj"
Z="$D/zdroj/$PRIECINOK"
REV=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["revizia"])' "$Z/data/verzia.json")
SPRAVA=1 SPRAVA_REVIZIA=$REV bash "$Z/nasadenie/balik.sh" "$Z" "$D/balik" > "$D/balik.log" 2>&1 || { echo "CHYBA: balík commitu $C sa nepostavil (pozri $D/balik.log)" >&2; exit 1; }
[ -f "$D/balik/web/sprava/index.php" ] || { echo "CHYBA: balík commitu $C nemá správu" >&2; exit 1; }
# verzia správy v balíku = číslo commitu (strom mimo repozitára ho sám nezistí; odtlačky súborov sa tým nemenia)
python3 - "$D/balik/web/sprava/jadro/kod.json" "$(git -C "$KOREN" rev-parse --short=8 "$C")" <<'PY'
import json, os, sys
f, c = sys.argv[1:3]
if os.path.exists(f):
    k = json.load(open(f, encoding='utf-8')); k['commit'] = c
    open(f, 'w', encoding='utf-8', newline='\n').write(json.dumps(k, indent=1, sort_keys=True) + '\n')
PY
echo "predchodca $C: zdroj $Z, balík $D/balik/web" >&2
echo "$D/balik/web/sprava"
