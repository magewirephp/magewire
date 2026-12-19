<?php

declare(strict_types=1);

namespace Magewirephp\Magewire\Tests\Unit\Fixtures;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Code\Generator\Io;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\ObjectManager\Code\Generator\Factory;
use Magento\Framework\ObjectManagerInterface;
use Magewirephp\Magewire\Config as MagewireConfig;
use Magewirephp\Magewire\EventBus;
use Magewirephp\Magewire\Mechanisms\DataStore;
use ReflectionProperty;
use RuntimeException;

/**
 * Stands in for the Magento application the Magewire helper functions (trigger, on, store, config)
 * reach through ObjectManager, so mechanisms can be driven from a plain unit test.
 *
 * Every event fired on the bus is recorded, so a test can tell which lifecycle steps ran.
 */
trait MagewireRuntime
{
    private ?ObjectManagerInterface $previousObjectManager = null;

    private EventBus $eventBus;

    private function bootMagewireRuntime(): void
    {
        try {
            $this->previousObjectManager = ObjectManager::getInstance();
        } catch (\RuntimeException) {
            // The unit suite does not need a Magento application.
        }

        $this->eventBus = new class extends EventBus {
            /** @var array<int, string> */
            public array $fired = [];

            public function trigger($name, ...$params)
            {
                $this->fired[] = $name;

                return parent::trigger($name, ...$params);
            }
        };

        $dataStore = new DataStore();
        $config = $this->createMock(MagewireConfig::class);
        $config->method('getValue')->willReturn(null);

        $eventBus = $this->eventBus;
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            static fn (string $class) => match ($class) {
                EventBus::class => $eventBus,
                DataStore::class => $dataStore,
                MagewireConfig::class => $config,
                default => null,
            }
        );

        ObjectManager::setInstance($objectManager);
    }

    private function shutdownMagewireRuntime(): void
    {
        (new ReflectionProperty(ObjectManager::class, '_instance'))
            ->setValue(null, $this->previousObjectManager);
    }

    private function hasFired(string $event): bool
    {
        return in_array($event, $this->eventBus->fired, true);
    }

    /**
     * Standalone PHPUnit does not register Magento's generated-code autoloader, so generate
     * the factory a constructor asks for when it is not there yet.
     */
    private function ensureGeneratedFactory(string $factoryClass, string $sourceClass): void
    {
        if (class_exists($factoryClass)) {
            return;
        }

        $io = new Io(new File(), sys_get_temp_dir() . '/magewire-unit-' . getmypid());
        $io->makeResultFileDirectory($factoryClass);
        $generator = new Factory($sourceClass, $factoryClass, $io);
        $file = $generator->generate();

        if ($file === false) {
            throw new RuntimeException(implode("\n", $generator->getErrors()));
        }

        require $file;
    }
}
