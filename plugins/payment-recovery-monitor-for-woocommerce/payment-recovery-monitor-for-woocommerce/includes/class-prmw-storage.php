<?php
/**
 * Database storage for payment incidents.
 *
 * @package Payment_Recovery_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Persists payment incidents, Stripe webhook events and order timelines.
 */
class PRMW_Storage {
	/** Create plugin tables and default settings. */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset_collate = $wpdb->get_charset_collate();
		$incidents       = self::incidents_table();
		$events          = self::events_table();
		$webhooks        = self::webhooks_table();

		$sql_incidents = "CREATE TABLE {$incidents} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			status varchar(32) NOT NULL,
			gateway_id varchar(100) NOT NULL DEFAULT '',
			gateway_title varchar(190) NOT NULL DEFAULT '',
			amount decimal(26,8) NOT NULL DEFAULT 0,
			currency varchar(10) NOT NULL DEFAULT '',
			severity varchar(20) NOT NULL DEFAULT 'warning',
			summary text NOT NULL,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			resolved tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY order_id (order_id),
			KEY status (status),
			KEY resolved (resolved),
			KEY last_seen (last_seen)
		) {$charset_collate};";

		$sql_events = "CREATE TABLE {$events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			event_type varchar(60) NOT NULL,
			from_status varchar(32) NOT NULL DEFAULT '',
			to_status varchar(32) NOT NULL DEFAULT '',
			message text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY order_id (order_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		dbDelta( $sql_incidents );
		dbDelta( $sql_events );

		$sql_webhooks = "CREATE TABLE {$webhooks} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id varchar(100) NOT NULL,
			event_type varchar(100) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_id varchar(100) NOT NULL DEFAULT '',
			livemode tinyint(1) NOT NULL DEFAULT 0,
			processing_status varchar(20) NOT NULL DEFAULT 'processed',
			error_message text NOT NULL,
			received_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_id (event_id),
			KEY order_id (order_id),
			KEY received_at (received_at),
			KEY processing_status (processing_status)
		) {$charset_collate};";
		dbDelta( $sql_webhooks );
		update_option( 'payincident_db_version', '0.1.21', false );

		if ( false === get_option( 'payincident_settings' ) ) {
			add_option(
				'payincident_settings',
				array(
					'stuck_minutes'   => 60,
					'email_alerts'    => 0,
					'email_recipient' => sanitize_email( get_option( 'admin_email' ) ),
					'retention_days'  => 90,
				)
			);
		}
	}

	/** Return the incidents table name. */
	public static function incidents_table() {
		global $wpdb;
		return $wpdb->prefix . 'payincident_incidents';
	}

	/** Return the events table name. */
	public static function events_table() {
		global $wpdb;
		return $wpdb->prefix . 'payincident_events';
	}

	/** Return the Stripe webhook events table name. */
	public static function webhooks_table() {
		global $wpdb;
		return $wpdb->prefix . 'payincident_webhook_events';
	}

	/** Store metadata from the official WooCommerce Stripe webhook lifecycle hooks.
	 *
	 * @param array         $notification Stripe notification payload.
	 * @param WC_Order|null $order Related WooCommerce order, if available.
	 * @param string        $status Webhook processing status.
	 * @param string        $error Optional processing error.
	 * @return bool Whether the webhook was stored.
	 */
	public static function record_stripe_webhook( $notification, $order = null, $status = 'processed', $error = '' ) {
		global $wpdb;
		if ( ! is_object( $notification ) && ! is_array( $notification ) ) {
			return;
		}
		// Normalize nested Stripe SDK objects and arrays to one safe structure.
		$event = json_decode( wp_json_encode( $notification ), true );
		if ( ! is_array( $event ) || empty( $event['id'] ) || 0 !== strpos( (string) $event['id'], 'evt_' ) ) {
			return;
		}
		$event_id   = sanitize_text_field( $event['id'] );
		$event_type = isset( $event['type'] ) ? sanitize_text_field( $event['type'] ) : '';
		$object     = isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ? $event['data']['object'] : array();
		$object_id  = isset( $object['id'] ) ? sanitize_text_field( $object['id'] ) : '';
		$order_id   = $order instanceof WC_Order ? $order->get_id() : 0;
		if ( ! $order_id && ! empty( $object['metadata']['order_id'] ) ) {
			$order_id = absint( $object['metadata']['order_id'] );
		} elseif ( ! $order_id && ! empty( $object['client_reference_id'] ) ) {
			$order_id = absint( $object['client_reference_id'] );
		}
		$livemode               = ! empty( $object['livemode'] ) ? 1 : ( ! empty( $event['livemode'] ) ? 1 : 0 );
		$table                  = self::webhooks_table();
		$existing               = $wpdb->get_row( $wpdb->prepare( 'SELECT id, processing_status FROM %i WHERE event_id = %s', $table, $event_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$data                   = array(
			'event_id'          => $event_id,
			'event_type'        => $event_type,
			'order_id'          => absint( $order_id ),
			'object_id'         => $object_id,
			'livemode'          => $livemode,
			'processing_status' => 'failed' === $status ? 'failed' : 'processed',
			'error_message'     => sanitize_text_field( $error ),
			'received_at'       => current_time( 'mysql', true ),
		);
		$should_add_order_event = ! $existing;
		if ( $existing ) {
			// A later generic received action must not overwrite a recorded processing failure.
			if ( 'failed' === $existing->processing_status && 'processed' === $data['processing_status'] ) {
				return;
			}
			$wpdb->update( $table, $data, array( 'id' => absint( $existing->id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		if ( $order_id && $should_add_order_event ) {
			self::add_event(
				$order_id,
				'stripe_webhook_' . ( 'failed' === $status ? 'failed' : 'processed' ),
				'',
				'',
				sprintf(
				/* translators: the dynamic value or values shown in this message. */
					__( 'Stripe webhook %1$s (%2$s) was %3$s by the official WooCommerce Stripe integration.', 'payment-recovery-monitor-for-woocommerce' ),
					$event_id,
					$event_type,
					'failed' === $status ? __( 'reported as failed', 'payment-recovery-monitor-for-woocommerce' ) : __( 'processed', 'payment-recovery-monitor-for-woocommerce' )
				)
			);
		}
	}

	/** Import one historical Stripe event without implying that this site processed its webhook.
	 *
	 * @param array $event Stripe event payload.
	 * @return bool Whether a new event was imported.
	 */
	public static function import_stripe_event( $event ) {
		global $wpdb;
		if ( ! is_array( $event ) || empty( $event['id'] ) || 0 !== strpos( (string) $event['id'], 'evt_' ) ) {
			return false;
		}
		$object     = isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ? $event['data']['object'] : array();
		$event_id   = sanitize_text_field( $event['id'] );
		$event_type = isset( $event['type'] ) ? sanitize_text_field( $event['type'] ) : '';
		$order_id   = 0;
		if ( ! empty( $object['metadata']['order_id'] ) ) {
			$order_id = absint( $object['metadata']['order_id'] );
		} elseif ( ! empty( $object['client_reference_id'] ) ) {
			$order_id = absint( $object['client_reference_id'] );
		}
		$created  = ! empty( $event['created'] ) ? absint( $event['created'] ) : time();
		$data     = array(
			'event_id'          => $event_id,
			'event_type'        => $event_type,
			'order_id'          => $order_id,
			'object_id'         => isset( $object['id'] ) ? sanitize_text_field( $object['id'] ) : '',
			'livemode'          => ! empty( $event['livemode'] ) ? 1 : 0,
			'processing_status' => 'historical',
			'error_message'     => '',
			'received_at'       => gmdate( 'Y-m-d H:i:s', $created ),
		);
		$table    = self::webhooks_table();
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT id, order_id, object_id FROM %i WHERE event_id = %s', $table, $event_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $existing ) {
			// Enrich a live-captured row with Stripe's historical object details, but preserve its processing status.
			$update = array();
			if ( ! absint( $existing->order_id ) && $data['order_id'] ) {
				$update['order_id'] = $data['order_id'];
			}
			if ( '' === (string) $existing->object_id && '' !== $data['object_id'] ) {
				$update['object_id'] = $data['object_id'];
			}
			if ( $update ) {
				$wpdb->update( $table, $update, array( 'id' => absint( $existing->id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			return false;
		}
		$result = $wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 1 === (int) $result;
	}

	/** Insert or update the current incident snapshot without duplicating detection events.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param string   $summary Incident summary.
	 * @param string   $severity Incident severity.
	 */
	public static function upsert_incident( WC_Order $order, $summary, $severity = 'warning' ) {
		global $wpdb;
		$table    = self::incidents_table();
		$order_id = $order->get_id();
		$now      = current_time( 'mysql', true );
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status, summary, resolved FROM %i WHERE order_id = %d', $table, $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$data     = array(
			'order_id'      => $order_id,
			'status'        => sanitize_key( $order->get_status() ),
			'gateway_id'    => sanitize_key( $order->get_payment_method() ),
			'gateway_title' => sanitize_text_field( $order->get_payment_method_title() ),
			'amount'        => (float) $order->get_total(),
			'currency'      => sanitize_text_field( $order->get_currency() ),
			'severity'      => sanitize_key( $severity ),
			'summary'       => sanitize_text_field( $summary ),
			'last_seen'     => $now,
			'resolved'      => 0,
		);

		if ( $existing ) {
			$was_resolved = 1 === (int) $existing->resolved;
			$changed      = ( $existing->status !== $data['status'] || $existing->summary !== $data['summary'] || $was_resolved );
			if ( $was_resolved ) {
				// Treat a resolved incident becoming active again as a new notification cycle.
				$data['first_seen'] = $now;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes to plugin-owned custom tables; these records are not WordPress object-cache entities.
				$updated = $wpdb->update(
					$table,
					$data,
					array(
						'id'       => absint( $existing->id ),
						'resolved' => 1,
					)
				);
			} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes to plugin-owned custom tables; these records are not WordPress object-cache entities.
				$updated = $wpdb->update( $table, $data, array( 'id' => absint( $existing->id ) ) );
			}
			if ( $changed && false !== $updated ) {
				self::add_event(
					$order_id,
					'incident_updated',
					$existing->status,
					$data['status'],
					sprintf(
						/* translators: 1: order status, 2: incident finding. */
						__( 'Incident updated for the current order status (%1$s): %2$s', 'payment-recovery-monitor-for-woocommerce' ),
						$data['status'],
						$data['summary']
					)
				);
			}
			if ( $was_resolved && 1 === (int) $updated ) {
				self::start_incident_alert_cycle( $order, $summary );
			} elseif ( ! $was_resolved ) {
				self::retry_pending_incident_alert( $order, $summary );
			}
		} else {
			$data['first_seen'] = $now;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes to plugin-owned custom tables; these records are not WordPress object-cache entities.
			$inserted = $wpdb->insert( $table, $data );
			if ( false !== $inserted ) {
				self::add_event( $order_id, 'incident_detected', '', $data['status'], $data['summary'] );
				self::start_incident_alert_cycle( $order, $summary );
			}
		}
	}


	/** Start a distinct notification cycle for a newly inserted or reactivated incident.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param string   $summary Incident summary.
	 */
	private static function start_incident_alert_cycle( WC_Order $order, $summary ) {
		$settings = get_option( 'payincident_settings', array() );
		if ( empty( $settings['email_alerts'] ) ) {
			$order->update_meta_data(
				'_payincident_email_alert_state',
				array(
					'status'       => 'disabled',
					'attempts'     => 0,
					'last_attempt' => 0,
				)
			);
			$order->save();
			return;
		}
		$order->update_meta_data(
			'_payincident_email_alert_state',
			array(
				'status'       => 'pending',
				'attempts'     => 0,
				'last_attempt' => 0,
			)
		);
		$order->save();
		self::retry_pending_incident_alert( $order, $summary );
	}

	/** Retry a failed notification at most three times, no more than once every 15 minutes.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param string   $summary Incident summary.
	 */
	private static function retry_pending_incident_alert( WC_Order $order, $summary ) {
		$state = $order->get_meta( '_payincident_email_alert_state', true );
		// No state means this incident predates alert tracking; never backfill historical emails.
		if ( ! is_array( $state ) || 'pending' !== ( isset( $state['status'] ) ? $state['status'] : '' ) ) {
			return;
		}
		$attempts     = isset( $state['attempts'] ) ? absint( $state['attempts'] ) : 0;
		$last_attempt = isset( $state['last_attempt'] ) ? absint( $state['last_attempt'] ) : 0;
		if ( $attempts >= 3 || ( $last_attempt && time() - $last_attempt < 15 * MINUTE_IN_SECONDS ) ) {
			return;
		}
		$state['attempts']     = $attempts + 1;
		$state['last_attempt'] = time();
		$order->update_meta_data( '_payincident_email_alert_state', $state );
		$order->save();

		$result = PRMW_Notifications::send_new_incident( $order, $summary );
		if ( ! empty( $result['success'] ) ) {
			$state['status']  = 'sent';
			$state['sent_at'] = time();
			self::add_event( $order->get_id(), 'incident_email_sent', '', '', __( 'Administrator email notification was accepted by WordPress.', 'payment-recovery-monitor-for-woocommerce' ) );
		} else {
			$state['status'] = 'pending';
			$error           = isset( $result['error'] ) ? sanitize_text_field( $result['error'] ) : __( 'Unknown mail error.', 'payment-recovery-monitor-for-woocommerce' );
			self::add_event(
				$order->get_id(),
				'incident_email_failed',
				'',
				'',
				sprintf(
				/* translators: the attempt number and mail error message. */
					__( 'Administrator email attempt %1$d of 3 failed: %2$s', 'payment-recovery-monitor-for-woocommerce' ),
					$state['attempts'],
					$error
				)
			);
		}
		$order->update_meta_data( '_payincident_email_alert_state', $state );
		$order->save();
	}

	/** Mark an incident resolved and retain the order's latest status.
	 *
	 * @param int           $order_id WooCommerce order ID.
	 * @param WC_Order|null $order Optional WooCommerce order object.
	 */
	public static function resolve_incident( $order_id, $order = null ) {
		global $wpdb;
		$table    = self::incidents_table();
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT status, resolved FROM %i WHERE order_id = %d', $table, absint( $order_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $existing ) {
			return;
		}
		$data = array(
			'resolved' => 1,
			'summary'  => __( 'The order is no longer in an unresolved payment state.', 'payment-recovery-monitor-for-woocommerce' ),
		);
		if ( $order instanceof WC_Order ) {
			$data['status']        = sanitize_key( $order->get_status() );
			$data['gateway_id']    = sanitize_key( $order->get_payment_method() );
			$data['gateway_title'] = sanitize_text_field( $order->get_payment_method_title() );
			$data['amount']        = (float) $order->get_total();
			$data['currency']      = sanitize_text_field( $order->get_currency() );
		}
		$current_status = isset( $data['status'] ) ? $data['status'] : $existing->status;
		if ( ! (int) $existing->resolved || $existing->status !== $current_status ) {
			$data['last_seen'] = current_time( 'mysql', true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes to plugin-owned custom tables; these records are not WordPress object-cache entities.
			$wpdb->update( $table, $data, array( 'order_id' => absint( $order_id ) ) );
		}
		if ( ! (int) $existing->resolved ) {
			self::add_event( $order_id, 'incident_resolved', $existing->status, isset( $data['status'] ) ? $data['status'] : $existing->status, __( 'The order moved out of an unresolved payment state. The incident is now resolved.', 'payment-recovery-monitor-for-woocommerce' ) );
		}
	}

	/** Record one local WooCommerce or plugin event.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $event_type Event type key.
	 * @param string $from_status Previous order status.
	 * @param string $to_status New order status.
	 * @param string $message Event description.
	 */
	public static function add_event( $order_id, $event_type, $from_status, $to_status, $message ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes to the plugin-owned event table; these records are not WordPress object-cache entities.
		$wpdb->insert(
			self::events_table(),
			array(
				'order_id'    => absint( $order_id ),
				'event_type'  => sanitize_key( $event_type ),
				'from_status' => sanitize_key( $from_status ),
				'to_status'   => sanitize_key( $to_status ),
				'message'     => sanitize_text_field( $message ),
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
	}
}
