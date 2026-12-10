<?php

class LSD_Controls_Adapter_Divi4 extends LSD_Controls_Adapter
{
    private array $hover_groups = [];

    /**
     * Native design groups retained by controls consolidated under a historical ID.
     *
     * @param string $widget
     * @param array $control
     * @return ?array
     */
    public static function native_equivalent(string $widget, array $control): ?array
    {
        // Match visibility and historically owned fields.
        $devices = [
            'hide_on_desktop' => 'desktop',
            'hide_on_tablet' => 'tablet',
            'hide_on_mobile' => 'phone',
        ];
        if (isset($devices[$control['id']]))
        {
            return ['group' => 'disabled_on', 'element' => 'module', 'state' => 'normal', 'device' => $devices[$control['id']]];
        }
        if ($widget === 'map' && $control['id'] === 'frame_radius')
            return ['group' => 'control', 'element' => 'map_frame', 'state' => 'normal', 'control' => 'frame_border'];
        if ($widget === 'direction' && in_array($control['id'], ['direction_border', 'direction_border_hover'], true))
            return ['group' => 'borders', 'element' => 'direction_border',
                'state' => $control['id'] === 'direction_border_hover' ? 'hover' : 'normal'];
        if ($widget === 'gallery' && $control['id'] === 'arrow_text_shadow')
            return ['group' => 'text_shadow', 'element' => 'gallery_arrows', 'state' => 'normal'];
        if ($widget === 'availability' && $control['id'] === 'one_day_icon_gap')
            return ['group' => 'control', 'element' => 'module', 'state' => 'normal', 'control' => 'one_day_gap'];
        if ($widget === 'attributes' && in_array($control['id'],
            ['checkbox_value_items_border', 'checkbox_value_items_typography'], true))
            return ['group' => $control['type'] === 'border' ? 'borders' : 'fonts',
                'element' => $control['type'] === 'border' ? 'checkbox_value_border' : 'checkbox_value_typography',
                'state' => 'normal',
                'control' => $control['type'] === 'border' ? 'checkbox_value_border' : 'checkbox_value_typography'];

        // Match shared native design groups.
        $owners = [
            'backbutton' => ['button_typography' => ['fonts', 'button']],
            'remark' => ['remark_border' => ['borders', 'remark']],
            'rate' => [
                'rate_typography' => ['fonts', 'rate'],
                'summary_typography' => ['fonts', 'summary'],
                'text_shadow' => ['text_shadow', 'rate'],
            ],
        ];
        $owner = $owners[$widget][$control['id']] ?? null;
        if ($owner !== null) return ['group' => $owner[0], 'element' => $owner[1], 'state' => 'normal'];
        if (in_array($widget, ['abuse', 'faq', 'tags', 'locations', 'price', 'map', 'gallery', 'contact', 'availability', 'direction', 'attributes', 'owner', 'image'], true) && $control['scope'] === 'style')
        {
            if ($control['type'] === 'typography')
                return ['group' => 'fonts', 'element' => $control['id'], 'state' => 'normal'];
            if ($control['type'] === 'border')
            {
                $hover = strpos($control['id'], '_hover_border') !== false;
                return ['group' => 'borders',
                    'element' => $hover ? str_replace('_hover_border', '_border', $control['id']) : $control['id'],
                    'state' => $hover ? 'hover' : 'normal'];
            }
        }
        return null;
    }

    /**
     * Merge canonical fields into the native module's field list.
     *
     * @param string $widget
     * @param array $native
     * @param array $selected
     * @return array
     */
    public function register_controls(string $widget, array $native, array $selected = []): array
    {
        $ids = $this->registration_ids($widget, $selected);
        foreach ($ids ? $this->fields($widget, $ids) : [] as $id => $field)
        {
            if (isset($native[$id])) throw new LogicException('Canonical Divi 4 field collides with a native field: ' . $id . '.');
            $native[$id] = $field;
        }

        // Hidden fields retain shortcode attributes for saved styles owned by native design groups.
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            if (empty($control['nativeEquivalents']['divi4']['preserveCss'])) continue;
            $mapping = $this->registry->mapping($widget, $control['id'], 'divi4');
            if ($mapping === null) throw new LogicException('Divi 4 preserved CSS needs a historical field: ' . $widget . '/' . $control['id'] . '.');
            foreach ($mapping['ids'] as $id)
            {
                if (isset($native[$id])) throw new LogicException('Divi 4 preserved field collides with a native field: ' . $id . '.');
                $native[$id] = ['type' => 'hidden'];
                if (count($mapping['defaults'] ?? []) === 1) $native[$id]['default'] = $mapping['defaults'][0];
            }
            foreach ($mapping['legacyComponents'] ?? [] as $component)
            {
                $id = $component['path'][0];
                if (!isset($native[$id])) $native[$id] = ['type' => 'hidden'];
            }
        }
        return $native;
    }

    /**
     * Identify the Divi 4 saved-setting format.
     *
     * @return string
     */
    public function builder(): string
    {
        return 'divi4';
    }

    /** Return the component toggles shared with the other Listdom editors. */
    public function groups(string $widget): array
    {
        $this->widget = $widget;
        $groups = ['general' => ['toggles' => []], 'advanced' => ['toggles' => []]];
        $definition = $this->registry->get($widget);
        $ids = array_flip($this->generated_ids($widget));
        $hover = [];

        // Collect visible components and their state-specific controls.
        foreach ($definition['controls'] as $control)
        {
            if (!isset($ids[$control['id']])) continue;
            [$slug, $label, $order] = $this->group($control);
            $tab = $control['scope'] === 'content' ? 'general' : 'advanced';
            if ($this->uses_native_group($control)) continue;
            // Divi places priorities below 10 ahead of its native toggles.
            if (!isset($groups[$tab]['toggles'][$slug]))
                $groups[$tab]['toggles'][$slug] = ['title' => $this->label($label), 'priority' => min($order, 1000) - 1001];
            if ($tab === 'advanced' && self::is_hover($control)) $hover[$slug] = true;
        }

        foreach (array_keys($hover) as $slug)
        {
            $groups['advanced']['toggles'][$slug]['tabbed_subtoggles'] = true;
            $groups['advanced']['toggles'][$slug]['sub_toggles'] = [
                'normal' => ['name' => esc_html__('Normal', 'listdom-divi')],
                'hover' => ['name' => esc_html__('Hover', 'listdom-divi')],
            ];
        }

        return $groups;
    }

    /** Check whether a component has a separate hover field. */
    private function has_hover(string $slug): bool
    {
        if (!isset($this->hover_groups[$this->widget]))
        {
            $this->hover_groups[$this->widget] = [];
            $ids = array_flip($this->generated_ids($this->widget));
            foreach ($this->registry->get($this->widget)['controls'] as $control)
            {
                if (!isset($ids[$control['id']]) || $control['scope'] !== 'style'
                    || $this->uses_native_group($control) || !self::is_hover($control)) continue;
                [$group] = $this->group($control);
                $this->hover_groups[$this->widget][$group] = true;
            }
        }

        return isset($this->hover_groups[$this->widget][$slug]);
    }

    /** Match one canonical field to its existing component section. */
    private function group(array $control): array
    {
        $definition = $this->registry->get($this->widget);
        if ($control['scope'] === 'content') $group = self::content_group($this->widget, $control, $definition);
        elseif ($control['scope'] === 'style') $group = self::divi_style_group($this->widget, $control, $definition, 'divi4');
        else $group = ['lsd_uwcs_advanced', ['text' => 'Advanced'], PHP_INT_MAX];

        $group[0] = substr($group[0], strlen('lsd_uwcs_'));
        return $group;
    }

    /** Keep widget-specific native sections while consolidating generic design groups. */
    private function uses_native_group(array $control): bool
    {
        $native = $control['nativeUi']['divi4']['group'] ?? null;
        return $native !== null && strpos($native, 'lsdUwcsStyle') !== 0
            && !in_array($native, ['text', 'background', 'margin_padding'], true);
    }

    /**
     * Select scalar styles with a verified Divi 4 target and native field codec.
     *
     * @param string $widget
     * @return array
     */
    public function scalar_style_ids(string $widget): array
    {
        // Narrow runtime styles to the fields supported by Divi's scalar renderer.
        $ids = [];
        foreach ($this->runtime_style_ids($widget) as $id)
        {
            $control = $this->registry->control($widget, $id);
            // Scalar styles keep the historical direct-target restriction.
            $target = $control['target'] ?? null;
            if (is_string($target) && isset($this->registry->targets()[$target]['ref'])) continue;
            if ($control['type'] !== 'color')
            {
                if ($control['type'] !== 'spacing') continue;
                $property = $control['css']['property'] ?? ($control['css']['declarations'][0]['property'] ?? '');
                if (strpos($property, 'padding') !== 0 && strpos($property, 'margin') !== 0) continue;
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * Styles whose saved values Divi 4 fields can pass to the canonical renderer.
     *
     * @param string $widget
     * @return array
     */
    public function runtime_style_ids(string $widget): array
    {
        // Select style recipes supported by Divi 4's runtime renderer.
        $ids = [];
        $targets = $this->registry->targets();
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            if ($control['scope'] !== 'style' || !$this->registry->control_available($widget, $control['id'], 'divi4')) continue;
            if (isset($control['nativeEquivalents']['divi4'])) continue;
            if (!in_array($control['type'], ['color', 'dimension', 'number', 'choice', 'switch', 'spacing'], true)) continue;
            $target = $control['target'] ?? null;
            while (is_string($target) && isset($targets[$target]['ref'])) $target = $targets[$target]['ref'];
            $selectors = is_string($target) ? ($targets[$target]['divi4'] ?? null) : ($target['divi4'] ?? null);
            if (!$selectors || empty($control['css'])) continue;
            if ($control['type'] === 'spacing')
            {
                $property = $control['css']['property'] ?? ($control['css']['declarations'][0]['property'] ?? '');
                if (strpos($property, 'padding') !== 0 && strpos($property, 'margin') !== 0
                    && strpos($property, 'border-') !== 0) continue;
            }
            LSD_Controls_Style_Recipe::for_control($control, $targets, 'divi4');
            $ids[] = $control['id'];
        }

        return $ids;
    }

    /**
     * Choose the matching Divi 4 control type.
     *
     * @param array $control
     * @return string
     */
    protected function native_type(array $control): string
    {
        if (!empty($control['nativeFormat']['divi4']['type'])) return $control['nativeFormat']['divi4']['type'];
        switch ($control['type'])
        {
            case 'text': return 'text';
            case 'url': return 'text';
            case 'textarea': return 'textarea';
            case 'repeater':
                if (($control['nativeFormat']['divi4']['codec'] ?? '') === 'json_rows') return 'textarea';
                break;
            case 'dimension':
                $sides = array_column($control['valueShape'] ?? [], 'id');
                if (count($sides) === 4 && !array_diff(['top', 'right', 'bottom', 'left'], $sides))
                    return 'custom_padding';
                return 'range';
            case 'number': return 'range';
            case 'switch': return 'yes_no_button';
            case 'choice': return !empty($control['multiple']) ? 'multiple_checkboxes' : 'select';
            case 'color': return 'color-alpha';
            case 'spacing':
                if (($control['nativeFormat']['divi4']['type'] ?? '') === 'custom_padding') return 'custom_padding';
                if (($control['nativeFormat']['divi4']['type'] ?? '') === 'range') return 'range';
                $property = $control['css']['property'] ?? ($control['css']['declarations'][0]['property'] ?? '');
                if (strpos($property, 'margin') === 0) return 'custom_margin';
                if (strpos($property, 'padding') === 0 || strpos($control['id'], 'padding') === 0) return 'custom_padding';
                if (strpos($property, 'border-') === 0 && strpos($property, 'radius') !== false) return 'custom_padding';
                throw new LogicException('Divi 4 spacing needs an explicit margin or padding recipe.');
            case 'icon': return 'select_icon';
            case 'typography':
                if (!empty($control['nativeEquivalents']['divi4']['preserveCss'])) return 'text';
                break;
            case 'html':
            case 'heading': return 'text';
        }

        throw new LogicException('No verified Divi 4 native field or reusable codec for ' . $control['type'] . '.');
    }

    /**
     * Assemble a Divi 4 field with its style and visibility rules.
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
        // Prepare the native field and saved defaults.
        $field = [
            'label' => $this->label($control['label']),
            'type' => $type,
            'tab_slug' => $control['scope'] === 'content' ? 'general' : 'advanced',
        ];
        [$group] = $this->group($control);
        $field['toggle_slug'] = $this->uses_native_group($control)
            ? $control['nativeUi']['divi4']['group'] : $group;
        if ($control['scope'] === 'content') $field['option_category'] = 'basic_option';

        if (isset($control['description'])) $field['description'] = $this->description($control);
        if ($control['type'] === 'repeater' && ($control['nativeFormat']['divi4']['codec'] ?? '') === 'field_label_rows')
        {
            if (count($control['fields'] ?? []) !== 2) throw new LogicException('Divi 4 field label rows need two subfields.');
            $field['description'] = esc_html__('Enter a field name or key, then :: and an optional label. Add one field per row.', 'listdom-divi');
            $default = '';
        }
        if ($control['type'] === 'repeater' && ($control['nativeFormat']['divi4']['codec'] ?? '') === 'json_rows')
        {
            $field['description'] = esc_html__('Enter a JSON array of rows with field_key, label, and show values.', 'listdom-divi');
            $default = '';
        }
        if (in_array($control['type'], ['html', 'heading'], true)) $field['readonly'] = true;
        if ($default !== null) $field['default_on_front'] = $default;
        if (in_array($type, ['range', 'custom_padding', 'custom_margin'], true) && $default !== null) $field['default'] = $default;
        if ($type === 'yes_no_button')
        {
            $mapping = $this->registry->mapping($this->widget, $control['id'], 'divi4');
            $values = $mapping['boolean'] ?? LSD_Controls_Mapping::boolean('divi4');
            $field['options'] = [
                $values['false'] => esc_html__('No', 'listdom-divi'),
                $values['true'] => esc_html__('Yes', 'listdom-divi'),
            ];
        }
        if ($options !== null) $field['options'] = $options;

        // Attach range, responsive, and conditional settings.
        if (isset($control['min']) || isset($control['max']) || isset($control['step']))
        {
            $field['range_settings'] = [];
            foreach (['min', 'max', 'step'] as $key) if (isset($control[$key])) $field['range_settings'][$key] = $control[$key];
        }
        if ($type === 'range' && isset($control['nativeFormat']['divi4']['units']))
            $field['allowed_units'] = $control['nativeFormat']['divi4']['units'];

        if ($condition !== null) $field[$condition['key']] = $condition['values'];
        if (isset($control['responsive'])) $field['mobile_options'] = true;
        if (isset($control['states']) && in_array('hover', $control['states'], true) && in_array('normal', $control['states'], true)) $field['hover'] = 'tabs';

        $native = $control['nativeFormat']['divi4']['field'] ?? null;
        if ($native !== null) $field = array_replace($field, $native);
        $field['tab_slug'] = $control['scope'] === 'content' ? 'general' : 'advanced';
        if (isset($control['nativeUi']['divi4']['group']) && !$this->uses_native_group($control))
            $field['toggle_slug'] = $group;
        if ($field['tab_slug'] === 'advanced' && $control['scope'] === 'style'
            && $field['toggle_slug'] === $group && $this->has_hover($group))
        {
            $field['sub_toggle'] = self::is_hover($control) ? 'hover' : 'normal';
            if ($field['sub_toggle'] === 'hover')
            {
                $label = $control['label'];
                $label['text'] = trim(preg_replace('/(?:^|\s)Hover(?=\s|$)/i', '', $label['text']));
                if ($label['text'] !== '') $field['label'] = $this->label($label);
            }
        }
        $provider = $control['nativeFormat']['divi4']['optionsProvider'] ?? null;
        if ($provider !== null)
            $field['options'] = $this->registry->field_options($this->widget, $control['id'],
                ['optionsProvider' => $provider], ['builder' => 'divi4']);

        return $field;
    }

    /**
     * Convert a canonical visibility rule to Divi 4 syntax.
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
            case 'eq': return ['key' => 'show_if', 'values' => [$id => $value]];
            case 'not_in':
            case 'neq': return ['key' => 'show_if_not', 'values' => [$id => $value]];
        }

        throw new LogicException('Unsupported Divi 4 condition operator: ' . $operator . '.');
    }

    /**
     * Index compiled Divi 4 fields by native ID.
     *
     * @param string $widget
     * @param array $selected
     * @return array
     */
    public function fields(string $widget, array $selected = []): array
    {
        // Preserve explicit native ordering when every field declares it.
        $fields = [];
        $sections = $this->compile($widget, false, $selected)['sections'];
        $entries = array_merge(...array_values($sections));
        $ordered = $entries && count(array_filter($entries, function (array $entry) use ($widget): bool
        {
            $control = $this->registry->control($widget, $entry['canonicalId']);
            return isset($control['nativeUi']['divi4']['order']);
        })) === count($entries);
        if ($ordered)
            foreach ($this->ui_ordered($widget, $entries) as $entry) $fields[$entry['nativeId']] = $entry['field'];
        else
            foreach ($sections as $group)
                foreach ($this->ui_ordered($widget, $group) as $entry) $fields[$entry['nativeId']] = $entry['field'];

        return $fields;
    }

    /**
     * Connect declared native design groups to their canonical inner targets.
     *
     * @param string $widget
     * @param array $advanced
     * @return array
     */
    public function native_groups(string $widget, array $advanced): array
    {
        // Attach canonical targets to the native design groups.
        $this->widget = $widget;
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            $native = $control['nativeEquivalents']['divi4'] ?? null;
            if ($native === null) continue;
            if ($native['group'] === 'control') continue;
            if ($native['group'] === 'disabled_on') continue;
            if (isset($native['control']))
            {
                $owner = $this->registry->control($widget, $native['control']);
                $mapped = $owner['nativeEquivalents']['divi4'] ?? null;
                $same_target = LSD_Controls_Style::selectors($this->registry->targets(), $owner['target'], 'divi4')
                    === LSD_Controls_Style::selectors($this->registry->targets(), $control['target'], 'divi4');
                $same_group = $mapped !== null && $mapped['group'] === $native['group']
                    && $mapped['element'] === $native['element'] && $mapped['state'] === $native['state'];
                $same_field = $mapped === null && $owner['type'] === $control['type']
                    && ($owner['css'] ?? null) === ($control['css'] ?? null);
                if (!$same_target || (!$same_group && !$same_field))
                    throw new LogicException('Divi 4 native compound alias does not match its owner: ' . $control['id'] . '.');
                continue;
            }
            $selectors = LSD_Controls_Style::selectors($this->registry->targets(), $control['target'], 'divi4');
            $selector = implode(', ', array_map(static function (string $item): string
            {
                return str_replace('{{WRAPPER}}', '%%order_class%%', $item);
            }, $selectors));
            $element = $native['element'];
            if ($native['group'] === 'borders')
            {
                if ($native['state'] === 'normal')
                {
                    $advanced['borders'][$element]['label_prefix'] = $this->label($control['label']);
                    $advanced['borders'][$element]['css']['main']['border_radii'] = $selector;
                    $advanced['borders'][$element]['css']['main']['border_styles'] = $selector;
                }
                else
                {
                    $advanced['borders'][$element]['css']['main']['border_radii_hover'] = $selector;
                    $advanced['borders'][$element]['css']['main']['border_styles_hover'] = $selector;
                }
            }
            elseif ($native['group'] === 'fonts')
            {
                $advanced['fonts'][$element] = ['label' => $this->label($control['label']), 'css' => ['main' => $selector]];
            }
            elseif ($native['group'] === 'box_shadow') $advanced['box_shadow']['css']['main'] = $selector;
            elseif ($native['group'] === 'text_shadow')
            {
                $advanced['text']['css']['text_shadow'] = $selector;
            }
            else throw new LogicException('Unsupported Divi 4 native group: ' . $native['group'] . '.');
        }
        return $advanced;
    }

    /**
     * Translate explicit native Title values into Divi 4 style arguments.
     *
     * @param string $widget
     * @param array $saved
     * @param array $selected
     * @param string $wrapper
     * @return array
     */
    public function style_rules(string $widget, array $saved, array $selected, string $wrapper): array
    {
        $compiled = $this->compile($widget, false, $selected ?: $this->generated_ids($widget));
        $values = $this->settings()->read($widget, 'divi4', $saved);
        $rules = [];
        foreach ($compiled['sections']['style'] as $entry)
        {
            $control = $this->registry->control($widget, $entry['canonicalId']);
            if ($entry['recipe'] === null
                || (isset($control['condition']) && !LSD_Controls_Conditions::matches($control['condition'], $values))) continue;
            $value = $values[$entry['canonicalId']];
            foreach (['desktop', 'tablet', 'phone'] as $device)
            {
                $item = $device === 'desktop' ? $value : ($value['devices'][$device] ?? null);
                $default = $device === 'desktop' && !empty($control['nativeFormat']['divi4']['applyDefault'])
                    && $item && $item['presence'] === 'unset';
                if (!$item || ($item['presence'] !== 'explicit' && !$default) || $item['value'] === '') continue;
                if ($control['type'] === 'switch' && $item['value'] === false) continue;
                $native_value = $item['value'];
                if ($control['type'] === 'spacing'
                    || ($control['type'] === 'dimension' && isset($control['valueShape'])
                        && ($control['nativeFormat']['divi4']['type'] ?? '') === 'custom_padding'))
                {
                    if (($control['nativeFormat']['divi4']['codec'] ?? '') === 'radius_uniform')
                        $native_value = array_fill_keys(['top', 'right', 'bottom', 'left'],
                            (string) $native_value . (is_numeric($native_value) ? 'px' : ''));
                    else
                    {
                        // Divi's custom_padding saves top|right|bottom|left with units.
                        $sides = explode('|', (string) $native_value);
                        $native_value = array_combine(['top', 'right', 'bottom', 'left'], array_pad(array_slice($sides, 0, 4), 4, ''));
                    }
                }
                if ($control['type'] === 'dimension' && isset($control['nativeFormat']['divi4']['valueUnit'])
                    && is_numeric($native_value)) $native_value .= $control['nativeFormat']['divi4']['valueUnit'];
                $recipe = $entry['recipe'];
                if (($item['origin'] ?? '') === 'legacy' && isset($entry['mapping']['legacyCss']))
                {
                    $legacy_control = $control;
                    $legacy_control['css'] = $entry['mapping']['legacyCss'];
                    unset($legacy_control['cssByBuilder']);
                    $recipe = LSD_Controls_Style_Recipe::for_control($legacy_control, $this->registry->targets(), 'divi4');
                }
                $css = LSD_Controls_Style_Recipe::render($recipe, $native_value, '.lsd-uwcs-divi4');
                preg_match_all('/([^{}]+)\{([^{}]+)\}/', $css, $matches, PREG_SET_ORDER);
                foreach ($matches as $match)
                {
                    $rule = [
                        'selector' => str_replace('.lsd-uwcs-divi4', $wrapper, trim($match[1])),
                        'declaration' => $match[2],
                    ];
                    if ($device !== 'desktop') $rule['device'] = $device;
                    $rules[] = $rule;
                }
            }
        }
        return $rules;
    }
}
