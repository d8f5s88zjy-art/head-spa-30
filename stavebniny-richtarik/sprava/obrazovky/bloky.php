<?php
// Obsah stránky novinky v častiach (v údajoch bloky, schéma 2): zoznam častí na obrazovke novinky (Ceny na tejto stránke,
// Obsah stránky s malými náhľadmi, ↑ ↓, Pridať) a obrazovka jednej časti (cenník, nadpis, text, zoznam, fotky, PDF,
// tabuľka, výrobky). Jedna časť = jeden malý formulár (ďaleko pod limitom polí servera max_input_vars) s dvoma tlačidlami:
// Pozrieť a zverejniť (uloží do rozpracovanej zmeny a otvorí náhľad) a Uložiť a zmeniť ešte niečo (uloží a vráti na
// novinku). Na web až po ťuknutí Zverejniť. Cesty k obrázkom a PDF formulár nikdy neposiela (Bloky::zFormulara).
defined('SPRAVA') || exit;

/** Znak druhu časti stránky do malého náhľadu v zozname (časť bez fotky). */
const ZNAKY_CASTI = ['cennik' => '€', 'nadpis' => 'Aa', 'text' => '¶', 'zoznam' => '•', 'fotky' => '▣', 'pdf' => 'PDF', 'tabulka' => '▦', 'vyrobky' => '▤'];

/** Malý náhľad časti stránky v zozname: fotka ($src od koreňa webu), inak znak druhu časti. */
function nahlad_casti(?string $src, string $znak): string
{
    return $src !== null && $src !== ''
        ? '<img class="nahlad-casti" src="../' . Ui::e($src) . '" alt="" width="56" height="56" loading="lazy">'
        : '<span class="nahlad-casti" aria-hidden="true">' . Ui::e($znak) . '</span>';
}

/** Prvá fotka časti stránky (Fotky, Výrobky) na malý náhľad v zozname; null = časť bez fotky. */
function fotka_casti(array $b): ?string
{
    $f = is_array($b['fotky'][0] ?? null) ? $b['fotky'][0] : null;
    if (!$f) foreach ($b['polozky'] ?? [] as $v) if (is_array($v) && is_array($v['fotky'][0] ?? null)) { $f = $v['fotky'][0]; break; }
    if (!$f) return null;
    $src = Miesto::nahlad($f);
    return preg_match(Bloky::CESTA, $src) && !preg_match('/\.(pdf|doc|mp4)\z/', $src) ? $src : null;
}

/** Riadok zoznamu častí stránky: malý náhľad, druh časti a jednoriadkový súhrn; $posun = tlačidlá ↑ ↓ (hotové HTML). */
function riadok_casti(array $b, string $url, string $posun = ''): string
{
    [$druh, $zvysok] = array_pad(explode(' · ', Bloky::suhrn($b), 2), 2, '');
    if (($b['typ'] ?? '') === 'text' && $zvysok !== '') $zvysok = '„' . $zvysok . '“';   // začiatok textu v úvodzovkách
    return '<li><a class="riadok s-nahladom" href="' . Ui::e($url) . '">' . nahlad_casti(fotka_casti($b), ZNAKY_CASTI[$b['typ'] ?? ''] ?? '') . '<span class="txt"><b>' . Ui::e($druh) . '</b><small>' . Ui::e($zvysok) . '</small></span></a>'
         . ($posun !== '' ? '<div class="posun">' . $posun . '</div>' : '') . '</li>';
}

/** Tlačidlá „Pridať“: nová časť stránky daného druhu (ide na koniec obsahu). $form: id formulára obrazovky, ktorý
 *  tlačidlá odošlú s poľom pridat (tretí krok novej novinky: najprv sa uloží, čo je na obrazovke rozpísané). */
function pridat_cast(array $kto, array $druhy, string $s, string $form = ''): string
{
    $h = '<div class="pridat"><b>Pridať:</b>';
    foreach ($druhy as $t)
        $h .= $form !== '' ? '<button class="tl maly" type="submit" form="' . Ui::e($form) . '" name="pridat" value="' . Ui::e($t) . '">' . Ui::e(Bloky::NAZVY[$t]) . '</button>'
                           : Ui::tlacidlo('blok-pridat', Bloky::NAZVY[$t], 'maly', $kto + ['typ' => $t], $s);
    return $h . '</div>';
}

/** Obsah stránky novinky na jej obrazovke (mimo hlavného formulára: má vlastné tlačidlá): „Ceny na tejto stránke“
 *  a zoznam častí stránky s malým náhľadom a súhrnom, ↑ ↓ a Pridať (hore; pri dlhšom zozname aj dole). Text, fotky
 *  a PDF na konci stránky (novinky pridané v správe skôr a doplnky starých) sú posledný riadok zoznamu, kým niečo
 *  obsahujú. $sprievodca: id formulára tretieho kroku novej novinky (časť Ceny tu nie je, cenník sa píše priamo na
 *  obrazovke, kým ho novinka nemá, a tlačidlá Pridať odosielajú formulár kroku). */
function zoznam_blokov(array $n, string $sprievodca = ''): string
{
    $url = fn(array $b) => Ui::url('blok', ['id' => $n['id'], 'b' => $b['id']]);
    $q = fn(array $b) => ['id' => $n['id'], 'b' => $b['id'], 'verzia' => $n['verzia']];
    $vid = array_values(array_filter($n['bloky'], fn($b) => ($b['typ'] ?? '') !== 'medzera' && isset(Bloky::NAZVY[$b['typ'] ?? ''])));
    $h = '';
    $ceny = array_values(array_filter($vid, [Bloky::class, 'maCenu']));
    if ($ceny && $sprievodca === '') {
        $h .= '<h2 id="ceny">Ceny na tejto stránke</h2><p class="pomocka">Tu zmeníte ceny, ktoré sú na stránke tejto novinky.</p><ul class="zoznam bloky">';
        foreach ($ceny as $b) $h .= '<li><a class="riadok" href="' . Ui::e($url($b)) . '"><b>' . Ui::e(Bloky::suhrnCeny($b)) . '</b></a><a class="tl maly" href="' . Ui::e($url($b)) . '">Upraviť</a></li>';
        $h .= '</ul>';
    }
    $koniec = Obsah::maKoniec($n);
    $maCennik = (bool)array_filter($vid, fn($b) => $b['typ'] === 'cennik');
    $pridat = pridat_cast(['id' => $n['id']], $sprievodca !== '' && !$maCennik ? array_values(array_diff(Bloky::NOVE, ['cennik'])) : Bloky::NOVE, 'novinka', $sprievodca);
    $h .= '<h2 id="obsah-stranky">Obsah stránky</h2>';
    if (!$vid && !$koniec) return $h . '<p class="pomocka">Stránka zatiaľ nemá ďalší obsah. Pridajte ' . ($sprievodca !== '' ? '' : 'cenník, ') . 'text, fotky, nadpis, zoznam alebo PDF.</p>' . $pridat;
    $h .= '<p class="pomocka">Poradie je poradie na stránke. Ťuknite na časť, ktorú chcete zmeniť. Nová časť sa pridá na koniec, posuniete ju šípkami ↑ ↓.</p>' . $pridat . '<ul class="zoznam bloky">';
    foreach ($vid as $j => $b)
        $h .= riadok_casti($b, $url($b), ($j > 0 ? Ui::tlacidlo('blok-vyssie', '↑', 'maly', $q($b), 'novinka') : '') . ($j < count($vid) - 1 ? Ui::tlacidlo('blok-nizsie', '↓', 'maly', $q($b), 'novinka') : ''));
    if ($koniec) $h .= riadok_konca($n);
    return $h . '</ul>' . (count($vid) > 5 ? $pridat : '');
}

/** Hodnota poľa formulára bloku: po chybe to, čo majiteľ napísal ($P = odoslaný formulár), inak uložená hodnota. */
function bf(?array $P, array $cesta, $ulozene): string
{
    if ($P !== null) {
        $v = $P;
        foreach ($cesta as $k) $v = is_array($v) && array_key_exists($k, $v) ? $v[$k] : null;
        return is_string($v) ? $v : '';
    }
    // uložená hodnota: hviezdička, ktorá má na webe ostať hviezdičkou, je v údajoch ako \* (Bloky::hviezdicky)
    return is_string($ulozene) ? Bloky::naFormular($ulozene) : '';
}

/** Zaškrtnuté „Odstrániť“ po chybe. */
function bf_zmazat(?array $P, array $cesta): bool
{
    $v = $P;
    foreach ($cesta as $k) $v = is_array($v) && array_key_exists($k, $v) ? $v[$k] : null;
    return !empty($v);
}

/** Kľúče riadkov v poradí: po chybe z formulára (poradie[]), inak uložené riadky r0, r1, … a jeden prázdny n0. */
function bf_poradie(?array $P, array $zoznam, bool $novy = true): array
{
    if ($P !== null) {
        $von = [];
        foreach ((array)($P['poradie'] ?? []) as $k) if (is_string($k) && preg_match('/^[rn]\d{1,4}$/', $k) && !in_array($k, $von, true) && ($k[0] === 'n' || isset($zoznam[(int)substr($k, 1)]))) $von[] = $k;
        return $von;
    }
    $von = array_map(fn($i) => "r$i", array_keys(array_values($zoznam)));
    if ($novy) $von[] = 'n0';
    return $von;
}

/** Ďalšie voľné číslo nového riadka (n1, n2, … pre tlačidlo „+“). */
function bf_dalsi(array $kluce): int
{
    $m = 0;
    foreach ($kluce as $k) if (is_string($k) && $k[0] === 'n') $m = max($m, (int)substr($k, 1) + 1);
    return max(1, $m);
}

/** Ovládanie riadka: ↑ ↓ (posúva sprava.js) a Odstrániť (zaškrtávacie pole, funguje aj bez JS). */
function bf_tlacidla(string $meno, bool $zmazat, string $co = 'Odstrániť'): string
{
    return '<div class="riadok-tl"><button type="button" class="tl maly" data-hore aria-label="Posunúť vyššie">↑</button><button type="button" class="tl maly" data-dole aria-label="Posunúť nižšie">↓</button>'
         . '<label class="prepinac maly"><input type="checkbox" name="' . Ui::e($meno) . '" value="1" data-zmazat' . ($zmazat ? ' checked' : '') . '> <span>' . Ui::e($co) . '</span></label></div>';
}

/** Zoznam riadkov s tlačidlom „+“: vzor nového riadka je v <template> (kľúč __N__ dostane sprava.js číslo n1, n2, …). */
function bf_zoznam(string $id, array $riadky, string $vzor, int $dalsi, string $pridat, string $kluc = '__N__'): string
{
    return '<div class="riadky-bloku" id="' . Ui::e($id) . '" data-dalsi="' . $dalsi . '"><template data-kluc="' . $kluc . '">' . $vzor . '</template>' . implode('', $riadky) . '</div>'
         . '<button type="button" class="tl maly pridaj" data-pridaj="' . Ui::e($id) . '">' . Ui::e($pridat) . '</button>';
}

/** Fotka v bloku alebo vo výrobku: náhľad, popis, ↑ ↓ Odstrániť. $meno = predpona mien polí, napr. f[r3]. */
function bf_foto(string $k, string $meno, array $foto, string $popis, bool $zmazat, string $pole = 'Popis pod fotkou', bool $poradie = true): string
{
    $src = ($foto['zdroj'] ?? '') === 'sprava' && !empty($foto['webp'][0][1]) ? $foto['webp'][0][1] : (string)($foto['src'] ?? '');
    return '<div class="blok-riadok foto' . ($zmazat ? ' zmazany' : '') . '" data-riadok>' . ($poradie ? '<input type="hidden" name="poradie[]" value="' . Ui::e($k) . '">' : '')
         . '<img src="../' . Ui::e($src) . '" alt="" width="96" height="72" loading="lazy"><label class="pole"><span>' . Ui::e($pole) . '</span><input name="' . Ui::e($meno) . '[popis]" value="' . Ui::e($popis) . '"></label>'
         . bf_tlacidla($meno . '[zmazat]', $zmazat, 'Odstrániť fotku') . '</div>';
}

/** Odkaz na PDF: text, odkaz na súbor (dokument mimo webu, napr. PDF u výrobcu, sa otvára celou adresou), ↑ ↓ Odstrániť. */
function bf_pdf(string $k, string $meno, array $p, string $text, bool $zmazat, bool $poradie = true): string
{
    return '<div class="blok-riadok' . ($zmazat ? ' zmazany' : '') . '" data-riadok>' . ($poradie ? '<input type="hidden" name="poradie[]" value="' . Ui::e($k) . '">' : '')
         . '<label class="pole"><span>Text odkazu</span><input name="' . Ui::e($meno) . '[text]" value="' . Ui::e($text) . '"></label>'
         . '<p class="odkazy"><a href="' . Ui::e((Bloky::jeUrl($p['subor'] ?? null) ? '' : '../') . ($p['subor'] ?? '')) . '" target="_blank" rel="noopener">Otvoriť PDF ↗</a></p>' . bf_tlacidla($meno . '[zmazat]', $zmazat) . '</div>';
}

/** Polia výrobku (v zozname blokov Výrobky). */
function bf_vyrobok(string $k, ?array $s, ?array $P, bool $clanok, string $miesto = ''): string
{
    $c = fn(array $x, $d) => bf($P, array_merge(['v', $k], $x), $d);
    $nazov = $c(['nazov'], (string)($s['nazov'] ?? ''));
    $zm = bf_zmazat($P, ['v', $k, 'zmazat']);
    $h = '<details class="blok-riadok vyrobok' . ($zm ? ' zmazany' : '') . '" data-riadok' . ($s === null ? ' open' : '') . '><summary>' . Ui::e($nazov !== '' ? Bloky::bezTucneho($nazov) : ($s === null ? 'Nový výrobok' : 'Výrobok bez názvu')) . '</summary>'
       . '<input type="hidden" name="poradie[]" value="' . Ui::e($k) . '">'
       . '<label class="pole"><span>Názov</span><input name="v[' . $k . '][nazov]" value="' . Ui::e($nazov) . '"></label>'
       . '<label class="pole"><span>Text</span><textarea name="v[' . $k . '][text]" rows="4">' . Ui::e($c(['text'], implode("\n\n", array_map(fn($t) => (string)($t['t'] ?? ''), $s['texty'] ?? [])))) . '</textarea><small>Odseky oddeľte prázdnym riadkom.</small></label>'
       . '<label class="pole"><span>Zoznam v bodoch (nepovinné)</span><textarea name="v[' . $k . '][zoznam]" rows="3">' . Ui::e($c(['zoznam'], implode("\n", $s['zoznam'] ?? []))) . '</textarea><small>Každá položka na nový riadok.</small></label>';
    // parametre: riadky Názov / Hodnota
    $par = $s['parametre'] ?? [];
    $kluce = $P !== null ? array_values(array_filter(array_keys((array)($P['v'][$k]['par'] ?? [])), fn($x) => is_string($x) && preg_match('/^[rn]\d{1,3}$/', $x))) : array_merge(array_map(fn($i) => "r$i", array_keys($par)), $par ? [] : ['n0']);   // prázdny riadok len výrobku bez parametrov (ďalší pridá „+“)
    $riadok = fn(string $j, string $n, string $hod, bool $z) => '<div class="blok-riadok param' . ($z ? ' zmazany' : '') . '" data-riadok><div class="dva-stlpce"><label class="pole"><span>Parameter</span><input name="v[' . $k . '][par][' . $j . '][n]" value="' . Ui::e($n) . '"></label>'
        . '<label class="pole"><span>Hodnota</span><input name="v[' . $k . '][par][' . $j . '][h]" value="' . Ui::e($hod) . '"></label></div>' . bf_tlacidla("v[$k][par][$j][zmazat]", $z) . '</div>';
    $rows = [];
    foreach ($kluce as $j) {
        $sv = preg_match('/^r(\d+)$/', $j, $m) ? ($par[(int)$m[1]] ?? null) : null;
        $rows[] = $riadok($j, $c(['par', $j, 'n'], (string)($sv[0] ?? '')), $c(['par', $j, 'h'], (string)($sv[1] ?? '')), bf_zmazat($P, ['v', $k, 'par', $j, 'zmazat']));
    }
    $h .= '<fieldset class="tabulka"><legend>Parametre (nepovinné)</legend><p class="pomocka">Prázdna hodnota sa na webe ukáže ako „neuvedené“.</p>'
        . bf_zoznam("par-$k", $rows, $riadok('__P__', '', '', false), bf_dalsi($kluce), '+ Ďalší parameter', '__P__') . '</fieldset>';
    // fotky a PDF výrobku (len uložené: posunúť, popis, odstrániť); nová fotka nižšie
    if ($s !== null && !empty($s['fotky'])) {
        $h .= '<fieldset class="tabulka"><legend>Fotky</legend><div class="riadky-bloku">';
        $poradieF = $P !== null ? array_keys((array)($P['v'][$k]['f'] ?? [])) : array_map(fn($i) => "r$i", array_keys($s['fotky']));
        $hotove = [];
        foreach (array_merge($poradieF, array_map(fn($i) => "r$i", array_keys($s['fotky']))) as $j) {
            if (!is_string($j) || !preg_match('/^r(\d+)$/', $j, $m) || !isset($s['fotky'][(int)$m[1]]) || isset($hotove[$j])) continue;
            $hotove[$j] = 1; $fo = $s['fotky'][(int)$m[1]];
            $pole = ($fo['zdroj'] ?? '') === 'sprava' || $clanok ? 'popis' : 'alt';
            $h .= bf_foto($j, "v[$k][f][$j]", $fo, $c(['f', $j, 'popis'], (string)($fo[$pole] ?? '')), bf_zmazat($P, ['v', $k, 'f', $j, 'zmazat']), $clanok ? 'Popis pod fotkou' : 'Popis fotky', false);
        }
        $h .= '</div></fieldset>';
    }
    if ($s !== null && !empty($s['pdf'])) {
        $h .= '<fieldset class="tabulka"><legend>PDF</legend><div class="riadky-bloku">';
        foreach ($s['pdf'] as $j => $p) $h .= bf_pdf("r$j", "v[$k][pdf][r$j]", $p, $c(['pdf', "r$j", 'text'], (string)($p['text'] ?? '')), bf_zmazat($P, ['v', $k, 'pdf', "r$j", 'zmazat']), false);
        $h .= '</div></fieldset>';
    }
    $h .= Ui::fotka('vf[' . $k . ']', $miesto, ['nadpis' => 'Pridať fotku k výrobku'])
        . bf_tlacidla("v[$k][zmazat]", $zm, 'Odstrániť výrobok');
    return $h . '</details>';
}

/** Formulár jedného bloku. $n = novinka, alebo časť stránky (['cast' => id, 'verzia' => …, 'oblast' => …]); $b = blok
 *  v údajoch (pri novom len ['typ' => …]); $P = odoslaný formulár po chybe. */
function formular_bloku(array $n, array $b, string $bid, ?array $P): string
{
    $typ = $b['typ'];
    $kto = isset($n['kat']) ? ['kat' => $n['kat']] : (isset($n['cast']) ? ['cast' => $n['cast']] : ['id' => $n['id']]);
    $miesto = (isset($n['kat']) ? 'kat:' . $n['kat'] : (isset($n['cast']) ? 'cast:' . $n['cast'] : 'blok:' . $n['id'])) . ':' . $bid;   // kľúč miesta na fotky a PDF (Miesto)
    $q = $kto + ['b' => $bid] + ($bid === 'nova' ? ['typ' => $typ] : []);
    $h = '<form id="f-cast" method="post" action="' . Ui::e(Ui::url('blok', $q)) . '" enctype="multipart/form-data" class="blok">' . Ui::csrf()
       . '<input type="hidden" name="a" value="blok-ulozit"><input type="hidden" name="' . key($kto) . '" value="' . Ui::e(current($kto)) . '"><input type="hidden" name="b" value="' . Ui::e($bid) . '">'
       . ($bid === 'nova' ? '<input type="hidden" name="typ" value="' . Ui::e($typ) . '">' : '') . '<input type="hidden" name="verzia" value="' . (int)$n['verzia'] . '">';
    $pole = fn(string $meno, string $nadpis, string $hodnota, string $navyse = '', string $pomoc = '') => '<label class="pole"><span>' . Ui::e($nadpis) . '</span><input name="' . $meno . '" value="' . Ui::e($hodnota) . '"' . $navyse . '>' . ($pomoc !== '' ? '<small>' . Ui::e($pomoc) . '</small>' : '') . '</label>';
    switch ($typ) {
        case 'cennik':
            // riadky sú prvé (zmena ceny je najčastejšia úprava); nový cenník má tri prázdne riadky
            $st = $b['polozky'] ?? [];
            $kl = bf_poradie($P, $st);
            if ($P === null && !$st) $kl = ['n0', 'n1', 'n2'];
            $rows = [];
            foreach ($kl as $k) {
                $s = $k[0] === 'r' ? ($st[(int)substr($k, 1)] ?? []) : [];
                $rows[] = ['k' => $k, 'nazov' => bf($P, ['r', $k, 'nazov'], $s['nazov'] ?? ''), 'pozn' => bf($P, ['r', $k, 'pozn'], $s['pozn'] ?? ''), 'cena' => bf($P, ['r', $k, 'cena'], $s['cena'] ?? ''), 'zmazat' => bf_zmazat($P, ['r', $k, 'zmazat'])];
            }
            $h .= '<p class="pomocka">' . Ui::e(Bloky::VETA_CENA) . ' Prázdny riadok sa vynechá. Šípky ↑ ↓ posunú riadok.</p>'
                . Ui::cennik('riadky', 'r', $rows, ['mena' => ['nazov' => 'nazov', 'pozn' => 'pozn', 'cena' => 'cena'], 'ovladanie' => true])
                . $pole('nadpis', 'Nadpis cenníka (nepovinné)', bf($P, ['nadpis'], $b['nadpis'] ?? ''), ' data-pocitadlo data-max="' . Bloky::NADPIS . '" placeholder="napr. Cenník dlažby"')
                . $pole('podnadpis', 'Malý text vedľa nadpisu (nepovinné)', bf($P, ['podnadpis'], $b['podnadpis'] ?? ''), ' placeholder="napr. ceny za vrece"')
                . '<label class="pole"><span>Poznámka pod cenníkom (nepovinné)</span><textarea name="poznamka" rows="2" data-pocitadlo data-max="' . Bloky::POLOZKA . '">' . Ui::e(bf($P, ['poznamka'], $b['poznamka'] ?? '')) . '</textarea><small>Napríklad: Z cien je už odrátaná 5 % zľava pri platbe v hotovosti.</small></label>';
            break;
        case 'nadpis':
            $vel = (int)bf($P, ['velkost'], (string)($b['velkost'] ?? 2));
            $h .= $pole('text', 'Nadpis', bf($P, ['text'], $b['text'] ?? ''), ' required data-pocitadlo data-max="' . Bloky::NADPIS . '"')
                . '<fieldset class="pole"><legend>Veľkosť</legend><div class="cipy">';
            foreach ([1 => 'Veľký', 2 => 'Stredný', 3 => 'Malý'] as $k => $nz) $h .= '<label class="cip"><input type="radio" name="velkost" value="' . $k . '"' . ($vel === $k ? ' checked' : '') . '><span>' . $nz . '</span></label>';
            $h .= '</div></fieldset>' . $pole('podnadpis', 'Malý text vedľa nadpisu (len pri veľkom nadpise)', bf($P, ['podnadpis'], $b['podnadpis'] ?? ''));
            break;
        case 'text':
            $h .= Ui::text('text', bf($P, ['text'], implode("\n\n", $b['odseky'] ?? [])), ['nadpis' => 'Text', 'riadky' => 12, 'tucne' => true, 'pomoc' => 'Odseky oddeľte prázdnym riadkom.']);
            break;
        case 'zoznam':
            $h .= Ui::text('text', bf($P, ['text'], implode("\n", $b['polozky'] ?? [])), ['nadpis' => 'Položky zoznamu', 'riadky' => 10, 'tucne' => true, 'pomoc' => 'Každá položka na nový riadok.']);
            break;
        case 'fotky':
            $st = $b['fotky'] ?? [];
            if (($n['oblast'] ?? '') === 'kat-obr-571') {   // leták Schiedel: jeden obrázok, popis je jeho opis pre nevidiacich a Google
                $h .= '<p class="pomocka">Tu je jeden obrázok. Odstránite ho zaškrtnutím Odstrániť fotku. Pri výmene nižšie vyberte nový obrázok: nahradí starý.</p>';
                if ($st) {
                    $h .= '<div class="riadky-bloku">';
                    foreach (bf_poradie($P, $st, false) as $k) { $fo = $st[(int)substr($k, 1)]; $h .= bf_foto($k, "f[$k]", $fo, bf($P, ['f', $k, 'popis'], (string)($fo['popis'] ?? '')), bf_zmazat($P, ['f', $k, 'zmazat']), 'Popis obrázka'); }
                    $h .= '</div>';
                }
                $h .= '<h2>' . ($st ? 'Nahradiť iným obrázkom' : 'Pridať obrázok') . '</h2>' . Ui::fotka('foto', $miesto, ['nadpis' => 'Obrázok z telefónu alebo počítača'])
                    . $pole('foto_popis', 'Popis nového obrázka', bf($P, ['foto_popis'], ''), ' placeholder="napr. Leták Schiedel – jesenná akcia"');
                break;
            }
            // mriežka fotiek: ťuknutie otvorí hárok fotky (vymeniť, popis, poradie, odstrániť); nové fotky aj viac naraz
            $mriezka = [];
            foreach ($st as $fo) $mriezka[] = ['id' => Miesto::idFotky($fo), 'src' => Miesto::nahlad($fo), 'popis' => Bloky::bezTucneho(Miesto::popisFotky($fo)), 'pos' => ''];
            $h .= Ui::fotky('foto', $miesto, ['fotky' => $mriezka, 'pomoc' => 'Môžete vybrať viac fotiek naraz. Popis pod fotkou doplníte ťuknutím na fotku.', 'povinne' => !$st]);
            break;
        case 'pdf':
            $st = $b['odkazy'] ?? [];
            if ($st) {
                $h .= '<div class="riadky-bloku">';
                foreach (bf_poradie($P, $st, false) as $k) { $p = $st[(int)substr($k, 1)]; $h .= bf_pdf($k, "o[$k]", $p, bf($P, ['o', $k, 'text'], (string)($p['text'] ?? '')), bf_zmazat($P, ['o', $k, 'zmazat'])); }
                $h .= '</div>';
            }
            $h .= '<h2>Pridať PDF</h2>' . Ui::subory('pdf', $miesto, ['nadpis' => 'Súbor PDF (leták, technický list)'])
                . $pole('pdf_text', 'Text odkazu na nové PDF', bf($P, ['pdf_text'], ''), ' placeholder="napr. Technický list (PDF)"', isset($n['cast']) ? 'Napríklad Leták akcie: cement (PDF, 6. 11. 2024).' : (isset($n['kat']) ? 'Ak necháte prázdne, odkaz bude mať názov stránky.' : 'Ak necháte prázdne, odkaz bude mať názov novinky.'));
            break;
        case 'tabulka':
            $st = $b['riadky'] ?? [];
            $stlpce = 0;
            foreach ($st[0] ?? [] as $c) $stlpce += max(1, (int)($c['cs'] ?? 1));
            $stlpce = $stlpce ?: 2;
            // skutočná mriežka: bunky riadka pod sebou v stĺpcoch ako na webe (zlúčená bunka je široká cez viac stĺpcov), celá
            // tabuľka sa na úzkom telefóne posúva do strany vo vlastnom rámčeku (obrazovka nie)
            $mriezka = 'stlpce-' . min($stlpce, 8);
            $riadok = function (string $k, array $bunky, bool $z) use ($P, $mriezka): string {
                $h = '<div class="blok-riadok tab' . ($z ? ' zmazany' : '') . '" data-riadok><input type="hidden" name="poradie[]" value="' . Ui::e($k) . '"><div class="bunky ' . $mriezka . '">';
                foreach ($bunky as $i => $c) {
                    $cs = max(1, (int)($c['cs'] ?? 1));
                    $h .= '<label class="bunka' . ($cs > 1 ? ' spoj-' . min($cs, 8) : '') . '"><input name="t[' . $k . '][' . $i . ']" value="' . Ui::e(bf($P, ['t', $k, (string)$i], (string)($c['t'] ?? ''))) . '" aria-label="' . ($i + 1) . '. bunka v riadku' . ($cs > 1 ? ' (cez ' . $cs . ' stĺpce)' : '') . '"></label>';
                }
                return $h . '</div>' . bf_tlacidla("t[$k][zmazat]", $z, 'Odstrániť riadok') . '</div>';
            };
            $kl = bf_poradie($P, $st);
            $rows = [];
            foreach ($kl as $k) $rows[] = $riadok($k, $k[0] === 'r' ? $st[(int)substr($k, 1)] : array_fill(0, $stlpce, ['t' => '']), bf_zmazat($P, ['t', $k, 'zmazat']));
            $h .= '<p class="pomocka">Prvý riadok sú nadpisy stĺpcov. Prázdny nový riadok sa vynechá. Slová medzi dvoma hviezdičkami z každej strany budú tučné.</p>'
                . str_replace('<div class="riadky-bloku" id="riadky"', '<div class="riadky-bloku tabulka-mriezka ' . $mriezka . '" id="riadky"', bf_zoznam('riadky', $rows, $riadok('__N__', array_fill(0, $stlpce, ['t' => '']), false), bf_dalsi($kl), '+ Riadok'));
            break;
        case 'vyrobky':
            $st = $b['polozky'] ?? [];
            $clanok = ($b['styl'] ?? '') === 'arts';
            $kl = bf_poradie($P, $st, false);
            $rows = [];
            foreach ($kl as $k) $rows[] = bf_vyrobok($k, $k[0] === 'r' ? ($st[(int)substr($k, 1)] ?? null) : null, $P, $clanok, $miesto);
            $h .= '<p class="pomocka">Ťuknite na výrobok, ktorý chcete zmeniť. Šípky ↑ ↓ posunú výrobok. Slová medzi dvoma hviezdičkami z každej strany budú tučné.</p>'
                . bf_zoznam('vyrobky', $rows, bf_vyrobok('__N__', null, null, $clanok, $miesto), bf_dalsi($kl), '+ Pridať výrobok');
            break;
    }
    // posledné pole: server pozná, že formulár prišiel celý (limit počtu polí servera by koniec potichu odrezal)
    $h .= '<input type="hidden" name="_cely" value="1">';
    $zmazat = $bid !== 'nova' && ($n['oblast'] ?? '') !== 'kat-obr-571'
        ? '<div class="skryt">' . Ui::tlacidlo('blok-zmazat', 'Odstrániť túto časť', 'nebezpecne siroke', $kto + ['b' => $bid, 'verzia' => $n['verzia']], isset($n['kat']) ? 'kat' : (isset($n['cast']) ? 'cast' : 'novinka'), 'Táto časť zmizne zo stránky. Pokračovať?') . '</div>' : '';
    // dve tlačidlá uloženia v lište dole (patria k formuláru atribútom form: pod formulárom je ešte Odstrániť túto časť)
    return $h . '</form>' . $zmazat . Ui::ulozit(true, 'f-cast');
}

// ---------- časti stránok (data/stranky.json): staršie letáky, reklama, leták Schiedel ----------
/** Stará adresa zoznamu „Ďalšie časti stránok“: časti sú teraz v Ďalších stránkach (Domov → Ďalšie stránky). */
function obrazovka_casti(): void
{
    if (!Obsah::casti(Zmena::pracovne())) Ui::presmeruj('dalsie', [], 'Tieto časti stránok sa zatiaľ nedajú upravovať: príprava starých stránok ešte neprebehla alebo sa nepodarila (Viac → Skontrolovať server).', 'var');
    Ui::presmeruj('dalsie');
}

function obrazovka_cast(): void
{
    $D = Zmena::pracovne();
    $id = (string)($_GET['cast'] ?? '');
    [$p, $o, $n, $c, $e] = Obsah::castNaUpravu($D, $id);
    if ($e) Ui::presmeruj('dalsie', [], $e, 'chyba');
    $h = '<p class="vela">' . Ui::e($n) . '. <a href="' . Ui::e(Ui::web($p)) . '" target="_blank" rel="noopener">Pozrieť stránku ↗</a></p>';
    $q = fn(array $b) => ['cast' => $id, 'b' => $b['id'], 'verzia' => (int)($c['verzia'] ?? 0)];
    $url = fn(array $b) => Ui::url('blok', ['cast' => $id, 'b' => $b['id']]);
    if ($o === 'kat-obr-571') {
        $b = $c['bloky'][0] ?? null;
        $f = $b['fotky'][0] ?? null;
        $h .= '<p class="pomocka">Leták zo starého webu. Keď akcia už neplatí, obrázok odstráňte alebo ho nahraďte novým letákom.</p>';
        if ($f) $h .= '<figure class="nahlad-letaku"><img src="../' . Ui::e(($f['zdroj'] ?? '') === 'sprava' && !empty($f['webp'][0][1]) ? $f['webp'][0][1] : $f['src']) . '" alt="Leták na webe" width="120"><figcaption>Teraz na webe</figcaption></figure>';
        else $h .= '<p class="pomocka">Na webe teraz obrázok nie je.</p>';
        if ($b) $h .= '<p><a class="tl hlavne siroke" href="' . Ui::e($url($b)) . '">' . ($f ? 'Odstrániť alebo nahradiť obrázok' : 'Pridať obrázok') . '</a></p>';
        Ui::stranka('Leták Schiedel', $h, 'dalsie');
    }
    if ($o === 'letak-stare') {
        $zap = (bool)($c['akcie_letaky'] ?? true);
        $l = $D['cennik']['stare_letaky'] ?? [];
        $h .= '<h2>Letáky zo stránky Akcie</h2><p class="pomocka">Staršie letáky, ktoré pridáte v Cenník a letáky, sú na stránke Akcie' . ($zap ? ' aj tu, na začiatku zoznamu PDF' : '') . '. Teraz ich je ' . count($l) . '.</p>'
            . Ui::tlacidlo('cast-letaky', $zap ? 'Neukazovať ich na tejto stránke' : 'Ukazovať ich aj na tejto stránke', 'druhe siroke', ['cast' => $id, 'zap' => $zap ? '0' : '1', 'verzia' => (int)($c['verzia'] ?? 0)], 'cast');
    }
    $vid = array_values(array_filter($c['bloky'], fn($b) => isset(Bloky::NAZVY[$b['typ'] ?? ''])));
    $h .= '<h2>Obsah časti</h2>';
    if (!$vid) $h .= '<p class="pomocka">Časť je prázdna, na webe sa neukazuje. Pridajte nadpis, text, zoznam, fotky alebo PDF.</p>';
    else {
        $h .= '<p class="pomocka">Poradie je poradie na stránke. Ťuknite na časť, ktorú chcete zmeniť.</p><ul class="zoznam bloky">';
        foreach ($vid as $j => $b)
            $h .= riadok_casti($b, $url($b), ($j > 0 ? Ui::tlacidlo('blok-vyssie', '↑', 'maly', $q($b), 'cast') : '') . ($j < count($vid) - 1 ? Ui::tlacidlo('blok-nizsie', '↓', 'maly', $q($b), 'cast') : ''));
        $h .= '</ul>';
    }
    $h .= pridat_cast(['cast' => $id], Obsah::noveVCasti($o), 'cast') . '<p class="pomocka">Nová časť sa pridá na koniec. Posuniete ju šípkami ↑ ↓.</p>';
    Ui::stranka($n, $h, 'dalsie');
}

function akcia_cast_letaky(): void
{
    $id = (string)($_POST['cast'] ?? '');
    if (!preg_match('/^[a-z0-9-]{1,80}$/', $id)) Ui::presmeruj('dalsie', [], 'Časť stránky neexistuje.', 'chyba');
    [$D, $e] = Obsah::castLetaky(Zmena::pracovne(), $id, ($_POST['zap'] ?? '') === '1', $_POST['verzia'] ?? -1);
    uloz_a_nahlad($D, $e, 'Akciový leták – staršie letáky', 'cast', ['cast' => $id]);
}

function obrazovka_blok_casti(): void
{
    $D = Zmena::pracovne();
    $id = (string)($_GET['cast'] ?? ''); $bid = (string)($_GET['b'] ?? '');
    [$p, $o, $n, $c, $e] = Obsah::castNaUpravu($D, $id);
    if ($e) Ui::presmeruj('dalsie', [], $e, 'chyba');
    if ($bid === 'nova') {
        $typ = (string)($_GET['typ'] ?? '');
        if (!in_array($typ, Obsah::noveVCasti($o), true)) Ui::presmeruj('cast', ['cast' => $id], 'Tento druh obsahu sa tu nedá pridať.', 'chyba');
        $b = ['typ' => $typ];
    } else {
        $j = Obsah::indexBloku(['bloky' => $c['bloky']], $bid);
        if ($j === null) Ui::presmeruj('cast', ['cast' => $id], 'Táto časť stránky už neexistuje.', 'chyba');
        $b = $o === 'kat-obr-571' ? Obsah::altAkoPopis($c['bloky'][$j]) : $c['bloky'][$j];
    }
    $f = $_SESSION['blok_formular'] ?? null; unset($_SESSION['blok_formular']);
    $P = is_array($f) && ($f['cast'] ?? '') === $id && ($f['b'] ?? '') === $bid && is_array($f['post'] ?? null) ? $f['post'] : null;
    $nove = ['nadpis' => 'Nový nadpis', 'text' => 'Nový text', 'zoznam' => 'Nový zoznam', 'fotky' => 'Nové fotky', 'pdf' => 'Nové PDF'];
    $h = '<p class="vela">' . Ui::e($n) . '.</p>' . formular_bloku(['cast' => $id, 'verzia' => (int)($c['verzia'] ?? 0), 'oblast' => $o], $b, $bid, $P);
    Ui::stranka($o === 'kat-obr-571' ? 'Leták Schiedel' : ($bid === 'nova' ? $nove[$b['typ']] : Bloky::NAZVY[$b['typ']]), $h, 'cast', true, ['cast' => $id]);
}

/** Úkony bloku v časti stránky (ako akcia_blok pri novinke). */
function akcia_blok_casti(string $a): void
{
    $id = (string)($_POST['cast'] ?? ''); $bid = (string)($_POST['b'] ?? '');
    if (!preg_match('/^[a-z0-9-]{1,80}$/', $id)) Ui::presmeruj('dalsie', [], 'Časť stránky neexistuje.', 'chyba');
    $D = Zmena::pracovne();
    [$p, $o, $n, , $e] = Obsah::castNaUpravu($D, $id);
    if ($e) Ui::presmeruj('dalsie', [], $e, 'chyba');
    $popis = 'Časť stránky: ' . $n;
    $spat = ['cast', ['cast' => $id]];
    if ($a === 'blok-pridat') {
        $typ = (string)($_POST['typ'] ?? '');
        if (!in_array($typ, Obsah::noveVCasti($o), true)) Ui::presmeruj('cast', ['cast' => $id], 'Tento druh obsahu sa tu nedá pridať.', 'chyba');
        Ui::presmeruj('blok', ['cast' => $id, 'b' => 'nova', 'typ' => $typ]);
    }
    if ($a === 'blok-ulozit') {
        $q = ['cast' => $id, 'b' => preg_match('/^([a-f0-9]{6}|nova)$/', $bid) ? $bid : ''] + ($bid === 'nova' ? ['typ' => (string)($_POST['typ'] ?? '')] : []);
        $znova = function () use ($id, $bid) { $_SESSION['blok_formular'] = ['cast' => $id, 'b' => $bid, 'post' => array_intersect_key($_POST, array_flip(['nadpis', 'podnadpis', 'text', 'velkost', 'poradie', 'f', 'o', 'foto_popis', 'pdf_text']))]; };
        if (!isset($_POST['_cely'])) { $znova(); Ui::presmeruj('blok', $q, 'Formulár prišiel na server neúplný (priveľa polí naraz). Nič sa neuložilo.', 'chyba'); }
        [$X, $e, $nb] = Obsah::blokCasti($D, $id, $bid, $_POST, $_FILES);
        if ($e) {
            if ($nb !== null) $znova();
            Ui::presmeruj('blok', $q, $e, 'chyba');
        }
        if ($e = Zmena::ulozKoncept($X, $popis, $spat)) { $znova(); Ui::presmeruj('blok', $q, preg_replace('/ Urobte úpravu znova\.$/u', '', $e) . ' To, čo ste napísali, ostalo vo formulári: skontrolujte to a uložte znova.', 'chyba'); }
        if (($_POST['po'] ?? '') === 'nahlad') Ui::presmeruj('nahlad');
        Ui::presmeruj('cast', ['cast' => $id], Ui::VETA_ULOZENE);
    }
    if ($a === 'blok-zmazat') [$X, $e] = Obsah::blokCastiZmazat($D, $id, $bid, $_POST['verzia'] ?? -1);
    else [$X, $e] = Obsah::blokCastiPosun($D, $id, $bid, $a === 'blok-vyssie' ? -1 : 1, $_POST['verzia'] ?? -1);
    if (!$e) $e = Zmena::ulozKoncept($X, $popis, $spat);
    if ($e) Ui::presmeruj('cast', ['cast' => $id], $e, 'chyba');
    Ui::presmeruj('cast', ['cast' => $id], $a === 'blok-zmazat' ? 'Časť je odstránená. Na webe to bude, až keď ťuknete Pozrieť a zverejniť.' : null);
}

function obrazovka_blok(): void
{
    if (isset($_GET['kat'])) obrazovka_blok_kat();
    if (isset($_GET['cast'])) obrazovka_blok_casti();
    $D = Zmena::pracovne();
    $id = (string)($_GET['id'] ?? ''); $bid = (string)($_GET['b'] ?? '');
    $i = Obsah::index($D, $id);
    if ($i === null) Ui::chyba('Novinka neexistuje.', 404);
    $n = $D['novinky']['novinky'][$i];
    if (!array_key_exists('bloky', $n)) Ui::presmeruj('novinka', ['id' => $id], 'Obsah tejto novinky sa zatiaľ nedá upravovať.', 'chyba');
    [$so, $sq] = spat_novinky($n);
    if ($bid === 'nova') {
        $typ = (string)($_GET['typ'] ?? '');
        if (!in_array($typ, Bloky::NOVE, true)) Ui::presmeruj($so, $sq, 'Tento druh obsahu sa nedá pridať.', 'chyba');
        $b = ['typ' => $typ];
    } else {
        $j = Obsah::indexBloku($n, $bid);
        if ($j === null) Ui::presmeruj($so, $sq, 'Táto časť stránky už neexistuje.', 'chyba');
        $b = $n['bloky'][$j];
    }
    // po chybe: formulár s tým, čo majiteľ napísal (len pre ten istý blok)
    $f = $_SESSION['blok_formular'] ?? null; unset($_SESSION['blok_formular']);
    $P = is_array($f) && ($f['id'] ?? '') === $id && ($f['b'] ?? '') === $bid && is_array($f['post'] ?? null) ? $f['post'] : null;
    $nove = ['cennik' => 'Nový cenník', 'nadpis' => 'Nový nadpis', 'text' => 'Nový text', 'zoznam' => 'Nový zoznam', 'fotky' => 'Nové fotky', 'pdf' => 'Nové PDF'];
    $h = '<p class="vela">Novinka „' . Ui::e($n['nazov']) . '“.</p>' . formular_bloku($n, $b, $bid, $P);
    Ui::stranka($bid === 'nova' ? $nove[$b['typ']] : Bloky::NAZVY[$b['typ']] . ' na stránke novinky', $h, $so, true, $sq);
}

/** Úkony obrazovky bloku: blok-ulozit, blok-pridat, blok-zmazat, blok-vyssie, blok-nizsie. */
function akcia_blok(string $a): void
{
    if (isset($_POST['kat'])) akcia_blok_kat($a);
    if (isset($_POST['cast'])) akcia_blok_casti($a);
    $id = (string)($_POST['id'] ?? ''); $bid = (string)($_POST['b'] ?? '');
    if (!preg_match('/^[a-z0-9-]{1,80}$/', $id)) Ui::presmeruj('novinky', [], 'Novinka neexistuje.', 'chyba');
    $D = Zmena::pracovne();
    $i = Obsah::index($D, $id);
    if ($i === null) Ui::presmeruj('novinky', [], 'Novinka neexistuje.', 'chyba');
    // novinka, ktorá ešte nie je na webe, sa dopĺňa na obrazovke tretieho kroku sprievodcu: návraty vedú tam
    $n = $D['novinky']['novinky'][$i];
    $popis = (novinka_na_webe($n) ? 'Novinka: ' : 'Nová novinka: ') . $n['nazov'];
    $spat = spat_novinky($n);
    if ($a === 'blok-pridat') {
        $typ = (string)($_POST['typ'] ?? '');
        if (!in_array($typ, Bloky::NOVE, true) || !array_key_exists('bloky', $n)) Ui::presmeruj($spat[0], $spat[1], 'Tento druh obsahu sa nedá pridať.', 'chyba');
        Ui::presmeruj('blok', ['id' => $id, 'b' => 'nova', 'typ' => $typ]);
    }
    if ($a === 'blok-ulozit') {
        $q = ['id' => $id, 'b' => preg_match('/^([a-f0-9]{6}|nova)$/', $bid) ? $bid : ''] + ($bid === 'nova' ? ['typ' => (string)($_POST['typ'] ?? '')] : []);
        $znova = function () use ($id, $bid) {   // formulár po chybe ukáže, čo majiteľ napísal (vybrané fotky a PDF ostanú vybrané)
            $_SESSION['blok_formular'] = ['id' => $id, 'b' => $bid, 'post' => array_intersect_key($_POST, array_flip(['nadpis', 'podnadpis', 'poznamka', 'text', 'velkost', 'poradie', 'r', 't', 'f', 'o', 'v', 'foto_popis', 'pdf_text']))];
        };
        if (!isset($_POST['_cely'])) { $znova(); Ui::presmeruj('blok', $q, 'Formulár prišiel na server neúplný (priveľa polí naraz). Nič sa neuložilo. Rozdeľte obsah do dvoch častí alebo zavolajte programátora.', 'chyba'); }
        [$X, $e, $var, $nb] = Obsah::blok($D, $id, $bid, $_POST, $_FILES);
        if ($e) {
            if ($nb !== null) $znova();
            Ui::presmeruj('blok', $q, $e, 'chyba');
        }
        if ($e = Zmena::ulozKoncept($X, $popis, $spat)) { $znova(); Ui::presmeruj('blok', $q, preg_replace('/ Urobte úpravu znova\.$/u', '', $e) . ' To, čo ste napísali, ostalo vo formulári: skontrolujte to a uložte znova.', 'chyba'); }
        if (($_POST['po'] ?? '') === 'nahlad') { if ($var) $_SESSION['varovania'] = $var; Ui::presmeruj('nahlad'); }
        Ui::presmeruj($spat[0], $spat[1], Ui::VETA_ULOZENE . ($var ? ' ' . implode(' ', $var) : ''));
    }
    $var = [];
    if ($a === 'blok-zmazat') [$X, $e, $var] = Obsah::blokZmazat($D, $id, $bid, $_POST['verzia'] ?? -1);
    else [$X, $e] = Obsah::blokPosun($D, $id, $bid, $a === 'blok-vyssie' ? -1 : 1, $_POST['verzia'] ?? -1);
    if (!$e) $e = Zmena::ulozKoncept($X, $popis, $spat);
    if ($e) Ui::presmeruj($spat[0], $spat[1], $e, 'chyba');
    Ui::presmeruj($spat[0], $spat[1], $a === 'blok-zmazat' ? 'Časť stránky je odstránená. Na webe to bude, až keď ťuknete Pozrieť a zverejniť.' . ($var ? ' ' . implode(' ', $var) : '') : null);
}

/** „Nahradiť starú cenu aj tam“ z náhľadu: v textoch novinky (popis, texty pre Google, karta, odpoveď chatu). */
function akcia_novinka_nahradit_cenu(): void
{
    $id = (string)($_POST['id'] ?? '');
    [$D, $e, $pocet] = Obsah::nahradCenyNovinky(Zmena::zive(), Zmena::pracovne(), $id);
    if ($e) { $_SESSION['otvor_dalsie'] = 1; Ui::presmeruj('novinka', ['id' => $id], $e . ' Upravte texty ručne v časti „Ďalšie nastavenia“.', 'chyba'); }
    if (!$pocet) Ui::presmeruj('nahlad');
    $i = Obsah::index($D, $id);
    uloz_a_nahlad($D, null, 'Novinka: ' . $D['novinky']['novinky'][$i]['nazov'], 'novinka', ['id' => $id], ['Stará cena je nahradená novou aj v textoch novinky. Skontrolujte náhľad.']);
}
