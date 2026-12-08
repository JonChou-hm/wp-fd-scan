<?php
/**
 * Testimonials Post Type
 *
 * Registers the testimonials custom post type and category taxonomy.
 *
 * @package MobiusStudio\SweipeWidgets\PostTypes
 */

namespace MobiusStudio\SweipeWidgets\PostTypes;

/**
 * Testimonials post type class.
 */
class Testimonials extends AbstractPostType {

	/**
	 * Post type key.
	 *
	 * @var string
	 */
	protected string $post_type = 'sweipe_testimonials';

	/**
	 * Taxonomy key.
	 *
	 * @var string
	 */
	protected string $taxonomy = 'sweipe_testimonials_categories';

	/**
	 * Testimonials are quote fragments reused by widgets, not standalone pages.
	 * Single URLs and the archive are off unless a site opts in via
	 * `sweipe_post_type_publicly_queryable` / `sweipe_post_type_has_archive`.
	 *
	 * @var bool
	 */
	protected bool $publicly_queryable = false;

	/**
	 * Get the unique identifier for settings.
	 *
	 * @return string Unique ID.
	 */
	public function get_id(): string {
		return 'testimonials';
	}

	/**
	 * Get the human-readable label.
	 *
	 * @return string Label.
	 */
	public function get_label(): string {
		return __( 'Testimonials', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get the description.
	 *
	 * @return string Description.
	 */
	public function get_description(): string {
		return __( 'Display customer reviews and testimonials.', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Register the testimonials post type and taxonomy.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->register_taxonomy();
		$this->register_post_type();
	}

	/**
	 * Register the testimonials category taxonomy.
	 *
	 * @return void
	 */
	private function register_taxonomy(): void {
		// #566: the names are configurable (Sweipe → Post Types), as Portfolio's have been since #547.
		$labels = $this->get_taxonomy_labels(
			PostTypeSettings::name( $this->get_id(), 'taxonomy_label', __( 'Testimonial Category', 'sweipe-widgets-for-elementor' ) ),
			PostTypeSettings::name( $this->get_id(), 'taxonomy_label_plural', __( 'Testimonial Categories', 'sweipe-widgets-for-elementor' ) )
		);

		$args = $this->get_default_taxonomy_args( $labels );

		// #560: configurable, as the post type's own slug has been since #135.
		$args['rewrite'] = array( 'slug' => PostTypeSettings::taxonomy_slug( $this->get_id(), 'testimonial-category' ) );

		register_taxonomy( $this->taxonomy, array( $this->post_type ), $args );
	}

	/**
	 * Register the testimonials post type.
	 *
	 * @return void
	 */
	private function register_post_type(): void {
		$single = PostTypeSettings::name( $this->get_id(), 'label', __( 'Testimonial', 'sweipe-widgets-for-elementor' ) );
		$plural = PostTypeSettings::name( $this->get_id(), 'label_plural', __( 'Testimonials', 'sweipe-widgets-for-elementor' ) );
		$labels = $this->get_post_type_labels( $single, $plural );

		$args = $this->get_default_post_type_args( $labels );

		// A non-queryable post type cannot serve an archive; keep the two in sync.
		if ( ! $args['publicly_queryable'] ) {
			$args['has_archive'] = false;
		}

		$args['label']       = $single;
		$args['description'] = __( 'Testimonial Posts', 'sweipe-widgets-for-elementor' );
		$args['supports']    = array( 'title', 'editor', 'excerpt', 'author', 'thumbnail', 'custom-fields' );
		$args['taxonomies']  = array( $this->taxonomy );
		$args['menu_icon']   = 'dashicons-format-quote';
		// Round 5 (#135): `sweipe_post_types['testimonials']['slug']` overrides the URL segment;
		// empty (the default) keeps the historical `/testimonials/`.
		$args['rewrite']     = array( 'slug' => PostTypeSettings::slug( $this->get_id() ) );

		register_post_type( $this->post_type, $args );
	}
}
