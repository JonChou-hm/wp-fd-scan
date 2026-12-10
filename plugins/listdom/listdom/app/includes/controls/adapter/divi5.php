<?php

class LSD_Controls_Adapter_Divi5 extends LSD_Controls_Adapter
{
    /**
     * Native design groups retained by controls consolidated under a historical ID.
     *
     * @param string $widget
     * @param array $control
     * @return ?array
     */
    public static function native_equivalent(string $widget, array $control): ?array
    {
        // Map shared visibility controls.
        $devices = [
            'hide_on_desktop' => 'desktop',
            'hide_on_tablet' => 'tablet',
            'hide_on_mobile' => 'phone',
        ];
        if (isset($devices[$control['id']]))
        {
            return ['group' => 'disabledOn', 'element' => 'module', 'state' => 'normal', 'device' => $devices[$control['id']]];
        }
        // Keep historical module fields in their native groups.
        if ($widget === 'price' && in_array($control['id'], ['price_link_target', 'price_link_nofollow'], true))
            return ['group' => 'control', 'element' => 'module', 'state' => 'normal', 'control' => 'price_link'];
        if ($widget === 'gallery' && $control['id'] === 'object_fit')
            return ['group' => 'control', 'element' => 'module', 'state' => 'normal', 'control' => 'image_object_fit'];
        if ($widget === 'availability' && $control['id'] === 'one_day_icon_gap')
            return ['group' => 'control', 'element' => 'module', 'state' => 'normal', 'control' => 'one_day_gap'];
        // Map tag styles to their native design groups.
        $tag_groups = [
            'box_background_color' => ['background', 'wrapper'],
            'box_border' => ['border', 'wrapper'],
            'box_padding' => ['spacing', 'wrapper'],
            'item_background_color' => ['background', 'item'],
            'item_border' => ['border', 'item'],
            'item_color' => ['font', 'item'],
            'items_padding' => ['spacing', 'item'],
        ];
        if ($widget === 'tags')
        {
            $group = $tag_groups[$control['id']] ?? null;
            if ($group !== null)
            {
                return ['group' => $group[0], 'element' => $group[1], 'state' => 'normal', 'component' => 'divi/' . $group[0]];
            }
            $radii = ['box_border_radius' => ['wrapper', 'box_border'], 'item_border_radius' => ['item', 'item_border']];
            $radius = $radii[$control['id']] ?? null;
            if ($radius !== null)
            {
                return ['group' => 'border', 'element' => $radius[0], 'state' => 'normal', 'control' => $radius[1]];
            }
        }

        // Resolve the remaining widget-specific style owners.
        $owners = [
            'backbutton' => ['button_typography' => ['font', 'button']],
            'remark' => [
                'remark_border' => ['border', 'remark'],
                'remark_padding' => ['spacing', 'remark'],
            ],
        ];
        $owner = $owners[$widget][$control['id']] ?? null;

        return $owner === null ? null : ['group' => $owner[0], 'element' => $owner[1], 'state' => 'normal'];
    }

    /**
     * Identify the Divi 5 saved-setting format.
     *
     * @return string
     */
    public function builder(): string
    {
        return 'divi5';
    }

    /**
     * Choose the matching Divi 5 field component.
     *
     * @param array $control
     * @return string
     */
    protected function native_type(array $control): string
    {
        switch ($control['type'])
        {
            case 'text': return 'divi/text';
            case 'textarea': return 'divi/textarea';
            case 'dimension':
                if (isset($control['valueShape']))
                {
                    $property = $control['css']['property'] ?? '';
                    if ($property === 'padding') return 'divi/spacing';
                    if ($property === 'border-radius') return 'divi/border';
                }
                return 'divi/range';
            case 'number': return 'divi/range';
            case 'switch': return 'divi/toggle';
            case 'choice': return !empty($control['multiple']) ? 'divi/checkboxes' : 'divi/select';
            case 'color': return 'divi/color-picker';
            case 'spacing':
                // Native border fields save independent widths and radii under
                // styles/radius; the spacing field saves only margin/padding.
                $declarations = $control['css']['declarations'] ?? [];
                if ($declarations && count(array_filter($declarations, static function (array $declaration): bool
                {
                    return strpos($declaration['property'] ?? '', 'border-') !== 0;
                })) === 0) return 'divi/border';
                return 'divi/spacing';
            case 'typography': return 'divi/font';
            case 'background': return 'divi/background';
            case 'border': return 'divi/border';
            case 'shadow': return ($control['css']['property'] ?? '') === 'text-shadow' ? 'divi/text' : 'divi/box-shadow';
            case 'icon': return 'divi/icon-picker';
            case 'repeater':
                if (($control['nativeFormat']['divi5']['type'] ?? '') === 'divi/checkboxes') return 'divi/checkboxes';
                if (($control['nativeFormat']['divi5']['codec'] ?? '') === 'json_rows') return 'divi/textarea';
                break;
            case 'image': return 'divi/image';
            case 'url': return 'divi/link';
        }
        throw new LogicException('No verified Divi 5 field component for ' . $control['type'] . '.');
    }

    /**
     * Assemble a Divi 5 manifest field for the canonical control.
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
        // Build the manifest field.
        $panel = $control['nativeUi']['divi5']['group'] ?? 'lsdUwcs' . ucfirst($control['scope']);
        $item = [
            'groupSlug' => $panel,
            'attrName' => 'module.advanced.' . $id,
            'canonicalControl' => $control['id'],
            'label' => $this->label($control['label']),
            'render' => true,
            'component' => in_array($type, ['divi/font', 'divi/border', 'divi/spacing', 'divi/background', 'divi/box-shadow'], true)
                ? ['type' => 'group', 'name' => $type, 'props' => ['attrName' => 'module.advanced.' . $id, 'grouped' => false]]
                : ['type' => 'field', 'name' => $type],
        ];

        // Add optional field metadata.
        if (isset($control['description'])) $item['description'] = $this->description($control);
        if ($options !== null)
        {
            $choices = new stdClass();
            foreach ($options as $value => $label) $choices->{(string) $value} = ['label' => $label];
            $item['component']['props'] = ['options' => $choices];
        }
        if (isset($control['optionsProvider'])) $item['optionsProvider'] = $control['optionsProvider'];

        if ($condition !== null) $item['visibleWhen'] = $condition;

        return ['groupType' => 'group-item', 'item' => $item];
    }

    /**
     * Convert a canonical visibility rule to Divi 5 syntax.
     *
     * @param array $condition
     * @param array $ids
     * @return array
     */
    protected function native_condition(array $condition, array $ids): array
    {
        if (isset($condition['control']))
        {
            [$id, $operator, $value] = $this->simple_condition($condition, $ids);
            return ['control' => $id, 'operator' => $operator, 'value' => $value];
        }
        if (isset($condition['not'])) $condition['not'] = $this->native_condition($condition['not'], $ids);
        foreach (['all', 'any'] as $group)
        {
            if (!isset($condition[$group])) continue;
            foreach ($condition[$group] as $index => $rule) $condition[$group][$index] = $this->native_condition($rule, $ids);
        }
        return $condition;
    }
}
