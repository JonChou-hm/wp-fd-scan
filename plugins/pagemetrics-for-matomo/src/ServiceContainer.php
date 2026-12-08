<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking;

use RuntimeException;

/**
 * Very small dependency container to lazily instantiate services.
 */
final class ServiceContainer
{
    /**
     * @var array<string, callable(self):mixed>
     */
    private array $factories = [];

    /**
     * @var array<string, mixed>
     */
    private array $instances = [];

    public function set(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
    }

    /**
     * @template T
     *
     * @param class-string<T>|string $id
     *
     * @return T
     */
    public function get(string $id)
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (!array_key_exists($id, $this->factories)) {
            throw new RuntimeException('Requested service is not defined.');
        }

        $this->instances[$id] = ($this->factories[$id])($this);

        return $this->instances[$id];
    }
}
