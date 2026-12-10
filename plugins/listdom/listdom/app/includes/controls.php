<?php

class LSD_Controls
{
    private static ?LSD_Controls_Registry $registry = null;
    private static ?LSD_Controls_Registry $inactive_editor_registry = null;

    /**
     * Return the canonical control registry.
     *
     * @return LSD_Controls_Registry
     */
    public static function registry(): LSD_Controls_Registry
    {
        if (self::$registry === null)
        {
            // Load definitions and register runtime option sources.
            self::$registry = LSD_Controls_Registry::from_definitions(
                dirname(__DIR__) . '/includes/controls',
                self::addon_definition_directories()
            );
            LSD_Controls_Options::register(self::$registry);

            // Register features that depend on active core or addon services.
            self::$registry->register_feature('core:report-consent', static function (): bool { return LSD_Privacy::is_consent_enabled('report'); });
            self::$registry->register_feature('core:socials', static function (): bool {
                return class_exists('LSD_Components') && LSD_Components::socials();
            });
            self::$registry->register_feature('addon:google-places', static function (): bool {
                return class_exists(\LSDPACGPL\Base::class);
            });
            self::$registry->register_feature('addon:acf', static function (): bool { return class_exists(\LSDPACACF\Base::class); });
            self::$registry->register_feature('addon:ads', static function (): bool { return class_exists(\LSDPACADS\Base::class); });
            self::$registry->register_feature('addon:compare', static function (): bool { return class_exists(\LSDPACCMP\Base::class); });
            self::$registry->register_feature('addon:reviews', static function (): bool { return class_exists(\LSDPACREV\Base::class); });
            self::$registry->register_feature('addon:favorites', static function (): bool { return class_exists(\LSDPACFAV\Base::class); });
            self::$registry->register_feature('addon:jobs', static function (): bool { return class_exists(\LSDPACJOB\Base::class); });
            self::$registry->register_feature('addon:auction', static function (): bool { return class_exists(\LSDPACAUC\Base::class); });
            self::$registry->register_feature('addon:booking', static function (): bool { return class_exists(\LSDPACBOK\Base::class); });
            self::$registry->register_feature('addon:claim', static function (): bool { return class_exists(\LSDPACCLM\Base::class); });
            self::$registry->register_feature('addon:topup', static function (): bool { return class_exists(\LSDPACTUP\Base::class); });
            self::$registry->register_feature('addon:connect', static function (): bool { return class_exists(\LSDPACCON\Base::class); });
            self::$registry->register_feature('addon:franchise', static function (): bool { return class_exists(\LSDPACFS\Base::class); });
            self::$registry->register_feature('addon:items', static function (): bool { return class_exists(\LSDPACITM\Base::class); });
            self::$registry->register_feature('addon:locallogic', static function (): bool { return class_exists(\LSDPACLCL\Base::class); });
            self::$registry->register_feature('addon:subscriptions', static function (): bool { return class_exists(\LSDPACSUB\Base::class); });
            self::$registry->register_feature('addon:stats', static function (): bool { return class_exists(\LSDPACSTS\Base::class); });
            self::$registry->register_feature('addon:team', static function (): bool { return class_exists(\LSDPACTIM\Base::class); });
            self::$registry->register_feature('addon:sms', static function (): bool { return class_exists(\LSDPACSMS\Base::class); });
            if (function_exists('do_action')) do_action('lsd_controls_register', self::$registry);
        }

        return self::$registry;
    }

    /**
     * Keep optional widget settings editable while its add-on is inactive.
     *
     * @param string $widget
     * @return LSD_Controls_Registry
     */
    public static function editor_registry(string $widget): LSD_Controls_Registry
    {
        // Use the live registry when the widget is available.
        $registry = self::registry();
        $definition = $registry->widgets()[$widget] ?? null;
        if ($definition !== null && $registry->available($widget)) return $registry;
        $requires_addon = $definition === null;
        foreach ($definition['requires'] ?? [] as $feature)
        {
            if (strpos($feature, 'addon:') !== 0) continue;
            $requires_addon = true;
            break;
        }
        if (!$requires_addon) return $registry;

        // Keep addon controls editable while their runtime feature is inactive.
        if (self::$inactive_editor_registry === null)
        {
            self::$inactive_editor_registry = LSD_Controls_Registry::from_definitions(
                dirname(__DIR__) . '/includes/controls',
                self::addon_definition_directories()
            );
            LSD_Controls_Options::register(self::$inactive_editor_registry);
            $features = [];
            foreach (self::$inactive_editor_registry->widgets() as $definition)
            {
                foreach ($definition['requires'] ?? [] as $feature) $features[$feature] = true;
                foreach ($definition['controls'] as $control)
                {
                    foreach ($control['requires'] ?? [] as $feature) $features[$feature] = true;
                    foreach ($control['builderRequires'] ?? [] as $requirements)
                        foreach ($requirements as $feature) $features[$feature] = true;
                }
            }
            foreach (array_keys($features) as $feature)
            {
                if (strpos($feature, 'addon:') !== 0) continue;
                self::$inactive_editor_registry->register_feature($feature, static function (): bool { return true; });
            }
        }

        // An older or absent add-on has no definition to compile in the editor.
        if ($definition === null && !isset(self::$inactive_editor_registry->widgets()[$widget]))
            self::$inactive_editor_registry->register_widget([
                'id' => $widget,
                'label' => ['text' => $widget],
                'metadata' => ['category' => 'listdom'],
                'render' => ['contract' => 'legacy'],
                'controls' => [],
            ]);

        return self::$inactive_editor_registry;
    }

    /**
     * Discover installed add-on definitions without a generated all-addons catalog.
     *
     * @return array
     */
    public static function addon_definition_directories(): array
    {
        // Discover installed addon definition directories.
        $core = realpath(dirname(__DIR__) . '/includes/controls');
        $locations = [];
        if (function_exists('wp_get_active_and_valid_plugins'))
        {
            $plugins = wp_get_active_and_valid_plugins();
            if (is_multisite()) $plugins = array_merge(wp_get_active_network_plugins(), $plugins);
            foreach ($plugins as $plugin)
            {
                $root = dirname($plugin);
                if ($root === WP_PLUGIN_DIR) continue;
                $locations[] = $root;
                $locations[] = $root . '/vendor/webilia/listdom-p-*';
            }
        }
        if (function_exists('get_stylesheet_directory')) $locations[] = get_stylesheet_directory() . '/vendor/webilia/listdom-p-*';
        if (function_exists('get_template_directory')) $locations[] = get_template_directory() . '/vendor/webilia/listdom-p-*';
        $locations[] = dirname(__DIR__, 4) . '/packages/listdom/*';
        if (defined('WP_PLUGIN_DIR'))
        {
            $locations[] = WP_PLUGIN_DIR . '/*';
            $locations[] = WP_PLUGIN_DIR . '/*/vendor/webilia/listdom-p-*';
        }
        // Prefer the loaded class when multiple active products ship the same package.
        $directories = [];
        foreach (get_declared_classes() as $class)
        {
            if (strpos($class, 'LSDPAC') !== 0 || substr($class, -5) !== '\\Boot') continue;
            $directory = dirname((new ReflectionClass($class))->getFileName()) . '/includes/controls';
            if (is_dir($directory . '/definitions')) $directories[self::definition_package($directory)] = $directory;
        }

        foreach (array_unique($locations) as $location)
        {
            foreach (glob($location . '/app/includes/controls/definitions', GLOB_ONLYDIR) ?: [] as $definitions)
            {
                $directory = dirname($definitions);
                if (realpath($directory) === $core) continue;

                $package = self::definition_package($directory);
                if (!isset($directories[$package])) $directories[$package] = $directory;
            }
        }
        $directories = array_values($directories);
        if (function_exists('apply_filters'))
            $directories = apply_filters('lsd_controls_definition_directories', $directories);

        // An explicit registration can select the loaded copy of a bundled package.
        if (!is_array($directories)) throw new UnexpectedValueException('Add-on definition directories must be an array.');
        $unique = [];
        foreach ($directories as $directory)
        {
            if (!is_string($directory) || !is_dir($directory . '/definitions')) continue;
            $unique[self::definition_package($directory)] = $directory;
        }
        $directories = array_values($unique);
        sort($directories, SORT_STRING);

        return $directories;
    }

    private static function definition_package(string $directory): string
    {
        $directory = rtrim(str_replace('\\', '/', $directory), '/');
        $suffix = '/app/includes/controls';
        if (substr($directory, -strlen($suffix)) !== $suffix) return $directory;
        return preg_replace('/^listdom-(?:p-)?/', '', basename(dirname($directory, 3)));
    }

    /**
     * Replace a listing's default icon with a saved builder icon when valid.
     *
     * @param string $html
     * @param mixed $value
     * @return string
     */
    public static function replace_icon(string $html, $value): string
    {
        // Read the icon value from native builder shapes.
        $type = '';
        if (is_array($value))
        {
            $type = sanitize_key((string) ($value['type'] ?? ''));
            $value = $value['value'] ?? ($value['icon'] ?? ($value['unicode'] ?? ''));
        }
        $raw = trim((string) $value);
        if ($raw === '') return $html;

        // Resolve supported icon formats before replacing the placeholder.
        $source = preg_replace('/\|\|.*$/', '', $raw);
        $decoded = html_entity_decode($source, ENT_QUOTES, 'UTF-8');
        $icon = '';
        if (preg_match('/&#x?f35d;/i', $source))
            $icon = '<i class="lsd-fe-icon fas fa-external-link-alt" aria-hidden="true"></i>';
        elseif (preg_match('/\b(?:fas|far|fab|fa)\s+fa-[a-z0-9-]+/i', $decoded, $match))
            $icon = '<i class="lsd-fe-icon ' . esc_attr($match[0]) . '" aria-hidden="true"></i>';
        elseif (preg_match('/\bfa-[a-z0-9-]+\b/i', $decoded, $match))
            $icon = '<i class="lsd-fe-icon fas ' . esc_attr($match[0]) . '" aria-hidden="true"></i>';
        elseif ($type === 'divi' || strpos($raw, '||divi') !== false)
            $icon = '<i class="lsd-fe-icon et-pb-icon" aria-hidden="true">' . esc_html($decoded) . '</i>';

        return $icon !== '' ? preg_replace('/<i\b[^>]*><\/i>/', $icon, $html, 1) : $html;
    }

    /**
     * Translate explicit builder visibility settings into scoped frontend classes.
     *
     * @param string $widget
     * @param string $builder
     * @param array $saved
     * @return string
     */
    public static function visibility_classes(string $widget, string $builder, array $saved): string
    {
        $registry = self::registry();
        $settings = new LSD_Controls_Settings($registry, [LSD_Controls_Mapping::class, 'for_control']);
        $values = $settings->read($widget, $builder, $saved);
        $classes = [];
        foreach (['desktop', 'tablet', 'mobile'] as $device)
        {
            $id = 'hide_on_' . $device;
            if ($builder === 'elementor' && ($values[$id]['origin'] ?? '') !== 'legacy') continue;
            if (($values[$id]['presence'] ?? '') === 'explicit' && ($values[$id]['value'] ?? false) === true)
                $classes[] = 'lsd-uwcs-' . $widget . '-hide-' . $device;
        }
        return implode(' ', $classes);
    }
}
