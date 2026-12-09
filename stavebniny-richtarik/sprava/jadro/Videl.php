<?php
// Čo už účet videl: obrazovka „Čo je nové v správe“ sa po aktualizácii správy ukáže každému účtu raz (potom je vo Viac).
// Pamätá sa v sprava-data/videl.json podľa mena účtu. Účet založený až v novej správe ju sám nevidí: pre neho nič nie je
// nové. Keď sa súbor nedá zapísať, pamätá si to aspoň relácia (obrazovka sa neukazuje dookola).
defined('SPRAVA') || exit;

final class Videl
{
    /** Verzia správy, ktorej novinky obrazovka opisuje. Keď pribudne ďalšia veľká zmena, zmení sa a obrazovka sa ukáže znova. */
    const CO_JE_NOVE = 'oprava-4';

    private static function subor(): string { return Nastavenie::d('videl.json'); }

    private static function kluc(string $ucet): string { return Pristup::klucMena($ucet); }

    /** Má sa účtu teraz sama ukázať obrazovka „Čo je nové“? */
    public static function trebaCoJeNove(?string $ucet): bool
    {
        if ($ucet === null || $ucet === '') return false;
        if (($_SESSION['videl'] ?? '') === self::CO_JE_NOVE) return false;
        $v = Ulozisko::citajJson(self::subor(), []);
        return !is_array($v) || (($v[self::kluc($ucet)]['co-je-nove'] ?? '') !== self::CO_JE_NOVE);
    }

    /** Účet obrazovku videl (alebo je nový a nič preň nové nie je). */
    public static function oznac(?string $ucet): void
    {
        if ($ucet === null || $ucet === '') return;
        if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['videl'] = self::CO_JE_NOVE;
        try {
            Ulozisko::upravJson(self::subor(), function ($v) use ($ucet) {
                $v = is_array($v) ? $v : [];
                $v[self::kluc($ucet)] = ['co-je-nove' => self::CO_JE_NOVE, 'cas' => time()];
                return $v;
            }, []);
        } catch (Throwable $e) { Dennik::chyba($e); }
    }
}
