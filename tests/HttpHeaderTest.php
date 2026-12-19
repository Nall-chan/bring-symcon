<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../libs/HttpHeader.php';

class HttpHeaderTest extends TestCase
{
    public function testParseRealResponseHeaders(): void
    {
        $Raw = "HTTP/1.1 200 \r\nDate: Sun, 25 Oct 2026 12:28:28 GMT\r\nContent-Type: image/jpeg;charset=UTF-8\r\nContent-Length: 6295\r\nVary: accept-encoding,Origin\r\nSet-Cookie: a=1\r\nSet-Cookie: b=2";
        $Headers = \Bring\HttpHeader::Parse($Raw);
        $this->assertSame('image/jpeg;charset=UTF-8', $Headers['content-type']);
        $this->assertSame('Sun, 25 Oct 2026 12:28:28 GMT', $Headers['date']);
        $this->assertSame(['a=1', 'b=2'], $Headers['set-cookie']);
        $this->assertArrayNotHasKey('http/1.1 200', $Headers);
        $this->assertCount(5, $Headers);
    }

    public function testParseFoldedAndWhitespace(): void
    {
        $Headers = \Bring\HttpHeader::Parse("X-Long:  first\r\n\tsecond\r\n third\r\nx-other : v \r\n");
        $this->assertSame('first second third', $Headers['x-long']);
        $this->assertSame('v', $Headers['x-other']);
    }

    public function testParseEmptyAndStatusOnly(): void
    {
        $this->assertSame([], \Bring\HttpHeader::Parse(''));
        $this->assertSame([], \Bring\HttpHeader::Parse("HTTP/2 204\r\n\r\n"));
    }

    public function testMimeType(): void
    {
        $this->assertSame('image/jpeg', \Bring\HttpHeader::MimeType(['content-type' => 'image/jpeg;charset=UTF-8']));
        $this->assertSame('application/json', \Bring\HttpHeader::MimeType(['content-type' => 'Application/JSON ; charset=utf-8']));
        $this->assertSame('text/plain', \Bring\HttpHeader::MimeType(['content-type' => ['text/html', 'text/plain']]));
        $this->assertSame('', \Bring\HttpHeader::MimeType([]));
    }

    public function testRetryAfter(): void
    {
        $Now = 1797691112;
        $Call = fn (string $Raw) => \Bring\HttpHeader::RetryAfter(\Bring\HttpHeader::Parse($Raw), 5, 900, $Now);
        // Header fehlt oder ist nicht auswertbar: eigene Pause
        $this->assertSame(5, $Call("HTTP/1.1 429 \r\nContent-Length: 0"));
        $this->assertSame(5, $Call('Retry-After: soon'));
        $this->assertSame(5, $Call('Retry-After: -3'));
        $this->assertSame(5, $Call('Retry-After: 1.5'));
        // Sekunden
        $this->assertSame(30, $Call('Retry-After: 30'));
        $this->assertSame(30, $Call("retry-after:  30 \r\n"));
        $this->assertSame(1, $Call('Retry-After: 0'));
        $this->assertSame(900, $Call('Retry-After: 86400'));
        // HTTP-Datum
        $this->assertSame(60, $Call('Retry-After: ' . gmdate('D, d M Y H:i:s', $Now + 60) . ' GMT'));
        $this->assertSame(1, $Call('Retry-After: ' . gmdate('D, d M Y H:i:s', $Now - 60) . ' GMT'));
        $this->assertSame(900, $Call('Retry-After: ' . gmdate('D, d M Y H:i:s', $Now + 86400) . ' GMT'));
        // Mehrfach vorhanden: der letzte Wert zählt
        $this->assertSame(20, $Call("Retry-After: 10\r\nRetry-After: 20"));
    }
}
