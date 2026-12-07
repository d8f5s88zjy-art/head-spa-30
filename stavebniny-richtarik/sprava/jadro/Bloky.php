<?php
// Bloky obsahu stránky (novinka): rozbor pôvodného HTML na bloky a pomocné funkcie pre bloky.
// Rozbor je prísny: povolené sú len tvary, ktoré vyrába vykreslenie blokov (Vykreslenie::bloky_html, šablóny
// sprava/sablony/blok-*.html; to isté v nastroje/vykreslenie.py). Čokoľvek iné je chyba s dôvodom pre programátora
// („pravidlo: začiatok kusu HTML (bajt N)“) a stránka sa nemení. Či rozbor sedí, overuje volajúci: vykreslenie
// rozobraných blokov musí dať pôvodné bajty (Migracia, nastroje/migracia_repo.php).
// Text v blokoch je konečný (typografia sa robí pri uložení, nie pri vykreslení); jediné značky sú **tučné**.
defined('SPRAVA') || exit;

final class Bloky
{
    const TYPY = ['nadpis', 'text', 'zoznam', 'cennik', 'fotky', 'pdf', 'tabulka', 'vyrobky', 'medzera'];
    const STYLY = ['prods', 'prods noimg', 'arts'];
    // dĺžky (rovnaké v data_sprava.py a pri uložení v správe)
    const NADPIS = 150, ODSEK = 2000, POLOZKA = 300, CENA = 60, PARAMETER = 120, BUNKA = 200, RIADKOV = 200, BLOKOV = 150;
    /** Cesta k súboru v údajoch (od koreňa webu): rovnaký vzor ako data_sprava.over. */
    const CESTA = '#\A(img|pdf)/[a-z0-9/_-]+\.(webp|avif|pdf)\z#';

    private const VOID = ['img', 'br', 'source', 'hr', 'input', 'wbr'];
    private const IMG = '<img src="([^"]+)" alt="([^"]*)" loading="lazy" width=(\d+) height=(\d+)>';
    private const IMGWRAP = '(?:<a [^>]*>(?:<img [^>]*>)</a>|<span class="[a-z]*"><img [^>]*></span>)';
    private const TIT = '(?:<h3>([^<]*)</h3>|<h2 class="h3">([^<]*)</h2>)';
    private const PDF = '<a class="pdf"(?: data-typ="(DOC|VIDEO)")? href="([^"]+)" target="_blank" rel="noopener"><span>([^<]*)</span></a>';

    private static string $pre = '';   // ../ podľa hĺbky stránky (cesty v pôvodnom HTML sú relatívne)
    private static int $bajt = 0;      // začiatok práve rozoberaného prvku (pre dôvod chyby)

    /** Rozbor obsahu <div class="content">…</div> (bez obalu, bez znakov CR) stránky $cesta. Vráti [bloky, null] alebo
     *  [null, dôvod]. $posun: kde v stránke obsah začína (pre číslo bajtu v dôvode). */
    public static function rozober(string $obsah, string $cesta, int $posun = 0): array
    {
        self::$pre = str_repeat('../', substr_count($cesta, '/'));
        try { return [self::bloky($obsah, $posun), null]; }
        catch (BlokyChyba $e) { return [null, $e->getMessage()]; }
    }

    /** Nové id bloku: 6 malých šestnástkových znakov, iné ako $pouzite. */
    public static function noveId(array $pouzite = []): string
    {
        do { $id = bin2hex(random_bytes(3)); } while (in_array($id, $pouzite, true));
        return $id;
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

    private static function blok(string $e): array
    {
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
            return ['typ' => 'zoznam', 'polozky' => self::najviac(array_map(fn($x) => self::text($x, self::POLOZKA), self::vsetky('#<li>(.*?)</li>#s', $m[1])), 'položiek zoznamu')];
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

    /** Text z HTML: obyčajný text a <strong>…</strong> (→ **…**). Iná značka, hviezdička, znaky < > { } \ alebo riadiace
     *  znaky v texte sú chyba (správa ich do textu nedovolí napísať, data_sprava.py ich odmietne). */
    private static function text(string $h, int $max): string
    {
        if (preg_match('#<(?!/?strong>)#', $h) || str_contains($h, '*')) throw self::zle('nepovolená značka alebo znak * v texte', $h);
        $casti = preg_split('#(</?strong>)#', $h, -1, PREG_SPLIT_DELIM_CAPTURE);
        $von = ''; $otvorene = false;
        foreach ($casti as $k => $x) {
            if ($k % 2 === 1) {
                if (($x === '<strong>') === $otvorene) throw self::zle('nespárované <strong>', $h);
                $otvorene = !$otvorene; $von .= '**'; continue;
            }
            $t = html_entity_decode($x, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/[<>{}\\\\*\x00-\x1F\x7F]/', $t) || !mb_check_encoding($t, 'UTF-8')) throw self::zle('nepovolený znak v texte', $h);
            if ($k > 0 && $otvorene && $t === '') throw self::zle('prázdne tučné písmo', $h);
            $von .= $t;
        }
        if ($otvorene) throw self::zle('nespárované <strong>', $h);
        if (mb_strlen($von) > $max) throw self::zle("text dlhší ako $max znakov", $h);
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
            if ($druh === 'a') [, $href, $src, $alt, $w, $h] = $m;
            elseif ($druh === 'cap') [, $href, $cap, $src, $alt, $w, $h] = $m;
            else { [, $src, $alt, $w, $h] = $m; $href = $src; }
            if ($href !== $src) throw self::zle('odkaz obrázka vedie inam ako obrázok', $s);
            $f = ['src' => self::cesta($src, $s), 'w' => (int)$w, 'h' => (int)$h, 'alt' => self::atribut($alt), 'lupa' => $druh];
            if ((string)$f['w'] !== $w || (string)$f['h'] !== $h) throw self::zle('rozmery obrázka', $s);
            if ($cap !== null) $f['cap'] = self::atribut($cap);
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
        return array_map(fn($x) => ['subor' => self::cesta($x[2], $ctx), 'text' => self::text($x[3], self::POLOZKA)] + ($x[1] !== null ? ['typ' => $x[1]] : []), $m);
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
                $b['zoznam'] = array_map(fn($x) => self::text($x, self::POLOZKA), self::vsetky('#<li>(.*?)</li>#', $m[3]));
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
