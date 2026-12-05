<?php

declare(strict_types=1);

namespace Inane\Mvc\Tests\Event;

use Inane\Event\EventDispatcher;
use Inane\Event\Provider\ListenerProvider;
use Inane\Http\Request;
use Inane\Http\Response;
use Inane\Mvc\Event\MvcEvent;
use Inane\Mvc\Event\Phase;
use Inane\Mvc\Event\RequestProcessingEvent;
use Inane\Mvc\Event\ResponseEvent;
use Inane\Mvc\Event\RoutingEvent;
use PHPUnit\Framework\TestCase;

final class EventsTest extends TestCase {
    public function testPhases(): void {
        $request = new Request();
        $this->assertSame(Phase::RequestProcessing, new RequestProcessingEvent($request)->phase());
        $this->assertSame(Phase::Routing, new RoutingEvent($request)->phase());
    }

    public function testRoutingEventStartsWithoutMatch(): void {
        $event = new RoutingEvent(new Request());
        $this->assertNull($event->routeMatch);
        $this->assertInstanceOf(MvcEvent::class, $event);
    }

    public function testRequestCanBeReplaced(): void {
        $event = new RequestProcessingEvent(new Request());
        $new = new Request();
        $event->setRequest($new);
        $this->assertSame($new, $event->request);
    }

    public function testResponseEventHandledViaDispatcher(): void {
        $provider = new ListenerProvider();
        $provider->addListener(ResponseEvent::class, fn(ResponseEvent $e) => $e->markHandled());
        $event = new ResponseEvent(new Response());
        $this->assertFalse($event->isHandled());
        new EventDispatcher($provider)->dispatch($event);
        $this->assertTrue($event->isHandled());
    }

    public function testPropagationCanBeStopped(): void {
        $event = new ResponseEvent(new Response());
        $event->stopPropagation();
        $this->assertTrue($event->isPropagationStopped());
    }
}
