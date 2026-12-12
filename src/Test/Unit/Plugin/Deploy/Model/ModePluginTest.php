<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Plugin\Deploy\Model;

use Magento\Deploy\Model\Mode;
use Magento\Framework\ObjectManager\Config\Config;
use Magento\Framework\ObjectManager\Factory\Dynamic\Developer;
use Magento\Framework\ObjectManager\ObjectManager;
use MageObsidian\ModernFrontend\Model\Deploy\ConsoleOutputProvider;
use MageObsidian\ModernFrontend\Plugin\Deploy\Model\ModePlugin;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

final class ModePluginTest extends TestCase
{
    public function testAdvisesThroughTheProvidedOutputAndKeepsTheResult(): void
    {
        $output = new BufferedOutput();
        $provider = $this->createStub(ConsoleOutputProvider::class);
        $provider->method('get')->willReturn($output);

        $result = (new ModePlugin(null, $provider))->afterEnableProductionMode($this->createStub(Mode::class), 'done');

        $this->assertSame('done', $result);
        $this->assertStringContainsString('HMR is forced off in production.', $output->fetch());
    }

    public function testPrefersExplicitOutputArgumentOverProvider(): void
    {
        $directOutput = new BufferedOutput();
        $provider = $this->createMock(ConsoleOutputProvider::class);
        $provider->expects($this->never())->method('get');

        $result = (new ModePlugin($directOutput, $provider))
            ->afterEnableProductionMode($this->createStub(Mode::class), 'done');

        $this->assertSame('done', $result);
        $this->assertStringContainsString('HMR is forced off in production.', $directOutput->fetch());
    }

    public function testObjectManagerResolvesBothDefaultProviderAndThirdPartyOutputArgument(): void
    {
        $providerOutput = new BufferedOutput();
        $provider = $this->createStub(ConsoleOutputProvider::class);
        $provider->method('get')->willReturn($providerOutput);
        $defaultShared = [ConsoleOutputProvider::class => $provider];

        $config = new Config();
        $config->extend([
            ModePlugin::class => [
                'arguments' => [
                    'outputProvider' => ['instance' => ConsoleOutputProvider::class],
                ],
            ],
        ]);
        $factory = new Developer($config);
        $objectManager = new ObjectManager($factory, $config, $defaultShared);
        $factory->setObjectManager($objectManager);

        $defaultPlugin = $objectManager->create(ModePlugin::class);
        $defaultPlugin->afterEnableProductionMode($this->createStub(Mode::class), 'done');
        $this->assertStringContainsString('HMR is forced off in production.', $providerOutput->fetch());

        $customOutput = new BufferedOutput();
        $unusedProvider = $this->createMock(ConsoleOutputProvider::class);
        $unusedProvider->expects($this->never())->method('get');
        $customShared = [
            ConsoleOutputProvider::class => $unusedProvider,
            BufferedOutput::class => $customOutput,
        ];

        $customConfig = new Config();
        $customConfig->extend([
            ModePlugin::class => [
                'arguments' => [
                    'outputProvider' => ['instance' => ConsoleOutputProvider::class],
                    'output' => ['instance' => BufferedOutput::class],
                ],
            ],
        ]);
        $customFactory = new Developer($customConfig);
        $customObjectManager = new ObjectManager($customFactory, $customConfig, $customShared);
        $customFactory->setObjectManager($customObjectManager);

        $customPlugin = $customObjectManager->create(ModePlugin::class);
        $customPlugin->afterEnableProductionMode($this->createStub(Mode::class), 'done');

        $this->assertStringContainsString('HMR is forced off in production.', $customOutput->fetch());
    }
}
