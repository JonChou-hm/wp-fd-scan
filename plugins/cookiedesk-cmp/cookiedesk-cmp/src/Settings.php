<?php

declare(strict_types=1);

namespace CookieDesk\WordPress;

use InvalidArgumentException;
use JsonException;

/** Configuration and resource rules form one atomic, site-local option value. */
final readonly class Settings
{
    public const SCHEMA_VERSION = 2;

    private function __construct(public Configuration $configuration, public ResourceRules $rules) {}

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return ['schema_version' => self::SCHEMA_VERSION,
            'configuration' => Configuration::defaults(), 'resource_rules' => ResourceRules::defaults()];
    }

    public static function fromStorage(mixed $value, mixed $legacyRules = ['schema_version' => 1, 'script_overrides' => [], 'style_overrides' => []]): self
    {
        if (is_array($value) && ($value['schema_version'] ?? null) === Configuration::SCHEMA_VERSION) {
            return new self(Configuration::fromArray($value), ResourceRules::fromArray($legacyRules));
        }
        if (! is_array($value) || array_diff_key($value, self::defaults()) !== []
            || array_diff_key(self::defaults(), $value) !== [] || $value['schema_version'] !== self::SCHEMA_VERSION) {
            throw new InvalidArgumentException('Invalid CookieDesk settings storage.');
        }

        return new self(Configuration::fromArray($value['configuration']), ResourceRules::fromArray($value['resource_rules']));
    }

    public static function fromForm(mixed $input): self
    {
        $fields = ['enabled', 'public_key', 'cmp_origin', 'environment', 'script_overrides', 'style_overrides'];
        if (! is_array($input) || array_keys(array_diff_key($input, array_flip($fields))) !== []
            || array_diff($fields, array_keys($input)) !== [] || ! in_array($input['enabled'], ['0', '1'], true)) {
            throw new InvalidArgumentException('Submit the complete CookieDesk settings form.');
        }
        $rules = ResourceRules::defaults();
        foreach (['script_overrides', 'style_overrides'] as $field) {
            if (! is_string($input[$field]) || strlen($input[$field]) > 32768) {
                throw new InvalidArgumentException('Resource overrides must be a JSON object of handle/category pairs.');
            }
            try {
                $decoded = json_decode($input[$field], false, 4, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new InvalidArgumentException('Resource overrides must be a JSON object of handle/category pairs.');
            }
            if (! $decoded instanceof \stdClass) {
                throw new InvalidArgumentException('Resource overrides must be a JSON object of handle/category pairs.');
            }
            $rules[$field] = (array) $decoded;
        }

        return new self(Configuration::fromArray([
            'schema_version' => Configuration::SCHEMA_VERSION, 'enabled' => $input['enabled'] === '1',
            'public_key' => $input['public_key'], 'cmp_origin' => $input['cmp_origin'], 'environment' => $input['environment'],
        ]), ResourceRules::fromArray($rules));
    }

    public static function resourceControlEnabled(mixed $value): bool
    {
        $configuration = is_array($value) && array_key_exists('configuration', $value) ? $value['configuration'] : $value;

        return ! is_array($configuration) || ($configuration['enabled'] ?? null) !== false;
    }

    public static function fallbackResourceRules(mixed $value, mixed $legacyRules): ResourceRules
    {
        $rules = is_array($value) && array_key_exists('resource_rules', $value) ? $value['resource_rules'] : $legacyRules;
        try {
            return ResourceRules::fromArray($rules);
        } catch (InvalidArgumentException) {
            return ResourceRules::quarantineInvalid($rules);
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['schema_version' => self::SCHEMA_VERSION,
            'configuration' => $this->configuration->toArray(), 'resource_rules' => $this->rules->toArray()];
    }
}
