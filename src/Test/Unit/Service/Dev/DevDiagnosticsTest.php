<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Dev;

use MageObsidian\ModernFrontend\Service\Dev\CheckResult;
use MageObsidian\ModernFrontend\Service\Dev\DevDiagnostics;
use MageObsidian\ModernFrontend\Service\Dev\ProbeResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DevDiagnosticsTest extends TestCase
{
    private DevDiagnostics $diagnostics;

    protected function setUp(): void
    {
        $this->diagnostics = new DevDiagnostics();
    }

    public function testContractMissingIsError(): void
    {
        $r = $this->diagnostics->evaluateContract(false, null, '1.0.0');
        $this->assertSame(CheckResult::STATUS_ERROR, $r->status);
        $this->assertStringContainsString('--generate', $r->hint);
    }

    public function testContractVersionMismatchIsWarn(): void
    {
        $r = $this->diagnostics->evaluateContract(true, '0.9.0', '1.0.0');
        $this->assertSame(CheckResult::STATUS_WARN, $r->status);
        $this->assertStringContainsString('0.9.0', $r->message);
    }

    public function testContractValidIsOk(): void
    {
        $r = $this->diagnostics->evaluateContract(true, '1.0.0', '1.0.0');
        $this->assertTrue($r->isOk());
    }

    public function testHmrForcedOffInProductionIsOk(): void
    {
        $this->assertTrue($this->diagnostics->evaluateHmr('production', false)->isOk());
    }

    public function testHmrEnabledInDefaultModeIsOkAndSaysItIsPinned(): void
    {
        $result = $this->diagnostics->evaluateHmr('default', true, true);

        $this->assertTrue($result->isOk());
        $this->assertSame('Enabled (pinned in app/etc/env.php).', $result->message);
    }

    public function testHmrEnabledInDeveloperModeIsOk(): void
    {
        $result = $this->diagnostics->evaluateHmr('developer', true, true);

        $this->assertTrue($result->isOk());
        $this->assertSame('Enabled.', $result->message);
    }

    public function testHmrFlagIgnoredInDefaultModeExplainsWhyAndHowToPinIt(): void
    {
        $result = $this->diagnostics->evaluateHmr('default', false, true);

        $this->assertSame(CheckResult::STATUS_WARN, $result->status);
        $this->assertStringContainsString('ignored', $result->message);
        $this->assertStringContainsString('app/etc/env.php', $result->message);
        $this->assertStringContainsString('mage-obsidian:frontend:hmr --enable', $result->hint);
    }

    public function testHmrDisabledInDefaultModeHintsThatEnablingWritesEnvPhp(): void
    {
        $result = $this->diagnostics->evaluateHmr('default', false, false);

        $this->assertSame(CheckResult::STATUS_WARN, $result->status);
        $this->assertStringContainsString('app/etc/env.php', $result->hint);
    }

    public function testHmrDisabledInDeveloperIsWarn(): void
    {
        $r = $this->diagnostics->evaluateHmr('developer', false);
        $this->assertSame(CheckResult::STATUS_WARN, $r->status);
        $this->assertStringContainsString('--enable', $r->hint);
    }

    public function testDevServerNotProbedWhenHmrOff(): void
    {
        $r = $this->diagnostics->evaluateDevServer(false, new ProbeResult(false, 0, '', 'should be ignored'));
        $this->assertTrue($r->isOk());
        $this->assertStringContainsString('Not required', $r->message);
    }

    public function testDevServerUnreachableIsError(): void
    {
        $r = $this->diagnostics->evaluateDevServer(true, new ProbeResult(false, 0, '', 'Connection refused'));
        $this->assertSame(CheckResult::STATUS_ERROR, $r->status);
        $this->assertStringContainsString('Connection refused', $r->message);
        $this->assertSame(DevDiagnostics::DEV_SERVER_HINT, $r->hint);
    }

    public function testDevServerReachableButHtmlIsError(): void
    {
        $r = $this->diagnostics->evaluateDevServer(true, new ProbeResult(true, 200, 'text/html'));
        $this->assertSame(CheckResult::STATUS_ERROR, $r->status);
    }

    public function testDevServerReachableAsJsIsOk(): void
    {
        $r = $this->diagnostics->evaluateDevServer(true, new ProbeResult(true, 200, 'text/javascript'));
        $this->assertTrue($r->isOk());
    }

    public function testEnvMissingVarsIsWarn(): void
    {
        $r = $this->diagnostics->evaluateEnv(['VITE_SERVER_HOST', 'VITE_SERVER_PORT']);
        $this->assertSame(CheckResult::STATUS_WARN, $r->status);
        $this->assertStringContainsString('VITE_SERVER_HOST', $r->message);
    }

    public function testEnvCompleteIsOk(): void
    {
        $this->assertTrue($this->diagnostics->evaluateEnv([])->isOk());
    }

    public function testHasErrorDetectsAnyError(): void
    {
        $results = [
            CheckResult::ok('a', 'x'),
            CheckResult::warn('b', 'y'),
            CheckResult::error('c', 'z'),
        ];
        $this->assertTrue($this->diagnostics->hasError($results));
        $this->assertFalse($this->diagnostics->hasError([CheckResult::ok('a', 'x'), CheckResult::warn('b', 'y')]));
    }

    public function testProbeResultJavaScriptDetection(): void
    {
        $this->assertTrue((new ProbeResult(true, 200, 'application/javascript'))->isJavaScript());
        $this->assertTrue((new ProbeResult(true, 200, 'text/javascript; charset=utf-8'))->isJavaScript());
        $this->assertFalse((new ProbeResult(true, 200, 'text/html'))->isJavaScript());
    }

    public function testShadowsInDirectoryFlagsOtherExtensionsOfTheConfigBase(): void
    {
        $shadows = $this->diagnostics->shadowsInDirectory(
            'module.config.ts',
            ['module.config.js', 'module.config.cjs', 'module.config.mjs', 'index.js', 'theme.source.css']
        );

        $this->assertSame(['module.config.js', 'module.config.cjs', 'module.config.mjs'], $shadows);
    }

    public function testShadowsInDirectoryIgnoresTheExpectedFile(): void
    {
        $shadows = $this->diagnostics->shadowsInDirectory('module.config.ts', ['module.config.ts']);
        $this->assertSame([], $shadows);
    }

    public function testShadowsInDirectoryHonoursTheExpectedExtension(): void
    {
        // theme.config is loaded as .js, so a .ts sibling is the ignored one.
        $shadows = $this->diagnostics->shadowsInDirectory(
            'theme.config.js',
            ['theme.config.js', 'theme.config.ts']
        );
        $this->assertSame(['theme.config.ts'], $shadows);
    }

    public function testShadowsInDirectoryEmptyWhenNoConfigPresent(): void
    {
        $this->assertSame(
            [],
            $this->diagnostics->shadowsInDirectory('module.config.ts', ['app.js', 'styles.css'])
        );
    }

    public function testEvaluateShadowedConfigsEmptyIsOk(): void
    {
        $this->assertTrue($this->diagnostics->evaluateShadowedConfigs([])->isOk());
    }

    public function testEvaluateShadowedConfigsListsFilesAndWarns(): void
    {
        $r = $this->diagnostics->evaluateShadowedConfigs([
            '/app/code/Acme/Catalog/view/frontend/web/module.config.js',
            '/app/design/frontend/Acme/theme/Magento_Theme/web/module.config.cjs',
        ]);

        $this->assertSame(CheckResult::STATUS_WARN, $r->status);
        $this->assertStringContainsString('2 config file(s)', $r->message);
        $this->assertStringContainsString('module.config.js', $r->message);
        $this->assertStringContainsString('module.config.cjs', $r->message);
        $this->assertStringContainsString('module.config.ts', $r->hint);
    }

    public function testResolvePageCacheIdentifierFallsBackToThePreference(): void
    {
        $this->assertSame(
            'Magento\PageCache\Model\App\Request\Http\IdentifierForSave',
            $this->diagnostics->resolvePageCacheIdentifier([
                'preferences' => [
                    DevDiagnostics::PAGE_CACHE_IDENTIFIER_INTERFACE =>
                        'Magento\PageCache\Model\App\Request\Http\IdentifierForSave',
                ],
            ])
        );
    }

    #[DataProvider('kernelArgumentShapes')]
    public function testResolvePageCacheIdentifierPrefersTheKernelArgument(array $identifierArgument): void
    {
        $resolved = $this->diagnostics->resolvePageCacheIdentifier([
            'preferences' => [
                DevDiagnostics::PAGE_CACHE_IDENTIFIER_INTERFACE =>
                    'Magento\PageCache\Model\App\Request\Http\IdentifierForSave',
            ],
            'arguments' => [
                DevDiagnostics::PAGE_CACHE_KERNEL => ['identifier' => $identifierArgument],
            ],
        ]);

        $this->assertSame(DevDiagnostics::VARY_AWARE_IDENTIFIER, $resolved);
    }

    /**
     * The compiled DI config packs object arguments as `_i_` and points at the
     * generated Interceptor; the uncompiled reader emits `instance`.
     */
    public static function kernelArgumentShapes(): array
    {
        return [
            'compiled, intercepted' => [['_i_' => DevDiagnostics::VARY_AWARE_IDENTIFIER . '\Interceptor']],
            'compiled, plain' => [['_i_' => DevDiagnostics::VARY_AWARE_IDENTIFIER]],
            'uncompiled' => [['instance' => '\\' . DevDiagnostics::VARY_AWARE_IDENTIFIER]],
        ];
    }

    public function testResolvePageCacheIdentifierIgnoresANonInstanceArgument(): void
    {
        $resolved = $this->diagnostics->resolvePageCacheIdentifier([
            'preferences' => [
                DevDiagnostics::PAGE_CACHE_IDENTIFIER_INTERFACE =>
                    'Magento\PageCache\Model\App\Request\Http\IdentifierForSave',
            ],
            'arguments' => [
                DevDiagnostics::PAGE_CACHE_KERNEL => ['identifier' => ['_vn_' => true]],
            ],
        ]);

        $this->assertSame('Magento\PageCache\Model\App\Request\Http\IdentifierForSave', $resolved);
    }

    public function testResolvePageCacheIdentifierReturnsEmptyWhenUnknown(): void
    {
        $this->assertSame('', $this->diagnostics->resolvePageCacheIdentifier([]));
    }

    public function testPageCacheVaryIsOkUnderVarnish(): void
    {
        $r = $this->diagnostics->evaluatePageCacheVary(true, 'Anything\At\All', ['currency']);
        $this->assertTrue($r->isOk());
        $this->assertStringContainsString('Varnish', $r->message);
    }

    public function testPageCacheVaryIsOkWhenTheIdentifierReadsTheCookie(): void
    {
        $r = $this->diagnostics->evaluatePageCacheVary(
            false,
            DevDiagnostics::VARY_AWARE_IDENTIFIER,
            ['currency']
        );
        $this->assertTrue($r->isOk());
    }

    public function testPageCacheVaryWarnsWhenNothingVariesYet(): void
    {
        $r = $this->diagnostics->evaluatePageCacheVary(
            false,
            'Magento\PageCache\Model\App\Request\Http\IdentifierForSave',
            []
        );

        $this->assertSame(CheckResult::STATUS_WARN, $r->status);
        $this->assertStringContainsString(DevDiagnostics::PAGE_CACHE_VARY_ISSUE_URL, $r->hint);
    }

    public function testPageCacheVaryErrorsWhenADimensionVaries(): void
    {
        $r = $this->diagnostics->evaluatePageCacheVary(
            false,
            'Magento\PageCache\Model\App\Request\Http\IdentifierForSave',
            ['currency']
        );

        $this->assertSame(CheckResult::STATUS_ERROR, $r->status);
        $this->assertStringContainsString('currency', $r->message);
        $this->assertStringContainsString(DevDiagnostics::VARY_AWARE_IDENTIFIER, $r->hint);
        $this->assertStringContainsString(DevDiagnostics::PAGE_CACHE_VARY_ISSUE_URL, $r->hint);
    }

    public function testEagerIslandWithoutServerHtmlIsReported(): void
    {
        $source = '{{ render_vue("Vendor_Module::catalog/ProductForm", { id: 1 }, true) }}';

        $this->assertSame(
            ['Vendor_Module::catalog/ProductForm'],
            $this->diagnostics->eagerIslandsWithoutHydration($source)
        );
    }

    public function testEagerIslandThatHydratesIsNotReported(): void
    {
        $source = '{{ render_vue("Vendor::Card", {}, true, serverHtml, true) }}';

        $this->assertSame([], $this->diagnostics->eagerIslandsWithoutHydration($source));
    }

    public function testAPlaceholderAloneStillCountsAsShifting(): void
    {
        // Markup Vue throws away on mount reflows just like an empty container.
        $source = '{{ render_vue("Vendor::Card", {}, true, placeholder) }}';

        $this->assertSame(['Vendor::Card'], $this->diagnostics->eagerIslandsWithoutHydration($source));
    }

    public function testLazyIslandsAreNeverReported(): void
    {
        // A visible island mounts below the fold, where nothing has painted yet.
        $this->assertSame([], $this->diagnostics->eagerIslandsWithoutHydration(
            '{{ render_vue("Vendor::Card", {}, false) }}{{ render_vue("Vendor::Other", {}) }}'
        ));
    }

    public function testThePhtmlSpellingIsRecognisedToo(): void
    {
        $source = '<?= $block->renderVueComponent("Vendor::Card", [], true) ?>';

        $this->assertSame(['Vendor::Card'], $this->diagnostics->eagerIslandsWithoutHydration($source));
    }

    public function testCommasInsideArgumentsDoNotShiftTheArgumentPositions(): void
    {
        $source = '{{ render_vue("Vendor::Card", { a: fn(1, 2), b: [3, 4], c: "x, y" }, true) }}';

        $this->assertSame(['Vendor::Card'], $this->diagnostics->eagerIslandsWithoutHydration($source));
    }

    public function testACallSplitOverSeveralLinesIsStillParsed(): void
    {
        $source = "{{ render_vue(\n    'Vendor::Card',\n    { a: 1 },\n    true\n) }}";

        $this->assertSame(['Vendor::Card'], $this->diagnostics->eagerIslandsWithoutHydration($source));
    }

    public function testEveryIslandHydratingMeansAHealthyCheck(): void
    {
        $result = $this->diagnostics->evaluateIslandHydration(['a.twig' => [], 'b.twig' => []]);

        $this->assertSame('ok', $result->status);
    }

    public function testIslandsWithoutServerHtmlWarnAndNameTemplateAndComponent(): void
    {
        $result = $this->diagnostics->evaluateIslandHydration([
            'product/view.twig' => ['Vendor::ProductForm', 'Vendor::Gallery'],
        ]);

        $this->assertSame('warn', $result->status);
        $this->assertStringContainsString('2 eager island(s)', $result->message);
        $this->assertStringContainsString('product/view.twig', $result->message);
        $this->assertStringContainsString('Vendor::ProductForm', $result->message);
        $this->assertStringContainsString('mage-obsidian:island-ssr', $result->hint);
    }

    public function testJsEngineMissingManifestIsWarn(): void
    {
        $result = $this->diagnostics->evaluateJsEngine(null, '2.9.0');

        $this->assertSame(CheckResult::STATUS_WARN, $result->status);
        $this->assertStringContainsString('vite/package.json', $result->message);
    }

    public function testJsEngineNotInstalledIsError(): void
    {
        $result = $this->diagnostics->evaluateJsEngine('^2.9.1', null);

        $this->assertSame(CheckResult::STATUS_ERROR, $result->status);
        $this->assertStringContainsString('pnpm install', $result->hint);
    }

    public function testJsEngineBehindTheRequiredRangeIsError(): void
    {
        $result = $this->diagnostics->evaluateJsEngine('^2.9.1', '2.9.0');

        $this->assertSame(CheckResult::STATUS_ERROR, $result->status);
        $this->assertStringContainsString('2.9.0', $result->message);
        $this->assertStringContainsString('^2.9.1', $result->message);
        $this->assertStringContainsString('pnpm install', $result->hint);
    }

    public function testJsEngineAheadOfTheRequiredMajorIsError(): void
    {
        $result = $this->diagnostics->evaluateJsEngine('^2.9.1', '3.0.0');

        $this->assertSame(CheckResult::STATUS_ERROR, $result->status);
    }

    public function testJsEngineWithinTheRequiredRangeIsOk(): void
    {
        $this->assertTrue($this->diagnostics->evaluateJsEngine('^2.9.1', '2.10.0')->isOk());
    }

    public function testJsEngineExactlyAtTheRangeFloorIsOk(): void
    {
        $this->assertTrue($this->diagnostics->evaluateJsEngine('^2.9.1', '2.9.1')->isOk());
    }

    public function testJsEngineCaretOnAZeroMajorIsBoundedByTheMinor(): void
    {
        $this->assertTrue($this->diagnostics->evaluateJsEngine('^0.4.1', '0.4.9')->isOk());
        $this->assertSame(
            CheckResult::STATUS_ERROR,
            $this->diagnostics->evaluateJsEngine('^0.4.1', '0.5.0')->status
        );
    }

    public function testJsEngineCaretOnAZeroMinorIsBoundedByThePatch(): void
    {
        $this->assertTrue($this->diagnostics->evaluateJsEngine('^0.0.3', '0.0.3')->isOk());
        $this->assertSame(
            CheckResult::STATUS_ERROR,
            $this->diagnostics->evaluateJsEngine('^0.0.3', '0.0.4')->status
        );
    }

    public function testJsEnginePinnedVersionIsComparedExactly(): void
    {
        $this->assertTrue($this->diagnostics->evaluateJsEngine('2.9.1', '2.9.1')->isOk());
        $this->assertSame(
            CheckResult::STATUS_ERROR,
            $this->diagnostics->evaluateJsEngine('2.9.1', '2.9.2')->status
        );
    }

    public function testJsEngineUninterpretableRangeIsWarnNotError(): void
    {
        $result = $this->diagnostics->evaluateJsEngine('>=2 <3 || next', '2.9.0');

        $this->assertSame(CheckResult::STATUS_WARN, $result->status);
        $this->assertStringContainsString('2.9.0', $result->message);
    }

    public function testJsEngineRangeIsReadFromDependencies(): void
    {
        $manifest = '{"dependencies":{"vue":"^3.5.38","mage-obsidian":"^2.9.1"}}';

        $this->assertSame('^2.9.1', $this->diagnostics->extractJsEngineRange($manifest));
    }

    public function testJsEngineRangeFallsBackToDevDependencies(): void
    {
        $manifest = '{"devDependencies":{"mage-obsidian":"2.9.1"}}';

        $this->assertSame('2.9.1', $this->diagnostics->extractJsEngineRange($manifest));
    }

    public function testJsEngineRangeIsNullWhenThePackageIsAbsent(): void
    {
        $this->assertNull($this->diagnostics->extractJsEngineRange('{"dependencies":{"vue":"^3.5.38"}}'));
    }

    public function testJsEngineRangeIsNullForUnreadableManifests(): void
    {
        $this->assertNull($this->diagnostics->extractJsEngineRange(null));
        $this->assertNull($this->diagnostics->extractJsEngineRange('not json'));
        $this->assertNull($this->diagnostics->extractJsEngineRange('[]'));
    }

    public function testJsEngineInstalledVersionIsReadFromTheInstalledManifest(): void
    {
        $this->assertSame('2.9.0', $this->diagnostics->extractJsEngineVersion('{"name":"mage-obsidian","version":"2.9.0"}'));
    }

    public function testJsEngineInstalledVersionIsNullWhenAbsentOrUnreadable(): void
    {
        $this->assertNull($this->diagnostics->extractJsEngineVersion('{"name":"mage-obsidian"}'));
        $this->assertNull($this->diagnostics->extractJsEngineVersion(null));
        $this->assertNull($this->diagnostics->extractJsEngineVersion('not json'));
    }

    public function testCmsBaselineAbsentForAThemeWarnsNamingIt(): void
    {
        $r = $this->diagnostics->evaluateCmsBaseline(['Acme/shop' => 'present', 'Acme/old' => 'absent']);

        $this->assertSame(CheckResult::STATUS_WARN, $r->status);
        $this->assertStringContainsString('Acme/old', $r->message);
        $this->assertStringNotContainsString('Acme/shop', $r->message);
    }

    public function testCmsBaselineEmptyIsOkAndExplainsTheRuntimeDelta(): void
    {
        $r = $this->diagnostics->evaluateCmsBaseline(['Acme/shop' => 'empty']);

        $this->assertSame(CheckResult::STATUS_OK, $r->status);
        $this->assertStringContainsString('Acme/shop', $r->message);
        $this->assertStringContainsString('cms:jit', $r->message);
    }

    public function testCmsBaselinePresentEverywhereIsOk(): void
    {
        $r = $this->diagnostics->evaluateCmsBaseline(['Acme/shop' => 'present']);

        $this->assertSame(CheckResult::STATUS_OK, $r->status);
    }

    public function testCmsBaselineWithoutConfiguredThemesIsOk(): void
    {
        $this->assertSame(CheckResult::STATUS_OK, $this->diagnostics->evaluateCmsBaseline([])->status);
    }

    public static function baselineAndBinary(): array
    {
        return [
            'baseline absent, binary absent' => ['absent', false],
            'baseline absent, binary present' => ['absent', true],
            'baseline empty, binary absent' => ['empty', false],
            'baseline empty, binary present' => ['empty', true],
        ];
    }

    #[DataProvider('baselineAndBinary')]
    public function testTheBinaryWarningDoesNotDependOnTheBaseline(string $baseline, bool $binary): void
    {
        $baselineCheck = $this->diagnostics->evaluateCmsBaseline(['Acme/shop' => $baseline]);
        $binaryCheck = $this->diagnostics->evaluateTailwindBinary($binary, '/r/bin/tailwindcss', '');

        $this->assertSame($binary ? CheckResult::STATUS_OK : CheckResult::STATUS_WARN, $binaryCheck->status);
        $this->assertSame('CMS baseline', $baselineCheck->name);
    }

    public function testCmsDeltaNoLongerNeedsTheBaselineFlag(): void
    {
        $this->assertSame(CheckResult::STATUS_OK, $this->diagnostics->evaluateCmsDelta(0, [])->status);
    }

    public function testTailwindBinaryVersionMismatchAgainstOxideWarnsNamingBothVersions(): void
    {
        $result = $this->diagnostics->evaluateTailwindBinary(true, '/magento/bin/tailwindcss', '4.2.0', '4.3.1');

        $this->assertSame(CheckResult::STATUS_WARN, $result->status);
        $this->assertStringContainsString('4.2.0', $result->message);
        $this->assertStringContainsString('4.3.1', $result->message);
        $this->assertStringContainsString('@tailwindcss/oxide', $result->message);
        $this->assertStringContainsString('4.3.1', $result->hint);
    }

    public function testTailwindBinaryMatchingOxideVersionIsOk(): void
    {
        $result = $this->diagnostics->evaluateTailwindBinary(true, '/magento/bin/tailwindcss', 'v4.3.1', '4.3.1');

        $this->assertTrue($result->isOk());
        $this->assertStringContainsString('v4.3.1', $result->message);
    }

    public function testExtractOxideVersionReadsManifestVersion(): void
    {
        $this->assertSame(
            '4.3.1',
            $this->diagnostics->extractOxideVersion('{"name":"@tailwindcss/oxide","version":"4.3.1"}')
        );
        $this->assertNull($this->diagnostics->extractOxideVersion(null));
        $this->assertNull($this->diagnostics->extractOxideVersion('invalid'));
    }

    public function testWithdrawIncompletableMethodsSetToZeroWarnsWithRiskAndFix(): void
    {
        $result = $this->diagnostics->evaluateWithdrawIncompletableMethods('0');

        $this->assertSame(CheckResult::STATUS_WARN, $result->status);
        $this->assertFalse($result->isError());
        $this->assertStringContainsString(DevDiagnostics::WITHDRAW_INCOMPLETABLE_METHODS_PATH, $result->message);
        $this->assertStringContainsString('can never be collected', $result->message);
        $this->assertStringContainsString('config:set', $result->hint);
        $this->assertStringContainsString(DevDiagnostics::WITHDRAW_INCOMPLETABLE_METHODS_PATH . ' 1', $result->hint);
    }

    public function testWithdrawIncompletableMethodsSetToOneIsOk(): void
    {
        $result = $this->diagnostics->evaluateWithdrawIncompletableMethods('1');

        $this->assertTrue($result->isOk());
        $this->assertSame('', $result->hint);
    }

    public function testWithdrawIncompletableMethodsUnsetIsOk(): void
    {
        $this->assertTrue($this->diagnostics->evaluateWithdrawIncompletableMethods(null)->isOk());
        $this->assertTrue($this->diagnostics->evaluateWithdrawIncompletableMethods('')->isOk());
    }

    public function testWithdrawIncompletableMethodsNeverFailsTheDoctor(): void
    {
        $this->assertFalse(
            $this->diagnostics->hasError([$this->diagnostics->evaluateWithdrawIncompletableMethods('0')])
        );
    }

    public function testNoHeaderModeConfiguredIsAHealthyCheck(): void
    {
        $result = $this->diagnostics->evaluateHeaderMode(['default' => null, 'main' => '2']);

        $this->assertSame('ok', $result->status);
        $this->assertSame('Header mode', $result->name);
    }

    public function testNativeHeaderInEveryStoreViewIsHealthy(): void
    {
        $result = $this->diagnostics->evaluateHeaderMode(['default' => 'native', 'main' => 'native']);

        $this->assertSame('ok', $result->status);
        $this->assertStringContainsString('native HTML header', $result->message);
    }

    public function testTheIslandsHeaderWarnsAndSuggestsTheNativeOne(): void
    {
        $result = $this->diagnostics->evaluateHeaderMode(['default' => 'native', 'main' => 'islands', 'outlet' => 'islands']);

        $this->assertSame('warn', $result->status);
        $this->assertStringContainsString('main, outlet', $result->message);
        $this->assertStringNotContainsString('default', $result->message);
        $this->assertStringContainsString('mage_obsidian/storefront/header_mode native', $result->hint);
        $this->assertStringContainsString('cache:clean', $result->hint);
    }

    public function testInertHeaderComponentsAreMatchedByModuleFolder(): void
    {
        $present = ['components/navigation/PrimaryNav.vue', 'components/elements/Drawer.vue', 'components/account/AccountMenu.vue'];

        $this->assertSame(
            ['components/navigation/PrimaryNav.vue'],
            $this->diagnostics->inertHeaderComponents('MageObsidian_Storefront', $present)
        );
        $this->assertSame(
            ['components/account/AccountMenu.vue'],
            $this->diagnostics->inertHeaderComponents('MageObsidian_Customer', $present)
        );
        $this->assertSame([], $this->diagnostics->inertHeaderComponents('Vendor_Other', $present));
    }

    public function testTheIslandsMiniCartIsInertUnderTheNativeHeaderButItsPanelIsNot(): void
    {
        $this->assertSame(
            ['components/cart/MiniCart.vue'],
            $this->diagnostics->inertHeaderComponents('MageObsidian_Checkout', [
                'components/cart/MiniCart.vue',
                'components/cart/MiniCartPanel.vue',
            ])
        );
    }

    public function testComponentsStillMountedByTheNativeHeaderAreNotFlagged(): void
    {
        $this->assertSame(
            [],
            $this->diagnostics->inertHeaderComponents('MageObsidian_Storefront', [
                'components/elements/Drawer.vue',
                'components/navigation/SearchAutocomplete.vue',
            ])
        );
    }

    public function testAnOverrideOfADroppedComponentWarnsWithItsPathAndTheWayOut(): void
    {
        $path = '/magento/app/design/frontend/Agency/shop/MageObsidian_Storefront/web/components/navigation/PrimaryNav.vue';

        $result = $this->diagnostics->evaluateInertHeaderOverrides(['default' => 'native'], [$path]);

        $this->assertSame('warn', $result->status);
        $this->assertStringContainsString($path, $result->message);
        $this->assertStringContainsString('1 header component override(s)', $result->message);
        $this->assertStringContainsString('header_mode to islands', $result->hint);
        $this->assertStringContainsString('Magento_Theme/templates/html/header/native/', $result->hint);
    }

    public function testAnOverrideIsHarmlessWhileTheIslandsHeaderIsActive(): void
    {
        $result = $this->diagnostics->evaluateInertHeaderOverrides(['default' => 'islands'], ['/a/PrimaryNav.vue']);

        $this->assertSame('ok', $result->status);
    }

    public function testNoOverridesIsHealthyEvenInNativeMode(): void
    {
        $result = $this->diagnostics->evaluateInertHeaderOverrides(['default' => 'native'], []);

        $this->assertSame('ok', $result->status);
    }

    public function testAVersionedTypecheckConfigWarnsWithItsPathAndTheWayOut(): void
    {
        $path = '/magento/app/design/frontend/Agency/shop/tsconfig.typecheck.json';

        $result = $this->diagnostics->evaluateVersionedTypecheckConfigs([$path]);

        $this->assertSame('warn', $result->status);
        $this->assertStringContainsString($path, $result->message);
        $this->assertStringContainsString('.precompiled/<theme>/', $result->hint);
    }

    public function testNoVersionedTypecheckConfigIsHealthy(): void
    {
        $this->assertSame('ok', $this->diagnostics->evaluateVersionedTypecheckConfigs([])->status);
    }

    public function testStaleCriticalCssIsAWarningWithTheRegenerateCommand(): void
    {
        $path = '/magento/app/design/frontend/Agency/shop/web/critical/catalog_category_view.css';

        $result = $this->diagnostics->evaluateCriticalCssFreshness([$path]);

        $this->assertSame('warn', $result->status);
        $this->assertSame('Critical CSS freshness', $result->name);
        $this->assertStringContainsString($path, $result->message);
        $this->assertStringContainsString('mage-obsidian:frontend:critical-css --handle <handle>', $result->hint);
    }

    public function testFreshCriticalCssIsHealthy(): void
    {
        $this->assertSame('ok', $this->diagnostics->evaluateCriticalCssFreshness([])->status);
    }
}
