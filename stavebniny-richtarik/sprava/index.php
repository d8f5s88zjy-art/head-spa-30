<?php
// Správa webu Stavebniny Richtárik – jediný vstup (všetko ostatné v sprava/ je z webu zakázané: .htaccess, web.config).
// Návštevníci webu túto stránku nikdy nevidia; verejné stránky sú statické súbory bez kódu správy.
const SPRAVA = 1;
// Neúplne nahratý kód (prerušené alebo ešte bežiace nahrávanie cez FTP): staré a nové súbory spolu by zverejnenie mohli
// zapísať na web a potom spadnúť. Súbory kódu sa preto ešte pred načítaním tried porovnajú so zoznamom z balíka
// (jadro/kod.json, odtlačky bez znakov CR – FTP v textovom režime mení konce riadkov). Keď nesedia, správa nič nespustí
// ani nezapíše. V repozitári (vývoj, build.py vedľa) zoznam nie je a nekontroluje sa.
(function (): void {
    $kod = @file_get_contents(__DIR__ . '/jadro/kod.json');
    if ($kod === false && is_file(dirname(__DIR__) . '/build.py')) return;
    $z = is_string($kod) ? json_decode($kod, true) : null;
    $ok = is_array($z['subory'] ?? null) && $z['subory'];
    if ($ok) foreach ($z['subory'] as $f => $h) {
        $s = preg_match('#^(index\.php|(jadro|obrazovky|kostry|sablony)/[A-Za-z0-9_.-]+)$#', (string)$f) ? @file_get_contents(__DIR__ . '/' . $f) : false;
        if ($s === false || !is_string($h) || !hash_equals($h, hash('sha256', str_replace("\r", '', $s)))) { $ok = false; break; }
    }
    // obrazovky sa načítajú všetky (glob nižšie): súbor, ktorý v balíku nie je, tiež znamená iné nahratie
    if ($ok) foreach (glob(__DIR__ . '/obrazovky/*.php') ?: [] as $f) if (!isset($z['subory']['obrazovky/' . basename($f)])) { $ok = false; break; }
    if ($ok) return;
    http_response_code(503);
    header('Retry-After: 60'); header('Cache-Control: no-store'); header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="sk"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">'
       . '<title>Správa webu</title><link rel="stylesheet" href="assets/sprava.css"><main id="obsah"><h1>Správa sa aktualizuje</h1>'
       . '<p class="vela">Správa sa práve aktualizuje alebo sa nenahrala celá. Nahrajte znova celý priečinok sprava (prenos Binárny) a stránku načítajte znova. Web aj vaše údaje sú v poriadku.</p></main>';
    exit;
})();
require __DIR__ . '/jadro/autoload.php';
foreach (glob(__DIR__ . '/obrazovky/*.php') as $f) require $f;

ini_set('display_errors', '0');
ini_set('log_errors', '1');
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Bratislava');

set_exception_handler(function (Throwable $e) {
    Dennik::chyba($e);
    if (!headers_sent()) Ui::chyba(Zmena::vetaPriChybe(), 500);
});

try {
    Nastavenie::init();
    Nastavenie::zabezpecData();
} catch (Throwable $e) {
    Dennik::chyba($e);
    Pristup::hlavicky();
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Správa webu</title><p>Správa webu sa nedá spustiť: priečinok údajov nie je dostupný.</p><p>Server nesmie zapisovať do priečinkov webu. ' . Ui::e(Ui::hosting('zapis')) . ' Potom túto stránku načítajte znova.</p><p>Ak to nepomôže: odfoťte túto stránku a pošlite ju tomu, kto vám web nahrával.</p>';
    exit;
}

// HTTPS je povinné (výnimka len pre lokálny test cez php -S, nikdy podľa IP adresy)
if (!Nastavenie::https() && !Nastavenie::lokalne()) {
    Pristup::hlavicky();
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="sk"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Správa webu</title>'
       . '<link rel="stylesheet" href="assets/sprava.css"><main id="obsah"><h1>Otvorte správu cez zabezpečené pripojenie</h1>'
       . '<p class="vela">Správa webu funguje len cez <b>https://</b>. Ak adresa s https nejde: ' . Ui::e(Ui::hosting('https')) . '</p></main>';
    exit;
}

Pristup::startRelacie();
Zmena::obnovPrerusene();   // prerušený zápis dokončí len vtedy, keď práve nebeží zverejnenie (zámok)

$s = preg_replace('/[^a-z-]/', '', (string)($_GET['s'] ?? ''));
$a = preg_replace('/[^a-z-]/', '', (string)($_POST['a'] ?? ''));
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
// nahrávanie jednej fotky zo sprava.js (index.php?s=fotka-nahrat, úkon fotka-nahrat): každá odpoveď je JSON s vetou pre
// majiteľa, nikdy stránka ani presmerovanie – aj keď požiadavka neprešla (veľkosť, vypršané prihlásenie)
$nahrat = $post && $s === 'fotka-nahrat';
// požiadavka väčšia, než server prijme: PHP ju zahodí celú, chýba teda aj kontrolné pole formulára. Nič sa nevykonalo;
// majiteľ dostane vetu o veľkosti súborov na obrazovke, z ktorej odosielal – nie „Formulár vypršal“, ktorý by skúšal dookola
if ($post && Prostredie::privelkaPoziadavka()) {
    if ($nahrat) odpoved_json(['ok' => false, 'veta' => 'Fotka je väčšia, než server prijme (najviac ' . (int)floor(Subory::maxFotka() / 1048576) . ' MB). Vyberte menšiu fotku.']);
    $q = [];
    foreach (['id' => '/^[a-z0-9-]{1,80}$/', 'cast' => '/^[a-z0-9-]{1,80}$/', 'b' => '/^([a-f0-9]{6}|nova)$/', 'typ' => '/^[a-z]{1,12}$/', 'druh' => '/^karta$/', 'm' => Miesto::KLUC, 'foto' => Miesto::ID_FOTKY, 'krok' => '/^[23]$/', 'otvor' => '/^[a-z]{1,10}$/', 'z' => '/^[a-z]$/', 'kat' => '/^k[0-9]{2,4}$/', 'v' => '/^(v[a-f0-9]{6}|nova)$/', 'zn' => '/^(z[a-f0-9]{6}|nova)$/', 'rodic' => '/^(k[0-9]{2,4}|0)$/'] as $k => $vz) if (is_string($_GET[$k] ?? null) && preg_match($vz, $_GET[$k])) $q[$k] = $_GET[$k];
    Ui::presmeruj($s, $q, Prostredie::vetaPrivelke(), 'chyba');
}
if ($post && !Pristup::overPost()) {
    if ($nahrat) odpoved_json(['ok' => false, 'veta' => 'Prihlásenie vypršalo. Načítajte stránku znova a fotku vyberte ešte raz.'], 403);
    http_response_code(403); Ui::chyba('Formulár vypršal. Otvorte stránku znova a skúste to ešte raz.', 403);
}
if ($nahrat && !Pristup::ucet()) odpoved_json(['ok' => false, 'veta' => 'Nie ste prihlásený. Načítajte stránku znova a prihláste sa.'], 403);

// ---------- bez účtu: len prvé nastavenie ----------
if (!Pristup::maUcet()) {
    if ($post) akcie_prve($a);
    obrazovka_prve();
}

// ---------- neprihlásený ----------
if (!Pristup::ucet()) {
    if ($post) akcie_prihlasenie($a);
    if ($s === 'obnova') obrazovka_obnova();
    obrazovka_prihlasenie();
}

// ---------- prihlásený ----------
if ($post) {
    Zmena::zObrazovky($_POST['_z'] ?? null);   // stav údajov, ktorý ukazovala obrazovka (dve zariadenia naraz)
    switch ($a) {
        case 'odhlasit': Pristup::odhlas(); Ui::presmeruj('', [], 'Boli ste odhlásený.');
        case 'hodiny': akcia_hodiny();
        case 'vynimka-pridat': case 'vynimka-zmazat': akcia_vynimka($a);
        case 'novinka': akcia_novinka();
        case 'novinka-nova': akcia_novinka_nova();
        case 'novinka-krok': akcia_novinka_krok();
        case 'novinka-koniec': akcia_novinka_koniec();
        case 'novinka-skryt': case 'novinka-zobrazit': case 'novinka-vyssie': case 'novinka-nizsie': akcia_novinky_zoznam($a);
        case 'blok-ulozit': case 'blok-pridat': case 'blok-zmazat': case 'blok-vyssie': case 'blok-nizsie': akcia_blok($a);
        case 'novinka-nahradit-cenu': akcia_novinka_nahradit_cenu();
        case 'fotka-nahrat': akcia_fotka_nahrat();
        case 'fotky-pridat': case 'foto-vymenit': case 'foto-popis': case 'foto-posun': case 'foto-zmazat': case 'foto-stred': akcia_foto($a);
        case 'galeria-pridat': case 'galeria-nahradit': case 'galeria-popis': case 'galeria-skryt': case 'galeria-zobrazit': case 'galeria-vyssie': case 'galeria-nizsie': akcia_galeria($a);
        case 'texty': akcia_texty();
        case 'kontakt': akcia_kontakt();
        case 'nahradit-cenu': akcia_nahradit_cenu();
        case 'akcia': akcia_akcia();
        case 'skryt': case 'zobrazit': case 'vyssie': case 'nizsie': akcia_zoznam_akcii($a);
        case 'cennik': case 'letak-pridat': case 'letak-zmazat': akcia_cennik($a);
        case 'nahlad': Ui::presmeruj('nahlad');
        case 'zverejnit': akcia_zverejnit();
        case 'zahodit': if ($e = Zmena::zahodKoncept()) Ui::presmeruj('nahlad', [], $e, 'chyba'); Ui::presmeruj('', [], 'Zmeny, ktoré čakali, sú zahodené.' . (Zmena::nevratene() ? '' : ' Web ostal bez zmeny.'));
        case 'vratit': akcia_vratit();
        case 'heslo': case 'zariadenie-odhlasit': case 'zariadenia-vsetky': case 'obnovit-web': case 'export': case 'email-programatora': akcia_nastavenia($a);
        case 'migracia-znova': akcia_migracia();
        case 'migracia-vratit-opravu': akcia_vratit_opravu();
        case 'otazka': case 'otazka-zmazat': case 'otazka-vyssie': case 'otazka-nizsie': case 'tema': case 'tema-vyssie': case 'tema-nizsie': akcia_caste($a);
        case 'zlavy': akcia_zlavy();
        case 'doprava-akcie': akcia_doprava_akcie();
        case 'katalog-lede': akcia_katalog_lede();
        case 'google': akcia_google();
        case 'cast-letaky': akcia_cast_letaky();
        case 'nahradit-suvis': akcia_nahradit_suvis();
        case 'hlava': akcia_hlava();
        case 'foto-miesto': akcia_foto_miesto();
        case 'album-novy': case 'album-nazov': case 'album-vyssie': case 'album-nizsie': case 'album-zmazat': akcia_album($a);
        case 'kat-hlava': akcia_kat_hlava();
        case 'kat-posun': akcia_kat_posun();
        case 'kat-vyrobok': case 'kat-vyrobok-zmazat': akcia_kat_vyrobok($a);
        case 'kat-znacka': case 'kat-znacka-zmazat': akcia_kat_znacka($a);
        case 'kat-pas': akcia_kat_pas();
        case 'kat-texty': akcia_kat_texty();
        case 'kat-nova': akcia_kat_nova();
        case 'kat-skryt': case 'kat-zobrazit': akcia_kat_viditelnost($a);
        case 'kat-strom-posun': akcia_kat_strom_posun();
        case 'kat-zmazat': akcia_kat_zmazat();
    }
    Ui::chyba('Neznámy úkon.');
}
// príprava starých stránok na úpravy po aktualizácii správy: len prihlásený a len pri otvorení obrazovky (nie pri
// odoslaní formulára), aby bola vždy pod účtom a neprekážala zmenám, ktoré čakajú (Migracia::automaticky). Web so staršou
// správou prejde viac vĺn prípravy: kým ďalšie čakajú, namiesto obrazovky ide malá stránka „Pripravujem správu“, ktorá sa
// o sekundu načíta znova sama (GET, bez JS) a pripraví ďalšiu vlnu
$priprava = Migracia::automaticky();
if ($priprava['pokracuje']) obrazovka_pripravujem($priprava['krok'], $priprava['z']);
// „Čo je nové v správe“: po aktualizácii sa každému účtu ukáže raz – na Domove alebo hneď po obrazovke Pripravujem
// (Videl; účet založený až v tejto správe ju nevidí). Ostatné obrazovky (odkazy, záložky) sa otvoria, ako majiteľ chcel.
if (($s === '' || !empty($_SESSION['po_priprave'])) && Videl::trebaCoJeNove(Pristup::ucet())) { unset($_SESSION['po_priprave']); obrazovka_co_je_nove(); }
unset($_SESSION['po_priprave']);
switch ($s) {
    case 'hodiny': obrazovka_hodiny();
    case 'novinky': obrazovka_novinky();
    case 'novinka': obrazovka_novinka();
    case 'novinka-koniec': obrazovka_novinka_koniec();
    case 'blok': obrazovka_blok();
    case 'galeria': obrazovka_galeria();
    case 'foto': obrazovka_foto();
    case 'texty': obrazovka_texty();
    case 'kontakt': obrazovka_kontakt();
    case 'akcie': obrazovka_akcie();
    case 'akcia': obrazovka_akcia();
    case 'cennik': obrazovka_cennik();
    case 'nahlad': obrazovka_nahlad();
    case 'stranka': obrazovka_stranka();
    case 'historia': obrazovka_historia();   // stará adresa: Zmeny
    case 'zmeny': obrazovka_zmeny();
    case 'viac': obrazovka_viac();
    case 'dalsie': obrazovka_dalsie();
    case 'fotky-pridat': obrazovka_fotky_pridat();
    case 'co-je-nove': obrazovka_co_je_nove();
    case 'nastavenia': obrazovka_nastavenia();
    case 'kontrola': obrazovka_kontrola();
    case 'pomoc': obrazovka_pomoc();
    case 'caste': obrazovka_caste();
    case 'otazka': obrazovka_otazka();
    case 'doprava': obrazovka_doprava();
    case 'katalog': case 'katalog-vety': Katalog::je(Zmena::pracovne()) ? obrazovka_kat_strom() : obrazovka_katalog();   // pred vlnou 6 Vety v katalógu
    case 'kat': obrazovka_kat();
    case 'kat-vyrobok': obrazovka_kat_vyrobok();
    case 'kat-znacka': obrazovka_kat_znacka();
    case 'kat-pas': obrazovka_kat_pas();
    case 'kat-texty': obrazovka_kat_texty();
    case 'kat-nova': obrazovka_kat_nova();
    case 'google': obrazovka_google();
    case 'casti': obrazovka_casti();
    case 'cast': obrazovka_cast();
    case 'hlava': obrazovka_hlava();
    case 'fotky-stranok': obrazovka_fotky_stranok();
    case 'album': obrazovka_album();
    default: obrazovka_domov();
}
