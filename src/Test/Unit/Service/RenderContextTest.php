<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service;

use Magento\Framework\Mail\TemplateInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use MageObsidian\ModernFrontend\Plugin\Email\TrackEmailRenderContext;
use MageObsidian\ModernFrontend\Service\RenderContext;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class RenderContextTest extends TestCase
{
    public function testDefaultsToNonEmailAndSupportsNestedEmailScopes(): void
    {
        $context = new RenderContext();
        $this->assertInstanceOf(ResetAfterRequestInterface::class, $context);
        $this->assertFalse($context->isEmail());

        $observedOuter = false;
        $observedInner = false;
        $observedAfterInner = false;

        $result = $context->runInEmail(function () use (
            $context,
            &$observedOuter,
            &$observedInner,
            &$observedAfterInner
        ): string {
            $observedOuter = $context->isEmail();
            $inner = $context->runInEmail(function () use ($context, &$observedInner): string {
                $observedInner = $context->isEmail();
                return 'ok';
            });
            $observedAfterInner = $context->isEmail();
            return $inner;
        });

        $this->assertSame('ok', $result);
        $this->assertTrue($observedOuter);
        $this->assertTrue($observedInner);
        $this->assertTrue($observedAfterInner);
        $this->assertFalse($context->isEmail());
    }

    public function testUnwindsEmailScopeWhenCallbackThrows(): void
    {
        $context = new RenderContext();

        try {
            $context->runInEmail(static function (): never {
                throw new RuntimeException('mail failed');
            });
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException) {
        }

        $this->assertFalse($context->isEmail());
    }

    public function testPluginTracksEmailRenderingAcrossProcessTemplateAndGetProcessedTemplate(): void
    {
        $context = new RenderContext();
        $plugin = new TrackEmailRenderContext($context);
        $template = $this->createStub(TemplateInterface::class);

        $duringProcess = false;
        $out1 = $plugin->aroundProcessTemplate($template, function () use ($context, &$duringProcess): string {
            $duringProcess = $context->isEmail();
            return 'processed';
        });

        $duringGet = false;
        $receivedVars = [];
        $out2 = $plugin->aroundGetProcessedTemplate(
            new \stdClass(),
            function (array $vars) use ($context, &$duringGet, &$receivedVars): string {
                $duringGet = $context->isEmail();
                $receivedVars = $vars;
                return 'rendered';
            },
            ['order_id' => 99]
        );

        $this->assertSame('processed', $out1);
        $this->assertTrue($duringProcess);
        $this->assertSame('rendered', $out2);
        $this->assertTrue($duringGet);
        $this->assertSame(['order_id' => 99], $receivedVars);
        $this->assertFalse($context->isEmail());
    }

    public function testRecordsAndResetsLayoutHandlesAndEmailState(): void
    {
        $context = new RenderContext();
        $context->enterEmail();
        $context->recordHandles(['default', ' checkout_index_index ', '', 'default']);

        $this->assertTrue($context->isEmail());
        $this->assertSame(['default', 'checkout_index_index'], $context->getHandles());

        $context->_resetState();

        $this->assertFalse($context->isEmail());
        $this->assertSame([], $context->getHandles());
    }
}
