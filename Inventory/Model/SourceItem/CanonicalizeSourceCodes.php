<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\SourceItem;

use Magento\Inventory\Model\ResourceModel\GetCanonicalSourceCodes;

/**
 * Set the stored spelling of the source code on source items, stock source links and similar entities.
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
     * @param object[] $items Entities with getSourceCode() and setSourceCode()
     * @return void
     */
    public function execute(array $items): void
    {
        $sourceCodes = [];
        foreach ($items as $item) {
            $sourceCode = $item->getSourceCode();
            if ($sourceCode !== null) {
                $sourceCodes[] = $sourceCode;
            }
        }

        $canonicalSourceCodes = $this->getCanonicalSourceCodes->execute(array_values(array_unique($sourceCodes)));
        foreach ($items as $item) {
            $sourceCode = $item->getSourceCode();
            $canonicalSourceCode = $sourceCode === null ? null : ($canonicalSourceCodes[$sourceCode] ?? $sourceCode);
            if ($canonicalSourceCode !== $sourceCode) {
                $item->setSourceCode($canonicalSourceCode);
            }
        }
    }
}
