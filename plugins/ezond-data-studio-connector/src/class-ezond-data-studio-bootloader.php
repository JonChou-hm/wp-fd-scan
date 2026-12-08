<?php

namespace EZond\DataStudio;

class Bootloader {

	const PLUGIN_BASE = 'ezond-data-studio';

	const TEXT_DOMAIN = 'ezond-data-studio';

	const OPTION_NAME = 'ezond-data-studio-general';

	private $plugin_file;

	private $plugin_url;

	public static function uninstall() {
		delete_option( self::OPTION_NAME );
		delete_transient( \EZond_Data_Studio_System_Requirements::TRANSIENT_NAME  );
	}

	public function __construct( $plugin_file ) {
		$this->plugin_file = $plugin_file;
		$this->plugin_url  = plugin_dir_url( $plugin_file );

		require_once __DIR__ . '/class-ezond-data-studio-form.php';
		require_once __DIR__ . '/class-ezond-data-studio-iframe.php';
		require_once __DIR__ . '/class-ezond-data-studio-page.php';
	}

	public function run() {

		if ( is_admin() || is_network_admin() ) {

			$this->add_plugin_page();
			$this->add_iframe_screen();
			$this->add_form_screen();
		}
	}

	private function add_plugin_page() {

		$page = new Page( $this->plugin_url );

		add_action( 'admin_menu', [ $page, 'add_menu_page' ] );
		add_action( 'admin_enqueue_scripts', [ $page, 'enqueue_styles' ] );
		add_action( 'admin_enqueue_scripts', [ $page, 'enqueue_scripts' ] );
		add_filter( 'admin_footer_text', [ $page, 'add_copyright' ], 99 );
	}

	private function add_iframe_screen() {

		$iframe = new IFrame();

		add_action( 'wp_ajax_' . IFrame::AJAX_METHOD, [ $iframe, 'ajax_update' ] );
		add_action( 'wp_ajax_nopriv_' . IFrame::AJAX_METHOD, [ $iframe, 'ajax_update' ] );
	}

	private function add_form_screen() {

		$form = new Form();

		add_action( 'wp_ajax_' . Form::AJAX_METHOD, [ $form, 'save_options' ] );
		add_action( 'wp_ajax_nopriv_' . Form::AJAX_METHOD, [ $form, 'save_options' ] );

	}
}