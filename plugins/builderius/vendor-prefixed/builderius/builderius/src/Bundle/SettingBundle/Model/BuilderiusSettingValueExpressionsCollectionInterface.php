<?php

namespace Builderius\Bundle\SettingBundle\Model;

use ArrayAccess;
use Countable;
use IteratorAggregate;

interface BuilderiusSettingValueExpressionsCollectionInterface extends Countable, IteratorAggregate, ArrayAccess
{
    public function add(BuilderiusSettingValueExpressionInterface $element): bool;

    public function clear(): void;

    public function contains(BuilderiusSettingValueExpressionInterface $element): bool;

    public function isEmpty(): bool;

    public function remove(int|string $key): ?BuilderiusSettingValueExpressionInterface;


    public function removeElement(BuilderiusSettingValueExpressionInterface $element): bool;

    public function containsKey(int|string $key): bool;

    public function get(int|string $key): mixed;

    public function getKeys(): array;

    public function getValues(): array;

    public function set(int|string $key, BuilderiusSettingValueExpressionInterface $value): static;

    public function toArray(): array;

    public function first(): BuilderiusSettingValueExpressionInterface;

    public function last(): BuilderiusSettingValueExpressionInterface;

    /**
     * Gets the key/index of the element at the current iterator position.
     */
    public function key(): int|string;

    /**
     * Gets the element of the collection at the current iterator position.
     */
    public function current(): BuilderiusSettingValueExpressionInterface;

    /**
     * Moves the internal iterator position to the next element and returns this element.
     */
    public function next(): BuilderiusSettingValueExpressionInterface;

    /**
     * Gets the index/key of a given element. The comparison of two elements is strict,
     * that means not only the value but also the type must match.
     * For objects this means reference equality.
     *
     * @return int|string|bool The key/index of the element or FALSE if the element was not found.
     */
    public function indexOf(BuilderiusSettingValueExpressionInterface $element): bool|int|string;

    /**
     * Extracts a slice of $length elements starting at position $offset from the Collection.
     *
     * If $length is null it returns all elements from $offset to the end of the Collection.
     * Keys have to be preserved by this method. Calling this method will only return the
     * selected slice and NOT change the elements contained in the collection slice is called on.
     *
     * @param int $offset
     * @param int|null $length
     * @return array
     */
    public function slice(int $offset, ?int $length = null): array;
}
