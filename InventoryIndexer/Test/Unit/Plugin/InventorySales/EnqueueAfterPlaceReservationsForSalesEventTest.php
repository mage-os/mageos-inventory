<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Test\Unit\Plugin\InventorySales;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Framework\Model\CallbackPool;
use Magento\InventoryIndexer\Model\Queue\ReservationData;
use Magento\InventoryIndexer\Model\Queue\ReservationDataFactory;
use Magento\InventoryIndexer\Plugin\InventorySales\EnqueueAfterPlaceReservationsForSalesEvent;
use Magento\InventorySalesApi\Api\Data\ItemToSellInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\PlaceReservationsForSalesEventInterface;
use Magento\InventorySalesApi\Model\GetAssignedStockIdForWebsiteInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class EnqueueAfterPlaceReservationsForSalesEventTest extends TestCase
{
    private const TOPIC = 'inventory.reservations.updateSalabilityStatus';

    /**
     * @var EnqueueAfterPlaceReservationsForSalesEvent
     */
    private $plugin;

    /**
     * @var PublisherInterface|MockObject
     */
    private $publisher;

    /**
     * @var AdapterInterface|MockObject
     */
    private $connection;

    /**
     * @var ReservationData|MockObject
     */
    private $reservationData;

    protected function setUp(): void
    {
        $this->publisher = $this->createMock(PublisherInterface::class);
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->reservationData = $this->createMock(ReservationData::class);

        $getAssignedStockIdForWebsite = $this->createMock(GetAssignedStockIdForWebsiteInterface::class);
        $getAssignedStockIdForWebsite->method('execute')->with('base')->willReturn(1);
        $reservationDataFactory = $this->createMock(ReservationDataFactory::class);
        $reservationDataFactory->method('create')
            ->with(['stock' => 1, 'skus' => ['SKU-1']])
            ->willReturn($this->reservationData);
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($this->connection);

        $this->plugin = new EnqueueAfterPlaceReservationsForSalesEvent(
            $this->publisher,
            $getAssignedStockIdForWebsite,
            $reservationDataFactory,
            $resourceConnection
        );
    }

    protected function tearDown(): void
    {
        CallbackPool::clear(spl_object_hash($this->connection));
    }

    public function testPublishesImmediatelyOutsideTransaction(): void
    {
        $this->connection->method('getTransactionLevel')->willReturn(0);
        $this->publisher->expects($this->once())
            ->method('publish')
            ->with(self::TOPIC, $this->reservationData);

        $this->afterExecute();

        $this->assertSame([], CallbackPool::get(spl_object_hash($this->connection)));
    }

    public function testDefersPublishUntilCommitInsideTransaction(): void
    {
        $this->connection->method('getTransactionLevel')->willReturn(1);
        $this->publisher->expects($this->never())->method('publish');

        $this->afterExecute();

        $callbacks = CallbackPool::get(spl_object_hash($this->connection));
        $this->assertCount(1, $callbacks);
    }

    public function testDeferredCallbackPublishesOnCommit(): void
    {
        $this->connection->method('getTransactionLevel')->willReturn(1);
        $this->afterExecute();

        $this->publisher->expects($this->once())
            ->method('publish')
            ->with(self::TOPIC, $this->reservationData);
        foreach (CallbackPool::get(spl_object_hash($this->connection)) as $callback) {
            $callback();
        }
    }

    /**
     * Invoke the plugin for one item on the base website.
     *
     * @return void
     */
    private function afterExecute(): void
    {
        $item = $this->createMock(ItemToSellInterface::class);
        $item->method('getSku')->willReturn('SKU-1');
        $salesChannel = $this->createMock(SalesChannelInterface::class);
        $salesChannel->method('getCode')->willReturn('base');

        $this->plugin->afterExecute(
            $this->createMock(PlaceReservationsForSalesEventInterface::class),
            null,
            [$item],
            $salesChannel
        );
    }
}
