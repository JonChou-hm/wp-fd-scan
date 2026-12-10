<?php

class LSD_Controls_Adapter_Bricks extends LSD_Controls_Adapter
{
    /** Render saved styles that Bricks cannot emit through its native CSS mappings. */
    public function style_css(string $widget, array $saved, string $selector, int $tablet, int $phone): string
    {
        return $this->render_style($widget, $saved, $selector,
                ['tablet' => $tablet, 'phone' => $phone], false, false, true)
            . $this->render_style($widget, $saved, $selector,
                ['tablet' => $tablet, 'phone' => $phone], false, false, false, true)
            . $this->unmapped_css($widget, $saved, $selector, $tablet, $phone);
    }

    /** Render recipes that have no equivalent native Bricks CSS declaration. */
    private function unmapped_css(string $widget, array $saved, string $selector, int $tablet, int $phone): string
    {
        $ids = [];
        $entries = $this->compile($widget, false, $this->generated_style_ids($widget))['sections']['style'];
        foreach ($entries as $entry)
        {
            $id = $entry['canonicalId'];
            $control = $this->registry->control($widget, $id);
            if (!empty($control['nativeFormat']['bricks']['runtimeCss']) || !empty($entry['field']['css'])) continue;
            $ids[] = $id;
        }
        if (!$ids) return '';

        $css = LSD_Controls_Style::render($this->registry, $widget, 'bricks',
            $this->compile($widget, false, $ids)['sections']['style'],
            $this->settings->read($widget, 'bricks', $saved), $selector,
            ['tablet' => $tablet, 'phone' => $phone]);
        if ($widget === 'search') $css = str_replace($selector . ' .lsdaddbrx-search-shortcode',
            $selector . '.lsdaddbrx-search-shortcode', $css);
        return $css;
    }

    /**
     * Identify the verified native control owner.
     *
     * @param string $widget Widget ID.
     * @param array $control Canonical control.
     * @return ?array
     */
    public static function native_equivalent(string $widget, array $control): ?array
    {
        $owner = null;
        if ($widget === 'gallery' && $control['id'] === 'object_fit') $owner = 'image_object_fit';
        if ($widget === 'availability' && $control['id'] === 'one_day_icon_gap') $owner = 'one_day_gap';
        return $owner === null ? null : ['group' => 'control', 'element' => 'module',
            'state' => 'normal', 'control' => $owner];
    }

    /**
     * Add canonical controls to the native element's control array.
     *
     * @param string $widget
     * @param array $native
     * @param array $selected
     * @return void
     */
    public function register_controls(string $widget, array &$native, array $selected = []): void
    {
        $ids = $this->registration_ids($widget, $selected);
        if (!$ids) return;
        foreach ($this->controls($widget, $ids) as $id => $control)
        {
            if (isset($native[$id])) throw new LogicException('Canonical Bricks control collides with a native control: ' . $id . '.');
            $native[$id] = $control;
        }
    }

    /**
     * Identify the Bricks saved-setting format.
     *
     * @return string
     */
    public function builder(): string
    {
        return 'bricks';
    }

    /** Bricks already provides visibility controls for every element. */
    public function generated_ids(string $widget): array
    {
        return array_values(array_diff(parent::generated_ids($widget),
            ['hide_on_desktop', 'hide_on_tablet', 'hide_on_mobile']));
    }

    /**
     * Choose the matching Bricks control type.
     *
     * @param array $control
     * @return string
     */
    protected function native_type(array $control): string
    {
        switch ($control['type'])
        {
            case 'text': return 'text';
            case 'textarea': return 'textarea';
            case 'richtext': return 'editor';
            case 'dimension': return $control['nativeFormat']['bricks']['type'] ?? 'number';
            case 'number': return 'number';
            case 'switch': return 'checkbox';
            case 'choice': return $control['nativeFormat']['bricks']['type'] ?? 'select';
            case 'color': return 'color';
            case 'spacing': return 'dimensions';
            case 'typography': return 'typography';
            case 'background': return 'background';
            case 'border': return 'border';
            case 'shadow': return $control['nativeFormat']['bricks']['type'] ?? 'box-shadow';
            case 'icon': return 'icon';
            case 'image': return 'image';
            case 'url': return 'link';
            case 'repeater': return 'repeater';
            case 'heading': return 'heading';
            case 'divider': return 'separator';
            case 'html': return 'info';
        }
        throw new LogicException('Unsupported Bricks control type: ' . $control['type'] . '.');
    }

    /**
     * Assemble a Bricks field with its CSS and visibility rules.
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
        $field = [
            'tab' => $control['scope'],
            'label' => $this->label($control['label']),
            'type' => $type,
        ];

        if ($control['scope'] === 'style')
        {
            // Reuse the component group already declared for another native editor.
            [$group, $label, $order] = $this->style_group($control);
            $field['group'] = $group;
            $field['lsd_uwcs_group_label'] = $this->label($label);
            $field['lsd_uwcs_group_order'] = $order;
            $field['lsd_uwcs_is_hover'] = self::is_hover($control);
        }
        if (isset($control['description'])) $field['description'] = $this->description($control);
        if ($type === 'info') $field['content'] = $this->description($control);
        if ($type === 'repeater')
        {
            $default = $default === null ? null : $this->repeater_rows($control, $default);
            $field['fields'] = $this->repeater_fields($control);
        }
        if ($default !== null) $field['default'] = $default;
        if ($options !== null) $field['options'] = $options;
        if (!empty($control['multiple'])) $field['multiple'] = true;
        if (isset($control['min'])) $field['min'] = $control['min'];
        if (isset($control['max'])) $field['max'] = $control['max'];
        if (isset($control['step'])) $field['step'] = $control['step'];
        if ($type === 'number' && $control['type'] === 'dimension'
            && empty($control['nativeFormat']['bricks']['runtimeCss'])) $field['units'] = true;
        if ($condition !== null) $field['required'] = $condition;
        if (isset($control['responsive'])) $field['responsive'] = true;

        // Compound choice recipes are emitted by the widget's runtime style renderer.
        $radius_dimensions = $type === 'dimensions' && $recipe !== null
            && isset($recipe['declarations'][0]['property'])
            && strpos($recipe['declarations'][0]['property'], 'border-') === 0
            && strpos($recipe['declarations'][0]['property'], '-radius') !== false;
        if ($recipe !== null && empty($control['nativeFormat']['bricks']['runtimeCss']) && !$radius_dimensions)
        {
            $field['css'] = [];
            foreach ($recipe['selectors'] as $selectors)
            {
                // Bricks scopes each native CSS rule to the element root.
                foreach (LSD_Controls_Style::branches($selectors) as $selector)
                {
                    $selector = trim(str_replace(['{{WRAPPER}}', '{{SELECTOR}}'], '', $selector));
                    if ($selector === '' || strpos($selector, '{{') !== false) throw new LogicException('Bricks CSS mapping needs a resolved inner selector.');
                    if ($this->widget === 'search' && strpos($selector, '.lsdaddbrx-search-shortcode') === 0)
                        $selector = '&' . $selector;
                    // Bricks expands these native compound values with its own save codec.
                    if (in_array($type, ['border', 'dimensions', 'typography'], true))
                    {
                        $property = $control['nativeFormat']['bricks']['cssProperty']
                            ?? (['border' => 'border', 'typography' => 'font'][$type]
                                ?? (strpos($recipe['declarations'][0]['property'], 'margin') === 0 ? 'margin' : 'padding'));
                        $rule = ['selector' => $selector, 'property' => $property];
                        if (!empty($control['nativeFormat']['bricks']['important'])) $rule['important'] = true;
                        $field['css'][] = $rule;
                        continue;
                    }
                    foreach ($recipe['declarations'] as $declaration)
                    {
                        // Static companions are emitted by the canonical frontend recipe.
                        if (strpos($declaration['value'], '{{VALUE}}') === false) continue;
                        if ($type === 'number' && in_array($declaration['value'], ['{{VALUE}}px', '{{VALUE}}px !important'], true))
                        {
                            $field['unit'] = 'px';
                            $rule = ['selector' => $selector, 'property' => $declaration['property']];
                            if ($declaration['value'] === '{{VALUE}}px !important') $rule['important'] = true;
                            $field['css'][] = $rule;
                            continue;
                        }
                        if (!in_array($declaration['value'], ['{{VALUE}}', '{{VALUE}} !important'], true)
                            && empty($control['nativeFormat']['bricks']['cssProperty']))
                            throw new LogicException('Bricks native CSS mapping cannot express a compound value recipe.');
                        $property = count($recipe['declarations']) === 1
                            ? ($control['nativeFormat']['bricks']['cssProperty'] ?? $declaration['property'])
                            : $declaration['property'];
                        $rule = ['selector' => $selector, 'property' => $property];
                        if ($declaration['value'] === '{{VALUE}} !important') $rule['important'] = true;
                        $field['css'][] = $rule;
                    }
                }
            }
        }
        if ($this->widget === 'gallery' && in_array($control['id'], ['image_height', 'image_object_fit'], true)
            && !empty($field['css']))
        {
            foreach ($field['css'] as &$rule) $rule['important'] = true;
            unset($rule);
            if ($control['id'] === 'image_height') foreach ($field['css'] as $rule)
            {
                $field['css'][] = array_replace($rule, ['property' => 'min-height']);
                $field['css'][] = array_replace($rule, ['property' => 'max-height']);
            }
        }
        $native = $control['nativeFormat']['bricks']['field'] ?? null;
        if ($native !== null) $field = array_replace($field, $native);
        // Bricks expects keyed select choices; numeric PHP keys otherwise serialize as a list.
        if ($type === 'select' && isset($field['options']) && is_array($field['options'])
            && $field['options'] && array_keys($field['options']) === range(0, count($field['options']) - 1))
            $field['options'] = (object) $field['options'];
        return $field;
    }

    /** Find the existing logical Style group for a Bricks control. */
    private function style_group(array $control): array
    {
        return self::component_group($this->widget, $control, $this->registry->get($this->widget));
    }

    /**
     * Convert a canonical visibility rule to Bricks syntax.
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
            case 'eq': return [$id, '=', $value];
            case 'neq': return [$id, '!=', $value];
        }

        throw new LogicException('Unsupported Bricks condition operator: ' . $operator . '.');
    }

    /**
     * Translate a simple sibling rule to Bricks required syntax.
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
            case 'eq': return [$id, '=', $value];
            case 'neq': return [$id, '!=', $value];
        }
        throw new LogicException('Unsupported Bricks repeater condition operator: ' . $operator . '.');
    }

    /**
     * Index compiled Bricks fields by native ID.
     *
     * @param string $widget
     * @param array $selected
     * @return array
     */
    public function controls(string $widget, array $selected = []): array
    {
        $controls = [];
        foreach ($this->compile($widget, false, $selected)['sections'] as $entries)
            foreach ($this->ui_ordered($widget, $entries) as $entry) $controls[$entry['nativeId']] = $entry['field'];

        return $controls;
    }
}
