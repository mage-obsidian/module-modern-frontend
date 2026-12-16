<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Api;

interface EdgeCacheCapabilitiesInterface
{
    public function isEdgeCacheConfigured(): bool;

    public function isEdgeCacheActive(): bool;

    public function isBuiltinCacheConfigured(): bool;

    public function handlesVaryAtEdge(): bool;

    public function supportsEsi(): bool;

    public function supportsTagPurge(): bool;
}
