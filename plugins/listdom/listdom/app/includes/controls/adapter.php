<?php

/** Build native control descriptions from one canonical widget definition. */
abstract class LSD_Controls_Adapter implements LSD_Controls_Registration
{
    /**
     * Apply historical editor field exceptions without duplicating a canonical control.
     *
     * @param array $control
     * @param array $mapping
     * @return array
     */
    public static function native_control(array $control, array $mapping): array
    {
        return LSD_Controls_Mapping::native_control($control, $mapping);
    }

    /**
     * Infer a logical native section for generated controls without historical placement metadata.
     *
     * @param string $widget
     * @param array $control
     * @param array $groups
     * @return ?string
     */
    public static function ui_group(string $widget, array $control, array $groups): ?string
    {
        // Match the control or target prefix to a group in the same scope.
        $scope = $control['scope'] ?? '';
        $matches_scope = static function (string $candidate) use ($groups, $scope): bool
        {
            return isset($groups[$candidate]) && ($groups[$candidate]['scope'] ?? null) === $scope;
        };
        $id = $control['id'] ?? '';
        $target = $control['target'] ?? '';
        $target = is_string($target) ? substr(strrchr('.' . $target, '.'), 1) : '';
        $aliases = [
            'category' => 'categories', 'currency' => 'price', 'cmp' => 'share', 'fav' => 'share',
            'form' => 'form_style', 'panel' => 'box', 'submit' => 'form_style',
            'trigger' => 'form_style', 'owner' => 'identity',
        ];
        foreach ([$id, $target] as $value)
        {
            $prefix = strtok($value, '_');
            if ($prefix !== false)
            {
                $candidate = $aliases[$prefix] ?? $prefix;
                if ($matches_scope($candidate)) return $candidate;
            }
        }

        // Use the widget group or the only remaining group in this scope.
        if ($widget === 'owner' && $id === 'border_radius' && $matches_scope('box')) return 'box';
        if ($matches_scope($widget)) return $widget;

        $matching = array_keys(array_filter($groups, static function (array $group) use ($scope): bool
        {
            return ($group['scope'] ?? '') === $scope;
        }));
        return count($matching) === 1 ? $matching[0] : null;
    }

    /** Find the existing component section used by native Style editors. */
    public static function component_group(string $widget, array $control, array $definition): array
    {
        $fallback = null;
        foreach (['elementor', 'lsdtb'] as $builder)
        {
            $groups = $definition['ui'][$builder]['groups'] ?? [];
            if (!$groups) continue;

            $section = $control['nativeUi'][$builder]['section'] ?? self::ui_group($widget, $control, $groups);
            $group = $groups[$section] ?? null;
            if (!is_array($group) || ($group['scope'] ?? '') !== 'style') continue;

            $label = $group['label'] ?? ['text' => 'General'];
            $order = array_search($section, array_keys($groups), true);
            if (in_array($label['text'] ?? '', ['Style', 'Design'], true))
            {
                if ($fallback === null) $fallback = ['lsd_uwcs_general', ['text' => 'General'], $order];
                continue;
            }

            // Prefer contextual names when another editor hides repeated section titles by condition.
            if ($builder === 'elementor' && isset($group['nativeCondition']))
            {
                $fallback = ['lsd_uwcs_' . $section, $label, $order];
                continue;
            }

            return ['lsd_uwcs_' . strtolower(preg_replace('/[^a-z0-9]+/i', '_', $label['text'])), $label, $order];
        }

        return $fallback ?? ['lsd_uwcs_general', ['text' => 'General'], PHP_INT_MAX];
    }

    /** Prefer the canonical Elementor component when arranging Divi style fields. */
    public static function divi_style_group(string $widget, array $control, array $definition, string $builder): array
    {
        $fallback = self::component_group($widget, $control, $definition);
        $native = $control['nativeUi'][$builder]['group'] ?? '';
        if (strpos($native, 'lsdUwcsStyle') === 0)
        {
            $name = preg_replace('/(?<!^)[A-Z]/', ' $0', substr($native, strlen('lsdUwcsStyle')));
            return ['lsd_uwcs_' . strtolower(str_replace(' ', '_', $name)), ['text' => $name], $fallback[2]];
        }

        $groups = $definition['ui']['elementor']['groups'] ?? [];
        $section = $control['nativeUi']['elementor']['section'] ?? self::ui_group($widget, $control, $groups);
        $group = $groups[$section] ?? null;
        if (!is_array($group) || ($group['scope'] ?? '') !== 'style') return $fallback;

        $label = $group['label'] ?? ['text' => 'General'];
        if (in_array($label['text'] ?? '', ['Style', 'Design'], true)) return $fallback;

        $order = array_search($section, array_keys($groups), true);
        return ['lsd_uwcs_' . strtolower(preg_replace('/[^a-z0-9]+/i', '_', $label['text'])), $label, $order];
    }

    /** Find the existing component section used by native Content editors. */
    public static function content_group(string $widget, array $control, array $definition): array
    {
        foreach (['elementor', 'lsdtb'] as $builder)
        {
            $groups = $definition['ui'][$builder]['groups'] ?? [];
            if (!$groups) continue;

            $section = $control['nativeUi'][$builder]['section'] ?? self::ui_group($widget, $control, $groups);
            $group = $groups[$section] ?? null;
            if (!is_array($group) || ($group['scope'] ?? '') !== 'content') continue;

            $label = $group['label'] ?? ['text' => 'Content'];
            $order = array_search($section, array_keys($groups), true);
            return ['lsd_uwcs_' . strtolower(preg_replace('/[^a-z0-9]+/i', '_', $label['text'])), $label, $order];
        }

        return ['lsd_uwcs_content', ['text' => 'Content'], PHP_INT_MAX];
    }

    /**
     * Place generated styles in an existing native state tab when the group has tabs.
     *
     * @param array $control
     * @param array $group
     * @return string
     */
    public static function ui_tab(array $control, array $group): string
    {
        $items = $group['tabs']['items'] ?? [];
        if (!$items) return '';

        // Prefer matching Normal and Hover tabs.
        $id = $control['id'] ?? '';
        $hover = self::is_hover($control);
        if (isset($items['normal'], $items['hover'])) return $hover ? 'hover' : 'normal';
        foreach ($items as $key => $item)
        {
            if (!preg_match('/(?:^|_)(normal|hover)(?:_tab)?(?:_|$)/', $key, $match)) continue;
            if (($match[1] === 'hover') === $hover) return $key;
        }

        // Match tabs that split fields by content type.
        if (isset($items['image'], $items['text'])) return strpos($id, 'image_') !== false ? 'image' : 'text';
        if (isset($items['text'], $items['sign'])) return strpos($id, 'currency_') === 0 || strpos($id, 'sign') !== false ? 'sign' : 'text';
        if (isset($items['fields'], $items['button']))
            return strpos($id, 'submit') !== false || strpos($id, 'trigger_') === 0 ? 'button' : 'fields';
        if (isset($items['name'], $items['job'], $items['bio']))
        {
            if (strpos($id, 'owner_job') === 0) return 'job';
            if (strpos($id, 'owner_bio') === 0) return 'bio';
            if (strpos($id, 'owner_name') === 0) return 'name';
        }
        return '';
    }

    /**
     * Identify an independently editable hover field.
     *
     * @param array $control
     * @return bool
     */
    protected static function is_hover(array $control): bool
    {
        $states = (array) ($control['states'] ?? []);
        return in_array('hover', $states, true) && !in_array('normal', $states, true)
            || (!$states && strpos($control['id'] ?? '', 'hover') !== false);
    }

    /** Use a concise translated field label inside an existing state tab. */
    protected function state_field(array $entry, string $tab): array
    {
        if (!in_array($tab, ['normal', 'hover'], true)) return $entry['field'];

        $control = self::native_control($this->registry->control($this->widget, $entry['canonicalId']), $entry['mapping']);
        $label = $control['nativeFormat'][$this->builder()]['field']['label'] ?? ($control['label']['text'] ?? '');
        if (!is_string($label) || $label === '') return $entry['field'];
        $state = ucfirst($tab);
        $short = trim(preg_replace('/\s+/', ' ', preg_replace('/(?:^|\s)' . $state . '(?=\s|$)/i', '', $label)));
        if ($short === $label || $short === '') return $entry['field'];

        $field = $entry['field'];
        $domain = isset($control['nativeFormat'][$this->builder()]['field']['label'])
            ? ($this->registry->get($this->widget)['ui'][$this->builder()]['labelDomain'] ?? LSD_Controls_Labels::domain($this->builder()))
            : ($control['label']['domain'] ?? null);
        $label = $control['label'];
        $label['text'] = $short;
        if ($domain !== null) $label['domain'] = $domain;
        $field['label'] = $this->label($label);
        return $field;
    }

    /**
     * Give sections with separate hover fields the builder's native Normal/Hover tabs.
     *
     * @param string $widget
     * @param array $groups
     * @param array $entries
     * @return void
     */
    protected function add_state_tabs(string $widget, array &$groups, array &$entries): void
    {
        // Separate hover fields within existing tab groups.
        foreach ($groups as $key => &$group)
        {
            if (($group['scope'] ?? '') !== 'style' || empty($entries[$key])) continue;
            if (isset($group['tabs']))
            {
                if (isset($group['tabs']['items']['normal'], $group['tabs']['items']['hover']))
                {
                    foreach ($entries[$key] as $tab => $fields)
                    {
                        if (!in_array($tab, ['normal', 'hover'], true)) continue;
                        foreach ($fields as $index => $entry)
                        {
                            $id = $entry['canonicalId'] ?? $entry['entry']['canonicalId'];
                            $state = self::is_hover($this->registry->control($widget, $id)) ? 'hover' : 'normal';
                            if ($tab === $state) continue;
                            $entries[$key][$state][] = $entry;
                            unset($entries[$key][$tab][$index]);
                        }
                    }
                    continue;
                }
                foreach (array_keys($group['tabs']['items']) as $tab)
                    if (strpos($tab, 'hover') !== false) continue 2;
                $hover = [];
                foreach ($entries[$key] as $tab => &$fields)
                {
                    if ($tab === '__after') continue;
                    $normal = [];
                    foreach ($fields as $entry)
                    {
                        $id = $entry['canonicalId'] ?? $entry['entry']['canonicalId'];
                        if (self::is_hover($this->registry->control($widget, $id))) $hover[] = $entry;
                        else $normal[] = $entry;
                    }
                    $fields = $normal;
                }
                unset($fields);
                if (!$hover) continue;
                $group['tabs']['items']['hover'] = ['id' => 'lsd_uwcs_' . $group['id'] . '_hover', 'label' => ['text' => 'Hover']];
                $entries[$key]['hover'] = $hover;
                continue;
            }

            // Create Normal and Hover tabs for an unsplit group.
            if (empty($entries[$key][''])) continue;
            $states = ['normal' => [], 'hover' => []];
            foreach ($entries[$key][''] as $entry)
            {
                $id = $entry['canonicalId'] ?? $entry['entry']['canonicalId'];
                $states[self::is_hover($this->registry->control($widget, $id)) ? 'hover' : 'normal'][] = $entry;
            }
            if (!$states['hover']) continue;
            $tabs_id = 'lsd_uwcs_' . $group['id'];
            $group['tabs'] = ['id' => $tabs_id . '_tabs', 'items' => [
                'normal' => ['id' => $tabs_id . '_normal', 'label' => ['text' => 'Normal']],
                'hover' => ['id' => $tabs_id . '_hover', 'label' => ['text' => 'Hover']],
            ]];
            unset($entries[$key]['']);
            foreach ($states as $state => $fields) if ($fields) $entries[$key][$state] = $fields;
        }
        unset($group);
    }

    protected LSD_Controls_Registry $registry;
    protected LSD_Controls_Settings $settings;
    protected string $widget;

    /**
     * Share the registry and saved-setting codec with native adapters.
     *
     * @param LSD_Controls_Registry $registry
     */
    public function __construct(LSD_Controls_Registry $registry)
    {
        $this->registry = $registry;
        $this->settings = new LSD_Controls_Settings($registry, [LSD_Controls_Mapping::class, 'for_control']);
    }

    /** Return the builder key used by canonical mappings. */
    abstract public function builder(): string;

    /** Map a canonical type to its native field type. */
    abstract protected function native_type(array $control): string;

    /** Build one native field definition. */
    abstract protected function field(array $control, string $id, string $type, $default, ?array $options, ?array $recipe, ?array $condition): array;

    /** Map a canonical visibility rule to a native condition. */
    abstract protected function native_condition(array $condition, array $ids): array;

    /**
     * Select controls the builder must register in addition to its declared native groups.
     *
     * @param string $widget
     * @return array
     */
    public function generated_ids(string $widget): array
    {
        return self::eligible_ids($this->registry, $widget, $this->builder(), function (array $control): bool
        {
            return $this->can_translate($control);
        });
    }

    /**
     * Select controls supported by a builder and not owned by its native editor.
     *
     * @param LSD_Controls_Registry $registry
     * @param string $widget
     * @param string $builder
     * @param callable $supports
     * @param bool $include_native Include controls with native owners for retained builder output.
     * @return array
     */
    public static function eligible_ids(LSD_Controls_Registry $registry, string $widget, string $builder, callable $supports, bool $include_native = false): array
    {
        $ids = [];
        foreach ($registry->get($widget)['controls'] as $control)
        {
            if (!$registry->control_available($widget, $control['id'], $builder)) continue;
            if (!$include_native && isset($control['nativeEquivalents'][$builder])) continue;

            // Native-only controls have no canonical type codec. They are generated only
            // when this builder explicitly declares the corresponding native field type.
            if ($control['type'] === 'native'
                && empty($control['nativeFormat'][$builder]['type'])) continue;
            $mapping = $registry->mapping($widget, $control['id'], $builder);
            if ($mapping !== null) $control = self::native_control($control, $mapping);
            if (!$supports($control)) continue;
            $ids[] = $control['id'];
        }
        return $ids;
    }

    /**
     * Check native field support and style recipes before registration.
     *
     * @param array $control
     * @return bool
     */
    protected function can_translate(array $control): bool
    {
        // Check the native field and any nested editor fields.
        try { $this->native_type($control); }
        catch (Throwable $error) { return false; }

        $json_rows = $control['type'] === 'repeater'
            && ($control['nativeFormat'][$this->builder()]['codec'] ?? '') === 'json_rows';
        if ($control['type'] === 'repeater' && !$json_rows
            && !$this->nested_fields_supported($control['fields'] ?? [])) return false;

        // Check that a style field has a native style or CSS recipe.
        if ($control['scope'] !== 'style' || in_array($control['type'], ['heading', 'divider', 'html'], true)) return true;
        $format = $control['nativeFormat'][$this->builder()] ?? [];
        if (!empty($format['nativeStyle']) && isset($format['field'])) return true;
        if (!isset($control['css']) && !isset($control['cssByBuilder'][$this->builder()])) return false;

        try { LSD_Controls_Style_Recipe::for_control($control, $this->registry->targets(), $this->builder()); }
        catch (Throwable $error) { return false; }

        return true;
    }

    /**
     * Require a native editor codec for every nested field before exposing its parent.
     *
     * @param array $fields
     * @return bool
     */
    private function nested_fields_supported(array $fields): bool
    {
        foreach ($fields as $field)
        {
            if (($field['type'] ?? '') === 'repeater' || isset($field['valueShape'])) return false;
            try { $this->native_type($field); }
            catch (Throwable $error) { return false; }
            if (!$this->nested_fields_supported($field['fields'] ?? ($field['valueShape'] ?? []))) return false;
        }
        return true;
    }

    /**
     * Select every available canonical control not already owned by a native control.
     *
     * @param string $widget
     * @param array $selected
     * @return array
     */
    public function registration_ids(string $widget, array $selected = []): array
    {
        $known = array_column($this->registry->get($widget)['controls'], 'id');
        if (array_diff($selected, $known)) throw new InvalidArgumentException('Unknown selected control for ' . $widget . '.');
        // Legacy selection hints are validated but no longer restrict canonical registration.
        return $this->generated_ids($widget);
    }

    /**
     * List newly mapped Content fields with a supported native editor field.
     *
     * @param string $widget
     * @param string $prefix
     * @return array
     */
    public function generated_content_ids(string $widget, string $prefix = ''): array
    {
        return self::content_ids($this->registry, $widget, $this->builder(), $this->generated_ids($widget), $prefix);
    }

    /** Select newly mapped Content controls from a builder's eligible IDs. */
    public static function content_ids(LSD_Controls_Registry $registry, string $widget, string $builder, array $generated, string $prefix = '', bool $include_editor_controls = false): array
    {
        // Match eligible Content controls without an existing saved-setting owner.
        $ids = [];
        $generated = array_flip($generated);
        foreach ($registry->get($widget)['controls'] as $control)
        {
            if ($control['scope'] !== 'content' || strpos($control['id'], $prefix) !== 0
                || !isset($generated[$control['id']])
                || $registry->mapping($widget, $control['id'], $builder) !== null
                || (!$include_editor_controls && in_array($control['type'], ['heading', 'divider', 'html'], true))) continue;
            $ids[] = $control['id'];
        }

        return $ids;
    }

    /**
     * Select generated styles and historical CSS retained behind a native owner.
     *
     * @param string $widget
     * @return array
     */
    public function generated_style_ids(string $widget): array
    {
        // Select generated style fields that need canonical CSS.
        $ids = array_values(array_filter($this->generated_ids($widget), function (string $id) use ($widget): bool
        {
            $control = $this->registry->control($widget, $id);
            return $control['scope'] === 'style' && (isset($control['css']) || isset($control['cssByBuilder'][$this->builder()]))
                && (empty($control['nativeFormat'][$this->builder()]['nativeStyle'])
                    || !isset($control['nativeFormat'][$this->builder()]['field']))
                && !in_array($control['type'], ['divider', 'heading', 'html'], true);
        }));

        // Include native fields whose historical CSS must be retained.
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            if (empty($control['nativeEquivalents'][$this->builder()]['preserveCss'])) continue;
            if (!$this->registry->control_available($widget, $control['id'], $this->builder())) continue;
            $mapping = $this->registry->mapping($widget, $control['id'], $this->builder())
                ?? LSD_Controls_Mapping::for_control($widget, $control, $this->builder());
            if (empty($mapping['path']))
                throw new LogicException('Preserved native CSS needs a saved path: ' . $widget . '/' . $control['id'] . '.');
            $ids[] = $control['id'];
        }

        return $ids;
    }

    /**
     * Decode only explicitly saved content values, preserving legacy renderer defaults.
     *
     * @param string $widget
     * @param array $saved
     * @param string $prefix
     * @return array
     */
    public function contents(string $widget, array $saved, string $prefix = ''): array
    {
        return $this->settings->contents($widget, $this->builder(), $saved, $prefix);
    }

    /**
     * Reject nested conditions until a builder provides an equivalent rule.
     *
     * @param array $condition
     * @param array $ids
     * @param array $fields
     * @return array
     */
    protected function native_nested_condition(array $condition, array $ids, array $fields): array
    {
        throw new LogicException('This builder has no verified nested condition editor.');
    }

    /**
     * Compile available controls while retaining historical native IDs.
     *
     * @param string $widget
     * @param bool $new_only
     * @param ?array $selected
     * @return array
     */
    public function compile(string $widget, bool $new_only = false, ?array $selected = null): array
    {
        if (!$this->registry->available($widget)) throw new LogicException('Widget feature is unavailable: ' . $widget . '.');
        $this->widget = $widget;
        $definition = $this->registry->get($widget);
        $known = array_column($definition['controls'], 'id');
        if ($selected !== null && array_diff($selected, $known)) throw new InvalidArgumentException('Unknown selected control for ' . $widget . '.');
        $values = $this->settings->read($widget, $this->builder(), []);
        $fields = ['content' => [], 'style' => [], 'advanced' => []];
        $ids = [];
        $native_ids = [];

        // Keep dependency IDs available when a frontend CSS pass selects only style controls.
        foreach ($definition['controls'] as $control)
        {
            if (!$this->registry->control_available($widget, $control['id'], $this->builder())) continue;
            $mapping = $this->registry->mapping($widget, $control['id'], $this->builder());
            if ($mapping === null) $mapping = LSD_Controls_Mapping::for_control($widget, $control, $this->builder());
            $id = $mapping['ids'][0];
            $ids[$control['id']] = $id;
            if ($selected !== null && !in_array($control['id'], $selected, true)) continue;

            foreach ($mapping['ids'] as $alias)
            {
                if (isset($native_ids[$alias])) throw new LogicException('Native control ID collision: ' . $this->builder() . '/' . $widget . '/' . $alias . '.');
                $native_ids[$alias] = true;
            }
        }

        // Translate each eligible control and reject incomplete native definitions.
        foreach ($definition['controls'] as $control)
        {
            if ($selected !== null && !in_array($control['id'], $selected, true)) continue;
            if (!$this->registry->control_available($widget, $control['id'], $this->builder())) continue;
            $mapping = $this->registry->mapping($widget, $control['id'], $this->builder());
            if ($new_only && $mapping !== null) continue;
            if ($mapping === null) $mapping = LSD_Controls_Mapping::for_control($widget, $control, $this->builder());
            $name = $widget . '/' . $control['id'] . '/' . $this->builder();
            try { $fields[$control['scope']][] = $this->compile_control($widget, $control, $mapping, $ids, $values, $definition['ui'][$this->builder()] ?? []); }
            catch (Throwable $error)
            {
                throw new LogicException('Cannot translate ' . $name . ': ' . $error->getMessage(), 0, $error);
            }
        }

        return ['widget' => $widget, 'builder' => $this->builder(), 'sections' => $fields];
    }

    /** Translate one canonical control into the builder's native field. */
    private function compile_control(string $widget, array $control, array $mapping, array $ids, array $values, array $ui): array
    {
        // Apply historical field overrides and translate native labels.
        $control = self::native_control($control, $mapping);
        $format = $control['nativeFormat'][$this->builder()]['field'] ?? null;
        if (is_array($format))
        {
            $domain = $ui['labelDomain'] ?? LSD_Controls_Labels::domain($this->builder());
            $escape = $ui['escapeHtml'] ?? in_array($this->builder(), ['elementor', 'bricks', 'divi4', 'lsdtb'], true);
            $control['nativeFormat'][$this->builder()]['field'] = LSD_Controls_Labels::field($format, $domain, $escape);
        }
        if (isset($control['placeholder']) && $this->builder() !== 'divi5'
            && !isset($control['nativeFormat'][$this->builder()]['field']['placeholder']))
            $control['nativeFormat'][$this->builder()]['field']['placeholder'] = LSD_Controls_Labels::text([
                'text' => $control['placeholder'],
                'domain' => $control['label']['domain'] ?? ($ui['labelDomain'] ?? LSD_Controls_Labels::domain($this->builder())),
                'escapeAttr' => true,
            ]);

        // Resolve the native field type, choices, style recipe, and condition.
        if ($control['type'] === 'repeater' && empty($control['fields'])) throw new LogicException('Repeater subfields must be defined before translation.');
        $type = $this->native_type($control);
        // Divi 5 resolves WordPress-backed choices when its app window starts.
        $deferred = $this->builder() === 'divi5' && isset($control['optionsProvider']);
        $options = $control['type'] === 'choice' && !$deferred
            ? $this->registry->mapped_options($widget, $control, $this->builder(), $mapping) : null;
        if ($options !== null && isset($mapping['values']))
        {
            $native_options = [];
            foreach ($options as $value => $label) $native_options[$mapping['values'][$value] ?? $value] = $label;
            $options = $native_options;
        }
        $native_format = $control['nativeFormat'][$this->builder()] ?? [];
        $native_style = !empty($native_format['nativeStyle']) && isset($native_format['field']);
        $recipe = $control['scope'] === 'style' && !in_array($control['type'], ['heading', 'divider', 'html'], true) && !$native_style
            ? LSD_Controls_Style_Recipe::for_control($control, $this->registry->targets(), $this->builder()) : null;
        $condition = isset($control['condition']) && empty($native_format['nativeCondition'])
            ? $this->native_condition($control['condition'], $ids) : null;

        // Build the native field with its encoded default.
        $default = $this->native_value($control, $values[$control['id']]['value'], $mapping);
        $field = $this->field($control, $ids[$control['id']], $type, $default, $options, $recipe, $condition);
        if ($control['type'] === 'repeater' && isset($native_format['field']['fields'], $field['fields'])
            && in_array($this->builder(), ['elementor', 'bricks', 'lsdtb'], true))
        {
            foreach ($control['fields'] as $part)
            {
                if (empty($part['optionsProvider'])) continue;
                $choices = $this->registry->field_options($widget, $control['id'] . '.' . $part['id'], $part,
                    ['builder' => $this->builder()]);
                foreach ($field['fields'] as $key => &$native_part)
                {
                    if (($native_part['id'] ?? $native_part['name'] ?? $key) === $part['id'])
                        $native_part['options'] = $choices;
                }
                unset($native_part);
            }
        }
        if ($widget === 'attributes' && $control['id'] === 'fields' && $this->builder() === 'elementor')
        {
            $url_ids = LSD_Controls_Options::attribute_url_terms();
            foreach ($field['fields'] as &$native_part)
            {
                if (in_array($native_part['name'] ?? '', ['field_display_value', 'field_link_icon', 'field_link_name'], true))
                    $native_part['condition']['field_id'] = $url_ids;
            }
            unset($native_part);
        }
        if ($control['type'] === 'repeater' && isset($native_format['defaultRowsFromOptions']))
            $field['default'] = $this->repeater_default_rows($widget, $control, $native_format['defaultRowsFromOptions']);

        return [
            'canonicalId' => $control['id'],
            'nativeId' => $ids[$control['id']],
            'mapping' => $mapping,
            'default' => $default,
            'field' => $field,
            'recipe' => $recipe,
        ];
    }

    /**
     * Sort editor fields without changing canonical declaration or frontend CSS order.
     *
     * @param string $widget
     * @param array $entries
     * @return array
     */
    public function ui_ordered(string $widget, array $entries): array
    {
        // Read native positions before sorting editor fields.
        $positions = [];
        foreach ($entries as $index => $entry)
        {
            $control = $this->registry->control($widget, $entry['canonicalId']);
            $positions[$entry['canonicalId']] = $control['nativeUi'][$this->builder()]['order'] ?? (1000 + $index);
        }

        usort($entries, static function (array $left, array $right) use ($positions): int
        {
            return $positions[$left['canonicalId']] <=> $positions[$right['canonicalId']];
        });

        return $entries;
    }

    /**
     * Return the codec used to read and write builder settings.
     *
     * @return LSD_Controls_Settings
     */
    public function settings(): LSD_Controls_Settings
    {
        return $this->settings;
    }

    /** Render canonical CSS for the builder's saved settings. */
    public function render_style(string $widget, array $saved, string $wrapper, array $breakpoints = [], bool $static_only = false, bool $preserved_only = false, bool $legacy_only = false, bool $runtime_only = false): string
    {
        $ids = $this->generated_style_ids($widget);
        if ($runtime_only) $ids = array_values(array_filter($ids, function (string $id) use ($widget): bool
        {
            $control = $this->registry->control($widget, $id);
            return !empty($control['nativeFormat'][$this->builder()]['runtimeCss']);
        }));
        if ($preserved_only || $legacy_only) $ids = array_values(array_filter($ids, function (string $id) use ($widget, $preserved_only): bool
        {
            $control = $this->registry->control($widget, $id);
            $mapping = $this->registry->mapping($widget, $id, $this->builder());
            return ($preserved_only && !empty($control['nativeEquivalents'][$this->builder()]['preserveCss']))
                || (!empty($mapping['legacyPaths']) && !empty($mapping['legacyCss']));
        }));
        if (!$ids) return '';

        // Native builders render current fields; retain CSS from removed saved fields separately.
        $values = $this->settings->read($widget, $this->builder(), $saved);
        if ($preserved_only || $legacy_only || $this->builder() === 'bricks')
        {
            foreach ($ids as $id)
            {
                $control = $this->registry->control($widget, $id);
                if ($preserved_only && !empty($control['nativeEquivalents'][$this->builder()]['preserveCss'])) continue;
                $use_legacy = $preserved_only || $legacy_only;
                if ((($values[$id]['origin'] ?? '') === 'legacy') !== $use_legacy)
                    $values[$id]['presence'] = 'unset';
                foreach ($values[$id]['devices'] ?? [] as $device => $value)
                    if ((($value['origin'] ?? '') === 'legacy') !== $use_legacy)
                        $values[$id]['devices'][$device]['presence'] = 'unset';
            }
        }

        return LSD_Controls_Style::render($this->registry, $widget, $this->builder(),
            $this->compile($widget, false, $ids)['sections']['style'],
            $values, $wrapper, $breakpoints, $static_only);
    }

    /**
     * Select the display text for a canonical label.
     *
     * @param array $value
     * @return string
     */
    protected function label(array $value): string
    {
        $ui = $this->registry->get($this->widget)['ui'][$this->builder()] ?? [];
        if (!isset($value['domain'])) $value['domain'] = $ui['labelDomain'] ?? LSD_Controls_Labels::domain($this->builder());
        if (!isset($value['escapeHtml']) && ($ui['escapeHtml'] ?? in_array($this->builder(), ['elementor', 'bricks', 'divi4', 'lsdtb'], true)))
            $value['escapeHtml'] = true;
        return LSD_Controls_Labels::text($value);
    }

    /**
     * Select optional help text for a native field.
     *
     * @param array $control
     * @return string
     */
    protected function description(array $control): string
    {
        return isset($control['description']) ? $this->label($control['description']) : '';
    }

    /**
     * Resolve a condition's canonical dependency to its native ID.
     *
     * @param array $condition
     * @param array $ids
     * @return array
     */
    protected function simple_condition(array $condition, array $ids): array
    {
        // Resolve the saved ID and value codec for the dependency.
        if (!isset($condition['control'])) throw new LogicException('Compound editor condition needs a native condition evaluator.');
        $dependency = $condition['control'];

        if (!isset($ids[$dependency])) throw new LogicException('Condition dependency is unavailable: ' . $dependency . '.');
        $control = $this->registry->control($this->widget, $dependency);

        $mapping = $this->registry->mapping($this->widget, $dependency, $this->builder());
        if ($mapping === null) $mapping = LSD_Controls_Mapping::for_control($this->widget, $control, $this->builder());

        $value = $condition['value'] ?? null;
        if (is_array($value)) $value = array_map(function ($item) use ($control, $mapping) { return $this->native_value($control, $item, $mapping); }, $value);
        else $value = $this->native_value($control, $value, $mapping);

        return [$ids[$dependency], $condition['operator'] ?? 'eq', $value];
    }

    /**
     * Encode a canonical default with the builder's saved-value codec.
     *
     * @param array $control
     * @param mixed $value
     * @param array $mapping
     */
    protected function native_value(array $control, $value, array $mapping)
    {
        if ($this->builder() === 'divi4' && in_array($control['type'], ['spacing', 'dimension'], true)
            && is_array($value) && isset($value['top'], $value['right'], $value['bottom'], $value['left']))
            return implode('|', [$value['top'], $value['right'], $value['bottom'], $value['left']]);
        if ($control['type'] === 'choice' && is_string($value) && isset($mapping['values'][$value])) return $mapping['values'][$value];
        if ($control['type'] !== 'switch' || !is_bool($value)) return $value;
        $values = $mapping['boolean'] ?? LSD_Controls_Mapping::boolean($this->builder());
        return $value ? $values['true'] : $values['false'];
    }

    /**
     * Translate a declared repeater schema without discarding row properties.
     *
     * @param array $control
     * @return array
     */
    protected function repeater_fields(array $control): array
    {
        // Translate each supported nested field into a native editor field.
        $fields = [];
        $ids = array_column($control['fields'], 'id');
        foreach ($control['fields'] as $part)
        {
            if ($part['type'] === 'repeater' || isset($part['valueShape']))
                throw new LogicException('Nested structured repeater fields need a verified native editor and value codec.');
            $part['scope'] = 'content';
            $type = $this->native_type($part);
            $options = $part['type'] === 'choice'
                ? $this->registry->field_options($this->widget, $control['id'] . '.' . $part['id'], $part, ['builder' => $this->builder()]) : null;
            $default = array_key_exists('default', $part) ? $this->native_value($part, $part['default'], []) : null;
            $condition = isset($part['condition']) ? $this->native_nested_condition($part['condition'], $ids, $control['fields']) : null;
            $fields[$part['id']] = $this->field($part, $part['id'], $type, $default, $options, null, $condition);
        }

        return $fields;
    }

    /**
     * Keep legacy repeater defaults in sync with dynamically available fields.
     *
     * @param string $widget
     * @param array $control
     * @param array $format
     * @return array
     */
    private function repeater_default_rows(string $widget, array $control, array $format): array
    {
        $key = $format['key'];
        foreach ($control['fields'] as $part)
        {
            if ($part['id'] !== $key) continue;
            $options = $this->registry->field_options($widget, $control['id'] . '.' . $key, $part, ['builder' => $this->builder()]);
            $rows = [];
            foreach (array_keys($options) as $value) $rows[] = [$key => $value] + ($format['values'] ?? []);
            return $rows;
        }
        throw new LogicException('Repeater default source field is unavailable.');
    }

    /**
     * Encode known row defaults while retaining legacy row keys.
     *
     * @param array $control
     * @param mixed $rows
     * @return array
     */
    protected function repeater_rows(array $control, $rows): array
    {
        if (!is_array($rows)) throw new LogicException('Repeater defaults must be rows.');
        foreach ($rows as &$row)
        {
            if (!is_array($row)) throw new LogicException('Repeater default row must be an object.');
            foreach ($control['fields'] as $part)
            {
                if (array_key_exists($part['id'], $row)) $row[$part['id']] = $this->native_value($part, $row[$part['id']], []);
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Map one sibling dependency to a builder's stored value.
     *
     * @param array $condition
     * @param array $ids
     * @param array $fields
     * @return array
     */
    protected function nested_rule(array $condition, array $ids, array $fields): array
    {
        // Resolve a sibling field and encode the expected value.
        if (!isset($condition['control']) || !in_array($condition['control'], $ids, true))
            throw new LogicException('Nested condition requires a sibling control.');
        $operator = $condition['operator'] ?? 'eq';
        $part = null;
        foreach ($fields as $field) if ($field['id'] === $condition['control']) $part = $field;
        if ($operator === 'truthy')
        {
            if ($part['type'] !== 'switch') throw new LogicException('Nested truthy condition needs a verified native value codec.');
            return [$condition['control'], 'eq', $this->native_value($part, true, [])];
        }
        $value = $condition['value'] ?? null;
        if (is_array($value)) $value = array_map(function ($item) use ($part) { return $this->native_value($part, $item, []); }, $value);
        else $value = $this->native_value($part, $value, []);

        return [$condition['control'], $operator, $value];
    }
}
