<?php
/**
 * Media Library integration: a "Used in" column and a warning before
 * permanently deleting media that is still in use.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Admin;

use SafeMediaCleaner\Index;
use SafeMediaCleaner\Plugin;
use SafeMediaCleaner\Quarantine;
use SafeMediaCleaner\Rest\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Media Library service. */
final class Media_Library {

	const COLUMN = 'safe_media_cleaner_used_in';

	/**
	 * Usage counts for the attachments on the current list page.
	 *
	 * @var array|null
	 */
	private $counts = null;

	/**
	 * Register WordPress hooks.
	 */
	public function init(): void {
		add_filter( 'manage_media_columns', array( $this, 'add_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the media usage column.
	 *
	 * @param array $columns Columns.
	 */
	public function add_column( array $columns ): array {
		if ( ! current_user_can( Plugin::capability() ) ) {
			return $columns;
		}
		$columns[ self::COLUMN ] = __( 'Used in', 'rapid-media-reclaim' );
		return $columns;
	}

	/**
	 * Render the usage status of a media item.
	 *
	 * @param string $column Column.
	 * @param int    $id Id.
	 */
	public function render_column( string $column, int $id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$url = Admin::page_url() . '#item=' . $id;

		if ( get_post_meta( $id, Quarantine::META, true ) ) {
			printf(
				'<a href="%s" class="smc-col smc-col--quarantined" data-smc-count="0">%s</a>',
				esc_url( $url ),
				esc_html__( 'In quarantine', 'rapid-media-reclaim' )
			);
			return;
		}
		if ( Index::generation() < 1 ) {
			printf( '<span class="smc-col smc-col--muted">%s</span>', esc_html__( 'Not scanned', 'rapid-media-reclaim' ) );
			return;
		}

		$count = $this->count( $id );
		$kept  = (bool) get_post_meta( $id, '_safe_media_cleaner_keep', true );
		if ( $count > 0 ) {
			$label = sprintf(
				/* translators: %s: number of places */
				_n( '%s place', '%s places', $count, 'rapid-media-reclaim' ),
				number_format_i18n( $count )
			);
		} elseif ( $kept ) {
			$label = __( 'Kept', 'rapid-media-reclaim' );
		} else {
			$label = __( 'Not used', 'rapid-media-reclaim' );
		}

		printf(
			'<a href="%1$s" class="smc-col%2$s" data-smc-count="%3$d">%4$s</a>',
			esc_url( $url ),
			$count > 0 ? '' : ' smc-col--muted',
			(int) $count,
			esc_html( $label )
		);
	}

	/**
	 * Enqueue the assets needed by this screen.
	 *
	 * @param string $hook Hook.
	 */
	public function enqueue( string $hook ): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			return;
		}

		$data = array(
			'restPath' => '/' . Controller::NS . '/usage',
			'pageUrl'  => Admin::page_url(),
			'scanned'  => Index::generation() > 0,
		);

		if ( 'upload.php' === $hook ) {
			wp_add_inline_style( 'common', '.fixed .column-' . self::COLUMN . '{width:9em}.smc-col--muted{color:#646970}' );
		} elseif ( 'post.php' === $hook ) {
			$post = get_post();
			if ( ! $post || 'attachment' !== $post->post_type ) {
				return;
			}
			$data['current'] = array(
				'id'    => (int) $post->ID,
				'count' => Index::generation() > 0 ? Index::usage_count( (int) $post->ID ) : 0,
			);
		} else {
			return;
		}

		wp_enqueue_script( 'rapid-media-reclaim-media-library', SAFE_MEDIA_CLEANER_URL . 'assets/js/media-library.js', array( 'wp-api-fetch', 'wp-i18n' ), Admin::asset_version( 'assets/js/media-library.js' ), true );
		wp_set_script_translations( 'rapid-media-reclaim-media-library', 'rapid-media-reclaim', SAFE_MEDIA_CLEANER_PATH . 'languages' );
		wp_add_inline_script( 'rapid-media-reclaim-media-library', 'window.safeMediaCleanerMediaLibrary = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Return the indexed reference count.
	 *
	 * @param int $id Id.
	 */
	private function count( int $id ): int {
		if ( null === $this->counts ) {
			global $wp_query;
			$ids          = $wp_query && ! empty( $wp_query->posts ) ? wp_list_pluck( $wp_query->posts, 'ID' ) : array();
			$this->counts = $ids ? Index::usage_counts( $ids ) : array();
		}
		if ( ! array_key_exists( $id, $this->counts ) ) {
			$this->counts[ $id ] = Index::usage_count( $id );
		}
		return (int) $this->counts[ $id ];
	}
}
