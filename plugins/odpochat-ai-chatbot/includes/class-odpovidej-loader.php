<?php

if (!defined('ABSPATH')) {
    exit;
}

class Odpovidej_Loader
{
    public function init(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_loader_front']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_loader_admin']);
    }

    /**
     * Public-facing pages - shown for every mode except "Jen v
     * administraci", and further narrowed by include/exclude rules when
     * the mode is "Na vybraných stránkách".
     */
    public function enqueue_loader_front(): void
    {
        $display_mode = Odpovidej_Options::get('display_mode', 'global');
        if ($display_mode === 'admin_only') {
            return;
        }

        if ($display_mode === 'custom' && !$this->matches_display_rules()) {
            return;
        }

        $this->enqueue_loader();
    }

    /**
     * wp-admin pages - only shown for the two modes that explicitly
     * include the administration area. "Na vybraných stránkách" only
     * ever matches front-end URLs, so it never applies here.
     */
    public function enqueue_loader_admin(): void
    {
        $display_mode = Odpovidej_Options::get('display_mode', 'global');
        if ($display_mode !== 'global_admin' && $display_mode !== 'admin_only') {
            return;
        }

        $this->enqueue_loader();
    }

    private function enqueue_loader(): void
    {
        $api_key = Odpovidej_Options::get('api_key', '');
        if ($api_key === '') {
            return;
        }

        // Overridable via `odpovidej_widget_base_url` filter, same idea as
        // `odpovidej_api_base_url` in Odpovidej_Api_Client - lets a staging
        // site point at a dev backend's loader.js without patching the plugin.
        $base_url = apply_filters('odpovidej_widget_base_url', Odpovidej_I18n::app_domain());

        wp_register_script('odpovidej-loader', $base_url . '/loader.js', [], ODPOVIDEJ_PLUGIN_VERSION, true);
        wp_add_inline_script('odpovidej-loader', 'window._odpovidej = ' . wp_json_encode(['key' => $api_key]) . ';', 'before');
        wp_enqueue_script('odpovidej-loader');
    }

    private function matches_display_rules(): bool
    {
        $include_rules = Odpovidej_Options::get('include_rules', []);
        $exclude_rules = Odpovidej_Options::get('exclude_rules', []);
        $current_url = $this->get_current_url();
        $current_path = wp_parse_url($current_url, PHP_URL_PATH) ?: '/';

        // The two rule lists combine: an empty include list means "no
        // restriction" (show everywhere), a non-empty one narrows it down
        // to matching pages, and exclude always wins on top of that -
        // so e.g. "whole blog except one page" is include=/blog/* + exclude=/blog/draft.
        if ($include_rules !== [] && !$this->matches_any($include_rules, $current_url, $current_path)) {
            return false;
        }

        return !$this->matches_any($exclude_rules, $current_url, $current_path);
    }

    private function matches_any(array $rules, string $current_url, string $current_path): bool
    {
        foreach ($rules as $rule) {
            if ($this->matches_rule($rule, $current_url, $current_path)) {
                return true;
            }
        }

        return false;
    }

    private function get_current_url(): string
    {
        $scheme = is_ssl() ? 'https://' : 'http://';
        $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : wp_parse_url(home_url(), PHP_URL_HOST);
        $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '/';

        return esc_url_raw($scheme . $host . $request_uri);
    }

    private function matches_rule(string $rule, string $current_url, string $current_path): bool
    {
        $rule = trim($rule);
        if ($rule === '') {
            return false;
        }

        $pattern = '#^' . str_replace('\*', '.*', preg_quote($rule, '#')) . '$#i';

        return (bool) preg_match($pattern, $current_path) || (bool) preg_match($pattern, $current_url);
    }
}
