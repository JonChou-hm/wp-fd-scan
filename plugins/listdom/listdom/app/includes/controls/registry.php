<?php

class LSD_Controls_Registry
{
    private array $widgets = [];
    private array $targets = [];
    private array $compatibility = [];
    private array $options = [];
    private array $features = [];
    private bool $defer_options = false;
    private LSD_Controls_Presets $presets;

    /**
     * Initialize the control service.
     *
     */
    public function __construct()
    {
        $this->presets = new LSD_Controls_Presets();
    }

    /**
     * Create a registry from widget definitions.
     *
     * @param string $directory Definitions directory.
     * @param array $addons Addon definitions directories.
     * @param ?string $common_file Shared metadata file.
     * @return self
     */
    public static function from_definitions(string $directory, array $addons = [], ?string $common_file = null): self
    {
        $registry = new self();
        $registry->import(LSD_Controls_Compiler::catalog($directory, $addons, $common_file, $registry->presets));
        return $registry;
    }

    /**
     * Load compiled widgets, targets, and mappings.
     *
     * @param array $catalog Compiled catalog.
     * @return void
     */
    private function import(array $catalog): void
    {
        if (($catalog['version'] ?? null) !== 1) throw new RuntimeException('Invalid widget catalog version.');

        // Register and resolve semantic style targets.
        foreach ($catalog['targets'] ?? [] as $id => $selectors) $this->register_target($id, $selectors);
        foreach ($this->targets as $id => $selectors)
        {
            if (!isset($selectors['ref'])) continue;
            $resolved = false;
            foreach (self::builders() as $builder)
            {
                try
                {
                    LSD_Controls_Style::selectors($this->targets, $id, $builder);
                    $resolved = true;
                }
                catch (LogicException $error)
                {
                    if (strpos($error->getMessage(), 'No style target mapping') !== 0) throw $error;
                }
            }
            if (!$resolved) throw new LogicException('Semantic style target reference has no mapped builder: ' . $id . '.');
        }

        // Register widgets, extensions, and historical mappings.
        foreach ($catalog['widgets'] ?? [] as $widget) $this->register_widget($widget);
        foreach ($catalog['extensions'] ?? [] as $widget => $extension)
        {
            $this->extend_widget($widget, $extension['controls'] ?? [], $extension['overrides'] ?? []);
        }
        foreach ($catalog['compatibility'] ?? [] as $widget => $controls)
        {
            foreach ($controls as $control => $builders)
            {
                foreach ($builders as $builder => $mapping) $this->register_compatibility($widget, $control, $builder, $mapping);
            }
        }
    }

    /**
     * Register an expanded widget definition.
     *
     * @param array $widget Expanded widget definition.
     * @return void
     */
    public function register_widget(array $widget): void
    {
        $id = $widget['id'] ?? '';
        if (!is_string($id)) throw new InvalidArgumentException('Invalid widget ID.');
        if (isset($this->widgets[$id])) throw new InvalidArgumentException('Duplicate widget: ' . $id);
        $widget['controls'] = array_merge($widget['controls'] ?? [], $this->presets->expand($widget['uses'] ?? []));
        LSD_Controls_Validator::widget($widget, $this->targets);
        $this->widgets[$id] = $widget;
    }

    /**
     * Add addon controls to an existing widget.
     *
     * @param string $id Identifier.
     * @param array $controls Canonical controls.
     * @param array $overrides Control overrides.
     * @return void
     */
    public function extend_widget(string $id, array $controls, array $overrides = []): void
    {
        if (!isset($this->widgets[$id])) throw new InvalidArgumentException('Unknown widget: ' . $id);

        // Add controls and apply supported overrides.
        $widget = $this->widgets[$id];
        $by_id = [];
        foreach ($widget['controls'] as $index => $control) $by_id[$control['id']] = $index;
        foreach ($controls as $control)
        {
            if (isset($by_id[$control['id'] ?? ''])) throw new InvalidArgumentException('Duplicate extended control.');
            $widget['controls'][] = $control;
        }
        foreach ($overrides as $control_id => $changes)
        {
            if (!isset($by_id[$control_id]) || !is_array($changes) || array_key_exists('id', $changes)) throw new InvalidArgumentException('Invalid control override.');
            $index = $by_id[$control_id];
            $widget['controls'][$index] = array_replace($widget['controls'][$index], $changes);
        }

        LSD_Controls_Validator::widget($widget, $this->targets);
        $this->widgets[$id] = $widget;
    }

    /**
     * Register semantic CSS selectors.
     *
     * @param string $id Identifier.
     * @param array $selectors CSS selectors.
     * @return void
     */
    public function register_target(string $id, array $selectors): void
    {
        if (!preg_match('/^[a-z][a-z0-9_.-]*$/', $id) || isset($this->targets[$id])) throw new InvalidArgumentException('Duplicate or invalid style target.');

        // Store aliases or validate each builder selector.
        if (isset($selectors['ref']))
        {
            if (count($selectors) !== 1 || !is_string($selectors['ref'])
                || !preg_match('/^[a-z][a-z0-9_.-]*$/', $selectors['ref']))
                throw new InvalidArgumentException('Invalid semantic style target reference: ' . $id . '.');
            $this->targets[$id] = $selectors;
            return;
        }
        foreach ($selectors as $builder => $values)
        {
            if (!in_array($builder, self::builders(), true) || !is_array($values)) throw new InvalidArgumentException('Invalid style target mapping: ' . $id . '/' . $builder . '.');
            $seen = [];
            foreach ($values as $selector)
            {
                if (!is_string($selector)) throw new InvalidArgumentException('Invalid style selector: ' . $id . '/' . $builder . '.');
                LSD_Controls_Style::selector($selector);
                if (isset($seen[$selector])) throw new InvalidArgumentException('Duplicate style selector: ' . $id . '/' . $builder . '.');
                $seen[$selector] = true;
            }
        }

        $this->targets[$id] = $selectors;
    }

    /**
     * Register a historical saved-value mapping.
     *
     * @param string $widget Widget ID.
     * @param string $control Canonical control.
     * @param string $builder Builder ID.
     * @param array $mapping Historical mapping.
     * @return void
     */
    public function register_compatibility(string $widget, string $control, string $builder, array $mapping): void
    {
        // Validate the owner, saved path, and aliases.
        $name = $widget . '/' . $control . '/' . $builder;
        if (!isset($this->widgets[$widget]) || !in_array($builder, self::builders(), true)) throw new InvalidArgumentException('Invalid compatibility mapping: ' . $name . '.');
        if (!in_array($control, array_column($this->widgets[$widget]['controls'], 'id'), true)) throw new InvalidArgumentException('Compatibility control is missing: ' . $name . '.');
        if (isset($this->compatibility[$widget][$control][$builder])) throw new InvalidArgumentException('Duplicate compatibility mapping: ' . $name . '.');
        if (empty($mapping['path']) || !is_array($mapping['path']) || empty($mapping['ids']) || !is_array($mapping['ids'])) throw new InvalidArgumentException('Compatibility path or saved ID is missing: ' . $name . '.');
        foreach ($mapping['path'] as $part)
        {
            if (!is_string($part) || $part === '') throw new InvalidArgumentException('Invalid compatibility path: ' . $name . '.');
        }
        foreach ($mapping['ids'] as $id)
        {
            if (!is_string($id) || $id === '') throw new InvalidArgumentException('Invalid saved control ID: ' . $name . '.');
            foreach ($this->compatibility[$widget] ?? [] as $other => $builders)
            {
                if (isset($builders[$builder]) && in_array($id, $builders[$builder]['ids'], true))
                    throw new InvalidArgumentException('Conflicting saved control ID for ' . $name . ' and ' . $other . '.');
            }
        }
        if (count(array_unique($mapping['ids'])) !== count($mapping['ids']) || !array_intersect($mapping['ids'], $mapping['path']))
            throw new InvalidArgumentException('Invalid saved control aliases or path: ' . $name . '.');

        // Check optional value formats and overrides.
        if (isset($mapping['defaults']) && !is_array($mapping['defaults'])) throw new InvalidArgumentException('Invalid compatibility defaults: ' . $name . '.');
        if (isset($mapping['type']) && !in_array($mapping['type'], ['choice', 'number', 'switch', 'text', 'url', 'dimension', 'spacing', 'border'], true))
            throw new InvalidArgumentException('Invalid native control type override: ' . $name . '.');
        if (isset($mapping['label']) && (!is_array($mapping['label']) || !is_string($mapping['label']['text'] ?? null)))
            throw new InvalidArgumentException('Invalid native control label override: ' . $name . '.');
        if (isset($mapping['options']) && !is_array($mapping['options']))
            throw new InvalidArgumentException('Invalid native control options override: ' . $name . '.');
        if (isset($mapping['legacyCanonicalId']) && (!is_string($mapping['legacyCanonicalId']) || $mapping['legacyCanonicalId'] === ''))
            throw new InvalidArgumentException('Invalid historical canonical control ID: ' . $name . '.');
        foreach (['description', 'condition'] as $field)
            if (isset($mapping[$field]) && !is_array($mapping[$field]))
                throw new InvalidArgumentException('Invalid native control ' . $field . ' override: ' . $name . '.');
        if (isset($mapping['runtimeDefault']) && ($builder !== 'block' || !is_string($mapping['runtimeDefault'])
            || $mapping['runtimeDefault'] !== 'listdom.display_multiple_categories'))
            throw new InvalidArgumentException('Invalid runtime default provider: ' . $name . '.');
        if (isset($mapping['values']))
        {
            if (!is_array($mapping['values']) || !$mapping['values'] || count(array_unique($mapping['values'])) !== count($mapping['values']))
                throw new InvalidArgumentException('Invalid choice value encoding: ' . $name . '.');
            foreach ($mapping['values'] as $canonical => $native)
                if (!is_string($canonical) || $canonical === '' || !is_string($native) || $native === '')
                    throw new InvalidArgumentException('Invalid choice value encoding: ' . $name . '.');
        }
        if (isset($mapping['boolean']))
        {
            $boolean = $mapping['boolean'];
            if (!is_array($boolean) || !array_key_exists('true', $boolean) || !array_key_exists('false', $boolean)
                || !is_scalar($boolean['true']) || !is_scalar($boolean['false']) || $boolean['true'] === $boolean['false'])
                throw new InvalidArgumentException('Invalid boolean encoding: ' . $name . '.');
        }
        if (isset($mapping['responsive']))
        {
            if (!is_array($mapping['responsive']) || array_diff(array_keys($mapping['responsive']), ['tablet', 'phone']))
                throw new InvalidArgumentException('Invalid responsive compatibility paths: ' . $name . '.');
            foreach ($mapping['responsive'] as $path)
            {
                if (!is_array($path) || !$path || count(array_filter($path, static function ($part): bool { return is_string($part) && $part !== ''; })) !== count($path))
                    throw new InvalidArgumentException('Invalid responsive compatibility path: ' . $name . '.');
            }
        }
        if (isset($mapping['legacyPaths']))
        {
            if (!is_array($mapping['legacyPaths']) || !$mapping['legacyPaths'])
                throw new InvalidArgumentException('Invalid legacy paths: ' . $name . '.');
            foreach ($mapping['legacyPaths'] as $path)
            {
                if (!is_array($path) || !$path || count(array_filter($path, static function ($part): bool { return is_string($part) && $part !== ''; })) !== count($path)
                    || $path === $mapping['path'])
                    throw new InvalidArgumentException('Invalid legacy path: ' . $name . '.');
            }
        }
        if (isset($mapping['legacyCss']))
        {
            if (empty($mapping['legacyPaths']) || !is_array($mapping['legacyCss'])
                || $this->control($widget, $control)['scope'] !== 'style')
                throw new InvalidArgumentException('Invalid legacy CSS mapping: ' . $name . '.');
        }
        if (isset($mapping['legacyComponents']))
        {
            $fields = array_column($this->control($widget, $control)['valueShape'] ?? [], 'id');
            if (!$fields || !is_array($mapping['legacyComponents']) || !$mapping['legacyComponents'])
                throw new InvalidArgumentException('Invalid legacy component mapping: ' . $name . '.');
            foreach ($mapping['legacyComponents'] as $field => $component)
            {
                $path = is_array($component) ? ($component['path'] ?? null) : null;
                if (!in_array($field, $fields, true) || !is_array($component)
                    || array_diff(array_keys($component), ['path', 'legacyPaths', 'unit', 'type', 'responsive', 'sourceKey'])
                    || !is_array($path) || !$path
                    || count(array_filter($path, static function ($part): bool { return is_string($part) && $part !== ''; })) !== count($path)
                    || (isset($component['legacyPaths']) && (!is_array($component['legacyPaths'])
                        || count(array_filter($component['legacyPaths'], static function ($legacy_path): bool {
                            return is_array($legacy_path) && $legacy_path
                                && count(array_filter($legacy_path, static function ($part): bool {
                                    return is_string($part) && $part !== '';
                                })) === count($legacy_path);
                        })) !== count($component['legacyPaths'])))
                    || (isset($component['unit']) && !in_array($component['unit'], ['px', 'em', 'rem', '%'], true))
                    || (isset($component['sourceKey']) && (!is_string($component['sourceKey']) || $component['sourceKey'] === ''))
                    || (isset($component['type']) && !in_array($component['type'], ['text', 'choice', 'dimension'], true))
                    || (isset($component['responsive']) && $component['responsive'] !== true))
                    throw new InvalidArgumentException('Invalid legacy component field: ' . $name . '/' . $field . '.');
            }
        }

        $this->compatibility[$widget][$control][$builder] = $mapping;
    }

    /**
     * Register a choice provider.
     *
     * @param string $id Identifier.
     * @param callable $provider Choice provider.
     * @return void
     */
    public function register_options(string $id, callable $provider): void
    {
        if (!preg_match('/^[a-z][a-z0-9_.-]*$/', $id) || isset($this->options[$id])) throw new InvalidArgumentException('Duplicate or invalid options provider: ' . $id . '.');
        $this->options[$id] = $provider;
    }

    /**
     * Return choices for a canonical control.
     *
     * @param string $widget Widget ID.
     * @param string $control Canonical control.
     * @param array $args Builder arguments.
     * @return array
     */
    public function options(string $widget, string $control, array $args = []): array
    {
        return $this->field_options($widget, $control, $this->control($widget, $control), $args);
    }

    /**
     * Check whether a choice provider exists.
     *
     * @param string $id Identifier.
     * @return bool
     */
    public function has_options_provider(string $id): bool
    {
        return isset($this->options[$id]);
    }

    /**
     * Translate fields without querying site data during a source build.
     *
     * @param callable $callback
     */
    public function with_deferred_options(callable $callback)
    {
        $previous = $this->defer_options;
        $this->defer_options = true;
        try { return $callback(); }
        finally { $this->defer_options = $previous; }
    }

    /**
     * Resolve historical choice labels with the owning builder's translation settings.
     *
     * @param string $widget
     * @param array $control
     * @param string $builder
     * @param array $mapping
     * @return array
     */
    public function mapped_options(string $widget, array $control, string $builder, array $mapping): array
    {
        if (!array_key_exists('options', $mapping)) $options = $this->options($widget, $control['id'], ['builder' => $builder]);
        else
        {
            $ui = $this->get($widget)['ui'][$builder] ?? [];
            $label = $mapping['label'] ?? $control['label'];
            $domain = $label['domain'] ?? ($ui['labelDomain'] ?? LSD_Controls_Labels::domain($builder));
            $escape = $label['escapeHtml'] ?? ($ui['escapeHtml'] ?? in_array($builder, ['elementor', 'bricks', 'divi4', 'lsdtb'], true));
            $options = LSD_Controls_Labels::options($mapping['options'], $domain, (bool) $escape);
        }

        // Display the builder's saved option values for a mapped choice.
        if (!isset($mapping['values'])) return $options;
        $native = [];
        foreach ($options as $value => $label) $native[$mapping['values'][$value] ?? $value] = $label;
        return $native;
    }

    /**
     * Resolve static or dynamic choices for a nested canonical field.
     *
     * @param string $widget
     * @param string $control
     * @param array $definition
     * @param array $args
     * @return array
     */
    public function field_options(string $widget, string $control, array $definition, array $args = []): array
    {
        if (isset($definition['options']))
        {
            $builder = $args['builder'] ?? '';
            $ui = $this->get($widget)['ui'][$builder] ?? [];
            $domain = $definition['label']['domain'] ?? ($ui['labelDomain'] ?? LSD_Controls_Labels::domain($builder));
            $escape = $definition['label']['escapeHtml'] ?? ($ui['escapeHtml'] ?? in_array($builder, ['elementor', 'bricks', 'divi4', 'lsdtb'], true));
            $options = LSD_Controls_Labels::options($definition['options'], $domain, (bool) $escape);
            $allowed = $definition['nativeFormat'][$builder]['allowedOptions'] ?? null;
            return $allowed === null ? $options : array_intersect_key($options, array_flip($allowed));
        }
        $id = $definition['optionsProvider'] ?? '';
        if (!isset($this->options[$id]))
        {
            if ($this->defer_options) throw new LogicException('Dynamic options provider is unavailable for ' . $widget . '/' . $control . ': ' . $id . '.');
            return [];
        }
        if ($this->defer_options) return [];
        try { $options = call_user_func($this->options[$id], $widget, $control, $args); }
        catch (Throwable $error)
        {
            error_log('Listdom control options ' . $widget . '/' . $control . ': ' . $error->getMessage());
            return [];
        }
        return is_array($options) ? $options : [];
    }

    /**
     * Register an availability check.
     *
     * @param string $id Identifier.
     * @param callable $available Availability callback.
     * @return void
     */
    public function register_feature(string $id, callable $available): void
    {
        if (isset($this->features[$id])) throw new InvalidArgumentException('Duplicate feature provider.');
        $this->features[$id] = $available;
    }

    /**
     * Check whether a widget and its requirements are available.
     *
     * @param string $id Identifier.
     * @return bool
     */
    public function available(string $id): bool
    {
        $widget = $this->get($id);
        foreach ($widget['requires'] ?? [] as $feature)
        {
            if (!isset($this->features[$feature]) || !call_user_func($this->features[$feature])) return false;
        }
        return true;
    }

    /**
     * Check whether a control applies to a builder.
     *
     * @param string $widget Widget ID.
     * @param string $id Identifier.
     * @param ?string $builder Builder ID.
     * @return bool
     */
    public function control_available(string $widget, string $id, ?string $builder = null): bool
    {
        if (!$this->available($widget)) return false;
        $control = $this->control($widget, $id);
        foreach ($control['requires'] ?? [] as $feature)
        {
            if (!isset($this->features[$feature]) || !call_user_func($this->features[$feature])) return false;
        }
        // An unbound builder feature is unresolved in source-only catalogs; live registries bind it.
        foreach ($control['builderRequires'][$builder] ?? [] as $feature)
        {
            if (isset($this->features[$feature]) && !call_user_func($this->features[$feature])) return false;
        }
        return true;
    }

    /**
     * Return a widget definition.
     *
     * @param string $id Identifier.
     * @return array
     */
    public function get(string $id): array
    {
        if (!isset($this->widgets[$id])) throw new InvalidArgumentException('Unknown widget: ' . $id);
        return $this->widgets[$id];
    }

    /**
     * Return one canonical control.
     *
     * @param string $widget Widget ID.
     * @param string $id Identifier.
     * @return array
     */
    public function control(string $widget, string $id): array
    {
        foreach ($this->get($widget)['controls'] as $control) if ($control['id'] === $id) return $control;
        throw new InvalidArgumentException('Unknown control: ' . $id);
    }

    /**
     * Return all expanded widgets.
     *
     * @return array
     */
    public function widgets(): array
    {
        return $this->widgets;
    }

    /**
     * Return semantic CSS selectors.
     *
     * @return array
     */
    public function targets(): array
    {
        return $this->targets;
    }

    /**
     * Return a historical builder mapping.
     *
     * @param string $widget Widget ID.
     * @param string $control Canonical control.
     * @param string $builder Builder ID.
     * @return ?array
     */
    public function mapping(string $widget, string $control, string $builder): ?array
    {
        return $this->compatibility[$widget][$control][$builder] ?? null;
    }

    /**
     * Select controls that had a saved setting in this builder before migration.
     *
     * @param string $widget
     * @param string $builder
     * @return array
     */
    public function historical_controls(string $widget, string $builder): array
    {
        if (!in_array($builder, self::builders(), true)) throw new InvalidArgumentException('Unknown builder: ' . $builder . '.');
        $ids = [];
        foreach ($this->get($widget)['controls'] as $control)
            if (!in_array($control['type'], ['heading', 'divider'], true)
                && !($builder === 'lsdtb' && $control['scope'] === 'advanced' && in_array($control['id'], ['hide_on_desktop', 'hide_on_tablet', 'hide_on_mobile'], true))
                && ($control['type'] !== 'html' || isset($control['nativeUi'][$builder]['rawHtml']))
                && $this->mapping($widget, $control['id'], $builder) !== null) $ids[] = $control['id'];
        return $ids;
    }

    /**
     * List supported builder IDs.
     *
     * @return array
     */
    public static function builders(): array
    {
        return ['elementor', 'bricks', 'divi4', 'divi5', 'lsdtb', 'block'];
    }
}
