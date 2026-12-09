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

    /** $navyse: ['vratit' => id zverejnenia] – hláška po zverejnení dostane tlačidlo „Vrátiť túto zmenu“. */
    public static function presmeruj(string $s = '', array $q = [], ?string $sprava = null, string $druh = 'ok', array $navyse = []): void
    {
        // úprava sa neuložila: fotky a PDF, ktoré majiteľ vybral, ostanú vybrané vo formulári (netreba ich vyberať znova);
        // len súbor, ktorý formulár poslal priamo a úprava sa k nemu nedostala, treba vybrať znova (veta to povie)
        if ($druh === 'chyba') { $znova = Nahravky::nechaj(); if ($sprava !== null && $znova !== '') $sprava .= ' ' . $znova; }
        if ($sprava !== null) $_SESSION['sprava'] = [$druh, $sprava, $navyse];
        // návrat na tú istú úpravu (chyba, uložené miesto na fotke): ostane aj to, odkiaľ sa úprava otvorila
        if ($s !== '' && $s === ($_GET['s'] ?? null) && !isset($q['z']) && ($k = self::odkialKod()) !== '') $q['z'] = $k;
        header('Location: ' . self::url($s, $q), true, 303);
        exit;
    }

    public static function flash(): string
    {
        if (empty($_SESSION['sprava'])) return '';
        [$d, $t] = $_SESSION['sprava'];
        $navyse = is_array($_SESSION['sprava'][2] ?? null) ? $_SESSION['sprava'][2] : [];
        unset($_SESSION['sprava']);
        // po zverejnení: omyl sa dá vrátiť hneď z hlášky (otvorí náhľad vrátenia, na web až po ťuknutí Zverejniť)
        $vratit = is_string($navyse['vratit'] ?? null) && preg_match(Zmena::ID_ZALOHY, $navyse['vratit']) && self::$prihlaseny
            ? '<div class="hlaska-tl">' . self::tlacidlo('vratit', 'Vrátiť túto zmenu', 'maly', ['id' => $navyse['vratit']], 'zmeny') . '</div>' : '';
        return '<div class="hlaska ' . ($d === 'ok' ? 'ok' : ($d === 'var' ? 'var' : 'chyba')) . '" role="' . ($d === 'chyba' ? 'alert' : 'status') . '">' . nl2br(self::e($t)) . $vratit . '</div>';
    }

    // ---------- odkiaľ sa úprava otvorila ----------
    /** Obrazovky, z ktorých sa úprava otvára (kód v odkaze: z=<kód>). ‹ Späť aj „Uložiť a zmeniť ešte niečo“ potom vedú
     *  tam. Z adresy ani z formulára sa nikdy neberie cieľ, len kód z tohto zoznamu. Ďalšie etapy sem pridajú svoje
     *  obrazovky (Hľadať, Upraviť stránku). */
    const ODKIAL = ['d' => ['', []], 's' => ['dalsie', []], 'a' => ['akcie', []], 'n' => ['novinky', []], 'v' => ['viac', []], 'f' => ['fotky-pridat', []], 'z' => ['zmeny', []]];

    /** Kód obrazovky, z ktorej sa táto úprava otvorila (z adresy, pri odoslanom formulári z jeho poľa _od), alebo ''. */
    public static function odkialKod(): string
    {
        $z = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? ($_POST['_od'] ?? ($_GET['z'] ?? '')) : ($_GET['z'] ?? '');
        return is_string($z) && isset(self::ODKIAL[$z]) ? $z : '';
    }

    /** [obrazovka, parametre], odkiaľ sa táto úprava otvorila, alebo null. */
    public static function odkial(): ?array
    {
        $k = self::odkialKod();
        return $k === '' ? null : self::ODKIAL[$k];
    }

    /** Skryté polia každého formulára: ochrana proti cudziemu odoslaniu (_t) a pre prihláseného aj stav údajov, ktorý
     *  obrazovka ukazuje (_z) – podľa neho správa spozná, že údaje medzitým zmenilo iné zariadenie (Zmena::zObrazovky). */
    public static function csrf(): string
    {
        static $z = null;
        if ($z === null) $z = Pristup::ucet() ? '<input type="hidden" name="_z" value="' . self::e(Zmena::stavUdajov()) . '">' : '';
        $od = self::odkialKod();   // odkiaľ sa úprava otvorila: formulár to nesie ďalej (Späť a „Uložiť a zmeniť ešte niečo“)
        return '<input type="hidden" name="_t" value="' . self::e(Pristup::csrf()) . '">' . $z . ($od !== '' ? '<input type="hidden" name="_od" value="' . self::e($od) . '">' : '');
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

    /** Počet zmien, ktoré čakajú na zverejnenie (riadky zoznamu „Čo sa zmení“); 0 = nič nečaká. Ráta sa raz pre daný
     *  stav údajov (pamätá si ho relácia), aby obrazovky nepočítali rozdiel pri každom otvorení. */
    public static function pocetZmien(): int
    {
        if (!Pristup::ucet()) return 0;
        $k = Zmena::koncept();
        if (!$k || !is_array($k['data'] ?? null)) return 0;
        $stav = Zmena::stavUdajov();
        $p = $_SESSION['pocet_zmien'] ?? null;
        if (is_array($p) && ($p[0] ?? '') === $stav && is_int($p[1] ?? null)) return $p[1];
        $n = 0;
        try { $n = count(Rozdiel::vety(Zmena::zive(), $k['data'])); } catch (Throwable $e) { Dennik::chyba($e); }
        $n = max(1, $n);
        $_SESSION['pocet_zmien'] = [$stav, $n];
        return $n;
    }

    /** Veta lišty „Čakajú zmeny“ (rovnaká na hlavných obrazovkách aj v Zmenách). */
    public static function vetaCaka(int $n): string { return 'Čakajú zmeny (' . $n . ') – Pozrieť a zverejniť'; }

    /** Malé kresby k hlavným obrazovkám (bez obrázkov a písiem z cudzích serverov). */
    const IKONY = [
        'domov' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9.5h13V10"/><path d="M10 19.5v-5h4v5"/>',
        'hladat' => '<circle cx="10.5" cy="10.5" r="6"/><path d="m15 15 5.5 5.5"/>',
        'stranky' => '<rect x="4.5" y="3.5" width="15" height="17" rx="2"/><path d="M8 8.5h8M8 12h8M8 15.5h5"/>',
        'zmeny' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'viac' => '<circle cx="5.5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="18.5" cy="12" r="1.3"/>',
    ];

    /** Hlavné obrazovky správy: na telefóne lišta dole, na počítači panel vľavo. Hľadať a Stránky sa ukážu samy, keď
     *  ich obrazovky existujú (pribudnú v ďalších etapách). $caka: počet zmien, ktoré čakajú (značka pri Zmenách). */
    private static function karty(int $caka): string
    {
        $s = is_string($_GET['s'] ?? null) ? $_GET['s'] : '';
        $skupina = ['' => 'domov', 'najst' => 'hladat', 'cena' => 'hladat', 'stranky' => 'stranky', 'upravit' => 'stranky', 'zmeny' => 'zmeny', 'nahlad' => 'zmeny',
                    'viac' => 'viac', 'nastavenia' => 'viac', 'kontrola' => 'viac', 'pomoc' => 'viac', 'google' => 'viac', 'co-je-nove' => 'viac'][$s] ?? '';
        $polozky = [['', 'Domov', 'domov', true], ['najst', 'Hľadať', 'hladat', function_exists('obrazovka_najst')], ['stranky', 'Stránky', 'stranky', function_exists('obrazovka_stranky')],
                    ['zmeny', 'Zmeny', 'zmeny', true], ['viac', 'Viac', 'viac', true]];
        $h = '<nav class="karty" aria-label="Hlavné obrazovky">';
        foreach ($polozky as [$kam, $nazov, $ik, $je]) {
            if (!$je) continue;
            $h .= '<a href="' . self::e(self::url($kam)) . '"' . ($ik === $skupina ? ' class="tu" aria-current="page"' : '') . '>'
                . '<svg class="ik" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . self::IKONY[$ik] . '</svg>'
                . '<span>' . $nazov . '</span>' . ($ik === 'zmeny' && $caka ? '<span class="odznak">' . $caka . '<span class="citacka"> čaká na zverejnenie</span></span>' : '') . '</a>';
        }
        return $h . '</nav>';
    }

    private static bool $prihlaseny = false;   // obrazovka pre prihláseného (hláška po zverejnení smie niesť tlačidlo Vrátiť)

    /** Obrazovka správy. $druh: 'hub' (hlavná obrazovka alebo zoznam: na telefóne s lištou Domov | Zmeny | Viac dole
     *  a s lištou „Čakajú zmeny“), 'uprava' (formulár s tlačidlami uloženia dole: lišty sa na telefóne neukazujú),
     *  'nahlad'. Bez $druh sa rozhodne podľa obsahu: obrazovka s lištou tlačidiel dole (.dole) je úprava. Na počítači
     *  (od 1000 px) je panel s hlavnými obrazovkami vľavo vždy. Obsah, ktorý sa začína vlastným <h1>, nadpis nedostane. */
    public static function stranka(string $titulok, string $obsah, string $spat = 'domov', bool $prihlaseny = true, array $spatQ = [], ?string $druh = null): void
    {
        // manifest správy je assets/manifest.json: súbory .json podáva každý server, pre príponu .webmanifest IIS nemá typ
        // a vrátil by 404 (rovnaký obsah ostáva aj v assets/manifest.webmanifest pre skratky pridané na plochu skôr)
        Pristup::hlavicky();
        header('Content-Type: text/html; charset=utf-8');
        $v = self::verziaAssetov();
        // polia, ktoré majiteľ zmenil vo formulári, ktorý sa neuložil (obsah.php, uloz_a_nahlad): doplní ich sprava.js
        $ob = '';
        if (isset($_SESSION['obnovit'])) { $ob = ' data-obnovit="' . self::e(json_encode($_SESSION['obnovit'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)) . '"'; unset($_SESSION['obnovit']); }
        $dnu = $prihlaseny && Pristup::ucet();
        self::$prihlaseny = (bool)$dnu;
        $domov = $titulok === 'Správa webu';
        if ($dnu) {
            if (!in_array($druh, ['hub', 'uprava', 'nahlad'], true)) $druh = str_contains($obsah, 'class="dole') ? 'uprava' : 'hub';
            // ‹ Späť vedie tam, odkiaľ sa úprava otvorila (z=<kód>), inak na obrazovku nad ňou
            if ($od = self::odkial()) [$spat, $spatQ] = [$od[0] === '' ? 'domov' : $od[0], $od[1]];
            $caka = self::pocetZmien();
            $hore = '<header class="hore"><a class="spat" href="' . self::e(self::url($spat === 'domov' ? '' : $spat, $spatQ)) . '"' . ($domov ? ' hidden' : '') . '>‹ Späť</a><span class="meno">Správa webu</span>'
                  . ($domov ? '' : '<a class="hore-domov" href="' . self::e(self::url()) . '">Domov</a>') . '</header>' . self::karty($caka);
            // lišta „Čakajú zmeny“: na hlavných obrazovkách (v Zmenách je to isté tlačidlo hneď hore)
            $lista = $caka && $druh === 'hub' && ($_GET['s'] ?? '') !== 'zmeny'
                ? '<a class="caka-lista" href="' . self::e(self::url('nahlad')) . '">' . self::e(self::vetaCaka($caka)) . ' ›</a>' : '';
            $trieda = ' class="prihlaseny druh-' . $druh . ($lista !== '' ? ' ma-listu' : '') . '" data-caka="' . $caka . '"';
        } else {
            $hore = '<header class="hore"><span class="meno">Správa webu Stavebniny Richtárik</span></header>';
            $lista = ''; $trieda = '';
        }
        echo '<!doctype html><html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
           . '<meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#1c1a1b"><title>' . self::e($titulok) . ' – správa webu</title>'
           . '<link rel="manifest" href="assets/manifest.json"><link rel="icon" href="assets/ikona-192.png">'
           . '<link rel="stylesheet" href="assets/sprava.css?v=' . $v . '"><script src="assets/sprava.js?v=' . $v . '" defer></script></head>'
           // limity nahrávania pre sprava.js: priveľký súbor sa neodošle a majiteľ dostane vetu hneď, s vyplneným formulárom
           . '<body' . $trieda . ' data-max-pdf="' . Subory::maxPdf() . '" data-max-fotka="' . Subory::maxFotka() . '" data-max-spolu="' . Prostredie::limitPoziadavky() . '"' . $ob . '>'
           . $hore . '<main id="obsah">' . self::sNadpisom($titulok, $obsah, ($dnu ? self::oznam() : '') . self::flash()) . '</main>' . $lista . '</body></html>';
        exit;
    }

    /** Nadpis obrazovky, pod ním hlášky a obsah. Obsah, ktorý sa začína vlastným <h1> (Domov: pozdrav s menom), si
     *  nadpis nesie sám a hlášky idú hneď pod neho. */
    private static function sNadpisom(string $titulok, string $obsah, string $hlasky): string
    {
        if (!str_starts_with($obsah, '<h1')) return '<h1>' . self::e($titulok) . '</h1>' . $hlasky . $obsah;
        $k = strpos($obsah, '</h1>');
        return $k === false ? $hlasky . $obsah : substr($obsah, 0, $k + 5) . $hlasky . substr($obsah, $k + 5);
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

    /** Vety, ktoré závisia od hostingu. Na Hostingu Linux Forpsi (balík pre Forpsi) konkrétne kroky v jeho zákazníckom
     *  účte; na Windows IIS (tam beží živý web, u iného hostingu) vety bez mena hostingu a bez práv 757, ktoré Windows
     *  nepozná. 'ftp' je HTML (pevný text), ostatné obyčajný text. */
    public static function hosting(string $co): string
    {
        $forpsi = !Nastavenie::iis();
        $zapis = 'Kto má údaje k FTP, nastaví v programe FileZilla priečinku www a jeho podpriečinkom práva 757 (pravé tlačidlo na www → Oprávnenia súborov → číslo 757 → zaškrtnúť „Rekurzívne použiť aj na vnorené adresáre“ a „Použiť iba na adresáre“).';
        $v = [
            'ftp' => $forpsi ? 'Súbor otvorí ten, kto má údaje k FTP (sú v zákazníckom účte Forpsi): v počítači programom <b>FileZilla</b>, alebo v prehliadači na <b>webftp.forpsi.com</b>.'
                : 'Súbor otvorí ten, kto má údaje k FTP od vášho hostingu (napríklad programom <b>FileZilla</b>).',
            'ftp-kratko' => $forpsi ? 'programom FileZilla alebo na webftp.forpsi.com, údajmi k FTP' : 'napríklad programom FileZilla, údajmi k FTP od vášho hostingu',
            'zmazat' => $forpsi ? 'zmažte cez FTP (FileZilla alebo webftp.forpsi.com)' : 'zmažte cez FTP (napríklad programom FileZilla)',
            'spravca' => $forpsi ? 'cez správcu súborov Forpsi' : 'cez FTP',
            'zalohy' => $forpsi ? 'Hosting Forpsi navyše robí vlastné zálohy každý deň (zákaznícky účet Forpsi).' : 'O zálohách na hostingu sa opýtajte správcu hostingu.',
            'zapis' => $forpsi ? $zapis : 'Server musí smieť meniť a mazať súbory v priečinku webu; nastaví to správca hostingu.',
            'zapis-data' => $forpsi ? 'Nastavte mu práva 757 (FileZilla: pravé tlačidlo → Oprávnenia súborov).' : 'Server musí smieť meniť a mazať súbory v priečinku údajov; nastaví to správca hostingu.',
            'https' => $forpsi ? 'V zákazníckom účte Forpsi otvorte Webhosting → váš web → riadok SSL certifikát → Spravovať → Požiadať o certifikát. Býva hotový do niekoľkých minút; potom otvorte túto stránku s https:// na začiatku. Bezplatný certifikát dáva Forpsi len doméne, ktorá je registrovaná vo Forpsi.'
                : 'Požiadajte správcu hostingu o certifikát SSL pre doménu webu; potom otvorte túto stránku s https:// na začiatku.',
            'php' => $forpsi ? 'V zákazníckom účte Forpsi nastavte PHP 8.1 alebo novšie (odporúčané 8.3).' : 'Požiadajte správcu hostingu o PHP 8.1 alebo novšie (odporúčané 8.3).',
            'domena' => $forpsi ? 'Doména ešte nevedie na Forpsi alebo certifikát ešte nie je hotový; skúste to o hodinu.' : 'Doména ešte nevedie na tento hosting alebo certifikát ešte nie je hotový; skúste to o hodinu.',
        ];
        return $v[$co] ?? '';
    }

    /** Nápoveď pri poli na PDF: aký veľký súbor správa prijme. */
    public static function maxPdf(): string { return 'Najviac ' . (int)floor(Subory::maxPdf() / 1048576) . ' MB.'; }

    /** Veta po „Uložiť a zmeniť ešte niečo“: úprava čaká na zverejnenie (zverejní sa spolu s ďalšími). */
    const VETA_ULOZENE = 'Uložené. Na webe to bude, až keď ťuknete Pozrieť a zverejniť.';

    // ---------- spoločné časti obrazoviek: fotky, jedna fotka, súbory PDF, tlačidlá uloženia ----------
    const PRIJMA_FOTKY = 'image/jpeg,image/png,image/webp,image/heic,image/*';
    const VETA_BEZ_FRONTY = 'Naraz najviac 3 fotky.';

    /** Fotky, ktoré ostali vybrané po neuloženom formulári: malý náhľad a značka nahrávky v zaškrtnutom políčku
     *  „Použiť“ (bez JS sa ním fotka dá zrušiť; s JS je políčko skryté a fotku zruší tlačidlo ×). */
    private static function cakajuceFotky(string $pole, string $miesto, bool $viac): string
    {
        $h = '';
        foreach (Nahravky::cakajuce('fotka', $miesto, $pole) as [$t, $o])
            $h .= '<li class="caka hotova"><img src="../' . self::e(Miesto::nahlad($o)) . '" alt="Vybraná fotka" width="104" height="104">'
                . '<label class="prepinac maly pouzit bez-fronty"><input type="checkbox" name="' . self::e(self::menoZnacky($pole, $viac)) . '" value="' . self::e($t) . '" checked> <span>Použiť</span></label>'
                . '<button type="button" class="zrus js-len" data-zrus aria-label="Zrušiť túto fotku">×</button></li>';
        return $h;
    }

    /** Veta pod fotkami, ktoré ostali vybrané po neuloženom formulári ($caka: ich dlaždice). Pri ďalšom výbere ju
     *  sprava.js prepíše stavom nahrávania. */
    private static function vetaOstali(string $caka): string
    {
        $n = substr_count($caka, '<li ');
        return $n === 0 ? '' : '<small class="fronta-stav" role="status">' . ($n === 1 ? 'Fotka ostala vybraná. Netreba ju vyberať znova.' : 'Fotky ostali vybrané. Netreba ich vyberať znova.') . '</small>';
    }

    /** Meno skrytého poľa so značkou nahrávky: pole_t, pole_t[] (viac fotiek), pole_t[kľúč] (pole[kľúč]). */
    private static function menoZnacky(string $pole, bool $viac): string
    {
        // (kľúč môže byť aj vzor nového riadka __N__, ktorý sprava.js nahradí číslom n1, n2, …)
        return preg_match('/^([a-z_]+)\[([A-Za-z0-9_]+)\]$/', $pole, $m) ? $m[1] . '_t[' . $m[2] . ']' : $pole . '_t' . ($viac ? '[]' : '');
    }

    /** Mriežka uložených fotiek miesta: ťuknutie na fotku otvorí hárok fotky (vymeniť, popis, poradie, odstrániť).
     *  $fotky: [['id', 'src', 'popis', 'pos', 'znak'], …]; $cele: náhľad ukáže celý obrázok (logá, letáky). */
    private static function mriezka(string $miesto, array $fotky, bool $cele, string $pomoc): string
    {
        $h = '<ul class="fotky-mriezka' . ($cele ? ' cele' : '') . '">';
        foreach ($fotky as $f)
            $h .= '<li' . (($f['znak'] ?? '') !== '' ? ' class="skryta"' : '') . '><a class="nahlad-fotky" href="' . self::e(self::url('foto', ['m' => $miesto, 'foto' => $f['id']])) . '"><img src="../' . self::e($f['src']) . '" alt="' . self::e($f['popis'] !== '' ? $f['popis'] : 'Fotka bez popisu') . '" width="104" height="104" loading="lazy"'
                . (($f['pos'] ?? '') !== '' ? ' data-pos="' . self::e($f['pos']) . '"' : '') . '>' . (($f['znak'] ?? '') !== '' ? '<span class="znak sivy">' . self::e($f['znak']) . '</span>' : '') . '</a></li>';
        return $h . '</ul><p class="pomocka">' . self::e($pomoc) . '</p>';
    }

    /** Jedna fotka z telefónu alebo počítača (leták, obrázok na karte, fotka výrobku, veľká fotka hore). $pole: meno poľa
     *  (aj pole[kľúč]); $miesto: kľúč miesta (Miesto). $o: 'nadpis' (názov poľa), 'vybrat' (text tlačidla), 'pomoc' (veta
     *  pod poľom), 'povinne', 'fotky' (uložená fotka miesta ako v Ui::fotky: ťuknutie otvorí hárok fotky), 'aj_pdf' (meno
     *  poľa PDF v tom istom formulári: s JS toto pole prijme aj PDF a odovzdá ho tam – leták ako fotka alebo PDF). S JS
     *  sa fotka zmenší, nahrá hneď a formulár pošle len jej značku; bez JS ju pošle formulár sám. */
    public static function fotka(string $pole, string $miesto, array $o = []): string
    {
        $caka = self::cakajuceFotky($pole, $miesto, false);
        return '<div class="nahrat" data-nahrat="jedna" data-miesto="' . self::e($miesto) . '" data-pole="' . self::e($pole) . '" data-znacka="' . self::e(self::menoZnacky($pole, false)) . '"'
            . (($o['aj_pdf'] ?? '') !== '' ? ' data-aj-pdf="' . self::e($o['aj_pdf']) . '"' : '') . '>'
            . (!empty($o['fotky']) ? self::mriezka($miesto, $o['fotky'], false, 'Ťuknite na fotku: vymeniť, popis, čo musí byť vidieť, odstrániť.') : '')
            . '<label class="pole subor pridat-fotky"><span>' . self::e($o['nadpis'] ?? 'Fotka') . '</span><span class="tl druhe siroke">' . self::e($o['vybrat'] ?? 'Vybrať fotku') . '</span>'
            . '<input type="file" name="' . self::e($pole) . '" accept="' . self::PRIJMA_FOTKY . '" data-fotka' . (!empty($o['povinne']) && $caka === '' ? ' required' : '') . '>'
            . (($o['pomoc'] ?? '') !== '' ? '<small>' . self::e($o['pomoc']) . '</small>' : '') . '</label>'
            . '<ul class="fotky-mriezka nove" aria-live="polite">' . $caka . '</ul>' . self::vetaOstali($caka) . '</div>';
    }

    /** Fotky: „+ Pridať fotky“ (viac naraz) a mriežka náhľadov (ťuknutie otvorí hárok fotky). $o: 'fotky' => [['id',
     *  'src', 'popis', 'pos', 'znak' (napr. skrytá)], …] (len miesto so zoznamom), 'cele' (náhľad ukáže celý obrázok:
     *  logá a letáky), 'pridat' (text tlačidla), 'pomoc', 'povinne'. Bez JS pošle fotky formulár sám (najviac 3 naraz). */
    public static function fotky(string $pole, string $miesto, array $o = []): string
    {
        $fotky = $o['fotky'] ?? null;
        $caka = self::cakajuceFotky($pole, $miesto, true);
        $h = '<div class="nahrat" data-nahrat="viac" data-miesto="' . self::e($miesto) . '" data-pole="' . self::e($pole) . '" data-znacka="' . self::e(self::menoZnacky($pole, true)) . '">'
            . '<label class="pole subor pridat-fotky"><span class="bez-fronty">Pridať fotky</span><span class="tl druhe siroke">' . self::e($o['pridat'] ?? '+ Pridať fotky') . '</span>'
            . '<input type="file" name="' . self::e($pole) . '[]" multiple accept="' . self::PRIJMA_FOTKY . '" data-fotka' . (!empty($o['povinne']) && $caka === '' ? ' required' : '') . '>'
            . (($o['pomoc'] ?? '') !== '' ? '<small>' . self::e($o['pomoc']) . '</small> ' : '') . '<small class="bez-fronty">' . self::VETA_BEZ_FRONTY . '</small></label>'
            . '<ul class="fotky-mriezka nove" aria-live="polite">' . $caka . '</ul>' . self::vetaOstali($caka);
        if ($fotky) $h .= self::mriezka($miesto, $fotky, !empty($o['cele']), 'Ťuknite na fotku: vymeniť, popis, poradie, odstrániť.');
        return $h . '</div>';
    }

    /** Súbory PDF: riadky už uložených súborov ($o['riadky'], hotové HTML od obrazovky: text odkazu, odstrániť…) a pole
     *  na nový súbor. $o: 'nadpis', 'pomoc', 'povinne'. PDF, ktoré ostalo vybrané po neuloženom formulári, sa neposiela
     *  znova (značka nahrávky v zaškrtnutom políčku; nový súbor má prednosť). */
    public static function subory(string $pole, string $miesto, array $o = []): string
    {
        $caka = '';
        foreach (Nahravky::cakajuce('pdf', $miesto, $pole) as [$t, $v])
            $caka = '<label class="prepinac vybrane-pdf"><input type="checkbox" name="' . self::e($pole) . '_t" value="' . self::e($t) . '" checked> <span>Použiť PDF, ktoré ostalo vybrané ('
                  . self::e(self::pocet((int)($v['strany'] ?? 1), '%d strana', '%d strany', '%d strán')) . '). Netreba ho vyberať znova.</span></label>';
        $h = '<div class="subory" data-miesto="' . self::e($miesto) . '">';
        if (!empty($o['riadky'])) $h .= '<div class="pdf-zoznam">' . implode('', $o['riadky']) . '</div>';
        return $h . $caka . '<label class="pole subor"><span>' . self::e($o['nadpis'] ?? 'Pridať PDF') . '</span><input type="file" name="' . self::e($pole) . '" accept="application/pdf,.pdf"' . (!empty($o['povinne']) && $caka === '' ? ' required' : '') . '>'
            . '<small>' . self::e(trim(($o['pomoc'] ?? '') . ' ' . self::maxPdf())) . '</small></label></div>';
    }

    /** Tlačidlá na konci úpravy: „Pozrieť a zverejniť“ uloží do rozpracovanej zmeny a otvorí náhľad, „Uložiť a zmeniť ešte
     *  niečo“ uloží a vráti tam, odkiaľ sa úprava otvorila (pole po: nahlad alebo spat; obsah.php uloz_a_nahlad). */
    public static function ulozit(bool $lepkave = true, string $form = ''): string
    {
        $f = $form !== '' ? ' form="' . self::e($form) . '"' : '';   // tlačidlá mimo formulára (lišta na konci obrazovky) patria k formuláru s týmto id
        return '<div class="' . ($lepkave ? 'dole par' : 'ulozit par') . '"><button class="tl hlavne" type="submit" name="po" value="nahlad"' . $f . '>Pozrieť a zverejniť</button>'
             . '<button class="tl druhe" type="submit" name="po" value="spat"' . $f . '>Uložiť a zmeniť ešte niečo</button></div>';
    }

    // ---------- spoločné časti obrazoviek: cenník a text ----------
    const VETA_CENA = 'Cenu napíšte napríklad 4,42 €/vrece, od 10,45 €/m², 9,22 – 12,36 €/m² alebo 20 %.';

    /** Cenník: riadky Výrobok a Cena (pri cenníku na stránke novinky aj Text pod názvom) a „+ Ďalší riadok“. Rovnaký
     *  pri tabuľke cien akcie aj pri cenníku novinky; mená polí a tvar údajov určuje volajúci (údaje sa nemenia).
     *  $id: id zoznamu riadkov (jedinečné na obrazovke); $predpona: začiatok mien polí (ceny[0][r] alebo r) – pole je
     *  predpona[kľúč][meno]; $riadky: [['k' => kľúč, 'nazov', 'pozn', 'cena', 'zmazat'], …] (uložené aj prázdne).
     *  $o: 'mena' => ['nazov' => …, 'pozn' => …, 'cena' => …] (mená polí; bez 'pozn' riadok text pod názvom nemá),
     *  'poradie' (poradie riadkov v poli poradie[]: cenník na stránke novinky), 'ovladanie' (↑ ↓ a Odstrániť, aj
     *  s poradím), 'max' => [názov, cena] (maxlength), 'form' (id formulára, ku ktorému polia patria), 'navyse' (kľúče
     *  prázdnych riadkov navyše: bez JS sú na obrazovke, aby sa dal pridať riadok; s JS ich skryje štýl a ukáže ich
     *  tlačidlo „+ Ďalší riadok“). Vzor ďalšieho nového riadka je v <template> (kľúč __N__ dostane v sprava.js číslo
     *  n1, n2, …). */
    public static function cennik(string $id, string $predpona, array $riadky, array $o = []): string
    {
        $mena = ($o['mena'] ?? []) + ['nazov' => 'nazov', 'cena' => 'cena'];
        $max = $o['max'] ?? [0, 0];
        $form = ($o['form'] ?? '') !== '' ? ' form="' . self::e($o['form']) . '"' : '';
        $ovl = !empty($o['ovladanie']);
        $navyse = array_map('strval', $o['navyse'] ?? []);
        $riadok = function (string $k, string $nazov, string $pozn, string $cena, bool $zmazat) use ($predpona, $mena, $max, $form, $o, $ovl, $navyse): string {
            $m = fn(string $pole) => self::e($predpona . '[' . $k . '][' . $pole . ']');
            $h = '<div class="cena-riadok' . (isset($mena['pozn']) ? ' s-pozn' : '') . ($ovl ? ' s-ovladanim' : '') . ($zmazat ? ' zmazany' : '') . (in_array($k, $navyse, true) ? ' navyse' : '') . '" data-riadok>'
               . ($ovl || !empty($o['poradie']) ? '<input type="hidden" name="poradie[]" value="' . self::e($k) . '"' . $form . '>' : '')
               . '<input name="' . $m($mena['nazov']) . '"' . $form . ' value="' . self::e($nazov) . '"' . ($max[0] ? ' maxlength="' . (int)$max[0] . '"' : '') . ' placeholder="Výrobok" aria-label="Výrobok">';
            if (isset($mena['pozn'])) $h .= '<input name="' . $m($mena['pozn']) . '"' . $form . ' value="' . self::e($pozn) . '" placeholder="Text pod názvom" aria-label="Text pod názvom, napríklad vrece 25 kg">';
            $h .= '<input name="' . $m($mena['cena']) . '"' . $form . ' value="' . self::e($cena) . '"' . ($max[1] ? ' maxlength="' . (int)$max[1] . '"' : '') . ' placeholder="' . (isset($mena['pozn']) ? 'Cena, napr. 11,20 €' : 'Cena, napr. 4,42 €/vrece') . '" aria-label="Cena" inputmode="text">';
            if ($ovl)
                $h .= '<div class="riadok-tl"><button type="button" class="tl maly" data-hore aria-label="Posunúť vyššie">↑</button><button type="button" class="tl maly" data-dole aria-label="Posunúť nižšie">↓</button>'
                    . '<label class="prepinac maly"><input type="checkbox" name="' . $m('zmazat') . '"' . $form . ' value="1" data-zmazat' . ($zmazat ? ' checked' : '') . '> <span>Odstrániť</span></label></div>';
            return $h . '</div>';
        };
        $h = ''; $dalsi = 1;
        foreach ($riadky as $r) {
            $k = (string)$r['k'];
            if (preg_match('/^n(\d+)$/', $k, $mm)) $dalsi = max($dalsi, (int)$mm[1] + 1);
            $h .= $riadok($k, (string)($r['nazov'] ?? ''), (string)($r['pozn'] ?? ''), (string)($r['cena'] ?? ''), !empty($r['zmazat']));
        }
        return '<div class="riadky-bloku cennik" id="' . self::e($id) . '" data-dalsi="' . $dalsi . '"><template data-kluc="__N__">' . $riadok('__N__', '', '', '', false) . '</template>' . $h . '</div>'
             . '<button type="button" class="tl maly pridaj len-js" data-pridaj="' . self::e($id) . '">+ Ďalší riadok</button>';
    }

    /** Text: pole na dlhší text. $o: 'nadpis', 'riadky' (výška poľa), 'pomoc', 'tucne' (pole má tlačidlo B: označené slová
     *  budú na webe tučné – len tam, kde web tučné písmo ukáže), 'max' (počítadlo znakov), 'form', 'povinne',
     *  'placeholder', 'id'. Bez JS tlačidlo B nie je a veta povie, ako sa tučné písmo zapíše. */
    public static function text(string $meno, string $hodnota, array $o = []): string
    {
        $id = (string)($o['id'] ?? 't-' . preg_replace('/[^a-z0-9]+/i', '-', $meno));
        $tucne = !empty($o['tucne']);
        return '<div class="pole text-pole"><label for="' . self::e($id) . '"><span>' . self::e($o['nadpis'] ?? 'Text') . '</span></label>'
            . ($tucne ? '<div class="text-nastroje len-js"><button type="button" class="tl maly" data-tucne="' . self::e($id) . '" aria-label="Tučné písmo"><b>B</b></button><small>Označte slová a ťuknite na B: na webe budú tučné.</small></div>' : '')
            . '<textarea id="' . self::e($id) . '" name="' . self::e($meno) . '" rows="' . (int)($o['riadky'] ?? 6) . '"' . (($o['form'] ?? '') !== '' ? ' form="' . self::e($o['form']) . '"' : '')
            . (!empty($o['povinne']) ? ' required' : '') . (!empty($o['max']) ? ' data-pocitadlo data-max="' . (int)$o['max'] . '"' : '')
            . (($o['placeholder'] ?? '') !== '' ? ' placeholder="' . self::e($o['placeholder']) . '"' : '') . '>' . self::e($hodnota) . '</textarea>'
            . (($o['pomoc'] ?? '') !== '' ? '<small>' . self::e($o['pomoc']) . '</small>' : '')
            . ($tucne ? '<small class="bez-js">Tučné písmo: dajte slová medzi dve hviezdičky z každej strany.</small>' : '') . '</div>';
    }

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
