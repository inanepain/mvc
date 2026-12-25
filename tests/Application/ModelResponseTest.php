<?php

declare(strict_types = 1);

namespace Inane\Mvc\Tests\Application;

use Inane\Config\Config;
use Inane\Dumper\Dumper;
use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Mvc\Application\AbstractWeb;
use Inane\Routing\Route;
use Inane\Routing\Router;
use Inane\View\Model\HtmlModel;
use Inane\View\Model\JsonModel;
use Inane\View\Model\TextModel;
use Inane\View\Model\ViewModelInterface;
use Inane\View\Renderer\PhpRenderer;
use Inane\View\ViewManager;
use PHPUnit\Framework\TestCase;

/**
 * Covers how returned arrays and models become responses, and dumper buffering.
 */
final class ModelResponseTest extends TestCase {
    /**
     * Creates an application able to turn models into responses.
     *
     * @param Config|null $config Configuration for the dumper hook.
     *
     * @return AbstractWeb
     */
    private function app(?Config $config = null): AbstractWeb {
        return new class(new Router([ModelResponseController::class]), $config) extends AbstractWeb {
            public function __construct(Router $router, private readonly ?Config $settings) {
                // Skip the parent constructor to avoid building services.
                $this->router = $router;
                $this->request = new Request('GET', 'http://localhost/page');
                $this->viewManager = new ViewManager(new PhpRenderer(__DIR__));
                $this->routeMatch = $router->match($this->request);
            }

            public Config $config {
                get => $this->settings ?? new Config([]);
            }

            public function toResponse(ViewModelInterface $model): Response {
                return $this->renderModel($model);
            }

            public function prepared(): Response {
                return $this->response;
            }

            public function setUpDumper(): void {
                $this->configureDumper();
            }
        };
    }

    public function testModelStatusAndHeadersAreKept(): void {
        $response = $this->app()->toResponse(new JsonModel(['ok' => true], ['status' => 201, 'headers' => ['X-Id' => '7']]));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('7', $response->getHeaderLine('X-Id'));
        self::assertStringContainsString('"ok"', (string)$response);
    }

    public function testTextModelIsSentAsText(): void {
        $response = $this->app()->toResponse(new TextModel(['one']));

        self::assertStringStartsWith('text/plain', $response->getHeaderLine('Content-Type'));
    }

    public function testControllerHeadersAndStatusSurvive(): void {
        $app = $this->app();
        $app->prepared()->addHeader('X-Set', 'yes')->setStatus(202);

        $response = $app->toResponse(new JsonModel([]));

        self::assertSame(202, $response->getStatusCode());
        self::assertSame('yes', $response->getHeaderLine('X-Set'));
    }

    public function testModelWithoutTemplateUsesTheRouteTemplate(): void {
        $model = new HtmlModel(['title' => 'Page']);
        $app = $this->app();
        $template = $app->router->match(new Request('GET', 'http://localhost/page'))->template;

        try {
            $app->toResponse($model);
            self::fail('The template does not exist, so rendering should report it.');
        } catch (\Throwable $exception) {
            self::assertStringContainsString($template, $exception->getMessage());
        }

        self::assertSame('', $model->template);
    }

    public function testDumperBufferingIsConfigured(): void {
        $previous = [Dumper::$enabled, Dumper::$bufferOutput];

        try {
            $this->app(new Config(['dumper' => ['bufferOutput' => false]]))->setUpDumper();
            self::assertFalse(Dumper::$bufferOutput);
        } finally {
            [Dumper::$enabled, Dumper::$bufferOutput] = $previous;
        }
    }
}

/**
 * Provides the route under test.
 */
final class ModelResponseController {
    #[Route(path: '/page', name: 'page')]
    public function pageTask(): array {
        return [];
    }
}
