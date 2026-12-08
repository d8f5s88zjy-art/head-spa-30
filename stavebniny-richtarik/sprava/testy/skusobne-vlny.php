<?php
// Skúšobné vlny prípravy starých stránok – len pre testy (jednotky.php, vlny.mjs cez router.php), nikdy v balíku.
// Správa má v prevádzke zatiaľ jednu vlnu (4). Aby sa postup cez viac vĺn dal skúšať skôr, než vlny 5 až 7 dostanú svoje
// kroky, tieto tri skúšobné vlny robia na kópii webu to isté, čo budú robiť skutočné: obalia statickú časť stránky novou
// oblasťou, jej obsah uložia do údajov, prevezmú staršiu oblasť a dajú sa vrátiť.
//   vlna 5 „skúška: vrch stránok“     krok skuska-hlava: section.page-head na stránkach Služby, Doprava, O nás a Časté otázky
//                                      → oblasť test-hlava (na Službách prevezme oblasť sluzby-lede), údaje
//                                      texty.stranky[stránka].test_hlava (vnorené vedľa textov pre Google z vlny 4)
//   vlna 6 „skúška: značky na úvode“  krok skuska-pas: pás značiek na úvode (div.marquee) → oblasť test-pas, údaje texty.test_pas
//   vlna 7 „skúška: vrch galérie“     krok skuska-galeria: section.page-head na stránke Galéria → oblasť test-vrch (smie
//                                      chýbať len na stránkach galérie), údaje texty.test_vrch
// Použitie v teste: require tohto súboru, skusobne_vlny_zapni() a skusobne_oblasti($web) (doplní oblasti do
// sprava/kostry/oblasti.json kópie, ako to pri skutočnej vlne urobí build.py).
//   php sprava/testy/skusobne-vlny.php <kópia webu> [5,6,7]     doplní oblasti vĺn do oblasti.json kópie (a odtlačok
//                                                                súboru v jadro/kod.json), pre e2e (vlny.mjs)
// Server php -S ich zapne premennou RS_VLNY=1 (router.php); RS_CAS_VLNY=0 = jedna vlna na jedno otvorenie.
// Keď vlna 5 (neskôr 6 a 7) dostane v správe skutočné kroky, skúšobná vlna s tým istým číslom tu musí uvoľniť miesto:
// presunie sa na číslo nad Migracia::VERZIA a na časť stránky, ktorú skutočná vlna neobaľuje (vrch stránok preberie oblasť
// hlava-stranky, pás značiek uvod-znacky), alebo sa zruší a testy vĺn (jednotky.php časť „Oprava 4, základy“, vlny.mjs,
// bezpecnost.sh bod 23) počítajú so skutočnou vlnou a so zvyšnými skúšobnými. Dve vlny s rovnakým číslom by sa zliali.

// spustené z príkazového riadka: správa sa načíta z kópie (triedy nižšie dedia z KrokObal)
$SKUSKA_CLI = PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__;
if ($SKUSKA_CLI) {
    $SKUSKA_WEB = ($argv[1] ?? '') !== '' ? realpath($argv[1]) : false;
    if (!$SKUSKA_WEB || is_file("$SKUSKA_WEB/build.py") || !is_file("$SKUSKA_WEB/sprava/kostry/oblasti.json")) { fwrite(STDERR, "Zadajte kópiu webu so správou (nie repozitár).\n"); exit(2); }
    define('SPRAVA', 1);
    require "$SKUSKA_WEB/sprava/jadro/autoload.php";
}

/** Krok skúšobnej vlny: jeden prvok stránky (podľa kotvy) → jedna oblasť, obsah prvku ako text v údajoch. */
abstract class KrokSkuska extends KrokObal
{
    /** [oblasť, kotva prvku, stránky, prevzaté oblasti podľa stránky, veta Histórie, slová do oznamu] */
    abstract protected function opis(): array;
    /** Obsah z údajov alebo null. */
    abstract public static function citaj(array $D, string $p): ?string;
    abstract protected static function zapis(array &$X, string $p, string $h): void;

    /** Ktorý krok bežal na ktorej stránke (testy: starší krok sa na hotovej stránke znova nespúšťa). */
    public static array $volania = [];

    public function stranky(array $D): array { return $this->opis()[2]; }

    public function stranka(string $p, ?string $text, array $D): array
    {
        [$id, $kotva, , $prevzate, $veta, $oznam] = $this->opis();
        self::$volania[] = [$this->id(), $p];
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = static::citaj($D, $p);
        $zmena = fn(string $h) => function (array &$X) use ($p, $h): void { if (static::citaj($X, $p) === null) static::zapis($X, $p, $h); };
        [$t] = self::bezCrMapa($text);
        // 1. stránka už oblasť má: chýbajúce údaje sa doplnia z nej
        if (str_contains($t, "<!--s:$id-->")) {
            if ($ma !== null) return [null, null, null, []];
            $o = self::obsahOblasti($text, $id);
            return $o === null ? [null, null, "oblasť $id nie je na stránke práve raz", []] : [null, $zmena($o), null, []];
        }
        // 2. pôvodná stránka: prvok podľa kotvy (počítaním hĺbky), značky prevzatých oblastí vnútri zmiznú
        $pr = self::prvok($t, $kotva);
        if ($pr === null) return [null, null, 'časť ' . $kotva . ' nie je na stránke práve raz alebo nemá koniec', []];
        $h = substr($t, $pr[0], $pr[1] - $pr[0]);
        $prevz = array_values(array_filter($prevzate[$p] ?? [], fn($x) => str_contains($h, "<!--s:$x-->")));
        $zmaz = [];
        if ($prevz) {
            $zmaz = self::useckyZnaciek($t, $prevz);
            if ($zmaz === null) return [null, null, 'prevzatá oblasť nie je na stránke práve raz', []];
            // prevzatá oblasť sa smie zrušiť len vtedy, keď je na stránke presne to, čo dajú terajšie údaje
            foreach ($prevz as $x) if (self::obsahOblasti($text, $x) !== Vykreslenie::vykresli($x, $p, $D)) return [null, null, "oblasť $x sa líši od údajov", []];
            foreach ($prevz as $x) $h = str_replace(["<!--s:$x-->", "<!--/s:$x-->"], '', $h);
        }
        if (str_contains($h, '<!--s:')) return [null, null, "v časti $kotva je iná oblasť", []];
        if ($ma !== null && $ma !== $h) return [null, null, "údaje oblasti $id sa líšia od stránky", []];   // existujúci kľúč sa nikdy neprepíše
        $novy = self::uprav($text, [[$pr[0], $pr[1], $id]], $zmaz);
        if ($novy === null) return [null, null, "oblasť $id sa nedá vložiť", []];
        return [$novy, $ma !== null ? null : $zmena($h), null, ['veta' => $veta, 'oznam' => $oznam]];
    }
}

final class KrokSkuskaHlava extends KrokSkuska
{
    const STRANKY = ['sluzby.html', 'doprava.html', 'o-nas.html', 'caste-otazky.html'];
    public function id(): string { return 'skuska-hlava'; }
    protected function opis(): array
    {
        return ['test-hlava', '<section class="page-head', self::STRANKY, ['sluzby.html' => ['sluzby-lede']], 'Skúška: vrch stránok Služby, Doprava, O nás a Časté otázky sa dá upravovať', 'Nové v správe: vrch stránok (skúška).'];
    }
    public static function citaj(array $D, string $p): ?string { $h = $D['texty']['stranky'][$p]['test_hlava'] ?? null; return is_string($h) ? $h : null; }
    protected static function zapis(array &$X, string $p, string $h): void
    {
        if (!is_array($X['texty']['stranky'] ?? null)) $X['texty']['stranky'] = [];
        if (!is_array($X['texty']['stranky'][$p] ?? null)) $X['texty']['stranky'][$p] = [];
        $X['texty']['stranky'][$p]['test_hlava'] = $h;
    }
}

final class KrokSkuskaPas extends KrokSkuska
{
    public function id(): string { return 'skuska-pas'; }
    protected function opis(): array { return ['test-pas', '<div class="marquee"', ['index.html'], [], 'Skúška: pás značiek na úvode sa dá upravovať', 'Nové v správe: pás značiek na úvode (skúška).']; }
    public static function citaj(array $D, string $p): ?string { $h = $D['texty']['test_pas'] ?? null; return is_string($h) ? $h : null; }
    protected static function zapis(array &$X, string $p, string $h): void { $X['texty']['test_pas'] = $h; }
}

final class KrokSkuskaGaleria extends KrokSkuska
{
    public function id(): string { return 'skuska-galeria'; }
    protected function opis(): array { return ['test-vrch', '<section class="page-head', ['galeria/index.html'], [], 'Skúška: vrch stránky Galéria sa dá upravovať', 'Nové v správe: vrch stránky Galéria (skúška).']; }
    public static function citaj(array $D, string $p): ?string { $h = $D['texty']['test_vrch'] ?? null; return is_string($h) ? $h : null; }
    protected static function zapis(array &$X, string $p, string $h): void { $X['texty']['test_vrch'] = $h; }
}

/** Zapne skúšobné vlny ($ktore z 5, 6, 7) v Migracia::$testoveVlny a ich oblasti vo Vykreslenie::$testoveOblasti. */
function skusobne_vlny_zapni(array $ktore = [5, 6, 7]): void
{
    $bez = function (callable $citaj) { return function (string $cesta, array $D) use ($citaj): string { $h = $citaj($D, $cesta); if ($h === null) throw new ChybajuUdaje('skúšobná oblasť bez údajov'); return $h; }; };
    $vsetky = [
        5 => ['nazov' => 'skúška: vrch stránok', 'kroky' => [new KrokSkuskaHlava()], 'oblasti' => ['test-hlava' => null], 'oblast_kroku' => ['skuska-hlava' => 'test-hlava'],
              'nahradene' => ['test-hlava' => ['sluzby-lede']], 'popis' => ['skuska-hlava' => ['vrch stránok (skúška)', fn($D) => KrokSkuskaHlava::citaj($D, 'doprava.html') !== null]],
              'dopln' => [['texty', 'stranky', '*', 'test_hlava']], 'vykresli' => ['test-hlava' => $bez([KrokSkuskaHlava::class, 'citaj'])]],
        6 => ['nazov' => 'skúška: značky na úvode', 'kroky' => [new KrokSkuskaPas()], 'oblasti' => ['test-pas' => '#\Aindex\.html\z#'], 'oblast_kroku' => ['skuska-pas' => 'test-pas'],
              'popis' => ['skuska-pas' => ['pás značiek na úvode (skúška)', fn($D) => KrokSkuskaPas::citaj($D, 'index.html') !== null]],
              'dopln' => [['texty', 'test_pas']], 'vykresli' => ['test-pas' => $bez([KrokSkuskaPas::class, 'citaj'])]],
        7 => ['nazov' => 'skúška: vrch galérie', 'kroky' => [new KrokSkuskaGaleria()], 'oblasti' => ['test-vrch' => '#\Agaleria/#'], 'oblast_kroku' => ['skuska-galeria' => 'test-vrch'],
              'popis' => ['skuska-galeria' => ['vrch stránky Galéria (skúška)', fn($D) => KrokSkuskaGaleria::citaj($D, 'galeria/index.html') !== null]],
              'dopln' => [['texty', 'test_vrch']], 'vykresli' => ['test-vrch' => $bez([KrokSkuskaGaleria::class, 'citaj'])]],
    ];
    Migracia::$testoveVlny = array_intersect_key($vsetky, array_flip($ktore));
    Vykreslenie::$testoveOblasti = [];
    foreach ($vsetky as $v) foreach ($v['vykresli'] as $id => $f) Vykreslenie::$testoveOblasti[$id] = $f;   // vykreslenie aj pre vypnutú vlnu (stránka ju už môže mať)
}

function skusobne_vlny_vypni(): void
{
    Migracia::$testoveVlny = []; Vykreslenie::$testoveOblasti = []; Migracia::$casVlny = null;
}

/** Doplní oblasti skúšobných vĺn do sprava/kostry/oblasti.json kópie webu (pri skutočnej vlne ich tam zapíše build.py):
 *  nová oblasť na miesto podľa poradia na stránke, prevzatá oblasť zo zoznamu zmizne. Len oblasti vĺn $ktore: zoznam
 *  oblastí a kód správy idú na web vždy spolu (kód, ktorý vlnu nepozná, jej oblasť v zozname nemá). Vráti zmenené stránky. S $kod
 *  opraví aj odtlačok súboru v sprava/jadro/kod.json (inak by sprava/index.php hlásil neúplne nahratú správu). */
function skusobne_oblasti(string $web, bool $kod = false, array $ktore = [5, 6, 7]): array
{
    $f = "$web/sprava/kostry/oblasti.json";
    $O = json_decode((string)file_get_contents($f), true, 512, JSON_THROW_ON_ERROR);
    $plan = array_intersect_key([5 => ['test-hlava', KrokSkuskaHlava::STRANKY, '<section class="page-head', ['sluzby-lede']], 6 => ['test-pas', ['index.html'], '<div class="marquee"', []],
                                 7 => ['test-vrch', ['galeria/index.html'], '<section class="page-head', []]], array_flip($ktore));
    $zmenene = [];
    foreach ($plan as [$id, $stranky, $kotva, $prevzate]) foreach ($stranky as $p) {
        $ids = $O[$p] ?? [];
        if (in_array($id, $ids, true) || !is_file("$web/$p")) continue;
        $t = str_replace("\r", '', (string)file_get_contents("$web/$p"));
        $kde = strpos($t, $kotva);
        if ($kde === false) throw new RuntimeException("skúšobné oblasti: $p nemá $kotva");
        $ids = array_values(array_diff($ids, $prevzate));
        // pred prvú oblasť zo zoznamu, ktorá je na stránke až za kotvou (oblasti, ktoré na stránke práve nie sú, sa preskočia)
        $i = count($ids);
        foreach ($ids as $j => $x) { $m = strpos($t, "<!--s:$x-->"); if ($m !== false && $m > $kde) { $i = $j; break; } }
        array_splice($ids, $i, 0, [$id]);
        $O[$p] = $ids; $zmenene[] = $p;
    }
    if ($zmenene) {
        $json = json_encode($O, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        file_put_contents($f, $json);
        $fk = "$web/sprava/jadro/kod.json";
        if ($kod && is_file($fk)) {
            $K = json_decode((string)file_get_contents($fk), true, 512, JSON_THROW_ON_ERROR);
            $K['subory']['kostry/oblasti.json'] = hash('sha256', str_replace("\r", '', $json));
            file_put_contents($fk, json_encode($K, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
        }
    }
    return array_values(array_unique($zmenene));
}

if ($SKUSKA_CLI) echo 'oblasti skúšobných vĺn doplnené v oblasti.json: ' . implode(', ', skusobne_oblasti($SKUSKA_WEB, true, array_map('intval', explode(',', $argv[2] ?? '5,6,7')))) . "\n";
