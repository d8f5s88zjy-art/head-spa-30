<?php
// Testovací nástroj (len na KÓPII webu so správou, nikdy nie na hostingu ani na repozitári): vráti kópiu do stavu pred
// prípravou starých stránok (schéma údajov 1), v akom je živý web pred aktualizáciou správy.
//   php sprava/testy/odmigruj.php <kópia webu> [--faza1]
// Zo stránok odstráni len značky oblastí, ktoré pridáva príprava (novinka-obsah na stránkach noviniek, karta-zlavy na úvode
// a v O nás, doprava-akcie na Doprave), z údajov noviniek polia bloky, karta.auto, seo.rucne a asistent, z cenníka zlavy
// (premenné percent vo vete o zľavách a v odpovediach častých otázok dostanú späť čísla), z textov doprava_akcie a v
// data/verzia.json nastaví schému 1 bez správy o príprave. Pripravené stránky sú pôvodné stránky a značky, takže výsledok
// sú bajtovo stránky živého webu (aj s koncami riadkov CRLF).
// --faza1: len stav po príprave starších verzií (verzia 1: novinky v blokoch hotové), bez zliav a dopravy pri akciách –
// živý web, ktorý pripravila správa z opravy pred touto verziou.
// Údaje: sprava/semeno/ v kópii a priečinok údajov správy vedľa nej (<rodič>/sprava-data/data alebo
// <kópia>/sprava-data-<32 hex>/data), ak už existuje. Jednotkové testy volajú funkciu odmigruj() priamo.

/** Vráti počty [stránok, súborov údajov]. $data: priečinky s *.json (predvolene semeno a priečinok údajov vedľa kópie). */
function odmigruj(string $web, ?array $data = null, bool $faza1 = false): array
{
    $web = rtrim($web, '/');
    if (is_file("$web/build.py") || !is_file("$web/sprava/kostry/akcia.html")) throw new RuntimeException('Zadajte kópiu webu so správou (nie repozitár).');
    if ($data === null) {
        $data = ["$web/sprava/semeno", dirname($web) . '/sprava-data/data'];
        foreach (glob("$web/sprava-data-*/data", GLOB_ONLYDIR) ?: [] as $d) $data[] = $d;
    }
    $stranok = 0;
    $znacky = ['index.html' => ['karta-zlavy'], 'o-nas.html' => ['karta-zlavy'], 'doprava.html' => ['doprava-akcie']];
    if (!$faza1) foreach (glob("$web/novinky/*.html") ?: [] as $f) $znacky['novinky/' . basename($f)] = ['novinka-obsah'];
    foreach ($znacky as $p => $ids) {
        if (!is_file("$web/$p")) continue;
        $t = file_get_contents("$web/$p");
        $n = $t;
        foreach ($ids as $id) $n = str_replace(["<!--s:$id-->", "<!--/s:$id-->"], '', $n);
        if ($n !== $t) { file_put_contents("$web/$p", $n); $stranok++; }
    }
    $suborov = 0;
    $f = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
    foreach ($data as $d) {
        if (!is_file("$d/novinky.json") || !is_file("$d/verzia.json")) continue;
        $N = json_decode(file_get_contents("$d/novinky.json"), true, 512, JSON_THROW_ON_ERROR);
        if (!$faza1) foreach ($N['novinky'] as &$x) {
            unset($x['bloky'], $x['asistent']);
            if (is_array($x['karta'] ?? null)) unset($x['karta']['auto']);
            if (is_array($x['seo'] ?? null)) unset($x['seo']['rucne']);
        }
        unset($x);
        // fáza 2: zľavy (čísla späť do vety a odpovedí), doprava pri akciách
        $C = json_decode(file_get_contents("$d/cennik.json"), true, 512, JSON_THROW_ON_ERROR);
        $Q = json_decode(file_get_contents("$d/caste.json"), true, 512, JSON_THROW_ON_ERROR);
        $T = json_decode(file_get_contents("$d/texty.json"), true, 512, JSON_THROW_ON_ERROR);
        if (is_array($C['zlavy'] ?? null)) {
            [$h, $k] = [$C['zlavy']['hotovost'] . ' %', $C['zlavy']['karta'] . ' %'];
            $C['zlava'] = str_replace(['{hotovost}', '{karta}'], [$h, $k], $C['zlava']);
            foreach ($Q['otazky'] as &$o) $o['odpoved'] = str_replace(['{zlava_hotovost}', '{zlava_karta}'], [$h, $k], $o['odpoved']);
            unset($o);
        }
        unset($C['zlavy'], $T['doprava_akcie']);
        $V = json_decode(file_get_contents("$d/verzia.json"), true, 512, JSON_THROW_ON_ERROR);
        if ($faza1) {
            $V['schema'] = 2;
            $V['migracia'] = ['verzia' => 1, 'stav' => 'hotova', 'cas' => (int)($V['migracia']['cas'] ?? time()), 'ucet' => (string)($V['migracia']['ucet'] ?? 'Test'),
                              'kroky' => ['novinky-obsah' => $V['migracia']['kroky']['novinky-obsah'] ?? ['ok' => [], 'zle' => []]]];
        } else { $V['schema'] = 1; unset($V['migracia']); }
        foreach (['novinky' => $N, 'cennik' => $C, 'caste' => $Q, 'texty' => $T, 'verzia' => $V] as $m => $obsah) { file_put_contents("$d/$m.json", json_encode($obsah, $f) . "\n"); $suborov++; }
    }
    return [$stranok, $suborov];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $w = ($argv[1] ?? '') !== '' ? realpath($argv[1]) : false;
    if (!$w) { fwrite(STDERR, "Zadajte kópiu webu so správou.\n"); exit(2); }
    $f1 = in_array('--faza1', $argv, true);
    try { [$s, $d] = odmigruj($w, null, $f1); } catch (RuntimeException $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(2); }
    echo ($f1 ? 'stav po príprave verzie 1' : 'stav pred prípravou') . ": stránok bez značiek prípravy $s, súborov údajov $d\n";
}
