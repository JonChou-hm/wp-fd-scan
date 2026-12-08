<?php
/**
 * Settings registry: single option, grouped keys, typed sanitisation.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Settings
 */
class Modir20_SC_Settings {

	/**
	 * Option name holding every setting group.
	 */
	const OPTION = 'm20sc_settings';

	/**
	 * In-request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings for every group.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array(
			'general'    => array(
				'enabled'                     => 1,
				'language'                    => 'auto',
				'capability'                  => 'manage_options',
				'retention_days'              => 180,
				'delete_data_on_uninstall'    => 0,
				'max_message_length'          => 1500,
				'rate_messages_per_minute'    => 8,
				'rate_conversations_per_hour' => 6,
			),
			'appearance' => array(
				'title'           => 'پشتیبانی مدیر ۲۰',
				'subtitle'        => 'تیم پشتیبانی، آنلاین',
				'welcome_message' => 'سلام 👋 به پشتیبانی مدیر ۲۰ خوش آمدید. پیام خود را بنویسید؛ در اولین فرصت پاسخ می‌دهیم.',
				'placeholder'     => 'پیام خود را بنویسید…',
				'position'        => 'right',
				'primary_color'   => '#111827',
				'accent_color'    => '#0f766e',
				'radius'          => 18,
				'launcher_label'  => 'گفتگو با پشتیبانی',
				'show_branding'   => 1,
				'theme'           => 'classic',
				'automsg_enabled' => 1,
				'automsg_delay'   => 8,
				'automsg_sound'   => 1,
				'automsg_text'    => 'سلام 👋 سؤالی دارید؟ همین‌جا بپرسید؛ کارشناسان ما در اولین فرصت پاسخ می‌دهند.',
				'faq_enabled'     => 1,
				'faq_items'       => "ساعات پاسخ‌گویی چه زمانی است؟ | شنبه تا چهارشنبه، ۹ تا ۱۷.\nپیگیری سفارش چگونه انجام می‌شود؟ | شماره سفارش را در پیام بنویسید تا وضعیت ارسال را بررسی کنیم.\nچطور با کارشناس صحبت کنم؟ | فرم زیر را کامل کنید و پیام بفرستید؛ کارشناس به همین گفتگو پاسخ می‌دهد.",
				'offline_note'    => 'در حال حاضر خارج از ساعت کاری هستیم؛ پیام بگذارید، در اولین فرصت پاسخ می‌دهیم.',
			),
			'display'    => array(
				'mode'          => 'all',
				'post_types'    => array( 'page', 'post', 'product' ),
				'include_ids'   => '',
				'exclude_ids'   => '',
				'include_paths' => '',
				'exclude_paths' => 'wp-admin*' . "\n" . 'cart*' . "\n" . 'checkout*' . "\n" . 'my-account*',
			),
			'email'      => array(
				'enabled'                => 1,
				'recipients'             => '',
				'subject'                => 'گفتگوی جدید در {site_name} – {conversation_id}',
				'from_name'              => '',
				'from_email'             => '',
				'unanswered_enabled'     => 0,
				'unanswered_after_hours' => 6,
			),
			'bale'       => array(
				'enabled'       => 0,
				'token_enc'     => '',
				'token_last4'   => '',
				'chat_id'       => '',
				'allowed_users' => '',
				'notify_new'    => 1,
				'notify_every'  => 1,
				'mode'          => 'cron',
				'webhook_secret'=> '',
				'poll_offset'   => 0,
				'last_poll_at'  => '',
				'last_error'    => '',
			),
		);

		/**
		 * Filter the default settings.
		 *
		 * @param array $defaults Default settings.
		 */
		return apply_filters( 'm20sc_default_settings', $defaults );
	}

	/**
	 * Type map used by the sanitiser: group => key => type.
	 *
	 * @return array
	 */
	private static function types() {
		return array(
			'general'    => array(
				'enabled'                     => 'bool',
				'language'                    => 'enum:auto,fa,en',
				'capability'                  => 'capability',
				'retention_days'              => 'int',
				'delete_data_on_uninstall'    => 'bool',
				'max_message_length'          => 'int',
				'rate_messages_per_minute'    => 'int',
				'rate_conversations_per_hour' => 'int',
			),
			'appearance' => array(
				'title'           => 'text',
				'subtitle'        => 'text',
				'welcome_message' => 'textarea',
				'placeholder'     => 'text',
				'position'        => 'enum:right,left',
				'primary_color'   => 'color',
				'accent_color'    => 'color',
				'radius'          => 'int',
				'launcher_label'  => 'text',
				'show_branding'   => 'bool',
				'theme'           => 'enum:classic,glass,midnight,paper',
				'automsg_enabled' => 'bool',
				'automsg_delay'   => 'int',
				'automsg_sound'   => 'bool',
				'automsg_text'    => 'textarea',
				'faq_enabled'     => 'bool',
				'faq_items'       => 'textarea',
				'offline_note'    => 'textarea',
			),
			'display'    => array(
				'mode'          => 'enum:all,include,exclude',
				'post_types'    => 'post_types',
				'include_ids'   => 'ids',
				'exclude_ids'   => 'ids',
				'include_paths' => 'paths',
				'exclude_paths' => 'paths',
			),
			'email'      => array(
				'enabled'                => 'bool',
				'recipients'             => 'email_list',
				'subject'                => 'text',
				'from_name'              => 'text',
				'from_email'             => 'email',
				'unanswered_enabled'     => 'bool',
				'unanswered_after_hours' => 'int',
			),
			'bale'       => array(
				'enabled'        => 'bool',
				'token_enc'      => 'raw',
				'token_last4'    => 'text',
				'chat_id'        => 'text',
				'allowed_users'  => 'text',
				'notify_new'     => 'bool',
				'notify_every'   => 'bool',
				'mode'           => 'enum:cron,webhook',
				'webhook_secret' => 'raw',
				'poll_offset'    => 'int',
				'last_poll_at'   => 'text',
				'last_error'     => 'textarea',
			),
		);
	}

	/**
	 * All settings, merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored = get_option( self::OPTION, array() );
			if ( ! is_array( $stored ) ) {
				$stored = array();
			}
			$defaults    = self::defaults();
			$merged      = array();
			foreach ( $defaults as $group => $keys ) {
				$merged[ $group ] = wp_parse_args(
					isset( $stored[ $group ] ) && is_array( $stored[ $group ] ) ? $stored[ $group ] : array(),
					$keys
				);
			}
			self::$cache = $merged;
		}
		return self::$cache;
	}

	/**
	 * Get a setting value.
	 *
	 * @param string $group   Group name.
	 * @param string $key     Key name.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $group, $key = null, $default = null ) {
		$all = self::all();
		if ( null === $key ) {
			return isset( $all[ $group ] ) ? $all[ $group ] : $default;
		}
		if ( isset( $all[ $group ][ $key ] ) ) {
			return $all[ $group ][ $key ];
		}
		return $default;
	}

	/**
	 * Whether the chat is enabled globally.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) self::get( 'general', 'enabled' );
	}

	/**
	 * Update one group of settings from raw input.
	 *
	 * @param string $group Group name.
	 * @param array  $input Raw (already unslashed) input.
	 * @return array Sanitised values written.
	 */
	public static function update_group( $group, $input ) {
		$types    = self::types();
		$defaults = self::defaults();
		if ( ! isset( $types[ $group ] ) ) {
			return array();
		}

		$all     = self::all();
		$current = isset( $all[ $group ] ) ? $all[ $group ] : array();
		$clean   = array();

		foreach ( $types[ $group ] as $key => $type ) {
			if ( ! array_key_exists( $key, $input ) ) {
				// Checkboxes arrive only when checked: keep stored value when the key is absent.
				if ( 'bool' === $type ) {
					$clean[ $key ] = 0;
				}
				continue;
			}
			$clean[ $key ] = self::sanitize_value( $type, $input[ $key ] );
		}

		$all[ $group ] = array_merge( $defaults[ $group ], $current, $clean );
		self::$cache   = null;
		update_option( self::OPTION, $all, true );

		return $clean;
	}

	/**
	 * Persist a single value directly (used by migrations and internal state).
	 *
	 * @param string $group Group.
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public static function set( $group, $key, $value ) {
		$all                   = self::all();
		$all[ $group ][ $key ] = $value;
		self::$cache           = null;
		update_option( self::OPTION, $all, true );
	}

	/**
	 * Sanitise one value by declared type.
	 *
	 * @param string $type  Type identifier.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	private static function sanitize_value( $type, $value ) {
		if ( 0 === strpos( $type, 'enum:' ) ) {
			$allowed = explode( ',', substr( $type, 5 ) );
			$value   = sanitize_key( (string) $value );
			return in_array( $value, $allowed, true ) ? $value : $allowed[0];
		}

		switch ( $type ) {
			case 'bool':
				return ( '1' === (string) $value || true === $value || 'on' === $value ) ? 1 : 0;
			case 'int':
				return (int) $value;
			case 'color':
				$color = sanitize_hex_color( (string) $value );
				return $color ? $color : '#111827';
			case 'email':
				$email = sanitize_email( (string) $value );
				return is_email( $email ) ? $email : '';
			case 'email_list':
				return self::sanitize_email_list( $value );
			case 'ids':
				return self::sanitize_id_list( $value );
			case 'post_types':
				return self::sanitize_post_types( $value );
			case 'paths':
				return self::sanitize_paths( $value );
			case 'capability':
				$cap = sanitize_key( (string) $value );
				return $cap ? $cap : 'manage_options';
			case 'raw':
				return is_string( $value ) ? preg_replace( '/[^A-Za-z0-9+\/=:_-]/', '', $value ) : '';
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'text':
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Sanitise a comma separated list of e-mail addresses.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_email_list( $value ) {
		$parts = is_array( $value ) ? $value : preg_split( '/[,;\s]+/', (string) $value );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$email = sanitize_email( trim( $part ) );
			if ( $email && is_email( $email ) && ! in_array( $email, $out, true ) ) {
				$out[] = $email;
			}
		}
		return implode( ', ', $out );
	}

	/**
	 * Sanitise a list of post IDs into "1,2,3".
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_id_list( $value ) {
		$parts = is_array( $value ) ? $value : preg_split( '/[\s,;]+/', (string) $value );
		$ids   = array();
		foreach ( (array) $parts as $part ) {
			$id = absint( $part );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		$ids = array_values( array_unique( $ids ) );
		return implode( ',', $ids );
	}

	/**
	 * Sanitise a list of post type slugs.
	 *
	 * @param mixed $value Raw value.
	 * @return array
	 */
	public static function sanitize_post_types( $value ) {
		$parts = is_array( $value ) ? $value : preg_split( '/[\s,;]+/', (string) $value );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$slug = sanitize_key( $part );
			if ( $slug && post_type_exists( $slug ) ) {
				$out[] = $slug;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Sanitise newline separated path rules.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_paths( $value ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $value );
		$out   = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' === $line ) {
				continue;
			}
			// Only characters that can appear in a URL path plus the * wildcard.
			$line = preg_replace( '/[^A-Za-z0-9\x{0600}-\x{06FF}\-_.~\/%*]/u', '', $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return implode( "\n", array_unique( $out ) );
	}

	/**
	 * Write default settings on activation without clobbering existing values.
	 *
	 * @return void
	 */
	public static function install_defaults() {
		$stored = get_option( self::OPTION, null );
		$all    = self::defaults();

		if ( ! is_array( $stored ) ) {
			add_option( self::OPTION, $all, '', true );
			self::$cache = null;
		}
	}

	/**
	 * Delete every option owned by the plugin.
	 *
	 * @return void
	 */
	public static function delete_all() {
		delete_option( self::OPTION );
		delete_option( 'm20sc_db_version' );
		delete_option( 'm20sc_plugin_version' );
		delete_option( 'm20sc_setup_notice' );
	}
}
