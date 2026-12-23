<?php
/**
 * Copyright 2026 Mage-OS
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryLowQuantityNotification\Test\Integration\Setup\Patch\Data;

use Magento\Framework\App\ResourceConnection;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryLowQuantityNotification\Setup\Patch\Data\CanonicalizeNotificationSourceCodes;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class CanonicalizeNotificationSourceCodesTest extends TestCase
{
    #[DbIsolation(true)]
    #[DataFixture(SourceFixture::class, ['source_code' => 'warehouse_alpha'])]
    #[DataFixture(SourceFixture::class, ['source_code' => '42'])]
    public function testApplyRestoresTheSourceSpelling(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $table = $resource->getTableName('inventory_low_stock_notification_configuration');
        $connection->insertMultiple($table, [
            ['source_code' => 'WAREHOUSE_ALPHA', 'sku' => 'case-sku-1', 'notify_stock_qty' => 5],
            ['source_code' => 'Warehouse_Alpha', 'sku' => 'case-sku-2', 'notify_stock_qty' => null],
            ['source_code' => 'warehouse_alpha', 'sku' => 'case-sku-3', 'notify_stock_qty' => 7],
            ['source_code' => 'Default', 'sku' => 'case-sku-4', 'notify_stock_qty' => 8],
            ['source_code' => '42', 'sku' => 'case-sku-5', 'notify_stock_qty' => 9],
            ['source_code' => 'Deleted_Source', 'sku' => 'case-sku-6', 'notify_stock_qty' => 10],
        ]);

        $objectManager->create(CanonicalizeNotificationSourceCodes::class)->apply();

        self::assertSame(
            [
                ['source_code' => 'warehouse_alpha', 'sku' => 'case-sku-1', 'notify_stock_qty' => '5.0000'],
                ['source_code' => 'warehouse_alpha', 'sku' => 'case-sku-2', 'notify_stock_qty' => null],
                ['source_code' => 'warehouse_alpha', 'sku' => 'case-sku-3', 'notify_stock_qty' => '7.0000'],
                ['source_code' => 'default', 'sku' => 'case-sku-4', 'notify_stock_qty' => '8.0000'],
                ['source_code' => '42', 'sku' => 'case-sku-5', 'notify_stock_qty' => '9.0000'],
                ['source_code' => 'Deleted_Source', 'sku' => 'case-sku-6', 'notify_stock_qty' => '10.0000'],
            ],
            $connection->fetchAll(
                $connection->select()->from($table)->where('sku LIKE ?', 'case-sku-%')->order('sku')
            )
        );
    }
}
