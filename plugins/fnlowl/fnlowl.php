<?php
/**
 * Plugin Name:       fnlowl
 * Plugin URI:        https://fnlowl.com/features/wordpress-plugin/
 * Description:       Add consent-gated FnlOwl lead-capture widgets to your WordPress site.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            FnlOwl
 * Author URI:        https://fnlowl.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fnlowl
 */

if (!defined('ABSPATH')) {
    exit;
}

const FNLOWL_VERSION = '1.0.0';
const FNLOWL_SITE_KEY_OPTION = 'fnlowl_site_key';
const FNLOWL_SCRIPT_URL = 'https://cdn.fnlowl.com/embed.js';
const FNLOWL_LOADER_HANDLE = 'fnlowl-consent-loader';

function fnlowl_site_key(): string
{
    return trim((string) get_option(FNLOWL_SITE_KEY_OPTION, ''));
}

function fnlowl_sanitize_site_key($value): string
{
    $value = trim((string) $value);
    return preg_match('/^usr_[A-Za-z0-9]{1,64}$/', $value) === 1 ? $value : '';
}

function fnlowl_widget_markup($widget_id): string
{
    $widget_id = trim((string) $widget_id);
    if (fnlowl_site_key() === '' || preg_match('/^wg_[A-Za-z0-9-]{1,64}$/', $widget_id) !== 1) {
        return '';
    }
    return sprintf('<div data-fnlowl-widget="%s"></div>', esc_attr($widget_id));
}

function fnlowl_render_shortcode($attributes): string
{
    $attributes = shortcode_atts(['id' => ''], $attributes, 'fnlowl');
    return fnlowl_widget_markup($attributes['id']);
}

add_shortcode('fnlowl', 'fnlowl_render_shortcode');

function fnlowl_register_block(): void
{
    if (!function_exists('register_block_type')) {
        return;
    }
    wp_register_script(
        'fnlowl-block-editor',
        plugins_url('js/block.js', __FILE__),
        ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n'],
        FNLOWL_VERSION,
        true
    );
    register_block_type('fnlowl/widget', [
        'api_version' => 2,
        'editor_script' => 'fnlowl-block-editor',
        'title' => __('FnlOwl widget', 'fnlowl'),
        'category' => 'widgets',
        'attributes' => ['widgetId' => ['type' => 'string', 'default' => '']],
        'render_callback' => static function (array $attributes): string {
            return fnlowl_widget_markup($attributes['widgetId'] ?? '');
        },
    ]);
}

add_action('init', 'fnlowl_register_block');

function fnlowl_register_settings(): void
{
    register_setting('fnlowl', FNLOWL_SITE_KEY_OPTION, [
        'type' => 'string',
        'sanitize_callback' => 'fnlowl_sanitize_site_key',
        'default' => '',
    ]);
}

add_action('admin_init', 'fnlowl_register_settings');

function fnlowl_register_menu(): void
{
    add_options_page(__('FnlOwl', 'fnlowl'), __('FnlOwl', 'fnlowl'), 'manage_options', 'fnlowl', 'fnlowl_render_settings_page');
}

add_action('admin_menu', 'fnlowl_register_menu');

function fnlowl_render_settings_page(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('FnlOwl', 'fnlowl'); ?></h1>
        <p><?php esc_html_e('Paste the site key from FnlOwl Settings > Install. The FnlOwl script stays disabled until your consent manager grants consent.', 'fnlowl'); ?></p>
        <form action="options.php" method="post">
            <?php settings_fields('fnlowl'); ?>
            <table class="form-table" role="presentation"><tr><th scope="row"><label for="fnlowl_site_key"><?php esc_html_e('Site key', 'fnlowl'); ?></label></th><td><input class="regular-text code" id="fnlowl_site_key" name="<?php echo esc_attr(FNLOWL_SITE_KEY_OPTION); ?>" placeholder="usr_xxxxxxxx" type="text" value="<?php echo esc_attr(fnlowl_site_key()); ?>" /><p class="description"><?php esc_html_e('Use a site key beginning with usr_.', 'fnlowl'); ?></p></td></tr></table>
            <?php submit_button(); ?>
        </form>
        <h2><?php esc_html_e('Consent-manager integration', 'fnlowl'); ?></h2>
        <p><?php esc_html_e('After the visitor accepts your chosen consent category, run the following in your consent manager or theme:', 'fnlowl'); ?></p>
        <pre><code>window.fnlowlConsentGranted = true; document.dispatchEvent(new Event('fnlowl_consent_granted'));</code></pre>
        <p><?php esc_html_e('Until that signal is present, this plugin does not load the FnlOwl CDN script or contact FnlOwl services.', 'fnlowl'); ?></p>
    </div>
    <?php
}

function fnlowl_enqueue_consent_loader(): void
{
    $site_key = fnlowl_site_key();
    if ($site_key === '' || is_admin()) {
        return;
    }
    wp_register_script(FNLOWL_LOADER_HANDLE, false, [], FNLOWL_VERSION, true);
    wp_enqueue_script(FNLOWL_LOADER_HANDLE);
    $config = wp_json_encode(['siteKey' => $site_key, 'scriptUrl' => FNLOWL_SCRIPT_URL]);
    $loader = '(function (config) {'
        . 'var loaded = false;'
        . 'function loadFnlowl() {'
        . 'if (loaded) { return; }'
        . 'loaded = true;'
        . 'var script = document.createElement("script");'
        . 'script.src = config.scriptUrl;'
        . 'script.async = true;'
        . 'script.setAttribute("data-site", config.siteKey);'
        . 'document.head.appendChild(script);'
        . '}'
        . 'if (window.fnlowlConsentGranted === true) { loadFnlowl(); }'
        . 'document.addEventListener("fnlowl_consent_granted", loadFnlowl, { once: true });'
        . '})(' . $config . ');';
    wp_add_inline_script(FNLOWL_LOADER_HANDLE, $loader, 'after');
}

add_action('wp_enqueue_scripts', 'fnlowl_enqueue_consent_loader');
