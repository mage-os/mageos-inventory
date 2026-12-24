<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Test\Unit\Model\Queue\UpdateIndexSalabilityStatus;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryIndexer\Model\ProductSalabilityChangeProcessorInterface;
use Magento\InventoryIndexer\Model\Queue\GetSalabilityDataForUpdate;
use Magento\InventoryIndexer\Model\Queue\ReservationData;
use Magento\InventoryIndexer\Model\Queue\UpdateIndexSalabilityStatus\IndexProcessor;
use Magento\InventoryIndexer\Model\ResourceModel\UpdateIsSalable;
use Magento\InventoryIndexer\Model\ResourceModel\UpdateLegacyStockStatus;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexNameBuilder;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexStructureInterface;
use Magento\InventorySalesApi\Model\GetStockItemsDataInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndexProcessor::class)]
class IndexProcessorTest extends TestCase
{
    /**
     * @var GetSalabilityDataForUpdate|MockObject
     */
    private $getSalabilityDataForUpdate;

    /**
     * @var GetStockItemsDataInterface|MockObject
     */
    private $getStockItemsData;

    /**
     * @var ProductSalabilityChangeProcessorInterface|MockObject
     */
    private $productSalabilityChangeProcessor;

    /**
     * @var IndexProcessor
     */
    private $indexProcessor;

    protected function setUp(): void
    {
        $this->getSalabilityDataForUpdate = $this->createMock(GetSalabilityDataForUpdate::class);
        $this->getStockItemsData = $this->createMock(GetStockItemsDataInterface::class);
        $this->productSalabilityChangeProcessor = $this->createMock(ProductSalabilityChangeProcessorInterface::class);
        $defaultStockProvider = $this->createMock(DefaultStockProviderInterface::class);
        $defaultStockProvider->method('getId')->willReturn(1);

        $this->indexProcessor = new IndexProcessor(
            $this->createMock(IndexNameBuilder::class),
            $this->createMock(IndexStructureInterface::class),
            $this->createMock(UpdateIsSalable::class),
            $this->getSalabilityDataForUpdate,
            $defaultStockProvider,
            $this->createMock(UpdateLegacyStockStatus::class),
            $this->getStockItemsData,
            $this->productSalabilityChangeProcessor
        );
    }

    /**
     * @param array<string, bool> $dataForUpdate
     * @param array $indexedItems
     * @param string[] $expectedSkus
     */
    #[DataProvider('changedSalabilityDataProvider')]
    public function testProcessesOnlyProductsWithChangedSalability(
        array $dataForUpdate,
        array $indexedItems,
        array $expectedSkus
    ): void {
        $this->getSalabilityDataForUpdate->method('execute')->willReturn($dataForUpdate);
        $this->getStockItemsData->method('execute')->willReturn($indexedItems);
        $processedSkus = [];
        $this->productSalabilityChangeProcessor->method('execute')
            ->willReturnCallback(function (array $skus) use (&$processedSkus) {
                $processedSkus = array_merge($processedSkus, $skus);
            });

        $result = $this->indexProcessor->execute(new ReservationData(array_keys($dataForUpdate), 1));

        self::assertSame($dataForUpdate, $result);
        self::assertSame($expectedSkus, $processedSkus);
    }

    public static function changedSalabilityDataProvider(): array
    {
        return [
            'nothing to update' => [[], [], []],
            'still salable' => [['P1' => true], ['P1' => ['is_salable' => '1']], []],
            'back in stock' => [['P1' => true], ['P1' => ['is_salable' => '0']], ['P1']],
            'sold out' => [['P1' => false], ['P1' => ['is_salable' => '1']], ['P1']],
            'not indexed yet' => [['P1' => true], ['P1' => null], ['P1']],
            'numeric SKU' => [['100' => true], ['100' => ['is_salable' => '0']], ['100']],
            'one of two changed' => [
                ['P1' => true, 'P2' => true],
                ['P1' => ['is_salable' => '1'], 'P2' => ['is_salable' => '0']],
                ['P2']
            ]
        ];
    }

    public function testDeletedProductDoesNotPreventProcessingOfOtherProducts(): void
    {
        $this->getSalabilityDataForUpdate->method('execute')->willReturn(['P1' => true, 'deleted' => false]);
        $this->getStockItemsData->method('execute')->willReturn([
            'P1' => ['is_salable' => '0'],
            'deleted' => ['is_salable' => '1']
        ]);
        $processedSkus = [];
        $this->productSalabilityChangeProcessor->method('execute')
            ->willReturnCallback(function (array $skus) use (&$processedSkus) {
                if (in_array('deleted', $skus, true)) {
                    throw new NoSuchEntityException();
                }
                $processedSkus[] = $skus;
            });

        $this->indexProcessor->execute(new ReservationData(['P1', 'deleted'], 1));

        self::assertSame([['P1']], $processedSkus);
    }
}
