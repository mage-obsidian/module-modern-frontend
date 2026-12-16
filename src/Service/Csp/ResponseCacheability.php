<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Csp;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use MageObsidian\ModernFrontend\Api\EdgeCacheCapabilitiesInterface;
use MageObsidian\ModernFrontend\Model\Csp\BlockPolicyFrames;
use MageObsidian\ModernFrontend\Service\Checkout\ShellGate;

class ResponseCacheability implements ResetAfterRequestInterface
{
    private const string PAGE_CACHE_TYPE = 'full_page';

    private const string ESI_ACTION = 'page_cache_block_esi';

    private ?bool $layoutCacheable = null;

    public function __construct(
        private readonly StateInterface $cacheState,
        private readonly Http $request,
        private readonly BlockPolicyFrames $frames,
        private readonly ?EdgeCacheCapabilitiesInterface $edgeCapabilities = null,
        private readonly ?ShellGate $shellGate = null
    ) {
    }

    public function recordLayout(bool $cacheable): void
    {
        $this->layoutCacheable ??= $cacheable;
    }

    public function mayBeStored(): bool
    {
        if ($this->frames->hasOpen()) {
            return true;
        }

        if (!$this->cacheState->isEnabled(self::PAGE_CACHE_TYPE)) {
            return false;
        }

        if (!$this->request->isGet() && !$this->request->isHead()) {
            return false;
        }

        if ($this->request->getFullActionName() === self::ESI_ACTION) {
            return $this->edgeCapabilities === null || $this->edgeCapabilities->supportsEsi();
        }

        if ($this->shellGate !== null && $this->shellGate->isCheckoutRequest($this->request)) {
            return $this->shellGate->isCacheable($this->request) && $this->layoutCacheable !== false;
        }

        return $this->layoutCacheable !== false;
    }

    public function reset(): void
    {
        $this->layoutCacheable = null;
    }

    public function _resetState(): void
    {
        $this->reset();
    }
}
