<?php
/**
 * Plugin Name: Explorer Soft - Stock Mail Notification
 * Description: Adds simple back-in-stock email notifications for out-of-stock WooCommerce products.
 * Version: 1.2.3
 * Requires at least: 6.0
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * Author: Explorer Soft Ltd
 * Author URI: https://720explorer.space/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: explorer-soft-stock-mail-notification
 *
 * @package ExplorerSoftStockMailNotification
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ESSMN_VERSION', '1.2.3' );
define( 'ESSMN_DB_VERSION', '1.0.1' );
define( 'ESSMN_FILE', __FILE__ );
define( 'ESSMN_OPTION', 'explorer_soft_stock_mail_notification_options' );
define( 'ESSMN_SETTINGS_GROUP', 'explorer_soft_stock_mail_notification_settings' );
define( 'ESSMN_MENU_SLUG', 'explorer-soft-stock-mail-notification' );
define( 'ESSMN_REQUESTS_SLUG', 'explorer-soft-stock-mail-notification-requests' );

/**
 * Get the stock notification database table name.
 *
 * @return string
 */
function essmn_table_name() {
	global $wpdb;

	return $wpdb->prefix . 'essmn_stock_notifications';
}

/**
 * Get default plugin settings.
 *
 * @return array<string, string|int>
 */
function essmn_default_options() {
	return array(
		'form_title'              => __( 'Notify me when available', 'explorer-soft-stock-mail-notification' ),
		'email_label'             => __( 'Email address', 'explorer-soft-stock-mail-notification' ),
		'email_placeholder'       => __( 'Your email address', 'explorer-soft-stock-mail-notification' ),
		'button_text'             => __( 'Notify me', 'explorer-soft-stock-mail-notification' ),
		'success_message'         => __( 'We will email you when this product is back in stock.', 'explorer-soft-stock-mail-notification' ),
		'already_active_message'  => __( 'You already have an active notification request for this product.', 'explorer-soft-stock-mail-notification' ),
		'already_instock_message' => __( 'This product is already in stock.', 'explorer-soft-stock-mail-notification' ),
		'invalid_message'         => __( 'Please enter a valid email address.', 'explorer-soft-stock-mail-notification' ),
		'rate_limited_message'    => __( 'Please wait before sending another stock notification request.', 'explorer-soft-stock-mail-notification' ),
		'email_subject'           => __( '{product_name} is back in stock', 'explorer-soft-stock-mail-notification' ),
		'email_body'              => __( '<p>Hello,</p><p><strong>{product_name}</strong> is back in stock.</p><p><a href="{product_url}">View the product</a></p><p>Regards,<br>{site_name}</p>', 'explorer-soft-stock-mail-notification' ),
		'button_background_color' => '#2271b1',
		'button_text_color'       => '#ffffff',
		'email_input_width'       => 260,
		'show_loop_form'          => '1',
		'rate_limit_enabled'      => '1',
		'rate_limit_requests'     => 3,
		'rate_limit_minutes'      => 15,
	);
}

/**
 * Get sanitized plugin settings merged with defaults.
 *
 * @return array<string, string|int>
 */
function essmn_get_options() {
	$options = get_option( ESSMN_OPTION, array() );

	if ( ! is_array( $options ) ) {
		$options = array();
	}

	return wp_parse_args( $options, essmn_default_options() );
}

/**
 * Get one plugin setting.
 *
 * @param string $key Option key.
 * @return string|int
 */
function essmn_get_option( $key ) {
	$options = essmn_get_options();

	return $options[ $key ] ?? essmn_default_options()[ $key ] ?? '';
}

/**
 * Sanitize settings submitted from the admin page.
 *
 * @param mixed $input Raw options.
 * @return array<string, string|int>
 */
function essmn_sanitize_options( $input ) {
	$input    = is_array( $input ) ? $input : array();
	$defaults = essmn_default_options();
	$output   = array();

	$text_fields = array(
		'form_title',
		'email_label',
		'email_placeholder',
		'button_text',
		'success_message',
		'already_active_message',
		'already_instock_message',
		'invalid_message',
		'rate_limited_message',
		'email_subject',
	);

	foreach ( $text_fields as $field ) {
		$value            = isset( $input[ $field ] ) ? sanitize_text_field( (string) $input[ $field ] ) : '';
		$output[ $field ] = '' !== $value ? $value : $defaults[ $field ];
	}

	$email_body            = isset( $input['email_body'] ) ? wp_kses_post( (string) $input['email_body'] ) : '';
	$output['email_body'] = '' !== trim( wp_strip_all_tags( $email_body ) ) ? $email_body : $defaults['email_body'];

	$button_background_color            = isset( $input['button_background_color'] ) ? sanitize_hex_color( (string) $input['button_background_color'] ) : '';
	$output['button_background_color'] = $button_background_color ? $button_background_color : $defaults['button_background_color'];

	$button_text_color            = isset( $input['button_text_color'] ) ? sanitize_hex_color( (string) $input['button_text_color'] ) : '';
	$output['button_text_color'] = $button_text_color ? $button_text_color : $defaults['button_text_color'];

	$email_input_width            = isset( $input['email_input_width'] ) ? absint( $input['email_input_width'] ) : (int) $defaults['email_input_width'];
	$output['email_input_width'] = min( 640, max( 160, $email_input_width ) );

	$rate_limit_requests            = isset( $input['rate_limit_requests'] ) ? absint( $input['rate_limit_requests'] ) : (int) $defaults['rate_limit_requests'];
	$output['rate_limit_requests'] = min( 100, max( 1, $rate_limit_requests ) );

	$rate_limit_minutes            = isset( $input['rate_limit_minutes'] ) ? absint( $input['rate_limit_minutes'] ) : (int) $defaults['rate_limit_minutes'];
	$output['rate_limit_minutes'] = min( 1440, max( 1, $rate_limit_minutes ) );

	$output['show_loop_form']     = ! empty( $input['show_loop_form'] ) ? '1' : '0';
	$output['rate_limit_enabled'] = ! empty( $input['rate_limit_enabled'] ) ? '1' : '0';

	return $output;
}

/**
 * Create or update the stock notification table.
 *
 * @return void
 */
function essmn_install() {
	global $wpdb;

	$table_name      = essmn_table_name();
	$charset_collate = $wpdb->get_charset_collate();

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	dbDelta(
		"CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL,
			email varchar(100) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			token varchar(64) NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			notified_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY product_email_status (product_id,email,status),
			KEY product_status (product_id,status),
			KEY token (token)
		) {$charset_collate};"
	);

	update_option( 'essmn_db_version', ESSMN_DB_VERSION, false );
}
register_activation_hook( ESSMN_FILE, 'essmn_install' );

/**
 * Ensure the feature table exists after plugin updates.
 *
 * @return void
 */
function essmn_maybe_install() {
	if ( ESSMN_DB_VERSION !== get_option( 'essmn_db_version' ) ) {
		essmn_install();
	}
}
add_action( 'plugins_loaded', 'essmn_maybe_install' );

/**
 * Check whether WooCommerce is available.
 *
 * @return bool
 */
function essmn_has_woocommerce() {
	return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
}

/**
 * Get the capability used for managing plugin settings.
 *
 * @return string
 */
function essmn_settings_capability() {
	return essmn_has_woocommerce() ? 'manage_woocommerce' : 'manage_options';
}

/**
 * Register plugin settings.
 *
 * @return void
 */
function essmn_register_settings() {
	register_setting(
		ESSMN_SETTINGS_GROUP,
		ESSMN_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'essmn_sanitize_options',
			'default'           => essmn_default_options(),
		)
	);
}
add_action( 'admin_init', 'essmn_register_settings' );

/**
 * Allows WooCommerce managers to save plugin settings.
 *
 * @return string
 */
function essmn_settings_page_capability() {
	return essmn_settings_capability();
}
add_filter( 'option_page_capability_' . ESSMN_SETTINGS_GROUP, 'essmn_settings_page_capability' );

/**
 * Register the admin settings page.
 *
 * @return void
 */
function essmn_register_admin_page() {
	$capability = essmn_settings_capability();

	if ( essmn_has_woocommerce() ) {
		add_submenu_page(
			'woocommerce',
			__( 'Stock Mail Notification', 'explorer-soft-stock-mail-notification' ),
			__( 'Stock Mail Notification', 'explorer-soft-stock-mail-notification' ),
			$capability,
			ESSMN_MENU_SLUG,
			'essmn_render_settings_page'
		);

		add_submenu_page(
			'woocommerce',
			__( 'Stock Notification Requests', 'explorer-soft-stock-mail-notification' ),
			__( 'Stock Requests', 'explorer-soft-stock-mail-notification' ),
			$capability,
			ESSMN_REQUESTS_SLUG,
			'essmn_render_requests_page'
		);

		return;
	}

	add_options_page(
		__( 'Stock Mail Notification', 'explorer-soft-stock-mail-notification' ),
		__( 'Stock Mail Notification', 'explorer-soft-stock-mail-notification' ),
		$capability,
		ESSMN_MENU_SLUG,
		'essmn_render_settings_page'
	);

	add_options_page(
		__( 'Stock Notification Requests', 'explorer-soft-stock-mail-notification' ),
		__( 'Stock Requests', 'explorer-soft-stock-mail-notification' ),
		$capability,
		ESSMN_REQUESTS_SLUG,
		'essmn_render_requests_page'
	);
}
add_action( 'admin_menu', 'essmn_register_admin_page' );

/**
 * Get the plugin settings URL.
 *
 * @return string
 */
function essmn_settings_url() {
	if ( essmn_has_woocommerce() ) {
		return admin_url( 'admin.php?page=' . ESSMN_MENU_SLUG );
	}

	return admin_url( 'options-general.php?page=' . ESSMN_MENU_SLUG );
}

/**
 * Get the plugin notification requests URL.
 *
 * @return string
 */
function essmn_requests_url() {
	if ( essmn_has_woocommerce() ) {
		return admin_url( 'admin.php?page=' . ESSMN_REQUESTS_SLUG );
	}

	return admin_url( 'options-general.php?page=' . ESSMN_REQUESTS_SLUG );
}

/**
 * Add a Settings link on the Plugins screen.
 *
 * @param array<int|string, string> $links Existing plugin action links.
 * @return array<int|string, string>
 */
function essmn_add_plugin_action_links( $links ) {
	if ( current_user_can( essmn_settings_capability() ) ) {
		$requests_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( essmn_requests_url() ),
			esc_html__( 'Requests', 'explorer-soft-stock-mail-notification' )
		);
		$settings_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( essmn_settings_url() ),
			esc_html__( 'Settings', 'explorer-soft-stock-mail-notification' )
		);

		array_unshift( $links, $settings_link );
		array_unshift( $links, $requests_link );
	}

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( ESSMN_FILE ), 'essmn_add_plugin_action_links' );

/**
 * Show an admin notice when WooCommerce is missing.
 *
 * @return void
 */
function essmn_missing_woocommerce_notice() {
	if ( essmn_has_woocommerce() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	?>
	<div class="notice notice-error">
		<p>
			<?php esc_html_e( 'Explorer Soft - Stock Mail Notification requires WooCommerce to show stock notification forms and send emails.', 'explorer-soft-stock-mail-notification' ); ?>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'essmn_missing_woocommerce_notice' );

/**
 * Build an option array field name.
 *
 * @param string $key Option key.
 * @return string
 */
function essmn_field_name( $key ) {
	return ESSMN_OPTION . '[' . $key . ']';
}

/**
 * Render a settings text input row.
 *
 * @param string $key Option key.
 * @param string $label Field label.
 * @param string $description Field description.
 * @param string $type Input type.
 * @param array<string, string|int> $attributes Extra attributes.
 * @return void
 */
function essmn_render_text_field( $key, $label, $description = '', $type = 'text', $attributes = array() ) {
	$options = essmn_get_options();
	$value   = isset( $options[ $key ] ) ? (string) $options[ $key ] : '';
	$id      = 'essmn-stock-notification-' . str_replace( '_', '-', $key );

	?>
	<tr>
		<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
		<td>
			<input
				type="<?php echo esc_attr( $type ); ?>"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( essmn_field_name( $key ) ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				<?php foreach ( $attributes as $attribute => $attribute_value ) : ?>
					<?php echo esc_attr( $attribute ); ?>="<?php echo esc_attr( $attribute_value ); ?>"
				<?php endforeach; ?>
			>
			<?php if ( $description ) : ?>
				<p class="description"><?php echo esc_html( $description ); ?></p>
			<?php endif; ?>
		</td>
	</tr>
	<?php
}

/**
 * Render a settings page.
 *
 * @return void
 */
function essmn_render_settings_page() {
	if ( ! current_user_can( essmn_settings_capability() ) ) {
		wp_die( esc_html__( 'You do not have permission to manage stock notification settings.', 'explorer-soft-stock-mail-notification' ) );
	}

	$options = essmn_get_options();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Explorer Soft - Stock Mail Notification', 'explorer-soft-stock-mail-notification' ); ?></h1>
		<p><?php esc_html_e( 'Customize the back-in-stock request form without making the setup heavy.', 'explorer-soft-stock-mail-notification' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
			<?php settings_fields( ESSMN_SETTINGS_GROUP ); ?>

			<h2><?php esc_html_e( 'Frontend text', 'explorer-soft-stock-mail-notification' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<?php
					essmn_render_text_field( 'form_title', __( 'Form title', 'explorer-soft-stock-mail-notification' ) );
					essmn_render_text_field( 'email_label', __( 'Email label', 'explorer-soft-stock-mail-notification' ) );
					essmn_render_text_field( 'email_placeholder', __( 'Email placeholder', 'explorer-soft-stock-mail-notification' ) );
					essmn_render_text_field( 'button_text', __( 'Button text', 'explorer-soft-stock-mail-notification' ) );
					essmn_render_text_field( 'success_message', __( 'Success message', 'explorer-soft-stock-mail-notification' ) );
					essmn_render_text_field( 'already_active_message', __( 'Already subscribed message', 'explorer-soft-stock-mail-notification' ) );
					essmn_render_text_field( 'already_instock_message', __( 'Already in stock message', 'explorer-soft-stock-mail-notification' ) );
					essmn_render_text_field( 'invalid_message', __( 'Invalid email message', 'explorer-soft-stock-mail-notification' ) );
					essmn_render_text_field( 'rate_limited_message', __( 'Rate limit message', 'explorer-soft-stock-mail-notification' ) );
					?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Appearance', 'explorer-soft-stock-mail-notification' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<?php
					essmn_render_text_field( 'button_background_color', __( 'Button color', 'explorer-soft-stock-mail-notification' ), '', 'color' );
					essmn_render_text_field( 'button_text_color', __( 'Button text color', 'explorer-soft-stock-mail-notification' ), '', 'color' );
					essmn_render_text_field(
						'email_input_width',
						__( 'Email field width', 'explorer-soft-stock-mail-notification' ),
						__( 'Single product form width in pixels. Mobile and catalog forms still fit the available space.', 'explorer-soft-stock-mail-notification' ),
						'number',
						array(
							'min'  => 160,
							'max'  => 640,
							'step' => 10,
						)
					);
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Catalog forms', 'explorer-soft-stock-mail-notification' ); ?></th>
						<td>
							<label for="essmn-stock-notification-show-loop-form">
								<input
									type="checkbox"
									id="essmn-stock-notification-show-loop-form"
									name="<?php echo esc_attr( essmn_field_name( 'show_loop_form' ) ); ?>"
									value="1"
									<?php checked( '1', (string) $options['show_loop_form'] ); ?>
								>
								<?php esc_html_e( 'Show the compact notification form in shop and category product lists.', 'explorer-soft-stock-mail-notification' ); ?>
							</label>
						</td>
					</tr>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Bot protection', 'explorer-soft-stock-mail-notification' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Rate limit', 'explorer-soft-stock-mail-notification' ); ?></th>
						<td>
							<label for="essmn-stock-notification-rate-limit-enabled">
								<input
									type="checkbox"
									id="essmn-stock-notification-rate-limit-enabled"
									name="<?php echo esc_attr( essmn_field_name( 'rate_limit_enabled' ) ); ?>"
									value="1"
									<?php checked( '1', (string) $options['rate_limit_enabled'] ); ?>
								>
								<?php esc_html_e( 'Limit repeated requests by visitor IP, product and email.', 'explorer-soft-stock-mail-notification' ); ?>
							</label>
						</td>
					</tr>
					<?php
					essmn_render_text_field(
						'rate_limit_requests',
						__( 'Allowed requests', 'explorer-soft-stock-mail-notification' ),
						__( 'Maximum valid form submissions before the visitor must wait.', 'explorer-soft-stock-mail-notification' ),
						'number',
						array(
							'min'  => 1,
							'max'  => 100,
							'step' => 1,
						)
					);
					essmn_render_text_field(
						'rate_limit_minutes',
						__( 'Window in minutes', 'explorer-soft-stock-mail-notification' ),
						__( 'The wait window for the rate limit counter.', 'explorer-soft-stock-mail-notification' ),
						'number',
						array(
							'min'  => 1,
							'max'  => 1440,
							'step' => 1,
						)
					);
					?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Email', 'explorer-soft-stock-mail-notification' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<?php
					essmn_render_text_field(
						'email_subject',
						__( 'Email subject', 'explorer-soft-stock-mail-notification' ),
						__( 'Available placeholders: {product_name}, {product_url}, {site_name}.', 'explorer-soft-stock-mail-notification' )
					);
					?>
					<tr>
						<th scope="row"><label for="essmn-stock-notification-email-body"><?php esc_html_e( 'Email body', 'explorer-soft-stock-mail-notification' ); ?></label></th>
						<td>
							<textarea
								id="essmn-stock-notification-email-body"
								name="<?php echo esc_attr( essmn_field_name( 'email_body' ) ); ?>"
								rows="7"
								class="large-text"
							><?php echo esc_textarea( (string) $options['email_body'] ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'Basic HTML is allowed. Available placeholders: {product_name}, {product_url}, {site_name}.', 'explorer-soft-stock-mail-notification' ); ?>
							</p>
						</td>
					</tr>
				</tbody>
			</table>

			<?php submit_button( __( 'Save settings', 'explorer-soft-stock-mail-notification' ) ); ?>
		</form>
	</div>
	<?php
}

/**
 * Format a stored MySQL datetime for the admin table.
 *
 * @param string|null $datetime Stored datetime.
 * @return string
 */
function essmn_format_datetime( $datetime ) {
	if ( empty( $datetime ) || '0000-00-00 00:00:00' === $datetime ) {
		return '-';
	}

	return mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $datetime );
}

/**
 * Get a readable product label for the admin requests table.
 *
 * @param int $product_id Product ID.
 * @return string
 */
function essmn_get_product_admin_label( $product_id ) {
	$product = essmn_has_woocommerce() ? wc_get_product( $product_id ) : null;

	if ( $product ) {
		return $product->get_name();
	}

	$title = get_the_title( $product_id );

	return $title ? $title : sprintf(
		/* translators: %d: Product ID. */
		__( 'Product #%d', 'explorer-soft-stock-mail-notification' ),
		$product_id
	);
}

/**
 * Render the notification requests admin page.
 *
 * @return void
 */
function essmn_render_requests_page() {
	global $wpdb;

	if ( ! current_user_can( essmn_settings_capability() ) ) {
		wp_die( esc_html__( 'You do not have permission to view stock notification requests.', 'explorer-soft-stock-mail-notification' ) );
	}

	$table_name = esc_sql( essmn_table_name() );
	$per_page   = 25;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination for the admin requests table.
	$paged      = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	$offset     = ( $paged - 1 ) * $per_page;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter for the admin requests table.
	$status     = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search for the admin requests table.
	$search     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$status_sql = in_array( $status, array( 'active', 'notified' ), true ) ? $status : '';
	$search_id  = ctype_digit( $search ) ? absint( $search ) : 0;
	$search_num = $search_id > 0 ? 1 : 0;
	$search_sql = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is escaped with esc_sql(); all user-controlled values use placeholders.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the plugin's custom local notification table for the admin list.
	$total_items = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table_name} WHERE (%s = '' OR status = %s) AND (%s = '' OR email LIKE %s OR (%d = 1 AND (product_id = %d OR id = %d)))",
			$status_sql,
			$status_sql,
			$search,
			$search_sql,
			$search_num,
			$search_id,
			$search_id
		)
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the plugin's custom local notification table for the admin list.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, product_id, email, status, created_at, updated_at, notified_at FROM {$table_name} WHERE (%s = '' OR status = %s) AND (%s = '' OR email LIKE %s OR (%d = 1 AND (product_id = %d OR id = %d))) ORDER BY created_at DESC LIMIT %d OFFSET %d",
			$status_sql,
			$status_sql,
			$search,
			$search_sql,
			$search_num,
			$search_id,
			$search_id,
			$per_page,
			$offset
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$total_pages = max( 1, (int) ceil( $total_items / $per_page ) );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Stock Notification Requests', 'explorer-soft-stock-mail-notification' ); ?></h1>
		<p><?php esc_html_e( 'Review submitted email requests and the WooCommerce products they belong to.', 'explorer-soft-stock-mail-notification' ); ?></p>

		<form method="get" action="">
			<input type="hidden" name="page" value="<?php echo esc_attr( ESSMN_REQUESTS_SLUG ); ?>">
			<label for="essmn-stock-notification-status-filter" class="screen-reader-text"><?php esc_html_e( 'Filter by status', 'explorer-soft-stock-mail-notification' ); ?></label>
			<select id="essmn-stock-notification-status-filter" name="status">
				<option value=""><?php esc_html_e( 'All statuses', 'explorer-soft-stock-mail-notification' ); ?></option>
				<option value="active" <?php selected( 'active', $status ); ?>><?php esc_html_e( 'Active', 'explorer-soft-stock-mail-notification' ); ?></option>
				<option value="notified" <?php selected( 'notified', $status ); ?>><?php esc_html_e( 'Notified', 'explorer-soft-stock-mail-notification' ); ?></option>
			</select>
			<label for="essmn-stock-notification-search" class="screen-reader-text"><?php esc_html_e( 'Search requests', 'explorer-soft-stock-mail-notification' ); ?></label>
			<input
				type="search"
				id="essmn-stock-notification-search"
				name="s"
				value="<?php echo esc_attr( $search ); ?>"
				placeholder="<?php esc_attr_e( 'Email or product ID', 'explorer-soft-stock-mail-notification' ); ?>"
			>
			<?php submit_button( __( 'Filter', 'explorer-soft-stock-mail-notification' ), 'secondary', '', false ); ?>
			<a class="button" href="<?php echo esc_url( essmn_requests_url() ); ?>"><?php esc_html_e( 'Reset', 'explorer-soft-stock-mail-notification' ); ?></a>
		</form>

		<p>
			<?php
			printf(
				/* translators: %s: Number of requests. */
				esc_html__( '%s request(s) found.', 'explorer-soft-stock-mail-notification' ),
				esc_html( number_format_i18n( $total_items ) )
			);
			?>
		</p>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Email', 'explorer-soft-stock-mail-notification' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Product', 'explorer-soft-stock-mail-notification' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'explorer-soft-stock-mail-notification' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Created', 'explorer-soft-stock-mail-notification' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last updated', 'explorer-soft-stock-mail-notification' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Notified', 'explorer-soft-stock-mail-notification' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr>
						<td colspan="6"><?php esc_html_e( 'No notification requests found.', 'explorer-soft-stock-mail-notification' ); ?></td>
					</tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$product_id   = (int) $row->product_id;
						$product_name = essmn_get_product_admin_label( $product_id );
						$edit_link    = get_edit_post_link( $product_id, '' );
						?>
						<tr>
							<td>
								<a href="mailto:<?php echo esc_attr( $row->email ); ?>"><?php echo esc_html( $row->email ); ?></a>
								<br>
								<code>#<?php echo esc_html( (string) (int) $row->id ); ?></code>
							</td>
							<td>
								<?php if ( $edit_link ) : ?>
									<a href="<?php echo esc_url( $edit_link ); ?>"><?php echo esc_html( $product_name ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $product_name ); ?>
								<?php endif; ?>
								<br>
								<code><?php echo esc_html( '#' . $product_id ); ?></code>
							</td>
							<td><?php echo esc_html( ucfirst( (string) $row->status ) ); ?></td>
							<td><?php echo esc_html( essmn_format_datetime( $row->created_at ) ); ?></td>
							<td><?php echo esc_html( essmn_format_datetime( $row->updated_at ) ); ?></td>
							<td><?php echo esc_html( essmn_format_datetime( $row->notified_at ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<?php if ( $total_pages > 1 ) : ?>
			<div class="tablenav bottom">
				<div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%', remove_query_arg( 'paged' ) ),
								'format'    => '',
								'current'   => $paged,
								'total'     => $total_pages,
								'prev_text' => __( '&laquo; Previous', 'explorer-soft-stock-mail-notification' ),
								'next_text' => __( 'Next &raquo;', 'explorer-soft-stock-mail-notification' ),
							)
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Load frontend styles.
 *
 * @return void
 */
function essmn_enqueue_styles() {
	if ( ! essmn_has_woocommerce() ) {
		return;
	}

	wp_enqueue_style(
		'explorer-soft-stock-mail-notification',
		plugins_url( 'assets/stock-notifications.css', ESSMN_FILE ),
		array(),
		ESSMN_VERSION
	);

	$options                 = essmn_get_options();
	$button_background_color = sanitize_hex_color( (string) $options['button_background_color'] );
	$button_text_color       = sanitize_hex_color( (string) $options['button_text_color'] );
	$email_input_width       = min( 640, max( 160, absint( $options['email_input_width'] ) ) );

	$inline_css = sprintf(
		'.essmn-stock-notification{--essmn-button-bg:%1$s;--essmn-button-color:%2$s;--essmn-email-width:%3$dpx;}',
		$button_background_color ? $button_background_color : '#2271b1',
		$button_text_color ? $button_text_color : '#ffffff',
		$email_input_width
	);

	wp_add_inline_style( 'explorer-soft-stock-mail-notification', $inline_css );
}
add_action( 'wp_enqueue_scripts', 'essmn_enqueue_styles' );

/**
 * Get the current stock notification redirect message.
 *
 * @return array<int, string>|null
 */
function essmn_get_current_message() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect status used only to display a WooCommerce notice.
	if ( empty( $_GET['stock_notification'] ) ) {
		return null;
	}

	$options = essmn_get_options();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect status used only to display a WooCommerce notice.
	$status  = sanitize_key( wp_unslash( $_GET['stock_notification'] ) );
	$types   = array(
		'subscribed'      => array( 'success', (string) $options['success_message'] ),
		'already_active'  => array( 'notice', (string) $options['already_active_message'] ),
		'already_instock' => array( 'notice', (string) $options['already_instock_message'] ),
		'invalid'         => array( 'error', (string) $options['invalid_message'] ),
		'rate_limited'    => array( 'error', (string) $options['rate_limited_message'] ),
	);

	return $types[ $status ] ?? null;
}

/**
 * Build the current product stock notification form.
 *
 * @param WC_Product $product Product object.
 * @return string
 */
function essmn_form_html( $product ) {
	if ( ! $product instanceof WC_Product || $product->is_in_stock() ) {
		return '';
	}

	$options = essmn_get_options();
	$email   = is_user_logged_in() ? wp_get_current_user()->user_email : '';
	$message = essmn_get_current_message();

	ob_start();
	?>
	<div class="essmn-stock-notification">
		<?php if ( $message ) : ?>
			<div class="essmn-stock-notification__message essmn-stock-notification__message--<?php echo esc_attr( $message[0] ); ?>">
				<?php echo esc_html( $message[1] ); ?>
			</div>
		<?php endif; ?>
		<p class="essmn-stock-notification__title"><?php echo esc_html( (string) $options['form_title'] ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="essmn-stock-notification__form">
			<input type="hidden" name="action" value="essmn_subscribe">
			<input type="hidden" name="product_id" value="<?php echo esc_attr( $product->get_id() ); ?>">
			<input type="text" name="website" value="" class="essmn-stock-notification__website" tabindex="-1" autocomplete="off">
			<?php wp_nonce_field( 'essmn_subscribe_' . $product->get_id(), 'essmn_nonce' ); ?>
			<label class="screen-reader-text" for="essmn-stock-notification-email-<?php echo esc_attr( $product->get_id() ); ?>">
				<?php echo esc_html( (string) $options['email_label'] ); ?>
			</label>
			<input
				type="email"
				id="essmn-stock-notification-email-<?php echo esc_attr( $product->get_id() ); ?>"
				name="email"
				value="<?php echo esc_attr( $email ); ?>"
				placeholder="<?php echo esc_attr( (string) $options['email_placeholder'] ); ?>"
				required
			>
			<button type="submit" class="button alt"><?php echo esc_html( (string) $options['button_text'] ); ?></button>
		</form>
	</div>
	<?php

	return ob_get_clean();
}

/**
 * Show stock notification status messages after redirects.
 *
 * @return void
 */
function essmn_notice() {
	if ( ! essmn_has_woocommerce() ) {
		return;
	}

	$message = essmn_get_current_message();

	if ( ! $message ) {
		return;
	}

	wc_print_notice( $message[1], $message[0] );
}
add_action( 'woocommerce_before_single_product', 'essmn_notice', 5 );

/**
 * Track stock notification forms rendered on the current request.
 *
 * @param int    $product_id Product ID.
 * @param string $context Render context.
 * @return bool
 */
function essmn_mark_rendered( $product_id, $context ) {
	static $rendered = array();

	$key = $context . ':' . (int) $product_id;

	if ( isset( $rendered[ $key ] ) ) {
		return false;
	}

	$rendered[ $key ] = true;

	return true;
}

/**
 * Append the stock notification form under standard WooCommerce stock text.
 *
 * @param string     $stock_html Stock HTML.
 * @param WC_Product $product Product object.
 * @return string
 */
function essmn_append_to_stock_html( $stock_html, $product ) {
	if ( is_admin() || ! is_product() || ! $product instanceof WC_Product || $product->is_in_stock() ) {
		return $stock_html;
	}

	if ( ! essmn_mark_rendered( $product->get_id(), 'single' ) ) {
		return $stock_html;
	}

	return $stock_html . essmn_form_html( $product );
}
add_filter( 'woocommerce_get_stock_html', 'essmn_append_to_stock_html', 20, 2 );

/**
 * Append the stock notification form under the ShopEngine Product Stock widget.
 *
 * ShopEngine renders stock through its own Elementor widget, so standard product
 * summary hooks are not always present on product pages built with it.
 *
 * @param string                $content Widget HTML.
 * @param Elementor\Widget_Base $widget Elementor widget.
 * @return string
 */
function essmn_append_to_shopengine_stock_widget( $content, $widget ) {
	if ( is_admin() || ! is_product() || ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ) {
		return $content;
	}

	if ( 'shopengine-product-stock' !== $widget->get_name() ) {
		return $content;
	}

	$product = wc_get_product( get_the_ID() );

	if ( ! $product instanceof WC_Product || $product->is_in_stock() ) {
		return $content;
	}

	if ( ! essmn_mark_rendered( $product->get_id(), 'single' ) ) {
		return $content;
	}

	return $content . essmn_form_html( $product );
}
add_filter( 'elementor/widget/render_content', 'essmn_append_to_shopengine_stock_widget', 20, 2 );

/**
 * Display the stock notification form on standard single product pages.
 *
 * @return void
 */
function essmn_single_product_form() {
	global $product;

	if ( ! $product instanceof WC_Product || ! essmn_mark_rendered( $product->get_id(), 'single' ) ) {
		return;
	}

	echo essmn_form_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action( 'woocommerce_single_product_summary', 'essmn_single_product_form', 35 );

/**
 * Display a compact stock notification form in product loops.
 *
 * @return void
 */
function essmn_loop_product_form() {
	global $product;

	if ( '1' !== (string) essmn_get_option( 'show_loop_form' ) || ! $product instanceof WC_Product || $product->is_in_stock() ) {
		return;
	}

	echo '<div class="essmn-stock-notification essmn-stock-notification--loop">';
	echo essmn_form_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '</div>';
}
add_action( 'woocommerce_after_shop_loop_item', 'essmn_loop_product_form', 12 );

/**
 * Get the visitor IP address used for local rate limiting.
 *
 * @return string
 */
function essmn_get_rate_limit_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		$ip = 'unknown';
	}

	/**
	 * Filters the IP value used for stock notification rate limiting.
	 *
	 * Sites behind a trusted proxy may use this to supply a proxy-aware IP.
	 *
	 * @param string $ip Visitor IP address.
	 */
	return (string) apply_filters( 'essmn_rate_limit_ip', $ip );
}

/**
 * Build the transient key for one rate limit bucket.
 *
 * @param int    $product_id Product ID.
 * @param string $email Customer email.
 * @param string $scope Rate limit scope.
 * @return string
 */
function essmn_rate_limit_key( $product_id, $email, $scope = 'email' ) {
	$bucket_parts = array(
		essmn_get_rate_limit_ip(),
		(int) $product_id,
	);

	if ( 'email' === $scope ) {
		$bucket_parts[] = strtolower( trim( $email ) );
	}

	$bucket = implode( '|', $bucket_parts );

	return 'essmn_rl_' . md5( wp_salt( 'auth' ) . '|' . $scope . '|' . $bucket );
}

/**
 * Check whether a request is currently rate limited.
 *
 * @param int    $product_id Product ID.
 * @param string $email Customer email.
 * @return bool
 */
function essmn_is_rate_limited( $product_id, $email ) {
	$options = essmn_get_options();

	if ( '1' !== (string) $options['rate_limit_enabled'] ) {
		return false;
	}

	$limit = max( 1, absint( $options['rate_limit_requests'] ) );

	foreach ( array( 'ip_product', 'email' ) as $scope ) {
		$data  = get_transient( essmn_rate_limit_key( $product_id, $email, $scope ) );
		$count = is_array( $data ) && isset( $data['count'] ) ? absint( $data['count'] ) : 0;

		if ( $count >= $limit ) {
			return true;
		}
	}

	return false;
}

/**
 * Record one valid form submission attempt in the local rate limit bucket.
 *
 * @param int    $product_id Product ID.
 * @param string $email Customer email.
 * @return void
 */
function essmn_record_rate_limit_attempt( $product_id, $email ) {
	$options = essmn_get_options();

	if ( '1' !== (string) $options['rate_limit_enabled'] ) {
		return;
	}

	$window = max( 1, absint( $options['rate_limit_minutes'] ) ) * MINUTE_IN_SECONDS;

	foreach ( array( 'ip_product', 'email' ) as $scope ) {
		$key     = essmn_rate_limit_key( $product_id, $email, $scope );
		$data    = get_transient( $key );
		$count   = is_array( $data ) && isset( $data['count'] ) ? absint( $data['count'] ) : 0;
		$payload = array(
			'count' => $count + 1,
		);

		set_transient( $key, $payload, $window );
	}
}

/**
 * Handle stock notification subscription requests.
 *
 * @return void
 */
function essmn_handle_subscribe() {
	global $wpdb;

	if ( ! essmn_has_woocommerce() ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
	$redirect   = $product_id ? get_permalink( $product_id ) : wc_get_page_permalink( 'shop' );

	if ( ! $redirect ) {
		$redirect = wc_get_page_permalink( 'shop' );
	}

	if ( ! empty( $_POST['website'] ) || ! $product_id || empty( $_POST['essmn_nonce'] ) ) {
		wp_safe_redirect( add_query_arg( 'stock_notification', 'invalid', $redirect ) );
		exit;
	}

	$nonce = sanitize_text_field( wp_unslash( $_POST['essmn_nonce'] ) );

	if ( ! wp_verify_nonce( $nonce, 'essmn_subscribe_' . $product_id ) ) {
		wp_safe_redirect( add_query_arg( 'stock_notification', 'invalid', $redirect ) );
		exit;
	}

	$product = wc_get_product( $product_id );
	$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

	if ( ! $product || ! is_email( $email ) ) {
		wp_safe_redirect( add_query_arg( 'stock_notification', 'invalid', $redirect ) );
		exit;
	}

	if ( $product->is_in_stock() ) {
		wp_safe_redirect( add_query_arg( 'stock_notification', 'already_instock', $redirect ) );
		exit;
	}

	if ( essmn_is_rate_limited( $product_id, $email ) ) {
		wp_safe_redirect( add_query_arg( 'stock_notification', 'rate_limited', $redirect ) );
		exit;
	}

	essmn_record_rate_limit_attempt( $product_id, $email );

	$table_name = esc_sql( essmn_table_name() );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks the plugin's custom local notification table before inserting a duplicate active request.
	$exists     = (int) $wpdb->get_var(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is escaped with esc_sql(); values use placeholders.
			"SELECT id FROM {$table_name} WHERE product_id = %d AND email = %s AND status = %s LIMIT 1",
			$product_id,
			$email,
			'active'
		)
	);

	if ( $exists ) {
		wp_safe_redirect( add_query_arg( 'stock_notification', 'already_active', $redirect ) );
		exit;
	}

	$now = current_time( 'mysql' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes a new row to the plugin's custom local notification table.
	$wpdb->insert(
		$table_name,
		array(
			'product_id'  => $product_id,
			'email'       => $email,
			'status'      => 'active',
			'token'       => wp_generate_password( 32, false, false ),
			'created_at'  => $now,
			'updated_at'  => $now,
			'notified_at' => null,
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
	);

	wp_safe_redirect( add_query_arg( 'stock_notification', 'subscribed', $redirect ) );
	exit;
}
add_action( 'admin_post_essmn_subscribe', 'essmn_handle_subscribe' );
add_action( 'admin_post_nopriv_essmn_subscribe', 'essmn_handle_subscribe' );

/**
 * Build replacement values for email templates.
 *
 * @param WC_Product $product Product object.
 * @param bool       $html Whether replacements are intended for HTML output.
 * @return array<string, string>
 */
function essmn_email_placeholders( $product, $html = false ) {
	$product_name = $product->get_name();
	$product_url  = get_permalink( $product->get_id() );
	$site_name    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	if ( $html ) {
		return array(
			'{product_name}' => esc_html( $product_name ),
			'{product_url}'  => esc_url( $product_url ),
			'{site_name}'    => esc_html( $site_name ),
		);
	}

	return array(
		'{product_name}' => $product_name,
		'{product_url}'  => $product_url,
		'{site_name}'    => $site_name,
	);
}

/**
 * Prepare an email subject for UTF-8 delivery.
 *
 * Some SMTP plugins build PHPMailer instances outside WordPress' wp_mail()
 * charset setup. Pre-encoding non-ASCII subjects keeps Cyrillic readable.
 *
 * @param string $subject Email subject.
 * @return string
 */
function essmn_prepare_email_subject( $subject ) {
	$subject = str_replace( array( "\r", "\n" ), '', wp_specialchars_decode( $subject, ENT_QUOTES ) );

	if ( ! preg_match( '/[^\x20-\x7E]/', $subject ) ) {
		return $subject;
	}

	if ( function_exists( 'mb_encode_mimeheader' ) ) {
		return mb_encode_mimeheader( $subject, 'UTF-8', 'B', ' ' );
	}

	return '=?UTF-8?B?' . base64_encode( $subject ) . '?=';
}

/**
 * Prepare HTML email content for UTF-8 delivery through conservative mailers.
 *
 * @param string $html Email HTML.
 * @return string
 */
function essmn_prepare_email_html( $html ) {
	$encoded = preg_replace_callback( '/[^\x00-\x7F]/u', 'essmn_encode_email_character_entity', $html );

	return is_string( $encoded ) ? $encoded : $html;
}

/**
 * Encode one UTF-8 character as an HTML numeric entity.
 *
 * @param array<int, string> $matches Regex callback matches.
 * @return string
 */
function essmn_encode_email_character_entity( $matches ) {
	$character = $matches[0];
	$codepoint = essmn_utf8_codepoint( $character );

	return $codepoint > 0 ? '&#' . $codepoint . ';' : $character;
}

/**
 * Get the Unicode codepoint for one UTF-8 character.
 *
 * @param string $character UTF-8 character.
 * @return int
 */
function essmn_utf8_codepoint( $character ) {
	if ( function_exists( 'mb_ord' ) ) {
		return (int) mb_ord( $character, 'UTF-8' );
	}

	if ( class_exists( 'IntlChar' ) ) {
		return (int) IntlChar::ord( $character );
	}

	$bytes = unpack( 'C*', $character );

	if ( ! is_array( $bytes ) || empty( $bytes[1] ) ) {
		return 0;
	}

	$first = (int) $bytes[1];

	if ( $first < 0x80 ) {
		return $first;
	}

	if ( ( $first & 0xE0 ) === 0xC0 && isset( $bytes[2] ) ) {
		return ( ( $first & 0x1F ) << 6 ) | ( (int) $bytes[2] & 0x3F );
	}

	if ( ( $first & 0xF0 ) === 0xE0 && isset( $bytes[2], $bytes[3] ) ) {
		return ( ( $first & 0x0F ) << 12 ) | ( ( (int) $bytes[2] & 0x3F ) << 6 ) | ( (int) $bytes[3] & 0x3F );
	}

	if ( ( $first & 0xF8 ) === 0xF0 && isset( $bytes[2], $bytes[3], $bytes[4] ) ) {
		return ( ( $first & 0x07 ) << 18 ) | ( ( (int) $bytes[2] & 0x3F ) << 12 ) | ( ( (int) $bytes[3] & 0x3F ) << 6 ) | ( (int) $bytes[4] & 0x3F );
	}

	return 0;
}

/**
 * Send stock notification emails for products that returned to stock.
 *
 * @param int        $product_id Product ID.
 * @param string     $stock_status New stock status.
 * @param WC_Product $product Product object.
 * @return void
 */
function essmn_maybe_send_emails( $product_id, $stock_status, $product ) {
	global $wpdb;

	if ( ! essmn_has_woocommerce() || 'instock' !== $stock_status || ! $product instanceof WC_Product ) {
		return;
	}

	$notification_product_ids = array( (int) $product_id );

	if ( $product->is_type( 'variation' ) && $product->get_parent_id() ) {
		$notification_product_ids[] = (int) $product->get_parent_id();
	}

	$notification_product_ids = array_values( array_unique( array_filter( $notification_product_ids ) ) );
	$placeholders             = implode( ', ', array_fill( 0, count( $notification_product_ids ), '%d' ) );
	$table_name               = esc_sql( essmn_table_name() );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads active requests from the plugin's custom local notification table when WooCommerce marks stock as available.
	$rows                     = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is escaped with esc_sql(); IN placeholders are generated as %d values only.
			"SELECT id, product_id, email FROM {$table_name} WHERE product_id IN ({$placeholders}) AND status = %s",
			array_merge( $notification_product_ids, array( 'active' ) )
		)
	);

	if ( empty( $rows ) ) {
		return;
	}

	$options          = essmn_get_options();
	$subject_template = (string) $options['email_subject'];
	$body_template    = (string) $options['email_body'];
	$headers          = array( 'Content-Type: text/html; charset=UTF-8' );
	$now              = current_time( 'mysql' );

	foreach ( $rows as $row ) {
		$notification_product = wc_get_product( (int) $row->product_id );

		if ( ! $notification_product ) {
			continue;
		}

		$subject = essmn_prepare_email_subject(
			wp_strip_all_tags(
				strtr(
					$subject_template,
					essmn_email_placeholders( $notification_product, false )
				)
			)
		);
		$message = wp_kses_post(
			strtr(
				$body_template,
				essmn_email_placeholders( $notification_product, true )
			)
		);

		add_filter( 'woocommerce_mail_content', 'essmn_prepare_email_html', PHP_INT_MAX );
		$sent = wc_mail( $row->email, $subject, $message, $headers );
		remove_filter( 'woocommerce_mail_content', 'essmn_prepare_email_html', PHP_INT_MAX );

		if ( $sent ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Updates the plugin's custom local notification table after a successful email.
			$wpdb->update(
				$table_name,
				array(
					'status'      => 'notified',
					'updated_at'  => $now,
					'notified_at' => $now,
				),
				array( 'id' => (int) $row->id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
	}
}
add_action( 'woocommerce_product_set_stock_status', 'essmn_maybe_send_emails', 20, 3 );
add_action( 'woocommerce_variation_set_stock_status', 'essmn_maybe_send_emails', 20, 3 );
