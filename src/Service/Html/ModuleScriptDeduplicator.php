<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Html;

class ModuleScriptDeduplicator
{
    private const ATTRIBUTES = '(?:\s+[^\s"\'<>\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'<>`]+))?)*+';

    private const PATTERN = '~(?:<!--.*?-->'
        . '|<template\b.*?</template\s*>'
        . '|<script\b' . self::ATTRIBUTES . '\s*>(?!\s*</script)(?:.*?)</script\s*>)(*SKIP)(*FAIL)'
        . '|<script(' . self::ATTRIBUTES . ')\s*>\s*</script\s*>~is';

    private const ATTRIBUTE_PATTERN = '~([^\s"\'<>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'<>`]+)))?~';

    public function deduplicate(string $html): string
    {
        if (!str_contains($html, '<script')) {
            return $html;
        }

        $seen = [];
        $deduplicated = preg_replace_callback(
            self::PATTERN,
            function (array $match) use (&$seen): string {
                $source = $this->moduleSource($match[1]);
                if ($source === null) {
                    return $match[0];
                }
                if (isset($seen[$source])) {
                    return '';
                }
                $seen[$source] = true;

                return $match[0];
            },
            $html
        );

        return $deduplicated ?? $html;
    }

    private function moduleSource(string $attributes): ?string
    {
        $type = null;
        $source = null;
        preg_match_all(self::ATTRIBUTE_PATTERN, $attributes, $matches, PREG_SET_ORDER);
        foreach ($matches as $attribute) {
            $name = strtolower($attribute[1]);
            $value = $attribute[2] ?? '';
            $value = $value !== '' ? $value : ($attribute[3] ?? '');
            $value = $value !== '' ? $value : ($attribute[4] ?? '');
            if ($name === 'type') {
                $type ??= $value;
            } elseif ($name === 'src') {
                $source ??= $value;
            }
        }

        if ($type === null || strtolower(trim($type)) !== 'module') {
            return null;
        }
        $source = html_entity_decode(trim((string)$source), ENT_QUOTES | ENT_HTML5);

        return $source === '' ? null : $source;
    }
}
