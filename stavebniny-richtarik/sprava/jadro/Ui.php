<?php
// Vzhľad obrazoviek správy: jedna obrazovka = jedna vec, veľké písmo a tlačidlá, vykanie, žiadne technické slová.
defined('SPRAVA') || exit;

final class Ui
{
    public static function e($v): string { return htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'); }

    public static function url(string $s = '', array $q = []): string
    {
        $q = $s === '' ? $q : ['s' => $s] + $q;
        return 'index.php' . ($q ? '?' . http_build_query($q) : '');
    }

    /** Odkaz zo správy na verejnú stránku webu. Číslo revízie údajov v adrese (?v=…) obíde pamäť prehliadača: po zverejnení
     *  majiteľ hneď vidí novú stránku, aj keď server neposiela hlavičky kešu (IIS). Server časť za otáznikom ignoruje. */
    public static function web(string $cesta): string
    {
        return '../' . $cesta . '?v=' . (int)(Ulozisko::citajJson(Nastavenie::d('data/verzia.json'), [])['revizia'] ?? 0);
    }

    public static function presmeruj(string $s = '', array $q = [], ?string $sprava = null, string $druh = 'ok'): void
    {
        if ($sprava !== null) $_SESSION['sprava'] = [$druh, $sprava];
        header('Location: ' . self::url($s, $q), true, 303);
        exit;
    }

    public static function flash(): string
    {
        if (empty($_SESSION['sprava'])) return '';
        [$d, $t] = $_SESSION['sprava'];
        unset($_SESSION['sprava']);
        return '<div class="hlaska ' . ($d === 'ok' ? 'ok' : ($d === 'var' ? 'var' : 'chyba')) . '" role="' . ($d === 'chyba' ? 'alert' : 'status') . '">' . nl2br(self::e($t)) . '</div>';
    }

    /** Skryté polia každého formulára: ochrana proti cudziemu odoslaniu (_t) a pre prihláseného aj stav údajov, ktorý
     *  obrazovka ukazuje (_z) – podľa neho správa spozná, že údaje medzitým zmenilo iné zariadenie (Zmena::zObrazovky). */
    public static function csrf(): string
    {
        static $z = null;
        if ($z === null) $z = Pristup::ucet() ? '<input type="hidden" name="_z" value="' . self::e(Zmena::stavUdajov()) . '">' : '';
        return '<input type="hidden" name="_t" value="' . self::e(Pristup::csrf()) . '">' . $z;
    }

    /** Oznam po automatickej oprave prerušeného zverejnenia (Zmena::oznam); len pre prihláseného. */
    private static function oznam(): string
    {
        $o = Zmena::oznam();
        return $o ? '<div class="hlaska ' . $o[0] . '" role="' . ($o[0] === 'chyba' ? 'alert' : 'status') . '">' . self::e($o[1]) . '</div>' : '';
    }

    public static function tlacidlo(string $akcia, string $text, string $trieda = 'hlavne', array $polia = [], string $s = '', string $potvrdit = ''): string
    {
        $h = '';
        foreach ($polia as $k => $v) $h .= '<input type="hidden" name="' . self::e($k) . '" value="' . self::e($v) . '">';
        return '<form method="post" action="' . self::e(self::url($s)) . '" class="inline"' . ($potvrdit ? ' data-potvrdit="' . self::e($potvrdit) . '"' : '') . '>' . self::csrf()
            . '<input type="hidden" name="a" value="' . self::e($akcia) . '">' . $h . '<button class="tl ' . $trieda . '" type="submit">' . self::e($text) . '</button></form>';
    }

    /** Lišta stavu: všetko na webe / nezverejnená zmena. */
    public static function stav(): string
    {
        if (!Pristup::ucet()) return '';
        $k = Zmena::koncept();
        if (!$k) return '<div class="stav ok">Všetko je na webe ✓</div>';
        return '<a class="stav cak" href="' . self::e(self::url('nahlad')) . '">Nezverejnené: ' . self::e(implode(', ', $k['popis'])) . ' – Pozrieť a zverejniť</a>';
    }

    public static function stranka(string $titulok, string $obsah, string $spat = 'domov', bool $prihlaseny = true, array $spatQ = []): void
    {
        // manifest správy je assets/manifest.json: súbory .json podáva každý server, pre príponu .webmanifest IIS nemá typ
        // a vrátil by 404 (rovnaký obsah ostáva aj v assets/manifest.webmanifest pre skratky pridané na plochu skôr)
        Pristup::hlavicky();
        header('Content-Type: text/html; charset=utf-8');
        $v = self::verziaAssetov();
        $hore = $prihlaseny && Pristup::ucet()
            ? '<header class="hore"><a class="spat" href="' . self::e(self::url($spat === 'domov' ? '' : $spat, $spatQ)) . '"' . ($titulok === 'Správa webu' ? ' hidden' : '') . '>‹ Späť</a><span class="meno">Správa webu</span>'
              . self::tlacidlo('odhlasit', 'Odhlásiť', 'maly', [], '', '') . '</header>' . self::stav()
            : '<header class="hore"><span class="meno">Správa webu Stavebniny Richtárik</span></header>';
        echo '<!doctype html><html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
           . '<meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#1c1a1b"><title>' . self::e($titulok) . ' – správa webu</title>'
           . '<link rel="manifest" href="assets/manifest.json"><link rel="icon" href="assets/ikona-192.png">'
           . '<link rel="stylesheet" href="assets/sprava.css?v=' . $v . '"><script src="assets/sprava.js?v=' . $v . '" defer></script></head>'
           // limity nahrávania pre sprava.js: priveľký súbor sa neodošle a majiteľ dostane vetu hneď, s vyplneným formulárom
           . '<body data-max-pdf="' . Subory::maxPdf() . '" data-max-fotka="' . Subory::maxFotka() . '" data-max-spolu="' . Prostredie::limitPoziadavky() . '">'
           . $hore . '<main id="obsah"><h1>' . self::e($titulok) . '</h1>' . ($prihlaseny && Pristup::ucet() ? self::oznam() : '') . self::flash() . $obsah . '</main></body></html>';
        exit;
    }

    private static function verziaAssetov(): string
    {
        return substr(md5((string)@filemtime(dirname(__DIR__) . '/assets/sprava.css') . (string)@filemtime(dirname(__DIR__) . '/assets/sprava.js')), 0, 8);
    }

    public static function chyba(string $text, int $kod = 400): void
    {
        http_response_code($kod);
        self::stranka('Niečo sa nepodarilo', '<p class="vela">' . self::e($text) . '</p><p><a class="tl hlavne" href="' . self::e(self::url()) . '">Späť na začiatok</a></p>', 'domov', false);
    }

    /** Skloňovanie podľa počtu: pocet(2, '%d stránka', '%d stránky', '%d stránok'). */
    public static function pocet(int $n, string $jeden, string $dva, string $vela): string
    {
        return sprintf($n === 1 ? $jeden : ($n >= 2 && $n <= 4 ? $dva : $vela), $n);
    }

    /** D4: zapamätané zariadenie zrozumiteľne („iPhone – Safari“), nie surový reťazec prehliadača. */
    public static function zariadenie(string $ua): string
    {
        if ($ua === '') return 'Zariadenie';
        $s = preg_match('/iPhone/', $ua) ? 'iPhone' : (preg_match('/iPad/', $ua) ? 'iPad' : (preg_match('/Android/', $ua) ? (preg_match('/Mobile/', $ua) ? 'Telefón Android' : 'Tablet Android')
           : (preg_match('/Windows/', $ua) ? 'Počítač Windows' : (preg_match('/Macintosh|Mac OS X/', $ua) ? 'Počítač Mac' : (preg_match('/Linux|CrOS/', $ua) ? 'Počítač' : 'Zariadenie')))));
        $p = preg_match('/Edg\//', $ua) ? 'Edge' : (preg_match('/SamsungBrowser/', $ua) ? 'Samsung Internet' : (preg_match('/OPR\/|Opera/', $ua) ? 'Opera'
           : (preg_match('/Firefox|FxiOS/', $ua) ? 'Firefox' : (preg_match('/Chrome|CriOS/', $ua) ? 'Chrome' : (preg_match('/Safari/', $ua) ? 'Safari' : '')))));
        return $p !== '' ? "$s – $p" : $s;
    }

    public static function datumCas(int $t): string { return date('j. n. Y H:i', $t); }

    /** Nápoveď pri poli na PDF: aký veľký súbor správa prijme. */
    public static function maxPdf(): string { return 'Najviac ' . (int)floor(Subory::maxPdf() / 1048576) . ' MB.'; }

    /** Odtlačky vložených skriptov stránky pre hlavičku CSP náhľadu. Prehliadač ráta odtlačok z textu skriptu po tom, čo
     *  pri čítaní HTML zmení konce riadkov CRLF aj CR na LF, preto sa tu ráta z toho istého textu (stránka nahratá cez
     *  FTP v textovom režime má CRLF). */
    public static function odtlackySkriptov(string $html): array
    {
        $hashe = [];
        preg_match_all('#<script(?![^>]*\bsrc=)(?![^>]*type="application/ld\+json")[^>]*>(.*?)</script>#s', $html, $m);
        foreach ($m[1] as $s) $hashe[] = "'sha256-" . base64_encode(hash('sha256', str_replace(["\r\n", "\r"], "\n", $s), true)) . "'";
        return array_values(array_unique($hashe));
    }
}
