<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryReservations\Model\ResourceModel;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Inventory\Model\ResourceModel\FetchRowsByRequestedSku;
use Magento\InventoryReservationsApi\Model\ReservationInterface;

/**
 * Aggregate reservations for a stock combining stock-scoped rows and rows of the sources linked to it.
 */
class GetSourceAggregatedReservationsQuantity
{
    /**
     * @var FetchRowsByRequestedSku
     */
    private readonly FetchRowsByRequestedSku $fetchRowsByRequestedSku;

    /**
     * @param ResourceConnection $resource
     * @param FetchRowsByRequestedSku|null $fetchRowsByRequestedSku
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        ?FetchRowsByRequestedSku $fetchRowsByRequestedSku = null
    ) {
        $this->fetchRowsByRequestedSku = $fetchRowsByRequestedSku
            ?? ObjectManager::getInstance()->get(FetchRowsByRequestedSku::class);
    }

    /**
     * Get the summed reservation quantity per SKU for the given stock.
     *
     * @param string[] $skus
     * @param int $stockId
     * @return array<string, float>
     */
    public function execute(array $skus, int $stockId): array
    {
        $rows = $this->fetchRowsByRequestedSku->execute(
            $skus,
            'reservations.sku',
            fn (array $requestedSkus): Select => $this->createSelect($requestedSkus, $stockId)
        );
        $result = [];
        foreach ($skus as $sku) {
            $result[$sku] = isset($rows[$sku]) ? (float) $rows[$sku]['quantity'] : 0.0;
        }
        return $result;
    }

    /**
     * Build the reservation quantity query.
     *
     * @param string[]|int[] $skus
     * @param int $stockId
     * @return Select
     */
    private function createSelect(array $skus, int $stockId): Select
    {
        $connection = $this->resource->getConnection();
        $reservationTable = $this->resource->getTableName('inventory_reservation');

        $stockScopedSelect = $connection->select()
            ->from(
                $reservationTable,
                [ReservationInterface::SKU, ReservationInterface::QUANTITY]
            )
            ->where(ReservationInterface::STOCK_ID . ' = ?', $stockId)
            ->where(ReservationInterface::SKU . ' IN (?)', $skus)
            ->where(ReservationInterface::SOURCE_CODE . ' IS NULL');

        $sourceScopedSelect = $connection->select()
            ->from(
                ['reservation' => $reservationTable],
                [ReservationInterface::SKU, ReservationInterface::QUANTITY]
            )
            ->joinInner(
                ['stock_source_link' => $this->resource->getTableName('inventory_source_stock_link')],
                'stock_source_link.source_code = reservation.' . ReservationInterface::SOURCE_CODE,
                []
            )
            ->joinInner(
                ['source' => $this->resource->getTableName('inventory_source')],
                'source.source_code = stock_source_link.source_code',
                []
            )
            ->where('stock_source_link.stock_id = ?', $stockId)
            ->where('source.enabled = ?', 1)
            ->where('reservation.' . ReservationInterface::SKU . ' IN (?)', $skus);

        $unionSelect = $connection->select()->union(
            [$stockScopedSelect, $sourceScopedSelect],
            Select::SQL_UNION_ALL
        );

        $select = $connection->select()
            ->from(
                ['reservations' => $unionSelect],
                [
                    ReservationInterface::SKU,
                    ReservationInterface::QUANTITY => 'SUM(' . ReservationInterface::QUANTITY . ')',
                ]
            )
            ->group(ReservationInterface::SKU);

        return $select;
    }
}
