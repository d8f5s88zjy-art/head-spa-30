<?php
// Príprava dát pre šablóny a vykreslenie označených oblastí – do bajtu to isté ako nastroje/vykreslenie.py (build.py).
// Funkcie majú rovnaké mená ako v Pythone; novú funkciu pridávajte len s testom zhody (nastroje/sprava_zhoda.py).
// $D = ['firma'=>…, 'cennik'=>…, 'akcie'=>…, 'caste'=>…, 'k'=>konštanty z sprava/kostry/konstanty.json]
defined('SPRAVA') || exit;

final class Vykreslenie
{
    const ZNACKA = '/<!--s:([a-z0-9-]+)-->(.*?)<!--\/s:\1-->/s';
    const DNI_KRATKO = ['', 'Po', 'Ut', 'St', 'Št', 'Pi', 'So', 'Ne'];
    const DNI_DLHO = ['', 'Pondelok', 'Utorok', 'Streda', 'Štvrtok', 'Piatok', 'Sobota', 'Nedeľa'];
    const DNI_LD = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    const SKONCILA = 'Táto akcia sa už skončila. Aktuálne akcie nájdete na stránke Akcie.';

    private static function txt(?string $s): string { return Typografia::txt($s); }
    /** Relatívna cesta zo stránky $c k súboru $z; celá adresa (https://…, odkaz na web výrobcu alebo PDF mimo webu) ostáva. */
    private static function rel(string $c, string $z): string { return preg_match('#\Ahttps?://#i', $z) ? $z : Pomocne::rel($c, $z); }

    /** Len obrazovka Upraviť stránku (správa): pred každý blok ide značka <!--b:id--> a pred každý výrobok s id
     *  <!--v:id-->, aby sa dali na stránke ukázať ako časti na ťuknutie. Predvolene vypnuté; na web sa značky nikdy
     *  nedostanú (Kontrola::vystup ich odmietne) a Python ich nevyrába. */
    public static bool $znackyBlokov = false;
    /** Len testy (v prevádzke prázdne): oblasti skúšobných vĺn prípravy, id => fn(string $cesta, array $D): string. */
    public static array $testoveOblasti = [];

    public static function datum_html(string $d): string
    {
        return str_replace("\u{a0}", '&nbsp;', Pomocne::e(self::txt($d)));
    }

    public static function strany(int $n): string
    {
        return $n == 1 ? "$n strana" : (($n >= 2 && $n <= 4) ? "$n strany" : "$n strán");
    }

    // ---------- otváracie hodiny ----------
    public static function cas(string $c): string
    {
        [$h, $m] = explode(':', $c);
        return ((int)$h) . ':' . $m;
    }

    public static function hodiny_riadky(array $D): array
    {
        $von = [];
        foreach ($D['firma']['hodiny'] as $i => $s) {
            $d = $s['dni']; $a = $d[0]; $b = $d[count($d) - 1];
            $kratko = $a == $b ? self::DNI_KRATKO[$a] : self::DNI_KRATKO[$a] . ' – ' . self::DNI_KRATKO[$b];
            $dlho = $a == $b ? self::DNI_DLHO[$a] : self::DNI_DLHO[$a] . ' – ' . mb_strtolower(self::DNI_DLHO[$b]);
            $von[] = ['prvy' => $i == 0, 'kratko' => $kratko, 'dlho' => $dlho, 'uvod' => $a == $b ? $dlho : $kratko,
                      'dni' => $a == $b ? (string)$a : "$a-$b", 'cas' => self::cas($s['od']) . ' – ' . self::cas($s['do'])];
        }
        return $von;
    }

    public static function hodiny_veta(array $D, bool $velke = false): string
    {
        $v = implode(', ', array_map(fn($r) => mb_strtolower($r['dlho']) . ' ' . $r['cas'], self::hodiny_riadky($D)));
        return $velke ? mb_strtoupper(mb_substr($v, 0, 1)) . mb_substr($v, 1) : $v;
    }

    public static function datum_sk(string $iso, bool $rok = true): string
    {
        [$r, $m, $d] = explode('-', $iso);
        return $rok ? ((int)$d) . '. ' . ((int)$m) . '. ' . $r : ((int)$d) . '. ' . ((int)$m) . '.';
    }

    public static function vynimka_text(array $v): string
    {
        $od = $v['od']; $do = $v['do'];
        if ($od === $do) $rozsah = self::datum_sk($od);
        elseif (substr($od, 0, 4) === substr($do, 0, 4)) $rozsah = self::datum_sk($od, false) . ' – ' . self::datum_sk($do);
        else $rozsah = self::datum_sk($od) . ' – ' . self::datum_sk($do);
        $stav = !empty($v['zatvorene']) ? 'zatvorené' : 'otvorené ' . self::cas($v['cas_od']) . ' – ' . self::cas($v['cas_do']);
        return self::txt((($v['nazov'] ?? '') !== '' ? $v['nazov'] : 'Mimoriadne') . " $rozsah: $stav");
    }

    private static function vynimkyZoradene(array $D): array
    {
        $v = $D['firma']['vynimky'] ?? [];
        usort($v, fn($a, $b) => [$a['od'], $a['do']] <=> [$b['od'], $b['do']]);
        return $v;
    }

    public static function vynimky(array $D): array
    {
        return array_map(fn($v) => ['do' => $v['do'], 'text' => self::vynimka_text($v)], self::vynimkyZoradene($D));
    }

    public static function hodiny_ld(array $D): array
    {
        $von = [];
        foreach ($D['firma']['hodiny'] as $s) {
            $dni = array_map(fn($x) => self::DNI_LD[$x], $s['dni']);
            $von[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => count($dni) > 1 ? $dni : $dni[0], 'opens' => $s['od'], 'closes' => $s['do']];
        }
        return $von;
    }

    /** PSČ a obec z poľa „PSČ a mesto“ (firma.mesto, napr. „949 05 Nitra, Horné Krškany“ → [„949 05“, „Nitra“]); bez PSČ
     *  na začiatku ['', celé pole]. To isté ako psc_mesto v nastroje/vykreslenie.py. */
    public static function psc_mesto(string $m): array
    {
        return preg_match('/^([0-9]{3} ?[0-9]{2}) +([^,]+?) *(?:,.*)?$/su', $m, $x) ? [$x[1], $x[2]] : ['', $m];
    }

    public static function firma_ld(array $D): string
    {
        $f = $D['firma']; $k = $D['k'];
        [$psc, $obec] = self::psc_mesto($f['mesto']);
        $d = ['@context' => 'https://schema.org', '@type' => 'HardwareStore', '@id' => $k['domena'] . '#predajna', 'name' => $f['nazov'] ?? 'Stavebniny Richtárik',
              'alternateName' => $f['majitel'], 'telephone' => [$f['mobil_tel'], $f['pevna_tel']], 'email' => $f['email'],
              'foundingDate' => '1997',
              'address' => ['@type' => 'PostalAddress', 'streetAddress' => $f['ulica'], 'addressLocality' => $obec] + ($psc !== '' ? ['postalCode' => $psc] : []) + ['addressCountry' => 'SK'],
              'openingHoursSpecification' => self::hodiny_ld($D)]
           + (!empty($f['vynimky']) ? ['specialOpeningHoursSpecification' => array_map(fn($v) => ['@type' => 'OpeningHoursSpecification', 'validFrom' => $v['od'], 'validThrough' => $v['do'],
                 'opens' => !empty($v['zatvorene']) ? '00:00' : $v['cas_od'], 'closes' => !empty($v['zatvorene']) ? '00:00' : $v['cas_do']], self::vynimkyZoradene($D))] : [])
           + ['paymentAccepted' => 'Cash, Credit Card', 'areaServed' => 'Slovensko', 'url' => $k['domena'], 'logo' => $k['domena'] . 'img/logo-rs-720.png',
              'image' => $k['domena'] . $k['og_img'], 'hasMap' => 'https://maps.google.com/?cid=137067579998285540', 'taxID' => $f['dic']];
        return Pomocne::jsonPy($d);
    }

    // ---------- cenník a akcie ----------
    public static function cennik_aktualny(array $D): array
    {
        foreach ($D['cennik']['cenniky'] as $x) if ($x['id'] === $D['cennik']['aktualny']) return $x;
        throw new RuntimeException('aktuálny cenník chýba');
    }

    public static function cennik_text(array $D, bool $dlhy = false): string
    {
        $c = self::cennik_aktualny($D);
        return self::txt($dlhy ? "Cenník akcií z {$c['datum']} (PDF, " . self::strany((int)$c['strany']) . ')' : "Cenník akcií z {$c['datum']} (PDF)");
    }

    /** Zľavy so zákazníckou kartou (cennik.zlavy, schéma 2: hotovost, karta, firmy_nadpis, firmy) alebo null. */
    public static function zlavy(array $D): ?array
    {
        $z = $D['cennik']['zlavy'] ?? null;
        return is_array($z) && is_string($z['hotovost'] ?? null) && is_string($z['karta'] ?? null) ? $z : null;
    }

    /** Veta o zľavách s doplnenými percentami ({hotovost} → „5 %“, {karta} → „3,3 %“), dátum cenníka ({datum}) ešte nie. */
    public static function zlava_surova(array $D): string
    {
        $z = self::zlavy($D);
        return $z ? str_replace(['{hotovost}', '{karta}'], [$z['hotovost'] . ' %', $z['karta'] . ' %'], $D['cennik']['zlava']) : $D['cennik']['zlava'];
    }

    public static function zlava(array $D): string
    {
        return self::txt(str_replace('{datum}', self::cennik_aktualny($D)['datum'], self::zlava_surova($D)));
    }

    /** Zoznam zliav v páse faktov (úvod, O nás; oblasť karta-zlavy). Texty sú konečné (typografia pri uložení v správe). */
    public static function karta_zlavy_vm(array $z): array
    {
        return ['hotovost' => $z['hotovost'], 'karta' => $z['karta'],
                'firmy' => ($z['firmy_nadpis'] ?? '') !== '' ? ['nadpis' => $z['firmy_nadpis'], 'text' => (string)($z['firmy'] ?? '')] : null];
    }

    /** Dátum „Platí do“ akcie (ISO) na webe: „31.&nbsp;12.&nbsp;2026“, bez dátumu null. */
    public static function plati_do(array $a): ?string
    {
        return !empty($a['plati_do']) ? self::datum_html(self::datum_sk($a['plati_do'])) : null;
    }

    public static function viditelne(array $D): array
    {
        return array_values(array_filter($D['akcie']['akcie'], fn($a) => $a['viditelna']));
    }

    public static function akcia(array $D, string $cesta): ?array
    {
        foreach ($D['akcie']['akcie'] as $a) if ($a['stranka'] === $cesta) return $a;
        return null;
    }

    public static function karta_akcie(array $D, array $a, string $cesta): array
    {
        if ($a['stranka']) { $href = self::rel($cesta, $a['stranka']); $viac = 'Leták akcie'; }
        else { $href = self::rel($cesta, $a['odkaz']['stranka']); $viac = $a['odkaz']['text']; }
        // obrázok na karte: miniatúra letáku alebo celá fotka tovaru (foto), aj pri karte bez vlastnej stránky
        $n = $a['nahlad'] ?? null;
        return ['href' => $href, 'stitok' => self::txt($a['stitok']), 'nazov' => self::txt($a['nazov']), 'karta' => self::txt($a['karta']), 'viac' => self::txt($viac), 'plati_do' => self::plati_do($a),
                'nahlad' => $n ? ['src' => self::rel($cesta, $n['src']), 'w' => $n['w'], 'h' => $n['h'], 'foto' => !empty($n['foto']), 'srcset' => self::nahlad_srcset($n, $cesta)] : null];
    }

    /** srcset obrázka na karte akcie, ak má viac šírok (fotka tovaru 300 a 600 px pre telefón s hustotou 2–3); jedna šírka → null. */
    public static function nahlad_srcset(array $n, string $cesta): ?string
    {
        $s = $n['sirky'] ?? [];
        return count($s) > 1 ? implode(', ', array_map(fn($x) => self::rel($cesta, $x[1]) . ' ' . $x[0] . 'w', $s)) : null;
    }

    public static function pdf_text(array $a, array $p): string
    {
        if (!empty($p['text'])) return self::txt($p['text']);
        return self::txt(!empty($p['datum']) ? "Leták akcie: {$a['nazov']} (PDF, {$p['datum']})" : "Leták akcie: {$a['nazov']} (PDF)");
    }

    public static function akcia_vm(array $D, string $cesta): array
    {
        $a = self::akcia($D, $cesta); $f = $D['firma']; $c = self::cennik_aktualny($D);
        // veta o zľavách so zákazníckou kartou a odkaz na cenník akcií sa pri akcii dajú vypnúť (zlava_veta, cennik_odkaz)
        $vm = ['id' => $a['id'], 'stitok' => self::txt($a['stitok']), 'zlava' => ($a['zlava_veta'] ?? true) ? self::zlava($D) : null, 'plati_do' => self::plati_do($a),
               'cennik_odkaz' => (bool)($a['cennik_odkaz'] ?? true), 'cennik_href' => self::rel($cesta, $c['pdf']),
               'cennik_text' => self::cennik_text($D), 'mobil' => $f['mobil'], 'mobil_tel' => $f['mobil_tel'], 'email' => $f['email'],
               'predmet' => Pomocne::quote('Akcia ' . $a['nazov']), 'skoncila' => !$a['viditelna'], 'akcie_href' => self::rel($cesta, 'akcie/index.html')];
        $sk = self::kat_skryte($D); $kat = array_values(array_filter($a['katalog'], fn($k) => !isset($sk[$k])));   // skrytá stránka katalógu nemá odkaz
        $vm['katalog'] = $kat ? ['odkazy' => array_map(fn($k) => ['href' => self::rel($cesta, $k), 'text' => self::txt(self::kat_nazov($D, $k))], $kat)] : null;
        if ($a['ceny']) {
            $tab = array_map(fn($t) => ['nadpis' => self::txt($t['nadpis']), 'poznamka' => self::txt($t['poznamka']),
                                        'riadky' => array_map(fn($r) => ['a' => self::txt($r[0]), 'b' => self::txt($r[1])], $t['riadky'])], $a['ceny']);
            if (!empty($a['ceny_zadane'])) {   // ceny zadané v správe: nadpis s dátumom zadania, nie dátum cenníka
                $stare = !empty($a['skryt_ceny']);
                $vm['ceny_zadane'] = self::txt('Akciové ceny (zadané ' . $a['ceny_zadane'] . ')');
            } else {
                $stare = (($a['cennik'] ?? null) !== $D['cennik']['aktualny']) || !empty($a['skryt_ceny']);
                $vm['ceny_zadane'] = null;
            }
            $vm['ceny_sekcia'] = ['tabulky' => $stare ? [] : $tab, 'stare' => $stare];
        } else { $vm['ceny_sekcia'] = null; $vm['ceny_zadane'] = null; }
        $l = $a['letak'] ?? null;
        if ($l) {
            $vm['letak'] = ['nazov' => self::txt($a['nazov']), 'src' => self::rel($cesta, $l['src']), 'w' => $l['w'], 'h' => $l['h'], 'velka' => self::rel($cesta, $l['velka'] ?? $l['src']),
                            'srcset' => !empty($l['sirky']) ? implode(', ', array_map(fn($x) => self::rel($cesta, $x[1]) . ' ' . $x[0] . 'w', $l['sirky'])) : '',
                            'avif' => !empty($l['avif']) ? implode(', ', array_map(fn($x) => self::rel($cesta, $x[1]) . ' ' . $x[0] . 'w', $l['avif'])) : ''];
        } else $vm['letak'] = null;
        $vm['pdf'] = array_map(fn($p) => ['href' => self::rel($cesta, $p['subor']), 'text' => self::pdf_text($a, $p)], $a['pdf']);
        $vm['pdfs'] = $vm['pdf'] || $vm['cennik_odkaz'];
        // fotky tovaru nahraté v správe (akcie[].fotky): za letákom, tou istou šablónou ako časť Fotky na stránke novinky;
        // akcia bez nich (aj staršie údaje bez kľúča fotky) nemá na stránke nič navyše
        $fotky = is_array($a['fotky'] ?? null) ? $a['fotky'] : [];
        $vm['fotky'] = $fotky ? Sablona::sablona('blok-fotky', self::blok_vm(['typ' => 'fotky', 'fotky' => $fotky], $cesta)) : '';
        return $vm;
    }

    // ---------- veľká fotka hore (hlavička akcie a novinky; šablóna hlavicka-foto.html) ----------
    const HLAVICKA_SIZES = '(max-width:700px) calc(100vw - 36px), (max-width:1000px) 40vw, 520px';   // build.py FOTO_SIZES

    /** Fotka nahratá v správe (účel hlavicka: šírky 600, 1200 a 2400 px, výrez tel pre telefón) v tom istom tvare, aký
     *  majú pripravené fotky v konštantách (hlavicky[…]['foto']). Obrázok je 1200 px ako pri pripravených; null = bez fotky. */
    public static function hlavicka_z_nahravky(array $o): ?array
    {
        $webp = array_values(array_filter(is_array($o['webp'] ?? null) ? $o['webp'] : [], fn($x) => is_array($x) && count($x) === 2));
        if (!$webp || empty($o['w']) || empty($o['h'])) return null;
        $naj = null;
        foreach ($webp as $x) if ($x[0] <= 1200 && ($naj === null || $x[0] > $naj[0])) $naj = $x;
        [$w, $src] = $naj ?? $webp[0];
        $t = is_array($o['vyrezy']['tel'] ?? null) ? $o['vyrezy']['tel'] : null;
        $tel = [];
        if ($t) {
            foreach (array_slice(is_array($t['avif'] ?? null) ? $t['avif'] : [], 0, 1) as [$tw, $c]) $tel[] = ['avif', $c, $tw];
            $tel[] = ['webp', $t['src'], $t['w']];
        }
        $pos = (string)($o['pos'] ?? '');
        return ['cela' => false, 'picture' => true, 'tel' => $tel, 'avif' => is_array($o['avif'] ?? null) ? $o['avif'] : [], 'sirky' => $webp, 'sizes' => self::HLAVICKA_SIZES, 'src' => $src, 'w' => $w,
                'h' => intdiv($o['h'] * $w * 2 + $o['w'], 2 * $o['w']), 'alt' => (string)($o['popis'] ?? ''), 'pos' => preg_match('/\A\d{1,3}% \d{1,3}%\z/', $pos) ? $pos : null];
    }

    public static function hlavicka_foto_vm(array $f, string $cesta): array
    {
        $ss = fn($l) => implode(', ', array_map(fn($x) => self::rel($cesta, $x[1]) . ' ' . $x[0] . 'w', is_array($l) ? $l : []));
        return ['cela' => !empty($f['cela']), 'picture' => !empty($f['picture']), 'tel' => array_map(fn($x) => ['typ' => $x[0], 'src' => self::rel($cesta, $x[1]), 'w' => $x[2]], $f['tel'] ?? []),
                'avif' => $ss($f['avif'] ?? []), 'srcset' => $ss($f['sirky'] ?? []), 'sizes' => (string)($f['sizes'] ?? ''), 'src' => self::rel($cesta, $f['src']), 'w' => $f['w'], 'h' => $f['h'],
                'alt' => (string)($f['alt'] ?? ''), 'pos' => ($f['pos'] ?? null) ?: null];
    }

    /** <figure> s veľkou fotkou hore pre stránku $cesta (v ľubovoľnej hĺbke). $h: názov pripravenej fotky (konštanty
     *  hlavicky), fotka nahratá v správe (objekt so zdroj: sprava), alebo nič (bez fotky → ''). */
    public static function hlavicka_foto(array $D, $h, string $cesta): string
    {
        $f = null;
        if (is_string($h)) {
            $x = $D['k']['hlavicky'][$h] ?? null;
            if (!$x) return '';
            $f = $x['foto'] ?? null;
            if (!is_array($f)) return (string)($x['html'] ?? '');   // konštanty bez štruktúry (staršie): hotová fotka pre hĺbku 1
        } elseif (is_array($h) && ($h['zdroj'] ?? '') === 'sprava') $f = self::hlavicka_z_nahravky($h);
        return $f ? Sablona::sablona('hlavicka-foto', self::hlavicka_foto_vm($f, $cesta)) : '';
    }

    // ---------- vrch hlavných stránok (oblasť hlava-stranky; texty.stranky[stránka].hlava, šablóna hlava-stranky.html) ----------
    /** Veta pod nadpisom, ktorú stránka skladá z iných údajov (hlava.lede = 'auto'): to isté, čo dávala oblasť, ktorú vrch
     *  stránky prevzal (sluzby-lede, zlava-lede, novinky-lede, letak-lede). Iná stránka null. */
    public static function hlava_auto(array $D, string $cesta): ?string
    {
        switch ($cesta) {
            case 'sluzby.html': return self::txt((string)($D['texty']['sluzby_uvod'] ?? ''));
            case 'akcie/index.html': return self::zlava($D);
            case 'novinky/index.html': return self::novinky_lede($D, false);
            case 'letak.html': return self::txt('Cenník akcií z ' . self::cennik_aktualny($D)['datum'] . ' a staršie akciové letáky na stiahnutie.');
        }
        return null;
    }

    /** Vrch stránky z údajov: {nad, h1, lede (text, null = bez vety, 'auto'), foto (pripravená, nahratá alebo null)}, alebo
     *  null (stránka ho v údajoch ešte nemá: pred prípravou vlny 5). */
    public static function hlava(array $D, string $cesta): ?array
    {
        $s = $D['texty']['stranky'][$cesta] ?? null;
        return is_array($s) && is_array($s['hlava'] ?? null) ? $s['hlava'] : null;
    }

    public static function hlava_stranky_vm(array $D, string $cesta): array
    {
        $h = self::hlava($D, $cesta);
        $o = $D['k']['omrvinky'][$cesta] ?? null;
        if ($h === null || !is_array($o) || !$o) throw new ChybajuUdaje('vrch stránky ' . $cesta);
        $l = $h['lede'] ?? null;
        $lede = $l === 'auto' ? (string)self::hlava_auto($D, $cesta) : (is_string($l) ? self::txt($l) : '');
        $o = array_values($o);
        return ['nad' => self::txt((string)($h['nad'] ?? '')), 'h1' => self::txt((string)($h['h1'] ?? '')), 'lede' => $lede, 'foto' => self::hlavicka_foto($D, $h['foto'] ?? null, $cesta),
                'omrvinky' => array_map(fn($x) => ['href' => self::rel($cesta, (string)$x[0]), 'text' => (string)$x[1]], array_slice($o, 0, -1)), 'posledna' => (string)$o[count($o) - 1][1]];
    }

    // ---------- obrázok nahratý v správe na pevnom mieste stránky (šablóna obrazok.html) ----------
    /** Obrázok v tvare Subory::fotkaUcel (aj vymenená položka albumu): $pre ide pred každú cestu (relatívna cesta stránky,
     *  na stránke 404 '/'), $sizes rám na stránke. $o: lupa (odkaz na veľký obrázok), a_trieda, trieda (<picture>), alt
     *  (true: opis z popisu, inak prázdny – obrázok vedľa textu, ktorý hovorí to isté), pos (miesto, ktoré musí byť vidieť),
     *  vyrez (meno výrezu, napr. mini, namiesto celej fotky). Šírky väčšie než obrázok (súbor na zväčšenie) do srcset nejdú. */
    public static function obrazok_vm(array $f, string $pre, string $sizes, array $o = []): array
    {
        $v = isset($o['vyrez']) && is_array($f['vyrezy'][$o['vyrez']] ?? null) ? $f['vyrezy'][$o['vyrez']] : null;
        $src = (string)($v ? $v['src'] : $f['src']); $w = (int)($v ? $v['w'] : $f['w']); $h = (int)($v ? $v['h'] : $f['h']);
        $sir = $v ? (is_array($v['sirky'] ?? null) ? $v['sirky'] : []) : array_values(array_filter(is_array($f['webp'] ?? null) ? $f['webp'] : [], fn($x) => $x[0] <= $w));
        if (!$sir) $sir = [[$w, $src]];
        $av = $v ? (is_array($v['avif'] ?? null) ? $v['avif'] : []) : array_values(array_filter(is_array($f['avif'] ?? null) ? $f['avif'] : [], fn($x) => $x[0] <= $w));
        $ss = fn(array $l) => implode(', ', array_map(fn($x) => $pre . $x[1] . ' ' . $x[0] . 'w', $l));
        $pos = (string)($f['pos'] ?? '');
        $popis = self::txt((string)($f['popis'] ?? ''));
        return ['lupa' => !empty($o['lupa']), 'a_trieda' => (string)($o['a_trieda'] ?? ''), 'trieda' => (string)($o['trieda'] ?? ''), 'velka' => $pre . (string)($f['velka'] ?? $f['src']), 'popis' => $popis,
                'avif' => $ss($av), 'sizes' => $sizes, 'src' => $pre . $src, 'webp' => $ss($sir), 'w' => $w, 'h' => $h, 'alt' => !empty($o['alt']) ? $popis : '',
                'pos' => !empty($o['pos']) && !$v && preg_match('/\A\d{1,3}% \d{1,3}%\z/', $pos) ? $pos : null];
    }

    /** Položka albumu galérie podľa id (grafiky na stránkach: vizitka, tabuľa a karta v albume grafika, Zavolajte nám,
     *  Napíšte nám a hodiny v albume na-webe), alebo null. */
    public static function polozka(array $D, string $album, string $id): ?array
    {
        foreach ($D['galeria']['albumy'] ?? [] as $a) if (($a['id'] ?? null) === $album) {
            foreach ($a['fotky'] ?? [] as $f) if (($f['id'] ?? null) === $id) return $f;
            return null;
        }
        return null;
    }

    /** Obrázok, ktorý majiteľ nahral namiesto grafiky s údajom (Vymeniť v Galérii; položka so zdroj: sprava): HTML zo
     *  šablóny obrazok, '' keď je skrytý, null keď nie je vymenený (vtedy dnešné bajty a podmienka údajov plati_pri). */
    public static function grafika_html(array $D, string $album, string $id, string $pre, string $sizes, array $o = []): ?string
    {
        $f = self::polozka($D, $album, $id);
        if (!$f || ($f['zdroj'] ?? '') !== 'sprava' || empty($f['webp']) || empty($f['src']) || empty($f['w']) || empty($f['h'])) return null;
        if (!($f['viditelna'] ?? true)) return '';
        return Sablona::sablona('obrazok', self::obrazok_vm($f, $pre, $sizes, $o));
    }

    // ---------- fotky na stránkach (šablóna foto-miesto.html; texty.foto_stranok, obrázok vo Vlastnej doprave) ----------
    /** Miesto fotky => [sizes, lupa] pre fotku nahratú v správe (pôvodná má svoje atribúty v údajoch). */
    const FOTO_MIESTA = ['kontakt-dvor' => ['(max-width:700px) calc(100vw - 36px), (max-width:900px) 600px, 1200px', false],
                         'onas-foto' => ['(max-width:760px) calc(100vw - 36px), 380px', true],
                         'onas-tabula' => ['(max-width:760px) calc(100vw - 36px), 380px', true],
                         'doprava-foto' => ['(max-width:488px) calc(100vw - 36px), 452px', false],
                         'sluzby-doprava' => ['(max-width:488px) calc(100vw - 36px), 452px', false]];

    /** srcset s cestami pre stránku $cesta (cesty v údajoch sú od koreňa webu). */
    private static function srcsetRel(string $s, string $cesta): string
    {
        return implode(', ', array_map(function ($x) use ($cesta) {
            $x = trim($x); $i = strrpos($x, ' ');
            return $i === false ? self::rel($cesta, $x) : self::rel($cesta, substr($x, 0, $i)) . substr($x, $i);
        }, explode(',', $s)));
    }

    /** Fotka na pevnom mieste stránky: pôvodná (zdroj web: atribúty dnešného obrázka, dnešné bajty) alebo nahratá v správe. */
    public static function foto_miesto_vm($f, string $cesta, string $miesto): array
    {
        if (!is_array($f)) throw new ChybajuUdaje('fotka ' . $miesto);
        if (($f['zdroj'] ?? '') === 'web') {
            $img = [];
            foreach ($f['img'] ?? [] as $a) $img[] = ['n' => (string)$a[0], 'v' => $a[0] === 'src' ? self::rel($cesta, (string)$a[1]) : ($a[0] === 'srcset' ? self::srcsetRel((string)$a[1], $cesta) : (string)$a[1])];
            $o = is_array($f['odkaz'] ?? null) ? $f['odkaz'] : null; $av = is_array($f['avif'] ?? null) ? $f['avif'] : null;
            return ['web' => ['odkaz' => $o ? ['href' => self::rel($cesta, (string)$o['href']), 'cap' => (string)$o['cap']] : null,
                              'avif' => $av ? ['srcset' => self::srcsetRel((string)$av['srcset'], $cesta), 'sizes' => (string)$av['sizes']] : null, 'img' => $img], 'nahrata' => ''];
        }
        if (($f['zdroj'] ?? '') !== 'sprava' || empty($f['src']) || empty($f['w']) || empty($f['h'])) throw new ChybajuUdaje('fotka ' . $miesto);
        [$sizes, $lupa] = self::FOTO_MIESTA[$miesto] ?? ['100vw', false];
        return ['web' => null, 'nahrata' => Sablona::sablona('obrazok', self::obrazok_vm($f, self::rel($cesta, ''), $sizes, ['lupa' => $lupa, 'alt' => true, 'pos' => true]))];
    }

    public static function foto_stranky(array $D, string $miesto): ?array
    {
        $f = $D['texty']['foto_stranok'][$miesto] ?? null;
        return is_array($f) ? $f : null;
    }

    // ---------- služby na úvode a Vlastná doprava na Službách ----------
    /** Karty služieb na úvode (texty.uvod_sluzby): úvod je písaný ručne bez typografie (3,5 t), preto text ide na web, ako
     *  je (len escapovaný); {telefon} je odkaz na mobil. */
    public static function uvod_sluzby_vm(array $D): array
    {
        $z = $D['texty']['uvod_sluzby'] ?? null;
        if (!is_array($z)) throw new ChybajuUdaje('služby na úvode');
        $f = $D['firma']; $p = [];
        foreach (array_values($z) as $i => $x)
            $p[] = ['prva' => $i === 0, 'n' => sprintf('%02d', $i + 1), 'nazov' => (string)($x[0] ?? ''),
                    'popis' => str_replace('{telefon}', '<a href="tel:' . $f['mobil_tel'] . '">' . $f['mobil'] . '</a>', Pomocne::e((string)($x[1] ?? '')))];
        return ['polozky' => $p];
    }

    /** Vlastná doprava na Službách (texty.sluzby_doprava): nadpis, odkaz na Dopravu, veta ([Doprava] a [Časté otázky] sú
     *  odkazy) a obrázok (pôvodný alebo nahratý). */
    public static function sluzby_doprava_vm(array $D, string $cesta): array
    {
        $s = $D['texty']['sluzby_doprava'] ?? null;
        if (!is_array($s)) throw new ChybajuUdaje('vlastná doprava');
        $d = self::rel($cesta, 'doprava.html');
        $t = str_replace(['[Doprava]', '[Časté otázky]'], ['<a href="' . $d . '">Doprava</a>', '<a href="' . self::rel($cesta, 'caste-otazky.html') . '">Časté otázky</a>'], Pomocne::e(self::txt((string)($s['text'] ?? ''))));
        return ['nadpis' => self::txt((string)($s['nadpis'] ?? '')), 'odkaz' => self::txt((string)($s['odkaz'] ?? '')), 'doprava_href' => $d, 'text' => $t,
                'obr' => Sablona::sablona('foto-miesto', self::foto_miesto_vm($s['obr'] ?? null, $cesta, 'sluzby-doprava'))];
    }

    // ---------- ďalšie albumy na stránke Galéria (oblasť galeria-albumy: staré albumy výstav a nové albumy) ----------
    /** Albumy, ktoré majú svoje miesto (oblasť alebo stránku): fotky predajne, letáky, grafika a obrázky na stránkach. */
    const ALBUMY_PEVNE = ['predajna', 'letaky', 'grafika', 'na-webe'];

    public static function galeria_albumy_vm(array $D, string $cesta): array
    {
        if (empty($D['galeria']['dalsie_albumy'])) throw new ChybajuUdaje('ďalšie albumy galérie');
        $von = [];
        foreach ($D['galeria']['albumy'] as $a) {
            if (in_array($a['id'], self::ALBUMY_PEVNE, true) || ($a['verejny'] ?? true) === false) continue;
            $fotky = [];
            foreach ($a['fotky'] as $f) {
                if (!self::fotka_na_webe($D, $f)) continue;
                if (($f['zdroj'] ?? '') === 'stary-web')
                    $fotky[] = ['stara' => true, 'velka' => self::rel($cesta, $f['velka']), 'src' => self::rel($cesta, $f['src']), 'w' => $f['w'], 'h' => $f['h'], 'popis' => (string)($f['popis'] ?? ''), 'cap' => (string)($f['cap'] ?? $a['nadpis'])];
                else $fotky[] = ['stara' => false] + self::fotka_vm($f, $cesta);
            }
            if (!$fotky) continue;
            $n = count($fotky);
            $von[] = ['nadpis' => self::txt($a['nadpis']), 'pocet' => self::fotografie($n), 'r' => intdiv($n + 3, 4), 'rt' => intdiv($n + 1, 2), 'fotky' => $fotky];
        }
        return ['albumy' => $von];
    }

    public static function ostatne(array $D, string $cesta): array
    {
        $von = [];
        foreach (self::viditelne($D) as $a)
            if ($a['stranka'] && $a['stranka'] !== $cesta) $von[] = ['href' => self::rel($cesta, $a['stranka']), 'stitok' => self::txt($a['stitok']), 'nazov' => self::txt($a['nazov'])];
        return $von;
    }

    public static function v_akcii_vm(array $D, string $cesta): array
    {
        $ak = array_values(array_filter(self::viditelne($D), fn($a) => $a['stranka'] && in_array($cesta, $a['katalog'], true)));
        if (!$ak) return ['blok' => null];
        usort($ak, fn($x, $y) => ($x['katalog_poradie'] ?? 0) <=> ($y['katalog_poradie'] ?? 0));
        return ['blok' => ['nadpis' => substr_count($cesta, '/') == 1 ? 'V akcii z tejto kategórie' : 'Táto značka je v akcii',
                           'polozky' => array_map(fn($a) => ['href' => self::rel($cesta, $a['stranka']), 'stitok' => self::txt($a['stitok']), 'nazov' => self::txt($a['nazov'])], $ak)]];
    }

    public static function breadcrumb_ld(array $D, string $cesta, array $polozky): string
    {
        $k = $D['k']; $it = [];
        foreach ($polozky as $i => [$p, $t])
            $it[] = ['@type' => 'ListItem', 'position' => $i + 1,
                     'name' => Typografia::typografia(html_entity_decode(preg_replace('/<[^>]+>/u', '', Typografia::opravy($t, false)), ENT_QUOTES | ENT_HTML5, 'UTF-8'), false),
                     'item' => $k['domena'] . ($p === 'index.html' ? '' : $p)];
        return Typografia::opravy(Pomocne::jsonPy(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $it]), false);
    }

    // ---------- SEO ----------
    /** Texty pre Google stránky z data/texty.json (stranky: titulok, popis; pri úvode aj pripona: false), alebo null. */
    public static function stranka_google(array $D, string $cesta): ?array
    {
        $s = $D['texty']['stranky'][$cesta] ?? null;
        return is_array($s) && is_string($s['titulok'] ?? null) ? $s : null;
    }

    public static function seo(array $D, string $cesta): array
    {
        $st = self::stranka_google($D, $cesta);
        if ($cesta === 'kontakt.html') return [$st['titulok'] ?? $D['k']['stranky']['kontakt.html'], self::kontakt_popis($D)];
        if ($cesta === 'akcie/index.html') return [$st['titulok'] ?? $D['k']['stranky']['akcie/index.html'], str_replace('{datum}', self::cennik_aktualny($D)['datum'], $D['cennik']['akcie_popis'])];
        if ($cesta === 'letak.html') return [$st['titulok'] ?? $D['k']['stranky']['letak.html'], str_replace('{datum}', self::cennik_aktualny($D)['datum'], $D['cennik']['letak_popis'])];
        $a = str_starts_with($cesta, 'akcie/') ? self::akcia($D, $cesta) : (str_starts_with($cesta, 'novinky/') ? self::novinka($D, $cesta) : null);
        if ($a) return [$a['seo']['titulok'], $a['seo']['popis']];
        if ($st && is_string($st['popis'] ?? null)) return [$st['titulok'], $st['popis']];
        throw new RuntimeException('texty pre Google chýbajú: ' . $cesta);
    }

    public static function kontakt_popis(array $D): string
    {
        $d = str_replace('{hodiny_veta}', self::hodiny_veta($D), $D['firma']['kontakt_popis']);
        if (mb_strlen(self::txt($d)) > 155 && !empty($D['firma']['kontakt_popis_kratky'])) $d = str_replace('{hodiny_veta}', self::hodiny_veta($D), $D['firma']['kontakt_popis_kratky']);
        return $d;
    }

    public static function meta_vm(array $D, string $cesta): array
    {
        [$t, $d] = self::seo($D, $cesta);
        $a = str_starts_with($cesta, 'akcie/') ? self::akcia($D, $cesta) : (str_starts_with($cesta, 'novinky/') ? self::novinka($D, $cesta) : null);
        $st = self::stranka_google($D, $cesta);
        $pr = $st && ($st['pripona'] ?? true) === false ? '' : $D['k']['pripona'];
        // stránka 404 má riadok noindex za titulkom (build_404), akcia a novinka pred ním
        return ['titulok' => Typografia::opravy($t . $pr, false), 'titulok_og' => self::txt($t . $pr), 'popis' => self::txt($d),
                'farba' => $D['k']['farba'], 'noindex' => (bool)($a && !$a['viditelna']) || self::kat_je_skryta($D, $cesta), 'noindex_po' => $cesta === '404.html'];
    }

    // ---------- časté otázky ----------
    public static function caste_odpovede(array $D): array
    {
        $von = [];
        $dat = self::cennik_aktualny($D)['datum'];
        $z = self::zlavy($D);
        foreach ($D['caste']['otazky'] as $o) {
            $a = str_replace(['{hodiny_veta}', '{Hodiny_veta}', '{cennik_datum}', '{telefon}'], [self::hodiny_veta($D), self::hodiny_veta($D, true), $dat, $D['firma']['mobil']], $o['odpoved']);
            if ($z) $a = str_replace(['{zlava_hotovost}', '{zlava_karta}'], [$z['hotovost'] . ' %', $z['karta'] . ' %'], $a);
            $v = $o['vazba'] ?? null;
            if ($v) {
                $ak = null;
                foreach ($D['akcie']['akcie'] as $x) if ($x['id'] === $v['akcia']) { $ak = $x; break; }
                $ceny = [];
                foreach ($ak ? $ak['ceny'] : [] as $t) foreach ($t['riadky'] as $r) $ceny[] = $r[1];
                $platne = $ak && $ak['viditelna'] && ((($ak['cennik'] ?? null) === $D['cennik']['aktualny']) || !empty($ak['ceny_zadane'])) && empty($ak['skryt_ceny']);
                $chyba = false;
                foreach ($v['ceny'] as $c) if (!in_array($c, $ceny, true)) $chyba = true;
                if (!$platne || $chyba) $a = $v['nahrada'];
            }
            $von[] = [$o['id'], $o['tema'], $o['otazka'], $a];
        }
        return $von;
    }

    public static function odkazy_v_odpovedi(array $D, string $t): string
    {
        $f = $D['firma'];
        $t = Pomocne::e($t);
        $t = str_replace($f['mobil'], '<a href="tel:' . $f['mobil_tel'] . '">' . $f['mobil'] . '</a>', $t);
        $t = str_replace($f['pevna'], '<a href="tel:' . $f['pevna_tel'] . '">' . $f['pevna'] . '</a>', $t);
        return str_replace($f['email'], '<a href="mailto:' . $f['email'] . '">' . $f['email'] . '</a>', $t);
    }

    public static function faq_vm(array $D): array
    {
        $qa = self::caste_odpovede($D); $bloky = [];
        foreach ($D['caste']['temy'] as [$tema, $nadpis]) {
            if (!$nadpis) continue;
            $temy = $tema === 'kontakt' ? [$tema, 'hodiny'] : [$tema];
            $pol = [];
            foreach ($qa as [$i, $t, $q, $a]) if (in_array($t, $temy, true)) $pol[] = ['id' => $i, 'otazka' => self::txt($q), 'odpoved' => self::odkazy_v_odpovedi($D, self::txt($a))];
            if ($pol) $bloky[] = ['nadpis' => self::txt($nadpis), 'polozky' => $pol];
        }
        return ['bloky' => $bloky];
    }

    public static function faq_ld(array $D): string
    {
        $me = [];
        foreach (self::caste_odpovede($D) as [$i, $t, $q, $a]) $me[] = ['@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a]];
        return Typografia::opravy(Pomocne::jsonPy(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $me]), false);
    }

    // ---------- novinky ----------
    const NOVINKA_SKONCILA = 'Táto novinka už nie je v ponuke. Aktuálne novinky nájdete na stránke Novinky.';

    public static function novinka(array $D, string $cesta): ?array
    {
        foreach ($D['novinky']['novinky'] as $n) if ($n['stranka'] === $cesta) return $n;
        return null;
    }

    public static function novinky_viditelne(array $D): array
    {
        return array_values(array_filter($D['novinky']['novinky'], fn($n) => $n['viditelna']));
    }

    public static function karta_novinky(array $n, string $cesta, bool $uvod = false): array
    {
        $k = $n['karta'];
        // karta s cenou „Najnižšia cena z cenníka“ (auto): cena z prvého cenníka v obsahu novinky, inak uložená cena
        $suma = $k['druh'] === 'cena' ? (!empty($k['auto']) ? (self::karta_auto($n) ?? $k['cena']) : $k['cena']) : null;
        return ['href' => self::rel($cesta, $n['stranka']), 'nazov' => self::txt($n['nazov']), 'popis' => self::txt(($uvod ? ($n['popis_uvod'] ?? null) : null) ?: $n['popis']),
                'foto' => $k['druh'] === 'foto' ? ['src' => self::rel($cesta, $k['src']), 'w' => $k['w'], 'h' => $k['h'], 'srcset' => self::nahlad_srcset($k, $cesta)] : null,
                'dlazdica' => $k['druh'] === 'cena' ? ['nad' => self::txt($k['nad']), 'suma' => self::txt($suma), 'pod' => self::txt($k['pod'])] : null,
                'prazdna' => $k['druh'] === 'prazdna'];
    }

    /** Najnižšia cena z prvého cenníka v blokoch novinky („od 8,95 €“), alebo null (bez cenníka, bez riadka s cenou
     *  v eurách). Riadok sa vyberá podľa čísla na začiatku ceny (bez „od “); vypíše sa jeho vlastný text, nič sa
     *  neprepočítava. Riadok bez znaku € („na dopyt“, zľava „5 %“) sa nepočíta. */
    public static function karta_auto(array $n): ?string
    {
        foreach ($n['bloky'] ?? [] as $b) {
            if (($b['typ'] ?? '') !== 'cennik') continue;
            $naj = null; $text = null;
            foreach ($b['polozky'] ?? [] as $r) {
                $c = preg_replace('/^od[ \x{a0}]+/u', '', (string)($r['cena'] ?? ''));
                if (!str_contains($c, '€') || !preg_match('/^([0-9]{1,3}(?:[ \x{a0}][0-9]{3})+|[0-9]+)(?:,([0-9]+))?/u', $c, $m)) continue;
                $v = (float)(str_replace([' ', "\u{a0}"], '', $m[1]) . '.' . (($m[2] ?? '') !== '' ? $m[2] : '0'));
                if ($naj === null || $v < $naj) { $naj = $v; $text = $c; }
            }
            return $text === null ? null : 'od ' . $text;
        }
        return null;
    }

    // ---------- obsah novinky z blokov (Bloky.php; šablóny blok-*.html; to isté ako nastroje/vykreslenie.py) ----------
    const BLOKY = ['nadpis', 'text', 'zoznam', 'cennik', 'fotky', 'pdf', 'tabulka', 'vyrobky'];

    /** Konečný text bloku pre HTML: escapovaný, **…** → <strong>…</strong>. Typografia sa robí pri uložení, nie tu. */
    public static function tucne(string $t): string
    {
        $t = Pomocne::e($t);
        // hviezdička, ktorá má ostať hviezdičkou, je v údajoch ako \* (Bloky::hviezdicky): schová sa, kým sa hľadá tučné písmo
        if (!str_contains($t, '\\*')) return preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $t);
        return str_replace("\x01", '*', preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', str_replace('\\*', "\x01", $t)));
    }

    /** Obrázok vo výrobku: pôvodný (tri obaly podľa lupa) alebo nahratý v správe (odkaz na veľkú fotku). */
    public static function blok_obrazok_vm(array $f, string $poz, string $cesta): array
    {
        if (($f['zdroj'] ?? '') === 'sprava')
            return ['lupa_a' => true, 'lupa_cap' => false, 'lupa_span' => false, 'href' => self::rel($cesta, $f['velka']), 'poz' => $poz, 'cap' => '',
                    'src' => self::rel($cesta, $f['src']), 'alt' => $f['popis'] ?? '', 'w' => $f['w'], 'h' => $f['h'], 'q' => ''];
        $l = $f['lupa'] ?? 'span';
        return ['lupa_a' => $l === 'a', 'lupa_cap' => $l === 'cap', 'lupa_span' => $l !== 'a' && $l !== 'cap', 'href' => self::rel($cesta, $f['src']), 'poz' => $poz,
                'cap' => $f['cap'] ?? '', 'src' => self::rel($cesta, $f['src']), 'alt' => $f['alt'] ?? '', 'w' => $f['w'], 'h' => $f['h'], 'q' => !empty($f['uvodzovky']) ? '"' : ''];
    }

    /** Fotka s popisom: pôvodná (figure s obalom obrázka) alebo nahratá v správe (ako fotky v novinka-doplnok). */
    public static function blok_figura_vm(array $f, string $cesta): array
    {
        $vm = ['nahrata' => false, 'velka' => null, 'src' => null, 'srcset' => null, 'avif' => null, 'w' => null, 'h' => null, 'popis' => null, 'siroka' => false, 'obr' => '', 'popisok' => null];
        if (($f['zdroj'] ?? '') === 'sprava') {
            $ss = fn($l) => implode(', ', array_map(fn($x) => self::rel($cesta, $x[1]) . ' ' . $x[0] . 'w', $l ?? []));
            return array_merge($vm, ['nahrata' => true, 'velka' => self::rel($cesta, $f['velka']), 'src' => self::rel($cesta, $f['src']), 'srcset' => $ss($f['webp'] ?? []),
                                     'avif' => $ss($f['avif'] ?? []), 'w' => $f['w'], 'h' => $f['h'], 'popis' => $f['popis'] ?? '']);
        }
        return array_merge($vm, ['siroka' => !empty($f['siroka']), 'obr' => Sablona::sablona('blok-obrazok', self::blok_obrazok_vm($f, '', $cesta)),
                                 'popisok' => ($f['popis'] ?? null) !== null ? ['t' => self::tucne($f['popis'])] : null]);
    }

    public static function blok_pdf_vm(array $odkazy, string $cesta): array
    {
        return array_map(fn($p) => ['href' => self::rel($cesta, $p['subor']), 'typ' => $p['typ'] ?? null, 'text' => self::tucne($p['text'] ?? '')], array_values($odkazy));
    }

    public static function vyrobok_vm(array $it, string $cesta): array
    {
        $d = $it['druh'] ?? 'karta'; $f = array_values($it['fotky'] ?? []); $karta = $d !== 'clanok' && $d !== 'ikona';
        $telo = Sablona::sablona('blok-vyrobok-telo', ['texty' => array_map(fn($x) => ['t' => self::tucne($x['t'] ?? ''), 'stitok' => !empty($x['stitok'])], $it['texty'] ?? []),
            'ma_zoznam' => !empty($it['zoznam']), 'zoznam' => array_map(fn($x) => ['t' => self::tucne($x)], $it['zoznam'] ?? []),
            'ma_parametre' => !empty($it['parametre']), 'parametre' => array_map(fn($x) => ['k' => self::tucne($x[0]), 'v' => $x[1] !== '' ? self::tucne($x[1]) : ''], $it['parametre'] ?? []),
            'ma_pdf' => !empty($it['pdf']), 'pdf' => self::blok_pdf_vm($it['pdf'] ?? [], $cesta)]);
        $obr = fn($x, $poz) => Sablona::sablona('blok-obrazok', self::blok_obrazok_vm($x, $poz, $cesta));
        return ['clanok' => $d === 'clanok', 'ikona' => $d === 'ikona', 'karta' => $karta,
                'nazov' => ($it['nazov'] ?? null) !== null ? ['t' => self::tucne($it['nazov']), 'h2' => ($it['nadpis'] ?? 'h3') === 'h2'] : null,
                'telo' => $telo, 'viac' => count($f) > 1, 'krok' => ($it['nazov'] ?? null) === null,
                'figs' => $d === 'clanok' ? implode('', array_map(fn($x) => Sablona::sablona('blok-figura', self::blok_figura_vm($x, $cesta)), $f)) : '',
                'obrazky' => $d === 'ikona' ? implode('', array_map(fn($x) => $obr($x, ''), $f)) : '',
                'hlavna' => $karta && $f ? $obr($f[0], 'main') : '',
                'nahlady' => $karta ? implode('', array_map(fn($x) => $obr($x, 'th'), array_slice($f, 1))) : ''];
    }

    public static function blok_vm(array $b, string $cesta): array
    {
        switch ($b['typ'] ?? '') {
            case 'nadpis':
                $v = (int)($b['velkost'] ?? 1);
                return ['v1' => $v === 1, 'v2' => $v === 2, 'v3' => $v === 3, 'text' => self::tucne($b['text'] ?? ''),
                        'podnadpis' => $v === 1 && ($b['podnadpis'] ?? null) !== null ? ['t' => self::tucne($b['podnadpis'])] : null];
            case 'text':
                $o = array_values($b['odseky'] ?? []);
                return ['p' => ($b['obal'] ?? 'div') === 'p' && count($o) === 1, 'prvy' => $o ? self::tucne($o[0]) : '', 'odseky' => array_map(fn($x) => ['t' => self::tucne($x)], $o)];
            case 'zoznam':
                return ['polozky' => array_map(fn($x) => ['t' => self::tucne($x)], $b['polozky'] ?? [])];
            case 'cennik':
                $hlava = ($b['nadpis'] ?? null) !== null ? Sablona::sablona('blok-nadpis', self::blok_vm(['typ' => 'nadpis', 'velkost' => 1, 'text' => $b['nadpis'], 'podnadpis' => $b['podnadpis'] ?? null], $cesta)) : '';
                return ['hlava' => $hlava, 'polozky' => array_map(fn($r) => ['nazov' => self::tucne($r['nazov'] ?? ''), 'pozn' => self::tucne($r['pozn'] ?? ''), 'cena' => self::tucne($r['cena'] ?? '')], $b['polozky'] ?? []),
                        'poznamka' => ($b['poznamka'] ?? '') !== '' ? ['t' => self::tucne($b['poznamka'])] : null];
            case 'fotky':
                $f = array_values($b['fotky'] ?? []);
                return ['n' => min(count($f), 4), 'fotky' => array_map(fn($x) => ['html' => Sablona::sablona('blok-figura', self::blok_figura_vm($x, $cesta))], $f)];
            case 'pdf':
                return ['odkazy' => self::blok_pdf_vm($b['odkazy'] ?? [], $cesta)];
            case 'tabulka':
                return ['riadky' => array_map(fn($r) => ['bunky' => array_map(fn($c) => ['tag' => !empty($c['h']) ? 'th' : 'td', 'cs' => !empty($c['cs']) ? (int)$c['cs'] : null,
                        'rs' => !empty($c['rs']) ? (int)$c['rs'] : null, 't' => self::tucne($c['t'] ?? '')], $r)], $b['riadky'] ?? [])];
            case 'vyrobky':
                return ['styl' => $b['styl'] ?? 'prods', 'polozky' => array_map(fn($it) => ['html' => self::znacka('v', $it) . (($it['druh'] ?? '') === 'dlazdica'
                    ? Sablona::sablona('blok-vyrobok-dlazdica', self::dlazdica_vm($it, $cesta)) : Sablona::sablona('blok-vyrobok', self::vyrobok_vm($it, $cesta)))], $b['polozky'] ?? [])];
            case 'znacky': return self::znacky_vm($b, $cesta);
            case 'loga': return ['fotky' => array_map(fn($f) => ['html' => Sablona::sablona('blok-obrazok', self::logo_vm($f, $cesta))], array_values($b['fotky'] ?? []))];
        }
        return [];
    }

    /** Značka bloku (b) alebo výrobku (v) pre obrazovku Upraviť stránku; bez $znackyBlokov a bez platného id prázdna. */
    private static function znacka(string $druh, array $x): string
    {
        return self::$znackyBlokov && is_string($x['id'] ?? null) && preg_match('/\A[a-z0-9]{1,12}\z/', $x['id']) ? '<!--' . $druh . ':' . $x['id'] . '-->' : '';
    }

    /** Bloky spojené znakom nového riadka ($spoj; stránky katalógu, ktoré mali bloky tesne za sebou, majú ''); medzera
     *  (a neznámy typ) je prázdny riadok. */
    public static function bloky_html(array $bloky, string $cesta, string $spoj = "\n"): string
    {
        return implode($spoj, array_map(fn($b) => in_array($b['typ'] ?? '', array_merge(self::BLOKY, self::BLOKY_KATALOG), true) ? self::znacka('b', $b) . Sablona::sablona('blok-' . $b['typ'], self::blok_vm($b, $cesta)) : '', array_values($bloky)));
    }

    /** Obsah stránky novinky (oblasť novinka-obsah): bloky v <div class="content">; bez blokov alebo pri skrytej novinke
     *  prázdne – hlavička vtedy hovorí, že novinka už nie je v ponuke, a staré ceny zmiznú. $ajSkryta: obsah aj skrytej
     *  novinky (príprava starých stránok overuje rozbor proti pôvodnému obsahu). */
    public static function novinka_obsah_vm(array $D, string $cesta, bool $ajSkryta = false): array
    {
        $n = self::novinka($D, $cesta);
        if (!$n || empty($n['bloky']) || (!$n['viditelna'] && !$ajSkryta)) return ['obsah' => ''];
        return ['obsah' => self::bloky_html($n['bloky'], $cesta)];
    }

    public static function novinky_kat_vm(array $D, string $cesta): array
    {
        $nov = [];
        foreach ($D['novinky']['kategorie'][$cesta] ?? [] as $i) foreach (self::novinky_viditelne($D) as $n) if ($n['id'] === $i) $nov[] = $n;
        if (!$nov) return ['blok' => null];
        return ['blok' => ['polozky' => array_map(fn($n) => ['href' => self::rel($cesta, $n['stranka']), 'nadpis' => self::txt($n['seo']['h1']), 'popis' => self::txt($n['popis'])], $nov)]];
    }

    public static function fotka_vm(array $f, string $cesta): array
    {
        $ss = fn($l) => implode(', ', array_map(fn($x) => self::rel($cesta, $x[1]) . ' ' . $x[0] . 'w', $l ?? []));
        return ['velka' => self::rel($cesta, $f['velka']), 'popis' => self::txt($f['popis'] ?? ''), 'src' => self::rel($cesta, $f['src']), 'w' => $f['w'], 'h' => $f['h'],
                'pos' => $f['pos'] ?? '', 'webp' => $ss($f['webp']), 'srcset' => $ss($f['webp']), 'avif' => $ss($f['avif'] ?? [])];
    }

    public static function novinka_doplnok_vm(array $D, string $cesta): array
    {
        $n = self::novinka($D, $cesta);
        $fotky = [];
        foreach ($n['fotky'] ?? [] as $f) if ($f['viditelna'] ?? true) $fotky[] = self::fotka_vm($f, $cesta);
        return ['text' => !empty($n['odseky']) ? ['odseky' => array_map(fn($x) => ['t' => self::txt($x)], $n['odseky'])] : null,
                'galeria' => $fotky ? ['trieda' => count($fotky) > 1 ? 'n2' : 'n1', 'fotky' => $fotky] : null,
                'pdf_blok' => !empty($n['pdf']) ? ['pdf' => array_map(fn($p) => ['href' => self::rel($cesta, $p['subor']), 'text' => self::txt($p['text'])], $n['pdf'])] : null];
    }

    public static function fotografie(int $n): string
    {
        return $n == 1 ? "$n fotografia" : (($n >= 2 && $n <= 4) ? "$n fotografie" : "$n fotografií");
    }

    public static function obrazky(int $n): string
    {
        return $n == 1 ? "$n obrázok" : (($n >= 2 && $n <= 4) ? "$n obrázky" : "$n obrázkov");
    }

    /** Položka albumu je na webe, keď je viditeľná a údaje, ktoré má v obrázku (plati_pri), platia. */
    public static function fotka_na_webe(array $D, array $f): bool
    {
        return (bool)($f['viditelna'] ?? true) && self::udaje_platia($D, $f['plati_pri'] ?? []);
    }

    private static function fotkyAlbumu(array $D, string $album, string $cesta): array
    {
        foreach ($D['galeria']['albumy'] as $a) if ($a['id'] === $album) {
            $fotky = [];
            foreach ($a['fotky'] as $f) if (self::fotka_na_webe($D, $f)) $fotky[] = self::fotka_vm($f, $cesta);
            return [$a, $fotky];
        }
        throw new RuntimeException('neznámy album ' . $album);
    }

    public static function galeria_vm(array $D, string $album, string $cesta): array
    {
        [$a, $fotky] = self::fotkyAlbumu($D, $album, $cesta);
        return ['nadpis' => self::txt($a['nadpis']), 'pocet' => self::fotografie(count($fotky)), 'fotky' => $fotky];
    }

    /** Albumy Máriových grafík (letaky na stránke Leták, grafika v Galérii); bez položiek na webe sa nevykreslí nič. */
    public static function grafika_vm(array $D, string $album, string $cesta): array
    {
        [$a, $fotky] = self::fotkyAlbumu($D, $album, $cesta);
        if (!$fotky) return ['blok' => null];
        $g = $album === 'grafika';
        return ['blok' => ['nadpis' => self::txt($a['nadpis']), 'album' => $g, 'pocet' => $g ? self::obrazky(count($fotky)) : '',
                           'trieda' => $g ? 'n6 gg' : 'n2 lb4', 'fotky' => $fotky,
                           'sizes' => $g ? '(max-width:700px) 30vw, (max-width:1000px) 23vw, 180px' : '(max-width:700px) 42vw, 400px']];
    }

    // ---------- texty stránok ----------
    public static function odkaz_telefon(array $D, string $t): string
    {
        $f = $D['firma'];
        return str_replace('{telefon}', '<a href="tel:' . $f['mobil_tel'] . '">' . $f['mobil'] . '</a>', Pomocne::e(self::txt($t)));
    }

    // ---------- Kontakt: karty Zavolajte nám a Napíšte nám (obrázok len pri údajoch, ktoré ukazuje) ----------
    public static function cislice(?string $s): string
    {
        return preg_replace('/\D/', '', $s ?? '');
    }

    /** Grafiky s údajom v obrázku sa ukazujú, len kým údaje platia (konštanty grafika_udaje); to isté ako v Pythone. */
    public static function udaje_platia(array $D, array $kluce): bool
    {
        $f = $D['firma']; $o = $D['k']['grafika_udaje'];
        foreach ($kluce as $k) {
            if ($k === 'hodiny') $ok = array_map(fn($x) => [array_values($x['dni']), self::cas($x['od']), self::cas($x['do'])], array_values($f['hodiny'])) === $o['hodiny'];
            elseif ($k === 'mobil' || $k === 'pevna') $ok = self::cislice($f[$k]) === $o[$k];
            elseif ($k === 'email') $ok = mb_strtolower($f['email']) === implode('@', $o['email']);
            elseif ($k === 'ulica' || $k === 'majitel') $ok = mb_strtolower($f[$k]) === mb_strtolower(is_array($o[$k]) ? implode($k === 'ulica' ? ' ' : ' - ', $o[$k]) : $o[$k]);
            elseif ($k === 'psc') $ok = str_contains($f['mesto'], $o['psc']);
            elseif ($k === 'mesto') $ok = str_contains(mb_strtolower($f['mesto']), mb_strtolower($o['mesto']));
            elseif ($k === 'zlava') {
                // veta o zľavách aj zoznam zliav (cennik.zlavy, pás faktov na úvode) musia mať čísla, aké sú na obrázku
                $z = self::zlavy($D);
                $texty = [str_replace("\u{a0}", ' ', self::zlava_surova($D))];
                if ($z) $texty[] = $z['hotovost'] . ' % pri platbe v hotovosti, ' . $z['karta'] . ' % pri platbe platobnou kartou';
                $ok = true;
                foreach ($texty as $t) foreach ($o['zlava'] as $x) if (!preg_match('/(?<![0-9,])' . preg_quote($x, '/') . '/u', $t)) $ok = false;
            } else $ok = false;
            if (!$ok) return false;
        }
        return true;
    }

    public static function kontakt_karty_vm(array $D): array
    {
        $f = $D['firma']; $o = $D['k']['kontakt_obr'];
        $i = strpos($f['email'], '@');
        $meno = $i === false ? $f['email'] : substr($f['email'], 0, $i);
        $domena = $i === false ? '' : substr($f['email'], $i + 1);
        // obrázok s číslom a e-mailom (dnešný, len kým údaje platia), alebo obrázok, ktorý ho v Galérii nahradil (album na-webe)
        $webTel = self::cislice($f['mobil']) === $o['zavolajte']['mobil'] && self::cislice($f['pevna']) === $o['zavolajte']['pevna'];
        $webMail = [$meno, $domena] === $o['napiste']['email'];
        $nt = self::grafika_html($D, 'na-webe', 'zavolajte', '', '(max-width:900px) 132px, 240px');
        $nm = self::grafika_html($D, 'na-webe', 'napiste', '', '(max-width:900px) 132px, 240px');
        return ['mobil' => $f['mobil'], 'mobil_tel' => $f['mobil_tel'], 'pevna' => $f['pevna'], 'pevna_tel' => $f['pevna_tel'], 'email' => $f['email'],
                'email_meno' => $meno, 'email_domena' => $domena, 'obr_tel' => $nt === null && $webTel, 'obr_mail' => $nm === null && $webMail,
                'tel_nahrata' => (string)$nt, 'mail_nahrata' => (string)$nm, 'web_tel' => $webTel, 'web_mail' => $webMail];
    }

    public static function polozky_vm(array $D, array $zoznam): array
    {
        $p = [];
        foreach (array_values($zoznam) as $i => [$t, $d]) $p[] = ['n' => sprintf('%02d', $i + 1), 'nazov' => self::txt($t), 'popis' => self::odkaz_telefon($D, $d)];
        return ['polozky' => $p];
    }

    /** Služby s Máriovými 3D piktogramami (to isté ako nastroje/vykreslenie.py sluzby_polozky_vm). */
    public static function sluzby_polozky_vm(array $D): array
    {
        $vm = self::polozky_vm($D, $D['texty']['sluzby']); $pouzite = [];
        foreach ($vm['polozky'] as &$p) {
            $p['obr'] = null;
            $n = mb_strtolower($p['nazov']);
            foreach (array_values($D['k']['sluzby_obr']) as $i => $o) {
                if (isset($pouzite[$i])) continue;
                $ok = false;
                foreach ($o['kluce'] as $k) if (str_contains($n, $k)) $ok = true;
                if (!$ok) continue;
                $pouzite[$i] = true;
                if (self::udaje_platia($D, $o['plati_pri'])) $p['obr'] = array_intersect_key($o, array_flip(['src', 'webp', 'avif', 'w', 'h', 'mala'])) + ['alt' => self::txt($o['alt'])];
                break;
            }
        }
        unset($p);
        return $vm;
    }

    /** 3D zákaznícka karta (úvod, Služby): len pri zhode adresy, telefónov a e-mailu, inak plochá karta. */
    public static function karta3d(array $D): bool
    {
        return self::udaje_platia($D, $D['k']['grafika_pri']['karta']);
    }

    public static function sluzby_kontakt_vm(array $D): array
    {
        $k = self::kontakt_karty_vm($D);
        $s = '(max-width:640px) calc(50vw - 24px), 160px';
        $nt = (string)self::grafika_html($D, 'na-webe', 'zavolajte', '', $s); $nm = (string)self::grafika_html($D, 'na-webe', 'napiste', '', $s);
        return ['obr' => $k['obr_tel'] || $k['obr_mail'] || $nt !== '' || $nm !== '', 'obr_tel' => $k['obr_tel'], 'obr_mail' => $k['obr_mail'], 'tel_nahrata' => $nt, 'mail_nahrata' => $nm];
    }

    /** Grafiky s údajom v obrázku na stránkach (vizitka v päte, tabuľa na Kontakte, 3D karta na úvode a na Službách,
     *  obrázok hodín): dnešný obrázok s podmienkou údajov, alebo obrázok, ktorý ho v Galérii nahradil. */
    public static function grafika_miesta_vm(array $D, string $oid, string $cesta): array
    {
        switch ($oid) {
            case 'pata-grafika':
                $pre = $cesta === '404.html' ? '/' : self::rel($cesta, '');   // 404 má adresy od koreňa (build_404)
                $n = self::grafika_html($D, 'grafika', 'vizitka', $pre, '(max-width:520px) calc(100vw - 36px), 440px', ['lupa' => true, 'alt' => true]);
                return ['obr' => $n === null && self::udaje_platia($D, $D['k']['grafika_pri']['vizitka']), 'pre' => $pre, 'nahrata' => (string)$n];
            case 'kontakt-tabula':
                $n = self::grafika_html($D, 'grafika', 'tabula-vysoka', '', '112px', ['lupa' => true, 'a_trieda' => 'ktab', 'alt' => true]);
                return ['obr' => $n === null && self::udaje_platia($D, $D['k']['grafika_pri']['tabula']), 'nahrata' => (string)$n];
            case 'uvod-karta':
                return ['karta3d' => self::karta3d($D), 'nahrata' => (string)self::grafika_html($D, 'grafika', 'karta', '', '(max-width:700px) calc(100vw - 36px), 520px', ['trieda' => 'k3d', 'alt' => true])];
            case 'uvod-karta-mini':
                return ['karta3d' => self::karta3d($D), 'nahrata' => (string)self::grafika_html($D, 'grafika', 'karta', '', '(max-width:700px) 84px, 104px', ['trieda' => 'f-kmini', 'vyrez' => 'mini'])];
            case 'sluzby-zlavy':
                return ['zlava' => self::zlava($D), 'karta3d' => self::karta3d($D), 'akcie_href' => self::rel($cesta, 'akcie/index.html'),
                        'nahrata' => (string)self::grafika_html($D, 'grafika', 'karta', '', '(max-width:700px) min(100vw - 72px, 320px), 240px', ['trieda' => 'k3d', 'alt' => true])];
            case 'hodiny-kontakt':
                $n = self::grafika_html($D, 'na-webe', 'hodiny', '', '96px', ['trieda' => 'khod-obr']);
                return ['riadky' => self::hodiny_riadky($D), 'vynimky' => self::vynimky($D), 'obr' => $n === null && self::udaje_platia($D, ['hodiny']), 'nahrata' => (string)$n];
        }
        throw new RuntimeException('neznáma grafika ' . $oid);
    }

    private static function odseky(array $zoznam): array
    {
        return ['odseky' => array_map(fn($x) => ['t' => self::txt($x)], $zoznam)];
    }

    // ---------- doprava pri akciách (doprava.html, oblasť doprava-akcie) ----------
    /** Položka sa na webe ukáže, len kým akcia (akcia, alebo stránka akcie v odkaze) a novinka v odkaze sú viditeľné. */
    public static function doprava_polozka_na_webe(array $D, array $x): bool
    {
        $o = (string)($x['odkaz'] ?? '');
        foreach ($D['akcie']['akcie'] as $a) if ((($x['akcia'] ?? null) !== null && $a['id'] === $x['akcia']) || ($a['stranka'] && $a['stranka'] === $o)) { if (!$a['viditelna']) return false; }
        if (($x['akcia'] ?? null) !== null && !in_array($x['akcia'], array_column($D['akcie']['akcie'], 'id'), true)) return false;
        if (str_starts_with($o, 'akcie/') && $o !== 'akcie/index.html' && !in_array($o, array_column($D['akcie']['akcie'], 'stranka'), true)) return false;
        if (str_starts_with($o, 'novinky/') && $o !== 'novinky/index.html') {
            $n = self::novinka($D, $o);
            if (!$n || !$n['viditelna']) return false;
        }
        return true;
    }

    /** Úvodná veta ďalších akcií: [Akcie] je odkaz na stránku Akcie. */
    public static function doprava_uvod(string $t, string $cesta): string
    {
        return str_replace('[Akcie]', '<a href="' . self::rel($cesta, 'akcie/index.html') . '">Akcie</a>', Pomocne::e($t));
    }

    public static function doprava_akcie_vm(array $D, string $cesta): array
    {
        $da = $D['texty']['doprava_akcie'] ?? null;
        if (!is_array($da)) return ['cennik' => null, 'dalsie' => null];
        // odkaz na skrytú stránku katalógu sa nekreslí (riadok ostane bez odkazu)
        $pol = fn(array $zoz) => array_values(array_map(fn($x) => ['nazov' => $x['nazov'], 'text' => $x['text'], 'href' => ($x['odkaz'] ?? null) && !self::kat_je_skryta($D, (string)$x['odkaz']) ? self::rel($cesta, $x['odkaz']) : null],
                                                       array_filter($zoz, fn($x) => self::doprava_polozka_na_webe($D, $x))));
        $c = $pol($da['cennik'] ?? []); $d = $pol($da['dalsie'] ?? []);
        return ['cennik' => $c ? ['polozky' => $c] : null, 'dalsie' => $d ? ['uvod' => self::doprava_uvod((string)($da['dalsie_uvod'] ?? ''), $cesta), 'polozky' => $d] : null];
    }

    // ---------- vety pod nadpisom (fáza 3): katalóg, novinky na úvode a v Novinkách ----------
    /** Úvodná veta kategórie katalógu (texty.katalog_lede, oblasť kat-lede); prázdna = bez vety. */
    public static function kat_lede(array $D, string $cesta): string
    {
        return self::txt((string)($D['texty']['katalog_lede'][$cesta] ?? ''));
    }

    /** Veta pod nadpisom Novinky na úvode (uvod_novinky_lede) a na stránke Novinky (novinky_lede): text od majiteľa, alebo
     *  (null) zložená z názvov viditeľných noviniek – na úvode tých, ktoré sú na úvode (ako karty, najviac 4). */
    public static function novinky_lede(array $D, bool $uvod): string
    {
        $t = $D['texty'][$uvod ? 'uvod_novinky_lede' : 'novinky_lede'] ?? null;
        if (is_string($t)) return self::txt($t);
        $n = self::novinky_viditelne($D);
        if ($uvod) $n = array_slice(array_values(array_filter($n, fn($x) => !empty($x['na_uvode']))), 0, 4);
        $m = array_map(fn($x) => (string)$x['nazov'], $n);
        if (!$m) return '';
        return self::txt((count($m) === 1 ? $m[0] : implode(', ', array_slice($m, 0, -1)) . ' a ' . end($m)) . '.');
    }

    // ---------- ďalšie časti stránok (data/stranky.json): staršie letáky, reklama, leták Schiedel ----------
    /** Časti stránok v stranky.json: oblasť => [stránka => názov pre majiteľa]. */
    const CASTI = ['letak-stare' => ['letak.html' => 'Akciový leták – Staršie letáky'], 'letak-reklama' => ['letak.html' => 'Akciový leták – Reklama'],
                   'kat-obr-571' => ['katalog/kominove-systemy.html' => 'Komínové systémy – leták Schiedel na karte značky', 'katalog/kominove-systemy/schiedel.html' => 'Schiedel – leták vedľa loga']];

    /** Časť stránky z stranky.json (pole s blokmi) alebo null. */
    public static function cast(array $D, string $cesta, string $oid): ?array
    {
        $c = $D['stranky'][$cesta][$oid] ?? null;
        return is_array($c) && is_array($c['bloky'] ?? null) ? $c : null;
    }

    /** Bloky časti Staršie letáky: letáky zo stránky Akcie (cennik.stare_letaky, ten istý zoznam) idú na začiatok prvého
     *  bloku PDF; bez neho do nového bloku pod prvý nadpis. akcie_letaky: false ich vypne. */
    public static function letak_stare_bloky(array $D, array $c): array
    {
        $bl = array_values($c['bloky']);
        $l = ($c['akcie_letaky'] ?? true) ? array_map(fn($x) => ['subor' => $x['pdf'], 'text' => self::txt($x['text'])], $D['cennik']['stare_letaky'] ?? []) : [];
        if (!$l) return $bl;
        foreach ($bl as $i => $b) if (($b['typ'] ?? '') === 'pdf') { $bl[$i]['odkazy'] = array_merge($l, array_values($b['odkazy'] ?? [])); return $bl; }
        array_splice($bl, $bl && ($bl[0]['typ'] ?? '') === 'nadpis' ? 1 : 0, 0, [['id' => 'letaky', 'typ' => 'pdf', 'odkazy' => $l]]);
        return $bl;
    }

    /** Časť stránky z blokov (letak-stare, letak-reklama); bez údajov prázdna. */
    public static function cast_html(array $D, string $cesta, string $oid): string
    {
        $c = self::cast($D, $cesta, $oid);
        if (!$c) return '';
        return self::bloky_html($oid === 'letak-stare' ? self::letak_stare_bloky($D, $c) : $c['bloky'], $cesta);
    }

    /** Leták Schiedel (oblasť kat-obr-571): prvá fotka z bloku fotiek. Na karte značky (tvar znacka) s logom v odznaku,
     *  bez fotky len logo; vedľa loga značky (tvar logos) bez fotky nič. */
    public static function kat_obr_vm(array $D, string $cesta): array
    {
        $c = self::cast($D, $cesta, 'kat-obr-571') ?? [];
        $f = null;
        foreach ($c['bloky'] ?? [] as $b) if (($b['typ'] ?? '') === 'fotky' && !empty($b['fotky'])) { $f = array_values($b['fotky'])[0]; break; }
        $l = $c['logo'] ?? null;
        return ['znacka' => ($c['tvar'] ?? '') === 'znacka', 'logos' => ($c['tvar'] ?? '') === 'logos',
                'foto' => $f ? ['src' => self::rel($cesta, $f['src']), 'alt' => ($f['zdroj'] ?? '') === 'sprava' ? (string)($f['popis'] ?? '') : (string)($f['alt'] ?? ''), 'w' => $f['w'], 'h' => $f['h']] : null,
                'logo' => is_array($l) ? ['src' => self::rel($cesta, $l['src']), 'alt' => $l['alt'], 'w' => $l['w'], 'h' => $l['h']] : null];
    }

    // ---------- katalóg výrobkov (data/katalog.json, vlna 6; to isté ako nastroje/vykreslenie.py) ----------
    // Strom stránok (poradie v zozname = poradie súrodencov, rodic = id rodiča) kreslí bočný zoznam, omrvinky (aj pre
    // Google), malý nápis nad nadpisom, karty „Podrobnejšie“, stĺpec Katalóg v päte, dlaždice kategórií a odkazy kariet
    // značiek. Texty katalógu sú konečné (typografia pri uložení, nie tu), ako texty blokov. Skrytá stránka (viditelna:
    // false, aj celý jej podstrom) sa nikde nevykreslí ako odkaz.
    const ILU_CTA = '(max-width:359px) 88px, (max-width:700px) 112px, 200px';
    const ILU_DLAZDICA = '(max-width:720px) calc(50vw - 20px), (max-width:1000px) 31vw, 228px';
    /** Bloky len na stránkach katalógu: karty značiek a rad lôg. */
    const BLOKY_KATALOG = ['znacky', 'loga'];

    /** Stránka katalógu okrem prehľadu Katalóg (ten má vrch stránky z texty.stranky ako hlavné stránky). */
    public static function je_kat_podstranka(string $cesta): bool
    {
        return str_starts_with($cesta, 'katalog/') && $cesta !== 'katalog/index.html';
    }

    /** Údaje katalógu so stromom stránok, alebo null (pred prípravou vlny 6). */
    public static function katalog(array $D): ?array
    {
        $K = $D['katalog'] ?? null;
        return is_array($K) && is_array($K['stranky'] ?? null) ? $K : null;
    }

    public static function kat_stranka(array $D, string $cesta): ?array
    {
        $K = self::katalog($D);
        if (!$K) return null;
        foreach ($K['stranky'] as $s) if (($s['cesta'] ?? null) === $cesta) return $s;
        return null;
    }

    /** Názov stránky katalógu (nadpis) zo stromu, pred prípravou vlny 6 z konštánt build.py. */
    public static function kat_nazov(array $D, string $cesta): string
    {
        $s = self::kat_stranka($D, $cesta);
        return $s ? (string)(($s['nadpis'] ?? '') !== '' ? $s['nadpis'] : $s['menu']) : (string)($D['k']['nazvy'][$cesta] ?? $cesta);
    }

    /** Stránka katalógu s obsahom v údajoch (pripravená), inak ChybajuUdaje. */
    public static function kat_pripravena(array $D, string $cesta): array
    {
        $s = self::kat_stranka($D, $cesta);
        if (!$s || !is_array($s['bloky'] ?? null)) throw new ChybajuUdaje('katalóg ' . $cesta);
        return $s;
    }

    /** [koreň, …, s] podľa rodičov (najviac 4 úrovne). */
    public static function kat_rad(array $D, array $s): array
    {
        $ids = [];
        foreach (self::katalog($D)['stranky'] as $x) $ids[$x['id']] = $x;
        $r = [$s];
        while (($r[0]['rodic'] ?? null) !== null && isset($ids[$r[0]['rodic']]) && count($r) < 5) array_unshift($r, $ids[$r[0]['rodic']]);
        return $r;
    }

    /** Cesty skrytých stránok katalógu (aj podstrom skrytej stránky): cesta => true. */
    public static function kat_skryte(array $D): array
    {
        $K = self::katalog($D);
        if (!$K) return [];
        $von = [];
        foreach ($K['stranky'] as $s) foreach (self::kat_rad($D, $s) as $x) if (($x['viditelna'] ?? true) === false) { $von[$s['cesta']] = true; break; }
        return $von;
    }

    /** Skrytá stránka katalógu ostáva na svojej adrese s noindex a namiesto vety pod nadpisom má túto vetu
     *  (texty.vety.kat_skryta, kým ju majiteľ nezmení, táto); v strome, menu, odkazoch, sitemap a hľadaní nie je. */
    const KAT_SKRYTA = 'Tento tovar už nemáme v ponuke. Zavolajte nám, poradíme náhradu.';

    public static function kat_skryta_veta(array $D): string
    {
        $v = $D['texty']['vety']['kat_skryta'] ?? null;
        return is_string($v) && trim($v) !== '' ? $v : self::KAT_SKRYTA;
    }

    /** Podstránka katalógu, ktorá je skrytá (aj v skrytom podstrome). */
    public static function kat_je_skryta(array $D, string $cesta): bool
    {
        return self::je_kat_podstranka($cesta) && self::katalog($D) !== null && isset(self::kat_skryte($D)[$cesta]);
    }

    /** Viditeľné deti stránky s id $rodic (null = kategórie) v poradí údajov. */
    public static function kat_deti(array $D, ?string $rodic, ?array $skryte = null): array
    {
        $skryte ??= self::kat_skryte($D);
        return array_values(array_filter(self::katalog($D)['stranky'], fn($x) => ($x['rodic'] ?? null) === $rodic && !isset($skryte[$x['cesta']])));
    }

    /** Vrch stránky katalógu (šablóna hlava-stranky): omrvinky zo stromu, malý nápis = kategória (pri kategórii Katalóg). */
    public static function kat_hlava_vm(array $D, string $cesta): array
    {
        $s = self::kat_pripravena($D, $cesta);
        $r = self::kat_rad($D, $s);
        $om = [['href' => self::rel($cesta, 'index.html'), 'text' => 'Úvod'], ['href' => self::rel($cesta, 'katalog/index.html'), 'text' => 'Katalóg']];
        foreach (array_slice($r, 0, -1) as $x) $om[] = ['href' => self::rel($cesta, $x['cesta']), 'text' => $x['menu']];
        return ['nad' => count($r) === 1 ? 'Katalóg' : $r[0]['menu'], 'h1' => (string)($s['nadpis'] ?? ''), 'lede' => self::kat_je_skryta($D, $cesta) ? self::kat_skryta_veta($D) : (string)($s['lede'] ?? ''), 'foto' => self::hlavicka_foto($D, $s['foto'] ?? null, $cesta),
                'omrvinky' => $om, 'posledna' => $s['menu']];
    }

    public static function kat_omrvinky_ld(array $D, string $cesta): string
    {
        $s = self::kat_pripravena($D, $cesta);
        $p = [['index.html', 'Úvod'], ['katalog/index.html', 'Katalóg']];
        foreach (self::kat_rad($D, $s) as $x) $p[] = [$x['cesta'], $x['menu']];
        return self::breadcrumb_ld($D, $cesta, $p);
    }

    public static function kat_bocny_vm(array $D, string $cesta): array
    {
        $s = self::kat_pripravena($D, $cesta);
        $sk = self::kat_skryte($D);
        $rad = array_flip(array_column(self::kat_rad($D, $s), 'id'));
        $kat = [];
        foreach (self::kat_deti($D, null, $sk) as $k) {
            $act = isset($rad[$k['id']]);
            $d = null;
            if ($act && self::kat_deti($D, $k['id'], $sk)) {
                $pol = [];
                foreach (self::kat_deti($D, $k['id'], $sk) as $x) {
                    $vnor = isset($rad[$x['id']]) && $x['id'] !== $s['id'];
                    $pol[] = ['act' => $vnor, 'href' => self::rel($cesta, $x['cesta']), 'cur' => $x['id'] === $s['id'], 'menu' => $x['menu'], 'deti' => null,
                              'vnuci' => $vnor ? ['polozky' => array_map(fn($g) => ['href' => self::rel($cesta, $g['cesta']), 'cur' => $g['id'] === $s['id'], 'menu' => $g['menu'], 'act' => false, 'deti' => null, 'vnuci' => null],
                                                                         self::kat_deti($D, $x['id'], $sk))] : null];
                }
                $d = ['polozky' => $pol];
            }
            $kat[] = ['act' => $act, 'href' => self::rel($cesta, $k['cesta']), 'cur' => $k['id'] === $s['id'], 'menu' => $k['menu'], 'deti' => $d, 'vnuci' => null];
        }
        return ['kategorie' => $kat, 'vsetky' => self::rel($cesta, 'katalog/index.html')];
    }

    public static function kat_podstranky_vm(array $D, string $cesta): array
    {
        $s = self::kat_pripravena($D, $cesta);
        $d = self::kat_deti($D, $s['id']);
        return ['karty' => $d ? ['polozky' => array_map(fn($x) => ['href' => self::rel($cesta, $x['cesta']), 'nazov' => (string)(($x['nadpis'] ?? '') !== '' ? $x['nadpis'] : $x['menu']), 'text' => (string)($x['karta'] ?? '')], $d)] : null];
    }

    public static function kat_ilustracia(string $cesta, array $ilu, string $sizes, array $sirky): string
    {
        $pre = str_repeat('../', substr_count($cesta, '/')); $m = $ilu['meno'];
        $ss = fn(string $x) => implode(', ', array_map(fn($w) => "{$pre}img/ilu/$m-$w.$x {$w}w", $sirky));
        return Sablona::sablona('kat-ilustracia', ['avif' => $ss('avif'), 'webp' => $ss('webp'), 'sizes' => $sizes, 'src' => "{$pre}img/ilu/$m-400.webp", 'w' => $sirky[count($sirky) - 1], 'alt' => (string)($ilu['alt'] ?? '')]);
    }

    public static function kat_cta_vm(array $D, string $cesta): array
    {
        $s = self::kat_pripravena($D, $cesta);
        $K = self::katalog($D); $F = $D['firma'];
        $ilu = is_array($s['dlazdica'] ?? null) && is_array($s['dlazdica']['ilustracia'] ?? null) ? $s['dlazdica']['ilustracia'] : null;
        return ['ilu' => $ilu ? ['obr' => self::kat_ilustracia($cesta, $ilu, self::ILU_CTA, [200, 400])] : null, 'veta' => (string)($K['cta_veta'] ?? ''),
                'tel' => $F['mobil_tel'], 'mobil' => $F['mobil'], 'email' => $F['email'], 'predmet' => Pomocne::quote(($s['predmet'] ?? null) !== null ? (string)$s['predmet'] : (string)$s['menu'])];
    }

    /** Dlaždice kategórií: na úvode s číslami 01 až 15 a nadpisom h3, v Katalógu bez čísel s h2.h3. */
    public static function kat_dlazdice_vm(array $D, string $cesta, bool $cisla, bool $h2): array
    {
        $K = self::katalog($D);
        if (!$K || !$K['stranky']) throw new ChybajuUdaje('katalóg');
        $von = [];
        foreach (self::kat_deti($D, null) as $n => $k) {
            $d = is_array($k['dlazdica'] ?? null) ? $k['dlazdica'] : [];
            // kategória bez vlastnej ilustrácie (nová zo správy, etapa 4b): postavička Poradenstvo, ktorá je len v šírkach 200 a 400
            $vlastna = is_array($d['ilustracia'] ?? null);
            $ilu = $vlastna ? $d['ilustracia'] : ['meno' => 'poradenstvo'];
            $von[] = ['prva' => $n === 0, 'href' => self::rel($cesta, $k['cesta']), 'obr' => self::kat_ilustracia($cesta, ['alt' => ''] + $ilu, self::ILU_DLAZDICA, $vlastna ? [200, 400, 480] : [200, 400]),
                      'cislo' => $cisla ? sprintf('%02d', $n + 1) : null, 'h2' => $h2, 'menu' => $k['menu'], 'popis' => (string)($d['popis'] ?? ''), 'znacky' => (string)($d['znacky'] ?? '')];
        }
        return ['dlazdice' => $von];
    }

    /** Stĺpec Katalóg v päte: prvých K['pata'] viditeľných kategórií. Stránka 404 má adresy od koreňa (ako pata-grafika). */
    public static function pata_katalog_vm(array $D, string $cesta): array
    {
        $K = self::katalog($D);
        if (!$K || !$K['stranky']) throw new ChybajuUdaje('katalóg');
        $h = $cesta === '404.html' ? fn(string $c) => '/' . $c : fn(string $c) => self::rel($cesta, $c);
        return ['polozky' => array_map(fn($k) => ['href' => $h($k['cesta']), 'menu' => $k['menu']], array_slice(self::kat_deti($D, null), 0, (int)($K['pata'] ?? 8) ?: 8)), 'vsetky' => $h('katalog/index.html')];
    }

    public static function kat_sortiment(array $D): array
    {
        $K = self::katalog($D);
        $t = $K ? ($K['uvod']['sortiment'] ?? null) : null;
        if (!is_string($t)) throw new ChybajuUdaje('sortiment');
        return ['t' => self::tucne($t)];
    }

    /** Logo v páse značiek a v rade lôg: pôvodné {src, w, h}, alebo nahraté v správe (účel logo: 160 a 320 px) –
     *  obrázok 320 px. Vráti [src, w, h]. */
    public static function logo_pasu(array $l): array
    {
        if (($l['zdroj'] ?? '') === 'sprava') {
            $webp = is_array($l['webp'] ?? null) && $l['webp'] ? $l['webp'] : [[$l['w'], $l['src']]];
            $naj = null;
            foreach ($webp as $x) if ($x[0] <= 320 && ($naj === null || $x[0] > $naj[0])) $naj = $x;
            [$w, $src] = $naj ?? $webp[0];
            return [$src, $w, intdiv($l['h'] * $w * 2 + $l['w'], 2 * $l['w'])];
        }
        return [$l['src'], $l['w'], $l['h']];
    }

    public static function uvod_znacky_vm(array $D): array
    {
        $K = self::katalog($D);
        $p = $K ? ($K['uvod']['znacky_pas'] ?? null) : null;
        if (!is_array($p)) throw new ChybajuUdaje('pás značiek');
        $pol = [];
        foreach ($p as $x) {
            if (!is_array($x['logo'] ?? null)) continue;
            [$src, $w, $h] = self::logo_pasu($x['logo']);
            $pol[] = ['src' => $src, 'alt' => (string)($x['nazov'] ?? ''), 'w' => $w, 'h' => $h];
        }
        return ['polozky' => $pol];
    }

    /** Fotka a logo karty značky (šablóna kat-znacka-media). */
    public static function kat_media_vm(array $it, string $cesta): array
    {
        // pôvodný obrázok {src, alt, w, h, fit, avif}, alebo nahratý v správe (opis obrázka je jeho popis, AVIF je zoznam šírok)
        $o = fn(array $x) => ['src' => self::rel($cesta, $x['src']), 'alt' => (string)(array_key_exists('alt', $x) ? $x['alt'] : ($x['popis'] ?? '')), 'wh' => array_key_exists('w', $x), 'w' => $x['w'] ?? null, 'h' => $x['h'] ?? null];
        $f = is_array($it['foto'] ?? null) ? $it['foto'] : null; $l = is_array($it['logo'] ?? null) ? $it['logo'] : null;
        return ['foto' => $f ? $o($f) + ['fit' => (string)(($f['fit'] ?? '') ?: 'cover'), 'avif' => is_string($f['avif'] ?? null) && $f['avif'] !== '' ? self::rel($cesta, $f['avif']) : null] : null, 'logo' => $l ? $o($l) : null];
    }

    /** Blok znacky (karty značiek): odkaz Podrobnosti a výrobky len na viditeľnú stránku katalógu. */
    public static function znacky_vm(array $b, string $cesta, array $skryte = [], ?array $cesty = null): array
    {
        $pol = [];
        foreach ($b['polozky'] ?? [] as $it) {
            $st = $it['stranka'] ?? null;
            $pol[] = ['bez' => array_key_exists('bez', $it) ? (bool)$it['bez'] : (($it['foto'] ?? null) === null && ($it['logo'] ?? null) === null),
                      'media' => Sablona::sablona('kat-znacka-media', self::kat_media_vm($it, $cesta)), 'nazov' => self::tucne((string)($it['nazov'] ?? '')),
                      'popis' => ($it['popis'] ?? null) !== null ? ['t' => self::tucne((string)$it['popis'])] : null, 'sortiment' => self::tucne((string)($it['sortiment'] ?? '')),
                      'stranka' => is_string($st) && $st !== '' && !isset($skryte[$st]) && ($cesty === null || isset($cesty[$st])) ? ['href' => self::rel($cesta, $st)] : null,
                      'web' => !empty($it['web']) ? ['href' => (string)$it['web']] : null];
        }
        return ['polozky' => $pol];
    }

    /** Výrobok bez fotky s dlaždicou: pozadie (fotka kategórie), logo značky alebo začiatočné písmeno názvu. */
    public static function dlazdica_vm(array $it, string $cesta): array
    {
        $l = is_array($it['logo'] ?? null) ? $it['logo'] : null;
        return ['nazov' => self::tucne((string)($it['nazov'] ?? '')), 'telo' => self::vyrobok_vm(['druh' => 'karta'] + $it, $cesta)['telo'],
                'pozadie' => !empty($it['pozadie']) ? self::rel($cesta, $it['pozadie']) : null,
                'logo' => $l ? ['src' => self::rel($cesta, $l['src']), 'alt' => (string)($l['alt'] ?? ''), 'wh' => array_key_exists('w', $l), 'w' => $l['w'] ?? null, 'h' => $l['h'] ?? null] : null,
                'pismeno' => mb_substr(preg_replace('/\*\*|\\\\/', '', (string)($it['nazov'] ?? '')), 0, 1)];
    }

    /** Logo v rade lôg (blok loga): bez lupy; nahraté v správe (účel logo) obrázkom 320 px. */
    public static function logo_vm(array $f, string $cesta): array
    {
        if (($f['zdroj'] ?? '') === 'sprava') {
            [$src, $w, $h] = self::logo_pasu($f);
            return ['lupa_a' => false, 'lupa_cap' => false, 'lupa_span' => true, 'href' => self::rel($cesta, $src), 'poz' => '', 'cap' => '', 'src' => self::rel($cesta, $src), 'alt' => (string)($f['popis'] ?? ''), 'w' => $w, 'h' => $h, 'q' => ''];
        }
        return self::blok_obrazok_vm($f, '', $cesta);
    }

    /** Obsah stránky katalógu: bloky s kartami značiek (odkazy len na viditeľné stránky). */
    public static function kat_bloky_html(array $D, array $bloky, string $cesta, string $spoj): string
    {
        $K = self::katalog($D);
        $sk = self::kat_skryte($D); $cesty = $K ? array_flip(array_column($K['stranky'], 'cesta')) : [];
        return implode($spoj, array_map(fn($b) => in_array($b['typ'] ?? '', array_merge(self::BLOKY, self::BLOKY_KATALOG), true)
            ? self::znacka('b', $b) . Sablona::sablona('blok-' . $b['typ'], ($b['typ'] === 'znacky' ? self::znacky_vm($b, $cesta, $sk, $cesty) : self::blok_vm($b, $cesta))) : '', array_values($bloky)));
    }

    public static function kat_obsah(array $D, string $cesta): string
    {
        $s = self::kat_pripravena($D, $cesta);
        return '<div class="content">' . self::kat_bloky_html($D, $s['bloky'], $cesta, (string)($s['spoj'] ?? "\n")) . '</div>';
    }

    // ---------- Kontakt: spôsoby platby (firma.platby, oblasť kontakt-platby) ----------
    public static function platby_vm(array $D): array
    {
        return ['platby' => array_map(fn($x) => ['nazov' => self::txt($x['nazov']), 'pozn' => ($x['pozn'] ?? '') !== '' ? self::txt($x['pozn']) : null], array_values($D['firma']['platby'] ?? []))];
    }

    // ---------- znalosti asistenta (R-1, to isté ako nastroje/vykreslenie.py) ----------
    const ASISTENT_OTAZKY = ['asistent/znalosti/richtarik-otazky.json', 'assets/asistent-otazky.json'];
    const ASISTENT_ZNALOSTI = 'asistent/znalosti/richtarik.md';

    public static function asistent_otazky(array $D, string $text): string
    {
        $z = json_decode($text, false, 512, JSON_THROW_ON_ERROR);
        $odp = [];
        foreach (self::caste_odpovede($D) as [$i, $t, $q, $a]) $odp[$i] = $a;
        $nov = self::asistent_novinky($D);
        foreach ($z->otazky ?? [] as $o) {
            if (isset($o->id, $odp[$o->id])) $o->a = $odp[$o->id];
            elseif (isset($o->id, $nov[$o->id])) $o->a = $nov[$o->id];
            elseif (isset($o->a) && is_string($o->a)) $o->a = self::odpoved_casy($D, $o->a);
        }
        return Pomocne::jsonPyOdsad($z, 1) . (str_ends_with($text, "\n") ? "\n" : '');
    }

    const NOVINKA_CHAT_SKRYTA = 'Táto novinka už nie je v ponuke. Aktuálne novinky: ';

    /** Odpovede asistenta k novinkám (to isté ako asistent_novinky v nastroje/vykreslenie.py): odpoveď na otázku o cene
     *  novinky (asistent.id → asistent.odpoved, pri skrytej novinke veta, že už nie je v ponuke) a všeobecná odpoveď
     *  „novinky“ zo zoznamu viditeľných noviniek (pôvodné novinky slovami z konštánt asistent_novinky, nové názvom). */
    public static function asistent_novinky(array $D): array
    {
        $url = ($D['k']['domena'] ?? '') . 'novinky/index.html';
        $odp = [];
        foreach ($D['novinky']['novinky'] ?? [] as $n) {
            $a = $n['asistent'] ?? null;
            if (is_array($a) && is_string($a['id'] ?? null) && is_string($a['odpoved'] ?? null)) $odp[$a['id']] = $n['viditelna'] ? $a['odpoved'] : self::NOVINKA_CHAT_SKRYTA . $url;
        }
        $frazy = $D['k']['asistent_novinky'] ?? null;
        if (is_array($frazy) && isset($D['k']['domena'])) {
            $m = array_map(fn($n) => (string)($frazy[$n['id']] ?? $n['nazov']), self::novinky_viditelne($D));
            $odp['novinky'] = $m ? 'Novinky: ' . (count($m) === 1 ? $m[0] : implode(', ', array_slice($m, 0, -1)) . ' a ' . end($m)) . '. Viac: ' . $url : 'Aktuálne novinky nájdete na stránke ' . $url;
        }
        return $odp;
    }

    /** Časy v ostatných odpovediach asistenta (to isté ako odpoved_casy v nastroje/vykreslenie.py). */
    public static function odpoved_casy(array $D, string $a): string
    {
        $r = [];
        foreach (self::hodiny_riadky($D) as $x) $r[$x['dni']] = $x['cas'];
        $kl = array_map('strval', array_keys($r)); sort($kl);   // kľúč „6“ je v PHP číslo
        if ($kl !== ['1-5', '6']) return $a;
        $roz = '\d{1,2}:\d\d – \d{1,2}:\d\d';
        foreach (['/((?:[Pp]ondelok – piatok|v pracovné dni) )' . $roz . '/u' => '1-5', '/((?:[Ss]obota|v sobotu|[Vv] sobotu máme otvorené) )' . $roz . '/u' => '6'] as $vzor => $k)
            $a = preg_replace_callback($vzor, fn($m) => $m[1] . $r[$k], $a);
        return $a;
    }

    const ASISTENT_JS = ['assets/asistent.js', 'assets/asistent-ukazka.js'];

    public static function asistent_js(array $D, string $js): string
    {
        return preg_replace_callback('/(Zavolajte nám na [^(\n]{5,40} \()pondelok[^)\n]*?(\))/u', fn($m) => $m[1] . self::hodiny_veta($D) . $m[2], $js);
    }

    public static function asistent_znalosti(array $D, string $md): string
    {
        return preg_replace_callback('/^(- Otváracie hodiny: )[^\n(]*?( \(v odpovedi)/mu', fn($m) => $m[1] . self::hodiny_veta($D) . $m[2], $md, 1);
    }

    // ---------- oblasti ----------
    public static function vykresli(string $oid, string $cesta, array $D): string
    {
        $S = fn($m, $d) => Sablona::sablona($m, $d);
        switch ($oid) {
            case 'hodiny-uvod-info':
                return $S($oid, ['riadky' => self::hodiny_riadky($D)]);
            case 'kontakt-karty': return $S('kontakt-karty', self::kontakt_karty_vm($D));
            case 'hodiny-kontakt': case 'pata-grafika': case 'kontakt-tabula': case 'uvod-karta': case 'uvod-karta-mini': case 'sluzby-zlavy':
                return $S($oid, self::grafika_miesta_vm($D, $oid, $cesta));
            case 'hodiny-pata': case 'hodiny-uvod':
                return $S($oid, ['riadky' => self::hodiny_riadky($D), 'vynimky' => self::vynimky($D)]);
            case 'ld-firma': return $S('ld', ['json' => self::firma_ld($D)]);
            case 'faq': return $S('faq', self::faq_vm($D));
            case 'faq-ld': return $S('ld', ['json' => self::faq_ld($D)]);
            case 'meta': return $S('meta', self::meta_vm($D, $cesta));
            case 'zlava-lede': return $S('lede', ['text' => self::zlava($D)]);
            case 'karta-zlavy': $z = self::zlavy($D); return $z ? $S('karta-zlavy', self::karta_zlavy_vm($z)) : '';
            case 'doprava-akcie': return $S('doprava-akcie', self::doprava_akcie_vm($D, $cesta));
            case 'akcie-index':
                return $S('akcie-index', ['cennik_href' => self::rel($cesta, self::cennik_aktualny($D)['pdf']), 'cennik_text' => self::cennik_text($D),
                    'letak_href' => self::rel($cesta, 'letak.html'),
                    'karty' => array_map(fn($a) => self::karta_akcie($D, $a, $cesta), self::viditelne($D)),
                    'letaky' => array_map(fn($l) => ['href' => self::rel($cesta, $l['pdf']), 'text' => self::txt($l['text'])], $D['cennik']['stare_letaky'])]);
            case 'ld-omrvinky':
                if (self::je_kat_podstranka($cesta)) return $S('ld', ['json' => self::kat_omrvinky_ld($D, $cesta)]);
                if (str_starts_with($cesta, 'novinky/')) {
                    $n = self::novinka($D, $cesta);
                    return $S('ld', ['json' => self::breadcrumb_ld($D, $cesta, [['index.html', 'Úvod'], ['novinky/index.html', 'Novinky'], [$cesta, $n['nazov']]])]);
                }
                $a = self::akcia($D, $cesta);
                return $S('ld', ['json' => self::breadcrumb_ld($D, $cesta, [['index.html', 'Úvod'], ['akcie/index.html', 'Akcie'], [$cesta, $a['nazov']]])]);
            case 'hlavicka':
                if (str_starts_with($cesta, 'novinky/')) {
                    $n = self::novinka($D, $cesta);
                    $foto = self::hlavicka_foto($D, $n['hlavicka'] ?? null, $cesta);
                    return $S('hlavicka-novinka', ['nazov' => self::txt($n['nazov']), 'h1' => self::txt($n['seo']['h1']), 'lede' => self::txt($n['viditelna'] ? $n['popis'] : self::NOVINKA_SKONCILA),
                                                   'foto' => $foto, 'uvod_href' => self::rel($cesta, 'index.html'), 'novinky_href' => self::rel($cesta, 'novinky/index.html')]);
                }
                $a = self::akcia($D, $cesta);
                $foto = self::hlavicka_foto($D, $a['hlavicka'] ?? null, $cesta);
                $lede = !$a['viditelna'] ? self::SKONCILA : $a['karta'];
                return $S('hlavicka-akcia', ['nazov' => self::txt($a['nazov']), 'h1' => self::txt($a['seo']['h1']), 'lede' => self::txt($lede), 'foto' => $foto,
                                             'uvod_href' => self::rel($cesta, 'index.html'), 'akcie_href' => self::rel($cesta, 'akcie/index.html')]);
            case 'akcia-telo': return $S('akcia-telo', self::akcia_vm($D, $cesta));
            case 'novinka-obsah': return $S('novinka-obsah', self::novinka_obsah_vm($D, $cesta));
            case 'novinka-doplnok': return $S('novinka-doplnok', self::novinka_doplnok_vm($D, $cesta));
            case 'novinky-index': return $S('novinky-index', ['karty' => array_map(fn($n) => self::karta_novinky($n, $cesta), self::novinky_viditelne($D))]);
            case 'uvod-novinky':
                $nv = array_slice(array_values(array_filter(self::novinky_viditelne($D), fn($n) => !empty($n['na_uvode']))), 0, 4);
                return $S('uvod-novinky', ['karty' => array_map(fn($n) => self::karta_novinky($n, $cesta, true), $nv)]);
            case 'novinky-kat': return $S('novinky-kat', self::novinky_kat_vm($D, $cesta));
            case 'galeria-predajna': return $S($oid, self::galeria_vm($D, 'predajna', $cesta));
            case 'galeria-letaky': case 'galeria-grafika': return $S('galeria-grafika', self::grafika_vm($D, substr($oid, 8), $cesta));
            case 'sluzby-kontakt': return $S('sluzby-kontakt', self::sluzby_kontakt_vm($D));
            case 'sluzby-lede': return $S('lede', ['text' => self::txt($D['texty']['sluzby_uvod'])]);
            case 'sluzby-polozky': return $S('sluzby-polozky', self::sluzby_polozky_vm($D));
            case 'doprava-polozky': return $S('doprava-polozky', self::polozky_vm($D, $D['texty']['doprava']));
            case 'onas-text': return $S('odseky', self::odseky($D['texty']['onas']));
            case 'uvod-onas': return $S('odseky', self::odseky($D['texty']['uvod_onas']));
            case 'uvod-lede': return $S('lede-uvod', ['text' => self::txt($D['texty']['uvod_lede'])]);
            case 'akcie-bocny': return $S('akcie-bocny', ['ostatne' => self::ostatne($D, $cesta)]);
            case 'v-akcii': return $S('v-akcii', self::v_akcii_vm($D, $cesta));
            case 'uvod-akcie':
                $ak = array_slice(array_values(array_filter(self::viditelne($D), fn($a) => $a['stranka'] && $a['na_uvode'])), 0, 6);
                return $S('uvod-akcie', ['karty' => array_map(fn($a) => self::karta_akcie($D, $a, $cesta), $ak)]);
            case 'uvod-cennik-veta': return $S('uvod-cennik-veta', ['datum' => self::datum_html(self::cennik_aktualny($D)['datum'])]);
            case 'doprava-cennik-odkaz': return $S('doprava-cennik-odkaz', ['href' => self::rel($cesta, self::cennik_aktualny($D)['pdf']), 'text' => self::cennik_text($D)]);
            case 'doprava-cennik-veta': return $S('doprava-cennik-veta', ['datum' => self::datum_html(self::cennik_aktualny($D)['datum'])]);
            case 'letak-lede': return $S('lede', ['text' => self::txt('Cenník akcií z ' . self::cennik_aktualny($D)['datum'] . ' a staršie akciové letáky na stiahnutie.')]);
            case 'letak-cennik': return $S('letak-cennik', ['href' => self::rel($cesta, self::cennik_aktualny($D)['pdf']), 'text' => self::cennik_text($D, true), 'zlava' => self::zlava($D)]);
            case 'kat-lede': return $S('lede-volitelna', ['text' => self::kat_lede($D, $cesta)]);
            case 'novinky-lede': return $S('lede-volitelna', ['text' => self::novinky_lede($D, false)]);
            case 'uvod-novinky-lede': return $S('lede-uvod-volitelna', ['text' => self::novinky_lede($D, true)]);
            case 'letak-stare': case 'letak-reklama': return self::cast_html($D, $cesta, $oid);
            case 'kat-obr-571': return $S('kat-obr', self::kat_obr_vm($D, $cesta));
            case 'kontakt-platby': return $S('kontakt-platby', self::platby_vm($D));
            // oprava 4, vlna 5: vrch stránok, ďalšie albumy galérie, služby na úvode, Vlastná doprava, fotky na stránkach
            case 'hlava-stranky': return $S('hlava-stranky', self::je_kat_podstranka($cesta) ? self::kat_hlava_vm($D, $cesta) : self::hlava_stranky_vm($D, $cesta));
            case 'galeria-albumy': return $S('galeria-albumy', self::galeria_albumy_vm($D, $cesta));
            case 'uvod-sluzby': return $S('uvod-sluzby', self::uvod_sluzby_vm($D));
            case 'sluzby-doprava': return $S('sluzby-doprava', self::sluzby_doprava_vm($D, $cesta));
            case 'kontakt-dvor': case 'onas-foto': case 'onas-tabula': case 'doprava-foto':
                return $S('foto-miesto', self::foto_miesto_vm(self::foto_stranky($D, $oid), $cesta, $oid));
            // oprava 4, vlna 6: katalóg výrobkov (strom, obsah stránok, päta, dlaždice) a pás značiek na úvode
            case 'kat-bocny': return $S('kat-bocny', self::kat_bocny_vm($D, $cesta));
            case 'kat-obsah': return self::kat_obsah($D, $cesta);
            case 'kat-podstranky': return $S('kat-podstranky', self::kat_podstranky_vm($D, $cesta));
            case 'kat-cta': return $S('kat-cta', self::kat_cta_vm($D, $cesta));
            case 'kat-dlazdice': return $S('kat-dlazdice', self::kat_dlazdice_vm($D, $cesta, $cesta === 'index.html', $cesta !== 'index.html'));
            case 'kat-sortiment': return $S('kat-sortiment', self::kat_sortiment($D));
            case 'pata-katalog': return $S('pata-katalog', self::pata_katalog_vm($D, $cesta));
            case 'uvod-znacky': return $S('uvod-znacky', self::uvod_znacky_vm($D));
        }
        if (isset(self::$testoveOblasti[$oid])) return (self::$testoveOblasti[$oid])($cesta, $D);
        throw new RuntimeException('neznáma oblasť ' . $oid);
    }

    /** Vykreslenie oblasti, alebo null, keď jej údaje v $D chýbajú (ChybajuUdaje). */
    public static function vykresli_alebo_nic(string $oid, string $cesta, array $D): ?string
    {
        try { return self::vykresli($oid, $cesta, $D); } catch (ChybajuUdaje $e) { return null; }
    }

    public static function oblast(string $oid, string $obsah): string
    {
        return '<!--s:' . $oid . '-->' . $obsah . '<!--/s:' . $oid . '-->';
    }

    /** [[id, obsah], …] v poradí výskytu. */
    public static function oblasti_v(string $text): array
    {
        if (preg_match_all(self::ZNACKA, $text, $m, PREG_SET_ORDER) === false) throw new RuntimeException('oblasti_v: chyba regulárneho výrazu (' . preg_last_error_msg() . ')');
        return array_map(fn($x) => [$x[1], $x[2]], $m);
    }

    /** Text súboru s oblasťami vykreslenými z dát. Oblasť, ktorá sa od vykreslenia líši len znakmi CR (stránka nahratá
     *  cez FTP v textovom režime má konce riadkov CRLF, môže mať aj osamelý CR pred koncom oblasti), ostáva do bajtu, ako
     *  je. Zmenená oblasť dostane konce riadkov stránky; všetko mimo oblastí sa nemení. Oblasť, ktorej údaje v $D chýbajú
     *  (rozpracovaná zmena zo staršej správy, vrátená staršia záloha: vykreslenie hlási ChybajuUdaje), ostáva do bajtu, ako
     *  je na stránke – chýbajúce údaje nikdy nevyprázdnia nadpis ani fotku. To isté robí prepis v Pythone. */
    public static function prepis(string $text, string $cesta, array $D): string
    {
        $crlf = Pomocne::crlf($text);
        $von = preg_replace_callback(self::ZNACKA, function ($m) use ($cesta, $D, $crlf) {
            $nove = self::vykresli_alebo_nic($m[1], $cesta, $D);
            if ($nove === null) return $m[0];
            if (Pomocne::bezCr($m[2]) === Pomocne::bezCr($nove)) return $m[0];
            $nove = $crlf ? str_replace("\n", "\r\n", str_replace("\r\n", "\n", $nove)) : $nove;
            // osamelý CR na konci oblasti (nechala ho staršia správa 7c2e3cd6 na webe s CRLF): ostáva aj v zmenenej oblasti,
            // aby zmena a jej vrátenie dali stránku do bajtu ako predtým (inak by sa nedala vrátiť príprava pred ňou)
            if (str_ends_with($m[2], "\r") && !str_ends_with($nove, "\r")) $nove .= "\r";
            return self::oblast($m[1], $nove);
        }, $text);
        if ($von === null) throw new RuntimeException('prepis: chyba regulárneho výrazu (' . preg_last_error_msg() . ')');
        return $von;
    }

    public static function bez_znaciek(string $text): string
    {
        return preg_replace('/<!--\/?s:[a-z0-9-]+-->/', '', $text);
    }
}
