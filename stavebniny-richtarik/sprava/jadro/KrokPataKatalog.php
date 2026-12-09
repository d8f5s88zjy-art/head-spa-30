<?php
// Krok pata-katalog (vlna 6): stĺpec Katalóg v päte všetkých stránok (prvých 8 kategórií a Celý katalóg; stránka 404
// s adresami od koreňa) → oblasť pata-katalog, vykreslenie zo stromu katalógu. Stránka, ktorej päta sa líši (ručná
// úprava), ostane, ako je; stránka, ktorá sa nepripravila v inom kroku tejto vlny, tiež (Migracia::spusti).
defined('SPRAVA') || exit;

final class KrokPataKatalog extends KrokObal
{
    const KOTVA = '<details class="f-zb" open><summary>Katalóg</summary>';

    public function id(): string { return 'pata-katalog'; }

    /** Všetky stránky webu s oblasťami (zoznam balíka) a stránky akcií a noviniek z údajov. */
    public function stranky(array $D): array
    {
        return Vykreslenie::katalog($D) ? Zmena::subory($D) : [];   // bez stromu katalógu (krok katalog sa nepodaril) nič
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        [$t] = self::bezCrMapa($text);
        if (str_contains($t, '<!--s:pata-katalog-->')) return [null, null, null, []];
        if (!Vykreslenie::katalog($D)) return [null, null, null, []];   // katalóg sa nepripravil: päta ostáva, ako je
        $pr = self::prvok($t, self::KOTVA);
        if ($pr === null) return [null, null, 'stĺpec Katalóg v päte nie je na stránke práve raz', []];
        if (Vykreslenie::vykresli_alebo_nic('pata-katalog', $p, $D) !== substr($t, $pr[0], $pr[1] - $pr[0])) return [null, null, 'stĺpec Katalóg v päte sa líši od stromu katalógu', []];
        $novy = self::uprav($text, [[$pr[0], $pr[1], 'pata-katalog']]);
        return $novy === null ? [null, null, 'stĺpec Katalóg v päte sa nedá obaliť', []] : [$novy, null, null, []];
    }
}
