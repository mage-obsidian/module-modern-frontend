<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Csp;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use MageObsidian\ModernFrontend\Api\ModuleListInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class CspHandleReader implements ResetAfterRequestInterface
{
    private const string HANDLE_PATTERN = '/^[A-Za-z0-9_]+$/';

    private ?array $handles = null;

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly LoggerInterface $logger
    ) {
    }

    public function getHandles(): array
    {
        if ($this->handles !== null) {
            return $this->handles;
        }

        try {
            $modules = $this->moduleList->getAllEnabled();
        } catch (Throwable $e) {
            $this->logger->warning(
                'MageObsidian: could not read compatibility CSP handles: ' . $e->getMessage()
            );

            return $this->handles = [];
        }

        return $this->handles = self::extractHandles($modules);
    }

    public static function extractHandles(array $modules): array
    {
        $collected = [];

        foreach ($modules as $moduleConfig) {
            if (!is_array($moduleConfig)) {
                continue;
            }

            $data = $moduleConfig['data'] ?? $moduleConfig;
            if (!is_array($data)) {
                continue;
            }

            $csp = $data['csp'] ?? null;
            if (!is_array($csp) || !array_key_exists('handle', $csp)) {
                continue;
            }

            foreach (self::normalizeHandleEntries($csp['handle']) as $candidate) {
                if (is_string($candidate)) {
                    $trimmed = trim($candidate);
                    if ($trimmed !== '' && preg_match(self::HANDLE_PATTERN, $trimmed) === 1) {
                        $collected[$trimmed] = true;
                    }
                }
            }
        }

        return array_keys($collected);
    }

    public function reset(): void
    {
        $this->handles = null;
    }

    public function _resetState(): void
    {
        $this->reset();
    }

    private static function normalizeHandleEntries(mixed $raw): array
    {
        if (is_string($raw)) {
            return [$raw];
        }

        if (!is_array($raw)) {
            return [];
        }

        if (array_key_exists('_attribute', $raw)
            || array_key_exists('_value', $raw)
            || array_key_exists('name', $raw)
        ) {
            $single = self::extractNameFromNode($raw);

            return $single !== null ? [$single] : [];
        }

        $names = [];
        foreach ($raw as $entry) {
            if (is_string($entry)) {
                $names[] = $entry;
                continue;
            }
            if (is_array($entry)) {
                $extracted = self::extractNameFromNode($entry);
                if ($extracted !== null) {
                    $names[] = $extracted;
                }
            }
        }

        return $names;
    }

    private static function extractNameFromNode(array $node): ?string
    {
        $attributes = $node['_attribute'] ?? null;
        if (is_array($attributes) && is_string($attributes['name'] ?? null)) {
            return $attributes['name'];
        }

        if (is_string($node['name'] ?? null)) {
            return $node['name'];
        }

        if (is_string($node['_value'] ?? null)) {
            return $node['_value'];
        }

        return null;
    }
}
