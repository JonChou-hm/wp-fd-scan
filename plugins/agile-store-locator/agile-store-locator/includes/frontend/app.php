<?php

namespace AgileStoreLocator\Frontend;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * The public-facing functionality of the plugin.
 *
 * Define the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    AgileStoreLocator
 * @subpackage AgileStoreLocator/Frontend
 * @author     AgileLogix <support@agilelogix.com>
 */
class App
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $AgileStoreLocator    The ID of this plugin.
     */
    private $AgileStoreLocator;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * [$script_name defines script to include]
     * @var [type]
     */
    private $script_name;

    /**
     * [$single_run It will ensure that the instance is executed only one time]
     * @var [type]
     */
    private $single_run;

    /**
     * [$scripts_data load the scripts]
     * @var array
     */
    private $scripts_data = [];

    /**
     * Allowed frontend templates.
     *
     * @var array
     */
    private $allowed_templates = ['0', '0-legacy'];

    /**
     * Validate and normalize template value.
     */
    private function sanitize_template($template)
    {
        $template = trim((string) $template);

        return in_array($template, $this->allowed_templates, true) ? $template : '0';
    }

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param      string    $AgileStoreLocator       The name of the plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($AgileStoreLocator, $version)
    {

        $this->AgileStoreLocator = $AgileStoreLocator;
        $this->version           = function_exists('wp_get_environment_type') && wp_get_environment_type() == 'development' ? time() : $version;

        $this->script_name = '';
        add_action('template_redirect', [$this, 'customizer_preview']);

        //  Match & redirect
        if (isset($_GET['sl-addr']) && $_GET['sl-addr']) {

            $sanitize_text = esc_attr($_GET['sl-addr']);
            //$this->have_matching_address($sanitize_text);
        }
    }

    public function customizer_preview()
    {
        if (!isset($_GET['asl-customizer-preview'])) {
            return;
        }
        if (!current_user_can(ASL_PERMISSION) || !isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'asl-customizer-preview')) {
            wp_die(esc_html__('You cannot access this preview.', 'asl_locator'), '', ['response' => 403]);
        }
        nocache_headers();
        status_header(200);
        header('X-Frame-Options: SAMEORIGIN');
        $template = isset($_GET['template']) ? sanitize_text_field(wp_unslash($_GET['template'])) : $this->get_default_template();
        if ($template === 'wc') {
            wp_die(esc_html__('The WooCommerce add-on preview requires a product page. You can edit and save its colors and fonts here.', 'asl_locator'), esc_html__('WooCommerce preview', 'asl_locator'), ['response' => 200, 'back_link' => false]);
        }
        $template = $this->sanitize_template($template);
        $attributes = ['template' => $template];
        $draft = [];
        if (isset($_GET['draft']) && preg_match('/^[A-Za-z0-9]+$/', wp_unslash($_GET['draft']))) {
            $stored = get_transient('asl_preview_draft_' . wp_unslash($_GET['draft']));
            if (is_array($stored)) $draft = $stored;
        }
        $appearance = isset($draft['appearance']) ? $draft['appearance'] : (isset($_GET['appearance']) && is_array($_GET['appearance']) ? wp_unslash($_GET['appearance']) : []);
        foreach (\AgileStoreLocator\Helper::customizer_appearance_options() as $key => $allowed) {
            if ($key === 'tabs_layout') continue;
            if (isset($appearance[$key]) && is_string($appearance[$key]) && in_array($appearance[$key], $allowed, true)) {
                $attributes[$key] = $appearance[$key];
            }
        }
        $filters = isset($draft['filters']) ? $draft['filters'] : (isset($_GET['filters']) && is_array($_GET['filters']) ? wp_unslash($_GET['filters']) : []);
        $boolean_filters = ['advance_filter', 'hide_search', 'ddl_search', 'distance_slider'];
        $allowed_search_fields = ['title', 'street', 'city', 'state', 'postal_code', 'country', 'description', 'description_2'];
        $allowed_filter_fields = array_column(\AgileStoreLocator\Model\Attribute::get_controls(), 'field');
        foreach ($filters as $key => $value) {
            if (!is_string($value)) continue;
            if (in_array($key, $boolean_filters, true) && in_array($value, ['0', '1'], true)) $attributes[$key] = $value;
            elseif ($key === 'filter_sort' && in_array($value, ['ordr', 'name_'], true)) $attributes[$key] = $value;
            elseif ($key === 'distance_control' && $value === '1') $attributes[$key] = $value;
            elseif ($key === 'fixed_radius' && ($value === '' || (ctype_digit($value) && (int) $value > 0))) $attributes[$key] = $value;
            elseif ($key === 'select_category' && ($value === '' || preg_match('/^\d+(?:,\d+)*$/', $value))) $attributes[$key] = $value;
        }
        $map_settings = isset($draft['map']) ? $draft['map'] : (isset($_GET['map']) && is_array($_GET['map']) ? wp_unslash($_GET['map']) : []);
        $boolean_map_settings = ['category_marker', 'marker_title', 'marker_label', 'geo_marker', 'radius_circle', 'cluster', 'fit_bound'];
        $zoom_map_settings = ['cluster_max_zoom', 'zoom', 'zoom_li', 'search_zoom'];
        $allowed_map_styles = ['default', 'bright', 'positron', 'dark', 'fiord', 'osm-bright-smooth', 'osm-carto', 'dark-matter', 'streets-v12', 'outdoors-v12', 'light-v11', 'dark-v11', 'satellite-v9', 'satellite-streets-v12', 'streets-v4', 'basic-v2', 'bright-v2', 'outdoor-v2', 'topo-v2', 'satellite'];
        $allowed_marker_icons = array_map('strval', $GLOBALS['wpdb']->get_col('SELECT icon FROM ' . ASL_PREFIX . 'markers'));
        $allowed_marker_ids = array_map('strval', $GLOBALS['wpdb']->get_col('SELECT id FROM ' . ASL_PREFIX . 'markers'));
        foreach ($map_settings as $key => $value) {
            if (!is_string($value)) continue;
            if ($key === 'category_marker' && $value === '0') $attributes[$key] = $value;
            elseif (in_array($key, $boolean_map_settings, true) && in_array($value, ['0', '1'], true)) $attributes[$key] = $value;
            elseif (in_array($key, $zoom_map_settings, true) && ctype_digit($value) && (int) $value <= 22) $attributes[$key] = $value;
            elseif ($key === 'cluster_grid_size' && ctype_digit($value) && (int) $value >= 20 && (int) $value <= 200) $attributes[$key] = $value;
            elseif ($key === 'active_marker' && ($value === '' || in_array($value, $allowed_marker_icons, true))) $attributes[$key] = $value;
            elseif ($key === 'geo_marker_id' && ($value === '' || in_array($value, $allowed_marker_ids, true))) $attributes[$key] = $value;
            elseif ($key === 'tile_provider_style' && in_array($value, $allowed_map_styles, true)) $attributes[$key] = $value;
            elseif ($key === 'scroll_wheel' && in_array($value, ['default', '0', '1'], true)) $attributes[$key] = $value;
        }
        if (isset($attributes['tile_provider_style'])) $attributes['maplibre_style_url'] = '';
        $layout = isset($draft['locator_layout']) ? $draft['locator_layout'] : (isset($_GET['locator_layout']) && is_array($_GET['locator_layout']) ? wp_unslash($_GET['locator_layout']) : []);
        if (in_array($template, \AgileStoreLocator\Helper::customizer_layout_templates(), true)) {
            foreach ($layout as $key => $value) {
                if (strpos($key, 'list-width-') === 0) continue;
                if (\AgileStoreLocator\Helper::valid_customizer_layout_value($key, $value, $template)) $attributes[$key] = $value;
            }
        }
        $this->register_styles();
        $dimensions = isset($draft['locator_dimensions']) ? $draft['locator_dimensions'] : (isset($_GET['locator_dimensions']) && is_array($_GET['locator_dimensions']) ? wp_unslash($_GET['locator_dimensions']) : []);
        foreach (\AgileStoreLocator\Helper::customizer_dimension_keys() as $key) {
            if (isset($dimensions[$key]) && \AgileStoreLocator\Helper::valid_customizer_dimension($dimensions[$key])) $attributes[$key] = $dimensions[$key];
        }
        $locator = $this->frontendStoreLocator($attributes);
        // The preview shares wp_head() with the current page. Remove locator
        // template styles that page/theme hooks may enqueue for another template.
        add_action('wp_print_styles', function () use ($template) {
            $template_styles = [
                '0' => '-tmpl-0', '0-legacy' => '-tmpl-0-legacy',
                '1' => '-tmpl-1', '2' => '-tmpl-2', '3' => '-tmpl-3',
                '4' => '-tmpl-4', '5' => '-tmpl-5', '6' => '-tmpl-6',
                '7' => '-tmpl-7', 'list' => '-list', 'list-2' => '-list-2',
            ];
            foreach ($template_styles as $style_template => $suffix) {
                if ((string) $style_template !== $template) {
                    wp_dequeue_style($this->AgileStoreLocator . $suffix);
                }
            }
        }, PHP_INT_MAX);
        // Dependencies and alternate handles can bypass queue cleanup. Check
        // the actual template stylesheet path immediately before printing it.
        add_filter('style_loader_tag', function ($html, $handle) use ($template) {
            $styles = wp_styles();
            if (empty($styles->registered[$handle]->src)) {
                return $html;
            }
            $path = wp_parse_url($styles->registered[$handle]->src, PHP_URL_PATH);
            if (!is_string($path)) {
                return $html;
            }
            if (preg_match('~/public/css/tmpl-([0-7])/tmpl-\1(-legacy)?\.css$~', $path, $matches)) {
                $style_template = $matches[1] . (!empty($matches[2]) ? '-legacy' : '');
                return $style_template === $template ? $html : '';
            }
            if (preg_match('~/public/css/tmpl-(list(?:-2)?)\.css$~', $path, $matches)) {
                return $matches[1] === $template ? $html : '';
            }
            return $html;
        }, PHP_INT_MAX, 2);
        ?><!doctype html>
        <html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1">
        <?php wp_head(); ?>
        <style>html{margin-top:0!important}body{margin:0!important;padding:0!important;background:#fff}#wpadminbar{display:none!important}#asl-storelocator{width:100%;margin:0!important}</style>
        </head><body><?php echo $locator; // Generated by the registered locator shortcode. ?><?php wp_footer(); ?></body></html><?php
        exit;
    }

    /**
     * [register_styles Load the very basic style]
     * @return [type] [description]
     */
    public function register_styles()
    {

        $media    = 'all';
        $version  = $this->version;
        $base_url = ASL_URL_PATH . 'public/css/';

        $styles = [
            $this->AgileStoreLocator . '-init'        => $base_url . 'init.css',
            $this->AgileStoreLocator . '-sl-icons'    => $base_url . 'icons/fontello.css',
            $this->AgileStoreLocator . '-sl-bootstrap'=> $base_url . 'sl-bootstrap.css',
            $this->AgileStoreLocator . '-tmpl-0'      => $base_url . 'tmpl-0/tmpl-0.css',
            $this->AgileStoreLocator . '-tmpl-0-legacy' => $base_url . 'tmpl-0/tmpl-0-legacy.css',
            $this->AgileStoreLocator . '-form'        => $base_url . 'asl-form.css',
            $this->AgileStoreLocator . '-lead'        => $base_url . 'asl-lead-form.css',
            $this->AgileStoreLocator . '-page'        => $base_url . 'store-page.css',
            $this->AgileStoreLocator . '-sl-cards'    => $base_url . 'cards/cards.css',
            $this->AgileStoreLocator . '-asl-search'  => $base_url . 'asl_search.css',
        ];

        foreach ($styles as $handle => $path) {
            wp_register_style($handle, $path, [], $version, $media);
        }
    }

    /**
     * Enqueue styles early when a supported shortcode exists in the current post.
     * This keeps the CSS limited to shortcode pages but ensures it is printed in the head.
     */
    public function maybe_enqueue_public_styles()
    {
        // Preview styles come from its explicit template, not the hosting page.
        if (isset($_GET['asl-customizer-preview'])) {
            return;
        }
        if (is_admin()) {
            return;
        }

        $post = get_post();
        if (! $post || ! $post->post_content) {
            return;
        }

        $content = $post->post_content;

        // Main locator
        if (has_shortcode($content, 'ASL_STORELOCATOR')) {
            add_filter('the_content', [$this, 'unwrap_locator_shortcode'], 8);

            $template = $this->extract_template_from_content($content);
            $this->enqueue_styles($template);
        }

        // Other shortcodes
        $shortcode_styles = [
            'ASL_CARDS'     => 'cards',
            'ASL_SEARCH'    => 'search',
            'ASL_STORE'     => 'page',
            'ASL_FORM'      => 'form',
            'ASL_LEADFORM'  => 'lead',
        ];

        foreach ($shortcode_styles as $tag => $template) {
            if (has_shortcode($content, $tag)) {
                $this->enqueue_styles($template);
            }
        }
    }

    /**
     * Remove accidental preformatted/code wrappers around the locator shortcode.
     *
     * @param string $content Post content before shortcode processing.
     * @return string
     */
    public function unwrap_locator_shortcode($content)
    {
        if (
            stripos($content, '[ASL_STORELOCATOR') === false ||
            stripos($content, '<pre') === false
        ) {
            return $content;
        }

        return preg_replace(
            '#<pre\b[^>]*>\s*(?:<code\b[^>]*>)?\s*(\[ASL_STORELOCATOR\b[^\]]*\])\s*(?:</code>\s*)?</pre>#i',
            '$1',
            $content
        );
    }

    /**
     * Extract the template attribute from the locator shortcode, defaulting to 0.
     */
    private function extract_template_from_content($content)
    {
        $template = $this->get_default_template();

        $regex = get_shortcode_regex(['ASL_STORELOCATOR']);
        if (preg_match_all('/' . $regex . '/s', $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $shortcode) {
                if ($shortcode[2] !== 'ASL_STORELOCATOR') {
                    continue;
                }

                $atts = shortcode_parse_atts($shortcode[3]);
                if (isset($atts['template'])) {
                    $template = $this->sanitize_template($atts['template']);
                    break;
                }
            }
        }

        return $template;
    }

    /**
     * Get the default template from plugin settings.
     */
    private function get_default_template()
    {
        $template = \AgileStoreLocator\Helper::get_configs('template');

        return $this->sanitize_template($template);
    }

    /**
     * [get_public_config Get the configuration in key/list form]
     * @return [type] [description]
     */
    private function get_public_config()
    {

        global $wpdb;

        //  Fetch All Configs
        $configs = $wpdb->get_results('SELECT * FROM '.ASL_PREFIX."configs WHERE (`key` NOT IN ('server_key', 'notify_email') OR `key` IS NULL) AND (`type` NOT IN ('label', 'priv') OR `type` IS NULL);");

        $all_configs = [];

        foreach ($configs as $_config) {
            $all_configs[$_config->key] = $_config->value;
        }

        if (isset($all_configs['search_type']) && in_array((string) $all_configs['search_type'], ['1', '2'], true)) {
            $all_configs['search_type'] = '0';
        }

        return $all_configs;
    }

    /**
     * [register_scripts Register all the scripts]
     * @return [type] [description]
     */
    public function register_scripts()
    {

        // ASL libraries
        wp_register_script($this->AgileStoreLocator.'-lib', ASL_URL_PATH . 'public/js/asl_libs.min.js', ['jquery'], $this->version, true);

        wp_register_style($this->AgileStoreLocator.'-autocomplete', ASL_URL_PATH . 'public/css/asl-autocomplete.css', [], $this->version);
        wp_register_script($this->AgileStoreLocator.'-autocomplete', ASL_URL_PATH . 'public/js/asl-autocomplete.js', [], $this->version, true);
    wp_localize_script($this->AgileStoreLocator.'-autocomplete', 'ASL_NOMINATIM_CONFIG', ['ajaxUrl' => admin_url('admin-ajax.php')]);

        wp_register_style($this->AgileStoreLocator.'-maplibre', ASL_URL_PATH . 'public/css/maplibre-gl.css', [], $this->version);
        wp_register_style($this->AgileStoreLocator.'-maplibre-asl', ASL_URL_PATH . 'public/css/asl-maplibre.css', [$this->AgileStoreLocator.'-maplibre'], $this->version);
        wp_register_script($this->AgileStoreLocator.'-maplibre', ASL_URL_PATH . 'public/js/maplibre-gl.js', [], $this->version, true);
        wp_register_script($this->AgileStoreLocator.'-common-map', ASL_URL_PATH . 'public/js/asl-common-map.js', [], $this->version, true);
        wp_localize_script($this->AgileStoreLocator.'-common-map', 'ASL_NOMINATIM_CONFIG', ['ajaxUrl' => admin_url('admin-ajax.php')]);
        wp_register_script($this->AgileStoreLocator.'-kml', ASL_URL_PATH . 'public/js/asl-kml.js', [$this->AgileStoreLocator.'-common-map'], $this->version, true);
        wp_localize_script($this->AgileStoreLocator.'-kml', 'ASL_KML_CONFIG', ['assetUrl' => ASL_URL_PATH . 'public/js/vendor/']);
        
        //  New cluster library
        wp_register_script($this->AgileStoreLocator.'-cluster', ASL_URL_PATH . 'public/js/asl_cluster.min.js', ['jquery', $this->AgileStoreLocator.'-lib'], $this->version, true);

        //  Search Widget
        wp_register_script(
            $this->AgileStoreLocator.'-search',
            ASL_URL_PATH . 'public/js/asl_search.js',
            ['jquery', $this->AgileStoreLocator.'-autocomplete', $this->AgileStoreLocator.'-common-map'],
            $this->version,
            true
        );

        //  Form
        wp_register_script($this->AgileStoreLocator.'-form-libs', ASL_URL_PATH . 'public/js/sl-form-libs.js', ['jquery'], $this->version, true);

        //  Default Script
        wp_register_script($this->AgileStoreLocator.'-script', ASL_URL_PATH . 'public/js/site_script.js', ['jquery', $this->AgileStoreLocator.'-lib', $this->AgileStoreLocator.'-autocomplete'], $this->version, true);
        wp_register_script($this->AgileStoreLocator.'-script-maplibre', ASL_URL_PATH . 'public/js/site_maplibre_script.js', ['jquery', $this->AgileStoreLocator.'-lib', $this->AgileStoreLocator.'-autocomplete'], $this->version, true);

        //  Store Detail page
        wp_register_script($this->AgileStoreLocator.'-tmpl-detail', ASL_URL_PATH . 'public/js/sl_detail.js', ['jquery', 'masonry', 'imagesloaded'], $this->version, true);

        //  Store Form
        wp_register_script($this->AgileStoreLocator.'-form', ASL_URL_PATH . 'public/js/asl-form.js', ['jquery'], $this->version, true);

        //  Lead Form
        wp_register_script($this->AgileStoreLocator.'-lead', ASL_URL_PATH . 'public/js/asl-lead-form.js', ['jquery'], $this->version, true);

        //  Cards
        wp_register_script($this->AgileStoreLocator.'-cards', ASL_URL_PATH . 'public/js/asl-cards.js', ['jquery'], $this->version, true);

        //  Sviper Slider
        wp_register_script($this->AgileStoreLocator.'-sviper', ASL_URL_PATH . 'public/js/sviper.js', ['jquery'], $this->version, true);

        //  Match Height
        wp_register_script($this->AgileStoreLocator.'-match-height', ASL_URL_PATH . 'public/js/jquery.match-height-min.js', ['jquery'], $this->version, true);
    }

    /**
    * [register_google_maps Register the Google Maps]
    * @return [type] [description]
    */
    public function register_google_maps($atts = [])
    {

        global $wpdb;

        // Query the database for the required configurations
        $sql = 'SELECT `key`,`value` FROM '.ASL_PREFIX."configs WHERE `key` IN ('api_key', 'map_language', 'map_region', 'advanced_marker') ORDER BY id ASC;";
        $results = $wpdb->get_results($sql);

        // Convert the results into an associative array using the 'key' as the array key
        $configs = [];
        foreach ($results as $result) {
            $configs[$result->key] = $result->value;
        }

        $map_url = '//maps.googleapis.com/maps/api/js?libraries=places';

        // Advanced Markers
        if ((isset($atts['advanced_marker']) && $atts['advanced_marker'] == '1') || !empty($configs['advanced_marker'])) {
            $map_url .= ',marker';
        }

        // Set the API Key
        if (!empty($configs['api_key'])) {
            $api_key = $configs['api_key'];

            // Allow programmatic modification of the API key
            $api_key = apply_filters('asl_filter_api_key', $api_key);

            $map_url .= '&key=' . $api_key;
        }

        // Since version 4.10.6, conflict with Borlabs 3
        if (!(defined('BORLABS_COOKIE_VERSION') && version_compare(BORLABS_COOKIE_VERSION, '3', '>'))) {
        }

        // Since version 4.11
        //$map_url .= '&loading=async';

        // Add the callback function
        $map_cb_func = isset($atts['lib_callback']) ? $atts['lib_callback'] : 'asl_init_callback';//asl_init_map,asl_init_locator
        $map_url .= '&callback=' . $map_cb_func;

        // Set the map language
        $map_language = isset($atts['map_language']) ? $atts['map_language'] : (!empty($configs['map_language']) ? $configs['map_language'] : null);

        if ($map_language) {
            $map_url .= '&language=' . $map_language;
        }

        // Set the map region
        $map_region = isset($atts['map_region']) ? $atts['map_region'] : (!empty($configs['map_region']) ? $configs['map_region'] : null);

        if ($map_region) {
            $map_url .= '&region=' . $map_region;
        }

        // Register the Google Maps script
        wp_register_script('asl_google_maps', $map_url, ['jquery'], null, true);

        // Enqueue the Google Maps script
        wp_enqueue_script('asl_google_maps');

        $this->initBorlabsCookies();
    }

    /**
     * Enqueue the Store Locator Scripts
     *
     * @since    1.0.0
     */
    public function enqueue_scripts($type = '', $atts = [])
    {

        //  Register Before Enqueue
        $this->register_scripts();

        //  enqueue the libs
        //if ($type != 'wc') {wp_enqueue_script($this->AgileStoreLocator.'-lib');}

        // Run always
        wp_enqueue_script($this->AgileStoreLocator.'-lib');        
        wp_enqueue_style($this->AgileStoreLocator.'-autocomplete');
        wp_enqueue_script($this->AgileStoreLocator.'-autocomplete');

        $map_vendor = isset($atts['map_vendor']) ? strtolower((string) $atts['map_vendor']) : 'google';
        $site_script_handle = $this->AgileStoreLocator . ('maplibre' === $map_vendor ? '-script-maplibre' : '-script');
        $uses_common_map = in_array($type, ['form', 'detail', 'search'], true);

        if ($uses_common_map) {
            wp_enqueue_script($this->AgileStoreLocator.'-common-map');
        }

        if ('maplibre' === $map_vendor) {
            wp_enqueue_style($this->AgileStoreLocator.'-maplibre');
            wp_enqueue_style($this->AgileStoreLocator.'-maplibre-asl');
            wp_enqueue_script($this->AgileStoreLocator.'-maplibre');
        }

        //  Register the Google Maps
        $search_provider = isset($atts['search_provider']) ? strtolower((string) $atts['search_provider']) : 'automatic';
        $search_type = isset($atts['search_type']) ? (string) $atts['search_type'] : '0';
        $google_search_selected = (
            in_array($search_provider, ['google', 'google_new', 'google_legacy'], true)
            || (
                in_array($search_provider, ['automatic', 'auto'], true)
                && (
                    in_array($search_type, ['0', '3'], true)
                    || ('4' === $search_type && 'google' === $map_vendor)
                )
            )
        );
        $needs_google = ('google' === $map_vendor) || $google_search_selected;

        if ($needs_google) {
            $this->register_google_maps($atts);
        }


        //  We only want the Google Maps
        if ($type == 'wc') {
            return;
        }

        // Load other scripts
        switch ($type) {

            case 'search':

                wp_enqueue_script($this->AgileStoreLocator.'-search');
                break;

            case 'form':

                wp_enqueue_script($this->AgileStoreLocator.'-form');
                break;

            case 'lead':

                wp_enqueue_script($this->AgileStoreLocator.'-form-libs');
                wp_enqueue_script($this->AgileStoreLocator.'-lead');
                break;

            case 'detail':

                wp_enqueue_script($this->AgileStoreLocator.'-tmpl-detail');
                break;

            case 'cards':

                wp_enqueue_script($this->AgileStoreLocator.'-sviper');
                wp_enqueue_script($this->AgileStoreLocator.'-match-height');
                wp_enqueue_script($this->AgileStoreLocator.'-cards');
                break;

            default:

                wp_enqueue_script($site_script_handle);
                // wp_enqueue_script( $this->AgileStoreLocator.'-sviper');
                break;
        }
    }

    /**
     * Register the stylesheets for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function enqueue_styles($template = '')
    {

        $media = 'all'; // screen, all

        $version = $this->version;

        $base_url = ASL_URL_PATH . 'public/css/';

        // Ensure styles are registered on the standard enqueue hook
        $this->register_styles();

        $common_styles = [
            $this->AgileStoreLocator . '-init',
            $this->AgileStoreLocator . '-sl-icons',
            $this->AgileStoreLocator . '-sl-bootstrap',
        ];

        // Enqueue common styles
        foreach ($common_styles as $handle) {
            wp_enqueue_style($handle);
        }

        switch ($template) {

            case '0-legacy':

                wp_enqueue_style($this->AgileStoreLocator.'-tmpl-0-legacy');

                break;

            case 'form':

                //  Add the CSS for the Template 3
                wp_enqueue_style($this->AgileStoreLocator.'-form');

                break;

            case 'lead':

                wp_enqueue_style($this->AgileStoreLocator.'-lead');

                break;

            case 'page':

                //  Add the CSS for the Template 3
                wp_enqueue_style($this->AgileStoreLocator.'-page');

                break;

            case 'cards':

                //  Bootstrap
                wp_enqueue_style($this->AgileStoreLocator.'-sl-cards');

                break;

            case 'search':

                //  Add the CSS for the asl_search
                wp_enqueue_style($this->AgileStoreLocator.'-asl-search');
                break;

            default:

                //  Add the CSS for the Template 0
                wp_enqueue_style($this->AgileStoreLocator.'-tmpl-0');
                //wp_enqueue_style( $this->AgileStoreLocator.'-list',  'http://192.168.100.6:8080/main.scss/custom.css', array(), $this->version, $media );
                break;
        }
    }

    /**
     * [initBorlabsCookies use Borlabs Cookies if plugin is installed]
     * @return [type] [description]
     */
    public function initBorlabsCookies()
    {

        if (function_exists('BorlabsCookieHelper')) {

            $borlabs = new \AgileStoreLocator\Vendors\Borlabs();

            $borlabs->initialize();
        }
    }

    /**
     * [searchBox Display the Search box for the Store locator Shortcode :: ASL_SEARCH]
     * @param  [type] $atts [description]
     * @return [type]       [description]
     */
    public function searchBox($atts)
    {

        global $wpdb;

        $controls = \AgileStoreLocator\Model\Attribute::get_controls();

        //Load the Style
        $this->enqueue_styles('search');

        if (!$atts) {
            $atts = [];
        }
        if (isset($atts['search_type']) && in_array((string) $atts['search_type'], ['1', '2'], true)) {
            $atts['search_type'] = '0';
        }

        //  Fetch All Configs
        $all_configs = $this->get_public_config();
        // echo "<pre>";
        // print_r($atts);

        //  Language
        $lang   =  (isset($all_configs['locale']) && $all_configs['locale'] == '1') ? get_locale() : '';

        //  Lang override by attribute
        if (isset($atts['lang']) && strlen($atts['lang'] <= 13)) {
            $lang = $atts['lang'];
        }

        //  en_US is default
        if ($lang == 'en' || $lang == 'en_US') {
            $lang = '';
        }

        //  Clean the language code
        $lang        = esc_sql($lang);

        $lang_code = ($lang == '') ? 'en_US' : $lang;

        //Load the Scripts
        // Use the saved provider settings unless the shortcode overrides them.
        $this->enqueue_scripts('search', array_merge($all_configs, $atts));

        $all_configs['URL']                 = ASL_UPLOAD_URL;
        $all_configs['PLUGIN_URL']  = ASL_URL_PATH;

        $all_configs = shortcode_atts($all_configs, $atts);

        //add the missing attributes into settings
        $all_configs = array_merge($all_configs, $atts);

        //ADD The missing parameters
        $default_options = [
            'show_categories' => '1'
        ];

        $all_configs  = array_merge($default_options, $all_configs);

        //  filter all the attribute values, escape values
        foreach ($all_configs as $config_key => $config_value) {
            $all_configs[$config_key] = esc_attr($config_value);
        }

        //  Get the categories
        $all_categories = [];

        $results = \AgileStoreLocator\Model\Category::get_categories($lang, 'name', null, false);

        foreach ($results as $_result) {

            //  Add in the List
            $all_categories[$_result->id] = $_result;
        }

        //For Translation
        $words = [
            'detail'            => asl_esc_lbl('website'),
            'select_option'     => asl_esc_lbl('select_option'),
            'all_selected'      => asl_esc_lbl('all_selected'),
            'search'            => asl_esc_lbl('search'),
            'none'              => asl_esc_lbl('none'),
            'all_categories'    => asl_esc_lbl('all_categories'),
            'none_selected'     => asl_esc_lbl('none_selected'),
            'selected'          => asl_esc_lbl('selected'),
            'current_location'  => asl_esc_lbl('current_location'),
            'select_category'   => asl_esc_lbl('select_category'),
            'brand'             => asl_esc_lbl('brand'),
            'special'           => asl_esc_lbl('special'),
            'region'            => asl_esc_lbl('region'),
            'geo'               => asl_esc_lbl('geo'),
            'category'          => asl_esc_lbl('category')
        ];

        $all_configs['words']     = $words;

        //  apply the filter, ticket #6933
        $all_configs['words']     = apply_filters('asl_filter_search_widget_words', $words);

        ob_start();

        $template_file = 'asl-search.php';

        //  Additional Attributes
        $filter_ddl_temp   = (isset($all_configs['filter_ddl']) && $all_configs['filter_ddl']) ? $all_configs['filter_ddl'] : null;
        $filter_ddl              = [];

        if ($filter_ddl_temp) {

            $filter_ddl_temp = explode(',', $filter_ddl_temp);

            $control_keys = array_keys($controls);

            foreach ($filter_ddl_temp as $filter_dd_key) {
                $this_key = array_search($filter_dd_key, array_column($controls, 'field'));
                $filter_ddl[$filter_dd_key] = $controls[$control_keys[$this_key]]['field'];
            }
        }

        ////////////////////////
        // Get the Attributes //
        ////////////////////////
        $all_attributes = \AgileStoreLocator\Model\Attribute::get_all_attributes_list($lang, $atts);

        //Customization of Template
        if ($template_file) {

            if ($theme_file   = locate_template([ $template_file ])) {
                $template_path = $theme_file;
            } else {
                $template_path = ASL_PLUGIN_PATH.'public/partials/'.$template_file;
            }

            include $template_path;
        }

        $sl_output = ob_get_contents();

        ob_end_clean();

        $title_nonce = wp_create_nonce('asl_remote_nonce');

        $this->localize_scripts($this->AgileStoreLocator.'-search', 'ASL_SEARCH', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => $title_nonce
        ]);

        $this->localize_scripts($this->AgileStoreLocator.'-search', 'asl_attributes', $all_attributes);
        $this->localize_scripts($this->AgileStoreLocator.'-search', 'asl_search_configuration', $all_configs);
        $this->localize_scripts($this->AgileStoreLocator.'-search', 'asl_search_categories', $all_categories);

        //  Inject script with inline_script
        //wp_add_inline_script( $this->AgileStoreLocator.'-search', $this->get_local_script_data(), 'before');

        return $sl_output;
    }

    /**
     * [storeForm Frontend Store Form]
     * @param  [type] $attr [description]
     * @return [type]       [description]
     */
    public function storeForm($atts)
    {

        global $wpdb;

        //  Fetch All Configs
        $all_configs = $this->get_public_config();

        //  Language
        $lang   =  (isset($all_configs['locale']) && $all_configs['locale'] == '1') ? get_locale() : '';

        //  en_US is default
        if ($lang == 'en' || $lang == 'en_US') {
            $lang = '';
        }

        //  Clean the language code
        $lang   = esc_sql($lang);

        //  filter all the attribute values, escape values
        foreach ($all_configs as $config_key => $config_value) {
            $all_configs[$config_key] = esc_attr($config_value);
        }

        //  for the localization script
        $this->script_name = '-form';

        // Call the recaptcha if exist!
        if (method_exists('\WPCaptcha_Functions', 'login_enqueue_scripts')) {
            \WPCaptcha_Functions::login_enqueue_scripts();
        }

        //Load the Style
        $this->enqueue_styles('form');

        $markers    = $wpdb->get_results('SELECT * FROM '.ASL_PREFIX.'markers');
        $countries  = $wpdb->get_results('SELECT id, country FROM '.ASL_PREFIX.'countries ORDER BY `country`');


        $ddl_controls = \AgileStoreLocator\Model\Attribute::get_controls();

        $all_ddl_controls = [];
        $controls_by_field = [];

        //  Loop over the controls
        foreach ($ddl_controls as $control_key => $ddl_control) {

            $controls_by_field[$ddl_control['field']] = $ddl_control;
            $all_ddl_controls['all_'.$ddl_control['field']]     = \AgileStoreLocator\Model\Attribute::get_list($control_key, $lang);
        }


        //  to keep backward compatibility
        extract($all_ddl_controls);

        // Get the Categories
        $all_categories = [];
        $results                = \AgileStoreLocator\Model\Category::get_categories($lang);

        foreach ($results as $_result) {
            $all_categories[$_result->id] = $_result;
        }

        //  The Upload Directory
        $all_configs['URL']                 = ASL_UPLOAD_URL;
        $all_configs['PLUGIN_URL']  = ASL_URL_PATH;
        $all_configs['map']                 = '1';

        if (!$atts) {

            $atts = [];
        }

        $all_configs = shortcode_atts($all_configs, $atts);

        //add the missing attributes into settings
        $all_configs = array_merge($all_configs, $atts);

        // Load the map/search assets after shortcode overrides are applied.
        $this->enqueue_scripts('form', $all_configs);

        //  unregister the Google Maps
        /*
        if($all_configs['map'] == '0') {
            wp_deregister_script('asl_google_maps');
        }
        */

        //For Translation
        $words = [
            'detail'                => asl_esc_lbl('website'),
            'none_selected' => asl_esc_lbl('none_selected'),
            'fill_form'         => asl_esc_lbl('fill_form'),
            'selected'          => asl_esc_lbl('selected'),
            'current_location'  => asl_esc_lbl('current_location'),
            'select_category'   => asl_esc_lbl('select_category')
        ];

        $all_configs['words']     = $words;

        //  Attribute dropdowns to show on the form (all controls)
        //  Use control keys to keep consistency with saved layout (e.g., dropdown:brands)
        $dropdown_controls_for_form = $ddl_controls;

        // Remove controls that have no options (empty attribute lists)
        foreach ($dropdown_controls_for_form as $filter_ddl_field => $control) {
            $options_key = 'all_'.$control['field'];
            if (!isset($all_ddl_controls[$options_key]) || empty($all_ddl_controls[$options_key])) {
                unset($dropdown_controls_for_form[$filter_ddl_field]);
            }
        }

        //  Custom fields
        $fields = \AgileStoreLocator\Helper::get_custom_fields();

        // Store form fields manager (core, dropdowns, custom)
        $store_form_field_manager = new \AgileStoreLocator\Form\StoreFormFields($dropdown_controls_for_form, $fields);
        $store_form_fields        = $store_form_field_manager->get_fields();

        // Enabled dropdown options
        $form_dropdown_options = [];
        foreach ($store_form_field_manager->get_enabled_dropdown_fields() as $dropdown_field) {
            $options_key = 'all_'.$dropdown_field;
            if (isset($all_ddl_controls[$options_key])) {
                $form_dropdown_options[$dropdown_field] = $all_ddl_controls[$options_key];
            }
        }

        // Enabled custom fields
        $fields = $store_form_field_manager->get_enabled_custom_fields();

        /**
         * Render the form
         */

        //  apply filter to make the changes in the store form config
        $all_configs     = apply_filters('asl_filter_store_form', $all_configs);

        $default_required_fields = ['title', 'description', 'city', 'state', 'postal_code', 'country'];
        $required_fields         = $default_required_fields;

        if (!empty($all_configs['required_fields'])) {
            $required_fields = is_array($all_configs['required_fields'])
                ? $all_configs['required_fields']
                : explode(',', $all_configs['required_fields']);
        }

        $enabled_field_names = array_map(function ($field) {
            return isset($field['field']) ? sanitize_key($field['field']) : '';
        }, $store_form_field_manager->get_enabled_fields());

        $required_fields = array_values(array_filter(array_unique(array_map('sanitize_key', array_map('trim', $required_fields)))));
        $required_fields = array_values(array_intersect($required_fields, $enabled_field_names));
        $required_fields = $required_fields ?: $default_required_fields;
        $required_fields = apply_filters('asl_filter_form_required_fields', $required_fields, $all_configs);
        $required_fields = is_array($required_fields) ? $required_fields : explode(',', $required_fields);
        $required_fields = array_values(array_filter(array_unique(array_map('sanitize_key', array_map('trim', $required_fields)))));
        $required_fields = array_values(array_intersect($required_fields, $enabled_field_names));

        $all_configs['required_fields'] = $required_fields;

        ob_start();

        //  Template file
        $template_file = 'asl-store-form.php';

        //Customization of Template
        if ($template_file) {

            if ($theme_file   = locate_template([ $template_file ])) {
                $template_path = $theme_file;
            } else {
                $template_path = ASL_PLUGIN_PATH.'public/partials/'.$template_file;
            }

            include $template_path;
        }

        $sl_output = ob_get_contents();

        ob_end_clean();

        $title_nonce = wp_create_nonce('asl_store_form_nonce');

        $this->localize_scripts($this->AgileStoreLocator.'-form', 'ASL_FORM', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'vkey'    => $title_nonce,
            'required_fields' => $required_fields,
        ]);

        $this->localize_scripts($this->AgileStoreLocator.'-form', 'asl_form_configuration', $all_configs);

        //  Inject script with inline_script
        //wp_add_inline_script( $this->AgileStoreLocator.'-form', $this->get_local_script_data(), 'before');

        return $sl_output;
    }

    /**
     * [leadForm Lead Store Form]
     * @param  [type] $attr [description]
     * @return [type]       [description]
     */
    public function leadForm($atts)
    {

        global $wpdb;

        //  for the localization script
        $this->script_name = '-lead';

        //Load the Scripts
        $this->enqueue_scripts('lead');

        //Load the Style
        $this->enqueue_styles('lead');

        $all_configs = [
            'radius' => 25
        ];

        //  The Upload Directory
        $all_configs['URL']                 = ASL_UPLOAD_URL;
        $all_configs['PLUGIN_URL']  = ASL_URL_PATH;

        if (!$atts) {

            $atts = [];
        }

        $all_configs = shortcode_atts($all_configs, $atts);

        //add the missing attributes into settings
        $all_configs = array_merge($all_configs, $atts);

        //  filter all the attribute values, escape values
        foreach ($all_configs as $config_key => $config_value) {
            $all_configs[$config_key] = esc_attr($config_value);
        }

        //For Translation
        $words = [
            'detail'    => asl_esc_lbl('website'),
            'fill_form' => asl_esc_lbl('fill_form')
        ];

        $all_configs['words']     = $words;

        /**
         * Render the form
         */

        ob_start();

        //  Template file
        $template_file = 'asl-lead-form.php';

        // Check for Local Version
        if ($theme_file   = locate_template([ $template_file ])) {
            $template_path = $theme_file;
        } else {
            $template_path = 'partials/'.$template_file;
        }

        include ASL_PLUGIN_PATH.'public/'.$template_path;

        $sl_output = ob_get_contents();

        ob_end_clean();

        $title_nonce = wp_create_nonce('asl_store_form_nonce');

        $this->localize_scripts($this->AgileStoreLocator.'-lead', 'ASL_FORM', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'vkey'    => $title_nonce,
        ]);

        $this->localize_scripts($this->AgileStoreLocator.'-lead', 'asl_lead_configuration', $all_configs);

        //  Inject script with inline_script
        //wp_add_inline_script( $this->AgileStoreLocator.'-lead', $this->get_local_script_data(), 'before');

        return $sl_output;
    }

    /**
     * [head_content Store Page]
     * @param  [type] $atts [description]
     * @return [type]       [description]
     */
    public function head_content($content)
    {
        echo $content;
    }

    /**
     * [storePage Store Page]
     * @param  [type] $atts [description]
     * @return [type]       [description]
     */
    public function storePage($atts)
    {

        global $wpdb;

        $this->enqueue_styles('page');

        if (!$atts) {
            $atts = [];
        }

        /////////////////////////
        /// Store Id Attribute //
        /////////////////////////

        // Try to get from the attributes
        $where_clause = 's.`id` = %d';
        $q_param          = null;

        //  Get value by attribute
        $q_param        = isset($atts['sl-store']) ? intval($atts['sl-store']) : null;

        //  Get value by the $_GET
        if (!$q_param) {
            $q_param   = (isset($_GET['sl-store']) && $_GET['sl-store']) ? $_GET['sl-store'] : null;
        }

        //  Check for the slug when store id is missing
        if (!$q_param) {

            //  For the Slug
            $q_param   = get_query_var('sl-store');

            if ($q_param) {

                // Clear the Slug for SQL injection
                //$q_param = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $q_param), '-'));
                $q_param = sanitize_title($q_param);
                $q_param = preg_replace('/-+/', '-', $q_param);

                $where_clause = 's.`slug` = %s';
            }
            else {

                // If $q_param is missing, trigger a custom action
                do_action('asl_store_details_missing_param');
            }

        }

        if ($q_param) {

            $ASL_PREFIX = ASL_PREFIX;

            // ddl_fields in the query
            $ddl_fields_str = \AgileStoreLocator\Model\Attribute::sql_query_fields();

            //  Run the main query
            $visibility = \AgileStoreLocator\Model\Store::public_visibility_clause('s');
            $query   = "SELECT s.`id`, `title`,  `description`, `street`,  `city`,  `state`, `postal_code`, `country`, `lat`,`lng`,`phone`,  `fax`,`email`,`website`,`logo_id`,{$ASL_PREFIX}storelogos.`path`,`marker_id`,`description_2`,`open_hours`, `ordr`,$ddl_fields_str, `custom`,
                    group_concat(category_id) as categories, lang FROM {$ASL_PREFIX}stores as s
                    LEFT JOIN {$ASL_PREFIX}storelogos ON logo_id = {$ASL_PREFIX}storelogos.id
                    LEFT JOIN {$ASL_PREFIX}stores_categories ON s.`id` = {$ASL_PREFIX}stores_categories.store_id
                    WHERE {$where_clause} AND {$visibility}";

            $results  = $wpdb->get_results($wpdb->prepare($query, [$q_param]));

            //  Only for the correct record
            if ($results && isset($results[0]) && $results[0]->id) {

                //  Template file
                $template_file = 'asl-store-page.php';

                //  Clean the store
                $store_data    =  \AgileStoreLocator\Helper::sanitize_store($results[0]);

                //  Get the Country
                $country = $wpdb->get_results('SELECT country FROM '.ASL_PREFIX.'countries WHERE id = '.$store_data->country);

                $store_data->country = ($country && isset($country[0])) ? esc_attr__($country[0]->country, 'asl_locator') : '';

                // Custom fields pick the gallery
                $custom_fields   = \AgileStoreLocator\Helper::get_custom_fields();
                $gallery_fields  = [];
                $gallery_images  = [];

                if ($custom_fields && is_array($custom_fields)) {
                    foreach ($custom_fields as $field) {
                        if (isset($field['type'], $field['name']) && $field['type'] === 'gallery') {
                            $gallery_fields[] = $field['name'];
                        }
                    }
                }

                //  Custom Field
                if (isset($store_data->custom) && $store_data->custom) {

                    $custom_values = json_decode($store_data->custom, true);

                    if ($custom_values && is_array($custom_values) && count($custom_values) > 0) {
                        foreach ($custom_values as $custom_key => $custom_value) {
                            $store_data->$custom_key = str_replace("\n", '<br>', esc_attr($custom_value));
                        }
                    }
                }

                if ($gallery_fields && isset($custom_values) && is_array($custom_values)) {
                    foreach ($gallery_fields as $field_name) {
                        if (empty($custom_values[$field_name])) {
                            continue;
                        }
                        $field_value = $custom_values[$field_name];
                        if (is_array($field_value)) {
                            $gallery_images = array_merge($gallery_images, $field_value);
                        } else {
                            $gallery_images = array_merge($gallery_images, array_map('trim', explode(',', $field_value)));
                        }
                    }
                }

                $gallery_images = array_values(array_filter(array_map('esc_url', $gallery_images)));
                $store_data->gallery_images = $gallery_images;

                $store_data->description    = wpautop($store_data->description);
                $store_data->description_2  = wpautop($store_data->description_2);

                //  Make the address
                $locality = trim(implode(', ', array_filter([$store_data->city, $store_data->state, $store_data->postal_code, $store_data->country])), ', ');
                $address  = [$store_data->street, $locality];
                $store_data->address = (trim(implode(', ', $address)));

                //  All the configuration
                $all_configs        = \AgileStoreLocator\Helper::get_configs(['store_schema', 'store_page_show_country', 'store_page_address_format', 'zoom', 'map_layout', 'week_hours', 'hide_hours', 'additional_info', 'show_categories', 'gdpr', 'map_vendor', 'tile_provider', 'tile_provider_style', 'tile_provider_api_key', 'maplibre_style_url', 'geoapify_api_key', 'mapbox_access_token', 'map_type', 'search_provider', 'country_restrict', 'minzoom', 'maxzoom']);

                $show_country = ! isset($all_configs['store_page_show_country'])
                    || $all_configs['store_page_show_country'] !== '0';
                $address_format = isset($all_configs['store_page_address_format'])
                    ? trim($all_configs['store_page_address_format'])
                    : '';

                if ($address_format === '') {
                    $display_locality = array_filter([
                        $store_data->city,
                        $store_data->state,
                        $store_data->postal_code,
                        $show_country ? $store_data->country : '',
                    ]);
                    $display_address = array_filter([
                        $store_data->street,
                        implode(', ', $display_locality),
                    ]);
                    $store_data->display_address = implode(', ', $display_address);
                } else {
                    $store_data->display_address = strtr($address_format, [
                        '{street}'      => $store_data->street,
                        '{city}'        => $store_data->city,
                        '{state}'       => $store_data->state,
                        '{postal_code}' => $store_data->postal_code,
                        '{country}'     => $show_country ? $store_data->country : '',
                    ]);
                    $store_data->display_address = preg_replace('/\s+/', ' ', $store_data->display_address);
                    $store_data->display_address = preg_replace('/(?:\s*,\s*){2,}/', ', ', $store_data->display_address);
                    $store_data->display_address = trim($store_data->display_address, " \t\n\r\0\x0B,");
                }

                $store_data->display_address = apply_filters(
                    'asl_filter_store_display_address',
                    $store_data->display_address,
                    $store_data,
                    $all_configs
                );

                //  To display only one parameter
                if (isset($atts['field'])) {

                    $display_column = $atts['field'];

                    //  Return as field
                    if ($display_column == 'categories') {

                        //  filter the numbers
                        $categories = \AgileStoreLocator\Model\Category::get_categories($store_data->lang, 'category_name', $store_data->categories);

                        $store_categories = [];

                        if ($categories) {

                            foreach ($categories as $b) {
                                $store_categories[] = esc_attr($b->category_name);
                            }
                        }

                        return implode(', ', $store_categories);
                    }

                    //  render the open hours
                    if ($display_column == 'open_hours') {


                        $all_configs = $this->_prepare_detail_configs($all_configs, $store_data, $atts);

                        //  Show the closed or not?
                        $show_close_label           = (isset($atts['closed_label']) && $atts['closed_label'] == '1') ? true : false;

                        //  Open hours
                        $store_data->open_hours = \AgileStoreLocator\Helper::openHours($store_data, $all_configs['week_hours'], $show_close_label);
                    }

                    //  Return the map only
                    if ($display_column == 'map') {

                        $all_configs = $this->_prepare_detail_configs($all_configs, $store_data, $atts);

                        $map_html = '
                        <section class="asl-cont asl-store-pg" data-config=\''.json_encode($all_configs).'\'>
                            <div class="sl-container">
                                <div class="sl-row">
                                    <div class="pol-lg-12">
                                        <div class="asl-detail-map"></div>
                                    </div>
                                </div>
                            </div>
                        </section>
                        ';

                        //Load the Scripts
                        $this->enqueue_scripts('detail', $all_configs);

                        return $map_html;
                    }

                    if (isset($store_data->$display_column)) {
                        return $store_data->$display_column;
                    }
                }

                // Apply shortcode map-provider overrides before loading provider assets.
                $all_configs = $this->_prepare_detail_configs($all_configs, $store_data, $atts);

                //Load the Scripts
                $this->enqueue_scripts('detail', $all_configs);

                ////////////////////
                ///Get Categories //
                ////////////////////
                $store_categories = null;

                if (isset($store_data->categories) && $store_data->categories) {

                    //  filter the numbers
                    $categories = \AgileStoreLocator\Model\Category::get_categories($store_data->lang, 'category_name', $store_data->categories);

                    if ($categories) {

                        foreach ($categories as $b) {
                            $store_categories[] = esc_attr($b->category_name);
                        }

                        //  Fill the categories for Schema
                        $store_data->all_categories = $store_categories;

                        //  Keep the full instance
                        $store_data->categories     = $categories;
                    }
                }

                /////////////////////////////
                ///Get the Attribute Names //
                /////////////////////////////

                $ddl_controls  = \AgileStoreLocator\Model\Attribute::get_controls();

                $all_ddl_names = [];

                //  Loop over the controls
                foreach ($ddl_controls as $control_key => $ddl_control) {

                    $ctrl_field = $ddl_control['field'];

                    if (isset($store_data->$ctrl_field) && $store_data->$ctrl_field) {

                        $ctrl_field_values = explode(',', $store_data->$ctrl_field);

                        $names = \AgileStoreLocator\Model\Attribute::get_names_by_ids($control_key, $ctrl_field_values);

                        $all_ddl_names['store_'.$ctrl_field]  = implode(', ', $names);
                    } else {
                        $all_ddl_names['store_'.$ctrl_field] = null;
                    }

                }

                //  make them variables, for backward compatibility
                extract($all_ddl_names);

                //  Open hours
                $store_data->hours = $store_data->open_hours;

                //  Map will appear or not?
                $store_data->map    = (isset($atts['map']) && $atts['map'] == '0') ? false : true;

                //  Show the closed or not?
                $show_close_label           = (isset($atts['closed_label']) && $atts['closed_label'] == '1') ? true : false;

                // Always show individual days on the full store page.
                $all_configs['week_hours'] = '1';

                //  Open hours
                $store_data->open_hours = ($all_configs['hide_hours'] != '1') ? \AgileStoreLocator\Helper::openHours($store_data, $all_configs['week_hours'], $show_close_label) : '';

                // Remove map-only configuration when the map is disabled.
                if (!$store_data->map) {

                    unset($all_configs['zoom']);
                    unset($all_configs['map_layout']);
                    unset($all_configs['week_hours']);
                    unset($all_configs['URL']);
                    unset($all_configs['PLUGIN_URL']);
                }

                //  apply filter to make the store detail accessible
                $store_data     = apply_filters('asl_filter_store_detail', $store_data);

                //  Generate the Google Schema
                $google_schema  = ($all_configs['store_schema'] == '1') ? \AgileStoreLocator\Helper::googleSchema($store_data) : '';

                ob_start();

                // Check for Local Version
                if ($template_file) {

                    if ($theme_file   = locate_template([ $template_file ])) {
                        $template_path = $theme_file;
                    } else {
                        $template_path = ASL_PLUGIN_PATH.'public/partials/'.$template_file;
                    }

                    include $template_path;
                }

                $sl_output = ob_get_contents();

                ob_end_clean();

                return $sl_output;
            }
        }

        return '';
    }

    /**
     * [_prepare_detail_configs Prepare the config of the store detail]
     * @param  [type] $all_configs [description]
     * @param  [type] $store_data  [description]
     * @param  [type] $atts        [description]
     * @return [type]              [description]
     */
    private function _prepare_detail_configs($all_configs, $store_data, $atts)
    {

        // Set default latitude and longitude based on store data
        $all_configs['default_lat'] = $store_data->lat;
        $all_configs['default_lng'] = $store_data->lng;

        // Merge the provided attributes with the current configurations
        $all_configs = shortcode_atts($all_configs, $atts);

        // Add the missing attributes into settings
        $all_configs = array_merge($all_configs, $atts);

        // Filter and escape all the attribute values
        foreach ($all_configs as $config_key => $config_value) {
            $all_configs[$config_key] = esc_attr($config_value);
        }

        // Get the JSON for the Map layout and other configurations
        $all_configs['map_layout'] = $this->_map_layout($all_configs['map_layout']);
        $all_configs['icon']             = \AgileStoreLocator\Helper::getMarkerPath($store_data->marker_id);

        $all_configs['URL']                     = ASL_UPLOAD_URL;
        $all_configs['PLUGIN_URL']      = ASL_URL_PATH;
        $all_configs['store_title']     = $store_data->title;

        return $all_configs;
    }

    /**
     * [storeCards Render the Store Cards]
     * @param  [type] $attrs [description]
     * @return [type]        [description]
     */
    public function storeCards($atts)
    {

        //  Enqueue the CSS of it
        $this->script_name = '-cards';

        //Load the Scripts
        $this->enqueue_scripts('cards');

        //Load the Style
        $this->enqueue_styles('cards');

        $anchor_target = \AgileStoreLocator\Helper::get_configs('target_blank');
        $anchor_target = $anchor_target ? $anchor_target : '_self';

        if (!$atts) {
            $atts = [];
        }

        // Add Sviper Script if slider attribute is enabled
        $slider_enabled = false;
        if (isset($atts['slider']) && $atts['slider']) {

            $slider_enabled = true;
        }

        // Get heading tag for store title
        $heading_tag            = 'h2';

        if (isset($atts['heading_tag']) && $atts['heading_tag']) {

            $heading_tag = esc_attr($atts['heading_tag']);
        }

        // Limit of the Card
        $limit       = isset($atts['limit']) ? intval($atts['limit']) : 10;
        $offset      = isset($atts['offset']) ? intval($atts['offset']) : 0;
        $hide_fields = isset($atts['hide_fields']) ? esc_attr($atts['hide_fields']) : '';
        $hide_fields = explode(',', $hide_fields);

        if (isset($atts['cities'])) {
            $atts['city'] = $atts['cities'];
        }

        //  Get the stores
        $stores = \AgileStoreLocator\Model\Store::get_stores($atts, $limit, $offset, null, false);

        //  Card Template file
        $card_layout = isset($atts['card']) ? $atts['card'] : 'card-01';

        //  Get the config
        $all_configs    = \AgileStoreLocator\Helper::get_configs(['rewrite_slug', 'week_hours']);

        if (isset($all_configs['rewrite_slug']) && $all_configs['rewrite_slug']) {
            $store_base_url = \AgileStoreLocator\Schema\Slug::get_store_base_url();

            if ($store_base_url) {
                $all_configs['rewrite_slug'] = $store_base_url;
            }
        }

        $all_configs['URL']         = ASL_UPLOAD_URL;
        $all_configs['PLUGIN_URL']  = ASL_URL_PATH;

        // Check for Local Version

        // $template_wrapper_file = "asl-cards-wrapper.php";
        $template_wrapper_path  = ASL_PLUGIN_PATH . 'public/partials/asl-cards-wrapper.php';

        $card_partial_file          = "asl-$card_layout.php";

        $average_rating                 = esc_attr__('Average Rating', 'asl_locator');

        if ($card_partial_file) {

            if ($theme_file   = locate_template([ $card_partial_file ])) {
                $card_partial_path = $theme_file;
            } else {
                $card_partial_path = ASL_PLUGIN_PATH . 'public/partials/'.$card_partial_file;
            }

            $sl_output = '<section class="asl-cont asl-store-grid sl-opacity-1">
                                            <div class="sl-container">
                                                <div class="sl-row">';

            // Filter stores data for Stores Output Object
            foreach ($stores as $store_data) {

                //  Make Address
                $locality = trim(implode(', ', array_filter([$store_data->city, $store_data->state, $store_data->postal_code, $store_data->country])), ', ');
                $address  = [$store_data->street, $locality];

                // Rating (Used in Tmpl)
                $store_data->rating = '';

                //  Custom field
                if (isset($store_data->custom) && $store_data->custom) {

                    $custom_fields = json_decode($store_data->custom, true);

                    if ($custom_fields && is_array($custom_fields) && count($custom_fields) > 0) {

                        foreach ($custom_fields as $custom_key => $custom_value) {

                            $store_data->$custom_key = esc_attr($custom_value);
                        }
                    }
                }

                // Complete Store Address
                $store_data->address = (trim(implode(', ', $address)));

                //  URL of the page
                $store_data->url     =  $store_data->slug ? \AgileStoreLocator\Schema\Slug::build_store_detail_url($store_data->slug) : '';

                $direction_path          = urlencode($store_data->address);

                //  Direction via Coordinates
                if (isset($atts['coords_direction'])) {

                    $direction_path = $store_data->lat.','.$store_data->lng;
                    $direction_path = urlencode(trim($direction_path));
                }

                //  Direction URL
                $store_data->direction = 'https://www.google.com/maps/dir/?api=1&destination='.$direction_path;

                // Hide the fields that are turned OFF
                foreach ($hide_fields as $hide_field) {

                    //  Hide the address
                    if ($hide_field == 'address') {

                        unset($store_data->address);
                        unset($store_data->street);
                        unset($store_data->city);
                        unset($store_data->state);
                        unset($store_data->postal_code);

                        $store_data->address = '';
                    } elseif ($hide_field == 'logo') {

                        unset($store_data->path);
                        $store_data->path = '';
                    } else {
                        $store_data->$hide_field = '';
                    }
                }

                if (isset($store_data->path) && $store_data->path) {
                    $store_data->path = ASL_UPLOAD_URL.'Logo/'.$store_data->path;
                }

                $store_data->title_phone_email = ($store_data->title || $store_data->phone || $store_data->email) ? true : false;

                $stores_filtered[] = $store_data;
            }

            ob_start();

            include $template_wrapper_path;

            // get the stream
            $sl_output .= ob_get_contents();

            ob_end_clean();

            //  When there are no stores
            if (count($stores) < 1) {
                $sl_output .= '<p class="text-center w-100 alert-warning alert sl-grid-no-stores">'.esc_attr__('Sorry! there are no stores found!', 'asl_locator').'</p>';
            }

            //  Closing div
            $sl_output .= '</div></div></section>';
        }

        return $sl_output;
    }

    /**
     * [frontendStoreLocator Frontend of Plugin]
     * @param  [type] $atts [description]
     * @return [type]       [description]
     */
    public function frontendStoreLocator($atts)
    {

        global $wpdb, $post;

        //  instance can run only one time
        if ($this->single_run) {
            //return '<p><b>Store Locator instance is already loaded and running on the page, only one instance of store locator can be added on a single page.</b></p>';
        }

        //  first instance executed
        $this->single_run = true;

        $all_configs = $this->get_public_config();

        //  The Upload Directory
        $all_configs['URL']                 = ASL_UPLOAD_URL;
        $all_configs['PLUGIN_URL']  = ASL_URL_PATH;
        $all_configs['site_lang']   = get_locale();

        //  Language
        $lang   =  (isset($all_configs['locale']) && $all_configs['locale'] == '1') ? get_locale() : '';

        if (!$atts) {
            $atts = [];
        } else {

            //  apply filter to change the attributes
            $atts     = apply_filters('asl_filter_locator_attrs', $atts);
        }

        // Normalize template early if provided via shortcode
        if (isset($atts['template'])) {
            $atts['template'] = $this->sanitize_template($atts['template']);
        }

        //  Lang override by attribute
        if (isset($atts['lang']) && strlen($atts['lang']) <= 13) {
            $lang = $atts['lang'];
        }

        //  en_US is default
        if ($lang == 'en' || $lang == 'en_US') {
            $lang = '';
        }

        //  Clean the language code
        if ($lang) {
            $lang         = esc_sql($lang);
        }

        $lang_code      = ($lang == '') ? 'en_US' : $lang;

        //  Merge the shortcodes
        $all_configs  = shortcode_atts($all_configs, $atts);

        //  Add the missing attributes into settings
        $all_configs  = array_merge($all_configs, $atts);

        //  Language code in config, latest
        if ($lang) {
            $all_configs['lang'] = $lang_code;
        }

        //   Change the settings progamatically
        $all_configs = apply_filters('asl_filter_locator_init', $all_configs);

        // These filtering controls are available in Agile Store Locator Pro.
        foreach (['address_ddl', 'brand_special_cascade', 'and_filter', 'image_filter', 'image_filter_title', 'time_switch', 'show_opened'] as $pro_filter) {
            $all_configs[$pro_filter] = '0';
        }
        foreach (['filter_ddl', 'search_2'] as $pro_filter) {
            $all_configs[$pro_filter] = '';
        }
        $all_configs['distance_control'] = '1';
        $all_configs['tabs_layout'] = '0';
        $all_configs['category_marker'] = '0';
        $all_configs['layout'] = '0';

        //  Keep the local language vars synced with programmatic changes.
        if (isset($all_configs['lang']) && strlen($all_configs['lang']) <= 13) {

            $lang = $all_configs['lang'];

            if ($lang == 'en' || $lang == 'en_US') {
                $lang = '';
            }

            if ($lang) {
                $lang = esc_sql($lang);
            }

            $lang_code = ($lang == '') ? 'en_US' : $lang;
        }

        //  Change the API key programatically
        $all_configs['api_key'] = apply_filters('asl_filter_api_key', $all_configs['api_key']);

        //  Check the template to load
        $template = isset($atts['template'])
            ? $atts['template']
            : (isset($all_configs['template']) ? $all_configs['template'] : $this->get_default_template());

        //  Must be a valid template
        $template                            = $this->sanitize_template($template);
        $all_configs['template'] = $template;

        //  Load the secondary cluster library
        if (strpos($template, 'list') === false && $all_configs['cluster'] == '2') {

            wp_enqueue_script($this->AgileStoreLocator.'-cluster');
        }

        // Load the Scripts
        $script_atts = $atts;
        $script_atts['map_vendor'] = isset($all_configs['map_vendor']) ? $all_configs['map_vendor'] : 'google';
        $script_atts['search_provider'] = isset($all_configs['search_provider']) ? $all_configs['search_provider'] : 'automatic';
        $this->enqueue_scripts($template, $script_atts);

        //  for the localization script
        $this->script_name = (in_array($template, ['3', '4', '5'])) ? '-tmpl-'.$template : '-script';

        // MapLibre uses provider-specific runtime handles. Localized variables
        // must be attached to the handle that WordPress actually enqueues.
        if ('maplibre' === strtolower((string) $script_atts['map_vendor'])) {
            $this->script_name = ('3' === (string) $template) ? '-tmpl-3-maplibre' : '-script-maplibre';
        }

        //  List Template
        if (strpos($template, 'list') !== false) {
            $this->script_name = '-tmpl-list';
        }

        //Load the Style
        $this->enqueue_styles($template);

        //  If the GDPR is enabled, dequeue the Google Maps
        if (isset($all_configs['gdpr']) && $all_configs['gdpr'] != '0' && strpos($template, 'list') === false) {

            //  For the new Borlabs, Plugin GDPR will be disabled
            if (defined('BORLABS_COOKIE_VERSION') && version_compare(BORLABS_COOKIE_VERSION, '3', '>') && $all_configs['gdpr'] == '2') {
                $all_configs['gdpr'] = '0';
            } else {
                wp_deregister_script('asl_google_maps');
            }
        }

        $category_clause = '';

        //  select category
        if (isset($atts['select_category'])) {
            $all_configs['select_category'] = $atts['select_category'];
        }

        ////////////////////////////////////////
        ////////The Redirect Attribute Params //
        ////////////////////////////////////////

        $filter_ddls = \AgileStoreLocator\Model\Attribute::get_fields();

        //  the category filter
        $filter_ddls[] = 'category';

        //  the sub-category filter
        $filter_ddls[] = 'sub_category';

        foreach ($filter_ddls as $attr_key) {

            $attr_name = 'sl-'.$attr_key;
            if (isset($_GET[$attr_name]) && $_GET[$attr_name]) {

                if (preg_match('/^[0-9,]+$/', $_GET[$attr_name])) {

                    $all_configs['select_'.$attr_key] = $_GET[$attr_name];
                }
            }
        }

        ////////////////////////////
        // Add the address filter //
        ////////////////////////////
        $address_filters = ['state', 'city', 'postal_code', 'country'];

        foreach ($address_filters as $addr_filter) {

            if (isset($atts[$addr_filter]) && $atts[$addr_filter]) {

                $all_configs[$addr_filter] = $atts[$addr_filter];
            } elseif (isset($_GET['sl-'.$addr_filter]) && $_GET['sl-'.$addr_filter]) {

                $all_configs[$addr_filter] = strip_tags($_GET['sl-'.$addr_filter]);
            }
        }

        if (isset($_GET['sl-addr']) && $_GET['sl-addr']) {

            //$all_configs['default-addr'] = \str_replace( strip_tags($_GET['sl-addr']), "\"", "");
            $all_configs['default-addr'] = esc_attr($_GET['sl-addr']);
        } elseif (isset($atts['sl-addr'])) {

            $all_configs['default-addr'] = $atts['sl-addr'];
            $all_configs['req_coords'] = true;
        }

        if (isset($_GET['lat']) && $_GET['lng']) {

            $all_configs['default_lat'] = $_GET['lat'];
            $all_configs['default_lng'] = $_GET['lng'];
        }
        //  Get the Coordinates
        elseif (isset($all_configs['default-addr']) && $all_configs['default-addr']) {

            $all_configs['req_coords'] = true;
        }

        ////////////////////////////////////////
        ////////The Redirect Attribute ENDING //
        ////////////////////////////////////////

        //  Only show Valid Categories
        if (isset($atts['category'])) {

            $all_configs['category'] = $atts['category'];

            $load_categories = explode(',', $all_configs['category']);

            $the_categories  = [];

            foreach ($load_categories as $_c) {

                if (ctype_digit(strval($_c))) {

                    $the_categories[] = $_c;
                }
            }

            $the_categories = implode(',', $the_categories);

            if ($the_categories) {
                $category_clause = ' id IN ('.$the_categories.')';
            }

            $all_configs['category'] = $the_categories;
        }

        //  Exclude Categories
        if (isset($atts['exclude_categories'])) {

            $all_configs['exclude_categories'] = $atts['exclude_categories'];

            $load_categories = explode(',', $all_configs['exclude_categories']);

            $excluded_categories = [];

            foreach ($load_categories as $_c) {

                if (ctype_digit(strval($_c))) {

                    $excluded_categories[] = $_c;
                }
            }

            $excluded_categories = implode(',', $excluded_categories);

            if ($excluded_categories) {
                $category_clause .= ($category_clause ? ' AND' : '').' id NOT IN ('.$excluded_categories.')';
            }

            $all_configs['exclude_categories'] = $excluded_categories;
        }

        //  Min and Max zoom
        if (isset($atts['maxZoom']) || isset($atts['maxzoom'])) {

            $all_configs['maxzoom'] = isset($atts['maxZoom']) ? $atts['maxZoom'] : $atts['maxzoom'];
        }

        if (isset($atts['minZoom']) || isset($atts['minzoom'])) {

            $all_configs['minzoom'] = isset($atts['minZoom']) ? $atts['minZoom'] : $atts['minzoom'];
        }

        //  For limited markers
        if (isset($atts['stores'])) {

            $all_configs['stores'] = $atts['stores'];
        }

        //  Search 2, Template 0
        if (!isset($atts['search_2']) && !isset($all_configs['search_2'])) {

            $all_configs['search_2'] = false;
        }

        //  Mobile stores limit
        if (isset($atts['mobile_stores_limit']) && is_numeric($atts['mobile_stores_limit'])) {

            $all_configs['mobile_stores_limit'] = $atts['mobile_stores_limit'];
        }

        //  For a fixed radius
        if (isset($atts['fixed_radius']) && is_numeric($atts['fixed_radius'])) {

            $all_configs['fixed_radius'] = $atts['fixed_radius'];
        }

        //echo '<hr>Before: '. esc_html($all_configs['rewrite_slug']) .'<hr>';
        if (isset($all_configs['rewrite_slug']) && $all_configs['rewrite_slug']) {

            $store_base_url = \AgileStoreLocator\Schema\Slug::get_store_base_url();

            if ($store_base_url) {
                $all_configs['rewrite_slug'] = $store_base_url;
            }
        }
        //echo '<hr>After: '. esc_html($all_configs['rewrite_slug']) .'<hr>';

        //ADD The missing parameters
        $default_options = [
            'debug' => '0',
            'pickup' => '0',
            'ship_from' => '0',
            'cluster' => '1',
            'prompt_location' => '2',
            'map_type' => 'roadmap',
            'distance_unit' => 'Miles',
            'zoom' => '9',
            'show_categories' => '1',
            'additional_info' => '1',
            'distance_slider' => '1',
            'layout' => '0',
            'results_layout' => 'left',
            'default_lat' => '-33.947128',
            'default_lng' => '25.591169',
            'map_layout' => '0',
            'infobox_layout' => '0',
            'advance_filter' => '1',
            'color_scheme' => '0',
            'time_switch' => '0',
            'category_marker' => '0',
            'load_all' => '1',
            'head_title' => 'Number Of Shops',
            'font_color_scheme' => '1',
            'template' => '0',
            'color_scheme_1' => '0',
            'api_key' => '',
            'map_vendor' => 'google',
            'tile_provider' => 'geoapify',
            'tile_provider_style' => 'default',
            'tile_provider_api_key' => '',
            'maplibre_style_url' => '',
            'search_provider' => 'automatic',
            'geoapify_api_key' => '',
            'mapbox_access_token' => '',
            'display_list' => '1',
            'hide_search' => '0',
            'full_width' => '0',
            'time_format' => '0',
            'category_title' => 'Category',
            'no_item_text' => 'No Item Found',
            'zoom_li' => '13',
            'single_cat_select' => '0',
            'country_restrict' => '',
            'google_search_type' => '',
            'color_scheme_2' => '0',
            'analytics' => '0',
            'sort_by_bound' => '0',
            'scroll_wheel' => '0',
            'mobile_optimize'   => null,
            'mobile_load_bound' => null,
            'search_type' => '0',
            'places_ui_kit' => '0',
            'search_destin' => '0',
            'full_height' => '',
            'map_language' => '',
            'map_region' => '',
            'sort_by' => '',
            'show_sort' => '1',
            'distance_control' => '0',
            'dropdown_range' => '20,40,60,80,*100',
            'target_blank' => '1',
            'fit_bound' => '1',
            'info_y_offset' => '',
            'cat_sort' => 'ordr',
            'filter_sort' => 'ordr',
            'direction_btn' => '1',
            'action_button_display' => 'icons',
            'print_btn' => '1',
            'tabs_layout' => false,
            'filter_ddl' => '',
            'brand_special_cascade' => '0',
            'branches' => '0',
            'store_schedule' => '0'
        ];

        $all_configs  = array_merge($default_options, $all_configs);

        $dimension_template = $template === '0-legacy' ? '0' : $template;
        $locator_dimensions = \AgileStoreLocator\Helper::customizer_dimensions($dimension_template, $all_configs);
        if ($locator_dimensions['locator-height'] !== '' || $locator_dimensions['locator-phone-height'] !== '') {
            $all_configs['full_height'] = '';
        }
        if ($locator_dimensions['locator-height'] !== '') $all_configs['css_class'] = ($all_configs['css_class'] ?? '') . ' sl-custom-height';
        if ($locator_dimensions['locator-phone-height'] !== '') $all_configs['css_class'] = ($all_configs['css_class'] ?? '') . ' sl-custom-phone-height';
        if ($locator_dimensions['locator-width'] !== '') {
            $all_configs['full_width'] = '0';
            $all_configs['css_class'] = ($all_configs['css_class'] ?? '') . ' sl-custom-width';
        }

        //  Shortcode-overridable labels
        $all_configs['header_title'] = isset($atts['header_title'])
            ? sanitize_text_field($atts['header_title'])
            : asl_esc_lbl('search_loc');
        $all_configs['head_title'] = isset($atts['head_title'])
            ? sanitize_text_field($atts['head_title'])
            : asl_esc_lbl('head_title');
        $all_configs['category_title'] = isset($atts['category_title'])
            ? sanitize_text_field($atts['category_title'])
            : asl_esc_lbl('category_title');
        $all_configs['no_item_text'] = isset($atts['no_item_text'])
            ? sanitize_text_field($atts['no_item_text'])
            : asl_esc_lbl('no_item_text');

        if ($all_configs['sort_by'] == 'distance') {

            $all_configs['sort_by'] = '';
        }

        if (isset($atts['user_center'])) {

            $all_configs['user_center'] = $atts['user_center'];
        }

        //  filter all the attribute values, escape values
        foreach ($all_configs as $config_key => $config_value) {
            $all_configs[$config_key] = esc_attr($config_value);
        }

        // KML is enabled by default for existing installations until explicitly disabled.
        $map_customize = \AgileStoreLocator\Helper::get_setting('map', 'map_customize');
        $map_customize = $map_customize ? $map_customize : '[]';
        $map_customize_data = json_decode($map_customize, true);
        $kml_enabled = !is_array($map_customize_data)
            || !array_key_exists('kml_enabled', $map_customize_data)
            || !empty($map_customize_data['kml_enabled']);
        $supports_kml = strpos((string) $all_configs['template'], 'list') === false
            && strtolower((string) $all_configs['map_vendor']) === 'google';
        $kml_files = ($kml_enabled && $supports_kml) ? \AgileStoreLocator\Helper::get_kml_files() : [];

        if (!empty($kml_files)) {
            $all_configs['kml_files'] = $kml_files;
            $script_handle = $this->AgileStoreLocator.$this->script_name;
            $scripts = wp_scripts();
            if (isset($scripts->registered[$script_handle]) && !in_array($this->AgileStoreLocator.'-kml', $scripts->registered[$script_handle]->deps, true)) {
                $scripts->registered[$script_handle]->deps[] = $this->AgileStoreLocator.'-kml';
            }
            wp_enqueue_script($this->AgileStoreLocator.'-kml');
        }

        //  Filter for the config
        $all_configs    = apply_filters('asl_filter_locator_config', $all_configs);

        // Allow exact address searches to use developer-provided coordinates.
        $search_coordinates = \AgileStoreLocator\Helper::sanitize_search_coordinates(
            apply_filters('asl_filter_search_coordinates', [])
        );

        if ($search_coordinates) {
            $all_configs['search_coordinates'] = $search_coordinates;
        }

        // Get the categories
        list($all_categories, $has_child_categories) = \AgileStoreLocator\Model\Category::get_app_categories($lang, $category_clause);

        //  Same dummy-data switch as load_stores() — pair the bundled sample
        //  categories with the bundled sample stores so their category tags
        //  actually resolve, instead of mixing them with this site's real,
        //  differently-numbered categories. Builder preview only — real
        //  visitors always see Manage Stores data.
        if (\AgileStoreLocator\Model\Preview::is_dummy()) {
            $all_categories = array_map(function($category) {return (object) $category;}, \AgileStoreLocator\Model\Preview::categories());
            $has_child_categories = false;
        }

        //  Has child categories or not?
        $all_configs['has_child_categories'] = $has_child_categories;

        ////////////////////////
        // Get the Attributes //
        ////////////////////////
        $all_attributes = \AgileStoreLocator\Model\Attribute::get_all_attributes_list($lang, $atts);

        //  Must be an array
        if (!$all_attributes || empty($all_attributes)) {
            $all_attributes = [];
        }

        /////////////////////
        // Get the Markers //
        /////////////////////
        $all_markers = [];
        $results         = $wpdb->get_results('SELECT id, marker_name as name,icon FROM '.ASL_PREFIX.'markers');

        foreach ($results as $_result) {
            $all_markers[$_result->id] = $_result;
        }

        //  Get the active Marker
        $active_marker = $wpdb->get_results('SELECT icon FROM '.ASL_PREFIX."markers WHERE marker_name = 'Active' ORDER BY id DESC LIMIT 1");

        if (!array_key_exists('active_marker', $all_configs) && $active_marker && $active_marker[0]) {
            $all_configs['active_marker'] = $active_marker[0]->icon;
        }

        //  Override with shortcode
        if (isset($atts['active_marker'])) {

            $all_configs['active_marker'] = $atts['active_marker'];
        }

        //  Get the JSON for the Map layout
        $all_configs['map_layout'] = $this->_map_layout($all_configs['map_layout']);

        //Load the map customization
        // Customize Map provides the defaults; explicit shortcode controls keep priority.
        if (is_array($map_customize_data) && isset($map_customize_data['map_controls']) && is_array($map_customize_data['map_controls'])) {
            foreach (['cameracontrol', 'zoomcontrol', 'streetviewcontrol', 'fullscreencontrol', 'maptypecontrol'] as $control_key) {
                if (!array_key_exists($control_key, $atts) && isset($map_customize_data['map_controls'][$control_key])) {
                    $all_configs[$control_key] = empty($map_customize_data['map_controls'][$control_key]) ? 'false' : 'true';
                }
            }
        }

        //For Translation
        $words = [
            'label_country'     => asl_esc_lbl('label_country'),
            'label_state'       => asl_esc_lbl('label_state'),
            'label_city'        => asl_esc_lbl('label_city'),
            'ph_countries'      => asl_esc_lbl('ph_countries'),
            'ph_states'         => asl_esc_lbl('ph_states'),
            'ph_cities'         => asl_esc_lbl('ph_cities'),
            'pickup'            => asl_esc_lbl('pickup'),
            'ship_from'         => asl_esc_lbl('ship_from'),
            'direction'         => asl_esc_lbl('direction'),
            'zoom'              => asl_esc_lbl('zoom_label'),
            'detail'            => asl_esc_lbl('website'),
            'select_option'     => asl_esc_lbl('select_option'),
            'search'            => asl_esc_lbl('search'),
            'all_selected'      => asl_esc_lbl('all_selected'),
            'none'              => asl_esc_lbl('none'),
            'all_categories'            => asl_esc_lbl('all_categories'),
            'all_sub_categories'    => asl_esc_lbl('all_sub_categories'),
            'all_brand'         => asl_esc_lbl('all_brand'),
            'all_special'       => asl_esc_lbl('all_special'),
            'all_additional'                => asl_esc_lbl('all_additional'),
            'all_additional_2'          => asl_esc_lbl('all_additional_2'),
            'none_selected'     => asl_esc_lbl('none_selected'),
            'reset_map'         => asl_esc_lbl('reset_map'),
            'reload_map'        => asl_esc_lbl('reload_map'),
            'selected'          => asl_esc_lbl('selected'),
            'current_location'  => asl_esc_lbl('current_location'),
            'your_cur_loc'      => asl_esc_lbl('your_cur_loc'),

            /*Template words*/
            'Miles'             => asl_esc_lbl('miles'),
            'Km'                => asl_esc_lbl('km'),
            'phone'             => asl_esc_lbl('phone'),
            'fax'               => asl_esc_lbl('fax'),
            'directions'        => asl_esc_lbl('app_directions'),
            'distance'          => asl_esc_lbl('distance_title'),
            'read_more'         => asl_esc_lbl('read_more'),
            'hide_more'         => asl_esc_lbl('hide_more'),
            'select_distance'   => asl_esc_lbl('select_distance'),
            'none_distance'     => asl_esc_lbl('none'),
            'cur_dir'           => asl_esc_lbl('cur_dir'),
            'radius_circle'     => asl_esc_lbl('radius_circle'),

            //  Tmpl-3
            'back_to_store'     => asl_esc_lbl('back_to_store'),
            'categories_title'  => asl_esc_lbl('all_categories'),
            'categories_tab'    => asl_esc_lbl('categories_tab'),
            'distance_title'    => asl_esc_lbl('distance_title'),
            'distance_tab'      => asl_esc_lbl('distance_tab'),
            'geo_location_error' => asl_esc_lbl('geo_location_error'),
            'no_found_head'     => asl_esc_lbl('no_found_head'),
            'select_category'   => asl_esc_lbl('select_category'),
            'brand'             => asl_esc_lbl('brand'),
            'special'           => asl_esc_lbl('special'),
            'region'            => asl_esc_lbl('region'),
            'category'          => asl_esc_lbl('category'),
            'within'            => asl_esc_lbl('within'),
            'clear'             => asl_esc_lbl('clear_label'),
            'country'           => asl_esc_lbl('country'),
            'state'             => asl_esc_lbl('state'),
            'in'                            => asl_esc_lbl('in'),
            'desc_title'            => asl_esc_lbl('desc_title'),
            'add_desc_title'    => asl_esc_lbl('add_desc_title'),
            'am'                    => asl_esc_lbl('am'),
            'pm'                    => asl_esc_lbl('pm'),
            'closed'            => asl_esc_lbl('closed'),
            'opened'            => asl_esc_lbl('opened'),
            'dir_btn_title'     => asl_esc_lbl('dir_btn_title'),
            'no_search_item'    => asl_esc_lbl('no_search_item'),
            'perform_search'    => asl_esc_lbl('perform_search'),
            'search_provider_missing' => esc_attr__('Address search is unavailable because no geocoding provider is configured.', 'asl_locator')
        ];

        $all_configs['words']     = $words;

        //  apply filter to change the locator words, ticket #6933
        $all_configs['words']     = apply_filters('asl_filter_locator_words', $words);

        $all_configs['version']   = $this->version;
        $all_configs['days']      = ['sun' => asl_esc_lbl('sun'), 'mon' => asl_esc_lbl('mon'), 'tue' => asl_esc_lbl('tue'), 'wed' => asl_esc_lbl('wed'),'thu' => asl_esc_lbl('thu'), 'fri' => asl_esc_lbl('fri'), 'sat' => asl_esc_lbl('sat')];

        //  Additional Attributes
        $filter_ddl_temp   = (isset($all_configs['filter_ddl']) && $all_configs['filter_ddl']) ? $all_configs['filter_ddl'] : null;
        $filter_ddl              = [];

        if ($filter_ddl_temp) {

            //  Get all the controls
            $controls = \AgileStoreLocator\Model\Attribute::get_controls();

            $filter_ddl_temp = explode(',', $filter_ddl_temp);

            foreach ($controls as $control) {
                if (!in_array($control['field'], $filter_ddl_temp)) {
                    continue;
                }
                $filter_ddl[$control['field']] = $control['label'];
            }
        }

        //  SHOW/Hide Custom CSS
        $css_code = '';

        //  Code codes for the CSS
        $css_template = ($all_configs['template'] === '0-legacy') ? '0' : $all_configs['template'];
        $css_code .= \AgileStoreLocator\Helper::generate_tmpl_css($css_template);
        $dimension_css = '';
        foreach ($locator_dimensions as $key => $value) {
            if ($value !== '') $dimension_css .= '--sl-' . $key . ':' . $value . ';';
        }
        if ($dimension_css !== '') $css_code .= 'body #asl-storelocator.asl-cont.asl-template-' . $template . '{' . $dimension_css . '}';

        $css_code .= '#asl-storelocator.asl-cont .sl-act-btns--icons .sl-act-btn-text {display: none;}';
        $css_code .= '#asl-storelocator.asl-cont .sl-act-btns--text i {display: none;}';
        $css_code .= '#asl-storelocator.asl-cont .sl-act-btns--both .btn {gap: 6px;}';

        //  Hide the direction button
        if ($all_configs['direction_btn'] == '0') {
            $css_code .= '.asl-cont .sl-direction,.asl-cont .s-direction, .asl-buttons .directions {display: none !important;}';
        }

        //  Hide the direction button
        if (isset($all_configs['zoom_btn']) && $all_configs['zoom_btn'] == '0') {
            $css_code .= '.asl-buttons .zoomhere {display: none !important;}';
        }

        //  Hide the Print button
        if (isset($all_configs['print_btn']) && $all_configs['print_btn'] == '0') {
            $css_code .= '.asl-p-cont .asl-print-btn,.asl-cont .asl-print-btn {display: none !important;}';
        }

        //  Hide the search controls and remove the space reserved above the list.
        if (isset($all_configs['hide_search']) && $all_configs['hide_search'] == '1') {
            if (in_array($all_configs['template'], ['0', '0-legacy'], true) && $all_configs['advance_filter'] == '1') {
                $css_code .= '#asl-storelocator.asl-cont .asl-wrapper .Filter_section .search_filter {display: none;}';
            }

            $css_code .= '#asl-storelocator.asl-p-cont .Filter_section,#asl-storelocator.asl-cont .Filter_section .search_filter,#asl-storelocator.asl-cont .sl-main-row .asl-panel .search_filter,#asl-storelocator.asl-cont.asl-template-3 .sl-filter-sec {display: none !important;}';
            $css_code .= '#asl-storelocator.asl-cont .sl-main-row .asl-panel .asl-panel-inner {top: 0 !important;}';

            //if ($all_configs['template'] == '2') {}
            $css_code .= '.asl-cont .search_filter,#asl-storelocator.asl-cont.asl-template-5 .asl-addr-search {display: none !important;}';
        }

        //  Only show stores when marker is clicked
        if (strpos($all_configs['template'], 'list') === false && $all_configs['first_load'] == '7') {

            $all_configs['first_load'] = '1';
            $css_code .= '.asl-p-cont .sl-item,.asl-cont .sl-item {display: none !important;}.asl-p-cont .sl-item.highlighted,.asl-cont .sl-item.highlighted {display: flex !important;}';
        }

        ///////////////////////////////////
        // Is Cache Enabled for Language //
        ///////////////////////////////////
        $cache_settings = \AgileStoreLocator\Helper::getSettings('cache');

        //  make it empty array when not saved
        if (!$cache_settings) {
            $cache_settings = [];
        }

        //  When enabled
        if (isset($cache_settings[$lang_code]) && $cache_settings[$lang_code] == '1') {

            $all_configs['cache']       = '1';
            $all_configs['cache_ver'] = $cache_settings[$lang_code.'-ver'];
        } else {
            $all_configs['cache']       = null;
        }

        //  disable the cache
        if (isset($atts['cache']) && $atts['cache'] == '0') {
            $all_configs['cache'] = null;
        }

        ob_start();

        $template_file = null;

        switch ($all_configs['template']) {

            case '0-legacy':

                $template_file = 'template-frontend-0-legacy.php';
                break;

            case '7':

                if ($all_configs['color_scheme'] < 0 && $all_configs['color_scheme'] > 9) {
                    $all_configs['color_scheme'] = 0;
                }

                $template_file = 'template-frontend-7.php';
                break;

            case '6':

                if ($all_configs['color_scheme'] < 0 && $all_configs['color_scheme'] > 9) {
                    $all_configs['color_scheme'] = 0;
                }

                $template_file = 'template-frontend-6.php';
                break;

            case '5':

                if ($all_configs['color_scheme'] < 0 && $all_configs['color_scheme'] > 9) {
                    $all_configs['color_scheme'] = 0;
                }

                $template_file = 'template-frontend-5.php';
                break;

            case '4':

                if ($all_configs['color_scheme'] < 0 && $all_configs['color_scheme'] > 9) {
                    $all_configs['color_scheme'] = 0;
                }

                $template_file = 'template-frontend-4.php';
                break;

            case '3':

                if ($all_configs['color_scheme_3'] < 0 && $all_configs['color_scheme_3'] > 9) {
                    $all_configs['color_scheme_3'] = 0;
                }

                $template_file = 'template-frontend-3.php';
                break;

            case '2':
                if ($all_configs['color_scheme_2'] < 0 && $all_configs['color_scheme_2'] > 9) {
                    $all_configs['color_scheme_2'] = 0;
                }

                $template_file = 'template-frontend-2.php';
                break;

            case '1':
                if ($all_configs['color_scheme_1'] < 0 && $all_configs['color_scheme_1'] > 9) {
                    $all_configs['color_scheme_1'] = 0;
                }

                $template_file = 'template-frontend-1.php';
                break;

            case 'list':

                if ($all_configs['color_scheme'] < 0 && $all_configs['color_scheme'] > 9) {
                    $all_configs['color_scheme'] = 0;
                }

                $atts['no_script'] = 0;
                $template_file       = 'template-frontend-list.php';

                break;

            case 'list-2':

                if ($all_configs['color_scheme'] < 0 && $all_configs['color_scheme'] > 9) {
                    $all_configs['color_scheme'] = 0;
                }

                $atts['no_script'] = 0;
                $template_file       = 'template-frontend-list-2.php';

                break;

            default:

                if ($all_configs['color_scheme'] < 0 && $all_configs['color_scheme'] > 9) {
                    $all_configs['color_scheme'] = 0;
                }

                $template_file = 'template-frontend-0.php';

                break;
        }

        // Google-backed search needs consent before the locator can initialize.
        // Keep its full-widget prompt visible; only independent MapLibre shells
        // can initialize behind a map-only consent prompt.
        $gdpr_search_provider = strtolower((string) ($all_configs['search_provider'] ?? 'automatic'));
        $gdpr_google_search = in_array($gdpr_search_provider, ['google', 'google_new', 'google_legacy'], true)
            || (in_array($gdpr_search_provider, ['automatic', 'auto'], true)
                && in_array((string) ($all_configs['search_type'] ?? '0'), ['0', '3'], true));
        $maplibre_map_only_gdpr = (string) ($all_configs['gdpr'] ?? '0') === '1'
            && strtolower((string) ($all_configs['map_vendor'] ?? 'google')) === 'maplibre'
            && !$gdpr_google_search;

        // Customization of Template file
        if ($template_file) {

            if ($theme_file   = locate_template([ $template_file ])) {
                $template_path = $theme_file;
            } else {
                $template_path = ASL_PLUGIN_PATH.'public/partials/'.$template_file;
            }

            include $template_path;
        }

        $sl_output = ob_get_contents();

        ob_end_clean();

        $title_nonce = wp_create_nonce('asl_remote_nonce');

        //  Get the template infobox & infobar
        $asl_tmpls = \AgileStoreLocator\Helper::get_template_views($all_configs);

        //  Save the templates
        $this->localize_scripts($this->AgileStoreLocator.$this->script_name, 'asl_tmpls', $asl_tmpls);

        //  Inject the template
        //wp_add_inline_script($this->AgileStoreLocator.'-lib', $this->get_local_script_data(), 'before');

        //  Start Localizing again
        $this->localize_scripts($this->AgileStoreLocator.$this->script_name, 'ASL_REMOTE', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => $title_nonce,
            'default_lang'  => get_locale(),
            'lang'                  => $lang,
            // So the store-list AJAX call below can identify itself as part
            // of this same authenticated Builder preview (see Preview::is_dummy()
            // and data-source.js) — real visitors never have these GET params,
            // so this stays empty for them and they always get Manage Stores data.
            'preview'       => isset($_GET['asl-customizer-preview']) ? '1' : '',
            'preview_nonce' => isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '',
            'preview_data'  => isset($_GET['preview_data']) ? sanitize_text_field(wp_unslash($_GET['preview_data'])) : '',
        ]);

        //  Since version 4.9.15
        $all_categories   = apply_filters('asl_filter_locator_categories', $all_categories);

        // since version 4.10.15
        $all_attributes   = apply_filters('asl_filter_locator_attributes', $all_attributes);

        $script_configs = $all_configs;
        if ('maplibre' === strtolower((string) $script_atts['map_vendor'])) {
            $map_language = trim((string) ($all_configs['map_language'] ?? ''));
            if ($map_language === '') {
                $wpml_language = apply_filters('wpml_current_language', null);
                $map_language = is_string($wpml_language) && trim($wpml_language) !== ''
                    ? trim($wpml_language)
                    : get_locale();
            }
            $script_configs['maplibre_label_language'] = $map_language;
        }
        $script_configs['free_version'] = '1';
        $script_configs['layout'] = '0';
        if ($script_configs['template'] === '0-legacy') {
            $script_configs['template_variant'] = '0-legacy';
            $script_configs['template'] = '0';
        }

        $this->localize_scripts($this->AgileStoreLocator.$this->script_name, 'asl_configuration', $script_configs);
        $this->localize_scripts($this->AgileStoreLocator.$this->script_name, 'asl_categories', $all_categories);
        $this->localize_scripts($this->AgileStoreLocator.$this->script_name, 'asl_attributes', $all_attributes);

        $this->localize_scripts($this->AgileStoreLocator.$this->script_name, 'asl_markers', $all_markers);
        $this->localize_scripts($this->AgileStoreLocator.$this->script_name, '_asl_map_customize', (($map_customize) ? [$map_customize] : []));

        /*
        //  Inject script with inline_script
        //wp_add_inline_script( $this->AgileStoreLocator.$this->script_name, $this->get_local_script_data(), 'before');

        //  For some reason, if the configuration is not loading up
        if(isset($all_configs['load_vars'])) {
            $sl_output = $sl_output.$this->get_local_script_data(true);
        }
        */

        return $sl_output;
    }

    /**
     * [_map_layout Return the JSON for the Map layout]
     * @param  [type] $layout_code [description]
     * @return [type]              [description]
     */
    private function _map_layout($layout_code)
    {

        global $wpdb;

        /// Get the map configuration
        switch ($layout_code) {

            //
            case '-1':
                return '[]';
                break;

                //25-blue-water
            case '0':
                return '[{featureType:"administrative",elementType:"labels.text.fill",stylers:[{color:"#444444"}]},{featureType:"landscape",elementType:"all",stylers:[{color:"#f2f2f2"}]},{featureType:"poi",elementType:"all",stylers:[{visibility:"off"}]},{featureType:"road",elementType:"all",stylers:[{saturation:-100},{lightness:45}]},{featureType:"road.highway",elementType:"all",stylers:[{visibility:"simplified"}]},{featureType:"road.arterial",elementType:"labels.icon",stylers:[{visibility:"off"}]},{featureType:"transit",elementType:"all",stylers:[{visibility:"off"}]},{featureType:"water",elementType:"all",stylers:[{color:"#46bcec"},{visibility:"on"}]}]';
                break;

                //Flat Map
            case '1':
                return '[{"featureType": "poi.business","stylers": [{"visibility": "off"}]},{featureType:"landscape",elementType:"all",stylers:[{visibility:"on"},{color:"#f3f4f4"}]},{featureType:"landscape.man_made",elementType:"geometry",stylers:[{weight:.9},{visibility:"off"}]},{featureType:"poi.park",elementType:"geometry.fill",stylers:[{visibility:"on"},{color:"#83cead"}]},{featureType:"road",elementType:"all",stylers:[{visibility:"on"},{color:"#ffffff"}]},{featureType:"road",elementType:"labels",stylers:[{visibility:"off"}]},{featureType:"road.highway",elementType:"all",stylers:[{visibility:"on"},{color:"#fee379"}]},{featureType:"road.arterial",elementType:"all",stylers:[{visibility:"on"},{color:"#fee379"}]},{featureType:"water",elementType:"all",stylers:[{visibility:"on"},{color:"#7fc8ed"}]}]';
                break;

                //Icy Blue
            case '2':
                return '[{stylers:[{hue:"#2c3e50"},{saturation:250}]},{featureType:"road",elementType:"geometry",stylers:[{lightness:50},{visibility:"simplified"}]},{featureType:"road",elementType:"labels",stylers:[{visibility:"off"}]}]';
                break;

                //Pale Dawn
            case '3':
                return '[{featureType:"administrative",elementType:"all",stylers:[{visibility:"on"},{lightness:33}]},{featureType:"landscape",elementType:"all",stylers:[{color:"#f2e5d4"}]},{featureType:"poi.park",elementType:"geometry",stylers:[{color:"#c5dac6"}]},{featureType:"poi.park",elementType:"labels",stylers:[{visibility:"on"},{lightness:20}]},{featureType:"road",elementType:"all",stylers:[{lightness:20}]},{featureType:"road.highway",elementType:"geometry",stylers:[{color:"#c5c6c6"}]},{featureType:"road.arterial",elementType:"geometry",stylers:[{color:"#e4d7c6"}]},{featureType:"road.local",elementType:"geometry",stylers:[{color:"#fbfaf7"}]},{featureType:"water",elementType:"all",stylers:[{visibility:"on"},{color:"#acbcc9"}]}]';
                break;

                //cladme
            case '4':
                return '[{featureType:"administrative",elementType:"labels.text.fill",stylers:[{color:"#444444"}]},{featureType:"landscape",elementType:"all",stylers:[{color:"#f2f2f2"}]},{featureType:"poi",elementType:"all",stylers:[{visibility:"off"}]},{featureType:"road",elementType:"all",stylers:[{saturation:-100},{lightness:45}]},{featureType:"road.highway",elementType:"all",stylers:[{visibility:"simplified"}]},{featureType:"road.arterial",elementType:"labels.icon",stylers:[{visibility:"off"}]},{featureType:"transit",elementType:"all",stylers:[{visibility:"off"}]},{featureType:"water",elementType:"all",stylers:[{color:"#4f595d"},{visibility:"on"}]}]';
                break;

                //light monochrome
            case '5':
                return '[{featureType:"administrative.locality",elementType:"all",stylers:[{hue:"#2c2e33"},{saturation:7},{lightness:19},{visibility:"on"}]},{featureType:"landscape",elementType:"all",stylers:[{hue:"#ffffff"},{saturation:-100},{lightness:100},{visibility:"simplified"}]},{featureType:"poi",elementType:"all",stylers:[{hue:"#ffffff"},{saturation:-100},{lightness:100},{visibility:"off"}]},{featureType:"road",elementType:"geometry",stylers:[{hue:"#bbc0c4"},{saturation:-93},{lightness:31},{visibility:"simplified"}]},{featureType:"road",elementType:"labels",stylers:[{hue:"#bbc0c4"},{saturation:-93},{lightness:31},{visibility:"on"}]},{featureType:"road.arterial",elementType:"labels",stylers:[{hue:"#bbc0c4"},{saturation:-93},{lightness:-2},{visibility:"simplified"}]},{featureType:"road.local",elementType:"geometry",stylers:[{hue:"#e9ebed"},{saturation:-90},{lightness:-8},{visibility:"simplified"}]},{featureType:"transit",elementType:"all",stylers:[{hue:"#e9ebed"},{saturation:10},{lightness:69},{visibility:"on"}]},{featureType:"water",elementType:"all",stylers:[{hue:"#e9ebed"},{saturation:-78},{lightness:67},{visibility:"simplified"}]}]';
                break;

                //mostly grayscale
            case '6':
                return '[{featureType:"administrative",elementType:"all",stylers:[{visibility:"on"},{lightness:33}]},{featureType:"administrative",elementType:"labels",stylers:[{saturation:"-100"}]},{featureType:"administrative",elementType:"labels.text",stylers:[{gamma:"0.75"}]},{featureType:"administrative.neighborhood",elementType:"labels.text.fill",stylers:[{lightness:"-37"}]},{featureType:"landscape",elementType:"geometry",stylers:[{color:"#f9f9f9"}]},{featureType:"landscape.man_made",elementType:"geometry",stylers:[{saturation:"-100"},{lightness:"40"},{visibility:"off"}]},{featureType:"landscape.natural",elementType:"labels.text.fill",stylers:[{saturation:"-100"},{lightness:"-37"}]},{featureType:"landscape.natural",elementType:"labels.text.stroke",stylers:[{saturation:"-100"},{lightness:"100"},{weight:"2"}]},{featureType:"landscape.natural",elementType:"labels.icon",stylers:[{saturation:"-100"}]},{featureType:"poi",elementType:"geometry",stylers:[{saturation:"-100"},{lightness:"80"}]},{featureType:"poi",elementType:"labels",stylers:[{saturation:"-100"},{lightness:"0"}]},{featureType:"poi.attraction",elementType:"geometry",stylers:[{lightness:"-4"},{saturation:"-100"}]},{featureType:"poi.park",elementType:"geometry",stylers:[{color:"#c5dac6"},{visibility:"on"},{saturation:"-95"},{lightness:"62"}]},{featureType:"poi.park",elementType:"labels",stylers:[{visibility:"on"},{lightness:20}]},{featureType:"road",elementType:"all",stylers:[{lightness:20}]},{featureType:"road",elementType:"labels",stylers:[{saturation:"-100"},{gamma:"1.00"}]},{featureType:"road",elementType:"labels.text",stylers:[{gamma:"0.50"}]},{featureType:"road",elementType:"labels.icon",stylers:[{saturation:"-100"},{gamma:"0.50"}]},{featureType:"road.highway",elementType:"geometry",stylers:[{color:"#c5c6c6"},{saturation:"-100"}]},{featureType:"road.highway",elementType:"geometry.stroke",stylers:[{lightness:"-13"}]},{featureType:"road.highway",elementType:"labels.icon",stylers:[{lightness:"0"},{gamma:"1.09"}]},{featureType:"road.arterial",elementType:"geometry",stylers:[{color:"#e4d7c6"},{saturation:"-100"},{lightness:"47"}]},{featureType:"road.arterial",elementType:"geometry.stroke",stylers:[{lightness:"-12"}]},{featureType:"road.arterial",elementType:"labels.icon",stylers:[{saturation:"-100"}]},{featureType:"road.local",elementType:"geometry",stylers:[{color:"#fbfaf7"},{lightness:"77"}]},{featureType:"road.local",elementType:"geometry.fill",stylers:[{lightness:"-5"},{saturation:"-100"}]},{featureType:"road.local",elementType:"geometry.stroke",stylers:[{saturation:"-100"},{lightness:"-15"}]},{featureType:"transit.station.airport",elementType:"geometry",stylers:[{lightness:"47"},{saturation:"-100"}]},{featureType:"water",elementType:"all",stylers:[{visibility:"on"},{color:"#acbcc9"}]},{featureType:"water",elementType:"geometry",stylers:[{saturation:"53"}]},{featureType:"water",elementType:"labels.text.fill",stylers:[{lightness:"-42"},{saturation:"17"}]},{featureType:"water",elementType:"labels.text.stroke",stylers:[{lightness:"61"}]}]';
                break;

                //turquoise water
            case '7':
                return '[{stylers:[{hue:"#16a085"},{saturation:0}]},{featureType:"road",elementType:"geometry",stylers:[{lightness:100},{visibility:"simplified"}]},{featureType:"road",elementType:"labels",stylers:[{visibility:"off"}]}]';
                break;

                //unsaturated browns
            case '8':
                return '[{elementType:"geometry",stylers:[{hue:"#ff4400"},{saturation:-68},{lightness:-4},{gamma:.72}]},{featureType:"road",elementType:"labels.icon"},{featureType:"landscape.man_made",elementType:"geometry",stylers:[{hue:"#0077ff"},{gamma:3.1}]},{featureType:"water",stylers:[{hue:"#00ccff"},{gamma:.44},{saturation:-33}]},{featureType:"poi.park",stylers:[{hue:"#44ff00"},{saturation:-23}]},{featureType:"water",elementType:"labels.text.fill",stylers:[{hue:"#007fff"},{gamma:.77},{saturation:65},{lightness:99}]},{featureType:"water",elementType:"labels.text.stroke",stylers:[{gamma:.11},{weight:5.6},{saturation:99},{hue:"#0091ff"},{lightness:-86}]},{featureType:"transit.line",elementType:"geometry",stylers:[{lightness:-48},{hue:"#ff5e00"},{gamma:1.2},{saturation:-23}]},{featureType:"transit",elementType:"labels.text.stroke",stylers:[{saturation:-64},{hue:"#ff9100"},{lightness:16},{gamma:.47},{weight:2.7}]}]';
                break;

            case '9':

                $custom_map_style = \AgileStoreLocator\Helper::get_setting('map_style', 'map_style');

                if ($custom_map_style) {
                    return \AgileStoreLocator\Helper::sanitize_custom_map_style($custom_map_style, '[]');
                }

                break;

                //turquoise water
            default:
                return '[{"featureType":"administrative","elementType":"all","stylers":[{"visibility":"on"},{"lightness":33}]},{"featureType":"landscape","elementType":"all","stylers":[{"color":"#f2e5d4"}]},{"featureType":"poi.park","elementType":"geometry","stylers":[{"color":"#c5dac6"}]},{"featureType":"poi.park","elementType":"labels","stylers":[{"visibility":"on"},{"lightness":20}]},{"featureType":"road","elementType":"all","stylers":[{"lightness":20}]},{"featureType":"road.highway","elementType":"geometry","stylers":[{"color":"#c5c6c6"}]},{"featureType":"road.arterial","elementType":"geometry","stylers":[{"color":"#e4d7c6"}]},{"featureType":"road.local","elementType":"geometry","stylers":[{"color":"#fbfaf7"}]},{"featureType":"water","elementType":"all","stylers":[{"visibility":"on"},{"color":"#acbcc9"}]}]';
                break;
        }

        return '[]';
    }

    /**
     * [have_matching_address Get all the matching from the description_2 zipcodes]
     * @param  [type] $zip_code [description]
     * @return [type]           [description]
     */
    public function have_matching_address($zip_code)
    {

        global $wpdb;

        $zip_code           = sanitize_text_field($zip_code);

        $selected_store = \AgileStoreLocator\Helper::get_store(null, "s.description_2 LIKE '%".$wpdb->esc_like($zip_code) ."%'");

        // When we have a store perform redirection
        if ($selected_store && $selected_store->website) {

            header('Location:'.$selected_store->website);
            die;
        }
    }

    /**
       * Overrides the default list and map column configurations based on user-provided attributes.
       *
       * @param  array $attrs The user-provided attributes (e.g., md="5,7" lg="4,8").
       * @param  array &$list_column Reference to the default list column array to be modified.
       * @param  array &$map_column  Reference to the default map column array to be modified.
       */
    private function overrideColumnConfigs($attrs, &$list_column, &$map_column)
    {

        // Handle the 'md' attribute
        if (isset($attrs['md']) && !empty($attrs['md'])) {
            $sizes = explode(',', $attrs['md']);
            $list_column['md'] = (int)$sizes[0];
            $map_column['md'] = isset($sizes[1]) ? (int)$sizes[1] : 12 - $list_column['md'];

            // If one column is full-width, set the other to full-width as well
            if ($list_column['md'] == 12 || $map_column['md'] == 12) {

                $list_column['md'] = 12;
                $map_column['md']  = 12;
            }
        }

        // Handle the 'lg' attribute
        if (isset($attrs['lg']) && !empty($attrs['lg'])) {
            $sizes = explode(',', $attrs['lg']);
            $list_column['lg'] = (int)$sizes[0];
            $map_column['lg'] = isset($sizes[1]) ? (int)$sizes[1] : 12 - $list_column['lg'];

            // If one column is full-width, set the other to full-width as well
            if ($list_column['lg'] == 12 || $map_column['lg'] == 12) {

                $list_column['lg'] = 12;
                $map_column['lg'] = 12;
            }
        }

        // Handle the 'xl' attribute
        if (isset($attrs['xl']) && !empty($attrs['xl'])) {
            $sizes = explode(',', $attrs['xl']);
            $list_column['xl'] = (int)$sizes[0];
            $map_column['xl'] = isset($sizes[1]) ? (int)$sizes[1] : 12 - $list_column['xl'];

            // If one column is full-width, set the other to full-width as well
            if ($list_column['xl'] == 12 || $map_column['xl'] == 12) {

                $list_column['xl'] = 12;
                $map_column['xl'] = 12;
            }
        }
    }

    /**
     * [createColClasses description]
     * @param  [type] $md_cols [description]
     * @param  [type] $lg_cols [description]
     * @return [type]          [description]
     */
    private function createColClasses($list_column, $map_column)
    {

        $list_classes = '';
        $map_classes = '';

        // Iterate over breakpoints
        foreach ($list_column as $breakpoint => $list_size) {
            $map_size = isset($map_column[$breakpoint]) ? $map_column[$breakpoint] : 0;

            // Ensure the sum equals 12, or handle full-width cases
            if ($list_size === 12 && $map_size === 12) {
                // Both columns are full-width
                $list_classes .= "pol-{$breakpoint}-12 ";
                $map_classes .= "pol-{$breakpoint}-12 ";
            } elseif ($list_size > 0 && $map_size > 0) {
                // Normal case where both have values
                $total_size = $list_size + $map_size;
                if ($total_size > 12) {
                    $map_size = 12 - $list_size; // Adjust map size to ensure total is 12
                } elseif ($total_size < 12) {
                    $map_size += (12 - $total_size); // Add the difference to map size
                }
                $list_classes .= "pol-{$breakpoint}-{$list_size} ";
                $map_classes .= "pol-{$breakpoint}-{$map_size} ";
            } elseif ($list_size > 0) {
                // List column has size, map is zero
                $list_classes .= "pol-{$breakpoint}-{$list_size} ";
            } elseif ($map_size > 0) {
                // Map column has size, list is zero
                $map_classes .= "pol-{$breakpoint}-{$map_size} ";
            }
        }

        // Handle breakpoints that are in $map_column but not in $list_column
        foreach ($map_column as $breakpoint => $map_size) {
            if (!isset($list_column[$breakpoint]) && $map_size > 0) {
                // Build the classes
                $map_classes .= "pol-{$breakpoint}-{$map_size} ";
            }
        }

        // Return both strings as an array
        return [trim($list_classes), trim($map_classes)];
    }

    /**
     * [localize_scripts description]
     * @param  [type] $script_name [description]
     * @param  [type] $variable    [description]
     * @param  [type] $data        [description]
     * @return [type]              [description]
     */
    public function localize_scripts($script_name, $variable, $data)
    {

        //$this->scripts_data[] = [$variable, $data];

        //  Since version 4.10.7
        wp_localize_script($script_name, $variable, $data);
    }

    /**
     * [get_local_script_data Render the scripts data]
     * @return [type] [description]
     */
    public function get_local_script_data($with_tags = false)
    {

        $scripts = '';

        foreach ($this->scripts_data as $script_data) {

            $scripts .= 'var '.$script_data[0].' = '.(($script_data[1] && !empty($script_data[1])) ? wp_json_encode($script_data[1]) : "''").';';
        }

        //  With script tags
        if ($with_tags) {

            $scripts = "<script type='text/javascript' id='agile-store-locator-script-js'>".$scripts.'</script>';
        }

        //  Clear it
        $this->scripts_data = [];

        return $scripts;
    }
}

//  Create the Alias for the ASL-WC
class_alias('\AgileStoreLocator\Frontend\App', 'AgileStoreLocator_Public');
