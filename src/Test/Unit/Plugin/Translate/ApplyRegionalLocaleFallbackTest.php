<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Plugin\Translate;

use Magento\Framework\App\Area;
use Magento\Framework\TranslateInterface;
use MageObsidian\ModernFrontend\Plugin\Translate\ApplyRegionalLocaleFallback;
use MageObsidian\ModernFrontend\Service\I18n\LocaleFallbackResolver;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\TestCase;

class ApplyRegionalLocaleFallbackTest extends TestCase
{
    public function testInheritsRegionalFallbackTranslationsAndPrefersExactLocaleOverrides(): void
    {
        $translator = $this->fakeTranslator([
            'es_ES' => [
                'Add to Cart' => 'Añadir al carrito',
                'Order Summary' => 'Resumen del pedido',
            ],
            'es_CL' => [
                'Add to Cart' => 'Agregar al carro',
            ],
        ], 'es_CL');

        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn(true);

        $plugin = new ApplyRegionalLocaleFallback(
            new LocaleFallbackResolver(['es_CL' => 'es_ES']),
            $detector
        );

        $plugin->aroundLoadData(
            $translator,
            static fn(?string $area, bool $force): TranslateInterface => $translator->loadData($area, $force),
            Area::AREA_FRONTEND,
            false
        );

        $resolved = $plugin->afterGetData($translator, $translator->getData());

        $this->assertSame('es_CL', $translator->getLocale());
        $this->assertSame('Agregar al carro', $resolved['Add to Cart']);
        $this->assertSame('Resumen del pedido', $resolved['Order Summary']);
    }

    public function testSkipsFallbackResolutionWhenObsidianThemeIsInactiveOrAdminhtml(): void
    {
        $translator = $this->fakeTranslator([
            'es_ES' => ['Order Summary' => 'Resumen del pedido'],
            'es_CL' => ['Add to Cart' => 'Agregar al carro'],
        ], 'es_CL');

        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn(false);

        $plugin = new ApplyRegionalLocaleFallback(
            new LocaleFallbackResolver(['es_CL' => 'es_ES']),
            $detector
        );

        $plugin->aroundLoadData(
            $translator,
            static fn(?string $area, bool $force): TranslateInterface => $translator->loadData($area, $force),
            Area::AREA_FRONTEND,
            false
        );

        $resolved = $plugin->afterGetData($translator, $translator->getData());

        $this->assertSame(['Add to Cart' => 'Agregar al carro'], $resolved);
    }

    private function fakeTranslator(array $catalog, string $initialLocale): TranslateInterface
    {
        return new class ($catalog, $initialLocale) implements TranslateInterface {
            private array $current = [];

            public function __construct(
                private readonly array $catalog,
                private string $locale
            ) {
            }

            public function loadData($area = null, $forceReload = false): TranslateInterface
            {
                $this->current = $this->catalog[$this->locale] ?? [];

                return $this;
            }

            public function getData(): array
            {
                return $this->current;
            }

            public function getLocale(): string
            {
                return $this->locale;
            }

            public function setLocale($locale): TranslateInterface
            {
                $this->locale = (string)$locale;

                return $this;
            }

            public function getTheme(): string
            {
                return 'Vendor/obsidian';
            }
        };
    }
}
