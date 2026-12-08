<?php
/**
 * Show IDs behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\ShowIds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds an "ID" column to every admin list table via the real, documented
 * `manage_{screen}_columns` family of hooks. Unlike the reference plugin
 * (which only ever hooked Posts and Pages by name, plus a Links Manager
 * UI removed from core by default since WP 3.5), this generalizes to
 * every public-ish post type the same way the reference already
 * generalized across taxonomies -- so a site's custom post types get an
 * ID column too, with no extra configuration.
 */
final class Feature {

	/**
	 * Column id used across every list table.
	 *
	 * @var string
	 */
	private const COLUMN = 'aiou_id';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_add_columns' ) );
	}

	/**
	 * Register the ID column (and its value) on every applicable screen.
	 *
	 * @return void
	 */
	public function maybe_add_columns(): void {

		if ( ! $this->is_enabled() ) {
			return;
		}

		foreach ( get_post_types( array( 'show_ui' => true ), 'names' ) as $post_type ) {

			if ( 'attachment' === $post_type ) {
				continue;
			}

			add_filter( "manage_edit-{$post_type}_columns", array( $this, 'add_column' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'echo_value' ), 10, 2 );
		}

		add_filter( 'manage_media_columns', array( $this, 'add_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'echo_value' ), 10, 2 );

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'names' ) as $taxonomy ) {
			add_filter( "manage_edit-{$taxonomy}_columns", array( $this, 'add_column' ) );
			add_filter( "manage_{$taxonomy}_custom_column", array( $this, 'return_value' ), 10, 3 );
		}

		add_filter( 'manage_users_columns', array( $this, 'add_column' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'return_value' ), 10, 3 );

		add_filter( 'manage_edit-comments_columns', array( $this, 'add_column' ) );
		add_action( 'manage_comments_custom_column', array( $this, 'echo_value' ), 10, 2 );

		add_action( 'admin_head', array( $this, 'print_column_width' ) );
	}

	/**
	 * Append the ID column header.
	 *
	 * @param array<string,string> $columns Existing columns.
	 * @return array<string,string>
	 */
	public function add_column( array $columns ): array {
		$columns[ self::COLUMN ] = __( 'ID', 'all-in-one-utilities' );
		return $columns;
	}

	/**
	 * Echo the ID, for hooks that render by side effect (`do_action`).
	 *
	 * @param string $column_name Column id.
	 * @param int    $object_id   Post/comment id.
	 * @return void
	 */
	public function echo_value( string $column_name, int $object_id ): void {
		if ( self::COLUMN === $column_name ) {
			echo esc_html( (string) $object_id );
		}
	}

	/**
	 * Return the ID, for hooks that render via a filter's return value.
	 *
	 * @param string $value       Existing column value.
	 * @param string $column_name Column id.
	 * @param int    $object_id   User/term id.
	 * @return string
	 */
	public function return_value( string $value, string $column_name, int $object_id ): string {
		return self::COLUMN === $column_name ? esc_html( (string) $object_id ) : $value;
	}

	/**
	 * Keep the new column narrow -- it only ever holds a short number.
	 *
	 * @return void
	 */
	public function print_column_width(): void {
		echo '<style>.column-' . esc_attr( self::COLUMN ) . '{width:60px;}</style>';
	}

	/**
	 * Whether the feature is on at all.
	 *
	 * @return bool
	 */
	private function is_enabled(): bool {
		return (bool) aiou_get_setting( 'admin', 'show_ids', 'enabled', 0 );
	}
}
