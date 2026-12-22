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
            $quantities[mb_strtolower((string) $sku)] = (float) $quantity;
        }

        // The database matches SKUs case-insensitively, so rows are mapped back to the requested SKUs.
        $result = [];
        foreach ($skus as $sku) {
            $result[$sku] = $quantities[mb_strtolower((string) $sku)] ?? 0.0;
        }
        return $result;
    }
}
