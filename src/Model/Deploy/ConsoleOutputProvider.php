<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\Deploy;

use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;

class ConsoleOutputProvider
{
    private ?OutputInterface $output = null;

    public function __construct(private readonly ?string $sapi = null)
    {
    }

    public function get(): OutputInterface
    {
        return $this->output ??= ($this->sapi ?? PHP_SAPI) === 'cli' ? new ConsoleOutput() : new NullOutput();
    }
}
