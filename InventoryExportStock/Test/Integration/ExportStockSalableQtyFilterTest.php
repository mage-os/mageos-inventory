<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryExportStock\Test\Integration;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\GroupedProduct\Test\Fixture\Product as GroupedProductFixture;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryApi\Test\Fixture\SourceItems as SourceItemsFixture;
use Magento\InventoryApi\Test\Fixture\Stock as StockFixture;
use Magento\InventoryApi\Test\Fixture\StockSourceLinks as StockSourceLinksFixture;
use Magento\InventoryExportStockApi\Api\ExportStockSalableQtyInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Test\Fixture\StockSalesChannels as StockSalesChannelsFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Products without own source items, such as grouped products, have to match the search criteria too.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[DbIsolation(false)]
class ExportStockSalableQtyFilterTest extends TestCase
{
    #[
        DataProvider('filterDataProvider'),
        DataFixture(ProductFixture::class, ['sku' => 'export-simple-1'], 'simple1'),
        DataFixture(ProductFixture::class, ['sku' => 'export-simple-2'], 'simple2'),
        DataFixture(
            GroupedProductFixture::class,
            ['sku' => 'export-grouped', 'product_links' => ['$simple1$', '$simple2$']]
        ),
    ]
    public function testFilterOnDefaultStock(array $skus, string $condition, array $expected): void
    {
        $this->assertExportedSkus($skus, $condition, $expected);
    }

    #[
        DataProvider('filterDataProvider'),
        DataFixture(ProductFixture::class, ['sku' => 'export-simple-1'], 'simple1'),
        DataFixture(ProductFixture::class, ['sku' => 'export-simple-2'], 'simple2'),
        DataFixture(
            GroupedProductFixture::class,
            ['sku' => 'export-grouped', 'product_links' => ['$simple1$', '$simple2$']]
        ),
        DataFixture(SourceFixture::class, as: 'source'),
        DataFixture(StockFixture::class, as: 'stock'),
        DataFixture(
            StockSourceLinksFixture::class,
            [['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$']]
        ),
        DataFixture(StockSalesChannelsFixture::class, ['stock_id' => '$stock.stock_id$', 'sales_channels' => ['base']]),
        DataFixture(
            SourceItemsFixture::class,
            [
                ['sku' => 'export-simple-1', 'source_code' => '$source.source_code$', 'quantity' => 5],
                ['sku' => 'export-simple-2', 'source_code' => '$source.source_code$', 'quantity' => 5],
            ]
        ),
    ]
    public function testFilterOnCustomStock(array $skus, string $condition, array $expected): void
    {
        $this->assertExportedSkus($skus, $condition, $expected);
    }

    /**
     * SKUs to filter by, condition type and expected SKUs.
     *
     * @return array
     */
    public static function filterDataProvider(): array
    {
        return [
            'one simple product' => [['export-simple-1'], 'in', ['export-simple-1']],
            'one grouped product' => [['export-grouped'], 'in', ['export-grouped']],
            'simple and grouped product' => [
                ['export-simple-2', 'export-grouped'],
                'in',
                ['export-grouped', 'export-simple-2'],
            ],
            'unknown product' => [['export-unknown'], 'in', []],
            'all but one product' => [['export-simple-1'], 'nin', ['export-grouped', 'export-simple-2']],
        ];
    }

    private function assertExportedSkus(array $skus, string $condition, array $expected): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $searchCriteria = $objectManager->get(SearchCriteriaBuilder::class)
            ->addFilter(ProductInterface::SKU, $skus, $condition)
            ->create();

        $result = $objectManager->get(ExportStockSalableQtyInterface::class)
            ->execute(SalesChannelInterface::TYPE_WEBSITE, 'base', $searchCriteria);

        $exported = array_column($result->getItems(), 'sku');
        sort($exported);
        $this->assertSame($expected, $exported);
        $this->assertSame(count($expected), $result->getTotalCount());
    }
}
