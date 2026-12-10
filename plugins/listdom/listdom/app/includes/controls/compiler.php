<?php

/** Assemble the individual canonical widget definitions for runtime and builder artifacts. */
class LSD_Controls_Compiler
{
    /**
     * Compile core and addon definitions into one runtime catalog.
     *
     * @param string $directory Core controls directory.
     * @param array $addons Available addon controls directories.
     * @param ?string $common_file Shared metadata file.
     * @param ?LSD_Controls_Presets $presets Shared style presets.
     * @return array Expanded widgets, targets, and compatibility mappings.
     * @throws JsonException
     */
    public static function catalog(string $directory, array $addons = [], ?string $common_file = null, ?LSD_Controls_Presets $presets = null): array
    {
        // Load shared definitions and prepare the catalog.
        $files = self::definition_files($directory, $addons);
        $presets = $presets ?? new LSD_Controls_Presets();
        $common = self::shared($common_file ?? __DIR__ . '/common.json');
        $common_sections = $common['sections'] ?? [];
        $common_conditions = $common['conditions'] ?? [];
        $common_ui_groups = $common['uiGroups'] ?? [];
        $widgets = [];
        $targets = $common['targets'] ?? [];
        $compatibility = [];
        $visibility_controls = $presets->expand([['name' => 'visibility']]);

        // Compile each widget and its builder metadata.
        foreach ($files as $file)
        {
            $widget = self::read($file);
            $id = $widget['id'] ?? '';
            $expected = basename($file, '.json');
            if ($id !== $expected || isset($widgets[$id])) throw new InvalidArgumentException('Invalid or duplicate canonical widget file: ' . $file);
            if (isset($widget['controls'])) throw new InvalidArgumentException('Widget controls belong in sections: ' . $file);
            self::expand_ui($widget, $common_ui_groups);
            $inline_compatibility = $widget['compatibility'] ?? [];
            if (!is_array($inline_compatibility)) throw new InvalidArgumentException('Invalid inline compatibility mappings: ' . $file);
            unset($widget['compatibility']);
            $widget_targets = $widget['targets'] ?? [];
            if (!is_array($widget_targets)) throw new InvalidArgumentException('Invalid widget style targets: ' . $file);
            unset($widget['targets']);
            $sections = $widget['sections'] ?? [];
            if (!is_array($sections) || array_diff(array_keys($sections), ['content', 'style', 'advanced']))
                throw new InvalidArgumentException('Invalid canonical widget sections: ' . $file);
            unset($widget['sections']);

            $widget['controls'] = self::expand_controls($sections, $common_sections, $presets, $common_conditions, $file);
            $shared_visibility_ids = self::add_visibility($widget, $visibility_controls);
            self::add_equivalents($widget, $id);
            self::inline_targets($widget, $id, $widget_targets, $file);

            $ui_assignments = $widget['uiAssignments'] ?? [];
            unset($widget['uiAssignments']);
            foreach ($ui_assignments as $builder => $assignments)
                self::apply_ui_assignments($widget['controls'], $builder, $assignments);
            foreach (['elementor', 'lsdtb'] as $builder)
                self::complete_ui_groups($widget, $builder);

            // Resolve styles after native UI placement is complete.
            self::complete_targets($widget, $id, $widget_targets, $targets);
            self::native_fields($widget, $id, $widget_targets, $targets);
            $native_style_exceptions = $widget['nativeStyleExceptions'] ?? [];
            unset($widget['nativeStyleExceptions']);
            self::native_styles($widget, $native_style_exceptions);

            $widgets[$id] = $widget;
            foreach ($visibility_controls as $control)
            {
                $control_id = $control['id'];
                if (!in_array($control_id, $shared_visibility_ids, true)) continue;
                $inline_compatibility[$control_id]['lsdtb'] = [
                    'boolean' => ['false' => 0, 'true' => 1],
                    'defaults' => [0],
                    'ids' => [$control_id],
                    'path' => ['settings', 'advanced', $control_id],
                ];
            }
            if ($inline_compatibility) $compatibility[$id] = self::expand_compatibility($inline_compatibility);
            foreach ($widget_targets as $target => $selectors)
            {
                if (isset($targets[$target])) throw new InvalidArgumentException('Duplicate semantic style target: ' . $target);
                $targets[$target] = $selectors;
            }
        }

        // Return stable catalog ordering.
        ksort($widgets, SORT_STRING);
        ksort($targets, SORT_STRING);
        ksort($compatibility, SORT_STRING);

        return [
            'version' => 1,
            'generatedFrom' => 'app/includes/controls/definitions',
            'widgets' => array_values($widgets),
            'targets' => $targets,
            'compatibility' => $compatibility,
        ];
    }

    /**
     * Find individual core and addon definition files.
     *
     * @param string $directory Core controls directory.
     * @param array $addons Available addon controls directories.
     * @return array Sorted JSON paths.
     */
    private static function definition_files(string $directory, array $addons): array
    {
        // Collect core and addon definition files.
        $files = [];
        foreach (array_merge([$directory], $addons) as $source)
        {
            if (!is_dir($source)) throw new RuntimeException('Canonical definition directory is unavailable: ' . $source);
            $definitions = rtrim($source, '/\\') . '/definitions';
            if (!is_dir($definitions)) throw new RuntimeException('Widget definitions are unavailable: ' . $definitions);
            foreach (glob($definitions . '/*.json') ?: [] as $file) $files[] = $file;
        }

        if (!$files) throw new RuntimeException('No canonical widget definitions were found.');
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * Validate metadata shared by every widget.
     *
     * @param string $file Shared metadata path.
     * @return array Validated sections, conditions, groups, and targets.
     * @throws JsonException
     */
    private static function shared(string $file): array
    {
        // Validate the shared metadata shape.
        $common = self::read($file);
        if (array_diff(array_keys($common), ['sections', 'targets', 'conditions', 'uiGroups'])) throw new InvalidArgumentException('Unknown shared control field.');
        if (!is_array($common['conditions'] ?? [])) throw new InvalidArgumentException('Invalid shared control conditions.');
        if (!is_array($common['uiGroups'] ?? [])) throw new InvalidArgumentException('Invalid shared UI groups.');
        $sections = $common['sections'] ?? [];
        if (!is_array($sections) || array_diff(array_keys($sections), ['content', 'style', 'advanced']))
            throw new InvalidArgumentException('Invalid shared control sections.');

        // Check the IDs used by shared controls.
        foreach ($sections as $controls)
        {
            if (!is_array($controls)) throw new InvalidArgumentException('Invalid shared controls.');
            foreach ($controls as $control)
            {
                if (!is_array($control) || (isset($control['preset']) && strpos($control['prefix'] ?? '', 'common_') !== 0)
                    || (!isset($control['preset']) && strpos($control['id'] ?? '', 'common_') !== 0))
                    throw new InvalidArgumentException('Shared control IDs must use the common_ prefix.');
            }
        }
        if (!is_array($common['targets'] ?? [])) throw new InvalidArgumentException('Invalid shared style targets.');

        return $common;
    }

    /**
     * Expand shared native UI groups without changing widget placement.
     *
     * @param array $widget Widget definition.
     * @param array $common_ui_groups Shared groups by builder.
     * @return void
     */
    private static function expand_ui(array &$widget, array $common_ui_groups): void
    {
        if (!isset($widget['ui'])) return;

        // Resolve shared group names for each builder.
        foreach ($widget['ui'] as $builder => &$ui)
        {
            $standard = $builder === 'elementor' ? LSD_Controls_Adapter_Elementor::standard_ui_groups()
                : ($builder === 'lsdtb' ? LSD_Controls_Adapter_Template::standard_ui_groups() : []);
            if (!empty($ui['standardGroups']))
            {
                if (!$standard) throw new InvalidArgumentException('Unsupported standard UI groups: ' . $builder . '.');
                unset($ui['standardGroups']);
                foreach ($standard as $key => $group) $ui['groups'][$key] = $group;
            }
            if (!isset($ui['groups'])) continue;
            foreach ($ui['groups'] as &$group)
            {
                if (!is_string($group)) continue;
                if (!isset($standard[$group]) && !isset($common_ui_groups[$builder][$group]))
                    throw new InvalidArgumentException('Unknown shared UI group: ' . $builder . '/' . $group . '.');
                $group = $standard[$group] ?? $common_ui_groups[$builder][$group];
            }
            unset($group);
        }
        unset($ui);
    }

    /**
     * Expand ordered widget sections and shared control presets.
     *
     * @param array $sections Widget control sections.
     * @param array $common_sections Shared control sections.
     * @param LSD_Controls_Presets $presets Shared style presets.
     * @param array $conditions Shared conditions.
     * @param string $file Widget definition path for errors.
     * @return array Expanded controls in declaration order.
     */
    private static function expand_controls(array $sections, array $common_sections, LSD_Controls_Presets $presets, array $conditions, string $file): array
    {
        // Expand grouped declarations in section order.
        $controls = [];
        foreach (['content', 'style', 'advanced'] as $scope)
        {
            if (!is_array($sections[$scope] ?? []) || !is_array($common_sections[$scope] ?? []))
                throw new InvalidArgumentException('Invalid canonical control section: ' . $scope);
            $declarations = [];
            foreach (array_merge($sections[$scope] ?? [], $common_sections[$scope] ?? []) as $entry)
            {
                if (!isset($entry['controls']))
                {
                    $declarations[] = $entry;
                    continue;
                }
                if (array_diff(array_keys($entry), ['group', 'defaults', 'controls']) || !is_string($entry['group'] ?? null)
                    || !is_array($entry['defaults'] ?? null) || !is_array($entry['controls']))
                    throw new InvalidArgumentException('Invalid grouped control declaration: ' . $file);
                foreach ($entry['controls'] as $control_id => $member)
                {
                    if (!is_array($member) || isset($member['preset']) || isset($member['controls']))
                        throw new InvalidArgumentException('Invalid grouped control member: ' . $file);
                    if (is_string($control_id)) $member = ['id' => $control_id] + $member;
                    $defaults = $entry['defaults'];
                    foreach (['nativeFormat', 'nativeUi'] as $field)
                    {
                        if (!isset($defaults[$field])) continue;
                        foreach ($defaults[$field] as $builder => $format)
                            if (!isset($member[$field][$builder])) unset($defaults[$field][$builder]);
                        if (!$defaults[$field]) unset($defaults[$field]);
                    }
                    $declarations[] = array_replace_recursive($defaults, $member);
                }
            }

            // Expand presets and individual controls.
            foreach ($declarations as $control)
            {
                if (!is_array($control)) throw new InvalidArgumentException('Invalid canonical control in ' . $file);
                if (isset($control['preset']))
                {
                    if (array_diff(array_keys($control), ['preset', 'prefix', 'overrides'])) throw new InvalidArgumentException('Unknown preset reference field.');
                    $uses = [
                        'name' => $control['preset'],
                        'prefix' => $control['prefix'] ?? '',
                        'overrides' => $control['overrides'] ?? [],
                    ];
                    foreach ($presets->expand([$uses]) as $expanded)
                    {
                        if ($expanded['scope'] !== $scope) throw new InvalidArgumentException('Preset scope differs from its widget section.');
                        $controls[] = $expanded;
                    }
                }
                else
                {
                    $control = self::expand_control($control, $conditions);
                    if (isset($control['scope']) && $control['scope'] !== $scope) throw new InvalidArgumentException('Control scope differs from its widget section.');
                    $control['scope'] = $scope;
                    $controls[] = $control;
                }
            }
        }

        return $controls;
    }

    /**
     * Add shared visibility controls without replacing widget-specific controls.
     *
     * @param array $widget Expanded widget definition.
     * @param array $controls Shared visibility controls.
     * @return array IDs added to this widget.
     */
    private static function add_visibility(array &$widget, array $controls): array
    {
        $added = [];
        $declared = array_column($widget['controls'], 'id');
        foreach ($controls as $control)
        {
            if (in_array($control['id'], $declared, true)) continue;
            $widget['controls'][] = $control;
            $declared[] = $control['id'];
            $added[] = $control['id'];
        }
        return $added;
    }

    /**
     * Apply shared native defaults and verified builder ownership.
     *
     * @param array $widget Expanded widget definition.
     * @param string $id Canonical widget ID.
     * @return void
     */
    private static function add_equivalents(array &$widget, string $id): void
    {
        // Fill builder ownership only where the widget has no explicit mapping.
        $equivalents = [
            'elementor' => [LSD_Controls_Adapter_Elementor::class, 'native_equivalent'],
            'bricks' => [LSD_Controls_Adapter_Bricks::class, 'native_equivalent'],
            'divi4' => [LSD_Controls_Adapter_Divi4::class, 'native_equivalent'],
            'divi5' => [LSD_Controls_Adapter_Divi5::class, 'native_equivalent'],
            'lsdtb' => [LSD_Controls_Adapter_Template::class, 'native_equivalent'],
            'block' => [LSD_Controls_Generator_Gutenberg::class, 'native_equivalent'],
        ];
        foreach ($widget['controls'] as &$control)
        {
            self::apply_shared_native_default($control);
            foreach ($equivalents as $builder => $equivalent)
            {
                if (isset($control['nativeEquivalents'][$builder])) continue;
                $native = LSD_Controls_Mapping::content_equivalent($id, $control, $builder)
                    ?? $equivalent($id, $control);
                if ($native !== null) $control['nativeEquivalents'][$builder] = $native;
            }
        }
        unset($control);
    }

    /**
     * Assign semantic keys to selectors declared inline by a widget.
     *
     * @param array $widget Expanded widget definition.
     * @param string $id Canonical widget ID.
     * @param array $targets Widget selector map.
     * @param string $file Widget definition path for errors.
     * @return void
     */
    private static function inline_targets(array &$widget, string $id, array &$targets, string $file): void
    {
        foreach ($widget['controls'] as &$control)
        {
            if (!is_array($control['target'] ?? null)) continue;
            if ($control['scope'] !== 'style') throw new InvalidArgumentException('Inline targets belong to style controls: ' . $file);
            if (!is_string($control['id'] ?? null)) throw new InvalidArgumentException('Inline target control has no ID: ' . $file);
            $target = $id . '.' . $control['id'];
            if (isset($targets[$target])) throw new InvalidArgumentException('Duplicate semantic style target: ' . $target);
            $targets[$target] = $control['target'];
            $control['target'] = $target;
        }
        unset($control);
    }

    /**
     * Complete implicit targets and follow shared selector aliases.
     *
     * @param array $widget Expanded widget definition.
     * @param string $id Canonical widget ID.
     * @param array $widget_targets Widget selector map.
     * @param array $targets Shared selector map.
     * @return void
     */
    private static function complete_targets(array &$widget, string $id, array &$widget_targets, array $targets): void
    {
        // Add targets implied by widget controls.
        if (!empty($widget['implicitTargets']))
        {
            foreach ($widget['controls'] as $control)
            {
                $target = $control['target'] ?? null;
                if (is_string($target) && strpos($target, $id . '.') === 0
                    && !array_key_exists($target, $widget_targets) && !array_key_exists($target, $targets))
                    $widget_targets[$target] = [];
            }
            unset($widget['implicitTargets']);
        }

        // Resolve aliases to their shared selector sets.
        foreach ($widget_targets as $key => $target)
        {
            if (!is_string($target)) continue;
            $selectors = $widget_targets[$target] ?? ($targets[$target] ?? null);
            if (!is_array($selectors)) throw new InvalidArgumentException('Unknown semantic target alias: ' . $key . '.');
            $widget_targets[$key] = $selectors;
        }
    }

    /**
     * Expand native field tabs and CSS selectors through semantic targets.
     *
     * @param array $widget Expanded widget definition.
     * @param string $id Canonical widget ID.
     * @param array $widget_targets Widget selector map.
     * @param array $targets Shared selector map.
     * @return void
     */
    private static function native_fields(array &$widget, string $id, array $widget_targets, array $targets): void
    {
        // Resolve native field placement and semantic selectors.
        foreach ($widget['controls'] as &$control)
        {
            if (!isset($control['nativeFormat'])) continue;
            foreach ($control['nativeFormat'] as $builder => &$format)
            {
                if (!isset($format['field']) || !is_array($format['field'])) continue;

                // Translate Template Builder tabs to native field IDs.
                if ($builder === 'lsdtb' && !empty($format['field']['uiTab']))
                {
                    $placement = $control['nativeUi']['lsdtb'] ?? [];
                    $tabs = $widget['ui']['lsdtb']['groups'][$placement['section'] ?? '']['tabs'] ?? [];
                    $tab = $tabs['items'][$placement['tab'] ?? ''] ?? [];
                    if (!isset($tabs['id'], $tab['id']))
                        throw new InvalidArgumentException('Missing Template Builder UI tab: ' . $id . '/' . $control['id'] . '.');
                    $field = [];
                    foreach ($format['field'] as $key => $value)
                    {
                        if ($key === 'uiTab')
                        {
                            $field['control_tabs'] = $tabs['id'];
                            $field['control_tab'] = $tab['id'];
                        }
                        else $field[$key] = $value;
                    }
                    $format['field'] = $field;
                }

                // Convert native CSS shorthand to selector declarations.
                if (array_key_exists('nativeCss', $format['field']))
                {
                    if (isset($format['field']['selectors'])) throw new InvalidArgumentException('Native CSS declaration already has selectors.');
                    if ($builder === 'elementor') $declaration = LSD_Controls_Adapter_Elementor::native_css_declaration($control, $format['field']['nativeCss']);
                    elseif ($builder === 'lsdtb') $declaration = LSD_Controls_Adapter_Template::native_css_declaration($control, $format['field']['nativeCss']);
                    else throw new InvalidArgumentException('Unsupported native CSS builder: ' . $builder . '.');
                    $field = [];
                    foreach ($format['field'] as $key => $value)
                    {
                        if ($key === 'nativeCss') $field['selectors'] = ['@target' => $declaration];
                        else $field[$key] = $value;
                    }
                    $format['field'] = $field;
                }

                // Resolve semantic target references.
                if (isset($format['field']['selectors']) && is_array($format['field']['selectors']))
                {
                    $resolved = [];
                    foreach ($format['field']['selectors'] as $selector => $declaration)
                    {
                        $selectors = self::native_target_selectors($selector, $control, $builder, $widget_targets, $targets);
                        foreach ($selectors ?? [$selector] as $native_selector) $resolved[$native_selector] = $declaration;
                    }
                    $format['field']['selectors'] = $resolved;
                }
                if (isset($format['field']['selector']) && is_string($format['field']['selector']))
                {
                    $selectors = self::native_target_selectors($format['field']['selector'], $control, $builder, $widget_targets, $targets);
                    if ($selectors !== null) $format['field']['selector'] = implode(', ', $selectors);
                }
            }
            unset($format);
        }
        unset($control);
    }

    /**
     * Mark builder-owned style fields unless a widget declares an exception.
     *
     * @param array $widget Expanded widget definition.
     * @param array $exceptions Native style exceptions by builder.
     * @return void
     */
    private static function native_styles(array &$widget, array $exceptions): void
    {
        foreach ($widget['controls'] as &$control)
        {
            foreach (['elementor', 'lsdtb'] as $builder)
            {
                if (!isset($control['nativeFormat'][$builder])) continue;
                $format = &$control['nativeFormat'][$builder];
                if (!array_key_exists('nativeStyle', $format)
                    && !in_array($control['id'], $exceptions[$builder] ?? [], true)
                    && ($builder === 'elementor'
                        ? LSD_Controls_Adapter_Elementor::native_style_default($control, $format)
                        : LSD_Controls_Adapter_Template::native_style_default($control, $format)))
                    $format['nativeStyle'] = true;
                unset($format);
            }
        }
        unset($control);
    }

    /**
     * Expand a native selector reference without changing its declaration or order.
     *
     * @param string $reference
     * @param array $control
     * @param string $builder
     * @param array $widget_targets
     * @param array $targets
     * @return ?array
     */
    private static function native_target_selectors(string $reference, array $control, string $builder, array $widget_targets, array $targets): ?array
    {
        if ($reference !== '@target' && strpos($reference, '@target:') !== 0) return null;
        $key = $reference === '@target' ? ($control['target'] ?? null) : substr($reference, strlen('@target:'));
        $target = $widget_targets[$key] ?? ($targets[$key] ?? null);
        $selectors = $target[$builder] ?? null;
        if (!is_array($selectors) || !$selectors)
            throw new InvalidArgumentException('Missing native style target: ' . ($control['id'] ?? '') . '/' . $builder . '/' . $key . '.');
        return $selectors;
    }

    /**
     * Expand only unambiguous saved ID/path shorthand before catalog validation.
     *
     * @param array $controls
     * @return array
     */
    public static function expand_compatibility(array $controls): array
    {
        // Expand historical saved-value shorthand.
        foreach ($controls as $control => &$builders)
        {
            if (!is_array($builders)) throw new InvalidArgumentException('Invalid compatibility builders: ' . $control . '.');
            foreach ($builders as $builder => &$mapping)
            {
                if (is_array($mapping) && isset($mapping['boolean']) && is_string($mapping['boolean']))
                    $mapping['boolean'] = self::boolean_encoding($mapping['boolean']);
                if (is_array($mapping) && !array_key_exists('compact', $mapping)) continue;
                $rule = is_string($mapping) ? $mapping : ($mapping['compact'] ?? null);
                if (!is_string($rule) || (is_array($mapping) && array_diff(array_keys($mapping), ['compact', 'defaults', 'savedId', 'legacyCanonicalId', 'type', 'label', 'options', 'description', 'condition', 'responsive', 'legacyPaths', 'legacyCss', 'legacyComponents'])))
                    throw new InvalidArgumentException('Ambiguous compact compatibility mapping: ' . $control . '/' . $builder . '.');
                $saved_id = is_array($mapping) ? ($mapping['savedId'] ?? $control) : $control;
                if (!is_string($saved_id) || $saved_id === '')
                    throw new InvalidArgumentException('Invalid compact saved ID: ' . $control . '/' . $builder . '.');
                if ($rule === 'self') $path = [$saved_id];
                elseif ($builder === 'lsdtb' && in_array($rule, ['settings.content', 'settings.style'], true))
                    $path = ['settings', substr($rule, strlen('settings.')), $saved_id];
                elseif ($builder === 'divi5' && $rule === 'module.advanced.desktop')
                    $path = ['module', 'advanced', $saved_id, 'desktop', 'value'];
                else throw new InvalidArgumentException('Unsupported compact compatibility mapping: ' . $control . '/' . $builder . '.');
                $defaults = is_array($mapping) ? ($mapping['defaults'] ?? null) : null;
                if (is_array($mapping) && array_key_exists('defaults', $mapping) && !is_array($defaults))
                    throw new InvalidArgumentException('Invalid compact compatibility defaults: ' . $control . '/' . $builder . '.');
                $overrides = is_array($mapping) ? array_intersect_key($mapping, array_flip(['legacyCanonicalId', 'type', 'label', 'options', 'description', 'condition', 'responsive', 'legacyPaths', 'legacyCss', 'legacyComponents'])) : [];
                $mapping = $defaults === null ? $overrides : ['defaults' => $defaults] + $overrides;
                $mapping['ids'] = [$saved_id];
                $mapping['path'] = $path;
            }
            unset($mapping);
        }
        unset($builders);

        return $controls;
    }

    /**
     * Expand the saved boolean formats shared by historical builder fields.
     *
     * @param string $name
     * @return array
     */
    private static function boolean_encoding(string $name): array
    {
        $formats = [
            'integer' => ['false' => 0, 'true' => 1],
            'yes_empty' => ['false' => '', 'true' => 'yes'],
            'on_off' => ['false' => 'off', 'true' => 'on'],
            'native' => ['false' => false, 'true' => true],
            'one_empty' => ['false' => '', 'true' => '1'],
            'yes_no' => ['false' => 'no', 'true' => 'yes'],
            'one_zero' => ['false' => '0', 'true' => '1'],
        ];
        if (!isset($formats[$name])) throw new InvalidArgumentException('Unknown saved boolean format: ' . $name . '.');
        return $formats[$name];
    }

    /**
     * Restore common control defaults and compact device, state, and condition declarations.
     *
     * @param array $control
     * @param array $conditions
     * @return array
     */
    private static function expand_control(array $control, array $conditions): array
    {
        if (!array_key_exists('defaultPolicy', $control))
            $control = ['defaultPolicy' => 'builder'] + $control;
        if (($control['responsive'] ?? null) === 'devices')
            $control['responsive'] = ['desktop', 'tablet', 'phone'];
        if (isset($control['states']) && is_string($control['states']))
            $control['states'] = [$control['states']];
        if (isset($control['condition']) && is_string($control['condition']))
        {
            if (!isset($conditions[$control['condition']]))
                throw new InvalidArgumentException('Unknown shared control condition: ' . $control['condition'] . '.');
            $control['condition'] = $conditions[$control['condition']];
        }
        return $control;
    }

    /**
     * Read a canonical JSON file.
     *
     * @param string $file JSON file path.
     * @return array
     */
    private static function read(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) throw new RuntimeException('Canonical definition is unavailable: ' . $file);
        $contents = file_get_contents($file);
        if ($contents === false) throw new RuntimeException('Unable to read canonical definition: ' . $file);
        $value = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($value)) throw new InvalidArgumentException('Canonical definition must contain an object or list: ' . $file);
        return $value;
    }

    /**
     * Expand ordered section assignments into the builder's native placement shape.
     *
     * @param array $controls
     * @param string $builder
     * @param array $assignments
     * @return void
     */
    public static function apply_ui_assignments(array &$controls, string $builder, array $assignments): void
    {
        // Index controls before applying ordered placements.
        $indices = [];
        foreach ($controls as $index => $control) $indices[$control['id']] = $index;

        // Assign each control to one native group.
        $assigned = [];
        foreach ($assignments as $group => $ids)
        {
            if (!is_array($ids) || !$ids) throw new InvalidArgumentException('Invalid native UI assignment group.');
            [$section, $tab] = array_pad(explode('|', (string) $group, 2), 2, '');
            if ($section === '') throw new InvalidArgumentException('Native UI assignment has no section.');
            foreach (array_values($ids) as $position => $entry)
            {
                if (is_array($entry) && count($entry) !== 1)
                    throw new InvalidArgumentException('Invalid native UI order override.');
                $id = is_array($entry) ? array_key_first($entry) : $entry;
                $order = is_array($entry) ? current($entry) : ($position + 1) * 10;
                if (!is_string($id) || !isset($indices[$id]) || isset($assigned[$id]))
                    throw new InvalidArgumentException('Invalid native UI assignment in ' . $builder . '.');
                if (!is_int($order)) throw new InvalidArgumentException('Invalid native UI order: ' . $builder . '/' . $id . '.');
                $assigned[$id] = true;
                $placement = ['section' => $section, 'order' => $order];
                if ($tab !== '') $placement['tab'] = $tab;
                $index = $indices[$id];
                if ($tab === '') unset($controls[$index]['nativeUi'][$builder]['tab']);
                $controls[$index]['nativeUi'][$builder] = array_replace($controls[$index]['nativeUi'][$builder] ?? [], $placement);
            }
        }
    }

    /**
     * Share a saved default when Elementor and Template Builder use the same value.
     *
     * @param array $control
     * @return void
     */
    public static function apply_shared_native_default(array &$control): void
    {
        if (!array_key_exists('nativeDefault', $control)) return;
        $default = $control['nativeDefault'];
        unset($control['nativeDefault']);
        foreach (['elementor', 'lsdtb'] as $builder)
            $control['nativeFormat'][$builder]['field']['default'] = $default;
    }

    /**
     * Fill native section identity and scope from the logical group assignment.
     *
     * @param array $widget
     * @param string $builder
     * @return void
     */
    public static function complete_ui_groups(array &$widget, string $builder): void
    {
        if (!isset($widget['ui'][$builder]['groups'])) return;
        foreach ($widget['ui'][$builder]['groups'] as $key => &$group)
        {
            if (!isset($group['id'])) $group['id'] = $key;
            if (isset($group['scope'])) continue;
            $scopes = [];
            foreach ($widget['controls'] as $control)
                if (($control['nativeUi'][$builder]['section'] ?? null) === $key)
                    $scopes[$control['scope']] = true;
            if (count($scopes) !== 1) throw new InvalidArgumentException('Cannot infer native UI group scope: ' . $builder . '/' . $key . '.');
            $group['scope'] = array_key_first($scopes);
        }
        unset($group);
    }

}
