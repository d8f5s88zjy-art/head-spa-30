<?php
// Obrazovky úprav obsahu: otváracie hodiny, akcie (zoznam, úprava, nová akcia), cenník akcií a letáky.
defined('SPRAVA') || exit;

/** Uloží úpravu do zmien, ktoré čakajú na zverejnenie. Tlačidlo „Pozrieť a zverejniť“ (pole po = nahlad, aj bez poľa)
 *  otvorí náhľad, „Uložiť a zmeniť ešte niečo“ (po = spat) vráti tam, odkiaľ sa úprava otvorila: obrazovka z kódu
 *  odkiaľ (Ui::odkial – Domov, Ďalšie stránky, Pridať fotky…), inak $poUlozeni = [obrazovka, parametre], inak $spat,
 *  kam vedie aj chyba a „Späť k úprave“ z náhľadu (s kódom odkiaľ, aby jej ‹ Späť viedlo ďalej tam). $hotovo: veta po
 *  uložení. */
function uloz_a_nahlad(array $D, ?string $chyba, string $popis, string $spat, array $q = [], array $varovania = [], ?string $hotovo = null, ?array $poUlozeni = null): void
{
    if ($chyba) { $_SESSION['formular'] = $_POST; Ui::presmeruj($spat, $q, $chyba, 'chyba'); }
    $od = Ui::odkialKod();
    if ($e = Zmena::ulozKoncept($D, $popis, [$spat, $q + ($od !== '' ? ['z' => $od] : [])])) {   // S3: Späť z náhľadu vedie sem
        // úprava sa neuložila (napr. medzitým ju zmenilo iné okno alebo zariadenie): polia, ktoré majiteľ zmenil, vráti
        // sprava.js do formulára, ktorý už ukazuje aktuálny stav – ostatné polia ostanú aktuálne, takže druhé odoslanie
        // cudziu zmenu neprepíše. Vybraná fotka alebo PDF ostane vybrané (Nahravky: značka platí ďalej).
        $polia = formular_zmenene();
        if ($polia) {
            $_SESSION['obnovit'] = ['a' => (string)($_POST['a'] ?? ''), 'kluc' => array_filter(array_intersect_key($_POST, array_flip(['id', 'b', 'album', 'foto', 'i', 'miesto'])), 'is_string'), 'polia' => $polia];
            $e = preg_replace('/ Urobte úpravu znova\.$/u', '', $e) . ' To, čo ste zmenili, ostalo vo formulári: skontrolujte to a odošlite znova.';
        }
        Ui::presmeruj($spat, $q, $e, 'chyba');
    }
    unset($_SESSION['formular']);
    if (($_POST['po'] ?? '') === 'spat') {
        [$ks, $kq] = Ui::odkial() ?? $poUlozeni ?? [$spat, $q];
        Ui::presmeruj($ks, $kq, ($hotovo ?? Ui::VETA_ULOZENE) . ($varovania ? ' ' . implode(' ', $varovania) : ''));
    }
    if ($varovania) $_SESSION['varovania'] = $varovania;
    Ui::presmeruj('nahlad');
}

/** Polia, ktoré majiteľ vo formulári zmenil (mená posiela sprava.js v poli _zmenene), s odoslanými hodnotami; null =
 *  nezaškrtnuté políčko. Súbory a polia s [] na konci sa nevracajú. */
function formular_zmenene(): array
{
    $von = [];
    foreach (explode("\n", (string)($_POST['_zmenene'] ?? '')) as $meno) {
        if (count($von) >= 300 || !preg_match('/^[a-z_][a-z0-9_]{0,40}(\[[a-z0-9_]{1,40}\]){0,4}$/i', $meno)) continue;
        $v = $_POST;
        foreach (preg_split('/[\[\]]+/', rtrim($meno, ']')) as $k) $v = is_array($v) && array_key_exists($k, $v) ? $v[$k] : null;
        if ($v === null || is_string($v)) $von[$meno] = $v;
    }
    return $von;
}

function form_hodnota(string $k, $pred)
{
    return $_SESSION['formular'][$k] ?? $pred;
}

// ---------- otváracie hodiny ----------
function obrazovka_hodiny(): void
{
    $D = Zmena::pracovne();
    $dni = [];
    foreach ($D['firma']['hodiny'] as $s) foreach ($s['dni'] as $d) $dni[$d] = [$s['od'], $s['do']];
    $h = '<p class="vela">Zaškrtnite dni, keď je predajňa otvorená, a nastavte čas. Zmena sa ukáže v päte na všetkých stránkach, na Kontakte, na úvode, v Častých otázkach aj v údajoch pre Google.</p>'
       . '<p class="teraz">Teraz na webe: <b>' . Ui::e(implode(', ', array_map(fn($r) => $r['kratko'] . ' ' . $r['cas'], Vykreslenie::hodiny_riadky(Zmena::zive())))) . '</b></p>'
       . '<form method="post" action="index.php?s=hodiny" class="hodiny">' . Ui::csrf() . '<input type="hidden" name="a" value="hodiny">';
    for ($d = 1; $d <= 7; $d++) {
        $o = isset($dni[$d]);
        $h .= '<fieldset class="den"><legend>' . Vykreslenie::DNI_DLHO[$d] . '</legend><label class="prepinac"><input type="checkbox" name="den[' . $d . '][otvorene]" value="1"' . ($o ? ' checked' : '') . '> <span>Otvorené</span></label>'
            . '<label class="cas"><span>od</span><input type="time" name="den[' . $d . '][od]" value="' . Ui::e($o ? $dni[$d][0] : '07:00') . '" step="900"></label>'
            . '<label class="cas"><span>do</span><input type="time" name="den[' . $d . '][do]" value="' . Ui::e($o ? $dni[$d][1] : '16:00') . '" step="900"></label></fieldset>';
    }
    $h .= '<p class="pomocka">Na troch obrázkoch sú dnešné hodiny priamo v obrázku: hodiny na stránke Kontakt, leták Prečo nakupovať u nás a tabuľa s adresou v Galérii. Keď bežné hodiny zmeníte, z webu sa skryjú (náhľad ich vymenuje); oznam o sviatku alebo dovolenke ich neskryje. Leták a tabuľu potom nahradíte novými v Galérii (Domov → Ďalšie stránky).</p>'
       . Ui::ulozit() . '</form>' . vynimky_html($D);
    Ui::stranka('Otváracie hodiny', $h);
}

function akcia_hodiny(): void
{
    [$D, $e] = Ulohy::hodiny(Obsah::bezStarychVynimiek(Zmena::pracovne()), $_POST);
    uloz_a_nahlad($D, $e, 'Otváracie hodiny', 'hodiny', [], [], null, ['', []]);   // Uložiť a zmeniť ešte niečo → Domov
}

// ---------- akcie ----------
function obrazovka_akcie(): void
{
    $D = Zmena::pracovne();
    $vid = count(array_filter($D['akcie']['akcie'], fn($a) => $a['viditelna']));
    $skr = count($D['akcie']['akcie']) - $vid;
    $uvod = count(array_filter($D['akcie']['akcie'], fn($a) => $a['viditelna'] && $a['stranka'] && $a['na_uvode']));
    $h = '<p class="vela">' . Ui::pocet($vid, '%d akcia na webe', '%d akcie na webe', '%d akcií na webe') . ', ' . $uvod . ' z nich na úvode' . ($skr ? ', ' . Ui::pocet($skr, '%d skrytá', '%d skryté', '%d skrytých') : '') . '. Poradie tu je poradie na stránke Akcie.</p>'
       . '<p><a class="tl hlavne siroke" href="' . Ui::e(Ui::url('akcia', ['id' => 'nova'])) . '">+ Pridať akciu</a></p><ul class="zoznam">';
    $dnes = date('Y-m-d');
    $zive = array_column(Zmena::zive()['akcie']['akcie'], 'id');
    foreach ($D['akcie']['akcie'] as $a) {
        $stav = !$a['viditelna'] ? '<span class="znak sivy">skrytá</span>' : (($a['stranka'] && $a['na_uvode']) ? '<span class="znak">na úvode</span>' : '');
        if (!in_array($a['id'], $zive, true)) $stav .= '<span class="znak sivy">ešte nie je na webe</span>';
        if ($a['viditelna'] && $a['plati_do'] && $a['plati_do'] < $dnes) $stav .= '<span class="znak cerveny">platila do ' . Ui::e(Kontrola::datum($a['plati_do'])) . '</span>';
        $h .= '<li class="' . ($a['viditelna'] ? '' : 'skryta') . '"><a class="riadok" href="' . Ui::e(Ui::url('akcia', ['id' => $a['id']])) . '"><b>' . Ui::e($a['nazov']) . '</b><small>' . Ui::e($a['stitok']) . '</small>' . $stav . '</a>'
            . '<div class="posun">' . Ui::tlacidlo('vyssie', '↑', 'maly', ['id' => $a['id']], 'akcie') . Ui::tlacidlo('nizsie', '↓', 'maly', ['id' => $a['id']], 'akcie') . '</div></li>';
    }
    Ui::stranka('Akcie', $h . '</ul>');
}

function akcia_zoznam_akcii(string $a): void
{
    $id = (string)($_POST['id'] ?? '');
    $D = Zmena::pracovne();
    if ($a === 'vyssie' || $a === 'nizsie') { [$D, $e] = Ulohy::posun($D, $id, $a === 'vyssie' ? -1 : 1); if ($e = Zmena::ulozKoncept($D, 'Poradie akcií')) Ui::presmeruj('akcie', [], $e, 'chyba'); Ui::presmeruj('akcie'); }
    [$D, $e, $var] = Ulohy::viditelnost($D, $id, $a === 'zobrazit');
    $i = Ulohy::index($D, $id);
    uloz_a_nahlad($D, $e, ($a === 'zobrazit' ? 'Znova zobraziť: ' : 'Skryť: ') . ($i !== null ? $D['akcie']['akcie'][$i]['nazov'] : ''), 'akcia', ['id' => $id], $var);
}

function moznosti_stitku(string $akt, string $form = ''): string
{
    $h = '';
    $fa = $form !== '' ? ' form="' . Ui::e($form) . '"' : '';
    $vlastny = $akt !== '' && !in_array($akt, Ulohy::STITKY, true);
    foreach (Ulohy::STITKY as $s) $h .= '<label class="cip"><input type="radio" name="stitok" value="' . Ui::e($s) . '"' . ($s === $akt ? ' checked' : '') . $fa . '><span>' . Ui::e($s) . '</span></label>';
    $h .= '<label class="cip"><input type="radio" name="stitok" value="vlastny"' . ($vlastny ? ' checked' : '') . $fa . '><span>Vlastný text nálepky:</span></label>'
        . '<input class="vlastny" name="stitok_vlastny" data-pocitadlo data-max="18" value="' . Ui::e($vlastny ? $akt : '') . '" aria-label="Vlastná nálepka" placeholder="napr. 4,42 €/vrece"' . $fa . '>';
    return '<div class="cipy">' . $h . '</div>';
}

/** Je akcia (jej stránka alebo karta) už na webe? Rozpracovaná nová akcia tam ešte nie je: odkaz „na webe“ by nikam neviedol. */
function akcia_na_webe(array $a): bool
{
    $z = Zmena::zive();
    $i = Ulohy::index($z, (string)($a['id'] ?? ''));
    return $i !== null && (!$a['stranka'] || is_file(Nastavenie::w($a['stranka'])));
}

/** Tabuľky cien akcie (spoločná časť Cenník): riadky Výrobok a Cena, pod nimi zložené Nadpis a poznámka tabuľky, na
 *  konci „+ Ďalšia tabuľka“. Tvar údajov ostáva (ceny[<tabuľka>][nadpis|poznamka|r[<riadok>][polozka|cena]|zmazat]).
 *  $f: odoslaný formulár po chybe (ukáže, čo majiteľ napísal). */
function akcia_ceny(array $a, array $D, ?array $f, bool $nova): string
{
    $akt = Vykreslenie::cennik_aktualny($D);
    $h = '';
    if (Ulohy::cenyStarehoCennika($a, $D))
        $h .= '<div class="hlaska var">Tieto ceny sú z cenníka, ktorý už nie je aktuálny, a na webe sa teraz neukazujú. Ak platia aj podľa cenníka z ' . Ui::e($akt['datum']) . ', zaškrtnite:<label class="prepinac"><input type="checkbox" name="ceny_potvrdit" value="1"> <span>Ceny platia aj podľa nového cenníka</span></label></div>';
    $tab = is_array($f['ceny'] ?? null) ? array_values(array_filter($f['ceny'], 'is_array')) : null;
    if ($tab !== null) foreach ($tab as &$t) { $t['r'] = array_values(array_filter(is_array($t['r'] ?? null) ? $t['r'] : [], 'is_array')); foreach (['nadpis', 'poznamka'] as $kk) if (!is_string($t[$kk] ?? '')) $t[$kk] = ''; }
    unset($t);
    $ulozene = array_map(fn($t) => ['nadpis' => $t['nadpis'], 'poznamka' => $t['poznamka'], 'r' => array_map(fn($r) => ['polozka' => $r[0], 'cena' => $r[1]], $t['riadky'])], $a['ceny']);
    $tab = $tab ?? $ulozene;
    if (!$tab) $tab = [['nadpis' => '', 'poznamka' => '', 'r' => []]];
    $pocet = count($tab);
    // jedna tabuľka: riadky (prázdna tabuľka má tri prázdne riadky, inak je na konci jeden prázdny navyše)
    $tabulka = function (int $ti, array $t, bool $zmazat, bool $dalsia = false) use ($pocet, $f): string {
        $rows = [];
        foreach (array_values($t['r'] ?? []) as $ri => $r) $rows[] = ['k' => $ri, 'nazov' => is_string($r['polozka'] ?? null) ? $r['polozka'] : '', 'cena' => is_string($r['cena'] ?? null) ? $r['cena'] : ''];
        $n = count($rows);
        for ($x = $n; $x < ($n === 0 ? 3 : $n + 1); $x++) $rows[] = ['k' => $x];
        $navyse = $n === 0 ? [] : [(string)$n];   // prázdny riadok na konci tabuľky s cenami ukáže s JS až „+ Ďalší riadok“
        $nadpis = (string)($t['nadpis'] ?? ''); $pozn = (string)($t['poznamka'] ?? '');
        $h = '<fieldset class="tabulka" data-tabulka="' . $ti . '"><legend>' . Ui::e($nadpis !== '' ? $nadpis : 'Tabuľka ' . ($ti + 1)) . '</legend>'
           . Ui::cennik('ceny-' . $ti, 'ceny[' . $ti . '][r]', $rows, ['mena' => ['nazov' => 'polozka', 'cena' => 'cena'], 'max' => [100, 60], 'navyse' => $navyse])
           . '<details class="vnutri"' . ($f !== null || $dalsia ? ' open' : '') . '><summary>Nadpis a poznámka tabuľky</summary>'
           . '<label class="pole"><span>Nadpis tabuľky</span><input name="ceny[' . $ti . '][nadpis]" maxlength="100" value="' . Ui::e($nadpis) . '" placeholder="napr. Cement (s. 3)"><small>Bez nadpisu bude „Ceny akcie“.</small></label>'
           . '<label class="pole"><span>Poznámka pod tabuľkou</span><input name="ceny[' . $ti . '][poznamka]" maxlength="300" value="' . Ui::e($pozn) . '"></label>';
        if ($ti < $pocet && ($pocet > 1 || ($t['r'] ?? []))) $h .= '<label class="prepinac"><input type="checkbox" name="ceny[' . $ti . '][zmazat]" value="1"' . ($zmazat ? ' checked' : '') . '> <span>Odstrániť celú tabuľku</span></label>';
        return $h . '</details></fieldset>';
    };
    foreach ($tab as $ti => $t) $h .= $tabulka($ti, $t, !empty($t['zmazat']));
    // ďalšia tabuľka: prázdna, v zloženej časti (rozbalí sa ťuknutím, funguje aj bez JavaScriptu); jej nadpis je hneď vidieť
    if ($pocet < 6 && ($tab[$pocet - 1]['r'] ?? [])) $h .= '<details class="nova-tabulka"><summary>+ Ďalšia tabuľka</summary>' . $tabulka($pocet, ['nadpis' => '', 'poznamka' => '', 'r' => []], false, true) . '</details>';
    return $h . '<p class="pomocka">Ceny píšte s DPH. Riadok zmizne, keď vymažete výrobok aj cenu.</p>';
}

/** Veľká fotka hore stránky akcie alebo novinky: fotka z telefónu alebo počítača (hárok fotky: vymeniť, čo musí byť
 *  vidieť, odstrániť), alebo jedna z pripravených fotiek, alebo bez fotky. $polozka: 'akcia' | 'novinka'; $akt: vybraná
 *  pripravená fotka ('' = bez fotky, '-' = nič nevybrané: nová akcia dostane fotku podľa tovaru v katalógu). */
function pole_velka_fotka(string $polozka, array $x, string $akt, string $form = ''): string
{
    $K = Nastavenie::konstanty();
    $h = $x['hlavicka'] ?? null;
    $id = (string)($x['id'] ?? '') !== '' ? (string)$x['id'] : 'nova';
    $miesto = "hlavicka:$polozka:$id";
    $nahrata = Miesto::jeNahrata($h);
    $von = '<fieldset class="pole velka-fotka"><legend>Veľká fotka hore</legend>';
    $mriezka = [];
    if ($nahrata) $mriezka[] = ['id' => Miesto::idFotky($h), 'src' => Miesto::nahlad($h), 'popis' => (string)($h['popis'] ?? ''), 'pos' => (string)($h['pos'] ?? '')];
    elseif (is_string($h) && isset($K['hlavicky'][$h])) $von .= '<figure class="nahlad-letaku"><img src="../' . Ui::e($K['hlavicky'][$h]['nahlad']) . '" alt="Súčasná veľká fotka hore" width="160" height="120" loading="lazy"><figcaption>Teraz na stránke (pripravená fotka)</figcaption></figure>';
    elseif ($id !== 'nova') $von .= '<p class="pomocka">Stránka je teraz bez veľkej fotky hore.</p>';
    $von .= Ui::fotka('hlavicka_foto', $miesto, ['nadpis' => $nahrata ? 'Iná fotka z telefónu alebo počítača' : 'Fotka z telefónu alebo počítača', 'pomoc' => 'Najlepšia je fotka na šírku. Na telefóne z nej web ukáže výrez.', 'fotky' => $mriezka]);
    $fa = $form !== '' ? ' form="' . Ui::e($form) . '"' : '';
    return $von . '<details class="vnutri pripravene"><summary>Vybrať z pripravených fotiek (' . count($K['hlavicky']) . ') alebo bez fotky</summary>'
        . ($nahrata ? '<label class="prepinac"><input type="radio" name="hlavicka" value="ponechat"' . ($akt === 'ponechat' ? ' checked' : '') . $fa . '> <span>Nechať nahratú fotku</span></label>' : '')
        . vyber_hlavicky($akt, true, $form) . '</details></fieldset>';
}

function obrazovka_akcia(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $K = $DK['k'];
    $id = (string)($_GET['id'] ?? '');
    $nova = $id === 'nova';
    $i = $nova ? null : Ulohy::index($D, $id);
    if (!$nova && $i === null) Ui::chyba('Akcia neexistuje.', 404);
    // nová akcia: s vlastnou stránkou (leták, fotky, ceny), alebo len karta na stránke Akcie s odkazom do katalógu či na novinku
    $lenKarta = $nova && ($_GET['druh'] ?? '') === 'karta';
    $a = $nova ? ['id' => '', 'nazov' => '', 'stitok' => 'Akciová cena', 'karta' => '', 'ceny' => [], 'katalog' => [], 'na_uvode' => false, 'hlavicka' => '', 'plati_do' => '', 'pdf' => [], 'letak' => null, 'seo' => null,
                  'stranka' => $lenKarta ? null : 'x', 'odkaz' => null, 'viditelna' => true, 'verzia' => 0, 'cennik' => null, 'skryt_ceny' => false, 'fotky' => [], 'nahlad' => null]
               : $D['akcie']['akcie'][$i];
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    if (!is_array($f) || ($f['a'] ?? '') !== 'akcia') $f = null;   // formulár tejto obrazovky po chybe: ukáže, čo majiteľ napísal
    $v = fn($k, $d) => $f[$k] ?? $d;
    $otvor = is_string($_GET['otvor'] ?? null) ? $_GET['otvor'] : '';
    $kde = 'akcia:' . ($nova ? 'nova' : $a['id']);
    $h = '';
    if (!$nova && akcia_na_webe($a)) {
        if ($a['stranka']) $h .= '<p class="odkazy naweb"><a href="' . Ui::e(Ui::web($a['stranka'])) . '" target="_blank" rel="noopener">Otvoriť stránku akcie na webe ↗</a></p>';
    } elseif (!$nova) $h .= '<p class="pomocka">Táto akcia ešte nie je na webe. Bude tam, keď ťuknete Pozrieť a zverejniť a potom Zverejniť.</p>';
    if (!$nova && !$a['viditelna']) $h .= '<div class="hlaska var">' . ($a['stranka'] ? 'Akcia je skrytá. Na webe je len stránka s vetou, že akcia skončila.' : 'Karta je skrytá. Na stránke Akcie nie je.') . '</div>';
    if ($nova) $h .= '<p class="odkazy">' . ($lenKarta
        ? '<a href="' . Ui::e(Ui::url('akcia', ['id' => 'nova'])) . '">Chcem akciu s vlastnou stránkou (leták, fotky, ceny)</a>'
        : 'Akcia dostane vlastnú stránku. <a href="' . Ui::e(Ui::url('akcia', ['id' => 'nova', 'druh' => 'karta'])) . '">Len karta s odkazom do katalógu alebo na novinku</a>') . '</p>';
    $hlava = '<form id="f-akcia" method="post" action="index.php?s=akcia&amp;id=' . Ui::e($id) . ($lenKarta ? '&amp;druh=karta' : '') . '" enctype="multipart/form-data" class="akcia' . ($nova || !$a['stranka'] ? '' : ' sekcie') . '">' . Ui::csrf()
        . '<input type="hidden" name="a" value="akcia"><input type="hidden" name="id" value="' . Ui::e($id) . '"><input type="hidden" name="verzia" value="' . (int)$a['verzia'] . '">' . ($lenKarta ? '<input type="hidden" name="druh" value="karta">' : '');
    // názov, text a nálepka (povinné polia len tam, kde sú hneď viditeľné: zložená časť by povinné pole schovala)
    $pov = $nova || !$a['stranka'] ? ' required' : '';
    $texty = '<label class="pole"><span>Názov akcie</span><input name="nazov"' . $pov . ' value="' . Ui::e($v('nazov', $a['nazov'])) . '" data-pocitadlo data-max="45" placeholder="napr. Cement 325 R a 425 R"><small>2 až 7 slov, najviac 45 znakov.</small></label>'
        . '<label class="pole"><span>Čo je v akcii a za akých podmienok</span><textarea name="karta"' . $pov . ' rows="4" data-pocitadlo data-max="220" placeholder="Napíšte, čo je v akcii a za akých podmienok. Ceny píšte s DPH.">' . Ui::e($v('karta', $a['karta'])) . '</textarea><small>' . ($a['stranka'] ? '30' : '10') . ' až 220 znakov. Zobrazí sa na malej karte akcie' . ($a['stranka'] ? ' a pod nadpisom stránky' : '') . '.</small></label>'
        . '<fieldset class="pole"><legend>Červená nálepka na karte</legend>' . moznosti_stitku($v('stitok', $a['stitok']) === 'vlastny' ? $v('stitok_vlastny', '') : $v('stitok', $a['stitok'])) . '</fieldset>';
    $ulozit = Ui::ulozit(true, 'f-akcia');
    $skryt = $nova ? '' : '<div class="skryt">' . ($a['viditelna']
        ? Ui::tlacidlo('skryt', $a['stranka'] ? 'Skryť akciu z webu' : 'Skryť kartu z webu', 'nebezpecne', ['id' => $a['id']], 'akcie', $a['stranka'] ? 'Akcia zmizne zo zoznamu, z úvodu, z katalógu a z hľadania. Stránka ostane s vetou, že akcia skončila. Pokračovať?' : 'Karta zmizne zo stránky Akcie. Pokračovať?')
        : Ui::tlacidlo('zobrazit', $a['stranka'] ? 'Znova zobraziť akciu' : 'Znova zobraziť kartu', 'druhe', ['id' => $a['id']], 'akcie')) . '</div>';
    if (!$a['stranka']) {
        // karta bez vlastnej stránky: kam vedie a text odkazu, dátum Platí do, obrázok na karte
        $ciele = Ulohy::cieleKarty($D);
        $ciel = $v('odkaz_ciel', $a['odkaz']['stranka'] ?? '');
        $h .= $hlava . $texty . '<h2>Kam vedie karta</h2><p class="pomocka">Karta na stránke Akcie nemá vlastnú stránku akcie. Ťuknutie na ňu otvorí stránku, ktorú vyberiete.</p>'
            . '<label class="pole"><span>Stránka</span><select name="odkaz_ciel" required><option value="">Vyberte stránku</option>';
        foreach ($ciele as $p => $nz) $h .= '<option value="' . Ui::e($p) . '"' . ($p === $ciel ? ' selected' : '') . '>' . Ui::e($nz) . '</option>';
        $h .= '</select></label><label class="pole"><span>Text odkazu na karte</span><input name="odkaz_text" required value="' . Ui::e($v('odkaz_text', $a['odkaz']['text'] ?? '')) . '" data-pocitadlo data-max="40" placeholder="napr. City Stone Design v katalógu"></label>'
            . '<label class="pole"><span>Platí do (nepovinné)</span><input type="date" name="plati_do" value="' . Ui::e($v('plati_do', $a['plati_do'] ?? '')) . '"><small>Dátum sa ukáže na karte. Po tomto dni vám správa pripomenie, aby ste kartu skryli.</small></label>'
            . pole_karta_foto($a) . '</form>' . $skryt . $ulozit;
        Ui::stranka($nova ? 'Nová karta akcie' : $a['nazov'], $h, 'akcie');
    }
    // ---- leták a PDF ----
    $letak = '';
    if ($a['letak']) $letak .= '<figure class="nahlad-letaku"><img src="../' . Ui::e($a['letak']['src']) . '" alt="Súčasný leták" width="120" loading="lazy"><figcaption>Súčasná fotka letáku</figcaption></figure><label class="prepinac"><input type="checkbox" name="letak_zmazat" value="1"> <span>Odstrániť fotku letáku</span></label>';
    $letak .= Ui::fotka('letak_foto', "$kde:letak", ['nadpis' => $a['letak'] ? 'Nová fotka letáku' : 'Fotka letáku', 'vybrat' => 'Vybrať leták', 'aj_pdf' => 'pdf_novy',
        'pomoc' => 'Odfoťte leták alebo vyberte fotku z telefónu či počítača.']);
    $riadky = [];
    $viacPdf = count($a['pdf']) > 1;   // poradie PDF: šípky ↑ ↓ (s JS) posunú riadok, pole pdf_poradie[] ho odošle
    foreach ($a['pdf'] as $j => $p) $riadky[] = '<div class="blok-riadok" data-riadok><input type="hidden" name="pdf_poradie[]" value="' . $j . '"><label class="pole"><span>Text odkazu na PDF</span><input name="pdf_text[' . $j . ']" value="' . Ui::e(is_string($f['pdf_text'][$j] ?? null) ? $f['pdf_text'][$j] : Vykreslenie::pdf_text($a, $p)) . '" data-pocitadlo data-max="120"></label>'
        . '<p class="odkazy"><a href="../' . Ui::e($p['subor']) . '" target="_blank" rel="noopener">Otvoriť PDF ↗</a></p>'
        . ($viacPdf ? '<div class="riadok-tl len-js"><button type="button" class="tl maly" data-hore aria-label="Posunúť PDF vyššie">↑</button><button type="button" class="tl maly" data-dole aria-label="Posunúť PDF nižšie">↓</button></div>' : '')
        . '<label class="prepinac"><input type="checkbox" name="pdf_zmazat[' . $j . ']" value="1"> <span>Odstrániť toto PDF</span></label></div>';
    if ($a['pdf']) $riadky[] = '<p class="pomocka">Text odkazu prepíšte, ak chcete iný. Keď ho vymažete, bude znova „Leták akcie: názov (PDF, dátum)“.'
        . ($viacPdf ? '<span class="len-js"> Šípkami ↑ ↓ zmeníte poradie odkazov na stránke.</span>' : '') . '</p>';
    $letak .= Ui::subory('pdf_novy', "$kde:pdf", ['nadpis' => 'Pridať leták v PDF', 'riadky' => $riadky])
        . '<label class="pole"><span>Dátum nového letáku v PDF</span><input type="date" name="pdf_datum" value="' . Ui::e(date('Y-m-d')) . '"></label>';
    // ---- fotky tovaru a malá karta ----
    $mf = $nova ? null : Miesto::najdi($D, "$kde:fotky");
    $fotky = Ui::fotky('fotky', "$kde:fotky", ['fotky' => $mf ? fotky_mriezky($DK, $mf) : [], 'pridat' => '+ Pridať fotky tovaru', 'pomoc' => 'Fotky tovaru sa ukážu na stránke akcie pod letákom. Môžete vybrať viac fotiek naraz.'])
        . '<label class="prepinac"><input type="checkbox" name="fotka_na_kartu" value="1"' . (($f !== null ? !empty($f['fotka_na_kartu']) : $nova) ? ' checked' : '') . '> <span>Prvú novú fotku dať aj na malú kartu akcie</span></label>';
    $kartaFoto = pole_karta_foto($a);
    // ---- ďalšie nastavenia: kde sa zobrazí, tovar v katalógu, veľká fotka hore, zľavy, cenník, Platí do, Google ----
    $kat = (array)$v('katalog', $a['katalog']);
    $dalsie = '<details class="kat vnutri"><summary>Súvisí s tovarom v katalógu (' . count($a['katalog']) . ')</summary><div class="stlpce">';
    foreach (Katalog::moznosti(Zmena::pracovne()) as $p => $mz) $dalsie .= '<label class="prepinac maly' . ($mz[1] > 1 ? ' vnor' : '') . '"><input type="checkbox" name="katalog[]" value="' . Ui::e($p) . '"' . (in_array($p, $kat, true) ? ' checked' : '') . '> <span>' . Ui::e(Katalog::nazovVyberu($mz)) . '</span></label>';
    $dalsie .= '</div></details>';
    // S5: nová akcia bez výberu dostane veľkú fotku hore podľa tovaru v katalógu alebo žiadnu
    $akth = $v('hlavicka', Miesto::jeNahrata($a['hlavicka'] ?? null) ? 'ponechat' : (is_string($a['hlavicka'] ?? null) ? $a['hlavicka'] : ''));
    $dalsie .= pole_velka_fotka('akcia', $a, $nova && $akth === '' ? '-' : (is_string($akth) ? $akth : ''))
        . ($nova ? '<p class="pomocka">Keď fotku nevyberiete, správa dá fotku podľa tovaru v katalógu, alebo stránka ostane bez fotky.</p>' : '');
    // veta o zľavách so zákazníckou kartou (pri akcii s vlastnou zľavou, napr. Zľava 20 %, môže miasť) a odkaz na cenník akcií
    $zap = fn($k) => $f ? !empty($f[$k]) : (bool)($a[$k] ?? true);
    $dalsie .= '<input type="hidden" name="zlava_veta_pole" value="1"><input type="hidden" name="cennik_odkaz_pole" value="1">'
        . '<label class="prepinac"><input type="checkbox" name="zlava_veta" value="1"' . ($zap('zlava_veta') ? ' checked' : '') . '> <span>Ukázať vetu o zľavách so zákazníckou kartou</span></label>'
        . '<p class="pomocka">Vypnite pri akcii, ktorá má vlastnú zľavu (napríklad Zľava 20 %), aby sa zľavy na stránke neplietli.</p>'
        . '<label class="prepinac"><input type="checkbox" name="cennik_odkaz" value="1"' . ($zap('cennik_odkaz') ? ' checked' : '') . '> <span>Ukázať odkaz na cenník akcií (PDF)</span></label>'
        . '<label class="pole"><span>Platí do (nepovinné)</span><input type="date" name="plati_do" value="' . Ui::e($v('plati_do', $a['plati_do'] ?? '')) . '"><small>Na webe bude „Akcia platí do …“. Po tomto dni vám správa pripomenie, aby ste akciu skryli.</small></label>';
    $seo = $a['seo'] ?? ['h1' => '', 'titulok' => '', 'popis' => ''];
    $dalsie .= '<h3>Ako stránku ukáže Google</h3><p class="pomocka">Ak necháte prázdne, správa to zloží z názvu a textu akcie.</p>'
        . '<label class="pole"><span>Nadpis stránky</span><input name="seo_h1" value="' . Ui::e($v('seo_h1', $nova ? '' : $seo['h1'])) . '" data-pocitadlo data-max="45"></label>'
        . '<label class="pole"><span>Názov pre Google</span><input name="seo_titulok" value="' . Ui::e($v('seo_titulok', $nova ? '' : $seo['titulok'])) . '" data-pocitadlo data-max="31"><small>Najviac 31 znakov; za ním sa pridá „| Stavebniny Richtárik Nitra“.</small></label>'
        . '<label class="pole"><span>Popis pre Google</span><textarea name="seo_popis" rows="3" data-pocitadlo data-max="155">' . Ui::e($v('seo_popis', $nova ? '' : $seo['popis'])) . '</textarea><small>120 až 155 znakov.</small></label>';
    $naUvode = '<label class="prepinac"><input type="checkbox" name="na_uvode" value="1"' . ($v('na_uvode', $a['na_uvode']) ? ' checked' : '') . '> <span>Ukázať na úvode (najviac 6 akcií)</span></label>';
    $dalsieOtvor = !empty($_SESSION['otvor_dalsie']) || $f !== null || $otvor === 'dalsie';
    unset($_SESSION['otvor_dalsie']);
    $ceny = akcia_ceny($a, $D, $f, $nova);
    if ($nova) {
        // nová akcia: tri kroky na jednej obrazovke (názov a text, leták a fotky, ceny), ostatné v zložených Ďalších nastaveniach
        $h .= $hlava . '<h2>1. Názov a text</h2>' . $texty . $naUvode
            . '<h2>2. Leták a fotky</h2>' . $letak . $fotky . '<details class="vnutri"><summary>Iná fotka na malú kartu</summary>' . $kartaFoto . '</details>'
            . '<h2>3. Ceny (nepovinné)</h2><p class="pomocka">Tabuľka cien na stránke akcie. Prázdne riadky sa vynechajú.</p>' . $ceny
            . '<details class="dalsie-nast"' . ($dalsieOtvor ? ' open' : '') . '><summary>Ďalšie nastavenia</summary>' . $dalsie . '</details></form>' . $ulozit;
        Ui::stranka('Nová akcia', $h, 'akcie');
    }
    // uložená akcia: Ceny sú prvé a otvorené (zmena ceny je najčastejšia úprava), ostatné časti sú zložené. Akcia bez
    // tabuľky cien, ktorá má leták, má ceny len na ňom: karta to povie a ponúkne tabuľku cien alebo výmenu letáku.
    $riadkov = 0;
    foreach ($a['ceny'] as $t) $riadkov += count($t['riadky']);
    $lenLetak = !$riadkov && ($a['letak'] || $a['pdf']);
    $cenyOtvor = $riadkov > 0 || !$lenLetak || $otvor === 'ceny' || $f !== null;
    if ($lenLetak && !$cenyOtvor)
        $h .= '<div class="hlaska var len-letak"><p>Ceny tejto akcie sú len na letáku (obrázok alebo PDF). Na letáku ich v správe zmeniť nejde. Ak ich chcete meniť tu, pridajte tabuľku cien.</p>'
            . '<div class="dva-stlpce"><a class="tl druhe" href="' . Ui::e(Ui::url('akcia', ['id' => $a['id'], 'otvor' => 'ceny'])) . '#ceny">Pridať tabuľku cien</a><a class="tl druhe" href="#letak">Vymeniť leták</a></div></div>';
    $sekcia = fn(string $sid, string $nadpis, string $obsah, bool $otvorena) => '<details id="' . $sid . '" class="sekcia"' . ($otvorena || $f !== null ? ' open' : '') . '><summary>' . Ui::e($nadpis) . '</summary>' . $obsah . '</details>';
    $pl = $a['letak'] ? ['1 obrázok'] : [];
    if ($a['pdf']) $pl[] = count($a['pdf']) . ' PDF';
    $h .= $hlava
        . $sekcia('ceny', 'Ceny (' . ($riadkov ?: 'zatiaľ žiadne') . ')', $ceny, $cenyOtvor)
        . $sekcia('texty', 'Názov, text a nálepka', $texty . $naUvode, $otvor === 'texty')
        . $sekcia('letak', 'Leták a PDF (' . ($pl ? implode(', ', $pl) : 'bez letáku') . ')', $letak, ($lenLetak && !$cenyOtvor) || $otvor === 'letak')
        . $sekcia('fotky', 'Fotky tovaru a malá karta (' . count($a['fotky'] ?? []) . ')', $fotky . $kartaFoto, $otvor === 'fotky')
        . '<details id="dalsie" class="sekcia dalsie-nast"' . ($dalsieOtvor ? ' open' : '') . '><summary>Ďalšie nastavenia</summary>' . $dalsie . '</details></form>' . $skryt . $ulozit;
    Ui::stranka($a['nazov'], $h, 'akcie');
}

/** Obrázok na malej karte akcie (Akcie, úvod): celá fotka tovaru namiesto miniatúry letáku; leták na stránke akcie ostáva. */
function pole_karta_foto(array $a): string
{
    $h = '<fieldset class="pole"><legend>Obrázok na malej karte akcie</legend>';
    if (!empty($a['nahlad']['foto'])) $h .= '<figure class="nahlad-letaku"><img src="../' . Ui::e($a['nahlad']['src']) . '" alt="Súčasný obrázok na karte" width="120" loading="lazy"><figcaption>Súčasný obrázok na karte</figcaption></figure>'
        . '<label class="prepinac"><input type="checkbox" name="karta_foto_zmazat" value="1"> <span>Odstrániť obrázok na karte' . ($a['letak'] ?? null ? ' (karta znova ukáže leták)' : '') . '</span></label>';
    return $h . Ui::fotka('karta_foto', 'akcia:' . (($a['id'] ?? '') !== '' ? $a['id'] : 'nova') . ':karta', ['nadpis' => !empty($a['nahlad']['foto']) ? 'Iná fotka na kartu' : 'Fotka tovaru na kartu',
        'pomoc' => 'Celá fotka sa zmenší, nič sa neoreže. Leták na stránke akcie ostane.']) . '</fieldset>';
}

function akcia_akcia(): void
{
    $id = (string)($_POST['id'] ?? '');
    $nova = $id === 'nova';
    unset($_SESSION['nahrady']);
    [$D, $e, $var, $nid] = Ulohy::akcia(Zmena::pracovne(), $nova ? null : $id, $_POST, $_FILES);
    if ($e) unset($_SESSION['nahrady']);
    $i = Ulohy::index($D, (string)$nid);
    uloz_a_nahlad($D, $e, ($nova ? 'Nová akcia: ' : 'Akcia: ') . ($i !== null ? $D['akcie']['akcie'][$i]['nazov'] : ''), 'akcia', ['id' => $nova && !$e ? $nid : $id] + ($nova && $e && ($_POST['druh'] ?? '') === 'karta' ? ['druh' => 'karta'] : []), $var);
}

/** S2: „Nahradiť starú cenu všade“ z náhľadu. */
function akcia_nahradit_cenu(): void
{
    $n = $_SESSION['nahrady'] ?? null;
    if (!$n) Ui::presmeruj('nahlad');
    [$D, $e] = Ulohy::nahradCeny(Zmena::pracovne(), $n['id'], $n['pary']);
    unset($_SESSION['nahrady']);
    if ($e) { $_SESSION['otvor_dalsie'] = 1; Ui::presmeruj('akcia', ['id' => $n['id']], $e . ' Upravte texty ručne v časti „Ďalšie nastavenia“.', 'chyba'); }
    $i = Ulohy::index($D, $n['id']);
    uloz_a_nahlad($D, null, 'Akcia: ' . $D['akcie']['akcie'][$i]['nazov'], 'akcia', ['id' => $n['id']], ['Stará cena je nahradená novou v texte akcie, na červenej nálepke a v názve a popise pre Google. Skontrolujte, čo sa zmení.']);
}

// ---------- cenník akcií a letáky ----------
function obrazovka_cennik(): void
{
    $D = Zmena::pracovne();
    $c = Vykreslenie::cennik_aktualny($D);
    // len akcie, ktorých tabuľka cien je z aktuálneho cenníka: len ich sa voľba nižšie týka (Ulohy::cennik); ceny zo
    // staršieho cenníka sa už neukazujú a ceny zadané v správe pri novom cenníku ostávajú
    $sCenami = count(array_filter($D['akcie']['akcie'], fn($a) => $a['ceny'] && $a['viditelna'] && empty($a['ceny_zadane']) && ($a['cennik'] ?? null) === $D['cennik']['aktualny']));
    $h = '<p class="vela">Aktuálny cenník akcií: <a href="../' . Ui::e($c['pdf']) . '" target="_blank" rel="noopener">z ' . Ui::e($c['datum']) . ' (' . Ui::e(Vykreslenie::strany((int)$c['strany'])) . ')</a>.</p>'
       . '<form method="post" action="index.php?s=cennik" enctype="multipart/form-data">' . Ui::csrf() . '<input type="hidden" name="a" value="cennik"><h2>Nahrať nový cenník akcií</h2>'
       . Ui::subory('cennik_pdf', 'cennik:pdf', ['nadpis' => 'Cenník v PDF', 'povinne' => true])
       . '<label class="pole"><span>Dátum cenníka</span><input type="date" name="datum" value="' . Ui::e(date('Y-m-d')) . '" required></label>'
       . '<label class="pole"><span>Počet strán (nepovinné)</span><input type="number" name="strany" min="1" max="200" inputmode="numeric" placeholder="zistí sa z PDF"></label>'
       . (!$sCenami ? '' : '<fieldset class="pole"><legend>' . Ui::pocet($sCenami, 'Ceny v tabuľke pri %d akcii', 'Ceny v tabuľkách pri %d akciách', 'Ceny v tabuľkách pri %d akciách') . ' sú z cenníka z ' . Ui::e($c['datum']) . '. Čo s nimi?</legend>'
       . '<label class="prepinac"><input type="radio" name="tabulky" value="skryt" checked> <span><b>Zatiaľ ich skryť</b> – na webe bude namiesto tabuľky odkaz na nový cenník. Ceny potom potvrdíte pri každej akcii.</span></label>'
       . '<label class="prepinac"><input type="radio" name="tabulky" value="platia"> <span><b>Ceny ostávajú rovnaké</b> – tabuľky sa ukážu s dátumom nového cenníka.</span></label></fieldset>')
       . Ui::ulozit() . '</form>';
    $h .= zlavy_formular($D);
    $h .= '<h2>Letáky na stránke Akcie</h2><ul class="zoznam">';
    foreach ($D['cennik']['stare_letaky'] as $i => $l)
        $h .= '<li><a class="riadok" href="../' . Ui::e($l['pdf']) . '" target="_blank" rel="noopener">' . Ui::e($l['text']) . '</a><div class="posun">' . Ui::tlacidlo('letak-zmazat', 'Odstrániť', 'maly', ['i' => $i], 'cennik', 'Leták zmizne zo stránky Akcie (súbor ostane na hostingu). Pokračovať?') . '</div></li>';
    $h .= '</ul><form method="post" action="index.php?s=cennik" enctype="multipart/form-data">' . Ui::csrf() . '<input type="hidden" name="a" value="letak-pridat">'
        . Ui::subory('letak_pdf', 'cennik:letak', ['nadpis' => 'Nový leták v PDF', 'povinne' => true])
        . '<label class="pole"><span>Názov letáku</span><input name="text" required maxlength="90" placeholder="napr. Leták akcie: cement 325 a 425"></label>'
        . '<label class="pole"><span>Dátum letáku</span><input type="date" name="datum" value="' . Ui::e(date('Y-m-d')) . '"></label>'
        . Ui::ulozit(false) . '</form>';
    Ui::stranka('Cenník a letáky', $h);
}

/** Zľavy so zákazníckou kartou na obrazovke Cenník a letáky: percentá, text pre firmy a veta o zľavách. */
function zlavy_formular(array $D): string
{
    $z = Vykreslenie::zlavy($D);
    $f = $_SESSION['formular'] ?? null;
    $f = is_array($f) && ($f['a'] ?? '') === 'zlavy' ? $f : null;
    if ($f) unset($_SESSION['formular']);
    $v = fn($k, $d) => is_string($f[$k] ?? null) ? $f[$k] : $d;
    $h = '<h2 id="zlavy">Zľavy so zákazníckou kartou</h2><form method="post" action="index.php?s=cennik#zlavy">' . Ui::csrf() . '<input type="hidden" name="a" value="zlavy">';
    if ($z) $h .= '<p class="pomocka">Percentá sú na úvode a v O nás (pás Zákaznícka karta), vo vete pri akciách, na Službách a v Častých otázkach.</p>'
        . '<div class="dva-stlpce"><label class="pole"><span>% v hotovosti</span><input name="hotovost" inputmode="decimal" required value="' . Ui::e($v('hotovost', $z['hotovost'])) . '"></label>'
        . '<label class="pole"><span>% kartou</span><input name="karta" inputmode="decimal" required value="' . Ui::e($v('karta', $z['karta'])) . '"></label></div>'
        . '<label class="pole"><span>Nadpis pre firmy (nepovinné)</span><input name="firmy_nadpis" value="' . Ui::e($v('firmy_nadpis', $z['firmy_nadpis'] ?? '')) . '" data-pocitadlo data-max="40" placeholder="napr. Špeciálne zľavy"></label>'
        . '<label class="pole"><span>Text pre firmy</span><input name="firmy" value="' . Ui::e($v('firmy', $z['firmy'] ?? '')) . '" data-pocitadlo data-max="80" placeholder="napr. pre stavebné firmy a živnostníkov"></label>';
    else $h .= '<p class="pomocka">Percentá v páse Zákaznícka karta na úvode a v O nás sa dajú meniť po príprave starých stránok (spustí sa sama pri otvorení správy).</p>';
    $slova = $z ? array_values(Ulohy::SLOVA_ZLAVY) : ['[dátum cenníka]'];
    $h .= '<label class="pole"><span>Veta o zľavách (pri každej akcii, na Službách a na Letáku)</span><textarea id="veta-zlavy" name="veta" rows="7" data-pocitadlo data-max="400">' . Ui::e($v('veta', strtr($D['cennik']['zlava'], Ulohy::SLOVA_ZLAVY))) . '</textarea></label>'
        . '<p class="pomocka">Slová v hranatých zátvorkách web doplní sám (napríklad [zľava v hotovosti] = ' . Ui::e($z ? $z['hotovost'] . ' %' : '5 %') . '). Vložíte ich ťuknutím:</p>' . cipy_vlozit('veta-zlavy', $slova)
        . '<p class="pomocka">Pri akcii, ktorá má vlastnú zľavu (napríklad Zľava 20 %), môžete vetu vypnúť v akcii: „Ukázať vetu o zľavách so zákazníckou kartou“.</p>'
        . Ui::ulozit() . '</form>';
    return $h;
}

function akcia_zlavy(): void
{
    [$D, $e, $var] = Ulohy::zlavy(Zmena::pracovne(), $_POST);   // pri chybe uloz_a_nahlad vráti odoslaný formulár (pole a = zlavy)
    uloz_a_nahlad($D, $e, 'Zľavy so zákazníckou kartou', 'cennik', [], $var, null, ['dalsie', []]);
}

function akcia_cennik(string $a): void
{
    $D = Zmena::pracovne();
    if ($a === 'cennik') { [$D, $e] = Ulohy::cennik($D, $_POST, $_FILES); uloz_a_nahlad($D, $e, 'Nový cenník akcií', 'cennik', [], [], null, ['dalsie', []]); }
    if ($a === 'letak-pridat') { [$D, $e] = Ulohy::letakPridat($D, $_POST, $_FILES); uloz_a_nahlad($D, $e, 'Nový leták', 'cennik'); }
    [$D, $e] = Ulohy::letakZmazat($D, (int)($_POST['i'] ?? -1));
    uloz_a_nahlad($D, $e, 'Odstránený leták', 'cennik');
}
