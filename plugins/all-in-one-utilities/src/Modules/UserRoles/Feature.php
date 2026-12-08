<?php
/**
 * Multiple User Roles behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\UserRoles;

use WordTenance\AllInOneUtilities\Admin\ProfileSection;

use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replaces the Users list table's single "Role" column with a "Roles"
 * column, and replaces the single-role dropdown on Add New User / Edit
 * User / own-profile pages with a checklist, on both single-site and
 * multisite installs.
 */
final class Feature {

	private const NONCE_ACTION = 'aiou-user-roles';
	private const NONCE_FIELD  = 'aiou_user_roles_nonce';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {

		add_filter( 'manage_users_columns', array( $this, 'replace_role_column' ), 11 );
		add_filter( 'manage_users_custom_column', array( $this, 'render_role_column' ), 10, 3 );

		ProfileSection::add( 'show_user_profile', array( $this, 'render_checklist' ), 'free', 10 );
		ProfileSection::add( 'edit_user_profile', array( $this, 'render_checklist' ), 'free', 10 );
		ProfileSection::add( 'user_new_form', array( $this, 'render_checklist' ), 'free', 10 );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		if ( is_multisite() ) {
			add_filter( 'signup_site_meta', array( $this, 'store_roles_in_signup_meta' ) );
			add_action( 'wpmu_activate_user', array( $this, 'apply_roles_after_activation' ), 10, 3 );
		} else {
			add_action( 'user_register', array( $this, 'save_roles' ) );
		}

		add_action( 'profile_update', array( $this, 'save_roles' ) );
	}

	/**
	 * Enqueue the tiny script that hides the native role dropdown.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {

		if ( 'user-edit.php' !== $hook_suffix && 'user-new.php' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script( 'aiou-user-roles', AIOU_URL . 'assets/js/user-roles.js', array(), AIOU_VERSION, true );
	}

	/**
	 * Swap the "Role" column for "Roles".
	 *
	 * @param array<string,string> $columns Existing columns.
	 * @return array<string,string>
	 */
	public function replace_role_column( array $columns ): array {
		unset( $columns['role'] );
		$columns['aiou_roles'] = __( 'Roles', 'all-in-one-utilities' );
		return $columns;
	}

	/**
	 * Render the "Roles" column content.
	 *
	 * @param string $output  Existing column HTML (should be empty).
	 * @param string $column  Column name.
	 * @param int    $user_id User id.
	 * @return string
	 */
	public function render_role_column( string $output, string $column, int $user_id ): string {

		if ( 'aiou_roles' !== $column ) {
			return $output;
		}

		$roles = Roles::for_user( $user_id );

		if ( empty( $roles ) ) {
			return '<span class="aiou-muted">' . esc_html__( 'None', 'all-in-one-utilities' ) . '</span>';
		}

		$links = array();

		foreach ( $roles as $slug => $label ) {
			$links[] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( add_query_arg( 'role', $slug, admin_url( 'users.php' ) ) ),
				esc_html( translate_user_role( $label ) )
			);
		}

		return implode( ', ', $links );
	}

	/**
	 * Render the roles checklist on the profile/add-new-user/edit-user screens.
	 *
	 * @param WP_User|string $user_or_type A WP_User on show/edit_user_profile, or a type string on user_new_form.
	 * @return void
	 */
	public function render_checklist( $user_or_type ): void {

		if ( ! Roles::current_user_can_manage() ) {
			return;
		}

		$user = $user_or_type instanceof WP_User ? $user_or_type : null;

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$roles      = Roles::editable();
		$user_roles = $user ? array_keys( Roles::for_user( $user->ID ) ) : array();

		?>
		<h3><?php esc_html_e( 'Roles', 'all-in-one-utilities' ); ?></h3>
		<?php ProfileSection::source_note( __( 'Multiple User Roles', 'all-in-one-utilities' ), 'users', 'user_roles' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'User roles', 'all-in-one-utilities' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'User roles', 'all-in-one-utilities' ); ?></legend>
						<?php foreach ( $roles as $slug => $label ) : ?>
							<label class="aiou-checkbox-row">
								<input type="checkbox" name="aiou_user_roles[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $user_roles, true ) ); ?> />
								<?php echo esc_html( translate_user_role( $label ) ); ?>
							</label>
						<?php endforeach; ?>
						<?php if ( empty( $roles ) ) : ?>
							<p class="description"><?php esc_html_e( 'No roles are available for you to assign.', 'all-in-one-utilities' ); ?></p>
						<?php endif; ?>
					</fieldset>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Validate the nonce/capability and pull the submitted role list.
	 *
	 * @return string[]|null Submitted (unsanitized-to-known-roles) role slugs, or null if the submission can't be trusted/authorized.
	 */
	private function roles_from_request(): ?array {

		if ( ! isset( $_POST[ self::NONCE_FIELD ] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return null;
		}

		if ( ! Roles::current_user_can_manage() ) {
			return null;
		}

		$submitted = isset( $_POST['aiou_user_roles'] ) ? (array) wp_unslash( $_POST['aiou_user_roles'] ) : array();

		return array_map( 'sanitize_key', $submitted );
	}

	/**
	 * Save roles for an existing user (profile update) or a newly
	 * registered user (single site only).
	 *
	 * @param int $user_id User id.
	 * @return void
	 */
	public function save_roles( int $user_id ): void {

		$roles = $this->roles_from_request();

		if ( null === $roles || ! current_user_can( 'promote_user', $user_id ) ) {
			return;
		}

		Roles::update( $user_id, $roles );
	}

	/**
	 * Multisite: stash the submitted roles in signup meta (the user doesn't
	 * exist yet at this point -- they're only in the `wp_signups` table
	 * pending activation).
	 *
	 * Only `$meta` is used; the other six arguments WordPress passes to this
	 * filter (domain, path, title, user, user_email, key) are accepted by
	 * the hook registration (`add_filter( ..., 10, 7 )`) but not declared
	 * here, since PHP simply drops extra arguments a callback doesn't
	 * declare parameters for.
	 *
	 * @param array $meta Signup meta.
	 * @return array
	 */
	public function store_roles_in_signup_meta( $meta ) {

		$roles = $this->roles_from_request();

		if ( empty( $roles ) ) {
			return $meta;
		}

		$meta['aiou_user_roles'] = $roles;

		return $meta;
	}

	/**
	 * Multisite: apply the roles stashed in signup meta once the user
	 * actually activates and a real account exists.
	 *
	 * @param int    $user_id  The newly activated user's id.
	 * @param string $password Password (unused).
	 * @param array  $meta     Signup meta.
	 * @return void
	 */
	public function apply_roles_after_activation( int $user_id, string $password, array $meta ): void {

		if ( ! empty( $meta['aiou_user_roles'] ) ) {
			Roles::update( $user_id, (array) $meta['aiou_user_roles'] );
		}
	}
}
