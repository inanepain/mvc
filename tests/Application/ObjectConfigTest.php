<?php

declare(strict_types = 1);

namespace Inane\Mvc\Tests\Application;

use Inane\Config\Config;
use Inane\Config\ConfigAware\ConfigAwareAttribute;
use Inane\Config\ConfigAware\ConfigAwareInterface;
use Inane\Config\ConfigAware\ConfigAwareTrait;
use Inane\Config\ConfigManager;
use Inane\Mvc\Application\AbstractApplication;
use PHPUnit\Framework\TestCase;

/**
 * Covers which configuration an object receives from the application.
 */
final class ObjectConfigTest extends TestCase {
    public function testAttributeWinsOverTheInterface(): void {
        $app = new class() extends AbstractApplication {
            public function __construct() {
                $this->configManager = ConfigManager::instance()->setConfig(new Config(['components' => ['section' => ['name' => 'own']], 'name' => 'global']));
            }

            public function boot(object $object): void {
                $this->bootstrapObject($object);
            }

            public function run(): mixed {
                return null;
            }
        };
        $object = new SectionAware();

        $app->boot($object);

        self::assertSame('own', $object->name());
    }
}

#[ConfigAwareAttribute('section')]
final class SectionAware implements ConfigAwareInterface {
    use ConfigAwareTrait;

    public function name(): string {
        return $this->config->name;
    }
}
