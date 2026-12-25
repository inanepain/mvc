<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests\Event;

use Inane\Event\EventDispatcher;
use Inane\Event\Provider\ListenerProvider;
use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Mvc\Event\MvcEvent;
use Inane\Mvc\Event\Phase;
use Inane\Mvc\Event\RenderingEvent;
use Inane\Mvc\Event\RequestProcessingEvent;
use Inane\Mvc\Event\ResponseEvent;
use Inane\Mvc\Event\RoutingEvent;
use Inane\Routing\RouteMatch;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the MVC lifecycle events.
 */
final class EventsTest extends TestCase {
    /**
     * Each event reports its lifecycle phase.
     *
     * @return void
     */
    public function testPhases(): void {
        $request = new Request();
        $this->assertSame(Phase::RequestProcessing, new RequestProcessingEvent($request)->phase());
        $this->assertSame(Phase::Routing, new RoutingEvent($request)->phase());
    }

    /**
     * A new routing event has no route match yet.
     *
     * @return void
     */
    public function testRoutingEventStartsWithoutMatch(): void {
        $event = new RoutingEvent(new Request());
        $this->assertNull($event->routeMatch);
        $this->assertInstanceOf(MvcEvent::class, $event);
    }

    /**
     * Listeners may replace the request.
     *
     * @return void
     */
    public function testRequestCanBeReplaced(): void {
        $event = new RequestProcessingEvent(new Request());
        $new = new Request();
        $event->setRequest($new);
        $this->assertSame($new, $event->request);
    }

    /**
     * A listener can mark the response handled through the dispatcher.
     *
     * @return void
     */
    public function testResponseEventHandledViaDispatcher(): void {
        $provider = new ListenerProvider();
        $provider->addListener(ResponseEvent::class, fn(ResponseEvent $e) => $e->markHandled());
        $event = new ResponseEvent(new Response());
        $this->assertFalse($event->isHandled());
        new EventDispatcher($provider)->dispatch($event);
        $this->assertTrue($event->isHandled());
    }

    /**
     * Stopping propagation is recorded on the event.
     *
     * @return void
     */
    public function testPropagationCanBeStopped(): void {
        $event = new ResponseEvent(new Response());
        $event->stopPropagation();
        $this->assertTrue($event->isPropagationStopped());
    }

    /**
     * Rendering and response events report their phases.
     *
     * @return void
     */
    public function testRenderingAndResponsePhases(): void {
        $request = new Request();
        $this->assertSame(Phase::Rendering, new RenderingEvent($request, new RouteMatch([]))->phase());
        $this->assertSame(Phase::Response, new ResponseEvent(new Response())->phase());
    }

    /**
     * A routing listener can set the matched route.
     *
     * @return void
     */
    public function testRouteMatchCanBeSet(): void {
        $event = new RoutingEvent(new Request());
        $match = new RouteMatch([]);
        $event->setRouteMatch($match);
        $this->assertSame($match, $event->routeMatch);
    }

    /**
     * A rendering listener can set the response.
     *
     * @return void
     */
    public function testResponseCanBeSet(): void {
        $event = new RenderingEvent(new Request(), new RouteMatch([]));
        $this->assertNull($event->response);
        $response = new Response();
        $event->setResponse($response);
        $this->assertSame($response, $event->response);
    }
}
