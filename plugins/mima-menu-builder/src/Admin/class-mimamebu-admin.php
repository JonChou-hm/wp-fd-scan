<?php
if (!defined('ABSPATH')) exit;

class Mimamebu_Admin {

    public function __construct() {
        // Enqueue admin assets for Mimamebu_Plugin pages only
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function enqueue_assets($hook) {
        // Load CSS/JS only on Mimamebu_Plugin admin pages
        if (strpos($hook, 'mimamebu_') === false) {
            return;
        }

		$ver = defined( 'MIMAMEBU_VER' ) ? MIMAMEBU_VER : '1.0.0';

		wp_enqueue_style(
			'mimamebu-admin-css',
			MIMAMEBU_URL . 'assets/admin.css',
			array(),
			$ver
		);

		wp_enqueue_script(
			'mimamebu-admin-js',
			MIMAMEBU_URL . 'assets/admin.js',
			array( 'jquery' ),
			$ver,
			true
		);
    }

    // Loader helper: include class file and call ->render()
    private function load_page($file, $class) {

        require_once MIMAMEBU_PATH . 'src/Admin/Pages/' . $file;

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


    // Overview
    public function render_overview_page() {
        $this->load_page('class-mimamebu-page-overview.php', 'Mimamebu_Page_Overview');
    }

    // Categories
    public function render_categories_page() {
        $this->load_page('class-mimamebu-page-categories.php', 'Mimamebu_Page_Categories');
    }

    // Items
    public function render_items_page() {
        $this->load_page('class-mimamebu-page-items.php', 'Mimamebu_Page_Items');
    }

    // Languages
    public function render_languages_page() {
        $this->load_page('class-mimamebu-page-languages.php', 'Mimamebu_Page_Languages');
    }

    // Themes
    public function render_themes_page() {
        $this->load_page('class-mimamebu-page-themes.php', 'Mimamebu_Page_Themes');
    }

    // Screen Saver
    public function render_screensaver_page() {
        $this->load_page('class-mimamebu-page-screensaver.php', 'Mimamebu_Page_Screensaver');
    }

    // Settings
    public function render_settings_page() {
        $this->load_page('class-mimamebu-page-settings.php', 'Mimamebu_Page_Settings');
    }
}
