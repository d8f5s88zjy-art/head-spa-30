#!/usr/bin/env bash
# End-to-end test správy na kópii webu v /dev/shm (nikdy nie na hostingu): balík so správou → kópia → php -S → Playwright.
#   bash sprava/testy/e2e.sh <priečinok snímok> [port, predvolene 9411]
# Beží trikrát (390 × 844 telefón, 1366 × 768 počítač v predajni, 1440 × 900 počítač; VELKOSTI="390 844" len telefón,
# "1280 1024" počítač v predajni so starším monitorom 4:3), zakaždým na čistej kópii. Na konci server ukončí a kópiu zmaže.
# KONCE=crlf: kópia sa pred testom prevedie na konce riadkov CRLF (sprava/testy/crlf.py), ako web nahratý cez FTP v textovom režime.
# START=schema1 (predvolene): kópia je v stave živého webu pred aktualizáciou správy (sprava/testy/odmigruj.php: schéma
#   údajov 1, novinky bez oblasti novinka-obsah); prvé otvorenie správy po prihlásení staré stránky pripraví (oznam na Domove).
# START=oprava3: kópia je web so správou opravy 3 tak, ako ho nechal majiteľ – celý balík commitu 1c76a831
#   (sprava/testy/predchodca.sh; PREDCHODCA=<commit> iný), jeho nástrojom vrátený pred prípravu, potom prvé nastavenie,
#   príprava a úpravy majiteľa starou správou (sprava/testy/stary.mjs; UPRAVY=novinka,faq) a nakoniec nová správa nahratá
#   cez starú presne ako opravný balík: len sprava/ bez semeno/, verzia.json a testy/, na hostingu sa nič nemaže. Na tom
#   beží ten istý scenár (bez prvého nastavenia: účet už je).
# Pred testom: každý skript v sprava/assets sa musí dať prečítať ako ECMAScript 5 (sprava/testy/es5.cjs) a zoznam
#   statických častí webu sprava/testy/staticke.json musí presne sedieť so stránkami repozitára (sprava/testy/staticke.py
#   --presne: nič statické nepribudlo a etapa, ktorá časť sprístupnila, ju zo zoznamu odobrala).
# Po hlavnom scenári: vlny prípravy starých stránok na skúšobných vlnách, pomalý server s jednou vlnou na jedno otvorenie
#   a rozpracovaná zmena medzi vlnami (sprava/testy/vlny.mjs, v tých istých veľkostiach; VLNY=0 vynechá) a počítanie práce majiteľa proti dnešným
#   počtom (sprava/testy/ulohy.mjs a ulohy-dnes.json, pravidlo „nikdy nie horšie než dnes“; ULOHY=0 vynechá); katalóg
#   v správe po príprave vlny 6 (sprava/testy/katalog.mjs; KATALOG=0 vynechá).
set -euo pipefail
R="$(cd "$(dirname "$0")/../.." && pwd)"; SNIMKY="$(mkdir -p "$1" && cd "$1" && pwd)"; PORT="${2:-9411}"; START="${START:-schema1}"
case "$START" in schema1|oprava3) ;; *) echo "CHYBA: START môže byť schema1 alebo oprava3"; exit 2;; esac
T=/dev/shm/rs-sprava-e2e${2:+-$2}; rm -rf "$T"; mkdir -p "$T"   # s vlastným portom vlastná kópia (dva behy naraz)
node --expose-internals "$R/sprava/testy/es5.cjs" "$R/sprava/assets"
python3 -I "$R/sprava/testy/staticke.py" "$R" --presne
python3 "$R/sprava/testy/vstupy.py" "$T/vstupy" > /dev/null
REV=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["revizia"])' "$R/data/verzia.json")
SPRAVA=1 SPRAVA_REVIZIA=$REV bash "$R/nasadenie/balik.sh" "$R" "$T/balik" > "$T/balik.log"
if [ "$START" = oprava3 ]; then bash "$R/sprava/testy/predchodca.sh" "${PREDCHODCA:-1c76a831}" "$T/predchodca" > /dev/null; fi
URL="http://127.0.0.1:$PORT/"
server() { (cd "$T/host/www" && PHP_CLI_SERVER_WORKERS=4 php -d upload_max_filesize=32M -d post_max_size=34M -d memory_limit=256M -S 127.0.0.1:$PORT -t "$T/host/www" "$R/sprava/testy/router.php" > "$T/server-$1.log" 2>&1 & echo $! > "$T/server.pid"); sleep 1; }
stop() { kill "$(cat "$T/server.pid")" 2>/dev/null || true; pkill -f "php .* -S 127.0.0.1:$PORT" 2>/dev/null || true; sleep 0.5; }
crlf() { if [ "${KONCE:-}" = crlf ]; then python3 -I "$R/sprava/testy/crlf.py" "$T/host/www" > /dev/null; fi; }
# čistá kópia v stave START; pri oprava3 ostane heslo účtu Mário v $T/host/heslo.txt
kopia() {
  rm -rf "$T/host"; mkdir -p "$T/host"
  if [ "$START" = oprava3 ]; then
    cp -r "$T/predchodca/balik/web" "$T/host/www"
    php "$T/predchodca/zdroj/$(basename "$R")/sprava/testy/odmigruj.php" "$T/host/www" > /dev/null
    crlf
    server stary
    node "$R/sprava/testy/stary.mjs" "$URL" "$T/host/sprava-data" "$T/vstupy" "$T/host/heslo.txt" "${UPRAVY-novinka,faq}"
    stop
    # nová správa cez starú ako opravný balík (FileZilla, prenos Binárny, cez existujúci priečinok): nič sa nemaže
    (cd "$T/balik/web" && tar -cf - --exclude=sprava/semeno --exclude=sprava/verzia.json --exclude=sprava/testy sprava) | tar -xf - -C "$T/host/www"
  else
    cp -r "$T/balik/web" "$T/host/www"
    # živý web pred aktualizáciou správy: stránky noviniek bez oblasti novinka-obsah, údaje schémy 1 (príprava po prihlásení)
    php "$R/sprava/testy/odmigruj.php" "$T/host/www" > /dev/null
    crlf
  fi
}
VYSLEDOK=0
if [ -n "${VELKOSTI:-}" ]; then SIRKY=("$VELKOSTI"); else SIRKY=("390 844" "1366 768" "1440 900"); fi
for V in "${SIRKY[@]}"; do [[ "$V" =~ ^[0-9]+\ [0-9]+$ ]] || { echo "CHYBA: VELKOSTI má tvar \"šírka výška\", napr. \"1280 1024\""; exit 2; }; done
for V in "${SIRKY[@]}"; do
  set -- $V
  kopia
  server "$1"
  START=$START HESLO_SUBOR="$T/host/heslo.txt" node "$R/sprava/testy/e2e.mjs" "$URL" "$T/host/sprava-data" "$T/vstupy" "$1" "$2" "$SNIMKY" || VYSLEDOK=1
  stop
done
# vlny prípravy starých stránok (vlna 5 a skúšobné vlny 6 a 7): web pred aktualizáciou správy, server si test spúšťa sám
if [ "${VLNY:-1}" = 1 ]; then
  for V in "${SIRKY[@]}"; do
    set -- $V
    rm -rf "$T/host"; mkdir -p "$T/host"; cp -r "$T/balik/web" "$T/host/www"
    php "$R/sprava/testy/odmigruj.php" "$T/host/www" > /dev/null
    crlf
    node "$R/sprava/testy/vlny.mjs" "$T/host/www" "$T/host/sprava-data" "$PORT" "$1" "$2" "$SNIMKY" || VYSLEDOK=1
    pkill -f "php .* -S 127.0.0.1:$PORT" 2>/dev/null || true; sleep 0.5
  done
fi
# katalóg v správe (oprava 4, etapa 4a; sprava/testy/katalog.mjs; KATALOG=0 vynechá): po príprave vlny 6, v tých istých veľkostiach
if [ "${KATALOG:-1}" = 1 ]; then
  for V in "${SIRKY[@]}"; do
    set -- $V
    kopia
    server "katalog-$1"
    if [ "$START" != oprava3 ]; then node "$R/sprava/testy/stary.mjs" "$URL" "$T/host/sprava-data" "$T/vstupy" "$T/host/heslo.txt" > /dev/null; fi
    node "$R/sprava/testy/katalog.mjs" "$URL" "$T/host/heslo.txt" "$T/vstupy" "$1" "$2" "$SNIMKY" || VYSLEDOK=1
    stop
  done
fi
# práca majiteľa v 11 úlohách proti dnešným počtom (U8): telefón aj počítač v predajni
if [ "${ULOHY:-1}" = 1 ]; then
  for Z in telefon pc; do
    kopia
    server "ulohy-$Z"
    if [ "$START" != oprava3 ]; then node "$R/sprava/testy/stary.mjs" "$URL" "$T/host/sprava-data" "$T/vstupy" "$T/host/heslo.txt" > /dev/null; fi
    node "$R/sprava/testy/ulohy.mjs" "$URL" "$T/host/heslo.txt" "$T/vstupy" "$Z" "$SNIMKY/ulohy-$Z.json" "$R/sprava/testy/ulohy-dnes.json" || VYSLEDOK=1
    stop
  done
fi
rm -rf "$T"
exit $VYSLEDOK
