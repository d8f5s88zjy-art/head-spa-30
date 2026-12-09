<?php
// Krok katalog (vlna 6): celý katalóg výrobkov (42 podstránok a prehľad Katalóg) → data/katalog.json, oblasti okolo
// všetkého, čo sa na stránke katalógu mení: ld-omrvinky (omrvinky pre Google), hlava-stranky (omrvinky, malý nápis,
// nadpis, veta, veľká fotka), kat-bocny (bočný zoznam), kat-obsah (obsah v blokoch: karty značiek, logá, fotky, výrobky,
// texty, PDF, tabuľky), kat-podstranky (karty Podrobnejšie), novinky-kat (prázdna na stránkach značiek), kat-cta (veta
// Cenová ponuka s telefónom a e-mailom); na prehľade Katalóg kat-dlazdice (dlaždice kategórií) a kat-sortiment.
// Prevezme staršie oblasti kat-lede (veta pod nadpisom kategórie, oblasť hlava-stranky) a kat-obr-571 (leták Schiedel,
// oblasť kat-obsah; Migracia::NAHRADENE) – len keď sú presne ako vykreslenie z terajších údajov.
// - Strom stránok (názov v menu, rodič, poradie súrodencov) sa skladá raz z bočných zoznamov a omrviniek všetkých
//   stránok: každý údaj je ten, ktorý ukazuje väčšina stránok. Ručne zmenená stránka strom nepokazí, len sama neprejde
//   („bočný zoznam sa líši“) a ostane do bajtu, ako je.
// - Údaje sa vytvoria raz (prvé spustenie); neskôr krok len doplní obsah stránky, ktorá sa predtým nepripravila, a znova
//   obalí stránku, ktorú niekto nahral zo staršieho balíka, ak je presne ako vykreslenie z údajov. Existujúci kľúč sa
//   nikdy neprepíše.
// - Texty katalógu sú konečné (typografia sa nerobí pri vykreslení, ale pri uložení v správe), ako texty blokov.
defined('SPRAVA') || exit;

final class KrokKatalog extends KrokObal
{
    const VETA = 'Katalóg výrobkov sa dá upravovať celý: texty, fotky, PDF, karty značiek aj nové výrobky (Domov → Katalóg)';
    const OZNAM = 'Teraz zmeníte aj celý katalóg výrobkov: texty, fotky, PDF, karty značiek aj nové výrobky, a pás značiek na úvode (Domov → Katalóg).';
    /** Oblasti, ktoré krok pridáva na podstránke katalógu (v poradí na stránke). */
    const OBLASTI = ['ld-omrvinky', 'hlava-stranky', 'kat-bocny', 'kat-obsah', 'kat-podstranky', 'novinky-kat', 'kat-cta'];
    /** Čo sa na stránke líši od údajov: oblasť => veta dôvodu. */
    const DOVOD = ['ld-omrvinky' => 'omrvinky pre Google sa líšia od stromu katalógu', 'hlava-stranky' => 'vrch stránky (omrvinky, nadpis, veta, fotka) sa líši od údajov',
                   'kat-bocny' => 'bočný zoznam sa líši od stromu katalógu', 'kat-obsah' => 'obsah stránky sa líši od vykreslenia z údajov',
                   'kat-podstranky' => 'karty Podrobnejšie sa líšia od údajov', 'novinky-kat' => 'novinky v kategórii sa líšia od údajov', 'kat-cta' => 'veta Cenová ponuka s telefónom a e-mailom sa líši od údajov',
                   'kat-dlazdice' => 'dlaždice kategórií sa líšia od stromu katalógu', 'kat-sortiment' => 'text o sortimente sa líši od údajov'];
    const LD = '<script type="application/ld+json">{"@context": "https://schema.org", "@type": "BreadcrumbList"';

    /** Prvé vytvorenie údajov (všetky stránky katalógu z webu): ['K' => údaje bez obsahu stránok, 'obsah' => [cesta =>
     *  obsah stránky], 'zle' => [cesta => dôvod]]. Počíta sa raz za beh. */
    private ?array $vsetky = null;

    public function id(): string { return 'katalog'; }

    /** Stránky katalógu: zo stromu v údajoch, pred prípravou zo zoznamu oblastí balíka (sprava/kostry/oblasti.json). */
    public function stranky(array $D): array
    {
        $K = Vykreslenie::katalog($D);
        $s = $K ? array_column($K['stranky'], 'cesta') : self::zBalika();
        $s[] = 'katalog/index.html';
        return array_values(array_unique($s));
    }

    public static function zBalika(): array
    {
        $o = Ulozisko::citajJson(Nastavenie::w('sprava/kostry/oblasti.json'), []);
        return array_values(array_filter(array_keys($o), fn($p) => preg_match('#\Akatalog/[a-z0-9/-]+\.html\z#', $p) && $p !== 'katalog/index.html'));
    }

    // ---------- pomocné ----------
    /** Text z HTML (obsah prvku bez značiek): entity dekódované, bez znakov < > { } \ a riadiacich; null pri inom.
     *  Nezlomiteľné medzery ostávajú (text katalógu je konečný). */
    private static function t(string $h, int $max = 300): ?string
    {
        if (preg_match('/[<>]/', $h)) return null;
        $t = html_entity_decode($h, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/[<>{}\\\\\x00-\x1F\x7F]/', $t) || !mb_check_encoding($t, 'UTF-8') || mb_strlen($t) > $max) return null;
        return $t;
    }

    /** Odkaz stránky $p na stránku katalógu (relatívny) → cesta od koreňa, alebo null. */
    private static function odkaz(string $p, string $href): ?string
    {
        $pre = str_repeat('../', substr_count($p, '/'));
        if (!str_starts_with($href, $pre)) return null;
        $c = substr($href, strlen($pre));
        return preg_match('#\Akatalog/[a-z0-9/-]+\.html\z#', $c) && !str_contains($c, '..') ? $c : null;
    }

    /** Text bez značiek oblastí vlny 6 (stránka, ktorá ich už má, sa rozoberá ako pôvodná). */
    private static function bezZnaciek6(string $t): string
    {
        return preg_replace('/<!--\/?s:(ld-omrvinky|hlava-stranky|kat-bocny|kat-obsah|kat-podstranky|kat-cta|kat-dlazdice|kat-sortiment|pata-katalog)-->/', '', $t);
    }

    /** Pripravené fotky hore pre hĺbku stránky: HTML => názov (konštanty hlavicky). */
    private array $fotky = [];
    private function fotkaHore(array $D, string $p, string $h): ?string
    {
        $hl = substr_count($p, '/');
        if (!isset($this->fotky[$hl])) {
            $this->fotky[$hl] = [];
            foreach (array_keys($D['k']['hlavicky'] ?? []) as $spec) { $x = Vykreslenie::hlavicka_foto($D, (string)$spec, $p); if ($x !== '' && !isset($this->fotky[$hl][$x])) $this->fotky[$hl][$x] = (string)$spec; }
        }
        return $this->fotky[$hl][$h] ?? null;
    }

    // ---------- rozbor podstránky ----------
    /** Časti podstránky katalógu z textu bez CR a bez značiek prevzatých oblastí (kat-lede, kat-obr-571) a vlny 6:
     *  [časti, null] alebo [null, dôvod]. Časti: miesta (bajty v texte) a údaje: hlava, bocny (odkazy), bloky, spoj, subs,
     *  cta. */
    public function rozober(string $p, string $t, array $D): array
    {
        $ld = substr_count($t, self::LD);
        if ($ld !== 1) return [null, 'omrvinky pre Google nie sú na stránke práve raz'];
        $a = strpos($t, self::LD); $b = strpos($t, '</script>', $a);
        if ($b === false) return [null, 'omrvinky pre Google nemajú koniec'];
        $miesta = ['ld-omrvinky' => [$a, $b + 9]];
        if (substr_count($t, '<main id="obsah">' . "\n") !== 1 || substr_count($t, "\n</main>") !== 1) return [null, 'stránka nemá jednu časť <main>'];
        $z = strpos($t, '<main id="obsah">' . "\n") + 18; $k = strpos($t, "\n</main>");
        // vrch stránky (section.page-head) a za ním sekcia katalógu s bočným zoznamom, obsahom, kartami a výzvou
        $hl = self::koniecPrvku($t, $z);
        if ($hl === null || !str_starts_with(substr($t, $z, 26), '<section class="page-head')) return [null, 'vrch stránky (section.page-head) chýba alebo nemá koniec'];
        $miesta['hlava-stranky'] = [$z, $hl];
        $sek = '<section class="sec kat-page"><div class="wrap two">' . "\n";
        if (substr($t, $hl, strlen($sek)) !== $sek || substr($t, $k - 23, 23) !== "\n</div></div></section>") return [null, 'stavba stránky katalógu (sekcia s bočným zoznamom) je iná'];
        $i = $hl + strlen($sek);
        $as = self::koniecPrvku($t, $i);
        if ($as === null || !str_starts_with(substr($t, $i, 20), '<aside class="side">')) return [null, 'bočný zoznam chýba'];
        $miesta['kat-bocny'] = [$i, $as];
        $i = $as;
        $m2 = "\n<div class=\"main\">\n";
        if (substr($t, $i, strlen($m2)) !== $m2) return [null, 'stavba stránky katalógu (div.main) je iná'];
        $i += strlen($m2);
        if (!str_starts_with(substr($t, $i, 21), '<div class="content">')) return [null, 'obsah stránky (div.content) chýba'];
        $co = self::koniecPrvku($t, $i);
        if ($co === null) return [null, 'obsah stránky nemá koniec'];
        $miesta['kat-obsah'] = [$i, $co];
        $i = $co;
        if (($t[$i] ?? '') !== "\n") return [null, 'za obsahom stránky chýba nový riadok'];
        $i++;
        $su = $i;
        if (str_starts_with(substr($t, $i, 18), '<div class="subs">') && !str_starts_with(substr($t, $i, 28), '<div class="subs v-akcii">')) {
            $su = self::koniecPrvku($t, $i);
            if ($su === null) return [null, 'karty Podrobnejšie nemajú koniec'];
        }
        $miesta['kat-podstranky'] = [$i, $su];
        $i = $su;
        $va = self::znacky(substr($t, 0, $k), 'v-akcii');
        if ($va === null || $va[0] !== $i) return [null, 'časť V akcii nie je hneď za obsahom stránky'];
        $i = $va[3];
        $nk = null;
        if (str_starts_with(substr($t, $i, 21), '<!--s:novinky-kat-->')) {
            $x = self::znacky(substr($t, 0, $k), 'novinky-kat');
            if ($x === null || $x[0] !== $i) return [null, 'časť Novinky v kategórii nie je na svojom mieste'];
            $nk = $x; $i = $x[3];
        } else $miesta['novinky-kat'] = [$i, $i];   // stránka značky: prázdna oblasť na mieste noviniek
        if (($t[$i] ?? '') !== "\n") return [null, 'pred výzvou Cenová ponuka chýba nový riadok'];
        $i++;
        if (!str_starts_with(substr($t, $i, 20), '<div class="kat-cta')) return [null, 'výzva Cenová ponuka (div.kat-cta) chýba'];
        $ct = self::koniecPrvku($t, $i);
        if ($ct === null || $ct !== $k - 23) return [null, 'za výzvou Cenová ponuka je ďalší obsah'];
        $miesta['kat-cta'] = [$i, $ct];
        // údaje
        [$h, $e] = $this->hlava($p, substr($t, $z, $hl - $z), $D);
        if ($e) return [null, $e];
        [$odkazy, $e] = self::bocny($p, substr($t, $miesta['kat-bocny'][0], $as - $miesta['kat-bocny'][0]));
        if ($e) return [null, $e];
        $obsah = substr($t, $miesta['kat-obsah'][0] + 21, $co - 6 - $miesta['kat-obsah'][0] - 21);
        [$bl, $spoj, $e] = Bloky::rozoberKatalog($obsah, $p, $miesta['kat-obsah'][0] + 21);
        if ($e) return [null, 'obsah stránky: ' . $e];
        $subs = [];
        if ($su > $miesta['kat-podstranky'][0]) {
            $s = substr($t, $miesta['kat-podstranky'][0], $su - $miesta['kat-podstranky'][0]);
            if (!preg_match('#\A<div class="subs"><h2>Podrobnejšie</h2><div class="sub-grid">((?:<a class="sub rv" href="[^"]+"><b>[^<]*</b> <span>[^<]*</span></a>)+)</div></div>\z#', $s, $m)) return [null, 'karty Podrobnejšie majú iný tvar'];
            preg_match_all('#<a class="sub rv" href="([^"]+)"><b>([^<]*)</b> <span>([^<]*)</span></a>#', $m[1], $mm, PREG_SET_ORDER);
            foreach ($mm as [, $href, $nz, $tx]) {
                $c = self::odkaz($p, $href); $nz = self::t($nz, 150); $tx = self::t($tx, 600);
                if ($c === null || $nz === null || $tx === null) return [null, 'karta Podrobnejšie: odkaz alebo text'];
                $subs[] = [$c, $nz, $tx];
            }
        }
        [$cta, $e] = self::cta(substr($t, $i, $ct - $i));
        if ($e) return [null, $e];
        return [['miesta' => $miesta, 'hlava' => $h, 'bocny' => $odkazy, 'bloky' => $bl, 'spoj' => $spoj, 'subs' => $subs, 'cta' => $cta, 'novinky' => $nk !== null], null];
    }

    /** Vrch stránky: [['crumbs' => [[cesta|null, text]], 'nad', 'nadpis', 'lede' (text alebo null), 'foto' (názov
     *  pripravenej fotky alebo null)], dôvod]. */
    private function hlava(string $p, string $h, array $D): array
    {
        if (!preg_match('#\A<section class="page-head( has-img)?"><div class="wrap"><nav class="crumbs" aria-label="Navigačná cesta"><ol>((?:<li><a href="[^"]+">[^<]*</a></li>|<li aria-current="page">[^<]*</li>)+)</ol></nav><div class="ph-in"><div class="head"><div class="eyebrow">([^<]*)</div><h1><span class="dr"><span>([^<]*)</span></span></h1>(?:<p class=lede>([^<]*)</p>)?</div>(<figure class="ph-foto(?: cela)?">.*?</figure>)?</div></div></section>\z#s', $h, $m, PREG_UNMATCHED_AS_NULL))
            return [null, 'vrch stránky nemá známy tvar (omrvinky, malý nápis, nadpis h1, veta, fotka)'];
        [, $img, $om, $nad, $h1, $lede, $foto] = $m;
        if (($img !== null) !== ($foto !== null)) return [null, 'vrch stránky: trieda has-img nesedí s fotkou'];
        preg_match_all('#<li><a href="([^"]+)">([^<]*)</a></li>|<li aria-current="page">([^<]*)</li>#', $om, $mm, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $cr = [];
        foreach ($mm as $x) {
            $tx = self::t($x[1] !== null ? $x[2] : $x[3], 150);
            if ($tx === null) return [null, 'omrvinky: nepovolený znak'];
            $cr[] = [$x[1], $tx];
        }
        $nad = self::t($nad, 150); $h1 = self::t($h1, 150);
        if ($nad === null || $h1 === null || $h1 === '') return [null, 'nepovolený znak v nadpise alebo v malom nápise nad ním'];
        if ($lede !== null && ($lede = self::t($lede, 600)) === null) return [null, 'nepovolený znak vo vete pod nadpisom'];
        $spec = null;
        if ($foto !== null && ($spec = $this->fotkaHore($D, $p, $foto)) === null) return [null, 'fotka hore nie je medzi pripravenými fotkami'];
        return [['crumbs' => $cr, 'nad' => $nad, 'nadpis' => $h1, 'lede' => $lede, 'foto' => $spec], null];
    }

    /** Bočný zoznam → [[cesta, názov v menu, cesta rodiča], …] podľa vnorenia zoznamov. */
    private static function bocny(string $p, string $h): array
    {
        if (!preg_match('#\A<aside class="side"><div class="side-in"><h2>Katalóg</h2><ul class="kat">(.*)</ul><a class="btn ghost small" href="[^"]+">Všetky kategórie</a></div></aside>\z#s', $h, $m)) return [null, 'bočný zoznam má iný tvar'];
        $von = [];
        $ul = function (string $vn, ?string $rodic) use (&$ul, &$von, $p): ?string {
            $i = 0; $n = strlen($vn);
            while ($i < $n) {
                if (!str_starts_with(substr($vn, $i, 3), '<li')) return 'bočný zoznam: položka';
                $k = self::koniecPrvku($vn, $i);
                if ($k === null) return 'bočný zoznam: položka bez konca';
                $li = substr($vn, $i, $k - $i); $i = $k;
                if (!preg_match('#\A<li(?: class="act")?><a href="([^"]+)"(?: aria-current="page")?>([^<]*)</a>(?:<ul>(.*)</ul>)?</li>\z#s', $li, $x, PREG_UNMATCHED_AS_NULL)) return 'bočný zoznam: položka';
                $c = self::odkaz($p, $x[1]); $mn = self::t($x[2], 150);
                if ($c === null || $mn === null) return 'bočný zoznam: odkaz alebo názov';
                $von[] = [$c, $mn, $rodic];
                if ($x[3] !== null && ($e = $ul($x[3], $c)) !== null) return $e;
            }
            return null;
        };
        $e = $ul($m[1], null);
        return $e ? [null, $e] : [$von, null];
    }

    /** Výzva Cenová ponuka: [['veta', 'tel', 'mobil', 'email', 'predmet', 'ilu' => {meno, alt} alebo null], dôvod]. */
    private static function cta(string $h): array
    {
        if (!preg_match('#\A<div class="kat-cta( ilu)?">(?:(<picture>.*?</picture>)<div class="ilu-tx">)?<p>([^<]*)</p><div class="cta"><a class="btn primary" href="tel:([^"]+)">Zavolať ([^<]*)</a><a class="btn ghost" href="mailto:([^"?]+)\?subject=([^"]*)">Napísať e-mail</a></div>(</div>)?</div>\z#s', $h, $m, PREG_UNMATCHED_AS_NULL))
            return [null, 'výzva Cenová ponuka má iný tvar'];
        [, $ilu, $pic, $veta, $tel, $mob, $mail, $pred, $kon] = $m;
        if (($ilu !== null) !== ($pic !== null) || ($pic !== null) !== ($kon !== null)) return [null, 'výzva Cenová ponuka s ilustráciou má iný tvar'];
        $il = null;
        if ($pic !== null) {
            if (!preg_match('#<img src="(?:\.\./)*img/ilu/([a-z0-9-]+)-400\.webp".* alt="([^"]*)"#', $pic, $x) || ($alt = self::t($x[2])) === null) return [null, 'ilustrácia vo výzve Cenová ponuka'];
            $il = ['meno' => $x[1], 'alt' => $alt];
        }
        $veta = self::t($veta, 300); $pr = rawurldecode($pred);
        if ($veta === null || !mb_check_encoding($pr, 'UTF-8') || preg_match('/[<>{}\\\\\x00-\x1F\x7F]/', $pr)) return [null, 'text výzvy Cenová ponuka'];
        return [['veta' => $veta, 'tel' => $tel, 'mobil' => html_entity_decode($mob, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'email' => $mail, 'predmet' => $pr, 'ilu' => $il], null];
    }

    // ---------- strom: väčšina zo všetkých stránok ----------
    /** Prvý výber s najväčším počtom hlasov (pri rovnosti ten, ktorý prišiel prvý). */
    private static function vyber(array $hlasy)
    {
        $naj = null; $n = -1;
        foreach ($hlasy as [$v, $c]) if ($c > $n) { $naj = $v; $n = $c; }
        return $naj;
    }

    private static function hlas(array &$h, string $kluc, $v): void
    {
        $k = json_encode($v, JSON_UNESCAPED_UNICODE);
        $h[$kluc] ??= [];
        if (isset($h[$kluc][$k])) $h[$kluc][$k][1]++; else $h[$kluc][$k] = [$v, 1];
    }

    /** Údaje katalógu z rozboru všetkých stránok (prvé vytvorenie). $citaj(cesta): text stránky alebo null. */
    public function zaklad(array $D, callable $citaj): array
    {
        $vys = []; $zle = [];
        foreach (self::zBalika() as $p) {
            $tx = $citaj($p);
            if ($tx === null) { $zle[$p] = 'stránka na webe chýba'; continue; }
            [$t] = self::bezCrMapa($tx);
            [$tb, , $e] = self::prevzate($p, self::bezZnaciek6($t), $D);
            if (!$e) [$r, $e] = $this->rozober($p, $tb, $D);
            if ($e) $zle[$p] = $e; else $vys[$p] = $r;
        }
        $menu = []; $rodic = []; $rad = []; $veta = [];
        foreach ($vys as $p => $r) {
            $cr = $r['hlava']['crumbs'];
            $pre = str_repeat('../', substr_count($p, '/'));
            $cesta = [];
            foreach (array_slice($cr, 2, -1) as [$h]) $cesta[] = $h !== null && str_starts_with($h, $pre) ? substr($h, strlen($pre)) : '?';
            $cesta[] = $p;
            foreach ($cesta as $k => $c) { self::hlas($rodic, $c, $k ? $cesta[$k - 1] : null); self::hlas($menu, $c, $cr[2 + $k][1] ?? ''); }
            $deti = [];
            foreach ($r['bocny'] as [$c, $m, $ro]) { self::hlas($menu, $c, $m); self::hlas($rodic, $c, $ro); $deti[$ro ?? ''][] = $c; }
            foreach ($deti as $ro => $d) self::hlas($rad, (string)$ro, $d);
            self::hlas($veta, 'v', $r['cta']['veta']);
        }
        $menu = array_map([self::class, 'vyber'], $menu); $rodic = array_map([self::class, 'vyber'], $rodic);
        $poradie = [];
        $pridaj = function (?string $ro) use (&$pridaj, &$poradie, $rad, $rodic): void {
            if (!isset($rad[$ro ?? ''])) return;
            foreach (self::vyber($rad[$ro ?? '']) as $c) if (!in_array($c, $poradie, true) && array_key_exists($c, $rodic) && $rodic[$c] === $ro && count($poradie) < 400) { $poradie[] = $c; if (substr_count($c, '/') < 3) $pridaj($c); }
        };
        $pridaj(null);
        foreach (self::zBalika() as $p) if (!in_array($p, $poradie, true) && !isset($zle[$p])) $zle[$p] = 'stránka nie je v bočnom zozname katalógu';
        $id = []; foreach ($poradie as $n => $c) $id[$c] = sprintf('k%02d', $n + 1);
        $str = [];
        foreach ($poradie as $c) $str[$c] = ['id' => $id[$c], 'cesta' => $c, 'rodic' => $rodic[$c] !== null ? ($id[$rodic[$c]] ?? null) : null, 'menu' => (string)$menu[$c], 'viditelna' => true, 'verzia' => 0];
        // texty na kartách Podrobnejšie (patria podstránke) a dlaždice kategórií (z prehľadu Katalóg, opis ilustrácie z výzvy)
        // nadpis stránky (aj na karte Podrobnejšie u rodiča) patrí uzlu stromu: rodič ho potrebuje skôr, než sa pripraví dieťa;
        // stránka, ktorá sa nedá rozobrať, ho má z karty u rodiča
        foreach ($vys as $p => $r) if (isset($str[$p])) $str[$p]['nadpis'] = $r['hlava']['nadpis'];
        foreach ($vys as $p => $r) foreach ($r['subs'] as [$c, $nz, $tx]) {
            if (isset($str[$c]) && !array_key_exists('karta', $str[$c])) $str[$c]['karta'] = $tx;
            if (isset($str[$c]) && !array_key_exists('nadpis', $str[$c])) $str[$c]['nadpis'] = $nz;
        }
        $idx = $citaj('katalog/index.html');
        if ($idx !== null) foreach (self::dlazdiceZoStranky(self::bezZnaciek6(Pomocne::bezCr($idx)), 'katalog/index.html') as $c => $d) if (isset($str[$c]) && $str[$c]['rodic'] === null) $str[$c]['dlazdica'] = $d;
        foreach ($vys as $p => $r) if (($r['cta']['ilu'] ?? null) && isset($str[$p]['dlazdica']) && $str[$p]['dlazdica']['ilustracia']['meno'] === $r['cta']['ilu']['meno']) $str[$p]['dlazdica']['ilustracia']['alt'] = $r['cta']['ilu']['alt'];
        $K = ['verzia' => 1, 'pata' => 8, 'cta_veta' => $veta ? (string)self::vyber($veta['v']) : '', 'uvod' => [], 'stranky' => array_values($str)];
        $obsah = [];
        foreach ($vys as $p => $r) {
            if (!isset($str[$p])) continue;
            $o = ['nadpis' => $r['hlava']['nadpis'], 'lede' => $r['hlava']['lede'], 'foto' => $r['hlava']['foto'], 'spoj' => $r['spoj'], 'bloky' => $r['bloky']];
            if ($r['cta']['predmet'] !== $str[$p]['menu']) $o['predmet'] = $r['cta']['predmet'];
            $obsah[$p] = $o;
        }
        return ['K' => $K, 'obsah' => $obsah, 'zle' => $zle];
    }

    /** Dlaždice kategórií zo stránky (Katalóg alebo úvod): cesta => {popis, znacky, ilustracia: {meno}}. */
    public static function dlazdiceZoStranky(string $t, string $p): array
    {
        if (substr_count($t, '<div class="cats">') !== 1) return [];
        $a = strpos($t, '<div class="cats">');
        $k = self::koniecPrvku($t, $a);
        if ($k === null) return [];
        preg_match_all('#<a class="cat(?: big)?" href="([^"]+)"><div class="ph">.*?img/ilu/([a-z0-9-]+)-400\.webp.*?</div>(?:<span class="n">\d+</span>)?<div class="tx">(?:<h2 class="h3">|<h3>)([^<]*)</h[23]><p>([^<]*)</p><span class="brands">([^<]*)</span></div></a>#s', substr($t, $a, $k - $a), $m, PREG_SET_ORDER);
        $von = [];
        foreach ($m as [, $href, $meno, , $popis, $zn]) {
            $c = self::odkaz($p, $href); $po = self::t($popis, 300); $z = self::t($zn, 300);
            if ($c !== null && $po !== null && $z !== null) $von[$c] = ['popis' => $po, 'znacky' => $z, 'ilustracia' => ['meno' => $meno]];
        }
        return $von;
    }

    // ---------- prevzaté oblasti ----------
    /** Text bez značiek prevzatých oblastí (kat-lede vo vrchu stránky, kat-obr-571 v obsahu) a ich úseky na zmazanie:
     *  [text bez značiek, úseky v pôvodnom texte, dôvod]. Prevzatá oblasť musí byť presne ako vykreslenie z údajov. */
    private static function prevzate(string $p, string $t, array $D): array
    {
        $ids = array_values(array_filter(['kat-lede', 'kat-obr-571'], fn($x) => str_contains($t, "<!--s:$x-->")));
        if (!$ids) return [$t, [], null];
        $zmaz = self::useckyZnaciek($t, $ids);
        if ($zmaz === null) return [$t, [], 'prevzatá časť (veta pod nadpisom alebo leták Schiedel) nie je na stránke práve raz'];
        foreach ($ids as $x) if (self::obsahOblasti($t, $x) !== Vykreslenie::vykresli_alebo_nic($x, $p, $D)) return [$t, [], $x === 'kat-lede' ? 'veta pod nadpisom (časť kat-lede) sa líši od údajov' : 'leták Schiedel (časť kat-obr-571) sa líši od údajov'];
        return [str_replace(array_merge(array_map(fn($x) => "<!--s:$x-->", $ids), array_map(fn($x) => "<!--/s:$x-->", $ids)), '', $t), $zmaz, null];
    }

    /** Miesto v texte bez značiek prevzatých oblastí → miesto v texte s nimi (posun o dĺžky značiek pred ním). Značky
     *  prevzatých oblastí sú vždy vnútri novej oblasti, nikdy na jej hranici. */
    private static function spat(int $k, array $zmaz): int
    {
        usort($zmaz, fn($a, $b) => $a[0] <=> $b[0]);
        $posun = 0;
        foreach ($zmaz as [$a, $b]) { if ($a - $posun < $k) $posun += $b - $a; else break; }
        return $k + $posun;
    }

    // ---------- krok ----------
    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        [$t] = self::bezCrMapa($text);
        if ($p === 'katalog/index.html') return $this->prehlad($p, $text, $t, $D);
        $K = Vykreslenie::katalog($D);
        $s = $K ? Vykreslenie::kat_stranka($D, $p) : null;
        if ($K && !$s) return [null, null, 'stránka nie je v strome katalógu', []];
        $ma = $s && is_array($s['bloky'] ?? null);
        // 1. stránka už je pripravená: hotovo; údaje bez obsahu stránky sa doplnia z rozboru jej oblastí
        if (str_contains($t, '<!--s:kat-obsah-->')) {
            if ($ma) return [null, null, null, []];
            $t = self::bezZnaciek6($t);
            [$r, $e] = $this->rozober($p, $t, $D);
            if ($e) return [null, null, $e, []];
            [$zmena, $e] = $this->zmena($p, $r, $D);
            return $e ? [null, null, $e, []] : [null, $zmena, null, ['veta' => self::VETA]];
        }
        // 2. pôvodná stránka: prevzaté oblasti, rozbor, oblasti okolo častí
        if (preg_match('/<!--s:(' . implode('|', array_diff(self::OBLASTI, ['novinky-kat'])) . ')-->/', $t)) return [null, null, 'stránka má len niektoré časti katalógu', []];
        [$tb, $zmaz, $e] = self::prevzate($p, $t, $D);
        if ($e) return [null, null, $e, []];
        [$r, $e] = $this->rozober($p, $tb, $D);
        if ($e) return [null, null, $e, []];
        $zmena = null;
        if (!$ma) { [$zmena, $e] = $this->zmena($p, $r, $D); if ($e) return [null, null, $e, []]; }
        $X = $D; if ($zmena) $zmena($X);
        // každá nová oblasť = vykreslenie z údajov (dôvod podľa časti); prázdna novinky-kat na stránke značky
        foreach ($r['miesta'] as $id => [$a, $b]) {
            $v = Vykreslenie::vykresli_alebo_nic($id, $p, $X);
            if ($v === null) return [null, null, "časť $id nemá údaje", []];
            if ($v !== substr($tb, $a, $b - $a)) return [null, null, self::DOVOD[$id] ?? "časť $id sa líši od údajov", []];
        }
        $obaly = [];
        foreach ($r['miesta'] as $id => [$a, $b]) $obaly[] = [self::spat($a, $zmaz), self::spat($b, $zmaz), $id];
        $novy = self::uprav($text, $obaly, $zmaz);
        if ($novy === null) return [null, null, 'časti katalógu sa nedajú vložiť', []];
        return [$novy, $zmena, null, ['veta' => self::VETA, 'oznam' => self::OZNAM]];
    }

    /** Zmena údajov pre stránku $p z rozboru: strom pri prvom vytvorení (zo všetkých stránok), obsah stránky, ak ho ešte
     *  nemá. Vráti [fn(array &$X), dôvod]. */
    private function zmena(string $p, array $r, array $D): array
    {
        $K = Vykreslenie::katalog($D);
        $zaklad = null;
        if (!$K) {
            $this->vsetky ??= $this->zaklad($D, fn(string $c) => is_file(Nastavenie::w($c)) ? (string)file_get_contents(Nastavenie::w($c)) : null);
            if (isset($this->vsetky['zle'][$p])) return [null, $this->vsetky['zle'][$p]];
            $zaklad = $this->vsetky['K'];
            $menu = null; foreach ($zaklad['stranky'] as $x) if ($x['cesta'] === $p) $menu = $x['menu'];
            if ($menu === null) return [null, 'stránka nie je v strome katalógu'];
        } else $menu = Vykreslenie::kat_stranka($D, $p)['menu'] ?? '';
        $o = ['nadpis' => $r['hlava']['nadpis'], 'lede' => $r['hlava']['lede'], 'foto' => $r['hlava']['foto'], 'spoj' => $r['spoj'], 'bloky' => $r['bloky']];
        if ($r['cta']['predmet'] !== $menu) $o['predmet'] = $r['cta']['predmet'];
        // stránka, ktorá sa pri prvom vytvorení údajov nepripravila (a teraz po oprave áno), vtedy nedala ani údaje, ktoré
        // ukazuje sama, hoci patria iným uzlom stromu: text na kartách Podrobnejšie (karta a nadpis podstránky) a opis
        // ilustrácie vo výzve Cenová ponuka kategórie. Doplnia sa teraz (len chýbajúce kľúče), inak by sa nepripravila nikdy.
        $subs = $r['subs']; $ilu = $r['cta']['ilu'];
        return [function (array &$X) use ($p, $o, $zaklad, $subs, $ilu): void {
            if (!Vykreslenie::katalog($X) && $zaklad !== null) $X['katalog'] = (is_array($X['katalog'] ?? null) ? $X['katalog'] : []) + $zaklad;
            if (!is_array($X['katalog']['uvod'] ?? null)) $X['katalog']['uvod'] = [];
            foreach ($X['katalog']['stranky'] as &$s) {
                $c = $s['cesta'] ?? null;
                if ($c === $p && !array_key_exists('bloky', $s)) {
                    foreach ($o as $k => $v) if (!array_key_exists($k, $s)) $s[$k] = $v;
                    if ($ilu && is_array($s['dlazdica']['ilustracia'] ?? null) && !array_key_exists('alt', $s['dlazdica']['ilustracia']) && ($s['dlazdica']['ilustracia']['meno'] ?? null) === $ilu['meno'])
                        $s['dlazdica']['ilustracia']['alt'] = $ilu['alt'];
                }
                foreach ($subs as [$sc, $nz, $tx]) if ($c === $sc) { if (!array_key_exists('karta', $s)) $s['karta'] = $tx; if (!array_key_exists('nadpis', $s)) $s['nadpis'] = $nz; }
            }
            unset($s);
        }, null];
    }

    /** Prehľad Katalóg: dlaždice kategórií (kat-dlazdice) a text o sortimente (kat-sortiment). */
    private function prehlad(string $p, string $text, string $t, array $D): array
    {
        if (str_contains($t, '<!--s:kat-dlazdice-->') && str_contains($t, '<!--s:kat-sortiment-->')) {
            if (is_string(Vykreslenie::katalog($D)['uvod']['sortiment'] ?? null)) return [null, null, null, []];
            $o = self::obsahOblasti($text, 'kat-sortiment');
            if ($o === null || !preg_match('#\A<div class="txt rv" style="margin-top:32px"><p>([^<]*)</p></div>\z#', $o, $m) || ($so = self::t($m[1], 2000)) === null) return [null, null, 'text o sortimente má iný tvar', []];
            return [null, $this->zmenaSortimentu($so, $D), null, []];
        }
        if (preg_match('/<!--s:(kat-dlazdice|kat-sortiment)-->/', $t)) return [null, null, 'stránka Katalóg má len niektoré časti katalógu', []];
        $c = self::prvok($t, '<div class="cats">');
        if ($c === null) return [null, null, 'dlaždice kategórií nie sú na stránke práve raz', []];
        $so = '<div class="txt rv" style="margin-top:32px"><p>';
        if (substr_count($t, $so) !== 1) return [null, null, 'text o sortimente nie je na stránke práve raz', []];
        $a = strpos($t, $so); $b = strpos($t, '</p></div>', $a);
        if ($b === false || ($sort = self::t(substr($t, $a + strlen($so), $b - $a - strlen($so)), 2000)) === null) return [null, null, 'text o sortimente má iný tvar', []];
        $zmena = $this->zmenaSortimentu($sort, $D);
        $X = $D; $zmena($X);
        $miesta = ['kat-dlazdice' => [$c[0] + 18, $c[1] - 6], 'kat-sortiment' => [$a, $b + 10]];
        foreach ($miesta as $id => [$x, $y]) {
            $v = Vykreslenie::vykresli_alebo_nic($id, $p, $X);
            if ($v === null) return [null, null, "časť $id nemá údaje", []];
            if ($v !== substr($t, $x, $y - $x)) return [null, null, self::DOVOD[$id], []];
        }
        $novy = self::uprav($text, [[$miesta['kat-dlazdice'][0], $miesta['kat-dlazdice'][1], 'kat-dlazdice'], [$a, $b + 10, 'kat-sortiment']]);
        if ($novy === null) return [null, null, 'časti katalógu sa nedajú vložiť', []];
        return [$novy, $zmena, null, ['veta' => self::VETA, 'oznam' => self::OZNAM]];
    }

    /** Zmena údajov: text o sortimente (ak ešte nie je) a strom pri prvom vytvorení. */
    private function zmenaSortimentu(string $sort, array $D): callable
    {
        $zaklad = null;
        if (!Vykreslenie::katalog($D)) {
            $this->vsetky ??= $this->zaklad($D, fn(string $c) => is_file(Nastavenie::w($c)) ? (string)file_get_contents(Nastavenie::w($c)) : null);
            $zaklad = $this->vsetky['K'];
        }
        return function (array &$X) use ($sort, $zaklad): void {
            if (!Vykreslenie::katalog($X) && $zaklad !== null) $X['katalog'] = (is_array($X['katalog'] ?? null) ? $X['katalog'] : []) + $zaklad;
            if (!is_array($X['katalog']['uvod'] ?? null)) $X['katalog']['uvod'] = [];
            if (!is_string($X['katalog']['uvod']['sortiment'] ?? null)) $X['katalog']['uvod']['sortiment'] = $sort;
        };
    }
}
