<?php
// Jednotkové testy kľúčových funkcií správy (čistenie vstupov, šablóny, nahrávanie fotiek a PDF, zámky, zálohy,
// prerušený zápis, kódy a heslá). Spúšťa sa na KÓPII webu, nikdy nie na hostingu:
//   php sprava/testy/jednotky.php <koreň kópie webu> <priečinok so vstupnými súbormi>
// Priečinok údajov si správa vytvorí vedľa kópie (<rodič>/sprava-data). Vstupy: letak.jpg (4000 × 3000, EXIF orientácia 6
// a GPS), letak.pdf, zly.pdf (JavaScript), shell.jpg (PHP), polyglot.jpg, obr.svg, mala.png, bomba.png (12001 px).
// Skúšobné PDF (binárne prúdy, objektové prúdy, dodatky), priehľadné obrázky a súbor HEIC si testy vyrábajú samy.
const SPRAVA = 1;
const SPRAVA_TEST = 1;
// realpath('') vracia aktuálny priečinok – bez argumentov by testy bežali na repozitári, preto prázdne nepustiť
$WEB = ($argv[1] ?? '') !== '' ? realpath($argv[1]) : false; if (!$WEB) exit("Zadajte koreň kópie webu (nie repozitár).\n");
$VST = ($argv[2] ?? '') !== '' ? realpath($argv[2]) : false; if (!$VST) exit("Zadajte priečinok so vstupmi.\n");
if (is_dir("$WEB/nastroje") || is_file("$WEB/build.py")) exit("Toto je repozitár, nie kópia balíka. Testy spúšťajte na kópii (README, časť Správa webu).\n");
if (!is_file("$WEB/sprava/kostry/akcia.html")) exit("Toto nie je kópia webu so správou.\n");
require "$WEB/sprava/jadro/autoload.php";
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Bratislava');
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['SCRIPT_NAME'] = '/sprava/index.php';
$ok = 0; $zle = 0;
function t(string $nazov, bool $podmienka, string $detail = ''): void
{
    global $ok, $zle;
    if ($podmienka) { $ok++; echo "  ok   $nazov\n"; } else { $zle++; echo "  ZLE  $nazov $detail\n"; }
}
function nahraj(string $subor, string $typ = 'image/jpeg'): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'nahr');
    copy($subor, $tmp);
    return ['name' => basename($subor), 'type' => $typ, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)];
}

// časti testov do opravy 3 skúšajú prípravu starých stránok s vlnou 4 (správa, ktorá pozná len ju); vlnu 5 a ďalšie
// skúšajú časti „Oprava 4, základy“ a „Oprava 4, etapa 3“ (Migracia::$poVlnu nastavujú samy)
Migracia::$poVlnu = 4;
// izolované prostredie: vlastný priečinok údajov vedľa kópie webu
Nastavenie::init();
Nastavenie::zabezpecData();
echo "Údaje: " . Nastavenie::d() . "\n";
t('priečinok údajov je mimo koreňa webu', !str_starts_with(Nastavenie::d(), Nastavenie::w() . '/'));
t('ochranné súbory priečinka údajov', is_file(Nastavenie::d('.htaccess')) && is_file(Nastavenie::d('web.config')));

echo "Vstupy a čistenie\n";
t('text: riadiace znaky a medzery', Kontrola::text("  A\x00b\tc \u{200B}d  ") === 'A b c d');
t('text: neplatné UTF-8 → prázdne', Kontrola::text("\xC3\x28") === '');
t('text: dĺžka', mb_strlen(Kontrola::text(str_repeat('ž', 500), 50)) === 50);
t('chybaTextu: znaky < > { } odmietnuté', Kontrola::chybaTextu('<script>', 'X', 1, 50) !== null && Kontrola::chybaTextu('{{x}}', 'X', 1, 50) !== null);
t('chybaTextu: bežný text prejde', Kontrola::chybaTextu('Cement 325 R za 4,42 € – 25 kg', 'X', 3, 50) === null);
t('slug: diakritika', Kontrola::slug('Okná a schody Fakro – zľava 20 %') === 'okna-a-schody-fakro-zlava-20');
t('slug: prázdny', Kontrola::slug('!!!') === 'akcia');
t('cena: 4.42 → 4,42 €', Ulohy::normalizujCenu('4.42') === '4,42 €');
t('cena: 4,42 €/vrece ostáva', Ulohy::normalizujCenu('4,42 €/vrece') === '4,42 €/vrece');
t('cena: 40,10 €/vedro + pigmentácia ostáva', Ulohy::normalizujCenu('40,10 €/vedro + pigmentácia') === '40,10 €/vedro + pigmentácia');
t('cena: na dopyt', Ulohy::normalizujCenu('na dopyt') === 'na dopyt');
t('cena: nezmysel odmietnutý', Ulohy::normalizujCenu('4,42 €<script>') === null && Ulohy::normalizujCenu('12abc') === null);
$D = Zmena::zive();
$ceny = [];
foreach ($D['akcie']['akcie'] as $a) foreach ($a['ceny'] as $tb) foreach ($tb['riadky'] as $r) $ceny[] = $r[1];
t('všetkých ' . count($ceny) . ' cien z dát prejde normalizáciou bez zmeny', count(array_filter($ceny, fn($c) => Ulohy::normalizujCenu($c) !== $c)) === 0,
  implode(', ', array_slice(array_filter($ceny, fn($c) => Ulohy::normalizujCenu($c) !== $c), 0, 5)));
t('dátum: 2026-11-13 → 13. 11. 2026', Kontrola::datum('2026-11-13') === '13. 11. 2026' && Kontrola::datum('2026-02-30') === null);

echo "Šablóny a escapovanie\n";
t('šablóna escapuje ako Python', Sablona::vyplnit('{{x}}', ['x' => "<a href=\"x\">'&"]) === '&lt;a href=&quot;x&quot;&gt;&#x27;&amp;');
t('text z dát sa nevyhodnocuje ako šablóna', Sablona::vyplnit('{{x}}', ['x' => '{{y}}']) === '{{y}}');
t('falošná značka oblasti v texte sa escapuje', !str_contains(Sablona::vyplnit('{{x}}', ['x' => '<!--/s:meta--><script>']), '<!--'));
$X = $D; $X['akcie']['akcie'][1]['karta'] = 'Test <!--/s:akcia-telo--><script>alert(1)</script> "x" ]]> */';
$h = Vykreslenie::vykresli('akcia-telo', $X['akcie']['akcie'][1]['stranka'], Zmena::sKonstantami($X));
$h2 = Vykreslenie::vykresli('hlavicka', $X['akcie']['akcie'][1]['stranka'], Zmena::sKonstantami($X));
t('XSS v texte akcie je v hlavičke escapovaný', !str_contains($h2, '<script>') && str_contains($h2, '&lt;script&gt;') && !str_contains($h2, '<!--/s:'));

// šablóna nahratá cez FTP v textovom režime (konce riadkov CRLF) dá ten istý výstup ako s LF, bez znaku CR
$sabl = sys_get_temp_dir() . '/rs-sablony-' . bin2hex(random_bytes(4)); mkdir($sabl);
file_put_contents("$sabl/skuska-crlf.html", "<p>{{x}}</p>\r\n{{#y}}<b>{{.}}</b>\r\n{{/y}}<i>koniec</i>\r\n");
file_put_contents("$sabl/skuska-lf.html", "<p>{{x}}</p>\n{{#y}}<b>{{.}}</b>\n{{/y}}<i>koniec</i>\n");
$koren0 = Sablona::$koren; Sablona::$koren = $sabl;
$vc = Sablona::sablona('skuska-crlf', ['x' => 'a', 'y' => ['1', '2']]); $vl = Sablona::sablona('skuska-lf', ['x' => 'a', 'y' => ['1', '2']]);
Sablona::$koren = $koren0; unlink("$sabl/skuska-crlf.html"); unlink("$sabl/skuska-lf.html"); rmdir($sabl);
t('šablóna s koncami riadkov CRLF dá to isté ako s LF (bez znaku CR)', $vc === $vl && $vl === "<p>a</p>\n<b>1</b>\n<b>2</b>\n<i>koniec</i>", json_encode($vc));
// náhľad stránky: odtlačok vloženého skriptu pre CSP sa ráta z textu, aký vidí prehliadač (CRLF aj CR číta ako LF)
$sk = "<script>\r\nvar a = 1;\r\nvar b = 2;\r\n</script>";
$uv = file_get_contents("$WEB/index.html"); $uvLf = str_replace("\r", '', $uv); $uvCrlf = str_replace("\n", "\r\n", $uvLf);
t('náhľad: odtlačok vloženého skriptu sa ráta z textu s LF, ako ho ráta prehliadač', method_exists('Ui', 'odtlackySkriptov')
  && Ui::odtlackySkriptov("<html><head>$sk</head></html>") === ["'sha256-" . base64_encode(hash('sha256', "\nvar a = 1;\nvar b = 2;\n", true)) . "'"]
  && count(Ui::odtlackySkriptov($uvLf)) >= 1 && Ui::odtlackySkriptov($uvCrlf) === Ui::odtlackySkriptov($uvLf));
// manifest správy aj pod menom, ktoré podá každý server (IIS nemá typ pre príponu .webmanifest), a platné súbory web.config
$mj = json_decode((string)@file_get_contents("$WEB/sprava/assets/manifest.json"), true);
t('manifest správy je aj ako assets/manifest.json (rovnaký obsah ako .webmanifest) a stránky správy naň odkazujú', is_array($mj) && $mj === json_decode(file_get_contents("$WEB/sprava/assets/manifest.webmanifest"), true)
  && ($mj['display'] ?? '') === 'standalone' && str_contains(file_get_contents("$WEB/sprava/jadro/Ui.php"), 'href="assets/manifest.json"'));
$zleXml = [];
foreach (['sprava/web.config', 'img/s/web.config', 'pdf/s/web.config'] as $c) { $dx = new DOMDocument(); if (!@$dx->loadXML((string)@file_get_contents("$WEB/$c"))) $zleXml[] = $c; }
t('súbory web.config v balíku sú platné XML', !$zleXml, implode(', ', $zleXml));

echo "Otváracie hodiny\n";
$post = ['den' => []];
foreach ([1, 2, 3, 4, 5] as $d) $post['den'][$d] = ['otvorene' => 1, 'od' => '07:00', 'do' => '16:00'];
$post['den'][6] = ['otvorene' => 1, 'od' => '07:00', 'do' => '11:00'];
[$H, $e] = Ulohy::hodiny($D, $post);
t('hodiny: dve skupiny Po–Pi a So', $e === null && count($H['firma']['hodiny']) === 2 && $H['firma']['hodiny'][0]['dni'] === [1, 2, 3, 4, 5]);
t('hodiny: veta', Vykreslenie::hodiny_veta($H) === 'pondelok – piatok 7:00 – 16:00, sobota 7:00 – 11:00');
$post['den'][3] = ['otvorene' => 1, 'od' => '08:00', 'do' => '16:00'];
[$H, $e] = Ulohy::hodiny($D, $post);
t('hodiny: rôzny čas v stredu rozdelí skupiny', $e === null && count($H['firma']['hodiny']) === 4, (string)$e);
t('hodiny: dlhý popis Kontaktu prejde na kratšiu vetu bez hodín', $e === null && !str_contains(Vykreslenie::kontakt_popis($H), 'Otvorené'));
[$H, $e] = Ulohy::hodiny($D, ['den' => [1 => ['otvorene' => 1, 'od' => '16:00', 'do' => '07:00']]]);
t('hodiny: zatvorenie pred otvorením odmietnuté', $e !== null);
[$H, $e] = Ulohy::hodiny($D, ['den' => []]);
t('hodiny: aspoň jeden deň', $e !== null);
[$H, $e] = Ulohy::hodiny($D, ['den' => [1 => ['otvorene' => 1, 'od' => '7:00<b>', 'do' => '16:00']]]);
t('hodiny: zlý čas odmietnutý', $e !== null);

echo "Fotky\n";
$f = Subory::fotka(nahraj("$VST/letak.jpg"), 'Skúšobný leták');
t('fotka 4000 × 3000 s EXIF prijatá', is_array($f), is_string($f) ? $f : '');
if (is_array($f)) {
    t('šírky sady 600 a 1200 (nikdy väčšie ako originál)', array_column($f['sirky'], 0) === [600, 1200]);
    $info = getimagesize(Nastavenie::w($f['src']));
    t('otočená podľa EXIF (na výšku)', $info[1] > $info[0], "{$info[0]}×{$info[1]}");
    t('výstup je WebP', $info['mime'] === 'image/webp');
    $obsah = file_get_contents(Nastavenie::w($f['src']));
    t('bez EXIF a GPS', !str_contains($obsah, 'Exif') && !str_contains($obsah, 'GPS'));
    t('meno vyrobil server', (bool)preg_match('#^img/s/\d{4}/\d{2}/skusobny-letak-[0-9a-f]{8}-1200\.webp$#', $f['src']));
}
$f = Subory::fotka(nahraj("$VST/mala.png", 'image/png'), 'malá');
t('malá fotka 300 px: jedna šírka = originál', is_array($f) && array_column($f['sirky'], 0) === [300]);
foreach (['shell.jpg' => 'PHP premenované na .jpg', 'obr.svg' => 'SVG', 'letak.pdf' => 'PDF ako fotka', 'bomba.png' => 'príliš veľa bodov'] as $s => $n) {
    $r = Subory::fotka(nahraj("$VST/$s"), 'test');
    t("fotka: $n odmietnutá", is_string($r), is_array($r) ? 'prijaté' : '');
}
$r = Subory::fotka(nahraj("$VST/polyglot.jpg"), 'test');
t('polyglot JPEG+PHP: prekódovaný, PHP kód zmizne', is_string($r) || !str_contains(file_get_contents(Nastavenie::w($r['src'])), '<?php'));
t('v img/s nevznikol žiadny .php', !array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Nastavenie::w('img/s'), FilesystemIterator::SKIP_DOTS))), fn($x) => preg_match('/\.(php|phtml|phar)$/i', $x->getFilename())));

echo "PDF\n";
$p = Subory::pdf(nahraj("$VST/letak.pdf", 'application/pdf'), 'Leták test');
t('platné PDF prijaté', is_array($p) && preg_match('#^pdf/s/\d{4}/\d{2}/letak-test-[0-9a-f]{8}\.pdf$#', $p['subor']), is_string($p) ? $p : '');
t('PDF s JavaScriptom odmietnuté', is_string(Subory::pdf(nahraj("$VST/zly.pdf", 'application/pdf'), 'x')));
t('fotka ako PDF odmietnutá', is_string(Subory::pdf(nahraj("$VST/letak.jpg", 'application/pdf'), 'x')));
$prazdne = ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0];
t('chýbajúci súbor', Subory::pdf($prazdne, 'x') === 'Nevybrali ste súbor.');

echo "Zámky\n";
$z1 = Ulozisko::zamok(Nastavenie::d('test.zamok'));
$z2 = Ulozisko::zamok(Nastavenie::d('test.zamok'));
t('druhý zámok sa nedá získať', $z1 !== null && $z2 === null);
Ulozisko::odomkni($z1);
$z3 = Ulozisko::zamok(Nastavenie::d('test.zamok'));
t('po odomknutí sa dá', $z3 !== null);
Ulozisko::odomkni($z3);

echo "Konce riadkov: web nahratý cez FTP v textovom režime má CRLF\n";
$_SESSION = ['ucet' => 'Test'];
if (Zmena::koncept()) Zmena::zahodKoncept();
$naCrlf = fn(string $x) => str_replace("\n", "\r\n", str_replace("\r", '', $x));
$zleKonce = fn(string $x) => (bool)preg_match('/(?<!\r)\n|\r(?!\n)/', $x);   // riadok s LF bez CR alebo osamelý CR
$povodne = [];
foreach (['akcie/index.html', 'akcie/cement-325-r.html', 'kontakt.html', 'sluzby.html', 'letak.html', 'sitemap.xml'] as $p) { $povodne[$p] = file_get_contents("$WEB/$p"); file_put_contents("$WEB/$p", $naCrlf($povodne[$p])); }
$st = Zmena::stavWebu();
t('CRLF: stránky s koncami riadkov CRLF zodpovedajú údajom (žiadna rozdielna stránka)', !$st['rozdielne'] && !$st['chybajuce'], implode(', ', array_slice($st['rozdielne'], 0, 5)));
$DK = Zmena::sKonstantami(Zmena::zive());
$sCr = preg_replace('#(<!--/s:[a-z0-9-]+-->)#', "\r$1", $naCrlf($povodne['kontakt.html']));   // osamelý CR pred koncom každej oblasti
file_put_contents("$WEB/kontakt.html", $sCr);
t('CRLF: osamelý CR pred koncom oblasti nie je rozdiel a stránka sa neprepíše', substr_count($sCr, "\r<!--/s:") > 5 && !Zmena::stavWebu()['rozdielne'] && Vykreslenie::prepis($sCr, 'kontakt.html', $DK) === $sCr);
// zmena oblasti s osamelým CR na konci (hodiny: hodiny-kontakt, meta, ld-firma) a jej vrátenie: stránka do bajtu ako
// predtým – inak by po zmene a Vrátiť na webe so staršou správou 7c2e3cd6 nešlo vrátiť prípravu pred nimi (revízia A)
$XK = $DK; $XK['firma']['hodiny'][1]['do'] = '12:45';
$sCrZm = Vykreslenie::prepis($sCr, 'kontakt.html', $XK);
t('CRLF: zmenená oblasť si osamelý CR na konci nechá; zmena a jej vrátenie dajú stránku do bajtu ako predtým', $sCrZm !== $sCr && str_contains($sCrZm, '12:45')
  && substr_count($sCrZm, "\r<!--/s:") === substr_count($sCr, "\r<!--/s:") && Vykreslenie::prepis($sCrZm, 'kontakt.html', $DK) === $sCr);
file_put_contents("$WEB/kontakt.html", $naCrlf($povodne['kontakt.html']));
// zmiešané konce riadkov v jednej stránke: stránka s CRLF, v ktorej majú oblasti LF, aj stránka s LF, v ktorej majú oblasti CRLF
$obl = fn(string $x, callable $f) => preg_replace_callback(Vykreslenie::ZNACKA, fn($m) => Vykreslenie::oblast($m[1], $f($m[2])), $x);
$zm1 = $obl($naCrlf($povodne['akcie/index.html']), fn($o) => str_replace("\r", '', $o)); $zm2 = $obl(str_replace("\r", '', $povodne['akcie/index.html']), $naCrlf);
t('CRLF: stránka so zmiešanými koncami riadkov (oblasti inak než zvyšok stránky) sa neprepíše', $zm1 !== $zm2 && substr_count($zm2, "\r\n") > 3 && Vykreslenie::prepis($zm1, 'akcie/index.html', $DK) === $zm1 && Vykreslenie::prepis($zm2, 'akcie/index.html', $DK) === $zm2);
// zmenená viacriadková oblasť (meta) v stránke s CRLF: nový obsah, konce riadkov stránky, všetko ostatné do bajtu rovnaké
$ia = Ulohy::index($DK, 'cement-325-r'); $XK = $DK;
$XK['akcie']['akcie'][$ia]['seo']['popis'] = 'Skúšobný popis akcie na cement pre vyhľadávač, ktorý overuje konce riadkov v zmenenej oblasti stránky akcie.';
$aLf = str_replace("\r", '', $povodne['akcie/cement-325-r.html']); $aCrlf = $naCrlf($aLf);
$nLf = Vykreslenie::prepis($aLf, 'akcie/cement-325-r.html', $XK); $nCrlf = Vykreslenie::prepis($aCrlf, 'akcie/cement-325-r.html', $XK);
$bezMeta = fn(string $x) => preg_replace('#<!--s:meta-->.*?<!--/s:meta-->#s', '', $x);
t('CRLF: zmenená oblasť dostane konce riadkov stránky, ostatné bajty stránky ostanú', $nLf !== $aLf && !str_contains($nLf, "\r") && $nCrlf === $naCrlf($nLf) && !$zleKonce($nCrlf) && $bezMeta($nCrlf) === $bezMeta($aCrlf)
  && Vykreslenie::prepis($aCrlf, 'akcie/cement-325-r.html', $DK) === $aCrlf && Vykreslenie::prepis($aLf, 'akcie/cement-325-r.html', $DK) === $aLf);
// malá zmena (jedna veta v Službách) prepíše len svoju stránku; v mape webu sa zmení len jej dátum
$X = Zmena::zive(); $X['texty']['sluzby_uvod'] = 'Skúšobná veta pod nadpisom Služieb: poradíme, spočítame spotrebu a tovar dovezieme.';
Zmena::ulozKoncept($X, 'Test koncov riadkov');
$r = Zmena::priprav();
$html = array_values(array_filter($r['zmenene'], fn($p) => str_ends_with($p, '.html')));
t('CRLF: zmena jednej vety prepíše jednu stránku, nie všetky stránky s CRLF', !$r['chyby'] && $html === ['sluzby.html'], implode(' | ', $r['chyby']) . ' stránok ' . count($html));
$nova = (string)Zmena::stagingSubor('sluzby.html'); $stara = file_get_contents("$WEB/sluzby.html");
$bezLede = fn(string $x) => preg_replace('#<!--s:(sluzby-lede|hlava-stranky)-->.*?<!--/s:\1-->#s', '', $x);   // veta je vo vrchu stránky (vlna 5) alebo vo svojej oblasti
t('CRLF: v prepísanej stránke sa zmenila len jej oblasť, konce riadkov ostali', str_contains($nova, 'Skúšobná veta pod nadpisom Služieb') && $bezLede($nova) === $bezLede($stara) && !$zleKonce($nova));
$sm = (string)Zmena::stagingSubor('sitemap.xml'); $sm0 = file_get_contents("$WEB/sitemap.xml");
$ine = array_diff_assoc(explode("\n", $sm), explode("\n", $sm0));
t('CRLF: v mape webu sa zmenil najviac dátum zmenenej stránky a konce riadkov ostali', ($sm === '' || (!$zleKonce($sm) && substr_count($sm, "\n") === substr_count($sm0, "\n") && count($ine) === 1 && str_contains(implode('', $ine), 'sluzby.html'))), count($ine) . ' riadkov');
Zmena::zahodKoncept();
// „Vrátiť na web moje zmeny“ (web znova z uložených údajov) na webe s CRLF nič neprepíše
Zmena::ulozKoncept(Zmena::zive(), 'Obnovenie webu podľa uložených údajov');
$r = Zmena::priprav();
t('CRLF: obnovenie webu z uložených údajov nič neprepíše', $r['zmenene'] === [] && $r['nove'] === [], count($r['zmenene']) . ' súborov');
Zmena::zahodKoncept();
// záloha pre programátora: odtlačky nezávisia od koncov riadkov, skutočný rozdiel v obsahu áno
[, $o1] = Export::subory();
file_put_contents("$WEB/kontakt.html", str_replace("\r", '', $povodne['kontakt.html'])); file_put_contents("$WEB/sitemap.xml", str_replace("\r", '', $povodne['sitemap.xml']));
[, $o2] = Export::subory();
file_put_contents("$WEB/kontakt.html", $sCr);
[, $o3] = Export::subory();
file_put_contents("$WEB/kontakt.html", str_replace('</title>', ' x</title>', $naCrlf($povodne['kontakt.html'])));
[, $o4] = Export::subory();
t('export: odtlačky súborov nezávisia od koncov riadkov (CRLF, LF, osamelý CR)', $o1 === $o2 && $o1 === $o3 && $o1['kontakt.html'] === hash('sha256', str_replace("\r", '', $povodne['kontakt.html'])) && isset($o1['sitemap.xml'], $o1['assets/index.json']));
t('export: skutočný rozdiel v obsahu odtlačok zmení', $o4['kontakt.html'] !== $o1['kontakt.html'] && array_diff_assoc($o4, $o1) === ['kontakt.html' => $o4['kontakt.html']]);
foreach ($povodne as $p => $x) file_put_contents("$WEB/$p", $x);
t('CRLF: po skúškach je web ako pred nimi a zodpovedá údajom', !Zmena::stavWebu()['rozdielne'] && hash_file('sha256', "$WEB/kontakt.html") === hash('sha256', $povodne['kontakt.html']));

echo "Zverejnenie, zálohy, prerušený zápis\n";
$_SESSION = ['ucet' => 'Test'];
if (Zmena::koncept()) Zmena::zahodKoncept();
$pred = hash_file('sha256', Nastavenie::w('kontakt.html'));
$D = Zmena::zive();
[$H, $e] = Ulohy::hodiny($D, ['den' => [1 => ['otvorene' => 1, 'od' => '07:00', 'do' => '15:00'], 2 => ['otvorene' => 1, 'od' => '07:00', 'do' => '15:00'], 3 => ['otvorene' => 1, 'od' => '07:00', 'do' => '15:00'], 4 => ['otvorene' => 1, 'od' => '07:00', 'do' => '15:00'], 5 => ['otvorene' => 1, 'od' => '07:00', 'do' => '15:00']]]);
t('koncept uložený', Zmena::ulozKoncept($H, 'Test hodín') === null && hash_file('sha256', Nastavenie::w('kontakt.html')) === $pred);
$r = Zmena::priprav();
t('náhľad bez chýb a zmení stránky', !$r['chyby'] && count($r['zmenene']) > 70, implode(' | ', $r['chyby']));
// zlyhanie premenovania pri 40. súbore → web ostane ako pred zmenou
$odtlacky = [];
foreach ($r['zmenene'] as $p) $odtlacky[$p] = is_file(Nastavenie::w($p)) ? hash_file('sha256', Nastavenie::w($p)) : null;
Ulozisko::$zlyhajPri = 40;
$e = Zmena::zverejni();
Ulozisko::$zlyhajPri = 0;
$rovnake = count(array_filter(array_keys($odtlacky), fn($p) => (is_file(Nastavenie::w($p)) ? hash_file('sha256', Nastavenie::w($p)) : null) === $odtlacky[$p]));
t('zlyhanie pri 40. súbore: chybová veta', is_string($e) && str_contains($e, 'Web ostal bez zmeny'), (string)$e);
t('zlyhanie pri 40. súbore: všetkých ' . count($odtlacky) . ' súborov ako pred zmenou', $rovnake === count($odtlacky), "$rovnake");
t('žiadne dočasné súbory nezostali', !glob(Nastavenie::w('*.tmp-*')) && !glob(Nastavenie::w('akcie/*.tmp-*')) && !is_file(Nastavenie::d('zurnal.json')));
// zmena zvonka medzi náhľadom a zverejnením
Zmena::priprav();
file_put_contents(Nastavenie::w('kontakt.html'), file_get_contents(Nastavenie::w('kontakt.html')) . ' ');
$e = Zmena::zverejni();
t('zmena zvonka medzi náhľadom a zverejnením odmietnutá', is_string($e) && str_contains($e, 'Medzitým sa web zmenil'), (string)$e);
file_put_contents(Nastavenie::w('kontakt.html'), substr(file_get_contents(Nastavenie::w('kontakt.html')), 0, -1));
// dve zverejnenia naraz
Zmena::priprav();
$drz = Ulozisko::zamok(Nastavenie::d('zverejnenie.zamok'));
$e = Zmena::zverejni();
Ulozisko::odomkni($drz);
t('druhé zverejnenie naraz odmietnuté', is_string($e) && str_contains($e, 'Práve sa ukladá'), (string)$e);
// riadne zverejnenie
$e = Zmena::zverejni();
t('zverejnenie prešlo', $e === null, (string)$e);
t('Kontakt má nové hodiny', str_contains(file_get_contents(Nastavenie::w('kontakt.html')), '7:00 – 15:00'));
$zal = Zmena::zalohy();
t('záloha so súbormi a údajmi', $zal && count($zal[0]['subory']) > 70 && is_dir(Nastavenie::d('zalohy/' . $zal[0]['id'] . '/subory')));
// prerušenie medzi premenovaniami: denník s cieľmi → pri ďalšej požiadavke návrat zo zálohy
$po = hash_file('sha256', Nastavenie::w('kontakt.html'));
$id = $zal[0]['id'];
copy(Nastavenie::w('kontakt.html'), Nastavenie::w('kontakt.html') . '.kopia');
file_put_contents(Nastavenie::w('kontakt.html'), 'POLOVICA ZÁPISU');
Ulozisko::zapisJson(Nastavenie::d('zurnal.json'), ['zaloha' => $id, 'ciele' => ['w:kontakt.html' => ['ciel' => Nastavenie::w('kontakt.html'), 'tmp' => Nastavenie::w('kontakt.html') . '.tmp-x']]]);
Zmena::dokonciPrerusene();
t('prerušený zápis: súbor vrátený zo zálohy (stav pred zmenou)', hash_file('sha256', Nastavenie::w('kontakt.html')) === $pred);
rename(Nastavenie::w('kontakt.html') . '.kopia', Nastavenie::w('kontakt.html'));
// Vrátiť späť
t('vrátenie vytvorí koncept', Zmena::vratit($id) === null && Zmena::koncept() !== null);
$r = Zmena::priprav();
t('vrátenie: náhľad bez chýb', !$r['chyby'], implode(' | ', $r['chyby']));
t('vrátenie zverejnené', Zmena::zverejni() === null);
t('po vrátení je Kontakt ako pred zmenou', hash_file('sha256', Nastavenie::w('kontakt.html')) === $pred);
t('web = údaje (žiadna rozdielna stránka)', !Zmena::stavWebu()['rozdielne']);

echo "Súbeh a staging (B-1, B-2)\n";
$D = Zmena::zive();
[$H, $e] = Ulohy::hodiny($D, ['den' => [1 => ['otvorene' => 1, 'od' => '07:00', 'do' => '14:00'], 2 => ['otvorene' => 1, 'od' => '07:00', 'do' => '14:00']]]);
Zmena::ulozKoncept($H, 'Test súbehu');
Zmena::priprav();
$pred2 = hash_file('sha256', Nastavenie::w('kontakt.html'));
@unlink(Nastavenie::d('staging/w/kontakt.html'));
$e = Zmena::zverejni();
t('chýbajúci súbor v stagingu: nič sa nezverejní', is_string($e) && str_contains($e, 'Pozrite si náhľad znova') && hash_file('sha256', Nastavenie::w('kontakt.html')) === $pred2, (string)$e);
Zmena::priprav();
file_put_contents(Nastavenie::d('staging/w/kontakt.html'), '');
$e = Zmena::zverejni();
t('prázdny súbor v stagingu: nič sa nezverejní', is_string($e) && filesize(Nastavenie::w('kontakt.html')) > 1000, (string)$e);
Zmena::priprav();
$k = Zmena::koncept(); $k['data']['firma']['hodiny'][0]['do'] = '13:00'; Ulozisko::zapisJson(Nastavenie::d('koncept/navrh.json'), $k);
$e = Zmena::zverejni();
t('koncept zmenený po náhľade: nič sa nezverejní', is_string($e) && str_contains($e, 'náhľad znova'), (string)$e);
Zmena::zahodKoncept();
// cudzia požiadavka počas zverejnenia (zámok drží zverejnenie) nesmie vracať súbory
$drz = Ulozisko::zamok(Nastavenie::d('zverejnenie.zamok'));
$zal = Zmena::zalohy();
copy(Nastavenie::w('kontakt.html'), Nastavenie::w('kontakt.html') . '.kopia');
file_put_contents(Nastavenie::w('kontakt.html'), 'NOVÝ OBSAH POČAS ZVEREJNENIA');
Ulozisko::zapisJson(Nastavenie::d('zurnal.json'), ['zaloha' => $zal[0]['id'], 'ciele' => ['w:kontakt.html' => ['ciel' => Nastavenie::w('kontakt.html'), 'tmp' => Nastavenie::w('kontakt.html') . '.tmp-x']]]);
Zmena::obnovPrerusene();
t('počas zverejnenia cudzia požiadavka nič nevráti', file_get_contents(Nastavenie::w('kontakt.html')) === 'NOVÝ OBSAH POČAS ZVEREJNENIA' && is_file(Nastavenie::d('zurnal.json')));
Ulozisko::odomkni($drz);
Zmena::obnovPrerusene();
t('po skončení (zámok voľný) sa prerušený zápis dokončí', file_get_contents(Nastavenie::w('kontakt.html')) !== 'NOVÝ OBSAH POČAS ZVEREJNENIA' && !is_file(Nastavenie::d('zurnal.json')));
rename(Nastavenie::w('kontakt.html') . '.kopia', Nastavenie::w('kontakt.html'));

echo "Vstupy formulára a PDF (B-6, B-9)\n";
$r = null;
try { $r = Ulohy::akcia(Zmena::zive(), null, ['nazov' => 'Skúška polí', 'stitok' => 'Akciová cena', 'karta' => 'Skúšobná akcia na overenie, že zlé polia formulára nezhodia správu.', 'ceny' => ['abc', ['r' => 'x'], ['r' => ['s', ['polozka' => 'Cement', 'cena' => '4,42']]]]], []); } catch (Throwable $ex) { $r = $ex->getMessage(); }
t('polia namiesto reťazcov v cenách: bez chyby, platný riadok ostane', is_array($r) && $r[1] === null && $r[0]['akcie']['akcie'][0]['ceny'][0]['riadky'] === [['Cement', '4,42 €']], is_array($r) ? (string)$r[1] : (string)$r);
$pdf0 = file_get_contents("$VST/letak.pdf");
$tmpf = fn($obsah) => (function ($o) { $t = tempnam(sys_get_temp_dir(), 'pdf'); file_put_contents($t, $o); return ['name' => 'x.pdf', 'type' => 'application/pdf', 'tmp_name' => $t, 'error' => UPLOAD_ERR_OK, 'size' => strlen($o)]; })($obsah);
$vlozit = fn($kusok) => preg_replace('/%%EOF\s*$/', $kusok . "\n%%EOF\n", $pdf0);
t('PDF s /J#61vaScript (zápis cez #xx) odmietnuté', is_string(Subory::pdf($tmpf($vlozit("9 0 obj << /S /J#61vaScript /J#53 (app.alert(1)) >> endobj")), 'x')));
$z = gzcompress('<< /S /JavaScript /JS (app.alert(1)) >>');
t('PDF s JavaScriptom v komprimovanom prúde odmietnuté', is_string(Subory::pdf($tmpf($vlozit("9 0 obj << /Type /ObjStm /Filter /FlateDecode /Length " . strlen($z) . " >>\nstream\n$z\nendstream endobj")), 'x')));
t('obyčajné PDF ďalej prejde', is_array(Subory::pdf($tmpf($pdf0), 'Leták test 2')));
$vsetky = glob(Nastavenie::w('pdf/*.pdf')) ?: [];
// všetky PDF, ktoré firma na webe už má: ani jedno nemá JavaScript ani spúšťanie (overené aj programom pdfinfo), správa
// preto nesmie odmietnuť žiadne (predtým 19 zo 143: náhodné bajty „/JS“ v obrázkoch a príloha s nastavením tlače)
$odm = array_values(array_filter($vsetky, fn($f) => Subory::pdfSProgramom(file_get_contents($f))));
t('PDF z webu (' . count($vsetky) . '): správa neodmietne ani jedno', count($vsetky) >= 100 && !$odm, implode(' ', array_map('basename', $odm)));

echo "Prístup bez zamknutia majiteľa (B-3, S6)\n";
Ulozisko::zapisJson(Nastavenie::d('pokusy.json'), []);
for ($i = 2; $i <= 9; $i++) { $_SERVER['REMOTE_ADDR'] = "10.0.0.$i"; for ($j = 0; $j < 5; $j++) Pristup::zlyPokus(); }   // 40 zlých hesiel z 8 adries
$_SERVER['REMOTE_ADDR'] = '10.0.0.200';
t('40 zlých hesiel z 8 cudzích adries: majiteľ z inej adresy nie je zablokovaný', Pristup::blokovane() === null);
$_SERVER['REMOTE_ADDR'] = '10.0.0.2';
t('adresa s 5 zlými pokusmi je zablokovaná', is_string(Pristup::blokovane()));
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
echo "Kódy a heslá\n";
@unlink(Nastavenie::d('ucty.json'));
t('prvý kód sa vytvorí', Pristup::vytvorKod('prvy') === null && is_file(Nastavenie::d('PRVY-KOD.txt')));
preg_match('/Kód: ([A-Z0-9-]+)/', file_get_contents(Nastavenie::d('PRVY-KOD.txt')), $m);
t('kód má 16 znakov bez zameniteľných', strlen(str_replace('-', '', $m[1])) === 16 && !preg_match('/[01IO]/', $m[1]));
$nas = file_get_contents(Nastavenie::d('nastavenie.json'));
t('kód nie je v nastavení v čitateľnej podobe', !str_contains($nas, str_replace('-', '', $m[1])) && !str_contains($nas, $m[1]));
t('nový kód hneď znova nevznikne (platný ostáva)', Pristup::vytvorKod('prvy') === null && str_contains(file_get_contents(Nastavenie::d('PRVY-KOD.txt')), $m[1]));
for ($i = 0; $i < 5; $i++) Pristup::overKod('prvy', 'AAAA-BBBB-CCCC-DDDD');
t('po 5 zlých pokusoch neplatí ani správny kód', Pristup::overKod('prvy', $m[1]) === false);
t('nový kód skôr ako o 15 min nevznikne', is_string(Pristup::vytvorKod('prvy')) || !is_file(Nastavenie::d('PRVY-KOD.txt')));
Ulozisko::upravJson(Nastavenie::d('nastavenie.json'), function ($n) { unset($n['kod']); return $n; });
Pristup::vytvorKod('prvy');
preg_match('/Kód: ([A-Z0-9-]+)/', file_get_contents(Nastavenie::d('PRVY-KOD.txt')), $m);
t('správny kód (malými písmenami, s medzerami) prejde a súbor sa zmaže', Pristup::overKod('prvy', strtolower(str_replace('-', ' ', $m[1]))) && !is_file(Nastavenie::d('PRVY-KOD.txt')));
t('použitý kód druhýkrát neprejde', Pristup::overKod('prvy', $m[1]) === false);
Ulozisko::upravJson(Nastavenie::d('nastavenie.json'), function ($n) { unset($n['kod']); return $n; });
@unlink(Nastavenie::d('ucty.json'));
Pristup::vytvorKod('prvy');
preg_match('/Kód: ([A-Z0-9-]+)/', file_get_contents(Nastavenie::d('PRVY-KOD.txt')), $m);
$_SERVER['REMOTE_ADDR'] = '10.9.9.9';
for ($i = 0; $i < 5; $i++) Pristup::overKod('prvy', 'AAAA-BBBB-CCCC-DDDD');
t('cudzia adresa po 5 zlých pokusoch: kód pre ňu neplatí', Pristup::overKod('prvy', $m[1]) === false);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
t('majiteľ z inej adresy: ten istý kód ďalej platí (cudzí ho nespáli)', Pristup::overKod('prvy', $m[1]) === true);
Pristup::vytvorKod('prvy');
@unlink(Nastavenie::d('PRVY-KOD.txt'));
t('majiteľ zmazal súbor cez FTP: nový kód vznikne hneď', Pristup::vytvorKod('prvy') === null && is_file(Nastavenie::d('PRVY-KOD.txt')));
// hosting, kde PHP beží pod iným používateľom než FTP (Forpsi kb a2614, a2617): kód musí byť cez FTP čitateľný, tajomstvo nie
$prava = fn(string $c) => fileperms($c) & 0777;
if (DIRECTORY_SEPARATOR === '/') {
    t('rovnaký používateľ: priečinok údajov 0700, kód 0600, nastavenie.json 0600', !Nastavenie::cudziVlastnik() && $prava(Nastavenie::d()) === 0700 && $prava(Nastavenie::d('PRVY-KOD.txt')) === 0600 && $prava(Nastavenie::d('nastavenie.json')) === 0600,
        sprintf('%o %o %o', $prava(Nastavenie::d()), $prava(Nastavenie::d('PRVY-KOD.txt')), $prava(Nastavenie::d('nastavenie.json'))));
    Nastavenie::$vynutCudzi = true; Nastavenie::init();
    @unlink(Nastavenie::d('PRVY-KOD.txt'));
    t('cudzí používateľ PHP: nový kód vznikne', Pristup::vytvorKod('prvy') === null && is_file(Nastavenie::d('PRVY-KOD.txt')));
    t('cudzí používateľ PHP: priečinok údajov 0705 a kód 0604 (FTP ho prečíta)', $prava(Nastavenie::d()) === 0705 && $prava(Nastavenie::d('PRVY-KOD.txt')) === 0604, sprintf('%o %o', $prava(Nastavenie::d()), $prava(Nastavenie::d('PRVY-KOD.txt'))));
    Dennik::zapis('test', ['co' => 'práva záznamu']);
    t('cudzí používateľ PHP: záznam dennik.jsonl 0600', $prava(Nastavenie::d('dennik.jsonl')) === 0600, sprintf('%o', $prava(Nastavenie::d('dennik.jsonl'))));
    t('cudzí používateľ PHP: nastavenie.json 0600, podpriečinky 0700', $prava(Nastavenie::d('nastavenie.json')) === 0600 && $prava(Nastavenie::d('relacie')) === 0700 && $prava(Nastavenie::d('data')) === 0700);
    $v = Pristup::vytvorKod('obnova');   // súbor s iným kódom existuje a je čerstvý → veta o čakaní
    t('cudzí používateľ PHP: hlásenie o čakaní neradí mazať súbor cez FTP (FTP ho zmazať nemôže)', is_string($v) && str_contains($v, 'najskôr o') && !str_contains($v, 'zmažte'), (string)$v);
    Nastavenie::$vynutCudzi = false; $v = Pristup::vytvorKod('obnova');
    t('rovnaký používateľ: hlásenie o čakaní radí zmazať súbor cez FTP', is_string($v) && str_contains($v, 'zmažte cez FTP'), (string)$v);
    Nastavenie::$vynutCudzi = null; chmod(Nastavenie::d(), 0700); @unlink(Nastavenie::d('PRVY-KOD.txt')); @unlink(Nastavenie::d('OBNOVA-KOD.txt'));
    t('späť v rovnakom režime: nový kód 0600', Pristup::vytvorKod('prvy') === null && $prava(Nastavenie::d('PRVY-KOD.txt')) === 0600);
}
$riadky = count(file(Nastavenie::d('dennik.jsonl')));
Ulozisko::upravJson(Nastavenie::d('nastavenie.json'), function ($n) { unset($n['kod']); return $n; });
for ($i = 0; $i < 20; $i++) Pristup::overKod('obnova', 'AAAA-BBBB-CCCC-DDDD');
t('pokusy bez platného kódu sa nezapisujú do denníka (B-7)', count(file(Nastavenie::d('dennik.jsonl'))) === $riadky);
foreach (['krátke' => 'abc', 'richtarik2026' => 'richtarik2026', 'heslo12345' => 'heslo12345', 'známe' => '1q2w3e4r5t', 'aaaaaaaaaaaa' => 'aaaaaaaaaaaa'] as $n => $h)
    t("slabé heslo „{$n}“ odmietnuté", Pristup::chybaHesla($h, $h, 'Mário') !== null);
t('rôzne heslá odmietnuté', Pristup::chybaHesla('palety-cement-krskany', 'palety-cement-krskanx', 'Mário') !== null);
t('dobré heslo prijaté', Pristup::chybaHesla('palety-cement-krskany', 'palety-cement-krskany', 'Mário') === null);
Pristup::nastavUcet('Test', 'palety-cement-krskany', false);
$u = file_get_contents(Nastavenie::d('ucty.json'));
t('heslo uložené len ako odtlačok', !str_contains($u, 'palety-cement-krskany') && preg_match('/\$(argon2id|2y)\$/', $u));
t('správne heslo', Pristup::overHeslo('test', 'palety-cement-krskany'));
t('zlé heslo', !Pristup::overHeslo('Test', 'palety-cement-krskanx'));
$t0 = microtime(true); Pristup::overHeslo('Neexistuje', 'x'); $t1 = microtime(true); Pristup::overHeslo('Test', 'x'); $t2 = microtime(true);
t('meno bez dĺžňa a malými písmenami prejde (S6)', Pristup::overHeslo('  TEST ', 'palety-cement-krskany'));
Pristup::nastavUcet('Mário', 'palety-cement-krskany', false);
t('„mario“ = „Mário“ (S6)', Pristup::overHeslo('mario', 'palety-cement-krskany') && Pristup::menoUctu('MARIO') === 'Mário');
t('neznáme meno trvá ako zlé heslo (±50 ms)', abs(($t1 - $t0) - ($t2 - $t1)) < 0.05, sprintf('%.0f ms vs %.0f ms', ($t1 - $t0) * 1000, ($t2 - $t1) * 1000));

echo "Nové úkony: oznamy, novinky, galéria, texty, kontakt (V1–V4)\n";
$_SESSION = ['ucet' => 'Mário'];
if (Zmena::koncept()) Zmena::zahodKoncept();
$D = Zmena::zive();
$rok = (int)date('Y') + 1;
[$X, $e] = Obsah::vynimkaPridat($D, ['od' => "$rok-12-24", 'do' => "$rok-12-26", 'druh' => 'zatvorene', 'nazov' => 'Vianoce']);
t('oznam: pridaný bez zmeny bežných hodín (V2)', $e === null && count($X['firma']['vynimky']) === 1 && $X['firma']['hodiny'] === $D['firma']['hodiny'], (string)$e);
$h = Vykreslenie::vykresli('hodiny-pata', 'kontakt.html', Zmena::sKonstantami($X));
t('oznam: v päte s dátumom konca pre skrytie', str_contains($h, 'data-do="' . $rok . '-12-26"') && str_contains(str_replace("\u{a0}", ' ', $h), "Vianoce 24. 12. – 26. 12. $rok: zatvorené"));
t('oznam: v údajoch pre Google', str_contains(Vykreslenie::firma_ld(Zmena::sKonstantami($X)), '"specialOpeningHoursSpecification"'));
t('oznam: koniec pred začiatkom odmietnutý', Obsah::vynimkaPridat($D, ['od' => "$rok-12-26", 'do' => "$rok-12-24"])[1] !== null);
t('oznam: minulý termín odmietnutý', Obsah::vynimkaPridat($D, ['od' => '2020-01-01', 'do' => '2020-01-02'])[1] !== null);
t('oznam: dlhší ako 3 mesiace odmietnutý', Obsah::vynimkaPridat($D, ['od' => "$rok-01-01", 'do' => "$rok-06-01"])[1] !== null);
t('oznam: iné hodiny vyžadujú čas', Obsah::vynimkaPridat($D, ['od' => "$rok-12-31", 'druh' => 'otvorene', 'cas_od' => '12:00', 'cas_do' => '08:00'])[1] !== null);
$Y = $X; $Y['firma']['vynimky'][] = ['od' => '2020-01-01', 'do' => '2020-01-02', 'nazov' => '', 'zatvorene' => true];
t('oznam: skončené sa pri ďalšej zmene vynechajú', count(Obsah::bezStarychVynimiek($Y)['firma']['vynimky']) === 1);

[$X, $e, $var, $nid] = Obsah::novinka($D, null, ['nazov' => 'Skúšobná novinka dlažba', 'popis' => 'Nová skúšobná dlažba v ponuke predajne, len na overenie správy webu.', 'text' => "Prvý odsek.\n\nDruhý odsek novinky."], []);
$n = $X['novinky']['novinky'][0];
t('novinka: nová so stránkou a SEO (V1)', $e === null && $nid === 'skusobna-novinka-dlazba' && $n['stranka'] === 'novinky/skusobna-novinka-dlazba.html' && count($n['odseky']) === 2 && $n['seo']['h1'] === 'Skúšobná novinka dlažba', (string)$e);
t('novinka: dlhý názov sa neoreže, hlásenie povie o koľko (S7)', str_contains((string)Obsah::novinka($D, null, ['nazov' => str_repeat('Dlhý názov ', 6), 'popis' => str_repeat('x', 40), 'text' => 'Odsek textu.'], [])[1], 'teraz má'));
t('novinka: bez textu odmietnutá', Obsah::novinka($D, null, ['nazov' => 'Iná novinka', 'popis' => str_repeat('Popis novinky. ', 3), 'text' => ''], [])[1] !== null);
[$Z] = Obsah::novinkaViditelnost($X, $nid, false);
t('novinka: skrytá má noindex a nie je v zozname', Vykreslenie::meta_vm(Zmena::sKonstantami($Z), $n['stranka'])['noindex'] && !str_contains(Vykreslenie::vykresli('novinky-index', 'novinky/index.html', Zmena::sKonstantami($Z)), 'Skúšobná novinka'));
// celý cyklus: koncept → náhľad → zverejnenie → stránka z kostry
t('novinka: koncept', Zmena::ulozKoncept($X, 'Nová novinka', ['novinka', ['id' => 'nova']]) === null);
$r = Zmena::priprav();
t('novinka: náhľad bez chýb, 1 nová stránka', !$r['chyby'] && $r['nove'] === [$n['stranka']], implode(' | ', $r['chyby']));
t('novinka: Späť z náhľadu do formulára (S3)', Zmena::navrat(Zmena::koncept()) === ['novinka', ['id' => 'nova']]);
t('novinka: zverejnená', Zmena::zverejni() === null);
$st = (string)@file_get_contents(Nastavenie::w($n['stranka']));
t('novinka: stránka na webe bez noindex, v sitemap', str_contains($st, 'Druhý odsek novinky.') && !str_contains($st, 'noindex') && str_contains(file_get_contents(Nastavenie::w('sitemap.xml')), $n['stranka']));
$z = Zmena::zalohy()[0];
t('História: zverejnenie si pamätá, čo sa zmenilo (S8)', in_array('Nová novinka „Skúšobná novinka dlažba“', $z['zmeny'] ?? [], true));
t('vrátenie: novinka pridaná po zálohe ostane skrytá', Zmena::vratit($z['id']) === null && !array_values(array_filter(Zmena::koncept()['data']['novinky']['novinky'], fn($x) => $x['id'] === $nid))[0]['viditelna']);
Zmena::priprav(); t('vrátenie novinky zverejnené', Zmena::zverejni() === null);
t('po vrátení stránka novinky má noindex', str_contains(file_get_contents(Nastavenie::w($n['stranka'])), 'noindex'));

$D = Zmena::zive();
[$X, $e] = Obsah::galeria($D, 'pridat', ['album' => 'predajna', 'popis' => 'Skúšobná fotka paliet v predajni'], ['foto' => nahraj("$VST/letak.jpg")]);
t('galéria: nová fotka na začiatku albumu (V3)', $e === null && $X['galeria']['albumy'][0]['fotky'][0]['popis'] === 'Skúšobná fotka paliet v predajni' && str_starts_with($X['galeria']['albumy'][0]['fotky'][0]['src'], 'img/s/'), (string)$e);
$fid = $X['galeria']['albumy'][0]['fotky'][1]['id'];
[$Y, $e] = Obsah::galeria($X, 'nahradit', ['album' => 'predajna', 'foto' => $fid], ['foto' => nahraj("$VST/letak.jpg")]);
t('galéria: nahradená fotka si nechá popis', $e === null && $Y['galeria']['albumy'][0]['fotky'][1]['popis'] === $X['galeria']['albumy'][0]['fotky'][1]['popis'] && $Y['galeria']['albumy'][0]['fotky'][1]['src'] !== $X['galeria']['albumy'][0]['fotky'][1]['src']);
[$Y, $e] = Obsah::galeria($X, 'skryt', ['album' => 'predajna', 'foto' => $fid], []);
t('galéria: skrytá fotka zmizne z albumu', $e === null && !str_contains(Vykreslenie::vykresli('galeria-predajna', 'galeria/index.html', Zmena::sKonstantami($Y)), $X['galeria']['albumy'][0]['fotky'][1]['src']));
t('galéria: krátky popis odmietnutý', Obsah::galeria($D, 'pridat', ['album' => 'predajna', 'popis' => 'x'], [])[1] !== null);
t('galéria: neznámy album odmietnutý', Obsah::galeria($D, 'pridat', ['album' => '../x', 'popis' => 'Skúšobná fotka'], [])[1] !== null);

$T = $D['texty'];
$post = ['uvod_lede' => $T['uvod_lede'], 'sluzby_uvod' => 'Skúšobná veta pod nadpisom Služieb, poradenstvo je zadarmo.', 'uvod_onas' => implode("\n\n", $T['uvod_onas']), 'onas' => implode("\n\n", $T['onas']),
         'sluzby' => array_map(fn($x) => ['nazov' => $x[0], 'text' => $x[1]], $T['sluzby']), 'doprava' => array_map(fn($x) => ['nazov' => $x[0], 'text' => $x[1]], $T['doprava'])];
[$X, $e] = Obsah::texty($D, $post);
t('texty: zmenená veta Služieb, ostatné rovnaké (V4)', $e === null && $X['texty']['sluzby_uvod'] === $post['sluzby_uvod'] && $X['texty']['sluzby'] === $T['sluzby'] && $X['texty']['doprava'] === $T['doprava'], (string)$e);
t('texty: značky odmietnuté', Obsah::texty($D, ['sluzby_uvod' => '<script>alert(1)</script> a ďalší text vety'] + $post)[1] !== null);
t('texty: prázdny zoznam služieb odmietnutý', Obsah::texty($D, ['sluzby' => []] + $post)[1] !== null);
t('texty: {telefon} v Doprave je odkaz', str_contains(Vykreslenie::vykresli('doprava-polozky', 'doprava.html', Zmena::sKonstantami($D)), 'href="tel:'));

t('kontakt: telefón v medzinárodnom tvare', Obsah::telefon('+421 905 111 222', true) === ['0905 111 222', '+421905111222'] && Obsah::telefon('037/651 17 77', false) === ['037 651 17 77', '+421376511777']);
t('kontakt: pevná linka ako mobil odmietnutá', Obsah::telefon('037 651 17 77', true) === null);
t('kontakt: bez zmeny odmietnuté', Obsah::kontakt($D, ['mobil' => $D['firma']['mobil'], 'pevna' => $D['firma']['pevna'], 'email' => $D['firma']['email']])[1] !== null);
[$X, $e] = Obsah::kontakt($D, ['mobil' => '0905 111 222', 'pevna' => $D['firma']['pevna'], 'email' => $D['firma']['email']]);
t('kontakt: nový mobil v údajoch aj textoch (V4)', $e === null && $X['firma']['mobil_tel'] === '+421905111222' && !str_contains(json_encode($X, JSON_UNESCAPED_UNICODE), '0905 622 223'), (string)$e);
$DK = Zmena::sKonstantami($X);
$kostra = Zmena::vykresliSubor('akcie/porfix.html', $DK, null);   // kostra (ako pre novú stránku), oblasti z údajov
t('kontakt: nová stránka z kostry má nový mobil aj mimo oblastí', !str_contains($kostra, '622 223') && !str_contains($kostra, '905622223'));
// karty Kontaktu s Máriovými grafikami: obrázok len pri údajoch, ktoré ukazuje (konštanty kontakt_obr), karta vždy z údajov
$kk0 = Vykreslenie::vykresli('kontakt-karty', 'kontakt.html', Zmena::sKonstantami($D));
t('kontakt: s pôvodnými údajmi majú obe karty obrázok', str_contains($kk0, 'kontakt-zavolajte-480') && str_contains($kk0, 'kontakt-napiste-480') && !str_contains($kk0, 'bez-obr'));
$kk = Vykreslenie::vykresli('kontakt-karty', 'kontakt.html', $DK);
t('kontakt: zmena mobilu skryje obrázok Zavolajte nám, karta ostane s novým číslom', !str_contains($kk, 'kontakt-zavolajte') && str_contains($kk, 'kontakt-napiste-480') && str_contains($kk, 'href="tel:+421905111222">0905 111 222</a>') && str_contains($kk, 'Zavolajte nám'));
[$Y, $e] = Obsah::kontakt($D, ['mobil' => $D['firma']['mobil'], 'pevna' => '037 777 88 99', 'email' => $D['firma']['email']]);
t('kontakt: zmena pevnej linky skryje obrázok Zavolajte nám', $e === null && !str_contains(Vykreslenie::vykresli('kontakt-karty', 'kontakt.html', Zmena::sKonstantami($Y)), 'kontakt-zavolajte'), (string)$e);
[$Y, $e] = Obsah::kontakt($D, ['mobil' => $D['firma']['mobil'], 'pevna' => $D['firma']['pevna'], 'email' => 'predajna@stavebniny-test.sk']);
$kk = Vykreslenie::vykresli('kontakt-karty', 'kontakt.html', Zmena::sKonstantami($Y));
t('kontakt: zmena e-mailu skryje obrázok Napíšte nám, Zavolajte nám ostane', $e === null && str_contains($kk, 'kontakt-zavolajte-480') && !str_contains($kk, 'kontakt-napiste') && str_contains($kk, 'mailto:predajna@stavebniny-test.sk'), (string)$e);
t('kontakt: údaje obrázkov v konštantách zmena kontaktu nenahradí', Zmena::sKonstantami($Y)['k']['kontakt_obr']['zavolajte']['mobil'] === '0905622223');

echo "Grafiky s údajom v obrázku: na webe len pri zhode s údajmi (udaje_platia, plati_pri)\n";
$D = Zmena::zive(); $DK0 = Zmena::sKonstantami($D);
$obl = fn(string $oid, string $c, array $DK) => Vykreslenie::vykresli($oid, $c, $DK);
$hk = $obl('hodiny-kontakt', 'kontakt.html', $DK0); $gl = $obl('galeria-letaky', 'letak.html', $DK0); $gg = $obl('galeria-grafika', 'galeria/index.html', $DK0); $sz = $obl('sluzby-polozky', 'sluzby.html', $DK0);
t('grafiky: s pôvodnými údajmi sú všetky na webe (hodiny, zľavy pri službe, 4 letáky a bannery, 7 obrázkov albumu bez piktogramov)',
  str_contains($hk, 'kontakt-hodiny-288') && str_contains($sz, 'zlavy-480') && substr_count($gl, '<figure') === 4 && substr_count($gg, '<figure') === 7 && str_contains($gg, '7 obrázkov') && !str_contains($gg, 'alt-'));
t('grafiky: všetky kľúče údajov platia, neznámy kľúč neplatí, prázdny zoznam platí',
  Vykreslenie::udaje_platia($DK0, ['hodiny', 'mobil', 'pevna', 'email', 'ulica', 'psc', 'majitel', 'zlava']) && !Vykreslenie::udaje_platia($DK0, ['nieco']) && Vykreslenie::udaje_platia($DK0, []));
// (a) zmena hodín v správe: obrázok hodín, leták „Prečo nakupovať“ a tabuľa s otváracou dobou zmiznú, texty ostanú
$den = []; foreach ([1, 2, 3, 4, 5] as $d) $den[$d] = ['otvorene' => 1, 'od' => '07:00', 'do' => '16:30']; $den[6] = ['otvorene' => 1, 'od' => '07:00', 'do' => '12:00'];
[$H, $e] = Ulohy::hodiny($D, ['den' => $den]); $DKH = Zmena::sKonstantami($H);
$hk = $obl('hodiny-kontakt', 'kontakt.html', $DKH); $gl = $obl('galeria-letaky', 'letak.html', $DKH); $gg = $obl('galeria-grafika', 'galeria/index.html', $DKH);
t('grafiky: zmena hodín skryje obrázok hodín na Kontakte, tabuľka s novými hodinami ostane', $e === null && !str_contains($hk, '<picture') && !str_contains($hk, 'kontakt-hodiny') && str_contains($hk, '<table class="hours">') && str_contains($hk, '16:30'), (string)$e);
t('grafiky: zmena hodín skryje leták Prečo nakupovať, ostatné tri ostanú', !str_contains($gl, 'letak-preco-nakupovat') && substr_count($gl, '<figure') === 3 && str_contains($gl, 'letak-stavebniny-richtarik'));
t('grafiky: zmena hodín skryje tabuľu s otváracou dobou, vizitka a karta ostanú', !str_contains($gg, 'tabula-vysoka') && str_contains($gg, 'vizitka-n') && str_contains($gg, 'karta-n') && str_contains($gg, '6 obrázkov'));
t('grafiky: oznam k hodinám (sviatok) obrázok hodín neskryje', (function () use ($D, $obl) { $V = $D; $V['firma']['vynimky'] = [['od' => '2026-12-24', 'do' => '2026-12-26', 'zatvorene' => true, 'nazov' => 'Vianoce']];
  $h = $obl('hodiny-kontakt', 'kontakt.html', Zmena::sKonstantami($V)); return str_contains($h, 'kontakt-hodiny-288') && str_contains($h, 'Vianoce'); })());
// (b) zmena mobilu: tabuľa s kontaktom, vizitka, karta a leták so sortimentom zmiznú (aj obrázok Zavolajte nám – test vyššie)
[$M, $e] = Obsah::kontakt($D, ['mobil' => '0905 111 222', 'pevna' => $D['firma']['pevna'], 'email' => $D['firma']['email']]); $DKM = Zmena::sKonstantami($M);
$gl = $obl('galeria-letaky', 'letak.html', $DKM); $gg = $obl('galeria-grafika', 'galeria/index.html', $DKM);
t('grafiky: zmena mobilu skryje leták so sortimentom, leták Prečo nakupovať a bannery ostanú', $e === null && !str_contains($gl, 'letak-stavebniny-richtarik') && str_contains($gl, 'letak-preco-nakupovat') && substr_count($gl, '<figure') === 3, (string)$e);
t('grafiky: zmena mobilu skryje tabuľu s kontaktom, vizitku a kartu, logá a široká tabuľa ostanú', !str_contains($gg, 'tabula-vysoka') && !str_contains($gg, 'vizitka') && !str_contains($gg, 'karta-n') && str_contains($gg, 'logo-rs-vodorovne') && str_contains($gg, 'tabula-siroka') && substr_count($gg, '<figure') === 4 && str_contains($gg, '4 obrázky'));
t('grafiky: zmena mobilu obrázok hodín ani zliav neskryje', str_contains($obl('hodiny-kontakt', 'kontakt.html', $DKM), 'kontakt-hodiny-288') && str_contains($obl('sluzby-polozky', 'sluzby.html', $DKM), 'zlavy-480'));
// pokyny majiteľa 17. 11. 2026: 3D karta (úvod, Služby) s náhradou plochou kartou, tabuľa na Kontakte, piktogramy kontaktu na Službách
t('grafiky: s pôvodnými údajmi 3D karta na úvode aj na Službách, tabuľa na Kontakte, oba piktogramy vo výzve Služieb',
  str_contains($obl('uvod-karta', 'index.html', $DK0), 'karta-3d-820') && !str_contains($obl('uvod-karta', 'index.html', $DK0), 'karta-nova') && str_contains($obl('sluzby-zlavy', 'sluzby.html', $DK0), 'karta-3d-480')
  && str_contains($obl('kontakt-tabula', 'kontakt.html', $DK0), 'tabula-vysoka-k-240') && substr_count($obl('sluzby-kontakt', 'sluzby.html', $DK0), '<picture') === 2);
t('grafiky: zmena mobilu – 3D karta ustúpi plochej (úvod aj Služby), tabuľa zmizne, vo výzve Služieb ostane len Napíšte nám',
  str_contains($obl('uvod-karta', 'index.html', $DKM), 'karta-nova-671') && !str_contains($obl('uvod-karta', 'index.html', $DKM), 'karta-3d') && str_contains($obl('sluzby-zlavy', 'sluzby.html', $DKM), 'karta-nova-671')
  && $obl('kontakt-tabula', 'kontakt.html', $DKM) === '' && !str_contains($obl('sluzby-kontakt', 'sluzby.html', $DKM), 'kontakt-zavolajte') && str_contains($obl('sluzby-kontakt', 'sluzby.html', $DKM), 'kontakt-napiste-480'));
// miniatúra 3D karty v páse faktov úvodu (Mário 18. 11. 2026, oblasť uvod-karta-mini): tá istá podmienka ako 3D karta, text pásu ostáva
$uv = file_get_contents("$WEB/index.html"); $uvM = Vykreslenie::prepis($uv, 'index.html', $DKM);
t('úvod: miniatúra 3D karty v páse faktov s pôvodnými údajmi – lazy, s rozmermi, prázdny alt',
  str_contains($obl('uvod-karta-mini', 'index.html', $DK0), 'karta-3d-mini-208.webp 208w') && str_contains($obl('uvod-karta-mini', 'index.html', $DK0), 'width="208" height="162"')
  && str_contains($obl('uvod-karta-mini', 'index.html', $DK0), 'alt="" loading="lazy"') && str_contains($uv, '<div class="f-karta"><!--s:uvod-karta-mini--><picture class="f-kmini">'));
t('úvod: zmena mobilu skryje miniatúru 3D karty, text pásu (karta, 5 %, 3,3 %, špeciálne zľavy) ostane',
  $obl('uvod-karta-mini', 'index.html', $DKM) === '' && !str_contains($uvM, 'karta-3d-mini') && str_contains($uvM, '<div class="f-karta"><!--s:uvod-karta-mini--><!--/s:uvod-karta-mini--><span class="f-nad">Zákaznícka karta</span>')
  && str_contains($uvM, '<b><i>3,3</i> %</b>') && str_contains($uvM, 'Špeciálne zľavy'));
t('úvod: zmena hodín miniatúru 3D karty nechá, iná ulica ju skryje', str_contains($obl('uvod-karta-mini', 'index.html', $DKH), 'karta-3d-mini') && $obl('uvod-karta-mini', 'index.html', Zmena::sKonstantami(array_replace_recursive($D, ['firma' => ['ulica' => 'Novozámocká 70']]))) === '');
t('grafiky: zmena hodín skryje tabuľu na Kontakte, 3D karta ostane', $obl('kontakt-tabula', 'kontakt.html', $DKH) === '' && str_contains($obl('uvod-karta', 'index.html', $DKH), 'karta-3d'));
$Ul = $D; $Ul['firma']['ulica'] = 'Novozámocká 70';
t('grafiky: iná ulica – plochá karta, bez tabule; piktogramy kontaktu ostanú (adresu nemajú)', str_contains($obl('uvod-karta', 'index.html', Zmena::sKonstantami($Ul)), 'karta-nova') && $obl('kontakt-tabula', 'kontakt.html', Zmena::sKonstantami($Ul)) === ''
  && substr_count($obl('sluzby-kontakt', 'sluzby.html', Zmena::sKonstantami($Ul)), '<picture') === 2);
$Me = $D; $Me['firma']['email'] = 'predajna@stavebniny-test.sk'; $Me['firma']['mobil'] = '0905 111 222';
t('grafiky: zmena mobilu aj e-mailu – výzva Služieb bez obrázkov (nič, žiadny prázdny rámik)', $obl('sluzby-kontakt', 'sluzby.html', Zmena::sKonstantami($Me)) === '');
// piktogramy pri službách: podľa slova v nadpise, každý najviac raz, premenovaná služba bez obrázka
$sp = $obl('sluzby-polozky', 'sluzby.html', $DK0);
t('služby: piktogramy Sortiment, Výpočet, Poradenstvo, Zľavy, Doprava a Platba kartou pri svojich službách, každý raz', substr_count($sp, '<picture') === 6 && substr_count($sp, 'sluzba-vypocet-480.webp 480w') === 1
  && (bool)preg_match('~Výpočet spotreby zadarmo</h2>.*?</div><picture class="srv-obr">.*?sluzba-vypocet~s', $sp) && (bool)preg_match('~Množstevné zľavy</h2>.*?</div><picture class="srv-obr">.*?zlavy-288~s', $sp)
  && (bool)preg_match('~v celom sortimente</h2>.*?</div><picture class="srv-obr">.*?sluzba-sortiment-480~s', $sp) && (bool)preg_match('~Doprava na stavbu</h2>.*?</div><picture class="srv-obr">.*?sluzba-doprava-480~s', $sp)
  && (bool)preg_match('~Platba kartou</h2>.*?</div><picture class="srv-obr mala">.*?sluzba-platba-180\.webp 180w~s', $sp) && substr_count($sp, ' mala"') === 1);
$Sx = $D; $Sx['texty']['sluzby'][1][0] = 'Spotreba materiálu zadarmo'; $Sx['texty']['sluzby'][2][0] = 'Výpočet tepelných strát';
$sp = $obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Sx));
t('služby: premenovaná služba je bez obrázka, obrázok ide k službe so slovom v nadpise, nie dvakrát', substr_count($sp, '<picture') === 5 && substr_count($sp, 'sluzba-vypocet-480.webp 480w') === 1
  && (bool)preg_match('~Výpočet tepelných strát</h2>.*?</div><picture class="srv-obr">.*?sluzba-vypocet~s', $sp) && !str_contains($sp, 'sluzba-poradenstvo'));
$Sk = $D; $Sk['texty']['sluzby'][6][0] = 'Platba v hotovosti';
$sp = $obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Sk));
t('služby: premenovaná Platba kartou je bez ikony terminálu, ostatné piktogramy ostanú', substr_count($sp, '<picture') === 5 && !str_contains($sp, 'sluzba-platba') && !str_contains($sp, ' mala"'));
[$E, $e] = Obsah::kontakt($D, ['mobil' => $D['firma']['mobil'], 'pevna' => $D['firma']['pevna'], 'email' => 'predajna@stavebniny-test.sk']);
t('grafiky: zmena e-mailu skryje vizitku, kartu, tabuľu a leták so sortimentom', $e === null && substr_count($obl('galeria-grafika', 'galeria/index.html', Zmena::sKonstantami($E)), '<figure') === 4 && !str_contains($obl('galeria-letaky', 'letak.html', Zmena::sKonstantami($E)), 'letak-stavebniny-richtarik'), (string)$e);
// N2 (17. 11. 2026): náhľad „Čo sa zmení“ vymenuje obrázky, ktoré po zmene údajov zmiznú (a pri vrátení sa vrátia)
$rv = fn($A, $B) => implode(' | ', Rozdiel::vety($A, $B));
$vm = $rv($D, $M); $ve = $rv($D, $E); $vh = $rv($D, $H); $vz = $rv($M, $D);
t('N2: zmena mobilu – náhľad vymenuje Zavolajte nám, leták so sortimentom, tabuľu, vizitku a kartu',
  str_contains($vm, 'Z webu sa skryjú obrázky so starým údajom: obrázok Zavolajte nám (Kontakt a Služby)') && str_contains($vm, 'tabuľa s adresou a otváracou dobou (Kontakt)') && str_contains($vm, '3D zákaznícka karta (úvod a Služby') && str_contains($vm, 'Leták so sortimentom predajne (Letáky a bannery)')
  && str_contains($vm, 'Vizitka') && str_contains($vm, 'Zákaznícka karta') && str_contains($vm, 'Firemná tabuľa s adresou') && !str_contains($vm, 'Napíšte nám') && !str_contains($vm, 'hodín'), $vm);
t('N2: zmena e-mailu – Napíšte nám áno, Zavolajte nám nie', str_contains($ve, 'obrázok Napíšte nám (Kontakt a Služby)') && !str_contains($ve, 'Zavolajte nám'), $ve);
t('N2: zmena hodín – obrázok hodín, leták Prečo nakupovať a tabuľa, vizitka nie', str_contains($vh, 'obrázok otváracích hodín (Kontakt)') && str_contains($vh, 'Leták Prečo nakupovať u nás') && str_contains($vh, 'Firemná tabuľa') && !str_contains($vh, 'Vizitka'), $vh);
t('N2: vrátenie mobilu – obrázky sa vrátia', str_contains($vz, 'Na web sa vrátia obrázky: obrázok Zavolajte nám (Kontakt a Služby)') && !str_contains($vz, 'skryjú'), $vz);
$V = $D; $V['firma']['vynimky'] = [['od' => '2026-12-24', 'do' => '2026-12-26', 'zatvorene' => true, 'nazov' => 'Vianoce']];
t('N2: oznam k hodinám (sviatok) o obrázkoch nehovorí', !str_contains($rv($D, $V), 'obrázk') && str_contains($rv($D, $V), 'Vianoce'), $rv($D, $V));
t('grafiky: údaje obrázkov v konštantách zmena kontaktu nenahradí', Zmena::sKonstantami($M)['k']['grafika_udaje']['mobil'] === '0905622223' && Zmena::sKonstantami($E)['k']['grafika_udaje']['email'] === ['info', 'stavebninyrichtarik.sk']);
// (c) zľava bez 3,3 %: karta zliav na Službách bez obrázka, veta ostane
$Z = $D; $Z['cennik']['zlava'] = 'Zľava so zákazníckou kartou: 5 % pri platbe v hotovosti, 3 % pri platbe kartou. Cenník akcií ({datum}).';
$sz = $obl('sluzby-zlavy', 'sluzby.html', Zmena::sKonstantami($Z)); $spz = $obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Z));
t('grafiky: zľava bez 3,3 % – Množstevné zľavy bez ikony zliav, karta zliav s vetou a tlačidlom ostane (3D karta zľavu v obrázku nemá)', !str_contains($spz, 'zlavy-') && str_contains($spz, 'Množstevné zľavy') && substr_count($spz, '<picture') === 5
  && str_contains($sz, 'karta-3d-480') && str_contains(str_replace("\u{a0}", ' ', $sz), '3 % pri platbe kartou') && str_contains($sz, 'href="akcie/index.html"'));
$Z['cennik']['zlava'] = 'Zľava so zákazníckou kartou: 15 % pri platbe v hotovosti, 3,3 % pri platbe kartou.';
t('grafiky: 15 % nie je 5 % (obrázok zliav sa neukáže)', !str_contains($obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Z)), 'zlavy-'));
// (veta o zľavách v údajoch schémy 2 má percentá ako premenné {hotovost}, {karta}: skúša sa veta s dosadenými percentami)
$zs = Vykreslenie::zlava_surova(Zmena::sKonstantami($D));
$Z['cennik']['zlava'] = str_replace('5 % pri platbe v hotovosti', '7 % pri platbe v hotovosti', $zs);
t('grafiky: zmena jediného čísla zľavy (hotovosť 7 %, „odrátaná 5 % zľava“ ostane) obrázok zliav skryje', $Z['cennik']['zlava'] !== $zs && str_contains($Z['cennik']['zlava'], '5 %')
  && !str_contains($obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Z)), 'zlavy-'));
$Z['cennik']['zlava'] = str_replace('odrátaná 5 % zľava', 'odrátaná 4 % zľava', $zs);
t('grafiky: zmena vety o cenníku bez zmeny zliav obrázok nechá', $Z['cennik']['zlava'] !== $zs && str_contains($obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Z)), 'zlavy-480'));
if (Vykreslenie::zlavy($D)) {
    $Z = $D; $Z['cennik']['zlavy']['hotovost'] = '7';
    t('grafiky: zľava v hotovosti 7 % v správe (zoznam aj veta s premennou) obrázok zliav skryje, 5 % ho vráti', !str_contains($obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Z)), 'zlavy-')
      && str_contains($obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($D)), 'zlavy-480'));
    $Z = $D; $Z['cennik']['zlavy']['karta'] = '3'; $Z['cennik']['zlava'] = $zs;
    t('grafiky: iná zľava kartou v zozname zliav obrázok skryje, aj keď veta má staré číslo napísané', !str_contains($obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Z)), 'zlavy-'));
}
// PSČ je na tabuli, vizitke aj zákazníckej karte: pri inom PSČ zmiznú všetky tri, široká tabuľa bez adresy ostane
$Pm = $D; $Pm['firma']['mesto'] = '949 01 Nitra'; $gg = $obl('galeria-grafika', 'galeria/index.html', Zmena::sKonstantami($Pm));
t('grafiky: iné PSČ skryje tabuľu s adresou, vizitku aj kartu', !str_contains($gg, 'tabula-vysoka') && !str_contains($gg, 'vizitka') && !str_contains($gg, 'karta-n') && str_contains($gg, 'tabula-siroka') && substr_count($gg, '<figure') === 4);
// 3D vizitka v päte každej stránky (Mário 18. 11. 2026: „celkom dole moju vizitku dať v 3D prevedení“; oblasť pata-grafika,
// GRAFIKA_PRI['vizitka']): s pôvodnými údajmi je v päte (adresy podľa hĺbky stránky, 404 od koreňa), s rozmermi a lazy;
// zmena mena, ulice, PSČ, pevnej linky, mobilu alebo e-mailu ju skryje celú (prázdna oblasť), zmena hodín nie
$pv = fn(string $c, array $DK) => $obl('pata-grafika', $c, $DK);
t('päta: 3D vizitka s pôvodnými údajmi na úvode, v podpriečinku a na 404 (adresy podľa hĺbky, rozmery, lazy, popis)',
  str_starts_with($pv('index.html', $DK0), '<div class="wrap f-viz"><a href="img/grafika/vizitka-v.webp"') && str_contains($pv('index.html', $DK0), 'src="img/grafika/vizitka-p-960.webp"')
  && str_contains($pv('katalog/dlazby.html', $DK0), 'src="../img/grafika/vizitka-p-960.webp"') && str_contains($pv('404.html', $DK0), 'src="/img/grafika/vizitka-p-960.webp"')
  && str_contains($pv('kontakt.html', $DK0), 'width="960" height="491"') && str_contains($pv('kontakt.html', $DK0), 'loading="lazy"') && str_contains($pv('kontakt.html', $DK0), 'alt="Vizitka Ing. Mário Richtárik'));
t('päta: zmena hodín 3D vizitku neskryje (hodiny na nej nie sú)', $pv('kontakt.html', $DKH) === $pv('kontakt.html', $DK0));
$Mj = $D; $Mj['firma']['majitel'] = 'Ing. Ján Novák - Stavebniny';
$Ev = $D; $Ev['firma']['email'] = 'predajna@stavebniny-test.sk';
$Pv = $D; $Pv['firma']['pevna'] = '037 111 22 33';
t('päta: zmena mobilu, ulice, PSČ, e-mailu, pevnej linky aj mena majiteľa skryje 3D vizitku (prázdna oblasť na úvode aj na 404)',
  $pv('index.html', $DKM) === '' && $pv('404.html', $DKM) === '' && $pv('kontakt.html', Zmena::sKonstantami($Ul)) === '' && $pv('kontakt.html', Zmena::sKonstantami($Pm)) === ''
  && $pv('kontakt.html', Zmena::sKonstantami($Ev)) === '' && $pv('kontakt.html', Zmena::sKonstantami($Pv)) === '' && $pv('kontakt.html', Zmena::sKonstantami($Mj)) === '');
// (d) správa: nahradenie zruší podmienku, skrytie funguje aj na celý album grafiky
$al = fn(array $X, string $id) => array_values(array_filter($X['galeria']['albumy'], fn($a) => $a['id'] === $id))[0];
[$N, $e] = Obsah::galeria($M, 'nahradit', ['album' => 'grafika', 'foto' => 'vizitka'], ['foto' => nahraj("$VST/letak.jpg")]);
$nv = array_values(array_filter($al($N, 'grafika')['fotky'], fn($f) => str_starts_with($f['src'], 'img/s/')));
t('grafiky: nahradená vizitka nemá plati_pri, nechá si popis a je na webe aj s novým mobilom', $e === null && count($nv) === 1 && !isset($nv[0]['plati_pri']) && str_starts_with($nv[0]['popis'], 'Vizitka')
  && str_contains($obl('galeria-grafika', 'galeria/index.html', Zmena::sKonstantami($N)), $nv[0]['src']) && str_contains($obl('galeria-grafika', 'galeria/index.html', Zmena::sKonstantami($N)), '5 obrázkov'), (string)$e);
// obrázok pridaný v správe (účel grafika): v rámiku albumu má šírky 480, 720 a 960 px a sizes, veľký obrázok je 1920 px
[$Pg, $e] = Obsah::galeria($D, 'pridat', ['album' => 'grafika', 'popis' => 'Skúšobný obrázok do albumu grafiky'], ['foto' => nahraj("$VST/letak.jpg")]);
$np = $e === null ? array_values(array_filter($al($Pg, 'grafika')['fotky'], fn($f) => str_starts_with($f['src'], 'img/s/'))) : [];
$gg = $e === null ? $obl('galeria-grafika', 'galeria/index.html', Zmena::sKonstantami($Pg)) : '';
t('grafiky: pridaný obrázok má v albume srcset 480, 720 a 960 px a sizes, veľký obrázok 1920 px', count($np) === 1 && count($np[0]['webp']) === 4 && substr_count($gg, '<figure') === 8
  && str_ends_with($np[0]['src'], '-960.webp') && str_ends_with($np[0]['velka'], '-1920.webp') && str_contains($gg, '<a href="../' . $np[0]['velka'] . '"')
  && (bool)preg_match('~<img src="\.\./' . preg_quote($np[0]['src'], '~') . '" srcset="\.\./' . preg_quote($np[0]['webp'][0][1], '~') . ' 480w, \.\./' . preg_quote($np[0]['webp'][1][1], '~') . ' 720w, \.\./' . preg_quote($np[0]['webp'][2][1], '~') . ' 960w, \.\./' . preg_quote($np[0]['webp'][3][1], '~') . ' 1920w" sizes="[^"]+"~', $gg), (string)$e . ' ' . json_encode($np[0]['webp'] ?? null));
t('grafiky: pôvodné obrázky albumu majú náhľad AVIF aj WebP so sizes', preg_match_all('~-n\.avif \d+w" sizes="~', $gg) === 7 && preg_match_all('~-n\.webp \d+w" sizes="~', $gg) === 7);
[$S, $e] = Obsah::galeria($D, 'skryt', ['album' => 'letaky', 'foto' => 'banner-super-ceny'], []);
t('grafiky: skrytý banner zmizne zo stránky Leták', $e === null && !str_contains($obl('galeria-letaky', 'letak.html', Zmena::sKonstantami($S)), 'banner-super-ceny') && substr_count($obl('galeria-letaky', 'letak.html', Zmena::sKonstantami($S)), '<figure') === 3, (string)$e);
foreach (['letak-preco-nakupovat', 'letak-stavebniny-richtarik', 'banner-kompletne-systemy'] as $fid) [$S, $e] = Obsah::galeria($S, 'skryt', ['album' => 'letaky', 'foto' => $fid], []);
t('grafiky: album letákov smie ostať prázdny, časť Letáky a bannery potom zmizne celá', $e === null && $obl('galeria-letaky', 'letak.html', Zmena::sKonstantami($S)) === '', (string)$e);
[$S2, $e] = Obsah::galeria($S, 'zobrazit', ['album' => 'letaky', 'foto' => 'banner-super-ceny'], []);
t('grafiky: zobrazený banner je späť aj s nadpisom', $e === null && str_contains($obl('galeria-letaky', 'letak.html', Zmena::sKonstantami($S2)), 'Letáky a bannery') && substr_count($obl('galeria-letaky', 'letak.html', Zmena::sKonstantami($S2)), '<figure') === 1, (string)$e);
$dv = $D; foreach ($al($D, 'predajna')['fotky'] as $f) [$dv, $e] = Obsah::galeria($dv, 'skryt', ['album' => 'predajna', 'foto' => $f['id']], []);
t('grafiky: v albume fotiek musí ostať aspoň jedna fotka (pravidlo platí ďalej)', $e !== null);
[$P, $e] = Obsah::galeria($D, 'popis', ['album' => 'grafika', 'foto' => 'tabula-vysoka', 'popis' => 'Tabuľa pri vchode do predajne'], []);
t('grafiky: zmena popisu podmienku nechá', $e === null && array_values(array_filter($al($P, 'grafika')['fotky'], fn($f) => $f['id'] === 'tabula-vysoka'))[0]['plati_pri'] === ['ulica', 'psc', 'pevna', 'mobil', 'email', 'hodiny'], (string)$e);
$w = file_get_contents("$WEB/kontakt.html") . file_get_contents("$WEB/letak.html") . file_get_contents("$WEB/galeria/index.html") . file_get_contents("$WEB/sluzby.html");
$chyba = []; preg_match_all('~img/(?:ilu|grafika)/[a-z0-9-]+\.(?:webp|avif)~', $w, $m); foreach (array_unique($m[0]) as $c) if (!is_file("$WEB/$c")) $chyba[] = $c;
t('grafiky: súbory obrázkov z Kontaktu, Letáku, Galérie a Služieb sú v balíku (' . count(array_unique($m[0])) . ')', !$chyba && count(array_unique($m[0])) >= 40, implode(' ', $chyba));

echo "Akcie: ceny, hlavička, úvod (S1, S2, S4, S5, D8)\n";
$D = Zmena::zive();
$i = Ulohy::index($D, 'cement-325-r'); $a = $D['akcie']['akcie'][$i];
$post = ['nazov' => $a['nazov'], 'stitok' => 'vlastny', 'stitok_vlastny' => $a['stitok'], 'karta' => $a['karta'], 'verzia' => $a['verzia'], 'na_uvode' => $a['na_uvode'] ? 1 : '',
         'hlavicka' => (string)$a['hlavicka'], 'katalog' => $a['katalog'], 'seo_h1' => $a['seo']['h1'], 'seo_titulok' => $a['seo']['titulok'], 'seo_popis' => $a['seo']['popis'],
         'ceny' => [['nadpis' => $a['ceny'][0]['nadpis'], 'poznamka' => '', 'r' => [['polozka' => 'Cement R 325, 25 kg', 'cena' => '4,59 €/vrece'], ['polozka' => 'Cement R 425, 25 kg', 'cena' => '5,18 €/vrece']]]]];
unset($_SESSION['nahrady']);
[$X, $e, $var] = Ulohy::akcia($D, 'cement-325-r', $post, []);
$b = $X['akcie']['akcie'][$i];
t('S1: zmenená cena nemá dátum starého cenníka', $e === null && $b['cennik'] === null && !empty($b['ceny_zadane']), (string)$e);
t('SK-1: ceny zadané v správe nemajú upozornenie „zo starého cenníka“', !Ulohy::cenyStarehoCennika($b, $X));
$st = $b; unset($st['ceny_zadane']); $st['cennik'] = 'neaktualny-test';
t('SK-1: ceny zo starého cenníka upozornenie majú', Ulohy::cenyStarehoCennika($st, $X));
$h = Vykreslenie::vykresli('akcia-telo', $b['stranka'], Zmena::sKonstantami($X));
t('S1: nad cenami „Akciové ceny (zadané …)“', str_contains(str_replace("\u{a0}", ' ', $h), 'Akciové ceny (zadané ') && str_contains(str_replace("\u{a0}", ' ', $h), '4,59 €/vrece'));
t('S2: ponuka nahradiť starú cenu vo všetkých poliach', ($_SESSION['nahrady']['pary'][0]['stara'] ?? '') === '4,42' && count($_SESSION['nahrady']['pary'][0]['kde']) >= 3);
t('S2: upozornenie na fotku letáku', (bool)array_filter($var, fn($x) => str_contains($x, 'fotke letáku')));
[$Y, $e] = Ulohy::nahradCeny($X, 'cement-325-r', $_SESSION['nahrady']['pary']);
$c = $Y['akcie']['akcie'][$i];
t('S2: stará cena nahradená v texte, štítku a textoch pre Google', $e === null && !str_contains($c['karta'] . $c['stitok'] . $c['seo']['h1'] . $c['seo']['popis'], '4,42') && str_contains($c['karta'], '4,59'), (string)$e);
$nova = ['nazov' => 'Skúšobná akcia profily', 'stitok' => 'Znížené ceny', 'karta' => 'Profily na sadrokartón za znížené ceny priamo zo skladu v Nitre, ceny s DPH.', 'na_uvode' => 1];
[$X, $e, $var, $aid] = Ulohy::akcia($D, null, $nova, []);
$k = Ulohy::index($X, $aid);
t('S5: nová akcia bez výberu nemá cudziu hlavičkovú fotku', $e === null && $X['akcie']['akcie'][$k]['hlavicka'] === null, (string)$e);
$ust = array_values(array_filter($X['akcie']['akcie'], fn($x) => ($x['ustupila_pre'] ?? null) === $aid));
[$Y, $e, $var] = Ulohy::viditelnost($X, $aid, false);
$v = $ust ? $Y['akcie']['akcie'][Ulohy::index($Y, $ust[0]['id'])] : null;
t('S4: po skrytí sa na úvod vráti akcia, ktorá ustúpila', $ust && $v['na_uvode'] && (bool)array_filter($var, fn($x) => str_contains($x, 'vráti')));
[$X, $e] = Ulohy::akcia($D, null, $nova + ['nazov' => 'x'], []);
t('S7: názov nad 45 znakov sa neoreže', str_contains((string)Ulohy::akcia($D, null, ['nazov' => 'Veľká jesenná akcia na všetky sadrokartónové dosky a profily Rigips'] + $nova, [])[1], 'teraz má 67'));
// obrázok na karte akcie (Mário 18. 11. 2026: „akcie tovaru treba vymeniť obrázky“): fotka tovaru celá, leták ostáva
$DK = Zmena::sKonstantami($D);
$ak = Vykreslenie::vykresli('akcie-index', 'akcie/index.html', $DK); $ua = Vykreslenie::vykresli('uvod-akcie', 'index.html', $DK);
t('akcie: TermoBRIK, Komín, Krytina, Fakro, Sadrokartón a Garáže majú na karte fotku tovaru (Akcie), na úvode tie z úvodu',
  substr_count($ak, 'class="thumb foto"') === 6 && str_contains($ak, 'src="../img/akcie/komin-stadreko-karta-249.webp" srcset="../img/akcie/komin-stadreko-karta-249.webp 249w, ../img/akcie/komin-stadreko-karta-497.webp 497w" sizes="(max-width:700px) 120px, 150px" alt="" loading="lazy" width="249" height="380"')
  && str_contains($ua, 'srcset="img/akcie/tehla-termobrik-karta-300.webp 300w, img/akcie/tehla-termobrik-karta-600.webp 600w"') && substr_count($ak, ' srcset=') === 6
  && str_contains($ak, 'href="../novinky/garaze-zahradne-domceky.html"><img class="thumb foto" src="../img/akcie/garaz-karta-300.webp"')
  && substr_count($ua, 'class="thumb foto"') === 4 && str_contains($ua, 'img/akcie/tehla-termobrik-karta-300.webp') && substr_count($ak, 'class="thumb"') >= 9);
t('akcie: stránka akcie TermoBRIK má hlavičku s Máriovou fotkou a leták ostal', str_contains(Vykreslenie::vykresli('hlavicka', 'akcie/pezinska-tehla-termobrik.html', $DK), 'img/kat/tehla-termobrik-1123.webp')
  && $D['akcie']['akcie'][Ulohy::index($D, 'pezinska-tehla-termobrik')]['letak']['src'] === 'img/p/1078.webp'
  && str_contains(Vykreslenie::vykresli('hlavicka', 'akcie/komin-qatro.html', $DK), '<figure class="ph-foto cela">'));
[$X, $e] = Ulohy::akcia($D, 'cement-325-r', $post, ['karta_foto' => nahraj("$VST/letak.jpg")]);
$b = $e === null ? $X['akcie']['akcie'][$i] : [];
t('akcie: nahratý obrázok na kartu = celá fotka 300 px s foto (a 600 px v srcset pre telefón), leták a PDF bez zmeny', $e === null && ($b['nahlad']['foto'] ?? false) === true && $b['nahlad']['w'] === 300 && in_array($b['nahlad']['h'], [225, 400], true)
  && is_file("$WEB/" . $b['nahlad']['src']) && $b['letak'] === $a['letak'] && $b['pdf'] === $a['pdf']
  && count($b['nahlad']['sirky'] ?? []) === 2 && $b['nahlad']['sirky'][1][0] === 600 && is_file("$WEB/" . $b['nahlad']['sirky'][1][1])
  && str_contains(Vykreslenie::vykresli('akcie-index', 'akcie/index.html', Zmena::sKonstantami($X)), ', ../' . $b['nahlad']['sirky'][1][1] . ' 600w" sizes=')
  && str_contains(Vykreslenie::vykresli('akcie-index', 'akcie/index.html', Zmena::sKonstantami($X)), '<img class="thumb foto" src="../' . $b['nahlad']['src'] . '"'), (string)$e);
[$X2, $e] = Ulohy::akcia($X, 'cement-325-r', ['verzia' => $b['verzia'] ?? 0, 'letak_zmazat' => 1] + $post, []);
$c = $e === null ? $X2['akcie']['akcie'][$i] : [];
t('akcie: zmazanie letáku obrázok na karte nezmaže', $e === null && $c['letak'] === null && ($c['nahlad'] ?? null) === $b['nahlad'], (string)$e);
[$X3, $e] = Ulohy::akcia($X, 'cement-325-r', ['verzia' => $b['verzia'] ?? 0, 'letak_foto_test' => 1] + $post, ['letak_foto' => nahraj("$VST/letak.jpg")]);
t('akcie: nový leták obrázok na karte neprepíše', $e === null && ($X3['akcie']['akcie'][$i]['nahlad'] ?? null) === $b['nahlad'] && $X3['akcie']['akcie'][$i]['letak'] !== $a['letak'], (string)$e);
[$X4, $e] = Ulohy::akcia($X, 'cement-325-r', ['verzia' => $b['verzia'] ?? 0, 'karta_foto_zmazat' => 1] + $post, []);
t('akcie: odstránenie obrázka na karte vráti miniatúru letáku', $e === null && $X4['akcie']['akcie'][$i]['nahlad'] === ['src' => 'img/p/1100-400.webp', 'w' => 400, 'h' => $a['nahlad']['h']], (string)$e . json_encode($X4['akcie']['akcie'][$i]['nahlad'] ?? null));
$g = Ulohy::index($D, 'garaze-zahradne-domceky'); $ga = $D['akcie']['akcie'][$g];
[$X5, $e] = Ulohy::akcia($D, 'garaze-zahradne-domceky', ['nazov' => $ga['nazov'], 'stitok' => $ga['stitok'], 'karta' => $ga['karta'], 'verzia' => $ga['verzia']], ['karta_foto' => nahraj("$VST/letak.jpg")]);
t('akcie: karta bez stránky (Garáže) dostane nový obrázok na kartu a odkaz ostane na novinku', $e === null && ($X5['akcie']['akcie'][$g]['nahlad']['foto'] ?? false) === true && $X5['akcie']['akcie'][$g]['odkaz'] === $ga['odkaz']
  && str_contains(Vykreslenie::vykresli('akcie-index', 'akcie/index.html', Zmena::sKonstantami($X5)), 'href="../novinky/garaze-zahradne-domceky.html"><img class="thumb foto" src="../' . ($X5['akcie']['akcie'][$g]['nahlad']['src'] ?? '-')), (string)$e);
t('D4: zariadenie zrozumiteľne', Ui::zariadenie('Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1') === 'iPhone – Safari'
   && Ui::zariadenie('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36') === 'Počítač Windows – Chrome');

echo "Akcie, ceny a zoznam zmien: údaje z balíka (iné poradie kľúčov), zmena len v údajoch, rovnaké nadpisy, veľké písmená\n";
$_SESSION = ['ucet' => 'Mário'];
if (Zmena::koncept()) Zmena::zahodKoncept();
$D = Zmena::zive(); $K = Nastavenie::konstanty();
$nb = fn(string $x) => str_replace("\u{a0}", ' ', $x);
// formulár akcie tak, ako ho pošle prehliadač bez jedinej zmeny: polia v poradí formulára, katalóg v poradí katalógu
$formular = fn(array $a) => ['nazov' => $a['nazov'], 'stitok' => in_array($a['stitok'], Ulohy::STITKY, true) ? $a['stitok'] : 'vlastny', 'stitok_vlastny' => $a['stitok'], 'karta' => $a['karta'], 'verzia' => $a['verzia'],
    'na_uvode' => $a['na_uvode'] ? '1' : '', 'hlavicka' => $a['hlavicka'] ?: 'bez', 'katalog' => array_values(array_filter(array_keys($K['nazvy']), fn($p) => in_array($p, $a['katalog'], true))),
    'plati_do' => (string)($a['plati_do'] ?? ''), 'seo_h1' => $a['seo']['h1'], 'seo_titulok' => $a['seo']['titulok'], 'seo_popis' => $a['seo']['popis'], 'pdf_datum' => date('Y-m-d'),
    'ceny' => array_map(fn($tb) => ['nadpis' => $tb['nadpis'], 'r' => array_merge(array_map(fn($r) => ['polozka' => $r[0], 'cena' => $r[1]], $tb['riadky']), [['polozka' => '', 'cena' => '']]), 'poznamka' => $tb['poznamka']], $a['ceny'])];
$telo = fn(array $X, string $id) => $nb(Vykreslenie::vykresli('akcia-telo', $X['akcie']['akcie'][Ulohy::index($X, $id)]['stranka'], Zmena::sKonstantami($X)));
// ZA-1: uloženie akcie bez zmeny cien nesmie tabuľke cien zobrať dátum cenníka (údaje z balíka majú kľúče v inom poradí než formulár)
$sCenami = 0; $zleCeny = []; $zleVety = []; $zleUdaje = []; $zleVar = [];
foreach ($D['akcie']['akcie'] as $i => $a) {
    if (!$a['stranka']) continue;
    [$X, $e, $var] = Ulohy::akcia($D, $a['id'], $formular($a), []);
    $b = $X['akcie']['akcie'][$i];
    if ($a['ceny']) $sCenami++;
    if ($e !== null || ($b['cennik'] ?? null) !== ($a['cennik'] ?? null) || !empty($b['ceny_zadane']) || $b['ceny'] !== $a['ceny']) $zleCeny[] = $a['id'];
    if ($var) $zleVar[] = $a['id'] . ': ' . $var[0];
    if (Rozdiel::vety($D, $X)) $zleVety[] = $a['id'] . ': ' . implode(' | ', Rozdiel::vety($D, $X));
    if (!method_exists('Zmena', 'menaUdaje') || Zmena::menaUdaje(['data' => $X])) $zleUdaje[] = $a['id'];
}
t("ZA-1: uloženie akcie bez zmeny cien nechá tabuľke cien dátum cenníka (akcií s cenami: $sCenami)", $sCenami >= 10 && !$zleCeny, implode(', ', $zleCeny));
t('ZA-1: bez zmeny cien nepríde upozornenie na cenu na fotke letáku ani iné', !$zleVar, implode(' ; ', array_slice($zleVar, 0, 3)));
t('ZA-7: uloženie akcie bez zmeny nemá v zozname „Čo sa zmení“ nič (ani „texty pre Google“)', !$zleVety, implode(' ; ', array_slice($zleVety, 0, 3)));
t('ZA-2: formulár akcie odoslaný bez zmeny údaje nemení (ani poradie tovaru v katalógu)', !$zleUdaje, implode(', ', $zleUdaje));
$ik = Ulohy::index($D, 'komin-qatro'); $ak = $D['akcie']['akcie'][$ik];
[$X, $e, $var] = Ulohy::akcia($D, 'komin-qatro', ['stitok' => 'Znížené ceny', 'karta' => $ak['karta'] . ' Platí do vypredania zásob.', 'plati_do' => ((int)date('Y') + 1) . '-03-31'] + $formular($ak), []);
$bk = $X['akcie']['akcie'][$ik] ?? [];
t('ZA-1: zmena textu, štítku a dátumu „Platí do“ nechá nad cenami odkaz na cenník, nie „zadané dnes“', $e === null && $bk['cennik'] === $ak['cennik'] && empty($bk['ceny_zadane'])
  && str_contains($telo($X, 'komin-qatro'), 'Cenník akcií z ') && !str_contains($telo($X, 'komin-qatro'), 'Akciové ceny (zadané') && substr_count($telo($X, 'komin-qatro'), '<tr><td>') === substr_count($telo($D, 'komin-qatro'), '<tr><td>'), (string)$e);
// nový cenník s voľbou „Zatiaľ ich skryť“ skryje ceny aj pri akcii, ktorú majiteľ predtým upravil (len text)
[$C, $e] = Ulohy::cennik($X, ['datum' => date('Y-m-d'), 'tabulky' => 'skryt'], ['cennik_pdf' => nahraj("$VST/letak.pdf", 'application/pdf')]);
$ck = $e === null ? $C['akcie']['akcie'][$ik] : [];
t('ZA-1: po novom cenníku („Zatiaľ ich skryť“) sú ceny upravenej akcie skryté ako pri ostatných', $e === null && Ulohy::cenyStarehoCennika($ck, $C)
  && !str_contains($telo($C, 'komin-qatro'), '<tr><td>') && str_contains($telo($C, 'komin-qatro'), 'Aktuálne ceny nájdete v cenníku akcií (PDF).') && !str_contains($telo($C, 'betonove-tvarnice'), '<tr><td>'), (string)$e);
[$P, $e] = $e === null ? Ulohy::akcia($C, 'komin-qatro', ['ceny_potvrdit' => '1'] + $formular($ck), []) : [$C, $e];
$pk = $P['akcie']['akcie'][$ik];
t('ZA-1: „Ceny platia aj podľa nového cenníka“ dá tabuľke dátum nového cenníka, nie „zadané dnes“', $e === null && $pk['cennik'] === $C['cennik']['aktualny'] && $pk['cennik'] !== $ak['cennik'] && empty($pk['ceny_zadane'])
  && substr_count($telo($P, 'komin-qatro'), '<tr><td>') === count($ak['ceny'][0]['riadky']) && str_contains($telo($P, 'komin-qatro'), 'Cenník akcií z ' . Kontrola::datum(date('Y-m-d'))), (string)$e);
// premenovanie akcie z balíka: upozornenie, že nadpis a texty pre Google ostali pôvodné (porovnanie bez poradia kľúčov)
[, $e, $var] = Ulohy::akcia($D, 'komin-qatro', ['nazov' => 'Komín Stadreko nový'] + $formular($ak), []);
t('CK-4: po zmene názvu akcie z balíka príde upozornenie na časť „Ďalšie nastavenia“', $e === null && (bool)array_filter($var, fn($x) => str_contains($x, 'Zmenili ste názov akcie') && str_contains($x, '„Ďalšie nastavenia“')), (string)$e . implode(' | ', $var));

// ZA-2: zmena, ktorá mení len údaje (dátum „Platí do“ skrytej akcie: jej stránka má len vetu, že akcia skončila, a na kartách
// nie je), sa dá uložiť a zoznam zmien ju pomenuje (dátum viditeľnej akcie je od fázy 2 na webe, „Akcia platí do …“)
[$X] = Ulohy::viditelnost($D, 'ytong', false); Zmena::ulozKoncept($X, 'Skrytie akcie'); Zmena::priprav(); Zmena::zverejni(); $D = Zmena::zive();
$iy = Ulohy::index($D, 'ytong'); $ay = $D['akcie']['akcie'][$iy]; $do = ((int)date('Y') + 1) . '-12-15';
[$X, $e] = Ulohy::akcia($D, 'ytong', ['plati_do' => $do] + $formular($ay), []);
$veta = 'Akcia „' . $ay['nazov'] . '“: platí do 15. 12. ' . ((int)date('Y') + 1);
t('ZA-2: zoznam „Čo sa zmení“ má pri zmene dátumu „Platí do“ práve jednu vetu', $e === null && Rozdiel::vety($D, $X) === [$veta], implode(' | ', Rozdiel::vety($D, $X)));
t('ZA-2: koncept len s dátumom „Platí do“', Zmena::ulozKoncept($X, 'Akcia: ' . $ay['nazov'], ['akcia', ['id' => 'ytong']]) === null);
$r = Zmena::priprav(); $pocetZaloh = count(Zmena::zalohy());
t('ZA-2: náhľad nemení žiadnu stránku webu, ale zmenu údajov pozná (tlačidlo Uložiť zmenu)', !$r['chyby'] && $r['zmenene'] === [] && method_exists('Zmena', 'menaUdaje') && Zmena::menaUdaje(Zmena::koncept()) && Zmena::nahladLenUdaje(), implode(' | ', $r['chyby']) . ' ' . count($r['zmenene']));
$e = Zmena::zverejni(); $zal = Zmena::zalohy();
t('ZA-2: uloženie prejde, dátum je v údajoch, web sa nezmenil a História má záznam so zmenou', $e === null && Zmena::zive()['akcie']['akcie'][$iy]['plati_do'] === $do && !Zmena::koncept() && !Zmena::stavWebu()['rozdielne']
  && count($zal) === $pocetZaloh + 1 && ($zal[0]['zmeny'] ?? []) === [$veta], (string)$e);
// späť: História vráti aj zmenu, ktorá sa týkala len údajov
t('ZA-2: zmena len v údajoch sa dá v Histórii vrátiť', Zmena::vratit($zal[0]['id']) === null && Zmena::priprav()['zmenene'] === [] && method_exists('Zmena', 'menaUdaje') && Zmena::menaUdaje(Zmena::koncept())
  && Rozdiel::vety(Zmena::zive(), Zmena::koncept()['data']) === ['Akcia „' . $ay['nazov'] . '“: bez dátumu „Platí do“'] && Zmena::zverejni() === null && Zmena::zive()['akcie']['akcie'][$iy]['plati_do'] === null);
if (Zmena::koncept()) Zmena::zahodKoncept();
[$X] = Ulohy::viditelnost(Zmena::zive(), 'ytong', true); Zmena::ulozKoncept($X, 'Zobrazenie akcie'); Zmena::priprav(); Zmena::zverejni();
$D = Zmena::zive(); $ay = $D['akcie']['akcie'][$iy];

// ZA-7: obrázok na karte akcie je v zozname zmien (nahratie aj odstránenie), texty pre Google len keď sa zmenili
$ip = Ulohy::index($D, 'porfix'); $ap = $D['akcie']['akcie'][$ip]; $np = '„' . $ap['nazov'] . '“';
[$X, $e] = Ulohy::akcia($D, 'porfix', $formular($ap), ['karta_foto' => nahraj("$VST/letak.jpg")]);
t('ZA-7: nahratý obrázok na kartu akcie je v zozname zmien (a nič iné)', $e === null && Rozdiel::vety($D, $X) === ["Akcia $np: nový obrázok na karte"], (string)$e . implode(' | ', Rozdiel::vety($D, $X)));
[$Y, $e] = $e === null ? Ulohy::akcia($X, 'porfix', ['karta_foto_zmazat' => '1'] + $formular($X['akcie']['akcie'][$ip]), []) : [$X, $e];
t('ZA-7: odstránený obrázok na karte je v zozname zmien', $e === null && Rozdiel::vety($X, $Y) === ["Akcia $np: " . ($ap['letak'] ? 'na karte bude znova leták' : 'bez obrázka na karte')] && Rozdiel::vety($D, $Y) === [], (string)$e . implode(' | ', Rozdiel::vety($X, $Y)));
[$X, $e] = Ulohy::akcia($D, 'porfix', ['seo_popis' => 'Tvárnice a priečkovky Porfix v akcii v Stavebninách Richtárik v Nitre. Skúšobný popis pre vyhľadávač, ktorý overuje zoznam zmien.'] + $formular($ap), []);
t('ZA-7: zmenený popis pre Google v zozname zmien ostáva', $e === null && Rozdiel::vety($D, $X) === ["Akcia $np: to, ako ju ukáže Google"], (string)$e . implode(' | ', Rozdiel::vety($D, $X)));
// nadpis nad tabuľkou cien sa mení aj bez zmeny cien (iná poznámka pod tabuľkou; potvrdenie cien po novom cenníku): zoznam to povie
$fk = $formular($ak); $fk['ceny'][0]['poznamka'] = 'Komín sa dá vyskladať aj v inej výške, cenu vám spočítame.';
[$X, $e] = Ulohy::akcia($D, 'komin-qatro', $fk, []);
t('ZA-7: zmena poznámky pod tabuľkou cien – zoznam povie, že nad cenami bude „zadané dnes“', $e === null && Rozdiel::vety($D, $X) === ['Akcia „' . $ak['nazov'] . '“: nad cenami bude „Akciové ceny (zadané ' . date('j. n. Y') . ')“ namiesto odkazu na cenník'], (string)$e . implode(' | ', Rozdiel::vety($D, $X)));
t('ZA-7: potvrdenie cien po novom cenníku je v zozname zmien', Rozdiel::vety($C, $P) === ['Akcia „' . $ak['nazov'] . '“: ceny platia aj podľa cenníka z ' . Kontrola::datum(date('Y-m-d'))], implode(' | ', Rozdiel::vety($C, $P)));
$dni = []; foreach ($D['firma']['hodiny'] as $sk) foreach ($sk['dni'] as $d) $dni[$d] = ['otvorene' => 1, 'od' => $sk['od'], 'do' => $sk['do']];
[$H, $e] = Ulohy::hodiny($D, ['den' => $dni]);
t('ZA-7: otváracie hodiny odoslané bez zmeny nie sú v zozname zmien', $e === null && Rozdiel::vety($D, $H) === [] && method_exists('Zmena', 'menaUdaje') && !Zmena::menaUdaje(['data' => $H]), implode(' | ', Rozdiel::vety($D, $H)));
t('porovnanie údajov: poradie kľúčov nerozhoduje, poradie zoznamu a hodnoty áno', method_exists('Pomocne', 'rovnake') && Pomocne::rovnake(['a' => 1, 'b' => ['x' => [1, 2], 'y' => null]], ['b' => ['y' => null, 'x' => [1, 2]], 'a' => 1])
  && !Pomocne::rovnake(['a' => [1, 2]], ['a' => [2, 1]]) && !Pomocne::rovnake(['a' => '1'], ['a' => 1]) && !Pomocne::rovnake(['a' => null], ['a' => '']));

// CK-4: nová akcia s názvom, aký už má iná viditeľná akcia – chyba sa ukáže hneď pri jej vytvorení a rada povie, čo pomôže
[$X, $e, , $nid] = Ulohy::akcia($D, null, ['nazov' => $ap['nazov'], 'stitok' => 'Akciová cena', 'karta' => 'Nový leták na tvárnice a priečkovky, ceny s DPH platia do vypredania zásob.'], []);
t('CK-4: príprava – nová akcia s rovnakým názvom dostane vlastnú adresu', $e === null && $nid === 'porfix-2' && Zmena::ulozKoncept($X, 'Nová akcia: ' . $ap['nazov'], ['akcia', ['id' => $nid]]) === null, (string)$e);
$r = Zmena::priprav(); $rovnake = array_values(array_filter($r['chyby'], fn($x) => str_starts_with($x, 'Rovnaký ')));
t('CK-4: rovnaký nadpis novej a starej akcie zastaví už prvý náhľad', in_array('akcie/porfix-2.html', $r['nove'], true) && (bool)array_filter($rovnake, fn($x) => str_contains($x, 'Rovnaký nadpis „' . $ap['seo']['h1'] . '“')), implode(' | ', $r['chyby']));
t('CK-4: rada povie, čo naozaj pomôže (pole v časti „Ďalšie nastavenia“ alebo skrytie), nie „Zmeňte názov“', $rovnake && !array_filter($rovnake, fn($x) => str_contains($x, 'Zmeňte názov.') || !str_contains($x, '„Ďalšie nastavenia“') || !str_contains($x, 'skryte'))
  && (bool)array_filter($rovnake, fn($x) => str_contains($x, 'pole „Nadpis stránky“')), implode(' | ', $rovnake));
$in = Ulohy::index($X, $nid); $an = $X['akcie']['akcie'][$in];
[$Y, $e] = Ulohy::akcia($X, $nid, ['seo_h1' => 'Porfix nový leták v akcii', 'seo_titulok' => 'Porfix nový leták v akcii'] + $formular($an), []);
t('CK-4: po prepísaní polí Nadpis stránky a Názov pre Google náhľad prejde', $e === null && Zmena::ulozKoncept($Y, 'Nová akcia: ' . $ap['nazov']) === null && !array_filter(Zmena::priprav()['chyby'], fn($x) => str_starts_with($x, 'Rovnaký ')), (string)$e . implode(' | ', Zmena::priprav()['chyby']));
[$Y, $e] = Ulohy::viditelnost($X, 'porfix', false);
t('CK-4: pomôže aj skrytie staršej akcie', $e === null && Zmena::ulozKoncept($Y, 'Skryť: ' . $ap['nazov']) === null && !array_filter(Zmena::priprav()['chyby'], fn($x) => str_starts_with($x, 'Rovnaký ')), (string)$e . implode(' | ', Zmena::priprav()['chyby']));
Zmena::zahodKoncept();
$pn = ['nazov' => 'Dlažba Holland nové farby', 'popis' => 'Skúšobná novinka s názvom, aký má aj iná novinka, len na overenie správy webu.', 'text' => 'Odsek skúšobnej novinky.'];
[$X, $e] = Obsah::novinka($D, null, $pn, []); [$X, $e2, , $nid] = $e === null ? Obsah::novinka($X, null, $pn, []) : [$X, $e, [], ''];
Zmena::ulozKoncept($X, 'Nová novinka'); $r = Zmena::priprav(); Zmena::zahodKoncept();
$rovnake = array_values(array_filter($r['chyby'], fn($x) => str_starts_with($x, 'Rovnaký ')));
t('CK-4: dve nové novinky s rovnakým názvom – chyba pri prvom náhľade s radou zmeniť názov novinky', $e === null && $e2 === null && $nid === 'dlazba-holland-nove-farby-2' && count($rovnake) === 3
  && !array_filter($rovnake, fn($x) => !str_contains($x, 'Zmeňte názov') || !str_contains($x, 'jednej z týchto noviniek, alebo jednu z nich skryte.') || str_contains($x, 'Ďalšie nastavenia')), (string)$e . (string)$e2 . implode(' | ', $r['chyby']));

// OD-10: cena s medzerou alebo pevnou medzerou medzi tisíckami
t('OD-10: cena s medzerou medzi tisíckami sa prijme („1 250“, „1 250,50 €“, „12 500 €/t“)', Ulohy::normalizujCenu('1 250') === '1250 €' && Ulohy::normalizujCenu('1 250 €') === '1250 €' && Ulohy::normalizujCenu('1 250,50 €') === '1250,50 €'
  && Ulohy::normalizujCenu('12 500 €/t') === '12500 €/t' && Ulohy::normalizujCenu('1 250.5 eur') === '1250,5 €', json_encode(Ulohy::normalizujCenu('1 250,50 €')));
t('OD-10: cena s pevnou medzerou (skopírovaná z cenníka) sa prijme', Ulohy::normalizujCenu("1\u{a0}250\u{a0}€") === '1250 €' && Ulohy::normalizujCenu("1\u{202f}250,50\u{a0}€/paleta") === '1250,50 €/paleta' && Ulohy::normalizujCenu("4,42\u{a0}€/vrece") === '4,42 €/vrece');
t('OD-10: čo nie je cena, ostáva odmietnuté („1 25 €“, „12 3456“, „12,50 € s DPH“, sedemmiestne číslo; „od 12 €“ je od fázy 2 cena)', Ulohy::normalizujCenu('1 25 €') === null && Ulohy::normalizujCenu('12 3456') === null && Ulohy::normalizujCenu('12,50 € s DPH') === null
  && Ulohy::normalizujCenu('od 12 €') === 'od 12 €' && Ulohy::normalizujCenu('1 250 000 €') === null && Ulohy::normalizujCenu('1250') === '1250 €');
$r = Ulohy::akcia($D, 'ytong', ['ceny' => [['nadpis' => 'Ytong', 'poznamka' => '', 'r' => [['polozka' => 'Paleta tvárnic Ytong', 'cena' => "1\u{a0}250,50 €"], ['polozka' => 'Preklad Ytong', 'cena' => '12 €/ks']]]]] + $formular($ay), []);
t('OD-10: tabuľka cien s cenou „1 250,50 €“ sa uloží', $r[1] === null && $r[0]['akcie']['akcie'][$iy]['ceny'][0]['riadky'] === [['Paleta tvárnic Ytong', '1250,50 €'], ['Preklad Ytong', '12 €/ks']], (string)$r[1]);
$r = Ulohy::akcia($D, 'ytong', ['ceny' => [['nadpis' => 'Ytong', 'poznamka' => '', 'r' => [['polozka' => 'Paleta tvárnic Ytong', 'cena' => 'od 12 € s DPH']]]]] + $formular($ay), []);
t('OD-10: odmietnutá cena dostane vetu s dôvodom a príkladom', is_string($r[1]) && str_contains($r[1], 'Paleta tvárnic Ytong') && str_contains($r[1], '1 250 €') && str_contains($r[1], 'poznámky pod tabuľkou'), (string)$r[1]);

// OD-3: text, ktorý majiteľ napíše veľkými písmenami, ostane na webe veľkými (pravidlo starých textov webu sa ho netýka)
t('OD-3: text z údajov si veľké písmená nechá', Typografia::txt('Omietky KNAUF a WEBER') === 'Omietky KNAUF a WEBER'
  && Typografia::txt('Na sklade máme omietky WEBER a KNAUF, strešné okná VELUX a FAKRO aj tehly POROTHERM.') === 'Na sklade máme omietky WEBER a KNAUF, strešné okná VELUX a FAKRO aj tehly POROTHERM.'
  && Typografia::txt('AKCIA na cement CEMEX') === 'AKCIA na cement CEMEX' && Typografia::txt('Tvárnice YTONG a PORFIX, dlažba CITY STONE DESIGN') === 'Tvárnice YTONG a PORFIX, dlažba CITY STONE DESIGN', Typografia::txt('Omietky KNAUF a WEBER') . ' | ' . Typografia::txt('Tvárnice YTONG a PORFIX'));
t('OD-3: ostatná typografia textu z údajov platí ďalej (pevná medzera pred €, m², pomlčka)', Typografia::txt('Tehly POROTHERM za 4.50 € - 12 m2') === "Tehly POROTHERM za 4,50\u{a0}€ – 12\u{a0}m²", json_encode(Typografia::txt('Tehly POROTHERM za 4.50 € - 12 m2'), JSON_UNESCAPED_UNICODE));
t('OD-3: pravidlo pre staré texty webu (mimo údajov) sa nezmenilo', Typografia::typografia('CEMENT PORTLAND 42,5 R, VÁPNO A PIESOK') === 'Cement portland 42,5 R, vápno a piesok' && Typografia::typografia('Porfix alebo PORFIX a YTONG') === 'Porfix alebo Porfix a Ytong'
  && Typografia::opravy('Tvárnice YTONG a PORFIX, dlažba CITY STONE DESIGN a Citystonedesign') === 'Tvárnice Ytong a Porfix, dlažba City Stone Design a City Stone Design', Typografia::typografia('CEMENT PORTLAND 42,5 R, VÁPNO A PIESOK') . ' | ' . Typografia::opravy('Tvárnice YTONG a PORFIX'));
[$X, $e, , $nid] = Obsah::novinka($D, null, ['nazov' => 'Omietky KNAUF a WEBER', 'popis' => 'Na sklade máme omietky WEBER a KNAUF, strešné okná VELUX a FAKRO aj tehly POROTHERM.',
    'text' => "Tehly POROTHERM, tvárnice YTONG, lepidlá BAUMIT a MAPEI.\n\nCement CEMEX a omietky HASIT máme skladom."], []);
$DKx = Zmena::sKonstantami($X);
$st = $e === null ? Zmena::vykresliSubor("novinky/$nid.html", $DKx, null) : '';
$zoz = $e === null ? Vykreslenie::vykresli('novinky-index', 'novinky/index.html', $DKx) : '';
// len to, čo sa skladá z údajov tejto novinky (bez lišty a päty stránky), bez adresy stránky (tá je vždy malými písmenami)
$oblasti = str_replace($nid, '', implode("\n", array_column(Vykreslenie::oblasti_v($st), 1)) . (preg_match('#<a class="nov"(?:(?!</a>).)*Omietky KNAUF a WEBER(?:(?!</a>).)*</a>#su', $zoz, $mk) ? $mk[0] : ''));
$male = array_values(array_filter(['knauf', 'weber', 'porotherm', 'mapei', 'cemex', 'hasit', 'Velux', 'Fakro', 'Ytong', 'Baumit'], fn($x) => str_contains($oblasti, $x)));
t('OD-3: novinka napísaná s veľkými písmenami ich má na stránke (nadpis, popis, text, údaje pre Google) aj na karte v Novinkách', $e === null && !$male
  && str_contains($st, '<h1><span class="dr"><span>Omietky KNAUF a WEBER</span></span></h1>') && str_contains($st, 'omietky WEBER a KNAUF, strešné okná VELUX a FAKRO aj tehly POROTHERM')
  && str_contains($st, 'Tehly POROTHERM, tvárnice YTONG, lepidlá BAUMIT a MAPEI.') && str_contains($st, 'Cement CEMEX a omietky HASIT') && str_contains($st, '<title>Omietky KNAUF a WEBER |') && str_contains($st, '"name": "Omietky KNAUF a WEBER"') && str_contains($st, '<meta property="og:title" content="Omietky KNAUF a WEBER |')
  && str_contains($zoz, 'Omietky KNAUF a WEBER'), (string)$e . implode(', ', $male));
[$X, $e] = Ulohy::akcia($D, 'ytong', ['karta' => 'Tvárnice YTONG a preklady POROTHERM za akciové ceny, priamo zo skladu v Nitre.'] + $formular($ay), []);
t('OD-3: text akcie s veľkými písmenami je rovnaký na karte akcie aj pod nadpisom stránky', $e === null && str_contains(Vykreslenie::vykresli('akcie-index', 'akcie/index.html', Zmena::sKonstantami($X)), 'Tvárnice YTONG a preklady POROTHERM za akciové ceny')
  && str_contains(Vykreslenie::vykresli('hlavicka', $ay['stranka'], Zmena::sKonstantami($X)), 'Tvárnice YTONG a preklady POROTHERM za akciové ceny'), (string)$e);
t('po skúškach akcií a cien: nič rozpracované, web zodpovedá údajom', !Zmena::koncept() && !Zmena::stavWebu()['rozdielne']);

echo "Kontrola servera: IIS, nahradenie stránky, ochrana priečinka údajov\n";
$bod = fn(array $body, string $id) => array_values(array_filter($body, fn($x) => $x['id'] === $id))[0] ?? ['stav' => '', 'detail' => '', 'povinne' => null];
$bezTmp = fn() => !glob(Nastavenie::w('*.tmp-*')) && !glob(Nastavenie::w('.sprava-test-*')) && !glob(Nastavenie::d('*.tmp-*'));
$ss0 = $_SERVER['SERVER_SOFTWARE'] ?? null;
$htNovy = !is_file("$WEB/.htaccess"); if ($htNovy) file_put_contents("$WEB/.htaccess", "# skúška\n");
$_SERVER['SERVER_SOFTWARE'] = 'Apache';
$ba = $bod(Prostredie::kontroly(false), 'htaccess');
t('Apache: nahratý .htaccess je v poriadku a po zverejnení platí 10 minút', $ba['stav'] === 'ok' && $ba['detail'] === 'Súbor je nahratý.' && method_exists('Prostredie', 'vetaPoZverejneni') && str_contains(Prostredie::vetaPoZverejneni(), 'najneskôr o 10 minút'));
$_SERVER['SERVER_SOFTWARE'] = 'Microsoft-IIS/10.0';
$bi = $bod(Prostredie::kontroly(false), 'htaccess');
t('IIS: .htaccess sa nehlási ako funkčný; povie, čo nefunguje a že správy sa to netýka', $bi['stav'] === 'upozornenie' && !str_contains($bi['detail'], 'Súbor je nahratý') && str_contains($bi['detail'], '.htaccess nepoužíva')
  && str_contains($bi['detail'], 'Stránka sa nenašla') && str_contains($bi['detail'], 'staré adresy') && str_contains($bi['detail'], 'starú stránku') && str_contains($bi['detail'], 'Správy webu sa to netýka'), $bi['detail']);
t('IIS: riadok o .htaccess je len informácia, nič neblokuje', $bi['povinne'] === false && Prostredie::suhrn([$bi])['pripravene']);
t('IIS: po zverejnení sa nesľubuje 10 minút, radí sa načítať stránku znova', method_exists('Prostredie', 'vetaPoZverejneni') && !str_contains(Prostredie::vetaPoZverejneni(), '10 minút') && str_contains(Prostredie::vetaPoZverejneni(), 'nenačíta znova'));
if ($ss0 === null) unset($_SERVER['SERVER_SOFTWARE']); else $_SERVER['SERVER_SOFTWARE'] = $ss0;
if ($htNovy) unlink("$WEB/.htaccess");
t('server bez hlavičiek kešu (ani Apache, ani .htaccess): 10 minút sa nesľubuje', method_exists('Prostredie', 'vetaPoZverejneni') && !str_contains(Prostredie::vetaPoZverejneni(), '10 minút'));
t('odkaz zo správy na web má číslo revízie údajov (obíde pamäť prehliadača)', method_exists('Ui', 'web') && Ui::web('index.html') === '../index.html?v=' . Zmena::zive()['verzia']['revizia'] && Zmena::zive()['verzia']['revizia'] > 1);
// nahradenie existujúcej stránky jej vlastnou kópiou: obsah aj čas zmeny ostanú, dočasný súbor nezostane
$f404 = Nastavenie::w('404.html'); $h404 = hash_file('sha256', $f404); touch($f404, 1700000000); clearstatcache(); $ino = fileinode($f404);
$nahr = method_exists('Ulozisko', 'skusNahradit') && Ulozisko::skusNahradit($f404); clearstatcache();
t('nahradenie stránky: obsah aj čas zmeny ostali, súbor je naozaj nahradený, bez dočasných súborov', $nahr && hash_file('sha256', $f404) === $h404 && filemtime($f404) === 1700000000 && (DIRECTORY_SEPARATOR !== '/' || fileinode($f404) !== $ino) && $bezTmp());
$ino = fileinode($f404);
$body = Prostredie::kontroly(false); $bz = $bod($body, 'zapis'); clearstatcache();
t('kontrola servera: zápis v poriadku, skúšobná stránka nahradená sama sebou (obsah aj čas ostali)', $bz['stav'] === 'ok' && hash_file('sha256', $f404) === $h404 && filemtime($f404) === 1700000000 && (DIRECTORY_SEPARATOR !== '/' || fileinode($f404) !== $ino) && $bezTmp());
Ulozisko::resetPocitadla(); Ulozisko::$zlyhajPri = 1;   // nahradenie stránky zlyhá (ako na Windows bez práva mazať cudzí súbor)
$body = Prostredie::kontroly(false); $bz = $bod($body, 'zapis');
Ulozisko::$zlyhajPri = 0; clearstatcache();
t('kontrola servera: keď sa stránka nedá nahradiť, povie to jasne a zastaví (web ostal, bez dočasných súborov)', $bz['stav'] === 'chyba' && $bz['povinne'] === true && str_contains($bz['detail'], 'nevie nahradiť') && str_contains($bz['detail'], '404.html')
  && !Prostredie::suhrn($body)['pripravene'] && hash_file('sha256', $f404) === $h404 && $bezTmp(), $bz['detail']);
// web.config priečinka údajov (IIS): zákaz nezávislý od mena priečinka v adrese; starý súbor sa nahradí sám
$wc = Nastavenie::d('web.config'); $x = file_get_contents($wc); $dx = new DOMDocument(); $meno = basename(Nastavenie::d());
t('údaje: web.config nepovolí žiadnu príponu ani metódu (nezávisle od mena priečinka) a zákazy podľa mena ostali', @$dx->loadXML($x) && str_contains($x, '<fileExtensions allowUnlisted="false">') && str_contains($x, '<add fileExtension="." allowed="false" />')
  && str_contains($x, '<verbs allowUnlisted="false">') && !str_contains($x, 'allowed="true"') && str_contains($x, '<add accessType="Deny" users="*" />') && str_contains($x, '<add segment="' . $meno . '" />'));
$stary = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <security>\n      <authorization>\n        <remove users=\"*\" roles=\"\" verbs=\"\" />\n        <add accessType=\"Deny\" users=\"*\" />\n      </authorization>\n      <requestFiltering>\n        <hiddenSegments>\n          <remove segment=\"$meno\" />\n          <add segment=\"$meno\" />\n        </hiddenSegments>\n      </requestFiltering>\n    </security>\n  </system.webServer>\n</configuration>\n";
file_put_contents($wc, $stary); Nastavenie::ochranData();
t('údaje: web.config zo staršej verzie správy sa pri ďalšej požiadavke sám nahradí novým', file_get_contents($wc) === $x && $x !== $stary && $bezTmp());
unlink($wc); mkdir($wc); file_put_contents("$wc/x", 'x');   // súbor sa nedá nahradiť (na jeho mieste je priečinok)
$vynimka = null; try { Nastavenie::ochranData(); } catch (Throwable $ex) { $vynimka = $ex; }
t('údaje: keď sa web.config nedá zapísať, správa beží ďalej a nenechá dočasný súbor', $vynimka === null && is_dir($wc) && $bezTmp());
unlink("$wc/x"); rmdir($wc); Nastavenie::ochranData();
t('údaje: chýbajúci web.config sa doplní', is_file($wc) && file_get_contents($wc) === $x);

echo "Zverejnenie: pravdivé vrátenie, História len s hotovými zmenami, dve zariadenia, kontakt z balíka\n";
$_SESSION = ['ucet' => 'Mário'];
if (Zmena::koncept()) Zmena::zahodKoncept();
$maHacik = property_exists('Ulozisko', 'zamknute');   // skúšobný háčik „súbor drží iný proces“ (Windows)
if (property_exists('Ulozisko', 'cakanie')) Ulozisko::$cakanie = 1000;   // medzi pokusmi 1 ms namiesto 200 ms
$zurnalF = Nastavenie::d('zurnal.json'); $konceptF = Nastavenie::d('koncept/navrh.json');
$oznam = fn() => method_exists('Zmena', 'oznam') ? Zmena::oznam() : null;
$sobota = fn(array $D) => array_values(array_filter($D['firma']['hodiny'], fn($s) => in_array(6, $s['dni'], true)))[0]['do'] ?? null;
$hodiny = function (string $soDo, ?array $D = null): array {   // údaje so zmenenou sobotou
    $den = []; foreach ([1, 2, 3, 4, 5] as $d) $den[$d] = ['otvorene' => 1, 'od' => '07:00', 'do' => '16:00']; $den[6] = ['otvorene' => 1, 'od' => '07:00', 'do' => $soDo];
    [$H, $e] = Ulohy::hodiny($D ?? Zmena::zive(), ['den' => $den]); if ($e) throw new RuntimeException($e);
    return $H;
};
$odtlacky = function (array $cesty): array { $o = []; foreach ($cesty as $p) { clearstatcache(true, Nastavenie::w($p)); $o[$p] = is_file(Nastavenie::w($p)) ? hash_file('sha256', Nastavenie::w($p)) : null; } return $o; };
$priecinkyZaloh = fn() => count(glob(Nastavenie::d('zalohy/*'), GLOB_ONLYDIR) ?: []);
$zverejniVsetko = function (array $D, string $popis): ?string { if ($e = Zmena::ulozKoncept($D, $popis)) return $e; $r = Zmena::priprav(); if ($r['chyby']) return implode(' | ', $r['chyby']); return Zmena::zverejni(); };
$so0 = $sobota(Zmena::zive());

// --- vrátenie zo zálohy sa overuje; denník zápisu ostáva, kým nie je vrátené všetko (cieľ sa nedá nahradiť: je na ňom priečinok) ---
t('príprava: zverejnená zmena hodín', $zverejniVsetko($hodiny('11:15'), 'Skúška vrátenia') === null);
$zal = Zmena::zalohy()[0];
$kopie = []; foreach (['kontakt.html', 'sluzby.html'] as $p) $kopie[$p] = file_get_contents(Nastavenie::w($p));
$predK = $zal['subory']['w:kontakt.html']['pred']; $predS = $zal['subory']['w:sluzby.html']['pred'] ?? hash('sha256', $kopie['sluzby.html']);
file_put_contents(Nastavenie::w('sluzby.html'), 'POLOVICA ZÁPISU');
unlink(Nastavenie::w('kontakt.html')); mkdir(Nastavenie::w('kontakt.html')); file_put_contents(Nastavenie::w('kontakt.html/x'), 'x');
$ciele = ['w:kontakt.html' => ['ciel' => Nastavenie::w('kontakt.html'), 'tmp' => Nastavenie::w('kontakt.html') . '.tmp-x']];
if (isset($zal['subory']['w:sluzby.html'])) $ciele['w:sluzby.html'] = ['ciel' => Nastavenie::w('sluzby.html'), 'tmp' => Nastavenie::w('sluzby.html') . '.tmp-x'];
Ulozisko::zapisJson($zurnalF, ['zaloha' => $zal['id'], 'ciele' => $ciele]);
$v = Zmena::dokonciPrerusene();
t('vrátenie: súbor, ktorý sa nedá nahradiť, sa nehlási ako vrátený a denník zápisu ostáva', $v === false && is_file($zurnalF) && is_dir(Nastavenie::w('kontakt.html')), var_export($v, true));
t('vrátenie: ostatné súbory sa vrátili a nezostal dočasný súbor', (!isset($ciele['w:sluzby.html']) || hash_file('sha256', Nastavenie::w('sluzby.html')) === $predS) && !glob(Nastavenie::w('*.obnova-*')) && !glob(Nastavenie::w('*.tmp-*')));
$o1 = $oznam(); $o2 = $oznam();
t('vrátenie: kým web nie je vrátený celý, majiteľ vidí oznam na každej obrazovke (nezmizne po prečítaní)', is_array($o1) && $o1[0] === 'chyba' && str_contains($o1[1], 'nepodarilo vrátiť celý') && $o2 === $o1, json_encode($o1, JSON_UNESCAPED_UNICODE));
if (is_dir(Nastavenie::w('kontakt.html'))) { unlink(Nastavenie::w('kontakt.html/x')); rmdir(Nastavenie::w('kontakt.html')); }   // prekážka zmizla
Zmena::obnovPrerusene();
t('vrátenie: ďalšia požiadavka vrátenie dokončí (súbor overený proti stavu pred zmenou, denník zápisu zmazaný)', !is_file($zurnalF) && is_file(Nastavenie::w('kontakt.html')) && hash_file('sha256', Nastavenie::w('kontakt.html')) === $predK);
$o1 = $oznam(); $o2 = $oznam();
t('oznam po automatickej oprave: povie, že web je celý v pôvodnom stave, a ukáže sa raz', is_array($o1) && $o1[0] === 'var' && str_contains($o1[1], 'Web je celý v pôvodnom stave') && $o2 === null, json_encode($o1, JSON_UNESCAPED_UNICODE));
t('vrátenie: záloha dokončeného zverejnenia v Histórii ostala', Zmena::zalohy()[0]['id'] === $zal['id']);
foreach ($kopie as $p => $x) { if (is_dir(Nastavenie::w($p))) { @unlink(Nastavenie::w("$p/x")); @rmdir(Nastavenie::w($p)); } file_put_contents(Nastavenie::w($p), $x); }
@unlink($zurnalF);
t('príprava: web po skúške zodpovedá údajom', !Zmena::stavWebu()['rozdielne']);

// --- nepodarené zverejnenie, pri ktorom zlyhá aj vrátenie (dva „zamknuté“ súbory): pravdivá veta, denník ostáva, oprava neskôr ---
Zmena::ulozKoncept($hodiny('11:30'), 'Skúška zámkov');
$r = Zmena::priprav();
$pred = $odtlacky($r['zmenene']); $hist0 = count(Zmena::zalohy()); $prie0 = $priecinkyZaloh(); $rev0 = Zmena::zive()['verzia']['revizia'];
$fa = Nastavenie::w('sluzby.html'); $fb = Nastavenie::w('kontakt.html'); $hb = hash_file('sha256', $fb);
// sluzby.html drží iný proces stále, kontakt.html od chvíle, keď ho zverejnenie nahradilo (antivírus otvoril čerstvý súbor)
if ($maHacik) Ulozisko::$zamknute = fn(string $c) => $c === $fa || ($c === $fb && hash_file('sha256', $fb) !== $hb);
$e = $maHacik ? Zmena::zverejni() : null;
$ine = array_keys(array_diff_assoc($odtlacky($r['zmenene']), $pred));
$o1 = $oznam();
t('zlyhané vrátenie: veta netvrdí „Web ostal bez zmeny“; oznam povie, že web môže byť napoly zmenený a čo robiť', is_string($e) && !str_contains($e, 'Web ostal bez zmeny') && str_contains($e, 'nepodarilo vrátiť celý')
  && is_array($o1) && $o1[0] === 'chyba' && str_contains($o1[1], 'nový údaj') && str_contains($o1[1], 'zavolajte programátora'), (string)$e . ' | ' . json_encode($o1, JSON_UNESCAPED_UNICODE));
t('zlyhané vrátenie: zmenená ostala len stránka, ktorú sa nepodarilo vrátiť, a denník zápisu ostal', $ine === ['kontakt.html'] && is_file($zurnalF) && Zmena::zive()['verzia']['revizia'] === $rev0, implode(', ', $ine));
t('zlyhané vrátenie: nepodarený pokus nie je v Histórii', $maHacik && count(Zmena::zalohy()) === $hist0);
Zmena::obnovPrerusene();
t('zlyhané vrátenie: kým súbor drží iný proces, ďalšia požiadavka nič nepokazí a oznam trvá', $maHacik && is_file($zurnalF) && array_keys(array_diff_assoc($odtlacky($r['zmenene']), $pred)) === ['kontakt.html'] && ($oznam()[0] ?? '') === 'chyba');
$r2 = Zmena::priprav(); $e = Zmena::zverejni();
t('zlyhané vrátenie: kým web nie je vrátený celý, nič nové sa nezverejní (náhľad aj zverejnenie to povedia)', $maHacik && is_string($e) && str_contains($e, 'Najprv sa musí web vrátiť celý') && (bool)array_filter($r2['chyby'], fn($x) => str_contains($x, 'Najprv sa musí web vrátiť celý'))
  && is_file($zurnalF) && Zmena::zive()['verzia']['revizia'] === $rev0, (string)$e);
if ($maHacik) Ulozisko::$zamknute = null;
Zmena::obnovPrerusene();
t('zlyhané vrátenie: po uvoľnení súboru ďalšia požiadavka vráti celý web a denník zápisu zmaže', $maHacik && !is_file($zurnalF) && $odtlacky($r['zmenene']) === $pred && !glob(Nastavenie::w('*.obnova-*')) && !glob(Nastavenie::w('*.tmp-*')));
t('zlyhané vrátenie: záloha nepodareného pokusu sa po vrátení zmaže a majiteľ dostane oznam', $maHacik && $priecinkyZaloh() === $prie0 && count(Zmena::zalohy()) === $hist0 && str_contains((string)($oznam()[1] ?? ''), 'zmena čaká na zverejnenie'));
$r2 = Zmena::koncept() ? Zmena::priprav() : ['chyby' => ['?']];
t('zlyhané vrátenie: rozpracovaná zmena ostala a dá sa zverejniť znova', Zmena::koncept() !== null && !$r2['chyby'] && Zmena::zverejni() === null && count(Zmena::zalohy()) === $hist0 + 1 && $sobota(Zmena::zive()) === '11:30', implode(' | ', $r2['chyby']));

// --- potvrdenie zverejnenia zlyhá (denník zápisu sa nedá presunúť): zmena sa vráti celá a veta „Web ostal bez zmeny“ je overená ---
Zmena::ulozKoncept($hodiny('11:00'), 'Skúška potvrdenia');
$r = Zmena::priprav(); $pred = $odtlacky($r['zmenene']); $hist0 = count(Zmena::zalohy()); $prie0 = $priecinkyZaloh();
if ($maHacik) Ulozisko::$zamknute = function (string $c) use ($zurnalF) { clearstatcache(true, $zurnalF); return $c === $zurnalF && is_file($zurnalF); };   // denník sa dá zapísať, ale už nie presunúť
$e = $maHacik ? Zmena::zverejni() : null;
if ($maHacik) Ulozisko::$zamknute = null;
t('potvrdenie zlyhá: „Web ostal bez zmeny“ platí (všetky súbory ako pred zmenou), pokus nie je v Histórii', is_string($e) && str_contains($e, 'Web ostal bez zmeny') && $odtlacky($r['zmenene']) === $pred && !is_file($zurnalF)
  && count(Zmena::zalohy()) === $hist0 && $priecinkyZaloh() === $prie0 && $oznam() === null, (string)$e);
Zmena::zahodKoncept();

// --- nová stránka: pri vrátení sa zmaže; keď sa zmazať nedá, web nie je „bez zmeny“ ---
[$N, $e, , $nid] = Obsah::novinka(Zmena::zive(), null, ['nazov' => 'Skúšobná novinka zámky', 'popis' => 'Skúšobná novinka na overenie, že sa nová stránka pri vrátení zmaže.', 'text' => 'Jediný odsek skúšobnej novinky.'], []);
$np = 'novinky/' . $nid . '.html'; $fn = Nastavenie::w($np);
Zmena::ulozKoncept($N, 'Skúšobná novinka'); $r = Zmena::priprav(); $pred = $odtlacky($r['zmenene']);
$fs = Nastavenie::w('sitemap.xml');
if ($maHacik) Ulozisko::$zamknute = fn(string $c) => $c === $fs;   // posledný súbor webu sa nedá nahradiť
$e = $maHacik ? Zmena::zverejni() : null;
t('nová stránka: po nepodarenom zverejnení je zmazaná a „Web ostal bez zmeny“ platí', !$r['chyby'] && in_array($np, $r['nove'], true) && is_string($e) && str_contains($e, 'Web ostal bez zmeny') && !file_exists($fn) && $odtlacky($r['zmenene']) === $pred, (string)$e);
$r = Zmena::priprav();
if ($maHacik) Ulozisko::$zamknute = function (string $c) use ($fs, $fn) { clearstatcache(true, $fn); return $c === $fs || ($c === $fn && file_exists($fn)); };   // novú stránku hneď po vzniku drží iný proces
$e = $maHacik ? Zmena::zverejni() : null;
clearstatcache();
t('nová stránka, ktorá sa nedá zmazať: veta netvrdí „Web ostal bez zmeny“ a denník zápisu ostáva', is_string($e) && !str_contains($e, 'Web ostal bez zmeny') && file_exists($fn) && is_file($zurnalF), (string)$e);
if ($maHacik) Ulozisko::$zamknute = null;
Zmena::obnovPrerusene(); clearstatcache();
t('nová stránka: po uvoľnení ju ďalšia požiadavka zmaže a web je ako pred zmenou', $maHacik && !file_exists($fn) && !is_file($zurnalF) && $odtlacky($r['zmenene']) === $pred);
$oznam(); Zmena::zahodKoncept();

// --- neúplne nahratá oprava (R3-1): zverejnenie spadne chybou v kóde až po zápise (pri potvrdení), pri vrátení tiež;
//     po dokončení nahratia sa web vráti a pri cieľoch nezostane žiadny dočasný súbor ---
Zmena::ulozKoncept($hodiny('10:30'), 'Skúška pádu'); $r = Zmena::priprav(); $pred = $odtlacky($r['zmenene']);
$pad = fn() => throw new Error('Call to undefined method Ulozisko::zamknuty()');
$e = null;
if ($maHacik) {
    Ulozisko::$zamknute = function (string $c) use ($zurnalF, $pad) { clearstatcache(true, $zurnalF); if ($c === $zurnalF && is_file($zurnalF)) $pad(); return false; };
    try { Zmena::zverejni(); } catch (Throwable $x) { $e = $x; }
}
$zmenene = array_keys(array_diff_assoc($odtlacky($r['zmenene']), $pred));
$vetaPad = method_exists('Zmena', 'vetaPriChybe') ? Zmena::vetaPriChybe() : '';
t('pád pri potvrdení zverejnenia: veta nehovorí „Web sa nezmenil“, ale že sa zverejnenie nedokončilo (R3-1)', $e instanceof Error && $zmenene && is_file($zurnalF) && str_contains($vetaPad, 'nedokončilo') && !str_contains($vetaPad, 'nezmenil'), $vetaPad);
if ($maHacik) { Ulozisko::$zamknute = function (string $c) use ($pad) { $pad(); }; try { Zmena::obnovPrerusene(); } catch (Throwable $x) {} }
clearstatcache();
t('pád aj pri vrátení: dočasný súbor *.obnova-* vo webe nezostane (R3-1)', $maHacik && is_file($zurnalF) && !glob(Nastavenie::w('*.obnova-*')), implode(' ', array_map('basename', glob(Nastavenie::w('*.obnova-*')) ?: [])));
file_put_contents(Nastavenie::w('sluzby.html.obnova-0badc0de'), 'zvyšok staršej verzie'); file_put_contents(Nastavenie::w('kontakt.html.tmp-0123456789ab'), 'zvyšok');
if ($maHacik) Ulozisko::$zamknute = null;
Zmena::obnovPrerusene(); clearstatcache();
t('po dokončení nahratia: web vrátený, denník zápisu zmazaný, zvyšky *.obnova-* a *.tmp-* pri cieľoch zmazané (R3-1)', !is_file($zurnalF) && $odtlacky($r['zmenene']) === $pred && !glob(Nastavenie::w('*.obnova-*')) && !glob(Nastavenie::w('*.tmp-*')));
t('bez rozpísaného zverejnenia ostáva veta „Web sa nezmenil“', method_exists('Zmena', 'vetaPriChybe') && str_contains(Zmena::vetaPriChybe(), 'Web sa nezmenil'));
foreach (['sluzby.html.obnova-0badc0de', 'kontakt.html.tmp-0123456789ab'] as $x) @unlink(Nastavenie::w($x));
$oznam(); if (Zmena::koncept()) Zmena::zahodKoncept();

// --- História: len dokončené zverejnenia (WS-2, OD-7) ---
Zmena::ulozKoncept($hodiny('10:45'), 'Skúška Histórie'); Zmena::priprav();
$hist0 = count(Zmena::zalohy()); $prie0 = $priecinkyZaloh();
for ($i = 0; $i < 3; $i++) { Ulozisko::$zlyhajPri = 40; $e = Zmena::zverejni(); Ulozisko::$zlyhajPri = 0; }
t('História: tri nepodarené pokusy nepridajú žiadny záznam ani zálohu', is_string($e) && str_contains($e, 'Web ostal bez zmeny') && count(Zmena::zalohy()) === $hist0 && $priecinkyZaloh() === $prie0, count(Zmena::zalohy()) - $hist0 . ' záznamov navyše');
t('História: po nepodarených pokusoch sa zmena zverejní a pribudne práve jeden záznam', Zmena::zverejni() === null && count(Zmena::zalohy()) === $hist0 + 1);
$hot = Zmena::zalohy()[0]; $hd = Nastavenie::d('zalohy/' . $hot['id']);
// pokus, ktorý prerušil pád pred zápisom na web (záloha s manifestom, zverejnenie sa nedokončilo)
$idP = date('Ymd-His', time() + 5) . '-aaaaaa'; $pd = Nastavenie::d('zalohy/' . $idP); mkdir("$pd/subory", 0700, true);
foreach (glob("$hd/subory/d_data__*.json") as $x) copy($x, "$pd/subory/" . basename($x));
Ulozisko::zapisJson("$pd/manifest.json", ['id' => $idP, 'cas' => time() + 5, 'poradie' => microtime(true) + 5, 'potvrdenie' => true] + $hot);
t('História: pokus prerušený pred zápisom na web v nej nie je a nedá sa „vrátiť“', !in_array($idP, array_column(Zmena::zalohy(), 'id'), true) && Zmena::vratit($idP) === 'Záznam neexistuje.' && Zmena::koncept() === null);
if (Zmena::koncept()) Zmena::zahodKoncept();
Zmena::uprac();
t('História: záloha prerušeného pokusu sa pri upratovaní zmaže, hotové ostanú', !is_dir($pd) && is_dir($hd) && Zmena::zalohy()[0]['id'] === $hot['id']);
// záloha zapísaná staršou verziou správy (manifest bez poľa „potvrdenie“, bez presunutého denníka) platí ďalej
$idS = date('Ymd-His', time() + 6) . '-bbbbbb'; $sd = Nastavenie::d('zalohy/' . $idS); mkdir("$sd/subory", 0700, true);
foreach (glob("$hd/subory/d_data__*.json") as $x) copy($x, "$sd/subory/" . basename($x));
$stary = ['id' => $idS, 'cas' => time() + 6, 'poradie' => microtime(true) + 6] + $hot; unset($stary['potvrdenie']);
Ulozisko::zapisJson("$sd/manifest.json", $stary);
Zmena::uprac();
t('História: záloha zo staršej verzie správy ostáva v Histórii a dá sa vrátiť', Zmena::zalohy()[0]['id'] === $idS && is_dir($sd) && Zmena::vratit($idS) === null && Zmena::koncept() !== null);
Zmena::zahodKoncept(); Ulozisko::zmazStrom($sd);
// pokus, ktorý pád prerušil ešte v staršej verzii správy (jej denník zápisu a záloha bez poľa „potvrdenie“): nová verzia
// web vráti a pokus v Histórii nenechá
$idO = date('Ymd-His', time() + 7) . '-cccccc'; $od = Nastavenie::d('zalohy/' . $idO); mkdir("$od/subory", 0700, true);
$kk = file_get_contents(Nastavenie::w('kontakt.html')); copy(Nastavenie::w('kontakt.html'), "$od/subory/w_kontakt.html");
Ulozisko::zapisJson("$od/manifest.json", ['id' => $idO, 'cas' => time() + 7, 'poradie' => microtime(true) + 7, 'ucet' => 'Mário', 'popis' => ['Pokus zo staršej verzie'], 'zmeny' => [],
    'subory' => ['w:kontakt.html' => ['novy' => false, 'pred' => hash('sha256', $kk), 'po' => hash('sha256', 'x')]]]);
file_put_contents(Nastavenie::w('kontakt.html'), 'POLOVICA ZÁPISU STARŠEJ VERZIE');
Ulozisko::zapisJson($zurnalF, ['zaloha' => $idO, 'ciele' => ['w:kontakt.html' => ['ciel' => Nastavenie::w('kontakt.html'), 'tmp' => Nastavenie::w('kontakt.html') . '.tmp-x']]]);
$maPokus = in_array($idO, array_column(Zmena::zalohy(), 'id'), true);   // staršia verzia ho v Histórii ukazovala
Zmena::obnovPrerusene();
t('pokus prerušený v staršej verzii správy: web sa vráti a pokus v Histórii neostane', $maPokus && file_get_contents(Nastavenie::w('kontakt.html')) === $kk && !is_file($zurnalF) && !is_dir($od) && !in_array($idO, array_column(Zmena::zalohy(), 'id'), true));
file_put_contents(Nastavenie::w('kontakt.html'), $kk); @unlink($zurnalF); Ulozisko::zmazStrom($od); $oznam();

// --- Vrátiť v Histórii nezahodí rozpracovanú zmenu (DV-N1) ---
Zmena::ulozKoncept($hodiny('10:30'), 'Moja rozpracovaná zmena');
$e = Zmena::vratit($hot['id']); $k = Zmena::koncept();
t('Vrátiť pri rozpracovanej zmene: odmietne jasnou vetou a zmenu nechá', $e === 'Najprv zverejnite alebo zahoďte zmeny, ktoré čakajú.' && $k !== null && $k['popis'] === ['Moja rozpracovaná zmena'] && $sobota($k['data']) === '10:30', var_export($e, true));
Zmena::zahodKoncept();
t('Vrátiť bez rozpracovanej zmeny: funguje ako doteraz', Zmena::vratit($hot['id']) === null && str_starts_with(Zmena::koncept()['popis'][0], 'Vrátenie zmeny z '));
Zmena::priprav(); t('príprava: vrátenie zverejnené', Zmena::zverejni() === null);

// --- Zahodiť zmenu maže len nahrávky zahodenej zmeny (ZA-3) ---
[$G1, $e] = Obsah::galeria(Zmena::zive(), 'pridat', ['album' => 'predajna', 'popis' => 'Skúšobná fotka pred nahradením'], ['foto' => nahraj("$VST/letak.jpg")]);
$f1 = $G1['galeria']['albumy'][0]['fotky'][0]; $s1 = array_column($f1['webp'], 1);
t('príprava: fotka zverejnená', $e === null && $zverejniVsetko($G1, 'Nová fotka') === null && is_file(Nastavenie::w($s1[0])));
[$G2, $e] = Obsah::galeria(Zmena::zive(), 'nahradit', ['album' => 'predajna', 'foto' => $f1['id']], ['foto' => nahraj("$VST/letak.jpg")]);
t('príprava: fotka nahradená inou a zverejnené', $e === null && $zverejniVsetko($G2, 'Nahradená fotka') === null && !str_contains(json_encode(Zmena::zive(), JSON_UNESCAPED_SLASHES), $s1[0]));
$idN = Zmena::zalohy()[0]['id'];
[$G3, $e] = Obsah::galeria(Zmena::zive(), 'pridat', ['album' => 'predajna', 'popis' => 'Skúšobná fotka zahodenej zmeny'], ['foto' => nahraj("$VST/letak.jpg")]);
$s3 = array_column($G3['galeria']['albumy'][0]['fotky'][0]['webp'], 1);
Zmena::ulozKoncept($G3, 'Fotka, ktorá sa zahodí');
t('príprava: fotka zahadzovanej zmeny je na hostingu', is_file(Nastavenie::w($s3[0])));
Zmena::zahodKoncept();
t('Zahodiť: nahrávky zahodenej zmeny zmiznú', !array_filter($s3, fn($x) => is_file(Nastavenie::w($x))));
t('Zahodiť: fotka zverejnená skôr (dnes už odstránená, drží ju História) ostáva', count(array_filter($s1, fn($x) => is_file(Nastavenie::w($x)))) === count($s1), implode(' ', $s1));
$e = Zmena::vratit($idN); $r = Zmena::priprav();
t('Zahodiť: vrátenie odstránenia fotky v Histórii potom prejde bez chyby', $e === null && !$r['chyby'] && Zmena::zverejni() === null && str_contains(file_get_contents(Nastavenie::w('galeria/index.html')), basename($s1[0])), implode(' | ', $r['chyby']));

// --- dve zariadenia naraz (OD-5) ---
$tel = Zmena::pracovne();   // telefón prečítal pracovné údaje (nič rozpracované) a spracúva fotku
// počítač medzitým uložil zmenu hodín
Ulozisko::zapisJson($konceptF, ['data' => array_intersect_key($hodiny('14:30'), array_flip(Zmena::MENA)), 'popis' => ['Otváracie hodiny'], 'zaklad' => Zmena::zive()['verzia']['revizia'], 'ucet' => 'Mário', 'cas' => time(), 'aktivita' => time(), 'navrat' => null]);
$fid = $tel['galeria']['albumy'][0]['fotky'][0]['id'];
[$T1, $e] = Obsah::galeria($tel, 'popis', ['album' => 'predajna', 'foto' => $fid, 'popis' => 'Popis fotky upravený z telefónu'], []);
$e = Zmena::ulozKoncept($T1, 'Popis fotky v galérii'); $k = Zmena::koncept();
t('dve zariadenia: úprava zo starého stavu sa neuloží, zmena z druhého zariadenia ostane celá', is_string($e) && str_contains($e, 'Medzitým') && str_contains($e, 'Urobte úpravu znova') && $sobota($k['data']) === '14:30' && $k['popis'] === ['Otváracie hodiny'], var_export($e, true));
[$T1, $e] = Obsah::galeria(Zmena::pracovne(), 'popis', ['album' => 'predajna', 'foto' => $fid, 'popis' => 'Popis fotky upravený z telefónu'], []);
$e = Zmena::ulozKoncept($T1, 'Popis fotky v galérii'); $k = Zmena::koncept();
t('dve zariadenia: tá istá úprava urobená znova (z nového stavu) sa uloží k zmene z druhého zariadenia', $e === null && $sobota($k['data']) === '14:30' && $k['popis'] === ['Otváracie hodiny', 'Popis fotky v galérii'], var_export($e, true));
Zmena::zahodKoncept();
// počítač medzitým zmenu aj zverejnil: úprava telefónu zo starých údajov by ju potichu vrátila
$tel = Zmena::pracovne();
$pp = property_exists('Zmena', 'precitane') ? new ReflectionProperty('Zmena', 'precitane') : null;
$telStav = $pp ? $pp->getValue() : null;
t('príprava: počítač zverejnil hodiny', $zverejniVsetko($hodiny('14:30'), 'Otváracie hodiny') === null);
if ($pp) $pp->setValue(null, $telStav);   // telefón je iná požiadavka: jej stav zverejnenie počítača nezmenilo
[$T2, $e] = Obsah::galeria($tel, 'popis', ['album' => 'predajna', 'foto' => $fid, 'popis' => 'Popis fotky upravený z telefónu'], []);
$e = Zmena::ulozKoncept($T2, 'Popis fotky v galérii');
t('dve zariadenia: po cudzom zverejnení sa úprava zo starých údajov neuloží (existujúca veta), zverejnené hodiny ostanú', is_string($e) && str_starts_with($e, 'Medzitým niekto zverejnil inú zmenu.') && Zmena::koncept() === null && $sobota(Zmena::zive()) === '14:30', var_export($e, true));
// to isté podľa stavu, ktorý ukazovala obrazovka (pole _z formulára)
if (Zmena::koncept()) Zmena::zahodKoncept();
$z0 = method_exists('Zmena', 'stavUdajov') ? Zmena::stavUdajov() : null;   // obrazovka telefónu ukazuje tento stav
if ($pp) $pp->setValue(null, null);
Zmena::ulozKoncept($hodiny('13:00'), 'Otváracie hodiny');   // iné zariadenie (iná požiadavka) medzitým uložilo zmenu
$z1 = method_exists('Zmena', 'stavUdajov') ? Zmena::stavUdajov() : null;
if ($z0) Zmena::zObrazovky($z0);
[$X, ] = Obsah::galeria(Zmena::pracovne(), 'popis', ['album' => 'predajna', 'foto' => $fid, 'popis' => 'Popis fotky zo starej obrazovky'], []);
$e = Zmena::ulozKoncept($X, 'Popis fotky v galérii');
t('dve zariadenia: formulár zo starej obrazovky sa neuloží', $z0 !== null && $z0 !== $z1 && is_string($e) && str_contains($e, 'Medzitým') && Zmena::koncept()['popis'] === ['Otváracie hodiny'], var_export($e, true));
$e = Zmena::zahodKoncept();
t('dve zariadenia: Zahodiť zo starej obrazovky nezahodí zmenu, ktorú obrazovka neukazovala', is_string($e) && str_contains($e, 'Medzitým') && Zmena::koncept() !== null, var_export($e, true));
Zmena::priprav(); $e = Zmena::zverejni();
t('dve zariadenia: Zverejniť zo starej obrazovky nezverejní zmenu, ktorú náhľad neukazoval', is_string($e) && str_contains($e, 'Pozrite si náhľad znova') && Zmena::koncept() !== null && $sobota(Zmena::zive()) === '14:30', var_export($e, true));
if ($z1) Zmena::zObrazovky($z1);
t('dve zariadenia: z aktuálnej obrazovky zverejnenie prejde', $z1 !== null && Zmena::zverejni() === null && $sobota(Zmena::zive()) === '13:00');
if ($z0) Zmena::zObrazovky('nezmysel');
t('dve zariadenia: formulár bez poľa stavu (staršia obrazovka) sa neporovnáva', $zverejniVsetko($hodiny($so0), 'Otváracie hodiny späť') === null && $sobota(Zmena::zive()) === $so0);

// --- pád tesne po zverejnení: rozpracovaná zmena, ktorá už je na webe, sa uprace sama (OD-11) ---
Zmena::ulozKoncept($hodiny('10:15'), 'Skúška pádu po zverejnení'); Zmena::priprav();
$kon = file_get_contents($konceptF); $hist0 = count(Zmena::zalohy());
t('príprava: zverejnené', Zmena::zverejni() === null);
file_put_contents($konceptF, $kon);   // pád medzi potvrdením zverejnenia a zmazaním rozpracovanej zmeny
Zmena::obnovPrerusene();
$o1 = $oznam();
t('pád po zverejnení: zmena, ktorá už je na webe, neostane ako „Nezverejnené“ a je v Histórii', Zmena::koncept() === null && count(Zmena::zalohy()) === $hist0 + 1 && $sobota(Zmena::zive()) === '10:15');
t('pád po zverejnení: oznam povie, že zmena je na webe celá, a ukáže sa raz', is_array($o1) && $o1[0] === 'ok' && str_contains($o1[1], 'Zmena je na webe celá') && $oznam() === null, json_encode($o1, JSON_UNESCAPED_UNICODE));
$k = json_decode($kon, true); $k['data'] = array_intersect_key($hodiny('10:00'), array_flip(Zmena::MENA)); Ulozisko::zapisJson($konceptF, $k);   // stará zmena s inými údajmi než web
Zmena::obnovPrerusene();
t('pád po zverejnení: rozpracovaná zmena s inými údajmi než web sa sama nezmaže', Zmena::koncept() !== null && $oznam() === null);
@unlink($konceptF);
t('príprava: hodiny späť', $zverejniVsetko($hodiny($so0), 'Otváracie hodiny späť') === null && !Zmena::stavWebu()['rozdielne']);

// --- balík so starým telefónom a e-mailom nahratý cez web, kde ich majiteľ zmenil (ZO-2) ---
$F0 = Zmena::zive()['firma'];
$balik = []; foreach (Kontakt::subory() as $p) $balik[$p] = file_get_contents(Nastavenie::w($p));   // stránky tak, ako sú v balíku (starý kontakt)
[$K, $e] = Obsah::kontakt(Zmena::zive(), ['mobil' => '0905 111 222', 'pevna' => '037 111 22 33', 'email' => 'predajna@stavebniny-test.sk']);
t('príprava: zmena telefónu a e-mailu zverejnená', $e === null && $zverejniVsetko($K, 'Kontakt (telefón, e-mail)') === null);
$starePodoby = array_values(array_unique(array_column(Kontakt::pary($F0, Zmena::zive()['firma']), 0)));
$vyskyty = function () use ($starePodoby): array { $n = 0; $s = []; foreach (Kontakt::subory() as $p) { $t = file_get_contents(Nastavenie::w($p)); $c = 0; foreach ($starePodoby as $x) $c += substr_count($t, $x); if ($c) { $n += $c; $s[] = $p; } } return [$n, $s]; };
t('príprava: po zmene nie je starý kontakt nikde na webe', $vyskyty()[0] === 0 && !Zmena::stavWebu()['rozdielne'], $vyskyty()[0] . ' výskytov');
foreach ($balik as $p => $x) file_put_contents(Nastavenie::w($p), $x);   // niekto nahral balík znova
[$n0, $s0] = $vyskyty();
t('balík so starým kontaktom: správa rozdiel vidí', $n0 > 500 && count(Zmena::stavWebu()['rozdielne']) > 50, "$n0 výskytov");
$e = Zmena::ulozKoncept(Zmena::zive(), 'Obnovenie webu podľa uložených údajov'); $r = Zmena::priprav();
t('balík so starým kontaktom: „Vrátiť na web moje zmeny“ zverejnené bez chýb', $e === null && !$r['chyby'] && count($r['zmenene']) >= count($s0) && Zmena::zverejni() === null, implode(' | ', $r['chyby']));
[$n1, $s1] = $vyskyty();
t('balík so starým kontaktom: po obnovení nie je starý telefón ani e-mail nikde, ani mimo označených oblastí', $n1 === 0, "$n1 výskytov v " . count($s1) . ' súboroch (napr. ' . implode(', ', array_slice($s1, 0, 3)) . ')');
t('balík so starým kontaktom: web zodpovedá údajom a ďalšie obnovenie už nič nemení', !Zmena::stavWebu()['rozdielne'] && Zmena::ulozKoncept(Zmena::zive(), 'Obnovenie webu podľa uložených údajov') === null && Zmena::priprav()['zmenene'] === []);
Zmena::zahodKoncept();
// starý kontakt len mimo oblastí (oblasti stránky sedia s údajmi): kontrola webu to musí vidieť, upozornenie nesmie zmiznúť
$DKn = Zmena::sKonstantami(Zmena::zive());
$cista = file_get_contents(Nastavenie::w('kontakt.html'));
$mimo = Vykreslenie::prepis($balik['kontakt.html'], 'kontakt.html', $DKn);
file_put_contents(Nastavenie::w('kontakt.html'), $mimo);
$maStare = (bool)array_filter($starePodoby, fn($x) => str_contains($mimo, $x));
t('starý kontakt mimo oblastí: kontrola webu ho hlási (upozornenie na Domove nezmizne)', $maStare && Vykreslenie::prepis($mimo, 'kontakt.html', $DKn) === $mimo && in_array('kontakt.html', Zmena::stavWebu()['rozdielne'], true));
// každé ďalšie zverejnenie (aj inej zmeny) starý kontakt mimo oblastí nahradí
$X = Zmena::zive(); $uvod0 = $X['texty']['sluzby_uvod']; $X['texty']['sluzby_uvod'] = 'Skúšobná veta Služieb pri starom kontakte: poradíme, spočítame spotrebu a tovar dovezieme.';
Zmena::ulozKoncept($X, 'Texty stránok'); $r = Zmena::priprav();
$nk = (string)Zmena::stagingSubor('kontakt.html');
t('starý kontakt mimo oblastí: ďalšie zverejnenie ho nahradí novým', !$r['chyby'] && in_array('kontakt.html', $r['zmenene'], true) && $nk !== '' && !array_filter($starePodoby, fn($x) => str_contains($nk, $x)) && Pomocne::bezCr($nk) === Pomocne::bezCr($cista) && Zmena::zverejni() === null && !Zmena::stavWebu()['rozdielne']);
// starý telefón napísaný v texte (údaje sú pravda): v označenej oblasti ostane, správa ho neprepíše ani nehlási ako rozdiel
$X = Zmena::zive(); $X['texty']['sluzby_uvod'] = 'Naše staré číslo ' . $F0['mobil'] . ' už neplatí, volajte prosím na nové číslo predajne.';
$e = $zverejniVsetko($X, 'Texty stránok'); $sl = str_replace("\u{a0}", ' ', file_get_contents(Nastavenie::w('sluzby.html')));
t('starý telefón v texte od majiteľa: na stránke ostane tak, ako ho napísal, a web zodpovedá údajom', $e === null && str_contains($sl, 'staré číslo ' . $F0['mobil'] . ' už neplatí') && !Zmena::stavWebu()['rozdielne']
  && Zmena::ulozKoncept(Zmena::zive(), 'Obnovenie webu podľa uložených údajov') === null && Zmena::priprav()['zmenene'] === [], (string)$e);
Zmena::zahodKoncept();
t('kontakt: nahradenie mimo oblastí nechá oblasť tak a zvyšok nahradí', method_exists('Kontakt', 'nahradMimoOblasti')
  && Kontakt::nahradMimoOblasti('<a href="tel:1">1</a><!--s:x-->staré 1<!--/s:x--> 1 <!--s:y-->1<!--/s:y-->', [['1', '2']]) === '<a href="tel:2">2</a><!--s:x-->staré 1<!--/s:x--> 2 <!--s:y-->1<!--/s:y-->');
t('kontakt: nahradenie sa dá opakovať, aj keď nový e-mail obsahuje starý', Kontakt::nahrad(Kontakt::nahrad('Píšte na info@firma.sk alebo obchod.info@firma.sk.', [['info@firma.sk', 'obchod.info@firma.sk']]), [['info@firma.sk', 'obchod.info@firma.sk']]) === 'Píšte na obchod.info@firma.sk alebo obchod.info@firma.sk.');
// späť: pôvodný kontakt a text
[$K, $e] = Obsah::kontakt(Zmena::zive(), ['mobil' => $F0['mobil'], 'pevna' => $F0['pevna'], 'email' => $F0['email']]);
$K['texty']['sluzby_uvod'] = $uvod0;
t('príprava: pôvodný kontakt späť, web zodpovedá údajom', $e === null && $zverejniVsetko($K, 'Kontakt späť') === null && !Zmena::stavWebu()['rozdielne'] && Zmena::zive()['firma']['mobil'] === $F0['mobil']);
if (property_exists('Ulozisko', 'cakanie')) Ulozisko::$cakanie = 200000;

echo "Nahrávanie: PDF bez falošných poplachov, fotky, veľkosti súborov, záloha bez ZIP\n";
// ----- PDF: mená sa hľadajú len v slovníkoch objektov a v rozbalených objektových prúdoch, nikdy v binárnych telách prúdov
$bajty = function (int $n): string { $b = ''; for ($i = 0; strlen($b) < $n; $i++) $b .= hash('sha512', "obrazok $i", true); return str_replace('/', '.', substr($b, 0, $n)); };   // „obrázok“ bez jediného znaku /
$prud = fn(string $slovnik, string $telo) => "<< $slovnik /Length " . strlen($telo) . " >>\nstream\n$telo\nendstream";
$obr = $bajty(3000) . "/JS\x10+b" . $bajty(3000) . "/XFA\x00" . $bajty(500) . "/AA " . $bajty(700);   // trojice bajtov, aké v obrázku vzniknú náhodne
$jeZle = fn(string $pdf) => Subory::pdfSProgramom($pdf);
t('PDF: „/JS“, „/XFA“ a „/AA“ vnútri binárneho prúdu obrázka nie sú program (dĺžka priamo v slovníku)', !$jeZle($vlozit('9 0 obj ' . $prud('/Type /XObject /Subtype /Image /Width 60 /Height 40 /Filter /DCTDecode', $obr) . ' endobj'))
  && is_array(Subory::pdf($tmpf($vlozit('9 0 obj ' . $prud('/Type /XObject /Subtype /Image /Filter /DCTDecode', $obr) . ' endobj')), 'Leták s obrázkom')));
t('PDF: to isté s dĺžkou v inom objekte (/Length 10 0 R) a so zlou dĺžkou', !$jeZle($vlozit("9 0 obj << /Subtype /Image /Filter /FlateDecode /Length 10 0 R >>\nstream\r\n$obr\r\nendstream endobj\n10 0 obj " . strlen($obr) . ' endobj'))
  && !$jeZle($vlozit("9 0 obj << /Subtype /Image /Filter /DCTDecode /Length 17 >>\nstream\n$obr\nendstream endobj")));
$js = '<< /S /JavaScript /JS (app.alert\(1\)) >>';
$objstm = fn(string $obsah, string $typ = '/Type /ObjStm') => '9 0 obj ' . $prud("$typ /N 1 /First 5 /Filter /FlateDecode", gzcompress("11 0 $obsah")) . ' endobj';
// veľký obrázok pred objektovým prúdom: lenivý regulárny výraz na ňom zlyhal a rozbalené prúdy sa potom nekontrolovali vôbec
t('PDF: JavaScript v komprimovanom objektovom prúde sa nájde aj za obrázkom s 2 MB', $jeZle($vlozit('8 0 obj ' . $prud('/Subtype /Image /Filter /DCTDecode', $bajty(2 << 20)) . " endobj\n" . $objstm($js))));
t('PDF: meno zapísané cez #xx (/J#53, /Obj#53tm) v slovníku aj v objektovom prúde', $jeZle($vlozit('9 0 obj << /S /J#61vaScript /J#53 (app.alert\(1\)) >> endobj'))
  && $jeZle($vlozit($objstm('<< /S /J#61v#61Script /J#53 (app.alert\(1\)) >>', '/Type /Obj#53tm'))));
t('PDF: objektový prúd bez označenia typu (len /First) a s bajtmi za koncom stlačených dát', $jeZle($vlozit($objstm($js, '')))
  && $jeZle($vlozit('9 0 obj ' . $prud('/Type /ObjStm /N 1 /First 5 /Filter /FlateDecode', gzcompress("11 0 $js") . str_repeat('X', 9000)) . ' endobj')));
t('PDF: objektový prúd, ktorý sa rozbalí na desiatky MB („bomba“), sa odmietne', $jeZle($vlozit('9 0 obj ' . $prud('/Type /ObjStm /N 1 /First 5 /Filter /FlateDecode', gzcompress(str_repeat("\n", 33 << 20))) . ' endobj')));
t('PDF: objekt schovaný v tele nestlačeného prúdu sa číta ako text', $jeZle($vlozit('9 0 obj ' . $prud('/Type /Metadata', "x\n12 0 obj\n$js\nendobj\n") . ' endobj')));
// to, čo sa len tvári ako prúd (slová „>>stream“ v poznámke): prehliadač PDF slovník za poznámkou číta, správa ho nesmie preskočiť
$vnutri = $prud('/Type /ObjStm /N 1 /First 5 /Filter /FlateDecode', gzcompress("11 0 $js"));
t('PDF: JavaScript za poznámkou, ktorá sa tvári ako začiatok prúdu, sa nájde (aj v objektovom prúde a s vymyslenou dĺžkou)', $jeZle($vlozit("9 0 obj\n%>>stream\n$js\n%endstream\nendobj"))
  && $jeZle($vlozit("9 0 obj\n%>>stream\n$vnutri\nendobj")) && $jeZle($vlozit("9 0 obj\n%<< /Length " . (strlen($vnutri) + 1) . " >>stream\n$vnutri\n%endstream\nendobj")));
t('PDF: formulár XFA schovaný rovnako sa nájde; hlavička objektu v tele prúdu oddelená znakom NUL alebo poznámkou tiež', $jeZle($vlozit("9 0 obj << /Type /Catalog /AcroForm 10 0 R >> endobj\n10 0 obj\n%>>stream\n<< /Fields [] /XFA 11 0 R >>\n%endstream\nendobj"))
  && $jeZle($vlozit('9 0 obj ' . $prud('/Type /Metadata', "x\n12\x000\x00obj\n<< /XFA 5 0 R >>\nendobj\n") . ' endobj')) && $jeZle($vlozit('9 0 obj ' . $prud('/Type /Metadata', "x\n12 0 %x\nobj\n<< /XFA 5 0 R >>\nendobj\n") . ' endobj')));
// stlačené dáta s pokazeným koncom (kontrolný súčet) prehliadače PDF prečítajú; neoznačený objektový prúd sa môže začínať poznámkou
$pokazeny = gzcompress("11 0 $js"); $pokazeny = substr($pokazeny, 0, -4) . "\xDE\xAD\xBE\xEF";
t('PDF: JavaScript v objektovom prúde s pokazeným koncom stlačených dát; neoznačený objektový prúd s poznámkou na začiatku', $jeZle($vlozit('9 0 obj ' . $prud('/Type /ObjStm /N 1 /First 5 /Filter /FlateDecode', $pokazeny) . ' endobj'))
  && $jeZle($vlozit('9 0 obj ' . $prud('/N 1 /First 8 /Filter /FlateDecode', gzcompress("%x\n11 0 $js")) . ' endobj')));
// objektový prúd s „nečistým“ telom alebo hranicou: prehliadače PDF (poppler, pdf.js) ho prečítajú a akciu spustia.
// Dva obsahy: celá akcia JavaScript (dlhé meno, nájde sa v každom rozbaliteľnom prúde) a len kľúč /JS (krátke meno,
// nájde sa len v rozpoznanom objektovom prúde) – každá z dvoch ochrán musí stačiť sama.
$jsKratke = '<< /JS (app.alert\(1\)) >>';
$zlyPrud = fn(string $obsah, string $slovnik = '/Type /ObjStm /N 1 /First 5 /Filter /FlateDecode', string $pred = ">>\nstream\n", string $nakoniec = '', ?string $data = null, ?string $dlzka = null)
  => "9 0 obj\n<< $slovnik /Length " . ($dlzka ?? strlen($data ?? gzcompress("11 0 $obsah") . $nakoniec)) . ' ' . $pred . ($data ?? gzcompress("11 0 $obsah") . $nakoniec) . "\nendstream\nendobj\n12 0 obj 40 endobj";
$obe = fn(callable $f) => $jeZle($vlozit($f($js))) && $jeZle($vlozit($f($jsKratke)));
t('PDF: za stlačenými dátami objektového prúdu slovo stream, hlavička „9 0 obj“ alebo endstream (R2-1, R1-1)', $obe(fn($o) => $zlyPrud($o, nakoniec: ' stream'))
  && $obe(fn($o) => $zlyPrud($o, nakoniec: ' 9 0 obj')) && $obe(fn($o) => $zlyPrud($o, nakoniec: "\nendstream\n")) && $obe(fn($o) => $zlyPrud($o, nakoniec: ' 7 0 obj ')));
t('PDF: medzi >> a stream form feed alebo poznámka, za stream medzera; nepriama dĺžka (R2-1, R1-1)', $obe(fn($o) => $zlyPrud($o, pred: ">>\x0cstream\n"))
  && $obe(fn($o) => $zlyPrud($o, pred: ">>\n%poznamka\nstream\n")) && $obe(fn($o) => $zlyPrud($o, pred: ">>\nstream \n")) && $obe(fn($o) => $zlyPrud($o, nakoniec: ' stream', dlzka: '12 0 R')));
t('PDF: spustenie súboru (/Launch) v objektovom prúde so slovom stream za dátami (R2-1)', $jeZle($vlozit($zlyPrud('<< /S /Launch /F (calc.exe) >>', nakoniec: ' stream'))));
$hex = fn(string $b) => bin2hex($b) . '>';
$prediktor = function (string $b, int $typ): string { $b .= str_repeat(' ', (4 - strlen($b) % 4) % 4); $v = ''; $hore = "\0\0\0\0"; foreach (str_split($b, 4) as $r) { $v .= chr($typ) . ($typ ? implode('', array_map(fn($x, $y) => chr((ord($x) - ord($y)) & 255), str_split($r), str_split($hore))) : $r); $hore = $r; } return gzcompress($v); };
t('PDF: objektový prúd ASCIIHex, ASCIIHex + Flate a Flate s prediktorom PNG (None, Up) sa odmietne (R2-2)', $obe(fn($o) => $zlyPrud($o, '/Type /ObjStm /N 1 /First 5 /Filter /ASCIIHexDecode', data: $hex("11 0 $o")))
  && $obe(fn($o) => $zlyPrud($o, '/Type /ObjStm /N 1 /First 5 /Filter [/ASCIIHexDecode /FlateDecode]', data: $hex(gzcompress("11 0 $o"))))
  && $obe(fn($o) => $zlyPrud($o, '/Type /ObjStm /N 1 /First 5 /Filter /FlateDecode /DecodeParms << /Predictor 12 /Columns 4 >>', data: $prediktor("11 0 $o", 0)))
  && $obe(fn($o) => $zlyPrud($o, '/Type /ObjStm /N 1 /First 5 /Filter /FlateDecode /DecodeParms << /Predictor 12 /Columns 4 >>', data: $prediktor("11 0 $o", 2))));
t('PDF: objektový prúd bez označenia typu s prediktorom Up a so slovom stream v reťazci slovníka', $obe(fn($o) => $zlyPrud($o, '/N 1 /First 5 /Filter /FlateDecode /DecodeParms << /Predictor 12 /Columns 4 >>', data: $prediktor("11 0 $o", 2)))
  && $obe(fn($o) => $zlyPrud($o, '/N 1 /First 5 /X (stream) /Filter /FlateDecode'))
  && $jeZle($vlozit($zlyPrud($js, '/Type /ObjStm /N 1 /First 5 /X (stream) /Filter /FlateDecode /DecodeParms << /Predictor 12 /Columns 4 >>', data: $prediktor("11 0 $js", 2)))));
// tisíce prúdov s /First (bez /ObjStm), každý so 4 kB stlačených núl: skúšobné rozbalenie začiatku sa ráta do limitu (R2-3)
$nuly = gzcompress(str_repeat("\0", 4 << 20), 9); $bomby = '';
for ($i = 0; $i < 300; $i++) $bomby .= (20 + $i) . " 0 obj\n<< /N 1 /First 5 /Filter /FlateDecode /Length " . strlen($nuly) . " >>\nstream\n$nuly\nendstream\nendobj\n";
$t0 = microtime(true); $r = $jeZle($vlozit($bomby));
t(sprintf('PDF so stovkami „bômb“ s /First sa odmietne rýchlo (%.2f s)', microtime(true) - $t0), $r && microtime(true) - $t0 < 3.0);
unset($bomby, $nuly);
$t0 = microtime(true); $r = $jeZle($vlozit("9 0 obj\n" . str_repeat(">>stream\nx ", 300000) . "\nendstream\nendobj\n10 0 obj " . $prud('/Subtype /Image', str_repeat('1%', 1500000)) . ' endobj'));
t(sprintf('PDF so státisícmi falošných začiatkov prúdu a poznámok sa skontroluje rýchlo (%.2f s)', microtime(true) - $t0), !$r && microtime(true) - $t0 < 10.0);
t('PDF: spustenie súboru (/Launch) odmietnuté', $jeZle($vlozit('9 0 obj << /Type /Action /S /Launch /F (cmd.exe) >> endobj')));
// dodatok pripísaný za koniec súboru (ďalšia verzia dokumentu): akcia pri otvorení
$dodatok = fn(string $akcia) => $pdf0 . "12 0 obj\n<< /Type /Catalog /Pages 2 0 R /OpenAction $akcia >>\nendobj\n13 0 obj\n$js\nendobj\nxref\n12 2\n0000009800 00000 n \n0000009900 00000 n \ntrailer\n<< /Size 14 /Root 12 0 R /Prev 9000 >>\nstartxref\n9950\n%%EOF\n";
t('PDF: dodatok, ktorý pridá /OpenAction s JavaScriptom alebo spustením, odmietnutý', $jeZle($dodatok('13 0 R')) && $jeZle($dodatok('<< /S /Launch /F (cmd.exe) >>')) && is_string(Subory::pdf($tmpf($dodatok('13 0 R')), 'x')));
t('PDF: samotné /OpenAction (na ktorej strane sa PDF otvorí) nie je program', !$jeZle(str_replace("13 0 obj\n$js\nendobj\n", '', $dodatok('[3 0 R /Fit]'))) && !$jeZle(str_replace("13 0 obj\n$js\nendobj\n", '', $dodatok('<< /S /GoTo /D [3 0 R /Fit] >>'))));
// príloha s nastavením tlače (Acrobat Distiller): sama neprekáža, s akciou, ktorá sa spúšťa sama, áno
$priloha = "9 0 obj << /Names << /EmbeddedFiles 10 0 R >> >> endobj\n10 0 obj << /Names [(nastavenie.joboptions) 11 0 R] >> endobj\n11 0 obj << /Type /Filespec /F (nastavenie.joboptions) /EF << /F 14 0 R >> >> endobj\n14 0 obj " . $prud('/Type /EmbeddedFile /Filter /FlateDecode', gzcompress('<< /ASCII85EncodePages false /CompatibilityLevel 1.4 >> setdistillerparams')) . ' endobj';
t('PDF z tlačového programu s prílohou nastavení sa prijme', !$jeZle($vlozit($priloha)) && is_array(Subory::pdf($tmpf($vlozit($priloha)), 'Leták z tlačiarne')));
t('PDF s prílohou a akciou, ktorá sa spúšťa sama (/AA, /OpenAction s akciou), odmietnuté; s miestom otvorenia prijaté', $jeZle($vlozit("$priloha\n15 0 obj << /Type /Page /AA << /O 16 0 R >> >> endobj"))
  && $jeZle($vlozit("$priloha\n15 0 obj << /Type /Catalog /OpenAction 16 0 R >> endobj")) && !$jeZle($vlozit("$priloha\n15 0 obj << /Type /Catalog /OpenAction [3 0 R /Fit] >> endobj")));
t('PDF: obrázok hneď za slovníkom záložiek (/First) sa nepokladá za objektový prúd', !$jeZle($vlozit("9 0 obj << /Type /Outlines /First 10 0 R /Last 10 0 R /Count 1 >> endobj\n11 0 obj " . $prud('/Subtype /Image /Filter /FlateDecode', gzcompress($obr)) . ' endobj')));
$nahodne = array_values(array_filter(array_map(fn($c) => Nastavenie::w("pdf/$c.pdf"), ['159', '201', '273', '274', '284', '288', '293']), 'is_file'));
t('PDF firmy s náhodnými bajtmi „/JS“ alebo „/XFA“ v obrázku (' . count($nahodne) . ') sa prijmú', count($nahodne) >= 5 && !array_filter($nahodne, fn($f) => $jeZle(file_get_contents($f))));
$distiller = array_values(array_filter(array_map(fn($c) => Nastavenie::w("pdf/$c.pdf"), ['129', '130', '131', '132', '133', '134', '136', '207', '216', '218', '224', '291']), 'is_file'));
t('PDF firmy z Acrobat Distilleru s prílohou nastavení (' . count($distiller) . ') sa prijmú', count($distiller) >= 10 && !array_filter($distiller, fn($f) => $jeZle(file_get_contents($f)))
  && is_array(Subory::pdf(nahraj(Nastavenie::w('pdf/136.pdf'), 'application/pdf'), 'Leták z Distilleru')));
$veta = Subory::pdf(nahraj("$VST/zly.pdf", 'application/pdf'), 'x');
t('PDF s JavaScriptom: veta povie, čo urobiť, a nespomína vložené súbory', is_string($veta) && str_contains($veta, 'Tlačiť') && str_contains($veta, 'Uložiť ako PDF') && str_contains($veta, 'nahrajte') && !str_contains($veta, 'vložené'), (string)json_encode($veta, JSON_UNESCAPED_UNICODE));

// ----- fotky: otočenie bez rozšírenia exif, priehľadné pozadie, HEIC
$exifJpg = function (string $tiff, string $pred = ''): string { $t = tempnam(sys_get_temp_dir(), 'exif'); file_put_contents($t, "\xFF\xD8$pred\xFF\xE1" . pack('n', strlen($tiff) + 8) . "Exif\0\0$tiff\xFF\xD9"); return $t; };
t('otočenie fotky sa prečíta aj bez rozšírenia exif (letak.jpg má 6)', method_exists('Subory', 'orientacia') && Subory::orientacia("$VST/letak.jpg") === 6 && Subory::orientacia("$VST/mala.png") === 0 && Subory::orientacia("$VST/shell.jpg") === 0);
t('otočenie: poradie bajtov Intel aj Motorola, úsek JFIF pred EXIF, typ LONG, nezmysel = 0', method_exists('Subory', 'orientacia')
  && Subory::orientacia($exifJpg("II\x2A\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0\x08\0\0\0\0\0\0\0")) === 8
  && Subory::orientacia($exifJpg("MM\0\x2A\0\0\0\x08\0\x02\x01\x0F\0\x02\0\0\0\x02A\0\0\0\x01\x12\0\x03\0\0\0\x01\0\x03\0\0\0\0\0\0", "\xFF\xE0\0\x10JFIF\0\x01\x01\0\0\x01\0\x01\0\0")) === 3
  && Subory::orientacia($exifJpg("II\x2A\0\x08\0\0\0\x01\0\x12\x01\x04\0\x01\0\0\0\x06\0\0\0\0\0\0\0")) === 6
  && Subory::orientacia($exifJpg("II\x2A\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0\x63\0\0\0\0\0\0\0")) === 0
  && Subory::orientacia($exifJpg("II\x2A\0\xFF\xFF\xFF\x7F")) === 0 && Subory::orientacia($exifJpg('')) === 0);
if (property_exists('Subory', 'exif')) Subory::$exif = false;   // server bez rozšírenia exif (PHP pre Windows ho má predvolene vypnuté)
$f = Subory::fotka(nahraj("$VST/letak.jpg"), 'Fotka bez exif');
$info = is_array($f) ? getimagesize(Nastavenie::w($f['src'])) : [0, 0];
t('server bez rozšírenia exif: fotka odfotená na výšku nie je na boku', property_exists('Subory', 'exif') && $info[1] > $info[0], "{$info[0]}×{$info[1]}");
if (property_exists('Subory', 'exif')) Subory::$exif = true;
$priehladna = function (string $typ): array {
    $im = imagecreatetruecolor(400, 300); imagealphablending($im, false); imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagefilledrectangle($im, 120, 90, 280, 210, imagecolorallocatealpha($im, 200, 30, 30, 0));
    $t = tempnam(sys_get_temp_dir(), 'pri'); $typ === 'png' ? imagepng($im, $t) : imagewebp($im, $t, 90); imagedestroy($im);
    return ['name' => "tovar.$typ", 'type' => "image/$typ", 'tmp_name' => $t, 'error' => UPLOAD_ERR_OK, 'size' => filesize($t)];
};
$roh = function ($f): array { if (!is_array($f)) return ['red' => -1, 'green' => -1, 'blue' => -1, 'alpha' => -1]; $im = imagecreatefromwebp(Nastavenie::w($f['src'])); $c = imagecolorsforindex($im, imagecolorat($im, 4, 4)); imagedestroy($im); return $c; };
foreach (['png' => 'PNG', 'webp' => 'WebP'] as $typ => $meno) {
    $c = $roh(Subory::fotka($priehladna($typ), "Tovar s priehľadným pozadím $typ"));
    t("priehľadné pozadie obrázka $meno je na webe biele (nie čierne ani priehľadné)", $c['alpha'] === 0 && min($c['red'], $c['green'], $c['blue']) >= 245, json_encode($c));
}
$heic = tempnam(sys_get_temp_dir(), 'heic'); file_put_contents($heic, "\0\0\0\x18ftypheic\0\0\0\0mif1heic" . str_repeat("\0", 600));
$r = Subory::fotka(['name' => 'IMG_0001.HEIC', 'type' => 'image/heic', 'tmp_name' => $heic, 'error' => UPLOAD_ERR_OK, 'size' => filesize($heic)], 'Fotka z iPhonu');
t('fotka HEIC z iPhonu: veta povie, čo urobiť', is_string($r) && str_contains($r, 'HEIC') && str_contains($r, 'iPhon') && str_contains($r, 'JPEG') && !str_contains($r, 'leták'), is_string($r) ? $r : 'prijaté');
t('fotka HEIC: prehliadač (sprava.js) hovorí tú istú vetu ako server', defined('Subory::VETA_HEIC') && str_contains((string)file_get_contents("$WEB/sprava/assets/sprava.js"), "'" . Subory::VETA_HEIC . "'"));
$r = Subory::fotka(nahraj("$VST/obr.svg"), 'test');
t('iný nepodporovaný obrázok: veta nehovorí o letáku (platí aj pre fotku do galérie)', is_string($r) && str_contains($r, 'JPEG') && !str_contains($r, 'leták'), is_string($r) ? $r : 'prijaté');

// ----- veľkosť požiadavky: nad post_max_size PHP zahodí polia aj súbory; nie je to vypršaný formulár
$server0 = $_SERVER; $post0 = $_POST; $files0 = $_FILES;
$limitPost = (function (string $v): int { $n = (int)$v; switch (strtolower(substr(trim($v), -1))) { case 'g': $n *= 1024; case 'm': $n *= 1024; case 'k': $n *= 1024; } return $n; })((string)ini_get('post_max_size') ?: '8M');
$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = []; $_FILES = []; $_SERVER['CONTENT_LENGTH'] = (string)($limitPost + 1);
$velka = method_exists('Prostredie', 'privelkaPoziadavka') && Prostredie::privelkaPoziadavka();
$_SERVER['CONTENT_LENGTH'] = '2048'; $mala = method_exists('Prostredie', 'privelkaPoziadavka') && Prostredie::privelkaPoziadavka();
$_SERVER['CONTENT_LENGTH'] = (string)($limitPost + 1); $_POST = ['a' => 'hodiny']; $sPolami = method_exists('Prostredie', 'privelkaPoziadavka') && Prostredie::privelkaPoziadavka();
$_SERVER = $server0; $_POST = $post0; $_FILES = $files0;
t('požiadavka nad limit servera (prázdne polia aj súbory, dĺžka nad post_max_size) sa spozná', $limitPost > 0 && $velka && !$mala && !$sPolami);
t('veta o priveľkých súboroch hovorí o veľkosti, nie o vypršanom formulári', method_exists('Prostredie', 'vetaPrivelke') && preg_match('/príliš veľké.*PDF môže mať najviac \d+ MB, fotka \d+ MB, spolu naraz najviac \d+ MB/u', Prostredie::vetaPrivelke()) && !str_contains(Prostredie::vetaPrivelke(), 'vypršal'));
t('celá požiadavka najviac 28 MB (server Windows väčšiu odmietne skôr, než sa dostane k správe); limity PDF a fotky pre prehliadač', method_exists('Prostredie', 'limitPoziadavky') && Prostredie::limitPoziadavky() > 0 && Prostredie::limitPoziadavky() <= 28 << 20
  && Subory::maxPdf() <= Subory::PDF_MAX && Subory::maxFotka() <= Subory::FOTKA_MAX && Ui::maxPdf() === 'Najviac ' . (int)floor(Subory::maxPdf() / 1048576) . ' MB.');
t('čas na prijatie nahrávaného súboru: .user.ini žiada 300 s (pomalé pripojenie, na Windows sa do limitu ráta aj čakanie na sieť)', (bool)preg_match('/^max_input_time\s*=\s*300\s*$/m', (string)@file_get_contents("$WEB/sprava/.user.ini")));

// ----- záloha na serveri bez rozšírenia zip: súbor TAR, čas rastie s počtom súborov rovnomerne, text nesľubuje ZIP
if (method_exists('Export', 'archiv')) {
    $obrazky = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$WEB/img", FilesystemIterator::SKIP_DOTS)) as $x) if ($x->isFile() && preg_match('/\.(webp|avif)$/', $x->getFilename()) && $x->getSize() > 30000) $obrazky[] = $x->getPathname();
    sort($obrazky);
    $fx = []; for ($i = 0; $i < 600; $i++) $fx[sprintf('img/s/2026/11/skuska-%03d-1200.webp', $i)] = $obrazky[$i % count($obrazky)];
    $dop = ['odtlacky.json' => '{"index.html": "abc"}', 'profil.json' => '{"asistent_api":null}', 'verzia.json' => '{"revizia":7}'];
    Export::$zip = false;
    $t0 = microtime(true); $a = Export::archiv($fx, $dop, Nastavenie::d('export/skuska-' . bin2hex(random_bytes(4)))); $cas = microtime(true) - $t0;
    $pocet = 0; $verzia = '';
    if ($a) { $tar = new PharData($a[0]); $pocet = iterator_count(new RecursiveIteratorIterator($tar)); $verzia = $tar['verzia.json']->getContent(); $prvy = $tar['img/s/2026/11/skuska-000-1200.webp']->getContent() === file_get_contents($obrazky[0]); unset($tar); }
    t('záloha bez ZIP: súbor .tar so 600 nahrávkami a tromi doplnkami, obsah sedí', $a && $a[2] === '.tar' && $a[1] === 'application/x-tar' && $pocet === 603 && $verzia === '{"revizia":7}' && !empty($prvy), "položiek $pocet");
    t(sprintf('záloha bez ZIP: 600 nahrávok za %.2f s (pridávanie po jednom súbore trvalo vyše 10 s)', $cas), $cas < 4.0);
    t('záloha bez ZIP: obrazovka hovorí TAR, nie ZIP', Export::format() === 'TAR');
    if ($a) @unlink($a[0]);
    Export::$zip = null;
    if (class_exists('ZipArchive')) {
        $a = Export::archiv(array_slice($fx, 0, 5, true), $dop, Nastavenie::d('export/skuska-' . bin2hex(random_bytes(4))));
        $z = new ZipArchive(); $n = $a && $z->open($a[0]) === true ? $z->numFiles : 0;
        t('záloha so ZIP: súbor .zip, obrazovka hovorí ZIP', $a && $a[2] === '.zip' && $n === 8 && Export::format() === 'ZIP', "položiek $n");
        if ($n) $z->close();
        if ($a) @unlink($a[0]);
    }
} else t('záloha bez ZIP: balenie do TAR jedným zápisom (Export::archiv)', false);

echo "Revízia 1. 12.: server Windows, obnova hesla, limit PDF, neúplne nahratá správa\n";
// R1-2: na Windows IIS (živý web, iný hosting než Forpsi) vety bez Forpsi, webftp a práv 757
$ss0 = $_SERVER['SERVER_SOFTWARE'] ?? null; $_SERVER['SERVER_SOFTWARE'] = 'Microsoft-IIS/10.0';
$forpsi = '/Forpsi|757|webftp/i';
$kluceH = ['ftp', 'ftp-kratko', 'zmazat', 'spravca', 'zalohy', 'zapis', 'zapis-data', 'https', 'php', 'domena'];
$vety = method_exists('Ui', 'hosting') ? array_map(fn($k) => Ui::hosting($k), $kluceH) : [];
$bodyIis = implode(' ', array_column(Prostredie::kontroly(false), 'detail'));
require_once "$WEB/sprava/obrazovky/pristup.php";
$navod = navod_kod('OBNOVA-KOD.txt');
$zdroj = ''; foreach (array_merge(["$WEB/sprava/index.php", "$WEB/sprava/jadro/Prostredie.php", "$WEB/sprava/jadro/Pristup.php"], glob("$WEB/sprava/obrazovky/*.php") ?: []) as $f) $zdroj .= file_get_contents($f);
t('Windows IIS: obnova hesla, Pomoc, Nastavenia a kontrola servera nespomínajú Forpsi, webftp ani práva 757 (R1-2)', count(array_filter($vety)) === count($kluceH) && !preg_match($forpsi, implode(' ', $vety) . $bodyIis . $navod)
  && !preg_match($forpsi, $zdroj) && str_contains($navod, 'údaje k FTP od vášho hostingu') && str_contains((string)file_get_contents("$WEB/sprava/obrazovky/web.php"), "Ui::hosting('ftp-kratko')"), implode(' | ', $vety));
$_SERVER['SERVER_SOFTWARE'] = 'Apache/2.4';
t('Hosting Linux Forpsi: postup v zákazníckom účte Forpsi a práva 757 ostávajú', method_exists('Ui', 'hosting') && str_contains(Ui::hosting('ftp'), 'webftp.forpsi.com') && str_contains(Ui::hosting('zapis'), '757') && str_contains(Ui::hosting('zalohy'), 'Forpsi'));
if ($ss0 === null) unset($_SERVER['SERVER_SOFTWARE']); else $_SERVER['SERVER_SOFTWARE'] = $ss0;

// R2-4: obnova hesla bez prihlásenia (priečinok údajov vo webe) overí len jeho ochranu; stránku webu nenahrádza
$zdrojP = (string)file_get_contents("$WEB/sprava/obrazovky/pristup.php");
$vetva = preg_match("~\\\$a === 'obnova-kod'\\) \\{(.*?)\n    \\}~s", $zdrojP, $m) ? $m[1] : '';
$adr = Nastavenie::d('adresa.txt'); file_put_contents($adr, 'http://127.0.0.1:9');   // sondy len na tento počítač (zatvorený port), nikdy na skutočný web
clearstatcache(); $i404 = fileinode(Nastavenie::w('404.html'));
$vn = Nastavenie::$vnutriWebu; Nastavenie::$vnutriWebu = true;
$b = method_exists('Prostredie', 'sondaDat') && (new ReflectionMethod('Prostredie', 'sondaDat'))->isPublic() ? Prostredie::sondaDat() : null;
Nastavenie::$vnutriWebu = $vn; @unlink($adr); clearstatcache();
t('obnova hesla bez prihlásenia: len sonda priečinka údajov, stránka webu sa nenahradí (R2-4)', $vetva !== '' && str_contains($vetva, 'sondaDat') && !str_contains($vetva, 'kontroly(')
  && is_array($b) && $b['id'] === 'sonda-data' && fileinode(Nastavenie::w('404.html')) === $i404, $vetva === '' ? 'vetva nenájdená' : json_encode($b, JSON_UNESCAPED_UNICODE));

// R2-5: hosting s 8 MB (bez sprava/.user.ini): nápoveď pri poli PDF aj veta prehliadača hovoria to isté číslo
$lim = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -d upload_max_filesize=8M -d post_max_size=8M -r ' . escapeshellarg('const SPRAVA = 1; require ' . var_export("$WEB/sprava/jadro/autoload.php", true) . '; echo json_encode([Subory::maxPdf(), Prostredie::limitPoziadavky(), Ui::maxPdf()], JSON_UNESCAPED_UNICODE);'));
[$mp, $lp, $nap] = (json_decode($lim, true) ?: [0, 0, '']) + [0, 0, ''];
t('limit 8 MB: „Najviac … MB“ pri poli PDF = číslo vo vete prehliadača, PDF s najväčšou povolenou veľkosťou sa zmestí do požiadavky (R2-5)', $lp === 8 << 20 && $mp + 100000 <= $lp
  && $nap === 'Najviac ' . (int)floor($mp / 1048576) . ' MB.' && (int)floor($mp / 1048576) === (int)floor(($lp - 100000) / 1048576), $lim);

// R3-1: neúplne nahratá správa – index.php porovná súbory kódu so zoznamom z balíka skôr, než čokoľvek spustí
$kodj = Ulozisko::citajJson("$WEB/sprava/jadro/kod.json");
$tmpw = sys_get_temp_dir() . '/rs-kod-' . bin2hex(random_bytes(4));
$kopiruj = function (string $z, string $na) use (&$kopiruj): void { @mkdir($na, 0777, true); foreach (scandir($z) as $f) if ($f !== '.' && $f !== '..') { if (is_dir("$z/$f")) $kopiruj("$z/$f", "$na/$f"); else copy("$z/$f", "$na/$f"); } };
$kopiruj("$WEB/sprava", "$tmpw/www/sprava");
$spusti = fn() => (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$tmpw/www/sprava/index.php") . ' 2>&1');
$vetaKod = 'Správa sa práve aktualizuje alebo sa nenahrala celá';
file_put_contents("$tmpw/www/sprava/jadro/Ulozisko.php", "\n// staršia verzia\n", FILE_APPEND);
$o1 = $spusti(); $nic = !is_dir("$tmpw/sprava-data") && !glob("$tmpw/www/sprava-data-*");
copy("$WEB/sprava/jadro/Ulozisko.php", "$tmpw/www/sprava/jadro/Ulozisko.php");
file_put_contents("$tmpw/www/sprava/obrazovky/stara.php", "<?php\n"); $o2 = $spusti(); unlink("$tmpw/www/sprava/obrazovky/stara.php");
file_put_contents("$tmpw/www/sprava/jadro/Zmena.php", str_replace("\n", "\r\n", (string)file_get_contents("$WEB/sprava/jadro/Zmena.php")));   // FTP v textovom režime
$o3 = $spusti();
t('neúplne nahratá správa: s jedným iným súborom jadra alebo navyše v obrazovkách index.php nič nespustí ani nezapíše a povie, čo urobiť (R3-1)', is_array($kodj) && isset($kodj['subory']['jadro/Ulozisko.php'], $kodj['subory']['index.php'], $kodj['commit'])
  && str_contains($o1, $vetaKod) && str_contains($o1, 'Binárny') && str_contains($o1, 'Web aj vaše údaje sú v poriadku') && $nic && str_contains($o2, $vetaKod), substr(strip_tags($o1), 0, 160));
t('celá správa prejde kontrolou kódu aj s koncami riadkov CRLF', !str_contains($o3, $vetaKod) && str_contains($o3, 'Správa webu'), substr(strip_tags($o3), 0, 160));
Ulozisko::zmazStrom($tmpw);

echo "Migrácia na schému 2: príprava starých stránok na úpravy (Migracia, Bloky)\n";
// Stav živého webu pred aktualizáciou správy vyrobí odmigruj() (sprava/testy/odmigruj.php): stránky bez značiek
// novinka-obsah, údaje bez blokov, schéma 1. Na kópii s CRLF sú to presne stránky živého webu nahratého cez FTP.
require_once __DIR__ . '/odmigruj.php';
$_SESSION = ['ucet' => 'Test'];
if (Zmena::koncept()) Zmena::zahodKoncept();
Ulozisko::$zlyhajPri = 0;
// po odmigrovaní chýba stranky.json (živý web pred aktualizáciou ho nemá): prvá požiadavka ho založí (index.php → zabezpecData)
$semK0 = json_decode((string)@file_get_contents("$WEB/sprava/semeno/katalog.json"), true);
t('semeno celého balíka (prázdny hosting): celý katalóg z tých istých stránok, 42 stránok a 27 lôg v páse na úvode', count($semK0['stranky'] ?? []) === 42 && count($semK0['uvod']['znacky_pas'] ?? []) === 27);
$naMig = function () use ($WEB) { $r = odmigruj($WEB, [Nastavenie::d('data')]); @unlink("$WEB/sprava/semeno/stranky.json"); @unlink("$WEB/sprava/semeno/katalog.json"); Nastavenie::zabezpecData(); return $r; };
$ZN = ['<!--s:novinka-obsah-->', '<!--/s:novinka-obsah-->'];
$bezZn = fn(string $x) => str_replace($ZN, '', $x);
// značky oblastí, ktoré pridávajú kroky fázy 2 a 2e až 2g na úvode, v O nás a na Doprave (meta, veta o novinkách)
$ZN3 = '/<!--\/?s:(karta-zlavy|doprava-akcie|uvod-novinky-lede|meta)-->/';
$wM = fn(string $p) => Nastavenie::w($p);
$strankyNov = function () use ($wM): array { $o = []; foreach (Zmena::zive()['novinky']['novinky'] as $n) $o[$n['stranka']] = is_file($wM($n['stranka'])) ? file_get_contents($wM($n['stranka'])) : null; ksort($o); return $o; };
$stavM = function () use ($WEB): array {   // odtlačky stránok noviniek, súborov údajov, sitemap a indexu hľadania
    $o = [];
    foreach (glob("$WEB/novinky/*.html") as $f) $o['w:novinky/' . basename($f)] = hash_file('sha256', $f);
    foreach (['sitemap.xml', 'assets/index.json', 'index.html'] as $p) $o["w:$p"] = hash_file('sha256', Nastavenie::w($p));
    foreach (Nastavenie::DATA as $m) $o["d:$m"] = hash_file('sha256', Nastavenie::d("data/$m.json"));
    return $o;
};
$novM = function (string $id): ?array { foreach (Zmena::zive()['novinky']['novinky'] as $n) if ($n['id'] === $id) return $n; return null; };
$zverejniM = function (array $X, string $popis): array { $e0 = Zmena::ulozKoncept($X, $popis); $r = Zmena::priprav(); $e = $r['chyby'] ? 'náhľad' : Zmena::zverejni(); return [$e0 ?? $e, $r]; };
$stare8 = array_values(array_map(fn($n) => $n['stranka'], array_filter(Zmena::zive()['novinky']['novinky'], fn($n) => $n['zdroj'] !== 'sprava')));
$obal = fn(string $t) => str_contains($t, '<!--s:novinka-obsah--><div class="content">');

// A. už pripravený web (balík z repozitára): nič sa nezmení, žiadny záznam v Histórii
$balikM = $strankyNov(); $h0 = count(Zmena::zalohy()); $s0 = $stavM();
$r = Migracia::spusti(true);
$ine = array_keys(array_diff_assoc($stavM(), $s0));
t('migrácia: na už pripravenom webe (balík z repozitára) sa nezmení žiadna stránka ani údaje noviniek, bez záznamu v Histórii', count($stare8) === 8 && in_array($r['stav'], ['bez-zmeny', 'hotova'], true) && !$r['zmenene'] && count(Zmena::zalohy()) === $h0 && array_diff($ine, ['d:verzia']) === [],
  json_encode([$r['stav'], $ine]));
$s1 = $stavM(); $r = Migracia::spusti(true);
t('migrácia: druhé spustenie na pripravenom webe nezapíše nič', $r['stav'] === 'bez-zmeny' && $stavM() === $s1 && count(Zmena::zalohy()) === $h0, $r['stav']);

// B. stav pred aktualizáciou
$naMig();
$predM = $strankyNov(); $predNovinky = file_get_contents(Nastavenie::d('data/novinky.json'));
$st = Zmena::stavWebu();
t('pred prípravou: kontrola servera nečaká oblasť, ktorú pridá príprava (žiadna stránka bez značiek, web = údaje)', Migracia::stav()['schema'] === 1 && Migracia::stav()['treba'] && !$st['chybajuce'] && !$st['rozdielne'] && !array_filter($predM, fn($t) => $t !== null && str_contains($t, 'novinka-obsah')),
  implode(', ', array_merge($st['chybajuce'], $st['rozdielne'])));

// C. rozpracovaná zmena: príprava čaká, nič sa nezapíše, Domov má oznam; po zahodení sa pripraví
$X = Zmena::zive(); $X['texty']['sluzby_uvod'] = 'Skúšobná veta pred prípravou starých stránok: poradíme, spočítame a dovezieme.';
Zmena::ulozKoncept($X, 'Skúška pred prípravou');
$s0 = $stavM(); $rev0 = Zmena::revizia();
Migracia::automaticky();
t('migrácia: pri rozpracovanej zmene sa žiadna stránka ani údaje noviniek nezmenia, revízia ostane, stav čaká', array_diff(array_keys(array_diff_assoc($stavM(), $s0)), ['d:verzia']) === [] && Zmena::revizia() === $rev0 && Migracia::stav()['stav'] === 'caka' && Zmena::koncept() !== null);
t('migrácia: Domov pri rozpracovanej zmene povie, čo urobiť', Migracia::stav()['treba'] && str_contains((string)file_get_contents("$WEB/sprava/obrazovky/navigacia.php"), 'Zmena::koncept() && Migracia::stav()[\'treba\']') && str_contains(Migracia::VETA_CAKA, 'najprv zverejnite alebo zahoďte'));
t('migrácia: kontrola servera pri rozpracovanej zmene', str_contains(Migracia::riadokKontroly()[1], Zmena::VETA_NAJPRV));
Zmena::zahodKoncept();
$s0 = $stavM(); $uvodPred = (string)file_get_contents($wM('index.html'));
Migracia::automaticky();
$poM = $strankyNov();
t('migrácia: 8 pôvodných stránok noviniek má oblasť novinka-obsah', count(array_filter($stare8, fn($p) => $obal((string)$poM[$p]))) === 8);
t('migrácia: každá stránka novinky bez značiek je rovnaká ako pred prípravou', !array_filter(array_keys($predM), fn($p) => $predM[$p] !== null && Vykreslenie::bez_znaciek((string)$poM[$p]) !== Vykreslenie::bez_znaciek($predM[$p])));
t('migrácia: mimo dvoch značiek je každý bajt rovnaký (aj konce riadkov)', !array_filter($stare8, fn($p) => $bezZn((string)$poM[$p]) !== $predM[$p] || substr_count((string)$poM[$p], $ZN[0]) !== 1 || substr_count((string)$poM[$p], $ZN[1]) !== 1));
// balík z repozitára má aj stĺpec Katalóg v päte z vlny 6 (táto časť skúša správu opravy 3 s vlnou 4)
t('migrácia: stránky sú rovnaké ako v balíku pripravenom na repozitári', !array_filter($stare8, fn($p) => $poM[$p] !== str_replace(['<!--s:pata-katalog-->', '<!--/s:pata-katalog-->'], '', (string)$balikM[$p])));
$st = Zmena::stavWebu();
t('migrácia: web zodpovedá údajom, žiadne chýbajúce značky', !$st['rozdielne'] && !$st['chybajuce'], implode(', ', array_merge($st['chybajuce'], $st['rozdielne'])));
t('migrácia: schéma 2, stav hotová', Migracia::stav()['schema'] === 2 && Migracia::stav()['stav'] === 'hotova' && !Migracia::stav()['treba']);
$zM = Zmena::zalohy()[0];
t('migrácia: záznam v Histórii druhu migracia s vetou o noviniek', ($zM['druh'] ?? '') === 'migracia' && $zM['popis'] === [Migracia::POPIS] && str_contains(implode(' ', $zM['zmeny']), 'Staré novinky sa dajú upravovať celé: ') && str_contains(implode(' ', $zM['zmeny']), 'Dekoračné kamene'));
t('migrácia: mapa webu a index hľadania sa nezmenili, úvod len o značky (zoznam zliav, veta o novinkách, texty pre Google)', $stavM()['w:sitemap.xml'] === $s0['w:sitemap.xml'] && $stavM()['w:assets/index.json'] === $s0['w:assets/index.json']
  && preg_replace($ZN3, '', (string)file_get_contents($wM('index.html'))) === $uvodPred && substr_count((string)file_get_contents($wM('index.html')), '<!--s:karta-zlavy-->') === 1
  && substr_count((string)file_get_contents($wM('index.html')), '<!--s:meta-->') === 1 && substr_count((string)file_get_contents($wM('index.html')), '<!--s:uvod-novinky-lede-->') === 1);
$kam = $novM('dekoracne-kamene');
t('migrácia: údaje majú bloky, ručné texty pre Google a kartu s najnižšou cenou z cenníka', !array_filter($stare8, fn($p) => empty(Vykreslenie::novinka(Zmena::zive(), $p)['bloky']))
  && $kam['karta']['auto'] === true && $novM('betonove-vyrobky')['karta']['auto'] === false && $kam['seo']['rucne'] === true && count($kam['bloky']) === 1 && $kam['bloky'][0]['typ'] === 'cennik'
  && $kam['bloky'][0]['poznamka'] === "Z cien je už odrátaná 5\u{a0}% zľava pri platbe v hotovosti." && preg_match('/^[0-9a-f]{6}$/', $kam['bloky'][0]['id']),
  json_encode([$kam['karta'], $kam['seo']['rucne'] ?? null, $kam['bloky'][0]['poznamka'] ?? null], JSON_UNESCAPED_UNICODE));
$oz = Zmena::oznam();
t('migrácia: oznam na Domove (raz), jediná viditeľná zmena sú letáky zo stránky Akcie na Akciovom letáku', is_array($oz) && $oz[0] === 'ok' && str_contains($oz[1], 'Správa je aktualizovaná') && str_contains($oz[1], 'Dekoračné kamene')
  && str_contains($oz[1], 'Na stránke Akciový leták sú teraz aj staršie letáky zo stránky Akcie (2).') && str_contains($oz[1], 'Inak sa na webe nič nezmenilo') && Zmena::oznam() === null, json_encode($oz, JSON_UNESCAPED_UNICODE));
$rk = Migracia::riadokKontroly();
t('migrácia: kontrola servera „Hotovo: N z N stránok“', $rk[0] === 'ok' && (bool)preg_match('/^Hotovo: (\d+) z \1 strán/u', $rk[1]) && $rk[2] === null, $rk[1]);
$pb = array_values(array_filter(Prostredie::kontroly(false), fn($b) => $b['id'] === 'migracia'));
t('migrácia: riadok Príprava starých stránok v Skontrolovať server', count($pb) === 1 && $pb[0]['stav'] === 'ok' && $pb[0]['povinne'] === false);

// D. idempotencia
$s0 = $stavM(); $h0 = count(Zmena::zalohy());
$r = Migracia::spusti(false); Migracia::automaticky();
t('migrácia: druhé spustenie nič nezapíše a nepribudne záznam v Histórii', $r['stav'] === 'bez-zmeny' && $stavM() === $s0 && count(Zmena::zalohy()) === $h0, $r['stav']);

// E. vrátenie prípravy (najnovší záznam): stránky a údaje do bajtu, schéma 1, sama sa znova nespustí
$idM = $zM['id'];
$e = Zmena::vratit($idM);
$po2 = $strankyNov();
t('vrátenie prípravy: stránky a údaje noviniek bajtovo ako pred ňou', $e === null && $po2 === $predM && file_get_contents(Nastavenie::d('data/novinky.json')) === $predNovinky, (string)$e);
t('vrátenie prípravy: schéma 1, stav vrátená, záznam Histórie druhu migracia-vratenie', Migracia::stav()['schema'] === 1 && Migracia::stav()['stav'] === 'vratena' && (Zmena::zalohy()[0]['druh'] ?? '') === 'migracia-vratenie');
Migracia::automaticky();
t('vrátenie prípravy: pri ďalšom otvorení sa sama nespustí', Migracia::stav()['schema'] === 1 && $strankyNov() === $predM);
$rk = Migracia::riadokKontroly();
t('vrátenie prípravy: kontrola servera ponúkne Pripraviť znova', $rk[0] === 'upozornenie' && str_contains($rk[1], 'Príprava je vrátená') && $rk[2] === 'Pripraviť znova');
t('vrátenie prípravy: web = údaje', !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce']);
// F. Pripraviť znova a vrátenie, keď príprava už nie je najnovšia
$r = Migracia::spusti(true);
t('Pripraviť znova: stránky sú znova pripravené', $r['stav'] === 'hotova' && $strankyNov() === $poM && Migracia::stav()['schema'] === 2, json_encode($r, JSON_UNESCAPED_UNICODE));
$idM2 = Zmena::zalohy()[0]['id'];
$X = Zmena::zive(); $X['texty']['sluzby_uvod'] = 'Skúšobná veta po príprave starých stránok: poradíme, spočítame a dovezieme domov.';
[$e1] = $zverejniM($X, 'Skúška po príprave');
$e = Zmena::vratit($idM2);
t('vrátenie prípravy, ktorá už nie je najnovšia, odmietnuté vetou pre majiteľa', $e1 === null && $e === Migracia::VETA_NEDA && Migracia::stav()['schema'] === 2 && !Zmena::koncept(), (string)$e1 . ' | ' . (string)$e);

// G. vrátenie staršej zálohy spred prípravy (zmena hodín): pôvodný obsah noviniek ostane, bloky sa nezmenia
$naMig();
$D0 = Zmena::zive();
$den = []; foreach ([1, 2, 3, 4, 5] as $d) $den[$d] = ['otvorene' => 1, 'od' => '07:00', 'do' => '16:00']; $den[6] = ['otvorene' => 1, 'od' => '07:00', 'do' => '11:30'];
[$H, $e] = Ulohy::hodiny($D0, ['den' => $den]);
[$e, $r] = $zverejniM($H, 'Hodiny pred prípravou');
t('pred prípravou: zmena hodín sa zverejní aj na stránkach noviniek bez oblasti novinka-obsah', $e === null && !$r['chyby'] && in_array($stare8[0], $r['zmenene'], true), implode(' | ', $r['chyby']));
$idH = Zmena::zalohy()[0]['id'];
Migracia::automaticky();
$blokyM = array_map(fn($p) => Vykreslenie::novinka(Zmena::zive(), $p)['bloky'] ?? null, $stare8);
$e = Zmena::vratit($idH);
$r = Zmena::priprav();
t('vrátenie staršej zálohy: náhľad stránok s pôvodným obsahom (obrázky width=640 bez úvodzoviek) bez chýb', $e === null && !$r['chyby'], (string)$e . implode(' | ', $r['chyby']));
$e = Zmena::zverejni();
t('vrátenie staršej zálohy: pôvodný obsah noviniek je na webe a bloky sa nezmenili', $e === null && !array_filter($stare8, fn($p) => !$obal((string)file_get_contents($wM($p))))
  && array_map(fn($p) => Vykreslenie::novinka(Zmena::zive(), $p)['bloky'] ?? null, $stare8) === $blokyM && !Zmena::stavWebu()['rozdielne'], (string)$e);

// H. pokazené stránky ostanú, ostatné sa pripravia; zmena telefónu prejde; Skúsiť znova
$naMig();
[$f1, $f2] = ['novinky/magic-floor-vynilova-podlaha.html', 'novinky/topstone-oprava-starych-chodnikov.html'];
$t1 = file_get_contents($wM($f1)); $t2 = file_get_contents($wM($f2));
$z1 = str_replace('<div class="content">', '<div class="content"><iframe src="https://www.example.com/"></iframe>', $t1);
$i2 = strpos($t2, '<div class="content">'); $j2 = strpos($t2, "\n", $i2); $k2 = $t2[$j2 - 1] === "\r" ? $j2 - 1 : $j2;
$z2 = substr($t2, 0, $k2) . '  ' . substr($t2, $j2 + 1);
file_put_contents($wM($f1), $z1); file_put_contents($wM($f2), $z2);
Migracia::automaticky();
t('pokazené stránky (iframe, dve medzery namiesto nového riadka) ostali bajtovo, ako boli', file_get_contents($wM($f1)) === $z1 && file_get_contents($wM($f2)) === $z2);
t('ostatné pôvodné novinky sa pripravili', count(array_filter($stare8, fn($p) => $obal((string)file_get_contents($wM($p))))) === 6 && Migracia::stav()['schema'] === 2);
$rk = Migracia::riadokKontroly();
t('kontrola servera: upozornenie s oboma stránkami a dôvodmi a tlačidlo Skúsiť znova', $rk[0] === 'upozornenie' && (bool)preg_match('/^Hotovo \d+ z \d+\. Ostala bez zmeny: /u', $rk[1]) && str_contains($rk[1], "($f1)") && str_contains($rk[1], "($f2)") && str_contains($rk[1], 'iframe') && str_contains($rk[1], 'oddeľovač') && $rk[2] === 'Skúsiť znova', $rk[1]);
$pb = array_values(array_filter(Prostredie::kontroly(false), fn($b) => $b['id'] === 'migracia'));
t('Prostredie::kontroly: riadok migracia je upozornenie', count($pb) === 1 && $pb[0]['stav'] === 'upozornenie');
$oz = Zmena::oznam();
t('oznam po čiastočnej príprave pomenuje novinky a odkáže na Skontrolovať server', is_array($oz) && $oz[0] === 'var' && str_contains($oz[1], 'Magic') && str_contains($oz[1], 'Skontrolovať server'), json_encode($oz, JSON_UNESCAPED_UNICODE));
$Dk = Zmena::zive();
[$X, $e] = Obsah::kontakt($Dk, ['mobil' => '0905 111 333', 'pevna' => $Dk['firma']['pevna'], 'email' => $Dk['firma']['email']]);
[$e, $r] = $zverejniM($X, 'Skúška telefónu');
t('zmena telefónu sa zverejní aj s nepripravenými stránkami (oblasť novinka-obsah sa na nich nečaká)', $e === null && !$r['chyby'] && in_array($f1, $r['zmenene'], true), (string)$e . implode(' | ', $r['chyby']));
[$X, $e] = Obsah::kontakt(Zmena::zive(), ['mobil' => $Dk['firma']['mobil'], 'pevna' => $Dk['firma']['pevna'], 'email' => $Dk['firma']['email']]);
[$e] = $zverejniM($X, 'Späť telefón');
// oprava pokazených stránok (zmena telefónu a jej vrátenie ich vrátili do bajtu; inak oprava na mieste)
$c1 = (string)file_get_contents($wM($f1)); $c2 = (string)file_get_contents($wM($f2));
file_put_contents($wM($f1), $c1 === $z1 ? $t1 : str_replace('<iframe src="https://www.example.com/"></iframe>', '', $c1));
$i2 = strpos($c2, '  ', strpos($c2, '<div class="content">'));
file_put_contents($wM($f2), $c2 === $z2 ? $t2 : substr($c2, 0, $i2) . (str_contains($t2, "\r\n") ? "\r\n" : "\n") . substr($c2, $i2 + 2));
$r = Migracia::spusti(true);
t('Skúsiť znova: opravené stránky sa pripravia, kontrola servera je v poriadku', $e === null && $r['stav'] === 'hotova' && $obal((string)file_get_contents($wM($f1))) && $obal((string)file_get_contents($wM($f2))) && Migracia::riadokKontroly()[0] === 'ok' && !Zmena::stavWebu()['rozdielne'],
  json_encode([$e, $r['stav'], $r['zle']], JSON_UNESCAPED_UNICODE));

// I. novinka pridaná v správe pred aktualizáciou (stará kostra): prázdna oblasť, bloky [] a pridaný cenník sa vykreslí
[$X, $e, , $nidM] = Obsah::novinka(Zmena::zive(), null, ['nazov' => 'Novinka zo starej kostry', 'popis' => 'Novinka pridaná v správe pred aktualizáciou, len na overenie prípravy stránok.', 'text' => 'Odsek novinky.'], []);
[$e2] = $zverejniM($X, 'Nová novinka');
$pnM = "novinky/$nidM.html";
$naMig();
$tn = (string)file_get_contents($wM($pnM));
t('novinka zo starej kostry: stránka bez oblasti novinka-obsah, údaje bez blokov', $e === null && $e2 === null && !str_contains($tn, 'novinka-obsah') && (bool)preg_match('#<div class="wrap">\r?\n<!--s:novinka-doplnok-->#', $tn) && !array_key_exists('bloky', $novM($nidM)));
Migracia::automaticky();
$tn2 = (string)file_get_contents($wM($pnM));
t('novinka zo starej kostry: prázdna oblasť pred doplnkom, bloky [] a veta v Histórii', str_contains($tn2, '<!--s:novinka-obsah--><!--/s:novinka-obsah--><!--s:novinka-doplnok-->') && $bezZn($tn2) === $tn && $novM($nidM)['bloky'] === []
  && str_contains(implode(' ', Zmena::zalohy()[0]['zmeny']), 'miesto na ďalší obsah: Novinka zo starej kostry'));
$X = Zmena::zive();
foreach ($X['novinky']['novinky'] as &$x) if ($x['id'] === $nidM) $x['bloky'][] = ['id' => Bloky::noveId(), 'typ' => 'cennik', 'nadpis' => 'Cenník', 'polozky' => [['nazov' => 'Skúšobný tovar', 'pozn' => 'kus, cena s DPH', 'cena' => '4,20 €']]];
unset($x);
Zmena::ulozKoncept($X, 'Cenník v novinke'); $r = Zmena::priprav();
t('novinka zo starej kostry: pridaný cenník sa vykreslí', !$r['chyby'] && str_contains((string)Zmena::stagingSubor($pnM), '<!--s:novinka-obsah--><div class="content"><h2 class="sh rv"><span class="dr"><span>Cenník</span></span></h2><div class="cennik"><article class="cen rv"><div><b>Skúšobný tovar</b>'), implode(' | ', $r['chyby']));
Zmena::zahodKoncept();

// J. skrytá pôvodná novinka: prázdna oblasť, veta v Histórii; znova zobrazená má obsah; skrytie veľkej novinky len upozorní
$naMig();
$gid = 'garaze-zahradne-domceky'; $pg = "novinky/$gid.html";
[$X] = Obsah::novinkaViditelnost(Zmena::zive(), $gid, false);
[$e] = $zverejniM($X, 'Skrytie novinky pred prípravou');
$tg = (string)file_get_contents($wM($pg));
Migracia::automaticky();
$tg2 = (string)file_get_contents($wM($pg));
t('skrytá pôvodná novinka: oblasť prázdna, starý obsah zmizol, inak stránka bez zmeny', $e === null && str_contains($tg2, '<!--s:novinka-obsah--><!--/s:novinka-obsah--><!--s:novinka-doplnok-->') && !str_contains($tg2, '<div class="content">')
  && Vykreslenie::bez_znaciek($tg2) === Vykreslenie::bez_znaciek((string)preg_replace('#<div class="content">.*</div>(?=<!--s:novinka-doplnok-->)#s', '', $tg)) && !empty($novM($gid)['bloky']) && !Zmena::stavWebu()['rozdielne']);
t('skrytá pôvodná novinka: veta v Histórii', str_contains(implode(' ', Zmena::zalohy()[0]['zmeny']), 'Zo skrytej novinky ' . $novM($gid)['nazov'] . ' zmizol starý obsah'));
[$X] = Obsah::novinkaViditelnost(Zmena::zive(), $gid, true);
[$e, $r] = $zverejniM($X, 'Zobrazenie novinky');
preg_match('#<!--s:novinka-obsah-->.*?<!--/s:novinka-obsah-->#s', (string)$balikM[$pg], $mo);
t('znova zobrazená novinka má pôvodný obsah z blokov', $e === null && !$r['chyby'] && isset($mo[0]) && strlen($mo[0]) > 1000 && str_contains((string)file_get_contents($wM($pg)), $mo[0]), (string)$e . implode(' | ', $r['chyby']));
[$X] = Obsah::novinkaViditelnost(Zmena::zive(), 'vyrobky-z-plastu', false);
Zmena::ulozKoncept($X, 'Skrytie veľkej novinky'); $r = Zmena::priprav();
t('skrytie veľkej pripravenej novinky: kontrola veľkosti len upozorní', !$r['chyby'] && (bool)preg_grep('/bude kratšia \(odstránili ste veľkú časť obsahu\)/u', $r['varovania']), implode(' | ', array_merge($r['chyby'], $r['varovania'])));
Zmena::zahodKoncept();

// K. prerušený zápis prípravy: web sa vráti, ďalšie otvorenie prípravu zopakuje
$naMig();
$s0 = $stavM(); $h0 = count(Zmena::zalohy());
Ulozisko::$zlyhajPri = 3; Migracia::automaticky(); Ulozisko::$zlyhajPri = 0;
t('prerušený zápis prípravy: stránky a údaje ako pred ňou, bez záznamu v Histórii a bez denníka zápisu', $stavM() === $s0 && count(Zmena::zalohy()) === $h0 && !is_file(Nastavenie::d('zurnal.json')) && Migracia::stav()['schema'] === 1 && !glob(Nastavenie::w('novinky/*.tmp-*')));
Migracia::automaticky();
t('prerušený zápis prípravy: ďalšie otvorenie správy prípravu zopakuje', Migracia::stav()['schema'] === 2 && count(array_filter($stare8, fn($p) => $obal((string)file_get_contents($wM($p))))) === 8);

// L. skutočný súbor zo živého webu (CRLF, bez data-asistent a odkazu Ochrana údajov v päte)
$naMig();
$pz = 'novinky/vyrobky-z-plastu.html';
$fix = (string)file_get_contents(__DIR__ . '/zivy/vyrobky-z-plastu.html');
$fixS = Vykreslenie::prepis($fix, $pz, Zmena::sKonstantami(Zmena::zive()));   // oblasti podľa údajov kópie (testy vyššie menili údaje), mimo nich bajty živého súboru
file_put_contents($wM($pz), $fixS);
t('živý súbor: CRLF, bez data-asistent a bez odkazu Ochrana údajov, bez oblasti novinka-obsah', substr_count($fix, "\r\n") === substr_count($fix, "\n") && substr_count($fix, "\n") > 100 && !str_contains($fix, 'data-asistent') && !str_contains($fix, 'ochrana-udajov') && !str_contains($fix, 'novinka-obsah'),
  $fixS === $fix ? 'oblasti bez zmeny' : 'oblasti zosúladené s údajmi kópie');
Migracia::automaticky();
$tz = (string)file_get_contents($wM($pz));
t('živý súbor sa pripravil: mimo dvoch značiek je každý bajt rovnaký, obsah s CRLF ostal', substr_count($tz, $ZN[0]) === 1 && substr_count($tz, $ZN[1]) === 1 && $bezZn($tz) === $fixS && $obal($tz) && str_contains($tz, "</div><!--/s:novinka-obsah--><!--s:novinka-doplnok-->")
  && substr_count($tz, "\r\n") === substr_count($tz, "\n") && !in_array($pz, Zmena::stavWebu()['rozdielne'], true) && in_array($pz, Migracia::stav()['migracia']['kroky']['novinky-obsah']['ok'] ?? [], true));

// M. druhé zariadenie po dokončenej príprave a chýbajúci súbor v správe o príprave
$v0 = (string)file_get_contents(Nastavenie::d('data/verzia.json'));
$r = Migracia::spusti(false);
t('príprava bez potreby (druhé zariadenie čakalo na zámok): nič nezapíše, správa o príprave ostane', $r['stav'] === 'bez-zmeny' && (string)file_get_contents(Nastavenie::d('data/verzia.json')) === $v0, json_encode($r, JSON_UNESCAPED_UNICODE));
$bm = null; foreach ($novM('betonove-vyrobky')['bloky'] as $b) { foreach ($b['fotky'] ?? [] as $f) if (str_starts_with($f['src'] ?? '', 'img/p/')) { $bm = $f['src']; break 2; } }
rename($wM($bm), $wM($bm) . '.bok');
Migracia::spusti(true);
$rk = Migracia::riadokKontroly();
$chm = Migracia::stav()['migracia']['kroky']['novinky-obsah']['chybajuce'] ?? [];
rename($wM($bm) . '.bok', $wM($bm));
Migracia::spusti(true);
t('Skúsiť znova na pripravenom webe: chýbajúci súbor ostane v správe o príprave a v kontrole servera', in_array(['stranka' => 'novinky/betonove-vyrobky.html', 'subor' => $bm], $chm, true) && $rk[0] === 'upozornenie' && str_contains($rk[1], "Na stránke chýba súbor: $bm")
  && !isset(Migracia::stav()['migracia']['kroky']['novinky-obsah']['chybajuce']), json_encode([$bm, $chm, $rk], JSON_UNESCAPED_UNICODE));

echo "Úpravy obsahu novinky v blokoch (obrazovka bloku, Obsah::blok, karta, texty pre Google, stará cena, chat)\n";
// web je po príprave (časť L); úpravy idú cez Obsah:: tak, ako ich pošle obrazovka bloku (sprava/obrazovky/bloky.php)
require_once "$WEB/sprava/obrazovky/bloky.php";
if (Zmena::koncept()) Zmena::zahodKoncept();
Ulozisko::$zlyhajPri = 0;
$NB = "\u{a0}";
$nb = fn(string $x) => str_replace("\u{a0}", ' ', $x);
$kid = 'dekoracne-kamene'; $pk = "novinky/$kid.html";
// formulár cenníka, ako ho pošle obrazovka (uložené riadky r0…, prázdny nový riadok n0); $zmen(&$post) ho upraví
$formC = function (array $n, ?callable $zmen = null): array {
    $b = $n['bloky'][0];
    $p = ['verzia' => (string)$n['verzia'], 'nadpis' => $b['nadpis'] ?? '', 'podnadpis' => $b['podnadpis'] ?? '', 'poznamka' => $b['poznamka'] ?? '', 'poradie' => [], 'r' => [], '_cely' => '1'];
    foreach ($b['polozky'] as $i => $r) { $p['poradie'][] = "r$i"; $p['r']["r$i"] = ['nazov' => $r['nazov'], 'pozn' => $r['pozn'], 'cena' => $r['cena']]; }
    $p['poradie'][] = 'n0'; $p['r']['n0'] = ['nazov' => '', 'pozn' => '', 'cena' => ''];
    if ($zmen) $zmen($p);
    return $p;
};
$nD = function (array $D, string $id): array { foreach ($D['novinky']['novinky'] as $n) if ($n['id'] === $id) return $n; throw new RuntimeException("novinka $id"); };
// odpoveď chatu o cene (príprava ju skopíruje z assets/asistent-otazky.json, ak je asistent na webe; v balíku nie je)
$X = Zmena::zive();
foreach ($X['novinky']['novinky'] as &$x) if ($x['id'] === $kid) $x['asistent'] = ['id' => 'novinky-kamene', 'odpoved' => 'Dekoračné kamene sú vo vreciach 25 kg, ceny s DPH: kamenná kôra od 8,95 € za vrece, mramorový okruhliak biely 11,20 €.'];
unset($x);
[$e] = $zverejniM($X, 'Odpoveď chatu');
$D = Zmena::zive(); $kn = $nD($D, $kid); $bidK = $kn['bloky'][0]['id'];
$stranaK = (string)file_get_contents($wM($pk));
// 1. nezmenený formulár: blok do bajtu rovnaký (typografia len na zmenené polia, nezlomiteľné medzery ostávajú)
[$X, $e, , $blok] = Obsah::blok($D, $kid, $bidK, $formC($kn), []);
t('blok: nezmenený formulár cenníka uloží blok do bajtu rovnaký (aj nezlomiteľné medzery)', $e === null && $blok === $kn['bloky'][0] && json_encode($nD($X, $kid)['bloky']) === json_encode($kn['bloky']), (string)$e);
// 2. 11,20 → 11,90 v oboch riadkoch M16: náhľad hlási len stránku novinky (a index hľadania, mapu webu)
$f = $formC($kn, function (&$p) { $p['r']['r0']['cena'] = '11,90'; $p['r']['r1']['cena'] = '11,90 €'; });
[$X, $e, , $blok] = Obsah::blok($D, $kid, $bidK, $f, []);
$r0 = $blok['polozky'] ?? [];
t('blok: zmenená cena dostane tvar webu (11,90 € s nezlomiteľnou medzerou), ostatné riadky do bajtu', $e === null && $r0[0]['cena'] === "11,90{$NB}€" && $r0[1]['cena'] === "11,90{$NB}€" && $r0[2] === $kn['bloky'][0]['polozky'][2] && $r0[0]['nazov'] === $kn['bloky'][0]['polozky'][0]['nazov'] && $nD($X, $kid)['verzia'] === $kn['verzia'] + 1, (string)$e);
$vety = Rozdiel::vety($D, $X);
t('blok: Čo sa zmení – „cenník: M16 … 11,20 € → 11,90 €“', (bool)preg_grep('/^Novinka „Dekoračné kamene“ – cenník: M16 Mramor okruhliak 2-4 cm, biely 11,20 € → 11,90 €$/u', array_map($nb, $vety)), implode(' | ', $vety));
$sc = Obsah::stareCeny($D, $X);
$sk = array_values(array_filter($sc['ceny'], fn($x) => $x['id'] === $kid && $x['stara'] === '11,20'));
t('stará cena: 11,20 € ostala v popise pre Google a v odpovedi chatu, nová je 11,90', count($sk) === 1 && $sk[0]['nova'] === '11,90' && $sk[0]['kde'] === ['Popis pre Google', 'Odpoveď chatu'], json_encode($sc, JSON_UNESCAPED_UNICODE));
// znalosti chatu na serveri (súbor mimo údajov správy): len na vedomie
@mkdir(Nastavenie::w('asistent/znalosti'), 0755, true);
file_put_contents(Nastavenie::w(Vykreslenie::ASISTENT_ZNALOSTI), "## Novinky v ponuke\n- Dekoračné kamene vo vreciach 25 kg: mramorový okruhliak biely 11,20 €.\n- Iné 11,20 € bez názvu.\n");
$sc2 = Obsah::stareCeny($D, $X);
unlink(Nastavenie::w(Vykreslenie::ASISTENT_ZNALOSTI)); @rmdir(Nastavenie::w('asistent/znalosti')); @rmdir(Nastavenie::w('asistent'));
t('stará cena: znalosti chatu na serveri sú len na vedomie', ($sc2['subory'][Vykreslenie::ASISTENT_ZNALOSTI] ?? null) === ['11,20'] && $sc['subory'] === []);
[$Y, $e, $kolko] = Obsah::nahradCenyNovinky($D, $X, $kid);
$ky = $nD($Y, $kid);
t('Nahradiť starú cenu aj tam: popis pre Google a odpoveď chatu majú 11,90 €, nič iné sa nezmenilo', $e === null && $kolko === 1 && str_contains($ky['seo']['popis'], 'okruhliak za 11,90 €') && !str_contains($ky['seo']['popis'], '11,20')
  && str_contains($ky['asistent']['odpoved'], 'biely 11,90 €') && $ky['popis'] === $kn['popis'] && $ky['seo']['h1'] === $kn['seo']['h1'] && Obsah::stareCeny($D, $Y)['ceny'] === [], (string)$e);
[$e, $r] = $zverejniM($Y, 'Novinka: Dekoračné kamene');
$zm = $r['zmenene'];
t('náhľad: zmení sa len stránka novinky (a index hľadania, mapa webu)', $e === null && !$r['chyby'] && in_array($pk, $zm, true) && !array_diff($zm, [$pk, 'assets/index.json', 'sitemap.xml']), json_encode([$e, $zm, $r['chyby']], JSON_UNESCAPED_UNICODE));
$stranaK2 = (string)file_get_contents($wM($pk));
t('po zverejnení: nová cena na stránke (cenník aj popis pre Google), zvyšok stránky bez zmeny', substr_count($stranaK2, "<strong>11,90{$NB}€</strong>") === 2 && str_replace('11,90', '11,20', $stranaK2) === $stranaK && !Zmena::stavWebu()['rozdielne'], (string)substr_count($stranaK2, '11,90'));
$uvod = (string)file_get_contents($wM('index.html'));
t('karta s najnižšou cenou ostala „od 8,95 €“ (najnižšia cena sa nezmenila)', str_contains($nb($uvod), '<b>od 8,95 €</b>'));
// 3. najnižšia cena 8,95 → 9,40: karta na úvode a v Novinkách ukáže novú cenu
$kn = $novM($kid);
[$X, $e] = Obsah::blok(Zmena::zive(), $kid, $bidK, $formC($kn, function (&$p) { $p['r']['r3']['cena'] = '9,40'; $p['r']['r4']['cena'] = '9,40 €'; }), []);
$vety = array_map($nb, Rozdiel::vety(Zmena::zive(), $X));
t('karta: Čo sa zmení hovorí aj o karte „od 8,95 € → od 9,40 €“', $e === null && in_array('Novinka „Dekoračné kamene“: malá karta v zozname noviniek od 8,95 € → od 9,40 €', $vety, true), implode(' | ', $vety));
[$e, $r] = $zverejniM($X, 'Novinka: Dekoračné kamene');
t('karta: po zverejnení úvod aj Novinky ukážu „od 9,40 €“', $e === null && str_contains($nb((string)file_get_contents($wM('index.html'))), '<b>od 9,40 €</b>') && str_contains($nb((string)file_get_contents($wM('novinky/index.html'))), '<b>od 9,40 €</b>')
  && in_array('index.html', $r['zmenene'], true), json_encode([$e, $r['chyby']], JSON_UNESCAPED_UNICODE));
// 4. pridať, odstrániť a posunúť riadky
$kn = $novM($kid);
$f = $formC($kn, function (&$p) { $p['poradie'] = ['r1', 'r0', 'r2', 'r3', 'r4', 'n0']; $p['r']['r3']['zmazat'] = '1'; $p['r']['n0'] = ['nazov' => 'Kamenná kôra 10-20 cm', 'pozn' => 'vrece 25 kg, cena s DPH', 'cena' => 'od 9,40 €/vrece']; });
[$X, $e, , $blok] = Obsah::blok(Zmena::zive(), $kid, $bidK, $f, []);
$mena = array_map(fn($r) => $nb($r['nazov']), $blok['polozky'] ?? []);
t('riadky: nový riadok na konci, odstránený chýba, prvé dva vymenené', $e === null && $mena === ['M16 Mramor okruhliak 4-6 cm, biely', 'M16 Mramor okruhliak 2-4 cm, biely', 'Nero Ebono okruhliak 3-5 cm, čierny', 'Kamenná kôra 3-10 cm', 'Kamenná kôra 10-20 cm']
  && $blok['polozky'][4] === ['nazov' => "Kamenná kôra 10-20{$NB}cm", 'pozn' => "vrece 25{$NB}kg, cena s DPH", 'cena' => "od 9,40{$NB}€/vrece"], json_encode([$e, $mena], JSON_UNESCAPED_UNICODE));
$vety = array_map($nb, Rozdiel::vety(Zmena::zive(), $X));
t('riadky: Čo sa zmení – pribudol, odstránený, iné poradie', in_array('Novinka „Dekoračné kamene“ – cenník: pribudol riadok Kamenná kôra 10-20 cm od 9,40 €/vrece', $vety, true)
  && in_array('Novinka „Dekoračné kamene“ – cenník: odstránený riadok Kamenná kôra 1-3 cm 9,40 €', $vety, true) && in_array('Novinka „Dekoračné kamene“ – cenník: iné poradie riadkov', $vety, true), implode(' | ', $vety));
// 5. zlé vstupy
$zlyVstup = fn(callable $zm) => Obsah::blok(Zmena::zive(), $kid, $bidK, $formC($novM($kid), $zm), [])[1];
$e1 = $zlyVstup(function (&$p) { $p['r']['r0']['cena'] = '12abc'; });
$e2 = $zlyVstup(function (&$p) { $p['r']['r0']['nazov'] = 'Kameň <script>alert(1)</script>'; });
$e3 = $zlyVstup(function (&$p) { $p['poznamka'] = 'Poznámka {{x}}'; });
$e4 = $zlyVstup(function (&$p) { $p['r']['r0']['nazov'] = 'Kameň **biely'; });
$e5 = $zlyVstup(function (&$p) { foreach ($p['r'] as &$x) $x['zmazat'] = '1'; });
t('zlé vstupy: cena, značky, {{ }}, nespárované **, prázdny cenník – veta pre majiteľa', str_contains((string)$e1, Bloky::VETA_CENA) && str_contains((string)$e2, 'nepoužívajte znaky') && str_contains((string)$e3, 'nepoužívajte znaky')
  && str_contains((string)$e4, 'tučné písmo nie je uzavreté') && !str_contains((string)$e4, '**') && str_contains((string)$e5, 'aspoň jeden riadok'), json_encode([$e1, $e2, $e3, $e4, $e5], JSON_UNESCAPED_UNICODE));
[$X, $e, , $blok] = Obsah::blok(Zmena::zive(), $kid, $bidK, $formC($novM($kid), function (&$p) { $p['r']['r0']['nazov'] = 'M16 **biely** & „mramor“'; }), []);
$html = Vykreslenie::bloky_html([$blok], $pk);
t('**tučné** sa vykreslí ako <strong>, & a úvodzovky escapované', $e === null && str_contains($html, '<b>M16 <strong>biely</strong> &amp; „mramor“</b>'), substr($html, 0, 300));
t('ceny v rozšírenom tvare: od, rozpätie, %, zátvorka, na dopyt; všetky ceny akcií bez zmeny', Bloky::cena('od 8,95 €/m2') === 'od 8,95 €/m2' && Bloky::cena('9,22-12,36 €/m²') === '9,22 – 12,36 €/m²' && Bloky::cena('20%') === '20 %'
  && Bloky::cena('8,95 € (25 kg)') === '8,95 € (25 kg)' && Bloky::cena('na dopyt') === 'na dopyt' && Bloky::cena('4.42') === '4,42 €' && Bloky::cena('12abc') === null && Bloky::cena('4 €<b>') === null
  && !array_filter($ceny, fn($c) => Bloky::cena($c) !== $c));
// 6. podsunuté id bloku, cesta v kľúči riadka, src a subor vo formulári, medzera
$Dz = Zmena::zive(); $gid = 'garaze-zahradne-domceky'; $gn = $nD($Dz, $gid);
$e1 = Obsah::blok($Dz, $kid, 'zzzzzz', $formC($novM($kid)), [])[1];
$e2 = Obsah::blok($Dz, $gid, $gn['bloky'][1]['id'], ['verzia' => $gn['verzia']], [])[1];
[$X, $e3, , $blok] = Obsah::blok($Dz, $kid, $bidK, $formC($novM($kid), function (&$p) { $p['poradie'][] = '../../x'; $p['r']['../../x'] = ['nazov' => 'Cudzí', 'pozn' => '', 'cena' => '1 €']; }), []);
$fb = null; foreach ($gn['bloky'] as $b) if ($b['typ'] === 'fotky') { $fb = $b; break; }
$fp = ['verzia' => $gn['verzia'], 'poradie' => ['r0'], 'f' => ['r0' => ['popis' => 'Nový popis', 'src' => 'img/x.webp', 'w' => '1', 'subor' => 'pdf/x.pdf', 'lupa' => 'span']]];
[$X, $e4, , $blokF] = Obsah::blok($Dz, $gid, $fb['id'], $fp, []);
t('podsunuté: neexistujúci blok a medzera odmietnuté, kľúč riadka s cestou vynechaný', str_contains((string)$e1, 'časť stránky už neexistuje') && str_contains((string)$e2, 'časť stránky už neexistuje') && $e3 === null && count($blok['polozky']) === count($novM($kid)['bloky'][0]['polozky']));
t('podsunuté: src, rozmery, subor a lupa z formulára sa ignorujú (len popis), neposlané fotky ostanú', $e4 === null && $blokF['fotky'][0]['src'] === $fb['fotky'][0]['src'] && $blokF['fotky'][0]['w'] === $fb['fotky'][0]['w'] && $blokF['fotky'][0]['lupa'] === $fb['fotky'][0]['lupa']
  && $blokF['fotky'][0]['popis'] === 'Nový popis' && count($blokF['fotky']) === count($fb['fotky']) && array_slice($blokF['fotky'], 1) === array_slice($fb['fotky'], 1), (string)$e4);
// 7. súbeh: stará verzia novinky a stav obrazovky (_z)
$kn = $novM($kid);
$fStara = $formC($kn); $fStara['verzia'] = (string)($kn['verzia'] - 1);
t('súbeh: formulár so starou verziou novinky sa neuloží', str_contains((string)Obsah::blok(Zmena::zive(), $kid, $bidK, $fStara, [])[1], 'Medzitým túto novinku niekto zmenil'));
$z0 = Zmena::stavUdajov();
[$X] = Obsah::blok(Zmena::zive(), $kid, $bidK, $formC($kn, function (&$p) { $p['r']['r0']['cena'] = '12,10'; }), []);
Zmena::ulozKoncept($X, 'Novinka: Dekoračné kamene', ['novinka', ['id' => $kid]]);
Zmena::zObrazovky($z0);
[$X2] = Obsah::blok(Zmena::pracovne(), $kid, $bidK, $formC($nD(Zmena::pracovne(), $kid), function (&$p) { $p['r']['r1']['cena'] = '12,20'; }), []);
$e = Zmena::ulozKoncept($X2, 'Novinka: Dekoračné kamene');
Zmena::zObrazovky(null);
t('súbeh: obrazovka zo stavu pred inou úpravou (pole _z) sa neuloží', str_contains((string)$e, 'Medzitým') && $nD(Zmena::koncept()['data'], $kid)['bloky'][0]['polozky'][1]['cena'] !== "12,20{$NB}€", (string)$e);
t('návrat z náhľadu po úprave bloku vedie na novinku', Zmena::navrat(Zmena::koncept()) === ['novinka', ['id' => $kid]]);
Zmena::zahodKoncept();
// 8. bloky: nadpis, text (typografia len zmeneného odseku), zoznam, posun (medzera sa preskočí), odstránenie, nový blok
$Dz = Zmena::zive(); $gn = $nD($Dz, $gid);
$tid = 'topstone-oprava-starych-chodnikov'; $tn = $nD($Dz, $tid); $tb = null; foreach ($tn['bloky'] as $b) if ($b['typ'] === 'text' && count($b['odseky']) > 1) { $tb = $b; break; }
$od = $tb['odseky']; $od[1] = 'Nový odsek: balenie 25 kg, cena 5 - 6 €.';
[$X, $e, , $blokT] = Obsah::blok($Dz, $tid, $tb['id'], ['verzia' => $tn['verzia'], 'text' => implode("\n\n", array_map($nb, $od))], []);
t('text: nezmenené odseky do bajtu, zmenený dostane typografiu webu', $e === null && $blokT['odseky'][0] === $tb['odseky'][0] && $blokT['odseky'][1] === "Nový odsek: balenie 25{$NB}kg, cena 5 – 6{$NB}€." && count($blokT['odseky']) === count($tb['odseky']), json_encode([$e, $blokT['odseky'][1] ?? null], JSON_UNESCAPED_UNICODE));
[$e, $r] = $zverejniM($X, 'Text novinky');
$ts = (string)file_get_contents($wM("novinky/$tid.html"));
t('text: zverejnený; stránka s pôvodnými obrázkami width=640 bez úvodzoviek prejde kontrolami', $e === null && !$r['chyby'] && str_contains($ts, 'width=640 height=') && str_contains($ts, "balenie 25{$NB}kg, cena 5 – 6{$NB}€.") && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $r['chyby']], JSON_UNESCAPED_UNICODE));
$Dz = Zmena::zive(); $tn = $nD($Dz, $tid); $gn = $nD($Dz, $gid);
$hb = null; foreach ($tn['bloky'] as $b) if ($b['typ'] === 'nadpis') { $hb = $b; break; }
[$X, $e, , $blokH] = Obsah::blok($Dz, $tid, $hb['id'], ['verzia' => $tn['verzia'], 'text' => 'Dekory podláh', 'velkost' => '3', 'podnadpis' => 'nepoužije sa'], []);
t('nadpis: text a veľkosť (malý nadpis bez malého textu vedľa)', $e === null && $blokH['id'] === $hb['id'] && $blokH['velkost'] === 3 && !isset($blokH['podnadpis']) && $blokH['text'] === 'Dekory podláh', (string)$e);
$m = array_search('medzera', array_column($gn['bloky'], 'typ'), true);
[$X, $e] = Obsah::blokPosun($Dz, $gid, $gn['bloky'][$m + 1]['id'], -1, $gn['verzia']);
t('posun ↑ preskočí prázdny riadok (medzera)', $e === null && array_column($nD($X, $gid)['bloky'], 'id') === array_merge([$gn['bloky'][$m + 1]['id']], array_column(array_slice($gn['bloky'], 0, $m + 1), 'id'), array_column(array_slice($gn['bloky'], $m + 2), 'id')));
[$X2, $e] = Obsah::blokPosun($X, $gid, $gn['bloky'][$m + 1]['id'], 1, $nD($X, $gid)['verzia']);
$bezMedzier = fn(array $bl) => array_column(array_filter($bl, fn($b) => $b['typ'] !== 'medzera'), 'id');
t('posun ↓ vráti poradie (bez prázdneho riadka)', $e === null && $bezMedzier($nD($X2, $gid)['bloky']) === $bezMedzier($gn['bloky']));
[$X, $e] = Obsah::blokZmazat($Dz, $gid, $gn['bloky'][0]['id'], $gn['verzia']);
$vety = array_map($nb, Rozdiel::vety($Dz, $X));
t('odstránenie časti: zmizne z údajov, Čo sa zmení „odstránená časť Nadpis …“', $e === null && count($nD($X, $gid)['bloky']) === count($gn['bloky']) - 1 && (bool)preg_grep('/^Novinka „.*“: odstránená časť Nadpis „/u', $vety), implode(' | ', $vety));
// výrobky a tabuľka: nezmenený formulár = blok do bajtu; zmena názvu, parameter, odstránená fotka, nový výrobok, bunka, riadok
$Dz = Zmena::zive(); $gn = $nD($Dz, $gid);
$vb = null; foreach ($gn['bloky'] as $b) if ($b['typ'] === 'vyrobky' && (!$vb || count($b['polozky']) > count($vb['polozky']))) $vb = $b;
$formV = function (array $b, string $ver): array {
    $p = ['verzia' => $ver, 'poradie' => [], 'v' => [], '_cely' => '1'];
    foreach ($b['polozky'] as $i => $it) {
        $p['poradie'][] = "r$i";
        $x = ['nazov' => (string)($it['nazov'] ?? ''), 'text' => implode("\n\n", array_column($it['texty'], 't')), 'zoznam' => implode("\n", $it['zoznam']), 'par' => [], 'f' => [], 'pdf' => []];
        foreach ($it['parametre'] as $j => [$k, $h]) $x['par']["r$j"] = ['n' => $k, 'h' => $h];
        foreach ($it['fotky'] as $j => $f) $x['f']["r$j"] = ['popis' => ($f['zdroj'] ?? '') === 'sprava' || $it['druh'] === 'clanok' ? (string)($f['popis'] ?? '') : (string)($f['alt'] ?? '')];
        foreach ($it['pdf'] as $j => $o) $x['pdf']["r$j"] = ['text' => $o['text']];
        $p['v']["r$i"] = $x;
    }
    return $p;
};
[$X, $e, , $blokV] = Obsah::blok($Dz, $gid, $vb['id'], $formV($vb, (string)$gn['verzia']), []);
t('výrobky: nezmenený formulár (' . count($vb['polozky']) . ' výrobkov) uloží blok do bajtu rovnaký', $e === null && $blokV === $vb, (string)$e);
$fv = $formV($vb, (string)$gn['verzia']);
$i0 = null; foreach ($vb['polozky'] as $i => $it) if (count($it['fotky']) >= 1) { $i0 = $i; break; }
$fv['v']["r$i0"]['nazov'] = 'Garáž **3511** nová';
$fv['v']["r$i0"]['par']['n0'] = ['n' => 'Farba', 'h' => 'sivá'];
$fv['v']["r$i0"]['f']['r0']['zmazat'] = '1';
$fv['v']['n1'] = ['nazov' => 'Garáž 7000', 'text' => 'Nová garáž na objednávku.', 'zoznam' => "pozinkovaný plech\nbrána s pružinami", 'par' => ['n0' => ['n' => 'Rozmer', 'h' => '7 × 6 m']]];
array_unshift($fv['poradie'], 'n1');
[$X, $e, , $blokV] = Obsah::blok($Dz, $gid, $vb['id'], $fv, []);
$it0 = $blokV['polozky'][$i0 + 1] ?? [];
t('výrobky: nový výrobok prvý, zmenený názov, pridaný parameter, odstránená fotka, ostatné výrobky do bajtu', $e === null && $blokV['polozky'][0]['nazov'] === 'Garáž 7000' && $blokV['polozky'][0]['druh'] === 'karta' && $blokV['polozky'][0]['parametre'] === [['Rozmer', "7{$NB}× 6{$NB}m"]]
  && $it0['nazov'] === 'Garáž **3511** nová' && end($it0['parametre']) === ['Farba', 'sivá'] && $it0['fotky'] === array_slice($vb['polozky'][$i0]['fotky'], 1)
  && array_slice($blokV['polozky'], $i0 + 2) === array_slice($vb['polozky'], $i0 + 1) && str_contains(Vykreslenie::bloky_html([$blokV], "novinky/$gid.html"), '<h3>Garáž <strong>3511</strong> nová</h3>'),
  json_encode([$e, $i0, $it0['nazov'] ?? null], JSON_UNESCAPED_UNICODE));
$en = $nD($Dz, 'ekostyren'); $tbB = null; foreach ($en['bloky'] as $b) if ($b['typ'] === 'tabulka') { $tbB = $b; break; }
$formT = function (array $b, string $ver): array { $p = ['verzia' => $ver, 'poradie' => [], 't' => [], '_cely' => '1']; foreach ($b['riadky'] as $i => $r) { $p['poradie'][] = "r$i"; $p['t']["r$i"] = array_column($r, 't'); } return $p; };
[$X, $e, , $blokT] = Obsah::blok($Dz, 'ekostyren', $tbB['id'], $formT($tbB, (string)$en['verzia']), []);
$ft = $formT($tbB, (string)$en['verzia']); $ft['t']['r2'][2] = '1300'; $ft['t']['r3']['zmazat'] = '1'; $ft['poradie'][] = 'n0'; $ft['t']['n0'] = ['Voda', '(litre)', '80'];
[$X, $e2, , $blokT2] = Obsah::blok($Dz, 'ekostyren', $tbB['id'], $ft, []);
$st = 0; foreach ($tbB['riadky'][0] as $c) $st += $c['cs'] ?? 1;
t('tabuľka: nezmenená do bajtu; zmenená bunka, odstránený riadok, nový riadok so stĺpcami prvého riadka (zlúčené bunky ostanú)', $e === null && $blokT === $tbB && $e2 === null && $blokT2['riadky'][2][2]['t'] === '1300' && count($blokT2['riadky']) === count($tbB['riadky'])
  && $blokT2['riadky'][0] === $tbB['riadky'][0] && $blokT2['riadky'][3] === $tbB['riadky'][4] && count(end($blokT2['riadky'])) === $st && end($blokT2['riadky'])[0] === ['t' => 'Voda'] && end($blokT2['riadky'])[3] === ['t' => ''], json_encode([$e, $e2], JSON_UNESCAPED_UNICODE));
// nová novinka zo správy: bloky [], pridaný cenník aj fotky a PDF (Subory: rovnaké limity a kontroly)
[$X, $e, , $nidB] = Obsah::novinka(Zmena::zive(), null, ['nazov' => 'Palety a obaly', 'popis' => 'Palety EUR a ďalšie obaly priamo v predajni, ceny na stránke novinky.', 'text' => 'Odsek novinky.', 'seo_h1' => '', 'seo_titulok' => '', 'seo_popis' => ''], []);
$nn = $nD($X, $nidB);
[$X, $e1, , $blokN] = Obsah::blok($X, $nidB, 'nova', ['verzia' => $nn['verzia'], 'typ' => 'cennik', 'nadpis' => 'Cenník paliet', 'podnadpis' => '', 'poznamka' => '', 'poradie' => ['n0', 'n1'], 'r' => ['n0' => ['nazov' => 'Paleta EUR', 'pozn' => 'kus', 'cena' => '12,50'], 'n1' => ['nazov' => 'Paleta nevratná', 'pozn' => '', 'cena' => 'na dopyt']]], []);
$nn = $nD($X, $nidB);
[$X, $e2, , $blokF] = Obsah::blok($X, $nidB, 'nova', ['verzia' => $nn['verzia'], 'typ' => 'fotky', 'foto_popis' => 'Palety v predajni'], ['foto' => nahraj("$VST/letak.jpg")]);
$nn = $nD($X, $nidB);
[$X, $e3, , $blokP] = Obsah::blok($X, $nidB, 'nova', ['verzia' => $nn['verzia'], 'typ' => 'pdf', 'pdf_text' => 'Technický list paliet (PDF)'], ['pdf' => nahraj("$VST/letak.pdf", 'application/pdf')]);
$nn = $nD($X, $nidB);
$e4 = Obsah::blok($X, $nidB, 'nova', ['verzia' => $nn['verzia'], 'typ' => 'pdf', 'pdf_text' => 'Zlé PDF'], ['pdf' => nahraj("$VST/zly.pdf", 'application/pdf')])[1];
$e5 = Obsah::blok($X, $nidB, 'nova', ['verzia' => $nn['verzia'], 'typ' => 'fotky'], ['foto' => nahraj("$VST/shell.jpg")])[1];
$e6 = Obsah::blok($X, $nidB, 'nova', ['verzia' => $nn['verzia'], 'typ' => 'tabulka'], [])[1];
t('nová novinka: cenník, nahratá fotka a PDF ako nové bloky (cesty z nahrávky, nie z formulára)', $e === null && $e1 === null && $e2 === null && $e3 === null && $nn['bloky'][0]['typ'] === 'cennik' && $nn['bloky'][0]['polozky'][1]['cena'] === 'na dopyt'
  && ($blokF['fotky'][0]['zdroj'] ?? '') === 'sprava' && preg_match('#^img/s/\d{4}/\d{2}/[a-z0-9-]+\.webp$#', $blokF['fotky'][0]['src'] ?? '') && preg_match('#^pdf/s/\d{4}/\d{2}/[a-z0-9-]+\.pdf$#', $blokP['odkazy'][0]['subor'] ?? '')
  && count($nn['bloky']) === 3, json_encode([$e, $e1, $e2, $e3], JSON_UNESCAPED_UNICODE));
t('nová novinka: PDF s JavaScriptom a súbor, ktorý nie je fotka, odmietnuté; tabuľka sa nepridáva', is_string($e4) && is_string($e5) && str_contains((string)$e6, 'Tento druh obsahu sa nedá pridať'), json_encode([$e4, $e5, $e6], JSON_UNESCAPED_UNICODE));
[$e, $r] = $zverejniM($X, 'Nová novinka: Palety a obaly');
$tp = (string)file_get_contents($wM("novinky/$nidB.html"));
t('nová novinka: stránka s cenníkom, fotkou a PDF v oblasti novinka-obsah, kontroly zverejnenia prejdú', $e === null && !$r['chyby'] && str_contains($tp, '<!--s:novinka-obsah--><div class="content"><h2 class="sh rv"><span class="dr"><span>Cenník paliet</span></span></h2><div class="cennik">')
  && str_contains($tp, $blokF['fotky'][0]['webp'][0][1]) && str_contains($tp, $blokP['odkazy'][0]['subor']) && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $r['chyby']], JSON_UNESCAPED_UNICODE));
// 9. karta: ručná cena, fotka len z fotiek novinky, bez obrázka; text na úvode
$kn = $novM($kid);
$fN = fn(array $n, array $x) => array_merge(['verzia' => $n['verzia'], 'nazov' => $n['nazov'], 'popis' => $n['popis'], 'text' => implode("\n\n", $n['odseky']), 'na_uvode' => $n['na_uvode'] ? '1' : '',
    'karta_druh' => $n['karta']['druh'], 'karta_nad' => $n['karta']['nad'] ?? '', 'karta_cena' => $n['karta']['cena'] ?? '', 'karta_pod' => $n['karta']['pod'] ?? '', 'karta_auto' => !empty($n['karta']['auto']) ? '1' : '',
    'karta_foto' => $n['karta']['src'] ?? '', 'popis_uvod' => (string)($n['popis_uvod'] ?? ''), 'seo_h1' => $n['seo']['h1'], 'seo_titulok' => $n['seo']['titulok'], 'seo_popis' => $n['seo']['popis'],
    'kategorie' => array_keys(array_filter(Zmena::zive()['novinky']['kategorie'], fn($z) => in_array($n['id'], $z, true)))] + (isset($n['asistent']) ? ['asistent_odpoved' => $n['asistent']['odpoved']] : []), $x);
[$X, $e] = Obsah::novinka(Zmena::zive(), $kid, $fN($kn, []), []);
$k2 = $nD($X, $kid);
t('novinka: uloženie bez zmeny nezmení kartu, texty pre Google, text na úvode ani odpoveď chatu', $e === null && $k2['karta'] === $kn['karta'] && $k2['seo'] === $kn['seo'] && $k2['popis_uvod'] === $kn['popis_uvod'] && $k2['asistent'] === $kn['asistent'] && $k2['bloky'] === $kn['bloky'] && !Rozdiel::vety(Zmena::zive(), $X), (string)$e);
[$X, $e] = Obsah::novinka(Zmena::zive(), $kid, $fN($kn, ['karta_auto' => '', 'karta_cena' => 'od 12 €']), []);
t('karta: ručná cena (bez Najnižšej ceny z cenníka)', $e === null && $nD($X, $kid)['karta'] === ['druh' => 'cena', 'nad' => $kn['karta']['nad'], 'cena' => 'od 12 €', 'pod' => $kn['karta']['pod'], 'auto' => false]
  && Vykreslenie::karta_novinky($nD($X, $kid), 'index.html')['dlazdica']['suma'] === "od 12{$NB}€", (string)$e);
$e1 = Obsah::novinka(Zmena::zive(), $kid, $fN($kn, ['karta_auto' => '', 'karta_cena' => 'od 12abc']), [])[1];
$foto = Obsah::fotkyKarty($nD(Zmena::zive(), $gid));
[$X, $e2] = Obsah::novinka(Zmena::zive(), $gid, $fN($novM($gid), ['karta_druh' => 'foto', 'karta_foto' => array_keys($foto)[1]]), []);
[$X3, $e3] = Obsah::novinka(Zmena::zive(), $gid, $fN($novM($gid), ['karta_druh' => 'foto', 'karta_foto' => '../../sprava-data/ucty.json']), []);
[$X4, $e4] = Obsah::novinka(Zmena::zive(), $kid, $fN($kn, ['karta_druh' => 'prazdna']), []);
t('karta: fotka len z fotiek novinky (podsunutá cesta nie), bez obrázka; zlá cena odmietnutá', str_contains((string)$e1, Bloky::VETA_CENA) && $e2 === null && $nD($X, $gid)['karta']['src'] === array_keys($foto)[1]
  && $e3 === null && isset($foto[$nD($X3, $gid)['karta']['src']]) && $e4 === null && $nD($X4, $kid)['karta'] === ['druh' => 'prazdna'], json_encode([$e1, $e2, $e3, $e4], JSON_UNESCAPED_UNICODE));
// karta s najnižšou cenou z cenníka: uložená cena karty ide s cenníkom (pole Cena neukazuje starú cenu; po vypnutí voľby
// alebo odstránení cenníka karta neukáže dávno starú cenu); odstránenie cenníka upozorní
$kn = $novM($kid);
[$X, $e, $var] = Obsah::blok(Zmena::zive(), $kid, $bidK, $formC($kn, function (&$p) { $p['r']['r0']['cena'] = '7,80'; }), []);
$kx = $nD($X, $kid);
[$X2, $e2] = Obsah::novinka($X, $kid, $fN($kx, ['karta_auto' => '']), []);
[$X3, $e3, $var3] = Obsah::blokZmazat($X, $kid, $bidK, $kx['verzia']);
t('karta auto: uložená cena karty = najnižšia z cenníka; po vypnutí voľby nová cena, po odstránení cenníka upozornenie', $e === null && !$var && $nb($kx['karta']['cena']) === 'od 7,80 €' && $kx['karta']['auto'] === true
  && $e2 === null && $nb($nD($X2, $kid)['karta']['cena']) === 'od 7,80 €' && $nD($X2, $kid)['karta']['auto'] === false && $e3 === null && $nb($nD($X3, $kid)['karta']['cena']) === 'od 7,80 €'
  && count($var3) === 1 && str_contains($var3[0], 'nie je cenník'), json_encode([$e, $kx['karta'], $e2, $e3, $var3], JSON_UNESCAPED_UNICODE));
// karta novinky zo správy: odstránená fotka z karty zmizne, prvá pridaná fotka sa na kartu dostane (ako pred kartou vo formulári)
[$X, $e, , $fid] = Obsah::novinka(Zmena::zive(), null, ['nazov' => 'Karta s fotkou', 'popis' => 'Novinka na skúšku karty s fotkou: fotka sa pridá a potom odstráni.', 'text' => 'Odsek.', 'seo_h1' => '', 'seo_titulok' => '', 'seo_popis' => ''], ['foto' => nahraj("$VST/letak.jpg")]);
$fn = $nD($X, $fid);
[$X2, $e2] = Obsah::novinka($X, $fid, $fN($fn, ['foto_zmazat' => [0 => '1']]), []);
[$X3, $e3, , $gid2] = Obsah::novinka(Zmena::zive(), null, ['nazov' => 'Karta bez fotky', 'popis' => 'Novinka na skúšku karty bez fotky: prvá fotka sa pridá neskôr.', 'text' => 'Odsek.', 'seo_h1' => '', 'seo_titulok' => '', 'seo_popis' => ''], []);
$gn2 = $nD($X3, $gid2);
[$X4, $e4] = Obsah::novinka($X3, $gid2, $fN($gn2, []), ['foto' => nahraj("$VST/letak.jpg")]);
$k4 = $nD($X4, $gid2)['karta'];
t('karta novinky zo správy: odstránená fotka z karty zmizne, prvá pridaná fotka je na karte', $e === null && $fn['karta']['druh'] === 'foto' && $e2 === null && $nD($X2, $fid)['karta'] === ['druh' => 'prazdna']
  && $e3 === null && $gn2['karta'] === ['druh' => 'prazdna'] && $e4 === null && $k4['druh'] === 'foto' && $k4['src'] === $nD($X4, $gid2)['fotky'][0]['webp'][0][1], json_encode([$e, $e2, $e3, $e4, $k4], JSON_UNESCAPED_UNICODE));
[$X, $e] = Obsah::novinka(Zmena::zive(), $kid, $fN($kn, ['popis_uvod' => 'Dekoračné kamene do záhrady: mramor, Nero Ebono a kamenná kôra.']), []);
[$X2, $e2] = Obsah::novinka(Zmena::zive(), $kid, $fN($kn, ['popis_uvod' => '']), []);
t('text na úvodnej stránke: z poľa, prázdne = krátky popis', $e === null && $nD($X, $kid)['popis_uvod'] === 'Dekoračné kamene do záhrady: mramor, Nero Ebono a kamenná kôra.'
  && str_contains(Vykreslenie::vykresli('uvod-novinky', 'index.html', Zmena::sKonstantami($X)), 'Dekoračné kamene do záhrady') && $e2 === null && $nD($X2, $kid)['popis_uvod'] === null, json_encode([$e, $e2], JSON_UNESCAPED_UNICODE));
// 10. texty pre Google: ručný nadpis ostane, jednoslovný názov, polia v Ďalších nastaveniach
$sid = 'topstone-oprava-starych-chodnikov'; $sn = $novM($sid);
[$X, $e] = Obsah::novinka(Zmena::zive(), $sid, $fN($sn, ['popis' => 'Kamenný koberec Bianka na schody, balkóny, vstupy a chodníky z prírodného kameňa alebo drveného mramoru.']), []);
t('„Stone“ (jedno slovo): zmena popisu prejde, ručný nadpis a texty pre Google ostanú', $e === null && $nD($X, $sid)['seo'] === $sn['seo'], (string)$e);
[$X, $e] = Obsah::novinka(Zmena::zive(), $kid, $fN($kn, ['nazov' => 'Dekoračné kamene a kôra']), []);
t('ručný nadpis sa pri zmene názvu neprepíše', $e === null && $nD($X, $kid)['seo'] === $kn['seo'], (string)$e);
[$X, $e] = Obsah::novinka(Zmena::zive(), $kid, $fN($kn, ['seo_h1' => 'Dekoračné kamene do záhrady']), []);
$e2 = Obsah::novinka(Zmena::zive(), $kid, $fN($kn, ['seo_h1' => 'Kamene']), [])[1];
t('Ďalšie nastavenia: nový nadpis stránky sa uloží (ručný), jednoslovný odmietnutý', $e === null && $nD($X, $kid)['seo']['h1'] === 'Dekoračné kamene do záhrady' && $nD($X, $kid)['seo']['rucne'] === true && $nD($X, $kid)['seo']['popis'] === $kn['seo']['popis'] && str_contains((string)$e2, '2 až 7 slov'), json_encode([$e, $e2], JSON_UNESCAPED_UNICODE));
[$X, $e] = Obsah::novinka(Zmena::zive(), $nidB, $fN($novM($nidB), ['nazov' => 'Palety']), []);
t('novinka zo správy (zložené texty): jednoslovný názov si nechá nadpis stránky', $e === null && $nD($X, $nidB)['seo']['h1'] === 'Palety a obaly' && $nD($X, $nidB)['seo']['titulok'] === 'Palety', (string)$e);
$e = Obsah::novinka(Zmena::zive(), null, ['nazov' => 'Ekostyrén2', 'popis' => 'Plnivo do betónu z polystyrénovej drte na ľahký tepelnoizolačný betón.', 'text' => 'Odsek.', 'seo_h1' => '', 'seo_titulok' => '', 'seo_popis' => ''], [])[1];
[$X, $e2] = Obsah::novinka(Zmena::zive(), null, ['nazov' => 'Ekostyrén2', 'popis' => 'Plnivo do betónu z polystyrénovej drte na ľahký tepelnoizolačný betón.', 'text' => 'Odsek.', 'seo_h1' => 'Ekostyrén do betónu', 'seo_titulok' => '', 'seo_popis' => ''], []);
t('nová novinka s jednoslovným názvom: rada napísať nadpis v Ďalších nastaveniach, s nadpisom prejde', str_contains((string)$e, '„Ďalšie nastavenia“') && $e2 === null, json_encode([$e, $e2], JSON_UNESCAPED_UNICODE));
// 11. odpovede chatu (ak je asistent na webe): odpoveď z novinky, skrytá novinka, všeobecná odpoveď zo zoznamu noviniek
$oj = json_encode(['otazky' => [['id' => 'novinky-kamene', 'a' => 'stará'], ['id' => 'novinky-delap', 'a' => 'stará'], ['id' => 'novinky', 'a' => 'stará'], ['id' => 'iná', 'a' => 'bez zmeny']]], JSON_UNESCAPED_UNICODE);
$X = Zmena::zive();
foreach ($X['novinky']['novinky'] as &$x) {
    if ($x['id'] === 'delap-ohybny-kamenny-obklad') $x['asistent'] = ['id' => 'novinky-delap', 'odpoved' => 'Delap stojí 17,80 € za m².'];
    if ($x['id'] === 'delap-ohybny-kamenny-obklad' || $x['id'] === $nidB) $x['viditelna'] = false;
    if ($x['id'] === $kid) $x['asistent']['odpoved'] = 'Nová odpoveď o kameňoch.';
}
unset($x);
$A = json_decode(Vykreslenie::asistent_otazky(Zmena::sKonstantami($X), $oj), true)['otazky'];
$A0 = json_decode(Vykreslenie::asistent_otazky(Zmena::sKonstantami(Zmena::zive()), $oj), true)['otazky'];
t('chat: odpoveď z novinky, skrytá novinka „už nie je v ponuke“, všeobecná odpoveď bez skrytej', $A[0]['a'] === 'Nová odpoveď o kameňoch.' && $A[1]['a'] === 'Táto novinka už nie je v ponuke. Aktuálne novinky: https://www.stavebninyrichtarik.sk/novinky/index.html'
  && str_contains($A[2]['a'], ', betónové výrobky, dekoračné kamene, Ekostyrén, ') && !str_contains($A[2]['a'], 'Delap') && !str_contains($A[2]['a'], 'Palety') && str_starts_with($A0[2]['a'], 'Novinky: Palety a obaly, ') && $A[3]['a'] === 'bez zmeny', json_encode([$A[2]['a'], $A0[2]['a']], JSON_UNESCAPED_UNICODE));
// 12. obrazovka bloku: najväčší formulár ďaleko pod limitom polí servera; obrazovka novinky
$max = 0; $kde = '';
foreach (Zmena::zive()['novinky']['novinky'] as $n) foreach ($n['bloky'] ?? [] as $b) {
    if ($b['typ'] === 'medzera') continue;
    // polia, ktoré prehliadač naozaj odošle (limit max_input_vars): bez vzorov <template>, súborov a nezaškrtnutých políčok
    $fh = formular_bloku($n, $b, $b['id'], null);
    do { $fh = preg_replace('#<template[^>]*>(?:(?!<template).)*?</template>#s', '', $fh, -1, $c); } while ($c);
    $poc = preg_match_all('/<(?:input(?![^>]*type="(?:file|checkbox|radio)")|textarea|select)\b[^>]*\bname="/', $fh) + (preg_match('/type="radio"/', $fh) ? 1 : 0);
    if ($poc > $max) { $max = $poc; $kde = $n['id'] . ' ' . $b['typ']; }
}
t("najväčší formulár bloku odošle menej ako 300 polí ($max, $kde)", $max > 50 && $max < 300);
$fh = formular_bloku($novM($kid), $novM($kid)['bloky'][0], $bidK, null);
t('formulár cenníka: riadky r0… s poradím, vzor nového riadka, posledné pole _cely, žiadne cesty k súborom', str_contains($fh, 'name="poradie[]" value="r0"') && str_contains($fh, 'name="r[n0][cena]"') && str_contains($fh, '<template data-kluc="__N__">')
  && strrpos($fh, 'name="_cely"') > strrpos($fh, 'name="r[') && !preg_match('/name="[^"]*(src|subor|velka)/', $fh));
echo "Fáza 2: zľavy so zákazníckou kartou, doprava pri akciách, časté otázky, akcie (Migracia, Caste, Ulohy, Obsah, Sulad)\n";
// Stav živého webu pred aktualizáciou vyrobí odmigruj() (aj bez zoznamu zliav a dopravy pri akciách); --faza1 (odmigruj(…, true))
// je živý web, ktorý už pripravila správa z predošlej opravy (verzia 1: novinky v blokoch), bez krokov fázy 2.
if (Zmena::koncept()) Zmena::zahodKoncept();
Ulozisko::$zlyhajPri = 0;
$naMig1 = function () use ($WEB) { $r = odmigruj($WEB, [Nastavenie::d('data')], true); @unlink("$WEB/sprava/semeno/stranky.json"); @unlink("$WEB/sprava/semeno/katalog.json"); Nastavenie::zabezpecData(); return $r; };
$F2 = ['index.html' => 'karta-zlavy', 'o-nas.html' => 'karta-zlavy', 'doprava.html' => 'doprava-akcie'];
$str2 = function () use ($F2, $wM): array { $o = []; foreach ($F2 as $p => $id) $o[$p] = (string)file_get_contents($wM($p)); return $o; };
$bezZn2 = fn(string $p, string $x) => preg_replace($ZN3, '', $x);   // aj značky krokov verzie 4 (texty pre Google, veta o novinkách)
$akc = function (array $D, string $id): array { foreach ($D['akcie']['akcie'] as $a) if ($a['id'] === $id) return $a; throw new RuntimeException("akcia $id"); };
$otq = function (array $D, string $id): array { foreach ($D['caste']['otazky'] as $o) if ($o['id'] === $id) return $o; throw new RuntimeException("otázka $id"); };
$DKz = fn(array $D) => Zmena::sKonstantami($D);
$hasA = fn() => array_map(fn($p) => is_file($wM($p)) ? hash_file('sha256', $wM($p)) : '', Vykreslenie::ASISTENT_OTAZKY);
// novinky pridané v správe s blokmi z predošlých testov: živý web pred aktualizáciou bloky mať nemôže (odmigruj by z nich
// urobil obsah, aký pôvodné stránky nemali) – v tejto časti sú bez blokov, ako novinka zo starej kostry
$X = Zmena::zive();
foreach ($X['novinky']['novinky'] as &$x) if (($x['zdroj'] ?? '') === 'sprava' && !empty($x['bloky'])) { $x['bloky'] = []; $x['verzia']++; }
unset($x);
if (!Pomocne::rovnake($X['novinky'], Zmena::zive()['novinky'])) { [$e] = $zverejniM(Obsah::kartaAuto($X), 'Novinky bez blokov'); t('fáza 2: príprava – novinky zo správy bez blokov', $e === null, (string)$e); }

// A. web pred aktualizáciou (schéma 1): všetky kroky; mimo značiek každý bajt rovnaký, údaje so zľavami a dopravou
$naMig();
$p0 = $str2(); $a0 = $hasA(); $s0 = $stavM();
$Dpred = Zmena::zive();
t('fáza 2 pred prípravou: zoznamy zliav a dopravy bez značiek, údaje bez zliav a dopravy, web = údaje', !Vykreslenie::zlavy($Dpred) && !isset($Dpred['texty']['doprava_akcie']) && !str_contains($p0['index.html'], 'karta-zlavy')
  && !str_contains($p0['doprava.html'], 'doprava-akcie') && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'] && str_contains($Dpred['cennik']['zlava'], '5 % pri platbe v hotovosti'), json_encode(Zmena::stavWebu(), JSON_UNESCAPED_UNICODE));
Migracia::automaticky();
$p1 = $str2(); $D1 = Zmena::zive();
t('fáza 2: úvod, O nás a Doprava majú nové oblasti práve raz, mimo dvoch značiek každý bajt rovnaký (aj konce riadkov)', !array_filter(array_keys($F2), fn($p) => substr_count($p1[$p], '<!--s:' . $F2[$p] . '-->') !== 1 || $bezZn2($p, $p1[$p]) !== $p0[$p]));
t('fáza 2: zľavy v údajoch (5 %, 3,3 %, text pre firmy), veta o zľavách a tri odpovede s premennými, text bez zmeny', Vykreslenie::zlavy($D1) === ['hotovost' => '5', 'karta' => '3,3', 'firmy_nadpis' => 'Špeciálne zľavy', 'firmy' => 'pre stavebné firmy a živnostníkov']
  && substr_count($D1['cennik']['zlava'], '{hotovost}') === 2 && substr_count($D1['cennik']['zlava'], '{karta}') === 1 && Vykreslenie::zlava_surova($D1) === $Dpred['cennik']['zlava']
  && count(array_filter($D1['caste']['otazky'], fn($o) => str_contains($o['odpoved'], '{zlava_'))) === 3 && Vykreslenie::caste_odpovede($DKz($D1)) === Vykreslenie::caste_odpovede($DKz($Dpred)), json_encode($D1['cennik']['zlavy'] ?? null, JSON_UNESCAPED_UNICODE));
$da1 = $D1['texty']['doprava_akcie'] ?? [];
t('fáza 2: doprava pri akciách v údajoch (5 + 4 riadky, väzba na akcie, [Akcie] v úvodnej vete)', count($da1['cennik'] ?? []) === 5 && count($da1['dalsie'] ?? []) === 4 && ($da1['cennik'][1]['akcia'] ?? '') === 'krytina-blachotrapez'
  && ($da1['dalsie'][3]['akcia'] ?? '') === 'garaze-zahradne-domceky' && $da1['cennik'][3]['odkaz'] === null && str_contains($da1['dalsie_uvod'], '[Akcie]') && str_contains($da1['cennik'][1]['text'], "40\u{a0}€"));
t('fáza 2: web = údaje, schéma 2, verzia prípravy ' . Migracia::verzia() . ', odpovede chatu a mapa webu bez zmeny', !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'] && Migracia::stav()['migracia']['verzia'] === Migracia::verzia()
  && Migracia::stav()['schema'] === 2 && $hasA() === $a0 && $stavM()['w:sitemap.xml'] === $s0['w:sitemap.xml'] && $stavM()['w:assets/index.json'] === $s0['w:assets/index.json']
  && count(Migracia::stav()['migracia']['kroky']['zlavy-fakty']['ok']) === 2 && Migracia::stav()['migracia']['kroky']['doprava-akcie']['ok'] === ['doprava.html'], json_encode([Zmena::stavWebu(), Migracia::stav()['migracia']['verzia']], JSON_UNESCAPED_UNICODE));
$zv = implode(' · ', Zmena::zalohy()[0]['zmeny']);
t('fáza 2: veta v Histórii a oznam spomenú zľavy, dopravu pri akciách a časté otázky', str_contains($zv, 'Zľavy so zákazníckou kartou na úvode a v O nás sa dajú upravovať') && str_contains($zv, 'Doprava pri akciách na stránke Doprava sa dá upravovať')
  && str_contains((string)(Zmena::oznam()[1] ?? ''), 'Teraz zmeníte aj zľavy so zákazníckou kartou, dopravu pri akciách a časté otázky (Domov → Ďalšie stránky)'), $zv);
$rk = Migracia::riadokKontroly();
t('fáza 2: kontrola servera „Hotovo: N z N stránok“ (8 noviniek, úvod, O nás, Doprava a novinky zo správy)', $rk[0] === 'ok' && (bool)preg_match('/^Hotovo: (\d+) z \1 stránok/u', $rk[1]) && (int)substr($rk[1], 8) >= 11, $rk[1]);
$r = Migracia::spusti(false);
t('fáza 2: druhé spustenie nič nezapíše', $r['stav'] === 'bez-zmeny' && $str2() === $p1);
Zmena::ulozKoncept(Zmena::zive(), 'Skúška bez zmeny'); $r = Zmena::priprav(); Zmena::zahodKoncept();
t('fáza 2: náhľad zmeny bez zmeny údajov po príprave nič nemení (zľavy a doprava sa vykreslia do bajtu)', !$r['chyby'] && !$r['zmenene'], implode(' | ', array_merge($r['chyby'], $r['zmenene'])));
// stránka nahratá znova zo staršieho balíka (bez oblasti, so starými hodinami): pri ďalšom otvorení sa pripraví znova len o
// značky; zvyšok vráti „Vrátiť na web moje zmeny“ (koncept z údajov a zverejnenie)
$den = []; foreach ([1, 2, 3, 4, 5] as $d) $den[$d] = ['otvorene' => 1, 'od' => '07:00', 'do' => '16:00']; $den[6] = ['otvorene' => 1, 'od' => '07:00', 'do' => '11:30'];
[$H] = Ulohy::hodiny(Zmena::zive(), ['den' => $den]); [$e] = $zverejniM($H, 'Hodiny pred nahratím starej stránky');
file_put_contents($wM('index.html'), $p0['index.html']);
t('stará stránka bez oblasti zliav: príprava sa má spustiť znova', $e === null && Migracia::stav()['treba'] && Migracia::stratenaOblast(Migracia::stav()['migracia']) === 'index.html');
$h0 = count(Zmena::zalohy()); Migracia::automaticky();
$tu = (string)file_get_contents($wM('index.html'));
t('stará stránka sa pripravila znova len o dve značky (staré hodiny v nej ostali), História a oznam to povedia', $bezZn2('index.html', $tu) === $p0['index.html'] && count(Zmena::zalohy()) === $h0 + 1
  && str_contains(implode(' ', Zmena::zalohy()[0]['zmeny']), 'Stránky nahraté zo staršej verzie webu sú znova pripravené: Stránka Úvod') && str_contains((string)(Zmena::oznam()[1] ?? ''), 'Niekto nahral na web stránky zo staršej verzie')
  && in_array('index.html', Zmena::stavWebu()['rozdielne'], true) && !Migracia::stav()['treba']);
Zmena::ulozKoncept(Zmena::zive(), 'Obnovenie webu podľa uložených údajov'); $r = Zmena::priprav(); $e = $r['chyby'] ? 'náhľad' : Zmena::zverejni();
t('Vrátiť na web moje zmeny: úvod má zoznam zliav v oblasti aj nové hodiny, web = údaje', $e === null && in_array('index.html', $r['zmenene'], true) && !Zmena::stavWebu()['rozdielne']
  && str_contains((string)file_get_contents($wM('index.html')), '<!--s:karta-zlavy--><ul class="f-zlavy">'), (string)$e . implode(' | ', $r['chyby']));
$p1 = $str2();   // stránky po príprave s novými hodinami (porovnanie v B)

// B. web pripravený predošlou opravou (verzia 1): pripravia sa len zľavy a doprava, novinky ostanú
$naMig1();
$pf = $str2(); $nf = $strankyNov();
t('verzia 1 pred aktualizáciou: príprava sa má spustiť (schéma 2, verzia 1), novinky majú oblasť, zľavy nie', Migracia::stav()['treba'] && Migracia::stav()['schema'] === 2 && ($nf['novinky/dekoracne-kamene.html'] ?? '') !== '' && $obal((string)$nf['novinky/dekoracne-kamene.html'])
  && !str_contains($pf['index.html'], 'karta-zlavy') && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce']);
$h0 = count(Zmena::zalohy());
Migracia::automaticky();
$zm = Zmena::zalohy()[0];
t('verzia 1 → ' . Migracia::verzia() . ': stránky noviniek bez zmeny, zľavy a doprava pripravené, v Histórii len vety fázy 2', $strankyNov() === $nf && $str2() === $p1 && count(Zmena::zalohy()) === $h0 + 1 && ($zm['druh'] ?? '') === 'migracia'
  && !str_contains(implode(' ', $zm['zmeny']), 'Staré novinky') && str_contains(implode(' ', $zm['zmeny']), 'Zľavy so zákazníckou kartou') && !array_filter(array_keys($zm['subory']), fn($k) => str_contains($k, 'novinky/') && $k !== 'w:novinky/index.html')
  && isset(Migracia::stav()['migracia']['kroky']['novinky-obsah']) && Migracia::stav()['migracia']['verzia'] === Migracia::verzia(), implode(', ', array_keys($zm['subory'])));
// vrátenie prípravy fázy 2: stránky a údaje ako pred ňou, schéma ostane 2 (novinky ostanú pripravené)
$e = Zmena::vratit($zm['id']);
t('vrátenie prípravy fázy 2: úvod, O nás, Doprava a údaje ako pred ňou, schéma 2, stav vrátená', $e === null && $str2() === $pf && !Vykreslenie::zlavy(Zmena::zive()) && !isset(Zmena::zive()['texty']['doprava_akcie'])
  && Migracia::stav()['schema'] === 2 && Migracia::stav()['stav'] === 'vratena' && $strankyNov() === $nf, (string)$e);
$rk = Migracia::riadokKontroly();
t('vrátenie prípravy fázy 2: kontrola servera povie, čo sa nedá upravovať, a ponúkne Pripraviť znova', str_contains($rk[1], 'zľavy na úvode a v O nás') && str_contains($rk[1], 'doprava pri akciách') && !str_contains($rk[1], 'staré novinky') && $rk[2] === 'Pripraviť znova', $rk[1]);
Migracia::automaticky();
t('vrátená príprava sa sama nespustí', $str2() === $pf);
$r = Migracia::spusti(true);
t('Pripraviť znova: zľavy a doprava sú znova pripravené', $r['stav'] === 'hotova' && $str2() === $p1 && Vykreslenie::zlavy(Zmena::zive()) !== null, json_encode($r, JSON_UNESCAPED_UNICODE));

// C. staršia záloha spred fázy 2 (zmena hodín na webe verzie 1): po vrátení zľavy a doprava ostanú (doplnStare)
$naMig1();
$D0 = Zmena::zive(); $den = []; foreach ([1, 2, 3, 4, 5] as $d) $den[$d] = ['otvorene' => 1, 'od' => '07:00', 'do' => '16:00']; $den[6] = ['otvorene' => 1, 'od' => '07:00', 'do' => '11:30'];
[$H] = Ulohy::hodiny($D0, ['den' => $den]);
[$e] = $zverejniM($H, 'Hodiny pred fázou 2');
$idH = Zmena::zalohy()[0]['id'];
Migracia::automaticky();
$zl = Vykreslenie::zlavy(Zmena::zive()); $dpa = Zmena::zive()['texty']['doprava_akcie'] ?? null;
$e2 = Zmena::vratit($idH); $r = Zmena::priprav();
t('vrátenie zálohy spred fázy 2: zľavy a doprava pri akciách ostanú, náhľad bez chýb', $e === null && $e2 === null && !$r['chyby'] && Vykreslenie::zlavy(Zmena::koncept()['data']) === $zl && (Zmena::koncept()['data']['texty']['doprava_akcie'] ?? null) === $dpa
  && str_contains((string)(Zmena::stagingSubor('index.html') ?? file_get_contents($wM('index.html'))), '<!--s:karta-zlavy--><ul class="f-zlavy"><li>'), implode(' | ', $r['chyby']));
$e = Zmena::zverejni();
t('vrátenie zálohy spred fázy 2: na webe zoznam zliav aj doprava pri akciách', $e === null && str_contains((string)file_get_contents($wM('index.html')), '<!--s:karta-zlavy--><ul class="f-zlavy"><li><b><i>5</i> %') && str_contains((string)file_get_contents($wM('doprava.html')), '<!--s:doprava-akcie--><ul class="ticks"><li>') && !Zmena::stavWebu()['rozdielne'], (string)$e);

// D. pokazený zoznam dopravy a iné zľavy na O nás: tie stránky ostanú, ostatné sa pripravia; zmena telefónu prejde
$naMig();
$td = (string)file_get_contents($wM('doprava.html')); $to = (string)file_get_contents($wM('o-nas.html'));
$zd = str_replace('<strong>Pieskový biely:</strong>', '<strong><em>Pieskový</em> biely:</strong>', $td);
$zo = str_replace('<li><b><i>3,3</i> %</b>', '<li><b><i>3</i> %</b>', $to);
file_put_contents($wM('doprava.html'), $zd); file_put_contents($wM('o-nas.html'), $zo);
Migracia::automaticky();
$rk = Migracia::riadokKontroly();
t('pokazený zoznam dopravy a iná zľava v O nás: obe stránky bajtovo ostali, úvod sa pripravil', file_get_contents($wM('doprava.html')) === $zd && file_get_contents($wM('o-nas.html')) === $zo && str_contains((string)file_get_contents($wM('index.html')), '<!--s:karta-zlavy-->'));
t('kontrola servera pomenuje stránky Doprava a O nás s dôvodom', $rk[0] === 'upozornenie' && str_contains($rk[1], 'Stránka Doprava (doprava.html)') && str_contains($rk[1], 'Stránka O nás (o-nas.html)') && str_contains($rk[1], 'líšia od zliav na inej stránke') && $rk[2] === 'Skúsiť znova', $rk[1]);
$Dk = Zmena::zive();
[$X] = Obsah::kontakt($Dk, ['mobil' => '0905 111 333', 'pevna' => $Dk['firma']['pevna'], 'email' => $Dk['firma']['email']]);
[$e, $r] = $zverejniM($X, 'Telefón pri nepripravenej Doprave');
t('zmena telefónu sa zverejní aj s nepripravenou Dopravou a O nás', $e === null && !$r['chyby'] && in_array('doprava.html', $r['zmenene'], true), (string)$e . implode(' | ', $r['chyby']));
[$X] = Obsah::kontakt(Zmena::zive(), ['mobil' => $Dk['firma']['mobil'], 'pevna' => $Dk['firma']['pevna'], 'email' => $Dk['firma']['email']]);
$zverejniM($X, 'Telefón späť');
$c1 = (string)file_get_contents($wM('doprava.html')); $c2 = (string)file_get_contents($wM('o-nas.html'));
file_put_contents($wM('doprava.html'), str_replace('<strong><em>Pieskový</em> biely:</strong>', '<strong>Pieskový biely:</strong>', $c1));
file_put_contents($wM('o-nas.html'), str_replace('<li><b><i>3</i> %</b>', '<li><b><i>3,3</i> %</b>', $c2));
$r = Migracia::spusti(true);
t('Skúsiť znova: opravené stránky sa pripravia', $r['stav'] === 'hotova' && Migracia::riadokKontroly()[0] === 'ok' && str_contains((string)file_get_contents($wM('doprava.html')), '<!--s:doprava-akcie-->') && !Zmena::stavWebu()['rozdielne'], json_encode($r['zle'], JSON_UNESCAPED_UNICODE));

// E. skrytá akcia pred prípravou (stará správa skryla Krytinu Blachotrapez): jej riadok v Doprave zmizne, údaje ho majú
$naMig();
[$X] = Ulohy::viditelnost(Zmena::zive(), 'krytina-blachotrapez', false);
$zverejniM($X, 'Skrytie Blachotrapezu starou správou');
$td = (string)file_get_contents($wM('doprava.html'));
Migracia::automaticky();
$td2 = (string)file_get_contents($wM('doprava.html'));
t('skrytá akcia: riadok v Doprave zmizol, inak stránka bez zmeny, údaje riadok majú', str_contains($td, 'Krytina Blachotrapez</a>:') && !str_contains($td2, 'Krytina Blachotrapez</a>:') && str_contains($td2, '<!--s:doprava-akcie-->')
  && count(Zmena::zive()['texty']['doprava_akcie']['cennik']) === 5 && !Zmena::stavWebu()['rozdielne']);
t('skrytá akcia: veta v Histórii', str_contains(implode(' ', Zmena::zalohy()[0]['zmeny']), 'Z dopravy pri akciách zmizli skryté akcie: Krytina Blachotrapez'));
[$X] = Ulohy::viditelnost(Zmena::zive(), 'krytina-blachotrapez', true);
[$e, $r] = $zverejniM($X, 'Zobrazenie Blachotrapezu');
t('znova zobrazená akcia má riadok v Doprave späť', $e === null && in_array('doprava.html', $r['zmenene'], true) && str_contains((string)file_get_contents($wM('doprava.html')), 'Krytina Blachotrapez</a>:</strong> doprava nad 50'), (string)$e);

// F. skutočný úvod zo živého webu (CRLF, bez data-asistent a odkazu Ochrana údajov): pripraví sa len o dve značky
$naMig();
$fixU = (string)file_get_contents(__DIR__ . '/zivy/index.html');
$fixUS = Vykreslenie::prepis($fixU, 'index.html', $DKz(Zmena::zive()));
file_put_contents($wM('index.html'), $fixUS);
Migracia::automaticky();
$tu = (string)file_get_contents($wM('index.html'));
t('živý úvod (CRLF, bez data-asistent): pripravil sa, mimo značiek každý bajt rovnaký (zoznam zliav, veta o novinkách, texty pre Google)', substr_count($fixU, "\r\n") === substr_count($fixU, "\n") && !str_contains($fixU, 'data-asistent') && !str_contains($fixU, 'karta-zlavy')
  && $bezZn2('index.html', $tu) === $fixUS && substr_count($tu, '<!--s:karta-zlavy-->') === 1 && substr_count($tu, '<!--s:meta-->') === 1 && substr_count($tu, '<!--s:uvod-novinky-lede-->') === 1
  && in_array('index.html', Migracia::stav()['migracia']['kroky']['zlavy-fakty']['ok'] ?? [], true) && in_array('index.html', Migracia::stav()['migracia']['kroky']['meta']['ok'] ?? [], true));
$D = Zmena::zive();

// G. časté otázky (Caste): slová v hranatých zátvorkách, nová otázka a téma, poradie, väzba na cenu akcie
t('časté otázky: premenné ↔ slová v hranatých zátvorkách bez straty', !array_filter($D['caste']['otazky'], fn($o) => Caste::zoSlov(Caste::naSlova($o['odpoved'])) !== $o['odpoved'])
  && Caste::naSlova('{telefon} {zlava_hotovost}') === '[telefón] [zľava v hotovosti]');
$ok0 = $otq($D, 'kontakt-email');
[$X, $e] = Caste::otazka($D, 'kontakt-email', ['otazka' => $ok0['otazka'], 'odpoved' => 'Napíšte nám na info@stavebninyrichtarik.sk alebo zavolajte na [telefón]. Otvorené: [otváracie hodiny].', 'tema' => 'kontakt']);
$fq = Vykreslenie::vykresli('faq', 'caste-otazky.html', $DKz($X));
t('časté otázky: [telefón] a [otváracie hodiny] sa uložia ako premenné a na webe je číslo s odkazom a hodiny', $e === null && $otq($X, 'kontakt-email')['odpoved'] === 'Napíšte nám na info@stavebninyrichtarik.sk alebo zavolajte na {telefon}. Otvorené: {hodiny_veta}.'
  && str_contains($nb($fq), 'zavolajte na <a href="tel:' . $D['firma']['mobil_tel'] . '">' . $D['firma']['mobil'] . '</a>') && !str_contains($fq, '{telefon}') && !str_contains($fq, '[telefón]'), (string)$e);
$oj2 = json_encode(['otazky' => [['id' => 'kontakt-email', 'a' => 'stará'], ['id' => 'zlava-karta', 'a' => 'stará']]], JSON_UNESCAPED_UNICODE);
$A2 = json_decode(Vykreslenie::asistent_otazky($DKz($X), $oj2), true)['otazky'];
t('časté otázky: odpoveď chatu je tá istá (číslo, hodiny, percentá)', str_contains($A2[0]['a'], 'zavolajte na ' . $D['firma']['mobil']) && str_contains($A2[1]['a'], '5 % pri platbe v hotovosti a 3,3 % pri platbe platobnou kartou'), json_encode($A2, JSON_UNESCAPED_UNICODE));
[$X, $e, , $nq] = Caste::otazka($D, null, ['otazka' => 'Dá sa tovar vrátiť?', 'odpoved' => 'Áno, nepoškodený tovar vrátime do 14 dní s dokladom. Podrobnosti na [telefón].', 'tema' => 'nova', 'tema_nova' => 'Reklamácie a vrátenie']);
$fq = Vykreslenie::vykresli('faq', 'caste-otazky.html', $DKz($X)); $ld = Vykreslenie::vykresli('faq-ld', 'caste-otazky.html', $DKz($X));
t('časté otázky: nová otázka v novej téme je na webe pod novým nadpisom aj v údajoch pre Google', $e === null && $nq === 'otazka-da-sa-tovar-vratit' && str_contains($nb($fq), '<span>Reklamácie a vrátenie</span>') && str_contains($fq, 'id="otazka-da-sa-tovar-vratit"')
  && json_decode(preg_replace('#^<script type="application/ld\+json">|</script>$#', '', $ld)) !== null && str_contains($ld, 'Dá sa tovar vrátiť?') && in_array(['reklamacie-a-vratenie', 'Reklamácie a vrátenie'], $X['caste']['temy'], true), (string)$e);
t('časté otázky: Rozdiel pomenuje novú otázku a tému', in_array('Časté otázky: nová otázka „Dá sa tovar vrátiť?“', Rozdiel::vety($D, $X), true) && in_array('Časté otázky: nová téma „Reklamácie a vrátenie“', Rozdiel::vety($D, $X), true), implode(' | ', Rozdiel::vety($D, $X)));
[$Y, $e] = Caste::zmazat($X, $nq);
t('časté otázky: odstránená jediná otázka témy odstráni aj tému', $e === null && Caste::index($Y, $nq) === null && !in_array('reklamacie-a-vratenie', array_column($Y['caste']['temy'], 0), true));
$zleQ = [];
foreach ([['otazka' => 'Test <script>?', 'odpoved' => 'Odpoveď dosť dlhá na kontrolu.'], ['otazka' => 'Otázka {{x}}?', 'odpoved' => 'Odpoveď dosť dlhá na kontrolu.'], ['otazka' => 'Krátka?', 'odpoved' => 'Krátka'],
          ['otazka' => 'Dlhá odpoveď?', 'odpoved' => str_repeat('slovo ', 250)], ['otazka' => 'Bez témy?', 'odpoved' => 'Odpoveď dosť dlhá na kontrolu.', 'tema' => 'neexistuje'],
          ['otazka' => $otq($D, 'hodiny')['otazka'], 'odpoved' => 'Rovnaká otázka už je v zozname.']] as $pq) {
    [, $e] = Caste::otazka($D, null, $pq + ['tema' => 'kontakt']);
    if ($e === null) $zleQ[] = $pq['otazka'];
}
t('časté otázky: značky, šablóny, krátky a dlhý text, neznáma téma a rovnaká otázka sú odmietnuté vetou', !$zleQ, implode(', ', $zleQ));
$Xm = $D; while (count($Xm['caste']['otazky']) < Caste::OTAZOK) $Xm['caste']['otazky'][] = ['id' => 'x-' . count($Xm['caste']['otazky']), 'tema' => 'kontakt', 'otazka' => 'Otázka ' . count($Xm['caste']['otazky']) . '?', 'odpoved' => 'Odpoveď.'];
[, $e] = Caste::otazka($Xm, null, ['otazka' => 'Ďalšia otázka?', 'odpoved' => 'Odpoveď dosť dlhá na kontrolu.', 'tema' => 'kontakt']);
t('časté otázky: najviac ' . Caste::OTAZOK . ' otázok', is_string($e) && str_contains($e, 'najviac'));
$oh = $otq($D, 'hodiny');
[$X, $e] = Caste::otazka($D, 'hodiny', ['otazka' => $oh['otazka'], 'odpoved' => Caste::naSlova($oh['odpoved']), 'tema' => 'kontakt']);
t('časté otázky: otázka o hodinách uložená bez zmeny ostane v téme hodiny a údaje sa nezmenia', $e === null && Pomocne::rovnake($X['caste'], $D['caste']), (string)$e);
[$X, $e] = Caste::posun($D, 'kontakt-email', -1);
$poradie = array_column(array_values(array_filter($X['caste']['otazky'], fn($o) => in_array($o['tema'], ['kontakt', 'hodiny'], true))), 'id');
t('časté otázky: ↑ posunie otázku v jej téme', $e === null && array_slice($poradie, 0, 2) === ['kontakt-email', 'kontakt-telefon'] && in_array('Časté otázky: iné poradie otázok', Rozdiel::vety($D, $X), true));
[$X, $e] = Caste::temaUloz($D, 'doprava', 'Doprava a vykládka');
[$X, $e2] = Caste::temaPosun($X, 'doprava', -1);
$tm = array_keys(Caste::temy($X));
t('časté otázky: premenovaná a posunutá téma', $e === null && $e2 === null && Caste::temy($X)['doprava'] === 'Doprava a vykládka' && array_search('doprava', $tm, true) < array_search('sluzby', $tm, true)
  && str_contains($nb(Vykreslenie::vykresli('faq', 'caste-otazky.html', $DKz($X))), '<span>Doprava a vykládka</span>'), (string)$e . (string)$e2);
// väzba na ceny akcie: nová cena cementu → náhradná veta; odpoveď s novou cenou sa znova ukáže
$ic = Ulohy::index($D, 'cement-325-r');
$X = $D; $X['akcie']['akcie'][$ic]['ceny'][0]['riadky'][0][1] = '4,59 €/vrece'; $X['akcie']['akcie'][$ic]['ceny_zadane'] = '7. 12. 2026'; $X['akcie']['akcie'][$ic]['cennik'] = null;
$cc = $otq($X, 'cena-cement');
t('väzba: nová cena v akcii → na webe náhradná veta', Caste::nahradena($X, $cc) && str_contains(Vykreslenie::vykresli('faq', 'caste-otazky.html', $DKz($X)), 'Aktuálnu cenu cementu nájdete'));
[$Y, $e] = Caste::otazka($X, 'cena-cement', ['otazka' => $cc['otazka'], 'odpoved' => str_replace('4,42', '4,59', Caste::naSlova($cc['odpoved'])), 'tema' => 'akcie', 'nahrada' => Caste::naSlova($cc['vazba']['nahrada'])]);
t('väzba: odpoveď s novou cenou vezme ceny z akcie a ukáže sa znova', $e === null && $otq($Y, 'cena-cement')['vazba']['ceny'] === ['4,59 €/vrece', '5,18 €/vrece'] && !Caste::nahradena($Y, $otq($Y, 'cena-cement'))
  && str_contains(Vykreslenie::vykresli('faq', 'caste-otazky.html', $DKz($Y)), '4,59'), (string)$e);
$Xs = $D; unset($Xs['cennik']['zlavy']);
[, $e] = Caste::otazka($Xs, 'zlava-karta', ['otazka' => 'Zľavy?', 'odpoved' => 'Zľava je [zľava v hotovosti] v hotovosti.', 'tema' => 'zlavy']);
t('časté otázky: slová so zľavami pred prípravou zliav odmietnuté vetou', is_string($e) && str_contains($e, 'zľavy so zákazníckou kartou ešte nie sú'), (string)$e);

// H. zľavy so zákazníckou kartou (Ulohy::zlavy): percentá všade, obrázok zliav, popis akcie pre Google, súlad textov
$zf = fn(array $D, array $z) => $z + ['hotovost' => $D['cennik']['zlavy']['hotovost'], 'karta' => $D['cennik']['zlavy']['karta'], 'firmy_nadpis' => $D['cennik']['zlavy']['firmy_nadpis'], 'firmy' => $D['cennik']['zlavy']['firmy'], 'veta' => strtr($D['cennik']['zlava'], Ulohy::SLOVA_ZLAVY)];
[$X, $e] = Ulohy::zlavy($D, $zf($D, ['hotovost' => '6 %']));
$XK = $DKz($X);
t('zľavy: 6 % v zozname na úvode aj v O nás, vo vete pri akcii, na Službách a v odpovediach', $e === null && $X['cennik']['zlavy']['hotovost'] === '6' && str_contains(Vykreslenie::vykresli('karta-zlavy', 'index.html', $XK), '<li><b><i>6</i> %</b><span>pri platbe v hotovosti')
  && str_contains($nb(Vykreslenie::vykresli('akcia-telo', 'akcie/cement-325-r.html', $XK)), '6 % pri platbe v hotovosti') && str_contains($nb(Vykreslenie::vykresli('akcia-telo', 'akcie/cement-325-r.html', $XK)), 'odrátaná 6 % zľava')
  && str_contains($nb(Vykreslenie::vykresli('faq', 'caste-otazky.html', $XK)), 'zľavu z cien: 6 % pri platbe v hotovosti') && !str_contains(Vykreslenie::vykresli('sluzby-polozky', 'sluzby.html', $XK), 'zlavy-'), (string)$e);
t('zľavy: Rozdiel „5 % → 6 %“', in_array('Zľava so zákazníckou kartou v hotovosti: 5 % → 6 % (úvod, O nás, akcie, Služby, Časté otázky)', Rozdiel::vety($D, $X), true), implode(' | ', Rozdiel::vety($D, $X)));
$sz = Sulad::zlavy($D, $X);
$maN = (bool)preg_match('/(?<![\d,])5[ \x{a0}]%.*hotovos|hotovos.*(?<![\d,])5[ \x{a0}]%/u', json_encode($nD($D, 'dekoracne-kamene')['bloky'], JSON_UNESCAPED_UNICODE));   // poznámka cenníka kameňov
t('zľavy: náhľad nájde staré percento v popisoch pre Google pri akciách (a v novinke Dekoračné kamene, ak ho má)', count($sz) === 1 && $sz[0]['pary'] === ['5' => '6'] && (bool)preg_grep('/^Popis pre Google pri akcii/u', $sz[0]['kde']) && in_array('Novinka „Dekoračné kamene“ (obsah stránky)', $sz[0]['kde'], true) === $maN, json_encode($sz, JSON_UNESCAPED_UNICODE));
[$Y, $e, $n] = Sulad::nahrad($D, $X, 'zlavy');
$betAk = $akc($Y, 'betonove-tvarnice');
t('zľavy: Nahradiť aj tam zmení staré percento v popise pre Google a v cenníku novinky, nič iné', $e === null && $n > 0 && str_contains($nb($betAk['seo']['popis']), 'zľava z cien 6 % v hotovosti') && (!$maN || !preg_match('/(?<![\d,])5[ \x{a0}]%/u', json_encode($nD($Y, 'dekoracne-kamene')['bloky'], JSON_UNESCAPED_UNICODE)))
  && !Sulad::zlavy($D, $Y) && $Y['firma'] === $X['firma'] && $akc($Y, 'okna-schody-fakro')['stitok'] === 'Zľava 20 %', (string)$e);
[$X2, $e] = Ulohy::zlavy($D, $zf($D, ['firmy_nadpis' => '']));
t('zľavy: bez nadpisu pre firmy zoznam bez riadka pre firmy', $e === null && !str_contains(Vykreslenie::vykresli('karta-zlavy', 'o-nas.html', $DKz($X2)), 'f-firmy') && $X2['cennik']['zlavy']['firmy'] === '');
$zleZ = [];
foreach ([['hotovost' => 'päť'], ['karta' => '60'], ['karta' => '0'], ['veta' => 'Krátka'], ['veta' => 'Veta o zľavách <b>tučná</b> a dosť dlhá na kontrolu.'], ['firmy' => str_repeat('x', 90)]] as $pz) { [, $e] = Ulohy::zlavy($D, $zf($D, $pz)); if ($e === null) $zleZ[] = json_encode($pz, JSON_UNESCAPED_UNICODE); }
[, $e0] = Ulohy::zlavy($D, $zf($D, []));
t('zľavy: zlé percentá a texty odmietnuté vetou, nezmenený formulár „nie je čo zmeniť“', !$zleZ && is_string($e0) && str_contains($e0, 'nie je čo zmeniť'), implode(', ', $zleZ));
[$X3, $e] = Ulohy::zlavy($D, $zf($D, ['veta' => 'Zľava so zákazníckou kartou: [zľava v hotovosti] v hotovosti, [zľava kartou] kartou. Cenník akcií z [dátum cenníka].']));
t('zľavy: veta so slovami sa uloží s premennými a na webe má čísla a dátum', $e === null && $X3['cennik']['zlava'] === 'Zľava so zákazníckou kartou: {hotovost} v hotovosti, {karta} kartou. Cenník akcií z {datum}.'
  && $nb(Vykreslenie::zlava($DKz($X3))) === 'Zľava so zákazníckou kartou: 5 % v hotovosti, 3,3 % kartou. Cenník akcií z ' . $nb(Vykreslenie::cennik_aktualny($D)['datum']) . '.', (string)$e);
t('zľavy: popis novej akcie pre Google z percent v správe', str_contains(Seo::popis('Test', 'akcia', 'Krátky text.', ['hotovost' => '6', 'karta' => '2']), 'zľava z cien 6 % v hotovosti alebo 2 % kartou') && Seo::akciaDoplnok(null) === Seo::AKCIA_DOPLNOK);
// veta o zľavách pri akcii (Fakro: Zľava 20 %) a odkaz na cenník
$af = $akc($D, 'okna-schody-fakro');
[$X, $e] = Ulohy::akcia($D, 'okna-schody-fakro', ['zlava_veta_pole' => '1', 'cennik_odkaz_pole' => '1', 'cennik_odkaz' => '1'] + $formular($af), []);
$tf = Vykreslenie::vykresli('akcia-telo', 'akcie/okna-schody-fakro.html', $DKz($X));
t('akcia Fakro: veta o zľavách vypnutá, štítok Zľava 20 % ostal, Rozdiel to povie', $e === null && $akc($X, 'okna-schody-fakro')['zlava_veta'] === false && !array_key_exists('cennik_odkaz', $akc($X, 'okna-schody-fakro'))
  && str_contains($nb($tf), '<div class="akcia-tag"><span class="tag">Zľava 20 %</span></div>') && in_array('Akcia „Okná a schody Fakro“: bez vety o zľavách so zákazníckou kartou', Rozdiel::vety($D, $X), true), (string)$e);
[$X, $e] = Ulohy::akcia($D, 'okna-schody-fakro', ['zlava_veta_pole' => '1', 'zlava_veta' => '1', 'cennik_odkaz_pole' => '1', 'cennik_odkaz' => '1'] + $formular($af), []);
t('akcia: zapnuté prepínače (predvolené) údaje akcie nezmenia', $e === null && !array_key_exists('zlava_veta', $akc($X, 'okna-schody-fakro')) && Rozdiel::vety($D, $X) === [], implode(' | ', Rozdiel::vety($D, $X)));
$an = $akc($D, 'stavebne-naradie');
[$X, $e] = Ulohy::akcia($D, 'stavebne-naradie', ['zlava_veta_pole' => '1', 'zlava_veta' => '1', 'cennik_odkaz_pole' => '1', 'pdf_zmazat' => [0 => '1']] + $formular($an), []);
$tn = Vykreslenie::vykresli('akcia-telo', 'akcie/stavebne-naradie.html', $DKz($X));
t('akcia bez PDF a bez odkazu na cenník: na stránke nie je prázdny zoznam PDF', $e === null && !str_contains($tn, 'class="pdfs') && !str_contains($tn, 'pdf/662.pdf') && str_contains($tn, 'kat-cta'), (string)$e);

// I. akcie: text odkazu na PDF, dátum Platí do na webe, ceny v rozšírenom tvare, ďalšia a odstránená tabuľka
$ab = $akc($D, 'krytina-blachotrapez');
[$X, $e] = Ulohy::akcia($D, 'krytina-blachotrapez', ['pdf_text' => [0 => 'Leták Blachotrapez 2025 (PDF)']] + $formular($ab), []);
t('akcia: vlastný text odkazu na PDF je na stránke, prázdny vráti predvolený', $e === null && ($akc($X, 'krytina-blachotrapez')['pdf'][0]['text'] ?? '') === 'Leták Blachotrapez 2025 (PDF)'
  && str_contains(Vykreslenie::vykresli('akcia-telo', 'akcie/krytina-blachotrapez.html', $DKz($X)), '<span>Leták Blachotrapez 2025 (PDF)</span>')
  && !isset(Ulohy::akcia($X, 'krytina-blachotrapez', ['pdf_text' => [0 => '']] + $formular($akc($X, 'krytina-blachotrapez')), [])[0]['akcie']['akcie'][Ulohy::index($X, 'krytina-blachotrapez')]['pdf'][0]['text']), (string)$e);
[$X, $e] = Ulohy::akcia($D, 'krytina-blachotrapez', ['pdf_text' => [0 => Vykreslenie::pdf_text($ab, $ab['pdf'][0])]] + $formular($ab), []);
t('akcia: nezmenený predvolený text PDF sa do údajov neuloží', $e === null && !isset($akc($X, 'krytina-blachotrapez')['pdf'][0]['text']));
$do2 = ((int)date('Y') + 1) . '-03-31';
[$X, $e] = Ulohy::akcia($D, 'krytina-blachotrapez', ['plati_do' => $do2] + $formular($ab), []);
$XK = $DKz($X);
t('akcia: Platí do je na stránke akcie, na karte v Akciách aj na úvode', $e === null && str_contains(Vykreslenie::vykresli('akcia-telo', 'akcie/krytina-blachotrapez.html', $XK), '<span>Akcia platí do 31.&nbsp;3.&nbsp;' . ((int)date('Y') + 1) . '.</span>')
  && str_contains(Vykreslenie::vykresli('akcie-index', 'akcie/index.html', $XK), '<p>Akcia platí do 31.&nbsp;3.&nbsp;' . ((int)date('Y') + 1) . '</p>') && str_contains(Vykreslenie::vykresli('uvod-akcie', 'index.html', $XK), 'Akcia platí do 31.&nbsp;3.'), (string)$e);
$ceny2 = ['od 10,45 €/m²' => 'od 10,45 €/m²', '9,22 – 12,36 €/m²' => '9,22 – 12,36 €/m²', '9.22-12.36 €/m2' => '9,22 – 12,36 €/m2', '20 %' => '20 %', '4,42 € (25 kg)' => '4,42 € (25 kg)', 'na dopyt' => 'na dopyt'];
$zleC = [];
foreach ($ceny2 as $vst => $ocak) { [$X, $e] = Ulohy::akcia($D, 'krytina-blachotrapez', ['ceny' => [['nadpis' => 'Krytiny', 'poznamka' => '', 'r' => [['polozka' => 'Tovar', 'cena' => $vst]]]]] + $formular($ab), []); if ($e !== null || $akc($X, 'krytina-blachotrapez')['ceny'][0]['riadky'][0][1] !== $ocak) $zleC[] = "$vst: " . ($e ?? $akc($X, 'krytina-blachotrapez')['ceny'][0]['riadky'][0][1]); }
t('akcia: cena „od“, rozpätie, percentá, dovetok v zátvorke a „na dopyt“ sa prijmú', !$zleC, implode(' | ', $zleC));
$f2 = $formular($ab); $f2['ceny'][] = ['nadpis' => 'Strešné doplnky', 'poznamka' => '', 'r' => [['polozka' => 'Hrebenáč', 'cena' => '8,50 €/ks']]];
[$X, $e] = Ulohy::akcia($D, 'krytina-blachotrapez', $f2, []);
t('akcia: + Ďalšia tabuľka pridá druhú tabuľku', $e === null && count($akc($X, 'krytina-blachotrapez')['ceny']) === 2 && str_contains(Vykreslenie::vykresli('akcia-telo', 'akcie/krytina-blachotrapez.html', $DKz($X)), '<caption>Strešné doplnky</caption>'), (string)$e);
$f3 = $formular($akc($X, 'krytina-blachotrapez')); $f3['ceny'][0]['zmazat'] = '1';
[$Y, $e] = Ulohy::akcia($X, 'krytina-blachotrapez', $f3, []);
t('akcia: Odstrániť celú tabuľku', $e === null && count($akc($Y, 'krytina-blachotrapez')['ceny']) === 1 && $akc($Y, 'krytina-blachotrapez')['ceny'][0]['nadpis'] === 'Strešné doplnky', (string)$e);

// J. karta bez vlastnej stránky: skrytie, kam vedie, text odkazu, nová „Len karta“
$adl = $akc($D, 'dlazby');
[$X, $e, $var] = Ulohy::viditelnost($D, 'dlazby', false);
t('karta bez stránky sa dá skryť: zmizne zo stránky Akcie', $e === null && !str_contains(Vykreslenie::vykresli('akcie-index', 'akcie/index.html', $DKz($X)), 'City Stone Design') && str_contains(Vykreslenie::vykresli('akcie-index', 'akcie/index.html', $DKz($D)), 'City Stone Design')
  && in_array('Skrytá akcia „Dlažba City Stone Design“', Rozdiel::vety($D, $X), true), (string)$e);
$fk = ['nazov' => $adl['nazov'], 'stitok' => 'vlastny', 'stitok_vlastny' => $adl['stitok'], 'karta' => $adl['karta'], 'verzia' => $adl['verzia']];
[$X, $e] = Ulohy::akcia($D, 'dlazby', $fk + ['odkaz_ciel' => 'novinky/betonove-vyrobky.html', 'odkaz_text' => 'Betónové výrobky'], []);
$ix = Vykreslenie::vykresli('akcie-index', 'akcie/index.html', $DKz($X));
t('karta bez stránky: kam vedie a text odkazu sa zmenia na webe', $e === null && $akc($X, 'dlazby')['odkaz'] === ['stranka' => 'novinky/betonove-vyrobky.html', 'text' => 'Betónové výrobky'] && str_contains($ix, 'href="../novinky/betonove-vyrobky.html"') && str_contains($ix, '<span class="more">Betónové výrobky</span>')
  && in_array('Karta „Dlažba City Stone Design“ vedie na novinky „Betónové výrobky“', Rozdiel::vety($D, $X), true), (string)$e . implode(' | ', Rozdiel::vety($D, $X)));
[$X, $e] = Ulohy::akcia($D, 'dlazby', $fk, []);
t('karta bez stránky: formulár bez poľa odkazu nechá odkaz do bajtu', $e === null && $akc($X, 'dlazby')['odkaz'] === $adl['odkaz'], (string)$e);
[, $e] = Ulohy::akcia($D, 'dlazby', $fk + ['odkaz_ciel' => '../sprava/index.php', 'odkaz_text' => 'X y'], []);
[, $e2] = Ulohy::akcia($D, 'dlazby', $fk + ['odkaz_ciel' => 'akcie/porfix.html', 'odkaz_text' => 'Porfix'], []);
t('karta bez stránky: odkaz mimo katalógu a noviniek odmietnutý', is_string($e) && is_string($e2) && str_contains($e, 'Vyberte, kam vedie karta'));
[$X, $e, , $nid] = Ulohy::akcia($D, null, ['druh' => 'karta', 'nazov' => 'Strešné okná Velux', 'stitok' => 'Zľava 15 %', 'karta' => 'Strešné okná Velux so zľavou 15 % do konca roka.', 'odkaz_ciel' => 'katalog/stresne-okna.html', 'odkaz_text' => 'Okná v katalógu', 'plati_do' => ((int)date('Y') + 1) . '-01-31'], []);
$nk = $e === null ? $akc($X, $nid) : [];
$ix = Vykreslenie::vykresli('akcie-index', 'akcie/index.html', $DKz($X));
t('nová akcia „Len karta“: bez vlastnej stránky, prvá na stránke Akcie, s odkazom do katalógu a dátumom', $e === null && $nid === 'stresne-okna-velux' && $nk['stranka'] === null && $X['akcie']['akcie'][0]['id'] === $nid && $nk['odkaz']['stranka'] === 'katalog/stresne-okna.html'
  && strpos($ix, 'Strešné okná Velux') < strpos($ix, $D['akcie']['akcie'][0]['nazov']) && str_contains($ix, 'href="../katalog/stresne-okna.html"') && str_contains($ix, 'Akcia platí do 31.&nbsp;1.') && !in_array("akcie/$nid.html", Zmena::subory($X), true), (string)$e);
Zmena::ulozKoncept($X, 'Nová karta'); $r = Zmena::priprav();
t('nová akcia „Len karta“: náhľad bez chýb, žiadna nová stránka', !$r['chyby'] && !$r['nove'] && in_array('akcie/index.html', $r['zmenene'], true), implode(' | ', $r['chyby']));
Zmena::zahodKoncept();

// K. doprava pri akciách (Obsah::dopravaAkcie): riadky, odkazy len zo zoznamu, skrytá akcia, súlad s akciou
$da = $D['texty']['doprava_akcie'];
$fd = function (array $D, ?callable $zmen = null): array {
    $da = $D['texty']['doprava_akcie']; $p = ['dalsie_uvod' => $da['dalsie_uvod']];
    foreach (Obsah::DOPRAVA_ZOZNAMY as $z => $kl) foreach ($da[$kl] as $i => $x) { $p['poradie_' . $z][] = "r$i"; $p[$z]["r$i"] = ['nazov' => $x['nazov'], 'odkaz' => Obsah::dopravaVyber($D, $x), 'text' => $x['text']]; }
    if ($zmen) $zmen($p);
    return $p;
};
[, $e] = Obsah::dopravaAkcie($D, $fd($D));
t('doprava: nezmenený formulár „nie je čo zmeniť“ (riadky do bajtu, aj s pevnými medzerami)', is_string($e) && str_contains($e, 'nie je čo zmeniť'), (string)$e);
[$X, $e] = Obsah::dopravaAkcie($D, $fd($D, function (array &$p) {
    $p['c']['r1']['text'] = 'doprava nad 50 m² 19 € s DPH po celom Slovensku, vykládka tovaru 45 € s DPH.';
    $p['poradie_c'][] = 'n1'; $p['c']['n1'] = ['nazov' => 'Cement', 'odkaz' => 'akcia:cement-325-r', 'text' => 'pri odbere nad 1 paletu doprava zdarma.'];
    $p['c']['r2']['zmazat'] = '1';
    $p['poradie_d'] = array_reverse($p['poradie_d']);
}));
$dx = $X['texty']['doprava_akcie'] ?? [];
$hd = Vykreslenie::vykresli('doprava-akcie', 'doprava.html', $DKz($X));
t('doprava: zmenený text s typografiou, nový riadok s odkazom na akciu, odstránený riadok, iné poradie', $e === null && count($dx['cennik']) === 5 && $dx['cennik'][1]['text'] === Typografia::txt('doprava nad 50 m² 19 € s DPH po celom Slovensku, vykládka tovaru 45 € s DPH.')
  && $dx['cennik'][4] === ['nazov' => 'Cement', 'odkaz' => 'akcie/cement-325-r.html', 'text' => Typografia::txt('pri odbere nad 1 paletu doprava zdarma.'), 'akcia' => 'cement-325-r'] && $dx['cennik'][0] === $da['cennik'][0]
  && !str_contains($hd, 'Strešné krytiny') && strpos($nb($hd), 'Garáže a záhradné') < strpos($hd, '>Porfix<') && str_contains($hd, '<a href="akcie/cement-325-r.html">Cement</a>:</strong> pri odbere'), (string)$e);
$rv = Rozdiel::vety($D, $X);
t('doprava: Rozdiel pomenuje zmenu, nový a odstránený riadok a poradie', (bool)preg_grep('/^Doprava pri akciách – Krytina Blachotrapez: „doprava nad 50/u', $rv) && in_array('Doprava pri akciách: nový riadok „Cement“', $rv, true)
  && in_array('Doprava pri akciách: odstránený riadok „Strešné krytiny“', $rv, true) && in_array('Doprava pri akciách: iné poradie riadkov', $rv, true), implode(' | ', $rv));
$zleD = [];
foreach ([fn(array &$p) => $p['c']['r0']['odkaz'] = 'katalog:../../sprava/index.php', fn(array &$p) => $p['c']['r0']['odkaz'] = 'javascript:alert(1)', fn(array &$p) => $p['c']['r0']['text'] = 'doprava <script>alert(1)</script>',
          fn(array &$p) => $p['c']['r0']['nazov'] = '', fn(array &$p) => $p['c']['n1'] = ['nazov' => 'X', 'odkaz' => '', 'text' => 'krátke'] + ($p['poradie_c'][] = 'n1' ? [] : [])] as $i => $zm) {
    [, $e] = Obsah::dopravaAkcie($D, $fd($D, $zm)); if ($e === null) $zleD[] = $i;
}
[$X, $e] = Obsah::dopravaAkcie($D, $fd($D, function (array &$p) { $p['poradie_c'] = ['../../x', 'r0', 'r0', 'r9']; $p['c']['../../x'] = ['nazov' => 'Cudzí', 'odkaz' => '', 'text' => 'cudzí riadok dosť dlhý']; }));
t('doprava: odkaz mimo zoznamu, značky, prázdny tovar a krátky text odmietnuté; kľúče riadkov s cestou a dvojité sa vynechajú', !$zleD && $e === null && count($X['texty']['doprava_akcie']['cennik']) === 1 && $X['texty']['doprava_akcie']['cennik'][0] === $da['cennik'][0], json_encode($zleD) . (string)$e);
[$X] = Ulohy::viditelnost($D, 'porfix', false);
Zmena::ulozKoncept($X, 'Skrytie Porfixu'); $r = Zmena::priprav();
t('doprava: skrytá akcia zmizne z Dopravy (náhľad zmení aj stránku Doprava)', !$r['chyby'] && in_array('doprava.html', $r['zmenene'], true) && !str_contains((string)Zmena::stagingSubor('doprava.html'), 'akcie/porfix.html">Porfix'), implode(' | ', $r['chyby']));
Zmena::zahodKoncept();
// súlad: suma v poznámke Blachotrapezu (vykládka 40 € → 45 €) je aj v Doprave a v Častých otázkach
$X = $D; $ib = Ulohy::index($D, 'krytina-blachotrapez');
$X['akcie']['akcie'][$ib]['ceny'][0]['poznamka'] = str_replace('Vykládka tovaru 40 €', 'Vykládka tovaru 45 €', $ab['ceny'][0]['poznamka']);
$X['akcie']['akcie'][$ib]['karta'] = str_replace('Vykládka 40 €', 'Vykládka 45 €', $ab['karta']);
$su = Sulad::akcie($D, $X);
t('súlad: stará suma 40 € je v Doprave pri akciách a v Častých otázkach, nová 45 €', count($su) === 1 && $su[0]['stara'] === '40' && $su[0]['nova'] === '45' && in_array('Doprava pri akciách (Krytina Blachotrapez)', $su[0]['kde'], true)
  && in_array('Časté otázky („Máte auto s hydraulickou rukou?“)', $su[0]['kde'], true), json_encode($su, JSON_UNESCAPED_UNICODE));
[$Y, $e, $n] = Sulad::nahrad($D, $X, 'krytina-blachotrapez');
t('súlad: Nahradiť starú sumu aj tam (Doprava aj Časté otázky), potom už nič', $e === null && $n === 2 && str_contains($nb($Y['texty']['doprava_akcie']['cennik'][1]['text']), 'vykládka tovaru 45 €') && str_contains($nb($otq($Y, 'doprava-ruka')['odpoved']), 'Blachotrapez 45 €')
  && !Sulad::akcie($D, $Y) && str_contains($nb($Y['texty']['doprava_akcie']['cennik'][1]['text']), '17 €'), (string)$e);
$X = $D; $X['akcie']['akcie'][$ic]['ceny'][0]['riadky'][0][1] = '4,59 €/vrece'; $X['akcie']['akcie'][$ic]['ceny_zadane'] = '7. 12. 2026'; $X['akcie']['akcie'][$ic]['cennik'] = null;
$X['akcie']['akcie'][$ic]['karta'] = str_replace('4,42', '4,59', $X['akcie']['akcie'][$ic]['karta']); $X['akcie']['akcie'][$ic]['stitok'] = str_replace('4,42', '4,59', $X['akcie']['akcie'][$ic]['stitok']);
[$Y, $e, $n] = Sulad::nahrad($D, $X, 'cement-325-r');
t('súlad: nová cena cementu nahradená v odpovedi s väzbou, väzba má nové ceny a odpoveď je na webe', $e === null && $n === 1 && str_contains($otq($Y, 'cena-cement')['odpoved'], '4,59 €') && $otq($Y, 'cena-cement')['vazba']['ceny'] === ['4,59 €/vrece', '5,18 €/vrece']
  && !Caste::nahradena($Y, $otq($Y, 'cena-cement')), (string)$e);

// L. údaje fázy 2 sú v súboroch, ktoré prenáša záloha pre programátora; fáza 2e až 2g pridáva len stranky.json (časť Fáza 3)
t('súbory údajov: fáza 2e až 2g pridala stranky.json a oprava 4 katalog.json, správa ich vie založiť prázdne', Nastavenie::DATA === ['firma', 'cennik', 'akcie', 'caste', 'novinky', 'galeria', 'texty', 'stranky', 'katalog', 'verzia'] && array_keys(Nastavenie::PRAZDNE) === ['stranky', 'katalog']);
echo "Fáza 2e až 2g: vety v katalógu a pri novinkách, staršie letáky a reklama, leták Schiedel, Kontakt a firma, texty pre Google\n";
// Stav živého webu po príprave verzie 3 vyrobí odmigruj(…, faza2: true): bez značiek krokov verzie 4, bez ich údajov a bez
// súboru stranky.json (opravný balík nesie len sprava/, semeno ho nemá). Prvá požiadavka ho založí (zabezpecData).
if (Zmena::koncept()) Zmena::zahodKoncept();
Ulozisko::$zlyhajPri = 0;
$_SESSION = ['ucet' => 'Test'];
$F3 = array_merge(array_values(array_filter(array_keys(Nastavenie::konstanty()['nazvy']), fn($p) => (bool)preg_match('#\Akatalog/[a-z0-9-]+\.html\z#', $p))),
                  ['index.html', 'novinky/index.html', 'letak.html', 'katalog/kominove-systemy/schiedel.html', 'kontakt.html', 'o-nas.html', 'sluzby.html', 'doprava.html', 'caste-otazky.html', 'galeria/index.html', '404.html', 'katalog/index.html']);
$ZN4 = '/<!--\/?s:(kat-lede|novinky-lede|uvod-novinky-lede|letak-stare|letak-reklama|kat-obr-571|kontakt-platby|meta)-->/';
$str3 = function () use ($F3, $wM): array { $o = []; foreach (array_unique($F3) as $p) $o[$p] = (string)file_get_contents($wM($p)); ksort($o); return $o; };
$vsetkyStr = function () use ($WEB): array { $o = []; foreach (Kontrola::vsetkyStranky() as $p) $o[$p] = (string)file_get_contents("$WEB/$p"); return $o; };
$naMig2 = function () use ($WEB) { $r = odmigruj($WEB, [Nastavenie::d('data')], false, true); @unlink("$WEB/sprava/semeno/stranky.json"); @unlink("$WEB/sprava/semeno/katalog.json"); Nastavenie::zabezpecData(); return $r; };
$castId = fn(string $p, string $o) => Obsah::idCasti($p, $o);
$cast = fn(array $D, string $p, string $o) => Vykreslenie::cast($D, $p, $o);

// A. nový súbor údajov: správa sa nezamkne, keď stranky.json nemá ani semeno (opravný balík bez semena)
$naMig2();
$pred3 = $str3(); $predVsetky = $vsetkyStr();
t('stranky.json: po aktualizácii správy chýbal (ani v semene nie je), prvá požiadavka ho založila prázdny', !is_file("$WEB/sprava/semeno/stranky.json") && is_file(Nastavenie::d('data/stranky.json'))
  && trim((string)file_get_contents(Nastavenie::d('data/stranky.json'))) === '{}' && Zmena::zive()['stranky'] === []);
@unlink(Nastavenie::d('data/stranky.json'));
$e = null; try { Nastavenie::zabezpecData(); $Dz = Nastavenie::dataWebu(); } catch (Throwable $x) { $e = $x->getMessage(); }
t('zabezpecData: chýbajúci stranky.json založí znova, ostatné údaje nemení, správa sa nezamkne', $e === null && is_file(Nastavenie::d('data/stranky.json')) && $Dz['stranky'] === [] && isset($Dz['firma']['mobil']), (string)$e);
$sem = "$WEB/sprava/semeno"; $semZ = $sem . '-zaloha';
rename($sem, $semZ); @unlink(Nastavenie::d('data/stranky.json'));
$e = null; try { Nastavenie::zabezpecData(); } catch (Throwable $x) { $e = $x->getMessage(); }
rename($semZ, $sem);
t('zabezpecData: aj bez priečinka semeno (opravný balík) založí stranky.json a nič nehodí', $e === null && is_file(Nastavenie::d('data/stranky.json')), (string)$e);
$st = Zmena::stavWebu();
t('fáza 3 pred prípravou: príprava sa má spustiť (verzia 3 < ' . Migracia::verzia() . '), stránky bez nových značiek, web = údaje (nové oblasti sa nečakajú)', Migracia::stav()['treba'] && Migracia::stav()['schema'] === 2
  && (int)Migracia::stav()['migracia']['verzia'] === 3 && !array_filter($pred3, fn($t, $p) => preg_match($ZN4, in_array($p, ['kontakt.html', 'letak.html'], true) ? str_replace(['<!--s:meta-->', '<!--/s:meta-->'], '', $t) : $t), ARRAY_FILTER_USE_BOTH)
  && !$st['rozdielne'] && !$st['chybajuce'], implode(', ', array_merge($st['rozdielne'], $st['chybajuce'])));

// B. príprava verzie 4 na webe pripravenom verziou 3: len nové kroky, mimo značiek každý bajt rovnaký, okrem letákov zo stránky Akcie
$h0 = count(Zmena::zalohy()); $nov0 = $strankyNov();
Migracia::automaticky();
$po3 = $str3(); $poVsetky = $vsetkyStr(); $D3 = Zmena::zive();
$zm3 = Zmena::zalohy()[0];
$kr = Migracia::stav()['migracia']['kroky'];
t('fáza 3: kroky kat-lede 15, novinky-lede 2, letak-casti 1, kat-obr 2, kontakt-platby 1, meta 51 stránok, nič zlé', count($kr['kat-lede']['ok']) === 15 && count($kr['novinky-lede']['ok']) === 2 && $kr['letak-casti']['ok'] === ['letak.html']
  && count($kr['kat-obr']['ok']) === 2 && $kr['kontakt-platby']['ok'] === ['kontakt.html'] && count($kr['meta']['ok']) === 51 && !array_filter($kr, fn($k) => !empty($k['zle'])), json_encode(array_map(fn($k) => count($k['ok']), $kr)));
$inakZmenene = array_keys(array_filter($poVsetky, fn($t, $p) => $p !== 'letak.html' && preg_replace($ZN4, '', $t) !== preg_replace($ZN4, '', $predVsetky[$p]), ARRAY_FILTER_USE_BOTH));
$zmen3 = array_keys(array_filter($poVsetky, fn($t, $p) => $t !== $predVsetky[$p], ARRAY_FILTER_USE_BOTH)); sort($zmen3);
$ok3 = array_values(array_unique(array_merge(...array_map(fn($k) => $k['ok'], array_values(array_intersect_key($kr, array_flip(['kat-lede', 'novinky-lede', 'letak-casti', 'kat-obr', 'kontakt-platby', 'meta']))))))); sort($ok3);
t('fáza 3: zmenené sú práve stránky nových krokov (' . count($ok3) . '), každá okrem Akciového letáku mimo nových značiek bajtovo rovnaká (aj konce riadkov)', !$inakZmenene && $zmen3 === $ok3 && count($ok3) === 53, implode(', ', $inakZmenene) . ' | ' . count($zmen3));
$letak0 = preg_replace($ZN4, '', $predVsetky['letak.html']); $letak1 = preg_replace($ZN4, '', $poVsetky['letak.html']);
preg_match_all('#<a class="pdf" href="(pdf/6\d\d\.pdf)"#', $poVsetky['letak.html'], $mm);
t('fáza 3: na Akciovom letáku pribudli len dva letáky zo stránky Akcie (na začiatku zoznamu Staršie letáky)', $mm[1] === ['pdf/662.pdf', 'pdf/631.pdf', 'pdf/633.pdf']
  && str_replace(['<a class="pdf" href="pdf/631.pdf" target="_blank" rel="noopener"><span>Leták akcie: krytina Blachotrapez (PDF, 6.' . "\u{a0}" . '11.' . "\u{a0}" . '2024)</span></a>', '<a class="pdf" href="pdf/633.pdf" target="_blank" rel="noopener"><span>Leták akcie: cement 325 a 425 (PDF, 6.' . "\u{a0}" . '11.' . "\u{a0}" . '2024)</span></a>'], '', Pomocne::bezCr($letak1)) === Pomocne::bezCr($letak0), json_encode($mm[1]));
t('fáza 3: stránky noviniek sa nezmenili, údaje noviniek tiež', $strankyNov() === $nov0 && Zmena::zive()['novinky'] === $D3['novinky']);
$st = Zmena::stavWebu();
t('fáza 3: web = údaje, žiadne chýbajúce značky, verzia prípravy ' . Migracia::verzia(), !$st['rozdielne'] && !$st['chybajuce'] && Migracia::stav()['migracia']['verzia'] === Migracia::verzia() && !Migracia::stav()['treba'], implode(', ', array_merge($st['rozdielne'], $st['chybajuce'])));
t('fáza 3: údaje – 15 viet v katalógu, vety pri novinkách, 51 textov pre Google, 2 spôsoby platby, 4 časti stránok',
  count($D3['texty']['katalog_lede']) === 15 && str_contains($D3['texty']['katalog_lede']['katalog/stresne-okna.html'], 'Fakro so zľavou 20 %') && is_string($D3['texty']['uvod_novinky_lede']) && is_string($D3['texty']['novinky_lede'])
  && count($D3['texty']['stranky']) === 51 && ($D3['texty']['stranky']['index.html']['pripona'] ?? null) === false && !isset($D3['texty']['stranky']['katalog/dlazby.html']['pripona'])
  && $D3['firma']['platby'] === [['nazov' => 'Platba kartou', 'pozn' => 'terminál VÚB banky'], ['nazov' => 'Nákup na splátky', 'pozn' => 'Quatro']]
  && count(Obsah::casti($D3)) === 4 && ($cast($D3, 'letak.html', 'letak-stare')['akcie_letaky'] ?? null) === true && count($cast($D3, 'letak.html', 'letak-stare')['bloky']) === 3
  && ($cast($D3, 'katalog/kominove-systemy.html', 'kat-obr-571')['bloky'][0]['fotky'][0]['src'] ?? '') === 'img/p/571.webp',
  json_encode([count($D3['texty']['stranky'] ?? []), $D3['firma']['platby'] ?? null], JSON_UNESCAPED_UNICODE));
$fl = $cast($D3, 'letak.html', 'letak-reklama')['bloky'][1]['fotky'][0] ?? [];
t('fáza 3: pôvodné fotky letákov majú rozmery s úvodzovkami (width="983"), rozbor ich zachová', ($fl['uvodzovky'] ?? null) === true && $fl['w'] === 983 && str_contains($poVsetky['letak.html'], 'width="983" height="172"'));
$zv3 = implode(' · ', $zm3['zmeny']);
t('fáza 3: História – len vety nových krokov (nie novinky, zľavy ani doprava), aj letáky na Akciovom letáku', ($zm3['druh'] ?? '') === 'migracia' && count(Zmena::zalohy()) === $h0 + 1 && !str_contains($zv3, 'Staré novinky')
  && !str_contains($zv3, 'Zľavy so zákazníckou kartou') && str_contains($zv3, 'Úvodné vety kategórií katalógu sa dajú upravovať') && str_contains($zv3, 'To, ako stránky ukáže Google, sa dá upraviť pri každej stránke')
  && str_contains($zv3, 'Na stránke Akciový leták sú aj letáky zo stránky Akcie') && !array_filter(array_keys($zm3['subory']), fn($k) => str_starts_with($k, 'w:novinky/') && $k !== 'w:novinky/index.html'), $zv3);
$oz = Zmena::oznam();
t('fáza 3: oznam na Domove vymenuje, čo je nové, a že na Akciovom letáku sú staršie letáky zo stránky Akcie', is_array($oz) && str_contains($oz[1], 'Nové v správe: úvodné vety v katalógu') && str_contains($oz[1], 'ako stránky ukáže Google (Viac)') && str_contains($oz[1], 'Vypnete ich v Ďalších stránkach'), (string)($oz[1] ?? ''));
$r = Migracia::spusti(false);
t('fáza 3: druhé spustenie nič nezapíše', $r['stav'] === 'bez-zmeny' && $str3() === $po3);
Zmena::ulozKoncept(Zmena::zive(), 'Skúška bez zmeny'); $r = Zmena::priprav(); Zmena::zahodKoncept();
t('fáza 3: náhľad bez zmeny údajov po príprave nič nemení (nové oblasti sa vykreslia do bajtu, aj meta 404 s noindex za titulkom)', !$r['chyby'] && !$r['zmenene'], implode(' | ', array_merge($r['chyby'], $r['zmenene'])));
t('fáza 3: 404 má riadok noindex za titulkom v oblasti meta, úvod titulok bez prípony', (bool)preg_match('#<!--s:meta--><title>Stránka sa nenašla \| Stavebniny Richtárik Nitra</title>\r?\n<meta name="robots" content="noindex">\r?\n<meta name="description"#', $po3['404.html'])
  && (bool)preg_match('#<!--s:meta--><title>Stavebniny Richtárik Nitra – stavebný materiál a doprava</title>#u', $po3['index.html']));

// C. vety v katalógu: zmena jednej vety → náhľad len tej stránky; prázdna veta; nepovolené znaky
$D = Zmena::zive();
$kl = array_keys($D['texty']['katalog_lede']); $io = array_search('katalog/stresne-okna.html', $kl, true);
[$X, $e] = Obsah::katalogLede($D, ['l' => [$io => '<script>alert(1)</script>']]);
t('vety v katalógu: značky HTML odmietnuté', $e !== null && $X === $D);
[$X, $e] = Obsah::katalogLede($D, ['l' => [$io => $D['texty']['katalog_lede']['katalog/stresne-okna.html']]]);
t('vety v katalógu: bez zmeny → veta pre majiteľa', $e === 'Vety sú rovnaké ako na webe, nie je čo zmeniť.', (string)$e);
[$X, $e] = Obsah::katalogLede($D, ['l' => [$io => 'Strešné okná Velux, Fakro a RoofLITE, výlezy, svetlíky a podkrovné schody.']]);
Zmena::ulozKoncept($X, 'Vety v katalógu'); $r = Zmena::priprav(); $vety = Rozdiel::vety(Zmena::zive(), $X);
t('vety v katalógu: náhľad mení stránku Strešné okná (a index hľadania), Rozdiel povie ktorú', $e === null && !$r['chyby'] && in_array('katalog/stresne-okna.html', $r['zmenene'], true)
  && !array_diff($r['zmenene'], ['katalog/stresne-okna.html', 'assets/index.json', 'sitemap.xml']) && (bool)array_filter($vety, fn($v) => str_starts_with($v, 'Veta v katalógu – Strešné okná: „Strešné okná Velux, Fakro a RoofLITE')),
  implode(', ', $r['zmenene']) . ' | ' . implode(' / ', $vety));
$e = Zmena::zverejni();
$so = (string)file_get_contents($wM('katalog/stresne-okna.html'));
t('vety v katalógu: po zverejnení je na stránke nová veta bez Fakro 20 % a v kontrole servera web = údaje', $e === null && str_contains($so, '<!--s:kat-lede--><p class=lede>Strešné okná Velux, Fakro a') && !str_contains($so, 'so zľavou 20') && !Zmena::stavWebu()['rozdielne'], (string)$e);
[$X, $e] = Obsah::katalogLede(Zmena::zive(), ['l' => [$io => '']]);
t('vety v katalógu: prázdna veta = kategória bez vety (oblasť prázdna)', $e === null && Vykreslenie::vykresli('kat-lede', 'katalog/stresne-okna.html', $DKz($X)) === '');

// D. veta pod nadpisom Novinky: automaticky z názvov noviniek (na úvode tie na úvode), pri skrytí novinky sa zmení sama
$D = Zmena::zive();
$post = ['uvod_lede' => $D['texty']['uvod_lede'], 'sluzby_uvod' => $D['texty']['sluzby_uvod'], 'uvod_onas' => implode("\n\n", $D['texty']['uvod_onas']), 'onas' => implode("\n\n", $D['texty']['onas']),
         'sluzby' => array_map(fn($x) => ['nazov' => $x[0], 'text' => $x[1]], $D['texty']['sluzby']), 'doprava' => array_map(fn($x) => ['nazov' => $x[0], 'text' => $x[1]], $D['texty']['doprava']),
         'uvod_novinky_lede' => '', 'uvod_novinky_lede_auto' => '1', 'novinky_lede' => 'Novinky „v sortimente“ & iné.'];
[$X, $e] = Obsah::texty($D, $post);
$mena = array_map(fn($n) => $n['nazov'], array_slice(array_values(array_filter(Vykreslenie::novinky_viditelne($X), fn($n) => !empty($n['na_uvode']))), 0, 4));
$ocak = Typografia::txt(implode(', ', array_slice($mena, 0, -1)) . ' a ' . end($mena) . '.');
t('veta o novinkách: Skladať automaticky uloží null a na úvode sú názvy noviniek z úvodu', $e === null && $X['texty']['uvod_novinky_lede'] === null && count($mena) >= 2
  && Vykreslenie::vykresli('uvod-novinky-lede', 'index.html', $DKz($X)) === '<p class="lede">' . Pomocne::e($ocak) . '</p>' && $X['texty']['novinky_lede'] === 'Novinky „v sortimente“ & iné.'
  && Vykreslenie::vykresli('novinky-lede', 'novinky/index.html', $DKz($X)) === '<p class=lede>' . Pomocne::e(Typografia::txt('Novinky „v sortimente“ & iné.')) . '</p>', (string)$e);
$Y = $X; foreach ($Y['novinky']['novinky'] as &$n) if ($n['nazov'] === $mena[0]) $n['viditelna'] = false; unset($n);
t('veta o novinkách: skrytá novinka z automatickej vety zmizne', !str_contains(Vykreslenie::vykresli('uvod-novinky-lede', 'index.html', $DKz($Y)), Pomocne::e(Typografia::txt($mena[0]))));
[$X2, $e] = Obsah::texty($D, ['novinky_lede' => '<b>x</b>'] + $post);
t('veta o novinkách: značky HTML odmietnuté', $e !== null);

// E. časti stránok: staršie letáky (letáky zo stránky Akcie vypnúť), reklama (blok, poradie, súbeh), leták Schiedel (odstrániť, nahradiť)
$D = Zmena::zive();
$idS = $castId('letak.html', 'letak-stare'); $idR = $castId('letak.html', 'letak-reklama'); $idK = $castId('katalog/kominove-systemy.html', 'kat-obr-571'); $idL = $castId('katalog/kominove-systemy/schiedel.html', 'kat-obr-571');
t('časti stránok: 4 časti s id zo stránky a oblasti', array_keys(Obsah::casti($D)) === [$idS, $idR, $idK, $idL] && $idS === 'letak--letak-stare' && $idK === 'katalog-kominove-systemy--kat-obr-571');
[$X, $e] = Obsah::castLetaky($D, $idS, false, $cast($D, 'letak.html', 'letak-stare')['verzia']);
$h = Vykreslenie::vykresli('letak-stare', 'letak.html', $DKz($X));
t('staršie letáky: bez letákov zo stránky Akcie je časť ako pred prípravou', $e === null && !str_contains($h, 'pdf/631.pdf') && str_contains($h, 'pdf/386.pdf') && Pomocne::bezCr(preg_replace('#.*<!--s:letak-stare-->(.*?)<!--/s:letak-stare-->.*#s', '$1', $poVsetky['letak.html'])) !== $h
  && str_contains(Pomocne::bezCr($predVsetky['letak.html']), $h) && in_array('Akciový leták – Staršie letáky: letáky zo stránky Akcie sa tu neukážu', Rozdiel::vety($D, $X), true), (string)$e);
[$X, $e] = Obsah::castLetaky($D, $idS, false, 99);
t('staršie letáky: formulár zo starej obrazovky (iná verzia časti) odmietnutý', $e === 'Medzitým túto časť stránky niekto zmenil. Otvorte ju znova.', (string)$e);
$c = $cast($D, 'letak.html', 'letak-reklama'); $v0 = $c['verzia'];
[$X, $e] = Obsah::blokCasti($D, $idR, 'nova', ['verzia' => $v0, 'typ' => 'text', 'text' => "Reklama v novinách **Nitrianske noviny** & rádio.\n\nDruhý odsek."], []);
$c2 = $cast($X, 'letak.html', 'letak-reklama');
t('reklama: nový blok Text na konci časti, verzia časti +1, tučné písmo', $e === null && count($c2['bloky']) === 3 && $c2['bloky'][2]['typ'] === 'text' && $c2['verzia'] === $v0 + 1
  && str_contains(Vykreslenie::vykresli('letak-reklama', 'letak.html', $DKz($X)), '<div class="txt rv"><p>Reklama v novinách <strong>Nitrianske noviny</strong> &amp; rádio.</p><p>Druhý odsek.</p></div>'), (string)$e);
[$X2, $e] = Obsah::blokCastiPosun($X, $idR, $c2['bloky'][2]['id'], -1, $c2['verzia']);
t('reklama: blok sa posunie vyššie', $e === null && $cast($X2, 'letak.html', 'letak-reklama')['bloky'][1]['typ'] === 'text', (string)$e);
[$X2, $e] = Obsah::blokCasti($X, $idR, 'abcdef', ['verzia' => $c2['verzia'], 'text' => 'x'], []);
t('reklama: podsunuté id bloku odmietnuté', $e !== null && $X2 === $X);
[$X2, $e] = Obsah::blokCasti($X, $idR, 'nova', ['verzia' => $c2['verzia'], 'typ' => 'cennik'], []);
t('reklama: cenník sa do časti nedá pridať', $e === 'Tento druh obsahu sa tu nedá pridať.', (string)$e);
$fb = $c['bloky'][1];
[$X2, $e] = Obsah::blokCasti($D, $idR, $fb['id'], ['verzia' => $v0, 'poradie' => ['r1', 'r0'], 'f' => ['r0' => ['popis' => 'Reklama v Spravodaji Nitra 2010 (inzerát)'], 'r1' => ['popis' => $fb['fotky'][1]['popis'], 'zmazat' => '1']]], []);
$fn = $cast($X2, 'letak.html', 'letak-reklama')['bloky'][1]['fotky'] ?? [];
t('reklama: popis fotky zmení aj popis pre lupu a opis obrázka, odstránená fotka zmizne, n2 → n1, rozmery s úvodzovkami ostanú', $e === null && count($fn) === 1 && $fn[0]['popis'] === 'Reklama v Spravodaji Nitra 2010 (inzerát)'
  && $fn[0]['cap'] === $fn[0]['popis'] && $fn[0]['alt'] === $fn[0]['popis'] && str_contains($hr = Vykreslenie::vykresli('letak-reklama', 'letak.html', $DKz($X2)), '<div class="figs rv n1">') && str_contains($hr, 'width="983" height="172"'), (string)$e);
[$X2, $e] = Obsah::blokCasti($D, $idR, $fb['id'], ['verzia' => $v0, 'poradie' => ['r0'], 'f' => ['r0' => ['popis' => 'x', 'src' => '../../etc/passwd']]], []);
t('reklama: cesta k obrázku z formulára sa nikdy neprevezme', $e === null && $cast($X2, 'letak.html', 'letak-reklama')['bloky'][1]['fotky'][0]['src'] === 'img/p/360.webp', (string)$e);
// Čo sa zmení pri častiach stránok: celé vety ako pri novinke (rod sedí, PDF ostane veľkými písmenami, počet fotiek slovom)
$cs = $cast($D, 'letak.html', 'letak-stare');
$Y = $D; $Y['stranky']['letak.html']['letak-stare']['bloky'] = array_values(array_filter($cs['bloky'], fn($b) => $b['typ'] !== 'pdf'));
$vy = array_merge(Rozdiel::vety($D, $Y), Rozdiel::vety($D, $X), Rozdiel::vety($D, $X2));
t('časti stránok: Čo sa zmení – nová, zmenená a odstránená časť celými vetami (PDF, nie pDF; počet fotiek slovom)', preg_grep('/^Akciový leták – Staršie letáky: odstránená časť PDF „Akciový leták .+“$/u', $vy)
  && preg_grep('/^Akciový leták – Reklama: nová časť Text „Reklama v novinách .+“$/u', $vy) && preg_grep('/^Akciový leták – Reklama: zmenená časť Fotky „\d+ fot(ka|ky|iek)“$/u', $vy)
  && !preg_grep('/pDF|pribudlo|zmenené|odstránené/u', $vy), implode(' | ', $vy));
// leták Schiedel: odstrániť → na karte značky len logo, vedľa loga nič; nahradiť jedným obrázkom; dva obrázky odmietnuté
$ck = $cast($D, 'katalog/kominove-systemy.html', 'kat-obr-571'); $bk = $ck['bloky'][0];
[$X, $e] = Obsah::blokCasti($D, $idK, $bk['id'], ['verzia' => $ck['verzia'], 'poradie' => ['r0'], 'f' => ['r0' => ['popis' => 'Leták Schiedel – jarná akcia', 'zmazat' => '1']]], []);
t('leták Schiedel: blok sa nedá odstrániť bez obrázka, uloženie bez obrázka áno → na karte značky len logo', $e === null
  && Vykreslenie::vykresli('kat-obr-571', 'katalog/kominove-systemy.html', $DKz($X)) === '<div class="zm logo"><img class="lg" src="../img/p/53.webp" alt="Logo Schiedel" loading="lazy" width="161" height="37"></div>'
  && Obsah::blokCastiZmazat($D, $idK, $bk['id'], $ck['verzia'])[1] !== null && in_array('Komínové systémy – leták Schiedel na karte značky: obrázok odstránený', Rozdiel::vety($D, $X), true), (string)$e);
$cl = $cast($D, 'katalog/kominove-systemy/schiedel.html', 'kat-obr-571');
[$X, $e] = Obsah::blokCasti($X, $idL, $cl['bloky'][0]['id'], ['verzia' => $cl['verzia'], 'poradie' => ['r0'], 'f' => ['r0' => ['popis' => 'x', 'zmazat' => '1']]], []);
Zmena::ulozKoncept($X, 'Bez letáku Schiedel'); $r = Zmena::priprav();
t('leták Schiedel: odstránený na oboch stránkach, náhľad bez chýb (len tieto dve stránky)', $e === null && !$r['chyby'] && Vykreslenie::vykresli('kat-obr-571', 'katalog/kominove-systemy/schiedel.html', $DKz($X)) === ''
  && !array_diff($r['zmenene'], ['katalog/kominove-systemy.html', 'katalog/kominove-systemy/schiedel.html', 'assets/index.json', 'sitemap.xml']) && in_array('katalog/kominove-systemy/schiedel.html', $r['zmenene'], true), implode(' | ', array_merge($r['chyby'], $r['zmenene'])));
Zmena::zahodKoncept();
[$X, $e] = Obsah::blokCasti($D, $idK, $bk['id'], ['verzia' => $ck['verzia'], 'poradie' => ['r0'], 'f' => ['r0' => ['popis' => 'Leták Schiedel – jarná akcia']], 'foto_popis' => 'Leták Schiedel – jeseň'], ['foto' => nahraj("$VST/letak.jpg")]);
// nový obrázok starý nahradí (jedno miesto na obrázok): netreba najprv zaškrtnúť Odstrániť fotku
$fk0 = $cast($X ?? [], 'katalog/kominove-systemy.html', 'kat-obr-571')['bloky'][0]['fotky'] ?? [];
t('leták Schiedel: nový obrázok nahradí starý aj bez Odstrániť fotku (ostane jeden)', $e === null && count($fk0) === 1 && ($fk0[0]['zdroj'] ?? '') === 'sprava' && ($fk0[0]['popis'] ?? '') === 'Leták Schiedel – jeseň', (string)$e . json_encode($fk0));
[$X, $e] = Obsah::blokCasti($D, $idK, $bk['id'], ['verzia' => $ck['verzia'], 'poradie' => ['r0'], 'f' => ['r0' => ['popis' => 'Leták Schiedel – jarná akcia', 'zmazat' => '1']], 'foto_popis' => 'Leták Schiedel – jeseň'], ['foto' => nahraj("$VST/letak.jpg")]);
$fk = $cast($X ?? [], 'katalog/kominove-systemy.html', 'kat-obr-571')['bloky'][0]['fotky'] ?? [];
$hk = $e === null ? Vykreslenie::vykresli('kat-obr-571', 'katalog/kominove-systemy.html', $DKz($X)) : '';
t('leták Schiedel: nahradený novým obrázkom (zo správy, popis je opis obrázka), logo v odznaku ostane', $e === null && count($fk) === 1 && ($fk[0]['zdroj'] ?? '') === 'sprava'
  && preg_match('#^<div class="zm contain"><img src="\.\./img/s/\d{4}/\d{2}/[a-z0-9-]+\.webp" alt="Leták Schiedel – jeseň" loading="lazy" decoding="async" width="\d+" height="\d+"><div class="badge">#u', $hk), (string)$e . $hk);
$ck2 = $cast($D, 'katalog/kominove-systemy.html', 'kat-obr-571'); $ck2['bloky'][0] = Obsah::altAkoPopis($ck2['bloky'][0]);
[$X, $e] = Obsah::blokCasti($D, $idK, $bk['id'], ['verzia' => $ck['verzia'], 'poradie' => ['r0'], 'f' => ['r0' => ['popis' => 'Leták Schiedel (jarná akcia 2012)']]], []);
$fk = $cast($X, 'katalog/kominove-systemy.html', 'kat-obr-571')['bloky'][0]['fotky'][0] ?? [];
t('leták Schiedel: popis pôvodného obrázka je jeho opis (alt), nie popis pod fotkou', $e === null && $ck2['bloky'][0]['fotky'][0]['popis'] === 'Leták Schiedel – jarná akcia' && $fk['alt'] === 'Leták Schiedel (jarná akcia 2012)' && !isset($fk['popis']), (string)$e);

// F. Kontakt a firma: adresa, PSČ a mesto, odkaz na mapu, IČO, DIČ, názov firmy – presné nahradenie všade; spôsoby platby
$D = Zmena::zive();
$kp = fn(array $x) => array_replace(['mobil' => $D['firma']['mobil'], 'pevna' => $D['firma']['pevna'], 'email' => $D['firma']['email'], 'majitel' => $D['firma']['majitel'], 'ulica' => $D['firma']['ulica'],
                       'mesto' => $D['firma']['mesto'], 'ico' => $D['firma']['ico'], 'dic' => $D['firma']['dic'], 'mapa' => $D['firma']['mapa'], 'poradie_p' => ['r0', 'r1'],
                       'p' => ['r0' => $D['firma']['platby'][0], 'r1' => $D['firma']['platby'][1]]], $x);
[$X, $e] = Obsah::kontakt($D, $kp([]));
t('Kontakt a firma: bez zmeny → veta pre majiteľa', $e === 'Kontakt a údaje firmy sú rovnaké ako na webe, nie je čo zmeniť.', (string)$e);
foreach ([['ico' => '4595984A', 'IČO'], ['dic' => 'XX1083167855', 'DIČ'], ['mesto' => 'Nitra', 'PSČ'], ['mapa' => 'javascript:alert(1)', 'mapu'], ['mapa' => 'https://maps.google.com/?q="><script>', 'mapu'], ['ulica' => 'Novozámocká <b>1</b>', 'nepoužívajte']] as $zlePole) {
    $kde = array_pop($zlePole); [$X, $e] = Obsah::kontakt($D, $kp($zlePole));
    t('Kontakt a firma: zlé pole ' . key($zlePole) . ' odmietnuté', $e !== null && str_contains($e, $kde) && $X === $D, (string)$e);
}
// názov, ulica a mesto idú na web bez escapovania (aj do atribútov a údajov pre Google): rovné úvodzovky by rozbili atribút,
// & a ' by vykreslenie oblasti zapísalo inak a nová podoba so starou vnútri by sa zdvojila („62/68 & 70 &amp; 70“)
$zle3 = [];
foreach ([['majitel' => 'Ing. Mário Richtárik - Stavebniny "Richtárik"'], ['ulica' => 'Novozámocká 62/68" onmouseover="x'], ['ulica' => 'Novozámocká 62/68 & 70'],
          ['mesto' => "949 05 Nitra, Horné Krškany 'B'"]] as $x) { [$X, $e] = Obsah::kontakt($D, $kp($x)); if ($e === null || !str_contains($e, 'Úvodzovky napíšte ako „ “, namiesto & napíšte a.') || $X !== $D) $zle3[] = [$x, $e]; }
[$X, $e] = Obsah::kontakt($D, $kp(['majitel' => 'Ing. Mário Richtárik – Stavebniny „Richtárik“ a syn']));
t('Kontakt a firma: znaky " & \' v názve, ulici a meste odmietnuté s vetou pre majiteľa, typografické „ “ prijaté', !$zle3 && $e === null && $X['firma']['majitel'] === 'Ing. Mário Richtárik – Stavebniny „Richtárik“ a syn', json_encode([$zle3, $e], JSON_UNESCAPED_UNICODE));
[$X, $e] = Obsah::kontakt($D, $kp(['ulica' => 'Novozámocká 70', 'mesto' => '94901 Nitra, Horné Krškany', 'mapa' => 'https://www.google.com/maps/search/?api=1&query=Novoz%C3%A1mock%C3%A1+70%2C+949+01+Nitra',
    'poradie_p' => ['r1', 'n0', 'r0'], 'p' => ['r0' => ['nazov' => 'Platba kartou', 'pozn' => 'terminál VÚB banky', 'zmazat' => '1'], 'r1' => $D['firma']['platby'][1], 'n0' => ['nazov' => 'Platba kartou a mobilom', 'pozn' => 'aj Apple Pay']]]));
t('Kontakt a firma: nová adresa (PSČ v tvare 949 01), spôsoby platby v novom poradí, staré podoby nahradené aj v textoch v údajoch', $e === null && $X['firma']['ulica'] === 'Novozámocká 70' && $X['firma']['mesto'] === '949 01 Nitra, Horné Krškany'
  && $X['firma']['platby'] === [['nazov' => 'Nákup na splátky', 'pozn' => 'Quatro'], ['nazov' => 'Platba kartou a mobilom', 'pozn' => 'aj Apple Pay']]
  && !str_contains(json_encode(array_intersect_key($X, array_flip(Zmena::MENA)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'Novozámocká 62/68') && str_contains($X['firma']['kontakt_popis'], 'Novozámocká 70'), (string)$e);
$preKF = $str3();
Zmena::ulozKoncept($X, 'Kontakt a firma'); $r = Zmena::priprav(); $vety = Rozdiel::vety(Zmena::zive(), $X);
$stg = fn(string $p) => (string)(Zmena::stagingSubor($p) ?? file_get_contents($wM($p)));
$stare = array_values(array_filter(Kontakt::subory(), fn($p) => str_contains($stg($p), 'Novozámocká 62/68') || str_contains($stg($p), '949 05 Nitra, Horné Krškany') || str_contains($stg($p), 'query=Novoz%C3%A1mock%C3%A1+62')));
t('Kontakt a firma: náhľad bez chýb, stará adresa nie je v žiadnom verejnom súbore (aj mimo oblastí: päta, Kontakt, úvod), odkaz Navigovať je nový', !$r['chyby'] && !$stare && count($r['zmenene']) >= 77
  && str_contains($stg('kontakt.html'), 'href="https://www.google.com/maps/search/?api=1&query=Novoz%C3%A1mock%C3%A1+70%2C+949+01+Nitra"') && str_contains($stg('sluzby.html'), '<p>Ing. Mário Richtárik - Stavebniny<br>Novozámocká 70<br>949 01 Nitra, Horné Krškany</p>'),
  implode(' | ', array_merge($r['chyby'], array_slice($stare, 0, 5))));
t('Kontakt a firma: údaje pre Google (ld-firma) s novou ulicou a PSČ z údajov', str_contains($stg('kontakt.html'), '"streetAddress": "Novozámocká 70", "addressLocality": "Nitra", "postalCode": "949 01"'));
t('Kontakt a firma: spôsoby platby v karte Firemné údaje a platba', str_contains($stg('kontakt.html'), 'DIČ SK1083167855<!--s:kontakt-platby--><br>Nákup na splátky (Quatro)<br>Platba kartou a mobilom (aj Apple Pay)<!--/s:kontakt-platby--></address>'));
t('Kontakt a firma: obrázky s adresou sa skryjú (vizitka v päte, tabuľa, zákaznícka karta), náhľad ich vymenuje', !str_contains($stg('kontakt.html'), 'tabula-vysoka-k-240.webp') && !str_contains($stg('index.html'), 'vizitka-3d') && !str_contains($stg('index.html'), 'karta-3d')
  && (bool)array_filter($vety, fn($v) => str_starts_with($v, 'Z webu sa skryjú obrázky so starým údajom') && str_contains($v, 'Vizitka') && str_contains($v, '3D zákaznícka karta')) && in_array('Ulica a číslo: Novozámocká 62/68 → Novozámocká 70 (na všetkých stránkach)', $vety, true)
  && in_array('Spôsoby platby na Kontakte: Nákup na splátky (Quatro), Platba kartou a mobilom (aj Apple Pay)', $vety, true), implode(' / ', $vety));
$e = Zmena::zverejni();
$idKF = Zmena::zalohy()[0]['id'];
t('Kontakt a firma: zverejnené, web = údaje', $e === null && !Zmena::stavWebu()['rozdielne'] && str_contains((string)file_get_contents($wM('o-nas.html')), 'Novozámocká 70'), (string)$e);
$e = Zmena::vratit($idKF); $r = Zmena::priprav(); $e2 = $r['chyby'] ? 'náhľad' : Zmena::zverejni();
t('Kontakt a firma: Vrátiť v Histórii – stará adresa, obrázky a spôsoby platby späť, stránky ako pred zmenou', $e === null && $e2 === null && $str3() === $preKF && Zmena::zive()['firma']['platby'] === $D['firma']['platby'], (string)$e . (string)$e2 . implode(' | ', $r['chyby']));
$pr = Kontakt::pary(['majitel' => 'Ing. Mário Richtárik - Stavebniny', 'mesto' => '949 05 Nitra, Horné Krškany'], ['majitel' => 'Ing. Mário Richtárik - Stavebniny s.r.o.', 'mesto' => '949 01 Nitra']);
t('Kontakt::pary: názov firmy aj s dlhou pomlčkou, mesto aj bez PSČ a s pomlčkou, samotné mesto nie', in_array(['Ing. Mário Richtárik – Stavebniny', 'Ing. Mário Richtárik – Stavebniny s.r.o.'], $pr, true) && in_array(['Nitra – Horné Krškany', 'Nitra'], $pr, true)
  && in_array(['949 05 Nitra, Horné Krškany', '949 01 Nitra'], $pr, true) && !array_filter($pr, fn($x) => $x[0] === 'Nitra')
  && Kontakt::nahrad('Ing. Mário Richtárik - Stavebniny, 949 05 Nitra, Horné Krškany; Nitra – Horné Krškany', $pr) === 'Ing. Mário Richtárik - Stavebniny s.r.o., 949 01 Nitra; Nitra'
  && Kontakt::nahrad(Kontakt::nahrad('Ing. Mário Richtárik - Stavebniny', $pr), $pr) === 'Ing. Mário Richtárik - Stavebniny s.r.o.');

// G. texty pre Google: stránka katalógu, úvod bez prípony, Kontakt s [otváracie hodiny], dĺžky
$D = Zmena::zive();
$g = fn(string $p, string $t, string $d) => Obsah::google($D, $p, ['titulok' => $t, 'popis' => $d]);
[$X, $e] = $g('katalog/stresne-okna.html', 'Strešné okná Velux a Fakro', 'Strešné okná v Nitre: Velux, Fakro a RoofLITE, výlezy, svetlíky a podkrovné schody. Poradíme s výberom a ponuku pripravíme zadarmo.');
Zmena::ulozKoncept($X, 'Texty pre Google'); $r = Zmena::priprav();
t('texty pre Google: stránka katalógu – náhľad len tej stránky, titulok s príponou, Rozdiel', $e === null && !$r['chyby'] && $r['zmenene'] === ['katalog/stresne-okna.html']
  && str_contains((string)Zmena::stagingSubor('katalog/stresne-okna.html'), '<!--s:meta--><title>Strešné okná Velux a Fakro | Stavebniny Richtárik Nitra</title>')
  && in_array('Ako ukáže Google: Strešné okná', Rozdiel::vety(Zmena::zive(), $X), true), (string)$e . implode(' | ', array_merge($r['chyby'], $r['zmenene'])));
Zmena::zahodKoncept();
[$X, $e] = $g('katalog/stresne-okna.html', 'Strešné okná Velux, Fakro a RoofLITE v Nitre a okolí', $D['texty']['stranky']['katalog/stresne-okna.html']['popis']);
t('texty pre Google: dlhý titulok (s príponou nad 60 znakov) odmietnutý vetou ako pri akcii (Seo::chyby)', $e === 'Názov pre Google je dlhý (najviac 31 znakov).', (string)$e);
[$X, $e] = $g('katalog/stresne-okna.html', 'Strešné okná', 'Krátky popis strešných okien v Nitre, ktorý nemá potrebnú dĺžku pre Google.');
t('texty pre Google: krátky popis odmietnutý (120 až 155 znakov)', $e !== null && str_contains($e, 'potrebných je 120 až 155'), (string)$e);
t('Seo::chyby: bez nadpisu a bez prípony (úvod) len dĺžky', Seo::chyby(str_repeat('a', 58), null, str_repeat('b', 130), false) === [] && count(Seo::chyby(str_repeat('a', 58), null, str_repeat('b', 130))) === 1);
[$X, $e] = $g('index.html', 'Stavebniny Richtárik Nitra: stavebný materiál, doprava', $D['texty']['stranky']['index.html']['popis']);
t('texty pre Google: úvod bez prípony („| Stavebniny…“ sa nepridá)', $e === null && Vykreslenie::meta_vm($DKz($X), 'index.html')['titulok'] === 'Stavebniny Richtárik Nitra: stavebný materiál, doprava', (string)$e);
$kd = 'Stavebniny Richtárik, Novozámocká 62/68, Nitra – Horné Krškany. Otvorené [otváracie hodiny]. Poradíme, ponuka zadarmo.';
[$X, $e] = $g('kontakt.html', 'Kontakt a otváracie hodiny', $kd);
t('texty pre Google: Kontakt – [otváracie hodiny] sa uloží ako premenná, popis z hodín, kratšia náhrada zmizne', $e === null && str_contains($X['firma']['kontakt_popis'], '{hodiny_veta}') && !isset($X['firma']['kontakt_popis_kratky'])
  && str_contains(Vykreslenie::meta_vm($DKz($X), 'kontakt.html')['popis'], Typografia::txt(Vykreslenie::hodiny_veta($X))), (string)$e . ' ' . ($X['firma']['kontakt_popis'] ?? ''));
[$X, $e] = $g('kontakt.html', 'Kontakt a hodiny predajne', Caste::naSlova('x') . strtr($D['firma']['kontakt_popis'], ['{hodiny_veta}' => '[otváracie hodiny]']));
t('texty pre Google: titulok stránky s titulkom v konštantách (Kontakt) sa uloží do textov stránok', $e === null || str_contains((string)$e, 'znakov'), (string)$e);
[$X, $e] = $g('akcie/index.html', 'Akcie na stavebný materiál', 'Akcie {x} na materiál');
t('texty pre Google: znaky { } v popise odmietnuté', $e !== null, (string)$e);
[$X, $e] = $g('akcie/x.html', 'Akcia', str_repeat('Akcia na materiál. ', 8));
t('texty pre Google: stránka akcie (má vlastné texty) tu odmietnutá', $e === 'Pri tejto stránke sa v správe nedá upraviť, ako ju ukáže Google.', (string)$e);

// H. staršia záloha spred prípravy verzie 4 (zmena hodín): po vrátení ostanú údaje nových častí, stránky sa vykreslia
$naMig2();
$den = []; foreach ([1, 2, 3, 4, 5] as $d) $den[$d] = ['otvorene' => 1, 'od' => '07:00', 'do' => '16:00']; $den[6] = ['otvorene' => 1, 'od' => '07:00', 'do' => '11:00'];
[$H] = Ulohy::hodiny(Zmena::zive(), ['den' => $den]); [$e0] = $zverejniM($H, 'Hodiny pred prípravou verzie 4');
$idH = Zmena::zalohy()[0]['id'];
t('vrátenie staršej zálohy (verzia 4): zmena hodín pred prípravou zverejnená', $e0 === null && str_contains(implode(' ', Zmena::zalohy()[0]['zmeny']), 'Otváracie hodiny'), (string)$e0);
Migracia::automaticky();
$D4 = Zmena::zive();
$e = Zmena::vratit($idH); $r = Zmena::priprav(); $e2 = $r['chyby'] ? 'náhľad' : Zmena::zverejni();
$D5 = Zmena::zive();
t('vrátenie staršej zálohy spred prípravy verzie 4: vety v katalógu, texty pre Google, spôsoby platby a časti stránok ostanú, web = údaje', $e === null && $e2 === null && $D5['texty']['katalog_lede'] === $D4['texty']['katalog_lede']
  && $D5['texty']['stranky'] === $D4['texty']['stranky'] && $D5['firma']['platby'] === $D4['firma']['platby'] && $D5['stranky'] === $D4['stranky'] && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'],
  (string)$e . (string)$e2 . implode(' | ', $r['chyby']));
// H2. staršia záloha spred prípravy so zmenou telefónu (stará správa zmenila telefón, potom aktualizácia): texty doplnené
//     z terajších údajov (popis stránky 404 z prípravy) dostanú telefón zo zálohy ako celý web, inak web ≠ údaje
//     a ďalšie zverejnenie by na stránku 404 vrátilo terajší telefón; to isté novinka pridaná po zálohe (ostane skrytá)
$naMig2();
$F0 = Zmena::zive()['firma'];
[$K, $e0] = Obsah::kontakt(Zmena::zive(), ['mobil' => '0905 111 333', 'pevna' => $F0['pevna'], 'email' => $F0['email']]);
[$e1] = $e0 !== null ? [$e0] : $zverejniM($K, 'Telefón pred prípravou verzie 4');
$idT = Zmena::zalohy()[0]['id'];
Migracia::automaticky();
[$N, $e3] = Obsah::novinka(Zmena::zive(), null, ['nazov' => 'Novinka po zmene telefónu', 'popis' => 'Nová novinka, objednávky na čísle 0905 111 333 každý pracovný deň.', 'text' => 'Volajte 0905 111 333.'], []);
[$e4] = $e3 !== null ? [$e3] : $zverejniM($N, 'Novinka po zmene telefónu');
$p404 = (string)(Zmena::zive()['texty']['stranky']['404.html']['popis'] ?? '');
$e = Zmena::vratit($idT); $r = Zmena::priprav(); $e2 = $r['chyby'] ? 'náhľad' : Zmena::zverejni();
$D6 = Zmena::zive(); $st6 = Zmena::stavWebu();
t('vrátenie staršej zálohy so zmenou telefónu: popis stránky 404 a skrytá novinka pridaná po zálohe majú telefón zo zálohy, web = údaje',
  $e1 === null && $e4 === null && str_contains($p404, '0905 111 333') && $e === null && $e2 === null && str_contains((string)($D6['texty']['stranky']['404.html']['popis'] ?? ''), $F0['mobil'])
  && !str_contains(json_encode($D6, JSON_UNESCAPED_UNICODE), '0905 111 333') && !$st6['rozdielne'] && !$st6['chybajuce'],
  json_encode([$e0, $e1, $e3, $e4, $p404, $e, $e2, $r['chyby'], $st6['rozdielne'], $st6['chybajuce']], JSON_UNESCAPED_UNICODE));

// I. vrátenie prípravy verzie 4 (najnovšia): stránky a údaje ako pred ňou (letáky zo stránky Akcie zmiznú), schéma 2; Pripraviť znova
$naMig2();
// index hľadania na živom webe je z času pred prípravou: pri Akciovom letáku bez letákov zo stránky Akcie
$ixPred = Zmena::indexPoPriprave(Zmena::sKonstantami(Zmena::zive()), fn(string $p) => is_file($wM($p)) ? (string)file_get_contents($wM($p)) : '');
if ($ixPred !== null) file_put_contents($wM('assets/index.json'), $ixPred);
$ixPredB = (string)file_get_contents($wM('assets/index.json'));
$letakX = fn(string $ix) => array_values(array_filter((array)json_decode($ix, true), fn($x) => ($x['p'] ?? '') === 'letak.html'))[0]['x'] ?? '';
$pred = $vsetkyStr(); $predD = Zmena::zive();
Migracia::automaticky();
$ixPo = (string)file_get_contents($wM('assets/index.json'));
t('príprava verzie 4: index hľadania pri Akciovom letáku už pozná letáky zo stránky Akcie (ostatné záznamy bez zmeny), náhľad bez zmeny nič nemení',
  $ixPred !== null && !str_contains($letakX($ixPredB), 'Blachotrapez') && str_contains($letakX($ixPo), 'Leták akcie: krytina Blachotrapez')
  && array_values(array_filter((array)json_decode($ixPo, true), fn($x) => $x['p'] !== 'letak.html')) === array_values(array_filter((array)json_decode($ixPredB, true), fn($x) => $x['p'] !== 'letak.html'))
  && (function () { Zmena::ulozKoncept(Zmena::zive(), 'Skúška'); $r = Zmena::priprav(); Zmena::zahodKoncept(); return !$r['chyby'] && !$r['zmenene']; })());
$poI = $str3();
$idM4 = Zmena::zalohy()[0]['id'];
$e = Zmena::vratit($idM4);
$rk = Migracia::riadokKontroly();
t('vrátenie prípravy verzie 4: index hľadania ako pred ňou', (string)file_get_contents($wM('assets/index.json')) === $ixPredB);
t('vrátenie prípravy verzie 4: všetky stránky bajtovo ako pred ňou, údaje bez nových polí, schéma 2, stav vrátená', $e === null && $vsetkyStr() === $pred && !isset(Zmena::zive()['texty']['stranky']) && !isset(Zmena::zive()['firma']['platby'])
  && Migracia::stav()['schema'] === 2 && Migracia::stav()['stav'] === 'vratena' && str_contains(implode(' ', Zmena::zalohy()[0]['zmeny']), 'Znova sa nedajú upravovať: vety v katalógu'), (string)$e);
t('vrátenie prípravy verzie 4: kontrola servera vymenuje, čo sa nedá upravovať, a ponúkne Pripraviť znova', str_contains($rk[1], 'názvy a popisy stránok pre Google') && str_contains($rk[1], 'vety v katalógu') && str_contains($rk[1], 'staršie letáky') && !str_contains($rk[1], 'zľavy') && $rk[2] === 'Pripraviť znova', $rk[1]);
$r = Migracia::spusti(true);
t('Pripraviť znova po vrátení: stránky znova pripravené (rovnaké ako po prvej príprave)', $r['stav'] === 'hotova' && $str3() === $poI, json_encode($r['zle'] ?? null, JSON_UNESCAPED_UNICODE));

// J. pokazené stránky: celá stránka ostane bez zmeny (aj bez textov pre Google), ostatné sa pripravia; Skúsiť znova
$naMig2();
$lk = (string)file_get_contents($wM('letak.html')); $kt = (string)file_get_contents($wM('kontakt.html')); $kos = (string)file_get_contents($wM('katalog/kominove-systemy.html'));
file_put_contents($wM('letak.html'), str_replace('<h2 class="sh rv"><span class="dr"><span>Reklama</span></span></h2>', '<h2 class="sh rv"><span class="dr"><span>Reklama</span></span></h2><iframe src="x"></iframe>', $lk));
file_put_contents($wM('kontakt.html'), str_replace('<br>Nákup na splátky (Quatro)', '<br><b>Nákup na splátky</b>', $kt));
file_put_contents($wM('katalog/kominove-systemy.html'), str_replace('alt="Leták Schiedel – jarná akcia" loading="lazy" decoding="async" width="120"', 'alt="Leták Schiedel – jarná akcia" loading="eager" decoding="async" width="120"', $kos));
$lk2 = (string)file_get_contents($wM('letak.html')); $kt2 = (string)file_get_contents($wM('kontakt.html')); $kos2 = (string)file_get_contents($wM('katalog/kominove-systemy.html'));
Migracia::automaticky();
$kr = Migracia::stav()['migracia']['kroky'];
t('pokazené stránky (Akciový leták, Kontakt, Komínové systémy) ostali bajtovo, aj bez oblasti meta a viet v katalógu', file_get_contents($wM('letak.html')) === $lk2 && file_get_contents($wM('kontakt.html')) === $kt2 && file_get_contents($wM('katalog/kominove-systemy.html')) === $kos2
  && array_column($kr['letak-casti']['zle'], 'stranka') === ['letak.html'] && array_column($kr['kontakt-platby']['zle'], 'stranka') === ['kontakt.html'] && array_column($kr['kat-obr']['zle'], 'stranka') === ['katalog/kominove-systemy.html']
  && !in_array('katalog/kominove-systemy.html', $kr['kat-lede']['ok'], true) && !in_array('katalog/kominove-systemy.html', $kr['meta']['ok'], true) && count($kr['meta']['ok']) === 50 && count($kr['kat-lede']['ok']) === 14,
  json_encode(array_map(fn($k) => [count($k['ok']), array_column($k['zle'], 'stranka')], $kr), JSON_UNESCAPED_UNICODE));
$st = Zmena::stavWebu(); $rk = Migracia::riadokKontroly();
t('pokazené stránky: kontrola servera ich vymenuje s dôvodom a ponúkne Skúsiť znova, web = údaje', $rk[0] === 'upozornenie' && str_contains($rk[1], 'letak.html') && str_contains($rk[1], 'kontakt.html') && str_contains($rk[1], 'katalog/kominove-systemy.html')
  && $rk[2] === 'Skúsiť znova' && !$st['rozdielne'] && !$st['chybajuce'], $rk[1] . ' | ' . implode(', ', array_merge($st['rozdielne'], $st['chybajuce'])));
$den2 = $den; $den2[6] = ['otvorene' => 1, 'od' => '07:00', 'do' => '12:30'];
$T = Ulohy::hodiny(Zmena::zive(), ['den' => $den2])[0]; [$e, $r] = $zverejniM($T, 'Hodiny pri pokazených stránkach');
t('pokazené stránky: zmena hodín sa zverejní aj na nich (nové oblasti sa nečakajú)', $e === null && in_array('letak.html', $r['zmenene'], true) && in_array('kontakt.html', $r['zmenene'], true), (string)$e . implode(' | ', $r['chyby']));

// K. stránka znova nahratá zo staršieho balíka (bez nových oblastí): pri ďalšom otvorení sa pripraví znova len o značky
$naMig2();
$sok = (string)file_get_contents($wM('katalog/stresne-okna.html'));
Migracia::automaticky();
file_put_contents($wM('katalog/stresne-okna.html'), $sok);
t('stará stránka katalógu bez viet a textov pre Google: príprava sa má spustiť znova', Migracia::stav()['treba'] && Migracia::stratenaOblast(Migracia::stav()['migracia']) === 'katalog/stresne-okna.html');
Migracia::automaticky();
$t2 = (string)file_get_contents($wM('katalog/stresne-okna.html'));
t('stará stránka katalógu: pripravená znova len o značky kat-lede a meta, História to povie', preg_replace($ZN4, '', $t2) === $sok && substr_count($t2, '<!--s:kat-lede-->') === 1 && substr_count($t2, '<!--s:meta-->') === 1
  && str_contains(implode(' ', Zmena::zalohy()[0]['zmeny']), 'Stránky nahraté zo staršej verzie webu sú znova pripravené: Stránka Strešné okná') && !Migracia::stav()['treba']);

echo "Oprava 4, základy: vlny prípravy, reťazové vrátenie, pravidlá oblastí, krok s mapou bajtov, rozšírenia blokov, katalog.json\n";
// Správa má v prevádzke vlny prípravy 4, 5 a 6. Postup cez viac vĺn sa skúša so skutočnými vlnami 5 (vrch stránok
// prevezme staršie oblasti viet pod nadpisom, údaje vnorené vedľa textov pre Google) a 6 (katalóg, päta všetkých stránok)
// a s dvoma skúšobnými vlnami 7 a 8 (sprava/testy/skusobne-vlny.php): obalia statickú časť novou oblasťou, obsah uložia do
// údajov a dajú sa vrátiť.
// Správa opravy 3 (pozná len vlnu 4) je Migracia::$poVlnu = 4.
require_once __DIR__ . '/skusobne-vlny.php';
require_once "$WEB/sprava/obrazovky/bloky.php";   // bf(): hodnota poľa formulára bloku
if (Zmena::koncept()) Zmena::zahodKoncept();
// tri stránky, ktoré predošlá časť zámerne pokazila (pokazené stránky, časť J), sa vrátia do pôvodného tvaru
foreach ([['letak.html', '<iframe src="x"></iframe>', ''], ['kontakt.html', '<br><b>Nákup na splátky</b>', '<br>Nákup na splátky (Quatro)'],
          ['katalog/kominove-systemy.html', 'alt="Leták Schiedel – jarná akcia" loading="eager"', 'alt="Leták Schiedel – jarná akcia" loading="lazy"']] as [$pp, $zle4, $dobre4])
    file_put_contents($wM($pp), str_replace($zle4, $dobre4, (string)file_get_contents($wM($pp))));
// snímka celého webu a údajov a návrat k nej (každý scenár začína z rovnakého stavu); História sa medzi scenármi čistí
$snimka4 = function () use ($WEB): array {
    $o = ['w' => [], 'd' => []];
    foreach (array_merge(Kontrola::vsetkyStranky(), ['assets/index.json', 'sitemap.xml']) as $p) $o['w'][$p] = (string)file_get_contents("$WEB/$p");
    foreach (glob(Nastavenie::d('data/*.json')) as $f) $o['d'][basename($f)] = (string)file_get_contents($f);
    return $o;
};
$obnov4 = function (array $sn) use ($WEB): void {
    if (Zmena::koncept()) Zmena::zahodKoncept();
    foreach ($sn['w'] as $p => $t) file_put_contents("$WEB/$p", $t);
    foreach (glob(Nastavenie::d('data/*.json')) as $f) if (!isset($sn['d'][basename($f)])) unlink($f);
    foreach ($sn['d'] as $m => $t) file_put_contents(Nastavenie::d("data/$m"), $t);
    Ulozisko::zmazStrom(Nastavenie::d('zalohy')); @mkdir(Nastavenie::d('zalohy'), 0700);
    @unlink(Nastavenie::d('oznam.json'));
    Migracia::$casVlny = null; KrokSkuska::$volania = [];
};
$str4 = fn(): array => $snimka4()['w'];
// správa po vlnu $po (null = všetky vlny v prevádzke, 4 = správa opravy 3), skúšobné vlny $ktore (z 7, 8) a ich oblasti v
// oblasti.json kópie – kód a zoznam oblastí idú na web vždy spolu
$oblOrig = (string)file_get_contents("$WEB/sprava/kostry/oblasti.json");
$vlny4 = function (?int $po, array $ktore = []) use ($WEB, $oblOrig): array {
    if ($ktore) skusobne_vlny_zapni($ktore); else { $c = Migracia::$casVlny; skusobne_vlny_vypni(); Migracia::$casVlny = $c; }
    Migracia::$poVlnu = $po;
    file_put_contents("$WEB/sprava/kostry/oblasti.json", $oblOrig);
    return $ktore ? skusobne_oblasti($WEB, false, $ktore) : [];
};
$hlavaD = fn(array $D, string $p) => $D['texty']['stranky'][$p]['hlava'] ?? null;
$bezPaty = fn(?string $t) => $t === null ? null : str_replace(['<!--s:pata-katalog-->', '<!--/s:pata-katalog-->'], '', $t);   // stĺpec Katalóg v päte z vlny 6
// pri chybe: prvé miesto, kde sa stránka líši od vykreslenia z údajov (stavWebu rozdielne)
$rozdielWebu = function (array $st): string {
    foreach ($st['rozdielne'] ?? [] as $p) {
        $t = (string)@file_get_contents(Nastavenie::w($p)); $n = Vykreslenie::prepis($t, $p, Zmena::sKonstantami(Zmena::zive()));
        $i = strspn($t ^ $n, "\0");
        return "$p @$i web: " . substr($t, max(0, $i - 200), 320) . ' ||| údaje: ' . substr($n, max(0, $i - 200), 320);
    }
    return '';
};
$verzia4 = fn(): int => (int)(Migracia::stav()['migracia']['verzia'] ?? 0);
$vlnyH = fn(): array => array_map(fn($m) => ($m['druh'] ?? 'zverejnenie') . ':' . ($m['vlna'] ?? ''), Zmena::zalohy());
$bezTest = fn(string $t): string => preg_replace('/<!--\/?s:test-[a-z]+-->/', '', $t);
$hl = fn(string $t): string => (preg_match('#<!--s:hlava-stranky-->.*?<!--/s:hlava-stranky-->#s', $t, $m) ? $m[0] : '');
$castO = fn(string $t, string $id): ?string => preg_match('#<!--s:' . preg_quote($id, '#') . '-->(.*?)<!--/s:' . preg_quote($id, '#') . '-->#s', $t, $m) ? $m[1] : null;
$hodiny4 = function (string $soDo) { $d = []; foreach ([1, 2, 3, 4, 5] as $x) $d[$x] = ['otvorene' => 1, 'od' => '07:00', 'do' => '16:00']; $d[6] = ['otvorene' => 1, 'od' => '07:00', 'do' => $soDo]; return Ulohy::hodiny(Zmena::zive(), ['den' => $d])[0]; };

// ---------- A. pravidlá oblastí: čo sa na stránke čaká v každom medzistave (ocakavane) ----------
Migracia::$testoveVlny = [9 => ['nazov' => 'pravidlá', 'kroky' => [], 'oblasti' => ['ld-omrvinky' => '#^katalog/#', 'hlava-stranky' => null, 'kat-bocny' => '#^katalog/#', 'kat-obsah' => '#^katalog/#',
    'kat-podstranky' => '#^katalog/#', 'novinky-kat' => '#^katalog/[^/]+/#', 'kat-cta' => '#^katalog/#', 'pata-katalog' => null],
    'nahradene' => ['hlava-stranky' => ['sluzby-lede', 'zlava-lede', 'novinky-lede', 'letak-lede', 'kat-lede'], 'kat-obsah' => ['kat-obr-571']]]];
$zn = fn(array $ids): string => implode("\n", array_map(fn($i) => "<!--s:$i-->x<!--/s:$i-->", $ids));
$katPo6 = ['meta', 'ld-omrvinky', 'hlava-stranky', 'kat-bocny', 'kat-obsah', 'kat-podstranky', 'v-akcii', 'novinky-kat', 'kat-cta', 'pata-katalog', 'hodiny-pata', 'pata-grafika'];
$kp = 'katalog/kominove-systemy.html';
t('očakávané oblasti: stránka katalógu pred vlnou 4 (bez viet, bez textov pre Google)', Migracia::ocakavane($katPo6, $zn(['v-akcii', 'novinky-kat', 'hodiny-pata', 'pata-grafika']), $kp) === ['v-akcii', 'novinky-kat', 'hodiny-pata', 'pata-grafika']);
t('očakávané oblasti: stránka katalógu po vlne 4 (staré oblasti kat-lede a kat-obr-571 namiesto nových)', Migracia::ocakavane($katPo6, $zn(['meta', 'kat-lede', 'kat-obr-571', 'v-akcii', 'novinky-kat', 'hodiny-pata', 'pata-grafika']), $kp)
  === ['meta', 'kat-lede', 'kat-obr-571', 'v-akcii', 'novinky-kat', 'hodiny-pata', 'pata-grafika'], implode(',', Migracia::ocakavane($katPo6, $zn(['meta', 'kat-lede', 'kat-obr-571', 'v-akcii', 'novinky-kat', 'hodiny-pata', 'pata-grafika']), $kp)));
t('očakávané oblasti: stránka katalógu po vlne 6 (všetky nové, prevzaté sa už nečakajú)', Migracia::ocakavane($katPo6, $zn($katPo6), $kp) === $katPo6);
t('očakávané oblasti: kategória bez svojej oblasti novinky-kat je stále chyba (smie chýbať len na stránke značky)', in_array('novinky-kat', Migracia::ocakavane($katPo6, $zn(['meta', 'kat-lede', 'v-akcii', 'hodiny-pata', 'pata-grafika']), $kp), true));
t('očakávané oblasti: stránka značky bez novinky-kat prejde', Migracia::ocakavane($katPo6, $zn(['meta', 'v-akcii', 'hodiny-pata', 'pata-grafika']), 'katalog/stresne-okna/fakro.html') === ['meta', 'v-akcii', 'hodiny-pata', 'pata-grafika']);
$akIds = ['meta', 'ld-omrvinky', 'hlavicka', 'akcia-telo', 'akcie-bocny', 'hodiny-pata', 'pata-grafika'];
t('očakávané oblasti: stránka akcie bez ld-omrvinky je stále chyba (oblasť smie chýbať len v katalógu)', Migracia::ocakavane($akIds, $zn(array_diff($akIds, ['ld-omrvinky'])), 'akcie/porfix.html') === $akIds
  && Migracia::ocakavane(['meta', 'hlava-stranky', 'sluzby-polozky'], $zn(['meta', 'sluzby-lede', 'sluzby-polozky']), 'sluzby.html') === ['meta', 'sluzby-lede', 'sluzby-polozky']
  && Migracia::ocakavane(['meta', 'hlava-stranky', 'onas-text'], $zn(['meta', 'onas-text']), 'o-nas.html') === ['meta', 'onas-text']);
// stránka, ktorej starú oblasť prevzala nová, nie je „nahratá zo staršieho balíka“ (príprava by sa inak spúšťala dookola)
$pd = 'katalog/dlazby.html'; $td = (string)file_get_contents($wM($pd));
$maLede = str_contains($td, '<!--s:kat-lede-->');
$mk = ['kroky' => ['kat-lede' => ['ok' => [$pd], 'zle' => []]]];
file_put_contents($wM($pd), str_replace(['<!--s:kat-lede-->', '<!--/s:kat-lede-->'], ['<!--s:hlava-stranky-->', '<!--/s:hlava-stranky-->'], $td));
$s1 = Migracia::stratenaOblast($mk);
// oblasť, ktorá kat-lede neprevzala (skúšobná kat-obsah prevzala len kat-obr-571)
file_put_contents($wM($pd), str_replace(['<!--s:kat-lede-->', '<!--/s:kat-lede-->'], ['<!--s:kat-obsah-->', '<!--/s:kat-obsah-->'], $td));
$s2 = Migracia::stratenaOblast($mk);
Migracia::$testoveVlny = [];
file_put_contents($wM($pd), $td);
t('stratená oblasť: stránka s oblasťou, ktorá starú prevzala, sa neráta; bez prevzatia sa ráta', $maLede && $s1 === null && $s2 === $pd && Migracia::stratenaOblast($mk) === null, json_encode([$maLede, $s1, $s2]));
$vlny4(null);
t('vlny v prevádzke: vlny 4, 5 a 6, verzia ' . Migracia::VERZIA . ', žiadne skúšobné vlny ani oblasti, čas na ďalšiu vlnu 5 s', Migracia::vlny() === Migracia::VLNY && Migracia::verzia() === Migracia::VERZIA && Migracia::VERZIA === 6
  && array_keys(Migracia::VLNY) === [4, 5, 6] && Migracia::$testoveVlny === [] && Vykreslenie::$testoveOblasti === [] && Migracia::CAS_VLNY === 5.0 && Migracia::$casVlny === null && count(Migracia::kroky()) === count(Migracia::VLNA_KROKU)
  && count(array_filter(Migracia::kroky(), fn($k) => Migracia::vlnaKroku($k->id()) === 5)) === 6 && count(array_filter(Migracia::kroky(), fn($k) => Migracia::vlnaKroku($k->id()) === 6)) === 4
  && !array_filter(Migracia::kroky(), fn($k) => !in_array(Migracia::vlnaKroku($k->id()), [4, 5, 6], true))
  && Migracia::dalsiaVlna(0) === 4 && Migracia::dalsiaVlna(3) === 4 && Migracia::dalsiaVlna(4) === 5 && Migracia::dalsiaVlna(5) === 6 && Migracia::dalsiaVlna(6) === null);
$vlny4(4);
t('správa opravy 3 (len vlna 4): kroky vlny 5 nebežia', Migracia::verzia() === 4 && !array_filter(Migracia::kroky(), fn($k) => Migracia::vlnaKroku($k->id()) !== 4) && Migracia::dalsiaVlna(4) === null);

// ---------- B. S1 (web so starou správou): všetky vlny v jednej požiadavke ----------
$naMig();
$oblZmenene = $vlny4(null, [7, 8]);
$S1 = $snimka4();
$pred = $str4(); $h0 = count(Zmena::zalohy());
t('skúšobné vlny: 5 vĺn (4 až 8), oblasti doplnené do oblasti.json dvoch stránok, web pred prípravou = údaje', array_keys(Migracia::vlny()) === [4, 5, 6, 7, 8] && Migracia::verzia() === 8 && $oblZmenene === ['index.html', 'galeria/index.html']
  && Migracia::stav()['treba'] && !Zmena::stavWebu()['chybajuce'] && !Zmena::stavWebu()['rozdielne'], implode(', ', array_merge($oblZmenene, Zmena::stavWebu()['chybajuce'], Zmena::stavWebu()['rozdielne'])));
$obnov4($S1); $vlny4(null, [7, 8]);
$r = Migracia::automaticky();
$po = $str4(); $z = Zmena::zalohy();
t('S1: prvé otvorenie pripraví všetky vlny v jednej požiadavke (rýchly stroj), bez obrazovky Pripravujem', $r['bezala'] === 5 && !$r['pokracuje'] && $verzia4() === 8 && Migracia::stav()['stav'] === 'hotova' && !Migracia::stav()['treba'], json_encode($r));
t('S1: každá vlna je jeden záznam Histórie so svojím menom a číslom vlny', $vlnyH() === ['migracia:8', 'migracia:7', 'migracia:6', 'migracia:5', 'migracia:4'] && $z[4]['popis'] === [Migracia::POPIS]
  && $z[3]['popis'] === [Migracia::POPIS . ': ' . Migracia::VLNY[5]] && $z[2]['popis'] === [Migracia::POPIS . ': ' . Migracia::VLNY[6]] && $z[1]['popis'] === [Migracia::POPIS . ': skúška: menu na úvode'] && $z[0]['popis'] === [Migracia::POPIS . ': skúška: päta galérie']
  && str_contains(implode(' ', $z[3]['zmeny']), KrokHlavaStranky::VETA) && str_contains(implode(' ', $z[3]['zmeny']), KrokGaleriaAlbumy::VETA) && str_contains(implode(' ', $z[2]['zmeny']), KrokKatalog::VETA) && str_contains(implode(' ', $z[1]['zmeny']), 'Skúška: menu na úvode')
  && !str_contains(implode(' ', $z[3]['zmeny']), 'Staré novinky'), json_encode([$vlnyH(), array_column($z, 'popis')], JSON_UNESCAPED_UNICODE));
t('S1: mimo značiek je každá stránka do bajtu ako pred prípravou (okrem letákov na Akciovom letáku z vlny 4)', !array_filter(array_keys($pred), fn($p) => str_ends_with($p, '.html') && $p !== 'letak.html' && Vykreslenie::bez_znaciek($po[$p]) !== Vykreslenie::bez_znaciek($pred[$p])));
$st = Zmena::stavWebu();
t('S1: web = údaje, žiadne chýbajúce značky; vrch stránky prevzal sluzby-lede', !$st['rozdielne'] && !$st['chybajuce'] && !str_contains($po['sluzby.html'], 'sluzby-lede') && substr_count($po['sluzby.html'], '<!--s:hlava-stranky-->') === 1
  && substr_count($po['index.html'], '<!--s:test-pas-->') === 1 && substr_count($po['galeria/index.html'], '<!--s:test-vrch-->') === 1 && substr_count($po['galeria/index.html'], '<!--s:galeria-albumy-->') === 1
  && substr_count($po['index.html'], '<!--s:uvod-sluzby-->') === 1 && substr_count($po['index.html'], '<!--s:kat-dlazdice-->') === 1 && substr_count($po['index.html'], '<!--s:uvod-znacky-->') === 1
  && substr_count($po['katalog/murovaci-material/ytong.html'], '<!--s:kat-obsah-->') === 1 && substr_count($po['galeria/index.html'], '<!--s:pata-katalog-->') === 1, implode(', ', array_merge($st['rozdielne'], $st['chybajuce'])) . ' ' . $rozdielWebu($st));
$Dz = Zmena::zive();
t('S1: údaje nových oblastí sú vnorené vedľa textov pre Google a na vrchu textov', isset($Dz['texty']['stranky']['doprava.html']['titulok']) && is_array($hlavaD($Dz, 'doprava.html')) && ($hlavaD($Dz, 'doprava.html')['h1'] ?? '') !== ''
  && count(array_filter($Dz['texty']['stranky'], fn($s) => isset($s['hlava']))) === 10 && str_starts_with((string)($Dz['texty']['test_pas'] ?? ''), '<nav class="nav"') && isset($Dz['texty']['test_vrch'])
  && is_array($Dz['texty']['uvod_sluzby'] ?? null) && !empty($Dz['galeria']['dalsie_albumy']) && count(Vykreslenie::katalog($Dz)['stranky'] ?? []) === 42
  && count(array_filter(Vykreslenie::katalog($Dz)['stranky'] ?? [], fn($s) => isset($s['bloky']))) === 42 && count(Vykreslenie::katalog($Dz)['uvod']['znacky_pas'] ?? []) === 27, json_encode($hlavaD($Dz, 'doprava.html'), JSON_UNESCAPED_UNICODE));
$oz = Zmena::oznam();
t('S1: jeden oznam na Domove za všetky vlny, vety sa pridávajú, záverečná veta raz', is_array($oz) && $oz[0] === 'ok' && str_contains($oz[1], 'Správa je aktualizovaná. Staré novinky') && substr_count($oz[1], KrokHlavaStranky::OZNAM) === 1 && substr_count($oz[1], KrokKatalog::OZNAM) === 1
  && str_contains($oz[1], 'menu na úvode (skúška)') && str_contains($oz[1], 'päta stránky Galéria (skúška)') && substr_count($oz[1], 'Správa je aktualizovaná') === 1
  && substr_count($oz[1], 'na webe nič nezmenilo.') === 1 && str_ends_with($oz[1], 'Inak sa na webe nič nezmenilo.') && Zmena::oznam() === null, (string)($oz[1] ?? ''));
$rk = Migracia::riadokKontroly();
t('S1: kontrola servera Hotovo N z N', $rk[0] === 'ok' && (bool)preg_match('/^Hotovo: (\d+) z \1 strán/u', $rk[1]) && $rk[2] === null, $rk[1]);
$s0 = $snimka4(); $h1 = count(Zmena::zalohy()); KrokSkuska::$volania = [];
$r = Migracia::automaticky(); $r2 = Migracia::spusti(false);
t('druhé prihlásenie nič nezapíše (žiadny súbor, žiadny záznam Histórie, žiadny krok)', $r['bezala'] === 0 && !$r['pokracuje'] && $r2['stav'] === 'bez-zmeny' && $snimka4() === $s0 && count(Zmena::zalohy()) === $h1 && KrokSkuska::$volania === []);
$PO = $str4();   // stránky po všetkých vlnách (porovnanie v ďalších scenároch)

// ---------- C. pomalý server: jedna vlna na jedno otvorenie, obrazovka Pripravujem ----------
$obnov4($S1); $vlny4(null, [7, 8]); Migracia::$casVlny = 0.0;
$kroky = []; $casy = [];
for ($i = 0; $i < 6; $i++) { $t0 = microtime(true); $r = Migracia::automaticky(); $casy[] = round(microtime(true) - $t0, 2); $kroky[] = [$r['bezala'], $r['pokracuje'], $r['krok'], $r['z'], $verzia4()]; }
t('CAS_VLNY = 0: jedna vlna na jedno otvorenie, obrazovka Pripravujem krok 2 až 5 z 5, potom koniec a nič ďalšie', $kroky === [[1, true, 2, 5, 4], [1, true, 3, 5, 5], [1, true, 4, 5, 6], [1, true, 5, 5, 7], [1, false, 0, 5, 8], [0, false, 0, 5, 8]], json_encode($kroky));
t('každá vlna sama trvá menej než 8 s (limit pre starý server IIS je 30 s na požiadavku; ďalšia vlna sa začne len do 5 s)', max($casy) < 8.0 && Migracia::CAS_VLNY + 8.0 < 30, 'časy vĺn v sekundách: ' . implode(', ', $casy));
echo '       časy vĺn (s): ' . implode(', ', array_slice($casy, 0, 5)) . "\n";
t('CAS_VLNY = 0: výsledok je do bajtu rovnaký ako pri všetkých vlnách naraz, v Histórii 5 záznamov', $str4() === $PO && $vlnyH() === ['migracia:8', 'migracia:7', 'migracia:6', 'migracia:5', 'migracia:4']);
$wf = (string)file_get_contents("$WEB/sprava/obrazovky/web.php") . (string)file_get_contents("$WEB/sprava/obrazovky/navigacia.php"); $ix = (string)file_get_contents("$WEB/sprava/index.php");
t('obrazovka Pripravujem: veta s krokom, sama sa načíta znova (meta refresh, bez JS), index.php ju ukáže len pri otvorení obrazovky', str_contains($wf, 'Pripravujem správu na novú verziu (krok ')
  && str_contains($wf, 'Nič netreba robiť, pokračuje sama.') && str_contains($wf, '<meta http-equiv="refresh" content="1">') && str_contains($ix, "if (\$priprava['pokracuje']) obrazovka_pripravujem(")
  && strpos($ix, '$priprava = Migracia::automaticky();') > strpos($ix, "Ui::chyba('Neznámy úkon.');"));

// ---------- D. S3 (web s opravou 3, vlna 4 hotová): bežia len nové vlny; vlna pridaná neskôr beží sama ----------
$obnov4($S1); $vlny4(4);
$r = Migracia::automaticky();
$po4 = $str4(); $nov4 = $strankyNov();
t('S3: so správou opravy 3 je hotová vlna 4 a nič ďalšie sa nečaká', $r['bezala'] === 1 && $verzia4() === 4 && !Migracia::stav()['treba'] && $vlnyH() === ['migracia:4']);
$S3 = $snimka4();
$vlny4(null, [7, 8]); KrokSkuska::$volania = []; Zmena::oznam();
$r = Migracia::automaticky(); $z = Zmena::zalohy();
t('S3: po nahratí novej správy bežia len nové vlny (4 záznamy), stránky noviniek (okrem päty) a údaje vlny 4 bez zmeny', $r['bezala'] === 4 && $verzia4() === 8 && $vlnyH() === ['migracia:8', 'migracia:7', 'migracia:6', 'migracia:5', 'migracia:4']
  && array_map($bezPaty, $strankyNov()) === array_map($bezPaty, $nov4) && $str4() === $PO && !str_contains(implode(' ', array_merge($z[0]['zmeny'], $z[1]['zmeny'], $z[2]['zmeny'], $z[3]['zmeny'])), 'novinky'), json_encode([$r, $vlnyH()]));
$kr = Migracia::stav()['migracia']['kroky'];
t('S3: kroky vlny 4 sa na hotových stránkach znova nespúšťajú; každý nový krok prešiel svoje stránky raz', KrokSkuska::$volania === [['skuska-pas', 'index.html'], ['skuska-galeria', 'galeria/index.html']]
  && count($kr['hlava-stranky']['ok']) === 10 && $kr['galeria-albumy']['ok'] === ['galeria/index.html'] && $kr['uvod-sluzby']['ok'] === ['index.html'] && $kr['sluzby-doprava']['ok'] === ['sluzby.html']
  && count($kr['fotky-stranok']['ok']) === 3 && count($kr['katalog']['ok']) === 43 && count($kr['pata-katalog']['ok']) === count(Zmena::subory(Zmena::zive())) && !array_filter(array_column($kr, 'zle')),
  json_encode([KrokSkuska::$volania, count($kr['hlava-stranky']['ok']), count($kr['fotky-stranok']['ok']), count($kr['katalog']['ok']), count($kr['pata-katalog']['ok']), count(Zmena::subory(Zmena::zive())), array_map(fn($x) => $x['zle'], $kr)], JSON_UNESCAPED_UNICODE));
$oz = Zmena::oznam();
t('S3: oznam hovorí len o nových častiach', is_array($oz) && str_contains($oz[1], KrokHlavaStranky::OZNAM) && str_contains($oz[1], 'menu na úvode (skúška)') && !str_contains($oz[1], 'Staré novinky') && str_ends_with($oz[1], 'Na webe sa nič nezmenilo.'), (string)($oz[1] ?? ''));
$obnov4($S3); $vlny4(null);
$r = Migracia::automaticky(); $a = [$r['bezala'], $verzia4(), count(Zmena::zalohy())];
$vlny4(null, [7]); KrokSkuska::$volania = [];
$r = Migracia::automaticky(); $b = [$r['bezala'], $verzia4(), count(Zmena::zalohy())]; $vol = KrokSkuska::$volania;
$vlny4(null, [7, 8]);
$r = Migracia::automaticky(); $c = [$r['bezala'], $verzia4(), count(Zmena::zalohy())];
t('vlna pridaná neskôr beží sama: 5 a 6 (vlny v prevádzke), potom len 7 (kroky vĺn 5 a 6 sa nespustia), potom len 8', $a === [2, 6, 2] && $b === [1, 7, 3] && $c === [1, 8, 4] && $vol === [['skuska-pas', 'index.html']] && $str4() === $PO, json_encode([$a, $b, $c, $vol]));
// stránka znova nahratá zo staršieho balíka (bez novej oblasti): starší krok sa spustí len na nej
$dp = (string)file_get_contents($wM('doprava.html'));
file_put_contents($wM('doprava.html'), str_replace(['<!--s:hlava-stranky-->', '<!--/s:hlava-stranky-->'], '', $dp));
KrokSkuska::$volania = []; $hz = count(Zmena::zalohy());
$tr = Migracia::stav()['treba']; $so = Migracia::stratenaOblast(Migracia::stav()['migracia']);
$r = Migracia::automaticky(); $zz = Zmena::zalohy();
t('stránka bez svojej oblasti (nahratá zo staršieho balíka): krok sa spustí len na nej, obalí ju znova a História to povie', $tr && $so === 'doprava.html' && KrokSkuska::$volania === []
  && (string)file_get_contents($wM('doprava.html')) === $dp && count($zz) === $hz + 1 && array_keys(array_filter($zz[0]['subory'], fn($s, $k) => str_starts_with($k, 'w:'), ARRAY_FILTER_USE_BOTH)) === ['w:doprava.html']
  && str_contains(implode(' ', $zz[0]['zmeny']), 'Stránky nahraté zo staršej verzie webu sú znova pripravené: Stránka Doprava') && !Migracia::stav()['treba'], json_encode([KrokSkuska::$volania, $zz[0]['zmeny']], JSON_UNESCAPED_UNICODE));

// S3-f: web s opravou 3, kde sa jedna stránka nepripravila: nová vlna ju skúsi znova (aj kroky vlny 4), ostatné idú ďalej
$obnov4($S1); $vlny4(4);
$ktDobra = (string)file_get_contents($wM('kontakt.html'));
file_put_contents($wM('kontakt.html'), str_replace('<br>Nákup na splátky (Quatro)', '<br><b>Nákup na splátky</b>', $ktDobra));
$ktZla = (string)file_get_contents($wM('kontakt.html'));
Migracia::automaticky(); Zmena::oznam();
$zle4 = array_column(Migracia::stav()['migracia']['kroky']['kontakt-platby']['zle'] ?? [], 'stranka');
$vlny4(null, [7, 8]); KrokSkuska::$volania = [];
$r = Migracia::automaticky(); Zmena::oznam();
$kr = Migracia::stav()['migracia']['kroky']; $rk = Migracia::riadokKontroly();
t('S3-f: stránka, ktorá sa v oprave 3 nepripravila, ostáva do bajtu aj po nových vlnách a kontrola servera ju vymenuje; nové vlny prebehnú', $ktZla !== $ktDobra && $zle4 === ['kontakt.html'] && $r['bezala'] === 4 && $verzia4() === 8
  && (string)file_get_contents($wM('kontakt.html')) === $ktZla && array_column($kr['kontakt-platby']['zle'], 'stranka') === ['kontakt.html'] && count($kr['hlava-stranky']['ok']) === 9 && !in_array('kontakt.html', $kr['hlava-stranky']['ok'], true) && $rk[2] === 'Skúsiť znova'
  && str_contains($rk[1], 'kontakt.html'), json_encode([$zle4, $r, $rk[1]], JSON_UNESCAPED_UNICODE));
$obnov4($S1); $vlny4(4);
file_put_contents($wM('kontakt.html'), $ktZla);
Migracia::automaticky(); Zmena::oznam();
file_put_contents($wM('kontakt.html'), $ktDobra);   // programátor stránku opravil, potom sa nahrala nová správa
$vlny4(null, [7, 8]);
$r = Migracia::automaticky(); Zmena::oznam();
$kr = Migracia::stav()['migracia']['kroky']; $tk = (string)file_get_contents($wM('kontakt.html'));
t('S3-f: opravenú stránku pripraví prvá nová vlna aj krokmi vlny 4 (spôsoby platby, texty pre Google); kontrola servera je v poriadku', $r['bezala'] === 4 && !$kr['kontakt-platby']['zle'] && in_array('kontakt.html', $kr['kontakt-platby']['ok'], true)
  && str_contains($tk, '<!--s:kontakt-platby-->') && str_contains($tk, '<!--s:hlava-stranky-->') && str_contains($tk, '<!--s:kontakt-dvor-->') && str_contains($tk, '<!--s:pata-katalog-->') && Vykreslenie::bez_znaciek($tk) === Vykreslenie::bez_znaciek($ktDobra) && Migracia::riadokKontroly()[0] === 'ok' && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'],
  json_encode([$r, $kr['kontakt-platby']], JSON_UNESCAPED_UNICODE));

// ---------- E. reťazové vrátenie: vlna 8, potom 7, 6, 5 (a 4); Pripraviť znova ----------
// stránky po vlnách 4 a 5 (pred katalógom vlny 6): po vrátení vlny 6 musia byť web do bajtu takéto
$obnov4($S1); $vlny4(5); Migracia::automaticky(); Zmena::oznam(); $PO5 = $str4();
$obnov4($S1); $vlny4(null, [7, 8]);
Migracia::automaticky(); Zmena::oznam();
[$m8, $m7, $m6, $m5, $m4] = array_column(Migracia::platnePripravy(), 'id');
$e = Migracia::vratit($m5);
t('reťazové vrátenie: staršia vlna sa nedá vrátiť pred novšou, veta povie prečo', is_string($e) && str_starts_with($e, 'Najprv treba vrátiť novšiu prípravu') && str_contains($e, 'skúška: päta galérie') && Migracia::jeVetaNeda($e) && $str4() === $PO && $verzia4() === 8, (string)$e);
t('Technické záznamy: tlačidlo Vrátiť prípravu opravy 4 je len vtedy, keď je čo vrátiť (4 prípravy vĺn 5 až 8)', Migracia::pripravOpravy4() === 4 && str_contains($wf, "'Vrátiť prípravu opravy 4'") && str_contains($ix, "case 'migracia-vratit-opravu': akcia_vratit_opravu();"));
$e8 = Migracia::vratit($m8); $v8 = [$verzia4(), Migracia::stav()['stav'], Migracia::stav()['schema']]; $p8 = $str4();
$e7 = Migracia::vratit($m7); $v7 = [$verzia4(), Migracia::stav()['stav']]; $p7 = $str4();
$e6 = Migracia::vratit($m6); $v6 = [$verzia4(), Migracia::stav()['stav']]; $p6 = $str4(); $D6 = Zmena::zive();
$e5 = Migracia::vratit($m5); $v5 = [$verzia4(), Migracia::stav()['stav']]; $p5 = $str4();
t('reťazové vrátenie: vlna 8, potom 7, 6 a 5; každá vráti svoju verziu a stav je vrátená', $e8 === null && $e7 === null && $e6 === null && $e5 === null && $v8 === [7, 'vratena', 2] && $v7 === [6, 'vratena'] && $v6 === [5, 'vratena'] && $v5 === [4, 'vratena'],
  json_encode([$e8, $e7, $e6, $e5, $v8, $v7, $v6, $v5], JSON_UNESCAPED_UNICODE));
t('reťazové vrátenie: po každom vrátení sú stránky do bajtu ako pred tou vlnou (po vlne 6 bez katalógu, po vlne 5 znova s oblasťou sluzby-lede)', $p8['galeria/index.html'] === $bezTest($PO['galeria/index.html']) && $p8['index.html'] === $PO['index.html']
  && $p7['index.html'] === $bezTest($PO['index.html']) && $p6 === $PO5 && !str_contains($p6['index.html'], 'kat-dlazdice') && $p6['sluzby.html'] !== $PO['sluzby.html'] && $p5 === $po4 && str_contains($p5['sluzby.html'], '<!--s:sluzby-lede-->'),
  json_encode(array_values(array_filter(array_keys($PO5), fn($p) => ($p6[$p] ?? null) !== $PO5[$p]))));
t('reťazové vrátenie vlny 6: katalóg je znova prázdny, stránky katalógu majú zase vetu v oblasti kat-lede a leták Schiedel v kat-obr-571', ($D6['katalog'] ?? null) === [] && str_contains($p6['katalog/stresne-okna.html'], '<!--s:kat-lede-->')
  && str_contains($p6['katalog/kominove-systemy.html'], '<!--s:kat-obr-571-->') && !str_contains($p6['katalog/kominove-systemy.html'], 'kat-obsah'));
$Dz = Zmena::zive(); $z = Zmena::zalohy();
t('reťazové vrátenie: údaje bez polí vrátených vĺn, texty pre Google z vlny 4 ostali', !isset($Dz['texty']['test_pas']) && !isset($Dz['texty']['test_vrch']) && $hlavaD($Dz, 'doprava.html') === null && isset($Dz['texty']['stranky']['doprava.html']['titulok']) && ($Dz['katalog'] ?? null) === []
  && !isset($Dz['texty']['uvod_sluzby']) && !isset($Dz['texty']['sluzby_doprava']) && !isset($Dz['texty']['foto_stranok']) && empty($Dz['galeria']['dalsie_albumy'])
  && !array_filter($Dz['galeria']['albumy'], fn($a) => (($a['zdroj'] ?? '') === 'stary-web' || ($a['id'] ?? '') === 'na-webe')));
t('reťazové vrátenie: štyri záznamy vrátenia s menom vlny, číslom vlny a záznamom, ktorý vracajú; veta povie, čo sa znova nedá upravovať', array_slice($vlnyH(), 0, 4) === ['migracia-vratenie:5', 'migracia-vratenie:6', 'migracia-vratenie:7', 'migracia-vratenie:8']
  && $z[0]['vracia'] === $m5 && $z[3]['vracia'] === $m8 && $z[0]['popis'] === [Migracia::POPIS_VRATENIE . ': ' . Migracia::VLNY[5]] && count($z[0]['zmeny']) === 1
  && str_starts_with($z[1]['zmeny'][0], 'Znova sa nedajú upravovať: katalóg výrobkov, dlaždice kategórií na úvode, pás značiek na úvode, stĺpec Katalóg v päte')
  && str_starts_with($z[0]['zmeny'][0], 'Znova sa nedajú upravovať: nadpis a veľká fotka hore na hlavných stránkach, staré albumy výstav v Galérii') && str_ends_with($z[0]['zmeny'][0], '. Stránky sú ako pred prípravou')
  && $z[3]['zmeny'] === ['Znova sa nedajú upravovať: päta stránky Galéria (skúška). Stránky sú ako pred prípravou']
  && Migracia::pripravOpravy4() === 0 && array_column(Migracia::platnePripravy(), 'id') === [$m4], json_encode([$vlnyH(), $z[0]['zmeny']], JSON_UNESCAPED_UNICODE));
t('reťazové vrátenie: už vrátená príprava sa druhý raz nevráti', Migracia::vratit($m5) === Migracia::VETA_NEDA && Migracia::vratit($m8) === Migracia::VETA_NEDA && $str4() === $po4);
$rk = Migracia::riadokKontroly(); $s0 = $snimka4();
$r = Migracia::automaticky();
t('po vrátení sa príprava sama nespustí; kontrola servera vymenuje, čo sa nedá upravovať, a ponúkne Pripraviť znova', $r['bezala'] === 0 && $snimka4() === $s0 && $rk[0] === 'upozornenie' && str_contains($rk[1], 'Príprava je vrátená')
  && str_contains($rk[1], 'nadpis a veľká fotka hore na hlavných stránkach') && str_contains($rk[1], 'katalóg výrobkov') && str_contains($rk[1], 'menu na úvode (skúška)') && !str_contains($rk[1], 'staré novinky') && $rk[2] === 'Pripraviť znova', $rk[1]);
t('po vrátení to povie aj Domov: veta kontroly servera a kde prípravu spustiť znova', str_contains($wf, "if (Migracia::stav()['stav'] === 'vratena') {") && str_contains($wf, 'Migracia::riadokKontroly()[1]')
  && str_contains($wf, 'Znova ju spustíte vo Viac → Skontrolovať server.') && Migracia::stav()['stav'] === 'vratena');
$r = Migracia::spusti(true); $a = [$r['stav'], $r['vlna'] ?? null, $r['dalsia'] ?? null, $verzia4()];
$r2 = Migracia::automaticky();
t('Pripraviť znova po reťazovom vrátení: ručne vlna 5, ďalšie vlny samy pri ďalšom otvorení; stránky ako po prvej príprave', $a === ['hotova', 5, true, 5] && $r2['bezala'] === 3 && $verzia4() === 8 && $str4() === $PO && !Zmena::stavWebu()['rozdielne'], json_encode([$a, $r2]));
// celá cesta späť: tlačidlo vráti vlny 8, 7, 6, 5 naraz, potom ide vrátiť aj vlna 4 a web je do bajtu ako so starou správou
[$n, $e] = Migracia::vratitOpravu4();
$a = [$n, $e, $verzia4(), Migracia::pripravOpravy4()];
$e4 = Migracia::vratit((string)(array_column(Migracia::platnePripravy(), 'id')[0] ?? ''));
$po0 = $str4();
t('Vrátiť prípravu opravy 4: štyri vlny naraz od najnovšej, každá vlastný záznam; potom ide vrátiť aj vlna 4 a celý web je do bajtu ako pred nahratím správy', $a === [4, null, 4, 0] && $e4 === null && Migracia::stav()['schema'] === 1
  && $po0 === $pred && array_slice($vlnyH(), 0, 5) === ['migracia-vratenie:4', 'migracia-vratenie:5', 'migracia-vratenie:6', 'migracia-vratenie:7', 'migracia-vratenie:8'],
  json_encode([$a, $e4, array_values(array_filter(array_keys($pred), fn($p) => $po0[$p] !== $pred[$p]))], JSON_UNESCAPED_UNICODE));
// zverejnenie majiteľa po vlne: vrátenie sa zastaví a veta povie prečo
$obnov4($S1); $vlny4(null, [7, 8]); Migracia::automaticky(); Zmena::oznam();
[$e1] = $zverejniM($hodiny4('11:45'), 'Hodiny po príprave');
$m8 = Migracia::platnePripravy()[0]['id']; $s0 = $str4();
$e = Migracia::vratit($m8); [$n, $e2] = Migracia::vratitOpravu4();
t('zverejnenie majiteľa po príprave: vrátenie prípravy je odmietnuté vetou, ktorá povie prečo; nič sa nezmení', $e1 === null && $e === Migracia::VETA_NEDA && str_contains((string)$e, 'lebo po nej ste zverejnili ďalšie zmeny') && $n === 0 && $e2 === Migracia::VETA_NEDA
  && $str4() === $s0 && $verzia4() === 8 && !Zmena::koncept(), (string)$e1 . ' | ' . (string)$e);

// ---------- F. rozpracovaná zmena medzi dvoma vlnami (S-medzi) ----------
$obnov4($S1); $vlny4(null, [7, 8]); Migracia::$casVlny = 0.0;
Migracia::automaticky(); Migracia::automaticky();   // vlny 4 a 5
$e0 = Zmena::ulozKoncept($hodiny4('12:15'), 'Hodiny medzi vlnami');
$s0 = $str4(); $r = Migracia::automaticky(); $rk = Migracia::riadokKontroly();
t('S-medzi: rozpracovaná zmena po vlne 5 – ďalšie vlny čakajú, nič sa nezapíše, správa povie, čo urobiť', $e0 === null && $verzia4() === 5 && $r['bezala'] === 0 && !$r['pokracuje'] && Migracia::stav()['stav'] === 'caka' && Migracia::stav()['treba']
  && $str4() === $s0 && str_contains($rk[1], Zmena::VETA_NAJPRV) && Zmena::koncept() !== null, json_encode([$r, $rk[1]], JSON_UNESCAPED_UNICODE));
$pr = Zmena::priprav(); $ez = $pr['chyby'] ? 'náhľad' : Zmena::zverejni();
t('S-medzi: zmena rozpracovaná medzi vlnami sa zverejní (aj na stránkach s novou oblasťou z vlny 5)', $ez === null && !$pr['chyby'] && in_array('sluzby.html', $pr['zmenene'], true) && str_contains((string)file_get_contents($wM('kontakt.html')), '12:15'), (string)$ez . implode(' | ', $pr['chyby']));
$r1 = Migracia::automaticky(); $r2 = Migracia::automaticky(); $r3 = Migracia::automaticky(); $r4 = Migracia::automaticky();
t('S-medzi: po zverejnení vlny pokračujú samy (6, 7, potom 8), zverejnenie je v Histórii medzi vlnami', [$r1['bezala'], $r1['pokracuje'], $r2['bezala'], $r2['pokracuje'], $r3['bezala'], $r3['pokracuje'], $r4['bezala']] === [1, true, 1, true, 1, false, 0] && $verzia4() === 8
  && $vlnyH() === ['migracia:8', 'migracia:7', 'migracia:6', 'zverejnenie:', 'migracia:5', 'migracia:4'] && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'], json_encode([$r1, $r2, $r3, $vlnyH()]));
[$n, $e] = Migracia::vratitOpravu4();
t('S-medzi: reťazové vrátenie vráti vlny 8, 7 a 6 a zastaví sa pri zverejnení majiteľa s vetou prečo', $n === 3 && $e === Migracia::VETA_NEDA && $verzia4() === 5 && Migracia::pripravOpravy4() === 1 && !str_contains((string)file_get_contents($wM('index.html')), 'test-pas')
  && str_contains((string)file_get_contents($wM('sluzby.html')), '<!--s:hlava-stranky-->'), json_encode([$n, $e], JSON_UNESCAPED_UNICODE));
// majiteľ svoje zverejnenie vráti tlačidlom Vrátiť (bez ďalších úprav): potom ide vrátiť aj vlna 5
$idX = (string)(array_values(array_filter(Zmena::zalohy(), fn($m) => !isset($m['druh'])))[0]['id'] ?? '');
$ev = Zmena::vratit($idX); $kv = Zmena::koncept(); $pr = Zmena::priprav(); $ez = $pr['chyby'] ? 'náhľad' : Zmena::zverejni();
$zr = Zmena::zalohy()[0];
[$n, $e] = Migracia::vratitOpravu4();
t('S-medzi: keď majiteľ svoju zmenu vráti tlačidlom Vrátiť, záznam si pamätá, čo vracia, a príprava vlny 5 sa potom vrátiť dá', $ev === null && isset($kv['vracia']['id']) && $ez === null && ($zr['vracia'] ?? null) === $idX
  && $n === 1 && $e === null && $verzia4() === 4 && !str_contains((string)file_get_contents($wM('sluzby.html')), 'hlava-stranky') && str_contains((string)file_get_contents($wM('sluzby.html')), '<!--s:sluzby-lede-->'), json_encode([$ev, $ez, $n, $e], JSON_UNESCAPED_UNICODE));
// vrátenie s ďalšou úpravou navyše sa za čisté vrátenie neráta
$obnov4($S1); $vlny4(null, [7, 8]); Migracia::automaticky(); Zmena::oznam();
$zverejniM($hodiny4('11:15'), 'Hodiny A');
$idX = (string)(Zmena::zalohy()[0]['id'] ?? '');
Zmena::vratit($idX); Zmena::ulozKoncept($hodiny4('10:30'), 'Hodiny B'); $pr = Zmena::priprav(); $ez = Zmena::zverejni();
t('vrátenie, ku ktorému majiteľ pridal ďalšiu úpravu, sa za vrátenie neráta (príprava sa vrátiť nedá)', $ez === null && !isset(Zmena::zalohy()[0]['vracia']) && Migracia::vratitOpravu4() === [0, Migracia::VETA_NEDA]);

// ---------- G. vrátenie zálohy spred vlny 5: vnorené nové polia ostanú (doplnStare na najhlbšom kľúči) ----------
$obnov4($S3); $vlny4(4);
[$e1] = $zverejniM($hodiny4('11:20'), 'Hodiny pred vlnou 5');
$idPred = (string)(Zmena::zalohy()[0]['id'] ?? '');
$vlny4(null, [7, 8]); Migracia::automaticky(); Zmena::oznam();
$hlPred = $hl((string)file_get_contents($wM('doprava.html')));
$galPred = (string)file_get_contents($wM('galeria/index.html')); $katPredG = (string)file_get_contents($wM('katalog/murovaci-material/ytong.html'));
$ev = Zmena::vratit($idPred); $k = Zmena::koncept(); $Dz = Zmena::zive();
$albK = fn(array $D) => array_values(array_filter($D['galeria']['albumy'], fn($a) => (($a['zdroj'] ?? '') === 'stary-web' || ($a['id'] ?? '') === 'na-webe')));
t('záloha spred vlny 5 má texty pre Google stránky, ale nie vrch stránky: vrátenie ho doplní z terajších údajov (vnorený kľúč), aj polia ďalších vĺn', $e1 === null && $ev === null
  && isset($k['data']['texty']['stranky']['doprava.html']['titulok']) && $hlavaD($k['data'], 'doprava.html') === $hlavaD($Dz, 'doprava.html') && $hlavaD($Dz, 'doprava.html') !== null
  && $hlavaD($k['data'], 'caste-otazky.html') !== null && isset($k['data']['texty']['test_pas']) && isset($k['data']['texty']['test_vrch']) && ($k['data']['texty']['uvod_sluzby'] ?? null) === $Dz['texty']['uvod_sluzby']
  && ($k['data']['texty']['foto_stranok'] ?? null) === $Dz['texty']['foto_stranok'] && !empty($k['data']['galeria']['dalsie_albumy']) && $albK($k['data']) === $albK($Dz) && count($albK($Dz)) === 6
  && Vykreslenie::katalog($k['data']) === Vykreslenie::katalog($Dz) && count(Vykreslenie::katalog($Dz)['stranky'] ?? []) === 42,
  (string)$ev . json_encode([$hlavaD($k['data'], 'doprava.html') === $hlavaD($Dz, 'doprava.html'), ($k['data']['texty']['uvod_sluzby'] ?? null) === ($Dz['texty']['uvod_sluzby'] ?? 1), $albK($k['data']) === $albK($Dz), array_column($albK($Dz), 'id')]));
$pr = Zmena::priprav(); $ez = $pr['chyby'] ? 'náhľad' : Zmena::zverejni();
$ytPred = (string)file_get_contents($wM('katalog/murovaci-material/ytong.html'));
t('vrátenie zálohy spred vlny 5: zverejní sa, vrch každej stránky, albumy galérie a katalóg ostali do bajtu, web = údaje', $ez === null && $hl((string)file_get_contents($wM('doprava.html'))) === $hlPred && strlen($hlPred) > 300
  && $castO($ytPred, 'kat-obsah') !== null && $castO((string)file_get_contents($wM('katalog/murovaci-material/ytong.html')), 'kat-obsah') === $castO($katPredG, 'kat-obsah')
  && $castO($galPred, 'galeria-albumy') === $castO((string)file_get_contents($wM('galeria/index.html')), 'galeria-albumy')
  && $bezTest((string)file_get_contents($wM('sluzby.html'))) !== '' && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'] && !in_array('doprava.html', array_diff($pr['zmenene'], Zmena::subory(Zmena::sKonstantami(Zmena::zive()))), true), (string)$ez . implode(' | ', $pr['chyby']));
$st = ['a' => ['x' => ['titulok' => 'T']], 'b' => 'text']; $te = ['a' => ['x' => ['titulok' => 'N', 'hlava' => ['h1' => 'H']], 'y' => ['hlava' => ['h1' => 'Y']], 'z' => 'nie pole'], 'b' => ['c' => 1], 'd' => ['e' => 5]];
Migracia::doplnCestu($st, $te, ['a', '*', 'hlava'], fn($v) => $v); Migracia::doplnCestu($st, $te, ['b', 'c'], fn($v) => $v); Migracia::doplnCestu($st, $te, ['d', 'e'], fn($v) => $v); Migracia::doplnCestu($st, $te, ['q', 'r'], fn($v) => $v);
t('doplnCestu: doplní len chýbajúci najhlbší kľúč, existujúce hodnoty neprepíše, chýbajúce medzistupne vytvorí len keď je čo doplniť', $st === ['a' => ['x' => ['titulok' => 'T', 'hlava' => ['h1' => 'H']], 'y' => ['hlava' => ['h1' => 'Y']]], 'b' => 'text', 'd' => ['e' => 5]], json_encode($st));

// ---------- H. chýbajúce údaje nikdy nevyprázdnia časť (prepis nechá živé bajty) ----------
$DK = Zmena::sKonstantami(Zmena::zive());
$td = (string)file_get_contents($wM('doprava.html')); $ti = (string)file_get_contents($wM('index.html'));
$X = $DK; unset($X['texty']['stranky']['doprava.html']['hlava'], $X['texty']['test_pas']);
$chyba = null; try { Vykreslenie::vykresli('hlava-stranky', 'doprava.html', $X); } catch (ChybajuUdaje $x) { $chyba = 'ChybajuUdaje'; }
$X2 = $X; $X2['firma']['hodiny'] = $hodiny4('10:45')['firma']['hodiny'];
$n = Vykreslenie::prepis($td, 'doprava.html', $X2);
t('oblasť bez údajov: vykreslenie hlási ChybajuUdaje, prepis ju nechá do bajtu a ostatné oblasti vykreslí', $chyba === 'ChybajuUdaje' && Vykreslenie::vykresli_alebo_nic('hlava-stranky', 'doprava.html', $X) === null
  && Vykreslenie::prepis($td, 'doprava.html', $X) === $td && Vykreslenie::prepis($ti, 'index.html', $X) === $ti && $n !== $td && $hl($n) === $hl($td) && str_contains($n, '10:45') && substr_count($n, '<h1') === 1
  && Vykreslenie::prepis($td, 'doprava.html', $DK) === $td);
// rozpracovaná zmena zo staršej správy: bez nových polí (ani vnorených) a bez súborov údajov, ktoré pribudli neskôr
$tg = (string)file_get_contents($wM('galeria/index.html'));
$kd = $hodiny4('10:45'); unset($kd['texty']['stranky']['doprava.html']['hlava'], $kd['texty']['test_pas'], $kd['texty']['uvod_sluzby'], $kd['texty']['sluzby_doprava'], $kd['texty']['foto_stranok'], $kd['galeria']['dalsie_albumy'], $kd['stranky'], $kd['katalog'], $kd['verzia']);
$kd['galeria']['albumy'] = array_values(array_filter($kd['galeria']['albumy'], fn($a) => !(($a['zdroj'] ?? '') === 'stary-web' || ($a['id'] ?? '') === 'na-webe')));
Ulozisko::zapisJson(Nastavenie::d('koncept/navrh.json'), ['data' => $kd, 'popis' => ['Otváracie hodiny'], 'zaklad' => Zmena::revizia(), 'ucet' => 'Test', 'cas' => time(), 'aktivita' => time(), 'navrat' => null]);
$k = Zmena::koncept(); $strPred = Zmena::zive()['stranky']; $katPredH = Zmena::zive()['katalog']; $kzPredH = (string)file_get_contents($wM('katalog/sypke-zmesy.html'));
$pr = Zmena::priprav(); $ez = $pr['chyby'] ? 'náhľad' : Zmena::zverejni();
$Dz = null; $ed = null; try { $Dz = Nastavenie::dataWebu(); } catch (Throwable $x) { $ed = $x->getMessage(); }
t('rozpracovaná zmena zo staršej správy (bez stranky.json, katalog.json a nových polí): zverejní sa, vrch stránky, menu, služby na úvode, albumy a katalóg ostanú, údaje sa nepokazia', $k['data']['katalog'] === $katPredH && $k['data']['stranky'] === $strPred && $strPred !== []
  && $ez === null && !$pr['chyby'] && $ed === null && $Dz['stranky'] === $strPred && $Dz['katalog'] === $katPredH && count($katPredH['stranky'] ?? []) === 42 && $castO((string)file_get_contents($wM('katalog/sypke-zmesy.html')), 'kat-obsah') === $castO($kzPredH, 'kat-obsah') && $castO($kzPredH, 'kat-obsah') !== null && $hl((string)file_get_contents($wM('doprava.html'))) === $hl($td) && str_contains((string)file_get_contents($wM('index.html')), '<!--s:test-pas--><nav class="nav"')
  && $castO((string)file_get_contents($wM('index.html')), 'uvod-sluzby') === $castO($ti, 'uvod-sluzby') && $castO((string)file_get_contents($wM('galeria/index.html')), 'galeria-albumy') === $castO($tg, 'galeria-albumy')
  && str_contains((string)file_get_contents($wM('kontakt.html')), '10:45') && !Zmena::stavWebu()['chybajuce'], (string)$ez . (string)$ed . implode(' | ', $pr['chyby']) . json_encode([$k['data']['katalog'] === $katPredH, $k['data']['stranky'] === $strPred, ($Dz['katalog'] ?? null) === $katPredH, count($katPredH['stranky'] ?? []), Zmena::stavWebu()['chybajuce']]));
t('veta editora časti bez údajov', str_contains(Migracia::VETA_PRIPRAVUJE, 'Táto časť sa pripravuje'));

// ---------- I. zmena telefónu v každom medzistave (pred vlnami, po vlne 4, po všetkých) ----------
foreach (['pred prípravou' => $S1, 'po vlne 4' => $S3, 'po všetkých vlnách' => null] as $kedy => $sn) {
    $obnov4($sn ?? $S1); $vlny4(null, [7, 8]);
    if ($sn === null) { Migracia::automaticky(); Zmena::oznam(); }
    // príprava nesmie do toho vstúpiť: zmena sa robí v stave, v akom web je (rozpracovaná zmena prípravu zastaví)
    [$Xk, $ek] = Obsah::kontakt(Zmena::zive(), ['mobil' => '0911 222 333'] + array_intersect_key(Zmena::zive()['firma'], array_flip(['pevna', 'email', 'ulica', 'mesto', 'majitel'])));
    $e0 = $ek ?? Zmena::ulozKoncept($Xk, 'Kontakt'); $pr = Zmena::priprav(); $ez = $pr['chyby'] ? 'náhľad' : Zmena::zverejni();
    $co = (string)file_get_contents($wM('caste-otazky.html'));
    t("zmena telefónu $kedy: zverejní sa na všetkých stránkach (aj vo vrchu stránky Časté otázky), web = údaje", $e0 === null && $ez === null && !$pr['chyby'] && count(array_filter($pr['zmenene'], fn($p) => str_ends_with($p, '.html'))) >= 77
      && str_contains($co, '0911 222 333') && !str_contains($co, '0905 622 223') && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'], (string)$e0 . (string)$ez . implode(' | ', array_slice($pr['chyby'], 0, 3)));
}

// ---------- J. krok s mapou bajtov: konce riadkov LF, CRLF, zmiešané a osamelý CR ----------
$obnov4($S3); $vlny4(null, [7, 8]);
$DK = Zmena::sKonstantami(Zmena::zive());
$oblD = json_decode((string)file_get_contents("$WEB/sprava/kostry/oblasti.json"), true)['doprava.html'];
$lf = str_replace("\r", '', (string)file_get_contents($wM('doprava.html'))); $crlf = str_replace("\n", "\r\n", $lf);
$pol = (int)(strlen($lf) / 2); $pol = strpos($lf, "\n", $pol) + 1;
$tvary = ['LF' => $lf, 'CRLF' => $crlf, 'zmiešané (prvá polovica CRLF)' => str_replace("\n", "\r\n", substr($lf, 0, $pol)) . substr($lf, $pol),
          'osamelý CR pred časťou, v nej a za ňou' => str_replace(['<section class="page-head', '</h1>', '</section>'], ["\r<section class=\"page-head", "</h1>\r", "</section>\r"], $crlf),
          'osamelý CR pred koncom oblasti (ako po správe 7c2e3cd6)' => preg_replace('#(</script>)(\r?\n?)(<!--/s:)#', "$1\r$3", str_replace('<!--/s:meta-->', "\r<!--/s:meta-->", $crlf))];
$krok = new KrokHlavaStranky(); $zleJ = [];
foreach ($tvary as $meno => $t) {
    [$novy, $zmena, $dovod, $i] = $krok->stranka('doprava.html', $t, $DK);
    $X = $DK; if ($zmena) $zmena($X);
    $over = $novy === null ? 'krok nič nevrátil' : Migracia::overStranku('doprava.html', $t, $novy, $X, $oblD, $DK);
    $ok1 = $dovod === null && $over === null && Vykreslenie::bez_znaciek($novy) === Vykreslenie::bez_znaciek($t) && str_replace(['<!--s:hlava-stranky-->', '<!--/s:hlava-stranky-->'], '', $novy) === $t
        && substr_count($novy, "\r") === substr_count($t, "\r") && str_contains($novy, '<!--s:hlava-stranky--><section class="page-head') && str_contains($novy, '</section><!--/s:hlava-stranky-->')
        && $hlavaD($X, 'doprava.html') !== null && $hlavaD($X, 'doprava.html') === $hlavaD((function () use ($krok, $lf, $DK) { [, $z] = $krok->stranka('doprava.html', $lf, $DK); $Y = $DK; $z($Y); return $Y; })(), 'doprava.html');
    if (!$ok1) $zleJ[] = "$meno: " . ($dovod ?? $over ?? 'bajty');
}
t('krok s mapou bajtov: LF, CRLF, zmiešané konce riadkov a osamelý CR – značky sú mimo znakov CR, mimo značiek každý bajt rovnaký, údaje rovnaké', !$zleJ && count($tvary) === 5, implode(' | ', $zleJ));
$tt = "<div a>x<div>y</div><div\nb><div></div><divider></divider></div></div>z<divx></divx>";
t('koniec prvku počítaním hĺbky; kotva, ktorá nie je práve raz, a prvok bez konca dajú null', KrokObal::koniecPrvku($tt, 0) === strpos($tt, 'z') && KrokObal::koniecPrvku('<div><div></div>', 0) === null && KrokObal::koniecPrvku('x<div></div>', 0) === null
  && KrokObal::prvok('<p>a</p><p>b</p>', '<p>') === null && KrokObal::prvok('a<section class="x"><section></section></section>b', '<section class="x"') === [1, 49]);
t('vloženie značiek: krížiace sa oblasti, miesto mimo textu a nepovolené meno sa odmietnu (stránka ostane)', KrokObal::uprav('abcdef', [[0, 4, 'a'], [2, 6, 'b']]) === null && KrokObal::uprav('abc', [[1, 9, 'a']]) === null
  && KrokObal::uprav('abc', [[0, 1, 'A<']]) === null && KrokObal::uprav("a\r\nb", [[0, 1, 'x'], [2, 3, 'y']]) === "<!--s:x-->a<!--/s:x-->\r\n<!--s:y-->b<!--/s:y-->"
  && KrokObal::odstranZnacky("<!--s:x-->a<!--/s:x-->\r\n<!--s:y-->b<!--/s:y-->", ['x']) === "a\r\n<!--s:y-->b<!--/s:y-->" && KrokObal::odstranZnacky('a', ['x']) === null);
// pokazená stránka zlyhá sama, ostatné sa pripravia; rovnaká stránka v ďalších vlnách ostáva bez zmeny
$obnov4($S3); $vlny4(null, [7, 8]);
$zla = (string)file_get_contents($wM('o-nas.html'));
file_put_contents($wM('o-nas.html'), str_replace('<section class="page-head', '<section class="page-head x"><section class="page-head', $zla));
$zla2 = (string)file_get_contents($wM('o-nas.html'));
$r = Migracia::automaticky(); $kr = Migracia::stav()['migracia']['kroky']; $rk = Migracia::riadokKontroly(); Zmena::oznam();
t('pokazená stránka (vrch stránky dvakrát): ostane do bajtu a je v kontrole servera s dôvodom, ostatné stránky a vlny sa pripravia', $r['bezala'] === 4 && $verzia4() === 8 && (string)file_get_contents($wM('o-nas.html')) === $zla2
  && array_column($kr['hlava-stranky']['zle'], 'stranka') === ['o-nas.html'] && count($kr['hlava-stranky']['ok']) === 9 && str_contains($rk[1], 'o-nas.html') && $rk[2] === 'Skúsiť znova'
  && str_contains((string)file_get_contents($wM('doprava.html')), '<!--s:hlava-stranky-->') && !Zmena::stavWebu()['chybajuce'], json_encode($kr['hlava-stranky'], JSON_UNESCAPED_UNICODE));
[$e1] = $zverejniM($hodiny4('11:05'), 'Hodiny pri pokazenej stránke');
file_put_contents($wM('o-nas.html'), str_replace('<section class="page-head x">', '', (string)file_get_contents($wM('o-nas.html'))));
$r = Migracia::spusti(true);
t('pokazená stránka: zmena hodín sa zverejní aj na nej; po oprave ju Skúsiť znova pripraví', $e1 === null && $r['stav'] === 'hotova' && str_contains((string)file_get_contents($wM('o-nas.html')), '<!--s:hlava-stranky-->') && Migracia::riadokKontroly()[0] === 'ok'
  && !Zmena::stavWebu()['rozdielne'], (string)$e1 . json_encode($r['zle'] ?? null, JSON_UNESCAPED_UNICODE));

// ---------- K. najväčšia stránka (Ytong, 38 kB) s vypnutým JIT regulárnych výrazov (ako na starom IIS) ----------
$yt = (string)file_get_contents($wM('katalog/murovaci-material/ytong.html'));
$jit = ini_get('pcre.jit'); ini_set('pcre.jit', '0');
$DK = Zmena::sKonstantami(Zmena::zive());
$a = substr_count($yt, '<!--s:') === count(Vykreslenie::oblasti_v($yt)) && Vykreslenie::prepis($yt, 'katalog/murovaci-material/ytong.html', $DK) === $yt;
// jedna oblasť cez celý obsah stránky (ako kat-obsah vo vlne 6): 30 kB medzi značkami
$i1 = strpos($yt, '<main'); $i2 = strrpos($yt, '</main>') + 7;
$telo = Vykreslenie::bez_znaciek(substr($yt, $i1, $i2 - $i1));
$velka = substr($yt, 0, $i1) . Vykreslenie::oblast('test-pas', $telo) . substr($yt, $i2);
Vykreslenie::$testoveOblasti['test-pas'] = fn($c, $D) => str_replace("\r", '', $telo);
$obl = Vykreslenie::oblasti_v($velka);
$b = strlen($telo) > 20000 && in_array('test-pas', array_column($obl, 0), true) && Vykreslenie::prepis($velka, 'katalog/murovaci-material/ytong.html', $DK) === $velka
  && Vykreslenie::bez_znaciek($velka) === Vykreslenie::bez_znaciek($yt) && KrokObal::prvok(str_replace("\r", '', $yt), '<main') !== null;
$lim = ini_get('pcre.backtrack_limit'); ini_set('pcre.backtrack_limit', '1000');
$vynimka = null; try { Vykreslenie::oblasti_v($velka); } catch (RuntimeException $x) { $vynimka = $x->getMessage(); }
ini_set('pcre.backtrack_limit', $lim); ini_set('pcre.jit', (string)$jit);
$vlny4(null, [7, 8]);
t('Ytong (' . round(strlen($yt) / 1000) . ' kB) s pcre.jit = 0: oblasti_v a prepis prejdú, aj s jednou oblasťou cez celý obsah (' . round(strlen($telo) / 1000) . ' kB)', $a && $b && strlen($yt) > 30000);
t('chyba regulárneho výrazu sa nikdy nezamlčí (oblasti_v ju hlási, stránka sa potom nepripraví ani nezverejní)', $vynimka !== null && str_contains($vynimka, 'oblasti_v'), (string)$vynimka);
$obnov4($S3); $vlny4(4);

// ---------- L. rozšírenia blokov: hviezdička, cesty a adresy, spájanie, značky blokov ----------
$hvHtml = '<ul class="ticks rv"><li>Komín UNI*** PLUS</li><li>Norma DIN 5034-1*</li><li><strong>tučné</strong> a 5 * 3</li><li>*<strong>hneď</strong></li></ul>';
[$bl, $e] = Bloky::rozober($hvHtml, 'katalog/kominove-systemy/schiedel.html');
t('hviezdička: rozbor ju uloží ako \\*, vykreslenie dá pôvodné bajty', $e === null && ($bl[0]['polozky'] ?? null) === ['Komín UNI\\*\\*\\* PLUS', 'Norma DIN 5034-1\\*', '**tučné** a 5 \\* 3', '\\***hneď**']
  && Vykreslenie::bloky_html($bl, 'katalog/kominove-systemy/schiedel.html') === $hvHtml, (string)$e . json_encode($bl[0]['polozky'] ?? null));
[$b2, $e2] = Bloky::zFormulara($bl[0], ['text' => "Komín UNI*** PLUS\nNorma DIN 5034-1*\n**tučné** a 5 * 3\n***hneď**\nNový bod* s **tučným** a ****"], [], 'Schiedel');
t('hviezdička: formulár ju ukazuje bez lomky; nezmenené riadky ostanú do bajtu, nový riadok sa uloží s \\*', $e2 === null && array_slice($b2['polozky'], 0, 3) === array_slice($bl[0]['polozky'], 0, 3) && $b2['polozky'][4] === 'Nový bod\\* s **tučným** a \\*\\*\\*\\*'
  && Bloky::naFormular($bl[0]['polozky'][0]) === 'Komín UNI*** PLUS' && Bloky::bezTucneho('\\***hneď** a \\*') === '*hneď a *' && bf(null, [], $bl[0]['polozky'][1]) === 'Norma DIN 5034-1*'
  && str_contains(Vykreslenie::bloky_html([['id' => 'aaaaaa'] + $b2], 'x.html'), '<li>Nový bod* s <strong>tučným</strong> a ****</li>'), (string)$e2 . json_encode($b2['polozky'] ?? null, JSON_UNESCAPED_UNICODE));
[$t1, $x1] = Bloky::pole(str_repeat('a', 148) . '**', null, 'Nadpis', 1, 150, true); [$t2, $x2] = Bloky::pole(str_repeat('*', 150), null, 'Nadpis', 1, 150, true); [$t3, $x3] = Bloky::pole('zle **tučné', null, 'Nadpis', 1, 150, true);
[$t4, $x4] = Bloky::pole('Tovar * bez lomky', null, 'Tovar', 2, 60);
t('hviezdička: dĺžka sa ráta tak, ako text vidí majiteľ; nespárované ** je stále chyba; pole mimo blokov sa nemení', $x1 !== null && $x2 === null && strlen($t2) === 300 && $x3 !== null && $t4 === 'Tovar * bez lomky' && $x4 === null
  && Bloky::rozober('<ul class="ticks rv"><li>' . str_repeat('*', 300) . '</li></ul>', 'x.html')[1] === null && Bloky::rozober('<ul class="ticks rv"><li>' . str_repeat('*', 301) . '</li></ul>', 'x.html')[1] !== null);
$pdfHtml = '<div class="pdfs rv"><a class="pdf" href="http://www.tondach.sk/obrazky/download/prehlad-produktov-2009.pdf" target="_blank" rel="noopener"><span>Prehľad výrobkov</span></a>'
         . '<a class="pdf" data-typ="DOC" href="../../subory/navod.doc" target="_blank" rel="noopener"><span>Návod</span></a><a class="pdf" href="../../pdf/662.pdf" target="_blank" rel="noopener"><span>Cenník</span></a></div>';
[$bp, $ep] = Bloky::rozober($pdfHtml, 'katalog/stresne-kritiny/tondach.html');
t('odkaz na PDF mimo webu a dokument v subory/: rozbor ich prijme, vykreslenie dá pôvodné bajty (celá adresa ostáva)', $ep === null && array_column($bp[0]['odkazy'] ?? [], 'subor') === ['http://www.tondach.sk/obrazky/download/prehlad-produktov-2009.pdf', 'subory/navod.doc', 'pdf/662.pdf']
  && Vykreslenie::bloky_html($bp, 'katalog/stresne-kritiny/tondach.html') === $pdfHtml, (string)$ep);
$zleOdkazy = ['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,x', '//evil.sk/x.pdf', 'http://x&quot;onerror=alert(1)', '../../sprava/index.php', '../../../etc/passwd.pdf', 'ftp://x.sk/a.pdf'];
t('nepovolený odkaz v bloku PDF (javascript:, data:, //server, úvodzovka, cesta mimo webu) rozbor odmietne', !array_filter($zleOdkazy, fn($u) => Bloky::rozober('<div class="pdfs rv"><a class="pdf" href="' . $u . '" target="_blank" rel="noopener"><span>X</span></a></div>', 'katalog/a/b.html')[1] === null));
$prijate = ['img/p/571.webp', 'img/loga/ytong.png', 'img/p/12.jpg', 'pdf/662.pdf', 'subory/navod.doc', 'subory/video.mp4', 'img/s/2026/12/a-1a2b3c4d-1200.avif'];
$odmietnute = ['../img/a.webp', 'img/../sprava/index.php', 'img/a.php', 'img/a.svg', 'IMG/a.webp', 'sprava/index.php', 'subory/a.exe', 'http://x.sk/img/a.webp', 'img/a.webp?x=1', '/img/a.webp', "img/a.webp\n", ''];
t('cesty v údajoch: obrázky png a jpg, dokumenty doc a mp4 v subory/ prejdú; cesta mimo webu, iná prípona a veľké písmená nie', !array_filter($prijate, fn($c) => !preg_match(Bloky::CESTA, $c)) && !array_filter($odmietnute, fn($c) => preg_match(Bloky::CESTA, $c)));
$adrAno = ['http://www.ytong.sk', 'https://www.murexin.com/', 'https://www.schiedel.sk/a?b=1&c=2', 'HTTPS://WWW.FAKRO.SK/x.pdf'];
$adrNie = ['javascript:alert(1)', 'JaVaScRiPt:alert(1)', ' javascript:alert(1)', 'data:text/html,<script>', '//evil.sk/x', 'http://x"onerror=alert(1)', 'https://x.sk/a b', 'https://x.sk/<script>', 'https://', 'ftp://x.sk/a', 'mailto:a@b.sk', 'www.ytong.sk', "https://x.sk/a\n", null, ['https://x.sk']];
t('adresy mimo webu: len http a https s menom servera; javascript:, data:, //server a úvodzovka neprejdú', !array_filter($adrAno, fn($a) => !Bloky::jeUrl($a)) && !array_filter($adrNie, fn($a) => Bloky::jeUrl($a)));
t('dĺžky textov podľa kontextu: katalóg má položku zoznamu a popis značky 600 a sortiment 2000, novinka ostáva', Bloky::limity('katalog')['polozka'] === 600 && Bloky::limity('katalog')['znacka_popis'] === 600 && Bloky::limity('katalog')['sortiment'] === 2000
  && Bloky::limity('novinka')['polozka'] === Bloky::POLOZKA && Bloky::limity('cast') === Bloky::limity('novinka') && !isset(Bloky::limity('novinka')['sortiment']));
$dva = [['id' => 'aaaaaa', 'typ' => 'nadpis', 'velkost' => 2, 'text' => 'A'], ['id' => 'bbbbbb', 'typ' => 'vyrobky', 'styl' => 'arts', 'polozky' => [['id' => 'v1a2b3c', 'druh' => 'clanok', 'nazov' => 'V', 'nadpis' => 'h3', 'fotky' => [], 'texty' => [], 'zoznam' => [], 'parametre' => [], 'pdf' => []]]]];
$sNl = Vykreslenie::bloky_html($dva, 'x.html'); $sBez = Vykreslenie::bloky_html($dva, 'x.html', '');
t('spájanie blokov: predvolene nový riadok, na stránke katalógu aj bez neho', $sNl === str_replace('</h2><div', "</h2>\n<div", $sBez) && substr_count($sNl, "\n") === 1 && !str_contains($sBez, "\n"));
$bezZnaciek = !str_contains($sNl, '<!--');
Vykreslenie::$znackyBlokov = true; $sZn = Vykreslenie::bloky_html($dva, 'x.html'); Vykreslenie::$znackyBlokov = false;
t('značky blokov: predvolene vypnuté; zapnuté dajú <!--b:id--> pred blok a <!--v:id--> pred výrobok, inak rovnaký výstup', $bezZnaciek && Vykreslenie::$znackyBlokov === false && str_contains($sZn, '<!--b:aaaaaa--><h2') && str_contains($sZn, '<!--b:bbbbbb--><div')
  && str_contains($sZn, '<!--v:v1a2b3c--><section') && preg_replace('/<!--[bv]:[a-z0-9]+-->/', '', $sZn) === $sNl && Vykreslenie::bloky_html($dva, 'x.html') === $sNl);
$tdp = (string)file_get_contents($wM('doprava.html')); $DK = Zmena::sKonstantami(Zmena::zive());
[$ch] = Kontrola::vystup(['doprava.html' => str_replace('<h1', '<!--b:aaaaaa--><h1', $tdp)], [], fn($p) => (string)@file_get_contents($wM($p)), $DK);
[$ch2] = Kontrola::vystup(['doprava.html' => str_replace('<h1', '<!--v:v1a2b3c--><h1', $tdp)], [], fn($p) => (string)@file_get_contents($wM($p)), $DK);
[$ch3] = Kontrola::vystup(['doprava.html' => $tdp], [], fn($p) => (string)@file_get_contents($wM($p)), $DK);
t('značky blokov na webe: kontrola zverejnenia stránku so značkou správy odmietne (aj príprava starých stránok)', (bool)array_filter($ch, fn($x) => str_contains($x, 'značky správy')) && (bool)array_filter($ch2, fn($x) => str_contains($x, 'značky správy'))
  && !array_filter($ch3, fn($x) => str_contains($x, 'značky správy')) && Migracia::overStranku('doprava.html', $tdp, str_replace('<h1', '<!--b:aaaaaa--><h1', $tdp), $DK, null) === 'kontrola: stránka obsahuje značky správy');

// ---------- M. katalog.json: nový súbor údajov ----------
// semeno celého balíka (prázdny hosting) má celý katalóg z tých istých stránok; opravný balík semeno nemá (balik.sh), web
// so staršou správou dostane katalóg prázdny a naplní ho príprava vlny 6
$semK = json_decode((string)@file_get_contents("$WEB/sprava/semeno/katalog.json"), true);
t('katalog.json: je v údajoch správy, v údajoch zmeny aj v zálohe pre programátora; semeno celého balíka má celý katalóg', in_array('katalog', Nastavenie::DATA, true) && in_array('katalog', Zmena::MENA, true) && is_array(Zmena::zive()['katalog'])
  && isset(Export::subory()[0]['data/katalog.json']) && (!is_file("$WEB/sprava/semeno/katalog.json") || (count($semK['stranky'] ?? []) === 42 && count($semK['uvod']['znacky_pas'] ?? []) === 27)));   // testy prípravy ho zo semena odstránili (ako na webe so starším semenom)
$sem = "$WEB/sprava/semeno"; $semZ = $sem . '-zaloha';
rename($sem, $semZ); @unlink(Nastavenie::d('data/katalog.json'));
$e = null; try { Nastavenie::zabezpecData(); $Dz = Nastavenie::dataWebu(); } catch (Throwable $x) { $e = $x->getMessage(); }
rename($semZ, $sem);
t('katalog.json: web so starším semenom (opravný balík bez semena) ho dostane prázdny, správa sa nezamkne, ostatné údaje ostanú', $e === null && trim((string)file_get_contents(Nastavenie::d('data/katalog.json'))) === '{}' && $Dz['katalog'] === [] && isset($Dz['firma']['mobil']), (string)$e);
[$e1] = $zverejniM($hodiny4('11:55'), 'Hodiny s katalog.json');
$idK = Zmena::zalohy()[0]['id'];
t('katalog.json: zverejnenie ho zálohuje a zapíše platný; vrátenie zálohy bez neho (staršia správa) ho nechá, ako je', $e1 === null && Zmena::suborZalohy($idK, 'd:data/katalog.json') !== null && is_array(json_decode((string)file_get_contents(Nastavenie::d('data/katalog.json')), true))
  && (function () use ($idK) { @unlink(Zmena::suborZalohy($idK, 'd:data/katalog.json')); @unlink(Zmena::suborZalohy($idK, 'd:data/stranky.json')); $e = Zmena::vratit($idK); $k = Zmena::koncept(); Zmena::zahodKoncept(); return $e === null && $k['data']['katalog'] === [] && $k['data']['stranky'] === Zmena::zive()['stranky']; })());

echo "Oprava 4, etapa 1: fotky z vlastného zariadenia (účely, výrezy, nahrávky so značkou, miesta, hárok fotky)\n";
if (Zmena::koncept()) Zmena::zahodKoncept();
$D = Zmena::zive(); $DK1 = Zmena::sKonstantami($D);
$nG = count($D['galeria']['albumy'][0]['fotky']);   // fotiek v albume Naša predajňa a sklad pred skúškami tejto časti
$subor1 = fn(string $rel) => Nastavenie::w($rel);
$rozmer = function (string $rel) use ($subor1): array { $i = @getimagesize($subor1($rel)); return $i ? [$i[0], $i[1]] : [0, 0]; };
// --- účely: šírky, veľký súbor, upozornenie pod najmenšou rozumnou veľkosťou (nie odmietnutie) ---
$ocak = ['clanok' => [600, 1200], 'galeria' => [480, 720, 1290], 'hlavicka' => [600, 1200, 2400], 'karta' => [300, 600], 'karta-novinka' => [320, 640], 'letak' => [600, 1200],
         'grafika' => [480, 720, 960, 1920], 'ikona' => [240, 480], 'logo' => [160, 320], 'vyrobok' => [400, 800], 'pas' => [720, 960, 1290, 1720], 'uvod' => [1280, 1920]];
t('účely fotiek: tabuľka má všetkých 12 účelov z plánu', array_keys(Subory::UCELY) === array_keys($ocak));
$zleU = [];
foreach ($ocak as $u => $sirky) {
    if ($u === 'uvod') continue;   // tmavá fotka nižšie
    $o = Subory::fotkaUcel(nahraj("$VST/letak.jpg"), "Skúška účelu $u", $u);   // 3000 × 4000 po otočení
    if (!is_array($o)) { $zleU[] = "$u: $o"; continue; }
    if (array_column($o['webp'], 0) !== $sirky) $zleU[] = "$u: šírky " . json_encode(array_column($o['webp'], 0));
    foreach ($o['webp'] as [$w, $c]) if ($rozmer($c)[0] !== $w) $zleU[] = "$u: súbor $c má šírku " . $rozmer($c)[0];
    if ($o['zdroj'] !== 'sprava' || $o['ucel'] !== $u || !preg_match('/^[0-9a-f]{8}$/', $o['id']) || !str_contains($o['src'], '-' . $o['id'] . '-') || $o['popis'] !== '' || isset($o['varovanie'])) $zleU[] = "$u: tvar";
    if ($rozmer($o['src']) !== [$o['w'], $o['h']] || !is_file($subor1($o['velka'])) || $o['velka'] !== end($o['webp'])[1]) $zleU[] = "$u: src, velka alebo rozmery";
    if (Prostredie::avif() && array_column($o['avif'] ?? [], 0) !== Subory::UCELY[$u]['sirky']) $zleU[] = "$u: avif " . json_encode(array_column($o['avif'] ?? [], 0));
    foreach (array_merge(array_column($o['webp'], 1), array_column($o['avif'] ?? [], 1)) as $c) if (!preg_match('#^img/s/\d{4}/\d{2}/[a-z0-9-]+\.(webp|avif)$#', $c)) $zleU[] = "$u: meno $c";
}
t('účely fotiek: každý účel vyrobí svoje šírky (nikdy väčšie ako fotka), src je najväčšia šírka sady, velka najväčší súbor', !$zleU, implode(' | ', array_slice($zleU, 0, 4)));
$o = Subory::fotkaUcel(nahraj("$VST/letak.jpg"), 'Hlavička', 'hlavicka');
t('účel hlavicka: výrez pre telefón 720 × 468 (aj AVIF, ak ho server vie)', is_array($o) && ($o['vyrezy']['tel']['w'] ?? 0) === 720 && ($o['vyrezy']['tel']['h'] ?? 0) === 468 && $rozmer($o['vyrezy']['tel']['src']) === [720, 468]
  && str_ends_with($o['vyrezy']['tel']['src'], '-' . $o['id'] . '-tel-720.webp'), json_encode($o['vyrezy'] ?? null));
$o = Subory::fotkaUcel(nahraj("$VST/letak.jpg"), 'Karta novinky', 'karta-novinka');
t('účel karta-novinka: celá sada je výrez 4:3 (320 × 240 a 640 × 480)', is_array($o) && $rozmer($o['webp'][0][1]) === [320, 240] && $rozmer($o['webp'][1][1]) === [640, 480] && [$o['w'], $o['h']] === [640, 480]);
$o = Subory::fotkaUcel(nahraj("$VST/letak.jpg"), 'Grafika', 'grafika');
t('účel grafika: malý obrázok mini 208 a 312 px, veľký súbor 1920 px len ako WebP', is_array($o) && array_column($o['vyrezy']['mini']['sirky'] ?? [], 0) === [208, 312] && $rozmer($o['vyrezy']['mini']['src'])[0] === 312
  && array_column($o['avif'] ?? [[480], [720], [960]], 0) === [480, 720, 960] && !is_file($subor1(str_replace('.webp', '.avif', $o['velka']))));
$sirka = tempnam(sys_get_temp_dir(), 'sir') . '.jpg'; $im = imagecreatetruecolor(1600, 900); imagefill($im, 0, 0, imagecolorallocate($im, 60, 70, 80)); imagejpeg($im, $sirka, 85); imagedestroy($im);
$o = Subory::fotkaUcel(nahraj($sirka), 'Leták na šírku', 'letak');
$oV = Subory::fotkaUcel(nahraj("$VST/letak.jpg"), 'Leták na výšku', 'letak');
t('účel letak: fotka na šírku dostane kartu na výšku v pomere A4 (ako doteraz), fotka na výšku nie', is_array($o) && abs(($o['vyrezy']['karta']['h'] ?? 0) / max(1, $o['vyrezy']['karta']['w'] ?? 1) - M_SQRT2) < 0.01
  && ($o['vyrezy']['karta']['w'] ?? 0) === 600 && str_ends_with($o['vyrezy']['karta']['src'], '-karta.webp') && is_array($oV) && !isset($oV['vyrezy']), json_encode($o['vyrezy'] ?? null));
$mala = tempnam(sys_get_temp_dir(), 'mal') . '.jpg'; $im = imagecreatetruecolor(500, 400); imagefill($im, 0, 0, imagecolorallocate($im, 90, 90, 90)); imagejpeg($im, $mala, 85); imagedestroy($im);
$o = Subory::fotkaUcel(nahraj($mala), 'Malá fotka hore', 'hlavicka');
t('účely fotiek: fotka menšia, než účel potrebuje, sa prijme s upozornením (nie odmietnutie) a nikdy sa nezväčší', is_array($o) && str_contains($o['varovanie'] ?? '', 'Fotka je menšia, než treba na veľkú fotku hore')
  && array_column($o['webp'], 0) === [500] && $rozmer($o['src']) === [500, 400] && $rozmer($o['vyrezy']['tel']['src'])[0] <= 500, json_encode($o));
t('účely fotiek: neznámy účel sa odmietne, príliš malá fotka (pod 200 bodov) tiež, tvrdé limity ostali', is_string(Subory::fotkaUcel(nahraj($mala), 'x', 'nezmysel'))
  && is_string(Subory::fotkaUcel(nahraj("$VST/bomba.png", 'image/png'), 'x', 'galeria')) && Subory::FOTKA_MAX === 15 << 20 && Subory::MAX_STRANA === 12000 && Subory::MAX_PIXELOV === 40000000);
// --- výrez okolo najdôležitejšieho miesta: v štyroch rohoch ostane celý vnútri fotky ---
$rohy = [];
foreach (['0% 0%' => [0, 0], '100% 0%' => [1000, 0], '0% 100%' => [0, 800], '100% 100%' => [1000, 800], '' => [500, 400], '50% 50%' => [500, 400], '30% 80%' => [100, 800]] as $pos => [$x, $y]) {
    $v = Subory::vyrez(2000, 1600, 1000 / 800, $pos);   // pomer 5:4 = pomer fotky → výrez celej fotky
    $v2 = Subory::vyrez(2000, 1600, 1.0, $pos);           // štvorec 1600 × 1600: posúva sa len vodorovne
    $v3 = Subory::vyrez(2000, 1600, 2.5, $pos);           // pás 2000 × 800: posúva sa len zvislo
    if ($v !== [0, 0, 2000, 1600]) $rohy[] = "celá $pos";
    if ($v2[2] !== 1600 || $v2[3] !== 1600 || $v2[1] !== 0 || $v2[0] < 0 || $v2[0] + 1600 > 2000 || $v2[0] !== max(0, min(400, (int)round(Subory::pos($pos)[0] * 2000 - 800)))) $rohy[] = "štvorec $pos " . json_encode($v2);
    if ($v3[2] !== 2000 || $v3[3] !== 800 || $v3[0] !== 0 || $v3[1] < 0 || $v3[1] + 800 > 1600 || $v3[1] !== max(0, min(800, (int)round(Subory::pos($pos)[1] * 1600 - 400)))) $rohy[] = "pás $pos " . json_encode($v3);
}
t('výrez okolo najdôležitejšieho miesta: v rohoch aj v strede ostane celý vnútri fotky', !$rohy && Subory::vyrez(2000, 1600, 1.0, '0% 0%')[0] === 0 && Subory::vyrez(2000, 1600, 1.0, '100% 100%')[0] === 400
  && Subory::vyrez(2000, 1600, 2.5, '100% 100%')[1] === 800 && Subory::vyrez(2000, 1600, 2.5, '0% 0%')[1] === 0, implode(' | ', array_slice($rohy, 0, 3)));
t('najdôležitejšie miesto: zápis „50% 40%“, neplatný zápis = stred, z formulára len čísla 0 až 100', Subory::pos('50% 40%') === [0.5, 0.4] && Subory::pos('nezmysel') === [0.5, 0.5] && Subory::pos('150% 20%') === [0.5, 0.5]
  && Subory::posText('30', '80') === '30% 80%' && Subory::posText('101', '5') === null && Subory::posText('5;', '5') === null && Subory::posText(['x'], '5') === null && !Subory::posPlati('50% 40%; x'));
// fotka so štyrmi farebnými štvrtinami: výrez pre telefón okolo ľavého horného rohu je červený, okolo pravého dolného modrý
$stvrt = tempnam(sys_get_temp_dir(), 'stv') . '.png'; $im = imagecreatetruecolor(2400, 2400);
foreach ([[0, 0, 220, 30, 30], [1200, 0, 30, 200, 30], [0, 1200, 230, 220, 40], [1200, 1200, 30, 40, 220]] as [$x, $y, $r, $g, $b]) imagefilledrectangle($im, $x, $y, $x + 1199, $y + 1199, imagecolorallocate($im, $r, $g, $b));
imagepng($im, $stvrt); imagedestroy($im);
$farba = function (string $rel, float $kde) use ($subor1): string { $im = imagecreatefromwebp($subor1($rel)); $c = imagecolorsforindex($im, imagecolorat($im, (int)(imagesx($im) * $kde), (int)(imagesy($im) * $kde))); imagedestroy($im);
    return $c['red'] > 150 && $c['green'] < 100 ? 'cervena' : ($c['blue'] > 150 ? 'modra' : ($c['red'] > 150 ? 'zlta' : 'zelena')); };
$oA = Subory::fotkaUcel(nahraj($stvrt, 'image/png'), 'Štvrtiny', 'hlavicka', '0% 0%'); $oB = Subory::fotkaUcel(nahraj($stvrt, 'image/png'), 'Štvrtiny', 'hlavicka', '100% 100%');
t('výrez pre telefón sa robí okolo najdôležitejšieho miesta (ľavý horný roh červený, pravý dolný modrý) a pos ostane v údajoch', is_array($oA) && is_array($oB) && $farba($oA['vyrezy']['tel']['src'], 0.25) === 'cervena' && $farba($oB['vyrezy']['tel']['src'], 0.75) === 'modra'
  && $oA['pos'] === '0% 0%' && $oB['pos'] === '100% 100%' && $rozmer($oA['vyrezy']['tel']['src']) === [720, 468]);
// --- úvod: jas časti pod bielym nadpisom ---
$biela = tempnam(sys_get_temp_dir(), 'bie') . '.jpg'; $im = imagecreatetruecolor(2000, 1400); imagefill($im, 0, 0, imagecolorallocate($im, 250, 250, 250)); imagejpeg($im, $biela, 85); imagedestroy($im);
$tmava = tempnam(sys_get_temp_dir(), 'tma') . '.jpg'; $im = imagecreatetruecolor(3000, 2400); imagefill($im, 0, 0, imagecolorallocate($im, 70, 80, 90)); imagejpeg($im, $tmava, 85); imagedestroy($im);
$oT = Subory::fotkaUcel(nahraj($tmava), 'Úvod tmavá', 'uvod');
$dnesne = array_filter(array_map(fn($f) => Subory::variantZoSuboru('img/uvod/' . basename($f), 'uvod'), glob("$WEB/img/uvod/uvod-*-1[0-9][0-9][0-9].webp") ?: []), 'is_string');
t('účel uvod: biela fotka sa odmietne vetou o bielom nadpise, tmavá dostane výrez pre počítač 3:2 a pre telefón na výšku; dnešné fotky úvodu prejdú', Subory::fotkaUcel(nahraj($biela), 'Úvod biela', 'uvod') === Subory::VETA_SVETLA
  && is_array($oT) && $rozmer($oT['webp'][0][1]) === [1280, 853] && array_column($oT['vyrezy']['tel']['sirky'] ?? [], 0) === [480, 750] && $rozmer($oT['vyrezy']['tel']['src']) === [750, 1600] && !$dnesne, json_encode($dnesne));
// --- EXIF, priehľadnosť, HEIC ---
$o1 = Subory::fotkaUcel(nahraj("$VST/letak.jpg"), 'Otočená', 'clanok'); Subory::$exif = false; $o2 = Subory::fotkaUcel(nahraj("$VST/letak.jpg"), 'Otočená bez exif', 'clanok'); Subory::$exif = true;
t('fotkaUcel: otočenie podľa EXIF s rozšírením exif aj bez neho (fotka na výšku), EXIF ani GPS v súbore nie je', is_array($o1) && is_array($o2) && $o1['h'] > $o1['w'] && $o2['h'] > $o2['w'] && [$o1['w'], $o1['h']] === [$o2['w'], $o2['h']]
  && !str_contains((string)file_get_contents($subor1($o1['src'])), 'Exif') && !str_contains((string)file_get_contents($subor1($o1['src'])), 'Telefon'));
$biele = [];
foreach (['png', 'webp'] as $typ) { $o = Subory::fotkaUcel($priehladna($typ), "Priehľadné logo $typ", 'logo'); $c = $roh($o); if ($c['red'] < 250 || $c['green'] < 250 || $c['blue'] < 250) $biele[] = $typ . json_encode($c); }
t('fotkaUcel: priehľadné pozadie PNG aj WebP je na webe biele (logo)', !$biele, implode(' ', $biele));
t('fotkaUcel: fotka HEIC sa odmietne vetou, čo urobiť; SVG a súbor s programom tiež', Subory::fotkaUcel(['name' => 'IMG_0001.HEIC', 'type' => 'image/heic', 'tmp_name' => $heic, 'error' => UPLOAD_ERR_OK, 'size' => filesize($heic)], 'iPhone', 'galeria') === Subory::VETA_HEIC
  && is_string(Subory::fotkaUcel(nahraj("$VST/obr.svg"), 'x', 'galeria')) && is_string(Subory::fotkaUcel(nahraj("$VST/shell.jpg"), 'x', 'galeria')));
// --- variantZoSuboru: z veľkej fotky galérie (1290 px), ktorá už na webe je ---
$gal1290 = 'img/predajna/08-predajna-pult-1290.webp';
$v = Subory::variantZoSuboru($gal1290, 'hlavicka', '50% 45%');
$vv = Subory::variantZoSuboru($gal1290, 'hlavicka', '0% 0%', '', true);
t('variantZoSuboru: z fotky galérie 1290 px vznikne sada pre veľkú fotku hore (600 a 1200, nie 2400) s výrezom pre telefón; pôvodný súbor ostane', is_array($v) && array_column($v['webp'], 0) === [600, 1200] && $rozmer($v['vyrezy']['tel']['src']) === [720, 468]
  && str_contains($v['src'], '/08-predajna-pult-') && $v['pos'] === '50% 45%' && is_file($subor1($gal1290)), json_encode($v));
t('variantZoSuboru: len nové výrezy (po zmene najdôležitejšieho miesta), šírky sa nevyrábajú znova; cesta mimo obrázkov webu sa odmietne', is_array($vv) && !isset($vv['webp']) && !isset($vv['src']) && $rozmer($vv['vyrezy']['tel']['src']) === [720, 468]
  && is_string(Subory::variantZoSuboru('../sprava-data/nastavenie.json', 'hlavicka')) && is_string(Subory::variantZoSuboru('sprava/index.php', 'hlavicka')) && is_string(Subory::variantZoSuboru('img/neexistuje.webp', 'hlavicka'))
  && is_string(Subory::variantZoSuboru('pdf/136.pdf', 'hlavicka')));
// --- tvary v údajoch (ako doteraz) a vykreslenie existujúcimi šablónami ---
$oG = Subory::fotkaUcel(nahraj("$VST/letak.jpg"), 'Regál v predajni', 'galeria', '40% 30%');
$g = Subory::naGaleriu($oG, 'Regál s náradím v predajni');
t('tvar fotky galérie: tie isté kľúče ako pôvodné fotky albumu (id, popis, velka, src, w, h, pos, webp, avif, viditelna, zdroj)', array_keys($g) === ['id', 'popis', 'velka', 'src', 'w', 'h', 'pos', 'webp', 'avif', 'viditelna', 'zdroj']
  && $g['id'] === 'foto-' . $oG['id'] && $g['w'] === 720 && str_ends_with($g['src'], '-720.webp') && str_ends_with($g['velka'], '-1290.webp') && $g['pos'] === '40% 30%' && $g['zdroj'] === 'sprava');
$Dg = $D; array_unshift($Dg['galeria']['albumy'][0]['fotky'], $g);
$hg = Vykreslenie::vykresli('galeria-predajna', 'galeria/index.html', Zmena::sKonstantami($Dg));
$avifG = Prostredie::avif() ? '<source type="image/avif" srcset="../' . $g['avif'][0][1] . ' 480w, ../' . $g['avif'][1][1] . ' 720w" sizes="(max-width:700px) 46vw, 300px">' : '';
t('fotka galérie z nahrávky: šablóna galérie dá presne očakávané HTML (srcset 480, 720, 1290, veľká 1290, výrez okolo miesta)', str_contains($hg, '<a href="../' . $g['velka'] . '" data-lb="1" data-cap="Regál s náradím v predajni"><picture>' . $avifG
  . '<img src="../' . $g['src'] . '" srcset="../' . $g['webp'][0][1] . ' 480w, ../' . $g['webp'][1][1] . ' 720w, ../' . $g['webp'][2][1] . ' 1290w" sizes="(max-width:700px) 46vw, 300px" width="720" height="' . $g['h'] . '" alt="Regál s náradím v predajni" style="object-position:40% 30%" loading="lazy" decoding="async"></picture></a>'), substr($hg, 0, 900));
$oL = Subory::fotkaUcel(nahraj($sirka), 'Leták', 'letak'); $l = Subory::naLetak($oL); $stL = Subory::fotka(nahraj($sirka), 'Leták', [600, 1200], true);
t('tvar letáku akcie: rovnaké kľúče a rozmery ako doterajšie nahratie (sirky, avif, w, h, src, velka) a rovnaký výrez na kartu', is_array($stL) && array_keys($l) === array_keys(array_diff_key($stL, ['karta' => 1]))
  && [$l['w'], $l['h'], array_column($l['sirky'], 0)] === [$stL['w'], $stL['h'], array_column($stL['sirky'], 0)] && [$oL['vyrezy']['karta']['w'], $oL['vyrezy']['karta']['h']] === [$stL['karta']['w'], $stL['karta']['h']]);
$oK = Subory::fotkaUcel(nahraj("$VST/foto-2.jpg"), 'Tvárnice karta', 'karta'); $k = Subory::naKartu($oK);
t('tvar obrázka na karte akcie: src a rozmery 300 px, 600 px len v srcset, foto: true (celá fotka bez výrezu)', $k['foto'] === true && $k['w'] === 300 && $k['h'] === 225 && str_ends_with($k['src'], '-300.webp') && array_column($k['sirky'], 0) === [300, 600] && !isset($oK['vyrezy']));
$oB1 = Subory::fotkaUcel(nahraj("$VST/foto-1.jpg"), 'Dlažba', 'clanok'); $b1 = Bloky::fotkaBloku($oB1, 'Dlažba na dvore');
$hb = Vykreslenie::bloky_html([['id' => 'abcdef', 'typ' => 'fotky', 'fotky' => [$b1]]], 'novinky/x.html');
t('tvar fotky v časti stránky: kľúče ako doteraz a šablóna dá fotku so srcset 600 a 1200 a popisom', array_keys($b1) === ['zdroj', 'velka', 'src', 'w', 'h', 'webp', 'avif', 'popis'] && $b1['src'] === $b1['velka'] && $b1['w'] === 1200
  && str_contains($hb, '../' . $b1['webp'][0][1] . ' 600w, ../' . $b1['webp'][1][1] . ' 1200w') && str_contains($hb, 'Dlažba na dvore') && !str_contains($hb, 'abcdef'), $hb);
// --- nahrávky so značkou ---
$_SESSION['ucet'] = 'Mário'; Nahravky::$relaciaTest = 'relacia-a';
$oN = Subory::fotkaUcel(nahraj("$VST/foto-3.jpg"), 'Značka', 'galeria');
$tz = Nahravky::vytvor('fotka', 'galeria:predajna', 'foto', $oN);
$subNahr = Nastavenie::d('nahravky.json');
t('nahrávka: značka má 32 znakov, záznam je v priečinku údajov s účtom, prihlásením, miestom, poľom a účelom', (bool)preg_match('/^[0-9a-f]{32}$/', $tz) && is_file($subNahr)
  && ($zz = array_values(array_filter(Ulozisko::citajJson($subNahr, []), fn($x) => $x['t'] === $tz))[0] ?? null) !== null && $zz['ucet'] === 'Mário' && $zz['relacia'] === 'relacia-a' && $zz['miesto'] === 'galeria:predajna'
  && $zz['pole'] === 'foto' && $zz['ucel'] === 'galeria' && $zz['pouzity'] === false && $zz['vysledok']['src'] === $oN['src']);
$_SESSION['ucet'] = 'Lajko'; $cudziUcet = Nahravky::zaznam($tz, 'fotka', 'galeria:predajna', 'foto'); $_SESSION['ucet'] = 'Mário';
Nahravky::$relaciaTest = 'relacia-b'; $cudziaRel = Nahravky::zaznam($tz, 'fotka', 'galeria:predajna', 'foto'); Nahravky::$relaciaTest = 'relacia-a';
t('nahrávka: značka iného účtu, iného prihlásenia, iného miesta, iného poľa a iného druhu neplatí; vymyslená a pokazená tiež', $cudziUcet === null && $cudziaRel === null && Nahravky::zaznam($tz, 'fotka', 'galeria:grafika', 'foto') === null
  && Nahravky::zaznam($tz, 'fotka', 'galeria:predajna', 'letak_foto') === null && Nahravky::zaznam($tz, 'pdf', 'galeria:predajna', 'foto') === null && Nahravky::zaznam(str_repeat('a', 32), 'fotka', 'galeria:predajna') === null
  && Nahravky::zaznam(['x'], 'fotka', 'galeria:predajna') === null && Nahravky::zaznam('../../x', 'fotka', 'galeria:predajna') === null && is_array(Nahravky::zaznam($tz, 'fotka', 'galeria:predajna', 'foto')));
// podvrhnutá cesta vo formulári sa nepoužije: do údajov ide len to, čo si server zapísal pri nahratí
$mG = Miesto::najdi($D, 'galeria:predajna');
[$nove, $e] = Nahravky::fotky(['foto_t' => [$tz], 'src' => 'img/logo.png', 'foto' => ['src' => '../../../etc/passwd'], 'velka' => 'sprava/index.php'], [], 'foto', 'galeria:predajna', 'galeria', 'x', 40);
[$Dn, $e2] = Miesto::pridaj($D, $mG, $nove);
t('nahrávka vo formulári: cesty poslané formulárom sa ignorujú, fotka má cesty zapísané serverom', $e === null && $e2 === null && count($nove) === 1 && $Dn['galeria']['albumy'][0]['fotky'][0]['src'] === $oN['src']
  && !str_contains(json_encode($Dn['galeria']), 'passwd') && !str_contains(json_encode($Dn['galeria']), 'logo.png'));
[$znova] = Nahravky::fotky(['foto_t' => [$tz, $tz]], [], 'foto', 'galeria:predajna', 'galeria', 'x', 40);
t('nahrávka: tá istá značka dvakrát v jednej požiadavke sa použije raz', count($znova) === 0 && count($nove) === 1);
// úprava sa neuložila (napr. zmena z iného zariadenia): značka platí ďalej; po uložení už nie
Nahravky::nechaj();
[$nove2] = Nahravky::fotky(['foto_t' => $tz], [], 'foto', 'galeria:predajna', 'galeria', 'x', 40);
$ePred = Zmena::ulozKoncept($Dn, 'Nová fotka v galérii');
[$nove3] = Nahravky::fotky(['foto_t' => [$tz]], [], 'foto', 'galeria:predajna', 'galeria', 'x', 40);
t('nahrávka: po neuloženom formulári platí ďalej (fotku netreba vyberať znova), po uložení úpravy je použitá a druhýkrát neplatí', count($nove2) === 1 && $ePred === null && count($nove3) === 0
  && (array_values(array_filter(Ulozisko::citajJson($subNahr, []), fn($x) => $x['t'] === $tz))[0]['pouzity'] ?? null) === true);
// vypršaná značka (24 hodín)
$tStara = Nahravky::vytvor('fotka', 'galeria:predajna', 'foto', Subory::fotkaUcel(nahraj("$VST/foto-4.jpg"), 'Stará nahrávka', 'galeria'));
$staraSubory = array_column(array_values(array_filter(Ulozisko::citajJson($subNahr, []), fn($x) => $x['t'] === $tStara))[0]['vysledok']['webp'], 1);
Ulozisko::upravJson($subNahr, function ($d) use ($tStara) { foreach ($d as &$x) if ($x['t'] === $tStara) $x['cas'] = time() - 86401; return $d; }, []);
t('nahrávka: po 24 hodinách neplatí', Nahravky::zaznam($tStara, 'fotka', 'galeria:predajna', 'foto') === null && is_file($subor1($staraSubory[0])));
// upratanie: vypršaná nepoužitá nahrávka zmizne aj so súbormi; fotka v rozpracovanej zmene, platná nahrávka a fotka v zálohe ostanú
$tCaka = Nahravky::vytvor('fotka', 'galeria:predajna', 'foto', $oCaka = Subory::fotkaUcel(nahraj("$VST/foto-5.jpg"), 'Čakajúca nahrávka', 'galeria'));
Ulozisko::upravJson(Nastavenie::d('subory.json'), function ($d) { foreach ($d as &$x) if (in_array('pdf', [$x['druh']], true) === false && str_contains(json_encode($x['subory']), 'stara-nahravka')) $x['cas'] = time() - 86400; return $d; }, []);
$zmazane = Nahravky::uprac();
t('upratanie nahrávok: vypršaná nepoužitá zmizne zo zoznamu aj z webu; fotka rozpracovanej zmeny a fotka platnej nahrávky ostanú', $zmazane >= 3 && !is_file($subor1($staraSubory[0])) && !is_file($subor1($staraSubory[1]))
  && !array_filter(Ulozisko::citajJson($subNahr, []), fn($x) => $x['t'] === $tStara) && is_file($subor1($oN['src'])) && is_file($subor1($oN['velka'])) && is_file($subor1($oCaka['src'])), "zmazaných $zmazane");
$r = Zmena::priprav(); $ez = Zmena::zverejni();
t('nová fotka galérie: zverejnenie prejde a galéria ju ukáže prvú, s popisom „Naša predajňa a sklad – fotka N“ (N = poradie v albume)', !$r['chyby'] && $ez === null && str_contains((string)file_get_contents("$WEB/galeria/index.html"), basename($oN['src']))
  && Zmena::zive()['galeria']['albumy'][0]['fotky'][0]['popis'] === 'Naša predajňa a sklad – fotka ' . ($nG + 1), implode(' | ', $r['chyby']) . (string)$ez);
// skutočné odstránenie: fotka zmizne z údajov; súbor ostane, kým ho drží záloha (Vrátiť v Histórii)
$D2 = Zmena::zive(); $mG = Miesto::najdi($D2, 'galeria:predajna'); $idN = $D2['galeria']['albumy'][0]['fotky'][0]['id'];
[$D3, $e] = Miesto::zmaz($D2, $mG, $idN);
$vetyZ = Rozdiel::vety($D2, $D3);
[$ez2] = $zverejniM($D3, 'Odstránená fotka v galérii');
$poZmaz = Subory::upratNepouzite(0);
t('odstránenie fotky galérie: zmizne z údajov aj z webu, zoznam zmien ju pomenuje; súbor ostáva, kým ho potrebuje záloha v Histórii', $e === null && $ez2 === null && count($D3['galeria']['albumy'][0]['fotky']) === $nG
  && in_array('Galéria Naša predajňa a sklad: odstránená fotka „Naša predajňa a sklad – fotka ' . ($nG + 1) . '“', $vetyZ, true) && !in_array('Galéria Naša predajňa a sklad: iné poradie fotiek', $vetyZ, true)
  && !str_contains((string)file_get_contents("$WEB/galeria/index.html"), basename($oN['src'])) && is_file($subor1($oN['src'])), json_encode($vetyZ, JSON_UNESCAPED_UNICODE));
// zahodenie rozpracovanej zmeny nezmaže fotku, ktorá ešte čaká v platnej nahrávke (iný formulár)
$oZ = Subory::fotkaUcel(nahraj("$VST/foto-1.jpg"), 'Zahodená zmena', 'galeria');
[$Dz1] = Miesto::pridaj(Zmena::zive(), Miesto::najdi(Zmena::zive(), 'galeria:predajna'), [$oZ]);
Zmena::ulozKoncept($Dz1, 'Nová fotka v galérii'); Zmena::zahodKoncept();
t('zahodená zmena: jej fotka zmizne z webu, fotka čakajúca v platnej nahrávke ostane', !is_file($subor1($oZ['src'])) && is_file($subor1($oCaka['src'])) && is_array(Nahravky::zaznam($tCaka, 'fotka', 'galeria:predajna', 'foto')));
t('základ mena nahratého súboru: všetky šírky, AVIF aj výrezy jednej fotky patria k sebe', Subory::zakladMena('img/s/2026/12/dvor-3a9c1e2b-720.webp') === 'img/s/2026/12/dvor-3a9c1e2b'
  && Subory::zakladMena('img/s/2026/12/dvor-3a9c1e2b-tel-720.avif') === 'img/s/2026/12/dvor-3a9c1e2b' && Subory::zakladMena('img/s/2026/12/dvor-3a9c1e2b-karta.webp') === 'img/s/2026/12/dvor-3a9c1e2b'
  && Subory::zakladMena('pdf/s/2026/12/letak-3a9c1e2b.pdf') === 'pdf/s/2026/12/letak-3a9c1e2b.pdf');
// záloha pre programátora berie aj súbory výrezov (meno s -tel-720)
$oH = Subory::fotkaUcel(nahraj("$VST/foto-2.jpg"), 'Do zálohy', 'hlavicka');
t('záloha pre programátora: súbory výrezov (…-tel-720.webp) sú v nej', isset(Export::subory()[0][$oH['vyrezy']['tel']['src']]) && isset(Export::subory()[0][$oH['src']]));
// --- bez JS: fotky poslané priamo vo formulári (najviac 3 naraz) ---
$viac = function (array $subory): array { $f = ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => []]; foreach ($subory as $s) { $x = nahraj($s); foreach ($f as $k => $_) $f[$k][] = $x[$k]; } return ['foto' => $f]; };
$Dv = Zmena::zive(); $mG = Miesto::najdi($Dv, 'galeria:predajna');
[$n3, $e3] = Nahravky::fotky([], $viac(["$VST/foto-1.jpg", "$VST/foto-2.jpg", "$VST/foto-3.jpg"]), 'foto', 'galeria:predajna', 'galeria', 'Tri naraz', 40);
[$Dv3, $e3b] = Miesto::pridaj($Dv, $mG, $n3);
[$n4, $e4] = Nahravky::fotky([], $viac(["$VST/foto-1.jpg", "$VST/foto-2.jpg", "$VST/foto-3.jpg", "$VST/foto-4.jpg"]), 'foto', 'galeria:predajna', 'galeria', 'Štyri naraz', 40);
Nahravky::nechaj(); $_SESSION['nahravky'] = $_SESSION['nahravky'] ?? [];
t('bez JS: 3 fotky v jednej požiadavke sa pridajú (na začiatok albumu v poradí výberu, s predvoleným popisom), štvrtú server odmietne vetou', $e3 === null && $e3b === null && count($n3) === 3
  && array_column(array_slice($Dv3['galeria']['albumy'][0]['fotky'], 0, 3), 'popis') === ['Naša predajňa a sklad – fotka ' . ($nG + 3), 'Naša predajňa a sklad – fotka ' . ($nG + 2), 'Naša predajňa a sklad – fotka ' . ($nG + 1)]
  && $Dv3['galeria']['albumy'][0]['fotky'][0]['src'] === $n3[0]['src'] && $e4 === Nahravky::VETA_NARAZ && count($n4) === 3, (string)$e3 . (string)$e3b . ' | ' . (string)$e4);
$cak = Nahravky::cakajuce('fotka', 'galeria:predajna', 'foto');
t('bez JS: fotky z odmietnutého formulára ostali vybrané (značky), formulár ich ukáže a netreba ich posielať znova', count($cak) >= 3 && str_contains(Ui::fotky('foto', 'galeria:predajna'), 'Naraz najviac 3 fotky.')
  && (function () use ($cak) { $_SESSION['nahravky'] = array_column($cak, 0); $h = Ui::fotky('foto', 'galeria:predajna'); return substr_count($h, 'name="foto_t[]"') === count($cak) && !str_contains($h, ' required')
      && str_contains($h, '<small class="fronta-stav" role="status">Fotky ostali vybrané. Netreba ich vyberať znova.</small>') && !str_contains(Ui::fotky('foto', 'galeria:predajna'), 'fronta-stav'); })());
// --- miesta: kľúče, účely, úkony s jednou fotkou ---
$Dm = Zmena::zive();
$neplatne = ['', 'galeria', 'galeria:neexistuje', 'galeria:predajna:x', 'akcia:nova:hlavicka', 'akcia:neexistuje:letak', 'novinka:../x:fotky', 'blok:dekoracne-kamene:zzzzzz', 'kat:x:y', 'GALERIA:predajna', "galeria:predajna\n", 'cennik:x'];
t('miesta: neznámy kľúč, cesta namiesto kľúča aj položka, ktorá neexistuje, sa odmietnu', !array_filter($neplatne, fn($k) => Miesto::najdi($Dm, $k) !== null) && Miesto::najdi($Dm, ['galeria:predajna']) === null && Miesto::najdi($Dm, null) === null);
$ucelyM = array_map(fn($k) => Miesto::najdi($Dm, $k)['ucel'] ?? null, ['galeria:predajna' => 'galeria:predajna', 'galeria:letaky' => 'galeria:letaky', 'galeria:grafika' => 'galeria:grafika', 'akcia:porfix:letak' => 'akcia:porfix:letak',
    'akcia:nova:karta' => 'akcia:nova:karta', 'novinka:nova:fotky' => 'novinka:nova:fotky', 'novinka:dekoracne-kamene:fotky' => 'novinka:dekoracne-kamene:fotky']);
t('miesta: každé miesto má svoj účel fotky; miesta len na PDF fotky neprijmú', $ucelyM === ['galeria:predajna' => 'galeria', 'galeria:letaky' => 'letak', 'galeria:grafika' => 'grafika', 'akcia:porfix:letak' => 'letak', 'akcia:nova:karta' => 'karta',
    'novinka:nova:fotky' => 'clanok', 'novinka:dekoracne-kamene:fotky' => 'clanok'] && Miesto::najdi($Dm, 'cennik:pdf')['fotky'] === false && Miesto::najdi($Dm, 'akcia:porfix:pdf')['fotky'] === false
  && Miesto::najdi($Dm, 'novinka:nova:pdf')['fotky'] === false && Miesto::najdi($Dm, 'galeria:predajna')['zoznam'] === true && Miesto::najdi($Dm, 'akcia:porfix:letak')['zoznam'] === false, json_encode($ucelyM));
$mG = Miesto::najdi($Dm, 'galeria:predajna'); $f3 = $Dm['galeria']['albumy'][0]['fotky'][2];
$oV = Subory::fotkaUcel(nahraj("$VST/foto-4.jpg"), 'Výmena', 'galeria');
[$Dx, $e] = Miesto::vymen($Dm, $mG, $f3['id'], $oV); $n3f = $Dx['galeria']['albumy'][0]['fotky'][2];
t('vymeniť fotku na tom istom mieste: ostane tretia, s tým istým id a popisom, súbory sú nové; zoznam zmien hovorí nahradená', $e === null && $n3f['id'] === $f3['id'] && $n3f['popis'] === $f3['popis'] && $n3f['src'] === $oV['src'] && $n3f['zdroj'] === 'sprava'
  && count($Dx['galeria']['albumy'][0]['fotky']) === count($Dm['galeria']['albumy'][0]['fotky']) && count(Rozdiel::vety($Dm, $Dx)) === 1 && str_starts_with(Rozdiel::vety($Dm, $Dx)[0], 'Galéria Naša predajňa a sklad: nahradená fotka „' . mb_substr($f3['popis'], 0, 20)), json_encode(Rozdiel::vety($Dm, $Dx), JSON_UNESCAPED_UNICODE));
[$Dp, $e] = Miesto::popis($Dm, $mG, $f3['id'], 'Nový popis tretej fotky v predajni'); [, $eKr] = Miesto::popis($Dm, $mG, $f3['id'], 'krátky'); [, $eNe] = Miesto::popis($Dm, $mG, 'neexistuje', 'Nový popis fotky, ktorá nie je');
t('popis fotky galérie: zmení sa, krátky sa odmietne (čítajú ho nevidiaci a Google), fotka s cudzím id neexistuje', $e === null && $Dp['galeria']['albumy'][0]['fotky'][2]['popis'] === 'Nový popis tretej fotky v predajni' && is_string($eKr) && $eNe === 'Fotka neexistuje.');
[$Dpo, $e] = Miesto::posun($Dm, $mG, $f3['id'], -1); [$Dpo2] = Miesto::posun($Dm, $mG, $Dm['galeria']['albumy'][0]['fotky'][0]['id'], -1);
t('posun fotky: o jedno miesto dopredu, prvá dopredu ostane prvá', $e === null && $Dpo['galeria']['albumy'][0]['fotky'][1]['id'] === $f3['id'] && $Dpo['galeria']['albumy'][0]['fotky'][2]['id'] === $Dm['galeria']['albumy'][0]['fotky'][1]['id'] && Pomocne::rovnake($Dpo2, $Dm));
[$Ds, $e] = Miesto::stred($Dm, $mG, $f3['id'], '20', '70'); [, $eS] = Miesto::stred($Dm, $mG, $f3['id'], '200', '70');
t('čo musí byť na fotke vždy vidieť: uloží sa ako pos a galéria podľa neho fotku oreže; nezmysel sa odmietne', $e === null && $Ds['galeria']['albumy'][0]['fotky'][2]['pos'] === '20% 70%' && is_string($eS)
  && str_contains(Vykreslenie::vykresli('galeria-predajna', 'galeria/index.html', Zmena::sKonstantami($Ds)), 'style="object-position:20% 70%"'));
// hárok fotky: miesto z formulára. Ťuknutie (bx, by) má prednosť; výber hore / v strede / dole, ktorý majiteľ nezmenil,
// presne označené miesto nemení (tlačidlá uloženia posielajú výber vždy, aj keď sa mení len popis)
require_once "$WEB/sprava/obrazovky/fotky.php";
$fS = $Ds['galeria']['albumy'][0]['fotky'][2];
t('hárok fotky: nezmenený výber miesto nemení, zmenený ho nastaví, ťuknutie na fotku má prednosť; fotka bez miesta je „v strede“',
  foto_stred_z_formulara(['x' => '0', 'y' => '100', 'bx' => '', 'by' => ''], $fS) === null && foto_stred_z_formulara(['x' => '0', 'y' => '0'], $fS) === ['0', '0']
  && foto_stred_z_formulara(['x' => '0', 'y' => '100', 'bx' => '31', 'by' => '64'], $fS) === ['31', '64'] && foto_stred_z_formulara([], $fS) === null && foto_stred_z_formulara(['x' => ['0'], 'y' => '0'], $fS) === null
  && foto_stred_z_formulara(['x' => '50', 'y' => '50'], ['pos' => '']) === null && foto_stred_z_formulara(['x' => '100', 'y' => '50'], ['pos' => '']) === ['100', '50']
  && [foto_blizko(0.0), foto_blizko(0.33), foto_blizko(0.5), foto_blizko(0.67), foto_blizko(1.0)] === [0, 0, 50, 100, 100]);
[$DsG, $eSG] = Miesto::stred($Dm, Miesto::najdi($Dm, 'galeria:grafika'), $Dm['galeria']['albumy'][2]['fotky'][0]['id'], '20', '70');
t('čo musí byť na fotke vidieť sa dá označiť len tam, kde web fotku orezáva (obrázok v albume grafiky je celý: odmietnuté, údaje ostali)', is_string($eSG) && $DsG === $Dm
  && Miesto::maStred($mG, $f3) && !Miesto::maStred(Miesto::najdi($Dm, 'galeria:letaky'), $f3) && Miesto::maStred(Miesto::najdi($Dm, 'galeria:letaky'), ['vyrezy' => ['tel' => ['src' => 'x']]]));
t('zoznam zmien pomenuje aj iný výrez fotky (len miesto, popis a súbor ostali)', count(Rozdiel::vety($Dm, $Ds)) === 1 && str_starts_with(Rozdiel::vety($Dm, $Ds)[0], 'Galéria Naša predajňa a sklad: iný výrez fotky „' . mb_substr($f3['popis'], 0, 20)), implode(' | ', Rozdiel::vety($Dm, $Ds)));
$jedna = $Dm; $jedna['galeria']['albumy'][0]['fotky'] = [$f3]; [, $eJ] = Miesto::zmaz($jedna, Miesto::najdi($jedna, 'galeria:predajna'), $f3['id']);
$gr = Miesto::najdi($Dm, 'galeria:grafika'); $Dgr = $Dm; foreach ($Dm['galeria']['albumy'][2]['fotky'] as $x) [$Dgr] = Miesto::zmaz($Dgr, $gr, $x['id']);
t('odstránenie: v albume fotiek musí ostať aspoň jedna, album grafiky smie ostať prázdny', $eJ === 'V albume musí ostať aspoň jedna fotka.' && $Dgr['galeria']['albumy'][2]['fotky'] === []);
// fotky v časti stránky novinky (nemajú id v údajoch: odvodené z cesty, nikdy sa nevykresľuje)
$iMF = Obsah::index($Dm, 'magic-floor-vynilova-podlaha'); $bMF = array_values(array_filter($Dm['novinky']['novinky'][$iMF]['bloky'], fn($b) => $b['typ'] === 'fotky'))[0];
$mB = Miesto::najdi($Dm, 'blok:magic-floor-vynilova-podlaha:' . $bMF['id']); $fB = Miesto::fotky($Dm, $mB);
$oV2 = Subory::fotkaUcel(nahraj("$VST/foto-5.jpg"), 'Magic Floor', 'clanok');
[$Db, $e] = Miesto::vymen($Dm, $mB, Miesto::idFotky($fB[0]), $oV2); $fB2 = Miesto::fotky($Db, $mB);
t('fotka v časti stránky novinky: výmena na tom istom mieste (prvá ostane prvá, popis ostane), počítadlo verzie novinky sa zvýši, id sa do údajov nepridáva', $mB !== null && $mB['zoznam'] && $e === null && count($fB2) === count($fB)
  && $fB2[0]['src'] === $oV2['src'] && $fB2[0]['popis'] === Bloky::bezTucneho(Miesto::popisFotky($fB[0])) && !isset($fB2[0]['id']) && array_slice($fB2, 1) === array_slice($fB, 1)
  && $Db['novinky']['novinky'][$iMF]['verzia'] === $Dm['novinky']['novinky'][$iMF]['verzia'] + 1 && (bool)preg_match('/^f[0-9a-f]{8}$/', Miesto::idFotky($fB[0])), (string)$e);
[$Db2, $e] = Miesto::pridaj($Dm, $mB, [Subory::fotkaUcel(nahraj("$VST/foto-1.jpg"), 'Magic Floor', 'clanok'), Subory::fotkaUcel(nahraj("$VST/foto-2.jpg"), 'Magic Floor', 'clanok')]);
[$Db3, $e3] = Obsah::blok($Dm, 'magic-floor-vynilova-podlaha', $bMF['id'], ['verzia' => $Dm['novinky']['novinky'][$iMF]['verzia']], $viac(["$VST/foto-1.jpg", "$VST/foto-2.jpg"]));
t('fotky v časti stránky: viac naraz ide na koniec (cez miesto aj cez formulár časti bez ďalších polí), pôvodné ostanú v poradí', $e === null && count(Miesto::fotky($Db2, $mB)) === count($fB) + 2 && array_slice(Miesto::fotky($Db2, $mB), 0, count($fB)) === $fB
  && $e3 === null && count(Miesto::fotky($Db3, $mB)) === count($fB) + 2 && array_slice(Miesto::fotky($Db3, $mB), 0, count($fB)) === $fB, (string)$e . (string)$e3);
// fotka k výrobku v časti Výrobky: značka nahrávky pri výrobku, ktorý už je (vf_t[r0]), a súbor poslaný priamo pri
// novom výrobku (vf[n1], bez JS); značka nahratá pre iný výrobok sa nepoužije
$vMF = null; foreach ($Dm['novinky']['novinky'][$iMF]['bloky'] as $x) if ($x['typ'] === 'vyrobky') { $vMF = $x; break; }
$mV = 'blok:magic-floor-vynilova-podlaha:' . $vMF['id'];
$tV = Nahravky::vytvor('fotka', $mV, 'vf[r0]', Subory::fotkaUcel(nahraj("$VST/foto-3.jpg"), 'Výrobok', 'clanok'));
$postV = $formV($vMF, (string)$Dm['novinky']['novinky'][$iMF]['verzia']);
$postV['poradie'][] = 'n1'; $postV['v']['n1'] = ['nazov' => 'Nový výrobok s fotkou', 'text' => '', 'zoznam' => ''];
$sV = nahraj("$VST/foto-4.jpg"); $filesV = ['vf' => array_map(fn($x) => ['n1' => $x], $sV)];
[$Dv1, $eV, , $blV] = Obsah::blok($Dm, 'magic-floor-vynilova-podlaha', $vMF['id'], $postV + ['vf_t' => ['r0' => $tV, 'r1' => $tV]], $filesV);
$pV = $blV['polozky'] ?? []; $f0 = end($pV[0]['fotky']); $fN = $pV[count($pV) - 1]['fotky'] ?? [];
t('fotka k výrobku: značka pri výrobku, ktorý už je, a súbor poslaný priamo pri novom výrobku pridajú po jednej fotke (600 a 1200 px); značka iného výrobku sa nepoužije',
  $eV === null && count($pV) === count($vMF['polozky']) + 1 && count($pV[0]['fotky']) === count($vMF['polozky'][0]['fotky']) + 1 && ($f0['zdroj'] ?? '') === 'sprava' && array_column($f0['webp'], 0) === [600, 1200]
  && count($pV[1]['fotky']) === count($vMF['polozky'][1]['fotky']) && count($fN) === 1 && ($fN[0]['zdroj'] ?? '') === 'sprava' && $fN[0]['src'] !== $f0['src'] && Bloky::bezTucneho((string)$pV[count($pV) - 1]['nazov']) === Typografia::txt('Nový výrobok s fotkou'), (string)$eV);
Nahravky::nechaj(); unset($_SESSION['nahravky']);
// akcia: leták a obrázok na karte zo značky nahrávky (nová akcia má miesto akcia:nova:…)
$tL = Nahravky::vytvor('fotka', 'akcia:nova:letak', 'letak_foto', Subory::fotkaUcel(nahraj($sirka), 'Akcia so značkou', 'letak'));
$tK = Nahravky::vytvor('fotka', 'akcia:nova:karta', 'karta_foto', Subory::fotkaUcel(nahraj("$VST/foto-2.jpg"), 'Akcia so značkou karta', 'karta'));
$tCudzia = Nahravky::vytvor('fotka', 'akcia:porfix:letak', 'letak_foto', Subory::fotkaUcel(nahraj($sirka), 'Cudzie miesto', 'letak'));
$postA = ['nazov' => 'Akcia so značkou fotky', 'stitok' => 'Akciová cena', 'karta' => 'Skúšobná akcia, ktorej leták a obrázok na karte prišli ako značky nahrávok, nie ako súbory.'];
[$Da, $e, , $idA] = Ulohy::akcia($Dm, null, $postA + ['letak_foto_t' => $tL, 'karta_foto_t' => $tK], []);
$aN = $e === null ? $Da['akcie']['akcie'][Ulohy::index($Da, $idA)] : [];
[$Da2, $e2, , $idA2] = Ulohy::akcia($Dm, null, $postA + ['letak_foto_t' => $tCudzia], []);
t('akcia: leták a obrázok na karte zo značiek nahrávok (tvar údajov ako doteraz); značka z iného miesta sa nepoužije', $e === null && array_column($aN['letak']['sirky'] ?? [], 0) === [600, 1200] && ($aN['nahlad']['foto'] ?? false) === true
  && ($aN['nahlad']['w'] ?? 0) === 300 && $e2 === null && $Da2['akcie']['akcie'][Ulohy::index($Da2, $idA2)]['letak'] === null, (string)$e . (string)$e2);
// PDF: súbor poslaný priamo dostane značku, pri chybe formulára ostane vybraný
[$pdf1, $e] = Nahravky::pdf([], ['pdf_novy' => nahraj("$VST/letak.pdf", 'application/pdf')], 'pdf_novy', 'akcia:porfix:pdf', 'Leták Porfix');
Nahravky::nechaj(); $cakPdf = Nahravky::cakajuce('pdf', 'akcia:porfix:pdf', 'pdf_novy');
[$pdf2] = Nahravky::pdf(['pdf_novy_t' => $cakPdf[0][0] ?? ''], [], 'pdf_novy', 'akcia:porfix:pdf', 'Leták Porfix');
[$pdf3, $e3] = Nahravky::pdf([], ['pdf_novy' => nahraj("$VST/zly.pdf", 'application/pdf')], 'pdf_novy', 'akcia:porfix:pdf', 'Zlé PDF');
t('PDF vo formulári: po chybe formulára ostane vybrané (značka), druhé odoslanie ho použije; PDF s programom sa odmietne', $e === null && is_array($pdf1) && count($cakPdf) === 1 && is_array($pdf2) && $pdf2['subor'] === $pdf1['subor'] && $pdf3 === null && is_string($e3));
// spoločné časti obrazoviek
$hF = Ui::fotka('letak_foto', 'akcia:nova:letak', ['nadpis' => 'Fotka letáku']); $hS = Ui::subory('cennik_pdf', 'cennik:pdf', ['povinne' => true]); $hU = Ui::ulozit();
t('spoločné časti obrazoviek: jedna fotka, fotky (viac naraz), súbory PDF a dve tlačidlá uloženia', str_contains($hF, 'type="file" name="letak_foto"') && str_contains($hF, 'data-miesto="akcia:nova:letak"') && str_contains($hF, 'data-znacka="letak_foto_t"')
  && str_contains(Ui::fotky('foto', 'galeria:predajna'), 'name="foto[]" multiple') && str_contains(Ui::fotka('vf[r2]', 'blok:x:abcdef'), 'data-znacka="vf_t[r2]"') && str_contains(Ui::fotka('vf[__N__]', 'blok:x:abcdef'), 'data-znacka="vf_t[__N__]"') && str_contains($hS, 'accept="application/pdf,.pdf" required')
  && str_contains($hU, 'name="po" value="nahlad">Pozrieť a zverejniť</button>') && str_contains($hU, 'name="po" value="spat">Uložiť a zmeniť ešte niečo</button>'));
$zdrojaky = '';
foreach (array_merge(glob("$WEB/sprava/obrazovky/*.php"), glob("$WEB/sprava/jadro/*.php")) as $f) if (basename($f) !== 'Ui.php') $zdrojaky .= file_get_contents($f);
t('pole na súbor je len v spoločných častiach (Ui::fotka, fotky, subory), obrazovky vlastné nemajú', !preg_match('/type="?file/', $zdrojaky) && substr_count((string)file_get_contents("$WEB/sprava/jadro/Ui.php"), 'type="file"') === 3);
t('návrat z náhľadu na hárok fotky: len so známym kľúčom miesta a id fotky', Zmena::navrat(['navrat' => ['foto', ['m' => 'galeria:predajna', 'foto' => 'foto-ab12cd34']]]) === ['foto', ['m' => 'galeria:predajna', 'foto' => 'foto-ab12cd34']]
  && Zmena::navrat(['navrat' => ['foto', ['m' => '../../x', 'foto' => '<script>']]]) === ['foto', []]);
// --- neuložený formulár: čo ostane vybrané a čo treba vybrať znova ---
$postPred = $_POST; $filesPred = $_FILES;
Nahravky::nechaj(); unset($_SESSION['nahravky']);
$oK = Subory::fotkaUcel(nahraj("$VST/foto-1.jpg"), 'Leták', 'letak'); $tK = Nahravky::vytvor('fotka', 'akcia:porfix:letak', 'letak_foto', $oK);
$_POST = ['_t' => str_repeat('a', 32), 'letak_foto_t' => $tK, 'vf_t' => ['r1' => str_repeat('b', 32)], 'seo_t' => 'Titulok', 'nazov' => 'x']; $_FILES = [];
$vetaK = Nahravky::nechaj(); $zozK = $_SESSION['nahravky'] ?? [];
$hK = Ui::fotka('letak_foto', 'akcia:porfix:letak', ['povinne' => true]);
t('neuložený formulár (chyba v texte, k fotke sa úprava nedostala): značka z formulára ostane vybraná; ochrana formulára ani obyčajný text medzi značky nejdú', $vetaK === '' && in_array($tK, $zozK, true)
  && !in_array(str_repeat('a', 32), $zozK, true) && !in_array('Titulok', $zozK, true) && str_contains($hK, 'type="checkbox" name="letak_foto_t" value="' . $tK . '" checked')
  && str_contains($hK, '<small class="fronta-stav" role="status">Fotka ostala vybraná. Netreba ju vyberať znova.</small>') && !str_contains($hK, ' required')
  && !isset($_SESSION['nahravky']) && !str_contains(Ui::fotka('letak_foto', 'akcia:porfix:letak'), 'fronta-stav'), json_encode($zozK));
$_POST = []; $_FILES = ['letak_foto' => nahraj("$VST/foto-2.jpg")];
$veta1 = Nahravky::nechaj();
[$nx, $ex] = Nahravky::fotky([], $_FILES, 'letak_foto', 'akcia:porfix:letak', 'letak', 'Leták');
$veta2 = Nahravky::nechaj(); $cak2 = Nahravky::cakajuce('fotka', 'akcia:porfix:letak', 'letak_foto');
$_FILES = ['pdf_novy' => ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0]];
$veta3 = Nahravky::nechaj(); $_FILES = [];
t('bez JS: súbor, ku ktorému sa úprava nedostala, treba vybrať znova (veta to povie); súbor, ktorý dostal značku, ostane vybraný; prázdne pole vetu nepridá',
  $veta1 === 'Fotku alebo súbor vyberte znova.' && $ex === null && count($nx) === 1 && $veta2 === '' && count($cak2) === 1 && $veta3 === '', "$veta1|$veta2|$veta3");
$tS = Nahravky::vytvor('fotka', 'akcia:porfix:letak', 'letak_foto', $oK);
[$jed, $eJ] = Nahravky::fotky(['letak_foto_t' => $tS], ['letak_foto' => nahraj("$VST/foto-3.jpg")], 'letak_foto', 'akcia:porfix:letak', 'letak', 'Leták');
[$pA] = Nahravky::pdf([], ['pdf_novy' => nahraj("$VST/letak.pdf", 'application/pdf')], 'pdf_novy', 'akcia:porfix:pdf', 'Leták A');
Nahravky::nechaj(); unset($_SESSION['nahravky']); Nahravky::pdf([], ['pdf_novy' => nahraj("$VST/letak.pdf", 'application/pdf')], 'pdf_novy', 'akcia:porfix:pdf', 'Leták A'); Nahravky::nechaj();
$hP = Ui::subory('pdf_novy', 'akcia:porfix:pdf', ['povinne' => true]);
preg_match('/type="checkbox" name="pdf_novy_t" value="([0-9a-f]{32})" checked/', $hP, $mP);
[$pB, $eB] = Nahravky::pdf(['pdf_novy_t' => $mP[1] ?? ''], ['pdf_novy' => nahraj("$VST/letak-akcia.pdf", 'application/pdf')], 'pdf_novy', 'akcia:porfix:pdf', 'Leták B');
[$pC] = Nahravky::pdf(['pdf_novy_t' => $mP[1] ?? ''], [], 'pdf_novy', 'akcia:porfix:pdf', 'Leták A');
Nahravky::nechaj(); unset($_SESSION['nahravky']);
t('miesto s jednou fotkou: priamo poslaná fotka má prednosť pred značkou (majiteľ vybral inú); nové PDF má prednosť pred PDF, ktoré ostalo vybrané (to sa dá odškrtnúť)',
  $eJ === null && count($jed) === 1 && $jed[0]['src'] !== $oK['src'] && isset($mP[1]) && str_contains($hP, 'Použiť PDF, ktoré ostalo vybrané (') && !str_contains($hP, ' required') && !str_contains($hP, 'data-zrus')
  && $eB === null && is_array($pA) && is_array($pB) && $pB['subor'] !== $pA['subor'] && is_array($pC) && $pC['subor'] !== $pB['subor'], (string)$eJ . (string)$eB);
$_POST = $postPred; $_FILES = $filesPred;
unset($_SESSION['ucet'], $_SESSION['nahravky']); Nahravky::$relaciaTest = null;
if (Zmena::koncept()) Zmena::zahodKoncept();

echo "Oprava 4, etapa 2: akcie a novinky (nová novinka v troch krokoch, cenník a text, veľká fotka hore, fotky tovaru, karta novinky)\n";
if (Zmena::koncept()) Zmena::zahodKoncept();
$_SESSION['ucet'] = 'Mário'; Nahravky::$relaciaTest = 'relacia-e2';
$D = Zmena::zive(); $DK2 = Zmena::sKonstantami($D); $K2 = $DK2['k'];
$nbs = fn(string $x) => str_replace("\u{a0}", ' ', $x);
$viac2 = function (string $pole, array $subory): array { $f = ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => []]; foreach ($subory as $s) { $x = nahraj($s); foreach ($f as $k => $_) $f[$k][] = $x[$k]; } return [$pole => $f]; };
// formulár uloženej akcie tak, ako ho pošle obrazovka akcie bez zmeny
$postAkcie = function (array $a): array {
    return ['nazov' => $a['nazov'], 'stitok' => in_array($a['stitok'], Ulohy::STITKY, true) ? $a['stitok'] : 'vlastny', 'stitok_vlastny' => $a['stitok'], 'karta' => $a['karta'], 'verzia' => $a['verzia'], 'na_uvode' => $a['na_uvode'] ? '1' : '',
            'hlavicka' => is_string($a['hlavicka'] ?? null) ? $a['hlavicka'] : (Miesto::jeNahrata($a['hlavicka'] ?? null) ? 'ponechat' : 'bez'), 'katalog' => $a['katalog'], 'plati_do' => (string)($a['plati_do'] ?? ''),
            'seo_h1' => $a['seo']['h1'], 'seo_titulok' => $a['seo']['titulok'], 'seo_popis' => $a['seo']['popis'], 'zlava_veta_pole' => '1', 'cennik_odkaz_pole' => '1', 'zlava_veta' => ($a['zlava_veta'] ?? true) ? '1' : '', 'cennik_odkaz' => ($a['cennik_odkaz'] ?? true) ? '1' : '',
            'ceny' => array_map(fn($t) => ['nadpis' => $t['nadpis'], 'poznamka' => $t['poznamka'], 'r' => array_map(fn($r) => ['polozka' => $r[0], 'cena' => $r[1]], $t['riadky'])], $a['ceny'])];
};
$akcia2 = fn(array $X, string $id) => $X['akcie']['akcie'][Ulohy::index($X, $id)];
$novinka2 = fn(array $X, string $id) => $X['novinky']['novinky'][Obsah::index($X, $id)];

// --- spoločné časti: cenník a text ---
$hc = Ui::cennik('ceny-0', 'ceny[0][r]', [['k' => 0, 'nazov' => 'Cement "R" 325', 'cena' => '4,42 €/vrece'], ['k' => 1]], ['mena' => ['nazov' => 'polozka', 'cena' => 'cena'], 'max' => [100, 60], 'navyse' => ['1']]);
t('cenník (tabuľka cien akcie): mená polí a tvar údajov ostávajú, prázdny riadok navyše, vzor nového riadka a + Ďalší riadok len s JS',
  str_contains($hc, 'name="ceny[0][r][0][polozka]" value="Cement &quot;R&quot; 325" maxlength="100"') && str_contains($hc, 'name="ceny[0][r][0][cena]" value="4,42 €/vrece" maxlength="60"')
  && str_contains($hc, '<div class="cena-riadok navyse" data-riadok><input name="ceny[0][r][1][polozka]"') && str_contains($hc, '<template data-kluc="__N__"><div class="cena-riadok" data-riadok><input name="ceny[0][r][__N__][polozka]"')
  && str_contains($hc, 'class="tl maly pridaj len-js" data-pridaj="ceny-0"') && !str_contains($hc, 'poradie[]') && !str_contains($hc, '[pozn]') && !str_contains($hc, 'data-hore'));
$hn = Ui::cennik('riadky', 'r', [['k' => 'r0', 'nazov' => 'Kôra', 'pozn' => 'vrece 25 kg', 'cena' => '8,95 €', 'zmazat' => true], ['k' => 'n3']], ['mena' => ['nazov' => 'nazov', 'pozn' => 'pozn', 'cena' => 'cena'], 'ovladanie' => true]);
$hp = Ui::cennik('riadky', 'r', [['k' => 'n0']], ['mena' => ['nazov' => 'nazov', 'pozn' => 'pozn', 'cena' => 'cena'], 'poradie' => true, 'form' => 'f-x']);
t('cenník (novinka): Text pod názvom, poradie riadkov, ↑ ↓ a Odstrániť; ďalší nový riadok dostane voľné číslo; polia môžu patriť k formuláru atribútom form',
  str_contains($hn, '<input type="hidden" name="poradie[]" value="r0">') && str_contains($hn, 'name="r[r0][pozn]" value="vrece 25 kg"') && str_contains($hn, 'name="r[r0][zmazat]" value="1" data-zmazat checked')
  && str_contains($hn, 'cena-riadok s-pozn s-ovladanim zmazany') && str_contains($hn, 'data-dalsi="4"') && str_contains($hn, 'data-hore') && str_contains($hn, 'aria-label="Cena"')
  && str_contains($hp, '<input type="hidden" name="poradie[]" value="n0" form="f-x">') && str_contains($hp, 'name="r[n0][cena]" form="f-x"') && !str_contains($hp, 'data-hore') && str_contains($hp, 'data-dalsi="1"'));
$ht = Ui::text('text', "Prvý <odsek>\n\n**tučné**", ['tucne' => true, 'riadky' => 12, 'pomoc' => 'Odseky oddeľte prázdnym riadkom.']);
t('text s tlačidlom B: tlačidlo len s JS, bez JS veta o dvoch hviezdičkách; text v poli je escapovaný a slovo „takto“ s hviezdičkami na obrazovke nie je',
  str_contains($ht, '<div class="text-nastroje len-js"><button type="button" class="tl maly" data-tucne="t-text"') && str_contains($ht, '<textarea id="t-text" name="text" rows="12">Prvý &lt;odsek&gt;')
  && str_contains($ht, '<small class="bez-js">Tučné písmo: dajte slová medzi dve hviezdičky z každej strany.</small>') && !str_contains($ht, '**takto**') && !str_contains(Ui::text('x', ''), 'data-tucne'));
$zdrojaky2 = '';
foreach (glob("$WEB/sprava/obrazovky/*.php") as $zf) $zdrojaky2 .= file_get_contents($zf);
t('obrazovky akcie, novinky a časti stránky: cenník len spoločnou časťou (žiadny vlastný riadok cenníka), tučné písmo bez „**takto**“, žiadne „Odstrániť celý blok“',
  substr_count($zdrojaky2, 'Ui::cennik(') === 3 && !str_contains($zdrojaky2, 'bf_cennik_riadok') && !str_contains($zdrojaky2, 'data-pridaj-riadok') && !str_contains($zdrojaky2, '**takto**') && !str_contains($zdrojaky2, 'celý blok')
  && !str_contains((string)file_get_contents("$WEB/sprava/assets/sprava.js"), 'data-pridaj-riadok'));
$bc = ['typ' => 'cennik', 'nadpis' => 'Dekoračné kamene', 'polozky' => [['nazov' => 'Kôra', 'pozn' => '', 'cena' => '8,95 €'], ['nazov' => 'Okruhliak', 'pozn' => '', 'cena' => '11,20 €'], ['nazov' => 'Zľava', 'pozn' => '', 'cena' => '20 %']]];
t('súhrn časti v zozname: cenník „3 ceny · od 8,95 €“, nové časti v poradí Cenník, Text, Fotky, Nadpis, Zoznam, PDF', $nbs(Bloky::suhrn($bc)) === 'Cenník · Dekoračné kamene · 3 ceny · od 8,95 €'
  && Bloky::suhrn(['typ' => 'cennik', 'polozky' => [['nazov' => 'X', 'pozn' => '', 'cena' => 'na dopyt']]]) === 'Cenník · 1 cena' && Bloky::NOVE === ['cennik', 'text', 'fotky', 'nadpis', 'zoznam', 'pdf'], Bloky::suhrn($bc));

// --- veľká fotka hore: pripravená fotka do bajtu ako doteraz, nahratá z telefónu alebo počítača ---
$ab = $akcia2($D, 'krytina-blachotrapez');
$hlPred = Vykreslenie::vykresli('hlavicka', $ab['stranka'], $DK2);
t('veľká fotka hore: pripravená fotka sa zo štruktúry v konštantách vykreslí do bajtu ako hotové HTML (hĺbka 1) a pre inú hĺbku s cestami od jej priečinka',
  is_string($ab['hlavicka']) && isset($K2['hlavicky'][$ab['hlavicka']]['foto']) && Vykreslenie::hlavicka_foto($DK2, $ab['hlavicka'], $ab['stranka']) === $K2['hlavicky'][$ab['hlavicka']]['html']
  && str_contains($hlPred, $K2['hlavicky'][$ab['hlavicka']]['html']) && str_contains(Vykreslenie::hlavicka_foto($DK2, $ab['hlavicka'], 'sluzby.html'), '<img src="img/')
  && str_contains(Vykreslenie::hlavicka_foto($DK2, $ab['hlavicka'], 'katalog/a/b.html'), '<img src="../../img/') && Vykreslenie::hlavicka_foto($DK2, 'neexistuje', 'akcie/x.html') === '' && Vykreslenie::hlavicka_foto($DK2, null, 'akcie/x.html') === '');
[$X, $e, $var] = Ulohy::akcia($D, 'krytina-blachotrapez', $postAkcie($ab), []);
$ab1 = $akcia2($X, 'krytina-blachotrapez'); $bezVerzie = function (array $x): array { unset($x['verzia']); return $x; };
t('akcia uložená bez zmeny: údaje ostanú do bajtu (bez nového kľúča fotky, pripravená veľká fotka hore ostáva), stránky sa nezmenia', $e === null && Pomocne::rovnake($bezVerzie($ab1), $bezVerzie($ab)) && !array_key_exists('fotky', $ab1)
  && Vykreslenie::vykresli('hlavicka', $ab['stranka'], Zmena::sKonstantami($X)) === $hlPred && Vykreslenie::vykresli('akcia-telo', $ab['stranka'], Zmena::sKonstantami($X)) === Vykreslenie::vykresli('akcia-telo', $ab['stranka'], $DK2), (string)$e);
[$X, $e, $var] = Ulohy::akcia($D, 'krytina-blachotrapez', $postAkcie($ab), ['hlavicka_foto' => nahraj("$VST/letak.jpg")]);
$ah = $akcia2($X, 'krytina-blachotrapez'); $hl = $ah['hlavicka']; $hlHtml = Vykreslenie::vykresli('hlavicka', $ab['stranka'], Zmena::sKonstantami($X));
t('veľká fotka hore z telefónu: akcia má fotku s účelom hlavicka (šírky 600, 1200 a 2400 px, výrez pre telefón 720 × 468)', $e === null && Miesto::jeNahrata($hl) && $hl['ucel'] === 'hlavicka' && array_column($hl['webp'], 0) === [600, 1200, 2400]
  && ($hl['vyrezy']['tel']['w'] ?? 0) === 720 && ($hl['vyrezy']['tel']['h'] ?? 0) === 468 && !isset($hl['varovanie']) && is_file(Nastavenie::w($hl['vyrezy']['tel']['src'])), (string)$e . json_encode($hl));
t('veľká fotka hore z telefónu: na stránke srcset všetkých šírok, obrázok 1200 px a <source> s výrezom pre telefón; text hlavičky ostáva',
  str_contains($hlHtml, '<source media="(max-width:480px)" type="image/webp" srcset="../' . $hl['vyrezy']['tel']['src'] . ' 720w" sizes="calc(100vw - 36px)">')
  && str_contains($hlHtml, '<img src="../' . $hl['webp'][1][1] . '" srcset="../' . $hl['webp'][0][1] . ' 600w, ../' . $hl['webp'][1][1] . ' 1200w, ../' . $hl['webp'][2][1] . ' 2400w"') && str_contains($hlHtml, 'width="1200" height="1600"')
  && str_contains($hlHtml, 'fetchpriority="high"') && !str_contains($hlHtml, $K2['hlavicky'][$ab['hlavicka']]['nahlad']) && str_contains($hlHtml, Typografia::txt($ab['seo']['h1'])), $hlHtml);
$mh = Miesto::najdi($X, 'hlavicka:akcia:krytina-blachotrapez'); $idh = Miesto::idFotky($hl);
[$Xs, $es] = Miesto::stred($X, $mh, $idh, '10', '90'); $hs = $akcia2($Xs, 'krytina-blachotrapez')['hlavicka'];
[$Xp, $ep] = Miesto::popis($Xs, $mh, $idh, 'Strecha z plechu Kingas & spol.'); $hp2 = $akcia2($Xp, 'krytina-blachotrapez')['hlavicka'];
[$Xz, $ez] = Miesto::zmaz($Xp, $mh, $idh);
t('veľká fotka hore: miesto hlavicka:akcia:<id> je na hárku fotky (jedna fotka, dá sa na nej označiť, čo musí byť vidieť: výrez pre telefón sa vyrobí znova), popis je opis obrázka, odstránenie nechá stránku bez fotky',
  $mh && $mh['zoznam'] && $mh['ucel'] === 'hlavicka' && $mh['najviac'] === 1 && count(Miesto::fotky($X, $mh)) === 1 && Miesto::maStred($mh, $hl) && $es === null && $hs['pos'] === '10% 90%' && $hs['vyrezy']['tel']['src'] !== $hl['vyrezy']['tel']['src']
  && $ep === null && str_contains(Vykreslenie::vykresli('hlavicka', $ab['stranka'], Zmena::sKonstantami($Xp)), 'alt="Strecha z plechu Kingas &amp; spol." style="object-position:10% 90%"')
  && $ez === null && $akcia2($Xz, 'krytina-blachotrapez')['hlavicka'] === null && !str_contains(Vykreslenie::vykresli('hlavicka', $ab['stranka'], Zmena::sKonstantami($Xz)), 'ph-foto'), (string)$es . (string)$ep . (string)$ez);
$mhPred = Miesto::najdi($D, 'hlavicka:akcia:krytina-blachotrapez');
t('veľká fotka hore: pripravená fotka hárok fotky nemá; karta bez vlastnej stránky, neznáma akcia a nová novinka miesto nemajú', $mhPred && !$mhPred['zoznam'] && Miesto::fotky($D, $mhPred) === []
  && Miesto::najdi($D, 'hlavicka:akcia:dlazby') === null && Miesto::najdi($D, 'hlavicka:akcia:neexistuje') === null && Miesto::najdi($D, 'hlavicka:novinka:nova') === null && Miesto::najdi($D, 'hlavicka:katalog:x') === null
  && Miesto::najdi($D, 'hlavicka:akcia:nova') !== null && Miesto::najdi($D, 'hlavicka:novinka:dekoracne-kamene') !== null);
$pa = $postAkcie($ah); $pa['verzia'] = $ah['verzia'];
[$Xk, $ek] = Ulohy::akcia($X, 'krytina-blachotrapez', $pa, []);
[$Xb, $eb] = Ulohy::akcia($X, 'krytina-blachotrapez', ['hlavicka' => 'bez'] + $pa, []);
[$Xr, $er] = Ulohy::akcia($X, 'krytina-blachotrapez', ['hlavicka' => $ab['hlavicka']] + $pa, []);
[$Xn, $en] = Ulohy::akcia($X, 'krytina-blachotrapez', ['hlavicka' => ['x' => 'y']] + $pa, []);
t('veľká fotka hore: Nechať nahratú fotku ju nechá (aj podvrhnuté pole), Bez fotky ju odstráni, pripravená fotka ju nahradí', $ek === null && Pomocne::rovnake($akcia2($Xk, 'krytina-blachotrapez')['hlavicka'], $hl)
  && $eb === null && $akcia2($Xb, 'krytina-blachotrapez')['hlavicka'] === null && $er === null && $akcia2($Xr, 'krytina-blachotrapez')['hlavicka'] === $ab['hlavicka']
  && $en === null && Pomocne::rovnake($akcia2($Xn, 'krytina-blachotrapez')['hlavicka'], $hl), (string)$ek . (string)$eb . (string)$er . (string)$en);
$vh = Rozdiel::vety($D, $X); $vs = Rozdiel::vety($X, $Xs); $vp = Rozdiel::vety($Xs, $Xp); $vz = Rozdiel::vety($X, $Xb); $vr = Rozdiel::vety($X, $Xr);
t('Čo sa zmení: nová veľká fotka hore, iný výrez, popis, bez veľkej fotky hore, iná veľká fotka hore', in_array('Akcia „Krytina Blachotrapez“: nová veľká fotka hore', $vh, true) && in_array('Akcia „Krytina Blachotrapez“: iný výrez veľkej fotky hore', $vs, true)
  && in_array('Akcia „Krytina Blachotrapez“: popis veľkej fotky hore', $vp, true) && in_array('Akcia „Krytina Blachotrapez“: bez veľkej fotky hore', $vz, true) && in_array('Akcia „Krytina Blachotrapez“: iná veľká fotka hore', $vr, true),
  implode(' | ', array_merge($vh, $vs, $vp, $vz, $vr)));
$nk = $novinka2($D, 'dekoracne-kamene');
$postNovinky = fn(array $n) => ['nazov' => $n['nazov'], 'popis' => $n['popis'], 'verzia' => $n['verzia'], 'karta_druh' => $n['karta']['druh'], 'karta_nad' => (string)($n['karta']['nad'] ?? ''), 'karta_cena' => (string)($n['karta']['cena'] ?? ''),
    'karta_pod' => (string)($n['karta']['pod'] ?? ''), 'karta_auto' => !empty($n['karta']['auto']) ? '1' : '', 'karta_foto' => (string)($n['karta']['src'] ?? ''), 'popis_uvod' => (string)($n['popis_uvod'] ?? ''), 'na_uvode' => !empty($n['na_uvode']) ? '1' : '',
    'seo_h1' => $n['seo']['h1'], 'seo_titulok' => $n['seo']['titulok'], 'seo_popis' => $n['seo']['popis'], 'hlavicka' => is_string($n['hlavicka'] ?? null) ? $n['hlavicka'] : (Miesto::jeNahrata($n['hlavicka'] ?? null) ? 'ponechat' : 'bez'),
    'kategorie' => array_keys(array_filter($GLOBALS['D']['novinky']['kategorie'], fn($z) => in_array($n['id'], $z, true)))] + (is_array($n['asistent'] ?? null) ? ['asistent_odpoved' => (string)$n['asistent']['odpoved']] : []);
[$Xn0, $en0] = Obsah::novinka($D, 'dekoracne-kamene', $postNovinky($nk), []);
t('novinka uložená bez zmeny z novej obrazovky (bez poľa Text): text, fotky a PDF na konci stránky ostanú, údaje do bajtu', $en0 === null && Pomocne::rovnake($bezVerzie($novinka2($Xn0, 'dekoracne-kamene')), $bezVerzie($nk))
  && Pomocne::rovnake($Xn0['novinky']['kategorie'], $D['novinky']['kategorie']), (string)$en0);
[$Xnh, $enh] = Obsah::novinka($D, 'dekoracne-kamene', $postNovinky($nk), ['hlavicka_foto' => nahraj("$VST/foto-1.jpg")]);
$nh = $novinka2($Xnh, 'dekoracne-kamene'); $nhHtml = Vykreslenie::vykresli('hlavicka', $nk['stranka'], Zmena::sKonstantami($Xnh));
t('veľká fotka hore novinky z telefónu: fotka 1600 px má šírky 600 a 1200, na stránke je so srcset a výrezom pre telefón; Čo sa zmení to povie', $enh === null && Miesto::jeNahrata($nh['hlavicka']) && array_column($nh['hlavicka']['webp'], 0) === [600, 1200]
  && str_contains($nhHtml, '<source media="(max-width:480px)"') && str_contains($nhHtml, ' 600w, ../' . $nh['hlavicka']['webp'][1][1] . ' 1200w"') && in_array('Novinka „Dekoračné kamene“: nová veľká fotka hore', Rozdiel::vety($D, $Xnh), true), (string)$enh);

// --- fotky tovaru akcie ---
$ap2 = $akcia2($D, 'porfix'); $teloPred = Vykreslenie::vykresli('akcia-telo', $ap2['stranka'], $DK2);
[$Xf, $ef, $varF] = Ulohy::akcia($D, 'porfix', $postAkcie($ap2) + ['fotka_na_kartu' => '1'], $viac2('fotky', ["$VST/foto-1.jpg", "$VST/foto-2.jpg", "$VST/foto-3.jpg"]));
$af = $akcia2($Xf, 'porfix'); $teloF = Vykreslenie::vykresli('akcia-telo', $ap2['stranka'], Zmena::sKonstantami($Xf));
t('fotky tovaru akcie: tri fotky naraz idú do akcie[].fotky (tvar fotky v časti stránky), na stránke sú za letákom pred PDF', $ef === null && count($af['fotky'] ?? []) === 3 && $af['fotky'][0]['zdroj'] === 'sprava' && array_column($af['fotky'][0]['webp'], 0) === [600, 1200]
  && substr_count($teloF, '<figure class="fig">') === 3 && str_contains($teloF, '</figure><div class="akcia-fotky"') && strpos($teloF, 'akcia-fotky') < strpos($teloF, '<div class="pdfs') && strpos($teloF, 'akcia-fotky') > strpos($teloF, 'class="letak'), (string)$ef);
t('fotky tovaru akcie: bez fotiek je stránka do bajtu ako doteraz; „Prvú novú fotku dať aj na malú kartu“ dá na kartu celú prvú fotku (300 px), leták ostáva', !str_contains($teloPred, 'akcia-fotky')
  && str_replace(substr($teloF, strpos($teloF, '<div class="akcia-fotky"'), strpos($teloF, "</div></div>\n", strpos($teloF, 'akcia-fotky')) + 12 - strpos($teloF, '<div class="akcia-fotky"')), '', $teloF) === $teloPred
  && !empty($af['nahlad']['foto']) && $af['nahlad']['w'] === 300 && Pomocne::rovnake($af['letak'], $ap2['letak']), json_encode($af['nahlad']));
[$Xf0, $ef0] = Ulohy::akcia($D, 'porfix', $postAkcie($ap2), $viac2('fotky', ["$VST/foto-4.jpg"]));
t('fotky tovaru akcie: bez zaškrtnutia karta ostáva; Čo sa zmení „3 nové fotky tovaru“', $ef0 === null && Pomocne::rovnake($akcia2($Xf0, 'porfix')['nahlad'], $ap2['nahlad']) && in_array('Akcia „Porfix“: 3 nové fotky tovaru', Rozdiel::vety($D, $Xf), true)
  && in_array('Akcia „Porfix“: 1 nová fotka tovaru', Rozdiel::vety($D, $Xf0), true), implode(' | ', Rozdiel::vety($D, $Xf)));
$mf2 = Miesto::najdi($Xf, 'akcia:porfix:fotky'); $idf = array_map([Miesto::class, 'idFotky'], Miesto::fotky($Xf, $mf2));
[$Xf1, $e1] = Miesto::posun($Xf, $mf2, $idf[2], -1); [$Xf2, $e2] = Miesto::popis($Xf1, $mf2, $idf[0], 'Tvárnice Porfix na palete'); [$Xf3, $e3] = Miesto::zmaz($Xf2, $mf2, $idf[1]);
[$nv, $env] = Nahravky::fotky([], ['foto' => nahraj("$VST/foto-5.jpg")], 'foto', 'akcia:porfix:fotky', 'clanok', 'Porfix'); [$Xf4, $e4] = Miesto::vymen($Xf3, $mf2, $idf[0], $nv[0]);
$f4 = $akcia2($Xf4, 'porfix')['fotky'];
t('fotky tovaru akcie: hárok fotky (miesto akcia:<id>:fotky) – posunúť, popis pod fotkou, odstrániť, vymeniť na tom istom mieste s tým istým popisom',
  $mf2 && $mf2['zoznam'] && $mf2['najviac'] === Ulohy::FOTIEK && $mf2['ucel'] === 'clanok' && $e1 === null && array_map([Miesto::class, 'idFotky'], Miesto::fotky($Xf1, $mf2)) === [$idf[0], $idf[2], $idf[1]]
  && $e2 === null && str_contains(Vykreslenie::vykresli('akcia-telo', $ap2['stranka'], Zmena::sKonstantami($Xf2)), '<figcaption>Tvárnice Porfix na palete</figcaption>') && $e3 === null && count($akcia2($Xf3, 'porfix')['fotky']) === 2
  && $env === null && $e4 === null && count($f4) === 2 && $f4[0]['src'] === $nv[0]['src'] && $f4[0]['popis'] === 'Tvárnice Porfix na palete' && $akcia2($Xf4, 'porfix')['verzia'] === $af['verzia'] + 4, (string)$e1 . (string)$e2 . (string)$e3 . (string)$env . (string)$e4);
$vf = array_merge(Rozdiel::vety($Xf, $Xf1), Rozdiel::vety($Xf1, $Xf2), Rozdiel::vety($Xf2, $Xf3));
[$Xfz] = Miesto::zmaz(Miesto::zmaz($Xf3, $mf2, $idf[0])[0], $mf2, $idf[2]);
t('fotky tovaru akcie: Čo sa zmení – iné poradie, popis, odstránená fotka; akcia smie ostať bez fotiek tovaru; karta bez vlastnej stránky fotky tovaru nemá', in_array('Akcia „Porfix“: iné poradie fotiek tovaru', $vf, true)
  && in_array('Akcia „Porfix“: popis fotky tovaru', $vf, true) && in_array('Akcia „Porfix“: odstránená 1 fotka tovaru', $vf, true) && $akcia2($Xfz, 'porfix')['fotky'] === []
  && Vykreslenie::vykresli('akcia-telo', $ap2['stranka'], Zmena::sKonstantami($Xfz)) === $teloPred && Miesto::najdi($D, 'akcia:dlazby:fotky') === null && Miesto::najdi($D, 'akcia:nova:fotky') !== null && !Miesto::najdi($D, 'akcia:nova:fotky')['zoznam'], implode(' | ', $vf));
$plna = $Xf; $ip = Ulohy::index($plna, 'porfix'); $plna['akcie']['akcie'][$ip]['fotky'] = array_fill(0, Ulohy::FOTIEK - 1, $af['fotky'][0]);
[, $ePl] = Ulohy::akcia($plna, 'porfix', ['verzia' => $af['verzia']] + $postAkcie($af), $viac2('fotky', ["$VST/foto-1.jpg", "$VST/foto-2.jpg"]));
t('fotky tovaru akcie: najviac ' . Ulohy::FOTIEK . ' fotiek, ďalšia sa odmietne vetou', is_string($ePl) && str_contains($ePl, 'najviac ' . Ulohy::FOTIEK . ' fotiek tovaru'), (string)$ePl);
// nová akcia: leták, PDF, tri fotky tovaru a tri ceny naraz
[$Xa, $ea, $varA, $aid2] = Ulohy::akcia($D, null, ['nazov' => 'Tvárnice Presbeton zima', 'stitok' => 'Akciová cena', 'karta' => 'Zimná akcia na celý sortiment do konca februára. Pri odbere celej palety doprava po Nitre zdarma. Ceny s DPH.', 'fotka_na_kartu' => '1',
    'ceny' => [['nadpis' => '', 'poznamka' => '', 'r' => [['polozka' => 'Tvárnica 50 cm', 'cena' => '2,40 €/ks'], ['polozka' => 'Tvárnica 40 cm', 'cena' => '2,10 €/ks'], ['polozka' => 'Tvárnica 30 cm', 'cena' => '1,80 €/ks'], 'n1' => ['polozka' => '', 'cena' => '']]]]],
    ['letak_foto' => nahraj("$VST/letak.jpg"), 'pdf_novy' => nahraj("$VST/letak-akcia.pdf", 'application/pdf')] + $viac2('fotky', ["$VST/foto-1.jpg", "$VST/foto-2.jpg", "$VST/foto-3.jpg"]));
$an = $ea === null ? $akcia2($Xa, (string)$aid2) : [];
t('nová akcia na jednej obrazovke: leták, PDF, tri fotky tovaru a tri ceny; karta má prvú fotku tovaru; Čo sa zmení „Nová akcia …: 3 ceny, 3 fotky, leták, 1 PDF“', $ea === null && $aid2 === 'tvarnice-presbeton-zima' && count($an['fotky']) === 3
  && count($an['ceny'][0]['riadky']) === 3 && $an['letak'] && count($an['pdf']) === 1 && !empty($an['nahlad']['foto']) && in_array('Nová akcia „Tvárnice Presbeton zima“: 3 ceny, 3 fotky, leták, 1 PDF, na úvode: nie', Rozdiel::vety($D, $Xa), true), (string)$ea . implode(' | ', Rozdiel::vety($D, $Xa)));
// poradie letákov PDF akcie (pole pdf_poradie[] zo šípok ↑ ↓ na obrazovke akcie)
$ib2 = Ulohy::index($D, 'betonove-tvarnice'); $abt = $D['akcie']['akcie'][$ib2]; $pb = $postAkcie($abt); $sb0 = array_column($abt['pdf'], 'subor');
[$Xp, $ep] = Ulohy::akcia($D, 'betonove-tvarnice', $pb + ['pdf_poradie' => ['1', '0']], []);
$sp1 = $ep === null ? array_column($Xp['akcie']['akcie'][$ib2]['pdf'], 'subor') : [];
$strP = $ep === null ? Zmena::vykresliSubor('akcie/betonove-tvarnice.html', Zmena::sKonstantami($Xp), null) : '';
t('poradie PDF akcie: druhé PDF pred prvým – v údajoch, na stránke aj v zozname zmien (jedna veta, žiadna o texte odkazu)', count($sb0) === 2 && $sp1 === array_reverse($sb0)
  && is_string($strP) && strpos($strP, basename($sb0[1])) !== false && strpos($strP, basename($sb0[1])) < strpos($strP, basename($sb0[0]))
  && Rozdiel::vety($D, $Xp) === ['Akcia „' . $abt['nazov'] . '“: iné poradie letákov PDF'], (string)$ep . implode(' | ', $ep === null ? Rozdiel::vety($D, $Xp) : []));
[$Xp2, $ep2] = Ulohy::akcia($D, 'betonove-tvarnice', $pb + ['pdf_poradie' => ['9', 'x', ['1'], '-1', '00001', '1']], []);
[$Xp3, $ep3] = Ulohy::akcia($D, 'betonove-tvarnice', $pb + ['pdf_poradie' => 'zle'], []);
[$Xp4, $ep4] = Ulohy::akcia($D, 'betonove-tvarnice', $pb + ['pdf_poradie' => ['1', '0'], 'pdf_zmazat' => ['1' => '1'], 'pdf_text' => ['0' => 'Cenník tvárnic na stiahnutie (PDF)']], []);
t('poradie PDF akcie: neznáme čísla sa preskočia (PDF, ktoré v poli chýba, ostane za ostatnými), pole v inom tvare nič nezmení; s odstránením a novým textom odkazu sa nepomýli',
  $ep2 === null && array_column($Xp2['akcie']['akcie'][$ib2]['pdf'], 'subor') === array_reverse($sb0) && $ep3 === null && Rozdiel::vety($D, $Xp3) === []
  && $ep4 === null && array_column($Xp4['akcie']['akcie'][$ib2]['pdf'], 'subor') === [$sb0[0]] && $Xp4['akcie']['akcie'][$ib2]['pdf'][0]['text'] === 'Cenník tvárnic na stiahnutie (PDF)',
  (string)$ep2 . (string)$ep3 . (string)$ep4 . json_encode($ep4 === null ? $Xp4['akcie']['akcie'][$ib2]['pdf'] : null, JSON_UNESCAPED_UNICODE));
t('nová akcia: pomenovať ju „Nová“ nejde na adresu nova (kľúč novej položky v správe)', Ulohy::akcia($D, null, ['nazov' => 'Nová', 'stitok' => 'Akciová cena', 'karta' => 'Skúška názvu, ktorý by dal adresu nova, tridsať znakov.'], [])[3] !== 'nova'
  && Obsah::novinkaNova($D, ['nazov' => 'Nová nová', 'popis' => 'Skúška názvu novinky, ktorý dá bežnú adresu, tridsať znakov.'])[2] === 'nova-nova');

// --- nová novinka v troch krokoch ---
$pocetN = count($D['novinky']['novinky']);
[$N1, $e, $nid2] = Obsah::novinkaNova($D, ['nazov' => 'Zámková dlažba Premac', 'popis' => 'Nová zámková dlažba v piatich farbách priamo na sklade v Nitre, aj s dovozom.']);
$n1 = $e === null ? $N1['novinky']['novinky'][0] : [];
t('nová novinka, krok 1: názov a krátky popis hneď založia novinku (prvá v zozname, zo správy, obsah v častiach stránky prázdny, nič na konci stránky, texty pre Google zložené)', $e === null && $nid2 === 'zamkova-dlazba-premac'
  && $n1['id'] === $nid2 && $n1['stranka'] === 'novinky/zamkova-dlazba-premac.html' && $n1['zdroj'] === 'sprava' && $n1['bloky'] === [] && $n1['odseky'] === [] && $n1['fotky'] === [] && $n1['pdf'] === [] && $n1['karta'] === ['druh' => 'prazdna']
  && $n1['seo']['h1'] === 'Zámková dlažba Premac' && $n1['viditelna'] && $n1['verzia'] === 1 && count($N1['novinky']['novinky']) === $pocetN + 1, (string)$e);
t('nová novinka, krok 1: názov z jedného slova, krátky popis pod 30 znakov a nadpis, ktorý už má iná novinka alebo akcia, sa odmietnu hneď (nie až v náhľade)',
  str_contains((string)Obsah::novinkaNova($D, ['nazov' => 'Dlažba', 'popis' => str_repeat('Popis novinky. ', 3)])[1], '2 až 7 slov') && Obsah::novinkaNova($D, ['nazov' => 'Dlažba Premac', 'popis' => 'Krátke.'])[1] !== null
  && str_contains((string)Obsah::novinkaNova($D, ['nazov' => $nk['seo']['h1'], 'popis' => str_repeat('Popis novinky. ', 3)])[1], 'už je') && str_contains((string)Obsah::novinkaNova($D, ['nazov' => $ab['seo']['h1'], 'popis' => str_repeat('Popis novinky. ', 3)])[1], 'už má akcia')
  && str_contains((string)Obsah::novinkaNova($N1, ['nazov' => 'Zámková dlažba Premac', 'popis' => str_repeat('Popis novinky. ', 3)])[1], 'už je') && Obsah::novinkaNova($D, ['nazov' => ['x'], 'popis' => ['y']])[1] !== null);
[$N2, $e, $var2] = Obsah::novinkaKrok2($N1, $nid2, ['verzia' => 1], $viac2('foto', ["$VST/foto-3.jpg", "$VST/foto-4.jpg", "$VST/foto-5.jpg"]) + ['pdf' => nahraj("$VST/letak.pdf", 'application/pdf')]);
$n2 = $e === null ? $novinka2($N2, $nid2) : ['bloky' => []];
t('nová novinka, krok 2: tri fotky naraz sú časť Fotky, PDF časť PDF; prvá fotka je na malej karte; nič na konci stránky', $e === null && count($n2['bloky']) === 2 && $n2['bloky'][0]['typ'] === 'fotky' && count($n2['bloky'][0]['fotky']) === 3
  && $n2['bloky'][1]['typ'] === 'pdf' && str_starts_with($n2['bloky'][1]['odkazy'][0]['text'], 'Zámková dlažba Premac (PDF') && $n2['karta']['druh'] === 'foto' && $n2['karta']['src'] === $n2['bloky'][0]['fotky'][0]['webp'][0][1]
  && $n2['fotky'] === [] && $n2['pdf'] === [] && $n2['verzia'] === 2 && preg_match('/^[a-f0-9]{6}$/', $n2['bloky'][0]['id']) && $n2['bloky'][0]['id'] !== $n2['bloky'][1]['id'], (string)$e);
[$N2b, $e2b] = Obsah::novinkaKrok2($N1, $nid2, ['verzia' => 1], []);
t('nová novinka, krok 2: bez fotiek a PDF sa nič nemení (Ďalej bez výberu); starý formulár po zmene z iného zariadenia sa neuloží', $e2b === null && $N2b === $N1
  && str_contains((string)Obsah::novinkaKrok2($N2, $nid2, ['verzia' => 1], $viac2('foto', ["$VST/foto-1.jpg"]))[1], 'Medzitým túto novinku niekto zmenil'));
$r3 = ['n0' => ['nazov' => 'Premac sivá', 'pozn' => 'hrúbka 6 cm', 'cena' => '12,90 €/m²'], 'n1' => ['nazov' => 'Premac červená', 'pozn' => 'hrúbka 6 cm', 'cena' => '13.50 €/m²'], 'n2' => ['nazov' => 'Premac antracit', 'pozn' => 'hrúbka 8 cm', 'cena' => '15,20 €/m²']];
[$N3, $e, $var3] = Obsah::novinkaKrok3($N2, $nid2, ['verzia' => 2, 'poradie' => ['n0', 'n1', 'n2'], 'r' => $r3, 'nadpis' => 'Cenník dlažby']);
$n3 = $e === null ? $novinka2($N3, $nid2) : ['bloky' => [[]]];
t('nová novinka, krok 3: cenník napísaný priamo na obrazovke je prvá časť stránky (ceny s typografiou), ostatné časti ostávajú', $e === null && count($n3['bloky']) === 3 && $n3['bloky'][0]['typ'] === 'cennik' && $n3['bloky'][0]['nadpis'] === 'Cenník dlažby'
  && array_map($nbs, array_column($n3['bloky'][0]['polozky'], 'cena')) === ['12,90 €/m²', '13,50 €/m²', '15,20 €/m²'] && $n3['bloky'][1]['typ'] === 'fotky' && $n3['verzia'] === 3 && !in_array($n3['bloky'][0]['id'], [$n3['bloky'][1]['id'], $n3['bloky'][2]['id']], true), (string)$e . json_encode($n3['bloky'][0], JSON_UNESCAPED_UNICODE) . $n3['verzia']);
[$N3x, $e3x, , $nb3] = Obsah::novinkaKrok3($N2, $nid2, ['verzia' => 2, 'poradie' => ['n0'], 'r' => ['n0' => ['nazov' => 'Premac sivá', 'pozn' => '', 'cena' => 'cena 12 a pol']]]);
[$N3p, $e3p] = Obsah::novinkaKrok3($N2, $nid2, ['verzia' => 2, 'poradie' => ['n0', 'n1', 'n2'], 'r' => ['n0' => ['nazov' => '', 'pozn' => '', 'cena' => ''], 'n1' => ['nazov' => '', 'pozn' => '', 'cena' => '']], 'nadpis' => '']);
[$N3d, $e3d] = Obsah::novinkaKrok3($N3, $nid2, ['verzia' => 3, 'poradie' => ['n0'], 'r' => ['n0' => ['nazov' => 'Druhý cenník', 'pozn' => '', 'cena' => '1 €']], 'nastavenia' => '1', 'na_uvode' => '1', 'kategorie' => ['katalog/dlazby.html', 'katalog/neexistuje.html', 'katalog/dlazby/dlazby-in-vest.html']]);
$n3d = $e3d === null ? $novinka2($N3d, $nid2) : [];
t('nová novinka, krok 3: nečitateľná cena sa odmietne vetou a nič sa neuloží; prázdne riadky cenník nezaložia; novinka s cenníkom druhý takto nedostane; Ďalšie nastavenia uložia úvod a kategóriu katalógu (len skutočné stránky katalógu, aj vnorené)',
  is_string($e3x) && str_contains($e3x, 'Premac sivá') && $N3x === $N2 && is_array($nb3) && $e3p === null && count($novinka2($N3p, $nid2)['bloky']) === 2 && $e3d === null && count($n3d['bloky']) === 3 && !empty($n3d['na_uvode'])
  && array_keys(array_filter($N3d['novinky']['kategorie'], fn($z) => in_array($nid2, $z, true))) === ['katalog/dlazby.html', 'katalog/dlazby/dlazby-in-vest.html'], (string)$e3x . '|' . (string)$e3p . '|' . (string)$e3d . '|' . count($novinka2($N3p, $nid2)['bloky']) . '|' . count($n3d['bloky'] ?? []) . json_encode(array_keys(array_filter($N3d['novinky']['kategorie'], fn($z) => in_array($nid2, $z, true)))) . json_encode($N3x === $N2) . json_encode(is_array($nb3)));
t('nová novinka: krok pre novinku, ktorá neexistuje, pre novinku bez obsahu v častiach a so zlou verziou sa odmietne (preskočiť krok adresou nejde)', Obsah::novinkaKrok3($D, 'zamkova-dlazba-premac', ['verzia' => 1])[1] === 'Novinka neexistuje.'
  && Obsah::novinkaKrok2($D, 'nova', ['verzia' => 0], [])[1] === 'Novinka neexistuje.' && str_contains((string)Obsah::novinkaKrok3($N3, $nid2, ['verzia' => 2])[1], 'Medzitým')
  && (function () use ($N1, $nid2) { $X = $N1; unset($X['novinky']['novinky'][0]['bloky']); return str_contains((string)Obsah::novinkaKrok3($X, $nid2, ['verzia' => 1])[1], 'nedá upravovať') && str_contains((string)Obsah::novinkaKrok2($X, $nid2, ['verzia' => 1], [])[1], 'nedá upravovať'); })());
$vn = Rozdiel::vety($D, $N3);
t('nová novinka: Čo sa zmení „Nová novinka „Zámková dlažba Premac“: 3 ceny, 3 fotky, 1 PDF“; len s názvom a popisom bez dvojbodky', in_array('Nová novinka „Zámková dlažba Premac“: 3 ceny, 3 fotky, 1 PDF', $vn, true)
  && in_array('Nová novinka „Zámková dlažba Premac“', Rozdiel::vety($D, $N1), true), implode(' | ', $vn));
// celý cyklus: rozpracovaná zmena po každom kroku, zahodenie nenechá nič, zverejnenie dá stránku s cenníkom a fotkami
$subN = array_merge(array_column($n2['bloky'][0]['fotky'][0]['webp'] ?? [], 1), [$n2['bloky'][1]['odkazy'][0]['subor'] ?? 'x']);
$eK = Zmena::ulozKoncept($N3, 'Nová novinka: Zámková dlažba Premac', ['novinka', ['id' => $nid2, 'krok' => '3']]);
$rN = Zmena::priprav();
t('nová novinka: náhľad bez chýb, jedna nová stránka, Späť z náhľadu vedie na tretí krok; krok mimo 2 a 3 sa v návrate nedrží', $eK === null && !$rN['chyby'] && $rN['nove'] === ['novinky/zamkova-dlazba-premac.html']
  && Zmena::navrat(Zmena::koncept()) === ['novinka', ['id' => $nid2, 'krok' => '3']] && Zmena::navrat(['navrat' => ['novinka', ['id' => 'x', 'krok' => '4']]]) === ['novinka', ['id' => 'x']]
  && Zmena::navrat(['navrat' => ['novinka-koniec', ['id' => 'x']]]) === ['novinka-koniec', ['id' => 'x']] && Zmena::navrat(['navrat' => ['akcia', ['id' => 'x', 'otvor' => 'ceny']]]) === ['akcia', ['id' => 'x', 'otvor' => 'ceny']]
  && Zmena::navrat(['navrat' => ['akcia', ['id' => 'x', 'otvor' => '../x']]]) === ['akcia', ['id' => 'x']], implode(' | ', $rN['chyby']));
$boliSubory = count(array_filter($subN, fn($f) => is_file(Nastavenie::w($f)))) === count($subN);
Nahravky::potvrd(); $eZ = Zmena::zahodKoncept();
t('nová novinka: po zahodení rozpracovanej zmeny po nej nič neostane (novinka, stránka ani nahraté fotky a PDF)', $eZ === null && $boliSubory && Obsah::index(Zmena::pracovne(), $nid2) === null && !is_file(Nastavenie::w('novinky/zamkova-dlazba-premac.html'))
  && !array_filter($subN, fn($f) => is_file(Nastavenie::w($f))), (string)$eZ . ' ' . json_encode(array_map(fn($f) => is_file(Nastavenie::w($f)), $subN)));
// znova, tentoraz až na web
[$N1, , $nid2] = Obsah::novinkaNova(Zmena::zive(), ['nazov' => 'Zámková dlažba Premac', 'popis' => 'Nová zámková dlažba v piatich farbách priamo na sklade v Nitre, aj s dovozom.']);
[$N2, $eN2] = Obsah::novinkaKrok2($N1, $nid2, ['verzia' => 1], $viac2('foto', ["$VST/foto-3.jpg", "$VST/foto-4.jpg", "$VST/foto-5.jpg"]));
[$N3, $eN3] = Obsah::novinkaKrok3($N2, $nid2, ['verzia' => 2, 'poradie' => ['n0', 'n1', 'n2'], 'r' => $r3]);
Zmena::ulozKoncept($N3, 'Nová novinka: Zámková dlažba Premac', ['novinka', ['id' => $nid2, 'krok' => '3']]); $rN = Zmena::priprav(); $eV = $rN['chyby'] ? implode(' | ', $rN['chyby']) : Zmena::zverejni();
$stN = (string)@file_get_contents(Nastavenie::w('novinky/zamkova-dlazba-premac.html')); $ixN = (string)file_get_contents(Nastavenie::w('novinky/index.html'));
t('nová novinka: zverejnená stránka má nadpis, cenník s tromi cenami a tri fotky; karta s prvou fotkou je prvá v zozname Novinky', $eN2 === null && $eN3 === null && $eV === null && str_contains($stN, '<span>Zámková dlažba Premac</span></span></h1>') && substr_count($nbs($stN), ' €/m²') >= 3
  && count(array_unique(preg_match_all('#img/s/\d{4}/\d{2}/[a-z0-9-]+-600\.webp#', $stN, $mm) ? $mm[0] : [])) === 3 && strpos($ixN, 'zamkova-dlazba-premac.html') < strpos($ixN, 'dekoracne-kamene.html') && !str_contains($stN, '<!--b:'), (string)$eN2 . '|' . (string)$eN3 . '|' . (string)$eV . '|' . substr_count($nbs($stN), ' €/m²') . '|' . count(array_unique($mm[0] ?? [])) . '|' . json_encode(array_column($novinka2($N3, $nid2)['bloky'], 'typ')));
$Dz = Zmena::zive(); $nz = $novinka2($Dz, $nid2);
// rovnaký nadpis už nejde ani sprievodcom, ani cez náhľad (Kontrola stráži jedinečný nadpis v celom webe)
[$Dup, $eDup, $idDup] = Obsah::novinkaNova($Dz, ['nazov' => 'Zámková dlažba Premac nová', 'popis' => 'Druhá novinka s takmer rovnakým názvom, na skúšku jedinečného nadpisu.']);
$Dup['novinky']['novinky'][0]['seo']['h1'] = 'Zámková dlažba Premac';
Zmena::ulozKoncept($Dup, 'Skúška rovnakého nadpisu'); $rDup = Zmena::priprav(); Zmena::zahodKoncept();
t('nová novinka: nadpis stránky je na webe jediný – sprievodca rovnaký názov odmietne v prvom kroku a náhľad rovnaký nadpis nepustí', str_contains((string)Obsah::novinkaNova($Dz, ['nazov' => 'Zámková dlažba Premac', 'popis' => str_repeat('Popis novinky. ', 3)])[1], 'už je')
  && $eDup === null && (bool)array_filter($rDup['chyby'], fn($x) => str_starts_with($x, 'Rovnaký nadpis')), (string)$eDup . implode(' | ', $rDup['chyby']));

// --- malá karta novinky s vlastnou fotkou z telefónu alebo počítača ---
[$Xk1, $ek1] = Obsah::novinka($Dz, $nid2, $postNovinky($nz), ['karta_vlastna' => nahraj("$VST/letak.jpg")]);
$k1 = $ek1 === null ? $novinka2($Xk1, $nid2)['karta'] : [];
$ixK = Vykreslenie::vykresli('novinky-index', 'novinky/index.html', Zmena::sKonstantami($Xk1)); $uvK = Vykreslenie::vykresli('uvod-novinky', 'index.html', Zmena::sKonstantami(array_replace_recursive($Xk1, [])));
t('karta novinky s vlastnou fotkou: výrez 4:3 (640 × 480, v srcset 320 a 640 px), označená ako vlastná; v zozname Novinky má srcset, ostatné karty ostávajú bez neho', $ek1 === null && ($k1['druh'] ?? '') === 'foto' && !empty($k1['vlastna'])
  && [$k1['w'], $k1['h']] === [640, 480] && array_column($k1['sirky'], 0) === [320, 640] && str_contains($ixK, '<img src="../' . $k1['src'] . '" srcset="../' . $k1['sirky'][0][1] . ' 320w, ../' . $k1['src'] . ' 640w" sizes="(max-width:700px) calc(100vw - 36px), 320px" alt=""')
  && substr_count($ixK, ' srcset=') === 1 && Vykreslenie::vykresli('novinky-index', 'novinky/index.html', Zmena::sKonstantami($Dz)) === str_replace("\r", '', Vykreslenie::oblasti_v(str_replace("\r", '', (string)file_get_contents(Nastavenie::w('novinky/index.html'))))[array_search('novinky-index', array_column(Vykreslenie::oblasti_v(str_replace("\r", '', (string)file_get_contents(Nastavenie::w('novinky/index.html')))), 0))][1]), (string)$ek1 . json_encode($k1));
$nk1 = $novinka2($Xk1, $nid2); $mb = Miesto::najdi($Xk1, 'blok:' . $nid2 . ':' . $nk1['bloky'][1]['id']);
[$Xk2, $ek2] = Miesto::zmaz($Xk1, $mb, Miesto::idFotky($nk1['bloky'][1]['fotky'][0]));
[$Xk3, $ek3] = Obsah::novinka($Xk1, $nid2, $postNovinky($nk1), []);
[$Xk4, $ek4] = Obsah::novinka($Xk1, $nid2, ['karta_foto' => $nk1['bloky'][1]['fotky'][1]['webp'][0][1]] + $postNovinky($nk1), []);
[$Xk5, $ek5] = Obsah::novinka($Xk1, $nid2, ['karta_druh' => 'prazdna'] + $postNovinky($nk1), []);
t('karta novinky s vlastnou fotkou: ostáva, keď sa z novinky odstráni fotka aj keď sa novinka uloží bez zmeny; iná fotka novinky alebo Bez obrázka ju nahradí', $ek2 === null && Pomocne::rovnake($novinka2($Xk2, $nid2)['karta'], $k1)
  && $ek3 === null && Pomocne::rovnake($novinka2($Xk3, $nid2)['karta'], $k1) && $ek4 === null && $novinka2($Xk4, $nid2)['karta']['src'] === $nk1['bloky'][1]['fotky'][1]['webp'][0][1] && empty($novinka2($Xk4, $nid2)['karta']['vlastna'])
  && $ek5 === null && $novinka2($Xk5, $nid2)['karta'] === ['druh' => 'prazdna'], (string)$ek2 . (string)$ek3 . (string)$ek4 . (string)$ek5);
$mk = Miesto::najdi($Dz, 'karta:novinka:' . $nid2);
t('karta novinky: miesto karta:novinka:<id> má účel karta-novinka; novinka, ktorá neexistuje, miesto nemá; fotka so značkou pre iné miesto sa nepoužije', $mk && $mk['ucel'] === 'karta-novinka' && !$mk['zoznam'] && Miesto::najdi($Dz, 'karta:novinka:neexistuje') === null
  && Miesto::najdi($Dz, 'karta:akcia:porfix') === null && (function () use ($Dz, $nid2, $nz, $postNovinky, $novinka2, $VST) {
      $o = Subory::fotkaUcel(nahraj("$VST/foto-1.jpg"), 'Cudzia', 'karta-novinka'); $t = Nahravky::vytvor('fotka', 'karta:novinka:dekoracne-kamene', 'karta_vlastna', $o);
      [$X, $e] = Obsah::novinka($Dz, $nid2, ['karta_vlastna_t' => $t] + $postNovinky($nz), []); Nahravky::nechaj(); unset($_SESSION['nahravky']);
      return $e === null && Pomocne::rovnake($novinka2($X, $nid2)['karta'], $nz['karta']); })());

// --- text, fotky a PDF na konci stránky (novinky pridané v správe pred sprievodcom a doplnky starých): jedna časť ---
[$Xs1, $es1, , $sid] = Obsah::novinka($Dz, null, ['nazov' => 'Stará cesta novinky', 'popis' => 'Novinka pridaná starým formulárom s textom a fotkou na konci stránky.', 'text' => "Prvý odsek.\n\nDruhý odsek."], ['foto' => nahraj("$VST/foto-2.jpg")]);
$ns = $es1 === null ? $novinka2($Xs1, (string)$sid) : [];
t('koniec stránky: novinka zo staršieho formulára má text a fotku na konci stránky; súhrn „2 odseky, 1 fotka“; novinka zo sprievodcu koniec nemá', $es1 === null && Obsah::maKoniec($ns) && Obsah::suhrnKonca($ns) === '2 odseky, 1 fotka'
  && !Obsah::maKoniec($nz) && Obsah::suhrnKonca($nz) === '', (string)$es1);
[$Xs2, $es2] = Obsah::novinkaKoniec($Xs1, (string)$sid, ['verzia' => $ns['verzia'], 'text' => "Prvý odsek.\n\nDruhý odsek.\n\nTretí odsek."], ['pdf' => nahraj("$VST/letak.pdf", 'application/pdf')] + $viac2('foto', ["$VST/foto-3.jpg", "$VST/foto-4.jpg"]));
$ns2 = $es2 === null ? $novinka2($Xs2, (string)$sid) : [];
[$Xs3, $es3] = Obsah::novinkaKoniec($Xs2, (string)$sid, ['verzia' => $ns2['verzia'] ?? 0, 'text' => '', 'pdf_zmazat' => [0 => '1']], []);
t('koniec stránky: vlastná obrazovka uloží text, viac fotiek naraz a PDF; text smie ostať prázdny a PDF sa dá odstrániť; stará verzia a neznáma novinka sa odmietnu', $es2 === null && count($ns2['odseky']) === 3 && count($ns2['fotky']) === 3 && count($ns2['pdf']) === 1
  && $ns2['verzia'] === $ns['verzia'] + 1 && $es3 === null && $novinka2($Xs3, (string)$sid)['odseky'] === [] && $novinka2($Xs3, (string)$sid)['pdf'] === [] && count($novinka2($Xs3, (string)$sid)['fotky']) === 3
  && str_contains((string)Obsah::novinkaKoniec($Xs2, (string)$sid, ['verzia' => $ns['verzia'], 'text' => 'x'], [])[1], 'Medzitým') && Obsah::novinkaKoniec($Xs2, 'neexistuje', ['verzia' => 1], [])[1] === 'Novinka neexistuje.'
  && Obsah::novinkaKoniec($Xs1, (string)$sid, ['verzia' => $ns['verzia'], 'text' => str_repeat("Odsek.\n\n", 21)], [])[1] !== null, (string)$es2 . (string)$es3);
Nahravky::nechaj(); unset($_SESSION['nahravky']);

// --- zverejnenie všetkého spolu: veľká fotka hore, fotky tovaru a karta s vlastnou fotkou prejdú kontrolou výstupu ---
$Dz = Zmena::zive(); $ab = $akcia2($Dz, 'krytina-blachotrapez'); $ap2 = $akcia2($Dz, 'porfix'); $nz = $novinka2($Dz, $nid2);
[$Y, $ey1] = Ulohy::akcia($Dz, 'krytina-blachotrapez', $postAkcie($ab), ['hlavicka_foto' => nahraj("$VST/letak.jpg")]);
[$Y, $ey2] = Ulohy::akcia($Y, 'porfix', $postAkcie($ap2), $viac2('fotky', ["$VST/foto-1.jpg", "$VST/foto-2.jpg", "$VST/foto-3.jpg"]));
[$Y, $ey3] = Obsah::novinka($Y, $nid2, $postNovinky($nz), ['karta_vlastna' => nahraj("$VST/foto-5.jpg")]);
$eY = Zmena::ulozKoncept($Y, 'Veľká fotka hore, fotky tovaru, karta novinky'); $rY = Zmena::priprav(); $eY2 = $rY['chyby'] ? implode(' | ', $rY['chyby']) : Zmena::zverejni();
$sb = (string)file_get_contents(Nastavenie::w('akcie/krytina-blachotrapez.html')); $sp = (string)file_get_contents(Nastavenie::w('akcie/porfix.html'));
t('zverejnenie: veľká fotka hore z telefónu, tri fotky tovaru a karta novinky s vlastnou fotkou sú na webe (stránky akcií a zoznam Novinky); kontrola výstupu prešla bez chýb', $ey1 === null && $ey2 === null && $ey3 === null && $eY === null && $eY2 === null
  && str_contains($sb, '<source media="(max-width:480px)"') && preg_match('#<figure class="ph-foto"><picture>.*?-2400\.webp 2400w#s', $sb) && substr_count($sp, '<figure class="fig">') === 3
  && str_contains((string)file_get_contents(Nastavenie::w('novinky/index.html')), $novinka2(Zmena::zive(), $nid2)['karta']['sirky'][0][1] . ' 320w'), (string)$ey1 . (string)$ey2 . (string)$ey3 . (string)$eY . (string)$eY2);
$stavPo = Zmena::stavWebu();
t('zverejnenie: web po ňom presne zodpovedá údajom (žiadna stránka sa nelíši od vykreslenia)', !$stavPo['rozdielne'], json_encode(array_slice($stavPo['rozdielne'] ?? [], 0, 3)));
// návrat: vrátenie zmeny vráti pripravenú fotku do bajtu
$zY = Zmena::zalohy()[0]; $eVr = Zmena::vratit($zY['id']); if ($eVr === null) { Zmena::priprav(); $eVr = Zmena::zverejni(); }
t('vrátenie zmeny: stránka akcie má znova pripravenú veľkú fotku hore do bajtu a je bez fotiek tovaru', $eVr === null && str_contains((string)file_get_contents(Nastavenie::w('akcie/krytina-blachotrapez.html')), $K2['hlavicky'][$ab['hlavicka']]['html'])
  && !str_contains((string)file_get_contents(Nastavenie::w('akcie/porfix.html')), 'akcia-fotky'), (string)$eVr);
if (Zmena::koncept()) Zmena::zahodKoncept();
unset($_SESSION['ucet'], $_SESSION['nahravky']); Nahravky::$relaciaTest = null;

// ---------- oprava 4, etapa 7a: nový rámec správy (Domov, Zmeny, Viac, Pridať fotky, Čo je nové, slová) ----------
echo "Oprava 4, etapa 3: vrch stránok, albumy galérie, obrázky s údajom, služby na úvode, fotky na stránkach (vlna 5)\n";
if (Zmena::koncept()) Zmena::zahodKoncept();
$hlS = fn(string $t): string => (preg_match('#<!--s:hlava-stranky-->.*?<!--/s:hlava-stranky-->#s', $t, $m) ? $m[0] : '');
// celý stav (web, údaje, História, oznam) sa na konci časti vráti: ďalšie časti počítajú so stavom pred vlnou 5
$e3Pred = $snimka4(); $e3Zal = Nastavenie::d('zalohy-etapa3'); Ulozisko::zmazStrom($e3Zal); rename(Nastavenie::d('zalohy'), $e3Zal); @mkdir(Nastavenie::d('zalohy'), 0700);
$e3Oznam = @file_get_contents(Nastavenie::d('oznam.json'));
$vlny4(5);   // len vlna 5 (katalóg vlny 6 skúša časť Oprava 4, etapa 4a)
$s5 = $snimka4(); $h5 = count(Zmena::zalohy());
$r = Migracia::automaticky(); Zmena::oznam();
$p5 = $snimka4()['w']; $kr = Migracia::stav()['migracia']['kroky'] ?? [];
$H10 = array_values(ObsahStranok::HLAVY);
t('vlna 5: prebehne ako jeden záznam, vrch stránky na 10 stránkach, albumy, služby na úvode, Vlastná doprava a 4 fotky; mimo značiek každý bajt rovnaký', $r['bezala'] === 1 && $verzia4() === 5 && count(Zmena::zalohy()) === $h5 + 1
  && !array_filter($H10, fn($p) => substr_count($p5[$p], '<!--s:hlava-stranky-->') !== 1) && !array_filter(array_keys($s5['w']), fn($p) => str_ends_with($p, '.html') && Vykreslenie::bez_znaciek($p5[$p]) !== Vykreslenie::bez_znaciek($s5['w'][$p]))
  && str_contains($p5['galeria/index.html'], '<!--s:galeria-albumy-->') && str_contains($p5['index.html'], '<!--s:uvod-sluzby-->') && str_contains($p5['sluzby.html'], '<!--s:sluzby-doprava-->')
  && str_contains($p5['kontakt.html'], '<!--s:kontakt-dvor-->') && str_contains($p5['o-nas.html'], '<!--s:onas-foto-->') && str_contains($p5['o-nas.html'], '<!--s:onas-tabula-->') && str_contains($p5['doprava.html'], '<!--s:doprava-foto-->')
  && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'], json_encode([$r, array_map(fn($x) => $x['zle'], $kr)], JSON_UNESCAPED_UNICODE));
$D5 = Zmena::zive();
$alb = array_values(array_filter($D5['galeria']['albumy'], fn($a) => ($a['zdroj'] ?? '') === 'stary-web'));
t('vlna 5: 5 starých albumov (59 fotiek) s menami podľa nadpisu, album Obrázky na stránkach mimo Galérie na webe', array_column($alb, 'id') === ['predajna-a-sklad', 'vystava-domexpo-nitra-2010', 'vystava-agrokomplex-2011', 'vystava-agrokomplex-2012', 'vystava-gardenia-2012']
  && array_sum(array_map(fn($a) => count($a['fotky']), $alb)) === 59 && Vykreslenie::polozka($D5, 'na-webe', 'zavolajte') !== null && !empty($D5['galeria']['dalsie_albumy']), json_encode(array_column($alb, 'id')));
$s5b = $snimka4(); $r2 = Migracia::spusti(false);
t('vlna 5: druhé spustenie nič nezapíše', $r2['stav'] === 'bez-zmeny' && $snimka4() === $s5b);
// S-albumy: album majiteľa s rovnakým menom ako starý album výstavy (napr. zo zálohy) – starý dostane -2
$DKx = Zmena::sKonstantami(Zmena::zive()); unset($DKx['galeria']['dalsie_albumy']);
$DKx['galeria']['albumy'] = array_values(array_filter($DKx['galeria']['albumy'], fn($a) => ($a['zdroj'] ?? '') !== 'stary-web'));
$DKx['galeria']['albumy'][] = ['id' => 'vystava-agrokomplex-2011', 'nadpis' => 'Moje fotky', 'fotky' => []];
$tg = str_replace(['<!--s:galeria-albumy-->', '<!--/s:galeria-albumy-->'], '', $p5['galeria/index.html']);
[, $zm] = (new KrokGaleriaAlbumy())->stranka('galeria/index.html', $tg, $DKx); $Y = $DKx; if ($zm) $zm($Y);
t('S-albumy: starý album výstavy, ktorého meno už má album majiteľa, dostane -2', in_array('vystava-agrokomplex-2011-2', array_column($Y['galeria']['albumy'], 'id'), true) && count(array_filter($Y['galeria']['albumy'], fn($a) => $a['id'] === 'vystava-agrokomplex-2011')) === 1);
// texty pre Google pri stránke, ktorá má len vrch stránky (Kontakt): vrch ostane
[$X, $e] = Obsah::google(Zmena::zive(), 'kontakt.html', ['titulok' => 'Kontakt a predajňa v Nitre', 'popis' => Zmena::zive()['firma']['kontakt_popis']]);
t('texty pre Google pri Kontakte nezmažú vrch stránky; náhľad hovorí o Google, nie o vrchu stránky', $e === null && $hlavaD($X, 'kontakt.html') === $hlavaD(Zmena::zive(), 'kontakt.html') && ($X['texty']['stranky']['kontakt.html']['titulok'] ?? '') === 'Kontakt a predajňa v Nitre'
  && in_array('Ako ukáže Google: Kontakt', Rozdiel::vety(Zmena::zive(), $X), true) && !array_filter(Rozdiel::vety(Zmena::zive(), $X), fn($v) => str_starts_with($v, 'Vrch stránky')), (string)$e);
// vrch stránky: pravidlá nadpisu, zverejnenie, fotka z telefónu
$Dz = Zmena::zive();
$hp = fn(array $o) => $o + ['nad' => 'Služby', 'h1' => 'Výpočet materiálu, poradenstvo a doprava', 'lede_auto' => '1', 'hlavicka' => 'ponechat'];
[, $e1] = ObsahStranok::hlava($Dz, 'sluzby', $hp(['h1' => 'Služby']), []);
[, $e2] = ObsahStranok::hlava($Dz, 'sluzby', $hp(['h1' => 'Jeden dva tri štyri päť šesť sedem osem']), []);
[, $e3] = ObsahStranok::hlava($Dz, 'sluzby', $hp(['h1' => (string)$hlavaD($Dz, 'doprava.html')['h1']]), []);
[, $e4] = ObsahStranok::hlava($Dz, 'sluzby', $hp([]), []);
t('vrch stránky: nadpis 2 až 7 slov, iný ako na ostatných stránkach; bez zmeny nič', $e1 !== null && str_contains($e1, '2 až 7 slov') && $e2 !== null && $e3 !== null && str_contains($e3, 'Rovnaký nadpis') && $e4 !== null && str_contains($e4, 'nie je čo zmeniť'), json_encode([$e1, $e2, $e3, $e4], JSON_UNESCAPED_UNICODE));
[$X, $e] = ObsahStranok::hlava($Dz, 'sluzby', $hp(['h1' => 'Poradíme, spočítame a dovezieme', 'lede_auto' => '', 'lede' => 'Výpočet spotreby, cenová ponuka aj poradenstvo sú zadarmo.', 'hlavicka' => 'bez']), []);
[$ez, $rz] = $e === null ? $zverejniM($X, 'Vrch stránky Služby') : [$e, []];
$sl = (string)file_get_contents($wM('sluzby.html'));
t('vrch stránky Služby: nový nadpis a veta, bez fotky; zverejní sa len stránka Služby (a mapa webu), web = údaje, náhľad to povie', $ez === null && str_contains($sl, 'Poradíme, spočítame a dovezieme') && str_contains($sl, '<p class=lede>Výpočet spotreby, cenová ponuka aj poradenstvo sú zadarmo.</p>')
  && !str_contains($hlS($sl), 'has-img') && array_values(array_filter($rz['zmenene'] ?? [], fn($p) => str_ends_with($p, '.html'))) === ['sluzby.html'] && !Zmena::stavWebu()['rozdielne']
  && (bool)array_filter(Rozdiel::vety($Dz, $X), fn($v) => str_starts_with($v, 'Vrch stránky Služby: nadpis „Poradíme')), (string)$ez . json_encode($rz['zmenene'] ?? null));
$Dz = Zmena::zive();
[$X, $e, $var] = ObsahStranok::hlava($Dz, 'caste-otazky', ['nad' => (string)$hlavaD($Dz, 'caste-otazky.html')['nad'], 'h1' => (string)$hlavaD($Dz, 'caste-otazky.html')['h1'], 'lede' => (string)$hlavaD($Dz, 'caste-otazky.html')['lede']], ['hlava_foto' => nahraj("$VST/letak.jpg")]);
[$ez] = $e === null ? $zverejniM($X, 'Fotka Časté otázky') : [$e];
$co = (string)file_get_contents($wM('caste-otazky.html')); $hf = $hlavaD(Zmena::zive(), 'caste-otazky.html')['foto'] ?? null;
t('veľká fotka hore z telefónu na stránke Časté otázky (predtým bez fotky): has-img, srcset nahratej fotky, miesto hlava: na hárku fotky', $ez === null && str_contains($hlS($co), 'page-head has-img') && Miesto::jeNahrata($hf) && str_contains($hlS($co), (string)$hf['webp'][0][1])
  && ($m = Miesto::najdi(Zmena::zive(), 'hlava:caste-otazky')) !== null && $m['zoznam'] && count(Miesto::fotky(Zmena::zive(), $m)) === 1 && !Zmena::stavWebu()['rozdielne'], (string)$ez);
// albumy: premenovanie, nový album s tromi fotkami, poradie, odstránenie
$Dz = Zmena::zive();
[$X, $e] = ObsahStranok::album($Dz, 'nazov', 'vystava-agrokomplex-2011', ['nadpis' => 'Agrokomplex Nitra 2011']);
[$ez] = $e === null ? $zverejniM($X, 'Album') : [$e];
$ga = (string)file_get_contents($wM('galeria/index.html'));
t('album: premenovanie sa zverejní na stránke Galéria (nadpis aj popisky fotiek), náhľad to povie', $ez === null && str_contains($ga, '<span>Agrokomplex Nitra 2011</span>') && str_contains($ga, 'data-cap="Agrokomplex Nitra 2011"')
  && in_array('Galéria: album „Výstava Agrokomplex 2011“ sa volá „Agrokomplex Nitra 2011“', Rozdiel::vety($Dz, $X), true) && !Zmena::stavWebu()['rozdielne'], (string)$ez);
$Dz = Zmena::zive();
[$X, $e, $nid] = ObsahStranok::albumNovy($Dz, ['nadpis' => 'Výstava Agrokomplex 2027']);
[, $e1] = ObsahStranok::albumNovy($Dz, ['nadpis' => 'Agrokomplex Nitra 2011']);
$mN = $e === null ? Miesto::najdi($X, 'galeria:' . $nid) : null;
$nove = array_map(fn($i) => Subory::fotkaUcel(nahraj("$VST/letak.jpg"), "Nový album $i", 'galeria'), [1, 2, 3]);
[$X2, $e2] = $mN ? Miesto::pridaj($X, $mN, $nove, ['Stánok na výstave', 'Tehly na výstave', 'Strešná krytina na výstave']) : [$X, 'miesto'];
[$ez] = $e2 === null ? $zverejniM($X2, 'Nový album') : [$e2];
$ga = (string)file_get_contents($wM('galeria/index.html'));
t('nový album s tromi fotkami: meno z názvu, rovnaký názov odmietne, na webe album s 3 fotografiami, náhľad to povie', $e === null && $nid === 'vystava-agrokomplex-2027' && $e1 !== null && $ez === null && str_contains($ga, '<span>Výstava Agrokomplex 2027</span></span><small>3 fotografie</small>')
  && $mN['spat'] === ['album', ['id' => $nid]] && (bool)array_filter(Rozdiel::vety($Dz, $X2), fn($v) => str_starts_with($v, 'Galéria: nový album „Výstava Agrokomplex 2027“')) && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $nid, $e1, $ez, $e2, $mN['spat'] ?? null, preg_match('#<span>Výstava Agrokomplex 2027</span>.{0,60}#u', $ga, $mm) ? $mm[0] : '', array_values(array_filter(Rozdiel::vety($Dz, $X2), fn($v) => str_contains($v, 'album')))], JSON_UNESCAPED_UNICODE));
$Dz = Zmena::zive();
[$X, $e] = ObsahStranok::album($Dz, 'vyssie', $nid, []);
$ids = fn(array $D) => array_column(ObsahStranok::albumyMajitela($D), 'id');
[$Xz, $ez1] = ObsahStranok::album($Dz, 'zmazat', 'vystava-gardenia-2012', []);
[$Xz2, $ez2] = ObsahStranok::album($Dz, 'zmazat', 'vystava-gardenia-2012', ['potvrdit' => '1']);
[, $ep] = ObsahStranok::album($Dz, 'zmazat', 'predajna', ['potvrdit' => '1']);
t('album: poradie medzi albumami majiteľa, odstránenie len so zaškrtnutím, pevné albumy sa odstrániť nedajú', $e === null && array_slice($ids($X), -2) === [$nid, 'vystava-gardenia-2012'] && $ez1 !== null && $ez2 === null && !in_array('vystava-gardenia-2012', $ids($Xz2), true)
  && $ep === 'Album neexistuje.' && in_array('Galéria: odstránený album „Výstava Gardenia 2012“', Rozdiel::vety($Dz, $Xz2), true) && in_array('Galéria: iné poradie albumov', Rozdiel::vety($Dz, $X), true), json_encode($ids($X)));
// obrázky s údajom: vizitka v päte 77 stránok, Zavolajte nám na Kontakte; Obrázky na stránkach sa dajú len vymeniť
$Dz = Zmena::zive(); $sv = $snimka4()['w'];
$mg = Miesto::najdi($Dz, 'galeria:grafika');
[$X, $e] = Miesto::vymen($Dz, $mg, 'vizitka', Subory::fotkaUcel(nahraj("$VST/letak.jpg"), 'Vizitka', 'grafika'));
[$ez, $rz] = $e === null ? $zverejniM($X, 'Vizitka') : [$e, []];
$viz = Vykreslenie::polozka(Zmena::zive(), 'grafika', 'vizitka');
$sP = array_filter(Kontrola::vsetkyStranky(), fn($p) => str_contains((string)file_get_contents($wM($p)), '<div class="wrap f-viz">') && str_contains((string)file_get_contents($wM($p)), basename((string)$viz['webp'][0][1])));
t('vizitka vymenená v Galérii: nová fotka (srcset) v päte aspoň 77 stránok, Zmení sa toľko stránok, web = údaje', $ez === null && ($viz['zdroj'] ?? '') === 'sprava' && count($sP) >= 77 && count(array_filter($rz['zmenene'] ?? [], fn($p) => str_ends_with($p, '.html'))) >= 77
  && !Zmena::stavWebu()['rozdielne'], (string)$ez . ' ' . count($sP));
$idV = Zmena::zalohy()[0]['id']; $ev = Zmena::vratit($idV); $pr = Zmena::priprav(); $ez = $pr['chyby'] ? 'náhľad' : Zmena::zverejni();
t('vizitka: Vrátiť v Zmenách vráti každú stránku do bajtu', $ev === null && $ez === null && $snimka4()['w'] === $sv, (string)$ev . (string)$ez);
$Dz = Zmena::zive(); $mw = Miesto::najdi($Dz, 'galeria:na-webe');
[$X, $e] = Miesto::vymen($Dz, $mw, 'zavolajte', Subory::fotkaUcel(nahraj("$VST/letak.jpg"), 'Zavolajte nám', 'grafika'));
[, $ed] = Miesto::zmaz($Dz, $mw, 'napiste'); [, $eh] = Miesto::viditelnost($Dz, $mw, 'hodiny', false);
$X2 = $X; $X2['firma']['mobil'] = '0905 999 888';
[$ez] = $e === null ? $zverejniM($X, 'Zavolajte nám') : [$e];
$kt = (string)file_get_contents($wM('kontakt.html'));
t('Zavolajte nám vymenené: Kontakt aj Služby ukážu nahratý obrázok, pri zmene mobilu sa už neskrýva; odstrániť a skryť sa nedá', $ez === null && str_contains($kt, (string)Vykreslenie::polozka(Zmena::zive(), 'na-webe', 'zavolajte')['webp'][0][1]) && !str_contains($kt, 'kontakt-zavolajte-288')
  && !array_filter(Rozdiel::obrazky($X, $X2), fn($o) => str_contains($o['nazov'], 'Zavolajte')) && $ed !== null && $eh !== null && !Zmena::stavWebu()['rozdielne'], (string)$ez);
// fotky na pevných miestach: pôvodná do bajtu, po výmene nahratá; odstrániť sa nedá
$Dz = Zmena::zive(); $zle3 = [];
foreach (ObsahStranok::FOTKY as $mi => [, $pm]) {
    [$X, $e] = ObsahStranok::fotka(Zmena::zive(), $mi, ['popis' => ''], ['foto' => nahraj("$VST/letak.jpg")]);
    [$ez] = $e === null ? $zverejniM($X, 'Fotka') : [$e];
    $f = ObsahStranok::fotkaMiesta(Zmena::zive(), $mi);
    if ($ez !== null || ($f['zdroj'] ?? '') !== 'sprava' || !str_contains((string)file_get_contents($wM($pm)), (string)$f['webp'][0][1]) || Zmena::stavWebu()['rozdielne']) $zle3[] = "$mi: " . (string)$ez;
}
$mf = Miesto::najdi(Zmena::zive(), 'foto:onas-foto'); [, $ezf] = Miesto::zmaz(Zmena::zive(), $mf, Miesto::fotky(Zmena::zive(), $mf)[0]['id'] ?? '');
t('fotka z telefónu na každom z 5 miest (Kontakt, O nás 2×, Doprava, Vlastná doprava): zverejní sa, popis ostane z pôvodnej; odstrániť sa nedá', !$zle3 && $ezf !== null
  && ObsahStranok::fotkaMiesta(Zmena::zive(), 'onas-foto')['popis'] === ObsahStranok::popisMiesta(ObsahStranok::fotkaMiesta($Dz, 'onas-foto')), implode(' | ', $zle3));
// služby na úvode = Služby; fotka služby ostáva pri uložení textov
$Dz = Zmena::zive(); $T = $Dz['texty'];
$post = ['uvod_lede' => $T['uvod_lede'], 'sluzby_uvod' => $T['sluzby_uvod'], 'uvod_onas' => implode("\n\n", $T['uvod_onas']), 'onas' => implode("\n\n", $T['onas']), 'uvod_ako_sluzby' => '1',
         'sluzby' => array_map(fn($s) => ['nazov' => $s[0], 'text' => $s[1]], $T['sluzby']), 'doprava' => array_map(fn($s) => ['nazov' => $s[0], 'text' => $s[1]], $T['doprava']),
         'sd_nadpis' => $T['sluzby_doprava']['nadpis'], 'sd_text' => $T['sluzby_doprava']['text']];
foreach (Obsah::NOVINKY_LEDE as $k => $n) if (array_key_exists($k, $T)) { if ($T[$k] === null) $post[$k . '_auto'] = '1'; else $post[$k] = $T[$k]; }
$Dz2 = $Dz; $Dz2['texty']['sluzby'][0][2] = ['zdroj' => 'sprava', 'src' => 'img/s/x.webp'];
[$Xs] = Obsah::texty($Dz2, $post);
[$X, $e] = Obsah::texty($Dz, $post);
[$ez] = $e === null ? $zverejniM($X, 'Služby na úvode') : [$e];
$ix = (string)file_get_contents($wM('index.html'));
t('karty služieb na úvode rovnako ako na stránke Služby: na úvode názvy služieb, náhľad to povie; fotka služby pri uložení textov ostane', $ez === null && Zmena::zive()['texty']['uvod_sluzby'] === array_map(fn($s) => [$s[0], $s[1]], $T['sluzby'])
  && substr_count($ix, '<article class="srv">') === count($T['sluzby']) && str_contains($ix, '<h3>' . Pomocne::e($T['sluzby'][0][0]) . '</h3>') && ($Xs['texty']['sluzby'][0][2] ?? null) === $Dz2['texty']['sluzby'][0][2]
  && in_array('Služby na úvode: ' . Ui::pocet(count($T['sluzby']), '%d karta', '%d karty', '%d kariet'), Rozdiel::vety($Dz, $X), true) && !Zmena::stavWebu()['rozdielne'], (string)$e . (string)$ez);
// zmena telefónu po všetkom: 77 stránok, web = údaje
[$Xk, $ek] = Obsah::kontakt(Zmena::zive(), ['mobil' => '0911 222 444'] + array_intersect_key(Zmena::zive()['firma'], array_flip(['pevna', 'email', 'ulica', 'mesto', 'majitel', 'ico', 'dic', 'mapa'])));
[$ez, $rz] = $ek === null ? $zverejniM($Xk, 'Kontakt') : [$ek, []];
t('zmena telefónu po úpravách etapy 3: zverejní sa na všetkých stránkach, web = údaje', $ez === null && count(array_filter($rz['zmenene'] ?? [], fn($p) => str_ends_with($p, '.html'))) >= 77 && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'], (string)$ez);
// vrátenie vlny 5 po úpravách majiteľa sa nedá; skúšobné nastavenie späť
t('vlna 5 sa po zverejnení majiteľa samostatne nevráti', Migracia::vratitOpravu4()[1] === Migracia::VETA_NEDA);
$obnov4($e3Pred); Ulozisko::zmazStrom(Nastavenie::d('zalohy')); rename($e3Zal, Nastavenie::d('zalohy'));
if (is_string($e3Oznam)) file_put_contents(Nastavenie::d('oznam.json'), $e3Oznam);
$vlny4(4);

echo "Nový rámec správy (Domov, Zmeny, Viac, Pridať fotky, Čo je nové, slová)\n";
// Čo je nové: raz na účet; účet založený novou správou ju nevidí; iný účet ju uvidí sám za seba
@unlink(Nastavenie::d('videl.json')); unset($_SESSION['videl']);
$cn = [Videl::trebaCoJeNove(null), Videl::trebaCoJeNove(''), Videl::trebaCoJeNove('Mário')];
Videl::oznac('Mário'); unset($_SESSION['videl']);
$vj = Ulozisko::citajJson(Nastavenie::d('videl.json'), []);
t('Čo je nové: raz na účet (sprava-data/videl.json); bez účtu nie; iný účet ju uvidí sám', $cn === [false, false, true] && !Videl::trebaCoJeNove('Mário') && Videl::trebaCoJeNove('Pomocník')
  && ($vj[Pristup::klucMena('Mário')]['co-je-nove'] ?? '') === Videl::CO_JE_NOVE && count($vj) === 1, json_encode([$cn, $vj], JSON_UNESCAPED_UNICODE));
t('Čo je nové: účet založený prvým nastavením ju nevidí (pristup.php volá Videl::oznac pri novom účte), index.php ju ukáže na Domove alebo po príprave',
  str_contains((string)file_get_contents("$WEB/sprava/obrazovky/pristup.php"), 'Videl::oznac($meno)') && str_contains((string)file_get_contents("$WEB/sprava/index.php"), "Videl::trebaCoJeNove(Pristup::ucet())"));
// e-mail programátora: bez predvolenej adresy, len jedna bežná adresa, nič iné sa neuloží
@unlink(Nastavenie::d('volby.json'));
$em = [Nastavenie::email(''), Nastavenie::email(' Meno.Priezvisko@Firma.SK '), Nastavenie::email('zly'), Nastavenie::email('a@b'), Nastavenie::email("x@y.sk\r\nBcc: z@w.sk"), Nastavenie::email('a@b.sk,c@d.sk'), Nastavenie::email(str_repeat('a', 70) . '@b.sk')];
t('e-mail programátora: predvolene prázdny; prázdne pole adresu zruší; jedna bežná adresa malými písmenami; zlá, viac adries a riadky navyše sa odmietnu',
  Nastavenie::volba('email_programatora') === '' && $em[0] === ['', null] && $em[1] === ['meno.priezvisko@firma.sk', null] && $em[2][1] !== null && $em[3][1] !== null && $em[4][1] !== null && $em[5][1] !== null && $em[6][1] !== null, json_encode($em, JSON_UNESCAPED_UNICODE));
Nastavenie::nastavVolbu('email_programatora', 'meno@firma.sk'); Nastavenie::nastavVolbu('neznama', 'x');
$vo = Ulozisko::citajJson(Nastavenie::d('volby.json'), []);
t('voľby správy: uloží sa len známa voľba (e-mail programátora), neznáma nie', Nastavenie::volba('email_programatora') === 'meno@firma.sk' && Nastavenie::volba('neznama') === '' && array_keys($vo) === ['email_programatora']);
Nastavenie::nastavVolbu('email_programatora', '');
t('voľby správy: prázdny e-mail tlačidlo Poslať programátorovi skryje (nič sa neposiela samo)', Nastavenie::volba('email_programatora') === '');
// odkiaľ sa úprava otvorila: len kód zo zoznamu, cieľ nikdy z adresy
$_SERVER['REQUEST_METHOD'] = 'GET';
$od = [];
foreach (['d', 's', 'f', 'q', '../', 'http://zly', ''] as $z) { $_GET['z'] = $z; $od[] = Ui::odkialKod(); }
$_SERVER['REQUEST_METHOD'] = 'POST'; $_GET['z'] = 'd'; $_POST['_od'] = 's'; $odP = Ui::odkialKod(); $_POST['_od'] = 'zly'; $odZ = Ui::odkialKod();
$_SERVER['REQUEST_METHOD'] = 'GET'; unset($_GET['z'], $_POST['_od']);
t('odkiaľ: len kódy zo zoznamu (Domov, Ďalšie stránky, Pridať fotky…); formulár nesie kód v poli _od; čokoľvek iné sa ignoruje',
  $od === ['d', 's', 'f', '', '', '', ''] && $odP === 's' && $odZ === '' && Ui::ODKIAL['d'] === ['', []] && Ui::ODKIAL['f'] === ['fotky-pridat', []], json_encode([$od, $odP, $odZ]));
$nv = [Zmena::navrat(['navrat' => ['zmeny', []]]), Zmena::navrat(['navrat' => ['hodiny', ['z' => 'd']]]), Zmena::navrat(['navrat' => ['hodiny', ['z' => 'q']]]), Zmena::navrat(['navrat' => ['https://zly.sk', []]]),
       Zmena::navrat(['navrat' => ['fotky-pridat', ['m' => 'galeria:predajna', 'z' => 'f']]]), Zmena::navrat(['navrat' => ['fotky-pridat', ['m' => '../x']]])];
t('Späť k úprave (Zmena::navrat): nové obrazovky v zozname, kód odkiaľ ostane, neznámy kód, cudzia adresa a zlé miesto sa zahodia',
  $nv === [['zmeny', []], ['hodiny', ['z' => 'd']], ['hodiny', []], ['', []], ['fotky-pridat', ['m' => 'galeria:predajna', 'z' => 'f']], ['fotky-pridat', []]], json_encode($nv));
// náhľad: obrázky s údajom, ktoré zmena skryje (rad malých obrázkov; obrázok z albumu sa dá nahradiť hneď)
$Dz = Zmena::zive(); $Xo = $Dz; $Xo['firma']['mobil'] = '0905 999 888';
$ob = Rozdiel::obrazky($Dz, $Xo); $obG = array_values(array_filter($ob, fn($o) => is_string($o['miesto'])));
t('náhľad: zmena mobilu vymenuje obrázky s číslom, ktoré sa skryjú; obrázky z albumu majú miesto a fotku na Nahradiť teraz, ostatné nie',
  count($ob) >= 2 && $obG && Miesto::najdi($Xo, $obG[0]['miesto']) !== null && preg_match(Miesto::ID_FOTKY, (string)$obG[0]['foto']) && array_filter($ob, fn($o) => $o['miesto'] === null && $o['src'] !== null)
  && Rozdiel::obrazky($Dz, $Dz) === [] && (bool)array_filter(Rozdiel::vety($Dz, $Xo), fn($v) => str_starts_with($v, Rozdiel::VETA_SKRYJU)), json_encode($ob, JSON_UNESCAPED_UNICODE));
// U2: na obrazovkách nie sú slová, ktoré plán zakazuje (texty bez HTML značiek, s medzerou; technické dôvody prípravy
// starých stránok v kontrole servera sú pre programátora a do kontroly nepatria)
$zakazane = '/\b[Bb]lok(u|y|ov|om|mi|och)?\b|\b[Oo]blas[tť]|[Kk]oncept|[Šš]títok|[Šš]títk|[Hh]lavičk|\bSEO\b|\*\*takto|\*\*slovo|Stĺpec 1|[Rr]ozpracovan|Pozrieť náhľad|Upraviť ďalej|[Tt]exty pre Google|Ďalšie časti stránok|História|Histórii|Ustálené vety|Fotky v galérii|Fotkách v galérii|Vety v katalógu|náhľad ↗|Textoch stránok|Nastavenia → Skontrolovať/u';
$vyn = ['priveľa blokov (', 'oddeľovače blokov ', 'neznámy blok', 'neznáma oblasť ', 'oblasti_v: chyba regulárneho výrazu (', 'texty pre Google chýbajú: '];   // výnimky v kóde, nie vety na obrazovke
$najdene = [];
foreach (array_merge(glob("$WEB/sprava/obrazovky/*.php"), array_diff(glob("$WEB/sprava/jadro/*.php"), ["$WEB/sprava/jadro/Migracia.php", "$WEB/sprava/jadro/KrokObal.php"]), ["$WEB/sprava/index.php"]) as $f)
    foreach (token_get_all((string)file_get_contents($f)) as $tk) {
        if (!is_array($tk) || !in_array($tk[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) continue;
        $x = preg_replace(['/<[^>]*>/', '/<[^>]*$/', '/^[^<]*>/', '/\b[a-z-]+="[^"]*"?/'], ' ', $tk[1]);   // značky aj ich kúsky (triedy, mená polí)
        if (!preg_match('/\s/u', trim($x, "'\" ")) || in_array(trim($tk[1], "'\""), $vyn, true)) continue;
        if (preg_match($zakazane, $x, $mm)) $najdene[] = basename($f) . ':' . $tk[2] . ' „' . $mm[0] . '“';
    }
// Migracia: vety pre majiteľa (oznam na Domove, Zmeny, kontrola servera)
foreach (array_merge(Migracia::VETY_FAZY3, Migracia::OZNAM_FAZY3, [Migracia::VETA_CAKA, Migracia::VETA_NEDA, Migracia::VETA_PRIPRAVUJE]) as $x) if (preg_match($zakazane, $x, $mm)) $najdene[] = 'Migracia „' . $mm[0] . '“';
t('U2: na obrazovkách, v hláškach a v Pomoci nie sú zakázané slová (blok, oblasť, koncept, štítok, hlavička, SEO, **takto**, rozpracovaná zmena, Pozrieť náhľad, Upraviť ďalej, Texty pre Google, História…)', !$najdene, implode('; ', array_slice($najdene, 0, 8)));
// U4: každá úprava má dve tlačidlá (Pozrieť a zverejniť, Uložiť a zmeniť ešte niečo); jedno tlačidlo „Pozrieť náhľad“ už nikde nie je
$zdr = ''; foreach (glob("$WEB/sprava/obrazovky/*.php") as $f) $zdr .= (string)file_get_contents($f);
t('U4: dve tlačidlá uloženia na každej úprave (Ui::ulozit), žiadne samotné „Pozrieť náhľad“ ani „Uložiť“ bez náhľadu', substr_count($zdr, 'Ui::ulozit(') >= 18 && !str_contains($zdr, '>Pozrieť náhľad<') && !str_contains($zdr, 'type="submit">Uložiť</button>'), (string)substr_count($zdr, 'Ui::ulozit('));
// R12: nová obrazovka je nový súbor; staré súbory obrazoviek ostávajú (FTP cez existujúci priečinok nič nemaže)
t('R12: súbory obrazoviek z predošlých verzií ostávajú (obsah, obsah2, pristup, web, bloky, caste) a navigacia.php je nový súbor', array_diff(['obsah.php', 'obsah2.php', 'pristup.php', 'web.php', 'bloky.php', 'caste.php', 'fotky.php', 'navigacia.php'], array_map('basename', glob("$WEB/sprava/obrazovky/*.php"))) === []);
// počet zmien na liške „Čakajú zmeny (N)“: z riadkov Čo sa zmení, pamätá si ho relácia pre ten istý stav
$_SESSION['ucet'] = 'Mário'; unset($_SESSION['pocet_zmien']);
$p0 = Ui::pocetZmien();
Zmena::ulozKoncept($Xo, 'Kontakt a firma'); $p1 = Ui::pocetZmien(); $p1b = Ui::pocetZmien();
Zmena::zahodKoncept(); unset($_SESSION['ucet'], $_SESSION['pocet_zmien']);
t('lišta Čakajú zmeny: bez zmien 0, so zmenou počet riadkov Čo sa zmení (aspoň 1), druhé otvorenie počíta z pamäte relácie', $p0 === 0 && $p1 === count(Rozdiel::vety($Dz, $Xo)) && $p1 >= 1 && $p1b === $p1, json_encode([$p0, $p1, $p1b]));
// Čo je nové po prvom prihlásení zo staršej správy: nad obrazovkou je oznam prípravy, ktorý môže povedať, čo sa na webe
// zmenilo (staršie letáky na Akciovom letáku) – úvod obrazovky mu potom neodporuje vetou „Na webe sa nič nezmenilo“ (revízia A)
require_once "$WEB/sprava/obrazovky/navigacia.php";
$oz0 = @file_get_contents(Nastavenie::d('oznam.json'));
@unlink(Nastavenie::d('oznam.json')); $uv1 = co_je_nove_uvod();
Zmena::oznamMigracie('ok', ['Správa je aktualizovaná.', 'Na stránke Akciový leták sú teraz aj staršie letáky zo stránky Akcie (2).', Migracia::ZAVER[1]]); $uv2 = co_je_nove_uvod();
$oz2 = Zmena::oznam(); $uv3 = co_je_nove_uvod();
if (is_string($oz0)) file_put_contents(Nastavenie::d('oznam.json'), $oz0); else @unlink(Nastavenie::d('oznam.json'));
t('Čo je nové: bez oznamu prípravy „Na webe sa tým nič nezmenilo“; s oznamom prípravy (zmena na Akciovom letáku) úvod bez tejto vety; po prečítaní oznamu znova', str_contains($uv1, 'Na webe sa tým nič nezmenilo')
  && !str_contains($uv2, 'nič nezmenilo') && $uv2 !== '' && is_array($oz2) && str_contains($oz2[1], 'Akciový leták') && $uv3 === $uv1, json_encode([$uv1, $uv2, $uv3]));

echo "Oprava 4, etapa 4a: katalóg (vlna 6, úpravy stránok katalógu, výrobky, karty značiek, pás značiek na úvode)\n";
if (Zmena::koncept()) Zmena::zahodKoncept();
// celý stav (web, údaje, História, oznam) sa na konci časti vráti
$e4aPred = $snimka4(); $e4aZal = Nastavenie::d('zalohy-etapa4a'); Ulozisko::zmazStrom($e4aZal); rename(Nastavenie::d('zalohy'), $e4aZal); @mkdir(Nastavenie::d('zalohy'), 0700);
$e4aOznam = @file_get_contents(Nastavenie::d('oznam.json'));
$_SESSION['ucet'] = 'Mário'; Nahravky::$relaciaTest = 'relacia-4a';
$vlny4(null);
// pokazené stránky (40 z 43): iframe v obsahu, prázdny riadok medzi časťami, ručne upravený bočný zoznam; tie tri stránky
// ostanú do bajtu (aj bez stĺpca Katalóg v päte) a kontrola servera povie dôvod
$zleStr = ['katalog/sypke-zmesy.html', 'katalog/stresne-kritiny/blachotrapez/plech-vzor-skridla.html', 'katalog/sypke-zmesy/holcim.html'];
$tz = []; foreach ($zleStr as $p) $tz[$p] = (string)file_get_contents($wM($p));
$tz0 = $tz;
$tz[$zleStr[0]] = preg_replace('#(<div class="content">)#', '$1<iframe src="https://example.com/"></iframe>', $tz[$zleStr[0]], 1);
$tz[$zleStr[1]] = preg_replace('#(<div class="content"><h2 class="sh rv">.*?</h2>)#s', "\$1\n", $tz[$zleStr[1]], 1);
$bocH = substr_count($tz[$zleStr[2]], '>Calmit</a></li>');
$tz[$zleStr[2]] = str_replace('>Calmit</a></li>', '>Calmit vápno</a></li>', $tz[$zleStr[2]]);
foreach ($tz as $p => $t) file_put_contents($wM($p), $t);
$rz = Migracia::automaticky(); $krz = Migracia::stav()['migracia']['kroky'] ?? [];
$dov = []; foreach ($krz['katalog']['zle'] ?? [] as $x) $dov[$x['stranka']] = $x['dovod'];
t('pokazené stránky katalógu: pripraví sa 40 z 43, dôvody neznámy blok, oddeľovače blokov a bočný zoznam; tri stránky do bajtu a bez stĺpca Katalóg v päte', count($krz['katalog']['ok'] ?? []) === 40
  && str_contains($dov[$zleStr[0]] ?? '', 'neznámy blok') && str_contains($dov[$zleStr[1]] ?? '', 'oddeľovače blokov') && str_contains($dov[$zleStr[2]] ?? '', 'bočný zoznam sa líši') && $bocH === 1
  && !array_filter($zleStr, fn($p) => (string)file_get_contents($wM($p)) !== $tz[$p]) && !array_intersect($zleStr, $krz['pata-katalog']['ok'] ?? []) && count($krz['pata-katalog']['ok'] ?? []) === count(Zmena::subory(Zmena::zive())) - 3
  && str_contains(implode(' ', Migracia::riadokKontroly()), 'bočný zoznam sa líši'), json_encode([$dov, count($krz['katalog']['ok'] ?? []), $bocH], JSON_UNESCAPED_UNICODE));
// revízia B: programátor stránky opraví a majiteľ ťukne Skúsiť znova → pripravia sa aj tie tri. Kategória Sypké zmesi pri prvom
// vytvorení údajov nedala text na kartách Podrobnejšie (karta podstránok) ani opis ilustrácie vo výzve: doplní ich teraz,
// inak by sa nepripravila nikdy („karty Podrobnejšie sa líšia od údajov“)
foreach ($tz0 as $p => $t) file_put_contents($wM($p), $t);
$rzz = Migracia::spusti(true); $krz = Migracia::stav()['migracia']['kroky'] ?? []; $Dz = Zmena::zive();
$szm = Vykreslenie::kat_stranka($Dz, 'katalog/sypke-zmesy.html'); $deti = Katalog::deti($Dz, (string)($szm['id'] ?? ''));
t('Skúsiť znova po oprave pokazených stránok katalógu: 43 z 43, kategória dostala text na kartách podstránok a opis ilustrácie, web = údaje', $rzz['stav'] === 'hotova' && count($krz['katalog']['ok'] ?? []) === 43 && !($krz['katalog']['zle'] ?? [])
  && is_array($szm['bloky'] ?? null) && $deti && !array_filter($deti, fn($x) => !array_key_exists('karta', $x)) && is_string($szm['dlazdica']['ilustracia']['alt'] ?? null) && $szm['dlazdica']['ilustracia']['alt'] !== ''
  && !array_filter($zleStr, fn($p) => !str_contains((string)file_get_contents($wM($p)), '<!--s:kat-obsah-->')) && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'],
  json_encode([$rzz['stav'], $krz['katalog']['zle'] ?? null, $rozdielWebu(Zmena::stavWebu())], JSON_UNESCAPED_UNICODE));
$obnov4($e4aPred); $vlny4(null);
$pred6 = $str4();
$r = Migracia::automaticky(); Zmena::oznam();
$po6 = $str4(); $kr = Migracia::stav()['migracia']['kroky'] ?? []; $D = Zmena::zive();
$katStr = array_values(array_filter(array_keys($po6), fn($p) => str_starts_with($p, 'katalog/')));
t('vlna 6: katalóg 43 z 43 stránok, stĺpec Katalóg v päte každej stránky, dlaždice a pás značiek na úvode; mimo značiek každý bajt rovnaký (okrem stránok, ktoré prevzali staršie oblasti)', Katalog::je($D) && count($kr['katalog']['ok'] ?? []) === 43 && !($kr['katalog']['zle'] ?? [1])
  && count($kr['pata-katalog']['ok'] ?? []) === count(Zmena::subory($D)) && str_contains($po6['index.html'], '<!--s:kat-dlazdice-->') && str_contains($po6['index.html'], '<!--s:uvod-znacky-->')
  && count($D['katalog']['uvod']['znacky_pas']) === 27 && count($D['katalog']['stranky']) === 42 && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce']
  && !array_filter(array_keys($pred6), fn($p) => str_ends_with($p, '.html') && !str_starts_with($p, 'katalog/') && Vykreslenie::bez_znaciek($po6[$p]) !== Vykreslenie::bez_znaciek($pred6[$p])), json_encode([$r, array_map(fn($x) => $x['zle'], $kr)], JSON_UNESCAPED_UNICODE));
$r2 = Migracia::automaticky();
t('vlna 6: druhé otvorenie nič nepripraví a nič nezapíše', $r2['bezala'] === 0 && $str4() === $po6);
// stránka katalógu nahratá znova zo staršieho balíka (bez oblastí): príprava ju pri ďalšom otvorení pripraví znova
file_put_contents($wM('katalog/murovaci-material/ytong.html'), $pred6['katalog/murovaci-material/ytong.html']);
$trebaZnova = Migracia::stav()['treba']; $r3 = Migracia::automaticky();
t('stránka katalógu nahratá znova zo staršieho balíka: príprava ju sama pripraví znova, celý web do bajtu ako po vlne 6, katalóg v údajoch bez zmeny', $trebaZnova && $r3['bezala'] >= 1 && $str4() === $po6
  && Zmena::zive()['katalog'] === $D['katalog'], json_encode($r3));
$html = fn(array $r): array => array_values(array_filter($r['zmenene'] ?? [], fn($p) => str_ends_with($p, '.html')));
$pub = function (array $X, string $popis) use ($zverejniM, $html): array { [$e, $r] = $zverejniM($X, $popis); return [$e, $html($r)]; };
$yt = Vykreslenie::kat_stranka($D, 'katalog/murovaci-material/ytong.html'); $ytId = $yt['id'];
$ytB = null; foreach ($yt['bloky'] as $b) if ($b['typ'] === 'vyrobky') { $ytB = $b; break; }
$sprac = null; foreach ($ytB['polozky'] as $x) if (($x['nazov'] ?? '') === 'Spracovanie') $sprac = $x;
$ytF = fn() => (string)file_get_contents($wM('katalog/murovaci-material/ytong.html'));
// 1. nezmenené: nič sa neuloží
[, $e] = Katalog::hlava($D, $ytId, ['verzia' => $yt['verzia'], 'menu' => Bloky::naFormular($yt['menu']), 'nadpis' => Bloky::naFormular($yt['nadpis']), 'lede' => Bloky::naFormular((string)$yt['lede']), 'karta' => Bloky::naFormular((string)($yt['karta'] ?? '')), 'hlavicka' => 'ponechat'], []);
t('vrch stránky katalógu bez zmeny: nič sa neuloží (zapísaných stránok 0)', $e === Katalog::VETA_ROVNAKE, (string)$e);
// 2. text výrobku Spracovanie na Ytongu: jedna stránka
$v = ['nazov' => 'Spracovanie', 'text' => "Jednoduché spracovanie skracuje dobu výstavby.\n\nTvárnice sa ľahko režú pílou.", 'zoznam' => implode("\n", $sprac['zoznam']), 'par' => []];
foreach ($sprac['parametre'] as $j => $pp) $v['par']["r$j"] = ['n' => Bloky::naFormular($pp[0]), 'h' => Bloky::naFormular($pp[1])];
foreach ($sprac['fotky'] as $j => $fo) $v['f']["r$j"] = ['popis' => (string)($fo['popis'] ?? $fo['alt'] ?? '')];
[$X, $e, $vid] = Katalog::vyrobok($D, $ytId, $ytB['id'], $sprac['id'], ['verzia' => $yt['verzia'], 'v' => ['r0' => $v]], []);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: Ytong');
t('výrobok Spracovanie na Ytongu: nový text, zverejní sa jedna stránka, web = údaje, id výrobku ostalo', $e === null && $ep === null && $zm === ['katalog/murovaci-material/ytong.html'] && $vid === $sprac['id']
  && str_contains($ytF(), 'Tvárnice sa ľahko režú pílou.') && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, $zm], JSON_UNESCAPED_UNICODE));
// 3. nový výrobok s dvoma fotkami a PDF: jedna stránka; fotky s účelom výrobok
$D = Zmena::zive(); $yt = Vykreslenie::kat_stranka($D, 'katalog/murovaci-material/ytong.html');
$dve = ['name' => ['a.jpg', 'b.jpg'], 'type' => ['image/jpeg', 'image/jpeg'], 'tmp_name' => [nahraj("$VST/foto-1.jpg")['tmp_name'], nahraj("$VST/foto-2.jpg")['tmp_name']], 'error' => [0, 0], 'size' => [1, 1]];
[$X, $e, $nid] = Katalog::vyrobok($D, $ytId, $ytB['id'], 'nova', ['verzia' => $yt['verzia'], 'v' => ['n0' => ['nazov' => 'Ytong **Lambda** YQ', 'text' => 'Tepelnoizolačná tvárnica pre obvodové murivo.', 'zoznam' => "hrúbka 37,5 cm\nbez zateplenia"]], 'kpdf_text' => 'Technický list (PDF)'],
    ['kf' => $dve, 'kpdf' => nahraj("$VST/letak.pdf", 'application/pdf')]);
$nv = null; if (!$e) foreach (Vykreslenie::kat_stranka($X, 'katalog/murovaci-material/ytong.html')['bloky'] as $b) foreach ($b['polozky'] ?? [] as $x) if (($x['id'] ?? '') === $nid) $nv = $x;
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: Ytong');
t('nový výrobok s dvoma fotkami a PDF: na konci časti Výrobky, id v…, fotky nahraté pre výrobok, zverejní sa jedna stránka, web = údaje', $e === null && $ep === null && $zm === ['katalog/murovaci-material/ytong.html']
  && preg_match('/\Av[a-f0-9]{6}\z/', (string)$nid) && count($nv['fotky'] ?? []) === 2 && ($nv['fotky'][0]['zdroj'] ?? '') === 'sprava' && count($nv['pdf'] ?? []) === 1 && str_starts_with($nv['pdf'][0]['subor'] ?? '', 'pdf/s/')
  && str_contains($ytF(), 'Ytong <strong>Lambda</strong> YQ') && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, $zm], JSON_UNESCAPED_UNICODE));
$poNovom = $str4(); $zNovy = Zmena::zalohy()[0]['id'];
// 4. karta značky: krátky popis, web výrobcu; nová karta značky s logom; zlé adresy a stránky odmietnuté
$D = Zmena::zive(); $sz = Vykreslenie::kat_stranka($D, 'katalog/sypke-zmesy.html'); $zb = null; foreach ($sz['bloky'] as $b) if ($b['typ'] === 'znacky') { $zb = $b; break; }
$cem = $zb['polozky'][0];
$zf = fn(array $x) => ['nazov' => Bloky::naFormular((string)$x['nazov']), 'popis' => Bloky::naFormular((string)($x['popis'] ?? '')), 'sortiment' => Bloky::naFormular((string)$x['sortiment']), 'stranka' => (string)($x['stranka'] ?? ''), 'web' => (string)($x['web'] ?? '')];
$zle4a = [];
foreach (['javascript:alert(1)', 'data:text/html,x', '//zly.sk', 'https://zly.sk/"><script>'] as $w) { [, $e] = Katalog::znacka($D, $sz['id'], $zb['id'], $cem['id'], ['verzia' => $sz['verzia'], 'web' => $w] + $zf($cem), []); if ($e === null) $zle4a[] = $w; }
foreach (['../index.html', 'katalog/neexistuje.html', 'katalog/sypke-zmesy.html'] as $st) { [, $e] = Katalog::znacka($D, $sz['id'], $zb['id'], $cem['id'], ['verzia' => $sz['verzia'], 'stranka' => $st] + $zf($cem), []); if ($e === null) $zle4a[] = $st; }
[, $e1] = Katalog::znacka($D, $sz['id'], $zb['id'], $cem['id'], ['verzia' => $sz['verzia'], 'nazov' => 'Cemmac <img src=x onerror=alert(1)>'] + $zf($cem), []);
[, $e2] = Katalog::znacka($D, $sz['id'], 'zzzzzz', $cem['id'], ['verzia' => $sz['verzia']] + $zf($cem), []);
[, $e3] = Katalog::znacka($D, 'k999', $zb['id'], $cem['id'], ['verzia' => 0] + $zf($cem), []);
[, $e4] = Katalog::znacka($D, $sz['id'], $zb['id'], $cem['id'], ['verzia' => $sz['verzia'] + 5] + $zf($cem), []);
[, $e5] = Katalog::vyrobok($D, $ytId, $ytB['id'], 'v000000', ['verzia' => $yt['verzia'] ?? 0, 'v' => ['r0' => ['nazov' => 'X']]], []);
t('karta značky a výrobok: javascript:, data:, // a značky v adrese, cudzia stránka, značky v názve, podvrhnuté id a staršia verzia formulára odmietnuté', !$zle4a && $e1 !== null && $e2 !== null && $e3 !== null && $e4 === Katalog::VETA_INA && $e5 !== null, json_encode([$zle4a, $e1, $e2, $e3, $e4, $e5], JSON_UNESCAPED_UNICODE));
[$X, $e] = Katalog::znacka($D, $sz['id'], $zb['id'], $cem['id'], ['verzia' => $sz['verzia'], 'popis' => 'Cement **CEM II** a CEM I vo vreciach.', 'web' => 'www.cemmac.sk'] + array_diff_key($zf($cem), ['popis' => 1, 'web' => 1]), []);
$cem2 = $e ? null : Vykreslenie::kat_stranka($X, 'katalog/sypke-zmesy.html')['bloky'][array_search($zb['id'], array_column($sz['bloky'], 'id'), true)]['polozky'][0];
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: Sypké zmesi');
t('karta značky Cemmac: krátky popis s tučným písmom a web výrobcu s https://, zverejní sa jedna stránka', $e === null && $ep === null && $zm === ['katalog/sypke-zmesy.html'] && ($cem2['web'] ?? '') === 'https://www.cemmac.sk'
  && str_contains((string)file_get_contents($wM('katalog/sypke-zmesy.html')), '<strong>CEM II</strong>') && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, $zm], JSON_UNESCAPED_UNICODE));
$D = Zmena::zive(); $sz = Vykreslenie::kat_stranka($D, 'katalog/sypke-zmesy.html');
[$X, $e, $zid] = Katalog::znacka($D, $sz['id'], $zb['id'], 'nova', ['verzia' => $sz['verzia'], 'nazov' => 'Novamix', 'popis' => '', 'sortiment' => 'Suché maltové zmesi.', 'stranka' => '', 'web' => 'https://www.example.sk'], ['zl' => nahraj("$VST/foto-3.jpg")]);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: Sypké zmesi');
$sh = (string)file_get_contents($wM('katalog/sypke-zmesy.html'));
t('nová karta značky s logom z telefónu: na konci kariet, id z…, zverejní sa jedna stránka, web = údaje', $e === null && $ep === null && $zm === ['katalog/sypke-zmesy.html'] && preg_match('/\Az[a-f0-9]{6}\z/', (string)$zid)
  && str_contains($sh, '<h3>Novamix</h3>') && str_contains($sh, 'class="lg" src="img/s/') === false && str_contains($sh, 'img/s/') && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, $zm], JSON_UNESCAPED_UNICODE));
// 5. pás značiek na úvode: odstrániť a pridať z karty značky
$D = Zmena::zive(); $pas = $D['katalog']['uvod']['znacky_pas'];
$por = array_map(fn($i) => "r$i", array_keys($pas));
[$X, $e] = Katalog::pas($D, ['poradie' => array_merge([$por[1], $por[0]], array_slice($por, 2)), 'zmazat' => ['r2' => '1'], 'pridat_z' => $zid], []);
$pas2 = $e ? [] : $X['katalog']['uvod']['znacky_pas'];
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Pás značiek na úvode');
t('pás značiek: iné poradie, jedno logo preč, nová značka z karty na konci; zverejní sa len úvod', $e === null && $ep === null && $zm === ['index.html'] && count($pas2) === 27 && $pas2[0] === $pas[1] && end($pas2)['z'] === $zid
  && substr_count((string)file_get_contents($wM('index.html')), 'alt="Novamix"') === 1 && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, $zm], JSON_UNESCAPED_UNICODE));
// 6. veta pod výrobkami: všetky stránky katalógu
$D = Zmena::zive();
[$X, $e] = Katalog::texty($D, ['cta_veta' => 'Zavolajte nám, poradíme a spočítame materiál zadarmo.', 'sortiment' => Bloky::naFormular((string)$D['katalog']['uvod']['sortiment']), 'pata' => (string)$D['katalog']['pata']]);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: texty');
t('veta pod výrobkami: zverejní sa 42 stránok katalógu, web = údaje', $e === null && $ep === null && count($zm) === 42 && !array_filter($zm, fn($p) => !str_starts_with($p, 'katalog/')) && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, count($zm)], JSON_UNESCAPED_UNICODE));
// 7. premenovať kategóriu (názov v menu): všetky stránky s pätou
$D = Zmena::zive(); $mm = Vykreslenie::kat_stranka($D, 'katalog/murovaci-material.html');
[$X, $e] = Katalog::hlava($D, $mm['id'], ['verzia' => $mm['verzia'], 'menu' => 'Murivo a tvárnice', 'nadpis' => Bloky::naFormular($mm['nadpis']), 'lede' => Bloky::naFormular((string)$mm['lede']), 'dl_popis' => Bloky::naFormular((string)($mm['dlazdica']['popis'] ?? '')), 'dl_znacky' => Bloky::naFormular((string)($mm['dlazdica']['znacky'] ?? '')), 'hlavicka' => 'ponechat'], []);
$sPatou = array_values(array_filter(Zmena::subory($D), fn($p) => str_contains((string)@file_get_contents($wM($p)), '<!--s:pata-katalog-->')));
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: Murovací materiál');
sort($zm); sort($sPatou);
t('premenovaná kategória: zmení sa každá stránka s pätou (' . count($sPatou) . ', v balíku 77), omrvinky aj bočné menu, web = údaje', $e === null && $ep === null && $zm === $sPatou && count($sPatou) >= 77
  && str_contains($ytF(), '>Murivo a tvárnice<') && !str_contains(Vykreslenie::bez_znaciek($ytF()), '>Murovací materiál</a>') && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, count($zm), count($sPatou)], JSON_UNESCAPED_UNICODE));
// 8. vrátenie poslednej zmeny a zmeny pred ňou: stránky do bajtu ako pred nimi
$zz = Zmena::zalohy(); $eV = Zmena::vratit($zz[0]['id']); if ($eV === null) { Zmena::priprav(); $eV = Zmena::zverejni(); }
t('vrátenie premenovania kategórie: všetky stránky do bajtu ako pred ním', $eV === null && Vykreslenie::kat_stranka(Zmena::zive(), 'katalog/murovaci-material.html')['menu'] === 'Murovací materiál' && !Zmena::stavWebu()['rozdielne'], (string)$eV);
// 9. zmena telefónu po vlne 6: katalóg aj päta s novým číslom, web = údaje
$D = Zmena::zive(); $mobPred = $D['firma']['mobil']; [$Xt, $et] = Obsah::kontakt($D, ['mobil' => '0905 333 444', 'pevna' => $D['firma']['pevna'], 'email' => $D['firma']['email']]);
[$ep, $zm] = $et ? [$et, []] : $pub($Xt, 'Telefón');
t('zmena telefónu v stave po vlne 6: stránky katalógu s novým číslom, web = údaje', $ep === null && str_contains($ytF(), '0905 333 444') && !str_contains($ytF(), $mobPred) && !Zmena::stavWebu()['rozdielne'], (string)$ep . json_encode(Zmena::stavWebu()['rozdielne']));
// 9b. leták Schiedel v rade lôg na stránke značky: odstráni sa len leták, logo ostane; zverejní sa jedna stránka
$D = Zmena::zive(); $sch = Vykreslenie::kat_stranka($D, 'katalog/kominove-systemy/schiedel.html'); $lg = null;
foreach ($sch['bloky'] as $b) if ($b['typ'] === 'loga' && str_contains(json_encode($b), 'img\/p\/571.webp')) $lg = $b;
$fp = []; foreach ($lg['fotky'] ?? [] as $k => $fo) $fp["r$k"] = ['popis' => (string)$fo['alt']] + (($fo['src'] ?? '') === 'img/p/571.webp' ? ['zmazat' => '1'] : []);
[$X, $e] = Katalog::ulozBlok($D, $sch['id'], (string)($lg['id'] ?? ''), ['verzia' => $sch['verzia'], 'f' => $fp], []);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: Schiedel');
$shF = (string)file_get_contents($wM('katalog/kominove-systemy/schiedel.html'));
t('leták Schiedel v rade lôg: odstráni sa len leták, logo Schiedel ostane, zverejní sa jedna stránka', $lg !== null && $e === null && $ep === null && $zm === ['katalog/kominove-systemy/schiedel.html']
  && !str_contains($shF, 'img/p/571.webp') && str_contains($shF, 'img/p/570.webp') && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, $zm], JSON_UNESCAPED_UNICODE));
// 10. údaje katalógu prejdú kontrolou ako v build.py (data_sprava.py): jednoduchá kontrola tvaru tu
$K = Zmena::zive()['katalog'];
$ids = []; $okIds = true; foreach ($K['stranky'] as $s) foreach ($s['bloky'] ?? [] as $b) foreach ($b['polozky'] ?? [] as $x) if (isset($x['id'])) { if (isset($ids[$x['id']])) $okIds = false; $ids[$x['id']] = 1; }
t('id výrobkov a kariet značiek sú v celom katalógu jedinečné', $okIds && count($ids) > 250, (string)count($ids));
// koniec: stav pred touto časťou
$obnov4($e4aPred); Ulozisko::zmazStrom(Nastavenie::d('zalohy')); rename($e4aZal, Nastavenie::d('zalohy'));
if (is_string($e4aOznam)) file_put_contents(Nastavenie::d('oznam.json'), $e4aOznam); else @unlink(Nastavenie::d('oznam.json'));
$vlny4(4);
unset($_SESSION['ucet'], $_SESSION['nahravky']); Nahravky::$relaciaTest = null;

echo "Oprava 4, etapa 4b: katalóg II (kostra stránky, nová stránka, skryť a zobraziť, poradie, odstrániť)\n";
if (Zmena::koncept()) Zmena::zahodKoncept();
$e4bPred = $snimka4(); $e4bZal = Nastavenie::d('zalohy-etapa4b'); Ulozisko::zmazStrom($e4bZal); rename(Nastavenie::d('zalohy'), $e4bZal); @mkdir(Nastavenie::d('zalohy'), 0700);
$e4bOznam = @file_get_contents(Nastavenie::d('oznam.json'));
$_SESSION['ucet'] = 'Mário'; Nahravky::$relaciaTest = 'relacia-4b';
require_once "$WEB/sprava/obrazovky/web.php";
$vlny4(null);
Migracia::automaticky(); Zmena::oznam();
$D = Zmena::zive(); $DK = Zmena::sKonstantami($D);
$po6b = $str4();
$katP = array_values(array_filter(array_column($D['katalog']['stranky'], 'cesta'), fn($p) => is_file($wM($p))));
// 1. kostra: každá zo 42 stránok katalógu poskladaná z kostry a údajov = stránka na webe (CR sa neráta: kópia s CRLF)
$kos = (string)file_get_contents($wM('sprava/kostry/katalog.html'));
$zleK = [];
foreach ($katP as $p) {
    $t = Vykreslenie::prepis(str_replace('@@ADRESA@@', $DK['k']['domena'] . $p, Zmena::kostra($p)), $p, $DK);
    if (Pomocne::bezCr($t) !== Pomocne::bezCr($po6b[$p])) $zleK[] = $p;
}
t('kostra stránky katalógu: všetkých 42 stránok poskladaných z kostry (predpona ciest podľa hĺbky) = stránky na webe po vlne 6', count($katP) === 42 && !$zleK && str_contains($kos, '@@PRE@@') && str_contains($kos, '@@ADRESA@@')
  && !str_contains(Zmena::kostra('katalog/a/b/c.html'), '@@PRE@@') && str_contains(Zmena::kostra('katalog/a/b/c.html'), 'href="../../../index.html"')
  && array_column(Vykreslenie::oblasti_v($kos), 0) === ['meta', 'ld-omrvinky', 'hlava-stranky', 'kat-bocny', 'kat-obsah', 'kat-podstranky', 'v-akcii', 'novinky-kat', 'kat-cta', 'pata-katalog', 'hodiny-pata', 'pata-grafika'], json_encode(array_slice($zleK, 0, 3)));
$sk = Vykreslenie::kat_stranka($D, 'katalog/stresne-kritiny.html'); $skId = $sk['id'];
$nv = fn(array $X, array $post) => Katalog::novaStranka($X, $post + ['menu' => 'Bramac', 'nadpis' => 'Bramac – betónové strešné krytiny', 'lede' => '', 'karta' => 'Betónové a keramické škridly Bramac.', 'rodic' => $skId], []);
// 2. kontroly novej stránky: kam patrí, názov, nadpis, adresa (slug) – nič sa nepodvrhne
$zle4b = [];
$hl3 = Vykreslenie::kat_stranka($D, 'katalog/stresne-kritiny/blachotrapez/plech-trapezovy.html');
$skr = $D; foreach ($skr['katalog']['stranky'] as &$x) if ($x['id'] === $skId) $x['viditelna'] = false; unset($x);
foreach ([['rodic' => $hl3['id']], ['rodic' => 'k999'], ['rodic' => '../index.html'], ['rodic' => 'katalog/stresne-kritiny.html'], ['rodic' => ['k12']], ['nadpis' => 'Bramac'], ['nadpis' => 'Jeden dva tri štyri päť šesť sedem osem'],
          ['nadpis' => str_repeat('Dlhé ', 10) . 'slovo'], ['nadpis' => Bloky::naFormular((string)Vykreslenie::kat_stranka($D, 'katalog/murovaci-material/ytong.html')['nadpis'])], ['menu' => 'Blachotrapez'], ['menu' => 'Br<script>alert(1)</script>'], ['menu' => 'X'], ['menu' => '**Bramac**'], ['nadpis' => 'Bramac {x} strecha']] as $po) {
    [, $e] = $nv($D, $po); if ($e === null) $zle4b[] = $po;
}
[, $eSkr] = $nv($skr, []);
t('nová stránka: štvrtá úroveň, neexistujúci, cudzí a podvrhnutý rodič, nadpis s 1 a 8 slovami, dlhý, rovnaký ako na inej stránke, rovnaký názov v tom istom priečinku, značky a krátky názov odmietnuté; pod skrytou stránkou nie', !$zle4b && is_string($eSkr) && str_contains($eSkr, 'skrytá'), json_encode([$zle4b, $eSkr], JSON_UNESCAPED_UNICODE));
$cesty = [];
foreach (['../../index', '%2e%2e/%2e%2e', 'Ⅹ․․／etc', 'Index', 'Ytong', 'Ťažké & „úvodzovky“ – vreckový nôž'] as $k => $m) {
    [$X, $e, $id] = Katalog::novaStranka($D, ['menu' => $m, 'nadpis' => "Skúšobná stránka číslo $k", 'rodic' => $k % 2 ? $skId : ''], []);
    $cesty[$m] = $e ?? Vykreslenie::katalog($X)['stranky'][count($X['katalog']['stranky']) - 1]['cesta'];
}
$okC = !array_filter($cesty, fn($c) => !preg_match('#\Akatalog/[a-z0-9-]+(/[a-z0-9-]+){0,2}\.html\z#', $c) || str_contains($c, '..'));
t('adresa novej stránky z názvu: ../, %2e%2e, podobné znaky a index nikdy neopustia priečinok rodiča; index je vyhradený; rovnaké meno v inom priečinku je v poriadku', $okC && $cesty['../../index'] === 'katalog/index-2.html'
  && $cesty['Index'] === 'katalog/stresne-kritiny/index-2.html' && $cesty['Ytong'] === 'katalog/ytong.html' && $cesty['Ťažké & „úvodzovky“ – vreckový nôž'] === 'katalog/stresne-kritiny/tazke-a-uvodzovky-vreckovy-noz.html', json_encode($cesty, JSON_UNESCAPED_UNICODE));
// 3. nová stránka značky Bramac pod Strešné krytiny: zapíše sa 9 stránok (nová, kategória s kartami, súrodenci a stránky
// pod nimi s bočným menu), sitemap a index hľadania; nová stránka je zo skeletu, texty pre Google sú z nadpisu a vety
[$X, $e, $bid, $var] = $nv($D, []);
$bs = $e ? null : Katalog::naUpravu($X, $bid)[1];
$sent = Rozdiel::vety($D, $X);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: nová stránka Bramac');
$bp = 'katalog/stresne-kritiny/bramac.html'; $bF = (string)@file_get_contents($wM($bp));
$ocak = ['katalog/stresne-kritiny.html', $bp, 'katalog/stresne-kritiny/blachotrapez.html', 'katalog/stresne-kritiny/blachotrapez/plech-trapezovy.html', 'katalog/stresne-kritiny/blachotrapez/plech-vzor-skridla.html',
         'katalog/stresne-kritiny/icopal.html', 'katalog/stresne-kritiny/mediterran.html', 'katalog/stresne-kritiny/onduline.html', 'katalog/stresne-kritiny/tondach.html'];
sort($ocak); sort($zm);
$zz = Zmena::zalohy()[0] ?? [];
t('nová stránka Bramac: zapíše sa 9 stránok (+ sitemap a index hľadania), adresa katalog/stresne-kritiny/bramac.html, id k43, karta na Strešné krytiny, v bočnom menu súrodencov, web = údaje', $e === null && $ep === null && $zm === $ocak && $bid === 'k43'
  && ($bs['cesta'] ?? '') === $bp && isset($zz['subory']['w:sitemap.xml'], $zz['subory']['w:assets/index.json']) && str_contains((string)file_get_contents($wM('sitemap.xml')), $bp) && str_contains((string)file_get_contents($wM('assets/index.json')), 'bramac.html')
  && str_contains((string)file_get_contents($wM('katalog/stresne-kritiny.html')), 'href="../katalog/stresne-kritiny/bramac.html"') && str_contains((string)file_get_contents($wM('katalog/stresne-kritiny/icopal.html')), '>Bramac</a>')
  && str_contains($bF, '<h1><span class="dr"><span>Bramac – betónové strešné krytiny</span></span></h1>') && str_contains($bF, '<title>Bramac | Stavebniny Richtárik Nitra</title>') && str_contains($bF, 'href="../../index.html"')
  && str_contains($bF, '<link rel="canonical" href="' . $DK['k']['domena'] . $bp . '">') && !str_contains($bF, '@@') && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'] && in_array($bp, Zmena::subory(Zmena::zive()), true)
  && in_array('Nová stránka katalógu „Bramac“ v Strešné krytiny', $sent, true) && !array_filter($sent, fn($x) => str_starts_with($x, 'Ako ukáže Google')), json_encode([$e, $ep, $zm, $sent], JSON_UNESCAPED_UNICODE));
// a hneď sa dá upraviť ako ostatné: text na stránke Bramac (jedna stránka)
$D = Zmena::zive(); $bs = Katalog::naUpravu($D, 'k43')[1];
[$X, $e] = Katalog::ulozBlok($D, 'k43', 'nova', ['verzia' => $bs['verzia'], 'typ' => 'text', 'text' => 'Betónové škridly Bramac Classic a Tegalit.'], []);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: Bramac');
t('nová stránka Bramac: pridaný text sa zverejní na jednej stránke, web = údaje', $e === null && $ep === null && $zm === [$bp] && str_contains((string)file_get_contents($wM($bp)), 'Betónové škridly Bramac Classic a Tegalit.') && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, $zm], JSON_UNESCAPED_UNICODE));
// 4. nová kategória (prvá úroveň): dlaždice na úvode a v Katalógu, päta ostáva (je 9. a ďalej), sitemap
$D = Zmena::zive();
[$X, $e, $kid] = Katalog::novaStranka($D, ['rodic' => '', 'menu' => 'Záhrada', 'nadpis' => 'Záhrada a terasa', 'lede' => 'Dlažba, obrubníky a palisády do záhrady.', 'dl_popis' => ''], []);
$pv = $e ? '' : nahlad_pocty_katalogu($D, $X);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: nová kategória');
t('nová kategória Záhrada: dlaždica na úvode a v Katalógu (text z vety), bočné menu všetkých stránok katalógu, náhľad upozorní na „15 kategórií“', $e === null && $ep === null && in_array('katalog/zahrada.html', $zm, true) && in_array('index.html', $zm, true) && in_array('katalog/index.html', $zm, true)
  && count(array_filter($zm, fn($p) => str_starts_with($p, 'katalog/'))) === 45 && str_contains((string)file_get_contents($wM('index.html')), 'Dlažba, obrubníky a palisády do záhrady.') && str_contains($pv, '16 kategórií') && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, count($zm), $ep === 'náhľad' ? Zmena::priprav()['chyby'] : $pv], JSON_UNESCAPED_UNICODE));
// 5. skryť Calmit: 5 stránok (Calmit s noindex a vetou, kategória, súrodenci); zmizne zo sitemap, hľadania, výberu nie
$D = Zmena::zive(); $ca = Vykreslenie::kat_stranka($D, 'katalog/sypke-zmesy/calmit.html'); $caP = 'katalog/sypke-zmesy/calmit.html';
$predSkr = $str4();
[$X, $e] = Katalog::viditelnost($D, $ca['id'], false, $ca['verzia']);
$sent = $e ? [] : Rozdiel::vety($D, $X);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: skryť Calmit');
$caF = (string)file_get_contents($wM($caP)); $szF = (string)file_get_contents($wM('katalog/sypke-zmesy.html'));
sort($zm);
t('skryť Calmit: zapíše sa 5 stránok, Calmit ostane s noindex a vetou „Tento tovar už nemáme v ponuke…“, odkazy na ňu zmiznú, nie je v sitemap ani v hľadaní, vo výbere stránok je ako skrytá', $e === null && $ep === null
  && $zm === ['katalog/sypke-zmesy.html', 'katalog/sypke-zmesy/baumit.html', $caP, 'katalog/sypke-zmesy/cemmac.html', 'katalog/sypke-zmesy/holcim.html'] && str_contains($caF, '<meta name="robots" content="noindex">')
  && str_contains($caF, '<p class=lede>' . Vykreslenie::KAT_SKRYTA . '</p>') && !str_contains($szF, 'href="../katalog/sypke-zmesy/calmit.html"') && !str_contains((string)file_get_contents($wM('sitemap.xml')), 'calmit')
  && !str_contains((string)file_get_contents($wM('assets/index.json')), 'calmit.html') && (Katalog::moznosti(Zmena::zive())[$caP][2] ?? null) === true && preg_match('/stránka sa skryje/u', implode(' ', $sent)) && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, $zm, $sent], JSON_UNESCAPED_UNICODE));
// akcia s odkazom na skrytú stránku: uloženie akcie odkaz nezahodí (výber obsahuje aj skryté stránky)
$D = Zmena::zive(); $X = $D; $akI = null; foreach ($X['akcie']['akcie'] as $k => $a) if ($a['stranka'] && $a['viditelna']) { $akI = $k; break; }
$X['akcie']['akcie'][$akI]['katalog'][] = $caP;
t('akcia s odkazom na skrytú stránku: odkaz sa na webe nekreslí, v údajoch ostáva a výber stránok ho pozná', !str_contains(Vykreslenie::vykresli('akcia-telo', $X['akcie']['akcie'][$akI]['stranka'], Zmena::sKonstantami($X)), 'calmit') && isset(Katalog::moznosti($X)[$caP]));
// zobraziť znova: tie isté stránky do bajtu ako pred skrytím
$D = Zmena::zive(); $ca = Vykreslenie::kat_stranka($D, $caP);
[$X, $e] = Katalog::viditelnost($D, $ca['id'], true, $ca['verzia']);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: zobraziť Calmit');
$teraz = $str4();
t('zobraziť Calmit: tých 5 stránok je do bajtu ako pred skrytím, Calmit je znova v sitemap', $e === null && $ep === null && count($zm) === 5 && !array_filter($zm, fn($p) => $teraz[$p] !== $predSkr[$p]) && str_contains($teraz['sitemap.xml'], 'calmit'), json_encode([$e, $ep, $zm], JSON_UNESCAPED_UNICODE));
// skryť kategóriu s podstránkami: celý podstrom; podstránku nejde zobraziť, kým je kategória skrytá
$D = Zmena::zive(); $ko = Vykreslenie::kat_stranka($D, 'katalog/kominove-systemy.html');
[$X, $e] = Katalog::viditelnost($D, $ko['id'], false, $ko['verzia']);
$sk2 = $e ? [] : Vykreslenie::kat_skryte($X); $qa = Vykreslenie::kat_stranka($X, 'katalog/kominove-systemy/qatro/komin-nerezovy.html');
$qa2 = $X; foreach ($qa2['katalog']['stranky'] as &$x) if ($x['id'] === $qa['id']) $x['viditelna'] = false; unset($x);
[, $eZob3] = Katalog::viditelnost($qa2, $qa['id'], true, $qa['verzia']);
t('skryť Komínové systémy: skryje sa aj celý podstrom (5 stránok), podstránku pod skrytou kategóriou zobraziť nejde (veta povie, ktorú zobraziť)', $e === null && count(array_filter(array_keys($sk2), fn($p) => str_starts_with($p, 'katalog/kominove-systemy'))) === 5
  && is_string($eZob3) && str_contains($eZob3, 'Komínové systémy'), json_encode([$e, array_keys($sk2), $eZob3], JSON_UNESCAPED_UNICODE));
// 6. poradie: kategória o jedno vyššie = všetky stránky s pätou; značka v kategórii = kategória a jej stránky
$D = Zmena::zive(); $mm = Vykreslenie::kat_stranka($D, 'katalog/murovaci-material.html');
[$X, $e] = Katalog::posunStranku($D, $mm['id'], -1, $mm['verzia']);
$sPatou = array_values(array_filter(Zmena::subory($D), fn($p) => str_contains((string)@file_get_contents($wM($p)), '<!--s:pata-katalog-->')));
$sent = $e ? [] : Rozdiel::vety($D, $X);
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: poradie');
sort($zm); sort($sPatou);
$kat0 = Vykreslenie::kat_deti(Zmena::zive(), null);
t('poradie kategórií: Murovací materiál prvý, zmení sa každá stránka s pätou (' . count($sPatou) . ') aj dlaždice, web = údaje', $e === null && $ep === null && $kat0[0]['cesta'] === 'katalog/murovaci-material.html' && $zm === $sPatou && count($zm) >= 78
  && in_array('Katalóg: iné poradie kategórií (menu, dlaždice a päta na všetkých stránkach)', $sent, true) && !Zmena::stavWebu()['rozdielne'], json_encode([$e, $ep, count($zm), count($sPatou), $sent], JSON_UNESCAPED_UNICODE));
$D = Zmena::zive(); $ho = Vykreslenie::kat_stranka($D, 'katalog/sypke-zmesy/holcim.html');
[$X, $e] = Katalog::posunStranku($D, $ho['id'], -1, $ho['verzia']);
[$Xn] = Katalog::posunStranku($D, $ho['id'], 1, $ho['verzia']);   // posledný nižšie: bez zmeny
[$ep, $zm] = $e ? [$e, []] : $pub($X, 'Katalóg: poradie');
t('poradie súrodencov: Holcim pred Cemmac – zapíše sa 5 stránok (kategória a jej 4 značky); posledný nižšie nič nezmení', $e === null && $ep === null && count($zm) === 5 && $Xn === $D
  && array_column(Vykreslenie::kat_deti(Zmena::zive(), Vykreslenie::kat_stranka(Zmena::zive(), 'katalog/sypke-zmesy.html')['id']), 'menu') === ['Baumit', 'Calmit', 'Holcim', 'Cemmac'], json_encode([$e, $ep, $zm], JSON_UNESCAPED_UNICODE));
[, $eP] = Katalog::posunStranku(Zmena::zive(), 'k999', -1, 0); [, $eP2] = Katalog::posunStranku(Zmena::zive(), $ho['id'], -1, $ho['verzia'] + 9);
t('poradie: neexistujúca stránka a staršia verzia formulára odmietnuté', is_string($eP) && $eP2 === Katalog::VETA_INA);
// 7. vrátenie zverejnenia novej stránky: stránka ostane, skrytá (noindex, nie v sitemap); vrátenie skrytia ju zobrazí
$D = Zmena::zive();
$zzN = null; foreach (Zmena::zalohy() as $m) if (in_array('Katalóg: nová kategória', (array)$m['popis'], true)) $zzN = $m['id'];
$eV = $zzN ? Zmena::vratit($zzN) : 'chýba záznam'; $rV = $eV === null ? Zmena::priprav() : []; if ($eV === null) $eV = $rV['chyby'] ? implode(' ', $rV['chyby']) : Zmena::zverejni();
$zaF = (string)@file_get_contents($wM('katalog/zahrada.html')); $Dz = Zmena::zive();
t('vrátenie zverejnenia novej kategórie: údaje ako pred ním, stránka ostane na svojej adrese skrytá (noindex, veta, nie je v sitemap ani v dlaždiciach), web = údaje', $eV === null && Katalog::index($Dz, $kid) !== null && Vykreslenie::kat_je_skryta($Dz, 'katalog/zahrada.html')
  && str_contains($zaF, 'content="noindex"') && !str_contains((string)file_get_contents($wM('sitemap.xml')), 'zahrada') && !str_contains((string)file_get_contents($wM('index.html')), 'zahrada.html') && !Zmena::stavWebu()['rozdielne'], (string)$eV);
// 8. odstrániť (S): len skrytú stránku bez podstránok, na ktorú nevedie karta akcie; zverejnenie súbor zmaže (so zálohou),
// odkazy v údajoch sa vyčistia, Vrátiť ho vráti do bajtu
$D = Zmena::zive(); $bs = Katalog::naUpravu($D, 'k43')[1]; $bl = Vykreslenie::kat_stranka($D, 'katalog/stresne-kritiny/blachotrapez.html'); $dl = Vykreslenie::kat_stranka($D, 'katalog/dlazby.html');
[, $eZ1] = Katalog::zmazStranku($D, 'k43', $bs['verzia'], true);
$Dh = $D; foreach ($Dh['katalog']['stranky'] as &$x) if (in_array($x['id'], [$bl['id'], $dl['id']], true)) $x['viditelna'] = false; unset($x);
[, $eZ2] = Katalog::zmazStranku($Dh, $bl['id'], $bl['verzia'], true);
$Dd = $Dh; foreach ($Dd['katalog']['stranky'] as $k => $x) if (($x['rodic'] ?? null) === $dl['id']) unset($Dd['katalog']['stranky'][$k]); $Dd['katalog']['stranky'] = array_values($Dd['katalog']['stranky']);
[, $eZ3] = Katalog::zmazStranku($Dd, $dl['id'], $dl['verzia'], true);
t('odstrániť: viditeľnú stránku, stránku s podstránkami a stránku, na ktorú vedie karta akcie, nejde odstrániť (veta povie prečo)', is_string($eZ1) && str_contains($eZ1, 'skrytá') && is_string($eZ2) && str_contains($eZ2, 'podstránky') && is_string($eZ3) && str_contains($eZ3, 'karta akcie'), json_encode([$eZ1, $eZ2, $eZ3], JSON_UNESCAPED_UNICODE));
// Bramac skryť, potom odstrániť; na Bramac vedie karta značky, výber pri akcii a kategória novinky – vyčistia sa
[$X] = Katalog::viditelnost($D, 'k43', false, $bs['verzia']); $pub($X, 'Katalóg: skryť Bramac');
$D = Zmena::zive(); $bs = Katalog::naUpravu($D, 'k43')[1];
$Dr = $D; $Dr['akcie']['akcie'][2]['katalog'][] = $bp; $Dr['novinky']['kategorie'][$bp] = [$Dr['novinky']['novinky'][0]['id']];
foreach ($Dr['katalog']['stranky'] as &$x) foreach ($x['bloky'] ?? [] as $j => $b) if (($b['typ'] ?? '') === 'znacky' && $x['cesta'] === 'katalog/stresne-kritiny.html') $x['bloky'][$j]['polozky'][0]['stranka'] = $bp; unset($x);
$pub($Dr, 'Odkazy na Bramac');
$D = Zmena::zive(); $bs = Katalog::naUpravu($D, 'k43')[1]; $predZm = $str4(); $bFpred = (string)file_get_contents($wM($bp));
[$X, $e] = Katalog::zmazStranku($D, 'k43', $bs['verzia'], true);
$cisto = $e === null && !in_array($bp, $X['akcie']['akcie'][2]['katalog'], true) && !isset($X['novinky']['kategorie'][$bp]) && !isset($X['texty']['stranky'][$bp]) && !str_contains(json_encode($X['katalog'], JSON_UNESCAPED_SLASHES), $bp);
$sent = $e ? [] : Rozdiel::vety($D, $X);
Zmena::ulozKoncept($X, 'Katalóg: odstrániť Bramac'); $rZ = Zmena::priprav(); $eZ = $rZ['chyby'] ? implode(' ', $rZ['chyby']) : Zmena::zverejni();
clearstatcache();
$zzZ = Zmena::zalohy()[0] ?? [];
t('odstrániť skrytú Bramac: odkazy v údajoch (akcia, novinka, karta značky, texty pre Google) sa vyčistia, zverejnenie súbor zmaže so zálohou, web = údaje', $cisto && $eZ === null && $rZ['zmazane'] === [$bp] && !file_exists($wM($bp))
  && !empty($zzZ['subory']["w:$bp"]['zmazat']) && Zmena::suborZalohy($zzZ['id'], "w:$bp") !== null && in_array('Odstránená stránka katalógu „Bramac“ (zmizne aj jej adresa)', $sent, true) && !Zmena::stavWebu()['rozdielne'] && !Zmena::stavWebu()['chybajuce'], json_encode([$e, $eZ, $rZ['zmazane'] ?? null, $sent], JSON_UNESCAPED_UNICODE));
$eV = Zmena::vratit($zzZ['id']); $rV = $eV === null ? Zmena::priprav() : []; if ($eV === null) $eV = $rV['chyby'] ? implode(' ', $rV['chyby']) : Zmena::zverejni();
clearstatcache(); $po = $str4();
t('vrátenie odstránenia: stránka Bramac je späť do bajtu (zo zálohy) a celý web ako pred odstránením', $eV === null && (string)@file_get_contents($wM($bp)) === $bFpred && in_array($bp, $rV['nove'] ?? [], true)
  && !array_filter(array_keys($predZm), fn($p) => ($po[$p] ?? null) !== $predZm[$p] && $p !== 'sitemap.xml') && !Zmena::stavWebu()['rozdielne'], (string)$eV);
// odstránenie, ktoré sa nedá dokončiť (súbor drží iný proces): web ostane celý ako predtým, súbor je späť
$D = Zmena::zive(); $bs = Katalog::naUpravu($D, 'k43')[1];
[$X] = Katalog::zmazStranku($D, 'k43', $bs['verzia'], true);
Zmena::ulozKoncept($X, 'Katalóg: odstrániť Bramac'); $rZ = Zmena::priprav(); $predZl = $str4(); $histZl = count(Zmena::zalohy());
$fb = $wM($bp);
if ($maHacik) Ulozisko::$zamknute = fn(string $c) => $c === $fb;
$eZl = $maHacik ? Zmena::zverejni() : null;
if ($maHacik) Ulozisko::$zamknute = null;
clearstatcache();
t('odstránenie, ktoré sa nepodarí (súbor drží iný proces): „Web ostal bez zmeny“, stránka aj ostatné súbory ako predtým, v Zmenách nič', $maHacik && is_string($eZl) && str_contains($eZl, 'Web ostal bez zmeny') && $str4() === $predZl && !is_file(Nastavenie::d('zurnal.json'))
  && ($rZ['zmazane'] ?? []) === [$bp] && count(Zmena::zalohy()) === $histZl, (string)$eZl);
Zmena::zahodKoncept();
// odkaz na odstraňovanú stránku mimo označených miest (ručne doplnený do stránky O nás): zverejnenie sa zastaví
$on = (string)file_get_contents($wM('o-nas.html'));
file_put_contents($wM('o-nas.html'), str_replace('</main>', '<p><a href="katalog/stresne-kritiny/bramac.html">Bramac</a></p></main>', $on));
$D = Zmena::zive(); $bs = Katalog::naUpravu($D, 'k43')[1];
[$X] = Katalog::zmazStranku($D, 'k43', $bs['verzia'], true);
Zmena::ulozKoncept($X, 'Katalóg: odstrániť Bramac'); $rZ = Zmena::priprav();
file_put_contents($wM('o-nas.html'), $on);
t('odstránenie stránky, na ktorú vedie ručný odkaz z inej stránky: náhľad to nedovolí a povie odkiaľ', (bool)array_filter($rZ['chyby'], fn($x) => str_contains($x, 'vedie odkaz zo stránky O nás')), json_encode($rZ['chyby'], JSON_UNESCAPED_UNICODE));
Zmena::zahodKoncept();
// nová stránka, ktorá ešte nie je na webe, sa dá odstrániť hneď (bez skrytia) – žiadny súbor sa nemaže
$D = Zmena::zive();
[$X, $e, $nid2] = Katalog::novaStranka($D, ['rodic' => $skId, 'menu' => 'Tegola', 'nadpis' => 'Tegola – asfaltové šindle'], []);
[$X2, $e2] = $e ? [$X, $e] : Katalog::zmazStranku($X, $nid2, 0, false);
t('nová stránka, ktorá ešte nie je na webe: odstránenie ju len zahodí z údajov (texty pre Google tiež)', $e === null && $e2 === null && Katalog::index($X2, $nid2) === null && !isset($X2['texty']['stranky']['katalog/stresne-kritiny/tegola.html']) && !Zmena::zmazaneStranky($D, $X2), json_encode([$e, $e2], JSON_UNESCAPED_UNICODE));
$D = Zmena::zive();
t('údaje: nová stránka má texty pre Google (oblasť meta sa vykreslí) a hĺbku 2', Vykreslenie::vykresli('meta', $bp, Zmena::sKonstantami($D)) !== '' && Katalog::hlbka($D, Katalog::naUpravu($D, 'k43')[1]) === 2);
// revízia B: id odstránenej stránky sa nepoužije znova. Nová stránka Tegola (najvyššie id), skryť, odstrániť a zverejniť,
// potom ďalšia nová stránka Onduline Plus: dostane iné id, takže Vrátiť odstránenia vráti Tegolu a Onduline Plus ostane
// v údajoch aj na webe (predtým dostala id Tegoly a vrátenie ju vzalo za Tegolu: „názov v menu … → Tegola“ a jej súbor zmazalo)
$tg = 'katalog/stresne-kritiny/tegola.html'; $op = 'katalog/stresne-kritiny/onduline-plus.html';
[$X, $e, $tgId] = Katalog::novaStranka(Zmena::zive(), ['rodic' => $skId, 'menu' => 'Tegola', 'nadpis' => 'Tegola – asfaltové šindle'], []);
$eT = $e ?? $pub($X, 'Katalóg: nová stránka Tegola')[0];
$D = Zmena::zive(); $tgs = Katalog::naUpravu($D, (string)$tgId)[1] ?? ['verzia' => 0];
[$X, $e] = Katalog::viditelnost($D, $tgId, false, $tgs['verzia']); $eT = $eT ?? $e ?? $pub($X, 'Katalóg: skryť Tegola')[0];
$D = Zmena::zive(); $tgs = Katalog::naUpravu($D, (string)$tgId)[1] ?? ['verzia' => 0];
[$X, $e] = Katalog::zmazStranku($D, $tgId, $tgs['verzia'], true); $eT = $eT ?? $e ?? $pub($X, 'Katalóg: odstrániť Tegola')[0];
clearstatcache(); $zZ = Zmena::zalohy()[0]['id'] ?? ''; $maxPred = max(array_map(fn($x) => (int)substr($x['id'], 1), Zmena::zive()['katalog']['stranky']));
[$X, $e, $opId] = Katalog::novaStranka(Zmena::zive(), ['rodic' => $skId, 'menu' => 'Onduline Plus', 'nadpis' => 'Onduline Plus – ľahké krytiny'], []);
$eT = $eT ?? $e ?? $pub($X, 'Katalóg: nová stránka Onduline Plus')[0];
$eV = Zmena::vratit($zZ); $rV = $eV === null ? Zmena::priprav() : []; if ($eV === null) $eV = $rV['chyby'] ? implode(' ', $rV['chyby']) : Zmena::zverejni();
clearstatcache(); $Kv = Zmena::zive()['katalog'];
t('id odstránenej stránky sa nezopakuje: nová stránka po odstránení tej s najvyšším id dostane iné id, Vrátiť odstránenia vráti Tegolu a Onduline Plus ostane v údajoch aj na webe', $eT === null && $eV === null
  && (int)substr((string)$tgId, 1) > $maxPred && $opId !== $tgId && is_file($wM($tg)) && is_file($wM($op)) && in_array($tg, array_column($Kv['stranky'], 'cesta'), true) && in_array($op, array_column($Kv['stranky'], 'cesta'), true)
  && count(array_unique(array_column($Kv['stranky'], 'id'))) === count($Kv['stranky']) && !in_array($op, $rV['zmazane'] ?? [], true) && !Zmena::stavWebu()['rozdielne'], json_encode([$eT, $eV, $tgId, $opId, $maxPred, $rV['zmazane'] ?? null], JSON_UNESCAPED_UNICODE));
// revízia B: prehľad Katalóg má v správe meno (Vrch stránok, Kontrola servera, zoznam zmien), nie cestu k súboru
t('stránka katalog/index.html sa v správe volá Katalóg', Kontrola::nazovStranky('katalog/index.html', Zmena::sKonstantami(Zmena::zive())) === 'Katalóg');
// koniec: nové súbory preč a stav pred touto časťou
foreach (['katalog/stresne-kritiny/bramac.html', 'katalog/zahrada.html', $tg, $op] as $p) @unlink($wM($p));
$obnov4($e4bPred); Ulozisko::zmazStrom(Nastavenie::d('zalohy')); rename($e4bZal, Nastavenie::d('zalohy'));
if (is_string($e4bOznam)) file_put_contents(Nastavenie::d('oznam.json'), $e4bOznam); else @unlink(Nastavenie::d('oznam.json'));
$vlny4(4);
unset($_SESSION['ucet'], $_SESSION['nahravky']); Nahravky::$relaciaTest = null;

echo "\nSpolu: $ok v poriadku, $zle zlých\n";
exit($zle ? 1 : 0);
