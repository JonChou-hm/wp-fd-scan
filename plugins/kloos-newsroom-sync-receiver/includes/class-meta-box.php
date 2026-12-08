<?php
/**
 * Editor information for imported posts.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * On the edit screen of an imported post: where it came from (SPEC §69) and, when "lock imported posts" is on, a
 * warning that the central site manages it (SPEC §73). Editing is never blocked.
 */
final class Meta_Box {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_post', array( self::class, 'add' ) );
		add_action( 'admin_notices', array( self::class, 'lock_notice' ) );
	}

	/**
	 * Whether the post being edited was imported by this plugin.
	 *
	 * @return bool
	 */
	public static function is_editing_imported_post(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		return $post_id > 0 && self::is_imported( $post_id );
	}

	/**
	 * Whether a post has the import relation meta.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_imported( int $post_id ): bool {
		return '' !== (string) get_post_meta( $post_id, Importer::META_POST_ID, true );
	}

	/**
	 * Adds the box for imported posts.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function add( $post ): void {
		if ( ! $post instanceof WP_Post || ! self::is_imported( $post->ID ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		add_meta_box( 'knsrcv_source', __( 'Imported article', 'kloos-newsroom-sync-receiver' ), array( self::class, 'render' ), 'post', 'side', 'default' );
	}

	/**
	 * Renders the box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render( WP_Post $post ): void {
		$url = (string) get_post_meta( $post->ID, Importer::META_SOURCE_URL, true );

		$rows = array(
			__( 'Source site', 'kloos-newsroom-sync-receiver' ) => (string) get_post_meta( $post->ID, Importer::META_SITE, true ),
			__( 'Central post ID', 'kloos-newsroom-sync-receiver' ) => (string) get_post_meta( $post->ID, Importer::META_POST_ID, true ),
			__( 'Imported', 'kloos-newsroom-sync-receiver' )    => Admin::local_time( (string) get_post_meta( $post->ID, Importer::META_IMPORTED_AT, true ) ),
			__( 'Last update', 'kloos-newsroom-sync-receiver' ) => Admin::local_time( (string) get_post_meta( $post->ID, Importer::META_UPDATED_AT, true ) ),
			__( 'Original author', 'kloos-newsroom-sync-receiver' ) => (string) get_post_meta( $post->ID, Importer::META_AUTHOR_NAME, true ),
		);

		echo '<dl class="wns-source">';
		foreach ( $rows as $label => $value ) {
			if ( '' !== $value ) {
				printf( '<dt>%1$s</dt><dd>%2$s</dd>', esc_html( $label ), esc_html( $value ) );
			}
		}
		if ( '' !== $url ) {
			printf( '<dt>%1$s</dt><dd><a href="%2$s" rel="noopener noreferrer">%3$s</a></dd>', esc_html__( 'Central URL', 'kloos-newsroom-sync-receiver' ), esc_url( $url ), esc_html( $url ) );
		}
		echo '</dl>';
	}

	/**
	 * Warns on the edit screen of an imported post when locking is on.
	 *
	 * @return void
	 */
	public static function lock_notice(): void {
		if ( ! Settings::get( 'lock_imported_posts' ) || ! self::is_editing_imported_post() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && 'post' !== $screen->base ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__( 'This article is managed by the central site. Changes you make here can be overwritten the next time the central site updates it.', 'kloos-newsroom-sync-receiver' )
		);
	}
}
