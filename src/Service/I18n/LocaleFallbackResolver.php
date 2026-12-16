<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\I18n;

class LocaleFallbackResolver
{
    private readonly array $normalizedMap;

    public function __construct(array $fallbackMap = [])
    {
        $this->normalizedMap = self::normalizeMap($fallbackMap);
    }

    public function resolveChain(string $locale): array
    {
        $primary = trim($locale);
        if ($primary === '') {
            return [];
        }

        $chain = [];
        $visited = [];
        $this->collectChain($primary, $chain, $visited);

        return $chain;
    }

    public function resolveFallbacks(string $locale): array
    {
        $chain = $this->resolveChain($locale);

        return array_slice($chain, 1);
    }

    public function resolveDictionary(string $locale, callable $loader): array
    {
        $chain = $this->resolveChain($locale);
        if ($chain === []) {
            return [];
        }

        $merged = [];
        foreach (array_reverse($chain) as $candidate) {
            $loaded = $loader($candidate);
            if (is_array($loaded)) {
                foreach ($loaded as $phrase => $translation) {
                    if (is_string($phrase) && $phrase !== '' && is_string($translation)) {
                        $merged[$phrase] = $translation;
                    }
                }
            }
        }

        return $merged;
    }

    private function collectChain(string $locale, array &$chain, array &$visited): void
    {
        if ($locale === '' || isset($visited[$locale])) {
            return;
        }

        $visited[$locale] = true;
        $chain[] = $locale;

        foreach ($this->normalizedMap[$locale] ?? [] as $fallback) {
            $this->collectChain($fallback, $chain, $visited);
        }
    }

    private static function normalizeMap(array $rawMap): array
    {
        $normalized = [];
        foreach ($rawMap as $locale => $targets) {
            if (!is_string($locale)) {
                continue;
            }
            $source = trim($locale);
            if ($source === '') {
                continue;
            }
            $list = is_array($targets) ? $targets : [$targets];
            $cleanTargets = [];
            foreach ($list as $target) {
                if (is_string($target)) {
                    $trimmed = trim($target);
                    if ($trimmed !== '' && $trimmed !== $source && !in_array($trimmed, $cleanTargets, true)) {
                        $cleanTargets[] = $trimmed;
                    }
                }
            }
            if ($cleanTargets !== []) {
                $normalized[$source] = $cleanTargets;
            }
        }

        return $normalized;
    }
}
