<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Cms\Source;

use Magento\Cms\Model\ResourceModel\Block\CollectionFactory as BlockCollectionFactory;
use MageObsidian\ModernFrontend\Service\Cms\ContentExporter;
use MageObsidian\ModernFrontend\Service\Cms\ContentSourceInterface;

class BlockContentSource implements ContentSourceInterface
{
    public function __construct(
        private readonly BlockCollectionFactory $blockCollectionFactory
    ) {
    }

    public function extract(): iterable
    {
        $rows = [];
        foreach ($this->blockCollectionFactory->create() as $block) {
            $rows[(string)$block->getIdentifier()] = $block->getData(ContentExporter::SKIP_FLAG)
                ? null
                : (string)$block->getContent();
        }

        return $rows;
    }
}
