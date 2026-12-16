<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRange;

use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Catalog\Pricing\Price\FinalPriceInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRangeProviderInterface;
use Throwable;

class SimplePriceRangeProvider implements PriceRangeProviderInterface
{
    public function __construct(
        private readonly ?PriceCurrencyInterface $priceCurrency = null
    ) {
    }

    public function getPriceRange(object $product): ?array
    {
        [$low, $high] = $this->readFromPriceInfo($product);
        if ($low !== null) {
            return [
                'lowPrice' => $low,
                'highPrice' => $high ?? $low,
            ];
        }

        $fallback = $this->readFallbackPrice($product);
        if ($fallback === null) {
            return null;
        }

        return [
            'lowPrice' => $fallback,
            'highPrice' => $fallback,
        ];
    }

    protected function readFromPriceInfo(object $product): array
    {
        if (!method_exists($product, 'getPriceInfo')) {
            return [null, null];
        }

        try {
            $priceInfo = $product->getPriceInfo();
            if (!is_object($priceInfo) || !method_exists($priceInfo, 'getPrice')) {
                return [null, null];
            }
            $finalPrice = $priceInfo->getPrice(FinalPrice::PRICE_CODE);
            if ($finalPrice instanceof FinalPriceInterface) {
                $low = $this->positiveFloat($finalPrice->getMinimalPrice()->getValue());
                $high = $this->positiveFloat($finalPrice->getMaximalPrice()->getValue());
                if ($low !== null || $high !== null) {
                    return [$low ?? $high, $high ?? $low];
                }
            }
            if (is_object($finalPrice) && method_exists($finalPrice, 'getAmount')) {
                $amount = $finalPrice->getAmount();
                if (is_object($amount) && method_exists($amount, 'getValue')) {
                    $val = $this->positiveFloat($amount->getValue());
                    if ($val !== null) {
                        return [$val, $val];
                    }
                }
            }
            if (is_object($finalPrice) && method_exists($finalPrice, 'getValue')) {
                $val = $this->positiveFloat($finalPrice->getValue());
                if ($val !== null) {
                    return [$val, $val];
                }
            }
        } catch (Throwable) {
            return [null, null];
        }

        return [null, null];
    }

    protected function readFallbackPrice(object $product): ?float
    {
        $price = method_exists($product, 'getFinalPrice') ? $product->getFinalPrice() : null;
        if ($price === null && method_exists($product, 'getPrice')) {
            $price = $product->getPrice();
        }
        if ($price === null || !is_scalar($price) || !is_numeric((string)$price)) {
            return null;
        }

        $converted = $this->priceCurrency !== null
            ? (float)$this->priceCurrency->convert((float)$price)
            : (float)$price;

        return $this->positiveFloat($converted);
    }

    protected function positiveFloat(mixed $value): ?float
    {
        if ($value === null || $value === false || (!is_int($value) && !is_float($value) && !is_numeric($value))) {
            return null;
        }

        $float = (float)$value;

        return is_finite($float) && $float > 0.0 ? $float : null;
    }

    protected function countChildrenIds(object $product): ?int
    {
        if (!method_exists($product, 'getTypeInstance') || !method_exists($product, 'getId')) {
            return null;
        }

        try {
            $typeInstance = $product->getTypeInstance();
            if (!is_object($typeInstance) || !method_exists($typeInstance, 'getChildrenIds')) {
                return null;
            }
            $childrenIds = $typeInstance->getChildrenIds((int)$product->getId());
        } catch (Throwable) {
            return null;
        }

        if (!is_array($childrenIds)) {
            return null;
        }

        $ids = [];
        foreach ($childrenIds as $group) {
            foreach (is_array($group) ? $group : [$group] as $id) {
                $ids[(int)$id] = true;
            }
        }

        return $ids === [] ? null : count($ids);
    }

    protected function collectChildPrices(iterable $children): array
    {
        $prices = [];
        foreach ($children as $child) {
            if (!is_object($child)) {
                continue;
            }
            if (method_exists($child, 'isSalable') && !$child->isSalable()) {
                continue;
            }
            [$low] = $this->readFromPriceInfo($child);
            $price = $low ?? $this->readFallbackPrice($child);
            if ($price !== null) {
                $prices[] = $price;
            }
        }

        return $prices;
    }
}
