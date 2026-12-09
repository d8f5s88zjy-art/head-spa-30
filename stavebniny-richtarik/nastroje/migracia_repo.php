<?php
// Príprava starých stránok v repozitári – to isté, čo urobí správa na živom webe (sprava/jadro/Migracia.php):
//   php nastroje/migracia_repo.php <koreň webu v repozitári>
// Rozoberie statické časti stránok tými istými krokmi a rozborom (Migracia::kroky: obsah noviniek, zľavy v páse faktov,
// doprava pri akciách), overí ich tými istými kontrolami a zapíše údaje (data/novinky.json bloky, karta.auto, seo.rucne,
// asistent; data/cennik.json zlavy a premenné vo vete o zľavách; data/caste.json premenné zliav v odpovediach;
// data/texty.json doprava_akcie) a do data/verzia.json schému 2 so správou o príprave. Stránky, ktoré vyrába build.py,
// nemení (potom: python3 build.py); ručne udržiavaný úvod (index.html) dostane značky oblastí tu. Keď sa niektorá
// stránka nedá pripraviť, nezapíše nič a skončí s chybou. Druhé spustenie nič nemení.
// Bežný postup: najprv import zálohy zo živej správy (nastroje/sprava_import.py), aby boli údaje v repozitári ako na webe.
const SPRAVA = 1;
$R = ($argv[1] ?? '') !== '' ? realpath($argv[1]) : false;
if (!$R || !is_file("$R/build.py") || !is_file("$R/sprava/jadro/Migracia.php")) { fwrite(STDERR, "Zadajte koreň webu v repozitári (priečinok s build.py).\n"); exit(2); }
require "$R/sprava/jadro/autoload.php";
mb_internal_encoding('UTF-8');
Nastavenie::$web = $R;   // bez priečinka údajov správy: nič sa nezapisuje mimo data/

/** JSON ako json.dumps(…, ensure_ascii=False, indent=2, sort_keys=True) + "\n" (formát údajov v repozitári, sprava_import.py). */
function json_repo($d): string
{
    $s = json_encode(Pomocne::zoradene($d), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
    return preg_replace_callback('/^( +)/m', fn($m) => str_repeat(' ', intdiv(strlen($m[1]), 2)), $s) . "\n";
}

$D = [];
foreach (Nastavenie::DATA as $m) $D[$m] = json_decode(file_get_contents("$R/data/$m.json"), true, 512, JSON_THROW_ON_ERROR);
$DK = Zmena::sKonstantami($D);
$povodne = $DK;
$kroky = []; $zle = []; $stare = 0; $stranky = [];
const RUCNE = ['index.html'];   // stránky, ktoré build.py negeneruje (úvod): značky oblastí zapíše tento nástroj
foreach (Migracia::kroky() as $k) {
    $r = ['ok' => [], 'zle' => []];
    foreach ($k->stranky($DK) as $p) {
        $text = $stranky[$p] ?? (is_file("$R/$p") ? file_get_contents("$R/$p") : null);
        // oblasť kroku už prevzala novšia oblasť (vrch stránky z vlny 5 prevzal vetu pod nadpisom): krok nemá čo robiť
        $obl = Migracia::oblastKroku($k->id(), $p);
        if ($obl !== null && $text !== null && !str_contains($text, "<!--s:$obl-->") && Migracia::maOblast($text, $obl)) { $r['ok'][] = $p; continue; }
        [$novy, $zmena, $dovod, $i] = $k->stranka($p, $text, $DK);
        if ($dovod === null && $novy !== null) {
            $X = $DK;
            if ($zmena) $zmena($X);
            $dovod = Migracia::overStranku($p, $i['porovnaj'] ?? $text, $novy, $X, null);
        }
        if ($dovod !== null) { $r['zle'][] = ['stranka' => $p, 'dovod' => $dovod]; $zle[] = "$p: $dovod"; continue; }
        if ($zmena) $zmena($DK);
        if ($novy !== null) $stranky[$p] = $novy;
        $r['ok'][] = $p;
        if (!empty($i['stare'])) $stare++;
        foreach ($i['chybajuce'] ?? [] as $s) echo "POZOR: $p odkazuje na chýbajúci súbor $s\n";
    }
    $kroky[$k->id()] = $r;
}
if ($zle) { fwrite(STDERR, "Príprava sa nepodarila, nič sa nezapísalo:\n  " . implode("\n  ", $zle) . "\n"); exit(1); }
$zapisane = [];
foreach ($stranky as $p => $t) if (in_array($p, RUCNE, true)) { file_put_contents("$R/$p", $t); $zapisane[] = $p; }
foreach (Zmena::MENA as $m) if ($DK[$m] !== $povodne[$m]) { file_put_contents("$R/data/$m.json", json_repo($DK[$m])); $zapisane[] = "data/$m.json"; }
$V = $D['verzia'];
$bez = fn($x) => is_array($x) ? array_diff_key($x, ['cas' => 1, 'ucet' => 1]) : $x;
$nova = ['verzia' => Migracia::VERZIA, 'stav' => 'hotova', 'cas' => time(), 'ucet' => 'repozitár', 'kroky' => $kroky];
if ((int)($V['schema'] ?? 1) !== 2 || !Pomocne::rovnake($bez($V['migracia'] ?? null), $bez($nova))) {
    $V['schema'] = 2; $V['migracia'] = $nova;   // revízia ostáva (nie je to zverejnenie; balík ju berie z data/verzia.json)
    file_put_contents("$R/data/verzia.json", json_repo($V));
    $zapisane[] = 'data/verzia.json';
}
$n = array_sum(array_map(fn($x) => count($x['ok']), $kroky));
echo "príprava starých stránok: $n stránok v poriadku, $stare z nich pôvodných s obsahom v blokoch; zapísané: " . ($zapisane ? implode(', ', $zapisane) . ' (ďalej python3 build.py)' : 'nič (už pripravené)') . "\n";
