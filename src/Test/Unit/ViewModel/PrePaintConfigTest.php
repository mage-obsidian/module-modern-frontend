<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\ViewModel;

use MageObsidian\ModernFrontend\ViewModel\PrePaintConfig;
use MageObsidian\ModernFrontend\ViewModel\SectionDataConfig;
use MageObsidian\ModernFrontend\ViewModel\ViteResolver;
use PHPUnit\Framework\TestCase;

class PrePaintConfigTest extends TestCase
{
    public function testHandsThePaintScriptWhatItNeedsToTellTheSessionThatCachedTheSections(): void
    {
        $sections = $this->createStub(SectionDataConfig::class);
        $sections->method('getConfig')->willReturn([
            'lifetime' => 3600,
            'expirable' => ['cart'],
            'sessionLifetime' => 7200,
            'sessionOnly' => ['obsidian-checkout'],
        ]);

        $config = (new PrePaintConfig($sections, $this->createStub(ViteResolver::class)))->getConfig();

        $this->assertSame('mage-cache-sessid', $config['sessionCookie']);
        $this->assertSame('mage-cache-storage-session', $config['sessionKey']);
        $this->assertSame('mage-cache-storage-expires', $config['expiresKey']);
        $this->assertSame(7200, $config['sessionLifetime']);
        $this->assertSame(3600, $config['lifetime']);
    }
}
