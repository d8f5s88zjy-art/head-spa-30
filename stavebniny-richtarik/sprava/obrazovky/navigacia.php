<?php
// Hlavné obrazovky správy: Domov (čo chcete zmeniť), Zmeny (čo čaká na zverejnenie a čo sa zverejnilo, Vrátiť), Viac
// (nastavenia, pomoc, odhlásenie), Ďalšie stránky, Pridať fotky (Kam? → fotky) a Čo je nové v správe. Len čítajú údaje
// a volajú úkony ostatných obrazoviek; každá zmena ide ďalej cez Pozrieť a zverejniť → Zverejniť → Vrátiť.
defined('SPRAVA') || exit;

/** Verzia správy a deň, keď sa na hosting nahrala (zoznam kódu z balíka jadro/kod.json): odpoveď na „ako zbadám, že
 *  nabehla nová verzia“ bez otvárania kontroly servera. V repozitári (vývoj) zoznam nie je. */
function verzia_spravy(): string
{
    $f = Nastavenie::w('sprava/jadro/kod.json');
    $kod = Ulozisko::citajJson($f, []);
    $rev = is_string($kod['commit'] ?? null) && preg_match('/^[0-9a-f]{6,40}(-[a-z]{1,12})?$/', $kod['commit']) ? $kod['commit'] : 'neznáma';
    $cas = @filemtime(is_file($f) ? $f : Nastavenie::w('sprava/index.php'));
    return 'Verzia správy: ' . $rev . ($cas ? ', aktualizovaná ' . date('j. n. Y', $cas) : '');
}

/** Zverejnenia majiteľa (bez technických záznamov o príprave starých stránok), najnovšie prvé. */
function zmeny_majitela(array $zalohy): array
{
    return array_values(array_filter($zalohy, fn($m) => !in_array($m['druh'] ?? '', ['migracia', 'migracia-vratenie'], true)));
}

/** Jedna veta o zverejnení: prvá zmena (pred → po), inak druh zmeny. */
function zmena_kratko(array $m): string
{
    $z = array_values(array_filter($m['zmeny'] ?? [], 'is_string'));
    return $z ? $z[0] . (count($z) > 1 ? ' (a ďalšie: ' . (count($z) - 1) . ')' : '') : implode(', ', array_filter($m['popis'] ?? [], 'is_string'));
}

/** Tlačidlo pri zverejnení: Vrátiť; pri zázname, ktorý sám niečo vrátil, Znova zverejniť (vráti to vrátenie). */
function tlacidlo_vratit(array $m, string $s): string
{
    return Ui::tlacidlo('vratit', isset($m['vracia']) ? 'Znova zverejniť' : 'Vrátiť', 'maly', ['id' => $m['id']], $s);
}

function obrazovka_domov(): void
{
    $D = Zmena::pracovne();
    $zive = Zmena::zive();
    $dnes = date('Y-m-d');
    $koncept = Zmena::koncept();
    // ---- upozornenia: jedna karta hore (akcia po termíne, príprava starých stránok, web nahratý zo staršej verzie) ----
    $upoz = [];
    $po = array_values(array_filter($D['akcie']['akcie'], fn($a) => $a['viditelna'] && $a['stranka'] && $a['plati_do'] && $a['plati_do'] < $dnes));
    foreach (array_slice($po, 0, 3) as $a)
        $upoz[] = 'Akcia „' . Ui::e($a['nazov']) . '“ mala platiť do ' . Ui::e(Kontrola::datum($a['plati_do'])) . '. <a href="' . Ui::e(Ui::url('akcia', ['id' => $a['id']])) . '">Otvoriť a skryť</a>';
    if (count($po) > 3) $upoz[] = 'Po termíne sú aj ďalšie akcie (' . (count($po) - 3) . '). <a href="' . Ui::e(Ui::url('akcie')) . '">Otvoriť Akcie</a>';
    // nová verzia správy chce pripraviť staré stránky, ale čakajú zmeny (Migracia::spusti)
    if (Zmena::koncept() && Migracia::stav()['treba']) $upoz[] = Ui::e(Migracia::VETA_CAKA);
    // príprava starých stránok je vrátená (v Zmenách, na pokyn programátora): sama sa znova nespustí. Domov povie, čo sa
    // zatiaľ nedá upravovať, a kde ju spustiť znova – to isté ako Viac → Skontrolovať server (Migracia::riadokKontroly)
    if (Migracia::stav()['stav'] === 'vratena') {
        $veta = 'Príprava je vrátená.';
        try { $veta = Migracia::riadokKontroly()[1]; } catch (Throwable $e) { Dennik::chyba($e); }
        $upoz[] = Ui::e($veta) . ' Znova ju spustíte vo Viac → Skontrolovať server. <a href="' . Ui::e(Ui::url('kontrola')) . '">Otvoriť</a>';
    }
    $bal = Ulozisko::citajJson(Nastavenie::w('sprava/verzia.json'), []);
    if (isset($bal['revizia']) && $bal['revizia'] < $zive['verzia']['revizia']) {
        $st = Zmena::stavWebu();
        if ($st['rozdielne']) $upoz[] = 'Web bol nahratý zo staršej verzie. Vaše zmeny sú uložené. ' . Ui::tlacidlo('obnovit-web', 'Vrátiť na web moje zmeny', 'druhe', [], 'nastavenia');
    }
    // (nadpis obrazovky je pozdrav s menom účtu: prihlásiť sa môže aj pomocník, nielen majiteľ)
    $pozdrav = '<h1 class="pozdrav">Dobrý deň' . (Pristup::ucet() ? ', ' . Ui::e(Pristup::ucet()) : '') . '.</h1>';
    $h = $upoz ? '<div class="hlaska var upozornenia" role="status"><ul><li>' . implode('</li><li>', $upoz) . '</li></ul></div>' : '';
    // ---- Rýchlo: šesť najčastejších úloh (Zmeniť cenu vedie na Akcie, kým správa nemá hľadanie cien) ----
    $rychlo = [['akcie', [], 'Zmeniť cenu'], ['fotky-pridat', [], 'Pridať fotky'], ['akcia', ['id' => 'nova'], 'Nová akcia'], ['novinka', ['id' => 'nova'], 'Nová novinka'],
               ['hodiny', [], 'Hodiny a sviatky'], ['kontakt', [], 'Telefón a adresa']];
    $h .= '<h2 class="maly">Rýchlo</h2><nav class="rychlo" aria-label="Rýchlo">';
    foreach ($rychlo as [$s, $q, $n]) $h .= '<a class="tl druhe" href="' . Ui::e(Ui::url($s, $q)) . '">' . $n . '</a>';
    $h .= '</nav>';
    // ---- stránky webu (počty ako v zoznamoch: čo je na webe) ----
    $akc = count(array_filter($D['akcie']['akcie'], fn($a) => $a['viditelna']));
    $nov = count(array_filter($D['novinky']['novinky'], fn($n) => $n['viditelna']));
    $kat = count(Nastavenie::konstanty()['nazvy'] ?? []) + 1;   // stránky katalógu a jeho úvodná stránka
    $h .= '<h2 class="maly">Upraviť stránku webu</h2><nav class="cipy stranky-webu" aria-label="Stránky webu">'
        . '<a class="cip" href="' . Ui::e(Ui::url('texty', ['z' => 'd'])) . '#uvod">Úvod</a>'
        . '<a class="cip" href="' . Ui::e(Ui::url('akcie')) . '">Akcie (' . $akc . ')</a>'
        . '<a class="cip" href="' . Ui::e(Ui::url('novinky')) . '">Novinky (' . $nov . ')</a>'
        . '<a class="cip" href="' . Ui::e(Ui::url('katalog', ['z' => 'd'])) . '">Katalóg (' . $kat . ')</a>'
        . '<a class="cip" href="' . Ui::e(Ui::url('dalsie')) . '">Ďalšie stránky</a></nav>';
    // ---- naposledy zmenené: tri posledné zverejnenia, každé sa dá vrátiť jedným ťuknutím (potom Zverejniť) ----
    $moje = array_slice(zmeny_majitela(Zmena::zalohy()), 0, 3);
    if ($moje) {
        $h .= '<h2 class="maly">Naposledy zmenené</h2><ul class="naposledy">';
        foreach ($moje as $m)
            $h .= '<li><span class="kedy">' . Ui::e(date('j. n.', $m['cas'])) . '</span><span class="co">' . Ui::e(zmena_kratko($m)) . '</span>' . ($koncept ? '' : tlacidlo_vratit($m, 'zmeny')) . '</li>';
        $h .= '</ul>';
    }
    $h .= '<p class="pata-domova"><a href="' . Ui::e(Ui::web('index.html')) . '" target="_blank" rel="noopener">Otvoriť web ↗</a><small class="verzia">' . Ui::e(verzia_spravy()) . '</small></p>';
    Ui::stranka('Správa webu', $pozdrav . '<div class="domov">' . $h . '</div>', 'domov', true, [], 'hub');
}

/** Zmeny: čo čaká na zverejnenie (riadky pred → po a stránky, ktoré sa zmenia), čo sa zverejnilo predtým (každé sa dá
 *  vrátiť) a zložené technické záznamy o príprave starých stránok. */
function obrazovka_zmeny(): void
{
    $k = Zmena::koncept();
    $h = '';
    if ($k) {
        $vety = [];
        try { $vety = Rozdiel::vety(Zmena::zive(), $k['data']); } catch (Throwable $e) { Dennik::chyba($e); }
        if (!$vety) $vety = array_values(array_filter($k['popis'] ?? [], 'is_string')) ?: ['Zmena, ktorá sa na stránkach webu neukazuje'];
        $h .= '<h2>Čaká na zverejnenie</h2><ul class="zmeny">' . implode('', array_map(fn($x) => '<li>' . Ui::e($x) . '</li>', $vety)) . '</ul>';
        // stránky, ktoré sa zmenia: z pripraveného náhľadu; keď pripravený nie je, pripraví sa (ako po ťuknutí na Pozrieť a zverejniť)
        $str = Zmena::pripraveneStranky();
        if ($str === null) { try { $str = Zmena::priprav()['zmenene']; } catch (Throwable $e) { Dennik::chyba($e); $str = []; } }
        $html = array_values(array_filter($str, fn($p) => is_string($p) && str_ends_with($p, '.html')));
        if ($html) {
            $DK = Zmena::sKonstantami($k['data']);
            $hlavne = array_values(array_filter($html, fn($p) => !preg_match('#^(katalog/|404\.html)#', $p)));
            $odk = [];
            foreach (array_slice($hlavne ?: $html, 0, 5) as $p) $odk[] = '<a href="' . Ui::e(Ui::url('stranka', ['p' => $p])) . '" target="_blank" rel="noopener">' . Ui::e(Kontrola::nazovStranky($p, $DK)) . ' ↗</a>';
            $zvysok = count($html) - count($odk);
            $h .= '<p class="zmeni-sa">Zmení sa: ' . implode(', ', $odk) . ($zvysok > 0 ? ' a ' . Ui::pocet($zvysok, 'ďalšia %d stránka', 'ďalšie %d stránky', 'ďalších %d stránok') : '') . '.</p>';
        } elseif (Zmena::menaUdaje($k)) $h .= '<p class="zmeni-sa">Stránky webu sa nezmenia. Zmena sa uloží len v správe.</p>';
        $h .= '<div class="par-tl"><a class="tl hlavne" href="' . Ui::e(Ui::url('nahlad')) . '">Pozrieť a zverejniť</a>'
            . Ui::tlacidlo('zahodit', 'Zahodiť', 'nebezpecne', [], 'zmeny', 'Zmeny, ktoré čakajú, sa zahodia. Web ostane, ako je. Pokračovať?') . '</div>';
    } else $h .= '<p class="vela nic-necaka">Nič nečaká na zverejnenie. Všetko je na webe.</p>';
    // ---- zverejnené predtým ----
    $z = Zmena::zalohy();
    $moje = zmeny_majitela($z);
    $h .= '<h2>Zverejnené predtým</h2><p class="pomocka">Každé zverejnenie sa dá vrátiť. Vrátenie najprv ukáže, čo sa zmení, a na web ide až po ťuknutí Zverejniť.'
        . ($k ? ' Vrátiť sa dá až potom, keď zmeny, ktoré čakajú, zverejníte alebo zahodíte.' : '') . '</p><ul class="zoznam zverejnene">';
    if (!$moje) $h .= '<li class="pomocka">Zatiaľ ste nič nezverejnili.</li>';
    foreach (array_slice($moje, 0, 40) as $m) {
        $zm = array_values(array_filter($m['zmeny'] ?? [], 'is_string'));
        $h .= '<li><details class="zaznam"><summary><b>' . Ui::e(Ui::datumCas($m['cas'])) . '</b><span>' . Ui::e(zmena_kratko($m)) . '</span></summary>'
            . ($zm ? '<ul class="zmeny-h">' . implode('', array_map(fn($x) => '<li>' . Ui::e($x) . '</li>', $zm)) . '</ul>' : '')
            . '<small>' . Ui::e(implode(', ', array_filter($m['popis'] ?? [], 'is_string'))) . (($m['ucet'] ?? '') !== '' ? ' · ' . Ui::e($m['ucet']) : '') . '</small></details>'
            . '<div class="posun">' . tlacidlo_vratit($m, 'zmeny') . '</div></li>';
    }
    $h .= '</ul>';
    // ---- technické záznamy: príprava starých stránok po aktualizácii správy (vracia sa hneď, na webe sa nič nemení) ----
    $tech = array_values(array_filter($z, fn($m) => in_array($m['druh'] ?? '', ['migracia', 'migracia-vratenie'], true)));
    $n4 = 0;
    try { $n4 = Migracia::pripravOpravy4(); } catch (Throwable $e) { Dennik::chyba($e); }
    if ($tech || $n4) {
        $h .= '<details class="sekcia technicke" id="technicke"' . (($_GET['otvor'] ?? '') === 'technicke' ? ' open' : '') . '><summary>Technické záznamy (' . count($tech) . ')</summary>'
            . '<p class="pomocka">Príprava starých stránok po aktualizácii správy. Na webe sa pri nej nič nemení. Vracajte ju iba na pokyn programátora: časti webu, ktoré pripravila, sa potom znova nebudú dať upravovať.</p><ul class="zoznam">';
        foreach (array_slice($tech, 0, 40) as $m)
            $h .= '<li><span class="riadok"><b>' . Ui::e(Ui::datumCas($m['cas'])) . '</b><small>' . Ui::e(implode(', ', $m['popis'])) . ' · ' . Ui::e($m['ucet'] ?? '') . '</small>'
                . (!empty($m['zmeny']) ? '<small class="zmeny-h">' . Ui::e(implode(' · ', array_slice($m['zmeny'], 0, 4)) . (count($m['zmeny']) > 4 ? ' · …' : '')) . '</small>' : '') . '</span>'
                . '<div class="posun">' . Ui::tlacidlo('vratit', ($m['druh'] ?? '') === 'migracia-vratenie' ? 'Pripraviť znova' : 'Vrátiť', 'maly', ['id' => $m['id']], 'zmeny',
                    ($m['druh'] ?? '') !== 'migracia' ? '' : ((int)($m['vlna'] ?? 4) <= 4 ? 'Staré novinky sa znova nebudú dať upravovať celé. Na webe sa nič nezmení. Pokračovať?'
                                                                                     : 'Časti webu, ktoré táto príprava pridala do správy, sa znova nebudú dať upravovať. Na webe sa nič nezmení. Pokračovať?')) . '</div></li>';
        $h .= '</ul>';
        // prípravy opravy 4 (vlny od 5): jedno tlačidlo ich vráti všetky, od najnovšej (len na pokyn programátora)
        if ($n4) $h .= '<p class="pomocka">Prípravu starých stránok z poslednej aktualizácie správy vrátite naraz. Robte to iba na pokyn programátora.</p>'
            . Ui::tlacidlo('migracia-vratit-opravu', 'Vrátiť prípravu opravy 4', 'druhe siroke', [], 'zmeny', 'Časti webu, ktoré pridala posledná aktualizácia správy, sa znova nebudú dať upravovať. Na webe sa nič nezmení. Pokračovať?');
        $h .= '</details>';
    }
    Ui::stranka('Zmeny', $h, 'domov', true, [], 'hub');
}

/** Viac: nastavenia, ako stránky ukáže Google, pomoc, čo je nové, kontrola servera, záloha, odhlásenie. */
function obrazovka_viac(): void
{
    $D = Zmena::pracovne();
    $riadok = fn(string $s, array $q, string $n, string $popis, string $kotva = '') => '<li><a class="riadok" href="' . Ui::e(Ui::url($s, $q)) . $kotva . '"><b>' . Ui::e($n) . '</b><small>' . Ui::e($popis) . '</small></a></li>';
    $h = '<ul class="zoznam viac">'
       . $riadok('nastavenia', [], 'Nastavenia', 'Heslo, zapamätané telefóny a počítače, e-mail programátora')
       . (array_filter(Obsah::strankyGoogle($D)) ? $riadok('google', [], 'Ako stránky ukáže Google', 'Názov a popis každej stránky vo vyhľadávaní') : '')
       . (function_exists('obrazovka_vety') ? $riadok('vety', [], 'Vety, ktoré sa opakujú', 'Vety, ktoré sú na viacerých stránkach naraz') : '')
       . $riadok('pomoc', [], 'Pomoc', 'Návod krok za krokom')
       . $riadok('co-je-nove', [], 'Čo je nové v správe', 'Čo pribudlo s poslednou aktualizáciou')
       . $riadok('kontrola', [], 'Skontrolovať server', 'Kontrola servera a verzia správy')
       . $riadok('nastavenia', [], 'Záloha pre programátora', 'Stiahnuť údaje webu, fotky a PDF', '#zaloha')
       . '<li><a class="riadok" href="' . Ui::e(Ui::web('index.html')) . '" target="_blank" rel="noopener"><b>Otvoriť web ↗</b><small>Web v novom okne</small></a></li></ul>'
       . '<p class="pomocka">Prihlásený: ' . Ui::e((string)Pristup::ucet()) . '. Odhlásenie zruší aj zapamätanie tohto zariadenia.</p>'
       . Ui::tlacidlo('odhlasit', 'Odhlásiť', 'druhe siroke')
       . '<p class="pomocka verzia">' . Ui::e(verzia_spravy()) . '</p>';
    Ui::stranka('Viac', $h, 'domov', true, [], 'hub');
}

/** Ďalšie stránky: stránky webu mimo Úvodu, Akcií, Noviniek a Katalógu a čo sa na nich dá zmeniť (každý riadok otvorí
 *  obrazovku, ktorá tú časť mení; späť a „Uložiť a zmeniť ešte niečo“ vedú sem). */
function obrazovka_dalsie(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $T = $D['texty'];
    // úprava (texty, doprava, cenník, kontakt, hodiny) dostane kód odkiaľ: Späť aj „Uložiť a zmeniť ešte niečo“ vedú sem;
    // zoznamy (časté otázky, galéria, časť stránky) majú vlastné úpravy a po uložení ostávajú na sebe
    $riadok = fn(string $s, array $q, string $n, string $popis, string $kotva = '') => '<li><a class="riadok" href="' . Ui::e(Ui::url($s, in_array($s, ['caste', 'galeria', 'cast'], true) ? $q : $q + ['z' => 's'])) . $kotva . '"><b>' . Ui::e($n) . '</b><small>' . Ui::e($popis) . '</small></a></li>';
    $fot = 0;
    foreach ($D['galeria']['albumy'] as $al) $fot += count(array_filter($al['fotky'], fn($x) => $x['viditelna'] ?? true));
    $c = Vykreslenie::cennik_aktualny($D);
    $hod = implode(', ', array_map(fn($r) => $r['kratko'] . ' ' . $r['cas'], Vykreslenie::hodiny_riadky($D)));
    $casti = Obsah::casti($D);
    $hlavy = ObsahStranok::hlavy($D);
    $h = '<p class="vela">Ťuknite na stránku alebo jej časť, ktorú chcete zmeniť.</p>'
       . ($hlavy ? '<h2>Vrch stránok a fotky</h2><ul class="zoznam">' . $riadok('hlava', [], 'Vrch stránok', 'Nadpis, veta pod ním a veľká fotka hore na ' . Ui::pocet(count($hlavy), '%d stránke', '%d stránkach', '%d stránkach'))
           . $riadok('fotky-stranok', [], 'Fotky na stránkach', 'Fotky na Kontakte, v O nás, na Doprave a obrázok vo Vlastnej doprave') . '</ul>' : '')
       . '<h2>Služby, O nás, Doprava</h2><ul class="zoznam">'
       . $riadok('texty', [], 'Služby', 'Veta pod nadpisom a zoznam služieb' . (is_array($T['uvod_sluzby'] ?? null) ? ', karty na úvode, Vlastná doprava' : ''), '#sluzby')
       . $riadok('texty', [], 'O nás', 'Text o firme', '#onas')
       . $riadok('texty', [], 'Doprava', 'Hlavné body o doprave', '#doprava')
       . (is_array($T['doprava_akcie'] ?? null) ? $riadok('doprava', [], 'Doprava pri akciách', 'Podmienky dopravy pri jednotlivých akciách') : '')
       . (array_filter(Obsah::NOVINKY_LEDE, fn($kk) => array_key_exists($kk, $T), ARRAY_FILTER_USE_KEY) ? $riadok('texty', [], 'Novinky – veta pod nadpisom', 'Na úvode a na stránke Novinky', '#novinky') : '')
       . '</ul><h2>Časté otázky</h2><ul class="zoznam">'
       . $riadok('caste', [], 'Časté otázky', Ui::pocet(count($D['caste']['otazky']), '%d otázka', '%d otázky', '%d otázok') . ', odpovedá nimi aj chat na webe')
       . '</ul><h2>Galéria</h2><ul class="zoznam">'
       . $riadok('galeria', [], 'Galéria', Ui::pocet($fot, '%d fotka a obrázok', '%d fotky a obrázky', '%d fotiek a obrázkov') . ' v albumoch')
       . '</ul><h2>Akciový leták, cenník a zľavy</h2><ul class="zoznam">'
       . $riadok('cennik', [], 'Cenník akcií a letáky (PDF)', 'Cenník akcií z ' . $c['datum'] . ', letáky na stránke Akcie')
       . $riadok('cennik', [], 'Zľavy so zákazníckou kartou', 'Percentá a veta o zľavách', '#zlavy')
       . $riadok('galeria', [], 'Letáky a bannery', 'Obrázky na stránke Akciový leták', '#album-letaky');
    foreach ($casti as $id => [$p, $o, $n]) if ($o !== 'kat-obr-571') $h .= $riadok('cast', ['cast' => $id], $n, 'Nadpis, text, PDF a fotky tejto časti');
    $h .= '</ul><h2>Kontakt</h2><ul class="zoznam">'
        . $riadok('kontakt', [], 'Telefón, e-mail a adresa', $D['firma']['mobil'] . ', ' . $D['firma']['email'])
        . $riadok('hodiny', [], 'Otváracie hodiny a sviatky', $hod)
        . '</ul>';
    $schiedel = array_filter($casti, fn($x) => $x[1] === 'kat-obr-571');
    if ($schiedel) {
        $h .= '<h2>Katalóg</h2><ul class="zoznam">';
        foreach ($schiedel as $id => [$p, $o, $n]) $h .= $riadok('cast', ['cast' => $id], $n, 'Leták Schiedel: odstrániť alebo nahradiť obrázok');
        $h .= '</ul>';
    }
    Ui::stranka('Ďalšie stránky', $h, 'domov', true, [], 'hub');
}

/** Kam idú fotky pridané k novinke: novinka s jednou časťou Fotky ich dostane do nej, inak vznikne nová časť Fotky na
 *  konci stránky (novinka, ktorú príprava ešte neprevzala, ich má na konci stránky). Vráti [adresa, veta kam]. */
function kam_fotky_novinky(array $n): array
{
    $id = $n['id'];
    if (!array_key_exists('bloky', $n)) return [Ui::url('fotky-pridat', ['m' => "novinka:$id:fotky", 'z' => 'f']), 'na koniec stránky'];
    $fotky = array_values(array_filter($n['bloky'], fn($b) => ($b['typ'] ?? '') === 'fotky'));
    if (count($fotky) === 1) return [Ui::url('fotky-pridat', ['m' => "blok:$id:" . $fotky[0]['id'], 'z' => 'f']), 'k fotkám na stránke (teraz ' . count($fotky[0]['fotky'] ?? []) . ')'];
    return [Ui::url('blok', ['id' => $id, 'b' => 'nova', 'typ' => 'fotky', 'z' => 'f']), 'nová časť Fotky na konci stránky'];
}

/** Pridať fotky: Kam? (album galérie, akcia, novinka) → výber fotiek z telefónu alebo počítača, aj viac naraz → dve
 *  tlačidlá. Miesto je vždy kľúč zo zoznamu (Miesto); zoznam miest rastie s ďalšími časťami webu. */
function obrazovka_fotky_pridat(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $kluc = $_GET['m'] ?? null;
    if ($kluc !== null) {
        $m = Miesto::najdi($D, $kluc);
        if (!$m || !$m['zoznam'] || !$m['fotky']) Ui::presmeruj('fotky-pridat', [], 'Na toto miesto sa fotky takto pridať nedajú. Vyberte miesto zo zoznamu.', 'chyba');
        $uz = fotky_mriezky($DK, $m);
        $h = '<p class="vela">Kam: <b>' . Ui::e($m['nazov']) . '</b>.' . ($m['stranky'] ? ' Na stránke: ' . foto_stranky($m) . '.' : '') . '</p>'
           . '<form method="post" action="' . Ui::e(Ui::url('fotky-pridat', ['m' => $m['kluc'], 'z' => 'f'])) . '" enctype="multipart/form-data" class="nove-fotky">' . Ui::csrf()
           . '<input type="hidden" name="a" value="fotky-pridat"><input type="hidden" name="miesto" value="' . Ui::e($m['kluc']) . '">'
           . Ui::fotky('foto', $m['kluc'], ['povinne' => true, 'pomoc' => 'Môžete vybrať viac fotiek naraz. Popis fotky je nepovinný, doplníte ho ťuknutím na fotku.'])
           . Ui::ulozit() . '</form>';
        if ($uz) {
            $h .= '<h2>Fotky, ktoré tu už sú (' . count($uz) . ')</h2><ul class="fotky-mriezka' . ($m['druh'] === 'galeria' && in_array($m['album'], Obsah::ALBUMY_GRAFIKY, true) ? ' cele' : '') . '">';
            foreach ($uz as $f) $h .= '<li' . ($f['znak'] !== '' ? ' class="skryta"' : '') . '><a class="nahlad-fotky" href="' . Ui::e(Ui::url('foto', ['m' => $m['kluc'], 'foto' => $f['id']])) . '"><img src="../' . Ui::e($f['src']) . '" alt="' . Ui::e($f['popis'] !== '' ? $f['popis'] : 'Fotka bez popisu') . '" width="104" height="104" loading="lazy"></a></li>';
            $h .= '</ul><p class="pomocka">Ťuknite na fotku: vymeniť, popis, poradie, odstrániť.</p>';
        }
        Ui::stranka('Pridať fotky', $h, 'fotky-pridat', true, [], 'uprava');
    }
    $h = '<p class="vela">Kam chcete fotky pridať? Potom ich vyberiete z telefónu alebo z počítača, aj viac naraz.</p><h2>Galéria</h2><ul class="zoznam kam">';
    foreach ($D['galeria']['albumy'] as $a) {
        $m = Miesto::najdi($D, 'galeria:' . $a['id']);
        if (!$m || $a['id'] === 'na-webe') continue;   // obrázky na stránkach sa len vymieňajú (Galéria)
        $h .= '<li><a class="riadok" href="' . Ui::e(Ui::url('fotky-pridat', ['m' => $m['kluc'], 'z' => 'f'])) . '"><b>' . Ui::e($a['nadpis']) . '</b><small>' . Ui::e(Ui::pocet(count($a['fotky']), '%d fotka', '%d fotky', '%d fotiek') . ' · stránka ' . implode(', ', $m['stranky'])) . '</small></a></li>';
    }
    $h .= '</ul>';
    $akcie = array_values(array_filter($D['akcie']['akcie'], fn($a) => $a['stranka']));
    usort($akcie, fn($x, $y) => (int)$y['viditelna'] <=> (int)$x['viditelna']);   // skryté na koniec, inak poradie zo stránky Akcie
    if ($akcie) {
        $h .= '<details class="sekcia" id="kam-akcia"><summary>Akcie (' . count($akcie) . ')</summary><p class="pomocka">Fotky tovaru na stránke akcie, pod letákom.</p><ul class="zoznam kam">';
        foreach ($akcie as $a) $h .= '<li' . ($a['viditelna'] ? '' : ' class="skryta"') . '><a class="riadok" href="' . Ui::e(Ui::url('fotky-pridat', ['m' => 'akcia:' . $a['id'] . ':fotky', 'z' => 'f'])) . '"><b>' . Ui::e($a['nazov']) . '</b><small>'
            . Ui::e(Ui::pocet(count($a['fotky'] ?? []), '%d fotka tovaru', '%d fotky tovaru', '%d fotiek tovaru')) . ($a['viditelna'] ? '' : ' · skrytá') . '</small></a></li>';
        $h .= '</ul></details>';
    }
    $nov = $D['novinky']['novinky'];
    if ($nov) {
        $h .= '<details class="sekcia" id="kam-novinka"><summary>Novinky (' . count($nov) . ')</summary><p class="pomocka">Fotky na stránke novinky.</p><ul class="zoznam kam">';
        foreach ($nov as $n) { [$u, $kam] = kam_fotky_novinky($n); $h .= '<li' . ($n['viditelna'] ? '' : ' class="skryta"') . '><a class="riadok" href="' . Ui::e($u) . '"><b>' . Ui::e($n['nazov']) . '</b><small>' . Ui::e($kam) . ($n['viditelna'] ? '' : ' · skrytá') . '</small></a></li>'; }
        $h .= '</ul></details>';
    }
    // katalóg: fotky výrobkov (výrobok s jednou fotkou a viac) po stránkach
    $kat = [];
    foreach (Katalog::strom($D) as [$s, $hl]) foreach ($s['bloky'] ?? [] as $b) if (($b['typ'] ?? '') === 'vyrobky')
        foreach ($b['polozky'] as $x) if (is_array($x) && ($x['fotky'] ?? []) && ($m = Miesto::najdi($D, 'kat:' . $s['id'] . ':' . $b['id'] . ':' . $x['id'])) && $m['zoznam'])
            $kat[Bloky::bezTucneho((string)$s['menu'])][] = [$m['kluc'], Bloky::bezTucneho((string)($x['nazov'] ?? 'Výrobok')), count($x['fotky'])];
    if ($kat) {
        $h .= '<details class="sekcia" id="kam-katalog"><summary>Katalóg (' . count($kat) . ' stránok)</summary><p class="pomocka">Fotky výrobku na stránke katalógu. Nový výrobok pridáte v Katalógu.</p>';
        foreach ($kat as $str => $vyr) {
            $h .= '<h3>' . Ui::e($str) . '</h3><ul class="zoznam kam">';
            foreach ($vyr as [$k, $nz, $n]) $h .= '<li><a class="riadok" href="' . Ui::e(Ui::url('fotky-pridat', ['m' => $k, 'z' => 'f'])) . '"><b>' . Ui::e($nz) . '</b><small>' . Ui::e(Ui::pocet($n, '%d fotka', '%d fotky', '%d fotiek')) . '</small></a></li>';
            $h .= '</ul>';
        }
        $h .= '</details>';
    }
    $h .= '<p class="pomocka">Leták akcie, veľkú fotku hore a obrázok na malej karte zmeníte priamo pri akcii alebo novinke.</p>';
    if (ObsahStranok::hlavy($D)) $h .= '<p class="pomocka">Veľkú fotku hore na hlavných stránkach zmeníte vo <a href="' . Ui::e(Ui::url('hlava')) . '">Vrchu stránok</a>, fotky na Kontakte, v O nás a na Doprave vo <a href="' . Ui::e(Ui::url('fotky-stranok')) . '">Fotkách na stránkach</a>.</p>';
    Ui::stranka('Pridať fotky', $h, 'domov', true, [], 'hub');
}

/** Čo je nové v správe: po aktualizácii sa každému účtu ukáže raz (Videl), potom je vo Viac. Vymenúva len to, čo táto
 *  verzia správy naozaj vie; ďalšie časti pribudnú do zoznamu spolu so svojimi obrazovkami. */
/** Prvá veta obrazovky Čo je nové. Keď nad ňou je oznam prípravy starých stránok (prvé prihlásenie po aktualizácii zo
 *  staršej správy), ten povie, čo sa na webe zmenilo (napr. staršie letáky na Akciovom letáku): veta „Na webe sa nič
 *  nezmenilo“ by mu odporovala, preto je len úvodom zoznamu. */
function co_je_nove_uvod(): string
{
    $oznamPripravy = (Ulozisko::citajJson(Nastavenie::d('oznam.json'), [])['druh'] ?? '') === 'migracia';
    return $oznamPripravy ? 'V správe pribudlo:' : 'Správa webu je aktualizovaná. Na webe sa tým nič nezmenilo.';
}

function obrazovka_co_je_nove(): void
{
    Videl::oznac(Pristup::ucet());
    $nove = [
        ['Nový Domov', 'Hore je Rýchlo: zmeniť cenu, pridať fotky, nová akcia, nová novinka, hodiny, telefón a adresa. Pod tým sú stránky webu: Úvod, Akcie, Novinky, Katalóg a Ďalšie stránky.', true],
        ['Hľadať', 'Napíšte cenu alebo slovo (napríklad 9,22 € alebo Ytong) a správa nájde, kde to na webe je.', function_exists('obrazovka_najst')],
        ['Stránky a Upraviť stránku', 'Stránku uvidíte tak, ako je na webe, a ťuknete na časť, ktorú chcete zmeniť.', function_exists('obrazovka_stranky')],
        ['Domov, Zmeny a Viac', 'Na telefóne sú dole, na počítači vľavo. Vo Viac sú Nastavenia, Pomoc a Odhlásiť.', true],
        ['Zmeny a Vrátiť', 'V Zmenách vidíte, čo čaká na zverejnenie a čo ste zverejnili. Každé zverejnenie vrátite jedným ťuknutím, aj hneď zo zelenej hlášky po zverejnení.', true],
        ['Fotky z telefónu aj z počítača', 'Pridať fotky → vyberte kam → vyberte fotky, aj viac naraz. Ťuknutím na fotku ju vymeníte, opíšete, posuniete alebo odstránite.', true],
        ['Nová akcia a nová novinka', 'Nová akcia je na jednej obrazovke (názov, leták a fotky, ceny). Nová novinka má tri kroky.', true],
        ['Vrch stránok a fotky na stránkach', 'Nadpis, veta pod ním a veľká fotka hore na hlavných stránkach. Fotky na Kontakte, v O nás a na Doprave vymeníte za svoje (Domov → Ďalšie stránky).', (bool)ObsahStranok::hlavy(Zmena::pracovne())],
        ['Celý katalóg', 'Každý výrobok, karta značky, text, fotka a PDF na stránkach katalógu sa dá zmeniť, aj nové výrobky a karty značiek. Pás značiek na úvode a vetu pod výrobkami zmeníte tiež (Domov → Katalóg).', Katalog::je(Zmena::pracovne())],
        ['Albumy v Galérii', 'Staré albumy výstav premenujete, doplníte o fotky alebo odstránite. Pribudol Nový album. Obrázky Zavolajte nám, Napíšte nám a hodín na Kontakte vymeníte v Galérii.', !empty(Zmena::pracovne()['galeria']['dalsie_albumy'])],
        ['Dve tlačidlá pri každej úprave', 'Pozrieť a zverejniť ukáže, čo sa zmení, a potom to zverejníte. Uložiť a zmeniť ešte niečo zmenu odloží, aby ste mohli zmeniť aj niečo iné a zverejniť všetko naraz.', true],
    ];
    $h = '<p class="vela">' . Ui::e(co_je_nove_uvod()) . '</p><ul class="nove">';
    foreach ($nove as [$n, $t, $je]) if ($je) $h .= '<li><b>' . Ui::e($n) . '</b><span>' . Ui::e($t) . '</span></li>';
    $h .= '</ul><p class="pomocka">Zmena ide na web stále rovnako: upravíte, pozriete, zverejníte. Túto obrazovku nájdete neskôr vo Viac → Čo je nové v správe.</p>'
        . '<p><a class="tl hlavne siroke" href="' . Ui::e(Ui::url()) . '">Pokračovať na Domov</a></p>'
        . '<p class="pomocka verzia">' . Ui::e(verzia_spravy()) . '</p>';
    Ui::stranka('Čo je nové v správe', $h, 'viac', true, [], 'hub');
}
