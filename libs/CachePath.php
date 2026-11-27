<?php

declare(strict_types=1);

namespace Bring;

/**
 * CachePath
 *
 * Erzeugt sichere Dateinamen und URL-Teile für den Icon- und Katalog-Cache.
 * Artikelnamen und Sprachcodes stammen aus der Bring-API bzw. von anderen Nutzern geteilter Listen
 * und dürfen nie ungeprüft Dateiname oder Teil einer URL werden (Pfad-Traversal).
 * Enthält keine Symcon-Abhängigkeit und ist damit per Unit-Test prüfbar.
 *
 * @project       Bring
 * @file          CachePath.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */
class CachePath
{
    /**
     * PNG-Signatur zur Prüfung heruntergeladener Icons.
     */
    private const PngSignature = "\x89PNG\r\n\x1a\n";

    /**
     * Prüft einen Sprachcode (z.B. de-DE, en_US).
     *
     * @param  string $Locale
     * @return bool
     */
    public static function IsValidLocale(string $Locale): bool
    {
        return preg_match('/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/', $Locale) === 1;
    }

    /**
     * Pfad der Katalogdatei oder ein leerer String bei ungültigem Sprachcode.
     *
     * @param  string $Directory
     * @param  string $Locale
     * @return string
     */
    public static function CatalogFile(string $Directory, string $Locale): string
    {
        if (!self::IsValidLocale($Locale)) {
            return '';
        }
        return $Directory . '/article.' . $Locale . '.json';
    }

    /**
     * Pfad der Icon-Datei. Der Dateiname besteht nur aus [a-z0-9_-]. Weicht der Name davon ab,
     * werden die anderen Zeichen ersetzt und ein Hash des Originals angehängt (keine Kollisionen).
     *
     * @param  string $Directory
     * @param  string $IconName
     * @return string
     */
    public static function IconFile(string $Directory, string $IconName): string
    {
        $Safe = preg_replace('/[^a-z0-9_-]/', '_', $IconName);
        if (($Safe !== $IconName) || ($Safe === '')) {
            $Safe .= '-' . substr(md5($IconName), 0, 8);
        }
        return $Directory . '/' . $Safe . '.png';
    }

    /**
     * Name für den Einsatz als Teil einer URL.
     *
     * @param  string $IconName
     * @return string
     */
    public static function UrlSegment(string $IconName): string
    {
        return rawurlencode($IconName);
    }

    /**
     * Prüft, ob die Daten ein PNG sind.
     *
     * @param  string $Data
     * @return bool
     */
    public static function IsPng(string $Data): bool
    {
        return str_starts_with($Data, self::PngSignature);
    }
}
