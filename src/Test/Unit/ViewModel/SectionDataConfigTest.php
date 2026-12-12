<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use MageObsidian\ModernFrontend\ViewModel\SectionDataConfig;
use PHPUnit\Framework\TestCase;

class SectionDataConfigTest extends TestCase
{
    public function testConvertsAdminMinutesToSecondsAndCarriesExpirableSections(): void
    {
        $config = (new SectionDataConfig($this->scopeConfig(['section' => '60'])))->getConfig();

        $this->assertSame(3600, $config['lifetime']);
        $this->assertSame(['cart'], $config['expirable']);
    }

    public function testDisablesBackstopWhenLifetimeIsUnsetOrNonPositive(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn(null);

        $this->assertSame(0, (new SectionDataConfig($scopeConfig))->getConfig()['lifetime']);
    }

    public function testPublishesTheSessionCookieLifetimeInSeconds(): void
    {
        $config = (new SectionDataConfig($this->scopeConfig(['cookie' => '3600'])))->getConfig();

        $this->assertSame(3600, $config['sessionLifetime']);
    }

    public function testASessionCookieThatLastsUntilTheBrowserClosesHasNoLifetime(): void
    {
        $this->assertSame(
            0,
            (new SectionDataConfig($this->scopeConfig(['cookie' => '0'])))->getConfig()['sessionLifetime']
        );
        $this->assertSame(
            0,
            (new SectionDataConfig($this->scopeConfig(['cookie' => '-5'])))->getConfig()['sessionLifetime']
        );
    }

    public function testKeepsNoSectionToTheTabUnlessToldTo(): void
    {
        $this->assertSame([], (new SectionDataConfig($this->scopeConfig([])))->getConfig()['sessionOnly']);
    }

    public function testListsEachSectionKeptToTheTabOnce(): void
    {
        $config = (new SectionDataConfig(
            $this->scopeConfig([]),
            ['checkout' => 'obsidian-checkout', 'again' => 'obsidian-checkout', 'blank' => '', 'odd' => 7]
        ))->getConfig();

        $this->assertSame(['obsidian-checkout'], $config['sessionOnly']);
    }

    private function scopeConfig(array $values): ScopeConfigInterface
    {
        $paths = [
            'customer/online_customers/section_data_lifetime' => $values['section'] ?? null,
            'web/cookie/cookie_lifetime' => $values['cookie'] ?? null,
        ];
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static function (string $path, string $scope) use ($paths): mixed {
                return $scope === ScopeInterface::SCOPE_STORE ? ($paths[$path] ?? null) : null;
            }
        );

        return $scopeConfig;
    }
}
