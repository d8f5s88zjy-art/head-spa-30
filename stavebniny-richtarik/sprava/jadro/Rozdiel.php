<?php
// Čo sa zmení: vety „pred → po“ pre náhľad a Históriu (S8), aby Mário videl obsah zmeny bez otvárania stránok.
defined('SPRAVA') || exit;

final class Rozdiel
{
    private static function kratko(string $t, int $n = 70): string
    {
        $t = Bloky::naFormular($t);   // hviezdička z blokov (\*) tak, ako ju vidí majiteľ
        return mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t;
    }

    private static function hodiny(array $D): string
    {
        return implode(', ', array_map(fn($r) => $r['kratko'] . ' ' . $r['cas'], Vykreslenie::hodiny_riadky($D)));
    }

    private static function ceny(array $a): array
    {
        $c = [];
        foreach ($a['ceny'] ?? [] as $t) foreach ($t['riadky'] as $r) $c[$r[0]] = $r[1];
        return $c;
    }

    private static function podlaId(array $zoz): array
    {
        $m = [];
        foreach ($zoz as $x) $m[$x['id']] = $x;
        return $m;
    }

    /** Čo je v novej akcii alebo novinke: „3 ceny, 3 fotky, leták, 1 PDF“ (prázdne, keď má len názov a text). */
    private static function obsahNovej(array $x, bool $akcia): string
    {
        $ceny = 0; $fotky = 0; $pdf = 0;
        if ($akcia) {
            foreach ($x['ceny'] ?? [] as $t) $ceny += count($t['riadky'] ?? []);
            $fotky = count($x['fotky'] ?? []); $pdf = count($x['pdf'] ?? []);
        } else {
            foreach ($x['bloky'] ?? [] as $b) {
                if (($b['typ'] ?? '') === 'cennik') $ceny += count($b['polozky'] ?? []);
                if (($b['typ'] ?? '') === 'fotky') $fotky += count($b['fotky'] ?? []);
                if (($b['typ'] ?? '') === 'pdf') $pdf += count($b['odkazy'] ?? []);
            }
            $fotky += count($x['fotky'] ?? []); $pdf += count($x['pdf'] ?? []);
        }
        $c = [];
        if ($ceny) $c[] = Ui::pocet($ceny, '%d cena', '%d ceny', '%d cien');
        if ($fotky) $c[] = Ui::pocet($fotky, '%d fotka', '%d fotky', '%d fotiek');
        if ($akcia && !empty($x['letak'])) $c[] = 'leták';
        if ($pdf) $c[] = $pdf . ' PDF';
        return implode(', ', $c);
    }

    /** Veľká fotka hore akcie alebo novinky: veta o zmene, alebo null (bez zmeny). Nahratá fotka je objekt, pripravená názov. */
    private static function hlavickaVeta($a, $b): ?string
    {
        if (Pomocne::rovnake($a, $b)) return null;
        if ($b === null || $b === '') return 'bez veľkej fotky hore';
        if (is_array($b)) {
            if (is_array($a) && ($a['src'] ?? null) === ($b['src'] ?? null)) return ($a['pos'] ?? '') !== ($b['pos'] ?? '') ? 'iný výrez veľkej fotky hore' : 'popis veľkej fotky hore';
            return 'nová veľká fotka hore';
        }
        return 'iná veľká fotka hore';
    }

    /** Fotky tovaru na stránke akcie (akcie[].fotky): pribudli, ubudli, iné poradie alebo popis. */
    private static function fotkyTovaru(array $a, array $b, string $n): array
    {
        $fa = array_values(array_filter((array)($a['fotky'] ?? []), 'is_array')); $fb = array_values(array_filter((array)($b['fotky'] ?? []), 'is_array'));
        if (Pomocne::rovnake($fa, $fb)) return [];
        $sa = array_column($fa, 'src'); $sb = array_column($fb, 'src');
        $nove = count(array_diff($sb, $sa)); $prec = count(array_diff($sa, $sb));
        $v = [];
        if ($nove) $v[] = "Akcia $n: " . Ui::pocet($nove, '%d nová fotka tovaru', '%d nové fotky tovaru', '%d nových fotiek tovaru');
        if ($prec) $v[] = "Akcia $n: " . Ui::pocet($prec, 'odstránená %d fotka tovaru', 'odstránené %d fotky tovaru', 'odstránených %d fotiek tovaru');
        if (!$nove && !$prec) $v[] = "Akcia $n: " . (array_values($sa) !== array_values($sb) ? 'iné poradie fotiek tovaru' : 'popis fotky tovaru');
        return $v;
    }

    /** Obrázky s údajom v obrázku (telefón, e-mail, adresa, hodiny, zľava) → či sú pri údajoch $D na webe. Kľúč je id,
     *  hodnota [názov pre Mária, na webe, malý obrázok do správy alebo null, miesto albumu galérie alebo null, id fotky
     *  alebo null]. Položky albumov len viditeľné; to isté rozhoduje vykreslenie (udaje_platia). */
    private static function obrazkyUdajov(array $D): array
    {
        if (!isset($D['k'])) $D = Zmena::sKonstantami($D);   // údaje webu a konceptu konštanty nenesú
        $k = Vykreslenie::kontakt_karty_vm($D);
        // obrázok z albumu Obrázky na stránkach (na-webe), ktorý majiteľ vymenil za svoj, sa podľa údajov neskrýva
        $nahr = fn(string $id) => ($x = Vykreslenie::polozka($D, 'na-webe', $id)) !== null && ($x['zdroj'] ?? '') === 'sprava';
        $m = ['k-tel' => ['obrázok Zavolajte nám (Kontakt a Služby)', $k['web_tel'], 'img/ilu/kontakt-zavolajte-288.webp', 'galeria:na-webe', 'zavolajte'], 'k-mail' => ['obrázok Napíšte nám (Kontakt a Služby)', $k['web_mail'], 'img/ilu/kontakt-napiste-288.webp', 'galeria:na-webe', 'napiste'],
              'k-hod' => ['obrázok otváracích hodín (Kontakt)', Vykreslenie::udaje_platia($D, ['hodiny']), 'img/ilu/kontakt-hodiny-288.webp', 'galeria:na-webe', 'hodiny'],
              'k-tab' => ['tabuľa s adresou a otváracou dobou (Kontakt)', Vykreslenie::udaje_platia($D, $D['k']['grafika_pri']['tabula']), null],
              'karta3d' => ['3D zákaznícka karta (úvod a Služby, namiesto nej bude doterajšia plochá karta)', Vykreslenie::karta3d($D), null],
              's-zl' => ['ikona zliav (Služby)', Vykreslenie::udaje_platia($D, ['zlava']), null]];
        foreach (['k-tel' => 'zavolajte', 'k-mail' => 'napiste', 'k-hod' => 'hodiny'] as $kl => $id) {
            if ($nahr($id)) unset($m[$kl]);
            elseif (Vykreslenie::polozka($D, 'na-webe', $id) === null) { unset($m[$kl][3], $m[$kl][4]); }   // pred prípravou vlny 5 album ešte nie je
        }
        foreach ($D['galeria']['albumy'] as $a) foreach ($a['fotky'] as $f)
            if ($a['id'] !== 'na-webe' && !empty($f['plati_pri']) && ($f['viditelna'] ?? true))
                $m['g-' . $a['id'] . '-' . $f['id'] . '-' . $f['src']] = [$f['popis'] . ' (' . $a['nadpis'] . ')', Vykreslenie::udaje_platia($D, $f['plati_pri']), Miesto::nahlad($f), 'galeria:' . $a['id'], (string)$f['id']];
        return $m;
    }

    /** Začiatok vety o obrázkoch, ktoré zmena z webu skryje (náhľad zmeny ich ukáže ako rad malých obrázkov). */
    const VETA_SKRYJU = 'Z webu sa skryjú obrázky so starým údajom: ';

    /** Obrázky s údajom v obrázku, ktoré zmena $A → $B z webu skryje: [['nazov', 'src' (malý obrázok do správy alebo
     *  null), 'miesto' a 'foto' (obrázok z albumu galérie: dá sa nahradiť hneď na hárku fotky) alebo null], …]. */
    public static function obrazky(array $A, array $B): array
    {
        $oa = self::obrazkyUdajov($A); $von = [];
        foreach (self::obrazkyUdajov($B) as $id => $x) {
            if (!isset($oa[$id]) || !$oa[$id][1] || $x[1]) continue;
            $src = is_string($x[2] ?? null) && preg_match(Bloky::CESTA, $x[2]) && is_file(Nastavenie::w($x[2])) ? $x[2] : null;
            $von[] = ['nazov' => $x[0], 'src' => $src, 'miesto' => $x[3] ?? null, 'foto' => $x[4] ?? null];
        }
        return $von;
    }

    /** N2 (17. 11. 2026): pri zmene telefónu, e-mailu, hodín alebo zľavy náhľad povie, ktoré obrázky z webu zmiznú alebo sa vrátia. */
    private static function obrazkyVety(array $A, array $B): array
    {
        $oa = self::obrazkyUdajov($A); $ob = self::obrazkyUdajov($B); $skr = []; $vrat = [];
        foreach ($ob as $id => [$n, $na]) {
            if (!isset($oa[$id])) continue;   // nová, nahradená alebo inak zmenená položka – hlási ju časť galéria
            if ($oa[$id][1] && !$na) $skr[] = $n;
            elseif (!$oa[$id][1] && $na) $vrat[] = $n;
        }
        $v = [];
        if ($skr) $v[] = self::VETA_SKRYJU . implode(', ', $skr)
            . '. Obrázky v Galérii a letáky nahradíte novými v Galérii (ťuknite na obrázok a zvoľte Vymeniť), obrázky z Kontaktu tiež (Galéria → Obrázky na stránkach). Ostatné obrázky na úvode a v Službách vymení programátor.';
        if ($vrat) $v[] = 'Na web sa vrátia obrázky: ' . implode(', ', $vrat) . '.';
        return $v;
    }

    /** Obsah stránky novinky v blokoch, karta, texty pre Google, text na úvode a odpoveď chatu. */
    private static function novinkaObsah(array $a, array $b, string $n): array
    {
        $v = [];
        if (isset($a['bloky'], $b['bloky'])) {
            $ba = self::podlaId($a['bloky']); $bb = self::podlaId($b['bloky']);
            $nazov = fn(array $x) => Bloky::NAZVY[$x['typ'] ?? ''] ?? 'Časť stránky';
            $kratky = fn(array $x) => self::kratko(explode(' · ', Bloky::suhrn($x), 2)[1] ?? '', 50);
            $poradie = 0;
            foreach ($b['bloky'] as $x) {
                if (($x['typ'] ?? '') === 'medzera') continue;
                $poradie++;
                $y = $ba[$x['id']] ?? null;
                if (!$y) { $v[] = "Novinka $n: nová časť " . $nazov($x) . ' „' . $kratky($x) . '“'; continue; }
                if (Pomocne::rovnake($x, $y)) continue;
                if (($x['typ'] ?? '') === 'cennik' && ($y['typ'] ?? '') === 'cennik') { array_push($v, ...self::cennik($y, $x, $n)); continue; }
                $v[] = "Novinka $n: zmenená časť $poradie (" . $nazov($x) . ' „' . $kratky($x) . '“)';
            }
            foreach ($a['bloky'] as $y) if (!isset($bb[$y['id']]) && ($y['typ'] ?? '') !== 'medzera') $v[] = "Novinka $n: odstránená časť " . $nazov($y) . ' „' . $kratky($y) . '“';
            $spolocne = fn(array $bl, array $iny) => array_values(array_filter(array_column($bl, 'id'), fn($id) => isset($iny[$id])));
            if ($spolocne($a['bloky'], $bb) !== $spolocne($b['bloky'], $ba)) $v[] = "Novinka $n: iné poradie obsahu stránky";
        }
        $ka = Vykreslenie::karta_novinky($a, $a['stranka']); $kb = Vykreslenie::karta_novinky($b, $b['stranka']);
        if (!Pomocne::rovnake([$ka['foto'], $ka['dlazdica'], $ka['prazdna']], [$kb['foto'], $kb['dlazdica'], $kb['prazdna']])) {
            if ($kb['dlazdica'] && $ka['dlazdica'] && $ka['dlazdica']['suma'] !== $kb['dlazdica']['suma']) $v[] = "Novinka $n: malá karta v zozname noviniek {$ka['dlazdica']['suma']} → {$kb['dlazdica']['suma']}";
            else $v[] = "Novinka $n: malá karta v zozname noviniek (" . ($kb['foto'] ? 'fotka' : ($kb['dlazdica'] ? 'cena ' . $kb['dlazdica']['suma'] : 'bez obrázka')) . ')';
        }
        $seo = fn(array $x) => [$x['seo']['h1'] ?? '', $x['seo']['titulok'] ?? '', $x['seo']['popis'] ?? ''];
        if ($seo($a) !== $seo($b) && $a['nazov'] === $b['nazov']) $v[] = "Novinka $n: nadpis a to, ako ju ukáže Google";
        if (($a['popis_uvod'] ?? null) !== ($b['popis_uvod'] ?? null) && $a['popis'] === $b['popis'])
            $v[] = "Novinka $n: text na úvodnej stránke " . (($b['popis_uvod'] ?? null) !== null ? '„' . self::kratko($b['popis_uvod']) . '“' : '(bude krátky popis)');
        if (($a['asistent']['odpoved'] ?? null) !== ($b['asistent']['odpoved'] ?? null) && isset($b['asistent'])) $v[] = "Novinka $n: odpoveď chatu „" . self::kratko((string)$b['asistent']['odpoved']) . '“';
        return $v;
    }

    /** Cenník novinky: zmenená cena, nový a odstránený riadok, nadpis a poznámka. */
    private static function cennik(array $a, array $b, string $n): array
    {
        $v = []; $c = "Novinka $n – cenník";
        $riadky = fn(array $x) => array_map(fn($r) => ['n' => Bloky::bezTucneho((string)($r['nazov'] ?? '')), 'p' => (string)($r['pozn'] ?? ''), 'c' => (string)($r['cena'] ?? '')], $x['polozky'] ?? []);
        $ra = $riadky($a); $rb = $riadky($b);
        $volne = array_keys($ra); $par = [];   // riadok po zmene => riadok pred zmenou (podľa názvu, potom podľa poradia)
        foreach ($rb as $j => $r) foreach ($volne as $x => $i) if ($ra[$i]['n'] === $r['n']) { $par[$j] = $i; unset($volne[$x]); break; }
        foreach ($rb as $j => $r) if (!isset($par[$j]) && in_array($j, $volne, true)) { $par[$j] = $j; $volne = array_values(array_diff($volne, [$j])); }
        foreach ($rb as $j => $r) {
            if (!isset($par[$j])) { $v[] = "$c: pribudol riadok {$r['n']} {$r['c']}"; continue; }
            $s = $ra[$par[$j]];
            if ($s['n'] !== $r['n']) $v[] = "$c: {$s['n']} → {$r['n']}";
            if ($s['c'] !== $r['c']) $v[] = "$c: {$r['n']} {$s['c']} → {$r['c']}";
            if ($s['p'] !== $r['p']) $v[] = "$c: {$r['n']} – text pod názvom „" . self::kratko($r['p'], 50) . '“';
        }
        foreach ($volne as $i) $v[] = "$c: odstránený riadok {$ra[$i]['n']} {$ra[$i]['c']}";
        ksort($par); $pp = array_values($par); $zor = $pp; sort($zor);
        if ($pp !== $zor) $v[] = "$c: iné poradie riadkov";
        if (($a['nadpis'] ?? '') !== ($b['nadpis'] ?? '') || ($a['podnadpis'] ?? '') !== ($b['podnadpis'] ?? '')) $v[] = "$c: nadpis „" . self::kratko(trim(($b['nadpis'] ?? '') . ' ' . ($b['podnadpis'] ?? ''))) . '“';
        if (($a['poznamka'] ?? '') !== ($b['poznamka'] ?? '')) $v[] = "$c: poznámka „" . self::kratko((string)($b['poznamka'] ?? ''), 60) . '“';
        return $v;
    }

    /** Zľavy so zákazníckou kartou: percentá, text pre firmy, veta o zľavách. */
    private static function zlavyVety(array $A, array $B): array
    {
        $v = []; $za = Vykreslenie::zlavy($A); $zb = Vykreslenie::zlavy($B);
        if ($za && $zb) {
            if ($za['hotovost'] !== $zb['hotovost']) $v[] = "Zľava so zákazníckou kartou v hotovosti: {$za['hotovost']} % → {$zb['hotovost']} % (úvod, O nás, akcie, Služby, Časté otázky)";
            if ($za['karta'] !== $zb['karta']) $v[] = "Zľava so zákazníckou kartou pri platbe kartou: {$za['karta']} % → {$zb['karta']} %";
            if (($za['firmy_nadpis'] ?? '') !== ($zb['firmy_nadpis'] ?? '') || ($za['firmy'] ?? '') !== ($zb['firmy'] ?? '')) $v[] = 'Zľavy pre firmy: „' . self::kratko(trim(($zb['firmy_nadpis'] ?? '') . ' ' . ($zb['firmy'] ?? '')) ?: 'bez textu') . '“';
        }
        if ($A['cennik']['zlava'] !== $B['cennik']['zlava']) $v[] = 'Veta o zľavách: „' . self::kratko(Vykreslenie::zlava(Zmena::sKonstantami($B)), 80) . '“';
        return $v;
    }

    /** Časté otázky: nové, odstránené a zmenené otázky, témy a poradie. */
    private static function casteVety(array $A, array $B): array
    {
        $v = []; $c = 'Časté otázky';
        $qa = self::podlaId($A['caste']['otazky']); $qb = self::podlaId($B['caste']['otazky']);
        $ta = []; foreach ($A['caste']['temy'] as [$t, $n]) $ta[$t] = $n;
        $tb = []; foreach ($B['caste']['temy'] as [$t, $n]) $tb[$t] = $n;
        foreach ($qb as $id => $o) {
            $s = $qa[$id] ?? null; $q = '„' . self::kratko($o['otazka'], 60) . '“';
            if (!$s) { $v[] = "$c: nová otázka $q"; continue; }
            if ($s['otazka'] !== $o['otazka']) $v[] = "$c: otázka „" . self::kratko($s['otazka'], 50) . "“ → $q";
            if ($s['odpoved'] !== $o['odpoved']) $v[] = "$c: odpoveď na $q";
            if (Caste::skupina($s['tema']) !== Caste::skupina($o['tema'])) $v[] = "$c: $q v téme „" . ($tb[Caste::skupina($o['tema'])] ?? $o['tema']) . '“';
            if (($s['vazba']['nahrada'] ?? null) !== ($o['vazba']['nahrada'] ?? null)) $v[] = "$c: veta namiesto odpovede pri $q";
        }
        foreach ($qa as $id => $s) if (!isset($qb[$id])) $v[] = "$c: odstránená otázka „" . self::kratko($s['otazka'], 60) . '“';
        $spol = fn(array $x, array $y) => array_values(array_filter(array_column($x, 'id'), fn($i) => isset($y[$i])));
        if ($spol($A['caste']['otazky'], $qb) !== $spol($B['caste']['otazky'], $qa)) $v[] = "$c: iné poradie otázok";
        foreach ($tb as $t => $n) if (isset($ta[$t]) && $ta[$t] !== $n && $n !== null) $v[] = "$c: téma „{$ta[$t]}“ → „{$n}“";
        foreach ($tb as $t => $n) if (!isset($ta[$t]) && $n !== null) $v[] = "$c: nová téma „{$n}“";
        $spt = fn(array $x, array $y) => array_values(array_filter(array_keys($x), fn($t) => isset($y[$t]) && $x[$t] !== null));
        if ($spt($ta, $tb) !== $spt($tb, $ta)) $v[] = "$c: iné poradie tém";
        return $v;
    }

    /** Doprava pri akciách (stránka Doprava). */
    private static function dopravaVety(array $A, array $B): array
    {
        $da = $A['texty']['doprava_akcie'] ?? null; $db = $B['texty']['doprava_akcie'] ?? null;
        if (!is_array($da) || !is_array($db) || Pomocne::rovnake($da, $db)) return [];
        $v = []; $c = 'Doprava pri akciách';
        foreach (['cennik', 'dalsie'] as $kl) {
            $ra = []; foreach ($da[$kl] ?? [] as $x) $ra[$x['nazov']] = $x;
            $rb = []; foreach ($db[$kl] ?? [] as $x) $rb[$x['nazov']] = $x;
            foreach ($rb as $n => $x) {
                if (!isset($ra[$n])) { $v[] = "$c: nový riadok „{$n}“"; continue; }
                if ($ra[$n]['text'] !== $x['text']) $v[] = "$c – $n: „" . self::kratko($x['text'], 60) . '“';
                if (($ra[$n]['odkaz'] ?? null) !== ($x['odkaz'] ?? null)) $v[] = "$c – $n: " . (($x['odkaz'] ?? null) ? 'odkaz na ' . Kontrola::nazovStranky((string)$x['odkaz'], Zmena::sKonstantami($B)) : 'bez odkazu');
            }
            foreach ($ra as $n => $x) if (!isset($rb[$n])) $v[] = "$c: odstránený riadok „{$n}“";
            if (array_values(array_filter(array_keys($ra), fn($n) => isset($rb[$n]))) !== array_values(array_filter(array_keys($rb), fn($n) => isset($ra[$n])))) $v[] = "$c: iné poradie riadkov";
        }
        if (($da['dalsie_uvod'] ?? '') !== ($db['dalsie_uvod'] ?? '')) $v[] = "$c: veta „" . self::kratko($db['dalsie_uvod'], 60) . '“';
        return $v;
    }

    /** Fáza 2e až 2g: vety v katalógu a pri novinkách, časti stránok (stranky.json), texty pre Google, spôsoby platby. */
    private static function faza3Vety(array $A, array $B): array
    {
        $v = []; $BK = Zmena::sKonstantami($B);
        $ka = $A['texty']['katalog_lede'] ?? []; $kb = $B['texty']['katalog_lede'] ?? [];
        foreach (is_array($kb) ? $kb : [] as $p => $x) if (array_key_exists($p, is_array($ka) ? $ka : []) && $ka[$p] !== $x)
            $v[] = 'Veta v katalógu – ' . Kontrola::nazovStranky($p, $BK) . ': ' . ($x === '' ? 'bez vety' : '„' . self::kratko($x, 60) . '“');
        foreach (Obsah::NOVINKY_LEDE as $k => $n) {
            if (!array_key_exists($k, $A['texty']) || !array_key_exists($k, $B['texty']) || $A['texty'][$k] === $B['texty'][$k]) continue;
            $v[] = "$n: " . ($B['texty'][$k] === null ? 'zložená z názvov noviniek („' . self::kratko(Vykreslenie::novinky_lede($BK, $k === 'uvod_novinky_lede'), 60) . '“)' : ($B['texty'][$k] === '' ? 'bez vety' : '„' . self::kratko($B['texty'][$k], 60) . '“'));
        }
        // texty pre Google
        $ga = $A['texty']['stranky'] ?? []; $gb = $B['texty']['stranky'] ?? [];
        $google = [];
        $gk = fn($x) => is_array($x) ? array_intersect_key($x, array_flip(['titulok', 'popis', 'pripona'])) : [];
        // (nová stránka katalógu má texty pre Google od začiatku: tie sú súčasťou vety o novej stránke)
        foreach (is_array($gb) ? $gb : [] as $p => $x) if (!Pomocne::rovnake($gk($x), $gk($ga[$p] ?? null)) && (isset($ga[$p]) || !Vykreslenie::je_kat_podstranka($p))) $google[] = Kontrola::nazovStranky($p, $BK);
        foreach (Obsah::POPIS_GOOGLE as $p => [$m, $k]) if (($A[$m][$k] ?? null) !== ($B[$m][$k] ?? null) && !in_array(Kontrola::nazovStranky($p, $BK), $google, true)) $google[] = Kontrola::nazovStranky($p, $BK);
        if ($google) $v[] = 'Ako ukáže Google: ' . implode(', ', array_unique($google));
        // spôsoby platby (Kontakt)
        $pa = $A['firma']['platby'] ?? null; $pb = $B['firma']['platby'] ?? null;
        if (is_array($pa) && is_array($pb) && !Pomocne::rovnake($pa, $pb))
            $v[] = 'Spôsoby platby na Kontakte: ' . ($pb ? implode(', ', array_map(fn($x) => $x['nazov'] . ($x['pozn'] !== '' ? ' (' . $x['pozn'] . ')' : ''), $pb)) : 'žiadne');
        // časti stránok (staršie letáky, reklama, leták Schiedel)
        foreach (Vykreslenie::CASTI as $o => $str) foreach ($str as $p => $n) {
            $ca = Vykreslenie::cast($A, $p, $o); $cb = Vykreslenie::cast($B, $p, $o);
            if (!$ca || !$cb || Pomocne::rovnake($ca, $cb)) continue;
            if (($ca['akcie_letaky'] ?? true) !== ($cb['akcie_letaky'] ?? true)) $v[] = "$n: letáky zo stránky Akcie sa tu " . (($cb['akcie_letaky'] ?? true) ? 'ukážu' : 'neukážu');
            if ($o === 'kat-obr-571') {
                $fa = $ca['bloky'][0]['fotky'][0] ?? null; $fb = $cb['bloky'][0]['fotky'][0] ?? null;
                $v[] = "$n: " . (!$fb ? 'obrázok odstránený' : (!$fa ? 'nový obrázok' : ($fa['src'] !== $fb['src'] ? 'iný obrázok' : 'popis obrázka')));
                continue;
            }
            if (Pomocne::rovnake($ca['bloky'], $cb['bloky'])) continue;
            $ia = array_column($ca['bloky'], 'id'); $ib = array_column($cb['bloky'], 'id');
            $sa = []; foreach ($ca['bloky'] as $b) $sa[$b['id']] = $b;
            // ako pri novinke: „nový blok Text „…““ (rod sedí pri každom druhu bloku, PDF ostane veľkými písmenami)
            $blok = fn(array $x) => 'časť ' . Bloky::NAZVY[$x['typ']] . ' „' . self::kratko(explode(' · ', Bloky::suhrn($x), 2)[1] ?? '', 50) . '“';
            foreach ($cb['bloky'] as $b) {
                if (!isset(Bloky::NAZVY[$b['typ'] ?? ''])) continue;
                if (!isset($sa[$b['id']])) $v[] = "$n: nová " . $blok($b);
                elseif (!Pomocne::rovnake($sa[$b['id']], $b)) $v[] = "$n: zmenená " . $blok($b);
            }
            foreach ($ca['bloky'] as $b) if (!in_array($b['id'], $ib, true) && isset(Bloky::NAZVY[$b['typ'] ?? ''])) $v[] = "$n: odstránená " . $blok($b);
            if (array_values(array_intersect($ia, $ib)) !== array_values(array_intersect($ib, $ia))) $v[] = "$n: iné poradie";
        }
        return $v;
    }

    /** Etapa 4a: katalóg – vrch stránky, časti, výrobky a karty značiek po jednom, pás značiek na úvode, texty. */
    private static function katalogVety(array $A, array $B): array
    {
        $KA = Vykreslenie::katalog($A); $KB = Vykreslenie::katalog($B);
        if (!$KA || !$KB || Pomocne::rovnake($KA, $KB)) return [];
        $v = []; $bt = fn($x) => Bloky::bezTucneho((string)$x);
        if (($KA['cta_veta'] ?? '') !== ($KB['cta_veta'] ?? '')) $v[] = 'Veta pod výrobkami v katalógu: „' . self::kratko($KB['cta_veta'], 60) . '“';
        if (($KA['uvod']['sortiment'] ?? '') !== ($KB['uvod']['sortiment'] ?? '')) $v[] = 'Text pod dlaždicami katalógu: „' . self::kratko((string)($KB['uvod']['sortiment'] ?? ''), 60) . '“';
        if (($KA['pata'] ?? null) !== ($KB['pata'] ?? null)) $v[] = 'Päta: ' . (int)$KB['pata'] . ' kategórií (na všetkých stránkach)';
        $pa = $KA['uvod']['znacky_pas'] ?? []; $pb = $KB['uvod']['znacky_pas'] ?? [];
        if (!Pomocne::rovnake($pa, $pb)) {
            $na = array_map(fn($x) => $bt($x['nazov']), $pa); $nb = array_map(fn($x) => $bt($x['nazov']), $pb);
            $x = [];
            if ($p = array_diff($nb, $na)) $x[] = 'pribudne ' . implode(', ', $p);
            if ($o = array_diff($na, $nb)) $x[] = 'zmizne ' . implode(', ', $o);
            if (!$x) $x[] = array_values(array_intersect($na, $nb)) !== array_values(array_intersect($nb, $na)) ? 'iné poradie' : 'iné logo';
            $v[] = 'Pás značiek na úvode: ' . implode('; ', $x);
        }
        $sa = []; foreach ($KA['stranky'] as $x) $sa[$x['id']] = $x;
        $sbI = []; foreach ($KB['stranky'] as $x) $sbI[$x['id']] = $x;
        // štruktúra (etapa 4b): nové a odstránené stránky, skrytie a zobrazenie, poradie súrodencov
        $kde = fn(array $K, $rid) => $rid === null ? 'medzi kategóriami' : 'v ' . $bt((string)(array_values(array_filter($K['stranky'], fn($x) => $x['id'] === $rid))[0]['menu'] ?? ''));
        foreach ($KB['stranky'] as $sb) if (!isset($sa[$sb['id']])) {
            $c = count($sb['bloky'] ?? []);
            $v[] = 'Nová stránka katalógu „' . $bt($sb['menu']) . '“ ' . $kde($KB, $sb['rodic'] ?? null) . ($c ? ' (' . Ui::pocet($c, '%d časť', '%d časti', '%d častí') . ')' : '') . (($sb['viditelna'] ?? true) === false ? ', skrytá' : '');
        }
        foreach ($KA['stranky'] as $s0) if (!isset($sbI[$s0['id']])) $v[] = 'Odstránená stránka katalógu „' . $bt($s0['menu']) . '“ (zmizne aj jej adresa)';
        $poradie = function (array $K) { $o = []; foreach ($K['stranky'] as $x) $o[(string)($x['rodic'] ?? '')][] = $x['id']; return $o; };
        $oa = $poradie($KA); $ob = $poradie($KB);
        foreach ($ob as $rid => $ids) {
            $spolu = array_values(array_intersect($ids, $oa[$rid] ?? []));
            if ($spolu !== array_values(array_intersect($oa[$rid] ?? [], $ids))) $v[] = $rid === '' ? 'Katalóg: iné poradie kategórií (menu, dlaždice a päta na všetkých stránkach)' : 'Katalóg: iné poradie stránok ' . $kde($KB, $rid);
        }
        foreach ($KB['stranky'] as $sb) {
            $s0 = $sa[$sb['id']] ?? null;
            if (!$s0 || Pomocne::rovnake($s0, $sb)) continue;
            $n = 'Katalóg – ' . $bt($sb['menu']);
            if ((($s0['viditelna'] ?? true) !== false) !== (($sb['viditelna'] ?? true) !== false)) {
                $pod = count(array_filter($KB['stranky'], fn($x) => in_array($sb['id'], array_column(array_slice(Vykreslenie::kat_rad($B, $x), 0, -1), 'id'), true)));
                $v[] = ($sb['viditelna'] ?? true) === false
                    ? "$n: stránka sa skryje" . ($pod ? ' aj s ' . Ui::pocet($pod, '%d podstránkou', '%d podstránkami', '%d podstránkami') : '') . ' (zmizne z menu, odkazov a hľadania, na svojej adrese ukáže vetu „' . Vykreslenie::kat_skryta_veta($B) . '“)'
                    : "$n: stránka sa znova zobrazí" . ($pod ? ' aj s ' . Ui::pocet($pod, '%d podstránkou', '%d podstránkami', '%d podstránkami') : '');
            }
            if ($s0['menu'] !== $sb['menu']) $v[] = "Katalóg: názov v menu „" . $bt($s0['menu']) . '“ → „' . $bt($sb['menu']) . '“ (na všetkých stránkach webu)';
            if (($s0['nadpis'] ?? '') !== ($sb['nadpis'] ?? '')) $v[] = "$n: nadpis „" . self::kratko($bt($sb['nadpis'] ?? ''), 60) . '“';
            if (($s0['lede'] ?? null) !== ($sb['lede'] ?? null)) $v[] = "$n: " . (($sb['lede'] ?? '') === '' ? 'bez vety pod nadpisom' : 'veta pod nadpisom „' . self::kratko((string)$sb['lede'], 60) . '“');
            if (($s0['karta'] ?? null) !== ($sb['karta'] ?? null)) $v[] = "$n: text na karte „" . self::kratko((string)($sb['karta'] ?? ''), 60) . '“';
            if (!Pomocne::rovnake($s0['dlazdica'] ?? null, $sb['dlazdica'] ?? null)) $v[] = "$n: text na dlaždici kategórie";
            if (!Pomocne::rovnake($s0['foto'] ?? null, $sb['foto'] ?? null)) $v[] = "$n: " . (($sb['foto'] ?? null) === null ? 'bez veľkej fotky hore' : 'iná veľká fotka hore');
            if (Pomocne::rovnake($s0['bloky'] ?? null, $sb['bloky'] ?? null)) continue;
            $ba = []; foreach ($s0['bloky'] ?? [] as $b) $ba[$b['id']] = $b;
            $ib = array_column($sb['bloky'] ?? [], 'id');
            $blok = fn(array $x) => 'časť ' . (Katalog::NAZVY[$x['typ']] ?? $x['typ']) . (in_array($x['typ'], ['vyrobky', 'znacky', 'loga'], true) ? '' : ' „' . self::kratko(explode(' · ', Bloky::suhrn($x), 2)[1] ?? '', 50) . '“');
            foreach ($sb['bloky'] ?? [] as $b) {
                $b0 = $ba[$b['id']] ?? null;
                if (!$b0) { $v[] = "$n: nová " . $blok($b) . (in_array($b['typ'], ['vyrobky', 'znacky'], true) ? ' (' . implode(', ', array_map(fn($x) => $bt($x['nazov'] ?? ''), $b['polozky'])) . ')' : ''); continue; }
                if (Pomocne::rovnake($b0, $b)) continue;
                if (in_array($b['typ'], ['vyrobky', 'znacky'], true)) {
                    $co = $b['typ'] === 'vyrobky' ? ['nový výrobok', 'zmenený výrobok', 'odstránený výrobok'] : ['nová karta značky', 'zmenená karta značky', 'odstránená karta značky'];
                    $pa2 = []; foreach ($b0['polozky'] as $x) $pa2[$x['id'] ?? ''] = $x;
                    $ip = array_column($b['polozky'], 'id');
                    foreach ($b['polozky'] as $x) {
                        $x0 = $pa2[$x['id'] ?? ''] ?? null;
                        if (!$x0) $v[] = "$n: {$co[0]} „" . $bt($x['nazov'] ?? '') . '“' . (($x['fotky'] ?? []) ? ' (' . Ui::pocet(count($x['fotky']), '%d fotka', '%d fotky', '%d fotiek') . ')' : '');
                        elseif (!Pomocne::rovnake($x0, $x)) $v[] = "$n: {$co[1]} „" . $bt($x['nazov'] ?? '') . '“';
                    }
                    foreach ($b0['polozky'] as $x) if (!in_array($x['id'] ?? '', $ip, true)) $v[] = "$n: {$co[2]} „" . $bt($x['nazov'] ?? '') . '“';
                    if (array_values(array_intersect(array_column($b0['polozky'], 'id'), $ip)) !== array_values(array_intersect($ip, array_column($b0['polozky'], 'id')))) $v[] = "$n: iné poradie v časti " . Katalog::NAZVY[$b['typ']];
                } else $v[] = "$n: zmenená " . $blok($b);
            }
            foreach ($s0['bloky'] ?? [] as $b) if (!in_array($b['id'], $ib, true)) $v[] = "$n: odstránená " . $blok($b);
            $ia = array_column($s0['bloky'] ?? [], 'id');   // (nie kľúče poľa: id z číslic by PHP zmenil na číslo)
            if (array_values(array_intersect($ia, $ib)) !== array_values(array_intersect($ib, $ia))) $v[] = "$n: iné poradie častí";
        }
        return $v;
    }

    /** Vety o zmene z údajov $A (teraz na webe) na $B (koncept). */
    public static function vety(array $A, array $B): array
    {
        $v = [];
        // hodiny a oznamy
        // (objekty sa porovnávajú bez ohľadu na poradie kľúčov – Pomocne::rovnake: údaje z balíka ich majú v abecednom poradí,
        // formulár nie, a obyčajné !== by hlásilo zmenu, ktorá nie je)
        if (!Pomocne::rovnake($A['firma']['hodiny'], $B['firma']['hodiny'])) $v[] = 'Otváracie hodiny: ' . self::hodiny($A) . ' → ' . self::hodiny($B);
        $va = array_map([Vykreslenie::class, 'vynimka_text'], $A['firma']['vynimky'] ?? []);
        $vb = array_map([Vykreslenie::class, 'vynimka_text'], $B['firma']['vynimky'] ?? []);
        foreach (array_diff($vb, $va) as $x) $v[] = 'Nový oznam pri hodinách: ' . $x;
        foreach (array_diff($va, $vb) as $x) $v[] = 'Odstránený oznam: ' . $x;
        foreach (['mobil' => 'Mobil', 'pevna' => 'Pevná linka', 'email' => 'E-mail'] + Obsah::FIRMA as $k => $n)
            if (($A['firma'][$k] ?? null) !== ($B['firma'][$k] ?? null) && isset($B['firma'][$k]))
                $v[] = $k === 'mapa' ? 'Odkaz na mapu (Navigovať do predajne): nový' : "$n: " . ($A['firma'][$k] ?? '') . " → {$B['firma'][$k]} (na všetkých stránkach)";
        array_push($v, ...self::obrazkyVety($A, $B));
        // akcie
        $aa = self::podlaId($A['akcie']['akcie']); $ab = self::podlaId($B['akcie']['akcie']);
        foreach ($ab as $id => $b) {
            $a = $aa[$id] ?? null; $n = '„' . $b['nazov'] . '“';
            // obsah novej akcie jedným riadkom: „3 ceny, 3 fotky, leták, 1 PDF, na úvode: nie“
            if (!$a) { $o = self::obsahNovej($b, true); $v[] = "Nová akcia $n: " . ($o !== '' ? "$o, " : '') . 'na úvode: ' . (!empty($b['na_uvode']) && !empty($b['stranka']) && !empty($b['viditelna']) ? 'áno' : 'nie'); continue; }
            if ($a['viditelna'] !== $b['viditelna']) $v[] = ($b['viditelna'] ? 'Znova zobrazená akcia ' : 'Skrytá akcia ') . $n;
            if ($a['nazov'] !== $b['nazov']) $v[] = "Názov akcie: „{$a['nazov']}“ → $n";
            if ($a['stitok'] !== $b['stitok']) $v[] = "Červená nálepka akcie $n: {$a['stitok']} → {$b['stitok']}";
            if ($a['karta'] !== $b['karta']) $v[] = "Text akcie $n: „" . self::kratko($b['karta']) . '“';
            if (($a['na_uvode'] ?? false) !== ($b['na_uvode'] ?? false) && $b['viditelna']) $v[] = ($b['na_uvode'] ? 'Na úvod pribudne akcia ' : 'Z úvodu ustúpi akcia ') . $n;
            $ca = self::ceny($a); $cb = self::ceny($b);
            foreach ($cb as $p => $c) if (!isset($ca[$p])) $v[] = "Akcia $n: nová cena $p – $c"; elseif ($ca[$p] !== $c) $v[] = "Akcia $n: $p {$ca[$p]} → $c";
            foreach ($ca as $p => $c) if (!isset($cb[$p])) $v[] = "Akcia $n: odstránená cena $p – $c";
            // nadpis nad tabuľkou cien sa zmení aj bez zmeny cien (iný nadpis tabuľky alebo poznámka, potvrdenie cien po novom cenníku)
            if ($ca === $cb && !empty($b['ceny']) && $A['cennik']['aktualny'] === $B['cennik']['aktualny']) {
                $zb = $b['ceny_zadane'] ?? null;
                if ($zb !== null && $zb !== ($a['ceny_zadane'] ?? null)) $v[] = "Akcia $n: nad cenami bude „Akciové ceny (zadané $zb)“ namiesto odkazu na cenník";
                elseif ($zb === null && ($a['cennik'] ?? null) !== ($b['cennik'] ?? null) && ($b['cennik'] ?? null) === $B['cennik']['aktualny']) $v[] = "Akcia $n: ceny platia aj podľa cenníka z " . Vykreslenie::cennik_aktualny($B)['datum'];
            }
            if (($a['letak']['src'] ?? null) !== ($b['letak']['src'] ?? null)) $v[] = "Akcia $n: " . ($b['letak'] ? 'nová fotka letáku' : 'bez fotky letáku');
            if (count($a['pdf']) !== count($b['pdf'])) $v[] = "Akcia $n: letákov PDF " . count($a['pdf']) . ' → ' . count($b['pdf']);
            else {
                // tie isté PDF v inom poradí: jedna veta o poradí, text odkazu sa porovná s tým istým PDF (nie s tým,
                // ktoré bolo na jeho mieste)
                $sa = array_column($a['pdf'], 'subor'); $sb = array_column($b['pdf'], 'subor');
                $preh = $sa !== $sb && count($sa) === count($a['pdf']) && count($sb) === count($b['pdf']) && !array_diff($sa, $sb) && !array_diff($sb, $sa);
                if ($preh) $v[] = "Akcia $n: iné poradie letákov PDF";
                foreach ($b['pdf'] as $j => $p) {
                    $stare = $a['pdf'][$preh ? (int)array_search($p['subor'], $sa, true) : $j];
                    if (Vykreslenie::pdf_text($a, $stare) !== Vykreslenie::pdf_text($b, $p) && $a['nazov'] === $b['nazov']) $v[] = "Akcia $n: text odkazu na PDF „" . self::kratko(Vykreslenie::pdf_text($b, $p), 60) . '“';
                }
            }
            // fáza 2: veta o zľavách, odkaz na cenník, karta bez stránky (kam vedie, text odkazu)
            if (($a['zlava_veta'] ?? true) !== ($b['zlava_veta'] ?? true)) $v[] = "Akcia $n: " . (($b['zlava_veta'] ?? true) ? 'znova s vetou o zľavách so zákazníckou kartou' : 'bez vety o zľavách so zákazníckou kartou');
            if (($a['cennik_odkaz'] ?? true) !== ($b['cennik_odkaz'] ?? true)) $v[] = "Akcia $n: " . (($b['cennik_odkaz'] ?? true) ? 'znova s odkazom na cenník akcií' : 'bez odkazu na cenník akcií');
            if (!$b['stranka'] && ($a['odkaz']['stranka'] ?? null) !== ($b['odkaz']['stranka'] ?? null)) $v[] = "Karta $n vedie na " . Kontrola::nazovStranky((string)$b['odkaz']['stranka'], Zmena::sKonstantami($B));
            if (!$b['stranka'] && ($a['odkaz']['text'] ?? null) !== ($b['odkaz']['text'] ?? null)) $v[] = "Karta $n: text odkazu „{$b['odkaz']['text']}“";
            // obrázok na karte: fotka tovaru nahratá alebo odstránená (miniatúru letáku hlási veta o fotke letáku)
            if (($a['nahlad']['src'] ?? null) !== ($b['nahlad']['src'] ?? null) && (!empty($a['nahlad']['foto']) || !empty($b['nahlad']['foto'])))
                $v[] = "Akcia $n: " . (!empty($b['nahlad']['foto']) ? 'nový obrázok na karte' : (!empty($b['nahlad']) ? 'na karte bude znova leták' : 'bez obrázka na karte'));
            if (($hv = self::hlavickaVeta($a['hlavicka'] ?? null, $b['hlavicka'] ?? null)) !== null) $v[] = "Akcia $n: $hv";
            array_push($v, ...self::fotkyTovaru($a, $b, $n));
            if (!Pomocne::rovnake($a['seo'] ?? null, $b['seo'] ?? null) && $a['nazov'] === $b['nazov']) $v[] = "Akcia $n: to, ako ju ukáže Google";
            // dátum „Platí do“ je na stránke akcie a na karte („Akcia platí do …“); správa podľa neho pripomenie skrytie akcie
            if (($a['plati_do'] ?? null) !== ($b['plati_do'] ?? null))
                $v[] = "Akcia $n: " . (!empty($b['plati_do']) ? 'platí do ' . (Kontrola::datum((string)$b['plati_do']) ?? $b['plati_do']) : 'bez dátumu „Platí do“');
        }
        if (array_keys($aa) !== array_values(array_filter(array_keys($ab), fn($id) => isset($aa[$id])))) $v[] = 'Iné poradie akcií';
        // cenník a letáky
        if ($A['cennik']['aktualny'] !== $B['cennik']['aktualny']) $v[] = 'Nový cenník akcií z ' . Vykreslenie::cennik_aktualny($B)['datum'];
        $la = array_column($A['cennik']['stare_letaky'], 'text'); $lb = array_column($B['cennik']['stare_letaky'], 'text');
        foreach (array_diff($lb, $la) as $x) $v[] = "Nový leták: $x";
        foreach (array_diff($la, $lb) as $x) $v[] = "Odstránený leták: $x";
        // novinky
        $na = self::podlaId($A['novinky']['novinky']); $nb = self::podlaId($B['novinky']['novinky']);
        foreach ($nb as $id => $b) {
            $a = $na[$id] ?? null; $n = '„' . $b['nazov'] . '“';
            if (!$a) { $v[] = "Nová novinka $n" . (($o = self::obsahNovej($b, false)) !== '' ? ": $o" : ''); continue; }
            if ($a['viditelna'] !== $b['viditelna']) $v[] = ($b['viditelna'] ? 'Znova zobrazená novinka ' : 'Skrytá novinka ') . $n;
            if ($a['nazov'] !== $b['nazov']) $v[] = "Názov novinky: „{$a['nazov']}“ → $n";
            if ($a['popis'] !== $b['popis']) $v[] = "Popis novinky $n: „" . self::kratko($b['popis']) . '“';
            if ($a['odseky'] !== $b['odseky']) $v[] = "Text novinky $n";
            if (count($a['fotky']) !== count($b['fotky'])) $v[] = "Novinka $n: fotiek " . count($a['fotky']) . ' → ' . count($b['fotky']);
            if (count($a['pdf']) !== count($b['pdf'])) $v[] = "Novinka $n: PDF " . count($a['pdf']) . ' → ' . count($b['pdf']);
            if (!empty($a['na_uvode']) !== !empty($b['na_uvode'])) $v[] = (!empty($b['na_uvode']) ? 'Na úvod: novinka ' : 'Z úvodu: novinka ') . $n;
            if (($hv = self::hlavickaVeta($a['hlavicka'] ?? null, $b['hlavicka'] ?? null)) !== null) $v[] = "Novinka $n: $hv";
            array_push($v, ...self::novinkaObsah($a, $b, $n));
        }
        if (!Pomocne::rovnake($A['novinky']['kategorie'], $B['novinky']['kategorie'])) $v[] = 'Novinky v katalógu (kategórie)';
        // galéria
        $albA = []; foreach ($A['galeria']['albumy'] as $x) $albA[$x['id']] = $x;
        $albB = []; foreach ($B['galeria']['albumy'] as $x) $albB[$x['id']] = $x;
        foreach ($albA as $id => $x) if (!isset($albB[$id])) $v[] = "Galéria: odstránený album „{$x['nadpis']}“";
        $spol = fn(array $o, array $druhe) => array_values(array_filter(array_keys($o), fn($id) => isset($druhe[$id])));
        if ($spol($albA, $albB) !== $spol($albB, $albA)) $v[] = 'Galéria: iné poradie albumov';
        foreach ($B['galeria']['albumy'] as $b) {
            if (!isset($albA[$b['id']])) { $v[] = "Galéria: nový album „{$b['nadpis']}“ (" . Ui::pocet(count($b['fotky']), '%d fotka', '%d fotky', '%d fotiek') . ')'; continue; }
            if ($albA[$b['id']]['nadpis'] !== $b['nadpis']) $v[] = "Galéria: album „{$albA[$b['id']]['nadpis']}“ sa volá „{$b['nadpis']}“";
            $a = self::podlaId($albA[$b['id']]['fotky']); $fb = self::podlaId($b['fotky']);
            foreach ($fb as $id => $f) {
                $o = $a[$id] ?? null;
                if (!$o) $v[] = "Galéria {$b['nadpis']}: nová fotka „" . self::kratko($f['popis'], 50) . '“';
                elseif ($o['src'] !== $f['src']) $v[] = "Galéria {$b['nadpis']}: nahradená fotka „" . self::kratko($f['popis'], 50) . '“';
                elseif (($o['viditelna'] ?? true) !== ($f['viditelna'] ?? true)) $v[] = "Galéria {$b['nadpis']}: " . (($f['viditelna'] ?? true) ? 'zobrazená' : 'skrytá') . ' fotka „' . self::kratko($f['popis'], 50) . '“';
                elseif ($o['popis'] !== $f['popis']) $v[] = "Galéria {$b['nadpis']}: popis „" . self::kratko($o['popis'], 40) . '“ → „' . self::kratko($f['popis'], 40) . '“';
                // iné miesto, ktoré musí byť na fotke vždy vidieť (dlaždica v galérii sa oreže inak)
                if ($o && $o['src'] === $f['src'] && ($o['pos'] ?? '') !== ($f['pos'] ?? '')) $v[] = "Galéria {$b['nadpis']}: iný výrez fotky „" . self::kratko($f['popis'], 50) . '“';
            }
            foreach ($a as $id => $o) if (!isset($fb[$id])) $v[] = "Galéria {$b['nadpis']}: odstránená fotka „" . self::kratko($o['popis'], 50) . '“';
            if (array_values(array_filter(array_keys($a), fn($id) => isset($fb[$id]))) !== array_values(array_filter(array_keys($fb), fn($id) => isset($a[$id])))) $v[] = "Galéria {$b['nadpis']}: iné poradie fotiek";
        }
        // texty
        foreach (Obsah::TEXTY as $k => [$n]) if (($A['texty'][$k] ?? null) !== ($B['texty'][$k] ?? null))
            $v[] = is_string($B['texty'][$k]) ? "$n: „" . self::kratko($A['texty'][$k], 40) . '“ → „' . self::kratko($B['texty'][$k], 60) . '“' : "$n (zmenený text)";
        array_push($v, ...self::zlavyVety($A, $B), ...self::casteVety($A, $B), ...self::dopravaVety($A, $B), ...self::faza3Vety($A, $B), ...self::etapa3Vety($A, $B), ...self::katalogVety($A, $B));
        if (count($v) > 30) $v = array_merge(array_slice($v, 0, 29), ['… a ďalšie zmeny (' . (count($v) - 29) . ')']);
        return $v;
    }

    /** Vrch stránok, karty služieb na úvode, Vlastná doprava a fotky na stránkach (oprava 4, etapa 3). */
    private static function etapa3Vety(array $A, array $B): array
    {
        $v = []; $BK = Zmena::sKonstantami($B);
        $sa = is_array($A['texty']['stranky'] ?? null) ? $A['texty']['stranky'] : []; $sb = is_array($B['texty']['stranky'] ?? null) ? $B['texty']['stranky'] : [];
        foreach ($sb as $p => $x) {
            $ha = $sa[$p]['hlava'] ?? null; $hb = is_array($x) ? ($x['hlava'] ?? null) : null;
            if (!is_array($ha) || !is_array($hb) || Pomocne::rovnake($ha, $hb)) continue;
            $co = [];
            if (($ha['nad'] ?? '') !== ($hb['nad'] ?? '')) $co[] = 'malý nápis „' . self::kratko((string)($hb['nad'] ?? ''), 30) . '“';
            if (($ha['h1'] ?? '') !== ($hb['h1'] ?? '')) $co[] = 'nadpis „' . self::kratko((string)($hb['h1'] ?? ''), 50) . '“';
            if (($ha['lede'] ?? null) !== ($hb['lede'] ?? null)) $co[] = ($hb['lede'] ?? null) === 'auto' ? 'veta pod nadpisom ako doteraz' : (($hb['lede'] ?? '') === '' ? 'bez vety pod nadpisom' : 'veta pod nadpisom „' . self::kratko((string)$hb['lede'], 50) . '“');
            if (!Pomocne::rovnake($ha['foto'] ?? null, $hb['foto'] ?? null)) $co[] = ($hb['foto'] ?? null) === null ? 'bez veľkej fotky' : 'iná veľká fotka';
            $v[] = 'Vrch stránky ' . Kontrola::nazovStranky((string)$p, $BK) . ': ' . implode(', ', $co ?: ['zmenený']);
        }
        $ua = $A['texty']['uvod_sluzby'] ?? null; $ub = $B['texty']['uvod_sluzby'] ?? null;
        if ($ua !== null && $ub !== null && !Pomocne::rovnake($ua, $ub))
            $v[] = 'Služby na úvode: ' . ($ub === 'sluzby' ? 'rovnako ako na stránke Služby' : (is_array($ub) ? Ui::pocet(count($ub), '%d karta', '%d karty', '%d kariet') : 'zmenené'));
        $da = $A['texty']['sluzby_doprava'] ?? null; $db = $B['texty']['sluzby_doprava'] ?? null;
        if (is_array($da) && is_array($db) && !Pomocne::rovnake($da, $db)) {
            $co = [];
            if (($da['nadpis'] ?? '') !== ($db['nadpis'] ?? '')) $co[] = 'nadpis „' . self::kratko((string)($db['nadpis'] ?? ''), 40) . '“';
            if (($da['text'] ?? '') !== ($db['text'] ?? '')) $co[] = 'text';
            if (!Pomocne::rovnake($da['obr'] ?? null, $db['obr'] ?? null)) $co[] = 'iný obrázok';
            $v[] = 'Vlastná doprava na Službách: ' . implode(', ', $co ?: ['zmenená']);
        }
        $fa = is_array($A['texty']['foto_stranok'] ?? null) ? $A['texty']['foto_stranok'] : []; $fb = is_array($B['texty']['foto_stranok'] ?? null) ? $B['texty']['foto_stranok'] : [];
        $mena = ['kontakt-dvor' => 'fotka dvora na Kontakte', 'onas-foto' => 'fotka v O nás', 'onas-tabula' => 'fotka tabule v O nás', 'doprava-foto' => 'obrázok na Doprave'];
        foreach ($fb as $m => $x) if (isset($fa[$m]) && !Pomocne::rovnake($fa[$m], $x)) $v[] = 'Na stránke: ' . ($mena[$m] ?? $m) . ' – ' . (($x['zdroj'] ?? '') === 'sprava' ? 'nová fotka' : 'pôvodná fotka');
        return $v;
    }
}
