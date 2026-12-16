<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

class RenderContext implements ResetAfterRequestInterface
{
    private int $emailDepth = 0;

    private array $handles = [];

    public function isEmail(): bool
    {
        return $this->emailDepth > 0;
    }

    public function enterEmail(): void
    {
        $this->emailDepth++;
    }

    public function leaveEmail(): void
    {
        if ($this->emailDepth > 0) {
            $this->emailDepth--;
        }
    }

    public function runInEmail(callable $callback): mixed
    {
        $this->enterEmail();
        try {
            return $callback();
        } finally {
            $this->leaveEmail();
        }
    }

    public function recordHandles(array $handles): void
    {
        foreach ($handles as $handle) {
            if (is_string($handle)) {
                $trimmed = trim($handle);
                if ($trimmed !== '') {
                    $this->handles[$trimmed] = true;
                }
            }
        }
    }

    public function getHandles(): array
    {
        return array_keys($this->handles);
    }

    public function reset(): void
    {
        $this->emailDepth = 0;
        $this->handles = [];
    }

    public function _resetState(): void
    {
        $this->reset();
    }
}
