<?php
/**
 * SEO column in post lists.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * List table column.
 */
class AriSEO_Columns {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Register columns for every post type with the box.
	 */
	public static function register() {
		foreach ( array_keys( AriSEO_Options::post_types() ) as $type ) {
			if ( 'attachment' === $type || ! AriSEO_Editor::enabled_for( $type ) || ! AriSEO_Roles::can_edit_seo() ) {
				continue;
			}
			add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'columns' ) );
			add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'cell' ), 10, 2 );
		}
	}

	/**
	 * Column styles on list screens.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( 'edit.php' === $hook ) {
			wp_enqueue_style( 'ariseo-admin', ARISEO_URL . 'assets/css/admin.css', array(), ARISEO_VERSION );
		}
	}

	/**
	 * Add the column after the title.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['ariseo'] = __( 'SEO', 'ariseo' );
			}
		}
		if ( ! isset( $out['ariseo'] ) ) {
			$out['ariseo'] = __( 'SEO', 'ariseo' );
		}
		return $out;
	}

	/**
	 * Print a cell.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Post ID.
	 */
	public static function cell( $col, $post_id ) {
		if ( 'ariseo' !== $col ) {
			return;
		}
		$score   = (int) AriSEO_Meta::post( $post_id, 'score' );
		$focus   = AriSEO_Meta::post( $post_id, 'focus' );
		$robots  = AriSEO_Meta::post( $post_id, 'noindex' );
		$type    = get_post_type( $post_id );
		$noindex = '1' === $robots || ( '' === $robots && AriSEO_Options::get( 'pt_' . $type . '_noindex' ) );
		echo '<div class="ariseo-col">';
		if ( $score ) {
			$level = $score >= 80 ? 'good' : ( $score >= 50 ? 'warn' : 'bad' );
			echo '<span class="ariseo-col__score is-' . esc_attr( $level ) . '"><span class="ariseo-dot" aria-hidden="true"></span>';
			/* translators: %d: score */
			echo '<span class="screen-reader-text">' . esc_html( sprintf( __( 'SEO score %d out of 100', 'ariseo' ), $score ) ) . '</span><span aria-hidden="true">' . esc_html( (string) $score ) . '</span></span>';
		} else {
			echo '<span class="ariseo-col__kw">' . esc_html__( 'Not analysed', 'ariseo' ) . '</span>';
		}
		if ( '' !== $focus ) {
			echo '<span class="ariseo-col__kw" title="' . esc_attr__( 'Focus keyphrase', 'ariseo' ) . '">' . esc_html( $focus ) . '</span>';
		}
		if ( $noindex ) {
			echo '<span class="ariseo-col__flag">' . esc_html__( 'noindex', 'ariseo' ) . '</span>';
		}
		echo AriSEO_Bulk::quick_edit_data( $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped in quick_edit_data().
		echo '</div>';
	}
}
