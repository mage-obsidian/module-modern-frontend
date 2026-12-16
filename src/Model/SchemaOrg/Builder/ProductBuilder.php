<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\SchemaOrg\Builder;

use MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRangeProviderInterface;
use UnexpectedValueException;

/**
 * Builds a `Product` schema.org node (with a nested `Offer`).
 *
 * Pure: the caller extracts the product data from Magento into a plain array.
 * Optional fields are omitted when empty; the `Offer` is only attached when a
 * price is present. `aggregateRating`/`review` are intentionally out of scope
 * (deferred) to avoid emitting rating data the storefront cannot back.
 */
class ProductBuilder
{
    use NodeValues;

    private const array GTIN_PROPERTY_BY_LENGTH = [
        8 => 'gtin8',
        12 => 'gtin12',
        13 => 'gtin13',
        14 => 'gtin14',
    ];

    public function __construct(
        private readonly array $priceRangeProviders = []
    ) {
    }

    public function hasPriceRangeProvider(string $typeId): bool
    {
        return $typeId !== '' && array_key_exists($typeId, $this->priceRangeProviders);
    }

    /**
     * @param array{
     *     name?: string|null,
     *     url?: string|null,
     *     '@id'?: string|null,
     *     sku?: string|null,
     *     description?: string|null,
     *     image?: string|list<string>|null,
     *     brand?: string|null,
     *     gtin?: string|null,
     *     mpn?: string|null,
     *     category?: string|null,
     *     price?: string|float|int|null,
     *     lowPrice?: string|float|int|null,
     *     highPrice?: string|float|int|null,
     *     offerCount?: int|null,
     *     priceCurrency?: string|null,
     *     priceValidUntil?: string|\DateTimeInterface|null,
     *     itemCondition?: string|null,
     *     availability?: string|null
     * } $data
     *
     * @return array<string,mixed>
     */
    public function build(array $data): array
    {
        $data = $this->applyPriceRangeProvider($data);

        $name = $this->plainText($data['name'] ?? null);
        if ($name === null) {
            return [];
        }

        $node = ['@type' => 'Product'];

        $id = $this->text($data['@id'] ?? null);
        if ($id !== null) {
            $node['@id'] = $id;
        }

        $node['name'] = $name;

        $images = $this->buildImages($data['image'] ?? null);
        if ($images !== []) {
            $node['image'] = $images;
        }

        $description = $this->plainText($data['description'] ?? null);
        if ($description !== null) {
            $node['description'] = $description;
        }

        $url = $this->text($data['url'] ?? null);
        if ($url !== null) {
            $node['url'] = $url;
        }

        $sku = $this->text($data['sku'] ?? null);
        if ($sku !== null) {
            $node['sku'] = $sku;
        }

        $mpn = $this->text($data['mpn'] ?? null);
        if ($mpn !== null) {
            $node['mpn'] = $mpn;
        }

        foreach ($this->buildGtin($data['gtin'] ?? null) as $property => $value) {
            $node[$property] = $value;
        }

        $brand = $this->plainText($data['brand'] ?? null);
        if ($brand !== null) {
            $node['brand'] = [
                '@type' => 'Brand',
                'name' => $brand,
            ];
        }

        $category = $this->plainText($data['category'] ?? null);
        if ($category !== null) {
            $node['category'] = $category;
        }

        $offer = $this->buildOffer($data);
        if ($offer !== []) {
            $node['offers'] = $offer;
        }

        return $node;
    }

    /**
     * @param array<string,mixed> $data
     *
     * @return array<string,mixed> The Offer node, or [] when there is no price.
     */
    private function buildOffer(array $data): array
    {
        if (
            (array_key_exists('priceVisible', $data) && !$data['priceVisible'])
            || (array_key_exists('canShowPrice', $data) && !$data['canShowPrice'])
        ) {
            return [];
        }

        $offer = $this->buildOfferHead($data);
        if ($offer === []) {
            return [];
        }

        $currency = $this->text($data['priceCurrency'] ?? null);
        if ($currency !== null) {
            $offer['priceCurrency'] = $currency;
        }

        $url = $this->text($data['url'] ?? null);
        if ($url !== null) {
            $offer['url'] = $url;
        }

        $availability = $this->enumUrl($data['availability'] ?? null);
        if ($availability !== null) {
            $offer['availability'] = $availability;
        }

        $itemCondition = $this->enumUrl($data['itemCondition'] ?? null);
        if ($itemCondition !== null) {
            $offer['itemCondition'] = $itemCondition;
        }

        $priceValidUntil = $this->isoDate($data['priceValidUntil'] ?? null);
        if ($priceValidUntil !== null) {
            $offer['priceValidUntil'] = $priceValidUntil;
        }

        return $offer;
    }

    private function buildOfferHead(array $data): array
    {
        $hasLowInput = array_key_exists('lowPrice', $data) && $data['lowPrice'] !== null && $data['lowPrice'] !== '';
        $hasHighInput = array_key_exists('highPrice', $data) && $data['highPrice'] !== null && $data['highPrice'] !== '';
        $low = $this->price($data['lowPrice'] ?? null);
        $high = $this->price($data['highPrice'] ?? null);

        if (($hasLowInput && $low === null) || ($hasHighInput && $high === null)) {
            if (!array_key_exists('price', $data) || $this->price($data['price']) === null) {
                return [];
            }
        }

        if ($low !== null && $high !== null && $high !== $low && (float)$high > (float)$low) {
            $offer = [
                '@type' => 'AggregateOffer',
                'lowPrice' => $low,
                'highPrice' => $high,
            ];
            $offerCount = (int)($data['offerCount'] ?? 0);
            if ($offerCount > 0) {
                $offer['offerCount'] = $offerCount;
            }

            return $offer;
        }

        $price = $this->price($data['price'] ?? null) ?? $low;
        if ($price === null) {
            return [];
        }

        return [
            '@type' => 'Offer',
            'price' => $price,
        ];
    }

    private function applyPriceRangeProvider(array $data): array
    {
        if (isset($data['lowPrice']) || isset($data['highPrice'])) {
            return $data;
        }

        $product = ($data['product'] ?? null);
        $typeId = $this->text($data['type_id'] ?? null);
        if ($typeId === null && is_object($product) && method_exists($product, 'getTypeId')) {
            $typeId = $this->text($product->getTypeId());
        }

        if ($typeId === null || !array_key_exists($typeId, $this->priceRangeProviders)) {
            return $data;
        }

        $provider = $this->priceRangeProviders[$typeId];
        if (!$provider instanceof PriceRangeProviderInterface) {
            throw new UnexpectedValueException(sprintf(
                'Schema.org price range provider for type "%s" must implement %s, %s given.',
                $typeId,
                PriceRangeProviderInterface::class,
                get_debug_type($provider)
            ));
        }

        $subject = is_object($product) ? $product : (object)$data;
        $range = $provider->getPriceRange($subject);
        if (!is_array($range)) {
            return $data;
        }

        $data['lowPrice'] = $range['lowPrice'] ?? null;
        $data['highPrice'] = $range['highPrice'] ?? null;
        if (array_key_exists('offerCount', $range) && ($data['offerCount'] ?? null) === null) {
            $data['offerCount'] = $range['offerCount'];
        }
        if (array_key_exists('priceVisible', $range) && $range['priceVisible'] === false) {
            $data['priceVisible'] = false;
        }
        if (($data['price'] ?? null) === null && ($range['lowPrice'] ?? null) !== null) {
            $data['price'] = $range['lowPrice'];
        }

        return $data;
    }

    private function buildGtin(mixed $gtin): array
    {
        $value = $this->text($gtin);
        if ($value === null) {
            return [];
        }

        $digits = preg_replace('/\D/', '', $value) ?? '';
        if ($digits === '') {
            return [];
        }

        $property = self::GTIN_PROPERTY_BY_LENGTH[strlen($digits)] ?? null;

        return $property !== null ? [$property => $digits, 'gtin' => $digits] : ['gtin' => $digits];
    }

    private function buildImages(mixed $image): array
    {
        $candidates = is_array($image) ? $image : [$image];

        $urls = [];
        foreach ($candidates as $candidate) {
            $url = $this->text($candidate);
            if ($url !== null) {
                $urls[$url] = true;
            }
        }

        return array_keys($urls);
    }

    /**
     * schema.org expects price as a plain decimal string (no thousands separator).
     */
    private function price(mixed $price): ?string
    {
        if ($price === null || $price === '' || !is_scalar($price) || is_bool($price)) {
            return null;
        }

        $raw = trim((string)$price);
        if ($raw === '' || !is_numeric($raw)) {
            return null;
        }

        $numeric = (float)$raw;
        if (!is_finite($numeric) || $numeric <= 0.0) {
            return null;
        }

        return number_format($numeric, 2, '.', '');
    }
}
