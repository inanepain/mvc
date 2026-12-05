<?php

declare(strict_types=1);

namespace Inane\Mvc\Application;

use Inane\Cli\Cli;
use Inane\Console\Router\ConsoleRouter;
use Inane\Dumper\Dumper;
use Inane\Stdlib\Exception\JsonException;
use ReflectionException;
use Throwable;

/**
 * Core of an MVC console application: console router and command discovery.
 */
abstract class AbstractConsole extends AbstractApplication {
    protected ConsoleRouter $router;

    private(set) bool $isConsole = false;

    /**
     * @inheritDoc
     */
    protected function bootstrap(): void {
        $this->isConsole = Cli::isCli();

        parent::bootstrap();
    }

    /**
     * @inheritDoc
     */
    protected function configureDumper(): void {
        parent::configureDumper();

        Dumper::$bufferOutput = $this->isConsole ? false : ($this->config?->dumper?->bufferOutput ?? true);
    }

    /**
     * @inheritDoc
     */
    protected function configureRouter(): void {
        $this->configureRouterConsole();
    }

    /**
     * Configures the console router with the discovered commands.
     *
     * @return void
     *
     * @throws JsonException
     * @throws ReflectionException
     * @throws Throwable If command discovery fails.
     */
    protected function configureRouterConsole(): void {
        global $argv;

        $routerConfig = $this->configManager->getConfig(ConsoleRouter::class)
            ->modify([
                'arguments' => $argv,
                'commands'  => [
                    'path' => $this->base,
                ],
            ])
        ;

        $this->router = new ConsoleRouter($argv, $routerConfig);
        $this->router->buildCommands();
    }

    /**
     * Runs the console application.
     *
     * @return bool|int Return status.
     *
     * @throws Throwable If the command fails.
     */
    public function run(): bool|int {
        return $this->router->run();
    }
}
