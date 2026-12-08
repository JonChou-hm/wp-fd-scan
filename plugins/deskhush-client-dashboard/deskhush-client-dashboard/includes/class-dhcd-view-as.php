<?php
defined( 'ABSPATH' ) || exit;

/**
 * Free: temporarily apply a client experience chrome to an administrator (read-only).
 * Complements Notice Cleaner’s menu-list “preview as role” — this changes live admin chrome.
 */
class DHCD_View_As {

	const META_KEY = 'dhcd_view_as_role';

	private DHCD_Experience $store;

	public function __construct( DHCD_Experience $store ) {
		$this->store = $store;
	}

	public function register_hooks(): void {
		add_action( 'admin_init', [ $this, 'handle_start' ], 1 );
		add_action( 'admin_init', [ $this, 'handle_exit' ], 1 );
		add_action( 'admin_init', [ $this, 'enforce_read_only' ], 2 );
		add_action( 'admin_notices', [ $this, 'render_banner' ] );
		add_action( 'dhcd_render_after_experience_form', [ $this, 'render_controls' ], 5, 2 );
	}

	/**
	 * Active view-as role slug, or empty.
	 */
	public static function current_role(): string {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$role = get_user_meta( get_current_user_id(), self::META_KEY, true );
		return is_string( $role ) ? sanitize_key( $role ) : '';
	}

	public static function is_active(): bool {
		return '' !== self::current_role();
	}

	public function handle_start(): void {
		if ( empty( $_POST['dhcd_start_view_as'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'dhcd_view_as' );

		$role = sanitize_key( wp_unslash( $_POST['dhcd_view_as_role'] ?? '' ) );
		if ( '' === $role || 'administrator' === $role ) {
			add_settings_error( 'dhcd', 'view_as_bad', __( 'Choose a non-administrator role to view as.', 'deskhush-client-dashboard' ), 'error' );
			return;
		}

		$roles = wp_roles()->roles;
		if ( empty( $roles[ $role ] ) ) {
			add_settings_error( 'dhcd', 'view_as_missing', __( 'That role does not exist.', 'deskhush-client-dashboard' ), 'error' );
			return;
		}

		update_user_meta( get_current_user_id(), self::META_KEY, $role );
		wp_safe_redirect( admin_url( 'index.php' ) );
		exit;
	}

	public function handle_exit(): void {
		if ( empty( $_REQUEST['dhcd_exit_view_as'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'dhcd_view_as' );
		delete_user_meta( get_current_user_id(), self::META_KEY );
		wp_safe_redirect( admin_url( 'options-general.php?page=deskhush-client-dashboard' ) );
		exit;
	}

	public function enforce_read_only(): void {
		if ( ! self::is_active() ) {
			return;
		}
		if ( ! empty( $_POST['dhcd_start_view_as'] ) || ! empty( $_REQUEST['dhcd_exit_view_as'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] )
			? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
			: 'GET';
		if ( 'POST' !== $method && empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		wp_die(
			esc_html__( 'View-as client is read-only. Exit view-as before saving changes.', 'deskhush-client-dashboard' ),
			esc_html__( 'Read-only preview', 'deskhush-client-dashboard' ),
			[ 'response' => 403 ]
		);
	}

	public function render_banner(): void {
		$role = self::current_role();
		if ( '' === $role ) {
			return;
		}
		$names = wp_roles()->get_names();
		$label = $names[ $role ] ?? $role;
		$exit  = wp_nonce_url(
			admin_url( 'options-general.php?page=deskhush-client-dashboard&dhcd_exit_view_as=1' ),
			'dhcd_view_as'
		);
		?>
		<div class="notice notice-warning dhcd-view-as-banner">
			<p>
				<?php
				printf(
					/* translators: %s: role display name */
					esc_html__( 'Viewing admin as client role: %s (read-only). Menu chrome matches that experience; your capabilities are unchanged.', 'deskhush-client-dashboard' ),
					'<strong>' . esc_html( translate_user_role( $label ) ) . '</strong>'
				);
				?>
				<a class="button button-small" href="<?php echo esc_url( $exit ); ?>"><?php esc_html_e( 'Exit view-as', 'deskhush-client-dashboard' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * @param array<string,mixed> $exp   Experience.
	 * @param array<string,mixed> $roles WP roles.
	 */
	public function render_controls( array $exp, array $roles ): void {
		unset( $exp );
		$active = self::current_role();
		?>
		<div class="dhcd-card dhcd-view-as">
			<h2><?php esc_html_e( 'View as client role', 'deskhush-client-dashboard' ); ?></h2>
			<p><?php esc_html_e( 'Temporarily apply this site’s client experience chrome to your admin (menus and related UI). Read-only — you keep administrator capabilities. Different from Notice Cleaner’s menu-list preview.', 'deskhush-client-dashboard' ); ?></p>
			<?php if ( $active ) : ?>
				<p>
					<?php
					printf(
						/* translators: %s: role slug */
						esc_html__( 'Currently viewing as: %s', 'deskhush-client-dashboard' ),
						'<code>' . esc_html( $active ) . '</code>'
					);
					?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'options-general.php?page=deskhush-client-dashboard&dhcd_exit_view_as=1' ), 'dhcd_view_as' ) ); ?>"><?php esc_html_e( 'Exit view-as', 'deskhush-client-dashboard' ); ?></a>
				</p>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'dhcd_view_as' ); ?>
					<select name="dhcd_view_as_role">
						<?php foreach ( $roles as $slug => $role ) : ?>
							<?php if ( 'administrator' === $slug ) { continue; } ?>
							<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $role['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Start view-as', 'deskhush-client-dashboard' ), 'secondary', 'dhcd_start_view_as', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
