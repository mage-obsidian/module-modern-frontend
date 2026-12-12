<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Etc;

use PHPUnit\Framework\TestCase;

final class HmrAclTest extends TestCase
{
    private const string SYSTEM_FILE = __DIR__ . '/../../../etc/adminhtml/system.xml';
    private const string ACL_FILE = __DIR__ . '/../../../etc/acl.xml';
    private const string HMR_PATH = 'mage_obsidian/hmr/enabled';
    private const string HMR_RESOURCE = 'MageObsidian_ModernFrontend::hmr';

    public function testTheHmrFieldLivesOnlyInASectionGuardedByItsOwnResource(): void
    {
        $sections = $this->sectionsDeclaring(self::HMR_PATH);

        self::assertCount(1, $sections);
        self::assertSame(self::HMR_RESOURCE, trim((string)$sections[0]->resource));
    }

    public function testTheModuleConfigurationSectionNoLongerCarriesTheHmrField(): void
    {
        $system = simplexml_load_file(self::SYSTEM_FILE);
        $fields = $system->xpath(sprintf(
            'system/section[resource="MageObsidian_ModernFrontend::config"]//field[config_path="%s"]',
            self::HMR_PATH
        ));

        self::assertSame([], $fields);
    }

    public function testTheHmrResourceIsDeclaredUnderTheStoresConfiguration(): void
    {
        $acl = simplexml_load_file(self::ACL_FILE);
        $resources = $acl->xpath(sprintf(
            '//resource[@id="Magento_Config::config"]/resource[@id="%s"]',
            self::HMR_RESOURCE
        ));

        self::assertCount(1, $resources);
    }

    private function sectionsDeclaring(string $configPath): array
    {
        $system = simplexml_load_file(self::SYSTEM_FILE);

        return $system->xpath(sprintf('system/section[.//field[config_path="%s"]]', $configPath));
    }
}
