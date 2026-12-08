<?php
namespace Xtra\Addons\Library;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saver — creates, updates, duplicates, and deletes local Xtra templates.
 * All mutations go through this class so security and sanitization are centralised.
 */
final class Saver {

	private static ?Saver $instance = null;

	/** Deepest element nesting that is stored. */
	const MAX_DEPTH = 60;

	/** Allowed template type values. */
	const ALLOWED_TYPES = array( 'page', 'section', 'block' );

	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	// -------------------------------------------------------------------------
	// Public API
	// -------------------------------------------------------------------------

	/**
	 * Save a new local template.
	 *
	 * @param array $data {
	 *     @type string $title   Template display name.
	 *     @type string $type    page | section | block.
	 *     @type array  $content Elementor element data.
	 *     @type array  $tags    Optional tag strings.
	 * }
	 * @return \WP_Error|int Post ID on success, WP_Error on failure.
	 */
	public function save( array $data ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new \WP_Error(
				'xtra_forbidden',
				esc_html__( 'Permission denied.', 'talindo-addons-for-elementor' ),
				array( 'status' => 403 )
			);
		}

		$title   = sanitize_text_field( $data['title'] ?? esc_html__( 'Untitled Template', 'talindo-addons-for-elementor' ) );
		$type    = $this->sanitize_type( $data['type'] ?? 'section' );
		$content = $this->sanitize_content( $data['content'] ?? array() );
		$tags    = $this->sanitize_tags( $data['tags'] ?? array() );

		$post_id = wp_insert_post(
			array(
				'post_title'  => wp_slash( $title ),
				'post_type'   => 'xtra_template',
				'post_status' => 'publish',
				'post_author' => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$this->write_meta( $post_id, $type, $content, $tags );

		/**
		 * Fires after a new Xtra template is saved.
		 *
		 * @param int    $post_id Template post ID.
		 * @param string $type    Template type.
		 */
		do_action( 'xtra_template_saved', $post_id, $type );

		return $post_id;
	}

	/**
	 * Update an existing local template.
	 *
	 * @param array $data {
	 *     @type int    $template_id Required. Post ID to update.
	 *     @type string $title       Optional new title.
	 *     @type string $type        Optional new type.
	 *     @type array  $content     Optional new content.
	 *     @type array  $tags        Optional new tags.
	 * }
	 * @return bool True on success, false on failure.
	 */
	public function update( array $data ): bool {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return false;
		}

		$post_id = absint( $data['template_id'] ?? 0 );

		if ( ! $post_id ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'xtra_template' !== $post->post_type ) {
			return false;
		}

		// Only the author or users with edit_others_posts may update.
		if ( get_current_user_id() !== (int) $post->post_author && ! current_user_can( 'edit_others_posts' ) ) {
			return false;
		}

		if ( isset( $data['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => wp_slash( sanitize_text_field( $data['title'] ) ),
				)
			);
		}

		if ( isset( $data['type'] ) ) {
			update_post_meta( $post_id, '_xtra_template_type', $this->sanitize_type( $data['type'] ) );
		}

		if ( isset( $data['content'] ) ) {
			update_post_meta( $post_id, '_xtra_template_content', wp_slash( (string) wp_json_encode( $this->sanitize_content( $data['content'] ) ) ) );
		}

		if ( isset( $data['tags'] ) ) {
			update_post_meta( $post_id, '_xtra_template_tags', $this->sanitize_tags( $data['tags'] ) );
		}

		if ( isset( $data['thumbnail'] ) ) {
			update_post_meta( $post_id, '_xtra_template_thumbnail', esc_url_raw( $data['thumbnail'] ) );
		}

		/**
		 * Fires after an existing Xtra template is updated.
		 *
		 * @param int $post_id Template post ID.
		 */
		do_action( 'xtra_template_updated', $post_id );

		return true;
	}

	/**
	 * Duplicate an existing local template.
	 *
	 * @param int $template_id Post ID to duplicate.
	 * @return \WP_Error|int New post ID on success, WP_Error on failure.
	 */
	public function duplicate( int $template_id ) {
		$original = get_post( $template_id );

		if ( ! $original instanceof \WP_Post || 'xtra_template' !== $original->post_type ) {
			return new \WP_Error(
				'xtra_not_found',
				esc_html__( 'Template not found.', 'talindo-addons-for-elementor' ),
				array( 'status' => 404 )
			);
		}

		$raw_content = get_post_meta( $template_id, '_xtra_template_content', true );
		$content     = json_decode( $raw_content, true );

		$new_data = array(
			'title'   => $original->post_title . ' ' . esc_html__( '(Copy)', 'talindo-addons-for-elementor' ),
			'type'    => get_post_meta( $template_id, '_xtra_template_type', true ) ? get_post_meta( $template_id, '_xtra_template_type', true ) : 'section',
			'content' => is_array( $content ) ? $content : array(),
			'tags'    => (array) get_post_meta( $template_id, '_xtra_template_tags', true ),
		);

		return $this->save( $new_data );
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Clean one level of the element tree.
	 *
	 * @param array $node  Elements or settings.
	 * @param int   $depth Current nesting level.
	 * @return array
	 */
	private function clean_node( array $node, int $depth ): array {
		if ( $depth > self::MAX_DEPTH ) {
			return array();
		}

		$clean = array();

		foreach ( $node as $key => $value ) {
			if ( is_string( $key ) ) {
				$key = (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $key );

				// Free-form code settings (for example Elementor Pro's "Custom CSS") are never stored.
				if ( '' === $key || false !== strpos( $key, 'custom_css' ) || false !== strpos( $key, 'custom_js' ) ) {
					continue;
				}
			}

			if ( is_array( $value ) ) {
				$clean[ $key ] = $this->clean_node( $value, $depth + 1 );
			} elseif ( is_string( $value ) ) {
				$clean[ $key ] = $this->clean_string( $key, $value );
			} elseif ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || is_null( $value ) ) {
				$clean[ $key ] = $value;
			}
		}

		return $clean;
	}

	/**
	 * URLs lose disallowed protocols (javascript:, data: …); markup is limited to what a post may contain.
	 *
	 * @param int|string $key   Setting name.
	 * @param string     $value Setting value.
	 */
	private function clean_string( $key, string $value ): string {
		$value = wp_check_invalid_utf8( $value );

		if ( is_string( $key ) && 'url' === substr( $key, -3 ) ) {
			return wp_kses_bad_protocol( wp_strip_all_tags( $value ), wp_allowed_protocols() );
		}

		return false === strpos( $value, '<' ) ? $value : wp_kses_post( $value );
	}

	/**
	 * Sanitize and validate a template type string.
	 *
	 * @param mixed $type Raw type value.
	 * @return string Sanitized type; defaults to 'section'.
	 */
	private function sanitize_type( $type ): string {
		$type = sanitize_key( (string) $type );
		return in_array( $type, self::ALLOWED_TYPES, true ) ? $type : 'section';
	}

	/**
	 * Sanitize template content. Content is stored as JSON — we accept arrays only, and every string in it is
	 * filtered so a saved template can never carry scripts, event handlers or custom code.
	 *
	 * @param mixed $content Raw content value.
	 * @return array
	 */
	private function sanitize_content( $content ): array {
		if ( is_string( $content ) ) {
			$decoded = json_decode( $content, true );
			$content = is_array( $decoded ) ? $decoded : array();
		}
		return is_array( $content ) ? $this->clean_node( $content, 0 ) : array();
	}

	/**
	 * Sanitize tags array.
	 *
	 * @param mixed $tags Raw tags value.
	 * @return string[]
	 */
	private function sanitize_tags( $tags ): array {
		return array_values(
			array_filter(
				array_map( 'sanitize_text_field', (array) $tags )
			)
		);
	}

	/**
	 * Write all post meta for a newly saved or duplicated template.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $type    Template type.
	 * @param array  $content Element data.
	 * @param array  $tags    Tag strings.
	 */
	private function write_meta( int $post_id, string $type, array $content, array $tags ): void {
		update_post_meta( $post_id, '_xtra_template_type', $type );
		update_post_meta( $post_id, '_xtra_template_content', wp_slash( (string) wp_json_encode( $content ) ) );
		update_post_meta( $post_id, '_xtra_template_tags', $tags );
		update_post_meta( $post_id, '_xtra_template_created_by', get_current_user_id() );
		update_post_meta( $post_id, '_xtra_template_times_used', 0 );
	}
}
