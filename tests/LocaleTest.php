<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Prüft, dass jede Beschriftung der Module (Translate() in module.php, caption/label in form.json)
 * in der locale.json übersetzt ist und dass keine Übersetzung leer ist.
 */
class LocaleTest extends TestCase
{
    public static function modules(): array
    {
        return [['Bring Account'], ['Bring Configurator'], ['Bring List']];
    }

    #[DataProvider('modules')]
    public function testFormCaptionsAreTranslated(string $Module): void
    {
        $Locale = self::Locale($Module);
        $Form = json_decode(file_get_contents(__DIR__ . '/../' . $Module . '/form.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach (array_unique(self::FormTexts($Form)) as $Text) {
            $this->assertArrayHasKey($Text, $Locale, $Module . ': Formular-Text nicht übersetzt: ' . $Text);
        }
        // Beschriftungen, die das Modul selbst als Formular-Elemente zusammensetzt
        $Source = file_get_contents(__DIR__ . '/../' . $Module . '/module.php');
        preg_match_all('/\'caption\'\s*=>\s*\'((?:[^\'\\\\]|\\\\.)*)\'\s*[,\]\)]?\s*$/m', $Source, $Matches);
        foreach (array_unique($Matches[1]) as $Text) {
            $this->assertArrayHasKey($Text, $Locale, $Module . ': Beschriftung in module.php nicht übersetzt: ' . $Text);
        }
    }

    #[DataProvider('modules')]
    public function testTranslateCallsAreTranslated(string $Module): void
    {
        $Locale = self::Locale($Module);
        $Source = file_get_contents(__DIR__ . '/../' . $Module . '/module.php');
        preg_match_all('/->Translate\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'\s*\)/', $Source, $Matches);
        $this->addToAssertionCount(1);
        foreach (array_unique($Matches[1]) as $Text) {
            $Text = stripslashes($Text);
            $this->assertArrayHasKey($Text, $Locale, $Module . ': Translate() ohne Übersetzung: ' . $Text);
        }
    }

    #[DataProvider('modules')]
    public function testNoEmptyTranslations(string $Module): void
    {
        foreach (self::Locale($Module) as $Key => $Value) {
            $this->assertNotSame('', trim($Value), $Module . ': leere Übersetzung für ' . $Key);
        }
    }

    public function testAccountTranslatesHttpErrorTexts(): void
    {
        $Locale = self::Locale('Bring Account');
        $Source = file_get_contents(__DIR__ . '/../Bring Account/module.php');
        preg_match('/\$http_error\s*=\s*\[(.*?)\];/s', $Source, $Block);
        preg_match_all('/=>\s*\'([^\']+)\'/', $Block[1], $Matches);
        $this->assertNotEmpty($Matches[1]);
        foreach ($Matches[1] as $Text) {
            $this->assertArrayHasKey($Text, $Locale, 'HTTP-Text nicht übersetzt: ' . $Text);
        }
        foreach (['HTTP error', 'Connection error', 'Invalid response from server', 'Login error'] as $Text) {
            $this->assertArrayHasKey($Text, $Locale, $Text);
        }
    }

    private static function Locale(string $Module): array
    {
        $Json = json_decode(file_get_contents(__DIR__ . '/../' . $Module . '/locale.json'), true, 512, JSON_THROW_ON_ERROR);
        return $Json['translations']['de'];
    }

    /**
     * Alle Texte aus einem Formular, die übersetzt werden (caption, label, header, popup-Texte, Optionen).
     */
    private static function FormTexts(mixed $Node): array
    {
        $Texts = [];
        if (!is_array($Node)) {
            return $Texts;
        }
        foreach ($Node as $Key => $Value) {
            if (is_string($Key) && in_array($Key, ['caption', 'label', 'closeCaption', 'confirm', 'suffix', 'prefix'], true) && is_string($Value) && ($Value !== '')) {
                $Texts[] = $Value;
            } elseif (is_array($Value)) {
                $Texts = array_merge($Texts, self::FormTexts($Value));
            }
        }
        return $Texts;
    }
}
