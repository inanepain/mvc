<?php

declare(strict_types=1);

namespace Inane\Mvc\Application;

use Inane\Acl\Acl;
use Inane\Dumper\Dumper;
use Inane\Event\EventDispatcher;
use Inane\Event\Provider\PrioritisedListenerProvider;
use Inane\Http\Client as HttpClient;
use Inane\Http\HttpMethod;
use Inane\Http\HttpStatus;
use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Mvc\ErrorAction;
use Inane\Mvc\Event\RenderingEvent;
use Inane\Mvc\Event\RequestProcessingEvent;
use Inane\Mvc\Event\ResponseEvent;
use Inane\Mvc\Event\RoutingEvent;
use Inane\Mvc\RequestContext;
use Inane\Routing\AttributeRouteCollector;
use Inane\Routing\Exception\InvalidRouteException;
use Inane\Routing\RouteMatch;
use Inane\Routing\Router;
use Inane\Stdlib\Exception\RuntimeException;
use Inane\View\Model\HtmlModel;
use Inane\View\Model\ViewModelInterface;
use Inane\View\Renderer\PhpRenderer;
use Inane\View\ViewManager;
use InvalidArgumentException;
use Throwable;
use ValueError;

use function is_array;
use function is_null;
use function rtrim;

/**
 * Core of an MVC web application: events, routing, rendering and responding.
 *
 * @version $Version$
 */
abstract class AbstractWeb extends AbstractApplication {
    /**
     * Router matching requests to routes.
     */
    protected(set) Router $router;

    /**
     * Route matched for the current request.
     */
    protected(set) ?RouteMatch $routeMatch = null;

    /**
     * The incoming HTTP request.
     */
    protected(set) Request $request;

    /**
     * The HTTP response, created from the request on first access.
     */
    protected(set) Response $response {
        get => $this->response ??= $this->request->getResponse();
        set => $this->response = $value;
    }

    /**
     * Client used to send responses.
     */
    protected(set) HttpClient $httpClient;

    /**
     * Renders view models.
     */
    protected ViewManager $viewManager;

    /**
     * Holds the registered event listeners.
     */
    protected PrioritisedListenerProvider $eventProvider;

    /**
     * Dispatches the lifecycle events.
     */
    protected EventDispatcher $eventDispatcher;

    /**
     * Priority placing built-in handlers after default custom listeners.
     */
    protected const int CORE_EVENT_PRIORITY = -100;

    /**
     * Access control list tested during routing, routes are open without one.
     */
    protected ?Acl $acl = null;

    /**
     * Privilege a role needs on a route resource.
     */
    protected const string ACL_PRIVILEGE = 'access';

    /**
     * Seconds before an error response refreshes to the home route.
     */
    protected const int ERROR_REFRESH_DELAY = 5;

    /**
     * @inheritDoc
     */
    protected function bootstrap(): void {
        parent::bootstrap();

        $this->request = new Request();
        $this->viewManager = $this->createViewManager();
        $this->httpClient = new HttpClient();
        // Controllers resolve their request state through this service.
        $this->serviceManager->register(RequestContext::class, fn(): RequestContext => new WebContext($this));
        $this->configureEvents();
        $this->configureAcl();
    }

    /**
     * Adds output buffering to the dumper's configuration.
     *
     * @return void
     */
    protected function configureDumper(): void {
        parent::configureDumper();

        // Left unset, the dumper buffers everywhere but on the command line.
        $buffer = $this->config?->dumper?->bufferOutput;
        if ($buffer !== null) Dumper::$bufferOutput = (bool)$buffer;
    }

    /**
     * Hook: create the access control list.
     *
     * @return void
     *
     * @throws Throwable If the access control list cannot be created.
     */
    protected function configureAcl(): void {
    }

    /**
     * Hook: role of the current user.
     *
     * @return string
     *
     * @throws Throwable If the role cannot be determined.
     */
    protected function aclRole(): string {
        return 'guest';
    }

    /**
     * Tests if the current user may access a route.
     *
     * Resources are route names. With an access control list, unknown routes and roles are denied.
     *
     * @param string $route Route name.
     *
     * @return bool
     *
     * @throws Throwable If the role cannot be determined or the privilege is unknown.
     */
    public function isRouteAllowed(string $route): bool {
        if ($this->acl === null) return true;

        $role = $this->aclRole();

        return $this->acl->hasRole($role)
            && $this->acl->hasResource($route)
            && $this->acl->isAllowed($role, $route, static::ACL_PRIVILEGE);
    }

    /**
     * Name of the home route, also the target of error responses.
     *
     * @return string
     *
     * @throws Throwable If the configuration cannot be read.
     */
    protected function homeRoute(): string {
        return $this->config->router?->home ?? 'home';
    }

    /**
     * URL of the home route.
     *
     * @return string
     *
     * @throws Throwable If the home route is unknown or requires parameters.
     */
    public function homeUrl(): string {
        return $this->router->url($this->homeRoute());
    }

    /**
     * How routing and access errors are answered.
     *
     * @return ErrorAction
     *
     * @throws ValueError If the configured action is unknown.
     * @throws Throwable If the configuration cannot be read.
     */
    protected function errorAction(): ErrorAction {
        return ErrorAction::from($this->config->router?->onError ?? ErrorAction::Refresh->value);
    }

    /**
     * Builds the response for a routing or access error.
     *
     * A redirect is never issued for a GET of the home URL itself, which would loop.
     *
     * @param HttpStatus $status  Error status.
     * @param string     $message Response body.
     *
     * @return Response
     *
     * @throws Throwable If the home URL cannot be generated or the action is unknown.
     */
    protected function errorResponse(HttpStatus $status, string $message): Response {
        $action = $this->errorAction();
        $home = $this->homeUrl();
        $headers = ['Content-Type' => 'text/plain; charset=UTF-8'];

        if ($action === ErrorAction::Refresh) {
            Dumper::$enabled = false;
            $headers['Refresh'] = [self::ERROR_REFRESH_DELAY . '; url=' . $home];
        } elseif ($this->request->getHttpMethod() !== HttpMethod::Get || rtrim($this->request->getUri()->getPath(), '/') !== rtrim($home, '/')) {
            $status = HttpStatus::SeeOther;
            $headers['Location'] = $home;
        }

        // A new response, the request's one ignores headers once created.
        return new Response($message, $status, $headers)->setRequest($this->request);
    }

    /**
     * Creates the view manager.
     *
     * @return ViewManager The new view manager.
     *
     * @throws Throwable If the view configuration is missing.
     */
    protected function createViewManager(): ViewManager {
        return new ViewManager(new PhpRenderer($this->config->view->path));
    }

    /**
     * View manager used to render view models.
     *
     * @return ViewManager The view manager of the application.
     */
    public function viewManager(): ViewManager {
        return $this->viewManager;
    }

    /**
     * @inheritDoc
     */
    protected function configureRouter(): void {
        $this->router = new AttributeRouteCollector($this->config->router)->createRouter();
    }

    /**
     * Registers a listener for a web lifecycle event.
     *
     * Custom listeners run before the built-in stage handler by default.
     * Priorities below -100 run after the built-in handler.
     *
     * @param class-string $event    Event class name.
     * @param callable     $listener Listener callable.
     * @param int          $priority Listener priority.
     *
     * @return $this
     */
    public function addEventListener(string $event, callable $listener, int $priority = 100): self {
        $this->eventProvider->addListener($event, $listener, $priority);

        return $this;
    }

    /**
     * Registers methods marked with the event listener attribute.
     *
     * @param object $listener Listener object.
     *
     * @return $this
     *
     * @throws InvalidArgumentException When an attributed listener is invalid.
     */
    public function addEventListenerObject(object $listener): self {
        $this->eventProvider->addAttributedListener($listener);

        return $this;
    }

    /**
     * Initialises an event dispatching and registers built-in lifecycle handlers.
     *
     * @return void
     */
    protected function configureEvents(): void {
        $this->eventProvider = new PrioritisedListenerProvider();
        $this->eventDispatcher = new EventDispatcher($this->eventProvider);
        $this->eventProvider
            ->addListener(RoutingEvent::class, $this->handleRoutingEvent(...), self::CORE_EVENT_PRIORITY)
            ->addListener(RenderingEvent::class, $this->handleRenderingEvent(...), self::CORE_EVENT_PRIORITY)
            ->addListener(ResponseEvent::class, $this->handleResponseEvent(...), self::CORE_EVENT_PRIORITY)
        ;
    }

    /**
     * Sets the routing for a given request.
     *
     * This method attempts to match an incoming HTTP request against predefined routes. If no route is matched,
     * it throws an exception indicating that there was either 'Unmatched file' or 'Unmatched route'.
     *
     * @return void
     *
     * @throws InvalidRouteException When there's no matching `file` or `route`
     */
    protected function routing(): void {
        $this->routeMatch = $this->router->match($this->request);

        if (is_null($this->routeMatch)) {
            $status = HttpStatus::NotFound;
            $this->httpClient->send($this->errorResponse($status, 'Unmatched route'));
            throw new InvalidRouteException($status->message(), $status->value);
        }
    }

    /**
     * Sends the error response for a forbidden route.
     *
     * @return never
     *
     * @throws Throwable If the response cannot be built or sending fails.
     */
    protected function denyAccess(): never {
        $status = HttpStatus::Forbidden;
        $this->httpClient->send($this->errorResponse($status, $status->message()));
    }

    /**
     * Generates the view content.
     *
     * @return void
     *
     * @throws RuntimeException
     * @throws Throwable If controller execution or template rendering fails.
     */
    protected function rendering(): void {
        // Instantiate the controller and apply its configuration.
        $controller = new $this->routeMatch->class();
        $this->bootstrapObject($controller);

        $modelOrArray = $controller->{$this->routeMatch->method}($this->routeMatch->params);
        // Direct responses bypass model conversion and view rendering.
        if ($modelOrArray instanceof Response) {
            $this->response = $modelOrArray;

            return;
        }

        // Arrays become HTML models; anything else must already be a model.
        $model = is_array($modelOrArray) ? new HtmlModel($modelOrArray) : $modelOrArray;
        if (!$model instanceof ViewModelInterface) throw new RuntimeException('Web controllers must return a view model, array or response.');

        $this->response = $this->renderModel($model);
    }

    /**
     * Renders a view model into a response. Override to add layouts.
     *
     * @param ViewModelInterface $model Controller response model.
     *
     * @return Response
     *
     * @throws Throwable If rendering fails.
     */
    protected function renderModel(ViewModelInterface $model): Response {
        // Models without a template use the one belonging to the route.
        if ($model instanceof HtmlModel && $model->template === '' && $this->routeMatch !== null) {
            $model = clone $model;
            $model->setOption('template', $this->routeMatch->template);
        }

        $view = $this->viewManager->createView($model);
        // The request's response keeps anything the controller has set on it.
        $response = $this->response;
        $type = $response->getHeaderLine('Content-Type');
        // Replace the type assumed from the Accept header, not one set by the controller.
        if ($type === '' || $type === $this->request->getAccept()) $response->addHeader('Content-Type', $view->contentType());

        foreach($model->headers as $name => $value) $response->addHeader($name, $value);
        if ($model->status !== HttpStatus::Ok->value) $response->setStatus($model->status);

        return $response->setBody($view->render());
    }

    /**
     * Sends the response to a client.
     *
     * @return never
     */
    protected function responding(): never {
        $this->httpClient->send($this->response);
    }

    /**
     * Uses a listener-supplied route or performs routing, then tests access to it.
     *
     * @param RoutingEvent $event Current routing stage.
     *
     * @return void
     *
     * @throws InvalidRouteException If no route matches the request.
     * @throws Throwable If the access test fails.
     */
    protected function handleRoutingEvent(RoutingEvent $event): void {
        $this->request = $event->request;
        // A listener may already have supplied the route.
        if ($event->routeMatch !== null) $this->routeMatch = $event->routeMatch;
        else $this->routing();

        if (!$this->isRouteAllowed($this->routeMatch->route->getName())) $this->denyAccess();

        // Pass the matched route on to later listeners.
        $event->setRouteMatch($this->routeMatch);
    }

    /**
     * Uses a listener-supplied response or renders the matched controller.
     *
     * @param RenderingEvent $event Current rendering stage.
     *
     * @return void
     *
     * @throws Throwable If controller initialisation, execution or rendering fails.
     */
    protected function handleRenderingEvent(RenderingEvent $event): void {
        // A listener may already have supplied the response.
        if ($event->response !== null) {
            $this->response = $event->response;

            return;
        }

        $this->request = $event->request;
        $this->routeMatch = $event->routeMatch;
        $this->rendering();
        $event->setResponse($this->response);
    }

    /**
     * Sends the response unless a listener has already handled it.
     *
     * @param ResponseEvent $event Current response stage.
     *
     * @return void
     *
     * @throws Throwable If sending the response fails.
     */
    protected function handleResponseEvent(ResponseEvent $event): void {
        if ($event->isHandled()) return;

        $this->response = $event->response;
        // Sending terminates execution, so record handling before sending.
        $event->markHandled();
        $this->responding();
    }

    /**
     * Runs the application
     *
     * @return null Always null; sending the response ends the request.
     *
     * @throws RuntimeException
     * @throws InvalidRouteException
     * @throws Throwable
     */
    public function run(): mixed {
        // Request processing: listeners may replace the request.
        $requestEvent = new RequestProcessingEvent($this->request);
        $this->eventDispatcher->dispatch($requestEvent);
        $this->request = $requestEvent->request;

        // Routing: a route must be matched.
        $routingEvent = new RoutingEvent($this->request);
        $this->eventDispatcher->dispatch($routingEvent);
        if ($routingEvent->routeMatch === null) {
            $status = HttpStatus::NotFound;
            throw new InvalidRouteException($status->message(), $status->value);
        }
        $this->routeMatch = $routingEvent->routeMatch;

        // Rendering: a response must be produced.
        $renderingEvent = new RenderingEvent($this->request, $this->routeMatch);
        $this->eventDispatcher->dispatch($renderingEvent);
        if ($renderingEvent->response === null) {
            throw new RuntimeException('The rendering event did not produce an HTTP response.');
        }
        $this->response = $renderingEvent->response;

        // Response: the built-in handler sends it.
        $responseEvent = new ResponseEvent($this->response);
        $this->eventDispatcher->dispatch($responseEvent);
        if (!$responseEvent->isHandled()) {
            throw new RuntimeException('The response event did not handle the HTTP response.');
        }

        return null;
    }
}
