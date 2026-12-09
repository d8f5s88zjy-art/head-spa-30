<?php
// Úkony správy pre novinky, oznamy k otváracím hodinám, fotky galérie, texty stránok a kontakt. Ako Ulohy: z formulára
// vyrobia nové údaje (nič nezapisujú na web), výsledok ide do konceptu a na web až po náhľade a ťuknutí Zverejniť.
defined('SPRAVA') || exit;

final class Obsah
{
    // ---------- oznamy k otváracím hodinám (sviatky, dovolenka, mimoriadne hodiny) ----------
    /** Oznamy, ktorých posledný deň už bol, sa pri ďalšej zmene hodín z údajov vynechajú (na webe ich skryje site.js). */
    public static function bezStarychVynimiek(array $D): array
    {
        $dnes = date('Y-m-d');
        $D['firma']['vynimky'] = array_values(array_filter($D['firma']['vynimky'] ?? [], fn($v) => $v['do'] >= $dnes));
        return $D;
    }

    public static function vynimkaPridat(array $D, array $post): array
    {
        $od = (string)($post['od'] ?? ''); $do = (string)($post['do'] ?? '') ?: $od;
        if (Kontrola::datum($od) === null) return [$D, 'Zadajte, od ktorého dňa oznam platí.'];
        if (Kontrola::datum($do) === null) return [$D, 'Dátum „do“ nie je platný.'];
        if ($do < $od) return [$D, 'Dátum „do“ musí byť rovnaký alebo neskorší ako „od“.'];
        if ($do < date('Y-m-d')) return [$D, 'Tento termín už prešiel.'];
        if ((strtotime($do) - strtotime($od)) / 86400 > 92) return [$D, 'Oznam môže platiť najviac 3 mesiace. Pri dlhšej zmene upravte bežné otváracie hodiny.'];
        $nazov = Kontrola::text($post['nazov'] ?? '', 200);
        if ($nazov !== '' && ($e = Kontrola::chybaTextu($nazov, 'Názov (napríklad Vianoce)', 2, 30))) return [$D, $e];
        $v = ['od' => $od, 'do' => $do, 'nazov' => $nazov, 'zatvorene' => ($post['druh'] ?? 'zatvorene') !== 'otvorene'];
        if (!$v['zatvorene']) {
            $co = (string)($post['cas_od'] ?? ''); $cd = (string)($post['cas_do'] ?? '');
            foreach ([$co, $cd] as $c) if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $c)) return [$D, 'Zadajte čas otvorenia aj zatvorenia v tvare 7:00.'];
            if ($co >= $cd) return [$D, 'Čas zatvorenia musí byť neskôr ako otvorenia.'];
            $v['cas_od'] = $co; $v['cas_do'] = $cd;
        }
        $D = self::bezStarychVynimiek($D);
        if (count($D['firma']['vynimky']) >= 8) return [$D, 'Naraz môže byť najviac 8 oznamov. Najprv odstráňte starší.'];
        $D['firma']['vynimky'][] = $v;
        usort($D['firma']['vynimky'], fn($a, $b) => [$a['od'], $a['do']] <=> [$b['od'], $b['do']]);
        return [$D, null];
    }

    public static function vynimkaZmazat(array $D, int $i): array
    {
        $D = self::bezStarychVynimiekZachovajIndex($D);
        if (!isset($D['firma']['vynimky'][$i])) return [$D, 'Oznam neexistuje.'];
        array_splice($D['firma']['vynimky'], $i, 1);
        return [$D, null];
    }

    private static function bezStarychVynimiekZachovajIndex(array $D): array
    {
        $D['firma']['vynimky'] = array_values($D['firma']['vynimky'] ?? []);
        return $D;
    }

    // ---------- novinky ----------
    public static function index(array $D, string $id): ?int
    {
        foreach ($D['novinky']['novinky'] as $i => $n) if ($n['id'] === $id) return $i;
        return null;
    }

    /** Odseky z textového poľa (prázdny riadok = nový odsek). */
    public static function odseky(string $t): array
    {
        $t = str_replace("\r", '', $t);
        $von = [];
        foreach (preg_split('/\n\s*\n/u', $t) as $o) { $o = Kontrola::text(str_replace("\n", ' ', $o), 2000); if ($o !== '') $von[] = $o; }
        return $von;
    }

    /** Uloží novinku z formulára ($id null = nová). Vráti [$D, chyba, varovania, id]. */
    public static function novinka(array $D, ?string $id, array $post, array $files): array
    {
        $K = Nastavenie::konstanty();
        $i = $id === null ? null : self::index($D, $id);
        if ($id !== null && $i === null) return [$D, 'Novinka neexistuje.', [], $id];
        $stara = $i === null ? null : $D['novinky']['novinky'][$i];
        if ($stara && (int)($post['verzia'] ?? -1) !== (int)$stara['verzia']) return [$D, 'Medzitým túto novinku niekto zmenil. Otvorte ju znova.', [], $id];
        $n = $stara ?? ['id' => '', 'stranka' => '', 'zdroj' => 'sprava', 'viditelna' => true, 'verzia' => 0, 'na_uvode' => false, 'popis_uvod' => null,
                        'karta' => ['druh' => 'prazdna'], 'hlavicka' => null, 'seo' => null, 'odseky' => [], 'fotky' => [], 'pdf' => [],
                        'bloky' => []];   // nová stránka z kostry má oblasť novinka-obsah (zatiaľ prázdnu)
        $nazov = Kontrola::text($post['nazov'] ?? '', 200);
        if ($e = Kontrola::chybaTextu($nazov, 'Názov', 3, 45)) return [$D, $e, [], $id];
        if (Seo::slova($nazov) < 1 || Seo::slova($nazov) > 7) return [$D, 'Názov môže mať najviac 7 slov.', [], $id];
        $popis = Kontrola::text($post['popis'] ?? '', 1000);
        if ($e = Kontrola::chybaTextu($popis, 'Krátky popis', 30, 200)) return [$D, $e, [], $id];
        // text na konci stránky: len keď ho formulár poslal (obrazovka novinky ho nemá, mení sa na obrazovke Text, fotky
        // a PDF na konci stránky – novinkaKoniec); nová novinka touto cestou (bez sprievodcu) text mať musí
        if ($stara === null || array_key_exists('text', $post)) {
            [$odseky, $e] = self::odsekyKonca($post['text'] ?? '');
            if ($e) return [$D, $e, [], $id];
        } else $odseky = $n['odseky'];
        if ($stara === null && !$odseky) return [$D, 'Napíšte aspoň jeden odsek textu novinky.', [], $id];
        // nová novinka: id a stránka
        if ($stara === null) {
            $zaklad = Kontrola::slug($nazov); $slug = $zaklad; $k = 2;
            while (self::index($D, $slug) !== null || is_file(Nastavenie::w("novinky/$slug.html")) || $slug === 'index') $slug = $zaklad . '-' . $k++;
            $n['id'] = $slug; $n['stranka'] = "novinky/$slug.html";
        }
        // SEO (nadpis stránky a texty pre Google): ručne písané (seo.rucne; pôvodné novinky zo starého webu) sa samé
        // nemenia; zložené sa zložia znova pri novej novinke a pri zmene názvu alebo popisu. Polia v časti „Ďalšie
        // nastavenia“: zmenené pole = ručný text, prázdne pole sa zloží (všetky tri prázdne = znova skladať samé).
        $rucne = (bool)($stara['seo']['rucne'] ?? ($n['zdroj'] !== 'sprava'));
        $seoPole = ['h1' => 'seo_h1', 'titulok' => 'seo_titulok', 'popis' => 'seo_popis'];
        $seoForm = [];
        foreach ($seoPole as $k => $pk) if (array_key_exists($pk, $post)) $seoForm[$k] = Kontrola::text($post[$pk], 1000);
        $seoZmenene = count($seoForm) === 3 && ($stara === null ? implode('', $seoForm) !== '' : array_filter($seoPole, fn($pk, $k) => !Bloky::rovnake($seoForm[$k], (string)($stara['seo'][$k] ?? '')), ARRAY_FILTER_USE_BOTH));
        if ($seoZmenene) {
            $z = self::seoNovinky($nazov, $popis, $stara['seo'] ?? null);
            $prazdne = implode('', $seoForm) === '';
            $n['seo'] = ['h1' => $seoForm['h1'] ?: $z['h1'], 'titulok' => $seoForm['titulok'] ?: $z['titulok'], 'popis' => $seoForm['popis'] ?: $z['popis'], 'rucne' => !$prazdne];
            foreach (['h1' => 'Nadpis stránky', 'titulok' => 'Názov pre Google', 'popis' => 'Popis pre Google'] as $k => $nz) if ($e = Kontrola::chybaTextu($n['seo'][$k], $nz, 2, 160)) return [$D, $e, [], $id];
            if ($ch = Seo::chyby($n['seo']['titulok'], Typografia::txt($n['seo']['h1']), Typografia::txt($n['seo']['popis']))) return [$D, implode(' ', $ch) . ' Upravte to v časti „Ďalšie nastavenia“.', [], $id];
        } elseif ($stara === null || (!$rucne && ($stara['nazov'] !== $nazov || $stara['popis'] !== $popis))) {
            $n['seo'] = self::seoNovinky($nazov, $popis, $stara['seo'] ?? null) + (array_key_exists('rucne', $stara['seo'] ?? []) ? ['rucne' => false] : []);
            if ($ch = Seo::chyby($n['seo']['titulok'], Typografia::txt($n['seo']['h1']), Typografia::txt($n['seo']['popis'])))
                return [$D, implode(' ', $ch) . (Seo::slova($nazov) < 2 ? ' Názov má jedno slovo: napíšte nadpis stránky (2 až 7 slov) v časti „Ďalšie nastavenia“.' : ' Skráťte alebo predĺžte názov či krátky popis.'), [], $id];
        }
        // fotky: odstránenie, popisy, nová fotka
        $fotky = [];
        foreach ($n['fotky'] as $j => $f) if (empty($post['foto_zmazat'][$j])) { $f['popis'] = Kontrola::text($post['foto_popis'][$j] ?? ($f['popis'] ?? ''), 200); $fotky[] = $f; }
        foreach ($fotky as $f) if ($f['popis'] !== '' && ($e = Kontrola::chybaTextu($f['popis'], 'Popis fotky', 2, 120))) return [$D, $e, [], $id];
        // nové fotky (viac naraz; značky už nahratých fotiek alebo súbory poslané priamo): popis z poľa má prvá z nich
        $pf = Kontrola::text($post['foto_popis_novy'] ?? '', 200);
        if ($pf !== '' && ($e = Kontrola::chybaTextu($pf, 'Popis fotky', 2, 120))) return [$D, $e, [], $id];
        $kde = 'novinka:' . ($id ?? 'nova');
        [$nove, $e, $varFotky] = Nahravky::fotky($post, $files, 'foto', "$kde:fotky", 'clanok', $nazov, 12);
        if ($e) return [$D, $e, [], $id];
        if (count($fotky) + count($nove) > 12) return [$D, 'Novinka môže mať najviac 12 fotiek.', [], $id];
        foreach ($nove as $j => $o) $fotky[] = Subory::naGaleriu($o, $j === 0 ? $pf : '', 'sprava');
        // PDF
        $pdf = [];
        foreach ($n['pdf'] as $j => $p) if (empty($post['pdf_zmazat'][$j])) $pdf[] = $p;
        [$f, $e] = Nahravky::pdf($post, $files, 'pdf', "$kde:pdf", $nazov);
        if ($e) return [$D, $e, [], $id];
        if ($f !== null) {
            $dat = $f['datum'] ? Kontrola::datum($f['datum']) : null;
            $pdf[] = ['subor' => $f['subor'], 'text' => "Novinka – $nazov (PDF" . ($dat ? ", $dat" : '') . ')'];
        }
        if (count($pdf) > 6) return [$D, 'Novinka môže mať najviac 6 PDF.', [], $id];
        // karta v zozname noviniek: z formulára (časť „Karta v zozname noviniek“); bez nej pri novinke zo správy prvá
        // fotka, pôvodné si nechajú svoju kartu
        $varKarta = [];
        if ($stara && array_key_exists('karta_druh', $post)) {
            [$k, $e, $varKarta] = self::kartaZFormulara(array_merge($n, ['fotky' => $fotky]), $post, $files);
            if ($e) return [$D, $e, [], $id];
            // novinka zo správy bez fotky dostala prvú fotku: karta ju ukáže (ako pred kartou vo formulári), ak majiteľ
            // kartu nezmenil
            if ($n['zdroj'] === 'sprava' && $k['druh'] === 'prazdna' && ($stara['karta']['druh'] ?? '') === 'prazdna' && !$stara['fotky'] && $fotky)
                $k = array_values(self::fotkyKarty(['karta' => $k, 'fotky' => $fotky]))[0] ?? $k;
            $n['karta'] = $k;
        } elseif ($n['zdroj'] === 'sprava' && ($stara === null || !array_key_exists('bloky', $n)))   // (novinka s obsahom v častiach stránky si kartu drží sama)
            $n['karta'] = $fotky ? ['druh' => 'foto', 'src' => $fotky[0]['webp'][0][1], 'w' => $fotky[0]['webp'][0][0], 'h' => (int)round($fotky[0]['h'] * $fotky[0]['webp'][0][0] / $fotky[0]['w'])] : ['druh' => 'prazdna'];
        $n = self::kartaAuto($n);
        // text na úvodnej stránke (nepovinný; prázdny = krátky popis). Nezmenený pri zmene popisu zmizne (úvod ukáže nový popis).
        if (array_key_exists('popis_uvod', $post)) {
            $pu = Kontrola::text($post['popis_uvod'], 1000);
            if ($stara && Bloky::rovnake($pu, (string)($stara['popis_uvod'] ?? ''))) { if ($stara['popis'] !== $popis) $n['popis_uvod'] = null; }
            elseif ($pu === '') $n['popis_uvod'] = null;
            elseif ($e = Kontrola::chybaTextu($pu, 'Text na úvodnej stránke', 30, 200)) return [$D, $e, [], $id];
            else $n['popis_uvod'] = $pu;
        } elseif ($stara && $stara['popis'] !== $popis) $n['popis_uvod'] = null;   // úvod ukáže nový popis
        // odpoveď chatu na otázku o cene (asistent.odpoved; len novinky, ktoré ju majú)
        if (is_array($n['asistent'] ?? null) && array_key_exists('asistent_odpoved', $post)) {
            $o = Kontrola::text($post['asistent_odpoved'], 2000);
            if (!Bloky::rovnake($o, (string)($n['asistent']['odpoved'] ?? ''))) {
                if ($e = Kontrola::chybaTextu($o, 'Odpoveď chatu', 20, 600)) return [$D, $e, [], $id];
                $n['asistent']['odpoved'] = $o;
            }
        }
        // veľká fotka hore: pripravená fotka, bez fotky, doterajšia (aj nahratá v správe), alebo nová z telefónu či počítača
        $hl = is_string($post['hlavicka'] ?? null) ? $post['hlavicka'] : '';
        $n['hlavicka'] = $hl === 'bez' ? null : (isset($K['hlavicky'][$hl]) ? $hl : ($n['hlavicka'] ?? null));
        $varHl = [];
        if ($stara) {
            [$novaHl, $e, $varHl] = Nahravky::fotky($post, $files, 'hlavicka_foto', 'hlavicka:novinka:' . $stara['id'], 'hlavicka', $nazov);
            if ($e) return [$D, $e, [], $id];
            if ($novaHl) $n['hlavicka'] = Subory::naHlavicku($novaHl[0]);
        }
        // kategórie katalógu
        $kat = array_values(array_filter((array)($post['kategorie'] ?? []), fn($k) => is_string($k) && isset(Katalog::moznosti($D)[$k])));   // stránka katalógu v každej hĺbke
        foreach ($D['novinky']['kategorie'] as $k => $zoz) $D['novinky']['kategorie'][$k] = array_values(array_filter($zoz, fn($x) => $x !== $n['id'] || in_array($k, $kat, true)));
        foreach ($kat as $k) if (!in_array($n['id'], $D['novinky']['kategorie'][$k] ?? [], true)) $D['novinky']['kategorie'][$k][] = $n['id'];
        $D['novinky']['kategorie'] = array_filter($D['novinky']['kategorie']);
        ksort($D['novinky']['kategorie']);
        $na_uvode = !empty($post['na_uvode']);
        $var = array_merge($varFotky, $varKarta, $varHl);
        $n = array_merge($n, ['nazov' => $nazov, 'popis' => $popis, 'odseky' => $odseky, 'fotky' => $fotky, 'pdf' => $pdf, 'na_uvode' => $na_uvode, 'verzia' => $n['verzia'] + 1]);
        if ($i === null) array_unshift($D['novinky']['novinky'], $n); else $D['novinky']['novinky'][$i] = $n;
        if ($na_uvode && (!$stara || !$stara['na_uvode'])) {
            $uvod = array_values(array_filter($D['novinky']['novinky'], fn($x) => $x['viditelna'] && !empty($x['na_uvode'])));
            if (count($uvod) > 4) $var[] = 'Na úvode sú miesta pre 4 novinky. Ukážu sa prvé štyri v poradí zoznamu Novinky; „' . $uvod[4]['nazov'] . '“ sa na úvode neukáže.';
        }
        return [$D, null, $var, $n['id']];
    }

    /** Odseky textu na konci stránky novinky z textového poľa: najviac 20, každý 2 až 1500 znakov. Vráti [odseky, chyba]. */
    private static function odsekyKonca($text): array
    {
        $odseky = self::odseky(is_string($text) ? $text : '');
        if (count($odseky) > 20) return [$odseky, 'Text môže mať najviac 20 odsekov.'];
        foreach ($odseky as $o) if ($e = Kontrola::chybaTextu($o, 'Text', 2, 1500)) return [$odseky, $e];
        return [$odseky, null];
    }

    // ---------- nová novinka v troch krokoch (sprievodca) ----------
    /** Krok 1: názov a krátky popis. Novinka vznikne hneď (v rozpracovanej zmene, prvá v zozname): zdroj sprava, obsah
     *  stránky v častiach (bloky: []), nič na konci stránky. Ďalšie kroky ju len dopĺňajú; keď majiteľ zmenu zahodí,
     *  zmizne s ňou. Nadpis stránky a texty pre Google sa zložia z názvu a popisu. Vráti [$D, chyba, id]. */
    public static function novinkaNova(array $D, array $post): array
    {
        $nazov = Kontrola::text($post['nazov'] ?? '', 200);
        if ($e = Kontrola::chybaTextu($nazov, 'Názov', 3, 45)) return [$D, $e, null];
        if (Seo::slova($nazov) < 2 || Seo::slova($nazov) > 7) return [$D, 'Názov novinky musí mať 2 až 7 slov, napríklad Dlažba Holland sivá.', null];
        $popis = Kontrola::text($post['popis'] ?? '', 1000);
        if ($e = Kontrola::chybaTextu($popis, 'Krátky popis', 30, 200)) return [$D, $e, null];
        $seo = self::seoNovinky($nazov, $popis, null);
        if ($ch = Seo::chyby($seo['titulok'], Typografia::txt($seo['h1']), Typografia::txt($seo['popis']))) return [$D, implode(' ', $ch) . ' Skráťte alebo predĺžte názov či krátky popis.', null];
        // nadpis stránky a názov pre Google musia byť na webe jediné: rovnaký už má iná novinka alebo akcia (náhľad by to
        // odmietol až na konci, po fotkách a cenách)
        $rovnaky = fn($x) => is_string($x) && $x !== '' && in_array(mb_strtolower(Typografia::txt($x)), [mb_strtolower(Typografia::txt($seo['h1'])), mb_strtolower(Typografia::txt($seo['titulok']))], true);
        foreach ($D['novinky']['novinky'] as $x) if ($x['viditelna'] && ($rovnaky($x['seo']['h1'] ?? $x['nazov']) || $rovnaky($x['seo']['titulok'] ?? null))) return [$D, 'Novinka s nadpisom „' . ($x['seo']['h1'] ?? $x['nazov']) . '“ už je. Napíšte iný názov.', null];
        foreach ($D['akcie']['akcie'] as $x) if ($x['viditelna'] && $x['stranka'] && ($rovnaky($x['seo']['h1'] ?? null) || $rovnaky($x['seo']['titulok'] ?? null))) return [$D, 'Nadpis „' . ($x['seo']['h1'] ?? $x['nazov']) . '“ už má akcia. Napíšte iný názov.', null];
        $zaklad = Kontrola::slug($nazov); $slug = $zaklad; $k = 2;
        while (self::index($D, $slug) !== null || is_file(Nastavenie::w("novinky/$slug.html")) || $slug === 'index' || $slug === 'nova') $slug = $zaklad . '-' . $k++;
        array_unshift($D['novinky']['novinky'], ['id' => $slug, 'stranka' => "novinky/$slug.html", 'zdroj' => 'sprava', 'viditelna' => true, 'verzia' => 1, 'na_uvode' => false, 'popis_uvod' => null,
            'karta' => ['druh' => 'prazdna'], 'hlavicka' => null, 'seo' => $seo, 'nazov' => $nazov, 'popis' => $popis, 'odseky' => [], 'fotky' => [], 'pdf' => [], 'bloky' => []]);
        return [$D, null, $slug];
    }

    /** Novinka, ktorú sprievodca dopĺňa: [index, chyba]. Len novinka s obsahom v častiach stránky; kontrola verzie. */
    private static function novinkaSprievodcu(array $D, string $id, $verzia): array
    {
        [$i, $e] = self::novinkaBlokov($D, $id, $verzia);
        return [$i, $e];
    }

    /** Krok 2: fotky (viac naraz) a PDF. Fotky pribudnú ako časť Fotky, PDF ako časť PDF na koniec obsahu stránky; prvá
     *  fotka ide aj na malú kartu, ak je karta bez obrázka. Bez výberu sa nič nemení. Vráti [$D, chyba, upozornenia]. */
    public static function novinkaKrok2(array $D, string $id, array $post, array $files): array
    {
        [$i, $e] = self::novinkaSprievodcu($D, $id, $post['verzia'] ?? -1);
        if ($e) return [$D, $e, []];
        $n = $D['novinky']['novinky'][$i];
        [$nove, $e, $var] = Nahravky::fotky($post, $files, 'foto', "blok:$id:nova", 'clanok', $n['nazov'], 12);
        if ($e) return [$D, $e, []];
        [$f, $e] = Nahravky::pdf($post, $files, 'pdf', "novinka:$id:pdf", $n['nazov']);
        if ($e) return [$D, $e, []];
        if (!$nove && $f === null) return [$D, null, []];
        if (count($n['bloky']) + 2 > Bloky::BLOKOV) return [$D, 'Stránka môže mať najviac ' . Bloky::BLOKOV . ' častí.', []];
        $ids = array_column($n['bloky'], 'id');
        if ($nove) { $bid = Bloky::noveId($ids); $ids[] = $bid; $n['bloky'][] = ['id' => $bid, 'typ' => 'fotky', 'fotky' => array_map(fn($o) => Bloky::fotkaBloku($o, ''), $nove)]; }
        if ($f !== null) {
            $dat = $f['datum'] ? Kontrola::datum($f['datum']) : null;
            $n['bloky'][] = ['id' => Bloky::noveId($ids), 'typ' => 'pdf', 'odkazy' => [['subor' => $f['subor'], 'text' => Typografia::txt($n['nazov'] . ' (PDF' . ($dat ? ", $dat" : '') . ')')]]];
        }
        // malá karta bez obrázka dostane prvú fotku novinky (ako doteraz pri novinke pridanej v správe)
        if (($n['karta']['druh'] ?? '') === 'prazdna' && ($m = self::fotkyKarty($n))) $n['karta'] = array_values($m)[0];
        $n['verzia']++;
        $D['novinky']['novinky'][$i] = $n;
        return [$D, null, $var];
    }

    /** Krok 3: cenník napísaný priamo na obrazovke (kým novinka cenník nemá; ide na začiatok obsahu stránky) a ďalšie
     *  nastavenia (ukázať na úvode, kategórie katalógu). Vráti [$D, chyba, upozornenia, cenník z formulára pri chybe]. */
    public static function novinkaKrok3(array $D, string $id, array $post): array
    {
        [$i, $e] = self::novinkaSprievodcu($D, $id, $post['verzia'] ?? -1);
        if ($e) return [$D, $e, [], null];
        $K = Nastavenie::konstanty();
        $n = $D['novinky']['novinky'][$i];
        $var = [];
        // cenník: len keď majiteľ niečo napísal (riadok alebo nadpis) a novinka ešte cenník nemá
        $r = is_array($post['r'] ?? null) ? $post['r'] : [];
        $napisane = trim((is_string($post['nadpis'] ?? null) ? $post['nadpis'] : '') . implode('', array_map(fn($x) => is_array($x) ? implode('', array_filter($x, 'is_string')) : '', $r))) !== '';
        if ($napisane && !array_filter($n['bloky'], fn($b) => ($b['typ'] ?? '') === 'cennik')) {
            if (count($n['bloky']) >= Bloky::BLOKOV) return [$D, 'Stránka môže mať najviac ' . Bloky::BLOKOV . ' častí.', [], null];
            [$nb, $e] = Bloky::zFormulara(['typ' => 'cennik'], $post, [], $n['nazov']);
            if ($e) return [$D, $e, [], $nb];
            array_unshift($n['bloky'], ['id' => Bloky::noveId(array_column($n['bloky'], 'id'))] + $nb);
        }
        // kde sa zobrazí: úvod a kategórie katalógu (polia len z rozbalených Ďalších nastavení; bez nich ostáva, ako je)
        if (!empty($post['nastavenia'])) {
            $n['na_uvode'] = !empty($post['na_uvode']);
            $kat = array_values(array_filter((array)($post['kategorie'] ?? []), fn($k) => is_string($k) && isset(Katalog::moznosti($D)[$k])));   // stránka katalógu v každej hĺbke
            foreach ($D['novinky']['kategorie'] as $k => $zoz) $D['novinky']['kategorie'][$k] = array_values(array_filter($zoz, fn($x) => $x !== $n['id'] || in_array($k, $kat, true)));
            foreach ($kat as $k) if (!in_array($n['id'], $D['novinky']['kategorie'][$k] ?? [], true)) $D['novinky']['kategorie'][$k][] = $n['id'];
            $D['novinky']['kategorie'] = array_filter($D['novinky']['kategorie']);
            ksort($D['novinky']['kategorie']);
        }
        $n = self::kartaAuto($n);
        $n['verzia']++;
        $D['novinky']['novinky'][$i] = $n;
        if (!empty($n['na_uvode'])) {
            $uvod = array_values(array_filter($D['novinky']['novinky'], fn($x) => $x['viditelna'] && !empty($x['na_uvode'])));
            if (count($uvod) > 4) $var[] = 'Na úvode sú miesta pre 4 novinky. Ukážu sa prvé štyri v poradí zoznamu Novinky; „' . $uvod[4]['nazov'] . '“ sa na úvode neukáže.';
        }
        return [$D, null, $var, null];
    }

    // ---------- text, fotky a PDF na konci stránky novinky (novinky pridané v správe pred sprievodcom a doplnky starých) ----------
    /** Má novinka niečo na konci stránky (text, fotky alebo PDF pod obsahom v častiach)? */
    public static function maKoniec(array $n): bool
    {
        return !empty($n['odseky']) || !empty($n['fotky']) || !empty($n['pdf']);
    }

    /** Jednoriadkový súhrn konca stránky: „2 odseky, 1 fotka, 1 PDF“. */
    public static function suhrnKonca(array $n): string
    {
        $c = [];
        if (!empty($n['odseky'])) $c[] = Ui::pocet(count($n['odseky']), '%d odsek', '%d odseky', '%d odsekov');
        if (!empty($n['fotky'])) $c[] = Ui::pocet(count($n['fotky']), '%d fotka', '%d fotky', '%d fotiek');
        if (!empty($n['pdf'])) $c[] = count($n['pdf']) . ' PDF';
        return implode(', ', $c);
    }

    /** Uloží koniec stránky novinky z jeho obrazovky: text (odseky), nové fotky (viac naraz; jednotlivé sa menia na hárku
     *  fotky) a PDF (odstrániť, pridať). Vráti [$D, chyba, upozornenia]. */
    public static function novinkaKoniec(array $D, string $id, array $post, array $files): array
    {
        $i = self::index($D, $id);
        if ($i === null) return [$D, 'Novinka neexistuje.', []];
        $n = $D['novinky']['novinky'][$i];
        if ((int)($post['verzia'] ?? -1) !== (int)$n['verzia']) return [$D, 'Medzitým túto novinku niekto zmenil. Otvorte ju znova.', []];
        [$odseky, $e] = self::odsekyKonca($post['text'] ?? '');
        if ($e) return [$D, $e, []];
        $fotky = array_values($n['fotky']);
        [$nove, $e, $var] = Nahravky::fotky($post, $files, 'foto', "novinka:$id:fotky", 'clanok', $n['nazov'], 12);
        if ($e) return [$D, $e, []];
        if (count($fotky) + count($nove) > 12) return [$D, 'Na konci stránky môže byť najviac 12 fotiek.', []];
        foreach ($nove as $o) $fotky[] = Subory::naGaleriu($o, '', 'sprava');
        $pdf = [];
        foreach ($n['pdf'] as $j => $p) if (empty($post['pdf_zmazat'][$j])) $pdf[] = $p;
        [$f, $e] = Nahravky::pdf($post, $files, 'pdf', "novinka:$id:pdf", $n['nazov']);
        if ($e) return [$D, $e, []];
        if ($f !== null) {
            $dat = $f['datum'] ? Kontrola::datum($f['datum']) : null;
            $pdf[] = ['subor' => $f['subor'], 'text' => 'Novinka – ' . $n['nazov'] . ' (PDF' . ($dat ? ", $dat" : '') . ')'];
        }
        if (count($pdf) > 6) return [$D, 'Novinka môže mať najviac 6 PDF.', []];
        $bolaBezFotky = !$n['fotky'];
        $n = array_merge($n, ['odseky' => $odseky, 'fotky' => $fotky, 'pdf' => $pdf]);
        // malá karta bez obrázka dostane prvú fotku novinky
        if ($bolaBezFotky && $fotky && ($n['karta']['druh'] ?? '') === 'prazdna' && ($m = self::fotkyKarty($n))) $n['karta'] = array_values($m)[0];
        $n['verzia']++;
        $D['novinky']['novinky'][$i] = $n;
        return [$D, null, $var];
    }

    public static function novinkaViditelnost(array $D, string $id, bool $vid): array
    {
        $i = self::index($D, $id);
        if ($i === null) return [$D, 'Novinka neexistuje.'];
        $D['novinky']['novinky'][$i]['viditelna'] = $vid;
        $D['novinky']['novinky'][$i]['verzia']++;
        return [$D, null];
    }

    public static function novinkaPosun(array $D, string $id, int $smer): array
    {
        $i = self::index($D, $id); $j = $i === null ? null : $i + $smer;
        if ($i === null || $j < 0 || $j >= count($D['novinky']['novinky'])) return [$D, null];
        [$D['novinky']['novinky'][$i], $D['novinky']['novinky'][$j]] = [$D['novinky']['novinky'][$j], $D['novinky']['novinky'][$i]];
        return [$D, null];
    }

    /** Zložené texty pre Google novinky. Nadpis stránky = názov len pri názve aspoň z 2 slov (nadpis musí mať 2 až 7 slov;
     *  jednoslovný názov ako „Stone“ alebo „Ekostyrén“ si nechá doterajší nadpis). */
    public static function seoNovinky(string $nazov, string $popis, ?array $stare): array
    {
        return ['h1' => Seo::slova($nazov) >= 2 || empty($stare['h1']) ? $nazov : $stare['h1'], 'titulok' => $nazov, 'popis' => Seo::popis($nazov, 'novinka', $popis)];
    }

    /** Fotky, z ktorých si majiteľ vyberie fotku na kartu novinky: fotky v blokoch, fotky pod obsahom a terajšia fotka
     *  karty zo starého webu (nahratá fotka karty len kým je v novinke – odstránená fotka z karty zmizne).
     *  Kľúč = cesta k obrázku, hodnota = karta ['druh' => 'foto', 'src', 'w', 'h'] (nahratá fotka v najmenšej šírke). */
    public static function fotkyKarty(array $n): array
    {
        $m = [];
        $pridaj = function (array $f) use (&$m) {
            if (count($m) >= 60) return;
            if (($f['zdroj'] ?? '') === 'sprava' && !empty($f['webp'][0])) { [$w, $src] = $f['webp'][0]; $h = (int)round($f['h'] * $w / max(1, $f['w'])); }
            else { $src = $f['src'] ?? ''; $w = (int)($f['w'] ?? 0); $h = (int)($f['h'] ?? 0); }
            if (is_string($src) && preg_match(Bloky::CESTA, $src) && !str_ends_with($src, '.pdf') && $w > 0 && $h > 0 && !isset($m[$src])) $m[$src] = ['druh' => 'foto', 'src' => $src, 'w' => $w, 'h' => $h];
        };
        if (($n['karta']['druh'] ?? '') === 'foto' && !str_starts_with((string)$n['karta']['src'], 'img/s/')) $pridaj(['src' => $n['karta']['src'], 'w' => $n['karta']['w'], 'h' => $n['karta']['h']]);
        foreach ($n['bloky'] ?? [] as $b) {
            foreach ($b['fotky'] ?? [] as $f) $pridaj($f);
            foreach ($b['polozky'] ?? [] as $it) if (is_array($it)) foreach ($it['fotky'] ?? [] as $f) $pridaj($f);
        }
        foreach ($n['fotky'] ?? [] as $f) if ($f['viditelna'] ?? true) $pridaj($f);
        return $m;
    }

    /** Karta novinky z formulára: Fotka (z fotiek novinky, alebo vlastná z telefónu či počítača: pole karta_vlastna,
     *  výrez 4 : 3), Cena (Nad cenou, Cena alebo Najnižšia cena z cenníka, Pod cenou) alebo Bez obrázka. Karta, ktorá sa
     *  nezmenila, ostane do bajtu. Vráti [karta, chyba, upozornenia]. */
    public static function kartaZFormulara(array $n, array $post, array $files = []): array
    {
        $stara = $n['karta'];
        $druh = (string)($post['karta_druh'] ?? '');
        // vlastná fotka na kartu: nová fotka z telefónu alebo počítača má prednosť pred každým výberom (karta bude fotka)
        if (($n['id'] ?? '') !== '') {
            [$nove, $e, $var] = Nahravky::fotky($post, $files, 'karta_vlastna', 'karta:novinka:' . $n['id'], 'karta-novinka', ($n['nazov'] ?? 'novinka') . ' karta');
            if ($e) return [$stara, $e, []];
            if ($nove) return [Subory::naKartuNovinky($nove[0]), null, $var];
        }
        if ($druh === 'foto') {
            $m = self::fotkyKarty($n);
            $src = is_string($post['karta_foto'] ?? null) ? $post['karta_foto'] : '';
            // vlastná fotka karty ostáva, kým majiteľ nevyberie inú (nie je medzi fotkami novinky)
            if (($stara['druh'] ?? '') === 'foto' && !empty($stara['vlastna']) && ($src === '' || $src === ($stara['src'] ?? ''))) return [$stara, null, []];
            // fotka karty bola odstránená: prvá fotka novinky, bez fotiek karta bez obrázka (ako pred kartou vo formulári)
            if (!isset($m[$src])) {
                if (!$m) return ($stara['druh'] ?? '') === 'foto' ? [['druh' => 'prazdna'], null, []] : [$stara, 'Novinka zatiaľ nemá fotku. Pridajte fotku, alebo vyberte kartu Cena či Bez obrázka.', []];
                $src = array_key_first($m);
            }
            if (($stara['druh'] ?? '') === 'foto' && ($stara['src'] ?? '') === $src) return [$stara, null, []];
            return [$m[$src], null, []];
        }
        if ($druh === 'cena') {
            $nad = Kontrola::text($post['karta_nad'] ?? '', 200); $pod = Kontrola::text($post['karta_pod'] ?? '', 200);
            if ($e = Kontrola::chybaTextu($nad, 'Nad cenou', 2, 40)) return [$stara, $e, []];
            if ($pod !== '' && ($e = Kontrola::chybaTextu($pod, 'Pod cenou', 2, 50))) return [$stara, $e, []];
            $cennik = (bool)array_filter($n['bloky'] ?? [], fn($b) => ($b['typ'] ?? '') === 'cennik');
            $auto = $cennik && !empty($post['karta_auto']);
            $c = Kontrola::text($post['karta_cena'] ?? '', 200);
            if (($stara['druh'] ?? '') === 'cena' && Bloky::rovnake($c, (string)($stara['cena'] ?? ''))) $cena = $stara['cena'];
            elseif ($c === '' && $auto) $cena = Vykreslenie::karta_auto($n) ?? '';
            elseif (($cena = Bloky::cena($c)) === null) return [$stara, ($c === '' ? 'Napíšte cenu na kartu. ' : 'Cenu na karte sa nedá prečítať. ') . Bloky::VETA_CENA, []];
            $k = ['druh' => 'cena', 'nad' => $nad, 'cena' => $cena, 'pod' => $pod, 'auto' => $auto];
            $porovnaj = fn($x) => [$x['druh'] ?? '', $x['nad'] ?? '', $x['cena'] ?? '', $x['pod'] ?? '', !empty($x['auto'])];
            return [$porovnaj($k) === $porovnaj($stara) ? $stara : $k, null, []];
        }
        if ($druh === 'prazdna') return [($stara['druh'] ?? '') === 'prazdna' ? $stara : ['druh' => 'prazdna'], null, []];
        return [$stara, null, []];
    }

    /** Karta s „Najnižšia cena z cenníka“ (auto): uložená cena karty sa drží rovnaká ako najnižšia cena z cenníka. Na webe
     *  je aj tak tá; pole Cena na obrazovke novinky potom neukazuje inú cenu a po vypnutí voľby alebo odstránení cenníka
     *  karta neukáže dávno starú cenu. Cena, ktorá sa líši len typografiou, ostane do bajtu. */
    public static function kartaAuto(array $n): array
    {
        if (($n['karta']['druh'] ?? '') !== 'cena' || empty($n['karta']['auto'])) return $n;
        $a = Vykreslenie::karta_auto($n);
        if ($a !== null && Typografia::txt($a) !== Typografia::txt((string)($n['karta']['cena'] ?? ''))) $n['karta']['cena'] = $a;
        return $n;
    }

    /** Upozornenie, keď karta s najnižšou cenou z cenníka nemá z čoho brať (cenník odstránený alebo bez ceny v €). */
    private static function varovanieKarty(array $n): array
    {
        return ($n['karta']['druh'] ?? '') === 'cena' && !empty($n['karta']['auto']) && Vykreslenie::karta_auto($n) === null
            ? ['Karta v zozname noviniek ukáže cenu ' . $n['karta']['cena'] . ': na stránke nie je cenník s cenou v eurách. Cenu na karte zmeníte v časti Karta v zozname noviniek.'] : [];
    }

    // ---------- obsah novinky v blokoch (schéma 2, obrazovka bloku) ----------
    /** Novinka, ktorej obsah sa dá upravovať: [index, chyba]. Kontrola verzie novinky (formulár z inej obrazovky alebo
     *  zariadenia, ktoré medzitým novinku zmenilo, sa neuloží). */
    private static function novinkaBlokov(array $D, string $id, $verzia): array
    {
        $i = self::index($D, $id);
        if ($i === null) return [null, 'Novinka neexistuje.'];
        $n = $D['novinky']['novinky'][$i];
        if (!array_key_exists('bloky', $n)) return [null, 'Obsah tejto novinky sa zatiaľ nedá upravovať.'];
        if ((int)$verzia !== (int)$n['verzia']) return [null, 'Medzitým túto novinku niekto zmenil. Otvorte ju znova.'];
        return [$i, null];
    }

    /** Index bloku podľa id (6 šestnástkových znakov; medzera sa neupravuje). */
    public static function indexBloku(array $n, string $bid): ?int
    {
        if (!preg_match('/^[a-f0-9]{6}$/', $bid)) return null;
        foreach ($n['bloky'] ?? [] as $j => $b) if (($b['id'] ?? '') === $bid && ($b['typ'] ?? '') !== 'medzera') return $j;
        return null;
    }

    /** Uloží blok z obrazovky bloku. $bid 'nova' = nový blok druhu $post['typ'] (Bloky::NOVE) na koniec obsahu.
     *  Vráti [$D, chyba, varovania, blok (aj pri chybe: obrazovka ho ukáže znova), id bloku]. */
    public static function blok(array $D, string $id, string $bid, array $post, array $files): array
    {
        [$i, $e] = self::novinkaBlokov($D, $id, $post['verzia'] ?? -1);
        if ($e) return [$D, $e, [], null, $bid];
        $n = $D['novinky']['novinky'][$i];
        if ($bid === 'nova') {
            $typ = (string)($post['typ'] ?? '');
            if (!in_array($typ, Bloky::NOVE, true)) return [$D, 'Tento druh obsahu sa nedá pridať.', [], null, $bid];
            if (count($n['bloky']) >= Bloky::BLOKOV) return [$D, 'Stránka môže mať najviac ' . Bloky::BLOKOV . ' častí.', [], null, $bid];
            $j = null; $stary = ['typ' => $typ];
        } else {
            $j = self::indexBloku($n, $bid);
            if ($j === null) return [$D, 'Táto časť stránky už neexistuje. Otvorte novinku znova.', [], null, $bid];
            $stary = $n['bloky'][$j];
        }
        [$nb, $e] = Bloky::zFormulara($stary, $post, $files, $n['nazov'], false, "blok:$id:$bid");
        if ($e) return [$D, $e, [], $nb, $bid];
        $nb = ['id' => $j === null ? Bloky::noveId(array_column($n['bloky'], 'id')) : $stary['id']] + $nb;
        if ($j === null) $n['bloky'][] = $nb; else $n['bloky'][$j] = $nb;
        $n = self::kartaAuto($n);
        $var = array_merge(self::varovanieKarty($n), Bloky::$upozornenia);
        $n['verzia']++;
        $D['novinky']['novinky'][$i] = $n;
        return [$D, null, $var, $nb, $nb['id']];
    }

    /** Odstráni celý blok. Vráti [$D, chyba, varovania]. */
    public static function blokZmazat(array $D, string $id, string $bid, $verzia): array
    {
        [$i, $e] = self::novinkaBlokov($D, $id, $verzia);
        if ($e) return [$D, $e, []];
        $j = self::indexBloku($D['novinky']['novinky'][$i], $bid);
        if ($j === null) return [$D, 'Táto časť stránky už neexistuje. Otvorte novinku znova.', []];
        array_splice($D['novinky']['novinky'][$i]['bloky'], $j, 1);
        $D['novinky']['novinky'][$i] = self::kartaAuto($D['novinky']['novinky'][$i]);
        $D['novinky']['novinky'][$i]['verzia']++;
        return [$D, null, self::varovanieKarty($D['novinky']['novinky'][$i])];
    }

    /** Posunie blok o jedno miesto vyššie (-1) alebo nižšie (+1); prázdny riadok (medzera, v správe sa neukazuje) preskočí. */
    public static function blokPosun(array $D, string $id, string $bid, int $smer, $verzia): array
    {
        [$i, $e] = self::novinkaBlokov($D, $id, $verzia);
        if ($e) return [$D, $e];
        $bl = $D['novinky']['novinky'][$i]['bloky'];
        $j = self::indexBloku($D['novinky']['novinky'][$i], $bid);
        if ($j === null) return [$D, 'Táto časť stránky už neexistuje. Otvorte novinku znova.'];
        $k = $j + $smer;
        while ($k >= 0 && $k < count($bl) && ($bl[$k]['typ'] ?? '') === 'medzera') $k += $smer;
        if ($k < 0 || $k >= count($bl)) return [$D, null];   // už je prvý alebo posledný
        $b = array_splice($bl, $j, 1)[0];
        array_splice($bl, $k, 0, [$b]);   // nahor: pred suseda; nadol: za neho (po vybratí bloku sa sused posunul o jedno)
        $D['novinky']['novinky'][$i]['bloky'] = $bl;
        $D['novinky']['novinky'][$i] = self::kartaAuto($D['novinky']['novinky'][$i]);   // karta berie prvý cenník
        $D['novinky']['novinky'][$i]['verzia']++;
        return [$D, null];
    }

    // ---------- stará cena v textoch novinky (náhľad: „Nahradiť starú cenu aj tam“) ----------
    /** Ceny v blokoch novinky: [[kľúč, cena], …]. Kľúč spája tú istú cenu pred a po zmene: riadok cenníka (id bloku
     *  a názov výrobku), inak id bloku a poradie ceny v ňom. Cena = číslo pred znakom € („11,20“). */
    private static function cenyBlokov(array $bloky): array
    {
        $von = [];
        foreach ($bloky as $b) {
            if (($b['typ'] ?? '') === 'cennik') {
                foreach ($b['polozky'] ?? [] as $r) if (preg_match('/(\d[\d \x{a0}]*(?:,\d{1,2})?)[ \x{a0}]?€/u', (string)($r['cena'] ?? ''), $m))
                    $von[] = [($b['id'] ?? '') . '|' . Bloky::bezTucneho((string)($r['nazov'] ?? '')), self::cislo($m[1])];
                continue;
            }
            preg_match_all('/(\d[\d \x{a0}]*(?:,\d{1,2})?)[ \x{a0}]?€/u', json_encode($b, JSON_UNESCAPED_UNICODE), $mm);
            foreach ($mm[1] as $k => $x) $von[] = [($b['id'] ?? '') . '#' . $k, self::cislo($x)];
        }
        return $von;
    }

    private static function cislo(string $x): string { return trim(preg_replace('/[ \x{a0}]+/u', ' ', $x)); }

    /** Polia novinky, v ktorých môže byť cena (názov poľa pre majiteľa => text). */
    private static function textyNovinky(array $n): array
    {
        $t = ['popis' => ['Krátky popis', $n['popis'] ?? ''], 'popis_uvod' => ['Text na úvodnej stránke', $n['popis_uvod'] ?? ''],
              'seo.h1' => ['Nadpis stránky', $n['seo']['h1'] ?? ''], 'seo.titulok' => ['Názov pre Google', $n['seo']['titulok'] ?? ''], 'seo.popis' => ['Popis pre Google', $n['seo']['popis'] ?? '']];
        if (($n['karta']['druh'] ?? '') === 'cena' && empty($n['karta']['auto'])) $t['karta.cena'] = ['Cena na karte', $n['karta']['cena'] ?? ''];
        if (is_array($n['asistent'] ?? null)) $t['asistent.odpoved'] = ['Odpoveď chatu', $n['asistent']['odpoved'] ?? ''];
        return $t;
    }

    private static function vzorCeny(string $c): string
    {
        return '/(?<![\d,])(?<!\d[ \x{a0}])' . str_replace(' ', '[ \x{a0}]', preg_quote($c, '/')) . '(?=[ \x{a0}]?€)/u';
    }

    /** Staré ceny, ktoré koncept v blokoch novinky zmenil, a kde v textoch novinky ešte sú. $A = údaje na webe, $B = koncept.
     *  Vráti [['id', 'nazov', 'stara', 'nova' (alebo null, ak sa nedá určiť), 'kde' => [názvy polí], 'polia' => [kľúče]], …];
     *  'subory': verejné súbory mimo údajov správy, v ktorých je stará cena pri názve novinky (len na vedomie). */
    public static function stareCeny(array $A, array $B): array
    {
        $von = []; $subory = [];
        $na = [];
        foreach ($A['novinky']['novinky'] ?? [] as $n) $na[$n['id']] = $n;
        $md = is_file(Nastavenie::w(Vykreslenie::ASISTENT_ZNALOSTI)) ? (string)file_get_contents(Nastavenie::w(Vykreslenie::ASISTENT_ZNALOSTI)) : '';
        foreach ($B['novinky']['novinky'] ?? [] as $n) {
            $a = $na[$n['id']] ?? null;
            if (!$a || !isset($a['bloky'], $n['bloky'])) continue;
            $pred = self::cenyBlokov($a['bloky']); $po = self::cenyBlokov($n['bloky']);
            $nove = array_column($po, 1);
            $poKluca = [];
            foreach ($po as [$k, $c]) $poKluca[$k][] = $c;
            $texty = self::textyNovinky($n);
            foreach ($pred as [$k, $c]) {
                if (in_array($c, $nove, true) || isset($von[$n['id'] . '|' . $c])) continue;   // cena na stránke ostala (aj pri inom výrobku)
                $kde = []; $polia = [];
                foreach ($texty as $pk => [$nz, $t]) if (preg_match(self::vzorCeny($c), (string)$t)) { $kde[] = $nz; $polia[] = $pk; }
                $nova = count($poKluca[$k] ?? []) === 1 ? $poKluca[$k][0] : null;
                if ($md !== '') {
                    $slovo = preg_split('/[\s,–-]+/u', Bloky::bezTucneho($n['nazov']))[0] ?? '';
                    foreach (explode("\n", $md) as $r) if (preg_match(self::vzorCeny($c), $r) && $slovo !== '' && mb_stripos($r, $slovo) !== false) { $subory[Vykreslenie::ASISTENT_ZNALOSTI][] = $c; break; }
                }
                if ($kde) $von[$n['id'] . '|' . $c] = ['id' => $n['id'], 'nazov' => $n['nazov'], 'stara' => $c, 'nova' => $nova, 'kde' => $kde, 'polia' => $polia];
            }
        }
        return ['ceny' => array_values($von), 'subory' => array_map(fn($x) => array_values(array_unique($x)), $subory)];
    }

    /** „Nahradiť starú cenu aj tam“: v textoch novinky $id nahradí staré ceny novými (len tie, pri ktorých sa nová cena
     *  dá určiť). Ceny sa vždy zistia znova z údajov na webe a konceptu, nič sa neberie z formulára. Vráti [$D, chyba, počet]. */
    public static function nahradCenyNovinky(array $A, array $D, string $id): array
    {
        $i = self::index($D, $id);
        if ($i === null) return [$D, 'Novinka neexistuje.', 0];
        $n = $D['novinky']['novinky'][$i];
        $pary = array_values(array_filter(self::stareCeny($A, $D)['ceny'], fn($x) => $x['id'] === $id && $x['nova'] !== null));
        if (!$pary) return [$D, null, 0];
        $r = fn(string $t) => array_reduce($pary, fn($t, $p) => preg_replace(self::vzorCeny($p['stara']), $p['nova'], $t), $t);
        $n['popis'] = $r($n['popis']);
        if (($n['popis_uvod'] ?? null) !== null) $n['popis_uvod'] = $r($n['popis_uvod']);
        foreach (['h1', 'titulok', 'popis'] as $k) if (isset($n['seo'][$k])) $n['seo'][$k] = $r($n['seo'][$k]);
        if (($n['karta']['druh'] ?? '') === 'cena' && empty($n['karta']['auto'])) $n['karta']['cena'] = $r($n['karta']['cena']);
        if (is_array($n['asistent'] ?? null)) $n['asistent']['odpoved'] = $r((string)$n['asistent']['odpoved']);
        if ($e = Kontrola::chybaTextu($n['popis'], 'Krátky popis', 30, 200)) return [$D, $e, 0];
        if ($ch = Seo::chyby($n['seo']['titulok'], Typografia::txt($n['seo']['h1']), Typografia::txt($n['seo']['popis']))) return [$D, implode(' ', $ch), 0];
        $n['verzia']++;
        $D['novinky']['novinky'][$i] = $n;
        return [$D, null, count($pary)];
    }


    // ---------- galéria ----------
    /** Albumy Máriových grafík (rámiky s celým obrázkom; položka môže mať plati_pri – údaje, ktoré má v obrázku). */
    const ALBUMY_GRAFIKY = ['letaky', 'grafika', 'na-webe'];

    private static function album(array $D, string $album): ?int
    {
        foreach ($D['galeria']['albumy'] as $i => $a) if ($a['id'] === $album) return $i;
        return null;
    }

    /** Úkon s fotkou galérie: pridat (aj viac fotiek naraz; popis je nepovinný, bez neho „<album> – fotka N“), nahradit
     *  (na tom istom mieste, s tým istým popisom), popis, skryt, zobrazit, vyssie, nizsie. Všetko ide cez miesto
     *  galeria:<album> (Miesto), rovnako ako úkony hárka fotky. Vráti [$D, chyba, upozornenia]. */
    public static function galeria(array $D, string $ukon, array $post, array $files): array
    {
        $album = (string)($post['album'] ?? '');
        $m = Miesto::najdi($D, 'galeria:' . $album);
        if (!$m) return [$D, 'Album neexistuje.', []];
        $id = $post['foto'] ?? null;
        switch ($ukon) {
            case 'pridat':
                $popis = Kontrola::text($post['popis'] ?? '', 200);
                if ($popis !== '' && ($e = Kontrola::chybaTextu($popis, 'Popis fotky', 10, 120))) return [$D, $e . ' Popis čítajú aj nevidiaci a Google, napríklad „Palety tehál v areáli predajne“.', []];
                [$nove, $e, $var] = Nahravky::fotky($post, $files, 'foto', $m['kluc'], $m['ucel'], $popis !== '' ? $popis : $m['album_nadpis'], $m['najviac']);
                if ($e) return [$D, $e, []];
                if (!$nove) return [$D, 'Nevybrali ste fotku.', []];
                [$D, $e] = Miesto::pridaj($D, $m, $nove, $popis !== '' ? [$popis] : []);
                return [$D, $e, $var];
            case 'nahradit':
                [$nove, $e, $var] = Nahravky::fotky($post, $files, 'foto', $m['kluc'], $m['ucel'], Miesto::popisFotky(self::fotkaAlbumu($D, $m, $id) ?? []) ?: $m['album_nadpis']);
                if ($e) return [$D, $e, []];
                if (!$nove) return [$D, 'Nevybrali ste fotku.', []];
                [$D, $e] = Miesto::vymen($D, $m, $id, $nove[0]);
                return [$D, $e, $var];
            case 'popis': return [...Miesto::popis($D, $m, $id, $post['popis'] ?? ''), []];
            case 'skryt': case 'zobrazit': return [...Miesto::viditelnost($D, $m, $id, $ukon === 'zobrazit'), []];
            case 'vyssie': case 'nizsie': return [...Miesto::posun($D, $m, $id, $ukon === 'vyssie' ? -1 : 1), []];
        }
        return [$D, 'Neznámy úkon.', []];
    }

    private static function fotkaAlbumu(array $D, array $m, $id): ?array
    {
        foreach (Miesto::fotky($D, $m) as $f) if (Miesto::idFotky($f) === $id) return $f;
        return null;
    }

    // ---------- texty stránok ----------
    /** Polia textov: kľúč => [nadpis pre Mária, stránka, min, max]. */
    const TEXTY = [
        'uvod_lede' => ['Úvod – veta pod hlavným nadpisom', 'index.html', 40, 200],
        'uvod_onas' => ['Úvod – časť „Rodinná firma od roku 1997“ (odseky)', 'index.html', 30, 400],
        'sluzby_uvod' => ['Služby – veta pod nadpisom', 'sluzby.html', 40, 200],
        'sluzby' => ['Služby – zoznam služieb', 'sluzby.html', 20, 300],
        'onas' => ['O nás – text (odseky)', 'o-nas.html', 30, 600],
        'doprava' => ['Doprava – štyri hlavné body', 'doprava.html', 20, 300],
    ];

    private static function chybaTextuStranky(string $v, string $pole, int $min, int $max, bool $telefon = false): ?string
    {
        return Kontrola::chybaTextu($telefon ? str_replace('{telefon}', 'telefón', $v) : $v, $pole, $min, $max);
    }

    public static function texty(array $D, array $post): array
    {
        $T = $D['texty'];
        foreach (['uvod_lede', 'sluzby_uvod'] as $k) {
            [$n, , $mi, $ma] = self::TEXTY[$k];
            $v = Kontrola::text($post[$k] ?? '', 1000);
            if ($e = Kontrola::chybaTextu($v, "„{$n}“", $mi, $ma)) return [$D, $e];
            $T[$k] = $v;
        }
        foreach (['uvod_onas', 'onas'] as $k) {
            [$n, , $mi, $ma] = self::TEXTY[$k];
            $o = self::odseky((string)($post[$k] ?? ''));
            if (!$o || count($o) > 6) return [$D, "Text „{$n}“ musí mať 1 až 6 odsekov."];
            foreach ($o as $x) if ($e = Kontrola::chybaTextu($x, "„{$n}“", $mi, $ma)) return [$D, $e];
            $T[$k] = $o;
        }
        foreach (['sluzby', 'doprava'] as $k) {
            $zoz = [];
            foreach (array_slice((array)($post[$k] ?? []), 0, 12, true) as $j => $r) {
                if (!is_array($r)) continue;
                $t = Kontrola::text($r['nazov'] ?? '', 200); $d = Kontrola::text($r['text'] ?? '', 1000);
                if ($t === '' && $d === '') continue;
                if ($e = Kontrola::chybaTextu($t, 'Nadpis bodu', 3, 60)) return [$D, $e];
                if ($e = self::chybaTextuStranky($d, "Text bodu „{$t}“", 20, 300, $k === 'doprava')) return [$D, $e];
                // fotka služby (texty.sluzby[i][2]) ostáva pri svojom riadku
                $zoz[] = $k === 'sluzby' && is_int($j) && is_array($D['texty']['sluzby'][$j][2] ?? null) ? [$t, $d, $D['texty']['sluzby'][$j][2]] : [$t, $d];
            }
            if (count($zoz) < 2) return [$D, 'V zozname „' . self::TEXTY[$k][0] . '“ musia ostať aspoň 2 body.'];
            $T[$k] = $zoz;
        }
        // veta pod nadpisom Novinky (po príprave starých stránok): vlastný text alebo zložená z názvov noviniek (null)
        foreach (self::NOVINKY_LEDE as $k => $n) {
            if (!array_key_exists($k, $T)) continue;
            if (!empty($post[$k . '_auto'])) { $T[$k] = null; continue; }
            $v = Kontrola::text($post[$k] ?? '', 1000);
            if ($v === '' && $T[$k] === null) { $T[$k] = null; continue; }   // pole zakázané pri automatickej vete: ostáva automatická
            if ($e = Kontrola::chybaTextu($v, "„{$n}“", 0, 250)) return [$D, $e];
            if (!is_string($T[$k]) || !Bloky::rovnake($v, $T[$k])) $T[$k] = $v;
        }
        $X = $D; $X['texty'] = $T;
        // karty služieb na úvode a Vlastná doprava (po príprave vlny 5)
        return ObsahStranok::sluzby($D, $X, $post);
    }

    const NOVINKY_LEDE = ['uvod_novinky_lede' => 'Úvod – veta pod nadpisom Novinky', 'novinky_lede' => 'Novinky – veta pod nadpisom'];

    // ---------- katalóg: úvodné vety kategórií (texty.katalog_lede, oblasť kat-lede) ----------
    /** Úvodné vety z formulára (pole l[<poradie>] v poradí kľúčov texty.katalog_lede). Prázdna veta = bez vety. */
    public static function katalogLede(array $D, array $post): array
    {
        $kl = $D['texty']['katalog_lede'] ?? null;
        if (!is_array($kl) || !$kl) return [$D, 'Úvodné vety katalógu sa zatiaľ nedajú upravovať (príprava starých stránok ešte neprebehla).'];
        $K = Nastavenie::konstanty(); $l = is_array($post['l'] ?? null) ? $post['l'] : [];
        $nove = $kl;
        foreach (array_keys($kl) as $i => $p) {
            if (!array_key_exists((string)$i, $l) && !array_key_exists($i, $l)) continue;
            $v = Kontrola::text($l[$i] ?? '', 1000);
            if ($e = Kontrola::chybaTextu($v, '„' . ($K['nazvy'][$p] ?? $p) . '“', 0, 250)) return [$D, $e];
            if (!Bloky::rovnake($v, (string)$kl[$p])) $nove[$p] = $v;
        }
        if ($nove === $kl) return [$D, 'Vety sú rovnaké ako na webe, nie je čo zmeniť.'];
        $D['texty']['katalog_lede'] = $nove;
        return [$D, null];
    }

    // ---------- ďalšie časti stránok (data/stranky.json): staršie letáky, reklama, leták Schiedel ----------
    /** Časti, ktoré sú v údajoch: id => [stránka, oblasť, názov]. Id je zo stránky a oblasti (do adresy a formulára). */
    public static function casti(array $D): array
    {
        $von = [];
        foreach (Vykreslenie::CASTI as $o => $str) foreach ($str as $p => $n) {
            // leták Schiedel na stránke pripravenej vlnou 6 je v obsahu stránky katalógu (upravuje sa v Katalógu)
            if ($o === 'kat-obr-571' && is_array(Vykreslenie::kat_stranka($D, $p)['bloky'] ?? null)) continue;
            if (Vykreslenie::cast($D, $p, $o)) $von[self::idCasti($p, $o)] = [$p, $o, $n];
        }
        return $von;
    }

    public static function idCasti(string $p, string $o): string
    {
        return str_replace('/', '-', substr($p, 0, -5)) . '--' . $o;
    }

    /** Druhy blokov, ktoré sa dajú v časti pridať (leták Schiedel má len jeden obrázok). */
    public static function noveVCasti(string $o): array
    {
        return $o === 'kat-obr-571' ? [] : ['nadpis', 'text', 'zoznam', 'fotky', 'pdf'];
    }

    /** Časť stránky na úpravu: [stránka, oblasť, názov, časť, chyba]. Kontrola verzie časti (formulár zo staršej obrazovky). */
    public static function castNaUpravu(array $D, string $id, $verzia = null): array
    {
        $c = self::casti($D)[$id] ?? null;
        if (!$c) return [null, null, null, null, 'Táto časť stránky sa zatiaľ nedá upravovať.'];
        [$p, $o, $n] = $c;
        $x = Vykreslenie::cast($D, $p, $o);
        if ($verzia !== null && (int)$verzia !== (int)($x['verzia'] ?? 0)) return [null, null, null, null, 'Medzitým túto časť stránky niekto zmenil. Otvorte ju znova.'];
        return [$p, $o, $n, $x, null];
    }

    /** Blok v časti stránky z obrazovky bloku (ako Obsah::blok pri novinke). Leták Schiedel: len fotky, najviac jedna;
     *  popis pôvodného obrázka je jeho alternatívny text. Vráti [$D, chyba, blok, id bloku]. */
    public static function blokCasti(array $D, string $id, string $bid, array $post, array $files): array
    {
        [$p, $o, $n, $c, $e] = self::castNaUpravu($D, $id, $post['verzia'] ?? -1);
        if ($e) return [$D, $e, null, $bid];
        $bl = $c['bloky'];
        if ($bid === 'nova') {
            $typ = (string)($post['typ'] ?? '');
            if (!in_array($typ, self::noveVCasti($o), true)) return [$D, 'Tento druh obsahu sa tu nedá pridať.', null, $bid];
            if (count($bl) >= 40) return [$D, 'Tu môže byť najviac 40 častí.', null, $bid];
            $j = null; $stary = ['typ' => $typ];
        } else {
            $j = self::indexBloku(['bloky' => $bl], $bid);
            if ($j === null) return [$D, 'Táto časť už neexistuje. Otvorte obrazovku znova.', null, $bid];
            $stary = $o === 'kat-obr-571' ? self::altAkoPopis($bl[$j]) : $bl[$j];
        }
        [$nb, $e] = Bloky::zFormulara($stary, $post, $files, $o === 'kat-obr-571' ? 'Leták Schiedel' : 'Akciový leták', $o === 'kat-obr-571', "cast:$id:$bid");
        if ($e) return [$D, $e, $nb, $bid];
        if ($o === 'kat-obr-571') {
            if (count($nb['fotky'] ?? []) > 1) return [$D, 'Tu môže byť len jeden obrázok. Pri výmene zaškrtnite Odstrániť fotku pri starom obrázku a vyberte nový.', $nb, $bid];
            foreach ($nb['fotky'] as &$f) if (($f['zdroj'] ?? '') !== 'sprava') { $f['alt'] = (string)($f['popis'] ?? $f['alt'] ?? ''); unset($f['popis']); }
            unset($f);
        }
        $nb = ['id' => $j === null ? Bloky::noveId(array_column($bl, 'id')) : $stary['id']] + $nb;
        if ($j === null) $bl[] = $nb; else $bl[$j] = $nb;
        return [self::ulozCast($D, $p, $o, $c, $bl), null, $nb, $nb['id']];
    }

    /** Pôvodný obrázok letáku Schiedel na obrazovke bloku: pole popisu ukazuje jeho alternatívny text. */
    public static function altAkoPopis(array $b): array
    {
        foreach ($b['fotky'] ?? [] as $i => $f) if (($f['zdroj'] ?? '') !== 'sprava') $b['fotky'][$i]['popis'] = (string)($f['alt'] ?? '');
        return $b;
    }

    private static function ulozCast(array $D, string $p, string $o, array $c, array $bl): array
    {
        $c['bloky'] = array_values($bl);
        $c['verzia'] = (int)($c['verzia'] ?? 0) + 1;
        $D['stranky'][$p][$o] = $c;
        return $D;
    }

    /** Odstráni blok z časti stránky (leták Schiedel: blok ostane, obrázok sa odstráni v ňom). Vráti [$D, chyba]. */
    public static function blokCastiZmazat(array $D, string $id, string $bid, $verzia): array
    {
        [$p, $o, , $c, $e] = self::castNaUpravu($D, $id, $verzia);
        if ($e) return [$D, $e];
        if ($o === 'kat-obr-571') return [$D, 'Obrázok odstránite zaškrtnutím Odstrániť fotku a tlačidlom Uložiť.'];
        $j = self::indexBloku(['bloky' => $c['bloky']], $bid);
        if ($j === null) return [$D, 'Táto časť už neexistuje. Otvorte obrazovku znova.'];
        $bl = $c['bloky']; array_splice($bl, $j, 1);
        return [self::ulozCast($D, $p, $o, $c, $bl), null];
    }

    /** Posunie blok v časti stránky o jedno miesto. Vráti [$D, chyba]. */
    public static function blokCastiPosun(array $D, string $id, string $bid, int $smer, $verzia): array
    {
        [$p, $o, , $c, $e] = self::castNaUpravu($D, $id, $verzia);
        if ($e) return [$D, $e];
        $bl = $c['bloky'];
        $j = self::indexBloku(['bloky' => $bl], $bid);
        if ($j === null) return [$D, 'Táto časť už neexistuje. Otvorte obrazovku znova.'];
        $k = $j + $smer;
        if ($k < 0 || $k >= count($bl)) return [$D, null];
        $b = array_splice($bl, $j, 1)[0];
        array_splice($bl, $k, 0, [$b]);
        return [self::ulozCast($D, $p, $o, $c, $bl), null];
    }

    /** Staršie letáky: ukázať aj letáky zo stránky Akcie (akcie_letaky). Vráti [$D, chyba]. */
    public static function castLetaky(array $D, string $id, bool $zap, $verzia): array
    {
        [$p, $o, , $c, $e] = self::castNaUpravu($D, $id, $verzia);
        if ($e) return [$D, $e];
        if ($o !== 'letak-stare') return [$D, 'Táto voľba tu nie je.'];
        if (($c['akcie_letaky'] ?? true) === $zap) return [$D, 'Nastavenie je rovnaké ako na webe, nie je čo zmeniť.'];
        $c['akcie_letaky'] = $zap;
        return [self::ulozCast($D, $p, $o, $c, $c['bloky']), null];
    }

    // ---------- texty pre Google (texty.stranky; pri Kontakte, Akciách a Letáku popis z firma a cennik) ----------
    /** Stránky s textami pre Google v správe: [stránka => názov], hlavné stránky a katalóg (akcie a novinky majú vlastné). */
    public static function strankyGoogle(array $D): array
    {
        $K = Nastavenie::konstanty();
        $hlavne = []; $kat = [];
        foreach (array_keys($D['texty']['stranky'] ?? []) as $p) {
            if (!is_string($p) || !preg_match('#\A[a-z0-9][a-z0-9/-]*\.html\z#', $p)) continue;
            if (str_starts_with($p, 'katalog/')) $kat[$p] = $p === 'katalog/index.html' ? 'Katalóg' : ($K['nazvy'][$p] ?? $p);
            else $hlavne[$p] = Kontrola::nazovStranky($p, Zmena::sKonstantami($D));
        }
        if ($hlavne || $kat) foreach (['kontakt.html', 'akcie/index.html', 'letak.html'] as $p) $hlavne[$p] = Kontrola::nazovStranky($p, Zmena::sKonstantami($D));
        $poradie = ['index.html', 'akcie/index.html', 'letak.html', 'novinky/index.html', 'sluzby.html', 'doprava.html', 'o-nas.html', 'kontakt.html', 'caste-otazky.html', 'galeria/index.html', '404.html'];
        uksort($hlavne, fn($a, $b) => (array_search($a, $poradie, true) === false ? 99 : array_search($a, $poradie, true)) <=> (array_search($b, $poradie, true) === false ? 99 : array_search($b, $poradie, true)) ?: strcmp($a, $b));
        ksort($kat);
        return ['Hlavné stránky' => $hlavne, 'Katalóg' => $kat];
    }

    /** Pole popisu pre Google stránky: kde je uložený (null = texty.stranky) a premenné, ktoré v ňom môžu byť. */
    const POPIS_GOOGLE = ['kontakt.html' => ['firma', 'kontakt_popis', ['{hodiny_veta}' => '[otváracie hodiny]']],
                          'akcie/index.html' => ['cennik', 'akcie_popis', ['{datum}' => '[dátum cenníka]']],
                          'letak.html' => ['cennik', 'letak_popis', ['{datum}' => '[dátum cenníka]']]];

    /** Titulok a popis pre Google stránky $p z formulára (titulok, popis). Overí dĺžky po doplnení premenných a typografii
     *  (ako náhľad: titulok s „ | Stavebniny Richtárik Nitra“ najviac 60 znakov, popis 120 až 155). Vráti [$D, chyba]. */
    public static function google(array $D, string $p, array $post): array
    {
        $vsetky = array_merge(...array_values(self::strankyGoogle($D)));
        if (!isset($vsetky[$p])) return [$D, 'Pri tejto stránke sa v správe nedá upraviť, ako ju ukáže Google.'];
        $st = Vykreslenie::stranka_google($D, $p) ?? [];
        $t = Kontrola::text($post['titulok'] ?? '', 200);
        if ($e = Kontrola::chybaTextu($t, '„Názov pre Google“', 5, 70)) return [$D, $e];
        $pole = self::POPIS_GOOGLE[$p] ?? null;
        $d = Kontrola::text($post['popis'] ?? '', 600);
        if ($pole) $d = strtr($d, array_flip($pole[2]));
        if ($e = Kontrola::chybaTextu(str_replace(array_keys($pole[2] ?? []), 'xxxxx', $d), '„Popis pre Google“', 50, 300)) return [$D, $e];
        $X = $D;
        // celý záznam stránky (aj vrch stránky z vlny 5, ktorý pri Kontakte, Akciách a Letáku býva bez titulku) ostane
        $cely = is_array($D['texty']['stranky'][$p] ?? null) ? $D['texty']['stranky'][$p] : [];
        [$t0] = Vykreslenie::seo(Zmena::sKonstantami($D), $p);
        if (!Bloky::rovnake($t, $t0)) $X['texty']['stranky'][$p] = array_merge($cely, $st, ['titulok' => $t]);
        if ($pole) {
            if (!Bloky::rovnake($d, (string)$D[$pole[0]][$pole[1]])) {
                $X[$pole[0]][$pole[1]] = $d;
                if ($p === 'kontakt.html') unset($X['firma']['kontakt_popis_kratky']);   // vlastný popis: bez staršej kratšej náhrady
            }
        } elseif (!Bloky::rovnake($d, (string)($st['popis'] ?? ''))) $X['texty']['stranky'][$p] = array_merge($cely, $X['texty']['stranky'][$p] ?? $st, ['popis' => $d]);
        if (Pomocne::rovnake($X, $D)) return [$D, 'Texty sú rovnaké ako na webe, nie je čo zmeniť.'];
        // dĺžky ako pri akcii a novinke (Seo::chyby), z textov tak, ako budú na webe (premenné doplnené, typografia)
        $XK = Zmena::sKonstantami($X);
        [$tw, $dw] = Vykreslenie::seo($XK, $p);
        $pr = ($X['texty']['stranky'][$p]['pripona'] ?? true) !== false;
        if ($ch = Seo::chyby(Typografia::opravy($tw, false), null, Typografia::txt($dw), $pr)) return [$D, implode(' ', $ch)];
        return [$X, null];
    }

    // ---------- doprava pri akciách (texty.doprava_akcie, oblasť doprava-akcie na stránke Doprava) ----------
    const DOPRAVA_ZOZNAMY = ['c' => 'cennik', 'd' => 'dalsie'];
    const DOPRAVA_RIADKOV = 20;

    /** Možnosti odkazu riadka: hodnota v zozname => [odkaz, akcia, popis pre majiteľa]. */
    public static function dopravaOdkazy(array $D): array
    {
        $K = Nastavenie::konstanty();
        $m = ['' => [null, null, 'Bez odkazu']];
        foreach ($D['akcie']['akcie'] as $a) {
            $ciel = $a['stranka'] ?: ($a['odkaz']['stranka'] ?? null);
            if ($ciel) $m['akcia:' . $a['id']] = [$ciel, $a['id'], 'Akcia: ' . $a['nazov'] . ($a['stranka'] ? '' : ' (len karta)') . ($a['viditelna'] ? '' : ' – skrytá')];
        }
        foreach ($D['novinky']['novinky'] as $n) $m['novinka:' . $n['id']] = [$n['stranka'], null, 'Novinka: ' . $n['nazov'] . ($n['viditelna'] ? '' : ' – skrytá')];
        foreach ($K['nazvy'] as $p => $nz) $m['katalog:' . $p] = [$p, null, 'Katalóg: ' . $nz];
        return $m;
    }

    /** Hodnota v zozname odkazov pre uložený riadok (alebo 'ponechat', keď odkaz nie je medzi možnosťami). */
    public static function dopravaVyber(array $D, array $x): string
    {
        foreach (self::dopravaOdkazy($D) as $k => [$o, $a]) if ($o === ($x['odkaz'] ?? null) && $a === ($x['akcia'] ?? null)) return $k;
        return 'ponechat';
    }

    /** Doprava pri akciách z formulára. Riadky v poradí poradie_c[] / poradie_d[] (kľúče r<i> uložené, n<k> nové), odkaz len
     *  z možností (dopravaOdkazy), nezmenený riadok ostane do bajtu. Vráti [$D, chyba]. */
    public static function dopravaAkcie(array $D, array $post): array
    {
        $st = $D['texty']['doprava_akcie'] ?? null;
        if (!is_array($st)) return [$D, 'Doprava pri akciách sa zatiaľ nedá upravovať (príprava starých stránok ešte neprebehla).'];
        $mozn = self::dopravaOdkazy($D);
        $nove = $st;
        foreach (self::DOPRAVA_ZOZNAMY as $z => $kl) {
            $stare = array_values($st[$kl] ?? []);
            $riadky = is_array($post[$z] ?? null) ? $post[$z] : [];
            $von = []; $videne = [];
            foreach ((array)($post['poradie_' . $z] ?? []) as $k) {
                if (!is_string($k) || !preg_match('/^[rn]\d{1,3}$/', $k) || isset($videne[$k])) continue;
                $videne[$k] = 1;
                $r = is_array($riadky[$k] ?? null) ? $riadky[$k] : [];
                $s = $k[0] === 'r' ? ($stare[(int)substr($k, 1)] ?? null) : null;
                if ($k[0] === 'r' && $s === null) continue;
                if (!empty($r['zmazat'])) continue;
                $nazovV = Kontrola::text($r['nazov'] ?? '', 500); $textV = Kontrola::text($r['text'] ?? '', 1000);
                if ($s === null && $nazovV === '' && $textV === '') continue;   // prázdny nový riadok
                [$nazov, $e] = Bloky::pole($nazovV, $s['nazov'] ?? null, 'Tovar', 2, 60);
                if ($e) return [$D, $e];
                [$text, $e] = Bloky::pole($textV, $s['text'] ?? null, "Podmienky dopravy pri „{$nazov}“", 5, 300);
                if ($e) return [$D, $e];
                $o = (string)($r['odkaz'] ?? '');
                if ($o === 'ponechat' && $s !== null) { $odkaz = $s['odkaz'] ?? null; $akcia = $s['akcia'] ?? null; }
                elseif (isset($mozn[$o])) [$odkaz, $akcia] = $mozn[$o];
                else return [$D, "Vyberte, kam vedie odkaz pri „{$nazov}“."];
                $x = ['nazov' => $nazov, 'odkaz' => $odkaz, 'text' => $text] + ($akcia !== null ? ['akcia' => $akcia] : []);
                $von[] = $s !== null && Pomocne::rovnake($x, $s) ? $s : $x;
            }
            if (count($von) > self::DOPRAVA_RIADKOV) return [$D, 'Zoznam môže mať najviac ' . self::DOPRAVA_RIADKOV . ' riadkov.'];
            $nove[$kl] = $von;
        }
        [$uvod, $e] = Bloky::pole($post['dalsie_uvod'] ?? '', $st['dalsie_uvod'] ?? null, 'Veta nad ďalšími akciami', 10, 200);
        if ($e) return [$D, $e];
        $nove['dalsie_uvod'] = $uvod;
        if (Pomocne::rovnake($nove, $st)) return [$D, 'Doprava pri akciách je rovnaká ako na webe, nie je čo zmeniť.'];
        $D['texty']['doprava_akcie'] = $nove;
        return [$D, null];
    }

    // ---------- kontakt ----------
    /** Telefón do tvaru webu: mobil 0905 622 223, pevná linka 037 651 17 77; vráti [zobrazenie, tel] alebo null. */
    public static function telefon(string $v, bool $mobil): ?array
    {
        $c = preg_replace('/[\s\/-]/', '', $v);
        if (str_starts_with($c, '+421')) $c = '0' . substr($c, 4); elseif (str_starts_with($c, '00421')) $c = '0' . substr($c, 5);
        if (!preg_match('/^0\d{9}$/', $c)) return null;
        if ($mobil && !str_starts_with($c, '09')) return null;
        $zobr = $mobil ? substr($c, 0, 4) . ' ' . substr($c, 4, 3) . ' ' . substr($c, 7, 3) : substr($c, 0, 3) . ' ' . substr($c, 3, 3) . ' ' . substr($c, 6, 2) . ' ' . substr($c, 8, 2);
        return [$zobr, '+421' . substr($c, 1)];
    }

    /** Údaje firmy z formulára Kontakt a firma: [pole => [hodnota, chyba]]. */
    const FIRMA = ['majitel' => 'Názov firmy', 'ulica' => 'Ulica a číslo', 'mesto' => 'PSČ a mesto', 'ico' => 'IČO', 'dic' => 'DIČ', 'mapa' => 'Odkaz na mapu'];

    public static function firmaPole(string $k, string $v): array
    {
        $v = trim(preg_replace('/[ \x{a0}]+/u', ' ', Kontrola::text($v, 400)));
        // názov, ulica a mesto sa na webe nahrádzajú tak, ako sú, aj v atribútoch HTML a v údajoch pre Google (Kontakt::nahrad):
        // rovné úvodzovky by tam rozbili stránku a znaky, ktoré vykreslenie oblasti zapíše inak (& → &amp;), by nová podoba
        // so starou vnútri („Novozámocká 62/68 & 70“) zdvojila; typografické „ “ a ’ nevadia
        $uvodz = fn(string $n) => preg_match('/["&\']/', $v) ? "V poli $n nepoužívajte znaky \" & '. Úvodzovky napíšte ako „ “, namiesto & napíšte a." : null;
        switch ($k) {
            case 'majitel': case 'ulica':
                return [$v, Kontrola::chybaTextu($v, '„' . self::FIRMA[$k] . '“', 3, 80) ?? $uvodz('„' . self::FIRMA[$k] . '“')];
            case 'mesto':
                if (!preg_match('/^([0-9]{3}) ?([0-9]{2}) +(\S.*)$/u', $v, $m)) return [$v, 'PSČ a mesto napíšte napríklad 949 05 Nitra, Horné Krškany.'];
                $v = "$m[1] $m[2] $m[3]";
                return [$v, Kontrola::chybaTextu($v, '„PSČ a mesto“', 8, 80) ?? $uvodz('„PSČ a mesto“')];
            case 'ico':
                $c = str_replace(' ', '', $v);
                return preg_match('/^[0-9]{6,8}$/', $c) ? [$c, null] : [$v, 'IČO napíšte ako 8 číslic, napríklad 45959846.'];
            case 'dic':
                $c = strtoupper(str_replace(' ', '', $v));
                return preg_match('/^(SK)?[0-9]{10}$/', $c) ? [$c, null] : [$v, 'DIČ napíšte ako 10 číslic, s SK na začiatku, ak ho tak máte (napríklad SK1083167855).'];
            case 'mapa':
                return preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(/[A-Za-z0-9._~:/?\#@!$&()*+,;=%-]*)?$#', $v) && strlen($v) <= 300 ? [$v, null] : [$v, 'Odkaz na mapu skopírujte z Google Máp (tlačidlo Zdieľať). Musí sa začínať https://.'];
        }
        return [$v, 'Neznáme pole.'];
    }

    const PLATBY = 8;

    /** Spôsoby platby z formulára (riadky p[<kľúč>][nazov|pozn|zmazat], poradie_p[]). Vráti [platby, chyba]. */
    public static function platby(array $stare, array $post): array
    {
        $riadky = is_array($post['p'] ?? null) ? $post['p'] : [];
        $von = []; $videne = [];
        foreach ((array)($post['poradie_p'] ?? []) as $k) {
            if (!is_string($k) || !preg_match('/^[rn]\d{1,2}$/', $k) || isset($videne[$k])) continue;
            $videne[$k] = 1;
            $r = is_array($riadky[$k] ?? null) ? $riadky[$k] : [];
            $s = $k[0] === 'r' ? ($stare[(int)substr($k, 1)] ?? null) : null;
            if (($k[0] === 'r' && $s === null) || !empty($r['zmazat'])) continue;
            $nv = Kontrola::text($r['nazov'] ?? '', 300); $pv = Kontrola::text($r['pozn'] ?? '', 300);
            if ($s === null && $nv === '' && $pv === '') continue;
            [$n, $e] = Bloky::pole($nv, $s['nazov'] ?? null, 'Spôsob platby', 3, 60);
            if ($e) return [null, $e];
            [$z, $e] = Bloky::pole($pv, $s['pozn'] ?? null, "Poznámka pri „{$n}“", 0, 60);
            if ($e) return [null, $e];
            if (preg_match('/[()]/', $n . $z)) return [null, 'Spôsob platby a poznámku napíšte bez zátvoriek, poznámka bude na webe v zátvorke sama.'];
            $von[] = ['nazov' => $n, 'pozn' => $z];
        }
        if (count($von) > self::PLATBY) return [null, 'Spôsobov platby môže byť najviac ' . self::PLATBY . '.'];
        return [$von, null];
    }

    public static function kontakt(array $D, array $post): array
    {
        $m = self::telefon((string)($post['mobil'] ?? ''), true);
        if (!$m) return [$D, 'Mobil napíšte ako 10 číslic, napríklad 0905 622 223.'];
        $p = self::telefon((string)($post['pevna'] ?? ''), false);
        if (!$p) return [$D, 'Pevnú linku napíšte ako 10 číslic s predvoľbou, napríklad 037 651 17 77.'];
        $email = strtolower(Kontrola::text($post['email'] ?? '', 100));
        if (!preg_match('/^[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$/', $email)) return [$D, 'E-mail nie je v správnom tvare.'];
        $nova = array_merge($D['firma'], ['mobil' => $m[0], 'mobil_tel' => $m[1], 'pevna' => $p[0], 'pevna_tel' => $p[1], 'email' => $email]);
        if ($nova['mobil'] === $nova['pevna']) return [$D, 'Mobil a pevná linka nemôžu byť rovnaké.'];
        // údaje firmy (adresa, IČO, DIČ, odkaz na mapu): len polia, ktoré formulár poslal; nezmenené ostanú do bajtu
        foreach (self::FIRMA as $k => $n) {
            if (!isset($post[$k]) || !is_string($post[$k])) continue;
            if (Bloky::rovnake((string)$post[$k], (string)($D['firma'][$k] ?? ''))) continue;
            [$v, $e] = self::firmaPole($k, $post[$k]);
            if ($e) return [$D, $e];
            $nova[$k] = $v;
        }
        $platby = $D['firma']['platby'] ?? null;
        if (is_array($platby) && isset($post['poradie_p'])) {
            [$pl, $e] = self::platby($platby, $post);
            if ($e) return [$D, $e];
            if (!Pomocne::rovnake($pl, $platby)) $platby = $pl;
        }
        $pary = Kontakt::pary($D['firma'], $nova);
        $inePlatby = is_array($platby) && !Pomocne::rovnake($platby, $D['firma']['platby'] ?? null);
        if (!$pary && !$inePlatby) return [$D, 'Kontakt a údaje firmy sú rovnaké ako na webe, nie je čo zmeniť.'];
        // všetky texty v údajoch (popis Kontaktu, časté otázky, texty stránok a pre Google…) s novým kontaktom a adresou
        if ($pary) {
            $nove = Kontakt::nahradVDatach(array_intersect_key($D, array_flip(Zmena::MENA)), $pary);
            foreach (Zmena::MENA as $k) $D[$k] = $nove[$k];
        }
        $D['firma'] = array_merge($D['firma'], array_intersect_key($nova, array_flip(array_merge(['mobil', 'mobil_tel', 'pevna', 'pevna_tel', 'email'], array_keys(self::FIRMA)))));
        if ($inePlatby) $D['firma']['platby'] = $platby;
        return [$D, null];
    }
}
