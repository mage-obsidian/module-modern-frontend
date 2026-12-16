<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Model\SchemaOrg;

use MageObsidian\ModernFrontend\Model\SchemaOrg\HtmlTextExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HtmlTextExtractorTest extends TestCase
{
    public static function htmlSamples(): array
    {
        return [
            'raw less than comparison' => [
                '5 < 10 and 10 > 5',
                '5 < 10 and 10 > 5',
            ],
            'less than inside html paragraphs' => [
                '<p>Dimensions: 5 < 10 cm &amp; weight <2kg</p>',
                'Dimensions: 5 < 10 cm & weight <2kg',
            ],
            'encoded entities and encoded markup' => [
                "Warm hoodie. &bull; Machine wash. &lt;b&gt;Bold&lt;/b&gt;\n&amp; 5 &lt; 10.",
                'Warm hoodie. • Machine wash. Bold & 5 < 10.',
            ],
            'strips script and style bodies while spacing blocks' => [
                '<p>First sentence.</p><script>alert("x")</script><style>.x{display:none}</style><p>Second <strong>sentence</strong>.</p>',
                'First sentence. Second sentence.',
            ],
            'tolerates unclosed markup alongside raw less than' => [
                '<div><b>Heavy duty and 5 < 10 ratio',
                'Heavy duty and 5 < 10 ratio',
            ],
            'empty or whitespace only' => [
                '   <p>  </p>  ',
                '',
            ],
        ];
    }

    #[DataProvider('htmlSamples')]
    public function testExtractsPlainTextPreservingRawLessThan(string $input, string $expected): void
    {
        $this->assertSame($expected, HtmlTextExtractor::extract($input));
    }
}
