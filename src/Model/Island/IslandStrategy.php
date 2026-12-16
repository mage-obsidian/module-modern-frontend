<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\Island;

enum IslandStrategy: string
{
    case Eager = 'eager';
    case Visible = 'visible';
    case Idle = 'idle';
    case Interaction = 'interaction';
    case Section = 'section';

    private const string SECTION_PATTERN = '/^section:[A-Za-z0-9_-]+$/';

    public static function tryFromDeclaration(bool|string $declaration): ?self
    {
        if (is_bool($declaration)) {
            return $declaration ? self::Eager : self::Visible;
        }
        if (preg_match(self::SECTION_PATTERN, $declaration) === 1) {
            return self::Section;
        }

        $strategy = self::tryFrom($declaration);

        return $strategy === self::Section ? null : $strategy;
    }

    public function preloadsChunks(): bool
    {
        return $this === self::Eager;
    }
}
