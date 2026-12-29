<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryReservations\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\InventoryReservationsApi\Model\ReservationInterface;

/**
 * Aggregate reservations for a stock combining stock-scoped rows and rows of the sources linked to it.
 */
class GetSourceAggregatedReservationsQuantity
{
    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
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
        $quantities = $this->loadQuantities($skus, $stockId);
        $unmatched = $quantities;
        $result = [];
        $unresolved = [];
        foreach ($skus as $sku) {
            $key = strtolower((string) $sku);
            $result[$sku] = $quantities[$key] ?? 0.0;
            if (!isset($quantities[$key])) {
                $unresolved[$sku] = (string) $sku;
            }
            unset($unmatched[$key]);
        }
        // SKU collation can equate spellings that ASCII lowercase comparison cannot match.
        if ($unmatched) {
            foreach ($unresolved as $sku) {
                $rows = $this->loadQuantities([$sku], $stockId);
                $result[$sku] = $rows ? reset($rows) : 0.0;
            }
        }
        return $result;
    }

    /**
     * Load reservation quantities keyed by ASCII lowercase SKU.
     *
     * @param string[]|int[] $skus
     * @param int $stockId
     * @return array<string|int, float>
     */
    private function loadQuantities(array $skus, int $stockId): array
    {
        $skus = array_map('strval', $skus);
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

        $quantities = [];
        foreach ($connection->fetchPairs($select) as $sku => $quantity) {
            $quantities[strtolower((string) $sku)] = (float) $quantity;
        }

        return $quantities;
    }
}
