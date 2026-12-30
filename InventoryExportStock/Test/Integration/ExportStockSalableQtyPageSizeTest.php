<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryExportStock\Test\Integration;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\CatalogInventory\Model\StockRegistryStorage;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;
use Magento\GroupedProduct\Test\Fixture\Product as GroupedProductFixture;
use Magento\Inventory\Model\IsProductAssignedToStock\CacheStorage as AssignmentCacheStorage;
use Magento\Inventory\Model\ResourceModel\AreProductsAssignedToStock;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryApi\Test\Fixture\SourceItems as SourceItemsFixture;
use Magento\InventoryApi\Test\Fixture\Stock as StockFixture;
use Magento\InventoryApi\Test\Fixture\StockSourceLinks as StockSourceLinksFixture;
use Magento\InventoryCatalog\Model\Cache\ProductIdsBySkusStorage;
use Magento\InventoryCatalog\Model\Cache\ProductTypesBySkusStorage;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryConfiguration\Model\LegacyStockItem\CacheStorage as LegacyStockItemCacheStorage;
use Magento\InventoryExportStockApi\Api\ExportStockSalableQtyInterface;
use Magento\InventoryIndexer\Model\GetStockItemData\CacheStorage as StockItemDataCacheStorage;
use Magento\InventoryIndexer\Model\ResourceModel\GetStockItemsData;
use Magento\InventoryIndexer\Model\ResourceModel\GetStockItemsDataCache;
use Magento\InventoryReservations\Model\GetReservationsQuantity\CacheStorage as ReservationsCacheStorage;
use Magento\InventoryReservationsApi\Model\ReservationInterface;
use Magento\InventoryReservationsApi\Model\SourceReservationsConfig;
use Magento\InventorySales\Model\GetProductAvailableQty\CacheStorage as AvailableQtyCacheStorage;
use Magento\InventorySales\Model\ResourceModel\GetProductAvailableQtyBySkuList;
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
 * Distinct SKUs retain their stock data across export page sizes.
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
    DataFixture(
        ProductFixture::class,
        ['sku' => 'Maß-52', 'stock_item' => ['use_config_min_qty' => 0, 'min_qty' => 9]],
        as: 'threshold_product'
    ),
    DataFixture(
        ProductFixture::class,
        ['sku' => 'Maẞ-52', 'stock_item' => ['use_config_min_qty' => 0, 'min_qty' => 0]],
        as: 'second_threshold_product'
    ),
    DataFixture(ProductFixture::class, ['sku' => 'Mixß-52'], as: 'mix_simple'),
    DataFixture(
        GroupedProductFixture::class,
        [
            'sku' => 'Mixẞ-52',
            'stock_item' => ['is_in_stock' => 1, 'use_config_manage_stock' => 0, 'manage_stock' => 1],
        ],
        as: 'mix_grouped'
    ),
    DataFixture(ProductFixture::class, ['sku' => 'É-1', 'stock_item' => ['qty' => 12, 'is_in_stock' => 1]]),
    DataFixture(
        SourceItemsFixture::class,
        [
            ['sku' => 'Maß-52', 'source_code' => '$source.source_code$', 'quantity' => 40],
            ['sku' => 'Maẞ-52', 'source_code' => '$source.source_code$', 'quantity' => 90],
            ['sku' => 'Mixß-52', 'source_code' => '$source.source_code$', 'quantity' => 58],
            ['sku' => 'É-1', 'source_code' => '$source.source_code$', 'quantity' => 12],
        ]
    ),
]
class ExportStockSalableQtyPageSizeTest extends TestCase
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

    public function testTypeCacheKeepsDistinctSkusAcrossPageSizes(): void
    {
        foreach ([1, 2] as $pageSize) {
            $this->resetSkuCaches();
            $exported = $this->exportPage(['mix_simple', 'mix_grouped'], $pageSize);
            $this->assertSame([58.0, true], $exported['Mixß-52']);
        }
    }

    #[ConfigFixture(SourceReservationsConfig::XML_PATH_SOURCE_RESERVATIONS_ENABLED, 0)]
    public function testIdCacheKeepsDistinctSkusAcrossPageSizes(): void
    {
        $this->insertReservation('Maß-52', -15);

        foreach ([1, 2] as $pageSize) {
            $this->resetSkuCaches();
            $exported = $this->exportPage(['threshold_product', 'second_threshold_product'], $pageSize);
            $this->assertSame([16.0, true], $exported['Maß-52']);
            if ($pageSize === 2) {
                $this->assertSame([90.0, true], $exported['Maẞ-52']);
            }
        }
    }

    public function testExportDoesNotLendIndexedRowToDistinctGroupedSku(): void
    {
        foreach ([1, 2] as $pageSize) {
            $this->resetSkuCaches();
            $exported = $this->exportPage(['mix_simple', 'mix_grouped'], $pageSize, $pageSize === 1 ? 2 : 1);
            $this->assertSame([0.0, false], $exported['Mixẞ-52']);
        }
    }

    public function testStockRowsPreserveUnclaimedNonAsciiCaseMatches(): void
    {
        $loader = $this->objectManager->get(GetStockItemsData::class);
        $stockId = $this->getStockId();
        $row = $loader->execute(['É-1'], $stockId)['É-1'];
        $this->assertSame(['é-1' => $row], $loader->execute(['é-1'], $stockId));
        $mixRow = $loader->execute(['Mixß-52'], $stockId)['Mixß-52'];
        $this->assertSame(
            ['mixß-52' => $mixRow],
            $loader->execute(['mixß-52', 'Mixẞ-52'], $stockId)
        );
    }

    public function testStockRowsMatchEverySpellingOnDefaultAndCustomStock(): void
    {
        $loader = $this->objectManager->get(GetStockItemsData::class);
        $cachedLoader = $this->objectManager->get(GetStockItemsDataCache::class);
        $defaultStockId = $this->objectManager->get(DefaultStockProviderInterface::class)->getId();
        foreach ([$defaultStockId, $this->getStockId()] as $stockId) {
            $row = $loader->execute(['É-1'], $stockId)['É-1'];
            $this->assertSame(12.0, (float) $row['quantity']);
            foreach (self::skuOrders() as $skus) {
                $this->resetSkuCaches();
                $cachedLoader->warmup(['É-1'], $stockId);
                $rows = $loader->execute($skus, $stockId);
                $cachedRows = $cachedLoader->execute($skus, $stockId);
                foreach ($skus as $sku) {
                    $this->assertSame($row, $loader->execute([$sku], $stockId)[$sku]);
                    $this->assertSame($row, $rows[$sku]);
                    $this->assertSame($row, $cachedRows[$sku]);
                }
            }
        }
    }

    public function testMissingSkuContainingAliasTextKeepsIndexedRow(): void
    {
        $loader = $this->objectManager->get(GetStockItemsData::class);
        $stockId = $this->getStockId();
        $row = $loader->execute(['É-1'], $stockId)['É-1'];
        $this->assertSame(12.0, (float) $row['quantity']);
        foreach ([['Só as 1', 'É-1'], ['É-1', 'Só as 1']] as $skus) {
            $this->assertSame(['É-1' => $row], $loader->execute($skus, $stockId));
        }
    }

    public function testAvailableQuantityAndAssignmentMatchEverySpelling(): void
    {
        $stockId = $this->getStockId();
        $loaders = [GetProductAvailableQtyBySkuList::class => 12.0, AreProductsAssignedToStock::class => true];
        foreach ($loaders as $class => $expected) {
            $loader = $this->objectManager->get($class);
            foreach (self::skuOrders() as $skus) {
                $rows = $loader->execute($skus, $stockId);
                foreach ($skus as $sku) {
                    $this->assertSame($expected, $loader->execute([$sku], $stockId)[$sku]);
                    $this->assertSame($expected, $rows[$sku]);
                }
            }
            $rows = $loader->execute(['Mixß-52', 'Mixẞ-52'], $stockId);
            $this->assertSame($expected === true ? true : 58.0, $rows['Mixß-52']);
            $this->assertSame($expected === true ? false : null, $rows['Mixẞ-52']);
        }
    }

    private static function skuOrders(): array
    {
        return [
            ['É-1', 'é-1', 'e-1'],
            ['É-1', 'e-1', 'é-1'],
            ['é-1', 'É-1', 'e-1'],
            ['é-1', 'e-1', 'É-1'],
            ['e-1', 'É-1', 'é-1'],
            ['e-1', 'é-1', 'É-1'],
        ];
    }

    private function resetSkuCaches(): void
    {
        foreach ([
            ProductIdsBySkusStorage::class,
            ProductTypesBySkusStorage::class,
            LegacyStockItemCacheStorage::class,
            StockItemDataCacheStorage::class,
            ReservationsCacheStorage::class,
            AvailableQtyCacheStorage::class,
            AssignmentCacheStorage::class,
        ] as $storageClass) {
            $this->objectManager->get($storageClass)->_resetState();
        }
        $this->objectManager->get(StockRegistryStorage::class)->clean();
    }

    private function exportPage(array $fixtureAliases, int $pageSize, int $currentPage = 1): array
    {
        $ids = array_map(fn (string $alias): int => (int) $this->fixtures->get($alias)->getId(), $fixtureAliases);
        $sortOrder = $this->objectManager->get(SortOrderBuilder::class)
            ->setField('entity_id')
            ->setDirection(SortOrder::SORT_ASC)
            ->create();
        $searchCriteria = $this->objectManager->get(SearchCriteriaBuilder::class)
            ->addFilter('entity_id', $ids, 'in')
            ->addSortOrder($sortOrder)
            ->setPageSize($pageSize)
            ->setCurrentPage($currentPage)
            ->create();
        $items = $this->objectManager->get(ExportStockSalableQtyInterface::class)
            ->execute(SalesChannelInterface::TYPE_WEBSITE, 'base', $searchCriteria)
            ->getItems();
        $exported = [];
        foreach ($items as $item) {
            $exported[$item['sku']] = [$item['qty'], $item['is_salable']];
        }
        return $exported;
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
