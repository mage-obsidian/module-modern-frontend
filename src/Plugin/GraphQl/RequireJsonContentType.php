<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\GraphQl;

use Magento\Framework\App\FrontControllerInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use Throwable;

class RequireJsonContentType
{
    public const int STATUS_UNSUPPORTED_MEDIA_TYPE = 415;

    public const string MESSAGE = 'Request content type must be application/json or application/graphql';

    private const array ACCEPTED_MEDIA_TYPES = ['application/json', 'application/graphql'];

    public function __construct(
        private readonly ObsidianThemeDetector $themeDetector,
        private readonly StoreManagerInterface $storeManager,
        private readonly JsonFactory $jsonFactory,
        private readonly HttpResponse $httpResponse
    ) {
    }

    public function aroundDispatch(
        FrontControllerInterface $subject,
        callable $proceed,
        RequestInterface $request
    ): ResponseInterface {
        if (!$request instanceof HttpRequest
            || !$this->isForbiddenPost($request)
            || !$this->isTargetStoreObsidian($request)
        ) {
            return $proceed($request);
        }

        $result = $this->jsonFactory->create();
        $result->setHttpResponseCode(self::STATUS_UNSUPPORTED_MEDIA_TYPE);
        $result->setData([
            'errors' => [
                [
                    'message' => self::MESSAGE,
                    'extensions' => ['category' => 'graphql-input'],
                ],
            ],
        ]);
        $result->renderResult($this->httpResponse);

        return $this->httpResponse;
    }

    private function isForbiddenPost(HttpRequest $request): bool
    {
        if (!$request->isPost()) {
            return false;
        }

        return !in_array($this->mediaType($request), self::ACCEPTED_MEDIA_TYPES, true);
    }

    private function mediaType(HttpRequest $request): string
    {
        $header = (string)$request->getHeader('Content-Type');

        return strtolower(trim(explode(';', $header, 2)[0]));
    }

    private function isTargetStoreObsidian(HttpRequest $request): bool
    {
        $storeHeader = trim((string)$request->getHeader('Store'));
        if ($storeHeader !== '') {
            try {
                $store = $this->storeManager->getStore($storeHeader);

                return $this->themeDetector->isStoreObsidian((int)$store->getId());
            } catch (Throwable) {
                return false;
            }
        }

        if ($this->themeDetector->isActive()) {
            return true;
        }

        try {
            $store = $this->storeManager->getStore();

            return $this->themeDetector->isStoreObsidian((int)$store->getId());
        } catch (Throwable) {
            return false;
        }
    }
}
