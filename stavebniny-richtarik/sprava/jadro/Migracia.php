<?php
// Príprava starých stránok na úpravy (údaje schémy 2). Správa sama na živom webe premení statický obsah stránky na údaje
// (bloky), overí, že vykreslenie údajov dá tie isté bajty, a až potom obalí obsah novou označenou oblasťou – na webe sa
// nič nezmení. Zapisuje tým istým jadrom ako Zverejniť (záloha, denník zápisu, premenovanie, overenie, Zmena::zapisCiele),
// takže je to záznam Histórie, ktorý sa dá vrátiť. Stránka, ktorá sa nedá rozobrať alebo neprejde kontrolou, ostane do
// bajtu, ako bola, a je v Nastavenia → Skontrolovať server; ostatné sa pripravia.
// Beží po prihlásení pri otvorení obrazovky (GET, Migracia::automaticky v index.php), nikdy pre neprihláseného ani pri
// odoslaní formulára. Opravný balík obsahuje len sprava/: živé stránky a údaje sa menia len touto prípravou.
// Ďalší krok (fáza 2): trieda kroku do kroky(), jeho oblasť do NOVE_OBLASTI, jeho polia do doplnStare a VERZIA + 1.
defined('SPRAVA') || exit;

interface KrokMigracie
{
    /** Meno kroku v správe o príprave (verzia.json → migracia.kroky). */
    public function id(): string;

    /** Súbory webu, ktorých sa krok môže dotknúť. */
    public function stranky(array $D): array;

    /** Jedna stránka; nič nemení ani nezapisuje. $text: súbor zo živého webu (null = chýba), $D: údaje s konštantami.
     *  Vráti [nový text alebo null (stránka ostane), zmena údajov fn(array &$D) alebo null, dôvod chyby alebo null, info]. */
    public function stranka(string $p, ?string $text, array $D): array;
}

final class Migracia
{
    const VERZIA = 1;
    /** Oblasti, ktoré pridáva príprava: kým na živej stránke nie sú (pred prípravou, po stránke, ktorá sa nepripravila),
     *  kontrola zverejnenia ani kontrola servera ich nečaká (Kontrola::vystup, Zmena::stavWebu). */
    const NOVE_OBLASTI = ['novinka-obsah'];
    const POPIS = 'Príprava starých stránok na úpravy';
    const POPIS_VRATENIE = 'Vrátenie prípravy starých stránok';
    const VETA_NEDA = 'Túto prípravu už nejde vrátiť samostatne, lebo po nej ste zverejnili ďalšie zmeny. Na webe nič nezmenila (stránky vyzerajú rovnako). Ak treba, zavolajte programátora.';
    const VETA_CAKA = 'Správa má novú verziu. Aby ste mohli meniť celé staré novinky, najprv zverejnite alebo zahoďte rozpracovanú zmenu.';

    /** @return KrokMigracie[] */
    public static function kroky(): array
    {
        return [new KrokNovinkyObsah()];
    }

    /** Očakávané oblasti stránky bez tých z NOVE_OBLASTI, ktoré na živej stránke ešte nie sú. */
    public static function ocakavane(array $ids, string $zivy): array
    {
        return array_values(array_filter($ids, fn($id) => !in_array($id, self::NOVE_OBLASTI, true) || str_contains($zivy, "<!--s:$id-->")));
    }

    /** Má sa príprava spustiť sama? (schéma 1, alebo hotová príprava staršej verzie; nikdy po vrátení majiteľom) */
    public static function treba(array $V): bool
    {
        $m = is_array($V['migracia'] ?? null) ? $V['migracia'] : [];
        if (($m['stav'] ?? '') === 'vratena') return false;
        if ((int)($V['schema'] ?? 1) < 2) return true;
        return in_array($m['stav'] ?? '', ['hotova', 'caka'], true) && (int)($m['verzia'] ?? 0) < self::VERZIA;
    }

    /** Stav prípravy: schema, stav (null = ešte nebežala, hotova, caka, vratena), celá správa a či sa má spustiť. */
    public static function stav(): array
    {
        $V = Ulozisko::citajJson(Nastavenie::d('data/verzia.json'), []);
        $m = is_array($V['migracia'] ?? null) ? $V['migracia'] : [];
        return ['schema' => (int)($V['schema'] ?? 1), 'stav' => $m['stav'] ?? null, 'migracia' => $m, 'treba' => self::treba($V)];
    }

    /** Po prihlásení pri otvorení obrazovky (GET). Chyba prípravy správu nezastaví (zapíše sa do logu). */
    public static function automaticky(): void
    {
        try {
            if (!self::treba(Ulozisko::citajJson(Nastavenie::d('data/verzia.json'), []))) return;
            self::spusti(false);
        } catch (Throwable $e) {
            Dennik::chyba($e);
        }
    }

    /** Spustí prípravu. $rucne: majiteľ ťukol Skúsiť znova / Pripraviť znova (aj po vrátení; čaká na zámok).
     *  Vráti ['stav' => hotova|bez-zmeny|caka|zaneprazdnene|chyba, 'chyba' => veta alebo null, 'zmenene', 'zle', 'zaloha']. */
    public static function spusti(bool $rucne = false): array
    {
        if (!Zmena::zamkni($rucne)) return ['stav' => 'zaneprazdnene', 'chyba' => 'Práve sa ukladá iná zmena. Skúste to o chvíľu.'];
        try {
            if (is_file(Nastavenie::d('zurnal.json'))) return ['stav' => 'zaneprazdnene', 'chyba' => Zmena::VETA_POCKAJ];
            $fv = Nastavenie::d('data/verzia.json');
            $V0 = Ulozisko::citajJson($fv, []);
            // druhé zariadenie: kým čakalo na zámok, prípravu dokončilo prvé (správa o príprave sa neprepíše)
            if (!$rucne && !self::treba($V0)) return ['stav' => 'bez-zmeny', 'chyba' => null, 'zmenene' => [], 'zle' => [], 'zaloha' => null];
            // rozpracovaná zmena: príprava zvyšuje revíziu, rozpracovaná zmena by potom neprešla („Medzitým niekto zverejnil“)
            if (Zmena::koncept()) {
                if (!$rucne && ($V0['migracia']['stav'] ?? null) !== 'caka') {
                    $V0['migracia'] = array_merge(is_array($V0['migracia'] ?? null) ? $V0['migracia'] : [], ['stav' => 'caka', 'cas' => time()]);
                    Ulozisko::zapis($fv, Zmena::jsonUdajov($V0));   // revízia ostáva: rozpracovaná zmena platí ďalej
                }
                return ['stav' => 'caka', 'chyba' => Zmena::VETA_NAJPRV];
            }
            $DK = Zmena::sKonstantami(Zmena::zive());
            $povodne = $DK;
            $stranky = [];   // cesta => [pôvodný text, nový text]
            $kroky = []; $info = ['stare' => [], 'nove' => [], 'skryte' => []]; $zleVsetky = [];
            foreach (self::kroky() as $k) {
                $r = ['ok' => [], 'zle' => [], 'chybajuce' => []];
                foreach ($k->stranky($DK) as $p) {
                    $f = Nastavenie::w($p);
                    $text = $stranky[$p][1] ?? (is_file($f) ? (string)file_get_contents($f) : null);
                    try {
                        [$novy, $zmena, $dovod, $i] = $k->stranka($p, $text, $DK);
                        if ($dovod === null && $novy !== null) {
                            $X = $DK;
                            if ($zmena) $zmena($X);
                            $dovod = self::overStranku($p, $i['porovnaj'] ?? $text, $novy, $X, self::oblastiStranky($p));
                        }
                    } catch (Throwable $e) {
                        Dennik::chyba($e);
                        $dovod = 'chyba pri príprave: ' . $e->getMessage(); $i = [];
                    }
                    if ($dovod !== null) { $r['zle'][] = ['stranka' => $p, 'dovod' => $dovod]; $zleVsetky[] = [$p, $dovod]; continue; }
                    if ($zmena) $zmena($DK);
                    if ($novy !== null) $stranky[$p] = [$stranky[$p][0] ?? $text, $novy];
                    $r['ok'][] = $p;
                    foreach ($i['chybajuce'] ?? [] as $s) $r['chybajuce'][] = ['stranka' => $p, 'subor' => $s];
                    foreach (['stare', 'nove', 'skryte'] as $kl) if (!empty($i[$kl]) && $novy !== null) $info[$kl][] = $p;
                }
                if (!$r['chybajuce']) unset($r['chybajuce']);
                $kroky[$k->id()] = $r;
            }
            $ciele = [];
            foreach ($stranky as $p => [$pov, $nov]) if ($nov !== $pov) $ciele['w:' . $p] = ['ciel' => Nastavenie::w($p), 'obsah' => $nov];
            $udaje = array_values(array_filter(Zmena::MENA, fn($m) => $DK[$m] !== $povodne[$m]));
            $V = $V0;
            $V['schema'] = 2;
            $V['migracia'] = ['verzia' => self::VERZIA, 'stav' => 'hotova', 'cas' => time(), 'ucet' => (string)Pristup::ucet(), 'kroky' => $kroky];
            foreach ($zleVsetky as [$p, $d]) Dennik::zapis('migracia-stranka', ['stranka' => $p, 'dovod' => $d]);
            if (!$ciele && !$udaje) {
                // na stránkach ani v údajoch nič: uloží sa len správa o príprave (bez záznamu v Histórii); rovnaká sa nezapíše
                $bez = fn($m) => is_array($m) ? array_diff_key($m, ['cas' => 1, 'ucet' => 1]) : $m;
                if ((int)($V0['schema'] ?? 1) === 2 && Pomocne::rovnake($bez($V0['migracia'] ?? null), $bez($V['migracia']))) return ['stav' => 'bez-zmeny', 'chyba' => null, 'zmenene' => [], 'zle' => $zleVsetky, 'zaloha' => null];
                Ulozisko::zapis($fv, Zmena::jsonUdajov($V));
                if ($zleVsetky) self::oznam($DK, $info, $zleVsetky);
                return ['stav' => 'hotova', 'chyba' => null, 'zmenene' => [], 'zle' => $zleVsetky, 'zaloha' => null];
            }
            $V['revizia'] = (int)($V0['revizia'] ?? 0) + 1;
            foreach ($udaje as $m) $ciele['d:data/' . $m . '.json'] = ['ciel' => Nastavenie::d("data/$m.json"), 'obsah' => Zmena::jsonUdajov($DK[$m])];
            $ciele['d:data/verzia.json'] = ['ciel' => $fv, 'obsah' => Zmena::jsonUdajov($V)];
            // sitemap a index hľadania sa nemenia: viditeľný text stránok je rovnaký
            $e = Zmena::zapisCiele($ciele, ['popis' => [self::POPIS], 'zmeny' => self::vety($DK, $info, $zleVsetky), 'druh' => 'migracia'], $id);
            if ($e) { Dennik::zapis('migracia-zlyhala', ['dovod' => $e]); return ['stav' => 'chyba', 'chyba' => $e, 'zmenene' => [], 'zle' => $zleVsetky, 'zaloha' => null]; }
            Dennik::zapis('migracia', ['zaloha' => $id, 'stranok' => count(array_filter(array_keys($ciele), fn($k) => str_starts_with($k, 'w:'))), 'zle' => count($zleVsetky)]);
            self::oznam($DK, $info, $zleVsetky);
            return ['stav' => 'hotova', 'chyba' => null, 'zmenene' => array_keys($ciele), 'zle' => $zleVsetky, 'zaloha' => $id];
        } finally {
            Zmena::odomkni();
        }
    }

    /** Oblasti, ktoré má stránka mať po príprave: oblasti.json z balíka, pri novinke pridanej v správe kostra novinky. */
    private static function oblastiStranky(string $p): ?array
    {
        $ocak = Ulozisko::citajJson(Nastavenie::w('sprava/kostry/oblasti.json'), []);
        if (isset($ocak[$p])) return $ocak[$p];
        return Zmena::spravovana($p) ? array_column(Vykreslenie::oblasti_v(Zmena::kostra($p)), 0) : null;
    }

    /** Kontroly pripravenej stránky (všetky musia prejsť, inak stránka ostane, ako bola): značky v pároch, očakávané
     *  oblasti ($ocak, null = nekontroluje sa), stránka = vykreslenie z nových údajov a bez značiek rovnaká ako $porovnaj
     *  (pôvodná stránka; pri skrytej novinke pôvodná bez starého obsahu). Vráti null alebo dôvod. */
    public static function overStranku(string $p, string $porovnaj, string $novy, array $DK, ?array $ocak): ?string
    {
        if (substr_count($novy, '<!--s:') !== substr_count($novy, '<!--/s:')) return 'kontrola: značky oblastí nie sú v pároch';
        $ids = array_column(Vykreslenie::oblasti_v($novy), 0);
        if ($ocak !== null && $ids !== $ocak) return 'kontrola: oblasti ' . implode(', ', $ids) . ' namiesto ' . implode(', ', $ocak);
        $ine = [];
        foreach (Vykreslenie::oblasti_v($novy) as [$id, $obsah]) if (Pomocne::bezCr($obsah) !== Pomocne::bezCr(Vykreslenie::vykresli($id, $p, $DK))) $ine[] = $id;
        if ($ine || Vykreslenie::prepis($novy, $p, $DK) !== $novy) return 'kontrola: stránka sa líši od vykreslenia z údajov (oblasti ' . implode(', ', $ine) . ')';
        if (Vykreslenie::bez_znaciek($novy) !== Vykreslenie::bez_znaciek($porovnaj)) return 'kontrola: text stránky mimo značiek by sa zmenil';
        return null;
    }

    private static function nazov(array $D, string $p): string
    {
        foreach ($D['novinky']['novinky'] as $n) if ($n['stranka'] === $p) return $n['nazov'];
        return $p;
    }

    /** Vety pre Históriu. */
    private static function vety(array $D, array $info, array $zle): array
    {
        $v = [];
        $mena = fn(array $str) => implode('; ', array_map(fn($p) => self::nazov($D, $p), $str));   // názvy majú aj čiarky
        $vid = array_values(array_diff($info['stare'], $info['skryte']));
        if ($vid) $v[] = 'Staré novinky sa dajú upravovať celé: ' . $mena($vid);
        if ($info['nove']) $v[] = 'Novinky pridané v správe majú miesto na ďalší obsah: ' . $mena($info['nove']);
        foreach ($info['skryte'] as $p) $v[] = 'Zo skrytej novinky ' . self::nazov($D, $p) . ' zmizol starý obsah';
        foreach ($zle as [$p]) $v[] = 'Novinka ' . self::nazov($D, $p) . ' ostala bez zmeny (príprava sa nepodarila)';
        return $v;
    }

    /** Oznam na Domove (raz, na najbližšej obrazovke). */
    private static function oznam(array $D, array $info, array $zle): void
    {
        $vety = [];
        $vid = array_values(array_diff($info['stare'], $info['skryte']));
        if ($vid) {
            $pr = in_array('novinky/dekoracne-kamene.html', $vid, true) ? 'novinky/dekoracne-kamene.html' : $vid[0];
            $vety[] = 'Správa je aktualizovaná. Staré novinky (napríklad ' . self::nazov($D, $pr) . ') teraz zmeníte celé: Novinky → novinka → Obsah stránky.';
        } else $vety[] = 'Správa je aktualizovaná.';
        foreach ($info['skryte'] as $p) $vety[] = 'Zo skrytej novinky ' . self::nazov($D, $p) . ' zmizol starý obsah. Zákazníci ju aj tak nevideli v zozname noviniek.';
        $vety[] = $info['skryte'] ? 'Inak sa na webe nič nezmenilo.' : 'Na webe sa nič nezmenilo.';
        if ($zle) $vety[] = 'Bez zmeny ' . (count($zle) === 1 ? 'ostala novinka ' : 'ostali novinky ') . implode('; ', array_map(fn($x) => self::nazov($D, $x[0]), $zle)) . '. Podrobnosti sú v Nastavenia → Skontrolovať server.';
        Zmena::oznamMigracie($zle ? 'var' : 'ok', implode(' ', $vety));
    }

    /** Vrátiť späť na zázname prípravy: len keď je najnovší v Histórii, nič nečaká a žiadny jej súbor sa odvtedy
     *  nezmenil. Stránky a údaje sa vrátia zo zálohy (vlastný záznam Histórie), schéma bude 1 a príprava sa sama znova
     *  nespustí (stav vratena; Pripraviť znova v Skontrolovať server). */
    public static function vratit(string $id): ?string
    {
        if (!Zmena::zamkni(true)) return 'Práve sa ukladá iná zmena. Skúste to o chvíľu.';
        try {
            if (Zmena::koncept()) return Zmena::VETA_NAJPRV;
            if (is_file(Nastavenie::d('zurnal.json'))) return Zmena::VETA_POCKAJ;
            $z = Zmena::zalohy();
            if (!$z || $z[0]['id'] !== $id || ($z[0]['druh'] ?? '') !== 'migracia') return self::VETA_NEDA;
            $ciele = [];
            foreach ($z[0]['subory'] as $kl => $s) {
                $ciel = Zmena::cielZKluca((string)$kl);
                if ($ciel === null || !is_file($ciel) || hash_file('sha256', $ciel) !== $s['po'] || !empty($s['novy'])) return self::VETA_NEDA;
                if ($kl === 'd:data/verzia.json') continue;   // verzia sa nevracia, zapíše sa nová (revízia + 1, schéma 1)
                $zal = Zmena::suborZalohy($id, (string)$kl);
                $obsah = $zal !== null ? file_get_contents($zal) : false;
                if (!is_string($obsah) || hash('sha256', $obsah) !== $s['pred']) return self::VETA_NEDA;
                $ciele[$kl] = ['ciel' => $ciel, 'obsah' => $obsah];
            }
            $fv = Nastavenie::d('data/verzia.json');
            $V = Ulozisko::citajJson($fv, []);
            $V['revizia'] = (int)($V['revizia'] ?? 0) + 1;
            $V['schema'] = 1;
            $V['migracia'] = array_merge(is_array($V['migracia'] ?? null) ? $V['migracia'] : [], ['stav' => 'vratena', 'cas' => time(), 'ucet' => (string)Pristup::ucet()]);
            $ciele['d:data/verzia.json'] = ['ciel' => $fv, 'obsah' => Zmena::jsonUdajov($V)];
            $e = Zmena::zapisCiele($ciele, ['popis' => [self::POPIS_VRATENIE], 'zmeny' => ['Staré novinky sa znova nedajú upravovať celé (na webe sa nič nezmenilo)'], 'druh' => 'migracia-vratenie'], $nove);
            if ($e) return $e;
            Dennik::zapis('migracia-vratena', ['zaloha' => $id, 'nova' => $nove]);
            return null;
        } finally {
            Zmena::odomkni();
        }
    }

    /** Vrátenie staršej zálohy (spred prípravy): položky bez polí schémy 2 dostanú tieto polia z terajších údajov, inak
     *  by oblasť novinka-obsah vykreslila prázdny obsah a pôvodný obsah novinky by zmizol z webu. */
    public static function doplnStare(array &$stare, array $teraz): void
    {
        $nove = [];
        foreach ($teraz['novinky']['novinky'] ?? [] as $n) $nove[$n['id']] = $n;
        foreach ($stare['novinky']['novinky'] as &$n) {
            $t = $nove[$n['id'] ?? ''] ?? null;
            if (!$t || array_key_exists('bloky', $n) || !array_key_exists('bloky', $t)) continue;
            $n['bloky'] = $t['bloky'];
            if (is_array($n['karta'] ?? null) && array_key_exists('auto', $t['karta'] ?? []) && !array_key_exists('auto', $n['karta'])) $n['karta']['auto'] = $t['karta']['auto'];
            if (is_array($n['seo'] ?? null) && array_key_exists('rucne', $t['seo'] ?? []) && !array_key_exists('rucne', $n['seo'])) $n['seo']['rucne'] = $t['seo']['rucne'];
            if (array_key_exists('asistent', $t) && !array_key_exists('asistent', $n)) $n['asistent'] = $t['asistent'];
        }
        unset($n);
    }

    /** Riadok kontroly servera (Prostredie::kontroly) a tlačidlo pod ňou: [stav, veta, tlačidlo alebo null]. */
    public static function riadokKontroly(): array
    {
        $s = self::stav(); $m = $s['migracia'];
        if ($s['stav'] === 'vratena') return ['upozornenie', 'Príprava je vrátená. Staré novinky sa zatiaľ nedajú upravovať celé.', 'Pripraviť znova'];
        if (Zmena::koncept() && $s['treba']) return ['upozornenie', Zmena::VETA_NAJPRV . ' Potom sa staré stránky pripravia samy.', null];
        if ($s['stav'] !== 'hotova' || $s['schema'] < 2) return ['upozornenie', 'Príprava ešte neprebehla. Spustí sa sama pri ďalšom otvorení správy.', null];
        $ok = 0; $zle = []; $chyb = [];
        foreach ($m['kroky'] ?? [] as $k) { $ok += count($k['ok'] ?? []); $zle = array_merge($zle, $k['zle'] ?? []); $chyb = array_merge($chyb, $k['chybajuce'] ?? []); }
        $D = Zmena::zive();
        $kedy = isset($m['cas']) ? ' (' . Ui::datumCas((int)$m['cas']) . ')' : '';
        $sub = $chyb ? ' Na stránke chýba súbor: ' . implode(', ', array_map(fn($x) => $x['subor'] . ' (' . self::nazov($D, $x['stranka']) . ')', array_slice($chyb, 0, 5))) . '. Fotku alebo PDF bez súboru treba z novinky odstrániť.' : '';
        if (!$zle) return [$chyb ? 'upozornenie' : 'ok', 'Hotovo: ' . $ok . ' z ' . ($ok + count($zle)) . (($ok + count($zle)) === 1 ? ' stránky' : ' stránok') . $kedy . '.' . $sub, null];
        $mena = implode('; ', array_map(fn($x) => 'Novinka ' . self::nazov($D, $x['stranka']) . ' (' . $x['stranka'] . ') – dôvod: ' . mb_substr((string)$x['dovod'], 0, 160), $zle));
        return ['upozornenie', "Hotovo $ok z " . ($ok + count($zle)) . ". Ostala bez zmeny: $mena. Na webe je všetko v poriadku, len starý obsah týchto noviniek zatiaľ nezmeníte. Pošlite túto stránku programátorovi." . $sub, 'Skúsiť znova'];
    }
}

/** Krok novinky-obsah: pôvodný obsah stránky novinky (<div class="content">…</div>) → bloky v oblasti novinka-obsah. */
final class KrokNovinkyObsah implements KrokMigracie
{
    const KOTVA = '<!--/s:hlavicka--><section class="sec novinka-page"><div class="wrap">';
    /** Odpovede asistenta s cenami noviniek (id otázky → id novinky): odpoveď sa skopíruje k novinke (asistent.odpoved). */
    const ASISTENT = ['novinky-kamene' => 'dekoracne-kamene', 'novinky-delap' => 'delap-ohybny-kamenny-obklad'];

    public function id(): string { return 'novinky-obsah'; }

    public function stranky(array $D): array
    {
        return array_values(array_map(fn($n) => $n['stranka'], $D['novinky']['novinky']));
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        $n = Vykreslenie::novinka($D, $p);
        if (!$n) return [null, null, 'novinka v údajoch chýba', []];
        $id = $n['id'];
        $len = fn(array $bl) => array_key_exists('bloky', $n) ? null : function (array &$X) use ($id, $bl): void {
            foreach ($X['novinky']['novinky'] as &$x) if ($x['id'] === $id && !array_key_exists('bloky', $x)) $x['bloky'] = $bl;
            unset($x);
        };
        // súbor chýba: novinka zo správy dostane prázdne bloky (stránku vyrobí ďalšie zverejnenie z novej kostry)
        if ($text === null) return ($n['zdroj'] ?? '') === 'sprava' ? [null, $len([]), null, []] : [null, null, 'stránka na webe chýba', []];
        $t = Pomocne::bezCr($text);
        // 1. stránka už má oblasť: chýbajúce bloky sa doplnia z nej
        if (str_contains($t, '<!--s:novinka-obsah-->')) {
            if (array_key_exists('bloky', $n)) return [null, null, null, ['chybajuce' => self::chybajuce($n['bloky'] ?? [])]];   // správa o chýbajúcich súboroch ostane
            $obl = array_values(array_filter(Vykreslenie::oblasti_v($t), fn($x) => $x[0] === 'novinka-obsah'));
            if (count($obl) !== 1) return [null, null, 'oblasť novinka-obsah nie je na stránke práve raz', []];
            if ($obl[0][1] === '') return [null, $len([]), null, []];
            if (!preg_match('#\A<div class="content">(.*)</div>\z#s', $obl[0][1], $m)) return [null, null, 'neznámy obsah oblasti novinka-obsah: ' . mb_substr($obl[0][1], 0, 80), []];
            [$bl, $e] = Bloky::rozober($m[1], $p, strpos($t, '<!--s:novinka-obsah-->') + 43);
            if ($e === null && Sablona::sablona('novinka-obsah', ['obsah' => Vykreslenie::bloky_html($bl, $p)]) !== $obl[0][1]) $e = 'vykreslenie blokov sa líši od obsahu oblasti';
            return $e !== null ? [null, null, $e, []] : [null, $len($bl), null, ['chybajuce' => self::chybajuce($bl)]];
        }
        $i = strpos($text, self::KOTVA);
        if ($i === false) return [null, null, 'chýba začiatok obsahu novinky (koniec hlavičky a section.novinka-page)', []];
        if (strpos($text, self::KOTVA, $i + 1) !== false) return [null, null, 'začiatok obsahu novinky je na stránke viackrát', []];
        $j = $i + strlen(self::KOTVA);
        if (!preg_match('#\G\r?\n#', $text, $m, 0, $j)) return [null, null, 'za začiatkom obsahu chýba nový riadok: ' . self::kus($text, $j) . " (bajt $j)", []];
        $s = $j + strlen($m[0]);
        // 3. novinka pridaná v správe zo starej kostry (bez pôvodného obsahu): prázdna oblasť pred novinka-doplnok
        if (substr_compare($text, '<!--s:novinka-doplnok-->', $s, 24) === 0)
            return [substr($text, 0, $s) . Vykreslenie::oblast('novinka-obsah', '') . substr($text, $s), $len([]), null, ['nove' => true]];
        // 2. pôvodná novinka: <div class="content">…</div> tesne pred novinka-doplnok
        if (substr_compare($text, '<div class="content">', $s, 21) !== 0) return [null, null, 'neznámy začiatok obsahu: ' . self::kus($text, $s) . " (bajt $s)", []];
        $e = self::koniecDiv($text, $s);
        if ($e === null) return [null, null, "obsah novinky nemá koniec </div> (bajt $s)", []];
        if (substr_compare($text, '<!--s:novinka-doplnok-->', $e, 24) !== 0) return [null, null, 'za obsahom novinky nie je novinka-doplnok: ' . self::kus($text, $e) . " (bajt $e)", []];
        $povodny = substr($text, $s, $e - $s);
        $obsah = Pomocne::bezCr($povodny);
        [$bl, $err] = Bloky::rozober(substr($obsah, 21, -6), $p, $s + 21);
        if ($err !== null) return [null, null, $err, []];
        $v = Sablona::sablona('novinka-obsah', ['obsah' => Vykreslenie::bloky_html($bl, $p)]);
        if ($v !== $obsah) {
            $k = 0; while ($k < min(strlen($v), strlen($obsah)) && $v[$k] === $obsah[$k]) $k++;
            return [null, null, 'vykreslenie blokov sa líši od pôvodného obsahu: ' . self::kus($obsah, $k) . ' (bajt ' . ($s + $k) . ')', []];
        }
        $skryta = !$n['viditelna'];
        // skrytá novinka: obsah sa nevykresľuje (hlavička hovorí, že už nie je v ponuke), oblasť ostane prázdna
        $novy = substr($text, 0, $s) . Vykreslenie::oblast('novinka-obsah', $skryta ? '' : $povodny) . substr($text, $e);
        $zmena = function (array &$X) use ($id, $bl): void {
            foreach ($X['novinky']['novinky'] as &$x) {
                if ($x['id'] !== $id) continue;
                if (!array_key_exists('bloky', $x)) $x['bloky'] = $bl;
                if (is_array($x['seo'] ?? null) && !array_key_exists('rucne', $x['seo'])) $x['seo']['rucne'] = true;   // ručne písané texty pre Google
                if (is_array($x['karta'] ?? null) && !array_key_exists('auto', $x['karta'])) {
                    $a = ($x['karta']['druh'] ?? '') === 'cena' ? Vykreslenie::karta_auto($x) : null;
                    $x['karta']['auto'] = $a !== null && Typografia::txt($a) === Typografia::txt((string)($x['karta']['cena'] ?? ''));
                }
                if (!array_key_exists('asistent', $x) && ($a = self::asistent($id)) !== null) $x['asistent'] = $a;
            }
            unset($x);
        };
        return [$novy, $zmena, null, ['stare' => true, 'skryte' => $skryta, 'porovnaj' => $skryta ? substr($text, 0, $s) . substr($text, $e) : null, 'chybajuce' => self::chybajuce($bl)]];
    }

    private static function kus(string $t, int $i): string
    {
        return mb_substr(mb_convert_encoding(preg_replace('/\s+/', ' ', substr($t, $i, 120)), 'UTF-8', 'UTF-8'), 0, 80);
    }

    /** Koniec prvku <div>, ktorý začína na $s (počítaním hĺbky vnorených div, nie regulárnym výrazom na celý obsah). */
    private static function koniecDiv(string $t, int $s): ?int
    {
        preg_match_all('#<(/?)div\b[^>]*>#', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $s);
        $d = 0;
        foreach ($m as $x) {
            if ($x[1][0] === '') $d++;
            elseif (--$d === 0) return $x[0][1] + strlen($x[0][0]);
            if ($d < 0) return null;
        }
        return null;
    }

    /** Súbory obrázkov a PDF z blokov, ktoré na webe nie sú. */
    private static function chybajuce(array $bl): array
    {
        $c = [];
        $zber = function ($o) use (&$zber, &$c) {
            if (!is_array($o)) return;
            foreach ($o as $k => $v) {
                if (($k === 'src' || $k === 'subor') && is_string($v) && !is_file(Nastavenie::w($v))) $c[] = $v;
                elseif (is_array($v)) $zber($v);
            }
        };
        $zber($bl);
        return array_values(array_unique($c));
    }

    /** Terajšia odpoveď asistenta na otázku o cene novinky (assets/asistent-otazky.json, ak je asistent na webe). */
    private static function asistent(string $id): ?array
    {
        $z = Ulozisko::citajJson(Nastavenie::w('assets/asistent-otazky.json'));
        foreach (is_array($z['otazky'] ?? null) ? $z['otazky'] : [] as $o)
            if (is_array($o) && (self::ASISTENT[$o['id'] ?? ''] ?? null) === $id && is_string($o['a'] ?? null) && !preg_match('/[<>{}\\\\]/', $o['a'])) return ['id' => $o['id'], 'odpoved' => $o['a']];
        return null;
    }
}
