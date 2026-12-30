<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Inventory\Model\ResourceModel\FetchRowsByRequestedSku;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zend_Db_Expr;

class FetchRowsByRequestedSkuTest extends TestCase
{
    #[DataProvider('rowsProvider')]
    public function testExecute(
        array $skus,
        array $rows,
        array $candidates,
        array $matchedRows,
        array $expected
    ): void {
        $connection = $this->createMock(AdapterInterface::class);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects($this->once())->method('getConnection')->willReturn($connection);
        $firstSelect = $this->createMock(Select::class);
        $secondSelect = $this->createMock(Select::class);
        $firstSelect->expects($this->never())->method('columns');
        $queryCount = $candidates ? 2 : 1;
        $selects = [$firstSelect, $secondSelect];
        $fetchedRows = [$rows, $matchedRows];
        $fetchIndex = 0;
        $connection->expects($this->exactly($queryCount))->method('fetchAll')->willReturnCallback(
            function (Select $select) use (&$fetchIndex, $selects, $fetchedRows): array {
                $this->assertSame($selects[$fetchIndex], $select);
                return $fetchedRows[$fetchIndex++];
            }
        );
        $connection->expects($this->exactly(count($candidates)))->method('quote')->willReturnCallback(
            fn (string $sku): string => "'" . str_replace("'", "''", $sku) . "'"
        );
        if ($candidates) {
            $comparisons = [];
            foreach ($candidates as $index => $sku) {
                $quotedSku = "'" . str_replace("'", "''", (string) $sku) . "'";
                $comparisons[] = sprintf('IF(items.sku = %s, %d, NULL)', $quotedSku, $index);
            }
            $expression = new Zend_Db_Expr("CONCAT_WS(',', " . implode(', ', $comparisons) . ')');
            $connection->expects($this->once())->method('getConcatSql')
                ->with($comparisons, ',')->willReturn($expression);
            $secondSelect->expects($this->once())->method('columns')->with([
                'requested_sku_matches' => $expression,
            ])->willReturnSelf();
        } else {
            $connection->expects($this->never())->method('getConcatSql');
            $secondSelect->expects($this->never())->method('columns');
        }
        $selectIndex = 0;
        $requestedLists = [array_map('strval', $skus), $candidates];
        $createSelect = function (array $requestedSkus) use (&$selectIndex, $requestedLists, $selects): Select {
            $this->assertSame($requestedLists[$selectIndex], $requestedSkus);
            return $selects[$selectIndex++];
        };

        $result = (new FetchRowsByRequestedSku($resource))->execute($skus, 'items.sku', $createSelect);

        $this->assertSame($queryCount, $selectIndex);
        $this->assertSame($expected, $result);
        foreach ($result as $row) {
            $this->assertArrayNotHasKey('requested_sku_matches', $row);
        }
    }

    public static function rowsProvider(): array
    {
        $plainRow = ['sku' => 'Case-1', 'quantity' => '12'];
        $numericRow = ['sku' => '52', 'quantity' => '12'];
        $accentedRow = ['sku' => 'É-1', 'quantity' => '12'];
        $sharpRow = ['sku' => 'Mixß-52', 'quantity' => '58'];
        $secondAccentedRow = ['sku' => 'Ö-2', 'quantity' => '24'];
        $upperRow = ['sku' => 'AB', 'quantity' => '10'];
        $lowerRow = ['sku' => 'ab', 'quantity' => '20'];
        return [
            'ASCII case and missing plain SKU' => [
                ['case-1', 'missing'], [$plainRow], [], [], ['case-1' => $plainRow],
            ],
            'exact spellings win on a case-sensitive column' => [
                ['AB', 'ab'], [$upperRow, $lowerRow], [], [], ['AB' => $upperRow, 'ab' => $lowerRow],
            ],
            'second query resolves separate rows and omits missing SKU' => [
                ['é-1', 'ö-2', 'missing'],
                [$accentedRow, $secondAccentedRow],
                ['é-1', 'ö-2', 'missing'],
                [
                    $secondAccentedRow + ['requested_sku_matches' => '1'],
                    $accentedRow + ['requested_sku_matches' => '0'],
                ],
                ['é-1' => $accentedRow, 'ö-2' => $secondAccentedRow],
            ],
            'integer-like SKU' => [[52], [$numericRow], [], [], [52 => $numericRow]],
            'no rows including non-ASCII SKU' => [['é-1'], [], [], [], []],
            'one row equals two unresolved spellings' => [
                ['É-1', 'é-1', 'e-1'],
                [$accentedRow],
                ['é-1', 'e-1'],
                [$accentedRow + ['requested_sku_matches' => '0,1']],
                ['É-1' => $accentedRow, 'é-1' => $accentedRow, 'e-1' => $accentedRow],
            ],
            'reverse request order' => [
                ['e-1', 'é-1', 'É-1'],
                [$accentedRow],
                ['e-1', 'é-1'],
                [$accentedRow + ['requested_sku_matches' => '0,1']],
                ['e-1' => $accentedRow, 'é-1' => $accentedRow, 'É-1' => $accentedRow],
            ],
            'database rejects distinct sharp S' => [
                ['Mixß-52', 'Mixẞ-52'],
                [$sharpRow],
                ['Mixẞ-52'],
                [$sharpRow + ['requested_sku_matches' => '']],
                ['Mixß-52' => $sharpRow],
            ],
            'trailing space and quoted literal' => [
                ['Case-1 ', "é'1"],
                [$plainRow],
                ['Case-1 ', "é'1"],
                [$plainRow + ['requested_sku_matches' => '0']],
                ['Case-1 ' => $plainRow],
            ],
            'candidate containing SQL alias text' => [
                ['Só as 1', 'É-1'], [$accentedRow], ['Só as 1'], [], ['É-1' => $accentedRow],
            ],
            'integer-like candidate stays a string' => [
                [52], [$accentedRow], ['52'], [], [],
            ],
        ];
    }
}
