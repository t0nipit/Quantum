<?php
namespace Quantum\Http;

class Request
{
    public string $method;
    public string $path;
    public array $query = [];
    public array $post = [];
    public array $server = [];
    public array $headers = [];
    public array $attributes = []; // route params, etc.

    /*
     * Constructor to initialize the Request object.
     * If no parameters are provided, it uses the global PHP superglobals.
     */
    public function __construct(array $server = null, array $get = null, array $post = null, array $headers = null)
    {
        $server = $server ?? $_SERVER;
        $this->server = $server;
        $this->method = $server['REQUEST_METHOD'] ?? 'GET';
        $uri = $server['REQUEST_URI'] ?? '/';
        $this->path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $this->query = $get ?? $_GET;
        $this->post = $post ?? $_POST;
        $this->headers = $headers ?? $this->parseHeaders();
    }

    /*
    * Parse HTTP headers from $_SERVER superglobal
    */
    protected function parseHeaders(): array
    {
        $headers = [];
        foreach ($this->server as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($k, 5)))));
                $headers[$name] = $v;
            }
        }
        return $headers;
    }

    /*
     * Return a new instance with the specified attribute added.
     */
    public function withAttribute(string $key, $value): self
    {
        $clone = clone $this;
        $clone->attributes[$key] = $value;
        return $clone;
    }

    /*
     * Get an attribute value by key, or default if not set.
     */
    public function getAttribute(string $key, $default = null)
    {
        return $this->attributes[$key] ?? $default;
    }
}