<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Plugin\CustomerData;

use Magento\Customer\CustomerData\Section\Identifier;
use Magento\Customer\CustomerData\SectionPool;
use Magento\Customer\CustomerData\SectionPoolInterface;
use Magento\Customer\CustomerData\SectionSourceInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Design\Theme\FlyweightFactory;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Plugin\CustomerData\FilterObsidianSections;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use SimpleXMLElement;

class FilterObsidianSectionsTest extends TestCase
{
    protected function setUp(): void
    {
        if (!interface_exists(SectionPoolInterface::class)) {
            $this->markTestSkipped('Magento_Customer is not available in this runtime.');
        }
    }

    public function testAllowsAllSectionsIncludingObsidianSectionsWhenObsidianIsActive(): void
    {
        $checkoutCalls = 0;
        $pool = $this->buildRealSectionPool($checkoutCalls);
        $plugin = new FilterObsidianSections($this->detectorStub(true), ['obsidian-checkout' => true]);

        $all = $this->invokePlugin($plugin, $pool, null);
        $explicit = $this->invokePlugin($plugin, $pool, ['cart', 'obsidian-checkout']);

        $this->assertArrayHasKey('cart', $all);
        $this->assertArrayHasKey('obsidian-checkout', $all);
        $this->assertSame(['step' => 'shipping', 'data_id' => 1000], $all['obsidian-checkout']);
        $this->assertArrayHasKey('obsidian-checkout', $explicit);
        $this->assertSame(2, $checkoutCalls);
    }

    public function testFiltersExplicitSectionNamesOnLumaWithoutInstantiatingObsidianProvider(): void
    {
        $checkoutCalls = 0;
        $pool = $this->buildRealSectionPool($checkoutCalls);
        $plugin = new FilterObsidianSections($this->detectorStub(false), ['obsidian-checkout']);

        $result = $this->invokePlugin($plugin, $pool, ['cart', 'obsidian-checkout']);

        $this->assertArrayHasKey('cart', $result);
        $this->assertArrayNotHasKey('obsidian-checkout', $result);
        $this->assertSame(0, $checkoutCalls);
    }

    public function testReturnsEmptyArrayWithoutFallingBackToAllSectionsWhenOnlyObsidianSectionIsRequestedOnLuma(): void
    {
        $checkoutCalls = 0;
        $pool = $this->buildRealSectionPool($checkoutCalls);
        $plugin = new FilterObsidianSections($this->detectorStub(false), ['obsidian-checkout' => 'obsidian-checkout']);

        $result = $this->invokePlugin($plugin, $pool, ['obsidian-checkout']);

        $this->assertSame([], $result);
        $this->assertSame(0, $checkoutCalls);
    }

    public function testFiltersWildcardNullAndEmptyRequestsOnLumaWithoutInstantiatingObsidianProvider(): void
    {
        $checkoutCalls = 0;
        $pool = $this->buildRealSectionPool($checkoutCalls);
        $plugin = new FilterObsidianSections(
            $this->detectorStub(false),
            ['obsidian-checkout' => true, 'cart' => false]
        );

        $fromNull = $this->invokePlugin($plugin, $pool, null);
        $fromEmpty = $this->invokePlugin($plugin, $pool, []);
        $names = $plugin->afterGetSectionNames($pool, $pool->getSectionNames());

        $this->assertSame(['customer', 'cart'], array_keys($fromNull));
        $this->assertSame(['customer', 'cart'], array_keys($fromEmpty));
        $this->assertSame(['customer', 'cart'], $names);
        $this->assertSame(0, $checkoutCalls);
    }

    public function testPassesThroughUntouchedWhenObsidianOnlySectionsListIsEmpty(): void
    {
        $checkoutCalls = 0;
        $pool = $this->buildRealSectionPool($checkoutCalls);
        $plugin = new FilterObsidianSections($this->detectorStub(false), []);

        $result = $this->invokePlugin($plugin, $pool, null);

        $this->assertArrayHasKey('obsidian-checkout', $result);
        $this->assertSame(1, $checkoutCalls);
    }

    public function testLongRunningMultiThemeSequenceObsidianToLumaOnSameInstancesNeverInstantiatesProviderOnLuma(): void
    {
        $activeThemeCode = 'MageObsidian/default';
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getCode')->willReturnCallback(static function () use (&$activeThemeCode): string {
            return $activeThemeCode;
        });

        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);

        $configManager = $this->createStub(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->willReturnMap([
            ['MageObsidian/default', true],
            ['Magento/luma', false],
        ]);

        $state = $this->createStub(State::class);
        $state->method('getAreaCode')->willReturn(Area::AREA_FRONTEND);

        $detector = new ObsidianThemeDetector(
            $design,
            $configManager,
            $this->createStub(LoggerInterface::class),
            $state,
            $this->createStub(FlyweightFactory::class),
            $this->createStub(ScopeConfigInterface::class)
        );

        $checkoutInstantiations = 0;
        $pool = $this->buildRealSectionPool($checkoutInstantiations);
        $plugin = new FilterObsidianSections($detector, ['obsidian-checkout' => true]);

        $obsidianAll = $this->invokePlugin($plugin, $pool, null);
        $this->assertArrayHasKey('obsidian-checkout', $obsidianAll);
        $this->assertArrayHasKey('cart', $obsidianAll);
        $this->assertSame(1, $checkoutInstantiations);

        $checkoutInstantiations = 0;
        $activeThemeCode = 'Magento/luma';
        $detector->_resetState();

        $lumaAll = $this->invokePlugin($plugin, $pool, null);
        $lumaMixed = $this->invokePlugin($plugin, $pool, ['cart', 'obsidian-checkout']);
        $lumaOnlyObsidian = $this->invokePlugin($plugin, $pool, ['obsidian-checkout']);

        $this->assertArrayNotHasKey('obsidian-checkout', $lumaAll);
        $this->assertArrayHasKey('cart', $lumaAll);
        $this->assertArrayNotHasKey('obsidian-checkout', $lumaMixed);
        $this->assertArrayHasKey('cart', $lumaMixed);
        $this->assertSame([], $lumaOnlyObsidian);
        $this->assertSame(0, $checkoutInstantiations);
    }

    public function testFrontendDiXmlRegistersPluginAndDefaultObsidianOnlySectionsArgument(): void
    {
        $path = dirname(__DIR__, 4) . '/etc/frontend/di.xml';
        $this->assertFileExists($path);

        $xml = new SimpleXMLElement((string)file_get_contents($path));
        $plugins = $xml->xpath(
            '//type[@name="Magento\Customer\CustomerData\SectionPoolInterface"]/plugin[@name="mageObsidian_filterObsidianSections"]'
        );
        $arguments = $xml->xpath(
            '//type[@name="MageObsidian\ModernFrontend\Plugin\CustomerData\FilterObsidianSections"]/arguments/argument[@name="obsidianOnlySections"]'
        );

        $this->assertIsArray($plugins);
        $this->assertCount(1, $plugins);
        $this->assertSame(FilterObsidianSections::class, (string)$plugins[0]['type']);
        $this->assertIsArray($arguments);
        $this->assertCount(1, $arguments);
    }

    private function invokePlugin(
        FilterObsidianSections $plugin,
        SectionPool $pool,
        ?array $sectionNames,
        bool $forceNewTimestamp = false
    ): array {
        return $plugin->aroundGetSectionsData(
            $pool,
            static fn (?array $names = null, $force = false): array => $pool->getSectionsData($names, $force),
            $sectionNames,
            $forceNewTimestamp
        );
    }

    private function buildRealSectionPool(int &$checkoutProviderCalls): SectionPool
    {
        $customerSource = new class implements SectionSourceInterface {
            public function getSectionData(): array
            {
                return ['fullname' => 'Ada Lovelace'];
            }
        };

        $cartSource = new class implements SectionSourceInterface {
            public function getSectionData(): array
            {
                return ['summary_count' => 2];
            }
        };

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            static function (string $type) use ($customerSource, $cartSource, &$checkoutProviderCalls): SectionSourceInterface {
                if ($type === 'Vendor\\Checkout\\CustomerData\\CheckoutSection') {
                    $checkoutProviderCalls++;
                    return new class implements SectionSourceInterface {
                        public function getSectionData(): array
                        {
                            return ['step' => 'shipping'];
                        }
                    };
                }

                return $type === 'Magento\\Checkout\\CustomerData\\Cart' ? $cartSource : $customerSource;
            }
        );

        $identifier = $this->createStub(Identifier::class);
        $identifier->method('markSections')->willReturnCallback(
            static function (array $sectionsData): array {
                foreach ($sectionsData as $name => $data) {
                    $sectionsData[$name]['data_id'] = 1000;
                }
                return $sectionsData;
            }
        );

        return new SectionPool($objectManager, $identifier, [
            'customer' => 'Magento\\Customer\\CustomerData\\Customer',
            'cart' => 'Magento\\Checkout\\CustomerData\\Cart',
            'obsidian-checkout' => 'Vendor\\Checkout\\CustomerData\\CheckoutSection',
        ]);
    }

    private function detectorStub(bool $active): ObsidianThemeDetector
    {
        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($active);

        return $detector;
    }
}
