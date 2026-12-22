<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Test\Integration\Setup\Patch\Data;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Inventory\Setup\Patch\Data\CanonicalizeSourceItemSourceCodes;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class CanonicalizeSourceItemSourceCodesTest extends TestCase
{
    #[DbIsolation(true)]
    #[DataFixture(SourceFixture::class, ['source_code' => 'warehouse_alpha'])]
    #[DataFixture(SourceFixture::class, ['source_code' => 'Warehouse_Bravo'])]
    #[DataFixture(ProductFixture::class, ['sku' => 'case-sku', 'stock_item' => ['qty' => 42]])]
    public function testApplyRestoresTheSourceSpelling(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $table = $resource->getTableName('inventory_source_item');
        $connection->insertMultiple($table, [
            ['source_code' => 'WAREHOUSE_ALPHA', 'sku' => 'case-sku', 'quantity' => 5, 'status' => 1],
            ['source_code' => 'Warehouse_Bravo', 'sku' => 'case-sku', 'quantity' => 7, 'status' => 0],
        ]);
        $select = $connection->select()
            ->from($table, ['source_item_id', 'source_code', 'quantity', 'status'])
            ->where('sku = ?', 'case-sku')
            ->order('source_item_id');
        $expected = $connection->fetchAll($select);
        self::assertSame(['default', 'WAREHOUSE_ALPHA', 'Warehouse_Bravo'], array_column($expected, 'source_code'));
        $expected[1]['source_code'] = 'warehouse_alpha';

        $objectManager->create(CanonicalizeSourceItemSourceCodes::class)->apply();

        self::assertSame($expected, $connection->fetchAll($select));
    }
}
