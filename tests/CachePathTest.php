<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../libs/CachePath.php';

class CachePathTest extends TestCase
{
    public static function validLocales(): array
    {
        return [['de-DE'], ['en_US'], ['de'], ['fr-CH'], ['pt-BR']];
    }

    public static function invalidLocales(): array
    {
        return [[''], ['../../etc/passwd'], ['de/../x'], ['de-DE.json'], ['de DE'], ['d'], ["de\x00"], ['..']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('validLocales')]
    public function testValidLocale(string $Locale): void
    {
        $this->assertTrue(\Bring\CachePath::IsValidLocale($Locale));
        $this->assertSame('/c/article.' . $Locale . '.json', \Bring\CachePath::CatalogFile('/c', $Locale));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidLocales')]
    public function testInvalidLocale(string $Locale): void
    {
        $this->assertFalse(\Bring\CachePath::IsValidLocale($Locale));
        $this->assertSame('', \Bring\CachePath::CatalogFile('/c', $Locale));
    }

    public function testIconFileSimpleName(): void
    {
        $this->assertSame('/c/zwiebelmett.png', \Bring\CachePath::IconFile('/c', 'zwiebelmett'));
        $this->assertSame('/c/baby-windeln_2.png', \Bring\CachePath::IconFile('/c', 'baby-windeln_2'));
    }

    public static function hostileNames(): array
    {
        return [['../../evil'], ['..\\..\\evil'], ['a/b'], ['/etc/passwd'], ['a b'], ["x\x00y"], ['é'], [''], ['..']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('hostileNames')]
    public function testIconFileStaysInDirectory(string $Name): void
    {
        $File = \Bring\CachePath::IconFile('/c', $Name);
        $this->assertMatchesRegularExpression('#^/c/[a-z0-9_-]+\.png$#', $File);
    }

    public function testIconFileDifferentNamesDoNotCollide(): void
    {
        $this->assertNotSame(
            \Bring\CachePath::IconFile('/c', 'a b'),
            \Bring\CachePath::IconFile('/c', 'a_b')
        );
        $this->assertNotSame(
            \Bring\CachePath::IconFile('/c', 'a/b'),
            \Bring\CachePath::IconFile('/c', 'a b')
        );
    }

    public function testUrlSegmentEncodesSeparators(): void
    {
        $this->assertSame('..%2F..%2Fevil', \Bring\CachePath::UrlSegment('../../evil'));
        $this->assertSame('a%20b%3Fx%3D1%23', \Bring\CachePath::UrlSegment('a b?x=1#'));
    }

    public function testIsPng(): void
    {
        $this->assertTrue(\Bring\CachePath::IsPng("\x89PNG\r\n\x1a\nrest"));
        $this->assertFalse(\Bring\CachePath::IsPng(''));
        $this->assertFalse(\Bring\CachePath::IsPng('<!DOCTYPE html>'));
    }
}
