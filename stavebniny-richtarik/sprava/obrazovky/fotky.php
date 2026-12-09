<?php
// Fotky z telefónu alebo počítača na všetkých miestach rovnako: nahratie jednej fotky (odpoveď JSON pre sprava.js),
// hárok fotky (vymeniť na tom istom mieste, popis, poradie, odstrániť, čo musí byť vždy vidieť) a pridanie viacerých
// fotiek naraz. Miesto je vždy kľúč zo zoznamu (Miesto), fotka jej id; cesta k súboru z formulára nikdy.
defined('SPRAVA') || exit;

/** Odpoveď pre sprava.js (nahrávanie fotky): JSON, prehliadač ho nesmie čítať ako stránku (nosniff v Pristup::hlavicky). */
function odpoved_json(array $d, int $kod = 200): void
{
    Pristup::hlavicky();
    http_response_code($kod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** POST a=fotka-nahrat (prihlásený, s kontrolným poľom formulára): jedna fotka pre miesto $_POST['miesto'] a pole
 *  $_POST['pole']. Fotka sa spracuje hneď (Subory::fotkaUcel podľa účelu miesta) a vráti sa jej značka; do údajov sa
 *  dostane až uložením formulára, ktorý značku pošle. */
function akcia_fotka_nahrat(): void
{
    $m = Miesto::najdi(Zmena::pracovne(), $_POST['miesto'] ?? null);
    $pole = is_string($_POST['pole'] ?? null) && preg_match('/\A[a-z_]{1,30}(\[[a-z0-9_]{1,12}\])?\z/', $_POST['pole']) ? $_POST['pole'] : null;
    if (!$m || !$m['fotky'] || $pole === null) odpoved_json(['ok' => false, 'veta' => 'Na toto miesto sa fotka nahrať nedá. Načítajte stránku znova.']);
    $f = Nahravky::suboryPola($_FILES, 'foto');
    if (count($f) !== 1) odpoved_json(['ok' => false, 'veta' => 'Fotka neprišla celá. Skúste to znova.']);
    $nazov = Kontrola::text($_POST['nazov'] ?? '', 60);
    if ($nazov === '') $nazov = (string)($m['album_nadpis'] ?? preg_replace('/^(Akcia|Novinka|Nová akcia|Nová novinka) ?/u', '', $m['nazov']));
    $o = Subory::fotkaUcel($f[0], $nazov !== '' ? $nazov : 'fotka', $m['ucel']);
    if (is_string($o)) odpoved_json(['ok' => false, 'veta' => $o]);
    $var = $o['varovanie'] ?? null;
    $t = Nahravky::vytvor('fotka', $m['kluc'], $pole, $o);
    odpoved_json(['ok' => true, 't' => $t, 'nahlad' => '../' . Miesto::nahlad($o), 'w' => $o['w'], 'h' => $o['h'],
                  'kB' => (int)round((int)@filesize(Nastavenie::w($o['velka'])) / 1024), 'varovanie' => $var]);
}

/** Fotky miesta pre mriežku Ui::fotky: id, najmenší súbor, popis, najdôležitejšie miesto a poznámka (skrytá, nie je na webe). */
function fotky_mriezky(array $DK, array $m): array
{
    $von = [];
    foreach (Miesto::fotky($DK, $m) as $f) {
        $znak = !($f['viditelna'] ?? true) ? 'skrytá' : ($m['druh'] === 'galeria' && !Vykreslenie::fotka_na_webe($DK, $f) ? 'nie je na webe' : '');
        $von[] = ['id' => Miesto::idFotky($f), 'src' => Miesto::nahlad($f), 'popis' => Bloky::bezTucneho(Miesto::popisFotky($f)), 'pos' => (string)($f['pos'] ?? ''), 'znak' => $znak];
    }
    return $von;
}

/** Odkazy na stránky webu, kde fotka je. Stránka, ktorá ešte nie je na webe (nová akcia alebo novinka v rozpracovanej
 *  zmene), je len menom: odkaz by nikam neviedol. */
function foto_stranky(array $m): string
{
    $h = '';
    foreach ($m['stranky'] as $p => $n)
        $h .= ($h === '' ? '' : ', ') . (is_file(Nastavenie::w($p)) ? '<a href="' . Ui::e(Ui::web($p)) . '" target="_blank" rel="noopener">' . Ui::e($n) . ' ↗</a>' : Ui::e($n) . ' (ešte nie je na webe)');
    return $h;
}

const FOTO_VYREZY = ['tel' => 'Takto ju uvidí telefón', 'pc' => 'Takto ju uvidí počítač', 'karta' => 'Takto je na malej karte v zozname', 'mini' => 'Takto je na malom obrázku'];

/** Výber „hore / v strede / dole“ (0, 50, 100), ktorý je najbližšie k miestu $v (0 až 1). */
function foto_blizko(float $v): int { return $v < 0.34 ? 0 : ($v > 0.66 ? 100 : 50); }

/** Miesto, ktoré musí byť na fotke vždy vidieť, z formulára hárka: presné ťuknutie na fotku (bx, by) má prednosť pred
 *  výberom hore / v strede / dole (x, y). Výber, ktorý majiteľ nezmenil, miesto nemení (fotka s presne označeným miestom
 *  by inak pri uložení popisu skočila na najbližšie z deviatich). Vráti [x, y] alebo null (nič sa nemení). */
function foto_stred_z_formulara(array $post, array $f): ?array
{
    $x = $post['bx'] ?? ''; $y = $post['by'] ?? '';
    if (is_string($x) && $x !== '' && is_string($y) && $y !== '') return [$x, $y];
    $x = $post['x'] ?? null; $y = $post['y'] ?? null;
    if (!is_string($x) || !is_string($y)) return null;
    $pos = Subory::pos($f['pos'] ?? '');
    return $x === (string)foto_blizko($pos[0]) && $y === (string)foto_blizko($pos[1]) ? null : [$x, $y];
}

/** Hárok fotky: index.php?s=foto&m=<miesto>&foto=<id>. Všetko funguje aj bez JS. */
function obrazovka_foto(): void
{
    $D = Zmena::pracovne(); $DK = Zmena::sKonstantami($D);
    $m = Miesto::najdi($D, $_GET['m'] ?? null);
    if (!$m || !$m['zoznam']) Ui::presmeruj('', [], 'Táto fotka sa tu už nedá upraviť.', 'chyba');
    $fotky = Miesto::fotky($D, $m);
    $id = is_string($_GET['foto'] ?? null) ? $_GET['foto'] : '';
    $i = null;
    foreach ($fotky as $k => $x) if (Miesto::idFotky($x) === $id) { $i = $k; break; }
    if ($i === null) Ui::presmeruj($m['spat'][0], $m['spat'][1], isset($_SESSION['sprava']) ? null : 'Táto fotka tu už nie je.', 'var');
    $f = $fotky[$i];
    $skryta = !($f['viditelna'] ?? true);
    $neplati = !$skryta && $m['druh'] === 'galeria' && !Vykreslenie::fotka_na_webe($DK, $f);
    $galeria = $m['druh'] === 'galeria';
    $popis = Miesto::popisFotky($f);
    // popis, ktorý sa neuložil (krátky, dlhý): pole ukáže, čo majiteľ napísal
    $fo = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $napisane = is_array($fo) && ($fo['a'] ?? '') === 'foto-popis' && ($fo['miesto'] ?? '') === $m['kluc'] && ($fo['foto'] ?? '') === $id && is_string($fo['popis'] ?? null) ? mb_substr($fo['popis'], 0, 300) : null;
    $pos = Subory::pos($f['pos'] ?? '');
    $skryte = '<input type="hidden" name="miesto" value="' . Ui::e($m['kluc']) . '"><input type="hidden" name="foto" value="' . Ui::e($id) . '">';
    $ciel = Ui::e(Ui::url('foto', ['m' => $m['kluc'], 'foto' => $id]));
    $form = fn(string $a, string $navyse = '') => '<form method="post" action="' . $ciel . '"' . $navyse . '>' . Ui::csrf() . '<input type="hidden" name="a" value="' . $a . '">' . $skryte;
    $velky = ($f['zdroj'] ?? '') === 'sprava' || $galeria ? (string)$f['src'] : (string)($f['src'] ?? '');
    $h = '<p class="vela">' . Ui::e($m['nazov']) . (count($fotky) > 1 ? '. Fotka ' . ($i + 1) . ' z ' . count($fotky) : '') . '.</p>';
    if ($skryta) $h .= '<div class="hlaska var">Fotka je skrytá. Na webe nie je.</div>';
    if ($neplati) $h .= '<div class="hlaska var">Na webe sa neukazuje: údaje na obrázku sa líšia od údajov v správe. Vymeňte ho za obrázok s novými údajmi.</div>';
    // najdôležitejšie miesto: len tam, kde web fotku orezáva (dlaždica v galérii, výrezy pre telefón)
    $maStred = Miesto::maStred($m, $f);
    $h .= '<div class="foto-velka"' . ($maStred ? ' data-stred' : '') . '><img src="../' . Ui::e($velky) . '" alt="' . Ui::e($popis !== '' ? Bloky::bezTucneho($popis) : 'Fotka bez popisu') . '" width="' . (int)($f['w'] ?? 0) . '" height="' . (int)($f['h'] ?? 0) . '">'
        . ($maStred ? '<span class="bod" data-x="' . (int)round($pos[0] * 100) . '" data-y="' . (int)round($pos[1] * 100) . '" hidden></span>' : '') . '</div>';
    if ($maStred) {
        $vyber = function (string $meno, array $mozn, int $akt, string $navyse): string {
            $o = '';
            foreach ($mozn as $v => $n) $o .= '<option value="' . $v . '"' . ($v === $akt ? ' selected' : '') . '>' . $n . '</option>';
            return '<select name="' . $meno . '"' . $navyse . '>' . $o . '</select>';
        };
        // výber patrí k formuláru s popisom (atribút form): uloží ho „Uložiť miesto“ aj obe tlačidlá uloženia dole
        $kForm = ' form="f-popis"';
        $h .= '<fieldset class="pole stred-pole"><legend>Čo musí byť na fotke vždy vidieť</legend>'
            . '<p class="pomocka js-len">Ťuknite na to miesto na fotke hore, alebo vyberte tu. Web podľa neho fotku oreže na telefóne aj na počítači.</p>'
            . '<div class="dva-stlpce"><label class="pole"><span>Zvisle</span>' . $vyber('y', [0 => 'hore', 50 => 'v strede', 100 => 'dole'], foto_blizko($pos[1]), $kForm) . '</label>'
            . '<label class="pole"><span>Vodorovne</span>' . $vyber('x', [0 => 'vľavo', 50 => 'v strede', 100 => 'vpravo'], foto_blizko($pos[0]), $kForm) . '</label></div>'
            . '<input type="hidden" name="bx" value=""' . $kForm . '><input type="hidden" name="by" value=""' . $kForm . '>'
            . '<button class="tl druhe siroke" type="submit" name="po" value="miesto"' . $kForm . '>Uložiť miesto</button></fieldset>';
        $vyrezy = '';
        foreach ($f['vyrezy'] ?? [] as $meno => $v) if (isset(FOTO_VYREZY[$meno]) && is_string($v['src'] ?? null) && preg_match(Bloky::CESTA, $v['src']))
            $vyrezy .= '<figure class="vyrez"><img src="../' . Ui::e($v['src']) . '" alt="" width="' . (int)$v['w'] . '" height="' . (int)$v['h'] . '" loading="lazy"><figcaption>' . FOTO_VYREZY[$meno] . '</figcaption></figure>';
        if ($vyrezy !== '') $h .= '<div class="vyrezy">' . $vyrezy . '</div>';
    }
    // vymeniť na tom istom mieste: s JS sa po výbere fotka nahrá a hneď vymení; bez JS ju pošle tlačidlo Vymeniť
    $h .= '<h2>Vymeniť fotku</h2><p class="pomocka">Nová fotka bude na tom istom mieste a s tým istým popisom.</p>'
        . $form('foto-vymenit', ' enctype="multipart/form-data" class="vymenit" data-po-nahrati') . Ui::fotka('foto', $m['kluc'], ['nadpis' => 'Vymeniť z telefónu alebo počítača', 'povinne' => true])
        . '<div class="bez-fronty"><button class="tl druhe siroke" type="submit">Vymeniť</button></div></form>';
    // popis a tlačidlá uloženia
    $h .= $form('foto-popis', ' id="f-popis"') . '<label class="pole"><span>Čo je na fotke</span><input name="popis" value="' . Ui::e($napisane ?? $popis) . '" data-pocitadlo data-max="120"'
        . ($galeria ? ' required' : '') . '><small>' . ($galeria ? 'Čítajú to nevidiaci a Google, napríklad „Palety tehál v areáli predajne“.' : ($m['druh'] === 'hlavicka' ? 'Nepovinné. Na stránke to nie je vidieť; čítajú to nevidiaci a Google.' : 'Nepovinné. Ukáže sa pod fotkou.')) . '</small></label>'
        . '</form>';
    // poradie (len keď je na mieste viac fotiek), skrytie, odstránenie
    if (count($fotky) > 1) $h .= '<h2>Poradie</h2><div class="posun siroky">'
        . ($i > 0 ? Ui::tlacidlo('foto-posun', '← Posunúť dopredu', 'druhe', ['miesto' => $m['kluc'], 'foto' => $id, 'smer' => '-1'], 'foto') : '')
        . ($i < count($fotky) - 1 ? Ui::tlacidlo('foto-posun', 'Posunúť dozadu →', 'druhe', ['miesto' => $m['kluc'], 'foto' => $id, 'smer' => '1'], 'foto') : '') . '</div>';
    $h .= '<div class="skryt">';
    if ($galeria) $h .= $skryta ? Ui::tlacidlo('galeria-zobrazit', 'Znova zobraziť fotku', 'druhe siroke', ['album' => $m['album'], 'foto' => $id], 'galeria')
                               : Ui::tlacidlo('galeria-skryt', 'Skryť fotku z webu', 'druhe siroke', ['album' => $m['album'], 'foto' => $id], 'galeria', 'Fotka zmizne z webu, v správe ostane. Pokračovať?');
    $h .= Ui::tlacidlo('foto-zmazat', 'Odstrániť fotku', 'nebezpecne siroke', ['miesto' => $m['kluc'], 'foto' => $id], 'foto', 'Fotka sa odstráni z webu aj zo správy. Vrátiť sa dá v Zmenách. Pokračovať?') . '</div>';
    if ($m['stranky']) $h .= '<p class="pomocka">Táto fotka je na stránke: ' . foto_stranky($m) . '</p>';
    // dve tlačidlá uloženia na konci obrazovky (lišta stále na dosah palca) patria k popisu fotky
    $h .= Ui::ulozit(true, 'f-popis');
    Ui::stranka('Fotka', $h, $m['spat'][0], true, $m['spat'][1]);
}

/** Úkony s fotkami miesta: fotky-pridat, foto-vymenit, foto-popis, foto-posun, foto-zmazat, foto-stred. Každý uloží do
 *  rozpracovanej zmeny; na web až po náhľade a ťuknutí Zverejniť. */
function akcia_foto(string $a): void
{
    $D = Zmena::pracovne(); $predtym = $D;
    $m = Miesto::najdi($D, $_POST['miesto'] ?? null);
    if (!$m || !$m['zoznam']) Ui::presmeruj('', [], 'Toto miesto na fotky už neexistuje. Otvorte obrazovku znova.', 'chyba');
    $id = is_string($_POST['foto'] ?? null) && preg_match(Miesto::ID_FOTKY, $_POST['foto']) ? $_POST['foto'] : '';
    $pred = array_map([Miesto::class, 'idFotky'], Miesto::fotky($D, $m));
    $idx = array_search($id, $pred, true);
    $galeria = $m['druh'] === 'galeria';
    $var = [];
    // úkon s jednou fotkou: fotka s týmto id musí byť na tomto mieste (id z iného albumu alebo novinky neplatí)
    if ($a !== 'fotky-pridat' && $idx === false) Ui::presmeruj($m['spat'][0], $m['spat'][1], 'Fotka neexistuje. Otvorte obrazovku znova.', 'chyba');
    switch ($a) {
        case 'fotky-pridat':
            [$nove, $e, $var] = Nahravky::fotky($_POST, $_FILES, 'foto', $m['kluc'], $m['ucel'], $m['album_nadpis'] ?? $m['nazov'], $m['najviac']);
            if (!$e && !$nove) $e = 'Nevybrali ste fotku.';
            if (!$e) [$D, $e] = Miesto::pridaj($D, $m, $nove);
            // z obrazovky Pridať fotky (odkiaľ f): chyba ostane na nej, so vybranými fotkami
            if ($e && Ui::odkialKod() === 'f') Ui::presmeruj('fotky-pridat', ['m' => $m['kluc'], 'z' => 'f'], $e, 'chyba');
            if ($e) Ui::presmeruj($m['spat'][0], $m['spat'][1], $e, 'chyba');
            uloz_a_nahlad($D, null, $galeria ? (count($nove) > 1 ? 'Nové fotky v galérii' : 'Nová fotka v galérii') : $m['popis'], $m['spat'][0], $m['spat'][1], $var,
                count($nove) > 1 ? 'Fotky sú pridané. Na webe budú, až keď ťuknete Pozrieť a zverejniť.' : 'Fotka je pridaná. Na webe bude, až keď ťuknete Pozrieť a zverejniť.');
        case 'foto-vymenit':
            [$nove, $e, $var] = Nahravky::fotky($_POST, $_FILES, 'foto', $m['kluc'], $m['ucel'], $m['album_nadpis'] ?? $m['nazov']);
            if (!$e && !$nove) $e = 'Nevybrali ste fotku.';
            if (!$e) [$D, $e] = Miesto::vymen($D, $m, $id, $nove[0]);
            $popis = $galeria ? 'Nahradená fotka v galérii' : $m['popis']; $hotovo = 'Fotka je vymenená. Na webe bude, až keď ťuknete Pozrieť a zverejniť.';
            break;
        case 'foto-popis':
            // formulár hárka: popis fotky a (kde web fotku orezáva) miesto, ktoré musí byť vždy vidieť. Tri tlačidlá:
            // Uložiť miesto (po = miesto) ostane na hárku, Pozrieť a zverejniť → náhľad, Uložiť a zmeniť ešte niečo → späť na fotky
            $pred = $D; $popis = $galeria ? 'Popis fotky v galérii' : $m['popis'];
            $st = foto_stred_z_formulara($_POST, Miesto::fotky($D, $m)[$idx]);
            [$D, $e] = $st === null ? [$D, null] : Miesto::stred($D, $m, $id, $st[0], $st[1]);
            if (!$e) { $sMiestom = $D; [$D, $e] = Miesto::popis($D, $m, $id, $_POST['popis'] ?? ''); if (!$e && $galeria && $D === $sMiestom && $D !== $pred) $popis = 'Výrez fotky v galérii'; }
            if ($e) { $_SESSION['formular'] = $_POST; Ui::presmeruj('foto', ['m' => $m['kluc'], 'foto' => $id], $e, 'chyba'); }
            if (($_POST['po'] ?? '') === 'miesto') { $hotovo = 'Uložené. Web fotku oreže okolo tohto miesta.'; break; }
            // nič sa nezmenilo (majiteľ si fotku len pozrel): nevznikne prázdna rozpracovaná zmena
            if ($D === $predtym) {
                if (($_POST['po'] ?? '') !== 'spat' && Zmena::koncept()) Ui::presmeruj('nahlad');
                Ui::presmeruj($m['spat'][0], $m['spat'][1], ($_POST['po'] ?? '') === 'spat' ? null : 'Na fotke ste nič nezmenili.', 'var');
            }
            uloz_a_nahlad($D, null, $popis, $m['spat'][0], $m['spat'][1]);
        case 'foto-posun':
            [$D, $e] = Miesto::posun($D, $m, $id, ($_POST['smer'] ?? '') === '-1' ? -1 : 1);
            $popis = $galeria ? 'Poradie fotiek v galérii' : $m['popis']; $hotovo = null;
            break;
        case 'foto-stred':
            $st = foto_stred_z_formulara($_POST, Miesto::fotky($D, $m)[$idx]);
            [$D, $e] = $st === null ? [$D, null] : Miesto::stred($D, $m, $id, $st[0], $st[1]);
            $popis = $galeria ? 'Výrez fotky v galérii' : $m['popis']; $hotovo = 'Uložené. Web fotku oreže okolo tohto miesta.';
            break;
        case 'foto-zmazat':
            [$D, $e] = Miesto::zmaz($D, $m, $id);
            if (!$e) $e = Zmena::ulozKoncept($D, $galeria ? 'Odstránená fotka v galérii' : $m['popis'], $m['spat']);
            if ($e) Ui::presmeruj('foto', ['m' => $m['kluc'], 'foto' => $id], $e, 'chyba');
            Ui::presmeruj($m['spat'][0], $m['spat'][1], 'Fotka je odstránená. Na webe to bude, až keď ťuknete Pozrieť a zverejniť.');
        default: Ui::chyba('Neznámy úkon.');
    }
    // vymeniť, posunúť, stred: uloží sa a hárok fotky ostane otvorený (vymenená fotka v časti stránky má nové id)
    if ($e) Ui::presmeruj('foto', ['m' => $m['kluc'], 'foto' => $id], $e, 'chyba');
    if ($D === $predtym) Ui::presmeruj('foto', ['m' => $m['kluc'], 'foto' => $id]);   // nič sa nezmenilo (to isté miesto, fotka už na kraji)
    $po = array_map([Miesto::class, 'idFotky'], Miesto::fotky($D, $m));
    $q = ['m' => $m['kluc'], 'foto' => in_array($id, $po, true) ? $id : ($po[$idx === false ? 0 : min($idx, count($po) - 1)] ?? $id)];
    if ($e = Zmena::ulozKoncept($D, $popis, ['foto', $q])) Ui::presmeruj('foto', ['m' => $m['kluc'], 'foto' => $id], $e, 'chyba');
    if ($var) $hotovo = trim(($hotovo ?? '') . ' ' . implode(' ', $var));
    if (($_POST['po'] ?? '') === 'nahlad') Ui::presmeruj('nahlad');
    Ui::presmeruj('foto', $q, $hotovo);
}
