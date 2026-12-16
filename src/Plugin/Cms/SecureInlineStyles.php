<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Cms;

use Magento\Framework\Filter\Template;
use MageObsidian\ModernFrontend\Service\Csp\InlineStylePolicy;
use MageObsidian\ModernFrontend\Service\Csp\SecureInlineHtml;
use MageObsidian\ModernFrontend\Service\RenderContext;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;

class SecureInlineStyles
{
    public function __construct(
        private readonly SecureInlineHtml $secureInlineHtml,
        private readonly ObsidianThemeDetector $themeDetector,
        private readonly InlineStylePolicy $inlineStylePolicy,
        private readonly RenderContext $renderContext
    ) {
    }

    public function afterFilter(Template $subject, mixed $result): string
    {
        $html = (string)$result;
        if ($html === ''
            || !$this->themeDetector->isActive()
            || $this->renderContext->isEmail()
            || $this->inlineStylePolicy->allowsInlineStyles()
        ) {
            return $html;
        }

        return $this->secureInlineHtml->rewrite($html);
    }
}
