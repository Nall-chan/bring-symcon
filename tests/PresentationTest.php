<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Konstanten der Darstellungen aus den Stubs (gleicher Weg wie stubs/autoload.php, keine Doppeldefinition)
include_once __DIR__ . '/stubs/ConstantStubs.php';
require_once __DIR__ . '/../libs/BringAPI.php';
require_once __DIR__ . '/../libs/Constants.php';
require_once __DIR__ . '/../libs/VariablePresentation.php';

/**
 * Prüft alle Darstellungen der Statusvariablen gegen die Parameterlisten aus IPS_GetPresentations
 * und ob jede Beschriftung in der locale.json übersetzt ist.
 */
class PresentationTest extends TestCase
{
    private const TypeBoolean = 0;
    private const TypeInteger = 1;
    private const TypeFloat = 2;
    private const TypeString = 3;

    /**
     * Beschriftungen, die beim Aufbau der Darstellungen übersetzt werden.
     */
    private array $Translated = [];

    public static function definitions(): array
    {
        return [
            'TextBox'    => ['TextBox', self::TypeString],
            'Reload'     => ['Reload', self::TypeInteger],
            'Notify'     => ['Notify', self::TypeString],
            'UrgentItem' => ['UrgentItem', self::TypeString],
        ];
    }

    #[DataProvider('definitions')]
    public function testParametersAreKnownToPresentation(string $Name, int $VariableType): void
    {
        $Presentations = $this->Presentations();
        $Definition = $this->Build($Name);
        $this->assertArrayHasKey('PRESENTATION', $Definition);
        $Presentation = $Presentations[$Definition['PRESENTATION']] ?? null;
        $this->assertNotNull($Presentation, 'Unbekannte Darstellung ' . $Definition['PRESENTATION']);
        $this->assertContains($VariableType, $Presentation['variableTypes'], 'Variablentyp passt nicht zur Darstellung');
        unset($Definition['PRESENTATION']);
        foreach ($Definition as $Parameter => $Value) {
            $this->assertArrayHasKey($Parameter, $Presentation['parameters'], $Name . ': Parameter ' . $Parameter . ' unbekannt');
            $Spec = $Presentation['parameters'][$Parameter];
            if (isset($Spec['variableTypes'])) {
                $this->assertContains($VariableType, $Spec['variableTypes'], $Name . ': Parameter ' . $Parameter . ' nicht für diesen Variablentyp');
            }
            $this->assertParameterType($Spec, $Value, $VariableType, $Name . ':' . $Parameter);
        }
    }

    public function testAllCaptionsAreTranslated(): void
    {
        foreach (array_keys(self::definitions()) as $Name) {
            $this->Build($Name);
        }
        $this->assertNotEmpty($this->Translated);
        $Locale = json_decode(file_get_contents(__DIR__ . '/../Bring List/locale.json'), true, 512, JSON_THROW_ON_ERROR)['translations']['de'];
        foreach (array_unique($this->Translated) as $Text) {
            $this->assertArrayHasKey($Text, $Locale, 'Nicht übersetzt: ' . $Text);
        }
    }

    public function testNotifyValuesAreValidNotificationTypes(): void
    {
        $Options = json_decode($this->Build('Notify')['OPTIONS'], true);
        $Valid = [
            \Bring\Api\NotificationTypes::SHOPPING_DONE, \Bring\Api\NotificationTypes::GOING_SHOPPING,
            \Bring\Api\NotificationTypes::CHANGED_LIST, \Bring\Api\NotificationTypes::URGENT_MESSAGE
        ];
        foreach ($Options as $Option) {
            $this->assertContains($Option['Value'], $Valid);
        }
    }

    private function Build(string $Name): array
    {
        $Translate = function (string $Text): string
        {
            $this->Translated[] = $Text;
            return $Text;
        };
        return match ($Name) {
            'TextBox'    => \Bring\VariablePresentation::TextBox(),
            'Reload'     => \Bring\VariablePresentation::Reload($Translate),
            'Notify'     => \Bring\VariablePresentation::Notify($Translate),
            'UrgentItem' => \Bring\VariablePresentation::UrgentItem(),
        };
    }

    private function Presentations(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/presentations.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    private function assertParameterType(array $Spec, mixed $Value, int $VariableType, string $Where): void
    {
        switch ($Spec['type']) {
            case 'bool':
                $this->assertIsBool($Value, $Where);
                break;
            case 'int':
                $this->assertIsInt($Value, $Where);
                break;
            case 'string':
                $this->assertIsString($Value, $Where);
                break;
            case 'json-list':
                $this->assertIsString($Value, $Where . ' (JSON-String erwartet)');
                $List = json_decode($Value, true, 512, JSON_THROW_ON_ERROR);
                $this->assertIsArray($List, $Where);
                $this->assertNotEmpty($List, $Where);
                $Values = [];
                foreach ($List as $Index => $Entry) {
                    foreach ($Entry as $Key => $EntryValue) {
                        $this->assertArrayHasKey($Key, $Spec['entry'], $Where . '[' . $Index . ']: ' . $Key . ' unbekannt');
                        $this->assertEntryType($Spec['entry'][$Key], $EntryValue, $VariableType, $Where . '[' . $Index . ']:' . $Key);
                    }
                    $this->assertArrayHasKey('Value', $Entry, $Where . '[' . $Index . ']');
                    $Values[] = $Entry['Value'];
                }
                $this->assertSame(count($Values), count(array_unique($Values, SORT_REGULAR)), $Where . ': doppelte Werte');
                break;
            default:
                $this->fail('Unbekannter Typ ' . $Spec['type']);
        }
    }

    private function assertEntryType(array $Spec, mixed $Value, int $VariableType, string $Where): void
    {
        switch ($Spec['type']) {
            case 'bool':
                $this->assertIsBool($Value, $Where);
                break;
            case 'string':
                $this->assertIsString($Value, $Where);
                break;
            case 'int':
                $this->assertIsInt($Value, $Where);
                $this->assertGreaterThanOrEqual($Spec['min'], $Value, $Where);
                $this->assertLessThanOrEqual($Spec['max'], $Value, $Where);
                break;
            case 'variableType':
                match ($VariableType) {
                    self::TypeBoolean => $this->assertIsBool($Value, $Where),
                    self::TypeInteger => $this->assertIsInt($Value, $Where),
                    self::TypeFloat   => $this->assertIsFloat($Value, $Where),
                    self::TypeString  => $this->assertIsString($Value, $Where),
                };
                break;
            default:
                $this->fail('Unbekannter Typ ' . $Spec['type']);
        }
    }
}
