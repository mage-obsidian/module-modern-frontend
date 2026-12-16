<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Model\Island;

use MageObsidian\ModernFrontend\Model\Island\IslandStrategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IslandStrategyTest extends TestCase
{
    public function testBooleansKeepTheirOldMeaning(): void
    {
        $this->assertSame(IslandStrategy::Eager, IslandStrategy::tryFromDeclaration(true));
        $this->assertSame(IslandStrategy::Visible, IslandStrategy::tryFromDeclaration(false));
    }

    #[DataProvider('plainNames')]
    public function testPlainNamesResolve(string $name, IslandStrategy $expected): void
    {
        $this->assertSame($expected, IslandStrategy::tryFromDeclaration($name));
    }

    public static function plainNames(): array
    {
        return [
            'eager' => ['eager', IslandStrategy::Eager],
            'visible' => ['visible', IslandStrategy::Visible],
            'idle' => ['idle', IslandStrategy::Idle],
            'interaction' => ['interaction', IslandStrategy::Interaction],
        ];
    }

    public function testSectionNeedsAName(): void
    {
        $this->assertSame(IslandStrategy::Section, IslandStrategy::tryFromDeclaration('section:wishlist'));
        $this->assertNull(IslandStrategy::tryFromDeclaration('section'));
        $this->assertNull(IslandStrategy::tryFromDeclaration('section:'));
        $this->assertNull(IslandStrategy::tryFromDeclaration('section:a b'));
    }

    public function testUnknownNamesAreRejected(): void
    {
        $this->assertNull(IslandStrategy::tryFromDeclaration('interacton'));
        $this->assertNull(IslandStrategy::tryFromDeclaration(''));
    }

    public function testOnlyEagerPreloadsChunks(): void
    {
        $preloading = array_filter(
            IslandStrategy::cases(),
            static fn (IslandStrategy $strategy): bool => $strategy->preloadsChunks()
        );

        $this->assertSame([IslandStrategy::Eager], array_values($preloading));
    }
}
