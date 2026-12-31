<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Test\Unit\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventoryCatalogApi\Model\GetSkusByProductIdsInterface;
use Magento\InventoryIndexer\Model\ProcessSalabilityChanges;
use Magento\InventoryIndexer\Model\ProductSalabilityChangeProcessorInterface;
use Magento\InventoryIndexer\Model\ResourceModel\GetSalableProductIds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProcessSalabilityChanges::class)]
class ProcessSalabilityChangesTest extends TestCase
{
    /**
     * @param array<int, int[]> $salableBefore
     * @param array<int, int[]> $salableAfter
     * @param string[] $expectedSkus
     */
    #[DataProvider('salabilityDataProvider')]
    public function testProcessesOnlyProductsWithChangedSalability(
        array $salableBefore,
        array $salableAfter,
        array $expectedSkus
    ): void {
        self::assertSame($expectedSkus, $this->process($salableBefore, $salableAfter));
    }

    public static function salabilityDataProvider(): array
    {
        return [
            'nothing changed' => [[2 => [1, 2]], [2 => [2, 1]], []],
            'back in stock' => [[2 => [1]], [2 => [1, 2]], ['P2']],
            'sold out' => [[2 => [1, 2]], [2 => [2]], ['P1']],
            'new stock' => [[2 => []], [2 => [1, 2]], ['P1', 'P2']],
            'salable in another stock before' => [[2 => [1], 3 => []], [2 => [1], 3 => [1]], ['P1']],
            'changed in two stocks' => [[2 => [1], 3 => [1]], [2 => [], 3 => []], ['P1']],
            'one product deleted' => [[2 => [1, 2, 99]], [2 => []], ['P1', 'P2']],
        ];
    }

    public function testProcessesManyProductsInBatches(): void
    {
        $batches = [];
        $this->process([2 => []], [2 => range(100, 2599)], $batches);

        self::assertSame([1000, 1000, 500], array_map('count', $batches));
    }

    /**
     * Reindex with the given data and return the processed products. The product 99 doesn't exist.
     *
     * @param array<int, int[]> $salableBefore
     * @param array<int, int[]> $salableAfter
     * @param array $batches
     * @return string[]
     */
    private function process(array $salableBefore, array $salableAfter, array &$batches = []): array
    {
        $salable = $salableBefore;
        $getSalableProductIds = $this->createMock(GetSalableProductIds::class);
        $getSalableProductIds->method('execute')
            ->willReturnCallback(function (int $stockId) use (&$salable) {
                return $salable[$stockId];
            });
        $getSkusByProductIds = $this->createMock(GetSkusByProductIdsInterface::class);
        $getSkusByProductIds->method('execute')
            ->willReturnCallback(function (array $productIds) {
                if (in_array(99, $productIds, true)) {
                    throw new NoSuchEntityException();
                }
                return array_combine($productIds, array_map(fn (int $id) => 'P' . $id, $productIds));
            });
        $changeProcessor = $this->createMock(ProductSalabilityChangeProcessorInterface::class);
        $changeProcessor->method('execute')
            ->willReturnCallback(function (array $skus) use (&$batches) {
                $batches[] = $skus;
            });

        $model = new ProcessSalabilityChanges($getSalableProductIds, $getSkusByProductIds, $changeProcessor);
        $model->execute(array_keys($salableBefore), function () use (&$salable, $salableAfter) {
            $salable = $salableAfter;
        });

        return array_merge(...$batches);
    }
}
