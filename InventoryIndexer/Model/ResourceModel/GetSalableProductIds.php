<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\InventoryIndexer\Indexer\IndexStructure;
use Magento\InventoryIndexer\Model\StockIndexTableNameResolverInterface;

/**
 * Get the ids of all products that are salable according to the index of a stock
 */
class GetSalableProductIds
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param StockIndexTableNameResolverInterface $stockIndexTableNameResolver
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StockIndexTableNameResolverInterface $stockIndexTableNameResolver
    ) {
    }

    /**
     * Get the ids of all products that are salable according to the index of a stock
     *
     * @param int $stockId
     * @return int[]
     */
    public function execute(int $stockId): array
    {
        $connection = $this->resourceConnection->getConnection();
        $indexTable = $this->stockIndexTableNameResolver->execute($stockId);
        if (!$connection->isTableExists($indexTable)) {
            return [];
        }
        $select = $connection->select()
            ->from(['stock_index' => $indexTable], [])
            ->join(
                ['product' => $this->resourceConnection->getTableName('catalog_product_entity')],
                'product.sku = stock_index.' . IndexStructure::SKU,
                ['entity_id']
            )
            ->where('stock_index.' . IndexStructure::IS_SALABLE . ' = 1');

        return array_map('intval', $connection->fetchCol($select));
    }
}
