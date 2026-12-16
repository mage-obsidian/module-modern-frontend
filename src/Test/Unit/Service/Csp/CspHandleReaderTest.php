<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Csp;

use Magento\Framework\Xml\Parser;
use MageObsidian\ModernFrontend\Api\ModuleListInterface;
use MageObsidian\ModernFrontend\Service\Csp\CspHandleReader;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class CspHandleReaderTest extends TestCase
{
    public function testReadsSingleAndMultipleCspHandleDeclarationsFromCompatibilityXml(): void
    {
        $parser = new Parser();
        $singleXml = '<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" '
            . 'xsi:noNamespaceSchemaLocation="urn:test">'
            . '<features><compatibility>true</compatibility></features>'
            . '<csp><handle name="checkout_index_index"/></csp>'
            . '</config>';
        $multiXml = '<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" '
            . 'xsi:noNamespaceSchemaLocation="urn:test">'
            . '<features><compatibility>true</compatibility></features>'
            . '<csp>'
            . '<handle name="checkout_index_index"/>'
            . '<handle name="paypal_express_review"/>'
            . '<handle name="invalid-handle-with-dash"/>'
            . '</csp>'
            . '</config>';
        $plainXml = '<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" '
            . 'xsi:noNamespaceSchemaLocation="urn:test">'
            . '<features><compatibility>true</compatibility></features>'
            . '</config>';

        $modules = [
            'Vendor_One' => ['data' => $parser->loadXML($singleXml)->xmlToArray()['config']['_value']],
            'Vendor_Two' => ['data' => $parser->loadXML($multiXml)->xmlToArray()['config']['_value']],
            'Vendor_Plain' => ['data' => $parser->loadXML($plainXml)->xmlToArray()['config']['_value']],
        ];

        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getAllEnabled')->willReturn($modules);

        $reader = new CspHandleReader($moduleList, $this->createStub(LoggerInterface::class));

        $this->assertSame(['checkout_index_index', 'paypal_express_review'], $reader->getHandles());
    }

    public function testFailsClosedAndLogsWarningWhenModuleListThrows(): void
    {
        $moduleList = $this->createStub(ModuleListInterface::class);
        $moduleList->method('getAllEnabled')->willThrowException(new RuntimeException('unreadable'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $reader = new CspHandleReader($moduleList, $logger);

        $this->assertSame([], $reader->getHandles());
    }
}
