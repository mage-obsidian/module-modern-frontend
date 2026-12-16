<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Csp;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Collector\FetchPolicyMerger;
use Magento\Csp\Model\CompositePolicyCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use MageObsidian\ModernFrontend\Plugin\Csp\AdmitDynamicCspPolicy;
use MageObsidian\ModernFrontend\Plugin\Csp\EnforceCspHashBudget;
use MageObsidian\ModernFrontend\Service\Csp\CspHashBudget;
use MageObsidian\ModernFrontend\Service\RenderContext;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CspHashBudgetTest extends TestCase
{
    public function testKeepsUnifiedCspHeaderStrictlyUnder8192BytesWithoutRelaxingCsp(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with($this->stringContains('CSP hash budget (<8192 B) exceeded'));

        $budget = new CspHashBudget($logger);
        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn(true);
        $admitPlugin = new AdmitDynamicCspPolicy($budget, $detector, new RenderContext());
        $enforcePlugin = new EnforceCspHashBudget($budget, $detector);
        $collector = new DynamicCollector(new FetchPolicyMerger());

        for ($i = 0; $i < 220; $i++) {
            $hash = base64_encode(hash('sha256', 'chunk-' . $i, true));
            $directive = ($i % 2 === 0) ? 'style-src' : 'script-src';
            $policy = new FetchPolicy($directive, false, [], [], false, false, false, [], [$hash => 'sha256']);
            $admitPlugin->aroundAdd($collector, $collector->add(...), $policy);
        }

        $this->assertTrue($budget->hasOverflowed());
        $this->assertGreaterThan(0, $budget->droppedHashes());
        $this->assertLessThan(CspHashBudget::MAX_BYTES, $budget->usedDynamicBytes());

        $staticPolicies = [
            new FetchPolicy('default-src', false, ['https://cdn.example.com'], [], true, false),
            new FetchPolicy('style-src', false, ['https://static.example.com'], [], true, false),
            new FetchPolicy('script-src', false, [], [], true, false),
            new FetchPolicy('object-src', true),
        ];

        $composite = new CompositePolicyCollector(
            [
                new class ($staticPolicies) implements \Magento\Csp\Api\PolicyCollectorInterface {
                    public function __construct(private readonly array $policies)
                    {
                    }

                    public function collect(array $defaultPolicies = []): array
                    {
                        return [...$defaultPolicies, ...$this->policies];
                    }
                },
                $collector,
            ],
            [new FetchPolicyMerger()]
        );

        $enforced = $enforcePlugin->afterCollect($composite, $composite->collect());
        $measuredBytes = $budget->measureHeaderBytes($enforced);

        $this->assertLessThan(CspHashBudget::MAX_BYTES, $measuredBytes);
        foreach ($enforced as $policy) {
            if ($policy instanceof FetchPolicy) {
                $this->assertFalse($policy->isInlineAllowed());
                $this->assertFalse($policy->areEventHandlersAllowed());
                $this->assertStringNotContainsString('unsafe-inline', $policy->getValue());
                $this->assertStringNotContainsString('unsafe-hashes', $policy->getValue());
            }
        }
    }

    public function testDeduplicatesIdenticalHashesWithoutConsumingExtraBudget(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('error');

        $budget = new CspHashBudget($logger, 200);
        $hash = base64_encode(hash('sha256', 'same-style', true));
        $policy = new FetchPolicy('style-src', false, [], [], false, false, false, [], [$hash => 'sha256']);

        $this->assertNotNull($budget->admit($policy));
        $bytesAfterFirst = $budget->usedDynamicBytes();

        for ($i = 0; $i < 20; $i++) {
            $this->assertNotNull($budget->admit($policy));
        }

        $this->assertSame($bytesAfterFirst, $budget->usedDynamicBytes());
        $this->assertFalse($budget->hasOverflowed());
    }

    public function testPreservesHostSourcesWhenHashesOnSamePolicyOverflow(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $budget = new CspHashBudget($logger, 80);
        $hash = base64_encode(hash('sha256', 'too-large', true));
        $policy = new FetchPolicy(
            'style-src',
            false,
            ['https://fonts.example.com'],
            [],
            false,
            false,
            false,
            [],
            [$hash => 'sha256']
        );

        $admitted = $budget->admit($policy);

        $this->assertInstanceOf(FetchPolicy::class, $admitted);
        $this->assertSame(['https://fonts.example.com'], $admitted->getHostSources());
        $this->assertSame([], $admitted->getHashes());
    }

    public function testSkipsDynamicCollectionWhileEmailRenderContextIsActive(): void
    {
        $budget = new CspHashBudget($this->createStub(LoggerInterface::class));
        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn(true);
        $context = new RenderContext();
        $context->enterEmail();

        $plugin = new AdmitDynamicCspPolicy($budget, $detector, $context);
        $collector = new DynamicCollector(new FetchPolicyMerger());
        $hash = base64_encode(hash('sha256', 'email-style', true));
        $policy = new FetchPolicy('style-src', false, [], [], false, false, false, [], [$hash => 'sha256']);

        $plugin->aroundAdd($collector, $collector->add(...), $policy);

        $this->assertSame([], $collector->collect());
        $this->assertSame(0, $budget->usedDynamicBytes());
    }

    public function testDynamicAndCompositeCollectorPluginsAreIsolated(): void
    {
        $this->assertFalse(method_exists(AdmitDynamicCspPolicy::class, 'afterCollect'));
        $this->assertFalse(method_exists(EnforceCspHashBudget::class, 'aroundAdd'));

        $globalDi = (string)file_get_contents(__DIR__ . '/../../../../etc/di.xml');
        $frontendDi = (string)file_get_contents(__DIR__ . '/../../../../etc/frontend/di.xml');

        $this->assertStringContainsString(AdmitDynamicCspPolicy::class, $globalDi);
        $this->assertStringNotContainsString(EnforceCspHashBudget::class, $globalDi);
        $this->assertStringContainsString(EnforceCspHashBudget::class, $frontendDi);
        $this->assertStringNotContainsString(AdmitDynamicCspPolicy::class, $frontendDi);
    }
}
