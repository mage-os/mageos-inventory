<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryReservations\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\InventoryReservationsApi\Model\GetReservationsQuantityBySkuListInterface;
use Magento\InventoryReservationsApi\Model\ReservationInterface;
use Magento\InventoryReservationsApi\Model\SourceReservationsConfig;

class GetReservationsQuantityBySkuList implements GetReservationsQuantityBySkuListInterface
{
    /**
     * @param ResourceConnection $resource
     * @param SourceReservationsConfig $sourceReservationsConfig
     * @param GetSourceAggregatedReservationsQuantity $getSourceAggregatedReservationsQuantity
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly SourceReservationsConfig $sourceReservationsConfig,
        private readonly GetSourceAggregatedReservationsQuantity $getSourceAggregatedReservationsQuantity
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(array $skus, int $stockId): array
    {
        if ($this->sourceReservationsConfig->isEnabled()) {
            return $this->getSourceAggregatedReservationsQuantity->execute($skus, $stockId);
        }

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

        $select = $connection->select()
            ->from(
                $reservationTable,
                [
                    ReservationInterface::SKU,
                    ReservationInterface::QUANTITY => 'SUM(' . ReservationInterface::QUANTITY . ')'
                ]
            )
            ->where(ReservationInterface::STOCK_ID . ' = ?', $stockId)
            ->where(ReservationInterface::SKU . ' IN (?)', $skus)
            ->group([ReservationInterface::STOCK_ID, ReservationInterface::SKU]);

        $quantities = [];
        foreach ($connection->fetchPairs($select) as $sku => $quantity) {
            $quantities[strtolower((string) $sku)] = (float) $quantity;
        }

        return $quantities;
    }
}
