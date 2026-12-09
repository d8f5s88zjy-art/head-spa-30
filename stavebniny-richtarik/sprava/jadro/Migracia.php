<?php
// Príprava starých stránok na úpravy (údaje schémy 2). Správa sama na živom webe premení statický obsah stránky na údaje
// (bloky), overí, že vykreslenie údajov dá tie isté bajty, a až potom obalí obsah novou označenou oblasťou – na webe sa
// nič nezmení. Zapisuje tým istým jadrom ako Zverejniť (záloha, denník zápisu, premenovanie, overenie, Zmena::zapisCiele),
// takže je to záznam Histórie, ktorý sa dá vrátiť. Stránka, ktorá sa nedá rozobrať alebo neprejde kontrolou, ostane do
// bajtu, ako bola, a je v Nastavenia → Skontrolovať server; ostatné sa pripravia.
// Beží po prihlásení pri otvorení obrazovky (GET, Migracia::automaticky v index.php), nikdy pre neprihláseného ani pri
// odoslaní formulára. Opravný balík obsahuje len sprava/: živé stránky a údaje sa menia len touto prípravou.
// Kroky sú v vlnách (VLNY): jedno spustenie pripraví jednu vlnu, zapíše jeden záznam Histórie a dá sa vrátiť samostatne,
// od najnovšej vlny po staršiu (reťazové vrátenie). Po nahratí novej správy prejde web vlny, ktoré mu chýbajú, jednu po
// druhej: v tej istej požiadavke len dovtedy, kým neprešlo CAS_VLNY sekúnd, zvyšok pri ďalšom otvorení (obrazovka
// „Pripravujem správu“ sa načíta znova sama). Kroky starších vĺn sa pri novšej vlne znova spustia len na stránkach, ktoré
// svoju oblasť nemajú alebo sa predtým nepripravili; hotové stránky a údaje nič nezapíšu.
// Ďalšia vlna: jej meno do VLNY a VERZIA na jej číslo, triedy krokov do kroky() a VLNA_KROKU, oblasti do NOVE_OBLASTI (so
// vzorom stránok, kde smú chýbať), prevzaté oblasti do NAHRADENE, hlavná oblasť kroku do OBLAST_KROKU, popis do
// popisKrokov() a polia do doplnStare (vnorené do DOPLN). Vlna sa pridáva len spolu so svojimi krokmi.
// Vlna 4 (oprava 3; pôvodné verzie 1 až 4): novinky-obsah, zlavy-fakty, doprava-akcie, kat-lede, novinky-lede,
// letak-casti, kat-obr, kontakt-platby, meta (vety v katalógu a pri novinkách, staršie letáky a reklama v data/stranky.json,
// leták Schiedel, spôsoby platby, texty pre Google každej stránky).
// Vlna 5 (oprava 4, etapa 3): hlava-stranky, galeria-albumy, grafika-polozky, uvod-sluzby, sluzby-doprava, fotky-stranok
// (vrch hlavných stránok, staré albumy výstav, album na-webe s obrázkami na Kontakte, karty služieb na úvode, Vlastná
// doprava na Službách, fotky na Kontakte, v O nás a na Doprave; triedy Krok*.php).
// Vlna 6 (oprava 4, etapa 4a): katalog, katalog-dlazdice, uvod-znacky, pata-katalog (celý katalóg výrobkov v
// data/katalog.json: strom stránok, obsah 42 stránok v blokoch, karty značiek, dlaždice kategórií na úvode a v Katalógu,
// stĺpec Katalóg v päte všetkých stránok a pás značiek na úvode; KrokKatalog.php a ďalšie).
defined('SPRAVA') || exit;

interface KrokMigracie
{
    /** Meno kroku v správe o príprave (verzia.json → migracia.kroky). */
    public function id(): string;

    /** Súbory webu, ktorých sa krok môže dotknúť. */
    public function stranky(array $D): array;

    /** Jedna stránka; nič nemení ani nezapisuje. $text: súbor zo živého webu (null = chýba), $D: údaje s konštantami.
     *  Vráti [nový text alebo null (stránka ostane), zmena údajov fn(array &$D) alebo null, dôvod chyby alebo null, info]. */
    public function stranka(string $p, ?string $text, array $D): array;
}

final class Migracia
{
    /** Najvyššia vlna prípravy, ktorá má kroky. Vlna pribúda len spolu so svojimi krokmi (web tak nikdy nemá zapísanú
     *  vlnu, ktorej kroky ešte neexistujú). */
    const VERZIA = 6;
    /** Vlny prípravy: číslo => čo sa po nej dá upravovať (meno v Histórii). Jedno spustenie pripraví jednu vlnu (jeden
     *  záznam Histórie, dá sa vrátiť samostatne); web so staršou správou ich po prihlásení prejde jednu po druhej. */
    const VLNY = [4 => 'novinky, zľavy, doprava, vety v katalógu, letáky, texty pre Google', 5 => 'vrch stránok, albumy v galérii, služby na úvode a fotky na stránkach',
                  6 => 'katalóg výrobkov a pás značiek na úvode'];
    /** Krok => vlna, v ktorej beží. */
    const VLNA_KROKU = ['novinky-obsah' => 4, 'zlavy-fakty' => 4, 'doprava-akcie' => 4, 'kat-lede' => 4, 'novinky-lede' => 4, 'letak-casti' => 4, 'kat-obr' => 4,
                        'kontakt-platby' => 4, 'meta' => 4,
                        'hlava-stranky' => 5, 'galeria-albumy' => 5, 'grafika-polozky' => 5, 'uvod-sluzby' => 5, 'sluzby-doprava' => 5, 'fotky-stranok' => 5,
                        'katalog' => 6, 'katalog-dlazdice' => 6, 'uvod-znacky' => 6, 'pata-katalog' => 6];
    /** Ďalšia vlna sa v tej istej požiadavke začne len do tohto času od začiatku prípravy (sekundy): staré servery IIS
     *  ukončia PHP po 30 s, jedna vlna smie trvať najviac 8 s. Zvyšok pokračuje pri ďalšom otvorení (obrazovka „Pripravujem
     *  správu“ sa načíta znova sama). */
    const CAS_VLNY = 5.0;
    /** Len testy: iný čas než CAS_VLNY (0 = jedna vlna na jedno otvorenie). */
    public static ?float $casVlny = null;
    /** Len testy (v prevádzke prázdne): vlny navyše, aby sa dal skúšať postup cez viac vĺn skôr, než vlny 5 až 7 majú
     *  svoje kroky. vlna => ['nazov' => meno, 'kroky' => [KrokMigracie, …], 'oblasti' => [id => vzor stránok alebo null],
     *  'oblast_kroku' => [krok => oblasť], 'nahradene' => [nová => [staré, …]], 'popis' => [krok => [čo, fn(array $D): bool]],
     *  'dopln' => [[kľúč, kľúč, '*', kľúč], …]]. */
    public static array $testoveVlny = [];
    /** Len testy: správa, ktorá pozná vlny len po túto (napr. 4 = správa opravy 3), aby sa dal skúšať web, na ktorý sa nová
     *  vlna nahrá neskôr. null = všetky vlny. */
    public static ?int $poVlnu = null;
    /** Oblasti, ktoré pridáva príprava: kým na živej stránke nie sú (pred prípravou, po stránke, ktorá sa nepripravila),
     *  kontrola zverejnenia ani kontrola servera ich nečaká (Kontrola::vystup, Zmena::stavWebu). Hodnota je vzor stránok,
     *  na ktorých smie oblasť chýbať (null = na každej): na inej stránke je chýbajúca oblasť stále chyba. Nová oblasť
     *  nikdy nedostane meno, ktoré už má iný význam (vrch stránok je hlava-stranky, hlavicka ostáva akciám a novinkám). */
    const NOVE_OBLASTI = ['novinka-obsah' => null, 'karta-zlavy' => null, 'doprava-akcie' => null, 'kat-lede' => null, 'novinky-lede' => null, 'uvod-novinky-lede' => null,
                          'letak-stare' => null, 'letak-reklama' => null, 'kat-obr-571' => null, 'kontakt-platby' => null, 'meta' => null,
                          // vlna 5
                          'hlava-stranky' => null, 'galeria-albumy' => '#\Agaleria/index\.html\z#', 'uvod-sluzby' => '#\Aindex\.html\z#', 'sluzby-doprava' => '#\Asluzby\.html\z#',
                          'kontakt-dvor' => '#\Akontakt\.html\z#', 'onas-foto' => '#\Ao-nas\.html\z#', 'onas-tabula' => '#\Ao-nas\.html\z#', 'doprava-foto' => '#\Adoprava\.html\z#',
                          // vlna 6 (ld-omrvinky má akcia a novinka od začiatku: chýbať smie len v katalógu; novinky-kat má kategória
                          // od začiatku, na stránke značky pribudne prázdna)
                          'ld-omrvinky' => '#\Akatalog/#', 'kat-bocny' => '#\Akatalog/#', 'kat-obsah' => '#\Akatalog/#', 'kat-podstranky' => '#\Akatalog/#', 'kat-cta' => '#\Akatalog/#',
                          'novinky-kat' => '#\Akatalog/[^/]+/#', 'kat-dlazdice' => '#\A(index|katalog/index)\.html\z#', 'kat-sortiment' => '#\Akatalog/index\.html\z#',
                          'uvod-znacky' => '#\Aindex\.html\z#', 'pata-katalog' => null];
    /** Oblasť, ktorá pri príprave prevezme staršie oblasti (ich značky zmiznú, obsah je v novej): nová => [staré]. Kým
     *  nová na stránke nie je (stránka sa nepripravila), čakajú sa staré a ich údaje a obrazovky platia ďalej. */
    const NAHRADENE = ['hlava-stranky' => ['sluzby-lede', 'zlava-lede', 'novinky-lede', 'letak-lede', 'kat-lede'], 'kat-obsah' => ['kat-obr-571']];
    const POPIS = 'Príprava starých stránok na úpravy';
    const POPIS_VRATENIE = 'Vrátenie prípravy starých stránok';
    const VETA_NEDA = 'Túto prípravu už nejde vrátiť samostatne, lebo po nej ste zverejnili ďalšie zmeny. Na webe nič nezmenila (stránky vyzerajú rovnako). Ak treba, zavolajte programátora.';
    const VETA_CAKA = 'Správa má novú verziu. Aby ste mohli meniť aj staré časti webu (novinky, zľavy, dopravu pri akciách, katalóg, letáky, to, ako stránky ukáže Google, vrch stránok, albumy v galérii a fotky na stránkach), najprv zverejnite alebo zahoďte zmeny, ktoré čakajú.';
    /** Veta v editore časti, ktorej údaje ešte nie sú (rozpracovaná zmena zo staršej správy, vrátená staršia záloha):
     *  na webe ostáva, ako je (Vykreslenie::prepis), kým ju príprava nedoplní. */
    const VETA_PRIPRAVUJE = 'Táto časť sa pripravuje. Na webe ostáva, ako je.';

    // ---------- vlny ----------
    /** Všetky vlny (číslo => meno), vzostupne. */
    public static function vlny(): array
    {
        $v = self::VLNY;
        foreach (self::$testoveVlny as $c => $x) $v[(int)$c] = (string)($x['nazov'] ?? "vlna $c");
        ksort($v);
        if (self::$poVlnu !== null) $v = array_filter($v, fn($c) => $c <= self::$poVlnu, ARRAY_FILTER_USE_KEY);
        return $v;
    }

    /** Najvyššia vlna (v prevádzke VERZIA). */
    public static function verzia(): int { return max(array_keys(self::vlny())); }

    /** Najbližšia vlna nad $po, alebo null, keď sú všetky hotové. */
    public static function dalsiaVlna(int $po): ?int
    {
        foreach (array_keys(self::vlny()) as $c) if ($c > $po) return $c;
        return null;
    }

    /** Vlna, ktorú má web hotovú (0 = žiadna; údaje schémy 1 sa rátajú ako 0, aj keby po staršom vrátení ostalo číslo). */
    public static function hotovaVlna(array $V): int
    {
        return (int)($V['schema'] ?? 1) < 2 ? 0 : (int)($V['migracia']['verzia'] ?? 0);
    }

    public static function vlnaKroku(string $id): int
    {
        if (isset(self::VLNA_KROKU[$id])) return self::VLNA_KROKU[$id];
        foreach (self::$testoveVlny as $c => $x) foreach ($x['kroky'] ?? [] as $k) if ($k->id() === $id) return (int)$c;
        return self::VERZIA;
    }

    /** Kroky vĺn až po $do (null = všetky), v poradí vĺn. @return KrokMigracie[] */
    public static function kroky(?int $do = null): array
    {
        $k = [new KrokNovinkyObsah(), new KrokZlavyFakty(), new KrokDopravaAkcie(), new KrokKatLede(), new KrokNovinkyLede(), new KrokLetakCasti(),
              new KrokKatObr(), new KrokKontaktPlatby(), new KrokMeta(),
              new KrokHlavaStranky(), new KrokGaleriaAlbumy(), new KrokGrafikaPolozky(), new KrokUvodSluzby(), new KrokSluzbyDoprava(), new KrokFotkyStranok(),
              new KrokKatalog(), new KrokKatalogDlazdice(), new KrokUvodZnacky(), new KrokPataKatalog()];
        $t = self::$testoveVlny; ksort($t);
        foreach ($t as $x) foreach ($x['kroky'] ?? [] as $krok) $k[] = $krok;
        if (self::$poVlnu !== null) $do = $do === null ? self::$poVlnu : min($do, self::$poVlnu);
        if ($do !== null) $k = array_values(array_filter($k, fn($x) => self::vlnaKroku($x->id()) <= $do));
        // poradie vĺn (stabilné: v rámci vlny poradie zo zoznamu)
        $por = []; foreach ($k as $i => $x) $por[] = [self::vlnaKroku($x->id()), $i, $x];
        usort($por, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        return array_column($por, 2);
    }

    /** Oblasti, ktoré pridáva príprava (NOVE_OBLASTI a oblasti skúšobných vĺn): id => vzor stránok alebo null. */
    public static function noveOblasti(): array
    {
        $o = self::NOVE_OBLASTI;
        foreach (self::$testoveVlny as $x) foreach ($x['oblasti'] ?? [] as $id => $vzor) $o[$id] = $vzor;
        return $o;
    }

    /** Nová oblasť => staré oblasti, ktoré prevzala. */
    public static function nahradene(): array
    {
        $n = self::NAHRADENE;
        foreach (self::$testoveVlny as $x) foreach ($x['nahradene'] ?? [] as $id => $stare) $n[$id] = $stare;
        return $n;
    }

    /** Očakávané oblasti stránky $p podľa živej stránky $zivy: oblasť z NOVE_OBLASTI, ktorá na nej ešte nie je a smie na
     *  nej chýbať, sa nečaká; namiesto nej sa čakajú staré oblasti, ktoré by prevzala (NAHRADENE), ak na stránke sú. Tak
     *  prejde stránka v každom medzistave: pred prípravou, po staršej vlne aj po novej. */
    public static function ocakavane(array $ids, string $zivy, string $p = ''): array
    {
        $nove = self::noveOblasti(); $nahr = self::nahradene();
        $von = [];
        foreach ($ids as $id) {
            $smie = array_key_exists($id, $nove) && ($nove[$id] === null || preg_match($nove[$id], $p));
            if (!$smie || str_contains($zivy, "<!--s:$id-->")) { $von[] = $id; continue; }
            foreach ($nahr[$id] ?? [] as $stary) if (str_contains($zivy, "<!--s:$stary-->")) $von[] = $stary;
        }
        return $von;
    }

    /** Oblasť, ktorú pridáva krok (stránky v jeho zozname ok ju majú mať); pri kroku s rôznymi oblasťami stránka => oblasť. */
    const OBLAST_KROKU = ['novinky-obsah' => 'novinka-obsah', 'zlavy-fakty' => 'karta-zlavy', 'doprava-akcie' => 'doprava-akcie', 'kat-lede' => 'kat-lede',
                          'novinky-lede' => ['index.html' => 'uvod-novinky-lede', 'novinky/index.html' => 'novinky-lede'], 'letak-casti' => 'letak-stare',
                          'kat-obr' => 'kat-obr-571', 'kontakt-platby' => 'kontakt-platby', 'meta' => 'meta',
                          'hlava-stranky' => 'hlava-stranky', 'galeria-albumy' => 'galeria-albumy', 'uvod-sluzby' => 'uvod-sluzby', 'sluzby-doprava' => 'sluzby-doprava',
                          'fotky-stranok' => ['kontakt.html' => 'kontakt-dvor', 'o-nas.html' => 'onas-foto', 'doprava.html' => 'doprava-foto'],
                          'katalog' => 'kat-obsah', 'katalog-dlazdice' => 'kat-dlazdice', 'uvod-znacky' => 'uvod-znacky', 'pata-katalog' => 'pata-katalog'];

    /** Oblasť kroku $k na stránke $p, alebo null (krok len s údajmi alebo stránka, ktorú krok neobaľuje). */
    public static function oblastKroku(string $k, string $p): ?string
    {
        if ($k === 'katalog' && $p === 'katalog/index.html') return 'kat-dlazdice';   // prehľad Katalóg: dlaždice a sortiment
        $obl = self::OBLAST_KROKU[$k] ?? null;
        if ($obl === null) foreach (self::$testoveVlny as $x) if (isset($x['oblast_kroku'][$k])) $obl = $x['oblast_kroku'][$k];
        return is_array($obl) ? ($obl[$p] ?? null) : $obl;
    }

    /** Je oblasť $id na stránke (text $t)? Ráta sa aj oblasť, ktorá ju prevzala (NAHRADENE) – inak by pripravená stránka
     *  po novšej vlne vyzerala ako nahratá zo staršieho balíka a príprava by sa spúšťala dookola. */
    public static function maOblast(string $t, string $id): bool
    {
        if (str_contains($t, "<!--s:$id-->")) return true;
        foreach (self::nahradene() as $nova => $stare) if (in_array($id, $stare, true) && str_contains($t, "<!--s:$nova-->")) return true;
        return false;
    }

    /** Má sa príprava spustiť sama? (schéma 1, hotová príprava staršej vlny, alebo pripravená stránka bez svojej oblasti –
     *  niekto nahral na hosting stránku zo staršieho balíka; nikdy po vrátení majiteľom) */
    public static function treba(array $V): bool
    {
        $m = is_array($V['migracia'] ?? null) ? $V['migracia'] : [];
        if (($m['stav'] ?? '') === 'vratena') return false;
        if ((int)($V['schema'] ?? 1) < 2) return true;
        if (!in_array($m['stav'] ?? '', ['hotova', 'caka'], true)) return false;
        return (int)($m['verzia'] ?? 0) < self::verzia() || self::stratenaOblast($m) !== null;
    }

    /** Prvá stránka zo zoznamu ok niektorého kroku, ktorá na webe je, ale svoju oblasť nemá (nahratá zo staršieho balíka), alebo null. */
    public static function stratenaOblast(array $m): ?string
    {
        $texty = [];
        foreach ($m['kroky'] ?? [] as $k => $r) {
            if (!is_array($r['ok'] ?? null)) continue;
            foreach ($r['ok'] as $p) {
                if (!is_string($p) || !preg_match('#\A[a-z0-9][a-z0-9/-]*\.html\z#', $p)) continue;
                $id = self::oblastKroku((string)$k, $p);
                if ($id === null) continue;
                if (!array_key_exists($p, $texty)) { $f = Nastavenie::w($p); $texty[$p] = is_file($f) ? (string)file_get_contents($f) : null; }
                if ($texty[$p] !== null && !self::maOblast($texty[$p], $id)) return $p;
            }
        }
        return null;
    }

    /** Stav prípravy: schema, stav (null = ešte nebežala, hotova, caka, vratena), celá správa a či sa má spustiť. */
    public static function stav(): array
    {
        $V = Ulozisko::citajJson(Nastavenie::d('data/verzia.json'), []);
        $m = is_array($V['migracia'] ?? null) ? $V['migracia'] : [];
        return ['schema' => (int)($V['schema'] ?? 1), 'stav' => $m['stav'] ?? null, 'migracia' => $m, 'treba' => self::treba($V)];
    }

    /** Po prihlásení pri otvorení obrazovky (GET). Pripraví ďalšiu vlnu; ďalšie vlny v tej istej požiadavke len dovtedy,
     *  kým od začiatku neprešlo CAS_VLNY sekúnd. Chyba prípravy správu nezastaví (zapíše sa do logu).
     *  Vráti ['bezala' => počet vĺn tejto požiadavky, 'pokracuje' => bool (táto požiadavka pripravila aspoň jednu vlnu
     *  a ďalšie ešte čakajú: index.php ukáže obrazovku „Pripravujem správu“, ktorá sa načíta znova sama), 'krok', 'z'
     *  (poradie ďalšej vlny a počet vĺn)]. */
    public static function automaticky(): array
    {
        $von = ['bezala' => 0, 'pokracuje' => false, 'krok' => 0, 'z' => count(self::vlny())];
        try {
            $fv = Nastavenie::d('data/verzia.json');
            if (!self::treba(Ulozisko::citajJson($fv, []))) return $von;
            $start = microtime(true); $cas = self::$casVlny ?? self::CAS_VLNY;
            if (function_exists('set_time_limit')) @set_time_limit(120);
            do {
                $r = self::spusti(false);
                if (!in_array($r['stav'], ['hotova', 'bez-zmeny'], true)) return $von;   // čaká (rozpracovaná zmena), zaneprázdnené, chyba
                if ($r['stav'] === 'hotova') $von['bezala']++;
                if (empty($r['dalsia'])) return $von;
            } while (microtime(true) - $start < $cas);
            // ďalšie vlny čakajú: pokračuje sa pri ďalšom otvorení (len ak sa táto požiadavka naozaj pohla dopredu)
            $V = Ulozisko::citajJson($fv, []);
            $dalsia = self::dalsiaVlna(self::hotovaVlna($V));
            if ($von['bezala'] > 0 && $dalsia !== null && self::treba($V)) {
                $von['pokracuje'] = true;
                $von['krok'] = (int)array_search($dalsia, array_keys(self::vlny()), true) + 1;
            }
        } catch (Throwable $e) {
            Dennik::chyba($e);
        }
        return $von;
    }

    /** Spustí prípravu jednej vlny: najbližšej nad hotovou (web so schémou 1 začína vlnou 4). Keď sú všetky vlny hotové,
     *  prejde len stránky, ktoré niekto znova nahral zo staršieho balíka (bez oblasti). $rucne: majiteľ ťukol Skúsiť znova
     *  / Pripraviť znova (aj po vrátení; čaká na zámok; kroky prejdú všetky svoje stránky).
     *  Vráti ['stav' => hotova|bez-zmeny|caka|zaneprazdnene|chyba, 'chyba' => veta alebo null, 'zmenene', 'zle', 'zaloha',
     *  'vlna' => číslo vlny, 'dalsia' => bool (čaká ďalšia vlna)]. */
    public static function spusti(bool $rucne = false): array
    {
        if (!Zmena::zamkni($rucne)) return ['stav' => 'zaneprazdnene', 'chyba' => 'Práve sa ukladá iná zmena. Skúste to o chvíľu.'];
        try {
            if (is_file(Nastavenie::d('zurnal.json'))) return ['stav' => 'zaneprazdnene', 'chyba' => Zmena::VETA_POCKAJ];
            $fv = Nastavenie::d('data/verzia.json');
            $V0 = Ulozisko::citajJson($fv, []);
            // druhé zariadenie: kým čakalo na zámok, prípravu dokončilo prvé (správa o príprave sa neprepíše)
            if (!$rucne && !self::treba($V0)) return ['stav' => 'bez-zmeny', 'chyba' => null, 'zmenene' => [], 'zle' => [], 'zaloha' => null, 'dalsia' => false];
            // rozpracovaná zmena: príprava zvyšuje revíziu, rozpracovaná zmena by potom neprešla („Medzitým niekto zverejnil“)
            if (Zmena::koncept()) {
                if (!$rucne && ($V0['migracia']['stav'] ?? null) !== 'caka') {
                    $V0['migracia'] = array_merge(is_array($V0['migracia'] ?? null) ? $V0['migracia'] : [], ['stav' => 'caka', 'cas' => time()]);
                    Ulozisko::zapis($fv, Zmena::jsonUdajov($V0));   // revízia ostáva: rozpracovaná zmena platí ďalej
                }
                return ['stav' => 'caka', 'chyba' => Zmena::VETA_NAJPRV];
            }
            $DK0 = Zmena::sKonstantami(Zmena::zive());
            $povodne = $DK0;
            // vlna tohto behu: najbližšia nad hotovou. Web so všetkými vlnami: len stránky, ktoré niekto znova nahral zo
            // staršieho balíka (bez oblasti), a pri ručnom spustení stránky, ktoré sa predtým nepripravili
            $hotova = self::hotovaVlna($V0);
            $ciel = self::dalsiaVlna($hotova);
            $znova = $ciel === null;
            if ($znova) $ciel = self::verzia();
            $stareKroky = is_array($V0['migracia']['kroky'] ?? null) ? $V0['migracia']['kroky'] : [];
            // stránka, ktorá neprejde niektorým krokom, ostane celá bez zmeny (aj bez oblastí z ostatných krokov): beh sa
            // zopakuje bez nej, kým nepribudne ďalšia taká stránka (krok môže závisieť od údajov z inej stránky)
            $vynechat = [];
            for ($kolo = 0; $kolo < 5; $kolo++) {
                [$DK, $stranky, $kroky, $info, $zleVsetky] = self::beh($DK0, $vynechat, $ciel, $znova, $rucne, $stareKroky);
                $info['znova'] = $znova;
                $nove = array_values(array_filter($zleVsetky, fn($x) => !isset($vynechat[$x[0]])));
                if (!$nove) break;
                foreach ($nove as [$p, $d, $k]) $vynechat[$p] = [$k, $d];
            }
            $ciele = [];
            foreach ($stranky as $p => [$pov, $nov]) if ($nov !== $pov) $ciele['w:' . $p] = ['ciel' => Nastavenie::w($p), 'obsah' => $nov];
            $udaje = array_values(array_filter(Zmena::MENA, fn($m) => $DK[$m] !== $povodne[$m]));
            $V = $V0;
            $V['schema'] = 2;
            $V['migracia'] = ['verzia' => $ciel, 'stav' => 'hotova', 'cas' => time(), 'ucet' => (string)Pristup::ucet(), 'kroky' => $kroky];
            $dalsia = self::dalsiaVlna($ciel) !== null;
            foreach ($zleVsetky as [$p, $d]) Dennik::zapis('migracia-stranka', ['stranka' => $p, 'dovod' => $d]);
            if (!$ciele && !$udaje) {
                // na stránkach ani v údajoch nič: uloží sa len správa o príprave (bez záznamu v Histórii); rovnaká sa nezapíše
                $bez = fn($m) => is_array($m) ? array_diff_key($m, ['cas' => 1, 'ucet' => 1]) : $m;
                if ((int)($V0['schema'] ?? 1) === 2 && Pomocne::rovnake($bez($V0['migracia'] ?? null), $bez($V['migracia']))) return ['stav' => 'bez-zmeny', 'chyba' => null, 'zmenene' => [], 'zle' => $zleVsetky, 'zaloha' => null, 'vlna' => $ciel, 'dalsia' => $dalsia];
                Ulozisko::zapis($fv, Zmena::jsonUdajov($V));
                if ($zleVsetky) self::oznam($DK, $info, $zleVsetky, $ciel);
                return ['stav' => 'hotova', 'chyba' => null, 'zmenene' => [], 'zle' => $zleVsetky, 'zaloha' => null, 'vlna' => $ciel, 'dalsia' => $dalsia];
            }
            $V['revizia'] = (int)($V0['revizia'] ?? 0) + 1;
            foreach ($udaje as $m) $ciele['d:data/' . $m . '.json'] = ['ciel' => Nastavenie::d("data/$m.json"), 'obsah' => Zmena::jsonUdajov($DK[$m])];
            $ciele['d:data/verzia.json'] = ['ciel' => $fv, 'obsah' => Zmena::jsonUdajov($V)];
            // index hľadania: viditeľný text sa mení len výnimočne (letáky zo stránky Akcie na Akciovom letáku, riadok skrytej
            // akcie na Doprave); sitemap sa nemení (dátum stránky sa posunie až pri zverejnení zmeny)
            $citaj = fn(string $p) => isset($ciele['w:' . $p]) ? $ciele['w:' . $p]['obsah'] : (is_file(Nastavenie::w($p)) ? (string)file_get_contents(Nastavenie::w($p)) : '');
            if (($ix = Zmena::indexPoPriprave($DK, $citaj)) !== null) $ciele['w:assets/index.json'] = ['ciel' => Nastavenie::w('assets/index.json'), 'obsah' => $ix];
            $e = Zmena::zapisCiele($ciele, ['popis' => [self::popisVlny($ciel)], 'zmeny' => self::vety($DK, $info, $zleVsetky), 'druh' => 'migracia', 'vlna' => $ciel], $id);
            if ($e) { Dennik::zapis('migracia-zlyhala', ['dovod' => $e]); return ['stav' => 'chyba', 'chyba' => $e, 'zmenene' => [], 'zle' => $zleVsetky, 'zaloha' => null, 'vlna' => $ciel, 'dalsia' => false]; }
            Dennik::zapis('migracia', ['zaloha' => $id, 'vlna' => $ciel, 'stranok' => count(array_filter(array_keys($ciele), fn($k) => str_starts_with($k, 'w:') && str_ends_with($k, '.html'))), 'zle' => count($zleVsetky)]);
            self::oznam($DK, $info, $zleVsetky, $ciel);
            return ['stav' => 'hotova', 'chyba' => null, 'zmenene' => array_keys($ciele), 'zle' => $zleVsetky, 'zaloha' => $id, 'vlna' => $ciel, 'dalsia' => $dalsia];
        } finally {
            Zmena::odomkni();
        }
    }

    /** Meno záznamu Histórie: vlna 4 (prvá príprava, oprava 3) má meno bez dovetku, ďalšie vlny s menom vlny. */
    public static function popisVlny(int $vlna, bool $vratenie = false): string
    {
        $z = $vratenie ? self::POPIS_VRATENIE : self::POPIS;
        return $vlna <= 4 ? $z : $z . ': ' . (self::vlny()[$vlna] ?? "vlna $vlna");
    }

    /** Jeden beh krokov vĺn až po $ciel nad údajmi $DK (nič nezapisuje). Stránky z $vynechat (stránka => [krok, dôvod])
     *  sa vynechajú; v správe sú pri kroku, v ktorom zlyhali. Kroky vlny $ciel prejdú všetky svoje stránky. Kroky starších
     *  vĺn (a všetky kroky, keď sú všetky vlny hotové, $znova) len stránky, ktoré svoju oblasť nemajú alebo sa predtým
     *  nepripravili – rozhodne lacný test na značku oblasti; ostatné stránky ostávajú v zozname ok zo starej správy
     *  $stareKroky. Pri ručnom spustení ($rucne) prejdú všetky kroky všetky stránky. Vráti [údaje, stránky [pôvodný, nový
     *  text], správa krokov, info, zlyhané [[stránka, dôvod, krok], …]]. */
    private static function beh(array $DK, array $vynechat, int $ciel, bool $znova, bool $rucne, array $stareKroky): array
    {
        $stranky = [];   // cesta => [pôvodný text, nový text]
        $subory = [];    // cesta => text zo živého webu (null = chýba); každý súbor sa číta raz
        $citaj = function (string $p) use (&$subory, &$stranky): ?string {
            if (isset($stranky[$p])) return $stranky[$p][1];
            if (!array_key_exists($p, $subory)) { $f = Nastavenie::w($p); $subory[$p] = is_file($f) ? (string)file_get_contents($f) : null; }
            return $subory[$p];
        };
        $kroky = []; $info = ['stare' => [], 'nove' => [], 'skryte' => [], 'zlavy' => [], 'doprava' => [], 'doprava_skryte' => [], 'faza3' => [], 'letaky' => [], 'vety' => [], 'oznam' => [], 'zmenene' => []]; $zleVsetky = [];
        foreach (self::kroky($ciel) as $k) {
            $kid = $k->id();
            $cely = $rucne || (!$znova && self::vlnaKroku($kid) === $ciel);
            $stary = is_array($stareKroky[$kid] ?? null) ? $stareKroky[$kid] : [];
            $stareOk = array_flip(array_filter($stary['ok'] ?? [], 'is_string'));
            $r = ['ok' => [], 'zle' => [], 'chybajuce' => []];
            foreach ($k->stranky($DK) as $p) {
                if (isset($vynechat[$p])) {
                    if ($vynechat[$p][0] === $kid) { $r['zle'][] = ['stranka' => $p, 'dovod' => $vynechat[$p][1]]; $zleVsetky[] = [$p, $vynechat[$p][1], $kid]; }
                    continue;
                }
                $text = $citaj($p);
                // oblasť kroku už prevzala novšia oblasť (napr. novinky-lede vo vrchu stránky hlava-stranky z vlny 5): starší
                // krok nemá na stránke čo robiť (aj pri ručnom spustení; inak by vložil značky do novšej oblasti)
                $obl = self::oblastKroku($kid, $p);
                if ($obl !== null && $text !== null && !str_contains($text, "<!--s:$obl-->") && self::maOblast($text, $obl)) {
                    $r['ok'][] = $p;
                    continue;
                }
                // hotová stránka staršieho kroku: je v jeho zozname ok a svoju oblasť (alebo tú, ktorá ju prevzala) má
                if (!$cely && isset($stareOk[$p])) {
                    $obl = self::oblastKroku($kid, $p);
                    if ($obl === null ? true : ($text !== null && self::maOblast($text, $obl))) {
                        $r['ok'][] = $p;
                        foreach ($stary['chybajuce'] ?? [] as $x) if (is_array($x) && ($x['stranka'] ?? null) === $p) $r['chybajuce'][] = $x;
                        continue;
                    }
                }
                $zmena = null; $novy = null; $i = [];
                try {
                    [$novy, $zmena, $dovod, $i] = $k->stranka($p, $text, $DK);
                    if ($dovod === null && $novy !== null) {
                        $X = $DK;
                        if ($zmena) $zmena($X);
                        $dovod = self::overStranku($p, $i['porovnaj'] ?? $text, $novy, $X, self::oblastiStranky($p), $DK);
                    }
                } catch (Throwable $e) {
                    Dennik::chyba($e);
                    $dovod = 'chyba pri príprave: ' . $e->getMessage(); $i = [];
                }
                if ($dovod !== null) { $r['zle'][] = ['stranka' => $p, 'dovod' => $dovod]; $zleVsetky[] = [$p, $dovod, $kid]; continue; }
                if ($zmena) $zmena($DK);
                if ($novy !== null) $stranky[$p] = [$stranky[$p][0] ?? $text, $novy];
                $r['ok'][] = $p;
                foreach ($i['chybajuce'] ?? [] as $s) $r['chybajuce'][] = ['stranka' => $p, 'subor' => $s];
                foreach (['stare', 'nove', 'skryte', 'zlavy', 'doprava'] as $kl) if (!empty($i[$kl]) && $novy !== null) $info[$kl][] = $p;
                if ($novy !== null) foreach ($i['doprava_skryte'] ?? [] as $x) $info['doprava_skryte'][] = $x;
                if ($novy !== null && !empty($i['faza3'])) $info['faza3'][$i['faza3']][] = $p;
                if ($novy !== null) foreach ($i['letaky'] ?? [] as $x) $info['letaky'][] = $x;
                if ($novy !== null) $info['zmenene'][] = $p;
                // kroky novších vĺn: vlastná veta do Histórie ('veta') a do oznamu na Domove ('oznam'); raz za krok
                if (($novy !== null || $zmena) && is_string($i['veta'] ?? null) && !in_array($i['veta'], $info['vety'], true)) $info['vety'][] = $i['veta'];
                if (($novy !== null || $zmena) && is_string($i['oznam'] ?? null) && !in_array($i['oznam'], $info['oznam'], true)) $info['oznam'][] = $i['oznam'];
            }
            if (!$r['chybajuce']) unset($r['chybajuce']);
            $kroky[$kid] = $r;
        }
        return [$DK, $stranky, $kroky, $info, $zleVsetky];
    }

    /** Oblasti, ktoré má stránka mať po príprave: oblasti.json z balíka, pri akcii, novinke a stránke katalógu pridanej
     *  v správe jej kostra. */
    private static function oblastiStranky(string $p): ?array
    {
        $ocak = Ulozisko::citajJson(Nastavenie::w('sprava/kostry/oblasti.json'), []);
        if (isset($ocak[$p])) return $ocak[$p];
        // akcia, novinka a stránka katalógu pridaná v správe (oprava 4, etapa 4b): oblasti jej kostry
        return Zmena::zKostry($p) && (!Vykreslenie::je_kat_podstranka($p) || is_file(Nastavenie::w('sprava/kostry/katalog.html'))) ? array_column(Vykreslenie::oblasti_v(Zmena::kostra($p)), 0) : null;
    }

    /** Kontroly pripravenej stránky (všetky musia prejsť, inak stránka ostane, ako bola): značky v pároch, očakávané
     *  oblasti ($ocak, null = nekontroluje sa), stránka = vykreslenie z nových údajov a bez značiek rovnaká ako $porovnaj
     *  (pôvodná stránka; pri skrytej novinke pôvodná bez starého obsahu). S $DKpred (údaje pred touto stránkou) sa
     *  z vykreslenia z nových údajov overujú len pridané oblasti a ostatné oblasti stránky sa nesmú zmenou údajov zmeniť:
     *  stránka nahratá zo staršieho balíka (iné hodiny, starý telefón v oblastiach) sa tak pripraví tiež, len o značky,
     *  a zvyšok opraví „Vrátiť na web moje zmeny“. Pridaná oblasť bez údajov (Vykreslenie: ChybajuUdaje) neprejde: krok
     *  ju smie obaliť len spolu s údajmi. Vráti null alebo dôvod. */
    public static function overStranku(string $p, string $porovnaj, string $novy, array $DK, ?array $ocak, ?array $DKpred = null): ?string
    {
        if (substr_count($novy, '<!--s:') !== substr_count($novy, '<!--/s:')) return 'kontrola: značky oblastí nie sú v pároch';
        if (preg_match('/<!--[bv]:/', $novy)) return 'kontrola: stránka obsahuje značky správy';
        $obl = Vykreslenie::oblasti_v($novy);
        $ids = array_column($obl, 0);
        if (count($ids) !== substr_count($novy, '<!--s:')) return 'kontrola: značky oblastí sú vnorené alebo poškodené';
        if ($ocak !== null && $ids !== self::ocakavane($ocak, $novy, $p)) return 'kontrola: oblasti ' . implode(', ', $ids) . ' namiesto ' . implode(', ', self::ocakavane($ocak, $novy, $p));
        $ine = [];
        $povodne = array_column(Vykreslenie::oblasti_v($porovnaj), 0);
        foreach ($obl as [$id, $obsah]) {
            if ($DKpred !== null && in_array($id, $povodne, true)) {
                $a = Vykreslenie::vykresli_alebo_nic($id, $p, $DKpred); $b = Vykreslenie::vykresli_alebo_nic($id, $p, $DK);
                if (($a === null) !== ($b === null) || ($a !== null && Pomocne::bezCr($a) !== Pomocne::bezCr($b))) $ine[] = $id;
            } else {
                $v = Vykreslenie::vykresli_alebo_nic($id, $p, $DK);
                if ($v === null) return "kontrola: oblasť $id nemá údaje";
                if (Pomocne::bezCr($obsah) !== Pomocne::bezCr($v)) $ine[] = $id;
            }
        }
        if ($ine || ($DKpred === null && Vykreslenie::prepis($novy, $p, $DK) !== $novy)) return 'kontrola: stránka sa líši od vykreslenia z údajov (oblasti ' . implode(', ', $ine) . ')';
        if (Vykreslenie::bez_znaciek($novy) !== Vykreslenie::bez_znaciek($porovnaj)) return 'kontrola: text stránky mimo značiek by sa zmenil';
        return null;
    }

    private static function nazov(array $D, string $p): string
    {
        foreach ($D['novinky']['novinky'] as $n) if ($n['stranka'] === $p) return $n['nazov'];
        return $p;
    }

    /** Meno stránky pre majiteľa: „Novinka Dekoračné kamene“, „Stránka Úvod“. */
    private static function meno(array $D, string $p): string
    {
        if (Vykreslenie::novinka($D, $p)) return 'Novinka ' . self::nazov($D, $p);
        $D['k'] = $D['k'] ?? ['nazvy' => []];
        return 'Stránka ' . Kontrola::nazovStranky($p, $D);
    }

    /** Vety pre Históriu. */
    private static function vety(array $D, array $info, array $zle): array
    {
        $v = [];
        if (!empty($info['znova'])) {
            $zmenene = self::zmeneneStranky($info);
            if ($zmenene) $v[] = 'Stránky nahraté zo staršej verzie webu sú znova pripravené: ' . implode('; ', array_map(fn($p) => self::meno($D, $p), $zmenene));
            foreach ($info['vety'] ?? [] as $veta) $v[] = $veta;
            foreach ($zle as [$p]) $v[] = self::meno($D, $p) . ' ostala bez zmeny (príprava sa nepodarila)';
            return $v;
        }
        $mena = fn(array $str) => implode('; ', array_map(fn($p) => self::nazov($D, $p), $str));   // názvy majú aj čiarky
        $vid = array_values(array_diff($info['stare'], $info['skryte']));
        if ($vid) $v[] = 'Staré novinky sa dajú upravovať celé: ' . $mena($vid);
        if ($info['nove']) $v[] = 'Novinky pridané v správe majú miesto na ďalší obsah: ' . $mena($info['nove']);
        foreach ($info['skryte'] as $p) $v[] = 'Zo skrytej novinky ' . self::nazov($D, $p) . ' zmizol starý obsah';
        if ($info['zlavy']) $v[] = 'Zľavy so zákazníckou kartou na úvode a v O nás sa dajú upravovať (Domov → Ďalšie stránky)';
        if ($info['doprava']) $v[] = 'Doprava pri akciách na stránke Doprava sa dá upravovať (Domov → Ďalšie stránky)';
        if ($info['doprava_skryte']) $v[] = 'Z dopravy pri akciách zmizli skryté akcie: ' . implode('; ', $info['doprava_skryte']);
        foreach (self::VETY_FAZY3 as $k => $veta) if (!empty($info['faza3'][$k])) $v[] = $veta;
        if ($info['letaky']) $v[] = 'Na stránke Akciový leták sú aj letáky zo stránky Akcie: ' . implode('; ', $info['letaky']);
        foreach ($info['vety'] ?? [] as $veta) $v[] = $veta;
        foreach ($zle as [$p]) $v[] = self::meno($D, $p) . ' ostala bez zmeny (príprava sa nepodarila)';
        return $v;
    }

    /** Vety Histórie a oznamu pre kroky fázy 2e až 2g (info faza3 => krok). */
    const VETY_FAZY3 = ['kat-lede' => 'Úvodné vety kategórií katalógu sa dajú upravovať (Domov → Katalóg)',
                        'novinky-lede' => 'Veta pod nadpisom Novinky na úvode a na stránke Novinky sa dá upravovať (Domov → Ďalšie stránky)',
                        'letak-casti' => 'Staršie letáky a reklama na stránke Akciový leták sa dajú upravovať (Domov → Ďalšie stránky)',
                        'kat-obr' => 'Leták Schiedel v katalógu sa dá odstrániť alebo nahradiť (Domov → Ďalšie stránky)',
                        'kontakt-platby' => 'Spôsoby platby na stránke Kontakt sa dajú upravovať (Domov → Telefón a adresa)',
                        'meta' => 'To, ako stránky ukáže Google, sa dá upraviť pri každej stránke (Viac → Ako stránky ukáže Google)'];
    const OZNAM_FAZY3 = ['kat-lede' => 'úvodné vety v katalógu', 'novinky-lede' => 'veta pod nadpisom Novinky', 'letak-casti' => 'staršie letáky a reklama',
                         'kat-obr' => 'leták Schiedel v katalógu', 'kontakt-platby' => 'spôsoby platby', 'meta' => 'ako stránky ukáže Google (Viac)'];

    private static function zmeneneStranky(array $info): array
    {
        $p = array_merge($info['stare'], $info['nove'], $info['zlavy'], $info['doprava']);
        foreach ($info['faza3'] ?? [] as $str) $p = array_merge($p, $str);
        return array_values(array_unique(array_merge($p, $info['zmenene'] ?? [])));   // aj stránky krokov novších vĺn
    }

    /** Oznam na Domove (raz, na najbližšej obrazovke). Vety ďalšej vlny sa k oznamu, ktorý majiteľ ešte nevidel,
     *  pridajú (Zmena::oznamMigracie) – po prvom prihlásení s novou správou je to jeden oznam za všetky vlny. */
    private static function oznam(array $D, array $info, array $zle, int $vlna = 4): void
    {
        $vety = [];
        if (!empty($info['znova'])) {
            $zmenene = self::zmeneneStranky($info);
            if ($zmenene) $vety[] = 'Niekto nahral na web stránky zo staršej verzie. Správa ich znova pripravila na úpravy: ' . implode('; ', array_map(fn($p) => Kontrola::nazovStranky($p, $D + ['k' => ['nazvy' => []]]), $zmenene)) . '. Na webe sa nič nezmenilo.';
            if ($zle) $vety[] = 'Bez zmeny ostali: ' . implode('; ', array_map(fn($x) => Kontrola::nazovStranky($x[0], $D + ['k' => ['nazvy' => []]]), $zle)) . '. Podrobnosti sú vo Viac → Skontrolovať server.';
            if ($vety) Zmena::oznamMigracie($zle ? 'var' : 'ok', $vety);
            return;
        }
        $vid = array_values(array_diff($info['stare'], $info['skryte']));
        if ($vid) {
            $pr = in_array('novinky/dekoracne-kamene.html', $vid, true) ? 'novinky/dekoracne-kamene.html' : $vid[0];
            $vety[] = 'Správa je aktualizovaná. Staré novinky (napríklad ' . self::nazov($D, $pr) . ') teraz zmeníte celé: Domov → Novinky → novinka → Obsah stránky.';
        } else $vety[] = 'Správa je aktualizovaná.';
        // fáza 2: zľavy, doprava pri akciách a časté otázky
        $aj = [];
        if ($info['zlavy']) $aj[] = 'zľavy so zákazníckou kartou';
        if ($info['doprava']) $aj[] = 'dopravu pri akciách';
        if ($aj) $vety[] = 'Teraz zmeníte aj ' . implode(', ', $aj) . ' a časté otázky (Domov → Ďalšie stránky).';
        $aj3 = [];
        foreach (self::OZNAM_FAZY3 as $k => $co) if (!empty($info['faza3'][$k])) $aj3[] = $co;
        if ($aj3) $vety[] = 'Nové v správe: ' . implode(', ', $aj3) . '.';
        foreach ($info['oznam'] ?? [] as $veta) $vety[] = $veta;
        foreach ($info['skryte'] as $p) $vety[] = 'Zo skrytej novinky ' . self::nazov($D, $p) . ' zmizol starý obsah. Zákazníci ju aj tak nevideli v zozname noviniek.';
        if ($info['doprava_skryte']) $vety[] = 'Na stránke Doprava už nie sú podmienky skrytých akcií: ' . implode('; ', $info['doprava_skryte']) . '.';
        if ($info['letaky']) $vety[] = 'Na stránke Akciový leták sú teraz aj staršie letáky zo stránky Akcie (' . count($info['letaky']) . '). Vypnete ich v Ďalších stránkach (Staršie letáky).';
        $vety[] = $info['skryte'] || $info['doprava_skryte'] || $info['letaky'] ? self::ZAVER[1] : self::ZAVER[0];
        $zn = array_values(array_filter($zle, fn($x) => Vykreslenie::novinka($D, $x[0]) !== null));
        $zi = array_values(array_filter($zle, fn($x) => Vykreslenie::novinka($D, $x[0]) === null));
        if ($zn) $vety[] = 'Bez zmeny ' . (count($zn) === 1 ? 'ostala novinka ' : 'ostali novinky ') . implode('; ', array_map(fn($x) => self::nazov($D, $x[0]), $zn)) . '. Podrobnosti sú vo Viac → Skontrolovať server.';
        if ($zi) $vety[] = 'Bez zmeny ' . (count($zi) === 1 ? 'ostala stránka ' : 'ostali stránky ') . implode('; ', array_map(fn($x) => Kontrola::nazovStranky($x[0], $D + ['k' => ['nazvy' => []]]), $zi)) . '. Podrobnosti sú vo Viac → Skontrolovať server.';
        Zmena::oznamMigracie($zle ? 'var' : 'ok', $vety);
    }

    /** Záverečná veta oznamu: bez viditeľnej zmeny na webe, alebo s ňou. V spojenom ozname viacerých vĺn je raz, na konci
     *  viet o tom, čo je nové (Zmena::oznamMigracie). */
    const ZAVER = ['Na webe sa nič nezmenilo.', 'Inak sa na webe nič nezmenilo.'];

    // ---------- vrátenie ----------
    /** Čo krok pripravuje a či jeho údaje v údajoch sú: krok => [čo (veta o vrátení, kontrola servera), fn(array $D): bool]. */
    private static function popisKrokov(): array
    {
        $p = ['novinky-obsah' => ['staré novinky', fn($D) => (bool)array_filter($D['novinky']['novinky'] ?? [], fn($n) => array_key_exists('bloky', $n))],
              'zlavy-fakty' => ['zľavy na úvode a v O nás', fn($D) => (bool)Vykreslenie::zlavy($D)],
              'doprava-akcie' => ['doprava pri akciách', fn($D) => is_array($D['texty']['doprava_akcie'] ?? null)],
              'kat-lede' => ['vety v katalógu', fn($D) => is_array($D['texty']['katalog_lede'] ?? null)],
              'novinky-lede' => ['veta pod nadpisom Novinky', fn($D) => array_key_exists('novinky_lede', $D['texty'] ?? [])],
              'letak-casti' => ['staršie letáky', fn($D) => (bool)Vykreslenie::cast($D, 'letak.html', 'letak-stare')],
              'kat-obr' => ['leták Schiedel', fn($D) => (bool)Vykreslenie::cast($D, 'katalog/kominove-systemy.html', 'kat-obr-571')],
              'kontakt-platby' => ['spôsoby platby', fn($D) => is_array($D['firma']['platby'] ?? null)],
              'meta' => ['názvy a popisy stránok pre Google', fn($D) => is_array($D['texty']['stranky'] ?? null)],
              'hlava-stranky' => ['nadpis a veľká fotka hore na hlavných stránkach', fn($D) => (bool)array_filter(is_array($D['texty']['stranky'] ?? null) ? $D['texty']['stranky'] : [], fn($s) => is_array($s['hlava'] ?? null))],
              'galeria-albumy' => ['staré albumy výstav v Galérii', fn($D) => !empty($D['galeria']['dalsie_albumy'])],
              'grafika-polozky' => ['obrázky Zavolajte nám, Napíšte nám a hodín na Kontakte', fn($D) => KrokGrafikaPolozky::maAlbum($D)],
              'uvod-sluzby' => ['karty služieb na úvode', fn($D) => is_array($D['texty']['uvod_sluzby'] ?? null)],
              'sluzby-doprava' => ['Vlastná doprava na Službách', fn($D) => is_array($D['texty']['sluzby_doprava'] ?? null)],
              'fotky-stranok' => ['fotky na Kontakte, v O nás a na Doprave', fn($D) => is_array($D['texty']['foto_stranok'] ?? null)],
              'katalog' => ['katalóg výrobkov', fn($D) => (bool)array_filter(Vykreslenie::katalog($D)['stranky'] ?? [], fn($s) => is_array($s['bloky'] ?? null))],
              'katalog-dlazdice' => ['dlaždice kategórií na úvode', fn($D) => Vykreslenie::katalog($D) !== null],
              'uvod-znacky' => ['pás značiek na úvode', fn($D) => is_array(Vykreslenie::katalog($D)['uvod']['znacky_pas'] ?? null)],
              'pata-katalog' => ['stĺpec Katalóg v päte', fn($D) => Vykreslenie::katalog($D) !== null]];
        foreach (self::$testoveVlny as $x) foreach ($x['popis'] ?? [] as $k => $v) $p[$k] = $v;
        return $p;
    }

    /** Čo sa z údajov $D ešte (alebo znova) nedá upravovať: zoznam podľa krokov, ktorých údaje chýbajú. */
    private static function nedaSa(array $D, ?int $doVlny = null): array
    {
        $co = [];
        foreach (self::popisKrokov() as $k => [$nazov, $ma]) {
            if ($doVlny !== null && self::vlnaKroku($k) > $doVlny) continue;
            try { if (!$ma($D)) $co[] = $nazov; } catch (Throwable $e) { $co[] = $nazov; }
        }
        return $co;
    }

    /** Záznamy príprav v Histórii, ktoré ešte platia (nie sú vrátené), najnovší prvý: [['id', 'vlna', 'cas'], …]. */
    public static function platnePripravy(?array $z = null): array
    {
        $z ??= Zmena::zalohy();
        $vratene = [];
        foreach ($z as $m) if (($m['druh'] ?? '') === 'migracia-vratenie' && is_string($m['vracia'] ?? null)) $vratene[$m['vracia']] = true;
        $von = [];
        foreach ($z as $m) if (($m['druh'] ?? '') === 'migracia' && !isset($vratene[$m['id']])) $von[] = ['id' => $m['id'], 'vlna' => (int)($m['vlna'] ?? 4), 'cas' => (int)$m['cas']];
        return $von;
    }

    /** Prečo sa záznam prípravy na mieste $i zoznamu $z (najnovší prvý) nedá vrátiť podľa záznamov nad ním (null = dá sa).
     *  Nad ním smú byť len novšie prípravy, ktoré sú už vrátené, a ich vrátenia (reťazové vrátenie: vlna 7, potom 6, potom
     *  5). Zverejnenie majiteľa vrátenie zastaví (VETA_NEDA povie prečo) – okrem zverejnenia, ktoré majiteľ potom celé
     *  vrátil tlačidlom Vrátiť (záznam s poľom vracia: web je v stave pred vráteným zverejnením, všetko medzi nimi je preč). */
    private static function prekazka(array $z, int $i): ?string
    {
        $vratene = [];   // id príprav, ktoré vracia niektorý novší záznam
        foreach ($z as $m) if (($m['druh'] ?? '') === 'migracia-vratenie' && is_string($m['vracia'] ?? null)) $vratene[$m['vracia']] = true;
        for ($j = 0; $j < $i; $j++) if (($z[$j]['druh'] ?? '') === 'migracia' && !isset($vratene[$z[$j]['id']]))
            return 'Najprv treba vrátiť novšiu prípravu (' . self::popisVlny((int)($z[$j]['vlna'] ?? 4)) . ', ' . Ui::datumCas((int)$z[$j]['cas']) . ').';
        $po = null;      // id zverejnenia majiteľa, po ktoré sú záznamy vrátené
        for ($j = 0; $j < $i; $j++) {
            $m = $z[$j]; $druh = $m['druh'] ?? null;
            if ($po !== null) { if ($m['id'] === $po) $po = null; continue; }
            if ($druh === 'migracia' || $druh === 'migracia-vratenie') continue;
            if (is_string($m['vracia'] ?? null) && $m['vracia'] !== $m['id']) { $po = $m['vracia']; continue; }
            return self::VETA_NEDA;
        }
        return $po !== null ? self::VETA_NEDA : null;
    }

    /** Je veta dôvodom, prečo prípravu nejde vrátiť (upozornenie, nie chyba zápisu)? */
    public static function jeVetaNeda(?string $e): bool
    {
        return $e !== null && ($e === self::VETA_NEDA || str_starts_with($e, 'Najprv treba vrátiť novšiu prípravu'));
    }

    /** Vrátiť späť na zázname prípravy. Dá sa, keď nič nečaká, nad záznamom sú v Histórii len novšie prípravy, ktoré sú už
     *  vrátené (reťazové vrátenie: najprv najnovšia vlna, potom staršia), a žiadny súbor prípravy sa odvtedy nezmenil
     *  (vrátenie novšej vlny nechalo súbory presne v stave po tejto vlne). Stránky a údaje sa vrátia zo zálohy (vlastný
     *  záznam Histórie), verzia prípravy a schéma budú ako pred touto vlnou a príprava sa sama znova nespustí (stav
     *  vratena; Pripraviť znova v Skontrolovať server). */
    public static function vratit(string $id): ?string
    {
        if (!Zmena::zamkni(true)) return 'Práve sa ukladá iná zmena. Skúste to o chvíľu.';
        try {
            if (Zmena::koncept()) return Zmena::VETA_NAJPRV;
            if (is_file(Nastavenie::d('zurnal.json'))) return Zmena::VETA_POCKAJ;
            $z = Zmena::zalohy();
            $i = null;
            foreach ($z as $j => $m) if ($m['id'] === $id) { $i = $j; break; }
            if ($i === null || ($z[$i]['druh'] ?? '') !== 'migracia') return self::VETA_NEDA;
            foreach ($z as $m) if (($m['druh'] ?? '') === 'migracia-vratenie' && ($m['vracia'] ?? null) === $id) return self::VETA_NEDA;   // už vrátená
            if (($e = self::prekazka($z, $i)) !== null) return $e;
            $man = $z[$i]; $vlna = (int)($man['vlna'] ?? 4);
            $ciele = [];
            foreach ($man['subory'] as $kl => $s) {
                $ciel = Zmena::cielZKluca((string)$kl);
                if ($ciel === null || !is_file($ciel) || !empty($s['novy'])) return self::VETA_NEDA;
                // verzia.json sa nevracia, zapíše sa nová (revízia + 1). Jej odtlačok sa neporovnáva: po vrátení novšej vlny
                // alebo po vlne, ktorá nič nezmenila (zapíše len správu o príprave), je už iná; stráži ju poradie záznamov
                // Histórie vyššie (každé zverejnenie je záznam) a číslo hotovej vlny nižšie
                if ($kl === 'd:data/verzia.json') continue;
                if (hash_file('sha256', $ciel) !== $s['po']) return self::VETA_NEDA;
                $zal = Zmena::suborZalohy($id, (string)$kl);
                $obsah = $zal !== null ? file_get_contents($zal) : false;
                if (!is_string($obsah) || hash('sha256', $obsah) !== $s['pred']) return self::VETA_NEDA;
                $ciele[$kl] = ['ciel' => $ciel, 'obsah' => $obsah];
            }
            $fv = Nastavenie::d('data/verzia.json');
            $V = Ulozisko::citajJson($fv, []);
            // vlna musí byť na webe hotová (po vrátení novších vĺn je najvyššia; vlna nad ňou bez záznamu nič nezmenila)
            if (self::hotovaVlna($V) < $vlna) return self::VETA_NEDA;
            $V['revizia'] = (int)($V['revizia'] ?? 0) + 1;
            // schéma, verzia prípravy a správa krokov ako pred touto vlnou: po vrátení novšej vlny ostávajú staršie pripravené
            $zalV = Zmena::suborZalohy($id, 'd:data/verzia.json');
            $predV = $zalV !== null ? json_decode((string)file_get_contents($zalV), true) : null;
            $predM = is_array($predV) && is_array($predV['migracia'] ?? null) ? $predV['migracia'] : [];
            $V['schema'] = (int)(is_array($predV) ? ($predV['schema'] ?? 1) : 1);
            $V['migracia'] = array_merge($predM, ['stav' => 'vratena', 'cas' => time(), 'ucet' => (string)Pristup::ucet()]);
            $ciele['d:data/verzia.json'] = ['ciel' => $fv, 'obsah' => Zmena::jsonUdajov($V)];
            // veta: čo sa po vrátení znova nedá upravovať (kroky, ktorých údaje teraz sú a po vrátení nebudú)
            $teraz = Zmena::zive(); $po = $teraz;
            foreach (Zmena::MENA as $mm) if (isset($ciele["d:data/$mm.json"])) { $d = json_decode($ciele["d:data/$mm.json"]['obsah'], true); if (is_array($d)) $po[$mm] = $d; }
            $co = array_values(array_diff(self::nedaSa($po), self::nedaSa($teraz)));
            $veta = ($co ? 'Znova sa nedajú upravovať: ' . implode(', ', $co) . '. ' : '') . 'Stránky sú ako pred prípravou';
            $e = Zmena::zapisCiele($ciele, ['popis' => [self::popisVlny($vlna, true)], 'zmeny' => [$veta], 'druh' => 'migracia-vratenie', 'vlna' => $vlna, 'vracia' => $id], $nove);
            if ($e) return $e;
            Dennik::zapis('migracia-vratena', ['zaloha' => $id, 'nova' => $nove, 'vlna' => $vlna]);
            return null;
        } finally {
            Zmena::odomkni();
        }
    }

    /** Prvá vlna opravy 4 (vlny 5 až 7: vrch stránok a galéria, katalóg, úvod a spoločné časti). */
    const VLNA_OPRAVY_4 = 5;

    /** Koľko príprav opravy 4 (vlny od VLNA_OPRAVY_4) ešte platí – toľko ich vráti tlačidlo „Vrátiť prípravu opravy 4“. */
    public static function pripravOpravy4(): int
    {
        return count(array_filter(self::platnePripravy(), fn($x) => $x['vlna'] >= self::VLNA_OPRAVY_4));
    }

    /** „Vrátiť prípravu opravy 4“ (Technické záznamy): vráti vlny od najnovšej po vlnu VLNA_OPRAVY_4, každú ako vlastný
     *  záznam Histórie, a zastaví sa pri prvej, ktorá sa vrátiť nedá. Vráti [počet vrátených, dôvod zastavenia alebo null]. */
    public static function vratitOpravu4(): array
    {
        $n = 0;
        for ($kolo = 0; $kolo < 20; $kolo++) {
            $pl = array_values(array_filter(self::platnePripravy(), fn($x) => $x['vlna'] >= self::VLNA_OPRAVY_4));
            if (!$pl) return [$n, null];
            $e = self::vratit($pl[0]['id']);   // najnovšia platná
            if ($e !== null) return [$n, $e];
            $n++;
        }
        return [$n, null];
    }

    /** Polia údajov, ktoré pridáva príprava hlbšie v existujúcich objektoch (cesta kľúčov, '*' = každý kľúč): pri vrátení
     *  staršej zálohy sa doplnia z terajších údajov na najhlbšom novom kľúči. Záloha spred vlny 5, ktorá už má
     *  texty.stranky[stránka] (texty pre Google z vlny 4), by sa inak vrátila bez vrchu stránky. Vlny 5 až 7 sem pridajú
     *  svoje polia (texty.stranky.*.hlava, …). */
    const DOPLN = [['texty', 'stranky', '*', 'hlava'], ['texty', 'uvod_sluzby'], ['texty', 'sluzby_doprava'], ['texty', 'foto_stranok', '*'], ['galeria', 'dalsie_albumy']];

    /** Doplní do $stare hodnotu na ceste $cesta z $teraz, ak v $stare chýba a teraz je ('*' = každý kľúč, ktorý je teraz).
     *  Chýbajúce medzistupne sa vytvoria len vtedy, keď je čo doplniť. */
    public static function doplnCestu(&$stare, $teraz, array $cesta, callable $z): void
    {
        if (!is_array($teraz)) return;
        $k = array_shift($cesta);
        foreach ($k === '*' ? array_keys($teraz) : [$k] as $kl) {
            if (!array_key_exists($kl, $teraz)) continue;
            if (!$cesta) { if (!is_array($stare)) $stare = []; if (!array_key_exists($kl, $stare)) $stare[$kl] = $z($teraz[$kl]); continue; }
            if (!is_array($teraz[$kl])) continue;
            $pod = is_array($stare) && array_key_exists($kl, $stare) ? $stare[$kl] : null;
            if ($pod !== null && !is_array($pod)) continue;   // v zálohe je tam iná hodnota: nič sa neprepisuje
            $nove = $pod;
            self::doplnCestu($nove, $teraz[$kl], $cesta, $z);
            if ($nove !== $pod && is_array($nove)) { if (!is_array($stare)) $stare = []; $stare[$kl] = $nove; }
        }
    }

    /** Vrátenie staršej zálohy (spred prípravy): položky bez polí schémy 2 dostanú tieto polia z terajších údajov, inak
     *  by oblasť novinka-obsah vykreslila prázdny obsah a pôvodný obsah novinky by zmizol z webu. */
    public static function doplnStare(array &$stare, array $teraz): void
    {
        // doplnené texty sú z terajších údajov, a teda s terajším kontaktom (telefón, e-mail, adresa). Vrátenie dá na celý
        // web kontakt zo zálohy (Kontakt::nahrad vo všetkých súboroch), preto ho dostanú aj tieto texty. Inak by sa stránka
        // líšila od údajov (napríklad popis stránky 404 s telefónom zmeneným staršou správou pred prípravou) a ďalšie
        // zverejnenie by na ňu vrátilo terajší telefón.
        $z = self::kontaktZalohy($stare, $teraz);
        // fáza 2: zľavy so zákazníckou kartou (oblasť karta-zlavy) a doprava pri akciách (oblasť doprava-akcie)
        if (is_array($stare['cennik'] ?? null) && !array_key_exists('zlavy', $stare['cennik']) && array_key_exists('zlavy', $teraz['cennik'] ?? [])) $stare['cennik']['zlavy'] = $z($teraz['cennik']['zlavy']);
        if (is_array($stare['texty'] ?? null) && !array_key_exists('doprava_akcie', $stare['texty']) && array_key_exists('doprava_akcie', $teraz['texty'] ?? [])) $stare['texty']['doprava_akcie'] = $z($teraz['texty']['doprava_akcie']);
        // fáza 2e až 2g: vety v katalógu a pri novinkách, texty pre Google stránok, spôsoby platby, časti stránok (stranky.json)
        foreach (['katalog_lede', 'uvod_novinky_lede', 'novinky_lede', 'stranky'] as $k)
            if (is_array($stare['texty'] ?? null) && !array_key_exists($k, $stare['texty']) && array_key_exists($k, $teraz['texty'] ?? [])) $stare['texty'][$k] = $z($teraz['texty'][$k]);
        foreach (['katalog_lede', 'stranky'] as $k)   // stránka pripravená po zálohe (napr. znova nahratá) dostane svoje údaje
            if (is_array($stare['texty'][$k] ?? null) && is_array($teraz['texty'][$k] ?? null)) $stare['texty'][$k] += $z($teraz['texty'][$k]);
        if (is_array($stare['firma'] ?? null) && !array_key_exists('platby', $stare['firma']) && array_key_exists('platby', $teraz['firma'] ?? [])) $stare['firma']['platby'] = $z($teraz['firma']['platby']);
        if (is_array($teraz['stranky'] ?? null)) {
            if (!is_array($stare['stranky'] ?? null)) $stare['stranky'] = [];
            foreach ($teraz['stranky'] as $p => $casti) if (is_array($casti)) foreach ($casti as $o => $c) if (!isset($stare['stranky'][$p][$o])) $stare['stranky'][$p][$o] = $z($c);
        }
        // novšie vlny: polia vnorené hlbšie v existujúcich objektoch (DOPLN), na najhlbšom novom kľúči
        $cesty = self::DOPLN;
        foreach (self::$testoveVlny as $x) foreach ($x['dopln'] ?? [] as $c) $cesty[] = $c;
        foreach ($cesty as $c) if (is_array($c) && $c) self::doplnCestu($stare, $teraz, array_values($c), $z);
        // vlna 5: staré albumy výstav (zdroj stary-web) a album na-webe – záloha spred vlny ich nemá, oblasť galeria-albumy
        // by inak vyprázdnila staré albumy (nikdy sa nepridá album, ktorý v zálohe už je)
        if (is_array($stare['galeria']['albumy'] ?? null) && is_array($teraz['galeria']['albumy'] ?? null)) {
            $ids = array_column($stare['galeria']['albumy'], 'id');
            foreach ($teraz['galeria']['albumy'] as $a)
                if (is_array($a) && (($a['zdroj'] ?? '') === 'stary-web' || ($a['id'] ?? '') === 'na-webe') && !in_array($a['id'] ?? null, $ids, true)) $stare['galeria']['albumy'][] = $z($a);
        }
        // vlna 6: katalóg výrobkov – záloha spred vlny má katalog.json prázdny ({}), záloha z času, keď sa niektorá stránka
        // katalógu ešte nepripravila, ju má bez obsahu: doplní sa celý katalóg, a stránkam bez obsahu ich obsah (podľa id)
        self::doplnKatalog($stare, $teraz, $z);
        $nove = [];
        foreach ($teraz['novinky']['novinky'] ?? [] as $n) $nove[$n['id']] = $n;
        foreach ($stare['novinky']['novinky'] as &$n) {
            $t = $nove[$n['id'] ?? ''] ?? null;
            if (!$t || array_key_exists('bloky', $n) || !array_key_exists('bloky', $t)) continue;
            $n['bloky'] = $z($t['bloky']);
            if (is_array($n['karta'] ?? null) && array_key_exists('auto', $t['karta'] ?? []) && !array_key_exists('auto', $n['karta'])) $n['karta']['auto'] = $t['karta']['auto'];
            if (is_array($n['seo'] ?? null) && array_key_exists('rucne', $t['seo'] ?? []) && !array_key_exists('rucne', $n['seo'])) $n['seo']['rucne'] = $t['seo']['rucne'];
            if (array_key_exists('asistent', $t) && !array_key_exists('asistent', $n)) $n['asistent'] = $z($t['asistent']);
        }
        unset($n);
    }

    /** Katalóg pri vrátení staršej zálohy (doplnStare): kľúče, ktoré záloha nemá, z terajších údajov; stránka v zálohe bez
     *  obsahu (nepripravená) dostane obsah terajšej stránky s tým istým id. Nič, čo záloha má, sa neprepíše. */
    public static function doplnKatalog(array &$stare, array $teraz, callable $z): void
    {
        $T = $teraz['katalog'] ?? null;
        if (!is_array($T) || !is_array($T['stranky'] ?? null)) return;
        if (!is_array($stare['katalog'] ?? null)) $stare['katalog'] = [];
        $S = &$stare['katalog'];
        foreach ($T as $k => $v) if (!array_key_exists($k, $S)) $S[$k] = $z($v);
        if (is_array($S['uvod'] ?? null) && is_array($T['uvod'] ?? null)) foreach ($T['uvod'] as $k => $v) if (!array_key_exists($k, $S['uvod'])) $S['uvod'][$k] = $z($v);
        if (!is_array($S['stranky'] ?? null)) return;
        $tid = [];
        foreach ($T['stranky'] as $x) if (is_array($x) && is_string($x['id'] ?? null)) $tid[$x['id']] = $x;
        foreach ($S['stranky'] as &$s) {
            $t = is_array($s) ? ($tid[$s['id'] ?? ''] ?? null) : null;
            if (!$t || array_key_exists('bloky', $s) || !array_key_exists('bloky', $t)) continue;
            foreach (['nadpis', 'lede', 'foto', 'predmet', 'spoj', 'bloky'] as $k) if (array_key_exists($k, $t) && !array_key_exists($k, $s)) $s[$k] = $z($t[$k]);
        }
        unset($s, $S);
    }

    /** Pri vrátení zálohy: funkcia, ktorá v hodnote z terajších údajov nahradí terajší kontakt kontaktom zo zálohy
     *  (tie isté dvojice ako vo všetkých súboroch webu, Zmena::pripravZamknuty). Bez zmeny kontaktu vráti hodnotu, ako je. */
    public static function kontaktZalohy(array $stare, array $teraz): Closure
    {
        $pary = is_array($stare['firma'] ?? null) && is_array($teraz['firma'] ?? null) ? Kontakt::pary($teraz['firma'], $stare['firma']) : [];
        return fn($v) => !$pary ? $v : (is_string($v) ? Kontakt::nahrad($v, $pary) : (is_array($v) ? Kontakt::nahradVDatach($v, $pary) : $v));
    }

    /** Riadok kontroly servera (Prostredie::kontroly) a tlačidlo pod ňou: [stav, veta, tlačidlo alebo null]. */
    public static function riadokKontroly(): array
    {
        $s = self::stav(); $m = $s['migracia'];
        if ($s['stav'] === 'vratena') {
            $co = self::nedaSa(Zmena::zive());
            return ['upozornenie', 'Príprava je vrátená.' . ($co ? ' Zatiaľ sa nedajú upravovať: ' . implode(', ', $co) . '.' : ''), 'Pripraviť znova'];
        }
        if (Zmena::koncept() && $s['treba']) return ['upozornenie', Zmena::VETA_NAJPRV . ' Potom sa staré stránky pripravia samy.', null];
        if ($s['stav'] !== 'hotova' || $s['schema'] < 2) return ['upozornenie', 'Príprava ešte neprebehla. Spustí sa sama pri ďalšom otvorení správy.', null];
        $ok = 0; $zle = []; $chyb = [];
        foreach ($m['kroky'] ?? [] as $k) { $ok += count($k['ok'] ?? []); $zle = array_merge($zle, $k['zle'] ?? []); $chyb = array_merge($chyb, $k['chybajuce'] ?? []); }
        $D = Zmena::zive();
        $kedy = isset($m['cas']) ? ' (' . Ui::datumCas((int)$m['cas']) . ')' : '';
        // ďalšie vlny ešte čakajú (pomalý server pripravuje po jednej vlne na jedno otvorenie)
        $caka = self::dalsiaVlna(self::hotovaVlna(['schema' => $s['schema'], 'migracia' => $m])) !== null ? ' Príprava ešte pokračuje: ďalšia časť sa pripraví pri ďalšom otvorení správy.' : '';
        $sub = $chyb ? ' Na stránke chýba súbor: ' . implode(', ', array_map(fn($x) => $x['subor'] . ' (' . self::nazov($D, $x['stranka']) . ')', array_slice($chyb, 0, 5))) . '. Fotku alebo PDF bez súboru treba z novinky odstrániť.' : '';
        if (!$zle) return [$chyb || $caka !== '' ? 'upozornenie' : 'ok', 'Hotovo: ' . $ok . ' z ' . ($ok + count($zle)) . (($ok + count($zle)) === 1 ? ' stránky' : ' stránok') . $kedy . '.' . $caka . $sub, null];
        $mena = implode('; ', array_map(fn($x) => self::meno($D, $x['stranka']) . ' (' . $x['stranka'] . ') – dôvod: ' . mb_substr((string)$x['dovod'], 0, 160), $zle));
        return ['upozornenie', "Hotovo $ok z " . ($ok + count($zle)) . ". Ostala bez zmeny: $mena. Na webe je všetko v poriadku, len tieto časti zatiaľ nezmeníte v správe. Pošlite túto stránku programátorovi." . $caka . $sub, 'Skúsiť znova'];
    }
}

/** Krok novinky-obsah: pôvodný obsah stránky novinky (<div class="content">…</div>) → bloky v oblasti novinka-obsah. */
final class KrokNovinkyObsah implements KrokMigracie
{
    const KOTVA = '<!--/s:hlavicka--><section class="sec novinka-page"><div class="wrap">';
    /** Odpovede asistenta s cenami noviniek (id otázky → id novinky): odpoveď sa skopíruje k novinke (asistent.odpoved). */
    const ASISTENT = ['novinky-kamene' => 'dekoracne-kamene', 'novinky-delap' => 'delap-ohybny-kamenny-obklad'];

    public function id(): string { return 'novinky-obsah'; }

    public function stranky(array $D): array
    {
        return array_values(array_map(fn($n) => $n['stranka'], $D['novinky']['novinky']));
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        $n = Vykreslenie::novinka($D, $p);
        if (!$n) return [null, null, 'novinka v údajoch chýba', []];
        $id = $n['id'];
        $len = fn(array $bl) => array_key_exists('bloky', $n) ? null : function (array &$X) use ($id, $bl): void {
            foreach ($X['novinky']['novinky'] as &$x) if ($x['id'] === $id && !array_key_exists('bloky', $x)) $x['bloky'] = $bl;
            unset($x);
        };
        // súbor chýba: novinka zo správy dostane prázdne bloky (stránku vyrobí ďalšie zverejnenie z novej kostry)
        if ($text === null) return ($n['zdroj'] ?? '') === 'sprava' ? [null, $len([]), null, []] : [null, null, 'stránka na webe chýba', []];
        $t = Pomocne::bezCr($text);
        // 1. stránka už má oblasť: chýbajúce bloky sa doplnia z nej
        if (str_contains($t, '<!--s:novinka-obsah-->')) {
            if (array_key_exists('bloky', $n)) return [null, null, null, ['chybajuce' => self::chybajuce($n['bloky'] ?? [])]];   // správa o chýbajúcich súboroch ostane
            $obl = array_values(array_filter(Vykreslenie::oblasti_v($t), fn($x) => $x[0] === 'novinka-obsah'));
            if (count($obl) !== 1) return [null, null, 'oblasť novinka-obsah nie je na stránke práve raz', []];
            if ($obl[0][1] === '') return [null, $len([]), null, []];
            if (!preg_match('#\A<div class="content">(.*)</div>\z#s', $obl[0][1], $m)) return [null, null, 'neznámy obsah oblasti novinka-obsah: ' . mb_substr($obl[0][1], 0, 80), []];
            [$bl, $e] = Bloky::rozober($m[1], $p, strpos($t, '<!--s:novinka-obsah-->') + 43);
            if ($e === null && Sablona::sablona('novinka-obsah', ['obsah' => Vykreslenie::bloky_html($bl, $p)]) !== $obl[0][1]) $e = 'vykreslenie blokov sa líši od obsahu oblasti';
            return $e !== null ? [null, null, $e, []] : [null, $len($bl), null, ['chybajuce' => self::chybajuce($bl)]];
        }
        $i = strpos($text, self::KOTVA);
        if ($i === false) return [null, null, 'chýba začiatok obsahu novinky (koniec hlavičky a section.novinka-page)', []];
        if (strpos($text, self::KOTVA, $i + 1) !== false) return [null, null, 'začiatok obsahu novinky je na stránke viackrát', []];
        $j = $i + strlen(self::KOTVA);
        if (!preg_match('#\G\r?\n#', $text, $m, 0, $j)) return [null, null, 'za začiatkom obsahu chýba nový riadok: ' . self::kus($text, $j) . " (bajt $j)", []];
        $s = $j + strlen($m[0]);
        // 3. novinka pridaná v správe zo starej kostry (bez pôvodného obsahu): prázdna oblasť pred novinka-doplnok
        if (substr_compare($text, '<!--s:novinka-doplnok-->', $s, 24) === 0)
            return [substr($text, 0, $s) . Vykreslenie::oblast('novinka-obsah', '') . substr($text, $s), $len([]), null, ['nove' => true]];
        // 2. pôvodná novinka: <div class="content">…</div> tesne pred novinka-doplnok
        if (substr_compare($text, '<div class="content">', $s, 21) !== 0) return [null, null, 'neznámy začiatok obsahu: ' . self::kus($text, $s) . " (bajt $s)", []];
        $e = self::koniecDiv($text, $s);
        if ($e === null) return [null, null, "obsah novinky nemá koniec </div> (bajt $s)", []];
        if (substr_compare($text, '<!--s:novinka-doplnok-->', $e, 24) !== 0) return [null, null, 'za obsahom novinky nie je novinka-doplnok: ' . self::kus($text, $e) . " (bajt $e)", []];
        $povodny = substr($text, $s, $e - $s);
        $obsah = Pomocne::bezCr($povodny);
        [$bl, $err] = Bloky::rozober(substr($obsah, 21, -6), $p, $s + 21);
        if ($err !== null) return [null, null, $err, []];
        $v = Sablona::sablona('novinka-obsah', ['obsah' => Vykreslenie::bloky_html($bl, $p)]);
        if ($v !== $obsah) {
            $k = 0; while ($k < min(strlen($v), strlen($obsah)) && $v[$k] === $obsah[$k]) $k++;
            return [null, null, 'vykreslenie blokov sa líši od pôvodného obsahu: ' . self::kus($obsah, $k) . ' (bajt ' . ($s + $k) . ')', []];
        }
        $skryta = !$n['viditelna'];
        // skrytá novinka: obsah sa nevykresľuje (hlavička hovorí, že už nie je v ponuke), oblasť ostane prázdna
        $novy = substr($text, 0, $s) . Vykreslenie::oblast('novinka-obsah', $skryta ? '' : $povodny) . substr($text, $e);
        $zmena = function (array &$X) use ($id, $bl): void {
            foreach ($X['novinky']['novinky'] as &$x) {
                if ($x['id'] !== $id) continue;
                if (!array_key_exists('bloky', $x)) $x['bloky'] = $bl;
                if (is_array($x['seo'] ?? null) && !array_key_exists('rucne', $x['seo'])) $x['seo']['rucne'] = true;   // ručne písané texty pre Google
                if (is_array($x['karta'] ?? null) && !array_key_exists('auto', $x['karta'])) {
                    $a = ($x['karta']['druh'] ?? '') === 'cena' ? Vykreslenie::karta_auto($x) : null;
                    $x['karta']['auto'] = $a !== null && Typografia::txt($a) === Typografia::txt((string)($x['karta']['cena'] ?? ''));
                }
                if (!array_key_exists('asistent', $x) && ($a = self::asistent($id)) !== null) $x['asistent'] = $a;
            }
            unset($x);
        };
        return [$novy, $zmena, null, ['stare' => true, 'skryte' => $skryta, 'porovnaj' => $skryta ? substr($text, 0, $s) . substr($text, $e) : null, 'chybajuce' => self::chybajuce($bl)]];
    }

    private static function kus(string $t, int $i): string
    {
        return mb_substr(mb_convert_encoding(preg_replace('/\s+/', ' ', substr($t, $i, 120)), 'UTF-8', 'UTF-8'), 0, 80);
    }

    /** Koniec prvku <div>, ktorý začína na $s (počítaním hĺbky vnorených div, nie regulárnym výrazom na celý obsah). */
    private static function koniecDiv(string $t, int $s): ?int
    {
        preg_match_all('#<(/?)div\b[^>]*>#', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $s);
        $d = 0;
        foreach ($m as $x) {
            if ($x[1][0] === '') $d++;
            elseif (--$d === 0) return $x[0][1] + strlen($x[0][0]);
            if ($d < 0) return null;
        }
        return null;
    }

    /** Súbory obrázkov a PDF z blokov, ktoré na webe nie sú (odkaz na dokument mimo webu, Bloky::jeUrl, súbor webu nie je). */
    private static function chybajuce(array $bl): array
    {
        $c = [];
        $zber = function ($o) use (&$zber, &$c) {
            if (!is_array($o)) return;
            foreach ($o as $k => $v) {
                if (($k === 'src' || $k === 'subor') && is_string($v) && !Bloky::jeUrl($v) && !is_file(Nastavenie::w($v))) $c[] = $v;
                elseif (is_array($v)) $zber($v);
            }
        };
        $zber($bl);
        return array_values(array_unique($c));
    }

    /** Terajšia odpoveď asistenta na otázku o cene novinky (assets/asistent-otazky.json, ak je asistent na webe). */
    private static function asistent(string $id): ?array
    {
        $z = Ulozisko::citajJson(Nastavenie::w('assets/asistent-otazky.json'));
        foreach (is_array($z['otazky'] ?? null) ? $z['otazky'] : [] as $o)
            if (is_array($o) && (self::ASISTENT[$o['id'] ?? ''] ?? null) === $id && is_string($o['a'] ?? null) && !preg_match('/[<>{}\\\\]/', $o['a'])) return ['id' => $o['id'], 'odpoved' => $o['a']];
        return null;
    }
}

/** Krok zlavy-fakty (fáza 2, zľavy so zákazníckou kartou): zoznam zliav v páse faktov na úvode a v O nás
 *  (<ul class="f-zlavy">…</ul>) → údaje cennik.zlavy v oblasti karta-zlavy. Percentá vo vete o zľavách (cennik.zlava)
 *  a v odpovediach častých otázok o zľavách sa zmenia na premenné ({hotovost}, {karta}, {zlava_hotovost}, {zlava_karta})
 *  len tam, kde dosadenie dá do znaku ten istý text – na webe sa nič nezmení. */
final class KrokZlavyFakty implements KrokMigracie
{
    const ZACIATOK = '<ul class="f-zlavy">';
    /** Odpovede častých otázok, v ktorých sú percentá zliav so zákazníckou kartou. */
    const ODPOVEDE = ['zlava-karta', 'platba-karta', 'zlava-cennik'];
    const CISLO = '[0-9]{1,2}(?:,[0-9]{1,2})?';

    public function id(): string { return 'zlavy-fakty'; }

    public function stranky(array $D): array { return ['index.html', 'o-nas.html']; }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $t = Pomocne::bezCr($text);
        $teraz = Vykreslenie::zlavy($D);
        // 1. stránka už má oblasť (balík z repozitára): chýbajúce údaje sa doplnia z nej
        if (str_contains($t, '<!--s:karta-zlavy-->')) {
            if ($teraz) return [null, null, null, []];
            $obl = array_values(array_filter(Vykreslenie::oblasti_v($t), fn($x) => $x[0] === 'karta-zlavy'));
            if (count($obl) !== 1) return [null, null, 'oblasť karta-zlavy nie je na stránke práve raz', []];
            [$z, $e] = self::rozober($obl[0][1]);
            return $e !== null ? [null, null, $e, []] : [null, self::zmena($z), null, []];
        }
        // 2. pôvodná stránka: práve jeden zoznam zliav
        $n = substr_count($text, self::ZACIATOK);
        if ($n !== 1) return [null, null, $n ? 'zoznam zliav (ul.f-zlavy) je na stránke viackrát' : 'na stránke chýba zoznam zliav (ul.f-zlavy)', []];
        $i = strpos($text, self::ZACIATOK);
        $j = strpos($text, '</ul>', $i);
        if ($j === false) return [null, null, "zoznam zliav nemá koniec </ul> (bajt $i)", []];
        $j += 5;
        $povodny = substr($text, $i, $j - $i);
        [$z, $e] = self::rozober(Pomocne::bezCr($povodny), $i);
        if ($e !== null) return [null, null, $e, []];
        if (Sablona::sablona('karta-zlavy', Vykreslenie::karta_zlavy_vm($z)) !== Pomocne::bezCr($povodny)) return [null, null, "vykreslenie zliav sa líši od pôvodného zoznamu (bajt $i)", []];
        if ($teraz && Vykreslenie::karta_zlavy_vm($teraz) !== Vykreslenie::karta_zlavy_vm($z))
            return [null, null, 'zľavy na stránke (' . $z['hotovost'] . ' %, ' . $z['karta'] . ' %) sa líšia od zliav na inej stránke (' . $teraz['hotovost'] . ' %, ' . $teraz['karta'] . ' %)', []];
        $novy = substr($text, 0, $i) . Vykreslenie::oblast('karta-zlavy', $povodny) . substr($text, $j);
        return [$novy, $teraz ? null : self::zmena($z), null, ['zlavy' => true]];
    }

    /** Zoznam zliav (HTML bez CR) → [cennik.zlavy, chyba]. Len presný tvar z webu; ostatné overí vykreslenie. */
    public static function rozober(string $h, int $bajt = 0): array
    {
        $c = self::CISLO;
        if (!preg_match('#\A<ul class="f-zlavy"><li><b><i>(' . $c . ')</i> %</b><span>pri platbe v hotovosti</span></li><li><b><i>(' . $c . ')</i> %</b><span>pri platbe platobnou kartou</span></li>'
            . '(?:<li class="f-firmy"><b>([^<>]+)</b>(?:<span>([^<>]+)</span>)?</li>)?</ul>\z#u', $h, $m, PREG_UNMATCHED_AS_NULL))
            return [null, 'neznámy tvar zoznamu zliav: ' . mb_substr(mb_convert_encoding($h, 'UTF-8', 'UTF-8'), 0, 80) . " (bajt $bajt)"];
        $d = fn(?string $x) => $x === null ? '' : html_entity_decode($x, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $z = ['hotovost' => $m[1], 'karta' => $m[2], 'firmy_nadpis' => $d($m[3]), 'firmy' => $d($m[4])];
        foreach ($z as $v) if (preg_match('/[<>{}\\\\]/', $v)) return [null, "nepovolený znak v zozname zliav (bajt $bajt)"];
        return [$z, null];
    }

    /** Percentá zliav v texte → premenné ($ph, $pk), len keď dosadenie dá ten istý text; inak text, ako je. */
    public static function premenne(string $t, array $z, string $ph, string $pk): string
    {
        if (str_contains($t, $ph) || str_contains($t, $pk)) return $t;   // už s premennými (iné premenné, napr. {datum}, ostávajú)
        $n = $t;
        foreach ([[$z['karta'], $pk], [$z['hotovost'], $ph]] as [$cislo, $prem])
            $n = preg_replace('/(?<![0-9,])' . preg_quote($cislo, '/') . ' %/u', $prem, $n);
        return str_replace([$ph, $pk], [$z['hotovost'] . ' %', $z['karta'] . ' %'], $n) === $t ? $n : $t;
    }

    private static function zmena(array $z): callable
    {
        return function (array &$X) use ($z): void {
            if (Vykreslenie::zlavy($X)) return;
            $X['cennik']['zlavy'] = $z;
            $X['cennik']['zlava'] = self::premenne($X['cennik']['zlava'], $z, '{hotovost}', '{karta}');
            foreach ($X['caste']['otazky'] as &$o)
                if (in_array($o['id'] ?? '', self::ODPOVEDE, true) && is_string($o['odpoved'] ?? null)) $o['odpoved'] = self::premenne($o['odpoved'], $z, '{zlava_hotovost}', '{zlava_karta}');
            unset($o);
        };
    }
}

/** Krok doprava-akcie (fáza 2, podmienky dopravy pri akciách na stránke Doprava): dva zoznamy za vetou o cenníku
 *  (doprava.html, za <!--/s:doprava-cennik-veta--> po koniec druhého </ul>) → texty.doprava_akcie v oblasti
 *  doprava-akcie. Položka skrytej akcie alebo novinky sa na webe už neukáže (to je jediná zmena na webe, len pri nej). */
final class KrokDopravaAkcie implements KrokMigracie
{
    const KOTVA = '<!--/s:doprava-cennik-veta-->';
    const LI = '<li><strong>(?:<a href="([^"<>]+)">([^<>]+)</a>|([^<>]+)):</strong> ([^<>]+)</li>';

    public function id(): string { return 'doprava-akcie'; }

    public function stranky(array $D): array { return ['doprava.html']; }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $t = Pomocne::bezCr($text);
        $ma = is_array($D['texty']['doprava_akcie'] ?? null);
        // 1. stránka už má oblasť: chýbajúce údaje sa doplnia z nej
        if (str_contains($t, '<!--s:doprava-akcie-->')) {
            if ($ma) return [null, null, null, []];
            $obl = array_values(array_filter(Vykreslenie::oblasti_v($t), fn($x) => $x[0] === 'doprava-akcie'));
            if (count($obl) !== 1) return [null, null, 'oblasť doprava-akcie nie je na stránke práve raz', []];
            [$da, $e] = self::rozober($obl[0][1], $p, $D);
            if ($e === null && Sablona::sablona('doprava-akcie', Vykreslenie::doprava_akcie_vm(self::s($D, $da), $p)) !== $obl[0][1]) $e = 'vykreslenie dopravy pri akciách sa líši od obsahu oblasti';
            return $e !== null ? [null, null, $e, []] : [null, self::zmena($da), null, []];
        }
        // 2. pôvodná stránka: od konca vety o cenníku po koniec druhého zoznamu
        $n = substr_count($text, self::KOTVA);
        if ($n !== 1) return [null, null, $n ? 'veta o cenníku dopravy je na stránke viackrát' : 'na stránke chýba veta o cenníku dopravy (oblasť doprava-cennik-veta)', []];
        $s = strpos($text, self::KOTVA) + strlen(self::KOTVA);
        $e = $s;
        foreach ([1, 2] as $k) { $e = strpos($text, '</ul>', $e); if ($e === false) return [null, null, "za vetou o cenníku nie sú dva zoznamy (bajt $s)", []]; $e += 5; }
        if (!preg_match('#\G</div>\r?\n<div class="txt rv"><p>Ďalšie odpovede#u', $text, $m, 0, $e)) return [null, null, 'za zoznamami dopravy nie je koniec časti a veta „Ďalšie odpovede“ (bajt ' . $e . ')', []];
        $povodny = substr($text, $s, $e - $s);
        [$da, $err] = self::rozober(Pomocne::bezCr($povodny), $p, $D, $s);
        if ($err !== null) return [null, null, $err, []];
        // rozbor sa overí vykreslením všetkých položiek (aj skrytej akcie), na web ide len to, čo sa má ukázať
        $X = self::s($D, $da);
        $vsetky = Sablona::sablona('doprava-akcie', self::vsetkyVm($X, $p));
        if ($vsetky !== Pomocne::bezCr($povodny)) {
            $k = 0; $o = Pomocne::bezCr($povodny); while ($k < min(strlen($vsetky), strlen($o)) && $vsetky[$k] === $o[$k]) $k++;
            return [null, null, 'vykreslenie dopravy pri akciách sa líši od pôvodného textu (bajt ' . ($s + $k) . ')', []];
        }
        $web = Sablona::sablona('doprava-akcie', Vykreslenie::doprava_akcie_vm($X, $p));
        $skryte = [];
        foreach (array_merge($da['cennik'], $da['dalsie']) as $x) if (!Vykreslenie::doprava_polozka_na_webe($X, $x)) $skryte[] = $x['nazov'];
        $obsah = $web === $vsetky ? $povodny : (Pomocne::crlf($text) ? str_replace("\n", "\r\n", $web) : $web);
        $novy = substr($text, 0, $s) . Vykreslenie::oblast('doprava-akcie', $obsah) . substr($text, $e);
        return [$novy, self::zmena($da), null, ['doprava' => true, 'doprava_skryte' => $skryte, 'porovnaj' => substr($text, 0, $s) . $obsah . substr($text, $e)]];
    }

    private static function s(array $D, array $da): array { $D['texty']['doprava_akcie'] = $da; return $D; }

    /** Vykreslenie všetkých položiek (aj skrytej akcie či novinky) na overenie rozboru. */
    private static function vsetkyVm(array $D, string $p): array
    {
        $X = $D;
        foreach ($X['akcie']['akcie'] as &$a) $a['viditelna'] = true;
        unset($a);
        foreach ($X['novinky']['novinky'] as &$n) $n['viditelna'] = true;
        unset($n);
        return Vykreslenie::doprava_akcie_vm($X, $p);
    }

    /** Obsah (HTML bez CR) → [texty.doprava_akcie, chyba]. */
    public static function rozober(string $h, string $p, array $D, int $bajt = 0): array
    {
        if (!preg_match('#\A<ul class="ticks">((?:' . self::LI . ')*)</ul>\n<p>([^\n]*?)</p><ul class="ticks">((?:' . self::LI . ')*)</ul>\z#u', $h, $m))
            return [null, 'neznámy tvar zoznamov dopravy pri akciách: ' . mb_substr(mb_convert_encoding($h, 'UTF-8', 'UTF-8'), 0, 80) . " (bajt $bajt)"];
        $d = fn(string $x) => html_entity_decode($x, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $uvod = $m[6]; $zle = null;
        // [Akcie] v úvodnej vete je odkaz na stránku Akcie
        if (str_contains($uvod, '[') || str_contains($uvod, ']')) return [null, "úvodná veta ďalších akcií má hranaté zátvorky (bajt $bajt)"];
        $uvod = preg_replace_callback('#<a href="([^"<>]+)">Akcie</a>#u', function ($x) use ($p, &$zle) { if (Kontrola::relCesta($p, $x[1]) !== 'akcie/index.html') $zle = 'odkaz v úvodnej vete nevedie na stránku Akcie'; return '[Akcie]'; }, $uvod, 1);
        if ($zle) return [null, "$zle (bajt $bajt)"];
        if (preg_match('/[<>]/', $uvod)) return [null, "úvodná veta ďalších akcií má neznámy kus HTML (bajt $bajt)"];
        $polozky = function (string $s) use ($p, $D, $d, &$zle): array {
            preg_match_all('#' . self::LI . '#u', $s, $mm, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
            $von = [];
            foreach ($mm as $x) {
                $odkaz = $x[1] !== null ? Kontrola::relCesta($p, $d($x[1])) : null;
                if ($x[1] !== null && ($odkaz === null || !preg_match('#\A[a-z0-9][a-z0-9/-]*\.html\z#', $odkaz))) $zle = 'odkaz ' . $x[1] . ' nevedie na stránku webu';
                $pol = ['nazov' => $d($x[2] ?? $x[3]), 'odkaz' => $odkaz, 'text' => $d($x[4])];
                foreach ($D['akcie']['akcie'] as $a)
                    if ($odkaz !== null && ($a['stranka'] === $odkaz || (!$a['stranka'] && ($a['odkaz']['stranka'] ?? null) === $odkaz))) { $pol['akcia'] = $a['id']; break; }
                foreach ($pol as $v) if (is_string($v) && preg_match('/[<>{}\\\\]/', $v)) $zle = 'nepovolený znak v texte dopravy';
                $von[] = $pol;
            }
            return $von;
        };
        $da = ['cennik' => $polozky($m[1]), 'dalsie_uvod' => $d($uvod), 'dalsie' => $polozky($m[7])];
        return $zle ? [null, "$zle (bajt $bajt)"] : [$da, null];
    }

    private static function zmena(array $da): callable
    {
        return function (array &$X) use ($da): void { if (!is_array($X['texty']['doprava_akcie'] ?? null)) $X['texty']['doprava_akcie'] = $da; };
    }
}

/** Spoločné pre kroky fázy 2e až 2g: text z HTML a vloženie oblasti. */
abstract class KrokFazy3 implements KrokMigracie
{
    /** Text obsahu prvku (bez značiek) → text do údajov: entity dekódované, bez znakov < > { } \ a riadiacich znakov.
     *  Nezlomiteľné medzery, ktoré doplní typografia pri vykreslení ($typo, Typografia::txt), sa uložia ako obyčajné –
     *  údaje majú text bez typografie ako ostatné texty stránok. Vráti null pri nepovolenom znaku. */
    protected static function text(string $h, ?callable $typo = null): ?string
    {
        if (preg_match('/[<>]/', $h)) return null;
        $t = html_entity_decode($h, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/[<>{}\\\\\x00-\x1F\x7F]/', $t) || !mb_check_encoding($t, 'UTF-8')) return null;
        $typo ??= fn(string $x) => Typografia::txt($x);
        $bez = str_replace("\u{a0}", ' ', $t);
        return $bez !== $t && $typo($bez) === $typo($t) ? $bez : $t;
    }

    protected static function kus(string $t, int $i): string
    {
        return mb_substr(mb_convert_encoding(preg_replace('/\s+/', ' ', substr($t, $i, 120)), 'UTF-8', 'UTF-8'), 0, 80);
    }

    /** Obsah oblasti $id na stránke (bez znakov CR), ak je tam práve raz; inak null. */
    protected static function obsahOblasti(string $t, string $id): ?string
    {
        $o = array_values(array_filter(Vykreslenie::oblasti_v(Pomocne::bezCr($t)), fn($x) => $x[0] === $id));
        return count($o) === 1 ? $o[0][1] : null;
    }

    /** Stránka s oblasťou $id okolo bajtov $od až $do (obsah ostáva do bajtu, aj s CRLF). */
    protected static function obal(string $text, int $od, int $do, string $id): string
    {
        return substr($text, 0, $od) . Vykreslenie::oblast($id, substr($text, $od, $do - $od)) . substr($text, $do);
    }

    /** Koniec <h1>…</h1> v hlavičke stránky (section.page-head), ak je na stránke práve jeden nadpis h1; inak null. */
    protected static function koniecH1(string $text): ?int
    {
        if (substr_count($text, '<h1') !== 1 || substr_count($text, '</h1>') !== 1) return null;
        $h = strpos($text, '<section class="page-head');
        $e = strpos($text, '</h1>');
        return $h !== false && $h < $e ? $e + 5 : null;
    }
}

/** Krok kat-lede: úvodná veta kategórie katalógu (<p class=lede> v hlavičke 15 stránok kategórií) → texty.katalog_lede. */
final class KrokKatLede extends KrokFazy3
{
    public function id(): string { return 'kat-lede'; }

    public function stranky(array $D): array
    {
        return array_values(array_filter(array_keys($D['k']['nazvy'] ?? []), fn($p) => (bool)preg_match('#\Akatalog/[a-z0-9-]+\.html\z#', $p)));
    }

    private static function zmena(string $p, string $v): callable
    {
        return function (array &$X) use ($p, $v): void {
            if (!is_array($X['texty']['katalog_lede'] ?? null)) $X['texty']['katalog_lede'] = [];
            if (!array_key_exists($p, $X['texty']['katalog_lede'])) $X['texty']['katalog_lede'][$p] = $v;
        };
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = is_array($D['texty']['katalog_lede'] ?? null) && array_key_exists($p, $D['texty']['katalog_lede']);
        if (str_contains($text, '<!--s:kat-lede-->')) {
            if ($ma) return [null, null, null, []];
            $o = self::obsahOblasti($text, 'kat-lede');
            if ($o === null) return [null, null, 'oblasť kat-lede nie je na stránke práve raz', []];
            if ($o === '') return [null, self::zmena($p, ''), null, []];
            $v = preg_match('#\A<p class=lede>([^<]*)</p>\z#', $o, $m) ? self::text($m[1]) : null;
            return $v === null ? [null, null, 'neznámy obsah oblasti kat-lede: ' . mb_substr($o, 0, 80), []] : [null, self::zmena($p, $v), null, []];
        }
        $i = self::koniecH1($text);
        if ($i === null) return [null, null, 'hlavička stránky nemá práve jeden nadpis h1', []];
        if (!preg_match('#\G<p class=lede>([^<]*)</p></div>#', $text, $m, 0, $i)) return [null, null, 'za nadpisom nie je úvodná veta <p class=lede>: ' . self::kus($text, $i) . " (bajt $i)", []];
        $v = self::text($m[1]);
        if ($v === null) return [null, null, "nepovolený znak v úvodnej vete (bajt $i)", []];
        return [self::obal($text, $i, $i + strlen($m[0]) - 6, 'kat-lede'), $ma ? null : self::zmena($p, $v), null, ['faza3' => 'kat-lede']];
    }
}

/** Krok novinky-lede: veta pod nadpisom Novinky na úvode (<p class="lede">) a na stránke Novinky (<p class=lede>) →
 *  texty.uvod_novinky_lede, texty.novinky_lede. Uloží sa terajšia veta (na webe sa nič nezmení); skladanie z názvov
 *  noviniek si majiteľ zapne v Textoch stránok. */
final class KrokNovinkyLede extends KrokFazy3
{
    const STRANKY = ['index.html' => ['uvod-novinky-lede', 'uvod_novinky_lede', 'lede-uvod-volitelna'], 'novinky/index.html' => ['novinky-lede', 'novinky_lede', 'lede-volitelna']];

    public function id(): string { return 'novinky-lede'; }

    public function stranky(array $D): array { return array_keys(self::STRANKY); }

    private static function zmena(string $k, string $v): callable
    {
        return function (array &$X) use ($k, $v): void { if (!array_key_exists($k, $X['texty'])) $X['texty'][$k] = $v; };
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        [$id, $k, $sabl] = self::STRANKY[$p];
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = array_key_exists($k, $D['texty']);
        if (str_contains($text, "<!--s:$id-->")) {
            if ($ma) return [null, null, null, []];
            $o = self::obsahOblasti($text, $id);
            if ($o === null) return [null, null, "oblasť $id nie je na stránke práve raz", []];
            $q = $p === 'index.html' ? '"lede"' : 'lede';
            $v = $o === '' ? '' : (preg_match('#\A<p class=' . $q . '>([^<]*)</p>\z#', $o, $m) ? self::text($m[1]) : null);
            return $v === null ? [null, null, "neznámy obsah oblasti $id: " . mb_substr($o, 0, 80), []] : [null, self::zmena($k, $v), null, []];
        }
        if ($p === 'index.html') {
            $kotva = '<div class="eyebrow">Novinky</div><h2>';
            if (substr_count($text, $kotva) !== 1) return [null, null, 'nadpis Novinky na úvode nie je na stránke práve raz', []];
            $i = strpos($text, '</h2>', strpos($text, $kotva));
            if ($i === false) return [null, null, 'nadpis Novinky na úvode nemá koniec </h2>', []];
            $i += 5;
            $rx = '#\G<p class="lede">([^<]*)</p></div>#';
        } else {
            $i = self::koniecH1($text);
            if ($i === null) return [null, null, 'hlavička stránky nemá práve jeden nadpis h1', []];
            $rx = '#\G<p class=lede>([^<]*)</p></div>#';
        }
        if (!preg_match($rx, $text, $m, 0, $i)) return [null, null, 'za nadpisom nie je veta o novinkách: ' . self::kus($text, $i) . " (bajt $i)", []];
        $v = self::text($m[1]);
        if ($v === null) return [null, null, "nepovolený znak vo vete o novinkách (bajt $i)", []];
        return [self::obal($text, $i, $i + strlen($m[0]) - 6, $id), $ma ? null : self::zmena($k, $v), null, ['faza3' => 'novinky-lede']];
    }
}

/** Krok letak-casti: na stránke Akciový leták časť Staršie letáky (nadpis, PDF, fotky letákov za cenníkom) a Reklama
 *  (nadpis a fotky za letákmi a bannermi) → bloky v data/stranky.json (oblasti letak-stare, letak-reklama). Staršie letáky
 *  zo stránky Akcie (cennik.stare_letaky) sú odteraz aj tu, na začiatku zoznamu PDF – jediná viditeľná zmena (História ju
 *  vymenuje); v Ďalšie časti stránok sa dá vypnúť. */
final class KrokLetakCasti extends KrokFazy3
{
    public function id(): string { return 'letak-casti'; }

    public function stranky(array $D): array { return ['letak.html']; }

    private static function zmena(array $casti): callable
    {
        return function (array &$X) use ($casti): void {
            if (!is_array($X['stranky'] ?? null)) $X['stranky'] = [];
            foreach ($casti as $o => $c) if (!isset($X['stranky']['letak.html'][$o])) $X['stranky']['letak.html'][$o] = $c;
        };
    }

    /** Bloky z HTML časti (bez CR) overené vykreslením; [bloky, chyba]. */
    private static function bloky(string $h, int $bajt): array
    {
        [$bl, $e] = Bloky::rozober($h, 'letak.html', $bajt);
        if ($e !== null) return [null, $e];
        foreach ($bl as $b) if (!in_array($b['typ'], ['nadpis', 'text', 'zoznam', 'fotky', 'pdf'], true)) return [null, "nečakaný blok {$b['typ']} (bajt $bajt)"];
        if (Vykreslenie::bloky_html($bl, 'letak.html') !== $h) return [null, "vykreslenie blokov sa líši od pôvodnej časti (bajt $bajt)"];
        return [$bl, null];
    }

    /** Letáky zo stránky Akcie na začiatku prvého bloku PDF (stránka už s oblasťou): odoberú sa, ak sú tam presne. */
    private static function bezLetakovAkcii(array $D, array $bl): array
    {
        $l = array_map(fn($x) => ['subor' => $x['pdf'], 'text' => Typografia::txt($x['text'])], $D['cennik']['stare_letaky'] ?? []);
        if (!$l) return [$bl, true];
        foreach ($bl as $i => $b) if ($b['typ'] === 'pdf') {
            $zac = array_map(fn($x) => ['subor' => $x['subor'], 'text' => $x['text']], array_slice($b['odkazy'], 0, count($l)));
            if ($zac !== $l) return [$bl, false];
            $bl[$i]['odkazy'] = array_values(array_slice($b['odkazy'], count($l)));
            if (!$bl[$i]['odkazy']) array_splice($bl, $i, 1);
            return [$bl, true];
        }
        return [$bl, false];
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = Vykreslenie::cast($D, $p, 'letak-stare') && Vykreslenie::cast($D, $p, 'letak-reklama');
        $t = Pomocne::bezCr($text);
        if (str_contains($t, '<!--s:letak-stare-->') || str_contains($t, '<!--s:letak-reklama-->')) {
            if ($ma) return [null, null, null, []];
            $casti = [];
            foreach (['letak-stare', 'letak-reklama'] as $o) {
                $obs = self::obsahOblasti($t, $o);
                if ($obs === null) return [null, null, "oblasť $o nie je na stránke práve raz", []];
                [$bl, $e] = Bloky::rozober($obs, $p);
                if ($e !== null) return [null, null, $e, []];
                $c = ['verzia' => 0, 'bloky' => $bl];
                if ($o === 'letak-stare') { [$bl, $s] = self::bezLetakovAkcii($D, $bl); $c = ['verzia' => 0, 'akcie_letaky' => $s, 'bloky' => $bl]; }
                $X = $D; $X['stranky']['letak.html'][$o] = $c;
                if (Vykreslenie::cast_html($X, $p, $o) !== $obs) return [null, null, "vykreslenie časti $o sa líši od obsahu oblasti", []];
                $casti[$o] = $c;
            }
            return [null, self::zmena($casti), null, []];
        }
        // 1. Staršie letáky: za cenníkom (oblasť letak-cennik) po letáky a bannery (oblasť galeria-letaky)
        $a = '<!--/s:letak-cennik-->'; $b = '<!--s:galeria-letaky-->';
        if (substr_count($text, $a) !== 1 || substr_count($text, $b) !== 1) return [null, null, 'na stránke chýba cenník akcií alebo letáky a bannery (oblasti letak-cennik, galeria-letaky)', []];
        if (!preg_match('#\G\r?\n#', $text, $m, 0, strpos($text, $a) + strlen($a))) return [null, null, 'za cenníkom chýba nový riadok', []];
        $s1 = strpos($text, $a) + strlen($a) + strlen($m[0]);
        $e1 = strpos($text, $b);
        if ($e1 < $s1 || !preg_match('#\r?\n\z#', substr($text, $s1, $e1 - $s1), $m)) return [null, null, "staršie letáky nie sú medzi cenníkom a letákmi (bajt $s1)", []];
        $e1 -= strlen($m[0]);
        // 2. Reklama: za letákmi a bannermi po koniec obsahu stránky
        $c = '<!--/s:galeria-letaky-->';
        if (!preg_match('#\G\r?\n#', $text, $m, 0, strpos($text, $c) + strlen($c))) return [null, null, 'za letákmi a bannermi chýba nový riadok', []];
        $s2 = strpos($text, $c) + strlen($c) + strlen($m[0]);
        if (!preg_match('#\r?\n</div>\r?\n</div></section>#', $text, $m, PREG_OFFSET_CAPTURE, $s2)) return [null, null, "za reklamou nie je koniec obsahu stránky (bajt $s2)", []];
        $e2 = $m[0][1];
        [$bl1, $err] = self::bloky(Pomocne::bezCr(substr($text, $s1, $e1 - $s1)), $s1);
        if ($err !== null) return [null, null, $err, []];
        [$bl2, $err] = self::bloky(Pomocne::bezCr(substr($text, $s2, $e2 - $s2)), $s2);
        if ($err !== null) return [null, null, $err, []];
        $casti = ['letak-stare' => ['verzia' => 0, 'akcie_letaky' => true, 'bloky' => $bl1], 'letak-reklama' => ['verzia' => 0, 'bloky' => $bl2]];
        $X = $D;
        if (!$ma) { $X['stranky'] = is_array($X['stranky'] ?? null) ? $X['stranky'] : []; $X['stranky']['letak.html'] = $casti + ($X['stranky']['letak.html'] ?? []); }
        // staršie letáky zo stránky Akcie pribudnú na začiatok zoznamu PDF (vykreslenie z údajov, konce riadkov stránky)
        $nove1 = Vykreslenie::cast_html($X, $p, 'letak-stare');
        $pov1 = substr($text, $s1, $e1 - $s1);
        $obs1 = $nove1 === Pomocne::bezCr($pov1) ? $pov1 : Pomocne::konceAko($nove1, $text);
        $novy = substr($text, 0, $s1) . Vykreslenie::oblast('letak-stare', $obs1) . substr($text, $e1, $s2 - $e1) . Vykreslenie::oblast('letak-reklama', substr($text, $s2, $e2 - $s2)) . substr($text, $e2);
        $letaky = $obs1 === $pov1 ? [] : array_map(fn($x) => Typografia::txt($x['text']), $X['cennik']['stare_letaky'] ?? []);
        return [$novy, $ma ? null : self::zmena($casti), null, ['faza3' => 'letak-casti', 'letaky' => $letaky, 'porovnaj' => substr($text, 0, $s1) . $obs1 . substr($text, $e1)]];
    }
}

/** Krok kat-obr: leták Schiedel (img/p/571.webp, jarná akcia) na karte značky v kategórii Komínové systémy a vedľa loga
 *  na stránke Schiedel → blok fotiek v data/stranky.json (oblasť kat-obr-571): majiteľ ho odstráni alebo nahradí. */
final class KrokKatObr extends KrokFazy3
{
    const STRANKY = ['katalog/kominove-systemy.html' => 'znacka', 'katalog/kominove-systemy/schiedel.html' => 'logos'];
    const OBR = 'img/p/571.webp';

    public function id(): string { return 'kat-obr'; }

    public function stranky(array $D): array { return array_keys(self::STRANKY); }

    private static function zmena(string $p, array $c): callable
    {
        return function (array &$X) use ($p, $c): void {
            if (!is_array($X['stranky'] ?? null)) $X['stranky'] = [];
            if (!isset($X['stranky'][$p]['kat-obr-571'])) $X['stranky'][$p]['kat-obr-571'] = $c;
        };
    }

    /** Údaje časti z HTML (bez CR) alebo null. */
    private static function rozober(string $p, string $h): ?array
    {
        $pre = preg_quote(str_repeat('../', substr_count($p, '/')), '#');
        $foto = null; $logo = null;
        if (self::STRANKY[$p] === 'znacka') {
            if (preg_match('#\A<div class="zm logo"><img class="lg" src="' . $pre . '([^"]+)" alt="([^"<>]*)" loading="lazy" width="(\d+)" height="(\d+)"></div>\z#', $h, $m)) $logo = [$m[1], $m[2], $m[3], $m[4]];
            elseif (preg_match('#\A<div class="zm contain"><img src="' . $pre . '([^"]+)" alt="([^"<>]*)" loading="lazy" decoding="async" width="(\d+)" height="(\d+)"><div class="badge"><img class="lg" src="' . $pre . '([^"]+)" alt="([^"<>]*)" loading="lazy" width="(\d+)" height="(\d+)"></div></div>\z#', $h, $m)) {
                $foto = [$m[1], $m[2], $m[3], $m[4]]; $logo = [$m[5], $m[6], $m[7], $m[8]];
            } else return null;
        } elseif ($h !== '') {
            if (!preg_match('#\A<span class=""><img src="' . $pre . '([^"]+)" alt="([^"<>]*)" loading="lazy" width=(\d+) height=(\d+)></span>\z#', $h, $m)) return null;
            $foto = [$m[1], $m[2], $m[3], $m[4]];
        }
        $obr = function (?array $x) {
            if ($x === null) return null;
            $alt = self::text($x[1], fn($t) => $t);
            if ($alt === null || !preg_match(Bloky::CESTA, $x[0]) || str_contains($x[0], '..') || (string)(int)$x[2] !== $x[2] || (string)(int)$x[3] !== $x[3]) return false;
            return ['src' => $x[0], 'alt' => $alt, 'w' => (int)$x[2], 'h' => (int)$x[3]];
        };
        $f = $obr($foto); $l = $obr($logo);
        if ($f === false || $l === false) return null;
        return ['verzia' => 0, 'tvar' => self::STRANKY[$p]] + ($l ? ['logo' => $l] : [])
             + ['bloky' => [['id' => Bloky::noveId(), 'typ' => 'fotky', 'fotky' => $f ? [$f + ['lupa' => 'span']] : []]]];
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = Vykreslenie::cast($D, $p, 'kat-obr-571') !== null;
        $over = function (array $c, string $h) use ($p, $D): bool { $X = $D; $X['stranky'][$p]['kat-obr-571'] = $c; return Sablona::sablona('kat-obr', Vykreslenie::kat_obr_vm($X, $p)) === $h; };
        if (str_contains($text, '<!--s:kat-obr-571-->')) {
            if ($ma) return [null, null, null, []];
            $o = self::obsahOblasti($text, 'kat-obr-571');
            $c = $o === null ? null : self::rozober($p, $o);
            if ($c === null || !$over($c, $o)) return [null, null, 'neznámy obsah oblasti kat-obr-571: ' . mb_substr((string)$o, 0, 80), []];
            return [null, self::zmena($p, $c), null, []];
        }
        $pre = preg_quote(str_repeat('../', substr_count($p, '/')) . self::OBR, '#');
        $rx = self::STRANKY[$p] === 'znacka' ? '#<div class="zm contain"><img src="' . $pre . '"[^<>]*><div class="badge"><img class="lg" [^<>]*></div></div>#'
                                             : '#<span class=""><img src="' . $pre . '"[^<>]*></span>#';
        $n = preg_match_all($rx, $text, $m, PREG_OFFSET_CAPTURE);
        if ($n !== 1) return [null, null, $n ? 'leták Schiedel je na stránke viackrát' : 'na stránke chýba leták Schiedel (img/p/571.webp)', []];
        [$h, $i] = $m[0][0];
        $c = self::rozober($p, $h);
        if ($c === null || !$over($c, $h)) return [null, null, 'neznámy tvar letáku Schiedel: ' . self::kus($text, $i) . " (bajt $i)", []];
        return [self::obal($text, $i, $i + strlen($h), 'kat-obr-571'), $ma ? null : self::zmena($p, $c), null, ['faza3' => 'kat-obr']];
    }
}

/** Krok kontakt-platby: spôsoby platby v karte Firemné údaje a platba na stránke Kontakt (riadky za IČO a DIČ) →
 *  firma.platby [{nazov, pozn}] v oblasti kontakt-platby. */
final class KrokKontaktPlatby extends KrokFazy3
{
    public function id(): string { return 'kontakt-platby'; }

    public function stranky(array $D): array { return ['kontakt.html']; }

    private static function zmena(array $pl): callable
    {
        return function (array &$X) use ($pl): void { if (!array_key_exists('platby', $X['firma'])) $X['firma']['platby'] = $pl; };
    }

    /** Riadky „<br>Platba kartou (terminál VÚB banky)“ → [{nazov, pozn}] alebo null. */
    private static function rozober(string $h): ?array
    {
        if ($h === '') return [];
        if (!preg_match('#\A(?:<br>[^<]+)+\z#', $h)) return null;
        $pl = [];
        foreach (array_slice(explode('<br>', $h), 1) as $r) {
            [$n, $z] = preg_match('#\A(.+?) \(([^()]+)\)\z#su', $r, $m) ? [$m[1], $m[2]] : [$r, ''];
            $n = self::text($n); $z = self::text($z);
            if ($n === null || $z === null || $n === '') return null;
            $pl[] = ['nazov' => $n, 'pozn' => $z];
        }
        return $pl;
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = is_array($D['firma']['platby'] ?? null);
        $over = function (array $pl, string $h) use ($D): bool { $X = $D; $X['firma']['platby'] = $pl; return Sablona::sablona('kontakt-platby', Vykreslenie::platby_vm($X)) === $h; };
        if (str_contains($text, '<!--s:kontakt-platby-->')) {
            if ($ma) return [null, null, null, []];
            $o = self::obsahOblasti($text, 'kontakt-platby');
            $pl = $o === null ? null : self::rozober($o);
            if ($pl === null || !$over($pl, $o)) return [null, null, 'neznámy obsah oblasti kontakt-platby: ' . mb_substr((string)$o, 0, 80), []];
            return [null, self::zmena($pl), null, []];
        }
        $n = preg_match_all('#<div class="kbox kfir"><h2 class="h3">[^<]*</h2><address>IČO [^<]*<br>DIČ [^<]*((?:<br>[^<]*)*)</address>#u', $text, $m, PREG_OFFSET_CAPTURE);
        if ($n !== 1) return [null, null, $n ? 'karta Firemné údaje a platba je na stránke viackrát' : 'na stránke chýba karta Firemné údaje a platba (IČO, DIČ a spôsoby platby)', []];
        [$h, $i] = $m[1][0];
        $pl = self::rozober($h);
        if ($pl === null || !$over($pl, $h)) return [null, null, 'neznámy tvar spôsobov platby: ' . self::kus($text, $i) . " (bajt $i)", []];
        return [self::obal($text, $i, $i + strlen($h), 'kontakt-platby'), $ma ? null : self::zmena($pl), null, ['faza3' => 'kontakt-platby']];
    }
}

/** Krok meta: titulok a popis pre Google v hlavičke HTML (<title>, description, theme-color, og:title, og:description)
 *  každej stránky bez oblasti meta (úvod, O nás, Služby, Doprava, Časté otázky, Galéria, Novinky, katalóg, 404) →
 *  texty.stranky[stránka] = {titulok (bez „ | Stavebniny Richtárik Nitra“), popis}; úvod má titulok bez prípony. */
final class KrokMeta extends KrokFazy3
{
    public function id(): string { return 'meta'; }

    public function stranky(array $D): array
    {
        $o = Ulozisko::citajJson(Nastavenie::w('sprava/kostry/oblasti.json'), []);
        return array_values(array_filter(array_keys($o), fn($p) => is_string($p) && !Zmena::spravovana($p) && !isset($D['k']['stranky'][$p])));
    }

    private static function zmena(string $p, array $s): callable
    {
        return function (array &$X) use ($p, $s): void {
            if (!is_array($X['texty']['stranky'] ?? null)) $X['texty']['stranky'] = [];
            // stránka môže už mať vrch stránky (vlna 5) bez textov pre Google: doplnia sa vedľa neho
            if (!is_string($X['texty']['stranky'][$p]['titulok'] ?? null)) $X['texty']['stranky'][$p] = $s + (is_array($X['texty']['stranky'][$p] ?? null) ? $X['texty']['stranky'][$p] : []);
        };
    }

    /** Údaje z titulku a popisu (HTML bez dekódovania) a overenie vykreslením; [údaje, chyba]. */
    private static function udaje(string $p, string $tit, string $pop, string $h, array $D): array
    {
        $pr = $D['k']['pripona'];
        $t = self::text($tit, fn($x) => Typografia::opravy($x, false)); $d = self::text($pop);
        if ($t === null || $d === null) return [null, 'nepovolený znak v titulku alebo popise'];
        $s = str_ends_with($t, $pr) && mb_strlen($t) > mb_strlen($pr) ? ['titulok' => substr($t, 0, -strlen($pr)), 'popis' => $d] : ['titulok' => $t, 'popis' => $d, 'pripona' => false];
        $X = $D; $X['texty']['stranky'][$p] = $s;
        if (Sablona::sablona('meta', Vykreslenie::meta_vm($X, $p)) !== $h) return [null, 'vykreslenie titulku a popisu sa líši od hlavičky stránky'];
        return [$s, null];
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = Vykreslenie::stranka_google($D, $p) !== null && is_string($D['texty']['stranky'][$p]['popis'] ?? null);
        if (str_contains($text, '<!--s:meta-->')) {
            if ($ma) return [null, null, null, []];
            $o = self::obsahOblasti($text, 'meta');
            if ($o === null || !preg_match('#\A<title>([^<]*)</title>\n(?:<meta name="robots" content="noindex">\n)?<meta name="description" content="([^"]*)">\n#', $o, $m)) return [null, null, 'neznámy obsah oblasti meta: ' . mb_substr((string)$o, 0, 80), []];
            [$s, $e] = self::udaje($p, $m[1], $m[2], $o, $D);
            return $e !== null ? [null, null, $e, []] : [null, self::zmena($p, $s), null, []];
        }
        $n = preg_match_all('#<title>([^<]*)</title>\r?\n(<meta name="robots" content="noindex">\r?\n)?<meta name="description" content="([^"]*)">\r?\n<meta name="theme-color" content="[^"]*">\r?\n<meta property="og:title" content="[^"]*">\r?\n<meta property="og:description" content="[^"]*">#', $text, $m, PREG_OFFSET_CAPTURE);
        if ($n !== 1) return [null, null, $n ? 'titulok stránky je v hlavičke viackrát' : 'hlavička stránky nemá titulok a popis v známom tvare (title, description, theme-color, og:title, og:description)', []];
        [$h, $i] = $m[0][0];
        if ((($m[2][0][0] ?? '') !== '') !== ($p === '404.html')) return [null, null, 'riadok noindex v hlavičke nesedí so stránkou', []];
        if (substr_count($text, '<title>') !== 1) return [null, null, 'titulok stránky je v hlavičke viackrát', []];
        [$s, $e] = self::udaje($p, $m[1][0][0], $m[3][0][0], Pomocne::bezCr($h), $D);
        if ($e !== null) return [null, null, "$e (bajt $i)", []];
        return [self::obal($text, $i, $i + strlen($h), 'meta'), $ma ? null : self::zmena($p, $s), null, ['faza3' => 'meta']];
    }
}
