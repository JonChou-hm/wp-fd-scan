<?php

class WPCSP_Elementor {

	public function __construct()
	{
		add_action('elementor/widgets/register', [$this, 'register_widget']);
		add_action('elementor/editor/before_enqueue_styles', [$this, 'register_style']);
	}

	public function register_widget($widgets_manager)
	{
		require_once __DIR__ . '/widget-wp-copysafe-pdf.php';

		$widgets_manager->register(new WPCSP_Elementor_Widget());
	}

	public function register_style()
	{
		wp_register_style('wpcsp-elementor-editor', WPCSP_PLUGIN_URL . 'includes/elementor/assets/css/editor.css', [], WPCSP_ASSET_VERSION);
		wp_register_script('wpcsp-elementor-editor', WPCSP_PLUGIN_URL . 'includes/elementor/assets/js/editor.js', ['wp-copysafepdf-editor'], WPCSP_ASSET_VERSION, true);

		wp_enqueue_style('wpcsp-elementor-editor');
		wp_enqueue_script('wpcsp-elementor-editor');
	}
}