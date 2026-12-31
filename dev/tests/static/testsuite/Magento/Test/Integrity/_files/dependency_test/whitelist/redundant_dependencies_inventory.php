<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

// DependencyTest does not read etc/graphql/di.xml, the only place where these modules are used.
return [
    'Magento\InventoryConfigurableProductGraphQl' => [
        'Magento\ConfigurableProduct' => 'Magento\ConfigurableProduct',
        'Magento\ConfigurableProductGraphQl' => 'Magento\ConfigurableProductGraphQl',
        'Magento\InventoryConfigurableProduct' => 'Magento\InventoryConfigurableProduct',
    ],
    'Magento\InventoryGraphQl' => [
        'Magento\InventoryIndexer' => 'Magento\InventoryIndexer',
        'Magento\InventoryReservations' => 'Magento\InventoryReservations',
        'Magento\InventoryReservationsApi' => 'Magento\InventoryReservationsApi',
        'Magento\InventorySales' => 'Magento\InventorySales',
    ],
];
