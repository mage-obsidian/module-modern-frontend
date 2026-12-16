<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\CustomerData;

use Magento\Customer\CustomerData\SectionPool;
use Magento\Customer\CustomerData\SectionPoolInterface;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;

class FilterObsidianSections
{
    private readonly array $excludedSections;

    public function __construct(
        private readonly ObsidianThemeDetector $themeDetector,
        array $obsidianOnlySections = []
    ) {
        $this->excludedSections = self::normalizeExcludedSections($obsidianOnlySections);
    }

    public function aroundGetSectionsData(
        SectionPoolInterface $subject,
        callable $proceed,
        ?array $sectionNames = null,
        $forceNewTimestamp = false
    ): array {
        if ($this->excludedSections === [] || $this->themeDetector->isActive()) {
            return $proceed($sectionNames, $forceNewTimestamp);
        }

        if ($sectionNames === null || $sectionNames === []) {
            if ($subject instanceof SectionPool) {
                $filtered = $this->filterNames($subject->getSectionNames());

                return $filtered === [] ? [] : $proceed($filtered, $forceNewTimestamp);
            }

            return array_diff_key($proceed($sectionNames, $forceNewTimestamp), $this->excludedSections);
        }

        $filtered = $this->filterNames($sectionNames);

        return $filtered === [] ? [] : $proceed($filtered, $forceNewTimestamp);
    }

    public function afterGetSectionNames(SectionPoolInterface $subject, array $result): array
    {
        if ($this->excludedSections === [] || $this->themeDetector->isActive()) {
            return $result;
        }

        return $this->filterNames($result);
    }

    private function filterNames(array $sectionNames): array
    {
        return array_values(array_filter(
            $sectionNames,
            fn (mixed $name): bool => is_string($name) && !isset($this->excludedSections[$name])
        ));
    }

    private static function normalizeExcludedSections(array $sections): array
    {
        $excluded = [];
        foreach ($sections as $key => $value) {
            if (is_string($value) && $value !== '') {
                $excluded[$value] = true;
            } elseif (is_string($key) && $key !== '' && (bool)$value) {
                $excluded[$key] = true;
            }
        }

        return $excluded;
    }
}
