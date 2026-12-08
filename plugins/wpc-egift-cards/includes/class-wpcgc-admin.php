<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin interface for WPC eGift Cards.
 * Handles: admin menu, list table, settings, analytics dashboard, AJAX operations.
 */
class Wpcgc_Admin {

	/**
	 * Initialize admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
		add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
		add_filter( 'display_post_states', [ __CLASS__, 'display_post_states' ], 10, 2 );
		add_filter( 'pre_update_option', [ __CLASS__, 'last_saved' ], 10, 2 );

		// AJAX handlers
		add_action( 'wp_ajax_wpcgc_admin_edit_card', [ __CLASS__, 'ajax_edit_card' ] );
		add_action( 'wp_ajax_wpcgc_admin_adjust_balance', [ __CLASS__, 'ajax_adjust_balance' ] );
		add_action( 'wp_ajax_wpcgc_admin_bulk_generate', [ __CLASS__, 'ajax_bulk_generate' ] );
		add_action( 'wp_ajax_wpcgc_admin_toggle_status', [ __CLASS__, 'ajax_toggle_status' ] );
		add_action( 'wp_ajax_wpcgc_admin_resend_email', [ __CLASS__, 'ajax_resend_email' ] );
		add_action( 'wp_ajax_wpcgc_admin_get_transactions', [ __CLASS__, 'ajax_get_transactions' ] );
		add_action( 'wp_ajax_wpcgc_admin_analytics', [ __CLASS__, 'ajax_analytics' ] );
		add_action( 'wp_ajax_wpcgc_admin_export_csv', [ __CLASS__, 'ajax_export_csv' ] );
	}

	public static function last_saved( $value, $option ) {
		if ( $option === 'wpcgc_settings' || $option === 'wpcgc_localization' ) {
			$value['_last_saved']    = current_time( 'timestamp' );
			$value['_last_saved_by'] = get_current_user_id();
		}

		return $value;
	}

	/**
	 * Add Gift Card state to product list.
	 *
	 * @param array   $post_states An array of post display states.
	 * @param WP_Post $post        The current post object.
	 * @return array
	 */
	public static function display_post_states( $post_states, $post ) {
		if ( 'product' === $post->post_type ) {
			$product = wc_get_product( $post->ID );
			if ( $product && 'wpcgc_gift_card' === $product->get_type() ) {
				$post_states['wpcgc_gift_card'] = __( 'Gift Card', 'wpc-egift-cards' );
			}
		}

		return $post_states;
	}

	/**
	 * Register admin menu pages.
	 */
	public static function admin_menu() {
		add_menu_page(
			__( 'Gift Cards', 'wpc-egift-cards' ),
			__( 'Gift Cards', 'wpc-egift-cards' ),
			'manage_woocommerce',
			'wpcgc-gift-cards',
			[ __CLASS__, 'render_cards_page' ],
			'dashicons-tickets-alt',
			56
		);

		add_submenu_page(
			'wpcgc-gift-cards',
			__( 'All Gift Cards', 'wpc-egift-cards' ),
			__( 'All Gift Cards', 'wpc-egift-cards' ),
			'manage_woocommerce',
			'wpcgc-gift-cards',
			[ __CLASS__, 'render_cards_page' ]
		);

		add_submenu_page(
			'wpcgc-gift-cards',
			__( 'Analytics', 'wpc-egift-cards' ),
			__( 'Analytics', 'wpc-egift-cards' ),
			'manage_woocommerce',
			'wpcgc-analytics',
			[ __CLASS__, 'render_analytics_page' ]
		);

		add_submenu_page(
			'wpcgc-gift-cards',
			__( 'Settings', 'wpc-egift-cards' ),
			__( 'Settings', 'wpc-egift-cards' ),
			'manage_woocommerce',
			'wpcgc-settings',
			[ __CLASS__, 'render_settings_page' ]
		);

		add_submenu_page(
			'wpcgc-gift-cards',
			__( 'Localization', 'wpc-egift-cards' ),
			__( 'Localization', 'wpc-egift-cards' ),
			'manage_woocommerce',
			'wpcgc-localization',
			[ __CLASS__, 'render_localization_page' ]
		);
	}

	/**
	 * Enqueue admin scripts and styles.
	 */
	public static function enqueue_assets( $hook ) {
		// Product edit page: media uploader for header images
		if ( in_array( $hook, [ 'post.php', 'post-new.php' ], true ) && 'product' === get_post_type() ) {
			wp_enqueue_script( 'wpcgc-backend', WPCGC_URI . 'assets/js/backend.js', [ 'jquery', 'wp-util', 'jquery-ui-sortable' ], WPCGC_VERSION, true );
			wp_enqueue_style( 'wpcgc-backend', WPCGC_URI . 'assets/css/backend.css', [], WPCGC_VERSION );
			wp_enqueue_media();
			return;
		}

		$screens = [
			'toplevel_page_wpcgc-gift-cards',
			'gift-cards_page_wpcgc-analytics',
			'gift-cards_page_wpcgc-settings',
			'gift-cards_page_wpcgc-localization',
		];

		if ( ! in_array( $hook, $screens, true ) ) {
			return;
		}

		wp_enqueue_style( 'hint-css', WPCGC_URI . 'assets/css/hint.min.css', [], '2.7' );
		wp_enqueue_style( 'wpcgc-backend', WPCGC_URI . 'assets/css/backend.css', [ 'hint-css' ], WPCGC_VERSION );

		wp_enqueue_script( 'wpcgc-backend', WPCGC_URI . 'assets/js/backend.js', [ 'jquery', 'wp-util' ], WPCGC_VERSION, true );

		wp_localize_script( 'wpcgc-backend', 'wpcgc_admin', [
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'wpcgc-admin-nonce' ),
			'i18n'     => [
				'confirm_disable'  => __( 'Are you sure you want to disable this gift card?', 'wpc-egift-cards' ),
				'confirm_generate' => __( 'This will generate gift cards. Continue?', 'wpc-egift-cards' ),
				'export_success'   => __( 'Export started successfully.', 'wpc-egift-cards' ),
				'no_cards'         => __( 'No gift cards found.', 'wpc-egift-cards' ),
				'saved'            => __( 'Changes saved.', 'wpc-egift-cards' ),
				'copied'           => __( 'Copied!', 'wpc-egift-cards' ),
				'error'            => __( 'An error occurred. Please try again.', 'wpc-egift-cards' ),
			],
		] );

		// Analytics page: chart.js
		if ( 'gift-cards_page_wpcgc-analytics' === $hook ) {
			wp_enqueue_script( 'chart-js', WPCGC_URI . 'assets/js/vendor/chart.umd.min.js', [], '4.0', true );
		}

		// Settings page: WP color picker & media uploader
		if ( 'gift-cards_page_wpcgc-settings' === $hook ) {
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'wp-color-picker' );
			wp_enqueue_media();
		}
	}

	/**
	 * Register plugin settings.
	 */
	public static function register_settings() {
		register_setting( 'wpcgc_settings_group', 'wpcgc_settings', [
			'sanitize_callback' => [ __CLASS__, 'sanitize_settings' ],
		] );

		register_setting( 'wpcgc_localization_group', 'wpcgc_localization', [
			'sanitize_callback' => [ __CLASS__, 'sanitize_localization' ],
		] );
	}

	/**
	 * Sanitize settings on save.
	 *
	 * @param array $input Raw settings input.
	 *
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$sanitized = [];

		$sanitized['code_length']        = absint( $input['code_length'] ?? 12 );
		$sanitized['code_prefix']        = strtoupper( preg_replace( '/[^A-Z0-9]/i', '', sanitize_text_field( $input['code_prefix'] ?? '' ) ) );
		$sanitized['code_format']        = in_array( $input['code_format'] ?? 'grouped', [ 'grouped', 'plain' ], true )
			? $input['code_format'] : 'grouped';
		$sanitized['enable_qr']          = ! empty( $input['enable_qr'] ) ? 'yes' : 'no';
		$sanitized['enable_pdf']         = ! empty( $input['enable_pdf'] ) ? 'yes' : 'no';
		$sanitized['enable_scheduling']  = ! empty( $input['enable_scheduling'] ) ? 'yes' : 'no';
		$sanitized['allow_gc_purchase']  = ! empty( $input['allow_gc_purchase'] ) ? 'yes' : 'no';
		$sanitized['preview_in_gallery'] = ! empty( $input['preview_in_gallery'] ) ? 'yes' : 'no';
		$sanitized['auto_select_amount'] = ! empty( $input['auto_select_amount'] ) ? 'yes' : 'no';
		$sanitized['message_max_length'] = min( 500, absint( $input['message_max_length'] ?? 500 ) );
		$sanitized['reminder_days']      = in_array( $input['reminder_days'] ?? 'disable', [ 'disable', '7', '5', '3', '1' ], true ) ? $input['reminder_days'] : 'disable';

		return $sanitized;
	}

	/**
	 * Sanitize localization settings on save.
	 *
	 * @param array $input Raw localization input.
	 *
	 * @return array
	 */
	public static function sanitize_localization( $input ) {
		$sanitized = [];
		$loc_keys = [
			'archive_btn_text', 'loc_gift_card', 'loc_gift_code', 'loc_choose_image', 'loc_upload',
			'loc_select_amount', 'loc_custom', 'loc_recipient_details', 'loc_recipient_name',
			'loc_recipient_email', 'loc_personal_message', 'loc_optional', 'loc_message_placeholder',
			'loc_your_name', 'loc_your_name_placeholder', 'loc_delivery_date', 'loc_send_immediately',
			'loc_individual_use', 'loc_you_pay', 'loc_valid_for', 'loc_preview_from', 'loc_preview_to',
			'loc_preview_gift_card'
		];
		foreach ( $loc_keys as $key ) {
			$sanitized[ $key ] = sanitize_text_field( wp_unslash( $input[ $key ] ?? '' ) );
		}
		return $sanitized;
	}

	/* ─── Shared Layout ───────────────────────────────────────────────── */

	/**
	 * Render shared admin header with navigation.
	 *
	 * @param string $extra_buttons Optional HTML for action buttons in the header.
	 */
	private static function render_header( $extra_buttons = '' ) {
		$current_page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$nav_items = [
			'wpcgc-gift-cards'   => esc_html__( 'All Gift Cards', 'wpc-egift-cards' ),
			'wpcgc-analytics'    => esc_html__( 'Analytics', 'wpc-egift-cards' ),
			'wpcgc-settings'     => esc_html__( 'Settings', 'wpc-egift-cards' ),
			'wpcgc-localization' => esc_html__( 'Localization', 'wpc-egift-cards' ),
		];
		?>
		<div class="wrap wpcgc-wrap">
			<div class="wpcgc-settings-header">
				<div class="wpcgc-settings-header-inner">
					<div class="wpcgc-header-left">
						<div class="wpcgc-logo">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
								<rect width="20" height="12" x="2" y="6" rx="2"/>
								<path d="M12 12h.01"/>
								<path d="M17 12h.01"/>
								<path d="M7 12h.01"/>
							</svg>
						</div>
						<div>
							<h1>
								<?php echo esc_html__( 'WPC eGift Cards', 'wpc-egift-cards' ) . ' ' . esc_html( WPCGC_VERSION ); ?>
							</h1>
							<p class="wpcgc-tagline">
								<?php esc_html_e( 'Sell, manage, and redeem digital gift cards with beautiful templates, analytics, and a powerful balance engine.', 'wpc-egift-cards' ); ?>
							</p>
						</div>
					</div>
					<?php if ( $extra_buttons ) : ?>
						<div class="wpcgc-header-actions"><?php echo wp_kses_post( $extra_buttons ); ?></div>
					<?php endif; ?>
				</div>
			</div>

			<div class="wpcgc-admin-nav">
				<div class="wpcgc-nav-container">
					<?php foreach ( $nav_items as $slug => $label ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"
							class="wpcgc-nav-item <?php echo $current_page === $slug ? 'active' : ''; ?>">
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="wpcgc-page-content">
				<?php
	}

	/**
	 * Render shared admin footer.
	 */
	private static function render_footer() {
		?>
			</div><!-- .wpcgc-page-content -->
		</div><!-- .wpcgc-wrap -->
		<?php
	}

	/* ─── Page Renderers ───────────────────────────────────────────────── */

	/**
	 * Render the main gift cards list page.
	 */
	public static function render_cards_page() {
		$page     = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status   = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search   = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = 20;

		$result = Wpcgc_Card_Manager::query( [
			'status'   => $status,
			'search'   => $search,
			'per_page' => $per_page,
			'page'     => $page,
		] );

		$cards      = $result['cards'];
		$total      = $result['total'];
		$total_pages = ceil( $total / $per_page );

		// Status counts for filters
		$all_stats = Wpcgc_Analytics::get_stats( 'all' );
		$statuses  = $all_stats['statuses'] ?? [];

		self::render_header();
		include WPCGC_DIR . 'templates/admin/cards-list.php';
		self::render_footer();
	}

	/**
	 * Render the analytics dashboard page.
	 */
	public static function render_analytics_page() {
		$start_date = gmdate( 'Y-m-d', strtotime( '-7 days' ) );
		$end_date   = gmdate( 'Y-m-d' );

		$stats      = Wpcgc_Analytics::get_stats_by_date( $start_date, $end_date );
		$daily_data = Wpcgc_Analytics::get_daily_sales_by_date( $start_date, $end_date );

		self::render_header();
		include WPCGC_DIR . 'templates/admin/analytics.php';
		self::render_footer();
	}

	/**
	 * Render the settings page.
	 */
	public static function render_settings_page() {
		$settings = get_option( 'wpcgc_settings', [] );

		$defaults = [
			'brand_color'        => '#6366f1',
			'logo_url'           => '',
			'code_length'        => 12,
			'code_prefix'        => '',
			'code_format'        => 'grouped',
			'enable_qr'          => 'yes',
			'enable_scheduling'  => 'yes',
			'allow_gc_purchase'  => 'no',
			'preview_in_gallery' => 'no',
			'auto_select_amount' => 'no',
			'archive_btn_text'   => '',
			'message_max_length' => 500,
			'reminder_days'      => 'disable',
		];

		$settings = wp_parse_args( $settings, $defaults );

		self::render_header();
		include WPCGC_DIR . 'templates/admin/settings.php';
		self::render_footer();
	}

	/**
	 * Render the localization page.
	 */
	public static function render_localization_page() {
		$settings = get_option( 'wpcgc_localization', [] );

		self::render_header();
		include WPCGC_DIR . 'templates/admin/localization.php';
		self::render_footer();
	}

	/* ─── AJAX Handlers ────────────────────────────────────────────────── */

	/**
	 * AJAX: Edit a gift card (update recipient, message, etc.).
	 */
	public static function ajax_edit_card() {
		check_ajax_referer( 'wpcgc-admin-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'wpc-egift-cards' ) ] );
		}

		$card_id = absint( wp_unslash( $_POST['card_id'] ?? 0 ) );
		$card    = Wpcgc_Card_Manager::get( $card_id );

		if ( ! $card ) {
			wp_send_json_error( [ 'message' => __( 'Gift card not found.', 'wpc-egift-cards' ) ] );
		}

		$data = [];

		if ( isset( $_POST['recipient_name'] ) ) {
			$data['recipient_name'] = sanitize_text_field( wp_unslash( $_POST['recipient_name'] ?? '' ) );
		}

		if ( isset( $_POST['recipient_email'] ) ) {
			$data['recipient_email'] = sanitize_email( wp_unslash( $_POST['recipient_email'] ?? '' ) );
		}

		if ( isset( $_POST['personal_message'] ) ) {
			$data['personal_message'] = sanitize_textarea_field( wp_unslash( $_POST['personal_message'] ?? '' ) );
		}

		if ( isset( $_POST['expires_at'] ) ) {
			$data['expires_at'] = sanitize_text_field( wp_unslash( $_POST['expires_at'] ?? '' ) ) ?: null;
		}

		Wpcgc_Card_Manager::update( $card_id, $data );

		wp_send_json_success( [ 'message' => __( 'Gift card updated.', 'wpc-egift-cards' ) ] );
	}

	/**
	 * AJAX: Adjust gift card balance (credit/debit).
	 */
	public static function ajax_adjust_balance() {
		check_ajax_referer( 'wpcgc-admin-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'wpc-egift-cards' ) ] );
		}

		$card_id = absint( wp_unslash( $_POST['card_id'] ?? 0 ) );
		$amount  = floatval( wp_unslash( $_POST['amount'] ?? 0 ) );
		$type    = sanitize_key( wp_unslash( $_POST['type'] ?? 'credit' ) );
		$note    = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );

		if ( $amount <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Amount must be greater than zero.', 'wpc-egift-cards' ) ] );
		}

		if ( 'debit' === $type ) {
			$result = Wpcgc_Balance_Engine::debit( $card_id, $amount, 0, $note ?: __( 'Admin adjustment', 'wpc-egift-cards' ) );
		} else {
			$result = Wpcgc_Balance_Engine::credit( $card_id, $amount, 'adjustment', 0, $note ?: __( 'Admin adjustment', 'wpc-egift-cards' ) );
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		wp_send_json_success( [
			'message'       => __( 'Balance adjusted.', 'wpc-egift-cards' ),
			'balance_after' => $result['balance_after'],
			'formatted'     => wc_price( $result['balance_after'] ),
		] );
	}

	/**
	 * AJAX: Bulk generate gift cards.
	 */
	public static function ajax_bulk_generate() {
		check_ajax_referer( 'wpcgc-admin-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'wpc-egift-cards' ) ] );
		}

		$count          = absint( wp_unslash( $_POST['count'] ?? 0 ) );
		$amount         = floatval( wp_unslash( $_POST['amount'] ?? 0 ) );
		$expires        = sanitize_text_field( wp_unslash( $_POST['expires'] ?? '' ) );
		$individual_use = ! empty( $_POST['individual_use'] ) ? 1 : 0;

		if ( $count < 1 || $count > 500 ) {
			wp_send_json_error( [ 'message' => __( 'Count must be between 1 and 500.', 'wpc-egift-cards' ) ] );
		}

		if ( $amount <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Amount must be greater than zero.', 'wpc-egift-cards' ) ] );
		}

		$ids = Wpcgc_Card_Manager::bulk_generate( $count, $amount, $expires, $individual_use );

		wp_send_json_success( [
			'message' => sprintf(
				/* translators: %d: number of cards generated */
				__( '%d gift cards generated successfully.', 'wpc-egift-cards' ),
				count( $ids )
			),
			'count'   => count( $ids ),
		] );
	}

	/**
	 * AJAX: Toggle card status (active/disabled).
	 */
	public static function ajax_toggle_status() {
		check_ajax_referer( 'wpcgc-admin-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'wpc-egift-cards' ) ] );
		}

		$card_id = absint( wp_unslash( $_POST['card_id'] ?? 0 ) );
		$status  = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );

		$result = Wpcgc_Card_Manager::set_status( $card_id, $status );

		if ( ! $result ) {
			wp_send_json_error( [ 'message' => __( 'Failed to update status.', 'wpc-egift-cards' ) ] );
		}

		wp_send_json_success( [
			'message' => __( 'Status updated.', 'wpc-egift-cards' ),
			'status'  => $status,
		] );
	}

	/**
	 * AJAX: Resend gift card email.
	 */
	public static function ajax_resend_email() {
		check_ajax_referer( 'wpcgc-admin-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'wpc-egift-cards' ) ] );
		}

		$card_id  = absint( wp_unslash( $_POST['card_id'] ?? 0 ) );
		$to_email = sanitize_email( wp_unslash( $_POST['to_email'] ?? '' ) );

		$sent = Wpcgc_Delivery_Engine::resend( $card_id, $to_email );

		if ( $sent ) {
			wp_send_json_success( [ 'message' => __( 'Email sent successfully.', 'wpc-egift-cards' ) ] );
		}

		wp_send_json_error( [ 'message' => __( 'Failed to send email.', 'wpc-egift-cards' ) ] );
	}

	/**
	 * AJAX: Get transaction history for a card.
	 */
	public static function ajax_get_transactions() {
		check_ajax_referer( 'wpcgc-admin-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'wpc-egift-cards' ) ] );
		}

		$card_id      = absint( wp_unslash( $_POST['card_id'] ?? 0 ) );
		$transactions = Wpcgc_Balance_Engine::get_transactions( $card_id );
		$html         = '';

		if ( empty( $transactions ) ) {
			$html = '<tr><td colspan="5">' . esc_html__( 'No transactions found.', 'wpc-egift-cards' ) . '</td></tr>';
		} else {
			foreach ( $transactions as $txn ) {
				$type_class = in_array( $txn->type, [ 'credit', 'refund', 'top_up', 'adjustment' ], true ) ? 'credit' : 'debit';
				$sign       = 'credit' === $type_class ? '+' : '-';
				$html      .= '<tr class="wpcgc-txn-' . esc_attr( $type_class ) . '">';
				$html      .= '<td>' . esc_html( $txn->id ) . '</td>';
				$html      .= '<td><span class="wpcgc-txn-badge wpcgc-txn-badge--' . esc_attr( $type_class ) . '">' . esc_html( ucfirst( $txn->type ) ) . '</span></td>';
				$html      .= '<td>' . $sign . wp_kses_post( wc_price( $txn->amount ) ) . '</td>';
				$html      .= '<td>' . wp_kses_post( wc_price( $txn->balance_after ) ) . '</td>';
				$html      .= '<td>' . esc_html( $txn->note ) . '</td>';
				$html      .= '<td>' . esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $txn->created_at ) ) ) . '</td>';
				$html      .= '</tr>';
			}
		}

		wp_send_json_success( [ 'html' => $html ] );
	}

	/**
	 * AJAX: Get analytics data.
	 */
	public static function ajax_analytics() {
		check_ajax_referer( 'wpcgc-admin-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'wpc-egift-cards' ) ] );
		}

		$start_date = sanitize_text_field( wp_unslash( $_POST['start_date'] ?? '' ) );
		$end_date   = sanitize_text_field( wp_unslash( $_POST['end_date'] ?? '' ) );

		if ( empty( $start_date ) || empty( $end_date ) ) {
			$start_date = gmdate( 'Y-m-d', strtotime( '-30 days' ) );
			$end_date   = gmdate( 'Y-m-d' );
		}

		$stats      = Wpcgc_Analytics::get_stats_by_date( $start_date, $end_date );
		$daily_data = Wpcgc_Analytics::get_daily_sales_by_date( $start_date, $end_date );

		// Format prices for JSON
		$stats['sold_value_html']     = wc_price( $stats['sold_value'] );
		$stats['redeemed_value_html'] = wc_price( $stats['redeemed_value'] );
		$stats['liability_html']      = wc_price( $stats['liability'] );
		$stats['breakage_value_html'] = wc_price( $stats['breakage_value'] );

		wp_send_json_success( [
			'stats'      => $stats,
			'daily_data' => $daily_data,
		] );
	}

	/**
	 * AJAX: Export gift cards as CSV.
	 */
	public static function ajax_export_csv() {
		check_ajax_referer( 'wpcgc-admin-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'wpc-egift-cards' ) ] );
		}

		$result = Wpcgc_Card_Manager::query( [
			'per_page' => 10000,
			'page'     => 1,
		] );

		$rows = [];
		$rows[] = [
			'ID', 'Code', 'Initial Balance', 'Current Balance', 'Currency',
			'Status', 'Sender', 'Recipient', 'Created', 'Expires',
		];

		foreach ( $result['cards'] as $card ) {
			$rows[] = [
				$card->id,
				Wpcgc_Card_Manager::format_code( $card->code ),
				$card->initial_balance,
				$card->current_balance,
				$card->currency,
				$card->status,
				$card->sender_email,
				$card->recipient_email,
				$card->created_at,
				$card->expires_at ?: '',
			];
		}

		wp_send_json_success( [ 'rows' => $rows ] );
	}

	/* ─── Helpers ──────────────────────────────────────────────────────── */

	/**
	 * Get status label with badge class.
	 *
	 * @param string $status Card status.
	 *
	 * @return string HTML badge.
	 */
	public static function status_badge( $status ) {
		$labels = [
			'active'   => __( 'Active', 'wpc-egift-cards' ),
			'disabled' => __( 'Disabled', 'wpc-egift-cards' ),
			'expired'  => __( 'Expired', 'wpc-egift-cards' ),
			'depleted' => __( 'Depleted', 'wpc-egift-cards' ),
		];

		$label = $labels[ $status ] ?? ucfirst( $status );

		return '<span class="wpcgc-status-badge wpcgc-status-badge--' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}
}
