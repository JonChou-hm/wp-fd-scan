<?php
/**
 * Real Testimonials admin class file.
 *
 * @link http://shapedplugin.com
 * @since 2.0.0
 *
 * @package Testimonial_free.
 * @subpackage Testimonial_free/Admin.
 */

namespace ShapedPlugin\TestimonialFree\Admin;

use ShapedPlugin\TestimonialFree\Admin\DBUpdates;
use ShapedPlugin\TestimonialFree\Admin\AdminNotices\AdminNotices;
use ShapedPlugin\TestimonialFree\Blocks\Includes\BlocksHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The Admin class.
 */
class Admin {
	/**
	 * The class constructor.
	 *
	 * @since 1.0
	 */
	public function __construct() {
		add_filter( 'init', array( $this, 'register_testimonial_post_type' ) );
		add_filter( 'init', array( $this, 'register_shortcode_post_type' ) );
		add_action( 'admin_head', array( $this, 'spt_testimonial_form_admin_head' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ) );
		add_action( 'admin_footer-edit.php', array( $this, 'print_block_editor_shortcut' ) );
		add_action( 'widgets_init', array( $this, 'sp_testimonial_free_widget' ) );
		add_filter( 'use_block_editor_for_post_type', array( $this, 'sp_real_disable_block_editor_for_testimonial' ), 100, 2 );
		new DBUpdates();
		new AdminNotices();
	}

	/**
	 * Show the form add new button if post is less then one. Otherwise, Hide it.
	 *
	 * @since 2.6.8
	 */
	public function spt_testimonial_form_admin_head() {
		$screen               = get_current_screen();
		$count_published_form = wp_count_posts( 'spt_testimonial_form' )->publish;
		$count_draft_form     = wp_count_posts( 'spt_testimonial_form' )->draft;
		$count_pending_form   = wp_count_posts( 'spt_testimonial_form' )->pending;

		if ( 'spt_testimonial_form' === $screen->post_type && $count_published_form < '1' && $count_draft_form < '1' && $count_pending_form < '1' ) {
			?><script> jQuery(document).ready(function(){
					jQuery(".post-type-spt_testimonial_form .page-title-action").css({'visibility': 'visible', 'opacity': '1'});
				});</script>
			<?php
		}
	}

	/**
	 * Enqueue admin styles.
	 *
	 * The global stylesheet is tiny and targets elements that exist on every
	 * admin screen (the plugin's admin menu item and its admin notices). The
	 * screen specific stylesheet is limited to the plugin's own screens: any
	 * style enqueued on a block editor screen is copied into the editor iframe
	 * by WordPress, which triggers the "was added to the iframe incorrectly"
	 * warning and leaks admin styles into the post content.
	 *
	 * @return void
	 */
	public function admin_scripts() {
		if ( $this->is_plugin_classic_screen() ) {
			wp_enqueue_style( 'testimonial-free-admin', SP_TFREE_URL . 'Admin/assets/css/admin.min.css', array(), SP_TFREE_VERSION );
		}
		if ( $this->is_shortcodes_list_screen() ) {
			wp_add_inline_style( 'testimonial-free-admin', $this->get_block_editor_shortcut_style() );
		}
	}

	/**
	 * Offer a block editor shortcut beside "Add New View" on the Manage Views list table.
	 *
	 * The list table exposes no hook between its title and the "Add New View" link, so the
	 * anchor is printed in the footer and moved next to that button on the client.
	 * `rtpblock_inserter` makes the new page open with the inserter scrolled to the
	 * Real Testimonials block category.
	 *
	 * @since 4.0.0
	 * @return void
	 */
	public function print_block_editor_shortcut() {
		if ( ! $this->is_shortcodes_list_screen() || ! current_user_can( 'edit_pages' ) ) {
			return;
		}

		$shortcut = sprintf(
			'<a href="%1$s" class="sp-real-visual-block-editor-btn">%2$s</a>',
			esc_url( admin_url( 'post-new.php?post_type=page&rtpblock_inserter=true' ) ),
			esc_html__( 'Start With Testimonial Blocks', 'testimonial-free' )
		);

		wp_print_inline_script_tag(
			sprintf(
				'( function() {
					var addNew = document.querySelector( ".wrap .page-title-action" );
					if ( ! addNew || document.querySelector( ".sp-real-visual-block-editor-btn" ) ) {
						return;
					}
					addNew.insertAdjacentHTML( "afterend", %s );
				}() );',
				wp_json_encode( $shortcut )
			)
		);
	}

	/**
	 * Whether the request is rendering the Manage Views list table.
	 *
	 * @since 4.0.0
	 * @return bool
	 */
	private function is_shortcodes_list_screen() {
		$screen = get_current_screen();

		return $screen instanceof \WP_Screen && 'edit' === $screen->base && 'spt_shortcodes' === $screen->post_type;
	}

	/**
	 * Styles for the block editor shortcut button.
	 *
	 * Kept inline because the shortcut ships on a single screen and `admin.css` is mirrored
	 * by a hand-maintained `admin.min.css`.
	 *
	 * @since 4.0.0
	 * @return string
	 */
	private function get_block_editor_shortcut_style() {
		return '.sp-real-visual-block-editor-btn {
			position: relative;
			top: -3px;
			display: inline-flex;
			align-items: center;
			margin-inline-start: 8px;
			padding: 6px 12px;
			background: #1a74e4;
			border: 1px solid #1a74e4;
			border-radius: 4px;
			color: #fff;
			font: 600 13px/18px Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
			text-decoration: none;
			transition: background 0.2s ease;
		}
		.sp-real-visual-block-editor-btn:hover,
		.sp-real-visual-block-editor-btn:focus {
			background: #1565c0;
			border-color: #1565c0;
			color: #fff;
		}
		.sp-real-visual-block-editor-btn:focus {
			outline: 2px solid transparent;
			box-shadow: 0 0 0 1px #fff, 0 0 0 3px #1a74e4;
		}';
	}

	/**
	 * Whether the current admin screen belongs to this plugin.
	 *
	 * @since 3.1.18
	 *
	 * @return bool
	 */
	public function is_plugin_classic_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			return false;
		}

		// Block editor screens never need the admin styles; they are iframed.
		if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return false;
		}

		return true;
	}

	/**
	 * Register Shortcode Post Type
	 *
	 * @return void
	 */
	public function register_shortcode_post_type() {
		$capability = apply_filters( 'sp_tfree_ui_permission', 'manage_options' );

		$show_ui = current_user_can( $capability ) ? true : false;
		register_post_type(
			'spt_shortcodes',
			array(
				'label'              => __( 'Manage Views', 'testimonial-free' ),
				'description'        => __( 'Manage Views', 'testimonial-free' ),
				'public'             => false,
				'show_in_rest'       => true,
				'has_archive'        => false,
				'publicly_queryable' => false,
				'show_ui'            => $show_ui,
				'show_in_menu'       => 'edit.php?post_type=spt_testimonial',
				'hierarchical'       => false,
				'query_var'          => false,
				'supports'           => array( 'title' ),
				'capability_type'    => 'post',
				'capabilities'       => self::post_type_capabilities( $capability ),
				'map_meta_cap'       => true,
				'labels'             => array(
					'name'               => __( 'Manage Views', 'testimonial-free' ),
					'singular_name'      => __( 'Manage View', 'testimonial-free' ),
					'menu_name'          => __( 'Manage Views', 'testimonial-free' ),
					'add_new'            => __( 'Add New', 'testimonial-free' ),
					'add_new_item'       => __( 'Add New View', 'testimonial-free' ),
					'edit'               => __( 'Edit', 'testimonial-free' ),
					'edit_item'          => __( 'Edit View', 'testimonial-free' ),
					'new_item'           => __( 'New View', 'testimonial-free' ),
					'search_items'       => __( 'Search View', 'testimonial-free' ),
					'not_found'          => __( 'No View Found', 'testimonial-free' ),
					'not_found_in_trash' => __( 'No View Found in Trash', 'testimonial-free' ),
					'parent'             => __( 'Parent View', 'testimonial-free' ),
				),
			)
		);

		register_post_type(
			'spt_testimonial_form',
			array(
				'label'               => __( 'Form', 'testimonial-free' ),
				'description'         => __( 'Generate forms for Frontend.', 'testimonial-free' ),
				'public'              => false,
				'has_archive'         => false,
				'publicaly_queryable' => false,
				// Hide the Testimonial Form submenu + edit screens when the module is off.
				'show_ui'             => $show_ui && BlocksHelper::is_active_module( 'testimonial_form' ),
				'show_in_menu'        => 'edit.php?post_type=spt_testimonial',
				'hierarchical'        => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'capabilities'        => self::post_type_capabilities( $capability ),
				'map_meta_cap'        => true,
				'labels'              => array(
					'name'               => __( 'Testimonial Form', 'testimonial-free' ),
					'singular_name'      => __( 'Testimonial Form', 'testimonial-free' ),
					'menu_name'          => __( 'Testimonial Form', 'testimonial-free' ),
					'add_new'            => __( 'Add New', 'testimonial-free' ),
					'add_new_item'       => __( 'Add New Form', 'testimonial-free' ),
					'edit'               => __( 'Edit', 'testimonial-free' ),
					'edit_item'          => __( 'Edit Form', 'testimonial-free' ),
					'new_item'           => __( 'New Form', 'testimonial-free' ),
					'search_items'       => __( 'Search Forms', 'testimonial-free' ),
					'not_found'          => __( 'No Form Found', 'testimonial-free' ),
					'not_found_in_trash' => __( 'No Form Found in Trash', 'testimonial-free' ),
					'parent'             => __( 'Parent Form', 'testimonial-free' ),
				),
			)
		);

		add_action( 'pre_post_update', array( $this, 'testimonial_form_limit' ), 10, 2 );
	}

	/**
	 *
	 * Register testimonial post type for this plugin.
	 *
	 * @param int    $post_id Post ID.
	 * @param object $post Form post.
	 * @return void
	 */
	public function testimonial_form_limit( $post_id, $post ) {
		// Check if the post type is 'spt_testimonial_form'.
		if ( 'spt_testimonial_form' === get_post_type( $post_id ) ) {

			// Check if the user has already published a post of this type.
			$existing_forms = get_posts(
				array(
					'post_type'   => 'spt_testimonial_form',
					'fields'      => 'ids',
					'post_status' => 'any',
				)
			);

			// If the user has already published a post, display an error message and prevent the update.
			if ( count( $existing_forms ) > 0 && $post_id !== $existing_forms[0] ) {
				wp_die( esc_html__( 'You are only allowed to have one form in lite version.', 'testimonial-free' ) );
			}
		}
	}

	/**
	 * Force the classic editor on the testimonial post type.
	 *
	 * The whole testimonial UI lives in the "Testimonial Options" metabox
	 * (reviewer details, rating, custom fields), which the block editor pushes
	 * into a collapsed compatibility panel. The post type keeps `show_in_rest`
	 * so REST consumers are unaffected — only the editor changes.
	 *
	 * @since 3.1.17
	 *
	 * @param bool   $use_block_editor Whether the block editor is enabled.
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	public function sp_real_disable_block_editor_for_testimonial( $use_block_editor, $post_type ) {
		if ( 'spt_testimonial' === $post_type ) {
			return false;
		}
		return $use_block_editor;
	}

	/**
	 * Register testimonial post type for this plugin.
	 *
	 * @return void
	 */
	public function register_testimonial_post_type() {

		if ( post_type_exists( 'spt_testimonial' ) ) {
			return;
		}
		$settings      = get_option( 'sp_testimonial_pro_options' );
		$singular_name = isset( $settings['tpro_singular_name'] ) ? $settings['tpro_singular_name'] : 'Testimonial';
		$plural_name   = isset( $settings['tpro_plural_name'] ) ? $settings['tpro_plural_name'] : 'Testimonials';
		$capability    = apply_filters( 'sp_tfree_ui_permission', 'manage_options' );
		$show_ui       = current_user_can( $capability ) ? true : false;
		$labels        = apply_filters(
			'sp_testimonial_post_type_labels',
			array(
				/* translators: %s is replaced with the testimonial plural name */
				'name'                  => wp_sprintf( __( 'All %s', 'testimonial-free' ), esc_html( $plural_name ) ),
				'singular_name'         => $singular_name,
				'menu_name'             => __( 'Real Testimonials', 'testimonial-free' ),
				/* translators: %s is replaced with the testimonial plural name */
				'all_items'             => wp_sprintf( __( 'All %s', 'testimonial-free' ), esc_html( $plural_name ) ),
				'add_new'               => __( 'Add New', 'testimonial-free' ),
				'add_new_item'          => __( 'Add New', 'testimonial-free' ),
				'edit'                  => __( 'Edit', 'testimonial-free' ),
				/* translators: %s is replaced with the testimonial singular name */
				'edit_item'             => wp_sprintf( __( 'Edit %s', 'testimonial-free' ), esc_html( $singular_name ) ),
				/* translators: %s is replaced with the testimonial singular name */
				'new_item'              => wp_sprintf( __( 'New %s', 'testimonial-free' ), esc_html( $singular_name ) ),
				/* translators: %s is replaced with the testimonial plural name */
				'search_items'          => wp_sprintf( __( 'Search %s', 'testimonial-free' ), esc_html( $plural_name ) ),
				/* translators: %s is replaced with the testimonial plural name */
				'not_found'             => wp_sprintf( __( 'No %s found', 'testimonial-free' ), esc_html( $plural_name ) ),
				/* translators: %s is replaced with the testimonial plural name */
				'not_found_in_trash'    => wp_sprintf( __( 'No %s found in Trash', 'testimonial-free' ), esc_html( $plural_name ) ),
				/* translators: %s is replaced with the testimonial plural name */
				'parent'                => wp_sprintf( __( 'Parent %s', 'testimonial-free' ), esc_html( $plural_name ) ),
				/* translators: %s is replaced with the testimonial singular name */
				'featured_image'        => wp_sprintf( __( '%s Image', 'testimonial-free' ), esc_html( $singular_name ) ),
				/* translators: %s is replaced with the testimonial singular name */
				'set_featured_image'    => wp_sprintf( __( 'Set %s image', 'testimonial-free' ), esc_html( $singular_name ) ),
				'remove_featured_image' => __( 'Remove image', 'testimonial-free' ),
				'use_featured_image'    => __( 'Use as image', 'testimonial-free' ),
			)
		);

		$args = apply_filters(
			'sp_testimonial_post_type_args',
			array(
				'label'              => $singular_name,
				/* translators: %s is replaced with the testimonial singular name */
				'description'        => wp_sprintf( __( '%s custom post type.', 'testimonial-free' ), esc_html( $singular_name ) ),
				'taxonomies'         => array(),
				'public'             => false,
				'has_archive'        => false,
				'publicly_queryable' => false,
				'query_var'          => false,
				'show_ui'            => $show_ui,
				'show_in_menu'       => true,
				'menu_icon'          => 'data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIj8+CjxzdmcgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIiB4bWxuczp4bGluaz0iaHR0cDovL3d3dy53My5vcmcvMTk5OS94bGluayIgdmVyc2lvbj0iMS4xIiBpZD0iQ2FwYV8xIiB4PSIwcHgiIHk9IjBweCIgd2lkdGg9IjUxMnB4IiBoZWlnaHQ9IjUxMnB4IiB2aWV3Qm94PSIwIDAgNDc4LjI0OCA0NzguMjQ4IiBzdHlsZT0iZW5hYmxlLWJhY2tncm91bmQ6bmV3IDAgMCA0NzguMjQ4IDQ3OC4yNDg7IiB4bWw6c3BhY2U9InByZXNlcnZlIiBjbGFzcz0iIj48Zz48Zz4KCTxnPgoJCTxnPgoJCQk8cGF0aCBkPSJNNDU2LjAyLDQ0LjgyMUgyNjQuODNjLTEyLjI2LDAtMjIuMjMyLDkuOTcyLTIyLjIzMiwyMi4yMjl2OTguNjUyYzAsMTIuMjU4LDkuOTc0LDIyLjIzLDIyLjIzMiwyMi4yM2gxNi43ODd2MzkuMTYxICAgICBjMCwyLjcwNywxLjU4LDUuMTY1LDQuMDQzLDYuMjkyYzAuOTIsMC40MiwxLjkwMSwwLjYyNywyLjg3NSwwLjYyN2MxLjYzMSwwLDMuMjQ0LTAuNTc2LDQuNTIzLTEuNjg1bDUxLjM4My00NC4zOTZoMTExLjU3NiAgICAgYzEyLjI2LDAsMjIuMjMtOS45NzMsMjIuMjMtMjIuMjNWNjcuMDVDNDc4LjI1LDU0Ljc5Miw0NjguMjc3LDQ0LjgyMSw0NTYuMDIsNDQuODIxeiBNMzE5LjkyMiwxMTIuMjUybC0xMC4yMDksOS45NTMgICAgIGwyLjQxLDE0LjA1NGMwLjE3NCwxLjAxNS0wLjI0MiwyLjAzOC0xLjA3NiwyLjY0M2MtMC40NjksMC4zNDItMS4wMjcsMC41MTYtMS41ODgsMC41MTZjLTAuNDI4LDAtMC44NjEtMC4xMDMtMS4yNTYtMC4zMSAgICAgbC0xMi42MjEtNi42MzVsLTEyLjYxOSw2LjYzNWMtMC45MTIsMC40NzgtMi4wMTYsMC4zOTgtMi44NDgtMC4yMDZzLTEuMjQ4LTEuNjI4LTEuMDc0LTIuNjQzbDIuNDEtMTQuMDU0bC0xMC4yMTEtOS45NTMgICAgIGMtMC43MzQtMC43MTgtMS4wMDItMS43OTItMC42ODUtMi43NjljMC4zMTctMC45NzgsMS4xNjQtMS42OTEsMi4xODMtMS44MzlsMTQuMTEtMi4wNWw2LjMxLTEyLjc4NiAgICAgYzAuNDU3LTAuOTIzLDEuMzk2LTEuNTA3LDIuNDI0LTEuNTA3czEuOTY5LDAuNTg0LDIuNDIyLDEuNTA3bDYuMzEyLDEyLjc4NmwxNC4xMDcsMi4wNWMxLjAyLDAuMTQ4LDEuODYzLDAuODYxLDIuMTg0LDEuODM5ICAgICBDMzIwLjkyNCwxMTAuNDYsMzIwLjY1OCwxMTEuNTM1LDMxOS45MjIsMTEyLjI1MnogTTM4NC43NjYsMTEyLjI1MmwtMTAuMjExLDkuOTUzbDIuNDEyLDE0LjA1NCAgICAgYzAuMTcyLDEuMDE1LTAuMjQ0LDIuMDM4LTEuMDc2LDIuNjQzYy0wLjQ2OSwwLjM0Mi0xLjAyNSwwLjUxNi0xLjU4OCwwLjUxNmMtMC40MywwLTAuODU5LTAuMTAzLTEuMjYtMC4zMWwtMTIuNjE5LTYuNjM1ICAgICBsLTEyLjYxOSw2LjYzNWMtMC45MTIsMC40NzgtMi4wMTQsMC4zOTgtMi44NDYtMC4yMDZjLTAuODM0LTAuNjA0LTEuMjUtMS42MjgtMS4wNzYtMi42NDNsMi40MS0xNC4wNTRsLTEwLjIwOS05Ljk1MyAgICAgYy0wLjczNC0wLjcxOC0xLjAwMi0xLjc5Mi0wLjY4NC0yLjc2OWMwLjMxNi0wLjk3OCwxLjE2LTEuNjkxLDIuMTgyLTEuODM5bDE0LjEwOS0yLjA1bDYuMzExLTEyLjc4NiAgICAgYzAuNDU1LTAuOTIzLDEuMzk2LTEuNTA3LDIuNDIyLTEuNTA3YzEuMDI5LDAsMS45NjcsMC41ODQsMi40MjIsMS41MDdsNi4zMTIsMTIuNzg2bDE0LjEwOSwyLjA1ICAgICBjMS4wMjEsMC4xNDgsMS44NjMsMC44NjEsMi4xODIsMS44MzlDMzg1Ljc2OCwxMTAuNDYsMzg1LjUsMTExLjUzNSwzODQuNzY2LDExMi4yNTJ6IE00NDkuNjA3LDExMi4yNTJsLTEwLjIxMSw5Ljk1MyAgICAgbDIuNDA4LDE0LjA1NGMwLjE3NiwxLjAxNS0wLjIzOCwyLjAzOC0xLjA3MiwyLjY0M2MtMC40NzEsMC4zNDItMS4wMjcsMC41MTYtMS41OSwwLjUxNmMtMC40MywwLTAuODU5LTAuMTAzLTEuMjU4LTAuMzEgICAgIGwtMTIuNjIxLTYuNjM1bC0xMi42MjEsNi42MzVjLTAuOTA4LDAuNDc4LTIuMDEyLDAuMzk4LTIuODQ0LTAuMjA2Yy0wLjgzNC0wLjYwNC0xLjI0OC0xLjYyOC0xLjA3Ni0yLjY0M2wyLjQxMi0xNC4wNTQgICAgIGwtMTAuMjExLTkuOTUzYy0wLjczNC0wLjcxOC0xLTEuNzkyLTAuNjg0LTIuNzY5YzAuMzE2LTAuOTc4LDEuMTY0LTEuNjkxLDIuMTgyLTEuODM5bDE0LjExMS0yLjA1bDYuMzExLTEyLjc4NiAgICAgYzAuNDUzLTAuOTIzLDEuMzk1LTEuNTA3LDIuNDItMS41MDdjMS4wMjcsMCwxLjk3MSwwLjU4NCwyLjQyNiwxLjUwN0w0MzQsMTA1LjU5NGwxNC4xMDksMi4wNSAgICAgYzEuMDE4LDAuMTQ4LDEuODYxLDAuODYxLDIuMTgyLDEuODM5QzQ1MC42MDksMTEwLjQ2LDQ1MC4zNDQsMTExLjUzNSw0NDkuNjA3LDExMi4yNTJ6IiBkYXRhLW9yaWdpbmFsPSIjMDAwMDAwIiBjbGFzcz0iYWN0aXZlLXBhdGgiIGRhdGEtb2xkX2NvbG9yPSIjMDAwMDAwIiBmaWxsPSIjOUZBNEE5Ii8+CgkJCTxwYXRoIGQ9Ik0xNTIuODQ0LDExMi45MjRjLTQ2Ljc2LDAtNzIuNjM5LDI0LjIzMS03Mi4xNjYsNzAuOTIxYzAuNjg2LDYzLjk0NywyNy44NTksMTAyLjc0LDcyLjE2NiwxMDIuMDYzICAgICBjMCwwLDcyLjEzMSwyLjkyNCw3Mi4xMzEtMTAyLjA2M0MyMjQuOTc1LDEzNy4xNTUsMjAwLjYwNSwxMTIuOTI0LDE1Mi44NDQsMTEyLjkyNHoiIGRhdGEtb3JpZ2luYWw9IiMwMDAwMDAiIGNsYXNzPSJhY3RpdmUtcGF0aCIgZGF0YS1vbGRfY29sb3I9IiMwMDAwMDAiIGZpbGw9IiM5RkE0QTkiLz4KCQkJPHBhdGggZD0iTTI4MC40MjgsMzM0LjQ0NGwtNzIuMDc0LTI4LjczNmwtMTYuODc3LTE0LjIyM2MtNC40NTctMy43NjYtMTEuMDQxLTMuNDg4LTE1LjE3OCwwLjYyMWwtMjMuNDYzLDIzLjMzNmwtMjMuNTMzLTIzLjM0MiAgICAgYy00LjEzNy00LjEwNC0xMC43MTMtNC4zNjktMTUuMTY0LTAuNjE1bC0xNi44ODEsMTQuMjIzbC03Mi4wNzQsMjguNzM5QzEuOTc1LDM0My42OSwxLjk5NSw0MjUuODg0LDAsNDMzLjQyN2gzMDUuNjQ2ICAgICBDMzAzLjY1Niw0MjUuOSwzMDMuNjQ2LDM0My42NzksMjgwLjQyOCwzMzQuNDQ0eiIgZGF0YS1vcmlnaW5hbD0iIzAwMDAwMCIgY2xhc3M9ImFjdGl2ZS1wYXRoIiBkYXRhLW9sZF9jb2xvcj0iIzAwMDAwMCIgZmlsbD0iIzlGQTRBOSIvPgoJCTwvZz4KCTwvZz4KPC9nPjwvZz4gPC9zdmc+Cg==',
				'show_in_nav_menus'  => true,
				'show_in_admin_bar'  => true,
				'hierarchical'       => false,
				'menu_position'      => 20,
				'supports'           => array(
					'title',
					'editor',
					'thumbnail',
				),
				'capability_type'    => 'post',
				'capabilities'       => self::post_type_capabilities( $capability ),
				'map_meta_cap'       => true,
				'labels'             => $labels,
			)
		);

		register_post_type( 'spt_testimonial', $args );
	}

	/**
	 * Primitive capabilities of the plugin's post types.
	 *
	 * Pass `'map_meta_cap' => true` next to this map: core only enables meta-cap
	 * mapping by default when no `capabilities` are given, and without it no
	 * one — admins included — passes `edit_post`.
	 *
	 * Every write capability resolves to the plugin's UI permission, so a role
	 * that can write posts (contributor, author) cannot create or publish
	 * testimonials, views or forms through the REST API either.
	 *
	 * @param string $capability The `sp_tfree_ui_permission` capability.
	 * @return array
	 */
	public static function post_type_capabilities( $capability ) {
		return array(
			'edit_posts'             => $capability,
			'edit_others_posts'      => $capability,
			'edit_published_posts'   => $capability,
			'edit_private_posts'     => $capability,
			'publish_posts'          => $capability,
			'delete_posts'           => $capability,
			'delete_others_posts'    => $capability,
			'delete_published_posts' => $capability,
			'delete_private_posts'   => $capability,
			'read_private_posts'     => $capability,
			'create_posts'           => $capability,
		);
	}

	/**
	 * Register the widget for the public-facing side of the site.
	 *
	 * The register_widget should have full path of namespace of the Widget class file.
	 *
	 * @param object $widget Widget instance.
	 *
	 * @since    2.0
	 */
	public function sp_testimonial_free_widget( $widget ) {
		register_widget( 'ShapedPlugin\TestimonialFree\Admin\Views\TFREE_Widget' );
		return $widget;
	}
}
