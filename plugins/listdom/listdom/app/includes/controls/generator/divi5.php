<?php

/** Builds an opt-in Divi 5 module overlay without replacing native metadata. */
class LSD_Controls_Generator_Divi5
{
    private LSD_Controls_Registry $registry;
    private LSD_Controls_Adapter_Divi5 $adapter;

    /**
     * Connect the catalog to the Divi 5 adapter.
     *
     * @param LSD_Controls_Registry $registry
     */
    public function __construct(LSD_Controls_Registry $registry)
    {
        $this->registry = $registry;
        $this->adapter = new LSD_Controls_Adapter_Divi5($registry);
    }

    /** Add conversion paths for controls newly registered in Divi 4. */
    public function conversion(string $widget, array $outline): array
    {
        $divi4 = new LSD_Controls_Adapter_Divi4($this->registry);
        $ids = array_intersect($divi4->registration_ids($widget), $this->adapter->registration_ids($widget));
        foreach ($ids as $id)
        {
            $control = $this->registry->control($widget, $id);
            if (in_array($control['type'], ['heading', 'divider', 'html'], true)
                || $this->registry->mapping($widget, $id, 'divi4') !== null) continue;

            $source = LSD_Controls_Mapping::for_control($widget, $control, 'divi4')['ids'][0];
            $mapping = $this->registry->mapping($widget, $id, 'divi5')
                ?? LSD_Controls_Mapping::for_control($widget, $control, 'divi5');
            // Divi expands * to both viewport and state (desktop.value).
            $path = array_slice($mapping['path'], 0, -2);
            $path[] = '*';
            $outline['module'][$source] = implode('.', $path);
            if ($control['type'] === 'choice' && !empty($control['multiple']))
                $outline['valueExpansionFunctionMap'][$source] = 'LSDPACDIV\\Divi5\\ModuleServices::checkboxes';
            // Both JSON-row textareas store the same serialized rows; copy them intact.
            if ($control['type'] === 'spacing'
                || ($control['type'] === 'dimension' && isset($control['valueShape'])
                    && count($control['valueShape']) === 4))
                $outline['valueExpansionFunctionMap'][$source] = 'convertSpacing';
        }

        return $outline;
    }

    /**
     * Add new controls to a native manifest without replacing legacy fields.
     *
     * @param string $widget
     * @param string $source
     * @param ?array $selected
     * @return array
     */
    public function generate(string $widget, string $source, ?array $selected = null): array
    {
        $known = array_column($this->registry->get($widget)['controls'], 'id');
        if ($selected !== null && array_diff($selected, $known))
            throw new InvalidArgumentException('Unknown selected control for ' . $widget . '.');
        $manifest = json_decode($source, false, 512, JSON_THROW_ON_ERROR);

        if (!is_object($manifest) || !isset($manifest->name, $manifest->attributes->module->settings->advanced)
            || !is_object($manifest->attributes->module->settings->advanced)
            || !isset($manifest->attributes->module->default->advanced)
            || !is_object($manifest->attributes->module->default->advanced))
            throw new InvalidArgumentException('Divi 5 module metadata requires object-shaped module settings and defaults.');

        $slug = str_replace('_', '-', $widget);
        if (!in_array($manifest->name, ['listdom/' . $slug, 'listdom-divi/' . $slug], true))
            throw new InvalidArgumentException('Divi 5 module identity does not match the canonical widget.');

        // Verify every historical field is present before adding new metadata.
        $advanced = $manifest->attributes->module->settings->advanced;
        $defaults = $manifest->attributes->module->default->advanced;

        // Append only controls that lack a historical native mapping.
        // The optional selection is retained for validation of older callers, not as a filter.
        $generated_ids = $this->adapter->registration_ids($widget, $selected ?? []);
        $compiled = $this->adapter->compile($widget, true, $generated_ids);
        if (!isset($manifest->settings)) $manifest->settings = new stdClass();
        if (!isset($manifest->settings->groups)) $manifest->settings->groups = new stdClass();
        if (!is_object($manifest->settings->groups)) throw new InvalidArgumentException('Divi 5 module groups must remain a JSON object.');

        $groups = $manifest->settings->groups;

        $this->update_historical($widget, $advanced, $defaults, $groups);

        // Remove only obsolete fields previously created by this generator.
        if ($selected === null) $this->prune_fields($widget, $known, $generated_ids, $manifest);

        $recipes = $this->add_fields($widget, $compiled, $advanced, $defaults, $groups);

        // Move native design fields out of unused generic groups.
        $this->consolidate_generic_groups($groups, $manifest->attributes, $advanced);

        // Placement can move an existing generated ID into a native group.
        $this->prune_groups($groups, $manifest->attributes);
        // Keep historical Listdom sections before native Divi sections.
        foreach ($groups as $slug => $group)
        {
            if (strpos((string) $slug, 'lsdUwcs') !== 0
                && strpos((string) $slug, 'designListdom') !== 0
                && strpos((string) $slug, 'contentListdom') !== 0) continue;
            if ($group->priority >= 0) $group->priority = -1;
            $label = $group->component->props->groupLabel ?? '';
            if (strpos($label, 'Listdom ') === 0) $group->component->props->groupLabel = substr($label, 8);
        }

        return ['manifest' => $manifest, 'recipes' => $recipes];
    }

    /**
     * Update historical native fields while retaining their saved IDs.
     *
     * @param string $widget Canonical widget ID.
     * @param object $advanced Native advanced fields.
     * @param object $defaults Native field defaults.
     * @param object $groups Native UI groups.
     * @return void
     */
    private function update_historical(string $widget, object $advanced, object $defaults, object $groups): void
    {
        // Refresh metadata on fields already present in the native manifest.
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            if (!$this->registry->control_available($widget, $control['id'], 'divi5')) continue;
            $historical = $this->registry->mapping($widget, $control['id'], 'divi5');
            if ($historical === null) continue;
            if (isset($historical['legacyComponents'])) continue;
            $id = $historical['ids'][0];
            if (!property_exists($advanced, $id))
                throw new LogicException('Existing Divi 5 control is absent from the native manifest: ' . $id . '.');
            $item = $advanced->{$id}->item ?? null;
            if (!is_object($item)) throw new LogicException('Divi 5 historical field has no native item: ' . $id . '.');
            if (isset($item->canonicalControl) && $item->canonicalControl !== $control['id']
                && $item->canonicalControl !== ($historical['legacyCanonicalId'] ?? null))
                throw new LogicException('Divi 5 historical field maps to another canonical control: ' . $id . '.');
            $item->canonicalControl = $control['id'];
            $item->groupSlug = $this->group_for($widget, $control, $groups);
            $native_control = LSD_Controls_Adapter::native_control($control, $historical);
            $item->label = LSD_Controls_Labels::text(['domain' => 'listdom-divi'] + $native_control['label']);
            if (isset($native_control['description'])) $item->description = LSD_Controls_Labels::text($native_control['description']);
            if (isset($native_control['optionsProvider'])) $item->optionsProvider = $native_control['optionsProvider'];
            elseif ($native_control['type'] === 'choice')
            {
                unset($item->optionsProvider);
                $choices = new stdClass();
                foreach ($this->registry->mapped_options($widget, $native_control, 'divi5', $historical) as $value => $label)
                    $choices->{(string) $value} = (object) ['label' => $label];
                if (!isset($item->component->props) || !is_object($item->component->props))
                    $item->component->props = new stdClass();
                $item->component->props->options = $choices;
            }

            // Preserve the native saved default encoding.
            $value = $this->adapter->settings()->read($widget, 'divi5', [])[$control['id']]['value'];
            if ($value !== null)
            {
                if ($native_control['type'] === 'switch' && isset($historical['boolean']))
                {
                    $value = array_key_exists(0, $historical['defaults'] ?? [])
                        ? $historical['defaults'][0] : $historical['boolean'][$value ? 'true' : 'false'];
                }
                elseif (isset($historical['values']) && is_scalar($value))
                    $value = $historical['values'][$value] ?? $value;
                $defaults->{$id} = (object) ['desktop' => (object) ['value' => $value]];
            }
        }
    }

    /**
     * Remove obsolete generated fields while retaining saved compatibility CSS.
     *
     * @param string $widget Canonical widget ID.
     * @param array $known Canonical control IDs.
     * @param array $generated_ids Current generated control IDs.
     * @param object $manifest Module manifest.
     * @return void
     */
    private function prune_fields(string $widget, array $known, array $generated_ids, object $manifest): void
    {
        // Remove obsolete generated fields while retaining compatibility styles.
        $advanced = $manifest->attributes->module->settings->advanced;
        $defaults = $manifest->attributes->module->default->advanced;
        $legacy_ids = [];
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            $mapping = $this->registry->mapping($widget, $control['id'], 'divi5');
            foreach ($mapping['legacyPaths'] ?? [] as $path)
            {
                if (count($path) !== 5 || $path[0] !== 'module' || $path[1] !== 'advanced')
                    throw new LogicException('Invalid legacy Divi 5 attribute path.');
                if (!property_exists($advanced, $path[2]))
                    throw new LogicException('Legacy Divi 5 attribute is absent from the native manifest: ' . $path[2] . '.');
                $legacy_ids[$path[2]] = $control['id'];
            }
            foreach ($mapping['legacyComponents'] ?? [] as $component)
            {
                $path = $component['path'];
                if (count($path) !== 5 || $path[0] !== 'module' || $path[1] !== 'advanced'
                    || !property_exists($advanced, $path[2]))
                    throw new LogicException('Legacy Divi 5 component is absent from the native manifest: ' . $control['id'] . '.');
                $legacy_ids[$path[2]] = $control['id'];
            }
        }
        foreach ($advanced as $id => $field)
        {
            $item = $field->item ?? null;
            if (strpos((string) $id, 'lsd_uwcs_' . $widget . '_') !== 0
                || !is_object($item)) continue;
            if (isset($legacy_ids[$id]))
            {
                $item->hiddenCompat = true;
                if (is_string($legacy_ids[$id])) $item->canonicalControl = $legacy_ids[$id];
                $item->groupSlug = $this->group_for($widget, $this->registry->control($widget, $item->canonicalControl),
                    $manifest->settings->groups);
                continue;
            }
            if (strpos((string) ($item->groupSlug ?? ''), 'lsdUwcs') !== 0) continue;
            if (in_array($item->canonicalControl ?? '', $generated_ids, true)) continue;
            $control = in_array($item->canonicalControl ?? '', $known, true)
                ? $this->registry->control($widget, $item->canonicalControl) : null;
            if ($control !== null && !empty($control['nativeEquivalents']['divi5']['preserveCss']))
            {
                $item->hiddenCompat = true;
                $item->groupSlug = $this->group_for($widget, $control, $manifest->settings->groups);
                continue;
            }
            unset($advanced->{$id}, $defaults->{$id});
        }

        $this->prune_groups($manifest->settings->groups, $manifest->attributes);
    }

    /**
     * Remove empty groups created by the canonical generator.
     *
     * @param object $groups Module UI groups.
     * @param object $attributes Module attributes.
     * @return void
     */
    private function prune_groups(object $groups, object $attributes): void
    {
        foreach ($groups as $slug => $group)
        {
            if (strpos((string) $slug, 'lsdUwcs') !== 0
                && strpos((string) $slug, 'designListdom') !== 0
                && strpos((string) $slug, 'contentListdom') !== 0) continue;
            if (!$this->group_used($attributes, $slug)) unset($groups->{$slug});
        }
    }

    /** Check every module attribute before removing an old UI group. */
    private function group_used($fields, string $slug): bool
    {
        if (!is_object($fields) && !is_array($fields)) return false;
        foreach ($fields as $key => $value)
        {
            if ($key === 'groupSlug' && $value === $slug) return true;
            if ($this->group_used($value, $slug)) return true;
        }
        return false;
    }

    /** Keep native design fields beside their matching canonical components. */
    private function consolidate_generic_groups(object $groups, object $attributes, object $advanced): void
    {
        $by_label = [];
        foreach ($groups as $slug => $group)
        {
            if (($group->panel ?? '') !== 'design') continue;
            $label = $group->component->props->groupLabel ?? '';
            if ($label !== '') $by_label[$label] = $slug;
        }

        $aliases = [
            'Action Button' => 'Button Details', 'Social Icons' => 'Sub Icons',
            'Network Button' => 'Network Buttons', 'Current Item' => 'Current',
            'Home Text' => 'Home', 'Taxonomy Term' => 'Taxonomy',
            'Question' => 'Questions', 'Answer' => 'Answers',
            'Item' => 'Items', 'Icon' => 'Icons', 'Label' => 'Labels',
            'Value' => 'Values', 'Table' => 'Table Layout',
            'Heading' => 'Headings', 'Wrapper' => 'Box',
        ];

        foreach ($groups as $slug => $group)
        {
            if (strpos((string) $slug, 'Listdom') === false
                || ($group->panel ?? '') !== 'design') continue;
            $label = $group->component->props->groupLabel ?? '';
            $target = $aliases[$label] ?? (in_array($label, ['Style', 'Layout', 'Text', 'Button', 'Title', 'Module'], true)
                ? 'General' : null);
            if ($target === null || !isset($by_label[$target]) || $by_label[$target] === $slug) continue;
            foreach ($advanced as $field)
            {
                if (($field->item->groupSlug ?? null) === $slug && isset($field->item->canonicalControl)) continue 2;
            }
            $this->move_group($attributes, $slug, $by_label[$target]);
        }
    }

    /** Change editor placement without changing a native attribute or its saved value. */
    private function move_group($fields, string $from, string $to): void
    {
        if (!is_object($fields) && !is_array($fields)) return;
        foreach ($fields as $key => $value)
        {
            if (is_object($fields) && $key === 'groupSlug' && $value === $from)
            {
                $fields->{$key} = $to;
                continue;
            }
            $this->move_group($value, $from, $to);
        }
    }

    /** Reuse a component group shared with the other Listdom editors. */
    private function group_for(string $widget, array $control, object $groups): string
    {
        $native = $control['nativeUi']['divi5']['group'] ?? null;

        // Use the shared component placement for historical and generated fields.
        $definition = $this->registry->get($widget);
        if ($control['scope'] === 'content')
            [$component, $label, $order] = LSD_Controls_Adapter::content_group($widget, $control, $definition);
        elseif ($control['scope'] === 'style')
            [$component, $label, $order] = LSD_Controls_Adapter::divi_style_group($widget, $control, $definition, 'divi5');
        else
        {
            if ($native !== null && property_exists($groups, $native)) return $native;
            [$component, $label, $order] = ['lsd_uwcs_advanced', ['text' => 'Advanced'], 1000];
        }

        $panel = $control['scope'] === 'style' ? 'design' : $control['scope'];
        $title = $label['text'];
        // Keep component order while placing canonical groups ahead of native groups.
        $priority = min($order, 1000) - 1001;
        foreach ($groups as $slug => $group)
        {
            if (($group->panel ?? '') !== $panel
                || (strpos((string) $slug, 'Listdom') === false && strpos((string) $slug, 'lsdUwcs') !== 0)) continue;
            if (preg_replace('/^Listdom /', '', $group->component->props->groupLabel ?? '') !== $title) continue;
            $group->component->props->groupLabel = $title;
            $group->priority = $priority;
            return $slug;
        }

        $name = $title === 'Content' || $title === 'Advanced' ? ''
            : str_replace(' ', '', ucwords(str_replace('_', ' ', substr($component, strlen('lsd_uwcs_')))));
        $slug = 'lsdUwcs' . ucfirst($control['scope']) . $name;
        if (!property_exists($groups, $slug))
            $groups->{$slug} = (object) [
                'panel' => $panel,
                'priority' => $priority,
                'groupName' => $slug,
                'multiElements' => true,
                'component' => (object) [
                    'name' => 'divi/composite',
                    'props' => (object) ['groupLabel' => $title],
                ],
            ];
        else
        {
            $groups->{$slug}->component->props->groupLabel = $title;
            $groups->{$slug}->priority = $priority;
        }
        return $slug;
    }

    /**
     * Add generated controls and their CSS recipes to the native manifest.
     *
     * @param string $widget Canonical widget ID.
     * @param array $compiled Generated native control sections.
     * @param object $advanced Native advanced fields.
     * @param object $defaults Native field defaults.
     * @param object $groups Module UI groups.
     * @return array Generated CSS recipes by native field ID.
     */
    private function add_fields(string $widget, array $compiled, object $advanced, object $defaults, object $groups): array
    {
        // Update existing fields or add canonical fields and groups.
        $recipes = [];
        foreach ($compiled['sections'] as $entries)
        {
            foreach ($this->adapter->ui_ordered($widget, $entries) as $entry)
            {
                $id = $entry['nativeId'];
                $entry['field']['item']['groupSlug'] = $this->group_for($widget,
                    $this->registry->control($widget, $entry['canonicalId']), $groups);
                if (property_exists($advanced, $id))
                {
                    $current = $advanced->{$id}->item ?? null;
                    if (!is_object($current) || ($current->canonicalControl ?? '') !== $entry['canonicalId']
                        || ($current->attrName ?? '') !== $entry['field']['item']['attrName'])
                        throw new LogicException('Generated Divi 5 ID collides with native metadata: ' . $id . '.');
                    $advanced->{$id} = json_decode(json_encode($entry['field'], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
                    if ($entry['default'] !== null) $defaults->{$id} = (object) ['desktop' => (object) ['value' => $entry['default']]];
                    if ($entry['recipe'] !== null) $recipes[$id] = $entry['recipe'];
                    continue;
                }
                $advanced->{$id} = json_decode(json_encode($entry['field'], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
                if ($entry['default'] !== null) $defaults->{$id} = (object) ['desktop' => (object) ['value' => $entry['default']]];
                if ($entry['recipe'] !== null) $recipes[$id] = $entry['recipe'];
            }
        }

        return $recipes;
    }

    /**
     * Resolve canonical recipes for historical fields kept in a native manifest.
     *
     * @param string $widget
     * @param array $selected
     * @return array
     */
    public function native_recipes(string $widget, array $selected = []): array
    {
        // Select historical style fields when no explicit list is supplied.
        $recipes = [];
        if (!$selected)
        {
            foreach ($this->registry->get($widget)['controls'] as $control)
            {
                if ($control['scope'] !== 'style' || isset($control['valueShape']) || empty($control['target']) || empty($control['css'])) continue;
                if ($this->registry->mapping($widget, $control['id'], 'divi5') !== null
                    || !empty($control['nativeEquivalents']['divi5']['preserveCss'])) $selected[] = $control['id'];
            }
        }

        // Resolve the saved field ID for each recipe.
        foreach ($selected as $id)
        {
            $control = $this->registry->control($widget, $id);
            $historical = $this->registry->mapping($widget, $id, 'divi5');
            if ($control['scope'] !== 'style' || ($historical === null
                && empty($control['nativeEquivalents']['divi5']['preserveCss'])))
                throw new LogicException('Divi 5 native recipe needs a saved style field: ' . $widget . '/' . $id . '.');
            $mapping = $historical ?? LSD_Controls_Mapping::for_control($widget, $control, 'divi5');
            $recipes[$mapping['ids'][0]] = LSD_Controls_Style_Recipe::for_control($control, $this->registry->targets(), 'divi5');
        }

        // Retain hidden saved attributes with their original CSS declarations.
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            $mapping = $this->registry->mapping($widget, $control['id'], 'divi5');
            if (!isset($mapping['legacyCss'])) continue;
            $legacy_control = $control;
            $legacy_control['css'] = $mapping['legacyCss'];
            unset($legacy_control['cssByBuilder']);
            foreach ($mapping['legacyPaths'] as $path)
            {
                $recipe = LSD_Controls_Style_Recipe::for_control($legacy_control, $this->registry->targets(), 'divi5');
                $recipe['legacyOwner'] = $mapping['ids'][0];
                $recipes[$path[2]] = $recipe;
            }
        }

        // Retain scalar recipes for historical fields merged into a compound owner.
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            $mapping = $this->registry->mapping($widget, $control['id'], 'divi5');
            foreach ($mapping['legacyComponents'] ?? [] as $field => $component)
            {
                $property = null;
                foreach ($control['css']['declarations'] as $declaration)
                    if ($declaration['value'] === '{{VALUE.' . $field . '}}') $property = $declaration['property'];
                if ($property === null) throw new LogicException('Legacy Divi 5 component has no CSS property: ' . $widget . '/' . $field . '.');
                $legacy = $control;
                unset($legacy['valueShape'], $legacy['cssByBuilder']);
                $legacy['type'] = $component['type'];
                $legacy['css'] = ['property' => $property, 'value' => '{{VALUE}} !important'];
                if (empty($component['responsive'])) unset($legacy['responsive']);
                $recipes[$component['path'][2]] = LSD_Controls_Style_Recipe::for_control($legacy, $this->registry->targets(), 'divi5');
            }
        }

        return $recipes;
    }
}
