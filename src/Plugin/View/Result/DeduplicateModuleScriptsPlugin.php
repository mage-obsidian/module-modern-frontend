<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\View\Result;

use MageObsidian\ModernFrontend\Service\Html\ModuleScriptDeduplicator;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use Magento\Framework\App\Response\Http;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Result\Layout;

class DeduplicateModuleScriptsPlugin
{
    public function __construct(
        private readonly ObsidianThemeDetector $themeDetector,
        private readonly ModuleScriptDeduplicator $deduplicator
    ) {
    }

    public function afterRenderResult(
        Layout $subject,
        Layout $result,
        ResponseInterface $httpResponse
    ): Layout {
        if (!$httpResponse instanceof Http || !$this->themeDetector->isActive()) {
            return $result;
        }

        $body = $httpResponse->getContent();
        if (!is_string($body) || !str_contains($body, '<script')) {
            return $result;
        }

        $deduplicated = $this->deduplicator->deduplicate($body);
        if ($deduplicated !== $body) {
            $httpResponse->setContent($deduplicated);
        }

        return $result;
    }
}
