<?php

namespace WooVR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Settings {

	protected static $instance = null;

	private function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'save_option' ) );
	}

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function admin_enqueue_scripts() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'toplevel_page_virtual-reviews', 'virtual-reviews' ), true ) ) {
			return;
		}

		$this->delete_script();
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_style( 'wp-color-picker' );

		$style_arr = array(
			'icon.min',
			'menu.min',
			'segment.min',
			'checkbox.min',
			'tab.min',
			'form.min',
			'button.min',
			'dropdown.min',
			'transition.min',
			'settings',
		);

		foreach ( $style_arr as $style ) {
			wp_enqueue_style( 'wvr-' . $style, WVR_PLUGIN_URL . 'assets/css/' . $style . '.css', array(), VI_WOO_VIRTUAL_REVIEWS_VERSION );
		}

		$js_arr = array(
			'checkbox.min',
			'jquery.address.min',
			'tab.min',
			'dropdown.min',
			'transition.min',
			'settings',
		);

		foreach ( $js_arr as $js ) {
			wp_enqueue_script( 'wvr-' . $js, WVR_PLUGIN_URL . 'assets/js/' . $js . '.js', array( 'jquery' ), VI_WOO_VIRTUAL_REVIEWS_VERSION, true );
		}
	}

	public function delete_script() {
		global $wp_scripts;
		if ( ! $wp_scripts instanceof \WP_Scripts ) {
			return;
		}

		foreach ( $wp_scripts->registered as $script ) {
			if ( empty( $script->src ) || ! is_string( $script->src ) ) {
				continue;
			}
			if ( preg_match( '/^\/wp-/i', $script->src ) ) {
				continue;
			}
			if ( 'query-monitor' === $script->handle ) {
				continue;
			}
			wp_dequeue_script( $script->handle );
		}
	}

	public function admin_menu() {
		add_menu_page(
			esc_html__( 'Faview Reviews', 'woo-virtual-reviews' ),
			esc_html__( 'Faview Reviews', 'woo-virtual-reviews' ),
			'manage_woocommerce',
			'virtual-reviews',
			array( $this, 'page_settings_content' ),
			'dashicons-star-filled',
			40
		);

		add_submenu_page(
			'virtual-reviews',
			esc_html__( 'Faview Settings', 'woo-virtual-reviews' ),
			esc_html__( 'Faview Settings', 'woo-virtual-reviews' ),
			'manage_woocommerce',
			'virtual-reviews',
			array( $this, 'page_settings_content' )
		);
	}

	public function page_settings_content() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$style_option = array(
			'select' => __( 'Dropdown list', 'woo-virtual-reviews' ),
			'slide'  => __( 'Slide', 'woo-virtual-reviews' ),
		);

		$pro_ver = array(
			array( 'type' => 'title' ),
			array(
				'id'    => 'pre_manual_rv',
				'title' => esc_html__( 'Manual review', 'woo-virtual-reviews' ),
				'type'  => 'pro_url',
				'desc'  => esc_html__( 'Auto add multiple/single review for a product or group product by rule.', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'pre_schedule_rv',
				'title' => esc_html__( 'Schedule review', 'woo-virtual-reviews' ),
				'type'  => 'pro_url',
				'desc'  => esc_html__( 'Automatically add a review at a specific time.', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'pre_import_export',
				'title' => esc_html__( 'Import/Export review', 'woo-virtual-reviews' ),
				'type'  => 'pro_url',
			),
			array(
				'id'    => 'pre_review_mn',
				'title' => esc_html__( 'Review data', 'woo-virtual-reviews' ),
				'type'  => 'pro_url',
				'desc'  => esc_html__( 'Set all information of auto/manual review', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'pre_review_reply',
				'title' => esc_html__( 'Reply data', 'woo-virtual-reviews' ),
				'type'  => 'pro_url',
				'desc'  => esc_html__( 'Enable and set reply for review.', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'pre_review_aiy',
				'title' => esc_html__( 'AI Integration', 'woo-virtual-reviews' ),
				'type'  => 'pro_url',
				'desc'  => esc_html__( 'Enable and write smart review using Google Gemini or Chat GPT AI.', 'woo-virtual-reviews' ),
			),

			array( 'type' => 'sectionend' ),
		);

		$frontend = array(
			array( 'type' => 'title' ),
			array(
				'id'    => 'auto_rating',
				'title' => esc_html__( 'Auto select 5 star', 'woo-virtual-reviews' ),
				'type'  => 'checkbox',
				'desc'  => esc_html__( 'Auto select rating 5 star', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'auto_fill_review',
				'title' => esc_html__( 'Auto fill review', 'woo-virtual-reviews' ),
				'type'  => 'text',
			),
			array(
				'id'    => 'show_canned',
				'title' => esc_html__( 'Show canned reviews', 'woo-virtual-reviews' ),
				'type'  => 'checkbox',
			),
			array(
				'id'          => 'cmt_frontend',
				'title'       => esc_html__( 'Canned reviews', 'woo-virtual-reviews' ),
				'type'        => 'textarea',
				'separator'   => "\n",
				'placeholder' => __( "Add your list comments display on front of your website (max = 50 sentences), example:&#10I like it&#10Best product&#10Shipping fast", 'woo-virtual-reviews' ),
			),
			array(
				'id'      => 'canned_style_desktop',
				'title'   => esc_html__( 'Canned style for Desktop', 'woo-virtual-reviews' ),
				'type'    => 'select',
				'options' => $style_option,
				'desc'    => esc_html__( 'Canned style for front-end display (width device > 800px)', 'woo-virtual-reviews' ),
			),
			array(
				'id'      => 'canned_style_mobile',
				'title'   => esc_html__( 'Canned style for Mobile', 'woo-virtual-reviews' ),
				'type'    => 'select',
				'options' => $style_option,
				'desc'    => esc_html__( 'Canned style for front-end display (width device < 800px)', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'canned_text_color',
				'title' => esc_html__( 'Canned text color', 'woo-virtual-reviews' ),
				'type'  => 'color',
				'desc'  => esc_html__( 'Canned text color for slide style', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'canned_bg_color',
				'title' => esc_html__( 'Canned background color', 'woo-virtual-reviews' ),
				'type'  => 'color',
				'desc'  => esc_html__( 'Canned background color for slide style', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'canned_text_hover_color',
				'title' => esc_html__( 'Canned text hover color', 'woo-virtual-reviews' ),
				'type'  => 'color',
				'desc'  => esc_html__( 'Canned text hover color for slide style', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'canned_hover_color',
				'title' => esc_html__( 'Canned background hover color', 'woo-virtual-reviews' ),
				'type'  => 'color',
				'desc'  => esc_html__( 'Canned background hover color for slide style', 'woo-virtual-reviews' ),
			),
			array( 'type' => 'sectionend' ),
		);

		$purchase_label = array(
			array( 'type' => 'title' ),
			array(
				'id'    => 'show_purchased_label',
				'title' => esc_html__( 'Show purchased label', 'woo-virtual-reviews' ),
				'type'  => 'checkbox',
			),
			array(
				'id'      => 'purchased_label_icon',
				'title'   => esc_html__( 'Purchased icon', 'woo-virtual-reviews' ),
				'desc'    => esc_html__( 'Purchased icon for front-end display', 'woo-virtual-reviews' ),
				'type'    => 'radio',
				'options' => array(
					array(
						'value' => 'no_icon',
						'icon'  => 'wvr-icon-no-icon',
					),
					array(
						'value' => 'e900',
						'icon'  => 'wvr-icon-shopping-bag',
					),
					array(
						'value' => 'e902',
						'icon'  => 'wvr-icon-cart-arrow-down',
					),
					array(
						'value' => 'e93f',
						'icon'  => 'wvr-icon-credit-card',
					),
					array(
						'value' => 'e903',
						'icon'  => 'wvr-icon-currency-dollar',
					),
					array(
						'value' => 'e904',
						'icon'  => 'wvr-icon-location-shopping',
					),
				),
			),
			array(
				'id'    => 'purchased_icon_color',
				'type'  => 'color',
				'title' => esc_html__( 'Purchased icon color', 'woo-virtual-reviews' ),
				'desc'  => esc_html__( 'Purchased icon color for front-end display', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'purchased_text_color',
				'type'  => 'color',
				'title' => esc_html__( 'Purchased label text color', 'woo-virtual-reviews' ),
				'desc'  => esc_html__( 'Purchased label text color for front-end display', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'purchased_bg_color',
				'type'  => 'color',
				'title' => esc_html__( 'Purchased label background color', 'woo-virtual-reviews' ),
				'desc'  => esc_html__( 'Purchased label background color for front-end display', 'woo-virtual-reviews' ),
			),
			array(
				'id'    => 'custom_css',
				'type'  => 'textarea',
				'title' => esc_html__( 'Custom CSS', 'woo-virtual-reviews' ),
			),
			array( 'type' => 'sectionend' ),
		);

		?>
        <div>
            <h2><?php esc_html_e( 'Settings', 'woo-virtual-reviews' ); ?></h2>
            <form method="post" class="vi-ui form">
				<?php wp_nonce_field( 'wvr_nonce', 'wvr_nonce' ); ?>

                <div class="vi-ui top attached tabular menu">
                    <a class="active item" data-tab="review_form"><?php esc_html_e( 'Review form', 'woo-virtual-reviews' ); ?></a>
                </div>
                <div class="vi-ui bottom attached active tab segment" data-tab="review_form">
                    <h4><?php esc_html_e( 'Premium feature', 'woo-virtual-reviews' ); ?></h4>
	                <?php Setting_Row::output_fields( $pro_ver ); ?>
                    <h4><?php esc_html_e( 'Review form', 'woo-virtual-reviews' ); ?></h4>
	                <?php Setting_Row::output_fields( $frontend ); ?>
                    <h4><?php esc_html_e( 'Purchased label', 'woo-virtual-reviews' ); ?></h4>
					<?php Setting_Row::output_fields( $purchase_label ); ?>
                </div>
                <button type="submit" class="vi-ui button primary small" name="wvr_save_settings" value="save">
					<?php esc_html_e( 'Save', 'woo-virtual-reviews' ); ?>
                </button>
            </form>
        </div>
		<?php
		do_action( 'villatheme_support_woo-virtual-reviews' );
	}

	public function save_option() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! isset( $_POST['wvr_nonce'], $_POST['wvr_save_settings'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wvr_nonce'] ) ), 'wvr_nonce' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per-key below.
		$raw = isset( $_POST['wvr_params'] ) && is_array( $_POST['wvr_params'] ) ? wp_unslash( $_POST['wvr_params'] ) : array();

		$styles = array( 'select', 'slide' );
		$icons  = array_keys( Data::get_icons() );

		$data = array(
			'auto_rating'             => ! empty( $raw['auto_rating'] ) ? '1' : '',
			'show_canned'             => ! empty( $raw['show_canned'] ) ? '1' : '',
			'show_purchased_label'    => ! empty( $raw['show_purchased_label'] ) ? '1' : '',
			'auto_fill_review'        => isset( $raw['auto_fill_review'] ) ? sanitize_text_field( $raw['auto_fill_review'] ) : '',
			'cmt_frontend'            => isset( $raw['cmt_frontend'] ) ? $this->filter_data( sanitize_textarea_field( $raw['cmt_frontend'] ), 50 ) : array(),
			'canned_style_desktop'    => ( isset( $raw['canned_style_desktop'] ) && in_array( $raw['canned_style_desktop'], $styles, true ) ) ? $raw['canned_style_desktop'] : 'select',
			'canned_style_mobile'     => ( isset( $raw['canned_style_mobile'] ) && in_array( $raw['canned_style_mobile'], $styles, true ) ) ? $raw['canned_style_mobile'] : 'slide',
			'canned_text_color'       => $this->sanitize_color( $raw['canned_text_color'] ?? '', '#000000' ),
			'canned_bg_color'         => $this->sanitize_color( $raw['canned_bg_color'] ?? '', '#dddddd' ),
			'canned_text_hover_color' => $this->sanitize_color( $raw['canned_text_hover_color'] ?? '', '#ffffff' ),
			'canned_hover_color'      => $this->sanitize_color( $raw['canned_hover_color'] ?? '', '#ff0000' ),
			'purchased_label_icon'    => ( isset( $raw['purchased_label_icon'] ) && in_array( $raw['purchased_label_icon'], $icons, true ) ) ? $raw['purchased_label_icon'] : 'e900',
			'purchased_icon_color'    => $this->sanitize_color( $raw['purchased_icon_color'] ?? '', '#000000' ),
			'purchased_text_color'    => $this->sanitize_color( $raw['purchased_text_color'] ?? '', '#000000' ),
			'purchased_bg_color'      => $this->sanitize_color( $raw['purchased_bg_color'] ?? '', '#eeeeee' ),
			'custom_css'              => isset( $raw['custom_css'] ) ? $this->sanitize_custom_css( $raw['custom_css'] ) : '',
		);

		update_option( WVR_OPTION, $data, true );
	}

	private function sanitize_color( $color, $default = '#000000' ) {
		$color = sanitize_hex_color( is_string( $color ) ? $color : '' );

		return $color ? $color : $default;
	}

	private function sanitize_custom_css( $css ) {
		if ( is_array( $css ) ) {
			$css = implode( "\n", $css );
		}

		$css = wp_strip_all_tags( (string) $css );

		return str_ireplace( array( '</style', '<script', '</textarea' ), '', $css );
	}

	public function filter_data( $arg, $limit = 10000 ) {
		$arg = array_values( array_unique( array_filter( array_map( 'trim', explode( '<br />', trim( nl2br( $arg ) ) ) ) ) ) );
		$arg = array_slice( $arg, 0, $limit );
		sort( $arg );

		return $arg;
	}
}
