<?php
/**
 * Copyright 2026 Mage-OS
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryLowQuantityNotification\Test\Integration\Model;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryCatalogApi\Api\BulkInventoryTransferInterface;
use Magento\InventoryCatalogApi\Api\BulkSourceAssignInterface;
use Magento\InventoryLowQuantityNotificationApi\Api\Data\SourceItemConfigurationInterfaceFactory;
use Magento\InventoryLowQuantityNotificationApi\Api\SourceItemConfigurationsSaveInterface;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Tests that notification quantities stay consistent when a source code is submitted with a different letter case
 */
#[DbIsolation(true)]
#[DataFixture(SourceFixture::class, ['source_code' => 'warehouse_bravo'])]
#[DataFixture(ProductFixture::class, ['sku' => 'case-sku', 'stock_item' => ['qty' => 42]])]
class SourceCodeCaseTest extends TestCase
{
    private const SKU = 'case-sku';

    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    public function testSaveStoresTheSourceSpelling(): void
    {
        $this->saveNotifyQty('Warehouse_Bravo', 7);

        self::assertEquals(['warehouse_bravo' => 7], $this->getStoredNotifyQuantities());
    }

    public function testSaveForDefaultSourceUpdatesLegacyStock(): void
    {
        $this->saveNotifyQty('default', 5);
        $this->assertLegacyNotifyQty(5);

        $this->saveNotifyQty('Default', 7);

        self::assertEquals(['default' => 7], $this->getStoredNotifyQuantities());
        $this->assertLegacyNotifyQty(7);
    }

    public function testBulkAssignStoresTheSourceSpelling(): void
    {
        $this->objectManager->get(BulkSourceAssignInterface::class)
            ->execute([self::SKU], ['Warehouse_Bravo', 'WAREHOUSE_BRAVO']);

        self::assertSame(['warehouse_bravo' => null], $this->getStoredNotifyQuantities());
    }

    public function testBulkTransferStoresTheSourceSpelling(): void
    {
        $this->saveNotifyQty('default', 5);
        $this->objectManager->get(BulkInventoryTransferInterface::class)
            ->execute([self::SKU], 'Default', 'Warehouse_Bravo', true);

        self::assertEquals(['warehouse_bravo' => 5], $this->getStoredNotifyQuantities());
    }

    private function saveNotifyQty(string $sourceCode, float $notifyQty): void
    {
        $configuration = $this->objectManager->get(SourceItemConfigurationInterfaceFactory::class)->create();
        $configuration->setSourceCode($sourceCode);
        $configuration->setSku(self::SKU);
        $configuration->setNotifyStockQty($notifyQty);
        $this->objectManager->get(SourceItemConfigurationsSaveInterface::class)->execute([$configuration]);
    }

    private function getStoredNotifyQuantities(): array
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();

        return $connection->fetchPairs(
            $connection->select()
                ->from(
                    $resource->getTableName('inventory_low_stock_notification_configuration'),
                    ['source_code', 'notify_stock_qty']
                )
                ->where('sku = ?', self::SKU)
                ->order('source_code')
        );
    }

    private function assertLegacyNotifyQty(float $expectedQty): void
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from(
                    ['item' => $resource->getTableName('cataloginventory_stock_item')],
                    ['notify_stock_qty', 'use_config_notify_stock_qty']
                )
                ->join(
                    ['product' => $resource->getTableName('catalog_product_entity')],
                    'product.entity_id = item.product_id',
                    []
                )
                ->where('product.sku = ?', self::SKU)
        );

        self::assertEquals(['notify_stock_qty' => $expectedQty, 'use_config_notify_stock_qty' => 0], $row);
    }
}
