<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Cron;

use MageObsidian\ModernFrontend\Service\Cms\PendingDelta;

class CompilePendingCmsDelta
{
    public function __construct(
        private readonly PendingDelta $pendingDelta
    ) {
    }

    public function execute(): void
    {
        $this->pendingDelta->compileIfPending();
    }
}
