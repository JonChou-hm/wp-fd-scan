<?php

class LSD_Controls_Presets
{
    private array $presets = [];

    /**
     * Initialize the control service.
     *
     */
    public function __construct()
    {
        $file = __DIR__ . '/presets.json';
        if (!is_file($file)) throw new RuntimeException('Control presets are unavailable.');
        $definitions = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($definitions)) throw new InvalidArgumentException('Invalid control presets.');
        foreach ($definitions as $name => $controls) $this->register($name, $controls);
    }

    /**
     * Register shared control providers.
     *
     * @param string $name Provider name.
     * @param array $controls Canonical controls.
     * @return void
     */
    public function register(string $name, array $controls): void
    {
        if (isset($this->presets[$name])) throw new InvalidArgumentException('Duplicate preset: ' . $name);
        if (!$controls) throw new InvalidArgumentException('Empty preset.');
        $ids = [];
        foreach ($controls as $control)
        {
            if (!isset($control['id']) || in_array($control['id'], $ids, true)) throw new InvalidArgumentException('Conflicting preset controls.');
            $ids[] = $control['id'];
        }
        $this->presets[$name] = $controls;
    }

    /**
     * Expand a shared preset reference.
     *
     * @param array $uses Preset references.
     * @return array
     */
    public function expand(array $uses): array
    {
        $expanded = [];
        foreach ($uses as $use)
        {
            $name = $use['name'] ?? '';
            if (!isset($this->presets[$name])) throw new InvalidArgumentException('Unknown preset: ' . $name);
            $prefix = $use['prefix'] ?? '';
            $overrides = $use['overrides'] ?? [];
            $known = [];
            foreach ($this->presets[$name] as $control)
            {
                $id = $prefix . $control['id'];
                $known[] = $id;
                $control['id'] = $id;
                if (isset($control['condition'])) $control['condition'] = self::prefix_rule($control['condition'], $prefix);
                if (isset($overrides[$id]))
                {
                    if (!is_array($overrides[$id])) throw new InvalidArgumentException('Invalid preset override.');
                    $control = array_replace($control, $overrides[$id]);
                    // A null override omits an optional preset field from the resolved control.
                    foreach ($overrides[$id] as $field => $value)
                        if ($value === null) unset($control[$field]);
                }
                $resolved_id = $control['id'];
                if (!is_string($resolved_id) || !preg_match('/^[a-z][a-z0-9_.-]*$/', $resolved_id))
                    throw new InvalidArgumentException('Invalid preset control ID.');
                if (isset($expanded[$resolved_id])) throw new InvalidArgumentException('Preset control collision: ' . $resolved_id);
                $expanded[$resolved_id] = $control;
            }
            if (array_diff(array_keys($overrides), $known)) throw new InvalidArgumentException('Preset override references an unknown control.');
        }
        return array_values($expanded);
    }

    /**
     * Apply the widget prefix to a preset rule.
     *
     * @param array $rule Preset rule.
     * @param string $prefix Widget control prefix.
     * @return array
     */
    private static function prefix_rule(array $rule, string $prefix): array
    {
        if (isset($rule['control'])) $rule['control'] = $prefix . $rule['control'];
        foreach (['all', 'any'] as $group)
        {
            if (!isset($rule[$group])) continue;
            $rule[$group] = array_map(static function (array $child) use ($prefix): array
            {
                return self::prefix_rule($child, $prefix);
            }, $rule[$group]);
        }
        if (isset($rule['not'])) $rule['not'] = self::prefix_rule($rule['not'], $prefix);
        return $rule;
    }
}
