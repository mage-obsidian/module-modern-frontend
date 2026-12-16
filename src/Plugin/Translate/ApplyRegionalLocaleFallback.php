<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Translate;

use Magento\Framework\App\Area;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\TranslateInterface;
use MageObsidian\ModernFrontend\Service\I18n\LocaleFallbackResolver;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;

class ApplyRegionalLocaleFallback implements ResetAfterRequestInterface
{
    private bool $resolving = false;

    private array $resolvedByLocale = [];

    public function __construct(
        private readonly LocaleFallbackResolver $fallbackResolver,
        private readonly ObsidianThemeDetector $themeDetector
    ) {
    }

    public function aroundLoadData(
        TranslateInterface $subject,
        callable $proceed,
        ?string $area = null,
        bool $forceReload = false
    ): TranslateInterface {
        if ($this->resolving || $area === Area::AREA_ADMINHTML || !$this->themeDetector->isActive()) {
            return $proceed($area, $forceReload);
        }

        $primaryLocale = trim((string)$subject->getLocale());
        $fallbacks = $this->fallbackResolver->resolveFallbacks($primaryLocale);
        if ($primaryLocale === '' || $fallbacks === []) {
            unset($this->resolvedByLocale[$primaryLocale]);

            return $proceed($area, $forceReload);
        }

        $this->resolving = true;
        try {
            $merged = [];
            foreach (array_reverse($fallbacks) as $fallbackLocale) {
                $subject->setLocale($fallbackLocale);
                $proceed($area, $forceReload);
                $merged = array_replace($merged, $subject->getData());
            }

            $subject->setLocale($primaryLocale);
            $result = $proceed($area, $forceReload);
            $merged = array_replace($merged, $subject->getData());

            $this->resolvedByLocale[$primaryLocale] = $merged;

            return $result;
        } finally {
            $subject->setLocale($primaryLocale);
            $this->resolving = false;
        }
    }

    public function afterGetData(TranslateInterface $subject, array $result): array
    {
        if ($this->resolving) {
            return $result;
        }

        $locale = trim((string)$subject->getLocale());
        if ($locale === '' || !isset($this->resolvedByLocale[$locale])) {
            return $result;
        }

        return array_replace($this->resolvedByLocale[$locale], $result);
    }

    public function _resetState(): void
    {
        $this->resolving = false;
        $this->resolvedByLocale = [];
    }
}
