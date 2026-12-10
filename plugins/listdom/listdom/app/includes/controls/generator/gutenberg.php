<?php

/** Generates additive block attributes and Inspector metadata for an opt-in block. */
class LSD_Controls_Generator_Gutenberg implements LSD_Controls_Registration
{
    private LSD_Controls_Registry $registry;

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
        if ($widget === 'availability' && $control['id'] === 'one_day_icon_gap') $owner = 'one_day_gap';
        return $owner === null ? null : ['group' => 'control', 'element' => 'module',
            'state' => 'normal', 'control' => $owner];
    }

    /**
     * Connect the catalog to the Block Editor generator.
     *
     * @param LSD_Controls_Registry $registry
     */
    public function __construct(LSD_Controls_Registry $registry)
    {
        $this->registry = $registry;
    }

    /**
     * Identify the Gutenberg saved-setting format.
     *
     * @return string
     */
    public function builder(): string
    {
        return 'block';
    }

    /**
     * Select supported controls without a native block owner.
     *
     * @param string $widget
     * @return array
     */
    public function generated_ids(string $widget): array
    {
        // Keep Inspector selection within the registered control set.
        return array_values(array_filter($this->registration_ids($widget), function (string $id) use ($widget): bool
        {
            return !isset($this->registry->control($widget, $id)['nativeEquivalents']['block']);
        }));
    }

    /**
     * List newly mapped Content fields with a supported block editor field.
     *
     * @param string $widget
     * @param string $prefix
     * @return array
     */
    public function generated_content_ids(string $widget, string $prefix = ''): array
    {
        // Gutenberg also exposes display controls as Inspector content entries.
        return LSD_Controls_Adapter::content_ids($this->registry, $widget, $this->builder(), $this->generated_ids($widget), $prefix, true);
    }

    /**
     * Select functional style controls that are not owned by a native block control.
     *
     * @param string $widget
     * @return array
     */
    public function generated_style_ids(string $widget): array
    {
        $ids = [];
        $generated = array_flip($this->generated_ids($widget));
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            if ($control['scope'] !== 'style' || (!isset($control['css']) && !isset($control['cssByBuilder']['block'])
                && empty($control['nativeFormat']['block']['rendererOnly']))
                || in_array($control['type'], ['divider', 'heading', 'html'], true)
                || (!isset($generated[$control['id']])
                    && (empty($control['nativeEquivalents']['block']['preserveCss'])
                        || !$this->can_translate($widget, $control)))) continue;
            $ids[] = $control['id'];
        }
        return $ids;
    }

    /**
     * Select all available controls not already provided by a native block control.
     *
     * @param string $widget
     * @param array $selected Legacy selection hints.
     * @return array
     */
    public function registration_ids(string $widget, array $selected = []): array
    {
        $known = array_column($this->registry->get($widget)['controls'], 'id');
        if (array_diff($selected, $known)) throw new InvalidArgumentException('Unknown selected control for ' . $widget . '.');

        // Native aliases remain in the generation pass for historical CSS and attributes.
        return LSD_Controls_Adapter::eligible_ids($this->registry, $widget, $this->builder(), function (array $control) use ($widget): bool
        {
            return $this->can_translate($widget, $control);
        }, true);
    }

    /**
     * Check Inspector, attribute, and scoped CSS translation support.
     *
     * @param string $widget
     * @param array $control
     * @return bool
     */
    private function can_translate(string $widget, array $control): bool
    {
        if (!$this->registry->control_available($widget, $control['id'], 'block')) return false;
        // These legacy types have no Gutenberg component or attribute codec.
        if (in_array($control['type'], ['native', 'divider', 'image'], true)) return false;
        if (isset($control['nativeFormat']['block']['valueShape']))
            $control['valueShape'] = $control['nativeFormat']['block']['valueShape'];
        try
        {
            $this->native_alias($widget, $control);
            $this->component($control);
            $this->attribute_type($control);
            if ($control['scope'] === 'style' && !in_array($control['type'], ['heading', 'divider', 'html'], true)
                && empty($control['nativeFormat']['block']['rendererOnly']))
                LSD_Controls_Style_Recipe::for_control($control, $this->registry->targets(), 'block');
        }
        catch (Throwable $error) { return false; }
        return true;
    }

    /**
     * Build block attributes, Inspector controls, and style recipes.
     *
     * @param string $widget
     * @param array $existing
     * @param bool $runtime_options
     * @param array $selected
     * @return array
     */
    public function generate(string $widget, array $existing = [], bool $runtime_options = false, array $selected = []): array
    {
        if (!$this->registry->available($widget)) throw new LogicException('Widget feature is unavailable: ' . $widget . '.');
        // Keep older callers valid while making the canonical definition the full registration source.
        $selected = $this->registration_ids($widget, $selected);
        $attributes = $existing;
        $inspector = [];
        $preserved = [];
        $recipes = [];
        $legacy_recipes = [];
        $ids = [];
        $defaults = (new LSD_Controls_Settings($this->registry, [LSD_Controls_Mapping::class, 'for_control']))
            ->read($widget, 'block', []);

        // Resolve dependencies before building fields, regardless of declaration order.
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            if (!in_array($control['id'], $selected, true)) continue;
            if ($this->native_alias($widget, $control)) continue;
            $mapping = $this->registry->mapping($widget, $control['id'], 'block');
            if ($mapping === null) $mapping = LSD_Controls_Mapping::for_control($widget, $control, 'block');
            $ids[$control['id']] = $mapping['path'][0];
        }

        // Keep existing attribute definitions while adding canonical Inspector fields.
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            if (!in_array($control['id'], $selected, true)) continue;
            if ($this->native_alias($widget, $control))
            {
                if (!empty($control['nativeEquivalents']['block']['preserveCss']))
                {
                    $mapping = $this->registry->mapping($widget, $control['id'], 'block')
                        ?? LSD_Controls_Mapping::for_control($widget, $control, 'block');
                    if (count($mapping['path']) !== 1) throw new LogicException('Preserved block CSS needs a flat saved path.');
                    $id = $mapping['path'][0];
                    $type = $this->attribute_type($control);
                    if (isset($attributes[$id]) && ($attributes[$id]['type'] ?? '') !== $type)
                        throw new LogicException('Preserved block attribute type differs: ' . $widget . '/' . $id . '.');
                    if (!isset($attributes[$id])) $attributes[$id] = ['type' => $type];
                    $recipes[$id] = LSD_Controls_Style_Recipe::for_control($control, $this->registry->targets(), 'block');
                    $preserved[] = ['id' => $id, 'canonicalId' => $control['id'], 'component' => $this->component($control)];
                }
                continue;
            }
            if (!$this->registry->control_available($widget, $control['id'], 'block')) continue;
            $mapping = $this->registry->mapping($widget, $control['id'], 'block');
            if ($mapping === null) $mapping = LSD_Controls_Mapping::for_control($widget, $control, 'block');
            if (count($mapping['path']) !== 1) throw new LogicException('Nested Gutenberg attribute path needs a native codec: ' . $widget . '/' . $control['id'] . '.');

            $control = LSD_Controls_Adapter::native_control($control, $mapping);
            if (isset($control['nativeFormat']['block']['valueShape']))
                $control['valueShape'] = $control['nativeFormat']['block']['valueShape'];

            $id = $mapping['path'][0];
            $type = $this->attribute_type($control);
            if (isset($attributes[$id]) && ($attributes[$id]['type'] ?? '') !== $type) throw new LogicException('Existing Gutenberg attribute type conflicts with the canonical control: ' . $id . '.');

            if (!isset($attributes[$id]))
            {
                $attributes[$id] = ['type' => $type];
                // Prefer the canonical literal, then a unique historical block default.
                if (($control['defaultPolicy'] ?? '') === 'literal')
                    $attributes[$id]['default'] = $this->stateful($control) ? ['desktop' => ['normal' => $control['default']]] : $control['default'];
                elseif (($control['defaultPolicy'] ?? '') === 'builder' && count($mapping['defaults'] ?? []) === 1)
                    $attributes[$id]['default'] = $mapping['defaults'][0];
                elseif (($control['defaultPolicy'] ?? '') === 'builder' && isset($mapping['runtimeDefault']))
                    $attributes[$id]['default'] = LSD_Controls_Options::runtime_default($mapping['runtimeDefault']);
                elseif (($mapping['origin'] ?? '') === 'new' && array_key_exists('default', $control))
                    $attributes[$id]['default'] = $this->stateful($control)
                        ? ['desktop' => ['normal' => $control['default']]] : $control['default'];
            }

            // Match generated block defaults to Elementor after builder value decoding.
            $effective_default = $defaults[$control['id']]['value'] ?? null;
            if ($type === 'string' && is_scalar($effective_default)) $effective_default = (string) $effective_default;
            $sided_default = is_array($effective_default)
                && isset($effective_default['top'], $effective_default['right'],
                    $effective_default['bottom'], $effective_default['left']);
            $multiple_default = $control['type'] === 'choice' && !empty($control['multiple'])
                && is_array($effective_default);
            if (is_scalar($effective_default) || $sided_default || $multiple_default)
                $attributes[$id]['default'] = $this->stateful($control)
                    ? ['desktop' => ['normal' => $effective_default]] : $effective_default;

            // Keep attributes saved by controls consolidated into this field.
            $legacy_ids = [];
            foreach ($mapping['legacyPaths'] ?? [] as $path)
            {
                if (count($path) !== 1) throw new LogicException('Legacy Gutenberg attribute path must be flat.');
                $legacy_id = $path[0];
                if (isset($attributes[$legacy_id]) && ($attributes[$legacy_id]['type'] ?? '') !== $type)
                    throw new LogicException('Legacy Gutenberg attribute type differs: ' . $widget . '/' . $legacy_id . '.');
                if (!isset($attributes[$legacy_id])) $attributes[$legacy_id] = ['type' => $type];
                $legacy_ids[] = $legacy_id;
            }
            $legacy_components = [];
            foreach ($mapping['legacyComponents'] ?? [] as $field => $component)
            {
                if (count($component['path']) !== 1) throw new LogicException('Legacy Gutenberg component path must be flat.');
                $legacy_id = $component['path'][0];
                $legacy_type = !empty($component['responsive']) ? 'object' : 'string';
                if (isset($attributes[$legacy_id]) && ($attributes[$legacy_id]['type'] ?? '') !== $legacy_type)
                    throw new LogicException('Legacy Gutenberg component type differs: ' . $widget . '/' . $legacy_id . '.');
                if (!isset($attributes[$legacy_id])) $attributes[$legacy_id] = ['type' => $legacy_type];
                $legacy_components[$field] = ['id' => $legacy_id, 'unit' => $component['unit'] ?? ''];
            }

            // Reuse the component group already declared for another native editor.
            $style_group = $control['scope'] === 'style'
                ? LSD_Controls_Adapter::component_group($widget, $control, $this->registry->get($widget)) : null;
            $label = $control['label'];
            if ($style_group !== null && ($control['states'] ?? []) === ['hover']
                && !preg_match('/\b(?:Focus|Active)\b/i', $label['text']))
            {
                $short = trim(preg_replace('/\s+/', ' ', preg_replace('/(?:^|\s)Hover(?=\s|$)/i', '', $label['text'])));
                if ($short !== '') $label['text'] = $short;
            }

            $entry = [
                'id' => $id,
                'canonicalId' => $control['id'],
                'scope' => $control['scope'],
                'label' => LSD_Controls_Labels::text($label),
                'component' => $this->component($control),
            ];
            if ($legacy_ids) $entry['legacyIds'] = $legacy_ids;
            if ($legacy_components) $entry['legacyComponents'] = $legacy_components;
            if ($legacy_ids && array_key_exists('default', $attributes[$id])) $entry['default'] = $attributes[$id]['default'];
            if ($legacy_ids && $control['type'] === 'dimension'
                && ($mapping['legacyCss']['value'] ?? '') === '{{VALUE}}px') $entry['legacyUnit'] = 'px';
            if ($style_group !== null)
            {
                $entry['styleGroup'] = $style_group[0];
                $entry['styleGroupLabel'] = LSD_Controls_Labels::text($style_group[1]);
                $entry['styleGroupOrder'] = $style_group[2];
            }

            if (isset($control['description'])) $entry['description'] = LSD_Controls_Labels::text($control['description']);
            if (isset($control['placeholder'])) $entry['placeholder'] = LSD_Controls_Labels::text([
                'text' => $control['placeholder'], 'domain' => $control['label']['domain'] ?? 'listdom', 'escapeAttr' => true,
            ]);
            foreach (['min', 'max', 'step'] as $limit) if (isset($control[$limit])) $entry[$limit] = $control[$limit];
            if (isset($control['units'])) $entry['units'] = $control['units'];
            if (isset($control['valueShape']) || $control['type'] === 'repeater')
            {
                $native_fields = $control['nativeFormat']['block']['nativeFields'] ?? [];
                $fields = [];
                foreach ($control['valueShape'] ?? ($control['fields'] ?? []) as $field)
                    if (!isset($native_fields[$field['id']])) $fields[] = $field;
                $entry['fields'] = $this->fields($widget, $control['id'], $fields, $runtime_options);
                if ($native_fields) $entry['nativeFields'] = $native_fields;
            }
            if ($control['type'] === 'choice')
            {
                if (isset($control['optionsProvider']) && !$runtime_options) $entry['optionsProvider'] = $control['optionsProvider'];
                else $entry['options'] = $this->registry->mapped_options($widget, $control, 'block', $mapping);
            }
            if (isset($control['nativeFormat']['block']['options']))
            {
                $entry['component'] = 'SelectControl';
                $entry['options'] = LSD_Controls_Labels::options($control['nativeFormat']['block']['options'],
                    $control['label']['domain'] ?? 'listdom', (bool) ($control['label']['escapeHtml'] ?? true));
            }

            $condition = $control['nativeFormat']['block']['condition'] ?? ($control['condition'] ?? null);
            if ($condition !== null)
            {
                $entry['condition'] = $this->condition($widget, $condition, $ids);
            }

            if (isset($control['responsive'])) $entry['responsive'] = $control['responsive'];
            if (isset($control['states'])) $entry['states'] = $control['states'];
            if (isset($control['linkedFields'])) $entry['linkedFields'] = $control['linkedFields'];

            if ($control['scope'] === 'style' && !in_array($control['type'], ['heading', 'divider', 'html'], true)
                && empty($control['nativeFormat']['block']['rendererOnly']))
            {
                $recipes[$id] = LSD_Controls_Style_Recipe::for_control($control, $this->registry->targets(), 'block');
                $entry['target'] = $recipes[$id]['selectors'];
                if (isset($mapping['legacyCss']))
                {
                    $legacy_control = $control;
                    $legacy_control['css'] = $mapping['legacyCss'];
                    unset($legacy_control['cssByBuilder']);
                    foreach ($legacy_ids as $legacy_id)
                        $legacy_recipes[$id][$legacy_id] = LSD_Controls_Style_Recipe::for_control($legacy_control, $this->registry->targets(), 'block');
                }
            }

            $inspector[] = $entry;
        }

        $positions = [];
        foreach ($inspector as $index => $entry)
        {
            $control = $this->registry->control($widget, $entry['canonicalId']);
            $positions[$entry['canonicalId']] = $control['nativeUi']['block']['order'] ?? (1000 + $index);
        }
        usort($inspector, static function (array $left, array $right) use ($positions): int
        {
            return $positions[$left['canonicalId']] <=> $positions[$right['canonicalId']];
        });

        return ['attributes' => $attributes, 'inspector' => $inspector, 'preservedStyles' => $preserved,
            'recipes' => $recipes, 'legacyRecipes' => $legacy_recipes];
    }

    /**
     * Reuse a matching canonical block control without adding a duplicate Inspector field.
     *
     * @param string $widget
     * @param array $control
     * @return bool
     */
    private function native_alias(string $widget, array $control): bool
    {
        // Compare the alias with its native owner and CSS recipe.
        $native = $control['nativeEquivalents']['block'] ?? null;
        if ($native === null) return false;
        $owner_id = $native['control'] ?? null;
        if ($owner_id === null) return true;
        $owner = $this->registry->control($widget, $owner_id);
        $same_target = !isset($owner['target'], $control['target'])
            || (isset($owner['target'], $control['target'])
                && LSD_Controls_Style::selectors($this->registry->targets(), $owner['target'], 'block')
                    === LSD_Controls_Style::selectors($this->registry->targets(), $control['target'], 'block'));
        $same_recipe = $owner['type'] === $control['type'] && ($owner['css'] ?? null) === ($control['css'] ?? null);
        $property = $control['css']['property'] ?? '';
        $properties = array_column($owner['css']['declarations'] ?? [], 'property');
        $border_piece = $owner['type'] === 'border' && $control['scope'] === 'style'
            && ($native['group'] ?? '') === 'border' && ($property === 'border-width'
                ? !array_diff(['border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width'], $properties)
                : in_array($property, ['border-color', 'border-style'], true) && in_array($property, $properties, true));
        $border_radius = $owner['type'] === 'border' && $control['type'] === 'spacing'
            && ($control['nativeEquivalents']['block']['group'] ?? '') === 'border'
            && !empty($control['css']['declarations'])
            && in_array('radius_top_left', array_column($owner['valueShape'] ?? [], 'id'), true)
            && count(array_filter($control['css']['declarations'] ?? [], static function (array $declaration): bool
            {
                return strpos($declaration['property'], 'border-') !== 0 || strpos($declaration['property'], '-radius') === false;
            })) === 0;
        $owner_mapping = $this->registry->mapping($widget, $owner_id, 'block');
        $renderer_alias = $owner['scope'] === 'content' && $control['scope'] === 'style'
            && $owner['type'] === 'choice' && $control['type'] === 'choice'
            && ($control['nativeFormat']['block']['rendererAlias'] ?? null) === ($owner_mapping['path'][0] ?? null)
            && isset($native['values'])
            && !array_diff(array_keys($owner['options']), array_keys($native['values']))
            && !array_diff(array_values($native['values']), array_keys($control['options']));
        if (!$renderer_alias && ($owner['scope'] !== $control['scope'] || !$same_target
            || (!$same_recipe && !$border_radius && !$border_piece)))
            throw new LogicException('Gutenberg canonical alias has a different editor or CSS recipe: ' . $widget . '/' . $control['id'] . '.');
        return true;
    }

    /**
     * Add canonical Inspector controls to an existing native block definition.
     *
     * @param string $widget
     * @param array $definition
     * @param array $selected
     * @return array
     */
    public function attach(string $widget, array $definition, array $selected = []): array
    {
        $existing = $definition['attributes'] ?? [];
        $generated = $this->generate($widget, $existing, true, $selected);
        $definition['attributes'] = $generated['attributes'];
        $definition['editor'] = is_array($definition['editor'] ?? null) ? $definition['editor'] : [];

        // Keep legacy visibility attributes for rendering while using Gutenberg's native visibility UI.
        $visibility = ['hide_on_desktop', 'hide_on_tablet', 'hide_on_mobile'];
        $definition['editor']['canonicalControls'] = array_values(array_filter($generated['inspector'], static function(array $entry) use ($visibility): bool
        {
            return !in_array($entry['canonicalId'] ?? '', $visibility, true);
        }));
        foreach ($this->registry->get($widget)['ui']['block']['panels'] ?? [] as $scope => $label)
            $definition['editor']['canonicalPanels'][$scope] = LSD_Controls_Labels::text($label);

        $definition['editor']['canonicalRecipes'] = array_diff_key($generated['recipes'], $existing);

        // A migrated block can opt into one scoped server renderer for frontend and preview.
        if (!empty($definition['canonicalStyleAttachment']))
        {
            $attachment = $definition['canonicalStyleAttachment'];
            if ($attachment !== true && $attachment !== 'existing') throw new LogicException('Unknown canonical block style attachment.');
            $renderer = $definition['render_callback'] ?? null;
            if (!is_callable($renderer)) throw new LogicException('Canonical block styling needs a callable render callback.');
            $breakpoints = $definition['canonicalBreakpoints'] ?? [];
            foreach ($generated['recipes'] as $recipe)
            {
                foreach ($recipe['devices'] as $device)
                {
                    if ($device === 'desktop') continue;
                    if (!isset($breakpoints[$device]) || !is_int($breakpoints[$device]) || $breakpoints[$device] <= 0)
                        throw new LogicException('Canonical block styling needs a verified ' . $device . ' breakpoint.');
                }
            }
            $definition['render_callback'] = static function (array $attributes, string $content = '', $block = null) use ($renderer, $generated, $widget, $breakpoints, $attachment): string
            {
                $class = 'lsd-uwcs-' . substr(hash('sha256', $widget . json_encode($attributes, JSON_THROW_ON_ERROR)), 0, 12);
                if ($attachment === 'existing') $attributes['lsdCanonicalClass'] = $class;
                $html = (string) call_user_func($renderer, $attributes, $content, $block);
                $css = self::render_style($generated, $attributes, '.' . $class, $breakpoints);
                if ($attachment === 'existing') return ($css !== '' ? '<style>' . $css . '</style>' : '') . $html;
                return ($css !== '' ? '<style>' . $css . '</style>' : '') . '<div class="' . $class . '">' . $html . '</div>';
            };
            if ($attachment === true) $definition['editor']['canonicalPreview'] = true;
        }

        return $definition;
    }

    /**
     * Render opt-in dynamic-block styles from saved attributes.
     *
     * @param array $generated
     * @param array $attributes
     * @param string $wrapper
     * @param array $breakpoints
     * @return string
     */
    public static function render_style(array $generated, array $attributes, string $wrapper, array $breakpoints = []): string
    {
        $css = '';

        foreach (array_merge($generated['inspector'], $generated['preservedStyles'] ?? []) as $entry)
        {
            $id = $entry['id'];
            if (!isset($generated['recipes'][$id])) continue;
            $saved_id = $id;
            $default = $generated['attributes'][$id]['default'] ?? null;
            $primary_custom = array_key_exists($id, $attributes) && $attributes[$id] !== $default;
            if (!$primary_custom)
            {
                foreach ($entry['legacyIds'] ?? [] as $legacy_id)
                {
                    if (!array_key_exists($legacy_id, $attributes)) continue;
                    if (array_key_exists($id, $attributes) && $attributes[$legacy_id] === $default) continue;
                    $saved_id = $legacy_id;
                    break;
                }
            }
            if (!array_key_exists($saved_id, $attributes) && empty($entry['legacyComponents'])) continue;
            if (isset($entry['condition']))
            {
                $condition = $entry['condition'];
                $sources = [];
                foreach (LSD_Controls_Conditions::dependencies($condition) as $dependency)
                {
                    $source = $attributes[$dependency] ?? null;
                    if (is_array($source) && isset($source['desktop'])) $source = $source['desktop']['normal'] ?? null;
                    $sources[$dependency] = $source;
                }
                if (!LSD_Controls_Conditions::matches($condition, $sources)) continue;
            }

            $recipe = $generated['legacyRecipes'][$id][$saved_id] ?? $generated['recipes'][$id];
            $states = $entry['states'] ?? ['normal'];

            $value = $attributes[$saved_id] ?? [];
            foreach ($entry['legacyComponents'] ?? [] as $field => $component)
            {
                $old = $attributes[$component['id']] ?? null;
                foreach ($entry['responsive'] ?? ['desktop'] as $device)
                {
                    $part = is_array($old) && isset($old[$device]) ? ($old[$device]['normal'] ?? null)
                        : ($device === 'desktop' ? $old : null);
                    if ($part === null || $part === '') continue;
                    if (is_array($part) && isset($part['size'])) $part = (string) $part['size'] . ($part['unit'] ?? 'px');
                    if ($component['unit'] !== '' && is_numeric($part)) $part .= $component['unit'];
                    if (!is_array($value)) $value = [];
                    if (!isset($value[$device]['normal'][$field]) || $value[$device]['normal'][$field] === '')
                        $value[$device]['normal'][$field] = $part;
                }
            }
            if (($entry['component'] ?? '') === 'ToggleControl' && $value === false) continue;

            if (isset($entry['responsive']) || $states !== ['normal'])
            {
                if (!is_array($value)) throw new LogicException('Responsive Gutenberg style needs an object attribute: ' . $id . '.');
                foreach ($entry['responsive'] ?? ['desktop'] as $device)
                {
                    foreach ($states as $state)
                    {
                        $item = $value[$device][$state] ?? null;
                        if ($item === null || $item === '' || (($entry['component'] ?? '') === 'ToggleControl' && $item === false)) continue;
                        $rule = LSD_Controls_Style_Recipe::render($recipe, $item, $wrapper, $state);
                        if ($device === 'desktop') $css .= $rule;
                        else
                        {
                            if (!isset($breakpoints[$device]) || !is_int($breakpoints[$device]) || $breakpoints[$device] <= 0)
                                throw new LogicException('A verified Gutenberg breakpoint is required for ' . $device . '.');
                            $max_width = $device === 'phone' ? $breakpoints[$device] - 1 : $breakpoints[$device];
                            $css .= '@media(max-width:' . $max_width . 'px){' . $rule . '}';
                        }
                    }
                }
            }
            elseif ($value !== '') $css .= LSD_Controls_Style_Recipe::render($recipe, $value, $wrapper);
        }

        // Visibility is a shared advanced preset, applied to the existing block root.
        $visibility = ['hide_on_desktop' => 'desktop', 'hide_on_tablet' => 'tablet', 'hide_on_mobile' => 'phone'];
        foreach ($generated['inspector'] as $entry)
        {
            $device = $visibility[$entry['canonicalId'] ?? ''] ?? null;
            if ($device === null || empty($attributes[$entry['id']])) continue;
            if (!isset($breakpoints['tablet'], $breakpoints['phone'])) throw new LogicException('Canonical visibility needs verified block breakpoints.');
            if ($device === 'desktop') $query = '(min-width:' . ($breakpoints['tablet'] + 1) . 'px)';
            elseif ($device === 'tablet') $query = '(min-width:' . $breakpoints['phone'] . 'px) and (max-width:' . $breakpoints['tablet'] . 'px)';
            else $query = '(max-width:' . ($breakpoints['phone'] - 1) . 'px)';
            $css .= '@media' . $query . '{' . $wrapper . '{display:none!important;}}';
        }

        return $css;
    }

    /**
     * Choose a block attribute shape for the canonical value.
     *
     * @param array $control
     * @return string
     */
    private function attribute_type(array $control): string
    {
        if (($control['nativeFormat']['block']['attributeType'] ?? null) === 'integer'
            && in_array($control['type'], ['choice', 'number'], true)) return 'integer';
        if ($this->stateful($control) || isset($control['valueShape'])) return 'object';
        if ($control['type'] === 'repeater') return 'array';

        switch ($control['type'])
        {
            case 'switch': return 'boolean';
            case 'number': return 'number';
            case 'choice': return !empty($control['multiple']) ? 'array' : 'string';
            case 'text':
            case 'dimension':
            case 'textarea':
            case 'richtext':
            case 'color':
            case 'icon':
            case 'shadow':
            case 'html':
            case 'heading':
            case 'url': return 'string';
        }

        throw new LogicException('No verified Gutenberg attribute codec for ' . $control['type'] . '.');
    }

    /**
     * Choose an Inspector component for the canonical control.
     *
     * @param array $control
     * @return string
     */
    private function component(array $control): string
    {
        if (isset($control['valueShape']))
        {
            $sides = array_column($control['valueShape'], 'id');
            $corners = ['top', 'right', 'bottom', 'left'];
            $has_sides = !array_diff($corners, $sides) && !array_diff($sides, array_merge($corners, ['linked']));
            if ($has_sides && preg_match('/(?:^|_)(?:padding|margin|border_width)(?:_|$)/', $control['id'])) return 'BoxControl';
            if (preg_match('/(?:^|_)radius(?:_|$)/', $control['id'])
                && $has_sides) return 'BorderRadiusControl';
            return 'CompoundControl';
        }
        switch ($control['type'])
        {
            case 'repeater': return 'RepeaterControl';
            case 'html': return 'Notice';
            case 'heading': return 'Heading';
            case 'switch': return 'ToggleControl';
            case 'url':
            case 'icon':
            case 'shadow':
            case 'text': return 'TextControl';
            case 'dimension': return 'UnitControl';
            case 'number': return isset($control['min'], $control['max']) ? 'RangeControl' : 'TextControl';
            case 'choice':
                if (!empty($control['multiple'])) return 'MultiChoiceControl';
                return 'SelectControl';
            case 'color': return 'ColorPicker';
            case 'textarea': return 'TextareaControl';
            case 'richtext': return 'RichText';
        }

        throw new LogicException('No verified Gutenberg Inspector component for ' . $control['type'] . '.');
    }

    /**
     * Identify values stored under device and interaction-state keys.
     *
     * @param array $control
     * @return bool
     */
    private function stateful(array $control): bool
    {
        return isset($control['responsive']) || (isset($control['states']) && $control['states'] !== ['normal']);
    }

    /**
     * Build native Inspector descriptors for compound or repeater subfields.
     *
     * @param string $widget
     * @param string $parent
     * @param array $fields
     * @param bool $runtime_options
     * @return array
     */
    private function fields(string $widget, string $parent, array $fields, bool $runtime_options): array
    {
        if (!$fields) throw new LogicException('Nested control needs a nonempty subfield schema: ' . $widget . '/' . $parent . '.');

        // Build descriptors for each nested Inspector field.
        $descriptors = [];
        foreach ($fields as $field)
        {
            $entry = [
                'id' => $field['id'], 'label' => LSD_Controls_Labels::text($field['label']),
                'component' => $this->component($field),
            ];
            if (isset($field['default'])) $entry['default'] = $field['default'];
            foreach (['min', 'max', 'step'] as $limit) if (isset($field[$limit])) $entry[$limit] = $field[$limit];
            if (isset($field['units'])) $entry['units'] = $field['units'];
            if (isset($field['condition'])) $entry['condition'] = $field['condition'];
            if ($field['type'] === 'number') $entry['number'] = true;
            if ($field['type'] === 'choice')
            {
                if (isset($field['optionsProvider']) && !$runtime_options) $entry['optionsProvider'] = $field['optionsProvider'];
                else $entry['options'] = $this->registry->field_options($widget, $parent . '.' . $field['id'], $field, ['builder' => 'block']);
            }
            if (isset($field['valueShape']) || $field['type'] === 'repeater')
                $entry['fields'] = $this->fields($widget, $parent . '.' . $field['id'], $field['valueShape'] ?? ($field['fields'] ?? []), $runtime_options);
            $descriptors[] = $entry;
        }

        return $descriptors;
    }

    /**
     * Translate dependencies in a nested condition to block attribute IDs.
     *
     * @param string $widget
     * @param array $rule
     * @param array $ids
     * @return array
     */
    private function condition(string $widget, array $rule, array $ids): array
    {
        // Resolve direct dependencies to saved block attribute IDs.
        if (isset($rule['control']))
        {
            $dependency = $rule['control'];
            if (!isset($ids[$dependency]))
            {
                $alias = $this->registry->control($widget, $dependency)['nativeEquivalents']['block']['control'] ?? null;
                if ($alias && isset($ids[$alias])) $dependency = $alias;
            }
            if (!isset($ids[$dependency])) throw new LogicException('Gutenberg condition dependency is unavailable: ' . $dependency . '.');
            $control = $this->registry->control($widget, $dependency);
            $mapping = $this->registry->mapping($widget, $dependency, 'block');
            if ($mapping === null) $mapping = LSD_Controls_Mapping::for_control($widget, $control, 'block');
            if (isset($mapping['boolean'], $rule['value']))
            {
                $encode = static function ($value) use ($mapping)
                {
                    return is_bool($value) ? $mapping['boolean'][$value ? 'true' : 'false'] : $value;
                };
                $rule['value'] = is_array($rule['value']) ? array_map($encode, $rule['value']) : $encode($rule['value']);
            }
            $rule['control'] = $ids[$dependency];
            return $rule;
        }

        // Translate nested conditions recursively.
        if (isset($rule['not'])) $rule['not'] = $this->condition($widget, $rule['not'], $ids);
        foreach (['all', 'any'] as $group)
        {
            if (!isset($rule[$group])) continue;
            foreach ($rule[$group] as $index => $child) $rule[$group][$index] = $this->condition($widget, $child, $ids);
        }
        return $rule;
    }
}
