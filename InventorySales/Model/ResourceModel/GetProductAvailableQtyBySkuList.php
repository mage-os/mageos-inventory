<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventorySales\Model\ResourceModel;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Inventory\Model\ResourceModel\FetchRowsByRequestedSku;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventorySalesApi\Model\GetProductAvailableQtyBySkuListInterface;

class GetProductAvailableQtyBySkuList implements GetProductAvailableQtyBySkuListInterface
{
    /**
     * @var FetchRowsByRequestedSku
     */
    private readonly FetchRowsByRequestedSku $fetchRowsByRequestedSku;

    /**
     * @param ResourceConnection $resourceConnection
     * @param FetchRowsByRequestedSku|null $fetchRowsByRequestedSku
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        ?FetchRowsByRequestedSku $fetchRowsByRequestedSku = null
    ) {
        $this->fetchRowsByRequestedSku = $fetchRowsByRequestedSku
            ?? ObjectManager::getInstance()->get(FetchRowsByRequestedSku::class);
    }

    /**
     * @inheritDoc
     */
    public function execute(array $skus, int $stockId): array
    {
        $rows = $this->fetchRowsByRequestedSku->execute(
            $skus,
            'isi.sku',
            fn (array $requestedSkus): Select => $this->createSelect($requestedSkus, $stockId)
        );
        $result = [];
        foreach ($skus as $sku) {
            $result[$sku] = isset($rows[$sku]) && $rows[$sku]['count'] > 0
                ? (float) $rows[$sku]['quantity']
                : null;
        }
        return $result;
    }

    /**
     * Build the available quantity query.
     *
     * @param string[]|int[] $skus
     * @param int $stockId
     * @return Select
     */
    private function createSelect(array $skus, int $stockId): Select
    {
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
        return $select;
    }
}
