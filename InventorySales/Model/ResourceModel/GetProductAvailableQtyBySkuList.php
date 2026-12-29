<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventorySales\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventorySalesApi\Model\GetProductAvailableQtyBySkuListInterface;

class GetProductAvailableQtyBySkuList implements GetProductAvailableQtyBySkuListInterface
{
    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute(array $skus, int $stockId): array
    {
        $quantities = $this->loadQuantities($skus, $stockId);
        $unmatched = $quantities;
        $result = [];
        $unresolved = [];
        foreach ($skus as $sku) {
            $key = strtolower((string) $sku);
            $result[$sku] = $quantities[$key] ?? null;
            if (!isset($quantities[$key])) {
                $unresolved[$sku] = (string) $sku;
            }
            unset($unmatched[$key]);
        }
        // SKU collation can equate spellings that ASCII lowercase comparison cannot match.
        if ($unmatched) {
            foreach ($unresolved as $sku) {
                $rows = $this->loadQuantities([$sku], $stockId);
                $result[$sku] = $rows ? reset($rows) : null;
            }
        }
        return $result;
    }

    /**
     * Load available quantities keyed by ASCII lowercase SKU.
     *
     * @param string[]|int[] $skus
     * @param int $stockId
     * @return array<string|int, float>
     */
    private function loadQuantities(array $skus, int $stockId): array
    {
        $skus = array_map('strval', $skus);
        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select()->from(
            ['issl' => $this->resourceConnection->getTableName('inventory_source_stock_link')],
            []
        )->joinInner(
            ['is' => $this->resourceConnection->getTableName('inventory_source')],
            'issl.source_code = is.source_code',
            []
        )->joinInner(
            ['isi' => $this->resourceConnection->getTableName('inventory_source_item')],
            'issl.source_code = isi.source_code',
            []
        )->where(
            'issl.stock_id = ?',
            $stockId
        )->where(
            'is.enabled = ?',
            1
        )->where(
            'isi.sku IN (?)',
            $skus
        )->where(
            'isi.status = ?',
            SourceItemInterface::STATUS_IN_STOCK
        )->group(
            ['isi.sku']
        )->columns(
            [
                'sku' => 'isi.sku',
                'count' => new \Zend_Db_Expr('COUNT(*)'),
                'quantity' => new \Zend_Db_Expr(sprintf('SUM(isi.%s)', SourceItemInterface::QUANTITY)),
            ]
        );
        $quantities = [];
        foreach ($connection->fetchAll($select) as $item) {
            if ($item['count'] > 0) {
                $quantities[strtolower((string) $item['sku'])] = (float) $item['quantity'];
            }
        }

        return $quantities;
    }
}
