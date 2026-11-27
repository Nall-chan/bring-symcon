<?php

declare(strict_types=1);

namespace Bring;

/**
 * VariablePresentation
 *
 * Darstellungen der Statusvariablen einer Bring Liste. Die Parameter werden in
 * tests/PresentationTest.php gegen die Parameterlisten von IPS_GetPresentations (tests/presentations.json) geprüft.
 * Die Beschriftungen werden über einen Übersetzer (callable) übergeben, damit die Klasse ohne Symcon testbar bleibt.
 *
 * @project       Bring
 * @file          VariablePresentation.php
 * @package       Bring
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2024-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 */
class VariablePresentation
{
    /**
     * Mehrzeilige Texteingabe (Artikel der Einkaufsliste).
     *
     * @return array
     */
    public static function TextBox(): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_INPUT,
            'MULTILINE'    => true,
            'PREFIX'       => '',
            'SUFFIX'       => '',
        ];
    }

    /**
     * Einzelne Schaltfläche zum Neuladen der Liste.
     *
     * @param  callable $Translate
     * @return array
     */
    public static function Reload(callable $Translate): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'ICON'         => 'arrows-rotate',
            'OPTIONS'      => json_encode([
                self::Option(0, $Translate('Reload'), 0xff0000)
            ])
        ];
    }

    /**
     * Auswahl der Benachrichtigung an die Mitglieder der Liste.
     *
     * @param  callable $Translate
     * @return array
     */
    public static function Notify(callable $Translate): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'ICON'         => 'comment-arrow-up-right',
            'OPTIONS'      => json_encode([
                self::Option(Api\NotificationTypes::SHOPPING_DONE, $Translate('Shopping done'), 0x00ff00),
                self::Option(Api\NotificationTypes::GOING_SHOPPING, $Translate('Go shopping'), 0xff0000),
                self::Option(Api\NotificationTypes::CHANGED_LIST, $Translate('List changed'), 0x0000ff)
            ])
        ];
    }

    /**
     * Texteingabe für die dringende Artikelbenachrichtigung.
     *
     * @return array
     */
    public static function UrgentItem(): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_INPUT
        ];
    }

    /**
     * Eintrag in OPTIONS einer Aufzählung.
     *
     * @param  int|string $Value
     * @param  string $Caption
     * @param  int $Color
     * @return array
     */
    private static function Option(int|string $Value, string $Caption, int $Color): array
    {
        return [
            'Value'       => $Value,
            'Caption'     => $Caption,
            'Color'       => $Color,
            'IconActive'  => false,
            'IconValue'   => ''
        ];
    }
}
