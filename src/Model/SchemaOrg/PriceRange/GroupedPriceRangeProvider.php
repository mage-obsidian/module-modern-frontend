<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRange;

use Throwable;

class GroupedPriceRangeProvider extends SimplePriceRangeProvider
{
    public function getPriceRange(object $product): ?array
    {
        $associatedPrices = $this->readAssociatedPrices($product);
        if ($associatedPrices !== []) {
            return [
                'lowPrice' => min($associatedPrices),
                'highPrice' => max($associatedPrices),
                'offerCount' => count($associatedPrices),
            ];
        }

        [$low, $high] = $this->readFromPriceInfo($product);
        if ($low === null) {
            return null;
        }

        return [
            'lowPrice' => $low,
            'highPrice' => $high ?? $low,
            'offerCount' => $this->countChildrenIds($product),
        ];
    }

    private function readAssociatedPrices(object $product): array
    {
        if (!method_exists($product, 'getTypeInstance')) {
            return [];
        }

        try {
            $typeInstance = $product->getTypeInstance();
            if (!is_object($typeInstance) || !method_exists($typeInstance, 'getAssociatedProducts')) {
                return [];
            }
            $associated = $typeInstance->getAssociatedProducts($product);
        } catch (Throwable) {
            return [];
        }

        return is_iterable($associated) ? $this->collectChildPrices($associated) : [];
    }
}
