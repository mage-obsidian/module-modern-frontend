<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Url;

final class OriginExtractor
{
    public static function extract(string $url): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || str_contains($trimmed, '*') || preg_match('/\s/', $trimmed) === 1) {
            return null;
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        $host = strtolower((string)($parts['host'] ?? ''));
        if ($host === '' || str_contains($host, '*')) {
            return null;
        }

        $port = $parts['port'] ?? null;
        if ($port === null) {
            return "{$scheme}://{$host}";
        }

        $portNumber = (int)$port;

        if (($scheme === 'http' && $portNumber === 80) || ($scheme === 'https' && $portNumber === 443)) {
            return "{$scheme}://{$host}";
        }

        return "{$scheme}://{$host}:{$portNumber}";
    }

    public static function areCrossOrigin(string $firstUrl, string $secondUrl): bool
    {
        $firstOrigin = self::extract($firstUrl);
        $secondOrigin = self::extract($secondUrl);

        if ($firstOrigin === null || $secondOrigin === null) {
            return false;
        }

        return $firstOrigin !== $secondOrigin;
    }
}
