<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventorySales\Test\Integration\Model\SourceReservation;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Inventory\Model\ResourceModel\SourceItem as SourceItemResource;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\Data\SourceItemInterfaceFactory;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\GetReservationsQuantityBySkusAndSources;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\GetSourceItemQuantityBySkusAndSources;
use Magento\InventorySales\Model\SourceReservation\DetectSourceItemsOversell;
use Magento\InventorySales\Model\SourceReservation\OversellDetectionConfig;
use Magento\InventorySales\Model\SourceReservation\OversellNotifier;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Verify source item canonicalization keeps physical quantities visible to oversell detection.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @magentoAppArea adminhtml
 */
class SourceItemsSaveSourceCodeCaseTest extends TestCase
{
    #[DataFixture(SourceFixture::class, ['source_code' => 'warehouse_bravo'], 'source')]
    #[DataFixture(ProductFixture::class, [], 'product')]
    #[DbIsolation(true)]
    #[Config('cataloginventory/source_reservations/enabled', '1')]
    #[Config('cataloginventory/source_reservations/oversell_detection_enabled', '1')]
    public function testCanonicalizedSourceItemDoesNotTriggerFalseOversell(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $tableName = $resource->getTableName(SourceItemResource::TABLE_NAME_SOURCE_ITEM);
        $fixtures = $objectManager->get(DataFixtureStorageManager::class)->getStorage();
        $sku = $fixtures->get('product')->getSku();
        $connection->insert($tableName, [
            SourceItemInterface::SOURCE_CODE => 'Warehouse_Bravo',
            SourceItemInterface::SKU => $sku,
            SourceItemInterface::QUANTITY => 1,
            SourceItemInterface::STATUS => SourceItemInterface::STATUS_OUT_OF_STOCK,
        ]);
        $connection->insert($resource->getTableName('inventory_reservation'), [
            'stock_id' => 1,
            'source_code' => 'warehouse_bravo',
            'sku' => $sku,
            'quantity' => -3,
        ]);
        $sourceItem = $objectManager->get(SourceItemInterfaceFactory::class)->create();
        $sourceItem->setSourceCode('Warehouse_Bravo');
        $sourceItem->setSku($sku);
        $sourceItem->setQuantity(5);
        $sourceItem->setStatus(SourceItemInterface::STATUS_IN_STOCK);

        $objectManager->create(SourceItemsSaveInterface::class)->execute([$sourceItem]);

        self::assertSame(
            ['warehouse_bravo' => [$sku => 5.0]],
            $objectManager->get(GetSourceItemQuantityBySkusAndSources::class)->execute([$sku], ['warehouse_bravo'])
        );
        self::assertSame(
            ['warehouse_bravo' => [$sku => -3.0]],
            $objectManager->get(GetReservationsQuantityBySkusAndSources::class)->execute([$sku], ['warehouse_bravo'])
        );
        self::assertTrue($objectManager->get(OversellDetectionConfig::class)->isDetectionEnabled());
        $notifier = $this->createMock(OversellNotifier::class);
        $notifier->expects(self::never())->method('notify');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');
        $detector = $objectManager->create(DetectSourceItemsOversell::class, [
            'notifier' => $notifier,
            'logger' => $logger,
        ]);
        self::assertSame([], $detector->execute([['source_code' => 'warehouse_bravo', 'sku' => $sku]]));
    }
}
