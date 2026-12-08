<?php
/**
 * All-In-One Utilities → Tools → Duplicate Menu.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DuplicateMenu;

use WordTenance\AllInOneUtilities\Admin\Screens\ToolsScreen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A "Duplicate Menu" tab on the Tools screen with a simple "duplicate
 * this menu, call it ___" form. It used to be a submenu page of its own;
 * that address now redirects here. Uses `edit_theme_options` -- the same
 * capability WordPress itself requires for Appearance → Menus -- rather
 * than `manage_options`, since anyone who can edit menus should be able
 * to duplicate one.
 */
final class AdminPage {

	public const TAB         = 'duplicate-menu';
	public const LEGACY_PAGE = 'aiou-duplicate-menu';
	private const CAP        = 'edit_theme_options';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'aiou_tools_tabs', array( $this, 'add_tab' ) );
		add_action( 'aiou_tools_tab_' . self::TAB, array( $this, 'render' ) );
		add_action( 'admin_post_aiou_duplicate_menu', array( $this, 'handle_duplicate' ) );
		add_action( 'admin_page_access_denied', array( $this, 'redirect_legacy_page' ) );
	}

	/**
	 * Add the tab to the Tools screen.
	 *
	 * @param array<string, array<string, mixed>> $tabs Tools tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_tab( array $tabs ): array {

		if ( ! current_user_can( self::CAP ) ) {
			return $tabs;
		}

		$tabs[ self::TAB ] = array(
			'label'       => __( 'Duplicate Menu', 'all-in-one-utilities' ),
			'description' => __( 'Make a full copy of a navigation menu, for example to try changes without touching the live one.', 'all-in-one-utilities' ),
			'tips'        => array(
				__( 'The copy keeps every item, its order, and its parent/child structure.', 'all-in-one-utilities' ),
				__( 'The copy is not assigned to any menu location -- assign it under Appearance → Menus when it is ready.', 'all-in-one-utilities' ),
			),
			'priority'    => 17,
			'owner'       => 'free',
		);

		return $tabs;
	}

	/**
	 * Send the old submenu page's address to the tab.
	 *
	 * @return void
	 */
	public function redirect_legacy_page(): void {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect.
		if ( ! isset( $_GET['page'] ) || self::LEGACY_PAGE !== $_GET['page'] || ! current_user_can( self::CAP ) ) {
			return;
		}

		wp_safe_redirect( ToolsScreen::url( self::TAB ) );
		exit;
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {

		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		$notice = get_transient( 'aiou_duplicate_menu_notice_' . get_current_user_id() );
		delete_transient( 'aiou_duplicate_menu_notice_' . get_current_user_id() );

		$nav_menus = wp_get_nav_menus();

		?>
		<section class="aiou-settings-section aiou-tools__section" aria-labelledby="aiou-duplicate-menu-title">
			<h2 id="aiou-duplicate-menu-title"><?php esc_html_e( 'Duplicate Menu', 'all-in-one-utilities' ); ?></h2>
			<p class="aiou-muted"><?php esc_html_e( 'Creates a full copy of an existing menu -- items, order, and parent/child structure -- under a new name.', 'all-in-one-utilities' ); ?></p>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> inline is-dismissible"><p><?php echo wp_kses_post( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<?php if ( empty( $nav_menus ) ) : ?>
				<p><?php esc_html_e( "You haven't created any menus yet.", 'all-in-one-utilities' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="aiou_duplicate_menu" />
					<?php wp_nonce_field( 'aiou-duplicate-menu' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="aiou-duplicate-menu-source"><?php esc_html_e( 'Duplicate this menu', 'all-in-one-utilities' ); ?></label></th>
							<td>
								<select id="aiou-duplicate-menu-source" name="source">
									<?php foreach ( $nav_menus as $nav_menu ) : ?>
										<option value="<?php echo esc_attr( (string) $nav_menu->term_id ); ?>"><?php echo esc_html( $nav_menu->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="aiou-duplicate-menu-name"><?php esc_html_e( 'And call it', 'all-in-one-utilities' ); ?></label></th>
							<td><input type="text" id="aiou-duplicate-menu-name" name="new_menu_name" class="regular-text" required /></td>
						</tr>
					</table>
					<p class="submit">
						<button type="submit" class="aiou-btn">
							<span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
							<?php esc_html_e( 'Duplicate this menu', 'all-in-one-utilities' ); ?>
						</button>
					</p>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Handle the duplicate-menu form submission.
	 *
	 * @return void
	 */
	public function handle_duplicate(): void {

		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'all-in-one-utilities' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'aiou-duplicate-menu' );

		$redirect = wp_get_referer();
		$redirect = $redirect ? $redirect : ToolsScreen::url( self::TAB );

		$source_id = isset( $_POST['source'] ) ? absint( $_POST['source'] ) : 0;
		$new_name  = isset( $_POST['new_menu_name'] ) ? sanitize_text_field( wp_unslash( $_POST['new_menu_name'] ) ) : '';

		if ( ! $source_id || '' === $new_name ) {
			$this->notice( $redirect, 'error', __( 'Please choose a menu and enter a name for the new one.', 'all-in-one-utilities' ) );
		}

		$new_menu_id = MenuDuplicator::duplicate( $source_id, $new_name );

		if ( ! $new_menu_id ) {
			$this->notice( $redirect, 'error', __( 'There was a problem duplicating that menu. No action was taken.', 'all-in-one-utilities' ) );
		}

		$view_url = add_query_arg(
			array(
				'action' => 'edit',
				'menu'   => $new_menu_id,
			),
			admin_url( 'nav-menus.php' )
		);

		/* translators: %s: link to view the new menu */
		$this->notice( $redirect, 'success', sprintf( __( 'Menu duplicated. %s', 'all-in-one-utilities' ), '<a href="' . esc_url( $view_url ) . '">' . esc_html__( 'View', 'all-in-one-utilities' ) . '</a>' ) );
	}

	/**
	 * Store a one-time notice and redirect back to the screen.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $type     'success' or 'error'.
	 * @param string $message  Notice text (may include safe inline HTML, e.g. a link).
	 * @return never
	 */
	private function notice( string $redirect, string $type, string $message ) {
		set_transient(
			'aiou_duplicate_menu_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $redirect );
		exit;
	}
}
