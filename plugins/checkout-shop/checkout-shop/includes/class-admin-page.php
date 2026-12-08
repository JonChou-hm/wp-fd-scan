<?php

defined( 'ABSPATH' ) || exit;

class Checkout_Shop_Admin_Page {

	const ACTIVATION_OPTION = 'checkout_shop_activated';
	const SCREEN_ID         = 'woocommerce_page_checkout-shop';
	const STYLE_HANDLE      = 'checkout-shop-admin';
	const DISMISS_ACTION    = 'checkout_shop_dismiss_notice';

	const RETRY_RESULTS = array( 'key_refused', 'store_unreachable', 'attempt_expired', 'store_taken', 'unavailable' );

	const BLOCKING_RESULTS = array( 'site_mismatch', 'not_https', 'woocommerce_outdated' );

	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 61 );
		add_action( 'admin_notices', array( __CLASS__, 'activation_notice' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'dismiss_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_style' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CHECKOUT_SHOP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function register_without_woocommerce() {
		add_action( 'admin_notices', array( __CLASS__, 'woocommerce_missing_notice' ) );
	}

	public static function activate() {
		update_option( self::ACTIVATION_OPTION, 1, false );
	}

	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			'Check Out',
			'Check Out',
			Checkout_Shop_Connection::CAPABILITY,
			Checkout_Shop_Connection::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function enqueue_style( $hook_suffix ) {
		if ( self::SCREEN_ID !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( self::STYLE_HANDLE, plugins_url( 'assets/admin.css', CHECKOUT_SHOP_FILE ), array(), CHECKOUT_SHOP_VERSION );
	}

	public static function action_links( $links ) {
		if ( ! current_user_can( Checkout_Shop_Connection::CAPABILITY ) ) {
			return $links;
		}

		$own = array();

		if ( 'connected' !== Checkout_Shop_Connection::status() && null === Checkout_Shop_Connection::requirement_failure() ) {
			$own['checkout-shop-connect'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( Checkout_Shop_Connection::start_url() ),
				esc_html__( 'Connect', 'checkout-shop' )
			);
		}

		$own['checkout-shop-settings'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( Checkout_Shop_Connection::page_url() ),
			esc_html__( 'Settings', 'checkout-shop' )
		);

		return array_merge( $own, (array) $links );
	}

	public static function activation_notice() {
		if ( ! self::on_plugins_screen() ) {
			return;
		}

		if ( ! get_option( self::ACTIVATION_OPTION ) || ! current_user_can( Checkout_Shop_Connection::CAPABILITY ) ) {
			return;
		}

		if ( 'connected' === Checkout_Shop_Connection::status() ) {
			return;
		}

		printf(
			'<div class="notice notice-info is-dismissible"><p>%s</p><a class="notice-dismiss" style="text-decoration:none" href="%s"><span class="screen-reader-text">%s</span></a></div>',
			wp_kses(
				__( '<strong>Check Out:</strong> connect your store so curators\' sales reach the Check Out dashboard.', 'checkout-shop' ),
				array( 'strong' => array() )
			),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION ) ),
			esc_html__( 'Dismiss this notice.', 'checkout-shop' )
		);
	}

	public static function dismiss_notice() {
		if ( ! current_user_can( Checkout_Shop_Connection::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to dismiss this notice.', 'checkout-shop' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::DISMISS_ACTION );
		delete_option( self::ACTIVATION_OPTION );
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	public static function woocommerce_missing_notice() {
		if ( ! self::on_plugins_screen() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			wp_kses(
				__( '<strong>Check Out:</strong> activate WooCommerce to connect the store.', 'checkout-shop' ),
				array( 'strong' => array() )
			)
		);
	}

	private static function on_plugins_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return is_object( $screen ) && 'plugins' === $screen->id;
	}

	public static function view() {
		$version = Checkout_Shop_Connection::woocommerce_version();

		return array(
			'status'                => Checkout_Shop_Connection::status(),
			'connection'            => Checkout_Shop_Connection::connection(),
			'result'                => Checkout_Shop_Connection::take_result( get_current_user_id() ),
			'https_problem'         => Checkout_Shop_Connection::https_problem(),
			'site_port'             => Checkout_Shop_Connection::site_port(),
			'woocommerce_version'   => self::short_version( $version ),
			'woocommerce_supported' => Checkout_Shop_Connection::woocommerce_is_supported(),
			'site_domain'           => Checkout_Shop_Connection::site_domain(),
			'update_version'        => self::available_update(),
			'confirm_disconnect'    => Checkout_Shop_Connection::is_confirming_disconnect(),
		);
	}

	public static function render() {
		if ( ! current_user_can( Checkout_Shop_Connection::CAPABILITY ) ) {
			return;
		}

		echo self::markup( self::view() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public static function markup( $view ) {
		$html  = '<div class="wrap checkout-shop">';
		$html .= '<h1>Check Out</h1>';

		foreach ( self::banners( $view ) as $banner ) {
			$html .= sprintf(
				'<div class="notice notice-%s inline checkout-shop-banner"><p>%s</p></div>',
				esc_attr( $banner['type'] ),
				$banner['html']
			);
		}

		$html .= '<div class="checkout-shop-card">';
		$html .= sprintf(
			'<img class="checkout-shop-logo" src="%s" alt="Check Out" width="183" height="35">',
			esc_url( plugins_url( 'assets/checkout-logo.svg', CHECKOUT_SHOP_FILE ) )
		);

		if ( 'connected' === $view['status'] ) {
			$html .= self::connected_markup( $view );
		} elseif ( 'access_lost' === $view['status'] ) {
			$html .= self::access_lost_markup( $view );
		} else {
			$html .= self::not_connected_markup( $view );
		}

		$html .= '</div>';

		if ( 'connected' === $view['status'] && ! empty( $view['confirm_disconnect'] ) ) {
			$html .= self::disconnect_modal_markup();
		}

		$html .= '</div>';

		return $html;
	}

	public static function banners( $view ) {
		$banners = array();
		$result  = is_array( $view['result'] ) ? $view['result'] : array( 'code' => '' );
		$code    = $result['code'];

		if ( 'connected' === $view['status'] ) {
			if ( null !== $view['update_version'] ) {
				$banners[] = self::banner(
					'info',
					sprintf(
						/* translators: %s: version number of the new plugin release. */
						__( '<strong>There is a new version of Check Out, %s.</strong> Update it in Plugins. Sales keep arriving meanwhile.', 'checkout-shop' ),
						esc_html( $view['update_version'] )
					)
				);
			}

			return $banners;
		}

		if ( 'scheme' === $view['https_problem'] || ( null === $view['https_problem'] && 'not_https' === $code ) ) {
			$banners[] = self::banner(
				'error',
				__( '<strong>The site needs https to connect.</strong> Turn on https at the site\'s hosting and open this page again.', 'checkout-shop' )
			);
		} elseif ( 'port' === $view['https_problem'] ) {
			$banners[] = self::banner(
				'error',
				__( '<strong>The site needs to open on https without a port in the address to connect.</strong> Take the port out of the site address in Settings › General, or ask the hosting, and open this page again.', 'checkout-shop' )
			);
		} elseif ( ! $view['woocommerce_supported'] || 'woocommerce_outdated' === $code ) {
			$banners[] = self::banner(
				'error',
				sprintf(
					/* translators: 1: minimum WooCommerce version, 2: WooCommerce version installed on the site. */
					__( '<strong>The plugin requires WooCommerce %1$s or newer.</strong> This site has WooCommerce %2$s. Update WooCommerce in Plugins and open this page again.', 'checkout-shop' ),
					CHECKOUT_SHOP_MIN_WOOCOMMERCE,
					esc_html( $view['woocommerce_version'] )
				)
			);
		}

		if ( 'site_mismatch' === $code ) {
			$banners[] = self::banner( 'error', self::site_mismatch_message( $view['site_domain'], $result ) );
		} elseif ( 'key_refused' === $code || 'store_unreachable' === $code ) {
			$banners[] = self::banner(
				'error',
				__( '<strong>Check Out could not read the store.</strong> A security plugin or the hosting firewall blocked Check Out\'s access to orders and the catalog. Allow access in the security plugin, or ask the hosting, and click Connect again.', 'checkout-shop' )
			);
		} elseif ( 'store_taken' === $code ) {
			$banners[] = self::banner(
				'error',
				sprintf(
					/* translators: %s: domain of the site. */
					__( '<strong>This WooCommerce store is already linked to another account.</strong> %s is already connected to another dashboard on Check Out, and a WooCommerce store links to one account only. Contact Check Out to sort it out.', 'checkout-shop' ),
					esc_html( $view['site_domain'] )
				)
			);
		} elseif ( 'attempt_expired' === $code ) {
			$banners[] = self::banner(
				'error',
				__( '<strong>This connection request expired.</strong> The connection request is valid for 15 minutes and expired. Click Connect again.', 'checkout-shop' )
			);
		} elseif ( 'unavailable' === $code ) {
			$banners[] = self::banner(
				'error',
				__( '<strong>Check Out did not answer.</strong> Try connecting again in a few minutes.', 'checkout-shop' )
			);
		}

		return $banners;
	}

	public static function site_mismatch_message( $site_domain, $result ) {
		if ( ! empty( $result['account_domain'] ) && ! empty( $result['store_name'] ) ) {
			return sprintf(
				/* translators: 1: domain of this WordPress site, 2: store name on Check Out, 3: domain of the store on Check Out. */
				__( '<strong>This site is not the account\'s site on Check Out.</strong> This WordPress belongs to %1$s, and the store %2$s is on Check Out with %3$s. Install the plugin on the WordPress of %3$s or contact Check Out.', 'checkout-shop' ),
				esc_html( $site_domain ),
				esc_html( $result['store_name'] ),
				esc_html( $result['account_domain'] )
			);
		}

		return sprintf(
			/* translators: %s: domain of this WordPress site. */
			__( '<strong>This site is not the account\'s site on Check Out.</strong> This WordPress belongs to %s, and the store is on Check Out with another site. Install the plugin on the WordPress of the store\'s site or contact Check Out.', 'checkout-shop' ),
			esc_html( $site_domain )
		);
	}

	public static function connect_button( $view ) {
		$code = is_array( $view['result'] ) ? $view['result']['code'] : '';

		if ( null !== $view['https_problem'] || ! $view['woocommerce_supported'] || in_array( $code, self::BLOCKING_RESULTS, true ) ) {
			return sprintf(
				'<button type="button" class="button button-primary" disabled>%s</button>',
				esc_html__( 'Connect', 'checkout-shop' )
			);
		}

		$again = 'access_lost' === $view['status'] || in_array( $code, self::RETRY_RESULTS, true );

		return sprintf(
			'<a class="button button-primary" href="%s">%s</a>',
			esc_url( Checkout_Shop_Connection::start_url() ),
			$again ? esc_html__( 'Connect again', 'checkout-shop' ) : esc_html__( 'Connect', 'checkout-shop' )
		);
	}

	public static function not_connected_markup( $view ) {
		$html  = '<h2>' . esc_html__( 'Connect your store to Check Out', 'checkout-shop' ) . '</h2>';
		$html .= '<p class="checkout-shop-note">' . esc_html__( 'When you click Connect, the Check Out dashboard opens for you to confirm the store. Then, sales from curators\' links and coupons reach the dashboard.', 'checkout-shop' ) . '</p>';
		$html .= '<ul class="checkout-shop-list">';
		$html .= self::check_item(
			$view['woocommerce_supported'],
			sprintf(
				/* translators: 1: WooCommerce version installed on the site, 2: minimum WooCommerce version. */
				__( 'WooCommerce %1$s · requires %2$s or newer', 'checkout-shop' ),
				$view['woocommerce_version'],
				CHECKOUT_SHOP_MIN_WOOCOMMERCE
			)
		);
		$html .= self::check_item( null === $view['https_problem'], self::https_check_text( $view ) );
		$html .= '</ul>';
		$html .= '<p class="checkout-shop-actions">' . self::connect_button( $view ) . '</p>';

		return $html;
	}

	public static function https_check_text( $view ) {
		if ( 'scheme' === $view['https_problem'] ) {
			return __( 'Site without https · the address starts with http://', 'checkout-shop' );
		}

		if ( 'port' === $view['https_problem'] ) {
			/* translators: %s: port number in the site address. */
			return sprintf( __( 'Site with a port in the address · the address has port %s', 'checkout-shop' ), $view['site_port'] );
		}

		return __( 'Site with https', 'checkout-shop' );
	}

	public static function connected_markup( $view ) {
		$connection = $view['connection'];

		$html  = '<h2>' . esc_html__( 'Store connected to Check Out', 'checkout-shop' ) . '</h2>';
		$html .= self::datum(
			self::store_title( $view ),
			sprintf(
				/* translators: 1: date the store connected, 2: plugin version. */
				__( 'connected since %1$s · plugin %2$s', 'checkout-shop' ),
				self::date( isset( $connection['connected_at'] ) ? $connection['connected_at'] : 0 ),
				CHECKOUT_SHOP_VERSION
			),
			'success',
			__( 'Connected', 'checkout-shop' )
		);
		$html .= '<ul class="checkout-shop-list">';
		$html .= self::check_item( true, __( 'The curator\'s click is saved in the order.', 'checkout-shop' ) );
		$html .= self::check_item( true, __( 'The Check Out script is on the site.', 'checkout-shop' ) );
		$html .= '</ul>';
		$html .= sprintf(
			'<p class="checkout-shop-actions"><a class="button button-primary" href="%s" target="_blank" rel="noopener noreferrer">%s</a><a class="button checkout-shop-disconnect" href="%s">%s</a></p>',
			esc_url( Checkout_Shop_Connection::dashboard_url( Checkout_Shop_Connection::DASHBOARD_INTEGRATION_PATH ) ),
			esc_html__( 'Open the Check Out dashboard', 'checkout-shop' ),
			esc_url( Checkout_Shop_Connection::confirm_disconnect_url() ),
			esc_html__( 'Disconnect', 'checkout-shop' )
		);

		return $html;
	}

	public static function disconnect_modal_markup() {
		$page = esc_url( Checkout_Shop_Connection::page_url() );

		$html  = '<div class="checkout-shop-overlay">';
		$html .= '<div class="checkout-shop-modal" role="dialog" aria-modal="true" aria-labelledby="checkout-shop-disconnect-title">';
		$html .= '<div class="checkout-shop-modal-header"><div>';
		$html .= '<div class="checkout-shop-eyebrow">Check Out</div>';
		$html .= '<h2 id="checkout-shop-disconnect-title" class="checkout-shop-modal-title">' . esc_html__( 'Disconnect the store from Check Out?', 'checkout-shop' ) . '</h2>';
		$html .= '</div>';
		$html .= sprintf(
			'<a class="checkout-shop-modal-close" href="%s" aria-label="%s"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></a>',
			$page,
			esc_attr__( 'Close', 'checkout-shop' )
		);
		$html .= '</div>';
		$html .= '<div class="checkout-shop-modal-body">';
		$html .= '<p class="checkout-shop-note">' . esc_html__( 'The plugin deletes the Check Out key from this site. Active and scheduled campaigns are ended, curators\' coupons are ended and new sales stop reaching the dashboard. Sales already recorded remain valid at the closing.', 'checkout-shop' ) . '</p>';
		$html .= '<p class="checkout-shop-note">' . esc_html__( 'The plugin stays installed. To remove it, delete the plugin in Plugins.', 'checkout-shop' ) . '</p>';
		$html .= '</div>';
		$html .= sprintf(
			'<form class="checkout-shop-modal-footer" method="post" action="%s"><input type="hidden" name="action" value="%s">%s<a class="button" href="%s">%s</a><button type="submit" class="button button-primary">%s</button></form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( Checkout_Shop_Connection::DISCONNECT_ACTION ),
			wp_nonce_field( Checkout_Shop_Connection::DISCONNECT_ACTION, '_wpnonce', true, false ),
			$page,
			esc_html__( 'Cancel', 'checkout-shop' ),
			esc_html__( 'Disconnect', 'checkout-shop' )
		);
		$html .= '</div></div>';

		return $html;
	}

	public static function access_lost_markup( $view ) {
		$connection = $view['connection'];

		$html  = '<h2>' . esc_html__( 'Check Out lost access to the store', 'checkout-shop' ) . '</h2>';
		$html .= '<p class="checkout-shop-note">' . esc_html__( 'Until you connect again, curators\' sales don\'t reach the dashboard.', 'checkout-shop' ) . '</p>';
		$html .= self::datum(
			self::store_title( $view ),
			sprintf(
				/* translators: %s: date WooCommerce started refusing the access. */
				__( 'WooCommerce has refused Check Out\'s access since %s', 'checkout-shop' ),
				self::date( ! empty( $connection['access_lost_at'] ) ? $connection['access_lost_at'] : time() )
			),
			'negative',
			__( 'Connection down', 'checkout-shop' )
		);
		$html .= '<p class="checkout-shop-actions">' . self::connect_button( $view ) . '</p>';

		return $html;
	}

	public static function available_update() {
		$updates  = get_site_transient( 'update_plugins' );
		$basename = plugin_basename( CHECKOUT_SHOP_FILE );

		if ( ! is_object( $updates ) || ! isset( $updates->response ) || ! is_array( $updates->response ) || ! isset( $updates->response[ $basename ] ) ) {
			return null;
		}

		$update = $updates->response[ $basename ];
		$latest = is_object( $update ) && isset( $update->new_version ) ? (string) $update->new_version : '';

		return '' !== $latest && version_compare( $latest, CHECKOUT_SHOP_VERSION, '>' ) ? $latest : null;
	}

	public static function short_version( $version ) {
		if ( ! is_string( $version ) || '' === $version ) {
			return '';
		}

		$parts = explode( '.', $version );

		return implode( '.', array_slice( $parts, 0, 2 ) );
	}

	private static function store_title( $view ) {
		$connection = $view['connection'];

		foreach ( array( 'account_name', 'store_name' ) as $field ) {
			if ( ! empty( $connection[ $field ] ) ) {
				return $connection[ $field ];
			}
		}

		return $view['site_domain'];
	}

	private static function date( $timestamp ) {
		return date_i18n( _x( 'j M Y', 'connection date', 'checkout-shop' ), (int) $timestamp );
	}

	private static function banner( $type, $html ) {
		return array(
			'type' => $type,
			'html' => wp_kses( $html, array( 'strong' => array() ) ),
		);
	}

	private static function check_item( $ok, $text ) {
		return sprintf(
			'<li class="%s"><span class="dashicons %s" aria-hidden="true"></span>%s</li>',
			$ok ? 'is-ok' : 'is-error',
			$ok ? 'dashicons-yes-alt' : 'dashicons-dismiss',
			esc_html( $text )
		);
	}

	private static function datum( $title, $subtitle, $tone, $badge ) {
		return sprintf(
			'<div class="checkout-shop-datum"><div><div class="checkout-shop-datum-title">%s</div><div class="checkout-shop-datum-subtitle">%s</div></div><span class="checkout-shop-badge is-%s">%s</span></div>',
			esc_html( $title ),
			esc_html( $subtitle ),
			esc_attr( $tone ),
			esc_html( $badge )
		);
	}
}
