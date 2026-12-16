<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\Deploy;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\DriverInterface;
use Magento\Framework\Phrase;
use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Api\Data\ConfigInterface;

/**
 * Checks that the Vite bundle a theme built is the one sitting in `pub/static`.
 *
 * This exists because `setup:static-content:deploy` cannot be trusted to say so,
 * and it gets there two different ways.
 *
 * `Magento\Deploy\Process\Queue::process()` returns a `$returnStatus` that is
 * initialised to 0 and never reassigned, and a worker killed mid-flight is still
 * marked `STATE_COMPLETED` — its exit status only ever reaches the log, as info.
 * So a deploy whose workers die leaves packages half-published and still exits 0,
 * which is how a storefront ends up served without a single line of JavaScript.
 *
 * The quieter one is `Magento\Framework\App\View\Asset\Publisher::publish()`,
 * which returns early the moment the destination exists. A Luma theme never
 * notices: its CSS is written by the pre-processor pipeline, which rewrites. Vite
 * output is copied verbatim and most of its filenames are stable — the theme
 * stylesheet, every enhancer, every island — so a rebuild followed by a redeploy
 * republishes only the files that did not exist before, and serves yesterday's
 * bundle for the rest. Nothing fails; the storefront just stops matching its
 * source. That is why presence is not enough and size and mtime are compared too.
 *
 * Only MageObsidian themes are inspected: they are the ones whose assets this
 * module is responsible for producing.
 */
class ViteOutputVerifier
{
    private const AREA = 'frontend';

    private const WEB_PATH = 'web';

    private const MANIFEST_FILE = '.vite/manifest.json';

    public function __construct(
        private readonly ConfigManagerInterface $configManager,
        private readonly DirectoryList $directoryList,
        private readonly DriverInterface $driver,
        private readonly DeployTargets $targets
    ) {
    }

    /**
     * The deploy options are taken whole rather than a locale list: they carry
     * sentinels (`all`, `none`) and exclusion rules that decide which packages
     * were written at all, and checking paths the run never meant to produce
     * reports a healthy deploy as a broken one.
     *
     * @param array<string, mixed> $options
     * @return array<string, ViteOutputTarget> keyed by "<theme>@<locale>"
     */
    public function findOutdated(array $options): array
    {
        $locales = $this->targets->locales($options);
        if ($locales === []) {
            return [];
        }

        $staticRoot = $this->directoryList->getPath(DirectoryList::STATIC_VIEW);
        $outdated = [];

        foreach ($this->configManager->get()['themes'] ?? [] as $theme => $definition) {
            if (!$this->targets->includesTheme((string)$theme, $options)) {
                continue;
            }

            $source = $definition['src'] . '/' . self::WEB_PATH . '/' . ConfigInterface::GENERATED_PATH;
            if (!$this->driver->isDirectory($source)) {
                continue;
            }

            $built = $this->relativePaths($source);
            foreach ($locales as $locale) {
                $target = $staticRoot . '/' . self::AREA . '/' . $theme . '/' . $locale
                    . '/' . ConfigInterface::GENERATED_PATH;

                $files = array_values(array_filter(
                    $built,
                    fn (string $file): bool => $this->isOutdated($source . '/' . $file, $target . '/' . $file)
                ));

                if ($files !== []) {
                    $entry = new ViteOutputTarget((string)$theme, (string)$locale, $source, $target, $files);
                    $outdated[$entry->label()] = $entry;
                }
            }
        }

        return $outdated;
    }

    public function findTampered(array $options): array
    {
        $locales = $this->targets->locales($options);
        if ($locales === []) {
            return [];
        }

        $staticRoot = $this->directoryList->getPath(DirectoryList::STATIC_VIEW);
        $tampered = [];

        foreach ($this->configManager->get()['themes'] ?? [] as $theme => $definition) {
            if (!$this->targets->includesTheme((string)$theme, $options)) {
                continue;
            }

            $source = $definition['src'] . '/' . self::WEB_PATH . '/' . ConfigInterface::GENERATED_PATH;
            $hashes = $this->builtHashes($source);
            if ($hashes === []) {
                continue;
            }

            foreach ($locales as $locale) {
                $target = $staticRoot . '/' . self::AREA . '/' . $theme . '/' . $locale
                    . '/' . ConfigInterface::GENERATED_PATH;

                $files = array_keys(array_filter(
                    $hashes,
                    fn (string $hash, string $file): bool => $this->deployedHash($target . '/' . $file) !== $hash,
                    ARRAY_FILTER_USE_BOTH
                ));

                if ($files !== []) {
                    $entry = new ViteOutputTarget((string)$theme, (string)$locale, $source, $target, $files);
                    $tampered[$entry->label()] = $entry;
                }
            }
        }

        return $tampered;
    }

    private function builtHashes(string $source): array
    {
        $manifest = $source . '/' . self::MANIFEST_FILE;
        if (!$this->driver->isExists($manifest)) {
            return [];
        }

        $decoded = json_decode($this->driver->fileGetContents($manifest), true);
        $hashes = [];
        foreach (is_array($decoded) ? $decoded : [] as $entry) {
            if (is_array($entry) && is_string($entry['file'] ?? null) && is_string($entry['integrity'] ?? null)) {
                $hashes[$entry['file']] = $entry['integrity'];
            }
        }

        return $hashes;
    }

    private function deployedHash(string $path): ?string
    {
        if (!$this->driver->isExists($path)) {
            return null;
        }

        try {
            return 'sha384-' . base64_encode(hash('sha384', $this->driver->fileGetContents($path), true));
        } catch (FileSystemException) {
            return null;
        }
    }

    public function findUnbuilt(array $options): array
    {
        if ($this->targets->locales($options) === []) {
            return [];
        }

        $unbuilt = [];
        foreach ($this->configManager->get()['themes'] ?? [] as $theme => $definition) {
            if (!$this->targets->includesTheme((string)$theme, $options)) {
                continue;
            }
            $source = $definition['src'] . '/' . self::WEB_PATH . '/' . ConfigInterface::GENERATED_PATH;
            if (!$this->driver->isDirectory($source) || $this->relativePaths($source) === []) {
                $unbuilt[] = (string)$theme;
            }
        }

        return $unbuilt;
    }

    public function verifyManifests(array $options = []): array
    {
        $errors = [];

        foreach ($this->configManager->get()['themes'] ?? [] as $theme => $definition) {
            $themeCode = (string)$theme;
            if (!$this->targets->includesTheme($themeCode, $options)) {
                continue;
            }

            $src = is_string($definition['src'] ?? null) ? $definition['src'] : '';
            $generatedDir = $src !== ''
                ? $src . '/' . self::WEB_PATH . '/' . ConfigInterface::GENERATED_PATH
                : '';
            $themeErrors = $this->verifyThemeManifest($generatedDir);
            if ($themeErrors !== []) {
                $errors[$themeCode] = $themeErrors;
            }
        }

        return $errors;
    }

    public function assertValidPrebuilt(array $options = []): void
    {
        $errors = $this->verifyManifests($options);
        if ($errors === []) {
            return;
        }

        $parts = [];
        foreach ($errors as $theme => $missing) {
            $parts[] = sprintf('%s (%s)', $theme, implode(', ', $missing));
        }

        throw new LocalizedException(new Phrase(
            'MageObsidian Vite output verification failed for theme(s): %1',
            [implode('; ', $parts)]
        ));
    }

    private function verifyThemeManifest(string $generatedDir): array
    {
        if ($generatedDir === '' || !$this->driver->isDirectory($generatedDir)) {
            return [self::MANIFEST_FILE];
        }

        if (!$this->isConfinedFile($generatedDir, self::MANIFEST_FILE)) {
            return [self::MANIFEST_FILE];
        }

        $manifestPath = rtrim($generatedDir, '/') . '/' . self::MANIFEST_FILE;
        try {
            $raw = $this->driver->fileGetContents($manifestPath);
        } catch (FileSystemException) {
            return [self::MANIFEST_FILE];
        }

        $decodedObject = json_decode($raw);
        if (!($decodedObject instanceof \stdClass)) {
            return [self::MANIFEST_FILE . ' (invalid JSON object)'];
        }

        $manifest = json_decode($raw, true);
        if (!is_array($manifest) || $manifest === []) {
            return [self::MANIFEST_FILE . ' (empty manifest)'];
        }

        $visited = [];
        $missing = [];
        $queue = array_keys($manifest);

        while ($queue !== []) {
            $key = array_shift($queue);
            $keyString = (string)$key;
            if (isset($visited[$keyString])) {
                continue;
            }
            $visited[$keyString] = true;

            $entry = $manifest[$key] ?? null;
            if (!is_array($entry) || !is_string($entry['file'] ?? null) || trim($entry['file']) === '') {
                $missing[sprintf('%s (missing file entry)', $keyString)] = true;
                continue;
            }

            if (!$this->isConfinedFile($generatedDir, $entry['file'])) {
                $missing[$entry['file']] = true;
            }

            foreach (['css', 'assets'] as $assetField) {
                $list = $entry[$assetField] ?? [];
                if (!is_array($list)) {
                    $missing[sprintf('%s (invalid %s list)', $keyString, $assetField)] = true;
                    continue;
                }
                foreach ($list as $assetPath) {
                    if (!is_string($assetPath) || !$this->isConfinedFile($generatedDir, $assetPath)) {
                        $missing[is_string($assetPath) && $assetPath !== '' ? $assetPath : sprintf('%s (invalid %s entry)', $keyString, $assetField)] = true;
                    }
                }
            }

            foreach (['imports', 'dynamicImports'] as $edgeField) {
                $edges = $entry[$edgeField] ?? [];
                if (!is_array($edges)) {
                    $missing[sprintf('%s (invalid %s list)', $keyString, $edgeField)] = true;
                    continue;
                }
                foreach ($edges as $ref) {
                    if (!is_string($ref) || trim($ref) === '') {
                        $missing[sprintf('%s (invalid %s entry)', $keyString, $edgeField)] = true;
                        continue;
                    }
                    if (!self::isSafeRelativePath($ref)) {
                        $missing[$ref] = true;
                        continue;
                    }
                    if (array_key_exists($ref, $manifest)) {
                        if (!isset($visited[$ref])) {
                            $queue[] = $ref;
                        }
                    } elseif (!$this->isConfinedFile($generatedDir, $ref)) {
                        $missing[$ref] = true;
                    }
                }
            }
        }

        return array_keys($missing);
    }

    private static function isSafeRelativePath(string $relativePath): bool
    {
        if (
            $relativePath === ''
            || str_contains($relativePath, "\0")
            || str_contains($relativePath, '\\')
            || str_starts_with($relativePath, '/')
        ) {
            return false;
        }

        foreach (explode('/', $relativePath) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    private function isConfinedFile(string $baseDir, string $relativePath): bool
    {
        if (!self::isSafeRelativePath($relativePath)) {
            return false;
        }

        $candidate = rtrim($baseDir, '/') . '/' . $relativePath;
        if (!$this->driver->isExists($candidate) || $this->driver->isDirectory($candidate)) {
            return false;
        }

        if (is_dir($baseDir)) {
            $realBase = realpath($baseDir);
            $realCandidate = realpath($candidate);
            if ($realBase === false || $realCandidate === false) {
                return false;
            }
            $prefix = rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if (!str_starts_with($realCandidate, $prefix)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A published file is outdated when it is absent, when it is a different
     * size, or when the build wrote its source after it was published. Content
     * is deliberately not hashed: a theme publishes thousands of files per
     * locale and reading them all would cost more than the deploy itself.
     */
    private function isOutdated(string $source, string $target): bool
    {
        if (!$this->driver->isExists($target)) {
            return true;
        }

        try {
            $published = $this->driver->stat($target);
            $built = $this->driver->stat($source);
        } catch (FileSystemException) {
            // Unreadable is not proof of staleness, and republishing over a file
            // that cannot be stat'ed is unlikely to go better.
            return false;
        }

        return ($published['size'] ?? null) !== ($built['size'] ?? null)
            || (int)($published['mtime'] ?? 0) < (int)($built['mtime'] ?? 0);
    }

    /**
     * The listing includes the directories themselves; counting those as missing
     * assets inflates the total and fills the failure message with entries that
     * cannot be looked up.
     *
     * @return string[]
     */
    private function relativePaths(string $source): array
    {
        $prefix = rtrim($source, '/') . '/';
        $files = array_filter(
            $this->driver->readDirectoryRecursively($source),
            fn (string $path): bool => !$this->driver->isDirectory($path)
        );

        $relative = array_map(
            static fn (string $path): string => str_starts_with($path, $prefix)
                ? substr($path, strlen($prefix))
                : $path,
            $files
        );

        return array_values(array_filter($relative, static fn (string $path): bool => !self::isHidden($path)));
    }

    /**
     * Magento's deploy skips dot-files, and Vite writes its own manifest under
     * `.vite/`; expecting those in pub/static would fail every healthy deploy.
     */
    private static function isHidden(string $relative): bool
    {
        foreach (explode('/', $relative) as $segment) {
            if (str_starts_with($segment, '.')) {
                return true;
            }
        }

        return false;
    }
}
