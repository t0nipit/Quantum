<?php
namespace Quantum\Http;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Quantum\Container;
use Quantum\Routing\Router;
use Quantum\Exceptions\ContainerException;
use Psr\Log\LoggerInterface;

class Kernel
{
    protected Container $container;
    protected array $middleware = [];

    /**
     * @param Container $container
     * @param array $middleware Array of middleware class names to apply
     */
    public function __construct(Container $container, array $middleware = [])
    {
        $this->container = $container;
        $this->middleware = $middleware;
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function handle(Request $request): Response
    {
        $router = $this->container->get(Router::class);
        $dispatch = $router->dispatch($request);

        if ($dispatch === null) {
            $res = new Response();
            $res->setStatus(404)->write('Not Found');
            return $res;
        }

        [$handler, $routeParams] = $dispatch;

        // attach route params to request attributes
        foreach ($routeParams as $k => $v) {
            $request = $request->withAttribute($k, $v);
        }

        $core = function (Request $req) use ($handler) : Response {
            return $this->invokeHandler($handler, $req);
        };

        // build middleware pipeline
        $pipeline = array_reduce(
            array_reverse($this->middleware),
            function ($next, $middlewareClass) {
                return function (Request $req) use ($next, $middlewareClass) {
                    $mw = $this->container->make($middlewareClass);
                    return $mw->handle($req, $next);
                };
            },
            $core
        );

        try {
            $response = $pipeline($request);
            if (! $response instanceof Response) {
                $r = new Response();
                $r->write((string)$response);
                return $r;
            }
            return $response;
        } catch (\Throwable $e) {
            $logger = $this->container->has(LoggerInterface::class) ? $this->container->get(LoggerInterface::class) : null;
            if ($logger) {
                $logger->error($e->getMessage(), ['exception' => $e]);
            }
            $r = new Response();
            $r->setStatus(500)->write('Internal Server Error');
            return $r;
        }
    }

    /**
     * Invoke a route handler. Handler is either callable, or "Controller@method" string.
     */
    protected function invokeHandler($handler, Request $request): Response
    {
        // normalize handler
        if (is_string($handler) && str_contains($handler, '@')) {
            [$controller, $method] = explode('@', $handler, 2);
            $callable = [ $controller, $method ];
        } else {
            $callable = $handler;
        }

        // If it's a controller array: instantiate controller via container
        if (is_array($callable) && is_string($callable[0])) {
            $controller = $this->container->make($callable[0]);
            $callable = [$controller, $callable[1]];
        }

        // Resolve parameters for the callable via reflection
        $params = $this->resolveCallableParameters($callable, $request);

        $result = call_user_func_array($callable, $params);

        if ($result instanceof Response) {
            return $result;
        }

        $response = new Response();
        $response->write((string)$result);
        return $response;
    }

    /**
     * Resolve parameters for a callable using reflection, injecting Request, route params, and services from container.
     */
    protected function resolveCallableParameters($callable, Request $request): array
    {
        $ref = is_array($callable)
            ? new \ReflectionMethod($callable[0], $callable[1])
            : new \ReflectionFunction($callable);

        $params = [];
        foreach ($ref->getParameters() as $p) {
            $type = $p->getType();
            $name = $p->getName();

            // request injection
            if ($type && !$type->isBuiltin() && $type->getName() === Request::class) {
                $params[] = $request;
                continue;
            }

            // route parameters by name
            if ($request->getAttribute($name) !== null) {
                $params[] = $request->getAttribute($name);
                continue;
            }

            // type-hinted services from container
            if ($type && !$type->isBuiltin() && $this->container->has($type->getName())) {
                $params[] = $this->container->get($type->getName());
                continue;
            }

            // default value
            if ($p->isDefaultValueAvailable()) {
                $params[] = $p->getDefaultValue();
                continue;
            }

            // give null as fallback
            $params[] = null;
        }
        return $params;
    }
}