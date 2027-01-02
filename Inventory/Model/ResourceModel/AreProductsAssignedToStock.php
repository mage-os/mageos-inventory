<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\ResourceModel;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\InventoryApi\Model\AreProductsAssignedToStockInterface;

class AreProductsAssignedToStock implements AreProductsAssignedToStockInterface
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
     * @inheritdoc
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
            $result[$sku] = isset($rows[$sku]) && $rows[$sku]['count'] > 0;
        }
        return $result;
    }

    /**
     * Build the stock assignment query.
     *
     * @param string[]|int[] $skus
     * @param int $stockId
     * @return Select
     */
    private function createSelect(array $skus, int $stockId): Select
    {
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

        return $select;
    }
}
