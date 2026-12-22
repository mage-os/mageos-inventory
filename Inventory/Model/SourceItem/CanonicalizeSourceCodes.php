<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\SourceItem;

use Magento\Inventory\Model\ResourceModel\GetCanonicalSourceCodes;
use Magento\InventoryApi\Api\Data\SourceItemInterface;

/**
 * Set the stored spelling of the source code on source items.
 */
class CanonicalizeSourceCodes
{
    /**
     * @param GetCanonicalSourceCodes $getCanonicalSourceCodes
     */
    public function __construct(
        private readonly GetCanonicalSourceCodes $getCanonicalSourceCodes
    ) {
    }

    /**
     * Replace source codes in place, so that callers and plugins see the stored spelling. Unmatched codes are kept.
     *
     * @param SourceItemInterface[] $sourceItems
     * @return void
     */
    public function execute(array $sourceItems): void
    {
        $sourceCodes = [];
        foreach ($sourceItems as $sourceItem) {
            $sourceCode = $sourceItem->getSourceCode();
            if ($sourceCode !== null) {
                $sourceCodes[] = $sourceCode;
            }
        }

        $canonicalSourceCodes = $this->getCanonicalSourceCodes->execute(array_values(array_unique($sourceCodes)));
        foreach ($sourceItems as $sourceItem) {
            $sourceCode = $sourceItem->getSourceCode();
            $canonicalSourceCode = $sourceCode === null ? null : ($canonicalSourceCodes[$sourceCode] ?? $sourceCode);
            if ($canonicalSourceCode !== $sourceCode) {
                $sourceItem->setSourceCode($canonicalSourceCode);
            }
        }
    }
}
