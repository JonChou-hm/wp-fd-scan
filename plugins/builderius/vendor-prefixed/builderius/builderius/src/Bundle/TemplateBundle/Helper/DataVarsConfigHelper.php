<?php

namespace Builderius\Bundle\TemplateBundle\Helper;

/**
 * Reading and writing dataVars inside a STORED content config.
 *
 * Two shapes exist and they are easy to confuse. A stored config keeps each
 * dataVar compressed - `{a1: type, b1: name, c1: value, d1: variables}` - inside
 * the template's `dataVars` setting. Everything that resolves dataVars works on
 * the expanded shape instead, `{name, type, value: {query, variables}}`, built
 * by the setting's own format expression on the way out.
 *
 * Migrations and version converters see the stored shape, so this is where the
 * two are translated.
 */
final class DataVarsConfigHelper
{
    public const SETTING_NAME = 'dataVars';
    public const TYPE_FIELD = 'a1';
    public const NAME_FIELD = 'b1';
    public const VALUE_FIELD = 'c1';
    public const VARIABLES_FIELD = 'd1';

    /**
     * A config that holds global settings rather than an entity.
     *
     * A template or component config always carries `modules` and `indexes`,
     * even when empty; a Global Settings Set config carries neither, only the
     * template's settings. The owner's post type says the same thing and is
     * preferred when the caller knows it - the composite converter passes null.
     */
    public static function isGlobalSettingsConfig(array $config, ?string $ownerPostType = null): bool
    {
        if ($ownerPostType !== null) {
            return in_array($ownerPostType, ['builderius_sett_set', 'global_settings_set'], true);
        }

        return !array_key_exists('modules', $config) && !array_key_exists('indexes', $config);
    }

    public static function technology(array $config): ?string
    {
        return $config['template']['technology'] ?? null;
    }

    /** @return array<int, array<string, mixed>> */
    public static function dataVars(array $config): array
    {
        foreach ($config['template']['settings'] ?? [] as $setting) {
            if (($setting['name'] ?? null) === self::SETTING_NAME) {
                return is_array($setting['value'] ?? null) ? $setting['value'] : [];
            }
        }

        return [];
    }

    public static function findDataVar(array $config, string $name): ?array
    {
        foreach (self::dataVars($config) as $dataVar) {
            if (($dataVar[self::NAME_FIELD] ?? null) === $name) {
                return $dataVar;
            }
        }

        return null;
    }

    /** Replaces the whole dataVars list, adding the setting if it was not there. */
    public static function withDataVars(array $config, array $dataVars): array
    {
        $settings = $config['template']['settings'] ?? [];

        foreach ($settings as $i => $setting) {
            if (($setting['name'] ?? null) === self::SETTING_NAME) {
                $settings[$i]['value'] = array_values($dataVars);
                $config['template']['settings'] = $settings;

                return $config;
            }
        }

        if (empty($dataVars)) {
            return $config;
        }

        $settings[] = ['name' => self::SETTING_NAME, 'value' => array_values($dataVars)];
        $config['template']['settings'] = $settings;

        return $config;
    }

    public static function withoutDataVar(array $config, string $name): array
    {
        $dataVars = self::dataVars($config);
        $remaining = array_values(array_filter(
            $dataVars,
            static fn (array $dataVar): bool => ($dataVar[self::NAME_FIELD] ?? null) !== $name
        ));

        if (count($remaining) === count($dataVars)) {
            return $config;
        }

        return self::withDataVars($config, $remaining);
    }

    public static function withDataVar(array $config, array $dataVar): array
    {
        $name = $dataVar[self::NAME_FIELD] ?? null;
        $dataVars = self::dataVars($config);
        $replaced = false;

        foreach ($dataVars as $i => $existing) {
            if (($existing[self::NAME_FIELD] ?? null) === $name) {
                $dataVars[$i] = $dataVar;
                $replaced = true;
                break;
            }
        }

        if (!$replaced) {
            $dataVars[] = $dataVar;
        }

        return self::withDataVars($config, $dataVars);
    }

    /** Stored shape -> the shape GraphQLDataVarQueryMerger works on. */
    public static function expand(array $dataVar): array
    {
        return [
            'name' => $dataVar[self::NAME_FIELD] ?? '',
            'type' => $dataVar[self::TYPE_FIELD] ?? '',
            'value' => [
                'query' => $dataVar[self::VALUE_FIELD] ?? '',
                'variables' => $dataVar[self::VARIABLES_FIELD] ?? null,
            ],
        ];
    }

    /** ...and back, keeping whatever other keys the stored variable carried. */
    public static function collapse(array $expanded, array $original): array
    {
        $collapsed = $original;
        $collapsed[self::TYPE_FIELD] = $expanded['type'];
        $collapsed[self::NAME_FIELD] = $expanded['name'];
        $collapsed[self::VALUE_FIELD] = $expanded['value']['query'] ?? '';

        $variables = $expanded['value']['variables'] ?? null;
        if ($variables === null) {
            unset($collapsed[self::VARIABLES_FIELD]);
        } else {
            $collapsed[self::VARIABLES_FIELD] = $variables;
        }

        return $collapsed;
    }
}
