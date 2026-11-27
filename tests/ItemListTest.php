<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../libs/ItemList.php';

class ItemListTest extends TestCase
{
    public static function lines(): array
    {
        return [
            'nur Name'                 => ['Milch', 'Milch', ''],
            'mit Spezifikation'        => ['Milch (3,5%)', 'Milch', '3,5%'],
            'Leerzeichen'              => ['  Milch   ( fettarm )  ', 'Milch', 'fettarm'],
            'leere Klammer'            => ['Milch ()', 'Milch', ''],
            'Klammer ohne Name'        => ['(nur Text)', '', 'nur Text'],
            'leer'                     => ['', '', ''],
            'nur Leerzeichen'          => ['   ', '', ''],
            'letzte Klammer zählt'     => ['Käse (Gouda) (jung)', 'Käse (Gouda)', 'jung'],
            'Klammer nicht am Ende'    => ['Milch (fett) extra', 'Milch (fett) extra', ''],
            'Umlaute'                  => ['Äpfel (süß)', 'Äpfel', 'süß'],
        ];
    }

    #[DataProvider('lines')]
    public function testDecode(string $Line, string $Name, string $Specification): void
    {
        $this->assertSame(['itemId' => $Name, 'specification' => $Specification], \Bring\ItemList::Decode($Line));
    }

    public function testParseIgnoresEmptyLinesAndDuplicates(): void
    {
        $Result = \Bring\ItemList::Parse("Milch (1l)\r\n\r\n  \nBrot\nMilch (2l)\r\n");
        $this->assertSame(['Milch' => '1l', 'Brot' => ''], $Result);
        $this->assertSame([], \Bring\ItemList::Parse(''));
    }

    public function testNumericItemNamesStayStrings(): void
    {
        $Diff = \Bring\ItemList::Diff('', "7up\n123");
        $this->assertSame('123', $Diff['add'][1]['itemId']);
    }

    public function testDiffAdd(): void
    {
        $Diff = \Bring\ItemList::Diff("Milch\nBrot", "Milch\nBrot\nEier (10)");
        $this->assertSame([['itemId' => 'Eier', 'specification' => '10']], $Diff['add']);
        $this->assertSame([], $Diff['delete']);
        $this->assertSame([], $Diff['change']);
    }

    public function testDiffDelete(): void
    {
        $Diff = \Bring\ItemList::Diff("Milch (1l)\nBrot", 'Brot');
        $this->assertSame([['itemId' => 'Milch', 'specification' => '1l']], $Diff['delete']);
        $this->assertSame([], $Diff['add']);
        $this->assertSame([], $Diff['change']);
    }

    public function testDiffChangeSpecification(): void
    {
        $Diff = \Bring\ItemList::Diff("Milch (1l)\nBrot", "Milch (2l)\nBrot");
        $this->assertSame([['itemId' => 'Milch', 'specification' => '2l']], $Diff['change']);
        $this->assertSame([], $Diff['add']);
        $this->assertSame([], $Diff['delete']);
    }

    public function testDiffRemoveSpecification(): void
    {
        $Diff = \Bring\ItemList::Diff('Milch (1l)', 'Milch');
        $this->assertSame([['itemId' => 'Milch', 'specification' => '']], $Diff['change']);
    }

    public function testDiffClearTextboxDeletesAllWithoutEmptyItem(): void
    {
        $Diff = \Bring\ItemList::Diff("Milch\nBrot", '');
        $this->assertCount(2, $Diff['delete']);
        $this->assertSame([], $Diff['add']);
        $this->assertSame([], $Diff['change']);
    }

    public function testDiffFromEmptyTextbox(): void
    {
        $Diff = \Bring\ItemList::Diff('', "Milch\n\nBrot\n");
        $this->assertCount(2, $Diff['add']);
        $this->assertSame([], $Diff['delete']);
    }

    public function testDiffDuplicateLinesCountOnce(): void
    {
        $Diff = \Bring\ItemList::Diff('Milch', "Milch\nMilch\nMilch");
        $this->assertSame(['add' => [], 'delete' => [], 'change' => []], $Diff);
        $Diff = \Bring\ItemList::Diff("Milch\nMilch", 'Brot');
        $this->assertCount(1, $Diff['delete']);
        $this->assertCount(1, $Diff['add']);
    }

    public function testDiffUnchanged(): void
    {
        $Text = "Milch (1l)\nBrot";
        $this->assertSame(['add' => [], 'delete' => [], 'change' => []], \Bring\ItemList::Diff($Text, $Text));
        $this->assertSame(['add' => [], 'delete' => [], 'change' => []], \Bring\ItemList::Diff($Text, "Milch (1l)\r\nBrot\r\n"));
    }

    public function testDiffMixed(): void
    {
        $Diff = \Bring\ItemList::Diff("A\nB (1)\nC", "B (2)\nC\nD");
        $this->assertSame([['itemId' => 'D', 'specification' => '']], $Diff['add']);
        $this->assertSame([['itemId' => 'A', 'specification' => '']], $Diff['delete']);
        $this->assertSame([['itemId' => 'B', 'specification' => '2']], $Diff['change']);
    }

    public function testUpperFirst(): void
    {
        $this->assertSame('Milch', \Bring\ItemList::UpperFirst('milch'));
        $this->assertSame('Äpfel', \Bring\ItemList::UpperFirst('äpfel'));
        $this->assertSame('Öl', \Bring\ItemList::UpperFirst('öl'));
        $this->assertSame('', \Bring\ItemList::UpperFirst(''));
        $this->assertSame('1x', \Bring\ItemList::UpperFirst('1x'));
    }

    public function testRemovedNames(): void
    {
        $Old = ['purchase' => [['name' => 'A'], ['name' => 'B']], 'recently' => [['name' => 'C']]];
        $New = ['purchase' => [['name' => 'B']], 'recently' => [['name' => 'A']]];
        $this->assertSame(['C'], \Bring\ItemList::RemovedNames($Old, $New));
        $this->assertSame([], \Bring\ItemList::RemovedNames([], $New));
        $this->assertSame(['A', 'B', 'C'], \Bring\ItemList::RemovedNames($Old, []));
    }
}
