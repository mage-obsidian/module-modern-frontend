<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Csp;

use Magento\Csp\Helper\CspNonceProvider;
use Magento\Csp\Helper\InlineUtil;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\View\Helper\SecureHtmlRender\TagData;
use MageObsidian\ModernFrontend\Service\Csp\InlineStylePolicy;
use MageObsidian\ModernFrontend\Service\Csp\ResponseCacheability;
use MageObsidian\ModernFrontend\Service\RenderContext;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use MageObsidian\ModernFrontend\Service\Url\OriginExtractor;

class AuthorizeUncacheableStylesByNonce
{
    private const string STYLE = 'style';

    private const string STYLE_POLICY = 'style-src';

    private const string FONT_FACE_PATTERN = '/@font-face\s*\{([^}]*)\}/im';

    private const string FONT_URL_PATTERN = '/url\([\'"]?(https?:[^)\'"]+)[\'"]?\)/i';

    public function __construct(
        private readonly ObsidianThemeDetector $themeDetector,
        private readonly InlineStylePolicy $inlineStylePolicy,
        private readonly ResponseCacheability $cacheability,
        private readonly CspNonceProvider $nonceProvider,
        private readonly DynamicCollector $dynamicCollector,
        private readonly ?RenderContext $renderContext = null
    ) {
    }

    public function aroundProcessTag(InlineUtil $subject, callable $proceed, TagData $tagData): TagData
    {
        $content = (string)$tagData->getContent();
        if ($tagData->getTag() !== self::STYLE || $content === '' || !$this->themeDetector->isActive()) {
            return $proceed($tagData);
        }

        if ($this->renderContext?->isEmail() === true) {
            return $tagData;
        }

        if ($this->inlineStylePolicy->allowsInlineStyles() || $this->cacheability->mayBeStored()) {
            return $proceed($tagData);
        }

        $encodedNonce = $this->nonceProvider->generateNonce();
        $decoded = base64_decode($encodedNonce, true);
        $rawNonce = ($decoded !== false && base64_encode($decoded) === $encodedNonce) ? $decoded : $encodedNonce;

        $this->dynamicCollector->add(
            new FetchPolicy(
                self::STYLE_POLICY,
                false,
                $this->extractRemoteFontOrigins($content),
                [],
                false,
                false,
                false,
                [$rawNonce],
                []
            )
        );

        $attributes = $tagData->getAttributes();
        $attributes['nonce'] = $encodedNonce;

        return new TagData(
            $tagData->getTag(),
            $attributes,
            $content,
            $tagData->isTextContent()
        );
    }

    private function extractRemoteFontOrigins(string $css): array
    {
        if (!preg_match_all(self::FONT_FACE_PATTERN, $css, $blocks)) {
            return [];
        }

        $origins = [];
        foreach ($blocks[1] as $block) {
            if (!preg_match_all(self::FONT_URL_PATTERN, $block, $urls)) {
                continue;
            }
            foreach ($urls[1] as $url) {
                $origin = OriginExtractor::extract($url);
                if ($origin !== null) {
                    $origins[$origin] = true;
                }
            }
        }

        return array_keys($origins);
    }
}
