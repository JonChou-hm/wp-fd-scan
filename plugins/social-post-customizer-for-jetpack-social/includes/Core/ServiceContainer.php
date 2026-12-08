<?php
/**
 * Service Container
 *
 * Dependency Injection Container.
 *
 * @package JetpackSocialPostCustomizer
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

use InvalidArgumentException;

defined('ABSPATH') || exit;

final class ServiceContainer
{
    /** @var array<string, callable(self):object> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $instances = [];

    public function singleton(string $id, callable $factory): void
    {
        if ($this->has($id)) {
            throw new InvalidArgumentException(
                'Service is already registered.'
            );
        }
        $this->bindings[$id] = $factory;
    }

    public function bind(string $id, callable $factory): void
    {
        $this->bindings[$id] = $factory;
    }

    public function alias(string $alias, string $target): void
    {
        $this->bindings[$alias] = static fn(self $container): object => $container->get($target);
    }

    public function has(string $id): bool
    {
        return isset($this->bindings[$id]) || isset($this->instances[$id]);
    }

    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (!isset($this->bindings[$id])) {
            throw new InvalidArgumentException(
                'Service is not registered.'
            );
        }

        $factory = $this->bindings[$id];
        $this->instances[$id] = $factory($this);

        return $this->instances[$id];
    }

    public function forget(string $id): void
    {
        unset($this->instances[$id]);
    }

    public function flush(): void
    {
        $this->bindings = [];
        $this->instances = [];
    }

    /** @return string[] */
    public function keys(): array
    {
        return array_keys($this->bindings);
    }
}
