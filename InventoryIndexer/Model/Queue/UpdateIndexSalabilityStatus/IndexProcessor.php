<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Model\Queue\UpdateIndexSalabilityStatus;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\StateException;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryIndexer\Indexer\InventoryIndexer;
use Magento\InventoryIndexer\Model\ProductSalabilityChangeProcessorInterface;
use Magento\InventoryIndexer\Model\Queue\GetSalabilityDataForUpdate;
use Magento\InventoryIndexer\Model\Queue\ReservationData;
use Magento\InventoryIndexer\Model\ResourceModel\UpdateIsSalable;
use Magento\InventoryIndexer\Model\ResourceModel\UpdateLegacyStockStatus;
use Magento\InventoryMultiDimensionalIndexerApi\Model\Alias;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexAlias;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexNameBuilder;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexStructureInterface;
use Magento\InventorySalesApi\Model\GetStockItemsDataInterface;

/**
 * Update 'is salable' index data processor.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class IndexProcessor
{
    /**
     * @var string
     */
    private string $connectionName = ResourceConnection::DEFAULT_CONNECTION;

    /**
     * @var GetStockItemsDataInterface
     */
    private readonly GetStockItemsDataInterface $getStockItemsData;

    /**
     * @var ProductSalabilityChangeProcessorInterface
     */
    private readonly ProductSalabilityChangeProcessorInterface $productSalabilityChangeProcessor;

    /**
     * @param IndexNameBuilder $indexNameBuilder
     * @param IndexStructureInterface $indexStructure
     * @param UpdateIsSalable $updateIsSalable
     * @param GetSalabilityDataForUpdate $getSalabilityDataForUpdate
     * @param DefaultStockProviderInterface $defaultStockProvider
     * @param UpdateLegacyStockStatus $updateLegacyStockStatus
     * @param GetStockItemsDataInterface|null $getStockItemsData
     * @param ProductSalabilityChangeProcessorInterface|null $productSalabilityChangeProcessor
     */
    public function __construct(
        private readonly IndexNameBuilder $indexNameBuilder,
        private readonly IndexStructureInterface $indexStructure,
        private readonly UpdateIsSalable $updateIsSalable,
        private readonly GetSalabilityDataForUpdate $getSalabilityDataForUpdate,
        private readonly DefaultStockProviderInterface $defaultStockProvider,
        private readonly UpdateLegacyStockStatus $updateLegacyStockStatus,
        ?GetStockItemsDataInterface $getStockItemsData = null,
        ?ProductSalabilityChangeProcessorInterface $productSalabilityChangeProcessor = null,
    ) {
        $this->getStockItemsData = $getStockItemsData
            ?? ObjectManager::getInstance()->get(GetStockItemsDataInterface::class);
        $this->productSalabilityChangeProcessor = $productSalabilityChangeProcessor
            ?? ObjectManager::getInstance()->get(ProductSalabilityChangeProcessorInterface::class);
    }

    /**
     * Process index for given reservation data and stock.
     *
     * @param ReservationData $reservationData
     * @return array<string, bool>
     * @throws StateException
     */
    public function execute(ReservationData $reservationData): array
    {
        $dataForUpdate = $this->getSalabilityDataForUpdate->execute($reservationData);

        $stockId = $reservationData->getStock();
        $changedSkus = $this->getSkusWithChangedSalability($dataForUpdate, $stockId);
        if ($this->defaultStockProvider->getId() !== $stockId) {
            $mainIndexName = $this->indexNameBuilder->setIndexId(InventoryIndexer::INDEXER_ID)
                ->addDimension('stock_', (string) $stockId)
                ->setAlias(IndexAlias::MAIN->value)
                ->build();
            if (!$this->indexStructure->isExist($mainIndexName, $this->connectionName)) {
                $this->indexStructure->create($mainIndexName, $this->connectionName);
            }
            $this->updateIsSalable->execute($mainIndexName, $dataForUpdate, $this->connectionName);
        } else {
            $this->updateLegacyStockStatus->execute($dataForUpdate);
        }
        $this->processSalabilityChange($changedSkus);

        return $dataForUpdate;
    }

    /**
     * Get the products whose indexed salability is about to change
     *
     * The data for the update also contains products that keep their status.
     *
     * @param array $dataForUpdate
     * @param int $stockId
     * @return string[]
     */
    private function getSkusWithChangedSalability(array $dataForUpdate, int $stockId): array
    {
        if (!$dataForUpdate) {
            return [];
        }
        $skus = array_map('strval', array_keys($dataForUpdate));
        $stockItems = $this->getStockItemsData->execute($skus, $stockId);

        return array_values(array_filter(
            $skus,
            fn (string $sku): bool => $dataForUpdate[$sku]
                !== (bool) ($stockItems[$sku][GetStockItemsDataInterface::IS_SALABLE] ?? false)
        ));
    }

    /**
     * Update the prices, the search index and the cached pages of the products
     *
     * @param string[] $skus
     * @return void
     */
    private function processSalabilityChange(array $skus): void
    {
        if (!$skus) {
            return;
        }
        try {
            $this->productSalabilityChangeProcessor->execute($skus);
        } catch (NoSuchEntityException $e) {
            if (count($skus) > 1) {
                // One of the products was deleted in the meantime, the others still need the update
                foreach ($skus as $sku) {
                    $this->processSalabilityChange([$sku]);
                }
            }
        }
    }
}
