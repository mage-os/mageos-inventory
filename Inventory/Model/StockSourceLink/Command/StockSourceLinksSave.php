<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\StockSourceLink\Command;

use Exception;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Validation\ValidationException;
use Magento\Inventory\Model\ResourceModel\StockSourceLink\SaveMultiple;
use Magento\Inventory\Model\SourceItem\CanonicalizeSourceCodes;
use Magento\Inventory\Model\StockSourceLink\Validator\StockSourceLinksValidator;
use Magento\InventoryApi\Api\Data\StockSourceLinkInterface;
use Magento\InventoryApi\Api\StockSourceLinksSaveInterface;
use Psr\Log\LoggerInterface;

/**
 * @inheritdoc
 */
class StockSourceLinksSave implements StockSourceLinksSaveInterface
{
    /**
     * @var SaveMultiple
     */
    private $saveMultiple;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var StockSourceLinksValidator
     */
    private $stockSourceLinksValidator;

    /**
     * @var CanonicalizeSourceCodes
     */
    private readonly CanonicalizeSourceCodes $canonicalizeSourceCodes;

    /**
     * @param StockSourceLinksValidator $stockSourceLinksValidator
     * @param SaveMultiple $saveMultiple
     * @param LoggerInterface $logger
     * @param CanonicalizeSourceCodes|null $canonicalizeSourceCodes
     */
    public function __construct(
        StockSourceLinksValidator $stockSourceLinksValidator,
        SaveMultiple $saveMultiple,
        LoggerInterface $logger,
        ?CanonicalizeSourceCodes $canonicalizeSourceCodes = null
    ) {
        $this->saveMultiple = $saveMultiple;
        $this->logger = $logger;
        $this->stockSourceLinksValidator = $stockSourceLinksValidator;
        $this->canonicalizeSourceCodes = $canonicalizeSourceCodes
            ?? ObjectManager::getInstance()->get(CanonicalizeSourceCodes::class);
    }

    /**
     * Saves multiple stock source links after validating input, logging errors, and handling exceptions if any occur.
     *
     * @param StockSourceLinkInterface[] $links
     * @throws CouldNotSaveException
     * @throws InputException
     * @throws ValidationException
     */
    public function execute(array $links): void
    {
        if (empty($links)) {
            throw new InputException(__('Input data is empty'));
        }

        $this->validate($links);

        try {
            $this->canonicalizeSourceCodes->execute($links);
            // Validators such as the default source check compare exact codes, so they need the stored spelling too.
            $this->validate($links);
            $this->saveMultiple->execute($links);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            $this->logger->error($e->getMessage());
            throw new CouldNotSaveException(__('Could not save StockSourceLinks'), $e);
        }
    }

    /**
     * Validate the links and report every error.
     *
     * @param StockSourceLinkInterface[] $links
     * @return void
     * @throws ValidationException
     */
    private function validate(array $links): void
    {
        $validationResult = $this->stockSourceLinksValidator->validate($links);
        if (!$validationResult->isValid()) {
            throw new ValidationException(__('Validation Failed'), null, 0, $validationResult);
        }
    }
}
