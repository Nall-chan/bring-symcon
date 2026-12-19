<?php

declare(strict_types=1);

/**
 * Datenfluss zwischen dem Konto (Bring Account) und seinen Kindern
 *
 * @project       Bring
 * @file          DataFlow.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */

namespace Bring;

/**
 * GUID
 */
class GUID
{
    public const Account = '{C6D2590B-D9DB-113F-5EF1-9323E7B9DBDA}';
    public const List = '{44D63530-0E14-8B8F-3E1A-A79728240524}';
    public const SendToIO = '{63EFC3AC-198A-DE2F-1770-F98D7E61A5D0}';
}

/**
 * FlowToParent
 */
class FlowToParent
{
    public const DataID = 'DataID';
    public const Url = 'Url';
    public const Method = 'Method';
    public const Payload = 'Payload';
    /**
     * Wert für Method: keine Anfrage an Bring, das Konto liefert den angemeldeten Benutzer (E-Mail-Adresse).
     */
    public const MethodGetUser = 'GetUser';
}
