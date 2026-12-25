<?php

declare(strict_types=1);

namespace Inane\Mvc\Application;

use Inane\Config\Config;
use Inane\Config\ConfigAware\ConfigAwareAttribute;
use Inane\Config\ConfigAware\ConfigAwareInterface;
use Inane\Config\ConfigInterface;
use Inane\Config\ConfigManager;
use Inane\Dumper\Dumper;
use Inane\File\Path;
use Inane\ServiceManager\ServiceManager;
use Inane\Stdlib\Array\OptionsInterface;
use ReflectionObject;
use Throwable;

use function getcwd;

/**
 * Core of an MVC application: configuration, services and bootstrapping.
 *
 * @version $Version$
 */
abstract class AbstractApplication {
    /**
     * Manager holding the application configuration.
     */
    protected ConfigManager $configManager;

    /**
     * The application configuration.
     */
    public Config|OptionsInterface $config {
        get => $this->configManager->getConfig();
    }

    /**
     * Container of the application services.
     */
    protected(set) ServiceManager $serviceManager;

    /**
     * A working directory the application started in.
     */
    protected Path $base;

    /**
     * Subclasses expose their own singleton accessor.
     *
     * @param ConfigInterface $config Application configuration.
     *
     * @throws Throwable If bootstrapping fails.
     */
    protected function __construct(ConfigInterface $config) {
        // Share the configuration through the global config manager.
        $this->configManager = ConfigManager::instance()->setConfig($config);

        $this->bootstrap();
    }

    /**
     * Creates and configures the objects required to run the application.
     *
     * @return void
     *
     * @throws Throwable If configuration or service initialisation fails.
     */
    protected function bootstrap(): void {
        $this->base = new Path(getcwd());

        $this->configureDumper();

        // Services first, so the hooks below can use them.
        $this->serviceManager = ServiceManager::createServiceManager($this->config);
        $this->bootstrapObject($this->serviceManager);
        $this->configureServices();

        $this->configureSession();
        $this->configureRouter();
    }

    /**
     * Applies configuration to configuration-aware objects.
     *
     * @param object $object Object to initialise.
     *
     * @return void
     *
     * @throws Throwable If configuration lookup or injection fails.
     */
    protected function bootstrapObject(object $object): void {
        // Objects marked with the attribute get the section it names. Their configuration
        // locks once set, so they must not be given the global one first.
        $reflection = new ReflectionObject($object);
        if ($reflection->getAttributes(ConfigAwareAttribute::class) !== []) $this->configManager->setConfigFor($object);
        elseif ($object instanceof ConfigAwareInterface) $object->setConfig($this->config);
    }

    /**
     * Configures the dumper.
     *
     * @return void
     *
     * @throws Throwable If configuration lookup fails.
     */
    protected function configureDumper(): void {
        Dumper::$enabled = $this->config?->dumper?->enabled ?? false;
    }

    /**
     * Hook: configure services once the service manager exists.
     *
     * @return void
     *
     * @throws Throwable If service lookup fails.
     */
    protected function configureServices(): void {
    }

    /**
     * Hook: configure the session.
     *
     * @return void
     *
     * @throws Throwable If session initialisation fails.
     */
    protected function configureSession(): void {
    }

    /**
     * Hook: create the router.
     *
     * @return void
     *
     * @throws Throwable If route discovery fails.
     */
    protected function configureRouter(): void {
    }

    /**
     * Runs the application.
     *
     * @return mixed The result of the run.
     *
     * @throws Throwable If the run fails.
     */
    abstract public function run(): mixed;
}
