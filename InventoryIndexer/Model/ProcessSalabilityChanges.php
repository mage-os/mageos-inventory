<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventoryCatalogApi\Model\GetSkusByProductIdsInterface;
use Magento\InventoryIndexer\Model\ResourceModel\GetSalableProductIds;

/**
 * Reindex stocks and update everything that depends on the salability of the products that changed
 */
class ProcessSalabilityChanges
{
    /**
     * Products to process at once
     */
    private const BATCH_SIZE = 1000;

    /**
     * @param GetSalableProductIds $getSalableProductIds
     * @param GetSkusByProductIdsInterface $getSkusByProductIds
     * @param ProductSalabilityChangeProcessorInterface $productSalabilityChangeProcessor
     */
    public function __construct(
        private readonly GetSalableProductIds $getSalableProductIds,
        private readonly GetSkusByProductIdsInterface $getSkusByProductIds,
        private readonly ProductSalabilityChangeProcessorInterface $productSalabilityChangeProcessor
    ) {
    }

    /**
     * Reindex stocks and process the products whose salability changed
     *
     * @param int[] $stockIds
     * @param callable $reindex
     * @return void
     */
    public function execute(array $stockIds, callable $reindex): void
    {
        $salableBefore = [];
        foreach ($stockIds as $stockId) {
            $salableBefore[$stockId] = $this->getSalableProductIds->execute($stockId);
        }

        $reindex();

        $changedIds = [];
        foreach ($stockIds as $stockId) {
            $salableAfter = $this->getSalableProductIds->execute($stockId);
            $changedIds[] = array_diff($salableBefore[$stockId], $salableAfter);
            $changedIds[] = array_diff($salableAfter, $salableBefore[$stockId]);
            unset($salableBefore[$stockId]);
        }
        $changedIds = array_unique(array_merge(...$changedIds));

        foreach (array_chunk($changedIds, self::BATCH_SIZE) as $productIds) {
            $this->process($productIds);
        }
    }

    /**
     * Process products whose salability changed
     *
     * @param int[] $productIds
     * @return void
     */
    private function process(array $productIds): void
    {
        try {
            $this->productSalabilityChangeProcessor->execute(
                array_values($this->getSkusByProductIds->execute($productIds))
            );
        } catch (NoSuchEntityException $e) {
            if (count($productIds) > 1) {
                // One of the products was deleted in the meantime, the others still need the update
                foreach ($productIds as $productId) {
                    $this->process([$productId]);
                }
            }
        }
    }
}
