<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Plugin\View\Design\FileResolution\Fallback;

use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Plugin\View\Design\FileResolution\Fallback\StaticFilePlugin;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadFactory;
use Magento\Framework\Filesystem\Directory\WriteFactory;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\View\Design\Fallback\Rule\ModularSwitch;
use Magento\Framework\View\Design\Fallback\Rule\ModularSwitchFactory;
use Magento\Framework\View\Design\Fallback\Rule\Module;
use Magento\Framework\View\Design\Fallback\Rule\ModuleFactory;
use Magento\Framework\View\Design\Fallback\Rule\Simple;
use Magento\Framework\View\Design\Fallback\Rule\SimpleFactory;
use Magento\Framework\View\Design\Fallback\Rule\Theme;
use Magento\Framework\View\Design\Fallback\Rule\ThemeFactory;
use Magento\Framework\View\Design\Fallback\RulePool;
use Magento\Framework\View\Design\FileResolution\Fallback\Resolver\Simple as SimpleResolver;
use Magento\Framework\View\Design\FileResolution\Fallback\StaticFile;
use Magento\Framework\View\Design\ThemeInterface;
use PHPUnit\Framework\TestCase;

class StaticFilePluginTest extends TestCase
{
    private string $sandbox;
    private string $parentDir;
    private string $childDir;

    protected function setUp(): void
    {
        $base = dirname(__DIR__, 10) . '/.claude-tmp';
        if (!is_dir($base)) {
            mkdir($base, 0o775, true);
        }
        $this->sandbox = $base . '/static-fallback-' . bin2hex(random_bytes(6));
        $this->parentDir = $this->sandbox . '/app/design/frontend/Acme/base';
        $this->childDir = $this->sandbox . '/app/design/frontend/Acme/child';
        mkdir($this->parentDir . '/web/generated/.vite', 0o775, true);
        mkdir($this->parentDir . '/web/images', 0o775, true);
        mkdir($this->childDir . '/web', 0o775, true);
        mkdir($this->sandbox . '/lib/web', 0o775, true);

        file_put_contents($this->parentDir . '/web/generated/.vite/manifest.json', '{"entry":{"file":"entry.js"}}');
        file_put_contents($this->parentDir . '/web/generated/entry.js', 'export default 1;');
        file_put_contents($this->parentDir . '/web/images/logo.svg', '<svg/>');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->sandbox)) {
            exec('rm -rf ' . escapeshellarg($this->sandbox));
        }
    }

    public function testChildThemeDoesNotInheritParentGeneratedManifestOrChunks(): void
    {
        [$staticFile, $plugin, $childTheme] = $this->buildStack();

        $resolve = static fn(
            string $area,
            ThemeInterface $theme,
            ?string $locale,
            string $file,
            ?string $module = null
        ): string|bool => $staticFile->getFile($area, $theme, $locale, $file, $module);

        $this->assertFalse(
            $plugin->aroundGetFile($staticFile, $resolve, 'frontend', $childTheme, 'en_US', 'generated/.vite/manifest.json')
        );
        $this->assertFalse(
            $plugin->aroundGetFile($staticFile, $resolve, 'frontend', $childTheme, 'en_US', 'generated/entry.js')
        );
        $this->assertFalse(
            $plugin->aroundGetFile($staticFile, $resolve, 'frontend', $childTheme, 'en_US', 'web/generated/entry.js')
        );
    }

    public function testChildThemeResolvesItsOwnGeneratedFilesAndStillInheritsNonGeneratedAssets(): void
    {
        mkdir($this->childDir . '/web/generated/.vite', 0o775, true);
        file_put_contents($this->childDir . '/web/generated/.vite/manifest.json', '{"child":{"file":"child.js"}}');
        file_put_contents($this->childDir . '/web/generated/child.js', 'export default 2;');

        [$staticFile, $plugin, $childTheme] = $this->buildStack();

        $resolve = static fn(
            string $area,
            ThemeInterface $theme,
            ?string $locale,
            string $file,
            ?string $module = null
        ): string|bool => $staticFile->getFile($area, $theme, $locale, $file, $module);

        $this->assertSame(
            $this->childDir . '/web/generated/.vite/manifest.json',
            $plugin->aroundGetFile($staticFile, $resolve, 'frontend', $childTheme, 'en_US', 'generated/.vite/manifest.json')
        );
        $this->assertSame(
            $this->childDir . '/web/generated/child.js',
            $plugin->aroundGetFile($staticFile, $resolve, 'frontend', $childTheme, 'en_US', 'web/generated/child.js')
        );
        $this->assertSame(
            $this->parentDir . '/web/images/logo.svg',
            $plugin->aroundGetFile($staticFile, $resolve, 'frontend', $childTheme, 'en_US', 'images/logo.svg')
        );
    }

    public function testChildThemeRejectsSymlinkInsideGeneratedPointingToParentTheme(): void
    {
        mkdir($this->childDir . '/web/generated', 0o775, true);
        symlink($this->parentDir . '/web/generated/entry.js', $this->childDir . '/web/generated/entry.js');

        [$staticFile, $plugin, $childTheme] = $this->buildStack();

        $resolve = static fn(
            string $area,
            ThemeInterface $theme,
            ?string $locale,
            string $file,
            ?string $module = null
        ): string|bool => $staticFile->getFile($area, $theme, $locale, $file, $module);

        $this->assertFalse(
            $plugin->aroundGetFile($staticFile, $resolve, 'frontend', $childTheme, 'en_US', 'generated/entry.js')
        );
    }

    private function buildStack(): array
    {
        $themes = [
            'frontend/Acme/base' => $this->parentDir,
            'frontend/Acme/child' => $this->childDir,
        ];
        $registrar = new class ($themes) implements ComponentRegistrarInterface {
            public function __construct(private readonly array $themes)
            {
            }

            public function getPaths($type): array
            {
                return $type === ComponentRegistrar::THEME ? $this->themes : [];
            }

            public function getPath($type, $componentName): ?string
            {
                return $this->getPaths($type)[$componentName] ?? null;
            }
        };

        $driverPool = new DriverPool();
        $readFactory = new ReadFactory($driverPool);
        $filesystem = new Filesystem(
            new DirectoryList($this->sandbox),
            $readFactory,
            new WriteFactory($driverPool)
        );

        $simpleFactory = $this->createStub(SimpleFactory::class);
        $simpleFactory->method('create')->willReturnCallback(
            static fn(array $data): Simple => new Simple($data['pattern'], $data['optionalParams'] ?? [])
        );
        $themeFactory = $this->createStub(ThemeFactory::class);
        $themeFactory->method('create')->willReturnCallback(
            static fn(array $data): Theme => new Theme($data['rule'], $registrar)
        );
        $moduleFactory = $this->createStub(ModuleFactory::class);
        $moduleFactory->method('create')->willReturnCallback(
            static fn(array $data): Module => new Module($data['rule'], $registrar)
        );
        $modularSwitchFactory = $this->createStub(ModularSwitchFactory::class);
        $modularSwitchFactory->method('create')->willReturnCallback(
            static fn(array $data): ModularSwitch => new ModularSwitch($data['ruleNonModular'], $data['ruleModular'])
        );

        $rulePool = new RulePool($filesystem, $simpleFactory, $themeFactory, $moduleFactory, $modularSwitchFactory);
        $resolver = new SimpleResolver($readFactory, $rulePool);
        $staticFile = new StaticFile($resolver);

        $configManager = $this->createStub(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->willReturnCallback(
            static fn(string $code): bool => in_array($code, ['Acme/base', 'Acme/child'], true)
        );
        $configManager->method('get')->willReturn([
            'themes' => [
                'Acme/base' => ['src' => $this->parentDir, 'parent' => null],
                'Acme/child' => ['src' => $this->childDir, 'parent' => 'Acme/base'],
            ],
        ]);

        $parentTheme = $this->theme('frontend/Acme/base', null);
        $childTheme = $this->theme('frontend/Acme/child', $parentTheme);

        return [$staticFile, new StaticFilePlugin($configManager, $registrar), $childTheme];
    }

    private function theme(string $fullPath, ?ThemeInterface $parent): ThemeInterface
    {
        return new class ($fullPath, $parent) implements ThemeInterface {
            public function __construct(
                private readonly string $fullPath,
                private readonly ?ThemeInterface $parent
            ) {
            }

            public function getArea(): string
            {
                return explode('/', $this->fullPath, 2)[0];
            }

            public function getThemePath(): string
            {
                return explode('/', $this->fullPath, 2)[1] ?? $this->fullPath;
            }

            public function getFullPath(): string
            {
                return $this->fullPath;
            }

            public function getParentTheme(): ?ThemeInterface
            {
                return $this->parent;
            }

            public function getInheritedThemes(): array
            {
                $chain = $this->parent !== null ? $this->parent->getInheritedThemes() : [];
                $chain[] = $this;
                return $chain;
            }

            public function getCode(): string
            {
                return $this->getThemePath();
            }

            public function getType(): int
            {
                return 0;
            }

            public function isPhysical(): bool
            {
                return true;
            }

            public function getId(): int
            {
                return 1;
            }

            public function toArray(): array
            {
                return ['full_path' => $this->fullPath];
            }
        };
    }
}
