<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\ModuleList;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Generator;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\DeploymentConfig\FileReader;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Config\File\ConfigFilePool;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\DriverInterface;
use Magento\Framework\Module\ModuleList;
use Magento\Framework\Xml\Parser;
use Magento\Framework\Xml\ParserFactory;
use Magento\Framework\Config\Dom;
use Magento\Framework\Config\Dom\ValidationException;
use Magento\Framework\Config\ValidationStateInterface;
use Magento\Framework\Phrase;
use Psr\Log\LoggerInterface;

class Loader
{
    public const string XML_FILE_NAME = 'mage_obsidian_compatibility.xml';
    public const string XML_FILE_PATH = '/etc/' . self::XML_FILE_NAME;
    public const string ROOT_XML_FILE_PATH = '/' . self::XML_FILE_NAME;
    public const string XML_SCHEMA_PATH = '/etc/xsd/mage_obsidian_compatibility.xsd';

    public function __construct(
        protected ComponentRegistrarInterface $moduleRegistry,
        protected ModuleList $moduleList,
        protected DriverInterface $filesystemDriver,
        protected Parser $parser,
        protected ValidationStateInterface $validationState,
        protected ParserFactory $parserFactory,
        protected LoggerInterface $logger,
        protected ?FileReader $configFileReader = null,
        protected ?DeploymentConfig $deploymentConfig = null
    ) {
    }

    /**
     * @throws LocalizedException
     * @throws FileSystemException
     */
    public function load(): array
    {
        $result = [];

        $schemaPath = $this->getSchemaPath();
        foreach ($this->getModuleConfigs() as list($moduleName, $filePath, $contents)) {
            // A single malformed or invalid descriptor must not take down the
            // whole contract: log it and skip that module so the rest still
            // load. A broken XSD (ValidationSchemaException) is our bug and is
            // left to propagate loudly.
            try {
                $dom = new Dom($contents, $this->validationState, schemaFile: $schemaPath);
                $parsed = $this->parseDescriptor($dom->getDom());
                $result[$moduleName] = [
                    'name' => $moduleName,
                    'data' => $parsed['data'],
                    'covers' => $parsed['covers'],
                    'adopts' => $parsed['adopts'],
                    'csp' => $parsed['csp'],
                    'path' => $filePath,
                ];
            } catch (ValidationException $e) {
                $this->logger->warning(sprintf(
                    'MageObsidian: skipping module "%s" — invalid %s at %s: %s',
                    $moduleName,
                    self::XML_FILE_NAME,
                    $filePath,
                    $e->getMessage()
                ));
            }
        }

        return $result;
    }

    private function getModuleConfigs(): Generator
    {
        foreach ($this->enabledModuleNames() as $moduleName) {
            $modulePath = $this->moduleRegistry->getPath(ComponentRegistrar::MODULE, $moduleName);
            if ($modulePath === null || $modulePath === '') {
                continue;
            }
            $filePath = $this->resolveDescriptorPath($modulePath);
            if ($filePath === null) {
                continue;
            }
            yield [$moduleName, $modulePath, $this->filesystemDriver->fileGetContents($filePath)];
        }
    }

    protected function resolveDescriptorPath(string $componentRoot): ?string
    {
        foreach ([self::XML_FILE_PATH, self::ROOT_XML_FILE_PATH] as $candidateSuffix) {
            $candidate = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $componentRoot . $candidateSuffix);
            if ($this->filesystemDriver->isExists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    protected function enabledModuleNames(): array
    {
        if ($this->configFileReader !== null) {
            $appConfig = $this->configFileReader->load(ConfigFilePool::APP_CONFIG);
            if (is_array($appConfig['modules'] ?? null)) {
                return self::filterEnabledModules($appConfig['modules']);
            }
        }

        if ($this->deploymentConfig !== null) {
            $modules = $this->deploymentConfig->getConfigData('modules') ?? $this->deploymentConfig->get('modules');
            if (is_array($modules)) {
                return self::filterEnabledModules($modules);
            }
        }

        return $this->moduleList->getNames();
    }

    private static function filterEnabledModules(array $modules): array
    {
        $enabled = [];
        foreach ($modules as $name => $status) {
            if ($status === 1) {
                $enabled[] = (string)$name;
            }
        }

        return $enabled;
    }

    /**
     * Get the XSD schema path for the module.
     *
     * @return string
     * @throws FileSystemException
     */
    protected function getSchemaPath(): string
    {
        $modulePath = $this->moduleRegistry->getPath(ComponentRegistrar::MODULE, 'MageObsidian_ModernFrontend');
        $schemaPath = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, "$modulePath" . $this::XML_SCHEMA_PATH);

        if (!$this->filesystemDriver->isExists($schemaPath)) {
            throw new FileSystemException(new Phrase('Schema file not found for module MageObsidian_ModernFrontend'));
        }

        return $schemaPath;
    }

    private function parseDescriptor(DOMDocument $document): array
    {
        $xpath = new DOMXPath($document);

        $features = [];
        $featureNodes = $xpath->query('/config/features/*');
        if ($featureNodes !== false) {
            foreach ($featureNodes as $node) {
                if ($node instanceof DOMElement) {
                    $features[$node->localName] = trim($node->textContent);
                }
            }
        }

        $covers = $this->extractAttributeValues($xpath, '/config/covers/module', 'name');
        $adopts = $this->extractAttributeValues($xpath, '/config/adopts', 'module');
        $cspHandles = $this->extractAttributeValues($xpath, '/config/csp/handle', 'name');

        $data = ['features' => $features];
        if ($covers !== []) {
            $data['covers'] = $covers;
        }
        if ($adopts !== []) {
            $data['adopts'] = $adopts;
        }
        if ($cspHandles !== []) {
            $data['csp'] = ['handles' => $cspHandles];
        }

        return [
            'data' => $data,
            'covers' => $covers,
            'adopts' => $adopts,
            'csp' => ['handles' => $cspHandles],
        ];
    }

    private function extractAttributeValues(DOMXPath $xpath, string $expression, string $attribute): array
    {
        $values = [];
        $nodes = $xpath->query($expression);
        if ($nodes === false) {
            return [];
        }

        foreach ($nodes as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            $value = trim($node->getAttribute($attribute));
            if ($value !== '') {
                $values[$value] = true;
            }
        }

        return array_keys($values);
    }
}
