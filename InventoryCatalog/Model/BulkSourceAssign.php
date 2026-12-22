<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Model;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Validation\ValidationException;
use Magento\Inventory\Model\ResourceModel\GetCanonicalSourceCodes;
use Magento\InventoryCatalogApi\Api\BulkSourceAssignInterface;
use Magento\InventoryCatalogApi\Model\BulkSourceAssignValidatorInterface;
use Magento\InventoryCatalog\Model\ResourceModel\BulkSourceAssign as BulkSourceAssignResource;
use Magento\InventoryIndexer\Indexer\SourceItem\SourceItemIndexer;

/**
 * @inheritdoc
 */
class BulkSourceAssign implements BulkSourceAssignInterface
{
    /**
     * @var BulkSourceAssignValidatorInterface
     */
    private $assignValidator;

    /**
     * @var BulkSourceAssignResource
     */
    private $bulkSourceAssign;

    /**
     * @var SourceItemIndexer
     */
    private $sourceItemIndexer;

    /**
     * @var GetCanonicalSourceCodes
     */
    private readonly GetCanonicalSourceCodes $getCanonicalSourceCodes;

    /**
     * MassProductSourceAssign constructor.
     * @param BulkSourceAssignValidatorInterface $assignValidator
     * @param BulkSourceAssignResource $bulkSourceAssign
     * @param SourceItemIndexer $sourceItemIndexer
     * @param GetCanonicalSourceCodes|null $getCanonicalSourceCodes
     * @SuppressWarnings(PHPMD.LongVariable)
     */
    public function __construct(
        BulkSourceAssignValidatorInterface $assignValidator,
        BulkSourceAssignResource $bulkSourceAssign,
        SourceItemIndexer $sourceItemIndexer,
        ?GetCanonicalSourceCodes $getCanonicalSourceCodes = null
    ) {
        $this->assignValidator = $assignValidator;
        $this->bulkSourceAssign = $bulkSourceAssign;
        $this->sourceItemIndexer = $sourceItemIndexer;
        $this->getCanonicalSourceCodes = $getCanonicalSourceCodes
            ?? ObjectManager::getInstance()->get(GetCanonicalSourceCodes::class);
    }

    /**
     * @inheritdoc
     */
    public function execute(array $skus, array $sourceCodes): int
    {
        $sourceCodes = array_values(array_unique($this->getCanonicalSourceCodes->execute($sourceCodes)));

        $validationResult = $this->assignValidator->validate($skus, $sourceCodes);
        if (!$validationResult->isValid()) {
            throw new ValidationException(__('Validation Failed'), null, 0, $validationResult);
        }

        $res = $this->bulkSourceAssign->execute($skus, $sourceCodes);
        $this->sourceItemIndexer->executeList($sourceCodes);

        return $res;
    }
}
