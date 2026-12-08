<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Floating CDN embed (search-plugin-snippet).
 */
class GogoGet_Floating
{
    public static function init(): void
    {
        add_action('wp_footer', [self::class, 'enqueue'], 20);
    }

    public static function enqueue(): void
    {
        if (is_admin() || GogoGet_Options::get_install_mode() !== GogoGet_Options::MODE_FLOATING) {
            return;
        }

        if (!GogoGet_Options::is_floating_enabled()) {
            return;
        }

        $api_key = GogoGet_Options::get_api_key();
        if ($api_key === '') {
            return;
        }

        wp_register_script(
            'gogoget-search-snippet',
            GogoGet_Env::search_snippet_url(),
            [],
            GOGOGET_PLUGIN_VERSION,
            true
        );
        wp_enqueue_script('gogoget-search-snippet');

        $inline = sprintf(
            '(function(){var k=%s;var root=document.getElementById("root");if(!root){root=document.createElement("div");root.id="root";root.setAttribute("data-api-key",k);document.body.appendChild(root);}window.pluginApiKey=k;})();',
            wp_json_encode($api_key)
        );
        wp_add_inline_script('gogoget-search-snippet', $inline, 'before');
    }
}
