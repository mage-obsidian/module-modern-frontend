<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\ModuleList;

use DOMDocument;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Config\ValidationStateInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\ModuleList;
use Magento\Framework\Xml\Parser;
use Magento\Framework\Xml\ParserFactory;
use MageObsidian\ModernFrontend\Service\ModuleList\Loader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class LoaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $base = dirname(__DIR__, 6) . '/.claude-tmp';
        if (!is_dir($base)) {
            mkdir($base, 0o775, true);
        }
        $this->root = $base . '/module-loader-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o775, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->root) && is_dir($this->root)) {
            $this->removeTree($this->root);
        }
    }

    public function testParsesFeaturesCoversAdoptsAndCspHandlesWithRealXsdValidation(): void
    {
        $fullXml = <<<'XML'
<?xml version="1.0"?>
<config>
    <features>
        <compatibility>true</compatibility>
        <universal>true</universal>
    </features>
    <covers>
        <module name="Magento_GiftCard"/>
        <module name="Magento_GiftCardAccount"/>
    </covers>
    <adopts module="Magento_Customer"/>
    <adopts module="Magento_Sales"/>
    <csp>
        <handle name="checkout_index_index"/>
        <handle name="sales_order_view"/>
    </csp>
</config>
XML;

        $singleXml = <<<'XML'
<?xml version="1.0"?>
<config>
    <csp>
        <handle name="catalog_product_view"/>
    </csp>
    <covers>
        <module name="Magento_Catalog"/>
    </covers>
    <adopts module="Magento_Csp"/>
    <features>
        <compatibility>true</compatibility>
    </features>
</config>
XML;

        $minimalXml = <<<'XML'
<?xml version="1.0"?>
<config>
    <features>
        <compatibility>true</compatibility>
    </features>
</config>
XML;

        $fullDir = $this->createModule('MageObsidian_GiftCard', $fullXml);
        $singleDir = $this->createModule('MageObsidian_Catalog', $singleXml);
        $minimalDir = $this->createModule('MageObsidian_Core', $minimalXml);

        $result = $this->buildLoader([
            'MageObsidian_GiftCard' => $fullDir,
            'MageObsidian_Catalog' => $singleDir,
            'MageObsidian_Core' => $minimalDir,
        ])->load();

        $this->assertSame(['Magento_GiftCard', 'Magento_GiftCardAccount'], $result['MageObsidian_GiftCard']['covers']);
        $this->assertSame(['Magento_GiftCard', 'Magento_GiftCardAccount'], $result['MageObsidian_GiftCard']['data']['covers']);
        $this->assertSame(['Magento_Customer', 'Magento_Sales'], $result['MageObsidian_GiftCard']['adopts']);
        $this->assertSame(['Magento_Customer', 'Magento_Sales'], $result['MageObsidian_GiftCard']['data']['adopts']);
        $this->assertSame(['checkout_index_index', 'sales_order_view'], $result['MageObsidian_GiftCard']['csp']['handles']);
        $this->assertSame(['checkout_index_index', 'sales_order_view'], $result['MageObsidian_GiftCard']['data']['csp']['handles']);
        $this->assertSame('true', $result['MageObsidian_GiftCard']['data']['features']['universal']);

        $this->assertSame(['Magento_Catalog'], $result['MageObsidian_Catalog']['covers']);
        $this->assertSame(['Magento_Csp'], $result['MageObsidian_Catalog']['adopts']);
        $this->assertSame(['catalog_product_view'], $result['MageObsidian_Catalog']['csp']['handles']);

        $this->assertSame(['features' => ['compatibility' => 'true']], $result['MageObsidian_Core']['data']);
        $this->assertSame([], $result['MageObsidian_Core']['covers']);
        $this->assertSame([], $result['MageObsidian_Core']['adopts']);
        $this->assertSame(['handles' => []], $result['MageObsidian_Core']['csp']);
    }

    public static function invalidDescriptorsProvider(): array
    {
        return [
            'missing features' => ['<?xml version="1.0"?><config><covers><module name="Magento_Catalog"/></covers></config>'],
            'empty covers module name' => ['<?xml version="1.0"?><config><features><compatibility>true</compatibility></features><covers><module name=""/></covers></config>'],
            'empty adopts module' => ['<?xml version="1.0"?><config><features><compatibility>true</compatibility></features><adopts module=""/></config>'],
            'empty csp handle name' => ['<?xml version="1.0"?><config><features><compatibility>true</compatibility></features><csp><handle name=""/></csp></config>'],
            'unknown element' => ['<?xml version="1.0"?><config><features><compatibility>true</compatibility></features><unknown/></config>'],
            'empty covers container' => ['<?xml version="1.0"?><config><features><compatibility>true</compatibility></features><covers/></config>'],
        ];
    }

    #[DataProvider('invalidDescriptorsProvider')]
    public function testXsdRejectsInvalidDescriptorsAndLoaderSkipsThemWithWarning(string $invalidXml): void
    {
        $schemaPath = $this->schemaPath();
        $dom = new DOMDocument();
        $dom->loadXML($invalidXml);
        $previous = libxml_use_internal_errors(true);
        $isValid = $dom->schemaValidate($schemaPath);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->assertFalse($isValid);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $invalidDir = $this->createModule('Acme_Broken', $invalidXml);
        $validDir = $this->createModule(
            'Acme_Valid',
            '<?xml version="1.0"?><config><features><compatibility>true</compatibility></features></config>'
        );

        $loaded = $this->buildLoader([
            'Acme_Broken' => $invalidDir,
            'Acme_Valid' => $validDir,
        ], $logger)->load();

        $this->assertArrayNotHasKey('Acme_Broken', $loaded);
        $this->assertArrayHasKey('Acme_Valid', $loaded);
    }

    private function schemaPath(): string
    {
        return dirname(__DIR__, 4) . '/etc/xsd/mage_obsidian_compatibility.xsd';
    }

    private function createModule(string $name, string $xml): string
    {
        $dir = $this->root . '/' . $name;
        mkdir($dir . '/etc', 0o775, true);
        file_put_contents($dir . '/etc/mage_obsidian_compatibility.xml', $xml);

        return $dir;
    }

    private function buildLoader(array $modules, ?LoggerInterface $logger = null): Loader
    {
        $frameworkDir = dirname(__DIR__, 4);
        $registry = $this->createStub(ComponentRegistrarInterface::class);
        $registry->method('getPath')->willReturnCallback(
            static function (string $type, string $name) use ($modules, $frameworkDir): ?string {
                if ($type !== ComponentRegistrar::MODULE) {
                    return null;
                }
                if ($name === 'MageObsidian_ModernFrontend') {
                    return $frameworkDir;
                }

                return $modules[$name] ?? null;
            }
        );

        $moduleList = $this->createStub(ModuleList::class);
        $moduleList->method('getNames')->willReturn(array_keys($modules));

        $validationState = $this->createStub(ValidationStateInterface::class);
        $validationState->method('isValidationRequired')->willReturn(true);

        return new Loader(
            $registry,
            $moduleList,
            new File(),
            new Parser(),
            $validationState,
            $this->createStub(ParserFactory::class),
            $logger ?? $this->createStub(LoggerInterface::class)
        );
    }

    private function removeTree(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $directory . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($directory);
    }
}
