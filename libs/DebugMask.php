<?php

declare(strict_types=1);

namespace Bring;

/**
 * DebugMask
 *
 * Maskiert Passwörter, Tokens und Cookies, bevor sie per SendDebug ausgegeben werden.
 * Debug-Ausgaben werden zur Fehlersuche weitergegeben und dürfen keine Zugangsdaten enthalten.
 * Enthält keine Symcon-Abhängigkeit und ist damit per Unit-Test prüfbar.
 *
 * @project       Bring
 * @file          DebugMask.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */
class DebugMask
{
    /**
     * Schlüssel von Nutzdaten (kleingeschrieben), deren Wert nie im Klartext ausgegeben wird.
     */
    private const SecretKeys = ['password', 'access_token', 'refresh_token'];

    /**
     * Header-Namen (kleingeschrieben), deren Wert nie im Klartext ausgegeben wird.
     */
    private const SecretHeaders = ['authorization', 'cookie', 'set-cookie'];

    /**
     * Ersetzt einen geheimen Wert durch einen Platzhalter mit der Länge.
     *
     * @param  string $Value
     * @return string
     */
    public static function Hide(string $Value): string
    {
        return '*** (' . strlen($Value) . ' chars)';
    }

    /**
     * Maskiert die geheimen Werte in einem Array (rekursiv, nach Schlüsselname).
     *
     * @param  array $Data
     * @return array
     */
    public static function Data(array $Data): array
    {
        foreach ($Data as $Key => $Value) {
            if (is_array($Value)) {
                $Data[$Key] = self::Data($Value);
            } elseif (is_string($Key) && in_array(strtolower($Key), self::SecretKeys, true) && is_scalar($Value)) {
                $Data[$Key] = self::Hide((string) $Value);
            }
        }
        return $Data;
    }

    /**
     * Maskiert die geheimen Werte in einer Header-Zeile ("Name: Wert").
     *
     * @param  string $Line
     * @return string
     */
    public static function HeaderLine(string $Line): string
    {
        $Parts = explode(':', $Line, 2);
        if ((count($Parts) == 2) && in_array(strtolower(trim($Parts[0])), self::SecretHeaders, true)) {
            return $Parts[0] . ': ' . self::Hide(trim($Parts[1]));
        }
        return $Line;
    }

    /**
     * Maskiert eine Liste von Header-Zeilen.
     *
     * @param  array $Lines
     * @return array
     */
    public static function HeaderLines(array $Lines): array
    {
        return array_map(fn ($Line) => is_string($Line) ? self::HeaderLine($Line) : $Line, $Lines);
    }

    /**
     * Maskiert einen kompletten HTTP-Header-Block (Zeilen getrennt durch CRLF oder LF).
     *
     * @param  string $Headers
     * @return string
     */
    public static function HeaderBlock(string $Headers): string
    {
        return implode("\r\n", self::HeaderLines(preg_split('/\r\n|\r|\n/', $Headers)));
    }

    /**
     * Bereitet eine HTTP-Antwort für die Debug-Ausgabe auf.
     * JSON wird dekodiert und maskiert, Bilder werden nur mit der Größe angegeben.
     *
     * @param  string $Body
     * @param  string $MimeType
     * @return array|string
     */
    public static function Body(string $Body, string $MimeType): array|string
    {
        if (str_starts_with($MimeType, 'image/')) {
            return '[' . $MimeType . ', ' . strlen($Body) . ' bytes]';
        }
        $Decoded = json_decode($Body, true);
        if (is_array($Decoded)) {
            return self::Data($Decoded);
        }
        // Kein JSON: Tokens sicherheitshalber auch im Text maskieren.
        return preg_replace('/("?(?:' . implode('|', self::SecretKeys) . ')"?\s*[:=]\s*"?)[^"&\s,}]+/i', '$1***', $Body);
    }

    /**
     * Maskiert Bilddaten (Data-URI) für die Debug-Ausgabe.
     *
     * @param  mixed $Value
     * @return mixed
     */
    public static function Image(mixed $Value): mixed
    {
        if (is_string($Value) && str_starts_with($Value, 'data:image/')) {
            return '[' . substr($Value, 5, strpos($Value, ';') - 5) . ', ' . strlen($Value) . ' chars]';
        }
        return $Value;
    }
}
