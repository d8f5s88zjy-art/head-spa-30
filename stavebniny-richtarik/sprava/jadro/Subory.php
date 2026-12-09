<?php
// Nahrávanie fotiek a PDF. Meno súboru vždy vyrobí server (img/s/<rok>/<mesiac>/<slug>-<8 hex>-<šírka>.webp,
// pdf/s/<rok>/<mesiac>/<slug>-<8 hex>.pdf), nič sa neprepisuje ani nemaže (cache na rok). Fotka sa vždy prekóduje cez GD
// (zmizne EXIF aj GPS), šírky sady nikdy väčšie ako originál. SVG, GIF, HEIC, TIFF ani nič iné sa neprijme.
// Každé miesto na webe má svoj účel fotky (UCELY: šírky, výrezy okolo najdôležitejšieho miesta fotky, najmenšia rozumná
// veľkosť – pod ňou len upozornenie, nie odmietnutie). fotkaUcel() vráti jeden tvar pre všetky miesta; do údajov ho
// prevedú naGaleriu(), naLetak(), naKartu() a Bloky::fotkaBloku() v tvaroch, aké tam boli doteraz.
// PDF: do 25 MB, bez programov (JavaScript, spúšťanie súborov, formuláre XFA a odosielanie údajov) – pdfSProgramom().
defined('SPRAVA') || exit;

final class Subory
{
    const FOTKA_MAX = 15 << 20, PDF_MAX = 25 << 20;
    const MAX_STRANA = 12000, MAX_PIXELOV = 40000000;
    /** Čo má majiteľ urobiť s fotkou z iPhonu vo formáte HEIC (tú istú vetu ukáže aj sprava.js ešte pred odoslaním). */
    const VETA_HEIC = 'Toto je fotka z iPhonu vo formáte HEIC a tento prehliadač ju nevie pripraviť. Pošlite si ju z iPhonu e-mailom – príde ako JPEG – a nahrajte tú. Alebo ju nahrajte v správe priamo z iPhonu.';
    /** Len pre testy: false vypne rozšírenie exif, aby sa dala vyskúšať cesta servera, ktorý ho nemá. */
    public static bool $exif = true;

    /** Najväčšia fotka a PDF, aké správa prijme (vlastný limit, najviac však toľko, koľko dovolí hosting). PDF sa posiela
     *  tak, ako je: s rezervou 100 kB na ostatné polia formulára, ako ju ráta sprava.js, inak by nápoveď pri poli sľubovala
     *  viac, než prehliadač odošle. */
    public static function maxFotka(): int { return min(self::FOTKA_MAX, Prostredie::limitNahravania()); }
    public static function maxPdf(): int { return min(self::PDF_MAX, Prostredie::limitNahravania(), Prostredie::limitPoziadavky() - 100000); }

    private static function chybaNahratia(array $f): ?string
    {
        $e = $f['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($e === UPLOAD_ERR_INI_SIZE || $e === UPLOAD_ERR_FORM_SIZE) return 'Súbor je príliš veľký pre tento hosting (najviac ' . round(Prostredie::limitNahravania() / 1048576) . ' MB).';
        if ($e === UPLOAD_ERR_NO_FILE) return 'Nevybrali ste súbor.';
        if ($e !== UPLOAD_ERR_OK) return 'Súbor sa nepodarilo nahrať. Skúste to znova.';
        if (!is_uploaded_file($f['tmp_name'] ?? '') && !(defined('SPRAVA_TEST') && is_file($f['tmp_name'] ?? ''))) return 'Súbor sa nepodarilo nahrať.';
        return null;
    }

    private static function cielovyPriecinok(string $druh): array
    {
        $rel = $druh . '/s/' . date('Y') . '/' . date('m');
        $abs = Nastavenie::w($rel);
        if (!is_dir($abs) && !@mkdir($abs, 0755, true) && !is_dir($abs)) throw new RuntimeException('Priečinok na súbory sa nedá vytvoriť.');
        return [$rel, $abs];
    }

    /** Nahrávky od času $od, na ktoré neodkazujú živé údaje, koncept ani údaje žiadnej zálohy, sa zmažú z webu (po zahodení
     *  rozpracovanej zmeny). Fotku alebo PDF, ktoré už boli zverejnené a potom odstránené, drží História: vrátenie staršej
     *  zmeny ich potrebuje, preto ostávajú. */
    public static function upratNepouzite(int $od): int
    {
        $zive = json_encode(Zmena::zive(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $k = Zmena::koncept();
        $kon = $k ? json_encode($k['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
        // fotky a PDF, ktoré majiteľ práve vybral a formulár ešte neuložil (platné nahrávky, Nahravky), sa nemažú
        $caka = json_encode(Nahravky::platne(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $kandidati = [];   // základ mena (fotka: všetky šírky, AVIF a výrezy spolu) → súbory
        foreach (Ulozisko::citajJson(Nastavenie::d('subory.json'), []) as $z) {
            if (($z['cas'] ?? 0) < $od) continue;
            foreach ($z['subory'] ?? [] as $f) {
                if (!preg_match('#^(img|pdf)/s/\d{4}/\d{2}/[a-z0-9-]+\.(webp|avif|pdf)$#', $f)) continue;
                $zaklad = self::zakladMena($f);
                if (str_contains($zive, $zaklad) || str_contains($kon, $zaklad) || str_contains($caka, $zaklad)) continue;
                $kandidati[$zaklad][] = $f;
            }
        }
        // údaje uložené v zálohách (stav webu pred každou zverejnenou zmenou)
        if ($kandidati) foreach (glob(Nastavenie::d('zalohy/*/subory/d_data__*.json')) ?: [] as $zf) {
            $t = (string)@file_get_contents($zf);
            foreach (array_keys($kandidati) as $zaklad) if (str_contains($t, $zaklad) || str_contains($t, str_replace('/', '\\/', $zaklad))) unset($kandidati[$zaklad]);
            if (!$kandidati) break;
        }
        $n = 0;
        foreach ($kandidati as $zaklad => $subory) {
            foreach (glob(Nastavenie::w($zaklad) . '*') ?: [] as $x) if (preg_match('#\.(webp|avif|pdf)$#', $x) && @unlink($x)) $n++;
            foreach ($subory as $f) if (is_file(Nastavenie::w($f)) && @unlink(Nastavenie::w($f))) $n++;
        }
        return $n;
    }

    /** Základ mena nahratého súboru: fotka po 8 znakov náhodnej časti (všetky šírky, AVIF a výrezy jednej fotky majú
     *  rovnaký), staršia fotka bez nej po šírku, PDF celé meno. */
    public static function zakladMena(string $f): string
    {
        if (preg_match('#^(.*-[0-9a-f]{8})(?:-[a-z0-9-]+)?\.(?:webp|avif)$#', $f, $m)) return $m[1];
        return preg_replace('/-\d+\.(webp|avif)$/', '', $f);
    }

    private static function zaznamenaj(array $z): void
    {
        Ulozisko::upravJson(Nastavenie::d('subory.json'), function ($d) use ($z) { $d[] = $z + ['cas' => time(), 'kto' => Pristup::ucet()]; return $d; }, []);
    }

    /** Otvorí nahratú fotku: kontroly (typ, veľkosť, pamäť), otočenie podľa EXIF, priehľadnosť na bielu. Vráti obrázok
     *  GD alebo vetu s chybou. */
    private static function otvor(array $f)
    {
        if ($e = self::chybaNahratia($f)) return $e;
        if (!Prostredie::webp()) return 'Tento hosting nevie upravovať fotky (chýba GD s WebP). Nahrajte leták ako PDF.';
        if (filesize($f['tmp_name']) > self::FOTKA_MAX) return 'Fotka je väčšia ako 15 MB.';
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $typ = ['image/jpeg' => IMAGETYPE_JPEG, 'image/png' => IMAGETYPE_PNG, 'image/webp' => IMAGETYPE_WEBP][$mime] ?? null;
        if ($typ === null && (str_starts_with((string)$mime, 'image/hei') || self::jeHeic($f['tmp_name']))) return self::VETA_HEIC;
        if ($typ === null) return 'Toto nie je fotka vo formáte JPEG, PNG alebo WebP. Uložte ju ako JPEG a nahrajte znova.';
        $info = @getimagesize($f['tmp_name']);
        if (!$info || $info[2] !== $typ) return 'Fotka je poškodená.';
        [$w, $h] = $info;
        if ($w < 200 || $h < 200) return 'Fotka je príliš malá (aspoň 200 × 200 bodov).';
        if ($w > self::MAX_STRANA || $h > self::MAX_STRANA || $w * $h > self::MAX_PIXELOV) return 'Fotka má príliš veľa bodov. Odfoťte ju v bežnom rozlíšení.';
        $pamat = self::pamat();
        if ($pamat > 0 && $w * $h * 5 * 2 > $pamat - memory_get_usage()) return 'Fotka je pre tento hosting príliš veľká. Zmenšite ju a skúste znova.';
        $im = $typ === IMAGETYPE_JPEG ? @imagecreatefromjpeg($f['tmp_name']) : ($typ === IMAGETYPE_PNG ? @imagecreatefrompng($f['tmp_name']) : @imagecreatefromwebp($f['tmp_name']));
        if (!$im) return 'Fotku sa nepodarilo otvoriť.';
        if ($typ === IMAGETYPE_JPEG) {
            // otočenie zapísané v EXIF: rozšírením exif, a kde ho server nemá (PHP pre Windows ho má predvolene vypnuté),
            // vlastným čítaním značky – inak by fotka z mobilu odfotená na výšku ostala na webe na boku
            $o = self::$exif && function_exists('exif_read_data') ? (int)((@exif_read_data($f['tmp_name']))['Orientation'] ?? 0) : self::orientacia($f['tmp_name']);
            $otoc = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($otoc) { $r = imagerotate($im, $otoc, 0); imagedestroy($im); $im = $r; }
        }
        if ($typ !== IMAGETYPE_JPEG) {
            $w = imagesx($im); $h = imagesy($im);   // priehľadnosť (PNG aj WebP) na bielu, rovnako ako ju pred odoslaním vybieli sprava.js
            $b = imagecreatetruecolor($w, $h); imagefill($b, 0, 0, imagecolorallocate($b, 255, 255, 255)); imagecopy($b, $im, 0, 0, 0, 0, $w, $h); imagedestroy($im); $im = $b;
        }
        return $im;
    }

    /** Fotka → ['src','w','h','velka','sirky'=>[[w, cesta]], 'avif'=>[[w, cesta]]] alebo veta s chybou. Starší tvar
     *  (šírky podľa volajúceho); nové miesta používajú fotkaUcel(). */
    public static function fotka(array $f, string $nazov, array $sirky = [600, 1200], bool $karta = false)
    {
        $im = self::otvor($f);
        if (is_string($im)) return $im;
        $w = imagesx($im); $h = imagesy($im);
        $ciele = array_values(array_filter($sirky, fn($s) => $s <= $w)) ?: [$w];
        [$rel, $abs] = self::cielovyPriecinok('img');
        $zaklad = Kontrola::slug($nazov, 40) . '-' . bin2hex(random_bytes(4));
        $avif = Prostredie::avif();
        $von = ['sirky' => [], 'avif' => []];
        try {
            foreach ($ciele as $s) {
                $vh = (int)round($h * $s / $w);
                $m = $s === $w ? $im : imagescale($im, $s, $vh, IMG_BICUBIC);
                $meno = "$zaklad-$s";
                ob_start(); imagewebp($m, null, 80); $b = ob_get_clean();
                Ulozisko::zapis("$abs/$meno.webp", $b);
                $von['sirky'][] = [$s, "$rel/$meno.webp"];
                if ($avif) { ob_start(); imageavif($m, null, 55); $b = ob_get_clean(); if (strlen($b) > 20) { Ulozisko::zapis("$abs/$meno.avif", $b); $von['avif'][] = [$s, "$rel/$meno.avif"]; } }
                if ($m !== $im) imagedestroy($m);
                $von['w'] = $s; $von['h'] = $vh;
            }
            // výrez na výšku (pomer letáku A4) pre kartu akcie, ak je fotka na šírku alebo štvorcová (D8)
            if ($karta && $w > $h * 0.9) {
                $cw = (int)round($h / M_SQRT2); $kw = min(600, $cw); $kh = (int)round($kw * M_SQRT2);
                $k = imagecreatetruecolor($kw, $kh);
                imagecopyresampled($k, $im, 0, 0, (int)(($w - $cw) / 2), 0, $kw, $kh, $cw, $h);
                ob_start(); imagewebp($k, null, 80); $b = ob_get_clean(); imagedestroy($k);
                Ulozisko::zapis("$abs/$zaklad-karta.webp", $b);
                $von['karta'] = ['src' => "$rel/$zaklad-karta.webp", 'w' => $kw, 'h' => $kh];
            }
        } finally { imagedestroy($im); }
        $najv = end($von['sirky'])[1];
        $von['src'] = $najv; $von['velka'] = $najv;
        if (!$von['avif']) unset($von['avif']);
        self::zaznamenaj(['druh' => 'fotka', 'subory' => array_merge(array_column($von['sirky'], 1), array_column($von['avif'] ?? [], 1), isset($von['karta']) ? [$von['karta']['src']] : [])]);
        return $von;
    }

    // ---------- účely fotiek ----------
    /** Účel fotky = miesto na webe: 'nazov' (ako ho volá majiteľ, 4. pád), 'sirky' (súbory WebP a AVIF do srcset), 'velka'
     *  (navyše najväčší súbor na zväčšenie, len WebP), 'pomer' (celá sada sa oreže na tento pomer strán okolo
     *  najdôležitejšieho miesta), 'vyrezy' (ďalšie súbory: 'w' a 'h' = presný rozmer; 'pomer' a 'sirky' = pomer strán vo
     *  viacerých šírkach; len 'sirky' = menšia celá fotka; 'a4' = karta na výšku, len z fotky na šírku), 'min' (užšia
     *  fotka dostane upozornenie, neodmietne sa), 'jas' (fotka pod bielym nadpisom nesmie byť v jeho časti svetlá). */
    const UCELY = [
        'clanok'        => ['nazov' => 'fotku v texte stránky', 'sirky' => [600, 1200], 'min' => 600],
        'galeria'       => ['nazov' => 'fotku v galérii', 'sirky' => [480, 720], 'velka' => 1290, 'min' => 720],
        'hlavicka'      => ['nazov' => 'veľkú fotku hore', 'sirky' => [600, 1200, 2400], 'min' => 1200, 'vyrezy' => ['tel' => ['w' => 720, 'h' => 468]]],
        'karta'         => ['nazov' => 'malú kartu v zozname', 'sirky' => [300, 600], 'min' => 300],
        'karta-novinka' => ['nazov' => 'malú kartu v zozname', 'sirky' => [320, 640], 'pomer' => [4, 3], 'min' => 640],
        'letak'         => ['nazov' => 'leták', 'sirky' => [600, 1200], 'min' => 600, 'vyrezy' => ['karta' => ['a4' => 600]]],
        'grafika'       => ['nazov' => 'obrázok s grafikou', 'sirky' => [480, 720, 960], 'velka' => 1920, 'min' => 480, 'vyrezy' => ['mini' => ['sirky' => [208, 312]]]],
        'ikona'         => ['nazov' => 'malý obrázok', 'sirky' => [240, 480], 'min' => 240],
        'logo'          => ['nazov' => 'logo', 'sirky' => [160, 320], 'min' => 160],
        'vyrobok'       => ['nazov' => 'fotku výrobku', 'sirky' => [400, 800], 'min' => 400],
        'pas'           => ['nazov' => 'široký pás s fotkou', 'sirky' => [720, 960, 1290, 1720], 'min' => 1290],
        'uvod'          => ['nazov' => 'veľkú fotku na úvode', 'sirky' => [1280, 1920], 'pomer' => [3, 2], 'min' => 1280,
                            'vyrezy' => ['tel' => ['pomer' => [15, 32], 'sirky' => [480, 750]]], 'jas' => ['zona' => [0.0, 0.25, 0.6, 1.0], 'najviac' => 150]],
    ];
    const VETA_SVETLA = 'Na tejto fotke by nebolo vidieť biely nadpis. Vyberte tmavšiu fotku.';

    /** Najdôležitejšie miesto fotky „50% 40%“ (vodorovne, zvislo; ako pos vo fotkách galérie) → [x, y] od 0 do 1.
     *  Prázdne alebo neplatné = stred. */
    public static function pos($pos): array
    {
        if (is_string($pos) && preg_match('/^(\d{1,3})% (\d{1,3})%$/', $pos, $m) && $m[1] <= 100 && $m[2] <= 100) return [$m[1] / 100, $m[2] / 100];
        return [0.5, 0.5];
    }

    /** Je $pos platný zápis najdôležitejšieho miesta („50% 40%“)? */
    public static function posPlati($pos): bool
    {
        return is_string($pos) && preg_match('/^(\d{1,3})% (\d{1,3})%$/', $pos, $m) && $m[1] <= 100 && $m[2] <= 100;
    }

    /** Text pos z čísel 0 až 100 (formulár: dve výberové polia alebo ťuknutie na fotku); neplatné = null. */
    public static function posText($x, $y): ?string
    {
        if (!is_scalar($x) || !is_scalar($y) || !preg_match('/^\d{1,3}$/', (string)$x) || !preg_match('/^\d{1,3}$/', (string)$y) || $x > 100 || $y > 100) return null;
        return (int)$x . '% ' . (int)$y . '%';
    }

    /** Výrez s pomerom strán $pomer (šírka / výška) z obrázka $w × $h okolo miesta $pos: čo najväčší a celý vnútri
     *  obrázka (pri kraji sa posunie dnu). Vráti [x, y, šírka, výška] v bodoch pôvodného obrázka. */
    public static function vyrez(int $w, int $h, float $pomer, $pos = ''): array
    {
        [$px, $py] = self::pos($pos);
        $cw = $w; $ch = (int)round($w / $pomer);
        if ($ch > $h) { $ch = $h; $cw = (int)round($h * $pomer); }
        $cw = max(1, min($w, $cw)); $ch = max(1, min($h, $ch));
        $x = (int)round($px * $w - $cw / 2); $y = (int)round($py * $h - $ch / 2);
        return [max(0, min($w - $cw, $x)), max(0, min($h - $ch, $y)), $cw, $ch];
    }

    /** Priemerný jas (0 čierna až 255 biela) časti obrázka [x0, y0, x1, y1] (podiely šírky a výšky). */
    public static function jas($im, array $zona = [0, 0, 1, 1]): float
    {
        $w = imagesx($im); $h = imagesy($im);
        $m = imagecreatetruecolor(32, 32);
        $x0 = (int)round($zona[0] * $w); $y0 = (int)round($zona[1] * $h);
        imagecopyresampled($m, $im, 0, 0, $x0, $y0, 32, 32, max(1, (int)round($zona[2] * $w) - $x0), max(1, (int)round($zona[3] * $h) - $y0));
        $s = 0;
        for ($y = 0; $y < 32; $y++) for ($x = 0; $x < 32; $x++) { $c = imagecolorat($m, $x, $y); $s += 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255); }
        imagedestroy($m);
        return $s / 1024;
    }

    /** Nahratá fotka pre miesto s účelom $ucel. Vráti
     *  ['zdroj' => 'sprava', 'ucel', 'id' (8 znakov), 'src', 'velka', 'webp' => [[šírka, cesta]…], 'avif' (ak ho server
     *  vie), 'w', 'h' (rozmer src), 'pos', 'popis' => '', 'vyrezy' => [meno => ['src', 'w', 'h', 'sirky'?]] (ak účel
     *  výrezy má), 'varovanie' (len keď je fotka menšia, než účel potrebuje; do údajov nepatrí)] alebo vetu s chybou. */
    public static function fotkaUcel(array $f, string $nazov, string $ucel, string $pos = '')
    {
        if (!isset(self::UCELY[$ucel])) return 'Na toto miesto sa fotka nahrať nedá.';
        $im = self::otvor($f);
        if (is_string($im)) return $im;
        try { return self::vyrob($im, $nazov, $ucel, $pos, false); } finally { imagedestroy($im); }
    }

    /** Sada pre účel $ucel zo súboru, ktorý už na webe je (napr. veľká fotka galérie 1290 px ako veľká fotka hore, alebo
     *  nové výrezy po zmene najdôležitejšieho miesta). $lenVyrezy: vyrobia sa len výrezy (kľúč 'vyrezy'), šírky ostanú
     *  pôvodné súbory. Cesta musí byť obrázok webu (Bloky::CESTA); nikdy z formulára. Vráti to isté ako fotkaUcel(). */
    public static function variantZoSuboru(string $rel, string $ucel, string $pos = '', string $nazov = '', bool $lenVyrezy = false)
    {
        if (!isset(self::UCELY[$ucel])) return 'Na toto miesto sa fotka použiť nedá.';
        if (!preg_match(Bloky::CESTA, $rel) || str_contains($rel, '..') || !preg_match('/\.(webp|png|jpg)$/', $rel) || !is_file(Nastavenie::w($rel))) return 'Fotka na webe chýba.';
        if (!Prostredie::webp()) return 'Tento hosting nevie upravovať fotky (chýba GD s WebP).';
        $abs = Nastavenie::w($rel);
        $info = @getimagesize($abs);
        if (!$info || $info[0] > self::MAX_STRANA || $info[1] > self::MAX_STRANA || $info[0] * $info[1] > self::MAX_PIXELOV) return 'Fotku sa nepodarilo otvoriť.';
        $pamat = self::pamat();
        if ($pamat > 0 && $info[0] * $info[1] * 5 * 2 > $pamat - memory_get_usage()) return 'Fotka je pre tento hosting príliš veľká.';
        $im = $info[2] === IMAGETYPE_WEBP ? @imagecreatefromwebp($abs) : ($info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($abs) : ($info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($abs) : false));
        if (!$im) return 'Fotku sa nepodarilo otvoriť.';
        if ($info[2] !== IMAGETYPE_JPEG) {
            $w = imagesx($im); $h = imagesy($im);
            $b = imagecreatetruecolor($w, $h); imagefill($b, 0, 0, imagecolorallocate($b, 255, 255, 255)); imagecopy($b, $im, 0, 0, 0, 0, $w, $h); imagedestroy($im); $im = $b;
        }
        if ($nazov === '') $nazov = preg_replace('/-[0-9a-f]{8}$/', '', preg_replace('/(-\d+)?\.[a-z]+$/', '', basename($rel)));
        try { return self::vyrob($im, $nazov, $ucel, $pos, $lenVyrezy); } finally { imagedestroy($im); }
    }

    /** Zapíše obrázok ako WebP (q80) a, ak $avif, aj AVIF (q55). Vráti [cesta WebP, cesta AVIF alebo null]. */
    private static function zapis($m, string $abs, string $rel, string $meno, bool $avif): array
    {
        ob_start(); imagewebp($m, null, 80); $b = ob_get_clean();
        Ulozisko::zapis("$abs/$meno.webp", $b);
        $a = null;
        if ($avif) { ob_start(); imageavif($m, null, 55); $b = ob_get_clean(); if (strlen($b) > 20) { Ulozisko::zapis("$abs/$meno.avif", $b); $a = "$rel/$meno.avif"; } }
        return ["$rel/$meno.webp", $a];
    }

    /** Kus obrázka [x, y, šírka, výška] zmenšený na šírku $s (nikdy nezväčšený). */
    private static function kus($im, array $v, int $s)
    {
        [$x, $y, $cw, $ch] = $v;
        $s = max(1, min($s, $cw)); $vh = max(1, (int)round($ch * $s / $cw));
        $m = imagecreatetruecolor($s, $vh);
        imagecopyresampled($m, $im, 0, 0, $x, $y, $s, $vh, $cw, $ch);
        return $m;
    }

    private static function vyrob($im, string $nazov, string $ucel, string $pos, bool $lenVyrezy): array|string
    {
        $U = self::UCELY[$ucel];
        $w = imagesx($im); $h = imagesy($im);
        if (!self::posPlati($pos)) $pos = '';
        // celá sada: celá fotka, alebo výrez v pomere účelu okolo najdôležitejšieho miesta
        $cela = isset($U['pomer']) ? self::vyrez($w, $h, $U['pomer'][0] / $U['pomer'][1], $pos) : [0, 0, $w, $h];
        if (isset($U['jas'])) {
            $z = $U['jas']['zona'];
            $j = self::jas($im, [($cela[0] + $z[0] * $cela[2]) / $w, ($cela[1] + $z[1] * $cela[3]) / $h, ($cela[0] + $z[2] * $cela[2]) / $w, ($cela[1] + $z[3] * $cela[3]) / $h]);
            if ($j > $U['jas']['najviac']) return self::VETA_SVETLA;
        }
        [$rel, $abs] = self::cielovyPriecinok('img');
        $id = bin2hex(random_bytes(4));
        $zaklad = Kontrola::slug($nazov, 40) . '-' . $id;
        $avif = Prostredie::avif();
        $subory = [];
        $von = ['zdroj' => 'sprava', 'ucel' => $ucel, 'id' => $id, 'src' => '', 'velka' => '', 'webp' => [], 'avif' => [], 'w' => 0, 'h' => 0, 'pos' => $pos, 'popis' => ''];
        $sada = function (array $v, array $sirky, string $pripona, bool $ajAvif) use ($im, $abs, $rel, $zaklad, $avif, &$subory): array {
            $ciele = array_values(array_unique(array_filter($sirky, fn($s) => $s <= $v[2]))) ?: [$v[2]];
            $webp = []; $av = []; $rozmer = [0, 0];
            foreach ($ciele as $s) {
                $m = self::kus($im, $v, $s);
                [$cw, $ca] = self::zapis($m, $abs, $rel, "$zaklad$pripona-$s", $avif && $ajAvif);
                $rozmer = [imagesx($m), imagesy($m)];
                imagedestroy($m);
                $webp[] = [$s, $cw]; $subory[] = $cw;
                if ($ca !== null) { $av[] = [$s, $ca]; $subory[] = $ca; }
            }
            return [$webp, $av, $rozmer];
        };
        if (!$lenVyrezy) {
            [$von['webp'], $von['avif'], [$von['w'], $von['h']]] = $sada($cela, $U['sirky'], '', true);
            $von['src'] = end($von['webp'])[1]; $von['velka'] = $von['src'];
            // veľký súbor na zväčšenie (len WebP): len keď je fotka širšia než najväčšia šírka sady
            if (isset($U['velka']) && $cela[2] > end($von['webp'])[0]) {
                [$vw] = $sada($cela, [$U['velka']], '', false);
                if ($vw[0][0] > end($von['webp'])[0]) { $von['webp'][] = $vw[0]; $von['velka'] = $vw[0][1]; }
            }
            if ($cela[2] < $U['min']) $von['varovanie'] = 'Fotka je menšia, než treba na ' . $U['nazov'] . '. Na počítači môže byť rozmazaná.';
        } else unset($von['src'], $von['velka'], $von['webp'], $von['avif'], $von['w'], $von['h']);
        foreach ($U['vyrezy'] ?? [] as $meno => $V) {
            if (isset($V['a4'])) {   // karta na výšku (pomer letáku A4) z fotky na šírku alebo štvorcovej; fotka na výšku ostáva celá
                if ($w <= $h * 0.9) continue;
                $v = self::vyrez($w, $h, 1 / M_SQRT2, $pos === '' ? '50% 0%' : $pos);
                $m = self::kus($im, $v, min($V['a4'], $v[2]));
                [$c] = self::zapis($m, $abs, $rel, "$zaklad-$meno", false);
                $von['vyrezy'][$meno] = ['src' => $c, 'w' => imagesx($m), 'h' => imagesy($m)]; $subory[] = $c;
                imagedestroy($m);
                continue;
            }
            if (isset($V['w'])) {   // presný rozmer (menšia fotka: ten istý pomer, menší súbor)
                $v = self::vyrez($w, $h, $V['w'] / $V['h'], $pos);
                [$vw, $va, $r] = $sada($v, [$V['w']], "-$meno", true);
            } else {
                $v = isset($V['pomer']) ? self::vyrez($w, $h, $V['pomer'][0] / $V['pomer'][1], $pos) : $cela;
                [$vw, $va, $r] = $sada($v, $V['sirky'], "-$meno", true);
            }
            $von['vyrezy'][$meno] = ['src' => end($vw)[1], 'w' => $r[0], 'h' => $r[1]] + (count($vw) > 1 ? ['sirky' => $vw] : []) + ($va ? ['avif' => $va] : []);
        }
        if (!$lenVyrezy && !$von['avif']) unset($von['avif']);
        self::zaznamenaj(['druh' => 'fotka', 'ucel' => $ucel, 'subory' => $subory]);
        return $von;
    }

    // ---------- tvary v údajoch (ako doteraz) ----------
    /** Fotka albumu galérie a fotka pod obsahom novinky (data/galeria.json, novinky[].fotky). */
    public static function naGaleriu(array $o, string $popis, string $predpona = 'foto'): array
    {
        return ['id' => $predpona . '-' . $o['id'], 'popis' => $popis, 'velka' => $o['velka'], 'src' => $o['src'], 'w' => $o['w'], 'h' => $o['h'], 'pos' => $o['pos'] ?? '',
                'webp' => $o['webp'], 'avif' => $o['avif'] ?? [], 'viditelna' => true, 'zdroj' => 'sprava'] + (!empty($o['vyrezy']) ? ['vyrezy' => $o['vyrezy']] : []);
    }

    /** Fotka letáku akcie (akcie[].letak): šírky v kľúči sirky. */
    public static function naLetak(array $o): array
    {
        return ['sirky' => $o['webp']] + (!empty($o['avif']) ? ['avif' => $o['avif']] : []) + ['w' => $o['w'], 'h' => $o['h'], 'src' => $o['src'], 'velka' => $o['velka']];
    }

    /** Obrázok na karte akcie (akcie[].nahlad) z celej fotky tovaru: src a rozmery najmenšej šírky, väčšia len v srcset. */
    public static function naKartu(array $o): array
    {
        [$s0, $src] = $o['webp'][0];
        return ['src' => $src, 'w' => $s0, 'h' => (int)round($o['h'] * $s0 / $o['w']), 'foto' => true] + (count($o['webp']) > 1 ? ['sirky' => $o['webp']] : []);
    }

    /** Veľká fotka hore akcie alebo novinky (akcie[].hlavicka, novinky[].hlavicka): celý tvar fotkaUcel (šírky, výrez
     *  pre telefón, najdôležitejšie miesto), aby sa výrez dal neskôr vyrobiť znova okolo iného miesta. */
    public static function naHlavicku(array $o, string $popis = ''): array
    {
        unset($o['varovanie']);
        return array_merge($o, ['zdroj' => 'sprava', 'ucel' => 'hlavicka', 'pos' => (string)($o['pos'] ?? ''), 'popis' => $popis]);
    }

    /** Vlastná fotka na malej karte novinky (novinky[].karta): výrez 4 : 3 v šírkach 320 a 640 px; src a rozmery má
     *  najväčšia, obe sú v srcset (sirky). vlastna = fotku nahral majiteľ na kartu (nie je to fotka z obsahu novinky). */
    public static function naKartuNovinky(array $o): array
    {
        return ['druh' => 'foto', 'src' => $o['src'], 'w' => $o['w'], 'h' => $o['h'], 'sirky' => $o['webp'], 'vlastna' => true];
    }

    /** Súbor HEIC alebo HEIF (fotka z iPhonu) podľa hlavičky – finfo ho na starších serveroch nepozná. */
    private static function jeHeic(string $subor): bool
    {
        $h = (string)@file_get_contents($subor, false, null, 0, 12);
        return substr($h, 4, 4) === 'ftyp' && in_array(substr($h, 8, 4), ['heic', 'heix', 'heim', 'heis', 'hevc', 'hevx', 'hevm', 'hevs', 'mif1', 'msf1'], true);
    }

    /** Otočenie fotky zapísané v EXIF (značka Orientation, 1 až 8; 0 = nie je). Krátke vlastné čítanie úseku APP1 súboru JPEG
     *  bez rozšírenia exif: hlavička TIFF (poradie bajtov II alebo MM), prvý zoznam značiek, značka 0x0112. */
    public static function orientacia(string $subor): int
    {
        $s = (string)@file_get_contents($subor, false, null, 0, 262144);   // úseky pred obrazovými dátami sú na začiatku súboru
        if (substr($s, 0, 2) !== "\xFF\xD8") return 0;
        for ($p = 2, $n = strlen($s); $p + 4 <= $n; ) {
            if ($s[$p] !== "\xFF") return 0;
            $m = ord($s[$p + 1]);
            if ($m === 0xFF) { $p++; continue; }                     // výplň pred značkou úseku
            if ($m === 0xDA || $m === 0xD9) return 0;                // obrazové dáta alebo koniec: EXIF v súbore nie je
            $d = (ord($s[$p + 2]) << 8) | ord($s[$p + 3]);           // dĺžka úseku vrátane svojich dvoch bajtov
            if ($d < 2) return 0;
            if ($m === 0xE1 && substr($s, $p + 4, 6) === "Exif\0\0") {
                $t = substr($s, $p + 10, $d - 8);
                $male = substr($t, 0, 2) === 'II';
                if (!$male && substr($t, 0, 2) !== 'MM') return 0;
                $c = fn(int $od, int $kolko): int => strlen($t) < $od + $kolko ? 0 : (int)unpack($kolko === 2 ? ($male ? 'v' : 'n') : ($male ? 'V' : 'N'), substr($t, $od, $kolko))[1];
                $ifd = $c(4, 4);
                for ($i = 0, $pocet = $c($ifd, 2); $i < $pocet; $i++) {
                    $z = $ifd + 2 + 12 * $i;
                    if ($c($z, 2) !== 0x0112) continue;
                    $o = $c($z + 2, 2) === 4 ? $c($z + 8, 4) : $c($z + 8, 2);   // typ 3 (SHORT), výnimočne 4 (LONG)
                    return $o >= 1 && $o <= 8 ? $o : 0;
                }
                return 0;
            }
            $p += 2 + $d;
        }
        return 0;
    }

    private static function pamat(): int
    {
        $v = trim((string)ini_get('memory_limit'));
        if ($v === '-1' || $v === '') return 0;
        $n = (int)$v;
        switch (strtolower(substr($v, -1))) { case 'g': $n *= 1024; case 'm': $n *= 1024; case 'k': $n *= 1024; }
        return $n;
    }

    /** Mená v PDF sa dajú písať aj cez #xx (/J#61vaScript = /JavaScript): pred kontrolou sa rozvinú. */
    public static function pdfMena(string $s): string
    {
        return preg_replace_callback('~/[^\s/<>\[\]()%{}]+~', fn($m) => preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn($h) => chr(hexdec($h[1])), $m[0]), $s) ?? $s;
    }

    /** Rozdelí PDF na text mimo tiel prúdov (slovníky objektov, tabuľky a päty – jediné miesta, kde môžu byť mená PDF)
     *  a na telá objektových prúdov (/ObjStm – v nich sú po rozbalení ďalšie slovníky). Telá ostatných prúdov (obrázky,
     *  písma, obsah strán) sa nečítajú: v binárnych dátach vznikne trojica bajtov „/JS“ náhodne, približne raz na 20 MB,
     *  a obyčajný leták s obrázkami by sa odmietol. Prúdy sa prechádzajú cez strpos a dĺžku /Length (lenivý regulárny výraz
     *  pri prúde nad 1 MB zlyhal na limite krokov a rozbalené prúdy sa potom nekontrolovali vôbec).
     *  Opatrne: telo sa preskočí, len keď je slovo stream hneď za slovníkom (>>), za ním koniec riadka a prúd má svoj
     *  endstream; „telo“, v ktorom je hlavička objektu („5 0 obj“) alebo ďalšie slovo stream (objekt či prúd schovaný
     *  v prúde), telom prúdu nie je a číta sa ako text.
     *  Objektový prúd, ktorého telo alebo hranica „čisto“ nevyzerá (slovo stream, hlavička objektu či endstream za
     *  stlačenými dátami, poznámka alebo form feed pred stream, znaky za stream), prehliadač PDF aj tak prečíta: jeho telo
     *  (od konca riadka za stream po priamu /Length, inak po najbližší endstream) sa preto pridá navyše, spolu najviac
     *  64 MB (inak null = podozrivé). Mená slovníka sa pri „čistom“ prúde berú od konca tela predošlého „čistého“ prúdu,
     *  teda aj spred slova stream schovaného v reťazci slovníka.
     *  Vráti [text s rozvinutými menami, [[telo, je označené ako /ObjStm, nemá /Filter, má /DecodeParms, mená slovníka], …]]. */
    private static function pdfCasti(string $s): array
    {
        $text = ''; $objektove = []; $pos = 0; $n = strlen($s);
        $koniec = -1;   // miesto najbližšieho slova endstream (hľadá sa znova, až keď ho čítanie prejde; false = ďalej už žiadne nie je)
        $koniec2 = -1; $navyse = 0;   // to isté pre telá „nečistých“ objektových prúdov a ich dĺžka spolu
        $okolie = '';   // mená zo slovníkov od konca tela posledného „čistého“ prúdu
        $kluce = '~/(?:ObjStm|First|Filter|DecodeParms|DP|Predictor|Columns|Colors|BitsPerComponent)(?![A-Za-z0-9])(?:\s+\d+)?~';
        $medzera = '(?:[\s\0]|%[^\r\n]{0,80}+[\r\n])';   // biely znak alebo poznámka do konca riadka
        while (($p = strpos($s, 'stream', $pos)) !== false) {
            $z = $p + 6;
            $z += substr($s, $z, 2) === "\r\n" ? 2 : ((($s[$z] ?? '') === "\n" || ($s[$z] ?? '') === "\r") ? 1 : 0);
            $hl = self::pdfMena(substr($s, $pos, $p - $pos));   // od konca predošlého prúdu: slovník tohto prúdu a všetko pred ním
            if (preg_match_all($kluce, $hl, $m)) $okolie .= ' ' . implode(' ', $m[0]);
            $k = false;
            if ($z > $p + 6 && substr($s, $p - 3, 3) !== 'end' && substr(rtrim($hl), -2) === '>>') {
                // koniec tela: podľa priamej dĺžky /Length, ak na tom mieste naozaj je endstream, inak najbližší endstream
                if (preg_match_all('~/Length\s+(\d+)(?!\s+\d+\s+R)(?![0-9])~', $hl, $m) && ($d = $z + (int)end($m[1])) <= $n && preg_match('~\G\s*endstream~', $s, $x, 0, $d)) $k = $d;
                elseif ($koniec !== false) $k = $koniec = $koniec >= $z ? $koniec : strpos($s, 'endstream', $z);
            }
            // prúd alebo objekt schovaný v „tele“ (aj keď výraz zlyhá): nie je to telo prúdu
            if ($k !== false && ($q = strpos($s, 'stream', $z)) !== false && $q < $k) $k = false;
            $telo = $k === false ? '' : substr($s, $z, $k - $z);
            if ($k !== false && preg_match("~\\d$medzera++\\d++$medzera++obj(?![A-Za-z0-9])~", $telo) !== 0) $k = false;
            if ($k === false) {
                // „nečistý“ objektový prúd: telo navyše od konca riadka za slovom stream (tak ho číta prehliadač PDF)
                if (substr($s, $p - 3, 3) !== 'end' && preg_match('~/(ObjStm|First)(?![A-Za-z0-9])~', $hl)) {
                    $z2 = $p + 6 + strcspn($s, "\r\n", $p + 6, 256);
                    $z2 += substr($s, $z2, 2) === "\r\n" ? 2 : 1;
                    if ($koniec2 !== false && $koniec2 < $z2) $koniec2 = strpos($s, 'endstream', $z2);
                    $d2 = preg_match_all('~/Length\s+(\d+)(?!\s+\d+\s+R)(?![0-9])~', $hl, $m2) ? (int)end($m2[1]) : -1;
                    $dl2 = max(0, $d2 >= 0 && $z2 + $d2 <= $n ? $d2 : ($koniec2 === false ? $n - $z2 : $koniec2 - $z2));
                    if (($navyse += $dl2) > (64 << 20)) return [$text, null];
                    $objektove[] = self::pdfKandidat(substr($s, $z2, $dl2), $hl);
                }
                $text .= $hl . 'stream'; $pos = $p + 6; continue;   // nie je to začiatok prúdu: číta sa ďalej ako text
            }
            $text .= $hl . "stream\n";
            // objektový prúd: /Type /ObjStm; prehliadače PDF sa uspokoja aj s /First bez typu, preto sa skúsi aj ten
            if (preg_match('~/(ObjStm|First)(?![A-Za-z0-9])~', $okolie)) $objektove[] = self::pdfKandidat($telo, $okolie);
            $okolie = '';
            $pos = $k;
        }
        return [$text . self::pdfMena(substr($s, $pos)), $objektove];
    }

    private static function pdfKandidat(string $telo, string $sl): array
    {
        $k = '(?![A-Za-z0-9])';
        return [$telo, (bool)preg_match("~/ObjStm$k~", $sl), !preg_match("~/Filter$k~", $sl), (bool)preg_match("~/(DecodeParms|DP)$k~", $sl), $sl];
    }

    /** Začiatok rozbalených dát bez prediktora (/DecodeParms /Predictor 2 alebo 10 až 15, /Columns, /Colors,
     *  /BitsPerComponent zo slovníka): stačí na rozpoznanie objektového prúdu (dvojice čísel na začiatku). */
    private static function pdfBezPrediktora(string $d, string $sl): string
    {
        $c = fn(string $k, int $pred): int => preg_match_all("~/$k\\s+(\\d+)~", $sl, $m) ? (int)end($m[1]) : $pred;
        $pr = $c('Predictor', 1); $bity = $c('Colors', 1) * $c('BitsPerComponent', 8);
        if ($pr !== 2 && $pr < 10) return $d;
        $w = intdiv($c('Columns', 1) * $bity + 7, 8); $bpp = max(1, intdiv($bity, 8));
        if ($w < 1 || $w > 65536) return '';
        $von = ''; $hore = str_repeat("\0", $w);
        for ($i = 0, $n = strlen($d); $i < $n && strlen($von) < 1024; ) {
            $typ = $pr === 2 ? 1 : ord($d[$i++]);   // TIFF 2 = rozdiel od bodu vľavo; PNG: bajt typu na začiatku riadka
            $r = str_pad(substr($d, $i, $w), $w, "\0"); $i += $w; $x = '';
            for ($j = 0; $j < $w; $j++) {
                $a = $j >= $bpp ? ord($x[$j - $bpp]) : 0; $b = ord($hore[$j]); $ab = $j >= $bpp ? ord($hore[$j - $bpp]) : 0;
                $p = $a + $b - $ab;
                $x .= chr((ord($r[$j]) + ([0, $a, $b, ($a + $b) >> 1, abs($p - $a) <= abs($p - $b) && abs($p - $a) <= abs($p - $ab) ? $a : (abs($p - $b) <= abs($p - $ab) ? $b : $ab)][$typ] ?? 0)) & 255);
            }
            $von .= $x; $hore = $x;
        }
        return $von;
    }

    /** Dlhé mená programov; každé písmeno môže byť zapísané aj ako #xx (vzor pre surové bajty, bez pdfMena). */
    private static function vzorDlhych(): string
    {
        static $v = null;
        if ($v === null) {
            $mena = array_map(fn($m) => implode('', array_map(fn($c) => '(?:' . $c . '|#(?i:' . bin2hex($c) . '))', str_split($m))), ['JavaScript', 'Launch', 'RichMedia', 'SubmitForm', 'ImportData', 'GoToR', 'GoToE']);
            $v = '~/(?:' . implode('|', $mena) . ')(?![A-Za-z0-9])~';
        }
        return $v;
    }

    /** Rozbalí od miesta $od dáta zlib po kúskoch (bez hromadenia v pamäti) a hľadá v nich dlhé mená programov; čo je za
     *  koncom stlačených dát, sa neráta. Kúsok s chybou (poškodený koniec) sa prejde ešte raz po bajtoch, aby sa
     *  skontrolovalo všetko, čo prehliadač PDF prečíta. True: nájdené, alebo všetky rozbalené prúdy spolu nad 512 MB. */
    private static function pdfHladaj(string $s, int $od, int &$spolu): bool
    {
        $h = substr($s, $od, 2);
        if (strlen($h) < 2) return false;
        $c = ord($h[0]); $f = ord($h[1]);
        if (($c & 15) !== 8 || ($c >> 4) > 7 || (($c << 8) | $f) % 31 || ($f & 32)) return false;   // nie je hlavička zlib: prehliadač PDF prúd nerozbalí
        $vzor = self::vzorDlhych(); $n = strlen($s);
        $ctx = inflate_init(ZLIB_ENCODING_DEFLATE); $chvost = ''; $krok = 8192;
        for ($i = $od; $i < $n; $i += $krok) {
            $o = @inflate_add($ctx, substr($s, $i, $krok));
            if ($o === false) {
                if ($krok === 1 || !($ctx = inflate_init(ZLIB_ENCODING_DEFLATE))) break;
                for ($j = $od; $j < $i; $j += 16384) if (@inflate_add($ctx, substr($s, $j, min(16384, $i - $j))) === false) break 2;   // po miesto chyby znova (už skontrolované)
                $krok = 1; $i--; continue;
            }
            if ($o !== '') {
                if (($spolu += strlen($o)) > (512 << 20)) return true;
                if (preg_match($vzor, $chvost . $o)) return true;
                $chvost = substr($chvost . $o, -64);
            }
            if (inflate_get_status($ctx) === ZLIB_STREAM_END) break;
        }
        return false;
    }

    /** Dlhé mená programov v každom prúde, ktorý sa dá rozbaliť (zlib, aj zapísaný ako ASCIIHex), pri každom slove stream –
     *  nezávisle od slovníka prúdu, teda aj keď objektový prúd nie je rozpoznaný (slovo stream v reťazci slovníka a pod.).
     *  Tieto mená v binárnych dátach náhodne nevzniknú. */
    private static function pdfDlheVPrudoch(string $s): bool
    {
        $spolu = 0; $pos = 0;
        while (($p = strpos($s, 'stream', $pos)) !== false) {
            $pos = $p + 6;
            if (substr($s, $p - 3, 3) === 'end') continue;
            $z = $p + 6 + strcspn($s, "\r\n", $p + 6, 256);
            $z += substr($s, $z, 2) === "\r\n" ? 2 : 1;   // telo sa začína za koncom riadka (ako v prehliadačoch PDF)
            if (self::pdfHladaj($s, $z, $spolu)) return true;
            $d = strspn($s, "0123456789abcdefABCDEF \t\r\n\f\0", $z);
            if ($d >= 16 && ($s[$z + $d] ?? '') === '>') {   // /ASCIIHexDecode, samotné alebo pred /FlateDecode
                $x = preg_replace('~[^0-9A-Fa-f]~', '', substr($s, $z, $d));
                $x = (string)hex2bin(strlen($x) % 2 ? $x . '0' : $x);
                if (($spolu += strlen($x)) > (512 << 20) || preg_match(self::vzorDlhych(), $x) || self::pdfHladaj($x, 0, $spolu)) return true;
            }
        }
        return false;
    }

    /** Rozbalí prúd (zlib alebo čistý deflate) po kúskoch; čo je v tele za koncom stlačených dát, sa neráta. Keď sa
     *  stlačené dáta zlib skončia priskoro alebo chybou (aj zlým kontrolným súčtom na konci), vráti to, čo sa rozbaliť
     *  dalo – tak čítajú poškodený prúd aj prehliadače PDF. Kúsok s chybou sa preto prejde ešte raz po bajtoch.
     *  null = nie je to stlačený prúd, false = po rozbalení má viac než $max bajtov („bomba“). */
    private static function pdfRozbal(string $telo, int $max)
    {
        foreach ([ZLIB_ENCODING_DEFLATE, ZLIB_ENCODING_RAW] as $kod) {
            if (!($ctx = @inflate_init($kod))) continue;
            $von = ''; $krok = 4096; $chyba = false;
            for ($i = 0, $n = strlen($telo); $i < $n; $i += $krok) {
                $kus = @inflate_add($ctx, substr($telo, $i, $krok));
                if ($kus === false) {
                    $chyba = true;
                    if ($krok === 1 || $kod !== ZLIB_ENCODING_DEFLATE || !($ctx = @inflate_init($kod)) || ($i && @inflate_add($ctx, substr($telo, 0, $i)) === false)) break;
                    $krok = 1; $i--; continue;
                }
                $von .= $kus;
                if (strlen($von) > $max) return false;
                if (inflate_get_status($ctx) === ZLIB_STREAM_END) break;
            }
            if ($von !== '' && !($chyba && $kod === ZLIB_ENCODING_RAW)) return $von;
        }
        return null;
    }

    /** Programy v PDF: JavaScript, spustenie súboru či iného dokumentu, vložené médiá, formuláre XFA, odoslanie alebo
     *  načítanie údajov – a príloha spolu s akciou, ktorá sa spúšťa sama (pri otvorení PDF alebo strany).
     *  Samotná príloha neprekáža: PDF z tlačových programov (Acrobat Distiller) v sebe nesú súbor s nastavením tlače.
     *  Ani samotné /OpenAction neprekáža: bežne len hovorí, na ktorej strane a ako zväčšené sa PDF otvorí.
     *  Kde sa hľadá: dlhé mená (/JavaScript, /Launch …) v celom súbore ako doteraz – v binárnych dátach náhodne
     *  nevzniknú; krátke mená (/JS, /XFA, /AA) len tam, kde v PDF môžu byť menami (pdfCasti): v slovníkoch objektov –
     *  teda aj v dodatkoch pripísaných na koniec súboru – a v rozbalených objektových prúdoch, nikdy v binárnych telách
     *  prúdov; dlhé mená navyše v každom prúde, ktorý sa dá rozbaliť (pdfDlheVPrudoch). Objektový prúd s prediktorom
     *  (/DecodeParms) alebo s filtrom, ktorý správa nerozbalí, sa neprijme. Zamknuté PDF (/Encrypt) sa bez hesla
     *  rozbaliť nedá: jeho objektové prúdy sa nekontrolujú. */
    public static function pdfSProgramom(string $s): bool
    {
        $k = '(?![A-Za-z0-9])';
        $zle = "~/(JavaScript|JS|Launch|RichMedia|XFA|SubmitForm|ImportData|GoToR|GoToE)$k~";
        $priloha = "~/EmbeddedFiles?$k~";
        $sama = "~/(AA|OpenAction(?!\\s*\\[))$k~";   // /OpenAction [strana …] je len miesto otvorenia, nie akcia
        // celý súbor vrátane tiel prúdov: dlhé mená; krátke /JS a /XFA len v PDF, ktoré má meno, s ktorým dávajú zmysel
        // (skript pri prehrávaní médií, formulár) – ani schované v niečom, čo sa len tvári ako telo prúdu, tak neujdú
        $cele = self::pdfMena($s);
        if (preg_match("~/(JavaScript|Launch|RichMedia|SubmitForm|ImportData|GoToR|GoToE)$k~", $cele)) return true;
        if (preg_match("~/Rendition$k~", $cele) && preg_match("~/JS$k~", $cele)) return true;
        if (preg_match("~/AcroForm$k~", $cele) && preg_match("~/XFA$k~", $cele)) return true;
        $p = (bool)preg_match($priloha, $cele); $a = (bool)preg_match("~/OpenAction(?!\\s*\\[)$k~", $cele);
        unset($cele);
        if (self::pdfDlheVPrudoch($s)) return true;
        [$text, $objektove] = self::pdfCasti($s);
        if ($objektove === null) return true;                     // priveľa „nečistých“ objektových prúdov
        $zamknute = (bool)preg_match("~/Encrypt$k~", $text);
        $hlavicka = '~^(?:[\s\0]|%[^\r\n]{0,80}+[\r\n])*+\d++[\s\0]++\d++[\s\0]~';   // dvojice čísel: číslo objektu a jeho miesto
        $casti = [$text]; $spolu = 0;
        foreach ($objektove as [$telo, $oznaceny, $bezFiltra, $parametre, $sl]) {
            // prediktor by po rozbalení mená rozdelil (PDF firmy ho v objektových prúdoch nemajú)
            if ($oznaceny && $parametre && !$zamknute) return true;
            if (!$oznaceny) {
                // prúd s /First bez označenia /ObjStm (napr. obrázok hneď za slovníkom záložiek) je objektový, len ak sa
                // jeho obsah začína dvojicami čísel (číslo objektu a jeho miesto) – na to stačí rozbaliť začiatok
                $zac = self::pdfRozbal(substr($telo, 0, 4096), 8 << 20);
                if (($spolu += is_string($zac) ? strlen($zac) : 0) > (64 << 20)) return true;   // aj skúšobné rozbalenie sa ráta do limitu
                if ($parametre && is_string($zac)) {
                    if (!preg_match($hlavicka, self::pdfBezPrediktora($zac, $sl))) continue;
                    if (!$zamknute) return true;                   // objektový prúd s prediktorom
                }
                if (!preg_match($hlavicka, is_string($zac) ? $zac : ($bezFiltra ? substr($telo, 0, 4096) : ''))) continue;
            }
            if (strlen($telo) > (8 << 20)) return true;          // objektový prúd má desiatky kB; takýto veľký je podozrivý
            $r = self::pdfRozbal($telo, 32 << 20);
            if ($r === false) return true;                        // „bomba“: príliš veľa rozbaleného obsahu
            // nestlačený objektový prúd sa číta ako text; s filtrom, ktorý správa nerozbalí (ASCIIHex, ASCII85 …), sa neprijme
            if ($r === null) { if ($bezFiltra) $casti[] = self::pdfMena($telo); elseif ($oznaceny && !$zamknute) return true; continue; }
            $spolu += strlen($r);
            if ($spolu > (64 << 20)) return true;
            $casti[] = self::pdfMena($r);
        }
        foreach ($casti as $c) {
            if (preg_match($zle, $c)) return true;
            $p = $p || preg_match($priloha, $c);
            $a = $a || preg_match($sama, $c);
        }
        return $p && $a;
    }

    /** PDF → ['subor', 'datum' (návrh z CreationDate), 'strany' (návrh)] alebo veta s chybou. */
    public static function pdf(array $f, string $nazov)
    {
        if ($e = self::chybaNahratia($f)) return $e;
        $max = self::maxPdf();
        if (filesize($f['tmp_name']) > $max) return 'PDF je väčšie ako ' . (int)floor($max / 1048576) . ' MB. Vyberte menší súbor – na web stačí PDF uložené v nižšej kvalite.';
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $s = file_get_contents($f['tmp_name']);
        if ($mime !== 'application/pdf' || !preg_match('/^%PDF-[12]\.\d/', $s)) return 'Toto nie je súbor PDF.';
        if (!preg_match('/%%EOF\s*$/', substr($s, -2048))) return 'PDF je neúplné alebo poškodené. Uložte ho znova cez Tlačiť → Uložiť ako PDF.';
        if (self::pdfSProgramom($s))
            return 'PDF obsahuje programy (skripty alebo príkazy, ktoré sa spúšťajú samy) a nedá sa zverejniť. Otvorte ho v počítači, zvoľte Tlačiť, ako tlačiareň vyberte „Uložiť ako PDF“ a nahrajte súbor, ktorý tak vznikne.';
        $datum = '';
        if (preg_match('#/CreationDate\s*\(D:(\d{4})(\d{2})(\d{2})#', $s, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) $datum = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        $strany = max(1, preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $s));
        [$rel, $abs] = self::cielovyPriecinok('pdf');
        $meno = Kontrola::slug($nazov, 40) . '-' . bin2hex(random_bytes(4)) . '.pdf';
        Ulozisko::zapis("$abs/$meno", $s);
        self::zaznamenaj(['druh' => 'pdf', 'subory' => ["$rel/$meno"]]);
        return ['subor' => "$rel/$meno", 'datum' => $datum, 'strany' => $strany];
    }
}
