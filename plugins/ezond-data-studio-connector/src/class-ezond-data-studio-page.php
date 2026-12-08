<?php

namespace EZond\DataStudio;

class Page {

	const COMPANY_URL = 'https://ezond.com/';

	const WP_PLUGIN_SCREEN = 'toplevel_page_ezond_data_studio';

	private $plugin_url;

	public function __construct( $plugin_url ) {
		$this->plugin_url = $plugin_url;
	}

	public function add_copyright( $text ) {

		if ( false === $this->is_plugin_screen() ) {
			return $text;
		}

		$text = '<span class="footer-copyright">Plugin by <a href="' . self::COMPANY_URL . '" target="_blank">EZond.com</a></span>' .
		        ' | <span class="footer-copyright">&copy Google Data Studio</span> | ' .
		        $text;

		return $text;
	}

	public function enqueue_styles() {

		if ( false === $this->is_plugin_screen() ) {
			return;
		}

		wp_enqueue_style(
			'ezond-ds-jquery-ui-base-theme',
			$this->plugin_url . 'assets/vendor/jquery-ui/jquery-ui.min.css',
			[],
			null
		);

		wp_enqueue_style(
			'ezond-ds-jquery-ui-base-customize',
			$this->plugin_url . 'assets/vendor/jquery-ui/theme.css',
			[ 'ezond-ds-jquery-ui-base-theme' ],
			null
		);

		wp_enqueue_style(
			'bootstrap-v4-admin-wrapper',
			$this->plugin_url . 'assets/css/bootstrap-v4-admin-panel.min.css',
			[ 'ezond-ds-jquery-ui-base-theme' ],
			null
		);

		wp_enqueue_style(
			'ezond-ds-main-style',
			$this->plugin_url . 'assets/css/style.css',
			[ 'bootstrap-v4-admin-wrapper', 'ezond-ds-jquery-ui-base-customize' ],
			null
		);
	}

	public function enqueue_scripts() {

		wp_enqueue_script( 'jquery-ui-dialog' );

		wp_enqueue_script(
			'ezond-ds-init-dialog',
			$this->plugin_url . 'assets/js/jquery-ui-dialog-init.js',
			[ 'jquery', 'jquery-ui-dialog', 'ezond-ds-jquery-validation' ],
			null,
			true
		);

		wp_enqueue_script(
			'ezond-ds-jquery-validation',
			$this->plugin_url . 'assets/vendor/jquery-validation/jquery.validate.min.js',
			[ 'jquery' ],
			null,
			true
		);

		$options = get_option( Bootloader::OPTION_NAME, [] );

		$registered_options = array_intersect_key(
			is_array( $options ) ? $options : [],
			[ 'url' => null, 'width' => null, 'height' => null ]
		); // Don't auto-open configuration from if all options is existed

		wp_localize_script( 'ezond-ds-init-dialog', 'uiEzondDialog', [
			'init' => ( 3 > count( $registered_options ) ),
		] );

		wp_localize_script( 'ezond-ds-init-dialog', 'ajaxEZondForm', [
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( Form::NONCE_ACTION ),
			'action'   => Form::AJAX_METHOD,
		] );

		wp_localize_script( 'ezond-ds-init-dialog', 'ajaxEZondIFrame', [
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( IFrame::NONCE_ACTION ),
			'action'   => IFrame::AJAX_METHOD,
		] );
	}

	public function add_menu_page() {

		add_menu_page(
			__( 'EZond Data Studio', Bootloader::TEXT_DOMAIN ),
			__( 'Data Studio Dash', Bootloader::TEXT_DOMAIN ),
			'manage_options',
			'ezond_data_studio',
			[ $this, 'display' ],
			$this->plugin_url . 'assets/images/gds-icon.jpg',
			2
		);
	}

	public function display() {

		$heading = __( 'EZond Data Studio', Bootloader::TEXT_DOMAIN );

		$button  = Form::get_modal_button();
		$content = IFrame::output() . Form::output( $this->plugin_url );

		$output = <<<HTML
<div class="wrap">
	<h1 class="wp-heading-inline">${heading}</h1>${button}
	<div class="bootstrap-wrapper">
		<div class="container-fluid">
			${content}
		</div>
	</div>
</div>
HTML;

		echo $output;
	}

	private function is_plugin_screen() {

		$current_screen = get_current_screen();
		$is_my_screen   = ( null !== $current_screen ) &&
		                  isset( $current_screen->id ) &&
		                  ( self::WP_PLUGIN_SCREEN === $current_screen->id );

		return $is_my_screen;
	}


}