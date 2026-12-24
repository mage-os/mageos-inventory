<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Unit\Plugin\InventoryApi\StockRepository;

use Magento\Catalog\Model\Indexer\Product\Price\Processor as PriceIndexProcessor;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryApi\Api\StockRepositoryInterface;
use Magento\InventoryCatalog\Plugin\InventoryApi\StockRepository\InvalidatePriceIndexOnWebsiteChangePlugin;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Model\GetAssignedSalesChannelsForStockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidatePriceIndexOnWebsiteChangePlugin::class)]
class InvalidatePriceIndexOnWebsiteChangePluginTest extends TestCase
{
    /**
     * @param int|null $stockId
     * @param string[] $websitesBefore
     * @param string[] $websitesAfter
     * @param bool $isValid
     * @param bool $isInvalidated
     */
    #[DataProvider('websitesDataProvider')]
    public function testInvalidatesPriceIndexOnlyIfWebsitesChange(
        ?int $stockId,
        array $websitesBefore,
        array $websitesAfter,
        bool $isValid,
        bool $isInvalidated
    ): void {
        $websites = $websitesBefore;
        $getAssignedSalesChannels = $this->createMock(GetAssignedSalesChannelsForStockInterface::class);
        $getAssignedSalesChannels->method('execute')
            ->willReturnCallback(function () use (&$websites) {
                return array_map([$this, 'createSalesChannel'], $websites);
            });
        $priceIndexer = $this->createMock(IndexerInterface::class);
        $priceIndexer->method('isValid')->willReturn($isValid);
        $priceIndexer->expects($isInvalidated ? self::once() : self::never())->method('invalidate');
        $priceIndexProcessor = $this->createMock(PriceIndexProcessor::class);
        $priceIndexProcessor->method('getIndexer')->willReturn($priceIndexer);
        $stock = $this->createMock(StockInterface::class);
        $stock->method('getStockId')->willReturn($stockId);

        $plugin = new InvalidatePriceIndexOnWebsiteChangePlugin($getAssignedSalesChannels, $priceIndexProcessor);
        $result = $plugin->aroundSave(
            $this->createMock(StockRepositoryInterface::class),
            function () use (&$websites, $websitesAfter) {
                $websites = $websitesAfter;
                return 2;
            },
            $stock
        );

        self::assertSame(2, $result);
    }

    public static function websitesDataProvider(): array
    {
        return [
            'unchanged' => [2, ['us', 'eu'], ['eu', 'us'], true, false],
            'website added' => [2, ['us'], ['us', 'eu'], true, true],
            'website removed' => [2, ['us', 'eu'], ['us'], true, true],
            'new stock without website' => [null, [], [], true, false],
            'new stock with website' => [null, [], ['eu'], true, true],
            'index not valid, for example during the installation' => [null, [], ['base'], false, false]
        ];
    }

    /**
     * @param string $code
     * @return SalesChannelInterface
     */
    private function createSalesChannel(string $code): SalesChannelInterface
    {
        $salesChannel = $this->createMock(SalesChannelInterface::class);
        $salesChannel->method('getType')->willReturn(SalesChannelInterface::TYPE_WEBSITE);
        $salesChannel->method('getCode')->willReturn($code);

        return $salesChannel;
    }
}
