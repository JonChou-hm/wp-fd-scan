<?php
if (!defined('ABSPATH')) exit;

class MimaMenu_Admin {

    public function __construct() {
        // Process MimaMenu admin form submissions before admin page output starts.
        add_action('admin_init', [$this, 'handle_page_actions']);

        // Enqueue admin assets for MimaMenu pages only
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function handle_page_actions() {
        if (!is_admin() || !mimamenu_user_can_manage_plugin()) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing value.
        if (empty($_GET['page'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing value.
        $page = sanitize_key(wp_unslash($_GET['page']));
        $map = [
            'mimamenu_restaurant_profile' => ['class-mimamenu-page-restaurant-profile.php', 'MimaMenu_Page_Restaurant_Profile'],
            'mimamenu_menus' => ['class-mimamenu-page-menus.php', 'MimaMenu_Page_Menus'],
            'mimamenu_theme_customizer' => ['class-mimamenu-page-theme-customizer.php', 'MimaMenu_Page_Theme_Customizer'],
        ];

        if (function_exists('mimamenu_is_pro_enabled') && mimamenu_is_pro_enabled()) {
            $map['mimamenu_ordering'] = ['class-mimamenu-page-ordering.php', 'MimaMenu_Page_Ordering'];
            $map['mimamenu_delivery_zones'] = ['class-mimamenu-page-delivery-zones.php', 'MimaMenu_Page_Delivery_Zones'];
        }

        if (empty($map[$page])) {
            return;
        }

        require_once MIMAMENU_PATH . 'src/Admin/Pages/' . $map[$page][0];

        $class = $map[$page][1];
        if (!class_exists($class)) {
            return;
        }

        $instance = new $class();
        if (method_exists($instance, 'handle_post')) {
            $instance->handle_post();
        }
    }

    public function enqueue_assets($hook) {
        // Load CSS only on MimaMenu admin pages.
        // We rely on the ?page= slug because the WP $hook differs for top-level vs submenu pages.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing value.
        if (empty($_GET['page'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing value.
        $page = sanitize_key(wp_unslash($_GET['page']));
        if (strpos($page, 'mimamenu_') !== 0) {
            return;
        }

        // Core styling shared across pages (cards, buttons, grids).
        wp_enqueue_style('mimamenu-admin-style', MIMAMENU_URL . 'assets/css/admin-style.css', [], MIMAMENU_VERSION);
        wp_enqueue_style('mimamenu-admin-overview', MIMAMENU_URL . 'assets/css/admin-overview.css', ['mimamenu-admin-style'], MIMAMENU_VERSION);

        // Per-page assets.
        if ($page === 'mimamenu_overview') {
            wp_enqueue_script('mimamenu-admin-overview', MIMAMENU_URL . 'assets/js/admin-overview.js', ['jquery'], MIMAMENU_VERSION, true);
        }
    }

    // Loader helper: include class file and call ->render()
    private function load_page($file, $class) {

        require_once MIMAMENU_PATH . 'src/Admin/Pages/' . $file;

        if (!class_exists($class)) {
            echo 'Class ' . esc_html($class) . ' not found';
            return;
        }

        $page = new $class();

        if (!method_exists($page, 'render')) {
            echo 'Render() not found in ' . esc_html($class);
            return;
        }

        $page->render();
    }


    // Render a Pro gate for features that are not included in the free build.
    private function render_pro_gate_page($feature) {
        if (function_exists('mimamenu_render_pro_gate')) {
            echo mimamenu_render_pro_gate($feature); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns escaped HTML.
            return;
        }

        echo '<div class="wrap"><h1>' . esc_html($feature) . '</h1><p>' . esc_html__('This feature is available in Mima Menu Builder Pro.', 'mima-menu-builder') . '</p></div>';
    }


    // Overview
    public function render_overview_page() {
        $this->load_page('class-mimamenu-page-overview.php', 'MimaMenu_Page_Overview');
    }

    // Categories
    public function render_categories_page() {
        $this->load_page('class-mimamenu-page-categories.php', 'MimaMenu_Page_Categories');
    }

    // Menus
    public function render_menus_page() {
        $this->load_page('class-mimamenu-page-menus.php', 'MimaMenu_Page_Menus');
    }

    // Items
    public function render_items_page() {
        $this->load_page('class-mimamenu-page-items.php', 'MimaMenu_Page_Items');
    }

    // Add-ons
    public function render_addons_page() {
        $this->load_page('class-mimamenu-page-addons.php', 'MimaMenu_Page_Addons');
    }

    // Languages
    public function render_languages_page() {
        $this->load_page('class-mimamenu-page-languages.php', 'MimaMenu_Page_Languages');
    }

    // Legacy Themes URL
    public function render_themes_page() {
        $this->render_theme_customizer_page();
    }

    // Theme Customizer
    public function render_theme_customizer_page() {
        $this->load_page('class-mimamenu-page-theme-customizer.php', 'MimaMenu_Page_Theme_Customizer');
    }

    // Reception Display
    public function render_screensaver_page() {
        $this->load_page('class-mimamenu-page-screensaver.php', 'MimaMenu_Page_Screensaver');
    }

    // Restaurant Profile
    public function render_restaurant_profile_page() {
        $this->load_page('class-mimamenu-page-restaurant-profile.php', 'MimaMenu_Page_Restaurant_Profile');
    }

    // Settings
    public function render_settings_page() {
        if (!mimamenu_is_pro_enabled()) {
            $this->render_pro_gate_page(__('Working Hours', 'mima-menu-builder'));
            return;
        }
        $this->load_page('class-mimamenu-page-settings.php', 'MimaMenu_Page_Settings');
    }

    // Orders
    public function render_orders_page() {
        if (!mimamenu_is_pro_enabled()) {
            $this->render_pro_gate_page(__('Order History', 'mima-menu-builder'));
            return;
        }
        $this->load_page('class-mimamenu-page-orders.php', 'MimaMenu_Page_Orders');
    }

    // Live Orders (Snoonu-style)
    public function render_live_orders_page() {
        if (!mimamenu_is_pro_enabled()) {
            $this->render_pro_gate_page(__('Live Orders', 'mima-menu-builder'));
            return;
        }
        $this->load_page('class-mimamenu-page-live-orders.php', 'MimaMenu_Page_Live_Orders');
    }

    // Ordering settings
    public function render_ordering_page() {
        if (!mimamenu_is_pro_enabled()) {
            $this->render_pro_gate_page(__('Ordering', 'mima-menu-builder'));
            return;
        }
        $this->load_page('class-mimamenu-page-ordering.php', 'MimaMenu_Page_Ordering');
    }

    // Delivery Zones
    public function render_delivery_zones_page() {
        if (!mimamenu_is_pro_enabled()) {
            $this->render_pro_gate_page(__('Delivery Zones', 'mima-menu-builder'));
            return;
        }
        $this->load_page('class-mimamenu-page-delivery-zones.php', 'MimaMenu_Page_Delivery_Zones');
    }
}
