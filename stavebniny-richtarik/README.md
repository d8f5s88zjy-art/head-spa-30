# Stavebniny Richtárik, nový web

Modernizovaná verzia webu www.stavebninyrichtarik.sk. Všetky údaje (adresa, telefóny, IČO,
otváracie hodiny, sortiment, značky, akcie, ceny, zľavy 5 % a 3,3 %) aj texty a obrázky
produktov sú prevzaté z pôvodnej stránky, nič nie je vymyslené.

## Čo web obsahuje
- Úvod s vyhľadávaním, akciami, katalógom, zľavami, službami, novinkami a kontaktom. Pás faktov pod fotkami predajne má tri
  prvky: 1997 · Zákaznícka karta (zľava z cien: 5 % pri platbe v hotovosti, 3,3 % pri platbe platobnou kartou a tretí riadok
  „Špeciálne zľavy pre stavebné firmy a živnostníkov“ `.f-firmy` – znenie podľa majiteľa 17. 11. 2026, predtým „ďalšia zľava
  z akciových cien“; jeden prvok, nie dva rovnaké riadky – Lajko 13. 11. 2026) · 40+ značiek; ten istý pás je na O nás (`FAKTY_ONAS`, `.facts.fk`).
  To isté znenie má veta zľavy v `data/cennik.json` (akcie, Leták, karta zliav na Službách), doplnok popisov akcií
  (`texty.popis`, `Seo::AKCIA_DOPLNOK`), Časté otázky a asistent.
  Na širokom okne (od 1300 px, úvod) sú 5 % a 3,3 % vpravo v rade s 1997 a 40+. Čísla zľavy sú na úvode len v tomto páse:
  sekcia Zľavy nižšie („Zákaznícka karta a zľavy pre firmy“) hovorí o karte a špeciálnych zľavách pre firmy, živnostníkov
  a predajne, percentá neopakuje (kontrola 13. 11. 2026).
- Katalóg: 15 kategórií a všetky podstránky pôvodného webu (Pezinské tehelne, Porfix, Ytong,
  Blachotrapez, Tondach, Fakro, Schiedel, Baumit…), bočné menu s výberom kategórie.
- Akcie (15 akcií s letákom a PDF; na 10 z nich ceny z cenníka akcií z 28. 1. 2026 v tabuľke), Novinky (8), Galéria
  (predajňa a sklad a 4 výstavy, lightbox), Služby, Doprava, Časté otázky, O nás, Kontakt, Akciový leták, stránka 404.
- Doprava (`doprava.html`): vlastné autá, doprava po celom Slovensku a podmienky dopravy pri akciách, len fakty
  z pôvodného webu a cenníka, fotka dvora (žiadne auto). Časté otázky (`caste-otazky.html`): 15 otázok, odpovede
  doslova z overenej databázy otázok predajne (časť Texty a SEO).
- Prehliadka predajne priamo na stránke (úvod, sekcia Predajňa, a Kontakt): „Prechádzka predajňou“ – 9 zastávok
  zo skutočných fotiek majiteľa so šípkami na zemi a pásom náhľadov – a druhá záložka „Pohľad z ulice (Google)“
  s rámom Street View vloženým až po kliknutí; nikoho neposielame von (časť Prehliadka predajne).
- Vyhľadávanie v celom katalógu bez ohľadu na diakritiku (`assets/index.json`).
- Asistent na otázky (okno vpravo dole, v náhľade ukážka z overených častých otázok, na ostrom webe len so serverom;
  časť Asistent na otázky a `asistent/README.md`).
- Pokyny majiteľa zo 17. 11. 2026 (e-mail „v prílohe Vám posielam, čo ešte treba zmeniť vo webe“, IMG_0347–0348; Lajko:
  „Budeš robiť, čo chce Mário“), druhá časť (prvá: zakladateľ, znenie karty, fotky katalógu a weby výrobcov):
  - **Názov pri logu s čiernym obrysom** (L1, Mário to žiadal na úvode; lišta je na všetkých stránkach ten istý komponent):
    `.lg-nazov` má osem ostrých tieňov `--obrys` (1 px, telefón vo farebnej téme 1,25 px), vo všetkých troch témach – na
    farebnom alebo svetlom slove (RICHTÁRIK vždy, STAVEBNINY v tmavej téme); čierne slovo STAVEBNINY vo farebnej a svetlej
    téme obrys nemá (čierny obrys na čiernom písme nie je vidieť, len spája písmená a zapĺňa otvory v B a N).
  - **Bez štítku „Skutočná fotka našej predajne v Nitre“** (L2) na úvode aj v uvítaní (`zdroj/uvitanie.*`); fotka ostala.
  - **Galéria bez albumu „Materiál v areáli predajne“** (L19, `data/galeria.json` id `dvor`, šablóna aj oblasť
    `galeria-dvor` sú preč, Python aj PHP); fotky `img/uvod/` ostávajú na úvode.
  - **Služby** (L21, L22, L23): pri službách 3D piktogramy (Výpočet spotreby ← „Zdarma výpočet“, Poradenstvo ←
    „Poradenstvo v stavebninách“, Množstevné zľavy ← „Zľavy“; `SLUZBY_OBR`, oblasť `sluzby-polozky`, priradenie podľa slova
    v nadpise služby), v karte zliav 3D zákaznícka karta, v časti Vlastná doprava auto z grafiky Rozvoz namiesto starých fotiek
    áut `img/p/883–885` (už nie sú v balíku), vo výzve pred pätou „Zavolajte nám“ a „Napíšte nám“ (oblasť `sluzby-kontakt`).
    Od 18. 11. 2026 (Mário: „Služby – doplniť piktogramy… stavebný materiál v celom sortimente, Doprava na stavbu, platba
    platobnou kartou“) majú obrázok aj 01 (mriežka ikon skupín z jeho letáku), 05 (jeho 3D žlté auto s paletami) a 07 (ikona
    VÚB terminálu z letáku, rámik najviac 180 px) – dočasné výrezy, časť Čaká na podklady. Každý obrázok je na stránke raz
    (Iveco Rozvoz len vo Vlastnej doprave, pri službe Doprava na stavbu je žlté auto; „Zdarma výpočet“ len pri službe, výzva
    pred pätou ho už nemá). Otváracie hodiny na Službách nie sú, ich piktogram ostáva na Kontakte.
  - **Miniatúra 3D karty v páse faktov úvodu** (Mário, e-mail 18. 11. 2026 10:38: „…pod ním je názov Zákaznícka karta, sú tam
    tie zľavy – tam treba dať tiež obrázok 3D zákazníckej karty, miniatúra“): `img/ilu/karta-3d-mini-208|312` (ten istý výrez
    ako 3D karta, len menší), v bunke `.f-karta` vpravo hore vedľa „Zákaznícka karta / Zľava z cien“ (telefón 84 px, do 374 px
    72 px, počítač 104 px; od 1300 px vľavo dole pod nadpisom), mierne natočená. Je mimo toku (`position:absolute`), výška
    pásu sa nemení (bez posunu rozloženia); pás je na všetkých šírkach pod prvou obrazovkou, preto `loading="lazy"`, `alt=""`
    (text je hneď vedľa). Oblasť správy `uvod-karta-mini` s tou istou podmienkou ako 3D karta (`GRAFIKA_PRI['karta']`; po
    zmene adresy, PSČ, telefónu alebo e-mailu zmizne, text pásu ostane). Na O nás (ten istý pás, `FAKTY_ONAS`) nie je.
  - **3D zákaznícka karta** (L23, výrez `karta` z IMG_0312, `img/ilu/karta-3d-*`) na úvode (oblasť `uvod-karta`) a na Službách
    namiesto plochej `img/karta-nova-*`; pri inej adrese, PSČ, telefóne alebo e-maile v správe sa ukáže plochá karta
    (`GRAFIKA_PRI['karta']`; plochá karta má tie isté údaje – nová adresa či číslo znamená novú kartu od majiteľa).
  - **3D vizitka v päte každej stránky** (Mário 18. 11. 2026: „celkom dole moju vizitku dať v 3D prevedení“; tá istá vizitka
    ako v albume Galérie, výrez `zdroj/grafika-maria/vizitka.webp`, len zmenšenie a prevod: `img/grafika/vizitka-n` 480 px
    a `vizitka-p-720|960` AVIF/WebP, `nastroje/grafika_maria.sh`): posledná vec na stránke pred copyrightom, vycentrovaná,
    napoly v červenej päte a napoly v čiernom páse, na telefóne celá šírka obsahu, na počítači 440 px; `loading="lazy"`,
    `width`/`height` 960 × 491 (bez posunu rozloženia), po kliknutí veľká `vizitka-v.webp` v lightboxe. Je v oblasti správy
    `pata-grafika` (šablóna `sprava/sablony/pata-grafika.html`, Python `nastroje/vykreslenie.py` aj PHP
    `sprava/jadro/Vykreslenie.php`; na 404 adresy od koreňa) a ukáže sa len pri zhode mena majiteľa, ulice, PSČ, pevnej
    linky, mobilu a e-mailu (`GRAFIKA_PRI['vizitka']`, tie isté kľúče ako `plati_pri` vizitky v `data/galeria.json`) – po
    zmene niektorého z nich v správe zmizne zo všetkých stránok a päta ostane bez nej. Názov oblasti nemá slovo „vizitka“
    (e2e test kontroluje, že po zmene kontaktu na Galérii slovo „vizitka“ nie je).
  - **Tabule 3D** (L24): vysoká tabuľa (adresa, telefóny, e-mail, otváracia doba) na Kontakte v karte Predajňa a sklad (oblasť
    `kontakt-tabula`, len pri zhode údajov `GRAFIKA_PRI['tabula']`), široká „RICHTÁRIK Stavebniny“ na O nás pod fotkou predajne
    (`TABULA_ONAS`, bez údajov); obe ostávajú aj v Galérii. Opravené akciové letáky zatiaľ nemáme (Pre Mária).
  - Overené bez zmeny: auto na Doprave (L20), ilustrácia dlaždice Podhľady a PVC (L18); ilustrácia „Dlažby + obklady“ v štýle
    série (L17) chýba – Pre Mária. 3D názvy „RICHTÁRIK STAVEBNINY“ a obrázok s miestom 3D karty (prílohy e-mailu) nemáme.

## Ako sa web stavia
- Zdroj: `zdroj/pages.json` (obsah 83 stránok pôvodného webu) a `zdroj/obrazky.json`
  (rozmery obrázkov). Fotky produktov sú v `img/p/`, fotky z galérie v `img/g/` a `img/gt/`,
  PDF v `pdf/`, dokumenty Schiedel (.doc) a montážne video Onduvilla (MP4) v `subory/` – všetky súbory
  pôvodného webu sú na novom webe lokálne, odkazy sú relatívne.
- Generátor: `python3 build.py` (potrebuje lxml) prepíše všetky podstránky, `404.html`, `sitemap.xml`, `robots.txt`
  a `assets/index.json` (index hľadania). Úvod `index.html` negeneruje (časť Údržba).
  Texty podstránok, popisy kategórií a akcií sú v konštantách na začiatku `build.py`; úvod sa mení ručne.
- `popisy.py` má popisky 48 značiek napísané len z pôvodného sortimentu; karta značky
  má fotku (z podstránky alebo z kategórie), logo, popisok, rozbaľovací celý sortiment
  a odkaz na podstránku. Produkty bez fotky dostanú značkovú dlaždicu.
- `obsah.py` rozloží HTML pôvodného webu na bloky (produkt s parametrami a PDF, nadpis,
  text, zoznam, obrázky, logá, tabuľka, značky, galéria) a vykreslí ich ako moderné
  komponenty: produktové karty, karty značiek, kroky s obrázkom, figúry s popiskom.
- Štýly a skripty: `assets/site.css`, `assets/site.js` (menu, záloha objavovania blokov pri skrolovaní pre prehliadače
  bez časovej osi posunu, počítadlá, vyhľadávanie, zbalená päta na telefóne, lightbox s listovaním a popiskami – systémové Späť ho zatvorí a neodíde zo stránky, veľmi
  široký obrázok (banner) je na telefóne vo výške súboru a posúva sa prstom do strán (`.lb-siroky`) –, pás
  značiek s tlačidlom Zastaviť pohyb) a skript prechodov medzi stránkami v `<head>` (zdroj `zdroj/prechody.js`). Úvod je prvá obrazovka v štýle pôvodného webu: veľký nápis na fotke, tma len pod textom, fotky sa striedajú (časť Úvod nižšie). Celý web je svetlý
  (papier, malta, betón, tmavý text, tehlová ako akcent): lišta, spodná lišta, menu, päta aj lightbox. Každá podstránka
  má svetlú hlavičku s ostrou fotkou v ráme (`HLAVICKA_FOTO` v `build.py`), skutočné fotky dvora pri tovare, ktorý
  ukazujú. Pohyb celého webu (prechody medzi stránkami, odhalenia pri posune, ovládacie prvky) je v časti Pohyb
  a prechody nižšie.
- Predajné texty: hlavička každej kategórie má vlastnú vetu (`HOOKY` v `build.py`) len z faktov
  pôvodného webu (sklad, doprava, výpočet spotreby zadarmo, zľavy).
- `texty.py`: nadpisy H1, titulky a popisy stránok pre vyhľadávače (`STRANKY`), záväzné názvy značiek
  (`NAZVY_ZNACIEK`), opisy obrázkov (`OBR_ALT`, `GALERIA_ALT`) a úprava písania v textoch zdroja (typografia,
  jednotky, verzálky, preklepy). Pravidlá sú v časti Texty a SEO.
- `img/logo-rs-360|720.png|webp` je nové logo RS od majiteľa (9. 11. 2026, vyčistené zo snímky obrazovky, originál si
  žiadame; staré `logo.png` a `logo-white.png` sú zo stromu preč), fotky predajne a tovaru v `img/predajna/` a `img/uvod/`
  sú od majiteľa, ilustračné fotky kategórií sú z Pexels (`img/FOTKY.md`), kým sa nenafotí ďalší tovar; hlavička Porfixu
  (katalóg aj akcia) je od 13. 11. 2026 fotka výrobcu z porfix.sk – **pred spustením súhlas Porfixu** (`img/FOTKY.md`). Nová fotka sa uloží pod novým názvom (obrázky majú na hostingu cache na rok, časť Údržba).
- Propagačné grafiky majiteľa (e-maily zo 16. 11. 2026; `img/ilu/` a `img/grafika/`, pôvod a zoznam v `img/FOTKY.md`).
  Lajko 16. 11. 2026: na webe majú byť **všetky** Máriove obrázky (38) a v dlaždiciach skupín tovaru ilustrácie namiesto
  fotiek; skutočné fotky ostávajú po rozkliknutí skupiny. Kde sú:
  - **dlaždice skupín tovaru** na úvode a v Katalógu (`dlazdice()` v `build.py`, `.cats`): 15 ilustrácií, jednotná mriežka
    5 / 3 / 2 stĺpce so štvorcovým obrázkom (z ilustrácie sa nič neorezáva), prvá dlaždica je na telefóne naležato. Dlažby
    a ploty majú zatiaľ Máriov obrázok dlažby iného štýlu (`dlazby-*`), výmena za sériový 1 : 1 pod tým istým menom.
    Blok `.cats` v ručnom `index.html` je výstup `dlazdice('index.html', cisla=True)`. Hlavičky kategórií
    (`HLAVICKA_FOTO`, `KAT[..][4]`; od 17. 11. 2026 pri 10 kategóriách Máriove fotky `KAT_FOTO`), fotky tovaru a galéria
    majú ďalej skutočné fotky;
  - výzva „Potrebujete cenu na konkrétne množstvo?“ (`.kat-cta.ilu`) na 15 stránkach kategórií (`KAT_ILUSTRACIA`; podstránky
    značiek ju nemajú) a Poradenstvo vo výzve „Nenašli ste, čo hľadáte?“ v Katalógu (`.sort-note.ilu`);
  - karty Zavolajte nám a Napíšte nám na Kontakte (oblasť `kontakt-karty`, `.kk2`) a hodiny v karte Otváracie hodiny
    (oblasť `hodiny-kontakt`, `.khod-obr`) a vysoká tabuľa v karte Predajňa a sklad (oblasť `kontakt-tabula`, `.ktab`);
    na Službách od 17. 11. 2026 „Zdarma výpočet“, Poradenstvo a ikona zliav (s podmienkou) pri službách (oblasť
    `sluzby-polozky`, `.srv-obr`), 3D zákaznícka karta v karte zliav (oblasť `sluzby-zlavy`, `.kat-cta.zl`), auto Rozvoz vo
    Vlastnej doprave a „Zavolajte nám“ s „Napíšte nám“ vo výzve pred pätou (`page(cta_obr=…)`, oblasť `sluzby-kontakt`,
    `.cta-ik`); 3D karta aj na úvode (oblasť `uvod-karta`) a široká tabuľa na O nás (`TABULA_ONAS`);
  - auto z obrázka „Rozvoz stavebného materiálu“ na Doprave vedľa štyroch bodov a na Službách (`rozvoz_figura()`, `.rozvoz`): výrez **bez nápisu**, lebo jeho
    druhý riadok má „AVIA 3t“ a Avia je 3,5 t (výrez je mnohouholník, roh s nápisom je priehľadný – `nastroje/grafika_maria.sh`; rámik má pod ním odtiene podlahy
    obrázka, aby roh nebol vidno ako svetlejší klin);
  - dva letáky a dva bannery na stránke Leták v časti „Letáky a bannery“ (oblasť `galeria-letaky`) a logá, tabule, vizitka,
    zákaznícka karta v albume „Logo a firemná grafika“ (7 položiek; päť piktogramov iného štýlu Mário 18. 11. 2026 dal z Galérie
    zmazať, žlté auto je odvtedy pri službe Doprava na stavbu) na konci Galérie, za fotkami predajne
    a výstav (oblasť `galeria-grafika`): náhľady v rámikoch 4 : 3 zarovnaných hore (letáky dva v rade ako susedné časti
    stránky, album šesť v rade), po kliknutí veľký obrázok. Obrázok nahraný v správe má v rámiku šírky 600 a 1 200 px
    (`srcset`, `sizes`). Položky sú v `data/galeria.json` (albumy `letaky`, `grafika`, prenesené
    `nastroje/export_grafika.py`), správa ich vie skryť, nahradiť, popísať a posunúť. Letáky a bannery majú preklepy –
    Lajko o nich vie; opravená verzia od Mária sa vymení cez „Nahradiť inou fotkou“ v správe, alebo novým výrezom do zdroja
  (pod tým istým menom len kým web nie je na hostingu, potom pod novým menom – cache na rok; `img/FOTKY.md`).
  **Obrázok s údajom nesmie klamať:** hodiny, ikona zliav, tabuľa s kontaktom, vizitka, karta a oba letáky sa vykreslia len
  vtedy, keď údaje v `data/firma.json` a `data/cennik.json` sú tie, ktoré majú v sebe (`GRAFIKA_UDAJE` v `build.py`,
  `udaje_platia()` v `nastroje/vykreslenie.py` aj `sprava/jadro/Vykreslenie.php`, pri položkách albumov pole `plati_pri`);
  po zmene v správe obrázok zmizne a text ostane. Pri zľave sa kontrolujú celé spojenia „5 % pri platbe v hotovosti“
  a „3,3 % pri platbe platobnou kartou“ (zmena jediného čísla obrázok skryje); zákaznícka karta má v podmienke aj PSČ.
  „Horné Krškany“ na karte a letáku sa nekontroluje (časť obce sa v správe nemení). Všetky sú lenivé, nikde nie sú LCP; opisy (alt) v `texty.OBR_ALT`
  (`ilu:<názov>`), pri albumoch v dátach (`popis`). Zdroj `zdroj/grafika-maria/` (38 výrezov) a výroba
  `bash nastroje/grafika_maria.sh` (len orez, zmenšenie, doostrenie; nič nad skutočný detail snímok).
- Karty značiek v kategórii (`obsah.py` `_brand`, fotka v `popisy.py` `ZNACKY`): vlastná fotka (z pôvodného webu `p/ID`,
  Máriova `predajna:<názov>` alebo ilustračná z `img/`), inak **logo značky na bielom poli** (`.zm.logo`), bez loga len text
  (`.znacka.bez`). Fotka kategórie sa na kartách neopakuje – je v hlavičke stránky (do 13. 11. 2026 mala Izolácia tú istú
  fotku 10× za sebou, sadrokartón 3×).
  **Odkaz „Web výrobcu“ a logá podľa majiteľa (e-mail 17. 11. 2026):** `popisy.WEB_ZNACIEK` má prednosť pred adresou
  z pôvodného webu (`zdroj/pages.json` sa nemení, je záznamom pôvodného webu), `None` = karta bez odkazu (Parabit);
  `popisy.LOGA_ZNACIEK` dá karte logo z `img/logo/` s vlastným opisom (Stadreko na Komínových systémoch aj na Dlažbách
  namiesto loga Qatro `img/p/52`, RG plast deva pri Easytherm na Izolačnom materiáli). Adresy: Univerbau (Sypké zmesi aj
  Fasádny systém) `http://www.univerbau.sk` – https tam má certifikát len pre `univerbau.sk`, preto http –, Betonárka
  Nadlice `https://www.betonarkanadlice.sk`, Tondach `https://www.wienerberger.sk`, City Stone Design
  `https://www.citystonedesign.sk`, Stadreko `https://www.stadreko.sk`, Schiedel `https://www.schiedel.sk`, Yssel Steel
  `https://www.yssel.sk`, Masonite `https://www.masonite.com`, Slovakia Trend `https://www.stendpro.sk` (17. 11. 2026 sa
  z tohto prostredia nedal otvoriť – overiť v prehliadači), DS Haco `https://www.hacoslovakia.sk` (robotovi vracia 403).
  Ostatné adresy sú z pôvodného webu.

## Téma podkladu: farebná (predvolená), svetlý papier a tmavá „čierno-biela“

**Čierno-bielo-červená paleta (Lajko 17. 11. 2026: „urob to celé do čierno-bielo-červenej“).** Farby rozhrania všetkých
stránok vo všetkých troch témach (lišta, menu, päta, uvítanie, karty, tlačidlá, štítky, pásy sekcií, hľadanie, lightbox,
asistent, 404, Ochrana údajov, `theme-color`) sú len biela, čierna, neutrálne šedé (R = G = B) na linky, vedľajší text
a striedanie pásov a červená loga RS, zmeraná z `img/logo-rs-720.png` (najčastejší pixel `#d93439`), v štyroch odtieňoch
toho istého tónu (358°):

| odtieň | použitie | kontrast |
|---|---|---|
| `#d93439` (`--brick`, `--f-cervena`) | tlačidlá s bielym písmom, veľké písmo (názov v lište, „Za super ceny.“, percentá), linky, grafika | biela na nej 4,67 : 1 |
| `#b42226` (`--b-cervena`, `--brick-txt`, `--brick-dk`, `--brick-hover`) | lišta, päta a pás zliav na úvode (od 18. 11. 2026, biele písmo), malé červené písmo na svetlom, tlačidlo pod myšou | biela na nej 6,57; na bielej 6,57, na `#e0e0e0` 4,98 |
| `#921b1f` | tmavší stav pod myšou (šípky prechádzky) | – |
| `#e57679` (`--brick-svetla`, `--brick-pale`) | malé červené písmo na čiernom (päta, tmavá téma) | na `#111` 6,47, na `#2b2b2b` 4,85 |

Béžové, krémové, pieskové a teplosivé tóny (`#faf8f4`, `#f6eee4`, `#efe3d5`, `#f3f0ea`, `#e6e2dc`, `#dcd7cf`, `#141210`,
`#181614` …) a ružové plochy sú preč; ružové podklady (`--brick-lt`) sú neutrálne šedé a červený akcent nesie linka alebo
písmo. Fotky, Máriove grafiky, logá značiek a mapa sa nemenia (sú to obrázky). **Výnimka:** podklad `.rozvoz` pod
priehľadným rohom grafiky Rozvoz má modrosivé odtiene podlahy obrázka (8 farieb, `site.css`); pri výmene obrázka treba
podklad prepočítať z jeho okraja a upraviť výnimku `PALETA_VYNIMKY` v `build.py`. Správa obsahu (`sprava/` rozhranie) má
svoje farby a kontrola ju nečíta.
- **Kontrola:** `build.py` (`kontrola_farieb`, za kontrolou textov) prejde verejné CSS, JS a HTML (stránky, `zdroj/`, kostry
  stránok správy `sprava/kostry`, manifest) a každú zapísanú farbu (`#rgb`, `#rrggbb`, `#rrggbbaa`, `%23…` v dátových SVG,
  `rgb()`/`rgba()`) porovná s paletou (`PALETA_CERVENE` + neutrálne + úplne priehľadné); vypíše „kontrola farieb: OK“ alebo
  `POZOR` so súborom a riadkom.
- **Kontrola lišty a päty** (`kontrola_listy_paty`, za kontrolou farieb): z kaskády `site.css` (špecificita, poradie, `@media`
  podľa šírky) zistí víťazný podklad lišty `header.top` (aj lepkavej po posune), päty a spodnej lišty telefónu pre všetky tri
  témy, šírky 360 / 800 / 1440 px, úvod aj podstránku – lišta a päta musia byť `#b42226`, spodná lišta `#141414`
  (`LISTA_PATA`); `theme-color` každej stránky a manifestu = `FARBA`; na každej stránke s pätou je oblasť `pata-grafika`
  tesne pred pásom s copyrightom a v nej (kým platia údaje `GRAFIKA_PRI['vizitka']`) 3D vizitka s `width`/`height`,
  `loading="lazy"`, opisom a existujúcimi súbormi; Ochrana údajov má červený pás hore a dole; `404.html` má všetky adresy
  od koreňa (`href`, `src`, `action`, `poster` a každú adresu v `srcset`, `adresy_404_relativne`) – servíruje sa na ľubovoľnej
  hĺbke a relatívny `srcset` loga v lište sa na vnorenej adrese (`/katalog/nic/zle.html`) rozbil (skeptik M5 D1, opravené
  18. 11. 2026 v `build_404`; PHP 404 prekresľuje len oblasti `pata-grafika` a `hodiny-pata`, tie majú adresy od koreňa). Vypíše „kontrola lišty
  a päty: OK (… 3D vizitka v päte 77 stránok)“ alebo `POZOR` s témou, šírkou a víťazným pravidlom.
- **Tokeny** (`:root` = svetlá, `html[data-tema="farebna"]`, `html[data-tema="tmava"]`): farebná – stránka `--paper #f5f5f5`,
  karty `#fff`, malta a hlavičky podstránok `#ebebeb`, betón `#e0e0e0`, linky `#d4d4d4`, písmo `#1a1a1a` / `#383838` /
  vedľajšie `#595959`; lišta a päta vo všetkých témach `#b42226` s bielym písmom, pás s copyrightom a čierne scény `#141414`
  (karty akcií na čiernej `#1f1f1f`, malé červené písmo na čiernej `#e57679`); svetlá – stránka biela,
  malta `#f5f5f5`, betón `#ebebeb`, linky `#dbdbdb`, písmo `#141414` / `#5c5c5c`; tmavá – podklad `#111`, pásy `#1a1a1a`,
  karty `#1c1c1c` / `#262626`, linky `#2e2e2e`, písmo `#f5f5f5` / `#d6d6d6` / `#b3b3b3`. `--prgb` / `--irgb` (RGB podkladu
  a písma pre priesvitné lišty a jemné linky) sú neutrálne.
- **Červená lišta a päta (Mário 18. 11. 2026, e-mail „treba opravit“: „vrchná aj spodná časť stránky bude červená“)** vo
  všetkých troch témach a na všetkých stránkach (blok „Červená lišta a päta“ v `site.css` za časťou Farebná téma): lišta
  `#b42226` so 4 px čiernou linkou dole, znak RS na svojej čiernej doske, názov biely s čiernym obrysom, položky menu biele
  (aktuálna a pod myšou s bielym podčiarknutím – čierne by malo len 2,8 : 1), telefón čierne tlačidlo; päta `#b42226` so 4 px
  čiernou linkou hore, celé písmo biele, dole čierny pás cez celú šírku s copyrightom a na rozhraní päty a pásu **3D vizitka
  majiteľa** (nižšie); spodná lišta telefónu čierna s červenou linkou hore, Zavolať červené, Cenová ponuka biela; menu na
  telefóne svetlé (v tmavej téme tmavé) s červeným pásom hore. Na počítači má päta hore 44 px (inak 52). `theme-color`
  a manifest `#b42226` vo všetkých témach. Ochrana údajov (bez lišty a päty webu) má hore a dole červený pás s čiernou
  linkou, 404 má lištu a pätu webu. Pás pod bránou uvítania za spodnou lištou telefónu je čierny (`zdroj/uvitanie.css`).
- **Farebná téma (predvolená): rozloženie farieb ako prvý návrh** (Mário 18. 11.: „rozloženie farieb červená, biela, čierna
  bude zhruba tak rozložené ako … prvý návrh“, commit d7119bd4 z 28. 9. 2026). Úvod zhora: červená lišta, tmavý úvod s fotkou,
  **čierny** pás čísel (percentá červené), svetlý pás značiek, svetlý katalóg, svetlý pás Doprava, **čierne** Akcie (karty
  `#1f1f1f`, štítky červené), **červený** pás zliav so zákazníckou kartou na čiernej podložke (jediná veľká červená plocha
  tela), biele služby a novinky, svetlošedé O nás, biela prehliadka, **čierny** kontakt, biela výzva s čiernou linkou,
  červená päta. Podstránky: čierna hlavička (omrvinky, nadpis, fotka v ráme s tvrdým červeným tieňom), svetlý obsah, box
  zákazníckej karty čierny (Služby, skupiny), červená päta. Poradie sekcií sa nemenilo. Ak by bolo „moc červenej“, stačí pás
  zliav prepnúť na čierny (jedno pravidlo; úvod potom 6,9 % červenej ako prvý návrh). **Svetlá téma** má okrem červenej
  lišty a päty telo svetlé (výzva pred pätou biely pás s červenou linkou hore), **tmavá téma** telo čierne. Úvod je vo všetkých
  témach rovnaký (čierny pás s fotkou, časť Úvod).
- **Merania 18. 11. 2026** (`richtarik/mario5/zapis/`, `nastroje/podiel-snimky.cjs` a `porota/nastroje/podiel.py`: červená
  R > 140, R − G > 70, R − B > 70; čierna jas < 0,13; biela jas > 0,85 a neutrálna; celé stránky farebnej témy, „obmedziť
  pohyb“; červená / čierna / biela v %): úvod 1440 prvý návrh 7,1 / 20,5 / 50,0, BAZA c77fe70f 1,9 / 8,0 / 69,0, teraz
  11,8 / 20,3 / 46,7; úvod 390 prvý návrh 7,3 / 17,0 / 49,0, BAZA 3,0 / 9,0 / 66,4, teraz 8,9 / 25,2 / 44,2; Služby 1440
  BAZA 1,6 / 17,6 / 69,4 → 18,9 / 19,7 / 50,8, Služby 390 2,3 / 15,3 / 63,8 → 10,6 / 18,2 / 53,0. Červenej je o 4–5 bodov viac
  ako na prvom návrhu – to je červená lišta a päta, ktoré Mário chce; čierna a biela sedia s prvým návrhom.
- **Merania 17. 11. 2026** (`richtarik/staryuvod/zapis/`, `nastroje/snim.mjs` a `mer.py`, ako 16. 11.: tmavé = L < 35 %,
  svetlé = L > 80 %, červená = maska HSV; 390 × 844 a 1440 × 900, „obmedziť pohyb“; BAZA 2ea16df7 → teraz): **červená
  nie je vyššia** – farebná téma, úvod priemer na obrazovku cez celú výšku telefón 7,1 → 6,9 %, počítač 3,1 → 3,0 % (strop
  zo 16. 11.: 7,5 a 3,3 %), prvá obrazovka úvodu 12,7 → 9,3 % a 6,8 → 4,7 %; ostatné stránky bez zmeny (Katalóg 6,9 / 3,1 %,
  Kontakt 6,8 / 3,4 %). Svetlá téma po zrušení červenej výzvy: Služby 12,7 → 5,0 % (telefón) a 18,3 → 1,8 % (počítač),
  Katalóg 10,1 → 5,1 % a 17,3 → 2,1 %, svetlé plochy na podstránkach +4 až +15 bodov. Prvá obrazovka úvodu je čierny pás (tmavé 12 → 67 %
  na telefóne, 10 → 77 % na počítači) – zámer, ako na pôvodnom webe; zvyšok stránky je svetlý ako predtým. Béžových pixelov
  (R ≥ G ≥ B, R − B 4–40, jasné; `nastroje/podiel.py`) je na celých stránkach ≈ 2,9 % (predtým 48–67 % vo farebnej a svetlej téme), zvyšok sú fotky; svetlá téma má
  na celých stránkach 83–86 % svetlých plôch (predtým 75–78 %) a 1,2–2,2 % červenej (predtým 9,8–10,2 %). Pri zmene farieb meranie
  zopakovať.
- **Kontrast AA** všade (aj fokus, stavy pod myšou, zakázané): malé písmo ≥ 4,5 : 1, veľké a ovládače ≥ 3 : 1; na červenej
  loga je písmo vždy čisto biele (priesvitné by malo 4,0); fokus je obrys `--brick` 3 px (na tmavom a v úvode biely, v tmavej
  téme na škáre `#e57679`).

Web má tri varianty podkladu z jedných komponentov cez tokeny v `assets/site.css`. **Predvolená je farebná téma**
(Lajo 10. 11. 2026: majiteľ chce farebný podklad podľa svojho nového loga s názvom a zákazníckej karty): atribút
`data-tema="farebna"` je priamo v `<html>` každej stránky (`build.py` konštanta `TEMA`, `index.html`,
`asistent/ochrana-udajov.html`), takže web je farebný aj bez JavaScriptu a nič sa neprekresľuje. Svetlý papier (bez
atribútu) a tmavá „čierno-biela“ (`data-tema="tmava"`) ostávajú len na porovnanie.

**Scény a mechanizmus farebnej témy** (časti „Farebná téma“ a „Červená lišta a päta“ v `site.css`): lokálne tokeny má
červená scéna (lišta, päta a pás zliav na úvode; `--b-cervena` `#b42226`, biele písmo, čierne akcenty), čierna scéna (pás
čísel, akcie a kontakt na úvode, hlavička podstránky, box zákazníckej karty, spodná lišta telefónu; `--b-cierna` `#141414`,
tokeny ako tmavá téma) a ostrov hľadania. Čierna na červenej je len ozdobná linka, nikdy text ani ukazovateľ stavu. Podklad prechodu medzi stránkami (`::view-transition`) je
po pásoch vo farbe scén novej stránky (`--scena`; skript `zdroj/prechody.js` ich pri `pagereveal` zapíše ako
`background-image` do malého `<style id="vt-pozadie">`), aby päta ani pásy pri prelnutí nepreblikli inou farbou; pásy
zhasnú, len čo ich nová stránka zakryje (`@keyframes vt-podklad`, 330 ms). Výška lišty je token `--lista-v` (88 px, do
980 px 84 px). Tlač je vždy svetlá (`@media screen`). Asistent má pravidlá tém na konci `assets/asistent.css`,
`asistent/ochrana-udajov.html` vlastné tokeny (rovnaká paleta). Staršie zápisy tokenov (história): `richtarik/svetlejsie/zapis/ZAPIS.md`,
`richtarik/majitel/farebna/TOKENY.md`, `richtarik/majitel/tema/ZAPIS.md`; paleta 17. 11.: `richtarik/staryuvod/navrh-P/NAVRH.md`.

Prepínanie: skript `zdroj/tema-head.js` (build.py `TEMA_HEAD`, v `index.html` ho vkladá `python3 -I zdroj/tema_vloz.py .`,
v `asistent/ochrana-udajov.html` značky `<!--tema-->`) beží v `<head>` pred štýlom: `?tema=svetla` odoberie atribút
(svetlý papier), `?tema=tmava` nastaví tmavú, oboje si zapamätá (`localStorage` `tema`), `?tema=farebna` voľbu zruší, bez
parametra platí zapamätaná voľba; `theme-color` neprepína – je `#b42226` (červená lišta) vo všetkých témach (`build.py`
`FARBA`, manifest; do 18. 11. 2026 farebná a svetlá `#ffffff`, tmavá `#111111`). Bez JS,
v ráme bez úložiska alebo so zakázaným úložiskom je web farebný (parameter v adrese funguje aj tam). Ten istý skript
nastaví na `<html>` triedu `js`; bez nej (bez JavaScriptu) sú tlačidlo menu a pole hľadania skryté, lebo by nič nerobili
(navigácia je v päte). Pri tlači sa netlačí spodná lišta, tlačidlo menu, prechádzka ani tlačidlá výziev. Skript prechodov
v `index.html` po zmene `zdroj/prechody.js` obnoví `python3 -I zdroj/prechody_vloz.py .`. Prepínač v rozhraní nie je.
Zápis tmavej témy: `richtarik/majitel/tema/ZAPIS.md` a `TOKENY.md`.

## Úvod
**Prvá obrazovka ako na pôvodnom webe (17. 11. 2026, Lajko: „zachovaj štýl písma a prvú úvodnú [obrazovku] … aj to, že
sa to menilo, ale urob to tak, nech sa to dá ľahko čítať, ale všetko nové tam nechaj“).** Úvod (`index.html`, sekcia
`.uv`) je vo všetkých témach rovnaký: tmavá fotka cez celú šírku a výšku prvej obrazovky (pod lištou, na telefóne aj nad
spodnou lištou) a veľký nápis vľavo dole priamo na nej.
- Text (zo starého webu a z BAZY, nič nové): riadok nad nadpisom „Stavebniny Richtárik, Nitra. Od roku 1997“ (`.uv-nad`,
  červená linka) a H1 „Stavebný materiál v celom sortimente. Za super ceny.“ – Barlow Condensed 800, verzálky, šírka 12ch,
  riadkovanie 0,9, vždy 6 riadkov (STAVEBNÝ / MATERIÁL / V CELOM / SORTIMENTE. / ZA SUPER / CENY.; dvojice „v celom“
  a „Za super“ sú nezlomiteľné `<span class="nz">`). „v celom sortimente.“ je tenší a svetlošedý (`.thin`, 600, `#d9d9d9`),
  „Za super ceny.“ červené loga (`em`, `#d93439`). Veľkosť: telefón 52 px (pri 320 px 49 px, pri 320 × 568 46 px), tablet
  a počítač ako pôvodne `clamp(52px, 9,2vw, 132px)`, najviac toľko, aby sa celý nadpis zmestil na prvú obrazovku
  (1440 × 900: 117 px, 1920 × 1080: 132 px). Každé slovo je `<span class="w" style="--i:n">` (postupný nábeh).
  Pod nadpisom (počítač v pravom stĺpci) ostáva všetko nové: hodiny a adresa zo správy (`<!--s:hodiny-uvod-info-->`, od
  701 px, dnešný deň podčiarknutý), veta zo správy (`<!--s:uvod-lede-->`), Zavolať 0905 622 223, Poslať dopyt, Prezrieť
  katalóg, Aktuálne akcie a vyhľadávanie (biely ostrov; na počítači sa výsledky otvárajú nad poľom, aby boli celé na prvej
  obrazovke). Na počítači je vpravo dole „Skroluj“ (`.uv-cue`, ozdoba, `aria-hidden`).
- Fotky (`.uv-bg`): prvá je Máriova fotka celého dvora predajne (Mário 18. 11. 2026: „treba pridať jednu aj našich
  stavebnín, tú čo vidieť celý stavebný materiál“; `img/uvod/uvod-predajna-*`, zdroj pôvodná snímka 1320 × 990
  v `zdroj/foto-maria/dvor-predajne-13.webp`, bez úpravy tónu; telefón a tablet na výšku `-t-480|580`, počítač `-1082`,
  nezväčšené), za ňou štyri staré fotky z `img/hd` (Pexels, `img/FOTKY.md`) – palety tvárnic, stavba, murári, strecha –
  v `img/uvod/uvod-{palety,stavba,murar,strecha}-*.avif|webp`: počítač a tablet široký výrez `-1280|1920` (strecha `-1230`,
  užší výrez sa nezväčšuje), telefón (do 700 px) vlastný zvislý výrez `-t-480|750` (stavba `-t-710`). Len orez, zmenšenie
  a prevod formátu skriptom `zdroj/uvod_snimky.py`, nič nedokreslené ani tónované. **Výrezy nesmú zasiahnuť žiadne vozidlo:
  na fotke dvora nákladné auto vľavo ani modré nákladné auto v strede dvora (ani posuvník Mailu pri pravom okraji
  snímky), na fotke `hero` nákladné auto a modrý sud, ani palmu na fotke `strecha-praca`** (zakázané oblasti v skripte; `build.py` ich pri každom
  behu overí). Fotka predajne č. 11 a štítok „Naša predajňa“ v prvej obrazovke nie sú (majiteľ 17. 11. 2026: „vymazať“);
  fotka 11 ostáva nižšie na stránke. Film ani auto v úvode nie sú.
- Načítanie: prvá fotka (`.uv-f0`, dvor predajne) je v HTML s `fetchpriority="high"` (LCP; telefón 18–24 KB AVIF,
  počítač 30 KB; jej `<source>` pre telefón platí aj pre tablet na výšku: `(max-width:700px), (orientation:portrait) and
  (max-width:1024px)`), ďalšie štyri (palety, stavba, murár, strecha; `.uv-f1` až `.uv-f4`) sú v `<template class="uv-dalsie">` a `site.js` (časť „úvod: striedanie fotiek“) ich vloží až po načítaní
  stránky a po uvítaní v nečinnom čase; striedanie sa zapne triedou `uv-stridaj`, keď sú dekódované. `sizes` počíta
  s výškou úvodu (široký výrez pokrýva celú výšku).
- Striedanie ako na pôvodnom webe: cyklus 30 s pre päť fotiek (od 18. 11. 2026, predtým 24 s pre štyri), každá fotka ≈ 6 s
  (`@keyframes uv-slide` 0 / 4,8 / 20 / 25,6 %, oneskorenie `.uv-f1`–`.uv-f4` 6/12/18/24 s), prelnutie s jemným priblížením (krivka pôvodného
  `slide`), prvá fotka dosadne s Ken Burns (15 s). Mimo obrazovky a na skrytej karte sa zastaví (`uv-stoj`). Slová
  nadpisu nabehnú za sebou (posun zdola a prelnutie, 1,35 s, krok 105 ms), riadok nad nadpisom, ponuka, hodiny a Skroluj
  vyjdú po nich (trieda `uv-ide` zo skriptu v `<head>`; po uvítaní ich spúšťa skript brány).
- Čitateľnosť – miestny prechod (Lajko 17. 11.: „nech je to viac vidno“): fotka sa nestmavuje celá, tma je len pod
  textom. Nadpis má pod sebou rozmazané schody podľa dĺžky svojich 6 riadkov (`.uv h1::before`, SVG v desatinách em, takže
  sedí na každej šírke): biele riadky 46 %, tenší riadok 56 %, „Za super ceny.“ 90 % čiernej. Riadok nad nadpisom, hodiny,
  ponuka s tlačidlami a odkazmi a Skroluj majú mäkký čierny podklad 57 % (`.uv-nad::after`, `.uv-info::after`,
  `.uv-b::before` na počítači, `.uv-text::before` cez mriežku na telefóne a tablete, `.uv::after`). Celá plocha má len
  jemný prechod pod lištou a pri spodnom okraji (`.uv::before`, najviac 32–36 %); jemný tieň písma navyše. Veľkosť
  nadpisu ostáva (telefón `min(52px, 15.4vw)`, 6 riadkov). Meranie v čase (17. 11. 2026, 32 okamihov celého 24 s kruhu
  striedania vrátane prelínaní × 320/390/768/1440 × tri témy; každý pixel celého písmena vrátane diakritiky voči pixelu
  pozadia za ním, bez tieňa písma, ale s prechodmi a podkladmi; nástroje `richtarik/svetlyuvod/zapis/nastroje/meraj.cjs`
  + `vyhodnot.py kontrast`): biely H1 ≥ 3,55 : 1, tenší riadok ≥ 3,51, „Za super ceny.“ ≥ 3,54 (prah 3), riadok nad
  nadpisom ≥ 5,61, veta ≥ 5,20, hodiny ≥ 5,41, odkazy ≥ 6,62, Skroluj ≥ 8,97 (prah 4,5); tlačidlá majú plný podklad
  (Zavolať biela na `#d93439` 4,67 : 1, pod myšou `#b42226` 6,57 : 1). Fotku je vidno (`vyhodnot.py viditelnost`, farebná
  téma, priemer 8 okamihov): priemerný jas prvej obrazovky 92 z 255 na telefóne 390 a 91 na počítači 1440 (predtým 55 a
  50, pôvodný web 85 a 89); plocha stmavená menej než na 50 %: 46 % a 64 % (predtým 0 % a 7 %, pôvodný web 5 % a 59 %).
  Farby úvodu sú len čierna, biela, šedá `#d9d9d9` a červené z palety.
  Po pridaní fotky dvora predajne (18. 11. 2026; 8 okamihov celého 30 s kruhu × 320/390/768/1440 × tri témy, `CYKLUS=30000
  meraj.cjs` + `vyhodnot.py`, a v reálnom čase `kontrast-cas.cjs` 6 šírok × 3 témy × 18 okamihov): biely H1 ≥ 3,46,
  tenší riadok ≥ 3,36, „Za super ceny.“ ≥ 3,51 (prah 3), malý text ≥ 5,10, tlačidlá 4,67, 0 pod prahom; `potreba.py`
  biely 0,42, tenší 0,52, červený 0,83, malý text 0,53 – terajšie hustoty stačia aj pre túto fotku. LCP úvodu (390,
  Slow 4G, CPU 4×) je fotka dvora `uvod-predajna-t-580.avif` (24 KB).
- **Pri výmene alebo doplnení fotky úvodu** (napr. Máriove fotky do `zdroj/uvod_snimky.py`) treba najprv zmerať, či
  hustoty tmy ešte stačia: hustoty sú stavané na najjasnejšie pixely fotiek a rezerva nadpisu je len asi
  0,5 nad prahom 3 : 1. Pravidlá pre novú fotku: skutočná fotka (nič nedokreslené, netónované, nezväčšené, bez
  doostrenia snímok z e-mailu), žiadne vozidlo ani nič, čo do Nitry nepatrí (zakázané oblasti do `ZDROJE`, aj na
  pozadí), telefónny zvislý výrez aj široký výrez, AVIF aj WebP, prvá fotka v HTML s `fetchpriority="high"` a ostatné
  v `template.uv-dalsie`, v `site.css` cyklus = 6 s × počet fotiek a percentá `@keyframes uv-slide` prepočítané
  (1,44 s prelnutie, 6 s, 7,68 s), v `build.py` zoznam `.uv-f1…` v `kontrola_uvodu`, testy uvítania (`uvitanie-zf.mjs
  kontroly`). Postup merania (pri inom cykle nastaviť `CYKLUS=<ms>`, napr. 30000): `FOTO=1 node meraj.cjs <výstup> 32 novy:<port> 320x568,390x844,768x1024,1440x900
  farebna,svetla,tmava`, potom `python3 -I potreba.py <výstup>` (koľko čiernej treba pod každou skupinou textu; dnes biely
  nadpis 0,41, tenší riadok 0,52, červený 0,83, malý text 0,45–0,53) a `python3 -I vyhodnot.py kontrast <výstup>` (musí byť
  0 pod prahom). Ak treba viac, zvýšiť `fill-opacity` v SVG `.uv h1::before` alebo `--uv-tm` v `assets/site.css`.
- „Obmedziť pohyb“, šetrenie dát a bez JS: jedna fotka bez pohybu, bez nábehu a bez uvítania; text je hneď nepriehľadný
  (bez JS je skryté len pole hľadania, ktoré by nič nerobilo).
- Kód: CSS na konci `assets/site.css` (časť „Úvod v štýle pôvodného webu“), skript `assets/site.js` (striedanie),
  trieda `uv-ide` zo skriptu v `<head>` úvodu. Animuje sa len `transform` a `opacity`.
- Výmena fotky: upraviť výrez v `zdroj/uvod_snimky.py` (nová fotka musí byť skutočná, bez pridaného či ubraného obsahu;
  zakázané oblasti doplniť), spustiť `/usr/bin/python3 -I zdroj/uvod_snimky.py .`, cesty v `index.html` (`.uv-f0`
  a `template.uv-dalsie`) a znova zmerať kontrast v čase. Vypnutie striedania: zmazať `<template class="uv-dalsie">`
  (ostane prvá fotka).
- `build.py` úvod neprepíše: `write()` zápis do `index.html` odmietne. `kontrola_uvodu()` na konci behu overí menu
  a údaje firmy v úvode, jeden H1 „Stavebný materiál v celom sortimente. Za super ceny.“ po slovách `.w` s dvoma `.nz`
  a nad ním `.uv-nad` (bez znaku a názvu firmy v H1; názov je v titulku a v lište práve raz), fotky `.uv-f0` (v HTML,
  `fetchpriority="high"`, fotka dvora predajne `uvod-predajna`) a `.uv-f1` až `.uv-f4` (v `template.uv-dalsie`, palety
  medzi nimi) so striedaním 30 s v `site.css`, existenciu súborov `img/uvod`, výrezy (zakázané
  oblasti), že v prvej obrazovke nie je fotka 11, štítok, rám ani film, og obrázok na všetkých stránkach, žiadny odkaz
  na staré video s autom, že uvítanie v `index.html` sa zhoduje so zdrojom (nižšie) a že rad fotiek „Skutočné fotografie
  – V našej predajni v Nitre“ (`section.zasoba`, dlaždice `.zt`, čakanie `uv-pocka`) na úvode nie je a pod prvou
  obrazovkou ide hneď pás faktov (Lajko 17. 11. 2026: „tento rad fotiek daj preč“).

### Uvítanie „Brána“ pred úvodom
Pri prvej návšteve zákazníka privíta brána s pozdravom „Nitra – Horné Krškany · od roku 1997“ a „Vitajte. Poďte ďalej.“.
Krídla sú čierne ako úvod (vo všetkých témach, jemné svetlé latky, červená spára, „Poďte ďalej.“ na červenom páse) a
rozídu sa rovno nad úvodom (posuvná brána, bez otáčania; na telefóne hore a dole). Fotka v bráne ani štítky už nie sú,
nič navyše sa nestiahne. Hlavička (logo, menu, telefón) a spodná lišta Zavolať / Cenová ponuka sú celý čas nad bránou
a fungujú. Texty sú len z overených faktov.
- Scenár (tempo ×1,5): pozdrav drží 0,57 s od prvého vykreslenia; brána sa otvorí, keď je prvá fotka úvodu (`.uv-f0`)
  dekódovaná (najneskôr 1,35 s po prvom vykreslení, inak rýchla cesta); krídla sa rozídu za 0,75 s, fotka úvodu dosadne
  (1,06 → 1), riadok nad nadpisom a slová nadpisu vyjdú až vtedy, keď sú krídla celkom mimo nich (KZ-01: nikdy nie sú
  prerezané hranou krídla, čas sa vypočíta z rozmerov a krivky clony), potom ponuka. Namerané bez škrtenia: otvorenie
  0,58–0,60 s po prvom vykreslení, krídla mimo za 0,55 s, koniec ≈ 1,5 s od navigácie (telefón 4G CPU 4× ≈ 2,4 s).
- Rýchla cesta: na pomalej sieti (prvé vykreslenie po 1,5 s) alebo keď fotka nie je včas pripravená, brána len
  pozdraví a otvorí sa rovno na úvod (0,44 s), keď je fotka úvodu vykreslená, najneskôr 0,7 s po prvom vykreslení.
- Úvod sa otvára hore (Lajko 11. 11. 2026: „Nech sa stránka otvára na úvode“): pri otvorení zvonka (odkaz z WhatsAppu,
  e-mailu alebo vyhľadávača, napísaná adresa) aj pri obnovení stránky `zdroj/uvitanie-head.js` zahodí kotvu v adrese
  (napr. `#prehliadka` zo staršieho odkazu) ešte pred rozhodnutím o uvítaní a nastaví `history.scrollRestoration =
  'manual'`, takže stránka začne hore na úvode a uvítanie sa ukáže podľa pravidiel nižšie. Sekundu po načítaní a pred
  odchodom sa obnova polohy vráti na `auto`: Späť a Vpred (aj z podstránky) vracajú polohu ako doteraz a kotva
  v odkaze vnútri webu funguje. Kým sa stránka s kotvou načíta, vracia sa hore, len kým sa návštevník neposunie sám
  (koliesko, ťah prstom, klávesy posunu; KZ-05) – okrem polohy, kam ju posunul prehliadač kvôli kotve. Späť a Vpred
  bránu neukážu ani s `?uvitanie`. Vypnutie: `HORE = 0` v `zdroj/uvitanie-head.js` a vložiť bloky (`uvitanie_vloz.py`).
  Skúška: `majitel/uvod-hore/nastroje/k-uvod.mjs` (otvorenie zvonka s kotvou aj bez, `?uvitanie`, obnovenie, Späť
  z podstránky s bfcache aj bez, „obmedziť pohyb“, kotva z vnútra webu).
- Kotvy v stránke (odkaz „Prezrieť predajňu“ → `#prehliadka`): posun riadi `assets/site.js` (`naKotvu`), lebo sekcie
  s `content-visibility:auto` a obrázky načítavané pri posune menia rozloženie počas cesty a plynulý posun prehliadača
  zastal na telefóne obrazovku pred rámom prehliadky. Skript pred cestou vykreslí sekcie (trieda `cv-ciel`, `site.css`),
  v každej snímke znova zmeria polohu cieľa (aj `scroll-padding` a `scroll-margin`) a dôjde presne k nemu za ≈ 0,9 s;
  ťuk, koliesko alebo kláves cestu zastavia, pri „obmedziť pohyb“ skok bez animácie. Adresa dostane kotvu ako nový
  záznam histórie (Späť vráti polohu pred kliknutím, Vpred zase k prehliadke).
- Kedy sa neukáže: druhá návšteva v tej istej relácii (`sessionStorage` `br-videne`), príchod z inej stránky webu,
  Späť, Vpred a obnovenie, šetrenie dát, predvykreslenie, okno menšie ako 300 × 420 px, „obmedziť pohyb“ a bez JS
  (prekryv je v HTML ako prvý prvok `<body>`, bez triedy `br-ide` je skrytý a skript ho odstráni). Vtedy beží dnešný
  úvod (trieda `uv-ide`). `?uvitanie` v adrese ho vynúti aj pri ďalšej návšteve (nie pri „obmedziť pohyb“), napr. na
  ukážku majiteľovi.
- Preskočenie: ťuk, klik, koliesko, kláves (aj Tab), posun, zmena šírky okna alebo skrytie karty. Úvod je hneď
  v konečnom stave a brána sa prelne za 0,16 s; ťuk na zatvorenú bránu nič pod ňou nestlačí, ťuk na Zavolať v lište
  alebo na telefón v hlavičke sa normálne vykoná.
- Asistent na otázky, odložená práca `site.js` (odhalenia, pás značiek…) a striedanie fotiek úvodu čakajú na koniec
  uvítania (udalosť `br-koniec` `{preskocene, rychlo, t}`).
- Prístupnosť a SEO: prekryv má `aria-hidden`, vnútro je `inert` (žiadny fokus, mimo čítačky), samotný prekryv
  zachytí ťuk (inert vrstva by ťuk pustila na odkaz pod ňou). Prvý nadpis v strome je H1 úvodu, obsah úvodu je v HTML
  od začiatku. Pri tlači sa prekryv nezobrazí a úvod je v konečnom stave.
- Poistky: CSS skryje prekryv 4,8 s po zobrazení, aj keby skript zlyhal; skript ho odstráni najneskôr po 9 s.
- Kód: zdroje sú v `zdroj/uvitanie-head.js` (rozhodnutie v `<head>`), `zdroj/uvitanie.css`, `zdroj/uvitanie.html`
  (prekryv) a `zdroj/uvitanie.js` (riadenie, WAAPI). `build.py:uvitanie_bloky()` ich zmenší na 4 bloky v `index.html`
  (štýl a rozhodnutie v `<head>` pred skriptom `uv-ide`, prekryv ako prvý prvok `<body>`, aby bol pozdrav v prvom
  vykreslení, skript za hlavičkou a menu tesne pred `<main>`).
  Po zmene zdroja: `python3 -I zdroj/uvitanie_vloz.py .` (bloky v `index.html` nahradí) a `python3 build.py`
  („kontrola úvodu: OK … uvítanie zo zdroja 1×“; kontrola overí aj `aria-hidden`, `inert`, žiadny nadpis, odkaz,
  výkričník ani štítok označenia asistenta v prekryve, jeho skrytie bez `br-ide` a žiadne `rotate`, `perspective` ani
  `clip-path`).
- Vypnutie: v `zdroj/uvitanie-head.js` `VYP = 1` a vložiť bloky (`uvitanie_vloz.py`), alebo zmazať 4 bloky
  z `index.html` (`<style>` začínajúci `.br{`, skript s `br-ide` v `<head>`, `<div class="br" …>` za `<body>` a skript pred `<main>`)
  a z podmienky skriptu `uv-ide` časť `&&!h.classList.contains("br-ide")`, potom upraviť `kontrola_uvodu()`.
- Test: `richtarik/staryuvod/zapis/nastroje/uvitanie-zf.mjs kontroly` (27 kontrol: značky a časy otvárania, pozdrav,
  krídla, slová nadpisu neprerezané krídlom, počas uvítania len prvá fotka a striedanie až po ňom, čítačka, preskočenie
  do 0,25 s, ťuk nič nestlačí, relácia, kotva, obmedziť pohyb, šetrenie dát, bez JS, tlač, Späť, poistky, šírky 320 – 1920,
  odovzdanie do úvodu, iframe; adresy NOVY, PRED – ten istý web s `classList.add('br-ide')` nahradeným `void 0` – a HOST
  v hlavičke skriptu) a `… vykon` (A/B meranie). Starší `richtarik/dokoncenie/nastroje/uvitanie-zf.mjs` patrí k úvodu
  s fotkou 11 a strihom zásob.

## Pohyb a prechody
**Tempo ×1,5 (10. 11. 2026, majiteľ: pomalšie animácie).** Všetko, čo je predstavenie, má 1,5-násobok pôvodnej dĺžky aj
oneskorenia; odozva na dotyk a myš ostala. Časy uvedené ďalej v tejto časti a v časti Úvod sú pôvodné (×1,0), dnešné sú:

| premenná alebo prvok | pôvodne | dnes |
|---|---|---|
| `--dlzka-dnu` / `--dlzka-dnu-op` (nová stránka) | 360 / 160 ms | 540 / 240 ms |
| `--dlzka-von` / `--dlzka-von-op` (stará stránka) | 180 / 120 ms | 270 / 180 ms |
| `--vt-odstup`, `--vt-odstup-op` | 60 ms | 90 ms |
| `--dlzka-let` (zdieľaná fotka, nadpis, štítok) | 440 ms | 660 ms |
| `--dlzka-strih` / `--dlzka-strih-spat` | 500 / 420 ms | 750 / 630 ms |
| `--dlzka-menu` (opona menu pri prechode) | 360 ms | 540 ms |
| `--dlzka-vstup` (hlavička podstránky) | 620 ms | 930 ms |
| `--dlzka-odh` / `--dlzka-odh-op` (odhalenie pri posune) | 620 / 520 ms | 930 / 780 ms |
| `--dlzka-riadok`, `--dlzka-stredna`, `--krok-cas` | 800, 360, 70 ms | 1 200, 540, 105 ms |
| riadok nadpisu sekcie z drážky, H1 po prechode na telefóne | 560, 440 ms | 840, 660 ms |
| úvod: nábeh slov H1, Ken Burns prvej fotky, striedanie fotiek | 0,9 s (krok 70 ms), 10 s, – | 1,35 s (krok 105 ms), 15 s, 30 s pre 5 fotiek (fotka 6 s) |
| uvítanie Brána (od prvého vykreslenia po koniec) | ≈ 1,6 s | ≈ 2,4 s (`zdroj/uvitanie.js`, `M = 1.5`) |
| **bez zmeny (odozva):** `--dlzka-tlak` 80 ms, `--dlzka-pusti` 160 ms, `--dlzka-hover` 240 ms, `--dlzka-kratka` 180 ms, lightbox, otvorenie menu 300 ms, výsledky hľadania, okno asistenta 360 ms, preskočenie uvítania, rýchla cesta uvítania 440 ms | | |

Prechod stránky tým trvá 0,75–0,8 s (namerané úvod → katalóg 770–795 ms, predtým 560–650 ms); ťuk, klik alebo kláves ho
stále ukončí hneď. Obsah na pohyb nečaká: konečný stav je HTML a CSS, „obmedziť pohyb“ a prehliadač bez JS ho vidia hneď.
Zmeniť tempo: hodnoty v `:root` (`site.css`, časť Pohybový systém, pôvodná hodnota je v komentári pri každej premennej),
časy úvodu v časti „pohyb úvodu“ na konci `site.css`, konštanta `M` v `zdroj/uvitanie.js` a časy v `zdroj/uvitanie.css`
(potom `python3 -I zdroj/uvitanie_vloz.py .` a build).

Jeden pohybový jazyk pre celý web. CSS je v časti „Pohybový systém celého webu“ na konci `assets/site.css` (premenné
dĺžok a kriviek `--dlzka-*`, `--krivka-*`), skript prechodov v `zdroj/prechody.js`. Úplný katalóg (prvok, spúšťač,
trvanie, krivka, rozpočet, správanie pri „obmedziť pohyb“) je v `richtarik/profi/zf/POHYB.md`. Zásady: animuje sa len
`transform`, `translate`, `scale` a `opacity`; nič sa nepripína a posun sa nezamyká; plochy pri prechodoch sú papier
alebo fotka, nikdy tmavá clona; text v okne je po odhalení plne viditeľný (aj v pokoji po posune); bez JS, pri „obmedziť pohyb“ a v prehliadači
bez podpory je všetko hneď v konečnom stave; bez otáčania a poskakovania.

**Uvítanie pred úvodom** (len `index.html`, prvá návšteva v relácii zvonka; podrobne v časti Úvod): pozdrav vyjde
z drážky, každé krídlo svoje slovo (`--krivka-vyjazd`, 0,26 s, spára medzi slovami až potom), krídla brány sa rozídu do strán (`--krivka-clona`, 0,5 s), kamera
vojde na 1,05 (`--krivka-kamera`), štítky vyjdú (`--krivka-vyjazd`, 0,26 s), fotka sa usadí do rámu úvodu (0,52 s,
13 kľúčových snímok ease in-out, len `transform`), prelnutie 90 ms do papiera úvodu, pečiatka „Náš dvor“
(`--krivka-pecat`, jediný prekmit), preskočenie `--dlzka-pusti`. Rozpočet: 0 dlhých snímok počas pohybu brány,
scenár sa vytvorí pozastavený vopred v nečinnom čase a v snímke otvorenia sa len spustí (do 2 ms pri CPU 4×).
Pri „obmedziť pohyb“, bez JS, pri tlači a šetrení dát neexistuje.

**Prechody medzi stránkami** (View Transitions medzi dokumentmi, `@view-transition{navigation:auto}`). Typ určí skript
v `<head>` pri odchode zo stránky (`pageswap`) a odovzdá ho novej stránke (`pagereveal`, `sessionStorage`):
- `dalej` – bežný odkaz a Vpred: postupné odídenie a príchod (priehľadnosť a posun sú oddelené). Stará stránka
  lineárne zmizne za 0–120 ms (posun 8 px hore za 180 ms), nová sa lineárne objaví za 60–220 ms (posun 24 px zdola
  60–420 ms). Texty oboch strán nikdy nie sú spolu nad 0,21 a ich súčet nikdy pod 0,37, lišta stojí: nie je dvojitá
  expozícia ani prázdny papier. Na telefóne potom H1 vyjde z drážky (200–640 ms) a odsek pod ním nasleduje.
- `spat` – Späť v histórii, drobčeky a odkaz Späť: rovnako, smer je opačný.
- `strih` – hlavné menu, menu na telefóne, päta, spodná lišta a tlačidlá úvodu: nová stránka za 0,5 s vyjde zdola ako
  list papiera cez starú, stará len mierne ustúpi (nestmavne, nezmenší sa).
- `strih-spat` – Späť zo stránky, na ktorú sa prišlo strihom (aj z menu): zrkadlo strihu, list za 0,42 s odíde nadol
  a predošlá stránka sa vráti zo svojho ústupu. Vpred strih zopakuje. Typ príchodu si skript pamätá pri každej položke
  histórie (`sessionStorage` `vt:<kľúč>`).
- **zdieľaná fotka** (`foto`): ťuk na dlaždicu katalógu, akcie alebo novinky. Fotka dlaždice za 0,44 s preletí
  a zväčší sa na fotku hlavičky stránky (okno mení veľkosť a orezáva). Pri Späť sa fotka hlavičky zmenší späť do dlaždice
  a dlaždica sa ukáže až na konci letu. Ak je v hlavičke iná fotka ako na dlaždici, počas letu sa prelínajú (typ
  `prelnutie`). Zdieľa sa len prvok, z ktorého je medzi hornou a spodnou lištou viditeľných aspoň 60 % (inak by
  vzlietol spod lišty); inak ide čistý `dalej` alebo `spat`. Od 701 px letí pri dlaždici katalógu aj názov a stane sa
  nadpisom H1 (`nadpis`, len rovnaký text v jednom riadku, letí pod fotkou); odsek pod H1 sa objaví až v posledných
  18 % letu, keď nadpis dosadá. Karta značky v kategórii (tlačidlo Podrobnosti) pošle svoju fotku do hlavičky značky
  (s prelnutím) a od 701 px štítok karty akcie („Špeciálne zľavy“, „Akciová cena“…) letí do štítku na stránke akcie
  (`stitok`, len posun a zmena veľkosti, bez prekmitu); pri Späť opačne. Na telefóne (do 700 px) názov ani štítok
  neletia: H1 vyjde z drážky a štítok akcie dopadne na mieste pečiatkou. Prechod z otvoreného menu na telefóne (typ
  `zmenu`) je jeden pohyb: panel odíde za 0,36 s doprava ako opona a pod ním už stojí nová stránka aj s lištou.
  Na počítači prejde podčiarknutie aktívnej položky menu k novej položke (`ciara`). Lišta a spodná lišta stoja.
  Ikona asistenta (`asi`) sa s obsahom nehýbe: na mieste zmizne za čas odchodu starej stránky a na novej sa ukáže až
  s lenivo načítaným modulom; pri Späť z vyrovnávacej pamäte len stojí. Stránka `asistent/ochrana-udajov.html` má
  vlastný štýl, ale tie isté typy prechodov a dĺžky (skript jej obnovuje `build.py`, funkcia `ochrana_prechody`).
- Prechod sa nespustí pri obnovení stránky a pri „obmedziť pohyb“. Ťuknutie alebo kláves počas prechodu ho hneď ukončí.
  Nenačítaná fotka sa nezdieľa (letela by ako prázdny rám), vtedy len odíde a príde so stránkou.
- Cieľ dlaždice sa začne pripravovať pri dotyku (Speculation Rules `prerender`, `eagerness: conservative`, len `.html`
  toho istého webu, nikdy PDF, `subory/`, `mailto:` ani `tel:`), aby bola fotka hlavičky pri prechode hotová.
- Bez podpory: Firefox (prechody medzi dokumentmi zatiaľ nemá) a staršie prehliadače majú okamžitú navigáciu bez čakania
  (záloha s 200 ms zatmievaním je zrušená). Chrome a Edge od 126 a Safari od 18.2 prechody majú; **Safari na iPhone
  treba po nasadení overiť na skutočnom zariadení** (WebKit sa tu testovať nedal).
- Skript je v každej stránke práve raz (`build.py:prechody_head()` ho zmenší zo `zdroj/prechody.js`, v `index.html`
  je vložený ručne a `kontrola_uvodu()` overí zhodu). Po zmene `zdroj/prechody.js` treba spustiť `build.py` a nový blok
  (výstup `prechody_head()`) vložiť do `<head>` úvodu namiesto starého.

**Vstup hlavičky podstránky** (len s JS, keď stránka prišla bez prechodu: priamy odkaz, obnovenie, prehliadač bez
prechodov): H1 vyjde zdola, nakreslí sa linka nadpisku, odsek ide za ním a fotka hlavičky sa otvorí ako okno kina
(pásy malty sa stiahnu k okrajom) a dosadne. Keď stránka prišla prechodom (trieda `vt` na `<html>` zo skriptu
v `<head>`), vstup sa nespustí a hýbe sa len prechod: vstup počas prechodu na počítači bez grafickej karty zdvojnásobil
dlhé snímky.

**Odhalenia pri posune.** Texty, karty a štítky sa odhalia spúšťaným odhalením s časom (`site.js`, IntersectionObserver):
nadpisok, nadpis, odsek a tlačidlo sekcie vyjdú 18 px zdola za sebou (70 ms, najviac 4 kroky), karty v mriežke podľa
stĺpca, štítok akcie dopadne ako pečiatka, číslo služby vyjde zľava; priehľadnosť dobehne za 520 ms, posun za 620 ms,
takže po zastavení posunu je všetko v okne plne viditeľné (aj spodný okraj okna sa odhalí po 180 ms pokoja). Hodnoty
sú od 9. 11. 2026 ×1,5 (930 / 780 ms, 105 ms) – to platí pri čítaní; tempo sa riadi rýchlosťou posunu (KZ-02, 11. 11.
2026, rýchlosť z polohy a času v poslucháči posunu): od 600 px/s pôvodné tempo bez spomalenia (trieda `.r`) a odhalenie
sa spustí už 25 % výšky okna pod ním, od 1500 px/s je obsah hneď na mieste (`.ih`), takže pri rýchlom posune nič
nedobieha. Čo je pri
načítaní v okne, sa nehýbe. Fotky sa otvoria ako okno kina (pásy papiera `scaleY`, nie `clip-path`) a dosadnú a fotka
pásu Doprava ide pomalšie než stránka – tie sú viazané na posun (CSS `animation-timeline: view()`, kompozítor; bez
podpory stoja). Odhalenia sú len pre obrazovku (`@media screen`), pri tlači je všetko viditeľné (`tlac-zf.mjs`).
Práca, ktorá nemusí byť v prvej snímke (odhalenia, popisy lightboxu, pás značiek, služby), sa spustí až po prechode
stránky alebo v nečinnom čase (`poPrechode` v `site.js`).

**Ovládacie prvky:** stlačenie tlačidiel (0,97) a dlaždíc (0,985) za 80 ms, odozva pod myšou len na zariadení s myšou
(šípka v páse názvu dlaždice, zdvih štítkov, podčiarknutie menu), krúžok fokusu 3 px, menu na telefóne s položkami
za sebou, výsledky hľadania sa vysunú (na telefóne sa pole pri fokuse posunie pod lištu, výsledky sú nad spodnou lištou
a ikona asistenta sa skryje), lightbox ukáže fotku až dekódovanú, prenesie ju z náhľadu (popisok po lete) a pri
zatvorení ju vráti; stránku pod ním nezamyká cez `overflow`. Bublina asistenta sa ukáže až po 1,5 s pokoja posunu. Pás značiek zastaví
myš, fokus aj tlačidlo „Zastaviť pohyb“; bez JS a pri „obmedziť pohyb“ je to statický zoznam, ktorý sa dá posúvať.

**Ako vypnúť:**
- prechody medzi stránkami: v `site.css` `@view-transition{navigation:auto}` → `navigation:none`,
- zdieľané prvky a strih (ľahká verzia pre všetkých): v `zdroj/prechody.js` nahradiť `lahke = ss.getItem(L) > 1` za `lahke = 1`, `build.py`
  a blok `prechody_head()` vložiť do `index.html`,
- odhalenia textov pri posune: v `site.js` zmazať `poPrechode(odhalenia)`; odhalenia fotiek: zmazať blok
  `@supports (animation-timeline:view())` v časti 4B Pohybového systému (obsah ostane viditeľný),
- vstup hlavičky podstránky: zmazať blok `@media` v časti 3 Pohybového systému,
- uvítanie pred úvodom: `VYP = 1` v `zdroj/uvitanie-head.js` a `python3 -I zdroj/uvitanie_vloz.py .` (časť Úvod),
- celý pohyb pre jedného návštevníka: nastavenie systému „obmedziť pohyb“.

**Telefón aj počítač** majú rovnaký jazyk (let fotky, nadpisu a štítku aj strih). Záloha: keď prechod na zariadení
seká (aspoň 2 snímky nad 50 ms po prvých 100 ms animácie) a stane sa to v relácii dvakrát, ďalšie prechody idú v ľahkej
verzii bez zdieľaných prvkov a bez strihu (`site.js` meria, `sessionStorage` `vt-lahke`, skript v `<head>` ho číta).

**Testy** sú v `richtarik/dokoncenie/nastroje/`: `prechody-zf.mjs` (prechody na 8 typoch stránok tam aj späť, typy,
mená, dlhé snímky, prázdna dlaždica pri Späť, režim bez podpory), `scenar.mjs` (presný storyboard prechodu: animácie
sa zastavia a nastavia na časy), `posun-zf.mjs` (posun 30 × 120 px, pripnuté prvky, CLS, kotvy), `staticke-zf.mjs`
(bez JS, „obmedziť pohyb“: skryté prvky a bežiace animácie), `koniec-zf.mjs` (odhalenia dobehnú aj na konci stránky),
`osi-zf.mjs` (každá animácia pri posune sa riadi posunom stránky, nie rámom s `overflow: hidden`), `lightbox-zf.mjs`
(storyboard lightboxu), `mikro-zf.mjs` (odozva ťuknutí, fokus, pás značiek), `tlac-zf.mjs` (tlač: nič priesvitné ani
posunuté), `bfcache-zf.mjs` (Späť a Vpred z vyrovnávacej pamäte prehliadača, v plnom Chromiu: `KANAL=chromium`)
a `harok-zf.py` (jas snímok a hárky), `uvitanie-zf.mjs` (uvítanie pred úvodom: kontroly a A/B meranie). Doladenie
pohybu (6. 11. 2026) pridalo v `richtarik/profi/doladenie/kolo1/oprava/nastroje/`: `pokoj.mjs` (priehľadnosť textov
v okne po zastavení posunu), `nahraj.mjs` (záznam a dlhé snímky všetkých scén, CLS, INP), `kontroly.mjs` („obmedziť
pohyb“, bez JS, prehliadač bez View Transitions), `uvod.mjs` a `pozdrav.mjs` (uvítanie a úvod), `bublina.mjs`
(bublina asistenta pri posune).

**Zdroje inšpirácie** (navštívené 5. 11. 2026; prevzaté sú len princípy, kód je vlastný, bez knižnice a CDN):

| zdroj | princíp | čím sa web líši |
|---|---|---|
| Chrome: Profiles MPA – https://view-transitions.chrome.dev/profiles/mpa/ | zdieľaný prvok medzi dvoma HTML, mená až v `pageswap`/`pagereveal` | dlaždica → hlavička aj názov → H1, pri Späť sa dlaždica prelne až na konci |
| Chrome: Off the beaten path MPA – https://view-transitions.chrome.dev/off-the-beaten-path/mpa/ | „upratať, hlavný ťah, detaily“, prerender | do 0,5 s, prerender len pri dotyku |
| Chrome: Stack Navigator MPA – https://view-transitions.chrome.dev/stack-navigator/mpa/ | typy prechodu podľa smeru | papier namiesto čierneho podkladu, stará stránka nestmavne |
| Chrome for Developers: Cross-document view transitions – https://developer.chrome.com/docs/web-platform/view-transitions/cross-document | `@view-transition`, udalosti, typy, reload | – |
| Shopify.dev: Cancel view transitions on interaction – https://shopify.dev/docs/storefronts/themes/best-practices/performance/cancel-view-transitions-on-interaction | `skipTransition` pri dotyku a klávese | – |
| CSS-Tricks: Cross-document view transitions gotchas – https://css-tricks.com/cross-document-view-transitions-part-1/ | `object-fit: cover` na snímkach | okno fotky orezáva |
| scroll-driven-animations.style: Image Reveal – https://scroll-driven-animations.style/demos/image-reveal/css/ | odhalenie fotky pri posune | pásy papiera `scaleY` namiesto `clip-path` |
| WebKit: Scroll-driven animations with just CSS – https://webkit.org/blog/17101/a-guide-to-scroll-driven-animations-with-just-css/ | časová os za skratkou `animation`, rozsahy | dráhy v px |
| Haven Constructions – https://www.havenconstructions.com.au/ | text vyjde z drážky | bez opony, po riadkoch |
| Hays Woodworking – https://www.hayswoodworking.com/ | odhalenie plochou, ktorá odíde | svetlé pásy nad viditeľnou fotkou |
| Codrops: Image Layer Animations with Clip-Path – https://tympanus.net/codrops/2023/10/31/image-layer-animations-with-clip-path | strih viacerých záberov | výtlačky cez `transform` |
| Codrops: Double Image Hover – https://tympanus.net/codrops/2023/03/01/double-image-hover-effects-with-clip-path-animations/ | odozva dlaždice pri myši | šípka a stlačenie, bez druhej fotky |
| Byggmax – https://www.byggmax.se/ | nástup podľa poradia | podľa stĺpca na časovej osi posunu |
| Petersen Tegl – https://www.petersen-tegl.dk/ | materiál ako hrdina, štítok palety | papierový štítok v páse zásob (pás 17. 11. 2026 z úvodu odstránený) |
| DEV: Accessible marquee – https://dev.to/olpeh/modern-and-accessible-marquee-clone-with-tailwindcss-5abb | pauza a statický pás pri obmedzení pohybu | tlačidlo Zastaviť pohyb, pauza pri fokuse |
| web.dev: High-performance CSS animations – https://web.dev/articles/animations-guide | len transform a opacity | – |
| A. Roselli: Don't split words into letters – https://adrianroselli.com/2026/02/you-know-what-just-dont-split-words-into-letters.html | text najviac po riadkoch | – |

## Prehliadka predajne

Majiteľ (9. 11. 2026) chce, aby si ľudia mohli predajňu prezrieť ako v Google Mapách, priamo na našej stránke. Lajo
(10. 11. 2026): urobiť to z fotiek, ktoré majiteľ poslal, a zachovať to, čo Google – že sa tam dá pohybovať. Fotky
majiteľa sú bežné ploché zábery, nie 360° panorámy; **nič sa nedomýšľa ani negeneruje**. Preto má komponent `.pp`
(sekcia „Prezrite si predajňu“ na úvode pred Kontaktom a na Kontakte, kotva `#prehliadka`) dve záložky:

1. **Prechádzka predajňou** – zastávky `PRECHADZKA` v `build.py` (dnes 9: tabuľa pri ceste → tvárnice pri ceste →
   Ytong a Porfix → palety dlažby → regál s profilmi → krytý sklad → predajňa: náradie → regály → pult). Každá zastávka
   je jedna fotka z `img/predajna/`. Poradie je odhad podľa fotiek, potvrdí ho majiteľ. Slovo 360° sa nikde nepoužíva,
   kým zastávka nie je skutočná panoráma.
2. **Pohľad z ulice (Google)** – rám Street View v našej stránke (ulica pred predajňou, dá sa v ňom otáčať a ísť po
   ceste). Vytvorí sa až po kliknutí na záložku alebo na šípku „Pohľad z ulice (Google)“; pred ním ide na Google
   0 požiadaviek a veta pod oknom to hovorí.

**Obe časti sú prepojené** (Lajo 10. 11. 2026: „nech to má taký istý princíp a fungovanie“): na prvej zastávke je na zemi
šípka s popisom „Pohľad z ulice (Google)“ (kľúč `ulica` zastávky v `PRECHADZKA`) – prepne na druhú záložku; v pohľade
z ulice je v páse pod rámom tlačidlo „Vojsť do predajne“ – otvorí prvú zastávku prechádzky (ak prechádzka beží na inej
zastávke, vráti sa na prvú). Čipy „Celá obrazovka“ a „Zavrieť“ sú v pohľade z ulice v tom istom páse pod rámom, aby
nezakrývali ovládanie, logo a podmienky Googlu. Bez záložky Googlu (`ULICA_GOOGLE = False`) sa šípka na ulicu nekreslí.

Pred kliknutím je v stránke len fotka prvej zastávky (náhľad), odznak „Prechádzka · 9 zastávok“, tlačidlo „Prejsť sa
predajňou“ a záložky. Modul `assets/prechadzka.js` (29,3 kB, gzip 9,8 kB; zdroj `zdroj/prechadzka.js`, build pred neho
vloží zoznam zastávok), fotky ďalších zastávok, náhľady 160 px (`img/prechadzka/`) ani rám Googlu sa pred kliknutím
nesťahujú. Prvá zastávka je tá istá fotka ako náhľad, takže sa otvorí hneď (telefón 390 × 844, 4G 9 Mb/s: 0,26 s,
so studenou pamäťou 0,56 s; pomalá 4G 1,6 Mb/s: 0,48 s a 1,27 s – `richtarik/majitel/prehliadka/ZAPIS.md`).

**V zastávke.** Fotka je väčšia než okno: ťahanie prstom alebo myšou ju posúva (zotrvačnosť, útlm 320 ms), pri posune sa
jemne nakláňa v perspektíve (najviac 2,5° a 1,5°, len keď fotka okno prekrýva s rezervou). Dva prsty, tlačidlá + a −,
klávesy + a −, dvojité ťuknutie alebo koliesko priblížia; koliesko v stránke posúva stránku (priblíži s Ctrl), na
celej obrazovke priblíži samo. Zvislý ťah prstom v stránke patrí stránke (`touch-action: pan-y`, nič sa nepripína); na
celej obrazovke a pri priblíženej fotke (trieda `pp-zoomnute`) posúva prst fotku všetkými smermi (`touch-action: none`)
– stránka sa vtedy posúva ťahom mimo fotky alebo po oddialení. Všetko je `transform` jednej vrstvy (kompozítor),
kreslí sa len počas pohybu.
**Mierka.** `PRECHADZKA_LIMIT = 1.6`: jeden bod zdroja nikdy nezaberie viac než 1,6 CSS bodu (rendered / intrinsic
v nástrojoch prehliadača, počíta sa proti skutočnému rozlíšeniu fotky v `zdroj`, dnes 1296 × 930 až 990 a 1132 × 1366).
Východisko: fotka prekrýva okno a do strán presahuje o 30 %, pokiaľ je vidno aspoň 42 % jej plochy; strop priblíženia
je 2,2-násobok najmenšej mierky, najviac limit (pri zapnutom náklone 1,553, lebo náklon zväčší bližší okraj fotky
najviac o 3 % – ani ten neprekročí 1,6). Keď je okno väčšie než 1,6-násobok fotky (veľký monitor), fotka ostane
menšia než okno na tmavom podklade. S originálmi od majiteľa stačí prepísať `zdroj` a limit sa posunie sám.
**Súbory.** Podľa zobrazenej šírky a hustoty displeja (najviac 2) sa vyberie 720, 960 alebo 1290 px (AVIF, WebP ako
záloha); zväčšený súbor 1720 px len vtedy, keď je fotka na obrazovke širšia než zdroj (veľké okno alebo priblíženie).
**Medzi zastávkami.** Šípky ukotvené na zemi (poloha v % fotky a smer v `sipky`): dopredu červený kotúč s bielym
okrajom a popisom „Ďalej“ (cieľ dotyku 76 px), späť tmavý s popisom „Späť“ (56 px). **Šípky sa držia v zábere**: ležia
na svojom mieste fotky (vrátane náklonu), a keď je to miesto po posune alebo priblížení mimo okna, ostanú pri
najbližšom okraji javiska (pod čipmi, vedľa tlačidiel + a −; dve šípky sa neprekryjú) – na ďalšiu zastávku sa dá prejsť
bez hľadania (`drzSipky` v `zdroj/prechadzka.js`; v zastávke typu panoráma sa šípka pri okraji okna drží rovnako,
len smer za chrbtom alebo ďaleko bokom zmizne ako v Street View a ostáva krok v päte). Ďalej klávesy ← → ↑ (so Shiftom šípky posúvajú pohľad, Home a End prvá a posledná),
tlačidlá kroku pri názve (krok ďalej je červený) a pás náhľadov. Prechod: nájazd do smeru šípky (mierka 1 → 1,32 so stredom v šípke) s prelnutím, 620 ms; krok späť prichádza
z priblíženia; pri „obmedziť pohyb“ len prelnutie 220 ms, bez zotrvačnosti a náklonu. Susedné zastávky sa sťahujú
vopred, ostatné sa uvoľňujú. Názov a poradie („Predajňa – náradie, 7 z 9“) číta čítačka pri zmene (`aria-live`).
**Okno.** Telefón 62 vh (najmenej 300 px; Lajo 10. 11. 2026: aspoň 60 % výšky obrazovky – na 390 × 844 je to 523 px),
od 701 px 16 : 9 (najviac 76 vh), pod ním päta s názvom a náhľadmi (miesto na dva riadky názvu, výška päty sa medzi
zastávkami nemení). Po otvorení prechádzky aj pohľadu z ulice sa stránka posunie tak, aby bolo okno v zábere medzi
lištou webu a spodnou lištou telefónu (`zarovnaj`): keď sa zmestí celé, ukáže sa celé; keď nie, obraz ostane celý pod
lištou webu a z päty je vidno, čo sa zmestí. Ikona asistenta sa schová, kým je otvorená prechádzka v okne (zakrývala
by krok ďalej). „Celá
obrazovka“ je `requestFullscreen` na celom komponente; kde nie je (iPhone), pevná pozícia cez celé okno (`.pp-pevne`,
sekcia s `content-visibility:auto` dostane `pp-pevne-rodic`, Esc ju ukončí). „Zavrieť“ vráti náhľad a fokus na tlačidlo.
**Prístupnosť.** Záložky `role="tablist"` (šípky presúvajú fokus, obsah sa prepne až Enterom – pohľad z ulice načíta
obsah od Googlu), scéna `role="application"` s názvom zastávky a opisom klávesov, šípky a náhľady sú tlačidlá s názvom
cieľa, ciele dotyku ≥ 44 px, kontrast vo všetkých troch témach nad AA (čipy a šípky na fotke rátané nad bielou aj
čiernou fotkou). **Bez JS** ostáva fotka prvej zastávky s popisom a pod ňou galéria ostatných zastávok s popismi
(`<noscript>`), tlačidlo a záložky sú `hidden`.

### Nastavenie v `build.py`

- `PRECHADZKA` – zoznam zastávok: `id`, `foto` (názov z `img/predajna`), `nazov`, `zdroj` (skutočné rozlíšenie fotky),
  `stred` (bod fotky v %, ktorý je pri príchode v strede okna), `sipky` – `(cieľ, x %, y %, smer°)`; smer 0 = dopredu,
  kladný doprava, 180 = späť. Šípka na skoršiu zastávku sa kreslí ako menšia šípka späť. Zastávka pri ceste má navyše
  `ulica=(x %, y %, smer°)` – miesto šípky „Pohľad z ulice (Google)“. Novej fotke treba vyrobiť
  náhľad: `richtarik/venv/bin/python richtarik/majitel/prehliadka/nastroje/nahlady.py <priečinok webu> <názov fotky>`.
- `ULICA_GOOGLE = True` – **jediný prepínač** záložky Googlu; `False` ju odstráni z oboch stránok (bez záložiek ostane
  len prechádzka). `ULICA_SURADNICE` – súradnice predajne pre bezkľúčové vloženie
  `https://www.google.com/maps?q=&layer=c&cbll=…&hl=sk&output=svembed` (`hl=sk`: rozhranie rámu po slovensky, KZ-09) (bez kľúča API, nič od Googlu nie je v repozitári).
- `PANORAMA['src']` – ak majiteľ dodá kód „Vložiť mapu“ svojej panorámy (adresa `https://www.google.com/maps/embed?pb=…`
  z `<iframe>`), vloží sa sem a má prednosť pred súradnicami. Postup: záznam firmy v Google Mapách → Fotky → 360° →
  otvoriť panorámu → Zdieľať → Vložiť mapu → skopírovať `src`.
- Po zmene: `python3 build.py` a blok vložiť aj do `index.html` (úvod sa udržiava ručne; `kontrola_uvodu()` hlási, kým
  sa nezhoduje s `prehliadka_blok('')`; blok vypíše `python3 -c "import build; print(build.prehliadka_blok(''))"`).

Rám Googlu: `referrerpolicy="no-referrer-when-downgrade"`, `allowfullscreen`, titulok; ukáže sa po udalosti `load`. Ak
`load` do 8 s nepríde, rám sa odstráni, pod oknom ostane „Pohľad z ulice sa nepodarilo načítať. Ostáva prechádzka
predajňou.“ a vráti sa prvá záložka. Z cudzieho rámu sa nedá zistiť, čo v ňom Google ukázal (napr. overenie robota);
v našom prostredí sa 10. 11. 2026 panoráma načítala a dalo sa v nej otáčať aj ísť po ceste. Po kliknutí rám od Googlu
vypíše do konzoly hlásenie o zakázanom akcelerometri (rovnaké ako pri oficiálnom kóde „Vložiť mapu“); senzory mu
zámerne nedávame.

### Ako prechádzku povýšiť na skutočné 360° (návod pre Laja)

Prehliadač panorám `zdroj/panorama.js` (build ho zmenší do `assets/panorama.js`, stiahne sa až na zastávke typu
panoráma) je pripravený: WebGL, jeden trojuholník, **guľa** pri pomere 2 : 1 (360° × 180°), **valec** pri čiastočnej
panoráme z telefónu (pohľad sa zastaví na okraji obrazu), šípky sa ukotvia na smer a fungujú rovnako.

1. **Koľko a kde:** 5–8 stanovíšť v poradí cesty zákazníka (brána, stred cesty medzi paletami, pred krytým skladom,
   v sklade, vchod do predajne, stred predajne, pri pulte). Stáť v strede uličky alebo cesty, nie pri regáli.
2. **Ako fotiť:** 360° kamera na statíve (najlepšie; výstup JPEG 2 : 1) alebo iPhone v režime **Pano**: telefón na
   výšku, otáčať sa na mieste okolo telefónu (nie okolo seba), pomaly, celý kruh alebo aspoň polkruh. **Rovnaká výška**
   na všetkých stanovištiach (hrudník, asi 1,4–1,5 m), vodorovne, za rovnakého svetla (jeden deň, bez protisvetla),
   bez ľudí a značiek áut v zábere. Z každého stanovišťa nech je vidno nasledujúce.
3. **Súbory:** JPEG do `img/panorama/` (napr. `01-brana.jpg`), šírka 4096–8192 px, do 1,5 MB. Guľa musí mať pomer
   presne 2 : 1; Pano z telefónu ostane, ako je (pomer napr. 4 : 1).
4. **Zápis zastávky** v `PRECHADZKA` namiesto `foto` a `zdroj`:
   `dict(id='brana', panorama='img/panorama/01-brana.jpg', uhol=360, nahlad='09-tabula-ulica', alt='Brána predajne',
   nazov='Brána', stred=(0, 0), sipky=[('cesta', 15, -20, 0)])`. `uhol` je vodorovný rozsah záberu v stupňoch (360
   pri guli; pri Pano odhad, napr. 180 alebo 240 – podľa toho, o koľko sa fotograf otočil), `nahlad` je fotka
   z `img/predajna` pre pás náhľadov a galériu bez JS, `stred` je smer pohľadu pri príchode `(yaw, pitch)` v stupňoch
   (0 = stred obrazu, kladný yaw doprava, kladný pitch hore) a šípky `(cieľ, yaw, pitch, smer)` – pitch okolo −20 je zem
   pár metrov pred fotografom.
5. Build, vložiť blok do `index.html`, prejsť všetky zastávky na telefóne. Až potom smie pribudnúť slovo 360° v názve.

Skúšobný obrazec panorámy v repozitári ani na webe nie je (odstránený 10. 11. 2026); skúška panorám beží v kópii webu
(`richtarik/majitel/prehliadka/nastroje/test-pano.mjs`). Skúšky komponentu: `test-pp.mjs` (141 kontrol: sieť pred
kliknutím, dotyk, myš, klávesnica, čítačka, celá obrazovka, zatvorenie, obmedziť pohyb, bez JS, zlyhanie Googlu),
`sv-test.mjs` (skutočný rám Googlu), `kontrast.mjs`, `meraj.mjs` (4G a plynulosť pri CPU 4×).

## Texty a SEO
Platí pre všetky texty webu (úvod, podstránky, alt texty, titulky, popisy, tlačidlá):
- **Len fakty** z pôvodného webu (`zdroj/pages.json`), z cenníka akcií `pdf/662.pdf` (28. 1. 2026) a z Máriových grafík
  zo 16. 11. 2026 (`img/FOTKY.md`), z nich len potvrdené tvrdenia (dnes len Iveco 8 t; ostatné sú otvorené otázky nižšie). Text sa smie
  preformulovať a skrátiť, nesmie pribudnúť nové tvrdenie (počty paliet, m², roky skúseností, recenzie, záruky,
  „najlacnejší“). Tvrdenia výrobcov (napr. „najväčší výrobca cementu“) len s pripísaním výrobcovi, nikdy v popise
  stránky. „Zadarmo“ len pri cenovej ponuke, poradenstve a výpočte spotreby, pri doprave len s podmienkou zo zdroja.
- **Oslovenie:** web vyká malými písmenami („vy, vám, váš“), firma hovorí „my“, tlačidlá sú v neurčitku
  („Zavolať 0905 622 223“, „Prezrieť katalóg“). Bez výkričníkov, verzálok vo vete a prázdnych fráz; čísla namiesto
  prídavných mien; „Akciová cena“ namiesto „super ceny“. Mechanická ruka v jednotnom čísle. 8 t auto je **Iveco** (od
  16. 11. 2026: Máriove grafiky IMG_0312 „Rozvoz stavebného materiálu … Iveco 8t s mechanickou rukou“ a leták IMG_0310;
  pôvodný web mal raz LIAZ, raz Iveco): úvod, Služby (text služby aj veta pri autách) a Doprava píšu „Iveco 8 t“, LIAZ nikde.
  Dnešné biele Iveco je na Máriovej fotke `predajna:10-auta-firmy` (hlavička Služieb a Dopravy). Staršie fotky áut z pôvodnej
  stránky Služby (`img/p/883–885`, modrý LIAZ) sú od 17. 11. 2026 preč (majiteľ: „vymazať fotky áut, staré fotky“), vo Vlastnej
  doprave je auto z grafiky Rozvoz bez nápisu.
  Asistent značku nemenuje (stráž v `asistent/nastroje/otazky.mjs`), Časté otázky ostávajú „nákladné auto 8 t“, aby sa
  zhodovali s databázou asistenta. Avia je **3,5 t** (rozhodol Lajko 16. 11. 2026; Máriove grafiky píšu „Avia 3t“, preto je obrázok auta na Doprave len vo výreze bez nápisu a oprava na obrázkoch je v zozname Pre Mária nižšie).
- **Typografia** (`texty._typografia`, beží automaticky na každej stránke): m², m³, €, „5 %“, pomlčka s medzerami,
  nezlomiteľná medzera medzi číslom a jednotkou, v dátume a za ø, verzálky zdroja na bežné písmo (výnimky `SKRATKY`
  a `MENA`), preklepy zdroja (`PREKLEPY`). Obchodný názov „Ing. Mário Richtárik - Stavebniny“ sa nemení.
  Verzálky sa prepisujú len v starých textoch webu. Text z údajov správy (oblasti `<!--s:ID-->`) si veľké písmená
  necháva, ako ich majiteľ napísal – časť Správa webu, „Veľké písmená v textoch zo správy“.
- **Nadpis H1:** 2 – 7 slov, najviac 45 znakov, na stránke jeden a na webe jedinečný. Kategória = názov kategórie,
  značka = „Značka – čo to je“, akcia = „… v akcii“ (iný ako H1 v katalógu), novinka = výrobok a použitie.
- **Titulok** najviac 60 znakov vo vzore „… | Stavebniny Richtárik Nitra“ (pred príponou najviac 31 znakov; dlhší build
  odmietne chybou, nereže ho – `texty.titulok()`), **popis** 120 – 155 znakov z celých viet,
  bez „…“ na konci. Každá stránka má ručný záznam v `texty.STRANKY` (`h1`, `t`, `d`); og:title a og:description sú
  rovnaké. `build.py` na konci behu skontroluje dĺžky, jedinečnosť a chýbajúci ručný popis (`kontrola textov: OK`,
  inak `POZOR` so zoznamom). Nová stránka = nový záznam v `STRANKY`.
- **Karty „Podrobnejšie“** v katalógu majú názov podľa H1 cieľovej stránky a prvú vetu jej popisu (nie reklamné vety
  výrobcu zo zdroja).
- **Alt texty:** opisujú, čo je na fotke (5 – 15 slov), logá majú názov značky, ilustračné fotky kategórií (`img/hd`,
  Pexels) majú prázdny alt a netvrdí sa o nich, že sú z dvora.
- **Ceny akcií** (`CENNIK_AKCIE` v `build.py`): prepis tabuliek z `pdf/662.pdf` so stranou PDF v nadpise tabuľky,
  hlavička „Cenník akcií z 28. 1. 2026 (PDF)“ a veta „Platnosť ceny potvrdí predajňa.“. Pri novom cenníku: nové PDF
  do `pdf/`, zmeniť `CENNIK_PDF`, `CENNIK_TEXT`, `CENNIK_LETAK`, `PDF_DATUM`, tabuľky v `CENNIK_AKCIE`, popisy akcií
  v `texty.STRANKY` a dátum v `index.html`; každé číslo s € overiť v `pdftotext -layout pdf/<číslo>.pdf`. Staré akcie
  bez dátumu (pôvodná stránka Akcie) ostávajú, kým majiteľ nerozhodne; nedostávajú nový dátum.
- **Odkazy:** akcia ↔ katalóg (`AKCIA_KATALOG`, na akcii „Tento tovar v katalógu“, na katalógu „Táto značka je
  v akcii“ / „V akcii z tejto kategórie“), novinky z kategórií (`NOVINKY_KATEGORIE`). Text odkazu hovorí, kam vedie.
- **Časté otázky:** odpovede sa berú doslova z databázy otázok predajne (`asistent/znalosti/richtarik-otazky.json`,
  ak je v strome; inak kópia `CASTE_KOPIA` v `build.py` s tými istými textami), zoznam `CASTE_ID`. Pri zmene odpovede
  zmeniť databázu aj kópiu, aby web a databáza hovorili to isté.
- **Štruktúrované dáta:** `HardwareStore` s `@id` `…/#predajna` na úvode (ručne, vložiť výstup `firma_ld()`,
  `kontrola_uvodu()` overí zhodu) a na Kontakte, `BreadcrumbList` na každej podstránke, `FAQPage` len na Častých
  otázkach. Bez `geo` (presná poloha nie je v zdroji), `sameAs` (profily nie sú v zdroji) a `Offer` (cenník nemá
  platnosť do).
- **Sitemap** má `lastmod` z dátumu posledného commitu stránky (zmenená necommitnutá stránka = dnešný dátum),
  `robots.txt` vylučuje `/asistent/`. Vyhľadávanie na webe (`assets/index.json`) sa pregeneruje pri každom behu.
- **Rýchlosť podstránok:** fotka hlavičky má na telefóne (do 480 px) vlastný výrez 720 × 468 (`img/uvod/hlavicka/`,
  `img/hd/hlavicka/`, vyrobí `bash zdroj/hlavicky.sh`; Máriove fotky `img/predajna/hlavicka/` z `-1290` v polohe
  `PREDAJNA_POS`, AVIF crf 32 – zdroj je snímka obrazovky; od 13. 11. 2026, bez nich si telefón s DPR 3 bral `-1290`,
  napr. 99 kB namiesto 41 kB; karta značky s Máriovou fotkou berie ten istý výrez); meno súboru bez „-720“ je rovnaké ako pri dlaždici, takže
  prechod medzi stránkami ju berie ako tú istú fotku. Po výmene fotky dvora alebo ilustračnej fotky treba skript
  spustiť znova. Prednačítané sú len 2 písma nadpisov (800); úvod `index.html` má navyše `BarlowCondensed-600-latin`
  (lišta a tlačidlá – bez neho sa pri prvej návšteve s uvítaním na počítači posunulo menu o 10 px, CLS 0,005 → 0,0005;
  podstránky ho nemajú, posun tam nie je a LCP by stúpol o ≈ 0,1 s). Fotky hlavičiek s jemnou štruktúrou (dlažba, fasáda)
  majú v `zdroj/hlavicky.sh` vlastnú kvalitu (`KVALITA`, AVIF 4 : 4 : 4) a na počítači verziu `img/hd/<názov>-600.webp`
  (dlažba na telefóne 139 → 93 kB, na počítači 482 → 85 kB). Náhľady letákov v kartách akcií (`nahlad` v `data/akcie.json`)
  sú zmenšeniny `img/p/<číslo>-400.webp` (karta ich ukazuje v šírke 150 px; spolu 1 MB → 0,3 MB), leták na stránke akcie
  je lenivý. Máriove grafiky (`img/ilu/`, `img/grafika/`) vyrobí `bash nastroje/grafika_maria.sh`
  zo `zdroj/grafika-maria/`; nová grafika = nový výrez do zdroja, riadok v skripte a nové meno súboru (cache na rok;
  pri výmene 1 : 1 pod starým menom ju návštevník, ktorý tu už bol, uvidí až po vypršaní cache). Dlaždice skupín: 15 ilustrácií
  spolu 105 kB (AVIF 480 px) namiesto 1,1 – 1,3 MB fotiek. Fotky kategórií od majiteľa (17. 11. 2026, `img/kat`) vyrobí
  `bash nastroje/foto_maria.sh` zo `zdroj/foto-maria/` (aj logá `img/logo/`).
- **Otvorené otázky majiteľa** (predvolené znenie sa nemení): staré akcie bez dátumu, veta cenníka „Ceny v cenníku akcií
  platia pri platbe v hotovosti, z ceny je už odrátaná 5 % zľava“ – platí ešte pri zľave z cien 5 % (17. 11. 2026 ponechaná), Nero Ebono
  alebo Ebano, hosting a HTTPS (časť HTTPS a presmerovania). Z Máriových grafík zo 16. 11. 2026 (texty webu sa podľa nich
  nemenia, kým ich nepotvrdí): „Týždenné zľavy na určený druh tovaru“ a „Objektové a množstevné zľavy“ (IMG_0310), „Kvalitná
  montáž“ čoho (IMG_0310), fax na pevnej linke (IMG_0312, IMG_0310), značky Kremix, Heluz, Ruukki, Budmat, Vital a „Doprava
  zdarma“ bez podmienky (banner IMG_0314). Vyriešené: 8 t auto je Iveco (IMG_0312, IMG_0310; 16. 11. 2026); Avia je 3,5 t
  (Lajko 16. 11. 2026); znenie zákazníckej karty – zľava z cien 5 % v hotovosti, 3,3 % pri platbe platobnou kartou, stavebné
  firmy a živnostníci špeciálne zľavy (Mário, e-mail 17. 11. 2026); firmu založil Zoltán Richtárik v roku 1997 (Mário,
  e-mail 17. 11. 2026; text O nás na webe aj v úvode, správa ho mení v Textoch – obchodný názov prevádzkovateľa „Ing. Mário
  Richtárik - Stavebniny“ ostáva); obrys názvu, štítok „Skutočná fotka…“, album „Materiál v areáli predajne“, staré fotky
  áut, 3D piktogramy, 3D karta a tabule (Mário, e-mail 17. 11. 2026). Nové (17. 11. 2026): kde presne majú byť 3D názvy
  „RICHTÁRIK STAVEBNINY“ a 3D karta (obrázky s pokynmi z e-mailu nemáme), opravené akciové letáky, ilustrácia „Dlažby +
  obklady“ v štýle série; fotka predajne na úvode pod zmazaným štítkom ostáva (Lajko rozhodne).
- **Pre Mária** (čo od neho potrebujeme k obrázkom; dovtedy sú na webe tak, ako ich poslal). Dokument na poslanie
  Máriovi s náhľadmi vyznačených chýb a otázkami: `richtarik/mario4/final/pre-maria.pdf` (17. 11. 2026 po jeho zozname zmien, zdroj vedľa neho; predošlý `richtarik/dokoncenie/final/pre-maria.pdf`).
  1. Obrázok auta „Rozvoz stavebného materiálu“: nápis „AVIA 3t“ opraviť na „AVIA 3,5 t“ (rovnako v letáku „Prečo
     nakupovať u nás“). Dovtedy je na Doprave len auto bez nápisu; s opravenou verziou ukážeme celý obrázok.
  2. Ilustráciu **Dlažby** v štýle série: na Máriovom letáku so sortimentom už je ikona „BETÓNOVÉ DLAŽBY“ v štýle série
     (sivý podstavec, dlažba) – prosíme ten súbor v plnom rozlíšení, nie nový obrázok.
  3. Opravené verzie oboch letákov a oboch bannerov. Leták „Prečo nakupovať u nás“: „Peradenstvo“ → Poradenstvo, na mape
     „Horné Kiškany“ → Horné Krškany, „Avia 3t“ → Avia 3,5 t, „po - pia“ → Po – Pi. Leták so sortimentom: „PODHLADY“ →
     PODHĽADY, „MUROVACÍ MATERIÁL“ je dvakrát (druhý pri dverách), na fotke „Naša značka“ je „Stevabalny“. Veľký banner:
     „PVC, pedhlady“, „Hutvý materiál“, „Kominový systém“, „Dlažby, platy obklady“, „BRUSENÁ TEHLA“, „STAVEBNÁ CHEMIA“ →
     CHÉMIA, „THELY-LEPIDLÁ-PENY“, „NÁRADIE-PENETRÁRY“, „Chemofak“ (Chemolak), skomolené logá značiek, „Strešné rezivo“
     nad značkami krytín, „KOMPLETNÝ ZATEPĽOVACÍ SYSTÉM“ nad komínom a „KOMPLETNÝ SADROKARTÓNOVÝ SYSTÉM“ nad strechou.
     Široký banner: „KOMPLETNÝ … … SYSTÉM“ (chýba slovo), „Doprava sderma“, v zozname reziva „Mranoly“ → Hranoly,
     nečitateľné bočné stĺpce značiek.
  4. Originály všetkých 38 obrázkov v plnom rozlíšení (JPG, PNG alebo PDF, nie snímky z telefónu): dnešné snímky nesú len
     ≈ 530 – 1 320 px, letáky a bannery sú po zväčšení zle čitateľné.
  5. Ikony bez pevných údajov (hodiny, telefón, e-mail, zľava), ideálne s priehľadným pozadím – alebo počítať s tým, že po
     zmene údajov v správe sa obrázok sám skryje a treba poslať nový.
  6. Logo vo vektore (SVG alebo PDF) – stále chýba.
  7. Odpovede (web ich dovtedy netvrdí, časť Otvorené otázky vyššie): čo patrí do skupiny **Podhľady a PVC** (ilustrácia
     ukazuje podhľad, fotka a texty stránky výrobky z recyklovaného plastu); „Doprava zdarma“ – pri akom tovare a za akej
     podmienky; predávate značky Kremix, Heluz, Ruukki, Budmat, Vital; platia „Týždenné zľavy na určený druh tovaru“
     a „Objektové a množstevné zľavy“; „Kvalitná montáž“ – čoho; je 037 651 17 77 aj fax; ~~zľava 5 % / 3,3 % – len so
     zákazníckou kartou a z akciových cien~~ (zodpovedané 17. 11. 2026: zľava z cien, 3,3 % pri platbe platobnou kartou);
     platí pri zľave z cien ešte veta „Ceny v cenníku akcií platia pri platbe v hotovosti, z ceny je už odrátaná 5 % zľava“;
     O nás – veta „…, aby rozšíril služby, ktoré dovtedy v stavebníctve ponúkal“ ostala z pôvodného webu, sedí aj na
     zakladateľa Zoltána Richtárika?; na karte „949 05 Nitra 5“ – ponechať, alebo „949 05 Nitra“.
  8. K zmenám zo 17. 11. 2026 (katalóg): originály poslaných fotiek a log (dnes snímky z Mailu, ≈ 1 000 – 1 300 px) a súhlas
     výrobcov so zverejnením ich fotiek (`img/FOTKY.md`); fotka tehál na Murovacom materiáli je z palety Wienerberger
     Porotherm, ktorý medzi značkami kategórie nie je – predávate ho (doplniť značku), alebo poslať inú fotku?; Easytherm
     a logo RG plast deva – je RG plast deva výrobca/dodávateľ Easythermu (opis karty sa nemenil)?; pergola na Podhľadoch a PVC
     – čo z nej predávate (web o nej nič netvrdí)?; podstránka Tondach má z pôvodného webu odkaz na PDF „Tondach Prehľad
     produktov 2009“ na starej doméne tondach.sk, ktorá 17. 11. 2026 neodpovedala – zmazať, alebo nahradiť iným
     prospektom? (odkaz Web výrobcu na karte už vedie na www.wienerberger.sk); www.stendpro.sk sa odtiaľto nedal otvoriť –
     overiť adresu.
  9. K zmenám zo 17. 11. 2026 (druhá časť): opravené akciové letáky a bannery (pošlite opravené súbory – dovtedy sú na webe
     tie s preklepmi, bod 3); ilustrácia „Dlažby + obklady“ v štýle série (bod 2); obrázok s pokynmi, kam dať 3D názvy
     „RICHTÁRIK STAVEBNINY“, a obrázok s miestom 3D zákazníckej karty (prílohy e-mailu k nám neprišli – dnes je 3D karta na
     úvode a na Službách namiesto plochej); Parabit – stačí bez odkazu na web výrobcu, alebo celú značku z katalógu dať preč?
- **Čaká na podklady** (Mário 18. 11. 2026, e-maily „treba opravit“ a 10:38; čo je na webe provizórne, kým nepošle súbor):
  1. **Služby 01, 05, 07** – samostatné 3D piktogramy „Stavebný materiál v celom sortimente“, „Doprava na stavbu“ a „Platba
     platobnou kartou“ v prílohách neboli. Dočasne sú tam výrezy z jeho grafík (`nastroje/grafika_maria.sh 18-11`,
     `SLUZBY_OBR`): 01 mriežka 12 ikon skupín z letáku so sortimentom (nápis „PODHLADY“ je jeho, nemeníme ho), 05 jeho 3D
     žlté auto s paletami (do 18. 11. 2026 v Galérii), 07 ikona „VÚB BANKA – platby cez terminál“ z letáku „Prečo nakupovať
     u nás“ – zdroj má len 180 × 135 px, preto je rámik najviac 180 px aj na telefóne (`.srv-obr.mala`) a na telefóne s DPR 3
     je mäkká. Výmena: nový výrez do `zdroj/grafika-maria/` pod novým menom, riadok v časti `cast_18_11` a meno v `SLUZBY_OBR`.
  2. **Katalóg** – nové obrázky Strešné okná, Dvere a okná a Sadrokartón sú v hlavičkách (`KAT_FOTO`, `img/kat/`,
     `nastroje/foto_maria.sh 18-11`; Fakro a Fakro schody a výlezy majú tú istú fotku okna cez `HLAVICKA_FOTO`). Sú to snímky
     z Mailu (≈ 1 170 – 1 300 px), originály v plnom rozlíšení a súhlas autorov fotiek žiadame. **Sypké zmesi:** Mário píše, že
     poslal nový obrázok, v prílohách 17. ani 18. 11. 2026 nebol – ostáva jeho fotka Univer Bau (pošlite ho prosím znova).
     Mimo jeho zoznamu ostávajú ilustračné fotky Pexels: hlavička Holcim, Cemmac, Calmit (`cement`) a pozadie dlaždíc tovaru
     Baumitu (`img/cement.webp`) – vymeniť za fotky predajne (napr. `05-hala-vozik`)? Karta Masterplast je len s logom.
  3. **Akcie** – Máriove prílohy z e-mailu 10:38 sú na kartách (celé, `img/akcie/<výrez>-karta-*.webp`) a v hlavičkách stránok
     akcií (`img/kat/`): Pezinská tehla TermoBRIK, Komín Stadreko (schéma celá na bielom), Krytina Blachotrapez, Okná
     a schody Fakro (tá istá fotka okna ako katalóg), Zatepľovací a sadrokartónový systém (podhľad), Garáže a záhradné domčeky
     (karta; hlavička novinky Garáže namiesto Pexels `hutny`). Letáky a PDF akcií sa nemenili. Otázky: **Stavebné rezivo** –
     fotku hranolov v snehu (`zdroj/foto-maria/rezivo.webp`, poslal v tej istej sérii, v zozname ju nemenoval; zrejme tá istá
     fotka ako hlavička katalógu Stavebné rezivo zo 17. 11.) sme na akciu nedali, akcia má jeho fotku zo skladu – doplnené
     z jeho príloh, potvrdiť (príkaz v `nastroje/foto_maria.sh`). **Strešné okná RoofLITE** ostávajú s fotkou Pexels
     `okno-strecha`: fotka Fakro by ukazovala inú značku – máte fotku RoofLITE? Originály fotiek v plnom rozlíšení a súhlas
     výrobcov (Wienerberger/Pezinské tehelne, Stadreko, Blachotrapez, Fakro) so zverejnením.
  4. **Úvod – fotka celého dvora** (`img/uvod/uvod-predajna-*`, prvá fotka striedania): je zo snímky jeho e-mailu
     (1320 × 990). Na dvore stoja dve nákladné autá (vľavo a modré v strede), v úvode žiadne vozidlo nechceme, preto na
     počítači vidno najmä dlažbu a palety v popredí a farebný rad len pri hornom okraji; na počítači 1440 je fotka
     roztiahnutá asi 1,3×. Originál z fotoaparátu (vyššie rozlíšenie) alebo fotka dvora bez áut by pomohli; výrez sa potom
     zmení v `zdroj/uvod_snimky.py`.

## Údržba
- Prostredie: `python3 -m venv venv && venv/bin/pip install lxml`, potom v tomto priečinku `venv/bin/python build.py`.
  Beh vypíše `stránok v sitemap.xml: 76`, `znalosti asistenta z dát: bez zmeny`, `kontrola oblastí správy: OK`,
  `zhoda Python = PHP: … rozdielov 0`, `kontrola úvodu: OK`, `kontrola textov: OK`, `kontrola farieb: OK`, `kontrola lišty a päty: OK`
  a `vygenerovaných stránok HTML: 76`
  (riadok `vynechané odkazy …` sa vypíše len vtedy, keď zdroj odkazuje na súbor, ktorý už neexistuje). Riadok `POZOR` znamená, že
  `kontrola_uvodu()` v ručnom `index.html` nenašla položku menu alebo údaj firmy z `build.py` (`NAV`, `FIRMA`), alebo
  že `kontrola_textov()` našla titulok, popis či H1 mimo pravidiel (časť Texty a SEO) – treba to opraviť. Po behu
  `git diff --stat`: `index.html` sa smie zmeniť len v označených oblastiach (údaje z `data/`).
- Texty: akcie, ceny akcií, cenník akcií, firma, otváracie hodiny a časté otázky sú v `data/*.json` (spravuje ich
  správa webu, časť Správa webu – pred úpravou v repozitári najprv import zmien z hostingu); hlavičky kategórií
  (`HOOKY`), sortiment zo zdroja (`PONUKA_UVOD`), novinky (`NOVINKY_POPIS`), Služby (`SLUZBY`), O nás (`ONAS_TEXT`),
  Doprava (`build_doprava()`) sú v `build.py`; opravy celých viet (`OPRAVY`), nadpisy, titulky, popisy, názvy značiek,
  alt texty a typografia v `texty.py` (časť Texty a SEO). Nový cenník akcií nahrá majiteľ v správe (Cenník a letáky).
- Prehliadka predajne: zastávky prechádzky v `PRECHADZKA`, záložka Googlu prepínačom `ULICA_GOOGLE`, kód „Vložiť mapu“
  do `PANORAMA['src']`, skutočné panorámy do `img/panorama/` (časť Prehliadka predajne); po zmene vložiť nový blok
  `prehliadka_blok('')` ručne aj do `index.html` a spustiť `asistent/nastroje/otazky_zdroj.py`, ak sa zmenil počet zastávok
  (asistent ho uvádza).
- Úvod (`index.html`) sa mení ručne (texty, odkazy, karty akcií a noviniek, päta). Po zmene `index.html`, `site.css`
  alebo `site.js`: `node --check assets/site.js` a prejsť úvod na telefóne aj počítači (uvítanie, nábeh slov, striedanie fotiek, hľadanie, posun).
- Fotky prvej obrazovky `img/uvod/uvod-*` vyrába `zdroj/uvod_snimky.py` zo starých fotiek `img/hd` (časť Úvod; výrezy
  so zakázanými oblasťami, nič nezväčšovať). Ostatné fotky `img/uvod/` sú hotové webové veľkosti fotiek majiteľa (originály má majiteľ). Novú fotku treba vyrobiť
  v tých istých šírkach a formátoch (AVIF aj WebP, ImageMagick, nikdy nezväčšovať): `dvor-p` 1290, 1720 a `dvor-t`
  (výrez na výšku) 1086, 1448; `dvor-predajna` 800, 1200; `pas-dvor` 1280, 1920; `pas-dvor-t` (výrez na výšku) 780,
  1086, 1290; `zasoba-porfix`, `-rezivo`, `-stadreko` 480, 720, 900; `zasoba-tehly` 480, 720, 856 (rad týchto fotiek
  na úvode od 17. 11. 2026 nie je; `zasoba-tehly`, `-stadreko`, `-rezivo` sú v hlavičkách akcií a Pezinských tehelní,
  `zasoba-porfix` nič nepoužíva – ostáva ako náhrada hlavičky Porfix, `img/FOTKY.md`, a do balíka nejde; čísla sú v názve
  súboru; `dvor-t-1448` má po vyrovnaní horizontu 1420 px a `pas-dvor-1920` 1848 px, v `srcset` je skutočná šírka).
  Do fotiek sa nič nepridáva ani neuberá (žiadne dokresľovanie paliet ani tovaru, žiadne generatívne nástroje); smie
  sa len fotografická úprava tónu, farby, svetla, orez a vyrovnanie, tak ako pri elegantnej úprave zo 6. 11. 2026
  (`img/FOTKY.md`). Nová fotka dostane tú istú úpravu, aby mala sada jeden tón; „plné zásoby“ ukazuje len skutočná
  fotka. Pri rovnakom názve sa na hostingu prejaví až po vypršaní cache (rok), preto novú fotku radšej pod novým názvom.
- Fotky v hlavičkách podstránok: `HLAVICKA_FOTO` v `build.py` (stránka → `uvod:<názov>` skutočná fotka dvora,
  `kat:<názov>` fotka kategórie od majiteľa z `img/kat`, `p:<číslo>` fotka z pôvodného webu, `<názov>` ilustračná fotka
  kategórie z `img/hd`). **Hlavné stránky 10 kategórií** (Strešné krytiny, Sypké zmesi, Stavebné rezivo, Murovací materiál,
  Hutný materiál, Izolačný materiál, Fasádny systém, Farby a laky, Dlažby a ploty, Podhľady a PVC) majú od 17. 11. 2026
  Máriove fotky (`KAT_FOTO`, opisy `KAT_FOTO_ALT`; majiteľ: „katalóg výrobkov – vymeniť fotky za tie, čo som poslal“).
  Podstránky značiek si nechali doterajšiu fotku (aby nedostali tovar inej značky). Zdroj `zdroj/foto-maria/` (bezstratové
  výrezy zo snímok, `vyrezy.tsv`), výroba `bash nastroje/foto_maria.sh`: šírky 480, 720, 960 a skutočná šírka výrezu
  (1030 – 1320 px, nič sa nezväčšuje), vysoké výrezy orezané na 4 : 3, výrez 720 × 468 pre telefón v `img/kat/hlavicka/`.
  Predošlé fotky predajne v hlavičkách týchto kategórií ostali v repozitári (do balíka idú len použité súbory). Ilustračná fotka sa používa vo
  verzii 1200 px (`img/hd/<názov>-1200.webp`, ImageMagick, kvalita 80); pre novú ju treba vyrobiť rovnako (celú sadu – najväčšia šírka, -1200, dlaždica 900 × 600 a výrez -720 pre telefón –
  vyrobí `richtarik/dizajn2/zapis/nastroje/fotky.sh`; v `srcset` je skutočná šírka najväčšieho súboru). Rám má na
  počítači najviac 520 px, na telefóne celú šírku obsahu a výšku 230 px; fotka musí mať aspoň 1,6-násobok šírky rámu.
  Dlaždice kategórií (úvod aj Katalóg) skladá `dlazdice()`; od 16. 11. 2026 majú Máriove ilustrácie skupín
  (`KAT_ILUSTRACIA`, `img/ilu`), skutočné fotky sú po rozkliknutí v hlavičke kategórie. Na úvode sa dlaždice menia ručne
  (vložiť výstup `dlazdice('index.html', cisla=True)`).
- Služby (texty v `data/texty.json`, piktogramy `SLUZBY_OBR`), pás faktov O nás (`FAKTY_ONAS`) a tabuľa na O nás
  (`TABULA_ONAS`) sú v `build.py`; texty sú zo zdroja alebo z úvodu, nové treba overiť rovnako. Podmienky 3D karty a tabule
  na Kontakte a 3D vizitky v päte sú v `GRAFIKA_PRI` (kľúče ako `plati_pri` v `data/galeria.json`).
- Hosting: `python3 -I nasadenie/presmerovania.py . nasadenie` vyrobí znova `htaccess.txt`, `htaccess-forpsi.txt`
  (pre balík `FORPSI=linux`, časť Balík pre Forpsi), `web.config.txt` a `presmerovania.tsv` (po pridaní PDF do `pdf/`, zmene stránok alebo `DOMENA`) a vypíše kontrolu (časť HTTPS
  a presmerovania).

## Správa webu
Majiteľ si na hostingu sám upravuje (živý web: Windows IIS 10 s PHP, správa tam beží od 30. 11. 2026 – prvé nastavenie
a prihlásenie; balík pre Hosting Linux Forpsi je v časti Balík pre Forpsi) akcie a ceny, letáky a cenník akcií v PDF, otváracie hodiny a oznamy
k nim (sviatok, dovolenka, iné hodiny od – do), novinky (nové aj pôvodné: text, fotky, PDF, skrytie), fotky v albumoch
galérie Predajňa a Areál a obrázky v albumoch grafiky (Letáky a bannery na stránke Leták, Logo a firemná grafika
v Galérii), vybrané texty Úvodu, Služieb, O nás a Dopravy a telefón a e-mail: adresa
`https://www.stavebninyrichtarik.sk/sprava/`, na telefóne aj na počítači. Návod pre majiteľa krok za krokom je v správe
(Pomoc) a v PDF pre majiteľa `navod-sprava.pdf` (od 19. 11. 2026 `richtarik/forpsi/final/navod-sprava.pdf` – doplnené pole „Obrázok na karte akcie“
a kde je súbor s kódom, zdroj a nové snímky `richtarik/forpsi/zapis/navod/`, `nastroje/snimky-karta.mjs`; predtým `richtarik/dokoncenie/final/navod-sprava.pdf` zo 17. 11. 2026; 11 kapitol vrátane galérie,
letákov a bannerov, telefónu a e-mailu so skrývaním obrázkov a textov; zdroj `richtarik/dokoncenie/final/navod/navod.html`, snímky
zo skutočnej správy na kópii `navod/nastroje/spusti.sh` – plné Chromium so slovenčinou, `LANGUAGE=sk`, PDF `navod/nastroje/vyrob.sh`;
po zmene obrazoviek správy snímky a PDF vyrobiť znova); architektúra a výsledky testov v `richtarik/sprava/zapis/ZAPIS.md`.

**Návod pre majiteľa (od 2. 12. 2026).** Platný návod pre Mária je `na-stiahnutie/richtarik/navod-sprava.pdf` (18 strán, nahradil
návod z 19. 11.): snímky z novej správy e70c6d21 na kópii živého webu, bez Forpsi, FTP a prvého nastavenia a namiesto vety
„najneskôr o 10 minút“ rada obnoviť stránku (živý IIS neposiela Cache-Control). Zdroj je natrvalo v `nasadenie/navod-sprava/`:
`navod.html` (text), `snimky/*.png` a `snimky/ramiky.js` (modré rámiky), `snimky.cjs` (nafotí všetko na lokálnej kópii webu so
správou a testovacím účtom, ukážkové zmeny na konci vráti v Histórii), `zmensi.py` (paleta 256 farieb) a `vyrob-pdf.sh` (PDF cez
`nasadenie/navod-pdf.cjs` a kontrola textu: bez pomlčiek, zátvoriek, Forpsi, FTP, „kód“, „10 minút“, najviac 6 MB). Znova
po zmene obrazoviek: kópia webu so správou a účtom, `RS_SERVER="Microsoft-IIS/10.0" php -d upload_max_filesize=32M -d
post_max_size=34M -S 127.0.0.1:<port> -t <www> sprava/testy/router.php`, potom `NAVOD_HESLO=<heslo účtu> NODE_PATH=$(npm root -g)
node nasadenie/navod-sprava/snimky.cjs http://127.0.0.1:<port>/ <meno> <vstupy>` (vstupy opisuje hlavička skriptu),
`/usr/bin/python3 -I nasadenie/navod-sprava/zmensi.py` a `bash nasadenie/navod-sprava/vyrob-pdf.sh`. Len text: stačí `vyrob-pdf.sh`.
PDF je vedľa častí balíka, v žiadnom ZIPe nie je.

**Návod pre majiteľa po oprave 3 (od 7. 12. 2026).** `na-stiahnutie/richtarik/navod-sprava.pdf` má 25 strán (6 162 599 B,
limit `vyrob-pdf.sh` 6 MB, kontrola zakázaných slov bez nálezu) a 70 snímok z novej správy `b7e620a3` po príprave starých
stránok na kópii živého webu (stránky ee342004 s CRLF a skutočným súborom zo živého webu, prvé nastavenie starou správou
7c2e3cd6, opravný balík oprava-3, prvé prihlásenie). Nové kapitoly 10 až 16: Zmeniť cenu v novinke (Dekoračné kamene,
Ceny na tejto stránke, Nahradiť starú cenu aj tam), Obsah novinky (časti, ↑ ↓, + Pridať, Odstrániť celý blok), Časté
otázky (slová v hranatých zátvorkách), Zľavy so zákazníckou kartou (Nahradiť staré percento aj tam, veta pri akcii),
Doprava pri akciách, Kontakt a firma (nahrádza kapitolu Telefón a e-mail: adresa, IČO, DIČ, mapa, spôsoby platby)
a Texty pre Google; ďalšie kapitoly sú 17 až 20. Kapitola 5 hovorí, že Platí do je na webe ako veta „Akcia platí do …“
a zverejňuje sa (snímka náhľadu s 2 stránkami), Novinky a Dobré vedieť zodpovedajú novej správe. Každá kapitola začína
na strane so svojimi prvými snímkami (`h2 + .uvod { break-after: avoid }`). `snimky.cjs` nafotí aj nové kapitoly
(ukážky 9,40 € pri kamennej kôre, odpoveď v častých otázkach, 6 % v hotovosti, riadok dopravy, titulok O nás; všetko
na konci vráti Vrátiť pri prvej ukážke, overí 48 bodov vrátane toho, že po vrátení ukážky na webe nie sú) a potrebuje
správu so schémou údajov 2.

**Ako to funguje.** Návštevník dostáva len statické súbory ako doteraz – na verejných stránkach nie je žiadny skript,
štýl, cookie ani odkaz správy. Obsah, ktorý správa mení, je v stránkach v označených oblastiach
`<!--s:ID-->…<!--/s:ID-->` (353 oblastí na 77 stránkach – od 18. 11. 2026 aj 3D vizitka v päte každej stránky `pata-grafika` a miniatúra 3D karty v páse faktov úvodu `uvod-karta-mini`; od 16. 11. 2026 aj karty Zavolajte nám a Napíšte
nám na Kontakte – `kontakt-karty`: Máriova grafika s číslom alebo e-mailom v obrázku sa ukáže, len kým sú v `data/firma.json`
údaje z obrázka, `KONTAKT_OBR` v `build.py`; po zmene telefónu či e-mailu ostane karta bez obrázka. Rovnako ostatné grafiky
s údajom: obrázok hodín v `hodiny-kontakt`, ikona zliav v `sluzby-polozky`, 3D karta v `uvod-karta` a `sluzby-zlavy`
(namiesto nej plochá karta), tabuľa v `kontakt-tabula`, 3D vizitka v päte v `pata-grafika`, miniatúra 3D karty v `uvod-karta-mini`, piktogramy kontaktu v `sluzby-kontakt` a položky albumov `galeria-letaky`
a `galeria-grafika` s poľom `plati_pri` – `GRAFIKA_UDAJE`, `udaje_platia()`; v správe má taká položka poznámku „nie je na
webe“ a po nahradení novým obrázkom podmienka zaniká. Albumy grafiky smú ostať prázdne, ich časť potom z webu zmizne celá). Pravda o ňom sú údaje `data/*.json` (`firma`
s hodinami a oznamami, `cennik`, `akcie`, `caste`, `novinky`, `galeria`, `texty`, `verzia`). Oblasti skladajú tie isté šablóny `sprava/sablony/*.html` v Pythone
(`build.py` cez `nastroje/sablona.py`, `nastroje/vykreslenie.py`) aj v PHP (`sprava/jadro/Sablona.php`,
`Vykreslenie.php`, `Typografia.php`). Správa po ťuknutí Zverejniť vykreslí z celých údajov všetky oblasti, novú
stránku akcie alebo novinky zloží z kostry `sprava/kostry/akcia.html` / `novinka.html`, prepočíta `assets/index.json`
a `sitemap.xml`, pri zmene telefónu alebo e-mailu nahradí ich staré podoby vo všetkých verejných textových súboroch
(`sprava/jadro/Kontakt.php`; pri importe to isté v zdrojoch repozitára `nastroje/kontakt.py`) a ak je na hostingu
asistent, zosúladí jeho znalosti s hodinami a častými otázkami. Oznam k hodinám má na webe `data-do` a `site.js`
ho po poslednom dni skryje (bez JS ostane viditeľný aj s dátumom); bežné hodiny a ich údaje pre Google sa nemenia.
Každá zmena ide cez náhľad so zoznamom „Čo sa zmení“ (pred → po, uloží sa aj do Histórie; pri zmene telefónu, e-mailu
alebo hodín aj veta, ktoré obrázky s údajom v obrázku z webu zmiznú alebo sa vrátia – `Rozdiel::obrazkyVety`) → kontroly (H1, titulky a popisy pre Google a ich jedinečnosť, odkazy, rozmery obrázkov,
JSON-LD, značky) → zálohu → denník prerušeného zápisu → premenovanie → overenie odtlačkov a dá sa vrátiť v Histórii.

**Obrázok na karte akcie** (od 18. 11. 2026, Mário: „akcie tovaru treba vymeniť obrázky“): karta akcie na Akciách a na úvode
(`akcie-index`, `uvod-akcie`, pole `nahlad`) ukazuje buď miniatúru letáku (zasunutú pod okraj karty, ako doteraz), alebo
**fotku tovaru** (`nahlad.foto: true`): celú, bez orezu, na bielom ráme, mierne natočenú, celú v karte; text karty má vpravo
rezervu (`site.css .thumb.foto`). **Na telefóne do 700 px** (od 18. 11. 2026, Lajko – D2: Máriove fotky vidno aj v zozname)
má každá karta s obrázkom malý náhľad vpravo hore (88 – 120 px, `clamp(88px,28vw,120px)`) v bielom rámiku, celý (fotka aj
leták, `object-fit:contain`, komín na výšku celý), rovno a plne nepriehľadný; štítok, nadpis, text a odkaz ho obtekajú
(`float`, karta `display:flow-root`), nič neprekryje; výška ide z `width`/`height` (bez posunu pri načítaní), `loading="lazy"`.
Karta bez obrázka (Dlažba City Stone Design) je ako doteraz. Fotka tovaru má `nahlad.sirky` (300 a 600 px; komín 249 a 497 –
`bash nastroje/foto_maria.sh karty`, len zmenšenie zo `zdroj/foto-maria`), šablóny dajú `srcset` a `sizes="(max-width:700px)
120px, 150px"` (Python `nahlad_srcset` vo `vykreslenie.py`, PHP `Vykreslenie::nahlad_srcset`), takže ani na iPhone (DPR 3)
sa náhľad nezväčšuje nad súbor; miniatúra letáku má 400 px a srcset nepotrebuje. Na počítači sa nič nemení (rovnaké
rozloženie; komín na DPR 2 načíta súbor 497 px namiesto 249). Obrázok majú aj karty bez vlastnej stránky
(Garáže vedú na novinku; v Pythone aj PHP `karta_akcie` podmienka `if n`). V správe je pri akcii pole „Obrázok na karte akcie“
(`karta_foto`, aj pri karte bez stránky): fotka sa zmenší na šírku 300 px (a 600 px do `nahlad.sirky`, ak je aspoň taká
široká) bez výrezu letáku (`Ulohy::kartaFoto`), leták
a PDF na stránke akcie ostávajú; nový alebo zmazaný leták fotku na karte nemení, „Odstrániť obrázok na karte“ vráti
miniatúru letáku (`Ulohy::nahladLetaku`). Hlavičky akcií s Máriovými fotkami sú `kat:<výrez>` (`img/kat/`, `KAT_FOTO_ALT`),
správa ich ponúka medzi hlavičkami (`konstanty.json → hlavicky`); schéma komína je v ráme celá na bielom (`KAT_FOTO_CELA`,
`.ph-foto.cela`).

**build.py** číta `data/` (`data_sprava.py`), oblasti v ručnom `index.html` prepíše z údajov (zvyšok súboru nemení),
zapíše `sprava/kostry/` (kostra akcie, `konstanty.json`, `oblasti.json`, `typografia.json`) a na konci overí:
`kontrola oblastí správy: OK` (každá oblasť = vykreslenie z údajov, značky v pároch, nie v `<title>`, `<script>` ani
atribúte) a `zhoda Python = PHP` (`nastroje/sprava_zhoda.py`: všetky oblasti, typografia na ≈ 2 600 textoch webu,
šablóny, popisy, 75 záznamov hľadania – 0 rozdielov; bez `php` v PATH len upozornenie). `python3
nastroje/sprava_zhoda.py --referencia <starý výstup>` overí, že web bez značiek je bajtovo ako predtým.

**Živý web beží na Windows IIS 10 s PHP a nahral sa cez FTP v textovom režime** (stav k 30. 11. 2026, overené na
replike živého webu, `sprava/testy/crlf.py`; správa na ňom beží od 30. 11. 2026 – prvé nastavenie a prihlásenie
fungujú, majiteľ zatiaľ nič nezverejnil; IIS posiela stránkam len `Last-Modified` a `ETag`, bez `Cache-Control`
a `Expires` – overené jednou verejnou požiadavkou 1. 12. 2026): všetky súbory `.html`, `.php`, `.css`, `.js`, `.txt`, `.xml` a súbory
s bodkou na začiatku majú na serveri konce riadkov CRLF (`.json` skôr LF). Správa je preto od konca riadkov nezávislá:
- **Šablóny** (`Sablona.php`) sa čítajú s koncami CRLF aj LF rovnako, výstup je vždy s LF (ako Python v textovom režime).
- **Web = údaje, náhľad, zverejnenie** (`Vykreslenie::prepis`, `Zmena::stavWebu`, `Zmena::priprav`): rozdiel, ktorý
  tvoria len znaky CR, nie je zmena – taká stránka sa neprepíše a kontrola ju nehlási (platí aj pre osamelý CR pred
  `<!--/s:ID-->`, aký na stránkach nechala staršia verzia správy). Zmenená oblasť dostane konce riadkov svojej stránky
  (`Pomocne::crlf`, `konceAko`), ostatné bajty stránky ostanú; `sitemap.xml` a `assets/index.json` si svoje konce riadkov
  nechajú tiež, takže sa v mape webu zmení len dátum naozaj zmenenej stránky. Prvá zmena na webe s CRLF teda prepíše
  presne tie stránky ako na webe s LF (nová novinka: „Zmenia sa 4 stránky (1 nová)“), vrátenie zmeny vráti stránku do bajtu.
- **Náhľad stránky**: odtlačok vloženého skriptu pre CSP sa ráta z textu po zmene CRLF na LF, ako ho ráta prehliadač
  (`Ui::odtlackySkriptov`).
- **Záloha pre programátora a import** (`Export.php`, `nastroje/sprava_import.py`): odtlačky sa rátajú z textu bez
  znakov CR na oboch stranách; skutočný rozdiel v obsahu import hlási ako doteraz. Import prijme aj export staršej verzie
  správy z webu s CRLF, kým sa z neho nič nezverejnilo; po zverejnení staršou verziou treba export stiahnuť znova novou.
  `nasadenie/profil.py` necháva súborom ich konce riadkov.
- **Kontrola servera na IIS** (`Nastavenie::iis()` podľa `SERVER_SOFTWARE`): riadok o koreňovom `.htaccess` povie, že ho
  tento server nepoužíva a čo preto nefunguje (stránka „Stránka sa nenašla“, staré adresy, rýchle zobrazenie zmien
  u návštevníkov, ktorí web nedávno videli) a že správy sa to netýka – len informácia, nič neblokuje. Koreňový
  `web.config` zatiaľ v balíku nie je (známe nálezy IIS-01 až IIS-11 nižšie).
- **Zápis** (`Ulozisko::skusNahradit`): kontrola okrem vytvorenia súboru v každom priečinku nahradí jednu stránku z balíka
  (`404.html`) jej vlastnou kópiou tým istým postupom ako zverejnenie (dočasný súbor → premenovanie, pod zámkom
  zverejnenia, čas zmeny súboru ostane). Na Windows totiž právo vytvárať súbory nezaručuje právo nahradiť súbor nahratý
  cez FTP; keď to nejde, kontrola to povie a správu zastaví skôr, než majiteľ niečo zmení.
- **Priečinok údajov vo webe** (`Nastavenie::webConfigDat`): jeho `web.config` okrem `<authorization>` (voliteľný modul
  IIS) a skrytia mena priečinka (neplatí pre krátke meno Windows `SPRAVA~1`) nepovolí žiadnu príponu súboru ani metódu
  (`requestFiltering`: `fileExtensions` a `verbs` s `allowUnlisted="false"`, ako `img/s` a `pdf/s`). Súbor zo staršej
  verzie si správa pri prvej požiadavke nahradí sama (dočasný súbor → premenovanie; keď to nejde, beží ďalej so starým).
  Sonda na IIS skúša aj adresu s krátkym menom.
- **Pamäť prehliadača**: IIS neposiela stránkam `Cache-Control` ani `Expires` (len `Last-Modified` a `ETag`), prehliadač
  preto nedávno videnú stránku berie ešte nejaký čas z pamäte. Odkazy zo správy na web (Otvoriť web, stránka akcie,
  novinka, „pozrieť“ pri textoch) majú v adrese číslo revízie údajov (`Ui::web`, `?v=<revízia>`), takže majiteľ po
  zverejnení vidí hneď novú stránku. Veta „Zákazníci ju uvidia najneskôr o 10 minút“ sa ukáže len na Apache s koreňovým
  `.htaccess`; inde správa povie, že kto si web nedávno pozeral, môže ešte vidieť starú stránku, kým si ju nenačíta znova
  (`Prostredie::vetaPoZverejneni`).
- **Manifest správy** je aj ako `sprava/assets/manifest.json` (stránky správy odkazujú naň): typ `.json` IIS podáva, pre
  príponu `.webmanifest` typ nemá a vracia 404. `mimeMap` sa do `sprava/web.config` zámerne nepridáva (zamknutá sekcia by
  správu zastavila chybou 500.19).
- **Aktualizácia správy na živom webe** = nahrať cez FTP súbory `sprava/` cez existujúce (v textovom aj binárnom
  režime); verejné stránky ani priečinok údajov sa nemenia a údaje zapísané staršou verziou (účet, rozpracovaná zmena,
  zálohy, História) ostávajú čitateľné. Nahrávajú sa **všetky súbory `sprava/` okrem `sprava/semeno/`,
  `sprava/verzia.json` a `sprava/testy/`**: semeno a verzia opisujú verejné stránky, ktoré sú na hostingu (podľa nich
  `Zmena::paryBalika` hľadá starý kontakt a Domov rozhoduje o upozornení „Web bol nahratý zo staršej verzie“), preto sa
  pri aktualizácii len správy neprepisujú. Opravný balík presne s týmto obsahom a s návodom pre pomocníka vyrobí
  `OPRAVA=<číslo> SPRAVA=1 SPRAVA_REVIZIA=<revízia> bash nasadenie/balik.sh . <výstup>` → `richtarik-sprava-oprava-<číslo>.zip`
  (priečinky s právami 755, súbory 644; skript ho rozbalí na skúšku a porovná) a návod pre pomocníka
  `NAVOD-OPRAVA-<číslo>.txt`, `.html` a `.pdf` (do opravy 2 `NAVOD-OPRAVA.txt`; zdroj `nasadenie/navod-oprava.md` v značkách `navod_forpsi.py`, ten istý
  nástroj ako NAVOD-FORPSI, PDF cez `navod-pdf.cjs`; `balik.sh` odmietne návod s pomlčkou alebo zátvorkou v texte).
  Postup v návode: pred nahratím zahodiť rozpracovanú zmenu a odhlásiť sa; rozbaliť ZIP; FileZilla Prenos → Typ
  prenosu → Binárny; priečinok `sprava` pretiahnuť na voľné miesto priečinka, kde je `index.html` a `sprava`; Prepísať
  s „Vždy vykonať túto činnosť“ len pre aktuálny front; prázdne Zlyhané prenosy; 5 minút počkať; prihlásiť sa,
  Nastavenia → Skontrolovať server (fotku stránky poslať nám); skúška: slovo „Skúška“ k vete Služieb → náhľad musí
  hlásiť „Zmení sa 1 stránka“ (stará správa hlási 72 a vtedy sa zmena zahodí) → Zverejniť na webe → História a Vrátiť
  späť → Vrátiť → Zverejniť na webe.
- **Neúplne nahratá správa** (prerušený prenos, staré a nové súbory naraz): `balik.sh` zapíše do balíka
  `sprava/jadro/kod.json` so SHA-256 každého súboru kódu (`index.php`, `jadro/`, `obrazovky/`, `kostry/`, `sablony/`;
  rátané bez znakov CR) a číslom commitu. `sprava/index.php` ich porovná ešte pred načítaním tried; keď súbor chýba,
  nesedí alebo je v `obrazovky/` navyše, vráti 503 s vetou „Správa sa práve aktualizuje alebo sa nenahrala celá…“
  a nič nespustí ani nezapíše (v repozitári, kde je vedľa `build.py`, sa nekontroluje). Kontrola servera ukáže
  „Verzia správy: <commit>“. Pád počas zverejnenia (denník zápisu existuje) hlási „Zverejnenie sa nedokončilo…“, nie „Web
  sa nezmenil“ (`Zmena::vetaPriChybe`); dočasné súbory `<cieľ>.obnova-*` a `<cieľ>.tmp-*` po páde zmaže vrátenie.

**Aktualizácia živého webu (1. 12. 2026).** Na živý server sa nahrá len `sprava/` z
`na-stiahnutie/richtarik/richtarik-sprava-oprava-1.zip` (od 1. 12. 2026 premenovaný na `richtarik-sprava-oprava-2.zip`, obsah rovnaký; 78 súborov, verzia správy `e70c6d21`, sha256 v
`SHA256SUMS.txt` a v návode) podľa `NAVOD-OPRAVA.txt` alebo `NAVOD-OPRAVA.pdf`. Oproti správe `ea15d339`, ktorá je na
serveri, pribudli `sprava/assets/manifest.json` a `sprava/jadro/kod.json`, nič neubudlo. Verejné stránky (CRLF),
koreňový `.htaccess`, `sprava/semeno/`, `sprava/verzia.json` ani priečinok údajov sa nemenia.
- **Overené na replike živého webu** (`overenie/zaklad/www`: bajtovo ako živý web, stránky s CRLF, stará správa
  `ea15d339`; beží na Linuxe pod `php -S`, IIS napodobňuje len meno servera `RS_SERVER`): prvé nastavenie starou
  správou → súbory zo ZIPu cez existujúce (binárne, aj ako FTP v textovom režime vrátane `.json`) → verejné súbory,
  `semeno/` a `verzia.json` bez zmeny → prihlásenie účtom zo starej správy → kontrola servera bez chyby („Zápis do
  súborov webu“ a „Web zodpovedá uloženým údajom“ v poriadku, `.htaccess` len informácia, „Verzia správy: e70c6d21“)
  → skúška z návodu: náhľad „Zmení sa 1 stránka“, zverejnenie zapíše `sluzby.html`, `assets/index.json`, `sitemap.xml`
  → Vrátiť v Histórii: `sluzby.html` a `assets/index.json` bajtovo ako pred skúškou, v `sitemap.xml` ostane nový
  dátum `lastmod` Služieb; žiadna stránka so zmiešanými koncami riadkov, 0 varovaní PHP. Stará správa na tej istej
  replike hlási v rovnakom náhľade „Zmení sa 72 stránok“ a Zahodiť zmenu web nezmení.
- **Testy na tomto stave** (1. 12. 2026): `build.py` všetky kontroly OK, Python = PHP 0 rozdielov, vygenerované
  stránky bez zmeny; jednotkové testy 387 z 387 na kópii s LF aj s CRLF; e2e 399 z 399 pri 390 × 844 a 1440 × 900
  (LF) a 1440 × 900 (CRLF); `bezpecnost.sh` 39 z 39; `nasadenie/test-forpsi.sh` kroky 1 až 4 89 z 89, kroky 5 a 6
  preskočené (na stroji nie je `apache2` s mod_php).
- **Opravené nálezy overenia** (30. 11. – 1. 12. 2026, podrobnosti v odsekoch vyššie a nižšie):
  - konce riadkov a IIS: ZO-1, ZA-6, CK-1 (web s CRLF už nehlási 72 rozdielnych stránok, prvá zmena prepíše len
    zmenené stránky), CK-3, ZA-5 (odtlačok vloženého skriptu v náhľade), ZO-3, CK-2 (záloha a import bez ohľadu na
    konce riadkov), IF-6, WS-7 (`.htaccess` na IIS len informácia), WS-6 (kontrola nahradí stránku nahratú cez FTP),
    WS-N1 (`web.config` priečinka údajov), IF-1, ZO-5 (odkazy s číslom revízie, 10 minút len na Apache), IF-5
    (`manifest.json` správy);
  - zverejnenie: OD-2, WS-1 (overené vrátenie), WS-2, OD-7 (v Histórii len dokončené zmeny), DV-N1 (Vrátiť pri
    rozpracovanej zmene), ZA-3 (Zahodiť nezmaže fotky Histórie), OD-5 (dve zariadenia), ZO-2 (starý kontakt mimo
    oblastí), OD-11 (pád po zápise), OD-12 (oznam po automatickej oprave);
  - obsah: ZA-1 (ceny bez dátumu cenníka), ZA-2 (zmena len v údajoch), CK-4 (rovnaký názov hneď v náhľade), ZA-7
    (zoznam zmien), OD-10 (cena s medzerou medzi tisíckami), OD-3 (veľké písmená);
  - nahrávanie: OD-1, DV-N2 (kontrola PDF), OD-4 (priehľadné pozadie), OD-6, ZA-4, IF-2, IF-3, WS-5 (veľkosť súborov),
    OD-8 (fotka sa odošle až pripravená), OD-9 (HEIC), WS-3, ZO-4 (otočenie bez `exif`), WS-4 (záloha TAR), IF-4
    (časové limity);
  - revízia 1. 12. 2026: R1-1, R2-1, R2-2, R2-3 (PDF), R1-2 (vety bez Forpsi na IIS), R1-3 (napísaný text sa
    nestratí), R2-4 (obnova hesla bez nahradenia stránky), R2-5 (limit PDF), R3-1 (neúplne nahratá správa, `kod.json`),
    R3-2 až R3-6 (opravný balík, návod a nový celý balík).
- **Na skutočnom serveri neoverené** (Windows ani IIS sme nemali; všetko je z repliky na Linuxe alebo z napodobnenia):
  či PHP smie nahradiť súbory nahraté cez FTP aj v podpriečinkoch (práva NTFS; kontrola servera skúša len `404.html`
  v koreni, preto je v návode skúška so zverejnením a vrátením); zamknuté súbory (IIS, antivírus, zálohovanie) pri
  zverejnení a vrátení – overené len napodobnením (`chattr +i`, háčik `Ulozisko::$zamknute`); limity IIS a PHP
  (`requestLimits` 30 000 000 B, `requestTimeout` a `activityTimeout` FastCGI, `post_max_size`, `upload_max_filesize`
  a či platí `sprava/.user.ini`); rozšírenia `exif` a `zip` (správa funguje aj bez nich); kde vznikol priečinok
  údajov (vedľa webu, alebo vo webe s `web.config` a sondou vrátane krátkeho mena `SPRAVA~1`). Ďalej na IIS
  nefunguje stránka „Stránka sa nenašla“, staré adresy ani verejný `manifest.webmanifest` a stránky nemajú hlavičky
  pamäte – to rieši až koreňový `web.config` (IIS-01 až IIS-11), ktorý táto aktualizácia nemení.

**Aktualizácia živého webu opravou 3 (7. 12. 2026).** Na živý server sa nahrá len priečinok `sprava/` z
`na-stiahnutie/richtarik/richtarik-sprava-oprava-3.zip` (103 súborov, 285 090 B, verzia správy `b7e620a3`, sha256
`ac5c5e5af042d0a9fb7849359cc6254d70f13ea8e0c3484a8bd20c57ef54b3b7`, riadok na konci `SHA256SUMS.txt` a v návode) podľa
`NAVOD-OPRAVA-3.txt` (UTF-8 s BOM, CRLF, riadky do 72 znakov) alebo `NAVOD-OPRAVA-3.pdf` (13 strán na šírku telefónu).
Balík nahrádza aj opravu 2: ide na správu 7c2e3cd6 aj e70c6d21, opravu 2 netreba nahrávať zvlášť. `richtarik-sprava-oprava-2.zip`
s `NAVOD-OPRAVA.txt` a `.pdf` ostávajú vedľa len pre návrat k starej správe.
- **Výroba:** `SPRAVA=1 SPRAVA_REVIZIA=1 OPRAVA=3 bash nasadenie/balik.sh . <výstup>` pri čistom `sprava/` (HEAD `b7e620a3`,
  `kod.json` s 94 súbormi kódu, verzia bez „-upravene“), presne ako oprava 2. ZIP má len `sprava/` bez `semeno/`,
  `verzia.json` a `testy/`, priečinky 755; žiadnu verejnú stránku ani `data/*.json`. Obsah živého webu zmení len príprava
  starých stránok v správe pri prvom prihlásení (odsek Príprava starých stránok na úpravy), ktorá číta živé súbory.
  Od opravy 3 `balik.sh` pomenuje návod číslom opravy (`NAVOD-OPRAVA-<číslo>`); zdroj `nasadenie/navod-oprava.md` má
  text opravy 3 (text opravy 2 je v histórii gitu). V PDF návodu sa dvojmiestne čísla krokov neorezávajú (`navod_forpsi.py`).
- **Postup v návode:** pred nahratím Mário zahodí rozpracovanú zmenu a odhlási sa; rozbaliť; FileZilla Prenos → Typ
  prenosu → Binárny; priečinok `sprava` cez existujúci (Prepísať, len aktuálny front; prázdne Zlyhané prenosy); čakať,
  kým zmizne „Správa sa aktualizuje“ a potom ešte minútu (vyrovnávacia pamäť PHP kontroluje súbory raz za 2 s); Mário
  sa prihlási → zelený oznam „Správa je aktualizovaná…“; Nastavenia → Skontrolovať server: bez červeného, „Hotovo: N z N
  stránok“ s rovnakými číslami, Web zodpovedá uloženým údajom, „Verzia správy: b7e620a3“, žltý smie byť len `.htaccess`;
  skúška: cena v novinke Dekoračné kamene → Uložiť → Pozrieť náhľad (prípadne „Nahradiť starú cenu aj tam“) → Zverejniť
  na webe, ak to bola len skúška, Vrátiť v Histórii; pri červenom odfotiť a poslať.
- **Návrat k starej správe** (len na pokyn): najprv História → „Príprava starých stránok na úpravy“ → Vrátiť (ide, kým je
  záznam najnovší; inak správa napíše, že ju nejde vrátiť samostatne, a starý balík sa nenahráva), potom `sprava/`
  z opravy 2 cez existujúci priečinok a na serveri zmazať `sprava/obrazovky/bloky.php` a `caste.php`. Bez zmazania
  ostane 503 „Správa sa aktualizuje“: `index.php` opravy 2 odmieta súbor v `obrazovky/`, ktorý nemá v `kod.json`.
- **Overenie (7. 12. 2026)** v `/dev/shm`, nástroje mimo repozitára: ZIP z `na-stiahnutie` (sha256 podľa `SHA256SUMS.txt`)
  rozbalený cez priečinok `sprava` do čerstvých kópií. Replika A: stránky ee342004 s CRLF a skutočným súborom zo živého
  webu, prvé nastavenie a zmeny hodín, telefónu a ceny akcie starou správou 7c2e3cd6 → 85 z 85 kontrol. Replika B: to isté
  a predtým oprava 2 (kontrola ukázala e70c6d21) → 87 z 87. V oboch neprihlásené požiadavky nič nespustili, prvé
  prihlásenie „Hotovo: 83 z 83 stránok“ (novinky 8, zľavy 2, doprava 1, katalóg 15, vety pri novinkách 2, letáky 1,
  Schiedel 2, platby 1, texty pre Google 51; nič zlé), mimo značiek bajtovo rovnaké s CRLF okrem `letak.html`
  a `assets/index.json` (letáky zo stránky Akcie), druhé prihlásenie nič nezapísalo, úpravy starou správou ostali,
  7 zmien novou správou zverejnených, posledná vrátená, kontrola servera bez chyby. Návrat na kópii repliky A po príprave:
  Vrátiť → stránky bajtovo ako pred opravou 3, oprava 2 bez zmazania → 503, po zmazaní dvoch súborov prihlásenie,
  verzia e70c6d21, kontrola bez chyby, skúška z návodu opravy 2 (1 stránka, zverejnenie, vrátenie) prejde; jediný
  bajtový rozdiel oproti stavu pred opravou 3 je osamotené CR pred koncovou značkou v `sluzby.html`, ktoré nechala
  7c2e3cd6 a nové vykreslenie ho nedá (neviditeľné).
- **Ostáva:** obmedzenia zo záverečnej kontroly (oblasť `faq-pata`, osamotené CR zo 7c2e3cd6, adresa sa nahrádza len
  v presnom tvare, `hasMap` je pevný odkaz, značka „Stavebniny Richtárik“ sa v správe nemení, vety v katalógu sú v poradí
  ciest, príprava nemení `lastmod` v `sitemap.xml` pri `letak.html`) a krátke okno vyrovnávacej pamäte PHP hneď po
  nahratí, ktoré pokrýva čakanie v návode. Na skutočnom serveri Windows IIS overené nie je (rovnako ako pri oprave 2).

**Zverejnenie, ktoré sa nepodarí alebo preruší** (`sprava/jadro/Zmena.php`, od 30. 11. 2026; na Windows sa súbor, ktorý
práve číta IIS, antivírus alebo zálohovanie, nedá nahradiť ani zmazať):
- **Vrátenie sa overuje** (`dokonciPrerusene`, `vratSubor`): každý súbor sa vracia zo zálohy s opakovaním ako pri
  zverejnení (`Ulozisko::premenuj`) a overí sa proti odtlačku „pred“; nová stránka sa zmaže a overí sa, že nie je.
  Denník zápisu `zurnal.json` sa zmaže, až keď sedí všetko. Inak ostáva, každá ďalšia požiadavka na správu to skúsi
  znova, nič nové sa dovtedy nezverejní a majiteľ na každej obrazovke vidí, že web môže byť napoly zmenený a čo robiť.
  Veta „Web ostal bez zmeny“ sa ukáže len vtedy, keď je to overené.
- **Potvrdenie jedným krokom** (`potvrd`): po overení zápisu sa denník presunie do priečinka zálohy
  (`zalohy/<id>/zurnal.json`). Tým zmizne (nič sa už nevracia) a záloha sa zároveň stane záznamom Histórie – manifest
  má pole `potvrdenie` a `zalohaPlati()` ukáže len potvrdené zálohy (záloha zo staršej verzie správy pole nemá a platí
  vždy). Nepodarený ani pádom prerušený pokus v Histórii nikdy nie je; jeho záloha sa zmaže po vrátení alebo pri
  upratovaní (`uprac`, pri prihlásení).
- **Pád procesu**: uprostred zápisu → prvá ďalšia požiadavka na `/sprava/` (stačí prihlasovacia obrazovka) vráti celý
  web a majiteľ po prihlásení uvidí oznam, že zverejnenie sa nedokončilo a zmena čaká (`oznam.json` v priečinku
  údajov, `Zmena::oznam`, ukáže sa raz). Až po potvrdení → zmena je na webe celá; rozpracovanú zmenu, ktorá po páde
  ostala a zhoduje sa so živými údajmi, správa sama uprace a povie to (`obnovPrerusene`). Verejný web ostáva po páde
  uprostred zápisu napoly zmenený, kým niekto neotvorí správu – verejné stránky sú statické, nemá ho kto opraviť skôr.
- **História**: „Vrátiť“ rozpracovanú zmenu nikdy nezahodí – kým nejaká čaká, odmietne („Najprv zverejnite alebo
  zahoďte rozpracovanú zmenu“), rovnako ako „Vrátiť na web moje zmeny“.
- **Zahodiť zmenu** maže z hostingu len nahrávky z času zahodenej zmeny, na ktoré neodkazujú živé údaje ani údaje
  žiadnej zálohy (`Subory::upratNepouzite`): fotku, ktorá už bola zverejnená a potom odstránená, potrebuje vrátenie
  v Histórii.
- **Dve zariadenia naraz**: každý formulár nesie stav údajov, ktorý obrazovka ukazovala (pole `_z` = revízia a odtlačok
  rozpracovanej zmeny, `Ui::csrf`, `Zmena::stavUdajov`), a úkon si pamätá stav, z ktorého čítal pracovné údaje
  (`Zmena::pracovne`). Pod zámkom sa oba porovnajú s aktuálnym (`zmeneneMedzitym`): keď medzitým iné zariadenie alebo
  okno niečo uložilo, zverejnilo alebo zahodilo, úkon sa odmietne („Medzitým niekto zverejnil inú zmenu…“ / „Medzitým
  sa rozpracovaná zmena upravila…“) a po novom otvorení formulára prejde. Platí pre uloženie, Zverejniť aj Zahodiť;
  žiadna zmena sa nestratí ani potichu nevráti. Napísaný text sa pri odmietnutí nestratí (R1-3): `sprava.js` pri
  odoslaní pošle mená polí, ktoré majiteľ zmenil (pole `_zmenene`, porovnanie s hodnotami, s ktorými sa formulár
  otvoril), `uloz_a_nahlad` ich hodnoty vráti cez `data-obnovit` a skript ich doplní do formulára, ktorý už ukazuje
  aktuálny stav. Ostatné polia ostanú aktuálne, takže druhé odoslanie neprepíše ani pole, ktoré medzitým zmenilo druhé
  zariadenie v tom istom formulári; vybraný súbor treba vybrať znova (veta to povie).
- **Vety pre majiteľa podľa servera** (`Ui::hosting`): na Hostingu Linux Forpsi kroky v zákazníckom účte Forpsi,
  webftp.forpsi.com a práva 757; na Windows IIS (živý web, iný hosting) vety bez mena hostingu – súbor s kódom otvorí
  ten, kto má údaje k FTP od hostingu, zápis do súborov nastaví správca hostingu, o zálohách sa treba opýtať jeho.
- **Obnova hesla bez prihlásenia** pri priečinku údajov vo webe overí len jeho ochranu (`Prostredie::sondaDat`), nie celú
  kontrolu servera: tá skúša nahradiť stránku webu a drží zámok zverejnenia (R2-4).
- **Balík so starým telefónom alebo e-mailom** nahratý cez web, kde ich majiteľ zmenil: stránky majú starý kontakt aj
  mimo označených oblastí (lišta, päta, tlačidlá, texty pre Google). Každý náhľad preto mimo oblastí nahradí aj kontakt,
  s akým vznikol balík (`sprava/semeno/firma.json` → údaje, `Zmena::paryBalika`, `Kontakt::nahradMimoOblasti`; oblasti
  sú z údajov a tie sú pravda, index hľadania a mapa webu sa skladajú z opravených stránok), a `Zmena::stavWebu` hlási
  stránku so starým kontaktom mimo oblastí ako rozdielnu – upozornenie na Domove nezmizne, kým staré číslo na webe je.
  „Vrátiť na web moje zmeny“ aj každé ďalšie zverejnenie ho nahradí. `Kontakt::nahrad` sa dá opakovať (nový e-mail
  smie obsahovať starý).

**Akcie, ceny, kontroly a zoznam zmien** (od 30. 11. 2026):
- **Poradie kľúčov nie je zmena** (`Pomocne::zoradene`, `rovnake`): údaje z balíka zapísal Python s kľúčmi v abecednom
  poradí, správa ich skladá v poradí formulára, takže `json_encode` ani `===` rovnaký obsah nespoznajú. Všade, kde sa
  porovnávajú objekty údajov, sa porovnáva obsah: tabuľky cien v `Ulohy::akcia` (uloženie akcie bez zmeny cien už
  tabuľke nezoberie dátum cenníka – predtým dostala „Akciové ceny (zadané dnes)“ a nový cenník s voľbou „Zatiaľ ich
  skryť“ jej ceny neskryl; nezmenené ceny ostávajú v údajoch do bajtu), texty pre Google, otváracie hodiny a kategórie
  noviniek v `Rozdiel::vety`, upozornenie po zmene názvu akcie. Ten istý výber tovaru v katalógu v inom poradí tiež nie
  je zmena (poradie v údajoch ostane, odkazy „Tento tovar v katalógu“ sa nepreusporiadajú).
- **Zmena len v údajoch** (dátum „Platí do“, úprava skrytej akcie): náhľad povie „Stránky webu sa nezmenia. Zmena sa
  uloží len v správe.“ a má tlačidlo **Uložiť zmenu** (`Zmena::menaUdaje` – porovnanie konceptu so živými údajmi bez
  poradia kľúčov a bez počítadiel `verzia`; `Zmena::nahladLenUdaje`). Uloženie ide tou istou cestou ako zverejnenie
  (záloha, História, Vrátiť), len bez súborov webu. Formulár odoslaný bez zmeny tlačidlo nemá („Na webe by sa nič
  nezmenilo.“).
- **Čo sa zmení** (`Rozdiel::vety`): pribudli vety „platí do …“ / „bez dátumu Platí do“, „nový obrázok na karte“ /
  „na karte bude znova leták“ / „bez obrázka na karte“ a veta, keď sa nad tabuľkou cien zmení nadpis bez zmeny cien
  (iný nadpis tabuľky alebo poznámka → „zadané …“; potvrdenie cien po novom cenníku → „ceny platia aj podľa cenníka
  z …“). „Texty pre Google“ sú v zozname len vtedy, keď sa naozaj zmenili. Veta na obrazovke Cenník ráta len viditeľné
  akcie s cenami z aktuálneho cenníka (len ich sa voľba „Zatiaľ ich skryť“ / „Ceny ostávajú rovnaké“ týka).
- **Jedinečnosť nadpisov, názvov a popisov pre Google** (`Kontrola::vystup`) ráta aj stránky, ktoré zmena ešte len
  vytvára: nová akcia s názvom inej viditeľnej akcie sa zastaví hneď v prvom náhľade (predtým prešla a zablokovala až
  ďalšiu zmenu). Rada hovorí, čo pomôže (`Kontrola::radaRovnake`): pri akcii prepísať pole v časti „Ďalšie nastavenia“
  alebo jednu z akcií skryť, pri novinke zmeniť názov (krátky popis); „Upraviť ďalej“ otvorí formulár s rozbalenou
  časťou Ďalšie nastavenia.
- **Cena s medzerou medzi tisíckami** („1 250“, „1 250,50 €“, aj s pevnou medzerou skopírovanou z cenníka) sa prijme
  a uloží bez medzery („1250,50 €“, `Ulohy::normalizujCenu`); veta pri odmietnutej cene povie, že slová „od“ a „s DPH“
  patria do poznámky pod tabuľkou.
- **Veľké písmená v textoch zo správy**: čo majiteľ napíše veľkými písmenami („Omietky KNAUF a WEBER“, „tvárnice
  YTONG“), je na webe veľkými. Pravidlo pre verzálky starého webu (`texty._verzalky`, opravy značiek `OPRAVY_VELKE`:
  PORFIX, YTONG, CITY STONE DESIGN) platí len mimo oblastí správy: `vykreslenie.txt` a všetko vo `vykreslenie.py` volá
  `texty.opravy(…, velke=False)` a `texty._typografia(…, verzalky=False)`, `build.py` pri zápise stránky v oblastiach
  `<!--s:ID-->` tiež (`texty.opravy_stranky`, `texty.uprav`), v PHP `Typografia::txt`, `opravy(…, false)`,
  `typografia(…, false)` (zoznam `opravy_velke` v `sprava/kostry/typografia.json`). Na textoch balíka sa tým nič
  nemení (v údajoch žiadne také slovo nie je, `build.py` dáva tie isté stránky do bajtu); brána
  `nastroje/sprava_zhoda.py` to stráži riadkom „veľké písmená z údajov“. Index hľadania `assets/index.json` si jednotný
  tvar značiek necháva (Ytong, Porfix) v Pythone aj v PHP.
- Rozpracovaná zmena akcie s cenami, ktorú pred aktualizáciou uložila staršia verzia správy, má chybu „zadané dnes“
  už v sebe; náhľad to teraz povie vetou „nad cenami bude „Akciové ceny (zadané …)“ namiesto odkazu na cenník“ –
  takú zmenu treba zahodiť a urobiť znova.

**Nahrávanie fotiek a PDF** (`sprava/jadro/Subory.php`, `sprava/assets/sprava.js`, od 30. 11. 2026):
- **Kontrola PDF nesmie odmietať obyčajné letáky** (`Subory::pdfSProgramom`, `pdfCasti`). Predtým sa všetky mená
  hľadali v celom surovom súbore a trojica bajtov „/JS“ vznikla v obrázku náhodne (asi raz na 20 MB): zo 143 PDF, ktoré
  firma na webe má, správa odmietla 19. Teraz:
  - dlhé mená `/JavaScript`, `/Launch`, `/RichMedia`, `/SubmitForm`, `/ImportData`, `/GoToR`, `/GoToE` sa hľadajú ďalej
    v celom súbore (v binárnych dátach náhodne nevzniknú);
  - krátke mená `/JS`, `/XFA` a `/AA` len tam, kde v PDF môžu byť menami: v texte mimo tiel prúdov (slovníky objektov,
    teda aj dodatky pripísané na koniec súboru) a v rozbalených objektových prúdoch (`/ObjStm`, aj neoznačený prúd
    s `/First`, ktorý sa začína dvojicami čísel). Binárne telá prúdov (obrázky, písma) sa na ne nečítajú. V celom súbore
    sa `/JS` hľadá len v PDF s menom `/Rendition` a `/XFA` len v PDF s menom `/AcroForm` (inde nemajú účinok);
  - prúdy sa prechádzajú cez `strpos` a `/Length` (lenivý regulárny výraz pri prúde nad 1 MB zlyhal na limite krokov
    a rozbalené prúdy sa potom nekontrolovali vôbec);
  - opatrnosť: telo sa preskočí, len keď je `stream` hneď za slovníkom a prúd má svoj `endstream`; „telo“ s hlavičkou
    objektu („5 0 obj“) alebo s ďalším slovom `stream` (objekt či prúd schovaný v niečom, čo sa ako prúd len tvári) sa
    číta ako text; objektový prúd nad 8 MB alebo taký, čo sa rozbalí na viac než 32 MB, znamená odmietnutie; stlačené
    dáta s pokazeným koncom sa rozbalia, pokiaľ sa dá (tak ich čítajú aj prehliadače PDF); mená zapísané cez `#xx` sa
    pred kontrolou rozvinú.
  - objektový prúd, ktorého telo alebo hranica „čisto“ nevyzerá (slovo `stream`, hlavička objektu či `endstream` za
    stlačenými dátami, poznámka alebo form feed medzi `>>` a `stream`, medzera za `stream`, nepriama `/Length`), prehliadač
    PDF prečíta, preto sa jeho telo (od konca riadka za `stream` po priamu `/Length`, inak po najbližší `endstream`)
    rozbalí navyše (spolu najviac 64 MB, inak odmietnutie). Mená slovníka sa pri „čistom“ prúde berú od konca tela
    predošlého „čistého“ prúdu, teda aj spred slova `stream` schovaného v reťazci slovníka (revízia 1. 12., R1-1, R2-1);
  - dlhé mená sa navyše hľadajú v každom prúde, ktorý sa dá rozbaliť (dáta zlib, aj zapísané ako ASCIIHex), pri každom
    slove `stream`, nezávisle od slovníka (`pdfDlheVPrudoch`; rozbaľuje sa po kúskoch bez hromadenia v pamäti, všetky
    prúdy spolu najviac 512 MB – PDF firmy majú najviac 32 MB);
  - objektový prúd s prediktorom (`/DecodeParms`) alebo s filtrom, ktorý správa nerozbalí (ASCIIHex, ASCII85 …), sa
    odmietne (R2-2; PDF firmy také nemajú); neoznačený prúd s `/First` a prediktorom sa posúdi po odstránení prediktora
    zo začiatku dát; skúšobné rozbalenie začiatku neoznačeného prúdu sa ráta do limitu 64 MB (R2-3).
  Čo sa nekontroluje: objektový prúd zamknutého PDF (`/Encrypt`) sa bez hesla nedá rozbaliť; dlhé mená v prúde
  s prediktorom, ktorého slovník kontrola nespozná, alebo v kódovaní ASCII85.
  Skúška na všetkých PDF firmy je v jednotkových testoch („PDF z webu (143): správa neodmietne ani jedno“).
- **Príloha v PDF neprekáža** (`/EmbeddedFile`, `/EmbeddedFiles`): PDF z tlačových programov (Acrobat Distiller) nesú
  súbor s nastavením tlače – 12 PDF firmy. Odmietne sa len príloha spolu s akciou, ktorá sa spúšťa sama (`/AA`,
  `/OpenAction` s akciou). Samotné `/OpenAction [strana …]` hovorí len, kde sa PDF otvorí (17 PDF firmy), a neprekáža.
  Veta pri odmietnutí hovorí, čo urobiť (Tlačiť → „Uložiť ako PDF“ → nahrať nový súbor).
- **Veľkosť súborov**: `sprava.js` pred odoslaním porovná PDF (25 MB), fotku po zmenšení (15 MB) a celú požiadavku
  s limitmi, ktoré server napíše na `<body>` (`data-max-pdf`, `data-max-fotka`, `data-max-spolu` = `post_max_size`,
  najviac 28 MB – `Prostredie::limitPoziadavky`). IIS totiž požiadavku nad 30 000 000 bajtov odmietne vlastnou chybovou
  stránkou skôr, než sa spustí PHP; `sprava/web.config` sa preto nemení (zamknutý `requestLimits` by správu zastavil).
  Pri prekročení sa nič neodošle, veta je pri poli a formulár ostáva vyplnený. Pri poliach na PDF je „Najviac … MB“
  z toho istého čísla, s ktorým porovnáva prehliadač: `Subory::maxPdf` = najmenej z 25 MB, `upload_max_filesize`
  a `limitPoziadavky` − 100 000 B (rezerva na polia formulára ako v `sprava.js`), takže nápoveď a veta pri poli si
  neprotirečia ani na hostingu s 8 MB (R2-5).
  Server: keď požiadavka prekročí `post_max_size`, PHP zahodí polia aj súbory (chýba aj kontrolné pole formulára);
  `index.php` to spozná (`Prostredie::privelkaPoziadavka`: prázdne `$_POST` aj `$_FILES`, `CONTENT_LENGTH` nad limitom)
  a vráti majiteľa na tú istú obrazovku s vetou o veľkosti namiesto „Formulár vypršal“.
  Neriešené, lebo to určuje hosting: bez skriptov v prehliadači požiadavku nad 30 000 000 bajtov odmietne IIS vlastnou
  stránkou; ak IIS posiela hlásenia PHP zo štandardného chybového výstupu ako chybu 500 (FastCGI `stderrMode`), dostane
  ju aj požiadavka nad `post_max_size` (PHP k nej píše varovanie ešte pred spustením správy).
- **Fotka sa odošle až pripravená**: kým prehliadač fotku zmenšuje („Pripravujem fotku…“), tlačidlo formulára je vypnuté
  a odoslanie sa nevykoná; po 30 s bez odpovede prehliadača sa formulár odomkne a ide pôvodná fotka. Výsledok staršieho
  výberu súboru sa nepoužije.
- **Priehľadné pozadie** (PNG, WebP) je vždy biele: prehliadač pred prevodom na JPEG vyplní plátno bielou, server
  podkladá bielu aj pod WebP (predtým len PNG; veľký PNG mal po prevode v prehliadači čierne pozadie).
- **HEIC a HEIF z iPhonu**: keď prehliadač fotku nevie otvoriť (Chrome a Edge v počítači), veta hneď pri poli povie, čo
  urobiť (poslať si ju z iPhonu e-mailom alebo nahrať priamo z iPhonu), a nič sa neodošle; tú istú vetu dá aj server
  (`Subory::VETA_HEIC`, typ podľa `finfo` alebo hlavičky `ftyp`). Na skutočnom iPhone neoverené – atribút `accept`
  polí ostal, ako bol.
- **Otočenie fotky bez rozšírenia `exif`** (v PHP pre Windows je predvolene vypnuté): `Subory::orientacia` prečíta
  značku Orientation z úseku APP1 súboru JPEG sama; kde rozšírenie je, používa sa ďalej ono.
- **Záloha pre programátora bez rozšírenia `zip`** (`Export::archiv`): súbor TAR cez `PharData` sa zapisuje jedným
  zápisom (`buildFromIterator` medzi `startBuffering` a `stopBuffering`; pridávanie po jednom súbore malo čas úmerný
  druhej mocnine počtu súborov – namerané 150 nahrávok 1 s, 300 nahrávok 4 s, 600 nahrávok 17 s, teraz 600 nahrávok
  0,1 s) a obrazovka Nastavenia píše druh súboru, aký naozaj vznikne (ZIP alebo TAR). `nastroje/sprava_import.py` berie
  oba a z oboch prečíta ten istý obsah.
- **Časové limity** (pomalé pripojenie na Windows, kde sa do limitu PHP ráta aj čakanie na sieť): `sprava/.user.ini` má
  `max_input_time = 300` a sťahovanie zálohy si predĺži čas (`set_time_limit`). Limity FastCGI v IIS (`requestTimeout`,
  `activityTimeout`) sa z balíka nastaviť nedajú – nastavuje ich hosting.

**Inštalácia na Forpsi – len Hosting Linux.** Hosting Windows Forpsi nemá PHP (časť Balík pre Forpsi, F-01), správa
tam nepôjde. Postup pre laika krok za krokom je v balíku
`FORPSI=linux` (`NAVOD-FORPSI.pdf`); tu je to isté pre programátora.
1. Doména musí mať HTTPS (bez neho správa ukáže len stránku s postupom): v účte Forpsi Webhosting → web → SSL certifikát
   → Spravovať → Požiadať o certifikát (bezplatný DV SSL len pre doménu registrovanú vo Forpsi a na DNS Forpsi, F-12, F-13).
   PHP 8.1 – 8.5 (odporúčané 8.3, volí sa v administrácii, F-02) s GD (WebP) – či ho PHP na Forpsi má, je neoverené (F-22).
2. Pred balíkom stiahnuť a importovať zmeny z hostingu (bod Zmeny z hostingu nižšie; pri prvej inštalácii netreba).
   Balík so správou: `SPRAVA=1 SPRAVA_REVIZIA=<revízia z data/verzia.json> bash nasadenie/balik.sh . <výstup>` –
   bez zhodnej revízie balík odmietne vzniknúť (poistka, aby nový web neprepísal zmeny majiteľa). Do balíka ide
   `sprava/` bez testov, `sprava/semeno/` (počiatočné údaje), `sprava/verzia.json`; nikdy `data/`, `nastroje/`, údaje
   správy ani zálohy. Bez `SPRAVA=1` je balík ako doteraz plus ochranné súbory `img/s/`, `pdf/s/`.
3. Nahrať obsah balíka do `www` (FileZilla; na novom hostingu `/<doména>/www`, F-03). Správa si vytvorí priečinok
   údajov **mimo webu** vedľa `www` (`sprava-data/`); ak tam PHP nesmie zapisovať, vytvorí `www/sprava-data-<32 hex>/`
   s `.htaccess` (a `web.config` pre IIS) a sondou overí, že je z internetu nedostupný – inak sa zastaví.
   **Keď PHP beží pod iným používateľom než FTP** (staršie servery Forpsi, F-18; pre nový hosting neoverené): po nahratí
   cez FTP (priečinky 755) správa nevie vytvoriť ani priečinok údajov a ukáže „Správa webu sa nedá spustiť: priečinok
   údajov nie je dostupný“ s postupom – vo FileZille práva 757 na `www` a podpriečinky (len priečinky). Potom údaje
   vzniknú vo `www/sprava-data-<hex>` s právami 0705 a súbor s kódom 0604, aby ho majiteľ cez FTP prečítal
   (`Nastavenie::cudziVlastnik()`); účet, tajomstvo a záznam majú 0600, podpriečinky 0700. Stránky, ktoré správa
   prepíše, patria potom používateľovi PHP (644): FTP ich neprepíše, len zmaže a nahrá znova (priečinok je jeho) –
   pri ďalšom balíku na to myslieť. Celé to skúša `nasadenie/test-forpsi.sh` na Apache s mod_php.
4. Otvoriť `https://…/sprava/` → kontrola servera (HTTPS, PHP, rozšírenia, zápis do priečinkov webu, sondy: údaje
   nedostupné, PHP sa v `img/s` a `pdf/s` nespúšťa, `sprava/` zakázaná, značky v stránkach, web = údaje; dva
   informačné body: „Súbory vytvorené správou“ – či PHP beží pod iným používateľom než FTP – a „.htaccess v koreni
   webu“). Ak hlási zápis, nastaviť priečinkom webu práva 757 (hlásenie povie ako). Pred prihlásením ukáže len súhrn.
5. Prvé nastavenie spolu s majiteľom: Vytvoriť overovací kód → správa zapíše `PRVY-KOD.txt` do priečinka údajov
   (čitateľný len cez FTP – FileZilla alebo WebFTP –, kód platí 24 h, 5 pokusov, nový najskôr o 15 min) → kód opísať → meno a heslo
   (aspoň 10 znakov, nie známe ani s názvom firmy). **Žiadne predvolené heslo ani účet neexistuje**; heslo je len ako
   odtlačok (Argon2id/bcrypt). Zabudnuté heslo: rovnako cez `OBNOVA-KOD.txt` (1 h); núdzovo zmazať `ucty.json` cez FTP.

**Bezpečnosť.** Relácia s `HttpOnly`, `SameSite=Strict`, `Secure`, prísny režim, nečinnosť 2 h; zapamätané zariadenie
30 dní s rotáciou tokenu (starý token odhlási zariadenie); CSRF token + kontrola Origin; 5 zlých hesiel z jednej
adresy = 15 min, 10 = 1 h (celkový zákaz pre všetkých nie je, aby cudzí nezamkol majiteľa); pokusy o kód 5 z adresy,
200 spolu, nový kód hneď po zmazaní súboru s kódom cez FTP; hlavičky `no-store`, `noindex`, CSP, `DENY` rámy
(`X-Robots-Tag` na `/sprava/` posiela `.htaccess` aj PHP, zámerne – chráni aj statické súbory a funguje aj bez
mod_headers; dvojitá hlavička je neškodná).
Fotky: v telefóne zmenšené na 2 400 px, na serveri len JPEG/PNG/WebP do 15 MB a 40 Mpx, prekódované cez GD do WebP
(a AVIF, ak server vie) v šírkach 600 a 1 200 px nikdy väčších ako originál, bez EXIF a GPS, meno vždy od servera
(`img/s/<rok>/<mesiac>/…`), nič sa neprepisuje. PDF: do 25 MB, bez programov – JavaScript, spúšťanie súborov, formuláre
XFA, odosielanie údajov (`pdf/s/…`; čo presne sa kontroluje, je v odseku Nahrávanie fotiek a PDF vyššie).
`img/s/` a `pdf/s/` zakazujú spúšťanie (`.htaccess`, `web.config`). Testy: `sprava/testy/bezpecnost.sh`.

**Zmeny z hostingu späť do repozitára.** V správe Nastavenia → Stiahnuť zálohu (heslo) → ZIP s `data/`, `img/s/`,
`pdf/s/` a odtlačkami súborov (na serveri bez rozšírenia PHP `zip` súbor TAR s tým istým obsahom). Potom
`python3 -I nastroje/sprava_import.py <zip alebo tar>`: overí cesty a typy súborov,
skopíruje, spustí `build.py` a porovná výsledok s hostingom (cez `nasadenie/profil.py`, bez `lastmod`); 0 rozdielov
je podmienka, rozdiel znamená chybu kódu, nie obsahu. Commit „Stavebniny Richtárik: obsah zo správy k <dátum> (r<n>)“.
**Pravidlo: pred každým novým balíkom najprv import.** Ak by sa na hosting predsa nahral starší web, správa to po
prihlásení ukáže a tlačidlo „Vrátiť na web moje zmeny“ vykreslí web znova z uložených údajov (aj telefón a e-mail mimo
označených oblastí).

**Čo správa nemení:** vzhľad, menu, katalóg a značky (okrem vety pod nadpisom kategórie), ostatné albumy galérie (výstavy),
texty mimo označených oblastí, značku „Stavebniny Richtárik“, uvítanie, prechádzku, tému, presmerovania a štruktúru JSON-LD
(to ostáva v `build.py` a `index.html`). Asistent: hodiny v znalostiach, odpovediach a v okne (`asistent.js`,
`asistent-ukazka.js`) aj odpovede z Častých otázok zosúladí správa aj `build.py` (riadok `znalosti asistenta z dát`);
odpoveď na otázku o cene novinky je v údajoch novinky (`asistent.odpoved`, pole „Odpoveď chatu“; pri skrytej novinke
veta, že už nie je v ponuke) a všeobecná odpoveď „Čo máte nové v ponuke?“ sa skladá zo zoznamu viditeľných noviniek
(`Vykreslenie::asistent_novinky` = `vykreslenie.asistent_novinky`, slová pôvodných noviniek v `build.py`
`ASISTENT_NOVINKY` → `konstanty.json`; pri dnešných údajoch presne doterajšia odpoveď). Časť „Novinky v ponuke“
v `asistent/znalosti/richtarik.md` je písaná ručne a správa ju nemení; starú cenu v nej náhľad len oznámi;
novú akciu či novinku do znalostí nepridá – `build.py` to vypíše ako `POZOR` a pred zapnutím asistenta ju treba
doplniť (`asistent/README.md`). Krok späť pri novej akcii alebo novinke ju len skryje (stránka ostane s vetou, že
skončila, a `noindex`); úplne ju odstráni programátor. Úvod (`index.html`) má v kartách akcií typografiu podstránok
(nezlomiteľné medzery pred € a jednotkami): pri 1024 px je rad kariet o riadok (24 px) vyšší, inak bez rozdielu;
`sprava_zhoda.py --referencia` preto `index.html` porovnáva po zjednotení medzier.

**Príprava starých stránok na úpravy** (schéma údajov 2; `sprava/jadro/Migracia.php`, `Bloky.php`). Pôvodný obsah
8 starých noviniek je v `data/novinky.json` ako bloky (`bloky`: nadpis, text, zoznam, cenník, fotky, PDF, tabuľka,
výrobky, medzera; text je konečný, jediná značka je `**tučné**`) a na stránke v oblasti `novinka-obsah` (šablóny
`sprava/sablony/blok-*.html` a `novinka-obsah.html`, vykreslenie `Vykreslenie::bloky_html` = `vykreslenie.bloky_html`).
Karta novinky s `karta.auto` ukazuje najnižšiu cenu z prvého cenníka v blokoch (text riadka, nič sa neprepočítava; riadok
bez znaku € sa nepočíta; uložená cena karty `karta.cena` sa pri každej úprave blokov drží rovnaká, `Obsah::kartaAuto`);
skrytá novinka obsah nevykreslí. Na živom webe to urobí správa sama, opravný balík nesie len `sprava/`: po prihlásení
pri otvorení obrazovky (GET) `Migracia::automaticky` rozoberie **živé** stránky prísnym rozborom (`Bloky::rozober`,
povolené sú len tvary, ktoré vyrába vykreslenie), overí, že vykreslenie blokov dá pôvodné bajty (znaky CR sa
ignorujú), a až potom vloží dve značky; každá stránka sa pripraví celá alebo vôbec a mimo značiek sa nezmení ani bajt
(aj konce riadkov CRLF). Zápis ide jadrom zverejnenia (`Zmena::zapisCiele`: záloha, denník zápisu, premenovanie,
overenie): v Histórii je záznam „Príprava starých stránok na úpravy“, ktorý sa dá vrátiť, kým je najnovší (potom
schéma 1 a stav `vratena`; znova len tlačidlom Pripraviť znova v Skontrolovať server). Pri rozpracovanej zmene
príprava čaká a Domov povie prečo. Výsledok a dôvody pre stránky, ktoré ostali bez zmeny, sú v Nastavenia →
Skontrolovať server (tlačidlo Skúsiť znova), v `data/verzia.json` → `migracia` a v denníku. Kým stránka oblasť nemá,
kontroly zverejnenia a servera ju nečakajú (`Migracia::NOVE_OBLASTI`); vrátenie staršej zálohy spred prípravy doplní
bloky z terajších údajov (`Migracia::doplnStare`), inak by pôvodný obsah z webu zmizol. Pôvodné obrázky majú
`width=640` bez úvodzoviek (kontrola to prijme); veľká zmena veľkosti stránky len v oblastiach s blokmi (skrytá
novinka) je upozornenie, nie chyba. V repozitári to isté urobí `php nastroje/migracia_repo.php .` (ten istý krok
a rozbor; zapíše len údaje, stránky potom `python3 build.py`, ktorý obsah každej novinky píše z blokov a novinku zo
starého webu bez blokov odmietne). Oblasti sú konečný výstup vykreslenia: úpravy celej stránky v `build.py`
(`uprav_vystup`: opravy, typografia, nadpisy, drážky, rozmery) platia len mimo nich (`mimo_oblasti`). Návrat
k staršej správe: najprv v Histórii vrátiť prípravu, až potom nahrať starší `sprava/` (staršia správa oblasť
`novinka-obsah` nepozná).

**Obsah stránky novinky v správe** (`sprava/obrazovky/bloky.php`, `Obsah::blok`, `Bloky::zFormulara`). Obrazovka
novinky má časti Ceny na tejto stránke (bloky s cenou, Upraviť), Obsah stránky (jeden riadok na blok, ↑ ↓, + Pridať:
Cenník, Nadpis, Text, Zoznam, Fotky, PDF), Karta v zozname noviniek (Fotka z fotiek novinky, Cena s „Najnižšia cena
z cenníka“ = `karta.auto`, Bez obrázka), Text na úvodnej stránke (`popis_uvod`) a v Ďalších nastaveniach nadpis
stránky, texty pre Google a odpoveď chatu. Obrazovka bloku (`?s=blok&id=…&b=…`) je jeden malý formulár na blok
(najväčší, výrobky Garáží, odošle 167 polí; posledné skryté pole `_cely` odhalí formulár orezaný limitom servera);
riadky (cenník, tabuľka, fotky, PDF, výrobky, parametre) posúva a pridáva `sprava.js` (`data-hore`, `data-dole`,
`data-pridaj` so vzorom `<template>`), poradie posiela `poradie[]`. Formulár posiela len texty: cesty k obrázkom
a PDF, rozmery a obaly obrázkov sa berú z uložených údajov podľa poradového čísla alebo z novej nahrávky (`Subory`).
Text sa kontroluje ako ostatné polia (`< > { } \` nie, dĺžky v `Bloky`, nespárované `**` nie); typografia webu sa
použije len na zmenené pole, nezmenené ostane do bajtu (`Bloky::pole`). Cena: `Bloky::cena` (ako ceny akcií a navyše
„od“, rozpätie, %, dovetok v zátvorke, „na dopyt“). Úkony `blok-ulozit`, `blok-pridat`, `blok-zmazat`, `blok-vyssie`,
`blok-nizsie` (CSRF, prihlásenie, verzia novinky a stav obrazovky `_z`) idú do rozpracovanej zmeny a späť na novinku.
Náhľad vypíše zmeny cenníka po riadkoch (`Rozdiel`) a starú cenu, ktorá ostala v popise, textoch pre Google, ručnej
cene na karte alebo odpovedi chatu, s tlačidlom „Nahradiť starú cenu aj tam“ (`novinka-nahradit-cenu`,
`Obsah::stareCeny`, `nahradCenyNovinky`). Texty pre Google pôvodných noviniek sú ručné (`seo.rucne`) a správa ich
sama nemení; zložené sa skladajú znova pri zmene názvu alebo popisu, jednoslovný názov („Stone“) si nechá nadpis.

**Fáza 2: časté otázky, zľavy, doprava pri akciách, akcie** (príprava verzie 3; `Caste.php`, `Sulad.php`,
`Migracia.php` kroky `zlavy-fakty` a `doprava-akcie`). Web, ktorý pripravila staršia správa (verzia 1), po aktualizácii
spustí kroky znova: hotové stránky a údaje kroky preskočia, pripravia sa len nové (každý krok zvýši
`Migracia::VERZIA`, jeho oblasť je v `NOVE_OBLASTI` a jeho údaje v `doplnStare`). Krok `zlavy-fakty` rozoberie zoznam
zliav v páse Zákaznícka karta na úvode a v O nás (`ul.f-zlavy` → oblasť `karta-zlavy`, šablóna `karta-zlavy.html`) do
`cennik.zlavy` (`hotovost`, `karta`, `firmy_nadpis`, `firmy`); percentá vo vete o zľavách (`cennik.zlava`: `{hotovost}`,
`{karta}`) a v odpovediach častých otázok `zlava-karta`, `platba-karta`, `zlava-cennik` (`{zlava_hotovost}`,
`{zlava_karta}`) sa zmenia na premenné len tam, kde dosadenie dá do znaku ten istý text. Premenná znamená číslo aj
s „ %“ („5 %“). Ručný úvod `index.html` dostane značky od `nastroje/migracia_repo.php` (ostatné stránky vyrába
`build.py`). Krok `doprava-akcie` rozoberie dva zoznamy na stránke Doprava za vetou o cenníku do `texty.doprava_akcie`
(`cennik`, `dalsie_uvod` s odkazom `[Akcie]`, `dalsie`; riadok `nazov`, `odkaz`, `text`, `akcia`); riadok skrytej akcie
alebo novinky sa nevykreslí (`Vykreslenie::doprava_polozka_na_webe`) – to je jediná viditeľná zmena prípravy, len keď
je akcia skrytá, a História ju pomenuje. Vrátenie prípravy verzie 3 vráti len stránky a údaje fázy 2 (schéma ostane
ako pred ňou). Editory: dlaždica **Časté otázky** (`?s=caste`, `?s=otazka`; témy s premenovaním a poradím, ↑ ↓,
premenné ako slová v hranatých zátvorkách „[otváracie hodiny]“, „[telefón]“, „[zľava v hotovosti]“ s tlačidlami
`data-vloz`, väzba odpovede na ceny akcie s náhradnou vetou – po úprave odpovede sa ceny väzby vezmú z akcie znova),
**Cenník a letáky → Zľavy so zákazníckou kartou** (`Ulohy::zlavy`, popis novej akcie pre Google z percent
`Seo::akciaDoplnok`), **Texty stránok → Doprava pri akciách** (`?s=doprava`, `Obsah::dopravaAkcie`; odkaz len zo
zoznamu akcií, noviniek a katalógu). Akcie: kartu bez vlastnej stránky možno skryť, zmeniť jej cieľ (katalóg alebo
novinka) a text odkazu a pridať novú („Len karta“); „Platí do“ je na webe („Akcia platí do …“ pri akcii a na karte);
ceny v tabuľke akcie ako v cenníku novinky (`Bloky::cena`: „od“, rozpätie, %, dovetok v zátvorke, „na dopyt“); + Ďalšia
tabuľka a Odstrániť celú tabuľku; prepínače `zlava_veta` (veta o zľavách, napr. vypnúť pri Fakro so Zľavou 20 %)
a `cennik_odkaz` (odkaz na cenník akcií; predvolene áno, do údajov sa uloží len zmena); vlastný text odkazu na PDF.
Náhľad (`Sulad`): stará suma z akcie v Doprave pri akciách a v Častých otázkach (riadok s väzbou na akciu alebo
s jej názvom) a staré percento zľavy vo vete, odpovediach, popisoch akcií pre Google a v obsahu noviniek, s tlačidlom
„Nahradiť … aj tam“ (`nahradit-suvis`). Fáza 2 nepridáva súbor údajov (opravný balík bez semena nič nezamkne).

**Fáza 2e až 2g: vety v katalógu a pri novinkách, staršie letáky, leták Schiedel, Kontakt a firma, texty pre Google**
(príprava verzie 4; `Migracia.php` kroky `kat-lede`, `novinky-lede`, `letak-casti`, `kat-obr`, `kontakt-platby`, `meta`).
Každý krok rozoberie živú stránku, overí, že vykreslenie údajov dá tie isté bajty (aj s CRLF), a obalí časť značkami;
stránka, ktorá neprejde niektorým krokom, ostane celá bez zmeny (aj bez značiek ostatných krokov; `Migracia::beh` sa
zopakuje bez nej) a je v Skontrolovať server. `kat-lede`: úvodná veta 15 kategórií katalógu (`<p class=lede>` v hlavičke)
→ `texty.katalog_lede` (editor Texty stránok → Upraviť vety v katalógu, `?s=katalog`). `novinky-lede`: veta pod nadpisom
Novinky na úvode a na stránke Novinky → `texty.uvod_novinky_lede`, `texty.novinky_lede` (reťazec, alebo `null` = zložená
z názvov viditeľných noviniek, na úvode tých na úvode; Texty stránok, „Skladať z názvov noviniek automaticky“). Nový súbor
údajov **`data/stranky.json`** (časti stránok v blokoch ako obsah novinky): `letak-casti` rozoberie na Akciovom letáku časť
Staršie letáky (oblasť `letak-stare`) a Reklama (`letak-reklama`); pôvodné fotky majú rozmery s úvodzovkami
(`uvodzovky: true` v bloku fotiek). Staršie letáky zo stránky Akcie (`cennik.stare_letaky`) sú odteraz aj na Akciovom
letáku na začiatku zoznamu PDF – jediná viditeľná zmena prípravy, História a oznam ju povedia a v Ďalšie časti stránok
sa dá vypnúť (`akcie_letaky`). `kat-obr`: leták Schiedel (`img/p/571.webp`) na karte značky v Komínových systémoch (bez
neho len logo) a vedľa loga na stránke Schiedel → oblasť `kat-obr-571` s blokom fotiek (jeden obrázok, popis je jeho
alternatívny text; odstrániť alebo nahradiť). Editor časti stránok: dlaždica **Ďalšie časti stránok** (`?s=casti`,
`?s=cast&cast=<stránka>--<oblasť>`, obrazovka bloku `?s=blok&cast=…`; `Obsah::blokCasti`, verzia časti proti súbehu).
`stranky.json` (a od opravy 4 `katalog.json`) je v `Nastavenie::DATA`, `Zmena::MENA`, `data_sprava.SUBORY`, semene `balik.sh` a `sprava_import.py`
(POVOLENE); keď ho údaje správy nemajú (opravný balík bez semena na webe so staršou správou), `Nastavenie::zabezpecData`
ho založí ako `{}` (`Nastavenie::PRAZDNE`), takže sa správa nezamkne. `kontakt-platby`: spôsoby platby v karte Firemné
údaje a platba na Kontakte → `firma.platby` [{`nazov`, `pozn`}]. Dlaždica **Kontakt a firma** (predtým Telefón a e-mail):
aj názov firmy (`majitel`), ulica, PSČ a mesto, IČO, DIČ, odkaz na mapu a spôsoby platby; staré podoby sa nahradia vo
všetkých verejných súboroch aj mimo oblastí tak ako telefón (`Kontakt::pary`: názov aj s dlhou pomlčkou, mesto aj
„Nitra – Horné Krškany“ a bez PSČ, odkaz na mapu aj s `&amp;`; to isté `nastroje/kontakt.py`; názov, ulica a mesto sa
nahrádzajú bez escapovania aj v atribútoch a údajoch pre Google, preto v nich správa neprijme znaky `" & '` – úvodzovky
„ “ a slovo „a“ áno); `ld-firma` berie názov,
PSČ a obec z údajov (`Vykreslenie::psc_mesto`); grafiky s adresou majú nový kľúč `mesto` v `udaje_platia` (ulica
a meno sú v `GRAFIKA_UDAJE` rozdelené, aby ich nahradenie adresy neprepísalo). `meta`: titulok, popis, theme-color, og:title
a og:description v hlavičke 51 stránok bez oblasti meta (úvod, O nás, Služby, Doprava, Časté otázky, Galéria, Novinky,
katalóg, 404 s riadkom noindex za titulkom – `noindex_po` v `meta.html`) → `texty.stranky[stránka]` (`titulok` bez
„ | Stavebniny Richtárik Nitra“, `popis`; úvod `pripona: false`); dlaždica **Texty pre Google** (`?s=google`, `?s=google&p=…`)
s počítadlami a kontrolou dĺžky ako náhľad (titulok s príponou najviac 60, popis 120 až 155), pri Kontakte, Akciách a Letáku
aj `firma.kontakt_popis`, `cennik.akcie_popis`, `cennik.letak_popis` so slovami „[otváracie hodiny]“, „[dátum cenníka]“.
`build.py` vykreslí nové oblasti z údajov (stránka bez údajov ostane ako predtým, kým ju `nastroje/migracia_repo.php`
nepripraví). Index hľadania `assets/index.json` príprava zostaví znova, keď sa zmenil viditeľný text (Akciový leták,
riadok skrytej akcie na Doprave; `Zmena::indexPoPriprave`), vrátenie prípravy vráti aj ten; sitemap sa nemení.
`odmigruj.php --faza2`: stav po príprave verzie 3 (bez krokov verzie 4, bez `stranky.json`, Akciový leták
bez letákov zo stránky Akcie). Overené na replike živého webu s CRLF so starou správou 7c2e3cd6 aj e70c6d21 (zmeny
starou správou, nová a skrytá novinka, skrytá akcia) aj po príprave fázy 2 (5713d2b5): opravný balík bez semena,
založenie `stranky.json`, príprava (stránky mimo značiek bajtovo rovnaké, Akciový leták len o letáky zo stránky Akcie),
druhý beh, Vrátiť a Pripraviť znova, letáky vypnuté, veta v katalógu, texty pre Google, nová adresa vo všetkých súboroch
a jej vrátenie. Vrátenie zálohy spred prípravy, v ktorej bol iný telefón alebo adresa (zmena starou správou), dá
textom doplneným z terajších údajov (napríklad popis stránky 404 z prípravy, skrytá novinka pridaná po zálohe) kontakt zo
zálohy ako celému webu (`Migracia::kontaktZalohy`), inak by web nezodpovedal údajom. Záverečná skúška (7. 12. 2026):
balík z ee342004 s CRLF a skutočným súborom zo živého webu, stará správa 7c2e3cd6 (a raz aj oprava-2 e70c6d21) s prvým
nastavením a zmenami hodín, telefónu a ceny akcie v prehliadači, opravný balík OPRAVA=3 rozbalený cez priečinok sprava:
neprihlásené požiadavky nič nespustia, po prihlásení Hotovo 83 z 83 stránok (každý krok bez chyby), mimo značiek všetky
stránky bajtovo rovnaké s CRLF (okrem letákov na Akciovom letáku), úpravy starou správou ostali; ceny kameňov, odpoveď
v častých otázkach, zľava v hotovosti, doprava pri akcii, veta v katalógu, ulica a titulok pre Google zverejnené, titulok
vrátený v Histórii, kontrola servera bez chyby. Stará správa 7c2e3cd6 nechávala na webe s CRLF pred koncovou značkou oblasti osamotené CR
(`</script>\r<!--/s:ld-firma-->`); nové vykreslenie oblasti ho už nedá (neviditeľné, porovnanie stránok ho ignoruje). Ostáva (P3): oblasť `faq-pata` (veta „Nenašli ste odpoveď?…“ pod otázkami) a ďalšie časti
plánu (G11 zvyšok, G12 až G18).

**Oprava 4, etapa 0: základy** (plán `PLAN-4`, časť 4.0; na webe ani v správe sa nič viditeľné nemení, `Migracia::VERZIA`
ostáva 4). Pripravuje rámec, do ktorého ďalšie etapy pridajú vlny 5 (vrch stránok, galéria, služby), 6 (katalóg) a 7 (úvod
a spoločné časti):
- **Vlny prípravy** (`Migracia::VLNY`, `VLNA_KROKU`, `kroky($do)`): jedno spustenie pripraví jednu vlnu, zapíše jeden záznam
  Histórie („Príprava starých stránok na úpravy: <meno vlny>“; vlna 4 má meno bez dovetku ako v oprave 3) s číslom vlny
  v manifeste zálohy. Web so staršou správou prejde po prihlásení vlny, ktoré mu chýbajú, jednu po druhej: ďalšia vlna sa
  v tej istej požiadavke začne len do 5 s od začiatku (`CAS_VLNY`; starý IIS ukončí PHP po 30 s, jedna vlna smie trvať
  najviac 8 s), zvyšok pri ďalšom otvorení. Kým vlny čakajú, správa namiesto obrazovky pošle malú stránku „Pripravujem
  správu na novú verziu (krok 2 z 4). Nič netreba robiť, pokračuje sama.“ s `<meta http-equiv="refresh" content="1">`
  (obyčajné otvorenie stránky, bez JS; `obrazovka_pripravujem` vo `web.php`). Kroky starších vĺn sa pri novšej vlne spustia
  len na stránkach, ktoré svoju oblasť nemajú alebo sa predtým nepripravili (lacný test na značku oblasti); ručné
  „Skúsiť znova“ prejde všetko. Oznam na Domove sa pri ďalšej vlne dopĺňa, neprepisuje (`Zmena::oznamMigracie`).
- **Reťazové vrátenie** (`Migracia::vratit`): prípravu vlny možno vrátiť, keď sú novšie vlny už vrátené (7, potom 6, potom
  5), súbory vlny sú presne v stave po nej a nič nečaká; vráti sa aj číslo hotovej vlny a správa krokov (`stav: vratena`).
  Zverejnenie majiteľa medzi vlnami vrátenie zastaví vetou prečo – okrem zverejnenia, ktoré majiteľ potom celé vrátil
  tlačidlom Vrátiť bez ďalších úprav (záznam si pamätá `vracia`). História má pri prípravách opravy 4 časť Technické
  záznamy s tlačidlom **Vrátiť prípravu opravy 4** (`Migracia::vratitOpravu4`: vlny od najnovšej, každá vlastný záznam,
  zastaví sa pri prvej, ktorá sa vrátiť nedá). Vety o vrátení a riadok kontroly servera sa skladajú z opisu krokov
  (`popisKrokov`), nie z pevných zoznamov. Kým je príprava vrátená, sama sa nespustí a Domov aj Skontrolovať server
  hovoria, čo sa zatiaľ nedá upravovať a kde ju spustiť znova (Pripraviť znova).
- **Pravidlá oblastí:** `NOVE_OBLASTI` je mapa oblasť → vzor stránok, na ktorých smie chýbať (`null` = všade);
  `NAHRADENE` hovorí, ktoré staršie oblasti nová prevezme. `Migracia::ocakavane($ids, $zivy, $stranka)` (volá ho
  `overStranku`, `Kontrola::vystup`, `Zmena::stavWebu`) tak prejde stránku v každom medzistave a `stratenaOblast` ráta
  prevzatú oblasť za prítomnú. `doplnStare` dopĺňa aj polia vnorené do existujúcich objektov (`DOPLN`, `doplnCestu`).
- **Chýbajúce údaje nikdy nevyprázdnia časť:** vykreslenie oblasti bez údajov hodí `ChybajuUdaje` a `Vykreslenie::prepis`
  (aj `vykreslenie.prepis` v Pythone) oblasť nechá do bajtu, ako je na stránke. Rozpracovaná zmena zo staršej správy bez
  novších súborov údajov (`Zmena::NOVSIE`) ich dostane z terajších údajov.
- **`KrokObal.php`** (základ krokov od vlny 5): text bez znakov CR s mapou na bajty súboru (začiatok oblasti na prvý bajt,
  koniec za posledný – CRLF, osamelý CR aj zmiešané konce riadkov ostávajú mimo značiek), prvok podľa kotvy počítaním
  hĺbky značiek (nikdy `(.*)` cez celú stránku), odstránenie značiek prevzatých oblastí presným rozsahom bajtov a jedno
  `uprav()` na stránku pre všetky jej oblasti.
- **Bloky:** obyčajná hviezdička je v údajoch `\*` (`Bloky::hviezdicky`, `naFormular`; `**…**` ostáva tučné písmo),
  `Bloky::CESTA` prijme aj `subory/` a prípony png, jpg, doc, mp4 (len údaje; nahrávky sú ďalej len `img/s` a `pdf/s`),
  odkaz mimo webu len `http(s)://server/…` (`Bloky::URL`, `jeUrl`; `javascript:`, `data:`, `//server` nie),
  `Vykreslenie::rel` celú adresu nemení, `Bloky::limity($kontext)` (katalóg: položka a popis značky 600, sortiment 2000),
  `bloky_html(…, $spoj)` a značky blokov `<!--b:id-->`, `<!--v:id-->` len s `Vykreslenie::$znackyBlokov` (predvolene
  vypnuté; `Kontrola::vystup` aj `overStranku` ich na webe odmietnu, Python ich nevyrába). To isté v `nastroje/vykreslenie.py`
  a `data_sprava.py`. Odkaz na dokument mimo webu sa v správe otvára celou adresou a príprava ho neráta medzi chýbajúce
  súbory.
- **`data/katalog.json`** (zatiaľ `{}`): v `Nastavenie::DATA` a `PRAZDNE`, `Zmena::MENA`, zálohe pre programátora,
  `data_sprava.SUBORY`, `sprava_import.py` a semene `balik.sh`. Opravný balík ho nenesie; správa ho na hostingu založí prázdny.
- **Nástroje testov** (nejdú do balíka): `sprava/testy/skusobne-vlny.php` (tri skúšobné vlny 5 až 7 pre jednotkové testy,
  `vlny.mjs` a `bezpecnost.sh`; v prevádzke je `Migracia::$testoveVlny` prázdne), `predchodca.sh <commit> <priečinok>`
  (balík staršieho commitu cez `git archive`), `stary.mjs` (prvé nastavenie a úpravy majiteľa staršou správou),
  `e2e.sh START=schema1|oprava3` (nová správa nahratá cez správu opravy 3 presne ako opravný balík), `vlny.mjs` (vlny na
  pomalom serveri, rozpracovaná zmena medzi vlnami, Vrátiť prípravu opravy 4), `ulohy.mjs` a `ulohy-dnes.json` (ťuknutia
  a obrazovky 11 úloh majiteľa; dnešné počty namerané na správe opravy 3: cena v akcii 5 ťuknutí, nová akcia 22, cena
  v novinke 7, nová novinka 36 a 13 obrazoviek, výmena fotky 14, 3 fotky do galérie 19, hodiny a telefón 9, vrátenie 3,
  výmena letáku 11; text v katalógu a nový výrobok sa nedajú), `staticke.py` a `staticke.json` (každý text a obrázok mimo
  oblastí: dnes 1 548 rôznych textov, 26 646 slov a 421 obrázkov; ďalšie etapy zo zoznamu odoberajú) a `es5.cjs` (každý
  skript v `sprava/assets` sa musí dať prečítať ako ECMAScript 5).

**Oprava 4, etapa 1: fotky z vlastného zariadenia všade** (plán `PLAN-4`, časť 4.1; žiadna príprava stránok, verejné
stránky sa bez úpravy majiteľa nemenia, `Migracia::VERZIA` ostáva 4):
- **Účely fotiek** (`Subory::UCELY`): každé miesto na webe má účel so šírkami, výrezmi a najmenšou rozumnou veľkosťou –
  `clanok` 600/1200, `galeria` 480/720 a veľká 1290, `hlavicka` 600/1200/2400 s výrezom pre telefón `tel` 720 × 468,
  `karta` 300/600 (celá fotka tovaru na karte akcie, bez výrezu ako doteraz), `karta-novinka` 320/640 v pomere 4:3,
  `letak` 600/1200 s kartou na výšku A4 z fotky na šírku (ako doteraz), `grafika` 480/720/960, veľká 1920 a malý obrázok
  `mini` 208/312, `ikona` 240/480, `logo` 160/320, `vyrobok` 400/800, `pas` 720/960/1290/1720 a `uvod` 1280/1920 v pomere
  3:2 s výrezom pre telefón na výšku 480/750 a kontrolou jasu pod bielym nadpisom (`Subory::VETA_SVETLA`; prahy doladí
  etapa 5). `Subory::fotkaUcel($súbor, $názov, $účel, $pos)` vráti jeden tvar pre všetky miesta (`zdroj`, `ucel`, `id`,
  `src`, `velka`, `webp`, `avif`, `w`, `h`, `pos`, `popis`, `vyrezy`); fotka menšia, než účel potrebuje, sa prijme
  s upozornením (`varovanie`), nikdy sa nezväčšuje. Výrezy sa robia okolo najdôležitejšieho miesta fotky (`pos`
  „50% 40%“, `Subory::vyrez`, pri kraji ostane výrez celý vnútri fotky). `variantZoSuboru()` vyrobí sadu alebo len nové
  výrezy zo súboru, ktorý už na webe je. Tvrdé limity (200 × 200 bodov, 15 MB, 12 000 bodov na stranu, 40 MP, pamäť)
  a spracovanie (GD, otočenie podľa EXIF aj bez rozšírenia `exif`, biela pod priehľadnosťou, WebP q80, AVIF q55,
  `img/s/RRRR/MM/…`, `subory.json`) sú rovnaké ako doteraz. Do údajov idú tvary, aké tam boli (`naGaleriu`, `naLetak`,
  `naKartu`, `Bloky::fotkaBloku`), takže šablóny ani Python sa nemenili.
- **Nahrávky so značkou** (`Nahravky.php`, `sprava-data/nahravky.json`, najviac 300 záznamov): `sprava.js` každú vybranú
  fotku zmenší v prehliadači (najviac 2400 px, JPEG – zmizne EXIF aj GPS, HEIC sa zmení na JPEG, kde ju prehliadač vie
  otvoriť) a nahrá ju zvlášť (`POST index.php?s=fotka-nahrat`, úkon `fotka-nahrat`, odpoveď JSON `{ok, t, nahlad, w, h,
  kB, varovanie}` alebo `{ok: false, veta}`, 403 bez prihlásenia alebo kontrolného poľa). Formulár potom posiela len
  značku (`pole_t`, `pole_t[]`, `pole_t[kľúč]`), nikdy cestu. Značka platí pre ten istý účet a to isté prihlásenie, pre
  miesto a pole, na ktoré bola fotka vybraná, 24 hodín a raz: použitou sa stane až po uložení do rozpracovanej zmeny
  (`Zmena::ulozKoncept` → `Nahravky::potvrd`). Keď sa formulár neuloží (chyba v texte, zmena z iného zariadenia), fotka
  aj PDF ostanú vybrané (`Nahravky::nechaj`, `cakajuce`) – veta „vyberte znova“ zmizla. Staré záznamy upratuje
  `Nahravky::uprac()` pri prihlásení; `Subory::upratNepouzite()` nemaže súbory platných nahrávok a všetky šírky, AVIF
  a výrezy jednej fotky berie spolu (`zakladMena`).
- **Miesta** (`Miesto.php`): fotky a súbory sa adresujú kľúčom zo zoznamu – `galeria:<album>`,
  `novinka:<id|nova>:fotky|pdf`, `blok:<novinka>:<blok|nova>`, `cast:<časť>:<blok|nova>`, `akcia:<id|nova>:letak|karta|pdf`,
  `cennik:pdf|letak` (ďalšie pridajú etapy 2 až 5). Miesto dáva účel, meno pre majiteľa, stránky, na ktorých fotka je,
  a zápis do údajov; úkony `fotky-pridat`, `foto-vymenit`, `foto-popis`, `foto-posun`, `foto-zmazat`, `foto-stred` idú
  cez neho (`obrazovky/fotky.php`). Fotky v častiach stránok nemajú v údajoch id: odvodí sa z cesty (`Miesto::idFotky`).
- **Spoločné časti obrazoviek** (`Ui::fotky`, `Ui::fotka`, `Ui::subory`, `Ui::ulozit`): jediné miesta s poľom na súbor.
  `Ui::fotky` je mriežka náhľadov 104 px s „+ Pridať fotky“ (viac naraz; na počítači aj pretiahnutím myšou alebo
  Ctrl+V), priebeh „2 z 5“, pri fotke, ktorá sa nenahrala, veta a Skúsiť znova. Pripravená fotka má na náhľade × (zrušiť)
  a šípku ↻ (otočiť o štvrť kruhu doprava – leták odfotený naležato; fotka sa otočí v prehliadači a nahrá znova, formulár
  nesie novú značku). Ťuknutie na fotku otvorí **hárok fotky**
  (`?s=foto&m=<miesto>&foto=<id>`, funguje aj bez JS): Vymeniť z telefónu alebo počítača (ostane na svojom mieste a s tým
  istým popisom), Čo je na fotke, Posunúť dopredu a dozadu, Skryť (galéria), Odstrániť, pri fotkách, ktoré web orezáva,
  aj „Čo musí byť na fotke vždy vidieť“ (ťuknutie na fotku alebo dve výberové polia). Popis a miesto sú jeden formulár
  (úkon `foto-popis`; polia miesta k nemu patria atribútom `form`): uloží ich Uložiť miesto (ostane na hárku) aj obe
  tlačidlá dole. Výber hore / v strede / dole, ktorý majiteľ nezmenil, presne označené miesto nemení
  (`foto_stred_z_formulara`), a keď sa na hárku nič nezmenilo, prázdna rozpracovaná zmena nevznikne. `Ui::ulozit` sú dve
  tlačidlá **Pozrieť a zverejniť** a **Uložiť a zmeniť ešte niečo** (pole `po`; `uloz_a_nahlad` pri `po=spat` vráti tam,
  odkiaľ sa úprava otvorila). Nahradili polia na súbor pri letáku, obrázku na karte a PDF akcie, v častiach stránky (Fotky,
  Výrobky, PDF, leták Schiedel – nový obrázok starý nahradí), v galérii, pri fotkách a PDF novinky a pri cenníku
  a letáku PDF.
- **Galéria:** viac fotiek naraz, popis je nepovinný (predvolene „<album> – fotka N“), skutočné odstránenie (fotka zmizne
  z údajov; súbor ostane, kým ho drží záloha v Histórii), výmena na tom istom mieste, výrez dlaždice podľa označeného
  miesta. Album Logo a firemná grafika má účel `grafika` (480/720/960 a veľký obrázok), Letáky a bannery `letak`.
- **Bez JS** (alebo starý prehliadač bez `FormData`): obyčajné pole `multiple` pošle fotky s formulárom; server prijme
  najviac 3 naraz (IIS odmieta požiadavky nad asi 28 MB), štvrtú odmietne vetou a prvé tri ostanú vybrané.
- **Testy:** `jednotky.php` časť „Oprava 4, etapa 1“ (účely a šírky, výrez v štyroch rohoch, upozornenie, EXIF,
  priehľadnosť, HEIC, `variantZoSuboru`, značky: iný účet, iné prihlásenie, vypršaná, použitá, podvrhnutá cesta,
  upratanie s rozpracovanou zmenou a zálohou, tvary v údajoch proti očakávanému HTML, miesta a úkony), `e2e.mjs` časť 8o
  (5 fotiek naraz s jednou HEIC, výmena tretej fotky, odstránenie, výrez uložený tlačidlom uloženia, hárok bez zmeny,
  fotky v novinke, fotka k výrobku aj v novom riadku, pretiahnutie a schránka na počítači, otočenie pripravenej fotky,
  dve zariadenia, to isté bez JS), `bezpecnost.sh` časť 24 (bez prihlásenia a kontrolného poľa, SVG, GIF, HTML
  a PHP premenované na `.jpg`, priveľká fotka, neznáme miesto, cudzie id fotky, hlavičky odpovede JSON) a `ulohy.mjs`
  (3 fotky do galérie 8 ťuknutí, cieľ najviac 10; výmena fotky 9 namiesto 14; nová novinka s 3 fotkami naraz).

**Oprava 4, etapa 2: akcie a novinky – pridať novú a opraviť starú** (plán `PLAN-4`, časť 4.2; žiadna príprava stránok,
verejné stránky sa bez úpravy majiteľa nemenia, `Migracia::VERZIA` ostáva 4):
- **Domov:** riadok „Rýchlo“ s tlačidlami **+ Nová akcia** a **+ Nová novinka**.
- **Nová akcia** je jedna obrazovka s tromi očíslovanými krokmi (1. Názov a text, 2. Leták a fotky, 3. Ceny) a zloženými
  Ďalšími nastaveniami. Pole letáku prijme naraz fotku letáku aj leták v PDF (`data-aj-pdf`: `sprava.js` PDF odovzdá poľu
  na PDF; bez JS sú to dve polia ako doteraz). **Fotky tovaru** (`akcie[].fotky`, tvar fotky časti stránky, najviac
  `Ulohy::FOTIEK` = 12, miesto `akcia:<id|nova>:fotky`) sa vykreslia v `akcia-telo` pod letákom šablónou `blok-fotky`;
  akcia bez kľúča `fotky` má stránku bajt po bajte ako doteraz. „Prvú novú fotku dať aj na malú kartu akcie“ je pri
  novej akcii zaškrtnuté. Tabuľka cien novej akcie má tri prázdne riadky.
- **Obrazovka akcie:** jeden formulár `f-akcia` so zloženými časťami s počtami – **Ceny (N)** sú prvé a otvorené (zmena
  ceny je najčastejšia úprava: 5 ťuknutí, tretí riadok ceny je vidieť bez posunu), Názov, text a nálepka, Leták a PDF,
  Fotky tovaru a malá karta, Ďalšie nastavenia. Časť sa otvorí aj adresou (`otvor=ceny|texty|letak|fotky|dalsie`
  a kotva). Pri uloženej tabuľke je prázdny riadok navyše s JS skrytý a ukáže ho „+ Ďalší riadok“. Tlačidlá **Pozrieť
  a zverejniť** a **Uložiť a zmeniť ešte niečo** sú v lište dole mimo formulára (atribút `form`); počas nahrávania
  fotky sú vypnuté aj tie.
- **Akcia s cenami len na letáku** (bez riadkov cien, s letákom alebo PDF – dnes Pezinská tehla, Fakro, Náradie, Porfix
  a Ytong): karta „Ceny tejto akcie sú len na letáku…“ s **Pridať tabuľku cien** (otvorí Ceny s tromi prázdnymi
  riadkami) a **Vymeniť leták**. Žiadne ceny sa nevymýšľajú: tabuľku vyplní majiteľ.
- **Nová novinka v troch krokoch:** 1. názov a popis (`a=novinka-nova` hneď založí položku v rozpracovanej zmene:
  `bloky: []`, `zdroj: 'sprava'`; rovnaký nadpis alebo názov pre Google ako iná stránka odmietne už tu), 2. fotky a PDF
  viac naraz (`a=novinka-krok`, `krok=2` → časti Fotky a PDF), 3. obsah (`krok=3`: cenník priamo na obrazovke, kým
  novinka cenník nemá, zoznam častí s + Cenník, Text, Fotky, Nadpis, Zoznam, PDF, zložené Ďalšie nastavenia). Kroky
  sú len pre novinku, ktorá ešte nie je na webe (`?s=novinka&id=<id>&krok=3`, `spat_novinky`); krok pre novinku na webe,
  krok mimo 2 a 3 a starú verziu formulára server odmietne. Zahodenie zmeny novinku zmaže celú.
- **Obrazovka novinky a časti stránky:** riadky častí s malým náhľadom (fotka, alebo znak druhu) a jednoriadkovým
  súhrnom (`Bloky::suhrn`: „Cenník · 3 ceny · od 2,95 €/ks“), **+ Pridať** hore (a dole pri viac než 5 častiach), text,
  fotky a PDF z konca stránky starších noviniek ako jedna časť „Text, fotky a PDF na konci stránky“ s vlastnou
  obrazovkou (`?s=novinka-koniec`, úkon `novinka-koniec`), dve tlačidlá uloženia v lište dole na obrazovke novinky,
  časti stránky aj konca stránky.
- **Spoločné časti** `Ui::cennik` (riadky Výrobok, Text pod názvom, Cena; + Ďalší riadok, poradie, odstránenie; jediný
  zápis tabuľky cien pre akciu, cenník novinky aj krok 3) a `Ui::text` (tlačidlo **B**: označené slová budú na webe
  tučné; bez JS veta o dvoch hviezdičkách).
- **Veľká fotka hore z telefónu alebo počítača** pri akcii aj novinke (účel `hlavicka`, miesto
  `hlavicka:akcia|novinka:<id|nova>`): `hlavicka` v údajoch je reťazec (pripravená fotka), objekt nahrávky
  (`Subory::naHlavicku`) alebo nič. Na webe `<picture>` so `<source media="(max-width:480px)">` pre výrez `tel`
  a `srcset` 600/1200/2400 (šablóna `hlavicka-foto.html`); hárok fotky dá vybrať, čo musí byť vždy vidieť, a výrez
  vyrobí znova. `build.py` zapisuje `konstanty.json hlavicky[<meno>].foto` ako štruktúru vedľa `html`; vykreslenie
  v PHP aj v Pythone prepočíta cesty pripravených fotiek pre každú hĺbku stránky a pripravené fotky ostali bajt po bajte.
- **Malá karta novinky s vlastnou fotkou** (účel `karta-novinka`, výrez 4 : 3, `srcset` 320/640, miesto
  `karta:novinka:<id>`, `novinky[].karta = {druh: 'foto', src, w, h, sirky, vlastna: true}`).
- **Žiadny mŕtvy odkaz „na webe“:** akcia a novinka, ktorá je len v rozpracovanej zmene, má namiesto odkazu vetu „ešte
  nie je na webe“ (obrazovka, zoznamy, hárok fotky).
- **Čo sa zmení** (`Rozdiel.php`): nová akcia a novinka vymenujú, čo v nich je („3 ceny, 3 fotky, leták, 1 PDF“), vety
  pre fotky tovaru, veľkú fotku hore (nová, iná, iný výrez, bez fotky) a vlastnú fotku karty.
- **Testy:** `jednotky.php` časť „Oprava 4, etapa 2“ (spoločné časti, veľká fotka hore – pripravené bajt po bajte,
  nahratá so `srcset` a výrezom pre telefón –, fotky tovaru, kroky novinky: založenie, zlé vstupy, preskočenie kroku,
  zmena z iného zariadenia, zahodenie nič nenechá, zverejnenie a Vrátiť), `zhoda.php` a `sprava_zhoda.py` (nahratá
  veľká fotka hore, 1 a 3 fotky tovaru, karta novinky), `e2e.mjs` časti 8a a 8p (nová novinka v troch krokoch, nová
  akcia s letákom, PDF, 3 fotkami tovaru a 3 cenami, veľká fotka hore z telefónu aj s výrezom, akcia s cenami len na
  letáku → Pridať tabuľku cien, poradie PDF, vlastná fotka karty novinky; so `START=oprava3` novinka, ktorú majiteľ pridal správou
  opravy 3), `bezpecnost.sh` časť 25 (nové úkony bez prihlásenia a kontrolného poľa, podvrhnuté id a krok, značky
  v názve a cenníku, značka fotky z inej akcie, podvrhnuté polia fotky) a `ulohy.mjs` s limitmi etapy (`LIMITY`: cena
  v akcii 5 ťuknutí bez posunu, nová akcia najviac 20, nová novinka najviac 26 ťuknutí a 6 obrazoviek, výmena letáku
  najviac 11).
- **Poradie letákov PDF akcie:** pri akcii s viac PDF sú pri každom šípky ↑ ↓ (s JS; pole `pdf_poradie[]` nesie poradie
  riadkov, `Ulohy::akcia` podľa neho PDF zoradí, neznáme čísla preskočí); zoznam zmien povie „iné poradie letákov PDF“
  a text odkazu porovnáva s tým istým PDF. PDF v časti stránky novinky sa posúvali už predtým.
- **Nespravené z plánu etapy:** trvalé zmazanie akcie alebo novinky [N]. Vety „nový blok…“ v zozname zmien a zvyšné
  tlačidlá „Pozrieť náhľad“ prepísala etapa 7a.

**Oprava 4, etapa 7a: nový rámec správy** (plán `PLAN-4`, časť 4.7a; žiadna príprava stránok, údaje webu sa nemenia,
`Migracia::VERZIA` ostáva 4). Postup zmeny ostal: upraviť → Pozrieť a zverejniť → Zverejniť na webe → Vrátiť.
- **Navigácia** (`Ui::stranka(…, $druh)`: `hub` hlavná obrazovka alebo zoznam, `uprava` formulár s lištou tlačidiel
  dole, `nahlad`; bez `$druh` rozhodne lišta `.dole` v obsahu): na telefóne lišta **Domov | Zmeny | Viac** dole len na
  hlavných obrazovkách (v úprave a v náhľade nie je), na počítači od 1000 px panel vľavo na každej obrazovke. Hľadať
  a Stránky sa do lišty pridajú samy, keď budú existovať `obrazovka_najst` a `obrazovka_stranky` (etapy 6 a 7b).
  Odhlásiť je vo Viac. Lišta „Čakajú zmeny (N) – Pozrieť a zverejniť“ (N = riadky „Čo sa zmení“, `Ui::pocetZmien`,
  v relácii pre ten istý stav údajov) nahradila `Ui::stav` a pri Zmenách je odznak s počtom; `body` nesie
  `data-caka="N"`.
- **Domov** (`obrazovky/navigacia.php`, zmestí sa na jednu obrazovku telefónu): „Dobrý deň, <meno účtu>.“, **Rýchlo**
  2 × 3 (Zmeniť cenu → Akcie, Pridať fotky, Nová akcia, Nová novinka, Hodiny a sviatky, Telefón a adresa), **Upraviť
  stránku webu** (Úvod → Texty stránok, Akcie (N), Novinky (N), Katalóg (43) → vety pod nadpisom, Ďalšie stránky),
  **Naposledy zmenené** (tri posledné zverejnenia s Vrátiť; vrátenie má Znova zverejniť), upozornenia ako jedna karta
  hore a dole „Verzia správy: <commit>, aktualizovaná <deň>“ (z `jadro/kod.json` balíka).
- **Ďalšie stránky** (`?s=dalsie`): Služby, O nás, Doprava, Doprava pri akciách, Časté otázky, Galéria, Cenník akcií
  a letáky, Zľavy, Letáky a bannery, časti stránok (staršie letáky, reklama, leták Schiedel), Kontakt, hodiny. Stará
  adresa `?s=casti` sem presmeruje.
- **Zmeny** (`?s=zmeny`; `?s=historia` presmeruje): čo čaká (riadky pred → po, stránky, ktoré sa zmenia, Pozrieť
  a zverejniť, Zahodiť), **Zverejnené predtým** (jeden riadok, celý zoznam po ťuknutí, Vrátiť alebo Znova zverejniť)
  a zložené **Technické záznamy** (prípravy starých stránok, „Vrátiť prípravu opravy 4“; `&otvor=technicke` ich otvorí).
- **Po zverejnení** má zelená hláška tlačidlo **Vrátiť túto zmenu** (`Zmena::$zverejnene`, `Ui::presmeruj(…, ['vratit'
  => id])`). **Náhľad** má Domov hore, novú akciu jedným riadkom („3 ceny, 3 fotky, leták, 1 PDF, na úvode: nie“)
  a obrázky s údajom v obrázku, ktoré zmena skryje, ako rad malých obrázkov (`Rozdiel::obrazky`): obrázok z albumu
  Galérie s **Nahradiť teraz** (hárok fotky), ostatné „vymení programátor“; dlhá veta je pod Podrobnosti.
- **Viac** (`?s=viac`): Nastavenia (aj **E-mail programátora**: `sprava-data/volby.json`, `Nastavenie::volba`, prázdny
  predvolene; bez adresy sa tlačidlo „Poslať programátorovi“ neukáže a správa sama nikdy nič neposiela), Ako stránky
  ukáže Google, Pomoc (prepísaná pre nový Domov), Čo je nové v správe, Skontrolovať server, Záloha pre programátora,
  Otvoriť web, Odhlásiť.
- **Pridať fotky** (`?s=fotky-pridat`): Kam? (albumy Galérie, akcie, novinky; zoznam rastie s ďalšími miestami
  v `Miesto`) → `&m=<miesto>` výber fotiek aj viac naraz → dve tlačidlá; „Uložiť a zmeniť ešte niečo“ vráti na Kam?.
- **Čo je nové v správe** (`?s=co-je-nove`): po aktualizácii raz na účet – na Domove alebo hneď po obrazovke
  Pripravujem (`Videl`, `sprava-data/videl.json`); účet založený prvým nastavením v tejto správe ju nevidí. Vymenúva
  len to, čo verzia naozaj vie (Hľadať a Stránky pribudnú so svojimi obrazovkami); neskôr je vo Viac.
- **Odkiaľ sa úprava otvorila** (`Ui::ODKIAL`, kód `z=d|s|a|n|v|f|z` v odkaze, vo formulári pole `_od`): ‹ Späť aj
  „Uložiť a zmeniť ešte niečo“ vedú tam; cieľ je vždy z tohto zoznamu, nikdy z adresy ani formulára. Bez kódu vedie
  „Uložiť a zmeniť ešte niečo“ z hodín, Kontaktu, textov a katalógu na Domov, z cenníka a dopravy na Ďalšie stránky,
  z otázky na Časté otázky. `Zmena::navrat` (Späť k úprave) pozná nové obrazovky a kód `z`.
- **Dve tlačidlá na každej úprave** (`Ui::ulozit`): hodiny aj oznam, Kontakt, texty, doprava, katalóg, Google,
  cenník, zľavy, leták, otázka. **Slová** podľa tabuľky plánu: časť stránky (nie blok), Odstrániť túto časť, Malá karta
  v zozname, Vlastný text nálepky, Ako stránku ukáže Google, Zmeny (nie História), Pozrieť stránku ↗, Pozrieť
  a zverejniť, Späť k úprave, zmeny, ktoré čakajú (nie rozpracovaná zmena), Galéria, Katalóg – veta pod nadpisom,
  Zoznam v bodoch, tučné písmo tlačidlom B; tabuľka v časti stránky je skutočná mriežka (stĺpce ako na webe, zlúčená
  bunka cez viac stĺpcov, na telefóne sa posúva len rámček tabuľky).
- **Testy:** `jednotky.php` časť „Nový rámec správy“ (Čo je nové raz na účet, e-mail programátora, kódy odkiaľ,
  `Zmena::navrat`, obrázky v náhľade, počet zmien, R12, dve tlačidlá a zakázané slová U2 v textoch obrazoviek),
  `e2e.mjs` časť 8q (Domov na jednu obrazovku, hodiny a telefón jedným zverejnením cez lištu Čakajú zmeny, Zmeny,
  Vrátiť túto zmenu, Naposledy zmenené, Viac a e-mail programátora, Pridať fotky, bez JS) a na každej obrazovke lišta
  dole len na hlavných obrazovkách, panel vľavo na počítači a zakázané slová; `e2e.sh` predvolene aj 1366 × 768;
  `bezpecnost.sh` časť 26 (nové obrazovky bez prihlásenia, e-mail programátora bez tokenu a so zlými hodnotami,
  podvrhnutý kód odkiaľ v adrese aj vo formulári, cudzie miesto v Pridať fotky); `ulohy.mjs` ide cez nový Domov
  a stráži aj úlohu 8 (najviac 8 ťuknutí a 6 obrazoviek) a 9 (vrátenie z Domova najviac 2 ťuknutiami).
- **Nespravené z plánu etapy:** [S] prepínač Telefón / Počítač (iframe 390 px) patrí k Upraviť stránku (7b);
  [N] tri stĺpce na počítači a výsuvné úpravy. Technické dôvody nepripravených stránok v kontrole servera (pre
  programátora) ostali so slovom „oblasť“. Snímky návodu `snimky.cjs` prejdú na nové obrazovky v etape 8.

**Oprava 4, revízia A** (nezávislá kontrola etáp 0, 1, 2 a 7a na živých kópiách: web a správa 7c2e3cd6 s CRLF
a úpravami majiteľa, potom `richtarik-sprava-oprava-2.zip` alebo `-3.zip` z `na-stiahnutie`, potom oprava 4 cez ne):
- **Osamelý CR na konci oblasti ostáva aj v zmenenej oblasti** (`Vykreslenie::prepis`, `vykreslenie.prepis`). Správa
  7c2e3cd6 na webe s CRLF nechala pred koncom každej oblasti, ktorú prepísala, samotný znak CR (na kópii po jej troch
  úpravách 150 takých miest na 72 stránkach; na webe ho nevidno). Nová správa ho pri zmene oblasti zahodila, takže zmena
  a jej Vrátiť nedali stránku do bajtu ako predtým a prípravu pred nimi (vlnu 4, neskôr vlny 5 až 7) už nešlo vrátiť –
  návrat podľa plánu (najprv vrátiť zmeny majiteľa, potom prípravu) by sa na živom webe zastavil. Testy: `jednotky.php`
  („zmenená oblasť si osamelý CR na konci nechá“), `sprava_zhoda.py` (rovnako v Pythone).
- **Čo je nové** po prvom prihlásení zo staršej správy: keď je nad ňou oznam prípravy (napríklad staršie letáky na
  Akciovom letáku), úvod je „V správe pribudlo:“ namiesto vety „Na webe sa tým nič nezmenilo“, ktorá by mu odporovala
  (`co_je_nove_uvod`, test v `jednotky.php`). Pridať fotky: zložené zoznamy sa volajú „Akcie (N)“ a „Novinky (N)“.

**Oprava 4, etapa 3: vrch stránok, albumy, obrázky s údajom, služby na úvode, fotky na stránkach** (plán `PLAN-4`,
časť 4.3; vlna prípravy 5, `Migracia::VERZIA` = 5; verejné stránky sa prípravou nemenia, mimo značiek bajt po bajte):
- **Vlna 5** (`Migracia::VLNY[5]`, jeden záznam v Zmenách, dá sa vrátiť ako celok, reťazové vrátenie a doplnenie
  starších záloh ako pri vlne 4):
  - `KrokHlavaStranky` – oblasť `hlava-stranky` okolo celého `section.page-head` na 10 hlavných stránkach (Služby,
    Doprava, Časté otázky, O nás, Kontakt, Leták, Galéria, Akcie, Novinky, Katalóg); prevezme staršie oblasti vety pod
    nadpisom (`Migracia::NAHRADENE`: sluzby-lede, zlava-lede, novinky-lede, letak-lede, kat-lede – prevziať sa smie len
    oblasť, ktorá je presne ako vykreslenie z údajov). Údaje `texty.stranky[stránka].hlava = {nad, h1, lede, foto}`
    (vnorené vedľa textov pre Google; `lede: 'auto'` = veta sa skladá ako doteraz, `foto`: pripravená fotka, nahratá
    alebo `null`). Kontakt, Akcie a Leták majú v `texty.stranky` len `hlava` (titulok majú konštantný).
  - `KrokGaleriaAlbumy` – oblasť `galeria-albumy` s piatimi starými albumami výstav (59 fotiek, `zdroj: 'stary-web'`,
    staré značky `--r/--rt` zachované), mená albumov `Kontrola::slug` (zrážka s iným albumom dostane `-2`),
    `galeria.dalsie_albumy = true`.
  - `KrokGrafikaPolozky` – len údaje: album `na-webe` „Obrázky na stránkach“ (`verejny: false`) so Zavolajte nám,
    Napíšte nám a hodinami (`zdroj: 'web'`, `plati_pri`).
  - `KrokUvodSluzby` (`uvod-sluzby`, `texty.uvod_sluzby` – úvod je bez typografie, text ide na web len escapovaný),
    `KrokSluzbyDoprava` (`sluzby-doprava`, `texty.sluzby_doprava`), `KrokFotkyStranok` (`kontakt-dvor`, `onas-foto`,
    `onas-tabula`, `doprava-foto`; `texty.foto_stranok[miesto]` s atribútmi dnešného obrázka, šablóna `foto-miesto`).
  - Krok staršej vlny sa na stránke, ktorej jeho oblasť prevzala novšia oblasť, už nespúšťa (`Migracia::beh`,
    `nastroje/migracia_repo.php`).
- **Grafiky čítajú položku albumu:** `pata-grafika` (vizitka), `kontakt-tabula` (tabula-vysoka), `uvod-karta`,
  `uvod-karta-mini` a `sluzby-zlavy` (karta, malá s výrezom `mini`), `kontakt-karty` a `sluzby-kontakt` (zavolajte,
  napiste), `hodiny-kontakt` (hodiny). Pôvodná položka = dnešné bajty a podmienka údajov; po Vymeniť v Galérii nahratý
  obrázok (`Vykreslenie::grafika_html`, šablóna `obrazok`), podmienka `plati_pri` zaniká. Album na-webe sa dá len
  vymeniť (nie pridať, odstrániť ani skryť).
- **Obrazovky** (`sprava/obrazovky/stranky.php`, údaje `jadro/ObsahStranok.php`): **Vrch stránok** (`?s=hlava`, `&p=<kód>`:
  malý nápis, nadpis 2 až 7 slov a najviac 45 znakov, iný ako na ostatných stránkach, veta – pri skladanej „Ako doteraz“,
  veľká fotka z telefónu, z pripravených alebo bez), **Fotky na stránkach** (`?s=fotky-stranok`: 4 fotky a obrázok
  Vlastnej dopravy, popis z pôvodnej fotky), **Galéria** so zoznamom albumov (poradie ↑↓, + Nový album) a obrazovka
  **albumu** (`?s=album&id=`: názov, fotky, odstrániť so zaškrtnutím). **Texty stránok**: karty služieb na úvode
  (aj „Na úvode rovnako ako na stránke Služby“) a Vlastná doprava. Miesta fotiek `hlava:<kód>` a `foto:<miesto>`
  (hárok fotky: vymeniť, popis). Ďalšie stránky, Pridať fotky a Čo je nové ich spomenú.
- **Náhľad** (`Rozdiel`): vrch stránky, albumy podľa mena (nový, premenovaný, odstránený, poradie), služby na úvode,
  Vlastná doprava, fotky na stránkach; texty pre Google porovnáva len titulok, popis a príponu. `Obsah::google` nechá
  vrch stránky v zázname, `Obsah::texty` nechá fotku služby (`texty.sluzby[i][2]`).
- **Testy:** `jednotky.php` – časť „Oprava 4, základy“ beží so skutočnou vlnou 5 a skúšobnými vlnami 6 a 7
  (`skusobne-vlny.php`: menu na úvode, päta Galérie; `Migracia::$poVlnu = 4` je správa opravy 3), nová časť „Oprava 4,
  etapa 3“ (vlna 5, S-albumy, Google pri Kontakte, vrch stránky s pravidlami a fotkou z telefónu, albumy, vizitka na 77
  stránkach a Vrátiť do bajtu, Zavolajte nám, 5 fotiek na stránkach, karty na úvode, telefón po všetkom);
  `sprava_zhoda.py` – vrch stránky v hĺbke 0 až 2 s každou vetou a fotkou, 0/1/5/6 albumov, grafiky a fotky nahraté
  v správe (aj skryté); `e2e.mjs` 8r; `vlny.mjs` (vlna 5 skutočná); `bezpecnost.sh` bod 27; `staticke.json` bez
  častí, ktoré vlna 5 sprístupnila (113 položiek).
- **Nie je hotové (do ďalšej etapy alebo na rozhodnutie):** fotka pri každej službe (`texty.sluzby[i][2]` sa ukladá
  a nestratí, ale obrazovka ani vykreslenie ju zatiaľ nepoužívajú), upozornenie na staré tvary adresy po zmene ulice,
  prehľad „Fotky na webe“ a spoločné fotky „zmeniť aj tam“ (plán ich má ako S a N).

**Oprava 4, etapa 4a: katalóg I – celý katalóg z údajov a jeho úpravy v správe** (plán `PLAN-4`, časť 4.4; vlna
prípravy 6, `Migracia::VERZIA` = 6; verejné stránky sa prípravou nemenia, mimo značiek bajt po bajte):
- **Údaje** `data/katalog.json`: `{verzia, pata, cta_veta, uvod: {sortiment, znacky_pas: [{z, nazov, logo}]}, stranky:
  [{id kNN, cesta, rodic, menu, viditelna, verzia, nadpis, lede, foto, karta?, predmet?, dlazdica?, spoj, bloky}]}`.
  Poradie v poli je poradie medzi súrodencami, `bloky` má len pripravená stránka, najviac 3 úrovne. Nové druhy blokov
  `znacky` (karty značiek, id `z` + 6 znakov), `loga` a výrobok `dlazdica`; výrobky v katalógu majú id `v` + 6 znakov.
  Texty sú hotové (typografia pri uložení), vykreslenie ich len escapuje. Kontrola tvaru: `data_sprava.over_katalog`
  (strom, rodič, hĺbka, cykly, cesty, adresy webov výrobcov, bloky s dĺžkami katalógu).
- **Vlna 6** (`Migracia::VLNY[6]`, jeden záznam v Zmenách, vrátenie a doplnenie starších záloh ako pri vlne 5):
  `KrokKatalog` (43 stránok: strom hlasovaním zo všetkých bočných zoznamov a omrviniek, obsah `Bloky::rozoberKatalog`,
  oblasti `ld-omrvinky`, `hlava-stranky`, `kat-bocny`, `kat-obsah`, `kat-podstranky`, `novinky-kat`, `kat-cta`,
  na prehľade `kat-dlazdice` a `kat-sortiment`; prevezme `kat-lede` a `kat-obr-571` – leták Schiedel je potom v obsahu
  stránky a Ďalšie stránky ho už neukazujú), `KrokKatalogDlazdice` (úvod), `KrokUvodZnacky` (pás 27 lôg na úvode, aj
  kópia pre plynulý pohyb), `KrokPataKatalog` (stĺpec Katalóg v päte 77 stránok, 404 s adresami od koreňa). Stránka,
  ktorá sa líši od rozboru (ručne upravená, neznámy blok, iné oddeľovače, iný bočný zoznam), ostane celá bez zmeny a je
  v kontrole servera s dôvodom. Skúšobné vlny testov sa posunuli na čísla 7 a 8.
- **Jeden zdroj pravdy:** `build.py` vykresľuje katalóg len z `data/katalog.json` (`stara_cesta_katalogu` zastaví build,
  keby stránky katalógu kŕmil `zdroj/pages.json`, `popisy.py` alebo `KATEGORIE`); repozitár bol pripravený nástrojom
  `nastroje/migracia_repo.php`. Kostry akcie a novinky majú stĺpec Katalóg v päte vyplnený (`KOSTRA_S_OBSAHOM`), aby nová
  akcia alebo novinka mala správnu pätu aj pred vlnou 6. `sprava_import.py` pri exporte bez katalógu (web pred vlnou 6)
  nechá katalóg z repozitára.
- **Obrazovky** (`sprava/obrazovky/katalog.php`, údaje `jadro/Katalog.php`): **Katalóg** (`?s=katalog`: strom stránok
  s počtom výrobkov a značiek, Pás značiek na úvode, Veta pod výrobkami, text pod dlaždicami a päta; pred vlnou 6 tá istá
  adresa a `?s=katalog-vety` vedú na staršie Vety v katalógu), **stránka katalógu** (`?s=kat&id=`: zložený vrch stránky –
  názov v menu, nadpis, veta, veľká fotka, text na karte, text a značky na dlaždici; časti s náhľadom, ↑ ↓ a Pridať:
  Výrobky, Cenník, Text, Fotky, Nadpis, Zoznam, PDF, Značky), **časť** (`?s=blok&kat=&b=`: Výrobky a Značky po jednom
  riadku na výrobok alebo kartu, ostatné ako pri novinke), **výrobok** (`?s=kat-vyrobok&id=&b=&v=`: názov, fotky – nové aj
  viac naraz, účel `vyrobok` –, text s tučným písmom, body, parametre, PDF, pri novom „Ako sa ukáže“, Odstrániť),
  **karta značky** (`?s=kat-znacka&id=&b=&zn=`: názov, krátky popis, čo predávame, fotka a logo z telefónu (účel `logo`)
  alebo odstrániť, stránka značky zo stromu, web výrobcu `https://`), **pás značiek** (`?s=kat-pas`: ↑ ↓, Odstrániť,
  pridať z kariet značiek alebo nové logo) a **texty katalógu** (`?s=kat-texty`). Miesta fotiek `kat:<stránka>:hlava`,
  `kat:<stránka>:<blok>[:<výrobok>|<značka>-foto|-logo]` a `znacky:pas`; Pridať fotky má Katalóg (fotky výrobkov).
  Výber stránok katalógu pri akcii a novinke je v každej hĺbke stromu (`Katalog::moznosti`); názvy stránok, index hľadania
  a kontrola servera berú názvy zo stromu. Náhľad (`Rozdiel::katalogVety`): názov v menu (na všetkých stránkach), vrch
  stránky, nový, zmenený a odstránený výrobok alebo karta značky, časti a ich poradie, pás značiek, texty.
- **Zapísané stránky:** bez zmeny nič, nový výrobok alebo karta značky 1 stránka, zmena pásu len úvod, veta pod
  výrobkami 42 stránok, premenovanie kategórie všetky stránky s pätou (77 v balíku). Na kópii s CRLF: vlny 4 až 6 pri
  prvom prihlásení 1,0 s, zverejnenie 77 stránok 0,4 s a 17,5 MB.
- **Testy:** `jednotky.php` časť „Oprava 4, etapa 4a“ (vlna 6 43/43, druhý beh nič, výrobok Spracovanie, nový výrobok
  s 2 fotkami a PDF, karta značky a nová karta s logom, zlé adresy a podvrhnuté id, pás značiek, veta pod výrobkami,
  premenovaná kategória a jej vrátenie do bajtu, telefón po vlne 6) a upravené časti základov (vlna 6 v reťazovom
  vrátení, S-medzi, S3-f, stará záloha a rozpracovaná zmena so zachovaným katalógom); `sprava_zhoda.py` – varianty
  katalógu (hviezdička, PDF u výrobcu, každý tvar karty značky aj nahratá fotka a logo, dlaždica s písmenom, skrytá
  stránka, premenovaná kategória, päta 404, pás s nahratým logom); `katalog.mjs` v `e2e.sh` (`KATALOG=0` vynechá: fotka
  k výrobku Spracovanie najviac 9 ťuknutiami, nový výrobok s 2 fotkami a PDF, cenník, karta značky, logo v páse, veta
  pod výrobkami; každá obrazovka bez vodorovného posúvania a s menej ako 300 poľami vo formulári); `ulohy.mjs` úlohy 5
  (text výrobku, cieľ 9 ťuknutí) a 11 (nový výrobok s 2 fotkami, cieľ 14); `bezpecnost.sh` bod 28; `staticke.json`
  bez celého katalógu (117 textov a 9 obrázkov mimo oblastí).
- **Nie je hotové v etape 4a (hotové v etape 4b nižšie, okrem výmeny ilustrácie):** nová stránka katalógu a kostra `kostry/katalog.html`, skrytie, zobrazenie, poradie
  a odstránenie stránok, upozornenie na „15 kategórií“ a „40+ značiek“ na úvode; výmena ilustrácie dlaždice a výzvy za
  fotku (plán S).

**Oprava 4, etapa 4b: katalóg II – nové stránky, skryť a zobraziť, poradie, odstrániť** (plán `PLAN-4`, časť 4.4; bez
novej vlny, `Migracia::VERZIA` ostáva 6; adresa stránky sa nikdy nemení a presúvať stránky sa nedá):
- **Kostra** `sprava/kostry/katalog.html` (vyrába `build.py` v `zapis_kostry`): stránka katalógu s prázdnymi oblasťami,
  adresou `@@ADRESA@@` a predponou ciest `@@PRE@@` (`../` podľa hĺbky). Build skončí chybou, keď sa niektorá zo 42 stránok
  na kostru nedá zredukovať. `Zmena::kostra` ju vráti s dosadenou predponou, `Zmena::subory` berie po vlne 6 stránky
  katalógu zo stromu (odstránená stránka sa už nevykresľuje, nepripravená len keď na webe je), sitemap a index hľadania
  majú stránky katalógu zo stromu bez skrytých (to isté ako `verejne_stranky` v `build.py`). `Kontrola::vystup` čaká pri
  novej stránke katalógu oblasti kostry. `build.py` berie titulok novej stránky z `texty.stranky` (nadpis býva dlhší).
- **Nová stránka** (`Katalog::novaStranka`, obrazovka `?s=kat-nova`, sprievodca v 3 krokoch: kam patrí → názov v menu,
  nadpis 2 až 7 slov a najviac 45 znakov, veta, text na karte alebo na dlaždici, veľká fotka hore (miesto `kat:nova:hlava`)
  → obsah na obrazovke stránky s „Pozrieť a zverejniť“). Rodič je kategória alebo stránka v 2. úrovni (najviac 3 úrovne),
  nie skrytá. Adresa `katalog/<priečinok rodiča>/<slug z názvu>.html` je jedinečná medzi stránkami aj súbormi na webe
  (`index` je vyhradený, `-2`, `-3`…), id `k` + číslo. Texty pre Google (`texty.stranky`) sa zložia z nadpisu (alebo názvu
  v menu, keď je nadpis dlhší ako 31 znakov) a vety (`Seo::popis`). Nová kategória bez vlastnej ilustrácie má na dlaždici
  postavičku Poradenstvo (len šírky 200 a 400). Nová stránka značky zapíše 9 stránok (nová, kategória s kartami, súrodenci
  a stránky pod nimi s bočným menu) a sitemap s indexom hľadania.
- **Skryť a zobraziť** (`Katalog::viditelnost`): skrytá stránka (aj celý jej podstrom) ostane na svojej adrese s `noindex`
  a vetou `Vykreslenie::KAT_SKRYTA` („Tento tovar už nemáme v ponuke. Zavolajte nám, poradíme náhradu.“; vlastnú vetu
  vezme z `texty.vety.kat_skryta`, keď ju etapa 5 pridá) namiesto vety pod nadpisom; z menu, kariet, dlaždíc, päty,
  odkazov akcií a dopravy pri akciách, sitemap aj hľadania zmizne (PHP aj Python). Výber stránok pri akcii, novinke
  a karte značky ju ukazuje so značkou „(skrytá)“, aby sa uložením odkaz nestratil. Skrytie stránky značky zapíše 5 stránok.
  Podstránku pod skrytou stránkou zobraziť nejde (veta povie, ktorú zobraziť).
- **Poradie súrodencov** (↑ ↓ v strome, `Katalog::posunStranku`): vymenia sa miesta dvoch súrodencov v poli stránok;
  poradie kategórií zmení všetky stránky s pätou (77 v balíku), poradie značiek kategóriu a jej stránky.
- **Odstrániť (plán S)** (`Katalog::zmazStranku`): na webe len skrytú stránku bez podstránok, na ktorú nevedie karta akcie;
  novú stránku, ktorá ešte nie je na webe, hneď. Odkazy v údajoch sa vyčistia (výber pri akciách, kategórie noviniek,
  stránka karty značky, odkaz v doprave pri akciách, texty pre Google, staršia veta a časti). Zverejnenie má nový druh
  cieľa `zmazat` v `Zmena::zapisCiele`: súbor sa zálohuje, zmaže (na Windows s opakovaním) a overí, že nie je; denník
  zápisu a vrátenie po zlyhaní ho vrátia zo zálohy. Náhľad nedovolí odstrániť stránku, na ktorú vedie odkaz z inej
  stránky (aj mimo označených miest). Vrátiť stránku vráti zo zálohy do bajtu (`Zmena::zmazanaKopia`).
- **Vrátiť zverejnenie s novou stránkou:** stránka pridaná po zálohe ostane, skrytá (ako akcia a novinka).
- **Náhľad:** vety o novej, skrytej, znova zobrazenej a odstránenej stránke a o poradí; nová a odstránená stránka sú vždy
  v zozname stránok, ostatné stránky katalógu a päty v zloženom zozname „… a ďalších N stránok“; keď pribudne alebo sa
  skryje kategória či stránka značky, upozornenie na „15 kategórií a viac ako 40 značiek“ s odkazmi na vetu a popis pre
  Google stránky Katalóg (vetu na úvode mení programátor do etapy 5).
- **Obrazovky** (`sprava/obrazovky/katalog.php`): strom s „+ Nová stránka“, hľadaním (`?s=katalog&q=`, bez diakritiky),
  ↑ ↓ a značkou „skrytá“; na stránke katalógu časť „Stránka v katalógu“ (+ Nová stránka pod…, Skryť stránku, Zobraziť
  stránku, Odstrániť stránku) a pri novej stránke tretí krok sprievodcu. „Späť k úprave“ z náhľadu vedie na stránku katalógu
  (`Zmena::navrat` pozná obrazovky katalógu).
- **Testy:** `jednotky.php` časť „Oprava 4, etapa 4b“ (42 stránok z kostry = web, kontroly novej stránky a adresy, Bramac
  9 stránok, nová kategória, skryť Calmit 5 stránok a zobraziť do bajtu, skrytý podstrom, poradie kategórií a značiek,
  vrátenie novej stránky, odstránenie s vyčistením odkazov, jeho vrátenie do bajtu, zlyhané odstránenie, ručný odkaz);
  `sprava_zhoda.py` varianty štruktúry (nová kategória, značka v 2. a 3. úrovni, skrytá stránka a podstrom, vlastná veta,
  poradie, doprava so skrytým cieľom); `katalog.mjs` (Bramac s náhľadom 9 stránok a verejnou stránkou bez vodorovného
  posúvania, skryť Calmit, poradie kategórií, hľadanie v strome); `bezpecnost.sh` bod 28b.

**Oprava 4, revízia B** (nezávislá kontrola etáp 3, 4a a 4b na živých kópiách 7c2e3cd6, oprava-2.zip a oprava-3.zip
s CRLF, úpravami majiteľa starou správou a ručne pokazenými stránkami: iframe v obsahu, prázdny riadok medzi časťami,
zmenený bočný zoznam, päta a vrch stránky; BOM, zmiešané konce riadkov a osamelý CR prejdú):
- **Id stránky katalógu sa nikdy nezopakuje** (`Katalog::noveIdStranky` berie najvyššie id aj zo živých údajov a zo
  záloh v Zmenách). Nová stránka po odstránení stránky s najvyšším id dostala jej id a Vrátiť odstránenia ju potom vzalo
  za tú odstránenú („názov v menu Velux → Roto“) a jej súbor z webu zmazalo.
- **Skúsiť znova po oprave stránky katalógu**, ktorá sa pri prvej príprave vlny 6 nepripravila: krok `katalog` doplní
  údaje, ktoré vtedy chýbali a patria iným uzlom stromu (text a nadpis na kartách Podrobnejšie podstránok, opis
  ilustrácie vo výzve Cenová ponuka kategórie). Predtým sa kategória s podstránkami už nepripravila nikdy.
- **Údaje živého webu s nepripravenou stránkou** prejdú do repozitára: `data_sprava.over_katalog` prijme ilustráciu
  dlaždice bez opisu; `sprava_import.py` stránku katalógu bez obsahu odmietne vetou ešte pred zápisom (nič v repozitári
  nezmení) a `build.py` tiež; `sprava_zhoda.py` na údajoch bez celej vlny 5 alebo 6 vynechá svoje varianty s upozornením
  (oblasti na stránkach skontroluje aj tak). Overené spiatočnou cestou údajov z repliky C (export → import → build.py:
  0 rozdielov, zhoda 0).
- **Web výrobcu na karte značky** je obyčajné pole (`inputmode="url"`): prehliadač už neodmietne „www.ytong.sk“ bez
  https:// vlastnou (anglickou) bublinou, správa https:// doplní sama.
- **Text výrobku** má spoločnú časť Text s tlačidlom B (namiesto vety „**slovo**“); prehľad Katalóg sa v správe volá
  Katalóg (nie `katalog/index.html`).
- **Testy:** `jednotky.php` (id odstránenej stránky, Skúsiť znova po oprave troch pokazených stránok katalógu, meno
  stránky Katalóg, „**slovo**“ medzi zakázanými slovami), `sprava_zhoda.py` (kategória bez opisu ilustrácie: údaje
  prijaté, výzva a dlaždice v PHP rovnako), `katalog.mjs` (web výrobcu bez https://).

**Testy správy** (všetky na kópii v `/dev/shm`, nikdy na hostingu ani na repozitári – bez argumentov sa nespustia;
jednotkové aj e2e testy musia prejsť na kópii balíka s koncami riadkov LF aj na kópii prevedenej na CRLF nástrojom
`python3 -I sprava/testy/crlf.py <kópia balíka>`, ktorý urobí to isté čo FTP v textovom režime):
`php sprava/testy/jednotky.php <kópia balíka> <vstupy>` (637 testov; časť „Migrácia na schému 2“ si stav živého webu
pred prípravou vyrobí nástrojom `php sprava/testy/odmigruj.php <kópia>` (`--faza1`: web pripravený staršou správou,
verzia 1) a skúša aj skutočné súbory zo živého webu `sprava/testy/zivy/vyrobky-z-plastu.html` a `zivy/index.html`
s CRLF; časť „Fáza 2“ skúša prípravu zliav a dopravy (aj na webe verzie 1, pokazené stránky, skrytú akciu, vrátenie
a staršiu zálohu, stránku nahratú znova zo staršieho balíka), časté otázky, zľavy, dopravu pri akciách, súlad textov, kartu bez stránky a nové tvary cien;
časť „Fáza 2e až 2g“ skúša založenie `stranky.json`, prípravu verzie 4 (z verzie 3 aj zo schémy 1, index hľadania,
pokazené stránky, stránku nahratú znova, vrátenie, staršiu zálohu), vety v katalógu a pri novinkách, časti stránok,
Kontakt a firma s nahradením adresy všade a vrátením, `Kontakt::pary` a texty pre Google; časť „Úpravy obsahu novinky v blokoch“ skúša zmenu ceny s náhľadom
len stránky novinky, kartu „od …“, riadky, zlé a podsunuté vstupy, súbeh, všetky druhy blokov, kartu, text na úvode, texty
pre Google, starú cenu v textoch, odpovede chatu a počet polí formulára; ďalej vstupy, šablóny, konce riadkov CRLF, kontrola
servera na IIS, nahradenie stránky, ochrana priečinka údajov, fotky, PDF, zámky, zálohy,
prerušený zápis, súbeh, overené vrátenie po zlyhanom zápise (súbor „drží iný proces“ – háčik `Ulozisko::$zamknute`), História
len s dokončenými zmenami, Vrátiť pri rozpracovanej zmene, nahrávky pri Zahodiť, dve zariadenia naraz, pád po zverejnení,
balík so starým kontaktom, kódy, heslá, práva súborov pri PHP pod iným používateľom než FTP, oznamy, novinky, galéria, texty, kontakt, grafiky s údajom v obrázku vrátane 3D vizitky
v päte, ceny a úvod, uloženie akcie bez zmeny cien a nový cenník po ňom, zmena len v údajoch („Platí do“), zoznam zmien,
rovnaký názov novej akcie a novinky, cena s medzerou medzi tisíckami, veľké písmená v texte z údajov, kontrola PDF na
všetkých PDF firmy a na vyrobených prípadoch – náhodné „/JS“ v obrázku, JavaScript v objektovom prúde (aj s pokazeným
koncom stlačených dát), mená cez `#xx`, dodatok s `/OpenAction`, príloha z Distilleru, slovník schovaný v niečom, čo sa
ako prúd len tvári, súbor so státisícmi falošných začiatkov prúdu –, otočenie fotky bez rozšírenia exif, priehľadné
pozadie, veta pre HEIC, požiadavka nad limit servera, záloha TAR bez rozšírenia zip),
`bash sprava/testy/e2e.sh <snímky>` (Playwright 390 × 844 aj 1440 × 900, 658 kontrol na šírku, na kópii v stave
živého webu pred aktualizáciou správy – `odmigruj.php`: oznam o príprave starých noviniek, cena v pôvodnej novinke cez
Ceny na tejto stránke so zmenou ceny, novým a posunutým riadkom, náhľadom a „Nahradiť starú cenu aj tam“, karta
„od …“, cenník v novinke pridanej v správe; fáza 2: časté otázky s tlačidlom „[telefón]“, poradím a novou témou,
zľava 6 % s „Nahradiť staré percento aj tam“, vypnutá veta o zľavách pri Fakro, cena akcie s náhradou v Doprave, ďalšia
tabuľka, text PDF, „Platí do“, nový riadok v Doprave pri akciách, skrytá akcia aj karta bez stránky a nová „Len karta“;
fáza 2e až 2g: veta v katalógu, veta pod Novinkami skladaná z názvov noviniek, letáky zo stránky Akcie vypnuté
na Akciovom letáku, text v Reklame posunutý vyššie, leták Schiedel odstránený, Kontakt a firma s novou adresou
(vizitka a obrázky so starou adresou zmiznú) a jej vrátenie v Histórii, texty pre Google stránky katalógu a dlhý názov;
celý postup majiteľa
vrátane kontroly čerstvo nahratého webu, prvej malej zmeny s jednou stránkou v náhľade, náhľadu Úvodu bez zablokovaného
skriptu, odkazu na web s číslom revízie, novinky, sviatku, fotky v galérii, textu, telefónu, e-mailu a pevnej linky a ich vrátenia, obrázka pridaného do
albumu grafiky a skrytia všetkých letákov, Vrátiť pri rozpracovanej zmene, dvoch zariadení naraz (druhé okno prehliadača), troch stránok
z balíka so starým telefónom nahratých cez zmenený web, oznamu po prerušenom zverejnení a webu, ktorý sa nepodarilo vrátiť
celý, dátumu „Platí do“ uloženého tlačidlom Uložiť zmenu, úpravy textu akcie s cenami z cenníka (nadpis nad cenami
ostáva, veľké písmená ostávajú), ceny s medzerou medzi tisíckami, obrázka na karte v zozname zmien a novej akcie
s rovnakým názvom, nahrávania – priveľké PDF a priveľa súborov naraz sa neodošlú a veta je pri poli, požiadavka nad
limit servera dá vetu o veľkosti, formulár sa neodošle skôr, než je fotka pripravená, priehľadný PNG má biele pozadie,
veta pre fotku HEIC – a zálohy pre programátora, s overením verejných stránok a toho, že obrázky so starými hodinami,
telefónom alebo e-mailom po zmene zmiznú a po vrátení sa vrátia – aj 3D vizitka v päte úvodu, Kontaktu, Dlažieb a 404),
`bash sprava/testy/bezpecnost.sh`, `python3 sprava/testy/vstupy.py <priečinok>`
(testovacie súbory). Od opravy 4 navyše: `START=oprava3 bash sprava/testy/e2e.sh <snímky>` (ten istý scenár na webe so
správou opravy 3 a úpravami majiteľa, cez ktorú sa nahrala nová správa), `e2e.sh` po hlavnom scenári spustí aj
`vlny.mjs` (v tých istých veľkostiach; `VLNY=0` vynechá) a `ulohy.mjs` proti `ulohy-dnes.json` (`ULOHY=0` vynechá) a pred ním
`node --expose-internals sprava/testy/es5.cjs sprava/assets` a `python3 -I sprava/testy/staticke.py . --presne`
(zoznam statických častí musí presne sedieť so stránkami; po etape, ktorá časť sprístupnila, ho prepíše `--zapis`).
Počítač v predajni má starší monitor 4:3: `VELKOSTI="1280 1024" bash sprava/testy/e2e.sh <snímky>` spustí scenár aj vlny
v tejto veľkosti. Lokálny server: `php -S 127.0.0.1:<port> -t <kópia> sprava/testy/router.php` (napodobní zákazy
z `.htaccess`; bez HTTPS funguje len pod `php -S`; premenná `RS_SERVER="Microsoft-IIS/10.0"` napodobní meno servera
IIS). Na skutočnom Apache s obmedzením ako Forpsi správu skúša
`bash nasadenie/test-forpsi.sh` (časť Balík pre Forpsi).

## Nasadenie
Náhľad beží na GitHub Pages v podpriečinku `stavebniny-richtarik/`. Ostrý web je v koreni domény
https://www.stavebninyrichtarik.sk/ (canonical, sitemap a og:image sú nastavené na túto adresu):

1. `venv/bin/python build.py` – vypíše `stránok v sitemap.xml: 76`, `kontrola úvodu: OK`, `kontrola textov: OK`, `kontrola farieb: OK`,
   `kontrola lišty a päty: OK`
   a žiadne `POZOR`; `index.html` bez zmeny.
2. `bash nasadenie/balik.sh . <priečinok balíka>` (bez asistenta) alebo
   `ASISTENT_API=https://www.stavebninyrichtarik.sk/asistent/api.php bash nasadenie/balik.sh . <priečinok>` (s ním, až
   keď je server pripravený, časť Asistent na otázky) – balík bez zdrojov a poznámok (`zdroj/`, `build.py`, `obsah.py`,
   `popisy.py`, `texty.py`, `README.md`, `OBNOVA-*.md`, `img/FOTKY.md`, `nasadenie/`) a bez obrázkov, na ktoré nič
   neodkazuje; skript skontroluje lokálne odkazy a súbory starého videa a vyrobí aj zip. Na hosting sa nahrá
   **obsah** balíka do koreňa domény (FTP/SFTP). PDF v `pdf/` idú celé, lebo na ne vedú presmerovania starých adries.
   So správou: `SPRAVA=1 SPRAVA_REVIZIA=<revízia z data/verzia.json>` (časť Správa webu). `CASTI=40` namiesto jedného
   ZIPu (≈ 150 MB) vyrobí časti `stavebniny-richtarik-web-1.zip` … `-5.zip`, každú do 40 MB a samostatne
   rozbaliteľnú do koreňa webu (na poradí nezáleží); skript ich rozbalí a porovná zoznam a sha256 s `web/` (riadok
   `časti spolu = web/: … zhodné`). Vedľa balíka vždy zapíše `NAVOD-NAHRATIE.txt` (zo `nasadenie/navod-nahratie.txt`:
   čo kam, čo sa nesmie prepísať ani zmazať – `img/s/`, `pdf/s/`, `sprava-data*`, upravený `.htaccess`, žiadna
   synchronizácia v FTP klientovi –, prvé prihlásenie do správy, kontrola po nahratí), `SHA256SUMS.txt` a
   `ku-korenu/.htaccess` a `ku-korenu/web.config`.
3. Na hostingu: `ku-korenu/.htaccess` (Apache) alebo `ku-korenu/web.config` (IIS) z balíka – kópie
   `nasadenie/htaccess.txt` a `web.config.txt` – do koreňa webu: 301 zo starých adries `.aspx` a `files/N.pdf`,
   vlastná 404. Nie sú v ZIPe zámerne (ďalšie nahratie by prepísalo upravený `.htaccess`). Kanonická adresa a HTTPS:
   časť HTTPS a presmerovania nižšie. `web.config` nebol na IIS nikdy spustený a má známe chyby (časť Balík pre
   Forpsi, IIS-01 až IIS-11); balík pre Forpsi ho v koreni nemá. **Pre Forpsi sa tento postup nepoužíva** – platí
   `FORPSI=linux` (časť Balík pre Forpsi), kde je `.htaccess` rovno v balíku.
4. Hlavičky (sú v oboch súboroch): gzip a brotli pre HTML, CSS, JS, JSON a SVG; `Cache-Control: max-age=31536000,
   immutable` pre `img/`, `pdf/`, `subory/` a písma, `max-age=600` pre HTML, `site.css`, `site.js` a `index.json`
   (názvy bez verzie). Fotku pod rovnakým názvom zákazníci po výmene uvidia až po roku – meniť názov.
5. Po nahratí: Google Search Console – odoslať `sitemap.xml`, skontrolovať niekoľko starých adries (301) a jednu
   neexistujúcu (404).

## Koreňový web.config pre živý IIS (3. 12. 2026)
`na-stiahnutie/richtarik/web.config` s návodom `NAVOD-WEBCONFIG.txt` je samostatný súbor do koreňa živého webu (IIS 10
s PHP) vedľa `index.html`; v balíku ani v ZIPe nie je. Nahráva sa až po oprave správy a jej kontrole, len ak v koreni
ešte žiadny `web.config` nie je (návod to kontroluje). Nahrádza pokus `nasadenie/web.config.txt` (ten má `<rewrite>`,
ktorý bez modulu URL Rewrite dá 500.19 pre celý web).
- **Robí:** vlastná stránka `404.html` (`httpErrors errorMode="Custom"`, `responseMode="File"` s cestou relatívnou ku
  koreňu webu, stav ostáva 404); typy `.webmanifest`, `.webp`, `.avif` (pred každým `mimeMap` je `remove`); kéš:
  stránky, JSON, CSS a JS `Cache-Control: no-cache` (prehliadač sa vždy spýta, ETag dá 304; `site.css` a `site.js`
  nemajú `?v=`), `img/`, `pdf/`, `subory/` 30 dní, `img/s/`, `pdf/s/` (mená zo správy sú vždy nové) a písma 365 dní;
  236 starých adries z `nasadenie/presmerovania.tsv` (83 `.aspx`, 153 `files/…`) cez `<location path="…">`
  a `httpRedirect` 301 na cestu od koreňa (`exactDestination="true"`).
- **Nerobí:** žiadne `rewrite`, `handlers`, `modules`, `urlCompression`, `requestFiltering`, `defaultDocument` ani
  nastavenia PHP. Bez voliteľného modulu HTTP Redirection staré adresy len ostanú 404 (sekcia je v schéme IIS vždy).
- **Správa:** `<location path="sprava">` jej vráti predvolené správanie (`errorMode="Detailed"`, ako živý server
  ukazoval chyby; `clientCache NoControl`; bez typu `.webmanifest`). `sprava/web.config`, PHP, POST, nahrávanie
  a limity sa nemenia; sondy kontroly servera (stav ≥ 400 pre `sprava/kostry`, 200 a typ pre `img/s` a `pdf/s`) platia ďalej.
- **Overené bez IIS:** xmllint; každý element a atribút proti `IIS_schema.xml` (IIS 10); použité sekcie majú
  v predvolenom `applicationHost.config` `overrideModeDefault="Allow"` a nepoužíva sa zamknutý atribút (`defaultPath`,
  `allowAbsolutePathsWhenDelegated`, `isDocFooterFileName`); žiadny dvojitý kľúč ani s vnorenými `web.config`; každý
  cieľ presmerovania existuje v kópii živého webu aj v repe; čistý ASCII, CRLF, 53 kB (predvolený limit IIS 250 kB).
  **Na skutočnom IIS neoverené:** či hosting nezamkol sekcie prísnejšie než predvolene, či má HTTP Redirection
  a ako hľadá relatívnu cestu `404.html` pri adrese v podpriečinku (návod to skúša adresou `/katalog/neexistuje`).
- **Vrátenie:** súbor `web.config` v koreni webu zmazať, web je hneď ako predtým (prehliadače si 301 pamätajú, to
  neškodí). Pri chybe 500 alebo nefunkčnej správe hneď po nahratí ho pomocník maže sám podľa návodu.

## HTTPS a presmerovania
- Web počíta s adresou `https://www.stavebninyrichtarik.sk/` (`DOMENA` v `build.py`: canonical, og:url, og:image,
  sitemap, JSON-LD aj ciele presmerovaní). Pôvodný hosting (IIS 10) HTTPS k 19. 11. 2026 nemal; ostať, alebo prejsť
  inam, je otvorená otázka majiteľa. Od 30. 11. 2026 beží nový web na serveri IIS 10 s PHP a správa sa na ňom otvorí
  (bez HTTPS by ukázala len stránku o zabezpečenom pripojení).
- `python3 -I nasadenie/presmerovania.py . nasadenie` vyrobí pravidlá v tomto poradí:
  1. **Kanonická adresa** (schéma a host podľa `DOMENA`): `http://…` a adresy bez `www` jedným 301 na
     `https://www.…`. Pravidlo je **pripravené, ale vypnuté** (v `htaccess.txt` zakomentované, vo `web.config.txt`
     `enabled="false"`), aby web na hostingu bez HTTPS neprestal fungovať. Staré adresy ho obchádzajú.
  2. **Staré adresy** pôvodného webu (`/sk/….aspx`, 83 stránok zo `zdroj/pages.json`) a súbory `files/N.pdf|doc|wmv`
     rovno na absolútny cieľ na kanonickej adrese, takže aj z `http://` alebo bez `www` je to jedno presmerovanie
     (bez reťaze).
  Skript na konci vypíše kontrolu: `v zdroji stránok 83 | chýba 0 | … | neexistujúci cieľ 0 | reťaze 0`. Vyrába aj
  hlavičky cache a hlavičku CORS pre písma (`Access-Control-Allow-Origin: *` pri `.woff2`, do 13. 11. 2026 len ručne
  v súboroch), takže jeho výstup je zhodný so súbormi v `nasadenie/`.
- **Zapnutie, keď HTTPS na hostingu funguje** (certifikát pre `www` aj holú doménu): `python3 -I
  nasadenie/presmerovania.py . nasadenie --kanonicke` (alebo v `.htaccess` odkomentovať tri riadky pod bodom 1, vo
  `web.config` dať `enabled="true"`) a súbor znova nahrať. Overenie: `curl -sI http://stavebninyrichtarik.sk/`
  vráti `301` a `Location: https://www.stavebninyrichtarik.sk/`, `curl -sI http://stavebninyrichtarik.sk/sk/akcie.aspx`
  jedno `301` rovno na `https://www.stavebninyrichtarik.sk/akcie/index.html`. Ak hosting ukončuje HTTPS na proxy
  a Apache vidí stále `%{HTTPS} off` (presmerovanie dookola), v `.htaccess` zmeniť podmienku na
  `RewriteCond %{HTTP:X-Forwarded-Proto} !https`.
- **Na Forpsi (balík `FORPSI=linux`) sa nič z toho ručne nerobí:** http → https zapína prepínač „SSL redirect“ pri
  žiadosti o certifikát a www prepínač „WWW redirect“ v administrácii (F-14, F-15). `htaccess-forpsi.txt` má preto
  ciele starých adries **bez schémy a mena servera** (`RewriteRule ^sk/akcie\.aspx$ /akcie/index.html [R=301,L,NC]`):
  stará adresa funguje aj cez `http://`, kým doména ešte nemá certifikát, a na `https://` ju dostane „SSL redirect“
  (najviac 2 presmerovania). Vypnuté kanonické pravidlo v ňom má tvar zo vzoru Forpsi (`X-Forwarded-Proto` a zároveň
  `HTTPS off`, host zvlášť), takže by sa za proxy netočilo dookola; zapínať ho netreba.
- **Ak hosting HTTPS mať nebude:** v `build.py` zmeniť `DOMENA = 'http://www.stavebninyrichtarik.sk/'`, spustiť
  `venv/bin/python build.py` (podstránky, sitemap, robots.txt) a `python3 -I nasadenie/presmerovania.py . nasadenie`
  (ciele presmerovaní a kanonické pravidlo sa prepnú na http). V ručnom `index.html` nahradiť
  `https://www.stavebninyrichtarik.sk/` za `http://www.stavebninyrichtarik.sk/` (canonical, og:url, og:image, JSON-LD);
  `kontrola_uvodu()` potom musí hlásiť OK. Potom balík (časť Nasadenie, bod 2).

## Balík pre Forpsi
Stav k 19. 11. 2026. **Na skutočnom účte Forpsi sa nič z tohto neskúšalo** – nikto z nás v ňom nebol. Všetko nižšie je
buď z verejnej dokumentácie Forpsi (adresa a citácia), alebo zmerané u nás, alebo označené „neoverené“.

**Východisko.** Dnešný web www.stavebninyrichtarik.sk nebeží na Forpsi (verejné DNS: servery `ns.mrhosting.net`, pošta
`mail.mrhosting.net`; server IIS 10 / ASP.NET bez HTTPS). Čo má majiteľ v účte Forpsi (hosting, doména), nevieme –
návod pre laika preto začína krokom 0. Majiteľ si má obsah meniť sám, takže balík pre Forpsi je **len pre Hosting
Linux a vždy so správou** (Hosting Windows Forpsi nemá PHP, F-01).
Od 30. 11. 2026 je nový web so správou nahratý na serveri Windows IIS 10 s PHP (cez FTP v textovom režime) a správa
tam beží (časť Správa webu, Aktualizácia živého webu); vety o dnešnom serveri v tejto časti sú k 19. 11. 2026.

**Na stiahnutie** (`na-stiahnutie/richtarik/`, stav 1. 12. 2026): časti `richtarik-forpsi-cast-1-z-5.zip` až `-5-z-5.zip`
zostavené znova s novou správou (`FORPSI=linux SPRAVA=1 SPRAVA_REVIZIA=1 CASTI=40 NAVOD_SPRAVA=…`, správa `e70c6d21`
s `kod.json`). Porovnané podľa obsahu (`unzip -v`: CRC a mená, bez časov): časti 1 a 2 sú nové (iná správa
a súbory `cast-1-z-5.txt`, `cast-2-z-5.txt`; päť obrázkov `img/p/441`, `443`, `445`, `446` a `447.webp` sa presunulo z časti 1 do časti 2),
časti 3 až 5 majú rovnaký obsah a ostali tie isté súbory. Verejné stránky, obrázky, PDF a ostatné súbory sú bajtovo
ako predtým. `SHA256SUMS.txt` (súbory webu a na konci riadky `richtarik-sprava-oprava-2.zip` a `-3.zip`), `casti-sha256.txt`
a `zoznam.txt` zodpovedajú súborom, ktoré tam sú. `NAVOD-FORPSI.txt` a `.pdf` majú v kroku 3 nastavenie
Prenos → Typ prenosu → Binárny. Vedľa je opravný balík pre živý web `richtarik-sprava-oprava-3.zip`
s `NAVOD-OPRAVA-3.txt` a `.pdf` (od 7. 12. 2026) a pre návrat k starej správe `richtarik-sprava-oprava-2.zip`
s `NAVOD-OPRAVA.txt` a `.pdf`.

**Výroba.** `FORPSI=linux SPRAVA=1 SPRAVA_REVIZIA=<revízia z data/verzia.json> [CASTI=40] NAVOD_SPRAVA=<navod-sprava.pdf>
bash nasadenie/balik.sh . <výstup>` (druhú polovicu robí `nasadenie/balik-forpsi.sh`). Bez `FORPSI` sa `balik.sh` správa
ako doteraz (časť Nasadenie). Rozdiely profilu:
- bez `SPRAVA=1` skončí chybou; `FORPSI=windows` sa nestavia (skončí chybou s vysvetlením);
- nastavenie servera je **priamo v balíku** ako `web/.htaccess` (z `nasadenie/htaccess-forpsi.txt`, časť HTTPS
  a presmerovania); `ku-korenu/` nevzniká a v koreni nie je `web.config` (vnorené `web.config` v `sprava/`, `img/s/`,
  `pdf/s/` ostávajú – na Linuxe sú bez účinku a `.htaccess` ich z webu nevydá);
- časti `richtarik-forpsi-cast-1-z-N.zip` … do `CASTI` MB (predvolene 40; 1 MB = 10^6 B): časť 1 = všetko mimo `img/`,
  `pdf/`, `subory/` (stránky, štýly, skripty, písma, správa, `.htaccess`, ochranné súbory `img/s`, `pdf/s`) a obrázky,
  na ktoré odkazuje `index.html` a `site.css`; potom ostatné `img/`, `pdf/`, `subory/`. Po časti 1 je úvod úplný;
- v koreni každej časti je `cast-K-z-N.txt` (je aj vo `web/`, takže časti spolu = `web/`): ZIP má vždy aspoň dve položky
  v koreni (Mac inak rozbalí ZIP s jedinou položkou bez obalu), laik podľa neho nájde, čo označiť, a adresa
  `/cast-N-z-N.txt` na webe ukáže, že časť je vo `www` na správnom mieste (nie o priečinok hlbšie);
- kontroly navyše (každá zastaví balík): znaky v názvoch `A–Z a–z 0–9 . _ / -`, žiadne dva názvy líšiace sa len
  veľkosťou písmen, najviac 16 000 položiek v priečinku, presne 5 súborov začínajúcich bodkou, direktívy všetkých
  `.htaccess` len zo skupín, ktoré Forpsi povoľuje (F-05), časti spolu = `web/` (sha256), samotná časť 1: úvodu nechýba
  nič a ostatným stránkam len súbory z `img/`, `pdf/`, `subory/`;
- vedľa ZIPov: `NAVOD-FORPSI.pdf` (strana 90 × 160 mm, jeden stĺpec, písmo 12,5 b – na telefón), `NAVOD-FORPSI.txt`
  (riadky do 72 znakov, UTF-8 s BOM, CRLF), `NAVOD-FORPSI.html`, `navod-sprava.pdf` (z `NAVOD_SPRAVA`), `casti-sha256.txt`,
  `zoznam.txt`, `SHA256SUMS.txt`, `web/`. **Laikovi sa posielajú len ZIPy a dve PDF.**
- `CASTI_SUBOROV=200` obmedzí aj počet súborov v časti (núdzová sada pre WebFTP, ktoré berie súbor do 19 MB – F-09;
  cesta je neoverená a z telefónu ju neodporúčame).

**Návod pre laika** `nasadenie/navod-forpsi.md` → `nasadenie/navod_forpsi.py` (TXT a HTML) → `nasadenie/navod-pdf.cjs`
(PDF cez Playwright; bez neho balík vznikne a skript vypíše POZOR). Značky zdroja sú v hlavičke `navod_forpsi.py`.
Obsah: čo nikdy nemazať a ďalšie nahratie hneď na začiatku; krok 0 (čo je v účte Forpsi – Linux / Windows / nič, doména
vo Forpsi áno / nie, e-maily na doméne ako fakt); FTP, PHP 8.3, FileZilla so slovenskými aj anglickými názvami (slovenské
z prekladu `sk_SK.po` FileZilly) a od 1. 12. 2026 s typom prenosu Binárny (v textovom režime FTP mení konce riadkov); vyprázdnenie `www` len pri úplne prvom nahratí a so skúškou; nahratie častí; doména
a e-maily ako rozhodnutie majiteľa s dvoma cestami a hotovými vetami; certifikát; kontrola; **Aby si Mário vedel sám
meniť veci** (podmienky, prvé prihlásenie s kódom `PRVY-KOD.txt`, heslo si volí majiteľ sám, tabuľka hlásení podľa
toho, čo je doslova na obrazovke, úkon „práva 757“); čo nie je overené na účte.

**Čo Forpsi chce a dovoľuje.** Stav: *v balíku* = rieši balík alebo jeho návod · *administrácia* = nastaví majiteľ
v zákazníckom účte · *overiť na účte* = nevieme, kým to niekto neuvidí. Zdroje stiahnuté 19. 11. 2026.

| ID | Čo Forpsi chce alebo dovoľuje | Zdroj a citácia | Ako to rieši balík | Stav |
|---|---|---|---|---|
| F-01 | PHP je len na Hosting Linux | forpsi.sk/webhosting/windows/ – riadok „PHP“ má pri Easy, Advanced aj Professional krížik (`mark-red`); support.forpsi.com/kb/a3072 – „Podporované skriptování : ASP; ASP.NET; Perl v režimu FastCGI; HTML, CSS, JS; SSI; Silverlight“; kb/a2358 – „Pokud jsou Vaše stránky naprogramované v PHP, vyberte Hosting Linux.“ | balík len `FORPSI=linux`; krok 0 návodu zastaví Windows | overiť na účte (aký hosting majiteľ má) |
| F-02 | Verzia PHP sa volí v administrácii | kb/a4182 – „U webhostingů s operačním systémem Linux je možné si aktuálně nastavit PHP verze: Linux 8.5 / 8.4 / 8.3 / 8.2 / 8.1 / 8.0 / 7.4“, „Nastavení nové verze PHP se projeví během několika okamžiků.“ | návod krok 2: 8.3 (na 8.3.6 bežia naše testy) | administrácia |
| F-03 | Koreň webu je `www` | support.forpsi.sk/kb/a4686 – „www Kořenový adresář webu – sem nahráváte všechny soubory webových stránek“; kb/a4198 – „www - jedná se o root webhostingu do kterého nahrajte vaše webové stránky“ | obsah častí patrí do `www`; návod kroky 3 – 5 | v balíku; štruktúra FTP – overiť na účte |
| F-04 | Úvodný súbor: `index.php` má prednosť pred `index.html`; bez neho 403 | kb/a2386 – „Indexové soubory se berou v tomto pořadí … index.php3 index.php index.html index.htm“; kb/a4359 – „Pokud v kořenové složce tento soubor chybí, vrátí server chybu 403.“ | návod krok 4: `www` pred prvým nahratím zálohovať a vyprázdniť; test na Apache s tým istým poradím | v balíku |
| F-05 | V `.htaccess` len mod_rewrite a skupiny Indexes, AuthConfig, FileInfo, Limit | kb/a2796 (zmenené 22. 10. 2026) – „Na linuxových serverech je společně s mod_rewrite povoleno využívat následující skupiny direktiv: Indexes (např. DirectoryIndex) AuthConfig (AuthType, Require, ...) FileInfo (Header, ErrorDocument, ...) Limit (Order, Allow, Deny)“; kb/a2928 – chyba 500 „je většinou způsobeno nekorektním .htaccess … použití nepovolené direktivy“ | kontrola v `balik.sh` (dnes: mod_rewrite 87, FileInfo 18, AuthConfig 6, Indexes 1, nepovolené 0) a skúška na Apache s `AllowOverride FileInfo AuthConfig Indexes Limit`: žiadna odpoveď 500 | v balíku |
| F-06 | `.user.ini` je podporovaný | forpsi.sk/webhosting/linux/ – riadok „Podpora .user.ini“ s fajkou; kb/a4676 – „možnost user.ini pro úpravu nastavení webu“ | `sprava/.user.ini` (32 MB nahrávanie, 256 MB pamäť); či platí v podpriečinku, ukáže kontrola servera | v balíku; účinok overiť na účte |
| F-07 | Limity PHP | forpsi.sk/webhosting/linux/ – „upload_max_filesize 128 MB“, „memory_limit 1024 MB“, „max_execution_time 900s“ | správa potrebuje menej (32 MB, 256 MB, 120 s) | v balíku |
| F-08 | FTP: údaje v účte, explicitné TLS na porte 21, pasívny režim, najviac 3 spojenia, FileZilla | kb/a2260 – „klikněte na Webhosting -> název domény -> FTP“; kb/a3390 – „K dispozici je explicitní šifrování TLS na portu 21.“; kb/a4160 – „Režim přenosu: Pasivní · … Maximální počet připojení: nastavte na 3“ | návod kroky 1 a 3 týmito hodnotami | administrácia |
| F-09 | WebFTP: súbor do 19 MB, beh 90 s, ZIP vie rozbaliť | support.forpsi.sk/kb/a2404 – „Maximální velikost jednoho nahrávaného souboru je v rozhraní omezena na 19 MB.“; kb/a4093 – „Maximální čas provádění je 90 sekund · Lze nahrát i archivy (.zip, .rar a podobně), které můžete rovnou rozbalit na FTP“ | hlavná cesta je FileZilla; `CASTI=18 CASTI_SUBOROV=200` len na požiadanie | overiť na účte |
| F-10 | Názvy bez diakritiky, medzier a zvláštnych znakov; na Linuxe záleží na veľkosti písmen | kb/a2435 – „Důrazně nedoporučujeme v názvech souborů používat diakritiku … stejně tak jako mezery“, „pokud jste si vybrali operační systém linux, rozhoduje v názvu souboru i velikost písmen“ | kontrola v `balik.sh` (dnes 1 668 súborov, 0 porušení, 0 kolízií) | v balíku |
| F-11 | Hosting nie je úložisko archívov | kb/a4686 – „FTP prostor je určen výhradně pro provoz webových prezentací a aplikací. Nelze jej používat jako osobní úložiště, archiv či prostor pro zálohy.“ | návod: ZIPy sa na hosting nenahrávajú; zálohy správy v priečinku údajov sú hraničný prípad | v balíku (návod) |
| F-12 | Bezplatný certifikát len pre doménu registrovanú vo Forpsi a na DNS Forpsi | support.forpsi.sk/kb/a4045 – „INTERNET CZ, a.s, (FORPSI) je registrátorom doménového názvu … doména musí mať nastavené FORPSI DNS servery“ | návod krok 0 d) rozhoduje vopred; dnes podmienka splnená nie je (DNS mrhosting.net) | overiť na účte |
| F-13 | Zapnutie certifikátu | kb/a4013 – „Po kliknutí na "Spravovat" je aktivní tlačítko "Požádat o certifikát" … Certifikát bude vydán během několika minut.“, „U nové objednávky Hostingu s operačním systémem Linux již zde není potřeba provádět další kroky.“ | návod krok 7; rovnaký postup píše správa, keď ju niekto otvorí bez https | administrácia |
| F-14 | http → https: „SSL redirect“ v administrácii alebo `.htaccess` | support.forpsi.sk/kb/a4003 – „Pro zrychlení přesměrování na novém hostingu Linux můžete na proxy serverech zapnout "SSL redirect" v nastavení webu“; vzor „RewriteCond %{HTTP:X-Forwarded-Proto} !https / RewriteCond %{HTTPS} off [NC]“ | návod krok 7 zaškrtne SSL redirect; naše pravidlo je vypnuté a má tvar Forpsi | administrácia |
| F-15 | Prepínač „WWW redirect“ | kb/a4684 – „přehled DV SSL certifikátu, přesměrování na www“; snímka v kb/a4013 „WWW redirect: aktivní [deaktivovat]“ | nechať, ako je; smer presmerovania Forpsi nepíše | overiť na účte |
| F-16 | Nasmerovanie domény | kb/a4685 – „systém ji automaticky nasměruje na nově přidaný web (A a MX záznamy)“; kb/a4170 – „nastavíte IP adresu, která je uvedena … pod názvem "Web IP (DNS A)"“; kb/a2531 – „je zapotřebí obvykle vyčkat až 24 hodin“ | návod krok 6: rozhoduje a robí majiteľ, dve cesty s hotovými vetami | administrácia (majiteľ) |
| F-17 | E-maily pri zmene domény | kb/a3916 – „předtím než MX záznam změníte, kontaktujte nás pomocí chatu nebo tiketu, abychom nastavili příjem vašich e-mailů na mxavas.forpsi.com i během změny MX záznamů“; kb/a4170 – „Pokud emaily nechce převádět na poštovní server FORPSI, tak nastavte ze seznamu pouze první dva záznamy(A + CNAME *.vase-domena.tld).“ | návod: firma e-maily na doméne používa (web uvádza 22 odkazov `mailto:…@stavebninyrichtarik.sk`), doménu laik nikdy neprepína sám, „starý hosting nerušte“ | overiť na účte (rozsah pomoci Forpsi) |
| F-18 | Staršie servery: PHP beží ako Apache, zápis chce práva 757, súbory od PHP nepatria FTP | kb/a2617 (2020) – „"ostatním": což je v našem případě Apache (uživatel pod kterým je spouštěn php skript) … Práva jsou tedy 757“; kb/a2614 (2016) – „Vlastníkem uploadovaného souboru je Apache … nelze pak s takto nahraným souborem manipulovat přes FTP.“; kb/a2394 – „Jestliže chcete nastavit práva hromadně, je nutné odeslat nový ticket na Zákaznickou podporu“ | poistka v správe (`cudziVlastnik()`), hlásenie s úkonom 757, test na Apache s dvoma používateľmi | overiť na účte (či to platí na novom hostingu) |
| F-19 | Dynamická cache | kb/a4342 – „Standardní stránky Linux Hosting a WP Ready jsou ukládány do cache na 12 hodin.“, „Povolení cache na webech vytvořených pomocí jiných systémů CMS než WordPress může způsobit nesprávné zobrazení některých stránek.“ | návod krok 2: nechať „neaktívna“ | administrácia (nič nezapínať) |
| F-20 | Vlastná stránka 404 | kb/a4368 – „Vlastní chybovou stránku definujeme přidáním či úpravou souboru ".htaccess" … ErrorDocument 404 /…“ | `.htaccess` v časti 1; test na Apache (404 so stránkou webu aj na vnorenej adrese) | v balíku |
| F-21 | Systémové priečinky nemeniť | kb/a4686 – „Strukturu adresářů ani jejich názvy neupravujte“ | návod: `www`, `subdoms`, `backups-forpsi` nemazať ani nepremenúvať; priečinok `sprava-data` vedľa `www` je hraničný prípad | v balíku (návod) |
| F-22 | PHP s GD a WebP | **zdroj sme nenašli – neoverené** | bod „Úprava fotiek (GD s WebP)“ v kontrole servera; bez neho nejdú len fotky | overiť na účte |
| F-23 | Skúška pred nasmerovaním domény len cez súbor `hosts` a `http://` | kb/a2400 – „If you need to test your website without pointing the domain to our server in DNS … use the "hosts" file.“ | laikovi to návod neukladá; správa ide až po doméne a certifikáte | v balíku (návod to hovorí vopred) |
| F-24 | Najviac 16 000 súborov v priečinku cez FTP | kb/a2407 – „limit v počtu zobrazených souborů přes FTP účet na 16 000 v jednom adresáři“ | kontrola v `balik.sh` (dnes najviac 542, `img/p`) | v balíku |
| F-25 | FTP môže byť obmedzené podľa krajiny | support.forpsi.sk/kb/a4434 – „přidání a odebrání jednotlivých států (GeoIP) ze seznamu, kromě výchozího státu“ | návod krok 3: „vypni VPN“ | overiť na účte |
| F-26 | Zmena Windows → Linux | support.forpsi.sk/kb/a2361 – „V případě zájmu změny operačního systému webserveru u webhostingu, nám prosím zašlete autorizovanou žádost.“ (cena a priebeh nie sú zverejnené) | návod krok 0 b) – hotová veta pre podporu | overiť na účte |
| F-27 | Windows hosting: IIS 10, typy súborov a 404 cez `web.config` | kb/a3072 – „IIS 10.0 – URL Rewrite 2.0 – IIS WebDeploy – ISAPI Rewrite 3 (.htaccess Apache mod_rewrite)“; kb/a4113 – „zákazník může požadavky na neznámé mime typy povolit, pokud je přidá ve svém web.config souboru“ | nestavia sa (nižšie, IIS-01 až IIS-11) | neriešené |
| F-28 | Hosting Linux Easy: cena | forpsi.sk/webhosting/linux/ – „Easy Hosting Linux 1,30 € + DPH/mesiac/prvý rok … 2,60 € + DPH/mesiac/ďalší rok“ | návod krok 0 c); objednáva majiteľ, my nič | administrácia (rozhodnutie majiteľa) |

**Testy** (`bash nasadenie/test-forpsi.sh [port php -S] [port Apache] [snímky]`, na kópii v `/dev/shm/rs-forpsi-test`,
na konci servery ukončí a kópiu zmaže; 19. 11. 2026: 165 kontrol v poriadku, 0 zlých; 1. 12. 2026 na stroji bez
`apache2`: kroky 1 až 4, 89 kontrol v poriadku, 0 zlých, kroky 5 a 6 preskočené):
1. balík `FORPSI=linux` so všetkými kontrolami, veľkosť častí ≤ 40 MB, aspoň 2 položky v koreni každého ZIPu, návody,
   bez `SPRAVA=1` a s `FORPSI=windows` balík nevznikne;
2. `nasadenie/test_forpsi.py staticke`: všetky `web.config` (aj ten, ktorý správa píše do priečinka údajov) sú platné
   XML a každý `mimeMap` má pred sebou `remove` (vo vnorených súboroch aj každý `add`); simulácia pravidiel
   `htaccess-forpsi.txt`, `htaccess.txt` a mapy z `web.config.txt` proti `presmerovania.tsv` (236 adries, aj VEĽKÝMI
   písmenami, bez reťaze, žiadny súbor nového webu pravidlá nezachytia);
3. všetky časti rozbalené do jedného priečinka = `SHA256SUMS.txt`, nič navyše;
4. samotná časť 1 v Chromiu (`test-forpsi-cast1.mjs`, 390 a 1440 px, 12 stránok): úvod bez jedinej odpovede 404,
   inde chýbajú len obrázky a PDF z ďalších častí, žiadna chyba skriptu;
5. Apache 2.4 s `AllowOverride FileInfo AuthConfig Indexes Limit` (bez Options) a poradím úvodných súborov ako Forpsi:
   všetkých 77 stránok 200, typy a cache 15 prípon, gzip, 404 so stránkou webu, **236 starých adries cez http → 301 na
   tú istú schému a server, cieľ 200**, zákazy v `sprava/`, `img/s`, `pdf/s`, PHP sa v `img/s` nespustí, v denníku
   Apache žiadne „not allowed here“;
6. správa pod mod_php, keď web patrí používateľovi „FTP“ (uid 2001) a PHP beží ako `www-data`: pri priečinkoch 755
   hlásenie s úkonom 757; po ňom údaje vo `www/sprava-data-<hex>` (0705), sondy prejdú, „Server je pripravený.“,
   kód `PRVY-KOD.txt` používateľ FTP prečíta, tajomstvo a účet nie, prvé prihlásenie, kontrola servera bez chyby,
   zverejnenie zmeny hodín (správa prepíše stránky nahraté cez FTP). Toto je cesta „údaje vo www so sondou“, ktorú
   README kedysi pripisoval Windows.
Kroky 5 a 6 potrebujú root, `apache2` s `libphp8.3.so` a `setpriv`; inak sa preskočia s POZOR. Skutočný Forpsi má pred
Apache proxy a PHP môže bežať inak (FastCGI) – test ho len napodobňuje.

**Čo sa dá overiť len na účte Forpsi** (nič z toho nesľubujeme):
1. či majiteľ má vo Forpsi účet, Hosting Linux a doménu a kde je doména registrovaná (F-01, F-12);
2. štruktúra FTP (`www` hneď, alebo `/<doména>/www`) a čo Forpsi nahralo do `www` (F-03, F-04);
3. pod kým beží PHP, či smie zapisovať vedľa `www`, kde vznikne priečinok údajov a či treba práva 757 (F-18);
4. PHP: GD s WebP, `fileinfo`, `dom`, `mbstring`, `allow_url_fopen`, či platí `.user.ini` v podpriečinku (F-22, F-06);
5. či sa server vie spýtať sám seba cez `https://www…` (sondy správy); ak nie a údaje sú vo `www`, správa sa zastaví –
   náhradný postup: cez FTP vytvoriť `sprava-data` vedľa `www` s právami 757;
6. či správa za proxy Forpsi spozná HTTPS (`X-Forwarded-Proto`) a akú adresu návštevníka vidí;
7. akú adresu dá Apache za proxy do `Location` pri starých adresách (cieľ je bez schémy; u nás `http://…`, potom má
   zasiahnuť „SSL redirect“) – ak by proxy posielala zlú schému alebo port, vrátiť sa k absolútnym cieľom (`htaccess.txt`);
8. certifikát: či ho účet dovolí vydať, ako dlho to trvá, či kryje adresu s `www` aj bez; smer „WWW redirect“ (F-15);
9. rozbalenie ZIPu vo WebFTP a čítanie súboru s kódom vo WebFTP z telefónu (F-09);
10. presun domény a e-mailov – priebeh určí podpora Forpsi a dnešný poskytovateľ (F-16, F-17);
11. slovenské názvy tlačidiel v administrácii Forpsi (návod ich má z českých článkov) a jazyk FileZilly u laika.

**Známe a neriešené nálezy pre IIS (IIS-01 až IIS-11).** Profil `FORPSI=windows` sa nestavia. `nasadenie/web.config.txt`
(a `ku-korenu/web.config` v režime bez `FORPSI`) **nebol na IIS nikdy spustený**; keby sa niekedy staval statický balík
pre IIS, treba najprv vyriešiť:
- **IIS-01 (vážna)** všetkých 86 pravidiel presmeruje na `https://www…`; na serveri bez certifikátu dostane návštevník
  z Googlu chybu prehliadača a 301 si prehliadač zapamätá. Ciele viazať na schému, s akou je web zostavený, alebo
  relatívne (tvar s úvodnou lomkou Microsoft výslovne neuvádza – overiť na IIS).
- **IIS-02 (stredná)** `web.config` v koreni s piatimi sekciami: jedna nepovolená sekcia alebo chýbajúci URL Rewrite =
  500.19 pre celý web. Rozložiť tak, aby chyba ostala v podpriečinku (pravidlá v `sk/web.config` a `files/web.config`,
  typy v `img/`, `assets/`, `subory/`, v koreni len `httpErrors`), alebo nahrávať ako posledný súbor.
- **IIS-03 (stredná)** na dnešný server so starou aplikáciou sa nič nenahráva a nič sa z neho nemaže – je to jediná
  cesta návratu; balík pre IIS by bol len na prázdny hosting.
- **IIS-04 (stredná)** aj „malý“ `web.config` (len `staticContent` a `httpErrors`) môže spadnúť, ak je sekcia zamknutá;
  bez `web.config` IIS nevydá `.avif` ani `.webp` (web bez fotiek).
- **IIS-05 (stredná)** v `mimeMap` chýba `.json` – hľadanie na webe (`assets/index.json`) by potichu nefungovalo.
- **IIS-06 (drobná)** `urlCompression` je zbytočná sekcia navyše (nastavuje predvolené), vie zhodiť web.
- **IIS-07 (drobná)** stránka 404 cez `ExecuteURL` na statický súbor môže vrátiť stav 200; `existingResponse="Replace"`
  nie je vo vzore Forpsi.
- **IIS-08 (drobná)** `defaultDocument` nie je nastavený; starý `Default.htm/.asp` by mal prednosť pred `index.html`.
- **IIS-09 (drobná)** vnorené `web.config` (`sprava/`, `img/s/`, `pdf/s/`, `asistent/`, priečinok údajov) majú od
  19. 11. 2026 pred každým `add` aj `remove` (zdvojená položka by dala 500.19); neriešené ostáva: hlavička CORS
  v `web.config.txt` bez `remove`. Limit IIS 28,6 MB na nahrávanie proti 34 MB v `sprava/.user.ini` rieši od
  30. 11. 2026 správa v prehliadači (väčšiu požiadavku než 28 MB neodošle, časť Správa webu – Nahrávanie fotiek a PDF).
  Správa na IIS beží od 30. 11. 2026 na živom webe (prvé nastavenie a prihlásenie); opravy sa tam dodávajú len ako
  priečinok `sprava/` (časť Správa webu, Aktualizácia živého webu).
- **IIS-10 (drobná)** vety „Windows funguje“ sú od 19. 11. 2026 preč zo `sprava/`, z návodov aj z tohto súboru.
- **IIS-11 (drobná)** režim bez `FORPSI` ďalej vyrába `ku-korenu/web.config` s mapou `rewriteMaps` (rozlišuje veľkosť
  písmen, Forpsi ju nedokumentuje) – ponechané zámerne (správanie bez parametra sa nemení), na Forpsi sa nedodáva.
  ZIPy a `NAVOD-NAHRATIE.txt` z 18. 11. 2026 neplatia; návod pre laika to hovorí.

**Ďalšie nahratie na Forpsi.** Nikdy nevyprázdňovať `www`; najprv záloha zo správy a import (časť Správa webu, Zmeny
z hostingu), potom nový balík. Ak PHP beží pod iným používateľom než FTP, stránky prepísané správou FTP neprepíše
(FileZilla ohlási 550): zmazať ich cez FTP a nahrať znova, nikdy nie `sprava-data*`, `img/s`, `pdf/s`.

## Asistent na otázky
- Okno asistenta s povinným označením ako na Barbershope (výslovná žiadosť majiteľa). Všetko o ňom je v `asistent/README.md`:
  režimy, zapnutie naostro, kľúč (len cez premennú `KLUC` do `asistent/config.php`, nikdy do repozitára ani do správ),
  limity, odhad nákladov a údržba znalostí.
- Náhľad: `data-asistent="ukazka"` na `<html>` (šablóna v `build.py`, ručne v `index.html`), odpovede vopred
  pripravené, nič sa neposiela. Kým je v okne úvod (sekcia s nadpisom `#h-uvod`, trieda `.hero` alebo atribút
  `data-bez-asistenta`), ikona je skrytá, aby nezakryla jeho tlačidlá. Modul sa načíta lenivo (pri prvom ťuknutí alebo
  klávese, inak 3,5 s po načítaní a najskôr 5,5 s od začiatku, po uvítaní) a nikdy počas posunu (čaká 600 ms
  pokoja), aby preklad modulu nedal dlhú snímku v odhaleniach pri posune; prvý obraz stránky ho nepotrebuje.
- Vzhľad a pohyb okna sú z webu: papier, malta, tehlová, Barlow; dĺžky a krivky z `site.css` (`--dlzka-dnu`,
  `--krivka-dnu`, `--dlzka-tlak`), žiadna tmavá plocha (ani bublina otázky, ani clona na telefóne), pri „obmedziť
  pohyb“ bez animácie.
- Znalosti a texty webu hovoria to isté: odpovede na stránke Časté otázky berie `build.py` doslova z
  `asistent/znalosti/richtarik-otazky.json`. Po zmene textov webu: `python3 -I asistent/nastroje/otazky_zdroj.py .`,
  `venv/bin/python build.py`, potom `node asistent/nastroje/caste.mjs .` (zhoda stránky s databázou) a
  `node asistent/nastroje/otazky.mjs .` (fakty a hľadanie; 1 známy FAIL „Kedy by ste mi to vedeli doviezť?“ 0,57).
- Balík: bez `ASISTENT_API` ide web bez asistenta (žiadne `data-asistent`, žiadny odkaz Ochrana údajov v päte,
  žiadne `asistent/` ani `assets/asistent*`); s `ASISTENT_API=https://www.stavebninyrichtarik.sk/asistent/api.php`
  dostanú stránky adresu servera.
