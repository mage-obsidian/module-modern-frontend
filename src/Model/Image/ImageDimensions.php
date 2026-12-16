<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\Image;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\Type\Block as BlockCache;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Throwable;

class ImageDimensions implements ResetAfterRequestInterface
{
    public const string CACHE_TAG = 'MAGE_OBSIDIAN_IMAGE_DIMENSIONS';

    public const string CACHE_KEY_PREFIX = 'MAGE_OBSIDIAN_IMG_DIM_';

    private array $memo = [];

    public function __construct(
        private readonly ?CacheInterface $cache = null,
        private readonly ?StateInterface $cacheState = null
    ) {
    }

    public function read(string $absolutePath): ?array
    {
        if ($absolutePath === '' || !is_file($absolutePath)) {
            return null;
        }

        $mtime = (int)@filemtime($absolutePath);
        $cacheKey = self::CACHE_KEY_PREFIX . hash('sha256', $absolutePath . '|' . $mtime);

        if (array_key_exists($cacheKey, $this->memo)) {
            return $this->memo[$cacheKey];
        }

        $cached = $this->loadFromCache($cacheKey);
        if ($cached !== null) {
            return $this->memo[$cacheKey] = $cached;
        }

        $info = @getimagesize($absolutePath);
        if (!is_array($info) || (int)$info[0] <= 0 || (int)$info[1] <= 0) {
            return $this->memo[$cacheKey] = null;
        }

        $dimensions = [(int)$info[0], (int)$info[1]];
        $this->saveToCache($cacheKey, $dimensions);

        return $this->memo[$cacheKey] = $dimensions;
    }

    public function getCacheTags(): array
    {
        return [
            ConfigCache::CACHE_TAG,
            BlockCache::CACHE_TAG,
            self::CACHE_TAG,
        ];
    }

    public function reset(): void
    {
        $this->memo = [];
    }

    public function _resetState(): void
    {
        $this->reset();
    }

    private function isCacheEnabled(): bool
    {
        if ($this->cache === null) {
            return false;
        }

        return $this->cacheState === null || $this->cacheState->isEnabled(BlockCache::TYPE_IDENTIFIER);
    }

    private function loadFromCache(string $cacheKey): ?array
    {
        if (!$this->isCacheEnabled() || $this->cache === null) {
            return null;
        }

        try {
            $raw = (string)$this->cache->load($cacheKey);
            if ($raw === '') {
                return null;
            }

            $decoded = json_decode($raw, true);
            if (!is_array($decoded)
                || !isset($decoded[0], $decoded[1])
                || (int)$decoded[0] <= 0
                || (int)$decoded[1] <= 0
            ) {
                return null;
            }

            return [(int)$decoded[0], (int)$decoded[1]];
        } catch (Throwable) {
            return null;
        }
    }

    private function saveToCache(string $cacheKey, array $dimensions): void
    {
        if (!$this->isCacheEnabled() || $this->cache === null) {
            return;
        }

        try {
            $this->cache->save(
                json_encode($dimensions, JSON_THROW_ON_ERROR),
                $cacheKey,
                $this->getCacheTags()
            );
        } catch (Throwable) {
        }
    }
}
