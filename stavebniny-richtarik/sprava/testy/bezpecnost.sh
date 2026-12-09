#!/usr/bin/env bash
# Útoky na správu cez HTTP (zoznam 7.2 vo VYBER.md) na KÓPII webu v /dev/shm, nikdy nie na hostingu.
#   bash sprava/testy/bezpecnost.sh [port, predvolene 9412]
# Každý útok musí zlyhať. Na konci server ukončí a kópiu zmaže.
set -uo pipefail
R="$(cd "$(dirname "$0")/../.." && pwd)"; PORT="${1:-9412}"; B="http://127.0.0.1:$PORT"
T=/dev/shm/rs-sprava-bez; rm -rf "$T"; mkdir -p "$T"
python3 "$R/sprava/testy/vstupy.py" "$T/vstupy" > /dev/null
REV=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["revizia"])' "$R/data/verzia.json")
SPRAVA=1 SPRAVA_REVIZIA=$REV bash "$R/nasadenie/balik.sh" "$R" "$T/balik" > /dev/null
mkdir -p "$T/host"; cp -r "$T/balik/web" "$T/host/www"
# živý web pred aktualizáciou správy: stránky noviniek bez oblasti novinka-obsah, údaje schémy 1 (príprava ešte nebežala)
php "$R/sprava/testy/odmigruj.php" "$T/host/www" > /dev/null
start() { (cd "$T/host/www" && PHP_CLI_SERVER_WORKERS=4 env ${1:-} php -d upload_max_filesize=32M -d post_max_size=34M -S 127.0.0.1:$PORT -t "$T/host/www" "$R/sprava/testy/router.php" > "$T/server.log" 2>&1 &); sleep 1; }
stop() { pkill -f "php .* -S 127.0.0.1:$PORT" > /dev/null 2>&1; wait 2>/dev/null; sleep 0.5; }
OK=0; ZLE=0
# grep číta celú odpoveď (nie grep -q): pri dlhej stránke grep -q skončí skôr, curl dostane SIGPIPE a pipefail z toho urobí
# chybu, hoci odpoveď je správna (stránka Texty, 17. 11. 2026)
t() { if [ "$2" = "1" ]; then OK=$((OK+1)); echo "  ok   $1"; else ZLE=$((ZLE+1)); echo "  ZLE  $1 ${3:-}"; fi; }
kod() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
C="$T/c.txt"; C2="$T/c2.txt"
# kontrolné pole formulára (_t): predvolene z Viac (formulár Odhlásiť; Domov nemusí mať žiadny formulár), bez účtu alebo
# neprihlásený z prvého nastavenia alebo prihlásenia
tok() { curl -s -b "$1" -c "$1" "$B/sprava/index.php${2:-?s=viac}" | grep -o 'name="_t" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
start

echo "1. bez prihlásenia"
P=$(curl -s $B/sprava/); t "Domov bez účtu = prvé nastavenie, žiadny formulár hesla" "$(echo "$P" | grep -q '<h1>Prvé nastavenie</h1>' && ! echo "$P" | grep -q 'name="heslo"' && echo 1)"
t "zverejnenie bez prihlásenia a bez tokenu → 403" "$([ "$(kod -d 'a=zverejnit' $B/sprava/index.php)" = 403 ] && echo 1)"
echo "2. prvý kód"
T1=$(tok "$C"); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=prvy-kod" "$B/sprava/index.php"
KOD=$(grep -o 'Kód: [A-Z0-9-]*' "$T/host/sprava-data/PRVY-KOD.txt" | cut -c6-)
t "kód je len v súbore v priečinku údajov mimo webu" "$([ -n "$KOD" ] && ! grep -rqs "$KOD" "$T/host/www" && echo 1)"
t "súbor s kódom z webu nedostupný" "$([ "$(kod $B/../sprava-data/PRVY-KOD.txt)" != 200 ] && [ "$(kod "$B/sprava-data/PRVY-KOD.txt")" != 200 ] && echo 1)"
for i in 1 2 3 4 5 6; do T1=$(tok "$C"); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=prvy-over&kod=AAAA-BBBB-CCCC-DDD$i" "$B/sprava/index.php"; done
T1=$(tok "$C"); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=prvy-over&kod=$KOD" "$B/sprava/index.php"
t "po 6 zlých pokusoch neplatí ani správny kód" "$(curl -s -b "$C" $B/sprava/ | grep -q 'name="heslo2"' || echo 1)"
T1=$(tok "$C"); t "nový kód hneď znova nevznikne" "$(curl -s -L -b "$C" -c "$C" -d "_t=$T1&a=prvy-kod" "$B/sprava/index.php" | grep -q 'najskôr o' && echo 1)"
# odomknutie pre ďalšie testy (len v teste: zmazanie stavu kódu cez súbor, ako by to urobil majiteľ cez FTP)
python3 -c "import json,sys; p=sys.argv[1]; d=json.load(open(p)); d.pop('kod',None); json.dump(d,open(p,'w'))" "$T/host/sprava-data/nastavenie.json"
T1=$(tok "$C"); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=prvy-kod" "$B/sprava/index.php"
KOD=$(grep -o 'Kód: [A-Z0-9-]*' "$T/host/sprava-data/PRVY-KOD.txt" | cut -c6-)
T1=$(tok "$C"); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=prvy-over&kod=$KOD" "$B/sprava/index.php"
schema() { python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get("schema"))' "$T/host/sprava-data/data/verzia.json"; }
zaloh() { ls "$T/host/sprava-data/zalohy" 2>/dev/null | wc -l; }
t "neprihlásené požiadavky nespustia prípravu starých stránok (schéma 1, žiadna záloha)" "$([ "$(schema)" = 1 ] && [ "$(zaloh)" = 0 ] && echo 1)"
HESLO="tri-slova-$RANDOM-$RANDOM"
T1=$(tok "$C"); curl -s -b "$C" -c "$C" -o /dev/null --data-urlencode "meno=Mário" --data-urlencode "heslo=$HESLO" --data-urlencode "heslo2=$HESLO" -d "_t=$T1&a=prvy-ucet" "$B/sprava/index.php"
t "účet vytvorený po správnom kóde" "$(curl -s -b "$C" $B/sprava/ | grep -q 'data-caka="0"' && echo 1)"
t "prvé otvorenie správy po prihlásení pripraví staré stránky (schéma 2, záznam v Histórii za každú vlnu: 4, 5 a 6)" "$([ "$(schema)" = 2 ] && [ "$(zaloh)" = 3 ] && echo 1)"
echo "5. CSRF a 6. relácia"
t "POST bez tokenu → 403" "$([ "$(kod -b "$C" -d 'a=zahodit' $B/sprava/index.php)" = 403 ] && echo 1)"
t "príprava starých stránok (migracia-znova) bez tokenu → 403" "$([ "$(kod -b "$C" -d 'a=migracia-znova' $B/sprava/index.php)" = 403 ] && echo 1)"
T1=$(tok "$C"); t "POST s cudzím Origin → 403" "$([ "$(kod -b "$C" -H 'Origin: https://zly.example' -d "_t=$T1&a=zahodit" $B/sprava/index.php)" = 403 ] && echo 1)"
t "POST z cudzej stránky (Sec-Fetch-Site: cross-site) → 403" "$([ "$(kod -b "$C" -H 'Sec-Fetch-Site: cross-site' -d "_t=$T1&a=zahodit" $B/sprava/index.php)" = 403 ] && echo 1)"
t "zmena cez GET nič nerobí (odhlásenie)" "$(curl -s -b "$C" "$B/sprava/index.php?a=odhlasit&s=domov" > /dev/null; curl -s -b "$C" $B/sprava/ | grep -q 'data-caka="0"' && echo 1)"
t "podsunutá relácia sa neprijme (strict mode)" "$(curl -s -c "$C2" -b 'rs_sprava=podsunuta1234567890podsunuta1234567890ab' $B/sprava/ > /dev/null; grep -q podsunuta "$C2" && echo 0 || echo 1)"
echo "3. hrubá sila hesla"
for i in 1 2 3 4 5 6; do T2=$(tok "$C2"); curl -s -b "$C2" -c "$C2" -o /dev/null -d "_t=$T2&a=prihlasit&meno=Mário&heslo=zle$i" "$B/sprava/index.php"; done
T2=$(tok "$C2"); t "po 6 zlých heslách aj správne zablokované na 15 min" "$(curl -s -L -b "$C2" -c "$C2" --data-urlencode "heslo=$HESLO" -d "_t=$T2&a=prihlasit&meno=Mário" "$B/sprava/index.php" | grep -q 'Príliš veľa nesprávnych pokusov' && echo 1)"
echo "8. XSS"
T1=$(tok "$C" '?s=akcia&id=nova')
curl -s -L -b "$C" -c "$C" -o "$T/xss.html" -d "_t=$T1&a=akcia&id=nova&verzia=0&stitok=Akciová cena" --data-urlencode 'nazov=Test <script>alert(1)</script>' --data-urlencode 'karta=Text akcie s "><img src=x onerror=alert(1)> a dlhším textom na kartu akcie.' "$B/sprava/index.php?s=akcia&id=nova"
t "značky v názve odmietnuté vetou" "$(grep -q 'nepoužívajte znaky' "$T/xss.html" && echo 1)"
echo "8b. nové úkony (novinky, galéria, texty, kontakt)"
T1=$(tok "$C" '?s=novinka&id=nova')
t "novinka: značky v názve odmietnuté" "$(curl -s -L -b "$C" -c "$C" -d "_t=$T1&a=novinka&id=nova&verzia=0" --data-urlencode 'nazov=Novinka <img src=x onerror=alert(1)>' --data-urlencode 'popis=Popis novinky dostatočne dlhý na kontrolu dĺžky textu.' --data-urlencode 'text=Odsek.' "$B/sprava/index.php?s=novinka&id=nova" | grep -q 'nepoužívajte znaky' && echo 1)"
T1=$(tok "$C" '?s=galeria')
t "galéria: album mimo zoznamu odmietnutý" "$(curl -s -L -b "$C" -c "$C" -d "_t=$T1&a=galeria-popis&album=../../sprava-data&foto=x" --data-urlencode 'popis=Skúšobný popis fotky' "$B/sprava/index.php?s=galeria" | grep -q 'Album neexistuje' && echo 1)"
T1=$(tok "$C" '?s=texty')
t "texty: šablónové značky {{ }} odmietnuté" "$(curl -s -L -b "$C" -c "$C" -d "_t=$T1&a=texty" --data-urlencode 'uvod_lede={{#x}}Veta na úvode, ktorá je dosť dlhá na kontrolu{{/x}}' "$B/sprava/index.php?s=texty" | grep 'nepoužívajte znaky' > /dev/null && echo 1)"
F0=$(sha256sum "$T/host/sprava-data/data/firma.json" | cut -c1-64)
C3="$T/c3.txt"; T3=$(tok "$C3")
curl -s -b "$C3" -c "$C3" -o /dev/null -d "_t=$T3&a=kontakt&mobil=0911000000&pevna=037%20651%2017%2077&email=zly@example.com" "$B/sprava/index.php"
Z0=$(zaloh); curl -s -L -b "$C3" -c "$C3" -o "$T/mig.html" -d "_t=$T3&a=migracia-znova" "$B/sprava/index.php"
t "príprava starých stránok bez prihlásenia (s platným tokenom): prihlasovacia stránka, nič sa nespustí" "$(grep -q 'name="heslo"' "$T/mig.html" && [ "$(zaloh)" = "$Z0" ] && [ "$(schema)" = 2 ] && echo 1)"
t "kontakt bez prihlásenia (s platným tokenom) nič nezmení" "$([ "$(sha256sum "$T/host/sprava-data/data/firma.json" | cut -c1-64)" = "$F0" ] && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
echo "8c. obsah novinky v blokoch (bloky, stará cena v textoch)"
for a in blok-ulozit blok-pridat blok-zmazat blok-vyssie blok-nizsie novinka-nahradit-cenu; do
  t "$a bez tokenu → 403" "$([ "$(kod -b "$C" -d "a=$a&id=dekoracne-kamene&b=000000&typ=cennik" $B/sprava/index.php)" = 403 ] && echo 1)"
  curl -s -L -b "$C3" -c "$C3" -o "$T/anon.html" -d "_t=$T3&a=$a&id=dekoracne-kamene&b=000000&typ=cennik&verzia=1&_cely=1" "$B/sprava/index.php"
  t "$a bez prihlásenia (s platným tokenom): prihlasovacia stránka, nič sa neuloží" "$(grep -q 'name="heslo"' "$T/anon.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
done
NOV=$(curl -s -b "$C" -c "$C" "$B/sprava/index.php?s=novinka&id=dekoracne-kamene")
BK=$(echo "$NOV" | grep -o 's=blok&amp;id=dekoracne-kamene&amp;b=[0-9a-f]\{6\}' | head -1 | grep -o '[0-9a-f]\{6\}$')
VK=$(curl -s -b "$C" -c "$C" "$B/sprava/index.php?s=blok&id=dekoracne-kamene&b=$BK" | grep -o 'name="verzia" value="[0-9]*"' | head -1 | grep -o '[0-9]*')
T1=$(tok "$C" "?s=blok&id=dekoracne-kamene&b=$BK")
blok() { curl -s -L -b "$C" -c "$C" -o "$T/blok.html" -d "_t=$T1&a=blok-ulozit&_cely=1" "$@" "$B/sprava/index.php"; }
blok -d "id=dekoracne-kamene&b=zzzzzz&verzia=$VK" --data-urlencode 'poradie[]=r0' --data-urlencode 'r[r0][nazov]=Kameň' --data-urlencode 'r[r0][cena]=1 €'
t "podsunuté id bloku odmietnuté, nič sa neuložilo" "$([ -n "$BK" ] && [ -n "$VK" ] && grep -q 'neexistuje' "$T/blok.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
blok -d "id=dekoracne-kamene&b=$BK&verzia=$VK" --data-urlencode 'poradie[]=../../x' --data-urlencode 'r[../../x][nazov]=Cudzí riadok' --data-urlencode 'r[../../x][cena]=1 €'
t "kľúč riadka s cestou sa vynechá (cenník bez riadkov sa neuloží)" "$(grep -q 'aspoň jeden riadok' "$T/blok.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
blok -d "id=dekoracne-kamene&b=$BK&verzia=$VK" --data-urlencode 'poradie[]=r0' --data-urlencode 'r[r0][nazov]=Kameň <script>alert(1)</script>' --data-urlencode 'r[r0][cena]=1 €'
t "značky v riadku cenníka odmietnuté vetou" "$(grep -q 'nepoužívajte znaky' "$T/blok.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
blok -d "id=dekoracne-kamene&b=$BK&verzia=$VK" --data-urlencode 'poradie[]=r0' --data-urlencode 'r[r0][nazov]=Kameň " onmouseover=alert(1) x="' --data-urlencode 'r[r0][pozn]=**tučné** & iné' --data-urlencode 'r[r0][cena]=1 €' --data-urlencode 'r[r0][src]=../../sprava-data/ucty.json'
curl -s -b "$C" -c "$C" -o /dev/null "$B/sprava/index.php?s=nahlad"
curl -s -b "$C" -o "$T/nahlad-k.html" "$B/sprava/index.php?s=stranka&p=novinky/dekoracne-kamene.html"
t "úvodzovky v texte bloku escapované, ** ako <strong>, & ako &amp;" "$(grep -q 'Kameň &quot; onmouseover=alert(1) x=&quot;' "$T/nahlad-k.html" && ! grep -q '" onmouseover' "$T/nahlad-k.html" && grep -q '<strong>tučné</strong> &amp; iné' "$T/nahlad-k.html" && echo 1)"
t "pole src vo formulári cenníka sa do údajov nedostane" "$([ -f "$T/host/sprava-data/koncept/navrh.json" ] && ! grep -q 'ucty.json' "$T/host/sprava-data/koncept/navrh.json" && echo 1)"
T1=$(tok "$C" '?s=nahlad'); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=zahodit" "$B/sprava/index.php"
NOVG=$(curl -s -b "$C" -c "$C" "$B/sprava/index.php?s=novinka&id=garaze-zahradne-domceky")
BF=$(echo "$NOVG" | grep -o 'b=[0-9a-f]\{6\}">\(<img[^>]*>\|<span[^>]*>[^<]*</span>\)<span class="txt"><b>Fotky</b>' | head -1 | grep -o 'b=[0-9a-f]\{6\}' | cut -c3-)
VG=$(curl -s -b "$C" -c "$C" "$B/sprava/index.php?s=blok&id=garaze-zahradne-domceky&b=$BF" | grep -o 'name="verzia" value="[0-9]*"' | head -1 | grep -o '[0-9]*')
SRC0=$(python3 -c 'import json,sys; d=json.load(open(sys.argv[1])); n=[x for x in d["novinky"] if x["id"]=="garaze-zahradne-domceky"][0]; print([b for b in n["bloky"] if b["typ"]=="fotky"][0]["fotky"][0]["src"])' "$T/host/sprava-data/data/novinky.json")
T1=$(tok "$C" "?s=blok&id=garaze-zahradne-domceky&b=$BF")
curl -s -L -b "$C" -c "$C" -o "$T/blok.html" -d "_t=$T1&a=blok-ulozit&_cely=1&id=garaze-zahradne-domceky&b=$BF&verzia=$VG" --data-urlencode 'poradie[]=r0' --data-urlencode 'f[r0][popis]=Nový popis' \
  --data-urlencode 'f[r0][src]=../../sprava-data/ucty.json' --data-urlencode 'f[r0][velka]=index.php' --data-urlencode 'f[r0][subor]=../index.php' --data-urlencode 'f[r0][zdroj]=sprava' "$B/sprava/index.php"
SRC1=$(python3 -c 'import json,sys; d=json.load(open(sys.argv[1]))["data"]; n=[x for x in d["novinky"]["novinky"] if x["id"]=="garaze-zahradne-domceky"][0]; f=[b for b in n["bloky"] if b["typ"]=="fotky"][0]["fotky"][0]; print(f["src"], f.get("zdroj","-"), f.get("popis",""))' "$T/host/sprava-data/koncept/navrh.json" 2>/dev/null)
t "fotky: cesty a zdroj z formulára sa ignorujú, uloží sa len popis" "$([ -n "$BF" ] && [ "$SRC1" = "$SRC0 - Nový popis" ] && ! grep -q 'ucty.json\|index.php' "$T/host/sprava-data/koncept/navrh.json" && echo 1)" "$SRC1"
T1=$(tok "$C" '?s=nahlad'); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=zahodit" "$B/sprava/index.php"
t "po skúškach nič rozpracované" "$([ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
echo "8d. fáza 2: časté otázky, zľavy, doprava pri akciách, karta akcie, súlad textov"
for a in otazka otazka-zmazat otazka-vyssie otazka-nizsie tema tema-vyssie tema-nizsie zlavy doprava-akcie nahradit-suvis; do
  t "$a bez tokenu → 403" "$([ "$(kod -b "$C" -d "a=$a&id=cena-cement&tema=kontakt" $B/sprava/index.php)" = 403 ] && echo 1)"
  curl -s -L -b "$C3" -c "$C3" -o "$T/anon.html" -d "_t=$T3&a=$a&id=cena-cement&tema=kontakt&hotovost=9&karta=1&veta=Veta%20o%20zľavách%20dosť%20dlhá%20na%20kontrolu." "$B/sprava/index.php"
  t "$a bez prihlásenia (s platným tokenom): prihlasovacia stránka, nič sa neuloží" "$(grep -q 'name="heslo"' "$T/anon.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
done
T1=$(tok "$C" '?s=otazka&id=cena-cement')
q() { curl -s -L -b "$C" -c "$C" -o "$T/q.html" -d "_t=$T1" "$@" "$B/sprava/index.php"; }
q -d "a=otazka&id=../../sprava-data/ucty&tema=kontakt" --data-urlencode 'otazka=Podsunutá otázka?' --data-urlencode 'odpoved=Odpoveď dosť dlhá na kontrolu dĺžky.'
t "otázka: podsunuté id odmietnuté, nič sa neuložilo" "$(grep -q 'neexistuje' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
q -d "a=otazka&id=nova&tema=kontakt" --data-urlencode 'otazka=Otázka <script>alert(1)</script>?' --data-urlencode 'odpoved=Odpoveď dosť dlhá na kontrolu dĺžky.'
t "otázka: značky v texte odmietnuté vetou" "$(grep -q 'nepoužívajte znaky' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
q -d "a=otazka&id=nova&tema=kontakt" --data-urlencode 'otazka=Otázka {{#x}}?' --data-urlencode 'odpoved=Odpoveď {hodiny_veta} dosť dlhá na kontrolu.'
t "otázka: šablónové značky a premenné v zložených zátvorkách odmietnuté" "$(grep -q 'nepoužívajte znaky' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
q -d "a=otazka&id=nova&tema=kontakt" --data-urlencode 'otazka=Otázka " onmouseover=alert(1) x="?' --data-urlencode 'odpoved=Odpoveď & „úvodzovky“ a [telefón] dosť dlhá.'
curl -s -b "$C" -c "$C" -o /dev/null "$B/sprava/index.php?s=nahlad"
curl -s -b "$C" -o "$T/nahlad-q.html" "$B/sprava/index.php?s=stranka&p=caste-otazky.html"
t "otázka: úvodzovky escapované (na stránke aj v údajoch pre Google), [telefón] je číslo s odkazom" "$(grep -q 'Otázka &quot; onmouseover=alert(1) x=&quot;?' "$T/nahlad-q.html" && ! grep -q 'Otázka " onmouseover' "$T/nahlad-q.html" && grep -q 'Otázka \\" onmouseover' "$T/nahlad-q.html" && grep -qP 'Odpoveď &amp; „úvodzovky“ a(?: |\xc2\xa0)<a href="tel:' "$T/nahlad-q.html" && echo 1)"
T1=$(tok "$C" '?s=nahlad'); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=zahodit" "$B/sprava/index.php"
T1=$(tok "$C" '?s=cennik')
q -d "a=zlavy&karta=3,3&firmy_nadpis=Špeciálne%20zľavy" --data-urlencode 'hotovost=<script>' --data-urlencode 'veta=Zľava z cien so zákazníckou kartou dosť dlhá.'
t "zľavy: percento so značkami odmietnuté" "$(grep -q 'Zľavu napíšte ako číslo' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
T1=$(tok "$C" '?s=doprava')
q -d "a=doprava-akcie" --data-urlencode 'poradie_c[]=r0' --data-urlencode 'c[r0][nazov]=Tovar' --data-urlencode 'c[r0][text]=doprava zdarma až na stavbu.' --data-urlencode 'c[r0][odkaz]=katalog:../../sprava-data/ucty.json' --data-urlencode 'dalsie_uvod=Pri ďalších akciách zo stránky [Akcie]:'
t "doprava: odkaz mimo zoznamu odmietnutý" "$(grep -q 'kam vedie odkaz' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
q -d "a=doprava-akcie" --data-urlencode 'poradie_c[]=../x' --data-urlencode 'c[../x][nazov]=Cudzí riadok' --data-urlencode 'c[../x][text]=cudzí text dosť dlhý' --data-urlencode 'c[../x][odkaz]=' --data-urlencode 'dalsie_uvod=Pri ďalších akciách zo stránky [Akcie]:'
t "doprava: kľúč riadka s cestou sa vynechá (do údajov sa nedostane)" "$(! grep -q 'Cudzí riadok' "$T/host/sprava-data/koncept/navrh.json" 2>/dev/null && echo 1)"
T1=$(tok "$C" '?s=nahlad'); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=zahodit" "$B/sprava/index.php"
VD=$(curl -s -b "$C" -c "$C" "$B/sprava/index.php?s=akcia&id=dlazby" | grep -o 'name="verzia" value="[0-9]*"' | head -1 | grep -o '[0-9]*')
T1=$(tok "$C" '?s=akcia&id=dlazby')
q -d "a=akcia&id=dlazby&verzia=$VD&stitok=Akciová cena" --data-urlencode 'nazov=Dlažba City Stone Design' --data-urlencode 'karta=Zľava 15 – 30 % z cenníkových cien.' --data-urlencode 'odkaz_ciel=../../sprava-data/ucty.json' --data-urlencode 'odkaz_text=Katalóg'
t "karta akcie: odkaz mimo katalógu a noviniek odmietnutý" "$([ -n "$VD" ] && grep -q 'Vyberte, kam vedie karta' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
t "po skúškach fázy 2 nič rozpracované" "$([ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
echo "8e. fáza 2e až 2g: vety v katalógu, časti stránok, Kontakt a firma, texty pre Google"
t "stranky.json založený správou (semeno ho nemá), mimo webu" "$([ -f "$T/host/sprava-data/data/stranky.json" ] && [ ! -f "$T/host/www/sprava/semeno/stranky.json" ] && [ "$(kod $B/data/stranky.json)" != 200 ] && echo 1)"
for a in katalog-lede google cast-letaky; do
  t "$a bez tokenu → 403" "$([ "$(kod -b "$C" -d "a=$a&cast=letak--letak-stare&p=index.html" $B/sprava/index.php)" = 403 ] && echo 1)"
  curl -s -L -b "$C3" -c "$C3" -o "$T/anon.html" -d "_t=$T3&a=$a&cast=letak--letak-stare&zap=0&verzia=0&p=index.html&titulok=Titulok&popis=Popis" "$B/sprava/index.php"
  t "$a bez prihlásenia (s platným tokenom): prihlasovacia stránka, nič sa neuloží" "$(grep -q 'name="heslo"' "$T/anon.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
done
for a in blok-ulozit blok-pridat blok-zmazat blok-vyssie blok-nizsie; do
  t "$a v časti stránky bez tokenu → 403" "$([ "$(kod -b "$C" -d "a=$a&cast=letak--letak-reklama&b=abcdef" $B/sprava/index.php)" = 403 ] && echo 1)"
done
# po vlne 6 je veta pod nadpisom v údajoch katalógu: starší formulár Viet v katalógu nič neuloží a povie, kde ju zmeniť
T1=$(tok "$C")
q -d "a=katalog-lede" --data-urlencode 'l[0]=Dlažby <script>alert(1)</script>'
t "vety v katalógu po vlne 6: starší formulár nič neuloží a povie, kde vetu zmeniť" "$(grep -q 'Vetu pod nadpisom teraz zmeníte na stránke katalógu' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
q -d "a=katalog-lede" --data-urlencode 'l[../../x]=Podsunutá veta' --data-urlencode 'l[99]=Iná podsunutá veta'
t "vety v katalógu: podsunutý kľúč sa do údajov nedostane" "$(! grep -qs 'Podsunutá' "$T/host/sprava-data/koncept/navrh.json" && echo 1)"
T1=$(tok "$C" '?s=cast&cast=letak--letak-reklama')
q -d "a=blok-pridat&cast=../../sprava-data&typ=text"
t "časť stránky: podsunuté id časti odmietnuté" "$(grep -q 'neexistuje\|nedá upravovať' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
VR=$(curl -s -b "$C" -c "$C" "$B/sprava/index.php?s=blok&cast=letak--letak-reklama&b=nova&typ=text" | grep -o 'name="verzia" value="[0-9]*"' | head -1 | grep -o '[0-9]*')
T1=$(tok "$C" '?s=blok&cast=letak--letak-reklama&b=nova&typ=text')
q -d "a=blok-ulozit&_cely=1&cast=letak--letak-reklama&b=nova&typ=text&verzia=$VR" --data-urlencode 'text=Reklama " onmouseover=alert(1) x=" a **tučné** & iné.'
curl -s -b "$C" -c "$C" -o /dev/null "$B/sprava/index.php?s=nahlad"
curl -s -b "$C" -o "$T/nahlad-l.html" "$B/sprava/index.php?s=stranka&p=letak.html"
t "časť stránky: úvodzovky v texte escapované, ** ako <strong>, & ako &amp;" "$([ -n "$VR" ] && grep -q 'Reklama &quot; onmouseover=alert(1) x=&quot; a <strong>tučné</strong> &amp; iné.' "$T/nahlad-l.html" && ! grep -q '" onmouseover' "$T/nahlad-l.html" && echo 1)"
T1=$(tok "$C" '?s=nahlad'); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=zahodit" "$B/sprava/index.php"
# leták Schiedel je po vlne 6 v obsahu stránky katalógu: stará časť sa nedá upravovať, v katalógu formulár cestu ani zdroj obrázka neprenesie
curl -s -b "$C" -c "$C" -L -o "$T/schiedel.html" "$B/sprava/index.php?s=cast&cast=katalog-kominove-systemy--kat-obr-571"
t "leták Schiedel po vlne 6: stará časť stránky sa nedá upravovať" "$(grep -q 'nedá upravovať' "$T/schiedel.html" && echo 1)"
read -r KK BK VK <<< "$(python3 -c 'import json,sys
for s in json.load(open(sys.argv[1]))["stranky"]:
    if s["cesta"]=="katalog/kominove-systemy/schiedel.html":
        b=next(b for b in s["bloky"] if "img/p/571.webp" in json.dumps(b)); print(s["id"], b["id"], s["verzia"])' "$T/host/sprava-data/data/katalog.json" 2>/dev/null)"
T1=$(tok "$C" "?s=blok&kat=$KK&b=$BK")
q -d "a=blok-ulozit&_cely=1&kat=$KK&b=$BK&verzia=$VK" --data-urlencode 'f[r1][popis]=Leták Schiedel nový' --data-urlencode 'f[r1][src]=../../sprava-data/ucty.json' --data-urlencode 'f[r1][zdroj]=sprava'
t "leták Schiedel v katalógu: cesta a zdroj obrázka z formulára sa ignorujú" "$([ -n "$BK" ] && [ -f "$T/host/sprava-data/koncept/navrh.json" ] && ! grep -q 'ucty.json' "$T/host/sprava-data/koncept/navrh.json" && grep -q 'img/p/571.webp' "$T/host/sprava-data/koncept/navrh.json" && echo 1)" "kat $KK blok $BK"
T1=$(tok "$C" '?s=nahlad'); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=zahodit" "$B/sprava/index.php"
T1=$(tok "$C" '?s=kontakt')
q -d "a=kontakt" --data-urlencode 'mobil=0905 622 223' --data-urlencode 'pevna=037 651 17 77' --data-urlencode 'email=info@stavebninyrichtarik.sk' --data-urlencode 'majitel=Ing. Mário Richtárik - Stavebniny' \
  --data-urlencode 'ulica=Novozámocká 62/68' --data-urlencode 'mesto=949 05 Nitra, Horné Krškany' --data-urlencode 'ico=45959846' --data-urlencode 'dic=SK1083167855' --data-urlencode 'mapa=https://maps.google.com/?q=x" onclick="alert(1)'
t "Kontakt a firma: odkaz na mapu s úvodzovkami odmietnutý" "$(grep -q 'Odkaz na mapu skopírujte' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
q -d "a=kontakt" --data-urlencode 'mobil=0905 622 223' --data-urlencode 'pevna=037 651 17 77' --data-urlencode 'email=info@stavebninyrichtarik.sk' --data-urlencode 'majitel=Ing. Mário Richtárik - Stavebniny' \
  --data-urlencode 'ulica=Novozámocká <img src=x onerror=alert(1)>' --data-urlencode 'mesto=949 05 Nitra, Horné Krškany' --data-urlencode 'ico=45959846' --data-urlencode 'dic=SK1083167855' --data-urlencode 'mapa=https://www.google.com/maps/search/?api=1&query=Nitra'
t "Kontakt a firma: značky v adrese odmietnuté" "$(grep -q 'nepoužívajte znaky' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
q -d "a=kontakt" --data-urlencode 'mobil=0905 622 223' --data-urlencode 'pevna=037 651 17 77' --data-urlencode 'email=info@stavebninyrichtarik.sk' --data-urlencode 'majitel=Ing. Mário Richtárik - Stavebniny' \
  --data-urlencode 'ulica=Novozámocká 62/68' --data-urlencode 'mesto=949 05 Nitra, Horné Krškany' --data-urlencode 'ico=45959846' --data-urlencode 'dic=SK1083167855' --data-urlencode 'mapa=javascript:alert(1)'
t "Kontakt a firma: odkaz javascript: odmietnutý" "$(grep -q 'Odkaz na mapu skopírujte' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
# ulica a názov idú na web bez escapovania (aj do atribútov data-cap, alt a content): rovné úvodzovky by atribút ukončili
q -d "a=kontakt" --data-urlencode 'mobil=0905 622 223' --data-urlencode 'pevna=037 651 17 77' --data-urlencode 'email=info@stavebninyrichtarik.sk' --data-urlencode 'majitel=Ing. Mário Richtárik - Stavebniny" x="' \
  --data-urlencode 'ulica=Novozámocká 62/68" onmouseover="alert(1)' --data-urlencode 'mesto=949 05 Nitra, Horné Krškany' --data-urlencode 'ico=45959846' --data-urlencode 'dic=SK1083167855' --data-urlencode 'mapa=https://www.google.com/maps/search/?api=1&query=Nitra'
t "Kontakt a firma: úvodzovky v názve a adrese odmietnuté (atribút na webe by sa ukončil)" "$(grep -q 'nepoužívajte znaky &quot; &amp;' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
T1=$(tok "$C" '?s=google&p=katalog/dlazby.html')
q -d "a=google" --data-urlencode 'p=../../sprava-data/ucty.json' --data-urlencode 'titulok=Titulok' --data-urlencode 'popis=Popis'
t "texty pre Google: podsunutá stránka odmietnutá" "$([ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
q -d "a=google&p=katalog/dlazby.html" --data-urlencode 'titulok=Dlažby </title><script>alert(1)</script>' --data-urlencode 'popis=Popis pre Google so značkami a dosť dlhý na to, aby prešiel kontrolou dĺžky textu pre vyhľadávače v Nitre a okolí, áno.'
t "texty pre Google: značky v titulku odmietnuté" "$(grep -q 'nepoužívajte znaky' "$T/q.html" && [ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
q -d "a=google&p=katalog/dlazby.html" --data-urlencode 'titulok=Dlažby " & „iné“ v Nitre' --data-urlencode 'popis=Zámková dlažba „Premium“ & obrubníky " onmouseover=x, terasové platne a ploty v Nitre. Pri väčšom odbere poskytujeme zľavy.'
curl -s -b "$C" -c "$C" -o /dev/null "$B/sprava/index.php?s=nahlad"
curl -s -b "$C" -o "$T/nahlad-g.html" "$B/sprava/index.php?s=stranka&p=katalog/dlazby.html"
t "texty pre Google: úvodzovky a & v titulku a popise escapované" "$(grep -q '<meta name="description" content="Zámková dlažba „Premium“ &amp; obrubníky &quot; onmouseover=x' "$T/nahlad-g.html" && ! grep -q 'obrubníky " onmouseover' "$T/nahlad-g.html" && grep -q '<title>Dlažby &quot; &amp; „iné“ v' "$T/nahlad-g.html" && echo 1)"
T1=$(tok "$C" '?s=nahlad'); curl -s -b "$C" -c "$C" -o /dev/null -d "_t=$T1&a=zahodit" "$B/sprava/index.php"
t "po skúškach fázy 2e až 2g nič rozpracované" "$([ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
echo "12. prechod cestou v náhľade"
for p in '../../sprava-data/ucty.json' '%2e%2e%2fsprava-data%2fucty.json' '/etc/passwd' 'kontakt.html%00.html' '../index.php'; do
  t "náhľad p=$p → 404" "$([ "$(kod -b "$C" "$B/sprava/index.php?s=stranka&p=$p")" = 404 ] && echo 1)"
done
echo "13. priamy prístup"
for u in sprava/jadro/Pristup.php sprava/kostry/konstanty.json sprava/sablony/meta.html sprava/semeno/akcie.json sprava/verzia.json sprava/.user.ini img/s/.htaccess pdf/s/web.config; do
  t "$u → zakázané" "$([ "$(kod $B/$u)" = 403 ] && echo 1)"
done
mkdir -p "$T/host/www/img/s/2026/11"; cp "$T/vstupy/sonda.php" "$T/host/www/img/s/2026/11/x.php"
t "PHP v img/s sa nespustí" "$(curl -s $B/img/s/2026/11/x.php | grep -q BEZI || echo 1)"
rm -f "$T/host/www/img/s/2026/11/x.php"
echo "14. hlavičky"
H=$(curl -s -D - -o /dev/null -b "$C" $B/sprava/)
t "zákaz vloženia do rámu (X-Frame-Options, frame-ancestors)" "$(echo "$H" | grep -qi 'X-Frame-Options: DENY' && echo "$H" | grep -qi "frame-ancestors 'none'" && echo 1)"
t "noindex a no-store" "$(echo "$H" | grep -qi 'X-Robots-Tag: noindex' && echo "$H" | grep -qi 'Cache-Control: no-store' && echo 1)"
t "cookie HttpOnly a SameSite=Strict" "$(curl -s -D - -o /dev/null $B/sprava/ | grep -i 'set-cookie' | grep -qi 'httponly.*samesite=strict' && echo 1)"
echo "21. chyba bez podrobností"
t "neznámy úkon: všeobecná veta" "$(T1=$(tok "$C"); curl -s -b "$C" -d "_t=$T1&a=neexistuje" $B/sprava/index.php | grep -q 'Neznámy úkon' && echo 1)"
echo "22. obrovský formulár"
T1=$(tok "$C" '?s=akcia&id=nova')
python3 -c "
import sys; r=['_t='+sys.argv[1],'a=akcia','id=nova','verzia=0','nazov=Velka akcia test','stitok=Akciová cena','karta='+'x'*1000000]
r+=['ceny[0][r][%d][polozka]=Vyrobok%%20%d&ceny[0][r][%d][cena]=1'%(i,i,i) for i in range(10000)]
open(sys.argv[2],'w').write('&'.join(r))" "$T1" "$T/velky.txt"
curl -s -L -b "$C" -c "$C" -o "$T/velky.html" --data @"$T/velky.txt" "$B/sprava/index.php?s=akcia&id=nova"
t "obrovský formulár odmietnutý, nič sa neuložilo" "$([ ! -f "$T/host/sprava-data/koncept/navrh.json" ] && echo 1)"
echo "24. fotky z vlastného zariadenia: nahrávanie so značkou, miesta, úkony s fotkou"
curl -s -b "$C" "$B/sprava/index.php?s=pomoc" | grep -q 'Ako to funguje' || { T1=$(tok "$C"); curl -s -L -b "$C" -c "$C" -o /dev/null --data-urlencode "heslo=$HESLO" -d "_t=$T1&a=prihlasit&meno=Mário" "$B/sprava/index.php"; }
NAHRAT="$B/sprava/index.php?s=fotka-nahrat"; FOTO="$T/vstupy/foto-1.jpg"; KONCEPT="$T/host/sprava-data/koncept/navrh.json"
T1=$(tok "$C" '?s=galeria')
# nahr <súbor> [miesto] [pole]: nahratie jednej fotky ako sprava.js; vypíše odpoveď
nahr() { curl -s -b "$C" -F "_t=$T1" -F "a=fotka-nahrat" --form-string "miesto=${2-galeria:predajna}" --form-string "pole=${3-foto}" -F "foto=@$1;type=image/jpeg;filename=fotka.jpg" "$NAHRAT"; }
subory_s() { find "$T/host/www/img/s" -type f 2>/dev/null | wc -l; }
t "fotka-nahrat bez prihlásenia a bez kontrolného poľa → 403, odpoveď je JSON s vetou" "$([ "$(curl -s -o "$T/n1.json" -w '%{http_code}' -F "a=fotka-nahrat" -F "miesto=galeria:predajna" -F "pole=foto" -F "foto=@$FOTO;type=image/jpeg" "$NAHRAT")" = 403 ] && grep -q '"ok":false' "$T/n1.json" && ! grep -qi '<html' "$T/n1.json" && echo 1)"
T3=$(tok "$C3")
t "fotka-nahrat bez prihlásenia (s platným kontrolným poľom) → 403, nič sa nenahrá" "$(S0=$(subory_s); [ "$(curl -s -o "$T/n2.json" -w '%{http_code}' -b "$C3" -F "_t=$T3" -F "a=fotka-nahrat" -F "miesto=galeria:predajna" -F "pole=foto" -F "foto=@$FOTO;type=image/jpeg" "$NAHRAT")" = 403 ] && grep -q '"ok":false' "$T/n2.json" && [ "$(subory_s)" = "$S0" ] && echo 1)"
t "fotka-nahrat prihlásený bez kontrolného poľa → 403" "$([ "$(curl -s -o /dev/null -w '%{http_code}' -b "$C" -F "a=fotka-nahrat" -F "miesto=galeria:predajna" -F "pole=foto" -F "foto=@$FOTO;type=image/jpeg" "$NAHRAT")" = 403 ] && echo 1)"
t "fotka-nahrat s cudzím Origin → 403" "$([ "$(curl -s -o /dev/null -w '%{http_code}' -b "$C" -H 'Origin: https://zly.example' -F "_t=$T1" -F "a=fotka-nahrat" -F "miesto=galeria:predajna" -F "pole=foto" -F "foto=@$FOTO;type=image/jpeg" "$NAHRAT")" = 403 ] && echo 1)"
S0=$(subory_s); ODP=$(nahr "$FOTO"); ZN=$(echo "$ODP" | grep -o '"t":"[0-9a-f]\{32\}"' | cut -d'"' -f4)
t "fotka-nahrat prihlásený: odpoveď ok so značkou (32 znakov) a náhľadom, súbory len WebP a AVIF v img/s" "$(echo "$ODP" | grep -q '"ok":true' && [ -n "$ZN" ] && echo "$ODP" | grep -q '"nahlad":"../img/s/[0-9]\{4\}/[0-9]\{2\}/[a-z0-9-]*\.webp"' && [ "$(subory_s)" -gt "$S0" ] && [ -z "$(find "$T/host/www/img/s" -type f ! -name '*.webp' ! -name '*.avif' ! -name 'web.config' ! -name '.htaccess')" ] && echo 1)" "$ODP"
t "odpoveď nahrávania: Content-Type application/json a nosniff (prehliadač ju nečíta ako stránku)" "$(curl -s -D - -o /dev/null -b "$C" -F "_t=$T1" -F "a=fotka-nahrat" -F "miesto=galeria:predajna" -F "pole=foto" -F "foto=@$FOTO;type=image/jpeg" "$NAHRAT" | tr -d '\r' | grep -ci '^Content-Type: application/json\|^X-Content-Type-Options: nosniff\|^Cache-Control: no-store' | grep -q '^3$' && echo 1)"
t "značky nahrávok sú v priečinku údajov mimo webu, v odpovedi nie je cesta na serveri" "$(grep -q "$ZN" "$T/host/sprava-data/nahravky.json" && ! grep -rqs "$ZN" "$T/host/www" && ! echo "$ODP" | grep -q "$T" && [ "$(kod "$B/sprava-data/nahravky.json")" != 200 ] && echo 1)"
# SVG, GIF a HTML premenované na .jpg: odmietnuté vetou, na web sa nič nezapíše
convert -size 300x300 xc:red "$T/obr.gif"; printf '<html><body><script>alert(1)</script></body></html>' > "$T/stranka.html"
S0=$(subory_s); ZLE0=0
for f in "$T/vstupy/obr.svg" "$T/obr.gif" "$T/stranka.html" "$T/vstupy/shell.jpg" "$T/vstupy/polyglot.jpg" "$T/vstupy/sonda.php"; do
  O=$(nahr "$f"); echo "$O" | grep -q '"ok":false' || { [ "$(basename "$f")" = polyglot.jpg ] && echo "$O" | grep -q '"ok":true'; } || ZLE0=$((ZLE0+1))
done
t "SVG, GIF, HTML a PHP premenované na .jpg sa odmietnu vetou; fotka s pripojeným programom sa prekóduje bez neho" "$([ "$ZLE0" = 0 ] && ! grep -rqs 'BEZI\|<script\|<?php' "$T/host/www/img/s" && [ -z "$(find "$T/host/www/img/s" -type f ! -name '*.webp' ! -name '*.avif' ! -name 'web.config' ! -name '.htaccess')" ] && echo 1)" "zle $ZLE0"
# priveľká fotka: nad 15 MB veta o veľkosti; nad limit servera (34 MB v teste) tiež JSON s vetou, nie stránka
{ cat "$FOTO"; head -c 16000000 /dev/zero; } > "$T/velka.jpg"; head -c 36000000 /dev/zero > "$T/obrovska.jpg"
t "fotka nad 15 MB: odmietnutá vetou o veľkosti" "$(nahr "$T/velka.jpg" | grep -q '"ok":false.*15 MB' && echo 1)"
t "fotka nad limit servera: JSON s vetou (nie stránka, nie „Formulár vypršal“)" "$(O=$(nahr "$T/obrovska.jpg"); echo "$O" | grep -q '"ok":false' && echo "$O" | grep -q 'väčšia, než server prijme' && ! echo "$O" | grep -qi '<html\|vypršal' && echo 1)"
# miesto: len kľúč zo zoznamu; cesta, neznámy kľúč, miesto len na PDF aj položka, ktorá neexistuje, sa odmietnu
S0=$(subory_s); ZLE0=0
for m in 'galeria:neexistuje' '../../sprava-data' 'galeria:predajna/../../x' 'img/s/2026' 'cennik:pdf' 'akcia:porfix:pdf' 'akcia:neexistuje:letak' 'blok:dekoracne-kamene:zzzzzz' 'kat:x:y' ''; do
  nahr "$FOTO" "$m" | grep -q '"ok":false' || ZLE0=$((ZLE0+1))
done
for p in '../x' 'foto[../x]' 'foto<script>' 'a b'; do nahr "$FOTO" 'galeria:predajna' "$p" | grep -q '"ok":false' || ZLE0=$((ZLE0+1)); done
t "nahrávanie na neznáme miesto, cestu, miesto len na PDF alebo s menom poľa mimo vzoru: odmietnuté, nič sa nezapíše" "$([ "$ZLE0" = 0 ] && [ "$(subory_s)" = "$S0" ] && echo 1)" "zle $ZLE0"
# úkony s fotkou: id fotky z iného albumu, značka z iného miesta, podvrhnutá značka, miesto mimo zoznamu – nič sa neuloží
uk() { curl -s -L -b "$C" -c "$C" -d "_t=$(tok "$C" '?s=galeria')" "$@" "$B/sprava/index.php?s=galeria"; }
t "odstrániť fotku s id z iného albumu: Fotka neexistuje, nič sa nerozpracuje" "$(uk -d 'a=foto-zmazat&miesto=galeria:predajna&foto=vizitka' | grep -q 'Fotka neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "popis fotky s id z iného albumu: Fotka neexistuje" "$(uk -d 'a=foto-popis&miesto=galeria:grafika&foto=08-predajna-pult' --data-urlencode 'popis=Popis cudzej fotky z iného albumu' | grep -q 'Fotka neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "posun a výrez fotky s cudzím id: Fotka neexistuje" "$(uk -d 'a=foto-posun&miesto=galeria:letaky&foto=08-predajna-pult&smer=1' | grep -q 'Fotka neexistuje' && uk -d 'a=foto-stred&miesto=galeria:letaky&foto=08-predajna-pult&x=0&y=0' | grep -q 'Fotka neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "vymeniť fotku značkou nahratou pre iné miesto: značka neplatí, fotka ostane" "$(uk -d "a=foto-vymenit&miesto=galeria:grafika&foto=vizitka&foto_t=$ZN" | grep -q 'Nevybrali ste fotku' && [ ! -f "$KONCEPT" ] && echo 1)"
t "pridať fotky podvrhnutou značkou a cestou namiesto značky: nič sa nepridá" "$(uk -d 'a=fotky-pridat&miesto=galeria:predajna&foto_t[]=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa&foto_t[]=../../index.html&src=img/logo.png' | grep -q 'Nevybrali ste fotku' && [ ! -f "$KONCEPT" ] && echo 1)"
t "úkon s fotkou na mieste mimo zoznamu (cesta): odmietnutý" "$(uk -d 'a=foto-zmazat&miesto=../../sprava-data&foto=x' | grep -q 'Toto miesto na fotky už neexistuje' && uk -d 'a=fotky-pridat&miesto=akcia:porfix:letak' | grep -q 'Toto miesto na fotky už neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
for a in fotky-pridat foto-vymenit foto-popis foto-posun foto-zmazat foto-stred; do
  t "$a bez kontrolného poľa → 403" "$([ "$(kod -b "$C" -d "a=$a&miesto=galeria:predajna&foto=08-predajna-pult" $B/sprava/index.php)" = 403 ] && echo 1)"
  curl -s -L -b "$C3" -c "$C3" -o "$T/anon.html" -d "_t=$T3&a=$a&miesto=galeria:predajna&foto=08-predajna-pult&popis=Popis%20fotky%20od%20neprihlaseneho&x=0&y=0" "$B/sprava/index.php"
  t "$a bez prihlásenia (s platným kontrolným poľom): prihlasovacia stránka, nič sa neuloží" "$(grep -q 'name="heslo"' "$T/anon.html" && [ ! -f "$KONCEPT" ] && echo 1)"
done
t "hárok fotky: neznáme miesto alebo fotka presmeruje s vetou, značky z adresy sa na stránku nedostanú" "$(curl -s -L -b "$C" -c "$C" "$B/sprava/index.php?s=foto&m=../../x&foto=x" | grep -q 'Táto fotka sa tu už nedá upraviť' && O=$(curl -s -L -b "$C" -c "$C" "$B/sprava/index.php?s=foto&m=galeria:predajna&foto=%22%3E%3Cscript%3Ealert(1)%3C/script%3E") && echo "$O" | grep -q 'Táto fotka tu už nie je' && ! echo "$O" | grep -q '<script>alert' && echo 1)"
t "hárok fotky bez prihlásenia: prihlasovacia stránka" "$(curl -s "$B/sprava/index.php?s=foto&m=galeria:predajna&foto=08-predajna-pult" | grep -q 'name="heslo"' && echo 1)"
# značka použitá raz: pridanie fotky značkou prejde, druhé použitie tej istej značky už nie
uk -d "a=fotky-pridat&miesto=galeria:predajna&foto_t[]=$ZN&po=spat" > "$T/pridat.html"
t "pridať fotku platnou značkou: uložené do rozpracovanej zmeny" "$(grep -q 'Fotka je pridaná' "$T/pridat.html" && [ -f "$KONCEPT" ] && echo 1)"
t "tá istá značka druhýkrát neplatí" "$(uk -d "a=fotky-pridat&miesto=galeria:predajna&foto_t[]=$ZN&po=spat" | grep -q 'Nevybrali ste fotku' && echo 1)"
curl -s -L -b "$C" -c "$C" -o /dev/null -d "_t=$(tok "$C" '?s=nahlad')&a=zahodit" "$B/sprava/index.php?s=nahlad"
t "po skúškach fotiek nič nezostalo rozpracované" "$([ ! -f "$KONCEPT" ] && echo 1)"
echo "25. akcie a novinky: nová novinka v troch krokoch, veľká fotka hore, fotky tovaru, karta novinky"
curl -s -b "$C" "$B/sprava/index.php?s=pomoc" | grep -q 'Ako to funguje' || { T1=$(tok "$C"); curl -s -L -b "$C" -c "$C" -o /dev/null --data-urlencode "heslo=$HESLO" -d "_t=$T1&a=prihlasit&meno=Mário" "$B/sprava/index.php"; }
T1=$(tok "$C" '?s=novinky'); NOVINKY="$T/host/sprava-data/data/novinky.json"; AKCIE="$T/host/sprava-data/data/akcie.json"
N0=$(sha256sum "$NOVINKY" | cut -c1-64); A0=$(sha256sum "$AKCIE" | cut -c1-64)
POPIS='Popis novinky na skúšku sprievodcu, dosť dlhý na kontrolu dĺžky.'
for a in novinka-nova novinka-krok novinka-koniec; do
  t "$a bez kontrolného poľa → 403" "$([ "$(kod -b "$C" -d "a=$a&id=dekoracne-kamene&krok=3&verzia=1" --data-urlencode 'nazov=Skúšobná novinka útok' --data-urlencode "popis=$POPIS" $B/sprava/index.php)" = 403 ] && echo 1)"
  curl -s -L -b "$C3" -c "$C3" -o "$T/anon.html" -d "_t=$T3&a=$a&id=dekoracne-kamene&krok=3&verzia=1&text=Text%20od%20neprihlaseneho" --data-urlencode 'nazov=Skúšobná novinka útok' --data-urlencode "popis=$POPIS" "$B/sprava/index.php"
  t "$a bez prihlásenia (s platným kontrolným poľom): prihlasovacia stránka, nič sa neuloží" "$(grep -q 'name="heslo"' "$T/anon.html" && [ ! -f "$KONCEPT" ] && echo 1)"
done
un() { curl -s -L -b "$C" -c "$C" -d "_t=$(tok "$C" '?s=novinky')" "$@" "$B/sprava/index.php?s=novinky"; }
t "krok 3 pre novinku, ktorá neexistuje (aj cesta namiesto id): odmietnutý vetou, nič sa nerozpracuje" "$(un -d 'a=novinka-krok&krok=3&id=neexistuje&verzia=1' | grep -q 'Novinka neexistuje' && un -d 'a=novinka-krok&krok=3&verzia=1' --data-urlencode 'id=../../sprava-data' | grep -q 'Novinka neexistuje' && un -d 'a=novinka-krok&krok=2&id[]=x&verzia=1' | grep -q 'Novinka neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "krok sprievodcu pre novinku, ktorá už je na webe, a krok mimo 2 a 3: odmietnuté, nič sa nerozpracuje" "$(un -d 'a=novinka-krok&krok=3&id=dekoracne-kamene&verzia=1&nastavenia=1&na_uvode=1' | grep -q 'už je na webe' && un -d 'a=novinka-krok&krok=9&id=dekoracne-kamene&verzia=1' | grep -q 'Novinka neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "krok v adrese pri novinke na webe neplatí (otvorí sa jej obrazovka) a pri novej novinke ukáže prvý krok" "$(curl -s -L -b "$C" "$B/sprava/index.php?s=novinka&id=dekoracne-kamene&krok=3" | grep -q 'Otvoriť novinku na webe' && curl -s -L -b "$C" "$B/sprava/index.php?s=novinka&id=nova&krok=3" | grep -q 'Krok 1 z 3' && echo 1)"
t "nová novinka: značky v názve odmietnuté vetou, nič sa nerozpracuje" "$(un -d 'a=novinka-nova' --data-urlencode 'nazov=Novinka <img src=x onerror=alert(1)>' --data-urlencode "popis=$POPIS" | grep -q 'nepoužívajte znaky' && [ ! -f "$KONCEPT" ] && echo 1)"
t "koniec stránky novinky s podvrhnutým id: odmietnutý" "$(un -d 'a=novinka-koniec&id=neexistuje&verzia=1&text=Text' | grep -q 'Novinka neexistuje' && un -d 'a=novinka-koniec&verzia=1&text=Text' --data-urlencode 'id=../../x' | grep -q 'Novinka neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
# sprievodca: krok 1 založí novinku v rozpracovanej zmene; starý formulár (iná verzia) a značky v cenníku sa odmietnu
un -d 'a=novinka-nova' --data-urlencode 'nazov=Skúšobná novinka útok' --data-urlencode "popis=$POPIS" > "$T/krok1.html"
t "nová novinka, krok 1: novinka je len v rozpracovanej zmene (živé údaje bez zmeny), ďalší je krok 2" "$(grep -q 'Krok 2 z 3' "$T/krok1.html" && [ -f "$KONCEPT" ] && grep -q 'skusobna-novinka-utok' "$KONCEPT" && [ "$(sha256sum "$NOVINKY" | cut -c1-64)" = "$N0" ] && [ ! -f "$T/host/www/novinky/skusobna-novinka-utok.html" ] && echo 1)"
t "krok 3 so starou verziou formulára: Medzitým túto novinku niekto zmenil" "$(un -d 'a=novinka-krok&krok=3&id=skusobna-novinka-utok&verzia=7' | grep -q 'Medzitým túto novinku niekto zmenil' && echo 1)"
un -d 'a=novinka-krok&krok=3&id=skusobna-novinka-utok&verzia=1&poradie[]=n0' --data-urlencode 'r[n0][nazov]=<script>alert(1)</script>' --data-urlencode 'r[n0][cena]=1 €' --data-urlencode 'pridat="><script>alert(2)</script>' > "$T/krok3.html"
t "krok 3: značky v cenníku odmietnuté vetou a na obrazovke escapované; podvrhnuté pole pridat nič nespustí" "$(grep -q 'nepoužívajte znaky' "$T/krok3.html" && ! grep -q '<script>alert' "$T/krok3.html" && grep -q 'Krok 3 z 3' "$T/krok3.html" && echo 1)"
t "adresa obrazovky akcie: hodnota otvor so značkami sa na stránku nedostane" "$(O=$(curl -s -b "$C" "$B/sprava/index.php?s=akcia&id=porfix&otvor=%22%3E%3Cscript%3Ealert(1)%3C/script%3E"); echo "$O" | grep -q 'Porfix' && ! echo "$O" | grep -q '<script>alert' && echo 1)"
# miesta na fotky: veľká fotka hore a karta novinky len pri položke, ktorá existuje; fotky tovaru len pri akcii so stránkou
T1=$(tok "$C" '?s=galeria'); S0=$(subory_s); ZLE0=0
for m in 'hlavicka:akcia:neexistuje' 'hlavicka:novinka:nova' 'hlavicka:novinka:neexistuje' 'hlavicka:akcia:dlazby' 'hlavicka:katalog:x' 'karta:novinka:neexistuje' 'karta:akcia:porfix' 'akcia:dlazby:fotky' 'akcia:neexistuje:fotky' 'hlavicka:akcia:../x'; do
  nahr "$FOTO" "$m" hlavicka_foto | grep -q '"ok":false' || ZLE0=$((ZLE0+1))
done
t "nahrávanie veľkej fotky hore, karty novinky a fotiek tovaru na položku, ktorá neexistuje alebo ich nemá: odmietnuté, nič sa nezapíše" "$([ "$ZLE0" = 0 ] && [ "$(subory_s)" = "$S0" ] && echo 1)" "zle $ZLE0"
ZH=$(nahr "$FOTO" 'hlavicka:akcia:porfix' hlavicka_foto | grep -o '"t":"[0-9a-f]*"' | cut -d'"' -f4)
VY=$(python3 -c 'import json,sys; print([a["verzia"] for a in json.load(open(sys.argv[1]))["akcie"] if a["id"]=="ytong"][0])' "$AKCIE")
YT() { python3 -c 'import json,sys; d=json.load(open(sys.argv[1])); a=[x for x in d["data"]["akcie"]["akcie"] if x["id"]==sys.argv[2]][0]; print(json.dumps(a.get("hlavicka")))' "$KONCEPT" "$1" 2>/dev/null; }
un -d "a=akcia&id=ytong&verzia=$VY&hlavicka_foto_t=$ZH&stitok=Akciová cena&hlavicka[zdroj]=sprava&hlavicka[src]=img/logo.webp&hlavicka[webp][0][0]=600&hlavicka[webp][0][1]=../../sprava-data/x.webp&po=spat" --data-urlencode 'nazov=Ytong' --data-urlencode 'karta=Pórobetónové tvárnice Ytong za akciové ceny podľa letáku, ceny s DPH.' > "$T/ytong.html"
t "značka veľkej fotky hore nahratej pre inú akciu neplatí a fotka podvrhnutá poľami formulára sa neuloží (akcia si nechá doterajšiu)" "$([ -n "$ZH" ] && grep -q 'Uložené. Na webe to bude' "$T/ytong.html" && YT ytong | grep -vq 'sprava\|logo\|sprava-data' && [ "$(YT ytong | cut -c1)" = '"' ] && echo 1)" "$(YT ytong | cut -c1-120)"
t "hárok fotky pri pripravenej veľkej fotke hore a úkon s ňou: miesto fotku nemá, nič sa nezmení" "$(curl -s -L -b "$C" -c "$C" "$B/sprava/index.php?s=foto&m=hlavicka:akcia:porfix&foto=x" | grep -q 'Táto fotka sa tu už nedá upraviť' && un -d 'a=foto-zmazat&miesto=hlavicka:akcia:porfix&foto=x' | grep -q 'Toto miesto na fotky už neexistuje' && [ "$(YT porfix | cut -c1)" = '"' ] && echo 1)"
t "úkony s fotkami tovaru s cudzím id fotky a pri karte bez stránky: odmietnuté" "$(un -d 'a=foto-zmazat&miesto=akcia:porfix:fotky&foto=08-predajna-pult' | grep -q 'Fotka neexistuje' && un -d 'a=fotky-pridat&miesto=akcia:dlazby:fotky' | grep -q 'Toto miesto na fotky už neexistuje' && echo 1)"
curl -s -L -b "$C" -c "$C" -o /dev/null -d "_t=$(tok "$C" '?s=nahlad')&a=zahodit" "$B/sprava/index.php?s=nahlad"
t "po zahodení rozpracovanej zmeny po skúškach nič neostalo: novinka zo sprievodcu zmizla, údaje aj stránky sú ako predtým" "$([ ! -f "$KONCEPT" ] && [ "$(sha256sum "$NOVINKY" | cut -c1-64)" = "$N0" ] && [ "$(sha256sum "$AKCIE" | cut -c1-64)" = "$A0" ] && [ ! -f "$T/host/www/novinky/skusobna-novinka-utok.html" ] && curl -s -L -b "$C" "$B/sprava/index.php?s=novinka&id=skusobna-novinka-utok&krok=3" | grep -q 'Novinka neexistuje' && echo 1)"
echo "26. nový rámec správy (oprava 4, etapa 7a): Domov, Zmeny, Viac, Pridať fotky, Čo je nové, e-mail programátora, odkiaľ"
CN="$T/c-nikto.txt"; Z0=$(zaloh)
ZLE0=0; for S in zmeny viac dalsie fotky-pridat co-je-nove historia; do curl -s -L -b "$CN" -c "$CN" "$B/sprava/index.php?s=$S" | grep -q '<h1>Prihlásenie</h1>' || ZLE0=$((ZLE0+1)); done
t "nové obrazovky bez prihlásenia: len prihlásenie, nič z obsahu" "$([ "$ZLE0" = 0 ] && echo 1)" "zle $ZLE0"
t "e-mail programátora bez tokenu → 403 a nič sa neuloží" "$([ "$(kod -b "$C" -d 'a=email-programatora&email=zly@example.sk' $B/sprava/index.php)" = 403 ] && [ ! -f "$T/host/sprava-data/volby.json" ] && echo 1)"
EM() { curl -s -L -b "$C" -c "$C" -d "_t=$(tok "$C" '?s=nastavenia')&a=email-programatora" --data-urlencode "email=$1" "$B/sprava/index.php?s=nastavenia"; }
ZLE0=0
for x in $'a@b.sk\r\nBcc: c@d.sk' 'a@b.sk, c@d.sk' '"><script>alert(1)</script>@x.sk' 'javascript:alert(1)' 'mailto:a@b.sk?bcc=c@d.sk'; do EM "$x" | grep -q 'E-mail nie je napísaný správne' || ZLE0=$((ZLE0+1)); done
t "e-mail programátora: riadky navyše, viac adries, značky a mailto sa odmietnu vetou, nič sa neuloží" "$([ "$ZLE0" = 0 ] && ! grep -q '@' "$T/host/sprava-data/volby.json" 2>/dev/null && echo 1)" "zle $ZLE0"
t "e-mail programátora: platná adresa sa uloží len do priečinka údajov (nie na web) a prázdne pole ju zruší" "$(EM 'Programator@Example.sk' | grep -q 'value="programator@example.sk"' && ! grep -rq 'programator@example' "$T/host/www" && EM '' | grep -q 'E-mail programátora je zrušený' && echo 1)"
# odkiaľ sa úprava otvorila: len kód zo zoznamu – adresa ani pole formulára nikdy neurčia cieľ presmerovania
P=$(curl -s -b "$C" "$B/sprava/index.php?s=hodiny&z=https://zly.example/x")
t "Späť pri cudzom kóde odkiaľ vedie na Domov, nie na cudziu adresu" "$(echo "$P" | grep -q 'class="spat" href="index.php"' && ! echo "$P" | grep -q 'zly.example' && echo 1)"
HL=$(curl -s -D - -o /dev/null -b "$C" -c "$C" -d "_t=$(tok "$C" '?s=hodiny')&a=hodiny&po=spat&_od=https://zly.example/" -d 'den[1][otvorene]=1&den[1][od]=07:00&den[1][do]=16:00' "$B/sprava/index.php?s=hodiny" | tr -d '\r' | grep -i '^Location:')
t "Uložiť a zmeniť ešte niečo s podvrhnutým poľom _od presmeruje len v rámci správy" "$(echo "$HL" | grep -q 'Location: index.php' && ! echo "$HL" | grep -q 'zly.example' && echo 1)" "$HL"
curl -s -L -b "$C" -c "$C" -o /dev/null -d "_t=$(tok "$C" '?s=nahlad')&a=zahodit" "$B/sprava/index.php?s=nahlad"
P=$(curl -s -L -b "$C" "$B/sprava/index.php?s=fotky-pridat&m=../../sprava-data/ucty.json&z=f")
t "Pridať fotky s miestom mimo zoznamu: späť na výber miesta s vetou" "$(echo "$P" | grep -q 'Na toto miesto sa fotky takto pridať nedajú' && echo "$P" | grep -q '<h1>Pridať fotky</h1>' && echo 1)"
P=$(curl -s -b "$C" "$B/sprava/index.php?s=co-je-nove")
t "Čo je nové: obrazovka prihláseného, bez formulára a bez cudzích adries" "$(echo "$P" | grep -q '<h1>Čo je nové v správe</h1>' && ! echo "$P" | grep -q 'https\?://' && [ -f "$T/host/sprava-data/videl.json" ] && echo 1)"
t "nové obrazovky nič nezverejnili ani nezapísali do Histórie" "$([ "$(zaloh)" = "$Z0" ] && [ ! -f "$KONCEPT" ] && echo 1)"
echo "27. vrch stránok, fotky na stránkach a albumy galérie (oprava 4, etapa 3)"
curl -s -b "$C" "$B/sprava/index.php?s=pomoc" | grep -q 'Ako to funguje' || { T1=$(tok "$C"); curl -s -L -b "$C" -c "$C" -o /dev/null --data-urlencode "heslo=$HESLO" -d "_t=$T1&a=prihlasit&meno=Mário" "$B/sprava/index.php"; }
rm -f "$KONCEPT"; Z0=$(zaloh)
for a in hlava foto-miesto album-novy album-nazov album-zmazat album-vyssie; do
  t "$a bez kontrolného poľa → 403" "$([ "$(kod -b "$C" -d "a=$a&p=sluzby&miesto=onas-foto&id=vystava-agrokomplex-2011&potvrdit=1" --data-urlencode 'nadpis=Album útok' --data-urlencode 'h1=Nadpis od útočníka' $B/sprava/index.php)" = 403 ] && echo 1)"
  curl -s -L -b "$C3" -c "$C3" -o "$T/anon.html" -d "_t=$T3&a=$a&p=sluzby&miesto=onas-foto&id=vystava-agrokomplex-2011&potvrdit=1&nad=Sluzby" --data-urlencode 'nadpis=Album útok' --data-urlencode 'h1=Nadpis od útočníka' "$B/sprava/index.php"
  t "$a bez prihlásenia (s platným kontrolným poľom): prihlasovacia stránka, nič sa neuloží" "$(grep -q 'name="heslo"' "$T/anon.html" && [ ! -f "$KONCEPT" ] && echo 1)"
done
ue() { curl -s -L -b "$C" -c "$C" -d "_t=$(tok "$C" '?s=texty')" "$@" "$B/sprava/index.php"; }
t "vrch stránky s podvrhnutou stránkou (cesta, pole namiesto textu): odmietnutý, nič sa nerozpracuje" "$(ue -d 'a=hlava&nad=X' --data-urlencode 'p=../../sprava-data' | grep -q 'Stránka neexistuje' && ue -d 'a=hlava&p[]=sluzby' | grep -q 'Stránka neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "vrch stránky so značkami v nadpise: odmietnutý vetou, nič sa nerozpracuje" "$(ue -d 'a=hlava&p=sluzby&nad=Služby&lede_auto=1' --data-urlencode 'h1=Služby <script>alert(1)</script> zadarmo' | grep -q 'nepoužívajte znaky' && [ ! -f "$KONCEPT" ] && echo 1)"
t "fotka na stránke s miestom mimo zoznamu: odmietnutá vetou" "$(ue -d 'a=foto-miesto' --data-urlencode 'miesto=../../ucty' | grep -q 'Toto miesto na stránke neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "album: pevné albumy (predajňa, grafika, obrázky na stránkach) sa nedajú premenovať ani odstrániť; neznámy album odmietnutý" "$(ue -d 'a=album-zmazat&id=grafika&potvrdit=1' | grep -q 'Album neexistuje' && ue -d 'a=album-nazov&id=predajna' --data-urlencode 'nadpis=Iný názov' | grep -q 'Album neexistuje' && ue -d 'a=album-zmazat&id=na-webe&potvrdit=1' | grep -q 'Album neexistuje' && ue -d 'a=album-nazov' --data-urlencode 'id=../x' --data-urlencode 'nadpis=Iný názov' | grep -q 'Album neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "nový album so značkami v názve: odmietnutý vetou, nič sa nerozpracuje" "$(ue -d 'a=album-novy' --data-urlencode 'nadpis=<img src=x onerror=alert(1)>' | grep -q 'nepoužívajte znaky' && [ ! -f "$KONCEPT" ] && echo 1)"
J=$(curl -s -b "$C" -F "_t=$(tok "$C")" -F 'a=fotka-nahrat' -F 'miesto=hlava:../../x' -F 'pole=hlava_foto' -F "foto=@$FOTO;type=image/jpeg" "$NAHRAT")
t "nahratie fotky na miesto vrchu stránky mimo zoznamu: odmietnuté" "$(echo "$J" | grep -q '"ok":false' && echo 1)"
t "úkony etapy 3 nič nezverejnili" "$([ "$(zaloh)" = "$Z0" ] && echo 1)"
echo "28. katalóg (oprava 4, etapa 4a): úkony bez prihlásenia a tokenu, podvrhnuté id, adresy a značky"
curl -s -b "$C" "$B/sprava/index.php?s=pomoc" | grep -q 'Ako to funguje' || { T1=$(tok "$C"); curl -s -L -b "$C" -c "$C" -o /dev/null --data-urlencode "heslo=$HESLO" -d "_t=$T1&a=prihlasit&meno=Mário" "$B/sprava/index.php"; }
rm -f "$KONCEPT"; Z0=$(zaloh)
KID=$(python3 -c 'import json,sys; print(next(s["id"] for s in json.load(open(sys.argv[1]))["stranky"] if s["cesta"]=="katalog/sypke-zmesy.html"))' "$T/host/sprava-data/data/katalog.json" 2>/dev/null || echo k01)
for a in kat-hlava kat-posun kat-vyrobok kat-vyrobok-zmazat kat-znacka kat-znacka-zmazat kat-pas kat-texty; do
  t "$a bez kontrolného poľa → 403" "$([ "$(kod -b "$C" -d "a=$a&id=$KID&b=nova&v_id=nova&zn=nova&verzia=0" --data-urlencode 'menu=Útok' --data-urlencode 'cta_veta=Veta od útočníka, dosť dlhá.' $B/sprava/index.php)" = 403 ] && echo 1)"
  curl -s -L -b "$C3" -c "$C3" -o "$T/anon.html" -d "_t=$T3&a=$a&id=$KID&b=nova&v_id=nova&zn=nova&verzia=0" --data-urlencode 'menu=Útok' --data-urlencode 'cta_veta=Veta od útočníka, dosť dlhá.' "$B/sprava/index.php"
  t "$a bez prihlásenia (s platným kontrolným poľom): prihlasovacia stránka, nič sa neuloží" "$(grep -q 'name="heslo"' "$T/anon.html" && [ ! -f "$KONCEPT" ] && echo 1)"
done
ke() { curl -s -L -b "$C" -c "$C" -d "_t=$(tok "$C" '?s=kat-texty')" "$@" "$B/sprava/index.php"; }
KV=$(python3 -c 'import json,sys; print(next(s["verzia"] for s in json.load(open(sys.argv[1]))["stranky"] if s["cesta"]=="katalog/sypke-zmesy.html"))' "$T/host/sprava-data/data/katalog.json" 2>/dev/null || echo 0)
t "stránka katalógu s podvrhnutým id (cesta, pole namiesto textu): odmietnutá, nič sa nerozpracuje" "$(ke -d 'a=kat-hlava&verzia=0' --data-urlencode 'id=../../sprava-data' | grep -q 'neexistuje' && ke -d 'a=kat-hlava&id[]=k01' | grep -q 'neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "výrobok a karta značky s podvrhnutým id časti alebo položky: odmietnuté" "$(ke -d "a=kat-vyrobok&id=$KID&b=../x&v_id=nova&verzia=$KV" | grep -q 'neexistuje' && ke -d "a=kat-znacka&id=$KID&b=nova&zn=z<script>&verzia=$KV" | grep -q 'neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
for W in 'javascript:alert(1)' 'data:text/html,<script>alert(1)</script>' '//zly.example' 'https://zly.example/"><script>alert(1)</script>'; do
  ke -d "a=kat-znacka&id=$KID&b=nova&zn=nova&verzia=$KV" --data-urlencode 'nazov=Útok' --data-urlencode 'sortiment=Sortiment útočníka.' --data-urlencode "web=$W" > "$T/kz.html"
  t "karta značky s webom „$W“: odmietnutá vetou, nič sa nerozpracuje" "$(grep -q 'Web výrobcu napíšte celou adresou' "$T/kz.html" && [ ! -f "$KONCEPT" ] && echo 1)"
done
t "karta značky so značkami v názve: odmietnutá vetou, nič sa nerozpracuje" "$(ke -d "a=kat-znacka&id=$KID&b=nova&zn=nova&verzia=$KV" --data-urlencode 'nazov=<img src=x onerror=alert(1)>' --data-urlencode 'sortiment=Sortiment.' | grep -q 'nepoužívajte znaky' && [ ! -f "$KONCEPT" ] && echo 1)"
t "karta značky so stránkou mimo katalógu: odmietnutá vetou" "$(ke -d "a=kat-znacka&id=$KID&b=nova&zn=nova&verzia=$KV" --data-urlencode 'nazov=Značka' --data-urlencode 'sortiment=Sortiment.' --data-urlencode 'stranka=../sprava/index.php' | grep -q 'Vyberte stránku značky zo zoznamu' && [ ! -f "$KONCEPT" ] && echo 1)"
J=$(curl -s -b "$C" -F "_t=$(tok "$C")" -F 'a=fotka-nahrat' -F "miesto=kat:$KID:../x" -F 'pole=kf' -F "foto=@$FOTO;type=image/jpeg" "$NAHRAT")
t "nahratie fotky na miesto katalógu mimo zoznamu: odmietnuté" "$(echo "$J" | grep -q '"ok":false' && echo 1)"
t "úkony katalógu nič nezverejnili" "$([ "$(zaloh)" = "$Z0" ] && echo 1)"
echo "28b. katalóg (oprava 4, etapa 4b): nová stránka, skryť, zobraziť, poradie, odstrániť – bez tokenu, podvrhnuté id, rodič a adresa"
rm -f "$KONCEPT"; Z0=$(zaloh)
for a in kat-nova kat-skryt kat-zobrazit kat-strom-posun kat-zmazat; do
  t "$a bez kontrolného poľa → 403" "$([ "$(kod -b "$C" -d "a=$a&id=$KID&rodic=$KID&verzia=0&smer=-1" --data-urlencode 'menu=Útok' --data-urlencode 'nadpis=Útok na katalóg' $B/sprava/index.php)" = 403 ] && echo 1)"
  curl -s -L -b "$C3" -c "$C3" -o "$T/anon.html" -d "_t=$T3&a=$a&id=$KID&rodic=$KID&verzia=0&smer=-1" --data-urlencode 'menu=Útok' --data-urlencode 'nadpis=Útok na katalóg' "$B/sprava/index.php"
  t "$a bez prihlásenia (s platným kontrolným poľom): prihlasovacia stránka, nič sa neuloží" "$(grep -q 'name="heslo"' "$T/anon.html" && [ ! -f "$KONCEPT" ] && echo 1)"
done
for RD in 'katalog/sypke-zmesy.html' '../../sprava-data' 'k999' "$(python3 -c 'import json,sys; print(next(s["id"] for s in json.load(open(sys.argv[1]))["stranky"] if s["cesta"].count("/")==3))' "$T/host/sprava-data/data/katalog.json")"; do
  ke -d 'a=kat-nova' --data-urlencode "rodic=$RD" --data-urlencode 'menu=Útok' --data-urlencode 'nadpis=Útok na katalóg' > "$T/kn.html"
  t "nová stránka pod „$RD“ (mimo katalógu, neexistujúca, štvrtá úroveň): odmietnutá, nič sa nerozpracuje" "$(grep -q 'Vyberte, kam stránka patrí\|Pod túto stránku sa ďalšia stránka pridať nedá' "$T/kn.html" && [ ! -f "$KONCEPT" ] && echo 1)"
done
t "nová stránka s rodičom ako pole: odmietnutá" "$(ke -d 'a=kat-nova&rodic[]=k01' --data-urlencode 'menu=Útok' --data-urlencode 'nadpis=Útok na katalóg' | grep -q 'Vyberte, kam stránka patrí' && [ ! -f "$KONCEPT" ] && echo 1)"
t "nová stránka so značkami v názve: odmietnutá vetou, nič sa nerozpracuje" "$(ke -d "a=kat-nova&rodic=$KID" --data-urlencode 'menu=<img src=x onerror=alert(1)>' --data-urlencode 'nadpis=Útok na katalóg' | grep -q 'nepoužívajte znaky' && [ ! -f "$KONCEPT" ] && echo 1)"
for M in '../../index' '%2e%2e/%2e%2e/sprava' 'stránka/../../x' 'Ⅹ․․／web.config'; do
  ke -d "a=kat-nova&rodic=$KID" --data-urlencode "menu=$M" --data-urlencode 'nadpis=Skúška adresy stránky' > /dev/null
  C4=$(python3 -c 'import json,sys
d=json.load(open(sys.argv[1]))["data"]["katalog"]["stranky"]; print(d[-1]["cesta"])' "$KONCEPT" 2>/dev/null)
  t "nová stránka s názvom „$M“: adresa ostane v priečinku rodiča ($C4)" "$(echo "$C4" | grep -qE '^katalog/sypke-zmesy/[a-z0-9-]+\.html$' && echo 1)"
  rm -f "$KONCEPT"
done
t "skryť, zobraziť, posunúť a odstrániť stránku s podvrhnutým id: odmietnuté, nič sa nerozpracuje" "$(ke -d 'a=kat-skryt&verzia=0' --data-urlencode 'id=../../x' | grep -q 'neexistuje' && ke -d 'a=kat-zobrazit&id[]=k01&verzia=0' | grep -q 'neexistuje' && ke -d 'a=kat-strom-posun&id=k999&smer=-1&verzia=0' | grep -q 'neexistuje' && ke -d 'a=kat-zmazat&id=k999&verzia=0' | grep -q 'neexistuje' && [ ! -f "$KONCEPT" ] && echo 1)"
t "odstrániť viditeľnú stránku: odmietnuté (najprv skryť)" "$(ke -d "a=kat-zmazat&id=$KID&verzia=$KV" | grep -q 'Odstrániť sa dá len skrytá stránka\|Stránka má podstránky' && [ ! -f "$KONCEPT" ] && echo 1)"
ke -d "a=kat-skryt&id=$KID&verzia=$KV" > /dev/null
t "odstrániť skrytú stránku s podstránkami: odmietnuté" "$(ke -d "a=kat-zmazat&id=$KID&verzia=$((KV+1))" | grep -q 'Stránka má podstránky' && echo 1)"
rm -f "$KONCEPT"
J=$(curl -s -b "$C" -F "_t=$(tok "$C")" -F 'a=fotka-nahrat' -F 'miesto=kat:nova:../x' -F 'pole=kat_foto' -F "foto=@$FOTO;type=image/jpeg" "$NAHRAT")
t "nahratie fotky novej stránky na miesto mimo zoznamu: odmietnuté" "$(echo "$J" | grep -q '"ok":false' && echo 1)"
t "úkony štruktúry katalógu nič nezverejnili" "$([ "$(zaloh)" = "$Z0" ] && echo 1)"
echo "23. vlny prípravy starých stránok: neprihlásený ani odoslaný formulár nikdy nepripravuje"
# nová správa s ďalšími vlnami (skúšobné vlny 7 a 8, pomalý server: jedna vlna na jedno otvorenie) na webe, ktorý má vlny 4 až 6.
# Prihlásenie a token formulára sú ešte zo starej správy: každé prihlásené otvorenie novej by už pripravilo vlnu.
curl -s -b "$C" "$B/sprava/index.php?s=pomoc" | grep -q 'Ako to funguje' || { T1=$(tok "$C"); curl -s -L -b "$C" -c "$C" -o /dev/null --data-urlencode "heslo=$HESLO" -d "_t=$T1&a=prihlasit&meno=Mário" "$B/sprava/index.php"; }
PRIHLASENY=$(curl -s -b "$C" "$B/sprava/index.php?s=pomoc" | grep -c 'Ako to funguje'); TP=$(tok "$C" '?s=viac')
stop
php "$R/sprava/testy/skusobne-vlny.php" "$T/host/www" > /dev/null
start "RS_VLNY=1 RS_CAS_VLNY=0"
vlna() { python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get("migracia",{}).get("verzia"))' "$T/host/sprava-data/data/verzia.json"; }
uvod() { sha256sum "$T/host/www/index.html" "$T/host/www/sluzby.html" | cut -c1-64 | tr -d '\n'; }
t "pred skúškou: web má vlnu 6 a majiteľ je prihlásený" "$([ "$(vlna)" = 6 ] && [ "$PRIHLASENY" -ge 1 ] && [ -n "$TP" ] && echo 1)" "vlna $(vlna)"
Z0=$(zaloh); U0=$(uvod); V0=$(vlna)
CA="$T/c-anonym.txt"
for A in "/sprava/" "/sprava/index.php" "/sprava/index.php?s=historia" "/sprava/index.php?s=kontrola" "/sprava/index.php?s=obnova"; do curl -s -b "$CA" -c "$CA" -o /dev/null "$B$A"; done
t "neprihlásené otvorenie správy nepripraví žiadnu vlnu (verzia, História aj stránky bez zmeny)" "$([ "$(vlna)" = "$V0" ] && [ "$(zaloh)" = "$Z0" ] && [ "$(uvod)" = "$U0" ] && echo 1)"
t "neprihlásená stránka nie je obrazovka Pripravujem správu" "$(curl -s -b "$CA" "$B/sprava/" | grep -q 'Pripravujem správu' || echo 1)"
t "Vrátiť prípravu opravy 4 bez tokenu → 403" "$([ "$(kod -b "$C" -d 'a=migracia-vratit-opravu' $B/sprava/index.php)" = 403 ] && echo 1)"
TA=$(tok "$CA"); curl -s -L -b "$CA" -c "$CA" -o "$T/vrat.html" -d "_t=$TA&a=migracia-vratit-opravu" "$B/sprava/index.php"
t "Vrátiť prípravu opravy 4 bez prihlásenia (s platným tokenom): prihlasovacia stránka, nič sa nevráti" "$(grep -q 'name="heslo"' "$T/vrat.html" && [ "$(zaloh)" = "$Z0" ] && [ "$(uvod)" = "$U0" ] && echo 1)"
# odoslaný formulár prihláseného (POST) nikdy nepripravuje: príprava beží len pri otvorení obrazovky
t "odoslaný formulár prihláseného (platný token) nepripraví žiadnu vlnu: odpoveď je presmerovanie, verzia ostáva" "$([ "$(kod -b "$C" -d "_t=$TP&a=nahlad" "$B/sprava/index.php")" = 303 ] && [ "$(vlna)" = "$V0" ] && [ "$(zaloh)" = "$Z0" ] && [ "$(uvod)" = "$U0" ] && echo 1)"
# prihlásený majiteľ otvorí správu: vlny idú po jednej, medzi nimi obrazovka Pripravujem správu (GET, bez skriptu)
P1=$(curl -s -b "$C" -c "$C" "$B/sprava/index.php")
t "prihlásené otvorenie správy pripraví ďalšiu vlnu a ukáže Pripravujem správu (meta refresh, bez formulára)" "$([ "$(vlna)" = 7 ] && echo "$P1" | grep -q 'Pripravujem správu na novú verziu (krok 5 z 5)' && echo "$P1" | grep -q '<meta http-equiv="refresh" content="1">' && ! echo "$P1" | grep -q '<form\|<script' && echo 1)" "vlna $(vlna)"
t "obrazovka Pripravujem má bezpečnostné hlavičky (bez rámov, bez indexovania, bez kešu)" "$(curl -s -D - -o /dev/null -b "$C" "$B/sprava/index.php" | tr -d '\r' | grep -ci '^X-Frame-Options: DENY\|^X-Robots-Tag: noindex\|^Cache-Control: no-store' | grep -q '^3$' && echo 1)"
curl -s -o /dev/null -b "$C" "$B/sprava/index.php"; curl -s -o /dev/null -b "$C" "$B/sprava/index.php"
t "po poslednej vlne je správa na Domove a verejné stránky nemajú značky správy" "$([ "$(vlna)" = 8 ] && curl -s -b "$C" "$B/sprava/index.php" | grep -q 'class="domov"' && ! curl -s "$B/index.html" | grep -q '<!--[bv]:' && echo 1)" "vlna $(vlna)"
stop; start
echo "7. HTTP bez HTTPS na hostingu"
t "kód vyžaduje HTTPS mimo php -S (nie podľa IP)" "$(grep -q "PHP_SAPI === 'cli-server'" "$R/sprava/jadro/Nastavenie.php" && ! grep -q 'REMOTE_ADDR.*127' "$R/sprava/jadro/Nastavenie.php" && echo 1)"
echo "Ochrana údajov bez .htaccess (údaje vo webe): správa sa zastaví"
stop
rm -rf "$T/host/sprava-data"; chmod 555 "$T/host"
start RS_BEZ_OCHRANY=1
curl -s $B/sprava/ > "$T/bez.html"
t "údaje vo webe bez ochrany: prvé nastavenie odmietnuté" "$(grep -q 'Server ešte nie je pripravený' "$T/bez.html" && echo 1)"
chmod 755 "$T/host"; stop
echo; echo "Spolu: $OK v poriadku, $ZLE zlých"
rm -rf "$T"
[ $ZLE -eq 0 ]
