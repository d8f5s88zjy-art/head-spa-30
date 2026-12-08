<?php
// Údaje oblasti v údajoch chýbajú: rozpracovaná zmena uložená staršou správou alebo vrátená staršia záloha ešte nemá
// polia, ktoré pridáva príprava starých stránok (Migracia). Vykreslenie oblasti túto výnimku hodí namiesto prázdneho
// obsahu; Vykreslenie::prepis potom oblasť nechá do bajtu, ako je na stránke, a editor časti povie Migracia::VETA_PRIPRAVUJE.
defined('SPRAVA') || exit;

final class ChybajuUdaje extends RuntimeException
{
}
