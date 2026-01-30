<?php
namespace Quantum\Routing;

use Closure;
use Quantum\Http\Request;

class Router
{
    protected array $routes = []; // [['method','path','handler','regex','params_keys']]

    /**
     * Register a route.
     * $handler can be a callable or "Controller@method" string.
     */
    public function add(string $method, string $path, $handler): void
    {
        $route = $this->compile($path);
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'handler' => $handler,
            'regex' => $route['regex'],
            'keys' => $route['keys']
        ];
    }

    /** Convenience methods for common HTTP methods */
    public function get(string $path, $handler): void { $this->add('GET', $path, $handler); }
    public function post(string $path, $handler): void { $this->add('POST', $path, $handler); }

    /**
     * Compile a path with {param} into regex and extract param keys.
     */
    protected function compile(string $path): array
    {
        $keys = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_-]*)\}/', function ($m) use (&$keys) {
            $keys[] = $m[1];
            return '([^\/]+)';
        }, $path);

        $regex = '#^' . $regex . '$#';
        return ['regex' => $regex, 'keys' => $keys];
    }

    /**
     * Dispatch a request. Returns [handler, params] or null.
     */
    public function dispatch(Request $request): ?array
    {
        $method = strtoupper($request->method);
        $path = $request->path;

        foreach ($this->routes as $r) {
            if ($r['method'] !== $method) {
                continue;
            }
            if (preg_match($r['regex'], $path, $matches)) {
                array_shift($matches);
                $params = [];
                foreach ($r['keys'] as $i => $key) {
                    $params[$key] = $matches[$i] ?? null;
                }
                return [$r['handler'], $params];
            }
        }
        return null;
    }
}