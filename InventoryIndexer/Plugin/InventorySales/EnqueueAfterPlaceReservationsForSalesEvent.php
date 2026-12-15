<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Plugin\InventorySales;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Framework\Model\CallbackPool;
use Magento\InventoryIndexer\Model\Queue\ReservationData;
use Magento\InventoryIndexer\Model\Queue\ReservationDataFactory;
use Magento\InventorySalesApi\Api\PlaceReservationsForSalesEventInterface;
use Magento\InventorySalesApi\Api\Data\ItemToSellInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Model\GetAssignedStockIdForWebsiteInterface;

/**
 * Enqueue reservations processing after appending in order to recalculate index salability status.
 *
 * When reservations are placed inside a DB transaction (e.g. shipment save), the message is published after the
 * outermost commit, so the consumer never evaluates salability against uncommitted (invisible) data.
 */
class EnqueueAfterPlaceReservationsForSalesEvent
{
    /**
     * Queue topic name.
     */
    private const TOPIC_RESERVATIONS_UPDATE_SALABILITY_STATUS = 'inventory.reservations.updateSalabilityStatus';

    /**
     * @var PublisherInterface
     */
    private $publisher;

    /**
     * @var GetAssignedStockIdForWebsiteInterface
     */
    private $getAssignedStockIdForWebsite;

    /**
     * @var ReservationDataFactory
     */
    private $reservationDataFactory;

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @param PublisherInterface $publisher
     * @param GetAssignedStockIdForWebsiteInterface $getAssignedStockIdForWebsite
     * @param ReservationDataFactory $reservationDataFactory
     * @param ResourceConnection|null $resourceConnection
     */
    public function __construct(
        PublisherInterface $publisher,
        GetAssignedStockIdForWebsiteInterface $getAssignedStockIdForWebsite,
        ReservationDataFactory $reservationDataFactory,
        ?ResourceConnection $resourceConnection = null
    ) {
        $this->publisher = $publisher;
        $this->getAssignedStockIdForWebsite = $getAssignedStockIdForWebsite;
        $this->reservationDataFactory = $reservationDataFactory;
        $this->resourceConnection = $resourceConnection
            ?? ObjectManager::getInstance()->get(ResourceConnection::class);
    }

    /**
     * Publish reservation data for reindex, deferred until commit when a transaction is open.
     *
     * Commit callbacks run from AbstractResource::commit() at transaction level 0 and are discarded on rollback.
     *
     * @param PlaceReservationsForSalesEventInterface $subject
     * @param void $result
     * @param ItemToSellInterface[] $items
     * @param SalesChannelInterface $salesChannel
     *
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterExecute(
        PlaceReservationsForSalesEventInterface $subject,
        $result,
        array $items,
        SalesChannelInterface $salesChannel
    ): void {
        $reservationData = $this->getReservationsDataObject($salesChannel, $items);
        $publish = function () use ($reservationData): void {
            $this->publisher->publish(self::TOPIC_RESERVATIONS_UPDATE_SALABILITY_STATUS, $reservationData);
        };

        $connection = $this->resourceConnection->getConnection();
        if ($connection->getTransactionLevel() > 0) {
            CallbackPool::attach(spl_object_hash($connection), $publish);
            return;
        }

        $publish();
    }

    /**
     * Build reservation data transfer objects.
     *
     * @param SalesChannelInterface $salesChannel
     * @param ItemToSellInterface[] $items
     *
     * @return ReservationData
     */
    private function getReservationsDataObject(SalesChannelInterface $salesChannel, array $items): ReservationData
    {
        $stockId = $this->getAssignedStockIdForWebsite->execute($salesChannel->getCode());
        $skus = array_map(
            function (ItemToSellInterface $itemToSell): string {
                return $itemToSell->getSku();
            },
            $items
        );

        return $this->reservationDataFactory->create(
            [
                'stock' => $stockId,
                'skus' => $skus
            ]
        );
    }
}
