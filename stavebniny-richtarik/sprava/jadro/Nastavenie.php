<?php
// Cesty správy. Priečinok dát sa vyberá v pevnom poradí, nikdy podľa vstupu:
//  1. <nad koreňom webu>/sprava-data (Hosting Linux Forpsi: /<doména>/sprava-data, mimo www – z webu nedostupné),
//  2. existujúci <koreň webu>/sprava-data-<32 hex> (hosting, kde PHP nesmie zapisovať nad www: na Apache ho chráni
//     .htaccess, na IIS web.config – živý web beží na Windows IIS s PHP – a kontrola prostredia overí sondou, že je
//     z webu nedostupný),
//  3. nový <koreň webu>/sprava-data-<32 hex>.
defined('SPRAVA') || exit;

final class Nastavenie
{
    /** Súbory údajov webu (data/*.json); rovnaký zoznam má data_sprava.SUBORY, nasadenie/balik.sh (semeno)
     *  a nastroje/sprava_import.py (POVOLENE). */
    const DATA = ['firma', 'cennik', 'akcie', 'caste', 'novinky', 'galeria', 'texty', 'stranky', 'katalog', 'verzia'];
    /** Súbory údajov, ktoré pribudli v novšej verzii správy a ktoré správa vie založiť prázdne (obsah), keď ich nemá ani
     *  semeno: opravný balík nesie len sprava/ bez semena. Napĺňa ich príprava starých stránok (Migracia). */
    const PRAZDNE = ['stranky' => "{}\n", 'katalog' => "{}\n"];

    public static string $web = '';     // koreň webu (priečinok s index.html)
    public static string $data = '';    // priečinok dát správy
    public static bool $vnutriWebu = false;

    public static function init(): void
    {
        self::$web = realpath(dirname(__DIR__, 2));
        $hore = dirname(self::$web) . '/sprava-data';
        if (is_dir($hore) || (is_writable(dirname(self::$web)) && @mkdir($hore, 0700))) {
            self::$data = realpath($hore);
            self::$vnutriWebu = false;
        } else {
            $kand = glob(self::$web . '/sprava-data-*', GLOB_ONLYDIR) ?: [];
            $kand = array_values(array_filter($kand, fn($d) => preg_match('/\/sprava-data-[0-9a-f]{32}$/', $d)));
            if ($kand) self::$data = realpath($kand[0]);
            else {
                $d = self::$web . '/sprava-data-' . bin2hex(random_bytes(16));
                if (!@mkdir($d, 0700)) throw new RuntimeException('Priečinok pre údaje správy sa nedá vytvoriť.');
                self::$data = realpath($d);
            }
            self::$vnutriWebu = true;
        }
        self::ochranData();
        // hosting, kde PHP beží pod iným používateľom než FTP (Forpsi kb a2614, a2617): majiteľ musí vedieť cez FTP otvoriť
        // priečinok a prečítať súbor s kódom; ostatné súbory priamo v priečinku údajov majú 0600 (Ulozisko::zapis), podpriečinky 0700
        if (self::cudziVlastnik()) @chmod(self::$data, 0705);
        foreach (['data', 'koncept', 'staging', 'zalohy', 'relacie', 'export', 'log'] as $p) if (!is_dir(self::$data . '/' . $p)) @mkdir(self::$data . '/' . $p, 0700);
    }

    /** PHP beží pod iným používateľom, než ktorý nahral web cez FTP. Porovnáva sa sprava/index.php (vždy z FTP, správa ho
     *  neprepisuje) s používateľom PHP. Kde posix chýba, porovná sa
     *  s vlastníkom .htaccess, ktorý si správa zapísala sama. V teste sa dá režim vynútiť ($vynutCudzi). */
    public static ?bool $vynutCudzi = null;
    public static function cudziVlastnik(): bool
    {
        if (defined('SPRAVA_TEST') && self::$vynutCudzi !== null) return self::$vynutCudzi;
        $ftp = @fileowner(self::$web . '/sprava/index.php');
        $php = function_exists('posix_geteuid') ? posix_geteuid() : @fileowner(self::$data . '/.htaccess');
        return $ftp !== false && $php !== false && $ftp !== $php;
    }

    /** Ochranné súbory priečinka dát (zakážu prístup z webu na Apache aj IIS). */
    public static function ochranData(): void
    {
        $h = self::$data . '/.htaccess';
        if (!is_file($h)) @file_put_contents($h, "# Správa webu: údaje – z webu nedostupné\nRequire all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
        // web.config zo staršej verzie správy (bez filtra prípon) sa nahradí novým: dočasný súbor → premenovanie. Keď to
        // nejde, ostáva starý a správa beží ďalej; skúsi to znova pri ďalšej požiadavke.
        $w = self::$data . '/web.config';
        if (is_file($w) && str_contains((string)@file_get_contents($w), '<fileExtensions allowUnlisted="false">')) return;
        $x = self::webConfigDat();
        $tmp = $w . '.tmp-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $x, LOCK_EX) !== strlen($x) || !@rename($tmp, $w)) @unlink($tmp);
    }

    /** web.config priečinka údajov (IIS). Štyri nezávislé zákazy: <authorization> (platí len s voliteľným modulom IIS),
     *  skrytie mena priečinka (neplatí pre krátke meno Windows, napr. SPRAVA~1) a filter požiadaviek, ktorý nepovolí
     *  žiadnu príponu súboru (ani súbor bez prípony) a žiadnu metódu – ten nezávisí od mena priečinka v adrese ani od
     *  voliteľných modulov (rovnaký filter majú img/s a pdf/s). Správa číta priečinok cez súborový systém, nie cez web. */
    public static function webConfigDat(): string
    {
        $meno = basename(self::$data);
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <security>\n      <authorization>\n        <remove users=\"*\" roles=\"\" verbs=\"\" />\n        <add accessType=\"Deny\" users=\"*\" />\n      </authorization>\n"
             . "      <requestFiltering>\n        <hiddenSegments>\n          <remove segment=\"$meno\" />\n          <add segment=\"$meno\" />\n        </hiddenSegments>\n"
             . "        <fileExtensions allowUnlisted=\"false\">\n          <clear />\n          <remove fileExtension=\".\" />\n          <add fileExtension=\".\" allowed=\"false\" />\n        </fileExtensions>\n"
             . "        <verbs allowUnlisted=\"false\">\n          <clear />\n        </verbs>\n      </requestFiltering>\n    </security>\n  </system.webServer>\n</configuration>\n";
    }

    public static function d(string $rel = ''): string { return self::$data . ($rel === '' ? '' : '/' . $rel); }
    public static function w(string $rel = ''): string { return self::$web . ($rel === '' ? '' : '/' . $rel); }

    /** Živé dáta webu; pri prvom spustení sa skopírujú zo sprava/semeno (balík) alebo z data/ (repozitár). Súbor, ktorý
     *  pribudol v novšej verzii správy (napr. novinky.json), sa doplní zo semena; existujúce údaje sa nikdy neprepíšu. */
    public static function zabezpecData(): void
    {
        $chyba = array_values(array_filter(self::DATA, fn($m) => !is_file(self::d("data/$m.json"))));
        if (!$chyba) return;
        $chyba2 = fn() => array_filter(self::DATA, fn($m) => !is_file(self::d("data/$m.json")));
        foreach ([self::w('sprava/semeno'), self::w('data')] as $zdroj) {
            if (is_file($zdroj . '/akcie.json')) {
                foreach ($chyba as $m) if (is_file("$zdroj/$m.json")) copy("$zdroj/$m.json", self::d("data/$m.json"));
                break;
            }
        }
        // nový súbor, ktorý staršie semeno nemá (opravný balík bez semena na webe so staršou správou): prázdny, nech sa
        // správa nezamkne; údaje doň zapíše príprava starých stránok. Zapisuje sa len, keď ostatné údaje už sú.
        if (is_file(self::d('data/akcie.json'))) foreach (self::PRAZDNE as $m => $obsah) if (!is_file(self::d("data/$m.json"))) Ulozisko::zapis(self::d("data/$m.json"), $obsah);
        if ($chyba2()) throw new RuntimeException('Chýbajú údaje webu (sprava/semeno).');
    }

    public static function dataWebu(): array
    {
        $D = [];
        foreach (self::DATA as $m) {
            $D[$m] = Ulozisko::citajJson(self::d("data/$m.json"));
            if (!is_array($D[$m])) throw new RuntimeException("Údaje $m.json sa nedajú prečítať.");
        }
        return $D;
    }

    // ---------- voľby správy (sprava-data/volby.json): nastavenia, ktoré nie sú údajmi webu ----------
    /** Voľby, ktoré správa pozná: e-mail programátora (tlačidlo „Poslať programátorovi“ sa bez neho neukazuje;
     *  predvolená adresa nie je a správa sama nikdy nič neposiela – len otvorí poštu majiteľa). */
    const VOLBY = ['email_programatora'];

    public static function volba(string $k): string
    {
        if (!in_array($k, self::VOLBY, true)) return '';
        $v = Ulozisko::citajJson(self::d('volby.json'), []);
        return is_array($v) && is_string($v[$k] ?? null) ? $v[$k] : '';
    }

    public static function nastavVolbu(string $k, string $hodnota): void
    {
        if (!in_array($k, self::VOLBY, true)) return;
        Ulozisko::upravJson(self::d('volby.json'), function ($v) use ($k, $hodnota) { $v = is_array($v) ? $v : []; $v[$k] = $hodnota; return $v; }, []);
    }

    /** E-mail z formulára: prázdny (voľba sa zruší) alebo jedna bežná adresa. Vráti [adresa, chyba]. */
    public static function email(string $v): array
    {
        $v = trim($v);
        if ($v === '') return ['', null];
        if (strlen($v) > 120 || !preg_match('/\A[A-Za-z0-9._%+-]{1,64}@[A-Za-z0-9-]{1,63}(\.[A-Za-z0-9-]{1,63}){1,4}\z/', $v)) return ['', 'E-mail nie je napísaný správne. Príklad: meno@firma.sk.'];
        return [strtolower($v), null];
    }

    public static function konstanty(): array
    {
        static $k = null;
        if ($k === null) $k = json_decode(file_get_contents(self::w('sprava/kostry/konstanty.json')), true, 512, JSON_THROW_ON_ERROR);
        return $k;
    }

    /** Lokálny test (php -S): HTTPS sa nevyžaduje. Nikdy podľa IP adresy. */
    public static function lokalne(): bool { return PHP_SAPI === 'cli-server'; }

    /** Server Windows IIS. Koreňový .htaccess tam nič nerobí (stránka „Stránka sa nenašla“, staré adresy, hlavičky kešu);
     *  správa sama beží rovnako, jej priečinky chránia súbory web.config. */
    public static function iis(): bool { return stripos((string)($_SERVER['SERVER_SOFTWARE'] ?? ''), 'Microsoft-IIS') !== false; }

    public static function https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
    }
}
