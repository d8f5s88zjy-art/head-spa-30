<?php
// Krok uvod-sluzby (vlna 5): šesť kariet služieb na úvode (div.srvs, <article class="srv"><i>01</i><div><h3>…</h3><p>…</p>
// </div></article>) → texty.uvod_sluzby [[nadpis, text], …], oblasť uvod-sluzby od prvej po poslednú kartu. Číslo karty sa
// počíta. Úvod je písaný ručne bez typografie: text sa uloží, ako je (odkaz na mobil ako {telefon}).
defined('SPRAVA') || exit;

final class KrokUvodSluzby extends KrokObal
{
    const KOTVA = '<div class="srvs">';
    const VETA = 'Karty služieb na úvode sa dajú upravovať, aj rovnako ako na stránke Služby (Domov → Ďalšie stránky → Služby)';

    public function id(): string { return 'uvod-sluzby'; }

    public function stranky(array $D): array { return ['index.html']; }

    private static function zmena(array $z): callable
    {
        return function (array &$X) use ($z): void { if (!is_array($X['texty']['uvod_sluzby'] ?? null)) $X['texty']['uvod_sluzby'] = $z; };
    }

    /** Karty z HTML (bez CR) od prvej po poslednú; [karty, chyba]. */
    public static function rozober(string $h, array $D): array
    {
        $tel = '<a href="tel:' . $D['firma']['mobil_tel'] . '">' . $D['firma']['mobil'] . '</a>';
        $z = []; $i = 0; $n = strlen($h);
        while ($i < $n) {
            if ($z && !preg_match('#\G\n *#', $h, $s, 0, $i)) return [null, 'medzi kartami služieb nie je nový riadok: ' . self::kus($h, $i)];
            if ($z) $i += strlen($s[0]);
            if (!preg_match('#\G<article class="srv"><i>(\d\d)</i><div><h3>([^<]*)</h3><p>((?:[^<]|<a href="tel:[^"<>]*">[^<]*</a>)*)</p></div></article>#', $h, $m, 0, $i))
                return [null, 'neznámy tvar karty služby: ' . self::kus($h, $i)];
            $t = self::text($m[2], fn($x) => $x); $d = self::text(str_replace($tel, '{telefon}', $m[3]), fn($x) => $x);
            if ($t === null || $d === null || $t === '' || $d === '' || (int)$m[1] !== count($z) + 1) return [null, 'neznámy text karty služby: ' . self::kus($h, $i)];
            $z[] = [$t, $d];
            $i += strlen($m[0]);
        }
        return $z ? [$z, null] : [null, 'na úvode nie sú karty služieb'];
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = is_array($D['texty']['uvod_sluzby'] ?? null);
        [$t] = self::bezCrMapa($text);
        $over = function (array $z, string $h) use ($D, $ma): ?string {
            $X = $D; if (!$ma) $X['texty']['uvod_sluzby'] = $z;
            return Vykreslenie::vykresli_alebo_nic('uvod-sluzby', 'index.html', $X) === $h ? null : 'vykreslenie kariet služieb z údajov sa líši od úvodu';
        };
        if (str_contains($t, '<!--s:uvod-sluzby-->')) {
            if ($ma) return [null, null, null, []];
            $o = self::obsahOblasti($text, 'uvod-sluzby');
            if ($o === null) return [null, null, 'časť uvod-sluzby nie je na stránke práve raz', []];
            [$z, $e] = self::rozober($o, $D);
            if ($e === null) $e = $over($z, $o);
            return $e !== null ? [null, null, $e, []] : [null, self::zmena($z), null, []];
        }
        $pr = self::prvok($t, self::KOTVA);
        if ($pr === null) return [null, null, 'karty služieb (div.srvs) nie sú na úvode práve raz', []];
        $a = strpos($t, '<article', $pr[0]); $b = strrpos(substr($t, 0, $pr[1]), '</article>');
        if ($a === false || $b === false || $b < $a || trim(substr($t, $pr[0] + strlen(self::KOTVA), $a - $pr[0] - strlen(self::KOTVA))) !== '' || trim(substr($t, $b + 10, $pr[1] - 6 - $b - 10)) !== '')
            return [null, null, 'v časti so službami na úvode je aj niečo iné než karty', []];
        $b += 10;
        $h = substr($t, $a, $b - $a);
        if (str_contains($h, '<!--')) return [null, null, 'medzi kartami služieb je značka správy alebo komentár', []];
        [$z, $e] = self::rozober($h, $D);
        if ($e === null) $e = $over($z, $h);
        if ($e !== null) return [null, null, $e, []];
        $novy = self::uprav($text, [[$a, $b, 'uvod-sluzby']]);
        if ($novy === null) return [null, null, 'časť uvod-sluzby sa nedá vložiť', []];
        return [$novy, $ma ? null : self::zmena($z), null, ['veta' => self::VETA, 'oznam' => KrokHlavaStranky::OZNAM]];
    }
}
