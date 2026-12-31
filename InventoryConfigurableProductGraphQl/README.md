# InventoryConfigurableProductGraphQl module

The `InventoryConfigurableProductGraphQl` module makes the configurable product options returned by GraphQL
follow the salability of each variation in the stock assigned to the requested website.

This module is part of the new inventory infrastructure. The
[Inventory Management overview](https://developer.adobe.com/commerce/webapi/rest/inventory/index.html)
describes the MSI (Multi-Source Inventory) project in more detail.

## Installation details

This module is installed as part of Magento Open Source. It requires the `InventoryConfigurableProduct` and
`ConfigurableProductGraphQl` modules and has to be disabled or removed together with either of them.

## Extension points and service contracts

There are no extension points or service contracts for this module.
