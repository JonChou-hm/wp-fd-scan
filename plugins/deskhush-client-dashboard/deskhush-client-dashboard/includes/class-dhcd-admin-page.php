<?php
defined( 'ABSPATH' ) || exit;

/**
 * Free admin screen (Settings → Deskhush Client Dashboard).
 */
class DHCD_Admin_Page {

	private DHCD_Experience $store;

	public function __construct( DHCD_Experience $store ) {
		$this->store = $store;
	}

	public function register_hooks(): void {
		add_action( 'admin_menu', [ $this, 'register_menus' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_init', [ $this, 'handle_save' ] );
		add_action( 'admin_init', [ $this, 'handle_starter_packs' ] );
	}

	public function register_menus(): void {
		// Freemius menu.slug deskhush-client-dashboard under options-general.php.
		add_options_page(
			__( 'Deskhush Client Dashboard', 'deskhush-client-dashboard' ),
			__( 'Deskhush Client Dashboard', 'deskhush-client-dashboard' ),
			'manage_options',
			'deskhush-client-dashboard',
			[ $this, 'render' ]
		);
	}

	public function enqueue_assets( string $hook ): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'deskhush-client-dashboard' !== $page && ! str_ends_with( $hook, '_page_deskhush-client-dashboard' ) ) {
			return;
		}
		wp_enqueue_style( 'dhcd-admin', DHCD_PLUGIN_URL . 'admin/css/admin.css', [], DHCD_VERSION );
	}

	public function handle_save(): void {
		if ( empty( $_POST['dhcd_save'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'dhcd_save_experience' );

		$prev = $this->store->get_all()[0] ?? DHCD_Experience::default_experience();

		$exp = DHCD_Experience::sanitize_experience(
			[
				'id'                    => 'default',
				'name'                  => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'roles'                 => isset( $_POST['roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['roles'] ) ) : [], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				'hidden_menus'          => isset( $_POST['hidden_menus'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['hidden_menus'] ) ) : [], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				'hidden_submenus'       => isset( $_POST['hidden_submenus'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['hidden_submenus'] ) ) : [], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				'login_redirect'       => isset( $_POST['login_redirect'] ) ? sanitize_text_field( wp_unslash( $_POST['login_redirect'] ) ) : '',
				// Preserve Pro fields when Free saves (Pro form fields are stripped from Free ZIP).
				'hidden_widgets'        => $prev['hidden_widgets'] ?? [],
				'welcome_enabled'       => ! empty( $prev['welcome_enabled'] ),
				'welcome_title'         => (string) ( $prev['welcome_title'] ?? '' ),
				'welcome_body'          => (string) ( $prev['welcome_body'] ?? '' ),
				'welcome_support_url'   => (string) ( $prev['welcome_support_url'] ?? '' ),
				'hide_notices'          => ! empty( $prev['hide_notices'] ),
				'activity_recent_posts' => ! empty( $prev['activity_recent_posts'] ),
				'activity_form_counts'  => ! empty( $prev['activity_form_counts'] ),
				'help_enabled'         => ! empty( $prev['help_enabled'] ),
				'help_title'           => (string) ( $prev['help_title'] ?? '' ),
				'help_body'            => (string) ( $prev['help_body'] ?? '' ),
			]
		);

		/**
		 * Pro merges widget/welcome/notice/activity fields from POST.
		 *
		 * @param array<string,mixed> $exp  Sanitized experience.
		 * @param array<string,mixed> $prev Previous.
		 */
		$exp = apply_filters( 'dhcd_sanitize_experience_save', $exp, $prev );

		$this->store->save_all( [ $exp ] );
		add_settings_error( 'dhcd', 'saved', __( 'Client experience saved.', 'deskhush-client-dashboard' ), 'updated' );
	}

	/**
	 * Free: apply a built-in Editor or Client starter pack to the current experience.
	 */
	public function handle_starter_packs(): void {
		if ( empty( $_POST['dhcd_apply_starter'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'dhcd_starter_packs' );

		$pack_key = sanitize_key( wp_unslash( $_POST['dhcd_starter_key'] ?? '' ) );
		$all      = $this->store->get_all();
		$exp      = $all[0] ?? DHCD_Experience::default_experience();
		$applied  = DHCD_Experience::apply_starter_pack( $exp, $pack_key );
		if ( null === $applied ) {
			add_settings_error( 'dhcd', 'starter_invalid', __( 'Unknown starter pack.', 'deskhush-client-dashboard' ), 'error' );
			return;
		}

		$this->store->save_all( [ $applied ] );
		$packs = DHCD_Experience::starter_packs();
		$label = $packs[ $pack_key ]['label'] ?? $pack_key;
		/* translators: %s: starter pack name */
		add_settings_error( 'dhcd', 'starter_applied', sprintf( __( 'Applied starter pack: %s', 'deskhush-client-dashboard' ), $label ), 'updated' );
	}

	public function render(): void {
		$exp   = $this->store->get_all()[0] ?? DHCD_Experience::default_experience();
		$roles = wp_roles()->roles;
		$menus = $this->get_menu_choices();
		?>
		<div class="wrap dhcd-admin">
			<h1><?php esc_html_e( 'Deskhush Client Dashboard', 'deskhush-client-dashboard' ); ?></h1>
			<?php settings_errors( 'dhcd' ); ?>
			<p class="dhcd-lead"><?php esc_html_e( 'Configure what client roles see in wp-admin. Nothing is hidden until you select roles or apply a starter pack. Administrators always keep a full admin. For cleaning promotional notices on your own screens, use Deskhush Notice Cleaner. For locking editable content regions, use Deskhush Client Editor.', 'deskhush-client-dashboard' ); ?></p>
			<?php if ( dhcd_fs()->is_free_plan() ) : ?>
				<p class="description dhcd-upgrade-hint">
					<?php esc_html_e( 'Pro (optional) adds dashboard widget control, activity summaries, a white-label welcome panel, notice reduction, industry widget packs, a per-role help panel, role pack templates, and experience export/import with a preset diff.', 'deskhush-client-dashboard' ); ?>
					<a href="<?php echo esc_url( dhcd_fs()->get_upgrade_url() ); ?>"><?php esc_html_e( 'Learn about Pro', 'deskhush-client-dashboard' ); ?></a>
				</p>
			<?php endif; ?>

			<?php
			$starters = DHCD_Experience::starter_packs();
			?>
			<div class="dhcd-card dhcd-starter-packs">
				<h2><?php esc_html_e( 'Starter packs', 'deskhush-client-dashboard' ); ?></h2>
				<p><?php esc_html_e( 'Built-in menu-hide templates for common client and editor handoffs. Applying a pack updates menus, submenus, and suggested roles below — no license required.', 'deskhush-client-dashboard' ); ?></p>
				<div class="dhcd-starter-grid">
					<?php foreach ( $starters as $key => $pack ) : ?>
						<div class="dhcd-starter-item">
							<h3><?php echo esc_html( $pack['label'] ); ?></h3>
							<p><?php echo esc_html( $pack['description'] ); ?></p>
							<p class="description"><?php esc_html_e( 'Read-only template', 'deskhush-client-dashboard' ); ?></p>
							<form method="post">
								<?php wp_nonce_field( 'dhcd_starter_packs' ); ?>
								<input type="hidden" name="dhcd_starter_key" value="<?php echo esc_attr( $key ); ?>">
								<?php submit_button( __( 'Apply pack', 'deskhush-client-dashboard' ), 'secondary', 'dhcd_apply_starter', false ); ?>
							</form>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<form method="post">
				<?php wp_nonce_field( 'dhcd_save_experience' ); ?>
				<div class="dhcd-card">
				<h2><?php esc_html_e( 'Client experience', 'deskhush-client-dashboard' ); ?></h2>
				<p><?php esc_html_e( 'Administrators always see the full admin. These settings apply only to the selected client roles.', 'deskhush-client-dashboard' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th><?php esc_html_e( 'Experience name', 'deskhush-client-dashboard' ); ?></th>
						<td><input type="text" name="name" class="regular-text" value="<?php echo esc_attr( $exp['name'] ); ?>"></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Apply to roles', 'deskhush-client-dashboard' ); ?></th>
						<td>
							<?php foreach ( $roles as $slug => $role ) : ?>
								<?php if ( 'administrator' === $slug ) { continue; } ?>
								<label style="display:block;">
									<input type="checkbox" name="roles[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $exp['roles'], true ) ); ?>>
									<?php echo esc_html( $role['name'] ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Hide menus', 'deskhush-client-dashboard' ); ?></th>
						<td>
							<?php foreach ( $menus['top'] as $slug => $label ) : ?>
								<label style="display:block;">
									<input type="checkbox" name="hidden_menus[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $exp['hidden_menus'], true ) ); ?>>
									<?php echo esc_html( $label ); ?> <code><?php echo esc_html( $slug ); ?></code>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Hide submenus', 'deskhush-client-dashboard' ); ?></th>
						<td>
							<?php foreach ( $menus['sub'] as $slug => $label ) : ?>
								<label style="display:block;">
									<input type="checkbox" name="hidden_submenus[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $exp['hidden_submenus'], true ) ); ?>>
									<?php echo esc_html( $label ); ?> <code><?php echo esc_html( $slug ); ?></code>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Login redirect', 'deskhush-client-dashboard' ); ?></th>
						<td>
							<input type="text" name="login_redirect" class="regular-text" value="<?php echo esc_attr( (string) ( $exp['login_redirect'] ?? '' ) ); ?>" placeholder="index.php">
							<p class="description"><?php esc_html_e( 'After login, send matching client roles here. Use a relative admin path (index.php) or a full URL on this site. Administrators are never redirected.', 'deskhush-client-dashboard' ); ?></p>
						</td>
					</tr>
					<?php do_action( 'dhcd_render_experience_pro_rows', $exp ); ?>
				</table>
				<?php submit_button( __( 'Save experience', 'deskhush-client-dashboard' ), 'primary', 'dhcd_save' ); ?>
				</div>
			</form>

			<?php do_action( 'dhcd_render_after_experience_form', $exp, $roles ); ?>
		</div>
		<?php
	}

	/**
	 * @return array{top: array<string,string>, sub: array<string,string>}
	 */
	private function get_menu_choices(): array {
		global $menu, $submenu;
		$top = [];
		$sub = [];

		if ( is_array( $menu ) ) {
			foreach ( $menu as $item ) {
				$slug = $item[2] ?? '';
				if ( ! $slug || str_starts_with( $slug, 'separator' ) ) {
					continue;
				}
				$top[ $slug ] = wp_strip_all_tags( $item[0] ?? $slug );
			}
		}

		if ( is_array( $submenu ) ) {
			foreach ( $submenu as $items ) {
				foreach ( $items as $item ) {
					$slug = $item[2] ?? '';
					if ( $slug ) {
						$sub[ $slug ] = wp_strip_all_tags( $item[0] ?? $slug );
					}
				}
			}
		}

		asort( $top );
		asort( $sub );
		return [ 'top' => $top, 'sub' => $sub ];
	}
}
