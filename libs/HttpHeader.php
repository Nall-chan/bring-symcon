<?php

declare(strict_types=1);

namespace Bring;

/**
 * HttpHeader
 *
 * Auswertung der HTTP-Header einer Antwort ohne Symcon-Abhängigkeit.
 *
 * @project       Bring
 * @file          HttpHeader.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */
class HttpHeader
{
    /**
     * Zerlegt einen Block HTTP-Header in ein Array. Die Namen sind kleingeschrieben, mehrfach vorkommende
     * Header ergeben eine Liste, umgebrochene Werte (Zeile beginnt mit Leerzeichen oder Tab) werden angehängt.
     * Die Statuszeile (z.B. "HTTP/1.1 200 OK") wird ignoriert.
     *
     * @param  string $Raw
     * @return array [name => string|array]
     */
    public static function Parse(string $Raw): array
    {
        $Headers = [];
        $Key = '';
        foreach (preg_split('/\r\n|\r|\n/', $Raw) as $Line) {
            if ($Line === '') {
                continue;
            }
            if ((($Line[0] === "\t") || ($Line[0] === ' ')) && ($Key !== '')) {
                // Umgebrochener Wert: an den letzten Wert anhängen
                if (is_array($Headers[$Key])) {
                    $Headers[$Key][count($Headers[$Key]) - 1] .= ' ' . trim($Line);
                } else {
                    $Headers[$Key] .= ' ' . trim($Line);
                }
                continue;
            }
            $Parts = explode(':', $Line, 2);
            if (count($Parts) < 2) {
                continue;
            }
            $Key = strtolower(trim($Parts[0]));
            $Value = trim($Parts[1]);
            if (!isset($Headers[$Key])) {
                $Headers[$Key] = $Value;
            } elseif (is_array($Headers[$Key])) {
                $Headers[$Key][] = $Value;
            } else {
                $Headers[$Key] = [$Headers[$Key], $Value];
            }
        }
        return $Headers;
    }

    /**
     * MIME-Typ aus dem Content-Type-Header ohne Parameter wie ";charset=UTF-8", kleingeschrieben.
     *
     * @param  array $Headers Ergebnis von Parse()
     * @return string leer, wenn kein Content-Type vorhanden ist
     */
    public static function MimeType(array $Headers): string
    {
        $Value = $Headers['content-type'] ?? '';
        if (is_array($Value)) {
            $Value = (string) end($Value);
        }
        return strtolower(trim(explode(';', (string) $Value)[0]));
    }
}
