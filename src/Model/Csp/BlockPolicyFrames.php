<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\Csp;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

class BlockPolicyFrames implements ResetAfterRequestInterface
{
    private array $frames = [];

    private array $savingStack = [];

    public function open(string $identifier): void
    {
        if (array_key_exists($identifier, $this->frames)) {
            $this->discard($identifier);
        }

        $this->frames[$identifier] = [];
    }

    public function discard(string $identifier): void
    {
        if (!array_key_exists($identifier, $this->frames)) {
            return;
        }

        $kept = [];
        foreach ($this->frames as $key => $value) {
            if ($key === $identifier) {
                break;
            }
            $kept[$key] = $value;
        }

        $this->frames = $kept;
    }

    public function isOpen(string $identifier): bool
    {
        return array_key_exists($identifier, $this->frames);
    }

    public function hasOpen(): bool
    {
        return $this->frames !== [];
    }

    public function depth(): int
    {
        return count($this->frames);
    }

    public function unwindTo(int $depth): void
    {
        $target = max(0, $depth);
        if (count($this->frames) <= $target) {
            return;
        }

        $this->frames = array_slice($this->frames, 0, $target, true);
    }

    public function record(PolicyInterface $policy): void
    {
        if (!$policy instanceof FetchPolicy || $this->frames === []) {
            return;
        }

        $hosts = array_fill_keys($policy->getHostSources(), true);
        $hashes = $policy->getHashes();
        if ($hosts === [] && $hashes === []) {
            return;
        }

        foreach (array_keys($this->frames) as $identifier) {
            $recorded = $this->frames[$identifier][$policy->getId()] ?? ['hosts' => [], 'hashes' => []];
            $this->frames[$identifier][$policy->getId()] = [
                'hosts' => $recorded['hosts'] + $hosts,
                'hashes' => $recorded['hashes'] + $hashes,
            ];
        }
    }

    public function close(string $identifier): array
    {
        $recorded = $this->frames[$identifier] ?? [];
        $this->discard($identifier);

        $policies = [];
        foreach ($recorded as $id => $sources) {
            $policies[] = [
                'id' => (string)$id,
                'hosts' => array_keys($sources['hosts']),
                'hashes' => $sources['hashes'],
            ];
        }

        return $policies;
    }

    public function closePolicies(string $identifier): array
    {
        $policies = [];
        foreach ($this->close($identifier) as $entry) {
            $policies[] = new FetchPolicy(
                $entry['id'],
                false,
                $entry['hosts'],
                [],
                false,
                false,
                false,
                [],
                $entry['hashes']
            );
        }

        return $policies;
    }

    public function enterSave(array $policies): void
    {
        $this->savingStack[] = $policies;
    }

    public function leaveSave(): void
    {
        array_pop($this->savingStack);
    }

    public function isSaving(): bool
    {
        return $this->savingStack !== [];
    }

    public function savingPolicies(): array
    {
        if ($this->savingStack === []) {
            return [];
        }

        return $this->savingStack[array_key_last($this->savingStack)];
    }

    public function reset(): void
    {
        $this->frames = [];
        $this->savingStack = [];
    }

    public function _resetState(): void
    {
        $this->reset();
    }
}
