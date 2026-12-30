<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Inventory\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;

/**
 * Map database rows to requested SKUs using the SKU column's comparison rules.
 */
class FetchRowsByRequestedSku
{
    private const MATCHES_COLUMN = 'requested_sku_matches';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Fetch rows keyed by each matching requested SKU.
     *
     * The select factory accepts string[] SKUs and returns a Select with the SKU aliased as sku.
     *
     * @param string[]|int[] $skus
     * @param string $skuColumn
     * @param callable $createSelect
     * @return array<string|int, array>
     */
    public function execute(array $skus, string $skuColumn, callable $createSelect): array
    {
        $skus = array_map('strval', $skus);
        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll($createSelect($skus));
        if (!$rows) {
            return [];
        }

        [$result, $candidates] = $this->matchRows($skus, $rows);
        if ($candidates) {
            $result = array_replace(
                $result,
                $this->resolveCandidates($candidates, $skuColumn, $createSelect, $connection)
            );
        }

        $orderedRows = [];
        foreach ($skus as $sku) {
            if (isset($result[$sku])) {
                $orderedRows[$sku] = $result[$sku];
            }
        }
        return $orderedRows;
    }

    /**
     * Match exact spellings before ASCII case matches and collect unresolved candidates.
     *
     * @param string[] $skus
     * @param array $rows
     * @return array
     */
    private function matchRows(array $skus, array $rows): array
    {
        $exactRows = [];
        $asciiRows = [];
        $allRowsPlain = true;
        foreach ($rows as $row) {
            $sku = (string) $row['sku'];
            $exactRows[$sku] = $row;
            $asciiRows[strtolower($sku)] = $row;
            $allRowsPlain = $allRowsPlain && $this->isPlain($sku);
        }

        $result = [];
        $candidates = [];
        foreach ($skus as $sku) {
            $row = $exactRows[$sku] ?? $asciiRows[strtolower($sku)] ?? null;
            if ($row !== null) {
                $result[$sku] = $row;
            } elseif (!$allRowsPlain || !$this->isPlain($sku)) {
                $candidates[] = $sku;
            }
        }
        return [$result, $candidates];
    }

    /**
     * Resolve candidate spellings with one query using the SKU column's comparison rules.
     *
     * @param string[] $candidates
     * @param string $skuColumn
     * @param callable $createSelect
     * @param AdapterInterface $connection
     * @return array<string|int, array>
     */
    private function resolveCandidates(
        array $candidates,
        string $skuColumn,
        callable $createSelect,
        AdapterInterface $connection
    ): array {
        $comparisons = [];
        foreach ($candidates as $index => $sku) {
            $comparisons[] = sprintf('IF(%s = %s, %d, NULL)', $skuColumn, $connection->quote($sku), $index);
        }
        $select = $createSelect($candidates);
        $select->columns([self::MATCHES_COLUMN => $connection->getConcatSql($comparisons, ',')]);
        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $matches = (string) $row[self::MATCHES_COLUMN];
            unset($row[self::MATCHES_COLUMN]);
            if ($matches === '') {
                continue;
            }
            foreach (explode(',', $matches) as $index) {
                $result[$candidates[(int) $index]] = $row;
            }
        }
        return $result;
    }

    /**
     * Whether ASCII lowercase comparison is sufficient for a SKU.
     *
     * @param string $sku
     * @return bool
     */
    private function isPlain(string $sku): bool
    {
        return preg_match('/^[\x20-\x7E]*$/D', $sku) === 1 && !str_ends_with($sku, ' ');
    }
}
