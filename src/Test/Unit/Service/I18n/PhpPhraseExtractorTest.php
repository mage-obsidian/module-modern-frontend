<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\I18n;

use MageObsidian\ModernFrontend\Service\I18n\PhpPhraseExtractor;
use PHPUnit\Framework\TestCase;

class PhpPhraseExtractorTest extends TestCase
{
    public function testExtractsLiteralGlobalAndFullyQualifiedTranslationCalls(): void
    {
        $code = <<<'PHP'
<?php
namespace Vendor\Sales\Controller\Order;

class Cancel
{
    public function execute(): void
    {
        // __('Commented call must be ignored')
        /* __('Block comment must be ignored') */
        $a = __('You canceled the order.');
        $b = \__('Cannot cancel order #%1.', $orderId);
        $c = __("Order \"#%1\" was\ncanceled.", $orderId);
        $d = __('First part ' . 'second part.');
        $e = __('You canceled the order.');
    }
}
PHP;

        $extractor = new PhpPhraseExtractor();

        $this->assertSame(
            [
                'You canceled the order.',
                'Cannot cancel order #%1.',
                "Order \"#%1\" was\ncanceled.",
                'First part second part.',
            ],
            $extractor->extractFromString($code)
        );
    }

    public function testIgnoresNonLiteralDynamicVariablesMethodsAndDeclarations(): void
    {
        $code = <<<'PHP'
<?php
class Sample
{
    public function __(string $label = 'Not a call'): string
    {
        return $label;
    }

    public function run(object $helper, string $dynamic): void
    {
        $helper->__('Method call ignored');
        self::__('Static call ignored');
        __($dynamic);
        __("Interpolated $dynamic ignored");
        __('Prefix ' . $dynamic);
        __('');
    }
}
PHP;

        $extractor = new PhpPhraseExtractor();

        $this->assertSame([], $extractor->extractFromString($code));
    }
}
