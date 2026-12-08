<?php
/**
 * Plugin settings.
 *
 * @package Pingtrix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the plugin options.
 */
class Pingtrix_Settings {

	const OPTION = 'pingtrix_settings';

	/** Longest message template that can be saved. */
	const TEMPLATE_MAX = 3000;

	/**
	 * Whether default templates should be Russian.
	 *
	 * @return bool
	 */
	public static function russian() {
		return 0 === strpos( get_locale(), 'ru' );
	}

	/**
	 * Supported events: label, available placeholders, default state and template.
	 *
	 * @return array
	 */
	public static function events() {
		$ru     = self::russian();
		$order  = array( 'order_number', 'order_total', 'order_status', 'customer_name', 'customer_phone', 'customer_email', 'payment_method', 'shipping_method', 'items', 'order_link', 'site_name' );
		$form   = array( 'form_title', 'fields', 'page_url', 'site_name' );
		$events = array(
			'woo_new_order'  => array(
				'label'        => __( 'New WooCommerce order', 'pingtrix' ),
				'group'        => 'WooCommerce',
				'placeholders' => $order,
				'on'           => 1,
				'template'     => $ru
					? "🛒 Новый заказ №{order_number} — {site_name}\nСумма: {order_total}\nКлиент: {customer_name}\nТелефон: {customer_phone}\nEmail: {customer_email}\nОплата: {payment_method}\nДоставка: {shipping_method}\n\nТовары:\n{items}\n\n{order_link}"
					: "🛒 New order #{order_number} — {site_name}\nTotal: {order_total}\nCustomer: {customer_name}\nPhone: {customer_phone}\nEmail: {customer_email}\nPayment: {payment_method}\nShipping: {shipping_method}\n\nItems:\n{items}\n\n{order_link}",
			),
			'woo_status'     => array(
				'label'        => __( 'WooCommerce order status changed', 'pingtrix' ),
				'group'        => 'WooCommerce',
				'placeholders' => array_merge( $order, array( 'old_status', 'new_status' ) ),
				'on'           => 0,
				'template'     => $ru
					? "🔄 Заказ №{order_number}: {old_status} → {new_status}\nСумма: {order_total}\nКлиент: {customer_name}\nТелефон: {customer_phone}\n{order_link}"
					: "🔄 Order #{order_number}: {old_status} → {new_status}\nTotal: {order_total}\nCustomer: {customer_name}\nPhone: {customer_phone}\n{order_link}",
			),
			'cf7'            => array(
				'label'        => __( 'Contact Form 7 submission', 'pingtrix' ),
				'group'        => 'Contact Form 7',
				'placeholders' => $form,
				'on'           => 1,
				'template'     => $ru
					? "✉️ Заявка с формы «{form_title}» — {site_name}\n\n{fields}\n\nСтраница: {page_url}"
					: "✉️ Form submission: {form_title} — {site_name}\n\n{fields}\n\nPage: {page_url}",
			),
			'wpforms'        => array(
				'label'        => __( 'WPForms submission', 'pingtrix' ),
				'group'        => 'WPForms',
				'placeholders' => $form,
				'on'           => 1,
				'template'     => $ru
					? "✉️ Заявка с формы «{form_title}» — {site_name}\n\n{fields}\n\nСтраница: {page_url}"
					: "✉️ Form submission: {form_title} — {site_name}\n\n{fields}\n\nPage: {page_url}",
			),
			'elementor'      => array(
				'label'        => __( 'Elementor Pro form submission', 'pingtrix' ),
				'group'        => 'Elementor Pro',
				'placeholders' => $form,
				'on'           => 1,
				'template'     => $ru
					? "✉️ Заявка с формы «{form_title}» — {site_name}\n\n{fields}\n\nСтраница: {page_url}"
					: "✉️ Form submission: {form_title} — {site_name}\n\n{fields}\n\nPage: {page_url}",
			),
			'comment'        => array(
				'label'        => __( 'New comment awaiting moderation', 'pingtrix' ),
				'group'        => 'WordPress',
				'placeholders' => array( 'post_title', 'author', 'author_email', 'comment', 'moderate_link', 'site_name' ),
				'on'           => 1,
				'template'     => $ru
					? "💬 Комментарий ждёт проверки — {site_name}\nЗапись: {post_title}\nАвтор: {author} {author_email}\n\n{comment}\n\nМодерация: {moderate_link}"
					: "💬 Comment awaiting moderation — {site_name}\nPost: {post_title}\nAuthor: {author} {author_email}\n\n{comment}\n\nModerate: {moderate_link}",
			),
			'user_register'  => array(
				'label'        => __( 'New user registration', 'pingtrix' ),
				'group'        => 'WordPress',
				'placeholders' => array( 'user_login', 'user_email', 'user_role', 'user_link', 'site_name' ),
				'on'           => 1,
				'template'     => $ru
					? "👤 Новый пользователь — {site_name}\nЛогин: {user_login}\nEmail: {user_email}\nРоль: {user_role}\n{user_link}"
					: "👤 New user — {site_name}\nUsername: {user_login}\nEmail: {user_email}\nRole: {user_role}\n{user_link}",
			),
			'admin_login'    => array(
				'label'        => __( 'Administrator logged in', 'pingtrix' ),
				'group'        => 'WordPress',
				'placeholders' => array( 'user_login', 'ip', 'time', 'site_name' ),
				'on'           => 0,
				'template'     => $ru
					? "🔐 Вход администратора — {site_name}\nЛогин: {user_login}\nIP: {ip}\nВремя: {time}"
					: "🔐 Administrator login — {site_name}\nUsername: {user_login}\nIP: {ip}\nTime: {time}",
			),
		);
		return $events;
	}

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function defaults() {
		$events = array();
		foreach ( self::events() as $key => $event ) {
			$events[ $key ] = array(
				'on'       => $event['on'],
				'template' => $event['template'],
			);
		}
		return array(
			'telegram_enabled'    => 0,
			'telegram_token'      => '',
			'telegram_chat'       => '',
			'max_enabled'         => 0,
			'max_token'           => '',
			'max_target'          => 'chat',
			'max_recipient'       => '',
			'delivery'            => 'background',
			'events'              => $events,
			'delete_on_uninstall' => 0,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = self::defaults();
		$merged   = wp_parse_args( $saved, $defaults );
		$events   = is_array( $merged['events'] ) ? $merged['events'] : array();
		foreach ( $defaults['events'] as $key => $event ) {
			$merged['events'][ $key ] = wp_parse_args( isset( $events[ $key ] ) && is_array( $events[ $key ] ) ? $events[ $key ] : array(), $event );
		}
		return $merged;
	}

	/**
	 * Masks a secret for display: only the first and the last 4 characters are shown.
	 *
	 * @param string $secret Secret value.
	 * @return string
	 */
	public static function mask( $secret ) {
		$secret = (string) $secret;
		if ( '' === $secret ) {
			return '';
		}
		if ( strlen( $secret ) <= 12 ) {
			return str_repeat( '•', 8 );
		}
		return substr( $secret, 0, 4 ) . str_repeat( '•', 8 ) . substr( $secret, -4 );
	}

	/**
	 * Cleans a bot token: only characters that can appear in Telegram and MAX tokens.
	 *
	 * @param string $token Raw token.
	 * @return string
	 */
	public static function clean_token( $token ) {
		return (string) preg_replace( '/[^A-Za-z0-9:_\-.]/', '', trim( (string) $token ) );
	}

	/**
	 * Sanitize callback for register_setting(). Missing fields keep their stored values,
	 * so each admin tab can save only its own fields. Empty token fields keep the stored token.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::get();
		$tab   = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';

		if ( 'channels' === $tab ) {
			foreach ( array( 'telegram_enabled', 'max_enabled', 'delete_on_uninstall' ) as $key ) {
				$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			}
		}

		foreach ( array( 'telegram', 'max' ) as $channel ) {
			$key = $channel . '_token';
			if ( ! empty( $input[ $key . '_clear' ] ) ) {
				$out[ $key ] = '';
			} elseif ( isset( $input[ $key ] ) && '' !== trim( (string) $input[ $key ] ) ) {
				$out[ $key ] = self::clean_token( $input[ $key ] );
			}
		}
		if ( '' !== $out['telegram_token'] && ! preg_match( '/^\d{5,}:[A-Za-z0-9_\-]{20,}$/', $out['telegram_token'] ) ) {
			self::error( 'telegram_token', __( 'The Telegram bot token looks wrong. It should look like 123456789:AAE…', 'pingtrix' ) );
		}

		if ( isset( $input['telegram_chat'] ) ) {
			$chat = preg_replace( '/\s+/', '', (string) $input['telegram_chat'] );
			if ( '' === $chat || preg_match( '/^(-?\d{1,20}|@[A-Za-z][A-Za-z0-9_]{3,31})$/', $chat ) ) {
				$out['telegram_chat'] = $chat;
			} else {
				self::error( 'telegram_chat', __( 'Telegram chat ID must be a number (for example, -1001234567890) or a public channel name like @mychannel. The previous value is kept.', 'pingtrix' ) );
			}
		}

		if ( isset( $input['max_target'] ) && in_array( $input['max_target'], array( 'chat', 'user' ), true ) ) {
			$out['max_target'] = $input['max_target'];
		}
		if ( isset( $input['max_recipient'] ) ) {
			$recipient = preg_replace( '/\s+/', '', (string) $input['max_recipient'] );
			if ( '' === $recipient || preg_match( '/^-?\d{1,20}$/', $recipient ) ) {
				$out['max_recipient'] = $recipient;
			} else {
				self::error( 'max_recipient', __( 'MAX chat or user ID must be a number. The previous value is kept.', 'pingtrix' ) );
			}
		}

		if ( isset( $input['delivery'] ) && in_array( $input['delivery'], array( 'background', 'instant' ), true ) ) {
			$out['delivery'] = $input['delivery'];
		}

		if ( 'events' === $tab ) {
			$raw = isset( $input['events'] ) && is_array( $input['events'] ) ? $input['events'] : array();
			foreach ( array_keys( $out['events'] ) as $key ) {
				$event = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();

				$out['events'][ $key ]['on'] = empty( $event['on'] ) ? 0 : 1;
				if ( isset( $event['template'] ) ) {
					$template = sanitize_textarea_field( (string) $event['template'] );
					$template = function_exists( 'mb_substr' ) ? mb_substr( $template, 0, self::TEMPLATE_MAX ) : substr( $template, 0, self::TEMPLATE_MAX );
					// An empty template falls back to the default one.
					$out['events'][ $key ]['template'] = '' === trim( $template ) ? self::defaults()['events'][ $key ]['template'] : $template;
				}
			}
		}

		unset( $out['_tab'] );
		return $out;
	}

	/**
	 * Adds a settings error when the Settings API is loaded.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 */
	private static function error( $code, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, 'pingtrix_' . $code, $message );
		}
	}
}
