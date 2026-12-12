<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Model\Deploy;

use MageObsidian\ModernFrontend\Model\Deploy\ConsoleOutputProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\NullOutput;

final class ConsoleOutputProviderTest extends TestCase
{
    public function testWritesToTheConsoleOnTheCommandLine(): void
    {
        $this->assertInstanceOf(ConsoleOutput::class, (new ConsoleOutputProvider('cli'))->get());
    }

    public function testStaysSilentOutsideTheCommandLine(): void
    {
        $this->assertInstanceOf(NullOutput::class, (new ConsoleOutputProvider('fpm-fcgi'))->get());
    }

    public function testReusesTheSameOutputForTheWholeRun(): void
    {
        $provider = new ConsoleOutputProvider('cli');

        $this->assertSame($provider->get(), $provider->get());
    }
}
