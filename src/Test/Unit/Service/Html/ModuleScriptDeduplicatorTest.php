<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Html;

use MageObsidian\ModernFrontend\Service\Html\ModuleScriptDeduplicator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ModuleScriptDeduplicatorTest extends TestCase
{
    private ModuleScriptDeduplicator $deduplicator;

    protected function setUp(): void
    {
        $this->deduplicator = new ModuleScriptDeduplicator();
    }

    public function testKeepsFirstOccurrenceAndRemovesDuplicates(): void
    {
        $html = '<script type="module" src="/a.js"></script><p>x</p>'
            . '<script type="module" src="/a.js"></script><p>y</p>'
            . '<script type="module" src="/a.js"></script>';

        $this->assertSame(
            '<script type="module" src="/a.js"></script><p>x</p><p>y</p>',
            $this->deduplicator->deduplicate($html)
        );
    }

    public function testDistinctSourcesAreAllKept(): void
    {
        $html = '<script type="module" src="/a.js"></script><script type="module" src="/b.js"></script>';

        $this->assertSame($html, $this->deduplicator->deduplicate($html));
    }

    public function testEntityEncodedAndPlainSourcesShareTheSameKey(): void
    {
        $encoded = '<script type="module" src="https&#x3A;&#x2F;&#x2F;cdn.test&#x2F;a.js"></script>';
        $plain = '<script type="module" src="https://cdn.test/a.js"></script>';

        $this->assertSame($encoded, $this->deduplicator->deduplicate($encoded . $plain));
        $this->assertSame($plain, $this->deduplicator->deduplicate($plain . $encoded));
    }

    public function testAmpersandEntityInQueryStringIsNormalized(): void
    {
        $first = '<script type="module" src="/a.js?v=1&amp;b=2"></script>';
        $second = '<script type="module" src="/a.js?v=1&b=2"></script>';

        $this->assertSame($first, $this->deduplicator->deduplicate($first . $second));
    }

    public function testFirstOccurrenceKeepsItsAttributesVerbatim(): void
    {
        $first = '<script nonce="abc" type="module" src="/a.js" integrity="sha384-x" crossorigin="anonymous" fetchpriority="high"></script>';
        $second = '<script type="module" src="/a.js" nonce="def"></script>';

        $this->assertSame($first, $this->deduplicator->deduplicate($first . $second));
    }

    public function testSingleQuotesUnquotedValuesAndUppercaseAreMatched(): void
    {
        $html = "<script type='module' src='/a.js'></script>"
            . '<SCRIPT TYPE="MODULE" SRC="/a.js"></SCRIPT>'
            . '<script type=module src=/a.js></script>';

        $this->assertSame("<script type='module' src='/a.js'></script>", $this->deduplicator->deduplicate($html));
    }

    public function testWhitespaceOnlyBodyCountsAsEmpty(): void
    {
        $html = '<script type="module" src="/a.js"></script><script type="module" src="/a.js">' . "\n  \n" . '</script>';

        $this->assertSame('<script type="module" src="/a.js"></script>', $this->deduplicator->deduplicate($html));
    }

    public function testAttributeOrderDoesNotMatter(): void
    {
        $html = '<script src="/a.js" type="module"></script><script type="module" defer src="/a.js"></script>';

        $this->assertSame('<script src="/a.js" type="module"></script>', $this->deduplicator->deduplicate($html));
    }

    public function testAttributeValueContainingGreaterThanSignDoesNotBreakMatching(): void
    {
        $html = '<script type="module" data-x="a>b" src="/a.js"></script><script type="module" src="/a.js"></script>';

        $this->assertSame(
            '<script type="module" data-x="a>b" src="/a.js"></script>',
            $this->deduplicator->deduplicate($html)
        );
    }

    #[DataProvider('untouchedProvider')]
    public function testNeverTouchesOtherScripts(string $html): void
    {
        $this->assertSame($html, $this->deduplicator->deduplicate($html));
    }

    public static function untouchedProvider(): array
    {
        $module = '<script type="module" src="/a.js"></script>';

        return [
            'inline module without src' => [
                '<script type="module">import "/a.js";</script><script type="module">import "/a.js";</script>',
            ],
            'empty module without src' => ['<script type="module"></script><script type="module"></script>'],
            'empty src' => ['<script type="module" src=""></script><script type="module" src=""></script>'],
            'classic external scripts' => ['<script src="/a.js"></script><script src="/a.js"></script>'],
            'explicit javascript type' => [
                '<script type="text/javascript" src="/a.js"></script><script type="text/javascript" src="/a.js"></script>',
            ],
            'ld+json' => [
                '<script type="application/ld+json">{"a":1}</script><script type="application/ld+json">{"a":1}</script>',
            ],
            'speculation rules' => [
                '<script type="speculationrules">{"prefetch":[]}</script><script type="speculationrules">{"prefetch":[]}</script>',
            ],
            'external module with non-empty body' => [
                '<script type="module" src="/a.js">window.x=1;</script><script type="module" src="/a.js">window.x=1;</script>',
            ],
            'module markup inside an inline script string' => [
                $module . '<script>var h = \'<script type="module" src="/a.js"></script>\';</script>',
            ],
            'module markup inside an html comment' => [
                '<!-- <script type="module" src="/a.js"></script> -->' . $module,
            ],
            'module markup inside a template' => [
                '<template><script type="module" src="/a.js"></script></template>' . $module,
            ],
            'type attribute only in another attribute value' => [
                '<script data-type="module" src="/a.js"></script><script data-type="module" src="/a.js"></script>',
            ],
            'lookalike tag' => ['<scripts type="module" src="/a.js"></scripts><scripts type="module" src="/a.js"></scripts>'],
        ];
    }

    public function testScriptInsideCommentDoesNotSwallowLiveFirstOccurrence(): void
    {
        $live = '<script type="module" src="/a.js"></script>';
        $html = '<!-- ' . $live . ' -->' . $live . $live;

        $this->assertSame('<!-- ' . $live . ' -->' . $live, $this->deduplicator->deduplicate($html));
    }

    public function testDuplicatesAroundInlineScriptsAreRemovedWithoutTouchingThem(): void
    {
        $module = '<script type="module" src="/a.js"></script>';
        $inline = '<script>console.log(1)</script>';

        $this->assertSame($module . $inline, $this->deduplicator->deduplicate($module . $inline . $module));
    }

    public function testHtmlWithoutScriptsIsReturnedAsIs(): void
    {
        $this->assertSame('<p>hello</p>', $this->deduplicator->deduplicate('<p>hello</p>'));
        $this->assertSame('', $this->deduplicator->deduplicate(''));
    }

    public function testRegexFailureReturnsOriginalHtml(): void
    {
        $previous = ini_set('pcre.backtrack_limit', '10');
        $previousJit = ini_set('pcre.jit', '0');
        $html = '<script type="module" src="/a.js"></script>' . str_repeat('<p>filler</p>', 50)
            . '<script type="module" src="/a.js"></script>';

        try {
            $this->assertSame($html, $this->deduplicator->deduplicate($html));
        } finally {
            ini_set('pcre.backtrack_limit', (string)$previous);
            ini_set('pcre.jit', (string)$previousJit);
        }
    }

    public function testCollapsesRealisticHeaderMarkup(): void
    {
        $bindings = '<script type="module" src="https://shop.test/static/section-bindings.js"></script>';
        $layers = '<script type="module" src="https://shop.test/static/header-layers.js"></script>';
        $html = '<header>' . $bindings . '<nav>' . $layers . '</nav>' . $bindings . $layers . $bindings . '</header>';

        $this->assertSame('<header>' . $bindings . '<nav>' . $layers . '</nav></header>', $this->deduplicator->deduplicate($html));
    }
}
