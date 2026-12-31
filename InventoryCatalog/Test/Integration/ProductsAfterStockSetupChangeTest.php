<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Integration;

use Magento\Catalog\Model\Indexer\Product\Price\Processor as PriceIndexProcessor;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\CatalogSearch\Model\Indexer\Fulltext\Processor as FulltextIndexProcessor;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryApi\Api\StockRepositoryInterface;
use Magento\InventoryApi\Test\Fixture\DeleteSourceItems as DeleteSourceItemsFixture;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryApi\Test\Fixture\SourceItems as SourceItemsFixture;
use Magento\InventoryApi\Test\Fixture\Stock as StockFixture;
use Magento\InventoryApi\Test\Fixture\StockSourceLinks as StockSourceLinksFixture;
use Magento\InventoryIndexer\Indexer\InventoryIndexer;
use Magento\InventorySalesApi\Test\Fixture\StockSalesChannels as StockSalesChannelsFixture;
use Magento\PageCache\Model\Cache\Type as PageCache;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Verify that prices, search index and cached pages follow changes of sources and stocks
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ProductsAfterStockSetupChangeTest extends TestCase
{
    /**
     * @var DataFixtureStorage
     */
    private $fixtures;

    /**
     * @var IndexerInterface
     */
    private $priceIndexer;

    /**
     * @var IndexerInterface
     */
    private $fulltextIndexer;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->fixtures = DataFixtureStorageManager::getStorage();
        $this->priceIndexer = $objectManager->get(PriceIndexProcessor::class)->getIndexer();
        $this->fulltextIndexer = $objectManager->get(FulltextIndexProcessor::class)->getIndexer();
        $this->priceIndexer->setScheduled(true);
        $this->fulltextIndexer->setScheduled(true);
    }

    protected function tearDown(): void
    {
        $this->priceIndexer->setScheduled(false);
        $this->fulltextIndexer->setScheduled(false);
        $this->priceIndexer->reindexAll();
    }

    #[
        DbIsolation(false),
        AppIsolation(true),
        Cache(PageCache::TYPE_IDENTIFIER, true),
        DataFixture(SourceFixture::class, as: 'source'),
        DataFixture(StockFixture::class, as: 'stock'),
        DataFixture(
            StockSourceLinksFixture::class,
            [['stock_id' => '$stock.stock_id$', 'source_code' => '$source.source_code$']]
        ),
        DataFixture(
            StockSalesChannelsFixture::class,
            ['stock_id' => '$stock.stock_id$', 'sales_channels' => ['base']]
        ),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], 'product'),
        DataFixture(DeleteSourceItemsFixture::class, [['sku' => '$product.sku$', 'source_code' => 'default']]),
        DataFixture(
            SourceItemsFixture::class,
            [['sku' => '$product.sku$', 'source_code' => '$source.source_code$', 'quantity' => 5]]
        ),
        DataFixture(ProductFixture::class, as: 'other_product')
    ]
    public function testProductsFollowStatusOfSource(): void
    {
        $this->setSourceEnabled(false);
        self::assertSame(0, $this->countPriceIndexRows('product'));

        $pageCache = Bootstrap::getObjectManager()->get(PageCache::class);
        $pageCache->save('page', 'category', [
            Product::CACHE_PRODUCT_CATEGORY_TAG . '_' . $this->fixtures->get('category')->getId()
        ]);
        $pageCache->save('page', 'product', [
            Product::CACHE_TAG . '_' . $this->fixtures->get('product')->getId()
        ]);
        $pageCache->save('page', 'other_product', [
            Product::CACHE_TAG . '_' . $this->fixtures->get('other_product')->getId()
        ]);
        $this->setSourceEnabled(true);

        self::assertGreaterThan(0, $this->countPriceIndexRows('product'));
        self::assertFalse($pageCache->load('category'));
        self::assertFalse($pageCache->load('product'));
        self::assertSame('page', $pageCache->load('other_product'));
    }

    #[
        DbIsolation(false),
        AppIsolation(true),
        DataFixture(StockFixture::class, as: 'stock'),
        DataFixture(ProductFixture::class, as: 'product')
    ]
    public function testPriceAndSearchIndexAreInvalidatedWhenWebsiteGetsAnotherStock(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->priceIndexer->reindexAll();
        $this->fulltextIndexer->reindexAll();
        $stockRepository = $objectManager->get(StockRepositoryInterface::class);
        $stockId = (int) $this->fixtures->get('stock')->getStockId();

        $stockRepository->save($stockRepository->get($stockId));
        self::assertTrue($this->priceIndexer->isValid());

        $fixture = $objectManager->get(StockSalesChannelsFixture::class);
        $data = $fixture->apply(['stock_id' => $stockId, 'sales_channels' => ['base']]);
        $isPriceIndexValid = $this->priceIndexer->isValid();
        $isFulltextIndexValid = $this->fulltextIndexer->isValid();
        $fixture->revert($data);
        $this->fulltextIndexer->reindexAll();

        self::assertFalse($isPriceIndexValid);
        self::assertFalse($isFulltextIndexValid);
    }

    /**
     * Change the status of the source and run the indexers like cron
     *
     * @param bool $isEnabled
     * @return void
     */
    private function setSourceEnabled(bool $isEnabled): void
    {
        $sourceRepository = Bootstrap::getObjectManager()->get(SourceRepositoryInterface::class);
        $source = $sourceRepository->get($this->fixtures->get('source')->getSourceCode());
        $source->setEnabled($isEnabled);
        $sourceRepository->save($source);

        $inventoryIndexer = Bootstrap::getObjectManager()->get(IndexerRegistry::class)
            ->get(InventoryIndexer::INDEXER_ID);
        self::assertTrue($inventoryIndexer->isInvalid());
        $inventoryIndexer->reindexAll();
        $this->priceIndexer->getView()->update();
        $this->fulltextIndexer->getView()->update();
    }

    /**
     * @param string $fixture
     * @return int
     */
    private function countPriceIndexRows(string $fixture): int
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from($resource->getTableName('catalog_product_index_price'), ['count' => 'COUNT(*)'])
            ->where('entity_id = ?', $this->fixtures->get($fixture)->getId());

        return (int) $connection->fetchOne($select);
    }
}
