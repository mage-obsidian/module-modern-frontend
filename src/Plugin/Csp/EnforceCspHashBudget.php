<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Csp;

use Magento\Csp\Model\CompositePolicyCollector;
use MageObsidian\ModernFrontend\Service\Csp\CspHashBudget;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;

class EnforceCspHashBudget
{
    public function __construct(
        private readonly CspHashBudget $budget,
        private readonly ObsidianThemeDetector $themeDetector
    ) {
    }

    public function afterCollect(CompositePolicyCollector $subject, array $result): array
    {
        if (!$this->themeDetector->isActive()) {
            return $result;
        }

        return $this->budget->enforce($result);
    }
}
