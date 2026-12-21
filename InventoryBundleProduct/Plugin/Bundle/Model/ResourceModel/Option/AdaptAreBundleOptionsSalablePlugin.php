<?php
/**
 * Copyright 2026 Henk Valk
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryBundleProduct\Plugin\Bundle\Model\ResourceModel\Option;

use Magento\Bundle\Model\ResourceModel\Option\AreBundleOptionsSalable;
use Magento\InventoryBundleProduct\Model\IsBundleProductChildrenSalable;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryCatalogApi\Model\GetSkusByProductIdsInterface;
use Magento\InventorySalesApi\Model\StockByWebsiteIdResolverInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Check bundle options salability against the website stock instead of the legacy stock item
 */
class AdaptAreBundleOptionsSalablePlugin
{
    /**
     * @param StoreManagerInterface $storeManager
     * @param StockByWebsiteIdResolverInterface $stockByWebsiteIdResolver
     * @param DefaultStockProviderInterface $defaultStockProvider
     * @param GetSkusByProductIdsInterface $getSkusByProductIds
     * @param IsBundleProductChildrenSalable $isBundleProductChildrenSalable
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly StockByWebsiteIdResolverInterface $stockByWebsiteIdResolver,
        private readonly DefaultStockProviderInterface $defaultStockProvider,
        private readonly GetSkusByProductIdsInterface $getSkusByProductIds,
        private readonly IsBundleProductChildrenSalable $isBundleProductChildrenSalable
    ) {
    }

    /**
     * Use the website stock when it is not the default stock
     *
     * @param AreBundleOptionsSalable $subject
     * @param callable $proceed
     * @param int $entityId
     * @param int $storeId
     * @return bool
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(
        AreBundleOptionsSalable $subject,
        callable $proceed,
        int $entityId,
        int $storeId
    ): bool {
        $websiteId = (int)$this->storeManager->getStore($storeId)->getWebsiteId();
        $stockId = (int)$this->stockByWebsiteIdResolver->execute($websiteId)->getStockId();
        if ($stockId === $this->defaultStockProvider->getId()) {
            return $proceed($entityId, $storeId);
        }

        $sku = $this->getSkusByProductIds->execute([$entityId])[$entityId];

        return $this->isBundleProductChildrenSalable->execute($sku, $stockId);
    }
}
