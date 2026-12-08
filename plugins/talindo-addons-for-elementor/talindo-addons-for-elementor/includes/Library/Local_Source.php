<?php
namespace Xtra\Addons\Library;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local Source — reads xtra_template CPT posts and serves them in the Elementor template modal.
 */
class Local_Source extends \Elementor\TemplateLibrary\Source_Base {

	public function get_id(): string {
		return 'xtra-local';
	}

	public function get_title(): string {
		return esc_html__( 'My Xtra Templates', 'talindo-addons-for-elementor' );
	}

	public function register_data(): void {
		// Not needed for local source.
	}

	/**
	 * Return all local templates saved by this site.
	 *
	 * @param array $args Optional WP_Query override arguments.
	 * @return array
	 */
	public function get_items( $args = array() ): array {
		$query_args = wp_parse_args(
			$args,
			array(
				'post_type'      => 'xtra_template',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$posts = get_posts( $query_args );

		return array_map( array( $this, 'format_template_data' ), $posts );
	}

	/**
	 * Return a single local template by post ID.
	 *
	 * @param int|string $template_id WP post ID.
	 * @return array
	 */
	public function get_item( $template_id ): array {
		$post = get_post( absint( $template_id ) );

		if ( ! $post instanceof \WP_Post || 'xtra_template' !== $post->post_type ) {
			return array();
		}

		return $this->format_template_data( $post );
	}

	/**
	 * Return the full Elementor element content of a local template.
	 *
	 * @param array $args Must contain 'template_id'.
	 * @return array
	 */
	public function get_data( array $args ): array {
		$template_id = absint( $args['template_id'] ?? 0 );

		if ( ! $template_id ) {
			return array();
		}

		$post = get_post( $template_id );

		if ( ! $post instanceof \WP_Post || 'xtra_template' !== $post->post_type ) {
			return array();
		}

		$raw     = get_post_meta( $template_id, '_xtra_template_content', true );
		$content = json_decode( $raw, true );

		// Increment usage counter.
		$times_used = (int) get_post_meta( $template_id, '_xtra_template_times_used', true );
		update_post_meta( $template_id, '_xtra_template_times_used', $times_used + 1 );

		return is_array( $content ) ? $content : array();
	}

	/**
	 * Save a new local template via Saver.
	 *
	 * @param array $template_data Template data array.
	 * @return \WP_Error|int Post ID or WP_Error.
	 */
	public function save_item( $template_data ) {
		return Saver::instance()->save( (array) $template_data );
	}

	/**
	 * Update an existing local template via Saver.
	 *
	 * @param array $new_data Updated data array.
	 * @return bool
	 */
	public function update_item( $new_data ): bool {
		return Saver::instance()->update( (array) $new_data );
	}

	/**
	 * Delete a local template.
	 *
	 * @param int|string $template_id WP post ID.
	 * @return bool
	 */
	public function delete_template( $template_id ): bool {
		$post_id = absint( $template_id );

		if ( ! $post_id ) {
			return false;
		}

		if ( ! current_user_can( 'delete_posts' ) ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'xtra_template' !== $post->post_type ) {
			return false;
		}

		// Allow deletion only by the template author or users with delete_others_posts.
		$created_by = (int) get_post_meta( $post_id, '_xtra_template_created_by', true );
		if ( $created_by && get_current_user_id() !== $created_by && ! current_user_can( 'delete_others_posts' ) ) {
			return false;
		}

		return (bool) wp_delete_post( $post_id, true );
	}

	/**
	 * Export a local template (returns its raw content).
	 *
	 * @param int|string $template_id WP post ID.
	 * @return array
	 */
	public function export_template( $template_id ): array {
		return $this->get_data( array( 'template_id' => $template_id ) );
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Format a WP_Post into the template item schema expected by Elementor.
	 *
	 * @param \WP_Post $post Template post object.
	 * @return array
	 */
	private function format_template_data( \WP_Post $post ): array {
		$thumbnail = (string) get_post_meta( $post->ID, '_xtra_template_thumbnail', true );
		$tags_raw  = get_post_meta( $post->ID, '_xtra_template_tags', true );

		return array(
			'template_id' => $post->ID,
			'title'       => esc_html( $post->post_title ),
			'type'        => sanitize_text_field( get_post_meta( $post->ID, '_xtra_template_type', true ) ? get_post_meta( $post->ID, '_xtra_template_type', true ) : 'section' ),
			'thumbnail'   => $thumbnail ? esc_url( $thumbnail ) : '',
			'tags'        => is_array( $tags_raw ) ? array_map( 'sanitize_text_field', $tags_raw ) : array(),
			'created_by'  => absint( get_post_meta( $post->ID, '_xtra_template_created_by', true ) ),
			'times_used'  => absint( get_post_meta( $post->ID, '_xtra_template_times_used', true ) ),
			'created_at'  => $post->post_date,
			'source'      => $this->get_id(),
		);
	}
}
