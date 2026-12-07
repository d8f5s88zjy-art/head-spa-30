<?php
// Časté otázky (data/caste.json): otázky a odpovede na stránke Časté otázky a v údajoch pre Google (oblasti faq, faq-ld);
// odpovede s rovnakým id používa aj chat na webe (Vykreslenie::asistent_otazky). Ako Ulohy a Obsah: z formulára vyrobí
// nové údaje, nič nezapisuje na web – výsledok ide do rozpracovanej zmeny a na web až po náhľade a Zverejniť.
// Premenné v odpovediach ({hodiny_veta}, {cennik_datum}, {telefon}, {zlava_hotovost}…) vidí majiteľ ako slová v hranatých
// zátvorkách („[otváracie hodiny]“) a vkladá ich tlačidlami; do údajov sa uložia ako premenné, ktoré dopĺňa vykreslenie.
defined('SPRAVA') || exit;

final class Caste
{
    const OTAZOK = 40, OTAZKA = 150, ODPOVED = 1200, NAHRADA = 600, TEMA = 60;
    /** Premenná v údajoch => slovo, ktoré vidí majiteľ (aj tlačidlo na vloženie). */
    const SLOVA = ['{hodiny_veta}' => '[otváracie hodiny]', '{Hodiny_veta}' => '[Otváracie hodiny]', '{cennik_datum}' => '[dátum cenníka]',
                   '{telefon}' => '[telefón]', '{zlava_hotovost}' => '[zľava v hotovosti]', '{zlava_karta}' => '[zľava kartou]'];
    /** Témy, ktoré sa na webe ukazujú spolu s inou témou (otázka o hodinách je pri kontakte, faq_vm). */
    const SPOLU = ['hodiny' => 'kontakt'];

    public static function naSlova(string $t): string { return strtr($t, self::SLOVA); }

    public static function zoSlov(string $t): string { return strtr($t, array_flip(self::SLOVA)); }

    public static function index(array $D, string $id): ?int
    {
        foreach ($D['caste']['otazky'] as $i => $o) if ($o['id'] === $id) return $i;
        return null;
    }

    /** Témy s nadpisom (tie sú na webe) v poradí: [id => nadpis]. */
    public static function temy(array $D): array
    {
        $von = [];
        foreach ($D['caste']['temy'] as [$t, $n]) if ($n !== null && $n !== '') $von[$t] = $n;
        return $von;
    }

    /** Téma, pod ktorou je otázka na webe (hodiny pri kontakte). */
    public static function skupina(string $tema): string { return self::SPOLU[$tema] ?? $tema; }

    /** Otázky po témach v poradí webu: [id témy => [nadpis, [index otázky, …]]]; otázky témy bez nadpisu (na webe nie sú)
     *  pod kľúčom ''. */
    public static function skupiny(array $D): array
    {
        $von = [];
        foreach (self::temy($D) as $t => $n) $von[$t] = [$n, []];
        foreach ($D['caste']['otazky'] as $i => $o) {
            $s = self::skupina($o['tema']);
            if (isset($von[$s])) $von[$s][1][] = $i; else { $von[''] = $von[''] ?? ['Bez témy (na webe sa neukazujú)', []]; $von[''][1][] = $i; }
        }
        return $von;
    }

    /** Ceny akcie, na ktorú je odpoveď naviazaná (väzba): [akcia alebo null, [ceny]]. */
    public static function akciaVazby(array $D, array $v): array
    {
        foreach ($D['akcie']['akcie'] as $a) if ($a['id'] === ($v['akcia'] ?? null)) return [$a, array_merge([], ...array_map(fn($t) => array_column($t['riadky'], 1), $a['ceny'] ?: [['riadky' => []]]))];
        return [null, []];
    }

    /** Je na webe namiesto odpovede náhradná veta (cena v akcii sa zmenila alebo akcia skončila)? */
    public static function nahradena(array $D, array $o): bool
    {
        foreach (Vykreslenie::caste_odpovede(Zmena::sKonstantami($D)) as [$i, , , $a]) if ($i === $o['id']) return isset($o['vazba']) && $a === $o['vazba']['nahrada'];
        return false;
    }

    /** Text z formulára: čistý text s premennými namiesto slov; [text, chyba]. */
    private static function textZFormulara($v, string $pole, int $min, int $max, array $D): array
    {
        $t = Kontrola::text(str_replace(["\r\n", "\r", "\n"], ' ', (string)(is_string($v) ? $v : '')), $max + 200);
        if ($e = Kontrola::chybaTextu($t, $pole, $min, $max)) return [null, $e];
        $p = self::zoSlov($t);
        if (!Vykreslenie::zlavy($D) && (str_contains($p, '{zlava_hotovost}') || str_contains($p, '{zlava_karta}')))
            return [null, "V poli $pole sú slová [zľava v hotovosti] alebo [zľava kartou], ale zľavy so zákazníckou kartou ešte nie sú v Cenník a letáky. Napíšte percentá číslom."];
        return [$p, null];
    }

    /** Uloží otázku z formulára ($id null = nová). Vráti [$D, chyba, varovania, id]. */
    public static function otazka(array $D, ?string $id, array $post): array
    {
        $i = $id === null ? null : self::index($D, $id);
        if ($id !== null && $i === null) return [$D, 'Otázka neexistuje.', [], $id];
        $stara = $i === null ? null : $D['caste']['otazky'][$i];
        if ($stara === null && count($D['caste']['otazky']) >= self::OTAZOK) return [$D, 'Časté otázky môžu mať najviac ' . self::OTAZOK . ' otázok. Najprv niektorú odstráňte.', [], $id];
        [$q, $e] = self::textZFormulara($post['otazka'] ?? '', 'Otázka', 5, self::OTAZKA, $D);
        if ($e) return [$D, $e, [], $id];
        [$a, $e] = self::textZFormulara($post['odpoved'] ?? '', 'Odpoveď', 10, self::ODPOVED, $D);
        if ($e) return [$D, $e, [], $id];
        // nezmenený text ostane do bajtu (aj s pevnými medzerami a premennými, ako je uložený)
        if ($stara && Bloky::rovnake($q, $stara['otazka'])) $q = $stara['otazka'];
        if ($stara && Bloky::rovnake($a, $stara['odpoved'])) $a = $stara['odpoved'];
        foreach ($D['caste']['otazky'] as $o) if ($o['id'] !== ($stara['id'] ?? null) && Bloky::rovnake($o['otazka'], $q)) return [$D, 'Takú otázku už v Častých otázkach máte.', [], $id];
        // téma: existujúca (s nadpisom) alebo nová
        $temy = self::temy($D);
        $t = (string)($post['tema'] ?? '');
        if ($t === 'nova') {
            [$nt, $e] = self::textZFormulara($post['tema_nova'] ?? '', 'Nová téma', 3, self::TEMA, $D);
            if ($e) return [$D, $e, [], $id];
            foreach ($temy as $k => $n) if (Bloky::rovnake($n, $nt)) $t = $k;
            if ($t === 'nova') {
                $zaklad = Kontrola::slug($nt, 40); $t = $zaklad; $k = 2;
                while (in_array($t, array_column($D['caste']['temy'], 0), true)) $t = $zaklad . '-' . $k++;
                $D['caste']['temy'][] = [$t, $nt];
            }
        } elseif (!isset($temy[$t])) return [$D, 'Vyberte tému otázky.', [], $id];
        // otázka o hodinách je v téme bez nadpisu, ktorá sa ukazuje pri kontakte: výber „Kontakt…“ ju tam nechá
        if ($stara && self::skupina($stara['tema']) === $t) $t = $stara['tema'];
        $o = $stara ?? ['id' => ''];
        $o = array_merge($o, ['otazka' => $q, 'odpoved' => $a, 'tema' => $t]);
        if ($stara === null) {
            $zaklad = 'otazka-' . Kontrola::slug($q, 40); $nid = $zaklad; $k = 2;
            while (self::index($D, $nid) !== null) $nid = $zaklad . '-' . $k++;
            $o['id'] = $nid;
        }
        // väzba na ceny akcie: náhradná veta; ceny, ktoré odpoveď spomína, sa po zmene odpovede zoberú z akcie znova
        $var = [];
        if (isset($o['vazba']) && is_array($o['vazba'])) {
            [$nh, $e] = self::textZFormulara($post['nahrada'] ?? $o['vazba']['nahrada'], 'Veta namiesto odpovede', 10, self::NAHRADA, $D);
            if ($e) return [$D, $e, [], $id];
            if (!Bloky::rovnake($nh, $o['vazba']['nahrada'])) $o['vazba']['nahrada'] = $nh;
            if ($stara && $a !== $stara['odpoved']) {
                [$ak, $ceny] = self::akciaVazby($D, $o['vazba']);
                $o['vazba']['ceny'] = array_values(array_filter($ceny, fn($c) => ($n = self::cislo($c)) !== '' && preg_match('/(?<![\d,])' . preg_quote($n, '/') . '(?![\d,])/u', $a)));
                if ($ak && !$o['vazba']['ceny']) $var[] = 'Odpoveď nespomína žiadnu cenu z akcie „' . $ak['nazov'] . '“. Pri zmene cien v akcii sa už sama nenahradí.';
            }
        }
        if ($stara === null) $D['caste']['otazky'][] = $o; else $D['caste']['otazky'][$i] = $o;
        $D = self::bezPrazdnychTem($D);
        return [$D, null, $var, $o['id']];
    }

    /** Číslo ceny bez jednotky („4,42 €/vrece“ → „4,42“). */
    private static function cislo(string $c): string
    {
        return preg_match('/(\d[\d ]*(?:,\d{1,2})?)/u', preg_replace('/^od\s+/u', '', $c), $m) ? trim($m[1]) : '';
    }

    /** Téma s nadpisom bez otázok (aj otázok tém, ktoré sa ukazujú pri nej) zmizne zo zoznamu tém. */
    private static function bezPrazdnychTem(array $D): array
    {
        $pouzite = [];
        foreach ($D['caste']['otazky'] as $o) { $pouzite[$o['tema']] = 1; $pouzite[self::skupina($o['tema'])] = 1; }
        $D['caste']['temy'] = array_values(array_filter($D['caste']['temy'], fn($t) => $t[1] === null || $t[1] === '' || isset($pouzite[$t[0]])));
        return $D;
    }

    public static function zmazat(array $D, string $id): array
    {
        $i = self::index($D, $id);
        if ($i === null) return [$D, 'Otázka neexistuje.'];
        if (count($D['caste']['otazky']) <= 1) return [$D, 'Aspoň jedna otázka musí ostať.'];
        array_splice($D['caste']['otazky'], $i, 1);
        return [self::bezPrazdnychTem($D), null];
    }

    /** Posun otázky o jedno miesto v jej téme na webe (-1 vyššie, +1 nižšie). */
    public static function posun(array $D, string $id, int $smer): array
    {
        $i = self::index($D, $id);
        if ($i === null) return [$D, 'Otázka neexistuje.'];
        $s = self::skupina($D['caste']['otazky'][$i]['tema']);
        $poradie = array_keys(array_filter($D['caste']['otazky'], fn($o) => self::skupina($o['tema']) === $s));
        $k = array_search($i, $poradie, true) + $smer;
        if ($k < 0 || $k >= count($poradie)) return [$D, null];
        $j = $poradie[$k];
        [$D['caste']['otazky'][$i], $D['caste']['otazky'][$j]] = [$D['caste']['otazky'][$j], $D['caste']['otazky'][$i]];
        return [$D, null];
    }

    /** Premenovanie témy (nadpis nad otázkami na webe). */
    public static function temaUloz(array $D, string $tema, $nadpis): array
    {
        $temy = self::temy($D);
        if (!isset($temy[$tema])) return [$D, 'Téma neexistuje.'];
        [$n, $e] = self::textZFormulara($nadpis, 'Názov témy', 3, self::TEMA, $D);
        if ($e) return [$D, $e];
        if (Bloky::rovnake($n, $temy[$tema])) return [$D, null];
        foreach ($temy as $k => $x) if ($k !== $tema && Bloky::rovnake($x, $n)) return [$D, 'Takú tému už máte.'];
        foreach ($D['caste']['temy'] as &$t) if ($t[0] === $tema) $t[1] = $n;
        unset($t);
        return [$D, null];
    }

    /** Posun témy medzi témami s nadpisom (-1 vyššie, +1 nižšie). */
    public static function temaPosun(array $D, string $tema, int $smer): array
    {
        $poradie = array_keys(array_filter($D['caste']['temy'], fn($t) => $t[1] !== null && $t[1] !== ''));
        $i = null;
        foreach ($poradie as $k => $j) if ($D['caste']['temy'][$j][0] === $tema) $i = $k;
        if ($i === null) return [$D, 'Téma neexistuje.'];
        $k = $i + $smer;
        if ($k < 0 || $k >= count($poradie)) return [$D, null];
        [$a, $b] = [$poradie[$i], $poradie[$k]];
        [$D['caste']['temy'][$a], $D['caste']['temy'][$b]] = [$D['caste']['temy'][$b], $D['caste']['temy'][$a]];
        return [$D, null];
    }
}
