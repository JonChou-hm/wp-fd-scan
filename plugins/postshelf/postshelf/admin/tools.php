<?php
/**
 * Tools > PostShelf screen and the "your lists were found" notice.
 *
 * Read-only: it counts what WP Show Posts left behind and explains that it
 * already works. Nothing is migrated, modified or deleted.
 *
 * @package PostShelf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Count existing lists per status with one prepared query.
 *
 * Works even if the post type is not registered (e.g. while debugging).
 *
 * @return array Status => count, plus 'total' (trash excluded from total).
 */
function postshelf_count_lists() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Small read-only count, shown on an admin screen only.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT post_status, COUNT(*) AS num FROM {$wpdb->posts} WHERE post_type = %s GROUP BY post_status",
			'wp_show_posts'
		)
	);

	$counts = array( 'total' => 0 );
	foreach ( (array) $rows as $row ) {
		$counts[ $row->post_status ] = (int) $row->num;
		if ( ! in_array( $row->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			$counts['total'] += (int) $row->num;
		}
	}
	return $counts;
}

/**
 * Count content (not revisions) that contains a piece of text.
 *
 * @param string $needle Text to look for, e.g. `[postshelf` or `<!-- wp:postshelf/list`.
 * @return int
 */
function postshelf_count_content_with( $needle ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only count on an admin screen.
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status IN ('publish','private','draft','future','pending') AND post_type <> 'revision' AND post_content LIKE %s",
			'%' . $wpdb->esc_like( $needle ) . '%'
		)
	);
}

/**
 * Count content that contains a given shortcode tag.
 *
 * @param string $tag Shortcode tag without brackets.
 * @return int
 */
function postshelf_count_shortcode_uses( $tag ) {
	return postshelf_count_content_with( '[' . $tag );
}

/**
 * Count content that contains the "PostShelf list" block.
 *
 * @return int
 */
function postshelf_count_block_uses() {
	return postshelf_count_content_with( '<!-- wp:postshelf/list' );
}

/**
 * Count classic widgets saved with the legacy `wpsp_widget` base ID.
 *
 * @return int
 */
function postshelf_count_widgets() {
	$widgets = get_option( 'widget_wpsp_widget', array() );
	if ( ! is_array( $widgets ) ) {
		return 0;
	}
	return count( array_filter( array_keys( $widgets ), 'is_int' ) );
}

add_action( 'admin_menu', 'postshelf_add_tools_page' );
/**
 * Add Tools > PostShelf.
 */
function postshelf_add_tools_page() {
	add_management_page( __( 'PostShelf', 'postshelf' ), __( 'PostShelf', 'postshelf' ), 'manage_options', 'postshelf-tools', 'postshelf_render_tools_page' );
}

/**
 * Draw the Tools > PostShelf screen.
 */
function postshelf_render_tools_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$counts   = postshelf_count_lists();
	$original = postshelf_original_active();
	$rows     = array(
		__( 'Lists found (not counting trash)', 'postshelf' ) => $counts['total'],
		__( 'Published lists', 'postshelf' )                 => isset( $counts['publish'] ) ? $counts['publish'] : 0,
		__( 'Lists in trash', 'postshelf' )                  => isset( $counts['trash'] ) ? $counts['trash'] : 0,
		__( 'Posts/pages using [wp_show_posts]', 'postshelf' ) => postshelf_count_shortcode_uses( 'wp_show_posts' ),
		__( 'Posts/pages using [postshelf]', 'postshelf' )   => postshelf_count_shortcode_uses( 'postshelf' ),
		__( 'Posts/pages using the PostShelf list block', 'postshelf' ) => postshelf_count_block_uses(),
		__( 'Classic widgets', 'postshelf' )                 => postshelf_count_widgets(),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'PostShelf', 'postshelf' ); ?></h1>

		<?php if ( $original ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php esc_html_e( 'WP Show Posts is still active. It keeps handling [wp_show_posts] and its edit screen. When you are ready, deactivate WP Show Posts: PostShelf takes over automatically, using the same lists and settings.', 'postshelf' ); ?>
			</p></div>
		<?php elseif ( $counts['total'] > 0 ) : ?>
			<div class="notice notice-success inline"><p>
				<?php esc_html_e( 'Your existing lists are already working with PostShelf. Nothing was copied or changed: PostShelf reads the same lists and settings that WP Show Posts saved.', 'postshelf' ); ?>
			</p></div>
		<?php endif; ?>

		<table class="widefat striped" style="max-width:40em">
			<tbody>
			<?php foreach ( $rows as $label => $number ) : ?>
				<tr><td><?php echo esc_html( $label ); ?></td><td><strong><?php echo esc_html( number_format_i18n( $number ) ); ?></strong></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Good to know', 'postshelf' ); ?></h2>
		<ul style="list-style:disc;padding-left:2em">
			<li><?php esc_html_e( 'No data migration is needed. Deactivating or deleting PostShelf never removes your lists.', 'postshelf' ); ?></li>
			<li><?php esc_html_e( 'If your theme calls wpsp_display() in PHP, it keeps working: PostShelf provides it on the front end while WP Show Posts is inactive. For new code, use postshelf_display().', 'postshelf' ); ?></li>
			<li><?php esc_html_e( 'Lists that already have a masonry or featured-post layout saved (from WP Show Posts Pro) keep showing it, as with WP Show Posts. Other Pro settings (AJAX pagination, social buttons, lightbox, colors) stay saved but are not used by PostShelf.', 'postshelf' ); ?></li>
		</ul>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=wp_show_posts' ) ); ?>"><?php esc_html_e( 'View lists', 'postshelf' ); ?></a>
		</p>
	</div>
	<?php
}

add_action( 'admin_notices', 'postshelf_lists_found_notice' );
/**
 * One-time, dismissible notice: "N lists from WP Show Posts were found and work".
 */
function postshelf_lists_found_notice() {
	if ( ! current_user_can( 'manage_options' ) || get_option( 'postshelf_notice_dismissed' ) ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'edit-wp_show_posts' ), true ) ) {
		return;
	}

	$counts = postshelf_count_lists();
	if ( $counts['total'] < 1 ) {
		return;
	}

	$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=postshelf_dismiss_notice' ), 'postshelf_dismiss_notice' );
	$tools   = admin_url( 'tools.php?page=postshelf-tools' );
	?>
	<div class="notice notice-info">
		<p>
			<?php
			if ( postshelf_original_active() ) {
				$message = sprintf(
					/* translators: %s: number of lists. */
					_n( 'PostShelf found %s existing WP Show Posts list. Deactivate WP Show Posts when you are ready and PostShelf will show it unchanged.', 'PostShelf found %s existing WP Show Posts lists. Deactivate WP Show Posts when you are ready and PostShelf will show them unchanged.', $counts['total'], 'postshelf' ),
					number_format_i18n( $counts['total'] )
				);
			} else {
				$message = sprintf(
					/* translators: %s: number of lists. */
					_n( 'PostShelf found %s existing WP Show Posts list. It is already working; nothing was changed.', 'PostShelf found %s existing WP Show Posts lists. They are already working; nothing was changed.', $counts['total'], 'postshelf' ),
					number_format_i18n( $counts['total'] )
				);
			}
			echo esc_html( $message );
			?>
		</p>
		<p>
			<a href="<?php echo esc_url( $tools ); ?>"><?php esc_html_e( 'Details', 'postshelf' ); ?></a> |
			<a href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'postshelf' ); ?></a>
		</p>
	</div>
	<?php
}

add_action( 'admin_post_postshelf_dismiss_notice', 'postshelf_dismiss_notice' );
/**
 * Remember that the notice was dismissed, then go back.
 */
function postshelf_dismiss_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'postshelf' ), 403 );
	}
	check_admin_referer( 'postshelf_dismiss_notice' );
	update_option( 'postshelf_notice_dismissed', 1, false );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	exit;
}
