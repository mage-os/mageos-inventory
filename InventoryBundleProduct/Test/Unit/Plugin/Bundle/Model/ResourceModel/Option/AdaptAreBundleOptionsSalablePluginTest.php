<?php
/**
 * Copyright 2026 Henk Valk
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryBundleProduct\Test\Unit\Plugin\Bundle\Model\ResourceModel\Option;

use Magento\Bundle\Model\ResourceModel\Option\AreBundleOptionsSalable;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryBundleProduct\Model\IsBundleProductChildrenSalable;
use Magento\InventoryBundleProduct\Plugin\Bundle\Model\ResourceModel\Option\AdaptAreBundleOptionsSalablePlugin;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryCatalogApi\Model\GetSkusByProductIdsInterface;
use Magento\InventorySalesApi\Model\StockByWebsiteIdResolverInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class AdaptAreBundleOptionsSalablePluginTest extends TestCase
{
    /**
     * @var StockInterface|Stub
     */
    private $stock;

    /**
     * @var IsBundleProductChildrenSalable|MockObject
     */
    private $isBundleProductChildrenSalable;

    /**
     * @var AdaptAreBundleOptionsSalablePlugin
     */
    private $plugin;

    protected function setUp(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $this->stock = $this->createStub(StockInterface::class);
        $stockByWebsiteIdResolver = $this->createStub(StockByWebsiteIdResolverInterface::class);
        $stockByWebsiteIdResolver->method('execute')->willReturn($this->stock);

        $defaultStockProvider = $this->createStub(DefaultStockProviderInterface::class);
        $defaultStockProvider->method('getId')->willReturn(1);

        $getSkusByProductIds = $this->createStub(GetSkusByProductIdsInterface::class);
        $getSkusByProductIds->method('execute')->willReturn([10 => 'bundle']);

        $this->isBundleProductChildrenSalable = $this->createMock(IsBundleProductChildrenSalable::class);

        $this->plugin = new AdaptAreBundleOptionsSalablePlugin(
            $storeManager,
            $stockByWebsiteIdResolver,
            $defaultStockProvider,
            $getSkusByProductIds,
            $this->isBundleProductChildrenSalable
        );
    }

    public function testDefaultStockUsesLegacyCheck(): void
    {
        $this->stock->method('getStockId')->willReturn(1);
        $this->isBundleProductChildrenSalable->expects($this->never())->method('execute');

        self::assertFalse($this->execute(false));
    }

    public function testNonDefaultStockUsesWebsiteStock(): void
    {
        $this->stock->method('getStockId')->willReturn(2);
        $this->isBundleProductChildrenSalable->expects($this->once())
            ->method('execute')
            ->with('bundle', 2)
            ->willReturn(true);

        self::assertTrue($this->execute(false));
    }

    private function execute(bool $legacyResult): bool
    {
        return $this->plugin->aroundExecute(
            $this->createStub(AreBundleOptionsSalable::class),
            fn () => $legacyResult,
            10,
            1
        );
    }
}
