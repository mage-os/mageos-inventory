<?php
/**
 * Copyright 2026 Mage-OS
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Integration\Setup\Patch\Data;

use Magento\Framework\App\ResourceConnection;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryApi\Test\Fixture\Stock as StockFixture;
use Magento\InventoryCatalog\Setup\Patch\Data\CanonicalizeStockSourceLinkSourceCodes;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class CanonicalizeStockSourceLinkSourceCodesTest extends TestCase
{
    #[DbIsolation(true)]
    #[DataFixture(SourceFixture::class, ['source_code' => 'warehouse_alpha'])]
    #[DataFixture(SourceFixture::class, ['source_code' => 'Warehouse_Bravo'])]
    #[DataFixture(StockFixture::class, as: 'stock')]
    public function testApplyRestoresTheSourceSpellingExceptForTheDefaultSource(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $table = $resource->getTableName('inventory_source_stock_link');
        $stockId = (int) DataFixtureStorageManager::getStorage()->get('stock')->getStockId();
        $connection->insertMultiple($table, [
            ['stock_id' => $stockId, 'source_code' => 'WAREHOUSE_ALPHA', 'priority' => 1],
            ['stock_id' => $stockId, 'source_code' => 'Warehouse_Bravo', 'priority' => 2],
            ['stock_id' => $stockId, 'source_code' => 'Default', 'priority' => 3],
        ]);
        $select = $connection->select()->from($table)->order('link_id');
        $expected = $connection->fetchAll($select);
        foreach ($expected as &$link) {
            if ($link['source_code'] === 'WAREHOUSE_ALPHA') {
                $link['source_code'] = 'warehouse_alpha';
            }
        }
        unset($link);

        $objectManager->create(CanonicalizeStockSourceLinkSourceCodes::class)->apply();

        self::assertSame($expected, $connection->fetchAll($select));
    }
}
