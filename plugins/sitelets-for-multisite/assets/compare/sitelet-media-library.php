<?php

namespace SiteletsWP;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}

if ( ! class_exists( 'WP_Media_List_Table' ) ) {
    require_once( ABSPATH . 'wp-admin/includes/class-wp-media-list-table.php' );
}

class WP_Sitelet_Media_List_Table extends \WP_Media_List_Table {
	private static $instance;

	public static function instance()
	{
		if (!isset(self::$instance)) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function __construct( $args = array() ) {
		if (!isset(self::$instance)) {
			self::$instance = $this;
		}

		parent::__construct($args);
	}

	public function views() {
		global $mode;

		$views = $this->get_views();

		$this->screen->render_screen_reader_content( 'heading_views' );
		?>
		<div class="wp-filter">
			<div class="filter-items">
				<?php $this->view_switcher( $mode ); ?>

				<label for="attachment-filter" class="screen-reader-text">
					<?php
					/* translators: Hidden accessibility text. */
					esc_html( 'Filter by type' );
					?>
				</label>
				<select class="attachment-filters" name="attachment-filter" id="attachment-filter">
					<?php
					if ( ! empty( $views ) ) {
						foreach ( $views as $class => $view ) {
							echo esc_html("\t$view\n");
						}
					}
					?>
				</select>

				<!-- Hidden input to retain the page query variable -->
				<input type="hidden" name="page" value="sitelet-media-library">

				<?php
				$this->extra_tablenav( 'bar' );

				/** This filter is documented in wp-admin/includes/class-wp-list-table.php */
				$views = apply_filters( "views_{$this->screen->id}", array() );

				// Back compat for pre-4.0 view links.
				if ( ! empty( $views ) ) {
					echo '<ul class="filter-links">';
					foreach ( $views as $class => $view ) {
						echo esc_html("<li class='$class'>$view</li>");
					}
					echo '</ul>';
				}
				?>
			</div>

			<div class="search-form">
				<p class="search-box">
					<label class="screen-reader-text" for="media-search-input">
					<?php
					/* translators: Hidden accessibility text. */
					esc_html_e( 'Search Media' );
					?>
					</label>
					<input type="search" id="media-search-input" class="search" name="s" value="<?php _admin_search_query(); ?>">
					<input id="search-submit" type="submit" class="button" value="<?php esc_attr_e( 'Search Media' ); ?>">

					<!-- Hidden input to retain the page query variable -->
					<input type="hidden" name="page" value="sitelet-media-library">
				</p>
			</div>
		</div>
		<?php
	}
}

class WP_Sitelet_Media {

	public function __construct() {
		add_action('admin_menu', [$this,'sitelet_media_library_menu'] );
		add_filter('attachment_fields_to_edit', [$this,'add_sitelet_media_checkbox'], null, 2);
		add_filter('attachment_fields_to_save', [$this,'save_custom_checkbox_attachment_field'], null, 2);
		add_action('pre_get_posts', [$this,'pre_get_posts']);
		add_action('posts_results', [$this,'the_posts'], 10, 2);
		add_filter('ajax_query_attachments_args', [$this,'ajax_query_attachments_args']);

		add_filter('wp_get_attachment_image_attributes', [$this, 'modify_media_library_icons'], 10, 3);
		
		add_action('delete_attachment', [$this,'error_on_delete'], 11, 1);

		add_action( 'elementor/editor/after_enqueue_scripts', array($this, 'after_enqueue_scripts') );
	}

	// Catch the sitelet_media query var and modify the query to only show sitelet media
	public function ajax_query_attachments_args( $query ) {
		// phpcs:ignore WordPress.Security.NonceVerification		
		if( isset( $_POST['query']['page'] ) && $_POST['query']['page'] == 'sitelet-media-library' ) {

			if(!is_main_site())
				switch_to_blog( get_main_site_id() );
	
			// Define the new meta query
			$new_meta_query = array(
				'relation' => 'AND',
				array(
					'key'     => '_sitelet_media',
					'value'   => '1',
					'compare' => '='
				)
			);
		
			// Check if there is an existing meta_query
			if (isset($query['meta_query'])) {
				$query['meta_query'][] = $new_meta_query[0];
			} else {
				$query['meta_query'] = array($new_meta_query);
			}
			
			unset( $_POST['query']['sitelet_media'] );
		}
		return $query;
	}

	public function modify_media_library_icons($attr, $attachment, $size) {
		if (is_admin() && !is_main_site() && get_current_screen()->id == 'media_page_sitelet-media-library') {
			switch_to_blog( get_main_site_id() );
			$attr['srcset'] = wp_get_attachment_image_srcset($attachment->ID, $size);
			restore_current_blog();
		}
		
		return $attr;
	}

	public function after_enqueue_scripts() {
		wp_enqueue_media();
		wp_enqueue_script( 'admin-js', plugins_url( 'js/extend-media-editor.js', __FILE__ ), array( 'jquery' ), "0.0.1", true );
	}

	public function sitelet_media_library_menu() {
		$hook_name = add_media_page('Sitelet Media Library', 'Sitelet Media Library', 'manage_options', 'sitelet-media-library', [$this,'sitelet_media_library_page']);
	
		add_action( "load-$hook_name", [$this,'init_list_table'] );
		add_action('admin_head-' . $hook_name, [$this,'admin_head']);
		add_filter('bulk_actions-' . $hook_name, [$this,'hide_bulk_media_actions']);
	}

	public function init_list_table() {
		$_GET['noheader'] = 'true';

		add_filter( 'wp_list_table_class_name', function( $class_name, $screen ) {
			return '\SiteletsWP\WP_Sitelet_Media_List_Table';
		}, 10, 2 );
	}

	public function sitelet_media_library_page() {
		// Must check that the user has the required capability
		if (!current_user_can('manage_options')) {
			wp_die(esc_html('You do not have sufficient permissions to access this page.'));
		}

		add_action('media_row_actions',[$this,'media_row_actions'], 2, 2);

		add_filter('gettext', [$this,'change_media_to_sitelet'], 11, 2);

		add_action('admin_footer', function() {
			echo "<style> .media-sidebar { display: none; } </style>";
		});

		include( ABSPATH . 'wp-admin/upload.php');

		exit();
	}

	public function change_media_to_sitelet($text) {
		return str_ireplace('Media', 'Sitelet Media', $text);
	}

	public function admin_head() {
		add_filter( 'map_meta_cap', [$this,'map_meta_cap'], 10, 4 );

		// This doesn't seem to be getting called.
		add_filter( 'user_has_cap', [$this, 'user_has_cap'], 10, 3 );
	}

	public function map_meta_cap($caps, $cap, $user_id, $args) {
		if( $cap == 'upload_files' && !is_main_site() ) {
			$caps = array('do_not_allow');
		}

		return $caps;
	}

	public function user_has_cap($allcaps, $caps, $args) {

		if (isset($args[0]) && $args[0] == 'upload_files' && !is_main_site()) {
			$allcaps['upload_files'] = false;
		}

		return $allcaps;
	}

	public function pre_get_posts($query) {
		if (!isset($_REQUEST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])), 'media_library')) {
			return;
		}

		// Check if the query is for the admin media library, the user has permission to manage media, and it's the main query
		if (is_admin() && $query->is_main_query() && $query->get('post_type') === 'attachment') {
			// Retrieve any existing meta query from the current query
			$existing_meta_query = $query->get('meta_query');
	
			// If there's no existing meta query, start with an empty array
			if (!is_array($existing_meta_query)) {
				$existing_meta_query = array();
			}
	
			if(isset($_GET['page']) && $_GET['page'] == 'sitelet-media-library')
			{
				$condition = 'EXISTS';

				if(!is_main_site())
					switch_to_blog( get_main_site_id() );
			}
			else
				$condition = 'NOT EXISTS';
	
			// Define the meta query to exclude items with the '_sitelet_media' meta key
			$exclude_meta_query = array(
				'key' => '_sitelet_media',
				'compare' => $condition // This condition excludes posts that have this meta key
			);
	
			// Append our meta query to the existing ones
			$existing_meta_query[] = $exclude_meta_query;
	
			// Make sure to handle the 'relation' key correctly to avoid logic errors
			if (!isset($existing_meta_query['relation'])) {
				if (count($existing_meta_query) > 1) {
					// If there are other meta queries, we need to ensure they are evaluated correctly
					$existing_meta_query['relation'] = 'AND';
				}
			}
	
			// Update the meta query in the original query object
			$query->set('meta_query', $existing_meta_query);
		}
	}

	public function the_posts($posts, $query) {
		if (!isset($_REQUEST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])), 'media_library')) {
			return $posts;
		}

		if (is_admin() && $query->is_main_query() && $query->get('post_type') === 'attachment' && is_main_site()) {
			if(isset($_GET['page']) && $_GET['page'] == 'sitelet-media-library')
			{
				restore_current_blog();
			}
		}

		return $posts;
	}

	// Add custom checkbox attachment field
	public function add_sitelet_media_checkbox($form_fields, $post) {
		$checkbox_field = (bool) get_post_meta($post->ID, '_sitelet_media', true);
		$form_fields['sitelet_media'] = array(
			'label' => 'Sitelet Media',
			'input' => 'html',
			'html' => '<input type="checkbox" id="attachments-'.$post->ID.'-sitelet_media" name="attachments['.$post->ID.'][sitelet_media]" value="1"'.($checkbox_field ? ' checked="checked"' : '').' /> ',
			'value' => $checkbox_field,
			'helps' => ''
		);
		return $form_fields;
	}

	// Save custom checkbox attachment field
	public function save_custom_checkbox_attachment_field($post, $attachment) {
		if( isset($attachment['sitelet_media']) ){
			update_post_meta($post['ID'], '_sitelet_media', '1' );
		} else {
			delete_post_meta($post['ID'], '_sitelet_media' );
		}
		return $post;
	}

	public function media_row_actions( $wp_query_obj, $post ) {
		if(MULTISITE_SITELETS_MODE === 'sitelet') {
			unset($wp_query_obj['edit']);
			unset($wp_query_obj['delete']);

			switch_to_blog( get_main_site_id() );
			$main_site_url = get_site_url();
			restore_current_blog();

			$wp_query_obj['view'] = str_replace(get_site_url(), $main_site_url, $wp_query_obj['view']);
		}

		return $wp_query_obj;
	}

	public function hide_bulk_media_actions($actions) {
		// Check if the user is not an administrator
		if (!is_main_site()) {
			unset($actions['delete']);
		}
		return $actions;
	}
	
	public function error_on_delete($postID)
	{
		if(MULTISITE_SITELETS_MODE === 'admin')
			return;

		$checkbox_field = (bool) get_post_meta($postID, '_sitelet_media', true);

		if($checkbox_field)
			wp_die('You cannot delete media.');
	}
}

new WP_Sitelet_Media();