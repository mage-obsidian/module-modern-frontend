<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\I18n;

use MageObsidian\ModernFrontend\Service\I18n\LocaleFallbackResolver;
use PHPUnit\Framework\TestCase;

class LocaleFallbackResolverTest extends TestCase
{
    public function testResolvesRegionalChainAndStopsOnCycles(): void
    {
        $resolver = new LocaleFallbackResolver([
            'es_CL' => 'es_419',
            'es_419' => 'es_ES',
            'fr_CA' => 'fr_FR',
            'loop_A' => 'loop_B',
            'loop_B' => 'loop_A',
        ]);

        $this->assertSame(['es_CL', 'es_419', 'es_ES'], $resolver->resolveChain('es_CL'));
        $this->assertSame(['es_419', 'es_ES'], $resolver->resolveFallbacks('es_CL'));
        $this->assertSame(['es_ES'], $resolver->resolveChain('es_ES'));
        $this->assertSame([], $resolver->resolveFallbacks('es_ES'));
        $this->assertSame(['loop_A', 'loop_B'], $resolver->resolveChain('loop_A'));
        $this->assertSame([], $resolver->resolveChain('   '));
    }

    public function testMergesFallbackDictionariesWhilePreferringExactLocaleEntries(): void
    {
        $resolver = new LocaleFallbackResolver([
            'es_CL' => 'es_ES',
        ]);

        $dictionaries = [
            'es_ES' => [
                'Add to Cart' => 'Añadir al carrito',
                'Checkout' => 'Finalizar compra',
            ],
            'es_CL' => [
                'Add to Cart' => 'Agregar al carro',
            ],
        ];

        $merged = $resolver->resolveDictionary(
            'es_CL',
            static fn(string $locale): array => $dictionaries[$locale] ?? []
        );

        $this->assertSame(
            [
                'Add to Cart' => 'Agregar al carro',
                'Checkout' => 'Finalizar compra',
            ],
            $merged
        );
    }
}
