<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Integration\Bulk;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Validation\ValidationException;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\Data\SourceItemInterfaceFactory;
use Magento\InventoryApi\Api\SourceItemsDeleteInterface;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryCatalogApi\Api\BulkInventoryTransferInterface;
use Magento\InventoryCatalogApi\Api\BulkPartialInventoryTransferInterface;
use Magento\InventoryCatalogApi\Api\BulkSourceAssignInterface;
use Magento\InventoryCatalogApi\Api\BulkSourceUnassignInterface;
use Magento\InventoryCatalogApi\Api\Data\PartialInventoryTransferItemInterfaceFactory;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Tests that source items stay consistent when a source code is submitted with a different letter case
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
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

    public function testAssignStoresTheSourceSpelling(): void
    {
        $count = $this->objectManager->get(BulkSourceAssignInterface::class)
            ->execute([self::SKU], ['Warehouse_Bravo', 'WAREHOUSE_BRAVO']);

        self::assertSame(1, $count);
        self::assertEquals(['default' => 42, 'warehouse_bravo' => 0], $this->getStoredQuantities());
    }

    public function testUnassignFromDefaultSourceClearsLegacyStock(): void
    {
        $this->objectManager->get(BulkSourceUnassignInterface::class)->execute([self::SKU], ['Default']);

        self::assertSame([], $this->getStoredQuantities());
        $this->assertLegacyStock(0, false);
    }

    public function testTransferStoresTheSourceSpellingAndClearsLegacyStock(): void
    {
        $this->objectManager->get(BulkInventoryTransferInterface::class)
            ->execute([self::SKU], 'Default', 'Warehouse_Bravo', false);

        self::assertEquals(['default' => 0, 'warehouse_bravo' => 42], $this->getStoredQuantities());
        $this->assertLegacyStock(0, false);
    }

    public function testTransferToTheSameSourceInDifferentCaseIsRejected(): void
    {
        try {
            $this->objectManager->get(BulkInventoryTransferInterface::class)
                ->execute([self::SKU], 'default', 'Default', false);
            self::fail('Expected the transfer to be rejected');
        } catch (ValidationException) {
            self::assertEquals(['default' => 42], $this->getStoredQuantities());
        }
    }

    public function testPartialTransferUpdatesLegacyStock(): void
    {
        $this->objectManager->get(BulkSourceAssignInterface::class)->execute([self::SKU], ['warehouse_bravo']);
        $item = $this->objectManager->get(PartialInventoryTransferItemInterfaceFactory::class)->create();
        $item->setSku(self::SKU);
        $item->setQty(2.0);
        $this->objectManager->get(BulkPartialInventoryTransferInterface::class)
            ->execute('Default', 'Warehouse_Bravo', [$item]);

        self::assertEquals(['default' => 40, 'warehouse_bravo' => 2], $this->getStoredQuantities());
        $this->assertLegacyStock(40, true);
    }

    public function testDeleteFromDefaultSourceClearsLegacyStock(): void
    {
        $this->objectManager->get(SourceItemsSaveInterface::class)->execute([$this->createSourceItem('Default')]);
        $this->assertLegacyStock(42, true);

        $this->objectManager->get(SourceItemsDeleteInterface::class)->execute([$this->createSourceItem('Default')]);

        self::assertSame([], $this->getStoredQuantities());
        $this->assertLegacyStock(0, false);
    }

    private function createSourceItem(string $sourceCode): SourceItemInterface
    {
        $sourceItem = $this->objectManager->get(SourceItemInterfaceFactory::class)->create();
        $sourceItem->setSourceCode($sourceCode);
        $sourceItem->setSku(self::SKU);
        $sourceItem->setQuantity(42);
        $sourceItem->setStatus(SourceItemInterface::STATUS_IN_STOCK);

        return $sourceItem;
    }

    private function getStoredQuantities(): array
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();

        return $connection->fetchPairs(
            $connection->select()
                ->from($resource->getTableName('inventory_source_item'), ['source_code', 'quantity'])
                ->where('sku = ?', self::SKU)
                ->order('source_code')
        );
    }

    private function assertLegacyStock(float $qty, bool $isInStock): void
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from(['item' => $resource->getTableName('cataloginventory_stock_item')], ['qty', 'is_in_stock'])
                ->join(
                    ['product' => $resource->getTableName('catalog_product_entity')],
                    'product.entity_id = item.product_id',
                    []
                )
                ->where('product.sku = ?', self::SKU)
        );

        self::assertEquals(['qty' => $qty, 'is_in_stock' => (int) $isInStock], $row);
    }
}
