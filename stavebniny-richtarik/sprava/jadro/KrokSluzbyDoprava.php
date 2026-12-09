<?php
// Krok sluzby-doprava (vlna 5): časť Vlastná doprava na Službách (nadpis s odkazom na Dopravu, veta s autami a odkazmi na
// Dopravu a Časté otázky, Máriov obrázok auta) → texty.sluzby_doprava = {nadpis, text ([Doprava] a [Časté otázky] sú
// odkazy), odkaz (text odkazu pri nadpise), obr (pôvodný obrázok, zdroj web)}, oblasť sluzby-doprava.
defined('SPRAVA') || exit;

final class KrokSluzbyDoprava extends KrokObal
{
    const KOTVA = '<div class="sl-doprava">';
    const VETA = 'Časť Vlastná doprava na stránke Služby sa dá upravovať, aj jej obrázok (Domov → Ďalšie stránky → Služby)';

    public function id(): string { return 'sluzby-doprava'; }

    public function stranky(array $D): array { return ['sluzby.html']; }

    private static function zmena(array $s): callable
    {
        return function (array &$X) use ($s): void { if (!is_array($X['texty']['sluzby_doprava'] ?? null)) $X['texty']['sluzby_doprava'] = $s; };
    }

    /** Údaje z HTML časti (bez CR, od nadpisu po koniec div.sl-doprava); [údaje, chyba]. */
    public static function rozober(string $h, string $p, array $D): array
    {
        $d = Pomocne::rel($p, 'doprava.html'); $c = Pomocne::rel($p, 'caste-otazky.html');
        if (!preg_match('#\A<h2 class="sh rv"><span class="dr"><span>([^<]*)</span></span><small><a href="' . preg_quote($d, '#') . '">([^<]*)</a></small></h2>\n<div class="sl-doprava"><div class="txt rv"><p>((?:[^<]|<a href="[^"<>]*">[^<]*</a>)*)</p></div>\n<figure class="rozvoz rv">(.*)</figure></div>\z#s', $h, $m))
            return [null, 'Vlastná doprava nemá známy tvar (nadpis, veta, obrázok auta)'];
        $veta = str_replace(['<a href="' . $d . '">Doprava</a>', '<a href="' . $c . '">Časté otázky</a>'], ['[Doprava]', '[Časté otázky]'], $m[3]);
        $nadpis = self::text($m[1]); $odkaz = self::text($m[2]); $text = self::text($veta);
        if ($nadpis === null || $odkaz === null || $text === null || $nadpis === '' || $odkaz === '' || $text === '') return [null, 'nepovolený znak alebo iný odkaz vo Vlastnej doprave'];
        $obr = self::fotoWeb($m[4], $p, 'sluzby-doprava');
        if ($obr === null) return [null, 'obrázok vo Vlastnej doprave nemá známy tvar'];
        $s = ['nadpis' => $nadpis, 'text' => $text, 'odkaz' => $odkaz, 'obr' => $obr];
        $X = $D; $X['texty']['sluzby_doprava'] = $s;
        if (Vykreslenie::vykresli_alebo_nic('sluzby-doprava', $p, $X) !== $h) return [null, 'vykreslenie Vlastnej dopravy z údajov sa líši od stránky'];
        return [$s, null];
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = is_array($D['texty']['sluzby_doprava'] ?? null);
        [$t] = self::bezCrMapa($text);
        if (str_contains($t, '<!--s:sluzby-doprava-->')) {
            if ($ma) return [null, null, null, []];
            $o = self::obsahOblasti($text, 'sluzby-doprava');
            if ($o === null) return [null, null, 'časť sluzby-doprava nie je na stránke práve raz', []];
            [$s, $e] = self::rozober($o, $p, $D);
            return $e !== null ? [null, null, $e, []] : [null, self::zmena($s), null, []];
        }
        $pr = self::prvok($t, self::KOTVA);
        if ($pr === null) return [null, null, 'Vlastná doprava (div.sl-doprava) nie je na stránke práve raz', []];
        // nadpis tesne nad ňou (posledný h2.sh pred ňou, za ním nový riadok)
        $a = strrpos(substr($t, 0, $pr[0]), '<h2 class="sh rv">');
        if ($a === false || !str_ends_with(substr($t, 0, $pr[0]), "</h2>\n")) return [null, null, 'nad Vlastnou dopravou nie je jej nadpis', []];
        $h = substr($t, $a, $pr[1] - $a);
        if (str_contains($h, '<!--')) return [null, null, 'vo Vlastnej doprave je značka správy alebo komentár', []];
        if ($ma) { if (Vykreslenie::vykresli_alebo_nic('sluzby-doprava', $p, $D) !== $h) return [null, null, 'údaje Vlastnej dopravy sa líšia od stránky', []]; $s = null; }
        else { [$s, $e] = self::rozober($h, $p, $D); if ($e !== null) return [null, null, $e, []]; }
        $novy = self::uprav($text, [[$a, $pr[1], 'sluzby-doprava']]);
        if ($novy === null) return [null, null, 'časť sluzby-doprava sa nedá vložiť', []];
        return [$novy, $ma ? null : self::zmena($s), null, ['veta' => self::VETA, 'oznam' => KrokHlavaStranky::OZNAM]];
    }
}
