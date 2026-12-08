<?php
/**
 * All-In-One Utilities → Tools → Duplicate Posts.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DuplicatePosts;

use WordTenance\AllInOneUtilities\Admin\Menu;
use WordTenance\AllInOneUtilities\Admin\Screens\ToolsScreen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A "Duplicate Posts" tab on the Tools screen reviewing every duplicate pair
 * found with the current Settings → Duplicate Posts matching rules, with
 * clear "Remove"/"Keep" labels and a bulk "Move selected to Trash"
 * action -- nothing is ever deleted here without an explicit admin
 * selection and confirmation. Always registered (like Database Cleanup,
 * this is a tool, not a configurable behavior). It used to be a submenu
 * page of its own; that address now redirects here.
 */
final class AdminPage {

	public const TAB         = 'duplicate-posts';
	public const LEGACY_PAGE = 'aiou-duplicate-posts';
	private const CAP        = 'manage_options';
	private const PER_PAGE   = 20;

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'aiou_tools_tabs', array( $this, 'add_tab' ) );
		add_action( 'aiou_tools_tab_' . self::TAB, array( $this, 'render' ) );
		add_action( 'admin_post_aiou_duplicate_posts_delete', array( $this, 'handle_delete' ) );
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
			'label'       => __( 'Duplicate Posts', 'all-in-one-utilities' ),
			'description' => __( 'Find posts that share a title with another post of the same type, and move the extra copies to the Trash.', 'all-in-one-utilities' ),
			'tips'        => array(
				__( 'Which posts count as duplicates, and which copy is kept, follows the matching rules in Settings → Duplicate Posts.', 'all-in-one-utilities' ),
				__( 'Nothing is removed until you tick the pairs and confirm; removed posts go to the Trash, where they can be restored.', 'all-in-one-utilities' ),
			),
			'priority'    => 16,
			'owner'       => 'free',
		);

		return $tabs;
	}

	/**
	 * Send the old submenu page's address to the tab, keeping its page
	 * number.
	 *
	 * @return void
	 */
	public function redirect_legacy_page(): void {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect.
		if ( ! isset( $_GET['page'] ) || self::LEGACY_PAGE !== $_GET['page'] || ! current_user_can( self::CAP ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect.
		$paged = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 0;
		$url   = ToolsScreen::url( self::TAB );

		wp_safe_redirect( $paged > 1 ? add_query_arg( 'paged', $paged, $url ) : $url );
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

		$notice = get_transient( 'aiou_duplicate_posts_notice_' . get_current_user_id() );
		delete_transient( 'aiou_duplicate_posts_notice_' . get_current_user_id() );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

		$total       = DuplicateFinder::count();
		$total_pages = (int) ceil( $total / self::PER_PAGE );
		$pairs       = $total > 0 ? DuplicateFinder::find_pairs( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE ) : array();

		?>
		<section class="aiou-settings-section aiou-tools__section" aria-labelledby="aiou-duplicate-posts-title">
			<h2 id="aiou-duplicate-posts-title"><?php esc_html_e( 'Duplicate Posts', 'all-in-one-utilities' ); ?></h2>
			<p class="aiou-muted"><?php esc_html_e( 'Posts sharing an identical title with another post of the same type, based on the matching rules in Settings → Duplicate Posts.', 'all-in-one-utilities' ); ?></p>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> inline is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! DuplicateFinder::selected_post_types() ) : ?>
				<p>
					<?php esc_html_e( 'No post types are selected, so nothing is scanned.', 'all-in-one-utilities' ); ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', 'duplicates', admin_url( 'admin.php?page=' . Menu::SLUG . '-settings' ) ) ); ?>"><?php esc_html_e( 'Choose post types to scan', 'all-in-one-utilities' ); ?></a>
				</p>
			<?php elseif ( 0 === $total ) : ?>
				<p><?php esc_html_e( 'No duplicates found.', 'all-in-one-utilities' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aiou-confirm-form" data-confirm-message="<?php esc_attr_e( 'Move the selected posts to the Trash?', 'all-in-one-utilities' ); ?>">
					<input type="hidden" name="action" value="aiou_duplicate_posts_delete" />
					<?php wp_nonce_field( 'aiou-duplicate-posts-delete' ); ?>

					<?php if ( $total_pages > 1 ) : ?>
						<div class="tablenav top">
							<?php $this->pagination_links( $paged, $total_pages ); ?>
						</div>
					<?php endif; ?>

					<table class="wp-list-table widefat striped">
						<thead>
							<tr>
								<th class="check-column"></th>
								<th><?php esc_html_e( 'Remove', 'all-in-one-utilities' ); ?></th>
								<th><?php esc_html_e( 'Keep', 'all-in-one-utilities' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $pairs as $pair ) : ?>
								<?php
								$keeper        = get_post( $pair['org_id'] );
								$dupe_edit_url = get_edit_post_link( $pair['id'] );
								$dupe_edit_url = $dupe_edit_url ? $dupe_edit_url : '#';
								$org_edit_url  = get_edit_post_link( $pair['org_id'] );
								$org_edit_url  = $org_edit_url ? $org_edit_url : '#';
								?>
								<tr>
									<th scope="row" class="check-column"><input type="checkbox" name="pairs[]" value="<?php echo esc_attr( $pair['id'] . '|' . $pair['org_id'] ); ?>" /></th>
									<td>
										<a href="<?php echo esc_url( $dupe_edit_url ); ?>"><?php echo esc_html( $pair['title'] ); ?></a>
										<span class="aiou-id">#<?php echo esc_html( (string) $pair['id'] ); ?></span>
										<div class="aiou-muted"><?php echo esc_html( $this->meta_line( $pair['date'], $pair['author'] ) ); ?></div>
									</td>
									<td>
										<a href="<?php echo esc_url( $org_edit_url ); ?>"><?php echo esc_html( $keeper ? $keeper->post_title : $pair['title'] ); ?></a>
										<span class="aiou-id">#<?php echo esc_html( (string) $pair['org_id'] ); ?></span>
										<?php if ( $keeper ) : ?>
											<div class="aiou-muted"><?php echo esc_html( $this->meta_line( $keeper->post_date, get_the_author_meta( 'display_name', (int) $keeper->post_author ) ) ); ?></div>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<div class="aiou-duplicate-posts__actions">
						<button type="submit" class="aiou-btn aiou-btn--danger">
							<span class="dashicons dashicons-trash" aria-hidden="true"></span>
							<?php esc_html_e( 'Move selected to Trash', 'all-in-one-utilities' ); ?>
						</button>
					</div>
				</form>
			<?php endif; ?>
		</section>

		<section class="aiou-settings-section aiou-tools__section" aria-labelledby="aiou-duplicate-posts-activity">
			<h2 id="aiou-duplicate-posts-activity"><?php esc_html_e( 'Recent activity', 'all-in-one-utilities' ); ?></h2>
			<?php $log = array_slice( Feature::get_log(), 0, 10 ); ?>
			<?php if ( empty( $log ) ) : ?>
				<p class="aiou-muted"><?php esc_html_e( 'Nothing logged yet.', 'all-in-one-utilities' ); ?></p>
			<?php else : ?>
				<ul class="aiou-activity-list">
					<?php foreach ( $log as $entry ) : ?>
						<li><span class="aiou-muted"><?php echo esc_html( mysql2date( 'Y-m-d H:i', $entry['time'] ) ); ?></span> — <?php echo esc_html( $entry['message'] ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>

		<?php
		/**
		 * Fires after the activity log so Pro can add its own sections
		 * (e.g. managed 301 redirects) without a separate submenu page.
		 *
		 * @since 2.0.0
		 */
		do_action( 'aiou_duplicate_posts_sections' );
	}

	/**
	 * A compact "date · author" line.
	 *
	 * @param string $date   MySQL datetime.
	 * @param string $author Display name (may be empty).
	 * @return string
	 */
	private function meta_line( string $date, string $author ): string {

		$parts = array( mysql2date( get_option( 'date_format' ), $date ) );

		if ( '' !== $author ) {
			$parts[] = $author;
		}

		return implode( ' · ', $parts );
	}

	/**
	 * Render pagination links.
	 *
	 * @param int $paged       Current page.
	 * @param int $total_pages Total pages.
	 * @return void
	 */
	private function pagination_links( int $paged, int $total_pages ): void {

		if ( $total_pages < 2 ) {
			return;
		}

		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%', ToolsScreen::url( self::TAB ) ),
				'format'  => '',
				'current' => $paged,
				'total'   => $total_pages,
				'type'    => 'plain',
			)
		);

		if ( $links ) {
			echo '<div class="tablenav-pages">' . $links . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paginate_links() output is already escaped.
		}
	}

	/**
	 * Handle the "Move selected to Trash" bulk action.
	 *
	 * @return void
	 */
	public function handle_delete(): void {

		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'all-in-one-utilities' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'aiou-duplicate-posts-delete' );

		$redirect = wp_get_referer();
		$redirect = $redirect ? $redirect : ToolsScreen::url( self::TAB );

		$raw_pairs = isset( $_POST['pairs'] ) ? (array) wp_unslash( $_POST['pairs'] ) : array();

		if ( empty( $raw_pairs ) ) {
			$this->notice( $redirect, 'error', __( 'No duplicates were selected.', 'all-in-one-utilities' ) );
		}

		$removed = 0;

		foreach ( $raw_pairs as $raw_pair ) {

			$parts = explode( '|', (string) $raw_pair );

			if ( 2 !== count( $parts ) ) {
				continue;
			}

			$dupe_id = absint( $parts[0] );
			$org_id  = absint( $parts[1] );

			if ( ! DuplicateFinder::is_valid_pair( $dupe_id, $org_id ) ) {
				continue;
			}

			if ( DuplicateFinder::remove( $dupe_id, DuplicateFinder::force_delete(), $org_id ) ) {
				++$removed;
			}
		}

		/* translators: %d: number of duplicates removed */
		( new Feature() )->log( sprintf( __( 'Manually moved %d duplicate(s) to Trash.', 'all-in-one-utilities' ), $removed ) );

		/* translators: %d: number of duplicates removed */
		$this->notice( $redirect, 'success', sprintf( _n( '%d duplicate moved to Trash.', '%d duplicates moved to Trash.', $removed, 'all-in-one-utilities' ), $removed ) );
	}

	/**
	 * Store a one-time notice and redirect back to the screen.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $type     'success' or 'error'.
	 * @param string $message  Notice text.
	 * @return never
	 */
	private function notice( string $redirect, string $type, string $message ) {
		set_transient(
			'aiou_duplicate_posts_notice_' . get_current_user_id(),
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
