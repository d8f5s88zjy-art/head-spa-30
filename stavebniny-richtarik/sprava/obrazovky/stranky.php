<?php
// Obrazovky opravy 4, etapy 3: vrch hlavných stránok (malý nápis, nadpis, veta, veľká fotka hore), fotky na pevných
// miestach stránok (Kontakt, O nás, Doprava, Služby) a albumy galérie (premenovať, fotky, poradie, odstrániť, nový album).
// Údaje mení ObsahStranok; Miesto pozná kľúče hlava:<kód> a foto:<miesto> (hárok fotky: vymeniť, popis).
defined('SPRAVA') || exit;

// ---------- vrch hlavných stránok ----------
function obrazovka_hlava(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $hlavy = ObsahStranok::hlavy($D);
    if (!$hlavy) Ui::presmeruj('dalsie', [], ObsahStranok::VETA_NEPRIPRAVENE, 'var');
    $kod = (string)($_GET['p'] ?? '');
    if (!isset($hlavy[$kod])) {
        $h = '<p class="vela">Vrch hlavných stránok: malý nápis, nadpis, veta pod ním a veľká fotka. Ťuknite na stránku, ktorú chcete zmeniť.</p><ul class="zoznam bloky">';
        foreach ($hlavy as $k => $p) {
            $hl = Vykreslenie::hlava($D, $p);
            $h .= '<li><a class="riadok" href="' . Ui::e(Ui::url('hlava', ['p' => $k])) . '"><b>' . Ui::e(Kontrola::nazovStranky($p, $DK)) . '</b><small>' . Ui::e((string)$hl['h1'])
                . ($hl['foto'] === null ? ' · bez veľkej fotky' : '') . '</small></a><a class="tl maly" href="' . Ui::e(Ui::url('hlava', ['p' => $k])) . '">Upraviť</a></li>';
        }
        Ui::stranka('Vrch stránok', $h . '</ul>', 'dalsie');
    }
    $p = $hlavy[$kod];
    $hl = Vykreslenie::hlava($D, $p);
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'hlava' && ($f['p'] ?? '') === $kod ? $f : null;
    $v = fn(string $k, string $d) => Ui::e(is_string($P[$k] ?? null) ? $P[$k] : $d);
    $auto = Vykreslenie::hlava_auto($DK, $p);
    $nz = Kontrola::nazovStranky($p, $DK);
    $h = '<p class="vela">Stránka ' . Ui::e($nz) . '. <a href="' . Ui::e(Ui::web($p)) . '" target="_blank" rel="noopener">Pozrieť stránku ↗</a></p>'
       . '<form method="post" action="' . Ui::e(Ui::url('hlava', ['p' => $kod])) . '" enctype="multipart/form-data">' . Ui::csrf() . '<input type="hidden" name="a" value="hlava"><input type="hidden" name="p" value="' . Ui::e($kod) . '">'
       . '<label class="pole"><span>Malý nápis nad nadpisom</span><input name="nad" value="' . $v('nad', (string)$hl['nad']) . '" data-pocitadlo data-max="40"></label>'
       . '<label class="pole"><span>Nadpis</span><input name="h1" value="' . $v('h1', (string)$hl['h1']) . '" data-pocitadlo data-max="45"><small>2 až 7 slov. Každá stránka má iný nadpis.</small></label>';
    $lede = is_string($hl['lede']) && $hl['lede'] !== 'auto' ? $hl['lede'] : '';
    if ($auto !== null) {
        $jeAuto = $P !== null ? !empty($P['lede_auto']) : $hl['lede'] === 'auto';
        $h .= '<fieldset class="tabulka"><legend>Veta pod nadpisom</legend><label class="prepinac"><input type="checkbox" name="lede_auto" value="1"' . ($jeAuto ? ' checked' : '') . '> <span>Ako doteraz, skladá sa sama</span></label>'
            . '<p class="pomocka">Teraz: „' . Ui::e(html_entity_decode(strip_tags($auto), ENT_QUOTES, 'UTF-8')) . '“</p>'
            . '<label class="pole"><span>Vlastná veta</span><textarea name="lede" rows="3" data-pocitadlo data-max="250">' . $v('lede', $lede) . '</textarea><small>Platí, keď nie je zaškrtnuté Ako doteraz. Prázdne = bez vety.</small></label></fieldset>';
    } else $h .= '<label class="pole"><span>Veta pod nadpisom</span><textarea name="lede" rows="3" data-pocitadlo data-max="250">' . $v('lede', $lede) . '</textarea><small>Prázdne = bez vety.</small></label>';
    // veľká fotka hore: nahratá (hárok fotky), z pripravených, alebo bez fotky
    $K = Nastavenie::konstanty();
    $foto = $hl['foto'] ?? null; $nahrata = Miesto::jeNahrata($foto);
    $h .= '<fieldset class="pole velka-fotka"><legend>Veľká fotka hore</legend>';
    $mriezka = $nahrata ? [['id' => Miesto::idFotky($foto), 'src' => Miesto::nahlad($foto), 'popis' => (string)($foto['popis'] ?? ''), 'pos' => (string)($foto['pos'] ?? '')]] : [];
    if (is_string($foto) && isset($K['hlavicky'][$foto])) $h .= '<figure class="nahlad-letaku"><img src="../' . Ui::e($K['hlavicky'][$foto]['nahlad']) . '" alt="Súčasná veľká fotka hore" width="160" height="120" loading="lazy"><figcaption>Teraz na stránke (pripravená fotka)</figcaption></figure>';
    elseif ($foto === null) $h .= '<p class="pomocka">Stránka je teraz bez veľkej fotky hore.</p>';
    $akt = $P !== null && is_string($P['hlavicka'] ?? null) ? $P['hlavicka'] : ($nahrata ? 'ponechat' : (is_string($foto) ? $foto : ''));
    $h .= Ui::fotka('hlava_foto', 'hlava:' . $kod, ['nadpis' => $nahrata ? 'Iná fotka z telefónu alebo počítača' : 'Fotka z telefónu alebo počítača', 'pomoc' => 'Najlepšia je fotka na šírku. Na telefóne z nej web ukáže výrez.', 'fotky' => $mriezka])
        . '<details class="vnutri pripravene"><summary>Vybrať z pripravených fotiek (' . count($K['hlavicky']) . ') alebo bez fotky</summary>'
        . ($nahrata ? '<label class="prepinac"><input type="radio" name="hlavicka" value="ponechat"' . ($akt === 'ponechat' ? ' checked' : '') . '> <span>Nechať nahratú fotku</span></label>' : '')
        . vyber_hlavicky($akt, true) . '</details></fieldset>';
    $h .= Ui::ulozit() . '</form>';
    Ui::stranka('Vrch stránky ' . $nz, $h, 'hlava');
}

function akcia_hlava(): void
{
    $kod = (string)($_POST['p'] ?? '');
    if (!isset(ObsahStranok::HLAVY[$kod])) Ui::presmeruj('hlava', [], 'Stránka neexistuje.', 'chyba');
    [$D, $e, $var] = ObsahStranok::hlava(Zmena::pracovne(), $kod, $_POST, $_FILES);
    uloz_a_nahlad($D, $e, 'Vrch stránky ' . Kontrola::nazovStranky(ObsahStranok::HLAVY[$kod], Zmena::sKonstantami(Zmena::pracovne())), 'hlava', ['p' => $kod], $var, null, ['hlava', []]);
}

// ---------- fotky na pevných miestach stránok ----------
function obrazovka_fotky_stranok(): void
{
    $D = Zmena::pracovne();
    $miesta = array_filter(ObsahStranok::FOTKY, fn($x, $k) => ObsahStranok::fotkaMiesta($D, $k) !== null, ARRAY_FILTER_USE_BOTH);
    if (!$miesta) Ui::presmeruj('dalsie', [], ObsahStranok::VETA_NEPRIPRAVENE, 'var');
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $h = '<p class="vela">Fotky na stránkach Kontakt, O nás, Doprava a Služby. Novú fotku vyberiete z telefónu alebo počítača. Na stránke bude na mieste tej terajšej.</p>';
    foreach ($miesta as $k => [$nazov, $p, $nzS]) {
        $st = ObsahStranok::fotkaMiesta($D, $k);
        $nahrata = ($st['zdroj'] ?? '') === 'sprava';
        $src = $nahrata ? Miesto::nahlad($st) : '';
        if (!$nahrata) foreach ($st['img'] ?? [] as $a) if ($a[0] === 'src') $src = (string)$a[1];
        $P = is_array($f) && ($f['a'] ?? '') === 'foto-miesto' && ($f['miesto'] ?? '') === $k ? $f : null;
        $h .= '<h2 id="miesto-' . Ui::e($k) . '">' . Ui::e($nzS . ': ' . $nazov) . ' <a class="maly-odkaz" href="' . Ui::e(Ui::web($p)) . '" target="_blank" rel="noopener">pozrieť ↗</a></h2>'
            . '<form method="post" action="index.php?s=fotky-stranok" enctype="multipart/form-data">' . Ui::csrf() . '<input type="hidden" name="a" value="foto-miesto"><input type="hidden" name="miesto" value="' . Ui::e($k) . '">';
        if ($nahrata) $h .= Ui::fotka('foto', 'foto:' . $k, ['nadpis' => 'Iná fotka z telefónu alebo počítača', 'fotky' => [['id' => Miesto::idFotky($st), 'src' => $src, 'popis' => (string)($st['popis'] ?? ''), 'pos' => (string)($st['pos'] ?? '')]]]);
        else $h .= ($src !== '' ? '<figure class="nahlad-letaku"><img src="../' . Ui::e($src) . '" alt="" width="160" height="120" loading="lazy"><figcaption>Teraz na stránke</figcaption></figure>' : '')
                 . Ui::fotka('foto', 'foto:' . $k, ['nadpis' => 'Nová fotka z telefónu alebo počítača']);
        $h .= '<label class="pole"><span>Čo je na fotke</span><input name="popis" value="' . Ui::e(is_string($P['popis'] ?? null) ? $P['popis'] : ObsahStranok::popisMiesta($st)) . '" data-pocitadlo data-max="160"><small>Čítajú ho nevidiaci a Google.</small></label>'
            . Ui::ulozit(false) . '</form>';
    }
    Ui::stranka('Fotky na stránkach', $h, 'dalsie');
}

function akcia_foto_miesto(): void
{
    $k = (string)($_POST['miesto'] ?? '');
    if (!isset(ObsahStranok::FOTKY[$k])) Ui::presmeruj('fotky-stranok', [], 'Toto miesto na stránke neexistuje.', 'chyba');
    [$D, $e, $var] = ObsahStranok::fotka(Zmena::pracovne(), $k, $_POST, $_FILES);
    uloz_a_nahlad($D, $e, 'Fotka na stránke ' . ObsahStranok::FOTKY[$k][2], 'fotky-stranok', [], $var, null, ['fotky-stranok', []]);
}

// ---------- albumy galérie ----------
/** Zoznam albumov majiteľa na obrazovke Galéria: karta s počtom fotiek, poradie a formulár Nový album. */
function galeria_albumy_majitela(array $D, array $DK): string
{
    if (empty($D['galeria']['dalsie_albumy'])) return '';
    $al = ObsahStranok::albumyMajitela($D);
    $h = '<h2 id="albumy">Albumy</h2><p class="pomocka">Albumy na stránke Galéria pod fotkami predajne. Ťuknite na album: názov, fotky, odstránenie.</p><ul class="zoznam bloky">';
    foreach ($al as $i => $a) {
        $vid = count(array_filter($a['fotky'], fn($x) => Vykreslenie::fotka_na_webe($DK, $x)));
        $tl = fn(string $ukon, string $znak, string $nazov, bool $ok) => $ok ? '<form method="post" action="index.php?s=galeria" class="inline">' . Ui::csrf() . '<input type="hidden" name="a" value="album-' . $ukon . '"><input type="hidden" name="id" value="' . Ui::e($a['id']) . '"><button class="tl maly" type="submit" aria-label="' . Ui::e($nazov . ': ' . $a['nadpis']) . '">' . $znak . '</button></form>' : '';
        $h .= '<li><a class="riadok" href="' . Ui::e(Ui::url('album', ['id' => $a['id']])) . '"><b>' . Ui::e($a['nadpis']) . '</b><small>' . Ui::e(Vykreslenie::fotografie($vid) . ' na webe' . ($vid === 0 ? ' (album sa ukáže s prvou fotkou)' : '')) . '</small></a>'
            . $tl('vyssie', '↑', 'Vyššie', $i > 0) . $tl('nizsie', '↓', 'Nižšie', $i < count($al) - 1) . '</li>';
    }
    return $h . '</ul><details class="nova-tabulka"><summary>+ Nový album</summary><form method="post" action="index.php?s=galeria">' . Ui::csrf() . '<input type="hidden" name="a" value="album-novy">'
        . '<label class="pole"><span>Názov albumu</span><input name="nadpis" data-pocitadlo data-max="60" placeholder="napr. Výstava Agrokomplex 2027"></label>'
        . '<button class="tl hlavne siroke" type="submit">Vytvoriť album</button><p class="pomocka">Fotky pridáte hneď potom.</p></form></details>';
}

function obrazovka_album(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $id = (string)($_GET['id'] ?? '');
    $a = null;
    foreach (ObsahStranok::albumyMajitela($D) as $x) if ($x['id'] === $id) $a = $x;
    if ($a === null) Ui::presmeruj('galeria', [], 'Album neexistuje.', 'chyba');
    $m = Miesto::najdi($D, 'galeria:' . $id);
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && in_array($f['a'] ?? '', ['album-nazov', 'album-zmazat'], true) ? $f : null;
    $h = '<p class="vela">Album na stránke <a href="' . Ui::e(Ui::web('galeria/index.html')) . '" target="_blank" rel="noopener">Galéria ↗</a>.</p>'
       . '<form method="post" action="index.php?s=album&amp;id=' . Ui::e(rawurlencode($id)) . '">' . Ui::csrf() . '<input type="hidden" name="a" value="album-nazov"><input type="hidden" name="id" value="' . Ui::e($id) . '">'
       . '<label class="pole"><span>Názov albumu</span><input name="nadpis" value="' . Ui::e(is_string($P['nadpis'] ?? null) ? $P['nadpis'] : $a['nadpis']) . '" data-pocitadlo data-max="60"></label>'
       . Ui::ulozit(false) . '</form>'
       . '<h2>Fotky</h2><form method="post" action="index.php?s=galeria" enctype="multipart/form-data" class="nove-fotky">' . Ui::csrf() . '<input type="hidden" name="a" value="fotky-pridat"><input type="hidden" name="miesto" value="' . Ui::e($m['kluc']) . '">'
       . Ui::fotky('foto', $m['kluc'], ['fotky' => fotky_mriezky($DK, $m), 'povinne' => true, 'pomoc' => 'Môžete vybrať viac fotiek naraz. Nové fotky idú na začiatok albumu.'])
       . Ui::ulozit() . '</form>'
       . '<h2>Odstrániť album</h2><form method="post" action="index.php?s=album&amp;id=' . Ui::e(rawurlencode($id)) . '">' . Ui::csrf() . '<input type="hidden" name="a" value="album-zmazat"><input type="hidden" name="id" value="' . Ui::e($id) . '">'
       . '<label class="prepinac"><input type="checkbox" name="potvrdit" value="1"> <span>Áno, odstrániť album „' . Ui::e($a['nadpis']) . '“ aj s fotkami (' . count($a['fotky']) . ')</span></label>'
       . '<button class="tl druhe siroke" type="submit" name="po" value="nahlad">Odstrániť album</button><p class="pomocka">Pred zverejnením ho ešte uvidíte v náhľade. Vrátiť sa dá v Zmenách.</p></form>';
    Ui::stranka('Album ' . $a['nadpis'], $h, 'galeria', true, [], null);
}

function akcia_album(string $a): void
{
    $ukon = substr($a, 6);
    $D0 = Zmena::pracovne();
    if ($ukon === 'novy') {
        [$D, $e, $id] = ObsahStranok::albumNovy($D0, $_POST);
        if ($e) { $_SESSION['formular'] = $_POST; Ui::presmeruj('galeria', [], $e, 'chyba'); }
        if ($e = Zmena::ulozKoncept($D, 'Nový album v galérii', ['album', ['id' => $id]])) Ui::presmeruj('galeria', [], $e, 'chyba');
        Ui::presmeruj('album', ['id' => $id], 'Album je vytvorený. Pridajte doň fotky.');
    }
    $id = (string)($_POST['id'] ?? '');
    [$D, $e] = ObsahStranok::album($D0, $ukon, $id, $_POST);
    if (in_array($ukon, ['vyssie', 'nizsie'], true)) {
        if (!$e && !Pomocne::rovnake($D, $D0) && ($e = Zmena::ulozKoncept($D, 'Poradie albumov v galérii', ['galeria', []]))) Ui::presmeruj('galeria', [], $e, 'chyba');
        Ui::presmeruj('galeria', [], $e, $e ? 'chyba' : 'ok');
    }
    if ($ukon === 'zmazat') uloz_a_nahlad($D, $e, 'Odstránený album v galérii', $e ? 'album' : 'galeria', $e ? ['id' => $id] : [], [], null, ['galeria', []]);
    uloz_a_nahlad($D, $e, 'Názov albumu v galérii', 'album', ['id' => $id], [], null, ['album', ['id' => $id]]);
}
