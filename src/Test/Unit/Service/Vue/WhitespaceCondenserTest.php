<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Vue;

use MageObsidian\ModernFrontend\Service\Vue\WhitespaceCondenser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WhitespaceCondenserTest extends TestCase
{
    public static function markup(): array
    {
        return [
            'indentation between block elements' => [
                "\n    <form>\n        <p>\$49.00</p>\n        <span>28</span>\n    </form>\n",
                '<form><p>$49.00</p><span>28</span></form>',
            ],
            'spaces next to a comment' => [
                '<span>a</span><!---->        </div>',
                '<span>a</span><!----></div>',
            ],
            'text inside an element' => [
                "<p>two   spaces</p>\n<p>and\na newline</p>",
                "<p>two   spaces</p><p>and\na newline</p>",
            ],
            'space between inline elements on one line' => [
                '<p><strong>Free</strong> <em>shipping</em></p>',
                '<p><strong>Free</strong> <em>shipping</em></p>',
            ],
            'tabs between inline elements on one line' => [
                "<a href=\"#\">Home</a>\t\t<a href=\"#\">Shop</a>",
                '<a href="#">Home</a> <a href="#">Shop</a>',
            ],
            'space after a void element' => [
                '<img src="a.png"> <span>caption</span>',
                '<img src="a.png"> <span>caption</span>',
            ],
            'preformatted block' => [
                "<div>\n  <pre>  line one\n    <b>two</b>   <i>three</i>\n</pre>\n</div>",
                "<div><pre>  line one\n    <b>two</b>   <i>three</i>\n</pre></div>",
            ],
            'textarea content' => [
                "<textarea>\n  <p>keep</p>\n</textarea>",
                "<textarea>\n  <p>keep</p>\n</textarea>",
            ],
            'whitespace only' => ["\n   \n", ''],
            'leading and trailing whitespace inside a parent' => [
                '<button> <span>Go</span> </button>',
                '<button><span>Go</span></button>',
            ],
        ];
    }

    #[DataProvider('markup')]
    public function testCondensesLikeVueCondenseMode(string $html, string $expected): void
    {
        $this->assertSame($expected, WhitespaceCondenser::condense($html));
    }
}
