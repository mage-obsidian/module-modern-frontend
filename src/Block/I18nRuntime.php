<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Block;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Context;
use MageObsidian\ModernFrontend\Service\I18n\LocaleFallbackResolver;
use MageObsidian\ModernFrontend\Service\PageConfigRenderer;
use MageObsidian\ModernFrontend\ViewModel\ViteResolver;

/**
 * Publishes the i18n runtime config (locale + dictionary URL) as a JSON data
 * block, consumed by the JS translation layer.
 *
 * Renders the block inline (no .phtml) on purpose: the module may be symlinked
 * outside the Magento root in dev, which Magento's template path validation
 * rejects — building the markup in PHP sidesteps that entirely.
 */
class I18nRuntime extends AbstractBlock
{
    private const string JS_TRANSLATION_FILE = 'js-translation.json';

    public function __construct(
        Context $context,
        private readonly ViteResolver $viteResolver,
        private readonly PageConfigRenderer $pageConfigRenderer,
        array $data = [],
        private readonly ?LocaleFallbackResolver $localeFallbackResolver = null
    ) {
        parent::__construct($context, $data);
    }

    protected function _toHtml(): string
    {
        $config = $this->viteResolver->getI18nRuntimeConfig();
        $locale = trim((string)$config['locale']);

        if ($this->localeFallbackResolver !== null && $locale !== '') {
            $fallbacks = $this->localeFallbackResolver->resolveFallbacks($locale);
            if ($fallbacks !== []) {
                $primaryUrl = (string)$config['dictionaryUrl'];
                $fallbackUrls = [];
                foreach ($fallbacks as $fallbackLocale) {
                    $resolved = $this->resolveFallbackDictionaryUrl($primaryUrl, $locale, $fallbackLocale);
                    if ($resolved !== '' && !in_array($resolved, $fallbackUrls, true)) {
                        $fallbackUrls[] = $resolved;
                    }
                }
                $config['fallbackLocales'] = $fallbacks;
                if ($fallbackUrls !== []) {
                    $config['fallbackDictionaryUrls'] = $fallbackUrls;
                }
            }
        }

        return $this->pageConfigRenderer->render(
            PageConfigRenderer::I18N,
            $config
        );
    }

    private function resolveFallbackDictionaryUrl(
        string $primaryUrl,
        string $primaryLocale,
        string $fallbackLocale
    ): string {
        $fromRepo = $this->viteResolver->getViewFileUrl(
            self::JS_TRANSLATION_FILE,
            ['_locale' => $fallbackLocale]
        );
        if ($fromRepo !== '') {
            return $fromRepo;
        }
        if ($primaryUrl === '') {
            return '';
        }
        $needle = '/' . $primaryLocale . '/';
        if (str_contains($primaryUrl, $needle)) {
            return str_replace($needle, '/' . $fallbackLocale . '/', $primaryUrl);
        }

        return '';
    }
}
