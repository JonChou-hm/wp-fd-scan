<?php
/**
 * Filters the Posts and Pages screens to published items that need a featured image.
 *
 * @package BPFIR
 */

defined( 'ABSPATH' ) || exit;

class BPFIR_List_Filter {

	/**
	 * Query argument that turns the filter on.
	 */
	const ARG = 'bpfir_missing';

	/**
	 * @var BPFIR_Assigner[] Assigners keyed by content type.
	 */
	private $assigners;

	/**
	 * @param BPFIR_Assigner[] $assigners Assigners keyed by content type.
	 */
	public function __construct( array $assigners ) {
		$this->assigners = $assigners;
	}

	/**
	 * @param string $type Content type.
	 * @return string The type's list screen, filtered.
	 */
	public static function url( $type ) {
		return add_query_arg(
			array(
				'post_type' => $type,
				self::ARG   => 1,
			),
			admin_url( 'edit.php' )
		);
	}

	public function register() {
		add_action( 'pre_get_posts', array( $this, 'flag_list_query' ) );
		add_filter( 'posts_clauses', array( $this, 'filter_clauses' ), 10, 2 );
		foreach ( array_keys( $this->assigners ) as $type ) {
			add_filter(
				"views_edit-{$type}",
				function ( $views ) use ( $type ) {
					return $this->add_view( $views, $type );
				}
			);
		}
	}

	/**
	 * Turns the filter on for the list screen's main query when the request asks for it.
	 *
	 * @param WP_Query $query Query.
	 */
	public function flag_list_query( $query ) {
		if ( ! $query->is_main_query() || ! self::requested() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $GLOBALS['pagenow'] ) || 'edit.php' !== $GLOBALS['pagenow'] ) {
			return;
		}
		if ( null !== $this->assigner_for( $query ) ) {
			$query->set( self::ARG, 1 );
		}
	}

	/**
	 * Limits a flagged query to the items that need an image.
	 *
	 * @param array    $clauses Query clauses.
	 * @param WP_Query $query   Query.
	 * @return array
	 */
	public function filter_clauses( $clauses, $query ) {
		$assigner = $query->get( self::ARG ) ? $this->assigner_for( $query ) : null;
		if ( null === $assigner ) {
			return $clauses;
		}
		global $wpdb;
		$needing           = $assigner->needing_image_clauses();
		$clauses['join']  .= $needing['join'];
		$clauses['where'] .= $needing['where'];
		if ( '' === $clauses['groupby'] ) {
			$clauses['groupby'] = "{$wpdb->posts}.ID";
		}
		return $clauses;
	}

	/**
	 * Adds the "Missing featured image" view to a list screen.
	 *
	 * @param array  $views Views, keyed by name.
	 * @param string $type  Content type of the screen.
	 * @return array
	 */
	public function add_view( $views, $type ) {
		if ( ! isset( $this->assigners[ $type ] ) || ! current_user_can( 'manage_options' ) ) {
			return $views;
		}
		$count  = $this->assigners[ $type ]->count_needing_image();
		$active = self::requested();
		if ( 0 === $count && ! $active ) {
			return $views;
		}
		$views[ self::ARG ] = sprintf(
			'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
			esc_url( self::url( $type ) ),
			$active ? ' class="current" aria-current="page"' : '',
			esc_html__( 'Missing featured image', 'thumbfill' ),
			esc_html( number_format_i18n( $count ) )
		);
		return $views;
	}

	/**
	 * @return bool True when the request asks for the filter.
	 */
	private static function requested() {
		return ! empty( $_GET[ self::ARG ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
	}

	/**
	 * @param WP_Query $query Query.
	 * @return BPFIR_Assigner|null Assigner for the query's single content type.
	 */
	private function assigner_for( $query ) {
		$type = $query->get( 'post_type' );
		return is_string( $type ) && isset( $this->assigners[ $type ] ) ? $this->assigners[ $type ] : null;
	}
}
