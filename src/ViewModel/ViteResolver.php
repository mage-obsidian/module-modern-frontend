<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\ViewModel;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Locale\ResolverInterface as LocaleResolver;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use MageObsidian\ModernFrontend\Api\Data\ConfigInterface;
use MageObsidian\ModernFrontend\Model\Config\ConfigProvider;
use MageObsidian\ModernFrontend\Model\Island\IslandStrategy;
use MageObsidian\ModernFrontend\Service\Csp\PaymentPages;
use MageObsidian\ModernFrontend\Service\EagerIslandRegistry;
use MageObsidian\ModernFrontend\Service\IslandManifest;
use MageObsidian\ModernFrontend\Service\Url\OriginExtractor;
use MageObsidian\ModernFrontend\Service\Vue\PropsEncoder;
use MageObsidian\ModernFrontend\Service\Vue\WhitespaceCondenser;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

class ViteResolver implements ArgumentInterface
{
    /**
     * Page-level island bootstrap, shipped as a module web asset. Discovers and
     * mounts the markers emitted by {@see self::renderVueComponent()}.
     */
    private const ISLANDS_RUNTIME_NAME = 'MageObsidian_ModernFrontend::js/islands';

    /**
     * Magento's native per-locale JS dictionary, materialized at
     * pub/static/<area>/<theme>/<locale>/js-translation.json during deploy.
     */
    private const JS_TRANSLATION_FILE = 'js-translation.json';

    public const string ICON_SET_OUTLINE = 'outline';

    public const string ICON_SET_SOLID = 'solid';

    private const array ICON_VARIANTS = [
        '16' => [self::ICON_SET_SOLID],
        '20' => [self::ICON_SET_SOLID],
        '24' => [self::ICON_SET_OUTLINE, self::ICON_SET_SOLID],
    ];

    private const string ICON_NAME_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*(?:\.svg)?$/';

    private const string ICON_ASSET_PREFIX = 'MageObsidian_ModernFrontend::assets/@heroicons/';

    /** Any icon that exists; only its resolved URL's directory is used. */
    private const string ICON_PROBE = '24/solid/x-mark.svg';

    private const array ALLOWED_SVG_ELEMENTS = [
        'circle',
        'ellipse',
        'g',
        'line',
        'path',
        'polygon',
        'polyline',
        'rect',
    ];

    /**
     * ViteResolver constructor.
     *
     * @param Repository $assetRepository
     * @param RequestInterface $request
     * @param ConfigProvider $configProvider
     * @param LocaleResolver $localeResolver
     * @param EagerIslandRegistry $eagerIslandRegistry
     * @param IslandManifest $islandManifest
     * @param PaymentPages $paymentPages
     */
    public function __construct(
        private readonly Repository $assetRepository,
        private readonly RequestInterface $request,
        private readonly ConfigProvider $configProvider,
        private readonly LocaleResolver $localeResolver,
        private readonly EagerIslandRegistry $eagerIslandRegistry,
        private readonly IslandManifest $islandManifest,
        private readonly PaymentPages $paymentPages,
        private readonly LoggerInterface $logger,
        private readonly ?UrlInterface $urlBuilder = null
    ) {
    }

    public function getIntegrityAttributes(string $path): array
    {
        if (!$this->isPaymentPage()) {
            return [];
        }

        $hash = $this->islandManifest->getIntegrityMap()[$this->withJsExtension($this->buildFilePath($path))] ?? null;

        return $hash === null ? [] : ['integrity' => $hash, 'crossorigin' => 'anonymous'];
    }

    public function getIslandsRuntimeIntegrityAttributes(): array
    {
        return $this->getIntegrityAttributes(self::ISLANDS_RUNTIME_NAME);
    }

    public function getImportMapIntegrity(): array
    {
        if (!$this->isPaymentPage()) {
            return [];
        }

        $integrity = [];
        foreach ($this->islandManifest->getIntegrityMap() as $file => $hash) {
            $integrity[$this->getViteFileUrl($file)] = $hash;
        }

        return $integrity;
    }

    public function getImportMap(): array
    {
        $map = ['imports' => ['vue' => $this->getViewLibFileUrl('vue')]];
        $integrity = $this->getImportMapIntegrity();

        return $integrity === [] ? $map : $map + ['integrity' => $integrity];
    }

    private function isPaymentPage(): bool
    {
        return $this->request instanceof Http
            && $this->paymentPages->isPaymentPage($this->request->getFullActionName());
    }

    private function buildFilePath(string $path): string
    {
        return str_contains($path, '::') ? $this->buildRelativePath($path) : $path;
    }

    private function withJsExtension(string $path): string
    {
        return pathinfo($path, PATHINFO_EXTENSION) ? $path : $path . '.js';
    }

    /**
     * Retrieve url of a view file
     *
     * @param string $fileId
     * @param array $params
     *
     * @return string
     */
    public function getViewFileUrl(string $fileId, array $params = []): string
    {
        $params = array_merge(['_secure' => $this->request->isSecure()], $params);
        return $this->assetRepository->getUrlWithParams($fileId, $params);
    }

    /**
     * Get the full URL for a file generated by Vite.
     *
     * @param string $path Path relative to the Vite generated folder.
     *
     * @return string Full file URL.
     * @throws RuntimeException If Vite path is not configured.
     */
    public function getViteFileUrl(string $path): string
    {
        $vitePath = $this->configProvider->getViteGeneratedPath();
        if (!$vitePath) {
            throw new RuntimeException('Vite generated path is not configured.');
        }
        if (!pathinfo($path, PATHINFO_EXTENSION)) {
            $path .= '.js';
        }
        // The framework interpolates the deployed-version segment verbatim, so a
        // stray newline in pub/static/deployed_version.txt leaks into the URL.
        // HTML href/src tolerate the whitespace, but the JSON importmap that
        // consumes these URLs does not — strip it so every Vite URL stays valid.
        return (string)preg_replace('/\s+/', '', $this->getViewFileUrl("{$vitePath}/{$path}"));
    }

    /**
     * Get the full URL for a library file.
     *
     * @param string $path Path relative to the library folder.
     *
     * @return string Full file URL.
     */
    public function getViewLibFileUrl(string $path): string
    {
        return $this->getViteFileUrl(ConfigInterface::LIB_PATH . '/' . $path);
    }

    /**
     * Resolve the file path by its name.
     *
     * @param string $name Format: "Vendor::Path" or "Path".
     * @param string|null $defaultStart Default start path if not specified in $name.
     *
     * @return string Full resolved file URL.
     * @throws InvalidArgumentException If the name is empty.
     */
    public function resolvePathByName(string $name, ?string $defaultStart = null): string
    {
        return $this->getViteFileUrl($this->buildRelativePath($name, $defaultStart));
    }

    /**
     * Build the build-output-relative path for a "Vendor::Path" name.
     *
     * This is the path before it is turned into a URL — i.e. the manifest `file`
     * key for that asset.
     *
     * @param string $name Format: "Vendor::Path" or "Path".
     * @param string|null $defaultStart Default start path if not specified in $name.
     *
     * @return string Path relative to the Vite generated folder, e.g. "Vendor/components/Card".
     * @throws InvalidArgumentException If the name is empty.
     */
    /**
     * The island marker's chunk path for a "Vendor::Path" component name, i.e. the
     * tail of the `data-component` URL a stylesheet can match on.
     *
     * @param string $name
     *
     * @return string
     */
    public function getComponentFile(string $name): string
    {
        return $this->buildRelativePath($name, ConfigInterface::VUE_COMPONENTS_PATH) . '.js';
    }

    private function buildRelativePath(string $name, ?string $defaultStart = null): string
    {
        if (empty($name)) {
            throw new InvalidArgumentException('The component name cannot be empty.');
        }

        $nameParts = explode('::', $name);
        $vendor = count($nameParts) === 2 ? $nameParts[0] : ConfigInterface::THEME_FILES_PATH;
        $path = count($nameParts) === 2 ? $nameParts[1] : $nameParts[0];

        if ($defaultStart && !str_starts_with($path, "{$defaultStart}/")) {
            $path = "{$defaultStart}/{$path}";
        }

        return "{$vendor}/{$path}";
    }

    /**
     * Resolve the path for a component by its name.
     *
     * @param string $name Component name in the format "Vendor::Component".
     */
    public function resolveComponentPath(string $name): string
    {
        return $this->resolvePathByName($name, ConfigInterface::VUE_COMPONENTS_PATH);
    }

    /**
     * Emit an island marker for a Vue component.
     *
     * Instead of an inline mount script per call, this renders a marker that the
     * page-level bootstrap ({@see self::getIslandsRuntimeUrl()}) discovers and
     * mounts — by default lazily, when the marker enters the viewport, so
     * below-the-fold components cost nothing until scrolled to. The Vue runtime
     * and i18n plugin load once per page and are shared.
     *
     * With `$hydrate`, `$serverHtml` is the island's initial state and Vue adopts
     * it in place; without it, a placeholder Vue replaces on mount.
     *
     * @param string $componentName Component name in the format "Vendor::Component".
     * @param array $props Properties to pass to the Vue component.
     * @param bool|string $eager `true` mounts immediately, `false` on viewport entry; a string
     *     names a strategy: `eager`, `visible`, `idle`, `interaction` or `section:<name>`.
     * @param string $serverHtml Server-rendered markup to paint inside the marker.
     * @param bool $hydrate Whether that markup is the component's initial state.
     *
     * @return string The island marker markup.
     */
    public function renderVueComponent(
        string $componentName,
        array $props = [],
        bool|string $eager = false,
        string $serverHtml = '',
        bool $hydrate = false
    ): string {
        $relativePath = $this->buildRelativePath($componentName, ConfigInterface::VUE_COMPONENTS_PATH);
        $componentUrl = $this->getViteFileUrl($relativePath);

        // Fails loudly instead of emitting a broken attribute when props are not
        // JSON-encodable.
        $propsAttr = PropsEncoder::encodeAttribute($componentName, $props);
        $componentAttr = htmlspecialchars($componentUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $declared = IslandStrategy::tryFromDeclaration($eager);
        $strategy = htmlspecialchars(
            is_bool($eager) ? $declared->value : $eager,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        // Eager islands mount synchronously at bootstrap. Emit modulepreload for
        // this island's dependency chunks right here, so the browser fetches the
        // whole graph in parallel instead of walking it one round-trip at a time
        // once the bootstrap dynamically imports the component. Emitting per
        // marker (deduplicated across the request) covers islands rendered after
        // the bootstrap block too — e.g. body-end drawers/toasts.
        $preload = $declared?->preloadsChunks() ? $this->renderEagerPreload($relativePath . '.js') : '';

        $serverHtml = WhitespaceCondenser::condense($serverHtml);
        $hydrateAttr = $hydrate && $serverHtml !== '' ? ' data-hydrate' : '';

        return $preload . <<<HTML
            <div data-mage-island data-component="$componentAttr" data-props="$propsAttr" data-strategy="$strategy"$hydrateAttr>$serverHtml</div>
            HTML;
    }

    /**
     * Render the `<link rel="modulepreload">` hints for an eager island's chunk
     * and its transitive static dependencies, skipping any already emitted this
     * request.
     *
     * @param string $componentFile Output-relative chunk path of the island.
     */
    private function renderEagerPreload(string $componentFile): string
    {
        if (!$this->configProvider->isIslandPreloadEnabled()) {
            return '';
        }

        $urlFiles = [];
        foreach ($this->islandManifest->getPreloadFiles([$componentFile]) as $file) {
            $urlFiles[$this->getViteFileUrl($file)] = $file;
        }

        $html = '';
        foreach ($this->eagerIslandRegistry->take(array_keys($urlFiles)) as $url) {
            $href = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $integrity = $this->renderIntegrityAttributes($urlFiles[$url]);
            $html .= "<link rel=\"modulepreload\" href=\"{$href}\"{$integrity} fetchpriority=\"low\"/>";
        }

        return $html;
    }

    private function renderIntegrityAttributes(string $file): string
    {
        $html = '';
        foreach ($this->getIntegrityAttributes($file) as $name => $value) {
            $html .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }

        return $html;
    }

    /**
     * URL of the page-level island bootstrap (loaded once via Block\IslandsRuntime).
     *
     * @return string Full file URL.
     */
    public function getIslandsRuntimeUrl(): string
    {
        return $this->resolvePathByName(self::ISLANDS_RUNTIME_NAME);
    }

    /**
     * Runtime i18n config consumed by the JS translation layer.
     *
     * Exposes the active locale and the URL of Magento's native per-locale
     * `js-translation.json` so the Vue layer can fetch the same dictionary the
     * rest of the storefront uses. Published to the page as
     * `window.__MAGE_OBSIDIAN_I18N__`.
     *
     * @return array{locale: string, dictionaryUrl: string}
     */
    public function getI18nRuntimeConfig(): array
    {
        return [
            'locale' => $this->localeResolver->getLocale(),
            'dictionaryUrl' => $this->getViewFileUrl(self::JS_TRANSLATION_FILE),
        ];
    }

    /**
     * Get the configuration provider.
     *
     * @return ConfigProvider Configuration provider.
     */
    public function getConfigProvider(): ConfigProvider
    {
        return $this->configProvider;
    }

    /**
     * Render a Heroicons SVG.
     *
     * `$class` exists for islands: an icon inside markup Vue adopts has to carry
     * the classes the component would have put on it, because Vue reports a class
     * difference but keeps the server's node — the class would silently never land.
     *
     * @param string $iconName Icon name.
     * @param string $iconSet Icon set (solid, outline).
     * @param string $size Icon size (16, 20, 24).
     * @param string $class Classes for the `<svg>`.
     * @param bool $inline Embed the paths instead of referencing the sprite.
     *
     * @return string
     */
    public function getHeroIcon(
        string $iconName,
        string $iconSet = self::ICON_SET_SOLID,
        string $size = '24',
        string $class = '',
        bool $inline = false,
    ): string {
        $problem = $this->iconProblem($iconName, $iconSet, $size);
        if ($problem !== null) {
            $this->logger->warning('MageObsidian: hero icon not rendered: ' . $problem);

            return '';
        }
        if (!str_ends_with($iconName, '.svg')) {
            $iconName .= '.svg';
        }
        $relativeIcon = "{$size}/{$iconSet}/{$iconName}";

        $paint = $iconSet === self::ICON_SET_OUTLINE
            ? 'fill="none" stroke="currentColor" stroke-width="1.5"'
            : 'fill="currentColor"';
        $classAttr = $class === ''
            ? ''
            : ' class="' . htmlspecialchars($class, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';

        if ($inline || $this->isStaticCrossOrigin()) {
            $inlineBody = $this->resolveInlineIconBody($relativeIcon);
            if ($inlineBody !== null) {
                return sprintf(
                    '<svg width="%1$s" height="%1$s" viewBox="0 0 %1$s %1$s" %2$s '
                        . 'xmlns="http://www.w3.org/2000/svg" aria-hidden="true"%3$s>%4$s</svg>',
                    $size,
                    $paint,
                    $classAttr,
                    $inlineBody
                );
            }
        }

        $url = $this->getIconBaseUrl() . $relativeIcon;

        // No indentation or line breaks: an icon inside an island's server
        // markup is hydrated against a component that renders none, and the
        // whitespace alone is enough for Vue to reject the subtree.
        return sprintf(
            '<svg width="%1$s" height="%1$s" viewBox="0 0 %1$s %1$s" %2$s '
                . 'xmlns="http://www.w3.org/2000/svg" aria-hidden="true"%3$s><use href="%4$s#icon"></use></svg>',
            $size,
            $paint,
            $classAttr,
            $url
        );
    }

    private function iconProblem(string $iconName, string $iconSet, string $size): ?string
    {
        if (!isset(self::ICON_VARIANTS[$size])) {
            return sprintf('unsupported size "%s".', $size);
        }
        if (!in_array($iconSet, self::ICON_VARIANTS[$size], true)) {
            return sprintf('the "%s" set has no %s px icons.', $iconSet, $size);
        }
        if (preg_match(self::ICON_NAME_PATTERN, $iconName) !== 1) {
            return sprintf('invalid icon name "%s".', $iconName);
        }

        return null;
    }

    /**
     * Base URL the icon set is served from, so the Vue `Icon` component builds
     * the same `<use href>` this does and an island carrying icons can hydrate.
     *
     * @return string
     */
    public function getIconBaseUrl(): string
    {
        if ($this->isStaticCrossOrigin()) {
            return $this->getSameOriginIconBaseUrl();
        }

        return $this->rawIconBaseUrl();
    }

    public function isStaticCrossOrigin(): bool
    {
        return OriginExtractor::areCrossOrigin($this->resolveBaseStaticUrl(), $this->resolveBaseWebUrl());
    }

    public function getSameOriginIconBaseUrl(): string
    {
        $raw = $this->rawIconBaseUrl();
        if (!$this->isStaticCrossOrigin()) {
            return $raw;
        }

        $webBase = rtrim($this->resolveBaseWebUrl(), '/');
        $staticBase = rtrim($this->resolveBaseStaticUrl(), '/');
        if ($staticBase !== '' && str_starts_with($raw, $staticBase . '/')) {
            $relative = ltrim(substr($raw, strlen($staticBase) + 1), '/');
            $prefix = str_starts_with($relative, 'static/') ? '' : 'static/';

            return ($webBase !== '' ? $webBase : '') . '/' . $prefix . $relative;
        }

        $path = (string)parse_url($raw, PHP_URL_PATH);
        $webOrigin = OriginExtractor::extract($webBase);
        if ($path !== '' && $webOrigin !== null) {
            $normalizedPath = '/' . ltrim($path, '/');
            if (!str_starts_with($normalizedPath, '/static/')) {
                $normalizedPath = '/static' . $normalizedPath;
            }

            return $webOrigin . $normalizedPath;
        }

        return $raw;
    }

    private function rawIconBaseUrl(): string
    {
        $probe = self::ICON_ASSET_PREFIX . self::ICON_PROBE;

        return substr($this->getViewFileUrl($probe), 0, -strlen(self::ICON_PROBE));
    }

    private function resolveBaseWebUrl(): string
    {
        if ($this->urlBuilder !== null) {
            try {
                $url = (string)$this->urlBuilder->getBaseUrl(['_type' => UrlInterface::URL_TYPE_WEB]);
                if ($url !== '') {
                    return $url;
                }
            } catch (Throwable) {
            }
        }

        if ($this->request instanceof Http) {
            $host = trim((string)$this->request->getHttpHost());
            if ($host !== '') {
                $scheme = $this->request->isSecure() ? 'https' : 'http';

                return "{$scheme}://{$host}/";
            }
        }

        return '';
    }

    private function resolveBaseStaticUrl(): string
    {
        if ($this->urlBuilder !== null) {
            try {
                $url = (string)$this->urlBuilder->getBaseUrl(['_type' => UrlInterface::URL_TYPE_STATIC]);
                if ($url !== '') {
                    return $url;
                }
            } catch (Throwable) {
            }
        }

        return $this->rawIconBaseUrl();
    }

    private function resolveInlineIconBody(string $relativeIcon): ?string
    {
        $sourceFile = $this->resolveIconSourceFile($relativeIcon);
        if ($sourceFile === null) {
            return null;
        }

        $svgContent = @file_get_contents($sourceFile);
        if (!is_string($svgContent) || trim($svgContent) === '') {
            return null;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        if (!@$dom->loadXML($svgContent, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }

        $root = $dom->documentElement;
        if (!$root instanceof DOMElement || strtolower($root->localName) !== 'svg') {
            return null;
        }

        $body = '';
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $body .= $this->serializeAllowedSvgElement($dom, $child);
            }
        }

        return $body !== '' ? $body : null;
    }

    private function serializeAllowedSvgElement(DOMDocument $dom, DOMElement $element): string
    {
        $tag = strtolower($element->localName);
        if (!in_array($tag, self::ALLOWED_SVG_ELEMENTS, true)) {
            return '';
        }

        $clean = $dom->createElement($tag);
        if ($element->hasAttributes()) {
            foreach ($element->attributes as $attr) {
                $attrName = strtolower($attr->nodeName);
                if (str_starts_with($attrName, 'on')) {
                    continue;
                }
                $clean->setAttribute($attr->nodeName, (string)preg_replace('/\s+/', ' ', trim($attr->nodeValue ?? '')));
            }
        }

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $serializedChild = $this->serializeAllowedSvgElement($dom, $child);
                if ($serializedChild !== '') {
                    $fragment = $dom->createDocumentFragment();
                    if ($fragment->appendXML($serializedChild)) {
                        $clean->appendChild($fragment);
                    }
                }
            }
        }

        $xml = $dom->saveXML($clean);

        return is_string($xml) ? (string)preg_replace('/>\s+</', '><', trim($xml)) : '';
    }

    private function resolveIconSourceFile(string $relativeIcon): ?string
    {
        try {
            $asset = $this->assetRepository->createAsset(self::ICON_ASSET_PREFIX . $relativeIcon);
            $source = (string)$asset->getSourceFile();
            if ($source !== '' && is_file($source)) {
                return $source;
            }
        } catch (Throwable) {
        }

        $bundled = dirname(__DIR__) . '/view/frontend/web/assets/@heroicons/' . $relativeIcon;

        return is_file($bundled) ? $bundled : null;
    }
}
