<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Dev;

final class ModuleCoverageMatrix
{
    public const string STATUS_COVERED = 'covered';
    public const string STATUS_ADOPTED = 'adopted';
    public const string STATUS_NATIVE_OBSIDIAN = 'native-obsidian';
    public const string STATUS_UNCOVERED = 'uncovered';

    public function build(
        array $storefrontModules,
        array $enabledCompatibleModules,
        ?array $allEnabledModules = null
    ): array {
        $enabledSet = [];
        if ($allEnabledModules !== null) {
            foreach ($allEnabledModules as $moduleName) {
                if (is_string($moduleName) && $moduleName !== '') {
                    $enabledSet[$moduleName] = true;
                }
            }
        } else {
            foreach ($storefrontModules as $moduleName) {
                if (is_string($moduleName) && $moduleName !== '') {
                    $enabledSet[$moduleName] = true;
                }
            }
            foreach (array_keys($enabledCompatibleModules) as $moduleName) {
                if (is_string($moduleName) && $moduleName !== '') {
                    $enabledSet[$moduleName] = true;
                }
            }
        }

        $nativeObsidian = [];
        $coveredBy = [];
        $adoptedBy = [];

        foreach ($enabledCompatibleModules as $providerName => $descriptor) {
            if (!is_string($providerName) || $providerName === '' || !isset($enabledSet[$providerName])) {
                continue;
            }
            $nativeObsidian[$providerName] = true;

            $covers = $descriptor['covers'] ?? $descriptor['data']['covers'] ?? [];
            if (is_array($covers)) {
                foreach ($covers as $target) {
                    if (is_string($target) && $target !== '' && isset($enabledSet[$target])) {
                        $coveredBy[$target][$providerName] = true;
                    }
                }
            }

            $adopts = $descriptor['adopts'] ?? $descriptor['data']['adopts'] ?? [];
            if (is_array($adopts)) {
                foreach ($adopts as $target) {
                    if (is_string($target) && $target !== '' && isset($enabledSet[$target])) {
                        $adoptedBy[$target][$providerName] = true;
                    }
                }
            }
        }

        $inventory = [];
        foreach ($storefrontModules as $moduleName) {
            if (is_string($moduleName) && $moduleName !== '' && isset($enabledSet[$moduleName])) {
                $inventory[$moduleName] = true;
            }
        }
        foreach (array_keys($nativeObsidian) as $moduleName) {
            $inventory[$moduleName] = true;
        }
        foreach (array_keys($coveredBy) as $moduleName) {
            $inventory[$moduleName] = true;
        }
        foreach (array_keys($adoptedBy) as $moduleName) {
            $inventory[$moduleName] = true;
        }

        $moduleNames = array_keys($inventory);
        sort($moduleNames);

        $counts = [
            self::STATUS_COVERED => 0,
            self::STATUS_ADOPTED => 0,
            self::STATUS_NATIVE_OBSIDIAN => 0,
            self::STATUS_UNCOVERED => 0,
        ];
        $entries = [];

        foreach ($moduleNames as $moduleName) {
            if (isset($nativeObsidian[$moduleName])) {
                $status = self::STATUS_NATIVE_OBSIDIAN;
                $providers = [];
            } elseif (isset($coveredBy[$moduleName])) {
                $status = self::STATUS_COVERED;
                $providers = array_keys($coveredBy[$moduleName]);
                sort($providers);
            } elseif (isset($adoptedBy[$moduleName])) {
                $status = self::STATUS_ADOPTED;
                $providers = array_keys($adoptedBy[$moduleName]);
                sort($providers);
            } else {
                $status = self::STATUS_UNCOVERED;
                $providers = [];
            }

            $counts[$status]++;
            $entries[] = [
                'module' => $moduleName,
                'status' => $status,
                'by' => $providers,
            ];
        }

        return [
            'entries' => $entries,
            'counts' => $counts,
        ];
    }
}
