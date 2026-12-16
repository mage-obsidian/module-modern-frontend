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
use Magento\Framework\Cache\LockGuardedCacheLoader;
use Magento\Framework\View\Layout;
use MageObsidian\ModernFrontend\Model\Csp\BlockPolicyFrames;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;

class ScopeBlockCachePolicies
{
    public function __construct(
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
        $id = (string)$identifier;
        if (!$this->frames->isOpen($id)) {
            return $proceed($data, $identifier, $tags, $lifeTime);
        }

        $policies = $this->frames->closePolicies($id);
        $this->frames->enterSave($policies);
        try {
            return $proceed($data, $identifier, $tags, $lifeTime);
        } finally {
            $this->frames->leaveSave();
        }
    }

    public function aroundLockedLoadData(
        LockGuardedCacheLoader $subject,
        callable $proceed,
        string $lockName,
        callable $dataLoader,
        callable $dataCollector,
        callable $dataSaver
    ) {
        $depth = $this->frames->depth();
        try {
            return $proceed($lockName, $dataLoader, $dataCollector, $dataSaver);
        } finally {
            $this->frames->unwindTo($depth);
        }
    }

    public function afterGetOutput(Layout $subject, mixed $result): mixed
    {
        $this->frames->unwindTo(0);

        return $result;
    }
}
