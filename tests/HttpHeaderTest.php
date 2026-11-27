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
}
