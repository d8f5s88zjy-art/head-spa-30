<?php
// Náhľad a zverejnenie, vrátenie zmeny, Nastavenia (heslo, zariadenia, e-mail programátora, kontrola, export), Pomoc.
// Domov, Zmeny (predtým História) a Viac sú v navigacia.php; adresa ?s=historia vedie na Zmeny.
defined('SPRAVA') || exit;

/** Príprava starých stránok ešte pokračuje (Migracia::automaticky): táto požiadavka pripravila aspoň jednu vlnu a ďalšie
 *  čakajú. Stránka sa o sekundu načíta znova sama (meta refresh je obyčajné otvorenie stránky, bez JS) a pripraví ďalšiu
 *  vlnu; po poslednej sa otvorí „Čo je nové v správe“ (index.php, raz na účet). Majiteľ tak medzi vlnami nič nezmení. */
function obrazovka_pripravujem(int $krok, int $z): void
{
    $_SESSION['po_priprave'] = 1;
    Pristup::hlavicky();
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
       . '<meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#1c1a1b"><meta http-equiv="refresh" content="1"><title>Pripravujem správu – správa webu</title>'
       . '<link rel="icon" href="assets/ikona-192.png"><link rel="stylesheet" href="assets/sprava.css"></head><body><header class="hore"><span class="meno">Správa webu</span></header>'
       . '<main id="obsah"><h1>Pripravujem správu</h1><p class="vela" role="status">Pripravujem správu na novú verziu (krok ' . $krok . ' z ' . $z . '). Nič netreba robiť, pokračuje sama.</p>'
       . '<p class="pomocka">Na webe sa pri tom nič nemení. Ak sa táto stránka do minúty nezmení, ťuknite sem:</p><p><a class="tl druhe siroke" href="' . Ui::e(Ui::url()) . '">Pokračovať</a></p></main></body></html>';
    exit;
}

function obrazovka_nahlad(): void
{
    $k = Zmena::koncept();
    if (!$k) Ui::presmeruj('', [], 'Nič nečaká na zverejnenie. Všetko je na webe.');
    $r = Zmena::priprav();
    $var = array_values(array_unique(array_merge($_SESSION['varovania'] ?? [], $r['varovania'] ?? []))); unset($_SESSION['varovania']);
    $DK = Zmena::sKonstantami($k['data']);
    // zmena, ktorá sa na stránkach webu neprejaví (dátum „Platí do“, úprava skrytej akcie), ale mení údaje, sa dá uložiť:
    // má vlastné tlačidlo a vždy aspoň jeden riadok v zozname „Čo sa zmení“
    $lenUdaje = !$r['zmenene'] && Zmena::menaUdaje($k);
    $h = '<p class="vela">Zmena: <b>' . Ui::e(implode(', ', $k['popis'])) . '</b>. ' . ($lenUdaje ? 'Zatiaľ je len uložená v správe.' : 'Zatiaľ nie je na webe.') . '</p>';
    // S8: čo presne sa zmení (pred → po), bez otvárania stránok
    $vety = Rozdiel::vety(Zmena::zive(), $k['data']);
    if ($lenUdaje && !$vety) $vety = ['Nastavenie v správe, ktoré sa na stránkach webu neukazuje'];
    // obrázky s údajom v obrázku, ktoré zmena z webu skryje: rad malých obrázkov (obrázok z albumu sa dá nahradiť hneď);
    // dlhá veta o nich je pod Podrobnosti, v zozname „Čo sa zmení“ nie je
    $obr = [];
    try { $obr = Rozdiel::obrazky(Zmena::zive(), $k['data']); } catch (Throwable $e) { Dennik::chyba($e); }
    $podrobnosti = array_values(array_filter($vety, fn($x) => str_starts_with($x, Rozdiel::VETA_SKRYJU)));
    if ($obr) $vety = array_values(array_filter($vety, fn($x) => !str_starts_with($x, Rozdiel::VETA_SKRYJU)));
    if ($vety) $h .= '<h2>Čo sa zmení</h2><ul class="zmeny">' . implode('', array_map(fn($x) => '<li>' . Ui::e($x) . '</li>', $vety)) . '</ul>';
    if ($obr) {
        $h .= '<div class="hlaska var obrazky-zmiznu"><b>Tieto obrázky zmiznú z webu, kým nenahráte nové:</b><ul class="obrazky-rad">';
        foreach ($obr as $o) {
            $h .= '<li>' . ($o['src'] !== null ? '<img src="../' . Ui::e($o['src']) . '" alt="" width="104" height="104" loading="lazy">' : '<span class="bez-obrazka" aria-hidden="true">obrázok</span>')
                . '<span class="txt">' . Ui::e(mb_strtoupper(mb_substr($o['nazov'], 0, 1)) . mb_substr($o['nazov'], 1)) . '</span>'
                . ($o['miesto'] !== null && $o['foto'] !== null && Miesto::najdi($k['data'], $o['miesto'])
                    ? '<a class="tl maly" href="' . Ui::e(Ui::url('foto', ['m' => $o['miesto'], 'foto' => $o['foto']])) . '">Nahradiť teraz</a>'
                    : '<small>vymení programátor</small>') . '</li>';
        }
        $h .= '</ul><details class="vnutri"><summary>Podrobnosti</summary><p>' . Ui::e(implode(' ', $podrobnosti)) . '</p></details></div>';
    }
    foreach ($var as $x) $h .= '<div class="hlaska var">' . Ui::e($x) . '</div>';
    // etapa 4b: pribudla alebo sa skryla kategória či stránka značky – počty napísané v texte by zastarali
    if ($pv = nahlad_pocty_katalogu(Zmena::zive(), $k['data'])) $h .= '<div class="hlaska var">' . $pv . '</div>';
    // S2: stará cena ostala v textoch akcie – jedným ťuknutím ju nahradiť všade
    $nr = $_SESSION['nahrady'] ?? null;
    if ($nr && ($ia = Ulohy::index($k['data'], $nr['id'])) !== null) {
        $h .= '<div class="hlaska var"><b>Stará cena je ešte v textoch akcie:</b><ul>';
        foreach ($nr['pary'] as $p) $h .= '<li>' . Ui::e($p['stara'] . ' € → ' . $p['nova'] . ' € v poliach: ' . implode(', ', $p['kde'])) . '</li>';
        $h .= '</ul>' . Ui::tlacidlo('nahradit-cenu', 'Nahradiť starú cenu novou všade', 'druhe siroke', [], 'nahlad') . '</div>';
    }
    // 5.7: stará cena z obsahu novinky ostala v jej textoch (popis, ako stránku ukáže Google, karta, odpoveď chatu)
    $sc = Obsah::stareCeny(Zmena::zive(), $k['data']);
    $poNovinke = [];
    foreach ($sc['ceny'] as $x) $poNovinke[$x['id']][] = $x;
    foreach ($poNovinke as $nid => $zoz) {
        $h .= '<div class="hlaska var"><b>Novinka „' . Ui::e($zoz[0]['nazov']) . '“:</b><ul>';
        foreach ($zoz as $x) $h .= '<li>' . Ui::e('Stará cena ' . $x['stara'] . ' € je ešte v: ' . implode(', ', array_map(fn($k) => mb_strtolower(mb_substr($k, 0, 1)) . mb_substr($k, 1), $x['kde'])) . '.' . ($x['nova'] === null ? ' Prepíšte ju ručne.' : ' Nová je ' . $x['nova'] . ' €.')) . '</li>';
        $h .= '</ul>' . (array_filter($zoz, fn($x) => $x['nova'] !== null) ? Ui::tlacidlo('novinka-nahradit-cenu', 'Nahradiť starú cenu aj tam', 'druhe siroke', ['id' => $nid], 'nahlad') : '') . '</div>';
    }
    // fáza 2: stará suma z akcie v doprave pri akciách a v častých otázkach, staré percento zľavy so zákazníckou kartou v textoch
    $mal = fn(string $x) => mb_strtolower(mb_substr($x, 0, 1)) . mb_substr($x, 1);
    $poAkcii = [];
    foreach (Sulad::akcie(Zmena::zive(), $k['data']) as $x) $poAkcii[$x['id']][] = $x;
    foreach ($poAkcii as $aid => $zoz) {
        $h .= '<div class="hlaska var"><b>Akcia „' . Ui::e($zoz[0]['nazov']) . '“:</b><ul>';
        foreach ($zoz as $x) $h .= '<li>' . Ui::e('Stará suma ' . $x['stara'] . ' € je ešte v: ' . implode(', ', array_map($mal, $x['kde'])) . '.' . ($x['nova'] === null ? ' Prepíšte ju ručne.' : ' Nová je ' . $x['nova'] . ' €.')) . '</li>';
        $h .= '</ul>' . (array_filter($zoz, fn($x) => $x['nova'] !== null) ? Ui::tlacidlo('nahradit-suvis', 'Nahradiť starú sumu aj tam', 'druhe siroke', ['id' => $aid], 'nahlad') : '') . '</div>';
    }
    foreach (Sulad::zlavy(Zmena::zive(), $k['data']) as $z) {
        $pary = implode(', ', array_map(fn($s, $n) => "$s % → $n %", array_keys($z['pary']), $z['pary']));
        $h .= '<div class="hlaska var"><b>Zľavy so zákazníckou kartou (' . Ui::e($pary) . '):</b> ' . Ui::e('staré percento je ešte v: ' . implode(', ', array_map($mal, $z['kde'])) . '.')
            . Ui::tlacidlo('nahradit-suvis', 'Nahradiť staré percento aj tam', 'druhe siroke', ['id' => 'zlavy'], 'nahlad') . '</div>';
    }
    foreach ($sc['subory'] as $subor => $ceny)
        $h .= '<p class="pomocka">' . Ui::e('Na vedomie: ' . (count($ceny) > 1 ? 'staré ceny ' : 'stará cena ') . implode(' €, ', $ceny) . ' € je aj v znalostiach chatu na serveri (' . $subor . '). Tie opraví programátor.') . '</p>';
    if ($r['chyby']) {
        // rada pri rovnakom nadpise alebo názve pre Google vedie do časti „Ďalšie nastavenia“: „Späť k úprave“ ju otvorí rozbalenú
        if (array_filter($r['chyby'], fn($x) => str_contains($x, '„Ďalšie nastavenia“'))) $_SESSION['otvor_dalsie'] = 1;
        $h .= '<div class="hlaska chyba"><b>Takto sa to nedá zverejniť:</b><ul>' . implode('', array_map(fn($x) => '<li>' . Ui::e($x) . '</li>', $r['chyby'])) . '</ul></div>';
    }
    $html = array_values(array_filter($r['zmenene'], fn($p) => str_ends_with($p, '.html')));
    if (!$r['zmenene']) $h .= '<div class="hlaska ok">' . ($lenUdaje ? 'Stránky webu sa nezmenia. Zmena sa uloží len v správe.' : 'Na webe by sa nič nezmenilo.') . '</div>';
    else {
        $poradie = array_merge($r['nove'], $r['zmazane'] ?? [], ['index.html', 'akcie/index.html', 'kontakt.html', 'caste-otazky.html', 'letak.html', 'doprava.html']);
        // nová stránka (aj stránka katalógu) je vždy medzi prvými; ostatné stránky katalógu a 404 sú v zloženom zozname
        $hlavne = array_values(array_filter($html, fn($p) => !preg_match('#^(katalog/|404\.html)#', $p) || in_array($p, $r['nove'], true) || in_array($p, $r['zmazane'] ?? [], true)));
        usort($hlavne, fn($x, $y) => (($i = array_search($x, $poradie, true)) === false ? 99 : $i) <=> (($j = array_search($y, $poradie, true)) === false ? 99 : $j) ?: strcmp($x, $y));
        // D3: skloňovanie podľa počtu
        $n = count($html);
        $h .= '<p>' . ($n === 1 ? 'Zmení sa 1 stránka' : Ui::pocet($n, '', 'Zmenia sa %d stránky', 'Zmení sa %d stránok')) . ($r['nove'] ? ' (' . Ui::pocet(count($r['nove']), '%d nová', '%d nové', '%d nových') . ')' : '')
            . '. ' . ($n === 1 ? 'Pozrite si ju:' : 'Pozrite si ich:') . '</p><ul class="zoznam stranky">';
        // menej ako 6 hlavných stránok: doplnia sa stránky katalógu (zmena len v katalógu ich ukáže hneď)
        $kat = array_values(array_diff($html, $hlavne)); sort($kat, SORT_STRING);
        $prve = array_slice(array_merge($hlavne, array_filter($kat, fn($p) => $p !== '404.html')), 0, 6);
        $zmazane = $r['zmazane'] ?? [];
        $riadok = fn(string $p) => in_array($p, $zmazane, true)
            ? '<li><span class="riadok"><b>' . Ui::e(Kontrola::nazovStranky($p, Zmena::sKonstantami(Zmena::zive()))) . '</b><small>odstránená stránka – zmizne z webu</small></span></li>'
            : '<li><a class="riadok" href="' . Ui::e(Ui::url('stranka', ['p' => $p])) . '" target="_blank" rel="noopener"><b>' . Ui::e(Kontrola::nazovStranky($p, $DK)) . '</b><small>' . (in_array($p, $r['nove'], true) ? 'nová stránka – ' : '') . 'Pozrieť stránku ↗</small></a></li>';
        foreach ($prve as $p) $h .= $riadok($p);
        $h .= '</ul>';
        // všetky ostatné zmenené stránky (päta, katalóg): zložené, každá s odkazom
        $ostatne = array_values(array_diff($html, $prve));
        if ($ostatne) {
            sort($ostatne, SORT_STRING);
            $h .= '<details class="vnutri ostatne-stranky"><summary>' . Ui::e(Ui::pocet(count($ostatne), '… a ďalšia %d stránka s tou istou zmenou', '… a ďalšie %d stránky s tou istou zmenou', '… a ďalších %d stránok s tou istou zmenou')) . '</summary><ul class="zoznam stranky">';
            foreach ($ostatne as $p) $h .= $riadok($p);
            $h .= '</ul></details>';
        }
    }
    $h .= '<div class="dole dva">';
    if (!$r['chyby'] && $r['zmenene']) $h .= Ui::tlacidlo('zverejnit', 'Zverejniť na webe', 'hlavne siroke', [], 'nahlad');
    elseif (!$r['chyby'] && $lenUdaje) $h .= Ui::tlacidlo('zverejnit', 'Uložiť zmenu', 'hlavne siroke', [], 'nahlad');
    // S3: Späť a „Späť k úprave“ vedú do formulára, z ktorého zmena prišla
    [$ns, $nq] = Zmena::navrat($k);
    $h .= '<a class="tl druhe" href="' . Ui::e(Ui::url($ns, $nq)) . '">Späť k úprave</a>'
        . Ui::tlacidlo('zahodit', 'Zahodiť zmenu', 'nebezpecne', [], 'nahlad', 'Zmeny, ktoré čakajú, sa zahodia. Web ostane, ako je. Pokračovať?') . '</div>'
        . '<p class="pomocka">' . ($lenUdaje ? 'Zmena počká, kým ju neuložíte alebo nezahodíte.' : 'Zmena počká, kým ju nezverejníte alebo nezahodíte.') . ' Môžete medzitým zmeniť aj niečo iné (<a href="' . Ui::e(Ui::url()) . '">Domov</a>) a zverejniť všetko naraz.</p>';
    Ui::stranka('Náhľad zmeny', $h, $ns === '' ? 'domov' : $ns, true, $nq, 'nahlad');
}

/** Viditeľné kategórie a stránky značiek (druhá úroveň) katalógu: [kategórií, značiek] alebo null pred vlnou 6. */
function pocty_katalogu(array $D): ?array
{
    $K = Vykreslenie::katalog($D);
    if (!$K) return null;
    $sk = Vykreslenie::kat_skryte($D); $kat = 0; $zn = 0;
    foreach ($K['stranky'] as $x) {
        if (isset($sk[$x['cesta']])) continue;
        $hl = count(Vykreslenie::kat_rad($D, $x));
        if ($hl === 1) $kat++; elseif ($hl === 2) $zn++;
    }
    return [$kat, $zn];
}

/** Upozornenie v náhľade (etapa 4b): zmena pridá alebo skryje kategóriu či stránku značky, ale počty „15 kategórií“
 *  a „viac ako 40 značiek“ sú napísané v texte (úvod, vrch stránky Katalóg, popis pre Google) a samy sa nezmenia. */
function nahlad_pocty_katalogu(array $A, array $B): string
{
    $pa = pocty_katalogu($A); $pb = pocty_katalogu($B);
    if (!$pa || !$pb || $pa === $pb) return '';
    $h = $pa[0] !== $pb[0]
        ? '<b>Na úvode a na stránke Katalóg je napísané „15 kategórií a viac ako 40 značiek“.</b> Po tejto zmene bude v katalógu ' . Ui::e(Ui::pocet($pb[0], '%d kategória', '%d kategórie', '%d kategórií')) . '. Ak veta už nesedí, zmeňte ju:'
        : '<b>Na úvode a na stránke Katalóg je napísané „viac ako 40 značiek“.</b> ' . ($pb[1] > $pa[1] ? 'Pribudne stránka značky.' : 'Stránka značky zmizne.') . ' Ak sa tým zmenil počet značiek, zmeňte vetu:';
    $odk = [];
    if (Vykreslenie::hlava($B, 'katalog/index.html') !== null) $odk[] = '<a class="tl maly" href="' . Ui::e(Ui::url('hlava', ['p' => 'katalog'])) . '">Zmeniť vetu na stránke Katalóg</a>';
    if (Vykreslenie::stranka_google($B, 'katalog/index.html') !== null) $odk[] = '<a class="tl maly" href="' . Ui::e(Ui::url('google', ['p' => 'katalog/index.html'])) . '">Zmeniť to, ako Katalóg ukáže Google</a>';
    return $h . ($odk ? '<span class="cipy">' . implode('', $odk) . '</span>' : '') . ' Vetu na úvode zatiaľ mení programátor.';
}

/** Náhľad jednej stránky: zo stagingu (alebo živá), s pásom „Náhľad“. Cesta len zo zoznamu pripravených súborov. */
function obrazovka_stranka(): void
{
    $p = (string)($_GET['p'] ?? '');
    $t = preg_match('#^[a-z0-9][a-z0-9/-]*\.html$#', $p) && !str_contains($p, '..') ? Zmena::stagingSubor($p) : null;
    if ($t === null) { http_response_code(404); Ui::chyba('Náhľad tejto stránky nie je pripravený.', 404); }
    $koren = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/sprava/index.php'))), '/') . '/';
    $base = $koren . (dirname($p) === '.' ? '' : dirname($p) . '/');
    $pas = '<div style="position:sticky;top:0;z-index:9999;background:#b3261e;color:#fff;font:600 16px/1.4 system-ui,sans-serif;padding:10px 16px;text-align:center">Náhľad – zatiaľ nie je na webe. Zatvorte okno a ťuknite Zverejniť.</div>';
    $t = preg_replace('#<head>#', '<head><base href="' . Ui::e($base) . '">', $t, 1);
    $t = preg_replace('#(<body[^>]*>)#', '$1' . $pas, $t, 1);
    $t = str_replace(' data-asistent="ukazka"', '', $t);
    Pristup::hlavicky("default-src 'self'; img-src 'self' data: blob:; script-src 'self' " . implode(' ', Ui::odtlackySkriptov($t)) . "; style-src 'self' 'unsafe-inline'; font-src 'self'; connect-src 'self'; frame-src 'none'; object-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
    header('Content-Type: text/html; charset=utf-8');
    echo $t;
    exit;
}

function akcia_zverejnit(): void
{
    $lenUdaje = Zmena::nahladLenUdaje();   // zmena, ktorá nemení žiadnu stránku webu (dátum „Platí do“): uložia sa len údaje
    $e = Zmena::zverejni();
    if ($e) Ui::presmeruj('nahlad', [], $e, 'chyba');
    // omyl sa dá vrátiť hneď z hlášky (tlačidlo Vrátiť túto zmenu), neskôr v Zmenách
    $vratit = Zmena::$zverejnene !== null ? ['vratit' => Zmena::$zverejnene] : [];
    if ($lenUdaje) Ui::presmeruj('', [], 'Hotovo. Zmena je uložená. Stránky webu sa nezmenili. Ak ste sa pomýlili, vrátite ju jedným ťuknutím tu alebo v Zmenách.', 'ok', $vratit);
    Ui::presmeruj('', [], 'Hotovo. Zmena je na webe. ' . Prostredie::vetaPoZverejneni() . ' Ak ste sa pomýlili, vrátite ju jedným ťuknutím tu alebo v Zmenách.', 'ok', $vratit);
}

/** Stará adresa Histórie (záložky, staršie odkazy): Zmeny. */
function obrazovka_historia(): void
{
    Ui::presmeruj('zmeny');
}

/** „Vrátiť prípravu opravy 4“: vráti prípravy vĺn 5 až 7 od najnovšej, každú ako vlastný záznam; pri prvej, ktorá sa
 *  vrátiť nedá, sa zastaví a povie prečo (Migracia::vratitOpravu4). */
function akcia_vratit_opravu(): void
{
    if (Zmena::koncept()) Ui::presmeruj('nahlad', [], Zmena::VETA_NAJPRV, 'var');
    [$n, $e] = Migracia::vratitOpravu4();
    $kolko = Ui::pocet($n, 'Vrátená je %d časť prípravy', 'Vrátené sú %d časti prípravy', 'Vrátených je %d častí prípravy') . '. Na webe sa nič nezmenilo.';
    $tech = ['otvor' => 'technicke'];
    if ($e) Ui::presmeruj('zmeny', $tech, ($n ? $kolko . ' ' : '') . 'Ďalšia časť sa vrátiť nedá. ' . $e, Migracia::jeVetaNeda($e) ? 'var' : 'chyba');
    Ui::presmeruj('zmeny', $tech, $n ? $kolko . ' Znova ju spustíte vo Viac → Skontrolovať server.' : 'Príprava opravy 4 je už vrátená.');
}

function akcia_vratit(): void
{
    // zmeny, ktoré čakajú, sa vrátením nikdy nezahodia: majiteľ ich najprv zverejní alebo zahodí sám (náhľad má obe tlačidlá)
    if (Zmena::koncept()) Ui::presmeruj('nahlad', [], Zmena::VETA_NAJPRV, 'var');
    $id = (string)($_POST['id'] ?? '');
    // príprava starých stránok sa vracia hneď, bez náhľadu (na webe sa nič nemení)
    $druh = Zmena::druhZalohy($id);
    if ($druh === 'migracia' || $druh === 'migracia-vratenie') {
        $tech = ['otvor' => 'technicke'];
        $e = Zmena::vratit($id);
        if ($e) Ui::presmeruj('zmeny', $tech, $e, Migracia::jeVetaNeda($e) ? 'var' : 'chyba');
        if ($druh === 'migracia') Ui::presmeruj('zmeny', $tech, 'Príprava starých stránok je vrátená. Na webe sa nič nezmenilo. Znova ju spustíte vo Viac → Skontrolovať server.');
        Ui::presmeruj('zmeny', $tech);   // nová príprava povie výsledok sama (oznam)
    }
    $e = Zmena::vratit($id);
    if ($e) Ui::presmeruj(Zmena::koncept() ? 'nahlad' : 'zmeny', [], $e, 'chyba');
    Ui::presmeruj('nahlad');
}

function obrazovka_nastavenia(): void
{
    $u = Pristup::ucet();
    $h = '<h2>Zmena hesla</h2><form method="post" action="index.php?s=nastavenia">' . Ui::csrf() . '<input type="hidden" name="a" value="heslo">'
       . '<label class="pole"><span>Súčasné heslo</span><input type="password" name="stare" required autocomplete="current-password"></label>'
       . '<label class="pole"><span>Nové heslo</span><input type="password" name="heslo" required minlength="10" autocomplete="new-password"><small>Aspoň 10 znakov.</small></label>'
       . '<label class="pole"><span>Nové heslo ešte raz</span><input type="password" name="heslo2" required minlength="10" autocomplete="new-password"></label>'
       . '<button class="tl druhe siroke" type="submit">Zmeniť heslo</button></form>';
    $h .= '<h2>Zapamätané telefóny a počítače</h2><ul class="zoznam">';
    foreach (Pristup::zariadenia($u) as $z)
        $h .= '<li><span class="riadok"><b>' . Ui::e(Ui::zariadenie((string)($z['popis'] ?? ''))) . '</b><small>naposledy ' . Ui::e(Ui::datumCas($z['pouzite'])) . '</small></span><div class="posun">'
            . Ui::tlacidlo('zariadenie-odhlasit', 'Odhlásiť', 'maly', ['id' => $z['id']], 'nastavenia') . '</div></li>';
    $h .= '</ul>' . Ui::tlacidlo('zariadenia-vsetky', 'Odhlásiť všetky zariadenia', 'nebezpecne', [], 'nastavenia', 'Všetky zapamätané zariadenia sa odhlásia. Pokračovať?');
    // e-mail programátora: len adresa pre tlačidlo „Poslať programátorovi“ (otvorí poštu majiteľa; správa sama nič neposiela).
    // Bez adresy sa tlačidlo neukazuje; predvolená adresa nie je.
    $h .= '<h2 id="email-programatora">E-mail programátora</h2><p class="pomocka">Adresa človeka, ktorý vám web upravuje. Kde správa niečo zmeniť nevie, ponúkne potom tlačidlo, ktoré mu pripraví e-mail vo vašej pošte. Správa sama nikdy nič neposiela. Keď pole necháte prázdne, tlačidlo sa neukazuje.</p>'
        . '<form method="post" action="index.php?s=nastavenia">' . Ui::csrf() . '<input type="hidden" name="a" value="email-programatora">'
        . '<label class="pole"><span>E-mail programátora (nepovinné)</span><input type="email" name="email" maxlength="120" autocomplete="off" value="' . Ui::e(Nastavenie::volba('email_programatora')) . '" placeholder="meno@firma.sk"></label>'
        . '<button class="tl druhe siroke" type="submit">Uložiť e-mail</button></form>';
    $h .= '<h2>Server a web</h2><p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('kontrola')) . '">Skontrolovať server</a></p>'
        . '<p class="pomocka">Ak niekto nahral na hosting starší web a zmizli vaše zmeny:</p>' . Ui::tlacidlo('obnovit-web', 'Vrátiť na web moje zmeny', 'druhe siroke', [], 'nastavenia');
    $h .= '<h2 id="zaloha">Stiahnuť zálohu pre programátora</h2><p class="pomocka">Súbor ' . Export::format() . ' s údajmi webu, nahratými fotkami a PDF. Heslá ani záznamy prihlásení v ňom nie sú.</p>'
        . '<form method="post" action="index.php?s=nastavenia">' . Ui::csrf() . '<input type="hidden" name="a" value="export"><label class="pole"><span>Vaše heslo</span><input type="password" name="heslo" required autocomplete="current-password"></label>'
        . '<button class="tl druhe siroke" type="submit">Stiahnuť zálohu</button></form>'
        . '<p class="pomocka">' . Ui::e(Ui::hosting('zalohy')) . '</p>';
    Ui::stranka('Nastavenia', $h, 'viac', true, [], 'hub');
}

function akcia_nastavenia(string $a): void
{
    $u = Pristup::ucet();
    if ($a === 'heslo') {
        $e = Pristup::zmenHeslo($u, (string)($_POST['stare'] ?? ''), (string)($_POST['heslo'] ?? ''), (string)($_POST['heslo2'] ?? ''));
        if ($e) { Pristup::zlyPokus(); Ui::presmeruj('nastavenia', [], $e, 'chyba'); }
        Pristup::prihlas($u, false);
        Ui::presmeruj('nastavenia', [], 'Heslo je zmenené. Ostatné zariadenia sa odhlásili.');
    }
    if ($a === 'zariadenie-odhlasit') { Pristup::zmazZariadenie((string)($_POST['id'] ?? '')); Ui::presmeruj('nastavenia', [], 'Zariadenie je odhlásené.'); }
    if ($a === 'zariadenia-vsetky') { Pristup::odhlasVsetko($u); Ui::presmeruj('nastavenia', [], 'Všetky zariadenia sú odhlásené.'); }
    if ($a === 'obnovit-web') {
        if (Zmena::koncept()) Ui::presmeruj('nahlad', [], Zmena::VETA_NAJPRV, 'var');
        $e = Zmena::ulozKoncept(Zmena::zive(), 'Obnovenie webu podľa uložených údajov');
        if ($e) Ui::presmeruj('nastavenia', [], $e, 'chyba');
        Ui::presmeruj('nahlad');
    }
    if ($a === 'email-programatora') {
        [$adresa, $e] = Nastavenie::email(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
        if ($e) Ui::presmeruj('nastavenia', [], $e, 'chyba');
        Nastavenie::nastavVolbu('email_programatora', $adresa);
        Dennik::zapis('email-programatora', ['nastaveny' => $adresa !== '']);
        Ui::presmeruj('nastavenia', [], $adresa !== '' ? 'E-mail programátora je uložený.' : 'E-mail programátora je zrušený. Tlačidlo na poslanie sa nebude ukazovať.');
    }
    if ($a === 'export') {
        if (!Pristup::overHeslo($u, (string)($_POST['heslo'] ?? ''))) { Pristup::zlyPokus(); Ui::presmeruj('nastavenia', [], 'Heslo nie je správne.', 'chyba'); }
        Export::stiahnut();
    }
    Ui::presmeruj('nastavenia');
}

function obrazovka_kontrola(): void
{
    $body = Prostredie::kontroly();
    $h = '<ul class="body">';
    foreach ($body as $b) $h .= '<li class="' . Ui::e($b['stav']) . '"><b>' . Ui::e($b['nazov']) . '</b><small>' . Ui::e($b['detail']) . '</small></li>';
    $h .= '</ul>';
    // príprava starých stránok: Skúsiť znova (stránky, ktoré sa nepripravili) alebo Pripraviť znova (po vrátení)
    $tl = null;
    try { $tl = Migracia::riadokKontroly()[2]; } catch (Throwable $e) { Dennik::chyba($e); }
    if ($tl) $h .= '<p>' . Ui::tlacidlo('migracia-znova', $tl, 'druhe siroke', [], 'kontrola') . '</p>';
    $kod = Ulozisko::citajJson(Nastavenie::w('sprava/jadro/kod.json'), []);   // zoznam súborov kódu z balíka (index.php ho overuje)
    $h .= '<p class="pomocka">PHP ' . Ui::e(PHP_VERSION) . ' · ' . Ui::e(PHP_OS_FAMILY) . ' · údaje: ' . Ui::e(Nastavenie::$vnutriWebu ? 'v priečinku webu (chránené)' : 'mimo webu')
        . ' · Verzia správy: ' . Ui::e(is_string($kod['commit'] ?? null) ? $kod['commit'] : 'neznáma') . '</p>';
    Ui::stranka('Kontrola servera', $h, 'viac', true, [], 'hub');
}

/** „Nahradiť aj tam“ z náhľadu: stará suma akcie (doprava pri akciách, časté otázky) alebo staré percento zľavy. */
function akcia_nahradit_suvis(): void
{
    $id = (string)($_POST['id'] ?? '');
    $k = Zmena::koncept();
    if (!$k || ($id !== 'zlavy' && !preg_match('/^[a-z0-9-]{1,80}$/', $id))) Ui::presmeruj('nahlad');
    [$D, $e, $n] = Sulad::nahrad(Zmena::zive(), Zmena::pracovne(), $id);
    if ($e) Ui::presmeruj('nahlad', [], $e . ' Upravte texty ručne.', 'chyba');
    if (!$n) Ui::presmeruj('nahlad');
    [$ns, $nq] = Zmena::navrat($k);   // „Späť k úprave“ ostane tam, odkiaľ zmena prišla
    uloz_a_nahlad($D, null, $id === 'zlavy' ? 'Zľavy so zákazníckou kartou' : 'Doprava pri akciách a časté otázky', $ns, $nq,
        [$id === 'zlavy' ? 'Staré percento zľavy je nahradené novým aj v ďalších textoch. Skontrolujte náhľad.' : 'Stará suma je nahradená novou aj v doprave pri akciách a v častých otázkach. Skontrolujte náhľad.']);
}

/** Skúsiť znova / Pripraviť znova (príprava starých stránok na úpravy) z kontroly servera. */
function akcia_migracia(): void
{
    if (Zmena::koncept()) Ui::presmeruj('nahlad', [], Zmena::VETA_NAJPRV, 'var');
    $r = Migracia::spusti(true);
    if ($r['chyba']) Ui::presmeruj('kontrola', [], $r['chyba'], 'chyba');
    if ($r['stav'] === 'bez-zmeny') Ui::presmeruj('kontrola', [], $r['zle'] ? 'Stránky, ktoré sa nepripravili, sa nepripravili ani teraz. Na webe sa nič nezmenilo. Pošlite túto stránku programátorovi.' : 'Všetko je už pripravené.', $r['zle'] ? 'var' : 'ok');
    Ui::presmeruj('kontrola');   // výsledok povie oznam prípravy
}

function obrazovka_pomoc(): void
{
    $h = <<<'HTML'
<section class="pomoc">
<h2>Ako to funguje</h2>
<p>Každá zmena má tri kroky: <b>upravíte</b> → <b>pozriete</b> → <b>zverejníte</b>. Kým neťuknete Zverejniť na webe, web sa nemení.</p>
<p>Pri každej úprave sú dole dve tlačidlá. <b>Pozrieť a zverejniť</b> ukáže, čo sa zmení, a tam zmenu zverejníte. <b>Uložiť a zmeniť ešte niečo</b> zmenu odloží: môžete zmeniť aj niečo iné a zverejniť všetko naraz. Kým zmeny čakajú, na Domove je žltá lišta Čakajú zmeny – Pozrieť a zverejniť. Tlačidlom <b>Späť k úprave</b> sa vrátite do formulára.</p>
<h2>Kde čo nájdem</h2>
<p><b>Domov</b>: hore je Rýchlo (Zmeniť cenu, Pridať fotky, Nová akcia, Nová novinka, Hodiny a sviatky, Telefón a adresa). Pod tým sú stránky webu: Úvod, Akcie, Novinky, Katalóg a Ďalšie stránky. Dole sú tri posledné zmeny, každú vrátite jedným ťuknutím.</p>
<p><b>Zmeny</b>: čo čaká na zverejnenie a čo ste zverejnili. <b>Viac</b>: Nastavenia, Ako stránky ukáže Google, Pomoc a Odhlásiť. Na telefóne sú Domov, Zmeny a Viac dole, na počítači vľavo.</p>
<h2>Zmeniť cenu v akcii</h2>
<ol><li>Domov → Zmeniť cenu (alebo Akcie) → ťuknite na akciu.</li><li>Ceny sú hneď hore. Prepíšte cenu (napríklad 4,59 €/vrece, od 10,45 €/m² alebo 9,22 – 12,36 €/m²). Riadok pridáte tlačidlom + Ďalší riadok; zmizne, keď vymažete výrobok aj cenu. Ďalšiu tabuľku pridáte v časti + Ďalšia tabuľka, nepotrebnú odstránite v časti Nadpis a poznámka tabuľky.</li><li>Pozrieť a zverejniť. Ak je stará cena aj v texte akcie, na červenej nálepke alebo v názve a popise pre Google, správa to ukáže a jedným ťuknutím ju nahradíte všade. To isté platí pre Dopravu pri akciách a Časté otázky.</li><li>Fotku letáku so starou cenou správa nezmení: odfoťte nový leták alebo ho pri akcii odstráňte.</li><li>Zverejniť na webe. Nad cenami bude „Akciové ceny (zadané …)“ s dnešným dátumom.</li></ol>
<h2>Pridať novú akciu</h2>
<ol><li>Na Domove ťuknite Nová akcia (alebo Akcie → + Pridať akciu). Ak akcia nemá leták ani ceny a má len viesť do katalógu alebo na novinku, ťuknite hore na Len karta.</li><li>1. Názov a text: napíšte názov, čo je v akcii, a vyberte červenú nálepku.</li><li>2. Leták a fotky: odfoťte leták alebo vyberte fotku či PDF, a pridajte fotky tovaru (aj viac naraz). Prvá fotka tovaru bude aj na malej karte akcie.</li><li>3. Ceny: napíšte výrobky a ceny. Sú nepovinné.</li><li>V časti Ďalšie nastavenia môžete vybrať veľkú fotku hore (z telefónu, z počítača alebo z pripravených) a dátum Platí do.</li><li>Pozrieť a zverejniť → Zverejniť na webe.</li></ol>
<p>Pri akcii, ktorá už je na webe, sú Ceny hore a otvorené. Názov a text, Leták a PDF, Fotky tovaru a Ďalšie nastavenia otvoríte ťuknutím. Akcia, ktorá má ceny len na letáku, to povie a ponúkne Pridať tabuľku cien alebo Vymeniť leták.</p>
<h2>Skončila akcia</h2>
<p>Otvorte akciu a dole ťuknite <b>Skryť akciu z webu</b>. Zmizne zo zoznamov a z úvodu, stránka ostane s vetou, že akcia skončila. Ak kvôli nej predtým z úvodu ustúpila iná akcia, vráti sa na úvod. Neskôr ju môžete znova zobraziť. Kartu bez vlastnej stránky (napríklad Dlažba City Stone Design) skryjete rovnako. Jej riadok v Doprave pri akciách zmizne sám.</p>
<p>Dátum v poli Platí do sa ukáže na webe ako „Akcia platí do …“. Po tomto dni vám správa na Domove pripomenie, aby ste akciu skryli.</p>
<h2>Zľavy so zákazníckou kartou</h2>
<ol><li>Domov → Ďalšie stránky → Zľavy so zákazníckou kartou.</li><li>Prepíšte percentá, text pre firmy alebo vetu o zľavách. Slová [zľava v hotovosti] a [zľava kartou] web doplní sám.</li><li>Pozrieť a zverejniť. Ak je staré percento ešte v inom texte, správa to ukáže a nahradíte ho jedným ťuknutím.</li><li>Zverejniť na webe. Zmení sa na úvode, v O nás, pri akciách, na Službách aj v Častých otázkach.</li></ol>
<p>Pri akcii s vlastnou zľavou (napríklad Okná a schody Fakro so zľavou 20 %) otvorte akciu a vypnite <b>Ukázať vetu o zľavách so zákazníckou kartou</b>. Rovnako vypnete aj odkaz na cenník akcií.</p>
<h2>Nový cenník akcií v PDF</h2>
<p>Domov → Ďalšie stránky → Cenník akcií a letáky → Nahrať nový cenník. Ak sa ceny v tabuľkách zmenili, nechajte „Zatiaľ ich skryť“ a ceny potom prepíšte pri akciách. Web nikdy neukáže starú cenu s dátumom nového cenníka.</p>
<h2>Otváracie hodiny, sviatok, dovolenka</h2>
<p>Bežné hodiny: Domov → Hodiny a sviatky → zaškrtnite dni a časy → Pozrieť a zverejniť → Zverejniť na webe. Zmenia sa naraz na všetkých stránkach. Z webu sa pritom skryjú obrázky s dnešnými hodinami (hodiny na Kontakte, leták Prečo nakupovať u nás, tabuľa s adresou); správa ich pred zverejnením ukáže a obrázky z Galérie môžete hneď nahradiť.</p>
<p>Sviatok alebo dovolenka: na tej istej obrazovke dole vyplňte dátum od – do, vyberte „Zatvorená“ alebo iný čas a napíšte názov (napríklad Vianoce). Bežné hodiny sa nemenia. Po poslednom dni oznam z webu sám zmizne.</p>
<p>Ak chcete zmeniť hodiny aj telefón naraz: pri hodinách ťuknite Uložiť a zmeniť ešte niečo, potom Telefón a adresa, a zverejnite oboje naraz.</p>
<h2>Novinka</h2>
<p>Nová novinka má tri kroky. Na Domove ťuknite Nová novinka (alebo Novinky → + Pridať novinku). 1. Napíšte názov a krátky popis. 2. Pridajte fotky (aj viac naraz) a PDF. 3. Napíšte ceny a pridajte ďalší obsah stránky: text, fotky, nadpis, zoznam alebo PDF. Potom Pozrieť a zverejniť → Zverejniť na webe.</p>
<p>Pri každej novinke zmeníte celú stránku: v časti Obsah stránky ťuknite na časť, ktorú chcete zmeniť (cenník, nadpis, text, fotky, výrobky…), upravte ju a ťuknite Pozrieť a zverejniť, alebo Uložiť a zmeniť ešte niečo. Šípky ↑ ↓ posunú časť vyššie alebo nižšie, „Odstrániť túto časť“ ju zo stránky odstráni. V texte označte slová a ťuknite na B: na webe budú tučné. V časti Malá karta v zozname vyberiete, či má karta fotku, cenu alebo nič; fotku na kartu môžete nahrať aj z telefónu alebo počítača. Veľká fotka hore, nadpis stránky a to, ako stránku ukáže Google, sú v časti Ďalšie nastavenia.</p>
<p>Skrytá novinka zmizne zo zoznamov a z úvodu. Na jej stránke bude veta, že novinka už nie je v ponuke. Obsah stránky s cenníkmi na nej nebude. Text, fotky a PDF z konca stránky tam ostanú. Ak je v nich stará cena, vymažte ju.</p>
<h2>Zmeniť cenu v novinke</h2>
<ol><li>Domov → Novinky → ťuknite na novinku → Ceny na tejto stránke → Upraviť.</li><li>Prepíšte cenu, pridajte riadok (+ Ďalší riadok) alebo riadok odstráňte.</li><li>Pozrieť a zverejniť. Ak je stará cena ešte v názve alebo popise pre Google alebo v odpovedi chatu, správa to ukáže a nahradíte ju jedným ťuknutím.</li><li>Zverejniť na webe. Karta s cenou „od …“ sa zmení sama, ak má zaškrtnuté Najnižšia cena z cenníka.</li></ol>
<h2>Pridať fotky</h2>
<p>Domov → Pridať fotky → vyberte, kam (album v Galérii, akcia alebo novinka) → + Pridať fotky a vyberte fotky z telefónu alebo z počítača, aj viac naraz → Pozrieť a zverejniť. Popis fotky je nepovinný; doplníte ho ťuknutím na fotku. Ak vybraná fotka leží nabok, otočíte ju šípkou ↻ na jej náhľade ešte pred uložením.</p>
<h2>Vymeniť alebo odstrániť fotku</h2>
<p>Keď ťuknete na fotku, otvorí sa obrazovka Fotka: môžete ju vymeniť za inú (ostane na tom istom mieste a s tým istým popisom), napísať, čo je na nej, posunúť ju, skryť alebo odstrániť. Pri fotkách, ktoré web orezáva, vyberiete aj to, čo musí byť na fotke vždy vidieť. Popis aj toto miesto uložia obe tlačidlá dole.</p>
<h2>Galéria, letáky a firemná grafika</h2>
<p>Domov → Ďalšie stránky → Galéria. Sú tam fotky zo stránky Galéria, vaše letáky a bannery (stránka Akciový leták) a logá, tabule, vizitka a karta (album Logo a firemná grafika). Opravený leták nahráte tak, že naň ťuknete a zvolíte Vymeniť, nepotrebný skryte alebo odstráňte.</p>
<p>Obrázok, na ktorom je telefón, e-mail, adresa alebo otváracie hodiny (leták Prečo nakupovať u nás, leták so sortimentom, tabuľa s adresou, vizitka, zákaznícka karta), sa na webe ukazuje, len kým sú tieto údaje v správe rovnaké ako na ňom. Po zmene údajov sa sám skryje a v správe pri ňom uvidíte „nie je na webe“; keď nahráte nový obrázok so správnymi údajmi, bude na webe znova. Keď zmenu údajov vrátite v Zmenách, starý obrázok sa vráti sám.</p>
<h2>Časté otázky</h2>
<ol><li>Domov → Ďalšie stránky → Časté otázky → ťuknite na otázku.</li><li>Prepíšte otázku alebo odpoveď, prípadne vyberte inú tému. Slová v hranatých zátvorkách, napríklad [otváracie hodiny] alebo [telefón], web doplní sám. Vložíte ich tlačidlami pod odpoveďou.</li><li>Uložiť a zmeniť ešte niečo vás vráti na zoznam otázok. Šípky ↑ ↓ menia poradie, + Pridať otázku pridá novú.</li><li>Keď skončíte, Pozrieť a zverejniť → Zverejniť na webe. Rovnaké odpovede dá aj chat na webe.</li></ol>
<p>Odpoveď s cenou z akcie (napríklad cena cementu) sa pri zmene ceny v akcii sama nahradí vetou bez čísla. Prepíšte v nej cenu a odpoveď bude na webe znova.</p>
<h2>Doprava pri akciách</h2>
<ol><li>Domov → Ďalšie stránky → Doprava pri akciách.</li><li>Pri tovare prepíšte podmienky dopravy, pridajte riadok (+ Ďalší riadok) alebo ho odstráňte. Odkaz vyberiete zo zoznamu akcií, noviniek a katalógu.</li><li>Pozrieť a zverejniť → Zverejniť na webe.</li></ol>
<p>Keď akciu skryjete, jej riadok z Dopravy zmizne sám. Keď v akcii zmeníte sumu (napríklad vykládku 40 €), správa ukáže, kde je stará suma ešte napísaná, a nahradíte ju jedným ťuknutím.</p>
<h2>Texty na Úvode, v Službách, O nás a v Doprave</h2>
<p>Domov → Úvod, alebo Domov → Ďalšie stránky → Služby, O nás alebo Doprava. Upravte vetu alebo odsek → Pozrieť a zverejniť → Zverejniť na webe. Vzhľad stránky ostáva.</p>
<p>Veta pod nadpisom Novinky na Úvode a na stránke Novinky je na tej istej obrazovke. Keď zaškrtnete Skladať automaticky, zložia sa názvy noviniek, ktoré sú na webe. Skrytá novinka z vety zmizne sama.</p>
<h2>Veta pod nadpisom v katalógu</h2>
<ol><li>Domov → Katalóg.</li><li>Prepíšte vetu pod nadpisom kategórie (napríklad Strešné okná). Akciu sem nepíšte, akcie sa na stránke kategórie ukazujú samy.</li><li>Pozrieť a zverejniť → Zverejniť na webe.</li></ol>
<h2>Staršie letáky, reklama a leták Schiedel</h2>
<p>Domov → Ďalšie stránky → Staršie letáky alebo Reklama (stránka Akciový leták): nadpis, text, PDF a fotky zmeníte, posuniete šípkami ↑ ↓, pridáte (Pridať) alebo odstránite. Letáky, ktoré pridáte v Cenníku akcií a letákoch, sú na stránke Akcie aj na Akciovom letáku; pri Starších letákoch ich môžete na Akciovom letáku vypnúť.</p>
<p>Leták Schiedel v katalógu (Ďalšie stránky → Katalóg): keď akcia neplatí, zaškrtnite Odstrániť fotku. Pri výmene vyberte nový obrázok: nahradí starý. Potom Pozrieť a zverejniť → Zverejniť na webe.</p>
<h2>Ako stránku ukáže Google</h2>
<ol><li>Viac → Ako stránky ukáže Google → ťuknite na stránku.</li><li>Názov pre Google má najviac 60 znakov aj s dovetkom „| Stavebniny Richtárik Nitra“, popis 120 až 155 znakov. Počítadlo pod poľom ukazuje, koľko ešte môžete.</li><li>Pozrieť a zverejniť → Zverejniť na webe.</li></ol>
<p>Tieto texty zákazník na stránke nevidí, ukazuje ich Google vo výsledkoch hľadania. Google ich prevezme až pri ďalšej návšteve webu, niekedy o niekoľko dní. Akcie a novinky ich majú vo svojich Ďalších nastaveniach.</p>
<h2>Telefón, e-mail, adresa a IČO</h2>
<p>Domov → Telefón a adresa → prepíšte číslo alebo e-mail → Pozrieť a zverejniť → Zverejniť na webe. Zmení sa na všetkých stránkach naraz, aj na tlačidlách Zavolať a v údajoch pre Google. Obrázky s číslom alebo e-mailom v obrázku sa po zmene z webu skryjú a správa ich pred zverejnením ukáže: „Zavolajte nám“ a „Napíšte nám“ na Kontakte (nové pripraví programátor), vizitka, zákaznícka karta a tabuľa s adresou v Galérii a leták so sortimentom (nahradíte ich sami tlačidlom Nahradiť teraz alebo v Galérii).</p>
<p>Rovnako zmeníte názov firmy, ulicu, PSČ a mesto, IČO, DIČ a odkaz na mapu (tlačidlo Navigovať do predajne). Správa nahradí starú adresu všade, kde je napísaná celá. Ak je niekde v inom tvare, napríklad „na Novozámockej ulici“, prepíšte ju v textoch stránok (Domov → Úvod alebo Ďalšie stránky). Obrázky so starou adresou (vizitka, tabuľa, zákaznícka karta) sa z webu skryjú. Spôsoby platby na stránke Kontakt sú na tej istej obrazovke dole.</p>
<h2>Pomýlil som sa</h2>
<p>Hneď po zverejnení je v zelenej hláške tlačidlo <b>Vrátiť túto zmenu</b>. Neskôr: Domov → Naposledy zmenené → Vrátiť, alebo Zmeny → pri zmene je napísané, čo sa zmenilo → Vrátiť. Potom Zverejniť na webe. Vrátiť sa dá aj vrátenie (Znova zverejniť). Nová akcia alebo novinka sa pri vrátení skryje (stránka ostane s vetou, že skončila); úplne ju zmaže programátor. Ak práve čakajú iné zmeny, najprv ich zverejnite alebo zahoďte.</p>
<h2>Zverejnenie sa nepodarilo alebo sa prerušilo</h2>
<p>Ak po ťuknutí na Zverejniť príde chyba alebo biela stránka, otvorte správu znova. Správa web sama vráti do pôvodného stavu a napíše, čo sa stalo; zmena ostane čakať a zverejníte ju znova. V Zmenách sú len zmeny, ktoré sa na web naozaj dostali.</p>
<h2>Na správe pracujú dvaja naraz</h2>
<p>Keď niekto na inom telefóne alebo počítači medzitým niečo upravil alebo zverejnil, správa vašu úpravu neuloží a napíše to. Nič sa nestratí ani neprepíše: formulár už ukáže nový stav a to, čo ste zmenili, v ňom ostane. Skontrolujte to a odošlite znova. Fotka alebo súbor, ktoré ste vybrali, ostanú vybrané.</p>
<h2>Odhlásenie</h2>
<p>Viac → Odhlásiť. Odhlásenie zruší aj zapamätanie tohto zariadenia. Nabudúce sa prihlásite menom a heslom.</p>
<h2>Zabudol som heslo</h2>
<p>Na prihlásení ťuknite „Zabudli ste heslo?“. Správa zapíše na hosting súbor OBNOVA-KOD.txt; otvoríte ho rovnako ako pri prvom nastavení ({FTP}).</p>
<h2>Ako zistím, že mám novú verziu správy</h2>
<p>Verzia správy a deň, keď sa nahrala, sú napísané dole na Domove a vo Viac. Čo pribudlo, je vo Viac → Čo je nové v správe.</p>
<h2>Čo sa tu nedá</h2>
<p>Vzhľad webu, menu, texty o značkách a výrobkoch v katalógu mení programátor. Pošlite mu, čo chcete zmeniť.</p>
</section>
HTML;
    // Poslať programátorovi: len keď je v Nastaveniach jeho e-mail (inak tlačidlo nie je); otvorí poštu majiteľa, správa
    // sama nič neposiela
    $em = Nastavenie::volba('email_programatora');
    $h .= $em !== '' ? '<p><a class="tl druhe siroke" href="' . Ui::e('mailto:' . $em . '?subject=' . rawurlencode('Web Stavebniny Richtárik: zmena, ktorú správa nevie')) . '">Poslať programátorovi</a></p>'
        . '<p class="pomocka">Otvorí sa vaša pošta s adresou ' . Ui::e($em) . '. Napíšte, čo chcete zmeniť, a e-mail odošlite sami.</p>' : '';
    Ui::stranka('Pomoc', str_replace('{FTP}', Ui::e(Ui::hosting('ftp-kratko')), $h), 'viac', true, [], 'hub');
}
