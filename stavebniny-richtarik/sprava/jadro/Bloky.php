<?php
// Bloky obsahu stránky (novinka): rozbor pôvodného HTML na bloky a pomocné funkcie pre bloky.
// Rozbor je prísny: povolené sú len tvary, ktoré vyrába vykreslenie blokov (Vykreslenie::bloky_html, šablóny
// sprava/sablony/blok-*.html; to isté v nastroje/vykreslenie.py). Čokoľvek iné je chyba s dôvodom pre programátora
// („pravidlo: začiatok kusu HTML (bajt N)“) a stránka sa nemení. Či rozbor sedí, overuje volajúci: vykreslenie
// rozobraných blokov musí dať pôvodné bajty (Migracia, nastroje/migracia_repo.php).
// Text v blokoch je konečný (typografia sa robí pri uložení, nie pri vykreslení); jediné značky sú **tučné**. Hviezdička,
// ktorá má na webe ostať hviezdičkou (UNI*** PLUS, DIN 5034-1*), je v údajoch ako \* (hviezdicky, naFormular).
defined('SPRAVA') || exit;

final class Bloky
{
    const TYPY = ['nadpis', 'text', 'zoznam', 'cennik', 'fotky', 'pdf', 'tabulka', 'vyrobky', 'medzera'];
    const STYLY = ['prods', 'prods noimg', 'arts'];
    // dĺžky (rovnaké v data_sprava.py a pri uložení v správe)
    const NADPIS = 150, ODSEK = 2000, POLOZKA = 300, CENA = 60, PARAMETER = 120, BUNKA = 200, RIADKOV = 200, BLOKOV = 150;
    /** Cesta k súboru v údajoch (od koreňa webu): rovnaký vzor ako data_sprava.over. Len pre údaje (pôvodné súbory webu
     *  vrátane katalógu: obrázky png a jpg, dokumenty doc a video mp4 v subory/); nové nahrávky sú vždy len img/s/…webp,
     *  avif a pdf/s/…pdf (Subory). */
    const CESTA = '#\A(img|pdf|subory)/[a-z0-9/_-]+\.(webp|avif|png|jpg|pdf|doc|mp4)\z#';
    /** Odkaz mimo webu v údajoch (web výrobcu, PDF u výrobcu): len http alebo https s menom servera; javascript:, data:,
     *  //server ani adresa s medzerou, úvodzovkou či zátvorkou < > neprejdú. Rovnaký vzor ako data_sprava.URL. */
    const URL = '#\Ahttps?://[a-z0-9.-]+(?:/[^\s"<>]*)?\z#i';
    /** Dĺžky textov podľa toho, kde blok je (rovnaké v data_sprava.LIMITY): novinka a časť stránky majú základné dĺžky,
     *  katalóg dlhšie položky zoznamu a texty na karte značky (popis, sortiment). */
    const LIMITY = ['novinka' => ['nadpis' => self::NADPIS, 'odsek' => self::ODSEK, 'polozka' => self::POLOZKA, 'cena' => self::CENA, 'parameter' => self::PARAMETER, 'bunka' => self::BUNKA],
                    'katalog' => ['polozka' => 600, 'znacka_popis' => 600, 'sortiment' => 2000]];

    /** Dĺžky textov pre kontext novinka, cast (časť stránky) alebo katalog. */
    public static function limity(string $kontext): array
    {
        return ($kontext === 'katalog' ? self::LIMITY['katalog'] : []) + self::LIMITY['novinka'];
    }

    /** Je $u povolený odkaz mimo webu? */
    public static function jeUrl($u): bool
    {
        return is_string($u) && strlen($u) <= 300 && (bool)preg_match(self::URL, $u);
    }

    /** Text s hviezdičkami, ako ho napísal majiteľ → text do údajov: dve hviezdičky za sebou sú značka tučného písma,
     *  jedna hviezdička a tri či viac za sebou sú obyčajné hviezdičky a uložia sa ako \*. */
    public static function hviezdicky(string $t): string
    {
        return preg_replace_callback('/\*+/', fn($m) => strlen($m[0]) === 2 ? '**' : str_repeat('\\*', strlen($m[0])), $t);
    }

    /** Text z údajov → text do poľa formulára (\* je pre majiteľa obyčajná hviezdička). */
    public static function naFormular(string $t): string
    {
        return str_replace('\\*', '*', $t);
    }

    private const VOID = ['img', 'br', 'source', 'hr', 'input', 'wbr'];
    /** Obrázok pôvodného obsahu: rozmery bez úvodzoviek (novinky, width=640) alebo s nimi (Akciový leták, width="1024"). */
    private const IMG = '<img src="([^"]+)" alt="([^"]*)" loading="lazy" width=("?)(\d+)\g{-2} height=\g{-2}(\d+)\g{-3}>';
    private const IMGWRAP = '(?:<a [^>]*>(?:<img [^>]*>)</a>|<span class="[a-z]*"><img [^>]*></span>)';
    private const TIT = '(?:<h3>([^<]*)</h3>|<h2 class="h3">([^<]*)</h2>)';
    private const PDF = '<a class="pdf"(?: data-typ="(DOC|VIDEO)")? href="([^"]+)" target="_blank" rel="noopener"><span>([^<]*)</span></a>';

    private static string $pre = '';   // ../ podľa hĺbky stránky (cesty v pôvodnom HTML sú relatívne)
    private static int $bajt = 0;      // začiatok práve rozoberaného prvku (pre dôvod chyby)
    private static bool $katalog = false;   // rozbor stránky katalógu: karty značiek, rad lôg, dlaždica, id výrobkov a značiek
    private static string $cesta = '';      // rozoberaná stránka (odkazy kariet značiek na iné stránky katalógu)

    /** Rozbor obsahu <div class="content">…</div> (bez obalu, bez znakov CR) stránky $cesta. Vráti [bloky, null] alebo
     *  [null, dôvod]. $posun: kde v stránke obsah začína (pre číslo bajtu v dôvode). */
    public static function rozober(string $obsah, string $cesta, int $posun = 0): array
    {
        self::$pre = str_repeat('../', substr_count($cesta, '/'));
        try { return [self::bloky($obsah, $posun), null]; }
        catch (BlokyChyba $e) { return [null, $e->getMessage()]; }
    }

    /** Rozbor obsahu <div class="content">…</div> stránky katalógu (bez obalu, bez znakov CR a bez značiek oblastí): to
     *  isté ako rozober a navyše karty značiek (blok znacky), rad lôg (loga), výrobok s dlaždicou (druh dlazdica), id
     *  výrobkov (v + 6 znakov) a kariet značiek (z + 6 znakov) a jeden oddeľovač medzi všetkými blokmi ('' alebo nový
     *  riadok, spoj). Dĺžky textov katalógu (limity('katalog')). Vráti [bloky, spoj, null] alebo [null, null, dôvod]. */
    public static function rozoberKatalog(string $obsah, string $cesta, int $posun = 0): array
    {
        self::$pre = str_repeat('../', substr_count($cesta, '/'));
        self::$katalog = true; self::$cesta = $cesta;
        try { [$bl, $spoj] = self::blokyKatalogu($obsah, $posun); return [$bl, $spoj, null]; }
        catch (BlokyChyba $e) { return [null, null, $e->getMessage()]; }
        finally { self::$katalog = false; self::$cesta = ''; }
    }

    /** Nové id výrobku (v…) alebo karty značky (z…): predpona a 6 šestnástkových znakov, iné ako $pouzite. */
    public static function noveIdPolozky(string $pred, array $pouzite = []): string
    {
        do { $id = $pred . bin2hex(random_bytes(3)); } while (in_array($id, $pouzite, true));
        return $id;
    }

    /** Nové id bloku: 6 malých šestnástkových znakov, iné ako $pouzite. */
    public static function noveId(array $pouzite = []): string
    {
        do { $id = bin2hex(random_bytes(3)); } while (in_array($id, $pouzite, true));
        return $id;
    }

    // ---------- úpravy v správe (obrazovka bloku, Obsah::blok) ----------
    /** Druhy blokov, ako ich volá majiteľ. */
    const NAZVY = ['nadpis' => 'Nadpis', 'text' => 'Text', 'zoznam' => 'Zoznam', 'cennik' => 'Cenník', 'fotky' => 'Fotky', 'pdf' => 'PDF', 'tabulka' => 'Tabuľka', 'vyrobky' => 'Výrobky'];
    /** Bloky, ktoré majiteľ pridá tlačidlom „+ Pridať“ (na koniec obsahu stránky). */
    const NOVE = ['cennik', 'text', 'fotky', 'nadpis', 'zoznam', 'pdf'];
    const VETA_CENA = 'Cenu napíšte napríklad 11,20 € alebo od 8,95 €/m².';
    const VETA_TUCNE = 'tučné písmo nie je uzavreté: pred tučnými slovami aj za nimi musia byť dve hviezdičky. Najľahšie je slová označiť a ťuknúť na B.';
    const FOTIEK = 40, ODKAZOV = 30, ODSEKOV = 50;

    /** Cena v bloku a na karte novinky: ako Ulohy::normalizujCenu (4.42 → 4,42 €, 1 250 € → 1250 €, eur → €, „+ doplnok“)
     *  a navyše „od“ na začiatku, rozpätie „9,22 – 12,36 €/m²“, percentá „20 %“, dovetok v zátvorke „(25 kg)“ a text bez
     *  číslic („na dopyt“). Vráti cenu s obyčajnými medzerami (nezlomiteľné doplní typografia pri uložení) alebo null. */
    public static function cena(string $c): ?string
    {
        $c = trim(preg_replace('/[\x{a0}\x{202f} ]+/u', ' ', Kontrola::text($c, 200)));
        if ($c === '' || mb_strlen($c) > 60 || preg_match('/[<>{}\\\\*]/', $c)) return null;
        if (!preg_match('/\d/', $c)) return mb_strlen($c) <= 30 ? $c : null;   // „na dopyt“, „podľa dohody“
        $od = '';
        if (preg_match('/^od\s+/iu', $c, $m)) { $od = 'od '; $c = substr($c, strlen($m[0])); }
        $zat = '';
        if (preg_match('/\s*\(([^()]{1,30})\)$/u', $c, $m)) {
            $v = trim($m[1]);
            if ($v === '' || !preg_match('/^[\p{L}\p{N}²³ .,\/+%-]+$/u', $v)) return null;
            $zat = " ($v)"; $c = rtrim(substr($c, 0, -strlen($m[0])));
        }
        $N = '\d{1,3}(?: \d{3})+(?:[.,]\d{1,2})?(?!\d)|\d{1,6}(?:[.,]\d{1,2})?(?!\d)';
        if (!preg_match('/^(' . $N . ')(?:\s*[-–]\s*(' . $N . '))?\s*(€|eur\b|%)?\s*(?:\/\s*([\p{L}²³0-9 .]{1,20}?))?\s*(?:\+\s*([\p{L} ]{1,30}))?$/iu', $c, $m, PREG_UNMATCHED_AS_NULL)) return null;
        $cislo = fn(string $x) => str_replace([' ', '.'], ['', ','], $x);
        foreach ([$m[1], $m[2]] as $x) if ($x !== null && strlen(explode(',', $cislo($x))[0]) > 6) return null;   // najviac šesťmiestne číslo
        $pct = $m[3] === '%';
        if ($pct && $m[4] !== null) return null;
        return $od . $cislo($m[1]) . ($m[2] !== null ? ' – ' . $cislo($m[2]) : '') . ($pct ? ' %' : ' €') . ($m[4] !== null ? '/' . trim($m[4]) : '')
             . ($m[5] !== null ? ' + ' . trim($m[5]) : '') . $zat;
    }

    /** Porovnanie textu z formulára s uloženým bez ohľadu na druh medzier (nezlomiteľné medzery z typografie). */
    public static function rovnake(string $a, string $b): bool
    {
        $n = fn(string $x) => trim(preg_replace('/[\s\x{a0}\x{202f}]+/u', ' ', $x));
        return $n($a) === $n($b);
    }

    /** Jedno pole bloku. Nezmenený text ($stary) ostane do bajtu, ako je uložený; zmenený dostane typografiu webu
     *  (Typografia::txt – pri vykreslení sa text už nemení). $tucne: pole sa na webe vykresľuje s tučným písmom
     *  (Vykreslenie::tucne) – obyčajná hviezdička sa uloží ako \* a formulár ju ukazuje bez lomky. Vráti [text, chyba
     *  alebo null]. */
    public static function pole($v, ?string $stary, string $pole, int $min, int $max, bool $tucne = false): array
    {
        $v = Kontrola::text($v, $max + 500);
        if ($stary !== null && self::rovnake($v, $tucne ? self::naFormular($stary) : $stary)) return [$stary, null];
        if ($v === '') return ['', $min > 0 ? "Vyplňte pole $pole." : null];
        $t = Typografia::txt($v);
        if ($e = Kontrola::chybaTextu($t, $pole, $min, $max)) return [$t, $e];
        if ($tucne) $t = self::hviezdicky($t);
        if (substr_count(str_replace('\\*', '', $t), '**') % 2) return [$t, "Pole $pole: " . self::VETA_TUCNE];
        return [$t, null];
    }

    /** Pole, ktoré sa vykresľuje s tučným písmom (nadpis, odsek, položka, bunka, názov a parameter výrobku, text PDF). */
    private static function poleT($v, ?string $stary, string $pole, int $min, int $max): array
    {
        return self::pole($v, $stary, $pole, $min, $max, true);
    }

    /** Odseky z textového poľa (prázdny riadok = nový odsek; $riadky: každý riadok zvlášť). Odsek, ktorý je rovnaký ako
     *  niektorý uložený, ostane uložený do bajtu. Vráti [odseky, chyba]. */
    public static function odseky($text, array $stare, string $pole, int $max, int $pocet, bool $riadky = false, bool $tucne = false): array
    {
        $text = str_replace("\r", '', is_string($text) ? $text : '');
        $volne = $stare; $von = [];
        foreach (preg_split($riadky ? '/\n/' : '/\n\s*\n/u', $text) as $o) {
            $o = Kontrola::text(str_replace("\n", ' ', $o), $max + 500);
            if ($o === '') continue;
            $k = null;
            foreach ($volne as $j => $s) if (is_string($s) && self::rovnake($o, $tucne ? self::naFormular($s) : $s)) { $k = $j; break; }
            if ($k !== null) { $von[] = $volne[$k]; unset($volne[$k]); continue; }
            [$t, $e] = self::pole($o, null, $pole, 1, $max, $tucne);
            if ($e) return [$von, $e];
            $von[] = $t;
        }
        if (count($von) > $pocet) return [$von, "Pole $pole môže mať najviac $pocet " . ($riadky ? 'riadkov' : 'odsekov') . '.'];
        return [$von, null];
    }

    /** Text bez značiek tučného písma, s obyčajnými hviezdičkami namiesto \* (súhrny v správe, popisy fotiek). */
    public static function bezTucneho(string $t): string
    {
        return str_contains($t, '\\*') ? preg_replace_callback('/\\\\\*|\*\*/', fn($m) => $m[0] === '**' ? '' : '*', $t) : str_replace('**', '', $t);
    }

    private static function skrat(string $t, int $n = 50): string
    {
        $t = self::bezTucneho($t);
        return mb_strlen($t) > $n ? rtrim(mb_substr($t, 0, $n - 1)) . '…' : $t;
    }

    /** Má blok cenu? (cenník vždy, iný blok so znakom €) – zoznam „Ceny na tejto stránke“. */
    public static function maCenu(array $b): bool
    {
        return ($b['typ'] ?? '') === 'cennik' || str_contains(json_encode($b, JSON_UNESCAPED_UNICODE), '€');
    }

    /** Jednoriadkový súhrn časti stránky pre zoznam „Obsah stránky“ („Cenník · Dekoračné kamene · 5 cien · od 8,95 €“,
     *  „Text · Kamene sú vhodné…“, „Fotky · 3 fotky“). */
    public static function suhrn(array $b): string
    {
        $t = $b['typ'] ?? '';
        $n = self::NAZVY[$t] ?? 'Časť stránky';
        switch ($t) {
            case 'nadpis': return "$n · " . self::skrat($b['text'] ?? '', 60);
            case 'text': return "$n · " . self::skrat($b['odseky'][0] ?? '', 60);
            case 'zoznam': return "$n · " . Ui::pocet(count($b['polozky'] ?? []), '%d položka', '%d položky', '%d položiek') . ' (' . self::skrat($b['polozky'][0] ?? '', 40) . ')';
            case 'cennik':
                $od = Vykreslenie::karta_auto(['bloky' => [$b]]);
                return "$n · " . (($b['nadpis'] ?? '') !== '' ? self::skrat($b['nadpis'], 40) . ' · ' : '') . Ui::pocet(count($b['polozky'] ?? []), '%d cena', '%d ceny', '%d cien') . ($od !== null ? " · $od" : '');
            case 'fotky': return "$n · " . Ui::pocet(count($b['fotky'] ?? []), '%d fotka', '%d fotky', '%d fotiek');
            case 'pdf': return "$n · " . self::skrat($b['odkazy'][0]['text'] ?? '', 50) . (count($b['odkazy'] ?? []) > 1 ? ' a ďalšie (' . (count($b['odkazy']) - 1) . ')' : '');
            case 'tabulka': return "$n · " . Ui::pocet(count($b['riadky'] ?? []), '%d riadok', '%d riadky', '%d riadkov');
            case 'vyrobky':
                $mena = array_values(array_filter(array_map(fn($x) => $x['nazov'] ?? null, $b['polozky'] ?? []), fn($x) => $x !== null && $x !== ''));
                return "$n · " . count($b['polozky'] ?? []) . ($mena ? ' (' . self::skrat(implode(', ', array_slice($mena, 0, 2)), 50) . (count($mena) > 2 ? ', …' : '') . ')' : '');
        }
        return $n;
    }

    /** Riadok zoznamu „Ceny na tejto stránke“: „Cenník – Dekoračné kamene: od 8,95 € (5 položiek)“. */
    public static function suhrnCeny(array $b): string
    {
        if (($b['typ'] ?? '') === 'cennik') {
            $od = Vykreslenie::karta_auto(['bloky' => [$b]]);
            return 'Cenník' . (($b['nadpis'] ?? '') !== '' ? ' – ' . self::skrat($b['nadpis'], 40) : '') . ($od !== null ? ": $od" : '')
                 . ' (' . Ui::pocet(count($b['polozky'] ?? []), '%d položka', '%d položky', '%d položiek') . ')';
        }
        preg_match_all('/(?:od[ \x{a0}])?\d[\d \x{a0}]*(?:,\d{1,2})?[ \x{a0}]?€(?:\/[\p{L}²³]+)?/u', json_encode($b, JSON_UNESCAPED_UNICODE), $m);
        return self::suhrn($b) . ($m[0] && ($b['typ'] ?? '') !== 'nadpis' ? ' – ' . implode(', ', array_slice(array_unique($m[0]), 0, 3)) : '');
    }

    // ---------- blok z formulára obrazovky bloku ----------
    /** Nahratá fotka v bloku (z tvaru Subory::fotkaUcel): rovnaký tvar ako fotky v novinka-doplnok, bez polí galérie. */
    public static function fotkaBloku(array $o, string $popis): array
    {
        return ['zdroj' => 'sprava', 'velka' => $o['velka'], 'src' => $o['src'], 'w' => $o['w'], 'h' => $o['h'], 'webp' => $o['webp'], 'avif' => $o['avif'] ?? [], 'popis' => $popis];
    }

    /** Poradie riadkov z formulára (poradie[] = kľúče riadkov v poradí na obrazovke; JS ich posúva). Kľúč je r<číslo>
     *  (uložený riadok) alebo n<číslo> (nový). Neplatné a opakované kľúče sa vynechajú. */
    private static function poradie($p): array
    {
        $von = [];
        foreach (is_array($p) ? $p : [] as $k) if (is_string($k) && preg_match('/^[rn]\d{1,4}$/', $k) && !in_array($k, $von, true)) $von[] = $k;
        return array_slice($von, 0, self::RIADKOV + 50);
    }

    private static function stary(string $kluc, array $zoznam): ?array
    {
        return preg_match('/^r(\d{1,4})$/', $kluc, $m) && is_array($zoznam[(int)$m[1]] ?? null) ? $zoznam[(int)$m[1]] : null;
    }

    /** Pole z poľa $post (reťazec, inak prázdne). */
    private static function s(array $x, string $k): string
    {
        return is_string($x[$k] ?? null) ? $x[$k] : '';
    }

    /** Blok z formulára. $stary: blok v údajoch (pri novom len ['typ' => …]). Texty sa berú len z polí formulára; cesty
     *  k obrázkom a PDF, rozmery a obaly obrázkov len zo $stary (podľa poradového čísla) alebo z novej nahrávky (Subory,
     *  Nahravky: značka už nahratej fotky alebo súbor poslaný priamo) – z formulára nikdy. Súbory sa berú až po kontrole
     *  textov. Vráti [blok bez id, chyba]; blok aj pri chybe (obrazovka ho ukáže znova s tým, čo majiteľ napísal).
     *  $prazdne: blok fotiek smie ostať bez fotky (leták Schiedel: obrázok sa odstráni, blok ostane) a nový obrázok
     *  nahradí starý. $miesto: kľúč miesta (Miesto), pre ktoré boli fotky a PDF vybrané. Upozornenia k fotkám (malá
     *  fotka) sú v $upozornenia. */
    public static array $upozornenia = [];
    public static function zFormulara(array $stary, array $post, array $files, string $nazov, bool $prazdne = false, string $miesto = ''): array
    {
        self::$upozornenia = [];
        $typ = $stary['typ'] ?? '';
        $chyba = null;
        $e = function (?string $x, string $kde = '') use (&$chyba) { if ($x !== null && $chyba === null) $chyba = $kde . $x; };
        switch ($typ) {
            case 'nadpis':
                $v = (int)self::s($post, 'velkost');
                if (!in_array($v, [1, 2, 3], true)) $v = (int)($stary['velkost'] ?? 1);
                [$t, $x] = self::poleT(self::s($post, 'text'), $stary['text'] ?? null, 'Nadpis', 1, self::NADPIS); $e($x);
                $b = ['typ' => 'nadpis', 'velkost' => $v, 'text' => $t];
                if ($v === 1) {
                    [$p, $x] = self::poleT(self::s($post, 'podnadpis'), $stary['podnadpis'] ?? null, 'Malý text vedľa nadpisu', 0, self::NADPIS); $e($x);
                    if ($p !== '') $b['podnadpis'] = $p;
                }
                return [$b, $chyba];
            case 'text':
                [$o, $x] = self::odseky(self::s($post, 'text'), $stary['odseky'] ?? [], 'Text', self::ODSEK, self::ODSEKOV, false, true); $e($x);
                if (!$o) $e('Napíšte text. Ak ho na stránke nechcete, ťuknite Odstrániť túto časť.');
                return [['typ' => 'text', 'obal' => ($stary['obal'] ?? 'div') === 'p' && count($o) === 1 ? 'p' : 'div', 'odseky' => $o], $chyba];
            case 'zoznam':
                [$o, $x] = self::odseky(self::s($post, 'text'), $stary['polozky'] ?? [], 'Zoznam', self::POLOZKA, self::RIADKOV, true, true); $e($x);
                if (!$o) $e('Napíšte aspoň jednu položku. Ak zoznam na stránke nechcete, ťuknite Odstrániť túto časť.');
                return [['typ' => 'zoznam', 'polozky' => $o], $chyba];
            case 'cennik':
                [$nad, $x] = self::poleT(self::s($post, 'nadpis'), $stary['nadpis'] ?? null, 'Nadpis', 0, self::NADPIS); $e($x);
                [$pod, $x] = self::poleT(self::s($post, 'podnadpis'), $stary['podnadpis'] ?? null, 'Malý text vedľa nadpisu', 0, self::NADPIS); $e($x);
                if ($pod !== '' && $nad === '') $e('Malý text vedľa nadpisu sa ukáže len pri nadpise. Napíšte aj nadpis, alebo malý text vymažte.');
                [$poz, $x] = self::poleT(self::s($post, 'poznamka'), $stary['poznamka'] ?? null, 'Poznámka pod cenníkom', 0, self::POLOZKA); $e($x);
                $r = is_array($post['r'] ?? null) ? $post['r'] : [];
                $rows = []; $n = 0;
                foreach (self::poradie($post['poradie'] ?? []) as $k) {
                    $x = is_array($r[$k] ?? null) ? $r[$k] : [];
                    if (!empty($x['zmazat'])) continue;
                    $s = self::stary($k, $stary['polozky'] ?? []);
                    $na = self::s($x, 'nazov'); $po = self::s($x, 'pozn'); $ce = self::s($x, 'cena');
                    if (trim($na . $po . $ce) === '') continue;
                    $n++;
                    [$na, $y] = self::poleT($na, $s['nazov'] ?? null, 'Názov výrobku', 1, self::POLOZKA); $e($y, "Riadok $n: ");
                    [$po, $y] = self::poleT($po, $s['pozn'] ?? null, 'Text pod názvom', 0, self::POLOZKA); $e($y, "Riadok $n: ");
                    if ($s !== null && self::rovnake($ce, (string)($s['cena'] ?? ''))) $ce = $s['cena'];
                    elseif (($c = self::cena($ce)) === null) $e('Cenu pri „' . self::bezTucneho($na) . '“ sa nedá prečítať. ' . self::VETA_CENA);
                    else $ce = Typografia::txt($c);
                    $rows[] = ['nazov' => $na, 'pozn' => $po, 'cena' => $ce];
                }
                if (!$rows) $e('Cenník musí mať aspoň jeden riadok s názvom a cenou. Ak ho na stránke nechcete, ťuknite Odstrániť túto časť.');
                if (count($rows) > self::RIADKOV) $e('Cenník môže mať najviac ' . self::RIADKOV . ' riadkov.');
                $b = ['typ' => 'cennik'] + ($nad !== '' ? ['nadpis' => $nad] : []) + ($pod !== '' && $nad !== '' ? ['podnadpis' => $pod] : []) + ['polozky' => $rows] + ($poz !== '' ? ['poznamka' => $poz] : []);
                return [$b, $chyba];
            case 'tabulka':
                $stare = $stary['riadky'] ?? [];
                $stlpce = 0;
                foreach ($stare[0] ?? [] as $c) $stlpce += max(1, (int)($c['cs'] ?? 1));
                $stlpce = $stlpce ?: 2;
                $t = is_array($post['t'] ?? null) ? $post['t'] : [];
                $rows = []; $n = 0;
                foreach (self::poradie($post['poradie'] ?? []) as $k) {
                    $x = is_array($t[$k] ?? null) ? $t[$k] : [];
                    if (!empty($x['zmazat'])) continue;
                    $s = self::stary($k, $stare);
                    $vzor = $s ?? array_fill(0, $stlpce, ['t' => '']);
                    if ($s === null && trim(implode('', array_map(fn($i) => self::s($x, (string)$i), array_keys($vzor)))) === '') continue;
                    $n++; $riadok = [];
                    foreach ($vzor as $i => $c) {
                        [$c['t'], $y] = self::poleT(self::s($x, (string)$i), $s !== null ? ($c['t'] ?? '') : null, 'Bunka', 0, self::BUNKA); $e($y, "Riadok $n: ");
                        $riadok[] = $c;
                    }
                    $rows[] = $riadok;
                }
                if (!$rows) $e('Tabuľka musí mať aspoň jeden riadok. Ak ju na stránke nechcete, ťuknite Odstrániť túto časť.');
                if (count($rows) > self::RIADKOV) $e('Tabuľka môže mať najviac ' . self::RIADKOV . ' riadkov.');
                return [['typ' => 'tabulka', 'riadky' => $rows], $chyba];
            case 'fotky':
                $fotky = self::fotkyZFormulara($stary['fotky'] ?? [], $post['f'] ?? [], self::poradie($post['poradie'] ?? []), true, $e);
                [$p, $x] = self::pole(self::s($post, 'foto_popis'), null, 'Popis novej fotky', 0, self::POLOZKA); $e($x);
                if ($chyba === null) {
                    // nové fotky (viac naraz): prvá dostane popis z poľa Popis novej fotky, ostatné sú bez popisu
                    [$nove, $x, self::$upozornenia] = Nahravky::fotky($post, $files, 'foto', $miesto, 'clanok', $p !== '' ? $p : $nazov, $prazdne ? 1 : self::FOTIEK);
                    $e($x);
                    if ($chyba === null && $nove && $prazdne) $fotky = [];   // jeden obrázok (leták Schiedel): nový nahradí starý
                    if ($chyba === null && count($fotky) + count($nove) > self::FOTIEK) $e('Časť môže mať najviac ' . self::FOTIEK . ' fotiek. Ďalšie fotky pridajte do novej časti Fotky.');
                    if ($chyba === null) foreach ($nove as $i => $o) $fotky[] = self::fotkaBloku($o, $i === 0 ? $p : '');
                }
                if (!$fotky && !$prazdne) $e('Tu musí ostať aspoň jedna fotka. Ak túto časť na stránke nechcete, ťuknite Odstrániť túto časť.');
                return [['typ' => 'fotky', 'fotky' => $fotky], $chyba];
            case 'pdf':
                $odkazy = self::pdfZFormulara($stary['odkazy'] ?? [], $post['o'] ?? [], self::poradie($post['poradie'] ?? []), $e);
                [$p, $x] = self::poleT(self::s($post, 'pdf_text'), null, 'Text odkazu na nové PDF', 0, self::POLOZKA); $e($x);
                if ($chyba === null) {
                    [$f, $x] = Nahravky::pdf($post, $files, 'pdf', $miesto, $p !== '' ? $p : $nazov); $e($x);
                    if ($f !== null && count($odkazy) >= self::ODKAZOV) $e('Časť môže mať najviac ' . self::ODKAZOV . ' odkazov na PDF.');
                    elseif ($f !== null) {
                        $dat = $f['datum'] ? Kontrola::datum($f['datum']) : null;
                        $odkazy[] = ['subor' => $f['subor'], 'text' => $p !== '' ? $p : Typografia::txt("$nazov (PDF" . ($dat ? ", $dat" : '') . ')')];
                    }
                }
                if (!$odkazy) $e('Tu musí ostať aspoň jeden odkaz na PDF. Ak túto časť na stránke nechcete, ťuknite Odstrániť túto časť.');
                return [['typ' => 'pdf', 'odkazy' => $odkazy], $chyba];
            case 'vyrobky':
                $styl = in_array($stary['styl'] ?? '', self::STYLY, true) ? $stary['styl'] : 'prods';
                $stare = $stary['polozky'] ?? [];
                $v = is_array($post['v'] ?? null) ? $post['v'] : [];
                $pol = []; $n = 0; $nahrat = [];
                foreach (self::poradie($post['poradie'] ?? []) as $k) {
                    $x = is_array($v[$k] ?? null) ? $v[$k] : [];
                    if (!empty($x['zmazat'])) continue;
                    $s = self::stary($k, $stare);
                    // nová fotka výrobku: značka už nahratej fotky (vf_t[kľúč]) alebo súbor poslaný priamo (vf[kľúč])
                    $subor = Nahravky::suboryPola($files, 'vf', $k) || (is_array($post['vf_t'] ?? null) && !empty($post['vf_t'][$k]));
                    if ($s === null && trim(self::s($x, 'nazov') . self::s($x, 'text') . self::s($x, 'zoznam')) === '' && !$subor) continue;
                    $n++; $kde = "Výrobok $n: ";
                    $it = $s ?? ['druh' => $styl === 'arts' ? 'clanok' : 'karta', 'nazov' => null, 'nadpis' => $stare[0]['nadpis'] ?? 'h3', 'fotky' => [], 'texty' => [], 'zoznam' => [], 'parametre' => [], 'pdf' => []];
                    [$na, $y] = self::poleT(self::s($x, 'nazov'), $s !== null ? (string)($s['nazov'] ?? '') : null, 'Názov', 0, self::NADPIS); $e($y, $kde);
                    $it['nazov'] = $na !== '' ? $na : null;
                    $stareT = array_map(fn($t) => (string)($t['t'] ?? ''), $it['texty']);
                    [$od, $y] = self::odseky(self::s($x, 'text'), $stareT, 'Text', self::ODSEK, self::ODSEKOV, false, true); $e($y, $kde);
                    $texty = [];
                    foreach ($od as $o) {
                        $st = false;
                        foreach ($it['texty'] as $t) if (($t['t'] ?? null) === $o && !empty($t['stitok'])) $st = true;
                        $texty[] = ['t' => $o] + ($st ? ['stitok' => true] : []);
                    }
                    $it['texty'] = $texty;
                    [$it['zoznam'], $y] = self::odseky(self::s($x, 'zoznam'), $it['zoznam'], 'Zoznam', self::POLOZKA, self::RIADKOV, true, true); $e($y, $kde);
                    $par = []; $sp = $it['parametre'];
                    foreach (is_array($x['par'] ?? null) ? $x['par'] : [] as $pk => $pr) {
                        if (!is_array($pr) || !empty($pr['zmazat'])) continue;
                        $sv = preg_match('/^r(\d{1,3})$/', (string)$pk, $mm) ? ($sp[(int)$mm[1]] ?? null) : null;
                        $pn = self::s($pr, 'n'); $ph = self::s($pr, 'h');
                        if (trim($pn . $ph) === '') continue;
                        [$pn, $y] = self::poleT($pn, $sv[0] ?? null, 'Názov parametra', 1, self::PARAMETER); $e($y, $kde);
                        [$ph, $y] = self::poleT($ph, $sv[1] ?? null, 'Hodnota parametra', 0, self::PARAMETER); $e($y, $kde);
                        $par[] = [$pn, $ph];
                    }
                    $it['parametre'] = $par;
                    $it['fotky'] = self::fotkyZFormulara($it['fotky'], $x['f'] ?? [], null, $it['druh'] === 'clanok', $e, $kde);
                    $it['pdf'] = self::pdfZFormulara($it['pdf'], $x['pdf'] ?? [], null, $e, $kde);
                    if ($subor) {
                        if (count($it['fotky']) >= self::FOTIEK) $e('Výrobok môže mať najviac ' . self::FOTIEK . ' fotiek.', $kde);
                        $nahrat[] = [count($pol), $k];
                    }
                    $pol[] = $it;
                }
                if (!$pol) $e('Tu musí ostať aspoň jeden výrobok. Ak túto časť na stránke nechcete, ťuknite Odstrániť túto časť.');
                if (count($pol) > self::RIADKOV) $e('Časť môže mať najviac ' . self::RIADKOV . ' výrobkov.');
                foreach ($nahrat as [$i, $k]) {
                    if ($chyba !== null) break;
                    [$nove, $x, $var] = Nahravky::fotky($post, $files, 'vf', $miesto, 'clanok', (string)($pol[$i]['nazov'] ?? $nazov), 1, $k);
                    self::$upozornenia = array_merge(self::$upozornenia, $var);
                    if ($x !== null) $e($x, 'Výrobok ' . ($i + 1) . ': ');
                    foreach ($nove as $o) $pol[$i]['fotky'][] = self::fotkaBloku($o, self::bezTucneho((string)($pol[$i]['nazov'] ?? '')));
                }
                return [['typ' => 'vyrobky', 'styl' => $styl, 'polozky' => $pol], $chyba];
        }
        return [$stary, 'Táto časť stránky sa nedá upraviť.'];
    }

    /** Fotky z formulára: len uložené fotky (podľa poradového čísla), s novým popisom, v novom poradí, bez odstránených.
     *  Fotka, ktorej číslo formulár neposlal, ostane na konci (nič sa nestratí potichu). $popisok: pôvodná fotka má popis
     *  pod fotkou (figcaption); inak sa mení jej alternatívny text. */
    private static function fotkyZFormulara(array $stare, $f, ?array $poradie, bool $popisok, callable $e, string $kde = ''): array
    {
        $f = is_array($f) ? $f : [];
        $kluce = $poradie ?? array_map('strval', array_keys($f));
        $von = []; $pouzite = [];
        foreach ($kluce as $k) {
            if (!preg_match('/^r(\d{1,3})$/', (string)$k, $m) || !isset($stare[(int)$m[1]]) || isset($pouzite[(int)$m[1]])) continue;
            $i = (int)$m[1]; $pouzite[$i] = 1;
            $x = is_array($f[$k] ?? null) ? $f[$k] : [];
            if (!empty($x['zmazat'])) continue;
            $foto = $stare[$i];
            $pole = ($foto['zdroj'] ?? '') === 'sprava' ? 'popis' : ($popisok ? 'popis' : 'alt');
            if (array_key_exists('popis', $x)) {
                $stary = isset($foto[$pole]) ? (string)$foto[$pole] : null;
                // popis pod pôvodnou fotkou (figcaption) sa vykresľuje s tučným písmom; opis obrázka a popis nahratej fotky nie
                $tucne = $pole === 'popis' && ($foto['zdroj'] ?? '') !== 'sprava';
                [$p, $y] = self::pole(self::s($x, 'popis'), $stary, 'Popis fotky', 0, self::POLOZKA, $tucne); $e($y, $kde);
                if ($pole === 'popis' && ($foto['zdroj'] ?? '') !== 'sprava' && $p === '') unset($foto['popis']); else $foto[$pole] = $p;
                // pôvodná fotka s rovnakým textom v opise obrázka a v popise pre lupu (Akciový leták): nový popis platí aj tam
                if ($pole === 'popis' && ($foto['zdroj'] ?? '') !== 'sprava' && $p !== '' && $p !== $stary)
                    foreach (['alt', 'cap'] as $k) if (isset($foto[$k]) && $stary !== null && $foto[$k] === self::naFormular($stary)) $foto[$k] = self::naFormular($p);
            }
            $von[] = $foto;
        }
        foreach ($stare as $i => $foto) if (!isset($pouzite[$i])) $von[] = $foto;
        return $von;
    }

    /** Odkazy na PDF z formulára: len uložené (podľa poradového čísla), s novým textom, bez odstránených. */
    private static function pdfZFormulara(array $stare, $o, ?array $poradie, callable $e, string $kde = ''): array
    {
        $o = is_array($o) ? $o : [];
        $kluce = $poradie ?? array_map('strval', array_keys($o));
        $von = []; $pouzite = [];
        foreach ($kluce as $k) {
            if (!preg_match('/^r(\d{1,3})$/', (string)$k, $m) || !isset($stare[(int)$m[1]]) || isset($pouzite[(int)$m[1]])) continue;
            $i = (int)$m[1]; $pouzite[$i] = 1;
            $x = is_array($o[$k] ?? null) ? $o[$k] : [];
            if (!empty($x['zmazat'])) continue;
            $p = $stare[$i];
            if (array_key_exists('text', $x)) { [$p['text'], $y] = self::poleT(self::s($x, 'text'), (string)($p['text'] ?? ''), 'Text odkazu', 2, self::POLOZKA); $e($y, $kde); }
            $von[] = $p;
        }
        foreach ($stare as $i => $p) if (!isset($pouzite[$i])) $von[] = $p;
        return $von;
    }

    // ---------- rozbor ----------
    private static function zle(string $pravidlo, string $kus, int $bajt = -1): BlokyChyba
    {
        $kus = mb_substr(preg_replace('/\s+/u', ' ', mb_convert_encoding($kus, 'UTF-8', 'UTF-8')), 0, 80);
        return new BlokyChyba("$pravidlo: $kus (bajt " . ($bajt >= 0 ? $bajt : self::$bajt) . ')');
    }

    /** [[oddeľovač pred prvkom, prvok, bajt], …]; text mimo prvkov (okrem oddeľovačov) je chyba. */
    private static function prvky(string $c, int $posun): array
    {
        preg_match_all('#<(/?)([a-z0-9]+)([^>]*)>#', $c, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $von = []; $d = 0; $start = 0; $last = 0; $sep = '';
        foreach ($m as $x) {
            if (in_array($x[2][0], self::VOID, true)) continue;
            $poz = $x[0][1]; $koniec = $poz + strlen($x[0][0]);
            if ($x[1][0] === '') {
                if ($d === 0) { $sep = substr($c, $last, $poz - $last); $start = $poz; }
                $d++;
            } else {
                $d--;
                if ($d < 0) throw self::zle('koniec značky bez začiatku', substr($c, $poz), $posun + $poz);
                if ($d === 0) { $von[] = [$sep, substr($c, $start, $koniec - $start), $posun + $start]; $last = $koniec; }
            }
        }
        if ($d !== 0) throw self::zle('neuzavretá značka', substr($c, $start), $posun + $start);
        if ($last < strlen($c)) throw self::zle('text za posledným prvkom', substr($c, $last), $posun + $last);
        return $von;
    }

    private static function bloky(string $c, int $posun): array
    {
        $el = self::prvky($c, $posun);
        $bl = []; $ids = [];
        $nove = function (array $b) use (&$ids): array { $id = self::noveId($ids); $ids[] = $id; return ['id' => $id] + $b; };
        for ($i = 0, $n = count($el); $i < $n; $i++) {
            [$sep, $e, self::$bajt] = $el[$i];
            if ($i === 0 && $sep !== '') throw self::zle('text pred prvým prvkom', $sep);
            if ($i > 0) {
                if ($sep === "\n\n") $bl[] = $nove(['typ' => 'medzera']);
                elseif ($sep !== "\n") throw self::zle('oddeľovač ' . json_encode($sep, JSON_UNESCAPED_UNICODE), $e);
            }
            $b = self::blok($e);
            // cenník: veľký nadpis tesne pred ním (bez oddeľovača) a poznámka hneď za ním patria k nemu
            if ($b['typ'] === 'nadpis' && $b['velkost'] === 1 && $i + 1 < $n && $el[$i + 1][0] === '' && str_starts_with($el[$i + 1][1], '<div class="cennik">')) {
                self::$bajt = $el[$i + 1][2];
                $c2 = self::blok($el[$i + 1][1]);
                $c2 = ['typ' => 'cennik', 'nadpis' => $b['text']] + (isset($b['podnadpis']) ? ['podnadpis' => $b['podnadpis']] : []) + $c2;
                $b = $c2; $i++;
            }
            if ($b['typ'] === 'cennik' && $i + 1 < $n && $el[$i + 1][0] === "\n" && str_starts_with($el[$i + 1][1], '<p class="txt rv">')) {
                self::$bajt = $el[$i + 1][2];
                $p = self::blok($el[$i + 1][1]);
                $b['poznamka'] = $p['odseky'][0]; $i++;
            }
            $bl[] = $nove($b);
        }
        if (count($bl) > self::BLOKOV) throw self::zle('priveľa blokov (' . count($bl) . ')', '', $posun);
        return $bl;
    }

    /** Bloky stránky katalógu: všetky oddelené tým istým oddeľovačom ('' na kategóriách, nový riadok na ostatných);
     *  prázdny riadok (medzera) ani iný oddeľovač nie je. Vráti [bloky, spoj]. */
    private static function blokyKatalogu(string $c, int $posun): array
    {
        $el = self::prvky($c, $posun);
        $bl = []; $ids = []; $seps = [];
        for ($i = 0, $n = count($el); $i < $n; $i++) {
            [$sep, $e, self::$bajt] = $el[$i];
            if ($i === 0 && $sep !== '') throw self::zle('text pred prvým prvkom', $sep);
            if ($i > 0) $seps[$sep] = true;
            $b = self::blok($e);
            if ($b['typ'] === 'nadpis' && $b['velkost'] === 1 && $i + 1 < $n && $el[$i + 1][0] === '' && str_starts_with($el[$i + 1][1], '<div class="cennik">')) {
                self::$bajt = $el[$i + 1][2];
                $c2 = self::blok($el[$i + 1][1]);
                $b = ['typ' => 'cennik', 'nadpis' => $b['text']] + (isset($b['podnadpis']) ? ['podnadpis' => $b['podnadpis']] : []) + $c2; $i++;
            }
            if ($b['typ'] === 'cennik' && $i + 1 < $n && $el[$i + 1][0] === "\n" && str_starts_with($el[$i + 1][1], '<p class="txt rv">')) {
                self::$bajt = $el[$i + 1][2];
                $b['poznamka'] = self::blok($el[$i + 1][1])['odseky'][0]; $i++;
            }
            $ids[] = $id = self::noveId($ids);
            $bl[] = ['id' => $id] + $b;
        }
        $seps = array_keys($seps);
        if (count($seps) > 1 || ($seps && !in_array((string)$seps[0], ['', "\n"], true))) throw self::zle('oddeľovače blokov ' . json_encode(array_map('strval', $seps), JSON_UNESCAPED_UNICODE), '', $posun);
        if (count($bl) > self::BLOKOV) throw self::zle('priveľa blokov (' . count($bl) . ')', '', $posun);
        return [$bl, $seps ? (string)$seps[0] : "\n"];
    }

    /** Karty značiek (blok znacky): fotka a logo, názov, krátky popis a celý sortiment (alebo len sortiment), odkaz na
     *  stránku značky v katalógu a na web výrobcu. */
    private static function znacky(string $e): array
    {
        if (!preg_match('#\A<div class="brands-grid">(.*)</div>\z#s', $e, $m)) throw self::zle('karty značiek', $e);
        $L = self::limity('katalog');
        $pol = []; $ids = [];
        foreach (self::prvky($m[1], self::$bajt) as [$sep, $a]) {
            if ($sep !== '') throw self::zle('medzera medzi kartami značiek', $a);
            if (!preg_match('#\A<article class="znacka( bez)? rv">(.*?)<div class="bt"><h3>([^<]*)</h3>(.*)<div class="zl">(.*)</div></div></article>\z#s', $a, $mm, PREG_UNMATCHED_AS_NULL)) throw self::zle('karta značky', $a);
            [, $bez, $media, $nazov, $telo, $zl] = $mm;
            [$foto, $logo] = self::mediaZnacky($media);
            $ids[] = $id = self::noveIdPolozky('z', $ids);
            $it = ['id' => $id, 'nazov' => self::text($nazov, self::NADPIS)];
            if (preg_match('#\A<p class="lede">([^<]*)</p><details><summary>Celý sortiment</summary><p>([^<]*)</p></details>\z#', $telo, $t)) {
                $it['popis'] = self::text($t[1], $L['znacka_popis']); $it['sortiment'] = self::text($t[2], $L['sortiment']);
            } elseif (preg_match('#\A<p>([^<]*)</p>\z#', $telo, $t)) {
                $it['popis'] = null; $it['sortiment'] = self::text($t[1], $L['sortiment']);
            } else throw self::zle('text karty značky', $telo);
            $it['foto'] = $foto; $it['logo'] = $logo;
            if (($bez !== null) !== ($foto === null && $logo === null)) $it['bez'] = $bez !== null;
            if (!preg_match('#\A(?:<a class="btn small primary" href="([^"]+)">Podrobnosti a výrobky</a>)?(?:<a class="site" href="([^"]+)" target="_blank" rel="noopener">Web výrobcu</a>)?\z#', $zl, $z, PREG_UNMATCHED_AS_NULL)) throw self::zle('odkazy karty značky', $zl);
            $it['stranka'] = null;
            if ($z[1] !== null) {
                if (!str_starts_with($z[1], self::$pre) || !preg_match('#\Akatalog/[a-z0-9/-]+\.html\z#', $c = substr($z[1], strlen(self::$pre))) || str_contains($c, '..')) throw self::zle('odkaz karty značky na stránku', $zl);
                $it['stranka'] = $c;
            }
            $it['web'] = null;
            if ($z[2] !== null) {
                $w = html_entity_decode($z[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!self::jeUrl($w) || Pomocne::e($w) !== $z[2]) throw self::zle('web výrobcu', $zl);
                $it['web'] = $w;
            }
            $pol[] = $it;
        }
        return ['typ' => 'znacky', 'polozky' => self::najviac($pol, 'kariet značiek')];
    }

    /** Fotka a logo karty značky: [fotka alebo null, logo alebo null]. */
    private static function mediaZnacky(string $s): array
    {
        if ($s === '') return [null, null];
        $zimg = '<img src="([^"]+)" alt="([^"]*)" loading="lazy" decoding="async"(?: width="(\d+)" height="(\d+)")?>';
        $limg = '<img class="lg" src="([^"]+)" alt="([^"]*)" loading="lazy"(?: width="(\d+)" height="(\d+)")?>';
        $obr = fn($src, $alt, $w, $h, $ctx) => ['src' => self::cesta($src, $ctx), 'alt' => self::atribut($alt)] + ($w !== null ? ['w' => (int)$w, 'h' => (int)$h] : []);
        if (preg_match('#\A<div class="zm logo">' . $limg . '</div>\z#', $s, $m, PREG_UNMATCHED_AS_NULL)) return [null, $obr($m[1], $m[2], $m[3], $m[4], $s)];
        if (!preg_match('#\A<div class="zm (contain|cover)">(?:<picture><source type="image/avif" srcset="([^"]+)">' . $zimg . '</picture>|' . $zimg . ')(?:<div class="badge">' . $limg . '</div>)?</div>\z#', $s, $m, PREG_UNMATCHED_AS_NULL)) throw self::zle('fotka karty značky', $s);
        $f = $m[3] !== null ? $obr($m[3], $m[4], $m[5], $m[6], $s) : $obr($m[7], $m[8], $m[9], $m[10], $s);
        $f['fit'] = $m[1];
        if ($m[2] !== null) $f['avif'] = self::cesta($m[2], $s);
        $l = ($m[11] ?? null) !== null ? $obr($m[11], $m[12], $m[13], $m[14], $s) : null;
        return [$f, $l];
    }

    private static function blok(string $e): array
    {
        if (self::$katalog && str_starts_with($e, '<div class="brands-grid">')) return self::znacky($e);
        if (self::$katalog && preg_match('#\A<div class="logos rv">(.*)</div>\z#s', $e, $m)) {
            if (!preg_match('#\A(?:' . self::IMGWRAP . ')+\z#', $m[1])) throw self::zle('logá', $e);
            $f = array_map(fn($x) => self::obrazok($x, ''), self::vsetky('#' . self::IMGWRAP . '#', $m[1], true));
            foreach ($f as $x) if ($x['lupa'] !== 'span') throw self::zle('logo s lupou', $e);
            return ['typ' => 'loga', 'fotky' => $f];
        }
        if (preg_match('#\A<h2 class="sh rv"><span class="dr"><span>([^<]*)</span></span>(?:<small>([^<]*)</small>)?</h2>\z#', $e, $m, PREG_UNMATCHED_AS_NULL))
            return ['typ' => 'nadpis', 'velkost' => 1, 'text' => self::text($m[1], self::NADPIS)] + ($m[2] !== null ? ['podnadpis' => self::text($m[2], self::NADPIS)] : []);
        if (preg_match('#\A<h2 class="sh rv h3"><span>([^<]*)</span></h2>\z#', $e, $m))
            return ['typ' => 'nadpis', 'velkost' => 2, 'text' => self::text($m[1], self::NADPIS)];
        if (preg_match('#\A<h3 class="sh rv"><span>([^<]*)</span></h3>\z#', $e, $m))
            return ['typ' => 'nadpis', 'velkost' => 3, 'text' => self::text($m[1], self::NADPIS)];
        if (preg_match('#\A<div class="txt rv">((?:<p>.*?</p>)+)</div>\z#s', $e, $m))
            return ['typ' => 'text', 'obal' => 'div', 'odseky' => array_map(fn($x) => self::text($x, self::ODSEK), self::vsetky('#<p>(.*?)</p>#s', $m[1]))];
        if (preg_match('#\A<p class="txt rv">(.*)</p>\z#s', $e, $m))
            return ['typ' => 'text', 'obal' => 'p', 'odseky' => [self::text($m[1], self::ODSEK)]];
        if (preg_match('#\A<ul class="ticks rv">((?:<li>.*?</li>)+)</ul>\z#s', $e, $m))
            return ['typ' => 'zoznam', 'polozky' => self::najviac(array_map(fn($x) => self::text($x, self::$katalog ? self::limity('katalog')['polozka'] : self::POLOZKA), self::vsetky('#<li>(.*?)</li>#s', $m[1])), 'položiek zoznamu')];
        if (preg_match('#\A<div class="cennik">(.*)</div>\z#s', $e, $m)) {
            $r = '<article class="cen rv"><div><b>([^<]*)</b><span>([^<]*)</span></div><strong>([^<]*)</strong></article>';
            if (!preg_match('#\A(?:' . $r . ')+\z#', $m[1])) throw self::zle('cenník', $e);
            preg_match_all('#' . $r . '#', $m[1], $mm, PREG_SET_ORDER);
            return ['typ' => 'cennik', 'polozky' => self::najviac(array_map(fn($x) => ['nazov' => self::text($x[1], self::POLOZKA), 'pozn' => self::text($x[2], self::POLOZKA), 'cena' => self::text($x[3], self::CENA)], $mm), 'riadkov cenníka')];
        }
        if (preg_match('#\A<div class="figs rv n(\d)">((?:<figure .*?</figure>)+)</div>\z#s', $e, $m)) {
            $f = array_map([self::class, 'figura'], self::vsetky('#<figure .*?</figure>#s', $m[2], true));
            if ((int)$m[1] !== min(count($f), 4)) throw self::zle('trieda n' . $m[1] . ' pri ' . count($f) . ' fotkách', $e);
            return ['typ' => 'fotky', 'fotky' => $f];
        }
        if (preg_match('#\A<div class="pdfs rv">(.*)</div>\z#s', $e, $m))
            return ['typ' => 'pdf', 'odkazy' => self::pdfky($m[1], $e)];
        if (preg_match('#\A<div class="scroll rv"><table class="tbl">(.*)</table></div>\z#s', $e, $m)) {
            $riadky = [];
            if (!preg_match('#\A(?:<tr>.*?</tr>)+\z#s', $m[1])) throw self::zle('tabuľka', $e);
            foreach (self::vsetky('#<tr>(.*?)</tr>#s', $m[1]) as $tr) {
                $bunka = '<(td|th)(?: colspan=(\d+))?(?: rowspan=(\d+))?>(.*?)</\1>';
                if ($tr !== '' && !preg_match('#\A(?:' . $bunka . ')+\z#s', $tr)) throw self::zle('riadok tabuľky', $tr);
                preg_match_all('#' . $bunka . '#s', $tr, $mm, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
                $riadky[] = array_map(fn($x) => ['t' => self::text($x[4], self::BUNKA)] + ($x[1] === 'th' ? ['h' => true] : []) + (($x[2] ?? '') !== '' ? ['cs' => (int)$x[2]] : []) + (($x[3] ?? '') !== '' ? ['rs' => (int)$x[3]] : []), $mm);
            }
            return ['typ' => 'tabulka', 'riadky' => self::najviac($riadky, 'riadkov tabuľky')];
        }
        if (preg_match('#\A<div class="(prods|prods noimg|arts)">(.*)</div>\z#s', $e, $m)) {
            $pol = [];
            foreach (self::prvky($m[2], self::$bajt) as [$sep, $x]) {
                if ($sep !== '') throw self::zle('medzera medzi výrobkami', $x);
                $pol[] = self::vyrobok($x);
            }
            if (self::$katalog) { $ids = []; foreach ($pol as &$x) { $ids[] = $id = self::noveIdPolozky('v', $ids); $x = ['id' => $id] + $x; } unset($x); }
            return ['typ' => 'vyrobky', 'styl' => $m[1], 'polozky' => self::najviac($pol, 'výrobkov')];
        }
        throw self::zle('neznámy blok', $e);
    }

    /** Všetky výskyty prvej skupiny (alebo celej zhody). */
    private static function vsetky(string $rx, string $s, bool $cele = false): array
    {
        preg_match_all($rx, $s, $m);
        return $m[$cele ? 0 : 1];
    }

    private static function najviac(array $a, string $co): array
    {
        if (count($a) > self::RIADKOV) throw self::zle("priveľa $co (" . count($a) . ')', '');
        return $a;
    }

    /** Text z HTML: obyčajný text a <strong>…</strong> (→ **…**), hviezdička v texte → \* (na webe ostane hviezdičkou).
     *  Iná značka, znaky < > { } \ alebo riadiace znaky v texte sú chyba (správa ich do textu nedovolí napísať,
     *  data_sprava.py ich odmietne). Dĺžka sa ráta tak, ako text vidí majiteľ (hviezdička je jeden znak). */
    private static function text(string $h, int $max): string
    {
        if (preg_match('#<(?!/?strong>)#', $h)) throw self::zle('nepovolená značka v texte', $h);
        $casti = preg_split('#(</?strong>)#', $h, -1, PREG_SPLIT_DELIM_CAPTURE);
        $von = ''; $otvorene = false;
        foreach ($casti as $k => $x) {
            if ($k % 2 === 1) {
                if (($x === '<strong>') === $otvorene) throw self::zle('nespárované <strong>', $h);
                $otvorene = !$otvorene; $von .= '**'; continue;
            }
            $t = html_entity_decode($x, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/[<>{}\\\\\x00-\x1F\x7F]/', $t) || !mb_check_encoding($t, 'UTF-8')) throw self::zle('nepovolený znak v texte', $h);
            if ($k > 0 && $otvorene && $t === '') throw self::zle('prázdne tučné písmo', $h);
            $von .= str_replace('*', '\\*', $t);
        }
        if ($otvorene) throw self::zle('nespárované <strong>', $h);
        if (mb_strlen(self::naFormular($von)) > $max) throw self::zle("text dlhší ako $max znakov", $h);
        return $von;
    }

    /** Text atribútu (alt, data-cap). */
    private static function atribut(string $h): string
    {
        $t = html_entity_decode($h, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/[<>{}\\\\\x00-\x1F\x7F]/', $t) || mb_strlen($t) > self::POLOZKA) throw self::zle('nepovolený text v atribúte', $h);
        return $t;
    }

    private static function cesta(string $u, string $ctx): string
    {
        if (!str_starts_with($u, self::$pre)) throw self::zle('cesta mimo webu', $u);
        $c = substr($u, strlen(self::$pre));
        if (!preg_match(self::CESTA, $c) || str_contains($c, '..')) throw self::zle('nepovolená cesta k súboru', $ctx);
        return $c;
    }

    /** Obrázok v troch pôvodných obaloch: odkaz s triedou (a), odkaz s popisom pre lupu (cap), span s triedou (span). */
    private static function obrazok(string $s, string $poz): array
    {
        foreach (['a' => '<a href="([^"]+)" data-lb="1" class="' . $poz . '">' . self::IMG . '</a>', 'cap' => '<a href="([^"]+)" data-lb="1" data-cap="([^"]*)">' . self::IMG . '</a>',
                  'span' => '<span class="' . $poz . '">' . self::IMG . '</span>'] as $druh => $rx) {
            if (!preg_match('#\A' . $rx . '\z#', $s, $m)) continue;
            $cap = null;
            if ($druh === 'a') [, $href, $src, $alt, $q, $w, $h] = $m;
            elseif ($druh === 'cap') [, $href, $cap, $src, $alt, $q, $w, $h] = $m;
            else { [, $src, $alt, $q, $w, $h] = $m; $href = $src; }
            if ($href !== $src) throw self::zle('odkaz obrázka vedie inam ako obrázok', $s);
            $f = ['src' => self::cesta($src, $s), 'w' => (int)$w, 'h' => (int)$h, 'alt' => self::atribut($alt), 'lupa' => $druh];
            if ((string)$f['w'] !== $w || (string)$f['h'] !== $h) throw self::zle('rozmery obrázka', $s);
            if ($cap !== null) $f['cap'] = self::atribut($cap);
            if ($q === '"') $f['uvodzovky'] = true;
            return $f;
        }
        throw self::zle('obrázok', $s);
    }

    private static function figura(string $s): array
    {
        if (!preg_match('#\A<figure class="fig( wide)?">(' . self::IMGWRAP . ')(?:<figcaption>([^<]*)</figcaption>)?</figure>\z#', $s, $m, PREG_UNMATCHED_AS_NULL)) throw self::zle('fotka', $s);
        $f = self::obrazok($m[2], '');
        $f['siroka'] = $m[1] !== null;
        if ($m[3] !== null) $f['popis'] = self::text($m[3], self::POLOZKA);
        return $f;
    }

    private static function pdfky(string $s, string $ctx): array
    {
        if ($s !== '' && !preg_match('#\A(?:' . self::PDF . ')+\z#', $s)) throw self::zle('odkazy na PDF', $ctx);
        preg_match_all('#' . self::PDF . '#', $s, $m, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        // odkaz na dokument mimo webu (PDF u výrobcu) ostáva celou adresou; inak cesta k súboru webu
        $subor = fn(string $u) => self::jeUrl($d = html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ? $d : self::cesta($u, $ctx);
        return array_map(fn($x) => ['subor' => $subor($x[2]), 'text' => self::text($x[3], self::POLOZKA)] + ($x[1] !== null ? ['typ' => $x[1]] : []), $m);
    }

    /** Telo výrobku: odseky (aj štítok p.lbl), potom najviac raz zoznam, parametre a PDF v tomto poradí. */
    private static function telo(string $s): array
    {
        $b = ['texty' => [], 'zoznam' => [], 'parametre' => [], 'pdf' => []];
        $i = 0; $n = strlen($s); $stupen = -1; $poradie = ['zoznam' => 0, 'parametre' => 1, 'pdf' => 2];
        while ($i < $n) {
            if (!preg_match('#\G(?:<p( class="lbl")?>(.*?)</p>|<ul class="ticks">(.*?)</ul>|<dl class="params">(.*?)</dl>|<div class="pdfs">(.*?)</div>)#', $s, $m, PREG_UNMATCHED_AS_NULL, $i))
                throw self::zle('telo výrobku', substr($s, $i));
            $i += strlen($m[0]);
            if ($m[2] !== null) {
                if ($stupen >= 0) throw self::zle('poradie v tele výrobku', $m[0]);
                $b['texty'][] = ['t' => self::text($m[2], self::ODSEK)] + ($m[1] !== null ? ['stitok' => true] : []);
                continue;
            }
            $druh = $m[3] !== null ? 'zoznam' : ($m[4] !== null ? 'parametre' : 'pdf');
            if ($poradie[$druh] <= $stupen) throw self::zle('poradie v tele výrobku', $m[0]);
            $stupen = $poradie[$druh];
            if ($druh === 'zoznam') {
                if (!preg_match('#\A(?:<li>.*?</li>)+\z#', $m[3])) throw self::zle('zoznam výrobku', $m[0]);
                $b['zoznam'] = array_map(fn($x) => self::text($x, self::$katalog ? self::limity('katalog')['polozka'] : self::POLOZKA), self::vsetky('#<li>(.*?)</li>#', $m[3]));
            } elseif ($druh === 'parametre') {
                $r = '<div><dt>([^<]*)</dt><dd>((?:[^<]|<span class=na>neuvedené</span>)*)</dd></div>';
                if (!preg_match('#\A(?:' . $r . ')+\z#', $m[4])) throw self::zle('parametre výrobku', $m[0]);
                preg_match_all('#' . $r . '#', $m[4], $mm, PREG_SET_ORDER);
                foreach ($mm as $x) $b['parametre'][] = [self::text($x[1], self::PARAMETER), $x[2] === '<span class=na>neuvedené</span>' ? '' : self::text($x[2], self::PARAMETER)];
            } else $b['pdf'] = self::pdfky($m[5], $m[0]);
        }
        return $b;
    }

    private static function vyrobok(string $s): array
    {
        // výrobok bez fotky s dlaždicou (len katalóg): pozadie dlaždice, logo značky alebo začiatočné písmeno, názov aj v dlaždici
        if (self::$katalog && preg_match('#\A<article class="prod rv"><div class="prod-media"><div class="tile"(?: style="background-image:url\(([^)"]+)\)")?><div class="tile-in">(?:<img src="([^"]+)" alt="([^"]*)" loading="lazy"(?: width="(\d+)" height="(\d+)")?>|<span>([^<]*)</span>)<b>([^<]*)</b></div></div></div><div class="prod-body"><h3>([^<]*)</h3>(.*)</div></article>\z#s', $s, $m, PREG_UNMATCHED_AS_NULL)) {
            [, $bg, $ls, $la, $lw, $lh, $pism, $b1, $h3, $telo] = $m;
            if ($b1 !== $h3) throw self::zle('dlaždica: názov v dlaždici a v nadpise sa líšia', $s);
            $it = ['druh' => 'dlazdica', 'nazov' => self::text($h3, self::NADPIS), 'nadpis' => 'h3', 'fotky' => [], 'pozadie' => $bg !== null ? self::cesta($bg, $s) : null,
                   'logo' => $ls !== null ? ['src' => self::cesta($ls, $s), 'alt' => self::atribut($la)] + ($lw !== null ? ['w' => (int)$lw, 'h' => (int)$lh] : []) : null];
            if ($pism !== null && $pism !== Pomocne::e(mb_substr(preg_replace('/\*\*|\\\\/', '', $it['nazov']), 0, 1))) throw self::zle('dlaždica: písmeno', $s);
            return $it + self::telo($telo);
        }
        if (preg_match('#\A<article class="prod( icon( viac)?)? rv( step)?">(.*)</article>\z#s', $s, $m, PREG_UNMATCHED_AS_NULL)) {
            [, $ikona, $viac, $krok, $vn] = $m;
            $it = ['druh' => $ikona !== null ? 'ikona' : 'karta', 'fotky' => []];
            if ($ikona !== null) {
                if (!preg_match('#\A<div class="prod-icon">((?:' . self::IMGWRAP . ')+)</div><div class="prod-body">' . self::TIT . '?(.*)</div>\z#s', $vn, $mm, PREG_UNMATCHED_AS_NULL)) throw self::zle('výrobok s ikonou', $vn);
                $it['fotky'] = array_map(fn($x) => self::obrazok($x, ''), self::vsetky('#' . self::IMGWRAP . '#', $mm[1], true));
                if (($viac !== null) !== (count($it['fotky']) > 1)) throw self::zle('trieda viac pri ' . count($it['fotky']) . ' obrázkoch', $s);
                [$h3, $h2, $telo] = [$mm[2], $mm[3], $mm[4]];
            } else {
                if (!preg_match('#\A(?:<div class="prod-media">(' . self::IMGWRAP . ')(?:<div class="thumbs">((?:' . self::IMGWRAP . ')+)</div>)?</div>)?<div class="prod-body">' . self::TIT . '?(.*)</div>\z#s', $vn, $mm, PREG_UNMATCHED_AS_NULL)) throw self::zle('karta výrobku', $vn);
                if ($mm[1] !== null) $it['fotky'] = array_merge([self::obrazok($mm[1], 'main')], array_map(fn($x) => self::obrazok($x, 'th'), $mm[2] !== null ? self::vsetky('#' . self::IMGWRAP . '#', $mm[2], true) : []));
                [$h3, $h2, $telo] = [$mm[3], $mm[4], $mm[5]];
            }
            $it['nazov'] = $h3 !== null ? self::text($h3, self::NADPIS) : ($h2 !== null ? self::text($h2, self::NADPIS) : null);
            $it['nadpis'] = $h2 !== null ? 'h2' : 'h3';
            if (($krok !== null) !== ($it['nazov'] === null && $ikona === null)) throw self::zle('trieda step', $s);
            return $it + self::telo($telo);
        }
        if (preg_match('#\A<section class="art rv">' . self::TIT . '?(.*?)(?:<div class=figs>((?:<figure .*?</figure>)+)</div>)?</section>\z#s', $s, $m, PREG_UNMATCHED_AS_NULL)) {
            $it = ['druh' => 'clanok', 'nazov' => $m[1] !== null ? self::text($m[1], self::NADPIS) : ($m[2] !== null ? self::text($m[2], self::NADPIS) : null), 'nadpis' => $m[2] !== null ? 'h2' : 'h3',
                   'fotky' => $m[4] !== null ? array_map([self::class, 'figura'], self::vsetky('#<figure .*?</figure>#s', $m[4], true)) : []];
            return $it + self::telo($m[3]);
        }
        throw self::zle('výrobok', $s);
    }
}

/** Chyba rozboru (správa: dôvod pre programátora). */
final class BlokyChyba extends RuntimeException {}
