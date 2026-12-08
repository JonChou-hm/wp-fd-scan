<?php

namespace Builderius\Bundle\SettingBundle\Model;

use ArrayAccess;
use Countable;
use IteratorAggregate;

interface BuilderiusSettingValuesCollectionInterface extends Countable, IteratorAggregate, ArrayAccess
{
    /**
     * Adds an element at the end of the collection.
     */
    public function add(BuilderiusSettingValueInterface $element): bool;

    /**
     * Clears the collection, removing all elements.
     */
    public function clear(): void;

    /**
     * Checks whether an element is contained in the collection.
     * This is an O(n) operation, where n is the size of the collection.
     */
    public function contains(BuilderiusSettingValueInterface $element): bool;

    /**
     * Checks whether the collection is empty (contains no elements).
     */
    public function isEmpty(): bool;

    /**
     * Removes the element at the specified index from the collection.
     */
    public function remove(int|string $key): ?BuilderiusSettingValueInterface;

    /**
     * Removes the specified element from the collection, if it is found.
     */
    public function removeElement(BuilderiusSettingValueInterface $element): bool;

    /**
     * Checks whether the collection contains an element with the specified key/index.
     */
    public function containsKey(int|string $key): bool;

    /**
     * Gets the element at the specified key/index.
     */
    public function get(int|string $key): mixed;

    /**
     * Gets all keys/indices of the collection.
     *
     * @return array The keys/indices of the collection, in the order of the corresponding
     *               elements in the collection.
     */
    public function getKeys(): array;

    /**
     * Gets all values of the collection.
     *
     * @return array The values of all elements in the collection, in the order they
     *               appear in the collection.
     */
    public function getValues(): array;

    /**
     * Sets an element in the collection at the specified key/index.
     */
    public function set(int|string $key, BuilderiusSettingValueInterface $value): void;

    /**
     * Gets a native PHP array representation of the collection.
     */
    public function toArray(): array;

    /**
     * Sets the internal iterator to the first element in the collection and returns this element.
     */
    public function first(): BuilderiusSettingValueInterface;

    /**
     * Sets the internal iterator to the last element in the collection and returns this element.
     */
    public function last(): BuilderiusSettingValueInterface;

    /**
     * Gets the key/index of the element at the current iterator position.
     */
    public function key(): int|string;

    /**
     * Gets the element of the collection at the current iterator position.
     */
    public function current(): BuilderiusSettingValueInterface;

    /**
     * Moves the internal iterator position to the next element and returns this element.
     */
    public function next(): BuilderiusSettingValueInterface;

    /**
     * Gets the index/key of a given element. The comparison of two elements is strict,
     * that means not only the value but also the type must match.
     * For objects this means reference equality.
     *
     * @param BuilderiusSettingValueInterface $element The element to search for.
     *
     * @return int|string|bool The key/index of the element or FALSE if the element was not found.
     */
    public function indexOf(BuilderiusSettingValueInterface $element): bool|int|string;

    /**
     * Extracts a slice of $length elements starting at position $offset from the Collection.
     *
     * If $length is null it returns all elements from $offset to the end of the Collection.
     * Keys have to be preserved by this method. Calling this method will only return the
     * selected slice and NOT change the elements contained in the collection slice is called on.
     *
     * @param int $offset The offset to start from.
     * @param int|null $length The maximum number of elements to return, or null for no limit.
     *
     * @return array
     */
    public function slice(int $offset, ?int $length = null): array;
}
