<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Csp;

use Magento\Csp\Model\BlockCache;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\SerializerInterface;
use MageObsidian\ModernFrontend\Model\Csp\BlockPolicyFrames;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;

class ScopeBlockCachePolicies
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly SerializerInterface $serializer,
        private readonly BlockPolicyFrames $frames,
        private readonly ObsidianThemeDetector $themeDetector
    ) {
    }

    public function aroundLoad(BlockCache $subject, callable $proceed, $identifier)
    {
        $loaded = $proceed($identifier);
        if (!$this->themeDetector->isActive()) {
            return $loaded;
        }

        if ($loaded === false) {
            $this->frames->open((string)$identifier);
        } else {
            $this->frames->discard((string)$identifier);
        }

        return $loaded;
    }

    public function aroundSave(
        BlockCache $subject,
        callable $proceed,
        $data,
        $identifier,
        $tags = [],
        $lifeTime = null
    ) {
        if (!$this->frames->isOpen((string)$identifier)) {
            return $proceed($data, $identifier, $tags, $lifeTime);
        }

        $policies = $this->frames->close((string)$identifier);
        if ($policies !== []) {
            $data = $this->serializer->serialize(['policies' => $policies, 'html' => (string)$data]);
        }

        return $this->cache->save($data, $identifier, $tags, $lifeTime);
    }
}
