<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests\Application;

use Inane\Config\Config;
use Inane\Mvc\Application\AbstractApplication;
use Inane\Mvc\Application\AbstractConsole;
use Inane\Mvc\Application\AbstractWeb;
use Inane\Mvc\Event\RoutingEvent;
use Inane\Http\Request;
use PHPUnit\Framework\TestCase;

final class AbstractApplicationTest extends TestCase {
    private function makeApp(): AbstractApplication {
        return new class(new Config(['appId' => 'test'])) extends AbstractApplication {
            public array $calls = [];

            public function __construct(\Inane\Config\ConfigInterface $config) {
                $this->configManager = \Inane\Config\ConfigManager::instance()->setConfig($config);
                $this->bootstrap();
            }

            protected function bootstrap(): void {
                $this->calls[] = 'bootstrap';
            }

            public function run(): mixed {
                return 42;
            }
        };
    }

    public function testRunAndBootstrapHook(): void {
        $app = $this->makeApp();
        $this->assertSame(42, $app->run());
        $this->assertSame(['bootstrap'], $app->calls);
    }

    public function testBaseClassHierarchy(): void {
        $this->assertTrue(is_subclass_of(AbstractWeb::class, AbstractApplication::class));
        $this->assertTrue(is_subclass_of(AbstractConsole::class, AbstractApplication::class));
        $this->assertTrue(new \ReflectionClass(AbstractApplication::class)->getConstructor()->isProtected());
    }

    public function testWebRegistersEventListeners(): void {
        $web = new \ReflectionClass(AbstractWeb::class);
        $this->assertTrue($web->hasMethod('addEventListener'));
        $this->assertTrue($web->hasMethod('addEventListenerObject'));
        $this->assertTrue($web->getMethod('configureEvents')->isProtected());
        $this->assertSame(-100, $web->getConstant('CORE_EVENT_PRIORITY'));
        $this->assertSame(Request::class, new \ReflectionProperty(AbstractWeb::class, 'request')->getType()->getName());
        $this->assertNotNull(new RoutingEvent(new Request()));
    }
}
