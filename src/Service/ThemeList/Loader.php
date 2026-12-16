<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\ThemeList;

use DOMDocument;
use Generator;
use Magento\Framework\App\Area;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\DeploymentConfig\FileReader;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Config\Dom;
use Magento\Framework\Config\Dom\ValidationException;
use Magento\Framework\Config\ThemeFactory;
use Magento\Framework\Config\ValidationStateInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\DriverInterface;
use Magento\Framework\Module\ModuleList;
use Magento\Framework\View\Design\Theme\ThemePackageList;
use Magento\Framework\Xml\Parser;
use Magento\Framework\Xml\ParserFactory;
use Psr\Log\LoggerInterface;

class Loader extends \MageObsidian\ModernFrontend\Service\ModuleList\Loader
{
    public const string XML_SCHEMA_PATH = '/etc/xsd/mage_obsidian_theme_compatibility.xsd';
    private const string THEME_XML = '/theme.xml';

    public function __construct(
        ComponentRegistrarInterface $moduleRegistry,
        ModuleList $moduleList,
        DriverInterface $filesystemDriver,
        Parser $parser,
        ValidationStateInterface $validationState,
        ParserFactory $parserFactory,
        LoggerInterface $logger,
        protected readonly ThemePackageList $themePackageList,
        protected readonly ?ThemeFactory $themeConfigFactory = null,
        ?FileReader $configFileReader = null,
        ?DeploymentConfig $deploymentConfig = null,
    ) {
        parent::__construct(
            $moduleRegistry,
            $moduleList,
            $filesystemDriver,
            $parser,
            $validationState,
            $parserFactory,
            $logger,
            $configFileReader,
            $deploymentConfig
        );
    }

    /**
     * @throws LocalizedException
     * @throws FileSystemException
     */
    public function load(): array
    {
        $result = [];

        $schemaPath = $this->getSchemaPath();
        foreach ($this->getThemeConfigs() as list($themeCode, $parentThemeCode, $filePath, $contents)) {
            // Mirror the module loader: a malformed/invalid theme descriptor is
            // logged and skipped rather than aborting the whole contract.
            try {
                new Dom($contents, $this->validationState, schemaFile: $schemaPath);
                $parsed = $this->parser->loadXML($contents)->xmlToArray();
                $configNode = is_array($parsed['config'] ?? null) ? $parsed['config'] : [];
                $data = is_array($configNode['_value'] ?? null) ? $configNode['_value'] : $configNode;
                $result[$themeCode] = [
                    'code' => $themeCode,
                    'parent_code' => $parentThemeCode,
                    'data' => $data,
                    'path' => $filePath,
                ];
            } catch (ValidationException $e) {
                $this->logger->warning(sprintf(
                    'MageObsidian: skipping theme "%s" — invalid %s at %s: %s',
                    $themeCode,
                    self::XML_FILE_NAME,
                    $filePath,
                    $e->getMessage()
                ));
            }
        }

        return $result;
    }

    private function getThemeConfigs(): Generator
    {
        foreach ($this->themePackageList->getThemes() as $package) {
            if ($package->getArea() !== Area::AREA_FRONTEND) {
                continue;
            }
            $rootPath = $package->getPath();
            $filePath = $this->resolveDescriptorPath($rootPath);
            if ($filePath === null) {
                continue;
            }
            $themeCode = $package->getVendor() . '/' . $package->getName();
            yield [
                $themeCode,
                $this->parentOf($themeCode, $rootPath),
                $rootPath,
                $this->filesystemDriver->fileGetContents($filePath),
            ];
        }
    }

    private function parentOf(string $themeCode, string $rootPath): ?string
    {
        $themeXml = $rootPath . self::THEME_XML;
        $contents = $this->filesystemDriver->isExists($themeXml)
            ? (string)$this->filesystemDriver->fileGetContents($themeXml)
            : '';
        $document = self::parseThemeDocument($contents);
        if ($document === null) {
            throw new LocalizedException(__(
                'MageObsidian: the theme "%1" has no readable theme.xml at %2.',
                $themeCode,
                $themeXml
            ));
        }

        $themeNode = $document->getElementsByTagName('theme')->item(0);
        $parentNode = $themeNode?->getElementsByTagName('parent')->item(0);
        $parent = $parentNode !== null ? trim((string)$parentNode->nodeValue) : '';

        return $parent === '' ? null : $parent;
    }

    private static function parseThemeDocument(string $contents): ?DOMDocument
    {
        if (trim($contents) === '') {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->loadXML($contents);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded || $document->getElementsByTagName('theme')->length === 0) {
            return null;
        }

        return $document;
    }
}
