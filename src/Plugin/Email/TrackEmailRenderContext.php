<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Email;

use Magento\Framework\Mail\TemplateInterface;
use MageObsidian\ModernFrontend\Service\RenderContext;

class TrackEmailRenderContext
{
    public function __construct(private readonly RenderContext $renderContext)
    {
    }

    public function aroundProcessTemplate(TemplateInterface $subject, callable $proceed): mixed
    {
        return $this->renderContext->runInEmail(static fn (): mixed => $proceed());
    }

    public function aroundGetProcessedTemplate(object $subject, callable $proceed, array $variables = []): mixed
    {
        return $this->renderContext->runInEmail(static fn (): mixed => $proceed($variables));
    }
}
