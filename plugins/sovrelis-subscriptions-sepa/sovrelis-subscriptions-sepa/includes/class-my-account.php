<?php
/**
 * WooCommerce "My Account > SEPA Subscriptions" customer portal.
 *
 * @package Sovrelis_Sepa_Subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sovrelis_Sepa_My_Account {

	/**
	 * WooCommerce My Account endpoint slug.
	 */
	public const ENDPOINT = 'abonnements-sepa';

	/**
	 * Initializes endpoint, My Account menu item, and customer actions.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'add_endpoint' ) );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'add_query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'add_menu_item' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render_endpoint_content' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_customer_actions' ) );
	}

	/**
	 * Registers the WordPress rewrite endpoint.
	 */
	public static function add_endpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	/**
	 * Declares the WooCommerce query var.
	 *
	 * @param array<string, string> $vars Existing query vars.
	 * @return array<string, string>
	 */
	public static function add_query_vars( array $vars ): array {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	/**
	 * Inserts "SEPA Subscriptions" into My Account navigation right after Orders.
	 *
	 * @param array<string, string> $items Menu items.
	 * @return array<string, string>
	 */
	public static function add_menu_item( array $items ): array {
		$new_items = array();
		foreach ( $items as $key => $label ) {
			$new_items[ $key ] = $label;
			if ( 'orders' === $key ) {
				$new_items[ self::ENDPOINT ] = __( 'SEPA Subscriptions', 'sovrelis-subscriptions-sepa' );
			}
		}

		if ( ! isset( $new_items[ self::ENDPOINT ] ) ) {
			$new_items[ self::ENDPOINT ] = __( 'SEPA Subscriptions', 'sovrelis-subscriptions-sepa' );
		}

		return $new_items;
	}

	/**
	 * Handles customer cancellation (or Pro portal action).
	 */
	public static function handle_customer_actions(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_user_logged_in() || ! isset( $_GET['sovrelis_client_action'], $_GET['sub_id'], $_GET['_wpnonce'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sub_id = absint( wp_unslash( $_GET['sub_id'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = sanitize_key( wp_unslash( $_GET['sovrelis_client_action'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce  = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'sovrelis_client_' . $action . '_' . $sub_id ) ) {
			wc_add_notice( __( 'Security link expired. Please try again.', 'sovrelis-subscriptions-sepa' ), 'error' );
			wp_safe_redirect( wc_get_account_endpoint_url( self::ENDPOINT ) );
			exit;
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'sovrelis_subscriptions';
		$user_id    = get_current_user_id();

		// Strict ownership check ensuring the subscription belongs to the logged-in customer.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sub = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d AND user_id = %d LIMIT 1',
				$table_name,
				$sub_id,
				$user_id
			)
		);

		if ( ! $sub ) {
			wc_add_notice( __( 'Subscription not found.', 'sovrelis-subscriptions-sepa' ), 'error' );
			wp_safe_redirect( wc_get_account_endpoint_url( self::ENDPOINT ) );
			exit;
		}

		if ( 'cancel' === $action && in_array( $sub->status, array( 'active', 'trial', 'paused', 'past_due' ), true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table_name,
				array(
					'status'   => 'cancelled',
					'end_date' => current_time( 'mysql', true ),
				),
				array( 'id' => $sub_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);

			do_action( 'sovrelis_sepa_subscription_status_changed', $sub_id, $sub->status, 'cancelled' );
			wc_add_notice( __( 'Your SEPA subscription has been cancelled.', 'sovrelis-subscriptions-sepa' ), 'success' );
		} else {
			do_action( 'sovrelis_sepa_handle_customer_action', $action, $sub );
		}

		wp_safe_redirect( wc_get_account_endpoint_url( self::ENDPOINT ) );
		exit;
	}

	/**
	 * Renders the SEPA Subscriptions table in My Account.
	 */
	public static function render_endpoint_content(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . 'sovrelis_subscriptions';
		$user_id    = get_current_user_id();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$subscriptions = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC',
				$table_name,
				$user_id
			)
		);

		if ( empty( $subscriptions ) ) {
			?>
			<div class="woocommerce-Message woocommerce-Message--info woocommerce-info">
				<a class="woocommerce-Button button" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">
					<?php esc_html_e( 'Browse shop', 'sovrelis-subscriptions-sepa' ); ?>
				</a>
				<?php esc_html_e( 'You have no active SEPA subscriptions yet.', 'sovrelis-subscriptions-sepa' ); ?>
			</div>
			<?php
			return;
		}

		$status_labels = array(
			'pending'   => __( 'Pending', 'sovrelis-subscriptions-sepa' ),
			'trial'     => __( 'Trial', 'sovrelis-subscriptions-sepa' ),
			'active'    => __( 'Active', 'sovrelis-subscriptions-sepa' ),
			'paused'    => __( 'Paused', 'sovrelis-subscriptions-sepa' ),
			'past_due'  => __( 'Past Due', 'sovrelis-subscriptions-sepa' ),
			'suspended' => __( 'Suspended', 'sovrelis-subscriptions-sepa' ),
			'cancelled' => __( 'Cancelled', 'sovrelis-subscriptions-sepa' ),
		);

		$periods = array(
			'day'   => __( 'day(s)', 'sovrelis-subscriptions-sepa' ),
			'week'  => __( 'week(s)', 'sovrelis-subscriptions-sepa' ),
			'month' => __( 'month', 'sovrelis-subscriptions-sepa' ),
			'year'  => __( 'year(s)', 'sovrelis-subscriptions-sepa' ),
		);
		?>
		<table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_orders account-orders-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Subscription', 'sovrelis-subscriptions-sepa' ); ?></th>
					<th><?php esc_html_e( 'Product', 'sovrelis-subscriptions-sepa' ); ?></th>
					<th><?php esc_html_e( 'Status', 'sovrelis-subscriptions-sepa' ); ?></th>
					<th><?php esc_html_e( 'Amount & Cycle', 'sovrelis-subscriptions-sepa' ); ?></th>
					<th><?php esc_html_e( 'Next Payment', 'sovrelis-subscriptions-sepa' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'sovrelis-subscriptions-sepa' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $subscriptions as $sub ) : ?>
					<?php
					$product_id  = (int) ( $sub->variation_id ?: $sub->product_id );
					$product     = wc_get_product( $product_id );
					$prod_name   = $product ? $product->get_name() : '#' . $product_id;
					$status_text = $status_labels[ $sub->status ] ?? $sub->status;
					$unit        = $periods[ $sub->billing_period ] ?? $sub->billing_period;
					if ( (int) $sub->billing_interval > 1 ) {
						/* translators: 1: billing interval number, 2: billing period unit */
						$cadence = sprintf( __( 'every %1$d %2$s', 'sovrelis-subscriptions-sepa' ), (int) $sub->billing_interval, $unit );
					} else {
						/* translators: %s: billing period unit */
						$cadence = sprintf( __( 'every %s', 'sovrelis-subscriptions-sepa' ), $unit );
					}

					$next_date = ( 'cancelled' !== $sub->status && ! empty( $sub->next_payment_date ) )
						? date_i18n( get_option( 'date_format' ), strtotime( $sub->next_payment_date ) )
						: '—';

					$actions = array();
					if ( in_array( $sub->status, array( 'active', 'trial', 'paused', 'past_due' ), true ) ) {
						$cancel_url        = wp_nonce_url(
							add_query_arg(
								array(
									'sovrelis_client_action' => 'cancel',
									'sub_id'                 => (int) $sub->id,
								),
								wc_get_account_endpoint_url( self::ENDPOINT )
							),
							'sovrelis_client_cancel_' . (int) $sub->id
						);
						$actions['cancel'] = array(
							'url'  => $cancel_url,
							'name' => __( 'Cancel', 'sovrelis-subscriptions-sepa' ),
						);
					}

					$actions = (array) apply_filters( 'sovrelis_sepa_my_account_actions', $actions, $sub );
					?>
					<tr>
						<td data-title="<?php esc_attr_e( 'Subscription', 'sovrelis-subscriptions-sepa' ); ?>">
							<strong>#<?php echo (int) $sub->id; ?></strong>
						</td>
						<td data-title="<?php esc_attr_e( 'Product', 'sovrelis-subscriptions-sepa' ); ?>">
							<?php echo esc_html( $prod_name ); ?>
						</td>
						<td data-title="<?php esc_attr_e( 'Status', 'sovrelis-subscriptions-sepa' ); ?>">
							<?php echo esc_html( $status_text ); ?>
						</td>
						<td data-title="<?php esc_attr_e( 'Amount & Cycle', 'sovrelis-subscriptions-sepa' ); ?>">
							<?php echo wp_kses_post( wc_price( (float) $sub->recurring_amount, array( 'currency' => $sub->currency ) ) ); ?>
							<small>(<?php echo esc_html( $cadence ); ?>)</small>
						</td>
						<td data-title="<?php esc_attr_e( 'Next Payment', 'sovrelis-subscriptions-sepa' ); ?>">
							<?php echo esc_html( $next_date ); ?>
						</td>
						<td data-title="<?php esc_attr_e( 'Actions', 'sovrelis-subscriptions-sepa' ); ?>">
							<?php foreach ( $actions as $key => $action_data ) : ?>
								<a href="<?php echo esc_url( $action_data['url'] ); ?>" class="woocommerce-button button <?php echo esc_attr( sanitize_html_class( $key ) ); ?>">
									<?php echo esc_html( $action_data['name'] ); ?>
								</a>
							<?php endforeach; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}

Sovrelis_Sepa_My_Account::init();