<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\LayoutInterface;
use MageObsidian\ModernFrontend\Observer\AddObsidianLayoutHandles;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

class AddObsidianLayoutHandlesTest extends TestCase
{
    protected function setUp(): void
    {
        if (!interface_exists(ObserverInterface::class)) {
            $this->markTestSkipped('Magento framework is not available in this runtime.');
        }
    }

    public function testAddsDefaultAndActionHandlesWhenObsidianIsActive(): void
    {
        $added = [];
        $update = $this->createMock(ProcessorInterface::class);
        $update->expects($this->exactly(2))
            ->method('addHandle')
            ->willReturnCallback(static function (string|array $handle) use (&$added, $update): ProcessorInterface {
                foreach ((array)$handle as $item) {
                    $added[] = $item;
                }
                return $update;
            });

        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);

        $observer = $this->buildEventObserver($layout, 'catalog_product_view');
        $subject = new AddObsidianLayoutHandles($this->detector(true));

        $subject->execute($observer);

        $this->assertSame(['mage_obsidian_default', 'mage_obsidian_catalog_product_view'], $added);
    }

    public function testAddsOnlyDefaultHandleWhenFullActionNameIsEmptyOrPlaceholder(): void
    {
        foreach (['', '  ', '__', null] as $actionName) {
            $added = [];
            $update = $this->createMock(ProcessorInterface::class);
            $update->expects($this->once())
                ->method('addHandle')
                ->willReturnCallback(static function (string|array $handle) use (&$added, $update): ProcessorInterface {
                    foreach ((array)$handle as $item) {
                        $added[] = $item;
                    }
                    return $update;
                });

            $layout = $this->createMock(LayoutInterface::class);
            $layout->method('getUpdate')->willReturn($update);

            $observer = $this->buildEventObserver($layout, $actionName);
            $subject = new AddObsidianLayoutHandles($this->detector(true));

            $subject->execute($observer);

            $this->assertSame(['mage_obsidian_default'], $added);
        }
    }

    public function testDoesNotAddAnyHandlesOnLuma(): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $layout->expects($this->never())->method('getUpdate');

        $observer = $this->buildEventObserver($layout, 'catalog_product_view');
        $subject = new AddObsidianLayoutHandles($this->detector(false));

        $subject->execute($observer);
    }

    public function testIgnoresEventWithoutLayoutInstance(): void
    {
        $observer = new Observer(['event' => new Event(['full_action_name' => 'cms_index_index'])]);
        $subject = new AddObsidianLayoutHandles($this->detector(true));

        $subject->execute($observer);

        $this->assertNull($observer->getEvent()->getData('layout'));
    }

    public function testFrontendEventsXmlRegistersObserverOnLayoutLoadBefore(): void
    {
        $path = dirname(__DIR__, 3) . '/etc/frontend/events.xml';
        $this->assertFileExists($path);

        $xml = new SimpleXMLElement((string)file_get_contents($path));
        $nodes = $xml->xpath('//event[@name="layout_load_before"]/observer[@name="mage_obsidian_add_layout_handles"]');

        $this->assertIsArray($nodes);
        $this->assertCount(1, $nodes);
        $this->assertSame(AddObsidianLayoutHandles::class, (string)$nodes[0]['instance']);
    }

    private function detector(bool $active): ObsidianThemeDetector
    {
        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($active);

        return $detector;
    }

    private function buildEventObserver(LayoutInterface $layout, ?string $fullActionName): Observer
    {
        $data = ['layout' => $layout, 'full_action_name' => $fullActionName];
        $event = new Event($data);

        return new Observer(array_merge(['event' => $event], $data));
    }
}
