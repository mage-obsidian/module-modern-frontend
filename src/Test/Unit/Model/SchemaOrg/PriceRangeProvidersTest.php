<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Model\SchemaOrg;

use DOMDocument;
use DOMXPath;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type\AbstractType;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Pricing\PriceInfo\Base as PriceInfoBase;
use MageObsidian\ModernFrontend\Model\SchemaOrg\Builder\ProductBuilder;
use MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRange\BundlePriceRangeProvider;
use MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRange\ConfigurablePriceRangeProvider;
use MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRange\GroupedPriceRangeProvider;
use MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRange\SimplePriceRangeProvider;
use MageObsidian\ModernFrontend\Model\SchemaOrg\PriceRangeProviderInterface;
use PHPUnit\Framework\TestCase;

class PriceRangeProvidersTest extends TestCase
{
    public function testDiXmlWiresAllOpenSourceProductTypesWithoutEnterpriseClasses(): void
    {
        $diPath = dirname(__DIR__, 4) . '/etc/di.xml';
        $dom = new DOMDocument();
        $this->assertTrue($dom->load($diPath));
        $xpath = new DOMXPath($dom);

        $nodes = $xpath->query(
            '//type[@name="MageObsidian\\ModernFrontend\\Model\\SchemaOrg\\Builder\\ProductBuilder"]'
            . '/arguments/argument[@name="priceRangeProviders"]/item'
        );
        $this->assertNotFalse($nodes);

        $providers = [];
        foreach ($nodes as $node) {
            $typeId = $node->attributes?->getNamedItem('name')?->nodeValue ?? '';
            $class = trim($node->textContent);
            $providers[$typeId] = $class;
            $this->assertTrue(class_exists($class));
            $this->assertTrue(is_subclass_of($class, PriceRangeProviderInterface::class));
            $this->assertStringNotContainsStringIgnoringCase('Enterprise', $class);
            $this->assertStringNotContainsStringIgnoringCase('GiftCard', $class);
        }

        $this->assertSame(
            [
                'simple' => SimplePriceRangeProvider::class,
                'virtual' => SimplePriceRangeProvider::class,
                'downloadable' => SimplePriceRangeProvider::class,
                'configurable' => ConfigurablePriceRangeProvider::class,
                'grouped' => GroupedPriceRangeProvider::class,
                'bundle' => BundlePriceRangeProvider::class,
            ],
            $providers
        );
    }

    public function testSimpleProviderReadsConvertedFallbackAndSkipsZeroPrice(): void
    {
        $currency = $this->createStub(PriceCurrencyInterface::class);
        $currency->method('convert')->willReturnCallback(static fn(float $v): float => $v * 2.0);

        $provider = new SimplePriceRangeProvider($currency);

        $paid = $this->createStub(Product::class);
        $paid->method('getFinalPrice')->willReturn(15.0);
        $this->assertSame(['lowPrice' => 30.0, 'highPrice' => 30.0], $provider->getPriceRange($paid));

        $zero = $this->createStub(Product::class);
        $zero->method('getFinalPrice')->willReturn(0.0);
        $this->assertNull($provider->getPriceRange($zero));
    }

    public function testConfigurableProviderDerivesRangeFromSalableUsedProducts(): void
    {
        $childA = $this->childWithFinalPrice(19.99, true);
        $childB = $this->childWithFinalPrice(29.99, true);
        $unsalable = $this->childWithFinalPrice(5.00, false);

        $typeInstance = new class ([$childA, $childB, $unsalable]) {
            public function __construct(private readonly array $variants)
            {
            }

            public function getUsedProducts(object $product): array
            {
                return $this->variants;
            }
        };

        $configurable = new class ($typeInstance) {
            public function __construct(private readonly object $type)
            {
            }

            public function getTypeInstance(): object
            {
                return $this->type;
            }
        };

        $range = (new ConfigurablePriceRangeProvider())->getPriceRange($configurable);

        $this->assertSame(['lowPrice' => 19.99, 'highPrice' => 29.99, 'offerCount' => 2], $range);
    }

    public function testGroupedProviderDerivesRangeFromAssociatedProducts(): void
    {
        $childA = $this->childWithFinalPrice(12.50, true);
        $childB = $this->childWithFinalPrice(45.00, true);
        $zeroChild = $this->childWithFinalPrice(0.0, true);

        $typeInstance = new class ([$childA, $childB, $zeroChild]) {
            public function __construct(private readonly array $associated)
            {
            }

            public function getAssociatedProducts(object $product): array
            {
                return $this->associated;
            }
        };

        $grouped = new class ($typeInstance) {
            public function __construct(private readonly object $type)
            {
            }

            public function getTypeInstance(): object
            {
                return $this->type;
            }
        };

        $range = (new GroupedPriceRangeProvider())->getPriceRange($grouped);

        $this->assertSame(['lowPrice' => 12.50, 'highPrice' => 45.00, 'offerCount' => 2], $range);
    }

    public function testBundleProviderReadsMinimalAndMaximalPricesAndOfferCount(): void
    {
        $minAmount = $this->createStub(AmountInterface::class);
        $minAmount->method('getValue')->willReturn(35.0);
        $maxAmount = $this->createStub(AmountInterface::class);
        $maxAmount->method('getValue')->willReturn(89.0);

        $finalPrice = $this->createStub(FinalPrice::class);
        $finalPrice->method('getMinimalPrice')->willReturn($minAmount);
        $finalPrice->method('getMaximalPrice')->willReturn($maxAmount);

        $priceInfo = $this->createStub(PriceInfoBase::class);
        $priceInfo->method('getPrice')->with(FinalPrice::PRICE_CODE)->willReturn($finalPrice);

        $typeInstance = $this->createStub(AbstractType::class);
        $typeInstance->method('getChildrenIds')->willReturn([0 => [101, 102], 1 => [103]]);

        $bundle = $this->createStub(Product::class);
        $bundle->method('getId')->willReturn(9);
        $bundle->method('getPriceInfo')->willReturn($priceInfo);
        $bundle->method('getTypeInstance')->willReturn($typeInstance);

        $builder = new ProductBuilder(['bundle' => new BundlePriceRangeProvider()]);
        $node = $builder->build([
            'name' => 'Starter Kit',
            'type_id' => 'bundle',
            'product' => $bundle,
            'priceCurrency' => 'USD',
        ]);

        $this->assertSame('AggregateOffer', $node['offers']['@type']);
        $this->assertSame('35.00', $node['offers']['lowPrice']);
        $this->assertSame('89.00', $node['offers']['highPrice']);
        $this->assertSame(3, $node['offers']['offerCount']);
    }

    private function childWithFinalPrice(float $price, bool $salable): object
    {
        return new class ($price, $salable) {
            public function __construct(
                private readonly float $price,
                private readonly bool $salable
            ) {
            }

            public function isSalable(): bool
            {
                return $this->salable;
            }

            public function getFinalPrice(): float
            {
                return $this->price;
            }
        };
    }
}
