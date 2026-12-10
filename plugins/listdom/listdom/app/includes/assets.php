<?php

class LSD_Assets extends LSD_Base
{
    public static array $params = [];
    public array $settings = [];

    public function __construct()
    {
        // General Settings
        $this->settings = LSD_Options::settings();
    }

    public function init()
    {
        // Include needed assets (CSS, JavaScript etc.) in the WordPress backend
        add_action('admin_enqueue_scripts', [$this, 'admin'], 0);
        add_action('admin_enqueue_scripts', [$this, 'command_palette'], 20);

        // Include needed assets (CSS, JavaScript etc.) in the WordPress frontend
        add_action('wp_enqueue_scripts', [$this, 'site'], 0);

        // Add custom styles to header
        add_action('wp_head', [$this, 'CSS'], 9999);

        // Register Listdom function to be called in WordPress footer hook
        if (is_admin()) add_action('admin_footer', [$this, 'load_footer'], 9999);
        else add_action('wp_footer', [$this, 'load_footer'], 9999);

        // Load Google Maps async
        add_filter('script_loader_tag', [$this, 'async_googlemaps'], 99, 2);

        // Elementor
        add_action('elementor/editor/after_enqueue_scripts', function ()
        {
            wp_enqueue_script('lsd-elementor-editor', $this->lsd_asset_url('js/elementor-editor.min.js'), ['jquery'], LSD_Assets::version());
            wp_enqueue_style('lsd-elementor-editor', $this->lsd_asset_url('css/elementor-editor.min.css'), [], LSD_Assets::version());
        });

        // Elementor
        add_action('elementor/frontend/after_enqueue_scripts', function ()
        {
            // Selective asset loading can leave editor previews without the map callback runtime.
            if (\Elementor\Plugin::instance()->editor->is_edit_mode() && !wp_script_is('lsd-frontend', 'enqueued')) $this->site(true);

            $this->isotope();

            // The editor preview frame already owns the Google API; AJAX widget renders reuse it.
            if (!wp_doing_ajax() || !\Elementor\Plugin::instance()->editor->is_edit_mode()) $this->googlemaps();
            $this->leaflet();

            wp_enqueue_script('lsd-elementor-preview', $this->lsd_asset_url('js/elementor-preview.min.js'), ['jquery', 'lsd-frontend'], LSD_Assets::version(), true);
        });

        // Bricks Builder Preview
        add_action('wp_enqueue_scripts', function ()
        {
            if (function_exists('bricks_is_builder') && bricks_is_builder())
            {
                $this->bricks();
            }
        }, 0);
    }

    public function site(bool $force = false)
    {
        // Check to see if we should include the assets or not
        if (!$force && !$this->should_include()) return;

        $frontend_dependencies = ['jquery', 'jquery-ui-core', 'jquery-ui-sortable', 'jquery-ui-slider', 'jquery-ui-autocomplete'];

        if ($this->advanced_datetimepicker_enabled())
        {
            $this->flatpickr();
            $frontend_dependencies[] = 'lsd-flatpickr';
        }

        // Notifications are used throughout the frontend bundle.
        $this->toast();
        $frontend_dependencies[] = 'webilia-ui-v1-toast';
        if (LSD_Dashboard::is_dashboard())
        {
            $this->modal();
            $frontend_dependencies[] = 'webilia-ui-v1-modal';
        }

        $has_elementor_dashboard = LSD_Dashboard::has_elementor_dashboard();
        if (LSD_Main::is_grecaptcha_enabled($this->settings)) $this->grecaptcha(true);
        if ($has_elementor_dashboard) $this->iconpicker();

        // Include Listdom frontend script file
        LSD_Countdown::enqueue();
        $frontend_dependencies[] = 'lsd-countdown';
        wp_enqueue_script('lsd-frontend', $this->lsd_asset_url('js/frontend.min.js'), $frontend_dependencies, $this->version(), true);

        // Localize Vars
        $this->localize();

        // Include Listdom frontend CSS file
        wp_enqueue_style('lsd-frontend', $this->lsd_asset_url('css/frontend.min.css'), [], $this->version());

        // RTL Style
        if (is_rtl()) wp_enqueue_style('lsd-frontend-rtl', $this->lsd_asset_url('css/frontend-rtl.min.css'), ['lsd-frontend'], $this->version());

        if (LSD_Dashboard::is_dashboard()) $this->media();

        // Include Personalize Assets
        $personalize = new LSD_Personalize();
        $personalize->assets();

        // Include Listdom font-awesome assets
        $this->fontawesome();

        $page = get_queried_object();
        $portal_key = LSD_Portal::current_page_key();
        $shortcode = LSD_Portal::definitions()[$portal_key][1] ?? '';
        $account_only = $shortcode !== '' && $page instanceof WP_Post && trim($page->post_content) === '[' . $shortcode . ']';
        if ($account_only && in_array($portal_key, ['login', 'register', 'forgot'], true)
            && apply_filters('lsd_portal_light_auth_assets', true, $portal_key)) return;

        // Include OWL
        $this->owl(['lsd-frontend']);

        // Include Color Picker
        $this->pickr();

        // Include Lightbox
        $this->lightbox();

        // Include Select2
        $this->select2();

        // Include light-slider
        $this->lightslider();

        // Include no-ui-slider
        $this->nouislider();

    }

    /**
     * Enqueue the core frontend assets for an isolated builder preview.
     *
     * The Divi 5 preview is rendered through a REST request, so the normal
     * wp_enqueue_scripts hook is not guaranteed to run. Keep the same script
     * dependencies and localized runtime data as the regular frontend path.
     */
    public function divi5_preview(): void
    {
        $frontend_dependencies = ['jquery', 'jquery-ui-core', 'jquery-ui-sortable', 'jquery-ui-slider', 'jquery-ui-autocomplete'];

        $this->toast();
        $frontend_dependencies[] = 'webilia-ui-v1-toast';

        if ($this->advanced_datetimepicker_enabled())
        {
            $this->flatpickr();
            $frontend_dependencies[] = 'lsd-flatpickr';
        }

        LSD_Countdown::enqueue();
        $frontend_dependencies[] = 'lsd-countdown';
        wp_enqueue_script('lsd-frontend', $this->lsd_asset_url('js/frontend.min.js'), $frontend_dependencies, $this->version(), true);
        $this->localize();
        wp_enqueue_style('lsd-frontend', $this->lsd_asset_url('css/frontend.min.css'), [], $this->version());

        if (is_rtl()) wp_enqueue_style('lsd-frontend-rtl', $this->lsd_asset_url('css/frontend-rtl.min.css'), ['lsd-frontend'], $this->version());

        $personalize = new LSD_Personalize();
        $personalize->assets();
    }

    public function admin()
    {
        $screen = get_current_screen();
        $block_editor = $screen && method_exists($screen, 'is_block_editor') && $screen->is_block_editor();
        $include_backend = $this->should_include('backend');

        // Listdom block previews may use the shared icon font.
        if ($block_editor && !$include_backend) $this->icons();

        // Native Listdom blocks provide their own editor assets on unrelated post types.
        if ($block_editor && !$include_backend) return;

        // Include Listdom backend CSS file for WordPress
        wp_enqueue_style('lsd-wp-backend', $this->lsd_asset_url('css/wp-backend.min.css'), [], $this->version());

        // Check to see if we should include the assets or not
        if (!$include_backend) return;

        $this->toast();
        $backend_dependencies = ['jquery', 'jquery-ui-core', 'jquery-ui-sortable', 'jquery-ui-draggable', 'jquery-ui-droppable', 'jquery-ui-autocomplete'];
        $backend_dependencies[] = 'webilia-ui-v1-toast';
        if ($this->is_template_builder_screen($screen) || strpos($screen->base, 'listdom-settings') !== false || strpos($screen->base, 'listdom-ix') !== false)
        {
            $this->modal();
            $backend_dependencies[] = 'webilia-ui-v1-modal';
        }

        if ($this->advanced_datetimepicker_enabled())
        {
            $this->flatpickr();
            $backend_dependencies[] = 'lsd-flatpickr';
        }

        // Charts in the Analytics backend bundle need Chart.js before they initialize.
        $screen = get_current_screen();
        if ($screen && $screen->id === 'listdom_page_listdom-analytics'
            && isset(apply_filters('lsd_addons', [])['stats'])
            && class_exists(\LSDPACSTS\Aggregates::class) && method_exists(\LSDPACSTS\Aggregates::class, 'series'))
        {
            wp_enqueue_script('lsd-chartjs', $this->lsd_asset_url('packages/chartjs/chart.umd.min.js'), [], '4.5.1', true);
            $backend_dependencies[] = 'lsd-chartjs';
        }

        // Include Listdom backend script file
        wp_enqueue_script('lsd-backend', $this->lsd_asset_url('js/backend.min.js'), $backend_dependencies, $this->version(), true);

        $icon_options = [];
        $fonts = LSD_Icons::get();
        foreach ($fonts as $font => $code) $icon_options[] = ['value' => $font, 'label' => $font];

        // Localize Vars
        wp_localize_script('lsd-backend', 'lsd', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'announcements_nonce' => wp_create_nonce('lsd_announcements'),
            'advanced_datetimepicker' => $this->advanced_datetimepicker_enabled() ? 1 : 0,
            'startOfWeek' => (int) get_option('start_of_week', 0),
            'datepicker_format' => (isset($this->settings['datepicker_format']) && trim((string) $this->settings['datepicker_format']) ? $this->settings['datepicker_format'] : 'yyyy-mm-dd'),
            'timepicker_format' => (isset($this->settings['timepicker_format']) ? (int) $this->settings['timepicker_format'] : 24),
            'i18n_field_search' => esc_html__('Add the “More Options” fields in the row below', 'listdom'),
            'i18n_field_delete' => esc_html__('Click twice to delete', 'listdom'),
            'i18n_announcements_dismiss_failed' => esc_html__('Announcement could not be dismissed.', 'listdom'),
            'i18n_field_label' => esc_html__('Label', 'listdom'),
            'i18n_menu_access' => esc_html__('Access', 'listdom'),
            'i18n_menu_content' => esc_html__('Content', 'listdom'),
            'i18n_placeholder_label' => esc_html__('Enter the menu name', 'listdom'),
            'i18n_placeholder_slug' => esc_html__('Enter the menu Slug', 'listdom'),
            'i18n_placeholder_icon' => esc_html__('Enter the icon class', 'listdom'),
            'i18n_description_label' => esc_html__('This is the label for your menu item.', 'listdom'),
            'i18n_description_slug' => esc_html__('Provide a unique slug for this menu.', 'listdom'),
            'i18n_description_icon' => esc_html__('Select the icon.', 'listdom'),
            'i18n_description_content' => esc_html__('Type dashboard content, You can also use shortcodes.', 'listdom'),
            'icon_options' => $icon_options,
            'i18n_toast_close' => __('Dismiss notification', 'listdom'),
            'i18n_dialog_close' => __('Close dialog', 'listdom'),
            'i18n_confirm_title' => __('Confirm action', 'listdom'),
            'i18n_confirm' => __('Confirm', 'listdom'),
            'i18n_cancel' => __('Cancel', 'listdom'),
        ]);

        // WP Editor
        wp_enqueue_editor();

        // Include Listdom backend CSS file
        wp_enqueue_style('lsd-backend', $this->lsd_asset_url('css/backend.min.css'), [], $this->version());

        // WordPress Media
        $this->media();

        // Include Listdom font-awesome assets
        $this->fontawesome();

        // Include Color Picker
        $this->colorpicker();

        // Include Select2
        $this->select2();

        // Template Builder assets
        if ($this->is_template_builder_screen()) $this->template_builder();

        // Include Assets
        do_action('lsd_admin_assets');
    }

    public function command_palette()
    {
        if (!function_exists('wp_enqueue_command_palette_assets') || !wp_script_is('wp-core-commands', 'enqueued')) return;

        wp_enqueue_script(
            'lsd-command-palette',
            $this->lsd_asset_url('js/command-palette.min.js'),
            ['wp-core-commands', 'wp-data', 'wp-element', 'wp-api-fetch'],
            $this->version(),
            true
        );

        wp_localize_script('lsd-command-palette', 'lsdCommandPalette', [
            'nonce' => wp_create_nonce('wp_rest'),
        ]);
    }

    protected function is_template_builder_screen($screen = null): bool
    {
        if (!$screen && function_exists('get_current_screen')) $screen = get_current_screen();
        if (!$screen || $screen->post_type !== LSD_Base::PTYPE_TEMPLATE) return false;
        if ($screen->base === 'edit') return true;
        if ($screen->base !== 'post') return false;

        $template_id = isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0;
        return !$template_id || !LSD_PTypes_Template::is_gutenberg_template($template_id);
    }

    protected function template_builder()
    {
        $template_builder_version = @filemtime($this->lsd_asset_path('js/template-builder.js')) ?: LSD_Assets::version();

        $this->iconpicker();

        wp_enqueue_script('lsd-nicescroll', $this->lsd_asset_url('packages/nicescroll/jquery.nicescroll.min.js'), ['jquery'], $this->version(), true);
        wp_enqueue_script('lsd-template', $this->lsd_asset_url('js/template-builder.js'), ['jquery', 'jquery-ui-draggable', 'jquery-ui-droppable', 'jquery-ui-sortable', 'lsd-backend', 'lsd-nicescroll'], $template_builder_version, true);
    }

    public function CSS()
    {
        // Add Custom Styles
        $styles = LSD_Options::styles();
        if (!isset($styles['CSS'])) return;

        $CSS = (string) $styles['CSS'];
        if (!trim($CSS)) return;

        // Avoid breaking out of the style tag accidentally.
        $CSS = str_ireplace(['<style>', '</style>'], '', $CSS);

        echo '<style>' . $CSS . '</style>';
    }

    public function fontawesome(): bool
    {
        // Fontawesome is disabled!
        if (isset($this->settings['fontawesome_status']) && !$this->settings['fontawesome_status']) return false;

        // Include the font icons
        wp_enqueue_style('fontawesome', $this->lsd_asset_url('packages/font-awesome/css/font-awesome.min.css'), [], LSD_Assets::version());
        return true;
    }

    public function owl($deps = [])
    {
        // Scripts
        wp_enqueue_script('owl', $this->lsd_asset_url('packages/owl-carousel/owl.carousel.min.js'), $deps, LSD_Assets::version());
    }

    public function isotope()
    {
        // Scripts
        wp_enqueue_script('isotope', $this->lsd_asset_url('packages/isotope/isotope.pkgd.min.js'), [], LSD_Assets::version());
    }

    public function grecaptcha(bool $explicit = false)
    {
        // Scripts
        $url = $explicit ? 'https://www.google.com/recaptcha/api.js?render=explicit' : 'https://www.google.com/recaptcha/api.js';
        wp_enqueue_script('google-recaptcha', $url);
    }

    public function iconpicker()
    {
        // Include the icon-picker JS file
        wp_enqueue_script('jquery-fonticonpicker', $this->lsd_asset_url('packages/font-iconpicker/jquery.fonticonpicker.min.js'), ['jquery'], LSD_Assets::version());
    }

    public function colorpicker()
    {
        // Include WordPress color picker JavaScript file
        wp_enqueue_script('wp-color-picker');

        // Include WordPress color picker CSS file
        wp_enqueue_style('wp-color-picker');
    }

    public function pickr()
    {
        wp_enqueue_script('pickr', $this->lsd_asset_url('packages/pickr/pickr.min.js'), [], LSD_Assets::version());
        wp_enqueue_style('pickr', $this->lsd_asset_url('packages/pickr/pickr.min.css'), [], LSD_Assets::version());
    }

    public function flatpickr(): void
    {
        wp_enqueue_script('lsd-flatpickr', $this->lsd_asset_url('packages/flatpickr/flatpickr.min.js'), [], LSD_Assets::version(), true);
        wp_enqueue_style('lsd-flatpickr', $this->lsd_asset_url('packages/flatpickr/flatpickr.min.css'), [], LSD_Assets::version());
    }

    public static function lightslider()
    {
        $base = new LSD_Base();

        // Include LightSlider JavaScript file
        wp_enqueue_script('lightslider', $base->lsd_asset_url('packages/lightslider/js/lightslider.min.js'), [], LSD_Assets::version());

        // Include LightSlider CSS file
        wp_enqueue_style('lightslider', $base->lsd_asset_url('packages/lightslider/css/lightslider.min.css'), [], LSD_Assets::version());
    }

    public static function select2()
    {
        $base = new LSD_Base();

        // Include Select2 JavaScript file
        wp_enqueue_script('select2', $base->lsd_asset_url('packages/select2/select2.full.min.js'), ['jquery'], LSD_Assets::version());

        // Include Select2 CSS file
        wp_enqueue_style('select2', $base->lsd_asset_url('packages/select2/select2.min.css'), [], LSD_Assets::version());
    }

    public static function nouislider()
    {
        $base = new LSD_Base();

        // Include no-ui-slider JavaScript file
        wp_enqueue_script('no-ui-slider', $base->lsd_asset_url('packages/nouislider/nouislider.min.js'), [], LSD_Assets::version());

        // Include no-ui-slider CSS file
        wp_enqueue_style('no-ui-slider', $base->lsd_asset_url('packages/nouislider/nouislider.min.css'), [], LSD_Assets::version());
    }

    public static function lightbox()
    {
        $base = new LSD_Base();

        // Simple Lightbox
        wp_enqueue_script('simplelightbox', $base->lsd_asset_url('packages/simplelightbox/simple-lightbox.jquery.min.js'), [], LSD_Assets::version());
        wp_enqueue_style('simplelightbox', $base->lsd_asset_url('packages/simplelightbox/simple-lightbox.min.css'), [], LSD_Assets::version());

        // Featherlight
        wp_enqueue_script('featherlight', $base->lsd_asset_url('packages/featherlight/fl.min.js'), [], LSD_Assets::version());
        wp_enqueue_style('featherlight', $base->lsd_asset_url('packages/featherlight/fl.min.css'), [], LSD_Assets::version());
    }

    public static function media()
    {
        // WordPress Media Thickbox
        wp_enqueue_media();
    }

    public function moment()
    {
        // Include Moment JavaScript file
        wp_enqueue_script('moment');
    }

    public function daterangepicker()
    {
        // Builder previews can render date fields before frontend assets are enqueued.
        if (!wp_script_is('lsd-frontend', 'registered') || !wp_style_is('lsd-frontend', 'registered')) $this->site(true);

        // Include Date Range Picker JavaScript file
        wp_enqueue_script('date-range-picker', $this->lsd_asset_url('packages/date-range-picker/drp.min.js'), ['moment', 'lsd-frontend'], LSD_Assets::version());

        // Include Date Range Picker CSS file
        wp_enqueue_style('date-range-picker', $this->lsd_asset_url('packages/date-range-picker/drp.min.css'), ['lsd-frontend'], LSD_Assets::version());
    }

    public function icons()
    {
        \Webilia\UI\WordPress\Assets::enqueue(['icons'], plugins_url('vendor/webilia/ui', LSD_ABSPATH . '/listdom.php'));
    }

    public function toast(): void
    {
        \Webilia\UI\WordPress\Assets::enqueue(['toast'], plugins_url('vendor/webilia/ui', LSD_ABSPATH . '/listdom.php'));
    }

    public function modal(): void
    {
        \Webilia\UI\WordPress\Assets::enqueue(['modal'], plugins_url('vendor/webilia/ui', LSD_ABSPATH . '/listdom.php'));
    }

    public static function api()
    {
        $base = new LSD_Base();

        // Dependencies
        $dependencies = [];

        if (is_admin()) $dependencies[] = 'lsd-backend';
        else $dependencies[] = 'lsd-frontend';

        // Enqueue the JS API
        wp_enqueue_script('lsd-api', $base->lsd_asset_url('js/api.min.js'), $dependencies, LSD_Assets::version(), true);
    }

    public static function map($draw = false)
    {
        // Map Component
        if (!LSD_Components::map()) return;

        // Map Provider
        $provider = LSD_Map_Provider::get();

        if ($provider === LSD_MP_GOOGLE) self::googlemaps();
        else if ($provider === LSD_MP_LEAFLET) self::leaflet($draw);
    }

    protected function bricks(): void
    {
        $frontend_dependencies = ['jquery', 'jquery-ui-core', 'jquery-ui-sortable', 'jquery-ui-slider', 'jquery-ui-autocomplete'];

        if ($this->advanced_datetimepicker_enabled())
        {
            $this->flatpickr();
            $frontend_dependencies[] = 'lsd-flatpickr';
        }

        // Builder preview uses frontend notifications.
        $this->toast();
        $frontend_dependencies[] = 'webilia-ui-v1-toast';

        // Frontend Assets
        LSD_Countdown::enqueue();
        $frontend_dependencies[] = 'lsd-countdown';
        wp_enqueue_script('lsd-frontend', $this->lsd_asset_url('js/frontend.min.js'), $frontend_dependencies, $this->version(), true);
        $this->localize();

        wp_enqueue_style('lsd-frontend', $this->lsd_asset_url('css/frontend.min.css'), [], $this->version());

        if (is_rtl()) wp_enqueue_style('lsd-frontend-rtl', $this->lsd_asset_url('css/frontend-rtl.min.css'), ['lsd-frontend'], $this->version());

        $personalize = new LSD_Personalize();
        $personalize->assets();

        $this->fontawesome();

        $this->isotope();
        $this->googlemaps();
        $this->leaflet();

        // Ensure map assets and info-windows render in builder preview
        self::map();
    }

    protected function localize(): void
    {
        wp_localize_script('lsd-frontend', 'lsd', apply_filters('lsd_frontend_options', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'advanced_datetimepicker' => $this->advanced_datetimepicker_enabled() ? 1 : 0,
            'startOfWeek' => (int) get_option('start_of_week', 0),
            'datepicker_format' => (isset($this->settings['datepicker_format']) && trim((string) $this->settings['datepicker_format']) ? $this->settings['datepicker_format'] : 'yyyy-mm-dd'),
            'timepicker_format' => (isset($this->settings['timepicker_format']) ? (int) $this->settings['timepicker_format'] : 24),
            'i18n_message_send_failed' => esc_html__('Unable to send your message. Please try again.', 'listdom'),
            'i18n_search_options' => __('Search options', 'listdom'),
            'i18n_clear_selection' => __('Clear selections', 'listdom'),
            'i18n_done' => __('Done', 'listdom'),
            'i18n_review_submit_failed' => esc_html__('Unable to submit your review. Please try again.', 'listdom'),
            'i18n_checkout_failed' => esc_html__('Unable to complete checkout. Please try again.', 'listdom'),
            'i18n_toast_close' => __('Dismiss notification', 'listdom'),
            'i18n_dialog_close' => __('Close dialog', 'listdom'),
            'i18n_confirm_title' => __('Confirm action', 'listdom'),
            'i18n_confirm' => __('Confirm', 'listdom'),
            'i18n_cancel' => __('Cancel', 'listdom'),
        ]));
    }

    protected function advanced_datetimepicker_enabled(): bool
    {
        return isset($this->settings['advanced_datetimepicker']) && (int) $this->settings['advanced_datetimepicker'] === 1;
    }

    public static function leaflet($draw = false): bool
    {
        // Include Leaflet Javascript API
        $leaflet_include = apply_filters('lsd_leaflet_include', LSD_Components::map());
        if (!$leaflet_include) return false;

        $base = new LSD_Base();

        // Dependencies
        $dependencies = [];

        if (is_admin())
        {
            // Admin/AJAX map requests can run before backend assets are registered.
            if (wp_script_is('lsd-backend', 'registered')) $dependencies[] = 'lsd-backend';
        }
        else $dependencies[] = 'lsd-frontend';

        // Enqueue the CSS
        wp_enqueue_style('leaflet', $base->lsd_asset_url('packages/leaflet/leaflet.css'), [], LSD_Assets::version());

        // Enqueue the JS API
        wp_enqueue_script('leaflet', $base->lsd_asset_url('packages/leaflet/leaflet.js'), $dependencies, LSD_Assets::version());

        /**
         * - Loads only if clustering is enabled by filter or if you decide to always include it.
         * - Important: cluster script must depend on leaflet.
         */
        $cluster = apply_filters('lsd_leaflet_marker_cluster_include', true);
        if ($cluster)
        {
            wp_enqueue_style(
                'leaflet-marker-cluster',
                $base->lsd_asset_url('packages/leaflet/cluster.css'),
                ['leaflet'],
                LSD_Assets::version()
            );

            wp_enqueue_style(
                'leaflet-marker-cluster-default',
                $base->lsd_asset_url('packages/leaflet/cluster.default.css'),
                ['leaflet-marker-cluster'],
                LSD_Assets::version()
            );

            wp_enqueue_script(
                'leaflet-marker-cluster',
                $base->lsd_asset_url('packages/leaflet/leaflet.cluster.js'),
                ['leaflet'],
                LSD_Assets::version(),
                true
            );

            // Ensure any later leaflet add-ons use marker cluster if needed
            $dependencies[] = 'leaflet';
            $dependencies[] = 'leaflet-marker-cluster';
        }

        if ($draw)
        {
            // Add Leaflet to Dependencies
            $dependencies[] = 'leaflet';

            // Enqueue the CSS
            wp_enqueue_style('leaflet-draw', $base->lsd_asset_url('packages/leaflet/leaflet.draw.css'), [], LSD_Assets::version());

            // Enqueue the JS API
            wp_enqueue_script('leaflet-draw', $base->lsd_asset_url('packages/leaflet/leaflet.draw.js'), $dependencies, LSD_Assets::version(), true);
        }

        $omnivore = apply_filters('lsd_leaflet_omnivore_include', false);
        if ($omnivore)
        {
            // Add Leaflet to Dependencies
            $dependencies[] = 'leaflet';

            wp_enqueue_script(
                'leaflet-omnivore',
                $base->lsd_asset_url('packages/leaflet/leaflet.omnivore.js'),
                $dependencies,
                LSD_Assets::version(),
                true
            );
        }

        return true;
    }

    public static function googlemaps(): bool
    {
        // Include Google Maps Javascript API
        $gm_include = apply_filters('lsd_gm_include', LSD_Components::map());
        if (!$gm_include) return false;

        // Listdom Settings
        $settings = LSD_Options::settings();

        // Dependencies
        $dependencies = [];

        if (is_admin())
        {
            // Google Maps can be requested from admin/AJAX contexts where backend assets are not loaded.
            if (wp_script_is('lsd-backend', 'registered')) $dependencies[] = 'lsd-backend';
        }
        else $dependencies[] = 'lsd-frontend';

        // Keep the drawing library available for draw-search controls on Google maps shortcodes.
        // Google removed DrawingManager from Maps JS API 3.65+, so pin to 3.64 until draw search is migrated.
        $libraries = ['places', 'drawing'];

        // Enqueue the API
        wp_enqueue_script('googlemaps', '//maps.googleapis.com/maps/api/js?v=3.64&loading=async&libraries=' . implode(',', $libraries) . '&callback=listdom_googlemaps_callback' . (isset($settings['googlemaps_api_key']) && trim($settings['googlemaps_api_key']) ? '&key=' . urlencode($settings['googlemaps_api_key']) : ''), $dependencies);

        return true;
    }

    public static function print()
    {
        $base = new LSD_Base();

        // Enqueue Print JS
        wp_enqueue_script('lsd-print', $base->lsd_asset_url('js/print.min.js'), [], LSD_Assets::version(), true);

        // Enqueue Print CSS
        wp_enqueue_style('lsd-print', $base->lsd_asset_url('css/print.min.css'), [], LSD_Assets::version(), 'print');
    }

    public function async_googlemaps($tag, $handle)
    {
        if ('googlemaps' !== $handle && 'richmarker-script' !== $handle) return $tag;

        return str_replace(' src=', ' async="async" defer="defer" src=', $tag);
    }

    public function get_googlemap_style($style)
    {
        // Get Style Path
        $path = $this->lsd_asset_path('map-styles/' . $style . '.json');

        // File Does Not Exist
        if (!LSD_File::exists($path)) return apply_filters('lsd_mapstyles_json', "''", $style);

        // Return the Style
        return LSD_File::read($path);
    }

    public static function footer($string)
    {
        self::params($string);
    }

    public static function footerOrPreview($string)
    {
        global $lsd_divi5_preview_request;
        if (!empty($lsd_divi5_preview_request) || (class_exists(\Elementor\Plugin::class) && \Elementor\Plugin::instance()->editor->is_edit_mode())) echo $string;
        else self::footer($string);
    }

    public static function update_address_bar(bool $update, int $id): void
    {
        // No need to add anything
        if ($update) return;

        self::footer('<script>window.lsd_update_page_address = window.lsd_update_page_address || {}; window.lsd_update_page_address["' . $id . '"] = false;</script>');
    }

    public static function params($param, $key = 'footer')
    {
        // Closure
        if ($param instanceof Closure)
        {
            ob_start();
            call_user_func($param);
            $param = ob_get_clean();
        }

        $key = (string) $key;
        $param = (string) $param;

        // Invalid Key & Param
        if (trim($param) === '' || trim($key) === '') return;

        // Register the key for removing PHP notices
        if (!isset(self::$params[$key])) self::$params[$key] = [];

        // Add it to the params
        self::$params[$key][] = $param;
    }

    public function load_footer()
    {
        if (!isset(self::$params['footer']) || !is_array(self::$params['footer']) || !count(self::$params['footer'])) return;

        // Remove duplicate strings
        $strings = array_unique(self::$params['footer']);

        // Print the assets in the footer
        foreach ($strings as $string) echo PHP_EOL . $string . PHP_EOL;
    }

    public function should_include($client = 'frontend')
    {
        // Always return true for frontend
        if ($client === 'frontend')
        {
            if (apply_filters('lsd_force_include_frontend_assets', false, $client)) return true;
            if (LSD_Portal::current_page_key() !== '') return true;

            // If global settings is on return true
            if (!isset($this->settings['assets']['load']) || $this->settings['assets']['load']) return true;

            $security_page = get_queried_object();
            if ($security_page instanceof WP_Post && has_shortcode($security_page->post_content, 'listdom-account-security')) return true;

            // If it's a listdom page return true
            if (LSD_Base::is_listdom_page()) return true;

            // Queried Object
            $query = get_queried_object();

            // Is Post
            if ($query instanceof WP_Post)
            {
                $config = $this->settings['assets'][$query->post_type] ?? [];

                if (is_array($config) && isset($config['load']) && !$config['load'])
                {
                    // Empty Items
                    if (!isset($config['items']) || (is_array($config['items']) && !count($config['items']))) return false;

                    // Not Matched
                    if (is_array($config['items']) && !in_array($query->ID, $config['items'])) return false;
                }
            }

            // Is Term
            if ($query instanceof WP_Term)
            {
                $config = $this->settings['assets'][$query->taxonomy] ?? [];

                if (is_array($config) && isset($config['load']) && !$config['load'])
                {
                    // Empty Items
                    if (!isset($config['items']) || (is_array($config['items']) && !count($config['items']))) return false;

                    // Not Matched
                    if (is_array($config['items']) && !in_array($query->term_id, $config['items'])) return false;
                }
            }

            return true;
        }
        else
        {
            // Current Screen
            $screen = get_current_screen();

            $base = $screen->base;
            $post_type = $screen->post_type;
            $taxonomy = $screen->taxonomy;

            // The site tagline checklist item targets WordPress General Settings.
            if ($base === 'options-general' && current_user_can('manage_options')
                && isset($_GET['lsd_checklist_focus']) && $_GET['lsd_checklist_focus'] === '1') return true;

            // It's one of Listdom taxonomy pages
            if (trim($taxonomy) && in_array($taxonomy, $this->taxonomies())) return true;

            // It's one of Listdom post type pages
            if (trim($post_type) && in_array($post_type, $this->postTypes())) return true;

            // It's one of Listdom pages or the pages that Listdom should work fine
            if (trim($base))
            {
                foreach ([
                    'listdom-settings',
                    'listdom-blueprints',
                    'listdom-ix',
                    LSD_Base::WELCOME_SLUG,
                    'listdom-connect',
                    'listdom-analytics',
                    LSD_Notifications_Logs::SLUG,
                    'listdom-launch-checklist',
                    'toplevel_page_listdom',
                    'widgets',
                    'plugins',
                ] as $menu_id)
                {
                    if (strpos($base, $menu_id) !== false) return true;
                }
            }

            return apply_filters('lsd_should_include_backend', false);
        }
    }

    public static function version(): string
    {
        $version = LSD_VERSION;
        if (defined('WP_DEBUG') && WP_DEBUG) $version .= '.' . time();

        return $version;
    }
}
