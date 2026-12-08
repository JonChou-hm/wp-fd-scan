<?php
/**
 * Event listeners and placeholder values.
 *
 * @package Pingtrix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Listens to WordPress, WooCommerce and form plugin hooks and queues notifications.
 */
class Pingtrix_Events {

	/** Order meta that marks an order as already notified. */
	const ORDER_META = '_pingtrix_notified';

	/**
	 * Hooks.
	 */
	public static function init() {
		// WooCommerce: classic and block checkout.
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_new_order' ), 20 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_new_order' ), 20 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status' ), 20, 3 );
		// Forms.
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'on_cf7' ) );
		add_action( 'wpforms_process_complete', array( __CLASS__, 'on_wpforms' ), 20, 3 );
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'on_elementor' ), 20 );
		// WordPress.
		add_action( 'comment_post', array( __CLASS__, 'on_comment' ), 20, 2 );
		add_action( 'user_register', array( __CLASS__, 'on_user_register' ), 20 );
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 20, 2 );
	}

	/**
	 * Whether the plugin an event depends on is active.
	 *
	 * @param string $event Event key.
	 * @return bool
	 */
	public static function available( $event ) {
		switch ( $event ) {
			case 'woo_new_order':
			case 'woo_status':
				return class_exists( 'WooCommerce' );
			case 'cf7':
				return defined( 'WPCF7_VERSION' );
			case 'wpforms':
				return function_exists( 'wpforms' );
			case 'elementor':
				return defined( 'ELEMENTOR_PRO_VERSION' );
		}
		return true;
	}

	/* ---------- listeners ---------- */

	/**
	 * New order from the classic or block checkout.
	 *
	 * @param int|WC_Order $order Order ID or object.
	 */
	public static function on_new_order( $order ) {
		if ( ! Pingtrix_Sender::wanted( 'woo_new_order' ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = is_object( $order ) ? $order : wc_get_order( $order );
		if ( ! $order || $order->get_meta( self::ORDER_META ) ) {
			return;
		}
		$order->update_meta_data( self::ORDER_META, time() );
		$order->save_meta_data();
		Pingtrix_Sender::push( 'woo_new_order', array( 'order_id' => (int) $order->get_id() ) );
	}

	/**
	 * Order status change.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public static function on_order_status( $order_id, $from, $to ) {
		if ( 'checkout-draft' === $from || $from === $to ) {
			return;
		}
		Pingtrix_Sender::push(
			'woo_status',
			array(
				'order_id' => (int) $order_id,
				'from'     => sanitize_key( $from ),
				'to'       => sanitize_key( $to ),
			)
		);
	}

	/**
	 * Contact Form 7 submission (after the mail was sent).
	 *
	 * @param WPCF7_ContactForm $form Form.
	 */
	public static function on_cf7( $form ) {
		if ( ! Pingtrix_Sender::wanted( 'cf7' ) || ! class_exists( 'WPCF7_Submission' ) ) {
			return;
		}
		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return;
		}
		$types = array();
		if ( is_object( $form ) && method_exists( $form, 'scan_form_tags' ) ) {
			foreach ( (array) $form->scan_form_tags() as $tag ) {
				if ( ! empty( $tag->name ) ) {
					$types[ $tag->name ] = (string) $tag->basetype;
				}
			}
		}
		$fields = array();
		foreach ( (array) $submission->get_posted_data() as $name => $value ) {
			$fields[] = array(
				'name'  => (string) $name,
				'label' => (string) $name,
				'value' => $value,
				'type'  => $types[ $name ] ?? '',
			);
		}
		$url = method_exists( $submission, 'get_meta' ) ? (string) $submission->get_meta( 'url' ) : '';
		self::push_form( 'cf7', is_object( $form ) && method_exists( $form, 'title' ) ? $form->title() : '', $fields, $url );
	}

	/**
	 * WPForms submission.
	 *
	 * @param array $fields    Processed fields.
	 * @param array $entry     Raw entry.
	 * @param array $form_data Form settings.
	 */
	public static function on_wpforms( $fields, $entry, $form_data ) {
		if ( ! Pingtrix_Sender::wanted( 'wpforms' ) ) {
			return;
		}
		$list = array();
		foreach ( (array) $fields as $field ) {
			$list[] = array(
				'name'  => isset( $field['id'] ) ? 'wpforms_' . $field['id'] : '',
				'label' => $field['name'] ?? '',
				'value' => $field['value'] ?? '',
				'type'  => $field['type'] ?? '',
			);
		}
		self::push_form( 'wpforms', $form_data['settings']['form_title'] ?? '', $list, '' );
	}

	/**
	 * Elementor Pro form submission.
	 *
	 * @param object $record Form record.
	 */
	public static function on_elementor( $record ) {
		if ( ! Pingtrix_Sender::wanted( 'elementor' ) || ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
			return;
		}
		$list = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $field ) {
			$list[] = array(
				'name'  => (string) ( $field['id'] ?? $id ),
				'label' => $field['title'] ?? '',
				'value' => $field['value'] ?? '',
				'type'  => $field['type'] ?? '',
			);
		}
		$title = method_exists( $record, 'get_form_settings' ) ? (string) $record->get_form_settings( 'form_name' ) : '';
		self::push_form( 'elementor', $title, $list, '' );
	}

	/**
	 * Captures a form submission. Sensitive fields are removed here, so they are never stored.
	 *
	 * @param string $event  Event key.
	 * @param string $title  Form title.
	 * @param array  $fields Raw fields.
	 * @param string $url    Page URL.
	 */
	private static function push_form( $event, $title, array $fields, $url ) {
		if ( '' === $url && function_exists( 'wp_get_raw_referer' ) ) {
			$url = (string) wp_get_raw_referer();
		}
		Pingtrix_Sender::push(
			$event,
			array(
				'form_title' => sanitize_text_field( (string) $title ),
				'fields'     => Pingtrix_Message::clean_fields( $fields ),
				'page_url'   => esc_url_raw( $url ),
			)
		);
	}

	/**
	 * New comment: only comments held for moderation.
	 *
	 * @param int        $comment_id Comment ID.
	 * @param int|string $approved   1, 0 or "spam".
	 */
	public static function on_comment( $comment_id, $approved ) {
		if ( 0 === $approved || '0' === $approved ) {
			Pingtrix_Sender::push( 'comment', array( 'comment_id' => (int) $comment_id ) );
		}
	}

	/**
	 * New user.
	 *
	 * @param int $user_id User ID.
	 */
	public static function on_user_register( $user_id ) {
		Pingtrix_Sender::push( 'user_register', array( 'user_id' => (int) $user_id ) );
	}

	/**
	 * Login of a user who can manage options.
	 *
	 * @param string  $login User login.
	 * @param WP_User $user  User.
	 */
	public static function on_login( $login, $user ) {
		if ( ! is_object( $user ) || ! user_can( $user, 'manage_options' ) ) {
			return;
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		Pingtrix_Sender::push(
			'admin_login',
			array(
				'user_id' => (int) $user->ID,
				'ip'      => filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '',
				'time'    => time(),
			)
		);
	}

	/* ---------- message ---------- */

	/**
	 * Builds the plain text of a notification.
	 *
	 * @param string $event   Event key.
	 * @param array  $context Event data.
	 * @param array  $s       Settings.
	 * @return string Empty when the event cannot be built (for example, the order was deleted).
	 */
	public static function text( $event, array $context, array $s ) {
		if ( ! isset( $s['events'][ $event ] ) ) {
			return '';
		}
		$vars = self::vars( $event, $context );
		if ( null === $vars ) {
			return '';
		}
		$vars['site_name'] = html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		/**
		 * Filters placeholder values of a notification.
		 *
		 * @param array  $vars    Placeholder => value.
		 * @param string $event   Event key.
		 * @param array  $context Event data.
		 */
		$vars = (array) apply_filters( 'pingtrix_message_vars', $vars, $event, $context );
		$text = Pingtrix_Message::render( $s['events'][ $event ]['template'], $vars );
		/**
		 * Filters the final plain text of a notification. Return an empty string to skip it.
		 *
		 * @param string $text    Text.
		 * @param string $event   Event key.
		 * @param array  $context Event data.
		 */
		return (string) apply_filters( 'pingtrix_message_text', $text, $event, $context );
	}

	/**
	 * Placeholder values for an event.
	 *
	 * @param string $event   Event key.
	 * @param array  $context Event data.
	 * @return array|null
	 */
	public static function vars( $event, array $context ) {
		switch ( $event ) {
			case 'woo_new_order':
			case 'woo_status':
				$order = function_exists( 'wc_get_order' ) && ! empty( $context['order_id'] ) ? wc_get_order( (int) $context['order_id'] ) : false;
				if ( ! $order ) {
					return null;
				}
				$vars = self::order_vars( $order );
				if ( 'woo_status' === $event ) {
					$vars['old_status'] = self::status_name( $context['from'] ?? '' );
					$vars['new_status'] = self::status_name( $context['to'] ?? '' );
				}
				return $vars;

			case 'cf7':
			case 'wpforms':
			case 'elementor':
				return array(
					'form_title' => (string) ( $context['form_title'] ?? '' ),
					'fields'     => Pingtrix_Message::fields_text( (array) ( $context['fields'] ?? array() ) ),
					'page_url'   => (string) ( $context['page_url'] ?? '' ),
				);

			case 'comment':
				$comment = get_comment( (int) ( $context['comment_id'] ?? 0 ) );
				if ( ! $comment ) {
					return null;
				}
				return array(
					'post_title'    => html_entity_decode( get_the_title( (int) $comment->comment_post_ID ), ENT_QUOTES, 'UTF-8' ),
					'author'        => (string) $comment->comment_author,
					'author_email'  => (string) $comment->comment_author_email,
					'comment'       => Pingtrix_Message::cut( wp_strip_all_tags( (string) $comment->comment_content ), 1500 ),
					'moderate_link' => admin_url( 'edit-comments.php?comment_status=moderated' ),
				);

			case 'user_register':
				$user = get_userdata( (int) ( $context['user_id'] ?? 0 ) );
				if ( ! $user ) {
					return null;
				}
				return array(
					'user_login' => (string) $user->user_login,
					'user_email' => (string) $user->user_email,
					'user_role'  => implode( ', ', (array) $user->roles ),
					'user_link'  => admin_url( 'user-edit.php?user_id=' . (int) $user->ID ),
				);

			case 'admin_login':
				$user = get_userdata( (int) ( $context['user_id'] ?? 0 ) );
				if ( ! $user ) {
					return null;
				}
				return array(
					'user_login' => (string) $user->user_login,
					'ip'         => (string) ( $context['ip'] ?? '' ),
					'time'       => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $context['time'] ?? time() ) ),
				);
		}
		return null;
	}

	/**
	 * Placeholder values of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function order_vars( $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = '• ' . $item->get_name() . ' × ' . $item->get_quantity() . ' — ' . self::plain( $order->get_formatted_line_subtotal( $item ) );
		}
		$name = trim( $order->get_formatted_billing_full_name() );
		if ( '' === $name ) {
			$name = trim( $order->get_formatted_shipping_full_name() );
		}
		return array(
			'order_number'    => (string) $order->get_order_number(),
			'order_total'     => self::plain( $order->get_formatted_order_total() ),
			'order_status'    => self::status_name( $order->get_status() ),
			'customer_name'   => $name,
			'customer_phone'  => (string) $order->get_billing_phone(),
			'customer_email'  => (string) $order->get_billing_email(),
			'payment_method'  => (string) $order->get_payment_method_title(),
			'shipping_method' => (string) $order->get_shipping_method(),
			'items'           => implode( "\n", $items ),
			'order_link'      => (string) $order->get_edit_order_url(),
		);
	}

	/**
	 * Order status label.
	 *
	 * @param string $status Status slug.
	 * @return string
	 */
	private static function status_name( $status ) {
		return function_exists( 'wc_get_order_status_name' ) ? (string) wc_get_order_status_name( $status ) : (string) $status;
	}

	/**
	 * HTML price or label to plain text.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function plain( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/[ \x{00A0}]+/u', ' ', $text ) );
	}
}
