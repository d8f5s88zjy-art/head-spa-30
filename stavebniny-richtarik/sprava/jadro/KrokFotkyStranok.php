<?php
// Krok fotky-stranok (vlna 5): jednotlivé fotky na stránkach → texty.foto_stranok[miesto] (pôvodný obrázok so zdroj web:
// atribúty dnešného <picture> alebo <img> v poradí, odkaz na veľký obrázok), oblasti so šablónou foto-miesto:
//   kontakt-dvor   Kontakt, fotka areálu pod kartami (obrázok vo figure.kdvor; popisok s adresou ostáva mimo)
//   onas-foto      O nás, fotka predajne vedľa textu (odkaz na veľkú fotku s obrázkom)
//   onas-tabula    O nás, široká tabuľa (odkaz na veľký obrázok s obrázkom)
//   doprava-foto   Doprava, Máriov obrázok auta (obrázok vo figure.rozvoz)
// Majiteľ fotku vymení z telefónu alebo počítača (miesto foto:<miesto>); oblasti stránky sa vložia jedným uprav().
defined('SPRAVA') || exit;

final class KrokFotkyStranok extends KrokObal
{
    /** stránka => [miesto => [kotva rodiča, prvok vnútri, ktorý oblasť obalí]] */
    const MIESTA = ['kontakt.html' => ['kontakt-dvor' => ['<figure class="kdvor">', '<picture>']],
                    'o-nas.html' => ['onas-foto' => ['<div class="figs rv n1"><figure class="fig">', '<a '], 'onas-tabula' => ['<figure class="fig ftab">', '<a ']],
                    'doprava.html' => ['doprava-foto' => ['<figure class="rozvoz rv">', '<picture>']]];
    const VETA = 'Fotky na stránkach Kontakt, O nás a Doprava sa dajú vymeniť z telefónu alebo počítača (Domov → Pridať fotky)';

    public function id(): string { return 'fotky-stranok'; }

    public function stranky(array $D): array { return array_keys(self::MIESTA); }

    private static function zmena(array $f): callable
    {
        return function (array &$X) use ($f): void {
            if (!is_array($X['texty']['foto_stranok'] ?? null)) $X['texty']['foto_stranok'] = [];
            foreach ($f as $m => $x) if (!isset($X['texty']['foto_stranok'][$m])) $X['texty']['foto_stranok'][$m] = $x;
        };
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        [$t] = self::bezCrMapa($text);
        $nove = []; $obaly = [];
        foreach (self::MIESTA[$p] as $m => [$kotva, $zac]) {
            $ma = Vykreslenie::foto_stranky($D, $m) !== null;
            if (str_contains($t, "<!--s:$m-->")) {
                if ($ma) continue;
                $o = self::obsahOblasti($text, $m);
                $f = $o === null ? null : self::fotoWeb($o, $p, $m);
                if ($f === null) return [null, null, "neznámy obsah časti $m", []];
                $nove[$m] = $f;
                continue;
            }
            if (substr_count($t, $kotva) !== 1) return [null, null, "fotka $m (" . $kotva . ') nie je na stránke práve raz', []];
            $a = strpos($t, $kotva) + strlen($kotva);
            if (substr_compare($t, $zac, $a, strlen($zac)) !== 0) return [null, null, "fotka $m nemá na začiatku " . trim($zac) . ': ' . self::kus($t, $a), []];
            $b = self::koniecPrvku($t, $a);
            if ($b === null) return [null, null, "fotka $m nemá koniec", []];
            $h = substr($t, $a, $b - $a);
            if (str_contains($h, '<!--')) return [null, null, "vo fotke $m je značka správy alebo komentár", []];
            if ($ma) {
                if (Vykreslenie::vykresli_alebo_nic($m, $p, $D) !== $h) return [null, null, "údaje fotky $m sa líšia od stránky", []];
            } else {
                $f = self::fotoWeb($h, $p, $m);
                if ($f === null) return [null, null, "fotka $m nemá známy tvar: " . self::kus($t, $a), []];
                $nove[$m] = $f;
            }
            $obaly[] = [$a, $b, $m];
        }
        $novy = null;
        if ($obaly) {
            $novy = self::uprav($text, $obaly);
            if ($novy === null) return [null, null, 'značky fotiek sa nedajú vložiť', []];
        }
        if (!$obaly && !$nove) return [null, null, null, []];
        return [$novy, $nove ? self::zmena($nove) : null, null, $obaly ? ['veta' => self::VETA, 'oznam' => KrokHlavaStranky::OZNAM] : []];
    }
}
