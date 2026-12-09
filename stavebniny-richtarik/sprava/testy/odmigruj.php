<?php
// Testovací nástroj (len na KÓPII webu so správou, nikdy nie na hostingu ani na repozitári): vráti kópiu do stavu pred
// prípravou starých stránok (schéma údajov 1), v akom je živý web pred aktualizáciou správy.
//   php sprava/testy/odmigruj.php <kópia webu> [--faza1 | --faza2]
// Zo stránok odstráni len značky oblastí, ktoré pridáva príprava (novinka-obsah na stránkach noviniek, karta-zlavy na úvode
// a v O nás, doprava-akcie na Doprave), z údajov noviniek polia bloky, karta.auto, seo.rucne a asistent, z cenníka zlavy
// (premenné percent vo vete o zľavách a v odpovediach častých otázok dostanú späť čísla), z textov doprava_akcie a v
// data/verzia.json nastaví schému 1 bez správy o príprave. Pripravené stránky sú pôvodné stránky a značky, takže výsledok
// sú bajtovo stránky živého webu (aj s koncami riadkov CRLF).
// --faza1: len stav po príprave starších verzií (verzia 1: novinky v blokoch hotové), bez zliav a dopravy pri akciách –
// živý web, ktorý pripravila správa z opravy pred touto verziou.
// --faza2: stav po príprave verzie 3 (novinky, zľavy, doprava pri akciách hotové), bez krokov verzie 4: vety v katalógu
// a pri novinkách, staršie letáky a reklama, leták Schiedel, spôsoby platby, texty pre Google stránok. Zo stránky Akciový
// leták sa odoberú aj letáky zo stránky Akcie, ktoré tam pridala príprava, a súbor stranky.json sa zmaže (živý web ho
// pred aktualizáciou nemá; správa ho založí sama).
// Vždy (všetky tri stavy sú pred vlnou 5, oprava 4): bez oblastí vrchu stránok, starých albumov, kariet služieb na úvode,
// Vlastnej dopravy a fotiek na stránkach; veta pod nadpisom Služieb, Akcií a Letáku dostane späť svoju staršiu oblasť
// (sluzby-lede, zlava-lede, letak-lede); z údajov zmiznú staré albumy, album na-webe, uvod_sluzby, sluzby_doprava,
// foto_stranok a obrázky pri službách.
// Vždy aj pred vlnou 6 (oprava 4): bez oblastí katalógu (omrvinky pre Google, vrch, bočný zoznam, obsah, karty, výzva
// a prázdna oblasť noviniek na stránkach značiek), dlaždíc kategórií, textu o sortimente, pásu značiek a stĺpca Katalóg
// v päte; data/katalog.json sa zmaže (živý web pred aktualizáciou ho nemá; správa ho založí prázdny).
// Údaje: sprava/semeno/ v kópii a priečinok údajov správy vedľa nej (<rodič>/sprava-data/data alebo
// <kópia>/sprava-data-<32 hex>/data), ak už existuje. Jednotkové testy volajú funkciu odmigruj() priamo.

/** Vráti počty [stránok, súborov údajov]. $data: priečinky s *.json (predvolene semeno a priečinok údajov vedľa kópie). */
function odmigruj(string $web, ?array $data = null, bool $faza1 = false, bool $faza2 = false): array
{
    $web = rtrim($web, '/');
    if (is_file("$web/build.py") || !is_file("$web/sprava/kostry/akcia.html")) throw new RuntimeException('Zadajte kópiu webu so správou (nie repozitár).');
    if ($data === null) {
        $data = ["$web/sprava/semeno", dirname($web) . '/sprava-data/data'];
        foreach (glob("$web/sprava-data-*/data", GLOB_ONLYDIR) ?: [] as $d) $data[] = $d;
    }
    $stranok = 0;
    $znacky = $faza2 ? [] : ['index.html' => ['karta-zlavy'], 'o-nas.html' => ['karta-zlavy'], 'doprava.html' => ['doprava-akcie']];
    if (!$faza1 && !$faza2) foreach (glob("$web/novinky/*.html") ?: [] as $f) $znacky['novinky/' . basename($f)] = ['novinka-obsah'];
    // verzia 4: oblasti, ktoré pridáva príprava (texty pre Google každej stránky okrem akcií, noviniek a troch stránok
    // s konštantným titulkom, vety v katalógu a pri novinkách, časti Akciového letáku, leták Schiedel, spôsoby platby)
    $obl = json_decode((string)@file_get_contents("$web/sprava/kostry/oblasti.json"), true) ?: [];
    foreach ($obl as $p => $ids) {
        $sprav = (str_starts_with($p, 'akcie/') && $p !== 'akcie/index.html') || (str_starts_with($p, 'novinky/') && $p !== 'novinky/index.html');
        foreach ($ids as $id) if (in_array($id, ['kat-lede', 'uvod-novinky-lede', 'novinky-lede', 'letak-stare', 'letak-reklama', 'kat-obr-571', 'kontakt-platby'], true)
                                 || ($id === 'meta' && !$sprav && !in_array($p, ['kontakt.html', 'akcie/index.html', 'letak.html'], true))) $znacky[$p][] = $id;
        // vetu pod nadpisom z vlny 4 prevzal vrch stránky (vlna 5): v zozname oblastí už nie je, ale stránka, ktorej vrch sa
        // už raz vrátil a vlna 4 ju potom pripravila znova, ju má
        if (in_array('hlava-stranky', $ids, true)) { $znacky[$p][] = 'kat-lede'; $znacky[$p][] = 'novinky-lede'; }
        if (in_array('kat-obsah', $ids, true)) $znacky[$p][] = 'kat-obr-571';   // leták Schiedel prevzal obsah katalógu (vlna 6)
    }
    // vlna 5: nové oblasti preč, veta pod nadpisom späť vo svojej staršej oblasti (vrch stránky ju prevzal)
    $vlna5 = ['hlava-stranky', 'galeria-albumy', 'uvod-sluzby', 'sluzby-doprava', 'kontakt-dvor', 'onas-foto', 'onas-tabula', 'doprava-foto'];
    $lede5 = ['sluzby.html' => 'sluzby-lede', 'akcie/index.html' => 'zlava-lede', 'letak.html' => 'letak-lede'];
    foreach ($obl as $p => $ids) foreach ($ids as $id) if (in_array($id, $vlna5, true)) $znacky[$p][] = $id;
    // vlna 6: oblasti katalógu (ld-omrvinky len v katalógu, novinky-kat len na stránkach značiek: inde sú od začiatku)
    $vlna6 = ['kat-bocny', 'kat-obsah', 'kat-podstranky', 'kat-cta', 'kat-dlazdice', 'kat-sortiment', 'uvod-znacky', 'pata-katalog'];
    foreach ($obl as $p => $ids) foreach ($ids as $id)
        if (in_array($id, $vlna6, true) || (str_starts_with($p, 'katalog/') && $id === 'ld-omrvinky') || (preg_match('#\Akatalog/[^/]+/#', $p) && $id === 'novinky-kat')) $znacky[$p][] = $id;
    // letáky zo stránky Akcie, ktoré príprava pridala na začiatok zoznamu PDF v Starších letákoch (oblasť letak-stare)
    $letaky = [];
    foreach ($data as $d) if (is_file("$d/cennik.json")) { $letaky = array_column(json_decode(file_get_contents("$d/cennik.json"), true)['stare_letaky'] ?? [], 'pdf'); break; }
    foreach ($znacky as $p => $ids) {
        if (!is_file("$web/$p")) continue;
        $t = file_get_contents("$web/$p");
        $n = $t;
        if ($p === 'letak.html' && $letaky) $n = preg_replace_callback('#<!--s:letak-stare-->.*?<!--/s:letak-stare-->#s', function ($m) use ($letaky) {
            $o = $m[0];
            foreach ($letaky as $pdf) $o = preg_replace('#(<div class="pdfs rv">)<a class="pdf" href="' . preg_quote($pdf, '#') . '" target="_blank" rel="noopener"><span>[^<]*</span></a>#', '$1', $o, 1);
            return preg_replace('#\r?\n<div class="pdfs rv"></div>#', '', $o);
        }, $n);
        if (isset($lede5[$p])) $n = preg_replace_callback('#<!--s:hlava-stranky-->.*?<!--/s:hlava-stranky-->#s',
            fn($m) => preg_replace('#<p class=lede>[^<]*</p>#', '<!--s:' . $lede5[$p] . '-->$0<!--/s:' . $lede5[$p] . '-->', $m[0], 1), $n);
        foreach ($ids as $id) $n = str_replace(["<!--s:$id-->", "<!--/s:$id-->"], '', $n);
        if ($n !== $t) { file_put_contents("$web/$p", $n); $stranok++; }
    }
    $suborov = 0;
    $f = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
    foreach ($data as $d) {
        if (!is_file("$d/novinky.json") || !is_file("$d/verzia.json")) continue;
        $N = json_decode(file_get_contents("$d/novinky.json"), true, 512, JSON_THROW_ON_ERROR);
        if (!$faza1 && !$faza2) foreach ($N['novinky'] as &$x) {
            unset($x['bloky'], $x['asistent']);
            if (is_array($x['karta'] ?? null)) unset($x['karta']['auto']);
            if (is_array($x['seo'] ?? null)) unset($x['seo']['rucne']);
        }
        unset($x);
        // fáza 2: zľavy (čísla späť do vety a odpovedí), doprava pri akciách
        $C = json_decode(file_get_contents("$d/cennik.json"), true, 512, JSON_THROW_ON_ERROR);
        $Q = json_decode(file_get_contents("$d/caste.json"), true, 512, JSON_THROW_ON_ERROR);
        $T = json_decode(file_get_contents("$d/texty.json"), true, 512, JSON_THROW_ON_ERROR);
        if (is_array($C['zlavy'] ?? null) && !$faza2) {
            [$h, $k] = [$C['zlavy']['hotovost'] . ' %', $C['zlavy']['karta'] . ' %'];
            $C['zlava'] = str_replace(['{hotovost}', '{karta}'], [$h, $k], $C['zlava']);
            foreach ($Q['otazky'] as &$o) $o['odpoved'] = str_replace(['{zlava_hotovost}', '{zlava_karta}'], [$h, $k], $o['odpoved']);
            unset($o);
        }
        if (!$faza2) unset($C['zlavy'], $T['doprava_akcie']);
        // verzia 4: vety v katalógu a pri novinkách, texty pre Google stránok, spôsoby platby, časti stránok (stranky.json)
        unset($T['katalog_lede'], $T['uvod_novinky_lede'], $T['novinky_lede'], $T['stranky']);
        // vlna 5: služby na úvode, Vlastná doprava, fotky na stránkach, obrázky pri službách, staré albumy a album na-webe
        unset($T['uvod_sluzby'], $T['sluzby_doprava'], $T['foto_stranok']);
        foreach ($T['sluzby'] ?? [] as $i => $x) if (is_array($x)) $T['sluzby'][$i] = array_slice($x, 0, 2);
        $G = json_decode(file_get_contents("$d/galeria.json"), true, 512, JSON_THROW_ON_ERROR);
        $G['albumy'] = array_values(array_filter($G['albumy'], fn($a) => ($a['zdroj'] ?? '') !== 'stary-web' && ($a['id'] ?? '') !== 'na-webe'));
        unset($G['dalsie_albumy']);
        $F = json_decode(file_get_contents("$d/firma.json"), true, 512, JSON_THROW_ON_ERROR);
        unset($F['platby']);
        if (is_file("$d/stranky.json")) unlink("$d/stranky.json");
        if (is_file("$d/katalog.json")) unlink("$d/katalog.json");
        $V = json_decode(file_get_contents("$d/verzia.json"), true, 512, JSON_THROW_ON_ERROR);
        if ($faza1 || $faza2) {
            $V['schema'] = 2;
            $kroky = array_intersect_key($V['migracia']['kroky'] ?? [], array_flip($faza1 ? ['novinky-obsah'] : ['novinky-obsah', 'zlavy-fakty', 'doprava-akcie']));
            $V['migracia'] = ['verzia' => $faza1 ? 1 : 3, 'stav' => 'hotova', 'cas' => (int)($V['migracia']['cas'] ?? time()), 'ucet' => (string)($V['migracia']['ucet'] ?? 'Test'),
                              'kroky' => $kroky ?: ['novinky-obsah' => ['ok' => [], 'zle' => []]]];
        } else { $V['schema'] = 1; unset($V['migracia']); }
        foreach (['novinky' => $N, 'cennik' => $C, 'caste' => $Q, 'texty' => $T, 'firma' => $F, 'galeria' => $G, 'verzia' => $V] as $m => $obsah) { file_put_contents("$d/$m.json", json_encode($obsah, $f) . "\n"); $suborov++; }
    }
    return [$stranok, $suborov];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $w = ($argv[1] ?? '') !== '' ? realpath($argv[1]) : false;
    if (!$w) { fwrite(STDERR, "Zadajte kópiu webu so správou.\n"); exit(2); }
    $f1 = in_array('--faza1', $argv, true); $f2 = in_array('--faza2', $argv, true);
    try { [$s, $d] = odmigruj($w, null, $f1, $f2); } catch (RuntimeException $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(2); }
    echo ($f1 ? 'stav po príprave verzie 1' : ($f2 ? 'stav po príprave verzie 3' : 'stav pred prípravou')) . ": stránok bez značiek prípravy $s, súborov údajov $d\n";
}
