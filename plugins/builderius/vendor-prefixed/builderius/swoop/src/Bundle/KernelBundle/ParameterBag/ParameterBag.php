<?php

namespace Builderius\Swoop\Bundle\KernelBundle\ParameterBag;

#[\AllowDynamicProperties]
class ParameterBag implements \IteratorAggregate, \Countable
{
    public function __construct(protected array $parameters = [])
    {
    }
    /**
     * Returns the parameters.
     */
    public function all(): array
    {
        return $this->parameters;
    }
    /**
     * Returns the parameter keys.
     */
    public function keys(): array
    {
        return array_keys($this->parameters);
    }
    /**
     * Replaces the current parameters by a new set.
     */
    public function replace(array $parameters = []): void
    {
        $this->parameters = $parameters;
    }
    /**
     * Adds parameters.
     */
    public function add(array $parameters = []): static
    {
        $this->parameters = array_replace($this->parameters, $parameters);
        return $this;
    }
    /**
     * Returns a parameter by name.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return \array_key_exists($key, $this->parameters) ? $this->parameters[$key] : $default;
    }
    /**
     * Sets a parameter by name.
     */
    public function set(string $key, mixed $value): static
    {
        $this->parameters[$key] = $value;
        return $this;
    }
    /**
     * Returns true if the parameter is defined.
     */
    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->parameters);
    }
    /**
     * Removes a parameter.
     */
    public function remove(string $key): static
    {
        unset($this->parameters[$key]);
        return $this;
    }
    /**
     * Returns the alphabetic characters of the parameter value.
     */
    public function getAlpha(string $key, string $default = ''): string
    {
        return preg_replace('/[^[:alpha:]]/', '', $this->get($key, $default));
    }
    /**
     * Returns the alphabetic characters and digits of the parameter value.
     */
    public function getAlnum(string $key, string $default = ''): string
    {
        return preg_replace('/[^[:alnum:]]/', '', $this->get($key, $default));
    }
    /**
     * Returns the digits of the parameter value.
     */
    public function getDigits(string $key, string $default = ''): string
    {
        // we need to remove - and + because they're allowed in the filter
        return str_replace(['-', '+'], '', $this->filter($key, $default, \FILTER_SANITIZE_NUMBER_INT));
    }
    /**
     * Returns the parameter value converted to integer.
     */
    public function getInt(string $key, int $default = 0): int
    {
        return (int) $this->get($key, $default);
    }
    /**
     * Returns the parameter value converted to boolean.
     */
    public function getBoolean(string $key, bool $default = \false): bool
    {
        return $this->filter($key, $default, \FILTER_VALIDATE_BOOLEAN);
    }
    /**
     * Filter key.
     *
     *@see http://php.net/manual/en/function.filter-var.php
     *
     */
    public function filter(string $key, mixed $default = null, int $filter = \FILTER_DEFAULT, array $options = []): mixed
    {
        $value = $this->get($key, $default);
        // Always turn $options into an array - this allows filter_var option shortcuts.
        if (!\is_array($options) && $options) {
            $options = ['flags' => $options];
        }
        // Add a convenience check for arrays.
        if (\is_array($value) && !isset($options['flags'])) {
            $options['flags'] = \FILTER_REQUIRE_ARRAY;
        }
        return filter_var($value, $filter, $options);
    }
    /**
     * Returns an iterator for parameters.
     *
     * @return \ArrayIterator An \ArrayIterator instance
     */
    #[\ReturnTypeWillChange]
    public function getIterator()
    {
        return new \ArrayIterator($this->parameters);
    }
    /**
     * Returns the number of parameters.
     *
     * @return int The number of parameters
     */
    #[\ReturnTypeWillChange]
    public function count()
    {
        return \count($this->parameters);
    }
}
