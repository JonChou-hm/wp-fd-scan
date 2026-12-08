<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A "Funnel" is a lightweight container post (quickout_funnel) that groups
 * together an ordered set of quickout_step posts (landing, checkout,
 * thank-you) — each a real, public, Elementor/Gutenberg-editable post in its
 * own right. Saving a Funnel auto-creates its steps; see
 * class-quickout-step-cpt.php for that and for the funnel-linking metadata
 * convention (_quickout_funnel_id / _quickout_step_type / _quickout_step_order).
 */
class Quickout_Funnel_CPT {

	const POST_TYPE = 'quickout_funnel';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'edit_form_top', array( __CLASS__, 'render_edit_banner' ) );
	}

	/**
	 * The Funnel edit/add-new screen is otherwise plain WordPress
	 * post-editor chrome (title box + Publish box + our meta boxes) — this
	 * puts the same banner header every other Quickout admin screen uses
	 * at the top, so it doesn't look like a different, unstyled plugin.
	 */
	public static function render_edit_banner( $post ) {
		if ( self::POST_TYPE !== $post->post_type || ! class_exists( 'Quickout_Admin' ) ) {
			return;
		}

		Quickout_Admin::render_banner(
			'dashicons-filter',
			'auto-draft' === $post->post_status ? __( 'Add New Funnel', 'quickout' ) : __( 'Edit Funnel', 'quickout' ),
			__( 'Give it a name, then its Landing and Thank You steps are created automatically below.', 'quickout' )
		);
	}

	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Funnels', 'quickout' ),
					'singular_name'      => __( 'Funnel', 'quickout' ),
					'menu_name'          => __( 'Quickout', 'quickout' ),
					'add_new_item'       => __( 'Add New Funnel', 'quickout' ),
					'edit_item'          => __( 'Edit Funnel', 'quickout' ),
					'all_items'          => __( 'Funnels', 'quickout' ),
					'not_found'          => __( 'No funnels yet.', 'quickout' ),
				),
				'public'               => false,
				'show_ui'              => true,
				'show_in_menu'         => true,
				'menu_icon'            => 'dashicons-filter',
				'show_in_admin_bar'    => false,
				'capability_type'      => 'page',
				'map_meta_cap'         => true,
				'hierarchical'         => false,
				'supports'             => array( 'title' ),
				'has_archive'          => false,
				'rewrite'              => false,
				'query_var'            => false,
				'show_in_rest'         => false,
			)
		);
	}

	/**
	 * Ordered list of step page IDs for a funnel, e.g.
	 * [ 12 => 'landing', 14 => 'checkout', 15 => 'thankyou' ] sorted by step order.
	 */
	public static function get_steps( $funnel_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, pm_type.meta_value AS step_type, pm_order.meta_value AS step_order
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm_funnel ON pm_funnel.post_id = p.ID AND pm_funnel.meta_key = '_quickout_funnel_id'
				LEFT JOIN {$wpdb->postmeta} pm_type ON pm_type.post_id = p.ID AND pm_type.meta_key = '_quickout_step_type'
				LEFT JOIN {$wpdb->postmeta} pm_order ON pm_order.post_id = p.ID AND pm_order.meta_key = '_quickout_step_order'
				WHERE pm_funnel.meta_value = %d AND p.post_type = 'quickout_step' AND p.post_status IN ('publish','draft')
				ORDER BY CAST(pm_order.meta_value AS UNSIGNED) ASC",
				$funnel_id
			)
		);

		return $rows ? $rows : array();
	}

	/**
	 * Count of funnels that actually have at least one step assigned —
	 * used by the free-plan limiter.
	 */
	public static function count_funnels() {
		$funnels = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		return count( $funnels );
	}
}
