<?php

declare(strict_types=1);

namespace Inane\Mvc;

use Inane\Config\ConfigAware\ConfigAwareAttribute;
use Inane\Config\ConfigAware\ConfigAwareTrait;
use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Routing\RouteMatch;
use Inane\ServiceManager\ServiceManager;
use Inane\View\Model\ViewModelInterface;
use Inane\View\ViewManager;
use Throwable;

/**
 * Base class for application controllers.
 *
 * Exposes the route match, request, response, service manager and view helpers.
 *
 * @version $Version$
 */
#[ConfigAwareAttribute(false)]
abstract class AbstractController {
    use ConfigAwareTrait;

    /**
     * Route match for the current request.
     */
    protected readonly RouteMatch $routeMatch;

    /**
     * Current request.
     */
    protected readonly Request $request;

    /**
     * Current response.
     */
    protected readonly Response $response;

    /**
     * Application services.
     */
    protected readonly ServiceManager $serviceManager;

    /**
     * Request context supplying per-request state.
     */
    private readonly RequestContext $context;

    /**
     * Pulls the per-request state from the registered RequestContext, then calls initialise().
     *
     * @throws Throwable If the context is not registered or initialisation fails.
     */
    public function __construct() {
        $this->serviceManager = ServiceManager::getInstance();
        $this->context = $this->serviceManager->get(RequestContext::class);
        $this->routeMatch = $this->context->routeMatch;
        $this->request = $this->context->request;
        $this->response = $this->context->response;

        $this->initialise();
    }

    /**
     * Hook for child classes to perform their own setup.
     *
     * @return void
     *
     * @throws Throwable
     */
    protected function initialise(): void {
    }

    /**
     * View manager of the running application.
     *
     * @return ViewManager
     */
    protected function viewManager(): ViewManager {
        return $this->context->viewManager();
    }

    /**
     * Renders a view model to a string.
     *
     * @param ViewModelInterface $model Root view model.
     *
     * @return string
     *
     * @throws Throwable If rendering fails.
     */
    protected function render(ViewModelInterface $model): string {
        return $this->viewManager()->render($model);
    }
}
