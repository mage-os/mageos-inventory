<?php
/**
 * Copyright 2026 Mage-OS
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryLowQuantityNotification\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Inventory\Model\ResourceModel\Source;

/**
 * Give existing low quantity notification rows the source code spelling stored in the source table.
 */
class CanonicalizeNotificationSourceCodes implements DataPatchInterface
{
    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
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
                'source.source_code = notification.source_code',
                ['source_code']
            )
            ->where('BINARY source.source_code <> BINARY notification.source_code');
        $connection->query(
            $connection->updateFromSelect(
                $select,
                [
                    'notification' => $this->moduleDataSetup->getTable(
                        'inventory_low_stock_notification_configuration'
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
