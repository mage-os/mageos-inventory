<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryReservations\Model\ResourceModel;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Inventory\Model\ResourceModel\FetchRowsByRequestedSku;
use Magento\InventoryReservationsApi\Model\GetReservationsQuantityBySkuListInterface;
use Magento\InventoryReservationsApi\Model\ReservationInterface;
use Magento\InventoryReservationsApi\Model\SourceReservationsConfig;

class GetReservationsQuantityBySkuList implements GetReservationsQuantityBySkuListInterface
{
    /**
     * @var FetchRowsByRequestedSku
     */
    private readonly FetchRowsByRequestedSku $fetchRowsByRequestedSku;

    /**
     * @param ResourceConnection $resource
     * @param SourceReservationsConfig $sourceReservationsConfig
     * @param GetSourceAggregatedReservationsQuantity $getSourceAggregatedReservationsQuantity
     * @param FetchRowsByRequestedSku|null $fetchRowsByRequestedSku
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly SourceReservationsConfig $sourceReservationsConfig,
        private readonly GetSourceAggregatedReservationsQuantity $getSourceAggregatedReservationsQuantity,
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
        if ($this->sourceReservationsConfig->isEnabled()) {
            return $this->getSourceAggregatedReservationsQuantity->execute($skus, $stockId);
        }

        $rows = $this->fetchRowsByRequestedSku->execute(
            $skus,
            'sku',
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

        return $select;
    }
}
