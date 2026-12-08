<?php
/**
 * Dropndot Post Subtitle
 *
 * This plugin lets you add subtitles to posts, pages, and custom post types. It works with both the Classic Editor and Gutenberg, and supports WPGraphQL and the REST API.
 *
 * @package Dropndot_Post_Subtitle
 * @version 1.0.0
 */

/*
Plugin Name: Dropndot Post Subtitle
Description: This plugin lets you add subtitles to posts, pages, and custom post types. It works with both the Classic Editor and Gutenberg, and supports WPGraphQL and the REST API.
Author: Dropndot Solutions
Version: 1.0.0
Requires at least: 6.3
Requires PHP: 7.4
Author URI: https://dropndot.com/
Text Domain: dropndot-post-subtitle
License: GPLv2 or later
Domain Path: /languages
*/

/*
This program is free software; you can redistribute it and/or
modify it under the terms of the GNU General Public License
as published by the Free Software Foundation; either version 2
of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.

Copyright 2005-2023 Automattic, Inc.
*/

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'DROPPOSU_VERSION', '1.0.0' );
define( 'DROPPOSU_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DROPPOSU_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'DROPPOSU_META_KEY', 'dropposu_subtitle' );

// Include the main plugin class file.
// require_once plugin_dir_path( __FILE__ ) . 'includes/class-redirection-manager.php';

/**
 * Main Plugin Class
 */
class Dropndot_Post_Subtitle {

	/**
	 * Summary of instance.
	 *
	 * @var Dropndot_Post_Subtitle|null
	 */
	private static $instance = null;

	/**
	 * Singleton instance
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Initialize hooks
	 */
	private function init_hooks() {
		add_action( 'init', array( $this, 'migrate_options_and_meta' ), 0 );
		add_action( 'init', array( $this, 'init' ), 10 );
		add_action( 'admin_init', array( $this, 'register_columns' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_gutenberg_assets' ) );
		add_action( 'save_post', array( $this, 'save_subtitle' ), 10, 1 );
		add_action( 'edit_form_after_title', array( $this, 'subtitle_after_title' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_field' ) );
		add_action( 'graphql_register_types', array( $this, 'register_graphql_field' ) );

		add_shortcode( 'dropposu_subtitle', array( $this, 'subtitle_shortcode' ) );

		add_filter( 'the_content', 'do_shortcode', 11 );
		add_filter( 'widget_text', 'do_shortcode' );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * One-time migration from wps_plus / wps_subtitle to dropposu prefix.
	 */
	public function migrate_options_and_meta() {
		// Migrate option: wps_plus_post_types -> dropposu_post_types.
		if ( false === get_option( 'dropposu_post_types', false ) ) {
			$legacy = get_option( 'wps_plus_post_types', null );
			if ( null !== $legacy && is_array( $legacy ) ) {
				update_option( 'dropposu_post_types', $legacy );
				delete_option( 'wps_plus_post_types' );
			}
		}
		// Migrate post meta: wps_subtitle -> dropposu_subtitle (one-time copy).
		if ( get_option( 'dropposu_meta_migrated', false ) ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk meta_key migration; no core API for this.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = 'wps_subtitle'",
				DROPPOSU_META_KEY
			)
		);
		update_option( 'dropposu_meta_migrated', true );
	}

	/**
	 * Initialize post type support and meta registration
	 */
	public function init() {
		$enabled_post_types = get_option( 'dropposu_post_types', array( 'post', 'page' ) );

		if ( ! is_array( $enabled_post_types ) ) {
			$enabled_post_types = array( 'post', 'page' );
		}

		foreach ( $enabled_post_types as $post_type ) {
			add_post_type_support( $post_type, 'dropposu_subtitle' );

			register_post_meta(
				$post_type,
				DROPPOSU_META_KEY,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'description'       => __( 'The subtitle for the post', 'dropndot-post-subtitle' ),
					'sanitize_callback' => 'wp_kses_post',
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	/**
	 * Enqueue Gutenberg editor assets
	 */
	public function enqueue_gutenberg_assets() {
		global $post;

		if ( ! $post || ! post_type_supports( $post->post_type, 'dropposu_subtitle' ) ) {
			return;
		}

		$js_file  = DROPPOSU_PLUGIN_DIR . 'js/gutenberg-subtitle.js';
		$css_file = DROPPOSU_PLUGIN_DIR . 'css/gutenberg-subtitle.css';

		if ( ! file_exists( $js_file ) ) {
			return;
		}

		wp_enqueue_script(
			'dropposu-gutenberg',
			DROPPOSU_PLUGIN_URL . 'js/gutenberg-subtitle.js',
			array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data' ),
			filemtime( $js_file ),
			true
		);

		wp_localize_script(
			'dropposu-gutenberg',
			'dropposu',
			array(
				'metaKey'     => DROPPOSU_META_KEY,
				'label'       => __( 'Subtitle', 'dropndot-post-subtitle' ),
				'placeholder' => __( 'Add subtitle', 'dropndot-post-subtitle' ),
				'panelTitle'  => __( 'Post Subtitle', 'dropndot-post-subtitle' ),
				'help'        => __( 'Enter a subtitle for this post. This will appear below the title.', 'dropndot-post-subtitle' ),
			)
		);

		if ( file_exists( $css_file ) ) {
			wp_enqueue_style(
				'dropposu-gutenberg',
				DROPPOSU_PLUGIN_URL . 'css/gutenberg-subtitle.css',
				array(),
				filemtime( $css_file )
			);
		}
	}

	/**
	 * Add settings page to the admin menu
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'Dropndot Post Subtitle Settings', 'dropndot-post-subtitle' ),
			__( 'Dropndot Post Subtitle', 'dropndot-post-subtitle' ),
			'manage_options',
			'dropndot-post-subtitle',
			array( $this, 'settings_page_html' )
		);
	}

	/**
	 * Render settings page HTML
	 */
	public function settings_page_html() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_POST['dropposu_save_settings'] ) && check_admin_referer( 'dropposu_settings', 'dropposu_settings_nonce' ) ) {
			$post_types = isset( $_POST['dropposu_post_types'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['dropposu_post_types'] ) ) : array();
			update_option( 'dropposu_post_types', $post_types );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved successfully!', 'dropndot-post-subtitle' ) . '</p></div>';
		}

		$all_post_types = get_post_types(
			array(
				'public'              => true,
				'exclude_from_search' => false,
			),
			'objects'
		);

		unset( $all_post_types['attachment'] );

		$enabled_post_types = get_option( 'dropposu_post_types', array( 'post', 'page' ) );

		require_once DROPPOSU_PLUGIN_DIR . 'includes/settings-page.php';
	}

	/**
	 * Display subtitle input field after the title in the edit screen
	 */
	public function subtitle_after_title() {
		global $post;

		if ( ! $post || ! post_type_supports( $post->post_type, 'dropposu_subtitle' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return;
		}

		$value = get_post_meta( $post->ID, DROPPOSU_META_KEY, true );
		wp_nonce_field( 'dropposu_save_subtitle', 'dropposu_subtitle_nonce' );
		?>
		<div class="dropposu-subtitle-field-wrapper" style="margin-bottom: 20px;">
			<input 
				type="text" 
				id="dropposu_subtitle" 
				name="dropposu_subtitle" 
				value="<?php echo esc_attr( $value ); ?>" 
				placeholder="<?php echo esc_attr__( 'Add subtitle', 'dropndot-post-subtitle' ); ?>" 
				style="width: 100%; padding: 3px 8px; font-size: 1.4em; line-height: 1.4; margin: 10px 0 0 0; border-radius: 4px; background-color: #fff;"
			/>
		</div>
		<?php
	}

	/**
	 * Save subtitle meta when the post is saved
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_subtitle( $post_id ) {
		// Check if this is a quick edit save (WordPress uses _inline_edit nonce).
		if ( isset( $_POST['_inline_edit'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_inline_edit'] ) ), 'inlineeditnonce' ) ) {
			// Quick edit save - WordPress already verified the nonce, just check permissions.
			if ( current_user_can( 'edit_post', $post_id ) ) {
				$subtitle = isset( $_POST['dropposu_subtitle'] ) ? wp_kses_post( trim( sanitize_text_field( wp_unslash( $_POST['dropposu_subtitle'] ) ) ) ) : '';

				if ( ! empty( $subtitle ) ) {
					update_post_meta( $post_id, DROPPOSU_META_KEY, $subtitle );
				} else {
					delete_post_meta( $post_id, DROPPOSU_META_KEY );
				}
			}
			return;
		}

		// Regular edit save - check our custom nonce.
		if ( ! isset( $_POST['dropposu_subtitle_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dropposu_subtitle_nonce'] ) ), 'dropposu_save_subtitle' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['dropposu_subtitle'] ) ) {
			return;
		}

		$subtitle = wp_kses_post( trim( sanitize_text_field( wp_unslash( $_POST['dropposu_subtitle'] ) ) ) );

		if ( ! empty( $subtitle ) ) {
			update_post_meta( $post_id, DROPPOSU_META_KEY, $subtitle );
		} else {
			delete_post_meta( $post_id, DROPPOSU_META_KEY );
		}
	}

	/**
	 * Register subtitle column in admin post list
	 */
	public function register_columns() {
		$supported_types = get_post_types_by_support( 'dropposu_subtitle' );

		if ( ! empty( $supported_types ) ) {
			foreach ( $supported_types as $type ) {
				add_filter( "manage_{$type}_posts_columns", array( $this, 'add_column' ) );
				add_action( "manage_{$type}_posts_custom_column", array( $this, 'column_content' ), 10, 2 );
				add_action( 'quick_edit_custom_box', array( $this, 'quick_edit_subtitle' ), 10, 2 );
			}
		}
	}

	/**
	 * Add subtitle column to post list
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_column( $columns ) {
		$new_columns = array();

		foreach ( $columns as $key => $value ) {
			$new_columns[ $key ] = $value;

			if ( 'title' === $key ) {
				$new_columns['dropposu_subtitle'] = __( 'Subtitle', 'dropndot-post-subtitle' );
			}
		}

		return $new_columns;
	}

	/**
	 * Display subtitle content in the custom column
	 *
	 * @param string $column Column name.
	 * @param int    $post_id Post ID.
	 */
	public function column_content( $column, $post_id ) {
		if ( 'dropposu_subtitle' === $column ) {
			$subtitle = get_post_meta( $post_id, DROPPOSU_META_KEY, true );
			echo '<span data-dropposu_subtitle="' . esc_attr( $subtitle ? $subtitle : '' ) . '">' . esc_html( $subtitle ? $subtitle : '—' ) . '</span>';
		}
	}

	/**
	 * Add subtitle field to quick edit
	 *
	 * @param string $column_name Column name.
	 * @param string $post_type Post type.
	 */
	public function quick_edit_subtitle( $column_name, $post_type ) {
		if ( ! post_type_supports( $post_type, 'dropposu_subtitle' ) ) {
			return;
		}

		if ( 'dropposu_subtitle' !== $column_name ) {
			return;
		}

		wp_nonce_field( 'dropposu_save_subtitle', 'dropposu_subtitle_nonce' );
		?>
		<fieldset class="inline-edit-col-left inline-edit-col-left-dropposu-subtitle">
			<div class="inline-edit-col column-dropposu_subtitle">
				<label>
					<span class="title"><?php esc_html_e( 'Subtitle', 'dropndot-post-subtitle' ); ?></span>
					<span class="input-text-wrap"><input type="text" name="dropposu_subtitle" class="dropposu_subtitle" value=""></span>
				</label>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Enqueue admin scripts and styles (settings page, quick edit, classic editor).
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		$screen = get_current_screen();

		// Settings page: enqueue settings CSS.
		if ( $screen && 'settings_page_dropndot-post-subtitle' === $screen->id ) {
			wp_enqueue_style(
				'dropposu-settings',
				DROPPOSU_PLUGIN_URL . 'css/settings-page.css',
				array(),
				DROPPOSU_VERSION
			);
			return;
		}

		// Post edit screen (classic editor): enqueue classic editor style with focus inline CSS.
		if ( 'post.php' === $hook || 'post-new.php' === $hook ) {
			if ( $screen && post_type_supports( $screen->post_type, 'dropposu_subtitle' ) ) {
				wp_enqueue_style(
					'dropposu-classic-editor',
					DROPPOSU_PLUGIN_URL . 'css/gutenberg-subtitle.css',
					array(),
					DROPPOSU_VERSION
				);
				wp_add_inline_style(
					'dropposu-classic-editor',
					'#dropposu_subtitle:focus { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; outline: 2px solid transparent; }'
				);
			}
			return;
		}

		// Posts list: enqueue quick edit script.
		if ( 'edit.php' !== $hook ) {
			return;
		}

		if ( ! $screen || ! post_type_supports( $screen->post_type, 'dropposu_subtitle' ) ) {
			return;
		}

		$js_file = DROPPOSU_PLUGIN_DIR . 'js/quick-edit-subtitle.js';

		if ( ! file_exists( $js_file ) ) {
			return;
		}

		wp_enqueue_script(
			'dropposu-quick-edit',
			DROPPOSU_PLUGIN_URL . 'js/quick-edit-subtitle.js',
			array( 'jquery' ),
			filemtime( $js_file ),
			true
		);
	}


	/**
	 * Shortcode handler for [dropposu_subtitle]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Subtitle output.
	 */
	public function subtitle_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => get_the_ID(),
				'before'  => '',
				'after'   => '',
			),
			$atts,
			'dropposu_subtitle'
		);

		return get_dropposu_subtitle( intval( $atts['post_id'] ), $atts['before'], $atts['after'] );
	}

	/**
	 * Register subtitle field in REST API
	 */
	public function register_rest_field() {
		$post_types = get_post_types_by_support( 'dropposu_subtitle' );

		foreach ( $post_types as $post_type ) {
			register_rest_field(
				$post_type,
				'dropposu_subtitle',
				array(
					'get_callback'    => array( $this, 'get_rest_value' ),
					'update_callback' => array( $this, 'update_rest_value' ),
					'schema'          => array(
						'description' => __( 'The subtitle for the post.', 'dropndot-post-subtitle' ),
						'type'        => 'string',
						'context'     => array( 'view', 'edit' ),
					),
				)
			);
		}
	}

	/**
	 * Get subtitle value for REST API
	 *
	 * @param array $wsp_object REST API object.
	 * @return string Subtitle value.
	 */
	public function get_rest_value( $wsp_object ) {
		return get_post_meta( $wsp_object['id'], DROPPOSU_META_KEY, true );
	}

	/**
	 * Update subtitle value from REST API
	 *
	 * @param string  $value New subtitle value.
	 * @param WP_Post $wsp_object Post object.
	 */
	public function update_rest_value( $value, $wsp_object ) {
		if ( ! empty( $value ) ) {
			update_post_meta( $wsp_object->ID, DROPPOSU_META_KEY, wp_kses_post( $value ) );
		} else {
			delete_post_meta( $wsp_object->ID, DROPPOSU_META_KEY );
		}
	}

	/**
	 * Register subtitle field in WPGraphQL
	 */
	public function register_graphql_field() {
		if ( ! function_exists( 'register_graphql_field' ) ) {
			return;
		}

		$post_types = get_post_types_by_support( 'dropposu_subtitle' );

		foreach ( $post_types as $post_type ) {
			$post_type_object = get_post_type_object( $post_type );

			if ( ! $post_type_object ) {
				continue;
			}

			$type_map = array(
				'post'       => 'Post',
				'page'       => 'Page',
				'attachment' => 'MediaItem',
			);

			if ( isset( $type_map[ $post_type ] ) ) {
				$graphql_single_name = $type_map[ $post_type ];
			} elseif ( isset( $post_type_object->graphql_single_name ) ) {
				$graphql_single_name = $post_type_object->graphql_single_name;
			} else {
				$graphql_single_name = str_replace( ' ', '', ucwords( str_replace( '_', ' ', $post_type ) ) );
			}

			register_graphql_field(
				$graphql_single_name,
				'subtitle',
				array(
					'type'        => 'String',
					'description' => __( 'The subtitle of the post', 'dropndot-post-subtitle' ),
					'resolve'     => function ( $post ) {
						$subtitle = get_post_meta( $post->ID, DROPPOSU_META_KEY, true );
						return ! empty( $subtitle ) ? $subtitle : null;
					},
				)
			);
		}
	}

	/**
	 * Add settings link on plugins page
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Modified plugin action links.
	 */
	public function add_settings_link( $links ) {
		$settings_link = '<a href="' . admin_url( 'options-general.php?page=dropndot-post-subtitle' ) . '">' . __( 'Settings', 'dropndot-post-subtitle' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}

// Initialize plugin.
Dropndot_Post_Subtitle::instance();

/**
 * Public functions for theme developers
 */

/**
 * Get the subtitle for a post.
 *
 * @param int    $post_id Post ID.
 * @param string $before  Text to display before the subtitle.
 * @param string $after   Text to display after the subtitle.
 * @return string Subtitle for the post.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public API uses "dropposu" prefix per plugin naming.
function get_dropposu_subtitle( $post_id = 0, $before = '', $after = '' ) {
	if ( ! $post_id ) {
		$post_id = get_the_ID();
	}

	if ( ! $post_id ) {
		return '';
	}

	$subtitle = get_post_meta( $post_id, DROPPOSU_META_KEY, true );

	if ( empty( $subtitle ) ) {
		return '';
	}

	return $before . wptexturize( $subtitle ) . $after;
}

/**
 * Echo the subtitle for a post.
 *
 * @param int    $post_id Post ID.
 * @param string $before  Text to display before the subtitle.
 * @param string $after   Text to display after the subtitle.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public API uses "dropposu" prefix per plugin naming.
function dropposu_subtitle( $post_id = 0, $before = '', $after = '' ) {
	echo esc_html( get_dropposu_subtitle( $post_id, $before, $after ) );
}