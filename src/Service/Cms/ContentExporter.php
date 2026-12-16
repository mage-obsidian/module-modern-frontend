<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Cms;

use Magento\Cms\Model\ResourceModel\Block\CollectionFactory as BlockCollectionFactory;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as PageCollectionFactory;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem\Driver\File;
use MageObsidian\ModernFrontend\Api\Data\ConfigInterface;
use MageObsidian\ModernFrontend\Service\Cms\Source\BlockContentSource;
use MageObsidian\ModernFrontend\Service\Cms\Source\PageContentSource;
use UnexpectedValueException;

/**
 * Writes CMS content to disk so Tailwind's scanner can see it.
 *
 * The scanner reads files; the content lives in a database, so classes an
 * author writes in a page or block are invisible to a build and end up missing
 * from the stylesheet. Exporting closes that gap for everything that exists
 * when the theme is built, and the class list it leaves behind is the baseline
 * the runtime measures against — anything authored later is the difference.
 *
 * The whole directory is rewritten on every run: it is derived from the
 * database, so a stale file for a deleted page would keep contributing classes
 * that nothing uses.
 */
class ContentExporter
{
    public const string PAGES_DIR = 'pages';
    public const string BLOCKS_DIR = 'blocks';
    public const string SKIP_FLAG = 'mage_obsidian_skip_css_scan';

    private const string EXTENSION = '.html';

    public function __construct(
        private readonly PageCollectionFactory $pageCollectionFactory,
        private readonly BlockCollectionFactory $blockCollectionFactory,
        private readonly DirectoryList $directoryList,
        private readonly File $fileDriver,
        private readonly array $ignoredClassPrefixes = [],
        private readonly array $sources = []
    ) {
    }

    public function export(): array
    {
        $root = $this->rootPath();
        if ($this->fileDriver->isExists($root)) {
            $this->fileDriver->deleteDirectory($root);
        }

        $written = ['pages' => 0, 'blocks' => 0, 'skipped' => 0];
        $candidates = [];

        foreach ($this->resolvedSources() as $dir => $source) {
            if (!array_key_exists($dir, $written)) {
                $written[$dir] = 0;
            }
            foreach ($source->extract() as $identifier => $content) {
                if ($content === null) {
                    $written['skipped']++;
                    continue;
                }
                $this->write($root . DIRECTORY_SEPARATOR . $dir, (string)$identifier, $content);
                $written[$dir]++;
                $candidates[] = ClassCandidates::extract($content, $this->ignoredClassPrefixes);
            }
        }

        $candidates = $candidates === [] ? [] : ClassCandidates::merge(...$candidates);
        $this->fileDriver->filePutContents(
            $this->candidatesPath(),
            json_encode($candidates, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        return $written + ['candidates' => $candidates];
    }

    public function collectCandidates(): array
    {
        $candidates = [];
        foreach ($this->resolvedSources() as $source) {
            foreach ($source->extract() as $content) {
                if ($content !== null) {
                    $candidates[] = ClassCandidates::extract($content, $this->ignoredClassPrefixes);
                }
            }
        }

        return $candidates === [] ? [] : ClassCandidates::merge(...$candidates);
    }

    /**
     * The class names the last export saw, or an empty list when there is none.
     *
     * @return string[]
     */
    public function readCandidates(): array
    {
        $path = $this->candidatesPath();
        if (!$this->fileDriver->isExists($path)) {
            return [];
        }

        $decoded = json_decode($this->fileDriver->fileGetContents($path), true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    public function rootPath(): string
    {
        return $this->directoryList->getPath(DirectoryList::VAR_DIR)
            . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ConfigInterface::CMS_CONTENT_PATH);
    }

    public function candidatesPath(): string
    {
        return $this->rootPath() . DIRECTORY_SEPARATOR . ConfigInterface::CMS_CANDIDATES_FILE;
    }

    private function resolvedSources(): array
    {
        if ($this->sources === []) {
            return [
                self::PAGES_DIR => new PageContentSource($this->pageCollectionFactory),
                self::BLOCKS_DIR => new BlockContentSource($this->blockCollectionFactory),
            ];
        }

        $resolved = [];
        foreach ($this->sources as $key => $source) {
            if (!$source instanceof ContentSourceInterface) {
                throw new UnexpectedValueException(sprintf(
                    'CMS content source "%s" must implement %s, %s given.',
                    is_string($key) ? $key : (string)$key,
                    ContentSourceInterface::class,
                    get_debug_type($source)
                ));
            }
            $name = trim(preg_replace('~[^A-Za-z0-9_-]+~', '-', (string)$key) ?? '', '-');
            $resolved[$name !== '' ? $name : 'source-' . count($resolved)] = $source;
        }

        return $resolved;
    }

    private function write(string $dir, string $identifier, string $content): void
    {
        if (!$this->fileDriver->isDirectory($dir)) {
            $this->fileDriver->createDirectory($dir);
        }
        $this->fileDriver->filePutContents(
            $dir . DIRECTORY_SEPARATOR . self::fileName($identifier) . self::EXTENSION,
            $content
        );
    }

    /**
     * An identifier is merchant-typed and can carry slashes and dots, so it is
     * flattened rather than trusted as a path. Flattening can collide —
     * `a/b` and `a-b` reduce to the same thing — and a collision would silently
     * drop one entity's classes from the scan, so the digest keeps them apart.
     */
    public static function fileName(string $identifier): string
    {
        $name = trim(preg_replace('~[^A-Za-z0-9_-]+~', '-', $identifier) ?? '', '-');

        return ($name === '' ? 'untitled' : $name) . '-' . substr(hash('xxh128', $identifier), 0, 8);
    }
}
