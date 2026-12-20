<?php

declare(strict_types=1);

namespace Bring;

/**
 * ItemList
 *
 * Auswertung der Textbox-Variable einer Bring Liste ("Artikel (Spezifikation)", eine Zeile je Artikel)
 * und Berechnung der Änderungen gegenüber dem bisherigen Inhalt, ohne Symcon-Abhängigkeit.
 *
 * @project       Bring
 * @file          ItemList.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */
class ItemList
{
    /**
     * Zerlegt eine Zeile "Artikel (Spezifikation)" in Artikel und Spezifikation.
     * Die Spezifikation ist der Text der letzten Klammer am Zeilenende.
     *
     * @param  string $Line
     * @return array ['itemId' => string, 'specification' => string]
     */
    public static function Decode(string $Line): array
    {
        $Line = trim($Line);
        if (preg_match('/^(.*)\(([^()]*)\)$/u', $Line, $Matches) === 1) {
            return ['itemId' => trim($Matches[1]), 'specification' => trim($Matches[2])];
        }
        return ['itemId' => $Line, 'specification' => ''];
    }

    /**
     * Liest den Text der Textbox. Leere Zeilen werden ignoriert, mehrfach vorkommende Artikel zählen einmal
     * (die erste Zeile gilt).
     *
     * @param  string $Text
     * @return array Spezifikation je Artikel [itemId => specification]
     */
    public static function Parse(string $Text): array
    {
        $Items = [];
        foreach (preg_split('/\r\n|\r|\n/', $Text) as $Line) {
            $Item = self::Decode($Line);
            if ($Item['itemId'] === '') {
                continue;
            }
            if (!array_key_exists($Item['itemId'], $Items)) {
                $Items[$Item['itemId']] = $Item['specification'];
            }
        }
        return $Items;
    }

    /**
     * Berechnet die Änderungen zwischen altem und neuem Text der Textbox.
     *
     * - add: Artikel nur im neuen Text
     * - delete: Artikel nur im alten Text (mit der bisherigen Spezifikation)
     * - change: Artikel in beiden Texten mit geänderter Spezifikation (mit der neuen Spezifikation)
     *
     * @param  string $OldText
     * @param  string $NewText
     * @return array ['add' => array, 'delete' => array, 'change' => array], je Eintrag ['itemId', 'specification']
     */
    public static function Diff(string $OldText, string $NewText): array
    {
        $Old = self::Parse($OldText);
        $New = self::Parse($NewText);
        $Result = ['add' => [], 'delete' => [], 'change' => []];
        foreach ($New as $ItemId => $Specification) {
            $ItemId = (string) $ItemId;
            if (!array_key_exists($ItemId, $Old)) {
                $Result['add'][] = ['itemId' => $ItemId, 'specification' => $Specification];
            } elseif ($Old[$ItemId] !== $Specification) {
                $Result['change'][] = ['itemId' => $ItemId, 'specification' => $Specification];
            }
        }
        foreach ($Old as $ItemId => $Specification) {
            $ItemId = (string) $ItemId;
            if (!array_key_exists($ItemId, $New)) {
                $Result['delete'][] = ['itemId' => $ItemId, 'specification' => $Specification];
            }
        }
        return $Result;
    }

    /**
     * Setzt den ersten Buchstaben in Großbuchstaben (mehrbytefähig, z.B. Umlaute).
     *
     * @param  string $Text
     * @return string
     */
    public static function UpperFirst(string $Text): string
    {
        return mb_strtoupper(mb_substr($Text, 0, 1)) . mb_substr($Text, 1);
    }

    /**
     * Namen der Artikel, die in der alten Liste, aber nicht in der neuen Liste vorkommen.
     *
     * @param  array $OldList Liste mit den Schlüsseln purchase und recently
     * @param  array $NewList Liste mit den Schlüsseln purchase und recently
     * @return array
     */
    public static function RemovedNames(array $OldList, array $NewList): array
    {
        $Names = static function (array $List): array
        {
            return array_merge(
                array_column($List['purchase'] ?? [], 'name'),
                array_column($List['recently'] ?? [], 'name')
            );
        };
        return array_values(array_diff($Names($OldList), $Names($NewList)));
    }

    /**
     * Eigene Artikel aus den Listendetails mit dem in der Bring-App zugeordneten Bild.
     *
     * Behält nur Artikelname und Bild. Die vollständige Antwort kann bei vielen Artikeln
     * über 256 kB groß sein (Warnung „Buffer … ist über 256 kB“).
     *
     * @param  array $ListDetail Antwort von Bring\Api::GetListDetail
     * @return array<string, string> itemId => userIconItemId (numerische Namen werden zu int-Schlüsseln)
     */
    public static function UserIcons(array $ListDetail): array
    {
        $Items = [];
        foreach ($ListDetail as $Item) {
            if (!is_array($Item) || !is_string($Item['itemId'] ?? null) || ($Item['itemId'] === '') || !is_string($Item['userIconItemId'] ?? null)) {
                continue;
            }
            $Items[$Item['itemId']] = $Item['userIconItemId'];
        }
        return $Items;
    }
}
