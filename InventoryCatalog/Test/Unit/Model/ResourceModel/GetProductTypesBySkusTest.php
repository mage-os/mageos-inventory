<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Unit\Model\ResourceModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\InventoryCatalog\Model\ResourceModel\GetProductTypesBySkus;
use PHPUnit\Framework\TestCase;

class GetProductTypesBySkusTest extends TestCase
{
    public function testExecute(): void
    {
        $skus = ['mixed-SKU', 123];
        $rows = ['Mixed-Sku' => 'simple', 123 => 'virtual', 'unrequested' => 'bundle'];
        $expected = ['Mixed-Sku' => 'simple', 123 => 'virtual', '' => 'bundle'];

        $select = $this->createMock(Select::class);
        $select->expects(self::once())->method('from')
            ->with('catalog_product_entity', [ProductInterface::SKU, ProductInterface::TYPE_ID])
            ->willReturnSelf();
        $select->expects(self::once())->method('where')
            ->with('sku IN (?)', self::identicalTo(['mixed-SKU', '123']))
            ->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::once())->method('select')->willReturn($select);
        $connection->expects(self::once())->method('fetchPairs')->with($select)->willReturn($rows);

        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::once())->method('getConnection')->willReturn($connection);
        $resource->expects(self::once())->method('getTableName')
            ->with('catalog_product_entity')->willReturn('catalog_product_entity');

        $model = new GetProductTypesBySkus($resource);

        self::assertSame($expected, $model->execute($skus));
    }
}
