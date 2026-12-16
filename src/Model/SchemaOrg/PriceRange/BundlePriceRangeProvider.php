<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRange;

class BundlePriceRangeProvider extends SimplePriceRangeProvider
{
    public function getPriceRange(object $product): ?array
    {
        [$low, $high] = $this->readFromPriceInfo($product);
        if ($low === null) {
            $fallback = $this->readFallbackPrice($product);
            if ($fallback === null) {
                return null;
            }
            $low = $fallback;
            $high = $fallback;
        }

        return [
            'lowPrice' => $low,
            'highPrice' => $high ?? $low,
            'offerCount' => $this->countChildrenIds($product),
        ];
    }
}
