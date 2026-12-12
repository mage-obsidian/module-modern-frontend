<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Controller\Cms;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use MageObsidian\ModernFrontend\Controller\Cms\Css;
use MageObsidian\ModernFrontend\Service\Cms\DeltaStylesheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CssTest extends TestCase
{
    public static function revalidations(): array
    {
        return [
            'strong validator' => ['"abc"'],
            'weak validator added by a compressing proxy' => ['W/"abc"'],
            'one of several validators' => ['"old", W/"abc"'],
            'wildcard' => ['*'],
        ];
    }

    #[DataProvider('revalidations')]
    public function testAnswersNotModifiedWhenTheClientHoldsTheCurrentStylesheet(string $ifNoneMatch): void
    {
        $response = $this->createMock(HttpResponse::class);
        $response->expects($this->once())->method('setHttpResponseCode')->with(304);
        $response->expects($this->never())->method('setBody');

        $this->controller($ifNoneMatch, $response)->execute();
    }

    public static function staleValidators(): array
    {
        return [
            'no validator' => [''],
            'another hash' => ['"old"'],
            'weak validator for another hash' => ['W/"old"'],
            'hash without quotes' => ['abc'],
        ];
    }

    #[DataProvider('staleValidators')]
    public function testServesTheStylesheetWhenTheClientHoldsAnotherVersion(string $ifNoneMatch): void
    {
        $response = $this->createMock(HttpResponse::class);
        $response->expects($this->never())->method('setHttpResponseCode');
        $response->expects($this->once())->method('setBody')->with('.a{}');

        $this->controller($ifNoneMatch, $response)->execute();
    }

    private function controller(string $ifNoneMatch, HttpResponse $response): Css
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getHeader')->willReturnMap([['If-None-Match', false, $ifNoneMatch]]);
        $delta = $this->createStub(DeltaStylesheet::class);
        $delta->method('state')->willReturn(['classes' => 1, 'unresolved' => [], 'bytes' => 4, 'hash' => 'abc']);
        $delta->method('relativePath')->willReturn('mage-obsidian/cms/Vendor_theme/on-the-fly.css');
        $media = $this->createStub(ReadInterface::class);
        $media->method('isExist')->willReturn(true);
        $media->method('readFile')->willReturn('.a{}');
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($media);

        return new Css($request, $response, $filesystem, $delta);
    }
}
