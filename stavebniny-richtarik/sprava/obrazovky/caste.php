<?php
// Časté otázky: zoznam po témach (↑ ↓, premenovanie a poradie tém, + Pridať otázku) a obrazovka jednej otázky (otázka,
// odpoveď s tlačidlami na vloženie hodín, dátumu cenníka, telefónu a zliav, téma, náhradná veta pri väzbe na akciu).
// Uloženie ide do rozpracovanej zmeny a späť na zoznam; na web až po náhľade a Zverejniť (Caste.php).
defined('SPRAVA') || exit;

/** Tlačidlá, ktoré vložia slovo (premennú) do textového poľa s id $pole (sprava.js data-vloz). */
function cipy_vlozit(string $pole, array $slova): string
{
    $h = '<div class="cipy vloz" role="group" aria-label="Vložiť do textu">';
    foreach ($slova as $s) $h .= '<button type="button" class="tl maly" data-vloz="' . Ui::e($s) . '" data-pole="' . Ui::e($pole) . '">' . Ui::e($s) . '</button>';
    return $h . '</div>';
}

function obrazovka_caste(): void
{
    $D = Zmena::pracovne();
    $n = count($D['caste']['otazky']);
    $h = '<p class="vela">' . Ui::pocet($n, '%d otázka', '%d otázky', '%d otázok') . ' na stránke Časté otázky. Rovnaké odpovede dáva aj chat na webe. Poradie tu je poradie na stránke.</p>'
       . '<p><a class="tl hlavne siroke" href="' . Ui::e(Ui::url('otazka', ['id' => 'nova'])) . '">+ Pridať otázku</a></p>';
    $sk = Caste::skupiny($D);
    $temy = array_keys(Caste::temy($D));
    foreach ($sk as $t => [$nadpis, $ind]) {
        $h .= '<h2>' . Ui::e($nadpis) . '</h2>';
        if ($t !== '') {
            $j = array_search($t, $temy, true);
            $h .= '<details class="tema"><summary>Premenovať alebo posunúť tému</summary><form method="post" action="index.php?s=caste">' . Ui::csrf() . '<input type="hidden" name="a" value="tema"><input type="hidden" name="tema" value="' . Ui::e($t) . '">'
                . '<label class="pole"><span>Názov témy na webe</span><input name="nadpis" value="' . Ui::e(Caste::naSlova($nadpis)) . '" data-pocitadlo data-max="' . Caste::TEMA . '"></label><button class="tl druhe siroke" type="submit">Uložiť názov</button></form>'
                . '<div class="posun">' . ($j > 0 ? Ui::tlacidlo('tema-vyssie', '↑ Téma vyššie', 'maly', ['tema' => $t], 'caste') : '') . ($j < count($temy) - 1 ? Ui::tlacidlo('tema-nizsie', '↓ Téma nižšie', 'maly', ['tema' => $t], 'caste') : '') . '</div></details>';
        }
        $h .= '<ul class="zoznam bloky">';
        foreach ($ind as $k => $i) {
            $o = $D['caste']['otazky'][$i];
            $nahr = isset($o['vazba']) && Caste::nahradena($D, $o);
            $h .= '<li><a class="riadok" href="' . Ui::e(Ui::url('otazka', ['id' => $o['id']])) . '"><b>' . Ui::e($o['otazka']) . '</b><small>' . Ui::e(mb_substr(Caste::naSlova($o['odpoved']), 0, 80)) . (mb_strlen($o['odpoved']) > 80 ? '…' : '') . '</small>'
                . ($nahr ? '<span class="znak sivy">na webe náhradná veta</span>' : '') . '</a><div class="posun">'
                . ($k > 0 ? Ui::tlacidlo('otazka-vyssie', '↑', 'maly', ['id' => $o['id']], 'caste') : '') . ($k < count($ind) - 1 ? Ui::tlacidlo('otazka-nizsie', '↓', 'maly', ['id' => $o['id']], 'caste') : '') . '</div></li>';
        }
        $h .= '</ul>';
    }
    Ui::stranka('Časté otázky', $h, 'dalsie');
}

function obrazovka_otazka(): void
{
    $D = Zmena::pracovne();
    $id = (string)($_GET['id'] ?? '');
    $nova = $id === 'nova';
    $i = $nova ? null : Caste::index($D, $id);
    if (!$nova && $i === null) Ui::presmeruj('caste', [], 'Táto otázka už neexistuje.', 'chyba');
    $o = $nova ? ['otazka' => '', 'odpoved' => '', 'tema' => array_key_first(Caste::temy($D)) ?? ''] : $D['caste']['otazky'][$i];
    $f = $_SESSION['formular'] ?? null; unset($_SESSION['formular']);
    $f = is_array($f) && ($f['id'] ?? '') === $id ? $f : null;
    $v = fn($k, $d) => is_string($f[$k] ?? null) ? $f[$k] : $d;
    $slova = array_values(Caste::SLOVA);
    if (!Vykreslenie::zlavy($D)) $slova = array_values(array_diff($slova, ['[zľava v hotovosti]', '[zľava kartou]']));
    $slova = array_values(array_diff($slova, ['[Otváracie hodiny]']));
    $h = '<form method="post" action="' . Ui::e(Ui::url('otazka', ['id' => $id])) . '">' . Ui::csrf() . '<input type="hidden" name="a" value="otazka"><input type="hidden" name="id" value="' . Ui::e($id) . '">'
       . '<label class="pole"><span>Otázka</span><input name="otazka" required value="' . Ui::e($v('otazka', Caste::naSlova($o['otazka']))) . '" data-pocitadlo data-max="' . Caste::OTAZKA . '" placeholder="napr. Máte otvorené aj cez obed?"></label>'
       . '<label class="pole"><span>Odpoveď</span><textarea id="odpoved" name="odpoved" required rows="7" data-pocitadlo data-max="' . Caste::ODPOVED . '">' . Ui::e($v('odpoved', Caste::naSlova($o['odpoved']))) . '</textarea></label>'
       . '<p class="pomocka">Slová v hranatých zátvorkách web doplní sám a zmenia sa, keď ich zmeníte v správe: [otváracie hodiny], [dátum cenníka], [telefón]' . (Vykreslenie::zlavy($D) ? ', [zľava v hotovosti] a [zľava kartou] (napríklad 5 %)' : '') . '. Vložíte ich ťuknutím:</p>'
       . cipy_vlozit('odpoved', $slova);
    // téma
    $temy = Caste::temy($D);
    $akt = $v('tema', Caste::skupina((string)$o['tema']));
    $h .= '<fieldset class="pole"><legend>Téma</legend><select name="tema" aria-label="Téma">';
    foreach ($temy as $t => $n) $h .= '<option value="' . Ui::e($t) . '"' . ($t === $akt ? ' selected' : '') . '>' . Ui::e($n) . '</option>';
    $h .= '<option value="nova"' . ($akt === 'nova' ? ' selected' : '') . '>Nová téma…</option></select>'
        . '<label class="pole"><span>Názov novej témy (len pri „Nová téma“)</span><input name="tema_nova" value="' . Ui::e($v('tema_nova', '')) . '" data-pocitadlo data-max="' . Caste::TEMA . '" placeholder="napr. Reklamácie"></label></fieldset>';
    // väzba na ceny akcie
    if (isset($o['vazba']) && is_array($o['vazba'])) {
        [$ak, $ceny] = Caste::akciaVazby($D, $o['vazba']);
        $h .= '<h2>Cena z akcie</h2><p class="pomocka">' . Ui::e('Odpoveď je naviazaná na ' . ($o['vazba']['ceny'] ? 'ceny ' . implode(', ', $o['vazba']['ceny']) . ' ' : '') . 'v akcii „' . ($ak['nazov'] ?? $o['vazba']['akcia']) . '“. Keď sa niektorá z nich v akcii zmení alebo akcia skončí, ukáže sa na webe namiesto odpovede táto veta:') . '</p>';
        if (Caste::nahradena($D, $o)) $h .= '<div class="hlaska var">Teraz je na webe táto veta, lebo cena v akcii sa zmenila alebo akcia skončila. Ak chcete znova odpoveď, prepíšte v nej cenu podľa akcie.</div>';
        $h .= '<label class="pole"><span>Veta namiesto odpovede</span><textarea id="nahrada" name="nahrada" rows="3" data-pocitadlo data-max="' . Caste::NAHRADA . '">' . Ui::e($v('nahrada', Caste::naSlova($o['vazba']['nahrada']))) . '</textarea></label>';
    }
    $h .= Ui::ulozit() . '</form>';
    if (!$nova) $h .= '<div class="skryt">' . Ui::tlacidlo('otazka-zmazat', 'Odstrániť otázku', 'nebezpecne siroke', ['id' => $id], 'caste', 'Otázka zmizne zo stránky Časté otázky. Pokračovať?') . '</div>';
    Ui::stranka($nova ? 'Nová otázka' : 'Otázka', $h, 'caste');
}

/** Úkony častých otázok: otazka (uložiť), otazka-zmazat, otazka-vyssie, otazka-nizsie, tema, tema-vyssie, tema-nizsie.
 *  Všetko ide do rozpracovanej zmeny a späť na zoznam (náhľad ťukne majiteľ, keď skončí). */
function akcia_caste(string $a): void
{
    $D = Zmena::pracovne();
    $id = (string)($_POST['id'] ?? '');
    $spat = ['caste', []];
    if ($a === 'otazka') {
        $nova = $id === 'nova';
        if (!$nova && !preg_match('/^[a-z0-9-]{1,60}$/', $id)) Ui::presmeruj('caste', [], 'Otázka neexistuje.', 'chyba');
        [$X, $e, $var, $nid] = Caste::otazka($D, $nova ? null : $id, $_POST);
        $znova = function () use ($id) { $_SESSION['formular'] = array_intersect_key($_POST, array_flip(['otazka', 'odpoved', 'tema', 'tema_nova', 'nahrada'])) + ['id' => $id]; };
        if ($e) { $znova(); Ui::presmeruj('otazka', ['id' => $id], $e, 'chyba'); }
        if ($e = Zmena::ulozKoncept($X, 'Časté otázky', $spat)) { $znova(); Ui::presmeruj('otazka', ['id' => $id], preg_replace('/ Urobte úpravu znova\.$/u', '', $e) . ' To, čo ste napísali, ostalo vo formulári: skontrolujte to a uložte znova.', 'chyba'); }
        // Pozrieť a zverejniť → náhľad; Uložiť a zmeniť ešte niečo → zoznam otázok (alebo odkiaľ sa otázka otvorila)
        if (($_POST['po'] ?? '') !== 'spat') { if ($var) $_SESSION['varovania'] = $var; Ui::presmeruj('nahlad'); }
        [$ks, $kq] = Ui::odkial() ?? $spat;
        Ui::presmeruj($ks, $kq, Ui::VETA_ULOZENE . ($var ? ' ' . implode(' ', $var) : ''));
    }
    if ($a === 'otazka-zmazat') [$X, $e] = Caste::zmazat($D, $id);
    elseif ($a === 'otazka-vyssie' || $a === 'otazka-nizsie') [$X, $e] = Caste::posun($D, $id, $a === 'otazka-vyssie' ? -1 : 1);
    elseif ($a === 'tema') [$X, $e] = Caste::temaUloz($D, (string)($_POST['tema'] ?? ''), $_POST['nadpis'] ?? '');
    else [$X, $e] = Caste::temaPosun($D, (string)($_POST['tema'] ?? ''), $a === 'tema-vyssie' ? -1 : 1);
    if (!$e) $e = Zmena::ulozKoncept($X, 'Časté otázky', $spat);
    if ($e) Ui::presmeruj('caste', [], $e, 'chyba');
    Ui::presmeruj('caste', [], $a === 'otazka-zmazat' ? 'Otázka je odstránená. Na webe to bude, až keď ťuknete Pozrieť a zverejniť.' : ($a === 'tema' ? 'Uložené. Keď skončíte, ťuknite Pozrieť a zverejniť.' : null));
}
