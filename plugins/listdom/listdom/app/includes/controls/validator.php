<?php

class LSD_Controls_Validator
{
    private const TYPES = [
        'text', 'textarea', 'richtext', 'number', 'switch', 'choice', 'color', 'dimension', 'spacing',
        'typography', 'background', 'border', 'shadow', 'icon', 'image', 'url', 'repeater',
        'heading', 'divider', 'html', 'native',
    ];

    /**
     * Validate a widget definition.
     *
     * @param array $widget Expanded widget definition.
     * @param array $targets Semantic selectors.
     * @return void
     */
    public static function widget(array $widget, array $targets): void
    {
        // Check widget identity and metadata.
        self::id($widget['id'] ?? null);
        if (!is_array($widget['label'] ?? null) || empty($widget['label']['text']) || !is_string($widget['label']['text'])) throw new InvalidArgumentException('Widget label is missing.');
        if (!isset($widget['metadata']) || !is_array($widget['metadata'])) throw new InvalidArgumentException('Widget metadata is missing.');
        $metadata = $widget['metadata'];
        if (isset($metadata['name']) && (!is_array($metadata['name']) || empty($metadata['name']['text']) || !is_string($metadata['name']['text']))) throw new InvalidArgumentException('Invalid widget name.');
        if (isset($metadata['description']) && (!is_array($metadata['description']) || empty($metadata['description']['text']) || !is_string($metadata['description']['text']))) throw new InvalidArgumentException('Invalid widget description.');
        if (empty($metadata['category']) || !is_string($metadata['category'])) throw new InvalidArgumentException('Widget category is missing.');
        if (isset($metadata['icon']) && !is_string($metadata['icon']) && !is_array($metadata['icon'])) throw new InvalidArgumentException('Invalid widget icon.');
        if (isset($metadata['contexts']) && (!is_array($metadata['contexts']) || count(array_filter($metadata['contexts'], 'is_string')) !== count($metadata['contexts']))) throw new InvalidArgumentException('Invalid widget contexts.');
        if (!isset($widget['controls']) || !is_array($widget['controls'])) throw new InvalidArgumentException('Widget controls are missing.');
        if (isset($widget['requires']) && !is_array($widget['requires'])) throw new InvalidArgumentException('Invalid widget requirements.');
        foreach ($widget['requires'] ?? [] as $feature)
        {
            if (!is_string($feature) || !preg_match('/^[a-z][a-z0-9:_.-]*$/', $feature)) throw new InvalidArgumentException('Invalid widget requirement.');
        }
        if (empty($widget['render']['contract'])) throw new InvalidArgumentException('Widget rendering contract is missing.');

        // Validate editor placement and controls.
        self::widget_ui($widget);
        self::widget_controls($widget, $targets);
    }

    /**
     * Validate native widget sections, groups, and tabs.
     *
     * @param array $widget Expanded widget definition.
     * @return void
     */
    private static function widget_ui(array $widget): void
    {
        if (isset($widget['ui']))
        {
            // Check builder sections, groups, and tabs.
            if (!is_array($widget['ui']) || array_diff(array_keys($widget['ui']), ['elementor', 'lsdtb', 'block']))
                throw new InvalidArgumentException('Invalid widget UI placement.');
            $elementor_ui = $widget['ui']['elementor'] ?? [];
            if (isset($elementor_ui['labelDomain']) && (!is_string($elementor_ui['labelDomain']) || $elementor_ui['labelDomain'] === ''))
                throw new InvalidArgumentException('Invalid Elementor UI text domain.');
            if (isset($elementor_ui['escapeHtml']) && !is_bool($elementor_ui['escapeHtml']))
                throw new InvalidArgumentException('Invalid Elementor UI label escaping.');
            foreach (['elementor', 'lsdtb'] as $builder)
            {
                foreach ($widget['ui'][$builder]['sections'] ?? [] as $scope => $section)
                {
                    if (!in_array($scope, ['content', 'style', 'advanced'], true) || !is_array($section)
                        || empty($section['id']) || !is_array($section['label'] ?? null)
                        || !is_string($section['label']['text'] ?? null)
                        || array_diff(array_keys($section), ['id', 'label', 'tabs']))
                        throw new InvalidArgumentException('Invalid native section placement.');
                    if (isset($section['tabs']))
                    {
                        $tabs = $section['tabs'];
                        if ($builder !== 'lsdtb' || $scope !== 'style' || !is_array($tabs)
                            || array_diff(array_keys($tabs), ['id', 'normal', 'hover'])
                            || empty($tabs['id']) || empty($tabs['normal']) || empty($tabs['hover']))
                            throw new InvalidArgumentException('Invalid native style tabs.');
                    }
                }
                foreach ($widget['ui'][$builder]['groups'] ?? [] as $group => $section)
                {
                    if (!is_string($group) || $group === '' || !is_array($section)
                        || array_diff(array_keys($section), ['id', 'label', 'scope', 'condition', 'nativeCondition', 'conditionProvider', 'taxonomyLabel', 'tabs'])
                        || empty($section['id']) || !is_string($section['id'])
                        || !is_string($section['label']['text'] ?? null)
                        || (isset($section['taxonomyLabel']) && ($builder !== 'elementor'
                            || !is_string($section['taxonomyLabel'])
                            || !preg_match('/^listdom-[a-z-]+$/', $section['taxonomyLabel'])))
                        || !in_array($section['scope'] ?? '', ['content', 'style', 'advanced'], true)
                        || (isset($section['condition']) && ($builder !== 'lsdtb' || !is_array($section['condition'])))
                        || (isset($section['nativeCondition']) && (!is_array($section['nativeCondition']) || !$section['nativeCondition']))
                        || (isset($section['conditionProvider']) && ($builder !== 'lsdtb'
                            || !is_string($section['conditionProvider']['control'] ?? null)
                            || !is_array($section['conditionProvider']['positions'] ?? null)
                            || !$section['conditionProvider']['positions'])))
                        throw new InvalidArgumentException('Invalid native UI group.');
                    if (!isset($section['tabs'])) continue;
                    if (!in_array($builder, ['elementor', 'lsdtb'], true) || !is_array($section['tabs'])
                        || array_diff(array_keys($section['tabs']), ['id', 'items'])
                        || empty($section['tabs']['id']) || !is_array($section['tabs']['items'] ?? null))
                        throw new InvalidArgumentException('Invalid native UI tabs.');
                    foreach ($section['tabs']['items'] as $tab => $item)
                        if (!is_string($tab) || $tab === '' || !is_array($item)
                            || array_diff(array_keys($item), ['id', 'label', 'condition', 'nativeCondition'])
                            || empty($item['id']) || !is_string($item['label']['text'] ?? null)
                            || (isset($item['condition']) && !is_array($item['condition']))
                            || (isset($item['nativeCondition']) && (!is_array($item['nativeCondition']) || !$item['nativeCondition'])))
                            throw new InvalidArgumentException('Invalid native UI tab.');
                }
            }

            // Check Block Editor panel labels.
            foreach ($widget['ui']['block']['panels'] ?? [] as $scope => $label)
                if (!in_array($scope, ['content', 'style', 'advanced'], true)
                    || !is_array($label) || !is_string($label['text'] ?? null))
                    throw new InvalidArgumentException('Invalid Inspector panel label.');
        }
    }

    /**
     * Validate control IDs, native UI dependencies, and control definitions.
     *
     * @param array $widget Expanded widget definition.
     * @param array $targets Semantic selectors.
     * @return void
     */
    private static function widget_controls(array $widget, array $targets): void
    {
        // Collect unique IDs before checking dependencies.
        $ids = [];
        foreach ($widget['controls'] as $control)
        {
            if (!is_array($control)) throw new InvalidArgumentException('Invalid control definition.');
            try
            {
                self::id($control['id'] ?? null);
            }
            catch (InvalidArgumentException $error)
            {
                throw new InvalidArgumentException('Invalid control ID in ' . $widget['id'] . '.', 0, $error);
            }
            if (in_array($control['id'], $ids, true)) throw new InvalidArgumentException('Duplicate control ID: ' . $control['id']);
            $ids[] = $control['id'];
        }

        // Validate native group and tab conditions.
        foreach (['elementor', 'lsdtb'] as $builder)
        {
            foreach ($widget['ui'][$builder]['groups'] ?? [] as $section)
            {
                if (isset($section['condition'])) LSD_Controls_Conditions::validate($section['condition'], $ids);
                if (isset($section['nativeCondition'])) self::native_ui_condition($section['nativeCondition'], $ids);
                if (isset($section['conditionProvider']))
                {
                    $provider = $section['conditionProvider'];
                    if (!in_array($provider['control'], $ids, true)
                        || count($provider['positions']) !== count(array_unique($provider['positions']))
                        || array_diff($provider['positions'], $ids))
                        throw new InvalidArgumentException('Invalid native UI condition provider.');
                }
                foreach ($section['tabs']['items'] ?? [] as $tab)
                {
                    if (isset($tab['condition'])) LSD_Controls_Conditions::validate($tab['condition'], $ids);
                    if (isset($tab['nativeCondition'])) self::native_ui_condition($tab['nativeCondition'], $ids);
                }
            }
        }

        // Validate each control and the dependency graph.
        foreach ($widget['controls'] as $control)
        {
            try
            {
                self::control($control, $ids, $targets);
            }
            catch (InvalidArgumentException $error)
            {
                throw new InvalidArgumentException($widget['id'] . '/' . $control['id'] . ': ' . $error->getMessage(), 0, $error);
            }
        }

        try
        {
            LSD_Controls_Conditions::assert_acyclic($widget['controls']);
        }
        catch (InvalidArgumentException $error)
        {
            throw new InvalidArgumentException($widget['id'] . ': ' . $error->getMessage(), 0, $error);
        }
    }

    /**
     * Require native UI conditions to reference existing canonical saved IDs.
     *
     * @param array $condition
     * @param array $ids
     * @return void
     */
    private static function native_ui_condition(array $condition, array $ids): void
    {
        foreach ($condition as $id => $value)
        {
            if ($id === 'relation')
            {
                if (!in_array($value, ['AND', 'OR'], true)) throw new InvalidArgumentException('Invalid native UI condition relation.');
                continue;
            }
            $control_id = substr($id, -1) === '!' ? substr($id, 0, -1) : $id;
            if (!in_array($control_id, $ids, true) || (!is_scalar($value) && !is_array($value))
                || (is_array($value) && (!$value || count(array_filter($value, 'is_scalar')) !== count($value))))
                throw new InvalidArgumentException('Invalid native UI condition dependency.');
        }
    }

    /**
     * Validate a control's canonical behavior and style recipe.
     *
     * @param array $control
     * @param array $ids
     * @param array $targets
     * @return void
     */
    public static function control(array $control, array $ids, array $targets): void
    {
        // Check the canonical control shape and its native editor metadata.
        if (!in_array($control['scope'] ?? '', ['content', 'style', 'advanced'], true)) throw new InvalidArgumentException('Invalid control scope.');
        if (!in_array($control['type'] ?? '', self::TYPES, true)) throw new InvalidArgumentException('Unsupported control type.');
        if (!is_array($control['label'] ?? null) || empty($control['label']['text']) || !is_string($control['label']['text'])) throw new InvalidArgumentException('Control label is missing.');
        if (isset($control['description']) && (!is_array($control['description']) || empty($control['description']['text']) || !is_string($control['description']['text']))) throw new InvalidArgumentException('Invalid control description.');
        if (isset($control['placeholder']) && !is_string($control['placeholder'])) throw new InvalidArgumentException('Invalid control placeholder.');
        if (isset($control['group']) && (!is_string($control['group']) || $control['group'] === '')) throw new InvalidArgumentException('Invalid control group.');
        self::native_equivalents($control);
        self::native_ui($control);
        self::native_format($control);

        // Check numeric limits and nested value schemas.
        if (isset($control['order']) && (!is_int($control['order']) || $control['order'] < 0)) throw new InvalidArgumentException('Invalid control order.');
        foreach (['min', 'max', 'step'] as $limit)
        {
            if (isset($control[$limit]) && !is_numeric($control[$limit])) throw new InvalidArgumentException('Invalid numeric control limit.');
        }
        if (isset($control['min'], $control['max']) && $control['min'] > $control['max']) throw new InvalidArgumentException('Control minimum exceeds maximum.');
        if (isset($control['step']) && $control['step'] <= 0) throw new InvalidArgumentException('Control step must be positive.');
        if (isset($control['units']) && (!is_array($control['units']) || !$control['units'] || count(array_filter($control['units'], 'is_string')) !== count($control['units']))) throw new InvalidArgumentException('Invalid control units.');
        if (isset($control['valueShape']))
        {
            if (!is_array($control['valueShape']) || !$control['valueShape']) throw new InvalidArgumentException('Invalid structured value shape.');
            self::subfields($control['valueShape'], $targets);
        }
        if (isset($control['fields']))
        {
            if ($control['type'] !== 'repeater' || !is_array($control['fields']) || !$control['fields']) throw new InvalidArgumentException('Fields require a nonempty repeater schema.');
            self::subfields($control['fields'], $targets);
        }
        if ($control['type'] === 'repeater' && isset($control['default']))
        {
            if (!is_array($control['default'])) throw new InvalidArgumentException('Repeater default must be an array of rows.');
            foreach ($control['default'] as $row) if (!is_array($row)) throw new InvalidArgumentException('Repeater default row must be an object.');
        }

        // Check defaults, feature requirements, and available choices.
        if (!in_array($control['defaultPolicy'] ?? 'literal', ['literal', 'builder', 'inherited'], true)) throw new InvalidArgumentException('Invalid default policy.');
        if (($control['defaultPolicy'] ?? 'literal') === 'literal' && !array_key_exists('default', $control)) throw new InvalidArgumentException('Literal default is missing.');
        if (isset($control['requires']))
        {
            if (!is_array($control['requires'])) throw new InvalidArgumentException('Invalid control requirements.');
            foreach ($control['requires'] as $feature)
            {
                if (!is_string($feature) || !preg_match('/^[a-z][a-z0-9:_.-]*$/', $feature)) throw new InvalidArgumentException('Invalid control requirement.');
            }
        }
        if (isset($control['builderRequires']))
        {
            if (!is_array($control['builderRequires']) || array_diff(array_keys($control['builderRequires']), LSD_Controls_Registry::builders()))
                throw new InvalidArgumentException('Invalid builder control requirements.');
            foreach ($control['builderRequires'] as $requirements)
            {
                if (!is_array($requirements) || !$requirements) throw new InvalidArgumentException('Invalid builder control requirements.');
                foreach ($requirements as $feature)
                    if (!is_string($feature) || !preg_match('/^[a-z][a-z0-9:_.-]*$/', $feature))
                        throw new InvalidArgumentException('Invalid builder control requirement.');
            }
        }
        if (isset($control['multiple']) && ($control['type'] !== 'choice' || !is_bool($control['multiple']))) throw new InvalidArgumentException('Multiple selection requires a choice control.');
        if ($control['type'] === 'choice' && isset($control['options']) === isset($control['optionsProvider'])) throw new InvalidArgumentException('Choice requires exactly one static options list or options provider.');
        if ($control['type'] !== 'choice' && (isset($control['options']) || isset($control['optionsProvider']))) throw new InvalidArgumentException('Options require a choice control.');
        if (isset($control['options']))
        {
            if (!is_array($control['options']) || !$control['options']) throw new InvalidArgumentException('Invalid control options.');
            foreach ($control['options'] as $key => $label)
            {
                if ((!is_string($key) && !is_int($key)) || (!is_string($label) && (!is_array($label) || empty($label['text']) || !is_string($label['text']))))
                    throw new InvalidArgumentException('Invalid control option.');
            }
            if (($control['defaultPolicy'] ?? 'literal') === 'literal' && $control['type'] === 'choice' && (!is_scalar($control['default']) || !array_key_exists((string) $control['default'], $control['options'])))
                throw new InvalidArgumentException('Choice default is not an option.');
        }
        if (isset($control['optionsProvider'])) self::id($control['optionsProvider']);

        // Validate dependencies and CSS after the control schema is known.
        if (isset($control['condition'])) LSD_Controls_Conditions::validate($control['condition'], $ids);
        self::style($control, $targets);
    }

    /**
     * Check verified native ownership declarations.
     *
     * @param array $control Canonical control definition.
     * @return void
     */
    private static function native_equivalents(array $control): void
    {
        if (isset($control['nativeEquivalents']))
        {
            if (!is_array($control['nativeEquivalents'])) throw new InvalidArgumentException('Invalid native equivalence map.');
            foreach ($control['nativeEquivalents'] as $builder => $native)
            {
                if (!in_array($builder, ['elementor', 'bricks', 'divi4', 'divi5', 'lsdtb', 'block'], true)
                    || !is_array($native) || empty($native['group']) || empty($native['element'])
                    || !in_array($native['state'] ?? '', ['normal', 'hover'], true)
                    || (isset($native['device']) && !in_array($native['device'], ['desktop', 'tablet', 'phone'], true))
                    || (isset($native['preserveCss']) && ($native['preserveCss'] !== true
                        || $control['scope'] !== 'style' || !isset($control['css'], $control['target']))))
                    throw new InvalidArgumentException('Invalid native equivalence.');
            }
        }
    }

    /**
     * Check builder-specific control placement and presentation.
     *
     * @param array $control Canonical control definition.
     * @return void
     */
    private static function native_ui(array $control): void
    {
        if (isset($control['nativeUi']))
        {
            // Check each builder's placement and presentation.
            if (!is_array($control['nativeUi'])) throw new InvalidArgumentException('Invalid native control UI.');
            foreach ($control['nativeUi'] as $builder => $ui)
            {
                if (!in_array($builder, ['elementor', 'bricks', 'divi4', 'divi5', 'lsdtb', 'block'], true)
                    || !is_array($ui) || array_diff(array_keys($ui), ['type', 'icons', 'rawHtml', 'order', 'group', 'section', 'tab', 'also', 'presentation', 'crossScope', 'afterTabs'])
                    || (isset($ui['order']) && (!is_int($ui['order']) || $ui['order'] < 0))
                    || (isset($ui['group']) && (!in_array($builder, ['divi4', 'divi5'], true)
                        || !is_string($ui['group']) || $ui['group'] === ''))
                    || (isset($ui['section']) && (!in_array($builder, ['elementor', 'lsdtb'], true)
                        || !is_string($ui['section']) || $ui['section'] === ''))
                    || (isset($ui['tab']) && (!in_array($builder, ['elementor', 'lsdtb'], true) || !is_string($ui['tab']) || $ui['tab'] === ''))
                    || (isset($ui['presentation']) && ($builder !== 'elementor' || $ui['presentation'] !== true
                        || !in_array($control['type'], ['heading', 'divider'], true)))
                    || (isset($ui['crossScope']) && ($builder !== 'lsdtb' || $ui['crossScope'] !== true))
                    || (isset($ui['afterTabs']) && ($builder !== 'elementor' || $ui['afterTabs'] !== true))
                    || (isset($ui['also']) && ($builder !== 'lsdtb' || !is_array($ui['also']))))
                    throw new InvalidArgumentException('Invalid native control UI placement.');
                foreach ($ui['also'] ?? [] as $location)
                    if (!is_array($location) || array_diff(array_keys($location), ['section', 'tab', 'order', 'crossScope'])
                        || empty($location['section']) || !is_string($location['section'])
                        || (isset($location['tab']) && (!is_string($location['tab']) || $location['tab'] === ''))
                        || (isset($location['order']) && (!is_int($location['order']) || $location['order'] < 0))
                        || (isset($location['crossScope']) && $location['crossScope'] !== true))
                        throw new InvalidArgumentException('Invalid additional native UI placement.');
                $choice = ($ui['type'] ?? '') === 'choose' && $control['type'] === 'choice'
                    && is_array($ui['icons'] ?? null) && !array_diff(array_keys($control['options'] ?? []), array_keys($ui['icons']));
                $html = $control['type'] === 'html' && isset($ui['rawHtml']) && is_string($ui['rawHtml'])
                    && substr_count($ui['rawHtml'], '%s') === 1;
                if ((isset($ui['type']) || isset($ui['icons']) || isset($ui['rawHtml'])) && ($builder !== 'elementor' || (!$choice && !$html)))
                    throw new InvalidArgumentException('Invalid native choice UI.');
            }
        }
    }

    /**
     * Check builder-specific saved and field formats.
     *
     * @param array $control Canonical control definition.
     * @return void
     */
    private static function native_format(array $control): void
    {
        // Validate Elementor's saved format and native field metadata.
        if (isset($control['nativeFormat']['elementor']))
        {
            $format = $control['nativeFormat']['elementor'];
            if (!is_array($format)) throw new InvalidArgumentException('Invalid Elementor value format.');
            if (isset($format['defaultFromOptions']) && ($format['defaultFromOptions'] !== true || $control['type'] !== 'choice' || empty($control['multiple'])))
                throw new InvalidArgumentException('Invalid Elementor dynamic option default.');
            if (isset($format['omitDefault']) && $format['omitDefault'] !== true)
                throw new InvalidArgumentException('Invalid Elementor inherited default marker.');
            if (isset($format['fieldProvider']) && ($control['type'] !== 'repeater' || !is_string($format['fieldProvider'])
                || !preg_match('/^[a-z][a-z0-9_.-]*$/', $format['fieldProvider']) || empty($format['policyFields'])))
                throw new InvalidArgumentException('Invalid Elementor native repeater provider.');
            if (isset($format['cssProperty'])) LSD_Controls_Style::property($format['cssProperty']);
            if (isset($format['units']) && (!is_array($format['units']) || array_diff($format['units'], ['px', 'em', 'rem', '%', 'vh', 'vw'])))
                throw new InvalidArgumentException('Invalid Elementor dimension units.');
            if (isset($format['selectorProperties']))
            {
                if (!is_array($format['selectorProperties']) || !$format['selectorProperties']) throw new InvalidArgumentException('Invalid Elementor selector property mapping.');
                foreach ($format['selectorProperties'] as $property) LSD_Controls_Style::property($property);
            }
            if (isset($format['selectorsDictionary']) && (!is_array($format['selectorsDictionary']) || array_diff(array_keys($format['selectorsDictionary']), array_keys($control['options'] ?? []))))
                throw new InvalidArgumentException('Invalid Elementor selector dictionary.');
            if (isset($format['field']))
            {
                $allowed = ['selectors', 'selector', 'fields_options', 'size_units', 'range', 'selectors_dictionary', 'condition', 'default', 'return_value', 'placeholder', 'dynamic', 'show_external', 'tablet_default', 'mobile_default', 'prefix_class', 'label_block', 'toggle', 'include', 'exclude', 'fields', 'title_field', 'prevent_empty', 'input_type', 'options'];
                if (!is_array($format['field']) || array_diff(array_keys($format['field']), $allowed))
                    throw new InvalidArgumentException('Invalid Elementor native field format.');
                if (isset($format['field']['options']) && ($control['type'] !== 'choice'
                    || !is_array($format['field']['options'])
                    || array_diff(array_keys($format['field']['options']), array_keys($control['options'] ?? []))
                    || array_diff(array_keys($control['options'] ?? []), array_keys($format['field']['options']))))
                    throw new InvalidArgumentException('Invalid Elementor native options override.');
            }
        }

        // Validate Block Editor compound field ownership.
        if (isset($control['nativeFormat']['block']['attributeType'])
            && ($control['nativeFormat']['block']['attributeType'] !== 'integer'
                || !in_array($control['type'], ['choice', 'number'], true)))
            throw new InvalidArgumentException('Invalid Block Editor attribute type override.');
        $native_fields = $control['nativeFormat']['block']['nativeFields'] ?? null;
        if ($native_fields !== null)
        {
            if (!is_array($native_fields) || !$native_fields || empty($control['valueShape']))
                throw new InvalidArgumentException('Invalid Block Editor native compound field ownership.');
            $field_ids = array_column($control['valueShape'], 'id');
            foreach ($native_fields as $field => $owner)
            {
                if (!in_array($field, $field_ids, true) || !in_array($owner, ['fontSize', 'lineHeight'], true))
                    throw new InvalidArgumentException('Unknown Block Editor native compound field owner.');
            }
        }

        // Validate Bricks and Divi 4 field formats.
        foreach (['bricks' => ['required', 'tab', 'type', 'default', 'fields', 'titleProperty', 'css'], 'divi4' => ['show_if', 'type', 'default', 'default_on_front', 'tab_slug', 'option_category', 'range_settings', 'mobile_options', 'options', 'description']] as $builder => $allowed)
        {
            $native = $control['nativeFormat'][$builder]['field'] ?? null;
            if ($native !== null && (!is_array($native) || array_diff(array_keys($native), $allowed)))
                throw new InvalidArgumentException('Invalid ' . $builder . ' native field format.');
            if ($builder === 'bricks' && isset($native['css']))
            {
                if (!is_array($native['css'])) throw new InvalidArgumentException('Invalid Bricks CSS rules.');
                foreach ($native['css'] as $rule)
                {
                    if (!is_array($rule) || !is_string($rule['selector'] ?? null) || !is_string($rule['property'] ?? null))
                        throw new InvalidArgumentException('Invalid Bricks CSS rule.');
                    LSD_Controls_Style::property($rule['property']);
                }
            }
        }

        // Check builder choice restrictions.
        foreach ($control['nativeFormat'] ?? [] as $builder => $format)
        {
            if (!isset($format['allowedOptions'])) continue;
            if (!is_array($format['allowedOptions']) || !$format['allowedOptions'] || array_diff($format['allowedOptions'], array_keys($control['options'] ?? [])))
                throw new InvalidArgumentException('Invalid builder choice options: ' . $builder . '.');
        }
    }

    /**
     * Check semantic targets, responsive states, and CSS recipes.
     *
     * @param array $control Canonical control definition.
     * @param array $targets Semantic selectors.
     * @return void
     */
    private static function style(array $control, array $targets): void
    {
        if (isset($control['cssByBuilder']))
        {
            if (!is_array($control['cssByBuilder']) || !$control['cssByBuilder']
                || array_diff(array_keys($control['cssByBuilder']), LSD_Controls_Registry::builders()))
                throw new InvalidArgumentException('Invalid builder CSS overrides.');
            foreach ($control['cssByBuilder'] as $css)
            {
                $variant = $control;
                $variant['css'] = $css;
                unset($variant['cssByBuilder']);
                self::style($variant, $targets);
            }
        }
        if (isset($control['target']) && (!is_string($control['target']) || $control['scope'] !== 'style' || !array_key_exists($control['target'], $targets))) throw new InvalidArgumentException('Missing or invalid semantic style target.');
        $block_background = $control['nativeEquivalents']['block'] ?? null;
        if (($block_background['group'] ?? '') === 'background' && ($block_background['element'] ?? '') === 'wrapper')
        {
            if ($control['scope'] !== 'style' || $control['type'] !== 'color'
                || ($control['css']['property'] ?? '') !== 'background-color'
                || isset($control['responsive']) || isset($control['states'])
                || ($targets[$control['target'] ?? '']['block'] ?? null) !== ['{{WRAPPER}}'])
                throw new InvalidArgumentException('Block background equivalence requires a wrapper background color.');
        }
        if (isset($control['responsive']))
        {
            if (!is_array($control['responsive']) || !$control['responsive'] || count(array_filter($control['responsive'], 'is_string')) !== count($control['responsive']) || array_diff($control['responsive'], ['desktop', 'tablet', 'phone']) || count(array_unique($control['responsive'])) !== count($control['responsive'])) throw new InvalidArgumentException('Invalid responsive devices.');
        }
        if (isset($control['states']))
        {
            if (!is_array($control['states']) || !$control['states'] || count(array_filter($control['states'], 'is_string')) !== count($control['states']) || array_diff($control['states'], ['normal', 'hover', 'focus', 'active', 'disabled', 'invalid', 'success', 'error']) || count(array_unique($control['states'])) !== count($control['states'])) throw new InvalidArgumentException('Invalid interaction states.');
        }
        if (isset($control['css']))
        {
            if (empty($control['target']) || !is_array($control['css'])) throw new InvalidArgumentException('CSS declaration requires a target.');
            $variants = $control['css']['variants'] ?? null;
            if ($variants !== null && ($control['type'] !== 'choice' || !is_array($variants) || !$variants
                || isset($control['css']['property']) || isset($control['css']['declarations'])
                || array_diff(array_keys($variants), array_keys($control['options'] ?? []))))
                throw new InvalidArgumentException('Invalid CSS choice variants.');
            if ($variants === null && isset($control['css']['property']) === isset($control['css']['declarations']))
                throw new InvalidArgumentException('CSS requires one property or a complete declaration list.');

            // A style control needs one complete declaration set.
            $groups = $variants ?? [isset($control['css']['property'])
                ? [['property' => $control['css']['property'], 'value' => $control['css']['value'] ?? '{{VALUE}}']]
                : $control['css']['declarations']];

            $uses_value = false;
            foreach ($groups as $declarations)
            {
                if (!is_array($declarations) || !$declarations) throw new InvalidArgumentException('CSS declaration list is empty.');
                foreach ($declarations as $declaration)
                {
                    if (!is_array($declaration) || !is_string($declaration['property'] ?? null) || !is_string($declaration['value'] ?? null))
                        throw new InvalidArgumentException('Invalid CSS declaration.');
                    if (preg_match('/\{\{VALUE(?:\.[a-z][a-zA-Z0-9_-]*)*\}\}/', $declaration['value'])) $uses_value = true;
                    LSD_Controls_Style::property($declaration['property']);
                    $sample = preg_replace('/\{\{VALUE(?:\.[a-z][a-zA-Z0-9_-]*)*\}\}/', 'value', $declaration['value']);
                    if (strpos($sample, '{{') !== false) throw new InvalidArgumentException('Unknown CSS recipe placeholder.');
                    LSD_Controls_Style::validate($declaration['property'], $sample);
                }
            }
            if (!$uses_value && $control['type'] !== 'switch' && $variants === null)
                throw new InvalidArgumentException('CSS recipe must use its control value.');
        }
    }

    /**
     * Validate nested editors against their own sibling dependencies.
     *
     * @param array $fields
     * @param array $targets
     * @return void
     */
    private static function subfields(array $fields, array $targets): void
    {
        $ids = [];
        foreach ($fields as $field)
        {
            if (!is_array($field)) throw new InvalidArgumentException('Invalid nested field.');
            self::id($field['id'] ?? null);
            if (in_array($field['id'], $ids, true)) throw new InvalidArgumentException('Duplicate nested field: ' . $field['id'] . '.');
            $ids[] = $field['id'];
        }
        foreach ($fields as $field)
        {
            $definition = array_merge([
                'scope' => 'content', 'defaultPolicy' => array_key_exists('default', $field) ? 'literal' : 'inherited',
            ], $field);
            self::control($definition, $ids, $targets);
        }
        LSD_Controls_Conditions::assert_acyclic($fields);
    }

    /**
     * Validate a canonical identifier.
     *
     * @param mixed $id Identifier.
     * @return void
     */
    private static function id($id): void
    {
        if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_.-]*$/', $id)) throw new InvalidArgumentException('Invalid schema identifier.');
    }
}
