<?php
/**
 * Cache King admin experience.
 *
 * @package BrighteryCacheKing
 */

defined( 'ABSPATH' ) || exit;

final class BRIGHTERY_CACHE_KING_Admin {
	/** Register admin hooks. */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_brightery_cache_king_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_brightery_cache_king_clear_cache', array( $this, 'clear_cache' ) );
		add_action( 'admin_post_brightery_cache_king_repair', array( $this, 'repair' ) );
		add_action( 'admin_post_brightery_cache_king_build_home', array( $this, 'build_home' ) );
		add_action( 'admin_post_brightery_cache_king_build_site', array( $this, 'build_site' ) );
		add_action( 'admin_post_brightery_cache_king_cancel_build', array( $this, 'cancel_build' ) );
		add_action( 'admin_notices', array( $this, 'integration_notice' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 90 );
		add_filter( 'plugin_action_links_' . plugin_basename( BRIGHTERY_CACHE_KING_FILE ), array( $this, 'action_links' ) );
	}

	/** Add the top-level menu. */
	public function menu() {
		add_menu_page(
			__( 'Brightery Cache King', 'brightery-cache-king' ),
			__( 'Cache King', 'brightery-cache-king' ),
			'manage_options',
			'brightery-cache-king',
			array( $this, 'render' ),
			'dashicons-performance',
			58
		);
	}

	/** Load page-specific styles. */
	public function assets( $hook ) {
		if ( 'toplevel_page_brightery-cache-king' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'brightery-cache-king-admin', BRIGHTERY_CACHE_KING_URL . 'assets/admin.css', array(), BRIGHTERY_CACHE_KING_VERSION );
	}

	/** Save all settings. */
	public function save_settings() {
		$this->authorize();
		check_admin_referer( 'brightery_cache_king_save_settings' );

		$posted = wp_unslash( $_POST );
		$settings = BRIGHTERY_CACHE_KING_Utils::sanitize_settings(
			array(
				'enabled'            => isset( $posted['enabled'] ) ? 1 : 0,
				'auto_purge'         => isset( $posted['auto_purge'] ) ? 1 : 0,
				'gzip'               => isset( $posted['gzip'] ) ? 1 : 0,
				'direct_delivery'    => isset( $posted['direct_delivery'] ) ? 1 : 0,
				'browser_ttl'        => isset( $posted['browser_ttl'] ) ? $posted['browser_ttl'] : 300,
				'excluded_paths'     => isset( $posted['excluded_paths'] ) ? $posted['excluded_paths'] : '',
				'ignored_query_args' => isset( $posted['ignored_query_args'] ) ? $posted['ignored_query_args'] : '',
				'excluded_cookies'   => isset( $posted['excluded_cookies'] ) ? $posted['excluded_cookies'] : '',
			)
		);

		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_SETTINGS, $settings, false );
		$purged  = BRIGHTERY_CACHE_KING_Cache::purge_all( 'settings_updated' );
		$messages = BRIGHTERY_CACHE_KING_Installer::setup();
		$warmed  = ! empty( $settings['enabled'] ) ? BRIGHTERY_CACHE_KING_Warmer::warm_home() : true;
		$failed  = ! $purged || ! $warmed || $this->has_error_message( $messages );
		$this->redirect( $failed ? 'saved_warning' : 'saved' );
	}

	/** Manually clear generated pages. */
	public function clear_cache() {
		$this->authorize();
		check_admin_referer( 'brightery_cache_king_clear_cache' );
		BRIGHTERY_CACHE_KING_Warmer::cancel_queue();
		$this->redirect( BRIGHTERY_CACHE_KING_Cache::purge_all( 'manual' ) ? 'cleared' : 'clear_failed' );
	}

	/** Repair the configuration, drop-in, and rewrite rules. */
	public function repair() {
		$this->authorize();
		check_admin_referer( 'brightery_cache_king_repair' );
		$messages = BRIGHTERY_CACHE_KING_Installer::setup();
		$warmed  = BRIGHTERY_CACHE_KING_Warmer::warm_home();
		$this->redirect( $this->has_error_message( $messages ) || ! $warmed ? 'repair_warning' : 'repaired' );
	}

	/** Build the homepage immediately with a cookie-free anonymous request. */
	public function build_home() {
		$this->authorize();
		check_admin_referer( 'brightery_cache_king_build_home' );
		$this->redirect( BRIGHTERY_CACHE_KING_Warmer::warm_home() ? 'home_built' : 'home_failed' );
	}

	/** Queue every public page and post for static generation. */
	public function build_site() {
		$this->authorize();
		check_admin_referer( 'brightery_cache_king_build_site' );
		$result = BRIGHTERY_CACHE_KING_Warmer::queue_site();
		$home   = BRIGHTERY_CACHE_KING_Warmer::warm_home();
		BRIGHTERY_CACHE_KING_Warmer::start_queue();
		$this->redirect( $result['total'] > 0 && $home ? 'build_started' : 'build_failed' );
	}

	/** Stop a pending full-site static build. */
	public function cancel_build() {
		$this->authorize();
		check_admin_referer( 'brightery_cache_king_cancel_build' );
		BRIGHTERY_CACHE_KING_Warmer::cancel_queue();
		$this->redirect( 'build_cancelled' );
	}

	/** Add Settings to the Plugins list. */
	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=brightery-cache-king' ) ) . '">' . esc_html__( 'Settings', 'brightery-cache-king' ) . '</a>'
		);
		return $links;
	}

	/** Add a one-click clear command to the admin toolbar. */
	public function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => 'brightery-cache-king-cache-king',
				'title' => '<span class="ab-icon dashicons-performance" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Cache King', 'brightery-cache-king' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=brightery-cache-king' ),
				'meta'  => array( 'title' => __( 'Brightery Cache King', 'brightery-cache-king' ) ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'brightery-cache-king-cache-king',
				'id'     => 'brightery-cache-king-clear-cache',
				'title'  => esc_html__( 'Clear all cache', 'brightery-cache-king' ),
				'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=brightery_cache_king_clear_cache' ), 'brightery_cache_king_clear_cache' ),
			)
		);
	}

	/** Show a concise warning when the early integration is incomplete. */
	public function integration_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This read-only value only identifies the current admin screen.
		$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || 'brightery-cache-king' === $current_page ) {
			return;
		}
		$status = BRIGHTERY_CACHE_KING_Installer::status();
		$warm   = BRIGHTERY_CACHE_KING_Warmer::status();
		if ( $status['wp_cache'] && $status['dropin'] && $status['cache_writable'] && $warm['home_cached'] ) {
			return;
		}

		$url = admin_url( 'admin.php?page=brightery-cache-king' );
		echo '<div class="notice notice-warning"><p>';
		echo wp_kses_post(
			sprintf(
				/* translators: %s: plugin settings URL. */
				__( 'Brightery Cache King needs attention before it can serve pages at full speed. <a href="%s">Open Cache King</a>.', 'brightery-cache-king' ),
				esc_url( $url )
			)
		);
		echo '</p></div>';
	}

	/** Render the settings dashboard. */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = BRIGHTERY_CACHE_KING_Utils::settings();
		$status   = BRIGHTERY_CACHE_KING_Installer::status();
		$stats    = BRIGHTERY_CACHE_KING_Utils::cache_stats();
		$last     = get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_LAST_PURGE, array() );
		$messages = get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_SETUP_MESSAGES, array() );
		$warm     = BRIGHTERY_CACHE_KING_Warmer::status();
		$progress = $warm['progress'];
		$verified = isset( $progress['delivery_mode'] ) ? $progress['delivery_mode'] : '';
		if ( 'STATIC' === $verified ) {
			$mode = __( 'Zero-PHP verified', 'brightery-cache-king' );
		} elseif ( $status['direct'] ) {
			$mode = __( 'Static rules ready', 'brightery-cache-king' );
		} else {
			$mode = __( 'Early drop-in', 'brightery-cache-king' );
		}
		?>
		<div class="wrap brightery-cache-king-admin">
			<?php $this->render_result_notice(); ?>

			<section class="brightery-cache-king-hero">
				<div>
					<span class="brightery-cache-king-eyebrow"><?php esc_html_e( 'BRIGHTERY PERFORMANCE', 'brightery-cache-king' ); ?></span>
					<h1><?php esc_html_e( 'Cache King', 'brightery-cache-king' ); ?></h1>
					<p><?php esc_html_e( 'Static WordPress pages at disk speed. No service, account, extension, CDN, or external dependency required.', 'brightery-cache-king' ); ?></p>
				</div>
				<div class="brightery-cache-king-crown" aria-hidden="true"><span>♛</span></div>
			</section>

			<section class="brightery-cache-king-stats" aria-label="<?php esc_attr_e( 'Cache status', 'brightery-cache-king' ); ?>">
				<?php $this->stat_card( __( 'Homepage', 'brightery-cache-king' ), $warm['home_cached'] ? __( 'Static & ready', 'brightery-cache-king' ) : __( 'Not built', 'brightery-cache-king' ), $warm['home_cached'] ); ?>
				<?php $this->stat_card( __( 'Delivery', 'brightery-cache-king' ), $mode, $status['dropin'] ); ?>
				<?php $this->stat_card( __( 'Cached pages', 'brightery-cache-king' ), number_format_i18n( $stats['files'] ), true ); ?>
				<?php $this->stat_card( __( 'Disk used', 'brightery-cache-king' ), size_format( $stats['bytes'], 1 ), true ); ?>
			</section>

			<div class="brightery-cache-king-grid">
				<main class="brightery-cache-king-panel brightery-cache-king-settings">
					<div class="brightery-cache-king-panel-head">
						<div><h2><?php esc_html_e( 'Cache engine', 'brightery-cache-king' ); ?></h2><p><?php esc_html_e( 'Safe defaults for public pages and posts.', 'brightery-cache-king' ); ?></p></div>
						<span class="brightery-cache-king-health <?php echo $status['cache_writable'] && $status['dropin'] ? 'is-good' : 'is-warning'; ?>">
							<?php echo $status['cache_writable'] && $status['dropin'] ? esc_html__( 'Healthy', 'brightery-cache-king' ) : esc_html__( 'Needs attention', 'brightery-cache-king' ); ?>
						</span>
					</div>

					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<input type="hidden" name="action" value="brightery_cache_king_save_settings">
						<?php wp_nonce_field( 'brightery_cache_king_save_settings' ); ?>

						<?php $this->toggle( 'enabled', __( 'Enable full-page cache', 'brightery-cache-king' ), __( 'Anonymous HTML visits become reusable static files.', 'brightery-cache-king' ), $settings['enabled'] ); ?>
						<?php $this->toggle( 'direct_delivery', __( 'Direct static delivery', 'brightery-cache-king' ), __( 'On Apache and LiteSpeed, serve cached HTML without starting PHP.', 'brightery-cache-king' ), $settings['direct_delivery'] ); ?>
						<?php $this->toggle( 'gzip', __( 'Precompress with Gzip', 'brightery-cache-king' ), __( 'Store a compressed copy once, then reuse it on supported requests.', 'brightery-cache-king' ), $settings['gzip'] ); ?>
						<?php $this->toggle( 'auto_purge', __( 'Automatic smart purge', 'brightery-cache-king' ), __( 'Clear public cache after content, comments, menus, themes, or plugins change.', 'brightery-cache-king' ), $settings['auto_purge'] ); ?>

						<div class="brightery-cache-king-field">
							<label for="brightery-cache-king-browser-ttl"><?php esc_html_e( 'Browser cache lifetime', 'brightery-cache-king' ); ?></label>
							<div class="brightery-cache-king-input-suffix"><input id="brightery-cache-king-browser-ttl" name="browser_ttl" type="number" min="0" max="86400" step="60" value="<?php echo esc_attr( $settings['browser_ttl'] ); ?>"><span><?php esc_html_e( 'seconds', 'brightery-cache-king' ); ?></span></div>
							<p><?php esc_html_e( 'The static server cache itself has no timer; it is refreshed by automatic invalidation.', 'brightery-cache-king' ); ?></p>
						</div>

						<details class="brightery-cache-king-advanced">
							<summary><?php esc_html_e( 'Advanced safety rules', 'brightery-cache-king' ); ?></summary>
							<div class="brightery-cache-king-advanced-body">
								<?php $this->textarea( 'excluded_paths', __( 'Never cache these paths', 'brightery-cache-king' ), $settings['excluded_paths'], __( 'One path per line. Matching child URLs are excluded too.', 'brightery-cache-king' ) ); ?>
								<?php $this->textarea( 'ignored_query_args', __( 'Ignore these tracking parameters', 'brightery-cache-king' ), $settings['ignored_query_args'], __( 'Use a trailing * for prefixes, such as utm_*.', 'brightery-cache-king' ) ); ?>
								<?php $this->textarea( 'excluded_cookies', __( 'Bypass cache for these cookie prefixes', 'brightery-cache-king' ), $settings['excluded_cookies'], __( 'Logged-in, password, comment, session, and cart cookies are protected by default.', 'brightery-cache-king' ) ); ?>
							</div>
						</details>

						<div class="brightery-cache-king-actions"><button class="button button-primary button-hero" type="submit"><?php esc_html_e( 'Save and rebuild cache engine', 'brightery-cache-king' ); ?></button></div>
					</form>
				</main>

				<aside class="brightery-cache-king-sidebar">
					<section class="brightery-cache-king-panel">
						<div class="brightery-cache-king-panel-head"><div><h2><?php esc_html_e( 'Instant actions', 'brightery-cache-king' ); ?></h2><p><?php esc_html_e( 'Maintenance without command lines.', 'brightery-cache-king' ); ?></p></div></div>
						<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="brightery-cache-king-action-form">
							<input type="hidden" name="action" value="brightery_cache_king_build_home"><?php wp_nonce_field( 'brightery_cache_king_build_home' ); ?>
							<button class="button button-secondary" type="submit"><span class="dashicons dashicons-admin-home"></span><?php esc_html_e( 'Build homepage now', 'brightery-cache-king' ); ?></button>
						</form>
						<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="brightery-cache-king-action-form">
							<input type="hidden" name="action" value="brightery_cache_king_build_site"><?php wp_nonce_field( 'brightery_cache_king_build_site' ); ?>
							<button class="button button-secondary" type="submit"><span class="dashicons dashicons-controls-repeat"></span><?php esc_html_e( 'Build all static pages', 'brightery-cache-king' ); ?></button>
						</form>
						<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="brightery-cache-king-action-form">
							<input type="hidden" name="action" value="brightery_cache_king_clear_cache"><?php wp_nonce_field( 'brightery_cache_king_clear_cache' ); ?>
							<button class="button button-secondary" type="submit"><span class="dashicons dashicons-trash"></span><?php esc_html_e( 'Clear all cache', 'brightery-cache-king' ); ?></button>
						</form>
						<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="brightery-cache-king-action-form">
							<input type="hidden" name="action" value="brightery_cache_king_repair"><?php wp_nonce_field( 'brightery_cache_king_repair' ); ?>
							<button class="button button-secondary" type="submit"><span class="dashicons dashicons-admin-tools"></span><?php esc_html_e( 'Repair installation', 'brightery-cache-king' ); ?></button>
						</form>
						<?php if ( 'building' === ( isset( $progress['status'] ) ? $progress['status'] : '' ) ) : ?>
							<?php
							$build_progress_message = sprintf(
								/* translators: 1: number of completed pages, 2: total pages in the build. */
								__( '%1$d of %2$d pages built', 'brightery-cache-king' ),
								isset( $progress['completed'] ) ? $progress['completed'] : 0,
								isset( $progress['total'] ) ? $progress['total'] : 0
							);
							$build_queue_message = sprintf(
								/* translators: %d: number of pages remaining in the build queue. */
								__( '%d still queued', 'brightery-cache-king' ),
								$warm['queued']
							);
							?>
							<div class="brightery-cache-king-build-progress">
								<strong><?php echo esc_html( $build_progress_message ); ?></strong>
								<small><?php echo esc_html( $build_queue_message ); ?></small>
								<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><?php wp_nonce_field( 'brightery_cache_king_cancel_build' ); ?><input type="hidden" name="action" value="brightery_cache_king_cancel_build"><button class="button-link-delete" type="submit"><?php esc_html_e( 'Cancel build', 'brightery-cache-king' ); ?></button></form>
							</div>
						<?php endif; ?>
						<?php if ( ! empty( $last['time'] ) ) : ?>
							<?php
							$last_purge_message = sprintf(
								/* translators: %s: date and time when the cache was last cleared. */
								__( 'Last cleared: %s', 'brightery-cache-king' ),
								wp_date( 'M j, Y · H:i', $last['time'] )
							);
							?>
							<p class="brightery-cache-king-last-purge"><?php echo esc_html( $last_purge_message ); ?></p>
						<?php endif; ?>
					</section>

					<section class="brightery-cache-king-panel">
						<div class="brightery-cache-king-panel-head"><div><h2><?php esc_html_e( 'Integration check', 'brightery-cache-king' ); ?></h2><p><?php esc_html_e( 'Everything needed for early delivery.', 'brightery-cache-king' ); ?></p></div></div>
						<ul class="brightery-cache-king-checks">
							<?php $this->check( $status['wp_cache'], 'WP_CACHE' ); ?>
							<?php $this->check( $status['dropin'], 'advanced-cache.php', $status['dropin_conflict'] ? __( 'Owned by another plugin', 'brightery-cache-king' ) : '' ); ?>
							<?php $this->check( $status['cache_writable'], __( 'Writable cache directory', 'brightery-cache-king' ) ); ?>
							<?php $this->check( $status['direct'], __( 'Direct web-server rules', 'brightery-cache-king' ), __( 'Optional; early mode remains fast', 'brightery-cache-king' ), true ); ?>
							<?php $this->check( $warm['home_cached'], __( 'Static homepage file', 'brightery-cache-king' ), __( 'Use “Build homepage now” if missing', 'brightery-cache-king' ) ); ?>
							<?php $this->check( 'STATIC' === $verified, __( 'Verified zero-PHP homepage', 'brightery-cache-king' ), __( 'Build the homepage to run a fresh delivery test', 'brightery-cache-king' ), true ); ?>
						</ul>
						<?php $this->setup_messages( $messages ); ?>
					</section>
				</aside>
			</div>

			<section class="brightery-cache-king-panel brightery-cache-king-nginx-panel">
				<div class="brightery-cache-king-panel-head"><div><h2><?php esc_html_e( 'Nginx zero-PHP support', 'brightery-cache-king' ); ?></h2><p><?php esc_html_e( 'Apache rules are automatic. For Nginx, merge this generated block into the existing location / block, then test and reload Nginx.', 'brightery-cache-king' ); ?></p></div><span class="brightery-cache-king-server-badge"><?php echo esc_html( strtoupper( $status['server'] ) ); ?></span></div>
				<div class="brightery-cache-king-code-wrap"><textarea readonly spellcheck="false" aria-label="<?php esc_attr_e( 'Nginx configuration', 'brightery-cache-king' ); ?>"><?php echo esc_textarea( $status['nginx_rules'] ); ?></textarea><p><code>nginx -t &amp;&amp; systemctl reload nginx</code></p></div>
			</section>
		</div>
		<?php
	}

	/** @return void */
	private function stat_card( $label, $value, $good ) {
		?><div class="brightery-cache-king-stat"><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( $value ); ?></strong><i class="<?php echo $good ? 'is-good' : 'is-off'; ?>" aria-hidden="true"></i></div><?php
	}

	/** @return void */
	private function toggle( $name, $label, $description, $checked ) {
		?><label class="brightery-cache-king-toggle-row" for="brightery-cache-king-<?php echo esc_attr( $name ); ?>"><span><strong><?php echo esc_html( $label ); ?></strong><small><?php echo esc_html( $description ); ?></small></span><span class="brightery-cache-king-switch"><input id="brightery-cache-king-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" type="checkbox" value="1" <?php checked( $checked ); ?>><i></i></span></label><?php
	}

	/** @return void */
	private function textarea( $name, $label, $value, $description ) {
		?><div class="brightery-cache-king-field"><label for="brightery-cache-king-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label><textarea id="brightery-cache-king-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="6" spellcheck="false"><?php echo esc_textarea( $value ); ?></textarea><p><?php echo esc_html( $description ); ?></p></div><?php
	}

	/** @return void */
	private function check( $success, $label, $note = '', $optional = false ) {
		$class = $success ? 'is-good' : ( $optional ? 'is-neutral' : 'is-bad' );
		$icon  = $success ? 'yes-alt' : ( $optional ? 'minus' : 'warning' );
		?><li class="<?php echo esc_attr( $class ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span><div><strong><?php echo esc_html( $label ); ?></strong><?php if ( $note ) : ?><small><?php echo esc_html( $note ); ?></small><?php endif; ?></div></li><?php
	}

	/** @return void */
	private function setup_messages( $messages ) {
		if ( ! is_array( $messages ) || empty( $messages ) ) {
			return;
		}
		echo '<div class="brightery-cache-king-setup-messages">';
		foreach ( $messages as $message ) {
			if ( empty( $message['message'] ) ) {
				continue;
			}
			echo '<p class="is-' . esc_attr( isset( $message['type'] ) ? $message['type'] : 'info' ) . '">' . esc_html( $message['message'] ) . '</p>';
		}
		echo '</div>';
	}

	/** Render result notice from a known redirect code. */
	private function render_result_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This read-only value is set by this plugin's post-action redirect.
		$code = isset( $_GET['brightery_cache_king_notice'] ) ? sanitize_key( wp_unslash( $_GET['brightery_cache_king_notice'] ) ) : '';
		$notices = array(
			'saved'          => array( 'success', __( 'Settings saved and the cache engine was rebuilt.', 'brightery-cache-king' ) ),
			'saved_warning'  => array( 'warning', __( 'Settings were saved, but one integration needs attention below.', 'brightery-cache-king' ) ),
			'cleared'        => array( 'success', __( 'All cached pages were cleared.', 'brightery-cache-king' ) ),
			'clear_failed'   => array( 'error', __( 'The cache could not be completely cleared. Check directory permissions.', 'brightery-cache-king' ) ),
			'repaired'       => array( 'success', __( 'The cache integration was repaired.', 'brightery-cache-king' ) ),
			'repair_warning' => array( 'warning', __( 'Repair finished, but one integration still needs attention.', 'brightery-cache-king' ) ),
			'home_built'      => array( 'success', __( 'The homepage is now a static file and ready for direct delivery.', 'brightery-cache-king' ) ),
			'home_failed'     => array( 'error', __( 'The homepage build failed. Check the integration panel and WordPress loopback health.', 'brightery-cache-king' ) ),
			'build_started'   => array( 'success', __( 'The homepage is ready and all public pages and posts are queued for static generation.', 'brightery-cache-king' ) ),
			'build_failed'    => array( 'error', __( 'The static build could not start. Check loopback requests and cache permissions.', 'brightery-cache-king' ) ),
			'build_cancelled' => array( 'success', __( 'The pending static build was cancelled.', 'brightery-cache-king' ) ),
		);
		if ( isset( $notices[ $code ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $notices[ $code ][0] ) . ' is-dismissible"><p>' . esc_html( $notices[ $code ][1] ) . '</p></div>';
		}
	}

	/** Verify that the current user may manage plugin settings. */
	private function authorize() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this cache.', 'brightery-cache-king' ), '', array( 'response' => 403 ) );
		}
	}

	/** Redirect back to the plugin page. */
	private function redirect( $notice ) {
		wp_safe_redirect( add_query_arg( 'brightery_cache_king_notice', $notice, admin_url( 'admin.php?page=brightery-cache-king' ) ) );
		exit;
	}

	/** @return bool */
	private function has_error_message( $messages ) {
		foreach ( (array) $messages as $message ) {
			if ( isset( $message['type'] ) && in_array( $message['type'], array( 'error', 'warning' ), true ) ) {
				return true;
			}
		}
		return false;
	}
}
