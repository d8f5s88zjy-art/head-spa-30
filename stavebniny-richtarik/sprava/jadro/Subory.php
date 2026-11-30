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

    /** Najväčšia fotka a PDF, aké správa prijme (vlastný limit, najviac však toľko, koľko dovolí hosting). */
    public static function maxFotka(): int { return min(self::FOTKA_MAX, Prostredie::limitNahravania()); }
    public static function maxPdf(): int { return min(self::PDF_MAX, Prostredie::limitNahravania()); }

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
     *  Vráti [text s rozvinutými menami, [[telo, je označené ako /ObjStm, nemá /Filter], …]]. */
    private static function pdfCasti(string $s): array
    {
        $text = ''; $objektove = []; $pos = 0; $n = strlen($s);
        $koniec = -1;   // miesto najbližšieho slova endstream (hľadá sa znova, až keď ho čítanie prejde; false = ďalej už žiadne nie je)
        $medzera = '(?:[\s\0]|%[^\r\n]{0,80}+[\r\n])';   // biely znak alebo poznámka do konca riadka
        while (($p = strpos($s, 'stream', $pos)) !== false) {
            $z = $p + 6;
            $z += substr($s, $z, 2) === "\r\n" ? 2 : ((($s[$z] ?? '') === "\n" || ($s[$z] ?? '') === "\r") ? 1 : 0);
            $hl = self::pdfMena(substr($s, $pos, $p - $pos));   // od konca predošlého prúdu: slovník tohto prúdu a všetko pred ním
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
            if ($k === false) { $text .= $hl . 'stream'; $pos = $p + 6; continue; }   // nie je to začiatok prúdu: číta sa ďalej ako text
            $text .= $hl . "stream\n";
            // objektový prúd: /Type /ObjStm; prehliadače PDF sa uspokoja aj s /First bez typu, preto sa skúsi aj ten
            if (preg_match('~/(ObjStm|First)(?![A-Za-z0-9])~', $hl)) $objektove[] = [$telo, (bool)preg_match('~/ObjStm(?![A-Za-z0-9])~', $hl), !preg_match('~/Filter(?![A-Za-z0-9])~', $hl)];
            $pos = $k;
        }
        return [$text . self::pdfMena(substr($s, $pos)), $objektove];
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
     *  prúdov. Objektový prúd, ktorý sa nedá rozbaliť (zamknuté PDF), sa nekontroluje. */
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
        [$text, $objektove] = self::pdfCasti($s);
        $casti = [$text]; $spolu = 0;
        foreach ($objektove as [$telo, $oznaceny, $bezFiltra]) {
            if (!$oznaceny) {
                // prúd s /First bez označenia /ObjStm (napr. obrázok hneď za slovníkom záložiek) je objektový, len ak sa
                // jeho obsah začína dvojicami čísel (číslo objektu a jeho miesto) – na to stačí rozbaliť začiatok
                $zac = self::pdfRozbal(substr($telo, 0, 4096), 8 << 20);
                if (!preg_match('~^(?:[\s\0]|%[^\r\n]{0,80}+[\r\n])*+\d++[\s\0]++\d++[\s\0]~', is_string($zac) ? $zac : ($bezFiltra ? substr($telo, 0, 4096) : ''))) continue;
            }
            if (strlen($telo) > (8 << 20)) return true;          // objektový prúd má desiatky kB; takýto veľký je podozrivý
            $r = self::pdfRozbal($telo, 32 << 20);
            if ($r === false) return true;                        // „bomba“: príliš veľa rozbaleného obsahu
            if ($r === null) { if ($bezFiltra) $casti[] = self::pdfMena($telo); continue; }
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
        if (filesize($f['tmp_name']) > $max) return 'PDF je väčšie ako ' . round($max / 1048576) . ' MB. Vyberte menší súbor – na web stačí PDF uložené v nižšej kvalite.';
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
