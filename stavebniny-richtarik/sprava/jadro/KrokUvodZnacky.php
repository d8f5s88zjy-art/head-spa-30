<?php
// Krok uvod-znacky (vlna 6): pás značiek na úvode (index.html, div.marquee: logá značiek a ich kópia pre plynulý pohyb,
// aria-hidden) → oblasť uvod-znacky okolo dlaždíc v div.track, údaje katalog.uvod.znacky_pas = [{z, nazov, logo}]
// (vytvoria sa raz). z je karta značky v katalógu s tým istým názvom (ak je); logo je pôvodný obrázok {src, w, h}.
defined('SPRAVA') || exit;

final class KrokUvodZnacky extends KrokObal
{
    const KOTVA = '<div class="track">';

    public function id(): string { return 'uvod-znacky'; }

    public function stranky(array $D): array { return Vykreslenie::katalog($D) ? ['index.html'] : []; }   // bez stromu katalógu nič

    /** Karty značiek v katalógu: názov (bez tučného písma) => id karty. */
    public static function karty(array $D): array
    {
        $von = [];
        foreach (Vykreslenie::katalog($D)['stranky'] ?? [] as $s) foreach ($s['bloky'] ?? [] as $b) if (($b['typ'] ?? '') === 'znacky')
            foreach ($b['polozky'] ?? [] as $it) { $n = Bloky::bezTucneho((string)($it['nazov'] ?? '')); if ($n !== '' && !isset($von[$n]) && is_string($it['id'] ?? null)) $von[$n] = $it['id']; }
        return $von;
    }

    public function stranka(string $p, ?string $text, array $D): array
    {
        if ($text === null) return [null, null, 'stránka na webe chýba', []];
        [$t] = self::bezCrMapa($text);
        $ma = is_array(Vykreslenie::katalog($D)['uvod']['znacky_pas'] ?? null);
        if (str_contains($t, '<!--s:uvod-znacky-->')) return [null, null, null, []];
        if (!Vykreslenie::katalog($D)) return [null, null, null, []];   // katalóg sa nepripravil: pás ostáva, ako je
        $tr = self::prvok($t, self::KOTVA);
        if ($tr === null || substr_count($t, '<div class="marquee"') !== 1) return [null, null, 'pás značiek na úvode nie je na stránke práve raz', []];
        [$a, $b] = [$tr[0] + strlen(self::KOTVA), $tr[1] - 6];
        $h = substr($t, $a, $b - $a);
        $zmena = null;
        if (!$ma) {
            $tile = '<div class="tile"( aria-hidden="true")?><img src="([^"]+)" alt="([^"]*)" width="(\d+)" height="(\d+)" loading="lazy" decoding="async"></div>';
            if (!preg_match('#\A(?:' . $tile . ')+\z#', $h)) return [null, null, 'pás značiek na úvode má iný tvar', []];
            preg_match_all('#' . $tile . '#', $h, $m, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
            $karty = self::karty($D); $pas = [];
            foreach ($m as [, $skryte, $src, $alt, $w, $hh]) {
                if ($skryte !== null) continue;
                $nz = html_entity_decode($alt, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!preg_match(Bloky::CESTA, $src) || preg_match('/[<>{}\\\\\x00-\x1F\x7F]/', $nz) || $nz === '') return [null, null, 'pás značiek na úvode: logo bez názvu alebo mimo obrázkov webu', []];
                $pas[] = ['z' => $karty[$nz] ?? null, 'nazov' => $nz, 'logo' => ['src' => $src, 'w' => (int)$w, 'h' => (int)$hh]];
            }
            $zmena = function (array &$X) use ($pas): void {
                if (!Vykreslenie::katalog($X)) return;
                if (!is_array($X['katalog']['uvod'] ?? null)) $X['katalog']['uvod'] = [];
                if (!is_array($X['katalog']['uvod']['znacky_pas'] ?? null)) $X['katalog']['uvod']['znacky_pas'] = $pas;
            };
        }
        $X = $D; if ($zmena) $zmena($X);
        if (Vykreslenie::vykresli_alebo_nic('uvod-znacky', $p, $X) !== $h) return [null, null, 'pás značiek na úvode sa líši od údajov', []];
        $novy = self::uprav($text, [[$a, $b, 'uvod-znacky']]);
        return $novy === null ? [null, null, 'pás značiek sa nedá obaliť', []] : [$novy, $zmena, null, []];
    }
}
