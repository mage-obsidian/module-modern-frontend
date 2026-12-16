<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Etc;

use DOMDocument;
use DOMElement;
use PHPUnit\Framework\TestCase;

class WebRestrictionsTest extends TestCase
{
    public function testDeclaresValidWebsiteRestrictionExemptionForCmsDeltaStylesheet(): void
    {
        $path = dirname(__DIR__, 3) . '/etc/webrestrictions.xml';
        $this->assertFileExists($path);

        $dom = new DOMDocument();
        $this->assertTrue($dom->load($path));
        $root = $dom->documentElement;
        $this->assertInstanceOf(DOMElement::class, $root);
        $this->assertSame('config', $root->tagName);

        $seen = [];
        foreach ($root->getElementsByTagName('action') as $action) {
            $actionPath = $action->getAttribute('path');
            $type = $action->getAttribute('type');

            $this->assertMatchesRegularExpression('/^[a-zA-Z_]+$/', $actionPath);
            $this->assertContains($type, ['generic', 'register']);
            $this->assertArrayNotHasKey($actionPath, $seen);
            $seen[$actionPath] = $type;
        }

        $this->assertSame('generic', $seen['mage_obsidian_cms_css'] ?? null);
    }
}
