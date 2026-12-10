<?php

class LSD_Controls_Adapter_Elementor extends LSD_Controls_Adapter
{
    /**
     * Identify the verified native control owner.
     *
     * @param string $widget Widget ID.
     * @param array $control Canonical control.
     * @return ?array
     */
    public static function native_equivalent(string $widget, array $control): ?array
    {
        $visibility = ['hide_on_desktop' => 'desktop', 'hide_on_tablet' => 'tablet', 'hide_on_mobile' => 'phone'];
        if (isset($visibility[$control['id']]))
        {
            $native_id_device = $visibility[$control['id']] === 'phone' ? 'mobile' : $visibility[$control['id']];
            return [
                'group' => 'responsive_visibility',
                'element' => 'widget',
                'state' => 'normal',
                'device' => $visibility[$control['id']],
                'nativeId' => 'hide_' . $native_id_device,
                'returnValue' => 'hidden-' . $native_id_device,
                'legacyPath' => ['lsd_uwcs_' . str_replace(['-', '.'], '_', $widget) . '_' . str_replace(['-', '.'], '_', $control['id'])],
            ];
        }
        if ($widget === 'image' && $control['id'] === 'image_size')
            return ['group' => 'control', 'element' => 'module', 'state' => 'normal', 'control' => 'image_resolution'];
        $owner = null;
        if ($widget === 'price' && in_array($control['id'], ['price_link_target', 'price_link_nofollow'], true))
            $owner = 'price_link';
        if ($widget === 'gallery' && $control['id'] === 'object_fit') $owner = 'image_object_fit';
        if ($widget === 'availability' && $control['id'] === 'one_day_icon_gap') $owner = 'one_day_gap';
        return $owner === null ? null : ['group' => 'control', 'element' => 'module',
            'state' => 'normal', 'control' => $owner];
    }

    /**
     * Standard sections registered by Elementor for every migrated widget.
     *
     * @return array
     */
    public static function standard_ui_groups(): array
    {
        return [
            'content' => ['id' => 'lsd_uwcs_content', 'label' => ['text' => 'Content'], 'scope' => 'content'],
            'style' => ['id' => 'lsd_uwcs_style', 'label' => ['text' => 'Style'], 'scope' => 'style'],
            'advanced' => ['id' => 'lsd_uwcs_advanced', 'label' => ['text' => 'Listdom Visibility'], 'scope' => 'advanced'],
        ];
    }

    /**
     * Explicit native selectors are historical Elementor style controls by default.
     *
     * @param array $control
     * @param array $format
     * @return bool
     */
    public static function native_style_default(array $control, array $format): bool
    {
        $field = $format['field'] ?? [];
        return $control['scope'] === 'style' && is_array($field)
            && (isset($field['selectors']) || isset($field['selector']));
    }

    /**
     * Build the common native selector declaration from a CSS property.
     *
     * @param array $control
     * @param mixed $css
     * @return string
     */
    public static function native_css_declaration(array $control, $css): string
    {
        $property = is_array($css) ? ($css['property'] ?? '') : $css;
        if (!is_string($property) || $property === '') throw new InvalidArgumentException('Invalid Elementor native CSS property.');
        $mode = is_array($css) ? ($css['value'] ?? null) : null;
        if ($mode === null) $mode = $control['type'] === 'spacing' ? 'sides' : ($control['type'] === 'dimension' ? 'sizeUnit' : 'value');
        $values = [
            'value' => '{{VALUE}}',
            'size' => '{{SIZE}}',
            'sizeUnit' => '{{SIZE}}{{UNIT}}',
            'sides' => '{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}',
        ];
        if (!isset($values[$mode])) throw new InvalidArgumentException('Invalid Elementor native CSS value mode.');
        $important = is_array($css) && !empty($css['important']) ? ' !important' : '';
        $semicolon = is_array($css) && array_key_exists('semicolon', $css) && !$css['semicolon'] ? '' : ';';
        $suffix = is_array($css) ? ($css['suffix'] ?? '') : '';
        return $property . ': ' . $values[$mode] . $important . $semicolon . $suffix;
    }

    /**
     * Bind Elementor controls to the canonical registration path.
     *
     * @param string $widget Canonical widget ID.
     * @param \Elementor\Widget_Base $elementor Native widget instance.
     * @return void
     */
    public function register_widget(string $widget, \Elementor\Widget_Base $elementor): void
    {
        $this->register_controls($widget, [
            'start' => [$elementor, 'start_controls_section'],
            'add' => [$elementor, 'add_control'],
            'responsive' => [$elementor, 'add_responsive_control'],
            'group' => [$elementor, 'add_group_control'],
            'tabs_start' => [$elementor, 'start_controls_tabs'],
            'tab_start' => [$elementor, 'start_controls_tab'],
            'tab_end' => [$elementor, 'end_controls_tab'],
            'tabs_end' => [$elementor, 'end_controls_tabs'],
            'end' => [$elementor, 'end_controls_section'],
            // Elementor's type instance has no saved settings during control setup.
            'settings' => static function () use ($elementor)
            {
                return $elementor->is_type_instance() ? [] : $elementor->get_data('settings');
            },
        ]);
    }

    /**
     * Register compiled fields through callbacks bound to the native widget.
     *
     * @param string $widget
     * @param array $native
     * @param array $selected
     * @return void
     */
    public function register_controls(string $widget, array $native, array $selected = []): void
    {
        // Select supported controls and retain native presentation fields.
        $ids = $this->registration_ids($widget, $selected);
        if (!$ids) return;
        $ui = $this->registry->get($widget)['ui']['elementor'] ?? [];
        if (isset($ui['groups']))
            foreach ($this->registry->get($widget)['controls'] as $control)
                if (!empty($control['nativeUi']['elementor']['presentation'])
                    && $this->registry->mapping($widget, $control['id'], 'elementor') !== null
                    && !in_array($control['id'], $ids, true)) $ids[] = $control['id'];

        // Register grouped UI or the widget's declared sections.
        $compiled = $this->compile($widget, false, $ids);
        if (isset($ui['groups']))
        {
            $this->register_grouped_ui($widget, $compiled['sections'], $native, $ui['groups']);
            return;
        }
        $sections = $ui['sections'] ?? [];
        foreach ($compiled['sections'] as $scope => $fields)
        {
            if (!$fields) continue;
            $section = $sections[$scope] ?? [];
            $native['start']($section['id'] ?? 'lsd_uwcs_' . $scope, [
                'label' => isset($section['label']) ? $this->ui_label($section['label']) : ucfirst($scope),
                'tab' => $scope === 'content' ? \Elementor\Controls_Manager::TAB_CONTENT
                    : ($scope === 'advanced' ? \Elementor\Controls_Manager::TAB_ADVANCED : \Elementor\Controls_Manager::TAB_STYLE),
            ]);

            $fields = $this->ui_ordered($widget, $fields);
            $has_hover = false;
            if ($scope === 'style')
                foreach ($fields as $entry)
                    if (self::is_hover($this->registry->control($widget, $entry['canonicalId']))) $has_hover = true;

            if ($has_hover && isset($native['tabs_start'], $native['tab_start'], $native['tab_end'], $native['tabs_end']))
            {
                $native['tabs_start'](($section['id'] ?? 'lsd_uwcs_style') . '_tabs');
                foreach (['normal', 'hover'] as $state)
                {
                    $state_fields = array_filter($fields, function (array $entry) use ($widget, $state): bool
                    {
                        return self::is_hover($this->registry->control($widget, $entry['canonicalId'])) === ($state === 'hover');
                    });
                    if (!$state_fields) continue;
                    $native['tab_start'](($section['id'] ?? 'lsd_uwcs_style') . '_' . $state, ['label' => $this->ui_label(['text' => ucfirst($state)])]);
                    foreach ($state_fields as $entry)
                    {
                        $entry['field'] = $this->state_field($entry, $state);
                        $this->add_field($native, $entry);
                    }
                    $native['tab_end']();
                }
                $native['tabs_end']();
            }
            else foreach ($fields as $entry) $this->add_field($native, $entry);
            $native['end']();
        }
    }

    /**
     * Place controls in the named native sections declared by widget UI metadata.
     *
     * @param string $widget
     * @param array $compiled
     * @param array $native
     * @param array $groups
     * @return void
     */
    private function register_grouped_ui(string $widget, array $compiled, array $native, array $groups): void
    {
        // Resolve available groups and place each compiled control.
        $tabs_supported = true;
        foreach (['tabs_start', 'tab_start', 'tab_end', 'tabs_end'] as $callback)
            if (!is_callable($native[$callback] ?? null)) $tabs_supported = false;
        $standard = self::standard_ui_groups();
        foreach ($compiled as $scope => $fields)
        {
            if (!$fields) continue;
            $has_scope_group = false;
            foreach ($groups as $group)
                if (($group['scope'] ?? null) === $scope) $has_scope_group = true;
            if (!$has_scope_group && isset($standard[$scope])) $groups[$scope] = $standard[$scope];
        }
        $entries = [];
        foreach ($compiled as $scope => $fields)
        {
            foreach ($fields as $entry)
            {
                $control = $this->registry->control($widget, $entry['canonicalId']);
                $explicit_group = $control['nativeUi']['elementor']['section'] ?? null;
                if ($explicit_group !== null && !isset($groups[$explicit_group]))
                    throw new LogicException('Unknown Elementor UI section: ' . $widget . '/' . $explicit_group . '.');
                $group = is_string($explicit_group) && isset($groups[$explicit_group])
                    ? $explicit_group : (self::ui_group($widget, $control, $groups) ?? $scope);
                if (!isset($groups[$group])) throw new LogicException('Unknown Elementor UI section: ' . $widget . '/' . $group . '.');
                $state_tab = self::ui_tab($control, $groups[$group]);
                $tab = !empty($control['nativeUi']['elementor']['afterTabs']) ? '__after'
                    : ($control['nativeUi']['elementor']['tab'] ?? $state_tab);
                if ($control['scope'] === 'style' && preg_match('/(?:^|_)(?:normal|hover)(?:_tab)?(?:_|$)/', $state_tab))
                    $tab = $state_tab;
                if ($tab !== '' && $tab !== '__after' && !isset($groups[$group]['tabs']['items'][$tab]))
                    throw new LogicException('Unknown Elementor UI tab: ' . $widget . '/' . $group . '/' . $tab . '.');
                $entries[$group][$tab][] = $entry;
            }
        }

        // Older Elementor integrations retain their fields in the original section.
        if ($tabs_supported) $this->add_state_tabs($widget, $groups, $entries);

        // Register native sections and their state tabs.
        foreach ($groups as $group => $section)
        {
            if (empty($entries[$group])) continue;
            $scope = $section['scope'];
            $tab = $scope === 'content' ? \Elementor\Controls_Manager::TAB_CONTENT
                : ($scope === 'advanced' ? \Elementor\Controls_Manager::TAB_ADVANCED : \Elementor\Controls_Manager::TAB_STYLE);
            $label = $this->ui_label($section['label']);
            if (isset($section['taxonomyLabel']) && function_exists('lsd_t_label'))
            {
                $label = lsd_t_label($section['taxonomyLabel'], 'plural');
                if (function_exists('esc_html')) $label = esc_html($label);
            }
            $options = ['label' => $label, 'tab' => $tab];
            if (isset($section['nativeCondition'])) $options['condition'] = $section['nativeCondition'];
            $native['start']($section['id'], $options);
            if (isset($section['tabs']) && !$tabs_supported)
            {
                // Older addon versions may supply only section callbacks.
                foreach ($entries[$group] as $items)
                    foreach ($this->ui_ordered($widget, $items) as $entry) $this->add_field($native, $entry);
            }
            elseif (isset($section['tabs']))
            {
                foreach ($this->ui_ordered($widget, $entries[$group][''] ?? []) as $entry) $this->add_field($native, $entry);
                $native['tabs_start']($section['tabs']['id']);
                foreach ($section['tabs']['items'] as $tab => $tab_meta)
                {
                    if (empty($entries[$group][$tab])) continue;
                    $native['tab_start']($tab_meta['id'], ['label' => $this->ui_label($tab_meta['label'])]);
                    $state = strtolower($tab_meta['label']['text'] ?? '');
                    foreach ($this->ui_ordered($widget, $entries[$group][$tab]) as $entry)
                    {
                        if ($entry['field']['type'] === 'heading' && strtolower($entry['field']['label'] ?? '') === $state) continue;
                        if (in_array($state, ['normal', 'hover'], true)) $entry['field'] = $this->state_field($entry, $state);
                        $this->add_field($native, $entry);
                    }
                    $native['tab_end']();
                }
                $native['tabs_end']();
                foreach ($this->ui_ordered($widget, $entries[$group]['__after'] ?? []) as $entry) $this->add_field($native, $entry);
            }
            else foreach ($this->ui_ordered($widget, $entries[$group][''] ?? []) as $entry) $this->add_field($native, $entry);
            $native['end']();
        }
    }

    /**
     * Keep one native field registration path for both simple and grouped sections.
     *
     * @param array $native
     * @param array $entry
     * @return void
     */
    private function add_field(array $native, array $entry): void
    {
        // Resolve dynamic repeater fields before native registration.
        $field = $entry['field'];
        $type = $field['type'];
        if ($type === 'repeater')
        {
            $control = $this->registry->control($this->widget, $entry['canonicalId']);
            $provider = $control['nativeFormat']['elementor']['fieldProvider'] ?? null;
            if ($provider !== null)
            {
                $settings = isset($native['settings']) ? $native['settings']() : [];
                $policy = $control['nativeFormat']['elementor']['policyFields'] ?? [];
                $field = LSD_Controls_Options::native_fields($provider, $field, $policy, is_array($settings) ? $settings : []);
            }
        }

        // Select the matching Elementor registration callback.
        if ($type === 'repeater') $native['add']($entry['nativeId'], $field);
        elseif (strpos($type, 'group_') === 0)
        {
            unset($field['type']);
            $field['name'] = $entry['nativeId'];
            $native['group'](substr($type, strlen('group_')), $field);
        }
        elseif (!empty($field['responsive']))
        {
            unset($field['responsive']);
            $native['responsive']($entry['nativeId'], $field);
        }
        else $native['add']($entry['nativeId'], $field);
    }

    /**
     * Identify the Elementor saved-setting format.
     *
     * @return string
     */
    public function builder(): string
    {
        return 'elementor';
    }

    /**
     * Apply the native editor's standard translation settings to section labels.
     *
     * @param array $value
     * @return string
     */
    private function ui_label(array $value): string
    {
        if (!isset($value['domain'])) $value['domain'] = 'listdom-elementor';
        if (!isset($value['escapeHtml'])) $value['escapeHtml'] = true;
        return $this->label($value);
    }

    /**
     * Use a widget's declared native text domain for labels without repeating it on every control.
     *
     * @param array $value
     * @return string
     */
    protected function label(array $value): string
    {
        $ui = $this->registry->get($this->widget)['ui']['elementor'] ?? [];
        if (!isset($value['domain']) && isset($ui['labelDomain'])) $value['domain'] = $ui['labelDomain'];
        if (!isset($value['escapeHtml']) && !empty($ui['escapeHtml'])) $value['escapeHtml'] = true;
        return parent::label($value);
    }

    /**
     * Choose the matching Elementor control type.
     *
     * @param array $control
     * @return string
     */
    protected function native_type(array $control): string
    {
        if (!empty($control['nativeFormat']['elementor']['type'])) return $control['nativeFormat']['elementor']['type'];
        switch ($control['type'])
        {
            case 'text': return 'text';
            case 'textarea': return 'textarea';
            case 'richtext': return 'wysiwyg';
            case 'number': return 'number';
            case 'switch': return 'switcher';
            case 'choice':
                if (($control['nativeUi']['elementor']['type'] ?? '') === 'choose') return 'choose';
                return !empty($control['multiple']) ? 'select2' : 'select';
            case 'color': return 'color';
            case 'dimension':
                // Keep historical four-sided fields as Elementor dimensions controls.
                $sides = ['top', 'right', 'bottom', 'left'];
                $shape = array_column($control['valueShape'] ?? [], 'id');
                $default = $control['nativeFormat']['elementor']['field']['default'] ?? [];
                if (!array_diff($sides, $shape) || (is_array($default) && !array_diff($sides, array_keys($default))))
                    return 'dimensions';
                return 'slider';
            case 'spacing': return 'dimensions';
            case 'typography': return 'group_typography';
            case 'background': return 'group_background';
            case 'border': return 'group_border';
            case 'shadow': return $control['nativeFormat']['elementor']['type'] ?? 'group_box-shadow';
            case 'icon': return 'icons';
            case 'image': return 'media';
            case 'url': return 'url';
            case 'repeater': return 'repeater';
            case 'heading': return 'heading';
            case 'divider': return 'divider';
            case 'html': return 'raw_html';
            case 'native':
                if (!empty($control['nativeFormat']['elementor']['type'])) return $control['nativeFormat']['elementor']['type'];
        }

        throw new LogicException('Unsupported Elementor control type: ' . $control['type'] . '.');
    }

    /**
     * Assemble an Elementor field with its style and visibility rules.
     *
     * @param array $control
     * @param string $id
     * @param string $type
     * @param mixed $default
     * @param ?array $options
     * @param ?array $recipe
     * @param ?array $condition
     * @return array
     */
    protected function field(array $control, string $id, string $type, $default, ?array $options, ?array $recipe, ?array $condition): array
    {
        // Elementor owns the hover animation choices and class-based stylesheet.
        if ($type === 'hover_animation') { $options = null; $recipe = null; }
        $field = [
            'label' => $this->label($control['label']),
            'type' => $type,
        ];

        if (isset($control['description'])) $field['description'] = $this->description($control);
        if ($type === 'raw_html')
        {
            $template = $control['nativeUi']['elementor']['rawHtml'] ?? null;
            $field['raw'] = $template === null ? $this->description($control)
                : sprintf($template, htmlspecialchars($this->label($control['label']), ENT_QUOTES, 'UTF-8'));
        }
        if ($type === 'repeater')
        {
            $default = $default === null ? null : $this->repeater_rows($control, $default);
            $field['fields'] = [];
            foreach ($this->repeater_fields($control) as $name => $part) $field['fields'][] = array_merge(['name' => $name], $part);
        }
        if ($default !== null) $field['default'] = $default;
        if ($type === 'switcher')
        {
            $mapping = $this->registry->mapping($this->widget, $control['id'], 'elementor');
            $values = $mapping['boolean'] ?? LSD_Controls_Mapping::boolean('elementor');
            $field['return_value'] = $values['true'];
        }
        if ($options !== null)
        {
            $icons = $control['nativeUi']['elementor']['icons'] ?? null;
            if ($type === 'choose' && is_array($icons))
            {
                $mapping = $this->registry->mapping($this->widget, $control['id'], 'elementor');
                $native_options = [];
                foreach ($options as $value => $label)
                {
                    $canonical = array_search($value, $mapping['values'] ?? [], true);
                    if ($canonical === false) $canonical = $value;
                    $native_options[$value] = ['title' => $label, 'icon' => $icons[$canonical]];
                }
                $options = $native_options;
            }
            $field['options'] = $options;
        }

        if (!empty($control['multiple'])) $field['multiple'] = true;

        if (isset($control['min'])) $field['min'] = $control['min'];
        if (isset($control['max'])) $field['max'] = $control['max'];
        if (isset($control['step'])) $field['step'] = $control['step'];
        if ($type === 'slider' && isset($control['units'])) $field['size_units'] = $control['units'];
        if ($type === 'dimensions' && isset($control['nativeFormat']['elementor']['units']))
            $field['size_units'] = $control['nativeFormat']['elementor']['units'];

        if ($condition !== null) $field['condition'] = $condition;
        if (isset($control['responsive'])) $field['responsive'] = true;
        if (isset($control['states'])) $field['states'] = $control['states'];

        if ($recipe !== null)
        {
            $declaration = implode(' ', LSD_Controls_Style_Recipe::declarations($recipe));
            if ($type === 'dimensions' && $control['type'] === 'spacing')
            {
                $property = $control['nativeFormat']['elementor']['cssProperty'] ?? 'padding';
                $declaration = $property . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};';
                if (!empty($control['nativeFormat']['elementor']['important']))
                    $declaration = $property . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;';
                if ($property === 'border-radius') $declaration .= ' overflow: hidden;';
            }
            if ($type === 'slider')
                $declaration = str_replace('{{VALUE}}', '{{SIZE}}{{UNIT}}', $declaration);
            $field['selectors'] = array_fill_keys($recipe['selectors'], $declaration);
            $format = $control['nativeFormat']['elementor'] ?? [];
            if (isset($format['selectorProperties']))
            {
                if ($type !== 'slider' || count($format['selectorProperties']) !== count($recipe['selectors']))
                    throw new LogicException('Invalid Elementor selector property mapping.');
                foreach ($recipe['selectors'] as $index => $selector)
                    $field['selectors'][$selector] = $format['selectorProperties'][$index] . ': {{SIZE}}{{UNIT}};';
            }
            if (isset($format['selectorsDictionary'])) $field['selectors_dictionary'] = $format['selectorsDictionary'];

            if (strpos($type, 'group_') === 0)
            {
                $field['selector'] = implode(', ', $recipe['selectors']);
                unset($field['selectors']);
            }
        }

        $native = $control['nativeFormat']['elementor']['field'] ?? null;
        if ($native !== null) $field = array_replace($field, $native);
        if (!empty($control['nativeFormat']['elementor']['omitDefault'])) unset($field['default']);
        if (!empty($control['nativeFormat']['elementor']['defaultFromOptions']) && $options !== null)
            $field['default'] = array_keys($options);
        return $field;
    }

    /**
     * Convert a canonical visibility rule to Elementor syntax.
     *
     * @param array $condition
     * @param array $ids
     * @return array
     */
    protected function native_condition(array $condition, array $ids): array
    {
        [$id, $operator, $value] = $this->simple_condition($condition, $ids);

        switch ($operator)
        {
            case 'in':
            case 'eq': return [$id => $value];
            case 'not_in':
            case 'neq': return [$id . '!' => $value];
        }

        throw new LogicException('Unsupported Elementor condition operator: ' . $operator . '.');
    }

    /**
     * Translate a repeater sibling rule with Elementor's saved values.
     *
     * @param array $condition
     * @param array $ids
     * @param array $fields
     * @return array
     */
    protected function native_nested_condition(array $condition, array $ids, array $fields): array
    {
        [$id, $operator, $value] = $this->nested_rule($condition, $ids, $fields);
        switch ($operator)
        {
            case 'eq':
            case 'in': return [$id => $value];
            case 'neq':
            case 'not_in': return [$id . '!' => $value];
        }
        throw new LogicException('Unsupported Elementor repeater condition operator: ' . $operator . '.');
    }
}
