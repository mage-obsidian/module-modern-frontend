<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Plugin\View\Result;

use MageObsidian\ModernFrontend\Plugin\View\Result\DeduplicateModuleScriptsPlugin;
use MageObsidian\ModernFrontend\Service\Html\ModuleScriptDeduplicator;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use Magento\Framework\App\Response\Http;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Result\Layout;
use PHPUnit\Framework\TestCase;

class DeduplicateModuleScriptsPluginTest extends TestCase
{
    private const MODULE = '<script type="module" src="/a.js"></script>';

    private ?Layout $layoutResult = null;

    public function testObsidianThemeDeduplicatesResponseBody(): void
    {
        $response = $this->responseWithBody(self::MODULE . '<p>x</p>' . self::MODULE);
        $response->expects($this->once())->method('setContent')->with(self::MODULE . '<p>x</p>');

        $this->assertSame($this->layoutResult(), $this->render($this->buildPlugin(true), $response));
    }

    public function testNonObsidianThemeLeavesResponseUntouched(): void
    {
        $response = $this->responseWithBody(self::MODULE . self::MODULE);
        $response->expects($this->never())->method('getContent');
        $response->expects($this->never())->method('setContent');

        $this->render($this->buildPlugin(false), $response);
    }

    public function testBodyWithoutScriptsIsNotRewritten(): void
    {
        $deduplicator = $this->createMock(ModuleScriptDeduplicator::class);
        $deduplicator->expects($this->never())->method('deduplicate');
        $response = $this->responseWithBody('<p>no scripts</p>');
        $response->expects($this->never())->method('setContent');

        $this->render($this->buildPlugin(true, $deduplicator), $response);
    }

    public function testEmptyBodyIsNotRewritten(): void
    {
        $response = $this->responseWithBody('');
        $response->expects($this->never())->method('setContent');

        $this->render($this->buildPlugin(true), $response);
    }

    public function testNonStringBodyIsNotRewritten(): void
    {
        $response = $this->responseWithBody(null);
        $response->expects($this->never())->method('setContent');

        $this->render($this->buildPlugin(true), $response);
    }

    public function testJsonBodyIsNotRewritten(): void
    {
        $response = $this->responseWithBody('{"html":"<p>x</p>"}');
        $response->expects($this->never())->method('setContent');

        $this->render($this->buildPlugin(true), $response);
    }

    public function testUnchangedBodyIsNotWrittenBack(): void
    {
        $response = $this->responseWithBody(self::MODULE . '<script>var a=1;</script>');
        $response->expects($this->never())->method('setContent');

        $this->render($this->buildPlugin(true), $response);
    }

    public function testNonHttpResponseIsIgnored(): void
    {
        $detector = $this->createMock(ObsidianThemeDetector::class);
        $detector->expects($this->never())->method('isActive');
        $plugin = new DeduplicateModuleScriptsPlugin($detector, new ModuleScriptDeduplicator());

        $result = $this->layoutResult();
        $returned = $plugin->afterRenderResult(
            $this->createMock(Layout::class),
            $result,
            $this->createMock(ResponseInterface::class)
        );

        $this->assertSame($result, $returned);
    }

    public function testInlineAndStructuredDataScriptsSurviveUntouched(): void
    {
        $body = '<script type="application/ld+json">{"a":1}</script>'
            . '<script type="speculationrules">{"prefetch":[]}</script>'
            . '<script>var x = 1;</script>';
        $response = $this->responseWithBody($body . self::MODULE . self::MODULE);
        $response->expects($this->once())->method('setContent')->with($body . self::MODULE);

        $this->render($this->buildPlugin(true), $response);
    }

    private function layoutResult(): Layout
    {
        return $this->layoutResult ??= $this->createMock(Layout::class);
    }

    private function render(DeduplicateModuleScriptsPlugin $plugin, Http $response): Layout
    {
        return $plugin->afterRenderResult($this->createMock(Layout::class), $this->layoutResult(), $response);
    }

    private function buildPlugin(bool $active, ?ModuleScriptDeduplicator $deduplicator = null): DeduplicateModuleScriptsPlugin
    {
        $detector = $this->createMock(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($active);

        return new DeduplicateModuleScriptsPlugin($detector, $deduplicator ?? new ModuleScriptDeduplicator());
    }

    private function responseWithBody(mixed $body): Http
    {
        $response = $this->createMock(Http::class);
        $response->method('getContent')->willReturn($body);

        return $response;
    }
}
