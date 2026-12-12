<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\I18n;

use MageObsidian\ModernFrontend\Service\I18n\CsvDictionary;
use PHPUnit\Framework\TestCase;

class CsvDictionaryTest extends TestCase
{
    private CsvDictionary $csv;

    protected function setUp(): void
    {
        $this->csv = new CsvDictionary();
    }

    public function testParseReadsPhraseTranslationPairs(): void
    {
        $contents = "\"Add to cart\",\"Añadir al carrito\"\n\"Cancel\",\"Cancelar\"\n";

        $this->assertSame(
            ['Add to cart' => 'Añadir al carrito', 'Cancel' => 'Cancelar'],
            $this->csv->parse($contents)
        );
    }

    public function testParseMapsPhraseToItselfWhenTranslationMissing(): void
    {
        $this->assertSame(['Lonely' => 'Lonely'], $this->csv->parse('"Lonely"'));
    }

    public function testParseSkipsBlankLines(): void
    {
        $this->assertSame(['A' => 'B'], $this->csv->parse("\n\"A\",\"B\"\n\n"));
    }

    public function testMergePreservesExistingTranslationsAndAddsNewAsIdentity(): void
    {
        $existing = ['Cancel' => 'Cancelar'];

        $this->assertSame(
            ['Cancel' => 'Cancelar', 'Save' => 'Save'],
            $this->csv->merge($existing, ['Cancel', 'Save'])
        );
    }

    public function testRenderSortsByPhraseAndQuotes(): void
    {
        $rendered = $this->csv->render(['Zeta' => 'Zeta', 'Alpha' => 'Alpha']);

        $this->assertSame("\"Alpha\",\"Alpha\"\n\"Zeta\",\"Zeta\"\n", $rendered);
    }

    public function testRenderRoundTripsThroughParse(): void
    {
        $dictionary = ['Add %1' => 'Añadir %1', 'Close' => 'Cerrar'];

        $this->assertSame($dictionary, $this->csv->parse($this->csv->render($dictionary)));
    }

    public function testParseKeepsAQuotedPhraseThatSpansSeveralLinesWhole(): void
    {
        $phrase = "Between two pages of this store, the browser keeps the previous page on\n"
            . "                        screen until the next one has its main content.";
        $contents = '"Appearance","Appearance"' . "\n"
            . '"' . $phrase . '","' . $phrase . '"' . "\n"
            . '"Browse","Browse"' . "\n";

        $this->assertSame(
            ['Appearance' => 'Appearance', $phrase => $phrase, 'Browse' => 'Browse'],
            $this->csv->parse($contents)
        );
    }

    public function testParseReadsWindowsLineEndingsAndEscapedQuotes(): void
    {
        $contents = "\"Say \"\"hi\"\"\",\"Di \"\"hola\"\"\"\r\n\"Path C:\\\",\"Ruta C:\\\"\r\n";

        $this->assertSame(
            ['Say "hi"' => 'Di "hola"', 'Path C:\\' => 'Ruta C:\\'],
            $this->csv->parse($contents)
        );
    }

    public function testRenderOrdersPhrasesByTheirBytes(): void
    {
        $rendered = $this->csv->render([
            'checkout' => 'checkout',
            'Checkout request failed (%1)' => 'Checkout request failed (%1)',
            '9' => '9',
            'Checkout' => 'Checkout',
            '10' => '10',
        ]);

        $this->assertSame(
            ['10', '9', 'Checkout', 'Checkout request failed (%1)', 'checkout'],
            array_map('strval', array_keys($this->csv->parse($rendered)))
        );
    }

    public function testAPublishedDictionaryWithAMultilinePhraseRendersBackUnchanged(): void
    {
        $published = '"Appearance","Apariencia"' . "\n"
            . '"Between two pages of this store, the browser keeps the previous page on' . "\n"
            . '                        screen until the next one has its main content, instead of showing it half' . "\n"
            . '                        built. A first visit still paints progressively.","Entre dos páginas' . "\n"
            . '                        de la tienda."' . "\n"
            . '"Checkout","Finalizar compra"' . "\n"
            . '"Checkout request failed (%1)","La solicitud falló (%1)"' . "\n";

        $this->assertSame($published, $this->csv->render($this->csv->parse($published)));
    }

    public function testCountNewIgnoresKnownAndDuplicatePhrases(): void
    {
        $existing = ['Known' => 'Known'];

        $this->assertSame(1, $this->csv->countNew($existing, ['Known', 'Fresh', 'Fresh']));
    }
}
