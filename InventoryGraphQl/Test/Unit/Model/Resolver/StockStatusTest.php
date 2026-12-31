<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryGraphQl\Test\Unit\Model\Resolver;

use GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter;
use Magento\Bundle\Model\Product\Type;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\Resolver\BatchResponse;
use Magento\Framework\GraphQl\Query\Resolver\BatchResponseFactory;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\Framework\GraphQl\Query\Resolver\ResolveRequest;
use Magento\Framework\GraphQl\Query\Resolver\Value;
use Magento\Framework\GraphQl\Query\Resolver\ValueFactory;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\InventoryCatalog\Model\GetStockIdForCurrentWebsite;
use Magento\InventoryGraphQl\Model\Resolver\StockStatus;
use Magento\InventoryGraphQl\Model\Resolver\StockStatusProvider;
use Magento\InventorySalesApi\Model\GetStockItemsDataInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class StockStatusTest extends TestCase
{
    private const STOCK_ID = 2;

    /**
     * @var GetStockIdForCurrentWebsite|MockObject
     */
    private GetStockIdForCurrentWebsite $getStockId;

    /**
     * @var GetStockItemsDataInterface|MockObject
     */
    private GetStockItemsDataInterface $getStockItemsData;

    /**
     * @var StockStatusProvider|MockObject
     */
    private StockStatusProvider $stockStatusProvider;

    /**
     * @var LoggerInterface|MockObject
     */
    private LoggerInterface $logger;

    /**
     * @var StockStatus
     */
    private StockStatus $model;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->getStockId = $this->createMock(GetStockIdForCurrentWebsite::class);
        $this->getStockItemsData = $this->createMock(GetStockItemsDataInterface::class);
        $this->stockStatusProvider = $this->createMock(StockStatusProvider::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $responseFactory = $this->createStub(BatchResponseFactory::class);
        $responseFactory->method('create')->willReturn(new BatchResponse());
        $valueFactory = $this->createStub(ValueFactory::class);
        $valueFactory->method('create')->willReturnCallback(fn (callable $callback) => new Value($callback));

        $this->model = new StockStatus(
            $this->getStockId,
            $this->getStockItemsData,
            $this->stockStatusProvider,
            $valueFactory,
            $responseFactory,
            $this->logger
        );
    }

    public function testStockDataIsPreloadedOnceAndEveryItemIsResolvedOnItsOwn(): void
    {
        $this->getStockId->method('execute')->willReturn(self::STOCK_ID);
        $this->getStockItemsData->expects($this->once())
            ->method('execute')
            ->with(['first', '1001', 'variant'], self::STOCK_ID);
        $this->logger->expects($this->never())->method('warning');

        $this->assertResolvedByProvider(
            [
                $this->request($this->product('simple', 'first')),
                $this->request($this->product('simple', '1001')),
                $this->request($this->product('simple', 'first')),
                $this->request($this->product('simple', 'parent', ['option']), 'variant'),
            ]
        );
    }

    public function testStockDataIsNotPreloadedForOneSku(): void
    {
        $this->getStockItemsData->expects($this->never())->method('execute');

        $this->assertResolvedByProvider(
            [$this->request($this->product('simple', 'first')), $this->request($this->product('simple', 'first'))]
        );
    }

    public function testItemsWithoutStockLookupAreNotPreloaded(): void
    {
        $this->getStockItemsData->expects($this->never())->method('execute');

        $this->assertResolvedByProvider(
            [
                $this->request($this->product('simple', 'first')),
                $this->request($this->product(Type::TYPE_CODE, 'bundle', [], true)),
                $this->createRequest([]),
            ]
        );
    }

    public function testFailedPreloadIsLoggedAndEveryItemIsStillResolved(): void
    {
        $exception = new LocalizedException(__('Could not receive Stock Item data'));
        $this->getStockId->method('execute')->willReturn(self::STOCK_ID);
        $this->getStockItemsData->method('execute')->willThrowException($exception);
        $this->logger->expects($this->once())
            ->method('warning')
            ->with($this->isString(), ['exception' => $exception]);

        $this->assertResolvedByProvider(
            [$this->request($this->product('simple', 'first')), $this->request($this->product('simple', 'second'))]
        );
    }

    public function testFailingItemFailsOnlyItself(): void
    {
        $failing = $this->createRequest([]);
        $valid = $this->request($this->product('simple', 'first'));
        $exception = new LocalizedException(__('"model" value should be specified'));
        $this->stockStatusProvider->method('resolve')->willReturnCallback(
            fn (...$args) => $args[3] ? 'IN_STOCK' : throw $exception
        );

        $response = $this->resolve([$failing, $valid]);

        $this->assertSame('IN_STOCK', $response->findResponseFor($valid));
        $value = $response->findResponseFor($failing);
        $this->assertInstanceOf(Value::class, $value);
        $this->expectExceptionObject($exception);
        $adapter = new SyncPromiseAdapter();
        $adapter->wait($adapter->convertThenable($value));
    }

    /**
     * @param ResolveRequest[] $requests
     */
    private function assertResolvedByProvider(array $requests): void
    {
        $values = [];
        $this->stockStatusProvider->expects($this->exactly(count($requests)))
            ->method('resolve')
            ->willReturnCallback(
                function (...$args) use (&$values): string {
                    $values[] = $args[3];
                    return 'STATUS_' . count($values);
                }
            );

        $response = $this->resolve($requests);

        foreach ($requests as $index => $request) {
            $this->assertSame($request->getValue(), $values[$index]);
            $this->assertSame('STATUS_' . ($index + 1), $response->findResponseFor($request));
        }
    }

    /**
     * @param ResolveRequest[] $requests
     */
    private function resolve(array $requests): BatchResponse
    {
        return $this->model->resolve(
            $this->createStub(ContextInterface::class),
            $this->createStub(Field::class),
            $requests
        );
    }

    /**
     * @param string[] $options
     */
    private function product(string $typeId, string $sku, array $options = [], bool $toBeBought = false): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn($typeId);
        $product->method('getSku')->willReturn($sku);
        $product->method('getOptions')->willReturn($options);
        $product->method('getCustomOption')
            ->willReturnMap([['info_buyRequest', $toBeBought ? new DataObject() : null]]);

        return $product;
    }

    private function request(Product $product, ?string $sku = null): ResolveRequest
    {
        return $this->createRequest(['model' => $product, 'sku' => $sku ?? $product->getSku()]);
    }

    private function createRequest(array $value): ResolveRequest
    {
        return new ResolveRequest(
            $this->createStub(Field::class),
            $this->createStub(ContextInterface::class),
            $this->createStub(ResolveInfo::class),
            $value,
            null
        );
    }
}
