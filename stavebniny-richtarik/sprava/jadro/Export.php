<?php
// Export zmien pre programátora: richtarik-obsah-<dátum>-r<revízia>.zip s data/*.json, img/s/**, pdf/s/**,
// odtlacky.json (sha256 spravovaných verejných súborov), profil.json a verzia.json. Bez účtov, relácií, kódov, pokusov,
// denníka a záloh. Do repozitára ho prenesie nastroje/sprava_import.py (README, Správa webu). Správa nič neposiela.
// Server bez rozšírenia zip (v PHP pre Windows je predvolene vypnuté) dá ten istý obsah ako súbor .tar; import berie oba.
defined('SPRAVA') || exit;

final class Export
{
    public static function subory(): array
    {
        $D = Zmena::zive();
        $f = [];
        foreach (Nastavenie::DATA as $m) $f["data/$m.json"] = Nastavenie::d("data/$m.json");
        foreach (['img/s', 'pdf/s'] as $p) {
            $d = Nastavenie::w($p);
            if (!is_dir($d)) continue;
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $x) {
                $rel = $p . '/' . str_replace('\\', '/', substr($x->getPathname(), strlen($d) + 1));
                if ($x->isFile() && preg_match('#^(img/s/\d{4}/\d{2}/[a-z0-9-]+\.(webp|avif)|pdf/s/\d{4}/\d{2}/[a-z0-9-]+\.pdf)$#', $rel)) $f[$rel] = $x->getPathname();
            }
        }
        $odt = [];
        foreach (array_merge(Zmena::subory($D), ['assets/index.json', 'sitemap.xml']) as $p) {
            if (!is_file(Nastavenie::w($p))) continue;
            $t = file_get_contents(Nastavenie::w($p));
            if ($p === 'sitemap.xml') $t = preg_replace('#<lastmod>[^<]*</lastmod>#', '', $t);   // dátum zmeny sa pri porovnaní neráta
            // odtlačok textu bez znakov CR: web nahratý cez FTP v textovom režime má konce riadkov CRLF, build.py v repozitári
            // LF; import (nastroje/sprava_import.py) ráta odtlačok rovnako, skutočný rozdiel v obsahu sa ukáže ďalej
            $odt[$p] = hash('sha256', Pomocne::bezCr($t));
        }
        return [$f, $odt, $D['verzia']];
    }

    /** Len pre testy: false vynúti cestu servera bez rozšírenia zip (súbor .tar). */
    public static ?bool $zip = null;

    public static function zip(): bool { return self::$zip ?? class_exists('ZipArchive'); }

    /** Druh súboru zálohy, ako ho správa naozaj vyrobí (text v Nastaveniach nesmie sľubovať ZIP, keď vznikne TAR). */
    public static function format(): string { return self::zip() ? 'ZIP' : 'TAR'; }

    /** Zabalí súbory ($f: cesta v archíve → súbor na disku) a texty ($doplnky: cesta → obsah) do $tmp.zip alebo $tmp.tar.
     *  Vráti [súbor, typ obsahu, prípona] alebo null, keď archív nevznikol. */
    public static function archiv(array $f, array $doplnky, string $tmp): ?array
    {
        if (self::zip()) {
            $zip = new ZipArchive();
            if ($zip->open($tmp . '.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return null;
            foreach ($f as $rel => $abs) $zip->addFile($abs, $rel);
            foreach ($doplnky as $rel => $t) $zip->addFromString($rel, $t);
            return $zip->close() ? [$tmp . '.zip', 'application/zip', '.zip'] : null;
        }
        // TAR cez PharData: pridávanie po jednom súbore (addFile) prepisuje pri každom súbore celý archív, takže čas rastie
        // s druhou mocninou počtu súborov (namerané: 150 nahrávok 1 s, 300 nahrávok 4 s, 600 nahrávok 17 s; so
        // startBuffering 7 s). Všetky súbory preto pridá jeden zápis: buildFromIterator medzi startBuffering
        // a stopBuffering (600 nahrávok 0,1 s).
        try {
            $tar = new PharData($tmp . '.tar');
            $tar->startBuffering();
            if ($f) $tar->buildFromIterator(new ArrayIterator($f));
            foreach ($doplnky as $rel => $t) $tar->addFromString($rel, $t);
            $tar->stopBuffering();
            unset($tar);
        } catch (Throwable $e) {
            Dennik::chyba($e);
            return null;
        }
        return is_file($tmp . '.tar') ? [$tmp . '.tar', 'application/x-tar', '.tar'] : null;
    }

    public static function stiahnut(): void
    {
        [$f, $odt, $verzia] = self::subory();
        preg_match('#<html[^>]*\sdata-asistent="([^"]*)"#', (string)@file_get_contents(Nastavenie::w('index.html')), $m);
        $profil = ['asistent_api' => $m[1] ?? null];   // null = asistent vypnutý (balík bez ASISTENT_API), 'ukazka' = náhľad
        $meno = 'richtarik-obsah-' . date('Y-m-d') . '-r' . (int)$verzia['revizia'];
        $tmp = Nastavenie::d('export/' . $meno . '-' . bin2hex(random_bytes(4)));
        $doplnky = ['odtlacky.json' => json_encode($odt, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 'profil.json' => json_encode($profil),
                    'verzia.json' => json_encode($verzia + ['export' => date('c')], JSON_UNESCAPED_SLASHES)];
        foreach (glob(Nastavenie::d('export/*')) ?: [] as $stary) if (filemtime($stary) < time() - 3600) @unlink($stary);
        // veľká záloha cez pomalé pripojenie: na Windows sa do časového limitu PHP ráta aj čakanie na sieť
        if (function_exists('set_time_limit')) @set_time_limit(600);
        $a = self::archiv($f, $doplnky, $tmp);
        if (!$a) Ui::chyba('Zálohu sa nepodarilo vytvoriť.');
        [$subor, $typ, $pripona] = $a;
        Dennik::zapis('export', ['suborov' => count($f)]);
        Pristup::hlavicky();
        header('Content-Type: ' . $typ);
        header('Content-Disposition: attachment; filename="' . $meno . $pripona . '"');
        header('Content-Length: ' . filesize($subor));
        readfile($subor);
        @unlink($subor);
        exit;
    }
}
