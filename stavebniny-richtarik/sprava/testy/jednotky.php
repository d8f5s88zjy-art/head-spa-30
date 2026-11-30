<?php
// Jednotkové testy kľúčových funkcií správy (čistenie vstupov, šablóny, nahrávanie fotiek a PDF, zámky, zálohy,
// prerušený zápis, kódy a heslá). Spúšťa sa na KÓPII webu, nikdy nie na hostingu:
//   php sprava/testy/jednotky.php <koreň kópie webu> <priečinok so vstupnými súbormi>
// Priečinok údajov si správa vytvorí vedľa kópie (<rodič>/sprava-data). Vstupy: letak.jpg (4000 × 3000, EXIF orientácia 6
// a GPS), letak.pdf, zly.pdf (JavaScript), shell.jpg (PHP), polyglot.jpg, obr.svg, mala.png, bomba.png (12001 px).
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
$bezLede = fn(string $x) => preg_replace('#<!--s:sluzby-lede-->.*?<!--/s:sluzby-lede-->#s', '', $x);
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
t('PDF z webu (' . count($vsetky) . '): rovnaké výsledky ako predtým (žiadne nové odmietnutie)', count(array_filter($vsetky, fn($f) => Subory::pdfSProgramom(file_get_contents($f)))) <= 19);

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
$Z['cennik']['zlava'] = str_replace('5 % pri platbe v hotovosti', '7 % pri platbe v hotovosti', $D['cennik']['zlava']);
t('grafiky: zmena jediného čísla zľavy (hotovosť 7 %, „odrátaná 5 % zľava“ ostane) obrázok zliav skryje', $Z['cennik']['zlava'] !== $D['cennik']['zlava'] && str_contains($Z['cennik']['zlava'], '5 %')
  && !str_contains($obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Z)), 'zlavy-'));
$Z['cennik']['zlava'] = str_replace('odrátaná 5 % zľava', 'odrátaná 4 % zľava', $D['cennik']['zlava']);
t('grafiky: zmena vety o cenníku bez zmeny zliav obrázok nechá', $Z['cennik']['zlava'] !== $D['cennik']['zlava'] && str_contains($obl('sluzby-polozky', 'sluzby.html', Zmena::sKonstantami($Z)), 'zlavy-480'));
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
// obrázok pridaný v správe: v rámiku albumu má obe šírky (600 a 1200 px) a sizes, veľký obrázok je 1200 px
[$Pg, $e] = Obsah::galeria($D, 'pridat', ['album' => 'grafika', 'popis' => 'Skúšobný obrázok do albumu grafiky'], ['foto' => nahraj("$VST/letak.jpg")]);
$np = $e === null ? array_values(array_filter($al($Pg, 'grafika')['fotky'], fn($f) => str_starts_with($f['src'], 'img/s/'))) : [];
$gg = $e === null ? $obl('galeria-grafika', 'galeria/index.html', Zmena::sKonstantami($Pg)) : '';
t('grafiky: pridaný obrázok má v albume srcset 600 a 1200 px a sizes', count($np) === 1 && count($np[0]['webp']) === 2 && substr_count($gg, '<figure') === 8
  && (bool)preg_match('~<img src="\.\./' . preg_quote($np[0]['src'], '~') . '" srcset="\.\./' . preg_quote($np[0]['webp'][0][1], '~') . ' 600w, \.\./' . preg_quote($np[0]['webp'][1][1], '~') . ' 1200w" sizes="[^"]+"~', $gg), (string)$e . ' ' . json_encode($np[0]['webp'] ?? null));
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

echo "\nSpolu: $ok v poriadku, $zle zlých\n";
exit($zle ? 1 : 0);
