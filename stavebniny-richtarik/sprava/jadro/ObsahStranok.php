<?php
// Úpravy z opravy 4, etapy 3 (po príprave vlny 5): vrch hlavných stránok (texty.stranky[stránka].hlava), albumy galérie
// (premenovať, nový, odstrániť, poradie), karty služieb na úvode (texty.uvod_sluzby), Vlastná doprava na Službách
// (texty.sluzby_doprava) a fotky na pevných miestach stránok (texty.foto_stranok, obrázok Vlastnej dopravy).
// Každá funkcia vráti [$D, chyba]; nič nezapisuje (zapíše rozpracovaná zmena v obrazovke).
defined('SPRAVA') || exit;

final class ObsahStranok
{
    /** Kód stránky v adrese a v kľúči miesta fotky => stránka s vrchom stránky (vlna 5, KrokHlavaStranky). */
    const HLAVY = ['sluzby' => 'sluzby.html', 'doprava' => 'doprava.html', 'caste-otazky' => 'caste-otazky.html', 'o-nas' => 'o-nas.html', 'kontakt' => 'kontakt.html',
                   'letak' => 'letak.html', 'galeria' => 'galeria/index.html', 'akcie' => 'akcie/index.html', 'novinky' => 'novinky/index.html', 'katalog' => 'katalog/index.html'];
    /** Fotky na pevných miestach stránok: miesto => [názov pre majiteľa, stránka, názov stránky]. */
    const FOTKY = ['kontakt-dvor' => ['Fotka predajne pod mapou', 'kontakt.html', 'Kontakt'], 'onas-foto' => ['Fotka predajne', 'o-nas.html', 'O nás'],
                   'onas-tabula' => ['Fotka tabule s otváracími hodinami', 'o-nas.html', 'O nás'], 'doprava-foto' => ['Obrázok auta s tovarom', 'doprava.html', 'Doprava'],
                   'sluzby-doprava' => ['Obrázok vo Vlastnej doprave', 'sluzby.html', 'Služby']];
    const VETA_NEPRIPRAVENE = 'Táto časť sa zatiaľ nedá upravovať: príprava starých stránok ešte neprebehla alebo sa nepodarila (Viac → Skontrolovať server).';

    /** Stránky, ktoré vrch stránky v údajoch majú: kód => stránka. */
    public static function hlavy(array $D): array
    {
        return array_filter(self::HLAVY, fn($p) => Vykreslenie::hlava($D, $p) !== null);
    }

    /** Vrch stránky z formulára: nad (malý nápis), h1 (2 až 7 slov, najviac 45 znakov, iný ako na ostatných stránkach),
     *  lede (veta; pri stránke so skladanou vetou lede_auto), foto (nahratá hlava_foto, pripravená v poli hlavicka, bez). */
    public static function hlava(array $D, string $kod, array $post, array $files): array
    {
        $p = self::HLAVY[$kod] ?? null;
        $h = $p === null ? null : Vykreslenie::hlava($D, $p);
        if ($h === null) return [$D, self::VETA_NEPRIPRAVENE, []];
        $K = Nastavenie::konstanty();
        $nad = Kontrola::text($post['nad'] ?? '', 60);
        if ($e = Kontrola::chybaTextu($nad, '„Malý nápis nad nadpisom“', 2, 40)) return [$D, $e, []];
        $h1 = Kontrola::text($post['h1'] ?? '', 80);
        if ($e = Kontrola::chybaTextu($h1, '„Nadpis“', 5, 45)) return [$D, $e, []];
        $slov = count(preg_split('/\s+/u', trim($h1)));
        if ($slov < 2 || $slov > 7) return [$D, 'Nadpis má mať 2 až 7 slov (teraz ' . $slov . ').', []];
        foreach (self::HLAVY as $k => $q) {
            $ina = $q === $p ? null : Vykreslenie::hlava($D, $q);
            if ($ina && mb_strtolower(trim((string)$ina['h1'])) === mb_strtolower($h1)) return [$D, 'Rovnaký nadpis má stránka ' . Kontrola::nazovStranky($q, Zmena::sKonstantami($D)) . '. Každá stránka má mať iný nadpis.', []];
        }
        $auto = Vykreslenie::hlava_auto(Zmena::sKonstantami($D), $p) !== null;
        if ($auto && !empty($post['lede_auto'])) $lede = 'auto';
        else {
            $lede = Kontrola::text($post['lede'] ?? '', 400);
            if ($lede === '') $lede = null;
            elseif ($e = Kontrola::chybaTextu($lede, '„Veta pod nadpisom“', 20, 250)) return [$D, $e, []];
        }
        $foto = $h['foto'] ?? null; $var = [];
        [$nove, $e, $var] = Nahravky::fotky($post, $files, 'hlava_foto', 'hlava:' . $kod, 'hlavicka', $h1);
        if ($e) return [$D, $e, []];
        $vyber = is_string($post['hlavicka'] ?? null) ? $post['hlavicka'] : 'ponechat';
        if ($nove) $foto = Subory::naHlavicku($nove[0], $h1);
        elseif ($vyber === 'bez') $foto = null;
        elseif (isset($K['hlavicky'][$vyber])) $foto = $vyber;
        $X = $D;
        $X['texty']['stranky'][$p]['hlava'] = ['nad' => $nad, 'h1' => $h1, 'lede' => $lede, 'foto' => $foto];
        if (Pomocne::rovnake($X, $D)) return [$D, 'Vrch stránky je rovnaký ako na webe, nie je čo zmeniť.', []];
        return [$X, null, $var];
    }

    // ---------- albumy galérie ----------
    /** Albumy, ktoré majiteľ premenuje, odstráni a usporiada (staré albumy výstav a jeho nové; nie fotky predajne,
     *  letáky, grafika a obrázky na stránkach, tie majú pevné miesto). */
    public static function albumyMajitela(array $D): array
    {
        if (empty($D['galeria']['dalsie_albumy'])) return [];
        return array_values(array_filter($D['galeria']['albumy'], fn($a) => !in_array($a['id'], Vykreslenie::ALBUMY_PEVNE, true) && ($a['verejny'] ?? true) !== false));
    }

    private static function indexAlbumu(array $D, string $id): ?int
    {
        foreach ($D['galeria']['albumy'] as $i => $a) if ($a['id'] === $id) return in_array($id, Vykreslenie::ALBUMY_PEVNE, true) ? null : $i;
        return null;
    }

    private static function nazovAlbumu(array $post): array
    {
        $n = Kontrola::text($post['nadpis'] ?? '', 120);
        return [$n, Kontrola::chybaTextu($n, '„Názov albumu“', 3, 60)];
    }

    /** Nový album (zatiaľ bez fotiek; na webe sa ukáže s prvou fotkou). Vráti [$D, chyba, id]. */
    public static function albumNovy(array $D, array $post): array
    {
        if (empty($D['galeria']['dalsie_albumy'])) return [$D, self::VETA_NEPRIPRAVENE, null];
        [$n, $e] = self::nazovAlbumu($post);
        if ($e) return [$D, $e, null];
        foreach ($D['galeria']['albumy'] as $a) if (mb_strtolower($a['nadpis']) === mb_strtolower($n)) return [$D, 'Album s týmto názvom už je. Zvoľte iný názov.', null];
        $ids = array_column($D['galeria']['albumy'], 'id');
        $z = substr(Kontrola::slug($n), 0, 50); $id = $z; $i = 2;
        while (in_array($id, $ids, true) || in_array($id, Vykreslenie::ALBUMY_PEVNE, true)) $id = $z . '-' . $i++;
        if (count(self::albumyMajitela($D)) >= 30) return [$D, 'Albumov môže byť najviac 30. Najprv niektorý odstráňte.', null];
        $X = $D;
        $X['galeria']['albumy'][] = ['id' => $id, 'nadpis' => $n, 'fotky' => []];
        return [$X, null, $id];
    }

    /** Premenovanie, poradie (vyssie, nizsie) a odstránenie albumu majiteľa. */
    public static function album(array $D, string $ukon, string $id, array $post): array
    {
        $i = self::indexAlbumu($D, $id);
        if ($i === null || empty($D['galeria']['dalsie_albumy'])) return [$D, 'Album neexistuje.'];
        $X = $D;
        switch ($ukon) {
            case 'nazov':
                [$n, $e] = self::nazovAlbumu($post);
                if ($e) return [$D, $e];
                foreach ($D['galeria']['albumy'] as $j => $a) if ($j !== $i && mb_strtolower($a['nadpis']) === mb_strtolower($n)) return [$D, 'Album s týmto názvom už je. Zvoľte iný názov.'];
                if ($n === $D['galeria']['albumy'][$i]['nadpis']) return [$D, 'Názov je rovnaký ako na webe, nie je čo zmeniť.'];
                $X['galeria']['albumy'][$i]['nadpis'] = $n;
                return [$X, null];
            case 'zmazat':
                if (empty($post['potvrdit'])) return [$D, 'Zaškrtnite, že album chcete odstrániť aj s jeho fotkami.'];
                array_splice($X['galeria']['albumy'], $i, 1);
                return [$X, null];
            case 'vyssie': case 'nizsie':
                // posun medzi albumami majiteľa (pevné albumy ostávajú na svojom mieste)
                $moje = array_keys(array_filter($D['galeria']['albumy'], fn($a) => !in_array($a['id'], Vykreslenie::ALBUMY_PEVNE, true) && ($a['verejny'] ?? true) !== false));
                $k = array_search($i, $moje, true);
                $c = $ukon === 'vyssie' ? $k - 1 : $k + 1;
                if ($k === false || $c < 0 || $c >= count($moje)) return [$D, null];
                $j = $moje[$c];
                [$X['galeria']['albumy'][$i], $X['galeria']['albumy'][$j]] = [$X['galeria']['albumy'][$j], $X['galeria']['albumy'][$i]];
                return [$X, null];
        }
        return [$D, 'Neznámy úkon.'];
    }

    // ---------- služby na úvode a Vlastná doprava ----------
    /** Karty služieb na úvode (zoznam u[k][nazov|text] s poradím, alebo rovnako ako zoznam na stránke Služby) a Vlastná
     *  doprava (sd_nadpis, sd_text). Volá ho Obsah::texty, keď údaje tieto časti majú. */
    public static function sluzby(array $D, array $X, array $post): array
    {
        if (is_array($D['texty']['uvod_sluzby'] ?? null) && (isset($post['u']) || !empty($post['uvod_ako_sluzby']))) {
            if (!empty($post['uvod_ako_sluzby'])) $z = array_map(fn($s) => [$s[0], $s[1]], $X['texty']['sluzby']);
            else {
                $z = [];
                foreach (is_array($post['u'] ?? null) ? $post['u'] : [] as $r) {
                    if (!is_array($r) || !empty($r['zmazat'])) continue;
                    $t = Kontrola::text($r['nazov'] ?? '', 120); $d = Kontrola::text($r['text'] ?? '', 600);
                    if ($t === '' && $d === '') continue;
                    if ($e = Kontrola::chybaTextu($t, 'Nadpis karty na úvode', 3, 60)) return [$D, $e];
                    if ($e = Kontrola::chybaTextu(str_replace('{telefon}', 'x', $d), 'Text karty na úvode', 20, 300)) return [$D, $e];
                    $z[] = [$t, $d];
                }
            }
            if (count($z) < 3 || count($z) > 9) return [$D, 'Na úvode majú byť 3 až 9 kariet služieb (teraz ' . count($z) . ').'];
            $X['texty']['uvod_sluzby'] = $z;
        }
        $sd = $D['texty']['sluzby_doprava'] ?? null;
        if (is_array($sd) && (isset($post['sd_nadpis']) || isset($post['sd_text']))) {
            $n = Kontrola::text($post['sd_nadpis'] ?? '', 120); $t = Kontrola::text($post['sd_text'] ?? '', 800);
            if ($e = Kontrola::chybaTextu($n, '„Nadpis Vlastnej dopravy“', 3, 60)) return [$D, $e];
            if ($e = Kontrola::chybaTextu(str_replace(['[Doprava]', '[Časté otázky]'], 'x', $t), '„Text Vlastnej dopravy“', 30, 500)) return [$D, $e];
            $X['texty']['sluzby_doprava']['nadpis'] = $n; $X['texty']['sluzby_doprava']['text'] = $t;
        }
        return [$X, null];
    }

    // ---------- fotky na pevných miestach stránok ----------
    /** Fotka miesta, alebo null (miesto ešte nie je pripravené). */
    public static function fotkaMiesta(array $D, string $miesto): ?array
    {
        if (!isset(self::FOTKY[$miesto])) return null;
        $f = $miesto === 'sluzby-doprava' ? ($D['texty']['sluzby_doprava']['obr'] ?? null) : ($D['texty']['foto_stranok'][$miesto] ?? null);
        return is_array($f) ? $f : null;
    }

    /** Zapíše fotku miesta (nahratá v správe: tvar Subory::naGaleriu s popisom). */
    public static function zapisFotku(array $D, string $miesto, array $f): array
    {
        if (self::fotkaMiesta($D, $miesto) === null) return [$D, self::VETA_NEPRIPRAVENE];
        if ($miesto === 'sluzby-doprava') $D['texty']['sluzby_doprava']['obr'] = $f; else $D['texty']['foto_stranok'][$miesto] = $f;
        return [$D, null];
    }

    /** Popis pôvodnej fotky (alt z jej atribútov) pre novú fotku na tom istom mieste. */
    public static function popisMiesta(array $f): string
    {
        if (($f['zdroj'] ?? '') === 'sprava') return (string)($f['popis'] ?? '');
        foreach ($f['img'] ?? [] as $a) if (($a[0] ?? '') === 'alt') return (string)$a[1];
        return '';
    }

    /** Nová fotka na miesto z formulára (pole foto). */
    public static function fotka(array $D, string $miesto, array $post, array $files): array
    {
        $st = self::fotkaMiesta($D, $miesto);
        if ($st === null) return [$D, self::VETA_NEPRIPRAVENE, []];
        $popis = Kontrola::text($post['popis'] ?? '', 200);
        if ($popis === '') $popis = self::popisMiesta($st);
        if ($e = Kontrola::chybaTextu($popis, 'Popis fotky', 5, 160)) return [$D, $e, []];
        [$nove, $e, $var] = Nahravky::fotky($post, $files, 'foto', 'foto:' . $miesto, 'clanok', $popis);
        if ($e) return [$D, $e, []];
        if (!$nove) {
            if (($st['zdroj'] ?? '') === 'sprava' && $popis !== (string)($st['popis'] ?? '')) { $st['popis'] = $popis; return [...self::zapisFotku($D, $miesto, $st), []]; }
            return [$D, 'Nevybrali ste fotku.', []];
        }
        [$X, $e] = self::zapisFotku($D, $miesto, Subory::naGaleriu($nove[0], $popis, 'foto'));
        return [$X, $e, $var];
    }
}
