<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Exception;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Throwable;

class ContractSourceMissingException extends LocalizedException
{
    public const string ERROR_CODE = 'CONTRACT_SOURCE_MISSING';

    public function __construct(
        Phrase $phrase,
        private readonly array $missingSources = [],
        ?\Exception $cause = null
    ) {
        parent::__construct($phrase, $cause);
    }

    public function getErrorCode(): string
    {
        return self::ERROR_CODE;
    }

    public function getMissingSources(): array
    {
        return $this->missingSources;
    }

    public static function fromMissingSources(array $missingSources, ?Throwable $cause = null): self
    {
        $entries = [];
        foreach ($missingSources as $component => $path) {
            $entries[] = sprintf('%s (%s)', $component, $path);
        }

        $previous = $cause instanceof \Exception ? $cause : null;

        return new self(
            new Phrase(
                '[%1] Declared MageObsidian frontend contract source directory does not exist: %2',
                [self::ERROR_CODE, implode(', ', $entries)]
            ),
            $missingSources,
            $previous
        );
    }
}
