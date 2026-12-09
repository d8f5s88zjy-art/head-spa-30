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

    /** Stránky katalógu na výber (odkaz akcie, kategória novinky, stránka karty značky): cesta => názov, v poradí stromu
     *  a s hĺbkou; pred prípravou vlny 6 názvy z konštánt (len stránky katalógu, ktoré tam sú). */
    public static function moznosti(array $D): array
    {
        $von = [];
        foreach (self::strom($D) as [$s, $h]) if (($s['viditelna'] ?? true) !== false) $von[$s['cesta']] = [self::nazov($s), $h];
        if (!$von) foreach (Nastavenie::konstanty()['nazvy'] ?? [] as $p => $n) $von[$p] = [$n, substr_count($p, '/')];
        return $von;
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
}
