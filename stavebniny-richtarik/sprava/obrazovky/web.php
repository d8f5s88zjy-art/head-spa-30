<?php
// Domov, náhľad a zverejnenie, História a Vrátiť späť, Nastavenia (heslo, zariadenia, kontrola, export), Pomoc.
defined('SPRAVA') || exit;

function obrazovka_domov(): void
{
    $D = Zmena::pracovne();
    $zive = Zmena::zive();
    $upoz = '';
    $dnes = date('Y-m-d');
    foreach ($D['akcie']['akcie'] as $a)
        if ($a['viditelna'] && $a['stranka'] && $a['plati_do'] && $a['plati_do'] < $dnes)
            $upoz .= '<div class="hlaska var">Akcia „' . Ui::e($a['nazov']) . '“ mala platiť do ' . Ui::e(Kontrola::datum($a['plati_do'])) . '. <a href="' . Ui::e(Ui::url('akcia', ['id' => $a['id']])) . '">Otvoriť a skryť</a></div>';
    // nová verzia správy chce pripraviť staré stránky, ale čaká rozpracovaná zmena (Migracia::spusti)
    if (Zmena::koncept() && Migracia::stav()['treba']) $upoz .= '<div class="hlaska var">' . Ui::e(Migracia::VETA_CAKA) . '</div>';
    // príprava starých stránok je vrátená (v Histórii, na pokyn programátora): sama sa znova nespustí. Domov povie, čo sa
    // zatiaľ nedá upravovať, a kde ju spustiť znova – to isté ako Nastavenia → Skontrolovať server (Migracia::riadokKontroly)
    if (Migracia::stav()['stav'] === 'vratena') {
        $veta = 'Príprava je vrátená.';
        try { $veta = Migracia::riadokKontroly()[1]; } catch (Throwable $e) { Dennik::chyba($e); }
        $upoz .= '<div class="hlaska var">' . Ui::e($veta) . ' Znova ju spustíte v Nastavenia → Skontrolovať server. <a href="' . Ui::e(Ui::url('kontrola')) . '">Otvoriť</a></div>';
    }
    $bal = Ulozisko::citajJson(Nastavenie::w('sprava/verzia.json'), []);
    if (isset($bal['revizia']) && $bal['revizia'] < $zive['verzia']['revizia']) {
        $st = Zmena::stavWebu();
        if ($st['rozdielne']) $upoz .= '<div class="hlaska var">Web bol nahratý zo staršej verzie. Vaše zmeny sú uložené. ' . Ui::tlacidlo('obnovit-web', 'Vrátiť na web moje zmeny', 'druhe', [], 'nastavenia') . '</div>';
    }
    // D6: rovnaké počty ako v zozname akcií (na webe / skryté)
    $vid = count(array_filter($D['akcie']['akcie'], fn($a) => $a['viditelna']));
    $skr = count($D['akcie']['akcie']) - $vid;
    $uvod = count(array_filter($D['akcie']['akcie'], fn($a) => $a['viditelna'] && $a['stranka'] && $a['na_uvode']));
    $c = Vykreslenie::cennik_aktualny($D);
    $hod = implode(', ', array_map(fn($r) => $r['kratko'] . ' ' . $r['cas'], Vykreslenie::hodiny_riadky($D)));
    $ozn = count(array_filter($D['firma']['vynimky'] ?? [], fn($v) => $v['do'] >= $dnes));
    $nov = count(array_filter($D['novinky']['novinky'], fn($n) => $n['viditelna']));
    $fot = 0;
    foreach ($D['galeria']['albumy'] as $al) $fot += count(array_filter($al['fotky'], fn($x) => $x['viditelna'] ?? true));
    $dlazdica = fn($s, $nadpis, $popis) => '<a class="dlazdica" href="' . Ui::e(Ui::url($s)) . '"><b>' . Ui::e($nadpis) . '</b><small>' . Ui::e($popis) . '</small></a>';
    // Rýchlo: nová akcia a nová novinka jedným ťuknutím (ostatné rýchle voľby pribudnú s novým Domovom)
    $h = '<p class="vela">Dobrý deň' . (Pristup::ucet() ? ', ' . Ui::e(Pristup::ucet()) : '') . '. Čo chcete upraviť?</p>' . $upoz
       . '<div class="rychlo"><a class="tl druhe" href="' . Ui::e(Ui::url('akcia', ['id' => 'nova'])) . '">+ Nová akcia</a><a class="tl druhe" href="' . Ui::e(Ui::url('novinka', ['id' => 'nova'])) . '">+ Nová novinka</a></div>'
       . '<nav class="dlazdice">'
       . $dlazdica('akcie', 'Akcie a ceny', Ui::pocet($vid, '%d na webe', '%d na webe', '%d na webe') . ", $uvod na úvode" . ($skr ? ', ' . Ui::pocet($skr, '%d skrytá', '%d skryté', '%d skrytých') : ''))
       . $dlazdica('cennik', 'Cenník a letáky (PDF)', 'Cenník akcií z ' . $c['datum'])
       . $dlazdica('hodiny', 'Otváracie hodiny a sviatky', $hod . ($ozn ? ' · ' . Ui::pocet($ozn, '%d oznam', '%d oznamy', '%d oznamov') : ''))
       . $dlazdica('novinky', 'Novinky', Ui::pocet($nov, '%d novinka na webe', '%d novinky na webe', '%d noviniek na webe'))
       . $dlazdica('galeria', 'Fotky v galérii', Ui::pocet($fot, '%d fotka a obrázok v galérii a letákoch', '%d fotky a obrázky v galérii a letákoch', '%d fotiek a obrázkov v galérii a letákoch'))
       . $dlazdica('texty', 'Texty stránok', 'Úvod, Služby, O nás, Doprava' . (is_array($D['texty']['katalog_lede'] ?? null) ? ', Katalóg' : ''))
       . $dlazdica('caste', 'Časté otázky', Ui::pocet(count($D['caste']['otazky']), '%d otázka', '%d otázky', '%d otázok'))
       . $dlazdica('kontakt', 'Kontakt a firma', $D['firma']['mobil'] . ', ' . $D['firma']['email'] . ', ' . $D['firma']['ulica'])
       . (array_filter(Obsah::strankyGoogle($D)) ? $dlazdica('google', 'Texty pre Google', 'Názov a popis stránok vo vyhľadávaní') : '')
       . (Obsah::casti($D) ? $dlazdica('casti', 'Ďalšie časti stránok', 'Staršie letáky, reklama, leták Schiedel') : '')
       . $dlazdica('historia', 'História a Vrátiť späť', 'Čo sa kedy zmenilo')
       . $dlazdica('nastavenia', 'Nastavenia', 'Heslo, zapamätané zariadenia, záloha')
       . $dlazdica('pomoc', 'Pomoc', 'Návod krok za krokom') . '</nav>'
       . '<p class="odkazy"><a href="' . Ui::e(Ui::web('index.html')) . '" target="_blank" rel="noopener">Otvoriť web ↗</a></p>';
    Ui::stranka('Správa webu', $h);
}

/** Príprava starých stránok ešte pokračuje (Migracia::automaticky): táto požiadavka pripravila aspoň jednu vlnu a ďalšie
 *  čakajú. Stránka sa o sekundu načíta znova sama (meta refresh je obyčajné otvorenie stránky, bez JS) a pripraví ďalšiu
 *  vlnu; po poslednej sa otvorí obrazovka, ktorú majiteľ chcel. Majiteľ tak medzi vlnami nič nerozpracuje. */
function obrazovka_pripravujem(int $krok, int $z): void
{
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
    if (!$k) Ui::presmeruj('', [], 'Nie je nič rozpracované. Všetko je na webe.');
    $r = Zmena::priprav();
    $var = array_values(array_unique(array_merge($_SESSION['varovania'] ?? [], $r['varovania'] ?? []))); unset($_SESSION['varovania']);
    $DK = Zmena::sKonstantami($k['data']);
    // zmena, ktorá sa na stránkach webu neprejaví (dátum „Platí do“, úprava skrytej akcie), ale mení údaje, sa dá uložiť:
    // má vlastné tlačidlo a vždy aspoň jeden riadok v zozname „Čo sa zmení“
    $lenUdaje = !$r['zmenene'] && Zmena::menaUdaje($k);
    $h = '<p class="vela">Zmena: <b>' . Ui::e(implode(', ', $k['popis'])) . '</b>. ' . ($lenUdaje ? 'Zatiaľ je len rozpracovaná.' : 'Zatiaľ nie je na webe.') . '</p>';
    // S8: čo presne sa zmení (pred → po), bez otvárania stránok
    $vety = Rozdiel::vety(Zmena::zive(), $k['data']);
    if ($lenUdaje && !$vety) $vety = ['Nastavenie v správe, ktoré sa na stránkach webu neukazuje'];
    if ($vety) $h .= '<h2>Čo sa zmení</h2><ul class="zmeny">' . implode('', array_map(fn($x) => '<li>' . Ui::e($x) . '</li>', $vety)) . '</ul>';
    foreach ($var as $x) $h .= '<div class="hlaska var">' . Ui::e($x) . '</div>';
    // S2: stará cena ostala v textoch akcie – jedným ťuknutím ju nahradiť všade
    $nr = $_SESSION['nahrady'] ?? null;
    if ($nr && ($ia = Ulohy::index($k['data'], $nr['id'])) !== null) {
        $h .= '<div class="hlaska var"><b>Stará cena je ešte v textoch akcie:</b><ul>';
        foreach ($nr['pary'] as $p) $h .= '<li>' . Ui::e($p['stara'] . ' € → ' . $p['nova'] . ' € v poliach: ' . implode(', ', $p['kde'])) . '</li>';
        $h .= '</ul>' . Ui::tlacidlo('nahradit-cenu', 'Nahradiť starú cenu novou všade', 'druhe siroke', [], 'nahlad') . '</div>';
    }
    // 5.7: stará cena z obsahu novinky ostala v jej textoch (popis, texty pre Google, karta, odpoveď chatu)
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
        // rada pri rovnakom nadpise alebo textoch pre Google vedie do časti „Ďalšie nastavenia“: „Upraviť ďalej“ ju otvorí rozbalenú
        if (array_filter($r['chyby'], fn($x) => str_contains($x, '„Ďalšie nastavenia“'))) $_SESSION['otvor_dalsie'] = 1;
        $h .= '<div class="hlaska chyba"><b>Takto sa to nedá zverejniť:</b><ul>' . implode('', array_map(fn($x) => '<li>' . Ui::e($x) . '</li>', $r['chyby'])) . '</ul></div>';
    }
    $html = array_values(array_filter($r['zmenene'], fn($p) => str_ends_with($p, '.html')));
    if (!$r['zmenene']) $h .= '<div class="hlaska ok">' . ($lenUdaje ? 'Stránky webu sa nezmenia. Zmena sa uloží len v správe.' : 'Na webe by sa nič nezmenilo.') . '</div>';
    else {
        $poradie = array_merge($r['nove'], ['index.html', 'akcie/index.html', 'kontakt.html', 'caste-otazky.html', 'letak.html', 'doprava.html']);
        $hlavne = array_values(array_filter($html, fn($p) => !preg_match('#^(katalog/|404\.html)#', $p)));
        usort($hlavne, fn($x, $y) => (($i = array_search($x, $poradie, true)) === false ? 99 : $i) <=> (($j = array_search($y, $poradie, true)) === false ? 99 : $j) ?: strcmp($x, $y));
        // D3: skloňovanie podľa počtu
        $n = count($html);
        $h .= '<p>' . ($n === 1 ? 'Zmení sa 1 stránka' : Ui::pocet($n, '', 'Zmenia sa %d stránky', 'Zmení sa %d stránok')) . ($r['nove'] ? ' (' . Ui::pocet(count($r['nove']), '%d nová', '%d nové', '%d nových') . ')' : '')
            . '. ' . ($n === 1 ? 'Pozrite si ju:' : 'Pozrite si ich:') . '</p><ul class="zoznam stranky">';
        foreach (array_slice($hlavne, 0, 6) as $p) $h .= '<li><a class="riadok" href="' . Ui::e(Ui::url('stranka', ['p' => $p])) . '" target="_blank" rel="noopener"><b>' . Ui::e(Kontrola::nazovStranky($p, $DK)) . '</b><small>' . (in_array($p, $r['nove'], true) ? 'nová stránka' : 'náhľad') . ' ↗</small></a></li>';
        if (count($html) > count(array_slice($hlavne, 0, 6))) $h .= '<li class="pomocka">… a ďalšie stránky (päta, katalóg) s tou istou zmenou.</li>';
        $h .= '</ul>';
    }
    $h .= '<div class="dole dva">';
    if (!$r['chyby'] && $r['zmenene']) $h .= Ui::tlacidlo('zverejnit', 'Zverejniť na webe', 'hlavne siroke', [], 'nahlad');
    elseif (!$r['chyby'] && $lenUdaje) $h .= Ui::tlacidlo('zverejnit', 'Uložiť zmenu', 'hlavne siroke', [], 'nahlad');
    // S3: Späť a „Upraviť ďalej“ vedú do formulára, z ktorého zmena prišla
    [$ns, $nq] = Zmena::navrat($k);
    $h .= '<a class="tl druhe" href="' . Ui::e(Ui::url($ns, $nq)) . '">Upraviť ďalej</a>'
        . Ui::tlacidlo('zahodit', 'Zahodiť zmenu', 'nebezpecne', [], 'nahlad', 'Rozpracovaná zmena sa zahodí. Web ostane, ako je. Pokračovať?') . '</div>'
        . '<p class="pomocka">' . ($lenUdaje ? 'Zmena ostane rozpracovaná, kým ju neuložíte alebo nezahodíte.' : 'Zmena ostane uložená, kým ju nezverejníte alebo nezahodíte.') . ' Môžete medzitým upraviť aj niečo iné (Domov) a zverejniť všetko naraz.</p>';
    Ui::stranka('Náhľad zmeny', $h, $ns === '' ? 'domov' : $ns, true, $nq);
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
    if ($lenUdaje) Ui::presmeruj('', [], 'Hotovo. Zmena je uložená. Stránky webu sa nezmenili. Ak ste sa pomýlili, v Histórii ju vrátite jedným ťuknutím.');
    Ui::presmeruj('', [], 'Hotovo. Zmena je na webe. ' . Prostredie::vetaPoZverejneni() . ' Ak ste sa pomýlili, v Histórii ju vrátite jedným ťuknutím.');
}

function obrazovka_historia(): void
{
    $h = '<p class="vela">Každé zverejnenie sa dá vrátiť. Vrátenie ukáže náhľad a zverejní sa až po potvrdení. Prípravu starých stránok správa vráti hneď (na webe sa pri nej nič nemení).</p>'
       . (Zmena::koncept() ? '<p class="pomocka">Práve čaká nezverejnená zmena. Vrátiť sa dá až potom, keď ju zverejníte alebo zahodíte.</p>' : '') . '<ul class="zoznam">';
    $z = Zmena::zalohy();
    if (!$z) $h .= '<li class="pomocka">Zatiaľ ste nič nezverejnili.</li>';
    // S8: pri každom zverejnení aj to, čo sa zmenilo (pred → po), nielen druh zmeny
    foreach (array_slice($z, 0, 40) as $m)
        $h .= '<li><span class="riadok"><b>' . Ui::e(Ui::datumCas($m['cas'])) . '</b><small>' . Ui::e(implode(', ', $m['popis'])) . ' · ' . Ui::e($m['ucet'] ?? '') . '</small>'
            . (!empty($m['zmeny']) ? '<small class="zmeny-h">' . Ui::e(implode(' · ', array_slice($m['zmeny'], 0, 4)) . (count($m['zmeny']) > 4 ? ' · …' : '')) . '</small>' : '') . '</span>'
            . '<div class="posun">' . Ui::tlacidlo('vratit', ($m['druh'] ?? '') === 'migracia-vratenie' ? 'Pripraviť znova' : 'Vrátiť', 'maly', ['id' => $m['id']], 'historia',
                ($m['druh'] ?? '') !== 'migracia' ? '' : ((int)($m['vlna'] ?? 4) <= 4 ? 'Staré novinky sa znova nebudú dať upravovať celé. Na webe sa nič nezmení. Pokračovať?'
                                                                                 : 'Časti webu, ktoré táto príprava pridala do správy, sa znova nebudú dať upravovať. Na webe sa nič nezmení. Pokračovať?')) . '</div></li>';
    $h .= '</ul>';
    // prípravy opravy 4 (vlny od 5): jedno tlačidlo ich vráti všetky, od najnovšej (len na pokyn programátora)
    $n4 = 0;
    try { $n4 = Migracia::pripravOpravy4(); } catch (Throwable $e) { Dennik::chyba($e); }
    if ($n4) $h .= '<h2>Technické záznamy</h2><p class="pomocka">Prípravu starých stránok z poslednej aktualizácie správy vrátite naraz. Na webe sa nič nezmení, len tieto časti sa znova nebudú dať upravovať. Robte to iba na pokyn programátora.</p>'
        . Ui::tlacidlo('migracia-vratit-opravu', 'Vrátiť prípravu opravy 4', 'druhe siroke', [], 'historia', 'Časti webu, ktoré pridala posledná aktualizácia správy, sa znova nebudú dať upravovať. Na webe sa nič nezmení. Pokračovať?');
    Ui::stranka('História a Vrátiť späť', $h);
}

/** „Vrátiť prípravu opravy 4“: vráti prípravy vĺn 5 až 7 od najnovšej, každú ako vlastný záznam; pri prvej, ktorá sa
 *  vrátiť nedá, sa zastaví a povie prečo (Migracia::vratitOpravu4). */
function akcia_vratit_opravu(): void
{
    if (Zmena::koncept()) Ui::presmeruj('nahlad', [], Zmena::VETA_NAJPRV, 'var');
    [$n, $e] = Migracia::vratitOpravu4();
    $kolko = Ui::pocet($n, 'Vrátená je %d časť prípravy', 'Vrátené sú %d časti prípravy', 'Vrátených je %d častí prípravy') . '. Na webe sa nič nezmenilo.';
    if ($e) Ui::presmeruj('historia', [], ($n ? $kolko . ' ' : '') . 'Ďalšia časť sa vrátiť nedá. ' . $e, Migracia::jeVetaNeda($e) ? 'var' : 'chyba');
    Ui::presmeruj('historia', [], $n ? $kolko . ' Znova ju spustíte v Nastavenia → Skontrolovať server.' : 'Príprava opravy 4 je už vrátená.');
}

function akcia_vratit(): void
{
    // rozpracovaná zmena sa vrátením nikdy nezahodí: majiteľ ju najprv zverejní alebo zahodí sám (náhľad má obe tlačidlá)
    if (Zmena::koncept()) Ui::presmeruj('nahlad', [], Zmena::VETA_NAJPRV, 'var');
    $id = (string)($_POST['id'] ?? '');
    // príprava starých stránok sa vracia hneď, bez náhľadu (na webe sa nič nemení)
    $druh = Zmena::druhZalohy($id);
    if ($druh === 'migracia' || $druh === 'migracia-vratenie') {
        $e = Zmena::vratit($id);
        if ($e) Ui::presmeruj('historia', [], $e, Migracia::jeVetaNeda($e) ? 'var' : 'chyba');
        if ($druh === 'migracia') Ui::presmeruj('historia', [], 'Príprava starých stránok je vrátená. Na webe sa nič nezmenilo. Znova ju spustíte v Nastavenia → Skontrolovať server.');
        Ui::presmeruj('historia');   // nová príprava povie výsledok sama (oznam)
    }
    $e = Zmena::vratit($id);
    if ($e) Ui::presmeruj(Zmena::koncept() ? 'nahlad' : 'historia', [], $e, 'chyba');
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
    $h .= '<h2>Server a web</h2><p><a class="tl druhe siroke" href="' . Ui::e(Ui::url('kontrola')) . '">Skontrolovať server</a></p>'
        . '<p class="pomocka">Ak niekto nahral na hosting starší web a zmizli vaše zmeny:</p>' . Ui::tlacidlo('obnovit-web', 'Vrátiť na web moje zmeny', 'druhe siroke', [], 'nastavenia');
    $h .= '<h2>Stiahnuť zálohu pre programátora</h2><p class="pomocka">Súbor ' . Export::format() . ' s údajmi webu, nahratými fotkami a PDF. Heslá ani záznamy prihlásení v ňom nie sú.</p>'
        . '<form method="post" action="index.php?s=nastavenia">' . Ui::csrf() . '<input type="hidden" name="a" value="export"><label class="pole"><span>Vaše heslo</span><input type="password" name="heslo" required autocomplete="current-password"></label>'
        . '<button class="tl druhe siroke" type="submit">Stiahnuť zálohu</button></form>'
        . '<p class="pomocka">' . Ui::e(Ui::hosting('zalohy')) . '</p>';
    Ui::stranka('Nastavenia', $h);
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
    Ui::stranka('Kontrola servera', $h, 'nastavenia');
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
    [$ns, $nq] = Zmena::navrat($k);   // „Upraviť ďalej“ ostane tam, odkiaľ zmena prišla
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
<p>Každá zmena má tri kroky: <b>upravíte</b> → <b>pozriete náhľad</b> → <b>zverejníte</b>. Kým neťuknete Zverejniť, web sa nemení. V náhľade je zoznam „Čo sa zmení“. Hore vždy vidíte, či je všetko na webe, alebo čaká nezverejnená zmena. Z náhľadu sa tlačidlom <b>Upraviť ďalej</b> vrátite do formulára.</p>
<h2>Zmeniť cenu v akcii</h2>
<ol><li>Akcie a ceny → ťuknite na akciu.</li><li>Ceny sú hneď hore. Prepíšte cenu (napríklad 4,59 €/vrece, od 10,45 €/m² alebo 9,22 – 12,36 €/m²). Riadok pridáte tlačidlom + Ďalší riadok; zmizne, keď vymažete výrobok aj cenu. Ďalšiu tabuľku pridáte v časti + Ďalšia tabuľka, nepotrebnú odstránite v časti Nadpis a poznámka tabuľky.</li><li>Pozrieť a zverejniť. Ak je stará cena aj v texte akcie, na červenej nálepke alebo v textoch pre Google, náhľad to ukáže a jedným ťuknutím ju nahradíte všade. To isté platí pre Dopravu pri akciách a Časté otázky.</li><li>Fotku letáku so starou cenou správa nezmení: odfoťte nový leták alebo ho pri akcii odstráňte.</li><li>Zverejniť na webe. Nad cenami bude „Akciové ceny (zadané …)“ s dnešným dátumom.</li></ol>
<h2>Pridať novú akciu</h2>
<ol><li>Na Domove ťuknite + Nová akcia (alebo Akcie a ceny → + Pridať akciu). Ak akcia nemá leták ani ceny a má len viesť do katalógu alebo na novinku, ťuknite hore na Len karta.</li><li>1. Názov a text: napíšte názov, čo je v akcii, a vyberte červenú nálepku.</li><li>2. Leták a fotky: odfoťte leták alebo vyberte fotku či PDF, a pridajte fotky tovaru (aj viac naraz). Prvá fotka tovaru bude aj na malej karte akcie.</li><li>3. Ceny: napíšte výrobky a ceny. Sú nepovinné.</li><li>V časti Ďalšie nastavenia môžete vybrať veľkú fotku hore (z telefónu, z počítača alebo z pripravených) a dátum Platí do.</li><li>Pozrieť a zverejniť → Zverejniť na webe.</li></ol>
<p>Pri akcii, ktorá už je na webe, sú Ceny hore a otvorené. Názov a text, Leták a PDF, Fotky tovaru a Ďalšie nastavenia otvoríte ťuknutím. Akcia, ktorá má ceny len na letáku, to povie a ponúkne Pridať tabuľku cien alebo Vymeniť leták.</p>
<h2>Skončila akcia</h2>
<p>Otvorte akciu a dole ťuknite <b>Skryť akciu z webu</b>. Zmizne zo zoznamov a z úvodu, stránka ostane s vetou, že akcia skončila. Ak kvôli nej predtým z úvodu ustúpila iná akcia, vráti sa na úvod. Neskôr ju môžete znova zobraziť. Kartu bez vlastnej stránky (napríklad Dlažba City Stone Design) skryjete rovnako. Jej riadok v Doprave pri akciách zmizne sám.</p>
<p>Dátum v poli Platí do sa ukáže na webe ako „Akcia platí do …“. Po tomto dni vám správa na Domove pripomenie, aby ste akciu skryli.</p>
<h2>Zľavy so zákazníckou kartou</h2>
<ol><li>Cenník a letáky → časť Zľavy so zákazníckou kartou.</li><li>Prepíšte percentá, text pre firmy alebo vetu o zľavách. Slová [zľava v hotovosti] a [zľava kartou] web doplní sám.</li><li>Pozrieť náhľad. Ak je staré percento ešte v inom texte, náhľad to ukáže a nahradíte ho jedným ťuknutím.</li><li>Zverejniť na webe. Zmení sa na úvode, v O nás, pri akciách, na Službách aj v Častých otázkach.</li></ol>
<p>Pri akcii s vlastnou zľavou (napríklad Okná a schody Fakro so zľavou 20 %) otvorte akciu a vypnite <b>Ukázať vetu o zľavách so zákazníckou kartou</b>. Rovnako vypnete aj odkaz na cenník akcií.</p>
<h2>Nový cenník akcií v PDF</h2>
<p>Cenník a letáky → Nahrať nový cenník. Ak sa ceny v tabuľkách zmenili, nechajte „Zatiaľ ich skryť“ a ceny potom prepíšte pri akciách. Web nikdy neukáže starú cenu s dátumom nového cenníka.</p>
<h2>Otváracie hodiny, sviatok, dovolenka</h2>
<p>Bežné hodiny: Otváracie hodiny a sviatky → zaškrtnite dni a časy → Pozrieť náhľad → Zverejniť. Zmenia sa naraz na všetkých stránkach. Z webu sa pritom skryjú obrázky s dnešnými hodinami (hodiny na Kontakte, leták Prečo nakupovať u nás, tabuľa s adresou); náhľad ich vymenuje.</p>
<p>Sviatok alebo dovolenka: na tej istej obrazovke dole vyplňte dátum od – do, vyberte „Zatvorená“ alebo iný čas a napíšte názov (napríklad Vianoce). Bežné hodiny sa nemenia. Po poslednom dni oznam z webu sám zmizne.</p>
<h2>Novinka</h2>
<p>Nová novinka má tri kroky. Na Domove ťuknite + Nová novinka (alebo Novinky → + Pridať novinku). 1. Napíšte názov a krátky popis. 2. Pridajte fotky (aj viac naraz) a PDF. 3. Napíšte ceny a pridajte ďalší obsah stránky: text, fotky, nadpis, zoznam alebo PDF. Potom Pozrieť a zverejniť → Zverejniť na webe.</p>
<p>Pri každej novinke zmeníte celú stránku: v časti Obsah stránky ťuknite na časť, ktorú chcete zmeniť (cenník, nadpis, text, fotky, výrobky…), upravte ju a ťuknite Pozrieť a zverejniť, alebo Uložiť a zmeniť ešte niečo. Šípky ↑ ↓ posunú časť vyššie alebo nižšie, „Odstrániť celú časť“ ju zo stránky odstráni. V texte označte slová a ťuknite na B: na webe budú tučné. V časti Malá karta v zozname vyberiete, či má karta fotku, cenu alebo nič; fotku na kartu môžete nahrať aj z telefónu alebo počítača. Veľká fotka hore, nadpis stránky a texty pre Google sú v časti Ďalšie nastavenia.</p>
<p>Skrytá novinka zmizne zo zoznamov a z úvodu. Na jej stránke bude veta, že novinka už nie je v ponuke. Obsah stránky s cenníkmi na nej nebude. Text, fotky a PDF z konca stránky tam ostanú. Ak je v nich stará cena, vymažte ju.</p>
<h2>Zmeniť cenu v novinke</h2>
<ol><li>Novinky → ťuknite na novinku → Ceny na tejto stránke → Upraviť.</li><li>Prepíšte cenu, pridajte riadok (+ Ďalší riadok) alebo riadok odstráňte.</li><li>Pozrieť a zverejniť. Ak je stará cena ešte v texte pre Google alebo v odpovedi chatu, náhľad to ukáže a nahradíte ju jedným ťuknutím.</li><li>Zverejniť na webe. Karta s cenou „od …“ sa zmení sama, ak má zaškrtnuté Najnižšia cena z cenníka.</li></ol>
<h2>Časté otázky</h2>
<ol><li>Časté otázky → ťuknite na otázku.</li><li>Prepíšte otázku alebo odpoveď, prípadne vyberte inú tému. Slová v hranatých zátvorkách, napríklad [otváracie hodiny] alebo [telefón], web doplní sám. Vložíte ich tlačidlami pod odpoveďou.</li><li>Uložiť. Šípky ↑ ↓ menia poradie, + Pridať otázku pridá novú.</li><li>Keď skončíte, Pozrieť náhľad → Zverejniť. Rovnaké odpovede dá aj chat na webe.</li></ol>
<p>Odpoveď s cenou z akcie (napríklad cena cementu) sa pri zmene ceny v akcii sama nahradí vetou bez čísla. Prepíšte v nej cenu a odpoveď bude na webe znova.</p>
<h2>Doprava pri akciách</h2>
<ol><li>Texty stránok → Upraviť dopravu pri akciách.</li><li>Pri tovare prepíšte podmienky dopravy, pridajte riadok (+ Ďalší riadok) alebo ho odstráňte. Odkaz vyberiete zo zoznamu akcií, noviniek a katalógu.</li><li>Pozrieť náhľad → Zverejniť.</li></ol>
<p>Keď akciu skryjete, jej riadok z Dopravy zmizne sám. Keď v akcii zmeníte sumu (napríklad vykládku 40 €), náhľad ukáže, kde je stará suma ešte napísaná, a nahradíte ju jedným ťuknutím.</p>
<h2>Fotky v galérii</h2>
<p>Fotky v galérii → pri albume Naša predajňa a sklad ťuknite + Pridať fotky a vyberte fotky z telefónu alebo z počítača, aj viac naraz. Potom ťuknite Pozrieť a zverejniť. Popis fotky je nepovinný; doplníte ho ťuknutím na fotku. Ak vybraná fotka leží nabok, otočíte ju šípkou ↻ na jej náhľade ešte pred uložením.</p>
<p>Keď ťuknete na fotku, otvorí sa obrazovka Fotka: môžete ju vymeniť za inú (ostane na tom istom mieste a s tým istým popisom), napísať, čo je na nej, posunúť ju, skryť alebo odstrániť. Pri fotkách v albume vyberiete aj to, čo musí byť na fotke vždy vidieť: web podľa toho fotku oreže. Popis aj toto miesto uložia obe tlačidlá dole.</p>
<p>Na tej istej obrazovke sú aj vaše letáky a bannery (stránka Akciový leták) a logá, tabule, vizitka a karta (album Logo a firemná grafika v Galérii). Opravený leták nahráte tak, že naň ťuknete a zvolíte Vymeniť, nepotrebný skryte alebo odstráňte. Obrázok, na ktorom je telefón, e-mail, adresa alebo otváracie hodiny (leták Prečo nakupovať u nás, leták so sortimentom, tabuľa s adresou, vizitka, zákaznícka karta), sa na webe ukazuje, len kým sú tieto údaje v správe rovnaké ako na ňom. Po zmene údajov sa sám skryje a v správe pri ňom uvidíte „nie je na webe“; keď nahráte nový obrázok so správnymi údajmi, bude na webe znova. Keď zmenu údajov vrátite v Histórii, starý obrázok sa vráti sám.</p>
<h2>Texty stránok</h2>
<p>Texty stránok → upravte vetu alebo odsek na Úvode, v Službách, O nás alebo v Doprave → Pozrieť náhľad → Zverejniť. Vzhľad stránky ostáva.</p>
<p>Veta pod nadpisom Novinky na Úvode a na stránke Novinky je tiež v Textoch stránok. Keď zaškrtnete Skladať automaticky, zložia sa názvy noviniek, ktoré sú na webe. Skrytá novinka z vety zmizne sama.</p>
<h2>Vety v katalógu</h2>
<ol><li>Texty stránok → Upraviť vety v katalógu.</li><li>Prepíšte vetu pod nadpisom kategórie (napríklad Strešné okná). Akciu sem nepíšte, akcie sa na stránke kategórie ukazujú samy.</li><li>Pozrieť náhľad → Zverejniť.</li></ol>
<h2>Staršie letáky, reklama a leták Schiedel</h2>
<p>Ďalšie časti stránok → ťuknite na časť. Na stránke Akciový leták sú Staršie letáky a Reklama: nadpis, text, PDF a fotky zmeníte, posuniete šípkami ↑ ↓, pridáte (+ Pridať) alebo odstránite. Letáky, ktoré pridáte v Cenník a letáky, sú na stránke Akcie aj na Akciovom letáku; tu ich môžete na Akciovom letáku vypnúť.</p>
<p>Leták Schiedel v katalógu (Komínové systémy a stránka Schiedel): keď akcia neplatí, zaškrtnite Odstrániť fotku. Pri výmene vyberte nový obrázok: nahradí starý. Potom Pozrieť a zverejniť → Zverejniť na webe.</p>
<h2>Texty pre Google</h2>
<ol><li>Texty pre Google → ťuknite na stránku.</li><li>Názov pre Google má najviac 60 znakov aj s dovetkom „| Stavebniny Richtárik Nitra“, popis 120 až 155 znakov. Počítadlo pod poľom ukazuje, koľko ešte môžete.</li><li>Pozrieť náhľad → Zverejniť.</li></ol>
<p>Tieto texty zákazník na stránke nevidí, ukazuje ich Google vo výsledkoch hľadania. Google ich prevezme až pri ďalšej návšteve webu, niekedy o niekoľko dní. Akcie a novinky majú texty pre Google vo svojich Ďalších nastaveniach.</p>
<h2>Telefón, e-mail, adresa a IČO</h2>
<p>Kontakt a firma → prepíšte číslo alebo e-mail → Pozrieť náhľad → Zverejniť. Zmení sa na všetkých stránkach naraz, aj na tlačidlách Zavolať a v údajoch pre Google. Obrázky s číslom alebo e-mailom v obrázku sa po zmene z webu skryjú a náhľad ich vymenuje: „Zavolajte nám“ a „Napíšte nám“ na Kontakte (nové pripraví programátor), vizitka, zákaznícka karta a tabuľa s adresou v Galérii a leták so sortimentom (nahradíte ich sami vo Fotkách v galérii).</p>
<h2>Pomýlil som sa</h2>
<p>História a Vrátiť späť → pri zmene je napísané, čo sa zmenilo → ťuknite Vrátiť → Zverejniť. Vrátiť sa dá aj vrátenie. Nová akcia alebo novinka sa pri vrátení skryje (stránka ostane s vetou, že skončila); úplne ju zmaže programátor. Ak práve čaká nezverejnená zmena, najprv ju zverejnite alebo zahoďte.</p>
<h2>Zverejnenie sa nepodarilo alebo sa prerušilo</h2>
<p>Ak po ťuknutí na Zverejniť príde chyba alebo biela stránka, otvorte správu znova. Správa web sama vráti do pôvodného stavu a napíše, čo sa stalo; zmena ostane rozpracovaná a zverejníte ju znova. V Histórii sú len zmeny, ktoré sa na web naozaj dostali.</p>
<h2>Na správe pracujú dvaja naraz</h2>
<p>Keď niekto na inom telefóne alebo počítači medzitým niečo upravil alebo zverejnil, správa vašu úpravu neuloží a napíše to. Nič sa nestratí ani neprepíše: formulár už ukáže nový stav a to, čo ste zmenili, v ňom ostane. Skontrolujte to a odošlite znova. Fotka alebo súbor, ktoré ste vybrali, ostanú vybrané.</p>
<h2>Odhlásenie</h2>
<p>Odhlásiť zruší aj zapamätanie tohto zariadenia. Nabudúce sa prihlásite menom a heslom.</p>
<h2>Zabudol som heslo</h2>
<p>Na prihlásení ťuknite „Zabudli ste heslo?“. Správa zapíše na hosting súbor OBNOVA-KOD.txt; otvoríte ho rovnako ako pri prvom nastavení ({FTP}).</p>
<p>Rovnako zmeníte názov firmy, ulicu, PSČ a mesto, IČO, DIČ a odkaz na mapu (tlačidlo Navigovať do predajne). Správa nahradí starú adresu všade, kde je napísaná celá. Ak je niekde v inom tvare, napríklad „na Novozámockej ulici“, prepíšte ju v Textoch stránok. Obrázky so starou adresou (vizitka, tabuľa, zákaznícka karta) sa z webu skryjú. Spôsoby platby na stránke Kontakt sú na tej istej obrazovke dole.</p>
<h2>Čo sa tu nedá</h2>
<p>Vzhľad webu, menu, texty o značkách a výrobkoch v katalógu mení programátor. Pošlite mu, čo chcete zmeniť.</p>
</section>
HTML;
    Ui::stranka('Pomoc', str_replace('{FTP}', Ui::e(Ui::hosting('ftp-kratko')), $h));
}
