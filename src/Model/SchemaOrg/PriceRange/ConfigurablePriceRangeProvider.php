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

class ConfigurablePriceRangeProvider extends SimplePriceRangeProvider
{
    public function getPriceRange(object $product): ?array
    {
        $childPrices = $this->readVariantPrices($product);
        if ($childPrices !== []) {
            return [
                'lowPrice' => min($childPrices),
                'highPrice' => max($childPrices),
                'offerCount' => count($childPrices),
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

    private function readVariantPrices(object $product): array
    {
        if (!method_exists($product, 'getTypeInstance')) {
            return [];
        }

        try {
            $typeInstance = $product->getTypeInstance();
            if (!is_object($typeInstance) || !method_exists($typeInstance, 'getUsedProducts')) {
                return [];
            }
            $variants = $typeInstance->getUsedProducts($product);
        } catch (Throwable) {
            return [];
        }

        return is_iterable($variants) ? $this->collectChildPrices($variants) : [];
    }
}
