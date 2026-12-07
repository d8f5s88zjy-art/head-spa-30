<?php
// Testovací nástroj (len na KÓPII webu so správou, nikdy nie na hostingu ani na repozitári): vráti kópiu do stavu pred
// prípravou starých stránok (schéma údajov 1), v akom je živý web pred aktualizáciou správy.
//   php sprava/testy/odmigruj.php <kópia webu>
// Zo stránok noviniek odstráni len značky <!--s:novinka-obsah--> a <!--/s:novinka-obsah-->, z údajov noviniek polia bloky,
// karta.auto, seo.rucne a asistent a v data/verzia.json nastaví schému 1 bez správy o príprave. Pripravené stránky sú
// pôvodné stránky a dve značky, takže výsledok sú bajtovo stránky živého webu (aj s koncami riadkov CRLF).
// Údaje: sprava/semeno/ v kópii a priečinok údajov správy vedľa nej (<rodič>/sprava-data/data alebo
// <kópia>/sprava-data-<32 hex>/data), ak už existuje. Jednotkové testy volajú funkciu odmigruj() priamo.

/** Vráti počty [stránok, súborov údajov]. $data: priečinky s *.json (predvolene semeno a priečinok údajov vedľa kópie). */
function odmigruj(string $web, ?array $data = null): array
{
    $web = rtrim($web, '/');
    if (is_file("$web/build.py") || !is_file("$web/sprava/kostry/akcia.html")) throw new RuntimeException('Zadajte kópiu webu so správou (nie repozitár).');
    if ($data === null) {
        $data = ["$web/sprava/semeno", dirname($web) . '/sprava-data/data'];
        foreach (glob("$web/sprava-data-*/data", GLOB_ONLYDIR) ?: [] as $d) $data[] = $d;
    }
    $stranok = 0;
    foreach (glob("$web/novinky/*.html") ?: [] as $f) {
        $t = file_get_contents($f);
        $n = str_replace(['<!--s:novinka-obsah-->', '<!--/s:novinka-obsah-->'], '', $t);
        if ($n !== $t) { file_put_contents($f, $n); $stranok++; }
    }
    $suborov = 0;
    foreach ($data as $d) {
        if (!is_file("$d/novinky.json") || !is_file("$d/verzia.json")) continue;
        $N = json_decode(file_get_contents("$d/novinky.json"), true, 512, JSON_THROW_ON_ERROR);
        foreach ($N['novinky'] as &$x) {
            unset($x['bloky'], $x['asistent']);
            if (is_array($x['karta'] ?? null)) unset($x['karta']['auto']);
            if (is_array($x['seo'] ?? null)) unset($x['seo']['rucne']);
        }
        unset($x);
        $V = json_decode(file_get_contents("$d/verzia.json"), true, 512, JSON_THROW_ON_ERROR);
        $V['schema'] = 1; unset($V['migracia']);
        $f = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
        file_put_contents("$d/novinky.json", json_encode($N, $f) . "\n");
        file_put_contents("$d/verzia.json", json_encode($V, $f) . "\n");
        $suborov += 2;
    }
    return [$stranok, $suborov];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $w = ($argv[1] ?? '') !== '' ? realpath($argv[1]) : false;
    if (!$w) { fwrite(STDERR, "Zadajte kópiu webu so správou.\n"); exit(2); }
    try { [$s, $d] = odmigruj($w); } catch (RuntimeException $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(2); }
    echo "stav pred prípravou: stránok bez značiek novinka-obsah $s, súborov údajov $d\n";
}
