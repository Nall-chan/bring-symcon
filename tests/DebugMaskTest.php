<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../libs/DebugMask.php';

class DebugMaskTest extends TestCase
{
    public function testDataMasksSecretsRecursively(): void
    {
        $Result = \Bring\DebugMask::Data([
            'email'         => 'a@b.de',
            'password'      => 'geheim',
            'access_token'  => 'abc.def',
            'nested'        => ['Refresh_Token' => 'xyz'],
            'expires_in'    => 3600
        ]);
        $this->assertSame('a@b.de', $Result['email']);
        $this->assertSame(3600, $Result['expires_in']);
        $this->assertSame('*** (6 chars)', $Result['password']);
        $this->assertSame('*** (7 chars)', $Result['access_token']);
        $this->assertSame('*** (3 chars)', $Result['nested']['Refresh_Token']);
    }

    public function testHeaderLines(): void
    {
        $Result = \Bring\DebugMask::HeaderLines([
            'X-BRING-CLIENT: webApp',
            'Authorization: Bearer secret',
            'Cookie: refresh_token=secret'
        ]);
        $this->assertSame('X-BRING-CLIENT: webApp', $Result[0]);
        $this->assertStringNotContainsString('secret', $Result[1]);
        $this->assertStringStartsWith('Authorization: ', $Result[1]);
        $this->assertStringNotContainsString('secret', $Result[2]);
    }

    public function testHeaderBlock(): void
    {
        $Result = \Bring\DebugMask::HeaderBlock("GET / HTTP/1.1\r\nhost: x\r\nAUTHORIZATION: Bearer secret\r\n\r\n");
        $this->assertStringNotContainsString('secret', $Result);
        $this->assertStringContainsString('host: x', $Result);
    }

    public function testBodyJsonIsMasked(): void
    {
        $Result = \Bring\DebugMask::Body('{"uuid":"1","access_token":"secret","refresh_token":"secret2"}', 'application/json');
        $this->assertIsArray($Result);
        $this->assertSame('1', $Result['uuid']);
        $this->assertStringNotContainsString('secret', json_encode($Result));
    }

    public function testBodyTextIsMasked(): void
    {
        $Result = \Bring\DebugMask::Body('email=a%40b.de&password=secret&x=1', 'text/plain');
        $this->assertStringNotContainsString('secret', $Result);
        $this->assertStringContainsString('x=1', $Result);
    }

    public function testBodyImageOnlyShowsSize(): void
    {
        $this->assertSame('[image/jpeg, 4 bytes]', \Bring\DebugMask::Body("\xFF\xD8\xFF\xE0", 'image/jpeg'));
    }

    public function testImageDataUri(): void
    {
        $Result = \Bring\DebugMask::Image('data:image/jpeg;base64,AAAA');
        $this->assertStringStartsWith('[image/jpeg, ', $Result);
        $this->assertSame('text', \Bring\DebugMask::Image('text'));
        $this->assertFalse(\Bring\DebugMask::Image(false));
    }
}
