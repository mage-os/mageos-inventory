<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryExportStock\Test\Integration;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventoryApi\Model\AreProductsAssignedToStockInterface;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryApi\Test\Fixture\SourceItems as SourceItemsFixture;
use Magento\InventoryApi\Test\Fixture\Stock as StockFixture;
use Magento\InventoryApi\Test\Fixture\StockSourceLinks as StockSourceLinksFixture;
use Magento\InventoryExportStockApi\Api\ExportStockSalableQtyInterface;
use Magento\InventoryReservations\Model\ResourceModel\GetReservationsQuantityBySkuList;
use Magento\InventoryReservations\Model\ResourceModel\GetSourceAggregatedReservationsQuantity;
use Magento\InventoryReservationsApi\Model\ReservationInterface;
use Magento\InventoryReservationsApi\Model\SourceReservationsConfig;
use Magento\InventorySalesApi\Api\AreProductsSalableForRequestedQtyInterface;
use Magento\InventorySalesApi\Api\Data\IsProductSalableForRequestedQtyRequestInterfaceFactory;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Test\Fixture\StockSalesChannels as StockSalesChannelsFixture;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config as ConfigFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * SKUs in source items and reservations may differ in letter case from the SKU of the product.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[
    AppArea('webapi_rest'),
    AppIsolation(true),
    DbIsolation(false),
    DataFixture(SourceFixture::class, as: 'source'),
    DataFixture(StockFixture::class, as: 'stock'),
    DataFixture(
        StockSourceLinksFixture::class,
        [['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$']]
    ),
    DataFixture(StockSalesChannelsFixture::class, ['stock_id' => '$stock.stock_id$', 'sales_channels' => ['base']]),
    DataFixture(ProductFixture::class, ['sku' => 'CaseSku-1']),
    DataFixture(ProductFixture::class, ['sku' => 'CaseSku-2']),
    DataFixture(ProductFixture::class, ['sku' => 'Maß-52']),
    DataFixture(ProductFixture::class, ['sku' => 'Maẞ-52']),
    DataFixture(ProductFixture::class, ['sku' => 'É-1']),
    DataFixture(
        SourceItemsFixture::class,
        [
            ['sku' => 'casesku-1', 'source_code' => '$source.source_code$', 'quantity' => 40],
            ['sku' => 'CaseSku-2', 'source_code' => '$source.source_code$', 'quantity' => 40],
            ['sku' => 'Maß-52', 'source_code' => '$source.source_code$', 'quantity' => 40],
            ['sku' => 'Maẞ-52', 'source_code' => '$source.source_code$', 'quantity' => 90],
        ]
    ),
]
class ExportStockSalableQtySkuCasingTest extends TestCase
{
    /**
     * @var ObjectManagerInterface
     */
    private ObjectManagerInterface $objectManager;

    /**
     * @var DataFixtureStorage
     */
    private DataFixtureStorage $fixtures;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->fixtures = DataFixtureStorageManager::getStorage();
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $resource->getConnection()->delete(
            $resource->getTableName('inventory_reservation'),
            ['stock_id = ?' => $this->getStockId()]
        );
    }

    public function testExportMatchesSkusCaseInsensitively(): void
    {
        $this->insertReservation('casesku-2', -15);

        $this->assertExportedStock();
    }

    #[ConfigFixture(SourceReservationsConfig::XML_PATH_SOURCE_RESERVATIONS_ENABLED, 1)]
    public function testExportMatchesSkusCaseInsensitivelyWithSourceReservations(): void
    {
        $this->insertReservation('casesku-2', -15, $this->fixtures->get('source')->getSourceCode());

        $this->assertExportedStock();
    }

    #[ConfigFixture(SourceReservationsConfig::XML_PATH_SOURCE_RESERVATIONS_ENABLED, 0)]
    public function testExportMatchesSkuRenamedToAccentedSpelling(): void
    {
        $this->insertReservation('CaseSku-2', -15);

        $this->assertExportedStockAfterSkuRename();
    }

    #[ConfigFixture(SourceReservationsConfig::XML_PATH_SOURCE_RESERVATIONS_ENABLED, 1)]
    public function testExportMatchesSkuRenamedToAccentedSpellingWithSourceReservations(): void
    {
        $this->insertReservation('CaseSku-2', -15, $this->fixtures->get('source')->getSourceCode());

        $this->assertExportedStockAfterSkuRename();
    }

    public function testRequestedQtyCheckMatchesSkusCaseInsensitively(): void
    {
        $this->insertReservation('casesku-2', -15);
        $requestFactory = $this->objectManager->get(IsProductSalableForRequestedQtyRequestInterfaceFactory::class);

        $results = $this->objectManager->get(AreProductsSalableForRequestedQtyInterface::class)->execute(
            [
                $requestFactory->create(['sku' => 'CaseSku-1', 'qty' => 40.0]),
                $requestFactory->create(['sku' => 'CaseSku-2', 'qty' => 26.0]),
            ],
            $this->getStockId()
        );

        $salable = [];
        foreach ($results as $result) {
            $salable[$result->getSku()] = $result->isSalable();
        }
        $this->assertSame(['CaseSku-1' => true, 'CaseSku-2' => false], $salable);
    }

    #[ConfigFixture(SourceReservationsConfig::XML_PATH_SOURCE_RESERVATIONS_ENABLED, 0)]
    public function testExportKeepsDistinctSqlSkuGroups(): void
    {
        $this->assertExportedDistinctSqlSkuGroups();
    }

    #[ConfigFixture(SourceReservationsConfig::XML_PATH_SOURCE_RESERVATIONS_ENABLED, 1)]
    public function testExportKeepsDistinctSqlSkuGroupsWithSourceReservations(): void
    {
        $this->assertExportedDistinctSqlSkuGroups($this->fixtures->get('source')->getSourceCode());
    }

    #[ConfigFixture(SourceReservationsConfig::XML_PATH_SOURCE_RESERVATIONS_ENABLED, 0)]
    public function testRequestedQtyCheckKeepsDistinctSqlSkuGroups(): void
    {
        $this->insertReservation('Maß-52', -15);
        $this->insertReservation('Maẞ-52', -4);
        $requestFactory = $this->objectManager->get(IsProductSalableForRequestedQtyRequestInterfaceFactory::class);

        $results = $this->objectManager->get(AreProductsSalableForRequestedQtyInterface::class)->execute(
            [
                $requestFactory->create(['sku' => 'Maß-52', 'qty' => 26.0]),
                $requestFactory->create(['sku' => 'Maß-52', 'qty' => 25.0]),
                $requestFactory->create(['sku' => 'Maẞ-52', 'qty' => 86.0]),
            ],
            $this->getStockId()
        );

        $salable = [];
        foreach ($results as $result) {
            $salable[] = [$result->getSku(), $result->isSalable()];
        }
        $this->assertSame([['Maß-52', false], ['Maß-52', true], ['Maẞ-52', true]], $salable);
    }

    public function testAssignmentKeepsDistinctSqlSkuGroups(): void
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $resource->getConnection()->delete(
            $resource->getTableName('inventory_source_item'),
            ['sku = ?' => 'Maẞ-52', 'source_code = ?' => $this->fixtures->get('source')->getSourceCode()]
        );

        $assigned = $this->objectManager->get(AreProductsAssignedToStockInterface::class)->execute(
            ['Maß-52', 'Maẞ-52'],
            $this->getStockId()
        );

        $this->assertSame(['Maß-52' => true, 'Maẞ-52' => false], $assigned);
    }

    #[ConfigFixture(SourceReservationsConfig::XML_PATH_SOURCE_RESERVATIONS_ENABLED, 0)]
    public function testReservationRowsMatchEveryRequestedSpelling(): void
    {
        $this->assertReservationRowsMatchEveryRequestedSpelling();
    }

    #[ConfigFixture(SourceReservationsConfig::XML_PATH_SOURCE_RESERVATIONS_ENABLED, 1)]
    public function testSourceReservationRowsMatchEveryRequestedSpelling(): void
    {
        $this->assertReservationRowsMatchEveryRequestedSpelling($this->fixtures->get('source')->getSourceCode());
    }

    private function assertReservationRowsMatchEveryRequestedSpelling(?string $sourceCode = null): void
    {
        $this->insertReservation('É-1', 12, $sourceCode);
        $this->insertReservation('Mixß-52', -5, $sourceCode);
        foreach ([GetReservationsQuantityBySkuList::class, GetSourceAggregatedReservationsQuantity::class] as $class) {
            $loader = $this->objectManager->get($class);
            foreach ([
                ['É-1', 'é-1', 'e-1'],
                ['É-1', 'e-1', 'é-1'],
                ['é-1', 'É-1', 'e-1'],
                ['é-1', 'e-1', 'É-1'],
                ['e-1', 'É-1', 'é-1'],
                ['e-1', 'é-1', 'É-1'],
            ] as $skus) {
                $rows = $loader->execute($skus, $this->getStockId());
                foreach ($skus as $sku) {
                    $this->assertSame(12.0, $loader->execute([$sku], $this->getStockId())[$sku]);
                    $this->assertSame(12.0, $rows[$sku]);
                }
            }
            $this->assertSame(
                ['Mixß-52' => -5.0, 'Mixẞ-52' => 0.0],
                $loader->execute(['Mixß-52', 'Mixẞ-52'], $this->getStockId())
            );
        }
    }

    private function assertExportedDistinctSqlSkuGroups(?string $sourceCode = null): void
    {
        $this->insertReservation('Maß-52', -15, $sourceCode);
        $this->insertReservation('Maẞ-52', -4, $sourceCode);
        $this->assertExportedQuantities(['Maß-52' => [25.0, true], 'Maẞ-52' => [86.0, true]]);
    }

    private function assertExportedStockAfterSkuRename(): void
    {
        $productRepository = $this->objectManager->get(ProductRepositoryInterface::class);
        $product = $productRepository->get('CaseSku-2', true, 0, true);
        try {
            $product->setSku('CáseSku-2');
            $productRepository->save($product);

            $this->assertExportedStock('CáseSku-2');
        } finally {
            $product->setSku('CaseSku-2');
            $productRepository->save($product);
        }
    }

    private function assertExportedStock(string $secondSku = 'CaseSku-2'): void
    {
        $this->assertExportedQuantities(['CaseSku-1' => [40.0, true], $secondSku => [25.0, true]]);
    }

    private function assertExportedQuantities(array $expected): void
    {
        $searchCriteria = $this->objectManager->get(SearchCriteriaBuilder::class)
            ->addFilter(ProductInterface::SKU, array_keys($expected), 'in')
            ->create();
        $items = $this->objectManager->get(ExportStockSalableQtyInterface::class)
            ->execute(SalesChannelInterface::TYPE_WEBSITE, 'base', $searchCriteria)
            ->getItems();

        $exported = [];
        foreach ($items as $item) {
            $exported[$item['sku']] = [$item['qty'], $item['is_salable']];
        }
        ksort($exported);
        ksort($expected);
        $this->assertSame($expected, $exported);
    }

    private function insertReservation(string $sku, float $quantity, ?string $sourceCode = null): void
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $resource->getConnection()->insert(
            $resource->getTableName('inventory_reservation'),
            [
                ReservationInterface::STOCK_ID => $this->getStockId(),
                ReservationInterface::SKU => $sku,
                ReservationInterface::QUANTITY => $quantity,
                ReservationInterface::SOURCE_CODE => $sourceCode,
            ]
        );
    }

    private function getStockId(): int
    {
        return (int) $this->fixtures->get('stock')->getStockId();
    }
}
