<?php
namespace Quantum\Providers;

use Quantum\Contracts\ServiceProviderInterface;
use Quantum\Container;
use Quantum\Routing\Router;
use Quantum\Http\Request;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class CoreServiceProvider implements ServiceProviderInterface
{
    /**
     * Register services in the container
     *
     * @param Container $container
     */
    public function register(Container $container): void
    {
        // Router
        $container->singleton(Router::class, function () {
            return new Router();
        });
        $container->alias('router', Router::class);

        // Request (per-request; not a shared singleton)
        $container->bind(Request::class, function () {
            return new Request();
        });

        // Response can be created directly in Kernel or injected
        // Logger
        $container->singleton(LoggerInterface::class, function () {
            return new NullLogger();
        });
    }

    /**
     * Boot services (e.g., register routes)
     *
     * @param Container $container
     */
    public function boot(Container $container): void
    {
        // Register routes here (or in a separate routes file)
        /** @var Router $router */
        $router = $container->get(Router::class);

        // example route
        $router->get('/', function (Request $request) {
            $r = new \Quantum\Http\Response();
            $r->write('Hello from framework root');
            return $r;
        });
    }
}