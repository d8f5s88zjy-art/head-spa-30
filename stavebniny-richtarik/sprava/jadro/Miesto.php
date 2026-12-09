<?php
// Miesta na fotky a súbory. Formulár ani odkaz nikdy neposiela cestu k súboru, len kľúč miesta zo zoznamu nižšie
// (a pri jednej fotke jej id). Kľúč sa vždy znova vyhľadá v pracovných údajoch; neznámy kľúč alebo položka, ktorá
// neexistuje, sa odmietne. Miesto hovorí: aký účel má fotka (Subory::UCELY), ako ho volá majiteľ, na ktorých stránkach
// sa ukazuje, kam sa po úprave vrátiť a ako sa zoznam fotiek číta a zapisuje do údajov.
//   galeria:<album>                  fotky albumu galérie
//   novinka:<id|nova>:fotky | pdf    fotky a PDF na konci stránky novinky
//   blok:<novinka>:<blok|nova>       fotky a PDF v časti stránky novinky (Fotky, Výrobky, PDF)
//   cast:<časť>:<blok|nova>          to isté v časti stránky (Akciový leták, leták Schiedel)
//   akcia:<id|nova>:letak | karta | pdf   fotka letáku, obrázok na karte a leták PDF akcie
//   akcia:<id|nova>:fotky            fotky tovaru na stránke akcie (akcie[].fotky)
//   hlavicka:akcia|novinka:<id|nova> veľká fotka hore nahratá v správe (hlavicka akcie alebo novinky; jedna fotka)
//   karta:novinka:<id>               vlastná fotka na malej karte novinky
//   cennik:pdf | letak               cenník akcií a leták na stránke Akcie (PDF)
//   hlava:<kód stránky>              veľká fotka hore hlavnej stránky (texty.stranky[stránka].hlava.foto; ObsahStranok::HLAVY)
//   foto:<miesto>                    fotka na pevnom mieste stránky (ObsahStranok::FOTKY: Kontakt, O nás, Doprava, Služby)
//   kat:<stránka>:hlava              veľká fotka hore stránky katalógu (katalog.stranky[].foto); kat:nova:hlava pri novej stránke
//   kat:<stránka>:<blok|nova>        fotky a PDF v časti stránky katalógu
//   kat:<stránka>:<blok|nova>:<výrobok|nova>   fotky a PDF výrobku v katalógu (účel vyrobok)
//   kat:<stránka>:<blok|nova>:<značka|nova>-foto | -logo   fotka a logo karty značky
//   znacky:pas                       nové logo v páse značiek na úvode (účel logo)
defined('SPRAVA') || exit;

final class Miesto
{
    const KLUC = '/\A[a-z]{3,10}(:[a-z0-9-]{1,80}){1,3}\z/';
    const ID_FOTKY = '/\A[a-z0-9-]{1,60}\z/';

    /** Miesto podľa kľúča, alebo null. Polia: kluc, druh, ucel (fotky), nazov (pre majiteľa), stranky ([cesta => názov]),
     *  spat ([obrazovka, parametre]), popis (zmena v Histórii), zoznam (true: fotky sa dajú meniť po jednej – hárok
     *  fotky), najviac (fotiek v zozname), fotky (false: miesto len na PDF). */
    public static function najdi(array $D, $kluc): ?array
    {
        if (!is_string($kluc) || !preg_match(self::KLUC, $kluc)) return null;
        $c = explode(':', $kluc);
        $m = ['kluc' => $kluc, 'druh' => $c[0], 'zoznam' => false, 'najviac' => 1, 'fotky' => true, 'stranky' => [], 'ucel' => 'clanok'];
        switch ($c[0]) {
            case 'galeria':
                if (count($c) !== 2) return null;
                foreach ($D['galeria']['albumy'] as $a) if ($a['id'] === $c[1]) {
                    $str = $a['id'] === 'letaky' ? ['letak.html' => 'Akciový leták'] : ($a['id'] === 'na-webe' ? ['kontakt.html' => 'Kontakt', 'sluzby.html' => 'Služby'] : ['galeria/index.html' => 'Galéria']);
                    // album majiteľa (staré albumy výstav a nové) sa upravuje na vlastnej obrazovke albumu
                    $moj = !in_array($a['id'], Vykreslenie::ALBUMY_PEVNE, true) && !empty($D['galeria']['dalsie_albumy']);
                    return ['ucel' => $a['id'] === 'letaky' ? 'letak' : (in_array($a['id'], ['grafika', 'na-webe'], true) ? 'grafika' : 'galeria'), 'nazov' => 'Galéria – ' . $a['nadpis'], 'album' => $a['id'], 'album_nadpis' => $a['nadpis'],
                            'stranky' => $str, 'spat' => $moj ? ['album', ['id' => $a['id']]] : ['galeria', []], 'popis' => 'Galéria', 'zoznam' => true, 'najviac' => $a['id'] === 'na-webe' ? count($a['fotky']) : 40] + $m;
                }
                return null;
            case 'novinka':
                if (count($c) !== 3 || !in_array($c[2], ['fotky', 'pdf'], true)) return null;
                $i = $c[1] === 'nova' ? null : Obsah::index($D, $c[1]);
                if ($c[1] !== 'nova' && $i === null) return null;
                $n = $i === null ? null : $D['novinky']['novinky'][$i];
                return ['nazov' => $n ? 'Novinka ' . $n['nazov'] : 'Nová novinka', 'novinka' => $c[1], 'stranky' => $n ? [$n['stranka'] => $n['nazov']] : [], 'spat' => ['novinka', ['id' => $c[1]]],
                        'popis' => $n ? 'Novinka: ' . $n['nazov'] : 'Nová novinka', 'zoznam' => $n !== null && $c[2] === 'fotky', 'najviac' => 12, 'fotky' => $c[2] === 'fotky'] + $m;
            case 'blok':
                if (count($c) !== 3 || !preg_match('/^([a-f0-9]{6}|nova)$/', $c[2])) return null;
                $i = Obsah::index($D, $c[1]);
                if ($i === null || !array_key_exists('bloky', $D['novinky']['novinky'][$i])) return null;
                $n = $D['novinky']['novinky'][$i];
                $j = $c[2] === 'nova' ? null : Obsah::indexBloku($n, $c[2]);
                if ($c[2] !== 'nova' && $j === null) return null;
                $typ = $j === null ? null : ($n['bloky'][$j]['typ'] ?? '');
                return ['nazov' => 'Novinka ' . $n['nazov'], 'novinka' => $c[1], 'blok' => $c[2], 'stranky' => [$n['stranka'] => $n['nazov']], 'spat' => ['blok', ['id' => $c[1], 'b' => $c[2]]],
                        'popis' => 'Novinka: ' . $n['nazov'], 'zoznam' => $typ === 'fotky', 'najviac' => Bloky::FOTIEK] + $m;
            case 'cast':
                if (count($c) !== 3 || !preg_match('/^([a-f0-9]{6}|nova)$/', $c[2])) return null;
                $x = Obsah::casti($D)[$c[1]] ?? null;
                if (!$x) return null;
                [$p, $o, $nz] = $x;
                $bl = Vykreslenie::cast($D, $p, $o)['bloky'] ?? [];
                $j = $c[2] === 'nova' ? null : Obsah::indexBloku(['bloky' => $bl], $c[2]);
                if ($c[2] !== 'nova' && $j === null) return null;
                $typ = $j === null ? null : ($bl[$j]['typ'] ?? '');
                return ['nazov' => $nz, 'cast' => $c[1], 'blok' => $c[2], 'stranka' => $p, 'oblast' => $o, 'stranky' => [$p => $nz], 'spat' => ['blok', ['cast' => $c[1], 'b' => $c[2]]],
                        'popis' => 'Časť stránky: ' . $nz, 'zoznam' => $typ === 'fotky' && $o !== 'kat-obr-571', 'najviac' => $o === 'kat-obr-571' ? 1 : Bloky::FOTIEK] + $m;
            case 'akcia':
                if (count($c) !== 3 || !in_array($c[2], ['letak', 'karta', 'pdf', 'fotky'], true)) return null;
                $i = $c[1] === 'nova' ? null : Ulohy::index($D, $c[1]);
                if ($c[1] !== 'nova' && $i === null) return null;
                $a = $i === null ? null : $D['akcie']['akcie'][$i];
                $str = $a && $a['stranka'] ? [$a['stranka'] => $a['nazov']] : [];
                // fotky tovaru: len akcia s vlastnou stránkou; po jednej (hárok fotky) sa menia fotky uloženej akcie
                if ($c[2] === 'fotky' && $a && !$a['stranka']) return null;
                return ['ucel' => $c[2] === 'karta' ? 'karta' : ($c[2] === 'fotky' ? 'clanok' : 'letak'), 'nazov' => $a ? 'Akcia ' . $a['nazov'] : 'Nová akcia', 'akcia' => $c[1], 'cast' => $c[2],
                        'stranky' => $str + ($c[2] === 'karta' ? ['akcie/index.html' => 'Akcie'] : []), 'spat' => ['akcia', ['id' => $c[1]]], 'popis' => $a ? 'Akcia: ' . $a['nazov'] : 'Nová akcia',
                        'fotky' => $c[2] !== 'pdf', 'zoznam' => $c[2] === 'fotky' && $a !== null, 'najviac' => $c[2] === 'fotky' ? Ulohy::FOTIEK : 1] + $m;
            case 'hlavicka':
                // veľká fotka hore akcie alebo novinky: miesto na jednu fotku; keď je nahratá v správe, dá sa na hárku fotky
                // vymeniť, opísať, odstrániť a označiť na nej, čo musí byť vždy vidieť (výrez pre telefón)
                if (count($c) !== 3 || !in_array($c[1], ['akcia', 'novinka'], true)) return null;
                if ($c[1] === 'akcia') {
                    $i = $c[2] === 'nova' ? null : Ulohy::index($D, $c[2]);
                    if ($c[2] !== 'nova' && ($i === null || !$D['akcie']['akcie'][$i]['stranka'])) return null;
                    $x = $i === null ? null : $D['akcie']['akcie'][$i];
                } else {
                    $i = Obsah::index($D, $c[2]);
                    if ($i === null) return null;
                    $x = $D['novinky']['novinky'][$i];
                }
                $kto = $c[1] === 'akcia' ? 'Akcia' : 'Novinka';
                return ['ucel' => 'hlavicka', 'nazov' => ($x ? "$kto " . $x['nazov'] : 'Nová akcia') . ' – veľká fotka hore', 'polozka' => $c[1], 'id' => $c[2], 'stranky' => $x ? [$x['stranka'] => $x['nazov']] : [],
                        'spat' => [$c[1], ['id' => $c[2]]], 'popis' => $x ? "$kto: " . $x['nazov'] : 'Nová akcia', 'zoznam' => $x !== null && self::jeNahrata($x['hlavicka'] ?? null)] + $m;
            case 'karta':
                if (count($c) !== 3 || $c[1] !== 'novinka') return null;
                $i = Obsah::index($D, $c[2]);
                if ($i === null) return null;
                $n = $D['novinky']['novinky'][$i];
                return ['ucel' => 'karta-novinka', 'nazov' => 'Novinka ' . $n['nazov'] . ' – malá karta', 'novinka' => $c[2], 'stranky' => ['novinky/index.html' => 'Novinky'], 'spat' => ['novinka', ['id' => $c[2]]],
                        'popis' => 'Novinka: ' . $n['nazov']] + $m;
            case 'hlava':
                // veľká fotka hore hlavnej stránky (jedna fotka; pripravené fotky a Bez fotky sú v úprave vrchu stránky)
                $p = ObsahStranok::HLAVY[$c[1]] ?? null;
                if (count($c) !== 2 || $p === null || ($hl = Vykreslenie::hlava($D, $p)) === null) return null;
                $nz = Kontrola::nazovStranky($p, Zmena::sKonstantami($D));
                return ['ucel' => 'hlavicka', 'nazov' => 'Stránka ' . $nz . ' – veľká fotka hore', 'stranka' => $p, 'stranky' => [$p => $nz], 'spat' => ['hlava', ['p' => $c[1]]],
                        'popis' => 'Vrch stránky ' . $nz, 'zoznam' => self::jeNahrata($hl['foto'] ?? null)] + $m;
            case 'foto':
                // fotka na pevnom mieste stránky: dá sa vymeniť a opísať (odstrániť nie, miesto na stránke ostáva)
                $x = ObsahStranok::FOTKY[$c[1]] ?? null;
                if (count($c) !== 2 || $x === null || ($f = ObsahStranok::fotkaMiesta($D, $c[1])) === null) return null;
                return ['nazov' => $x[2] . ' – ' . $x[0], 'stranka' => $x[1], 'miesto' => $c[1], 'stranky' => [$x[1] => $x[2]], 'spat' => ['fotky-stranok', []],
                        'popis' => 'Fotka na stránke ' . $x[2], 'zoznam' => ($f['zdroj'] ?? '') === 'sprava'] + $m;
            case 'kat':
                return self::kat($D, $c, $m);
            case 'znacky':
                if (count($c) !== 2 || $c[1] !== 'pas' || !is_array(Vykreslenie::katalog($D)['uvod']['znacky_pas'] ?? null)) return null;
                return ['ucel' => 'logo', 'nazov' => 'Pás značiek na úvode', 'stranky' => ['index.html' => 'Úvod'], 'spat' => ['kat-pas', []], 'popis' => 'Pás značiek na úvode'] + $m;
            case 'cennik':
                if (count($c) !== 2 || !in_array($c[1], ['pdf', 'letak'], true)) return null;
                return ['nazov' => $c[1] === 'pdf' ? 'Cenník akcií' : 'Leták na stránke Akcie', 'stranky' => ['akcie/index.html' => 'Akcie'], 'spat' => ['cennik', []], 'popis' => 'Cenník a letáky', 'fotky' => false] + $m;
        }
        return null;
    }

    /** Miesto na stránke katalógu (kat:<stránka>:…): veľká fotka hore, časť stránky, výrobok, fotka a logo karty značky. */
    private static function kat(array $D, array $c, array $m): ?array
    {
        if (count($c) < 3) return null;
        // nová stránka katalógu (sprievodca): len veľká fotka hore, kým stránka ešte nie je v údajoch
        if ($c[1] === 'nova') return count($c) === 3 && $c[2] === 'hlava' && Katalog::je($D)
            ? ['ucel' => 'hlavicka', 'cast' => 'hlava', 'kat' => 'nova', 'nazov' => 'Nová stránka katalógu – veľká fotka hore', 'popis' => 'Katalóg: nová stránka', 'spat' => ['kat-nova', []]] + $m : null;
        [, $s, $e] = Katalog::naUpravu($D, $c[1]);
        if ($e) return null;
        $nz = Bloky::bezTucneho(Katalog::nazov($s));
        $z = ['nazov' => 'Katalóg – ' . $nz, 'stranka' => $s['cesta'], 'kat' => $c[1], 'stranky' => [$s['cesta'] => $nz], 'popis' => 'Katalóg: ' . $nz] + $m;
        if ($c[2] === 'hlava') return count($c) === 3 ? ['ucel' => 'hlavicka', 'cast' => 'hlava', 'nazov' => $z['nazov'] . ' – veľká fotka hore', 'spat' => ['kat', ['id' => $c[1]]], 'zoznam' => self::jeNahrata($s['foto'] ?? null)] + $z : null;
        if (!preg_match('/\A([a-f0-9]{6}|nova)\z/', $c[2])) return null;
        [$j, $b] = $c[2] === 'nova' ? [null, null] : Katalog::blok($s, $c[2]);
        if ($c[2] !== 'nova' && $j === null) return null;
        if (count($c) === 3) return ['cast' => 'blok', 'blok' => $c[2], 'spat' => ['blok', ['kat' => $c[1], 'b' => $c[2]]], 'zoznam' => ($b['typ'] ?? '') === 'fotky', 'najviac' => Bloky::FOTIEK] + $z;
        if (preg_match('/\A(v[a-f0-9]{6}|nova)\z/', $c[3])) {
            if ($b !== null && ($b['typ'] ?? '') !== 'vyrobky') return null;
            $k = $c[3] === 'nova' || $b === null ? null : Katalog::polozka($b, $c[3]);
            if ($c[3] !== 'nova' && $k === null) return null;
            $vn = $k !== null ? Bloky::bezTucneho((string)($b['polozky'][$k]['nazov'] ?? '')) : '';
            return ['ucel' => 'vyrobok', 'cast' => 'vyrobok', 'blok' => $c[2], 'polozka' => $c[3], 'nazov' => $z['nazov'] . ($vn !== '' ? ' – ' . $vn : ''),
                    'spat' => ['kat-vyrobok', ['id' => $c[1], 'b' => $c[2], 'v' => $c[3]]], 'zoznam' => $k !== null, 'najviac' => Bloky::FOTIEK] + $z;
        }
        if (preg_match('/\A(z[a-f0-9]{6}|nova)-(foto|logo)\z/', $c[3], $mm)) {
            if ($b !== null && ($b['typ'] ?? '') !== 'znacky') return null;
            if ($mm[1] !== 'nova' && ($b === null || Katalog::polozka($b, $mm[1]) === null)) return null;
            return ['ucel' => $mm[2] === 'logo' ? 'logo' : 'vyrobok', 'cast' => 'znacka', 'blok' => $c[2], 'polozka' => $mm[1], 'spat' => ['kat-znacka', ['id' => $c[1], 'b' => $c[2], 'zn' => $mm[1]]]] + $z;
        }
        return null;
    }

    /** Fotky miesta na stránke katalógu a zápis nového zoznamu (verzia stránky sa zvýši). */
    private static function katFotky(array $D, array $m, ?array $nove = null): array
    {
        [$i, $s, $e] = Katalog::naUpravu($D, $m['kat']);
        if ($e) return $nove === null ? [] : [$D, $e];
        if ($m['cast'] === 'hlava') {
            if ($nove === null) return self::jeNahrata($s['foto'] ?? null) ? [$s['foto']] : [];
            $s['foto'] = $nove ? $nove[0] : null;   // po odstránení bez veľkej fotky hore
        } else {
            [$j, $b] = Katalog::blok($s, $m['blok']);
            $k = $j !== null && $m['cast'] === 'vyrobok' ? Katalog::polozka($b, $m['polozka']) : null;
            if ($m['cast'] === 'blok') {
                if ($nove === null) return $j === null ? [] : array_values($b['fotky'] ?? []);
                if ($j === null) return [$D, 'Táto časť stránky už neexistuje.'];
                if (!$nove) return [$D, 'V tejto časti stránky musí ostať aspoň jedna fotka. Ak ju na stránke nechcete, odstráňte celú časť.'];
                $s['bloky'][$j]['fotky'] = $nove;
            } elseif ($m['cast'] === 'vyrobok') {
                if ($nove === null) return $k === null ? [] : array_values($b['polozky'][$k]['fotky'] ?? []);
                if ($k === null) return [$D, 'Tento výrobok už neexistuje.'];
                $it = $b['polozky'][$k];
                $it['fotky'] = $nove;
                if (($it['druh'] ?? '') === 'dlazdica' && $nove) { $it['druh'] = 'karta'; unset($it['pozadie'], $it['logo']); }
                $s['bloky'][$j]['polozky'][$k] = $it;
            } else return $nove === null ? [] : [$D, 'Na tomto mieste sa fotky po jednej meniť nedajú.'];
        }
        $s['verzia'] = (int)($s['verzia'] ?? 0) + 1;
        $D['katalog']['stranky'][$i] = $s;
        return [$D, null];
    }

    /** Je to fotka nahratá v správe (objekt, nie názov pripravenej fotky)? */
    public static function jeNahrata($h): bool
    {
        return is_array($h) && ($h['zdroj'] ?? '') === 'sprava' && !empty($h['webp']);
    }

    /** Id fotky v zozname: uložené (galéria, fotky novinky), inak odvodené z cesty k súboru (fotky v častiach stránky id
     *  v údajoch nemajú; id sa nikdy nevykresľuje). */
    public static function idFotky(array $f): string
    {
        $id = $f['id'] ?? null;
        return is_string($id) && preg_match(self::ID_FOTKY, $id) ? $id : 'f' . substr(md5((string)($f['src'] ?? '')), 0, 8);
    }

    /** Fotky miesta so zoznamom, ako sú v údajoch (v poradí na webe). */
    public static function fotky(array $D, array $m): array
    {
        switch ($m['druh']) {
            case 'galeria': foreach ($D['galeria']['albumy'] as $a) if ($a['id'] === $m['album']) return array_values($a['fotky']); return [];
            case 'novinka': $i = Obsah::index($D, $m['novinka']); return $i === null ? [] : array_values($D['novinky']['novinky'][$i]['fotky'] ?? []);
            case 'blok':
                $i = Obsah::index($D, $m['novinka']); $j = $i === null ? null : Obsah::indexBloku($D['novinky']['novinky'][$i], $m['blok']);
                return $j === null ? [] : array_values($D['novinky']['novinky'][$i]['bloky'][$j]['fotky'] ?? []);
            case 'cast':
                $bl = Vykreslenie::cast($D, $m['stranka'], $m['oblast'])['bloky'] ?? []; $j = Obsah::indexBloku(['bloky' => $bl], $m['blok']);
                return $j === null ? [] : array_values($bl[$j]['fotky'] ?? []);
            case 'akcia':
                $i = Ulohy::index($D, $m['akcia']);
                return $i === null || ($m['cast'] ?? '') !== 'fotky' ? [] : array_values(array_filter((array)($D['akcie']['akcie'][$i]['fotky'] ?? []), 'is_array'));
            case 'hlavicka':
                $h = self::polozkaHlavicky($D, $m)['hlavicka'] ?? null;
                return self::jeNahrata($h) ? [$h] : [];
            case 'hlava':
                $h = Vykreslenie::hlava($D, $m['stranka'])['foto'] ?? null;
                return self::jeNahrata($h) ? [$h] : [];
            case 'foto':
                $f = ObsahStranok::fotkaMiesta($D, $m['miesto']);
                return $f && ($f['zdroj'] ?? '') === 'sprava' ? [$f] : [];
            case 'kat':
                return self::katFotky($D, $m);
        }
        return [];
    }

    /** Akcia alebo novinka, ktorej veľkú fotku hore miesto mení; null, keď už neexistuje. */
    private static function polozkaHlavicky(array $D, array $m): ?array
    {
        if ($m['polozka'] === 'akcia') { $i = Ulohy::index($D, $m['id']); return $i === null ? null : $D['akcie']['akcie'][$i]; }
        $i = Obsah::index($D, $m['id']);
        return $i === null ? null : $D['novinky']['novinky'][$i];
    }

    /** Zapíše zoznam fotiek miesta do údajov (počítadlo verzie novinky alebo časti stránky sa zvýši, karta novinky sa
     *  prispôsobí). Vráti [$D, chyba]. */
    private static function zapis(array $D, array $m, array $fotky): array
    {
        $fotky = array_values($fotky);
        switch ($m['druh']) {
            case 'galeria':
                foreach ($D['galeria']['albumy'] as $ai => $a) if ($a['id'] === $m['album']) {
                    // obrázky na stránkach (Zavolajte nám, Napíšte nám, hodiny) majú pevné miesto: dajú sa len vymeniť
                    if ($a['id'] === 'na-webe' && array_map([self::class, 'idFotky'], $fotky) !== array_map([self::class, 'idFotky'], $a['fotky'])) return [$D, 'Obrázky na stránkach sa dajú len vymeniť (ťuknite na obrázok a zvoľte Vymeniť).'];
                    // albumy grafiky (Letáky a bannery, Logo a firemná grafika) smú ostať prázdne: ich časť potom z webu zmizne celá
                    if (!in_array($a['id'], Obsah::ALBUMY_GRAFIKY, true) && !array_filter($fotky, fn($x) => $x['viditelna'] ?? true)) return [$D, 'V albume musí ostať aspoň jedna fotka.'];
                    $D['galeria']['albumy'][$ai]['fotky'] = $fotky;
                    return [$D, null];
                }
                return [$D, 'Album neexistuje.'];
            case 'novinka':
                $i = Obsah::index($D, $m['novinka']);
                if ($i === null) return [$D, 'Novinka neexistuje.'];
                $n = $D['novinky']['novinky'][$i];
                $n['fotky'] = $fotky;
                $D['novinky']['novinky'][$i] = self::kartaNovinky($n);
                $D['novinky']['novinky'][$i]['verzia']++;
                return [$D, null];
            case 'blok':
                $i = Obsah::index($D, $m['novinka']); $j = $i === null ? null : Obsah::indexBloku($D['novinky']['novinky'][$i], $m['blok']);
                if ($j === null) return [$D, 'Táto časť stránky už neexistuje.'];
                if (!$fotky) return [$D, 'V tejto časti stránky musí ostať aspoň jedna fotka. Ak ju na stránke nechcete, odstráňte celú časť.'];
                $n = $D['novinky']['novinky'][$i];
                $n['bloky'][$j]['fotky'] = $fotky;
                $D['novinky']['novinky'][$i] = self::kartaNovinky($n);
                $D['novinky']['novinky'][$i]['verzia']++;
                return [$D, null];
            case 'cast':
                $c = Vykreslenie::cast($D, $m['stranka'], $m['oblast']); $j = $c ? Obsah::indexBloku(['bloky' => $c['bloky']], $m['blok']) : null;
                if ($j === null) return [$D, 'Táto časť stránky už neexistuje.'];
                if (!$fotky) return [$D, 'V tejto časti stránky musí ostať aspoň jedna fotka. Ak ju na stránke nechcete, odstráňte celú časť.'];
                $c['bloky'][$j]['fotky'] = $fotky;
                $c['verzia'] = (int)($c['verzia'] ?? 0) + 1;
                $D['stranky'][$m['stranka']][$m['oblast']] = $c;
                return [$D, null];
            case 'akcia':
                $i = Ulohy::index($D, $m['akcia']);
                if ($i === null || ($m['cast'] ?? '') !== 'fotky') return [$D, 'Akcia neexistuje.'];
                $D['akcie']['akcie'][$i]['fotky'] = $fotky;   // akcia môže ostať bez fotiek tovaru
                $D['akcie']['akcie'][$i]['verzia']++;
                return [$D, null];
            case 'hlavicka':
                // jedna fotka; po odstránení je stránka bez veľkej fotky hore
                $k = $m['polozka'] === 'akcia' ? 'akcie' : 'novinky';
                $i = $m['polozka'] === 'akcia' ? Ulohy::index($D, $m['id']) : Obsah::index($D, $m['id']);
                if ($i === null) return [$D, $m['polozka'] === 'akcia' ? 'Akcia neexistuje.' : 'Novinka neexistuje.'];
                $D[$k][$k][$i]['hlavicka'] = $fotky ? $fotky[0] : null;
                $D[$k][$k][$i]['verzia']++;
                return [$D, null];
            case 'hlava':
                if (Vykreslenie::hlava($D, $m['stranka']) === null) return [$D, ObsahStranok::VETA_NEPRIPRAVENE];
                $D['texty']['stranky'][$m['stranka']]['hlava']['foto'] = $fotky ? $fotky[0] : null;   // po odstránení bez veľkej fotky
                return [$D, null];
            case 'foto':
                if (count($fotky) !== 1) return [$D, 'Táto fotka sa dá len vymeniť za inú. Miesto na stránke ostáva.'];
                return ObsahStranok::zapisFotku($D, $m['miesto'], $fotky[0]);
            case 'kat':
                return self::katFotky($D, $m, $fotky);
        }
        return [$D, 'Na tomto mieste sa fotky po jednej meniť nedajú.'];
    }

    /** Karta novinky s fotkou, ktorá už v novinke nie je (odstránená alebo vymenená), dostane prvú fotku novinky; bez
     *  fotiek ostane bez obrázka. Karta zo starého webu (img mimo img/s) sa nemení. */
    private static function kartaNovinky(array $n): array
    {
        $k = $n['karta'] ?? null;
        if (($k['druh'] ?? '') !== 'foto' || !empty($k['vlastna']) || !str_starts_with((string)($k['src'] ?? ''), 'img/s/')) return $n;
        $m = Obsah::fotkyKarty($n);
        if (!isset($m[$k['src']])) $n['karta'] = $m ? array_values($m)[0] : ['druh' => 'prazdna'];
        return $n;
    }

    private static function index(array $fotky, $id): ?int
    {
        if (!is_string($id) || !preg_match(self::ID_FOTKY, $id)) return null;
        foreach ($fotky as $i => $f) if (self::idFotky($f) === $id) return $i;
        return null;
    }

    /** Fotka z nahrávky (Subory::fotkaUcel) v tvare, aký má toto miesto v údajoch. */
    public static function doUdajov(array $m, array $o, string $popis): array
    {
        if ($m['druh'] === 'galeria') return Subory::naGaleriu($o, $popis, 'foto');
        if ($m['druh'] === 'novinka') return Subory::naGaleriu($o, $popis, 'sprava');
        if ($m['druh'] === 'hlavicka' || $m['druh'] === 'hlava' || ($m['druh'] === 'kat' && ($m['cast'] ?? '') === 'hlava')) return Subory::naHlavicku($o, $popis);
        if ($m['druh'] === 'foto') return Subory::naGaleriu($o, $popis, 'foto');
        return Bloky::fotkaBloku($o, $popis);
    }

    /** Predvolený popis novej fotky bez popisu: „<album alebo novinka> – fotka N“. */
    public static function popisNovej(array $m, int $n): string
    {
        return ($m['druh'] === 'galeria' ? $m['album_nadpis'] : preg_replace('/^(Novinka|Časť stránky:?) /u', '', $m['nazov'])) . ' – fotka ' . $n;
    }

    /** Popis fotky pre majiteľa (pole „Čo je na fotke“): popis, pri pôvodnej fotke bez popisu jej opis (alt). */
    public static function popisFotky(array $f): string
    {
        return Bloky::naFormular((string)($f['popis'] ?? ($f['alt'] ?? '')));
    }

    /** Pridá fotky ($nove: tvar Subory::fotkaUcel) s popismi ($popisy podľa poradia; prázdny = predvolený). V galérii
     *  idú na začiatok albumu (v poradí výberu), inde na koniec. Vráti [$D, chyba]. */
    public static function pridaj(array $D, array $m, array $nove, array $popisy = []): array
    {
        if (!$m['zoznam']) return [$D, 'Na toto miesto sa fotky takto pridať nedajú.'];
        $fotky = self::fotky($D, $m);
        if (count($fotky) + count($nove) > $m['najviac']) return [$D, $m['druh'] === 'galeria' ? 'Album môže mať najviac ' . $m['najviac'] . ' fotiek. Najprv niektorú odstráňte.' : 'Tu môže byť najviac ' . $m['najviac'] . ' fotiek.'];
        $pridane = [];
        foreach (array_values($nove) as $i => $o) {
            $p = Kontrola::text($popisy[$i] ?? '', 200);
            if ($p === '') $p = $m['druh'] === 'galeria' ? self::popisNovej($m, count($fotky) + count($nove) - $i) : '';
            elseif ($e = Kontrola::chybaTextu($p, 'Popis fotky', 2, 120)) return [$D, $e];
            // popis fotky galérie a novinky dostane typografiu pri vykreslení, popis fotky v časti stránky pri uložení
            $pridane[] = self::doUdajov($m, $o, $p === '' || in_array($m['druh'], ['galeria', 'novinka'], true) ? $p : Typografia::txt($p));
        }
        return self::zapis($D, $m, $m['druh'] === 'galeria' ? array_merge($pridane, $fotky) : array_merge($fotky, $pridane));
    }

    /** Vymení fotku za inú na tom istom mieste: poradie, popis, id a viditeľnosť ostávajú. Podmienka pôvodného obrázka
     *  (plati_pri: údaje, ktoré mal v obrázku) zaniká – nový obrázok nesie nové údaje. */
    public static function vymen(array $D, array $m, $id, array $o): array
    {
        $fotky = self::fotky($D, $m); $i = self::index($fotky, $id);
        if ($i === null) return [$D, 'Fotka neexistuje.'];
        $st = $fotky[$i];
        $n = self::doUdajov($m, $o, in_array($m['druh'], ['galeria', 'novinka', 'foto', 'hlava'], true) ? (string)($st['popis'] ?? '') : Bloky::bezTucneho(self::popisFotky($st)));
        if (isset($st['id'])) $n['id'] = $st['id'];
        if (array_key_exists('viditelna', $st)) $n['viditelna'] = $st['viditelna'];
        $fotky[$i] = $n;
        return self::zapis($D, $m, $fotky);
    }

    /** Zmení popis fotky („Čo je na fotke“). V galérii je povinný (čítajú ho nevidiaci a Google), inde môže byť prázdny. */
    public static function popis(array $D, array $m, $id, $popis): array
    {
        $fotky = self::fotky($D, $m); $i = self::index($fotky, $id);
        if ($i === null) return [$D, 'Fotka neexistuje.'];
        $f = $fotky[$i];
        if (in_array($m['druh'], ['galeria', 'novinka', 'foto', 'hlava'], true)) {
            $p = Kontrola::text($popis, 200);
            if ($p === (string)($f['popis'] ?? '')) return [$D, null];
            if ($m['druh'] === 'galeria' || $p !== '') { if ($e = Kontrola::chybaTextu($p, 'Popis fotky', $m['druh'] === 'galeria' ? 10 : 2, 120)) return [$D, $e . ($m['druh'] === 'galeria' ? ' Napíšte, čo je na fotke, napríklad „Palety tehál v areáli predajne“.' : '')]; }
            $f['popis'] = $p;
        } else {
            // fotka v časti stránky: nahratá má popis pod fotkou, pôvodná popis pod fotkou alebo opis obrázka (ako Bloky::zFormulara)
            $pole = ($f['zdroj'] ?? '') === 'sprava' || isset($f['popis']) ? 'popis' : 'alt';
            $tucne = $pole === 'popis' && ($f['zdroj'] ?? '') !== 'sprava';
            [$p, $e] = Bloky::pole(is_string($popis) ? $popis : '', isset($f[$pole]) ? (string)$f[$pole] : null, 'Popis fotky', 0, Bloky::POLOZKA, $tucne);
            if ($e) return [$D, $e];
            $stary = isset($f[$pole]) ? (string)$f[$pole] : null;
            if ($p === $stary) return [$D, null];
            if ($pole === 'popis' && ($f['zdroj'] ?? '') !== 'sprava' && $p === '') unset($f['popis']); else $f[$pole] = $p;
            if ($pole === 'popis' && ($f['zdroj'] ?? '') !== 'sprava' && $p !== '')
                foreach (['alt', 'cap'] as $k) if (isset($f[$k]) && $stary !== null && $f[$k] === Bloky::naFormular($stary)) $f[$k] = Bloky::naFormular($p);
        }
        $fotky[$i] = $f;
        return self::zapis($D, $m, $fotky);
    }

    /** Posunie fotku o jedno miesto dopredu (-1) alebo dozadu (+1). */
    public static function posun(array $D, array $m, $id, int $smer): array
    {
        $fotky = self::fotky($D, $m); $i = self::index($fotky, $id);
        if ($i === null) return [$D, 'Fotka neexistuje.'];
        $k = $i + ($smer < 0 ? -1 : 1);
        if ($k < 0 || $k >= count($fotky)) return [$D, null];
        [$fotky[$i], $fotky[$k]] = [$fotky[$k], $fotky[$i]];
        return self::zapis($D, $m, $fotky);
    }

    /** Odstráni fotku z údajov. Súbor na hostingu ostáva, kým ho potrebuje niektorá záloha (Vrátiť v Histórii). */
    public static function zmaz(array $D, array $m, $id): array
    {
        $fotky = self::fotky($D, $m); $i = self::index($fotky, $id);
        if ($i === null) return [$D, 'Fotka neexistuje.'];
        array_splice($fotky, $i, 1);
        return self::zapis($D, $m, $fotky);
    }

    /** Skryje alebo zobrazí fotku albumu galérie (ostáva v správe). */
    public static function viditelnost(array $D, array $m, $id, bool $vid): array
    {
        if ($m['druh'] !== 'galeria') return [$D, 'Túto fotku možno len odstrániť.'];
        if ($m['album'] === 'na-webe') return [$D, 'Obrázky na stránkach sa dajú len vymeniť (ťuknite na obrázok a zvoľte Vymeniť).'];
        $fotky = self::fotky($D, $m); $i = self::index($fotky, $id);
        if ($i === null) return [$D, 'Fotka neexistuje.'];
        $fotky[$i]['viditelna'] = $vid;
        return self::zapis($D, $m, $fotky);
    }

    /** Orezáva web túto fotku? Len vtedy má zmysel označiť, čo na nej musí byť vždy vidieť: dlaždica v albume fotiek
     *  galérie (nie letáky a grafika, tie sú celé) a fotka s výrezmi (pre telefón, na kartu). */
    public static function maStred(array $m, array $f): bool
    {
        if (($f['zdroj'] ?? '') === 'stary-web') return false;   // stará fotka výstavy: web ju ukazuje celú v starom tvare
        return ($m['druh'] === 'galeria' && !in_array($m['album'], Obsah::ALBUMY_GRAFIKY, true)) || !empty($f['vyrezy']);
    }

    /** Najdôležitejšie miesto fotky (čo musí byť vždy vidieť): $x a $y od 0 do 100. Fotka s výrezmi (nahratá v správe)
     *  dostane nové výrezy okolo tohto miesta. */
    public static function stred(array $D, array $m, $id, $x, $y): array
    {
        $fotky = self::fotky($D, $m); $i = self::index($fotky, $id);
        if ($i === null) return [$D, 'Fotka neexistuje.'];
        if (!self::maStred($m, $fotky[$i])) return [$D, 'Túto fotku web neorezáva, ukazuje ju celú.'];
        $pos = Subory::posText($x, $y);
        if ($pos === null) return [$D, 'Miesto na fotke sa nepodarilo prečítať. Skúste to znova.'];
        if (($fotky[$i]['pos'] ?? '') === $pos) return [$D, null];
        $fotky[$i]['pos'] = $pos;
        if (!empty($fotky[$i]['vyrezy']) && ($fotky[$i]['zdroj'] ?? '') === 'sprava' && isset(Subory::UCELY[$fotky[$i]['ucel'] ?? ''])) {
            $v = Subory::variantZoSuboru((string)$fotky[$i]['velka'], $fotky[$i]['ucel'], $pos, '', true);
            if (is_string($v)) return [$D, $v];
            $fotky[$i]['vyrezy'] = $v['vyrezy'] ?? [];
        }
        return self::zapis($D, $m, $fotky);
    }

    /** Obrázok do správy (náhľad): najmenší súbor fotky. */
    public static function nahlad(array $f): string
    {
        if (!empty($f['webp'][0][1])) return (string)$f['webp'][0][1];
        if (!empty($f['sirky'][0][1])) return (string)$f['sirky'][0][1];
        return (string)($f['src'] ?? '');
    }
}
