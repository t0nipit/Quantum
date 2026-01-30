<?php
require  __DIR__ . '/../vendor/autoload.php';

use Quantum\Container;
use Quantum\Contracts\ServiceProviderInterface;
use Quantum\Http\Kernel;

// Create container
$container = new Container();

// Register providers
$providers = [
    \Quantum\Providers\CoreServiceProvider::class,
    // Add other providers here, e.g. DatabaseServiceProvider::class
];

foreach ($providers as $class) {
    /** @var ServiceProviderInterface $p */
    $p = new $class();
    $p->register($container);
}

// boot providers - optional second pass
foreach ($providers as $class) {
    $p = new $class();
    $p->boot($container);
}

// register app routes (you can load routes from a file instead)
$router = $container->get('router');
$router->get('/home', \App\Controllers\HomeController::class . '@index');
$router->get('/item/{id}', \App\Controllers\HomeController::class . '@show');

// Prepare kernel with optional middleware stack (class names)
$middleware = [
    // Example: \App\Middleware\AuthMiddleware::class,
];

$kernel = new Kernel($container, $middleware);

// Build Request from globals and handle
$request = $container->make(\Quantum\Http\Request::class);
$response = $kernel->handle($request);
$response->send();