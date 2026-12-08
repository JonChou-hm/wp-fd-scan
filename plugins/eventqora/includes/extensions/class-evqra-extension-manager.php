<?php
/**
 * Minimal EventQora Core extension loader/validator.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class EVQRA_Extension_Manager {
    private static $instance;

    /** @var EVQRA_Extension[] */
    private $extensions = [];

    /** @var array<int,array<string,mixed>> */
    private $diagnostics = [];

    /** @var array<string,string> */
    private $states = [];

    /** @var array<int,array<string,mixed>> */
    private $settings = [];

    /** @var array<int,array<string,mixed>> */
    private $settings_sections = [];

    /** @var array<int,array<string,mixed>> */
    private $settings_fields = [];

    /** @var array<int,array<string,mixed>> */
    private $rest_routes = [];

    /** @var array<int,array<string,mixed>> */
    private $admin_pages = [];

    /** @var bool */
    private $integration_hooks_registered = false;

    /**
     * Keep the bootstrap-created manager available through the singleton accessor.
     *
     * @return void
     */
    public function __construct() {
        if (!self::$instance) {
            self::$instance = $this;
        }
    }

    public static function instance() {
        if (!self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Backward-compatible discovery phase used by the existing EventQora bootstrap.
     * Legacy extensions are explicit/trusted entries, not arbitrary directory scans.
     *
     * @return bool
     */
    public function discover() {
        /*
         * Optional extensions are no longer hard-coded into Core. Standalone
         * extensions register themselves through evqra_register_extensions.
         * Core remains fully functional when recurring-events is absent.
         */
        return true;
    }

    /**
     * Backward-compatible validation phase. Registration already validates
     * metadata and compatibility atomically, so there is no second validator.
     *
     * @return bool
     */
    public function validate() {
        return true;
    }

    /**
     * Backward-compatible boot phase used by the existing EventQora bootstrap.
     * Standalone extensions register through the normal WordPress action.
     *
     * @return bool
     */
    public function boot() {
        do_action('evqra_register_extensions', $this);
        $this->boot_registered();
        return true;
    }

    public function register(EVQRA_Extension $extension) {
        try {
            $metadata = $this->validate_metadata($extension);
        } catch (Throwable $e) {
            $this->fail('unknown', 'metadata_failure', __('The extension metadata could not be read.', 'eventqora'), $e, 'skipped');
            return false;
        }

        if (is_wp_error($metadata)) {
            $id = $metadata->get_error_data('extension_id');
            $this->fail($id ? $id : 'unknown', $metadata->get_error_code(), $metadata->get_error_message(), null, 'skipped');
            return false;
        }

        $id = $metadata['id'];
        if (isset($this->extensions[$id])) {
            $this->fail($id, 'duplicate_id', __('The extension ID is already registered.', 'eventqora'), null, 'skipped');
            return false;
        }

        $compatibility = $this->check_compatibility($metadata['requirements']);
        if (is_wp_error($compatibility)) {
            $this->fail($id, $compatibility->get_error_code(), $compatibility->get_error_message(), null, 'skipped');
            return false;
        }

        $this->extensions[$id] = $extension;
        $this->states[$id] = 'registered';
        $this->ensure_integration_hooks();
        return true;
    }

    /** @return EVQRA_Extension[] */
    public function get_extensions() {
        return $this->extensions;
    }

    /** @return EVQRA_Extension|null */
    public function get_extension($id) {
        return isset($this->extensions[$id]) ? $this->extensions[$id] : null;
    }

    /**
     * Register a Core-owned WordPress setting for a future extension.
     * The actual Settings API call is deferred until admin_init.
     *
     * @return bool
     */
    public function register_setting($group, $name, array $args = []) {
        $group = sanitize_key($group);
        $name = sanitize_key($name);
        if ($group === '' || $name === '') {
            return false;
        }

        // Respect extension-provided callbacks; otherwise use a sanitizer
        // appropriate to the declared Settings API type.
        if (!isset($args['sanitize_callback']) || !is_callable($args['sanitize_callback'])) {
            $setting_type = isset($args['type']) && is_string($args['type']) ? $args['type'] : 'string';
            $args['sanitize_callback'] = function ($value) use ($setting_type) {
                return $this->sanitize_setting_value($value, $setting_type);
            };
        }

        $this->settings[] = [
            'group' => $group,
            'name' => $name,
            'args' => $args,
        ];
        $this->ensure_integration_hooks();
        return true;
    }

    /**
     * Sanitize extension settings when the extension has not supplied a callback.
     *
     * @param mixed  $value Setting value.
     * @param string $type Settings API value type.
     * @return mixed
     */
    private function sanitize_setting_value($value, $type) {
        switch ($type) {
            case 'integer':
                return absint($value);

            case 'number':
                return is_numeric($value) ? 0 + $value : 0;

            case 'boolean':
                return rest_sanitize_boolean($value);

            case 'array':
            case 'object':
                $return_object = $type === 'object';
                if ($return_object && is_object($value)) {
                    $value = (array) $value;
                }
                if (!is_array($value)) {
                    return $return_object ? new stdClass() : [];
                }

                $sanitized = [];
                foreach ($value as $key => $item) {
                    $sanitized_key = is_string($key) ? sanitize_key($key) : $key;
                    if (is_array($item)) {
                        $sanitized[$sanitized_key] = $this->sanitize_setting_value($item, 'array');
                    } elseif (is_object($item)) {
                        $sanitized[$sanitized_key] = $this->sanitize_setting_value($item, 'object');
                    } elseif (is_string($item)) {
                        $sanitized[$sanitized_key] = sanitize_text_field($item);
                    } else {
                        $sanitized[$sanitized_key] = $item;
                    }
                }
                return $return_object ? (object) $sanitized : $sanitized;

            case 'string':
            default:
                return sanitize_text_field(is_scalar($value) ? (string) $value : '');
        }
    }

    /**
     * Register a WordPress settings section for an extension.
     */
    public function register_settings_section($id, $title, $callback, $page) {
        $id = sanitize_key($id);
        $page = sanitize_key($page);
        if ($id === '' || $page === '' || !is_callable($callback)) return false;

        $this->settings_sections[] = [
            'id' => $id,
            'title' => (string) $title,
            'callback' => $callback,
            'page' => $page,
        ];
        $this->ensure_integration_hooks();
        return true;
    }

    /**
     * Register a WordPress settings field for an extension.
     */
    public function register_settings_field($id, $title, $callback, $page, $section, array $args = []) {
        $id = sanitize_key($id);
        $page = sanitize_key($page);
        $section = sanitize_key($section);
        if ($id === '' || $page === '' || $section === '' || !is_callable($callback)) return false;

        $this->settings_fields[] = [
            'id' => $id,
            'title' => (string) $title,
            'callback' => $callback,
            'page' => $page,
            'section' => $section,
            'args' => $args,
        ];
        $this->ensure_integration_hooks();
        return true;
    }

    /**
     * Register a REST route under an extension-controlled namespace/path.
     * The route is deferred until rest_api_init.
     */
    public function register_rest_route($namespace, $route, array $args, $override = false) {
        $namespace = trim((string) $namespace, '/');
        $route = '/' . ltrim((string) $route, '/');
        if ($namespace === '' || $route === '/' || !isset($args['permission_callback']) || !is_callable($args['permission_callback'])) return false;

        $this->rest_routes[] = [
            'namespace' => $namespace,
            'route' => $route,
            'args' => $args,
            'override' => (bool) $override,
        ];
        $this->ensure_integration_hooks();
        return true;
    }

    /**
     * Register a settings/admin submenu page through the WordPress admin lifecycle.
     */
    public function register_admin_page($parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback, $position = null) {
        $parent_slug = (string) $parent_slug;
        $menu_slug = sanitize_key($menu_slug);
        if ($parent_slug === '' || $menu_slug === '' || $capability === '' || !is_callable($callback)) return false;

        $this->admin_pages[] = [
            'parent_slug' => $parent_slug,
            'page_title' => (string) $page_title,
            'menu_title' => (string) $menu_title,
            'capability' => (string) $capability,
            'menu_slug' => $menu_slug,
            'callback' => $callback,
            'position' => $position,
        ];
        $this->ensure_integration_hooks();
        return true;
    }

    public function register_legacy($slug, $relative_file, $class_name = '') {
        $slug = (string) $slug;
        if (!$slug || !preg_match('/^[a-z0-9][a-z0-9_-]*$/', $slug)) {
            $this->fail($slug ?: 'unknown', 'invalid_legacy_id', __('The legacy extension ID is invalid.', 'eventqora'), null, 'skipped');
            return false;
        }

        $root = wp_normalize_path(EVQRA_PLUGIN_DIR . 'includes/extensions/');
        $relative_file = ltrim(str_replace('\\', '/', (string) $relative_file), '/');
        if ($relative_file === '' || preg_match('~(?:^|/)\.\.(?:/|$)~', $relative_file)) {
            $this->fail($slug, 'invalid_legacy_path', __('The legacy extension path is invalid.', 'eventqora'), null, 'skipped');
            return false;
        }

        $path = wp_normalize_path($root . $relative_file);
        $real_root = realpath($root);
        if (!$real_root) {
            return false;
        }

        $real_path = realpath($path);
        if (!$real_path) {
            return false;
        }

        $real_root_normalized = trailingslashit(wp_normalize_path($real_root));
        $real_path_normalized = wp_normalize_path($real_path);
        if (strpos($real_path_normalized, $real_root_normalized) !== 0) {
            $this->fail($slug, 'invalid_legacy_path', __('The legacy extension entry point is outside the trusted EventQora extension directory.', 'eventqora'), null, 'skipped');
            return false;
        }

        try {
            require_once $real_path;
        } catch (Throwable $e) {
            $this->fail($slug, 'legacy_bootstrap_failure', __('The legacy extension entry point could not be loaded.', 'eventqora'), $e, 'failed');
            return false;
        }

        if (!$class_name) {
            $class_name = 'EVQRA_' . str_replace(' ', '_', ucwords(str_replace(['-', '_'], ' ', $slug)));
        }

        if (!class_exists($class_name)) {
            $this->fail($slug, 'legacy_class_missing', __('The legacy extension class was not found after loading its entry point.', 'eventqora'), null, 'skipped');
            return false;
        }

        try {
            if (is_subclass_of($class_name, EVQRA_Extension::class)) {
                return $this->register(new $class_name());
            }

            if (method_exists($class_name, 'get_instance')) {
                call_user_func([$class_name, 'get_instance']);
                $this->states[$slug] = 'booted_legacy';
                return true;
            }
        } catch (Throwable $e) {
            $this->fail($slug, 'legacy_bootstrap_failure', __('The legacy extension bootstrap failed.', 'eventqora'), $e, 'failed');
            return false;
        }

        $this->fail($slug, 'legacy_contract_missing', __('The legacy extension does not expose a supported bootstrap contract.', 'eventqora'), null, 'skipped');
        return false;
    }

    public function boot_registered() {
        $pending = array_keys($this->extensions);
        $guard = 0;

        while ($pending && $guard < count($this->extensions) + 1) {
            $guard++;
            $progress = false;

            foreach ($pending as $index => $id) {
                if (!isset($this->extensions[$id])) {
                    unset($pending[$index]);
                    continue;
                }

                try {
                    $dependencies = $this->dependencies($this->extensions[$id]);
                } catch (Throwable $e) {
                    $this->fail($id, 'dependency_metadata_failure', __('The extension dependencies could not be read.', 'eventqora'), $e, 'skipped');
                    $this->states[$id] = 'skipped';
                    unset($pending[$index]);
                    $progress = true;
                    continue;
                }

                $dependency_state = $this->check_dependencies($id, $dependencies);

                if ($dependency_state['wait']) {
                    continue;
                }

                if (!$dependency_state['ok']) {
                    $this->states[$id] = 'skipped';
                    unset($pending[$index]);
                    $progress = true;
                    continue;
                }

                try {
                    $this->extensions[$id]->boot();
                    $this->states[$id] = 'booted';
                    unset($pending[$index]);
                    $progress = true;
                } catch (Throwable $e) {
                    $this->fail($id, 'bootstrap_failure', __('The extension bootstrap failed.', 'eventqora'), $e, 'failed');
                    $this->states[$id] = 'failed';
                    unset($pending[$index]);
                    $progress = true;
                }
            }

            $pending = array_values($pending);
            if (!$progress) {
                foreach ($pending as $id) {
                    $this->fail($id, 'dependency_cycle', __('The extension dependencies could not be resolved.', 'eventqora'), null, 'skipped');
                    $this->states[$id] = 'skipped';
                }
                $pending = [];
            }
        }

        do_action('evqra_extensions_loaded', $this->states, $this->diagnostics);
    }

    public function diagnostics() {
        return $this->diagnostics;
    }

    public function statuses() {
        return $this->states;
    }

    private function ensure_integration_hooks() {
        if ($this->integration_hooks_registered) return;
        $this->integration_hooks_registered = true;

        add_action('admin_init', [$this, 'register_settings_api'], 20);
        add_action('admin_menu', [$this, 'register_admin_pages'], 20);
        add_action('rest_api_init', [$this, 'register_rest_routes'], 20);
    }

    /** @internal */
    public function register_settings_api() {
        foreach ($this->settings as $setting) {
            register_setting($setting['group'], $setting['name'], $setting['args']);
        }
        foreach ($this->settings_sections as $section) {
            add_settings_section($section['id'], $section['title'], $section['callback'], $section['page']);
        }
        foreach ($this->settings_fields as $field) {
            add_settings_field($field['id'], $field['title'], $field['callback'], $field['page'], $field['section'], $field['args']);
        }
    }

    /** @internal */
    public function register_rest_routes() {
        foreach ($this->rest_routes as $route) {
            register_rest_route($route['namespace'], $route['route'], $route['args'], $route['override']);
        }
    }

    /** @internal */
    public function register_admin_pages() {
        foreach ($this->admin_pages as $page) {
            if ($page['position'] === null) {
                add_submenu_page($page['parent_slug'], $page['page_title'], $page['menu_title'], $page['capability'], $page['menu_slug'], $page['callback']);
            } else {
                add_submenu_page($page['parent_slug'], $page['page_title'], $page['menu_title'], $page['capability'], $page['menu_slug'], $page['callback'], $page['position']);
            }
        }
    }

    private function validate_metadata(EVQRA_Extension $extension) {
        $id = trim((string) $extension->get_id());
        $name = trim((string) $extension->get_name());
        $version = trim((string) $extension->get_version());
        $requirements = $extension->get_requirements();
        $dependencies = $extension->get_dependencies();

        if ($id === '' || !preg_match('/^[a-z0-9][a-z0-9_-]*$/', $id)) {
            return new WP_Error('invalid_extension_id', __('The extension ID is invalid.', 'eventqora'), ['extension_id' => $id ?: 'unknown']);
        }
        if ($name === '') {
            return new WP_Error('invalid_extension_name', __('The extension name is required.', 'eventqora'), ['extension_id' => $id]);
        }
        if ($version === '' || !preg_match('/^[0-9]+(?:\.[0-9]+){0,3}(?:[-+][0-9A-Za-z.-]+)?$/', $version)) {
            return new WP_Error('invalid_extension_version', __('The extension version is invalid.', 'eventqora'), ['extension_id' => $id]);
        }
        if (!is_array($requirements) || !is_array($dependencies)) {
            return new WP_Error('invalid_extension_metadata', __('Extension requirements and dependencies must be arrays.', 'eventqora'), ['extension_id' => $id]);
        }

        foreach (['eventqora', 'php', 'wp'] as $key) {
            if (isset($requirements[$key]) && $requirements[$key] !== '' && !is_string($requirements[$key])) {
// translators: Placeholder values in this message are generated event-management data.
                return new WP_Error('invalid_extension_requirement', sprintf(__('The %s requirement is invalid.', 'eventqora'), $key), ['extension_id' => $id]);
            }
            if (isset($requirements[$key]) && $requirements[$key] !== '' && !$this->is_version_constraint((string) $requirements[$key])) {
// translators: Placeholder values in this message are generated event-management data.
                return new WP_Error('invalid_extension_requirement', sprintf(__('The %s version constraint is invalid.', 'eventqora'), $key), ['extension_id' => $id]);
            }
        }

        foreach ($dependencies as $dependency_id => $constraint) {
            if (!is_string($dependency_id) || !preg_match('/^[a-z0-9][a-z0-9_-]*$/', $dependency_id)) {
                return new WP_Error('invalid_extension_dependency', __('An extension dependency ID is invalid.', 'eventqora'), ['extension_id' => $id]);
            }
            if ($constraint !== '' && !is_string($constraint)) {
                return new WP_Error('invalid_extension_dependency', __('An extension dependency version constraint is invalid.', 'eventqora'), ['extension_id' => $id]);
            }
            if ($constraint !== '' && !$this->is_version_constraint((string) $constraint)) {
                return new WP_Error('invalid_extension_dependency', __('An extension dependency version constraint is invalid.', 'eventqora'), ['extension_id' => $id]);
            }
        }

        return [
            'id' => $id,
            'requirements' => $requirements,
        ];
    }

    private function check_compatibility(array $requirements) {
        $checks = [
            'eventqora' => defined('EVQRA_PLUGIN_VERSION') ? EVQRA_PLUGIN_VERSION : '0.0.0',
            'php' => PHP_VERSION,
            'wp' => isset($GLOBALS['wp_version']) ? $GLOBALS['wp_version'] : get_bloginfo('version'),
        ];

        foreach ($checks as $key => $current) {
            $constraint = isset($requirements[$key]) ? trim((string) $requirements[$key]) : '';
            if ($constraint === '') continue;
            if (!$this->version_satisfies($current, $constraint)) {
                return new WP_Error(
                    'incompatible_' . $key,
// translators: Placeholder values in this message are generated event-management data.
                    sprintf(__('The extension requires %1$s %2$s, but %3$s is installed.', 'eventqora'), strtoupper($key), $constraint, $current)
                );
            }
        }

        return true;
    }

    private function check_dependencies($id, array $dependencies) {
        foreach ($dependencies as $dependency_id => $constraint) {
            if (!isset($this->extensions[$dependency_id])) {
// translators: Placeholder values in this message are generated event-management data.
                $this->fail($id, 'missing_dependency', sprintf(__('Missing extension dependency: %s.', 'eventqora'), $dependency_id), null, 'skipped');
                return ['ok' => false, 'wait' => false];
            }

            $state = isset($this->states[$dependency_id]) ? $this->states[$dependency_id] : 'registered';
            if ($state === 'registered') {
                return ['ok' => false, 'wait' => true];
            }
            if ($state !== 'booted') {
// translators: Placeholder values in this message are generated event-management data.
                $this->fail($id, 'dependency_failed', sprintf(__('Extension dependency %s did not boot successfully.', 'eventqora'), $dependency_id), null, 'skipped');
                return ['ok' => false, 'wait' => false];
            }

            if ($constraint !== '' && !$this->version_satisfies($this->extensions[$dependency_id]->get_version(), $constraint)) {
// translators: Placeholder values in this message are generated event-management data.
                $this->fail($id, 'dependency_version_mismatch', sprintf(__('Extension dependency %1$s does not satisfy required version %2$s.', 'eventqora'), $dependency_id, $constraint), null, 'skipped');
                return ['ok' => false, 'wait' => false];
            }
        }

        return ['ok' => true, 'wait' => false];
    }

    private function dependencies(EVQRA_Extension $extension) {
        $dependencies = $extension->get_dependencies();
        return is_array($dependencies) ? $dependencies : [];
    }

    private function is_version_constraint($constraint) {
        $constraint = trim((string) $constraint);
        if ($constraint === '') return true;
        if (preg_match('/^(>=|<=|>|<|==|=|!=)\s*([0-9]+(?:\.[0-9]+){0,3}(?:[-+][0-9A-Za-z.-]+)?)$/', $constraint)) return true;
        return preg_match('/^[0-9]+(?:\.[0-9]+){0,3}(?:[-+][0-9A-Za-z.-]+)?$/', $constraint) === 1;
    }

    private function version_satisfies($current, $constraint) {
        $constraint = trim((string) $constraint);
        if ($constraint === '') return true;

        if (preg_match('/^(>=|<=|>|<|==|=|!=)\s*(.+)$/', $constraint, $matches)) {
            $operator = $matches[1] === '=' ? '==' : $matches[1];
            $required = trim($matches[2]);
            return version_compare((string) $current, $required, $operator);
        }

        return version_compare((string) $current, $constraint, '>=');
    }

    private function fail($id, $code, $message, Throwable $exception = null, $status = 'failed') {
        $diagnostic = [
            'extension' => (string) $id,
            'status' => $status,
            'code' => sanitize_key($code),
            'message' => wp_strip_all_tags((string) $message),
        ];
        if ($exception) {
            $diagnostic['exception'] = get_class($exception);
        }
        $this->diagnostics[] = $diagnostic;

        if (defined('WP_DEBUG') && WP_DEBUG) {
            EVQRA_Core::debug_log( '[EventQora Extension] ' . $diagnostic['extension'] . ': ' . $diagnostic['code'] . ' - ' . $diagnostic['message']);
        }
    }
}

require_once EVQRA_PLUGIN_DIR . 'includes/admin/class-extension-admin.php';
