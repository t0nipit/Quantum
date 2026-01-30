<?php
namespace Quantum;

use Psr\Container\ContainerInterface;
use Quantum\Exceptions\NotFoundException;
use Quantum\Exceptions\ContainerException;
use ReflectionClass;
use ReflectionFunction;
use ReflectionParameter;
use Throwable;

class Container implements ContainerInterface
{
    protected array $definitions = []; // id => ['concrete' => mixed, 'shared' => bool]
    protected array $instances = [];   // id => object
    protected array $aliases = [];     // alias => id
    protected array $resolving = [];   // stack

    /**
     * Bind a service to the container.
     *
     * @param string $id Service identifier
     * @param mixed $concrete Class name, factory callable, or instance
     * @param bool $shared Whether the service is a singleton
     */
    public function bind(string $id, $concrete = null, bool $shared = false): void
    {
        if ($concrete === null) {
            $concrete = $id;
        }
        $this->definitions[$id] = ['concrete' => $concrete, 'shared' => $shared];
        unset($this->instances[$id]);
    }

    /**
     * Bind a singleton service to the container.
     *
     * @param string $id Service identifier
     * @param mixed $concrete Class name, factory callable, or instance
     */
    public function singleton(string $id, $concrete = null): void
    {
        $this->bind($id, $concrete, true);
    }

    /**
     * Register an existing instance in the container.
     *
     * @param string $id Service identifier
     * @param object $object The instance to register
     */
    public function instance(string $id, $object): void
    {
        $this->instances[$id] = $object;
    }

    /**
     * Create an alias for a service.
     *
     * @param string $alias The alias name
     * @param string $id The service identifier
     */
    public function alias(string $alias, string $id): void
    {
        $this->aliases[$alias] = $id;
    }

    /**
     * Check if the container has a service.
     *
     * @param string $id Service identifier
     * @return bool
     */
    public function has($id): bool
    {
        $id = $this->resolveAlias($id);
        return isset($this->instances[$id]) || isset($this->definitions[$id]) || class_exists($id);
    }

    /**
     * Get a service from the container.
     *
     * @param string $id Service identifier
     * @return mixed
     * @throws NotFoundException if service not found
     */
    public function get($id)
    {
        $id = $this->resolveAlias($id);

        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (isset($this->definitions[$id])) {
            $def = $this->definitions[$id];
            $obj = $this->build($def['concrete']);
            if ($def['shared']) {
                $this->instances[$id] = $obj;
            }
            return $obj;
        }

        if (class_exists($id)) {
            $obj = $this->build($id);
            return $obj;
        }

        throw new NotFoundException("Service '{$id}' not found.");
    }

    /**
     * Create/resolves a service, allowing parameter overrides for scalars.
     *
     * @param string $id class or service id
     * @param array $params name => value, positional numeric keys also supported
     * @throws NotFoundException
     */
    public function make(string $id, array $params = [])
    {
        $id = $this->resolveAlias($id);

        // If we already have instance and no overrides -> return it
        if (isset($this->instances[$id]) && empty($params)) {
            return $this->instances[$id];
        }

        if (isset($this->definitions[$id])) {
            $def = $this->definitions[$id];
            // if concrete is callable and user passed params -> call wrapper that injects params
            if (is_callable($def['concrete'])) {
                $factory = $def['concrete'];
                $object = $factory($this, $params);
            } else {
                $object = $this->build($def['concrete'], $params);
            }
            if ($def['shared']) {
                $this->instances[$id] = $object;
            }
            return $object;
        }

        if (class_exists($id)) {
            return $this->build($id, $params);
        }

        throw new NotFoundException("Service '{$id}' not found for make().");
    }

    /**
     * Build a service from concrete definition.
     *
     * @param mixed $concrete Class name, factory callable, or instance
     * @param array $overrides Parameter overrides
     * @return object
     * @throws ContainerException
     */
    protected function build($concrete, array $overrides = [])
    {
        if (is_object($concrete) && !is_callable($concrete)) {
            return $concrete;
        }

        if (is_callable($concrete)) {
            try {
                $r = new ReflectionFunction($concrete);
                // If factory accepts container and optional params, call accordingly
                $args = [];
                $params = $r->getParameters();
                foreach ($params as $p) {
                    $name = $p->getName();
                    $type = $p->getType();
                    if ($type && ! $type->isBuiltin() && $this->has($type->getName())) {
                        $args[] = $this->get($type->getName());
                        continue;
                    }
                    // pass container if requested
                    if ($type && $type->getName() === self::class) {
                        $args[] = $this;
                        continue;
                    }
                    // if override exists by name, pass it
                    if (array_key_exists($name, $overrides)) {
                        $args[] = $overrides[$name];
                        continue;
                    }
                    if ($p->isDefaultValueAvailable()) {
                        $args[] = $p->getDefaultValue();
                        continue;
                    }
                    // no way to satisfy param; give null
                    $args[] = null;
                }
                return $concrete(...$args);
            } catch (Throwable $e) {
                throw new ContainerException('Factory threw exception: ' . $e->getMessage(), 0, $e);
            }
        }

        if (is_string($concrete) && class_exists($concrete)) {
            return $this->buildClass($concrete, $overrides);
        }

        throw new ContainerException('Unable to build service.');
    }

    /**
     * Build a class instance with dependency resolution.
     *
     * @param string $class Class name
     * @param array $overrides Parameter overrides
     * @return object
     * @throws ContainerException
     */
    protected function buildClass(string $class, array $overrides = []): object
    {
        if (in_array($class, $this->resolving, true)) {
            $path = implode(' -> ', array_merge($this->resolving, [$class]));
            throw new ContainerException("Circular dependency detected: {$path}");
        }

        $this->resolving[] = $class;

        try {
            $ref = new ReflectionClass($class);
            if (! $ref->isInstantiable()) {
                throw new ContainerException("Class {$class} is not instantiable.");
            }

            $constructor = $ref->getConstructor();
            if ($constructor === null) {
                array_pop($this->resolving);
                $obj = $ref->newInstance();
                return $obj;
            }

            $params = $constructor->getParameters();
            $args = $this->resolveParameters($params, $overrides);

            $obj = $ref->newInstanceArgs($args);
            array_pop($this->resolving);
            return $obj;
        } catch (Throwable $e) {
            array_pop($this->resolving);
            throw new ContainerException("Failed building {$class}: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Resolve constructor parameters.
     *
     * @param ReflectionParameter[] $params
     * @param array $overrides
     * @return array
     * @throws ContainerException
     */
    protected function resolveParameters(array $params, array $overrides = []): array
    {
        $resolved = [];
        foreach ($params as $param) {
            $name = $param->getName();
            $type = $param->getType();

            if (array_key_exists($name, $overrides)) {
                $resolved[] = $overrides[$name];
                continue;
            }

            // numeric override support: param position
            // (not implemented here; could be added if needed)

            if ($type && ! $type->isBuiltin()) {
                $typeName = $type->getName();
                if ($this->has($typeName)) {
                    $resolved[] = $this->get($typeName);
                    continue;
                }
                if (class_exists($typeName)) {
                    $resolved[] = $this->build($typeName);
                    continue;
                }
                if ($param->isDefaultValueAvailable()) {
                    $resolved[] = $param->getDefaultValue();
                    continue;
                }
                throw new ContainerException("Unable to resolve parameter \${$name} (type {$typeName}).");
            }

            if ($param->isDefaultValueAvailable()) {
                $resolved[] = $param->getDefaultValue();
                continue;
            }

            throw new ContainerException("Unable to resolve parameter \${$name}: no type and no default.");
        }
        return $resolved;
    }

    /**
     * Resolve alias to actual service id.
     */
    protected function resolveAlias(string $id): string
    {
        return $this->aliases[$id] ?? $id;
    }

    /**
     * Extend an existing binding (decorator).
     */
    public function extend(string $id, callable $callable): void
    {
        $id = $this->resolveAlias($id);
        if (!isset($this->definitions[$id]) && !isset($this->instances[$id]) && !class_exists($id)) {
            throw new NotFoundException("Cannot extend unknown service {$id}.");
        }

        $prev = $this->definitions[$id]['concrete'] ?? $this->instances[$id] ?? $id;

        $this->definitions[$id] = [
            'concrete' => function ($c) use ($callable, $prev) {
                $previous = is_string($prev) && $c->has($prev) ? $c->get($prev) : $prev;
                return $callable($previous, $c);
            },
            'shared' => $this->definitions[$id]['shared'] ?? false,
        ];

        unset($this->instances[$id]);
    }
}