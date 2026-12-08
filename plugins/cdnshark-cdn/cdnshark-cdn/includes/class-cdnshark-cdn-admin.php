<?php
/**
 * Settings → CDNShark CDN, the admin-bar purge buttons and admin notices.
 *
 * @package CDNShark_CDN
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens and actions.
 */
class CDNShark_CDN_Admin {

	const PAGE   = 'cdnshark-cdn';
	const NOTICE = 'cdnshark_cdn_notice_';

	/** Register admin hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );
		add_action( 'admin_post_cdnshark_cdn_purge_all', array( __CLASS__, 'handle_purge_all' ) );
		add_action( 'admin_post_cdnshark_cdn_purge_url', array( __CLASS__, 'handle_purge_url' ) );
		add_action( 'admin_post_cdnshark_cdn_check', array( __CLASS__, 'handle_check' ) );
		add_action( 'update_option_' . CDNShark_CDN_Settings::OPTION, array( __CLASS__, 'after_save' ) );
		add_action( 'add_option_' . CDNShark_CDN_Settings::OPTION, array( __CLASS__, 'after_save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CDNSHARK_CDN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Menu entry. */
	public static function menu() {
		add_options_page(
			__( 'CDNShark CDN', 'cdnshark-cdn' ),
			__( 'CDNShark CDN', 'cdnshark-cdn' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/** Settings API registration. */
	public static function register() {
		register_setting(
			self::PAGE,
			CDNShark_CDN_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'CDNShark_CDN_Settings', 'sanitize' ),
				'default'           => CDNShark_CDN_Settings::defaults(),
			)
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'cdnshark-cdn' ) . '</a>' );

		return $links;
	}

	/** After every save: check the token, and fetch the edge list when needed. */
	public static function after_save() {
		CDNShark_CDN_API::connect();
		if ( CDNShark_CDN_Settings::get( 'real_ip' ) && array() === CDNShark_CDN_Real_IP::cidrs() ) {
			CDNShark_CDN_Real_IP::refresh();
		}
	}

	// ── Actions ─────────────────────────────────────────────────────────────

	/** "Purge everything" (settings page and admin bar). */
	public static function handle_purge_all() {
		self::guard( 'cdnshark_cdn_purge_all' );
		$res = CDNShark_CDN_Purger::send_everything( __( 'button', 'cdnshark-cdn' ) );
		self::flash(
			$res['ok'],
			$res['ok']
				? __( 'CDN cache purge started: it takes 10–30 seconds to reach every CDNShark edge.', 'cdnshark-cdn' )
				: $res['message']
		);
		self::back();
	}

	/** "Purge this page" (admin bar on the front end). */
	public static function handle_purge_url() {
		self::guard( 'cdnshark_cdn_purge_url' );
		$url = isset( $_GET['url'] ) ? esc_url_raw( wp_unslash( $_GET['url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in guard().
		if ( '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			wp_die( esc_html__( 'That page is not on this site.', 'cdnshark-cdn' ), 400 );
		}
		$res = CDNShark_CDN_Purger::send_urls( array( $url ) );
		self::flash( $res['ok'], $res['ok'] ? __( 'This page was purged from the CDN cache.', 'cdnshark-cdn' ) : $res['message'] );
		wp_safe_redirect( $url );
		exit;
	}

	/** "Check connection" button. */
	public static function handle_check() {
		self::guard( 'cdnshark_cdn_check' );
		CDNShark_CDN_API::connect();
		if ( CDNShark_CDN_Settings::get( 'real_ip' ) ) {
			CDNShark_CDN_Real_IP::refresh();
		}
		self::back();
	}

	/**
	 * Permission and nonce for an admin-post action.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cdnshark-cdn' ), 403 );
		}
		check_admin_referer( $action );
	}

	/** Back to where the button was pressed. */
	private static function back() {
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::page_url() );
		exit;
	}

	/**
	 * One-time message for the current user.
	 *
	 * @param bool   $ok      Success or error.
	 * @param string $message Text.
	 */
	private static function flash( $ok, $message ) {
		set_transient(
			self::NOTICE . get_current_user_id(),
			array(
				'ok'      => (bool) $ok,
				'message' => (string) $message,
			),
			MINUTE_IN_SECONDS
		);
	}

	/** Settings page URL. */
	private static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	// ── Admin bar and notices ───────────────────────────────────────────────

	/**
	 * "CDNShark" menu in the admin bar.
	 *
	 * @param WP_Admin_Bar $bar The admin bar.
	 */
	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) || ! CDNShark_CDN_Settings::is_connected() ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => 'cdnshark-cdn',
				'title' => esc_html__( 'CDNShark', 'cdnshark-cdn' ),
				'href'  => self::page_url(),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'cdnshark-cdn',
				'id'     => 'cdnshark-cdn-purge-all',
				'title'  => esc_html__( 'Purge everything', 'cdnshark-cdn' ),
				'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=cdnshark_cdn_purge_all' ), 'cdnshark_cdn_purge_all' ),
			)
		);
		if ( ! is_admin() ) {
			// This page's address: the site's own scheme and host, plus the
			// request path (home_url() would repeat a subfolder install's path).
			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			$home = wp_parse_url( home_url() );
			$here = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $uri;
			$bar->add_node(
				array(
					'parent' => 'cdnshark-cdn',
					'id'     => 'cdnshark-cdn-purge-url',
					'title'  => esc_html__( 'Purge this page', 'cdnshark-cdn' ),
					'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=cdnshark_cdn_purge_url&url=' . rawurlencode( $here ) ), 'cdnshark_cdn_purge_url' ),
				)
			);
		}
	}

	/** Button results, and a lasting notice when purges fail for a reason the owner must fix. */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$key   = self::NOTICE . get_current_user_id();
		$flash = get_transient( $key );
		if ( is_array( $flash ) ) {
			delete_transient( $key );
			printf(
				'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $flash['ok'] ? 'notice-success' : 'notice-error' ),
				esc_html( $flash['message'] )
			);
		}

		$error = CDNShark_CDN_Log::blocking_error();
		if ( $error ) {
			printf(
				'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'CDNShark CDN could not purge the cache.', 'cdnshark-cdn' ),
				esc_html( $error['message'] ),
				esc_url( self::page_url() ),
				esc_html__( 'Open settings', 'cdnshark-cdn' )
			);
		}
	}

	// ── Settings page ───────────────────────────────────────────────────────

	/** The settings page. */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s          = CDNShark_CDN_Settings::all();
		$conn       = CDNShark_CDN_Settings::connection();
		$option     = CDNShark_CDN_Settings::OPTION;
		$has_token  = '' !== CDNShark_CDN_Settings::token();
		$connected  = CDNShark_CDN_Settings::is_connected();
		$via_edge   = isset( $_SERVER['HTTP_X_REAL_IP'] ) && ! isset( $_SERVER['CDNSHARK_EDGE_ADDR'] );
		$edge_count = count( CDNShark_CDN_Real_IP::cidrs() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'CDNShark CDN', 'cdnshark-cdn' ); ?></h1>
			<p><?php esc_html_e( 'Keeps the CDNShark cache in step with your site: changed pages are purged automatically, and visitors\' real IP addresses reach WordPress.', 'cdnshark-cdn' ); ?></p>

			<?php if ( ! empty( $conn['message'] ) ) : ?>
				<div class="notice <?php echo esc_attr( ! empty( $conn['ok'] ) ? 'notice-success' : 'notice-error' ); ?> inline"><p><?php echo esc_html( $conn['message'] ); ?></p></div>
			<?php elseif ( ! $has_token ) : ?>
				<div class="notice notice-info inline"><p>
					<?php
					printf(
						wp_kses(
							/* translators: %s: link to the API Tokens page */
							__( 'To connect, open <a href="%s" target="_blank" rel="noopener">API Tokens</a> in the CDNShark portal, create a token with only <strong>Cache purge</strong> ticked, pick this site\'s domain, and paste the token below.', 'cdnshark-cdn' ),
							array(
								'a'      => array(
									'href'   => array(),
									'target' => array(),
									'rel'    => array(),
								),
								'strong' => array(),
							)
						),
						esc_url( 'https://cdnshark.com/cp/api-token' )
					);
					?>
				</p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="cdnshark-cdn-token"><?php esc_html_e( 'API token', 'cdnshark-cdn' ); ?></label></th>
						<td>
							<?php if ( CDNShark_CDN_Settings::token_from_config() ) : ?>
								<p><?php esc_html_e( 'Set in wp-config.php (CDNSHARK_CDN_TOKEN).', 'cdnshark-cdn' ); ?></p>
							<?php else : ?>
								<input type="password" id="cdnshark-cdn-token" name="<?php echo esc_attr( $option ); ?>[token]" class="regular-text" autocomplete="off"
									placeholder="<?php echo esc_attr( $has_token ? __( 'Saved. Paste a new token to replace it.', 'cdnshark-cdn' ) : '' ); ?>">
								<?php if ( $has_token ) : ?>
									<label style="margin-left:8px"><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[forget_token]" value="1"> <?php esc_html_e( 'Remove the saved token', 'cdnshark-cdn' ); ?></label>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Use a token with only "Cache purge" ticked: it is stored in your WordPress database, and that kind of token can do nothing but clear this domain\'s cache.', 'cdnshark-cdn' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Purge automatically', 'cdnshark-cdn' ); ?></th>
						<td>
							<fieldset>
								<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[purge_content]" value="1" <?php checked( $s['purge_content'] ); ?>>
									<?php esc_html_e( 'When a post, page or product is published, changed or removed, or a comment on it changes: that page, the home page, feeds and its category, tag and author pages', 'cdnshark-cdn' ); ?></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[purge_site]" value="1" <?php checked( $s['purge_site'] ); ?>>
									<?php esc_html_e( 'Everything, when the theme, menus, widgets, Customizer or permalinks change', 'cdnshark-cdn' ); ?></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[purge_updates]" value="1" <?php checked( $s['purge_updates'] ); ?>>
									<?php esc_html_e( 'Everything, after plugins, themes or WordPress are updated', 'cdnshark-cdn' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Real visitor IP', 'cdnshark-cdn' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[real_ip]" value="1" <?php checked( $s['real_ip'] ); ?>>
								<?php esc_html_e( 'Show visitors\' own IP addresses to WordPress and other plugins, instead of CDNShark\'s', 'cdnshark-cdn' ); ?></label>
							<p class="description">
								<?php esc_html_e( 'Login limiters, security and comment-spam plugins need this. The visitor address is only trusted from CDNShark\'s published edge servers, so nobody else can fake it.', 'cdnshark-cdn' ); ?>
								<?php if ( $s['real_ip'] ) : ?>
									<?php
									printf(
										/* translators: 1: number of addresses, 2: date */
										esc_html__( 'Edge list: %1$d addresses, updated %2$s.', 'cdnshark-cdn' ),
										(int) $edge_count,
										esc_html( CDNShark_CDN_Real_IP::fetched_at() ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), CDNShark_CDN_Real_IP::fetched_at() ) : __( 'never', 'cdnshark-cdn' ) )
									);
									?>
								<?php elseif ( $via_edge ) : ?>
									<strong><?php esc_html_e( 'This page itself reached WordPress through CDNShark, so other plugins currently see CDNShark\'s address instead of yours.', 'cdnshark-cdn' ); ?></strong>
								<?php endif; ?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<?php if ( $connected ) : ?>
				<h2><?php esc_html_e( 'Purge now', 'cdnshark-cdn' ); ?></h2>
				<p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cdnshark_cdn_purge_all' ), 'cdnshark_cdn_purge_all' ) ); ?>"><?php esc_html_e( 'Purge everything', 'cdnshark-cdn' ); ?></a>
					<a class="button button-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cdnshark_cdn_check' ), 'cdnshark_cdn_check' ) ); ?>"><?php esc_html_e( 'Check connection', 'cdnshark-cdn' ); ?></a>
				</p>
				<p class="description"><?php esc_html_e( 'Purging everything makes the next visit to every page go to your server once. Use it after changes the plugin cannot see, such as edits made directly in the database.', 'cdnshark-cdn' ); ?></p>
			<?php endif; ?>

			<?php self::log_table(); ?>
		</div>
		<?php
	}

	/** The last purges. */
	private static function log_table() {
		$log = CDNShark_CDN_Log::all();
		if ( array() === $log ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Recent purges', 'cdnshark-cdn' ); ?></h2>
		<table class="widefat striped" style="max-width:960px">
			<thead><tr>
				<th><?php esc_html_e( 'When', 'cdnshark-cdn' ); ?></th>
				<th><?php esc_html_e( 'What', 'cdnshark-cdn' ); ?></th>
				<th><?php esc_html_e( 'Result', 'cdnshark-cdn' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $log as $row ) : ?>
				<tr>
					<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $row['time'] ) ); ?></td>
					<td style="word-break:break-all"><?php echo esc_html( $row['what'] ); ?></td>
					<td><?php echo $row['ok'] ? '<span style="color:#008a20">&#10003;</span> ' : '<span style="color:#d63638">&#10007;</span> '; ?><?php echo esc_html( $row['message'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
