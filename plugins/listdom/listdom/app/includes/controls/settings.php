<?php

class LSD_Controls_Settings
{
    private LSD_Controls_Registry $registry;
    private $new_mapping;

    /**
     * Use catalog mappings, with an optional mapper for new controls.
     *
     * @param LSD_Controls_Registry $registry
     * @param ?callable $new_mapping
     */
    public function __construct(LSD_Controls_Registry $registry, ?callable $new_mapping = null)
    {
        $this->registry = $registry;
        $this->new_mapping = $new_mapping;
    }

    /**
     * Decode saved settings while preserving presence and responsive values.
     *
     * @param string $widget
     * @param string $builder
     * @param array $saved
     * @return array
     */
    public function read(string $widget, string $builder, array $saved): array
    {
        $values = [];
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            $id = $control['id'];
            $mapping = $this->mapping($widget, $control, $builder);
            if (!$mapping)
            {
                $values[$id] = ['presence' => 'unsupported', 'value' => null];
                continue;
            }

            // Read a removed control's saved path when the surviving field is unset.
            $entry = $this->read_path($saved, $mapping['path'], $mapping);
            $entry = $this->read_divi4_sides($entry, $control, $builder);
            $source_path = $mapping['path'];
            $default = $this->default_value($mapping, $control);
            if ($default !== null) $default = $this->decode($default, $mapping);
            $default = $this->read_divi4_sides(['value' => $default], $control, $builder)['value'];

            // Keep historical builder defaults for saved controls; share Elementor defaults with new controls.
            if ($builder !== 'elementor' && !isset($mapping['defaults']))
            {
                $elementor_mapping = $this->mapping($widget, $control, 'elementor');
                if ($elementor_mapping)
                {
                    $elementor_default = $this->default_value($elementor_mapping, $control);
                    if (is_scalar($elementor_default)) $default = $this->decode($elementor_default, $elementor_mapping);
                    elseif (is_array($elementor_default) && isset($elementor_default['size'], $elementor_default['unit'])
                        && is_numeric($elementor_default['size']))
                    {
                        if ($control['type'] === 'number' || strpos($control['css']['value'] ?? '', '{{VALUE}}px') !== false)
                            $default = $elementor_default['size'];
                        elseif ($control['type'] === 'dimension' && ($control['css']['property'] ?? '') !== 'transform')
                            $default = $elementor_default['size'] . $elementor_default['unit'];
                    }
                    elseif (is_array($elementor_default)
                        && isset($elementor_default['top'], $elementor_default['right'],
                            $elementor_default['bottom'], $elementor_default['left'], $elementor_default['unit'])
                        && in_array($control['type'], ['spacing', 'dimension'], true))
                    {
                        $sides = [];
                        foreach (['top', 'right', 'bottom', 'left'] as $side)
                            $sides[$side] = $elementor_default[$side] . $elementor_default['unit'];
                        $default = $control['type'] === 'dimension' && !isset($control['valueShape'])
                            && ($control['css']['property'] ?? '') === 'border-radius'
                            ? (count(array_unique($sides)) === 1 ? $sides['top'] : implode(' ', array_values($sides)))
                            : $sides;
                    }
                    elseif ($control['type'] === 'choice' && !empty($control['multiple'])
                        && is_array($elementor_default) && array_values($elementor_default) === $elementor_default)
                        $default = $elementor_default;
                    elseif (in_array($builder, ['lsdtb', 'block'], true) && $control['type'] === 'icon'
                        && is_array($elementor_default) && is_string($elementor_default['value'] ?? null))
                        $default = $elementor_default['value'];
                }
            }

            // Compare desktop values before selecting a historical saved path.
            if ($builder === 'lsdtb' && isset($control['responsive']))
                $entry = $this->desktop_entry($saved, $source_path, $mapping, $entry);

            // An explicitly cleared current field must not revive an older alias.
            if ($entry['presence'] !== 'empty' && !$this->customized($entry, $default))
            {
                $fallback = null;
                foreach ($mapping['legacyPaths'] ?? [] as $path)
                {
                    $legacy = $this->read_path($saved, $path, $mapping);
                    $legacy = $this->read_divi4_sides($legacy, $control, $builder);
                    if ($builder === 'lsdtb' && isset($control['responsive']))
                        $legacy = $this->desktop_entry($saved, $path, $mapping, $legacy);
                    if ($legacy['presence'] === 'unset') continue;
                    if ($fallback === null || $this->customized($legacy, $default)) $fallback = [$legacy, $path];
                    if ($this->customized($legacy, $default)) break;
                }
                if ($fallback !== null && ($entry['presence'] === 'unset' || $this->customized($fallback[0], $default)))
                {
                    [$entry, $source_path] = $fallback;
                    $entry['origin'] = 'legacy';
                    $entry['legacyPath'] = $source_path;
                }
            }

            $native_visibility = $control['nativeEquivalents'][$builder] ?? [];
            if ($builder === 'elementor' && ($native_visibility['group'] ?? '') === 'responsive_visibility')
            {
                if ($entry['presence'] === 'unset')
                {
                    $legacy = $this->read_path($saved, $native_visibility['legacyPath'], [
                        'boolean' => LSD_Controls_Mapping::boolean('elementor'),
                    ]);
                    if ($legacy['presence'] !== 'unset')
                    {
                        $entry = $legacy;
                        $entry['origin'] = 'legacy';
                    }
                }
                if (!isset($entry['origin'])) $entry['origin'] = 'native';
            }

            // Keep the original presence even when a builder default supplies the effective value.
            if ($entry['presence'] === 'unset')
            {
                if ($default !== null) $entry['value'] = $default;
            }
            elseif ($entry['presence'] === 'empty' && $builder === 'lsdtb')
            {
                if ($default !== null) $entry['value'] = $default;
            }

            // Read only breakpoint paths verified for this builder.
            if (isset($control['responsive']))
            {
                $entry['devices'] = [];
                foreach (['tablet', 'phone'] as $device)
                {
                    $path = $this->device_path($mapping, $builder, $device);
                    $responsive = $path === null
                        ? ['presence' => 'unsupported', 'value' => null]
                        : $this->read_path($saved, $path, $mapping);
                    $responsive = $this->read_divi4_sides($responsive, $control, $builder);
                    if ($responsive['presence'] !== 'empty' && !$this->customized($responsive, $default))
                    {
                        $fallback = null;
                        foreach ($mapping['legacyPaths'] ?? [] as $legacy_path)
                        {
                            $legacy_mapping = ['path' => $legacy_path] + $mapping;
                            $path = $this->device_path($legacy_mapping, $builder, $device);
                            if ($path === null) continue;
                            $legacy = $this->read_path($saved, $path, $mapping);
                            $legacy = $this->read_divi4_sides($legacy, $control, $builder);
                            if ($legacy['presence'] === 'unset') continue;
                            if ($fallback === null || $this->customized($legacy, $default)) $fallback = [$legacy, $legacy_path];
                            if ($this->customized($legacy, $default)) break;
                        }
                        if ($fallback !== null && ($responsive['presence'] === 'unset' || $this->customized($fallback[0], $default)))
                        {
                            [$responsive, $legacy_path] = $fallback;
                            $responsive['origin'] = 'legacy';
                            $responsive['legacyPath'] = $legacy_path;
                        }
                    }
                    $entry['devices'][$device] = $responsive;
                }
            }
            if (isset($mapping['legacyComponents']))
                $entry = $this->legacy_components($entry, $mapping, $builder, $saved, $control);
            if ($control['type'] === 'repeater' && !empty($control['fields']))
            {
                if ($builder === 'divi4' && ($control['nativeFormat']['divi4']['codec'] ?? '') === 'field_label_rows'
                    && is_string($entry['value'])) $entry['value'] = $this->field_label_rows($entry['value'], $control['fields']);
                if (in_array($builder, ['divi4', 'divi5'], true)
                    && ($control['nativeFormat'][$builder]['codec'] ?? '') === 'json_rows' && is_string($entry['value']))
                {
                    // Legacy Divi shortcodes escape JSON brackets before conversion.
                    $rows = json_decode(str_replace(['&#91;', '&#93;'], ['[', ']'], $entry['value']), true);
                    if (is_array($rows)) $entry['value'] = $rows;
                }
                if (is_array($entry['value'])) $entry['value'] = $this->repeater_rows($entry['value'], $control['fields'], $builder, false);
                foreach ($entry['devices'] ?? [] as $device => $value)
                {
                    if (is_array($value['value'])) $entry['devices'][$device]['value'] = $this->repeater_rows($value['value'], $control['fields'], $builder, false);
                }
            }
            // Divi 4 stores multiple checkboxes as positional on/off flags.
            if ($builder === 'divi4' && $control['type'] === 'choice' && !empty($control['multiple'])
                && is_string($entry['value']) && preg_match('/^(?:on|off)(?:\|(?:on|off))*$/', $entry['value']))
            {
                $options = array_keys($this->registry->mapped_options($widget, $control, $builder, $mapping));
                $selected = [];
                foreach (explode('|', $entry['value']) as $index => $flag)
                    if ($flag === 'on' && isset($options[$index])) $selected[] = $options[$index];
                $entry['value'] = $selected;
            }
            $values[$id] = $entry;
        }

        // A native editor shared by two canonical names has one saved value.
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            $alias = $control['nativeEquivalents'][$builder] ?? null;
            if (($alias['group'] ?? '') !== 'control' || !isset($alias['control'], $values[$alias['control']])) continue;
            $entry = $values[$alias['control']];
            if (isset($alias['values']) && is_scalar($entry['value'] ?? null)
                && isset($alias['values'][$entry['value']]))
                $entry['value'] = $alias['values'][$entry['value']];
            foreach ($entry['devices'] ?? [] as $device => $responsive)
            {
                if (isset($alias['values']) && is_scalar($responsive['value'] ?? null)
                    && isset($alias['values'][$responsive['value']]))
                    $entry['devices'][$device]['value'] = $alias['values'][$responsive['value']];
            }
            $values[$control['id']] = $entry;
        }
        return $values;
    }

    /** Decode Divi's four saved sides for canonical style recipes. */
    private function read_divi4_sides(array $entry, array $control, string $builder): array
    {
        if ($builder !== 'divi4' || !in_array($control['type'], ['spacing', 'dimension'], true)
            || !is_string($entry['value'] ?? null)) return $entry;

        $parts = explode('|', $entry['value']);
        if (count($parts) !== 4) return $entry;

        $entry['value'] = array_combine(['top', 'right', 'bottom', 'left'], $parts);
        return $entry;
    }

    /** Encode canonical sides for Divi's existing padding editor. */
    private function write_divi4_sides(array $entry, array $control, string $builder): array
    {
        if ($builder !== 'divi4' || !in_array($control['type'], ['spacing', 'dimension'], true)
            || !is_array($entry['value'] ?? null)
            || !isset($entry['value']['top'], $entry['value']['right'],
                $entry['value']['bottom'], $entry['value']['left'])) return $entry;

        $entry['value'] = implode('|', [$entry['value']['top'], $entry['value']['right'],
            $entry['value']['bottom'], $entry['value']['left']]);
        return $entry;
    }

    /** Merge historical style fields into their surviving compound value. */
    private function legacy_components(array $entry, array $mapping, string $builder, array $saved, array $control): array
    {
        // Keep explicitly customized compound subfields ahead of legacy values.
        foreach ($mapping['legacyComponents'] as $field => $component)
        {
            foreach (['desktop', 'tablet', 'phone'] as $device)
            {
                if ($device !== 'desktop' && !isset($control['responsive'])) continue;
                $value = null;
                foreach (array_merge([$component['path']], $component['legacyPaths'] ?? []) as $source_path)
                {
                    $path = isset($component['sourceKey']) || $device === 'desktop'
                        ? $source_path : $this->device_path(['path' => $source_path], $builder, $device);
                    if ($path === null) continue;
                    $legacy = $this->read_path($saved, $path, []);
                    if ($legacy['presence'] !== 'explicit') continue;
                    $value = $legacy['value'];
                    if (isset($component['sourceKey']))
                    {
                        if ($this->is_responsive((array) $value)) $value = $value[$device === 'phone' ? 'mobile' : $device] ?? null;
                        elseif ($device !== 'desktop') $value = null;
                        $value = is_array($value) ? ($value[$component['sourceKey']] ?? null) : null;
                    }
                    if ($value !== null && $value !== '') break;
                }
                if ($builder === 'block' && is_array($value)) $value = $value[$device]['normal'] ?? null;
                if ($value === null || $value === '') continue;
                if (is_array($value) && isset($value['size'])) $value = (string) $value['size'] . ($value['unit'] ?? 'px');
                if (isset($component['unit']) && is_numeric($value)) $value = $value . $component['unit'];

                if ($builder === 'block')
                {
                    if (!is_array($entry['value'])) $entry['value'] = [];
                    $current = $entry['value'][$device]['normal'][$field] ?? null;
                    if ($current === null || $current === '') $entry['value'][$device]['normal'][$field] = $value;
                }
                else
                {
                    $part = $device === 'desktop' ? $entry : ($entry['devices'][$device] ?? ['presence' => 'unset', 'value' => null]);
                    if (!is_array($part['value'])) $part['value'] = [];
                    if (!isset($part['value'][$field]) || $part['value'][$field] === '') $part['value'][$field] = $value;
                    $part['presence'] = 'explicit';
                    if ($device === 'desktop') $entry = $part;
                    else $entry['devices'][$device] = $part;
                }
                $entry['presence'] = 'explicit';
                $entry['origin'] = 'legacy-components';
            }
        }

        return $entry;
    }

    /** Identify an explicitly saved value that differs from the builder default. */
    private function customized(array $entry, $default): bool
    {
        return $entry['presence'] === 'explicit' && $entry['value'] !== $default;
    }

    /**
     * Pass only explicitly saved canonical content values to a renderer.
     *
     * @param string $widget
     * @param string $builder
     * @param array $saved
     * @param string $prefix
     * @return array
     */
    public function contents(string $widget, string $builder, array $saved, string $prefix = ''): array
    {
        $read = $this->read($widget, $builder, $saved);
        $values = [];
        foreach ($this->registry->get($widget)['controls'] as $control)
        {
            $id = $control['id'];
            if ($control['scope'] !== 'content' || ($prefix !== '' && strpos($id, $prefix) !== 0)
                || !$this->registry->control_available($widget, $id, $builder) || !isset($read[$id])) continue;
            $entry = $read[$id];
            if (in_array($entry['presence'], ['explicit', 'empty'], true)) $values[$id] = $entry['value'];
        }
        return $values;
    }

    /**
     * Apply validated canonical changes to native saved settings.
     *
     * @param string $widget
     * @param string $builder
     * @param array $saved
     * @param array $changes
     * @return array
     */
    public function write(string $widget, string $builder, array $saved, array $changes): array
    {
        // Validate each change before writing its native saved path.
        foreach ($changes as $id => $entry)
        {
            $control = $this->registry->control($widget, $id);
            $alias = $control['nativeEquivalents'][$builder] ?? null;
            $mapping = $this->mapping($widget, $control, $builder);
            if (!$mapping) throw new LogicException('No saved-setting mapping for ' . $builder . '/' . $widget . '/' . $id . '.');
            if (!is_array($entry) || !isset($entry['presence'])) throw new InvalidArgumentException('A setting change must specify its presence.');
            if ($entry['presence'] === 'explicit' && array_key_exists('value', $entry))
            {
                // Translate owner aliases and repeater rows into native values.
                if (($alias['group'] ?? '') === 'control') $entry['value'] = $this->owner_value($entry['value'], $alias);
                if ($control['type'] === 'repeater' && !empty($control['fields']))
                {
                    $entry['value'] = $this->repeater_rows($entry['value'], $control['fields'], $builder, true);
                    if ($builder === 'divi4' && ($control['nativeFormat']['divi4']['codec'] ?? '') === 'field_label_rows')
                        $entry['value'] = $this->field_label_list($entry['value'], $control['fields']);
                    if (in_array($builder, ['divi4', 'divi5'], true)
                        && ($control['nativeFormat'][$builder]['codec'] ?? '') === 'json_rows')
                        $entry['value'] = json_encode($entry['value'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
                $entry = $this->write_divi4_sides($entry, $control, $builder);
            }
            if (isset($mapping['legacyComponents']))
            {
                $this->write_components($saved, $entry, $mapping, $builder);
                if (in_array($builder, ['divi4', 'divi5'], true)) continue;
            }

            // Preserve Template Builder's other breakpoints when the desktop value changes.
            // Keep historical values in their original format when the new field uses a value codec.
            $path = ($entry['origin'] ?? '') === 'legacy' && !isset($mapping['values'])
                && in_array($entry['legacyPath'] ?? null, $mapping['legacyPaths'] ?? [], true)
                ? $entry['legacyPath'] : $mapping['path'];
            if ($builder === 'lsdtb' && isset($control['responsive']))
            {
                $previous = $this->read_path($saved, $path, $mapping);
                $nested = is_array($previous['value']) && $this->is_responsive($previous['value']);
                $device_changes = array_filter($entry['devices'] ?? [], static function (array $device): bool
                {
                    return !in_array($device['presence'], ['unset', 'unsupported'], true);
                });
                if ($nested || $device_changes)
                {
                    if (!$nested && $previous['presence'] !== 'unset')
                        $this->write_entry($saved, array_merge($path, ['desktop']), $previous, $mapping);
                    $path[] = 'desktop';
                }
            }
            $this->write_entry($saved, $path, $entry, $mapping);

            // Device writes require a known native storage path.
            if (isset($entry['devices']))
            {
                if (!isset($control['responsive']) || !is_array($entry['devices'])) throw new InvalidArgumentException('Control has no responsive settings.');
                foreach ($entry['devices'] as $device => $value)
                {
                    if (!in_array($device, ['tablet', 'phone'], true)) throw new InvalidArgumentException('Unsupported responsive device.');
                    if (is_array($value) && ($value['presence'] ?? '') === 'unsupported') continue;
                    $device_mapping = $mapping;
                    if (is_array($value) && ($value['origin'] ?? '') === 'legacy'
                        && in_array($value['legacyPath'] ?? null, $mapping['legacyPaths'] ?? [], true))
                        $device_mapping['path'] = $value['legacyPath'];
                    $path = $this->device_path($device_mapping, $builder, $device);
                    if ($path === null) throw new LogicException('No responsive saved-setting mapping for ' . $builder . '/' . $widget . '/' . $id . '.');
                    if (is_array($value) && ($value['presence'] ?? '') === 'explicit' && array_key_exists('value', $value))
                    {
                        if (($alias['group'] ?? '') === 'control') $value['value'] = $this->owner_value($value['value'], $alias);
                        if ($control['type'] === 'repeater' && !empty($control['fields']))
                            $value['value'] = $this->repeater_rows($value['value'], $control['fields'], $builder, true);
                        $value = $this->write_divi4_sides($value, $control, $builder);
                    }
                    $this->write_entry($saved, $path, $value, $mapping);
                }
            }
        }

        return $saved;
    }

    /** Keep historical saved IDs usable after their fields move into a compound control. */
    private function write_components(array &$saved, array $entry, array $mapping, string $builder): void
    {
        foreach ($mapping['legacyComponents'] as $field => $component)
        {
            foreach (['desktop', 'tablet', 'phone'] as $device)
            {
                if ($device !== 'desktop' && empty($component['responsive'])) continue;
                $part = $device === 'desktop' ? $entry : ($entry['devices'][$device] ?? null);
                if ($part === null && $builder !== 'block') continue;
                $value = $builder === 'block'
                    ? ($entry['value'][$device]['normal'][$field] ?? null)
                    : ($part['value'][$field] ?? null);
                if ($value === null && ($part['presence'] ?? $entry['presence'] ?? '') !== 'unset') continue;
                if (isset($component['sourceKey']))
                {
                    $path = $component['path'];
                    $old = $this->read_path($saved, $path, []);
                    $native = is_array($old['value']) ? $old['value'] : [];
                    $responsive = $this->is_responsive($native) || $device !== 'desktop';
                    if ($responsive && !$this->is_responsive($native)) $native = ['desktop' => $native];
                    $key = $component['sourceKey'];
                    $device_key = $device === 'phone' ? 'mobile' : $device;
                    if ($responsive)
                    {
                        if ($value === null) unset($native[$device_key][$key]);
                        else $native[$device_key][$key] = $value;
                    }
                    elseif ($value === null) unset($native[$key]);
                    else $native[$key] = $value;
                    $this->write_entry($saved, $path, ['presence' => 'explicit', 'value' => $native], []);
                    continue;
                }
                $path = $device === 'desktop' ? $component['path']
                    : $this->device_path(['path' => $component['path']], $builder, $device);
                if ($path === null) continue;
                if ($builder === 'block')
                {
                    $old = $this->read_path($saved, $path, []);
                    $native = is_array($old['value']) ? $old['value'] : [];
                    if ($value === null) unset($native[$device]['normal']);
                    else $native[$device]['normal'] = $value;
                    $this->write_entry($saved, $path, ['presence' => 'explicit', 'value' => $native], []);
                }
                else $this->write_entry($saved, $path,
                    $value === null ? ['presence' => 'unset'] : ['presence' => 'explicit', 'value' => $value], []);
            }
        }
    }

    /**
     * Read a nested saved value.
     *
     * @param array $saved Saved builder settings.
     * @param array $path Saved-value path.
     * @param array $mapping Historical mapping.
     * @return array
     */
    private function read_path(array $saved, array $path, array $mapping): array
    {
        $value = $saved;
        foreach ($path as $part)
        {
            if (!is_array($value) || !array_key_exists($part, $value)) return ['presence' => 'unset', 'value' => null];
            $value = $value[$part];
        }
        if ($value === null) return ['presence' => 'inherited', 'value' => null];
        if ($value === '') return ['presence' => 'empty', 'value' => isset($mapping['boolean']) && $mapping['boolean']['false'] === '' ? false : ''];
        return ['presence' => 'explicit', 'value' => $this->decode($value, $mapping)];
    }

    /** Read a Template Builder value's desktop field when it has device variants. */
    private function desktop_entry(array $saved, array $path, array $mapping, array $entry): array
    {
        if (is_array($entry['value']) && $this->is_responsive($entry['value']))
            return $this->read_path($saved, array_merge($path, ['desktop']), $mapping);

        return $entry;
    }

    /**
     * Prefer the historical mapping before assigning a new native path.
     *
     * @param string $widget
     * @param array $control
     * @param string $builder
     * @return ?array
     */
    private function mapping(string $widget, array $control, string $builder): ?array
    {
        $alias = $control['nativeEquivalents'][$builder] ?? null;
        if (($alias['group'] ?? '') === 'control' && isset($alias['control']))
            $control = $this->registry->control($widget, $alias['control']);
        $legacy = $this->registry->mapping($widget, $control['id'], $builder);
        if ($legacy || $this->new_mapping === null) return $legacy;
        return call_user_func($this->new_mapping, $widget, $control, $builder);
    }

    /**
     * Encode a canonical alias through the native editor's existing value.
     *
     * @param mixed $value
     * @param array $alias
     */
    private function owner_value($value, array $alias)
    {
        // Convert a canonical choice to the owning control's saved value.
        if (isset($alias['values']) && is_scalar($value))
        {
            $mapped = array_search($value, $alias['values'], true);
            if ($mapped === false) throw new InvalidArgumentException('Canonical alias value has no native owner value.');
            $value = $mapped;
        }

        return $value;
    }

    /**
     * Write one mapped saved value.
     *
     * @param array $saved Saved builder settings.
     * @param array $path Saved-value path.
     * @param array $entry Mapped control entry.
     * @param array $mapping Historical mapping.
     * @return void
     */
    private function write_entry(array &$saved, array $path, array $entry, array $mapping): void
    {
        // Validate the requested presence and encode explicit values.
        $presence = $entry['presence'] ?? '';
        if ($presence === 'unsupported') throw new InvalidArgumentException('Unsupported settings cannot be written.');
        if ($presence === 'unset')
        {
            $this->remove_path($saved, $path);
            return;
        }
        if (!in_array($presence, ['explicit', 'empty', 'inherited'], true)) throw new InvalidArgumentException('Invalid setting presence.');
        if ($presence === 'explicit' && !array_key_exists('value', $entry)) throw new InvalidArgumentException('Explicit setting value is missing.');
        $value = $presence === 'explicit' ? $this->encode($entry['value'] ?? null, $mapping) : ($presence === 'empty' ? '' : null);

        // Write the value at its builder-specific path.
        $slot = &$saved;
        foreach ($path as $part)
        {
            if (!isset($slot[$part]) || !is_array($slot[$part])) $slot[$part] = [];
            $slot = &$slot[$part];
        }
        $slot = $value;
    }

    /**
     * Remove a nested saved value.
     *
     * @param array $saved Saved builder settings.
     * @param array $path Saved-value path.
     * @return void
     */
    private function remove_path(array &$saved, array $path): void
    {
        $slot = &$saved;
        $last = array_pop($path);
        foreach ($path as $part)
        {
            if (!isset($slot[$part]) || !is_array($slot[$part])) return;
            $slot = &$slot[$part];
        }
        unset($slot[$last]);
    }

    /**
     * Find the effective historical default.
     *
     * @param array $mapping Historical mapping.
     * @param array $control Canonical control.
     */
    private function default_value(array $mapping, array $control)
    {
        // Use the configured map provider for historical builder controls.
        if (!isset($mapping['defaults']) && ($control['optionsProvider'] ?? '') === 'listdom.map_providers'
            && class_exists('LSD_Map_Provider') && method_exists('LSD_Map_Provider', 'def'))
            return LSD_Map_Provider::def();

        if ($control['defaultPolicy'] === 'literal') return $control['default'];
        if ($control['defaultPolicy'] === 'inherited') return null;
        foreach ($mapping['defaults'] ?? [] as $default)
        {
            if ($default === null) continue;
            if (is_string($default) && (strpos($default, '::') !== false || strpos($default, '$') !== false || strpos($default, 'apply_filters(') !== false)) continue;
            return $default;
        }
        // New builder fields can share a fallback without changing historical mapped defaults.
        return $control['default'] ?? null;
    }

    /**
     * Decode a saved builder value.
     *
     * @param mixed $value Saved value.
     * @param array $mapping Historical mapping.
     */
    private function decode($value, array $mapping)
    {
        if (isset($mapping['values']))
        {
            $canonical = array_search($value, $mapping['values'], true);
            if ($canonical !== false) return $canonical;
        }
        if (!isset($mapping['boolean'])) return $value;
        if ($value === $mapping['boolean']['true']) return true;
        if ($value === $mapping['boolean']['false']) return false;
        if (in_array($value, ['yes', 'on', '1', 1, true], true)) return true;
        if (in_array($value, ['no', 'off', '0', 0, false], true)) return false;
        return $value;
    }

    /**
     * Encode a value for its builder.
     *
     * @param mixed $value Saved value.
     * @param array $mapping Historical mapping.
     */
    private function encode($value, array $mapping)
    {
        if (is_string($value) && isset($mapping['values'][$value])) return $mapping['values'][$value];
        if (!isset($mapping['boolean']) || !is_bool($value)) return $value;
        return $value ? $mapping['boolean']['true'] : $mapping['boolean']['false'];
    }

    /**
     * Find a responsive saved-value path.
     *
     * @param array $mapping Historical mapping.
     * @param string $builder Builder ID.
     * @param string $device Responsive device key.
     * @return ?array
     */
    private function device_path(array $mapping, string $builder, string $device): ?array
    {
        // Explicit paths cover builder-specific storage only after source verification.
        if (isset($mapping['responsive'][$device])) return $mapping['responsive'][$device];
        $path = $mapping['path'];
        if ($builder === 'divi5')
        {
            $path[count($path) - 2] = $device;
            return $path;
        }
        if ($builder === 'lsdtb') return array_merge($path, [$device === 'phone' ? 'mobile' : $device]);
        if ($builder === 'elementor')
        {
            $path[count($path) - 1] .= $device === 'phone' ? '_mobile' : '_tablet';
            return $path;
        }
        if ($builder === 'divi4')
        {
            $path[count($path) - 1] .= '_' . $device;
            return $path;
        }
        return null;
    }

    /**
     * Check whether a saved value has device variants.
     *
     * @param array $value Saved value.
     * @return bool
     */
    private function is_responsive(array $value): bool
    {
        return array_key_exists('desktop', $value) || array_key_exists('tablet', $value) || array_key_exists('mobile', $value);
    }

    /**
     * Convert declared row fields while retaining unknown legacy properties.
     *
     * @param mixed $rows
     * @param array $fields
     * @param string $builder
     * @param bool $encode
     * @return array
     */
    private function repeater_rows($rows, array $fields, string $builder, bool $encode): array
    {
        if (!is_array($rows)) throw new InvalidArgumentException('Repeater value must be an array of rows.');
        foreach ($rows as &$row)
        {
            if (!is_array($row))
            {
                if ($encode) throw new InvalidArgumentException('Repeater row must be an object.');
                continue;
            }
            $row = $this->nested_fields($row, $fields, $builder, $encode);
        }
        unset($row);
        return $rows;
    }

    /**
     * Read Divi 4 sortable rows as canonical field and label pairs.
     *
     * @param string $saved
     * @param array $fields
     * @return array
     */
    private function field_label_rows(string $saved, array $fields): array
    {
        if ($saved === '') return [];
        [$key_id, $label_id] = array_column($fields, 'id');
        $rows = [];
        foreach (explode('||', $saved) as $item)
        {
            [$key, $label] = array_pad(explode('::', $item, 2), 2, '');
            if ($key === '') continue;
            $rows[] = [$key_id => $key, $label_id => $label];
        }
        return $rows;
    }

    /**
     * Store canonical rows in Divi 4's native sortable list format.
     *
     * @param array $rows
     * @param array $fields
     * @return string
     */
    private function field_label_list(array $rows, array $fields): string
    {
        [$key_id, $label_id] = array_column($fields, 'id');
        $items = [];
        foreach ($rows as $row)
        {
            if (!is_array($row) || empty($row[$key_id])) continue;
            $items[] = $row[$key_id] . (!empty($row[$label_id]) ? '::' . $row[$label_id] : '');
        }
        return implode('||', $items);
    }

    /**
     * Map known nested fields without modifying keys outside the schema.
     *
     * @param array $value
     * @param array $fields
     * @param string $builder
     * @param bool $encode
     * @return array
     */
    private function nested_fields(array $value, array $fields, string $builder, bool $encode): array
    {
        foreach ($fields as $field)
        {
            $id = $field['id'];
            if (!array_key_exists($id, $value)) continue;
            if ($field['type'] === 'switch')
            {
                $mapping = ['boolean' => LSD_Controls_Mapping::boolean($builder)];
                $return = $field['nativeFormat'][$builder]['field']['return_value'] ?? null;
                if ($return !== null) $mapping['boolean']['true'] = $return;
                $value[$id] = $encode ? $this->encode($value[$id], $mapping) : $this->decode($value[$id], $mapping);
            }
            elseif ($field['type'] === 'repeater' && !empty($field['fields']))
            {
                if ($encode || is_array($value[$id]))
                    $value[$id] = $this->repeater_rows($value[$id], $field['fields'], $builder, $encode);
            }
            elseif (!empty($field['valueShape']) && is_array($value[$id]))
                $value[$id] = $this->nested_fields($value[$id], $field['valueShape'], $builder, $encode);
        }
        return $value;
    }
}
