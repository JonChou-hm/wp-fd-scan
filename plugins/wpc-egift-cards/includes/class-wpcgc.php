<?php
defined( 'ABSPATH' ) || exit;

/**
 * Main WPC eGift Cards orchestrator class — singleton.
 * Boots all modules and registers global hooks.
 */
class Wpcgc {

	/**
	 * Singleton instance.
	 *
	 * @var Wpcgc|null
	 */
	protected static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Wpcgc
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor — initialize all modules.
	 */
	protected function __construct() {
		$this->init_modules();
		$this->register_hooks();
	}

	/**
	 * Initialize all plugin modules.
	 */
	private function init_modules() {
		Wpcgc_Product_Type::init();
		Wpcgc_Cart_Handler::init();
		Wpcgc_Order_Handler::init();
		Wpcgc_Delivery_Engine::init();
		Wpcgc_Analytics::init();
		Wpcgc_Account::init();
		Wpcgc_Compatibility::init();

		if ( is_admin() ) {
			Wpcgc_Admin::init();
		}
		
		if ( wp_doing_ajax() || is_admin() ) {
			if ( class_exists( 'Wpcgc_Pdf' ) ) {
				Wpcgc_Pdf::init();
			}
		}
	}

	/**
	 * Register global hooks.
	 */
	private function register_hooks() {
		// Register shortcodes
		add_shortcode( 'wpcgc_check_balance', [ 'Wpcgc_Account', 'check_balance_shortcode' ] );

		// Expiration cron handler
		add_action( 'wpcgc_check_expirations', [ $this, 'process_expirations' ] );

		// Reminder cron handler
		add_action( 'wpcgc_check_reminders', [ $this, 'process_reminders' ] );

		// Garbage collection cron handler
		add_action( 'wpcgc_cleanup_temp_images', [ $this, 'cleanup_temp_images' ] );

		// Hook into card creation to mark uploaded image as permanent
		add_action( 'wpcgc_card_created', [ $this, 'mark_image_permanent' ], 10, 2 );

		// Plugin action links
		add_filter( 'plugin_action_links_' . plugin_basename( WPCGC_FILE ), [ $this, 'action_links' ] );

		// HPOS compatibility declaration
		add_action( 'before_woocommerce_init', [ $this, 'declare_hpos_compatibility' ] );

		// Frontend: enqueue global frontend styles/scripts if needed
		add_action( 'wp_enqueue_scripts', [ $this, 'maybe_enqueue_global' ] );
	}

	/**
	 * Mark an uploaded image as permanent when a card is created.
	 */
	public function mark_image_permanent( $card_id, $data ) {
		if ( ! empty( $data['image_id'] ) ) {
			delete_post_meta( $data['image_id'], '_wpcgc_temp_upload' );
		}
	}

	/**
	 * Process garbage collection for abandoned temp images (cron).
	 */
	public function cleanup_temp_images() {
		global $wpdb;

		// Find attachments with _wpcgc_temp_upload meta older than 48 hours
		$limit = time() - ( 48 * HOUR_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$attachment_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wpcgc_temp_upload' AND meta_value < %d",
			$limit
		) );

		if ( ! empty( $attachment_ids ) ) {
			foreach ( $attachment_ids as $attach_id ) {
				// Force delete attachment and its files
				wp_delete_attachment( $attach_id, true );
			}
		}
	}

	/**
	 * Process expired gift cards (cron).
	 */
	public function process_expirations() {
		global $wpdb;

		$table = Wpcgc_Install::cards_table();
		$now   = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$expired = $wpdb->get_results( $wpdb->prepare(
			"SELECT id FROM {$table} WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$now
		) );

		foreach ( $expired as $card ) {
			Wpcgc_Card_Manager::set_status( $card->id, 'expired' );
		}

		if ( ! empty( $expired ) ) {
			Wpcgc_Analytics::invalidate();
		}
	}

	/**
	 * Process reminder emails (cron).
	 */
	public function process_reminders() {
		$settings = get_option( 'wpcgc_settings', [] );
		$days     = $settings['reminder_days'] ?? 'disable';

		if ( 'disable' === $days ) {
			return;
		}

		$days = intval( $days );
		if ( $days <= 0 ) {
			return;
		}

		global $wpdb;
		$table = Wpcgc_Install::cards_table();
		$now   = current_time( 'mysql', true );
		$limit = gmdate( 'Y-m-d H:i:s', strtotime( "+{$days} days", current_time( 'timestamp' ) ) );

		// Find active cards expiring before the limit limit, where a reminder hasn't been sent.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$cards = $wpdb->get_results( $wpdb->prepare(
			"SELECT id FROM {$table} WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at > %s AND expires_at <= %s AND reminder_sent_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$now,
			$limit
		) );

		foreach ( $cards as $card ) {
			do_action( 'wpcgc_send_reminder_email', $card->id );

			// Mark as sent
			Wpcgc_Card_Manager::update( $card->id, [
				'reminder_sent_at' => current_time( 'mysql', true ),
			] );
		}
	}

	/**
	 * Add plugin action links.
	 *
	 * @param array $links Existing links.
	 *
	 * @return array
	 */
	public function action_links( $links ) {
		$custom = [
			'<a href="' . admin_url( 'admin.php?page=wpcgc-gift-cards' ) . '">' . esc_html__( 'Manage', 'wpc-egift-cards' ) . '</a>',
			'<a href="' . admin_url( 'admin.php?page=wpcgc-settings' ) . '">' . esc_html__( 'Settings', 'wpc-egift-cards' ) . '</a>',
		];

		return array_merge( $custom, $links );
	}

	/**
	 * Get localized string from settings or use the translated fallback.
	 *
	 * @param string $key                The setting key.
	 * @param string $translated_default The translated default text.
	 *
	 * @return string
	 */
	public static function t( $key, $translated_default ) {
		$settings = get_option( 'wpcgc_localization', [] );
		if ( ! empty( $settings[ $key ] ) ) {
			return $settings[ $key ];
		}
		return $translated_default;
	}

	/**
	 * Declare WooCommerce HPOS compatibility.
	 */
	public function declare_hpos_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPCGC_FILE, true );
		}
	}

	/**
	 * Enqueue global frontend assets (checkout/cart gift card field styles).
	 */
	public function maybe_enqueue_global() {
		global $post;
		$has_shortcode = is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'wpcgc_check_balance' );
		$is_gift_card  = is_product() && ( $product = wc_get_product( get_the_ID() ) ) && 'wpcgc_gift_card' === $product->get_type();
		$force_enqueue = apply_filters( 'wpcgc_force_enqueue_scripts', false );

		if ( $force_enqueue || is_account_page() || is_cart() || is_checkout() || $has_shortcode || $is_gift_card ) {
			wp_enqueue_style( 'hint-css', WPCGC_URI . 'assets/css/hint.min.css', [], '2.7' );
			wp_enqueue_style( 'wpcgc-frontend', WPCGC_URI . 'assets/css/frontend.css', [ 'hint-css' ], WPCGC_VERSION );
			wp_enqueue_script( 'wpcgc-frontend', WPCGC_URI . 'assets/js/frontend.js', [ 'jquery' ], WPCGC_VERSION, true );

			if ( $is_gift_card || $force_enqueue ) {
				wp_add_inline_script( 'wpcgc-frontend', 'var wpcgcPriceFormat = ' . wp_json_encode( [
					'symbol'   => get_woocommerce_currency_symbol(),
					'position' => get_option( 'woocommerce_currency_pos', 'left' ),
					'decimals' => wc_get_price_decimals(),
					'decimal'  => wc_get_price_decimal_separator(),
					'thousand' => wc_get_price_thousand_separator(),
				] ) . ';', 'before' );
			}

			$settings           = get_option( 'wpcgc_settings', [] );
			$quickview_triggers = apply_filters( 'wpcgc_quickview_triggers', 'wpcgc_init_form woosq_loaded qv_loader_stop mfpOpen woodmart-quick-view-displayed quickview-loaded' );
			$price_selector     = apply_filters( 'wpcgc_price_selector', '.summary .price' );

			wp_localize_script( 'wpcgc-frontend', 'wpcgc_vars', [
				'ajax_url'           => admin_url( 'admin-ajax.php' ),
				'nonce'              => wp_create_nonce( 'wpcgc-nonce' ),
				'preview_in_gallery' => $settings['preview_in_gallery'] ?? 'no',
				'auto_select_amount' => $settings['auto_select_amount'] ?? 'no',
				'quickview_triggers' => $quickview_triggers,
				'price_selector'     => $price_selector,
				'i18n'               => [
					'uploading'    => __( 'Uploading...', 'wpc-egift-cards' ),
					'error'        => __( 'An error occurred. Please try again.', 'wpc-egift-cards' ),
					'upload'       => __( 'Upload', 'wpc-egift-cards' ),
					/* translators: %s: sender name */
					'preview_from' => Wpcgc::t( 'loc_preview_from', __( 'From: %s', 'wpc-egift-cards' ) ),
					/* translators: %s: recipient name */
					'preview_to'   => Wpcgc::t( 'loc_preview_to', __( 'To: %s', 'wpc-egift-cards' ) ),
				],
			] );
		}
	}

	/**
	 * Check if QR code feature is enabled.
	 *
	 * @return bool
	 */
	public static function is_qr_enabled() {
		return false;
	}

	/**
	 * Check if PDF gift card feature is enabled.
	 *
	 * @return bool
	 */
	public static function is_pdf_enabled() {
		return false;
	}

}
