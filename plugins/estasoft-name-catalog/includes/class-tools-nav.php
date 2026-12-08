<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Four admin pages (Diagnostics, Duplicates, Data Quality, Merge Terms) are maintenance
 * tools that belong together, but each already has its own well-tested render logic and
 * capability check. Rather than merging them into one page (real risk of regressing four
 * working features), only one - Diagnostics - stays visible in the sidebar, labeled
 * "Tools"; the other three are hidden from the menu via remove_submenu_page() (WordPress's
 * own standard technique: still reachable at their exact URL, just not cluttering the
 * sidebar) and all four render this shared strip of links so moving between them feels
 * like one area.
 */
class WPNED_Tools_Nav {

	private static $instance = null;

	/** The three pages kept fully working at their own URL, just hidden from the sidebar list. */
	const HIDDEN_FROM_MENU = array( 'wpned-duplicates', 'wpned-data-quality', 'wpned-merge-terms' );

	/**
	 * Separate from HIDDEN_FROM_MENU (a class constant, which cannot hold the result of
	 * a function call) so each label is still a literal __() call - needed for
	 * WordPress's string extraction tools to find it at all, since a label built from a
	 * variable at runtime is invisible to them.
	 *
	 * @return array<string,string> slug => translated label, in display order.
	 */
	private static function labels() {
		return array(
			'wpned-diagnostics'  => __( 'Overview', 'estasoft-name-catalog' ),
			'wpned-duplicates'   => __( 'Duplicates', 'estasoft-name-catalog' ),
			'wpned-data-quality' => __( 'Data Quality', 'estasoft-name-catalog' ),
			'wpned-merge-terms'  => __( 'Merge Terms', 'estasoft-name-catalog' ),
		);
	}

	/**
	 * The four pages don't all require the same capability (Overview and Merge Terms need
	 * manage_options; Duplicates and Data Quality only need edit_others_posts), so an
	 * Editor who can reach some of them but not all should only ever see tabs they can
	 * actually open - not a tab that leads to a permission wall.
	 *
	 * @return array<string,string> slug => capability.
	 */
	private static function capabilities() {
		return array(
			'wpned-diagnostics'  => 'manage_options',
			'wpned-duplicates'   => 'edit_others_posts',
			'wpned-data-quality' => 'edit_others_posts',
			'wpned-merge-terms'  => 'manage_options',
		);
	}

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'hide_from_sidebar' ), 999 );
	}

	/**
	 * Runs after every tools page has already registered itself (priority 999), so each
	 * of the three still exists and is fully reachable - it just no longer shows as its
	 * own sidebar entry under "Estasoft Name Catalog".
	 */
	public function hide_from_sidebar() {
		global $submenu, $title, $plugin_page;

		foreach ( self::HIDDEN_FROM_MENU as $slug ) {
			// WordPress looks a page's title up in the menu. Once the entry is removed there is
			// nothing to find, and with WP_DEBUG on PHP 8.1+ reports a deprecation on that screen,
			// so hand WordPress this page's own title before the entry goes.
			if ( $slug === $plugin_page && empty( $title ) && ! empty( $submenu['edit.php?post_type=wpned_name'] ) ) {
				foreach ( $submenu['edit.php?post_type=wpned_name'] as $item ) {
					if ( isset( $item[2], $item[3] ) && $slug === $item[2] ) {
						$title = $item[3];
					}
				}
			}
			remove_submenu_page( 'edit.php?post_type=wpned_name', $slug );
		}
	}

	/**
	 * @param string $active_slug One of the keys labels() returns.
	 */
	public static function render( $active_slug ) {
		$capabilities = self::capabilities();
		?>
		<nav class="nav-tab-wrapper wpned-tools-nav" aria-label="<?php esc_attr_e( 'Tools sections', 'estasoft-name-catalog' ); ?>">
			<?php foreach ( self::labels() as $slug => $label ) : ?>
				<?php if ( ! current_user_can( $capabilities[ $slug ] ) ) : ?>
					<?php continue; ?>
				<?php endif; ?>
				<a
					href="<?php echo esc_url( admin_url( 'edit.php?post_type=wpned_name&page=' . $slug ) ); ?>"
					class="nav-tab<?php echo $slug === $active_slug ? ' nav-tab-active' : ''; ?>"
					<?php echo $slug === $active_slug ? 'aria-current="page"' : ''; ?>
				><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
	}
}
