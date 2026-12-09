<?php
// Brána zhody Python = PHP (spúšťa nastroje/sprava_zhoda.py): php sprava/testy/zhoda.php <koreň webu> [prípady.json]
// 1. všetky oblasti vo všetkých súboroch z sprava/kostry/oblasti.json vykreslené v PHP z data/*.json = obsah súborov,
// 2. ak je zadaný súbor prípadov z Pythonu: typografia, opravy, šablóny, SEO a hľadanie na tých istých vstupoch.
const SPRAVA = 1;
require __DIR__ . '/../jadro/autoload.php';
$R = rtrim($argv[1] ?? dirname(__DIR__, 2), '/');
$D = [];
foreach (Zmena::MENA as $m) $D[$m] = json_decode(file_get_contents("$R/data/$m.json"), true, 512, JSON_THROW_ON_ERROR);
$D['k'] = json_decode(file_get_contents("$R/sprava/kostry/konstanty.json"), true, 512, JSON_THROW_ON_ERROR);
$obl = json_decode(file_get_contents("$R/sprava/kostry/oblasti.json"), true, 512, JSON_THROW_ON_ERROR);
$chyby = 0; $n = 0;
foreach ($obl as $p => $ids) {
    $t = file_get_contents("$R/$p");
    foreach (Vykreslenie::oblasti_v($t) as [$id, $obsah]) {
        $n++;
        $nove = Vykreslenie::vykresli($id, $p, $D);
        if ($nove !== $obsah) {
            $chyby++;
            if ($chyby <= 8) {
                $i = 0; while ($i < min(strlen($nove), strlen($obsah)) && $nove[$i] === $obsah[$i]) $i++;
                fwrite(STDERR, "ROZDIEL $p [$id] pri bajte $i:\n  py: " . substr($obsah, max(0, $i - 80), 200) . "\n  php: " . substr($nove, max(0, $i - 80), 200) . "\n");
            }
        }
    }
}
echo "oblasti: $n, rozdielov $chyby\n";
if (isset($argv[2])) {
    $P = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
    if (isset($P['oblasti'])) {   // oblasti z pozmenených dát (ako po úkonoch v správe)
        [$zoz, $X] = $P['oblasti']; $z = 0;
        foreach ($zoz as $r) {   // [oid, cesta, výstup Pythonu] alebo s vlastnými dátami [oid, cesta, výstup, dáta]
            [$oid, $c, $ocak] = $r;
            $v = Vykreslenie::vykresli($oid, $c, $r[3] ?? $X);
            if ($v !== $ocak) { $z++; if ($z <= 5) fwrite(STDERR, "ROZDIEL oblasť $oid ($c):\n  py:  " . substr($ocak, 0, 400) . "\n  php: " . substr($v, 0, 400) . "\n"); }
        }
        echo 'oblasti z pozmenených dát: ' . count($zoz) . " prípadov, rozdielov $z\n";
        $chyby += $z;
        unset($P['oblasti']);
    }
    if (isset($P['asistent'])) {   // znalosti a okno asistenta po zmene hodín (R-1), odpovede k novinkám (vlastné dáta v $r[3])
        [$zoz, $X] = $P['asistent']; $z = 0;
        foreach ($zoz as $r) {
            [$c, $t, $ocak] = $r; $Y = $r[3] ?? $X;
            $v = str_ends_with($c, '.md') ? Vykreslenie::asistent_znalosti($Y, $t) : (str_ends_with($c, '.js') ? Vykreslenie::asistent_js($Y, $t) : Vykreslenie::asistent_otazky($Y, $t));
            if ($v !== $ocak || $v === $t) { $z++; if ($z <= 5) fwrite(STDERR, "ROZDIEL asistent $c" . (isset($r[3]) ? ' (novinky)' : '') . "\n"); }
        }
        echo 'asistent po zmene hodín a pri novinkách: ' . count($zoz) . " prípadov, rozdielov $z\n";
        $chyby += $z;
        unset($P['asistent']);
    }
    if (isset($P['bloky'])) {   // rozšírenia blokov: hviezdička \*, odkaz mimo webu, spájanie blokov ([bloky, cesta, spoj, výstup Pythonu])
        $z = 0;
        foreach ($P['bloky'] as [$bl, $c, $spoj, $ocak]) {
            $v = Vykreslenie::bloky_html($bl, $c, $spoj);
            if ($v !== $ocak) { $z++; if ($z <= 5) fwrite(STDERR, "ROZDIEL bloky ($c, spoj " . json_encode($spoj) . "):\n  py:  " . substr($ocak, 0, 400) . "\n  php: " . substr($v, 0, 400) . "\n"); }
        }
        echo 'bloky s hviezdičkou, odkazom mimo webu a spojením: ' . count($P['bloky']) . " prípadov, rozdielov $z\n";
        $chyby += $z;
        unset($P['bloky']);
    }
    if (isset($P['hlavicky'])) {   // veľká fotka hore: pripravené fotky v každej hĺbke a fotky nahraté v správe ([fotka, cesta, výstup Pythonu])
        $z = 0;
        foreach ($P['hlavicky'] as [$h, $c, $ocak]) {
            $v = Vykreslenie::hlavicka_foto($D, $h, $c);
            if ($v !== $ocak) { $z++; if ($z <= 5) fwrite(STDERR, 'ROZDIEL veľká fotka hore ' . json_encode($h, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . " ($c):\n  py:  " . substr($ocak, 0, 600) . "\n  php: " . substr($v, 0, 600) . "\n"); }
        }
        echo 'veľká fotka hore (pripravené v hĺbke 0 až 2, nahraté v správe): ' . count($P['hlavicky']) . " prípadov, rozdielov $z\n";
        $chyby += $z;
        unset($P['hlavicky']);
    }
    if (isset($P['pravidla'])) {   // dĺžky textov, cesty a adresy: Bloky.php = data_sprava.py
        $z = 0; $n = 0;
        foreach ($P['pravidla']['limity'] as $k => $l) { $n++; if (!Pomocne::rovnake(Bloky::limity($k), $l)) { $z++; fwrite(STDERR, "ROZDIEL dĺžky textov ($k)\n"); } }
        foreach ($P['pravidla']['cesty'] as [$c, $ok]) { $n++; if ((bool)preg_match(Bloky::CESTA, $c) !== $ok) { $z++; fwrite(STDERR, 'ROZDIEL cesta ' . json_encode($c) . "\n"); } }
        foreach ($P['pravidla']['adresy'] as [$a, $ok]) { $n++; if (Bloky::jeUrl($a) !== $ok) { $z++; fwrite(STDERR, 'ROZDIEL adresa ' . json_encode($a) . "\n"); } }
        echo "pravidlá blokov (dĺžky, cesty, adresy): $n prípadov, rozdielov $z\n";
        $chyby += $z;
        unset($P['pravidla']);
    }
    foreach ($P as $druh => $pripady) {
        $z = 0; $k = 0;
        foreach ($pripady as $c) {
            $k++;
            switch ($druh) {
                case 'typografia': $v = Typografia::typografia($c[0]); break;
                case 'txt': $v = Typografia::txt($c[0]); break;
                case 'sablona': $v = Sablona::vyplnit($c[0], $c[1]); $c = [$c[0], $c[2]]; break;
                case 'popis': $v = Seo::popis($c[0], $c[1], $c[2], $c[3]); $c = [$c[0], $c[4]]; break;
                case 'hladanie': $v = Typografia::opravy(Pomocne::jsonPy(Hladanie::zaznam($R, $c[0]), true)); break;
                case 'json': $v = Pomocne::jsonPy($c[0], (bool)$c[2]); $c = [$c[0], $c[1]]; break;
                case 'quote': $v = Pomocne::quote($c[0]); break;
                case 'oblasti': break;
                default: $v = null;
            }
            if ($v !== $c[1]) { $z++; if ($z <= 5) fwrite(STDERR, "ROZDIEL $druh: " . json_encode($c[0], JSON_UNESCAPED_UNICODE) . "\n  py:  " . json_encode($c[1], JSON_UNESCAPED_UNICODE) . "\n  php: " . json_encode($v, JSON_UNESCAPED_UNICODE) . "\n"); }
        }
        echo "$druh: $k prípadov, rozdielov $z\n";
        $chyby += $z;
    }
}
exit($chyby ? 1 : 0);
