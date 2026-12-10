<?php

/** Builder saved paths, historical owners, and native field overrides. */
class LSD_Controls_Mapping
{
    /** Apply historical native field exceptions to a canonical control. */
    public static function native_control(array $control, array $mapping): array
    {
        foreach (['type', 'label', 'options', 'description', 'condition'] as $key)
        {
            if (!array_key_exists($key, $mapping)) continue;
            if ($mapping[$key] === null) unset($control[$key]);
            else $control[$key] = $mapping[$key];
        }
        if (array_key_exists('options', $mapping)) unset($control['optionsProvider']);
        return $control;
    }

    /**
     * Assign a deterministic native ID and saved path to a new control.
     *
     * @param string $widget
     * @param array $control
     * @param string $builder
     * @return array
     */
    public static function for_control(string $widget, array $control, string $builder): array
    {
        // Reuse native saved paths for builder-owned controls.
        if (!in_array($builder, LSD_Controls_Registry::builders(), true)) throw new InvalidArgumentException('Unknown builder: ' . $builder . '.');
        $native = $control['nativeEquivalents'][$builder] ?? null;
        if ($builder === 'elementor' && ($native['group'] ?? '') === 'responsive_visibility')
            return [
                'ids' => [$native['nativeId']],
                'path' => [$native['nativeId']],
                'boolean' => ['false' => '', 'true' => $native['returnValue']],
                'origin' => 'native',
            ];
        if ($builder === 'block' && ($native['group'] ?? '') === 'background' && ($native['element'] ?? '') === 'wrapper')
        {
            if ($control['scope'] !== 'style' || $control['type'] !== 'color'
                || ($control['css']['property'] ?? '') !== 'background-color'
                || isset($control['responsive']) || isset($control['states']))
                throw new InvalidArgumentException('Block background equivalence requires a non-responsive background color.');
            return ['ids' => ['style'], 'path' => ['style', 'color', 'background'], 'origin' => 'native'];
        }

        // Assign a deterministic path to newly generated controls.
        $id = 'lsd_uwcs_' . str_replace(['-', '.'], '_', $widget) . '_' . str_replace(['-', '.'], '_', $control['id']);

        switch ($builder)
        {
            case 'lsdtb': $path = ['settings', $control['scope'], $id]; break;
            case 'divi5': $path = ['module', 'advanced', $id, 'desktop', 'value']; break;
            default: $path = [$id]; break;
        }

        $mapping = ['ids' => [$id], 'path' => $path, 'origin' => 'new'];
        if ($control['type'] === 'switch') $mapping['boolean'] = self::boolean($builder);
        if ($builder === 'bricks' && !empty($control['nativeFormat']['bricks']['runtimeCss']) && isset($control['responsive']))
            $mapping['responsive'] = [
                'tablet' => [$id . ':tablet_portrait'],
                'phone' => [$id . ':mobile_landscape'],
            ];

        return $mapping;
    }

    /**
     * Return the native switch values shared by top-level and nested fields.
     *
     * @param string $builder
     * @return array
     */
    public static function boolean(string $builder): array
    {
        $values = [
            'elementor' => ['true' => 'yes', 'false' => ''],
            'bricks' => ['true' => 1, 'false' => 0],
            'divi4' => ['true' => 'on', 'false' => 'off'],
            'lsdtb' => ['true' => 1, 'false' => 0],
            'divi5' => ['true' => 'on', 'false' => 'off'],
            'block' => ['true' => true, 'false' => false],
        ];
        if (!isset($values[$builder])) throw new InvalidArgumentException('Unknown builder: ' . $builder . '.');
        return $values[$builder];
    }

    /**
     * Share equivalent Content owners while retaining each builder's saved key.
     *
     * @param string $widget
     * @param array $control
     * @param string $builder
     * @return ?array
     */
    public static function content_equivalent(string $widget, array $control, string $builder): ?array
    {
        // Match canonical content aliases to existing builder controls.
        $id = $control['id'];
        $owner = null;
        if ($widget === 'attributes')
        {
            if (in_array($builder, ['elementor', 'bricks', 'divi4', 'divi5'], true)
                && $id === 'attribute_layout') $owner = 'layout';
        }

        return $owner === null ? null : ['group' => 'control', 'element' => 'module',
            'state' => 'normal', 'control' => $owner];
    }

}
