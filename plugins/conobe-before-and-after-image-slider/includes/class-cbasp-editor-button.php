<?php

if (! defined('ABSPATH')) {
	exit;
}

class CBASP_Editor_Button
{

	private static $instance = null;

	public static function instance()
	{
		if (null === self::$instance) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct()
	{
		add_action('media_buttons', array($this, 'add_button'), 20);
		add_action('admin_enqueue_scripts', array($this, 'enqueue'));
		add_action('admin_footer', array($this, 'render_modal'));
	}

	public function add_button()
	{
		$screen = get_current_screen();
		if (! $screen || 'post' !== $screen->base) {
			return;
		}

		echo '<button type="button" id="cbasp-insert-btn" class="button">'
			. '<span class="dashicons dashicons-images-alt2" style="margin-right:4px;"></span>'
			. esc_html__('Before & After Slider', 'conobe-before-and-after-image-slider')
			. '</button>';
	}

	public function enqueue($hook)
	{
		if (! in_array($hook, array('post.php', 'post-new.php'), true)) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style('wp-color-picker');
		wp_enqueue_script('wp-color-picker');

		wp_enqueue_style('cbasp-admin');
		wp_enqueue_style('cbasp-frontend');
		wp_enqueue_script('cbasp-frontend');
		wp_enqueue_script('cbasp-common');

		wp_enqueue_script(
			'cbasp-editor-button',
			CBASP_URL . 'assets/js/editor-button.js',
			array('jquery', 'wp-color-picker', 'cbasp-common'),
			CBASP_VERSION,
			true
		);
	}

	public function render_modal()
	{
		$screen = get_current_screen();
		if (! $screen || 'post' !== $screen->base) {
			return;
		}
		include CBASP_PATH . 'includes/views/modal.php';
	}
}
