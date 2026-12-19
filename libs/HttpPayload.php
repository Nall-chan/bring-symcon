<?php

declare(strict_types=1);

/**
 * Daten einer Anfrage an Bring verpacken
 *
 * @project       Bring
 * @file          HttpPayload.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */

namespace Bring;

class HttpPayload
{
    public const ContentTypeJson = 'application/json; charset=utf-8';
    public const ContentTypeForm = 'application/x-www-form-urlencoded;charset=UTF-8';

    /**
     * Verpackt die Parameter einer POST- oder PUT-Anfrage.
     * Steht in Index 0 ein JSON-Objekt als Text (beginnt mit "{"), wird es unverändert als JSON gesendet,
     * alles andere als Formulardaten.
     *
     * @param  array  $Payload
     * @param  string $ContentType wird mit dem passenden Content-Type belegt
     * @return string
     */
    public static function Build(array $Payload, string &$ContentType): string
    {
        if (isset($Payload[0]) && is_string($Payload[0]) && str_starts_with($Payload[0], '{')) {
            $ContentType = self::ContentTypeJson;
            return $Payload[0];
        }
        $ContentType = self::ContentTypeForm;
        return http_build_query($Payload);
    }
}
