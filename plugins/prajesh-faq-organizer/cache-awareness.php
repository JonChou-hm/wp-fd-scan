<?php
/**
 * Editorial cache awareness; never purges or claims to inspect external caches.
 *
 * @package PrajeshFAQOrganizer
 */
defined( 'ABSPATH' ) || exit;
/** Records FAQ changes and explains their possible effect on page caches. */
final class PGFAQ_Cache_Awareness {
	const META = '_pgfaq_cache_change';
	/** Record actual content, visibility and title changes, including unpublishing. */
	public static function changed( $id, $after, $before ) {
		if ( PGFAQ_Plugin::TYPE !== $after->post_type || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return; }
		foreach ( array( 'post_title', 'post_content', 'post_status', 'post_password' ) as $field ) {
			if ( $after->$field !== $before->$field ) {
				update_post_meta(
					$id,
					self::META,
					array(
						'time'   => time(),
						'status' => $after->post_status,
					)
				);
				PGFAQ_Plugin::invalidate();
				break;
			}
		}
	}
	/** Display beside classic Publish/Update controls. */
	public static function submit_notice( $post ) {
		if ( ! $post || PGFAQ_Plugin::TYPE !== $post->post_type ) {
			return; }
		echo '<div class="misc-pub-section pgfaq-cache-notice"><strong>' . esc_html__( 'Shared answer · page caches', 'prajesh-faq-organizer' ) . '</strong><p>' . esc_html__( 'Updating or unpublishing this FAQ may leave an old answer in cached pages. Review all affected pages and refresh your page/CDN caches, then check while logged out.', 'prajesh-faq-organizer' ) . '</p><a href="#pgfaq-usage">' . esc_html__( 'Review affected pages below', 'prajesh-faq-organizer' ) . '</a></div>';
	}
	/** Explain potential stale output without falsely labelling a page verified. */
	public static function usage_notice( $post ) {
		$change = get_post_meta( $post->ID, self::META, true );
		echo '<div class="pgfaq-cache-impact"><strong>' . esc_html__( 'Cache check required after FAQ changes', 'prajesh-faq-organizer' ) . '</strong><p>' . esc_html__( 'Published pages below may still show an older cached answer, including after this FAQ is unpublished. These are potential affected pages, not verified stale-cache findings. Open each public page while logged out after refreshing the relevant page and CDN caches. No automatic cache purge is performed.', 'prajesh-faq-organizer' ) . '</p>';
		if ( is_array( $change ) && ! empty( $change['time'] ) ) {
			/* translators: %s: local date and time of the last FAQ change. */
			echo '<p>' . esc_html( sprintf( __( 'Last FAQ change: %s', 'prajesh-faq-organizer' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $change['time'] ) ) ) . '</p>';
		}
		echo '</div>';
	}
	/** Add the equivalent notice inside the block editor's publishing sidebar. */
	public static function assets() {
		$screen = get_current_screen();
		if ( ! $screen || PGFAQ_Plugin::TYPE !== $screen->post_type || ! $screen->is_block_editor() ) {
			return; }
		wp_enqueue_script( 'pgfaq-cache-editor', plugins_url( 'assets/cache-editor.js', __FILE__ ), array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-i18n' ), '0.2.9', true );
		wp_set_script_translations( 'pgfaq-cache-editor', 'prajesh-faq-organizer' );
	}
}
add_action( 'post_updated', array( 'PGFAQ_Cache_Awareness', 'changed' ), 10, 3 );
add_action( 'post_submitbox_misc_actions', array( 'PGFAQ_Cache_Awareness', 'submit_notice' ) );
add_action( 'admin_enqueue_scripts', array( 'PGFAQ_Cache_Awareness', 'assets' ) );
