<?php
/**
 * The WooCommerce > MenoBridge page: connect, status, who sees the chat, the
 * dashboard link and disconnect (spec, "What a shop owner experiences").
 *
 * @package MenoBridge_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's one admin page. Every action needs manage_woocommerce and its
 * own nonce, and goes through admin-post.php (D28). No iframes: WordPress.org
 * forbids framing a service's pages in wp-admin.
 */
final class MenoBridge_WC_Settings_Page {

	const SLUG = 'menobridge';

	/**
	 * Hooks the page, its Settings link and its four actions.
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_filter( 'plugin_action_links_' . plugin_basename( MENOBRIDGE_WC_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_post_menobridge_wc_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_menobridge_wc_mode', array( __CLASS__, 'handle_mode' ) );
		add_action( 'admin_post_menobridge_wc_dashboard', array( __CLASS__, 'handle_dashboard' ) );
		add_action( 'admin_post_menobridge_wc_disconnect', array( __CLASS__, 'handle_disconnect' ) );
	}

	/**
	 * WooCommerce > MenoBridge. The brand name is not translated.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', 'MenoBridge', 'MenoBridge', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * The page's address.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * A Settings link on the Plugins screen.
	 *
	 * @param array $links The plugin's action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'menobridge-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * Back to the page with a one-line notice for this user.
	 *
	 * @param string $type    success or error.
	 * @param string $message The notice.
	 */
	private static function back( $type, $message ) {
		set_transient(
			'menobridge_wc_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Refuses a user who may not manage WooCommerce.
	 */
	private static function refuse() {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'menobridge-for-woocommerce' ), '', array( 'response' => 403 ) );
	}

	/**
	 * Connect, and Reconnect: on to this shop's own approval screen.
	 */
	public static function handle_connect() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			self::refuse();
		}
		check_admin_referer( 'menobridge_wc_connect' );
		$started = MenoBridge_WC_Connection::connect();
		if ( is_wp_error( $started ) ) {
			self::back( 'error', $started->get_error_message() );
		}
		wp_safe_redirect( $started );
		exit;
	}

	/**
	 * Who sees the chat. Everyone is refused unless a fresh status allows it
	 * (decision 4, E17); the server holds the same lock whatever is saved.
	 */
	public static function handle_mode() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			self::refuse();
		}
		check_admin_referer( 'menobridge_wc_mode' );
		$mode = isset( $_POST['chat_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['chat_mode'] ) ) : '';
		if ( ! in_array( $mode, array( 'off', 'owner', 'everyone' ), true ) ) {
			self::back( 'error', __( 'Choose who sees the chat.', 'menobridge-for-woocommerce' ) );
		}
		if ( 'everyone' === $mode ) {
			MenoBridge_WC_Connection::refresh();
			$settings = MenoBridge_WC_Connection::settings();
			if ( ! MenoBridge_WC_Storefront::everyone_allowed( $settings ) ) {
				self::back( 'error', self::everyone_locked_reason( $settings ) );
			}
		}
		MenoBridge_WC_Connection::update_settings( array( 'chat_mode' => $mode ) );
		self::back( 'success', __( 'Saved.', 'menobridge-for-woocommerce' ) );
	}

	/**
	 * Open MenoBridge dashboard, in the new tab the form opened.
	 */
	public static function handle_dashboard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			self::refuse();
		}
		check_admin_referer( 'menobridge_wc_dashboard' );
		$url = MenoBridge_WC_Connection::dashboard_link();
		if ( '' === $url ) {
			self::back( 'error', __( 'MenoBridge could not open your dashboard. Please try again in a few minutes.', 'menobridge-for-woocommerce' ) );
		}
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Disconnect.
	 */
	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			self::refuse();
		}
		check_admin_referer( 'menobridge_wc_disconnect' );
		if ( MenoBridge_WC_Connection::disconnect() ) {
			self::back( 'success', __( 'Disconnected. MenoBridge no longer has access to your shop, and the chat is off.', 'menobridge-for-woocommerce' ) );
		}
		self::back( 'error', __( 'MenoBridge could not be reached, so nothing was changed. Please try again in a few minutes.', 'menobridge-for-woocommerce' ) );
	}

	/**
	 * Why Everyone is locked, in one sentence.
	 *
	 * @param array $settings The settings.
	 * @return string
	 */
	private static function everyone_locked_reason( array $settings ) {
		if ( ! empty( $settings['multi_country'] ) ) {
			return __( 'Everyone is available once the chat can ask shoppers their country.', 'menobridge-for-woocommerce' );
		}
		return __( 'Everyone is available once you accept MenoBridge\'s terms in your MenoBridge dashboard.', 'menobridge-for-woocommerce' );
	}

	/**
	 * Why the shop is not served, from Task 4's reason.
	 *
	 * @param string $reason country or currency.
	 * @return string
	 */
	private static function unserved_sentence( $reason ) {
		if ( 'currency' === $reason ) {
			return __( 'Your shop\'s prices are in a currency that does not match its country. MenoBridge serves shops pricing in pounds in the United Kingdom, US dollars in the United States and Australian dollars in Australia. The chat does not show on your shop.', 'menobridge-for-woocommerce' );
		}
		return __( 'MenoBridge serves shops based in Australia, the United Kingdom and the United States. The chat does not show on your shop.', 'menobridge-for-woocommerce' );
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		MenoBridge_WC_Connection::maybe_refresh();
		$settings = MenoBridge_WC_Connection::settings();
		$key      = 'menobridge_wc_notice_' . get_current_user_id();
		$notice   = get_transient( $key );
		delete_transient( $key );
		?>
		<div class="wrap">
			<h1>MenoBridge</h1>
			<?php if ( is_array( $notice ) && isset( $notice['type'], $notice['message'] ) ) : ?>
				<div class="notice <?php echo esc_attr( 'error' === $notice['type'] ? 'notice-error' : 'notice-success' ); ?>"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>
			<?php
			if ( in_array( $settings['status'], array( 'active', 'unserved', 'needs_reconnect' ), true ) ) {
				self::render_connected( $settings );
			} else {
				self::render_not_connected( $settings );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Not connected: what connecting means, and the button.
	 *
	 * @param array $settings The settings.
	 */
	private static function render_not_connected( array $settings ) {
		?>
		<h2><?php esc_html_e( 'Not connected', 'menobridge-for-woocommerce' ); ?></h2>
		<?php if ( 'not_connected' === $settings['status'] ) : ?>
			<p><?php esc_html_e( 'MenoBridge no longer recognises this shop, so the chat is off. Connect again to bring it back.', 'menobridge-for-woocommerce' ); ?></p>
		<?php endif; ?>
		<p><?php esc_html_e( 'Connect your shop to show the MenoBridge chat to shoppers. The chat suggests products from your own shop.', 'menobridge-for-woocommerce' ); ?></p>
		<p><?php esc_html_e( 'WooCommerce will ask you to approve MenoBridge with read/write access. MenoBridge reads your products and manages its own update notices (webhooks). It never changes your products, prices or orders.', 'menobridge-for-woocommerce' ); ?></p>
		<?php self::connect_form( __( 'Connect to MenoBridge', 'menobridge-for-woocommerce' ) ); ?>
		<p class="description"><?php esc_html_e( 'If WooCommerce says "Access denied" after you approve, MenoBridge could not use the keys it was given. Check that your shop\'s address starts with https, then press Connect again.', 'menobridge-for-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * Connected, unserved or needing a reconnect: the state, the products,
	 * the terms, who sees the chat, the dashboard and disconnect.
	 *
	 * @param array $settings The settings.
	 */
	private static function render_connected( array $settings ) {
		$titles = array(
			'active'          => __( 'Connected', 'menobridge-for-woocommerce' ),
			'unserved'        => __( 'Not available in your country', 'menobridge-for-woocommerce' ),
			'needs_reconnect' => __( 'Needs reconnecting', 'menobridge-for-woocommerce' ),
		);
		?>
		<h2><?php echo esc_html( $titles[ $settings['status'] ] ); ?></h2>
		<?php if ( 'unserved' === $settings['status'] ) : ?>
			<p><?php echo esc_html( self::unserved_sentence( $settings['unserved_reason'] ) ); ?></p>
		<?php else : ?>
			<?php if ( 'needs_reconnect' === $settings['status'] ) : ?>
				<p><?php esc_html_e( 'MenoBridge can no longer read your shop. Press Reconnect and approve MenoBridge again.', 'menobridge-for-woocommerce' ); ?></p>
				<?php self::connect_form( __( 'Reconnect', 'menobridge-for-woocommerce' ) ); ?>
			<?php endif; ?>
			<p>
				<?php
				/* translators: %d: how many of the shop's products the chat can suggest. */
				echo esc_html( sprintf( __( 'Products live: %d', 'menobridge-for-woocommerce' ), absint( $settings['live'] ) ) );
				?>
			</p>
			<?php if ( absint( $settings['capped'] ) > 0 ) : ?>
				<p>
					<?php
					/* translators: %d: how many products were left out. */
					echo esc_html( sprintf( __( 'Left out because MenoBridge takes at most 500 products from one shop: %d', 'menobridge-for-woocommerce' ), absint( $settings['capped'] ) ) );
					?>
				</p>
			<?php endif; ?>
			<p><?php echo esc_html( $settings['terms_accepted'] ? __( 'Terms: accepted.', 'menobridge-for-woocommerce' ) : __( 'Terms: not accepted yet. Open your MenoBridge dashboard to read and accept them.', 'menobridge-for-woocommerce' ) ); ?></p>
			<?php if ( ! empty( $settings['multi_country'] ) ) : ?>
				<p><?php esc_html_e( 'Your shop sells outside its own country, so for now the chat shows only to you. It opens to shoppers once MenoBridge can ask each shopper which country they are in.', 'menobridge-for-woocommerce' ); ?></p>
			<?php endif; ?>
			<?php self::mode_form( $settings ); ?>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Your MenoBridge dashboard', 'menobridge-for-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'See your products and the terms on MenoBridge. It opens in a new tab.', 'menobridge-for-woocommerce' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank">
			<input type="hidden" name="action" value="menobridge_wc_dashboard">
			<?php wp_nonce_field( 'menobridge_wc_dashboard' ); ?>
			<?php submit_button( __( 'Open MenoBridge dashboard', 'menobridge-for-woocommerce' ), 'secondary', 'submit', false ); ?>
		</form>
		<h2><?php esc_html_e( 'Disconnect', 'menobridge-for-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'Disconnecting removes MenoBridge\'s access to your shop and turns the chat off. Deactivating the plugin only pauses the chat.', 'menobridge-for-woocommerce' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'Disconnect your shop from MenoBridge?', 'menobridge-for-woocommerce' ) ); ?>');">
			<input type="hidden" name="action" value="menobridge_wc_disconnect">
			<?php wp_nonce_field( 'menobridge_wc_disconnect' ); ?>
			<?php submit_button( __( 'Disconnect', 'menobridge-for-woocommerce' ), 'delete', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * The Connect or Reconnect button.
	 *
	 * @param string $label The button's label.
	 */
	private static function connect_form( $label ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="menobridge_wc_connect">
			<?php wp_nonce_field( 'menobridge_wc_connect' ); ?>
			<?php submit_button( $label, 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Off, Only me, Everyone (decision 4). Everyone is disabled, with the
	 * reason, until the terms are accepted and while the shop is multi-country.
	 *
	 * @param array $settings The settings.
	 */
	private static function mode_form( array $settings ) {
		$allowed = MenoBridge_WC_Storefront::everyone_allowed( $settings );
		$checked = ( 'everyone' === $settings['chat_mode'] && ! $allowed ) ? 'owner' : $settings['chat_mode'];
		$options = array(
			'off'      => __( 'Off: the chat is hidden.', 'menobridge-for-woocommerce' ),
			'owner'    => __( 'Only me: the chat shows only to shop managers who are logged in.', 'menobridge-for-woocommerce' ),
			'everyone' => __( 'Everyone: the chat shows to a shopper once her basket holds a product MenoBridge sorted as menopause-related, except on the basket and checkout pages.', 'menobridge-for-woocommerce' ),
		);
		?>
		<h2><?php esc_html_e( 'Who sees the chat', 'menobridge-for-woocommerce' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="menobridge_wc_mode">
			<?php wp_nonce_field( 'menobridge_wc_mode' ); ?>
			<fieldset>
				<?php foreach ( $options as $value => $label ) : ?>
					<p>
						<label>
							<input type="radio" name="chat_mode" value="<?php echo esc_attr( $value ); ?>" <?php checked( $checked, $value ); ?> <?php disabled( 'everyone' === $value && ! $allowed ); ?>>
							<?php echo esc_html( $label ); ?>
						</label>
					</p>
				<?php endforeach; ?>
				<?php if ( ! $allowed ) : ?>
					<p class="description"><?php echo esc_html( self::everyone_locked_reason( $settings ) ); ?></p>
				<?php endif; ?>
			</fieldset>
			<?php submit_button( __( 'Save', 'menobridge-for-woocommerce' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
	}
}
