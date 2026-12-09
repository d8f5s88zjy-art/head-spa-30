<?php
// Obrazovky: novinky, oznam k otváracím hodinám, fotky v galérii, texty stránok a kontakt.
defined('SPRAVA') || exit;

function vyber_hlavicky(string $akt, bool $bez = true, string $form = ''): string
{
    $K = Nastavenie::konstanty();
    $fa = $form !== '' ? ' form="' . Ui::e($form) . '"' : '';
    $h = '<div class="hlavicky">' . ($bez ? '<label class="hl bez"><input type="radio" name="hlavicka" value="bez"' . ($akt === '' ? ' checked' : '') . $fa . '><span>Bez fotky</span></label>' : '');
    foreach ($K['hlavicky'] as $spec => $x) $h .= '<label class="hl"><input type="radio" name="hlavicka" value="' . Ui::e($spec) . '"' . ($spec === $akt ? ' checked' : '') . $fa . ' aria-label="Fotka ' . Ui::e($spec) . '"><img src="../' . Ui::e($x['nahlad']) . '" alt="" loading="lazy" width="120" height="90"></label>';
    return $h . '</div>';
}

// ---------- novinky ----------
/** Je novinka už na webe? Nová novinka zo sprievodcu je len v rozpracovanej zmene: odkaz „na webe“ by nikam neviedol. */
function novinka_na_webe(array $n): bool
{
    return Obsah::index(Zmena::zive(), (string)$n['id']) !== null && is_file(Nastavenie::w($n['stranka']));
}

/** Kam sa vrátiť z úpravy časti novinky: novinka, ktorá ešte nie je na webe a má obsah v častiach, sa dopĺňa na
 *  obrazovke tretieho kroku sprievodcu, ostatné na svojej obrazovke. Vráti [obrazovka, parametre]. */
function spat_novinky(array $n): array
{
    return ['novinka', ['id' => $n['id']] + (array_key_exists('bloky', $n) && !novinka_na_webe($n) ? ['krok' => '3'] : [])];
}

function obrazovka_novinky(): void
{
    $D = Zmena::pracovne();
    $vid = count(array_filter($D['novinky']['novinky'], fn($n) => $n['viditelna']));
    $skr = count($D['novinky']['novinky']) - $vid;
    $h = '<p class="vela">' . Ui::pocet($vid, '%d novinka na webe', '%d novinky na webe', '%d noviniek na webe') . ($skr ? ', ' . Ui::pocet($skr, '%d skrytá', '%d skryté', '%d skrytých') : '') . '. Prvé štyri označené „na úvode“ sú aj na úvodnej stránke.</p>'
       . '<p><a class="tl hlavne siroke" href="' . Ui::e(Ui::url('novinka', ['id' => 'nova'])) . '">+ Pridať novinku</a></p><ul class="zoznam">';
    $zive = array_column(Zmena::zive()['novinky']['novinky'], 'id');
    foreach ($D['novinky']['novinky'] as $n) {
        $stav = !$n['viditelna'] ? '<span class="znak sivy">skrytá</span>' : (!empty($n['na_uvode']) ? '<span class="znak">na úvode</span>' : '');
        if (!in_array($n['id'], $zive, true)) $stav .= '<span class="znak sivy">ešte nie je na webe</span>';
        // (novinka zo sprievodcu, ktorá ešte nie je na webe, sa otvorí na jeho treťom kroku)
        $h .= '<li class="' . ($n['viditelna'] ? '' : 'skryta') . '"><a class="riadok" href="' . Ui::e(Ui::url('novinka', in_array($n['id'], $zive, true) ? ['id' => $n['id']] : spat_novinky($n)[1])) . '"><b>' . Ui::e($n['nazov']) . '</b>' . $stav . '</a>'
            . '<div class="posun">' . Ui::tlacidlo('novinka-vyssie', '↑', 'maly', ['id' => $n['id']], 'novinky') . Ui::tlacidlo('novinka-nizsie', '↓', 'maly', ['id' => $n['id']], 'novinky') . '</div></li>';
    }
    Ui::stranka('Novinky', $h . '</ul>');
}

// ---------- nová novinka v troch krokoch ----------
/** Riadok „Krok N z 3“ pod nadpisom sprievodcu. */
function novinka_krok_veta(int $krok, string $co, ?array $n = null): string
{
    return '<p class="krok"><b>Krok ' . $krok . ' z 3:</b> ' . Ui::e($co) . ($n ? ' · novinka „' . Ui::e($n['nazov']) . '“' : '') . '</p>';
}

/** Krok 1: názov a krátky popis. Odoslaním novinka vznikne v rozpracovanej zmene. */
function novinka_krok1(): void
{
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    if (!is_array($f) || ($f['a'] ?? '') !== 'novinka-nova') $f = null;
    $v = fn($k) => is_string($f[$k] ?? null) ? $f[$k] : '';
    $h = novinka_krok_veta(1, 'názov a krátky popis')
       . '<form method="post" action="index.php?s=novinka&amp;id=nova">' . Ui::csrf() . '<input type="hidden" name="a" value="novinka-nova">'
       . '<label class="pole"><span>Názov novinky</span><input name="nazov" required value="' . Ui::e($v('nazov')) . '" data-pocitadlo data-max="45" placeholder="napr. Dlažba Holland sivá"><small>2 až 7 slov, najviac 45 znakov.</small></label>'
       . '<label class="pole"><span>Krátky popis (na malú kartu a pod nadpis stránky)</span><textarea name="popis" required rows="3" data-pocitadlo data-max="200" placeholder="Jednou alebo dvoma vetami: čo je nové a pre koho.">' . Ui::e($v('popis')) . '</textarea><small>30 až 200 znakov.</small></label>'
       . '<div class="dole"><button class="tl hlavne siroke" type="submit">Ďalej: fotky</button></div></form>'
       . '<p class="pomocka">Potom pridáte fotky, ceny a ďalší obsah. Na webe bude novinka až po ťuknutí Zverejniť.</p>';
    Ui::stranka('Nová novinka', $h, 'novinky');
}

/** Krok 2: fotky (viac naraz) a PDF. */
function novinka_krok2(array $n): void
{
    $id = $n['id'];
    $fotiek = 0;
    foreach ($n['bloky'] as $b) if (($b['typ'] ?? '') === 'fotky') $fotiek += count($b['fotky'] ?? []);
    $h = novinka_krok_veta(2, 'fotky a PDF', $n)
       . ($fotiek ? '<p class="pomocka">Novinka už má ' . Ui::e(Ui::pocet($fotiek, '%d fotku', '%d fotky', '%d fotiek')) . '. Tu pridáte ďalšie.</p>' : '')
       . '<form method="post" action="' . Ui::e(Ui::url('novinka', ['id' => $id, 'krok' => '2'])) . '" enctype="multipart/form-data">' . Ui::csrf()
       . '<input type="hidden" name="a" value="novinka-krok"><input type="hidden" name="krok" value="2"><input type="hidden" name="id" value="' . Ui::e($id) . '"><input type="hidden" name="verzia" value="' . (int)$n['verzia'] . '">'
       . Ui::fotky('foto', "blok:$id:nova", ['pomoc' => 'Môžete vybrať viac fotiek naraz. Prvá fotka bude aj na malej karte novinky.'])
       . Ui::subory('pdf', "novinka:$id:pdf", ['nadpis' => 'PDF (leták, technický list) – nepovinné'])
       . '<div class="dole"><button class="tl hlavne siroke" type="submit">Ďalej: ceny a obsah</button></div></form>'
       . '<p class="pomocka">Fotky aj PDF môžete pridať aj neskôr. Bez nich ťuknite rovno Ďalej.</p>';
    Ui::stranka('Nová novinka', $h, 'novinky');
}

/** Krok 3: ceny a obsah stránky. Kým novinka cenník nemá, píše sa priamo tu (tri prázdne riadky); pod ním zoznam častí
 *  stránky s Pridať (tlačidlá Pridať odosielajú ten istý formulár, aby sa rozpísaný cenník nestratil) a zložené Ďalšie
 *  nastavenia. Dve tlačidlá: Pozrieť a zverejniť, Uložiť a zmeniť ešte niečo. */
function novinka_krok3(array $D, array $n): void
{
    $K = Nastavenie::konstanty();
    $id = $n['id'];
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'novinka-krok' && ($f['id'] ?? '') === $id ? $f : null;
    $maCennik = (bool)array_filter($n['bloky'], fn($b) => ($b['typ'] ?? '') === 'cennik');
    $h = novinka_krok_veta(3, 'ceny a obsah stránky', $n)
       . '<form id="f-krok3" method="post" action="' . Ui::e(Ui::url('novinka', ['id' => $id, 'krok' => '3'])) . '">' . Ui::csrf()
       . '<input type="hidden" name="a" value="novinka-krok"><input type="hidden" name="krok" value="3"><input type="hidden" name="id" value="' . Ui::e($id) . '"><input type="hidden" name="verzia" value="' . (int)$n['verzia'] . '">';
    if (!$maCennik) {
        // cenník rovno tu: tri prázdne riadky (po chybe to, čo majiteľ napísal)
        $kl = bf_poradie($P, [], false) ?: ['n0', 'n1', 'n2'];
        $rows = array_map(fn($k) => ['k' => $k, 'nazov' => bf($P, ['r', $k, 'nazov'], ''), 'pozn' => bf($P, ['r', $k, 'pozn'], ''), 'cena' => bf($P, ['r', $k, 'cena'], '')], $kl);
        $h .= '<h2 id="ceny">Ceny (nepovinné)</h2><p class="pomocka">Napíšte výrobky a ceny, na stránke z nich bude cenník. ' . Ui::e(Bloky::VETA_CENA) . ' Prázdny riadok sa vynechá.</p>'
            . Ui::cennik('riadky', 'r', $rows, ['mena' => ['nazov' => 'nazov', 'pozn' => 'pozn', 'cena' => 'cena'], 'poradie' => true])
            . '<label class="pole"><span>Nadpis cenníka (nepovinné)</span><input name="nadpis" value="' . Ui::e(bf($P, ['nadpis'], '')) . '" data-pocitadlo data-max="' . Bloky::NADPIS . '" placeholder="napr. Cenník dlažby"></label>';
    }
    $h .= '</form>' . zoznam_blokov($n, 'f-krok3');
    // ďalšie nastavenia patria k tomu istému formuláru (atribút form): kde sa novinka ukáže
    $akt = [];
    foreach ($D['novinky']['kategorie'] as $kk => $zoz) if (in_array($id, $zoz, true)) $akt[] = $kk;
    $fa = ' form="f-krok3"';
    $h .= '<details class="dalsie-nast"><summary>Ďalšie nastavenia</summary><input type="hidden" name="nastavenia" value="1"' . $fa . '>'
        . '<label class="prepinac"><input type="checkbox" name="na_uvode" value="1"' . $fa . (!empty($n['na_uvode']) ? ' checked' : '') . '> <span>Ukázať na úvodnej stránke (najviac 4 novinky)</span></label>'
        . '<details class="kat vnutri"><summary>Súvisí s kategóriou katalógu</summary><div class="stlpce">';
    foreach (Katalog::moznosti($D) as $p => [$nz, $hl]) $h .= '<label class="prepinac maly' . ($hl > 1 ? ' vnor' : '') . '"><input type="checkbox" name="kategorie[]" value="' . Ui::e($p) . '"' . $fa . (in_array($p, $akt, true) ? ' checked' : '') . '> <span>' . Ui::e(Bloky::bezTucneho($nz)) . '</span></label>';
    $h .= '</div></details><p class="pomocka">Malú kartu, veľkú fotku hore a to, ako stránku ukáže Google, správa pripraví sama. Zmeníte ich tu (najprv uložte, čo ste napísali):</p>'
        . '<p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('novinka', ['id' => $id])) . '">Všetky nastavenia novinky</a></p></details>'
        . Ui::ulozit(true, 'f-krok3');
    Ui::stranka('Nová novinka', $h, 'novinky');
}

function akcia_novinka_nova(): void
{
    [$D, $e, $nid] = Obsah::novinkaNova(Zmena::pracovne(), $_POST);
    if ($e) { $_SESSION['formular'] = $_POST; Ui::presmeruj('novinka', ['id' => 'nova'], $e, 'chyba'); }
    $i = Obsah::index($D, (string)$nid);
    if ($e = Zmena::ulozKoncept($D, 'Nová novinka: ' . $D['novinky']['novinky'][$i]['nazov'], ['novinka', ['id' => $nid, 'krok' => '3']])) { $_SESSION['formular'] = $_POST; Ui::presmeruj('novinka', ['id' => 'nova'], $e, 'chyba'); }
    Ui::presmeruj('novinka', ['id' => $nid, 'krok' => '2']);
}

/** Kroky 2 a 3 sprievodcu novou novinkou. Krok mimo poradia (novinka neexistuje alebo už je na webe) sa odmietne. */
function akcia_novinka_krok(): void
{
    $id = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
    $krok = ($_POST['krok'] ?? '') === '2' ? '2' : (($_POST['krok'] ?? '') === '3' ? '3' : '');
    $D = Zmena::pracovne();
    $i = preg_match('/^[a-z0-9-]{1,80}$/', $id) ? Obsah::index($D, $id) : null;
    if ($i === null || $krok === '') Ui::presmeruj('novinky', [], 'Novinka neexistuje. Začnite znova tlačidlom + Pridať novinku.', 'chyba');
    $n = $D['novinky']['novinky'][$i];
    if (novinka_na_webe($n) || !array_key_exists('bloky', $n)) Ui::presmeruj('novinka', ['id' => $id], 'Táto novinka už je na webe. Upravte ju tu.', 'var');
    $popis = 'Nová novinka: ' . $n['nazov'];
    $q = ['id' => $id, 'krok' => $krok];
    if ($krok === '2') {
        [$X, $e, $var] = Obsah::novinkaKrok2($D, $id, $_POST, $_FILES);
        if ($e) Ui::presmeruj('novinka', $q, $e, 'chyba');
        if ($X !== $D && ($e = Zmena::ulozKoncept($X, $popis, ['novinka', ['id' => $id, 'krok' => '3']]))) Ui::presmeruj('novinka', $q, $e, 'chyba');
        Ui::presmeruj('novinka', ['id' => $id, 'krok' => '3'], $var ? implode(' ', $var) : null, 'var');
    }
    [$X, $e, $var] = Obsah::novinkaKrok3($D, $id, $_POST);
    // tlačidlo Pridať (nová časť stránky) odoslalo ten istý formulár: rozpísaný cenník sa uloží a otvorí sa nová časť
    $pridat = is_string($_POST['pridat'] ?? null) && in_array($_POST['pridat'], Bloky::NOVE, true) ? $_POST['pridat'] : null;
    if ($pridat !== null && !$e) {
        if ($e = Zmena::ulozKoncept($X, $popis, ['novinka', $q])) { $_SESSION['formular'] = $_POST; Ui::presmeruj('novinka', $q, $e, 'chyba'); }
        Ui::presmeruj('blok', ['id' => $id, 'b' => 'nova', 'typ' => $pridat]);
    }
    uloz_a_nahlad($X, $e, $popis, 'novinka', $q, $var);
}

function obrazovka_novinka(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $K = $DK['k'];
    $id = (string)($_GET['id'] ?? '');
    if ($id === 'nova') novinka_krok1();   // (krok v adrese pri novinke, ktorá ešte nevznikla, neplatí: začína sa od prvého)
    $i = Obsah::index($D, $id);
    if ($i === null) Ui::chyba('Novinka neexistuje.', 404);
    $n = $D['novinky']['novinky'][$i];
    $naWebe = novinka_na_webe($n);
    $maBloky = array_key_exists('bloky', $n);
    $krok = is_string($_GET['krok'] ?? null) ? $_GET['krok'] : '';
    if ($krok !== '') {
        // kroky sprievodcu len pri novinke, ktorá ešte nie je na webe; inak obyčajná obrazovka novinky
        if (!in_array($krok, ['2', '3'], true) || $naWebe || !$maBloky) Ui::presmeruj('novinka', ['id' => $id]);
        if ($krok === '2') novinka_krok2($n);
        novinka_krok3($D, $n);
    }
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    if (!is_array($f) || ($f['a'] ?? '') !== 'novinka') $f = null;
    $v = fn($k, $d) => is_string($f[$k] ?? null) ? $f[$k] : $d;
    // polia hlavného formulára sú aj nad zoznamom častí stránky (ten má vlastné malé formuláre ↑ ↓): patria k nemu atribútom form
    $fa = ' form="f-novinka"';
    $h = '';
    if ($naWebe) $h .= '<p class="odkazy naweb"><a href="' . Ui::e(Ui::web($n['stranka'])) . '" target="_blank" rel="noopener">Otvoriť novinku na webe ↗</a></p>';
    else $h .= '<p class="pomocka">Táto novinka ešte nie je na webe. Bude tam, keď ťuknete Pozrieť a zverejniť a potom Zverejniť.</p>';
    if (!$n['viditelna']) $h .= '<div class="hlaska var">Novinka je skrytá. Na webe je len stránka s vetou, že už nie je v ponuke.</div>';
    $h .= '<label class="pole"><span>Názov novinky</span><input name="nazov"' . $fa . ' required value="' . Ui::e($v('nazov', $n['nazov'])) . '" data-pocitadlo data-max="45" placeholder="napr. Dlažba Holland – nové farby"><small>2 až 7 slov, najviac 45 znakov.</small></label>'
        . '<label class="pole"><span>Krátky popis (na malej karte a pod nadpisom)</span><textarea name="popis"' . $fa . ' required rows="3" data-pocitadlo data-max="200">' . Ui::e($v('popis', $n['popis'])) . '</textarea><small>30 až 200 znakov.</small></label>';
    if ($maBloky) $h .= zoznam_blokov($n);
    else $h .= '<div class="hlaska var">' . ($n['zdroj'] === 'sprava'
        ? 'Cenník, nadpisy a ďalší obsah pridáte, keď správa pripraví stránky noviniek. Stane sa to samo pri ďalšom otvorení správy.'
        : 'Pôvodný obsah tejto novinky sa zatiaľ nedá upravovať (príprava sa nepodarila). Zavolajte programátora.') . '</div>'
        . (Obsah::maKoniec($n) || $n['zdroj'] === 'sprava' ? '<ul class="zoznam bloky">' . riadok_konca($n) . '</ul>' : '');
    // malá karta v zozname noviniek a na úvode
    $k = $n['karta'];
    $druh = $v('karta_druh', $k['druh'] ?? 'prazdna');
    $cennik = (bool)array_filter($n['bloky'] ?? [], fn($b) => ($b['typ'] ?? '') === 'cennik');
    $kv = Vykreslenie::karta_novinky($n, $n['stranka']);
    $h .= '<form id="f-novinka" class="sekcie" method="post" action="index.php?s=novinka&amp;id=' . Ui::e($id) . '" enctype="multipart/form-data">' . Ui::csrf()
        . '<input type="hidden" name="a" value="novinka"><input type="hidden" name="id" value="' . Ui::e($id) . '"><input type="hidden" name="verzia" value="' . (int)$n['verzia'] . '">'
        . '<details id="karta" class="sekcia"' . ($f !== null ? ' open' : '') . '><summary>Malá karta v zozname (' . ($kv['foto'] ? 'fotka' : ($kv['dlazdica'] ? 'cena ' . Ui::e($kv['dlazdica']['suma']) : 'bez obrázka')) . ')</summary>'
        . '<p class="pomocka">Takto je novinka v zozname Novinky a na úvodnej stránke.</p>'
        . '<fieldset class="pole"><legend>Obrázok na karte</legend><div class="cipy">';
    foreach (['foto' => 'Fotka', 'cena' => 'Cena', 'prazdna' => 'Bez obrázka'] as $kd => $nz)
        $h .= '<label class="cip"><input type="radio" name="karta_druh" value="' . $kd . '"' . ($druh === $kd ? ' checked' : '') . '><span>' . $nz . '</span></label>';
    $h .= '</div></fieldset><fieldset class="tabulka"><legend>Cena na karte</legend>'
        . '<label class="pole"><span>Nad cenou</span><input name="karta_nad" value="' . Ui::e($v('karta_nad', $k['nad'] ?? $n['nazov'])) . '" data-pocitadlo data-max="40" placeholder="napr. Dekoračné kamene"></label>'
        . '<label class="pole"><span>Cena</span><input name="karta_cena" value="' . Ui::e($v('karta_cena', $k['cena'] ?? '')) . '" placeholder="napr. od 8,95 €"></label>'
        . ($cennik ? '<label class="prepinac"><input type="checkbox" name="karta_auto" value="1"' . (($f ? !empty($f['karta_auto']) : !empty($k['auto'])) ? ' checked' : '') . '> <span>Najnižšia cena z cenníka' . (($a = Vykreslenie::karta_auto($n)) !== null ? ' (teraz ' . Ui::e($a) . ')' : '') . '</span></label>' : '')
        . '<label class="pole"><span>Pod cenou (nepovinné)</span><input name="karta_pod" value="' . Ui::e($v('karta_pod', $k['pod'] ?? '')) . '" data-pocitadlo data-max="50" placeholder="napr. za vrece 25 kg s DPH"></label></fieldset>';
    // fotka na karte: z fotiek novinky, alebo vlastná z telefónu či počítača (výrez 4 : 3)
    $fotky = Obsah::fotkyKarty($n);
    $vlastna = ($k['druh'] ?? '') === 'foto' && !empty($k['vlastna']);
    $vyb = $v('karta_foto', ($k['druh'] ?? '') === 'foto' ? $k['src'] : '');
    $h .= '<fieldset class="pole"><legend>Fotka na karte</legend>';
    if ($fotky || $vlastna) {
        $h .= '<div class="hlavicky">';
        if ($vlastna) $h .= '<label class="hl"><input type="radio" name="karta_foto" value="' . Ui::e($k['src']) . '"' . ($k['src'] === $vyb ? ' checked' : '') . ' aria-label="Vlastná fotka na kartu"><img src="../' . Ui::e($k['src']) . '" alt="" loading="lazy" width="120" height="90"></label>';
        foreach ($fotky as $src => $x) $h .= '<label class="hl"><input type="radio" name="karta_foto" value="' . Ui::e($src) . '"' . ($src === $vyb ? ' checked' : '') . ' aria-label="Fotka ' . Ui::e(basename($src)) . '"><img src="../' . Ui::e($src) . '" alt="" loading="lazy" width="120" height="90"></label>';
        $h .= '</div><p class="pomocka">Vyberte z fotiek novinky, alebo nahrajte vlastnú fotku len na kartu:</p>';
    }
    $h .= Ui::fotka('karta_vlastna', "karta:novinka:$id", ['nadpis' => 'Vlastná fotka na kartu', 'pomoc' => 'Z telefónu alebo počítača. Web ju oreže na šírku (4 : 3).']) . '</fieldset>'
        . '<label class="pole"><span>Text na úvodnej stránke (nepovinné)</span><textarea name="popis_uvod" rows="3" data-pocitadlo data-max="200">' . Ui::e($v('popis_uvod', (string)($n['popis_uvod'] ?? ''))) . '</textarea><small>Ak necháte prázdne, na úvode bude krátky popis.</small></label></details>';
    // ďalšie nastavenia: kde sa zobrazí, veľká fotka hore, ako stránku ukáže Google, odpoveď chatu na otázku o cene
    $seo = $n['seo'] ?? ['h1' => '', 'titulok' => '', 'popis' => ''];
    $h .= '<details id="dalsie" class="sekcia dalsie-nast"' . (!empty($_SESSION['otvor_dalsie']) || $f !== null ? ' open' : '') . '><summary>Ďalšie nastavenia</summary>';
    unset($_SESSION['otvor_dalsie']);
    $h .= '<label class="prepinac"><input type="checkbox" name="na_uvode" value="1"' . (($f ? !empty($f['na_uvode']) : !empty($n['na_uvode'])) ? ' checked' : '') . '> <span>Ukázať na úvodnej stránke (najviac 4 novinky)</span></label>'
        . '<details class="kat vnutri"><summary>Súvisí s kategóriou katalógu</summary><div class="stlpce">';
    $akt = [];
    foreach ($D['novinky']['kategorie'] as $kk => $zoz) if (in_array($n['id'], $zoz, true)) $akt[] = $kk;
    foreach (Katalog::moznosti($D) as $p => [$nz, $hl]) $h .= '<label class="prepinac maly' . ($hl > 1 ? ' vnor' : '') . '"><input type="checkbox" name="kategorie[]" value="' . Ui::e($p) . '"' . (in_array($p, $akt, true) ? ' checked' : '') . '> <span>' . Ui::e(Bloky::bezTucneho($nz)) . '</span></label>';
    $h .= '</div></details>' . pole_velka_fotka('novinka', $n, Miesto::jeNahrata($n['hlavicka'] ?? null) ? 'ponechat' : (is_string($n['hlavicka'] ?? null) ? $n['hlavicka'] : ''))
        . '<h3>Ako stránku ukáže Google</h3><p class="pomocka">Ak niečo prepíšete, správa to už sama nezmení. Keď vymažete všetky tri polia, zloží ich znova z názvu a popisu.</p>'
        . '<label class="pole"><span>Nadpis stránky</span><input name="seo_h1" value="' . Ui::e($v('seo_h1', $seo['h1'])) . '" data-pocitadlo data-max="45"><small>2 až 7 slov.</small></label>'
        . '<label class="pole"><span>Názov pre Google</span><input name="seo_titulok" value="' . Ui::e($v('seo_titulok', $seo['titulok'])) . '" data-pocitadlo data-max="31"><small>Najviac 31 znakov; za ním sa pridá „| Stavebniny Richtárik Nitra“.</small></label>'
        . '<label class="pole"><span>Popis pre Google</span><textarea name="seo_popis" rows="3" data-pocitadlo data-max="155">' . Ui::e($v('seo_popis', $seo['popis'])) . '</textarea><small>120 až 155 znakov.</small></label>';
    if (is_array($n['asistent'] ?? null))
        $h .= '<label class="pole"><span>Odpoveď chatu na otázku o cene</span><textarea name="asistent_odpoved" rows="4" data-pocitadlo data-max="600">' . Ui::e($v('asistent_odpoved', (string)$n['asistent']['odpoved'])) . '</textarea><small>Takto odpovie chat na webe, keď sa zákazník opýta na cenu.</small></label>';
    $h .= '</details></form>';
    $h .= '<div class="skryt">' . ($n['viditelna']
        ? Ui::tlacidlo('novinka-skryt', 'Skryť novinku z webu', 'nebezpecne', ['id' => $n['id']], 'novinky', 'Novinka zmizne zo zoznamu, z úvodu, z katalógu a z hľadania. Stránka ostane s vetou, že už nie je v ponuke. Pokračovať?')
        : Ui::tlacidlo('novinka-zobrazit', 'Znova zobraziť novinku', 'druhe', ['id' => $n['id']], 'novinky')) . '</div>' . Ui::ulozit(true, 'f-novinka');
    Ui::stranka($n['nazov'], $h, 'novinky');
}

/** Riadok zoznamu častí stránky: text, fotky a PDF na konci stránky novinky (jedna časť s vlastnou obrazovkou). */
function riadok_konca(array $n): string
{
    $u = Ui::e(Ui::url('novinka-koniec', ['id' => $n['id']]));
    $prva = $n['fotky'][0] ?? null;
    return '<li><a class="riadok s-nahladom" href="' . $u . '">' . nahlad_casti($prva ? Miesto::nahlad($prva) : null, '¶') . '<span class="txt"><b>Text, fotky a PDF na konci stránky</b><small>' . Ui::e(Obsah::maKoniec($n) ? Obsah::suhrnKonca($n) : 'zatiaľ prázdne') . '</small></span></a></li>';
}

/** Text, fotky a PDF na konci stránky novinky (novinky pridané v správe skôr a doplnky starých): jedna časť stránky. */
function obrazovka_novinka_koniec(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $id = (string)($_GET['id'] ?? '');
    $i = Obsah::index($D, $id);
    if ($i === null) Ui::chyba('Novinka neexistuje.', 404);
    $n = $D['novinky']['novinky'][$i];
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    if (!is_array($f) || ($f['a'] ?? '') !== 'novinka-koniec') $f = null;
    $m = Miesto::najdi($D, "novinka:$id:fotky");
    $h = '<p class="vela">Novinka „' . Ui::e($n['nazov']) . '“. Táto časť je na konci stránky, pod ostatným obsahom.</p>'
       . '<form id="f-koniec" method="post" action="' . Ui::e(Ui::url('novinka-koniec', ['id' => $id])) . '" enctype="multipart/form-data">' . Ui::csrf()
       . '<input type="hidden" name="a" value="novinka-koniec"><input type="hidden" name="id" value="' . Ui::e($id) . '"><input type="hidden" name="verzia" value="' . (int)$n['verzia'] . '">'
       . Ui::text('text', is_string($f['text'] ?? null) ? $f['text'] : implode("\n\n", $n['odseky']), ['nadpis' => 'Text', 'riadky' => 7, 'pomoc' => 'Odseky oddeľte prázdnym riadkom.'])
       . '<h2>Fotky</h2>' . Ui::fotky('foto', "novinka:$id:fotky", ['fotky' => $m ? fotky_mriezky($DK, $m) : [], 'pomoc' => 'Môžete vybrať viac fotiek naraz. Popis doplníte ťuknutím na fotku.'])
       . '<h2>PDF</h2>';
    $riadky = [];
    foreach ($n['pdf'] as $j => $p) $riadky[] = '<label class="prepinac"><input type="checkbox" name="pdf_zmazat[' . $j . ']" value="1"> <span>Odstrániť: ' . Ui::e($p['text']) . '</span></label>';
    $h .= Ui::subory('pdf', "novinka:$id:pdf", ['nadpis' => 'Pridať PDF (leták, technický list)', 'riadky' => $riadky]) . '</form>' . Ui::ulozit(true, 'f-koniec');
    Ui::stranka('Koniec stránky novinky', $h, 'novinka', true, ['id' => $id]);
}

function akcia_novinka_koniec(): void
{
    $id = is_string($_POST['id'] ?? null) && preg_match('/^[a-z0-9-]{1,80}$/', $_POST['id']) ? $_POST['id'] : '';
    $D = Zmena::pracovne();
    $i = Obsah::index($D, $id);
    if ($i === null) Ui::presmeruj('novinky', [], 'Novinka neexistuje.', 'chyba');
    [$X, $e, $var] = Obsah::novinkaKoniec($D, $id, $_POST, $_FILES);
    uloz_a_nahlad($X, $e, 'Novinka: ' . $D['novinky']['novinky'][$i]['nazov'], 'novinka-koniec', ['id' => $id], $var, null, ['novinka', ['id' => $id]]);
}

function akcia_novinka(): void
{
    $id = (string)($_POST['id'] ?? '');
    $nova = $id === 'nova';
    [$D, $e, $var, $nid] = Obsah::novinka(Zmena::pracovne(), $nova ? null : $id, $_POST, $_FILES);
    if ($e && (str_contains($e, '„Ďalšie nastavenia“') || str_contains($e, 'pre Google') || str_contains($e, 'Odpoveď chatu') || str_contains($e, 'Nadpis stránky'))) $_SESSION['otvor_dalsie'] = 1;
    $i = Obsah::index($D, (string)$nid);
    // „Uložiť a zmeniť ešte niečo“ pri novinke, ktorá ešte nie je na webe, vráti na tretí krok sprievodcu
    uloz_a_nahlad($D, $e, ($nova ? 'Nová novinka: ' : 'Novinka: ') . ($i !== null ? $D['novinky']['novinky'][$i]['nazov'] : ''), 'novinka', ['id' => $nova && !$e ? $nid : $id], $var, null,
        $i !== null && !$nova ? spat_novinky($D['novinky']['novinky'][$i]) : null);
}

function akcia_novinky_zoznam(string $a): void
{
    $id = (string)($_POST['id'] ?? '');
    $D = Zmena::pracovne();
    if ($a === 'novinka-vyssie' || $a === 'novinka-nizsie') {
        [$D] = Obsah::novinkaPosun($D, $id, $a === 'novinka-vyssie' ? -1 : 1);
        if ($e = Zmena::ulozKoncept($D, 'Poradie noviniek', ['novinky', []])) Ui::presmeruj('novinky', [], $e, 'chyba');
        Ui::presmeruj('novinky');
    }
    [$D, $e] = Obsah::novinkaViditelnost($D, $id, $a === 'novinka-zobrazit');
    $i = Obsah::index($D, $id);
    uloz_a_nahlad($D, $e, ($a === 'novinka-zobrazit' ? 'Znova zobraziť novinku: ' : 'Skryť novinku: ') . ($i !== null ? $D['novinky']['novinky'][$i]['nazov'] : ''), 'novinka', ['id' => $id]);
}

// ---------- oznam k otváracím hodinám ----------
function vynimky_html(array $D): string
{
    $h = '<h2>Sviatok, dovolenka alebo iné hodiny</h2><p class="pomocka">Oznam sa ukáže pri hodinách v päte každej stránky, na Kontakte a na úvode. Bežné hodiny (hore) sa nemenia. Po poslednom dni oznamu web ukáže opäť len bežné hodiny.</p>';
    $vyn = $D['firma']['vynimky'] ?? [];
    if ($vyn) {
        $h .= '<ul class="zoznam">';
        foreach (array_values($vyn) as $i => $v) $h .= '<li><span class="riadok"><b>' . Ui::e(Vykreslenie::vynimka_text($v)) . '</b>' . ($v['do'] < date('Y-m-d') ? '<span class="znak sivy">skončil</span>' : '') . '</span><div class="posun">'
            . Ui::tlacidlo('vynimka-zmazat', 'Odstrániť', 'maly', ['i' => $i], 'hodiny', 'Oznam zmizne z webu. Pokračovať?') . '</div></li>';
        $h .= '</ul>';
    }
    $dnes = date('Y-m-d');
    $h .= '<form method="post" action="index.php?s=hodiny" class="vynimka">' . Ui::csrf() . '<input type="hidden" name="a" value="vynimka-pridat">'
        . '<div class="dva-stlpce"><label class="pole"><span>Od</span><input type="date" name="od" required min="' . $dnes . '" value="' . $dnes . '"></label>'
        . '<label class="pole"><span>Do (vrátane)</span><input type="date" name="do" min="' . $dnes . '" value="' . $dnes . '"></label></div>'
        . '<fieldset class="pole"><legend>V tieto dni je predajňa</legend><label class="prepinac"><input type="radio" name="druh" value="zatvorene" checked> <span>Zatvorená</span></label>'
        . '<label class="prepinac"><input type="radio" name="druh" value="otvorene"> <span>Otvorená v inom čase:</span></label>'
        . '<div class="dva-stlpce"><label class="cas"><span>od</span><input type="time" name="cas_od" value="07:00" step="900"></label><label class="cas"><span>do</span><input type="time" name="cas_do" value="12:00" step="900"></label></div></fieldset>'
        . '<label class="pole"><span>Názov (nepovinné)</span><input name="nazov" placeholder="napr. Vianoce, Inventúra" data-pocitadlo data-max="30"></label>'
        . Ui::ulozit(false) . '</form>';
    return $h;
}

function akcia_vynimka(string $a): void
{
    $D = Zmena::pracovne();
    if ($a === 'vynimka-pridat') { [$D, $e] = Obsah::vynimkaPridat($D, $_POST); uloz_a_nahlad($D, $e, 'Oznam k otváracím hodinám', 'hodiny'); }
    [$D, $e] = Obsah::vynimkaZmazat($D, (int)($_POST['i'] ?? -1));
    uloz_a_nahlad($D, $e, 'Odstránený oznam k hodinám', 'hodiny');
}

// ---------- galéria ----------
/** Čo je kde: veta pod nadpisom albumu. */
const GALERIA_KDE = ['letaky' => 'Stránka Akciový leták, časť Letáky a bannery. Opravený leták alebo banner nahráte tak, že naň ťuknete a zvolíte Vymeniť.',
                     'grafika' => 'Stránka Galéria. Obrázok s telefónom, e-mailom alebo hodinami sa ukazuje, len kým sú údaje v správe rovnaké ako na ňom. Vizitka je aj v päte každej stránky, zákaznícka karta na úvode a v Službách, tabuľa na Kontakte.',
                     'na-webe' => 'Stránky Kontakt a Služby. Obrázok s telefónom, e-mailom alebo hodinami sa ukazuje, len kým sú údaje v správe rovnaké ako na ňom. Nový obrázok nahráte tak, že naň ťuknete a zvolíte Vymeniť.'];

function obrazovka_galeria(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $h = '<p class="vela">Fotky na stránke Galéria, vaše letáky a bannery na stránke Akciový leták a logá a firemná grafika. Fotky pridáte z telefónu aj z počítača, aj viac naraz. Nové fotky idú na začiatok albumu.</p>';
    $moje = array_column(ObsahStranok::albumyMajitela($D), 'id');
    foreach ($D['galeria']['albumy'] as $a) {
        if (in_array($a['id'], $moje, true)) continue;   // albumy majiteľa majú vlastnú obrazovku (zoznam nižšie)
        $g = in_array($a['id'], Obsah::ALBUMY_GRAFIKY, true);
        $m = Miesto::najdi($D, 'galeria:' . $a['id']);
        if (!$m) continue;
        $vid = count(array_filter($a['fotky'], fn($x) => Vykreslenie::fotka_na_webe($DK, $x)));
        $h .= '<h2 id="album-' . Ui::e($a['id']) . '">' . Ui::e($a['nadpis']) . ' <small>(' . Ui::e($g ? Vykreslenie::obrazky($vid) : Vykreslenie::fotografie($vid)) . ' na webe)</small></h2>'
            . (isset(GALERIA_KDE[$a['id']]) ? '<p class="pomocka">' . Ui::e(GALERIA_KDE[$a['id']]) . '</p>' : '');
        // obrázky na stránkach majú pevné miesto: dajú sa len vymeniť (bez pridávania)
        if ($a['id'] === 'na-webe') { $h .= Ui::mriezka($m['kluc'], fotky_mriezky($DK, $m), true, 'Ťuknite na obrázok: vymeniť alebo popis.'); continue; }
        $h .= '<form method="post" action="index.php?s=galeria" enctype="multipart/form-data" class="nove-fotky">' . Ui::csrf() . '<input type="hidden" name="a" value="fotky-pridat"><input type="hidden" name="miesto" value="' . Ui::e($m['kluc']) . '">'
            . Ui::fotky('foto', $m['kluc'], ['fotky' => fotky_mriezky($DK, $m), 'cele' => $g, 'povinne' => true, 'pomoc' => 'Môžete vybrať viac fotiek naraz. Popis fotky je nepovinný, doplníte ho ťuknutím na fotku.'])
            . Ui::ulozit() . '</form>';
        if ($a['id'] === 'predajna') $h .= galeria_albumy_majitela($D, $DK);
    }
    Ui::stranka('Galéria', $h, 'dalsie');
}

function akcia_galeria(string $a): void
{
    $ukon = substr($a, 8);
    [$D, $e, $var] = Obsah::galeria(Zmena::pracovne(), $ukon, $_POST, $_FILES);
    // album majiteľa: späť na jeho obrazovku
    $sp = Miesto::najdi(Zmena::pracovne(), 'galeria:' . (string)($_POST['album'] ?? ''))['spat'] ?? ['galeria', []];
    if ($sp[0] === 'album') uloz_a_nahlad($D, $e, ['pridat' => 'Nová fotka v galérii', 'nahradit' => 'Nahradená fotka v galérii', 'popis' => 'Popis fotky v galérii'][$ukon] ?? 'Galéria', 'album', $sp[1], $var, null, $sp);
    if (in_array($ukon, ['vyssie', 'nizsie'], true) && !$e) {
        if ($e = Zmena::ulozKoncept($D, 'Poradie fotiek v galérii', ['galeria', []])) Ui::presmeruj('galeria', [], $e, 'chyba');
        Ui::presmeruj('galeria');
    }
    uloz_a_nahlad($D, $e, ['pridat' => 'Nová fotka v galérii', 'nahradit' => 'Nahradená fotka v galérii', 'popis' => 'Popis fotky v galérii', 'skryt' => 'Skrytá fotka v galérii', 'zobrazit' => 'Zobrazená fotka v galérii'][$ukon] ?? 'Galéria', 'galeria', [], $var);
}

// ---------- texty stránok ----------
function obrazovka_texty(): void
{
    $D = Zmena::pracovne();
    $T = $D['texty'];
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $v = fn($k, $d) => is_string($f[$k] ?? null) ? $f[$k] : $d;
    $pole = fn($k, $d, $riadky = 3) => '<label class="pole"><span>' . Ui::e(Obsah::TEXTY[$k][0]) . ' <a class="maly-odkaz" href="' . Ui::e(Ui::web(Obsah::TEXTY[$k][1])) . '" target="_blank" rel="noopener">pozrieť ↗</a></span><textarea name="' . $k . '" rows="' . $riadky . '" data-pocitadlo data-max="' . (Obsah::TEXTY[$k][3] * ($riadky > 3 ? 4 : 1)) . '">' . Ui::e($v($k, $d)) . '</textarea></label>';
    $h = '<p class="vela">Vybrané texty stránok. Mení sa len text, vzhľad ostáva. Odseky oddeľte prázdnym riadkom.</p>'
       . '<form method="post" action="index.php?s=texty">' . Ui::csrf() . '<input type="hidden" name="a" value="texty">'
       . '<h2>Úvodná stránka</h2>' . $pole('uvod_lede', $T['uvod_lede']) . $pole('uvod_onas', implode("\n\n", $T['uvod_onas']), 6)
       . '<h2>Služby</h2>' . $pole('sluzby_uvod', $T['sluzby_uvod']);
    foreach (['sluzby' => 'Služba', 'doprava' => 'Bod'] as $k => $nz) {
        if ($k === 'doprava') $h .= '<h2>O nás</h2>' . $pole('onas', implode("\n\n", $T['onas']), 8) . '<h2>Doprava</h2><p class="pomocka">Slovo {telefon} sa na webe zmení na telefónne číslo s odkazom.</p>';
        $zoz = $T[$k]; $zoz[] = ['', ''];
        foreach ($zoz as $i => [$t, $d]) $h .= '<fieldset class="tabulka"><legend>' . $nz . ' ' . ($i + 1) . ($t === '' ? ' (nová, nepovinné)' : '') . '</legend><label class="pole"><span>Nadpis</span><input name="' . $k . '[' . $i . '][nazov]" value="' . Ui::e($t) . '" data-pocitadlo data-max="60"></label>'
            . '<label class="pole"><span>Text</span><textarea name="' . $k . '[' . $i . '][text]" rows="3" data-pocitadlo data-max="300">' . Ui::e($d) . '</textarea></label></fieldset>';
        $h .= '<p class="pomocka">Bod odstránite tak, že vymažete jeho nadpis aj text.</p>';
    }
    // veta pod nadpisom Novinky (po príprave starých stránok): vlastná, alebo zložená z názvov noviniek
    $nl = array_filter(Obsah::NOVINKY_LEDE, fn($k) => array_key_exists($k, $T), ARRAY_FILTER_USE_KEY);
    if ($nl) {
        $h .= '<h2>Novinky</h2><p class="pomocka">Veta pod nadpisom Novinky. Keď je zaškrtnuté Skladať automaticky, zložia sa názvy noviniek, ktoré sú na webe, a pri skrytí novinky sa veta zmení sama.</p>';
        foreach ($nl as $k => $n) {
            $auto = $f !== null ? !empty($f[$k . '_auto']) : $T[$k] === null;
            $hod = $v($k, is_string($T[$k]) ? $T[$k] : Vykreslenie::novinky_lede(Zmena::sKonstantami($D), $k === 'uvod_novinky_lede'));
            $h .= '<fieldset class="tabulka"><legend>' . Ui::e($n) . ' <a class="maly-odkaz" href="' . Ui::e(Ui::web($k === 'uvod_novinky_lede' ? 'index.html' : 'novinky/index.html')) . '" target="_blank" rel="noopener">pozrieť ↗</a></legend>'
                . '<label class="prepinac"><input type="checkbox" name="' . $k . '_auto" value="1"' . ($auto ? ' checked' : '') . '> <span>Skladať z názvov noviniek automaticky</span></label>'
                . '<label class="pole"><span>Vlastná veta</span><textarea name="' . $k . '" rows="3" data-pocitadlo data-max="250">' . Ui::e($hod) . '</textarea><small>Platí, keď nie je zaškrtnuté Skladať automaticky. Prázdne = bez vety.</small></label></fieldset>';
        }
    }
    // karty služieb na úvode a Vlastná doprava na Službách (po príprave vlny 5)
    if (is_array($T['uvod_sluzby'] ?? null)) {
        $ako = $f !== null ? !empty($f['uvod_ako_sluzby']) : array_map(fn($s) => [$s[0], $s[1]], $T['sluzby']) === $T['uvod_sluzby'];
        $h .= '<h2 id="uvod-sluzby">Služby na úvode</h2><p class="pomocka">Karty služieb na úvodnej stránke. Slovo {telefon} sa na webe zmení na telefónne číslo s odkazom.</p>'
            . '<label class="prepinac"><input type="checkbox" name="uvod_ako_sluzby" value="1"' . ($ako ? ' checked' : '') . '> <span>Na úvode rovnako ako na stránke Služby</span></label>';
        $zoz = $T['uvod_sluzby']; $zoz[] = ['', ''];
        foreach ($zoz as $i => $x) $h .= '<fieldset class="tabulka"><legend>Karta ' . ($i + 1) . ($x[0] === '' ? ' (nová, nepovinné)' : '') . '</legend><label class="pole"><span>Nadpis</span><input name="u[' . $i . '][nazov]" value="' . Ui::e(bf($f, ['u', (string)$i, 'nazov'], (string)$x[0])) . '" data-pocitadlo data-max="60"></label>'
            . '<label class="pole"><span>Text</span><textarea name="u[' . $i . '][text]" rows="3" data-pocitadlo data-max="300">' . Ui::e(bf($f, ['u', (string)$i, 'text'], (string)$x[1])) . '</textarea></label></fieldset>';
        $h .= '<p class="pomocka">Kartu odstránite tak, že vymažete jej nadpis aj text. Keď je zaškrtnuté Na úvode rovnako ako na stránke Služby, karty sa vezmú zo zoznamu služieb vyššie.</p>';
    }
    if (is_array($T['sluzby_doprava'] ?? null)) {
        $sd = $T['sluzby_doprava'];
        $h .= '<h2 id="sluzby-doprava">Vlastná doprava na Službách</h2>'
            . '<label class="pole"><span>Nadpis</span><input name="sd_nadpis" value="' . Ui::e(is_string($f['sd_nadpis'] ?? null) ? $f['sd_nadpis'] : (string)$sd['nadpis']) . '" data-pocitadlo data-max="60"></label>'
            . '<label class="pole"><span>Text</span><textarea id="sd-text" name="sd_text" rows="5" data-pocitadlo data-max="500">' . Ui::e(is_string($f['sd_text'] ?? null) ? $f['sd_text'] : (string)$sd['text']) . '</textarea></label>'
            . '<p class="pomocka">[Doprava] a [Časté otázky] sú na webe odkazy na tie stránky. Obrázok vymeníte vo Fotkách na stránkach.</p>' . cipy_vlozit('sd-text', ['[Doprava]', '[Časté otázky]'])
            . '<p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('fotky-stranok')) . '#miesto-sluzby-doprava">Vymeniť obrázok</a></p>';
    }
    $h .= Ui::ulozit() . '</form>';
    // podmienky dopravy pri akciách majú vlastnú obrazovku (riadky s odkazom na akciu; po príprave starých stránok)
    if (is_array($T['doprava_akcie'] ?? null)) $h .= '<h2>Doprava pri akciách</h2><p class="pomocka">Podmienky dopravy pri jednotlivých akciách na stránke Doprava.</p><p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('doprava')) . '">Upraviť dopravu pri akciách</a></p>';
    if (is_array($T['katalog_lede'] ?? null) && $T['katalog_lede']) $h .= '<h2>Katalóg</h2><p class="pomocka">Veta pod nadpisom každej kategórie katalógu (napríklad Strešné okná).</p><p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('katalog')) . '">Veta pod nadpisom v katalógu</a></p>';
    // staršie letáky, reklama a leták Schiedel sú v Ďalších stránkach (Domov → Ďalšie stránky)
    Ui::stranka('Texty stránok', $h);
}

// ---------- doprava pri akciách (Texty stránok → Doprava pri akciách) ----------
/** Riadok zoznamu dopravy pri akciách: Tovar, Odkaz (výber), Podmienky dopravy, ↑ ↓ Odstrániť. */
function doprava_riadok(string $z, string $k, array $mozn, string $nazov, string $vyber, string $text, bool $zmazat, ?string $terajsi = null, string $pozn = ''): string
{
    $sel = '';
    if ($terajsi !== null) $sel .= '<option value="ponechat"' . ($vyber === 'ponechat' ? ' selected' : '') . '>Terajší odkaz: ' . Ui::e($terajsi) . '</option>';
    foreach ($mozn as $val => [, , $popis]) $sel .= '<option value="' . Ui::e($val) . '"' . ($val === $vyber ? ' selected' : '') . '>' . Ui::e($popis) . '</option>';
    return '<div class="blok-riadok' . ($zmazat ? ' zmazany' : '') . '" data-riadok><input type="hidden" name="poradie_' . $z . '[]" value="' . Ui::e($k) . '">'
         . ($pozn !== '' ? '<p class="pomocka">' . Ui::e($pozn) . '</p>' : '')
         . '<label class="pole"><span>Tovar</span><input name="' . $z . '[' . $k . '][nazov]" value="' . Ui::e($nazov) . '" data-pocitadlo data-max="60" placeholder="napr. Krytina Blachotrapez"></label>'
         . '<label class="pole"><span>Odkaz</span><select name="' . $z . '[' . $k . '][odkaz]">' . $sel . '</select></label>'
         . '<label class="pole"><span>Podmienky dopravy</span><textarea name="' . $z . '[' . $k . '][text]" rows="3" data-pocitadlo data-max="300" placeholder="napr. doprava nad 50 m² 17 € s DPH">' . Ui::e($text) . '</textarea></label>'
         . bf_tlacidla($z . "[$k][zmazat]", $zmazat) . '</div>';
}

function obrazovka_doprava(): void
{
    $D = Zmena::pracovne();
    $da = $D['texty']['doprava_akcie'] ?? null;
    if (!is_array($da)) Ui::presmeruj('texty', [], 'Doprava pri akciách sa zatiaľ nedá upravovať: príprava starých stránok ešte neprebehla alebo sa nepodarila (Viac → Skontrolovať server).', 'var');
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'doprava-akcie' ? $f : null;
    $mozn = Obsah::dopravaOdkazy($D);
    $h = '<p class="vela">Podmienky dopravy pri akciách na stránke <a href="' . Ui::e(Ui::web('doprava.html')) . '" target="_blank" rel="noopener">Doprava ↗</a>. Riadok skrytej akcie alebo novinky sa na webe neukáže sám.</p>'
       . '<form method="post" action="index.php?s=doprava">' . Ui::csrf() . '<input type="hidden" name="a" value="doprava-akcie">';
    foreach (['c' => ['cennik', 'Podľa cenníka akcií', 'Riadky pod vetou „Podľa cenníka akcií z …“ (dátum je z cenníka).'], 'd' => ['dalsie', 'Pri ďalších akciách', '']] as $z => [$kl, $nadpis, $pom]) {
        $st = array_values($da[$kl] ?? []);
        $h .= '<h2>' . Ui::e($nadpis) . '</h2>' . ($pom !== '' ? '<p class="pomocka">' . Ui::e($pom) . '</p>' : '');
        if ($z === 'd') $h .= '<label class="pole"><span>Veta nad ďalšími akciami</span><input id="doprava-uvod" name="dalsie_uvod" value="' . Ui::e(bf($P, ['dalsie_uvod'], (string)($da['dalsie_uvod'] ?? ''))) . '" data-pocitadlo data-max="200"></label>'
            . '<p class="pomocka">[Akcie] je na webe odkaz na stránku Akcie.</p>' . cipy_vlozit('doprava-uvod', ['[Akcie]']);
        $kluce = [];
        if ($P !== null) { foreach ((array)($P['poradie_' . $z] ?? []) as $k) if (is_string($k) && preg_match('/^[rn]\d{1,3}$/', $k) && ($k[0] === 'n' || isset($st[(int)substr($k, 1)]))) $kluce[] = $k; }
        else { $kluce = array_map(fn($i) => "r$i", array_keys($st)); $kluce[] = 'n0'; }
        $rows = [];
        foreach ($kluce as $k) {
            $s = $k[0] === 'r' ? $st[(int)substr($k, 1)] : null;
            $vyber = $s !== null ? Obsah::dopravaVyber($D, $s) : '';
            $pozn = $s !== null && !Vykreslenie::doprava_polozka_na_webe($D, $s) ? 'Na webe sa teraz neukazuje: akcia alebo novinka je skrytá.' : '';
            $rows[] = doprava_riadok($z, $k, $mozn, bf($P, [$z, $k, 'nazov'], $s['nazov'] ?? ''), bf($P, [$z, $k, 'odkaz'], $vyber), bf($P, [$z, $k, 'text'], $s['text'] ?? ''),
                                     bf_zmazat($P, [$z, $k, 'zmazat']), $s !== null && $vyber === 'ponechat' ? (string)($s['odkaz'] ?? 'bez odkazu') : null, $pozn);
        }
        $h .= bf_zoznam('doprava-' . $z, $rows, doprava_riadok($z, '__N__', $mozn, '', '', '', false), bf_dalsi($kluce), '+ Ďalší riadok');
    }
    $h .= Ui::ulozit() . '</form>';
    Ui::stranka('Doprava pri akciách', $h, 'texty');
}

function akcia_doprava_akcie(): void
{
    [$D, $e] = Obsah::dopravaAkcie(Zmena::pracovne(), $_POST);
    uloz_a_nahlad($D, $e, 'Doprava pri akciách', 'doprava', [], [], null, ['dalsie', []]);
}

function akcia_texty(): void
{
    [$D, $e] = Obsah::texty(Zmena::pracovne(), $_POST);
    uloz_a_nahlad($D, $e, 'Texty stránok', 'texty', [], [], null, ['', []]);
}

// ---------- katalóg: úvodné vety kategórií (Texty stránok → Katalóg) ----------
function obrazovka_katalog(): void
{
    $D = Zmena::pracovne();
    $kl = $D['texty']['katalog_lede'] ?? null;
    if (!is_array($kl) || !$kl) Ui::presmeruj('', [], 'Vety pod nadpisom v katalógu sa zatiaľ nedajú upravovať: príprava starých stránok ešte neprebehla alebo sa nepodarila (Viac → Skontrolovať server).', 'var');
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'katalog-lede' ? $f : null;
    $K = Nastavenie::konstanty();
    $h = '<p class="vela">Veta pod nadpisom každej kategórie katalógu. Píšte len to, čo platí dlhodobo. Akcie sa na stránke kategórie ukazujú samy v rámčeku V akcii.</p>'
       . '<form method="post" action="index.php?s=katalog">' . Ui::csrf() . '<input type="hidden" name="a" value="katalog-lede">';
    foreach (array_keys($kl) as $i => $p)
        $h .= '<label class="pole"><span>' . Ui::e($K['nazvy'][$p] ?? $p) . ' <a class="maly-odkaz" href="' . Ui::e(Ui::web($p)) . '" target="_blank" rel="noopener">pozrieť ↗</a></span><textarea name="l[' . $i . ']" rows="3" data-pocitadlo data-max="250">'
            . Ui::e(is_string($P['l'][$i] ?? null) ? $P['l'][$i] : (string)$kl[$p]) . '</textarea></label>';
    $h .= '<p class="pomocka">Prázdne pole = kategória bez vety.</p>' . Ui::ulozit() . '</form>';
    Ui::stranka('Katalóg', $h, 'domov');
}

function akcia_katalog_lede(): void
{
    // po príprave vlny 6 je veta pod nadpisom v údajoch katalógu (formulár zo staršej obrazovky by nič nezmenil)
    if (Katalog::je(Zmena::pracovne())) Ui::presmeruj('katalog', [], 'Vetu pod nadpisom teraz zmeníte na stránke katalógu: ťuknite na stránku a otvorte Vrch stránky.', 'var');
    [$D, $e] = Obsah::katalogLede(Zmena::pracovne(), $_POST);
    uloz_a_nahlad($D, $e, 'Katalóg: veta pod nadpisom', 'katalog', [], [], null, ['', []]);
}

// ---------- texty pre Google (titulok a popis každej stránky vo vyhľadávaní) ----------
function obrazovka_google(): void
{
    $D = Zmena::pracovne();
    $sk = Obsah::strankyGoogle($D);
    if (!array_filter($sk)) Ui::presmeruj('', [], 'To, ako stránky ukáže Google, sa zatiaľ nedá upraviť: príprava starých stránok ešte neprebehla alebo sa nepodarila (Viac → Skontrolovať server).', 'var');
    $DK = Zmena::sKonstantami($D);
    $p = (string)($_GET['p'] ?? '');
    $vsetky = array_merge(...array_values($sk));
    if ($p === '' || !isset($vsetky[$p])) {
        $h = '<p class="vela">Názov a krátky popis, ktoré Google ukazuje vo výsledkoch hľadania. Na stránke ich zákazník nevidí. Ťuknite na stránku, ktorú chcete zmeniť. Akcie a novinky majú tieto texty vo svojich nastaveniach.</p>';
        foreach ($sk as $skupina => $str) {
            if (!$str) continue;
            $h .= '<h2>' . Ui::e($skupina) . '</h2><ul class="zoznam bloky">';
            foreach ($str as $c => $n) {
                [$tt] = Vykreslenie::seo($DK, $c);
                $h .= '<li><a class="riadok" href="' . Ui::e(Ui::url('google', ['p' => $c])) . '"><b>' . Ui::e($n) . '</b><small>' . Ui::e($tt) . '</small></a><a class="tl maly" href="' . Ui::e(Ui::url('google', ['p' => $c])) . '">Upraviť</a></li>';
            }
            $h .= '</ul>';
        }
        Ui::stranka('Ako stránky ukáže Google', $h, 'viac');
    }
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'google' && ($f['p'] ?? '') === $p ? $f : null;
    [$tt, $dd] = Vykreslenie::seo($DK, $p);
    $pole = Obsah::POPIS_GOOGLE[$p] ?? null;
    if ($pole) $dd = strtr((string)$D[$pole[0]][$pole[1]], $pole[2]);
    $st = Vykreslenie::stranka_google($D, $p);
    $pr = $st && ($st['pripona'] ?? true) === false ? '' : $DK['k']['pripona'];
    $max = 60 - mb_strlen($pr);
    $h = '<p class="vela">Stránka ' . Ui::e($vsetky[$p]) . '. <a href="' . Ui::e(Ui::web($p)) . '" target="_blank" rel="noopener">Pozrieť stránku ↗</a></p>'
       . '<form method="post" action="' . Ui::e(Ui::url('google', ['p' => $p])) . '">' . Ui::csrf() . '<input type="hidden" name="a" value="google"><input type="hidden" name="p" value="' . Ui::e($p) . '">'
       . '<label class="pole"><span>Názov pre Google</span><input name="titulok" value="' . Ui::e(is_string($P['titulok'] ?? null) ? $P['titulok'] : $tt) . '" data-pocitadlo data-max="' . $max . '">'
       . '<small>' . ($pr !== '' ? 'Google za ním ukáže „' . Ui::e(trim($pr, ' |')) . '“. ' : '') . "Najviac $max znakov.</small></label>"
       . '<label class="pole"><span>Popis pre Google</span><textarea id="popis-google" name="popis" rows="4" data-pocitadlo data-max="155">' . Ui::e(is_string($P['popis'] ?? null) ? $P['popis'] : $dd) . '</textarea>'
       . '<small>120 až 155 znakov. Celé vety, bez … na konci.</small></label>'
       . ($pole ? '<p class="pomocka">Slovo v hranatých zátvorkách sa na webe zmení samo (napríklad na dátum cenníka alebo otváracie hodiny).</p>' . cipy_vlozit('popis-google', array_values($pole[2])) : '')
       . Ui::ulozit() . '</form>';
    Ui::stranka('Ako stránku ukáže Google', $h, 'google');
}

function akcia_google(): void
{
    $p = (string)($_POST['p'] ?? '');
    if (!preg_match('#\A[a-z0-9][a-z0-9/-]*\.html\z#', $p)) Ui::presmeruj('google', [], 'Stránka neexistuje.', 'chyba');
    [$D, $e] = Obsah::google(Zmena::pracovne(), $p, $_POST);
    uloz_a_nahlad($D, $e, 'Ako stránku ukáže Google', 'google', ['p' => $p], [], null, ['google', []]);
}

// ---------- kontakt a firma ----------
/** Riadok spôsobu platby: Spôsob platby, Poznámka, ↑ ↓ Odstrániť. */
function platba_riadok(string $k, string $nazov, string $pozn, bool $zmazat): string
{
    return '<div class="blok-riadok' . ($zmazat ? ' zmazany' : '') . '" data-riadok><input type="hidden" name="poradie_p[]" value="' . Ui::e($k) . '">'
         . '<label class="pole"><span>Spôsob platby</span><input name="p[' . $k . '][nazov]" value="' . Ui::e($nazov) . '" data-pocitadlo data-max="60" placeholder="napr. Platba kartou"></label>'
         . '<label class="pole"><span>Poznámka (nepovinné)</span><input name="p[' . $k . '][pozn]" value="' . Ui::e($pozn) . '" data-pocitadlo data-max="60" placeholder="napr. terminál VÚB banky"></label>'
         . bf_tlacidla("p[$k][zmazat]", $zmazat) . '</div>';
}

function obrazovka_kontakt(): void
{
    $D = Zmena::pracovne();
    $F = $D['firma'];
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'kontakt' ? $f : null;
    $v = fn(string $k) => Ui::e(is_string($P[$k] ?? null) ? $P[$k] : (string)($F[$k] ?? ''));
    $h = '<p class="vela">Telefón, e-mail a údaje firmy sú na každej stránke (hore, v päte, na tlačidlách „Zavolať“) aj v údajoch pre Google. Správa ich zmení všade naraz.</p>'
       . '<form method="post" action="index.php?s=kontakt">' . Ui::csrf() . '<input type="hidden" name="a" value="kontakt">'
       . '<h2>Telefón a e-mail</h2>'
       . '<label class="pole"><span>Mobil</span><input name="mobil" required inputmode="tel" autocomplete="off" value="' . $v('mobil') . '"></label>'
       . '<label class="pole"><span>Pevná linka</span><input name="pevna" required inputmode="tel" autocomplete="off" value="' . $v('pevna') . '"></label>'
       . '<label class="pole"><span>E-mail</span><input name="email" type="email" required autocomplete="off" value="' . $v('email') . '"></label>'
       . '<h2>Firma a adresa</h2>'
       . '<label class="pole"><span>Názov firmy</span><input name="majitel" required autocomplete="off" value="' . $v('majitel') . '" data-pocitadlo data-max="80"><small>Ako v živnostenskom registri, napríklad Ing. Mário Richtárik - Stavebniny.</small></label>'
       . '<label class="pole"><span>Ulica a číslo</span><input name="ulica" required autocomplete="off" value="' . $v('ulica') . '" data-pocitadlo data-max="80"></label>'
       . '<label class="pole"><span>PSČ a mesto</span><input name="mesto" required autocomplete="off" value="' . $v('mesto') . '" data-pocitadlo data-max="80"><small>Napríklad 949 05 Nitra, Horné Krškany.</small></label>'
       . '<label class="pole"><span>IČO</span><input name="ico" required inputmode="numeric" autocomplete="off" value="' . $v('ico') . '"></label>'
       . '<label class="pole"><span>DIČ</span><input name="dic" required autocomplete="off" value="' . $v('dic') . '"></label>'
       . '<label class="pole"><span>Odkaz na mapu</span><input name="mapa" type="url" required autocomplete="off" value="' . $v('mapa') . '"><small>Tlačidlo Navigovať do predajne na stránke Kontakt. Odkaz skopírujte z Google Máp (Zdieľať).</small></label>';
    if (is_array($F['platby'] ?? null)) {
        $st = array_values($F['platby']);
        $kl = bf_poradie($P !== null ? ['poradie' => $P['poradie_p'] ?? []] : null, $st);
        $rows = [];
        foreach ($kl as $k) {
            $s = $k[0] === 'r' ? ($st[(int)substr($k, 1)] ?? null) : null;
            $rows[] = platba_riadok($k, bf($P, ['p', $k, 'nazov'], $s['nazov'] ?? ''), bf($P, ['p', $k, 'pozn'], $s['pozn'] ?? ''), bf_zmazat($P, ['p', $k, 'zmazat']));
        }
        $h .= '<h2>Spôsoby platby</h2><p class="pomocka">Na stránke Kontakt v karte Firemné údaje a platba. Poznámka sa ukáže v zátvorke, napríklad Platba kartou (terminál VÚB banky).</p>'
            . bf_zoznam('platby', $rows, platba_riadok('__N__', '', '', false), bf_dalsi($kl), '+ Ďalší spôsob platby');
    }
    $h .= '<p class="pomocka">Niektoré obrázky majú číslo, e-mail alebo adresu priamo v obrázku: „Zavolajte nám“ a „Napíšte nám“ na stránke Kontakt, v Galérii vizitka, zákaznícka karta a tabuľa s adresou a na stránke Akciový leták leták so sortimentom. Po zmene sa z webu skryjú (text na stránkach ostane správny); náhľad ich vymenuje. Letáky a obrázky v Galérii potom nahradíte novými (pred zverejnením tlačidlom Nahradiť teraz alebo v Galérii), obrázky na Kontakte vymení programátor. Keď zmenu vrátite v Zmenách, obrázky sa vrátia.</p>'
        . '<p class="pomocka">Starú adresu správa nahradí všade, kde je napísaná celá. Ak je niekde v inom tvare (napríklad „na Novozámockej ulici“), prepíšte ju v textoch stránok (Domov → Úvod alebo Ďalšie stránky).</p>'
        . Ui::ulozit() . '</form>';
    Ui::stranka('Kontakt a firma', $h);
}

function akcia_kontakt(): void
{
    [$D, $e] = Obsah::kontakt(Zmena::pracovne(), $_POST);
    uloz_a_nahlad($D, $e, 'Kontakt a firma', 'kontakt', [], [], null, ['', []]);
}
