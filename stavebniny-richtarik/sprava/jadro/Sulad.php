<?php
// Súlad textov (náhľad): keď koncept zmení sumu v akcii (cena, poznámka pod tabuľkou, text akcie) alebo percentá zliav so
// zákazníckou kartou, náhľad nájde starú sumu či percento v textoch, ktoré sa samé nezmenia – doprava pri akciách, odpovede
// častých otázok, texty pre Google pri akciách, obsah noviniek – a ponúkne ich jedným ťuknutím nahradiť („Nahradiť aj tam“,
// úkon nahradit-suvis). Čo sa nahradí, sa vždy zistí znova z údajov na webe a konceptu, nič sa neberie z formulára.
defined('SPRAVA') || exit;

final class Sulad
{
    /** Vzor sumy v eurách v texte (číslo pred znakom €, nie časť iného čísla). */
    public static function vzorSumy(string $c): string
    {
        return '/(?<![\d,])(?<!\d[ \x{a0}])' . str_replace(' ', '[ \x{a0}]', preg_quote($c, '/')) . '(?=[ \x{a0}]?€)/u';
    }

    /** Vzor percenta (číslo pred „ %“). */
    public static function vzorPercenta(string $c): string
    {
        return '/(?<![\d,])' . preg_quote($c, '/') . '(?=[ \x{a0}]%)/u';
    }

    private static function sumy(string $t, string $kl): array
    {
        preg_match_all('/(\d[\d \x{a0}]*(?:,\d{1,2})?)[ \x{a0}]?€/u', $t, $m);
        return array_map(fn($x) => [$kl, trim(preg_replace('/[ \x{a0}]+/u', ' ', $x))], $m[1]);
    }

    /** Sumy akcie s kľúčom, ktorý spája tú istú sumu pred a po zmene (riadok tabuľky podľa výrobku, inak pole a poradie). */
    private static function sumyAkcie(array $a): array
    {
        $von = [];
        foreach (self::sumy((string)$a['karta'], 'k') as $k => [$kl, $c]) $von[] = ["k|$k", $c];
        foreach (self::sumy((string)$a['stitok'], 's') as $k => [$kl, $c]) $von[] = ["s|$k", $c];
        foreach (array_values($a['ceny'] ?? []) as $ti => $t) {
            foreach ($t['riadky'] as $r) foreach (self::sumy((string)$r[1], '') as $k => [, $c]) $von[] = ["r|$ti|{$r[0]}|$k", $c];
            foreach (self::sumy((string)($t['poznamka'] ?? ''), '') as $k => [, $c]) $von[] = ["p|$ti|$k", $c];
        }
        return $von;
    }

    /** Najdlhšie slovo názvu akcie (aspoň 5 písmen), podľa ktorého sa hľadá odpoveď v častých otázkach. */
    private static function slovo(string $nazov): string
    {
        $s = '';
        foreach (preg_split('/[^\p{L}]+/u', $nazov) as $w) if (mb_strlen($w) >= 5 && mb_strlen($w) > mb_strlen($s)) $s = $w;
        return $s;
    }

    /** Texty, ktoré patria k akcii: riadky dopravy pri akciách (akcia alebo odkaz na jej stránku) a odpovede častých otázok
     *  (väzba na akciu alebo spomínajú jej názov). [kľúč => [popis pre majiteľa, text]] */
    private static function miestaAkcie(array $D, array $a): array
    {
        $m = [];
        foreach (['cennik', 'dalsie'] as $kl) foreach ($D['texty']['doprava_akcie'][$kl] ?? [] as $j => $x)
            if (($x['akcia'] ?? null) === $a['id'] || ($a['stranka'] && ($x['odkaz'] ?? null) === $a['stranka'])) $m["d|$kl|$j"] = ['Doprava pri akciách (' . $x['nazov'] . ')', (string)$x['text']];
        $slovo = self::slovo($a['nazov']);
        foreach ($D['caste']['otazky'] as $j => $o)
            if ((($o['vazba']['akcia'] ?? null) === $a['id']) || ($slovo !== '' && mb_stripos($o['odpoved'], $slovo) !== false)) $m["q|$j"] = ['Časté otázky („' . $o['otazka'] . '“)', (string)$o['odpoved']];
        return $m;
    }

    /** Staré sumy z akcií, ktoré koncept zmenil, a texty, v ktorých ešte sú. $A = údaje na webe, $B = koncept.
     *  [['id', 'nazov', 'stara', 'nova' (null = nedá sa určiť), 'kde' => [popisy], 'polia' => [kľúče]], …] */
    public static function akcie(array $A, array $B): array
    {
        $von = [];
        $pa = [];
        foreach ($A['akcie']['akcie'] as $a) $pa[$a['id']] = $a;
        foreach ($B['akcie']['akcie'] as $b) {
            $a = $pa[$b['id']] ?? null;
            if (!$a) continue;
            $pred = self::sumyAkcie($a); $po = self::sumyAkcie($b);
            if ($pred === $po) continue;
            $nove = array_column($po, 1);
            $poKluca = [];
            foreach ($po as [$k, $c]) $poKluca[$k][] = $c;
            $miesta = self::miestaAkcie($B, $b);
            foreach ($pred as [$k, $c]) {
                if (in_array($c, $nove, true) || isset($von[$b['id'] . '|' . $c])) continue;   // suma v akcii ostala
                $kde = []; $polia = [];
                foreach ($miesta as $mk => [$nz, $t]) if (preg_match(self::vzorSumy($c), $t)) { $kde[] = $nz; $polia[] = $mk; }
                if (!$kde) continue;
                $von[$b['id'] . '|' . $c] = ['id' => $b['id'], 'nazov' => $b['nazov'], 'stara' => $c, 'nova' => count($poKluca[$k] ?? []) === 1 ? $poKluca[$k][0] : null, 'kde' => $kde, 'polia' => $polia];
            }
        }
        return array_values($von);
    }

    /** Text, v ktorom je reč o zľave (len v ňom sa hľadá a nahrádza staré percento). */
    private static function oZlave(string $t): bool
    {
        return (bool)preg_match('/zľav|hotovos|kart/iu', $t);
    }

    /** Miesta so starým percentom zľavy so zákazníckou kartou. [kľúč => popis] */
    private static function miestaZliav(array $D, array $stare): array
    {
        $najde = function (string $t) use ($stare): bool {
            if (!self::oZlave($t)) return false;
            foreach ($stare as $c) if (preg_match(self::vzorPercenta($c), $t)) return true;
            return false;
        };
        $m = [];
        if ($najde($D['cennik']['zlava'])) $m['zlava'] = 'Veta o zľavách (Domov → Ďalšie stránky → Zľavy)';
        foreach ($D['caste']['otazky'] as $j => $o) if ($najde((string)$o['odpoved'])) $m["q|$j"] = 'Časté otázky („' . $o['otazka'] . '“)';
        foreach ($D['akcie']['akcie'] as $j => $a) if (isset($a['seo']['popis']) && $najde((string)$a['seo']['popis'])) $m["a|$j"] = 'Popis pre Google pri akcii „' . $a['nazov'] . '“';
        foreach ($D['novinky']['novinky'] as $j => $n) {
            $v = false;
            if (!is_array($n['bloky'] ?? null)) continue;   // novinka, ktorej obsah sa nepripravil (bez blokov)
            array_walk_recursive($n['bloky'], function ($x) use (&$v, $najde) { if (is_string($x) && $najde($x)) $v = true; });
            if ($v) $m["n|$j"] = 'Novinka „' . $n['nazov'] . '“ (obsah stránky)';
        }
        return $m;
    }

    /** Zmenené percentá zliav so zákazníckou kartou: [['stare' => [hotovosť, karta], 'nove' => [...], 'kde' => [...], 'polia' => [...]]]
     *  alebo []. Staré percento, ktoré ostalo (napr. zmenila sa len zľava kartou), sa nehľadá. */
    public static function zlavy(array $A, array $B): array
    {
        $za = Vykreslenie::zlavy($A); $zb = Vykreslenie::zlavy($B);
        if (!$za || !$zb) return [];
        $pary = [];
        foreach (['hotovost', 'karta'] as $k) if ($za[$k] !== $zb[$k] && !in_array($za[$k], [$zb['hotovost'], $zb['karta']], true)) $pary[$za[$k]] = $zb[$k];
        if (!$pary) return [];
        $m = self::miestaZliav($B, array_keys($pary));
        return $m ? [['pary' => $pary, 'kde' => array_values($m), 'polia' => array_keys($m)]] : [];
    }

    /** „Nahradiť aj tam“: $id = id akcie (staré sumy v doprave pri akciách a v častých otázkach) alebo 'zlavy' (staré percentá).
     *  Vráti [$D, chyba, počet nahradení]. */
    public static function nahrad(array $A, array $D, string $id): array
    {
        $n = 0;
        if ($id === 'zlavy') {
            foreach (self::zlavy($A, $D) as $z) {
                $r = function (string $t) use ($z): string {
                    if (!self::oZlave($t)) return $t;
                    foreach ($z['pary'] as $s => $nova) $t = preg_replace(self::vzorPercenta((string)$s), $nova, $t) ?? $t;
                    return $t;
                };
                foreach ($z['polia'] as $p) {
                    [$druh, $j] = array_pad(explode('|', $p, 2), 2, null);
                    if ($druh === 'zlava') $D['cennik']['zlava'] = $r($D['cennik']['zlava']);
                    elseif ($druh === 'q') $D['caste']['otazky'][(int)$j]['odpoved'] = $r($D['caste']['otazky'][(int)$j]['odpoved']);
                    elseif ($druh === 'a') { $D['akcie']['akcie'][(int)$j]['seo']['popis'] = $r($D['akcie']['akcie'][(int)$j]['seo']['popis']); $D['akcie']['akcie'][(int)$j]['verzia']++; }
                    elseif ($druh === 'n') { array_walk_recursive($D['novinky']['novinky'][(int)$j]['bloky'], function (&$x) use ($r) { if (is_string($x)) $x = $r($x); }); $D['novinky']['novinky'][(int)$j]['verzia']++; }
                    $n++;
                }
            }
            foreach ($D['akcie']['akcie'] as $a) if (isset($a['seo']['popis']) && ($ch = Seo::chyby($a['seo']['titulok'], Typografia::txt($a['seo']['h1']), Typografia::txt($a['seo']['popis'])))) return [$D, 'Akcia „' . $a['nazov'] . '“: ' . implode(' ', $ch), 0];
            return [$D, null, $n];
        }
        foreach (self::akcie($A, $D) as $x) {
            if ($x['id'] !== $id || $x['nova'] === null) continue;
            foreach ($x['polia'] as $p) {
                $c = explode('|', $p);
                if ($c[0] === 'd') {
                    $t = &$D['texty']['doprava_akcie'][$c[1]][(int)$c[2]]['text'];
                    $t = preg_replace(self::vzorSumy($x['stara']), $x['nova'], $t);
                    if ($e = Kontrola::chybaTextu($t, 'Podmienky dopravy', 5, 300)) return [$D, $e, 0];
                    unset($t);
                } elseif ($c[0] === 'q') {
                    $o = &$D['caste']['otazky'][(int)$c[1]];
                    $o['odpoved'] = preg_replace(self::vzorSumy($x['stara']), $x['nova'], $o['odpoved']);
                    // odpoveď naviazaná na ceny akcie: väzba dostane nové ceny, ktoré odpoveď spomína (inak by na webe ostala náhradná veta)
                    if (($o['vazba']['akcia'] ?? null) === $id) {
                        [, $ceny] = Caste::akciaVazby($D, $o['vazba']);
                        $o['vazba']['ceny'] = array_values(array_filter($ceny, fn($cc) => preg_match('/(\d[\d ]*(?:,\d{1,2})?)/u', preg_replace('/^od\s+/u', '', $cc), $mm) && preg_match('/(?<![\d,])' . preg_quote(trim($mm[1]), '/') . '(?![\d,])/u', $o['odpoved'])));
                    }
                    unset($o);
                }
                $n++;
            }
        }
        return [$D, null, $n];
    }
}
