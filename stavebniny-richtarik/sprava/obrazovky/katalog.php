<?php
// Katalóg (oprava 4, etapa 4a): strom stránok katalógu, stránka katalógu (vrch stránky a jej časti), časť Výrobky
// a Značky (riadok na výrobok alebo kartu značky), výrobok, karta značky, pás značiek na úvode a veta pod výrobkami.
// Údaje mení Katalog; časti Nadpis, Text, Zoznam, Cenník, Fotky, PDF a Tabuľka majú obrazovku bloku ako novinka
// (bloky.php, formular_bloku s kat). Pred prípravou vlny 6 vedie Katalóg na staršie Vety v katalógu (obsah2.php).
defined('SPRAVA') || exit;

/** Pole formulára alebo adresy ako text (pole namiesto textu = prázdne). */
function kat_p(array $z, string $k): string
{
    return is_string($z[$k] ?? null) ? $z[$k] : '';
}

/** Odkaz na stránku katalógu na webe; nová stránka (len v rozpracovanej zmene) odkaz nemá, nikam by neviedol. */
function kat_pozriet(array $s, string $text): string
{
    return kat_na_webe($s) ? '<a href="' . Ui::e(Ui::web((string)$s['cesta'])) . '" target="_blank" rel="noopener">' . Ui::e($text) . '</a>' : 'Stránka ešte nie je na webe.';
}

/** Riadok stránky katalógu v strome: názov, počet výrobkov a značiek. */
function kat_pocty(array $s): string
{
    if (!is_array($s['bloky'] ?? null)) return 'zatiaľ sa nedá upravovať';
    $v = 0; $z = 0;
    foreach ($s['bloky'] as $b) { if (($b['typ'] ?? '') === 'vyrobky') $v += count($b['polozky'] ?? []); if (($b['typ'] ?? '') === 'znacky') $z += count($b['polozky'] ?? []); }
    $x = [];
    if ($v) $x[] = Ui::pocet($v, '%d výrobok', '%d výrobky', '%d výrobkov');
    if ($z) $x[] = Ui::pocet($z, '%d značka', '%d značky', '%d značiek');
    return $x ? implode(' · ', $x) : Ui::pocet(count($s['bloky']), '%d časť', '%d časti', '%d častí');
}

/** Text na hľadanie bez diakritiky a veľkých písmen. */
function kat_hladaj_text(string $t): string
{
    return strtr(mb_strtolower(Bloky::bezTucneho($t)), ['á' => 'a', 'ä' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'í' => 'i', 'ĺ' => 'l', 'ľ' => 'l', 'ň' => 'n', 'ó' => 'o', 'ô' => 'o', 'ŕ' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ý' => 'y', 'ž' => 'z']);
}

function obrazovka_kat_strom(): void
{
    $D = Zmena::pracovne();
    $K = Vykreslenie::katalog($D);
    $sk = Vykreslenie::kat_skryte($D);
    $q = Kontrola::text($_GET['q'] ?? '', 60);
    $h = '<p class="vela">Stránky katalógu. Ťuknite na stránku, ktorú chcete zmeniť: nadpis, texty, fotky, výrobky, PDF a karty značiek. Poradie zmeníte šípkami ↑ ↓.</p>'
       . '<p><a class="tl hlavne siroke" href="' . Ui::e(Ui::url('kat-nova')) . '">+ Nová stránka</a></p>'
       . '<form method="get" action="index.php" class="hladat-kat" role="search"><input type="hidden" name="s" value="katalog"><label class="pole"><span>Hľadať v katalógu</span><input type="search" name="q" value="' . Ui::e($q) . '" placeholder="napr. Ytong, strešné okná" maxlength="60"></label>'
       . '<button class="tl druhe" type="submit">Hľadať</button></form>';
    $strom = Katalog::strom($D);
    if ($q !== '') {
        // hľadanie: stránky, ktorých názov alebo nadpis obsahuje všetky slová (bez ohľadu na diakritiku), so svojou cestou
        $slova = array_filter(preg_split('/\s+/u', kat_hladaj_text($q)));
        $strom = array_values(array_filter($strom, function ($x) use ($slova) {
            $t = kat_hladaj_text((string)$x[0]['menu'] . ' ' . Katalog::nazov($x[0]));
            foreach ($slova as $w) if (!str_contains($t, $w)) return false;
            return true;
        }));
        $h .= '<p class="pomocka">' . ($strom ? Ui::e(Ui::pocet(count($strom), 'Našla sa %d stránka', 'Našli sa %d stránky', 'Našlo sa %d stránok')) : 'Nenašla sa žiadna stránka.') . ' <a href="' . Ui::e(Ui::url('katalog')) . '">Celý katalóg</a></p>';
    }
    $h .= '<ul class="zoznam bloky strom">';
    $poRodicoch = [];
    foreach (Katalog::strom($D) as [$s]) $poRodicoch[(string)($s['rodic'] ?? '')][] = $s['id'];
    foreach ($strom as [$s, $hl]) {
        $u = Ui::url('kat', ['id' => $s['id']]);
        $skryta = isset($sk[$s['cesta']]);
        $cesta = $q !== '' ? implode(' › ', array_map(fn($x) => Bloky::bezTucneho((string)$x['menu']), array_slice(Vykreslenie::kat_rad($D, $s), 0, -1))) : '';
        $sur = $poRodicoch[(string)($s['rodic'] ?? '')]; $k = array_search($s['id'], $sur, true);
        $qp = ['id' => $s['id'], 'verzia' => (int)($s['verzia'] ?? 0)];
        $posun = $q === '' && is_array($s['bloky'] ?? null) ? ($k > 0 ? Ui::tlacidlo('kat-strom-posun', '↑', 'maly', $qp + ['smer' => '-1'], 'katalog') : '') . ($k < count($sur) - 1 ? Ui::tlacidlo('kat-strom-posun', '↓', 'maly', $qp + ['smer' => '1'], 'katalog') : '') : '';
        $h .= '<li class="h' . ($q !== '' ? 1 : (int)$hl) . ($skryta ? ' skryta' : '') . '"><a class="riadok" href="' . Ui::e($u) . '"><b>' . Ui::e(Bloky::bezTucneho((string)$s['menu'])) . '</b><small>' . Ui::e(($cesta !== '' ? $cesta . ' · ' : '') . kat_pocty($s))
            . ($skryta ? ' · skrytá' : '') . '</small></a>' . ($posun !== '' ? '<div class="posun">' . $posun . '</div>' : '') . '</li>';
    }
    $h .= '</ul><h2>Ďalšie časti katalógu</h2><ul class="zoznam bloky">'
        . '<li><a class="riadok" href="' . Ui::e(Ui::url('kat-pas')) . '"><b>Pás značiek na úvode</b><small>' . Ui::e(Ui::pocet(count($K['uvod']['znacky_pas'] ?? []), '%d logo', '%d logá', '%d lôg')) . '</small></a></li>'
        . '<li><a class="riadok" href="' . Ui::e(Ui::url('kat-texty')) . '"><b>Veta pod výrobkami, text pod dlaždicami a päta</b><small>„' . Ui::e(mb_substr((string)$K['cta_veta'], 0, 60)) . '…“</small></a></li></ul>';
    Ui::stranka('Katalóg', $h, 'domov');
}

/** Stránka katalógu na úpravu, inak presmerovanie s vetou. */
function kat_stranka_alebo_spat(array $D, $id): array
{
    [$i, $s, $e] = Katalog::naUpravu($D, $id);
    if ($e) Ui::presmeruj('katalog', [], $e, 'chyba');
    return $s;
}

/** Zoznam častí stránky katalógu s malým náhľadom, ↑ ↓ a Pridať. */
function kat_zoznam_casti(array $s): string
{
    $q = fn(array $b) => ['id' => $s['id'], 'b' => $b['id'], 'verzia' => (int)$s['verzia']];
    $url = fn(array $b) => Ui::url('blok', ['kat' => $s['id'], 'b' => $b['id']]);
    $vid = array_values(array_filter($s['bloky'], fn($b) => isset(Katalog::NAZVY[$b['typ'] ?? ''])));
    $pridat = '<div class="pridat"><b>Pridať:</b>';
    foreach (Katalog::NOVE as $t) $pridat .= Ui::tlacidlo('blok-pridat', Katalog::NAZVY[$t], 'maly', ['kat' => $s['id'], 'typ' => $t], 'kat');
    $pridat .= '</div>';
    $h = '<h2 id="obsah-stranky">Obsah stránky</h2>';
    if (!$vid) return $h . '<p class="pomocka">Stránka zatiaľ nemá obsah. Pridajte výrobky, text, fotky, PDF alebo karty značiek.</p>' . $pridat;
    $h .= '<p class="pomocka">Poradie je poradie na stránke. Ťuknite na časť, ktorú chcete zmeniť. Nová časť sa pridá na koniec.</p><ul class="zoznam bloky">';
    foreach ($vid as $j => $b) {
        $posun = ($j > 0 ? Ui::tlacidlo('kat-posun', '↑', 'maly', $q($b) + ['smer' => '-1'], 'kat') : '') . ($j < count($vid) - 1 ? Ui::tlacidlo('kat-posun', '↓', 'maly', $q($b) + ['smer' => '1'], 'kat') : '');
        if (in_array($b['typ'], ['znacky', 'loga'], true)) {
            $mena = array_map(fn($x) => Bloky::bezTucneho((string)($x['nazov'] ?? $x['alt'] ?? '')), $b['polozky'] ?? $b['fotky'] ?? []);
            $f = $b['typ'] === 'loga' ? ($b['fotky'][0] ?? null) : null;
            foreach ($b['polozky'] ?? [] as $z) if (!$f && is_array($z['logo'] ?? $z['foto'] ?? null)) $f = $z['logo'] ?? $z['foto'];
            $src = $f ? Miesto::nahlad($f) : null;
            $h .= '<li><a class="riadok s-nahladom" href="' . Ui::e($url($b)) . '">' . nahlad_casti($src !== null && preg_match(Bloky::CESTA, $src) ? $src : null, '▦')
                . '<span class="txt"><b>' . Ui::e(Katalog::NAZVY[$b['typ']] . ' · ' . count($mena)) . '</b><small>' . Ui::e(mb_substr(implode(', ', $mena), 0, 70)) . '</small></span></a><div class="posun">' . $posun . '</div></li>';
        } else $h .= riadok_casti($b, $url($b), $posun);
    }
    return $h . '</ul>' . $pridat;
}

function obrazovka_kat(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $s = kat_stranka_alebo_spat($D, kat_p($_GET, 'id'));
    $id = $s['id'];
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'kat-hlava' && ($f['id'] ?? '') === $id ? $f : null;
    $v = fn(string $k, $d) => Ui::e(is_string($P[$k] ?? null) ? $P[$k] : Bloky::naFormular((string)$d));
    $nz = Bloky::bezTucneho(Katalog::nazov($s));
    $rad = Vykreslenie::kat_rad($DK, $s);
    $cesta = implode(' › ', array_map(fn($x) => Bloky::bezTucneho((string)$x['menu']), array_slice($rad, 0, -1)));
    $h = '<p class="vela">' . ($cesta !== '' ? Ui::e('Katalóg › ' . $cesta) . '. ' : '') . (kat_na_webe($s) ? 'Nadpis na webe: ' : 'Nadpis: ') . Ui::e($nz) . '. ' . kat_pozriet($s, 'Pozrieť stránku ↗') . '</p>';
    // vrch stránky (zložený: najčastejšie sa mení obsah stránky)
    $K = Nastavenie::konstanty();
    $foto = $s['foto'] ?? null; $nahrata = Miesto::jeNahrata($foto);
    $mriezka = $nahrata ? [['id' => Miesto::idFotky($foto), 'src' => Miesto::nahlad($foto), 'popis' => (string)($foto['popis'] ?? ''), 'pos' => (string)($foto['pos'] ?? '')]] : [];
    $h .= '<details class="vnutri"' . ($P !== null ? ' open' : '') . '><summary>Vrch stránky: názov, nadpis, veta a veľká fotka</summary>'
        . '<form method="post" action="' . Ui::e(Ui::url('kat', ['id' => $id])) . '" enctype="multipart/form-data">' . Ui::csrf()
        . '<input type="hidden" name="a" value="kat-hlava"><input type="hidden" name="id" value="' . Ui::e($id) . '"><input type="hidden" name="verzia" value="' . (int)$s['verzia'] . '">'
        . '<label class="pole"><span>Názov v menu</span><input name="menu" value="' . $v('menu', $s['menu']) . '" maxlength="60"><small>V bočnom menu, v omrvinkách a v päte. Zmena sa prejaví na všetkých stránkach webu.</small></label>'
        . '<label class="pole"><span>Nadpis</span><input name="nadpis" value="' . $v('nadpis', $s['nadpis'] ?? '') . '" maxlength="150"></label>'
        . '<label class="pole"><span>Veta pod nadpisom</span><textarea name="lede" rows="3" data-pocitadlo data-max="300">' . $v('lede', $s['lede'] ?? '') . '</textarea><small>Prázdne = bez vety.</small></label>';
    if (($s['rodic'] ?? null) !== null) $h .= '<label class="pole"><span>Text na karte</span><textarea name="karta" rows="3" data-pocitadlo data-max="300">' . $v('karta', $s['karta'] ?? '') . '</textarea><small>Krátky text na karte tejto stránky na vyššej stránke katalógu.</small></label>';
    if (is_array($s['dlazdica'] ?? null)) $h .= '<label class="pole"><span>Text na dlaždici</span><textarea name="dl_popis" rows="2" data-pocitadlo data-max="300">' . $v('dl_popis', $s['dlazdica']['popis'] ?? '') . '</textarea><small>Dlaždica kategórie na úvode a na stránke Katalóg.</small></label>'
        . '<label class="pole"><span>Značky na dlaždici</span><input name="dl_znacky" value="' . $v('dl_znacky', $s['dlazdica']['znacky'] ?? '') . '" maxlength="200"></label>';
    $h .= '<fieldset class="pole velka-fotka"><legend>Veľká fotka hore</legend>';
    if (is_string($foto) && isset($K['hlavicky'][$foto])) $h .= '<figure class="nahlad-letaku"><img src="../' . Ui::e($K['hlavicky'][$foto]['nahlad']) . '" alt="Súčasná veľká fotka hore" width="160" height="120" loading="lazy"><figcaption>Teraz na stránke (pripravená fotka)</figcaption></figure>';
    elseif ($foto === null) $h .= '<p class="pomocka">Stránka je teraz bez veľkej fotky hore.</p>';
    $akt = $P !== null && is_string($P['hlavicka'] ?? null) ? $P['hlavicka'] : ($nahrata ? 'ponechat' : (is_string($foto) ? $foto : ''));
    $h .= Ui::fotka('kat_foto', "kat:$id:hlava", ['nadpis' => $nahrata ? 'Iná fotka z telefónu alebo počítača' : 'Fotka z telefónu alebo počítača', 'pomoc' => 'Najlepšia je fotka na šírku.', 'fotky' => $mriezka])
        . '<details class="vnutri pripravene"><summary>Vybrať z pripravených fotiek (' . count($K['hlavicky']) . ') alebo bez fotky</summary>'
        . ($nahrata ? '<label class="prepinac"><input type="radio" name="hlavicka" value="ponechat"' . ($akt === 'ponechat' ? ' checked' : '') . '> <span>Nechať nahratú fotku</span></label>' : '')
        . vyber_hlavicky($akt, true) . '</details></fieldset>' . Ui::ulozit(false) . '</form></details>';
    $h .= kat_zoznam_casti($s);
    $h .= '<p class="pomocka"><a href="' . Ui::e(Ui::url('google', ['p' => $s['cesta']])) . '">Ako stránku ukáže Google</a></p>';
    // štruktúra (etapa 4b): podstránka, skryť alebo zobraziť, odstrániť
    $hlbka = Katalog::hlbka($D, $s);
    $predok = Katalog::skrytyPredok($D, $s);
    $pod = Katalog::podstrom($D, $id);
    $h .= '<h2>Stránka v katalógu</h2>';
    if ($hlbka < Katalog::HLBKA && ($s['viditelna'] ?? true) !== false && !$predok)
        $h .= '<p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('kat-nova', ['rodic' => $id])) . '">+ Nová stránka pod ' . Ui::e(Bloky::bezTucneho((string)$s['menu'])) . '</a></p>';
    if ($predok) $h .= '<p class="pomocka">Stránka je skrytá spolu so stránkou „' . Ui::e(Bloky::bezTucneho((string)$predok['menu'])) . '“, pod ktorou je. Zobrazíte ju tam.</p>';
    elseif (($s['viditelna'] ?? true) === false)
        $h .= '<p class="pomocka">Stránka je skrytá: nie je v menu katalógu, v odkazoch ani v hľadaní. Na svojej adrese ukazuje vetu „' . Ui::e(Vykreslenie::kat_skryta_veta($D)) . '“</p>'
            . Ui::tlacidlo('kat-zobrazit', 'Zobraziť stránku', 'druhe siroke', ['id' => $id, 'verzia' => (int)$s['verzia']], 'kat');
    elseif (kat_na_webe($s)) $h .= Ui::tlacidlo('kat-skryt', 'Skryť stránku', 'druhe siroke', ['id' => $id, 'verzia' => (int)$s['verzia']], 'kat',
            'Stránka' . ($pod ? ' aj s ' . Ui::pocet($pod, '%d podstránkou', '%d podstránkami', '%d podstránkami') : '') . ' zmizne z menu katalógu, z odkazov a z hľadania. Na svojej adrese ostane s vetou, že tovar už nemáte. Pokračovať?')
        . '<p class="pomocka">Skrytú stránku môžete kedykoľvek znova zobraziť.</p>';
    // odstrániť: skrytú stránku na webe (bez podstránok), alebo novú stránku, ktorá ešte nie je na webe
    $naWebe = kat_na_webe($s);
    if (!$naWebe || (($s['viditelna'] ?? true) === false && !$predok)) {
        $prek = Katalog::prekazkaZmazania($D, $s, $naWebe);
        if ($prek === null) $h .= '<div class="skryt">' . Ui::tlacidlo('kat-zmazat', $naWebe ? 'Odstrániť stránku' : 'Odstrániť túto novú stránku', 'nebezpecne siroke', ['id' => $id, 'verzia' => (int)$s['verzia']], 'kat',
                $naWebe ? 'Stránka zmizne z webu aj so svojou adresou. Ak sa pomýlite, vrátite to v Zmenách. Pokračovať?' : 'Nová stránka sa zahodí aj s obsahom, ktorý ste do nej pridali. Pokračovať?') . '</div>';
        elseif ($naWebe) $h .= '<p class="pomocka">' . Ui::e($prek) . '</p>';
    }
    // nová stránka, ktorá ešte nie je na webe: tretí krok sprievodcu (obsah) a zverejnenie
    if (!kat_na_webe($s)) $h = '<p class="krok"><b>Krok 3 z 3:</b> obsah stránky · nová stránka „' . Ui::e(Bloky::bezTucneho((string)$s['menu'])) . '“</p>'
        . '<p class="pomocka">Pridajte obsah (Pridať: Výrobky, Text, Fotky…) alebo ho pridajte neskôr. Na webe bude stránka až po ťuknutí Zverejniť.</p>' . $h
        . '<div class="dole"><a class="tl hlavne siroke" href="' . Ui::e(Ui::url('nahlad')) . '">Pozrieť a zverejniť</a></div>';
    Ui::stranka(Bloky::bezTucneho((string)$s['menu']), $h, 'katalog');
}

/** Je stránka katalógu už na webe? Nová stránka je len v rozpracovanej zmene: odkaz „na webe“ by nikam neviedol. */
function kat_na_webe(array $s): bool
{
    return is_file(Nastavenie::w((string)$s['cesta'])) && Vykreslenie::kat_stranka(Zmena::zive(), (string)$s['cesta']) !== null;
}

// ---------- štruktúra katalógu (etapa 4b): nová stránka, skryť a zobraziť, poradie ----------
/** Sprievodca novou stránkou katalógu: krok 1 (bez rodic) – kam stránka patrí; krok 2 (rodic = id stránky alebo 0 pre
 *  novú kategóriu) – názov v menu, nadpis, veta, text na karte alebo dlaždici a veľká fotka hore. Krok 3 je obrazovka
 *  stránky s obsahom (obrazovka_kat). */
function obrazovka_kat_nova(): void
{
    $D = Zmena::pracovne();
    if (!Katalog::je($D)) Ui::presmeruj('katalog', [], Katalog::VETA_NEPRIPRAVENY, 'chyba');
    $rid = is_string($_GET['rodic'] ?? null) ? $_GET['rodic'] : '';
    $sk = Vykreslenie::kat_skryte($D);
    if ($rid === '') {
        $h = '<p class="krok"><b>Krok 1 z 3:</b> kam stránka patrí</p><p class="vela">Kde má byť nová stránka? Ťuknite na miesto v katalógu.</p><ul class="zoznam bloky strom">'
           . '<li class="h1"><a class="riadok" href="' . Ui::e(Ui::url('kat-nova', ['rodic' => '0'])) . '"><b>Nová kategória</b><small>Medzi kategóriami katalógu (dlaždica na úvode a v Katalógu)</small></a></li>';
        foreach (Katalog::strom($D) as [$s, $hl]) {
            if ($hl >= Katalog::HLBKA || isset($sk[$s['cesta']]) || !is_array($s['bloky'] ?? null)) continue;
            $h .= '<li class="h' . (int)$hl . '"><a class="riadok" href="' . Ui::e(Ui::url('kat-nova', ['rodic' => $s['id']])) . '"><b>Pod ' . Ui::e(Bloky::bezTucneho((string)$s['menu'])) . '</b><small>'
                . Ui::e($hl === 1 ? 'napríklad nová značka v tejto kategórii' : 'podstránka značky') . '</small></a></li>';
        }
        $h .= '</ul><p class="pomocka">Adresa stránky sa vytvorí z názvu a už sa nezmení. Presunúť stránku inam sa nedá.</p>';
        Ui::stranka('Nová stránka katalógu', $h, 'katalog');
    }
    $rodic = null;
    if ($rid !== '0') {
        if (!kat_nova_rodic($D, $rid)) Ui::presmeruj('kat-nova', [], 'Pod túto stránku sa nová stránka pridať nedá. Vyberte iné miesto.', 'chyba');
        $rodic = Katalog::naUpravu($D, $rid)[1];
    }
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'kat-nova' ? $f : null;
    $v = fn(string $k) => Ui::e(is_string($P[$k] ?? null) ? $P[$k] : '');
    $kam = $rodic ? 'pod ' . Bloky::bezTucneho((string)$rodic['menu']) : 'nová kategória';
    $h = '<p class="krok"><b>Krok 2 z 3:</b> názov, nadpis a fotka · ' . Ui::e($kam) . ' <a href="' . Ui::e(Ui::url('kat-nova')) . '">Zmeniť</a></p>'
       . '<form id="f-kat-nova" method="post" action="' . Ui::e(Ui::url('kat-nova', ['rodic' => $rid])) . '" enctype="multipart/form-data">' . Ui::csrf()
       . '<input type="hidden" name="a" value="kat-nova"><input type="hidden" name="rodic" value="' . Ui::e($rid === '0' ? '' : $rid) . '">'
       . '<label class="pole"><span>Názov v menu</span><input name="menu" required value="' . $v('menu') . '" maxlength="60" data-pocitadlo data-max="60" placeholder="' . ($rodic ? 'napr. Bramac' : 'napr. Záhrada') . '"><small>Krátky názov v bočnom menu a v omrvinkách. Z neho bude aj adresa stránky.</small></label>'
       . '<label class="pole"><span>Nadpis</span><input name="nadpis" required value="' . $v('nadpis') . '" maxlength="45" data-pocitadlo data-max="45" placeholder="' . ($rodic ? 'napr. Bramac – betónové strešné krytiny' : 'napr. Záhrada a terasa') . '"><small>2 až 7 slov, najviac 45 znakov. Iný ako na ostatných stránkach.</small></label>'
       . '<label class="pole"><span>Veta pod nadpisom (nepovinné)</span><textarea name="lede" rows="3" data-pocitadlo data-max="300">' . $v('lede') . '</textarea></label>'
       . ($rodic ? '<label class="pole"><span>Text na karte (nepovinné)</span><textarea name="karta" rows="3" data-pocitadlo data-max="300">' . $v('karta') . '</textarea><small>Krátky text na karte tejto stránky na stránke ' . Ui::e(Bloky::bezTucneho((string)$rodic['menu'])) . '.</small></label>'
                 : '<label class="pole"><span>Text na dlaždici (nepovinné)</span><textarea name="dl_popis" rows="2" data-pocitadlo data-max="300">' . $v('dl_popis') . '</textarea><small>Na dlaždici kategórie na úvode a v Katalógu. Prázdne = veta pod nadpisom.</small></label>')
       . '<fieldset class="pole velka-fotka"><legend>Veľká fotka hore (nepovinné)</legend>'
       . Ui::fotka('kat_foto', 'kat:nova:hlava', ['nadpis' => 'Fotka z telefónu alebo počítača', 'pomoc' => 'Najlepšia je fotka na šírku.'])
       . '<details class="vnutri pripravene"><summary>Vybrať z pripravených fotiek (' . count(Nastavenie::konstanty()['hlavicky']) . ') alebo bez fotky</summary>'
       . vyber_hlavicky(is_string($P['hlavicka'] ?? null) && $P['hlavicka'] !== 'bez' ? $P['hlavicka'] : '', true) . '</details></fieldset>'
       . '<div class="dole"><button class="tl hlavne siroke" type="submit">Ďalej: obsah stránky</button></div></form>'
       . '<p class="pomocka">Stránka bude na webe až po ťuknutí Zverejniť. Dovtedy ju môžete zahodiť.</p>';
    Ui::stranka('Nová stránka katalógu', $h, 'kat-nova');
}

/** Dá sa pod stránku $rid pridať nová stránka (pripravená, nie skrytá, najviac v druhej úrovni)? */
function kat_nova_rodic(array $D, string $rid): bool
{
    [, $r, $e] = Katalog::naUpravu($D, $rid);
    return !$e && Katalog::hlbka($D, $r) < Katalog::HLBKA && !isset(Vykreslenie::kat_skryte($D)[$r['cesta']]);
}

function akcia_kat_nova(): void
{
    $D = Zmena::pracovne();
    $rid = $_POST['rodic'] ?? '';
    // po chybe späť na druhý krok s tým istým miestom; zlé miesto (podvrhnuté, skryté, štvrtá úroveň) vedie na prvý krok
    $spat = $rid === '' ? ['rodic' => '0'] : (is_string($rid) && kat_nova_rodic($D, $rid) ? ['rodic' => $rid] : []);
    [$X, $e, $nid, $var] = Katalog::novaStranka($D, $_POST, $_FILES);
    if ($e) { $_SESSION['formular'] = $_POST; Ui::presmeruj('kat-nova', $spat, $e, 'chyba'); }
    $s = Katalog::naUpravu($X, $nid)[1];
    if ($e = Zmena::ulozKoncept($X, 'Katalóg: nová stránka ' . Bloky::bezTucneho((string)$s['menu']), ['kat', ['id' => $nid]])) { $_SESSION['formular'] = $_POST; Ui::presmeruj('kat-nova', $spat, $e, 'chyba'); }
    Ui::presmeruj('kat', ['id' => $nid], 'Stránka je pripravená v správe.' . ($var ? ' ' . implode(' ', $var) : ''));
}

/** Skryť alebo znova zobraziť stránku katalógu (s celým podstromom). */
function akcia_kat_viditelnost(string $a): void
{
    $id = kat_p($_POST, 'id');
    $D = Zmena::pracovne();
    [$X, $e] = Katalog::viditelnost($D, $id, $a === 'kat-zobrazit', $_POST['verzia'] ?? -1);
    $s = Katalog::naUpravu($D, $id)[1];
    if (!$e) $e = Zmena::ulozKoncept($X, 'Katalóg: ' . ($a === 'kat-zobrazit' ? 'zobraziť ' : 'skryť ') . Bloky::bezTucneho($s ? (string)$s['menu'] : 'stránku'), ['kat', ['id' => $id]]);
    if ($e) Ui::presmeruj($s ? 'kat' : 'katalog', $s ? ['id' => $id] : [], $e, 'chyba');
    Ui::presmeruj('kat', ['id' => $id], ($a === 'kat-zobrazit' ? 'Stránka sa zobrazí' : 'Stránka sa skryje') . ', až keď ťuknete Pozrieť a zverejniť.');
}

/** Odstrániť stránku katalógu: skrytú na webe bez podstránok, alebo novú, ktorá ešte nie je na webe. */
function akcia_kat_zmazat(): void
{
    $id = kat_p($_POST, 'id');
    $D = Zmena::pracovne();
    $s = Katalog::naUpravu($D, $id)[1];
    $naWebe = $s !== null && kat_na_webe($s);
    [$X, $e, $menu] = Katalog::zmazStranku($D, $id, $_POST['verzia'] ?? -1, $naWebe);
    if (!$e) $e = Zmena::ulozKoncept($X, 'Katalóg: odstrániť ' . Bloky::bezTucneho((string)$menu), ['katalog', []]);
    if ($e) Ui::presmeruj($s ? 'kat' : 'katalog', $s ? ['id' => $id] : [], $e, 'chyba');
    Ui::presmeruj('katalog', [], $naWebe ? 'Stránka „' . Bloky::bezTucneho((string)$menu) . '“ sa odstráni, až keď ťuknete Pozrieť a zverejniť.' : 'Nová stránka „' . Bloky::bezTucneho((string)$menu) . '“ je zahodená.');
}

/** ↑ ↓ stránky medzi súrodencami v strome katalógu. */
function akcia_kat_strom_posun(): void
{
    $id = kat_p($_POST, 'id');
    $D = Zmena::pracovne();
    [$X, $e] = Katalog::posunStranku($D, $id, ($_POST['smer'] ?? '') === '-1' ? -1 : 1, $_POST['verzia'] ?? -1);
    if (!$e && $X !== $D) $e = Zmena::ulozKoncept($X, 'Katalóg: poradie stránok', ['katalog', []]);
    if ($e) Ui::presmeruj('katalog', [], $e, 'chyba');
    Ui::presmeruj('katalog');
}

function akcia_kat_hlava(): void
{
    $id = kat_p($_POST, 'id');
    [$D, $e, $var] = Katalog::hlava(Zmena::pracovne(), $id, $_POST, $_FILES);
    $s = Katalog::naUpravu(Zmena::pracovne(), $id)[1];
    uloz_a_nahlad($D, $e, 'Katalóg: ' . Bloky::bezTucneho($s ? Katalog::nazov($s) : 'stránka'), 'kat', ['id' => $id], $var);
}

/** ↑ ↓ časti stránky (b) alebo výrobku a karty značky v nej (p). */
function akcia_kat_posun(): void
{
    $id = kat_p($_POST, 'id'); $bid = kat_p($_POST, 'b'); $pid = is_string($_POST['p'] ?? null) ? $_POST['p'] : null;
    $D = Zmena::pracovne();
    [$X, $e] = Katalog::posun($D, $id, $bid, $pid, ($_POST['smer'] ?? '') === '-1' ? -1 : 1, $_POST['verzia'] ?? -1);
    $s = Katalog::naUpravu($D, $id)[1];
    $spat = $pid === null ? ['kat', ['id' => $id]] : ['blok', ['kat' => $id, 'b' => $bid]];
    if (!$e && $X !== $D) $e = Zmena::ulozKoncept($X, 'Katalóg: ' . Bloky::bezTucneho($s ? Katalog::nazov($s) : 'stránka'), $spat);
    if ($e) Ui::presmeruj($spat[0], $spat[1], $e, 'chyba');
    Ui::presmeruj($spat[0], $spat[1]);
}

// ---------- časť stránky katalógu ----------
function obrazovka_blok_kat(): void
{
    $D = Zmena::pracovne();
    $s = kat_stranka_alebo_spat($D, kat_p($_GET, 'kat'));
    $id = $s['id']; $bid = kat_p($_GET, 'b');
    $nz = Bloky::bezTucneho((string)$s['menu']);
    if ($bid === 'nova') {
        $typ = kat_p($_GET, 'typ');
        if (!in_array($typ, array_diff(Katalog::NOVE, ['vyrobky', 'znacky']), true)) Ui::presmeruj('kat', ['id' => $id], 'Tento druh obsahu sa tu nedá pridať.', 'chyba');
        $b = ['typ' => $typ];
    } else {
        [$j, $b] = Katalog::blok($s, $bid);
        if ($j === null) Ui::presmeruj('kat', ['id' => $id], 'Táto časť stránky už neexistuje.', 'chyba');
    }
    $h = '<p class="vela">Stránka ' . Ui::e($nz) . '. ' . kat_pozriet($s, 'Pozrieť ↗') . '</p>';
    if (in_array($b['typ'], ['vyrobky', 'znacky'], true)) {
        // jeden riadok na výrobok alebo kartu značky; úprava po jednom
        $vyr = $b['typ'] === 'vyrobky';
        $pol = array_values($b['polozky']);
        $nove = '<p><a class="tl hlavne siroke" href="' . Ui::e(Ui::url($vyr ? 'kat-vyrobok' : 'kat-znacka', ['id' => $id, 'b' => $bid] + ($vyr ? ['v' => 'nova'] : ['zn' => 'nova']))) . '">' . ($vyr ? '+ Pridať výrobok' : '+ Pridať kartu značky') . '</a></p>';
        $h .= '<p class="pomocka">' . ($vyr ? 'Ťuknite na výrobok, ktorý chcete zmeniť. Nový výrobok sa pridá na koniec.' : 'Ťuknite na kartu značky, ktorú chcete zmeniť. Nová karta sa pridá na koniec.') . '</p>'
            . (count($pol) > 5 ? $nove : '') . '<ul class="zoznam bloky">';
        foreach ($pol as $k => $x) {
            $u = Ui::url($vyr ? 'kat-vyrobok' : 'kat-znacka', ['id' => $id, 'b' => $bid] + ($vyr ? ['v' => $x['id']] : ['zn' => $x['id']]));
            $f = $vyr ? ($x['fotky'][0] ?? $x['logo'] ?? null) : ($x['logo'] ?? $x['foto'] ?? null);
            $src = is_array($f) ? Miesto::nahlad($f) : null;
            $q = ['id' => $id, 'b' => $bid, 'p' => $x['id'], 'verzia' => (int)$s['verzia']];
            $posun = ($k > 0 ? Ui::tlacidlo('kat-posun', '↑', 'maly', $q + ['smer' => '-1'], 'blok') : '') . ($k < count($pol) - 1 ? Ui::tlacidlo('kat-posun', '↓', 'maly', $q + ['smer' => '1'], 'blok') : '');
            $pod = $vyr ? Ui::pocet(count($x['fotky'] ?? []), '%d fotka', '%d fotky', '%d fotiek') . (($x['pdf'] ?? []) ? ' · ' . count($x['pdf']) . ' PDF' : '') : mb_substr(Bloky::bezTucneho((string)($x['popis'] ?? $x['sortiment'] ?? '')), 0, 60);
            $h .= '<li><a class="riadok s-nahladom" href="' . Ui::e($u) . '">' . nahlad_casti($src !== null && preg_match(Bloky::CESTA, $src) ? $src : null, $vyr ? '▤' : '▦')
                . '<span class="txt"><b>' . Ui::e(Bloky::bezTucneho((string)($x['nazov'] ?? 'Výrobok bez názvu'))) . '</b><small>' . Ui::e($pod) . '</small></span></a><div class="posun">' . $posun . '</div></li>';
        }
        $h .= '</ul>' . $nove
            . '<div class="skryt">' . Ui::tlacidlo('blok-zmazat', 'Odstrániť celú časť', 'nebezpecne siroke', ['kat' => $id, 'b' => $bid, 'verzia' => (int)$s['verzia']], 'kat', 'Zo stránky zmiznú všetky ' . ($vyr ? 'výrobky' : 'karty značiek') . ' tejto časti. Pokračovať?') . '</div>';
        Ui::stranka(($vyr ? 'Výrobky' : 'Karty značiek') . ' – ' . $nz, $h, 'kat', true, ['id' => $id]);
    }
    $f = $_SESSION['blok_formular'] ?? null; unset($_SESSION['blok_formular']);
    $P = is_array($f) && ($f['kat'] ?? '') === $id && ($f['b'] ?? '') === $bid && is_array($f['post'] ?? null) ? $f['post'] : null;
    if ($b['typ'] === 'loga') {
        // rad lôg zo starého webu (aj leták Schiedel): popis a Odstrániť pri každom obrázku
        $h .= '<p class="pomocka">Obrázky v rade na stránke (logá, leták). Obrázok, ktorý už neplatí, odstráňte. Nový obrázok pridáte ako časť Fotky (Pridať: Fotky).</p>'
            . '<form id="f-cast" method="post" action="' . Ui::e(Ui::url('blok', ['kat' => $id, 'b' => $bid])) . '">' . Ui::csrf()
            . '<input type="hidden" name="a" value="blok-ulozit"><input type="hidden" name="kat" value="' . Ui::e($id) . '"><input type="hidden" name="b" value="' . Ui::e($bid) . '"><input type="hidden" name="verzia" value="' . (int)$s['verzia'] . '"><div class="riadky-bloku">';
        foreach ($b['fotky'] as $k => $fo) $h .= bf_foto("r$k", "f[r$k]", $fo, bf($P, ['f', "r$k", 'popis'], (string)($fo['alt'] ?? '')), bf_zmazat($P, ['f', "r$k", 'zmazat']), 'Popis obrázka', false);
        $h .= '</div><input type="hidden" name="_cely" value="1"></form><div class="skryt">' . Ui::tlacidlo('blok-zmazat', 'Odstrániť celú časť', 'nebezpecne siroke', ['kat' => $id, 'b' => $bid, 'verzia' => (int)$s['verzia']], 'kat', 'Všetky obrázky tejto časti zmiznú zo stránky. Pokračovať?') . '</div>'
            . Ui::ulozit(true, 'f-cast');
        Ui::stranka('Logá – ' . $nz, $h, 'kat', true, ['id' => $id]);
    }
    $nove = ['cennik' => 'Nový cenník', 'nadpis' => 'Nový nadpis', 'text' => 'Nový text', 'zoznam' => 'Nový zoznam', 'fotky' => 'Nové fotky', 'pdf' => 'Nové PDF'];
    $h .= formular_bloku(['kat' => $id, 'verzia' => (int)$s['verzia']], $b, $bid, $P);
    Ui::stranka($bid === 'nova' ? $nove[$b['typ']] : Bloky::NAZVY[$b['typ']] . ' – ' . $nz, $h, 'kat', true, ['id' => $id]);
}

/** Úkony časti stránky katalógu: blok-ulozit, blok-pridat, blok-zmazat (blok-vyssie a blok-nizsie sú kat-posun). */
function akcia_blok_kat(string $a): void
{
    $id = kat_p($_POST, 'kat'); $bid = kat_p($_POST, 'b');
    $D = Zmena::pracovne();
    [, $s, $e] = Katalog::naUpravu($D, $id);
    if ($e) Ui::presmeruj('katalog', [], $e, 'chyba');
    $popis = 'Katalóg: ' . Bloky::bezTucneho(Katalog::nazov($s));
    $spat = ['kat', ['id' => $id]];
    if ($a === 'blok-pridat') {
        $typ = kat_p($_POST, 'typ');
        if ($typ === 'vyrobky') Ui::presmeruj('kat-vyrobok', ['id' => $id, 'b' => 'nova', 'v' => 'nova']);
        if ($typ === 'znacky') Ui::presmeruj('kat-znacka', ['id' => $id, 'b' => 'nova', 'zn' => 'nova']);
        if (!in_array($typ, Katalog::NOVE, true)) Ui::presmeruj('kat', ['id' => $id], 'Tento druh obsahu sa tu nedá pridať.', 'chyba');
        Ui::presmeruj('blok', ['kat' => $id, 'b' => 'nova', 'typ' => $typ]);
    }
    if ($a === 'blok-ulozit') {
        $q = ['kat' => $id, 'b' => preg_match('/^([a-f0-9]{6}|nova)$/', $bid) ? $bid : ''] + ($bid === 'nova' ? ['typ' => kat_p($_POST, 'typ')] : []);
        $znova = function () use ($id, $bid) { $_SESSION['blok_formular'] = ['kat' => $id, 'b' => $bid, 'post' => array_intersect_key($_POST, array_flip(['nadpis', 'podnadpis', 'poznamka', 'text', 'velkost', 'poradie', 'r', 't', 'f', 'o', 'foto_popis', 'pdf_text']))]; };
        if (!isset($_POST['_cely'])) { $znova(); Ui::presmeruj('blok', $q, 'Formulár prišiel na server neúplný (priveľa polí naraz). Nič sa neuložilo.', 'chyba'); }
        [$X, $e, $nb] = Katalog::ulozBlok($D, $id, $bid, $_POST, $_FILES);
        if ($e) { if ($nb !== null) $znova(); Ui::presmeruj('blok', $q, $e, 'chyba'); }
        if ($e = Zmena::ulozKoncept($X, $popis, $spat)) { $znova(); Ui::presmeruj('blok', $q, preg_replace('/ Urobte úpravu znova\.$/u', '', $e) . ' To, čo ste napísali, ostalo vo formulári: skontrolujte to a uložte znova.', 'chyba'); }
        $var = Bloky::$upozornenia;
        if (($_POST['po'] ?? '') === 'nahlad') { if ($var) $_SESSION['varovania'] = $var; Ui::presmeruj('nahlad'); }
        Ui::presmeruj('kat', ['id' => $id], Ui::VETA_ULOZENE . ($var ? ' ' . implode(' ', $var) : ''));
    }
    if ($a === 'blok-zmazat') {
        [$X, $e] = Katalog::zmazBlok($D, $id, $bid, $_POST['verzia'] ?? -1);
        if (!$e) $e = Zmena::ulozKoncept($X, $popis, $spat);
        if ($e) Ui::presmeruj('kat', ['id' => $id], $e, 'chyba');
        Ui::presmeruj('kat', ['id' => $id], 'Časť stránky je odstránená. Na webe to bude, až keď ťuknete Pozrieť a zverejniť.');
    }
    Ui::presmeruj('kat', ['id' => $id]);
}

// ---------- výrobok ----------
function obrazovka_kat_vyrobok(): void
{
    $D = Zmena::pracovne();
    $s = kat_stranka_alebo_spat($D, kat_p($_GET, 'id'));
    $id = $s['id']; $bid = kat_p($_GET, 'b'); $vid = kat_p($_GET, 'v');
    $nz = Bloky::bezTucneho((string)$s['menu']);
    $b = null; $x = null;
    if ($bid !== 'nova') {
        [$j, $b] = Katalog::blok($s, $bid);
        if ($j === null || ($b['typ'] ?? '') !== 'vyrobky') Ui::presmeruj('kat', ['id' => $id], 'Táto časť stránky už neexistuje.', 'chyba');
    }
    if ($vid !== 'nova') {
        $k = $b ? Katalog::polozka($b, $vid) : null;
        if ($k === null) Ui::presmeruj('kat', ['id' => $id], 'Tento výrobok už neexistuje.', 'chyba');
        $x = $b['polozky'][$k];
    }
    $kl = $x ? 'r0' : 'n0';
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'kat-vyrobok' && ($f['id'] ?? '') === $id && ($f['v_id'] ?? '') === $vid ? $f : null;
    $c = fn(array $cesta, $d) => Ui::e(bf($P, array_merge(['v', $kl], $cesta), $d));
    $miesto = "kat:$id:$bid:$vid";
    $h = '<p class="vela">Stránka ' . Ui::e($nz) . '. ' . kat_pozriet($s, 'Pozrieť ↗') . '</p>';
    if (!$x) $h .= '<p class="pomocka"><b>Ako sa ukáže:</b> na stránke ' . Ui::e($nz) . ' pribudne ' . ($b ? 'na koniec časti Výrobky' : 'na koniec stránky') . ' karta výrobku: fotka, pod ňou názov, text, body a parametre.</p>';
    $h .= '<form id="f-vyrobok" method="post" action="' . Ui::e(Ui::url('kat-vyrobok', ['id' => $id, 'b' => $bid, 'v' => $vid])) . '" enctype="multipart/form-data">' . Ui::csrf()
        . '<input type="hidden" name="a" value="kat-vyrobok"><input type="hidden" name="id" value="' . Ui::e($id) . '"><input type="hidden" name="b" value="' . Ui::e($bid) . '"><input type="hidden" name="v_id" value="' . Ui::e($vid) . '"><input type="hidden" name="verzia" value="' . (int)$s['verzia'] . '">'
        . '<label class="pole"><span>Názov</span><input name="v[' . $kl . '][nazov]" value="' . $c(['nazov'], (string)($x['nazov'] ?? '')) . '"' . ($x ? '' : ' required') . '></label>';
    // fotky: uložené (popis, odstrániť) a nové (viac naraz)
    if ($x && $x['fotky']) {
        $h .= '<fieldset class="tabulka"><legend>Fotky</legend><div class="riadky-bloku">';
        foreach ($x['fotky'] as $j => $fo) {
            $pole = ($fo['zdroj'] ?? '') === 'sprava' || ($x['druh'] ?? '') === 'clanok' ? 'popis' : 'alt';
            $h .= bf_foto("r$j", "v[$kl][f][r$j]", $fo, bf($P, ['v', $kl, 'f', "r$j", 'popis'], (string)($fo[$pole] ?? '')), bf_zmazat($P, ['v', $kl, 'f', "r$j", 'zmazat']), 'Popis fotky', false);
        }
        $h .= '</div></fieldset>';
    }
    $h .= Ui::fotky('kf', $miesto, ['pridat' => $x && $x['fotky'] ? '+ Pridať ďalšie fotky' : '+ Pridať fotky', 'pomoc' => 'Môžete vybrať viac fotiek naraz.'])
        . Ui::text("v[$kl][text]", bf($P, ['v', $kl, 'text'], implode("\n\n", array_map(fn($t) => (string)($t['t'] ?? ''), $x['texty'] ?? []))), ['nadpis' => 'Text', 'riadky' => 5, 'tucne' => true, 'pomoc' => 'Odseky oddeľte prázdnym riadkom.'])
        . '<label class="pole"><span>Zoznam v bodoch (nepovinné)</span><textarea name="v[' . $kl . '][zoznam]" rows="3">' . $c(['zoznam'], implode("\n", $x['zoznam'] ?? [])) . '</textarea><small>Každý bod na nový riadok.</small></label>';
    $par = $x['parametre'] ?? [];
    $kluce = $P !== null ? array_values(array_filter(array_keys((array)($P['v'][$kl]['par'] ?? [])), fn($y) => is_string($y) && preg_match('/^[rn]\d{1,3}$/', $y))) : array_merge(array_map(fn($i) => "r$i", array_keys($par)), $par ? [] : ['n0']);
    $riadok = fn(string $j, string $n, string $hod, bool $z) => '<div class="blok-riadok param' . ($z ? ' zmazany' : '') . '" data-riadok><div class="dva-stlpce"><label class="pole"><span>Parameter</span><input name="v[' . $kl . '][par][' . $j . '][n]" value="' . Ui::e($n) . '"></label>'
        . '<label class="pole"><span>Hodnota</span><input name="v[' . $kl . '][par][' . $j . '][h]" value="' . Ui::e($hod) . '"></label></div>' . bf_tlacidla("v[$kl][par][$j][zmazat]", $z) . '</div>';
    $rows = [];
    foreach ($kluce as $j) {
        $sv = preg_match('/^r(\d+)$/', $j, $m) ? ($par[(int)$m[1]] ?? null) : null;
        $rows[] = $riadok($j, bf($P, ['v', $kl, 'par', $j, 'n'], (string)($sv[0] ?? '')), bf($P, ['v', $kl, 'par', $j, 'h'], (string)($sv[1] ?? '')), bf_zmazat($P, ['v', $kl, 'par', $j, 'zmazat']));
    }
    $h .= '<fieldset class="tabulka"><legend>Parametre (nepovinné)</legend>' . bf_zoznam('par-v', $rows, $riadok('__P__', '', '', false), bf_dalsi($kluce), '+ Ďalší parameter', '__P__') . '</fieldset>';
    $h .= '<fieldset class="tabulka"><legend>PDF</legend>';
    if ($x && $x['pdf']) { $h .= '<div class="riadky-bloku">'; foreach ($x['pdf'] as $j => $p) $h .= bf_pdf("r$j", "v[$kl][pdf][r$j]", $p, bf($P, ['v', $kl, 'pdf', "r$j", 'text'], (string)($p['text'] ?? '')), bf_zmazat($P, ['v', $kl, 'pdf', "r$j", 'zmazat']), false); $h .= '</div>'; }
    $h .= Ui::subory('kpdf', $miesto, ['nadpis' => 'Pridať PDF (technický list, leták)'])
        . '<label class="pole"><span>Text odkazu na nové PDF</span><input name="kpdf_text" value="' . Ui::e(is_string($P['kpdf_text'] ?? null) ? $P['kpdf_text'] : '') . '" placeholder="napr. Technický list (PDF)"><small>Ak necháte prázdne, odkaz bude mať názov výrobku.</small></label></fieldset>'
        . '<input type="hidden" name="_cely" value="1"></form>';
    if ($x) $h .= '<div class="skryt">' . Ui::tlacidlo('kat-vyrobok-zmazat', 'Odstrániť výrobok', 'nebezpecne siroke', ['id' => $id, 'b' => $bid, 'p' => $vid, 'verzia' => (int)$s['verzia']], 'kat-vyrobok', 'Výrobok zmizne zo stránky. Pokračovať?') . '</div>';
    $h .= Ui::ulozit(true, 'f-vyrobok');
    Ui::stranka($x ? Bloky::bezTucneho((string)($x['nazov'] ?? 'Výrobok')) : 'Nový výrobok', $h, $b ? 'blok' : 'kat', true, $b ? ['kat' => $id, 'b' => $bid] : ['id' => $id]);
}

function akcia_kat_vyrobok(string $a): void
{
    $id = kat_p($_POST, 'id'); $bid = kat_p($_POST, 'b'); $vid = kat_p($_POST, $a === 'kat-vyrobok' ? 'v_id' : 'p');
    if (!preg_match('/^([a-f0-9]{6}|nova)$/', $bid) || !preg_match('/^(v[a-f0-9]{6}|nova)$/', $vid)) Ui::presmeruj('katalog', [], 'Tento výrobok už neexistuje.', 'chyba');
    $D = Zmena::pracovne();
    [, $s, $e] = Katalog::naUpravu($D, $id);
    if ($e) Ui::presmeruj('katalog', [], $e, 'chyba');
    $popis = 'Katalóg: ' . Bloky::bezTucneho(Katalog::nazov($s));
    if ($a === 'kat-vyrobok-zmazat') {
        [$X, $e, $veta] = Katalog::zmazPolozku($D, $id, $bid, $vid, $_POST['verzia'] ?? -1);
        $zostal = $X !== $D && Katalog::blok(Katalog::naUpravu($X, $id)[1] ?? ['bloky' => []], $bid)[0] !== null;
        $spat = $zostal ? ['blok', ['kat' => $id, 'b' => $bid]] : ['kat', ['id' => $id]];
        if (!$e) $e = Zmena::ulozKoncept($X, $popis, $spat);
        if ($e) Ui::presmeruj('kat-vyrobok', ['id' => $id, 'b' => $bid, 'v' => $vid], $e, 'chyba');
        Ui::presmeruj($spat[0], $spat[1], $veta . ' Na webe to bude, až keď ťuknete Pozrieť a zverejniť.');
    }
    Bloky::$upozornenia = [];
    [$X, $e, $nid] = Katalog::vyrobok($D, $id, $bid, $vid, $_POST, $_FILES);
    $q = ['id' => $id, 'b' => $bid, 'v' => $vid];
    $bNovy = $bid;
    if (!$e && $bid === 'nova') { $sx = Katalog::naUpravu($X, $id)[1]; $bNovy = end($sx['bloky'])['id']; }
    uloz_a_nahlad($X, $e, $popis, 'kat-vyrobok', $e ? $q : ['id' => $id, 'b' => $bNovy, 'v' => $nid], Bloky::$upozornenia, null, ['blok', ['kat' => $id, 'b' => $bNovy]]);
}

// ---------- karta značky ----------
function obrazovka_kat_znacka(): void
{
    $D = Zmena::pracovne();
    $s = kat_stranka_alebo_spat($D, kat_p($_GET, 'id'));
    $id = $s['id']; $bid = kat_p($_GET, 'b'); $zid = kat_p($_GET, 'zn');
    $nz = Bloky::bezTucneho((string)$s['menu']);
    $b = null; $x = null;
    if ($bid !== 'nova') {
        [$j, $b] = Katalog::blok($s, $bid);
        if ($j === null || ($b['typ'] ?? '') !== 'znacky') Ui::presmeruj('kat', ['id' => $id], 'Táto časť stránky už neexistuje.', 'chyba');
    }
    if ($zid !== 'nova') {
        $k = $b ? Katalog::polozka($b, $zid) : null;
        if ($k === null) Ui::presmeruj('kat', ['id' => $id], 'Táto karta značky už neexistuje.', 'chyba');
        $x = $b['polozky'][$k];
    }
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'kat-znacka' && ($f['id'] ?? '') === $id && ($f['zn'] ?? '') === $zid ? $f : null;
    $v = fn(string $k, $d) => Ui::e(is_string($P[$k] ?? null) ? $P[$k] : Bloky::naFormular((string)$d));
    $miesto = "kat:$id:$bid:" . ($x ? $zid : 'nova');
    $h = '<p class="vela">Stránka ' . Ui::e($nz) . '. ' . kat_pozriet($s, 'Pozrieť ↗') . '</p>'
       . '<form id="f-znacka" method="post" action="' . Ui::e(Ui::url('kat-znacka', ['id' => $id, 'b' => $bid, 'zn' => $zid])) . '" enctype="multipart/form-data">' . Ui::csrf()
       . '<input type="hidden" name="a" value="kat-znacka"><input type="hidden" name="id" value="' . Ui::e($id) . '"><input type="hidden" name="b" value="' . Ui::e($bid) . '"><input type="hidden" name="zn" value="' . Ui::e($zid) . '"><input type="hidden" name="verzia" value="' . (int)$s['verzia'] . '">'
       . '<label class="pole"><span>Názov značky</span><input name="nazov" value="' . $v('nazov', $x['nazov'] ?? '') . '" maxlength="150" required></label>'
       . '<label class="pole"><span>Krátky popis</span><textarea name="popis" rows="3" data-pocitadlo data-max="600">' . $v('popis', $x['popis'] ?? '') . '</textarea><small>Jedna veta na karte. Prázdne = karta ukáže hneď celý text Čo predávame.</small></label>'
       . '<label class="pole"><span>Čo predávame</span><textarea name="sortiment" rows="5" data-pocitadlo data-max="2000">' . $v('sortiment', $x['sortiment'] ?? '') . '</textarea><small>Pri krátkom popise sa ukáže po ťuknutí na Celý sortiment.</small></label>';
    foreach (['foto' => ['zf', 'Fotka', 'Odstrániť fotku'], 'logo' => ['zl', 'Logo', 'Odstrániť logo']] as $kde => [$pole, $nad, $zm]) {
        $o = $x[$kde] ?? null;
        $h .= '<fieldset class="pole"><legend>' . $nad . '</legend>';
        if (is_array($o)) $h .= '<figure class="nahlad-letaku"><img src="../' . Ui::e(Miesto::nahlad($o)) . '" alt="" width="120" loading="lazy"><figcaption>Teraz na karte</figcaption></figure>'
            . '<label class="prepinac"><input type="checkbox" name="' . $kde . '_zmazat" value="1"' . (!empty($P[$kde . '_zmazat']) ? ' checked' : '') . '> <span>' . $zm . '</span></label>';
        $h .= Ui::fotka($pole, "$miesto-$kde", ['nadpis' => is_array($o) ? 'Iná z telefónu alebo počítača' : 'Z telefónu alebo počítača', 'pomoc' => $kde === 'logo' ? 'Logo na bielom pozadí.' : '']) . '</fieldset>';
    }
    $akt = is_string($P['stranka'] ?? null) ? $P['stranka'] : (string)($x['stranka'] ?? '');
    $h .= '<label class="pole"><span>Stránka značky v katalógu</span><select name="stranka"><option value="">Bez odkazu</option>';
    foreach (Katalog::moznosti($D) as $p => $mz) if ($p !== $s['cesta']) $h .= '<option value="' . Ui::e($p) . '"' . ($p === $akt ? ' selected' : '') . '>' . str_repeat('– ', max(0, $mz[1] - 1)) . Ui::e(Katalog::nazovVyberu($mz)) . '</option>';
    $h .= '</select><small>Tlačidlo Podrobnosti a výrobky na karte.</small></label>'
        . '<label class="pole"><span>Web výrobcu</span><input name="web" inputmode="url" autocomplete="off" autocapitalize="off" spellcheck="false" value="' . $v('web', $x['web'] ?? '') . '" placeholder="www.vyrobca.sk"><small>Stačí napríklad www.vyrobca.sk. Prázdne = bez odkazu.</small></label>'
        . '<input type="hidden" name="_cely" value="1"></form>';
    if ($x) $h .= '<div class="skryt">' . Ui::tlacidlo('kat-znacka-zmazat', 'Odstrániť kartu značky', 'nebezpecne siroke', ['id' => $id, 'b' => $bid, 'p' => $zid, 'verzia' => (int)$s['verzia']], 'kat-znacka', 'Karta značky zmizne zo stránky. Pokračovať?') . '</div>';
    $h .= Ui::ulozit(true, 'f-znacka');
    Ui::stranka($x ? Bloky::bezTucneho((string)$x['nazov']) : 'Nová karta značky', $h, $b ? 'blok' : 'kat', true, $b ? ['kat' => $id, 'b' => $bid] : ['id' => $id]);
}

function akcia_kat_znacka(string $a): void
{
    $id = kat_p($_POST, 'id'); $bid = kat_p($_POST, 'b'); $zid = kat_p($_POST, $a === 'kat-znacka' ? 'zn' : 'p');
    if (!preg_match('/^([a-f0-9]{6}|nova)$/', $bid) || !preg_match('/^(z[a-f0-9]{6}|nova)$/', $zid)) Ui::presmeruj('katalog', [], 'Táto karta značky už neexistuje.', 'chyba');
    $D = Zmena::pracovne();
    [, $s, $e] = Katalog::naUpravu($D, $id);
    if ($e) Ui::presmeruj('katalog', [], $e, 'chyba');
    $popis = 'Katalóg: ' . Bloky::bezTucneho(Katalog::nazov($s));
    if ($a === 'kat-znacka-zmazat') {
        [$X, $e, $veta] = Katalog::zmazPolozku($D, $id, $bid, $zid, $_POST['verzia'] ?? -1);
        $zostal = $X !== $D && Katalog::blok(Katalog::naUpravu($X, $id)[1] ?? ['bloky' => []], $bid)[0] !== null;
        $spat = $zostal ? ['blok', ['kat' => $id, 'b' => $bid]] : ['kat', ['id' => $id]];
        if (!$e) $e = Zmena::ulozKoncept($X, $popis, $spat);
        if ($e) Ui::presmeruj('kat-znacka', ['id' => $id, 'b' => $bid, 'zn' => $zid], $e, 'chyba');
        Ui::presmeruj($spat[0], $spat[1], $veta . ' Na webe to bude, až keď ťuknete Pozrieť a zverejniť.');
    }
    [$X, $e, $nid] = Katalog::znacka($D, $id, $bid, $zid, $_POST, $_FILES);
    $bNovy = $bid;
    if (!$e && $bid === 'nova') { $sx = Katalog::naUpravu($X, $id)[1]; $bNovy = end($sx['bloky'])['id']; }
    uloz_a_nahlad($X, $e, $popis, 'kat-znacka', $e ? ['id' => $id, 'b' => $bid, 'zn' => $zid] : ['id' => $id, 'b' => $bNovy, 'zn' => $nid], [], null, ['blok', ['kat' => $id, 'b' => $bNovy]]);
}

// ---------- pás značiek na úvode ----------
function obrazovka_kat_pas(): void
{
    $D = Zmena::pracovne();
    $pas = Vykreslenie::katalog($D)['uvod']['znacky_pas'] ?? null;
    if (!is_array($pas)) Ui::presmeruj('katalog', [], Katalog::VETA_NEPRIPRAVENY, 'chyba');
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'kat-pas' ? $f : null;
    $h = '<p class="vela">Logá značiek, ktoré na úvode pomaly bežia dookola. Poradie zmeníte šípkami ↑ ↓. <a href="' . Ui::e(Ui::web('index.html')) . '" target="_blank" rel="noopener">Pozrieť úvod ↗</a></p>'
       . '<form id="f-pas" method="post" action="' . Ui::e(Ui::url('kat-pas')) . '" enctype="multipart/form-data">' . Ui::csrf() . '<input type="hidden" name="a" value="kat-pas"><div class="riadky-bloku">';
    foreach ($pas as $i => $x) {
        [$src] = Vykreslenie::logo_pasu($x['logo']);
        $z = bf_zmazat($P, ['zmazat', "r$i"]);
        $h .= '<div class="blok-riadok foto' . ($z ? ' zmazany' : '') . '" data-riadok><input type="hidden" name="poradie[]" value="r' . $i . '"><img src="../' . Ui::e($src) . '" alt="" width="96" height="48" loading="lazy" class="logo-nahlad"><b>' . Ui::e(Bloky::bezTucneho((string)$x['nazov'])) . '</b>'
            . bf_tlacidla("zmazat[r$i]", $z) . '</div>';
    }
    $h .= '</div><h2>Pridať značku</h2>';
    $v = array_column($pas, 'z');
    $karty = array_filter(Katalog::kartySLogom($D), fn($z) => !in_array($z, $v, true), ARRAY_FILTER_USE_KEY);
    if ($karty) {
        $h .= '<label class="pole"><span>Z kariet značiek v katalógu</span><select name="pridat_z"><option value="">Nepridávať</option>';
        foreach ($karty as $z => [$n]) $h .= '<option value="' . Ui::e($z) . '">' . Ui::e($n) . '</option>';
        $h .= '</select><small>Pridá sa na koniec s logom z karty značky.</small></label>';
    }
    $h .= '<p class="pomocka">Alebo nové logo z telefónu alebo počítača:</p>' . Ui::fotka('pas_logo', 'znacky:pas', ['nadpis' => 'Logo', 'pomoc' => 'Logo na bielom pozadí.'])
        . '<label class="pole"><span>Názov značky k novému logu</span><input name="pas_nazov" value="' . Ui::e(is_string($P['pas_nazov'] ?? null) ? $P['pas_nazov'] : '') . '" maxlength="80"></label></form>' . Ui::ulozit(true, 'f-pas');
    Ui::stranka('Pás značiek na úvode', $h, 'katalog');
}

function akcia_kat_pas(): void
{
    [$D, $e, $var] = Katalog::pas(Zmena::pracovne(), $_POST, $_FILES);
    uloz_a_nahlad($D, $e, 'Pás značiek na úvode', 'kat-pas', [], $var);
}

// ---------- veta pod výrobkami, text pod dlaždicami, päta ----------
function obrazovka_kat_texty(): void
{
    $D = Zmena::pracovne();
    $K = Vykreslenie::katalog($D);
    if (!$K) Ui::presmeruj('katalog', [], Katalog::VETA_NEPRIPRAVENY, 'chyba');
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'kat-texty' ? $f : null;
    $v = fn(string $k, $d) => Ui::e(is_string($P[$k] ?? null) ? $P[$k] : (string)$d);
    $pata = is_string($P['pata'] ?? null) ? (int)$P['pata'] : (int)$K['pata'];
    $h = '<form method="post" action="' . Ui::e(Ui::url('kat-texty')) . '">' . Ui::csrf() . '<input type="hidden" name="a" value="kat-texty">'
       . '<label class="pole"><span>Veta pod výrobkami</span><textarea name="cta_veta" rows="3" data-pocitadlo data-max="300">' . $v('cta_veta', $K['cta_veta']) . '</textarea><small>Na konci každej stránky katalógu, nad tlačidlami Zavolať a Napísať.</small></label>'
       . '<label class="pole"><span>Text pod dlaždicami katalógu</span><textarea name="sortiment" rows="6" data-pocitadlo data-max="2000">' . $v('sortiment', $K['uvod']['sortiment'] ?? '') . '</textarea><small>Na stránke Katalóg pod dlaždicami kategórií.</small></label>'
       . '<label class="pole"><span>Kategórií v päte</span><select name="pata">';
    for ($n = 3; $n <= 15; $n++) $h .= '<option value="' . $n . '"' . ($n === $pata ? ' selected' : '') . '>' . $n . '</option>';
    $h .= '</select><small>Prvých toľko kategórií je v päte každej stránky, pod nimi Celý katalóg.</small></label>' . Ui::ulozit() . '</form>';
    Ui::stranka('Texty katalógu', $h, 'katalog');
}

function akcia_kat_texty(): void
{
    [$D, $e] = Katalog::texty(Zmena::pracovne(), $_POST);
    uloz_a_nahlad($D, $e, 'Katalóg: texty', 'kat-texty');
}
