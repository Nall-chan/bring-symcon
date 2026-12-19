<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Prüft die Instanz-Kachel von Bring List (libs/tile, Bring List/tile.js) gegen die Regeln
 * aus .claude-rules/kachel-html-sdk.md und kachel-design.md.
 */
class TileTest extends TestCase
{
    private const TileDir = __DIR__ . '/../libs/tile/';
    private const ModuleDir = __DIR__ . '/../Bring List/';

    /**
     * Flags wie in BringList::TileJsonFlags.
     */
    private const TileJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function testTileFilesAndPlaceholders(): void
    {
        $Html = (string) file_get_contents(self::TileDir . 'tile.html');
        foreach (['/*CONFIG*/null', '/*STYLE*/', '/*CORE*/', '/*MODULE*/'] as $Placeholder) {
            $this->assertSame(1, substr_count($Html, $Placeholder), 'Platzhalter fehlt oder ist doppelt: ' . $Placeholder);
        }
        $this->assertFileExists(self::TileDir . 'tile.css');
        $this->assertFileExists(self::TileDir . 'tile.js');
        $this->assertFileExists(self::ModuleDir . 'tile.js');
        $this->assertFileDoesNotExist(self::ModuleDir . 'module.html', 'Die alte Kachel wurde ersetzt');
        // Symcon-App: kein Zoom der Kachel
        $this->assertStringContainsString('user-scalable=no', $Html);
    }

    /**
     * Der Zurück-Workaround muss vor allem anderen im Kachel-Skript stehen.
     */
    public function testBackWorkaroundComesFirst(): void
    {
        $Script = (string) file_get_contents(self::TileDir . 'tile.js');
        $Workaround = strpos($Script, "nav.type === 'back_forward'");
        $this->assertNotFalse($Workaround);
        $this->assertStringContainsString('history.back();', $Script);
        foreach (['window.BR_CONFIG', 'document.getElementById', 'addEventListener'] as $Later) {
            $this->assertGreaterThan($Workaround, strpos($Script, $Later), $Later . ' steht vor dem Zurück-Workaround');
        }
    }

    /**
     * color-scheme an der ganzen Seite lässt den Browser das iframe deckend zeichnen (dunkles Design).
     */
    public function testColorSchemeOnlyOnInputs(): void
    {
        $Css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(self::TileDir . 'tile.css'));
        preg_match_all('/([^{}]+)\{([^{}]*color-scheme[^{}]*)\}/', $Css, $Matches, PREG_SET_ORDER);
        $this->assertNotEmpty($Matches);
        foreach ($Matches as $Match) {
            $this->assertSame('select, input', trim($Match[1]), 'color-scheme nur an Eingabefeldern');
        }
        foreach ([self::TileDir . 'tile.js', self::ModuleDir . 'tile.js'] as $File) {
            $this->assertStringNotContainsStringIgnoringCase('colorScheme', (string) file_get_contents($File));
        }
    }

    /**
     * Feste Farben stehen nur im :root (Rückfallwerte und Zustandsfarben), sonst nur Variablen der Visu.
     */
    public function testColorsOnlyFromVariables(): void
    {
        $Css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(self::TileDir . 'tile.css'));
        $Rest = (string) preg_replace('/:root\s*\{[^}]*\}/', '', $Css, 1, $Count);
        $this->assertSame(1, $Count);
        // Erlaubt: Schatten in halbtransparentem Schwarz (#0004)
        $Rest = str_replace('#0004', '', $Rest);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b|\brgba?\(|\bhsla?\(/', $Rest);
        foreach ([self::TileDir . 'tile.js', self::ModuleDir . 'tile.js'] as $File) {
            $this->assertDoesNotMatchRegularExpression('/[\'"]#[0-9a-fA-F]{3,8}[\'"]|\brgba?\(/', (string) file_get_contents($File), basename(dirname($File)));
        }
    }

    /**
     * Jeder Text der Kachel steht in BringList::TileTexts (Rückfall ohne Visu) und ist übersetzt.
     */
    public function testTileTextsAreTranslated(): void
    {
        $Texts = self::TileTexts();
        $this->assertNotEmpty($Texts);
        $Locale = json_decode((string) file_get_contents(self::ModuleDir . 'locale.json'), true, 512, JSON_THROW_ON_ERROR)['translations']['de'];
        foreach ($Texts as $Text) {
            $this->assertArrayHasKey($Text, $Locale, 'Text der Kachel nicht übersetzt: ' . $Text);
        }
        $Scripts = file_get_contents(self::TileDir . 'tile.js') . file_get_contents(self::ModuleDir . 'tile.js');
        // Direkt übersetzte Texte der Skripte
        preg_match_all('/\bT\(\'((?:[^\'\\\\]|\\\\.)*)\'\)/', $Scripts, $Matches);
        $this->assertNotEmpty($Matches[1]);
        foreach (array_unique($Matches[1]) as $Text) {
            $this->assertContains(stripslashes($Text), $Texts, 'Text fehlt in TileTexts: ' . $Text);
        }
        // Texte, die das Modul als Schlüssel an die Kachel schickt (Zustand, Hinweise)
        $Source = (string) file_get_contents(self::ModuleDir . 'module.php');
        preg_match_all('/PushTileNotice\(\'([^\']+)\'/', $Source, $Notices);
        preg_match('/function GetTileStateText\(\): string\s*\{(.*?)\n    \}/s', $Source, $State);
        preg_match_all('/return \'([^\']+)\';/', $State[1] ?? '', $States);
        $Keys = array_merge($Notices[1], $States[1]);
        $this->assertGreaterThanOrEqual(4, count($Keys));
        foreach (array_unique($Keys) as $Text) {
            $this->assertContains($Text, $Texts, 'Text fehlt in TileTexts: ' . $Text);
        }
        // Kein Text in TileTexts, den die Kachel nicht verwendet
        foreach ($Texts as $Text) {
            $this->assertTrue(
                str_contains($Scripts, "'" . addcslashes($Text, "'") . "'") || in_array($Text, $Keys, true),
                'Text in TileTexts wird nicht verwendet: ' . $Text
            );
        }
    }

    /**
     * Die Kachel ist immer angemeldet: Die frühere Eigenschaft zum Abschalten gibt es nicht mehr.
     */
    public function testTileIsAlwaysRegistered(): void
    {
        $Source = (string) file_get_contents(self::ModuleDir . 'module.php');
        $this->assertStringNotContainsString('EnableTileDisplay', $Source);
        $this->assertStringNotContainsString('EnableTileDisplay', (string) file_get_contents(self::ModuleDir . 'form.json'));
        $this->assertStringNotContainsString('EnableTileDisplay', (string) file_get_contents(__DIR__ . '/../libs/Constants.php'));
        // Jede Kachel muss die Aktion zum Nachladen beantworten
        $this->assertStringContainsString('case \Bring\TileAction::Reload:', $Source);
        $this->assertStringContainsString("BR.act('TileReload', true)", (string) file_get_contents(self::TileDir . 'tile.js'));
    }

    /**
     * Die eingebetteten Daten der Kachel (BringList::GetVisualizationTile) dürfen bei keinem Artikelnamen
     * das Script-Tag verlassen.
     */
    public function testTileEmbeddingIsSafe(): void
    {
        $Source = (string) file_get_contents(self::ModuleDir . 'module.php');
        $this->assertStringContainsString('private const TileJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;', $Source);
        $Names = ["Kinder's", "'+alert(1)+'", '</script><script>alert(1)</script>', 'a"b', "line\nbreak", "\u{2028}x", '\\', '<!--', 'Brötchen'];
        $Config = ['data' => ['purchase' => []], 'catalog' => $Names];
        foreach ($Names as $Name) {
            $Config['data']['purchase'][] = ['name' => $Name, 'specification' => $Name, 'icon' => ''];
        }
        $Json = json_encode($Config, self::TileJsonFlags);
        $this->assertIsString($Json);
        foreach (['<', '>', '&', "'", "\n", "\u{2028}"] as $Char) {
            $this->assertStringNotContainsString($Char, $Json);
        }
        $this->assertSame($Config, json_decode($Json, true));
    }

    /**
     * @return string[] Texte aus BringList::TileTexts
     */
    private static function TileTexts(): array
    {
        $Source = (string) file_get_contents(self::ModuleDir . 'module.php');
        if (!preg_match('/private const TileTexts = \[(.*?)\];/s', $Source, $Block)) {
            return [];
        }
        preg_match_all('/\'((?:[^\'\\\\]|\\\\.)*)\'/', $Block[1], $Matches);
        return array_map('stripslashes', $Matches[1]);
    }
}
