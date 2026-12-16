<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Cms\Source;

use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as PageCollectionFactory;
use MageObsidian\ModernFrontend\Service\Cms\ContentExporter;
use MageObsidian\ModernFrontend\Service\Cms\ContentSourceInterface;

class PageContentSource implements ContentSourceInterface
{
    public function __construct(
        private readonly PageCollectionFactory $pageCollectionFactory
    ) {
    }

    public function extract(): iterable
    {
        $rows = [];
        foreach ($this->pageCollectionFactory->create() as $page) {
            $rows[(string)$page->getIdentifier()] = $page->getData(ContentExporter::SKIP_FLAG)
                ? null
                : (string)$page->getContent();
        }

        return $rows;
    }
}
