<?php
// Kontrola prostredia hostingu (Apache na Linuxe aj Windows IIS s PHP, na ktorom beží živý web): pred prvým nastavením a v Nastaveniach. Povinné body zastavia
// správu s vetou, čo nastaviť. Pred prihlásením sa ukáže len súhrn, podrobnosti až po overení kódu alebo prihlásení.
// Sondy (súbory v priečinku dát, PHP v img/s a pdf/s) sa po overení hneď zmažú.
defined('SPRAVA') || exit;

final class Prostredie
{
    /** Priečinky webu, do ktorých správa zapisuje (súbory s oblasťami, nahrávky, index hľadania). */
    public static function priecinkyZapisu(): array
    {
        $p = ['', 'akcie', 'assets', 'img/s', 'pdf/s'];
        foreach (array_keys(Ulozisko::citajJson(Nastavenie::w('sprava/kostry/oblasti.json'), [])) as $s) $p[] = dirname($s) === '.' ? '' : dirname($s);
        return array_values(array_unique($p));
    }

    /** Adresa webu pre sondy – nikdy z hlavičky Host (tú môže podvrhnúť ktokoľvek). Poradie: lokálny test (php -S) →
     *  súbor adresa.txt v priečinku údajov (zapíše ho len ten, kto má FTP, napr. dočasná adresa pred presmerovaním domény)
     *  → doména webu z sprava/kostry/konstanty.json. Či adresa naozaj vedie na tento server, overí kontrolaAdresy(). */
    public static function zakladUrl(): string
    {
        $cesta = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/sprava/index.php'))), '/') . '/';
        if (Nastavenie::lokalne()) return 'http://127.0.0.1:' . (int)($_SERVER['SERVER_PORT'] ?? 80) . $cesta;
        $a = trim((string)@file_get_contents(Nastavenie::d('adresa.txt')));
        if (preg_match('#^https?://[a-z0-9.-]+(:\d{2,5})?/?$#i', $a)) return rtrim($a, '/') . $cesta;
        $d = (string)(Nastavenie::konstanty()['domena'] ?? '');
        return rtrim(preg_replace('#^(https://[^/]+).*$#', '$1', $d), '/') . $cesta;
    }

    private static ?bool $adresaOk = null;

    /** Kontrolná sonda: verejný súbor s náhodným obsahom v koreni webu musí prísť späť – adresa vedie na TENTO server.
     *  Inak sa ostatné sondy nedajú vyhodnotiť (napr. doména ešte vedie na starý web). */
    public static function kontrolaAdresy(): bool
    {
        if (self::$adresaOk !== null) return self::$adresaOk;
        $meno = 'sprava-sonda-' . bin2hex(random_bytes(8)) . '.txt';
        $tajne = bin2hex(random_bytes(12));
        if (@file_put_contents(Nastavenie::w($meno), $tajne) === false) return self::$adresaOk = false;
        $r = self::sonda(self::zakladUrl() . $meno);
        @unlink(Nastavenie::w($meno));
        return self::$adresaOk = ($r !== null && $r[0] === 200 && trim($r[1]) === $tajne);
    }

    /** GET na vlastný web; vráti [stav HTTP, telo, Content-Type] alebo null, ak sa server nevie spýtať sám seba. */
    public static function sonda(string $url, bool $typ = false): ?array
    {
        if (!ini_get('allow_url_fopen')) return null;
        $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 6, 'ignore_errors' => true, 'follow_location' => 0, 'header' => "Cache-Control: no-cache\r\n"],
                                      'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $telo = @file_get_contents($url, false, $ctx, 0, 4096);
        if (!isset($http_response_header) || !$http_response_header) return null;
        preg_match('#^HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m);
        $ct = '';
        foreach ($http_response_header as $hl) if (preg_match('#^content-type:\s*(.+)$#i', $hl, $mm)) $ct = trim($mm[1]);
        return [(int)($m[1] ?? 0), (string)$telo, $ct];
    }

    private static function bod(string $id, string $nazov, string $stav, string $detail, bool $povinne = true): array
    {
        return compact('id', 'nazov', 'stav', 'detail', 'povinne');
    }

    private static function bajty(string $v): int
    {
        $v = trim($v); $n = (int)$v;
        switch (strtolower(substr($v, -1))) { case 'g': $n *= 1024; case 'm': $n *= 1024; case 'k': $n *= 1024; }
        return $n;
    }

    /** post_max_size v bajtoch; 0 = server veľkosť požiadavky neobmedzuje. */
    private static function limitPost(): int
    {
        $v = (string)ini_get('post_max_size');
        return self::bajty($v === '' ? '8M' : $v);
    }

    public static function limitNahravania(): int
    {
        $subor = self::bajty(ini_get('upload_max_filesize') ?: '2M'); $post = self::limitPost();
        return $post > 0 ? min($subor, $post) : $subor;
    }

    /** Najväčšia celá požiadavka (všetky súbory formulára spolu), akú má zmysel odoslať: post_max_size, najviac však
     *  28 MB. Windows server (IIS) požiadavku nad 30 000 000 bajtov (predvolené maxAllowedContentLength, asi 28,6 MB)
     *  odmietne vlastnou chybovou stránkou skôr, než sa spustí PHP; sprava.js preto väčšiu neodošle a povie to vetou. */
    const MAX_POZIADAVKA = 28 << 20;

    public static function limitPoziadavky(): int
    {
        $post = self::limitPost();
        return $post > 0 ? min($post, self::MAX_POZIADAVKA) : self::MAX_POZIADAVKA;
    }

    /** Požiadavka bola väčšia, než PHP prijme (post_max_size): PHP ju vtedy zahodí celú – polia formulára ($_POST) aj
     *  súbory ($_FILES) sú prázdne a ostane len jej dĺžka. Nie je to vypršaný formulár. */
    public static function privelkaPoziadavka(): bool
    {
        $limit = self::limitPost();
        $dlzka = (int)($_SERVER['CONTENT_LENGTH'] ?? $_SERVER['HTTP_CONTENT_LENGTH'] ?? 0);
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !$_POST && !$_FILES && $limit > 0 && $dlzka > $limit;
    }

    public static function vetaPrivelke(): string
    {
        $mb = fn(int $b): int => (int)floor($b / 1048576);
        return 'Odoslané súbory sú príliš veľké, server ich neprijal a nič sa neuložilo. PDF môže mať najviac ' . $mb(Subory::maxPdf()) . ' MB, fotka '
            . $mb(Subory::maxFotka()) . ' MB, spolu naraz najviac ' . $mb(self::limitPoziadavky()) . ' MB. Vyplňte formulár znova s menším súborom.';
    }

    public static function avif(): bool
    {
        if (!function_exists('imageavif')) return false;
        $im = @imagecreatetruecolor(8, 8);
        if (!$im) return false;
        ob_start(); $ok = @imageavif($im, null, 60); $b = ob_get_clean();
        imagedestroy($im);
        return $ok && strlen($b) > 20;
    }

    public static function webp(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromjpeg') && (gd_info()['WebP Support'] ?? false);
    }

    /** Všetky kontroly. $sondy: aj požiadavky na vlastný web (pomalšie). */
    public static function kontroly(bool $sondy = true): array
    {
        $b = [];
        $https = Nastavenie::https() || Nastavenie::lokalne();
        $b[] = self::bod('https', 'Zabezpečené pripojenie (HTTPS)', $https ? 'ok' : 'chyba', $https ? 'Správa ide cez https://.' : Ui::hosting('https'));
        $v = version_compare(PHP_VERSION, '8.1.0', '>=');
        $b[] = self::bod('php', 'Verzia PHP', $v ? 'ok' : 'chyba', $v ? 'PHP ' . PHP_VERSION : 'Je PHP ' . PHP_VERSION . '. ' . Ui::hosting('php'));
        $chyba = array_values(array_filter(['session', 'json', 'hash', 'fileinfo', 'dom', 'libxml', 'mbstring', 'pcre'], fn($e) => !extension_loaded($e)));
        $b[] = self::bod('rozsirenia', 'Potrebné rozšírenia PHP', $chyba ? 'chyba' : 'ok', $chyba ? 'Chýba: ' . implode(', ', $chyba) . '. Zapnite ich v nastavení PHP v zákazníckom účte.' : 'session, json, hash, fileinfo, dom, mbstring');
        $w = self::webp();
        $b[] = self::bod('fotky', 'Úprava fotiek (GD s WebP)', $w ? 'ok' : 'upozornenie', $w ? 'Fotky sa uložia vo formáte WebP' . (self::avif() ? ' a AVIF.' : ' (AVIF tento server nevie, stačí WebP).') : 'Bez GD s WebP sa nedajú nahrávať fotky. Ostatné funguje.', false);
        $lim = self::limitNahravania();
        $b[] = self::bod('limity', 'Veľkosť nahrávaných súborov', $lim >= 8 << 20 ? 'ok' : 'upozornenie', 'Najviac ' . round($lim / 1048576) . ' MB naraz, pamäť ' . ini_get('memory_limit') . ', čas ' . ini_get('max_execution_time') . ' s.', false);
        // priečinok dát
        $zap = is_writable(Nastavenie::d()) && is_writable(Nastavenie::d('data'));
        $b[] = self::bod('data', 'Priečinok údajov správy', $zap ? 'ok' : 'chyba', $zap ? (Nastavenie::$vnutriWebu ? 'V priečinku webu ' . basename(Nastavenie::d()) . ' (chránený).' : 'Mimo verejného webu.') : 'Do priečinka údajov sa nedá zapisovať. ' . Ui::hosting('zapis-data'));
        // dva informačné body (nepovinné): pomôžu zo snímky obrazovky zistiť, ako hosting zaobchádza so súbormi
        $cudzi = Nastavenie::cudziVlastnik();
        $b[] = self::bod('vlastnik', 'Súbory vytvorené správou', 'ok', $cudzi ? 'Server (PHP) beží pod iným používateľom než FTP. Súbor s kódom sa cez FTP dá prečítať, ale nie zmazať; nový kód vznikne najskôr o 15 minút.' : 'Server (PHP) beží pod tým istým používateľom ako FTP.', false);
        $ht = is_file(Nastavenie::w('.htaccess'));
        if (Nastavenie::iis()) {
            // IIS súbor .htaccess nečíta: riadok nesmie svietiť ako „v poriadku“, hoci je súbor nahratý. Len informácia, správu nezastaví.
            $wc = is_file(Nastavenie::w('web.config'));
            $b[] = self::bod('htaccess', 'Nastavenie servera (.htaccess v koreni webu)', $wc ? 'ok' : 'upozornenie', $wc ? 'Tento server (Windows) súbor .htaccess nepoužíva; nastavenie má v súbore web.config v koreni webu.'
                : 'Tento server (Windows) súbor .htaccess nepoužíva. Na webe preto nefunguje stránka „Stránka sa nenašla“ ani staré adresy. Kto si web nedávno pozeral, môže po zmene ešte vidieť starú stránku, kým si ju nenačíta znova. Správy webu sa to netýka. Nastavenie pre tento server doplní programátor.', false);
        } else {
            $b[] = self::bod('htaccess', 'Nastavenie servera (.htaccess v koreni webu)', $ht || Nastavenie::lokalne() ? 'ok' : 'upozornenie', $ht ? 'Súbor je nahratý.' : (Nastavenie::lokalne() ? 'Lokálny test bez súboru.' : 'Súbor .htaccess v koreni webu chýba: nefunguje stránka „Stránka sa nenašla“ ani staré adresy. Nahrajte ho z časti 1 balíka.'), false);
        }
        if ($sondy) {
            $b[] = self::sondaDat();
            $b[] = self::sondaSpustania();
            $b[] = self::sondaJadra();
            $b[] = self::sondaSuborov();
        }
        $nezap = [];
        foreach (self::priecinkyZapisu() as $p) {
            $d = Nastavenie::w($p);
            if (!is_dir($d)) { if (in_array($p, ['img/s', 'pdf/s'], true)) @mkdir($d, 0755, true); }
            $t = $d . '/.sprava-test-' . bin2hex(random_bytes(4));
            $ok = @file_put_contents($t, 'x') === 1 && @rename($t, $t . 'b') && @unlink($t . 'b');
            @unlink($t);
            if (!$ok) $nezap[] = $p === '' ? 'koreň webu' : $p;
        }
        // nahradenie existujúcej stránky: vytvoriť nový súbor nestačí, zverejnenie stránky nahraté cez FTP nahrádza. Skúša sa
        // na jednej stránke z balíka (rovnaký obsah, rovnaký čas zmeny), pod zámkom zverejnenia – keď práve beží, neskúša sa.
        $skus = null; $nahr = null;
        foreach (['404.html', 'index.html'] as $p) if ($skus === null && is_file(Nastavenie::w($p))) $skus = $p;
        if (!$nezap && $skus !== null && Zmena::zamkni(false)) {
            try { $nahr = Ulozisko::skusNahradit(Nastavenie::w($skus)); } finally { Zmena::odomkni(); }
        }
        if ($nezap) $zapis = ['chyba', 'Nedá sa zapisovať do: ' . implode(', ', $nezap) . '. ' . Ui::hosting('zapis') . ' Potom túto stránku načítajte znova.'];
        elseif ($nahr === false) $zapis = ['chyba', 'Správa nevie nahradiť stránku, ktorá sa na web nahrala cez FTP (skúška na súbore ' . $skus . '). Zmeny by sa preto nedali zverejniť; web ostáva, ako je. Odfoťte túto stránku a pošlite ju tomu, kto vám web nahrával: server musí smieť súbory webu meniť aj mazať (na Windows právo „Upraviť“ pre priečinok webu a všetko v ňom; súbory nesmú byť len na čítanie).'];
        else $zapis = ['ok', 'Správa vie bezpečne prepisovať stránky.'];
        $b[] = self::bod('zapis', 'Zápis do súborov webu', $zapis[0], $zapis[1]);
        $rel = is_writable(Nastavenie::d('relacie'));
        $b[] = self::bod('relacia', 'Prihlásenie (relácie)', $rel ? 'ok' : 'chyba', $rel ? 'V poriadku.' : 'Priečinok relácií nie je zapisovateľný.');
        $volne = @disk_free_space(Nastavenie::d());
        $b[] = self::bod('miesto', 'Voľné miesto na hostingu', $volne === false || $volne > 200 << 20 ? 'ok' : 'upozornenie', $volne === false ? 'Nedá sa zistiť.' : round($volne / 1073741824, 1) . ' GB', false);
        $koren = is_file(Nastavenie::w('index.html')) && is_file(Nastavenie::w('assets/site.js')) && is_file(Nastavenie::w('sprava/kostry/akcia.html'));
        $b[] = self::bod('web', 'Web Stavebniny Richtárik v tom istom priečinku', $koren ? 'ok' : 'chyba', $koren ? 'Nájdený.' : 'Správa musí byť v priečinku sprava/ priamo vo webe (vedľa index.html).');
        if ($koren) {
            try {
                $st = Zmena::stavWebu();
                $b[] = self::bod('znacky', 'Označené miesta v stránkach', $st['chybajuce'] ? 'chyba' : 'ok', $st['chybajuce'] ? 'Chýbajú značky v: ' . implode(', ', array_slice($st['chybajuce'], 0, 5)) . '. Stránky upravil niekto mimo správy; zavolajte programátora.' : 'Všetkých ' . $st['oblasti'] . ' miest je na svojom mieste.');
                $b[] = self::bod('zhoda', 'Web zodpovedá uloženým údajom', $st['rozdielne'] ? 'upozornenie' : 'ok', $st['rozdielne'] ? 'Líši sa ' . count($st['rozdielne']) . ' stránok (napr. ' . implode(', ', array_slice($st['rozdielne'], 0, 3)) . '). Ak sa nahrával nový web, použite v Nastaveniach „Vrátiť na web moje zmeny“.' : 'V poriadku.', false);
            } catch (Throwable $e) {
                Dennik::chyba($e);
                $b[] = self::bod('znacky', 'Označené miesta v stránkach', 'chyba', 'Stránky sa nedajú prečítať.');
            }
            // príprava starých stránok na úpravy (Migracia): čo sa pripravilo, čo ostalo bez zmeny a prečo
            try {
                [$stav, $veta] = Migracia::riadokKontroly();
                $b[] = self::bod('migracia', 'Príprava starých stránok na úpravy', $stav, $veta, false);
            } catch (Throwable $e) {
                Dennik::chyba($e);
            }
        }
        // dlhý formulár (veľký cenník) nad max_input_vars by PHP potichu skrátilo a časť riadkov by sa stratila
        $miv = (int)ini_get('max_input_vars');
        $b[] = self::bod('formulare', 'Dlhé formuláre', $miv <= 0 || $miv >= 1000 ? 'ok' : 'upozornenie', $miv <= 0 || $miv >= 1000 ? 'Server prijme aj dlhý formulár' . ($miv > 0 ? " ($miv polí)." : '.')
            : "Server prijme z jedného formulára najviac $miv polí. Dlhý cenník by sa nemusel uložiť celý. Hosting má nastaviť max_input_vars aspoň na 1000.", false);
        Ulozisko::zapisJson(Nastavenie::d('prostredie.json'), ['cas' => time(), 'body' => $b]);
        return $b;
    }

    /** Priečinok údajov vo webe nie je dostupný z internetu (sonda cez vlastnú adresu). Obnova hesla bez prihlásenia volá
     *  len túto sondu, nie celú kontrolu: tá skúša aj nahradiť stránku webu a drží zámok zverejnenia. */
    public static function sondaDat(): array
    {
        if (!Nastavenie::$vnutriWebu) return self::bod('sonda-data', 'Údaje správy nie sú dostupné z webu', 'ok', 'Priečinok je mimo verejného webu.');
        $meno = 'sonda-' . bin2hex(random_bytes(8)) . '.txt';
        $tajne = bin2hex(random_bytes(8));
        if (!self::kontrolaAdresy()) return self::bod('sonda-data', 'Údaje správy nie sú dostupné z webu', 'chyba', 'Server nevie overiť ochranu priečinka údajov: adresa ' . self::zakladUrl() . ' nevedie na tento hosting. ' . Ui::hosting('domena') . ' Ak web so zámkom už ide a toto vidíte stále: odfoťte túto stránku a pošlite ju tomu, kto vám web nahrával.');
        file_put_contents(Nastavenie::d($meno), $tajne);
        $r = self::sonda(self::zakladUrl() . basename(Nastavenie::d()) . '/' . $meno);
        // Windows: priečinok s dlhým menom má aj krátke meno (SPRAVA~1), ktoré zákaz podľa mena priečinka nepokrýva – skúsi sa aj ono
        $kratke = false;
        if ($r !== null && (Nastavenie::iis() || DIRECTORY_SEPARATOR === '\\')) foreach (['~1', '~2'] as $k) {
            $rk = self::sonda(self::zakladUrl() . strtoupper(substr(basename(Nastavenie::d()), 0, 6)) . $k . '/' . $meno);
            if ($rk !== null && str_contains($rk[1], $tajne)) $kratke = true;
        }
        @unlink(Nastavenie::d($meno));
        if ($r === null) return self::bod('sonda-data', 'Údaje správy nie sú dostupné z webu', 'chyba', 'Server nevie overiť ochranu priečinka údajov. Odfoťte túto stránku a pošlite ju tomu, kto vám web nahrával.');
        $ok = !str_contains($r[1], $tajne) && !$kratke;
        return self::bod('sonda-data', 'Údaje správy nie sú dostupné z webu', $ok ? 'ok' : 'chyba', $ok ? 'Overené (odpoveď ' . $r[0] . ').' : (Nastavenie::iis() ? 'Priečinok údajov sa dá otvoriť z internetu! Na tomto serveri (Windows) ho má chrániť súbor web.config, ktorý si doň správa zapisuje.' : 'Priečinok údajov sa dá otvoriť z internetu! Správa potrebuje Hosting Linux (Apache), kde priečinok chráni súbor .htaccess.') . ' Odfoťte túto stránku a pošlite ju tomu, kto vám web nahrával.');
    }

    /** Malé skutočné súbory (WebP a PDF), aké nahráva správa: musia prísť s 200 a správnym typom. Ochranné súbory img/s
     *  a pdf/s môžu na hostingu, ktorý nepovolí niektoré pravidlá, vrátiť chybu 500 – fotky na webe by potom chýbali. */
    public static function sondaSuborov(): array
    {
        $nazov = 'Fotky a PDF zo správy sa na webe zobrazia';
        if (!self::kontrolaAdresy()) return self::bod('sonda-subory', $nazov, 'upozornenie', 'Server to nevie overiť sám.', false);
        $zle = [];
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        $subory = [['pdf', 'pdf', 'application/pdf', $pdf]];
        if (self::webp()) { $im = imagecreatetruecolor(4, 4); ob_start(); imagewebp($im, null, 80); $subory[] = ['img', 'webp', 'image/webp', ob_get_clean()]; imagedestroy($im); }
        foreach ($subory as [$druh, $ext, $typ, $obsah]) {
            $rel = $druh . '/s/' . date('Y') . '/' . date('m');
            if (!is_dir(Nastavenie::w($rel)) && !@mkdir(Nastavenie::w($rel), 0755, true)) { $zle[] = "$druh/s (zápis)"; continue; }
            $meno = 'sonda-' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (@file_put_contents(Nastavenie::w("$rel/$meno"), $obsah) === false) { $zle[] = "$druh/s (zápis)"; continue; }
            $r = self::sonda(self::zakladUrl() . "$rel/$meno", true);
            @unlink(Nastavenie::w("$rel/$meno"));
            if ($r === null || $r[0] !== 200 || !str_starts_with(strtolower($r[2] ?? ''), $typ)) $zle[] = "$druh/s (odpoveď " . ($r[0] ?? '–') . ')';
        }
        if ($zle) return self::bod('sonda-subory', $nazov, 'chyba', 'Nahraté súbory sa z webu nedajú otvoriť: ' . implode(', ', $zle) . '. V priečinkoch img/s a pdf/s majú byť súbory .htaccess z balíka (časť 1). Odfoťte túto stránku a pošlite ju tomu, kto vám web nahrával.');
        return self::bod('sonda-subory', $nazov, 'ok', 'Overené (WebP a PDF prídu so správnym typom).');
    }

    private static function sondaSpustania(): array
    {
        if (!self::kontrolaAdresy()) return self::bod('sonda-php', 'V priečinkoch fotiek a PDF sa nespúšťajú programy', 'upozornenie', 'Server to nevie overiť sám; ochranné súbory sú nahraté s balíkom.', false);
        $zle = []; $neovereny = false;
        foreach (['img/s', 'pdf/s'] as $p) {
            $d = Nastavenie::w($p);
            if (!is_dir($d)) @mkdir($d, 0755, true);
            $meno = 'sonda-' . bin2hex(random_bytes(6)) . '.php';
            if (@file_put_contents("$d/$meno", "<?php echo 'BE'.'ZI';") === false) { $zle[] = $p; continue; }
            $r = self::sonda(self::zakladUrl() . "$p/$meno");
            @unlink("$d/$meno");
            if ($r === null) $neovereny = true;
            elseif (str_contains($r[1], 'BEZI')) $zle[] = $p;
        }
        if ($zle) return self::bod('sonda-php', 'V priečinkoch fotiek a PDF sa nespúšťajú programy', 'chyba', 'V ' . implode(', ', $zle) . ' sa spúšťa PHP. Nahrajte .htaccess a web.config z balíka do img/s a pdf/s.');
        if ($neovereny) return self::bod('sonda-php', 'V priečinkoch fotiek a PDF sa nespúšťajú programy', 'upozornenie', 'Server to nevie overiť sám; ochranné súbory sú nahraté s balíkom.', false);
        return self::bod('sonda-php', 'V priečinkoch fotiek a PDF sa nespúšťajú programy', 'ok', 'Overené.');
    }

    private static function sondaJadra(): array
    {
        if (!self::kontrolaAdresy()) return self::bod('sonda-jadro', 'Súbory správy sú z webu zakázané', 'upozornenie', 'Server to nevie overiť sám.', false);
        $r = self::sonda(self::zakladUrl() . 'sprava/kostry/konstanty.json');
        if ($r === null) return self::bod('sonda-jadro', 'Súbory správy sú z webu zakázané', 'upozornenie', 'Server to nevie overiť sám.', false);
        $ok = $r[0] >= 400;
        return self::bod('sonda-jadro', 'Súbory správy sú z webu zakázané', $ok ? 'ok' : 'chyba', $ok ? 'Overené.' : 'Súbory sprava/ sa dajú otvoriť z internetu. Nahrajte sprava/.htaccess a sprava/web.config z balíka.');
    }

    /** Veta po zverejnení: kedy zmenu uvidia zákazníci. „Najneskôr o 10 minút“ platí len tam, kde koreňový .htaccess posiela
     *  stránkam hlavičku Cache-Control (Apache). Inde (IIS posiela len Last-Modified) berie prehliadač nedávno videnú
     *  stránku ešte nejaký čas z pamäte, preto sa nič nesľubuje a povie sa, čo pomôže. */
    public static function vetaPoZverejneni(): string
    {
        $desat = !Nastavenie::iis() && preg_match('/Apache|LiteSpeed/i', (string)($_SERVER['SERVER_SOFTWARE'] ?? '')) && is_file(Nastavenie::w('.htaccess'));
        return $desat ? 'Zákazníci ju uvidia najneskôr o 10 minút.' : 'Kto si web nedávno pozeral, môže ešte vidieť starú stránku, kým si ju nenačíta znova.';
    }

    /** Súhrn pre neprihláseného: počet povinných chýb. */
    public static function suhrn(array $body): array
    {
        $chyby = array_values(array_filter($body, fn($x) => $x['povinne'] && $x['stav'] === 'chyba'));
        return ['pripravene' => !$chyby, 'pocet' => count($chyby)];
    }
}
