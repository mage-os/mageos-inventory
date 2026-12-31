<?php
/**
 * Copyright 2026 Mage-OS
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Integration\StockSourceLink;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Validation\ValidationException;
use Magento\InventoryApi\Api\Data\StockSourceLinkInterfaceFactory;
use Magento\InventoryApi\Api\StockSourceLinksSaveInterface;
use Magento\InventoryApi\Test\Fixture\Source as SourceFixture;
use Magento\InventoryApi\Test\Fixture\Stock as StockFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests that stock source links use the source code of the source when it is submitted with a different letter case
 */
#[DbIsolation(true)]
#[DataFixture(SourceFixture::class, ['source_code' => 'warehouse_bravo'])]
#[DataFixture(StockFixture::class, as: 'stock')]
class SourceCodeCaseTest extends TestCase
{
    public function testSaveStoresTheSourceSpelling(): void
    {
        $this->saveLink('Warehouse_Bravo', 1);
        self::assertEquals(['warehouse_bravo' => 1], $this->getStoredPriorities());

        $this->saveLink('WAREHOUSE_BRAVO', 2);
        self::assertEquals(['warehouse_bravo' => 2], $this->getStoredPriorities());
    }

    #[DataProvider('rejectedSourceCodeProvider')]
    public function testSaveRejectsTheSourceCode(string $sourceCode, string $expectedError): void
    {
        try {
            $this->saveLink($sourceCode, 1);
            self::fail('Expected the link to be rejected');
        } catch (ValidationException $e) {
            self::assertSame(
                [$expectedError],
                array_map(static fn (LocalizedException $error): string => $error->getMessage(), $e->getErrors())
            );
        }
        self::assertSame([], $this->getStoredPriorities());
    }

    public static function rejectedSourceCodeProvider(): array
    {
        $defaultSourceError = 'Can not save link related to Default Source or Default Stock';

        return [
            'default source' => ['default', $defaultSourceError],
            'default source in a different letter case' => ['Default', $defaultSourceError],
            'trailing space' => ['warehouse_bravo ', '"source_code" can not contain whitespaces.'],
        ];
    }

    private function saveLink(string $sourceCode, int $priority): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $link = $objectManager->get(StockSourceLinkInterfaceFactory::class)->create();
        $link->setStockId($this->getStockId());
        $link->setSourceCode($sourceCode);
        $link->setPriority($priority);
        $objectManager->get(StockSourceLinksSaveInterface::class)->execute([$link]);
    }

    private function getStoredPriorities(): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();

        return $connection->fetchPairs(
            $connection->select()
                ->from($resource->getTableName('inventory_source_stock_link'), ['source_code', 'priority'])
                ->where('stock_id = ?', $this->getStockId())
        );
    }

    private function getStockId(): int
    {
        return (int) DataFixtureStorageManager::getStorage()->get('stock')->getStockId();
    }
}
