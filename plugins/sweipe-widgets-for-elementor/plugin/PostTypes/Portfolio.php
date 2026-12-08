<?php
/**
 * Portfolio Post Type
 *
 * Registers the portfolio custom post type and category taxonomy.
 *
 * @package MobiusStudio\SweipeWidgets\PostTypes
 */

namespace MobiusStudio\SweipeWidgets\PostTypes;

/**
 * Portfolio post type class.
 */
class Portfolio extends AbstractPostType {

	/**
	 * Post type key.
	 *
	 * @var string
	 */
	protected string $post_type = 'sweipe_portfolio';

	/**
	 * Taxonomy key.
	 *
	 * @var string
	 */
	protected string $taxonomy = 'sweipe_portfolio_categories';

	/**
	 * Get the unique identifier for settings.
	 *
	 * @return string Unique ID.
	 */
	public function get_id(): string {
		return 'portfolio';
	}

	/**
	 * Get the human-readable label.
	 *
	 * @return string Label.
	 */
	public function get_label(): string {
		return __( 'Portfolio', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get the description.
	 *
	 * @return string Description.
	 */
	public function get_description(): string {
		return __( 'Showcase your work and projects with portfolio items.', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Register the portfolio post type and taxonomy.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->register_taxonomy();
		$this->register_post_type();
	}

	/**
	 * Register the portfolio category taxonomy.
	 *
	 * @return void
	 */
	private function register_taxonomy(): void {
		// #547: a site that renamed the post type renames what its terms are called too.
		$labels = $this->get_taxonomy_labels(
			PostTypeSettings::name( $this->get_id(), 'taxonomy_label', __( 'Portfolio Category', 'sweipe-widgets-for-elementor' ) ),
			PostTypeSettings::name( $this->get_id(), 'taxonomy_label_plural', __( 'Portfolio Categories', 'sweipe-widgets-for-elementor' ) )
		);

		$args = $this->get_default_taxonomy_args( $labels );

		// #560: configurable, as the post type's own slug has been since #135.
		$args['rewrite'] = array( 'slug' => PostTypeSettings::taxonomy_slug( $this->get_id(), 'portfolio-category' ) );

		register_taxonomy( $this->taxonomy, array( $this->post_type ), $args );
	}

	/**
	 * Register the portfolio post type.
	 *
	 * @return void
	 */
	private function register_post_type(): void {
		$single = PostTypeSettings::name( $this->get_id(), 'label', __( 'Portfolio', 'sweipe-widgets-for-elementor' ) );
		$plural = PostTypeSettings::name( $this->get_id(), 'label_plural', __( 'Portfolios', 'sweipe-widgets-for-elementor' ) );

		$labels = $this->get_post_type_labels( $single, $plural );

		$args = $this->get_default_post_type_args( $labels );

		$args['label']       = $plural;
		$args['description'] = __( 'Portfolio Posts', 'sweipe-widgets-for-elementor' );
		$args['supports']    = array( 'title', 'editor', 'excerpt', 'author', 'thumbnail', 'custom-fields', 'comments' );
		$args['taxonomies']  = array( $this->taxonomy );
		$args['menu_icon']   = 'dashicons-awards';
		// Round 5 (#135): `sweipe_post_types['portfolio']['slug']` overrides the URL segment;
		// empty (the default) keeps the historical `/portfolio/`.
		$args['rewrite']     = array( 'slug' => PostTypeSettings::slug( $this->get_id() ) );

		register_post_type( $this->post_type, $args );
	}
}
