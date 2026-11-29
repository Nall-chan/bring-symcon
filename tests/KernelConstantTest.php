<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Prüft den Quelltext auf Kernel-Konstanten, die es nicht in jeder unterstützten Symcon-Version gibt.
 * Die Stubs definieren alle Konstanten, eine fehlende Konstante fällt in den übrigen Tests daher nicht auf.
 */
class KernelConstantTest extends TestCase
{
    /**
     * Konstanten, die erst in neueren Symcon-Versionen existieren (Symcon 8.1 kennt sie nicht).
     * Erlaubt ist nur die Abfrage per defined('…') als Versionserkennung.
     */
    private const NotInAllVersions = '/(?<![\'"])\bINSTANCE_VISUALIZATION_TYPE_[A-Z_]+\b/';

    public function testNoVersionDependentKernelConstants(): void
    {
        $Root = dirname(__DIR__);
        $Files = array_merge(
            glob($Root . '/libs/*.php'),
            glob($Root . '/Bring */module.php')
        );
        $this->assertNotEmpty($Files);
        foreach ($Files as $File) {
            foreach (file($File) as $Index => $Line) {
                $Code = preg_replace('/^\s*(\*|\/\/).*$/', '', $Line);
                $this->assertDoesNotMatchRegularExpression(
                    self::NotInAllVersions,
                    $Code,
                    basename(dirname($File)) . '/' . basename($File) . ':' . ($Index + 1) . ' nutzt eine Kernel-Konstante, die es nicht in jeder Symcon-Version gibt'
                );
            }
        }
    }
}
