<?php
// Krok grafika-polozky (vlna 5, len údaje; stránky nemení): album na-webe „Obrázky na stránkach“ (verejny: false, v Galérii
// na webe nie je) s Máriovými obrázkami Zavolajte nám, Napíšte nám a otváracích hodín na Kontakte a v Službách. Kým majú
// zdroj web, stránky ich ukazujú ako doteraz (len kým údaje v obrázku platia, plati_pri); po Vymeniť v Galérii ukážu nahratý
// obrázok (Vykreslenie::grafika_html). Krok visí na stránke Kontakt (stránka sa neprepisuje).
defined('SPRAVA') || exit;

final class KrokGrafikaPolozky extends KrokObal
{
    const VETA = 'Obrázky Zavolajte nám, Napíšte nám a otváracích hodín na Kontakte sa dajú vymeniť (Galéria → Obrázky na stránkach)';

    /** Album s tromi obrázkami (súbory a rozmery ako v šablónach kontakt-karty, sluzby-kontakt a hodiny-kontakt). */
    public static function album(): array
    {
        $o = fn(string $id, string $meno, array $sirky, int $w, int $h, string $popis, array $pri) => ['id' => $id, 'zdroj' => 'web', 'popis' => $popis,
            'src' => "img/ilu/$meno-" . end($sirky) . '.webp', 'velka' => "img/ilu/$meno-" . end($sirky) . '.webp', 'w' => $w, 'h' => $h,
            'webp' => array_map(fn($s) => [$s, "img/ilu/$meno-$s.webp"], $sirky), 'avif' => array_map(fn($s) => [$s, "img/ilu/$meno-$s.avif"], $sirky), 'plati_pri' => $pri, 'viditelna' => true];
        return ['id' => 'na-webe', 'nadpis' => 'Obrázky na stránkach', 'verejny' => false, 'fotky' => [
            $o('zavolajte', 'kontakt-zavolajte', [288, 480], 480, 360, 'Zavolajte nám – obrázok s telefónmi (Kontakt a Služby)', ['mobil', 'pevna']),
            $o('napiste', 'kontakt-napiste', [288, 480], 480, 360, 'Napíšte nám – obrázok s e-mailom (Kontakt a Služby)', ['email']),
            $o('hodiny', 'kontakt-hodiny', [144, 288], 288, 216, 'Otváracie hodiny – obrázok pri hodinách na Kontakte', ['hodiny'])]];
    }

    public static function maAlbum(array $D): bool
    {
        foreach ($D['galeria']['albumy'] ?? [] as $a) if (($a['id'] ?? null) === 'na-webe') return true;
        return false;
    }

    public function id(): string { return 'grafika-polozky'; }

    public function stranky(array $D): array { return ['kontakt.html']; }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if (self::maAlbum($D)) return [null, null, null, []];
        return [null, function (array &$X): void { if (!self::maAlbum($X)) $X['galeria']['albumy'][] = self::album(); }, null, ['veta' => self::VETA, 'oznam' => KrokHlavaStranky::OZNAM]];
    }
}
