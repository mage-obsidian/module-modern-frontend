<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Cache\Type\Layout as LayoutCache;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Asset\Repository;
use MageObsidian\ModernFrontend\Api\Data\ConfigInterface;
use MageObsidian\ModernFrontend\Model\Config\ConfigProvider;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the modulepreload set for a group of island components out of Vite's
 * build manifest (`<generated>/.vite/manifest.json`).
 *
 * Given each component's output chunk, it walks the manifest's static `imports`
 * graph transitively and returns the full closure of chunk files to preload, so
 * the serial import waterfall (component → customer-data → section-store →
 * store → pinia/vue) is fetched in parallel instead. The manifest is read from
 * the theme source (works in any deploy mode) and cached for the process; any
 * failure degrades to an empty set so the page never breaks over a perf hint.
 *
 * Returns output-relative chunk paths (not URLs) so the caller can turn them
 * into versioned URLs with its own resolver — this keeps the service free of a
 * dependency on ViteResolver (which depends on this one).
 */
class IslandManifest implements ResetAfterRequestInterface
{
    public const string CACHE_TAG = 'MAGE_OBSIDIAN_MANIFEST';

    public const string CACHE_KEY_PREFIX = 'MAGE_OBSIDIAN_VITE_MANIFEST_';

    private const MANIFEST_FILE = '.vite/manifest.json';

    private array $manifests = [];

    public function __construct(
        private readonly Repository $assetRepository,
        private readonly ConfigProvider $configProvider,
        private readonly File $fileDriver,
        private readonly LoggerInterface $logger,
        private readonly ?CacheInterface $cache = null,
        private readonly ?StateInterface $cacheState = null
    ) {
    }

    public function getCacheTags(): array
    {
        return [
            ConfigCache::CACHE_TAG,
            LayoutCache::CACHE_TAG,
            self::CACHE_TAG,
        ];
    }

    public function reset(): void
    {
        $this->manifests = [];
    }

    public function _resetState(): void
    {
        $this->reset();
    }

    /**
     * The given component chunks plus their transitive static dependency chunks,
     * deduplicated, as output-relative paths.
     *
     * @param string[] $componentFiles Output-relative chunk paths (manifest `file` values).
     *
     * @return string[]
     */
    public function getPreloadFiles(array $componentFiles): array
    {
        $manifest = $this->loadManifest();
        if (!$manifest || !$componentFiles) {
            return [];
        }

        return self::collectPreloadFiles($manifest, $componentFiles);
    }

    /**
     * Island names of every Vue component in this theme's build.
     *
     * Empty when the manifest is unavailable — under HMR there is no build to
     * read — so a caller listing components has to treat that as "unknown",
     * not as "none exist".
     *
     * @return string[]
     */
    public function getBuiltComponents(): array
    {
        return self::collectComponentNames($this->loadManifest());
    }

    public function getIntegrityMap(): array
    {
        return self::collectIntegrity($this->loadManifest());
    }

    public static function collectIntegrity(array $manifest): array
    {
        $integrity = [];
        foreach ($manifest as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $file = $entry['file'] ?? null;
            $hash = $entry['integrity'] ?? null;
            if (is_string($file) && is_string($hash) && str_ends_with($file, '.js')) {
                $integrity[$file] = $hash;
            }
        }

        return $integrity;
    }

    /**
     * The inverse of the name ViteResolver builds: an output chunk sitting at
     * `<Vendor_Module>/components/<path>.js` came from `Vendor_Module::<path>`,
     * and one owned by the theme has no vendor prefix at all. Pure: testable
     * without a Magento install.
     *
     * @param array<string, mixed> $manifest Decoded Vite manifest.
     *
     * @return string[]
     */
    public static function collectComponentNames(array $manifest): array
    {
        $pattern = '~^([^/]+)/' . preg_quote(ConfigInterface::VUE_COMPONENTS_PATH, '~') . '/(.+)\.js$~';

        $names = [];
        foreach ($manifest as $entry) {
            $file = is_array($entry) ? ($entry['file'] ?? null) : null;
            if (!is_string($file) || !preg_match($pattern, $file, $matches)) {
                continue;
            }
            $names[] = $matches[1] === ConfigInterface::THEME_FILES_PATH
                ? $matches[2]
                : $matches[1] . '::' . $matches[2];
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * Transitive closure of output chunk files reachable from the start chunks
     * through the manifest's static `imports` edges (including the start chunks
     * themselves). Pure: testable without a Magento install.
     *
     * @param array<string, mixed> $manifest Decoded Vite manifest.
     * @param string[] $startFiles Output-relative chunk paths to seed from.
     *
     * @return string[]
     */
    public static function collectPreloadFiles(array $manifest, array $startFiles): array
    {
        $keyByFile = [];
        foreach ($manifest as $key => $entry) {
            if (is_array($entry) && isset($entry['file']) && is_string($entry['file'])) {
                $keyByFile[$entry['file']] = $key;
            }
        }

        $stack = [];
        foreach ($startFiles as $file) {
            $file = self::ensureJsExtension($file);
            if (isset($keyByFile[$file])) {
                $stack[] = $keyByFile[$file];
            }
        }

        $files = [];
        $visited = [];
        while ($stack) {
            $key = array_pop($stack);
            if (isset($visited[$key])) {
                continue;
            }
            $visited[$key] = true;

            $entry = $manifest[$key] ?? null;
            if (!is_array($entry)) {
                continue;
            }
            if (isset($entry['file']) && is_string($entry['file'])) {
                $files[$entry['file']] = true;
            }
            foreach (($entry['imports'] ?? []) as $import) {
                if (is_string($import) && !isset($visited[$import])) {
                    $stack[] = $import;
                }
            }
        }

        return array_keys($files);
    }

    /**
     * Decoded manifest, or an empty array when unavailable. Cached for the
     * process. Skipped under HMR, where assets come from the dev server and no
     * build manifest exists.
     *
     * @return array<string, mixed>
     */
    private function loadManifest(): array
    {
        if ($this->configProvider->isHmrEnabled()) {
            return [];
        }

        try {
            $fileId = $this->configProvider->getViteGeneratedPath() . '/' . self::MANIFEST_FILE;
            $source = (string)$this->assetRepository->createAsset($fileId)->getSourceFile();
            if ($source === '') {
                return [];
            }

            if (array_key_exists($source, $this->manifests)) {
                return $this->manifests[$source];
            }

            if (!$this->fileDriver->isExists($source)) {
                return $this->manifests[$source] = [];
            }

            $cacheKey = $this->buildCacheKey($source);
            $cached = $this->loadFromCache($cacheKey);
            if ($cached !== null) {
                return $this->manifests[$source] = $cached;
            }

            $decoded = json_decode($this->fileDriver->fileGetContents($source), true);
            $manifest = is_array($decoded) ? $decoded : [];
            $this->saveToCache($cacheKey, $manifest);

            return $this->manifests[$source] = $manifest;
        } catch (Throwable $e) {
            $this->logger->warning(
                'MageObsidian: could not read the Vite manifest for island modulepreload: ' . $e->getMessage()
            );

            return [];
        }
    }

    private function buildCacheKey(string $source): string
    {
        $mtime = 0;
        try {
            $stat = $this->fileDriver->stat($source);
            if (isset($stat['mtime'])) {
                $mtime = (int)$stat['mtime'];
            }
        } catch (Throwable) {
        }

        return self::CACHE_KEY_PREFIX . hash('sha256', $source . '|' . $mtime);
    }

    private function isCacheEnabled(): bool
    {
        if ($this->cache === null) {
            return false;
        }

        return $this->cacheState === null || $this->cacheState->isEnabled(ConfigCache::TYPE_IDENTIFIER);
    }

    private function loadFromCache(string $cacheKey): ?array
    {
        if (!$this->isCacheEnabled() || $this->cache === null) {
            return null;
        }

        try {
            $raw = (string)$this->cache->load($cacheKey);
            if ($raw === '') {
                return null;
            }

            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function saveToCache(string $cacheKey, array $manifest): void
    {
        if (!$this->isCacheEnabled() || $this->cache === null) {
            return;
        }

        try {
            $this->cache->save(
                json_encode($manifest, JSON_THROW_ON_ERROR),
                $cacheKey,
                $this->getCacheTags()
            );
        } catch (Throwable) {
        }
    }

    private static function ensureJsExtension(string $file): string
    {
        return pathinfo($file, PATHINFO_EXTENSION) ? $file : $file . '.js';
    }
}
