<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Plugin\GraphQl;

use DOMDocument;
use DOMXPath;
use LogicException;
use Magento\Framework\App\FrontControllerInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageObsidian\ModernFrontend\Plugin\GraphQl\RequireJsonContentType;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RequireJsonContentTypeTest extends TestCase
{
    public static function forbiddenContentTypes(): array
    {
        return [
            'text/plain' => ['text/plain'],
            'text/plain naming json in a parameter' => ['text/plain; charset=application/json'],
            'form-urlencoded' => ['application/x-www-form-urlencoded'],
            'multipart form' => ['multipart/form-data; boundary=x'],
            'missing' => [''],
        ];
    }

    #[DataProvider('forbiddenContentTypes')]
    public function testRejectsNonPreflightedPostOnAnObsidianStore(string $contentType): void
    {
        $response = $this->createStub(HttpResponse::class);
        $json = $this->expect415Json($response);

        $proceeded = false;
        $result = $this->plugin(
            activeTheme: true,
            storesByCode: ['default' => [1, true]],
            currentStoreCode: 'default',
            json: $json,
            response: $response
        )->aroundDispatch(
            $this->createStub(FrontControllerInterface::class),
            function () use (&$proceeded): ResponseInterface {
                $proceeded = true;
                return $this->createStub(ResponseInterface::class);
            },
            $this->request('POST', $contentType)
        );

        $this->assertFalse($proceeded);
        $this->assertSame($response, $result);
    }

    public function testHonorsGraphQlStoreHeaderWhenSwitchingBetweenObsidianAndLumaStores(): void
    {
        $stores = [
            'default_luma' => [1, false],
            'retail_obsidian' => [2, true],
        ];

        $response = $this->createStub(HttpResponse::class);
        $json = $this->expect415Json($response);
        $pluginDefaultLuma = $this->plugin(false, $stores, 'default_luma', $json, $response);

        $proceeded = false;
        $result = $pluginDefaultLuma->aroundDispatch(
            $this->createStub(FrontControllerInterface::class),
            function () use (&$proceeded): ResponseInterface {
                $proceeded = true;
                return $this->createStub(ResponseInterface::class);
            },
            $this->request('POST', 'text/plain', 'retail_obsidian')
        );
        $this->assertFalse($proceeded);
        $this->assertSame($response, $result);

        $neverJsonFactory = $this->createMock(JsonFactory::class);
        $neverJsonFactory->expects($this->never())->method('create');
        $pluginDefaultObsidian = $this->pluginWithFactory(true, $stores, 'retail_obsidian', $neverJsonFactory);
        $expected = $this->createStub(ResponseInterface::class);
        $lumaRequest = $this->request('POST', 'text/plain', 'default_luma');

        $passedResult = $pluginDefaultObsidian->aroundDispatch(
            $this->createStub(FrontControllerInterface::class),
            static fn (HttpRequest $req): ResponseInterface => $req === $lumaRequest ? $expected : throw new LogicException(),
            $lumaRequest
        );
        $this->assertSame($expected, $passedResult);

        $unknownStoreRequest = $this->request('POST', 'text/plain', 'unknown_store');
        $unknownResult = $pluginDefaultObsidian->aroundDispatch(
            $this->createStub(FrontControllerInterface::class),
            static fn (HttpRequest $req): ResponseInterface => $req === $unknownStoreRequest ? $expected : throw new LogicException(),
            $unknownStoreRequest
        );
        $this->assertSame($expected, $unknownResult);
    }

    public static function acceptedContentTypes(): array
    {
        return [
            'json' => ['application/json'],
            'json with charset' => ['Application/JSON; charset=utf-8'],
            'graphql' => ['application/graphql'],
        ];
    }

    #[DataProvider('acceptedContentTypes')]
    public function testAllowsJsonAndGraphQlMediaTypesAndGetRequests(string $contentType): void
    {
        $factory = $this->createMock(JsonFactory::class);
        $factory->expects($this->never())->method('create');
        $plugin = $this->pluginWithFactory(true, ['default' => [1, true]], 'default', $factory);
        $expected = $this->createStub(ResponseInterface::class);

        $post = $this->request('POST', $contentType);
        $this->assertSame(
            $expected,
            $plugin->aroundDispatch(
                $this->createStub(FrontControllerInterface::class),
                static fn (): ResponseInterface => $expected,
                $post
            )
        );

        $get = $this->request('GET', 'text/plain');
        $this->assertSame(
            $expected,
            $plugin->aroundDispatch(
                $this->createStub(FrontControllerInterface::class),
                static fn (): ResponseInterface => $expected,
                $get
            )
        );
    }

    public function testGraphQlDiConfigSchedulesPluginAfterCoreStoreHeaderProcessing(): void
    {
        $diPath = dirname(__DIR__, 4) . '/etc/graphql/di.xml';
        $this->assertFileExists($diPath);

        $dom = new DOMDocument();
        $this->assertTrue($dom->load($diPath));

        $xpath = new DOMXPath($dom);
        $plugins = $xpath->query(
            sprintf(
                '//type[@name="Magento\Framework\App\FrontControllerInterface"]/plugin[@type="%s"]',
                RequireJsonContentType::class
            )
        );

        $this->assertNotFalse($plugins);
        $this->assertSame(1, $plugins->length);
        $sortOrder = (int)($plugins->item(0)?->attributes?->getNamedItem('sortOrder')?->nodeValue ?? 0);
        $this->assertGreaterThan(10, $sortOrder);
    }

    private function expect415Json(HttpResponse $response): Json
    {
        $json = $this->createMock(Json::class);
        $json->expects($this->once())
            ->method('setHttpResponseCode')
            ->with(RequireJsonContentType::STATUS_UNSUPPORTED_MEDIA_TYPE);
        $json->expects($this->once())
            ->method('setData')
            ->with([
                'errors' => [
                    [
                        'message' => RequireJsonContentType::MESSAGE,
                        'extensions' => ['category' => 'graphql-input'],
                    ],
                ],
            ]);
        $json->expects($this->once())->method('renderResult')->with($response);

        return $json;
    }

    private function plugin(
        bool $activeTheme,
        array $storesByCode,
        string $currentStoreCode,
        Json $json,
        HttpResponse $response
    ): RequireJsonContentType {
        $factory = $this->createStub(JsonFactory::class);
        $factory->method('create')->willReturn($json);

        return $this->pluginWithFactory($activeTheme, $storesByCode, $currentStoreCode, $factory, $response);
    }

    private function pluginWithFactory(
        bool $activeTheme,
        array $storesByCode,
        string $currentStoreCode,
        JsonFactory $factory,
        ?HttpResponse $response = null
    ): RequireJsonContentType {
        $obsidianByStoreId = [];
        $storeInstances = [];
        foreach ($storesByCode as $code => [$id, $isObsidian]) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($id);
            $store->method('getCode')->willReturn($code);
            $storeInstances[$code] = $store;
            $obsidianByStoreId[$id] = $isObsidian;
        }

        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($activeTheme);
        $detector->method('isStoreObsidian')->willReturnCallback(
            static fn (int $storeId): bool => $obsidianByStoreId[$storeId] ?? false
        );

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnCallback(
            static function ($storeId = null) use ($storeInstances, $currentStoreCode): StoreInterface {
                $key = $storeId === null ? $currentStoreCode : (string)$storeId;
                if (!isset($storeInstances[$key])) {
                    throw new NoSuchEntityException(new Phrase('Requested store is not found'));
                }

                return $storeInstances[$key];
            }
        );

        return new RequireJsonContentType(
            $detector,
            $storeManager,
            $factory,
            $response ?? $this->createStub(HttpResponse::class)
        );
    }

    private function request(string $method, string $contentType, string $storeHeader = ''): HttpRequest
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('isPost')->willReturn($method === 'POST');
        $request->method('getMethod')->willReturn($method);
        $request->method('getHeader')->willReturnCallback(
            static fn (string $name): string|false => match (strtolower($name)) {
                'content-type' => $contentType,
                'store' => $storeHeader !== '' ? $storeHeader : false,
                default => false,
            }
        );

        return $request;
    }
}
