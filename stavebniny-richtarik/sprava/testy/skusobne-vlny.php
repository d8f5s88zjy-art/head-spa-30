<?php
// Skúšobné vlny prípravy starých stránok – len pre testy (jednotky.php, vlny.mjs cez router.php), nikdy v balíku.
// Správa má v prevádzke vlny 4, 5 a 6 (vrch stránok, albumy, služby na úvode, fotky na stránkach, katalóg). Aby sa postup
// cez viac vĺn dal skúšať skôr, než vlny 7 a 8 dostanú svoje kroky, tieto dve skúšobné vlny robia na kópii webu to isté, čo budú robiť
// skutočné: obalia statickú časť stránky novou oblasťou, jej obsah uložia do údajov a dajú sa vrátiť. Obaľujú časti, ktoré
// ostávajú programátorovi navždy (menu a zoznam stránok v päte, PLAN-4 časť 8), takže sa nikdy nezrazia so skutočnou vlnou.
// Prevzatie staršej oblasti a údaje vnorené vedľa textov pre Google skúša skutočná vlna 5 (hlava-stranky prevezme
// sluzby-lede, zlava-lede, novinky-lede a letak-lede; texty.stranky[stránka].hlava).
//   vlna 7 „skúška: menu na úvode“   krok skuska-pas: hlavné menu na úvode (nav.nav) → oblasť test-pas (smie chýbať len na
//                                     úvode), údaje texty.test_pas
//   vlna 8 „skúška: päta galérie“    krok skuska-galeria: zoznam stránok v päte stránky Galéria (details.f-zb Stránky) →
//                                     oblasť test-vrch (smie chýbať len na stránkach galérie), údaje texty.test_vrch
// Použitie v teste: require tohto súboru, skusobne_vlny_zapni() a skusobne_oblasti($web) (doplní oblasti do
// sprava/kostry/oblasti.json kópie, ako to pri skutočnej vlne urobí build.py).
//   php sprava/testy/skusobne-vlny.php <kópia webu> [7,8]     doplní oblasti vĺn do oblasti.json kópie (a odtlačok
//                                                              súboru v jadro/kod.json), pre e2e (vlny.mjs)
// Server php -S ich zapne premennou RS_VLNY=1 (router.php); RS_CAS_VLNY=0 = jedna vlna na jedno otvorenie; RS_PO_VLNU=4
// = správa, ktorá pozná len vlnu 4 (ako oprava 3; Migracia::$poVlnu).
// Keď vlna 7 (neskôr 8) dostane v správe skutočné kroky, skúšobná vlna s tým istým číslom sa presunie na číslo nad
// Migracia::VERZIA, alebo sa zruší a testy vĺn (jednotky.php časť „Oprava 4, základy“, vlny.mjs, bezpecnost.sh bod 23)
// počítajú so skutočnou vlnou. Dve vlny s rovnakým číslom by sa zliali. (Skúšobné vlny mali čísla 6 a 7, kým vlna 6
// nedostala kroky katalógu.)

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

final class KrokSkuskaPas extends KrokSkuska
{
    public function id(): string { return 'skuska-pas'; }
    protected function opis(): array { return ['test-pas', '<nav class="nav" aria-label="Hlavné menu">', ['index.html'], [], 'Skúška: menu na úvode sa dá upravovať', 'Nové v správe: menu na úvode (skúška).']; }
    public static function citaj(array $D, string $p): ?string { $h = $D['texty']['test_pas'] ?? null; return is_string($h) ? $h : null; }
    protected static function zapis(array &$X, string $p, string $h): void { $X['texty']['test_pas'] = $h; }
}

final class KrokSkuskaGaleria extends KrokSkuska
{
    public function id(): string { return 'skuska-galeria'; }
    protected function opis(): array { return ['test-vrch', '<details class="f-zb" open><summary>Stránky</summary>', ['galeria/index.html'], [], 'Skúška: päta stránky Galéria sa dá upravovať', 'Nové v správe: päta stránky Galéria (skúška).']; }
    public static function citaj(array $D, string $p): ?string { $h = $D['texty']['test_vrch'] ?? null; return is_string($h) ? $h : null; }
    protected static function zapis(array &$X, string $p, string $h): void { $X['texty']['test_vrch'] = $h; }
}

/** Zapne skúšobné vlny ($ktore zo 7, 8) v Migracia::$testoveVlny a ich oblasti vo Vykreslenie::$testoveOblasti. */
function skusobne_vlny_zapni(array $ktore = [7, 8]): void
{
    $bez = function (callable $citaj) { return function (string $cesta, array $D) use ($citaj): string { $h = $citaj($D, $cesta); if ($h === null) throw new ChybajuUdaje('skúšobná oblasť bez údajov'); return $h; }; };
    $vsetky = [
        7 => ['nazov' => 'skúška: menu na úvode', 'kroky' => [new KrokSkuskaPas()], 'oblasti' => ['test-pas' => '#\Aindex\.html\z#'], 'oblast_kroku' => ['skuska-pas' => 'test-pas'],
              'popis' => ['skuska-pas' => ['menu na úvode (skúška)', fn($D) => KrokSkuskaPas::citaj($D, 'index.html') !== null]],
              'dopln' => [['texty', 'test_pas']], 'vykresli' => ['test-pas' => $bez([KrokSkuskaPas::class, 'citaj'])]],
        8 => ['nazov' => 'skúška: päta galérie', 'kroky' => [new KrokSkuskaGaleria()], 'oblasti' => ['test-vrch' => '#\Agaleria/#'], 'oblast_kroku' => ['skuska-galeria' => 'test-vrch'],
              'popis' => ['skuska-galeria' => ['päta stránky Galéria (skúška)', fn($D) => KrokSkuskaGaleria::citaj($D, 'galeria/index.html') !== null]],
              'dopln' => [['texty', 'test_vrch']], 'vykresli' => ['test-vrch' => $bez([KrokSkuskaGaleria::class, 'citaj'])]],
    ];
    Migracia::$testoveVlny = array_intersect_key($vsetky, array_flip($ktore));
    Vykreslenie::$testoveOblasti = [];
    foreach ($vsetky as $v) foreach ($v['vykresli'] as $id => $f) Vykreslenie::$testoveOblasti[$id] = $f;   // vykreslenie aj pre vypnutú vlnu (stránka ju už môže mať)
}

function skusobne_vlny_vypni(): void
{
    Migracia::$testoveVlny = []; Vykreslenie::$testoveOblasti = []; Migracia::$casVlny = null; Migracia::$poVlnu = null;
}

/** Doplní oblasti skúšobných vĺn do sprava/kostry/oblasti.json kópie webu (pri skutočnej vlne ich tam zapíše build.py):
 *  nová oblasť na miesto podľa poradia na stránke, prevzatá oblasť zo zoznamu zmizne. Len oblasti vĺn $ktore: zoznam
 *  oblastí a kód správy idú na web vždy spolu (kód, ktorý vlnu nepozná, jej oblasť v zozname nemá). Vráti zmenené stránky. S $kod
 *  opraví aj odtlačok súboru v sprava/jadro/kod.json (inak by sprava/index.php hlásil neúplne nahratú správu). */
function skusobne_oblasti(string $web, bool $kod = false, array $ktore = [7, 8]): array
{
    $f = "$web/sprava/kostry/oblasti.json";
    $O = json_decode((string)file_get_contents($f), true, 512, JSON_THROW_ON_ERROR);
    $plan = array_intersect_key([7 => ['test-pas', ['index.html'], '<nav class="nav" aria-label="Hlavné menu">', []],
                                 8 => ['test-vrch', ['galeria/index.html'], '<details class="f-zb" open><summary>Stránky</summary>', []]], array_flip($ktore));
    $kotvyOblasti = ['pata-katalog' => '<details class="f-zb" open><summary>Katalóg</summary>'];
    $zmenene = [];
    foreach ($plan as [$id, $stranky, $kotva, $prevzate]) foreach ($stranky as $p) {
        $ids = $O[$p] ?? [];
        if (in_array($id, $ids, true) || !is_file("$web/$p")) continue;
        $t = str_replace("\r", '', (string)file_get_contents("$web/$p"));
        $kde = strpos($t, $kotva);
        if ($kde === false) throw new RuntimeException("skúšobné oblasti: $p nemá $kotva");
        $ids = array_values(array_diff($ids, $prevzate));
        // pred prvú oblasť zo zoznamu, ktorá je na stránke až za kotvou; oblasť, ktorú stránka ešte nemá (vlna ju ešte
        // nepripravila), sa hľadá podľa jej kotvy, ostatné chýbajúce sa preskočia
        $i = count($ids);
        foreach ($ids as $j => $x) {
            $m = strpos($t, "<!--s:$x-->");
            if ($m === false && isset($kotvyOblasti[$x])) $m = strpos($t, $kotvyOblasti[$x]);
            if ($m !== false && $m > $kde) { $i = $j; break; }
        }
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

if ($SKUSKA_CLI) echo 'oblasti skúšobných vĺn doplnené v oblasti.json: ' . implode(', ', skusobne_oblasti($SKUSKA_WEB, true, array_map('intval', explode(',', $argv[2] ?? '7,8')))) . "\n";
