<?php
// Nahrávanie fotiek a PDF. Meno súboru vždy vyrobí server (img/s/<rok>/<mesiac>/<slug>-<8 hex>-<šírka>.webp,
// pdf/s/<rok>/<mesiac>/<slug>-<8 hex>.pdf), nič sa neprepisuje ani nemaže (cache na rok). Fotka sa vždy prekóduje cez GD
// (zmizne EXIF aj GPS), šírky sady nikdy väčšie ako originál. SVG, GIF, HEIC, TIFF ani nič iné sa neprijme.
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
        $kandidati = [];   // základ mena (fotka: všetky šírky a AVIF spolu) → súbory
        foreach (Ulozisko::citajJson(Nastavenie::d('subory.json'), []) as $z) {
            if (($z['cas'] ?? 0) < $od) continue;
            foreach ($z['subory'] ?? [] as $f) {
                if (!preg_match('#^(img|pdf)/s/\d{4}/\d{2}/[a-z0-9-]+\.(webp|avif|pdf)$#', $f)) continue;
                $zaklad = preg_replace('/-\d+\.(webp|avif)$/', '', $f);
                if (str_contains($zive, $zaklad) || str_contains($kon, $zaklad)) continue;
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

    private static function zaznamenaj(array $z): void
    {
        Ulozisko::upravJson(Nastavenie::d('subory.json'), function ($d) use ($z) { $d[] = $z + ['cas' => time(), 'kto' => Pristup::ucet()]; return $d; }, []);
    }

    /** Fotka → ['src','w','h','velka','sirky'=>[[w, cesta]], 'avif'=>[[w, cesta]]] alebo veta s chybou. */
    public static function fotka(array $f, string $nazov, array $sirky = [600, 1200], bool $karta = false)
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
        $w = imagesx($im); $h = imagesy($im);
        if ($typ !== IMAGETYPE_JPEG) {   // priehľadnosť (PNG aj WebP) na bielu, rovnako ako ju pred odoslaním vybieli sprava.js
            $b = imagecreatetruecolor($w, $h); imagefill($b, 0, 0, imagecolorallocate($b, 255, 255, 255)); imagecopy($b, $im, 0, 0, 0, 0, $w, $h); imagedestroy($im); $im = $b;
        }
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
