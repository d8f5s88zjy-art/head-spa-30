<?php
// Nahrávky: fotka alebo PDF, ktoré majiteľ vybral, sa nahrá hneď (jedna fotka = jedna požiadavka) a formulár potom
// posiela len jej značku (token), nikdy cestu k súboru. Značka platí len pre ten istý účet a to isté prihlásenie, pre
// miesto, na ktoré bola fotka vybraná, 24 hodín a raz: použije sa až vtedy, keď sa úprava naozaj uloží do rozpracovanej
// zmeny (Zmena::ulozKoncept → potvrd). Keď sa formulár neuloží (chyba v texte, zmena z iného zariadenia), značka platí
// ďalej a fotku netreba vyberať znova. Záznamy sú v sprava-data/nahravky.json (najviac 300); staré upratuje uprac() pri
// prihlásení a ich súbory zmaže Subory::upratNepouzite(), lebo na ne nič neodkazuje.
defined('SPRAVA') || exit;

final class Nahravky
{
    const PLATNOST = 86400, NAJVIAC = 300;
    /** Najviac fotiek v jednej požiadavke, keď ich formulár posiela priamo (bez JS): server Windows (IIS) prijme najviac
     *  asi 28 MB naraz a väčšiu požiadavku odmietne vlastnou stránkou. */
    const NARAZ = 3;
    const VETA_NARAZ = 'Naraz sa dajú poslať najviac 3 fotky. Prvé 3 sú pripravené, ďalšie pridajte potom.';
    /** Len pre testy (bez relácie PHP): značka prihlásenia. */
    public static ?string $relaciaTest = null;
    /** Značky, ktoré táto požiadavka použila; po uložení úpravy sa označia ako použité (potvrd). */
    private static array $caka = [];
    /** Polia so súbormi, ku ktorým sa táto požiadavka dostala (fotky, pdf): ich súbory majú značku alebo vlastnú vetu. */
    private static array $videne = [];
    const VETA_ZNOVA = 'Fotku alebo súbor vyberte znova.';

    private static function subor(): string { return Nastavenie::d('nahravky.json'); }

    /** Odtlačok prihlásenia: iné prihlásenie (aj toho istého účtu na inom zariadení) značku nepoužije. */
    private static function relacia(): string
    {
        return self::$relaciaTest ?? hash('sha256', session_id() . '|' . (string)($_SESSION['od'] ?? ''));
    }

    private static function plati(array $z): bool
    {
        return empty($z['pouzity']) && time() - (int)($z['cas'] ?? 0) < self::PLATNOST;
    }

    /** Nová nahrávka. $druh: 'fotka' (výsledok Subory::fotkaUcel) alebo 'pdf' (výsledok Subory::pdf). Vráti značku. */
    public static function vytvor(string $druh, string $miesto, string $pole, array $vysledok): string
    {
        $t = bin2hex(random_bytes(16));
        unset($vysledok['varovanie']);
        $z = ['t' => $t, 'ucet' => Pristup::ucet(), 'relacia' => self::relacia(), 'cas' => time(), 'druh' => $druh, 'miesto' => $miesto, 'pole' => $pole,
              'ucel' => $vysledok['ucel'] ?? null, 'vysledok' => $vysledok, 'pouzity' => false];
        Ulozisko::upravJson(self::subor(), function ($d) use ($z) {
            $d = array_values(array_filter(is_array($d) ? $d : [], 'is_array'));
            $d[] = $z;
            // nad limit: najprv odídu použité a vypršané, potom najstaršie
            if (count($d) > self::NAJVIAC) $d = array_values(array_filter($d, [self::class, 'plati']));
            if (count($d) > self::NAJVIAC) $d = array_slice($d, -self::NAJVIAC);
            return $d;
        }, []);
        return $t;
    }

    /** Záznam platnej značky pre tento účet, toto prihlásenie, druh a miesto; inak null. Nič nemení. */
    public static function zaznam($t, string $druh, string $miesto, ?string $pole = null): ?array
    {
        if (!is_string($t) || !preg_match('/^[0-9a-f]{32}$/', $t)) return null;
        foreach (Ulozisko::citajJson(self::subor(), []) as $z) {
            if (!is_array($z) || !hash_equals((string)($z['t'] ?? ''), $t)) continue;
            if (!self::plati($z) || ($z['ucet'] ?? null) !== Pristup::ucet() || !hash_equals((string)($z['relacia'] ?? ''), self::relacia())) return null;
            if (($z['druh'] ?? '') !== $druh || ($z['miesto'] ?? '') !== $miesto || ($pole !== null && ($z['pole'] ?? '') !== $pole) || !is_array($z['vysledok'] ?? null)) return null;
            return $z;
        }
        return null;
    }

    /** Výsledok nahrávky (fotka: tvar Subory::fotkaUcel, PDF: tvar Subory::pdf) alebo null. Značku si zapamätá: použitou
     *  sa stane, až keď sa úprava uloží (potvrd). */
    public static function pouzi($t, string $druh, string $miesto, ?string $pole = null): ?array
    {
        $z = self::zaznam($t, $druh, $miesto, $pole);
        if ($z === null || in_array($z['t'], self::$caka, true)) return null;
        self::$caka[] = $z['t'];
        return $z['vysledok'];
    }

    /** Úprava sa uložila: značky tejto požiadavky už neplatia. */
    public static function potvrd(): void
    {
        if (!self::$caka) return;
        $t = self::$caka; self::$caka = [];
        Ulozisko::upravJson(self::subor(), function ($d) use ($t) {
            foreach ($d as &$z) if (is_array($z) && in_array($z['t'] ?? '', $t, true)) $z['pouzity'] = true;
            return $d;
        }, []);
    }

    /** Úprava sa neuložila: značky tejto požiadavky ostanú vybrané vo formulári (Ui::fotka, fotky, subory ich ukážu) –
     *  aj tie, ktoré formulár poslal a úprava sa k nim nedostala (chyba v texte sa našla skôr, než prišli na rad fotky).
     *  Platnosť značky (účet, prihlásenie, miesto, pole) sa overí, až keď ju formulár ukáže (cakajuce).
     *  Vráti vetu pre majiteľa, keď formulár poslal súbor priamo (bez JS) a úprava sa k nemu nedostala: taký súbor
     *  prehliadač znova nepošle a treba ho vybrať znova. Inak ''. */
    public static function nechaj(): string
    {
        $t = self::$caka; self::$caka = [];
        foreach ($_POST as $k => $v) {
            if (!is_string($k) || strlen($k) < 3 || substr($k, -2) !== '_t') continue;   // (samotné _t je ochrana formulára)
            foreach (is_array($v) ? $v : [$v] as $x) if (is_string($x) && preg_match('/^[0-9a-f]{32}$/', $x)) $t[] = $x;
        }
        if ($t && isset($_SESSION)) $_SESSION['nahravky'] = array_slice(array_values(array_unique(array_merge($_SESSION['nahravky'] ?? [], $t))), -40);
        $znova = false;
        foreach ($_FILES as $pole => $f) {
            if (isset(self::$videne[$pole])) continue;
            foreach (self::suboryPola($_FILES, (string)$pole) as $x) if (($x['error'] ?? null) === UPLOAD_ERR_OK) $znova = true;
        }
        self::$videne = [];
        return $znova ? self::VETA_ZNOVA : '';
    }

    /** Nahrávky, ktoré ostali vybrané po neuloženom formulári, pre pole $pole miesta $miesto: [[značka, výsledok], …].
     *  Zo zoznamu čakajúcich ich vyberie (ukážu sa raz, formulár si ich nesie ďalej v skrytých poliach). */
    public static function cakajuce(string $druh, string $miesto, string $pole): array
    {
        $von = []; $ostatne = [];
        foreach ((array)($_SESSION['nahravky'] ?? []) as $t) {
            $z = self::zaznam($t, $druh, $miesto, $pole);
            if ($z) $von[] = [$z['t'], $z['vysledok']]; elseif (is_string($t) && self::existuje($t)) $ostatne[] = $t;
        }
        if (isset($_SESSION['nahravky'])) { if ($ostatne) $_SESSION['nahravky'] = $ostatne; else unset($_SESSION['nahravky']); }
        return $von;
    }

    private static function existuje(string $t): bool
    {
        foreach (Ulozisko::citajJson(self::subor(), []) as $z) if (is_array($z) && ($z['t'] ?? '') === $t) return self::plati($z);
        return false;
    }

    /** Všetky platné nepoužité nahrávky (ich súbory sa pri upratovaní nemažú). */
    public static function platne(): array
    {
        return array_values(array_filter(Ulozisko::citajJson(self::subor(), []), fn($z) => is_array($z) && self::plati($z)));
    }

    /** Upratanie pri prihlásení: záznamy staršie ako 24 hodín odídu; ak medzi nimi bola nepoužitá nahrávka, jej súbory
     *  zmaže Subory::upratNepouzite (len tie, na ktoré neodkazujú údaje, rozpracovaná zmena, záloha ani platná nahrávka). */
    public static function uprac(): int
    {
        if (!is_file(self::subor())) return 0;
        $od = null;
        Ulozisko::upravJson(self::subor(), function ($d) use (&$od) {
            $von = [];
            foreach (is_array($d) ? $d : [] as $z) {
                if (!is_array($z)) continue;
                if (time() - (int)($z['cas'] ?? 0) < self::PLATNOST) { $von[] = $z; continue; }
                if (empty($z['pouzity'])) $od = min($od ?? PHP_INT_MAX, (int)($z['cas'] ?? 0));
            }
            return $von;
        }, []);
        return $od === null ? 0 : Subory::upratNepouzite($od - 60);
    }

    // ---------- polia formulárov ----------
    /** Súbory poľa $pole z $_FILES ako zoznam (pole s jedným súborom, pole[] s viacerými aj pole[kľúč]); len vybrané. */
    public static function suboryPola(array $files, string $pole, ?string $kluc = null): array
    {
        $f = $files[$pole] ?? null;
        if (!is_array($f)) return [];
        $jeden = fn($i) => array_map(fn($k) => is_array($f[$k] ?? null) ? ($f[$k][$i] ?? null) : null, array_combine(['name', 'type', 'tmp_name', 'error', 'size'], ['name', 'type', 'tmp_name', 'error', 'size']));
        if (!is_array($f['name'] ?? null)) $zoz = $kluc === null ? [$f] : [];
        elseif ($kluc !== null) $zoz = array_key_exists($kluc, $f['name']) && !is_array($f['name'][$kluc]) ? [$jeden($kluc)] : [];
        else $zoz = array_map($jeden, array_keys($f['name']));
        return array_values(array_filter($zoz, fn($x) => is_string($x['name'] ?? null) && $x['name'] !== '' && ($x['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && !is_array($x['tmp_name'] ?? null)));
    }

    /** Fotky poľa formulára: značky už nahratých fotiek ($post[$pole . '_t'], jedna alebo zoznam; pri $kluc pole[kľúč])
     *  a fotky poslané priamo vo formulári (bez JS; najviac NARAZ v jednej požiadavke). Priamo poslaná fotka dostane
     *  značku tiež, takže pri chybe formulára ostane vybraná. Vráti [[fotka v tvare Subory::fotkaUcel, …], chyba alebo
     *  null, upozornenia]. Fotky nad $najviac sa neprijmú (chyba), neplatná značka sa vynechá. Na mieste s jednou fotkou
     *  má priamo poslaná fotka prednosť pred značkou (majiteľ si vybral inú). */
    public static function fotky(array $post, array $files, string $pole, string $miesto, string $ucel, string $nazov, int $najviac = 1, ?string $kluc = null): array
    {
        $von = []; $var = [];
        $t = $post[$pole . '_t'] ?? [];
        if ($kluc !== null) $t = is_array($t) ? ($t[$kluc] ?? []) : [];
        $znacky = array_values(array_filter(is_array($t) ? $t : [$t], 'is_string'));
        $priamo = self::suboryPola($files, $pole, $kluc);
        if (!$znacky && !$priamo) return [[], null, []];
        if ($priamo) { self::$videne[$pole] = true; if ($najviac === 1) $znacky = []; }
        $meno = $kluc === null ? $pole : $pole . '[' . $kluc . ']';
        foreach (array_slice($znacky, 0, 60) as $x) { $o = self::pouzi($x, 'fotka', $miesto, $meno); if ($o !== null) $von[] = $o; }
        $chyba = null;
        foreach ($priamo as $i => $f) {
            if ($i >= self::NARAZ) { $chyba = self::VETA_NARAZ; break; }
            $o = Subory::fotkaUcel($f, $nazov, $ucel);
            if (is_string($o)) { $chyba = (count($priamo) > 1 ? 'Fotka ' . ($i + 1) . ': ' : '') . $o; break; }
            if (isset($o['varovanie'])) { $var[] = $o['varovanie']; unset($o['varovanie']); }
            self::$caka[] = self::vytvor('fotka', $miesto, $meno, $o);
            $von[] = $o;
        }
        if ($chyba === null && count($von) > $najviac) $chyba = $najviac === 1 ? 'Na toto miesto patrí jedna fotka.' : 'Naraz sa dá pridať najviac ' . $najviac . ' fotiek.';
        return [$von, $chyba, array_values(array_unique($var))];
    }

    /** PDF poľa formulára: súbor poslaný priamo, alebo značka ($post[$pole . '_t']) PDF, ktoré ostalo vybrané po
     *  neuloženom formulári (nový súbor má prednosť). Vráti [výsledok Subory::pdf alebo null (nič nevybrané), chyba
     *  alebo null]. */
    public static function pdf(array $post, array $files, string $pole, string $miesto, string $nazov): array
    {
        $f = self::suboryPola($files, $pole);
        $t = $post[$pole . '_t'] ?? null;
        if (!$f) return is_string($t) && $t !== '' && ($o = self::pouzi($t, 'pdf', $miesto, $pole)) !== null ? [$o, null] : [null, null];
        self::$videne[$pole] = true;
        $o = Subory::pdf($f[0], $nazov);
        if (is_string($o)) return [null, $o];
        self::$caka[] = self::vytvor('pdf', $miesto, $pole, $o);
        return [$o, null];
    }
}
