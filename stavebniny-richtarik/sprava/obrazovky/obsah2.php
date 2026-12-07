<?php
// Obrazovky: novinky, oznam k otváracím hodinám, fotky v galérii, texty stránok a kontakt.
defined('SPRAVA') || exit;

function vyber_hlavicky(string $akt, bool $bez = true): string
{
    $K = Nastavenie::konstanty();
    $h = '<div class="hlavicky">' . ($bez ? '<label class="hl bez"><input type="radio" name="hlavicka" value="bez"' . ($akt === '' ? ' checked' : '') . '><span>Bez fotky</span></label>' : '');
    foreach ($K['hlavicky'] as $spec => $x) $h .= '<label class="hl"><input type="radio" name="hlavicka" value="' . Ui::e($spec) . '"' . ($spec === $akt ? ' checked' : '') . ' aria-label="Fotka ' . Ui::e($spec) . '"><img src="../' . Ui::e($x['nahlad']) . '" alt="" loading="lazy" width="120" height="90"></label>';
    return $h . '</div>';
}

// ---------- novinky ----------
function obrazovka_novinky(): void
{
    $D = Zmena::pracovne();
    $vid = count(array_filter($D['novinky']['novinky'], fn($n) => $n['viditelna']));
    $skr = count($D['novinky']['novinky']) - $vid;
    $h = '<p class="vela">' . Ui::pocet($vid, '%d novinka na webe', '%d novinky na webe', '%d noviniek na webe') . ($skr ? ', ' . Ui::pocet($skr, '%d skrytá', '%d skryté', '%d skrytých') : '') . '. Prvé štyri označené „na úvode“ sú aj na úvodnej stránke.</p>'
       . '<p><a class="tl hlavne siroke" href="' . Ui::e(Ui::url('novinka', ['id' => 'nova'])) . '">+ Pridať novinku</a></p><ul class="zoznam">';
    foreach ($D['novinky']['novinky'] as $n) {
        $stav = !$n['viditelna'] ? '<span class="znak sivy">skrytá</span>' : (!empty($n['na_uvode']) ? '<span class="znak">na úvode</span>' : '');
        $h .= '<li class="' . ($n['viditelna'] ? '' : 'skryta') . '"><a class="riadok" href="' . Ui::e(Ui::url('novinka', ['id' => $n['id']])) . '"><b>' . Ui::e($n['nazov']) . '</b>' . $stav . '</a>'
            . '<div class="posun">' . Ui::tlacidlo('novinka-vyssie', '↑', 'maly', ['id' => $n['id']], 'novinky') . Ui::tlacidlo('novinka-nizsie', '↓', 'maly', ['id' => $n['id']], 'novinky') . '</div></li>';
    }
    Ui::stranka('Novinky', $h . '</ul>');
}

function obrazovka_novinka(): void
{
    $D = Zmena::pracovne();
    $K = Nastavenie::konstanty();
    $id = (string)($_GET['id'] ?? '');
    $nova = $id === 'nova';
    $i = $nova ? null : Obsah::index($D, $id);
    if (!$nova && $i === null) Ui::chyba('Novinka neexistuje.', 404);
    $n = $nova ? ['nazov' => '', 'popis' => '', 'odseky' => [], 'fotky' => [], 'pdf' => [], 'na_uvode' => false, 'hlavicka' => null, 'verzia' => 0, 'viditelna' => true, 'zdroj' => 'sprava', 'id' => '', 'karta' => ['druh' => 'prazdna'], 'seo' => null]
               : $D['novinky']['novinky'][$i];
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $v = fn($k, $d) => is_string($f[$k] ?? null) ? $f[$k] : $d;
    // polia hlavného formulára sú aj nad zoznamom blokov (ten má vlastné malé formuláre ↑ ↓): patria k nemu atribútom form
    $fa = ' form="f-novinka"';
    $h = '';
    if (!$nova) {
        $h .= '<p class="odkazy"><a href="' . Ui::e(Ui::web($n['stranka'])) . '" target="_blank" rel="noopener">Otvoriť novinku na webe ↗</a></p>';
        if (!$n['viditelna']) $h .= '<div class="hlaska var">Novinka je skrytá. Na webe je len stránka s vetou, že už nie je v ponuke.</div>';
    }
    $h .= '<label class="pole"><span>Názov novinky</span><input name="nazov"' . $fa . ' required value="' . Ui::e($v('nazov', $n['nazov'])) . '" data-pocitadlo data-max="45" placeholder="napr. Dlažba Holland – nové farby"><small>2 až 7 slov, najviac 45 znakov.</small></label>'
        . '<label class="pole"><span>Krátky popis (na karte a pod nadpisom)</span><textarea name="popis"' . $fa . ' required rows="3" data-pocitadlo data-max="200">' . Ui::e($v('popis', $n['popis'])) . '</textarea><small>30 až 200 znakov.</small></label>';
    $maBloky = !$nova && array_key_exists('bloky', $n);
    if ($maBloky) $h .= zoznam_blokov($n);
    elseif (!$nova) $h .= '<div class="hlaska var">' . ($n['zdroj'] === 'sprava'
        ? 'Cenník, nadpisy a ďalší obsah pridáte, keď správa pripraví stránky noviniek. Stane sa to samo pri ďalšom otvorení správy.'
        : 'Pôvodný obsah tejto novinky sa zatiaľ nedá upravovať (príprava sa nepodarila). Zavolajte programátora.') . '</div>';
    if (!$nova) {
        // karta v zozname noviniek a na úvode
        $k = $n['karta'];
        $druh = $v('karta_druh', $k['druh'] ?? 'prazdna');
        $cennik = (bool)array_filter($n['bloky'] ?? [], fn($b) => ($b['typ'] ?? '') === 'cennik');
        $h .= '<h2>Karta v zozname noviniek</h2><p class="pomocka">Takto je novinka v zozname Novinky a na úvodnej stránke.</p>'
            . '<fieldset class="pole"><legend>Obrázok na karte</legend><div class="cipy">';
        foreach (['foto' => 'Fotka', 'cena' => 'Cena', 'prazdna' => 'Bez obrázka'] as $kd => $nz)
            $h .= '<label class="cip"><input type="radio" name="karta_druh"' . $fa . ' value="' . $kd . '"' . ($druh === $kd ? ' checked' : '') . '><span>' . $nz . '</span></label>';
        $h .= '</div></fieldset><fieldset class="tabulka"><legend>Cena na karte</legend>'
            . '<label class="pole"><span>Nad cenou</span><input name="karta_nad"' . $fa . ' value="' . Ui::e($v('karta_nad', $k['nad'] ?? $n['nazov'])) . '" data-pocitadlo data-max="40" placeholder="napr. Dekoračné kamene"></label>'
            . '<label class="pole"><span>Cena</span><input name="karta_cena"' . $fa . ' value="' . Ui::e($v('karta_cena', $k['cena'] ?? '')) . '" placeholder="napr. od 8,95 €"></label>'
            . ($cennik ? '<label class="prepinac"><input type="checkbox" name="karta_auto"' . $fa . ' value="1"' . (($f ? !empty($f['karta_auto']) : !empty($k['auto'])) ? ' checked' : '') . '> <span>Najnižšia cena z cenníka' . (($a = Vykreslenie::karta_auto($n)) !== null ? ' (teraz ' . Ui::e($a) . ')' : '') . '</span></label>' : '')
            . '<label class="pole"><span>Pod cenou (nepovinné)</span><input name="karta_pod"' . $fa . ' value="' . Ui::e($v('karta_pod', $k['pod'] ?? '')) . '" data-pocitadlo data-max="50" placeholder="napr. za vrece 25 kg s DPH"></label></fieldset>';
        $fotky = Obsah::fotkyKarty($n);
        if ($fotky) {
            $vyb = $v('karta_foto', ($k['druh'] ?? '') === 'foto' ? $k['src'] : '');
            $h .= '<fieldset class="pole"><legend>Fotka na karte</legend><div class="hlavicky">';
            foreach ($fotky as $src => $x) $h .= '<label class="hl"><input type="radio" name="karta_foto"' . $fa . ' value="' . Ui::e($src) . '"' . ($src === $vyb ? ' checked' : '') . ' aria-label="Fotka ' . Ui::e(basename($src)) . '"><img src="../' . Ui::e($src) . '" alt="" loading="lazy" width="120" height="90"></label>';
            $h .= '</div></fieldset>';
        }
        $h .= '<label class="pole"><span>Text na úvodnej stránke (nepovinné)</span><textarea name="popis_uvod"' . $fa . ' rows="3" data-pocitadlo data-max="200">' . Ui::e($v('popis_uvod', (string)($n['popis_uvod'] ?? ''))) . '</textarea><small>Ak necháte prázdne, na úvode bude krátky popis.</small></label>';
    }
    // nadpis stránky a texty pre Google (ako pri akcii); odpoveď chatu na otázku o cene
    $seo = $n['seo'] ?? ['h1' => '', 'titulok' => '', 'popis' => ''];
    $h .= '<details class="dalsie-nast"' . (!empty($_SESSION['otvor_dalsie']) ? ' open' : '') . '><summary>Ďalšie nastavenia: nadpis a texty pre Google</summary>';
    unset($_SESSION['otvor_dalsie']);
    $h .= '<p class="pomocka">' . ($nova ? 'Ak necháte prázdne, správa ich zloží z názvu a krátkeho popisu.' : 'Ak niečo prepíšete, správa to už sama nezmení. Keď vymažete všetky tri polia, zloží ich znova z názvu a popisu.') . '</p>'
        . '<label class="pole"><span>Nadpis stránky</span><input name="seo_h1"' . $fa . ' value="' . Ui::e($v('seo_h1', $nova ? '' : $seo['h1'])) . '" data-pocitadlo data-max="45"><small>2 až 7 slov.</small></label>'
        . '<label class="pole"><span>Názov pre Google</span><input name="seo_titulok"' . $fa . ' value="' . Ui::e($v('seo_titulok', $nova ? '' : $seo['titulok'])) . '" data-pocitadlo data-max="31"><small>Najviac 31 znakov; za ním sa pridá „| Stavebniny Richtárik Nitra“.</small></label>'
        . '<label class="pole"><span>Popis pre Google</span><textarea name="seo_popis"' . $fa . ' rows="3" data-pocitadlo data-max="155">' . Ui::e($v('seo_popis', $nova ? '' : $seo['popis'])) . '</textarea><small>120 až 155 znakov.</small></label>';
    if (is_array($n['asistent'] ?? null))
        $h .= '<label class="pole"><span>Odpoveď chatu na otázku o cene</span><textarea name="asistent_odpoved"' . $fa . ' rows="4" data-pocitadlo data-max="600">' . Ui::e($v('asistent_odpoved', (string)$n['asistent']['odpoved'])) . '</textarea><small>Takto odpovie chat na webe, keď sa zákazník opýta na cenu.</small></label>';
    $h .= '</details>';
    $h .= '<form id="f-novinka" method="post" action="index.php?s=novinka&amp;id=' . Ui::e($id) . '" enctype="multipart/form-data">' . Ui::csrf()
        . '<input type="hidden" name="a" value="novinka"><input type="hidden" name="id" value="' . Ui::e($id) . '"><input type="hidden" name="verzia" value="' . (int)$n['verzia'] . '">'
        . ($nova ? '' : '<h2>Text, fotky a PDF na konci stránky</h2>')
        . '<label class="pole"><span>' . ($n['zdroj'] === 'sprava' ? 'Text novinky' : 'Ďalší text na konci stránky (nepovinné)') . '</span><textarea name="text" rows="7" placeholder="Odseky oddeľte prázdnym riadkom.">' . Ui::e($v('text', implode("\n\n", $n['odseky']))) . '</textarea><small>Odseky oddeľte prázdnym riadkom.</small></label>';
    $h .= '<h2>Fotky</h2>';
    foreach ($n['fotky'] as $j => $x) $h .= '<div class="foto-riadok"><img src="../' . Ui::e($x['webp'][0][1]) . '" alt="" width="96" height="72"><label class="pole"><span>Popis fotky</span><input name="foto_popis[' . $j . ']" value="' . Ui::e($x['popis']) . '"></label><label class="prepinac"><input type="checkbox" name="foto_zmazat[' . $j . ']" value="1"> <span>Odstrániť fotku</span></label></div>';
    $h .= '<label class="pole subor"><span>Pridať fotku</span><input type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/heic,image/*" data-fotka><small>Telefón ju pred odoslaním zmenší.</small></label>'
        . '<label class="pole"><span>Popis novej fotky (nepovinné)</span><input name="foto_popis_novy" value=""></label>';
    $h .= '<h2>PDF (nepovinné)</h2><div class="pdf-zoznam">';
    foreach ($n['pdf'] as $j => $p) $h .= '<label class="prepinac"><input type="checkbox" name="pdf_zmazat[' . $j . ']" value="1"> <span>Odstrániť: ' . Ui::e($p['text']) . '</span></label>';
    $h .= '</div><label class="pole subor"><span>Pridať PDF (leták, technický list)</span><input type="file" name="pdf" accept="application/pdf,.pdf"><small>' . Ui::maxPdf() . '</small></label>';
    $h .= '<h2>Kde sa zobrazí</h2><label class="prepinac"><input type="checkbox" name="na_uvode" value="1"' . (($f ? !empty($f['na_uvode']) : !empty($n['na_uvode'])) ? ' checked' : '') . '> <span>Ukázať na úvodnej stránke (najviac 4 novinky)</span></label>'
        . '<details class="kat"><summary>Súvisí s kategóriou katalógu</summary><div class="stlpce">';
    $akt = [];
    foreach ($D['novinky']['kategorie'] as $kk => $zoz) if (in_array($n['id'], $zoz, true)) $akt[] = $kk;
    foreach ($K['nazvy'] as $p => $nz) if (substr_count($p, '/') === 1) $h .= '<label class="prepinac maly"><input type="checkbox" name="kategorie[]" value="' . Ui::e($p) . '"' . (in_array($p, $akt, true) ? ' checked' : '') . '> <span>' . Ui::e($nz) . '</span></label>';
    $h .= '</div></details><fieldset class="pole"><legend>Fotka v hlavičke stránky</legend>' . vyber_hlavicky((string)($n['hlavicka'] ?? '')) . '</fieldset>';
    $h .= '<div class="dole"><button class="tl hlavne siroke" type="submit">Pozrieť náhľad</button></div></form>';
    if (!$nova) $h .= '<div class="skryt">' . ($n['viditelna']
        ? Ui::tlacidlo('novinka-skryt', 'Skryť novinku z webu', 'nebezpecne', ['id' => $n['id']], 'novinky', 'Novinka zmizne zo zoznamu, z úvodu, z katalógu a z hľadania. Stránka ostane s vetou, že už nie je v ponuke. Pokračovať?')
        : Ui::tlacidlo('novinka-zobrazit', 'Znova zobraziť novinku', 'druhe', ['id' => $n['id']], 'novinky')) . '</div>';
    Ui::stranka($nova ? 'Nová novinka' : $n['nazov'], $h, 'novinky');
}

function akcia_novinka(): void
{
    $id = (string)($_POST['id'] ?? '');
    $nova = $id === 'nova';
    [$D, $e, $var, $nid] = Obsah::novinka(Zmena::pracovne(), $nova ? null : $id, $_POST, $_FILES);
    if ($e && (str_contains($e, '„Ďalšie nastavenia“') || str_contains($e, 'pre Google') || str_contains($e, 'Odpoveď chatu') || str_contains($e, 'Nadpis stránky'))) $_SESSION['otvor_dalsie'] = 1;
    $i = Obsah::index($D, (string)$nid);
    uloz_a_nahlad($D, $e, ($nova ? 'Nová novinka: ' : 'Novinka: ') . ($i !== null ? $D['novinky']['novinky'][$i]['nazov'] : ''), 'novinka', ['id' => $nova && !$e ? $nid : $id], $var);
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
        . '<button class="tl druhe siroke" type="submit">Pridať oznam a pozrieť náhľad</button></form>';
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
function obrazovka_galeria(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $h = '<p class="vela">Fotky v albumoch Predajňa a Areál na stránke Galéria, vaše letáky a bannery na stránke Akciový leták a logá a firemná grafika v Galérii. Nová fotka sa pridá na začiatok albumu.</p>';
    $kde = ['letaky' => 'Stránka Akciový leták, časť Letáky a bannery. Opravený leták alebo banner nahrajte cez „Nahradiť inou fotkou“.',
            'grafika' => 'Stránka Galéria. Obrázok s telefónom, e-mailom alebo hodinami sa ukazuje, len kým sú údaje v správe rovnaké ako na ňom.'];
    foreach ($D['galeria']['albumy'] as $a) {
        $g = in_array($a['id'], Obsah::ALBUMY_GRAFIKY, true);
        $vid = count(array_filter($a['fotky'], fn($x) => Vykreslenie::fotka_na_webe($DK, $x)));
        $h .= '<h2>' . Ui::e($a['nadpis']) . ' <small>(' . Ui::e($g ? Vykreslenie::obrazky($vid) : Vykreslenie::fotografie($vid)) . ' na webe)</small></h2>'
            . (isset($kde[$a['id']]) ? '<p class="pomocka">' . Ui::e($kde[$a['id']]) . '</p>' : '')
            . '<form method="post" action="index.php?s=galeria" enctype="multipart/form-data" class="nova-fotka">' . Ui::csrf() . '<input type="hidden" name="a" value="galeria-pridat"><input type="hidden" name="album" value="' . Ui::e($a['id']) . '">'
            . '<label class="pole subor"><span>Pridať fotku</span><input type="file" name="foto" required accept="image/jpeg,image/png,image/webp,image/heic,image/*" data-fotka></label>'
            . '<label class="pole"><span>Čo je na fotke</span><input name="popis" required placeholder="napr. Palety tehál v areáli predajne" data-pocitadlo data-max="120"></label>'
            . '<button class="tl druhe siroke" type="submit">Pridať fotku a pozrieť náhľad</button></form><ul class="zoznam fotky">';
        foreach ($a['fotky'] as $x) {
            $skr = !($x['viditelna'] ?? true);
            $neplati = !$skr && !Vykreslenie::fotka_na_webe($DK, $x);   // údaje v obrázku sa líšia od údajov v správe
            $pol = ['album' => $a['id'], 'foto' => $x['id']];
            $h .= '<li class="' . ($skr || $neplati ? 'skryta' : '') . '"><img src="../' . Ui::e($x['src']) . '" alt="" width="96" height="72" loading="lazy"><details class="foto-uprava"><summary>' . Ui::e(mb_substr($x['popis'], 0, 60)) . ($skr ? ' <span class="znak sivy">skrytá</span>' : '') . ($neplati ? ' <span class="znak sivy">nie je na webe</span>' : '') . '</summary>'
                . ($neplati ? '<p class="pomocka">Na webe sa neukazuje: údaje na obrázku sa líšia od údajov v správe. Nahrajte obrázok s novými údajmi cez „Nahradiť inou fotkou“.</p>' : '')
                . '<form method="post" action="index.php?s=galeria">' . Ui::csrf() . '<input type="hidden" name="a" value="galeria-popis"><input type="hidden" name="album" value="' . Ui::e($a['id']) . '"><input type="hidden" name="foto" value="' . Ui::e($x['id']) . '">'
                . '<label class="pole"><span>Čo je na fotke</span><input name="popis" value="' . Ui::e($x['popis']) . '" data-pocitadlo data-max="120"></label><button class="tl druhe siroke" type="submit">Uložiť popis</button></form>'
                . '<form method="post" action="index.php?s=galeria" enctype="multipart/form-data">' . Ui::csrf() . '<input type="hidden" name="a" value="galeria-nahradit"><input type="hidden" name="album" value="' . Ui::e($a['id']) . '"><input type="hidden" name="foto" value="' . Ui::e($x['id']) . '">'
                . '<label class="pole subor"><span>Nahradiť inou fotkou</span><input type="file" name="foto" required accept="image/jpeg,image/png,image/webp,image/heic,image/*" data-fotka></label><button class="tl druhe siroke" type="submit">Nahradiť</button></form>'
                . '<div class="posun">' . Ui::tlacidlo('galeria-vyssie', '↑', 'maly', $pol, 'galeria') . Ui::tlacidlo('galeria-nizsie', '↓', 'maly', $pol, 'galeria')
                . ($skr ? Ui::tlacidlo('galeria-zobrazit', 'Zobraziť', 'maly', $pol, 'galeria') : Ui::tlacidlo('galeria-skryt', 'Skryť', 'maly', $pol, 'galeria', 'Fotka zmizne z galérie (súbor ostane na hostingu). Pokračovať?')) . '</div></details></li>';
        }
        $h .= '</ul>';
    }
    Ui::stranka('Fotky v galérii', $h);
}

function akcia_galeria(string $a): void
{
    $ukon = substr($a, 8);
    [$D, $e] = Obsah::galeria(Zmena::pracovne(), $ukon, $_POST, $_FILES);
    if (in_array($ukon, ['vyssie', 'nizsie'], true) && !$e) {
        if ($e = Zmena::ulozKoncept($D, 'Poradie fotiek v galérii', ['galeria', []])) Ui::presmeruj('galeria', [], $e, 'chyba');
        Ui::presmeruj('galeria');
    }
    uloz_a_nahlad($D, $e, ['pridat' => 'Nová fotka v galérii', 'nahradit' => 'Nahradená fotka v galérii', 'popis' => 'Popis fotky v galérii', 'skryt' => 'Skrytá fotka v galérii', 'zobrazit' => 'Zobrazená fotka v galérii'][$ukon] ?? 'Galéria', 'galeria');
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
    $h .= '<div class="dole"><button class="tl hlavne siroke" type="submit">Pozrieť náhľad</button></div></form>';
    // podmienky dopravy pri akciách majú vlastnú obrazovku (riadky s odkazom na akciu; po príprave starých stránok)
    if (is_array($T['doprava_akcie'] ?? null)) $h .= '<h2>Doprava pri akciách</h2><p class="pomocka">Podmienky dopravy pri jednotlivých akciách na stránke Doprava.</p><p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('doprava')) . '">Upraviť dopravu pri akciách</a></p>';
    if (is_array($T['katalog_lede'] ?? null) && $T['katalog_lede']) $h .= '<h2>Katalóg</h2><p class="pomocka">Veta pod nadpisom každej kategórie katalógu (napríklad Strešné okná).</p><p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('katalog')) . '">Upraviť vety v katalógu</a></p>';
    if (Obsah::casti($D)) $h .= '<h2>Ďalšie časti stránok</h2><p class="pomocka">Staršie letáky a reklama na stránke Akciový leták, leták Schiedel v katalógu.</p><p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('casti')) . '">Otvoriť ďalšie časti stránok</a></p>';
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
    if (!is_array($da)) Ui::presmeruj('texty', [], 'Doprava pri akciách sa zatiaľ nedá upravovať: príprava starých stránok ešte neprebehla alebo sa nepodarila (Nastavenia → Skontrolovať server).', 'var');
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
    $h .= '<div class="dole"><button class="tl hlavne siroke" type="submit">Pozrieť náhľad</button></div></form>';
    Ui::stranka('Doprava pri akciách', $h, 'texty');
}

function akcia_doprava_akcie(): void
{
    [$D, $e] = Obsah::dopravaAkcie(Zmena::pracovne(), $_POST);
    uloz_a_nahlad($D, $e, 'Doprava pri akciách', 'doprava');
}

function akcia_texty(): void
{
    [$D, $e] = Obsah::texty(Zmena::pracovne(), $_POST);
    uloz_a_nahlad($D, $e, 'Texty stránok', 'texty');
}

// ---------- katalóg: úvodné vety kategórií (Texty stránok → Katalóg) ----------
function obrazovka_katalog(): void
{
    $D = Zmena::pracovne();
    $kl = $D['texty']['katalog_lede'] ?? null;
    if (!is_array($kl) || !$kl) Ui::presmeruj('texty', [], 'Vety v katalógu sa zatiaľ nedajú upravovať: príprava starých stránok ešte neprebehla alebo sa nepodarila (Nastavenia → Skontrolovať server).', 'var');
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $P = is_array($f) && ($f['a'] ?? '') === 'katalog-lede' ? $f : null;
    $K = Nastavenie::konstanty();
    $h = '<p class="vela">Veta pod nadpisom každej kategórie katalógu. Píšte len to, čo platí dlhodobo. Akcie sa na stránke kategórie ukazujú samy v rámčeku V akcii.</p>'
       . '<form method="post" action="index.php?s=katalog">' . Ui::csrf() . '<input type="hidden" name="a" value="katalog-lede">';
    foreach (array_keys($kl) as $i => $p)
        $h .= '<label class="pole"><span>' . Ui::e($K['nazvy'][$p] ?? $p) . ' <a class="maly-odkaz" href="' . Ui::e(Ui::web($p)) . '" target="_blank" rel="noopener">pozrieť ↗</a></span><textarea name="l[' . $i . ']" rows="3" data-pocitadlo data-max="250">'
            . Ui::e(is_string($P['l'][$i] ?? null) ? $P['l'][$i] : (string)$kl[$p]) . '</textarea></label>';
    $h .= '<p class="pomocka">Prázdne pole = kategória bez vety.</p><div class="dole"><button class="tl hlavne siroke" type="submit">Pozrieť náhľad</button></div></form>';
    Ui::stranka('Vety v katalógu', $h, 'texty');
}

function akcia_katalog_lede(): void
{
    [$D, $e] = Obsah::katalogLede(Zmena::pracovne(), $_POST);
    uloz_a_nahlad($D, $e, 'Vety v katalógu', 'katalog');
}

// ---------- texty pre Google (titulok a popis každej stránky vo vyhľadávaní) ----------
function obrazovka_google(): void
{
    $D = Zmena::pracovne();
    $sk = Obsah::strankyGoogle($D);
    if (!array_filter($sk)) Ui::presmeruj('', [], 'Texty pre Google sa zatiaľ nedajú upravovať: príprava starých stránok ešte neprebehla alebo sa nepodarila (Nastavenia → Skontrolovať server).', 'var');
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
        Ui::stranka('Texty pre Google', $h);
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
       . '<div class="dole"><button class="tl hlavne siroke" type="submit">Pozrieť náhľad</button></div></form>';
    Ui::stranka('Texty pre Google', $h, 'google');
}

function akcia_google(): void
{
    $p = (string)($_POST['p'] ?? '');
    if (!preg_match('#\A[a-z0-9][a-z0-9/-]*\.html\z#', $p)) Ui::presmeruj('google', [], 'Stránka neexistuje.', 'chyba');
    [$D, $e] = Obsah::google(Zmena::pracovne(), $p, $_POST);
    uloz_a_nahlad($D, $e, 'Texty pre Google', 'google', ['p' => $p]);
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
    $h .= '<p class="pomocka">Niektoré obrázky majú číslo, e-mail alebo adresu priamo v obrázku: „Zavolajte nám“ a „Napíšte nám“ na stránke Kontakt, v Galérii vizitka, zákaznícka karta a tabuľa s adresou a na stránke Akciový leták leták so sortimentom. Po zmene sa z webu skryjú (text na stránkach ostane správny); náhľad ich vymenuje. Letáky a obrázky v Galérii potom nahradíte novými vo Fotkách v galérii, obrázky na Kontakte vymení programátor. Keď zmenu vrátite v Histórii, obrázky sa vrátia.</p>'
        . '<p class="pomocka">Starú adresu správa nahradí všade, kde je napísaná celá. Ak je niekde v inom tvare (napríklad „na Novozámockej ulici“), prepíšte ju v Textoch stránok.</p>'
        . '<div class="dole"><button class="tl hlavne siroke" type="submit">Pozrieť náhľad</button></div></form>';
    Ui::stranka('Kontakt a firma', $h);
}

function akcia_kontakt(): void
{
    [$D, $e] = Obsah::kontakt(Zmena::pracovne(), $_POST);
    uloz_a_nahlad($D, $e, 'Kontakt a firma', 'kontakt');
}
