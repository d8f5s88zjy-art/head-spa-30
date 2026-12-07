<?php
// Zmena telefónu, e-mailu alebo údajov firmy: číslo je na webe na stovkách miest (lišta, päta, tlačidlá, údaje pre Google,
// texty katalógu, znalosti asistenta), často aj mimo označených oblastí. Správa preto pri zmene nahradí presné staré podoby
// (0905 622 223, 0905&nbsp;622&nbsp;223, +421905622223, …) novými vo všetkých verejných textových súboroch a v údajoch.
// Tak isto názov firmy (aj s dlhou pomlčkou), ulicu, PSČ a mesto (aj „Nitra – Horné Krškany“ a bez PSČ), IČO, DIČ
// a odkaz na mapu (aj s &amp; v HTML). Iný tvar (napríklad „na Novozámockej ulici“) sa nenahradí, ten treba prepísať ručne.
// Ten istý zoznam podôb má nastroje/kontakt.py, ktorý pri importe urobí to isté v repozitári (zdroje pre build.py).
defined('SPRAVA') || exit;

final class Kontakt
{
    const POLIA = ['mobil', 'pevna', 'email', 'majitel', 'ulica', 'mesto', 'ico', 'dic', 'mapa'];

    /** Podoby jedného údaja tak, ako sa vyskytujú na webe (pri údajoch firmy kľúč => podoba, nové sa párujú podľa kľúča). */
    public static function podoby(string $pole, string $v): array
    {
        if ($pole === 'email' || $pole === 'ulica' || $pole === 'ico' || $pole === 'dic') return [$v];
        if ($pole === 'majitel') return ['plny' => $v, 'pomlcka' => str_replace(' - ', ' – ', $v)];
        if ($pole === 'mapa') return ['plny' => $v, 'html' => str_replace('&', '&amp;', $v)];
        if ($pole === 'mesto') {
            $bez = preg_replace('/^[0-9]{3} ?[0-9]{2} +/', '', $v);
            return ['plny' => $v, 'pomlcka' => str_replace(', ', ' – ', $v), 'bez' => $bez, 'bez_pomlcka' => str_replace(', ', ' – ', $bez)];
        }
        $p = [$v, str_replace(' ', "\u{a0}", $v), str_replace(' ', '&nbsp;', $v)];
        $lomka = preg_replace('/^(\d+) /', '$1/', $v);
        if ($lomka !== $v) $p[] = $lomka;
        return $p;
    }

    /** Dvojice [staré, nové] pre zmenené údaje (najdlhšie najprv); tel. čísla aj v medzinárodnom tvare. */
    public static function pary(array $stara, array $nova): array
    {
        $pary = [];
        foreach (self::POLIA as $pole) {
            if (($stara[$pole] ?? '') === ($nova[$pole] ?? '') || ($stara[$pole] ?? '') === '' || ($nova[$pole] ?? '') === '') continue;
            $s = self::podoby($pole, $stara[$pole]); $n = self::podoby($pole, $nova[$pole]);
            if ($pole === 'mesto' && !str_contains($s['bez'], ',')) unset($s['bez'], $s['bez_pomlcka']);   // samotné „Nitra“ by sa nahradilo všade
            foreach ($s as $i => $x) if ($x !== '' && (!isset($pary[$x]))) $pary[$x] = [$x, is_string($i) ? $n[$i] : $n[min($i, count($n) - 1)]];
            if (in_array($pole, ['mobil', 'pevna'], true)) {
                $pary[] = [$stara[$pole . '_tel'], $nova[$pole . '_tel']];
                $pary[] = [ltrim($stara[$pole . '_tel'], '+'), ltrim($nova[$pole . '_tel'], '+')];
            }
        }
        $pary = array_values($pary);
        usort($pary, fn($a, $b) => strlen($b[0]) <=> strlen($a[0]));
        return $pary;
    }

    /** Nahradí staré podoby novými. Dá sa použiť opakovane s tým istým výsledkom: ak nová podoba obsahuje starú
     *  (info@… → obchod.info@…), už nahradené miesto sa nenahradí druhýkrát – správa nahrádza kontakt z balíka pri
     *  každom zverejnení (Zmena::paryKontaktu). */
    public static function nahrad(string $t, array $pary): string
    {
        foreach ($pary as [$a, $b]) {
            if ($a === '' || $a === $b) continue;
            $t = str_contains($b, $a) ? implode($b, array_map(fn($x) => str_replace($a, $b, $x), explode($b, $t))) : str_replace($a, $b, $t);
        }
        return $t;
    }

    /** To isté len mimo označených oblastí stránky. Oblasti sa skladajú z údajov a tie sú pravda: starú podobu v nich
     *  (napríklad vetu „staré číslo … už neplatí“ v novinke) nechá tak. */
    public static function nahradMimoOblasti(string $t, array $pary): string
    {
        $n = preg_match_all(Vykreslenie::ZNACKA, $t, $m, PREG_OFFSET_CAPTURE);
        if ($n === false) return $t;
        $von = ''; $i = 0;
        foreach ($m[0] as [$oblast, $od]) {
            $von .= self::nahrad(substr($t, $i, $od - $i), $pary) . $oblast;
            $i = $od + strlen($oblast);
        }
        return $von . self::nahrad(substr($t, $i), $pary);
    }

    /** Údaje: všetky texty (okrem samotných polí kontaktu, tie už sú nové) s nahradenými starými podobami. */
    public static function nahradVDatach(array $D, array $pary): array
    {
        array_walk_recursive($D, function (&$v) use ($pary) { if (is_string($v)) $v = self::nahrad($v, $pary); });
        return $D;
    }

    /** Verejné textové súbory webu (bez správy, údajov, zdrojov, nahrávok a PHP). */
    public static function subory(): array
    {
        $von = [];
        $koren = Nastavenie::w();
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($koren, FilesystemIterator::SKIP_DOTS),
            fn($f) => !($f->isDir() && (in_array($f->getFilename(), ['img', 'pdf', 'subory', 'zdroj', 'nasadenie', 'sprava', 'data', 'nastroje', '.git', 'vendor', 'testy', '__pycache__'], true)
                                       || str_starts_with($f->getFilename(), 'sprava-data')))));
        foreach ($it as $f) {
            if (!$f->isFile() || !preg_match('/\.(html|js|json|xml|txt|md|webmanifest)$/', $f->getFilename())) continue;
            $p = str_replace('\\', '/', substr($f->getPathname(), strlen($koren) + 1));
            if (str_starts_with($p, 'asistent/data/')) continue;
            $von[] = $p;
        }
        sort($von);
        return $von;
    }
}
