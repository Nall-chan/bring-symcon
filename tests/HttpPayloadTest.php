<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../libs/HttpPayload.php';

/**
 * Prüft, wie die Daten einer POST- oder PUT-Anfrage an Bring verpackt werden.
 */
class HttpPayloadTest extends TestCase
{
    public function testJsonObjectIsSentUnchanged(): void
    {
        $ContentType = '';
        $Json = '{"arguments":["Käse & Brot"],"listNotificationType":"URGENT_MESSAGE"}';
        $this->assertSame($Json, \Bring\HttpPayload::Build([$Json], $ContentType));
        $this->assertSame('application/json; charset=utf-8', $ContentType);
    }

    public function testNamedValuesAreSentAsFormData(): void
    {
        $ContentType = '';
        $Body = \Bring\HttpPayload::Build(['purchase' => 'Käse & Brot', 'specification' => '500 g', 'uuid' => 'a-b'], $ContentType);
        $this->assertSame('application/x-www-form-urlencoded;charset=UTF-8', $ContentType);
        $this->assertSame('purchase=K%C3%A4se+%26+Brot&specification=500+g&uuid=a-b', $Body);
        parse_str($Body, $Decoded);
        $this->assertSame(['purchase' => 'Käse & Brot', 'specification' => '500 g', 'uuid' => 'a-b'], $Decoded);
    }

    public function testEmptyPayloadIsEmptyFormData(): void
    {
        $ContentType = '';
        $this->assertSame('', \Bring\HttpPayload::Build([], $ContentType));
        $this->assertSame(\Bring\HttpPayload::ContentTypeForm, $ContentType);
    }

    /**
     * Nur ein JSON-Objekt in Index 0 gilt als JSON. Leere Texte, Zahlen und Texte ohne "{" am Anfang
     * dürfen weder eine Warnung auslösen noch als JSON gesendet werden.
     */
    public function testOtherValuesInIndexZeroAreFormData(): void
    {
        foreach ([[''], ['text'], [' {"a":1}'], [5], [['a' => 1]], ['remove' => '{x}']] as $Payload) {
            $ContentType = '';
            $this->assertSame(http_build_query($Payload), \Bring\HttpPayload::Build($Payload, $ContentType), json_encode($Payload));
            $this->assertSame(\Bring\HttpPayload::ContentTypeForm, $ContentType, json_encode($Payload));
        }
    }

    /**
     * Das Konto verpackt die Daten nur über diese Klasse und hält die Pause nach HTTP 429 ein.
     */
    public function testAccountUsesPayloadAndRateLimit(): void
    {
        $Source = (string) file_get_contents(__DIR__ . '/../Bring Account/module.php');
        $this->assertStringContainsString('\Bring\HttpPayload::Build($Payload, $ContentType)', $Source);
        $this->assertStringNotContainsString('function BuildPayload', $Source);
        $this->assertStringContainsString('\Bring\HttpHeader::RetryAfter(', $Source);
        // Die Pause wird vor dem Aufbau der Anfrage geprüft
        $this->assertLessThan(strpos($Source, 'curl_init()'), strpos($Source, '$this->BlockedUntil - time()'));
        // und überdauert ApplyChanges (kein Zurücksetzen dort)
        $this->assertSame(1, substr_count($Source, '$this->BlockedUntil = 0;'));
        $Apply = substr($Source, (int) strpos($Source, 'public function ApplyChanges'), 900);
        $this->assertStringNotContainsString('BlockedUntil', $Apply);
    }
}
