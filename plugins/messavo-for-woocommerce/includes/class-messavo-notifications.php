<?php
/**
 * WooCommerce notification adapters for Messavo.
 *
 * @package Messavo_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Messavo_WC_Notifications {
	private const OPTION = 'messavo_wc_notification_settings';

	/** @var array<string,array<string,mixed>> */
	private static array $core_types = array(
		'admin_new_order'                 => array( 'label' => 'New order (store owner)', 'audience' => 'admin', 'template' => 'New order #{order_number} from {customer_name}. Total: {order_total}.' ),
		'admin_cancelled_order'           => array( 'label' => 'Cancelled order (store owner)', 'audience' => 'admin', 'template' => 'Order #{order_number} was cancelled.' ),
		'admin_failed_order'              => array( 'label' => 'Failed order (store owner)', 'audience' => 'admin', 'template' => 'Payment failed for order #{order_number}.' ),
		'admin_order_withdrawal'          => array( 'label' => 'Order withdrawal request (store owner)', 'audience' => 'admin', 'template' => 'Withdrawal requested for order #{order_number}.' ),
		'customer_cancelled_order'        => array( 'label' => 'Cancelled order (customer)', 'audience' => 'customer', 'template' => '{store_name}: order #{order_number} has been cancelled.' ),
		'customer_failed_order'           => array( 'label' => 'Failed order (customer)', 'audience' => 'customer', 'template' => '{store_name}: payment for order #{order_number} failed. {payment_url}' ),
		'customer_on_hold_order'          => array( 'label' => 'Order on hold', 'audience' => 'customer', 'template' => '{store_name}: order #{order_number} is on hold.' ),
		'customer_processing_order'       => array( 'label' => 'Order processing', 'audience' => 'customer', 'template' => '{store_name}: order #{order_number} is being processed.' ),
		'customer_completed_order'        => array( 'label' => 'Order completed', 'audience' => 'customer', 'template' => '{store_name}: order #{order_number} is complete.' ),
		'customer_refunded_order'         => array( 'label' => 'Order fully refunded', 'audience' => 'customer', 'template' => '{store_name}: order #{order_number} has been refunded.' ),
		'customer_partially_refunded_order' => array( 'label' => 'Order partially refunded', 'audience' => 'customer', 'template' => '{store_name}: {refund_amount} was refunded for order #{order_number}.' ),
		'customer_invoice'                => array( 'label' => 'Order details / payment link', 'audience' => 'customer', 'manual' => true, 'template' => '{store_name}: order #{order_number}. Pay or view details: {payment_url}' ),
		'customer_note'                   => array( 'label' => 'Customer note', 'audience' => 'customer', 'template' => '{store_name}, order #{order_number}: {customer_note}' ),
		'customer_review_request'         => array( 'label' => 'Review request', 'audience' => 'customer', 'template' => '{store_name}: how was order #{order_number}? {order_url}' ),
		'customer_order_withdrawal'       => array( 'label' => 'Order withdrawal acknowledgement', 'audience' => 'customer', 'template' => '{store_name}: we received the withdrawal request for order #{order_number}.' ),
		'customer_new_account'            => array( 'label' => 'New account', 'audience' => 'account', 'sensitive' => true, 'template' => 'Welcome to {store_name}. Manage your account: {account_url}' ),
		'customer_reset_password'         => array( 'label' => 'Reset password', 'audience' => 'account', 'sensitive' => true, 'template' => '{store_name} password reset: {reset_url}' ),
		'customer_verify_email'           => array( 'label' => 'Verify email address', 'audience' => 'account', 'sensitive' => true, 'template' => '{store_name}: verify your account: {verification_url}' ),
		'low_stock'                       => array( 'label' => 'Low stock', 'audience' => 'admin', 'template' => '{product_name} is low in stock ({stock_quantity} remaining).' ),
		'no_stock'                        => array( 'label' => 'Out of stock', 'audience' => 'admin', 'template' => '{product_name} is out of stock.' ),
		'backorder'                       => array( 'label' => 'Product backordered', 'audience' => 'admin', 'template' => '{product_name} was backordered on order #{order_number}.' ),
		'payment_gateway_enabled'         => array( 'label' => 'Payment gateway enabled', 'audience' => 'admin', 'template' => 'Payment gateway {gateway_title} was enabled on {store_name}.' ),
		'customer_pos_completed_order'    => array( 'label' => 'POS order completed', 'audience' => 'customer', 'template' => '{store_name}: POS order #{order_number} is complete.' ),
		'customer_pos_refunded_order'     => array( 'label' => 'POS order refunded', 'audience' => 'customer', 'template' => '{store_name}: POS order #{order_number} has been refunded.' ),
		'customer_fulfillment_created'    => array( 'label' => 'Fulfillment created', 'audience' => 'customer', 'template' => '{store_name}: fulfillment was created for order #{order_number}.' ),
		'customer_fulfillment_updated'    => array( 'label' => 'Fulfillment updated', 'audience' => 'customer', 'template' => '{store_name}: fulfillment was updated for order #{order_number}.' ),
		'customer_fulfillment_deleted'    => array( 'label' => 'Fulfillment deleted', 'audience' => 'customer', 'template' => '{store_name}: fulfillment was removed from order #{order_number}.' ),
	);

	public static function boot(): void {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status_changed' ), 20, 4 );
		add_action( 'woocommerce_order_fully_refunded', array( __CLASS__, 'on_full_refund' ), 20, 2 );
		add_action( 'woocommerce_order_partially_refunded', array( __CLASS__, 'on_partial_refund' ), 20, 2 );
		add_action( 'woocommerce_new_customer_note', array( __CLASS__, 'on_customer_note' ), 20, 1 );
		add_action( 'woocommerce_send_review_request', array( __CLASS__, 'on_review_request' ), 20, 1 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'on_created_customer' ), 20, 3 );
		add_action( 'woocommerce_reset_password_notification', array( __CLASS__, 'on_reset_password' ), 20, 2 );
		add_action( 'woocommerce_customer_verify_email_notification', array( __CLASS__, 'on_verify_email' ), 20, 2 );
		add_action( 'woocommerce_low_stock', array( __CLASS__, 'on_low_stock' ), 20, 1 );
		add_action( 'woocommerce_no_stock', array( __CLASS__, 'on_no_stock' ), 20, 1 );
		add_action( 'woocommerce_product_on_backorder', array( __CLASS__, 'on_backorder' ), 20, 1 );
		add_action( 'woocommerce_payment_gateway_enabled', array( __CLASS__, 'on_payment_gateway_enabled' ), 20, 1 );
		add_action( 'woocommerce_before_resend_order_emails', array( __CLASS__, 'on_resend_order_email' ), 20, 2 );
		add_action( 'woocommerce_rest_order_actions_email_send', array( __CLASS__, 'on_resend_order_email' ), 20, 2 );

		// Current WooCommerce feature hooks. Variadic adapters tolerate signature changes.
		add_action( 'woocommerce_fulfillment_created_notification', array( __CLASS__, 'on_fulfillment_created' ), 20, 10 );
		add_action( 'woocommerce_fulfillment_updated_notification', array( __CLASS__, 'on_fulfillment_updated' ), 20, 10 );
		add_action( 'woocommerce_fulfillment_deleted_notification', array( __CLASS__, 'on_fulfillment_deleted' ), 20, 10 );
		add_action( 'woocommerce_order_note_added', array( __CLASS__, 'on_order_note_added' ), 20, 2 );
		add_filter( 'messavo_wc_job_claim_allowed', array( __CLASS__, 'claim_allowed' ), 10, 2 );

		// Public adapter for extensions which have a stable business event and context.
		add_action( 'messavo_wc_notification', array( __CLASS__, 'notify' ), 10, 3 );
	}

	/** @return array<string,array<string,mixed>> */
	public static function types(): array {
		$types = self::$core_types;
		$covered_email_ids = array(
			'new_order', 'cancelled_order', 'customer_cancelled_order', 'failed_order', 'customer_failed_order',
			'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_refunded_order',
			'customer_invoice', 'customer_note', 'customer_reset_password', 'customer_new_account',
			'admin_payment_gateway_enabled', 'customer_pos_completed_order', 'customer_pos_refunded_order',
			'customer_fulfillment_created', 'customer_fulfillment_updated', 'customer_fulfillment_deleted',
			'customer_review_request', 'order_withdrawal_requested', 'customer_order_withdrawal_requested', 'customer_verify_email',
		);
		if ( function_exists( 'WC' ) && WC() && WC()->mailer() ) {
			foreach ( WC()->mailer()->get_emails() as $email ) {
				$id = isset( $email->id ) ? sanitize_key( (string) $email->id ) : '';
				if ( '' === $id || isset( $types[ $id ] ) || in_array( $id, $covered_email_ids, true ) ) {
					continue;
				}
				$types[ $id ] = array(
					'label'     => isset( $email->title ) ? wp_strip_all_tags( (string) $email->title ) : $id,
					'audience'  => ! empty( $email->customer_email ) ? 'customer' : 'admin',
					'template'  => '',
					'extension' => true,
					'supported' => false,
				);
			}
		}
		return apply_filters( 'messavo_wc_notification_types', $types );
	}

	/** Render fields inside the plugin's Notifications admin form. */
	public static function render_settings(): void {
		$settings = self::settings();
		$draft = get_transient( 'messavo_wc_settings_draft_' . get_current_user_id() );
		if ( is_array( $draft ) ) {
			$settings = $draft;
			delete_transient( 'messavo_wc_settings_draft_' . get_current_user_id() );
		}
		?>
		<section class="messavo-card"><h2><?php esc_html_e( 'Automation', 'messavo-for-woocommerce' ); ?></h2>
		<p><label><input type="checkbox" name="messavo_automation_enabled" value="1" <?php checked( ! empty( $settings['automation_enabled'] ) ); ?>> <strong><?php esc_html_e( 'Enable automated SMS notifications', 'messavo-for-woocommerce' ); ?></strong></label></p>
		<p class="description"><?php esc_html_e( 'Email notifications remain independent. New installations keep every SMS type disabled.', 'messavo-for-woocommerce' ); ?></p>
		<p><label for="messavo-admin-phone"><?php esc_html_e( 'Default store-owner number', 'messavo-for-woocommerce' ); ?></label><br><input id="messavo-admin-phone" class="regular-text" type="tel" name="messavo_admin_phone" value="<?php echo esc_attr( (string) ( $settings['admin_phone'] ?? '' ) ); ?>" placeholder="+441234567890"><br><span class="description"><?php esc_html_e( 'Include the country code, for example +44. Individual owner alerts can use another number.', 'messavo-for-woocommerce' ); ?></span></p>
		<details><summary><?php esc_html_e( 'Suppressed numbers', 'messavo-for-woocommerce' ); ?></summary><p><label for="messavo-suppressed"><?php esc_html_e( 'Never send to these numbers (one international number per line)', 'messavo-for-woocommerce' ); ?></label><br><textarea id="messavo-suppressed" class="large-text" rows="3" name="messavo_suppressed_numbers"><?php echo esc_textarea( implode( "\n", $settings['suppressed'] ?? array() ) ); ?></textarea></p></details></section>
		<div class="messavo-toolbar"><label for="messavo-notification-search"><?php esc_html_e( 'Find a notification', 'messavo-for-woocommerce' ); ?></label> <input id="messavo-notification-search" type="search" placeholder="<?php esc_attr_e( 'Search notifications…', 'messavo-for-woocommerce' ); ?>"><label for="messavo-notification-group" class="screen-reader-text"><?php esc_html_e( 'Notification group', 'messavo-for-woocommerce' ); ?></label><select id="messavo-notification-group"><option value=""><?php esc_html_e( 'All groups', 'messavo-for-woocommerce' ); ?></option><?php foreach ( array( 'customer' => 'Customer orders', 'admin' => 'Store owner', 'account' => 'Account and security', 'inventory' => 'Inventory', 'extension' => 'Extensions' ) as $group => $label ) : ?><option value="<?php echo esc_attr( $group ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select><span class="messavo-filter-count" role="status"></span></div>
		<?php foreach ( self::types() as $id => $type ) :
			$configured = $settings['types'][ $id ] ?? array();
			$unsupported = isset( $type['supported'] ) && ! $type['supported'];
			$group = ! empty( $type['extension'] ) ? 'extension' : ( in_array( $id, array( 'low_stock', 'no_stock', 'backorder' ), true ) ? 'inventory' : ( $type['audience'] ?? 'customer' ) );
			$fields = self::template_fields( $id, $type );
			/* translators: %s: WooCommerce notification name. */
			$enable_label = sprintf( __( 'Send SMS for %s', 'messavo-for-woocommerce' ), $type['label'] );
			?>
			<details class="messavo-notification" data-group="<?php echo esc_attr( $group ); ?>" data-label="<?php echo esc_attr( $type['label'] ); ?>"><summary><strong><?php echo esc_html( $type['label'] ); ?></strong><span class="messavo-badge"><?php echo esc_html( $unsupported ? __( 'Adapter needed', 'messavo-for-woocommerce' ) : ( ! empty( $configured['enabled'] ) ? __( 'SMS on', 'messavo-for-woocommerce' ) : __( 'SMS off', 'messavo-for-woocommerce' ) ) ); ?></span></summary><div class="messavo-editor">
			<?php if ( $unsupported ) : ?><p><?php esc_html_e( 'This extension needs an adapter to provide its trigger, phone recipient and template fields.', 'messavo-for-woocommerce' ); ?></p><?php else : ?>
			<p><label><input type="checkbox" name="messavo_notifications[<?php echo esc_attr( $id ); ?>][enabled]" value="1" <?php checked( ! empty( $configured['enabled'] ) ); ?>> <?php echo esc_html( $enable_label ); ?></label></p>
			<?php if ( 'admin' === ( $type['audience'] ?? '' ) ) : ?><p><label for="recipient-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Recipient override (leave blank for the default owner number)', 'messavo-for-woocommerce' ); ?></label><br><input id="recipient-<?php echo esc_attr( $id ); ?>" type="tel" class="regular-text" name="messavo_notifications[<?php echo esc_attr( $id ); ?>][recipient]" value="<?php echo esc_attr( $configured['recipient'] ?? '' ); ?>"></p><?php else : ?><p class="description"><?php esc_html_e( 'Recipient: the consenting customer’s order or account phone number. Saved opt-outs and suppression rules apply.', 'messavo-for-woocommerce' ); ?></p><?php endif; ?>
			<?php if ( ! empty( $type['sensitive'] ) ) : ?><p class="messavo-warning"><?php esc_html_e( 'Security notification: enable separately. Secure links keep their original expiry.', 'messavo-for-woocommerce' ); ?></p><?php endif; ?>
			<label for="template-<?php echo esc_attr( $id ); ?>"><strong><?php esc_html_e( 'SMS text', 'messavo-for-woocommerce' ); ?></strong></label><textarea id="template-<?php echo esc_attr( $id ); ?>" class="large-text messavo-template" rows="4" maxlength="1000" name="messavo_notifications[<?php echo esc_attr( $id ); ?>][template]" data-default="<?php echo esc_attr( $type['template'] ?? '' ); ?>" data-fields="<?php echo esc_attr( wp_json_encode( $fields ) ); ?>"><?php echo esc_textarea( $configured['template'] ?? $type['template'] ?? '' ); ?></textarea>
			<p class="messavo-fields"><?php foreach ( $fields as $field ) : ?><button type="button" class="button button-small messavo-insert-field" data-field="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( '{' . $field . '}' ); ?></button> <?php endforeach; ?></p><button type="button" class="button-link messavo-reset-template"><?php esc_html_e( 'Restore default text', 'messavo-for-woocommerce' ); ?></button>
			<div class="messavo-preview"><strong><?php esc_html_e( 'Sample preview', 'messavo-for-woocommerce' ); ?></strong><p class="messavo-preview-body"></p><p class="description messavo-segments" role="status"></p><small><?php esc_html_e( 'Example values only. Actual length and carrier charges can differ.', 'messavo-for-woocommerce' ); ?></small></div>
			<?php endif; ?><details><summary><?php esc_html_e( 'Adapter details', 'messavo-for-woocommerce' ); ?></summary><code><?php echo esc_html( $id ); ?></code></details></div></details>
		<?php endforeach; ?>
		<?php
	}

	public static function template_fields( string $id, array $type ): array {
		preg_match_all( '/\{([a-z0-9_]+)\}/', (string) ( $type['template'] ?? '' ), $matches );
		$fields = array_merge( array( 'store_name' ), $matches[1], (array) ( $type['fields'] ?? array() ) );
		if ( str_contains( $id, 'order' ) || in_array( $id, array( 'customer_invoice', 'customer_note', 'customer_review_request' ), true ) ) $fields = array_merge( $fields, array( 'order_number', 'order_status', 'order_total', 'customer_name', 'order_url', 'payment_url' ) );
		return array_values( array_unique( array_filter( $fields, static fn( $field ) => is_string( $field ) && preg_match( '/^[a-z0-9_]+$/', $field ) ) ) );
	}

	/** @param array<string,mixed>|null $input Sanitized form source or null for POST. */
	public static function save_settings( ?array $input = null ): array {
		$input = $input ?? wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- outer admin form verifies nonce.
		$old   = self::settings();
		$raw   = isset( $input['messavo_notifications'] ) && is_array( $input['messavo_notifications'] ) ? $input['messavo_notifications'] : array();
		$types = $old['types'] ?? array();
		$errors = array();
		foreach ( self::types() as $id => $definition ) {
			$row = isset( $raw[ $id ] ) && is_array( $raw[ $id ] ) ? $raw[ $id ] : array();
			if ( isset( $definition['supported'] ) && ! $definition['supported'] ) {
				continue;
			}
			$types[ $id ] = array(
				'enabled'  => ! empty( $row['enabled'] ),
				'template' => sanitize_textarea_field( (string) ( $row['template'] ?? $definition['template'] ?? '' ) ),
				'recipient' => trim( (string) ( $row['recipient'] ?? '' ) ),
			);
			if ( $types[ $id ]['recipient'] !== '' ) {
				$normalized = self::normalize_phone( $types[ $id ]['recipient'], '' );
				if ( ! $normalized ) $errors[] = $definition['label'] . ': enter a valid international recipient number.';
				else $types[ $id ]['recipient'] = $normalized;
			}
			preg_match_all( '/\{([^{}]+)\}/', $types[ $id ]['template'], $tokens );
			if ( array_diff( $tokens[1], self::template_fields( $id, $definition ) ) ) $errors[] = $definition['label'] . ': use only the supported template fields.';
			if ( mb_strlen( $types[ $id ]['template'] ) > 1000 || ( $types[ $id ]['enabled'] && trim( $types[ $id ]['template'] ) === '' ) ) $errors[] = $definition['label'] . ': enter SMS text of 1 to 1000 characters.';
		}
		$phone = self::normalize_phone( (string) ( $input['messavo_admin_phone'] ?? '' ), '' );
		if ( trim( (string) ( $input['messavo_admin_phone'] ?? '' ) ) !== '' && ! $phone ) $errors[] = 'Default store-owner number: enter a valid international number.';
		$suppressed = array();
		foreach ( preg_split( '/\R/', (string) ( $input['messavo_suppressed_numbers'] ?? '' ) ) ?: array() as $candidate ) {
			$normalized = self::normalize_phone( $candidate, '' );
			if ( $normalized ) $suppressed[] = $normalized;
			elseif ( trim( $candidate ) !== '' ) $errors[] = 'Suppressed numbers: invalid number ' . sanitize_text_field( $candidate ) . '.';
		}
		if ( ! empty( $input['messavo_automation_enabled'] ) ) {
			foreach ( self::types() as $id => $definition ) if ( ! empty( $types[ $id ]['enabled'] ) && 'admin' === ( $definition['audience'] ?? '' ) && empty( $types[ $id ]['recipient'] ) && ! $phone ) $errors[] = $definition['label'] . ': configure an owner recipient before enabling automation.';
		}
		if ( $errors ) {
			$draft = array( 'automation_enabled' => ! empty( $input['messavo_automation_enabled'] ), 'admin_phone' => (string) ( $input['messavo_admin_phone'] ?? '' ), 'types' => $types, 'suppressed' => preg_split( '/\R/', (string) ( $input['messavo_suppressed_numbers'] ?? '' ) ) ?: array() );
			set_transient( 'messavo_wc_settings_draft_' . get_current_user_id(), $draft, 300 );
			return array_values( array_unique( $errors ) );
		}
		update_option(
			self::OPTION,
			array(
				'automation_enabled' => ! empty( $input['messavo_automation_enabled'] ),
				'admin_phone'       => $phone ?: '',
				'types'             => $types,
				'suppressed'        => array_values( array_unique( $suppressed ) ),
			),
			false
		);
		return array();
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Extension adapter entry point.
	 *
	 * @param string              $type    Registered type ID.
	 * @param array<string,mixed> $context Normalized template context.
	 * @param array<string,mixed> $args    recipient, country, occurrence_key and consent_granted.
	 */
	public static function notify( string $type, array $context, array $args = array() ): bool {
		$type       = sanitize_key( $type );
		$definition = self::types()[ $type ] ?? null;
		if ( ! $definition || ( isset( $definition['supported'] ) && ! $definition['supported'] ) ) {
			return false;
		}
		$settings = self::settings();
		$config   = $settings['types'][ $type ] ?? array();
		if ( empty( $settings['automation_enabled'] ) || empty( $config['enabled'] ) ) {
			return false;
		}

		$audience = (string) ( $definition['audience'] ?? 'customer' );
		$raw_recipient = 'admin' === $audience ? (string) ( ! empty( $config['recipient'] ) ? $config['recipient'] : ( $settings['admin_phone'] ?? '' ) ) : (string) ( $args['recipient'] ?? '' );
		$recipient = self::normalize_phone( $raw_recipient, (string) ( $args['country'] ?? '' ) );
		$recipient = apply_filters( 'messavo_wc_resolve_recipient', $recipient, $type, $context, $args );
		if ( ! is_string( $recipient ) || '' === $recipient ) {
			self::log_skip( $type, '' === trim( $raw_recipient ) ? 'missing_recipient' : 'invalid_recipient', $context );
			return false;
		}
		if ( self::is_suppressed( $recipient ) ) {
			self::log_skip( $type, 'suppressed_recipient', $context );
			return false;
		}
		if ( 'admin' !== $audience && empty( $args['consent_granted'] ) ) {
			self::log_skip( $type, 'sms_consent_required', $context );
			return false;
		}

		$context['store_name'] = $context['store_name'] ?? wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$context = apply_filters( 'messavo_wc_notification_context', $context, $type, $args );
		$template = (string) ( $config['template'] ?? $definition['template'] ?? '' );
		$body     = self::render_template( $template, $context );
		if ( '' === $body ) {
			self::log_skip( $type, 'empty_template', $context );
			return false;
		}

		$occurrence = (string) ( $args['occurrence_key'] ?? wp_generate_uuid4() );
		$enqueue_args = array(
			'idempotency_key' => 'wc:' . get_current_blog_id() . ':' . $type . ':' . hash( 'sha256', $occurrence ),
			'source_type'     => $type,
			'source_id'       => (string) ( $args['source_id'] ?? '' ),
			'consent_verified'=> 'admin' === $audience || ! empty( $args['consent_granted'] ),
			'context'         => array_merge(
				array_intersect_key( $context, array_flip( array( 'order_id', 'refund_id', 'product_id', 'user_id', 'security_expires_at', 'reset_issued_at', 'reset_state_hash' ) ) ),
				array( 'consent_verified' => 'admin' === $audience || ! empty( $args['consent_granted'] ) )
			),
		);
		$result = Messavo_WC_Store::enqueue( $type, $recipient, $body, $enqueue_args );
		return ! is_wp_error( $result ) && '' !== (string) $result;
	}

	/** Recheck suppression and mutable account consent immediately before a phone claim. */
	public static function claim_allowed( bool $allowed, array $job ): bool {
		if ( ! $allowed ) return false;
		$recipient = (string) ( $job['recipient'] ?? '' );
		if ( '' === $recipient || self::is_suppressed( $recipient ) ) return false;
		$type       = sanitize_key( (string) ( $job['event_key'] ?? '' ) );
		$types      = self::types();
		if ( ! isset( $types[ $type ] ) ) return true;
		$definition = $types[ $type ];
		if ( 'admin' === ( $definition['audience'] ?? '' ) ) return true;
		$context = json_decode( (string) ( $job['context'] ?? '' ), true );
		if ( ! is_array( $context ) || empty( $context['consent_verified'] ) ) return false;
		if ( ! empty( $context['security_expires_at'] ) && time() >= (int) $context['security_expires_at'] ) return false;
		if ( 'customer_reset_password' === $type && ! empty( $context['reset_state_hash'] ) && ! empty( $context['user_id'] ) ) {
			$user = get_user_by( 'id', (int) $context['user_id'] );
			if ( ! $user || ! hash_equals( (string) $context['reset_state_hash'], self::reset_state_hash( $user ) ) ) return false;
		}
		if ( ! empty( $context['order_id'] ) ) {
			$order = wc_get_order( (int) $context['order_id'] );
			return $order instanceof WC_Order && Messavo_WC_Consent::order_granted( $order )
				&& ( empty( $context['user_id'] ) || ! Messavo_WC_Consent::user_withdrew( (int) $context['user_id'] ) );
		}
		if ( ! empty( $context['user_id'] ) ) return Messavo_WC_Consent::user_granted( (int) $context['user_id'] );
		return true;
	}

	public static function on_order_status_changed( $order_id, $from, $to, $order ): void {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) return;
		$revision = sprintf( 'status:%d:%s:%s:%d', $order->get_id(), $from, $to, self::next_order_occurrence( $order, 'status' ) );
		if ( in_array( $from, array( 'pending', 'failed', 'cancelled' ), true ) && in_array( $to, array( 'processing', 'completed', 'on-hold' ), true ) ) {
			self::notify_order( 'admin_new_order', $order, $revision );
		}
		if ( 'processing' === $to && in_array( $from, array( 'pending', 'failed', 'cancelled', 'on-hold' ), true ) ) self::notify_order( 'customer_processing_order', $order, $revision );
		if ( 'on-hold' === $to && in_array( $from, array( 'pending', 'failed', 'cancelled' ), true ) ) self::notify_order( 'customer_on_hold_order', $order, $revision );
		if ( 'completed' === $to ) self::notify_order( 'customer_completed_order', $order, $revision );
		if ( 'cancelled' === $to && in_array( $from, array( 'processing', 'on-hold' ), true ) ) self::notify_order( 'customer_cancelled_order', $order, $revision );
		if ( 'failed' === $to && in_array( $from, array( 'pending', 'on-hold' ), true ) ) self::notify_order( 'customer_failed_order', $order, $revision );
		if ( 'cancelled' === $to && in_array( $from, array( 'pending', 'processing', 'on-hold' ), true ) ) self::notify_order( 'admin_cancelled_order', $order, $revision );
		if ( 'failed' === $to && in_array( $from, array( 'pending', 'on-hold' ), true ) ) self::notify_order( 'admin_failed_order', $order, $revision );
		if ( 'completed' === $to && self::is_pos_order( $order ) ) self::notify_order( 'customer_pos_completed_order', $order, $revision . ':pos' );
	}

	public static function on_full_refund( $order_id, $refund_id = 0 ): void {
		$order = wc_get_order( $order_id );
		if ( $order ) self::notify_order( 'customer_refunded_order', $order, 'refund:full:' . $refund_id, array( 'refund_id' => (int) $refund_id ) );
		if ( $order && self::is_pos_order( $order ) ) self::notify_order( 'customer_pos_refunded_order', $order, 'refund:pos:' . $refund_id, array( 'refund_id' => (int) $refund_id ) );
	}

	public static function on_partial_refund( $order_id, $refund_id ): void {
		$order  = wc_get_order( $order_id );
		$refund = wc_get_order( $refund_id );
		if ( $order ) self::notify_order( 'customer_partially_refunded_order', $order, 'refund:partial:' . $refund_id, array( 'refund_id' => (int) $refund_id, 'refund_amount' => $refund ? wc_price( abs( (float) $refund->get_total() ) ) : '' ) );
		if ( $order && self::is_pos_order( $order ) ) self::notify_order( 'customer_pos_refunded_order', $order, 'refund:pos:' . $refund_id, array( 'refund_id' => (int) $refund_id ) );
	}

	/** @param array<string,mixed> $note */
	public static function on_customer_note( $note ): void {
		if ( ! is_array( $note ) ) return;
		$order = wc_get_order( $note['order_id'] ?? 0 );
		if ( $order ) self::notify_order( 'customer_note', $order, 'note:' . ( $note['comment_id'] ?? hash( 'sha256', (string) ( $note['customer_note'] ?? '' ) ) ), array( 'customer_note' => wp_strip_all_tags( (string) ( $note['customer_note'] ?? '' ) ) ) );
	}

	public static function on_review_request( $order_id ): void {
		$order = $order_id instanceof WC_Order ? $order_id : wc_get_order( $order_id );
		if ( $order ) self::notify_order( 'customer_review_request', $order, 'review:' . $order->get_id() . ':' . gmdate( 'Y-m-d' ) );
	}

	public static function on_created_customer( $customer_id, $data = array(), $password_generated = false ): void {
		$user = get_user_by( 'id', (int) $customer_id );
		if ( ! $user ) return;
		self::notify_account( 'customer_new_account', $user, 'new-account:' . $customer_id, array( 'account_url' => wc_get_page_permalink( 'myaccount' ) ) );
	}

	public static function on_reset_password( $login, $key ): void {
		$user = get_user_by( 'login', (string) $login );
		if ( ! $user ) return;
		$url       = network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( (string) $key ) . '&login=' . rawurlencode( (string) $login ), 'login' );
		$issued_at = self::reset_issued_at( $user );
		self::notify_account(
			'customer_reset_password',
			$user,
			'reset:' . $user->ID . ':' . hash( 'sha256', (string) $key ),
			array(
				'reset_url'           => $url,
				'reset_issued_at'     => $issued_at,
				'reset_state_hash'    => self::reset_state_hash( $user ),
				'security_expires_at' => $issued_at ? $issued_at + (int) apply_filters( 'password_reset_expiration', DAY_IN_SECONDS ) : time(),
			)
		);
	}

	public static function on_verify_email( $user_id, $verify_url ): void {
		$user = get_user_by( 'id', (int) $user_id );
		if ( ! $user || ! is_string( $verify_url ) || '' === $verify_url ) return;
		self::notify_account(
			'customer_verify_email',
			$user,
			'verify:' . $user->ID . ':' . hash( 'sha256', $verify_url ),
			array( 'verification_url' => $verify_url, 'security_expires_at' => time() + DAY_IN_SECONDS )
		);
	}

	public static function on_low_stock( $product ): void { self::notify_product( 'low_stock', $product ); }
	public static function on_no_stock( $product ): void { self::notify_product( 'no_stock', $product ); }

	/** @param array<string,mixed> $args */
	public static function on_backorder( $args ): void {
		if ( ! is_array( $args ) ) return;
		$product = $args['product'] ?? null;
		$order   = isset( $args['order_id'] ) ? wc_get_order( $args['order_id'] ) : null;
		$context = self::product_context( $product );
		if ( $order ) $context += self::order_context( $order );
		self::notify( 'backorder', $context, array( 'occurrence_key' => 'backorder:' . ( $args['order_id'] ?? 0 ) . ':' . ( is_object( $product ) ? $product->get_id() : 0 ), 'source_id' => (string) ( $args['order_id'] ?? '' ) ) );
	}

	public static function on_payment_gateway_enabled( $gateway ): void {
		$title = is_object( $gateway ) && isset( $gateway->title ) ? (string) $gateway->title : ( is_string( $gateway ) ? $gateway : '' );
		$id    = is_object( $gateway ) && isset( $gateway->id ) ? (string) $gateway->id : sanitize_key( $title );
		self::notify( 'payment_gateway_enabled', array( 'gateway_title' => $title ), array( 'occurrence_key' => 'gateway:' . $id . ':' . time(), 'source_id' => $id ) );
	}

	public static function on_resend_order_email( $order, $email_id ): void {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order ) return;
		$map = array(
			'customer_invoice'             => 'customer_invoice',
			'new_order'                    => 'admin_new_order',
			'customer_refunded_order'      => 'customer_refunded_order',
			'customer_on_hold_order'       => 'customer_on_hold_order',
			'customer_processing_order'    => 'customer_processing_order',
			'customer_completed_order'     => 'customer_completed_order',
			'customer_failed_order'        => 'customer_failed_order',
			'customer_pos_completed_order' => 'customer_pos_completed_order',
			'customer_pos_refunded_order'  => 'customer_pos_refunded_order',
		);
		$type = $map[ sanitize_key( (string) $email_id ) ] ?? '';
		if ( 'customer_refunded_order' === $type && 'refunded' !== $order->get_status() ) {
			$type = 'customer_partially_refunded_order';
		}
		if ( $type ) {
			$extra = 'customer_partially_refunded_order' === $type ? array( 'refund_amount' => wc_price( $order->get_total_refunded() ) ) : array();
			self::notify_order( $type, $order, 'manual:' . wp_generate_uuid4(), $extra );
		}
	}

	public static function on_fulfillment_created( ...$args ): void { self::notify_fulfillment( 'customer_fulfillment_created', $args ); }
	public static function on_fulfillment_updated( ...$args ): void { self::notify_fulfillment( 'customer_fulfillment_updated', $args ); }
	public static function on_fulfillment_deleted( ...$args ): void { self::notify_fulfillment( 'customer_fulfillment_deleted', $args ); }

	public static function on_order_note_added( $comment_id, $order ): void {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order || 'yes' !== $order->get_meta( '_order_withdrawal_requested', true ) ) return;
		$comment = get_comment( (int) $comment_id );
		/* translators: %s: withdrawal type recorded by WooCommerce. */
		$format  = __( 'Order withdrawal requested. Withdrawal type: %s.', 'woocommerce' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- This must match WooCommerce's filtered localized order-note text.
		$needle  = trim( (string) ( strstr( $format, '%s', true ) ?: $format ) );
		if ( ! $comment || false === stripos( (string) $comment->comment_content, $needle ) ) return;
		$key = 'withdrawal:note:' . (int) $comment_id;
		self::notify_order( 'admin_order_withdrawal', $order, $key );
		self::notify_order( 'customer_order_withdrawal', $order, $key );
	}

	/** @param array<int,mixed> $args */
	private static function notify_fulfillment( string $type, array $args ): void {
		$order = self::find_order( $args );
		if ( ! $order ) return;
		$fulfillment_id = '';
		foreach ( $args as $arg ) {
			if ( is_object( $arg ) && method_exists( $arg, 'get_id' ) && ! $arg instanceof WC_Order ) {
				$fulfillment_id = (string) $arg->get_id();
				break;
			}
		}
		self::notify_order( $type, $order, 'fulfillment:' . $type . ':' . $fulfillment_id . ':' . self::modified_timestamp( $order ) );
	}

	/** @param array<int,mixed> $args */
	private static function find_order( array $args ) {
		foreach ( $args as $arg ) {
			if ( $arg instanceof WC_Order ) return $arg;
			if ( is_numeric( $arg ) ) {
				$order = wc_get_order( (int) $arg );
				if ( $order ) return $order;
			}
			if ( is_object( $arg ) && method_exists( $arg, 'get_order_id' ) ) {
				$order = wc_get_order( $arg->get_order_id() );
				if ( $order ) return $order;
			}
		}
		return false;
	}

	/** @param array<string,mixed> $extra */
	private static function notify_order( string $type, WC_Order $order, string $occurrence, array $extra = array() ): void {
		$context = self::order_context( $order ) + $extra;
		$admin   = isset( self::$core_types[ $type ]['audience'] ) && 'admin' === self::$core_types[ $type ]['audience'];
		self::notify(
			$type,
			$context,
			array(
				'recipient'       => $order->get_billing_phone(),
				'country'         => $order->get_billing_country(),
				'occurrence_key'  => $occurrence,
				'source_id'       => (string) $order->get_id(),
				'consent_granted' => $admin || Messavo_WC_Consent::order_granted( $order ),
			)
		);
	}

	/** @param array<string,mixed> $extra */
	private static function notify_account( string $type, WP_User $user, string $occurrence, array $extra = array() ): void {
		$phone   = (string) get_user_meta( $user->ID, 'billing_phone', true );
		$country = (string) get_user_meta( $user->ID, 'billing_country', true );
		self::notify( $type, array( 'user_id' => $user->ID, 'customer_name' => $user->display_name ) + $extra, array( 'recipient' => $phone, 'country' => $country, 'occurrence_key' => $occurrence, 'source_id' => (string) $user->ID, 'consent_granted' => Messavo_WC_Consent::user_granted( $user->ID ) ) );
	}

	private static function notify_product( string $type, $product ): void {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) return;
		self::notify( $type, self::product_context( $product ), array( 'occurrence_key' => $type . ':' . $product->get_id() . ':' . (string) $product->get_stock_quantity(), 'source_id' => (string) $product->get_id() ) );
	}

	/** @return array<string,mixed> */
	private static function order_context( WC_Order $order ): array {
		return array(
			'order_id'       => $order->get_id(),
			'user_id'        => $order->get_customer_id(),
			'order_number'   => $order->get_order_number(),
			'order_status'   => wc_get_order_status_name( $order->get_status() ),
			'order_total'    => wp_strip_all_tags( $order->get_formatted_order_total() ),
			'customer_name'  => trim( $order->get_formatted_billing_full_name() ),
			'payment_url'    => $order->needs_payment() ? $order->get_checkout_payment_url() : $order->get_view_order_url(),
			'order_url'      => $order->get_view_order_url(),
		);
	}

	/** @return array<string,mixed> */
	private static function product_context( $product ): array {
		return array(
			'product_id'     => is_object( $product ) && method_exists( $product, 'get_id' ) ? $product->get_id() : 0,
			'product_name'   => is_object( $product ) && method_exists( $product, 'get_name' ) ? $product->get_name() : '',
			'stock_quantity' => is_object( $product ) && method_exists( $product, 'get_stock_quantity' ) ? $product->get_stock_quantity() : '',
		);
	}

	private static function modified_timestamp( WC_Order $order ): int {
		$date = $order->get_date_modified();
		return $date ? $date->getTimestamp() : time();
	}

	private static function next_order_occurrence( WC_Order $order, string $scope ): int {
		$key      = '_messavo_sms_' . sanitize_key( $scope ) . '_occurrence';
		$sequence = (int) $order->get_meta( $key, true ) + 1;
		$order->update_meta_data( $key, $sequence );
		$order->save_meta_data();
		return $sequence;
	}

	private static function reset_issued_at( WP_User $user ): int {
		$parts = explode( ':', (string) $user->user_activation_key, 2 );
		return isset( $parts[1] ) && ctype_digit( $parts[0] ) ? (int) $parts[0] : 0;
	}

	private static function reset_state_hash( WP_User $user ): string {
		return hash_hmac( 'sha256', (string) $user->user_activation_key, wp_salt( 'auth' ) );
	}

	private static function is_pos_order( WC_Order $order ): bool {
		$utility = 'Automattic\\WooCommerce\\Internal\\Orders\\PointOfSaleOrderUtil';
		if ( class_exists( $utility ) && is_callable( array( $utility, 'is_order_paid_at_pos' ) ) ) {
			return (bool) $utility::is_order_paid_at_pos( $order );
		}
		return 'pos' === $order->get_created_via() || (bool) $order->get_meta( '_created_via_pos', true );
	}

	/** @param array<string,mixed> $context */
	private static function render_template( string $template, array $context ): string {
		$replacements = array();
		foreach ( $context as $key => $value ) {
			if ( is_scalar( $value ) || null === $value ) $replacements[ '{' . sanitize_key( (string) $key ) . '}' ] = wp_strip_all_tags( (string) $value );
		}
		return trim( preg_replace( '/\s+/u', ' ', strtr( $template, $replacements ) ) ?? '' );
	}

	public static function normalize_phone( string $phone, string $country = '' ): string {
		$raw        = trim( $phone );
		$normalized = '';
		if ( '' !== $raw && class_exists( '\libphonenumber\PhoneNumberUtil' ) ) {
			try {
				$region = preg_match( '/^[A-Za-z]{2}$/', $country ) ? strtoupper( $country ) : null;
				$util   = \libphonenumber\PhoneNumberUtil::getInstance();
				$number = $util->parse( $raw, $region );
				if ( $util->isValidNumber( $number ) ) {
					$normalized = $util->format( $number, \libphonenumber\PhoneNumberFormat::E164 );
				}
			} catch ( \libphonenumber\NumberParseException $error ) {
				$normalized = '';
			}
		} elseif ( '' !== $raw ) {
			$fallback = preg_replace( '/[^0-9+]/', '', $raw ) ?? '';
			if ( str_starts_with( $fallback, '00' ) ) $fallback = '+' . substr( $fallback, 2 );
			if ( 1 === substr_count( $fallback, '+' ) && preg_match( '/^\+[1-9][0-9]{7,14}$/', $fallback ) ) {
				$normalized = $fallback;
			}
		}
		$result = apply_filters( 'messavo_wc_normalized_phone', $normalized, $phone, $country );
		return is_string( $result ) ? $result : '';
	}

	private static function is_suppressed( string $phone ): bool {
		$settings   = self::settings();
		$suppressed = isset( $settings['suppressed'] ) && is_array( $settings['suppressed'] ) ? $settings['suppressed'] : array();
		return in_array( hash( 'sha256', $phone ), $suppressed, true ) || in_array( $phone, $suppressed, true );
	}

	/** @param array<string,mixed> $context */
	private static function log_skip( string $type, string $reason, array $context ): void {
		if ( class_exists( 'Messavo_WC_Store' ) ) Messavo_WC_Store::log( $type, 'skipped', $reason, array_intersect_key( $context, array_flip( array( 'order_id', 'refund_id', 'product_id', 'user_id' ) ) ) );
	}
}
