<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../libs/BringAPI.php';
require_once __DIR__ . '/../libs/Constants.php';

class BringApiTest extends TestCase
{
    private const Uuid = '527a5b13-88b9-4743-a693-3de79cabe093';

    public static function validUuids(): array
    {
        return [[self::Uuid], ['527A5B13-88B9-4743-A693-3DE79CABE093']];
    }

    public static function invalidUuids(): array
    {
        return [[''], ['../../x'], [self::Uuid . '/details'], [self::Uuid . "\n"], ['527a5b13-88b9-4743-a693'], ['g27a5b13-88b9-4743-a693-3de79cabe093'], [' ' . self::Uuid]];
    }

    #[DataProvider('validUuids')]
    public function testValidUuid(string $Uuid): void
    {
        $this->assertTrue(\Bring\Api::IsValidUuid($Uuid));
    }

    #[DataProvider('invalidUuids')]
    public function testInvalidUuid(string $Uuid): void
    {
        $this->assertFalse(\Bring\Api::IsValidUuid($Uuid));
    }

    /**
     * Die Frage nach dem Benutzer geht nicht an Bring: Das Konto erkennt sie an der Methode, die Kinder zeigen
     * die Antwort als Zusammenfassung (SetSummary).
     */
    public function testGetUserIsAnsweredByTheAccount(): void
    {
        $Data = json_decode(\Bring\Api::GetUser(), true);
        $this->assertSame(\Bring\FlowToParent::MethodGetUser, $Data[\Bring\FlowToParent::Method]);
        $this->assertSame(\Bring\GUID::SendToIO, $Data[\Bring\FlowToParent::DataID]);
        $this->assertNotContains(\Bring\FlowToParent::MethodGetUser, [\Bring\Api\RequestMethod::GET, \Bring\Api\RequestMethod::POST, \Bring\Api\RequestMethod::PUT]);
        $Account = (string) file_get_contents(__DIR__ . '/../Bring Account/module.php');
        // Die Abfrage steht vor der Statusprüfung und vor jeder Anfrage an Bring
        $this->assertLessThan(strpos($Account, 'switch ($this->GetStatus())', strpos($Account, 'function ForwardData')), strpos($Account, 'FlowToParent::MethodGetUser'));
        foreach (['Bring Account', 'Bring Configurator', 'Bring List'] as $Module) {
            $this->assertStringContainsString('$this->SetSummary(', (string) file_get_contents(__DIR__ . '/../' . $Module . '/module.php'), $Module);
        }
    }

    public function testUrlsContainEncodedUuid(): void
    {
        $Cases = [
            \Bring\Api::GetList(self::Uuid)                                  => 'bringlists/' . self::Uuid,
            \Bring\Api::GetListDetail(self::Uuid)                            => 'bringlists/' . self::Uuid . '/details',
            \Bring\Api::AddItem(self::Uuid, 'Milch', '')                     => 'bringlists/' . self::Uuid,
            \Bring\Api::AddToRecentlyItem(self::Uuid, 'Milch', '')           => 'bringlists/' . self::Uuid,
            \Bring\Api::RemoveItem(self::Uuid, 'Milch')                      => 'bringlists/' . self::Uuid,
            \Bring\Api::ChangeMultipleItems(self::Uuid, [])                  => 'bringlists/' . self::Uuid . '/items',
            \Bring\Api::SendNotification(self::Uuid, 'CHANGED_LIST')         => 'bringnotifications/lists/' . self::Uuid,
        ];
        foreach ($Cases as $Json => $Url) {
            $this->assertSame($Url, json_decode($Json, true)[\Bring\FlowToParent::Url]);
        }
    }

    public function testHostileUuidCannotLeavePath(): void
    {
        $Hostile = '../../bringusers/%%%UserUuid%%%/lists?x=1#';
        foreach ([\Bring\Api::GetList($Hostile), \Bring\Api::GetListDetail($Hostile), \Bring\Api::AddItem($Hostile, 'a', ''), \Bring\Api::SendNotification($Hostile, 'CHANGED_LIST')] as $Json) {
            $Url = json_decode($Json, true)[\Bring\FlowToParent::Url];
            $this->assertStringNotContainsString('?', $Url);
            $this->assertStringNotContainsString('#', $Url);
            $this->assertStringNotContainsString('%%%', $Url);
            $this->assertSame(1, preg_match('#^bring(lists|notifications/lists)/[^/]+(/(details|items))?$#', $Url), $Url);
        }
    }
}
