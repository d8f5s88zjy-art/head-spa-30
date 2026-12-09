<?php
// Spoločný základ krokov prípravy starých stránok od vlny 5 (vrch stránok, galéria, katalóg, úvod): nájdenie častí
// v texte stránky bez znakov CR, prepočet na bajty živého súboru a vloženie značiek oblastí.
// - Stránka sa číta bez znakov CR (živý web má konce riadkov CRLF, po staršej správe aj osamelý CR alebo zmiešané konce
//   riadkov). Miesta v texte bez CR sa prepočítajú na bajty súboru: začiatok oblasti ide na prvý bajt svojho prvého znaku,
//   koniec za posledný bajt svojho posledného znaku – znaky CR tak ostávajú mimo značiek a súbor mimo značiek do bajtu.
// - Prvok sa hľadá kotvou a počítaním hĺbky začiatkov a koncov značky, nikdy výrazom (.*) cez celú stránku: stránky
//   s 30 kB narážajú na serveri IIS na limity regulárnych výrazov (pcre.backtrack_limit, vypnutý JIT).
// - Značky oblastí, ktoré nová oblasť preberá (Migracia::NAHRADENE), sa odstraňujú presným rozsahom bajtov.
// - Krok, ktorý na jednej stránke obaľuje viac oblastí, ich vloží jedným volaním uprav(): stránka je celá, alebo vôbec.
defined('SPRAVA') || exit;
class_exists('Migracia');   // KrokFazy3 a rozhranie KrokMigracie sú v Migracia.php

abstract class KrokObal extends KrokFazy3
{
    /** Text bez znakov CR a mapa na bajty pôvodného textu: [text, začiatok fn(int): int, koniec fn(int): int].
     *  zaciatok(k) = bajt k-teho znaku textu bez CR v pôvodnom texte (za všetkými CR pred ním); koniec(k) = bajt tesne za
     *  znakom k − 1 (pred CR, ktoré za ním nasledujú); koniec(0) = 0. */
    public static function bezCrMapa(string $text): array
    {
        if (strpos($text, "\r") === false) return [$text, fn(int $k): int => $k, fn(int $k): int => $k];
        // d[j] = miesto j-teho CR v texte bez CR (znak, pred ktorým stál); neklesajúce
        $d = []; $j = 0; $i = -1;
        while (($i = strpos($text, "\r", $i + 1)) !== false) { $d[] = $i - $j; $j++; }
        $pocet = function (int $k) use ($d): int {   // koľko CR stojí pred znakom k (d[j] <= k), binárne
            $a = 0; $b = count($d);
            while ($a < $b) { $s = ($a + $b) >> 1; if ($d[$s] <= $k) $a = $s + 1; else $b = $s; }
            return $a;
        };
        $zac = fn(int $k): int => $k + $pocet($k);
        $kon = fn(int $k): int => $k <= 0 ? 0 : ($k - 1) + $pocet($k - 1) + 1;
        return [str_replace("\r", '', $text), $zac, $kon];
    }

    /** Koniec prvku, ktorý sa začína na mieste $od textu $t (musí tam byť <značka): miesto za jeho koncovou značkou.
     *  Počíta hĺbku vnorených prvkov tej istej značky. Vráti null, keď prvok nemá koniec alebo na $od nezačína. */
    public static function koniecPrvku(string $t, int $od): ?int
    {
        if (!preg_match('#\G<([a-z][a-z0-9]*)\b#', $t, $m, 0, $od)) return null;
        $z = $m[1]; $d = 0; $i = $od; $n = strlen($t); $lz = strlen($z);
        while ($i < $n) {
            $a = strpos($t, '<', $i);
            if ($a === false) return null;
            if (substr_compare($t, '</' . $z . '>', $a, $lz + 3) === 0) {
                if (--$d === 0) return $a + $lz + 3;
                $i = $a + $lz + 3; continue;
            }
            if (substr_compare($t, '<' . $z, $a, $lz + 1) === 0 && ($c = $t[$a + $lz + 1] ?? '') !== '' && strpos(" >\n\t/", $c) !== false) $d++;
            $i = $a + 1;
        }
        return null;
    }

    /** Prvok podľa kotvy: [začiatok, koniec] prvku, ktorý sa začína presne textom $kotva (napr. '<section class="page-head').
     *  Kotva musí byť v texte práve raz; inak (alebo keď prvok nemá koniec) null. */
    public static function prvok(string $t, string $kotva): ?array
    {
        if (substr_count($t, $kotva) !== 1) return null;
        $a = strpos($t, $kotva);
        $b = self::koniecPrvku($t, $a);
        return $b === null ? null : [$a, $b];
    }

    /** Miesta značiek oblasti $id v texte $t (bez CR): [začiatok úvodnej, koniec úvodnej, začiatok koncovej, koniec koncovej],
     *  alebo null, keď oblasť v texte nie je práve raz. */
    public static function znacky(string $t, string $id): ?array
    {
        $a = "<!--s:$id-->"; $b = "<!--/s:$id-->";
        if (substr_count($t, $a) !== 1 || substr_count($t, $b) !== 1) return null;
        $i = strpos($t, $a); $j = strpos($t, $b);
        return $j < $i + strlen($a) ? null : [$i, $i + strlen($a), $j, $j + strlen($b)];
    }

    /** Vloží značky do pôvodných bajtov stránky. $obaly: [[a, b, id], …] miesta v texte bez CR (a === b: prázdna oblasť na
     *  tom mieste); $zmaz: [[a, b], …] úseky textu bez CR, ktoré zmiznú (značky prevzatých oblastí). Úseky sa nesmú krížiť
     *  (oblasti sa nevnárajú); pri krížení alebo mieste mimo textu vráti null a stránka ostane, ako je. */
    public static function uprav(string $orig, array $obaly, array $zmaz = []): ?string
    {
        [$t, $zac, $kon] = self::bezCrMapa($orig);
        $n = strlen($t);
        $ev = [];   // [bajt, poradie, vložený text, koniec zmazaného úseku alebo null]
        $useky = [];
        foreach ($obaly as [$a, $b, $id]) {
            if (!is_int($a) || !is_int($b) || $a < 0 || $b < $a || $b > $n || !preg_match('/\A[a-z0-9-]+\z/', (string)$id)) return null;
            if ($a === $b) $ev[] = [$kon($a), 1, Vykreslenie::oblast($id, ''), null];
            else { $ev[] = [$zac($a), 2, "<!--s:$id-->", null]; $ev[] = [$kon($b), 0, "<!--/s:$id-->", null]; $useky[] = [$a, $b]; }
        }
        usort($useky, fn($x, $y) => $x <=> $y);
        for ($i = 1; $i < count($useky); $i++) if ($useky[$i][0] < $useky[$i - 1][1]) return null;
        foreach ($zmaz as [$a, $b]) {
            if (!is_int($a) || !is_int($b) || $a < 0 || $b <= $a || $b > $n) return null;
            $ev[] = [$zac($a), 3, '', $kon($b)];
        }
        usort($ev, fn($x, $y) => [$x[0], $x[1]] <=> [$y[0], $y[1]]);
        $von = ''; $last = 0;
        foreach ($ev as [$off, , $txt, $do]) {
            if ($off < $last) return null;
            $von .= substr($orig, $last, $off - $last) . $txt;
            $last = $do ?? $off;
        }
        return $von . substr($orig, $last);
    }

    /** Úseky značiek oblastí $ids v texte $t (bez CR) pre uprav(…, $zmaz): každá oblasť musí byť v texte práve raz.
     *  Vráti [[a, b], …] alebo null. */
    public static function useckyZnaciek(string $t, array $ids): ?array
    {
        $von = [];
        foreach ($ids as $id) {
            $z = self::znacky($t, $id);
            if ($z === null) return null;
            $von[] = [$z[0], $z[1]]; $von[] = [$z[2], $z[3]];
        }
        return $von;
    }

    /** Stránka bez značiek oblastí $ids (prevzaté oblasti): presný rozsah bajtov, zvyšok do bajtu. Null, keď niektorá
     *  oblasť na stránke nie je práve raz. */
    public static function odstranZnacky(string $orig, array $ids): ?string
    {
        $z = self::useckyZnaciek(Pomocne::bezCr($orig), $ids);
        return $z === null ? null : self::uprav($orig, [], $z);
    }

    /** Cesta k súboru zo stránky $p (relatívna, s ../ podľa hĺbky) → cesta od koreňa webu; null, keď nevedie k obrázku webu. */
    public static function cestaOdKorena(string $c, string $p): ?string
    {
        $pre = str_repeat('../', substr_count($p, '/'));
        if ($pre !== '') { if (!str_starts_with($c, $pre)) return null; $c = substr($c, strlen($pre)); }
        return preg_match(Bloky::CESTA, $c) && !str_contains($c, '..') && preg_match('#\Aimg/#', $c) ? $c : null;
    }

    /** srcset zo stránky $p → srcset s cestami od koreňa webu (šírky a hustoty ostávajú); null pri neznámej ceste. */
    public static function srcsetOdKorena(string $s, string $p): ?string
    {
        $von = [];
        foreach (explode(', ', $s) as $x) {
            if (!preg_match('#\A(\S+)( \d+[wx])?\z#', $x, $m)) return null;
            $c = self::cestaOdKorena($m[1], $p);
            if ($c === null) return null;
            $von[] = $c . ($m[2] ?? '');
        }
        return implode(', ', $von);
    }

    /** Pôvodný obrázok na pevnom mieste stránky (zdroj web) z HTML bez CR: <img>, alebo <picture> s jedným <source
     *  type="image/avif">, voliteľne v odkaze na veľký obrázok <a href data-lb="1" data-cap>. Atribúty obrázka sa uložia
     *  v poradí, ako sú (šablóna foto-miesto ich vypíše rovnako), cesty od koreňa webu. Vráti údaje alebo null (neznámy tvar,
     *  cesta mimo obrázkov webu, alebo vykreslenie sa líši od stránky). */
    public static function fotoWeb(string $h, string $p, string $miesto): ?array
    {
        $dek = fn(string $v) => html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $f = ['zdroj' => 'web', 'odkaz' => null, 'avif' => null, 'img' => []];
        $vnutri = $h;
        if (preg_match('#\A<a href="([^"<>]*)" data-lb="1" data-cap="([^"<>]*)">(<(?:img|picture)\b.*)</a>\z#s', $h, $m)) {
            $href = self::cestaOdKorena($dek($m[1]), $p);
            if ($href === null) return null;
            $f['odkaz'] = ['href' => $href, 'cap' => $dek($m[2])]; $vnutri = $m[3];
        }
        if (preg_match('#\A<picture><source type="image/avif" srcset="([^"<>]*)" sizes="([^"<>]*)">(<img [^<>]*>)</picture>\z#', $vnutri, $m)) {
            $ss = self::srcsetOdKorena($dek($m[1]), $p);
            if ($ss === null) return null;
            $f['avif'] = ['srcset' => $ss, 'sizes' => $dek($m[2])]; $vnutri = $m[3];
        }
        if (!preg_match('#\A<img((?: [a-z]+="[^"<>]*")+)>\z#', $vnutri, $m)) return null;
        preg_match_all('# ([a-z]+)="([^"<>]*)"#', $m[1], $at, PREG_SET_ORDER);
        foreach ($at as [, $n, $v]) {
            $v = $dek($v);
            if (!in_array($n, ['src', 'srcset', 'sizes', 'width', 'height', 'alt', 'style', 'loading', 'decoding', 'fetchpriority'], true)) return null;
            if ($n === 'src' && ($v = self::cestaOdKorena($v, $p)) === null) return null;
            if ($n === 'srcset' && ($v = self::srcsetOdKorena($v, $p)) === null) return null;
            $f['img'][] = [$n, $v];
        }
        if (!in_array('src', array_column($f['img'], 0), true)) return null;
        try { $r = Sablona::sablona('foto-miesto', Vykreslenie::foto_miesto_vm($f, $p, $miesto)); } catch (Throwable $e) { return null; }
        return $r === $h ? $f : null;
    }
}
