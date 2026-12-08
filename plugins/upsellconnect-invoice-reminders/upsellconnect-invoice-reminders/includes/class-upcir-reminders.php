<?php
/**
 * Automatic payment reminders for unpaid orders, optionally written by AI through the WordPress AI Client.
 *
 * @package UpsellConnect_Invoice_Reminders
 */

defined( 'ABSPATH' ) || exit;

class UPCIR_Reminders {

	const HOOK = 'upcir_check_unpaid_orders';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'admin_post_upcir_send_reminder', array( __CLASS__, 'handle_manual' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/** Schedule the hourly check (runs on init, not during plugins_loaded). */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	/** Orders that are due for a reminder right now. */
	public static function due_orders( $now = null ) {
		$now = $now ? $now : time();
		if ( 'yes' !== get_option( 'upcir_reminders_enabled', 'no' ) ) {
			return array();
		}
		$first    = max( 0, (float) get_option( 'upcir_first_after_days', 3 ) ) * DAY_IN_SECONDS;
		$every    = max( 1, (float) get_option( 'upcir_repeat_days', 4 ) ) * DAY_IN_SECONDS;
		$max      = max( 1, (int) get_option( 'upcir_max_reminders', 2 ) );
		$statuses = (array) get_option( 'upcir_statuses', array( 'pending', 'on-hold' ) );
		$orders   = wc_get_orders(
			array(
				'status'       => $statuses,
				'date_created' => '<' . ( $now - $first ),
				'limit'        => 100,
				'orderby'      => 'date',
				'order'        => 'ASC',
				'type'         => 'shop_order',
			)
		);
		$due = array();
		foreach ( $orders as $order ) {
			if ( $order->is_paid() || ! $order->get_billing_email() || (float) $order->get_total() <= 0 ) {
				continue;
			}
			$sent = (int) $order->get_meta( '_upcir_reminders_sent' );
			$last = (int) $order->get_meta( '_upcir_last_reminder' );
			if ( $sent >= $max ) {
				continue;
			}
			if ( $sent > 0 && ( $now - $last ) < $every ) {
				continue;
			}
			$due[] = $order;
		}
		return $due;
	}

	public static function run() {
		foreach ( self::due_orders() as $order ) {
			self::send( $order );
		}
	}

	/** Write the reminder text (AI if configured, otherwise the template). */
	public static function compose( $order ) {
		$sent    = (int) $order->get_meta( '_upcir_reminders_sent' );
		$created = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
		$vars    = array(
			'{first_name}'   => $order->get_billing_first_name() ? $order->get_billing_first_name() : __( 'customer', 'upsellconnect-invoice-reminders' ),
			'{order_number}' => $order->get_order_number(),
			'{total}'        => UPCIR_Invoice::plain( $order->get_formatted_order_total() ),
			'{days}'         => (string) max( 0, floor( ( time() - $created ) / DAY_IN_SECONDS ) ),
			'{shop_name}'    => get_option( 'upcir_shop_name' ) ? get_option( 'upcir_shop_name' ) : get_bloginfo( 'name' ),
			'{pay_link}'     => $order->get_checkout_payment_url(),
		);
		$ai = self::ai_text( $order, $vars, $sent + 1 );
		if ( $ai ) {
			$body = $ai;
			$by   = 'ai';
		} else {
			$tpl  = get_option( 'upcir_template', self::default_template() );
			$body = strtr( $tpl, $vars );
			$by   = 'template';
		}
		if ( false === strpos( $body, $vars['{pay_link}'] ) ) {
			$body .= "\n\n" . __( 'Pay securely here:', 'upsellconnect-invoice-reminders' ) . ' ' . $vars['{pay_link}'];
		}
		$subject = strtr( get_option( 'upcir_subject', __( 'Reminder: order #{order_number} is still unpaid', 'upsellconnect-invoice-reminders' ) ), $vars );
		return array(
			'subject' => $subject,
			'body'    => $body,
			'by'      => $by,
		);
	}

	public static function default_template() {
		return "Hi {first_name},\n\nWe noticed that your order #{order_number} ({total}) from {days} days ago has not been paid yet. Maybe something went wrong at checkout?\n\nYou can complete your payment in one click: {pay_link}\n\nAlready paid? Then please ignore this message.\n\nKind regards,\n{shop_name}";
	}

	/** Ask the WordPress AI Client (provider configured by the site owner) to write the reminder. Returns '' on any problem (template is used then). */
	public static function ai_text( $order, $vars, $nr ) {
		if ( 'yes' !== get_option( 'upcir_ai_enabled', 'no' ) ) {
			return '';
		}
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = $item->get_quantity() . 'x ' . $item->get_name();
		}
		$lang   = get_option( 'upcir_ai_language', '' ) ? get_option( 'upcir_ai_language' ) : get_locale();
		$tone   = get_option( 'upcir_ai_tone', 'friendly' );
		$prompt = sprintf(
			"Write the body of a short payment reminder email (max 120 words) from the shop \"%s\" to customer %s.\nOrder #%s, total %s, placed %s days ago, products: %s.\nThis is reminder number %d%s.\nTone: %s and helpful, never threatening. Language: %s.\nInclude this exact payment link once on its own line: %s\nReturn ONLY the email text (no subject line, no placeholders, no markdown), signed with the shop name.",
			$vars['{shop_name}'],
			$vars['{first_name}'],
			$vars['{order_number}'],
			$vars['{total}'],
			$vars['{days}'],
			implode( ', ', $items ),
			$nr,
			$nr > 1 ? ' (a previous reminder got no reaction, be a bit more direct)' : '',
			$tone,
			$lang,
			$vars['{pay_link}']
		);
		$extra = trim( (string) get_option( 'upcir_ai_instructions', '' ) );
		if ( $extra ) {
			$prompt .= "\nExtra instructions from the shop owner: " . $extra;
		}

		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return '';
		}
		$builder = wp_ai_client_prompt( $prompt )->using_max_tokens( 600 );
		if ( ! $builder->is_supported_for_text_generation() ) {
			return '';
		}
		$res  = $builder->generate_text();
		$text = is_wp_error( $res ) ? '' : (string) $res;
		if ( '' === trim( (string) $text ) ) {
			$err = is_wp_error( $res ) ? $res->get_error_message() : 'empty response';
			$order->add_order_note( sprintf( 'UpsellConnect Invoice Reminders: AI text failed (%s), template used instead.', $err ) );
		}
		return trim( (string) $text );
	}

	/** Send one reminder (with the invoice PDF attached) and log it on the order. */
	public static function send( $order ) {
		$msg    = self::compose( $order );
		$mailer = WC()->mailer();
		$html   = $mailer->wrap_message( $msg['subject'], wpautop( make_clickable( esc_html( $msg['body'] ) ) ) );
		$attach = 'yes' === get_option( 'upcir_attach_to_reminder', 'yes' ) ? array( UPCIR_Invoice::save_temp( $order ) ) : array();
		$ok     = $mailer->send( $order->get_billing_email(), $msg['subject'], $html, array( 'Content-Type: text/html; charset=UTF-8' ), $attach );
		$sent   = (int) $order->get_meta( '_upcir_reminders_sent' ) + 1;
		if ( $ok ) {
			$order->update_meta_data( '_upcir_reminders_sent', $sent );
			$order->update_meta_data( '_upcir_last_reminder', time() );
			$order->save();
		}
		/* translators: 1: reminder number, 2: ai/template, 3: email */
		$order->add_order_note( sprintf( __( 'Payment reminder %1$d (%2$s) %3$s to %4$s.', 'upsellconnect-invoice-reminders' ), $sent, $msg['by'], $ok ? __( 'sent', 'upsellconnect-invoice-reminders' ) : __( 'FAILED', 'upsellconnect-invoice-reminders' ), $order->get_billing_email() ) );
		update_option( 'upcir_stats_sent', (int) get_option( 'upcir_stats_sent', 0 ) + ( $ok ? 1 : 0 ), false );
		return $ok;
	}

	public static function handle_manual() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		check_admin_referer( 'upcir_send_reminder_' . $order_id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'upsellconnect-invoice-reminders' ), 403 );
		}
		$order = wc_get_order( $order_id );
		if ( $order ) {
			self::send( $order );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
