<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\Csp\Collector;

use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\UrlInterface;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use MageObsidian\ModernFrontend\Service\Url\OriginExtractor;
use Throwable;

class CdnOriginCollector implements PolicyCollectorInterface
{
    public const array DIRECTIVES = [
        'style-src',
        'font-src',
        'img-src',
        'connect-src',
        'media-src',
    ];

    public function __construct(
        private readonly ObsidianThemeDetector $themeDetector,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    public function collect(array $defaultPolicies = []): array
    {
        if (!$this->themeDetector->isActive()) {
            return $defaultPolicies;
        }

        $origins = $this->resolveCdnOrigins();
        if ($origins === []) {
            return $defaultPolicies;
        }

        $policies = $defaultPolicies;
        foreach (self::DIRECTIVES as $directive) {
            $policies[] = new FetchPolicy($directive, false, $origins);
        }

        return $policies;
    }

    private function resolveCdnOrigins(): array
    {
        $webOrigin = OriginExtractor::extract($this->baseUrl(UrlInterface::URL_TYPE_WEB));
        $origins = [];

        foreach ([UrlInterface::URL_TYPE_STATIC, UrlInterface::URL_TYPE_MEDIA] as $type) {
            $origin = OriginExtractor::extract($this->baseUrl($type));
            if ($origin === null || ($webOrigin !== null && $origin === $webOrigin)) {
                continue;
            }
            $origins[$origin] = true;
        }

        return array_keys($origins);
    }

    private function baseUrl(string $type): string
    {
        try {
            return (string)$this->urlBuilder->getBaseUrl(['_type' => $type]);
        } catch (Throwable) {
            return '';
        }
    }
}
