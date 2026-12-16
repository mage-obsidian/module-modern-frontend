<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Csp;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Csp\Model\Policy\SimplePolicyInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Psr\Log\LoggerInterface;

class CspHashBudget implements ResetAfterRequestInterface
{
    public const int MAX_BYTES = 8192;

    private const string HEADER_PREFIX = 'Content-Security-Policy-Report-Only: ';

    private array $admittedHashes = [];

    private int $dynamicBytes = 0;

    private int $droppedHashes = 0;

    private bool $overflowed = false;

    private bool $logged = false;

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly int $maxBytes = self::MAX_BYTES
    ) {
    }

    public function admit(FetchPolicy $policy): ?FetchPolicy
    {
        $hashes = $policy->getHashes();
        if ($hashes === []) {
            return $policy;
        }

        $directive = $policy->getId();
        $baseOverhead = $this->dynamicBytes === 0 ? strlen(self::HEADER_PREFIX) : 0;
        $directiveOverhead = isset($this->admittedHashes[$directive]) ? 0 : strlen($directive . '; ');

        $keptHashes = [];
        $addedBytes = 0;
        $firstNewForDirective = !isset($this->admittedHashes[$directive]);

        foreach ($hashes as $hash => $algorithm) {
            $hashKey = (string)$hash;
            $algo = (string)$algorithm;

            if (isset($this->admittedHashes[$directive][$hashKey])) {
                $keptHashes[$hashKey] = $algo;
                continue;
            }

            $tokenCost = strlen(" '{$algo}-{$hashKey}'");
            $candidateOverhead = $firstNewForDirective ? ($baseOverhead + $directiveOverhead) : 0;
            $projected = $this->dynamicBytes + $addedBytes + $candidateOverhead + $tokenCost;

            if ($projected >= $this->maxBytes) {
                $this->recordOverflow($directive, $projected);
                continue;
            }

            $this->admittedHashes[$directive][$hashKey] = $algo;
            $keptHashes[$hashKey] = $algo;
            $addedBytes += $candidateOverhead + $tokenCost;
            $firstNewForDirective = false;
            $baseOverhead = 0;
        }

        $this->dynamicBytes += $addedBytes;

        if (count($keptHashes) === count($hashes)) {
            return $policy;
        }

        if ($keptHashes === [] && !$this->carriesNonHashSources($policy)) {
            return null;
        }

        return $this->rebuildWithHashes($policy, $keptHashes);
    }

    public function enforce(array $policies): array
    {
        $totalBytes = $this->measureHeaderBytes($policies);
        if ($totalBytes < $this->maxBytes) {
            return $policies;
        }

        $initialBytes = $totalBytes;
        $adjusted = array_values($policies);
        for ($index = count($adjusted) - 1; $index >= 0 && $totalBytes >= $this->maxBytes; $index--) {
            $policy = $adjusted[$index];
            if (!$policy instanceof FetchPolicy || $policy->getHashes() === []) {
                continue;
            }

            $hashes = $policy->getHashes();
            $droppedFromDirective = 0;
            while ($hashes !== [] && $totalBytes >= $this->maxBytes) {
                $lastKey = array_key_last($hashes);
                unset($hashes[$lastKey]);
                $droppedFromDirective++;
                $adjusted[$index] = $this->rebuildWithHashes($policy, $hashes);
                $totalBytes = $this->measureHeaderBytes($adjusted);
            }

            $this->recordOverflow($policy->getId(), $initialBytes, $droppedFromDirective);
        }

        if ($totalBytes >= $this->maxBytes) {
            $this->overflowed = true;
            $this->logOverflow('Content-Security-Policy', $totalBytes);
        }

        return $adjusted;
    }

    public function measureHeaderBytes(array $policies): int
    {
        $segments = [];
        foreach ($policies as $policy) {
            if ($policy instanceof SimplePolicyInterface) {
                $value = $policy->getValue();
                if ($value !== '') {
                    $segments[] = $policy->getId() . ' ' . $value . ';';
                }
            }
        }

        if ($segments === []) {
            return 0;
        }

        return strlen(self::HEADER_PREFIX) + strlen(implode(' ', $segments));
    }

    public function hasOverflowed(): bool
    {
        return $this->overflowed;
    }

    public function droppedHashes(): int
    {
        return $this->droppedHashes;
    }

    public function usedDynamicBytes(): int
    {
        return $this->dynamicBytes;
    }

    public function reset(): void
    {
        $this->admittedHashes = [];
        $this->dynamicBytes = 0;
        $this->droppedHashes = 0;
        $this->overflowed = false;
        $this->logged = false;
    }

    public function _resetState(): void
    {
        $this->reset();
    }

    private function recordOverflow(string $directive, int $projectedBytes, int $count = 1): void
    {
        $this->overflowed = true;
        $this->droppedHashes += $count;
        $this->logOverflow($directive, $projectedBytes);
    }

    private function logOverflow(string $directive, int $projectedBytes): void
    {
        if ($this->logged) {
            return;
        }
        $this->logged = true;
        $this->logger->error(sprintf(
            'MageObsidian: CSP hash budget (<%d B) exceeded on "%s" (projected %d B); '
            . 'excess inline hashes were dropped without relaxing CSP.',
            $this->maxBytes,
            $directive,
            $projectedBytes
        ));
    }

    private function carriesNonHashSources(FetchPolicy $policy): bool
    {
        return $policy->isNoneAllowed()
            || $policy->getHostSources() !== []
            || $policy->getSchemeSources() !== []
            || $policy->isSelfAllowed()
            || $policy->isInlineAllowed()
            || $policy->isEvalAllowed()
            || $policy->getNonceValues() !== []
            || $policy->isDynamicAllowed()
            || $policy->areEventHandlersAllowed();
    }

    private function rebuildWithHashes(FetchPolicy $policy, array $hashes): FetchPolicy
    {
        return new FetchPolicy(
            $policy->getId(),
            $policy->isNoneAllowed(),
            $policy->getHostSources(),
            $policy->getSchemeSources(),
            $policy->isSelfAllowed(),
            $policy->isInlineAllowed(),
            $policy->isEvalAllowed(),
            $policy->getNonceValues(),
            $hashes,
            $policy->isDynamicAllowed(),
            $policy->areEventHandlersAllowed()
        );
    }
}
