<?php
/**
 * Settings screen, secure connection flow, and dashboard widget.
 *
 * @package WarmupRocks
 */

defined( 'ABSPATH' ) || exit;

final class Warmup_Rocks_Admin {
	const CONNECT_TRANSIENT_PREFIX = 'warmup_rocks_connect_';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_warmup_rocks_connect', array( $this, 'connect' ) );
		add_action( 'admin_post_warmup_rocks_connect_callback', array( $this, 'connect_callback' ) );
		add_action( 'admin_post_warmup_rocks_now', array( $this, 'warm_now' ) );
		add_action( 'admin_post_warmup_rocks_review_choice', array( $this, 'review_choice' ) );
		add_action( 'admin_notices', array( $this, 'review_notice' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widget' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WARMUP_ROCKS_FILE ), array( $this, 'action_links' ) );
	}

	public function menu() {
		add_options_page( __( 'warmup.rocks', 'warmup-rocks' ), __( 'warmup.rocks', 'warmup-rocks' ), 'manage_options', 'warmup-rocks', array( $this, 'render' ) );
	}

	public function register_settings() {
		register_setting( 'warmup_rocks', Warmup_Rocks_API::OPTION_HOOK_URL, array( 'type' => 'string', 'sanitize_callback' => array( $this, 'sanitize_hook_url' ), 'default' => '' ) );
		register_setting( 'warmup_rocks', Warmup_Rocks_Plugin::OPTION_AUTO, array( 'type' => 'string', 'sanitize_callback' => function ( $value ) { return '1' === $value ? '1' : '0'; }, 'default' => '1' ) );
	}

	public function sanitize_hook_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( '' !== $url && ! Warmup_Rocks_API::validate_hook_url( $url ) ) {
			add_settings_error( Warmup_Rocks_API::OPTION_HOOK_URL, 'invalid_hook', __( 'Use a warmup.rocks Deploy Hook URL.', 'warmup-rocks' ) );
			return Warmup_Rocks_API::hook_url();
		}
		return untrailingslashit( $url );
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=warmup-rocks' ) ) . '">' . esc_html__( 'Settings', 'warmup-rocks' ) . '</a>' );
		return $links;
	}

	public function connect() {
		$this->require_admin( 'warmup_rocks_connect' );
		if ( 'https' !== wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) ) {
			$this->redirect_error( __( 'One-click connection requires an HTTPS WordPress site.', 'warmup-rocks' ) );
		}
		$state = wp_generate_password( 48, false, false );
		$callback = add_query_arg(
			array( 'action' => 'warmup_rocks_connect_callback', '_wpnonce' => wp_create_nonce( 'warmup_rocks_connect_callback' ) ),
			admin_url( 'admin-post.php' )
		);
		set_transient( self::CONNECT_TRANSIENT_PREFIX . get_current_user_id(), $state, 10 * MINUTE_IN_SECONDS );
		$url = add_query_arg(
			array( 'site_url' => home_url( '/' ), 'return_url' => $callback, 'state' => $state ),
			'https://warmup.rocks/app/'
		) . '#wordpress-connect?' . http_build_query(
			array( 'site_url' => home_url( '/' ), 'return_url' => $callback, 'state' => $state ),
			'', '&', PHP_QUERY_RFC3986
		);
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	public function connect_callback() {
		$this->require_admin( 'warmup_rocks_connect_callback' );
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$expected = get_transient( self::CONNECT_TRANSIENT_PREFIX . get_current_user_id() );
		delete_transient( self::CONNECT_TRANSIENT_PREFIX . get_current_user_id() );
		if ( ! is_string( $expected ) || ! hash_equals( $expected, $state ) ) {
			$this->redirect_error( __( 'The connection request expired or did not match. Please try again.', 'warmup-rocks' ) );
		}
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$result = Warmup_Rocks_API::exchange_connect_code( $code );
		if ( is_wp_error( $result ) || empty( $result['hook_url'] ) || ! Warmup_Rocks_API::validate_hook_url( $result['hook_url'] ) ) {
			$this->redirect_error( is_wp_error( $result ) ? $result->get_error_message() : __( 'warmup.rocks returned an invalid connection.', 'warmup-rocks' ) );
		}
		update_option( Warmup_Rocks_API::OPTION_HOOK_URL, untrailingslashit( $result['hook_url'] ), false );
		wp_safe_redirect( add_query_arg( 'warmup-connected', '1', admin_url( 'options-general.php?page=warmup-rocks' ) ) );
		exit;
	}

	public function warm_now() {
		$this->require_admin( 'warmup_rocks_now' );
		$result = Warmup_Rocks_API::trigger( 'manual-wordpress' );
		$key = is_wp_error( $result ) ? 'warmup-error' : 'warmup-started';
		if ( is_wp_error( $result ) ) set_transient( 'warmup_rocks_admin_notice', $result->get_error_message(), 60 );
		wp_safe_redirect( add_query_arg( $key, '1', admin_url( 'options-general.php?page=warmup-rocks' ) ) );
		exit;
	}

	public function review_choice() {
		$this->require_admin( 'warmup_rocks_review_choice' );
		$choice = isset( $_REQUEST['choice'] ) ? sanitize_key( wp_unslash( $_REQUEST['choice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'later' === $choice ) update_option( Warmup_Rocks_Plugin::OPTION_REVIEW_STATE, array( 'next_prompt_at' => time() + 30 * DAY_IN_SECONDS ), false );
		if ( 'never' === $choice || 'review' === $choice ) update_option( Warmup_Rocks_Plugin::OPTION_REVIEW_STATE, array( 'dismissed' => true ), false );
		if ( 'review' === $choice ) {
			wp_redirect( 'https://wordpress.org/support/plugin/warmup-rocks/reviews/#new-post' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}
		$redirect = wp_get_referer() ?: admin_url( 'options-general.php?page=warmup-rocks' );
		wp_safe_redirect( $redirect );
		exit;
	}

	public function review_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! Warmup_Rocks_API::hook_url() ) return;
		$installed = (int) get_option( Warmup_Rocks_Plugin::OPTION_INSTALLED_AT, time() );
		$state = get_option( Warmup_Rocks_Plugin::OPTION_REVIEW_STATE, array() );
		if ( time() < $installed + 7 * DAY_IN_SECONDS || ! empty( $state['dismissed'] ) || time() < (int) ( $state['next_prompt_at'] ?? 0 ) ) return;
		$status = get_transient( 'warmup_rocks_review_status' );
		if ( false === $status ) {
			$status = Warmup_Rocks_API::status();
			if ( ! is_wp_error( $status ) ) set_transient( 'warmup_rocks_review_status', $status, 6 * HOUR_IN_SECONDS );
		}
		if ( ! is_array( $status ) || empty( $status['review_eligible'] ) || (int) ( $status['completed_runs'] ?? 0 ) < 3 ) return;
		$action = admin_url( 'admin-post.php' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'How is warmup.rocks working for your site?', 'warmup-rocks' ) . '</strong></p><p>' . esc_html__( 'If you have a moment, share an honest review. It helps other WordPress users decide whether the plugin fits their site.', 'warmup-rocks' ) . '</p><p>';
		echo '<a class="button button-primary" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'warmup_rocks_review_choice', 'choice' => 'review' ), $action ), 'warmup_rocks_review_choice' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Leave an honest review', 'warmup-rocks' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'warmup_rocks_review_choice', 'choice' => 'later' ), $action ), 'warmup_rocks_review_choice' ) ) . '">' . esc_html__( 'Maybe later', 'warmup-rocks' ) . '</a> ';
		echo '<a href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'warmup_rocks_review_choice', 'choice' => 'never' ), $action ), 'warmup_rocks_review_choice' ) ) . '">' . esc_html__( 'Don’t ask again', 'warmup-rocks' ) . '</a></p></div>';
	}

	public function dashboard_widget() {
		if ( current_user_can( 'manage_options' ) && Warmup_Rocks_API::hook_url() ) wp_add_dashboard_widget( 'warmup_rocks_widget', __( 'warmup.rocks', 'warmup-rocks' ), array( $this, 'render_widget' ) );
	}

	public function render_widget() {
		$status = Warmup_Rocks_API::status();
		if ( is_wp_error( $status ) ) { echo '<p>' . esc_html( $status->get_error_message() ) . '</p>'; return; }
		$run = isset( $status['latest_run'] ) && is_array( $status['latest_run'] ) ? $status['latest_run'] : array();
		echo '<p><strong>' . esc_html( $status['project']['name'] ?? '' ) . '</strong><br>';
		echo esc_html( sprintf( __( '%1$s · %2$d URLs', 'warmup-rocks' ), ! empty( $status['project']['enabled'] ) ? __( 'Active', 'warmup-rocks' ) : __( 'Paused', 'warmup-rocks' ), (int) ( $status['project']['url_count'] ?? 0 ) ) ) . '</p>';
		if ( $run ) echo '<p>' . esc_html( sprintf( __( 'Latest run: %1$s · %2$d/%3$d hits', 'warmup-rocks' ), $run['status'] ?? '', (int) ( $run['hits'] ?? 0 ), (int) ( $run['requests'] ?? 0 ) ) ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'options-general.php?page=warmup-rocks' ) ) . '">' . esc_html__( 'Open settings', 'warmup-rocks' ) . '</a></p>';
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		$hook = Warmup_Rocks_API::hook_url();
		$status = $hook ? Warmup_Rocks_API::status() : null;
		?>
		<div class="wrap"><h1><?php esc_html_e( 'warmup.rocks', 'warmup-rocks' ); ?></h1>
		<p><?php esc_html_e( 'Warm your public pages at CDN edge locations after WordPress content changes.', 'warmup-rocks' ); ?></p>
		<?php $this->notices(); ?>
		<h2><?php esc_html_e( 'Connection', 'warmup-rocks' ); ?></h2>
		<?php if ( is_array( $status ) ) : ?>
			<p><span style="color:#008a20">●</span> <?php echo esc_html( sprintf( __( 'Connected to %s', 'warmup-rocks' ), $status['project']['name'] ?? '' ) ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Connect securely in your browser. Your Deploy Hook will not appear in the browser address.', 'warmup-rocks' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="warmup_rocks_connect"><?php wp_nonce_field( 'warmup_rocks_connect' ); ?><?php submit_button( __( 'Connect to warmup.rocks', 'warmup-rocks' ), 'primary', 'submit', false ); ?></form>
		<?php endif; ?>
		<form method="post" action="options.php"><?php settings_fields( 'warmup_rocks' ); ?>
		<table class="form-table" role="presentation"><tr><th scope="row"><?php esc_html_e( 'Automatic warming', 'warmup-rocks' ); ?></th><td><label><input type="hidden" name="<?php echo esc_attr( Warmup_Rocks_Plugin::OPTION_AUTO ); ?>" value="0"><input type="checkbox" name="<?php echo esc_attr( Warmup_Rocks_Plugin::OPTION_AUTO ); ?>" value="1" <?php checked( '1', get_option( Warmup_Rocks_Plugin::OPTION_AUTO, '1' ) ); ?>> <?php esc_html_e( 'Start a warming run after public content, taxonomy, theme, or plugin changes.', 'warmup-rocks' ); ?></label></td></tr></table>
		<details><summary><?php esc_html_e( 'Advanced: enter a Deploy Hook manually', 'warmup-rocks' ); ?></summary><p><input class="regular-text code" type="password" autocomplete="off" name="<?php echo esc_attr( Warmup_Rocks_API::OPTION_HOOK_URL ); ?>" value="<?php echo esc_attr( get_option( Warmup_Rocks_API::OPTION_HOOK_URL, '' ) ); ?>" placeholder="https://warmup.rocks/api/hooks/…"></p><p class="description"><?php esc_html_e( 'Treat this URL like a password.', 'warmup-rocks' ); ?></p></details>
		<?php submit_button(); ?></form>
		<?php if ( is_array( $status ) ) : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="warmup_rocks_now"><?php wp_nonce_field( 'warmup_rocks_now' ); ?><?php submit_button( __( 'Warm now', 'warmup-rocks' ), 'secondary', 'submit', false ); ?></form><?php endif; ?>
		<h2><?php esc_html_e( 'Detected sitemaps', 'warmup-rocks' ); ?></h2><ul><?php foreach ( Warmup_Rocks_Plugin::detected_sitemaps() as $sitemap ) : ?><li><code><?php echo esc_html( $sitemap ); ?></code></li><?php endforeach; ?></ul></div><?php
	}

	private function require_admin( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You are not allowed to do that.', 'warmup-rocks' ) );
		check_admin_referer( $nonce_action );
	}

	private function redirect_error( $message ) {
		set_transient( 'warmup_rocks_admin_notice', sanitize_text_field( $message ), 60 );
		wp_safe_redirect( add_query_arg( 'warmup-error', '1', admin_url( 'options-general.php?page=warmup-rocks' ) ) );
		exit;
	}

	private function notices() {
		if ( isset( $_GET['warmup-connected'] ) ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'WordPress is connected to warmup.rocks.', 'warmup-rocks' ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['warmup-started'] ) ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Warming request sent.', 'warmup-rocks' ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['warmup-error'] ) ) { $message = get_transient( 'warmup_rocks_admin_notice' ); delete_transient( 'warmup_rocks_admin_notice' ); echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ?: __( 'The request failed.', 'warmup-rocks' ) ) . '</p></div>'; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}
