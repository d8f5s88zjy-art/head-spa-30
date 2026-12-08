<?php
// Obsah stránky novinky v blokoch (schéma 2): zoznam blokov na obrazovke novinky (Ceny na tejto stránke, Obsah stránky,
// ↑ ↓, + Pridať) a obrazovka jedného bloku (cenník, nadpis, text, zoznam, fotky, PDF, tabuľka, výrobky). Jeden blok =
// jeden malý formulár (ďaleko pod limitom polí servera max_input_vars). Uloženie ide do rozpracovanej zmeny a späť na
// novinku; na web až po náhľade a ťuknutí Zverejniť. Cesty k obrázkom a PDF formulár nikdy neposiela (Bloky::zFormulara).
defined('SPRAVA') || exit;

/** Časti „Ceny na tejto stránke“ a „Obsah stránky“ na obrazovke novinky (mimo hlavného formulára: majú vlastné tlačidlá). */
function zoznam_blokov(array $n): string
{
    $url = fn(array $b) => Ui::url('blok', ['id' => $n['id'], 'b' => $b['id']]);
    $q = fn(array $b) => ['id' => $n['id'], 'b' => $b['id'], 'verzia' => $n['verzia']];
    $vid = array_values(array_filter($n['bloky'], fn($b) => ($b['typ'] ?? '') !== 'medzera' && isset(Bloky::NAZVY[$b['typ'] ?? ''])));
    $h = '';
    $ceny = array_values(array_filter($vid, [Bloky::class, 'maCenu']));
    if ($ceny) {
        $h .= '<h2 id="ceny">Ceny na tejto stránke</h2><p class="pomocka">Tu zmeníte ceny, ktoré sú na stránke tejto novinky.</p><ul class="zoznam bloky">';
        foreach ($ceny as $b) $h .= '<li><a class="riadok" href="' . Ui::e($url($b)) . '"><b>' . Ui::e(Bloky::suhrnCeny($b)) . '</b></a><a class="tl maly" href="' . Ui::e($url($b)) . '">Upraviť</a></li>';
        $h .= '</ul>';
    }
    $h .= '<h2 id="obsah-stranky">Obsah stránky</h2>';
    if (!$vid) $h .= '<p class="pomocka">Stránka zatiaľ nemá ďalší obsah. Pridajte cenník, nadpis, text, zoznam, fotky alebo PDF.</p>';
    else {
        $h .= '<p class="pomocka">Poradie je poradie na stránke. Ťuknite na časť, ktorú chcete zmeniť.</p><ul class="zoznam bloky">';
        foreach ($vid as $j => $b) {
            [$druh, $zvysok] = array_pad(explode(' · ', Bloky::suhrn($b), 2), 2, '');
            $h .= '<li><a class="riadok" href="' . Ui::e($url($b)) . '"><b>' . Ui::e($druh) . '</b><small>' . Ui::e($zvysok) . '</small></a><div class="posun">'
                . ($j > 0 ? Ui::tlacidlo('blok-vyssie', '↑', 'maly', $q($b), 'novinka') : '')
                . ($j < count($vid) - 1 ? Ui::tlacidlo('blok-nizsie', '↓', 'maly', $q($b), 'novinka') : '') . '</div></li>';
        }
        $h .= '</ul>';
    }
    $h .= '<div class="pridat"><b>+ Pridať:</b>';
    foreach (Bloky::NOVE as $t) $h .= Ui::tlacidlo('blok-pridat', Bloky::NAZVY[$t], 'maly', ['id' => $n['id'], 'typ' => $t], 'novinka');
    return $h . '</div><p class="pomocka">Nová časť sa pridá na koniec časti Obsah stránky, nad text, fotky a PDF nižšie. Posuniete ju šípkami ↑ ↓.</p>';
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

/** Riadok cenníka. */
function bf_cennik_riadok(string $k, string $nazov, string $pozn, string $cena, bool $zmazat): string
{
    return '<div class="blok-riadok' . ($zmazat ? ' zmazany' : '') . '" data-riadok><input type="hidden" name="poradie[]" value="' . Ui::e($k) . '">'
         . '<label class="pole"><span>Názov výrobku</span><input name="r[' . $k . '][nazov]" value="' . Ui::e($nazov) . '" data-pocitadlo data-max="' . Bloky::POLOZKA . '"></label>'
         . '<label class="pole"><span>Text pod názvom</span><input name="r[' . $k . '][pozn]" value="' . Ui::e($pozn) . '" placeholder="napr. vrece 25 kg, cena s DPH"></label>'
         . '<label class="pole"><span>Cena</span><input name="r[' . $k . '][cena]" value="' . Ui::e($cena) . '" placeholder="napr. 11,20 € alebo od 8,95 €/m²"></label>'
         . bf_tlacidla("r[$k][zmazat]", $zmazat) . '</div>';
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
function bf_vyrobok(string $k, ?array $s, ?array $P, bool $clanok): string
{
    $c = fn(array $x, $d) => bf($P, array_merge(['v', $k], $x), $d);
    $nazov = $c(['nazov'], (string)($s['nazov'] ?? ''));
    $zm = bf_zmazat($P, ['v', $k, 'zmazat']);
    $h = '<details class="blok-riadok vyrobok' . ($zm ? ' zmazany' : '') . '" data-riadok' . ($s === null ? ' open' : '') . '><summary>' . Ui::e($nazov !== '' ? Bloky::bezTucneho($nazov) : ($s === null ? 'Nový výrobok' : 'Výrobok bez názvu')) . '</summary>'
       . '<input type="hidden" name="poradie[]" value="' . Ui::e($k) . '">'
       . '<label class="pole"><span>Názov</span><input name="v[' . $k . '][nazov]" value="' . Ui::e($nazov) . '"></label>'
       . '<label class="pole"><span>Text</span><textarea name="v[' . $k . '][text]" rows="4">' . Ui::e($c(['text'], implode("\n\n", array_map(fn($t) => (string)($t['t'] ?? ''), $s['texty'] ?? [])))) . '</textarea><small>Odseky oddeľte prázdnym riadkom.</small></label>'
       . '<label class="pole"><span>Zoznam (nepovinné)</span><textarea name="v[' . $k . '][zoznam]" rows="3">' . Ui::e($c(['zoznam'], implode("\n", $s['zoznam'] ?? []))) . '</textarea><small>Každá položka na nový riadok.</small></label>';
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
    $h .= '<label class="pole subor"><span>Pridať fotku k výrobku</span><input type="file" name="vf[' . $k . ']" accept="image/jpeg,image/png,image/webp,image/heic,image/*" data-fotka></label>'
        . bf_tlacidla("v[$k][zmazat]", $zm, 'Odstrániť výrobok');
    return $h . '</details>';
}

/** Formulár jedného bloku. $n = novinka, alebo časť stránky (['cast' => id, 'verzia' => …, 'oblast' => …]); $b = blok
 *  v údajoch (pri novom len ['typ' => …]); $P = odoslaný formulár po chybe. */
function formular_bloku(array $n, array $b, string $bid, ?array $P): string
{
    $typ = $b['typ'];
    $kto = isset($n['cast']) ? ['cast' => $n['cast']] : ['id' => $n['id']];
    $q = $kto + ['b' => $bid] + ($bid === 'nova' ? ['typ' => $typ] : []);
    $h = '<form method="post" action="' . Ui::e(Ui::url('blok', $q)) . '" enctype="multipart/form-data" class="blok">' . Ui::csrf()
       . '<input type="hidden" name="a" value="blok-ulozit"><input type="hidden" name="' . key($kto) . '" value="' . Ui::e(current($kto)) . '"><input type="hidden" name="b" value="' . Ui::e($bid) . '">'
       . ($bid === 'nova' ? '<input type="hidden" name="typ" value="' . Ui::e($typ) . '">' : '') . '<input type="hidden" name="verzia" value="' . (int)$n['verzia'] . '">';
    $pole = fn(string $meno, string $nadpis, string $hodnota, string $navyse = '', string $pomoc = '') => '<label class="pole"><span>' . Ui::e($nadpis) . '</span><input name="' . $meno . '" value="' . Ui::e($hodnota) . '"' . $navyse . '>' . ($pomoc !== '' ? '<small>' . Ui::e($pomoc) . '</small>' : '') . '</label>';
    switch ($typ) {
        case 'cennik':
            $h .= $pole('nadpis', 'Nadpis (nepovinné)', bf($P, ['nadpis'], $b['nadpis'] ?? ''), ' data-pocitadlo data-max="' . Bloky::NADPIS . '"')
                . $pole('podnadpis', 'Malý text vedľa nadpisu (nepovinné)', bf($P, ['podnadpis'], $b['podnadpis'] ?? ''), ' placeholder="napr. ceny za vrece"')
                . '<h2>Riadky cenníka</h2><p class="pomocka">' . Ui::e(Bloky::VETA_CENA) . ' Prázdny riadok sa vynechá. Šípky ↑ ↓ posunú riadok.</p>';
            $st = $b['polozky'] ?? [];
            $kl = bf_poradie($P, $st);
            $rows = [];
            foreach ($kl as $k) {
                $s = $k[0] === 'r' ? ($st[(int)substr($k, 1)] ?? []) : [];
                $rows[] = bf_cennik_riadok($k, bf($P, ['r', $k, 'nazov'], $s['nazov'] ?? ''), bf($P, ['r', $k, 'pozn'], $s['pozn'] ?? ''), bf($P, ['r', $k, 'cena'], $s['cena'] ?? ''), bf_zmazat($P, ['r', $k, 'zmazat']));
            }
            $h .= bf_zoznam('riadky', $rows, bf_cennik_riadok('__N__', '', '', '', false), bf_dalsi($kl), '+ Ďalší riadok')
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
            $h .= '<label class="pole"><span>Text</span><textarea name="text" rows="12">' . Ui::e(bf($P, ['text'], implode("\n\n", $b['odseky'] ?? []))) . '</textarea><small>Odseky oddeľte prázdnym riadkom. Tučné písmo: **takto**.</small></label>';
            break;
        case 'zoznam':
            $h .= '<label class="pole"><span>Položky zoznamu</span><textarea name="text" rows="10">' . Ui::e(bf($P, ['text'], implode("\n", $b['polozky'] ?? []))) . '</textarea><small>Každá položka na nový riadok. Tučné písmo: **takto**.</small></label>';
            break;
        case 'fotky':
            $st = $b['fotky'] ?? [];
            if (($n['oblast'] ?? '') === 'kat-obr-571') {   // leták Schiedel: jeden obrázok, popis je jeho opis pre nevidiacich a Google
                $h .= '<p class="pomocka">Tu je jeden obrázok. Odstránite ho zaškrtnutím Odstrániť fotku. Pri výmene zaškrtnite Odstrániť fotku a nižšie vyberte nový obrázok.</p>';
                if ($st) {
                    $h .= '<div class="riadky-bloku">';
                    foreach (bf_poradie($P, $st, false) as $k) { $fo = $st[(int)substr($k, 1)]; $h .= bf_foto($k, "f[$k]", $fo, bf($P, ['f', $k, 'popis'], (string)($fo['popis'] ?? '')), bf_zmazat($P, ['f', $k, 'zmazat']), 'Popis obrázka'); }
                    $h .= '</div>';
                }
                $h .= '<h2>' . ($st ? 'Nahradiť iným obrázkom' : 'Pridať obrázok') . '</h2><label class="pole subor"><span>Obrázok</span><input type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/heic,image/*" data-fotka><small>Telefón ho pred odoslaním zmenší.</small></label>'
                    . $pole('foto_popis', 'Popis nového obrázka', bf($P, ['foto_popis'], ''), ' placeholder="napr. Leták Schiedel – jesenná akcia"');
                break;
            }
            if ($st) {
                $h .= '<p class="pomocka">Šípky ↑ ↓ posunú fotku. Popis pod fotkou je nepovinný.</p><div class="riadky-bloku">';
                foreach (bf_poradie($P, $st, false) as $k) {
                    $fo = $st[(int)substr($k, 1)];
                    $h .= bf_foto($k, "f[$k]", $fo, bf($P, ['f', $k, 'popis'], (string)($fo['popis'] ?? '')), bf_zmazat($P, ['f', $k, 'zmazat']));
                }
                $h .= '</div>';
            }
            $h .= '<h2>Pridať fotku</h2><label class="pole subor"><span>Fotka</span><input type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/heic,image/*" data-fotka><small>Telefón ju pred odoslaním zmenší.</small></label>'
                . $pole('foto_popis', 'Popis pod novou fotkou (nepovinné)', bf($P, ['foto_popis'], ''));
            break;
        case 'pdf':
            $st = $b['odkazy'] ?? [];
            if ($st) {
                $h .= '<div class="riadky-bloku">';
                foreach (bf_poradie($P, $st, false) as $k) { $p = $st[(int)substr($k, 1)]; $h .= bf_pdf($k, "o[$k]", $p, bf($P, ['o', $k, 'text'], (string)($p['text'] ?? '')), bf_zmazat($P, ['o', $k, 'zmazat'])); }
                $h .= '</div>';
            }
            $h .= '<h2>Pridať PDF</h2><label class="pole subor"><span>Súbor PDF (leták, technický list)</span><input type="file" name="pdf" accept="application/pdf,.pdf"><small>' . Ui::maxPdf() . '</small></label>'
                . $pole('pdf_text', 'Text odkazu na nové PDF', bf($P, ['pdf_text'], ''), ' placeholder="napr. Technický list (PDF)"', isset($n['cast']) ? 'Napríklad Leták akcie: cement (PDF, 6. 11. 2024).' : 'Ak necháte prázdne, odkaz bude mať názov novinky.');
            break;
        case 'tabulka':
            $st = $b['riadky'] ?? [];
            $stlpce = 0;
            foreach ($st[0] ?? [] as $c) $stlpce += max(1, (int)($c['cs'] ?? 1));
            $stlpce = $stlpce ?: 2;
            $riadok = function (string $k, array $bunky, bool $z) use ($P): string {
                $h = '<div class="blok-riadok tab' . ($z ? ' zmazany' : '') . '" data-riadok><input type="hidden" name="poradie[]" value="' . Ui::e($k) . '"><div class="bunky">';
                foreach ($bunky as $i => $c) $h .= '<label class="bunka"><span>Stĺpec ' . ($i + 1) . (!empty($c['cs']) && $c['cs'] > 1 ? ' (zlúčené)' : '') . '</span><input name="t[' . $k . '][' . $i . ']" value="' . Ui::e(bf($P, ['t', $k, (string)$i], (string)($c['t'] ?? ''))) . '"></label>';
                return $h . '</div>' . bf_tlacidla("t[$k][zmazat]", $z, 'Odstrániť riadok') . '</div>';
            };
            $kl = bf_poradie($P, $st);
            $rows = [];
            foreach ($kl as $k) $rows[] = $riadok($k, $k[0] === 'r' ? $st[(int)substr($k, 1)] : array_fill(0, $stlpce, ['t' => '']), bf_zmazat($P, ['t', $k, 'zmazat']));
            $h .= '<p class="pomocka">Tučné písmo: **takto**. Prázdny nový riadok sa vynechá.</p>' . bf_zoznam('riadky', $rows, $riadok('__N__', array_fill(0, $stlpce, ['t' => '']), false), bf_dalsi($kl), '+ Riadok');
            break;
        case 'vyrobky':
            $st = $b['polozky'] ?? [];
            $clanok = ($b['styl'] ?? '') === 'arts';
            $kl = bf_poradie($P, $st, false);
            $rows = [];
            foreach ($kl as $k) $rows[] = bf_vyrobok($k, $k[0] === 'r' ? ($st[(int)substr($k, 1)] ?? null) : null, $P, $clanok);
            $h .= '<p class="pomocka">Ťuknite na výrobok, ktorý chcete zmeniť. Šípky ↑ ↓ posunú výrobok. Tučné písmo: **takto**.</p>'
                . bf_zoznam('vyrobky', $rows, bf_vyrobok('__N__', null, null, $clanok), bf_dalsi($kl), '+ Pridať výrobok');
            break;
    }
    // posledné pole: server pozná, že formulár prišiel celý (limit počtu polí servera by koniec potichu odrezal)
    $h .= '<input type="hidden" name="_cely" value="1"><div class="dole"><button class="tl hlavne siroke" type="submit">Uložiť</button></div></form>';
    if ($bid !== 'nova' && ($n['oblast'] ?? '') !== 'kat-obr-571')
        $h .= '<div class="skryt">' . Ui::tlacidlo('blok-zmazat', 'Odstrániť celý blok', 'nebezpecne siroke', $kto + ['b' => $bid, 'verzia' => $n['verzia']], isset($n['cast']) ? 'cast' : 'novinka', 'Blok zmizne zo stránky. Pokračovať?') . '</div>';
    return $h;
}

// ---------- ďalšie časti stránok (data/stranky.json): staršie letáky, reklama, leták Schiedel ----------
function obrazovka_casti(): void
{
    $D = Zmena::pracovne();
    $c = Obsah::casti($D);
    if (!$c) Ui::presmeruj('', [], 'Ďalšie časti stránok sa zatiaľ nedajú upravovať: príprava starých stránok ešte neprebehla alebo sa nepodarila (Nastavenia → Skontrolovať server).', 'var');
    $h = '<p class="vela">Časti stránok, ktoré nemajú vlastnú dlaždicu. Ťuknite na časť, ktorú chcete zmeniť.</p><ul class="zoznam bloky">';
    foreach ($c as $id => [$p, $o, $n]) {
        $x = Vykreslenie::cast($D, $p, $o);
        $bl = array_values(array_filter($x['bloky'], fn($b) => isset(Bloky::NAZVY[$b['typ'] ?? ''])));
        $suhrn = $o === 'kat-obr-571' ? (array_filter($bl, fn($b) => !empty($b['fotky'])) ? 'obrázok je na webe' : 'bez obrázka') : Ui::pocet(count($bl), '%d časť', '%d časti', '%d častí');
        $h .= '<li><a class="riadok" href="' . Ui::e(Ui::url('cast', ['cast' => $id])) . '"><b>' . Ui::e($n) . '</b><small>' . Ui::e($suhrn) . '</small></a><a class="tl maly" href="' . Ui::e(Ui::url('cast', ['cast' => $id])) . '">Upraviť</a></li>';
    }
    Ui::stranka('Ďalšie časti stránok', $h . '</ul>', 'texty');
}

function obrazovka_cast(): void
{
    $D = Zmena::pracovne();
    $id = (string)($_GET['cast'] ?? '');
    [$p, $o, $n, $c, $e] = Obsah::castNaUpravu($D, $id);
    if ($e) Ui::presmeruj('casti', [], $e, 'chyba');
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
        Ui::stranka('Leták Schiedel', $h, 'casti');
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
        foreach ($vid as $j => $b) {
            [$druh, $zvysok] = array_pad(explode(' · ', Bloky::suhrn($b), 2), 2, '');
            $h .= '<li><a class="riadok" href="' . Ui::e($url($b)) . '"><b>' . Ui::e($druh) . '</b><small>' . Ui::e($zvysok) . '</small></a><div class="posun">'
                . ($j > 0 ? Ui::tlacidlo('blok-vyssie', '↑', 'maly', $q($b), 'cast') : '')
                . ($j < count($vid) - 1 ? Ui::tlacidlo('blok-nizsie', '↓', 'maly', $q($b), 'cast') : '') . '</div></li>';
        }
        $h .= '</ul>';
    }
    $h .= '<div class="pridat"><b>+ Pridať:</b>';
    foreach (Obsah::noveVCasti($o) as $t) $h .= Ui::tlacidlo('blok-pridat', Bloky::NAZVY[$t], 'maly', ['cast' => $id, 'typ' => $t], 'cast');
    $h .= '</div><p class="pomocka">Nová časť sa pridá na koniec. Posuniete ju šípkami ↑ ↓.</p>';
    Ui::stranka($n, $h, 'casti');
}

function akcia_cast_letaky(): void
{
    $id = (string)($_POST['cast'] ?? '');
    if (!preg_match('/^[a-z0-9-]{1,80}$/', $id)) Ui::presmeruj('casti', [], 'Časť stránky neexistuje.', 'chyba');
    [$D, $e] = Obsah::castLetaky(Zmena::pracovne(), $id, ($_POST['zap'] ?? '') === '1', $_POST['verzia'] ?? -1);
    uloz_a_nahlad($D, $e, 'Akciový leták – staršie letáky', 'cast', ['cast' => $id]);
}

function obrazovka_blok_casti(): void
{
    $D = Zmena::pracovne();
    $id = (string)($_GET['cast'] ?? ''); $bid = (string)($_GET['b'] ?? '');
    [$p, $o, $n, $c, $e] = Obsah::castNaUpravu($D, $id);
    if ($e) Ui::presmeruj('casti', [], $e, 'chyba');
    if ($bid === 'nova') {
        $typ = (string)($_GET['typ'] ?? '');
        if (!in_array($typ, Obsah::noveVCasti($o), true)) Ui::presmeruj('cast', ['cast' => $id], 'Neznámy druh bloku.', 'chyba');
        $b = ['typ' => $typ];
    } else {
        $j = Obsah::indexBloku(['bloky' => $c['bloky']], $bid);
        if ($j === null) Ui::presmeruj('cast', ['cast' => $id], 'Táto časť stránky už neexistuje.', 'chyba');
        $b = $o === 'kat-obr-571' ? Obsah::altAkoPopis($c['bloky'][$j]) : $c['bloky'][$j];
    }
    $f = $_SESSION['blok_formular'] ?? null; unset($_SESSION['blok_formular']);
    $P = is_array($f) && ($f['cast'] ?? '') === $id && ($f['b'] ?? '') === $bid && is_array($f['post'] ?? null) ? $f['post'] : null;
    $nove = ['nadpis' => 'Nový nadpis', 'text' => 'Nový text', 'zoznam' => 'Nový zoznam', 'fotky' => 'Nové fotky', 'pdf' => 'Nové PDF'];
    $h = '<p class="vela">' . Ui::e($n) . '. Po uložení sa vrátite na túto časť stránky.</p>' . formular_bloku(['cast' => $id, 'verzia' => (int)($c['verzia'] ?? 0), 'oblast' => $o], $b, $bid, $P);
    Ui::stranka($o === 'kat-obr-571' ? 'Leták Schiedel' : ($bid === 'nova' ? $nove[$b['typ']] : Bloky::NAZVY[$b['typ']]), $h, 'cast', true, ['cast' => $id]);
}

/** Úkony bloku v časti stránky (ako akcia_blok pri novinke). */
function akcia_blok_casti(string $a): void
{
    $id = (string)($_POST['cast'] ?? ''); $bid = (string)($_POST['b'] ?? '');
    if (!preg_match('/^[a-z0-9-]{1,80}$/', $id)) Ui::presmeruj('casti', [], 'Časť stránky neexistuje.', 'chyba');
    $D = Zmena::pracovne();
    [$p, $o, $n, , $e] = Obsah::castNaUpravu($D, $id);
    if ($e) Ui::presmeruj('casti', [], $e, 'chyba');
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
            $subor = array_filter($_FILES, fn($f) => is_array($f) && in_array(UPLOAD_ERR_OK, (array)($f['error'] ?? []), true));
            Ui::presmeruj('blok', $q, $e . ($subor && $nb !== null ? ' Fotku alebo súbor vyberte znova.' : ''), 'chyba');
        }
        if ($e = Zmena::ulozKoncept($X, $popis, $spat)) { $znova(); Ui::presmeruj('blok', $q, preg_replace('/ Urobte úpravu znova\.$/u', '', $e) . ' To, čo ste napísali, ostalo vo formulári: skontrolujte to a uložte znova.', 'chyba'); }
        Ui::presmeruj('cast', ['cast' => $id], 'Uložené do rozpracovanej zmeny. Keď skončíte, ťuknite Pozrieť náhľad.');
    }
    if ($a === 'blok-zmazat') [$X, $e] = Obsah::blokCastiZmazat($D, $id, $bid, $_POST['verzia'] ?? -1);
    else [$X, $e] = Obsah::blokCastiPosun($D, $id, $bid, $a === 'blok-vyssie' ? -1 : 1, $_POST['verzia'] ?? -1);
    if (!$e) $e = Zmena::ulozKoncept($X, $popis, $spat);
    if ($e) Ui::presmeruj('cast', ['cast' => $id], $e, 'chyba');
    Ui::presmeruj('cast', ['cast' => $id], $a === 'blok-zmazat' ? 'Časť je odstránená v rozpracovanej zmene. Keď skončíte, ťuknite Pozrieť náhľad.' : null);
}

function obrazovka_blok(): void
{
    if (isset($_GET['cast'])) obrazovka_blok_casti();
    $D = Zmena::pracovne();
    $id = (string)($_GET['id'] ?? ''); $bid = (string)($_GET['b'] ?? '');
    $i = Obsah::index($D, $id);
    if ($i === null) Ui::chyba('Novinka neexistuje.', 404);
    $n = $D['novinky']['novinky'][$i];
    if (!array_key_exists('bloky', $n)) Ui::presmeruj('novinka', ['id' => $id], 'Obsah tejto novinky sa zatiaľ nedá upravovať.', 'chyba');
    if ($bid === 'nova') {
        $typ = (string)($_GET['typ'] ?? '');
        if (!in_array($typ, Bloky::NOVE, true)) Ui::presmeruj('novinka', ['id' => $id], 'Neznámy druh bloku.', 'chyba');
        $b = ['typ' => $typ];
    } else {
        $j = Obsah::indexBloku($n, $bid);
        if ($j === null) Ui::presmeruj('novinka', ['id' => $id], 'Táto časť stránky už neexistuje.', 'chyba');
        $b = $n['bloky'][$j];
    }
    // po chybe: formulár s tým, čo majiteľ napísal (len pre ten istý blok)
    $f = $_SESSION['blok_formular'] ?? null; unset($_SESSION['blok_formular']);
    $P = is_array($f) && ($f['id'] ?? '') === $id && ($f['b'] ?? '') === $bid && is_array($f['post'] ?? null) ? $f['post'] : null;
    $nove = ['cennik' => 'Nový cenník', 'nadpis' => 'Nový nadpis', 'text' => 'Nový text', 'zoznam' => 'Nový zoznam', 'fotky' => 'Nové fotky', 'pdf' => 'Nové PDF'];
    $h = '<p class="vela">Novinka „' . Ui::e($n['nazov']) . '“. Po uložení sa vrátite na novinku.</p>' . formular_bloku($n, $b, $bid, $P);
    Ui::stranka($bid === 'nova' ? $nove[$b['typ']] : Bloky::NAZVY[$b['typ']] . ' na stránke novinky', $h, 'novinka', true, ['id' => $id]);
}

/** Úkony obrazovky bloku: blok-ulozit, blok-pridat, blok-zmazat, blok-vyssie, blok-nizsie. */
function akcia_blok(string $a): void
{
    if (isset($_POST['cast'])) akcia_blok_casti($a);
    $id = (string)($_POST['id'] ?? ''); $bid = (string)($_POST['b'] ?? '');
    if (!preg_match('/^[a-z0-9-]{1,80}$/', $id)) Ui::presmeruj('novinky', [], 'Novinka neexistuje.', 'chyba');
    $D = Zmena::pracovne();
    $i = Obsah::index($D, $id);
    if ($i === null) Ui::presmeruj('novinky', [], 'Novinka neexistuje.', 'chyba');
    $popis = 'Novinka: ' . $D['novinky']['novinky'][$i]['nazov'];
    $spat = ['novinka', ['id' => $id]];
    if ($a === 'blok-pridat') {
        $typ = (string)($_POST['typ'] ?? '');
        if (!in_array($typ, Bloky::NOVE, true) || !array_key_exists('bloky', $D['novinky']['novinky'][$i])) Ui::presmeruj('novinka', ['id' => $id], 'Tento druh obsahu sa nedá pridať.', 'chyba');
        Ui::presmeruj('blok', ['id' => $id, 'b' => 'nova', 'typ' => $typ]);
    }
    if ($a === 'blok-ulozit') {
        $q = ['id' => $id, 'b' => preg_match('/^([a-f0-9]{6}|nova)$/', $bid) ? $bid : ''] + ($bid === 'nova' ? ['typ' => (string)($_POST['typ'] ?? '')] : []);
        $znova = function () use ($id, $bid) {   // formulár po chybe ukáže, čo majiteľ napísal (súbory treba vybrať znova)
            $_SESSION['blok_formular'] = ['id' => $id, 'b' => $bid, 'post' => array_intersect_key($_POST, array_flip(['nadpis', 'podnadpis', 'poznamka', 'text', 'velkost', 'poradie', 'r', 't', 'f', 'o', 'v', 'foto_popis', 'pdf_text']))];
        };
        if (!isset($_POST['_cely'])) { $znova(); Ui::presmeruj('blok', $q, 'Formulár prišiel na server neúplný (priveľa polí naraz). Nič sa neuložilo. Rozdeľte obsah do dvoch blokov alebo zavolajte programátora.', 'chyba'); }
        [$X, $e, $var, $nb] = Obsah::blok($D, $id, $bid, $_POST, $_FILES);
        if ($e) {
            if ($nb !== null) $znova();
            $subor = array_filter($_FILES, fn($f) => is_array($f) && in_array(UPLOAD_ERR_OK, array_merge([], ...array_map(fn($x) => (array)$x, (array)($f['error'] ?? []))), true));
            Ui::presmeruj('blok', $q, $e . ($subor && $nb !== null ? ' Fotku alebo súbor vyberte znova.' : ''), 'chyba');
        }
        if ($e = Zmena::ulozKoncept($X, $popis, $spat)) { $znova(); Ui::presmeruj('blok', $q, preg_replace('/ Urobte úpravu znova\.$/u', '', $e) . ' To, čo ste napísali, ostalo vo formulári: skontrolujte to a uložte znova.', 'chyba'); }
        Ui::presmeruj('novinka', ['id' => $id], 'Uložené do rozpracovanej zmeny. Keď skončíte, ťuknite Pozrieť náhľad.' . ($var ? ' ' . implode(' ', $var) : ''));
    }
    $var = [];
    if ($a === 'blok-zmazat') [$X, $e, $var] = Obsah::blokZmazat($D, $id, $bid, $_POST['verzia'] ?? -1);
    else [$X, $e] = Obsah::blokPosun($D, $id, $bid, $a === 'blok-vyssie' ? -1 : 1, $_POST['verzia'] ?? -1);
    if (!$e) $e = Zmena::ulozKoncept($X, $popis, $spat);
    if ($e) Ui::presmeruj('novinka', ['id' => $id], $e, 'chyba');
    Ui::presmeruj('novinka', ['id' => $id], $a === 'blok-zmazat' ? 'Časť stránky je odstránená v rozpracovanej zmene. Keď skončíte, ťuknite Pozrieť náhľad.' . ($var ? ' ' . implode(' ', $var) : '') : null);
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
