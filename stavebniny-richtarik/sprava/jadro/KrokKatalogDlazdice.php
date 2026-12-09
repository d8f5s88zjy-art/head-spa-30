<?php
// Krok katalog-dlazdice (vlna 6): dlaždice kategórií na úvode (index.html, div.cats: 15 kategórií s číslami 01 až 15)
// → oblasť kat-dlazdice. Údaje sú v strome katalógu (krok katalog: názvy v menu, poradie, dlaždica kategórie); úvod sa
// len obalí, keď je presne ako vykreslenie z nich.
defined('SPRAVA') || exit;

final class KrokKatalogDlazdice extends KrokObal
{
    public function id(): string { return 'katalog-dlazdice'; }

    public function stranky(array $D): array { return Vykreslenie::katalog($D) ? ['index.html'] : []; }   // bez stromu katalógu nič

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        [$t] = self::bezCrMapa($text);
        if (str_contains($t, '<!--s:kat-dlazdice-->')) return [null, null, null, []];
        if (!Vykreslenie::katalog($D)) return [null, null, null, []];   // katalóg sa nepripravil: dlaždice ostávajú, ako sú
        $c = self::prvok($t, '<div class="cats">');
        if ($c === null) return [null, null, 'dlaždice kategórií nie sú na úvode práve raz', []];
        [$a, $b] = [$c[0] + 18, $c[1] - 6];
        if (Vykreslenie::vykresli_alebo_nic('kat-dlazdice', $p, $D) !== substr($t, $a, $b - $a)) return [null, null, KrokKatalog::DOVOD['kat-dlazdice'], []];
        $novy = self::uprav($text, [[$a, $b, 'kat-dlazdice']]);
        return $novy === null ? [null, null, 'dlaždice kategórií sa nedajú obaliť', []] : [$novy, null, null, []];
    }
}
