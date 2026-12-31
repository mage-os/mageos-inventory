<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Plugin\InventoryApi\StockRepository;

use Magento\Catalog\Model\Indexer\Product\Price\Processor as PriceIndexProcessor;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryApi\Api\StockRepositoryInterface;
use Magento\InventorySalesApi\Model\GetAssignedSalesChannelsForStockInterface;

/**
 * Invalidate the price index when a stock gets or loses a website
 *
 * The price index only contains the products that are salable in the stock of the website. The search index depends on
 * the price index, so it is invalidated as well. Both purge the cached pages after the reindex.
 */
class InvalidatePriceIndexOnWebsiteChangePlugin
{
    /**
     * @param GetAssignedSalesChannelsForStockInterface $getAssignedSalesChannelsForStock
     * @param PriceIndexProcessor $priceIndexProcessor
     */
    public function __construct(
        private readonly GetAssignedSalesChannelsForStockInterface $getAssignedSalesChannelsForStock,
        private readonly PriceIndexProcessor $priceIndexProcessor
    ) {
    }

    /**
     * Invalidate the price index when a stock gets or loses a website
     *
     * @param StockRepositoryInterface $subject
     * @param callable $proceed
     * @param StockInterface $stock
     * @return int
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundSave(StockRepositoryInterface $subject, callable $proceed, StockInterface $stock): int
    {
        $channelsBefore = $stock->getStockId() ? $this->getSalesChannels((int) $stock->getStockId()) : [];
        $stockId = $proceed($stock);

        if ($this->getSalesChannels($stockId) !== $channelsBefore) {
            $priceIndexer = $this->priceIndexProcessor->getIndexer();
            if ($priceIndexer->isValid()) {
                $priceIndexer->invalidate();
            }
        }

        return $stockId;
    }

    /**
     * Get the sales channels of a stock in a comparable form
     *
     * @param int $stockId
     * @return string[]
     */
    private function getSalesChannels(int $stockId): array
    {
        $salesChannels = [];
        foreach ($this->getAssignedSalesChannelsForStock->execute($stockId) as $salesChannel) {
            $salesChannels[] = $salesChannel->getType() . ':' . $salesChannel->getCode();
        }
        sort($salesChannels);

        return $salesChannels;
    }
}
