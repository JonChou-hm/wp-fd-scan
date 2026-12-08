<?php
/**
 * Post Status.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Displays the vectorization status in the post list columns and exposes
 * it via the REST API so the block editor panel can read it.
 */
class Post_Status {

	/**
	 * Initializes the feature.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_fields' ) );

		if ( ! is_admin() ) {
			return;
		}

		// Defer column hook registration to admin_init so that CPTs registered
		// by other plugins are already available when we iterate over them.
		add_action( 'admin_init', array( __CLASS__, 'register_column_hooks' ) );
	}

	/**
	 * Registers list-table column hooks for every post type supported by the
	 * active vectorizers, including custom post types.
	 *
	 * Hooked to `admin_init` to guarantee all post types are registered first.
	 *
	 * @return void
	 */
	public static function register_column_hooks(): void {
		foreach ( Post_Vectorizer::get_all_supported_post_types() as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( __CLASS__, 'add_columns' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( __CLASS__, 'render_columns' ), 10, 2 );
		}
	}

	/**
	 * Registers a REST field exposing the vectorization status for all
	 * post types supported by the active vectorizers.
	 *
	 * @return void
	 */
	public static function register_fields(): void {
		$post_types = Post_Vectorizer::get_all_supported_post_types();

		register_rest_field(
			$post_types,
			'creator_assistant_hub_vectorizer_status',
			array(
				'get_callback' => array( __CLASS__, 'get_vectorizer_status' ),
				'schema'       => array(
					'description' => 'Vectorizer status for each enabled vectorizer.',
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'label' => array( 'type' => 'string' ),
							'value' => array( 'type' => array( 'string', 'null' ) ),
						),
					),
					'context'     => array( 'edit' ),
				),
			)
		);
	}

	/**
	 * Returns the vectorization status for a post.
	 *
	 * @param array $post_data The post object from the REST API.
	 *
	 * @return array List of vectorizer statuses, each with a label and a value
	 *               (ISO-8601 datetime string when vectorized, null otherwise).
	 */
	public static function get_vectorizer_status( array $post_data ): array {
		$statuses = array();

		foreach ( self::get_active_vectorizers() as $vectorizer ) {
			$value      = get_post_meta( $post_data['id'], Post_Vectorizer::get_post_meta_key( $vectorizer ), true );
			$statuses[] = array(
				'label' => Post_Vectorizer::get_vectorizer_label( $vectorizer ),
				'value' => $value ? $value : null,
			);
		}

		return $statuses;
	}

	/**
	 * The registered vectorizer strategies that some add-on actually requires
	 * - a strategy disabled by every add-on already returns an empty array
	 * from get_supported_post_types() (see Post_Chunk/Post_Summary/
	 * Knowledge_Chunk's own is_enabled() gate), so filtering on that is
	 * enough: no separate "is this active" check to keep in sync. Otherwise
	 * every site would see every registered strategy's label in this column
	 * (and in the REST field the editor panel reads), including ones with
	 * no consumer at all - permanently greyed out, never explained.
	 *
	 * @return string[] Vectorizer class names.
	 */
	private static function get_active_vectorizers(): array {
		return array_values(
			array_filter(
				Post_Vectorizer::get_vectorizers(),
				static function ( string $vectorizer ): bool {
					return ! empty( Post_Vectorizer::get_supported_post_types( $vectorizer ) );
				}
			)
		);
	}

	/**
	 * Adds the "C.A. Status" column to the post list table.
	 *
	 * @param array $columns Existing column definitions.
	 *
	 * @return array Updated column definitions.
	 */
	public static function add_columns( array $columns ): array {
		$columns['creator_assistant_hub_status'] = esc_html__( 'Vector Status', 'creator-assistant-hub' );

		return $columns;
	}

	/**
	 * Renders the vectorization status inside the custom column cell.
	 *
	 * @param string $column  The column slug being rendered.
	 * @param int    $post_id The current post ID.
	 *
	 * @return void
	 */
	public static function render_columns( string $column, int $post_id ): void {
		if ( 'creator_assistant_hub_status' !== $column ) {
			return;
		}

		$statuses = array();
		foreach ( self::get_active_vectorizers() as $vectorizer ) {
			$label    = Post_Vectorizer::get_vectorizer_label( $vectorizer );
			$meta_key = Post_Vectorizer::get_post_meta_key( $vectorizer );
			$value    = get_post_meta( $post_id, $meta_key, true );

			if ( $value ) {
				$statuses[] = sprintf(
					'<span style="color:green;" title="%s">%s ✓</span>',
					esc_attr( $value ),
					esc_html( $label )
				);
			} else {
				$statuses[] = sprintf(
					'<span style="color:#ccc;">%s</span>',
					esc_html( $label )
				);
			}
		}

		echo wp_kses(
			implode( ' | ', $statuses ),
			array(
				'span' => array(
					'style' => true,
					'title' => true,
				),
			)
		);
	}
}
