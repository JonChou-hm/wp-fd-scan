<?php

class LSD_Controls_Adapter_Template extends LSD_Controls_Adapter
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
        if (in_array($control['id'], ['hide_on_desktop', 'hide_on_tablet', 'hide_on_mobile'], true))
            return ['group' => 'shared_advanced', 'element' => 'element', 'state' => 'normal'];
        if ($widget === 'image' && $control['id'] === 'image_size')
            return ['group' => 'control', 'element' => 'module', 'state' => 'normal', 'control' => 'image_resolution'];
        $owner = null;
        if ($widget === 'availability' && $control['id'] === 'one_day_gap') $owner = 'one_day_icon_gap';
        return $owner === null ? null : ['group' => 'control', 'element' => 'module',
            'state' => 'normal', 'control' => $owner];
    }

    /**
     * Standard sections registered by the Template Builder.
     *
     * @return array
     */
    public static function standard_ui_groups(): array
    {
        return [
            'content' => ['id' => 'lsd_uwcs_content', 'label' => ['text' => 'Content'], 'scope' => 'content'],
            'style' => ['id' => 'lsd_uwcs_style', 'label' => ['text' => 'Style'], 'scope' => 'style'],
            'advanced' => ['id' => 'lsd_uwcs_advanced', 'label' => ['text' => 'Advanced'], 'scope' => 'advanced'],
        ];
    }

    /**
     * Template style fields with native selectors already own their CSS.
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
     * Build the common Template Builder native selector declaration.
     *
     * @param array $control
     * @param mixed $css
     * @return string
     */
    public static function native_css_declaration(array $control, $css): string
    {
        if ($css === true) return '{{VALUE}}';
        $property = is_array($css) ? ($css['property'] ?? '') : $css;
        if (!is_string($property) || $property === '') throw new InvalidArgumentException('Invalid Template Builder native CSS property.');
        $value = is_array($css) && ($css['value'] ?? '') === 'px' ? '{{VALUE}}px' : '{{VALUE}}';
        $suffix = is_array($css) ? ($css['suffix'] ?? '') : '';
        return $property . ':' . $value . ';' . $suffix;
    }

    /**
     * Register canonical sections through callbacks bound to the native element.
     *
     * @param string $widget
     * @param array $native
     * @param array $selected
     * @return void
     */
    public function register_controls(string $widget, array $native, array $selected = []): void
    {
        $ids = $this->registration_ids($widget, $selected);
        if (!$ids) return;
        $compiled = $this->compile($widget, false, $ids);
        $ui = $this->registry->get($widget)['ui']['lsdtb'] ?? null;
        if (isset($ui['groups']))
        {
            $this->register_grouped_ui($widget, $compiled['sections'], $native, $ui['groups']);
            return;
        }
        if ($ui !== null)
        {
            $this->register_native_ui($widget, $compiled['sections'], $native, $ui);
            return;
        }
        $sections = ['content' => [], 'style' => [], 'advanced' => []];
        foreach ($compiled['sections'] as $scope => $entries)
        {
            foreach ($entries as $entry)
            {
                $control = $this->registry->control($widget, $entry['canonicalId']);
                $tab = $control['nativeFormat']['lsdtb']['tab'] ?? $scope;
                if (!isset($sections[$tab])) throw new LogicException('Unknown Template Builder control tab: ' . $tab . '.');
                $sections[$tab][] = $entry;
            }
        }
        foreach ($sections as $scope => $entries)
        {
            if (!$entries) continue;
            if ($scope === 'style')
            {
                $this->register_grouped_ui($widget, ['style' => $entries], $native, ['style' => self::standard_ui_groups()['style']]);
                continue;
            }

            $native['start']('lsd_uwcs_' . $scope, [
                'label' => ucfirst($scope), 'tab' => $scope, 'responsive' => false,
            ]);
            foreach ($entries as $entry) $this->add_field($native, $entry['field']);
            $native['end']();
        }
    }

    /**
     * Place controls and historical aliases in named sections and tabs from JSON.
     *
     * @param string $widget
     * @param array $compiled
     * @param array $native
     * @param array $groups
     * @return void
     */
    private function register_grouped_ui(string $widget, array $compiled, array $native, array $groups): void
    {
        // Resolve groups and each control's native placement.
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
        $ids = [];
        $index = 0;
        foreach ($compiled as $scope => $fields)
        {
            foreach ($fields as $entry)
            {
                $id = $entry['canonicalId'];
                $ids[$id] = $entry['nativeId'];
                $control = $this->registry->control($widget, $id);
                $placement = $control['nativeUi']['lsdtb'] ?? [];
                $locations = array_merge([$placement], $placement['also'] ?? []);
                foreach ($locations as $location)
                {
                    $explicit_group = $location['section'] ?? null;
                    if ($explicit_group !== null && !isset($groups[$explicit_group]))
                        throw new LogicException('Unknown Template Builder UI section: ' . $widget . '/' . $explicit_group . '.');
                    $group = is_string($explicit_group) && isset($groups[$explicit_group])
                        ? $explicit_group : (self::ui_group($widget, $control, $groups) ?? $scope);
                    if ($scope === 'style' && isset($groups[$group])
                        && in_array($groups[$group]['label']['text'] ?? '', ['Style', 'Design'], true))
                    {
                        if (isset($groups[$group]['tabs'])) $groups[$group]['label'] = ['text' => 'General'];
                        else
                        {
                            [$component, $label] = self::component_group($widget, $control, $this->registry->get($widget));
                            if (!isset($groups[$component])) $groups[$component] = [
                                'id' => $component, 'label' => $label, 'scope' => 'style',
                            ];
                            $group = $component;
                        }
                    }
                    $tab = $location['tab'] ?? self::ui_tab($control, $groups[$group] ?? []);
                    if (!isset($groups[$group]) || ($groups[$group]['scope'] !== $scope && empty($location['crossScope'])))
                        throw new LogicException('Unknown Template Builder UI section: ' . $widget . '/' . $group . '.');
                    if ($tab !== '' && !isset($groups[$group]['tabs']['items'][$tab]))
                        throw new LogicException('Unknown Template Builder UI tab: ' . $widget . '/' . $group . '/' . $tab . '.');
                    $entries[$group][$tab][] = [
                        'entry' => $entry,
                        'order' => $location['order'] ?? (1000 + $index),
                        'index' => $index,
                    ];
                }
                $index++;
            }
        }

        // Create state tabs and register grouped fields.
        $this->add_state_tabs($widget, $groups, $entries);

        foreach ($groups as $group => $section)
        {
            if (empty($entries[$group])) continue;
            $scope = $section['scope'];
            $options = [
                'label' => $this->ui_label($section['label']),
                'tab' => $scope,
                'responsive' => $scope === 'style',
            ];
            if (isset($section['condition'])) $options['condition'] = $this->native_condition($section['condition'], $ids);
            if (isset($section['nativeCondition'])) $options['condition'] = $section['nativeCondition'];
            if (isset($section['conditionProvider']))
            {
                $provider = $section['conditionProvider'];
                $values = array_keys($this->registry->options($widget, $provider['control'], ['builder' => 'lsdtb']));
                $options['condition'] = ['relation' => 'OR'];
                foreach ($provider['positions'] as $position) $options['condition'][$position] = $values;
            }
            $native['start']($section['id'], $options);

            if (isset($section['tabs']))
            {
                $this->add_group_fields($native, $entries[$group][''] ?? []);
                $native['tabs_start']($section['tabs']['id']);
                foreach ($section['tabs']['items'] as $tab => $tab_meta)
                {
                    if (empty($entries[$group][$tab])) continue;
                    $tab_options = ['label' => $this->ui_label($tab_meta['label'])];
                    if (isset($tab_meta['condition']))
                        $tab_options['condition'] = $this->native_condition($tab_meta['condition'], $ids);
                    if (isset($tab_meta['nativeCondition'])) $tab_options['condition'] = $tab_meta['nativeCondition'];
                    $native['tab_start']($tab_meta['id'], $tab_options);
                    $state = strtolower($tab_meta['label']['text'] ?? '');
                    $this->add_group_fields($native, $entries[$group][$tab], $state);
                    $native['tab_end']();
                }
                $native['tabs_end']();
            }
            else $this->add_group_fields($native, $entries[$group][''] ?? []);
            $native['end']();
        }
    }

    /**
     * Sort only the editor placement; canonical declaration order stays intact.
     *
     * @param array $native
     * @param array $entries
     * @return void
     */
    private function add_group_fields(array $native, array $entries, string $tab = ''): void
    {
        usort($entries, static function (array $left, array $right): int
        {
            return ($left['order'] <=> $right['order']) ?: ($left['index'] <=> $right['index']);
        });
        foreach ($entries as $item)
        {
            $entry = $item['entry'];
            $field = $this->state_field($entry, $tab);
            $this->add_field($native, $field);
        }
    }

    /**
     * Reuse historical Options and Normal/Hover containers from JSON placement metadata.
     *
     * @param string $widget
     * @param array $compiled
     * @param array $native
     * @param array $ui
     * @return void
     */
    private function register_native_ui(string $widget, array $compiled, array $native, array $ui): void
    {
        // Sort compiled controls into their historical sections.
        $sections = ['content' => [], 'style' => [], 'advanced' => []];
        foreach ($compiled as $scope => $entries)
        {
            foreach ($entries as $entry)
            {
                $control = $this->registry->control($widget, $entry['canonicalId']);
                $tab = $control['nativeFormat']['lsdtb']['tab'] ?? $scope;
                if (!isset($sections[$tab])) throw new LogicException('Unknown Template Builder control tab: ' . $tab . '.');
                $sections[$tab][] = $entry;
            }
        }

        // Register sections and optional Normal and Hover tabs.
        foreach ($sections as $scope => $entries)
        {
            if (!$entries) continue;
            if ($scope === 'style')
            {
                $this->register_grouped_ui($widget, ['style' => $entries], $native, ['style' => self::standard_ui_groups()['style']]);
                continue;
            }
            $placement = $ui['sections'][$scope] ?? [];
            $native['start']($placement['id'] ?? 'lsd_uwcs_' . $scope, [
                'label' => isset($placement['label']) ? $this->ui_label($placement['label']) : ucfirst($scope),
                'tab' => $scope, 'responsive' => $scope === 'style',
            ]);

            $entries = $this->ui_ordered($widget, $entries);
            if ($scope === 'style' && isset($placement['tabs']))
            {
                foreach (['tabs_start', 'tab_start', 'tab_end', 'tabs_end'] as $callback)
                    if (!isset($native[$callback])) throw new LogicException('Template style controls require native tab callbacks.');
                $native['tabs_start']($placement['tabs']['id']);
                foreach (['normal', 'hover'] as $state)
                {
                    $state_entries = array_filter($entries, function (array $entry) use ($widget, $state): bool
                    {
                        $control = $this->registry->control($widget, $entry['canonicalId']);
                        return (in_array('hover', $control['states'] ?? [], true) ? 'hover' : 'normal') === $state;
                    });
                    if (!$state_entries) continue;
                    $native['tab_start']($placement['tabs'][$state], ['label' => $this->label(['text' => ucfirst($state), 'escapeHtml' => true])]);
                    foreach ($state_entries as $entry) $this->add_field($native, $this->state_field($entry, $state));
                    $native['tab_end']();
                }
                $native['tabs_end']();
            }
            else foreach ($entries as $entry) $this->add_field($native, $entry['field']);
            $native['end']();
        }
    }

    /**
     * Pass one compiled field to the native element without redefining it.
     *
     * @param array $native
     * @param array $field
     * @return void
     */
    private function add_field(array $native, array $field): void
    {
        $id = $field['id'];
        unset($field['id']);
        $native['add']($id, $field);
    }

    /**
     * Identify the Template Builder saved-setting format.
     *
     * @return string
     */
    public function builder(): string
    {
        return 'lsdtb';
    }

    /**
     * Template renderers receive the settings object without its storage root.
     *
     * @param string $widget
     * @param array $saved
     * @param string $prefix
     * @return array
     */
    public function contents(string $widget, array $saved, string $prefix = ''): array
    {
        if (!isset($saved['settings']) && (isset($saved['content']) || isset($saved['style']) || isset($saved['advanced'])))
            $saved = ['settings' => $saved];
        return parent::contents($widget, $saved, $prefix);
    }

    /**
     * Apply the native editor's standard translation settings to section labels.
     *
     * @param array $value
     * @return string
     */
    private function ui_label(array $value): string
    {
        if (!isset($value['domain'])) $value['domain'] = 'listdom';
        if (!isset($value['escapeHtml'])) $value['escapeHtml'] = true;
        return $this->label($value);
    }

    /**
     * Choose the matching Template Builder form type.
     *
     * @param array $control
     * @return string
     */
    protected function native_type(array $control): string
    {
        if (!empty($control['nativeFormat']['lsdtb']['type'])) return $control['nativeFormat']['lsdtb']['type'];
        switch ($control['type'])
        {
            case 'text': return 'text';
            case 'textarea': return 'textarea';
            case 'number': return 'number';
            case 'switch': return 'switcher';
            case 'choice': return !empty($control['multiple']) ? 'checkboxes' : 'select';
            case 'color': return 'colorpicker';
            case 'dimension': return strpos($control['css']['value'] ?? '', '{{VALUE}}px') !== false
                ? 'number' : 'unit_number';
            case 'spacing':
                if (($control['nativeFormat']['lsdtb']['type'] ?? '') === 'border') return 'border';
                if (array_column($control['css']['declarations'] ?? [], 'property') === [
                    'border-top-left-radius', 'border-top-right-radius',
                    'border-bottom-right-radius', 'border-bottom-left-radius',
                ]) return 'corner_radius';
                $property = $control['css']['property'] ?? ($control['css']['declarations'][0]['property'] ?? '');
                if (strpos($property, 'border-') === 0 && strpos($property, '-width') !== false) return 'border_width';
                if (strpos($property, 'padding') === 0 || strpos($control['id'], 'padding') === 0) return 'padding';
                if (strpos($property, 'margin') === 0) return 'margin';
                throw new LogicException('Template Builder spacing needs a padding or margin CSS recipe.');
            case 'typography': return 'typography';
            case 'border': return 'border';
            case 'shadow': return 'text';
            case 'icon': return 'iconpicker';
            case 'image': return 'imagepicker';
            case 'url': return 'url';
            case 'repeater': return 'repeater';
        }
        throw new LogicException('Unsupported Template Builder control type: ' . $control['type'] . '.');
    }

    /**
     * Assemble a Template Builder field and its optional rules.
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
        $field = ['id' => $id, 'type' => $type, 'label' => $this->label($control['label'])];
        if ($type === 'select' && $options === null && isset($control['nativeFormat']['lsdtb']['optionsControl']))
            $options = $this->registry->options($this->widget, $control['nativeFormat']['lsdtb']['optionsControl'], ['builder' => 'lsdtb']);
        if (in_array($type, ['text', 'textarea', 'number', 'select', 'url'], true)) $field['class'] = 'lsd-admin-input';
        if (isset($control['valueShape'])) $field['valueShape'] = $control['valueShape'];
        if (isset($control['description'])) $field['description'] = $this->description($control);
        if ($type === 'repeater')
        {
            $default = $default === null ? null : $this->repeater_rows($control, $default);
            $field['fields'] = array_values($this->repeater_fields($control));
        }
        if ($type === 'unit_number' && is_string($default)
            && preg_match('/^(-?(?:\d+|\d*\.\d+))(px|em|rem|%|vw|vh)$/', $default, $match))
            $default = ['value' => $match[1], 'unit' => $match[2]];
        if ($default !== null) $field['default'] = $default;
        if ($options !== null) $field['options'] = $options;
        // Preserve multiple selections when a choice uses the native select field.
        if ($type === 'select' && !empty($control['multiple'])) $field['multiple'] = true;
        if ($condition !== null) $field['condition'] = $condition;
        if (isset($control['responsive'])) $field['responsive'] = true;
        if (isset($control['min'])) $field['min'] = $control['min'];
        if (isset($control['max'])) $field['max'] = $control['max'];
        if (isset($control['step'])) $field['step'] = $control['step'];
        if ($type === 'unit_number') $field['valueUnit'] = $control['nativeFormat']['lsdtb']['valueUnit'] ?? 'px';
        if ($type === 'corner_radius')
            $field['cornerRadiusImportant'] = array_map(static function (array $declaration): bool
            {
                return strpos((string) ($declaration['value'] ?? ''), '!important') !== false;
            }, $control['css']['declarations'] ?? []);
        if ($recipe !== null)
        {
            $declaration = in_array($type, ['padding', 'margin', 'border', 'border_width', 'corner_radius', 'typography'], true)
                ? '{{VALUE}}' : implode(' ', LSD_Controls_Style_Recipe::declarations($recipe));
            $field['selectors'] = array_fill_keys($recipe['selectors'], $declaration);
        }

        $native = $control['nativeFormat']['lsdtb']['field'] ?? null;
        if ($native !== null) $field = array_replace($field, $native);

        return $field;
    }

    /**
     * Convert a canonical visibility rule to Template Builder syntax.
     *
     * @param array $condition
     * @param array $ids
     * @return array
     */
    protected function native_condition(array $condition, array $ids): array
    {
        [$id, $operator, $value] = $this->simple_condition($condition, $ids);
        if (!in_array($operator, ['eq', 'in'], true)) throw new LogicException('Unsupported Template Builder condition operator: ' . $operator . '.');

        return [$id => $value];
    }

    /**
     * Translate a supported Template repeater sibling condition.
     *
     * @param array $condition
     * @param array $ids
     * @param array $fields
     * @return array
     */
    protected function native_nested_condition(array $condition, array $ids, array $fields): array
    {
        [$id, $operator, $value] = $this->nested_rule($condition, $ids, $fields);
        if (!in_array($operator, ['eq', 'in'], true)) throw new LogicException('Unsupported Template repeater condition operator: ' . $operator . '.');
        return [$id => $value];
    }

}
