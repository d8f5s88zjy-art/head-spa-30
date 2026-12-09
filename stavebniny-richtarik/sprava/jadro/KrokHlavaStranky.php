<?php
// Krok hlava-stranky (vlna 5): vrch desiatich hlavných stránok (section.page-head: omrvinky, malý nápis, nadpis, veta pod
// ním a veľká fotka hore) → texty.stranky[stránka].hlava = {nad, h1, lede, foto}, oblasť hlava-stranky okolo celej časti.
// Oblasť prevezme staršiu oblasť vety pod nadpisom (sluzby-lede, zlava-lede, novinky-lede, letak-lede; Migracia::NAHRADENE):
// veta je potom 'auto' a skladá sa ďalej z tých istých údajov ako doteraz (Služby, zľavy, Novinky, cenník). Fotka musí byť
// jedna z pripravených (konštanty hlavicky); inak stránka ostane, ako je. Omrvinky sú z konštánt (programátor).
defined('SPRAVA') || exit;

final class KrokHlavaStranky extends KrokObal
{
    const STRANKY = ['sluzby.html', 'doprava.html', 'caste-otazky.html', 'o-nas.html', 'kontakt.html', 'letak.html', 'galeria/index.html', 'akcie/index.html',
                     'novinky/index.html', 'katalog/index.html'];
    const KOTVA = '<section class="page-head';
    const VETA = 'Vrch hlavných stránok (malý nápis, nadpis, veta pod ním a veľká fotka hore) sa dá upravovať (Domov → Ďalšie stránky → Vrch stránok)';
    const OZNAM = 'Teraz zmeníte aj nadpis a veľkú fotku hore na hlavných stránkach, staré albumy v Galérii, služby na úvode a fotky na Kontakte, v O nás a na Doprave (Domov → Ďalšie stránky).';

    public function id(): string { return 'hlava-stranky'; }

    public function stranky(array $D): array { return self::STRANKY; }

    private static function zmena(string $p, array $h): callable
    {
        return function (array &$X) use ($p, $h): void {
            if (!is_array($X['texty']['stranky'] ?? null)) $X['texty']['stranky'] = [];
            if (!is_array($X['texty']['stranky'][$p] ?? null)) $X['texty']['stranky'][$p] = [];
            if (!is_array($X['texty']['stranky'][$p]['hlava'] ?? null)) $X['texty']['stranky'][$p]['hlava'] = $h;
        };
    }

    /** Údaje vrchu stránky z HTML časti section.page-head (bez CR a bez značiek prevzatej oblasti); $auto: veta pod nadpisom
     *  bola v prevzatej oblasti (skladá sa z iných údajov). Overí vykreslením. Vráti [údaje, chyba]. */
    public static function rozober(string $p, string $h, bool $auto, array $D): array
    {
        if (!preg_match('#\A<section class="page-head(?: has-img)?"><div class="wrap"><nav class="crumbs" aria-label="Navigačná cesta"><ol>(?:<li[^<>]*>(?:<a [^<>]*>[^<]*</a>|[^<]*)</li>)+</ol></nav>'
                      . '<div class="ph-in"><div class="head"><div class="eyebrow">([^<]*)</div><h1><span class="dr"><span>([^<]*)</span></span></h1>(<p class=lede>([^<]*)</p>)?</div>'
                      . '(<figure class="ph-foto(?: cela)?">.*?</figure>)?</div></div></section>\z#s', $h, $m)) return [null, 'vrch stránky nemá známy tvar (omrvinky, malý nápis, nadpis h1, veta, fotka)'];
        $nad = self::text($m[1]); $h1 = self::text($m[2]);
        if ($nad === null || $h1 === null || $h1 === '') return [null, 'nepovolený znak v nadpise alebo v malom nápise nad ním'];
        $lede = null;
        if ($auto) $lede = 'auto';
        elseif (($m[3] ?? '') !== '') { $lede = self::text($m[4]); if ($lede === null) return [null, 'nepovolený znak vo vete pod nadpisom']; }
        $foto = null;
        if (($m[5] ?? '') !== '') {
            foreach (array_keys($D['k']['hlavicky'] ?? []) as $spec) if (Vykreslenie::hlavicka_foto($D, (string)$spec, $p) === $m[5]) { $foto = (string)$spec; break; }
            if ($foto === null) return [null, 'fotka hore nie je medzi pripravenými fotkami'];
        }
        $hl = ['nad' => $nad, 'h1' => $h1, 'lede' => $lede, 'foto' => $foto];
        $X = $D; (self::zmena($p, $hl))($X); $X['texty']['stranky'][$p]['hlava'] = $hl;
        if (Vykreslenie::vykresli_alebo_nic('hlava-stranky', $p, $X) !== $h) return [null, 'vykreslenie vrchu stránky z údajov sa líši od stránky'];
        return [$hl, null];
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = Vykreslenie::hlava($D, $p) !== null;
        [$t] = self::bezCrMapa($text);
        // 1. stránka už oblasť má (záloha bez údajov, stránka pripravená inde): chýbajúce údaje sa doplnia z nej
        if (str_contains($t, '<!--s:hlava-stranky-->')) {
            if ($ma) return [null, null, null, []];
            $o = self::obsahOblasti($text, 'hlava-stranky');
            if ($o === null) return [null, null, 'časť hlava-stranky nie je na stránke práve raz', []];
            [$hl, $e] = Vykreslenie::hlava_auto($D, $p) !== null ? self::rozober($p, $o, true, $D) : [null, 'x'];
            if ($e !== null) [$hl, $e] = self::rozober($p, $o, false, $D);
            return $e !== null ? [null, null, $e, []] : [null, self::zmena($p, $hl), null, []];
        }
        // 2. pôvodná stránka: celá časť section.page-head (počítaním hĺbky), značky prevzatej oblasti vety vnútri zmiznú
        $pr = self::prvok($t, self::KOTVA);
        if ($pr === null) return [null, null, 'vrch stránky (section.page-head) nie je na stránke práve raz alebo nemá koniec', []];
        $h = substr($t, $pr[0], $pr[1] - $pr[0]);
        $prevz = array_values(array_filter(Migracia::nahradene()['hlava-stranky'] ?? [], fn($x) => str_contains($h, "<!--s:$x-->")));
        $zmaz = [];
        if ($prevz) {
            $zmaz = self::useckyZnaciek($t, $prevz);
            if ($zmaz === null || count($prevz) > 1) return [null, null, 'veta pod nadpisom (prevzatá časť) nie je na stránke práve raz', []];
            // prevzatá oblasť sa smie zrušiť len vtedy, keď je na stránke presne to, čo dajú terajšie údaje
            if (self::obsahOblasti($text, $prevz[0]) !== Vykreslenie::vykresli_alebo_nic($prevz[0], $p, $D)) return [null, null, "veta pod nadpisom (časť {$prevz[0]}) sa líši od údajov", []];
            $h = str_replace(["<!--s:{$prevz[0]}-->", "<!--/s:{$prevz[0]}-->"], '', $h);
        }
        if (str_contains($h, '<!--')) return [null, null, 'vo vrchu stránky je iná značka správy alebo komentár', []];
        if ($ma) {   // údaje už sú (záloha po vlne, stránka nahratá zo staršieho balíka): stránka musí sedieť s nimi
            if (Vykreslenie::vykresli_alebo_nic('hlava-stranky', $p, $D) !== $h) return [null, null, 'údaje vrchu stránky sa líšia od stránky', []];
        } else {
            [$hl, $e] = self::rozober($p, $h, (bool)$prevz, $D);
            if ($e !== null) return [null, null, $e, []];
        }
        $novy = self::uprav($text, [[$pr[0], $pr[1], 'hlava-stranky']], $zmaz);
        if ($novy === null) return [null, null, 'časť hlava-stranky sa nedá vložiť', []];
        return [$novy, $ma ? null : self::zmena($p, $hl), null, ['veta' => self::VETA, 'oznam' => self::OZNAM]];
    }
}
