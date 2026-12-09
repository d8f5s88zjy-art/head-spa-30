<?php
// Tok zmeny: koncept (web sa nemení) → náhľad (staging + kontroly) → zverejnenie (zámok, kontrola odtlačkov, záloha,
// denník prerušeného zápisu, atómové premenovanie, overenie, potvrdenie presunom denníka do zálohy) → História a Vrátiť
// späť. Keď zápis zlyhá alebo ho preruší pád, súbory sa vrátia zo zálohy a každý sa overí; denník zápisu ostáva, kým
// nie je vrátené všetko, a majiteľ sa vždy dozvie pravdu (Zmena::oznam).
// Všetko, čo je na webe odvodené z údajov (oblasti v stránkach, stránky akcií z kostry, index hľadania, sitemap), sa
// pri každom náhľade vykreslí znova z celých údajov – web je vždy v súlade s údajmi.
defined('SPRAVA') || exit;

final class Zmena
{
    const MENA = ['firma', 'cennik', 'akcie', 'caste', 'novinky', 'galeria', 'texty', 'stranky', 'katalog'];
    /** Súbory údajov, ktoré pribudli v novšej verzii správy (Nastavenie::PRAZDNE): rozpracovaná zmena alebo záloha zo
     *  staršej správy ich nemá a dostane ich z terajších údajov (inak by zverejnenie zapísalo prázdny súbor). */
    const NOVSIE = ['stranky', 'katalog'];
    const ID_ZALOHY = '/^\d{8}-\d{6}-[0-9a-f]{6}$/';
    const VETA_NAJPRV = 'Najprv zverejnite alebo zahoďte zmeny, ktoré čakajú.';

    // ---------- zámok zverejnenia ----------
    // Jeden zámok (flock na zverejnenie.zamok) chráni koncept, staging, zverejnenie aj obnovu prerušeného zápisu: žiadna
    // iná požiadavka (ani anonymná) nesmie meniť staging ani vracať súbory, kým zverejnenie beží. V jednom procese sa dá
    // zamknúť viackrát (počítadlo), uvoľní sa pri poslednom odomknutí alebo pri skončení procesu.
    private static $zamokH = null;
    private static int $hlbka = 0;

    /** $cakaj: čaká najviac 20 s (náhľad, uloženie konceptu); inak hneď vráti false, ak zámok drží iná požiadavka. */
    public static function zamkni(bool $cakaj): bool
    {
        if (self::$hlbka > 0) { self::$hlbka++; return true; }
        $h = Ulozisko::zamok(Nastavenie::d('zverejnenie.zamok'));
        for ($i = 0; !$h && $cakaj && $i < 100; $i++) { usleep(200000); $h = Ulozisko::zamok(Nastavenie::d('zverejnenie.zamok')); }
        if (!$h) return false;
        self::$zamokH = $h; self::$hlbka = 1;
        return true;
    }

    public static function odomkni(): void
    {
        if (self::$hlbka > 0 && --self::$hlbka === 0) { Ulozisko::odomkni(self::$zamokH); self::$zamokH = null; }
    }

    /** Pri každej požiadavke (aj neprihlásenej): dokončí prerušený zápis, ale len ak práve nebeží iné zverejnenie (inak
     *  nerobí nič). Čo oprava urobila, sa majiteľovi povie na najbližšej obrazovke po prihlásení (Zmena::oznam). */
    public static function obnovPrerusene(): void
    {
        $zurnal = Nastavenie::d('zurnal.json');
        if (is_file($zurnal) && self::zamkni(false)) {
            try { self::dokonciPrerusene(5, true); } finally { self::odomkni(); }
        }
        // zverejnenie spadlo až po zápise (web aj údaje sú už nové) a rozpracovaná zmena po ňom ostala: je na webe celá,
        // preto sa zmaže. Inak by správa hlásila „Nezverejnené“ a každú ďalšiu úpravu by odmietla.
        $k = self::koncept();
        if (!$k || ($k['zaklad'] ?? -1) === self::revizia() || is_file($zurnal) || !self::zamkni(false)) return;
        try {
            $k = self::koncept(); $zive = self::zive();
            if (!$k || is_file($zurnal) || ($k['zaklad'] ?? -1) === $zive['verzia']['revizia']) return;
            foreach (self::MENA as $m) if (($k['data'][$m] ?? null) !== $zive[$m]) return;
            @unlink(Nastavenie::d('koncept/navrh.json'));
            Ulozisko::zmazStrom(Nastavenie::d('staging')); @mkdir(Nastavenie::d('staging'), 0700);
            Dennik::zapis('zverejnenie-dokoncene', ['popis' => implode(', ', (array)($k['popis'] ?? []))]);
            self::zapisOznam('dokoncene');
        } finally { self::odomkni(); }
    }

    // ---------- oznam po automatickej oprave ----------
    // Prerušený zápis môže dokončiť hociktorá požiadavka (stačí prihlasovacia obrazovka), preto sa oznam ukladá do
    // priečinka údajov a majiteľ ho uvidí raz, na najbližšej obrazovke po prihlásení. Oznam „napoly“ ostáva, kým sa web
    // nepodarí vrátiť celý (kým existuje denník zápisu).
    const VETA_ZLYHALO = 'Zmena sa nepodarila zapísať. Web ostal bez zmeny. Skúste to znova; ak sa to opakuje, zavolajte programátora.';
    // nasledujúce tri vety sa ukazujú spolu s trvalým oznamom VETA_NEVRATENE (Ui::stranka), ktorý povie, čo to znamená a čo robiť
    const VETA_NAPOLY = 'Zmena sa nepodarila zapísať a web sa nepodarilo vrátiť celý.';
    const VETA_POCKAJ = 'Najprv sa musí web vrátiť celý do pôvodného stavu. Skúste to o chvíľu znova.';
    const VETA_NEVRATENE = 'Web sa po nepodarenom zverejnení ešte nepodarilo vrátiť celý: časť stránok môže ukazovať nový údaj a časť starý. Správa to skúša opraviť pri každom otvorení. Ak táto veta o pár minút neodíde, zavolajte programátora.';

    private static function zapisOznam(?string $druh, array $navyse = []): void
    {
        $f = Nastavenie::d('oznam.json');
        if ($druh === null) { if (is_file($f)) @unlink($f); return; }
        try { Ulozisko::zapisJson($f, ['druh' => $druh, 'cas' => time()] + $navyse); } catch (Throwable $e) { Dennik::chyba($e); }
    }

    /** Oznam po príprave starých stránok (Migracia): majiteľ ho uvidí raz, na najbližšej obrazovke. Oznam o prerušenom
     *  zverejnení, ktorý ešte nevidel, má prednosť (príprava beží len bez denníka zápisu, takže ide o jednorazový). */
    public static function oznamMigracie(string $druh, $vety): void
    {
        $o = Ulozisko::citajJson(Nastavenie::d('oznam.json'), []);
        if (isset($o['druh']) && $o['druh'] !== 'migracia') return;
        $vety = array_values(array_filter(is_array($vety) ? $vety : [$vety], fn($v) => is_string($v) && $v !== ''));
        // oznam predošlej vlny, ktorý majiteľ ešte nevidel: vety sa pridajú (každá raz), záverečná veta o webe ostane na
        // konci viet o tom, čo je nové (pred vetami o stránkach, ktoré ostali bez zmeny)
        $stare = isset($o['druh']) ? (is_array($o['vety'] ?? null) ? array_values(array_filter($o['vety'], 'is_string')) : (is_string($o['veta'] ?? null) ? [$o['veta']] : [])) : [];
        if ($stare) {
            $vsetky = array_values(array_unique(array_merge($stare, $vety)));
            // „Správa je aktualizovaná.“ raz: samostatná veta ďalšej vlny odpadne, keď ňou už oznam začína
            $uz = false;
            $vsetky = array_values(array_filter($vsetky, function ($v) use (&$uz) { $ma = str_starts_with($v, 'Správa je aktualizovaná.'); if ($ma && $uz && $v === 'Správa je aktualizovaná.') return false; $uz = $uz || $ma; return true; }));
            $zaver = array_values(array_intersect(array_reverse(Migracia::ZAVER), $vsetky));   // „Inak sa na webe nič nezmenilo.“ má prednosť
            $bez = array_values(array_filter($vsetky, fn($v) => !in_array($v, Migracia::ZAVER, true)));
            $zle = array_values(array_filter($bez, fn($v) => str_starts_with($v, 'Bez zmeny ')));
            $vety = array_merge(array_values(array_diff($bez, $zle)), $zaver ? [$zaver[0]] : [], $zle);
            if (($o['uroven'] ?? '') === 'var') $druh = 'var';
        }
        self::zapisOznam('migracia', ['uroven' => $druh, 'veta' => implode(' ', $vety), 'vety' => $vety]);
    }

    /** Web sa po nepodarenom zverejnení nepodarilo vrátiť celý a správa to ešte skúša (denník zápisu ostal). */
    public static function nevratene(): bool
    {
        return (Ulozisko::citajJson(Nastavenie::d('oznam.json'), [])['druh'] ?? '') === 'napoly' && is_file(Nastavenie::d('zurnal.json'));
    }

    /** Oznam pre prihláseného majiteľa: [druh hlášky (chyba, var, ok), veta] alebo null. Jednorazový oznam sa prečítaním zmaže. */
    public static function oznam(): ?array
    {
        $o = Ulozisko::citajJson(Nastavenie::d('oznam.json'), []);
        $druh = $o['druh'] ?? null;
        if ($druh === null) return null;
        if ($druh === 'napoly' && is_file(Nastavenie::d('zurnal.json'))) return ['chyba', self::VETA_NEVRATENE];
        self::zapisOznam(null);
        if ($druh === 'vratene') return ['var', 'Posledné zverejnenie sa nedokončilo. Web je celý v pôvodnom stave' . (self::koncept() ? ' a zmena čaká na zverejnenie. Ťuknite Pozrieť a zverejniť a zverejnite ju znova.' : '.')];
        if ($druh === 'dokoncene') return ['ok', 'Posledné zverejnenie sa prerušilo až po zápise na web. Zmena je na webe celá, netreba ju opakovať.'];
        if ($druh === 'migracia' && is_string($o['veta'] ?? null)) return [($o['uroven'] ?? '') === 'var' ? 'var' : 'ok', $o['veta']];
        return null;
    }

    /** Veta pri neočakávanej chybe (index.php): „Web sa nezmenil“ len vtedy, keď nie je rozpísané zverejnenie (denník
     *  zápisu) – pád počas zverejnenia mohol web zmeniť a správa ho vráti pri ďalšej požiadavke. */
    public static function vetaPriChybe(): string
    {
        if (Nastavenie::$data !== '' && is_file(Nastavenie::d('zurnal.json')))
            return 'Zverejnenie sa nedokončilo. Správa web vráti do pôvodného stavu pri ďalšom otvorení. Ak sa to opakuje, zavolajte programátora.';
        return 'Pri spracovaní nastala chyba. Web sa nezmenil. Skúste to znova; ak sa to opakuje, zavolajte programátora.';
    }

    // ---------- údaje ----------
    public static function zive(): array { return Nastavenie::dataWebu(); }

    /** Revízia živých údajov (číslo posledného zverejnenia). */
    public static function revizia(): int
    {
        return (int)(Ulozisko::citajJson(Nastavenie::d('data/verzia.json'), [])['revizia'] ?? 0);
    }

    public static function sKonstantami(array $D): array
    {
        $D['k'] = Nastavenie::konstanty();
        return $D;
    }

    public static function koncept(): ?array
    {
        $k = Ulozisko::citajJson(Nastavenie::d('koncept/navrh.json'));
        if (!is_array($k) || !is_array($k['data'] ?? null)) return $k;
        // rozpracovaná zmena zo staršej správy nemá súbory údajov, ktoré pribudli neskôr: platia terajšie (zverejnenie by
        // inak do nich zapísalo prázdnu hodnotu a správa by sa po ňom nedala otvoriť)
        foreach (self::NOVSIE as $m) if (!is_array($k['data'][$m] ?? null)) {
            $d = Ulozisko::citajJson(Nastavenie::d("data/$m.json"));
            $k['data'][$m] = is_array($d) ? $d : [];
        }
        return $k;
    }

    /** Odtlačok údajov (súbory MENA) bez ohľadu na poradie kľúčov. */
    public static function odtlacokDat(array $data): string
    {
        $d = [];
        foreach (self::MENA as $m) $d[$m] = Pomocne::zoradene($data[$m] ?? null);
        return hash('sha256', json_encode($d, JSON_UNESCAPED_UNICODE));
    }

    /** Rozpracovaná zmena mení údaje (bez ohľadu na poradie kľúčov a počítadlá verzií akcií a noviniek, ktoré rastú pri
     *  každom uložení formulára). Zmena, ktorá sa na stránkach webu neprejaví (dátum „Platí do“, úprava skrytej akcie),
     *  sa dá uložiť práve vtedy, keď údaje naozaj mení. */
    public static function menaUdaje(array $k): bool
    {
        $zive = self::zive();
        $bez = function ($d, string $m) {
            if (is_array($d) && ($m === 'akcie' || $m === 'novinky') && is_array($d[$m] ?? null))
                foreach ($d[$m] as $i => $x) if (is_array($x)) unset($d[$m][$i]['verzia']);
            return $d;
        };
        foreach (self::MENA as $m) if (!Pomocne::rovnake($bez($k['data'][$m] ?? null, $m), $bez($zive[$m] ?? null, $m))) return true;
        return false;
    }

    /** Pripravený náhľad nemení žiadny súbor webu: zverejnenie uloží len údaje (akcia_zverejnit podľa toho volí vetu). */
    public static function nahladLenUdaje(): bool
    {
        $man = Ulozisko::citajJson(Nastavenie::d('staging/navrh.json'));
        return is_array($man) && empty($man['subory']);
    }

    /** Pracovné údaje: koncept, ak je, inak živé údaje. Zapamätá si, z akého stavu úkon vychádza (zmeneneMedzitym). */
    public static function pracovne(): array
    {
        $k = self::koncept();
        $zive = self::zive();
        self::$precitane = self::odtlacokStavu($zive['verzia']['revizia'], $k);
        if ($k) { $k['data']['verzia'] = $zive['verzia']; return $k['data']; }
        return $zive;
    }

    // ---------- dve zariadenia naraz ----------
    // Úkon (formulár) vychádza zo stavu, ktorý ukazovala obrazovka: revízia živých údajov a rozpracovaná zmena. Keď ten
    // stav medzitým zmenilo iné zariadenie (uložilo inú úpravu, zverejnilo alebo zahodilo), uloženie by cudziu zmenu
    // potichu stratilo alebo vrátilo. Preto si stav nesie každý formulár (pole _z, Ui::csrf) aj úkon od chvíle, keď
    // pracovné údaje prečítal (spracovanie fotky trvá sekundy), a pod zámkom sa porovná s aktuálnym.
    private static ?string $zObrazovky = null;
    private static ?string $precitane = null;

    private static function odtlacokStavu($revizia, ?array $k): string
    {
        return (int)$revizia . '.' . ($k ? substr(self::odtlacokKonceptu($k), 0, 16) : '0');
    }

    /** Odtlačok stavu údajov pre formuláre. */
    public static function stavUdajov(): string
    {
        return self::odtlacokStavu(self::revizia(), self::koncept());
    }

    /** Stav, ktorý ukazovala obrazovka, z ktorej úkon prišiel (pole _z formulára; starší formulár bez poľa sa neporovnáva). */
    public static function zObrazovky($z): void
    {
        self::$zObrazovky = is_string($z) && preg_match('/^\d{1,9}\.[0-9a-f]{1,16}$/', $z) ? $z : null;
    }

    /** Volať pod zámkom: veta, ak sa stav zmenil od chvíle, keď ho videla obrazovka alebo prečítal úkon; inak null. */
    private static function zmeneneMedzitym($revizia, ?array $k, bool $ajPrecitane = true): ?string
    {
        $teraz = self::odtlacokStavu($revizia, $k);
        foreach ([self::$zObrazovky, $ajPrecitane ? self::$precitane : null] as $o) {
            if ($o === null || $o === $teraz) continue;
            return str_starts_with($o, (int)$revizia . '.') ? 'Medzitým sa zmeny, ktoré čakajú, upravili v inom okne alebo na inom zariadení.' : 'Medzitým niekto zverejnil inú zmenu.';
        }
        return null;
    }

    /** Po vlastnom uložení, zahodení alebo zverejnení platí nový stav (ďalší úkon tej istej požiadavky vychádza z neho). */
    private static function novyStav(): void
    {
        self::$zObrazovky = null; self::$precitane = null;
    }

    /** Uloží zmenu do konceptu (web sa nemení). Vráti null alebo vetu s chybou. */
    public static function ulozKoncept(array $data, string $popis, ?array $navrat = null, ?string $vracia = null): ?string
    {
        if (!self::zamkni(true)) return 'Práve sa ukladá iná zmena. Skúste to o chvíľu.';
        try { return self::ulozKonceptZamknuty($data, $popis, $navrat, $vracia); } finally { self::odomkni(); }
    }

    /** $vracia: číslo zverejnenia, ktoré táto zmena celá vracia (Vrátiť v Histórii). Platí, len kým sa zmena ďalej
     *  neupraví: ďalšie uloženie ho už nenesie. */
    private static function ulozKonceptZamknuty(array $data, string $popis, ?array $navrat, ?string $vracia = null): ?string
    {
        $zive = self::zive();
        $k = self::koncept();
        if ($k && ($k['zaklad'] ?? -1) !== $zive['verzia']['revizia']) return 'Medzitým niekto zverejnil inú zmenu. Zmeny, ktoré čakajú, zahoďte a urobte ich znova.';
        if ($k && $k['ucet'] !== Pristup::ucet() && time() - ($k['aktivita'] ?? 0) < 1200) return 'Na zmene práve pracuje ' . $k['ucet'] . '. Skúste to o chvíľu.';
        if ($e = self::zmeneneMedzitym($zive['verzia']['revizia'], $k)) return $e . ' Urobte úpravu znova.';
        $popisy = $k['popis'] ?? [];
        if (!in_array($popis, $popisy, true)) $popisy[] = $popis;
        $d = [];
        foreach (self::MENA as $m) $d[$m] = is_array($data[$m] ?? null) || !in_array($m, self::NOVSIE, true) ? $data[$m] : $zive[$m];
        Ulozisko::zapisJson(Nastavenie::d('koncept/navrh.json'), ['data' => $d, 'popis' => $popisy, 'zaklad' => $zive['verzia']['revizia'],
            'ucet' => Pristup::ucet(), 'cas' => $k['cas'] ?? time(), 'aktivita' => time(), 'navrat' => $navrat ?? ($k['navrat'] ?? null)]
            + ($vracia !== null && !$k ? ['vracia' => ['id' => $vracia, 'odtlacok' => self::odtlacokDat($d)]] : []));
        self::novyStav();
        Nahravky::potvrd();   // fotky a PDF vybrané k tejto úprave sú uložené: ich značky už neplatia
        Ulozisko::zmazStrom(Nastavenie::d('staging'));
        @mkdir(Nastavenie::d('staging'), 0700);
        return null;
    }

    /** S3: kam vedie Späť a „Späť k úprave“ z náhľadu: formulár, z ktorého zmena prišla (inak Domov). Kľúč z nesie kód
     *  obrazovky, z ktorej sa úprava otvorila (Ui::ODKIAL). */
    public static function navrat(?array $k): array
    {
        $n = $k['navrat'] ?? null;
        $povolene = ['hodiny', 'akcia', 'akcie', 'cennik', 'novinka', 'novinka-koniec', 'novinky', 'blok', 'galeria', 'texty', 'kontakt', 'historia', 'caste', 'otazka', 'doprava', 'katalog', 'google', 'casti', 'cast', 'foto',
                     'zmeny', 'viac', 'dalsie', 'fotky-pridat', 'kat', 'kat-vyrobok', 'kat-znacka', 'kat-pas', 'kat-texty'];
        if (!is_array($n) || !in_array($n[0] ?? '', $povolene, true)) return ['', []];
        $q = is_array($n[1] ?? null) ? array_filter($n[1], fn($v, $kl) => is_string($v) && (($kl === 'id' && preg_match('/^[a-z0-9-]{1,60}$/', $v)) || ($kl === 'b' && preg_match('/^[a-f0-9]{6}$/', $v))
                 || ($kl === 'cast' && preg_match('/^[a-z0-9-]{1,80}$/', $v)) || ($kl === 'p' && preg_match('#\A[a-z0-9][a-z0-9/-]*\.html\z#', $v))
                 || ($kl === 'm' && preg_match(Miesto::KLUC, $v)) || ($kl === 'foto' && preg_match(Miesto::ID_FOTKY, $v)) || ($kl === 'krok' && preg_match('/^[23]$/', $v))
                 || ($kl === 'otvor' && preg_match('/^[a-z]{1,10}$/', $v)) || ($kl === 'z' && isset(Ui::ODKIAL[$v]))
                 || ($kl === 'kat' && preg_match('/^k[0-9]{2,4}$/', $v)) || ($kl === 'v' && preg_match('/^v[a-f0-9]{6}$/', $v)) || ($kl === 'zn' && preg_match('/^z[a-f0-9]{6}$/', $v))), ARRAY_FILTER_USE_BOTH) : [];
        return [$n[0], $q];
    }

    public static function zahodKoncept(): ?string
    {
        if (!self::zamkni(true)) return 'Práve sa ukladá iná zmena. Skúste to o chvíľu.';
        try {
            $k = self::koncept();
            // zahodí sa len tá zmena, ktorú ukazovala obrazovka (nie úprava, ktorú medzitým pridalo iné zariadenie)
            if ($e = self::zmeneneMedzitym(self::revizia(), $k, false)) return $e . ' Pozrite si náhľad znova.';
            @unlink(Nastavenie::d('koncept/navrh.json'));
            self::novyStav();
            Ulozisko::zmazStrom(Nastavenie::d('staging'));
            @mkdir(Nastavenie::d('staging'), 0700);
            // fotky a PDF nahraté k zahodenej zmene zmiznú aj z webu: len nahrávky z času tejto zmeny (prvá vzniká tesne
            // pred ňou, preto rezerva 10 minút), na ktoré neodkazujú živé údaje ani žiadna záloha v Histórii
            $n = $k ? Subory::upratNepouzite((int)($k['cas'] ?? time()) - 600) : 0;
            Dennik::zapis('koncept-zahodeny', $n ? ['zmazane_nahravky' => $n] : []);
            return null;
        } finally { self::odomkni(); }
    }

    // ---------- súbory s oblasťami ----------
    /** Stránky, v ktorých sú oblasti: z oblasti.json (build.py), stránky akcií a noviniek z údajov a po príprave vlny 6
     *  stránky katalógu zo stromu (aj nové zo správy). Stránka katalógu, ktorá v strome nie je (odstránená v správe), sa
     *  už nevykresľuje; stránka katalógu bez obsahu v údajoch (príprava sa jej nepodarila) len vtedy, keď na webe je –
     *  z kostry by bola prázdna. */
    public static function subory(array $D): array
    {
        $s = array_keys(Ulozisko::citajJson(Nastavenie::w('sprava/kostry/oblasti.json'), []));
        foreach ($D['akcie']['akcie'] as $a) if ($a['stranka']) $s[] = $a['stranka'];
        foreach ($D['novinky']['novinky'] as $n) $s[] = $n['stranka'];
        if ($K = Vykreslenie::katalog($D)) {
            $vStrome = [];
            foreach ($K['stranky'] as $x) if (is_array($x) && is_string($x['cesta'] ?? null) && Vykreslenie::je_kat_podstranka($x['cesta'])
                && (is_array($x['bloky'] ?? null) || is_file(Nastavenie::w($x['cesta'])))) $vStrome[$x['cesta']] = true;
            $s = array_merge(array_filter($s, fn($p) => !Vykreslenie::je_kat_podstranka($p) || isset($vStrome[$p])), array_keys($vStrome));
        }
        $s = array_values(array_unique($s));
        sort($s, SORT_STRING);
        return $s;
    }

    /** Kostra novej stránky: akcia, novinka alebo stránka katalógu (sprava/kostry, vyrába build.py); v kostre katalógu sa
     *  predpona ciest @@PRE@@ nahradí podľa hĺbky stránky. */
    public static function kostra(string $p = 'akcie/x.html'): string
    {
        if (Vykreslenie::je_kat_podstranka($p)) return str_replace('@@PRE@@', str_repeat('../', substr_count($p, '/')), (string)file_get_contents(Nastavenie::w('sprava/kostry/katalog.html')));
        return file_get_contents(Nastavenie::w(str_starts_with($p, 'novinky/') ? 'sprava/kostry/novinka.html' : 'sprava/kostry/akcia.html'));
    }

    /** Stránka, ktorú správa vytvorila z kostry (nie je v oblasti.json z balíka): akcia, novinka alebo nová stránka katalógu. */
    public static function zKostry(string $p): bool
    {
        return self::spravovana($p) || Vykreslenie::je_kat_podstranka($p);
    }

    /** Stránka, ktorú celú vyrába správa (akcia, novinka); nie prehľad akcií a noviniek. */
    public static function spravovana(string $p): bool
    {
        return (str_starts_with($p, 'akcie/') && $p !== 'akcie/index.html') || (str_starts_with($p, 'novinky/') && $p !== 'novinky/index.html');
    }

    /** Nový obsah stránky z údajov (pre neexistujúcu stránku akcie alebo novinky z kostry). */
    public static function vykresliSubor(string $p, array $DK, ?string $sucasny): string
    {
        if ($sucasny === null) {
            // stránka katalógu, ktorú zverejnenie zmazalo a teraz sa vracia (Vrátiť): základ je jej súbor zo zálohy, takže
            // je do bajtu ako pred zmazaním (aj mimo oblastí, s koncami riadkov webu); oblasti sa vykreslia z údajov
            if (Vykreslenie::je_kat_podstranka($p) && ($z = self::zmazanaKopia($p)) !== null) return Vykreslenie::prepis($z, $p, $DK);
            $t = str_replace('@@ADRESA@@', $DK['k']['domena'] . $p, self::kostra($p));
            // kostru vyrobil build.py s kontaktom z času balíka; po zmene telefónu alebo e-mailu v správe má mať nová
            // stránka (lišta, päta, tlačidlá mimo oblastí) už nový kontakt
            if ($pary = self::paryBalika($DK['firma'])) $t = Kontakt::nahrad($t, $pary);
            return Vykreslenie::prepis($t, $p, $DK);
        }
        return Vykreslenie::prepis($sucasny, $p, $DK);
    }

    /** Dvojice [staré, nové] z kontaktu, s akým vznikol balík (sprava/semeno), na kontakt v údajoch $firma. Stránky
     *  z balíka majú telefón a e-mail aj mimo označených oblastí (lišta, päta, tlačidlá, texty pre Google): keď niekto
     *  nahrá na hosting balík so starým číslom, je tam znova, hoci údaje správy už majú nové. Prázdne, kým sa kontakt
     *  od balíka nezmenil. */
    private static function paryBalika(array $firma): array
    {
        $sem = Ulozisko::citajJson(Nastavenie::w('sprava/semeno/firma.json')) ?? Ulozisko::citajJson(Nastavenie::w('data/firma.json'));
        return is_array($sem) ? Kontakt::pary($sem, $firma) : [];
    }

    /** Kontrola webu proti živým údajom (kontrola prostredia, zmena zvonka). */
    public static function stavWebu(): array
    {
        $D = self::sKonstantami(self::zive());
        $ocak = Ulozisko::citajJson(Nastavenie::w('sprava/kostry/oblasti.json'), []);
        $chyb = []; $rozd = []; $n = 0;
        foreach (self::subory($D) as $p) {
            $f = Nastavenie::w($p);
            if (!is_file($f)) { $chyb[] = $p; continue; }
            $t = file_get_contents($f);
            $ids = array_column(Vykreslenie::oblasti_v($t), 0);
            $n += count($ids);
            if (isset($ocak[$p]) && $ids !== Migracia::ocakavane($ocak[$p], $t, $p)) $chyb[] = $p;
            if (Vykreslenie::prepis($t, $p, $D) !== $t) $rozd[] = $p;
        }
        // kontakt z balíka mimo oblastí (lišta, päta, tlačidlá): po nahratí balíka so starým telefónom alebo e-mailom
        // sa stránky líšia od údajov, aj keď oblasti sedia
        if ($pary = self::paryBalika($D['firma'])) foreach (Kontakt::subory() as $p) {
            if (!str_ends_with($p, '.html') || in_array($p, $rozd, true)) continue;
            $t = (string)@file_get_contents(Nastavenie::w($p));
            if (Kontakt::nahradMimoOblasti($t, $pary) !== $t) $rozd[] = $p;
        }
        return ['oblasti' => $n, 'chybajuce' => $chyb, 'rozdielne' => $rozd];
    }

    // ---------- náhľad ----------
    /** Pripraví zmenu do stagingu; vráti ['zmenene', 'nove', 'chyby', 'varovania']. */
    public static function priprav(): array
    {
        if (!self::zamkni(true)) return ['zmenene' => [], 'nove' => [], 'zmazane' => [], 'chyby' => ['Práve sa ukladá iná zmena. Obnovte náhľad o chvíľu.'], 'varovania' => []];
        try { return self::pripravZamknuty(); } finally { self::odomkni(); }
    }

    private static function pripravZamknuty(): array
    {
        $k = self::koncept();
        if (!$k) return ['zmenene' => [], 'nove' => [], 'zmazane' => [], 'chyby' => ['Nie je čo zverejniť.'], 'varovania' => []];
        $D = $k['data'];
        $DK = self::sKonstantami($D);
        $vystup = [];   // cesta => obsah
        $nove = [];
        foreach (self::subory($D) as $p) {
            $f = Nastavenie::w($p);
            $sucasny = is_file($f) ? file_get_contents($f) : null;
            $novy = self::vykresliSubor($p, $DK, $sucasny);
            if ($novy !== $sucasny) { $vystup[$p] = $novy; if ($sucasny === null) $nove[] = $p; }
        }
        // odstránené stránky katalógu (etapa 4b): v strome živých údajov sú, v strome zmeny nie, súbor na webe je
        $zmazane = self::zmazaneStranky(self::zive(), $D);
        // zmena telefónu alebo e-mailu: staré podoby sa nahradia vo všetkých verejných textových súboroch (Kontakt.php).
        // Pri každom zverejnení sa mimo označených oblastí nahradí aj kontakt z balíka, ak je iný než v údajoch
        // (paryBalika); index hľadania a mapa webu sa skladajú z už opravených stránok nižšie.
        $pary = Kontakt::pary(self::zive()['firma'], $D['firma']);
        $balik = self::paryBalika($D['firma']);
        if ($pary || $balik) foreach (Kontakt::subory() as $p) {
            $t = $vystup[$p] ?? (string)file_get_contents(Nastavenie::w($p));
            $n = $pary ? Kontakt::nahrad($t, $pary) : $t;
            if ($balik && $p !== 'assets/index.json' && $p !== 'sitemap.xml') $n = Kontakt::nahradMimoOblasti($n, $balik);
            if ($n !== $t) $vystup[$p] = $n;
        }
        // znalosti asistenta (ak je na hostingu): odpovede na časté otázky a hodiny z tých istých údajov ako web
        foreach (array_merge(Vykreslenie::ASISTENT_OTAZKY, [Vykreslenie::ASISTENT_ZNALOSTI], Vykreslenie::ASISTENT_JS) as $p) {
            if (!isset($vystup[$p]) && !is_file(Nastavenie::w($p))) continue;
            $t = $vystup[$p] ?? (string)file_get_contents(Nastavenie::w($p));
            try { $n = str_ends_with($p, '.md') ? Vykreslenie::asistent_znalosti($DK, $t) : (str_ends_with($p, '.js') ? Vykreslenie::asistent_js($DK, $t) : Vykreslenie::asistent_otazky($DK, $t)); }
            catch (Throwable $e) { Dennik::chyba($e); continue; }
            // rozdiel len v znakoch CR (súbor nahratý cez FTP s koncami CRLF) nie je zmena; znova zložený JSON dostane konce riadkov súboru
            $zivy = is_file(Nastavenie::w($p)) ? (string)file_get_contents(Nastavenie::w($p)) : null;
            if ($zivy === null) $vystup[$p] = $n;
            elseif (Pomocne::bezCr($n) !== Pomocne::bezCr($zivy)) $vystup[$p] = str_ends_with($p, '.json') ? Pomocne::konceAko($n, $zivy) : $n;
            else unset($vystup[$p]);
        }
        // index hľadania a sitemap z celého webu (staging + živé súbory)
        $citaj = fn($p) => $vystup[$p] ?? (is_file(Nastavenie::w($p)) ? file_get_contents(Nastavenie::w($p)) : '');
        $domena = $DK['k']['domena'];
        $sm = Sitemap::nacitaj((string)@file_get_contents(Nastavenie::w('sitemap.xml')), $domena);
        $dnes = (new DateTime('now', new DateTimeZone('Europe/Bratislava')))->format('Y-m-d');
        $stranky = self::strankyWebu($D, $sm, $dnes);
        foreach (array_keys($vystup) as $p) if (isset($stranky[$p])) $stranky[$p] = $dnes;
        // index a sitemap sa skladajú celé: súbor, ktorý sa líši len koncami riadkov (CRLF po nahratí cez FTP), sa neprepíše;
        // zmenený si svoje konce riadkov nechá, takže sa v ňom zmení len to, čo sa naozaj zmenilo (napr. dátum jednej stránky)
        $index = self::index(array_keys($stranky), $citaj, self::kHladania($DK));
        $zivy = (string)@file_get_contents(Nastavenie::w('assets/index.json'));
        if (Pomocne::bezCr($index) !== Pomocne::bezCr($zivy)) $vystup['assets/index.json'] = Pomocne::konceAko($index, $zivy);
        $smx = Sitemap::zostav($stranky, $domena);
        $zivy = (string)@file_get_contents(Nastavenie::w('sitemap.xml'));
        if (Pomocne::bezCr($smx) !== Pomocne::bezCr($zivy)) $vystup['sitemap.xml'] = Pomocne::konceAko($smx, $zivy);
        [$chyby, $varovania] = Kontrola::vystup($vystup, $nove, $citaj, $DK, $zmazane);
        if (self::nevratene()) $chyby[] = self::VETA_POCKAJ;   // predošlý zápis sa ešte nepodarilo vrátiť celý
        // staging
        $st = Nastavenie::d('staging');
        Ulozisko::zmazStrom($st); @mkdir($st, 0700);
        $man = ['cas' => time(), 'subory' => [], 'koncept' => self::odtlacokKonceptu($k)];
        foreach ($vystup as $p => $t) {
            Ulozisko::zapis("$st/w/$p", $t);
            $f = Nastavenie::w($p);
            $man['subory'][$p] = ['pred' => is_file($f) ? hash_file('sha256', $f) : null, 'po' => hash('sha256', $t)];
        }
        foreach ($zmazane as $p) $man['subory'][$p] = ['pred' => hash_file('sha256', Nastavenie::w($p)), 'po' => null, 'zmazat' => true];
        $man['data_pred'] = [];
        foreach (self::MENA as $m) $man['data_pred'][$m] = hash_file('sha256', Nastavenie::d("data/$m.json"));
        $man['chyby'] = $chyby;
        Ulozisko::zapisJson("$st/navrh.json", $man);
        return ['zmenene' => array_merge(array_keys($vystup), $zmazane), 'nove' => $nove, 'zmazane' => $zmazane, 'chyby' => $chyby, 'varovania' => $varovania];
    }

    /** Stránky katalógu, ktoré zmena odstraňuje: v strome $A (živé údaje) sú, v strome $B nie, a ich súbor na webe je. */
    public static function zmazaneStranky(array $A, array $B): array
    {
        $KA = Vykreslenie::katalog($A); $KB = Vykreslenie::katalog($B);
        if (!$KA || !$KB) return [];
        $ostava = array_flip(array_column($KB['stranky'], 'cesta'));
        $von = [];
        foreach ($KA['stranky'] as $x) {
            $p = is_array($x) && is_string($x['cesta'] ?? null) ? $x['cesta'] : '';
            if ($p !== '' && Vykreslenie::je_kat_podstranka($p) && !isset($ostava[$p]) && preg_match('#\Akatalog/[a-z0-9/-]+\.html\z#', $p) && is_file(Nastavenie::w($p))) $von[] = $p;
        }
        sort($von, SORT_STRING);
        return $von;
    }

    /** Obsah stránky, ktorú zmazalo niektoré zverejnenie, z jeho zálohy (najnovšie zmazanie), alebo null. */
    public static function zmazanaKopia(string $p): ?string
    {
        foreach (self::zalohy() as $m) {
            if (empty($m['subory']['w:' . $p]['zmazat'])) continue;
            $f = self::suborZalohy((string)$m['id'], 'w:' . $p);
            $t = $f !== null ? @file_get_contents($f) : false;
            if (is_string($t) && hash('sha256', $t) === ($m['subory']['w:' . $p]['pred'] ?? '')) return $t;
        }
        return null;
    }

    /** Odtlačok konceptu: zverejní sa len ten koncept, z ktorého bol pripravený náhľad. */
    private static function odtlacokKonceptu(array $k): string
    {
        return hash('sha256', json_encode([$k['data'], $k['popis'], $k['zaklad'] ?? null], JSON_UNESCAPED_UNICODE));
    }

    /** Stránky webu pre index hľadania a sitemap: cesta => dátum zo sitemap (nová stránka akcie, novinky či katalógu dostane
     *  $dnes). Po príprave vlny 6 sú stránky katalógu zo stromu: skrytá (aj v skrytom podstrome) a odstránená tam nie je
     *  (to isté ako verejne_stranky v build.py). */
    private static function strankyWebu(array $D, array $sm, string $dnes): array
    {
        $stranky = [];
        $K = Vykreslenie::katalog($D);
        foreach ($sm as $p => $d) if (!self::spravovana($p) && !($K && Vykreslenie::je_kat_podstranka($p))) $stranky[$p] = $d;
        if ($K) {
            $sk = Vykreslenie::kat_skryte($D);
            foreach ($K['stranky'] as $x) {
                $p = is_array($x) && is_string($x['cesta'] ?? null) ? $x['cesta'] : null;
                if ($p === null || isset($sk[$p]) || !Vykreslenie::je_kat_podstranka($p)) continue;
                if (is_array($x['bloky'] ?? null) || isset($sm[$p])) $stranky[$p] = $sm[$p] ?? $dnes;   // nepripravená len tá, ktorá je v sitemap
            }
        }
        foreach ($D['akcie']['akcie'] as $a) if ($a['stranka'] && $a['viditelna']) $stranky[$a['stranka']] = $sm[$a['stranka']] ?? $dnes;
        foreach ($D['novinky']['novinky'] as $n) if ($n['viditelna']) $stranky[$n['stranka']] = $sm[$n['stranka']] ?? $dnes;
        return $stranky;
    }

    /** Index hľadania po príprave starých stránok ($citaj: nový obsah stránky podľa cesty), alebo null, keď je rovnaký
     *  ako na webe (aj keď sa líši len koncami riadkov) alebo keď index na webe nie je. */
    public static function indexPoPriprave(array $DK, callable $citaj): ?string
    {
        $zivy = @file_get_contents(Nastavenie::w('assets/index.json'));
        if (!is_string($zivy)) return null;
        $sm = Sitemap::nacitaj((string)@file_get_contents(Nastavenie::w('sitemap.xml')), $DK['k']['domena']);
        $index = self::index(array_keys(self::strankyWebu($DK, $sm, '')), $citaj, self::kHladania($DK));
        return Pomocne::bezCr($index) === Pomocne::bezCr($zivy) ? null : Pomocne::konceAko($index, $zivy);
    }

    /** Konštanty pre index hľadania: kategória stránky katalógu podľa stromu v údajoch (premenovaná kategória sa
     *  v hľadaní ukáže s novým názvom; build.py ju berie z toho istého stromu). */
    private static function kHladania(array $DK): array
    {
        $K = $DK['k'];
        foreach (Vykreslenie::katalog($DK)['stranky'] ?? [] as $x)
            $K['hladanie'][$x['cesta']] = ['k' => (string)Vykreslenie::kat_rad($DK, $x)[0]['menu'], 'ponuka' => (string)($K['hladanie'][$x['cesta']]['ponuka'] ?? '')];
        return $K;
    }

    private static function index(array $stranky, callable $citaj, array $K): string
    {
        sort($stranky, SORT_STRING);
        $idx = [];
        foreach ($stranky as $p) {
            if ($p === 'index.html') continue;
            $idx[] = Hladanie::zaznamZTextu($p, $citaj($p), $K);
        }
        return Typografia::opravy(Pomocne::jsonPy($idx, true));
    }

    public static function stagingSubor(string $p): ?string
    {
        $man = Ulozisko::citajJson(Nastavenie::d('staging/navrh.json'));
        if (!$man || !isset($man['subory'][$p])) return null;
        $f = Nastavenie::d('staging/w/' . $p);
        return is_file($f) ? file_get_contents($f) : null;
    }

    // ---------- zverejnenie ----------
    /** Číslo záznamu posledného zverejnenia v tejto požiadavke (hláška po zverejnení ním ponúkne „Vrátiť túto zmenu“). */
    public static ?string $zverejnene = null;

    /** Stránky, ktoré zmení náhľad pripravený pre terajšie zmeny, ktoré čakajú; null, keď náhľad pripravený nie je
     *  (alebo je z iného stavu zmien). Zmeny podľa toho vymenujú stránky bez novej prípravy. */
    public static function pripraveneStranky(): ?array
    {
        $k = self::koncept();
        $man = Ulozisko::citajJson(Nastavenie::d('staging/navrh.json'));
        if (!$k || !is_array($man) || !is_array($man['subory'] ?? null) || ($man['koncept'] ?? '') !== self::odtlacokKonceptu($k)) return null;
        return array_keys($man['subory']);
    }

    /** Zverejní pripravený náhľad. Vráti null alebo vetu s chybou; veta povie pravdu o tom, či web ostal bez zmeny. */
    public static function zverejni(): ?string
    {
        if (!self::zamkni(false)) return 'Práve sa ukladá iná zmena. Skúste to o chvíľu.';
        try {
            // predošlý zápis, ktorý sa nepodarilo vrátiť celý, sa najprv skúsi vrátiť; kým to nejde, nič nové sa nezapíše
            if (self::dokonciPrerusene() === false) return self::VETA_POCKAJ;
            $k = self::koncept();
            $man = Ulozisko::citajJson(Nastavenie::d('staging/navrh.json'));
            if (!$k || !$man) return 'Najprv si pozrite náhľad.';
            if (($man['koncept'] ?? '') !== self::odtlacokKonceptu($k)) return 'Zmena sa po náhľade upravila. Pozrite si náhľad znova.';
            if (!empty($man['chyby'])) return 'Zmena má chyby, ktoré treba opraviť (pozrite náhľad).';
            $zive = self::zive();
            if (($k['zaklad'] ?? -1) !== $zive['verzia']['revizia']) return 'Medzitým niekto zverejnil inú zmenu. Zmeny, ktoré čakajú, zahoďte a urobte ich znova.';
            // zverejní sa len tá zmena, ktorú ukazoval náhľad (nie úprava, ktorú medzitým pridalo iné zariadenie)
            if (self::zmeneneMedzitym($zive['verzia']['revizia'], $k, false)) return 'Zmena sa po náhľade upravila. Pozrite si náhľad znova.';
            foreach ($man['subory'] as $p => $h) {
                $f = Nastavenie::w($p);
                $teraz = is_file($f) ? hash_file('sha256', $f) : null;
                if ($teraz !== $h['pred']) return 'Medzitým sa web zmenil. Pozrite si náhľad znova.';
            }
            foreach (self::MENA as $m) if (hash_file('sha256', Nastavenie::d("data/$m.json")) !== ($man['data_pred'][$m] ?? '')) return 'Medzitým sa zmenili údaje. Pozrite si náhľad znova.';
            // ciele: súbory webu + údaje
            $ciele = [];
            foreach ($man['subory'] as $p => $h) {
                // odstránená stránka katalógu: súbor sa zmaže (so zálohou)
                if (!empty($h['zmazat'])) { $ciele['w:' . $p] = ['ciel' => Nastavenie::w($p), 'obsah' => '', 'zmazat' => true]; continue; }
                // obsah zo stagingu musí byť presne ten z náhľadu (odtlačok z manifestu), inak sa nič nezapíše
                $obsah = is_file(Nastavenie::d('staging/w/' . $p)) ? @file_get_contents(Nastavenie::d('staging/w/' . $p)) : false;
                if (!is_string($obsah) || !hash_equals((string)$h['po'], hash('sha256', $obsah))) return 'Náhľad sa medzitým zmenil. Pozrite si náhľad znova.';
                $ciele['w:' . $p] = ['ciel' => Nastavenie::w($p), 'obsah' => $obsah];
            }
            $nova = $k['data'];
            $nova['verzia'] = $zive['verzia'];
            $nova['verzia']['revizia'] = $zive['verzia']['revizia'] + 1;
            foreach (array_merge(self::MENA, ['verzia']) as $m)
                $ciele['d:data/' . $m . '.json'] = ['ciel' => Nastavenie::d("data/$m.json"), 'obsah' => self::jsonUdajov($nova[$m])];
            $zmeny = [];
            try { $zmeny = Rozdiel::vety($zive, $k['data']); } catch (Throwable $e) { Dennik::chyba($e); }
            // vrátenie staršieho zverejnenia bez ďalších úprav (Zmena::vratit): záznam si pamätá, ktoré zverejnenie vracia
            $vracia = is_array($k['vracia'] ?? null) && ($k['vracia']['odtlacok'] ?? '') === self::odtlacokDat($k['data']) && is_string($k['vracia']['id'] ?? null) ? ['vracia' => $k['vracia']['id']] : [];
            if ($e = self::zapisCiele($ciele, ['popis' => $k['popis'], 'zmeny' => $zmeny] + $vracia, $id)) return $e;
            self::$zverejnene = is_string($id) ? $id : null;
            @unlink(Nastavenie::d('koncept/navrh.json'));
            self::novyStav();
            Ulozisko::zmazStrom(Nastavenie::d('staging')); @mkdir(Nastavenie::d('staging'), 0700);
            self::zapisOznam(null);
            Dennik::zapis('zverejnenie', ['popis' => implode(', ', $k['popis']), 'zaloha' => $id, 'suborov' => count($man['subory'])]);
            return null;
        } finally {
            self::odomkni();
        }
    }

    /** Súbor údajov tak, ako ho zapisuje zverejnenie (aj príprava starých stránok). */
    public static function jsonUdajov($d): string
    {
        return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    }

    /** Jadro zverejnenia (volať pod zámkom): záloha do Histórie, denník prerušeného zápisu, dočasné súbory vedľa cieľov,
     *  premenovanie, overenie a potvrdenie. $ciele: kľúč (w:<stránka> alebo d:data/<meno>.json) => ['ciel', 'obsah'];
     *  $man: popis, zmeny a voliteľne druh (migracia, migracia-vratenie), vlna (číslo vlny prípravy) a vracia (číslo
     *  záznamu, ktorý tento záznam celý vracia) pre záznam Histórie. Používa ho zverejnenie,
     *  príprava starých stránok aj jej vrátenie (Migracia). Vráti null alebo vetu, ktorá povie pravdu o stave webu;
     *  $id dostane číslo zálohy. */
    public static function zapisCiele(array $ciele, array $man, ?string &$id = null): ?string
    {
        $spolu = array_sum(array_map(fn($c) => strlen($c['obsah']), $ciele));
        $volne = @disk_free_space(Nastavenie::d());
        if ($volne !== false && $volne < 3 * $spolu + (5 << 20)) return 'Na hostingu je málo miesta. Zmena sa nezverejnila.';
        // záloha
        $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        $zd = Nastavenie::d('zalohy/' . $id);
        @mkdir($zd . '/subory', 0700, true);
        // 'potvrdenie': záloha je záznamom Histórie až vtedy, keď sa zverejnenie dokončí (zalohaPlati); pokus, ktorý
        // zlyhal alebo ho prerušil pád, v Histórii nikdy nie je
        $zman = ['id' => $id, 'cas' => time(), 'poradie' => microtime(true), 'ucet' => Pristup::ucet(), 'popis' => $man['popis'], 'zmeny' => $man['zmeny'] ?? [],
                 'potvrdenie' => true, 'subory' => []] + (isset($man['druh']) ? ['druh' => $man['druh']] : [])
              + (isset($man['vlna']) ? ['vlna' => (int)$man['vlna']] : []) + (is_string($man['vracia'] ?? null) ? ['vracia' => $man['vracia']] : []);
        foreach ($ciele as $kl => $c) {
            $mal = is_file($c['ciel']);
            if ($mal && !@copy($c['ciel'], $zd . '/subory/' . self::bezpecneMeno($kl))) { Ulozisko::zmazStrom($zd); return 'Záloha sa nepodarila. Zmena sa nezverejnila.'; }
            // cieľ 'zmazat' (odstránená stránka katalógu): po zápise súbor nie je; záloha ho má celý (Vrátiť ho vráti)
            $zman['subory'][$kl] = ['novy' => !$mal, 'pred' => $mal ? hash_file('sha256', $c['ciel']) : null, 'po' => !empty($c['zmazat']) ? null : hash('sha256', $c['obsah'])] + (!empty($c['zmazat']) ? ['zmazat' => true] : []);
        }
        // denník prerušeného zápisu a dočasné súbory vedľa cieľov
        $zurnal = ['zaloha' => $id, 'ciele' => []];
        foreach ($ciele as $kl => &$c) {
            $c['tmp'] = !empty($c['zmazat']) ? null : $c['ciel'] . '.tmp-' . bin2hex(random_bytes(6));
            $zurnal['ciele'][$kl] = ['ciel' => $c['ciel'], 'tmp' => $c['tmp']];
        }
        unset($c);
        try {
            Ulozisko::zapisJson($zd . '/manifest.json', $zman);
            Ulozisko::zapisJson(Nastavenie::d('zurnal.json'), $zurnal);
        } catch (Throwable $e) {   // denník zápisu nevznikol, na web sa ešte nič nezapísalo
            Dennik::chyba($e);
            Ulozisko::zmazStrom($zd);
            Dennik::zapis('zverejnenie-zlyhalo', ['zaloha' => $id, 'dovod' => 'denník zápisu']);
            return self::VETA_ZLYHALO;
        }
        try {
            foreach ($ciele as $c) {
                if (!empty($c['zmazat'])) continue;
                if (!is_dir(dirname($c['ciel'])) && !@mkdir(dirname($c['ciel']), 0755, true)) throw new RuntimeException('priečinok');
                if (@file_put_contents($c['tmp'], $c['obsah'], LOCK_EX) !== strlen($c['obsah'])) throw new RuntimeException('zápis');
            }
            Ulozisko::resetPocitadla();
            foreach ($ciele as $c) if (empty($c['zmazat'])) Ulozisko::premenuj($c['tmp'], $c['ciel']);
            foreach ($ciele as $c) if (!empty($c['zmazat'])) self::zmazSubor($c['ciel']);
            foreach ($ciele as $kl => $c) {
                clearstatcache(true, $c['ciel']);
                if (!empty($c['zmazat']) ? file_exists($c['ciel']) : hash_file('sha256', $c['ciel']) !== $zman['subory'][$kl]['po']) throw new RuntimeException('overenie');
            }
        } catch (Throwable $e) {
            Dennik::chyba($e);
            return self::poZlyhani($id, []);
        }
        // Potvrdenie až po overení a jedným krokom: denník zápisu sa presunie do priečinka zálohy. Tým zmizne (ďalšia
        // požiadavka už nič nevracia) a záloha sa zároveň stane záznamom Histórie. „Hotovo“ len vtedy, keď sa to
        // naozaj podarilo; inak sa zmena vráti. Pád po tomto kroku nechá len rozpracovanú zmenu, ktorá už je na webe –
        // ďalšia požiadavka ju spozná a uprace (obnovPrerusene).
        if (!self::potvrd($zd)) return self::poZlyhani($id, ['dovod' => 'zurnal']);
        return null;
    }

    /** Zmaže súbor (cieľ 'zmazat'); na Windows, kde ho práve drží iný proces, s opakovaním ako Ulozisko::premenuj. */
    private static function zmazSubor(string $f): void
    {
        for ($i = 0; $i < 5; $i++) {
            if ($i > 0) usleep(Ulozisko::$cakanie);
            clearstatcache(true, $f);
            if (!file_exists($f)) return;
            if (!Ulozisko::zamknuty($f)) @unlink($f);
        }
        clearstatcache(true, $f);
        if (file_exists($f)) throw new RuntimeException('zmazanie');
    }

    /** Záloha súboru v zázname Histórie (kópia pred zmenou), alebo null. */
    public static function suborZalohy(string $id, string $kl): ?string
    {
        if (!preg_match(self::ID_ZALOHY, $id)) return null;
        $f = Nastavenie::d('zalohy/' . $id . '/subory/' . self::bezpecneMeno($kl));
        return is_file($f) ? $f : null;
    }

    private static function bezpecneMeno(string $kl): string
    {
        return str_replace(['/', ':'], ['__', '_'], $kl);
    }

    /** Zápis zlyhal: súbory sa vrátia zo zálohy a majiteľ dostane pravdivú vetu – „Web ostal bez zmeny“ len vtedy, keď
     *  je každý súbor overený proti stavu pred zmenou. */
    private static function poZlyhani(string $id, array $podrobnosti): string
    {
        $vratene = self::dokonciPrerusene() === true;
        Dennik::zapis('zverejnenie-zlyhalo', ['zaloha' => $id] + $podrobnosti + ($vratene ? [] : ['web' => 'nevrátený celý']));
        return $vratene ? self::VETA_ZLYHALO : self::VETA_NAPOLY;
    }

    /** Potvrdenie zverejnenia: presun denníka zápisu do priečinka zálohy (na Windows s opakovaním). */
    private static function potvrd(string $zd): bool
    {
        $z = Nastavenie::d('zurnal.json');
        for ($i = 0; $i < 5; $i++) {
            if (!Ulozisko::zamknuty($z) && @rename($z, $zd . '/zurnal.json')) return true;
            clearstatcache(true, $z);
            if (!is_file($z)) { @file_put_contents($zd . '/zurnal.json', "{}\n"); return true; }
            usleep(Ulozisko::$cakanie);
        }
        return false;
    }

    /** Záloha je záznamom Histórie: zverejnenie sa dokončilo (v jej priečinku je presunutý denník zápisu). Záloha zo
     *  staršej verzie správy pole 'potvrdenie' nemá a platí vždy. */
    private static function zalohaPlati(array $man, string $zd): bool
    {
        return empty($man['potvrdenie']) || is_file($zd . '/zurnal.json');
    }

    /** Ak zápis prerušilo zlyhanie alebo pád, vráti súbory zo zálohy a každý overí proti odtlačku „pred“. Volať len pod
     *  zámkom (zverejni, obnovPrerusene). Vráti null, ak nie je čo vracať; true, keď je celý web aj údaje overene v stave
     *  pred zmenou (až vtedy sa denník zápisu zmaže); false, keď sa niektorý súbor vrátiť nepodarilo – denník ostáva,
     *  ďalšia požiadavka to skúsi znova a majiteľ vidí oznam, že web môže byť napoly zmenený.
     *  $cakania: koľkokrát najviac sa spolu čaká na súbor, ktorý práve drží iný proces (Windows).
     *  $oznam: po úspešnom vrátení uložiť majiteľovi oznam, čo sa stalo (vrátenie mimo jeho zverejnenia, obnovPrerusene). */
    public static function dokonciPrerusene(int $cakania = 10, bool $oznam = false): ?bool
    {
        $z = Ulozisko::citajJson(Nastavenie::d('zurnal.json'));
        if (!$z) return null;
        $id = basename((string)($z['zaloha'] ?? ''));
        $zd = Nastavenie::d('zalohy/' . $id);
        $man = preg_match(self::ID_ZALOHY, $id) ? Ulozisko::citajJson($zd . '/manifest.json') : null;
        $zle = [];
        if (!is_array($man) || !is_array($man['subory'] ?? null)) $zle[] = 'záloha sa nedá prečítať';
        else foreach ((array)($z['ciele'] ?? []) as $kl => $c) {
            $ciel = self::cielZKluca((string)$kl);
            if ($ciel === null) continue;
            if (is_string($c['tmp'] ?? null)) @unlink($c['tmp']);
            self::zmazZvysky($ciel);
            $info = $man['subory'][$kl] ?? null;
            if (!$info) continue;
            if (!self::vratSubor($ciel, $info, $zd . '/subory/' . self::bezpecneMeno((string)$kl), $cakania)) $zle[] = $kl;
        }
        if ($zle) {
            if (!self::nevratene()) {
                Dennik::zapis('obnova-neuplna', ['zaloha' => $id, 'nevratene' => array_slice($zle, 0, 20)]);
                self::zapisOznam('napoly');
            }
            return false;
        }
        self::zapisOznam($oznam ? 'vratene' : null);   // pred zmazaním denníka: pád medzi tým oznam nestratí
        @unlink(Nastavenie::d('zurnal.json'));
        // záloha pokusu, ktorý sa nezverejnil, do Histórie nepatrí (ani pokus prerušený ešte v staršej verzii správy:
        // denník zápisu existoval, zverejnenie sa teda nedokončilo); potvrdená záloha ostáva
        if (!is_file($zd . '/zurnal.json')) Ulozisko::zmazStrom($zd);
        Dennik::zapis('obnova-po-preruseni', ['zaloha' => $z['zaloha']]);
        return true;
    }

    /** Vráti jeden súbor do stavu pred zmenou a overí ho: nový súbor zmaže, zmenený nahradí kópiou zo zálohy (dočasný
     *  súbor → premenovanie, s opakovaním ako Ulozisko::premenuj). True len vtedy, keď je výsledok overený. */
    private static function vratSubor(string $ciel, array $info, string $zal, int &$cakania): bool
    {
        for ($i = 0; $i < 5; $i++) {
            if ($i > 0) {
                if ($cakania <= 0) return false;
                $cakania--;
                usleep(Ulozisko::$cakanie);
            }
            clearstatcache(true, $ciel);
            if (!empty($info['novy'])) {   // pred zmenou neexistoval
                if (!file_exists($ciel)) return true;
                if (!Ulozisko::zamknuty($ciel)) @unlink($ciel);
                clearstatcache(true, $ciel);
                if (!file_exists($ciel)) return true;
                continue;
            }
            if (is_file($ciel) && @hash_file('sha256', $ciel) === $info['pred']) return true;
            if (!is_file($zal) || @hash_file('sha256', $zal) !== $info['pred']) return false;   // nie je z čoho vrátiť
            $tmp = $ciel . '.obnova-' . bin2hex(random_bytes(4));
            // dočasný súbor nezostane ani pri chybe v kóde (napr. neúplne nahratá správa)
            try { if (!@copy($zal, $tmp) || Ulozisko::zamknuty($ciel) || !@rename($tmp, $ciel)) continue; } finally { @unlink($tmp); }
            if (@hash_file('sha256', $ciel) === $info['pred']) return true;
        }
        return false;
    }

    /** Dočasné súbory vedľa cieľa zo spadnutého zápisu alebo vrátenia (<cieľ>.tmp-…, <cieľ>.obnova-…). Volať len pod
     *  zámkom zverejnenia, keď sa cieľ vracia (iný zápis do neho vtedy nebeží). */
    private static function zmazZvysky(string $ciel): void
    {
        $dir = dirname($ciel); $vzor = '/^' . preg_quote(basename($ciel), '/') . '\.(tmp-[0-9a-f]{12}|obnova-[0-9a-f]{8})$/';
        foreach (@scandir($dir) ?: [] as $f) if (preg_match($vzor, $f)) @unlink($dir . '/' . $f);
    }

    /** Kľúč cieľa → cesta (len vo webe alebo v údajoch, nikdy mimo). */
    public static function cielZKluca(string $kl): ?string
    {
        if (str_starts_with($kl, 'w:')) { $p = substr($kl, 2); $koren = Nastavenie::w(); }
        elseif (str_starts_with($kl, 'd:')) { $p = substr($kl, 2); $koren = Nastavenie::d(); }
        else return null;
        if (!preg_match('#^[a-z0-9][a-z0-9._/-]*$#', $p) || str_contains($p, '..')) return null;
        return $koren . '/' . $p;
    }

    // ---------- história a vrátenie ----------
    public static function zalohy(): array
    {
        $z = [];
        // len dokončené zverejnenia: pokus, ktorý zlyhal alebo sa prerušil, v Histórii nie je (zalohaPlati)
        foreach (glob(Nastavenie::d('zalohy/*/manifest.json')) ?: [] as $f) { $m = Ulozisko::citajJson($f); if ($m && self::zalohaPlati($m, dirname($f))) $z[] = $m; }
        // najnovšie hore; dve zverejnenia v tej istej sekunde zoradí presný čas (id má na konci náhodnú časť)
        usort($z, fn($a, $b) => [($b['poradie'] ?? $b['cas']), $b['id']] <=> [($a['poradie'] ?? $a['cas']), $a['id']]);
        return $z;
    }

    /** Koncept, ktorý vráti web do stavu pred zálohou id (cez ten istý náhľad a zverejnenie). Rozpracovanú zmenu nikdy
     *  nezahodí: kým nejaká čaká, vrátenie odmietne. */
    public static function vratit(string $id): ?string
    {
        // príprava starých stránok sa vracia priamo (Migracia::vratit); jej vrátenie sa „vráti“ novou prípravou
        $druh = self::druhZalohy($id);
        if ($druh === 'migracia') return Migracia::vratit($id);
        if ($druh === 'migracia-vratenie') return Migracia::spusti(true)['chyba'] ?? null;
        if (!self::zamkni(true)) return 'Práve sa ukladá iná zmena. Skúste to o chvíľu.';
        try { return self::vratitZamknuty($id); } finally { self::odomkni(); }
    }

    /** Druh záznamu Histórie: null (zverejnenie), 'migracia' alebo 'migracia-vratenie'. */
    public static function druhZalohy(string $id): ?string
    {
        if (!preg_match(self::ID_ZALOHY, $id)) return null;
        $d = Ulozisko::citajJson(Nastavenie::d('zalohy/' . $id . '/manifest.json'), [])['druh'] ?? null;
        return is_string($d) ? $d : null;
    }

    private static function vratitZamknuty(string $id): ?string
    {
        if (!preg_match(self::ID_ZALOHY, $id)) return 'Záznam neexistuje.';
        $zd = Nastavenie::d('zalohy/' . $id);
        $man = Ulozisko::citajJson($zd . '/manifest.json');
        if (!$man || !self::zalohaPlati($man, $zd)) return 'Záznam neexistuje.';
        if (self::koncept()) return self::VETA_NAJPRV;
        $stare = [];
        $teraz = self::zive();
        foreach (self::MENA as $m) {
            $f = $zd . '/subory/' . self::bezpecneMeno('d:data/' . $m . '.json');
            $d = Ulozisko::citajJson($f);
            // záloha zo staršej verzie správy nemá novšie súbory údajov (novinky, galéria, texty): tie ostanú, ako sú teraz
            if (!is_array($d)) { if (in_array($m, ['firma', 'cennik', 'akcie', 'caste'], true)) return 'Táto záloha nemá uložené údaje.'; $d = $teraz[$m]; }
            // záloha, ktorá súbor pridaný neskôr nemenila (príprava zapisuje do zálohy len zmenené súbory), ho nemá tiež
            $stare[$m] = $d;
        }
        // záloha spred prípravy starých stránok nemá polia schémy 2 (bloky novinky…): ostanú, ako sú teraz, inak by vrátenie
        // vymazalo pôvodný obsah noviniek (oblasť novinka-obsah by bola prázdna)
        Migracia::doplnStare($stare, $teraz);
        // akcie a novinky pridané po zálohe ostanú ako skryté (stránka sa nemaže, len ukáže, že skončila); kontakt v ich
        // textoch je ako na celom webe po vrátení (zo zálohy)
        $z = Migracia::kontaktZalohy($stare, $teraz);
        $ids = array_column($stare['akcie']['akcie'], 'id');
        foreach ($teraz['akcie']['akcie'] as $a) if (!in_array($a['id'], $ids, true) && $a['stranka']) { $a['viditelna'] = false; $a['na_uvode'] = false; $stare['akcie']['akcie'][] = $z($a); }
        $ids = array_column($stare['novinky']['novinky'], 'id');
        foreach ($teraz['novinky']['novinky'] as $n) if (!in_array($n['id'], $ids, true)) { $n['viditelna'] = false; $n['na_uvode'] = false; $stare['novinky']['novinky'][] = $z($n); }
        // stránka katalógu pridaná po zálohe tiež ostane, skrytá (na svojej adrese s vetou, že tovar už nemáme; z menu,
        // odkazov, mapy webu a hľadania zmizne); jej texty pre Google doplnil doplnStare
        if (is_array($stare['katalog']['stranky'] ?? null) && is_array($teraz['katalog']['stranky'] ?? null)) {
            $ids = array_column($stare['katalog']['stranky'], 'id'); $cesty = array_column($stare['katalog']['stranky'], 'cesta');
            foreach ($teraz['katalog']['stranky'] as $x)
                if (is_array($x) && !in_array($x['id'] ?? null, $ids, true) && !in_array($x['cesta'] ?? null, $cesty, true) && (($x['rodic'] ?? null) === null || in_array($x['rodic'], array_column($stare['katalog']['stranky'], 'id'), true))) {
                    $x['viditelna'] = false; $stare['katalog']['stranky'][] = $z($x);
                }
        }
        return self::ulozKoncept($stare, 'Vrátenie zmeny z ' . date('j. n. Y H:i', $man['cas']), ['zmeny', []], $id);
    }

    /** Upratanie záloh: posledných 60 + jedna za mesiac 12 mesiacov, spolu najviac 300 MB. Pri tom aj nahrávky staršie
     *  ako deň, ktoré sa nikdy nepoužili (Nahravky::uprac). */
    public static function uprac(): void
    {
        try { Nahravky::uprac(); } catch (Throwable $e) { Dennik::chyba($e); }
        // zálohy pokusov, ktoré sa nezverejnili (pád pred zápisom), do Histórie nepatria: zmažú sa, keď práve nič nebeží
        if (self::zamkni(false)) {
            try {
                $zurnal = basename((string)(Ulozisko::citajJson(Nastavenie::d('zurnal.json'), [])['zaloha'] ?? ''));
                foreach (glob(Nastavenie::d('zalohy/*'), GLOB_ONLYDIR) ?: [] as $d) {
                    if (!preg_match(self::ID_ZALOHY, basename($d)) || basename($d) === $zurnal) continue;
                    $m = Ulozisko::citajJson($d . '/manifest.json');
                    if (is_array($m) && !self::zalohaPlati($m, $d)) Ulozisko::zmazStrom($d);
                }
            } finally { self::odomkni(); }
        }
        $z = self::zalohy();
        $nechaj = []; $mesiace = [];
        foreach ($z as $i => $m) {
            $mes = date('Y-m', $m['cas']);
            if ($i < 60) $nechaj[$m['id']] = 1;
            elseif (!isset($mesiace[$mes]) && count($mesiace) < 12) { $mesiace[$mes] = 1; $nechaj[$m['id']] = 1; }
        }
        $spolu = 0;
        foreach ($z as $m) {
            $d = Nastavenie::d('zalohy/' . $m['id']);
            if (isset($nechaj[$m['id']])) { $spolu += Ulozisko::velkostStromu($d); if ($spolu <= 300 << 20) continue; }
            Ulozisko::zmazStrom($d);
        }
    }
}
