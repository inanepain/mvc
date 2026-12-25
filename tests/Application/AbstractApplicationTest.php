<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests\Application;

use Inane\Config\Config;
use Inane\Config\ConfigAware\ConfigAwareInterface;
use Inane\Config\ConfigAware\ConfigAwareTrait;
use Inane\Config\ConfigInterface;
use Inane\Config\ConfigManager;
use Inane\Dumper\Dumper;
use Inane\Http\Request;
use Inane\Mvc\Application\AbstractApplication;
use Inane\Mvc\Application\AbstractConsole;
use Inane\Mvc\Application\AbstractWeb;
use Inane\Mvc\Event\RoutingEvent;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Tests for the application base classes.
 */
final class AbstractApplicationTest extends TestCase {
    /**
     * Creates a minimal application that records its bootstrap call.
     *
     * @return AbstractApplication The test application.
     */
    private function makeApp(): AbstractApplication {
        return new class(new Config(['appId' => 'test'])) extends AbstractApplication {
            /**
             * Names of the hooks called, in order.
             *
             * @var string[]
             */
            public array $calls = [];

            /**
             * @param \Inane\Config\ConfigInterface $config Application configuration.
             */
            public function __construct(\Inane\Config\ConfigInterface $config) {
                // Skip the parent constructor to avoid building services.
                $this->configManager = \Inane\Config\ConfigManager::instance()->setConfig($config);
                $this->bootstrap();
            }

            /**
             * @inheritDoc
             */
            protected function bootstrap(): void {
                $this->calls[] = 'bootstrap';
            }

            /**
             * @inheritDoc
             */
            public function run(): mixed {
                return 42;
            }
        };
    }

    /**
     * The hook is called once and run() returns its result.
     *
     * @return void
     * @throws Throwable
     */
    public function testRunAndBootstrapHook(): void {
        $app = $this->makeApp();
        $this->assertSame(42, $app->run());
        $this->assertSame(['bootstrap'], $app->calls);
    }

    /**
     * Web and console extend the application base with a protected constructor.
     *
     * @return void
     */
    public function testBaseClassHierarchy(): void {
        $this->assertTrue(is_subclass_of(AbstractWeb::class, AbstractApplication::class));
        $this->assertTrue(is_subclass_of(AbstractConsole::class, AbstractApplication::class));
        $this->assertTrue(new \ReflectionClass(AbstractApplication::class)->getConstructor()->isProtected());
    }

    /**
     * The web base exposes the event listener API.
     *
     * @return void
     */
    public function testWebRegistersEventListeners(): void {
        $web = new \ReflectionClass(AbstractWeb::class);
        $this->assertTrue($web->hasMethod('addEventListener'));
        $this->assertTrue($web->hasMethod('addEventListenerObject'));
        $this->assertTrue($web->getMethod('configureEvents')->isProtected());
        $this->assertSame(-100, $web->getConstant('CORE_EVENT_PRIORITY'));
        $this->assertSame(Request::class, new \ReflectionProperty(AbstractWeb::class, 'request')->getType()->getName());
        $this->assertNotNull(new RoutingEvent(new Request()));
    }

    /**
     * Objects implementing ConfigAwareInterface receive the application configuration.
     *
     * @return void
     * @throws Throwable
     */
    public function testBootstrapObjectAppliesConfig(): void {
        $aware = new class() implements ConfigAwareInterface {
            use ConfigAwareTrait;

            /**
             * @return mixed The configured value.
             */
            public function value(): mixed {
                return $this->config->value;
            }
        };
        $app = new class(new Config(['value' => 'configured'])) extends AbstractApplication {
            /**
             * @param ConfigInterface $config Application configuration.
             */
            public function __construct(ConfigInterface $config) {
                $this->configManager = ConfigManager::instance()->setConfig($config);
            }

            /**
             * Exposes the protected method under test.
             *
             * @param object $object Object to initialise.
             *
             * @return void
             * @throws Throwable
             */
            public function boot(object $object): void {
                $this->bootstrapObject($object);
            }

            /**
             * @inheritDoc
             */
            public function run(): mixed {
                return null;
            }
        };

        $app->boot($aware);
        $this->assertSame('configured', $aware->value());
    }

    /**
     * The dumper follows the application configuration.
     *
     * @return void
     * @throws Throwable
     */
    public function testConfigureDumperFollowsConfig(): void {
        $previous = Dumper::$enabled;
        try {
            $app = new class(new Config(['dumper' => ['enabled' => false]])) extends AbstractApplication {
                /**
                 * @param ConfigInterface $config Application configuration.
                 */
                public function __construct(ConfigInterface $config) {
                    $this->configManager = ConfigManager::instance()->setConfig($config);
                }

                /**
                 * Exposes the protected method under test.
                 *
                 * @return void
                 * @throws Throwable
                 */
                public function dumper(): void {
                    $this->configureDumper();
                }

                /**
                 * @inheritDoc
                 */
                public function run(): mixed {
                    return null;
                }
            };

            Dumper::$enabled = true;
            $app->dumper();
            $this->assertFalse(Dumper::$enabled);
        } finally {
            Dumper::$enabled = $previous;
        }
    }
}
