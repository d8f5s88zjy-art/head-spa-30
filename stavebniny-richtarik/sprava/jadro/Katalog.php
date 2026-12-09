<?php
// Katalóg výrobkov v správe (oprava 4, etapa 4a): úpravy existujúcich stránok katalógu v data/katalog.json – vrch stránky
// (názov v menu, nadpis, veta, veľká fotka hore, text na karte, text dlaždice), časti stránky (bloky ako pri novinke,
// navyše Výrobky a Značky po jednom výrobku a jednej karte značky), pás značiek na úvode, veta pod výrobkami a text
// Sortiment. Nové stránky, skrytie a poradie stránok prídu v etape 4b. Texty sa ukladajú hotové (typografia pri uložení,
// Bloky::pole); každá úprava stránky zvýši jej verziu, takže formulár zo staršej obrazovky sa odmietne.
// Miesta na fotky (Miesto): kat:<stránka>:hlava, kat:<stránka>:<blok>, kat:<stránka>:<blok>:<výrobok>,
// kat:<stránka>:<blok>:<značka>-foto a -logo, znacky:pas.
defined('SPRAVA') || exit;

final class Katalog
{
    const VETA_NEPRIPRAVENY = 'Katalóg sa zatiaľ nedá upravovať: príprava starých stránok ešte neprebehla alebo sa nepodarila. Pozrite Viac → Skontrolovať server.';
    const VETA_INA = 'Medzitým túto stránku katalógu niekto zmenil. Otvorte ju znova.';
    const VETA_ROVNAKE = 'Všetko je rovnaké ako na webe, nie je čo zmeniť.';
    /** Druhy častí, ktoré sa dajú na stránke katalógu pridať (Výrobky a Značky po jednom výrobku a jednej karte). */
    const NOVE = ['vyrobky', 'cennik', 'text', 'fotky', 'nadpis', 'zoznam', 'pdf', 'znacky'];
    const NAZVY = Bloky::NAZVY + ['znacky' => 'Značky', 'loga' => 'Logá'];
    const ZNACIEK = 60, NA_PASE = 60;

    public static function je(array $D): bool { return Vykreslenie::katalog($D) !== null; }

    /** Stránky katalógu v poradí stromu: [[stránka, hĺbka 1 až 3], …] (aj skryté a nepripravené). */
    public static function strom(array $D): array
    {
        $K = Vykreslenie::katalog($D);
        if (!$K) return [];
        $deti = [];
        foreach ($K['stranky'] as $s) $deti[(string)($s['rodic'] ?? '')][] = $s;
        $von = [];
        $prejdi = function (string $r, int $h) use (&$prejdi, &$von, $deti): void {
            if ($h > 4) return;
            foreach ($deti[$r] ?? [] as $s) { $von[] = [$s, $h]; $prejdi((string)$s['id'], $h + 1); }
        };
        $prejdi('', 1);
        return $von;
    }

    /** Stránky katalógu na výber (odkaz akcie, kategória novinky, stránka karty značky): cesta => [názov, hĺbka, skrytá],
     *  v poradí stromu; pred prípravou vlny 6 názvy z konštánt (len stránky katalógu, ktoré tam sú). Skrytá stránka je
     *  v zozname tiež (so značkou): odkaz na ňu sa na webe nekreslí, ale uložením akcie či novinky sa nestratí a po
     *  zobrazení stránky je zas na webe. */
    public static function moznosti(array $D): array
    {
        $von = [];
        $sk = Vykreslenie::kat_skryte($D);
        foreach (self::strom($D) as [$s, $h]) $von[$s['cesta']] = [self::nazov($s), $h, isset($sk[$s['cesta']])];
        if (!$von) foreach (Nastavenie::konstanty()['nazvy'] ?? [] as $p => $n) $von[$p] = [$n, substr_count($p, '/'), false];
        return $von;
    }

    /** Názov stránky na výber v zozname (skrytá so značkou). */
    public static function nazovVyberu(array $m): string
    {
        return Bloky::bezTucneho((string)$m[0]) . (!empty($m[2]) ? ' (skrytá)' : '');
    }

    public static function nazov(array $s): string
    {
        return (string)(($s['nadpis'] ?? '') !== '' ? $s['nadpis'] : $s['menu']);
    }

    public static function index(array $D, $id): ?int
    {
        if (!is_string($id) || !preg_match('/\Ak[0-9]{2,4}\z/', $id)) return null;
        foreach (Vykreslenie::katalog($D)['stranky'] ?? [] as $i => $s) if (($s['id'] ?? null) === $id) return $i;
        return null;
    }

    /** Pripravená stránka na úpravu: [index, stránka, chyba]. Kontrola verzie stránky ($verzia, ak nie je null). */
    public static function naUpravu(array $D, $id, $verzia = null): array
    {
        if (!self::je($D)) return [null, null, self::VETA_NEPRIPRAVENY];
        $i = self::index($D, $id);
        if ($i === null) return [null, null, 'Táto stránka katalógu neexistuje.'];
        $s = $D['katalog']['stranky'][$i];
        if (!is_array($s['bloky'] ?? null)) return [null, null, 'Táto stránka katalógu sa zatiaľ nedá upravovať: pri príprave ostala bez zmeny. Pozrite Viac → Skontrolovať server.'];
        if ($verzia !== null && (!is_scalar($verzia) || (int)$verzia !== (int)($s['verzia'] ?? 0))) return [null, null, self::VETA_INA];
        return [$i, $s, null];
    }

    private static function uloz(array $D, int $i, array $s): array
    {
        $s['verzia'] = (int)($s['verzia'] ?? 0) + 1;
        $D['katalog']['stranky'][$i] = $s;
        return $D;
    }

    /** Blok stránky podľa id: [index bloku, blok] alebo [null, null]. */
    public static function blok(array $s, $bid): array
    {
        $j = is_string($bid) ? Obsah::indexBloku($s, $bid) : null;
        return $j === null ? [null, null] : [$j, $s['bloky'][$j]];
    }

    /** Položka (výrobok v…, karta značky z…) v bloku: index alebo null. */
    public static function polozka(array $b, $id): ?int
    {
        if (!is_string($id) || !preg_match('/\A[vz][a-f0-9]{6}\z/', $id)) return null;
        foreach ($b['polozky'] ?? [] as $k => $x) if (is_array($x) && ($x['id'] ?? null) === $id) return $k;
        return null;
    }

    /** Všetky id výrobkov a kariet značiek v katalógu (nové id je iné ako všetky). */
    private static function idPoloziek(array $D): array
    {
        $von = [];
        foreach (Vykreslenie::katalog($D)['stranky'] ?? [] as $s) foreach ($s['bloky'] ?? [] as $b) foreach ((array)($b['polozky'] ?? []) as $x) if (is_array($x) && isset($x['id'])) $von[] = $x['id'];
        return $von;
    }

    // ---------- vrch stránky ----------
    /** Vrch stránky: názov v menu, nadpis, veta, veľká fotka hore, text na karte (podstránka), text dlaždice (kategória).
     *  Vráti [$D, chyba, varovania]. */
    public static function hlava(array $D, $id, array $post, array $files): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $post['verzia'] ?? -1);
        if ($e) return [$D, $e, []];
        $n = $s;
        [$n['menu'], $e] = Bloky::pole($post['menu'] ?? '', (string)$s['menu'], '„Názov v menu“', 2, 60); if ($e) return [$D, $e, []];
        if (preg_match('/\*\*/', $n['menu'])) return [$D, 'Názov v menu nemôže byť tučný.', []];
        [$n['nadpis'], $e] = Bloky::pole($post['nadpis'] ?? '', (string)($s['nadpis'] ?? ''), '„Nadpis“', 2, 150); if ($e) return [$D, $e, []];
        [$lede, $e] = Bloky::pole($post['lede'] ?? '', (string)($s['lede'] ?? ''), '„Veta pod nadpisom“', 0, 300); if ($e) return [$D, $e, []];
        $n['lede'] = $lede === '' && ($s['lede'] ?? null) === null ? null : $lede;
        if (($s['rodic'] ?? null) !== null) {
            [$karta, $e] = Bloky::pole($post['karta'] ?? '', (string)($s['karta'] ?? ''), '„Text na karte“', 0, 300); if ($e) return [$D, $e, []];
            if ($karta !== '' || array_key_exists('karta', $s)) $n['karta'] = $karta;
        }
        if (is_array($s['dlazdica'] ?? null)) {
            [$n['dlazdica']['popis'], $e] = Bloky::pole($post['dl_popis'] ?? '', (string)($s['dlazdica']['popis'] ?? ''), '„Text na dlaždici“', 2, 300); if ($e) return [$D, $e, []];
            [$n['dlazdica']['znacky'], $e] = Bloky::pole($post['dl_znacky'] ?? '', (string)($s['dlazdica']['znacky'] ?? ''), '„Značky na dlaždici“', 0, 200); if ($e) return [$D, $e, []];
        }
        // veľká fotka hore: nová z telefónu alebo počítača, pripravená, bez fotky, alebo ponechať
        $K = Nastavenie::konstanty();
        [$nove, $e, $var] = Nahravky::fotky($post, $files, 'kat_foto', "kat:$id:hlava", 'hlavicka', Bloky::bezTucneho($n['nadpis']));
        if ($e) return [$D, $e, []];
        $vyber = is_string($post['hlavicka'] ?? null) ? $post['hlavicka'] : 'ponechat';
        if ($nove) $n['foto'] = Subory::naHlavicku($nove[0], Bloky::bezTucneho($n['nadpis']));
        elseif ($vyber === 'bez') $n['foto'] = null;
        elseif (isset($K['hlavicky'][$vyber])) $n['foto'] = $vyber;
        if (Pomocne::rovnake($n, $s)) return [$D, self::VETA_ROVNAKE, []];
        return [self::uloz($D, $i, $n), null, $var];
    }

    // ---------- časti stránky ----------
    /** Uloží časť stránky z obrazovky časti (nadpis, text, zoznam, cenník, fotky, PDF, tabuľka). Výrobky a Značky sa
     *  upravujú po jednom (vyrobok, znacka). Vráti [$D, chyba, blok (aj pri chybe), id bloku]. */
    public static function ulozBlok(array $D, $id, string $bid, array $post, array $files): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $post['verzia'] ?? -1);
        if ($e) return [$D, $e, null, $bid];
        if ($bid === 'nova') {
            $typ = (string)($post['typ'] ?? '');
            if (!in_array($typ, array_diff(self::NOVE, ['vyrobky', 'znacky']), true)) return [$D, 'Tento druh obsahu sa tu nedá pridať.', null, $bid];
            if (count($s['bloky']) >= Bloky::BLOKOV) return [$D, 'Stránka môže mať najviac ' . Bloky::BLOKOV . ' častí.', null, $bid];
            $j = null; $stary = ['typ' => $typ];
        } else {
            [$j, $stary] = self::blok($s, $bid);
            if ($j === null) return [$D, 'Táto časť stránky už neexistuje. Otvorte stránku znova.', null, $bid];
            if (in_array($stary['typ'] ?? '', ['vyrobky', 'znacky'], true)) return [$D, 'Túto časť upravíte po jednej položke.', null, $bid];
        }
        if (($stary['typ'] ?? '') === 'loga') {
            // rad lôg zo starého webu (aj leták Schiedel): popis každého obrázka a Odstrániť; nové obrázky idú do časti Fotky
            $f = is_array($post['f'] ?? null) ? $post['f'] : [];
            $nove = [];
            foreach ($stary['fotky'] as $k => $fo) {
                $x = is_array($f["r$k"] ?? null) ? $f["r$k"] : [];
                if (!empty($x['zmazat'])) continue;
                if (array_key_exists('popis', $x)) {
                    [$alt, $e] = Bloky::pole($x['popis'], (string)($fo['alt'] ?? ''), 'Popis obrázka', 0, Bloky::POLOZKA);
                    if ($e) return [$D, $e, null, $bid];
                    $fo['alt'] = $alt;
                }
                $nove[] = $fo;
            }
            if (!$nove) return [$D, 'Tu musí ostať aspoň jeden obrázok. Ak túto časť na stránke nechcete, ťuknite Odstrániť celú časť.', null, $bid];
            $nb = ['id' => $stary['id'], 'typ' => 'loga', 'fotky' => $nove];
            if (Pomocne::rovnake($nb, $stary)) return [$D, self::VETA_ROVNAKE, $nb, $bid];
            $s['bloky'][$j] = $nb;
            return [self::uloz($D, $i, $s), null, $nb, $bid];
        }
        [$nb, $e] = Bloky::zFormulara($stary, $post, $files, Bloky::bezTucneho(self::nazov($s)), false, "kat:$id:$bid");
        if ($e) return [$D, $e, $nb, $bid];
        $nb = ['id' => $j === null ? Bloky::noveId(array_column($s['bloky'], 'id')) : $stary['id']] + $nb;
        if (Pomocne::rovnake($nb, $stary)) return [$D, self::VETA_ROVNAKE, $nb, $bid];
        if ($j === null) $s['bloky'][] = $nb; else $s['bloky'][$j] = $nb;
        return [self::uloz($D, $i, $s), null, $nb, $nb['id']];
    }

    /** Odstráni celú časť stránky. Vráti [$D, chyba]. */
    public static function zmazBlok(array $D, $id, $bid, $verzia): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $verzia);
        if ($e) return [$D, $e];
        [$j] = self::blok($s, $bid);
        if ($j === null) return [$D, 'Táto časť stránky už neexistuje. Otvorte stránku znova.'];
        array_splice($s['bloky'], $j, 1);
        return [self::uloz($D, $i, $s), null];
    }

    /** Posunie časť stránky ($smer -1 vyššie, +1 nižšie) alebo položku v nej ($pid: výrobok alebo karta značky). */
    public static function posun(array $D, $id, $bid, ?string $pid, int $smer, $verzia): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $verzia);
        if ($e) return [$D, $e];
        [$j, $b] = self::blok($s, $bid);
        if ($j === null) return [$D, 'Táto časť stránky už neexistuje. Otvorte stránku znova.'];
        if ($pid === null) { $zoz = $s['bloky']; $k = $j; } else { $zoz = $b['polozky'] ?? []; $k = self::polozka($b, $pid); if ($k === null) return [$D, 'Táto položka už neexistuje. Otvorte stránku znova.']; }
        $c = $k + $smer;
        if ($c < 0 || $c >= count($zoz)) return [$D, null];
        $x = array_splice($zoz, $k, 1)[0];
        array_splice($zoz, $c, 0, [$x]);
        if ($pid === null) $s['bloky'] = $zoz; else $s['bloky'][$j]['polozky'] = $zoz;
        return [self::uloz($D, $i, $s), null];
    }

    /** Odstráni výrobok alebo kartu značky; posledná položka odstráni celú časť. Vráti [$D, chyba, veta]. */
    public static function zmazPolozku(array $D, $id, $bid, $pid, $verzia): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $verzia);
        if ($e) return [$D, $e, null];
        [$j, $b] = self::blok($s, $bid);
        $k = $j === null ? null : self::polozka($b, $pid);
        if ($k === null) return [$D, 'Táto položka už neexistuje. Otvorte stránku znova.', null];
        $vyrobok = ($b['typ'] ?? '') === 'vyrobky';
        array_splice($s['bloky'][$j]['polozky'], $k, 1);
        if (!$s['bloky'][$j]['polozky']) { array_splice($s['bloky'], $j, 1); return [self::uloz($D, $i, $s), null, ($vyrobok ? 'Výrobok' : 'Karta značky') . ' bol posledný v tejto časti, odstránená je celá časť.']; }
        return [self::uloz($D, $i, $s), null, ($vyrobok ? 'Výrobok je odstránený.' : 'Karta značky je odstránená.')];
    }

    // ---------- výrobok ----------
    /** Uloží jeden výrobok ($vid 'nova' = nový na koniec časti; $bid 'nova' = nová časť Výrobky s týmto výrobkom).
     *  Polia ako na obrazovke časti Výrobky (Bloky::zFormulara, kľúč r0 alebo n0); nové fotky (kf, viac naraz, účel
     *  vyrobok) a nové PDF (kpdf) sa pridajú na koniec. Vráti [$D, chyba, id výrobku]. */
    public static function vyrobok(array $D, $id, string $bid, string $vid, array $post, array $files): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $post['verzia'] ?? -1);
        if ($e) return [$D, $e, null];
        if ($bid === 'nova') {
            if (count($s['bloky']) >= Bloky::BLOKOV) return [$D, 'Stránka môže mať najviac ' . Bloky::BLOKOV . ' častí.', null];
            $j = null; $b = ['typ' => 'vyrobky', 'styl' => 'prods', 'polozky' => []];
        } else {
            [$j, $b] = self::blok($s, $bid);
            if ($j === null || ($b['typ'] ?? '') !== 'vyrobky') return [$D, 'Táto časť stránky už neexistuje. Otvorte stránku znova.', null];
        }
        if ($vid === 'nova') {
            if (count($b['polozky']) >= Bloky::RIADKOV) return [$D, 'Časť môže mať najviac ' . Bloky::RIADKOV . ' výrobkov.', null];
            $k = null; $stary = null; $kl = 'n0';
        } else {
            $k = self::polozka($b, $vid);
            if ($k === null) return [$D, 'Tento výrobok už neexistuje. Otvorte stránku znova.', null];
            $stary = $b['polozky'][$k]; $kl = 'r0';
        }
        $v = is_array($post['v'][$kl] ?? null) ? $post['v'][$kl] : [];
        unset($v['zmazat']);
        $nazovNovy = Kontrola::text($v['nazov'] ?? '', 200);
        if ($stary === null && $nazovNovy === '') return [$D, 'Napíšte názov výrobku.', null];
        // jeden výrobok ako časť s jedinou položkou: polia, texty a fotky skontroluje Bloky ako pri časti Výrobky
        $f = ['typ' => 'vyrobky', 'styl' => $b['styl'] ?? 'prods', 'polozky' => $stary !== null ? [$stary] : []];
        $p2 = ['poradie' => [$kl], 'v' => [$kl => $v]];
        [$nb, $e] = Bloky::zFormulara($f, $p2, [], Bloky::bezTucneho(self::nazov($s)), false, "kat:$id:$bid:$vid");
        if ($e) return [$D, preg_replace('/^Výrobok 1: /u', '', $e), null];
        $it = $nb['polozky'][0] ?? null;
        if ($it === null) return [$D, 'Napíšte názov výrobku.', null];
        if ($stary === null && ($b['polozky'][0]['nadpis'] ?? null) !== null) $it['nadpis'] = $b['polozky'][0]['nadpis'];
        $meno = Bloky::bezTucneho((string)($it['nazov'] ?? self::nazov($s)));
        // nové fotky (viac naraz) a nové PDF
        $volne = Bloky::FOTIEK - count($it['fotky']);
        [$fotky, $e, $var] = Nahravky::fotky($post, $files, 'kf', "kat:$id:$bid:$vid", 'vyrobok', $meno, max(1, $volne));
        if ($e) return [$D, $e, null];
        if (count($fotky) > $volne) return [$D, 'Výrobok môže mať najviac ' . Bloky::FOTIEK . ' fotiek.', null];
        foreach ($fotky as $o) $it['fotky'][] = Bloky::fotkaBloku($o, $meno);
        [$pt, $e] = Bloky::pole($post['kpdf_text'] ?? '', null, 'Text odkazu na PDF', 0, Bloky::POLOZKA, true);
        if ($e) return [$D, $e, null];
        [$pdf, $e] = Nahravky::pdf($post, $files, 'kpdf', "kat:$id:$bid:$vid", $pt !== '' ? Bloky::bezTucneho($pt) : $meno);
        if ($e) return [$D, $e, null];
        if ($pdf !== null) {
            if (count($it['pdf']) >= Bloky::ODKAZOV) return [$D, 'Výrobok môže mať najviac ' . Bloky::ODKAZOV . ' odkazov na PDF.', null];
            $dat = $pdf['datum'] ? Kontrola::datum($pdf['datum']) : null;
            $it['pdf'][] = ['subor' => $pdf['subor'], 'text' => $pt !== '' ? $pt : Typografia::txt("$meno (PDF" . ($dat ? ", $dat" : '') . ')')];
        }
        // výrobok s dlaždicou (bez fotky): s prvou fotkou je z neho obyčajná karta výrobku
        if (($it['druh'] ?? '') === 'dlazdica' && $it['fotky']) { $it['druh'] = 'karta'; unset($it['pozadie'], $it['logo']); }
        $it = ['id' => $stary['id'] ?? Bloky::noveIdPolozky('v', self::idPoloziek($D))] + $it;
        if ($stary !== null && Pomocne::rovnake($it, $stary)) return [$D, self::VETA_ROVNAKE, null];
        if ($k === null) $b['polozky'][] = $it; else $b['polozky'][$k] = $it;
        if ($j === null) $s['bloky'][] = ['id' => Bloky::noveId(array_column($s['bloky'], 'id'))] + $b; else $s['bloky'][$j] = $b;
        Bloky::$upozornenia = array_merge(Bloky::$upozornenia, $var);
        return [self::uloz($D, $i, $s), null, $it['id']];
    }

    // ---------- karta značky ----------
    /** Uloží kartu značky: názov, krátky popis, čo predávajú, fotka a logo (nové z telefónu alebo počítača, odstrániť),
     *  stránka značky v katalógu a web výrobcu. Vráti [$D, chyba, id karty]. */
    public static function znacka(array $D, $id, string $bid, string $zid, array $post, array $files): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $post['verzia'] ?? -1);
        if ($e) return [$D, $e, null];
        if ($bid === 'nova') {
            if (count($s['bloky']) >= Bloky::BLOKOV) return [$D, 'Stránka môže mať najviac ' . Bloky::BLOKOV . ' častí.', null];
            $j = null; $b = ['typ' => 'znacky', 'polozky' => []];
        } else {
            [$j, $b] = self::blok($s, $bid);
            if ($j === null || ($b['typ'] ?? '') !== 'znacky') return [$D, 'Táto časť stránky už neexistuje. Otvorte stránku znova.', null];
        }
        if ($zid === 'nova') {
            if (count($b['polozky']) >= self::ZNACIEK) return [$D, 'Časť môže mať najviac ' . self::ZNACIEK . ' kariet značiek.', null];
            $k = null; $st = ['nazov' => null, 'popis' => null, 'sortiment' => null, 'foto' => null, 'logo' => null, 'stranka' => null, 'web' => null];
        } else {
            $k = self::polozka($b, $zid);
            if ($k === null || !str_starts_with($zid, 'z')) return [$D, 'Táto karta značky už neexistuje. Otvorte stránku znova.', null];
            $st = $b['polozky'][$k];
        }
        $L = Bloky::limity('katalog');
        $z = $st;
        [$z['nazov'], $e] = Bloky::pole($post['nazov'] ?? '', $st['nazov'], '„Názov značky“', 1, Bloky::NADPIS, true); if ($e) return [$D, $e, null];
        [$popis, $e] = Bloky::pole($post['popis'] ?? '', $st['popis'], '„Krátky popis“', 0, $L['znacka_popis'], true); if ($e) return [$D, $e, null];
        $z['popis'] = $popis === '' ? null : $popis;
        [$z['sortiment'], $e] = Bloky::pole($post['sortiment'] ?? '', $st['sortiment'], '„Čo predávame“', 2, $L['sortiment'], true); if ($e) return [$D, $e, null];
        // stránka značky: len stránka katalógu zo zoznamu (nie stránka, na ktorej karta je)
        $str = is_string($post['stranka'] ?? null) ? $post['stranka'] : '';
        if ($str !== '' && (!isset(self::moznosti($D)[$str]) || $str === $s['cesta'])) return [$D, 'Vyberte stránku značky zo zoznamu.', null];
        $z['stranka'] = $str !== '' ? $str : (($st['stranka'] ?? null) !== null && !isset(self::moznosti($D)[$st['stranka']]) && ($post['stranka'] ?? null) === null ? $st['stranka'] : null);
        $web = trim(Kontrola::text($post['web'] ?? '', 320));
        if ($web !== '' && $web !== ($st['web'] ?? null)) {   // nezmenená adresa zo starého webu ostane, ako je
            if (!preg_match('#\Ahttps?://#i', $web)) $web = 'https://' . $web;
            if (!Bloky::jeUrl($web) || preg_match('#\Ahttps?://[^/]*[^a-z0-9./-]#i', $web)) return [$D, 'Web výrobcu napíšte celou adresou, napríklad https://www.ytong.sk.', null];
        }
        $z['web'] = $web !== '' ? $web : null;
        // fotka a logo: nové nahradí staré, Odstrániť ich zruší
        $meno = Bloky::bezTucneho($z['nazov']);
        foreach (['foto' => ['zf', 'vyrobok', $meno], 'logo' => ['zl', 'logo', 'Logo ' . $meno]] as $kde => [$pole, $ucel, $pp]) {
            [$nove, $e] = Nahravky::fotky($post, $files, $pole, "kat:$id:$bid:" . ($zid === 'nova' ? 'nova' : $zid) . "-$kde", $ucel, $pp);
            if ($e) return [$D, $e, null];
            if ($nove) $z[$kde] = Bloky::fotkaBloku($nove[0], $pp);
            elseif (!empty($post[$kde . '_zmazat'])) $z[$kde] = null;
        }
        unset($z['bez']);   // bez fotky aj loga je karta len s textom (vykreslenie to vie samo)
        $z = ['id' => $st['id'] ?? Bloky::noveIdPolozky('z', self::idPoloziek($D))] + $z;
        if ($k !== null && Pomocne::rovnake($z, $st)) return [$D, self::VETA_ROVNAKE, null];
        if ($k === null) $b['polozky'][] = $z; else $b['polozky'][$k] = $z;
        if ($j === null) $s['bloky'][] = ['id' => Bloky::noveId(array_column($s['bloky'], 'id'))] + $b; else $s['bloky'][$j] = $b;
        return [self::uloz($D, $i, $s), null, $z['id']];
    }

    /** Karty značiek s logom zo všetkých stránok katalógu (na výber do pásu na úvode): z => [názov, logo]. */
    public static function kartySLogom(array $D): array
    {
        $von = [];
        foreach (self::strom($D) as [$s]) foreach ($s['bloky'] ?? [] as $b) if (($b['typ'] ?? '') === 'znacky')
            foreach ($b['polozky'] as $z) if (is_array($z['logo'] ?? null) && !isset($von[$z['id']])) $von[$z['id']] = [Bloky::bezTucneho((string)$z['nazov']), $z['logo']];
        return $von;
    }

    // ---------- pás značiek na úvode ----------
    /** Pás značiek: poradie (poradie[] = r<číslo>), Odstrániť (zmazat[r<číslo>]), pridať značku z kariet (pridat_z) alebo
     *  nové logo z telefónu alebo počítača (pas_logo s názvom pas_nazov). Vráti [$D, chyba, varovania]. */
    public static function pas(array $D, array $post, array $files): array
    {
        if (!self::je($D) || !is_array($D['katalog']['uvod']['znacky_pas'] ?? null)) return [$D, self::VETA_NEPRIPRAVENY, []];
        $stare = $D['katalog']['uvod']['znacky_pas'];
        $nove = []; $videne = [];
        foreach ((array)($post['poradie'] ?? []) as $kl) {
            if (!is_string($kl) || !preg_match('/\Ar(\d{1,3})\z/', $kl, $m) || !isset($stare[(int)$m[1]]) || isset($videne[$kl])) continue;
            $videne[$kl] = 1;
            if (empty($post['zmazat'][$kl])) $nove[] = $stare[(int)$m[1]];
        }
        foreach ($stare as $x => $p) if (!isset($videne["r$x"])) $nove[] = $p;   // riadok, ktorý formulár neposlal, ostane
        $zid = is_string($post['pridat_z'] ?? null) ? $post['pridat_z'] : '';
        if ($zid !== '') {
            $karty = self::kartySLogom($D);
            if (!isset($karty[$zid])) return [$D, 'Vyberte značku zo zoznamu.', []];
            [$nz, $l] = $karty[$zid];
            $nove[] = ['z' => $zid, 'nazov' => $nz, 'logo' => ($l['zdroj'] ?? '') === 'sprava' ? $l : ['src' => $l['src'], 'w' => (int)($l['w'] ?? 160), 'h' => (int)($l['h'] ?? 60)]];
        }
        [$logo, $e, $var] = Nahravky::fotky($post, $files, 'pas_logo', 'znacky:pas', 'logo', 'Logo značky');
        if ($e) return [$D, $e, []];
        if ($logo) {
            $nz = Kontrola::text($post['pas_nazov'] ?? '', 200);
            if ($e = Kontrola::chybaTextu($nz, '„Názov značky“', 1, 80)) return [$D, $e, []];
            $nove[] = ['z' => null, 'nazov' => Typografia::txt($nz), 'logo' => Bloky::fotkaBloku($logo[0], 'Logo ' . $nz)];
        }
        if (count($nove) > self::NA_PASE) return [$D, 'V páse môže byť najviac ' . self::NA_PASE . ' značiek.', []];
        if (!$nove) return [$D, 'V páse musí ostať aspoň jedna značka.', []];
        if (Pomocne::rovnake($nove, $stare)) return [$D, self::VETA_ROVNAKE, []];
        $D['katalog']['uvod']['znacky_pas'] = $nove;
        return [$D, null, $var];
    }

    // ---------- veta pod výrobkami, Sortiment, päta ----------
    public static function texty(array $D, array $post): array
    {
        if (!self::je($D)) return [$D, self::VETA_NEPRIPRAVENY];
        $K = $D['katalog'];
        [$cta, $e] = Bloky::pole($post['cta_veta'] ?? '', (string)($K['cta_veta'] ?? ''), '„Veta pod výrobkami“', 10, 300); if ($e) return [$D, $e];
        [$sort, $e] = Bloky::pole($post['sortiment'] ?? '', (string)($K['uvod']['sortiment'] ?? ''), '„Text pod dlaždicami katalógu“', 0, 2000); if ($e) return [$D, $e];
        $pata = is_scalar($post['pata'] ?? null) ? (int)$post['pata'] : (int)$K['pata'];
        if ($pata < 3 || $pata > 15) return [$D, 'V päte môže byť 3 až 15 kategórií.'];
        $X = $D;
        $X['katalog']['cta_veta'] = $cta; $X['katalog']['pata'] = $pata;
        if ($sort !== '' || array_key_exists('sortiment', $K['uvod'] ?? [])) $X['katalog']['uvod']['sortiment'] = $sort;
        if (Pomocne::rovnake($X, $D)) return [$D, self::VETA_ROVNAKE];
        return [$X, null];
    }

    // ---------- štruktúra katalógu (etapa 4b): nová stránka, skryť a zobraziť, poradie, odstrániť ----------
    // Adresa stránky sa nikdy nemení (D10): nová stránka dostane katalog/<priečinok rodiča>/<slug>.html a tam ostane;
    // presunúť pod inú stránku sa nedá. Skrytá stránka ostáva na svojej adrese (noindex a veta Vykreslenie::KAT_SKRYTA),
    // z menu, odkazov, mapy webu a hľadania zmizne aj s celým podstromom.
    const HLBKA = 3;
    const STRANOK = 200;

    /** Hĺbka stránky v strome (kategória 1). */
    public static function hlbka(array $D, array $s): int
    {
        return count(Vykreslenie::kat_rad($D, $s));
    }

    /** Deti stránky s id $id (null = kategórie) v poradí údajov, aj skryté. */
    public static function deti(array $D, ?string $id): array
    {
        return array_values(array_filter(Vykreslenie::katalog($D)['stranky'] ?? [], fn($x) => ($x['rodic'] ?? null) === $id));
    }

    /** Počet všetkých stránok pod stránkou (celý podstrom). */
    public static function podstrom(array $D, string $id): int
    {
        $n = 0;
        foreach (self::deti($D, $id) as $x) $n += 1 + self::podstrom($D, (string)$x['id']);
        return $n;
    }

    /** Prvý skrytý predok stránky (ten treba zobraziť skôr), alebo null. */
    public static function skrytyPredok(array $D, array $s): ?array
    {
        foreach (array_slice(Vykreslenie::kat_rad($D, $s), 0, -1) as $x) if (($x['viditelna'] ?? true) === false) return $x;
        return null;
    }

    /** Id novej stránky: k + číslo o jedno väčšie ako najväčšie doteraz – v rozpracovanej zmene, na webe aj v každej
     *  zálohe v Zmenách. Id odstránenej stránky sa tak nikdy nepoužije znova: Vrátiť staršieho zverejnenia spozná stránky
     *  podľa id, a keby nová stránka dostala id odstránenej, vrátenie by ju vzalo za tú odstránenú a zmazalo by ju z webu. */
    private static function noveIdStranky(array $D): string
    {
        $max = 0;
        foreach (Vykreslenie::katalog($D)['stranky'] ?? [] as $x) if (preg_match('/\Ak([0-9]{2,4})\z/', (string)($x['id'] ?? ''), $m)) $max = max($max, (int)$m[1]);
        // id stránok v súbore katalógu (bloky majú 6 šestnástkových znakov, výrobky v…, karty značiek z…: k + číslice je len stránka)
        $subory = [Nastavenie::d('data/katalog.json')];
        foreach (Zmena::zalohy() as $z) if (($f = Zmena::suborZalohy((string)($z['id'] ?? ''), 'd:data/katalog.json')) !== null) $subory[] = $f;
        foreach ($subory as $f) if (is_file($f) && preg_match_all('/"id":\s*"k([0-9]{2,4})"/', (string)file_get_contents($f), $m)) foreach ($m[1] as $c) $max = max($max, (int)$c);
        return sprintf('k%02d', $max + 1);
    }

    /** Adresa novej stránky: katalog/<priečinok rodiča>/<slug z názvu>.html. Slug je jedinečný v priečinku – medzi
     *  stránkami katalógu aj medzi súbormi a priečinkami na webe (index a stránka s rovnakým menom priečinka nie). */
    public static function novaCesta(array $D, ?array $rodic, string $nazov): string
    {
        $dir = $rodic === null ? 'katalog' : substr((string)$rodic['cesta'], 0, -5);
        $zaklad = Kontrola::slug(Bloky::bezTucneho($nazov), 50);
        if ($zaklad === 'akcia' && !preg_match('/akci/u', mb_strtolower($nazov))) $zaklad = 'stranka';   // slug bez písmen
        $cesty = array_flip(array_column(Vykreslenie::katalog($D)['stranky'] ?? [], 'cesta'));
        for ($i = 1; $i < 100; $i++) {
            $slug = $i === 1 ? $zaklad : substr($zaklad, 0, 46) . '-' . $i;
            $c = "$dir/$slug.html";
            if ($slug === 'index' || isset($cesty[$c]) || file_exists(Nastavenie::w($c)) || file_exists(Nastavenie::w("$dir/$slug"))) continue;
            return $c;
        }
        return "$dir/" . substr($zaklad, 0, 40) . '-' . bin2hex(random_bytes(3)) . '.html';
    }

    /** Názov a popis pre Google novej stránky (texty.stranky; majiteľ ich zmení v Ako stránku ukáže Google): názov
     *  z nadpisu, ak sa zmestí do 60 znakov s príponou, inak z názvu v menu; popis zložený z viet ako pri stránke katalógu. */
    public static function googleNovej(string $nadpis, string $menu, bool $kategoria, string $veta): array
    {
        $max = 60 - mb_strlen(Seo::pripona());
        $t = Bloky::bezTucneho($nadpis);
        if (mb_strlen($t) > $max) $t = Bloky::bezTucneho($menu);
        if (mb_strlen($t) > $max) $t = rtrim(preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, $max + 1)), ' –-,');
        $popis = Seo::popis(Bloky::bezTucneho($nadpis), $kategoria ? 'kategoria' : 'znacka', Bloky::bezTucneho($veta));
        return ['titulok' => Typografia::txt($t), 'popis' => Typografia::txt($popis)];
    }

    /** Nová stránka katalógu (sprievodca, krok 2): kam patrí (rodic: '' = nová kategória, inak id stránky najviac
     *  v druhej úrovni), názov v menu, nadpis (2 až 7 slov, najviac 45 znakov, iný ako na ostatných stránkach katalógu),
     *  veta pod nadpisom, text na karte (podstránka) alebo na dlaždici (kategória), veľká fotka hore (z telefónu alebo
     *  počítača, pripravená alebo bez). Stránka sa pridá na koniec medzi súrodencov s prázdnym obsahom; vráti [$D, chyba,
     *  id novej stránky, varovania]. */
    public static function novaStranka(array $D, array $post, array $files): array
    {
        $K = Vykreslenie::katalog($D);
        if (!$K) return [$D, self::VETA_NEPRIPRAVENY, null, []];
        if (count($K['stranky']) >= self::STRANOK) return [$D, 'Katalóg môže mať najviac ' . self::STRANOK . ' stránok.', null, []];
        $rid = $post['rodic'] ?? '';
        if (!is_string($rid)) return [$D, 'Vyberte, kam stránka patrí, zo zoznamu.', null, []];
        $rodic = null;
        if ($rid !== '') {
            [, $rodic, $e] = self::naUpravu($D, $rid);
            if ($e) return [$D, 'Vyberte, kam stránka patrí, zo zoznamu.', null, []];
            if (self::hlbka($D, $rodic) >= self::HLBKA) return [$D, 'Pod túto stránku sa ďalšia stránka pridať nedá (katalóg má najviac ' . self::HLBKA . ' úrovne).', null, []];
            $x = ($rodic['viditelna'] ?? true) === false ? $rodic : self::skrytyPredok($D, $rodic);
            if ($x !== null) return [$D, 'Stránka „' . Bloky::bezTucneho((string)$x['menu']) . '“ je skrytá. Najprv ju zobrazte, potom pod ňu pridajte novú stránku.', null, []];
        }
        [$menu, $e] = Bloky::pole($post['menu'] ?? '', null, '„Názov v menu“', 2, 60); if ($e) return [$D, $e, null, []];
        if (preg_match('/\*\*/', $menu)) return [$D, 'Názov v menu nemôže byť tučný.', null, []];
        $nadpisPole = is_string($post['nadpis'] ?? null) && trim($post['nadpis']) !== '' ? $post['nadpis'] : '';
        [$nadpis, $e] = Bloky::pole($nadpisPole, null, '„Nadpis“', 2, 45); if ($e) return [$D, $e, null, []];
        $hn = Bloky::bezTucneho($nadpis);
        $slov = Seo::slova($hn);
        if ($slov < 2 || $slov > 7) return [$D, 'Nadpis musí mať 2 až 7 slov, teraz má ' . $slov . '. Napríklad: ' . Bloky::bezTucneho($menu) . ' – strešné krytiny.', null, []];
        $rovnake = fn(string $a, string $b) => mb_strtolower(Bloky::bezTucneho($a)) === mb_strtolower(Bloky::bezTucneho($b));
        foreach ($K['stranky'] as $x) {
            if (($x['rodic'] ?? null) === ($rodic['id'] ?? null) && $rovnake((string)$x['menu'], $menu)) return [$D, 'Stránka „' . Bloky::bezTucneho((string)$x['menu']) . '“ tu už je s tým istým názvom v menu. Napíšte iný názov.', null, []];
            if ($rovnake(self::nazov($x), $nadpis)) return [$D, 'Stránka „' . Bloky::bezTucneho((string)$x['menu']) . '“ už má ten istý nadpis. Napíšte iný nadpis.', null, []];
        }
        [$lede, $e] = Bloky::pole($post['lede'] ?? '', null, '„Veta pod nadpisom“', 0, 300); if ($e) return [$D, $e, null, []];
        [$text, $e] = Bloky::pole($post[$rodic ? 'karta' : 'dl_popis'] ?? '', null, $rodic ? '„Text na karte“' : '„Text na dlaždici“', 0, 300); if ($e) return [$D, $e, null, []];
        $id = self::noveIdStranky($D);
        $cesta = self::novaCesta($D, $rodic, $menu);
        $s = ['id' => $id, 'cesta' => $cesta, 'rodic' => $rodic['id'] ?? null, 'menu' => $menu, 'viditelna' => true, 'verzia' => 0, 'nadpis' => $nadpis, 'lede' => $lede !== '' ? $lede : null];
        if ($rodic) { if ($text !== '') $s['karta'] = $text; }
        else $s['dlazdica'] = ['popis' => $text !== '' ? $text : ($lede !== '' ? $lede : $menu), 'znacky' => ''];
        // veľká fotka hore: nová z telefónu alebo počítača, pripravená, alebo bez fotky
        $Kk = Nastavenie::konstanty();
        [$nove, $e, $var] = Nahravky::fotky($post, $files, 'kat_foto', 'kat:nova:hlava', 'hlavicka', $hn);
        if ($e) return [$D, $e, null, []];
        $vyber = is_string($post['hlavicka'] ?? null) ? $post['hlavicka'] : 'bez';
        $s['foto'] = $nove ? Subory::naHlavicku($nove[0], $hn) : (isset($Kk['hlavicky'][$vyber]) ? $vyber : null);
        $s['spoj'] = "\n";
        $s['bloky'] = [];
        $D['katalog']['stranky'][] = $s;
        // názov a popis pre Google (oblasť meta): stránka bez nich by sa nedala vykresliť
        if (!is_array($D['texty']['stranky'] ?? null)) $D['texty']['stranky'] = [];
        $D['texty']['stranky'][$cesta] = self::googleNovej($nadpis, $menu, $rodic === null, $lede !== '' ? $lede : $text);
        return [$D, null, $id, $var];
    }

    /** Skryť ($vid false) alebo znova zobraziť stránku (s celým podstromom). Vráti [$D, chyba]. */
    public static function viditelnost(array $D, $id, bool $vid, $verzia): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $verzia);
        if ($e) return [$D, $e];
        if ((($s['viditelna'] ?? true) !== false) === $vid) return [$D, $vid ? 'Stránka už je zobrazená.' : 'Stránka už je skrytá.'];
        if ($vid && ($x = self::skrytyPredok($D, $s)) !== null) return [$D, 'Táto stránka je pod skrytou stránkou „' . Bloky::bezTucneho((string)$x['menu']) . '“. Najprv zobrazte tú.'];
        $s['viditelna'] = $vid;
        return [self::uloz($D, $i, $s), null];
    }

    /** Dá sa stránka odstrániť? null = áno, inak veta prečo nie. Na webe sa odstraňuje len skrytá stránka bez podstránok,
     *  na ktorú nevedie karta akcie; nová stránka, ktorá ešte nie je na webe, sa dá odstrániť vždy (bez podstránok). */
    public static function prekazkaZmazania(array $D, array $s, bool $naWebe): ?string
    {
        if (self::deti($D, (string)$s['id'])) return 'Stránka má podstránky. Najprv odstráňte tie.';
        if ($naWebe && ($s['viditelna'] ?? true) !== false) return 'Odstrániť sa dá len skrytá stránka. Najprv ju skryte a zverejnite.';
        foreach ($D['akcie']['akcie'] as $a) if (!$a['stranka'] && (($a['odkaz']['stranka'] ?? null) === $s['cesta']))
            return 'Na túto stránku vedie karta akcie „' . $a['nazov'] . '“. Najprv jej zmeňte odkaz (Akcie → ' . $a['nazov'] . ').';
        return null;
    }

    /** Odstráni stránku katalógu (prekazkaZmazania) a odkazy na ňu: výber pri akciách, kategórie noviniek, stránka na
     *  kartách značiek, odkaz v doprave pri akciách, jej texty pre Google a staršie údaje (veta, časti). Súbor stránky
     *  zverejnenie zmaže (so zálohou: Vrátiť ho vráti). Vráti [$D, chyba, menu]. */
    public static function zmazStranku(array $D, $id, $verzia, bool $naWebe): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $verzia);
        if ($e) return [$D, $e, null];
        if ($e = self::prekazkaZmazania($D, $s, $naWebe)) return [$D, $e, null];
        $p = (string)$s['cesta'];
        array_splice($D['katalog']['stranky'], $i, 1);
        foreach ($D['akcie']['akcie'] as &$a) if (in_array($p, (array)($a['katalog'] ?? []), true)) $a['katalog'] = array_values(array_filter($a['katalog'], fn($x) => $x !== $p));
        unset($a);
        unset($D['novinky']['kategorie'][$p], $D['texty']['stranky'][$p], $D['texty']['katalog_lede'][$p], $D['stranky'][$p]);
        foreach (['cennik', 'dalsie'] as $k) foreach ($D['texty']['doprava_akcie'][$k] ?? [] as $j => $x) if (($x['odkaz'] ?? null) === $p) $D['texty']['doprava_akcie'][$k][$j]['odkaz'] = null;
        foreach ($D['katalog']['stranky'] as &$x) {
            $zmena = false;
            foreach ($x['bloky'] ?? [] as $j => $b) if (($b['typ'] ?? '') === 'znacky') foreach ($b['polozky'] as $k => $z) if (($z['stranka'] ?? null) === $p) { $x['bloky'][$j]['polozky'][$k]['stranka'] = null; $zmena = true; }
            if ($zmena) $x['verzia'] = (int)($x['verzia'] ?? 0) + 1;
        }
        unset($x);
        return [$D, null, (string)$s['menu']];
    }

    /** Posunie stránku medzi súrodencami ($smer -1 vyššie, +1 nižšie): vymenia sa miesta dvoch susedných súrodencov
     *  v zozname stránok, ostatné ostávajú, kde sú. Vráti [$D, chyba]. */
    public static function posunStranku(array $D, $id, int $smer, $verzia): array
    {
        [$i, $s, $e] = self::naUpravu($D, $id, $verzia);
        if ($e) return [$D, $e];
        $sur = [];
        foreach ($D['katalog']['stranky'] as $k => $x) if (($x['rodic'] ?? null) === ($s['rodic'] ?? null)) $sur[] = $k;
        $poz = array_search($i, $sur, true);
        $c = $poz + $smer;
        if ($c < 0 || $c >= count($sur)) return [$D, null];
        $j = $sur[$c];
        $s['verzia'] = (int)($s['verzia'] ?? 0) + 1;
        $D['katalog']['stranky'][$i] = $D['katalog']['stranky'][$j];
        $D['katalog']['stranky'][$j] = $s;
        return [$D, null];
    }
}
