<?php
/**
 * A free BulCommerce account, activated by a free licence key — the same idea as the Pro licence, but
 * free. The merchant registers for free on the BulCommerce site (a link is shown), receives a
 * FREE-… key, and pastes it here; the plugin verifies it with the server and stores it.
 *
 * The key is the shared network key for the free edition: it answers the same
 * bulcommerce_guard_network_key filter the Pro licence answers (at a lower priority, so a Pro licence
 * always wins), so it powers both BulCommerce Guard and the settings-backup store.
 *
 * This class lives in the free core and names no paid class.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Account;

final class FreeLicense {

	public const OPTION = 'bulcom_account';

	/** Where the merchant registers for a free key. Filterable so the URL can change without a release. */
	public static function register_url(): string {
		return (string) apply_filters( 'bulcommerce_free_register_url', 'https://wpsupporting.com/bulcommerce-free/' );
	}

	public static function register(): void {
		// The free key is the shared network key for the free edition (Guard, backups). Added at priority
		// 20 — after the paid edition's filter (10) — so a Pro licence always wins and the free key only
		// fills in when there is none. Registered on the front-end too: Guard runs at checkout.
		add_filter( 'bulcommerce_guard_network_key', static fn( $key ) => '' !== (string) $key ? $key : self::key(), 20 );
		if ( is_admin() ) {
			add_action( 'admin_post_bulcom_account_activate', array( self::class, 'handle_activate' ) );
			add_action( 'admin_post_bulcom_account_deactivate', array( self::class, 'handle_deactivate' ) );
		}
	}

	/** @return array{key:string,email:string,activated_at:int} */
	public static function state(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'key'          => (string) ( $stored['key'] ?? '' ),
			'email'        => (string) ( $stored['email'] ?? '' ),
			'activated_at' => (int) ( $stored['activated_at'] ?? 0 ),
		);
	}

	public static function key(): string {
		return self::state()['key'];
	}

	public static function email(): string {
		return self::state()['email'];
	}

	public static function active(): bool {
		return '' !== self::key();
	}

	/** The last characters of the key, for showing which one is connected without revealing it. */
	public static function key_hint(): string {
		$key = self::key();
		return '' !== $key ? '····' . substr( $key, -4 ) : '';
	}

	/**
	 * The key for the shared network: the Pro licence when there is one, otherwise this site's free
	 * account key — read from the same filter Guard uses (which this class also answers).
	 */
	public static function network_key(): string {
		$key = (string) apply_filters( 'bulcommerce_guard_network_key', '' );
		return '' !== $key ? $key : self::key();
	}

	public static function has_network_key(): bool {
		return '' !== self::network_key();
	}

	/**
	 * Activate the free account with a key the merchant got from the BulCommerce site. Verifies it with
	 * the server and stores it only on success.
	 *
	 * @return array{ok:bool,error:string}
	 */
	public static function activate( string $key ): array {
		$key = trim( sanitize_text_field( $key ) );
		if ( '' === $key ) {
			return array( 'ok' => false, 'error' => __( 'Enter your free licence key.', 'bulcommerce' ) );
		}
		$result = AccountClient::verify( $key );
		if ( $result['ok'] ) {
			update_option( self::OPTION, array( 'key' => $key, 'email' => $result['email'], 'activated_at' => time() ), false );
		}
		return array( 'ok' => $result['ok'], 'error' => $result['error'] );
	}

	public static function deactivate(): void {
		AccountClient::deactivate( self::key() );
		delete_option( self::OPTION );
	}

	public static function handle_activate(): void {
		\BulCommerce\Admin\AdminApp::guard();
		check_admin_referer( 'bulcom_account_activate' );
		$key    = sanitize_text_field( wp_unslash( (string) ( $_POST['license_key'] ?? '' ) ) );
		$result = self::activate( $key );
		\BulCommerce\Admin\AdminApp::notice( $result['ok'] ? 'success' : 'error', $result['ok'] ? __( 'Your free BulCommerce account is active.', 'bulcommerce' ) : $result['error'] );
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	public static function handle_deactivate(): void {
		\BulCommerce\Admin\AdminApp::guard();
		check_admin_referer( 'bulcom_account_deactivate' );
		self::deactivate();
		\BulCommerce\Admin\AdminApp::notice( 'success', __( 'The free account has been disconnected from this site.', 'bulcommerce' ) );
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	/**
	 * The "connect your free account" panel: a link to register for free, and a field for the key.
	 * $intro says which feature is asking, so the panel makes sense on its screen.
	 */
	public static function render_connect( string $intro ): void {
		?>
		<div class="bulcom-card" style="max-width:560px">
			<h2 style="font-size:16px;margin:0 0 6px;display:flex;align-items:center;gap:8px"><span style="color:#2563eb;display:inline-flex" aria-hidden="true"><?php echo \BulCommerce\Admin\Icon::svg( 'key', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php esc_html_e( 'Activate your free BulCommerce account', 'bulcommerce' ); ?></h2>
			<p class="bulcom-muted" style="margin:0 0 12px;line-height:1.6"><?php echo esc_html( $intro ); ?> <?php esc_html_e( 'Register on the BulCommerce site - it is free - and paste the licence key you receive.', 'bulcommerce' ); ?></p>
			<p style="margin:0 0 14px"><a class="bulcom-btn bulcom-btn--soft" href="<?php echo esc_url( self::register_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Register for free', 'bulcommerce' ); ?> →</a></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bulcom_account_activate' ); ?>
				<input type="hidden" name="action" value="bulcom_account_activate">
				<div class="bulcom-field">
					<label for="bulcom-account-key"><?php esc_html_e( 'Free licence key', 'bulcommerce' ); ?></label>
					<input id="bulcom-account-key" type="text" name="license_key" autocomplete="off" spellcheck="false" placeholder="FREE-XXXXXXXX" required style="max-width:360px;font-family:ui-monospace,Menlo,monospace">
				</div>
				<div class="bulcom-savebar"><button class="bulcom-btn"><?php esc_html_e( 'Activate', 'bulcommerce' ); ?></button></div>
			</form>
		</div>
		<?php
	}

	/** A one-line "connected" note with a Disconnect button, for a feature's settings screen. */
	public static function render_status_line(): void {
		if ( ! self::active() ) {
			return; // a Pro site (network key from the licence) manages that on the Licence page instead
		}
		?>
		<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px">
			<span class="bulcom-muted"><?php echo esc_html( sprintf( /* translators: %s: the last characters of the key */ __( 'Free BulCommerce account: %s', 'bulcommerce' ), self::key_hint() ) ); ?></span>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Disconnect the free account from this site? Backups already on the server stay, but this site will need the key again to use them.', 'bulcommerce' ) ); ?>');">
				<?php wp_nonce_field( 'bulcom_account_deactivate' ); ?>
				<input type="hidden" name="action" value="bulcom_account_deactivate">
				<button class="bulcom-link-btn bulcom-muted" style="text-decoration:underline"><?php esc_html_e( 'Disconnect', 'bulcommerce' ); ?></button>
			</form>
		</div>
		<?php
	}
}
