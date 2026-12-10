<?php

/**
 * Build builder metadata from the canonical widget definitions.
 */
class LSD_Controls_Build
{
    private string $workspace;

    /**
     * Locate builder packages relative to the Listdom workspace.
     */
    public function __construct()
    {
        $this->workspace = dirname(__DIR__, 5);
    }

    /**
     * Validate canonical controls and generate available builder artifacts.
     *
     * @param bool $check Check for artifact drift without writing files.
     * @return array Build counts, changed artifacts, and client output.
     * @throws JsonException
     */
    public function run(bool $check = false): array
    {
        // Load installed definitions and the dynamic choices used by native editors.
        $divi = $this->has_divi();
        $registry = LSD_Controls_Registry::from_definitions(__DIR__, LSD_Controls::addon_definition_directories());
        LSD_Controls_Options::register($registry);
        $this->register_features($registry);

        // Reject incomplete registrations before writing generated files.
        [$counts, $unsupported] = $this->check_controls($registry, $divi);
        if ($unsupported) throw new LogicException('Unsupported applicable controls: ' . count($unsupported) . "\n  " . implode("\n  ", $unsupported));

        // A check run reports drift without changing builder artifacts.
        [$artifacts, $consumers] = $divi ? $this->divi5_artifacts($registry) : [[], 0];
        ksort($artifacts, SORT_STRING);
        $client_output = '';
        if (!$check)
        {
            $this->write_artifacts($artifacts);
            if ($divi) $client_output = $this->build_client();
        }

        return [
            'definitions' => count($registry->widgets()),
            'counts' => $counts,
            'divi5Consumers' => $consumers,
            'divi5Available' => $divi,
            'artifacts' => array_keys($artifacts),
            'clientOutput' => $client_output,
        ];
    }

    /**
     * Check the optional Divi package API before generating its artifacts.
     *
     * @return bool Whether the required Divi 5 API is available.
     */
    private function has_divi(): bool
    {
        return class_exists(\LSDPACDIV\Divi5\ModuleDefinitions::class)
            && is_callable([\LSDPACDIV\Divi5\ModuleDefinitions::class, 'all'])
            && is_callable([\LSDPACDIV\Divi5\ModuleDefinitions::class, 'path'])
            && is_callable([\LSDPACDIV\Divi5\ModuleDefinitions::class, 'class_file']);
    }

    /**
     * Enable definition requirements for a source-only build.
     *
     * @param LSD_Controls_Registry $registry Registry under validation.
     * @return void
     */
    private function register_features(LSD_Controls_Registry $registry): void
    {
        $features = [];
        foreach ($registry->widgets() as $widget)
        {
            foreach ($widget['requires'] ?? [] as $feature) $features[$feature] = true;
            foreach ($widget['controls'] as $control)
            {
                foreach ($control['requires'] ?? [] as $feature) $features[$feature] = true;
                foreach ($control['builderRequires'] ?? [] as $requirements)
                    foreach ($requirements as $feature) $features[$feature] = true;
            }
        }
        foreach (array_keys($features) as $feature)
            $registry->register_feature($feature, static function (): bool { return true; });
    }

    /**
     * Compile each available native editor field and collect unsupported controls.
     *
     * @param LSD_Controls_Registry $registry Registry under validation.
     * @param bool $divi Whether Divi 5 module definitions are available.
     * @return array Builder counts and unsupported control IDs.
     */
    private function check_controls(LSD_Controls_Registry $registry, bool $divi): array
    {
        // Compile each widget through every supported builder.
        $adapters = [
            new LSD_Controls_Adapter_Elementor($registry),
            new LSD_Controls_Adapter_Bricks($registry),
            new LSD_Controls_Adapter_Divi4($registry),
            new LSD_Controls_Adapter_Divi5($registry),
            new LSD_Controls_Adapter_Template($registry),
        ];
        $gutenberg = new LSD_Controls_Generator_Gutenberg($registry);
        $counts = [];
        $unsupported = [];
        foreach ($registry->widgets() as $widget)
        {
            $this->check_providers($registry, $widget);
            foreach ($adapters as $adapter)
            {
                $count = $this->compile($registry, $adapter, $widget['id']);
                $builder = $adapter->builder();
                $counts[$builder] = ($counts[$builder] ?? 0) + $count;
                array_push($unsupported, ...$this->check_registration($registry, $adapter, $widget, $divi));
            }

            // Gutenberg generates Inspector metadata rather than native adapter fields.
            $counts['block'] = ($counts['block'] ?? 0) + count($gutenberg->generate($widget['id'])['inspector']);
            array_push($unsupported, ...$this->check_registration($registry, $gutenberg, $widget, $divi));
        }

        return [$counts, $unsupported];
    }

    /**
     * Compile generated fields through the native adapter contract.
     */
    private function compile(LSD_Controls_Registry $registry, LSD_Controls_Adapter $adapter, string $widget): int
    {
        $generated = $adapter->generated_ids($widget);
        if ($generated)
            $registry->with_deferred_options(static function () use ($adapter, $widget, $generated): void
            {
                $adapter->compile($widget, true, $generated);
            });
        return count($generated);
    }

    /**
     * Check one widget's native registration in a builder.
     *
     * @param LSD_Controls_Registry $registry Registry under validation.
     * @param LSD_Controls_Registration $adapter Builder registration contract.
     * @param array $widget Expanded widget definition.
     * @param bool $divi Whether Divi 5 modules are available.
     * @return array Unsupported control IDs.
     */
    private function check_registration(LSD_Controls_Registry $registry, LSD_Controls_Registration $adapter, array $widget, bool $divi): array
    {
        $id = $widget['id'];
        $builder = $adapter->builder();
        if (!$this->applicable($builder, $id, $divi)) return [];

        // Require a working registration path for applicable Content and Style controls.
        $registered = array_flip($adapter->registration_ids($id));
        $unsupported = [];

        // A builder with explicit recipes must cover every applicable Style setting.
        $strict_style_parity = false;
        foreach ($widget['controls'] as $entry)
        {
            if ($entry['scope'] === 'style' && isset($entry['cssByBuilder'][$builder]))
            {
                $strict_style_parity = true;
                break;
            }
        }
        foreach ($widget['controls'] as $control)
        {
            if (!in_array($control['scope'], ['content', 'style'], true)
                || in_array($control['type'], ['heading', 'divider', 'html'], true)
                || ($control['type'] === 'native'
                    && ($builder === 'block' || empty($control['nativeFormat'][$builder]['type'])))
                || !$registry->control_available($id, $control['id'], $builder)
                || isset($control['nativeEquivalents'][$builder])) continue;
            if ($control['scope'] === 'style'
                && !($builder === 'block' && isset($control['nativeFormat']['block']['rendererOnly']))
                && !$this->style_applies($registry, $control, $builder))
            {
                if ($strict_style_parity)
                {
                    $unsupported[] = $builder . '/' . $id . '/' . $control['id'];
                    continue;
                }
                if ($builder === 'block' || !isset($control['nativeUi'][$builder])) continue;
            }
            if (isset($registered[$control['id']])) continue;
            $unsupported[] = $builder . '/' . $id . '/' . $control['id'];
        }
        return $unsupported;
    }

    /**
     * Identify style controls that have a working native field or CSS target.
     *
     * @param LSD_Controls_Registry $registry Registry under validation.
     * @param array $control Expanded canonical control.
     * @param string $builder Native builder ID.
     * @return bool Whether this builder can apply the style.
     */
    private function style_applies(LSD_Controls_Registry $registry, array $control, string $builder): bool
    {
        $format = $control['nativeFormat'][$builder] ?? [];
        if (!isset($control['css']) && !isset($control['cssByBuilder'][$builder]))
            return !empty($format['nativeStyle']) && isset($format['field']);
        try { LSD_Controls_Style::selectors($registry->targets(), $control['target'], $builder); }
        catch (LogicException $error)
        {
            if (strpos($error->getMessage(), 'No style target mapping') === 0) return false;
            throw $error;
        }
        return true;
    }

    /**
     * Reject undefined option providers and native control references.
     *
     * @param LSD_Controls_Registry $registry Registry under validation.
     * @param array $widget Expanded widget definition.
     * @return void
     */
    private function check_providers(LSD_Controls_Registry $registry, array $widget): void
    {
        // Check top-level and nested option providers.
        foreach ($widget['controls'] as $control)
        {
            $provider = $control['optionsProvider'] ?? null;
            if ($provider !== null && !$registry->has_options_provider($provider))
                throw new LogicException('Unknown options provider: ' . $widget['id'] . '/' . $control['id'] . '/' . $provider . '.');
            foreach ($control['fields'] ?? ($control['valueShape'] ?? []) as $part)
            {
                $provider = $part['optionsProvider'] ?? null;
                if ($provider !== null && !$registry->has_options_provider($provider))
                    throw new LogicException('Unknown nested options provider: ' . $widget['id'] . '/' . $control['id'] . '/' . $provider . '.');
            }
            foreach ($control['nativeEquivalents'] ?? [] as $native)
            {
                if (($native['group'] ?? '') === 'control') $registry->control($widget['id'], $native['control']);
            }
        }
    }

    /**
     * Check whether a widget has a native module in the requested builder.
     *
     * @param string $builder Native builder ID.
     * @param string $widget Canonical widget ID.
     * @param bool $divi Whether Divi 5 module definitions are available.
     * @return bool Whether this builder uses the widget.
     */
    private function applicable(string $builder, string $widget, bool $divi): bool
    {
        switch ($builder)
        {
            case 'divi4':
                return is_file($this->workspace . '/packages/listdom/divi/app/divi/includes/modules/' . $widget . '/' . $widget . '.php');
            case 'divi5':
                return $divi && isset(\LSDPACDIV\Divi5\ModuleDefinitions::all()[$widget]);
            case 'lsdtb':
                return is_file($this->workspace . '/plugins/listdom/app/includes/template/elements/' . $widget . '.php');
            default:
                return true;
        }
    }

    /**
     * Check Divi 5 saved fields and prepare deterministic manifest changes.
     *
     * @param LSD_Controls_Registry $registry Registry under validation.
     * @return array Changed artifact content and Content consumer count.
     */
    private function divi5_artifacts(LSD_Controls_Registry $registry): array
    {
        $generator = new LSD_Controls_Generator_Divi5($registry);
        $adapter = new LSD_Controls_Adapter_Divi5($registry);
        $artifacts = [];
        $consumers = 0;
        foreach (array_keys(\LSDPACDIV\Divi5\ModuleDefinitions::all()) as $widget)
        {
            $renderer = file_get_contents(\LSDPACDIV\Divi5\ModuleDefinitions::class_file($widget));
            if ($renderer === false) throw new RuntimeException('Cannot read the Divi 5 renderer for ' . $widget . '.');
            $definition = $registry->get($widget);
            foreach ($adapter->generated_content_ids($widget) as $id)
            {
                $control = $registry->control($widget, $id);
                $this->check_content_path($adapter, $widget, $control);
                if (!$this->content_consumer($definition, $control, $renderer))
                    throw new LogicException('Divi 5 Content field has no verified consumer: ' . $widget . '/' . $id . '.');
                $consumers++;
            }
            $path = \LSDPACDIV\Divi5\ModuleDefinitions::path($widget);
            if (!empty(\LSDPACDIV\Divi5\ModuleDefinitions::all()[$widget]['canonical_conversion']))
            {
                $conversion_file = $path . 'conversion-outline.json';
                $conversion = json_decode((string) file_get_contents($conversion_file), true, 512, JSON_THROW_ON_ERROR);
                $converted = $generator->conversion($widget, $conversion);
                if ($converted !== $conversion)
                    $artifacts[$conversion_file] = json_encode($converted, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
            }
            $manifest_file = $path . 'module.json';
            $source = file_get_contents($manifest_file);
            if ($source === false) throw new RuntimeException('Cannot read ' . $manifest_file . '.');
            $generated = $generator->generate($widget, $source);
            $original = json_decode($source, false, 512, JSON_THROW_ON_ERROR);
            $before = array_keys((array) $original->attributes->module->settings->advanced);
            $after = array_keys((array) $generated['manifest']->attributes->module->settings->advanced);
            $removed = array_diff($before, $after);
            // Generated headings and notices are presentation only; protect every saved control.
            $types = array_column($definition['controls'], 'type', 'id');
            foreach ($removed as $key => $id)
            {
                $item = $original->attributes->module->settings->advanced->{$id}->item ?? null;
                if (strpos($id, 'lsd_uwcs_' . $widget . '_') !== 0 || !is_object($item)
                    || strpos((string) ($item->groupSlug ?? ''), 'lsdUwcs') !== 0
                    || !in_array($types[$item->canonicalControl ?? ''] ?? '', ['heading', 'divider', 'html'], true)) continue;
                unset($removed[$key]);
            }
            if ($removed) throw new LogicException('Divi 5 build would remove saved fields from ' . $widget . ': ' . implode(', ', $removed) . '.');
            $second = $generator->generate($widget, json_encode($generated['manifest'], JSON_THROW_ON_ERROR));
            if (json_encode($second['manifest'], JSON_THROW_ON_ERROR) !== json_encode($generated['manifest'], JSON_THROW_ON_ERROR))
                throw new LogicException('Divi 5 build is not repeatable for ' . $widget . '.');

            if (json_encode($original, JSON_THROW_ON_ERROR) !== json_encode($generated['manifest'], JSON_THROW_ON_ERROR))
                $artifacts[$manifest_file] = json_encode($generated['manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";

            $recipes = $generator->native_recipes($widget) + $generated['recipes'];
            $recipe_file = $path . 'canonical-recipes.json';
            $existing = is_file($recipe_file) ? json_decode((string) file_get_contents($recipe_file), true, 512, JSON_THROW_ON_ERROR) : [];
            if ($recipes !== $existing)
                $artifacts[$recipe_file] = json_encode((object) $recipes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        }
        return [$artifacts, $consumers];
    }

    /**
     * Check that an explicitly saved Content value reaches the canonical adapter.
     *
     * @param LSD_Controls_Adapter_Divi5 $adapter Divi 5 settings adapter.
     * @param string $widget Canonical widget ID.
     * @param array $control Expanded Content control.
     * @return void
     */
    private function check_content_path(LSD_Controls_Adapter_Divi5 $adapter, string $widget, array $control): void
    {
        $mapping = LSD_Controls_Mapping::for_control($widget, $control, 'divi5');
        $path = $mapping['path'] ?? [];
        if (!$path) throw new LogicException('Divi 5 Content field has no saved path: ' . $widget . '/' . $control['id'] . '.');

        $saved = [];
        $field = &$saved;
        foreach ($path as $key) $field = &$field[$key];
        $field = '1';
        unset($field);

        if (!array_key_exists($control['id'], $adapter->contents($widget, $saved)))
            throw new LogicException('Divi 5 Content value does not reach the renderer: ' . $widget . '/' . $control['id'] . '.');
    }

    /**
     * Accept direct field reads or a renderer handoff to the declared legacy consumer.
     *
     * @param array $widget Expanded widget definition.
     * @param array $control Expanded Content control.
     * @param string $renderer Divi 5 module source.
     * @return bool Whether the module consumes the canonical Content value.
     */
    private function content_consumer(array $widget, array $control, string $renderer): bool
    {
        $id = $control['id'];
        $mapping = LSD_Controls_Mapping::for_control($widget['id'], $control, 'divi5');
        if (strpos($renderer, $mapping['ids'][0]) !== false
            || strpos($renderer, "'" . $id . "'") !== false
            || strpos($renderer, '"' . $id . '"') !== false) return true;

        $reference = explode('::', $widget['render']['reference'] ?? '', 2);
        if (count($reference) !== 2 || !method_exists($reference[0], $reference[1])) return false;

        return strpos($renderer, "ModuleServices::content_settings('" . $widget['id'] . "'") !== false
            && strpos($renderer, '$listing->' . $reference[1] . '($values)') !== false;
    }

    /**
     * Write only artifacts whose generated content differs.
     *
     * @param array $artifacts File paths mapped to generated content.
     * @return void
     */
    private function write_artifacts(array $artifacts): void
    {
        foreach ($artifacts as $path => $content)
            if (file_put_contents($path, $content) === false) throw new RuntimeException('Cannot write ' . $path . '.');
    }

    /**
     * Compile the Divi 5 client after its metadata is updated.
     *
     * @return string Client build output.
     */
    private function build_client(): string
    {
        $client = $this->workspace . '/packages/listdom/divi/app/Divi5';
        $previous = getcwd();
        if (!chdir($client)) throw new RuntimeException('Cannot open the Divi 5 client build directory.');
        try { exec('npm run build 2>&1', $output, $status); }
        finally { chdir($previous); }
        if ($status !== 0) throw new RuntimeException("Divi 5 client build failed.\n" . implode("\n", $output));
        return implode("\n", $output);
    }
}
