<?php

declare(strict_types=1);

namespace Bring;

/**
 * TokenLogic
 *
 * Entscheidungslogik für Login und Token-Refresh des Bring Account ohne Symcon-Abhängigkeit
 * (Intervall des Refresh-Timers, Einordnung von HTTP-Fehlern, Prüfung der Antworten).
 *
 * @project       Bring
 * @file          TokenLogic.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */
class TokenLogic
{
    /**
     * Wartezeit bis zum nächsten Versuch nach einem vorübergehenden Fehler in Millisekunden.
     */
    public const RetryInterval = 60000;

    /**
     * Anzahl aufeinanderfolgender Fehlversuche, ab der die Instanz einen Fehlerstatus bekommt.
     */
    public const MaxFailures = 3;

    /**
     * Größter Wert, den ein Timer-Intervall annehmen darf (Millisekunden).
     */
    private const MaxTimerInterval = 2147483647;

    /**
     * Intervall des Token-Refresh-Timers in Millisekunden.
     * Der Refresh erfolgt 5 Minuten vor Ablauf, bei kurzen Laufzeiten nach der halben Laufzeit (mindestens 30 s).
     *
     * @param  int $ExpiresIn Gültigkeit des Tokens in Sekunden
     * @return int
     */
    public static function RefreshInterval(int $ExpiresIn): int
    {
        $Seconds = $ExpiresIn - 300;
        if ($Seconds < 60) {
            $Seconds = max(30, intdiv(max($ExpiresIn, 0), 2));
        }
        return min($Seconds * 1000, self::MaxTimerInterval);
    }

    /**
     * Die Zugangsdaten bzw. Tokens wurden vom Server abgelehnt.
     *
     * @param  int $HttpCode
     * @return bool
     */
    public static function IsAuthError(int $HttpCode): bool
    {
        return in_array($HttpCode, [400, 401, 403], true);
    }

    /**
     * Vorübergehender Fehler (keine Verbindung, Überlastung, Serverfehler): Tokens behalten und später erneut versuchen.
     *
     * @param  int $HttpCode
     * @return bool
     */
    public static function IsTransientError(int $HttpCode): bool
    {
        return ($HttpCode == 0) || ($HttpCode == 408) || ($HttpCode == 429) || ($HttpCode >= 500);
    }

    /**
     * Prüft die Antwort eines Logins.
     *
     * @param  mixed $Result
     * @return bool
     */
    public static function IsValidLogin(mixed $Result): bool
    {
        return is_array($Result)
            && self::HasStrings($Result, [Attribute::Name, Attribute::Uuid, Attribute::PublicUuid])
            && self::IsValidToken($Result);
    }

    /**
     * Prüft die Antwort eines Token-Refresh.
     *
     * @param  mixed $Result
     * @return bool
     */
    public static function IsValidToken(mixed $Result): bool
    {
        return is_array($Result)
            && self::HasStrings($Result, [Attribute::AccessToken, Attribute::RefreshToken])
            && isset($Result[Attribute::AccessTokenExpiresIn])
            && is_int($Result[Attribute::AccessTokenExpiresIn]);
    }

    /**
     * Prüft, ob alle Schlüssel als nicht leere Strings vorhanden sind.
     *
     * @param  array $Data
     * @param  array $Keys
     * @return bool
     */
    private static function HasStrings(array $Data, array $Keys): bool
    {
        foreach ($Keys as $Key) {
            if (!isset($Data[$Key]) || !is_string($Data[$Key]) || ($Data[$Key] === '')) {
                return false;
            }
        }
        return true;
    }
}
