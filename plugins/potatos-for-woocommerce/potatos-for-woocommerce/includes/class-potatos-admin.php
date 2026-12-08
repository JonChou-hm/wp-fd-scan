<?php
/**
 * The WooCommerce, PotatOS screen: plain forms posting to admin-post.php, and the admin notices.
 *
 * @package PotatOS_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Potatos_Admin {

	const PAGE = 'potatos';

	/** Register the screen, handlers and notices. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( POTATOS_WC_FILE ), array( __CLASS__, 'action_links' ) );
		foreach ( array( 'save_key', 'test', 'remove_key', 'save_orders', 'clear_problems', 'import_start', 'import_stop', 'save_chat', 'save_advanced' ) as $action ) {
			add_action( 'admin_post_potatos_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/** Add the submenu under WooCommerce. */
	public static function menu() {
		add_submenu_page( 'woocommerce', 'PotatOS', 'PotatOS', 'manage_woocommerce', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'potatos-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/** @return string */
	private static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/** Every handler starts here: permission (the nonce is checked right after, in the handler itself). */
	private static function guard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'potatos-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Back to the screen with a message code.
	 *
	 * @param string $code Message code.
	 */
	private static function back( $code ) {
		wp_safe_redirect( add_query_arg( 'potatos_msg', $code, self::url() ) );
		exit;
	}

	/**
	 * Test a key with GET /me and save what came back.
	 *
	 * @param string $key Key.
	 * @return string Message code.
	 */
	private static function connect( $key ) {
		$res = Potatos_Client::me( $key );
		if ( 200 === $res['status'] ) {
			$store  = isset( $res['body']['store'] ) && is_array( $res['body']['store'] ) ? $res['body']['store'] : array();
			$scopes = isset( $res['body']['key']['scopes'] ) && is_array( $res['body']['key']['scopes'] ) ? $res['body']['key']['scopes'] : array();
			Potatos_Settings::set_store(
				array(
					'name'       => isset( $store['name'] ) ? (string) $store['name'] : '',
					'slug'       => isset( $store['slug'] ) ? (string) $store['slug'] : '',
					'currency'   => isset( $store['currency'] ) ? strtoupper( (string) $store['currency'] ) : '',
					'scopes'     => $scopes,
					'checked_at' => time(),
				)
			);
			Potatos_Settings::set_state( 'ok' );
			Potatos_Settings::clear_blocked();
			if ( ! in_array( 'orders.write', $scopes, true ) ) {
				Potatos_Settings::block( 'orders' );
			}
			if ( ! in_array( 'customers.write', $scopes, true ) ) {
				Potatos_Settings::block( 'customers' );
			}
			if ( false === get_option( 'potatos_sync_enabled', false ) ) {
				Potatos_Settings::set_sync_enabled( true );
			}
			return 'key_ok';
		}
		if ( 401 === $res['status'] ) {
			Potatos_Settings::set_state( 'invalid_key' );
			return 'key_refused';
		}
		if ( 403 === $res['status'] ) {
			Potatos_Settings::set_state( 'store_unavailable' );
			return 'store_unavailable';
		}
		return 'unreachable';
	}

	/** Save the key and test it. */
	public static function handle_save_key() {
		self::guard();
		check_admin_referer( 'potatos_admin' );
		$key = isset( $_POST['potatos_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['potatos_api_key'] ) ) ) : '';
		if ( ! Potatos_Settings::valid_key( $key ) ) {
			self::back( 'key_format' );
		}
		Potatos_Settings::set_api_key( $key );
		self::back( self::connect( $key ) );
	}

	/** Test the saved key again. */
	public static function handle_test() {
		self::guard();
		check_admin_referer( 'potatos_admin' );
		$key = Potatos_Settings::api_key();
		self::back( '' === $key ? 'no_key' : self::connect( $key ) );
	}

	/** Forget the key and everything learned with it. */
	public static function handle_remove_key() {
		self::guard();
		check_admin_referer( 'potatos_admin' );
		self::forget_key();
		self::back( 'key_removed' );
	}

	/** Drop the saved key, what it learned and every scheduled job. */
	private static function forget_key() {
		Potatos_Settings::set_api_key( '' );
		Potatos_Settings::set_state( '' );
		Potatos_Settings::set_store( array() );
		Potatos_Settings::clear_blocked();
		Potatos_Sync::end_import( true );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'potatos' );
		}
	}

	/** Orders on or off. */
	public static function handle_save_orders() {
		self::guard();
		check_admin_referer( 'potatos_admin' );
		Potatos_Settings::set_sync_enabled( ! empty( $_POST['potatos_sync_enabled'] ) );
		self::back( 'saved' );
	}

	/** Empty the problems list. */
	public static function handle_clear_problems() {
		self::guard();
		check_admin_referer( 'potatos_admin' );
		Potatos_Settings::clear_problems();
		self::back( 'problems_cleared' );
	}

	/** Start the past-orders import. */
	public static function handle_import_start() {
		self::guard();
		check_admin_referer( 'potatos_admin' );
		$months = isset( $_POST['potatos_months'] ) ? (int) $_POST['potatos_months'] : 3;
		if ( ! in_array( $months, array( 0, 3, 6, 12 ), true ) ) {
			$months = 3;
		}
		self::back( Potatos_Sync::start_import( $months ) ? 'import_started' : 'import_cannot' );
	}

	/** Stop the import. */
	public static function handle_import_stop() {
		self::guard();
		check_admin_referer( 'potatos_admin' );
		Potatos_Sync::end_import( true );
		self::back( 'import_stopped' );
	}

	/** Chat key and switch. */
	public static function handle_save_chat() {
		self::guard();
		check_admin_referer( 'potatos_admin' );
		$key = isset( $_POST['potatos_chat_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['potatos_chat_key'] ) ) ) : '';
		if ( '' !== $key && ! Potatos_Settings::valid_chat_key( $key ) ) {
			self::back( 'chat_key_format' );
		}
		Potatos_Settings::set_chat_key( $key );
		Potatos_Settings::set_chat_enabled( '' !== $key && ! empty( $_POST['potatos_chat_enabled'] ) );
		self::back( 'saved' );
	}

	/** PotatOS address. */
	public static function handle_save_advanced() {
		self::guard();
		check_admin_referer( 'potatos_admin' );
		$raw     = isset( $_POST['potatos_address'] ) ? esc_url_raw( wp_unslash( $_POST['potatos_address'] ) ) : '';
		$address = '' === trim( $raw ) ? Potatos_Settings::DEFAULT_ADDRESS : Potatos_Settings::clean_address( $raw );
		if ( '' === $address ) {
			self::back( 'address_bad' );
		}
		if ( $address === Potatos_Settings::address() ) {
			self::back( 'saved' );
		}
		// The key only ever goes to the address it was tested with: a new address needs the key pasted again.
		$had_key = '' !== Potatos_Settings::api_key();
		self::forget_key();
		Potatos_Settings::set_address( $address );
		self::back( $had_key ? 'address_saved_key_removed' : 'saved' );
	}

	/**
	 * Message code to [type, text].
	 *
	 * @param string $code Code.
	 * @return array|null
	 */
	private static function message( $code ) {
		$map = array(
			'saved'             => array( 'success', __( 'Saved.', 'potatos-for-woocommerce' ) ),
			'key_ok'            => array( 'success', __( 'The key works.', 'potatos-for-woocommerce' ) ),
			'key_format'        => array( 'error', __( 'That does not look like a PotatOS API key. It starts with ptk_ and has 44 characters.', 'potatos-for-woocommerce' ) ),
			'key_refused'       => array( 'error', __( 'PotatOS refused the key. Check that you copied all of it and that it was not revoked.', 'potatos-for-woocommerce' ) ),
			'store_unavailable' => array( 'error', __( 'This PotatOS store is not available right now (suspended or closed).', 'potatos-for-woocommerce' ) ),
			'unreachable'       => array( 'error', __( 'Could not reach PotatOS. Check the address under Advanced and try again.', 'potatos-for-woocommerce' ) ),
			'no_key'            => array( 'error', __( 'Save an API key first.', 'potatos-for-woocommerce' ) ),
			'key_removed'       => array( 'success', __( 'The key was removed. Nothing is sent to PotatOS now.', 'potatos-for-woocommerce' ) ),
			'problems_cleared'  => array( 'success', __( 'The list was cleared.', 'potatos-for-woocommerce' ) ),
			'import_started'    => array( 'success', __( 'Sending past orders has started. It runs in the background.', 'potatos-for-woocommerce' ) ),
			'import_cannot'     => array( 'error', __( 'Connect a working key and turn on order sending first.', 'potatos-for-woocommerce' ) ),
			'import_stopped'    => array( 'success', __( 'Sending past orders was stopped.', 'potatos-for-woocommerce' ) ),
			'chat_key_format'   => array( 'error', __( 'That does not look like a chat key. It starts with pck_ and has 24 characters.', 'potatos-for-woocommerce' ) ),
			'address_bad'       => array( 'error', __( 'That address is not allowed. Use an https:// address.', 'potatos-for-woocommerce' ) ),
			'address_saved_key_removed' => array( 'warning', __( 'The address was saved. The API key was removed: paste it again to send to the new address.', 'potatos-for-woocommerce' ) ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : null;
	}

	/**
	 * Whether the current admin screen may show PotatOS warnings: the Dashboard, Plugins and WooCommerce
	 * screens (orders, settings, this plugin's own screen), never the rest of wp-admin.
	 *
	 * @return bool
	 */
	private static function on_notice_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( in_array( $screen->id, array( 'dashboard', 'plugins', 'edit-shop_order', 'shop_order' ), true ) ) {
			return true;
		}
		return 0 === strpos( $screen->id, 'woocommerce_page_' );
	}

	/** Notices for people who manage the shop, on the Dashboard, Plugins and WooCommerce screens only. */
	public static function notices() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::on_notice_screen() ) {
			return;
		}
		$state = Potatos_Settings::state();
		if ( 'invalid_key' === $state ) {
			self::notice( 'error', __( 'PotatOS refused the key, so orders are not being sent. Enter a new key under WooCommerce, PotatOS.', 'potatos-for-woocommerce' ) );
		} elseif ( 'store_unavailable' === $state ) {
			self::notice( 'error', __( 'Your PotatOS store is not available (suspended or closed), so orders are not being sent.', 'potatos-for-woocommerce' ) );
		}
		if ( 'ok' === $state ) {
			$blocked = Potatos_Settings::blocked();
			if ( ! empty( $blocked['orders'] ) ) {
				self::notice( 'warning', __( 'This key cannot send orders: make a key with both boxes ticked.', 'potatos-for-woocommerce' ) );
			}
			if ( ! empty( $blocked['customers'] ) ) {
				self::notice( 'warning', __( 'This key cannot send customers: make a key with both boxes ticked.', 'potatos-for-woocommerce' ) );
			}
		}
	}

	/**
	 * Print one notice.
	 *
	 * @param string $type error, warning, success.
	 * @param string $text Text.
	 */
	private static function notice( $type, $text ) {
		echo '<div class="notice notice-' . esc_attr( $type ) . '"><p><strong>PotatOS:</strong> ' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Form head: action and nonce.
	 *
	 * @param string $action Handler suffix.
	 */
	private static function form_open( $action ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px">';
		echo '<input type="hidden" name="action" value="potatos_' . esc_attr( $action ) . '" />';
		wp_nonce_field( 'potatos_admin' );
	}

	/**
	 * A time in the site's zone.
	 *
	 * @param int $ts Unix time.
	 * @return string
	 */
	private static function when( $ts ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ts );
	}

	/** Draw the screen. */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$state = Potatos_Settings::state();
		$store = Potatos_Settings::store();
		$key   = Potatos_Settings::api_key();
		$job   = Potatos_Settings::import_job();

		echo '<div class="wrap"><h1>' . esc_html__( 'PotatOS', 'potatos-for-woocommerce' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message code only, looked up in a fixed list.
		$msg = isset( $_GET['potatos_msg'] ) ? self::message( sanitize_key( wp_unslash( $_GET['potatos_msg'] ) ) ) : null;
		if ( $msg ) {
			echo '<div class="notice notice-' . esc_attr( $msg[0] ) . ' is-dismissible"><p>' . esc_html( $msg[1] ) . '</p></div>';
		}

		// 1. Connect.
		echo '<h2>' . esc_html__( 'Connect', 'potatos-for-woocommerce' ) . '</h2>';
		self::form_open( 'save_key' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="potatos_api_key">' . esc_html__( 'API key', 'potatos-for-woocommerce' ) . '</label></th><td>';
		echo '<input type="password" id="potatos_api_key" name="potatos_api_key" class="regular-text" autocomplete="off" placeholder="' . esc_attr( '' !== $key ? Potatos_Settings::key_prefix() : 'ptk_…' ) . '" />';
		echo '<p class="description">' . esc_html__( 'Make a key in PotatOS: Manage → Your website. Tick both boxes.', 'potatos-for-woocommerce' ) . '</p>';
		if ( '' !== $key ) {
			echo '<p class="description">' . esc_html(
				/* translators: %s: the first characters of the saved key */
				sprintf( __( 'Saved key: %s', 'potatos-for-woocommerce' ), Potatos_Settings::key_prefix() )
			) . '</p>';
		}
		echo '</td></tr></table>';
		submit_button( __( 'Save and test', 'potatos-for-woocommerce' ), 'primary', 'submit', false );
		echo '</form>';
		if ( '' !== $key ) {
			self::form_open( 'test' );
			submit_button( __( 'Test again', 'potatos-for-woocommerce' ), 'secondary', 'submit', false );
			echo '</form>';
			self::form_open( 'remove_key' );
			submit_button( __( 'Remove key', 'potatos-for-woocommerce' ), 'delete', 'submit', false );
			echo '</form>';
		}
		if ( 'ok' === $state && ! empty( $store['name'] ) ) {
			echo '<p><strong>' . esc_html(
				/* translators: 1: the PotatOS store name, 2: its currency */
				sprintf( __( 'Connected to %1$s (%2$s)', 'potatos-for-woocommerce' ), $store['name'], $store['currency'] )
			) . '</strong></p>';
			if ( ! empty( $store['currency'] ) && strtoupper( get_woocommerce_currency() ) !== $store['currency'] ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html(
					/* translators: 1: the shop currency, 2: the PotatOS store currency */
					sprintf( __( 'Your shop sells in %1$s but the PotatOS store sells in %2$s: PotatOS refuses orders in another currency.', 'potatos-for-woocommerce' ), strtoupper( get_woocommerce_currency() ), $store['currency'] )
				) . '</p></div>';
			}
		}

		// 2. Orders.
		echo '<h2>' . esc_html__( 'Orders', 'potatos-for-woocommerce' ) . '</h2>';
		self::form_open( 'save_orders' );
		echo '<label><input type="checkbox" name="potatos_sync_enabled" value="1" ' . checked( Potatos_Settings::sync_enabled(), true, false ) . ' /> ' . esc_html__( 'Send new and changed orders to PotatOS', 'potatos-for-woocommerce' ) . '</label> ';
		submit_button( __( 'Save', 'potatos-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';
		$last = Potatos_Settings::last_sent();
		echo '<p>' . esc_html(
			/* translators: %s: date and time, or "never" */
			sprintf( __( 'Last sent: %s', 'potatos-for-woocommerce' ), $last ? self::when( $last ) : __( 'never', 'potatos-for-woocommerce' ) )
		) . '</p>';
		$problems = Potatos_Settings::problems();
		if ( $problems ) {
			echo '<h3>' . esc_html__( 'Problems', 'potatos-for-woocommerce' ) . '</h3><table class="widefat striped"><thead><tr><th>' . esc_html__( 'When', 'potatos-for-woocommerce' ) . '</th><th>' . esc_html__( 'Order or customer', 'potatos-for-woocommerce' ) . '</th><th>' . esc_html__( 'What happened', 'potatos-for-woocommerce' ) . '</th></tr></thead><tbody>';
			foreach ( $problems as $p ) {
				echo '<tr><td>' . esc_html( self::when( $p['time'] ) ) . '</td><td>' . esc_html( $p['what'] ) . '</td><td>' . esc_html( Potatos_Sync::describe( $p['code'], $p['message'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			self::form_open( 'clear_problems' );
			submit_button( __( 'Clear', 'potatos-for-woocommerce' ), 'secondary', 'submit', false );
			echo '</form>';
		}

		// 3. Past orders.
		echo '<h2>' . esc_html__( 'Past orders', 'potatos-for-woocommerce' ) . '</h2>';
		$running = $job && empty( $job['done_at'] );
		if ( $running ) {
			echo '<p>' . esc_html(
				/* translators: 1: orders sent, 2: total orders, 3: orders skipped */
				sprintf( __( 'Sent %1$d of %2$d · %3$d skipped', 'potatos-for-woocommerce' ), $job['sent'], $job['total'], $job['skipped'] )
			) . '</p>';
			self::form_open( 'import_stop' );
			submit_button( __( 'Stop', 'potatos-for-woocommerce' ), 'secondary', 'submit', false );
			echo '</form>';
		} else {
			if ( $job ) {
				$text = ! empty( $job['stopped'] )
					/* translators: 1: orders sent, 2: total orders, 3: orders skipped */
					? __( 'Stopped. Sent %1$d of %2$d · %3$d skipped', 'potatos-for-woocommerce' )
					/* translators: 1: orders sent, 2: total orders, 3: orders skipped */
					: __( 'Done. Sent %1$d of %2$d · %3$d skipped', 'potatos-for-woocommerce' );
				echo '<p>' . esc_html( sprintf( $text, $job['sent'], $job['total'], $job['skipped'] ) );
				if ( isset( $job['error'] ) && 'unreachable' === $job['error'] ) {
					echo ' · ' . esc_html( Potatos_Sync::describe( 'gave_up', '' ) );
				}
				if ( ! empty( $job['failed'] ) ) {
					echo ' · ' . esc_html(
						/* translators: %d: number of orders PotatOS refused */
						sprintf( __( '%d refused', 'potatos-for-woocommerce' ), $job['failed'] )
					);
				}
				echo '</p>';
			}
			echo '<p class="description">' . esc_html__( 'Without this, only orders from now on are sent.', 'potatos-for-woocommerce' ) . '</p>';
			self::form_open( 'import_start' );
			echo '<select name="potatos_months">';
			foreach ( array(
				3  => __( 'Last 3 months', 'potatos-for-woocommerce' ),
				6  => __( 'Last 6 months', 'potatos-for-woocommerce' ),
				12 => __( 'Last 12 months', 'potatos-for-woocommerce' ),
				0  => __( 'All orders', 'potatos-for-woocommerce' ),
			) as $value => $label ) {
				echo '<option value="' . esc_attr( (string) $value ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select> ';
			submit_button( __( 'Send past orders', 'potatos-for-woocommerce' ), 'secondary', 'submit', false );
			echo '</form>';
		}

		// 4. Website chat.
		echo '<h2>' . esc_html__( 'Website chat', 'potatos-for-woocommerce' ) . '</h2>';
		self::form_open( 'save_chat' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="potatos_chat_key">' . esc_html__( 'Chat key', 'potatos-for-woocommerce' ) . '</label></th><td>';
		echo '<input type="text" id="potatos_chat_key" name="potatos_chat_key" class="regular-text" value="' . esc_attr( Potatos_Settings::chat_key() ) . '" placeholder="pck_…" autocomplete="off" />';
		echo '<p class="description">' . esc_html(
			/* translators: %s: this website's domain */
			sprintf( __( 'Find the key in PotatOS: Inbox → Channels and settings → Website chat. Add this website\'s domain (%s) there too, or the chat stays hidden.', 'potatos-for-woocommerce' ), (string) wp_parse_url( home_url(), PHP_URL_HOST ) )
		) . '</p></td></tr><tr><th scope="row">' . esc_html__( 'Show the chat', 'potatos-for-woocommerce' ) . '</th><td>';
		echo '<label><input type="checkbox" name="potatos_chat_enabled" value="1" ' . checked( Potatos_Settings::chat_enabled(), true, false ) . ' /> ' . esc_html__( 'Show the chat on my website', 'potatos-for-woocommerce' ) . '</label>';
		echo '</td></tr></table>';
		submit_button( __( 'Save', 'potatos-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';

		// 5. Advanced.
		echo '<h2>' . esc_html__( 'Advanced', 'potatos-for-woocommerce' ) . '</h2>';
		self::form_open( 'save_advanced' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="potatos_address">' . esc_html__( 'PotatOS address', 'potatos-for-woocommerce' ) . '</label></th><td>';
		echo '<input type="text" id="potatos_address" name="potatos_address" class="regular-text" value="' . esc_attr( Potatos_Settings::address() ) . '" />';
		echo '<p class="description">' . esc_html__( 'Leave as it is unless PotatOS support tells you to change it.', 'potatos-for-woocommerce' ) . '</p>';
		echo '</td></tr></table>';
		submit_button( __( 'Save', 'potatos-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}
}
