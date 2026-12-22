<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryGraphQl\Model\Resolver;

use Magento\Bundle\Model\Product\Type;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\Resolver\BatchRequestItemInterface;
use Magento\Framework\GraphQl\Query\Resolver\BatchResolverInterface;
use Magento\Framework\GraphQl\Query\Resolver\BatchResponse;
use Magento\Framework\GraphQl\Query\Resolver\BatchResponseFactory;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\Framework\GraphQl\Query\Resolver\ValueFactory;
use Magento\InventoryCatalog\Model\GetStockIdForCurrentWebsite;
use Magento\InventorySalesApi\Model\GetStockItemsDataInterface;
use Psr\Log\LoggerInterface;

/**
 * Resolve stock status of several products after loading their stock data with one query.
 *
 * Every product is still answered by StockStatusProvider, so plugins on that resolver apply.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class StockStatus implements BatchResolverInterface
{
    /**
     * Initialize stock-status resolution dependencies.
     *
     * @param GetStockIdForCurrentWebsite $getStockIdForCurrentWebsite
     * @param GetStockItemsDataInterface $getStockItemsData
     * @param StockStatusProvider $stockStatusProvider
     * @param ValueFactory $valueFactory
     * @param BatchResponseFactory $batchResponseFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly GetStockIdForCurrentWebsite $getStockIdForCurrentWebsite,
        private readonly GetStockItemsDataInterface $getStockItemsData,
        private readonly StockStatusProvider $stockStatusProvider,
        private readonly ValueFactory $valueFactory,
        private readonly BatchResponseFactory $batchResponseFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function resolve(ContextInterface $context, Field $field, array $requests): BatchResponse
    {
        $this->preloadStockData($requests);

        $response = $this->batchResponseFactory->create();
        foreach ($requests as $request) {
            $response->addResponse($request, $this->resolveSingle($field, $context, $request));
        }

        return $response;
    }

    /**
     * Load the stock data of all products into the request cache of GetStockItemsDataInterface in the graphql area
     *
     * A failure is only logged, because every product is looked up on its own when its data is not cached.
     *
     * @param BatchRequestItemInterface[] $requests
     * @return void
     */
    private function preloadStockData(array $requests): void
    {
        try {
            $skus = [];
            foreach ($requests as $request) {
                $sku = $this->getSkuToPreload($request);
                if ($sku !== null) {
                    $skus[$sku] = $sku;
                }
            }
            if (count($skus) > 1) {
                $this->getStockItemsData->execute(array_values($skus), $this->getStockIdForCurrentWebsite->execute());
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Unable to preload stock data for stock_status.', ['exception' => $e]);
        }
    }

    /**
     * Resolve one request with the single product resolver; its error is reported for that request only
     *
     * @param Field $field
     * @param ContextInterface $context
     * @param BatchRequestItemInterface $request
     * @return mixed
     */
    private function resolveSingle(Field $field, ContextInterface $context, BatchRequestItemInterface $request): mixed
    {
        try {
            return $this->stockStatusProvider->resolve(
                $field,
                $context,
                $request->getInfo(),
                $request->getValue(),
                $request->getArgs()
            );
        } catch (\Throwable $e) {
            return $this->valueFactory->create(
                static function () use ($e) {
                    throw $e;
                }
            );
        }
    }

    /**
     * Get the SKU StockStatusProvider will look up, or null when it does not need stock data or reports an error
     *
     * @param BatchRequestItemInterface $request
     * @return string|null
     */
    private function getSkuToPreload(BatchRequestItemInterface $request): ?string
    {
        $value = $request->getValue() ?? [];
        $product = $value['model'] ?? null;
        if (!$product instanceof ProductInterface || $this->isBundleToBeBought($product)) {
            return null;
        }
        $sku = empty($product->getOptions()) ? $product->getSku() : ($value['sku'] ?? null);

        return is_string($sku) ? $sku : null;
    }

    /**
     * Bundles intended to be bought are checked by their selections and not by their own stock data
     *
     * @param ProductInterface $product
     * @return bool
     */
    private function isBundleToBeBought(ProductInterface $product): bool
    {
        return $product->getTypeId() === Type::TYPE_CODE && $product->getCustomOption('info_buyRequest');
    }
}
