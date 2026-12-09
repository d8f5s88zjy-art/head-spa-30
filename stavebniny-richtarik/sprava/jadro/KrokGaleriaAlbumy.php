<?php
// Krok galeria-albumy (vlna 5): päť starých albumov výstav na stránke Galéria (59 fotiek pôvodného webu medzi fotkami
// predajne a grafikou, img/gt a img/g) → albumy v data/galeria.json (zdroj stary-web), oblasť galeria-albumy. Album dostane
// id z nadpisu (Kontrola::slug), voľné voči albumom, ktoré už sú (inak s -2, -3…); popis fotky je jej opis (alt), popisok
// pri zväčšení (data-cap) je názov albumu (iný sa uloží pri fotke ako cap). galeria.dalsie_albumy = true: údaje oblasti sú.
defined('SPRAVA') || exit;

final class KrokGaleriaAlbumy extends KrokObal
{
    const STRANKA = 'galeria/index.html';
    const VETA = 'Staré albumy výstav v Galérii sa dajú premenovať, dopĺňať a odstrániť; pribudol aj Nový album (Domov → Ďalšie stránky → Galéria)';

    public function id(): string { return 'galeria-albumy'; }

    public function stranky(array $D): array { return [self::STRANKA]; }

    private static function zmena(array $alb): callable
    {
        return function (array &$X) use ($alb): void {
            if (!empty($X['galeria']['dalsie_albumy'])) return;
            $ids = array_column($X['galeria']['albumy'], 'id');
            foreach ($alb as $a) {
                $z = $a['id']; $n = 2;
                while (in_array($a['id'], $ids, true)) $a['id'] = $z . '-' . $n++;
                $ids[] = $a['id'];
                $X['galeria']['albumy'][] = $a;
            }
            $X['galeria']['dalsie_albumy'] = true;
        };
    }

    /** Voľné id albumu z jeho nadpisu (nikdy nie id, ktoré už má iný album). */
    public static function volneId(string $nadpis, array $ids): string
    {
        $z = Kontrola::slug($nadpis, 50); $id = $z; $n = 2;
        while (in_array($id, $ids, true) || in_array($id, Vykreslenie::ALBUMY_PEVNE, true)) $id = $z . '-' . $n++;
        return $id;
    }

    /** Albumy z HTML časti (bez CR) medzi fotkami predajne a grafikou; [albumy, chyba]. */
    public static function rozober(string $h, string $p, array $D): array
    {
        $alb = []; $i = 0; $n = strlen($h);
        $ids = array_column($D['galeria']['albumy'] ?? [], 'id');
        while ($i < $n) {
            if (!preg_match('#\G<div class="album" style="--r:\d+;--rt:\d+"><h2 class="sh rv"><span class="dr"><span>([^<]*)</span></span><small>[^<]*</small></h2><div class="galeria rv">#', $h, $m, 0, $i))
                return [null, 'neznámy tvar albumu: ' . self::kus($h, $i)];
            $k = self::koniecPrvku($h, $i);
            if ($k === null || substr($h, $k - 12, 12) !== '</div></div>') return [null, 'album nemá koniec: ' . self::kus($h, $i)];
            $nadpisRaw = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $nadpis = self::text($m[1]);
            if ($nadpis === null || $nadpis === '') return [null, 'nepovolený znak v názve albumu: ' . self::kus($h, $i)];
            $telo = substr($h, $i + strlen($m[0]), $k - 12 - $i - strlen($m[0]));
            $fotky = []; $fid = []; $j = 0;
            while ($j < strlen($telo)) {
                if (!preg_match('#\G<a href="([^"<>]+)" data-lb="1" data-cap="([^"<>]*)"><img src="([^"<>]+)" alt="([^"<>]*)" loading="lazy" width="(\d+)" height="(\d+)"></a>#', $telo, $f, 0, $j))
                    return [null, 'neznámy tvar fotky v albume ' . $nadpisRaw . ': ' . self::kus($telo, $j)];
                $velka = self::cestaOdKorena(html_entity_decode($f[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $p);
                $src = self::cestaOdKorena(html_entity_decode($f[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $p);
                $cap = self::text($f[2], fn($x) => $x); $alt = self::text($f[4], fn($x) => $x);
                if ($velka === null || $src === null || $cap === null || $alt === null || (int)$f[5] < 1 || (int)$f[6] < 1) return [null, 'neznáma fotka v albume ' . $nadpisRaw . ': ' . self::kus($telo, $j)];
                $id = 'g' . (preg_match('#(\d+)\.[a-z]+\z#', $src, $c) ? $c[1] : count($fotky) + 1); $z = $id; $q = 2;
                while (isset($fid[$id])) $id = $z . '-' . $q++;
                $fid[$id] = true;
                $x = ['id' => $id, 'zdroj' => 'stary-web', 'src' => $src, 'velka' => $velka, 'w' => (int)$f[5], 'h' => (int)$f[6], 'popis' => $alt, 'viditelna' => true];
                if ($cap !== $nadpis) $x['cap'] = $cap;
                $fotky[] = $x;
                $j += strlen($f[0]);
            }
            if (!$fotky) return [null, 'prázdny album ' . $nadpisRaw];
            $id = self::volneId($nadpis, $ids);
            $ids[] = $id;
            $alb[] = ['id' => $id, 'nadpis' => $nadpis, 'zdroj' => 'stary-web', 'fotky' => $fotky];
            $i = $k;
        }
        return [$alb, null];
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        $ma = !empty($D['galeria']['dalsie_albumy']);
        [$t] = self::bezCrMapa($text);
        $over = function (array $alb, string $h) use ($p, $D, $ma): ?string {
            $X = $D; if (!$ma) (self::zmena($alb))($X);
            return Vykreslenie::vykresli_alebo_nic('galeria-albumy', $p, $X) === $h ? null : 'vykreslenie albumov z údajov sa líši od stránky';
        };
        // 1. stránka už oblasť má: chýbajúce údaje sa doplnia z nej
        if (str_contains($t, '<!--s:galeria-albumy-->')) {
            if ($ma) return [null, null, null, []];
            $o = self::obsahOblasti($text, 'galeria-albumy');
            if ($o === null) return [null, null, 'časť galeria-albumy nie je na stránke práve raz', []];
            [$alb, $e] = self::rozober($o, $p, $D);
            if ($e === null) $e = $over($alb, $o);
            return $e !== null ? [null, null, $e, []] : [null, self::zmena($alb), null, []];
        }
        // 2. pôvodná stránka: všetko medzi fotkami predajne a grafikou (každé na vlastnom riadku)
        $a = self::znacky($t, 'galeria-predajna'); $b = self::znacky($t, 'galeria-grafika');
        if ($a === null || $b === null || $a[3] >= $b[0]) return [null, null, 'na stránke chýbajú fotky predajne alebo grafika (časti galeria-predajna, galeria-grafika)', []];
        $od = $a[3]; $do = $b[0];
        if (($t[$od] ?? '') !== "\n" || ($t[$do - 1] ?? '') !== "\n" || $do - $od < 1) return [null, null, 'staré albumy nie sú na vlastných riadkoch medzi fotkami predajne a grafikou', []];
        if ($do - $od === 1) return [null, null, 'medzi fotkami predajne a grafikou nie je riadok so starými albumami', []];
        $od++; $do--;
        $h = substr($t, $od, $do - $od);
        if (str_contains($h, '<!--')) return [null, null, 'medzi starými albumami je značka správy alebo komentár', []];
        $alb = [];
        if ($h !== '') { [$alb, $e] = self::rozober($h, $p, $D); if ($e !== null) return [null, null, $e, []]; }
        if (($e = $over($alb, $h)) !== null) return [null, null, $e, []];
        $novy = self::uprav($text, [[$od, $do, 'galeria-albumy']]);
        if ($novy === null) return [null, null, 'časť galeria-albumy sa nedá vložiť', []];
        return [$novy, $ma ? null : self::zmena($alb), null, ['veta' => self::VETA, 'oznam' => KrokHlavaStranky::OZNAM]];
    }
}
