<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Model\ResourceModel;

use Exception;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Magento\Inventory\Model\ResourceModel\FetchRowsByRequestedSku;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryIndexer\Indexer\IndexStructure;
use Magento\InventoryIndexer\Model\StockIndexTableNameResolverInterface;
use Magento\InventorySalesApi\Model\GetStockItemDataInterface;
use Magento\InventorySalesApi\Model\GetStockItemsDataInterface;

/**
 * @inheritdoc
 */
class GetStockItemsData implements GetStockItemsDataInterface
{
    /**
     * @var FetchRowsByRequestedSku
     */
    private readonly FetchRowsByRequestedSku $fetchRowsByRequestedSku;

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @var StockIndexTableNameResolverInterface
     */
    private StockIndexTableNameResolverInterface $stockIndexTableNameResolver;

    /**
     * @var DefaultStockProviderInterface
     */
    private DefaultStockProviderInterface $defaultStockProvider;

    /**
     * @var StockItemDataHandler
     */
    private StockItemDataHandler $stockItemDataHandler;

    /**
     * @param ResourceConnection $resource
     * @param StockIndexTableNameResolverInterface $stockIndexTableNameResolver
     * @param DefaultStockProviderInterface $defaultStockProvider
     * @param StockItemDataHandler $stockItemDataHandler
     * @param FetchRowsByRequestedSku|null $fetchRowsByRequestedSku
     */
    public function __construct(
        ResourceConnection $resource,
        StockIndexTableNameResolverInterface $stockIndexTableNameResolver,
        DefaultStockProviderInterface $defaultStockProvider,
        StockItemDataHandler $stockItemDataHandler,
        ?FetchRowsByRequestedSku $fetchRowsByRequestedSku = null
    ) {
        $this->fetchRowsByRequestedSku = $fetchRowsByRequestedSku
            ?? ObjectManager::getInstance()->get(FetchRowsByRequestedSku::class);
        $this->resource = $resource;
        $this->stockIndexTableNameResolver = $stockIndexTableNameResolver;
        $this->defaultStockProvider = $defaultStockProvider;
        $this->stockItemDataHandler = $stockItemDataHandler;
    }

    /**
     * @inheritdoc
     */
    public function execute(array $skus, int $stockId): array
    {
        $results = [];

        try {
            $skuColumn = $this->defaultStockProvider->getId() === $stockId ? 'product_entity.sku' : IndexStructure::SKU;
            $stockItemRows = $this->fetchRowsByRequestedSku->execute(
                $skus,
                $skuColumn,
                fn (array $requestedSkus): Select => $this->createSelect($requestedSkus, $stockId)
            );

            if (!empty($stockItemRows)) {
                foreach ($stockItemRows as $sku => $row) {
                    $results[$sku] = [
                        GetStockItemsDataInterface::QUANTITY => $row['quantity'],
                        GetStockItemsDataInterface::IS_SALABLE => $row['is_salable'],
                    ];
                }
            } else {
                /**
                 * Fallback to the legacy cataloginventory_stock_item table.
                 * Caused by data absence in legacy cataloginventory_stock_status table
                 * for disabled products assigned to the default stock.
                 */
                foreach ($skus as $sku) {
                    if (!isset($results[$sku])) {
                        $fallbackRow = $this->stockItemDataHandler->getStockItemDataFromStockItemTable(
                            (string) $sku,
                            $stockId
                        );
                        $results[$sku] = $fallbackRow ?: null;
                    }
                }
            }
        } catch (Exception $e) {
            throw new LocalizedException(__('Could not receive Stock Item data'), $e);
        }

        return $results;
    }

    /**
     * Build the stock item query.
     *
     * @param string[] $skus
     * @param int $stockId
     * @return Select
     */
    private function createSelect(array $skus, int $stockId): Select
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select();

        if ($this->defaultStockProvider->getId() === $stockId) {
            $select->from(
                ['stock_status' => $this->resource->getTableName('cataloginventory_stock_status')],
                [
                    GetStockItemDataInterface::SKU => 'product_entity.sku',
                    GetStockItemDataInterface::QUANTITY => 'stock_status.qty',
                    GetStockItemDataInterface::IS_SALABLE => 'stock_status.stock_status',
                ]
            )->join(
                ['product_entity' => $this->resource->getTableName('catalog_product_entity')],
                'stock_status.product_id = product_entity.entity_id',
                []
            )->where(
                'product_entity.sku IN (?)',
                $skus
            );
        } else {
            $select->from(
                $this->stockIndexTableNameResolver->execute($stockId),
                [
                    GetStockItemsDataInterface::SKU => IndexStructure::SKU,
                    GetStockItemsDataInterface::QUANTITY => IndexStructure::QUANTITY,
                    GetStockItemsDataInterface::IS_SALABLE => IndexStructure::IS_SALABLE,
                ]
            )->where(
                IndexStructure::SKU . ' IN (?)',
                $skus
            );
        }

        return $select;
    }
}
