<?php
/**
 * WooCommerce integration for Doklad.ai.
 *
 * @package VictorEliotInvoiceSync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin controller.
 */
final class VEDAIS_Plugin {

	/** @var VEDAIS_Plugin|null */
	private static $instance = null;

	/** @var array|null */
	private $options = null;

	/** @var VEDAIS_API_Client|null */
	private $api = null;

	/** @var array<int,bool> */
	private $rendered_customer_orders = array();

	/**
	 * Get singleton instance.
	 *
	 * @return VEDAIS_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function __construct() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_notices', array( $this, 'render_dependency_notice' ) );
		add_action( 'admin_post_vedais_test_connection', array( $this, 'handle_test_connection' ) );
		add_action( 'admin_post_vedais_register_webhook', array( $this, 'handle_register_webhook' ) );

		add_action( 'woocommerce_order_status_changed', array( $this, 'maybe_sync_order_on_status' ), 20, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'maybe_create_credit_note_for_refund' ), 20, 2 );
		add_action( 'vedais_process_document', array( $this, 'process_document' ), 10, 4 );
		add_action( 'vedais_process_credit_note', array( $this, 'process_credit_note' ), 10, 3 );
		add_action( 'vedais_mark_document_paid', array( $this, 'process_mark_document_paid' ), 10, 3 );
		add_action( 'vedais_cancel_document', array( $this, 'process_cancel_document' ), 10, 3 );

		add_filter( 'woocommerce_order_actions', array( $this, 'register_order_actions' ) );
		add_action( 'woocommerce_order_action_vedais_create_invoice', array( $this, 'order_action_create_invoice' ) );
		add_action( 'woocommerce_order_action_vedais_create_proforma', array( $this, 'order_action_create_proforma' ) );
		add_action( 'woocommerce_order_action_vedais_mark_paid', array( $this, 'order_action_mark_paid' ) );
		add_action( 'woocommerce_order_action_vedais_create_credit_note', array( $this, 'order_action_create_credit_note' ) );
		add_action( 'woocommerce_order_action_vedais_cancel_document', array( $this, 'order_action_cancel_document' ) );

		add_filter( 'bulk_actions-edit-shop_order', array( $this, 'register_bulk_actions' ) );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'register_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'handle_bulk_actions' ), 10, 3 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( $this, 'handle_bulk_actions' ), 10, 3 );

		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_order_list_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_legacy_order_list_column' ), 20, 2 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_order_list_column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_hpos_order_list_column' ), 20, 2 );

		add_action( 'add_meta_boxes', array( $this, 'register_order_meta_box' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'admin_post_vedais_download_document', array( $this, 'handle_document_download' ) );
		add_action( 'admin_post_nopriv_vedais_download_document', array( $this, 'handle_document_download' ) );

		add_action( 'woocommerce_email_order_meta', array( $this, 'render_email_document_links' ), 20, 4 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'render_account_document_links' ), 20 );
		add_action( 'woocommerce_thankyou', array( $this, 'render_thankyou_document_links' ), 30 );
		add_filter( 'plugin_action_links_' . plugin_basename( VEDAIS_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Register the plugin settings array.
	 */
	public function register_settings() {
		register_setting(
			'vedais_settings',
			VEDAIS_OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => $this->default_options(),
			)
		);
	}

	/**
	 * Add the WooCommerce submenu.
	 */
	public function register_admin_menu() {
		add_submenu_page(
			class_exists( 'WooCommerce' ) ? 'woocommerce' : 'options-general.php',
			__( 'Doklad.ai invoice sync', 'victor-eliot-invoice-sync' ),
			__( 'Doklad.ai Sync', 'victor-eliot-invoice-sync' ),
			'manage_woocommerce',
			'vedais',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Warn when WooCommerce is not active.
	 */
	public function render_dependency_notice() {
		if ( class_exists( 'WooCommerce' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__( 'Victor Eliot Invoice Sync requires WooCommerce.', 'victor-eliot-invoice-sync' )
		);
	}

	/**
	 * Add Settings link on Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'admin.php?page=vedais' ) ),
				esc_html__( 'Settings', 'victor-eliot-invoice-sync' )
			)
		);

		return $links;
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	private function default_options() {
		return array(
			'enabled'                      => 'no',
			'api_base'                     => 'https://doklad.ai/api',
			'api_token'                    => '',
			'default_document'             => 'invoice',
			'trigger_statuses'             => array( 'processing', 'completed' ),
			'payment_rules'                => array(),
			'due_days'                     => 14,
			'variable_symbol'               => 'order_number',
			'include_shipping'             => 'yes',
			'include_fees'                 => 'yes',
			'include_variations'           => 'yes',
			'send_when_zero_total'         => 'no',
			'auto_record_paid'             => 'yes',
			'invoice_after_proforma_paid'  => 'yes',
			'auto_credit_notes'            => 'yes',
			'send_via_doklad'              => 'no',
			'send_document_types'          => array( 'invoice', 'proforma', 'credit_note' ),
			'document_email_subject'       => '',
			'document_email_message'       => '',
			'email_document_links'         => 'yes',
			'account_document_links'       => 'yes',
			'thankyou_document_links'      => 'yes',
			'customer_documents_heading'   => __( 'Documents', 'victor-eliot-invoice-sync' ),
			'customer_document_link_text'  => __( 'Download {type} {number} (PDF)', 'victor-eliot-invoice-sync' ),
			'auto_reverse_charge'          => 'yes',
			'paid_order_status'            => 'processing',
			'error_email'                  => sanitize_email( get_option( 'admin_email' ) ),
			'retry_attempts'               => 4,
			'retry_delay'                  => 5,
			'dry_run'                      => 'no',
			'debug_log'                    => 'no',
			'webhook_secret'               => '',
		);
	}

	/**
	 * Get merged options.
	 *
	 * @return array
	 */
	private function get_options() {
		if ( null === $this->options ) {
			$this->options = wp_parse_args( get_option( VEDAIS_OPTION_NAME, array() ), $this->default_options() );
		}

		return $this->options;
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array
	 */
	public function sanitize_options( $input ) {
		$input       = is_array( $input ) ? wp_unslash( $input ) : array();
		$old_options = $this->get_options();
		$output      = $this->default_options();
		$checkboxes  = array(
			'enabled',
			'include_shipping',
			'include_fees',
			'include_variations',
			'send_when_zero_total',
			'auto_record_paid',
			'invoice_after_proforma_paid',
			'auto_credit_notes',
			'send_via_doklad',
			'auto_reverse_charge',
			'email_document_links',
			'account_document_links',
			'thankyou_document_links',
			'dry_run',
			'debug_log',
		);

		foreach ( $checkboxes as $key ) {
			$raw_val        = isset( $input[ $key ] ) ? strtolower( trim( (string) $input[ $key ] ) ) : '';
			$output[ $key ] = ( '' !== $raw_val && ! in_array( $raw_val, array( 'no', '0', 'false', 'off' ), true ) ) ? 'yes' : 'no';
		}

		$api_base = isset( $input['api_base'] ) ? esc_url_raw( trim( (string) $input['api_base'] ) ) : '';
		$output['api_base'] = $api_base ? untrailingslashit( $api_base ) : 'https://doklad.ai/api';

		$document_types = array( 'none', 'invoice', 'proforma', 'simplified' );
		$default_document = isset( $input['default_document'] ) ? sanitize_key( $input['default_document'] ) : 'invoice';
		$output['default_document'] = in_array( $default_document, $document_types, true ) ? $default_document : 'invoice';
		$output['trigger_statuses'] = $this->sanitize_order_statuses( isset( $input['trigger_statuses'] ) ? (array) $input['trigger_statuses'] : array() );
		$output['due_days']         = min( 365, absint( isset( $input['due_days'] ) ? $input['due_days'] : 14 ) );
		$output['retry_attempts']   = min( 10, max( 1, absint( isset( $input['retry_attempts'] ) ? $input['retry_attempts'] : 4 ) ) );
		$output['retry_delay']      = min( 1440, max( 1, absint( isset( $input['retry_delay'] ) ? $input['retry_delay'] : 5 ) ) );
		$output['error_email']      = isset( $input['error_email'] ) ? sanitize_email( $input['error_email'] ) : '';
		$output['document_email_subject'] = isset( $input['document_email_subject'] ) ? sanitize_text_field( $input['document_email_subject'] ) : '';
		$output['document_email_message'] = isset( $input['document_email_message'] ) ? sanitize_textarea_field( $input['document_email_message'] ) : '';
		$output['customer_documents_heading'] = isset( $input['customer_documents_heading'] ) ? sanitize_text_field( $input['customer_documents_heading'] ) : __( 'Documents', 'victor-eliot-invoice-sync' );
		$output['customer_document_link_text'] = isset( $input['customer_document_link_text'] ) ? sanitize_text_field( $input['customer_document_link_text'] ) : __( 'Download {type} {number} (PDF)', 'victor-eliot-invoice-sync' );

		$send_document_types = isset( $input['send_document_types'] ) ? array_map( 'sanitize_key', (array) $input['send_document_types'] ) : array();
		$output['send_document_types'] = array_values( array_intersect( array( 'invoice', 'proforma', 'credit_note', 'simplified' ), $send_document_types ) );

		$variable_symbol = isset( $input['variable_symbol'] ) ? sanitize_key( $input['variable_symbol'] ) : 'order_number';
		$output['variable_symbol'] = in_array( $variable_symbol, array( 'order_number', 'order_id' ), true ) ? $variable_symbol : 'order_number';

		$paid_status = isset( $input['paid_order_status'] ) ? sanitize_key( $input['paid_order_status'] ) : 'processing';
		$output['paid_order_status'] = in_array( $paid_status, array_merge( array( 'none' ), $this->get_order_status_keys() ), true ) ? $paid_status : 'processing';

		$output['payment_rules'] = array();
		if ( isset( $input['payment_rules'] ) && is_array( $input['payment_rules'] ) ) {
			foreach ( $input['payment_rules'] as $gateway_id => $rule ) {
				$gateway_id = sanitize_key( $gateway_id );
				if ( '' === $gateway_id || ! is_array( $rule ) ) {
					continue;
				}

				$type = isset( $rule['document_type'] ) ? sanitize_key( $rule['document_type'] ) : 'default';
				if ( ! in_array( $type, array_merge( array( 'default' ), $document_types ), true ) ) {
					$type = 'default';
				}

				$method = isset( $rule['api_payment_method'] ) ? sanitize_key( $rule['api_payment_method'] ) : 'bank_transfer';
				if ( ! in_array( $method, array( 'bank_transfer', 'card', 'cash', 'online', 'cheque' ), true ) ) {
					$method = 'bank_transfer';
				}

				$raw_mark_paid = isset( $rule['mark_paid'] ) ? strtolower( trim( (string) $rule['mark_paid'] ) ) : '';
				$output['payment_rules'][ $gateway_id ] = array(
					'document_type'      => $type,
					'statuses'           => $this->sanitize_order_statuses( isset( $rule['statuses'] ) ? (array) $rule['statuses'] : array() ),
					'api_payment_method' => $method,
					'mark_paid'          => ( '' !== $raw_mark_paid && ! in_array( $raw_mark_paid, array( 'no', '0', 'false', 'off' ), true ) ) ? 'yes' : 'no',
				);
			}
		}

		$output['api_token']      = $this->sanitize_secret( $input, $old_options, 'api_token' );
		$output['webhook_secret'] = $this->sanitize_secret( $input, $old_options, 'webhook_secret' );
		$this->options            = $output;
		$this->api                = null;

		return $output;
	}

	/**
	 * Preserve or clear a write-only secret field.
	 *
	 * @param array  $input New settings.
	 * @param array  $old_options Existing settings.
	 * @param string $key Setting key.
	 * @return string
	 */
	private function sanitize_secret( $input, $old_options, $key ) {
		if ( ! empty( $input[ 'clear_' . $key ] ) ) {
			return '';
		}

		if ( isset( $input[ $key ] ) && '' !== trim( (string) $input[ $key ] ) ) {
			return sanitize_text_field( $input[ $key ] );
		}

		return isset( $old_options[ $key ] ) ? (string) $old_options[ $key ] : '';
	}

	/**
	 * Sanitize WooCommerce status keys.
	 *
	 * @param array $statuses Submitted statuses.
	 * @return array
	 */
	private function sanitize_order_statuses( $statuses ) {
		$available = $this->get_order_status_keys();
		$clean     = array();

		foreach ( $statuses as $status ) {
			$status = sanitize_key( $status );
			if ( in_array( $status, $available, true ) ) {
				$clean[] = $status;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Get status keys without wc- prefix.
	 *
	 * @return array
	 */
	private function get_order_status_keys() {
		if ( ! function_exists( 'wc_get_order_statuses' ) ) {
			return array( 'pending', 'on-hold', 'processing', 'completed', 'cancelled', 'refunded', 'failed' );
		}

		return array_map(
			static function ( $status ) {
				return preg_replace( '/^wc-/', '', $status );
			},
			array_keys( wc_get_order_statuses() )
		);
	}

	/**
	 * Render plugin settings.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage WooCommerce settings.', 'victor-eliot-invoice-sync' ) );
		}

		$options        = $this->get_options();
		$order_statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		$gateways       = $this->get_payment_gateways();
		$notice         = $this->get_admin_notice();
		$webhook_url    = rest_url( 'vedais/v1/doklad-ai-webhook' );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Doklad.ai for WooCommerce', 'victor-eliot-invoice-sync' ); ?></h1>
			<p><?php echo esc_html__( 'Invoices, proformas, credit notes, payment sync, secure customer PDFs, and retry-safe background processing.', 'victor-eliot-invoice-sync' ); ?></p>

			<?php if ( $notice ) : ?>
				<div class="notice <?php echo 'success' === $notice['status'] ? 'notice-success' : 'notice-error'; ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'vedais_settings' ); ?>

				<h2><?php echo esc_html__( 'Connection', 'victor-eliot-invoice-sync' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="vedais_api_base"><?php echo esc_html__( 'API base URL', 'victor-eliot-invoice-sync' ); ?></label></th>
						<td>
							<input class="regular-text" id="vedais_api_base" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[api_base]" type="url" value="<?php echo esc_attr( $options['api_base'] ); ?>">
							<p class="description"><?php echo esc_html__( 'Current Doklad.ai API base: https://doklad.ai/api', 'victor-eliot-invoice-sync' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="vedais_api_token"><?php echo esc_html__( 'API key', 'victor-eliot-invoice-sync' ); ?></label></th>
						<td>
							<input class="regular-text" id="vedais_api_token" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[api_token]" type="password" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $options['api_token'] ? __( 'Key saved. Leave blank to keep it.', 'victor-eliot-invoice-sync' ) : __( 'dk_...', 'victor-eliot-invoice-sync' ) ); ?>">
							<label style="display:block;margin-top:6px"><input type="checkbox" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[clear_api_token]" value="yes"> <?php echo esc_html__( 'Clear saved key', 'victor-eliot-invoice-sync' ); ?></label>
							<p class="description"><?php echo esc_html__( 'Create the key in Doklad.ai under Settings > Integrations > API keys and webhooks.', 'victor-eliot-invoice-sync' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html__( 'Automatic documents', 'victor-eliot-invoice-sync' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Automatic sync', 'victor-eliot-invoice-sync' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[enabled]" value="yes" <?php checked( $options['enabled'], 'yes' ); ?>> <?php echo esc_html__( 'Create documents automatically when configured order states are reached.', 'victor-eliot-invoice-sync' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="vedais_default_document"><?php echo esc_html__( 'Default document', 'victor-eliot-invoice-sync' ); ?></label></th>
						<td>
							<select id="vedais_default_document" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[default_document]">
								<?php $this->render_document_type_options( $options['default_document'], false ); ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Default trigger states', 'victor-eliot-invoice-sync' ); ?></th>
						<td><?php $this->render_status_checkboxes( VEDAIS_OPTION_NAME . '[trigger_statuses][]', $options['trigger_statuses'], $order_statuses ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="vedais_due_days"><?php echo esc_html__( 'Due days', 'victor-eliot-invoice-sync' ); ?></label></th>
						<td><input class="small-text" id="vedais_due_days" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[due_days]" type="number" min="0" max="365" value="<?php echo esc_attr( (int) $options['due_days'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="vedais_variable_symbol"><?php echo esc_html__( 'Variable symbol', 'victor-eliot-invoice-sync' ); ?></label></th>
						<td>
							<select id="vedais_variable_symbol" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[variable_symbol]">
								<option value="order_number" <?php selected( $options['variable_symbol'], 'order_number' ); ?>><?php echo esc_html__( 'Order number', 'victor-eliot-invoice-sync' ); ?></option>
								<option value="order_id" <?php selected( $options['variable_symbol'], 'order_id' ); ?>><?php echo esc_html__( 'Order ID', 'victor-eliot-invoice-sync' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html__( 'Rules by payment method', 'victor-eliot-invoice-sync' ); ?></h2>
				<p><?php echo esc_html__( 'A payment rule overrides the default document and states for that gateway.', 'victor-eliot-invoice-sync' ); ?></p>
				<table class="widefat striped" style="max-width:1200px">
					<thead><tr><th><?php echo esc_html__( 'Gateway', 'victor-eliot-invoice-sync' ); ?></th><th><?php echo esc_html__( 'Document', 'victor-eliot-invoice-sync' ); ?></th><th><?php echo esc_html__( 'Trigger states', 'victor-eliot-invoice-sync' ); ?></th><th><?php echo esc_html__( 'Doklad.ai payment method', 'victor-eliot-invoice-sync' ); ?></th><th><?php echo esc_html__( 'Paid on paid order', 'victor-eliot-invoice-sync' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $gateways as $gateway_id => $gateway_title ) : ?>
						<?php
						$rule = isset( $options['payment_rules'][ $gateway_id ] ) ? $options['payment_rules'][ $gateway_id ] : array();
						$rule = wp_parse_args( $rule, array( 'document_type' => 'default', 'statuses' => array(), 'api_payment_method' => $this->guess_api_payment_method( $gateway_id ), 'mark_paid' => 'yes' ) );
						$field_base = VEDAIS_OPTION_NAME . '[payment_rules][' . $gateway_id . ']';
						?>
						<tr>
							<td><strong><?php echo esc_html( $gateway_title ); ?></strong><br><code><?php echo esc_html( $gateway_id ); ?></code></td>
							<td><select name="<?php echo esc_attr( $field_base ); ?>[document_type]"><?php $this->render_document_type_options( $rule['document_type'], true ); ?></select></td>
							<td><?php $this->render_status_checkboxes( $field_base . '[statuses][]', $rule['statuses'], $order_statuses, true ); ?></td>
							<td><?php $this->render_payment_method_select( $field_base . '[api_payment_method]', $rule['api_payment_method'] ); ?></td>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $field_base ); ?>[mark_paid]" value="yes" <?php checked( $rule['mark_paid'], 'yes' ); ?>> <?php echo esc_html__( 'Yes', 'victor-eliot-invoice-sync' ); ?></label></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<h2><?php echo esc_html__( 'Document workflow', 'victor-eliot-invoice-sync' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php echo esc_html__( 'Order data', 'victor-eliot-invoice-sync' ); ?></th><td>
						<?php $this->render_checkbox( 'include_shipping', $options, __( 'Include shipping lines', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'include_fees', $options, __( 'Include fee lines', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'include_variations', $options, __( 'Include product variation attributes', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'send_when_zero_total', $options, __( 'Allow zero-total documents', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'auto_reverse_charge', $options, __( 'Mark zero-tax EU B2B orders with a VAT ID as reverse charge', 'victor-eliot-invoice-sync' ) ); ?>
					</td></tr>
					<tr><th scope="row"><?php echo esc_html__( 'Automation', 'victor-eliot-invoice-sync' ); ?></th><td>
						<?php $this->render_checkbox( 'auto_record_paid', $options, __( 'Record a Doklad.ai payment when WooCommerce reports the order paid', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'invoice_after_proforma_paid', $options, __( 'Create a final invoice after a paid proforma', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'auto_credit_notes', $options, __( 'Create full or partial credit notes for WooCommerce refunds', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'send_via_doklad', $options, __( 'Ask Doklad.ai to email newly created documents', 'victor-eliot-invoice-sync' ) ); ?>
						<div style="margin:6px 0 0 24px">
							<?php foreach ( array( 'invoice', 'proforma', 'credit_note', 'simplified' ) as $email_type ) : ?>
								<label style="display:inline-block;margin-right:16px"><input type="checkbox" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[send_document_types][]" value="<?php echo esc_attr( $email_type ); ?>" <?php checked( in_array( $email_type, $options['send_document_types'], true ) ); ?>> <?php echo esc_html( $this->document_type_label( $email_type ) ); ?></label>
							<?php endforeach; ?>
						</div>
					</td></tr>
					<tr><th scope="row"><label for="vedais_document_email_subject"><?php echo esc_html__( 'Doklad.ai email', 'victor-eliot-invoice-sync' ); ?></label></th><td>
						<input class="regular-text" id="vedais_document_email_subject" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[document_email_subject]" type="text" maxlength="200" value="<?php echo esc_attr( $options['document_email_subject'] ); ?>" placeholder="<?php echo esc_attr__( 'Optional subject', 'victor-eliot-invoice-sync' ); ?>">
						<p><textarea class="large-text" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[document_email_message]" rows="3" maxlength="5000" placeholder="<?php echo esc_attr__( 'Optional message', 'victor-eliot-invoice-sync' ); ?>"><?php echo esc_textarea( $options['document_email_message'] ); ?></textarea></p>
						<p class="description"><?php echo esc_html__( 'Available placeholders: {order_number}, {document_type}, {document_number}.', 'victor-eliot-invoice-sync' ); ?></p>
					</td></tr>
					<tr><th scope="row"><?php echo esc_html__( 'Customer access', 'victor-eliot-invoice-sync' ); ?></th><td>
						<?php $this->render_checkbox( 'email_document_links', $options, __( 'Show secure PDF links in WooCommerce customer emails', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'account_document_links', $options, __( 'Show secure PDF links in My Account', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'thankyou_document_links', $options, __( 'Show secure PDF links on the thank-you page', 'victor-eliot-invoice-sync' ) ); ?>
					</td></tr>
					<tr><th scope="row"><label for="vedais_customer_documents_heading"><?php echo esc_html__( 'Customer link text', 'victor-eliot-invoice-sync' ); ?></label></th><td>
						<input class="regular-text" id="vedais_customer_documents_heading" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[customer_documents_heading]" type="text" value="<?php echo esc_attr( $options['customer_documents_heading'] ); ?>">
						<p><input class="regular-text" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[customer_document_link_text]" type="text" value="<?php echo esc_attr( $options['customer_document_link_text'] ); ?>"></p>
						<p class="description"><?php echo esc_html__( 'The link supports {type} and {number}.', 'victor-eliot-invoice-sync' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="vedais_paid_order_status"><?php echo esc_html__( 'Order state after paid webhook', 'victor-eliot-invoice-sync' ); ?></label></th><td>
						<select id="vedais_paid_order_status" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[paid_order_status]">
							<option value="none" <?php selected( $options['paid_order_status'], 'none' ); ?>><?php echo esc_html__( 'Do not change', 'victor-eliot-invoice-sync' ); ?></option>
							<?php foreach ( $order_statuses as $status_key => $label ) : $clean_status = preg_replace( '/^wc-/', '', $status_key ); ?>
								<option value="<?php echo esc_attr( $clean_status ); ?>" <?php selected( $options['paid_order_status'], $clean_status ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td></tr>
				</table>

				<h2><?php echo esc_html__( 'Reliability and diagnostics', 'victor-eliot-invoice-sync' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="vedais_retry_attempts"><?php echo esc_html__( 'Retry policy', 'victor-eliot-invoice-sync' ); ?></label></th><td>
						<input class="small-text" id="vedais_retry_attempts" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[retry_attempts]" type="number" min="1" max="10" value="<?php echo esc_attr( (int) $options['retry_attempts'] ); ?>"> <?php echo esc_html__( 'attempts, starting after', 'victor-eliot-invoice-sync' ); ?>
						<input class="small-text" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[retry_delay]" type="number" min="1" max="1440" value="<?php echo esc_attr( (int) $options['retry_delay'] ); ?>"> <?php echo esc_html__( 'minutes', 'victor-eliot-invoice-sync' ); ?>
					</td></tr>
					<tr><th scope="row"><label for="vedais_error_email"><?php echo esc_html__( 'Failure email', 'victor-eliot-invoice-sync' ); ?></label></th><td><input class="regular-text" id="vedais_error_email" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[error_email]" type="email" value="<?php echo esc_attr( $options['error_email'] ); ?>"></td></tr>
					<tr><th scope="row"><?php echo esc_html__( 'Diagnostics', 'victor-eliot-invoice-sync' ); ?></th><td>
						<?php $this->render_checkbox( 'dry_run', $options, __( 'Dry run: build and record payload hashes without calling Doklad.ai', 'victor-eliot-invoice-sync' ) ); ?>
						<?php $this->render_checkbox( 'debug_log', $options, __( 'Write events to WooCommerce > Status > Logs', 'victor-eliot-invoice-sync' ) ); ?>
					</td></tr>
					<tr><th scope="row"><label for="vedais_webhook_secret"><?php echo esc_html__( 'Webhook secret', 'victor-eliot-invoice-sync' ); ?></label></th><td>
						<input class="regular-text" id="vedais_webhook_secret" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[webhook_secret]" type="password" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $options['webhook_secret'] ? __( 'Secret saved. Leave blank to keep it.', 'victor-eliot-invoice-sync' ) : __( 'Register below or paste a secret', 'victor-eliot-invoice-sync' ) ); ?>">
						<label style="display:block;margin-top:6px"><input type="checkbox" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[clear_webhook_secret]" value="yes"> <?php echo esc_html__( 'Clear saved secret', 'victor-eliot-invoice-sync' ); ?></label>
						<p class="description"><?php echo esc_html__( 'Webhook URL:', 'victor-eliot-invoice-sync' ); ?> <code><?php echo esc_html( $webhook_url ); ?></code></p>
					</td></tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr>
			<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="vedais_test_connection">
					<?php wp_nonce_field( 'vedais_test_connection' ); ?>
					<?php submit_button( __( 'Test connection', 'victor-eliot-invoice-sync' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="vedais_register_webhook">
					<?php wp_nonce_field( 'vedais_register_webhook' ); ?>
					<?php submit_button( __( 'Register webhook in Doklad.ai', 'victor-eliot-invoice-sync' ), 'secondary', 'submit', false ); ?>
				</form>
				<a class="button" href="https://doklad.ai/api/docs/" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Open API documentation', 'victor-eliot-invoice-sync' ); ?></a>
			</div>
		</div>
		<?php
	}

	/**
	 * Get a nonce-protected settings notice.
	 *
	 * @return array|null
	 */
	private function get_admin_notice() {
		$nonce = isset( $_GET['vedais_notice_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['vedais_notice_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'vedais_notice' ) ) {
			return null;
		}

		return array(
			'status'  => isset( $_GET['vedais_status'] ) ? sanitize_key( wp_unslash( $_GET['vedais_status'] ) ) : 'error',
			'message' => isset( $_GET['vedais_message'] ) ? sanitize_text_field( wp_unslash( $_GET['vedais_message'] ) ) : '',
		);
	}

	/**
	 * Render a settings checkbox.
	 *
	 * @param string $key Option key.
	 * @param array  $options Options.
	 * @param string $label Label.
	 */
	private function render_checkbox( $key, $options, $label ) {
		?>
		<label style="display:block;margin-bottom:6px"><input type="checkbox" name="<?php echo esc_attr( VEDAIS_OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="yes" <?php checked( isset( $options[ $key ] ) ? $options[ $key ] : 'no', 'yes' ); ?>> <?php echo esc_html( $label ); ?></label>
		<?php
	}

	/**
	 * Render document type options.
	 *
	 * @param string $selected Selected value.
	 * @param bool   $include_default Whether to include default.
	 */
	private function render_document_type_options( $selected, $include_default ) {
		$types = array(
			'none'       => __( 'Disabled', 'victor-eliot-invoice-sync' ),
			'invoice'    => __( 'Invoice', 'victor-eliot-invoice-sync' ),
			'proforma'   => __( 'Proforma', 'victor-eliot-invoice-sync' ),
			'simplified' => __( 'Simplified tax document', 'victor-eliot-invoice-sync' ),
		);

		if ( $include_default ) {
			$types = array( 'default' => __( 'Use default', 'victor-eliot-invoice-sync' ) ) + $types;
		}

		foreach ( $types as $value => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $selected, $value, false ), esc_html( $label ) );
		}
	}

	/**
	 * Render compact status checkboxes.
	 *
	 * @param string $name Field name.
	 * @param array  $selected Selected statuses.
	 * @param array  $statuses Status labels.
	 * @param bool   $empty_is_default Show default hint.
	 */
	private function render_status_checkboxes( $name, $selected, $statuses, $empty_is_default = false ) {
		foreach ( $statuses as $status_key => $label ) {
			$clean = preg_replace( '/^wc-/', '', $status_key );
			printf(
				'<label style="display:block"><input type="checkbox" name="%1$s" value="%2$s" %3$s> %4$s</label>',
				esc_attr( $name ),
				esc_attr( $clean ),
				checked( in_array( $clean, (array) $selected, true ), true, false ),
				esc_html( $label )
			);
		}

		if ( $empty_is_default ) {
			echo '<span class="description">' . esc_html__( 'No selection uses the default trigger states.', 'victor-eliot-invoice-sync' ) . '</span>';
		}
	}

	/**
	 * Render Doklad.ai payment method select.
	 *
	 * @param string $name Field name.
	 * @param string $selected Selected value.
	 */
	private function render_payment_method_select( $name, $selected ) {
		$methods = array(
			'bank_transfer' => __( 'Bank transfer', 'victor-eliot-invoice-sync' ),
			'card'          => __( 'Card', 'victor-eliot-invoice-sync' ),
			'cash'          => __( 'Cash', 'victor-eliot-invoice-sync' ),
			'online'        => __( 'Online', 'victor-eliot-invoice-sync' ),
			'cheque'        => __( 'Other / cheque', 'victor-eliot-invoice-sync' ),
		);

		echo '<select name="' . esc_attr( $name ) . '">';
		foreach ( $methods as $value => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $selected, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Read installed payment gateways.
	 *
	 * @return array
	 */
	private function get_payment_gateways() {
		$gateways = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
				$gateways[ sanitize_key( $gateway->id ) ] = wp_strip_all_tags( $gateway->get_title() ? $gateway->get_title() : $gateway->get_method_title() );
			}
		}

		if ( empty( $gateways ) ) {
			$gateways = array(
				'bacs'   => __( 'Direct bank transfer', 'victor-eliot-invoice-sync' ),
				'cod'    => __( 'Cash on delivery', 'victor-eliot-invoice-sync' ),
				'cheque' => __( 'Cheque payments', 'victor-eliot-invoice-sync' ),
			);
		}

		return $gateways;
	}

	/**
	 * Guess Doklad.ai payment method from WooCommerce gateway ID.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string
	 */
	private function guess_api_payment_method( $gateway_id ) {
		$gateway_id = strtolower( (string) $gateway_id );
		if ( false !== strpos( $gateway_id, 'cod' ) || false !== strpos( $gateway_id, 'cash' ) ) {
			return 'cash';
		}
		if ( false !== strpos( $gateway_id, 'card' ) || false !== strpos( $gateway_id, 'stripe' ) ) {
			return 'card';
		}
		if ( false !== strpos( $gateway_id, 'paypal' ) || false !== strpos( $gateway_id, 'online' ) || false !== strpos( $gateway_id, 'gopay' ) ) {
			return 'online';
		}
		if ( false !== strpos( $gateway_id, 'cheque' ) ) {
			return 'cheque';
		}

		return 'bank_transfer';
	}

	/**
	 * Test the configured API key.
	 */
	public function handle_test_connection() {
		$this->guard_admin_post( 'vedais_test_connection' );
		$response = $this->get_api()->request( 'GET', '/invoices?limit=1' );

		if ( is_wp_error( $response ) ) {
			$this->redirect_with_notice( 'error', $response->get_error_message() );
		}

		$this->redirect_with_notice( 'success', __( 'Doklad.ai connection is working.', 'victor-eliot-invoice-sync' ) );
	}

	/**
	 * Register the plugin webhook with Doklad.ai.
	 */
	public function handle_register_webhook() {
		$this->guard_admin_post( 'vedais_register_webhook' );
		$response = $this->get_api()->request(
			'POST',
			'/settings/webhooks',
			array(
				'url'    => rest_url( 'vedais/v1/doklad-ai-webhook' ),
				'events' => array( 'invoice.paid', 'invoice.overdue', 'invoice.status_changed', 'invoice.sent', 'invoice.cancelled', 'payment.received', 'payment.matched' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->redirect_with_notice( 'error', $response->get_error_message() );
		}

		$data   = $this->unwrap_api_data( $response['data'] );
		$secret = isset( $data['secret'] ) ? sanitize_text_field( $data['secret'] ) : '';
		if ( '' !== $secret ) {
			$options                   = $this->get_options();
			$options['webhook_secret'] = $secret;
			update_option( VEDAIS_OPTION_NAME, $options );
			$this->options = $options;
		}

		$this->redirect_with_notice( 'success', __( 'Webhook registered in Doklad.ai.', 'victor-eliot-invoice-sync' ) );
	}

	/**
	 * Verify a settings action.
	 *
	 * @param string $action Nonce action.
	 */
	private function guard_admin_post( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'victor-eliot-invoice-sync' ) );
		}

		check_admin_referer( $action );
	}

	/**
	 * Redirect to settings with a protected notice.
	 *
	 * @param string $status Notice status.
	 * @param string $message Notice message.
	 */
	private function redirect_with_notice( $status, $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                => 'vedais',
					'vedais_status'       => sanitize_key( $status ),
					'vedais_message'      => sanitize_text_field( $message ),
					'vedais_notice_nonce' => wp_create_nonce( 'vedais_notice' ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Get the API client.
	 *
	 * @return VEDAIS_API_Client
	 */
	private function get_api() {
		if ( null === $this->api ) {
			$options   = $this->get_options();
			$this->api = new VEDAIS_API_Client( $options['api_base'], $options['api_token'], array( $this, 'log' ) );
		}

		return $this->api;
	}

	/**
	 * Resolve the effective automation rule for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private function get_order_rule( WC_Order $order ) {
		$options    = $this->get_options();
		$gateway_id = sanitize_key( $order->get_payment_method() );
		$rule       = isset( $options['payment_rules'][ $gateway_id ] ) ? $options['payment_rules'][ $gateway_id ] : array();
		$rule       = wp_parse_args(
			$rule,
			array(
				'document_type'     => 'default',
				'statuses'          => array(),
				'api_payment_method' => $this->guess_api_payment_method( $gateway_id ),
				'mark_paid'         => 'yes',
			)
		);

		if ( 'default' === $rule['document_type'] ) {
			$rule['document_type'] = $options['default_document'];
		}
		if ( empty( $rule['statuses'] ) ) {
			$rule['statuses'] = $options['trigger_statuses'];
		}

		return $rule;
	}

	/**
	 * React to WooCommerce order state changes.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $old_status Old state.
	 * @param string   $new_status New state.
	 * @param WC_Order $order Order.
	 */
	public function maybe_sync_order_on_status( $order_id, $old_status, $new_status, $order ) {
		unset( $old_status );

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$options           = $this->get_options();
		$rule              = $this->get_order_rule( $order );
		$existing_proforma = $this->find_document( $order, 'proforma' );

		if ( 'yes' === $options['enabled'] && 'none' !== $rule['document_type'] && in_array( $new_status, (array) $rule['statuses'], true ) ) {
			if ( ! ( 'invoice' === $rule['document_type'] && $existing_proforma ) ) {
				$this->queue_document( $order->get_id(), $rule['document_type'], false );
			}
		}

		if ( $order->is_paid() && ( ( 'yes' === $options['auto_record_paid'] && 'yes' === $rule['mark_paid'] ) || ( $existing_proforma && 'yes' === $options['invoice_after_proforma_paid'] ) ) ) {
			$invoice = $this->find_document( $order, 'invoice' );
			if ( $invoice && empty( $invoice['payment_recorded'] ) && 'yes' === $options['auto_record_paid'] && 'yes' === $rule['mark_paid'] ) {
				$this->queue_mark_paid( $order->get_id(), $invoice['id'], 0 );
			}

			$proforma = $this->find_document( $order, 'proforma' );
			if ( $proforma && empty( $proforma['payment_recorded'] ) ) {
				$this->queue_mark_paid( $order->get_id(), $proforma['id'], 0 );
			}
		}
	}

	/**
	 * Queue credit note generation for a WooCommerce refund.
	 *
	 * @param int $order_id Order ID.
	 * @param int $refund_id Refund ID.
	 */
	public function maybe_create_credit_note_for_refund( $order_id, $refund_id ) {
		if ( 'yes' !== $this->get_options()['auto_credit_notes'] ) {
			return;
		}

		$this->queue_credit_note( absint( $order_id ), absint( $refund_id ), 0 );
	}

	/**
	 * Queue a document job.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $document_type Document type.
	 * @param bool   $manual Manual request.
	 */
	private function queue_document( $order_id, $document_type, $manual ) {
		$args = array( absint( $order_id ), sanitize_key( $document_type ), 0, (bool) $manual );
		$this->enqueue_action( 'vedais_process_document', $args, 0, true );
	}

	/**
	 * Queue a credit note job.
	 *
	 * @param int $order_id Order ID.
	 * @param int $refund_id Refund ID, or zero for a full manual credit note.
	 * @param int $attempt Attempt number.
	 */
	private function queue_credit_note( $order_id, $refund_id, $attempt ) {
		$this->enqueue_action( 'vedais_process_credit_note', array( absint( $order_id ), absint( $refund_id ), absint( $attempt ) ), 0, true );
	}

	/**
	 * Queue paid state synchronization.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $document_id Document ID.
	 * @param int    $attempt Attempt number.
	 */
	private function queue_mark_paid( $order_id, $document_id, $attempt ) {
		$this->enqueue_action( 'vedais_mark_document_paid', array( absint( $order_id ), (string) $document_id, absint( $attempt ) ), 0, true );
	}

	/**
	 * Queue cancellation of a linked document.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $document_id Document ID.
	 * @param int    $attempt Attempt number.
	 */
	private function queue_cancel_document( $order_id, $document_id, $attempt ) {
		$this->enqueue_action( 'vedais_cancel_document', array( absint( $order_id ), (string) $document_id, absint( $attempt ) ), 0, true );
	}

	/**
	 * Enqueue with Action Scheduler, falling back to WP-Cron.
	 *
	 * @param string $hook Hook name.
	 * @param array  $args Hook arguments.
	 * @param int    $delay Delay in seconds.
	 * @param bool   $unique Avoid duplicate pending jobs.
	 */
	private function enqueue_action( $hook, $args, $delay = 0, $unique = false ) {
		$timestamp = time() + max( 0, absint( $delay ) );

		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( $unique && function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, 'vedais' ) ) {
				return;
			}
			as_schedule_single_action( $timestamp, $hook, $args, 'vedais', $unique );
			return;
		}

		if ( $unique && wp_next_scheduled( $hook, $args ) ) {
			return;
		}
		wp_schedule_single_event( $timestamp, $hook, $args );
	}

	/**
	 * Create an invoice, proforma, or simplified document.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $document_type Document type.
	 * @param int    $attempt Attempt number.
	 * @param bool   $manual Manual request.
	 */
	public function process_document( $order_id, $document_type, $attempt = 0, $manual = false ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$allowed_types = array( 'invoice', 'proforma', 'simplified' );
		if ( ! in_array( $document_type, $allowed_types, true ) ) {
			return;
		}

		if ( $this->find_document( $order, $document_type ) ) {
			return;
		}

		$options = $this->get_options();
		if ( ! $manual && 'yes' !== $options['enabled'] ) {
			return;
		}

		if ( (float) $order->get_total() <= 0 && 'yes' !== $options['send_when_zero_total'] ) {
			if ( $manual ) {
				$this->record_order_error( $order, __( 'Zero-total orders are disabled in Doklad.ai settings.', 'victor-eliot-invoice-sync' ), false );
			} else {
				$order->add_order_note( __( 'Doklad.ai: skipped automatic sync for zero-total order (disabled in settings).', 'victor-eliot-invoice-sync' ) );
				$order->save();
			}
			return;
		}

		$lock_key = 'vedais_lock_' . md5( $order->get_id() . '|' . $document_type );
		if ( get_transient( $lock_key ) ) {
			return;
		}
		set_transient( $lock_key, 1, 5 * MINUTE_IN_SECONDS );

		$operation_slot = 'doc:' . $document_type;
		if ( 'yes' === $options['dry_run'] ) {
			$payload = $this->build_document_payload( $order, $document_type );
			$hash    = hash( 'sha256', wp_json_encode( $payload ) );
			$order->update_meta_data( VEDAIS_META_LAST_PAYLOAD_HASH, $hash );
			$order->add_order_note(
				sprintf(
					/* translators: 1: document type, 2: payload hash. */
					__( 'Doklad.ai dry run for %1$s completed. Payload hash: %2$s', 'victor-eliot-invoice-sync' ),
					$this->document_type_label( $document_type ),
					$hash
				)
			);
			$order->save();
			delete_transient( $lock_key );
			return;
		}

		$key_suffix = 'order-' . $order->get_id() . '-' . $document_type;
		$pending    = VEDAIS_Sync_Mapper::get_or_create_pending_operation(
			$order,
			$operation_slot,
			$key_suffix,
			function () use ( $order, $document_type ) {
				return $this->build_document_payload( $order, $document_type );
			}
		);
		$idempotency_key = $pending['idempotency_key'];
		$payload         = $pending['payload'];
		$hash            = hash( 'sha256', wp_json_encode( $payload ) );
		$order->update_meta_data( VEDAIS_META_LAST_PAYLOAD_HASH, $hash );
		$order->save();

		$response = $this->get_api()->request(
			'POST',
			'/invoices',
			$payload,
			$idempotency_key
		);

		if ( is_wp_error( $response ) ) {
			if ( VEDAIS_Sync_Mapper::should_clear_pending_payload_on_error( $response ) ) {
				VEDAIS_Sync_Mapper::clear_pending_payload( $order, $operation_slot, $key_suffix );
			}
			delete_transient( $lock_key );
			$this->handle_job_error( $response, 'vedais_process_document', array( $order->get_id(), $document_type, $attempt + 1, $manual ), $order, $attempt );
			return;
		}

		$data = $this->unwrap_api_data( $response['data'] );
		if ( empty( $data['id'] ) ) {
			delete_transient( $lock_key );
			$error = new WP_Error( 'vedais_missing_document_id', __( 'Doklad.ai response did not contain a document ID.', 'victor-eliot-invoice-sync' ) );
			$this->handle_job_error( $error, 'vedais_process_document', array( $order->get_id(), $document_type, $attempt + 1, $manual ), $order, $attempt );
			return;
		}

		$record = $this->record_document( $order, $document_type, $data, 'order-' . $order->get_id() );
		VEDAIS_Sync_Mapper::clear_pending_payload( $order, $operation_slot, $key_suffix );
		delete_transient( $lock_key );

		$order->delete_meta_data( VEDAIS_META_LAST_ERROR );
		$order->add_order_note(
			sprintf(
				/* translators: 1: document type, 2: document number. */
				__( 'Doklad.ai %1$s created: %2$s', 'victor-eliot-invoice-sync' ),
				$this->document_type_label( $document_type ),
				$record['number'] ? $record['number'] : $record['id']
			)
		);
		$order->save();

		$this->maybe_email_document( $order, $record );

		$rule = $this->get_order_rule( $order );
		if ( $order->is_paid() && 'yes' === $options['auto_record_paid'] && 'yes' === $rule['mark_paid'] ) {
			$this->queue_mark_paid( $order->get_id(), $record['id'], 0 );
		}

		do_action( 'vedais_document_created', $record, $order, $data );
	}

	/**
	 * Ask Doklad.ai to email an enabled document type to the customer.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $record Stored document record.
	 */
	private function maybe_email_document( WC_Order $order, $record ) {
		$options = $this->get_options();
		$type    = isset( $record['type'] ) ? sanitize_key( $record['type'] ) : '';
		$email   = sanitize_email( $order->get_billing_email() );

		if ( 'yes' !== $options['send_via_doklad'] || ! $email || ! in_array( $type, $options['send_document_types'], true ) ) {
			return;
		}

		$replacements = array(
			'{order_number}'    => (string) $order->get_order_number(),
			'{document_type}'   => $this->document_type_label( $type ),
			'{document_number}' => ! empty( $record['number'] ) ? (string) $record['number'] : (string) $record['id'],
		);
		$payload = array( 'to' => $email );

		if ( '' !== $options['document_email_subject'] ) {
			$payload['subject'] = strtr( $options['document_email_subject'], $replacements );
		}
		if ( '' !== $options['document_email_message'] ) {
			$payload['customMessage'] = strtr( $options['document_email_message'], $replacements );
		}

		$email_result = $this->get_api()->request(
			'POST',
			'/invoices/' . rawurlencode( $record['id'] ) . '/email',
			$payload,
			VEDAIS_Sync_Mapper::build_idempotency_key( 'email-' . $record['id'] )
		);
		if ( is_wp_error( $email_result ) ) {
			$this->log( 'Document created, but Doklad.ai email failed for order ' . $order->get_id() . ': ' . $email_result->get_error_message(), 'warning' );
			$order->add_order_note( __( 'Doklad.ai document was created, but its customer email could not be sent.', 'victor-eliot-invoice-sync' ) );
			$order->save();
		}
	}

	/**
	 * Build a Doklad.ai document payload using its current application schema.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $document_type Document type.
	 * @return array
	 */
	private function build_document_payload( WC_Order $order, $document_type ) {
		$options           = $this->get_options();
		$rule              = $this->get_order_rule( $order );
		$issued            = current_time( 'Y-m-d' );
		$due               = gmdate( 'Y-m-d', strtotime( $issued . ' +' . absint( $options['due_days'] ) . ' days' ) );
		$is_reverse_charge = $this->is_reverse_charge_order( $order );
		$precision         = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		$items             = array();
		$raw_nets          = array();
		$raw_taxes         = array();
		$source_net        = 0.0;
		$source_tax        = 0.0;

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$line = $this->build_order_item_line( $order, $item, $is_reverse_charge );
			if ( $line ) {
				$net          = (float) $item->get_total();
				$tax          = (float) $item->get_total_tax();
				$items[]      = $line;
				$raw_nets[]   = $net;
				$raw_taxes[]  = $tax;
				$source_net  += $net;
				$source_tax  += $tax;
			}
		}

		if ( 'yes' === $options['include_shipping'] ) {
			foreach ( $order->get_items( 'shipping' ) as $item ) {
				$line = $this->build_simple_line( $order, $item, __( 'Shipping', 'victor-eliot-invoice-sync' ), $is_reverse_charge );
				if ( $line ) {
					$net          = (float) $item->get_total();
					$tax          = (float) $item->get_total_tax();
					$items[]      = $line;
					$raw_nets[]   = $net;
					$raw_taxes[]  = $tax;
					$source_net  += $net;
					$source_tax  += $tax;
				}
			}
		}

		if ( 'yes' === $options['include_fees'] ) {
			foreach ( $order->get_items( 'fee' ) as $item ) {
				$line = $this->build_simple_line( $order, $item, __( 'Fee', 'victor-eliot-invoice-sync' ), $is_reverse_charge );
				if ( $line ) {
					$net          = (float) $item->get_total();
					$tax          = (float) $item->get_total_tax();
					$items[]      = $line;
					$raw_nets[]   = $net;
					$raw_taxes[]  = $tax;
					$source_net  += $net;
					$source_tax  += $tax;
				}
			}
		}

		$clean_items = VEDAIS_Sync_Mapper::reconcile_source_items( $items, $raw_nets, $raw_taxes, $is_reverse_charge, $precision, $source_net, $source_tax );
		$totals      = VEDAIS_Sync_Mapper::compute_totals_from_items( $clean_items, $is_reverse_charge, $precision, $source_net, $source_tax );
		$customer    = $this->build_customer_data( $order );
		$payload     = array_merge(
			array(
				'customerName'      => $customer['name'],
				'customerData'      => $customer,
				'type'              => $document_type,
				'issueDate'         => $issued,
				'dueDate'           => $due,
				'taxDate'           => $issued,
				'currency'          => strtoupper( $order->get_currency() ),
				'paymentMethod'     => $rule['api_payment_method'],
				'variableSymbol'    => $this->build_variable_symbol( $order ),
				'deliveryMethod'    => 'email',
				'deliveryAddress'   => $this->build_delivery_address( $order ),
				'orderNumber'       => (string) $order->get_order_number(),
				'ecommercePlatform' => 'woocommerce',
				'vatClassification' => $this->get_vat_classification( $order->get_billing_country() ),
				'isReverseCharge'   => $is_reverse_charge,
				'status'            => 'issued',
				'notes'             => sprintf(
					/* translators: %s: WooCommerce order number. */
					__( 'WooCommerce order %s', 'victor-eliot-invoice-sync' ),
					$order->get_order_number()
				),
				'items'             => $clean_items,
			),
			$totals
		);

		$proforma = $this->find_document( $order, 'proforma' );
		if ( 'invoice' === $document_type && $proforma ) {
			$payload['notes'] .= sprintf(
				/* translators: %s: proforma number or ID. */
				__( ' (settlement for proforma %s)', 'victor-eliot-invoice-sync' ),
				$proforma['number'] ? $proforma['number'] : $proforma['id']
			);
		}

		/**
		 * Filter a document payload before it is sent.
		 *
		 * @param array    $payload Document payload.
		 * @param WC_Order $order Order.
		 * @param string   $document_type Document type.
		 */
		return apply_filters( 'vedais_document_payload', $payload, $order, $document_type );
	}

	/**
	 * Build one product line.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item Item.
	 * @return array
	 */
	private function build_order_item_line( WC_Order $order, WC_Order_Item $item, $is_reverse_charge = false ) {
		unset( $order );
		$options     = $this->get_options();
		$precision   = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		$quantity    = max( 0.0001, (float) $item->get_quantity() );
		$total       = (float) $item->get_total();
		$tax         = (float) $item->get_total_tax();
		$description = wp_strip_all_tags( $item->get_name() );

		if ( 'yes' === $options['include_variations'] && is_callable( array( $item, 'get_formatted_meta_data' ) ) ) {
			$parts = array();
			foreach ( $item->get_formatted_meta_data( '' ) as $meta ) {
				$parts[] = wp_strip_all_tags( $meta->display_key . ': ' . $meta->display_value );
			}
			if ( $parts ) {
				$description .= ' - ' . implode( ', ', $parts );
			}
		}

		return array(
			'description'     => $description,
			'quantity'        => VEDAIS_Sync_Mapper::format_quantity_string( $quantity ),
			'unit'            => 'ks',
			'unitPrice'       => VEDAIS_Sync_Mapper::format_unit_price_string( $total / $quantity, $precision ),
			'total'           => VEDAIS_Sync_Mapper::format_money_string( $total, $precision ),
			'vatRate'         => VEDAIS_Sync_Mapper::snap_vat_rate_string( $total, $tax, $is_reverse_charge ),
			'sourceVatAmount' => $is_reverse_charge ? VEDAIS_Sync_Mapper::format_money_string( 0, $precision ) : VEDAIS_Sync_Mapper::format_money_string( $tax, $precision ),
		);
	}

	/**
	 * Build a shipping or fee line.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item Item.
	 * @param string        $fallback_name Fallback description.
	 * @param bool          $is_reverse_charge Whether reverse charge applies.
	 * @return array
	 */
	private function build_simple_line( WC_Order $order, WC_Order_Item $item, $fallback_name, $is_reverse_charge = false ) {
		unset( $order );
		$precision = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		$total     = (float) $item->get_total();
		$tax       = (float) $item->get_total_tax();
		if ( 0.0 === $total && 0.0 === $tax ) {
			return array();
		}

		$name = wp_strip_all_tags( $item->get_name() );
		return array(
			'description'     => $name ? $name : $fallback_name,
			'quantity'        => '1',
			'unit'            => 'ks',
			'unitPrice'       => VEDAIS_Sync_Mapper::format_unit_price_string( $total, $precision ),
			'total'           => VEDAIS_Sync_Mapper::format_money_string( $total, $precision ),
			'vatRate'         => VEDAIS_Sync_Mapper::snap_vat_rate_string( $total, $tax, $is_reverse_charge ),
			'sourceVatAmount' => $is_reverse_charge ? VEDAIS_Sync_Mapper::format_money_string( 0, $precision ) : VEDAIS_Sync_Mapper::format_money_string( $tax, $precision ),
		);
	}

	/**
	 * Build inline customer data accepted by Doklad.ai.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private function build_customer_data( WC_Order $order ) {
		$company = trim( (string) $order->get_billing_company() );
		$name    = $company ? $company : trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( '' === $name ) {
			$name = $order->get_billing_email() ? $order->get_billing_email() : __( 'WooCommerce customer', 'victor-eliot-invoice-sync' );
		}

		return array(
			'name'       => sanitize_text_field( $name ),
			'ico'        => $this->get_first_order_meta( $order, array( '_billing_ico', '_billing_ic', 'billing_ico', 'billing_ic', '_billing_company_id' ) ),
			'dic'        => strtoupper( $this->get_first_order_meta( $order, array( '_billing_dic', 'billing_dic', '_billing_vat_id', 'billing_vat_id', '_billing_vat_number' ) ) ),
			'email'      => sanitize_email( $order->get_billing_email() ),
			'phone'      => sanitize_text_field( $order->get_billing_phone() ),
			'address'    => sanitize_text_field( trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ) ),
			'city'       => sanitize_text_field( $order->get_billing_city() ),
			'postalCode' => sanitize_text_field( $order->get_billing_postcode() ),
			'country'    => sanitize_text_field( $order->get_billing_country() ? $order->get_billing_country() : 'CZ' ),
		);
	}

	/**
	 * Build delivery address text.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private function build_delivery_address( WC_Order $order ) {
		$parts = array_filter(
			array(
				trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() ),
				$order->get_shipping_company(),
				trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() ),
				trim( $order->get_shipping_postcode() . ' ' . $order->get_shipping_city() ),
				$order->get_shipping_country(),
			)
		);

		return sanitize_text_field( implode( ', ', $parts ) );
	}

	/**
	 * Read first non-empty order meta field.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $keys Meta keys.
	 * @return string
	 */
	private function get_first_order_meta( WC_Order $order, $keys ) {
		foreach ( $keys as $key ) {
			$value = $order->get_meta( $key );
			if ( '' !== trim( (string) $value ) ) {
				return sanitize_text_field( $value );
			}
		}

		return '';
	}

	/**
	 * Build a Czech variable symbol, limited to ten digits.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private function build_variable_symbol( WC_Order $order ) {
		$options = $this->get_options();
		$value   = 'order_id' === $options['variable_symbol'] ? (string) $order->get_id() : (string) $order->get_order_number();
		$digits  = preg_replace( '/\D+/', '', $value );

		return substr( $digits ? $digits : (string) $order->get_id(), 0, 10 );
	}

	/**
	 * Classify destination for VAT handling without deciding tax liability.
	 *
	 * @param string $country Country code.
	 * @return string
	 */
	private function get_vat_classification( $country ) {
		$country = strtoupper( (string) $country );
		if ( '' === $country || 'CZ' === $country ) {
			return 'domestic';
		}

		$eu = array( 'AT', 'BE', 'BG', 'HR', 'CY', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );
		return in_array( $country, $eu, true ) ? 'eu' : 'third_country';
	}

	/**
	 * Detect a WooCommerce EU B2B order that was taxed as reverse charge.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function is_reverse_charge_order( WC_Order $order ) {
		if ( 'yes' !== $this->get_options()['auto_reverse_charge'] || 'eu' !== $this->get_vat_classification( $order->get_billing_country() ) ) {
			return false;
		}

		$vat_id = $this->get_first_order_meta( $order, array( '_billing_dic', 'billing_dic', '_billing_vat_id', 'billing_vat_id', '_billing_vat_number' ) );
		return '' !== $vat_id && abs( (float) $order->get_total_tax() ) < 0.001;
	}

	/**
	 * Calculate VAT percentage from net and tax amounts.
	 *
	 * @param float $total Net amount.
	 * @param float $tax Tax amount.
	 * @return float
	 */
	private function calculate_vat_rate( $total, $tax ) {
		return 0.0 === (float) $total ? 0 : round( ( (float) $tax / (float) $total ) * 100, 2 );
	}

	/**
	 * Round money using WooCommerce precision.
	 *
	 * @param float $amount Amount.
	 * @return float
	 */
	private function round_money( $amount ) {
		$precision = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		return round( (float) $amount, $precision );
	}

	/**
	 * Unwrap APIs that return an object under data.
	 *
	 * @param array $data API data.
	 * @return array
	 */
	private function unwrap_api_data( $data ) {
		if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			return $data['data'];
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Persist a document record and reverse lookup.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type Document type.
	 * @param array    $data API response data.
	 * @param string   $source_ref Local source reference.
	 * @return array
	 */
	private function record_document( WC_Order $order, $type, $data, $source_ref ) {
		$document_id = sanitize_text_field( (string) $data['id'] );
		$record      = array(
			'id'               => $document_id,
			'type'             => sanitize_key( isset( $data['type'] ) ? $data['type'] : $type ),
			'number'           => sanitize_text_field( isset( $data['invoiceNumber'] ) ? $data['invoiceNumber'] : ( isset( $data['number'] ) ? $data['number'] : '' ) ),
			'status'           => sanitize_key( isset( $data['status'] ) ? $data['status'] : 'issued' ),
			'total'            => isset( $data['total'] ) && is_scalar( $data['total'] ) ? sanitize_text_field( (string) $data['total'] ) : '',
			'pdf_url'          => esc_url_raw( isset( $data['pdfUrl'] ) ? $data['pdfUrl'] : ( isset( $data['pdf_url'] ) ? $data['pdf_url'] : '' ) ),
			'public_url'       => esc_url_raw( isset( $data['publicUrl'] ) ? $data['publicUrl'] : ( isset( $data['public_url'] ) ? $data['public_url'] : '' ) ),
			'source_ref'       => sanitize_text_field( $source_ref ),
			'created_at'       => current_time( 'mysql', true ),
			'payment_recorded' => false,
		);

		$documents   = $this->get_documents( $order );
		$documents[] = $record;
		$order->update_meta_data( VEDAIS_META_DOCUMENTS, $documents );
		$order->save();
		update_option( VEDAIS_DOCUMENT_ORDER_OPTION_PREFIX . md5( $document_id ), $order->get_id(), false );

		return $record;
	}

	/**
	 * Get normalized document records.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private function get_documents( WC_Order $order ) {
		$documents = $order->get_meta( VEDAIS_META_DOCUMENTS );
		return is_array( $documents ) ? array_values( array_filter( $documents, 'is_array' ) ) : array();
	}

	/**
	 * Find the newest document of a type or by ID.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type Document type.
	 * @param string   $document_id Optional ID.
	 * @return array|null
	 */
	private function find_document( WC_Order $order, $type = '', $document_id = '' ) {
		$documents = array_reverse( $this->get_documents( $order ) );
		foreach ( $documents as $document ) {
			if ( $document_id && (string) $document['id'] !== (string) $document_id ) {
				continue;
			}
			if ( $type && (string) $document['type'] !== (string) $type ) {
				continue;
			}
			return $document;
		}

		return null;
	}

	/**
	 * Update one document record.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $document_id Document ID.
	 * @param array    $changes Changes.
	 */
	private function update_document_record( WC_Order $order, $document_id, $changes ) {
		$documents = $this->get_documents( $order );
		foreach ( $documents as &$document ) {
			if ( (string) $document['id'] === (string) $document_id ) {
				$document = array_merge( $document, $changes );
				break;
			}
		}
		unset( $document );

		$order->update_meta_data( VEDAIS_META_DOCUMENTS, $documents );
		$order->save();
	}

	/**
	 * Create a full or partial credit note.
	 *
	 * @param int $order_id Order ID.
	 * @param int $refund_id Refund ID, zero for full manual credit.
	 * @param int $attempt Attempt number.
	 */
	public function process_credit_note( $order_id, $refund_id = 0, $attempt = 0 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$invoice = $this->find_document( $order, 'invoice' );
		if ( ! $invoice ) {
			$this->record_order_error( $order, __( 'A Doklad.ai invoice is required before a credit note can be created.', 'victor-eliot-invoice-sync' ), true );
			return;
		}

		$source_ref = $refund_id ? 'refund-' . absint( $refund_id ) : 'manual-credit-order-' . $order->get_id() . '-inv-' . sanitize_key( (string) $invoice['id'] );
		foreach ( $this->get_documents( $order ) as $document ) {
			if ( isset( $document['source_ref'] ) && $source_ref === $document['source_ref'] ) {
				return;
			}
		}

		if ( 'yes' === $this->get_options()['dry_run'] ) {
			if ( $refund_id ) {
				$refund = wc_get_order( $refund_id );
				if ( ! $refund instanceof WC_Order_Refund ) {
					return;
				}
				$dry_payload = $this->build_credit_note_payload( $order, $refund );
				if ( is_wp_error( $dry_payload ) ) {
					$this->record_order_error( $order, $dry_payload->get_error_message(), true );
					return;
				}
			}
			$order->add_order_note( __( 'Doklad.ai credit note dry run completed.', 'victor-eliot-invoice-sync' ) );
			$order->save();
			return;
		}

		$operation_slot = 'credit:' . $source_ref;
		$pending        = VEDAIS_Sync_Mapper::get_or_create_pending_operation(
			$order,
			$operation_slot,
			$source_ref,
			function () use ( $order, $refund_id ) {
				if ( ! $refund_id ) {
					return null;
				}
				$refund = wc_get_order( $refund_id );
				if ( ! $refund instanceof WC_Order_Refund ) {
					return new WP_Error( 'vedais_missing_refund', __( 'WooCommerce refund no longer exists.', 'victor-eliot-invoice-sync' ), array( 'retryable' => false ) );
				}
				return $this->build_credit_note_payload( $order, $refund );
			}
		);
		if ( is_wp_error( $pending ) ) {
			$this->record_order_error( $order, $pending->get_error_message(), true );
			return;
		}

		$idempotency_key = $pending['idempotency_key'];
		$payload         = $pending['payload'];

		$response = $this->get_api()->request(
			'POST',
			'/invoices/' . rawurlencode( $invoice['id'] ) . '/credit-note',
			$payload,
			$idempotency_key
		);

		if ( is_wp_error( $response ) ) {
			if ( VEDAIS_Sync_Mapper::should_clear_pending_payload_on_error( $response ) ) {
				VEDAIS_Sync_Mapper::clear_pending_payload( $order, $operation_slot, $source_ref );
			}
			$this->handle_job_error( $response, 'vedais_process_credit_note', array( $order->get_id(), $refund_id, $attempt + 1 ), $order, $attempt );
			return;
		}

		$data = $this->unwrap_api_data( $response['data'] );
		if ( empty( $data['id'] ) ) {
			$this->record_order_error( $order, __( 'Doklad.ai credit note response did not contain an ID.', 'victor-eliot-invoice-sync' ), true );
			return;
		}

		$record = $this->record_document( $order, 'credit_note', $data, $source_ref );
		VEDAIS_Sync_Mapper::clear_pending_payload( $order, $operation_slot, $source_ref );
		$order->add_order_note(
			sprintf(
				/* translators: %s: credit note number. */
				__( 'Doklad.ai credit note created: %s', 'victor-eliot-invoice-sync' ),
				$record['number'] ? $record['number'] : $record['id']
			)
		);
		$order->save();
		$this->maybe_email_document( $order, $record );
	}

	/**
	 * Build selectedItems payload for a partial refund.
	 *
	 * @param WC_Order        $order Original order.
	 * @param WC_Order_Refund $refund Refund.
	 * @return array|null
	 */
	private function build_credit_note_payload( WC_Order $order, WC_Order_Refund $refund ) {
		$precision = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		return VEDAIS_Sync_Mapper::build_credit_note_payload( $order, $refund, $this->get_options(), $precision );
	}

	/**
	 * Record a WooCommerce payment in Doklad.ai.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $document_id Document ID.
	 * @param int    $attempt Attempt number.
	 */
	public function process_mark_document_paid( $order_id, $document_id, $attempt = 0 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$document = $this->find_document( $order, '', $document_id );
		if ( ! $document || ! empty( $document['payment_recorded'] ) ) {
			return;
		}

		$paid_date      = $order->get_date_paid();
		$rule           = $this->get_order_rule( $order );
		$operation_slot = 'paid:' . $document_id;
		$paid_suffix    = 'order-' . $order->get_id() . '-payment-' . $document_id;
		$pending        = VEDAIS_Sync_Mapper::get_or_create_pending_operation(
			$order,
			$operation_slot,
			$paid_suffix,
			function () use ( $order, $document, $paid_date, $rule ) {
				$doc_total     = ! empty( $document['total'] ) ? (float) $document['total'] : 0.0;
				$ord_total     = (float) $order->get_total();
				$amount_to_pay = $doc_total > 0.0 ? ( $ord_total > 0.0 ? min( $doc_total, $ord_total ) : $doc_total ) : $ord_total;
				return array(
					'amount'        => number_format( (float) $amount_to_pay, 2, '.', '' ),
					'paidAt'        => $paid_date ? $paid_date->date( 'Y-m-d' ) : current_time( 'Y-m-d' ),
					'paymentMethod' => $rule['api_payment_method'],
					'note'          => sprintf(
						/* translators: %s: WooCommerce order number. */
						__( 'Paid WooCommerce order %s', 'victor-eliot-invoice-sync' ),
						$order->get_order_number()
					),
				);
			}
		);
		if ( is_wp_error( $pending ) ) {
			$this->record_order_error( $order, $pending->get_error_message(), true );
			return;
		}

		$idempotency_key = $pending['idempotency_key'];
		$payment_payload = $pending['payload'];
		$response        = $this->get_api()->request(
			'POST',
			'/invoices/' . rawurlencode( $document_id ) . '/payments',
			$payment_payload,
			$idempotency_key
		);

		if ( is_wp_error( $response ) ) {
			if ( VEDAIS_Sync_Mapper::should_clear_pending_payload_on_error( $response ) ) {
				VEDAIS_Sync_Mapper::clear_pending_payload( $order, $operation_slot, $paid_suffix );
			}
			$this->handle_job_error( $response, 'vedais_mark_document_paid', array( $order->get_id(), $document_id, $attempt + 1 ), $order, $attempt );
			return;
		}

		$this->update_document_record( $order, $document_id, array( 'payment_recorded' => true, 'status' => 'paid' ) );
		VEDAIS_Sync_Mapper::clear_pending_payload( $order, $operation_slot, $paid_suffix );
		if ( isset( $document['type'] ) && 'proforma' === $document['type'] ) {
			$payment_data = $this->unwrap_api_data( $response['data'] );
			$this->maybe_link_paid_proforma_invoice( $order, $document_id, is_array( $payment_data ) ? $payment_data : array() );
		}
		$order->add_order_note( __( 'Payment recorded in Doklad.ai.', 'victor-eliot-invoice-sync' ) );
		$order->save();
	}

	/**
	 * Link the server-generated child tax invoice onto the WooCommerce order when a proforma is paid.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $proforma_id Proforma document ID.
	 * @param array    $hint_payload Optional payment response or webhook payload.
	 */
	private function maybe_link_paid_proforma_invoice( WC_Order $order, $proforma_id, array $hint_payload = array() ) {
		if ( 'yes' !== $this->get_options()['invoice_after_proforma_paid'] || $this->find_document( $order, 'invoice' ) ) {
			return;
		}
		$child_invoice = VEDAIS_Sync_Mapper::extract_or_fetch_proforma_child_invoice( $this->get_api(), $proforma_id, $hint_payload );
		if ( $child_invoice && ! empty( $child_invoice['id'] ) ) {
			$child_record = $this->record_document( $order, 'invoice', $child_invoice, 'proforma-' . $proforma_id );
			$this->update_document_record( $order, $child_record['id'], array( 'payment_recorded' => true, 'status' => 'paid' ) );
			$order->add_order_note(
				sprintf(
					/* translators: %s: linked tax invoice number or ID. */
					__( 'Linked Doklad.ai tax invoice generated from paid proforma: %s', 'victor-eliot-invoice-sync' ),
					$child_record['number'] ? $child_record['number'] : $child_record['id']
				)
			);
		}
	}

	/**
	 * Cancel a linked document while preserving its audit trail.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $document_id Document ID.
	 * @param int    $attempt Attempt number.
	 */
	public function process_cancel_document( $order_id, $document_id, $attempt = 0 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$document = $this->find_document( $order, '', $document_id );
		if ( ! $document || 'cancelled' === $document['status'] ) {
			return;
		}

		$response = $this->get_api()->request(
			'PATCH',
			'/invoices/' . rawurlencode( $document_id ),
			array( 'status' => 'cancelled' ),
			VEDAIS_Sync_Mapper::build_idempotency_key( 'cancel-' . $document_id )
		);

		if ( is_wp_error( $response ) ) {
			$this->handle_job_error( $response, 'vedais_cancel_document', array( $order->get_id(), $document_id, $attempt + 1 ), $order, $attempt );
			return;
		}

		$this->update_document_record( $order, $document_id, array( 'status' => 'cancelled' ) );
		$order->add_order_note( __( 'Doklad.ai document cancelled.', 'victor-eliot-invoice-sync' ) );
		$order->save();
	}

	/**
	 * Retry transient failures with exponential backoff, then notify.
	 *
	 * @param WP_Error $error Error.
	 * @param string   $hook Retry hook.
	 * @param array    $next_args Next arguments.
	 * @param WC_Order $order Order.
	 * @param int      $attempt Current zero-based attempt.
	 */
	private function handle_job_error( WP_Error $error, $hook, $next_args, WC_Order $order, $attempt ) {
		$options   = $this->get_options();
		$data      = $error->get_error_data();
		$retryable = is_array( $data ) && ! empty( $data['retryable'] );
		$max       = max( 1, absint( $options['retry_attempts'] ) );

		if ( $retryable && $attempt + 1 < $max ) {
			$retry_after = is_array( $data ) && ! empty( $data['retry_after'] ) ? absint( $data['retry_after'] ) : 0;
			$delay       = max( $retry_after, absint( $options['retry_delay'] ) * MINUTE_IN_SECONDS * ( 2 ** $attempt ) );
			$this->enqueue_action( $hook, $next_args, $delay, true );
			$order->add_order_note(
				sprintf(
					/* translators: 1: error message, 2: retry number. */
					__( 'Doklad.ai sync will retry after an error: %1$s (retry %2$d)', 'victor-eliot-invoice-sync' ),
					$error->get_error_message(),
					$attempt + 1
				)
			);
			$order->save();
			return;
		}

		$this->record_order_error( $order, $error->get_error_message(), true );
	}

	/**
	 * Record an error and optionally send a final failure email.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $message Error message.
	 * @param bool     $notify Send email.
	 */
	private function record_order_error( WC_Order $order, $message, $notify ) {
		$message = sanitize_text_field( $message );
		$order->update_meta_data( VEDAIS_META_LAST_ERROR, $message );
		$order->add_order_note(
			sprintf(
				/* translators: %s: error message. */
				__( 'Doklad.ai sync failed: %s', 'victor-eliot-invoice-sync' ),
				$message
			)
		);
		$order->save();
		$this->log( 'Sync failed for order ' . $order->get_id() . ': ' . $message, 'error' );

		$email = $this->get_options()['error_email'];
		if ( $notify && $email ) {
			wp_mail(
				$email,
				sprintf(
					/* translators: %s: order number. */
					__( 'Doklad.ai sync failed for order %s', 'victor-eliot-invoice-sync' ),
					$order->get_order_number()
				),
				sprintf(
					/* translators: 1: order number, 2: error message. */
					__( 'Order %1$s could not be synchronized with Doklad.ai. Error: %2$s', 'victor-eliot-invoice-sync' ),
					$order->get_order_number(),
					$message
				)
			);
		}
	}

	/**
	 * Add order action menu entries.
	 *
	 * @param array $actions Existing actions.
	 * @return array
	 */
	public function register_order_actions( $actions ) {
		$actions['vedais_create_invoice']     = __( 'Doklad.ai: create invoice', 'victor-eliot-invoice-sync' );
		$actions['vedais_create_proforma']    = __( 'Doklad.ai: create proforma', 'victor-eliot-invoice-sync' );
		$actions['vedais_mark_paid']          = __( 'Doklad.ai: record payment', 'victor-eliot-invoice-sync' );
		$actions['vedais_create_credit_note'] = __( 'Doklad.ai: create full credit note', 'victor-eliot-invoice-sync' );
		$actions['vedais_cancel_document']    = __( 'Doklad.ai: cancel latest document', 'victor-eliot-invoice-sync' );
		return $actions;
	}

	/** @param WC_Order $order Order. */
	public function order_action_create_invoice( $order ) {
		$this->queue_document( $order->get_id(), 'invoice', true );
		$order->add_order_note( __( 'Doklad.ai invoice queued.', 'victor-eliot-invoice-sync' ) );
	}

	/** @param WC_Order $order Order. */
	public function order_action_create_proforma( $order ) {
		$this->queue_document( $order->get_id(), 'proforma', true );
		$order->add_order_note( __( 'Doklad.ai proforma queued.', 'victor-eliot-invoice-sync' ) );
	}

	/** @param WC_Order $order Order. */
	public function order_action_mark_paid( $order ) {
		$document = $this->find_document( $order, 'invoice' );
		if ( ! $document ) {
			$document = $this->find_document( $order, 'proforma' );
		}
		if ( $document ) {
			$this->queue_mark_paid( $order->get_id(), $document['id'], 0 );
			$order->add_order_note( __( 'Doklad.ai payment synchronization queued.', 'victor-eliot-invoice-sync' ) );
		} else {
			$order->add_order_note( __( 'No Doklad.ai invoice or proforma is linked to this order.', 'victor-eliot-invoice-sync' ) );
		}
	}

	/** @param WC_Order $order Order. */
	public function order_action_create_credit_note( $order ) {
		$this->queue_credit_note( $order->get_id(), 0, 0 );
		$order->add_order_note( __( 'Full Doklad.ai credit note queued.', 'victor-eliot-invoice-sync' ) );
	}

	/** @param WC_Order $order Order. */
	public function order_action_cancel_document( $order ) {
		$documents = array_reverse( $this->get_documents( $order ) );
		foreach ( $documents as $document ) {
			if ( 'cancelled' === $document['status'] ) {
				continue;
			}

			$this->queue_cancel_document( $order->get_id(), $document['id'], 0 );
			$order->add_order_note( __( 'Latest Doklad.ai document cancellation queued.', 'victor-eliot-invoice-sync' ) );
			return;
		}

		$order->add_order_note( __( 'No active Doklad.ai document is linked to this order.', 'victor-eliot-invoice-sync' ) );
	}

	/**
	 * Add bulk actions to legacy and HPOS order lists.
	 *
	 * @param array $actions Existing actions.
	 * @return array
	 */
	public function register_bulk_actions( $actions ) {
		$actions['vedais_create_invoices']  = __( 'Doklad.ai: create invoices', 'victor-eliot-invoice-sync' );
		$actions['vedais_create_proformas'] = __( 'Doklad.ai: create proformas', 'victor-eliot-invoice-sync' );
		$actions['vedais_retry_sync']       = __( 'Doklad.ai: retry failed sync', 'victor-eliot-invoice-sync' );
		return $actions;
	}

	/**
	 * Handle bulk order actions.
	 *
	 * @param string $redirect_url Redirect URL.
	 * @param string $action Action.
	 * @param array  $order_ids Order IDs.
	 * @return string
	 */
	public function handle_bulk_actions( $redirect_url, $action, $order_ids ) {
		$type = '';
		if ( 'vedais_create_invoices' === $action || 'vedais_retry_sync' === $action ) {
			$type = 'invoice';
		} elseif ( 'vedais_create_proformas' === $action ) {
			$type = 'proforma';
		}

		if ( ! $type ) {
			return $redirect_url;
		}

		$count = 0;
		foreach ( array_map( 'absint', (array) $order_ids ) as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			if ( 'vedais_retry_sync' === $action ) {
				$order->delete_meta_data( VEDAIS_META_LAST_ERROR );
				$order->save();
			}
			$this->queue_document( $order_id, $type, true );
			++$count;
		}

		return add_query_arg( 'vedais_queued', $count, $redirect_url );
	}

	/**
	 * Add Doklad.ai column to order lists.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function add_order_list_column( $columns ) {
		$new_columns = array();
		foreach ( $columns as $key => $label ) {
			if ( 'wc_actions' === $key ) {
				$new_columns['vedais_documents'] = __( 'Doklad.ai', 'victor-eliot-invoice-sync' );
			}
			$new_columns[ $key ] = $label;
		}
		if ( ! isset( $new_columns['vedais_documents'] ) ) {
			$new_columns['vedais_documents'] = __( 'Doklad.ai', 'victor-eliot-invoice-sync' );
		}
		return $new_columns;
	}

	/**
	 * Render legacy order column.
	 *
	 * @param string $column Column key.
	 * @param int    $post_id Order ID.
	 */
	public function render_legacy_order_list_column( $column, $post_id ) {
		if ( 'vedais_documents' === $column ) {
			$this->render_order_list_documents( wc_get_order( $post_id ) );
		}
	}

	/**
	 * Render HPOS order column.
	 *
	 * @param string   $column Column key.
	 * @param WC_Order $order Order.
	 */
	public function render_hpos_order_list_column( $column, $order ) {
		if ( 'vedais_documents' === $column ) {
			$this->render_order_list_documents( $order );
		}
	}

	/**
	 * Render compact linked documents.
	 *
	 * @param WC_Order|false $order Order.
	 */
	private function render_order_list_documents( $order ) {
		if ( ! $order instanceof WC_Order ) {
			echo '&mdash;';
			return;
		}

		$documents = $this->get_documents( $order );
		if ( ! $documents ) {
			$error = $order->get_meta( VEDAIS_META_LAST_ERROR );
			echo $error ? '<span style="color:#b32d2e" title="' . esc_attr( $error ) . '">' . esc_html__( 'Error', 'victor-eliot-invoice-sync' ) . '</span>' : '&mdash;';
			return;
		}

		$links = array();
		foreach ( $documents as $document ) {
			$label   = $document['number'] ? $document['number'] : '#' . $document['id'];
			$links[] = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer" title="%2$s">%3$s</a>',
				esc_url( $this->get_api()->get_web_url( '/invoices/' . rawurlencode( $document['id'] ) ) ),
				esc_attr( $this->document_type_label( $document['type'] ) ),
				esc_html( $label )
			);
		}

		echo wp_kses_post( implode( '<br>', $links ) );
	}

	/**
	 * Add order metabox on legacy and HPOS screens.
	 */
	public function register_order_meta_box() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}

		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box(
				'vedais-order-documents',
				__( 'Doklad.ai documents', 'victor-eliot-invoice-sync' ),
				array( $this, 'render_order_meta_box' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render order document metabox.
	 *
	 * @param WP_Post|WC_Order $post_or_order Order object or post.
	 */
	public function render_order_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$documents = $this->get_documents( $order );
		if ( ! $documents ) {
			echo '<p>' . esc_html__( 'No Doklad.ai documents are linked yet.', 'victor-eliot-invoice-sync' ) . '</p>';
		} else {
			echo '<ul style="margin:0">';
			foreach ( $documents as $document ) {
				$label = $document['number'] ? $document['number'] : '#' . $document['id'];
				printf(
					'<li><strong>%1$s:</strong> <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a> <small>(%4$s)</small></li>',
					esc_html( $this->document_type_label( $document['type'] ) ),
					esc_url( $this->get_api()->get_web_url( '/invoices/' . rawurlencode( $document['id'] ) ) ),
					esc_html( $label ),
					esc_html( vedais_document_status_label( isset( $document['status'] ) ? $document['status'] : '' ) )
				);
			}
			echo '</ul>';
		}

		$error = $order->get_meta( VEDAIS_META_LAST_ERROR );
		if ( $error ) {
			echo '<p style="color:#b32d2e"><strong>' . esc_html__( 'Last error:', 'victor-eliot-invoice-sync' ) . '</strong> ' . esc_html( $error ) . '</p>';
		}
	}

	/**
	 * Add secure document links to customer emails.
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $sent_to_admin Whether email goes to admin.
	 * @param bool     $plain_text Plain text email.
	 * @param WC_Email $email Email object.
	 */
	public function render_email_document_links( $order, $sent_to_admin, $plain_text, $email ) {
		unset( $email );
		if ( $sent_to_admin || ! $order instanceof WC_Order || 'yes' !== $this->get_options()['email_document_links'] ) {
			return;
		}

		$this->render_customer_document_links( $order, $plain_text, false );
	}

	/**
	 * Add document links in My Account.
	 *
	 * @param WC_Order $order Order.
	 */
	public function render_account_document_links( $order ) {
		if ( $order instanceof WC_Order && 'yes' === $this->get_options()['account_document_links'] ) {
			$this->render_customer_document_links( $order, false, true );
		}
	}

	/**
	 * Add document links on thank-you page.
	 *
	 * @param int $order_id Order ID.
	 */
	public function render_thankyou_document_links( $order_id ) {
		if ( 'yes' !== $this->get_options()['thankyou_document_links'] ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			$this->render_customer_document_links( $order, false, true );
		}
	}

	/**
	 * Render secure proxy links without exposing the API key.
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $plain_text Plain text output.
	 * @param bool     $deduplicate Avoid duplicate blocks in one request.
	 */
	private function render_customer_document_links( WC_Order $order, $plain_text, $deduplicate ) {
		if ( $deduplicate && isset( $this->rendered_customer_orders[ $order->get_id() ] ) ) {
			return;
		}

		$documents = $this->get_documents( $order );
		if ( ! $documents ) {
			return;
		}

		$this->rendered_customer_orders[ $order->get_id() ] = true;
		$options = $this->get_options();
		$heading = '' !== $options['customer_documents_heading'] ? $options['customer_documents_heading'] : __( 'Documents', 'victor-eliot-invoice-sync' );
		if ( $plain_text ) {
			echo "\n" . esc_html( $heading ) . ":\n";
			foreach ( $documents as $document ) {
				echo esc_html( $this->get_customer_document_link_text( $document ) . ': ' ) . esc_url( $this->get_document_download_url( $order, $document ) ) . "\n";
			}
			return;
		}

		echo '<section class="woocommerce-order-details vedais-documents"><h2 class="woocommerce-order-details__title">' . esc_html( $heading ) . '</h2><ul>';
		foreach ( $documents as $document ) {
			printf(
				'<li><a href="%1$s">%2$s</a></li>',
				esc_url( $this->get_document_download_url( $order, $document ) ),
				esc_html( $this->get_customer_document_link_text( $document ) )
			);
		}
		echo '</ul></section>';
	}

	/**
	 * Format a customer-facing document link label.
	 *
	 * @param array $document Stored document record.
	 * @return string
	 */
	private function get_customer_document_link_text( $document ) {
		$template = $this->get_options()['customer_document_link_text'];
		if ( '' === $template ) {
			$template = __( 'Download {type} {number} (PDF)', 'victor-eliot-invoice-sync' );
		}

		return strtr(
			$template,
			array(
				'{type}'   => $this->document_type_label( $document['type'] ),
				'{number}' => $document['number'] ? $document['number'] : '#' . $document['id'],
			)
		);
	}

	/**
	 * Build a signed download proxy URL.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $document Document record.
	 * @return string
	 */
	private function get_document_download_url( WC_Order $order, $document ) {
		$signature = hash_hmac(
			'sha256',
			$order->get_id() . '|' . $document['id'] . '|' . $order->get_order_key(),
			wp_salt( 'auth' )
		);

		return add_query_arg(
			array(
				'action'      => 'vedais_download_document',
				'order_id'    => $order->get_id(),
				'document_id' => $document['id'],
				'key'         => $order->get_order_key(),
				'signature'   => $signature,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Authorize and stream a Doklad.ai PDF.
	 */
	public function handle_document_download() {
		// This public download uses a WooCommerce order key plus an HMAC signature instead of a user-bound WP nonce.
		$query       = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_id    = isset( $query['order_id'] ) ? absint( $query['order_id'] ) : 0;
		$document_id = isset( $query['document_id'] ) ? sanitize_text_field( $query['document_id'] ) : '';
		$order_key   = isset( $query['key'] ) ? sanitize_text_field( $query['key'] ) : '';
		$signature   = isset( $query['signature'] ) ? sanitize_text_field( $query['signature'] ) : '';
		$order       = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order || '' === $document_id || ! hash_equals( (string) $order->get_order_key(), $order_key ) ) {
			wp_die( esc_html__( 'Invalid document link.', 'victor-eliot-invoice-sync' ), '', array( 'response' => 403 ) );
		}

		$expected = hash_hmac( 'sha256', $order_id . '|' . $document_id . '|' . $order_key, wp_salt( 'auth' ) );
		$document = $this->find_document( $order, '', $document_id );
		if ( ! $document || ! hash_equals( $expected, $signature ) ) {
			wp_die( esc_html__( 'Invalid document signature.', 'victor-eliot-invoice-sync' ), '', array( 'response' => 403 ) );
		}

		$pdf = $this->get_api()->download_pdf( $document_id );
		if ( is_wp_error( $pdf ) ) {
			wp_die( esc_html( $pdf->get_error_message() ), '', array( 'response' => 502 ) );
		}

		$filename = sanitize_file_name( $this->document_type_label( $document['type'] ) . '-' . ( $document['number'] ? $document['number'] : $document_id ) . '.pdf' );
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $pdf['body'] ) );
		echo $pdf['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF body from authenticated API.
		exit;
	}

	/**
	 * Register signed webhook endpoint.
	 */
	public function register_rest_routes() {
		register_rest_route(
			'vedais/v1',
			'/doklad-ai-webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Verify and process Doklad.ai events.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_webhook( WP_REST_Request $request ) {
		$body   = $request->get_body();
		$secret = (string) $this->get_options()['webhook_secret'];

		if ( '' === $secret || ! $this->verify_webhook_signature( $request, $body, $secret ) ) {
			return new WP_Error( 'vedais_invalid_signature', __( 'Invalid webhook signature.', 'victor-eliot-invoice-sync' ), array( 'status' => 401 ) );
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'vedais_invalid_json', __( 'Invalid webhook JSON.', 'victor-eliot-invoice-sync' ), array( 'status' => 400 ) );
		}

		$event_key = isset( $data['id'] ) ? (string) $data['id'] : hash( 'sha256', $body );
		$replay_key = 'vedais_event_' . md5( $event_key );
		if ( get_transient( $replay_key ) ) {
			return rest_ensure_response( array( 'ok' => true, 'duplicate' => true ) );
		}
		set_transient( $replay_key, 1, WEEK_IN_SECONDS );

		$event_type = sanitize_text_field( isset( $data['event'] ) ? $data['event'] : ( isset( $data['type'] ) ? $data['type'] : '' ) );
		$payload    = isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : $data;
		$this->apply_webhook_event( $event_type, $payload );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Verify raw-body HMAC signature.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $body Raw body.
	 * @param string          $secret Secret.
	 * @return bool
	 */
	private function verify_webhook_signature( WP_REST_Request $request, $body, $secret ) {
		$signature = $request->get_header( 'x-webhook-signature' );
		if ( '' === $signature ) {
			$signature = $request->get_header( 'x-doklad-signature' );
		}
		if ( '' === $signature ) {
			$signature = $request->get_header( 'x-signature' );
		}
		if ( '' === $signature ) {
			return false;
		}

		$signature = preg_replace( '/^sha256=/i', '', trim( $signature ) );
		return hash_equals( hash_hmac( 'sha256', $body, $secret ), $signature );
	}

	/**
	 * Apply a webhook event to its WooCommerce order.
	 *
	 * @param string $event_type Event type.
	 * @param array  $payload Event data.
	 */
	private function apply_webhook_event( $event_type, $payload ) {
		$invoice_id = '';
		foreach ( array( 'invoiceId', 'invoice_id', 'id' ) as $key ) {
			if ( isset( $payload[ $key ] ) && is_scalar( $payload[ $key ] ) ) {
				$invoice_id = sanitize_text_field( (string) $payload[ $key ] );
				break;
			}
		}
		if ( ! $invoice_id && isset( $payload['invoice'] ) && is_array( $payload['invoice'] ) && isset( $payload['invoice']['id'] ) ) {
			$invoice_id = sanitize_text_field( (string) $payload['invoice']['id'] );
		}
		if ( ! $invoice_id ) {
			return;
		}

		$order_id    = absint( get_option( VEDAIS_DOCUMENT_ORDER_OPTION_PREFIX . md5( $invoice_id ), 0 ) );
		$order       = $order_id ? wc_get_order( $order_id ) : false;
		$matched_doc = $order instanceof WC_Order ? $this->find_document( $order, '', $invoice_id ) : null;
		if ( ! $order instanceof WC_Order || ! $matched_doc ) {
			return;
		}

		$status = VEDAIS_Sync_Mapper::resolve_webhook_status( $event_type, $payload );

		$changes = array();
		if ( $status ) {
			$changes['status'] = $status;
		}
		if ( 'paid' === $status ) {
			$changes['payment_recorded'] = true;
		}
		if ( $changes ) {
			$this->update_document_record( $order, $invoice_id, $changes );
		}
		if ( 'paid' === $status && isset( $matched_doc['type'] ) && 'proforma' === $matched_doc['type'] ) {
			$this->maybe_link_paid_proforma_invoice( $order, $invoice_id, $payload );
		}

		$order->add_order_note(
			sprintf(
				/* translators: %s: webhook event type. */
				__( 'Doklad.ai webhook received: %s', 'victor-eliot-invoice-sync' ),
				$event_type
			)
		);

		$target_status = $this->get_options()['paid_order_status'];
		if ( 'paid' === $status && 'none' !== $target_status && $order->get_status() !== $target_status ) {
			$order->update_status( $target_status, __( 'Updated from paid Doklad.ai document.', 'victor-eliot-invoice-sync' ) );
		} else {
			$order->save();
		}
	}

	/**
	 * Human label for a document type.
	 *
	 * @param string $type Document type.
	 * @return string
	 */
	private function document_type_label( $type ) {
		$labels = array(
			'invoice'     => __( 'Invoice', 'victor-eliot-invoice-sync' ),
			'proforma'    => __( 'Proforma', 'victor-eliot-invoice-sync' ),
			'credit_note' => __( 'Credit note', 'victor-eliot-invoice-sync' ),
			'simplified'  => __( 'Simplified document', 'victor-eliot-invoice-sync' ),
		);
		return isset( $labels[ $type ] ) ? $labels[ $type ] : ucfirst( str_replace( '_', ' ', (string) $type ) );
	}

	/**
	 * Write to WooCommerce logs when enabled.
	 *
	 * @param string $message Message.
	 * @param string $level Log level.
	 */
	public function log( $message, $level = 'info' ) {
		if ( 'yes' !== $this->get_options()['debug_log'] || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$logger = wc_get_logger();
		if ( is_callable( array( $logger, $level ) ) ) {
			$logger->{$level}( sanitize_text_field( $message ), array( 'source' => VEDAIS_LOG_SOURCE ) );
		}
	}
}
