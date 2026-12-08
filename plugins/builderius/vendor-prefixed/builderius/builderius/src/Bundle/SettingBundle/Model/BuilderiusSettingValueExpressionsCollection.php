<?php

namespace Builderius\Bundle\SettingBundle\Model;

use ArrayIterator;

class BuilderiusSettingValueExpressionsCollection implements BuilderiusSettingValueExpressionsCollectionInterface
{
    public function __construct(private array $elements = [])
    {
    }

    public function toArray(): array
    {
        return $this->elements;
    }

    public function first(): BuilderiusSettingValueExpressionInterface
    {
        return reset($this->elements);
    }

    public function last(): BuilderiusSettingValueExpressionInterface
    {
        return end($this->elements);
    }

    /**
     * {@inheritDoc}
     */
    public function key(): int|string
    {
        return key($this->elements);
    }

    /**
     * {@inheritDoc}
     */
    public function next(): BuilderiusSettingValueExpressionInterface
    {
        return next($this->elements);
    }

    /**
     * {@inheritDoc}
     */
    public function current(): BuilderiusSettingValueExpressionInterface
    {
        return current($this->elements);
    }

    public function remove(int|string $key): ?BuilderiusSettingValueExpressionInterface
    {
        if (!isset($this->elements[$key]) && !array_key_exists($key, $this->elements)) {
            return null;
        }

        $removed = $this->elements[$key];
        unset($this->elements[$key]);

        return $removed;
    }

    public function removeElement(BuilderiusSettingValueExpressionInterface $element): bool
    {
        $key = array_search($element, $this->elements, true);

        if ($key === false) {
            return false;
        }

        unset($this->elements[$key]);

        return true;
    }

    /**
     * Required by interface ArrayAccess.
     *
     * {@inheritDoc}
     */
    public function offsetExists($offset): bool
    {
        return $this->containsKey($offset);
    }

    /**
     * Required by interface ArrayAccess.
     *
     * {@inheritDoc}
     */
    public function offsetGet($offset)
    {
        return $this->get($offset);
    }

    /**
     * Required by interface ArrayAccess.
     *
     * {@inheritDoc}
     */
    public function offsetSet($offset, $value): void
    {
        if (!isset($offset)) {
            $this->add($value);
            return;
        }

        $this->set($offset, $value);
    }

    /**
     * Required by interface ArrayAccess.
     *
     * {@inheritDoc}
     */
    public function offsetUnset($offset): void
    {
        $this->remove($offset);
    }

    public function containsKey(int|string $key): bool
    {
        return isset($this->elements[$key]) || array_key_exists($key, $this->elements);
    }

    public function contains(BuilderiusSettingValueExpressionInterface $element): bool
    {
        return in_array($element, $this->elements, true);
    }

    /**
     * {@inheritDoc}
     */
    public function indexOf(BuilderiusSettingValueExpressionInterface $element): bool|int|string
    {
        return array_search($element, $this->elements, true);
    }

    public function get(int|string $key): mixed
    {
        return $this->elements[$key] ?? null;
    }

    public function getKeys(): array
    {
        return array_keys($this->elements);
    }

    public function getValues(): array
    {
        return array_values($this->elements);
    }

    /**
     * {@inheritDoc}
     */
    public function count(): int
    {
        return count($this->elements);
    }

    public function set(int|string $key, BuilderiusSettingValueExpressionInterface $value): static
    {
        $this->elements[$key] = $value;

        return $this;
    }

    public function add(BuilderiusSettingValueExpressionInterface $element): bool
    {
        $this->elements[] = $element;

        return true;
    }

    public function isEmpty(): bool
    {
        return empty($this->elements);
    }

    /**
     * Required by interface IteratorAggregate.
     *
     * {@inheritDoc}
     */
    public function getIterator(): ArrayIterator|iterable
    {
        return new ArrayIterator($this->elements);
    }

    public function clear(): void
    {
        $this->elements = [];
    }

    /**
     * {@inheritDoc}
     */
    public function slice(int $offset, ?int $length = null): array
    {
        return array_slice($this->elements, $offset, $length, true);
    }
}
