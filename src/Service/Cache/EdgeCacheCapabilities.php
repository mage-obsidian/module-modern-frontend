<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Cache;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use MageObsidian\ModernFrontend\Api\EdgeCacheCapabilitiesInterface;

class EdgeCacheCapabilities implements EdgeCacheCapabilitiesInterface
{
    public const string XML_PATH_CACHING_APPLICATION = 'system/full_page_cache/caching_application';

    public const string PAGE_CACHE_TYPE = 'full_page';

    public const int APPLICATION_BUILT_IN = 1;

    public const int APPLICATION_VARNISH = 2;

    private readonly array $edgeApplications;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StateInterface $cacheState,
        array $edgeApplicationTypes = [self::APPLICATION_VARNISH]
    ) {
        $normalized = [];
        foreach ($edgeApplicationTypes as $type) {
            if (is_int($type) || (is_string($type) && trim($type) !== '')) {
                $normalized[(string)$type] = true;
            }
        }
        $this->edgeApplications = $normalized;
    }

    public function isEdgeCacheConfigured(): bool
    {
        $configured = trim((string)$this->scopeConfig->getValue(self::XML_PATH_CACHING_APPLICATION));
        if ($configured === '') {
            return false;
        }

        return isset($this->edgeApplications[$configured]);
    }

    public function isEdgeCacheActive(): bool
    {
        return $this->cacheState->isEnabled(self::PAGE_CACHE_TYPE) && $this->isEdgeCacheConfigured();
    }

    public function isBuiltinCacheConfigured(): bool
    {
        if ($this->isEdgeCacheConfigured()) {
            return false;
        }

        $configured = trim((string)$this->scopeConfig->getValue(self::XML_PATH_CACHING_APPLICATION));

        return $configured === '' || (int)$configured === self::APPLICATION_BUILT_IN;
    }

    public function handlesVaryAtEdge(): bool
    {
        return $this->isEdgeCacheConfigured();
    }

    public function supportsEsi(): bool
    {
        return $this->isEdgeCacheActive();
    }

    public function supportsTagPurge(): bool
    {
        return $this->cacheState->isEnabled(self::PAGE_CACHE_TYPE);
    }
}
