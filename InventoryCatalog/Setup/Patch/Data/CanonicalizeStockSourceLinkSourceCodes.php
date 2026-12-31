<?php
/**
 * Copyright 2026 Mage-OS
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Inventory\Model\ResourceModel\Source;
use Magento\Inventory\Model\ResourceModel\StockSourceLink;
use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;

/**
 * Give existing stock source links the source code spelling stored in the source table.
 *
 * Links of the default source are left as they are. A custom stock can only have one if it was saved in another
 * spelling, such as "Default". With the stored spelling, neither the Admin nor the API could remove it anymore, and
 * the stock could not be saved in the Admin.
 */
class CanonicalizeStockSourceLinkSourceCodes implements DataPatchInterface
{
    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param DefaultSourceProviderInterface $defaultSourceProvider
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly DefaultSourceProviderInterface $defaultSourceProvider
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $connection = $this->moduleDataSetup->getConnection();
        $select = $connection->select()
            ->join(
                ['source' => $this->moduleDataSetup->getTable(Source::TABLE_NAME_SOURCE)],
                'source.source_code = stock_source_link.source_code',
                ['source_code']
            )
            ->where('BINARY source.source_code <> BINARY stock_source_link.source_code')
            ->where('source.source_code <> ?', $this->defaultSourceProvider->getCode());
        $connection->query(
            $connection->updateFromSelect(
                $select,
                [
                    'stock_source_link' => $this->moduleDataSetup->getTable(
                        StockSourceLink::TABLE_NAME_STOCK_SOURCE_LINK
                    ),
                ]
            )
        );

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}
