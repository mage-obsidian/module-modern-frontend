<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Cms;

use Magento\Framework\FlagManager;

class PendingDelta
{
    public const string FLAG_CODE = 'mage_obsidian_cms_delta_pending';

    public function __construct(
        private readonly FlagManager $flagManager,
        private readonly DeltaStylesheet $delta
    ) {
    }

    public function markDirty(): void
    {
        $this->flagManager->saveFlag(self::FLAG_CODE, time());
    }

    public function isPending(): bool
    {
        $value = $this->flagManager->getFlagData(self::FLAG_CODE);

        return $value !== null && $value !== false && $value !== '' && $value !== 0 && $value !== '0';
    }

    public function clear(): void
    {
        $this->flagManager->deleteFlag(self::FLAG_CODE);
    }

    public function compileIfPending(): ?array
    {
        if (!$this->isPending()) {
            return null;
        }

        $result = $this->delta->regenerate();
        $succeeded = !$result['skipped'] && ($result['failed'] ?? 0) === 0;
        if ($succeeded) {
            $this->clear();
        }

        return $result + ['cleared' => $succeeded];
    }
}
