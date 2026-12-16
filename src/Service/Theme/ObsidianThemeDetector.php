<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Theme;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Design\Theme\FlyweightFactory;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Model\ScopeInterface;
use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class ObsidianThemeDetector implements ResetAfterRequestInterface
{
    private array $storeMemo = [];

    public function __construct(
        private readonly DesignInterface $design,
        private readonly ConfigManagerInterface $configManager,
        private readonly LoggerInterface $logger,
        private readonly State $appState,
        private readonly FlyweightFactory $themes,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Whether the active design theme opted into the MageObsidian pipeline.
     *
     * Any failure degrades to "not Obsidian" so the native behaviour is
     * left in place rather than masked.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        try {
            $themeCode = $this->themeCode();
        } catch (Throwable $e) {
            $this->logFailure($e);
            return false;
        }

        return $this->isThemeObsidian($themeCode);
    }

    public function isThemeObsidian(string $code): bool
    {
        if ($code === '') {
            return false;
        }

        try {
            return $this->configManager->isThemeEnabled($code);
        } catch (Throwable $e) {
            $this->logFailure($e);
            return false;
        }
    }

    public function isStoreObsidian(int $storeId): bool
    {
        if (array_key_exists($storeId, $this->storeMemo)) {
            return $this->storeMemo[$storeId];
        }

        try {
            $themeId = trim((string)$this->scopeConfig->getValue(
                DesignInterface::XML_PATH_THEME_ID,
                ScopeInterface::SCOPE_STORE,
                $storeId
            ));
            if ($themeId === '') {
                return $this->storeMemo[$storeId] = false;
            }

            $code = (string)$this->themes->create($themeId, Area::AREA_FRONTEND)->getCode();

            return $this->storeMemo[$storeId] = ($code !== '' && $this->configManager->isThemeEnabled($code));
        } catch (Throwable $e) {
            $this->logFailure($e);
            return false;
        }
    }

    public function reset(): void
    {
        $this->storeMemo = [];
    }

    public function _resetState(): void
    {
        $this->reset();
    }

    private function themeCode(): string
    {
        $themeCode = (string)$this->design->getDesignTheme()->getCode();
        if ($themeCode !== '' || !$this->servesTheStorefront()) {
            return $themeCode;
        }

        $storeTheme = $this->design->getConfigurationDesignTheme(Area::AREA_FRONTEND);

        return $storeTheme ? (string)$this->themes->create($storeTheme, Area::AREA_FRONTEND)->getCode() : '';
    }

    private function servesTheStorefront(): bool
    {
        try {
            return $this->appState->getAreaCode() === Area::AREA_FRONTEND;
        } catch (LocalizedException) {
            return false;
        }
    }

    private function logFailure(Throwable $e): void
    {
        $this->logger->warning(
            'MageObsidian: could not resolve the active theme; '
            . 'leaving native behaviour in place: ' . $e->getMessage()
        );
    }
}
