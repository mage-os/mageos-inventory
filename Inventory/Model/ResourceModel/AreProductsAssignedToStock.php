<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\ResourceModel;

use Magento\InventoryApi\Model\AreProductsAssignedToStockInterface;
use Magento\Framework\App\ResourceConnection;

class AreProductsAssignedToStock implements AreProductsAssignedToStockInterface
{
    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(array $skus, int $stockId): array
    {
        $assigned = $this->loadAssigned($skus, $stockId);
        $unmatched = $assigned;
        $result = [];
        $unresolved = [];
        foreach ($skus as $sku) {
            $key = strtolower((string) $sku);
            $result[$sku] = $assigned[$key] ?? false;
            if (!isset($assigned[$key])) {
                $unresolved[$sku] = (string) $sku;
            }
            unset($unmatched[$key]);
        }
        // SKU collation can equate spellings that ASCII lowercase comparison cannot match.
        if ($unmatched) {
            foreach ($unresolved as $sku) {
                $rows = $this->loadAssigned([$sku], $stockId);
                $result[$sku] = $rows ? reset($rows) : false;
            }
        }
        return $result;
    }

    /**
     * Load assignment flags keyed by ASCII lowercase SKU.
     *
     * @param string[]|int[] $skus
     * @param int $stockId
     * @return array<string|int, bool>
     */
    private function loadAssigned(array $skus, int $stockId): array
    {
        $skus = array_map('strval', $skus);
        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select()->from(
            ['issl' => $this->resourceConnection->getTableName(StockSourceLink::TABLE_NAME_STOCK_SOURCE_LINK)],
            []
        )->joinInner(
            ['isi' => $this->resourceConnection->getTableName(SourceItem::TABLE_NAME_SOURCE_ITEM)],
            'issl.source_code = isi.source_code',
            []
        )->where(
            'issl.stock_id = ?',
            $stockId
        )->where(
            'isi.sku IN (?)',
            $skus
        )->group(
            ['isi.sku']
        )->columns(
            [
                'sku' => 'isi.sku',
                'count' => new \Zend_Db_Expr('COUNT(*)'),
            ]
        );

        $assigned = [];
        foreach ($connection->fetchAll($select) as $item) {
            $assigned[strtolower((string) $item['sku'])] = $item['count'] > 0;
        }

        return $assigned;
    }
}
