<?php

namespace SiteletsWP;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

class SiteletsWP_Admin_Menus
{
    private $editor_controller;
	private $license_controller;

    public function __construct()
    {
        $this->editor_controller = Elementor_Sitelets::instance();
		$this->license_controller = mulsitsite_sitelets_edd_licensing::instance();

		if(!$this->license_controller->status())
		{
			return;
		}

		$this->editor_controller->wp_hooks();

        // Wordpress Admin Hooks
		add_filter( 'post_row_actions', array($this,'post_row_actions'), 12, 2 );
		add_filter( 'page_row_actions', array($this,'post_row_actions'), 12, 2 );
        add_action( 'admin_head', array($this, 'admin_head') );
		add_action( 'admin_enqueue_scripts', array($this, 'admin_enqueue_scripts') );
		add_filter( 'manage_posts_columns', array($this, 'add_post_custom_columns'), 10, 2 );
        
        if(is_main_site())
		{
			add_action( 'manage_posts_custom_column', array($this, 'add_post_custom_column_data'), 10, 2 );
			add_filter( 'manage_pages_columns', array($this, 'add_page_custom_columns'), 10);
			add_action( 'manage_pages_custom_column', array($this, 'add_page_custom_column_data'), 10, 2 );
			add_action( 'quick_edit_custom_box', array($this, 'post_custom_edit_box'), 10, 3 );
			add_action( 'save_post', array($this, 'update_custom_quickedit_box') );
			add_action( 'wp_after_insert_post', array($this, 'main_site_save_post'), 10, 3 );
		}
		else
		{
			add_action( 'save_post', array($this,'sitelet_save_post'), 10, 3 );
		}

		add_action( 'pre_get_posts', array($this,'sitelet_pre_get_posts'), 999999, 1 );

		add_filter( 'manage_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE . '_posts_custom_column', array($this, 'add_sitelet_custom_column_data'), 10, 2 );
		add_filter( 'manage_edit-' . MULTISITE_SITELETS_CUSTOM_POST_TYPE . '_sortable_columns', array($this, 'sitelet_sortable_columns') );


        add_action( 'init', array($this,'wp_init') );
        add_action( 'pre_get_posts', array($this,'include_custom_post_type_in_query'), 99999);
        add_action( 'admin_menu', array($this, 'admin_menu') );
		add_action( 'wp_dashboard_setup', array($this, 'sitelet_dashboard_widget') );

		// Wordpress Canonical tag
		add_filter('wpseo_canonical', array($this,'change_canonical_tag') );
		remove_action('wp_head', 'rel_canonical');
		add_action('wp_head', array($this, 'add_canonical_tag') );

        // Wordpress Post Actions
		add_filter( 'bulk_actions-edit-' . MULTISITE_SITELETS_CUSTOM_POST_TYPE, array($this,'bulk_action_sitelet') );
		add_filter( 'bulk_actions-edit-post', array($this,'bulk_action') );
		add_filter( 'bulk_actions-edit-page', array($this,'bulk_action') );
		add_filter( 'handle_bulk_actions-edit-' . MULTISITE_SITELETS_CUSTOM_POST_TYPE, array($this,'bulk_action_handler'), 10, 3 );
		
		add_action( 'admin_init', array($this,'handle_publish_to_sitelets') );
		add_action( 'admin_init', array($this,'handle_copy_to_sitelet_pages') );
		add_action( 'admin_init', array($this,'handle_compare_to_main_site') );
		add_action( 'admin_init', array($this,'register_settings') );

		add_action( 'admin_notices', array($this,'bulk_action_admin_notice') );
		//add_action( 'wp_trash_post', array($this,'delete_multisite_posts_with_original_id') );

		// Wordpress Multisite Hooks
		add_action( 'wp_initialize_site', array($this,'wp_initialize_site'), 10, 6 );
		add_action( 'user_register', array($this,'enable_custom_post_type_for_user'));
		add_action( 'publish_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE, array($this,'sitelet_publish'), 10, 2 );

		// So the sitelet pages can display like normal pages
		register_activation_hook( MULTISITE_SITELETS_PLUGIN_FILE, array($this, 'register_activation_hook') );
		register_deactivation_hook( MULTISITE_SITELETS_PLUGIN_FILE, 'flush_rewrite_rules' );

		// notification api
		add_action( 'wp_ajax_fetch_notifications', array($this,'fetch_notifications') );
    }

    public function wp_init() {
		$this->post_type();
		//$this->media_type();
	}

	public function sitelet_pre_get_posts($query) {
		if ( is_admin() || !$query->is_main_query() )
			return $query;

		// get post types and add MULTISITE_SITELETS_CUSTOM_POST_TYPE to post type
		$post_types = $query->get('post_type');
		
		if($post_types == 'page')
		{
		    $post_types = ['page', MULTISITE_SITELETS_CUSTOM_POST_TYPE];
		    $query->set('post_type', $post_types);
		}
		elseif(is_array($post_types))
		{
		    $post_types[] = MULTISITE_SITELETS_CUSTOM_POST_TYPE;
		    $query->set('post_type', $post_types);
		}
		elseif(!$post_types)
		{
		    $query->set('post_type', ['page','post','sitelet_page']);
		}
		
		return $query;
	}

	public function admin_head() {
		$this->remove_editor_button_for_custom_post_type();

		// Add CSS styling to the custom column for pages and posts
		echo '<style>
			.column-sitelet_permissions {
				width: 150px;
				text-align: center;
			}
			.column-sitelet_publish {
				width: 14%;
			}
		</style>';
	}

    public function admin_menu() {
        add_submenu_page(
            'edit.php?post_type=' . MULTISITE_SITELETS_CUSTOM_POST_TYPE, // Parent slug for custom post type
            'Dashboard',           // Page title
            'Dashboard',           // Menu title
            'read',              // Capability required
            'dashboard',         // Menu slug (same as your main menu)
            array($this, 'sitelet_dashboard') // Function to display the page
        );
	}

	// Add Clone to Sitelets status to page/post list columns
	function add_post_custom_columns( $columns, $post_type ) {
		switch ( $post_type ) {
			case 'post':
			case 'page':
				if(is_main_site())
					$columns['sitelet_permissions'] = __('Sitelet Content');
				break;
			case MULTISITE_SITELETS_CUSTOM_POST_TYPE:
				$columns['sitelet_publish'] = __('Published to Sitelets');
				break;
			default:
				break;
		}
		
		return $columns;
	}

	// Add Clone to Sitelets status to page/post list columns
	function add_page_custom_columns( $columns ) {
		$columns['sitelet_permissions'] = __('Sitelet Content');
		return $columns;
	}

	// Add Clone to Sitelets status to page/post list columns
	function add_page_custom_column_data( $column_name, $post_id ) {
		switch ( $column_name ) {
			case 'sitelet_permissions':
				echo esc_html(get_post_meta( $post_id, 'sitelet_permissions', true ));
				break;
			
			default:
				break;
		}
	}

	// Add Clone to Sitelets status to page/post list columns
	function add_post_custom_column_data( $column_name, $post_id ) {
		switch ( $column_name ) {
			case 'sitelet_permissions':
				echo esc_html(get_post_meta( $post_id, 'sitelet_permissions', true ));
				break;
	
			default:
				break;
		}
	}

	function add_sitelet_custom_column_data( $column_name, $post_id ) {
		switch ( $column_name ) {
			case 'sitelet_publish':
				// echo formatted date _multisite_sitelet_published_date
				$published_date = get_post_meta( $post_id, '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_published_date', true );

				$published_by = get_post_meta( $post_id, '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_published_by', true );
				$published_by = get_user_by('id', $published_by);

				if($published_date)
					// echo date formatted from current_time('mysql') to '2024/11/11 at 11:25 pm'
					echo date('Y/m/d \a\t g:i a', strtotime($published_date)) . '<br/>by ' . $published_by->display_name;
				else
					echo 'No';

				break;
			
			default:
				break;
		}
	}

	function sitelet_sortable_columns( $columns ) {
		$columns['sitelet_publish'] = 'sitelet_publish';
		return $columns;
	}

	function sitelet_sortable_columns_orderby( $query ) {
		if( ! is_admin() )
			return;

		$orderby = $query->get( 'orderby');

		if( 'sitelet_publish' == $orderby ) {
			$query->set('meta_key', '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_published_date');
			$query->set('orderby', 'meta_value');
		}
	}

	function post_custom_edit_box( $column_name, $post_type, $taxonomy ) {
		global $post;
	
		switch ( $post_type ) {
			case 'page':
			case 'post':
	
				if( $column_name === 'sitelet_permissions' ): // same column title as defined in previous step
				?>
					<?php // echo get_post_meta( $post->ID, 'remark', true ); ?>
					<fieldset class="inline-edit-col-right" id="#edit-">
						<div class="inline-edit-col">
							<label>
								<span class="title">Sitelet Content</span>
								<input type="checkbox" name="sitelet_permissions" value="Clone to sitelets">
							</label>
						</div>
					</fieldset>
					<?php
				endif;

				break;
			
			default:
				break;
		}
	}

	function update_custom_quickedit_box($post_id) {

		if (!isset($_REQUEST['_inline_edit']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_inline_edit'])), 'inlineeditnonce')) {
			return;
		}

		if(!isset($_POST['sitelet_permissions']))
			return $post_id;

		$post_type = get_post_type($post_id);

		if(!in_array($post_type, array('post','page')))
			return $post_id;

		if( isset( $_POST ) && isset( $_POST['sitelet_permissions'] ) && isset($_POST['post_ID']) ) {
			update_post_meta(sanitize_text_field(wp_unslash($_POST['post_ID'])), 'sitelet_permissions', sanitize_text_field(wp_unslash($_POST['sitelet_permissions'])));
		}
		else
			delete_post_meta(sanitize_text_field(wp_unslash($_POST['post_ID'])), 'sitelet_permissions');
	
		return $post_id;
	}

	public function admin_enqueue_scripts($hook_suffix) {

		switch($hook_suffix) {
			case 'sitelet_page_page_dashboard':
				wp_enqueue_script('bug-report-script', plugins_url('/js/bug-report.js', __FILE__), array('jquery'), null, true);

				wp_localize_script('bug-report-script', 'bugReportData', array(
					'apiUrl' => MULTISITE_SITELETS_FEEDBACK_URL,
					'nonce' => wp_create_nonce('bug_report_nonce')
				));

				wp_enqueue_script(
					'menu-tabs-custom-script',
					plugin_dir_url(__FILE__) . 'assets/js/menu-tabs-custom.js',
					array('jquery'), 
					'1.0',
					true 
				);
		
				wp_enqueue_style(
					'menu-tabs-custom-style',
					plugin_dir_url(__FILE__) . 'assets/css/menu-tabs-custom.css',
					array(),
					'1.0'
				);

				wp_enqueue_script('receiver-notification-script', plugin_dir_url(__FILE__) . 'js/sitelet-notification.js', array('jquery'), '1.0', true);
				wp_localize_script('receiver-notification-script', 'receiverNotification', array(
					'apiUrl' => MULTISITE_SITELETS_NOTIFICATION_URL,
					'loadingSvg' => plugin_dir_url(__FILE__) . 'assets/img/loading.svg',
					'nonce' => wp_create_nonce('receiver_notification_nonce')
				));
				wp_enqueue_style('receiver-notification-style', plugin_dir_url(__FILE__) . 'assets/css/sitelet-notification.css');
				break;

			case 'edit.php':
				wp_enqueue_script( 'custom_quickedit_box', plugins_url( '/js/custom_quickedit_box.js', __FILE__ ), array( 'jquery' ), "0.0.1", true );
				break;
			default:
				break;
		}
	}

    public function register_settings() {
        register_setting( MULTISITE_SITELETS_PERMISSIONS_SLUG . '_elementor_widgets_restrictor', MULTISITE_SITELETS_PERMISSIONS_SLUG . '_elementor_widgets_restrictor_options' );
    }

	function sitelet_dashboard() {
		?>
			<button id="show-notifications-button" class="button button-primary" style="float: right; margin-right: 10px;">Show Notifications</button>

		    <div class="wrap">
				<div class="tabs-container-sl">
					<!-- TABS -->
					<div class="tabs">
						<div class="__logo__site">
							<svg width="186" height="71" viewBox="0 0 186 71" fill="none" xmlns="http://www.w3.org/2000/svg">
								<path d="M4.85798 10.8901C1.94319 12.7761 0 16.0614 0 19.7726C0 23.2405 1.70029 26.2824 4.25073 28.2293L4.37218 28.2901C4.97943 28.716 5.58668 29.0811 6.25465 29.3852L17.5495 36.0167V22.6321C17.9745 17.339 22.6503 17.339 22.6503 17.339L12.8737 11.8027C8.50147 9.5516 4.85798 10.8901 4.85798 10.8901Z" fill="#FFBF5A"/>
								<path d="M46.7595 11.0728L31.4568 1.64266C29.878 0.608394 27.9348 0 25.8702 0C23.8055 0 21.923 0.608394 20.2835 1.58182L4.85938 10.8903C4.85938 10.8903 8.44214 9.55179 12.8143 11.8028L22.591 17.3392L51.496 33.7659V19.8945C51.496 16.1833 49.6135 12.9588 46.7595 11.0728Z" fill="#2962FF"/>
								<path d="M46.6379 59.4401C49.5527 57.5541 51.4959 54.2688 51.4959 50.5576C51.4959 47.0898 49.7956 44.0478 47.2451 42.1009L47.1237 42.0401C46.5164 41.6142 45.9092 41.2492 45.2412 40.945L34.0071 34.3135V47.759C33.5821 53.052 28.9062 53.052 28.9062 53.052L38.6829 58.5884C42.9944 60.7786 46.6379 59.4401 46.6379 59.4401Z" fill="#FFBF5A"/>
								<path d="M4.73653 59.2573L20.0392 68.7482C21.6787 69.7825 23.5612 70.33 25.6259 70.33C27.6905 70.33 29.573 69.7216 31.2125 68.7482L46.6366 59.5006C46.6366 59.5006 43.0539 60.8391 38.6817 58.588L28.905 53.0516L0 36.625V50.4964C0 54.1467 1.88247 57.3712 4.73653 59.2573Z" fill="#2962FF"/>
								<path d="M66.7383 44.5956L70.4425 42.7705C70.989 43.9264 71.7177 44.7782 72.6286 45.3257C73.5395 45.8733 74.6325 46.1775 75.847 46.1775C77.3044 46.1775 78.4582 45.8733 79.2476 45.204C80.037 44.5348 80.4621 43.6831 80.4621 42.5271C80.4621 41.432 80.037 40.5194 79.2476 39.8502C78.4582 39.1809 77.2437 38.6334 75.6041 38.2684C72.9322 37.66 70.989 36.7474 69.7745 35.5914C68.56 34.4355 67.9528 32.8536 67.9528 30.9068C67.9528 28.5949 68.7422 26.7697 70.3818 25.4312C72.0213 24.0928 74.0253 23.4844 76.3935 23.4844C78.2153 23.4844 79.7941 23.8494 81.1301 24.6403C82.5267 25.4312 83.6198 26.5872 84.4092 28.169L80.8264 29.9334C80.2799 28.8991 79.6119 28.2298 78.8832 27.7431C78.1545 27.3173 77.2437 27.0739 76.1506 27.0739C74.8147 27.0739 73.7824 27.3781 73.0537 27.9865C72.325 28.5949 71.9606 29.3858 71.9606 30.3592C71.9606 31.3327 72.325 32.1236 72.9929 32.732C73.6609 33.2795 74.8754 33.7662 76.6364 34.1921C79.3083 34.8005 81.3122 35.7131 82.5875 36.9907C83.8627 38.2684 84.4699 39.911 84.4699 42.0404C84.4699 44.2914 83.7412 46.1775 82.2231 47.6376C80.705 49.0978 78.5796 49.8278 75.7863 49.8278C73.6609 49.8278 71.7784 49.3411 70.1996 48.4285C68.6815 47.5159 67.5277 46.2383 66.7383 44.5956Z" fill="#2962FF"/>
								<path d="M90.5409 27.8644C89.7514 27.8644 89.1442 27.6211 88.6584 27.1343C88.1726 26.6476 87.9297 26.0392 87.9297 25.3092C87.9297 24.5791 88.1726 23.9707 88.6584 23.484C89.1442 22.9973 89.8122 22.7539 90.5409 22.7539C91.3303 22.7539 91.9983 22.9973 92.484 23.484C92.9698 23.9707 93.2128 24.5791 93.2128 25.3092C93.2128 26.0392 92.9698 26.6476 92.484 27.1343C91.9983 27.6211 91.3303 27.8644 90.5409 27.8644ZM92.6055 49.4016H88.4762V31.1497H92.6055V49.4016Z" fill="#2962FF"/>
								<path d="M108.336 48.1856C107.789 48.7331 107.182 49.0982 106.453 49.4024C105.724 49.7066 104.935 49.8282 104.024 49.8282C102.324 49.8282 100.988 49.4024 100.138 48.5506C99.2877 47.6989 98.8019 46.4212 98.8019 44.7177V34.4359H95.7656V31.2114H98.8019V26.7701L102.931 26.04V31.2114H107.546V34.4359H102.87V44.5352C102.87 45.2653 102.992 45.8128 103.295 46.117C103.599 46.4212 104.024 46.6038 104.631 46.6038C104.935 46.6038 105.239 46.5429 105.542 46.4212C105.846 46.2996 106.15 46.0562 106.453 45.752L108.336 48.1856Z" fill="#2962FF"/>
								<path d="M127.098 41.3104H114.528C114.588 43.0747 115.014 44.4132 115.985 45.2649C116.896 46.1775 118.05 46.6034 119.386 46.6034C120.357 46.6034 121.147 46.36 121.936 45.9342C122.665 45.5083 123.272 44.8391 123.819 43.9265L126.976 45.63C126.126 46.9684 125.094 48.0027 123.819 48.7328C122.543 49.4629 121.025 49.8279 119.264 49.8279C116.592 49.8279 114.467 49.037 112.827 47.3943C111.188 45.7516 110.398 43.4398 110.398 40.4586C110.398 37.5992 111.249 35.2264 112.888 33.4621C114.528 31.6977 116.592 30.7852 119.082 30.7852C121.633 30.7852 123.636 31.5761 125.033 33.0971C126.43 34.618 127.158 36.8691 127.158 39.7285V41.3104H127.098ZM123.09 38.3292C123.09 36.9299 122.726 35.774 121.997 35.0439C121.268 34.253 120.297 33.888 119.082 33.888C117.807 33.888 116.775 34.3138 115.924 35.1656C115.135 36.0173 114.649 37.1125 114.467 38.3292H123.09Z" fill="#2962FF"/>
								<path d="M130.863 49.402V22.4502H134.993V49.402H130.863Z" fill="#2962FF"/>
								<path d="M155.52 41.3104H142.95C143.01 43.0747 143.435 44.4132 144.407 45.2649C145.379 46.1167 146.472 46.6034 147.808 46.6034C148.779 46.6034 149.569 46.36 150.358 45.9342C151.087 45.5083 151.694 44.8391 152.24 43.9265L155.398 45.63C154.548 46.9684 153.516 48.0027 152.24 48.7328C150.965 49.4629 149.447 49.8279 147.686 49.8279C145.014 49.8279 142.889 49.037 141.249 47.3943C139.61 45.7516 138.82 43.4398 138.82 40.4586C138.82 37.5992 139.67 35.2264 141.31 33.4621C142.95 31.6977 145.014 30.7852 147.504 30.7852C150.054 30.7852 152.058 31.5761 153.455 33.0971C154.852 34.618 155.58 36.8691 155.58 39.7285V41.3104H155.52ZM151.512 38.3292C151.512 36.9299 151.147 35.774 150.419 35.0439C149.69 34.253 148.718 33.888 147.504 33.888C146.229 33.888 145.196 34.3138 144.346 35.1656C143.557 36.0173 143.071 37.1125 142.889 38.3292H151.512Z" fill="#2962FF"/>
								<path d="M169.972 48.1856C169.426 48.7331 168.819 49.0982 168.09 49.4024C167.361 49.7066 166.572 49.8282 165.661 49.8282C163.961 49.8282 162.625 49.4024 161.775 48.5506C160.864 47.6989 160.439 46.4212 160.439 44.7177V34.4359H157.402V31.2114H160.439V26.7701L164.568 26.04V31.2114H169.183V34.4359H164.568V44.5352C164.568 45.2653 164.689 45.8128 164.993 46.117C165.297 46.4821 165.722 46.6038 166.329 46.6038C166.633 46.6038 166.936 46.5429 167.24 46.4212C167.543 46.2996 167.847 46.0562 168.211 45.752L169.972 48.1856Z" fill="#2962FF"/>
								<path d="M172.035 46.3596L174.586 44.2303C175.254 45.1429 175.922 45.7513 176.65 46.1163C177.379 46.4813 178.229 46.6638 179.201 46.6638C180.112 46.6638 180.84 46.4813 181.387 46.0555C181.933 45.6296 182.237 45.082 182.237 44.2911C182.237 43.7436 181.994 43.2568 181.508 42.831C181.022 42.4051 180.233 42.1009 179.14 41.9184C176.772 41.4925 175.193 40.8233 174.221 39.8498C173.31 38.9372 172.825 37.7813 172.825 36.382C172.825 34.6785 173.432 33.2792 174.646 32.2449C175.861 31.2106 177.44 30.6631 179.322 30.6631C180.658 30.6631 181.873 30.9064 182.966 31.3323C184.059 31.819 184.97 32.4883 185.577 33.4617L183.026 35.5302C182.541 34.9218 181.933 34.496 181.387 34.1918C180.84 33.8876 180.051 33.7659 179.261 33.7659C178.411 33.7659 177.743 33.9484 177.257 34.3134C176.772 34.6785 176.529 35.226 176.529 35.8344C176.529 36.4428 176.772 36.8687 177.257 37.2337C177.743 37.5988 178.593 37.903 179.929 38.1463C181.994 38.5114 183.512 39.1198 184.484 40.0932C185.455 41.0666 186.002 42.2834 186.002 43.8652C186.002 45.6904 185.334 47.1506 184.059 48.1848C182.783 49.2191 181.144 49.7667 179.201 49.7667C177.561 49.7667 176.164 49.4625 174.95 48.8541C173.735 48.2457 172.764 47.4548 172.035 46.3596Z" fill="#2962FF"/>
							</svg>
						</div>
						<ul class="tab-links">
							<li class="active">
								<a href="#dashboard-sl">
									<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
										<path d="M5.11007 1.13281H1.83764C1.38581 1.13281 1.01953 1.49909 1.01953 1.95092V5.22335C1.01953 5.67518 1.38581 6.04146 1.83764 6.04146H5.11007C5.5619 6.04146 5.92818 5.67518 5.92818 5.22335V1.95092C5.92818 1.49909 5.5619 1.13281 5.11007 1.13281Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M13.2898 1.13281H10.0173C9.5655 1.13281 9.19922 1.49909 9.19922 1.95092V5.22335C9.19922 5.67518 9.5655 6.04146 10.0173 6.04146H13.2898C13.7416 6.04146 14.1079 5.67518 14.1079 5.22335V1.95092C14.1079 1.49909 13.7416 1.13281 13.2898 1.13281Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M5.11007 9.31348H1.83764C1.38581 9.31348 1.01953 9.67976 1.01953 10.1316V13.404C1.01953 13.8558 1.38581 14.2221 1.83764 14.2221H5.11007C5.5619 14.2221 5.92818 13.8558 5.92818 13.404V10.1316C5.92818 9.67976 5.5619 9.31348 5.11007 9.31348Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M13.2898 9.31348H10.0173C9.5655 9.31348 9.19922 9.67976 9.19922 10.1316V13.404C9.19922 13.8558 9.5655 14.2221 10.0173 14.2221H13.2898C13.7416 14.2221 14.1079 13.8558 14.1079 13.404V10.1316C14.1079 9.67976 13.7416 9.31348 13.2898 9.31348Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									</svg>

									<span>Dashboard</span>
								</a>
							</li>
							<?php if(MULTISITE_SITELETS_MODE === 'admin') { ?>
							<li>
								<a href="#widgets-sl">
									<svg width="17" height="16" viewBox="0 0 17 16" fill="none" xmlns="http://www.w3.org/2000/svg">
										<path d="M7.335 1.23136L1.74612 3.97677C1.41275 4.13365 1.41275 4.60429 1.74612 4.78078L7.335 7.5262C7.9233 7.82035 8.60966 7.82035 9.17835 7.5262L14.7672 4.78078C15.1006 4.6239 15.1006 4.15326 14.7672 3.97677L9.17835 1.23136C8.59004 0.937204 7.90369 0.937204 7.335 1.23136Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M1.55078 11.0361L7.33576 13.8796C7.92406 14.1737 8.61041 14.1737 9.19872 13.8796L14.9837 11.0361" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M1.55078 7.85938L7.33576 10.7028C7.92406 10.997 8.61041 10.997 9.19872 10.7028L14.9837 7.85938" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									</svg>
									<span>Widgets</span>
								</a>
							</li>
							<?php } ?>
							<li>
								<a href="?post_type=<?php echo MULTISITE_SITELETS_CUSTOM_POST_TYPE; ?>" data-link="true">
									<svg width="13" height="16" viewBox="0 0 13 16" fill="none" xmlns="http://www.w3.org/2000/svg">
										<path d="M11.2766 6.41954C11.2766 6.04143 11.1866 5.66333 11.0245 5.32123C10.8985 5.05115 10.7184 4.79908 10.5024 4.58302L7.67557 1.75621C7.45951 1.54015 7.20744 1.3601 6.93736 1.25207C6.59527 1.09003 6.21716 1 5.83905 1H3.13828C2.29204 1 1.58984 1.7022 1.58984 2.56645V12.5233C1.58984 13.3875 2.29204 14.0897 3.15629 14.0897H9.71015C10.5744 14.0897 11.2766 13.3875 11.2766 12.5233V6.40154V6.41954Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M11.0442 5.32111C10.9182 5.05103 10.7381 4.79896 10.522 4.5829L7.69524 1.7561C7.47918 1.54003 7.22711 1.35998 6.95703 1.25195V5.32111H11.0262H11.0442Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M7.3348 8.02246H4.41797" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M8.45111 10.7227H4.41797" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									</svg>
									<span>Sitelet Pages</span>
								</a>
							</li>
							<li>
								<a href="#feedback-sl">
									<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
										<path d="M1.5 1.5H14.5V14.5H1.5V1.5Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M1.5 1.5L8 8L14.5 1.5" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
									</svg>
									<span>Feedback</span>
								</a>
							</li>
							
						</ul>
					</div>
					<!-- Content -->
					<div class="tab-content-sl">
						<?php $this->welcome_page(); ?>
						<?php
							if(MULTISITE_SITELETS_MODE === 'admin') {
								$this->widget_settings_page();
							}
						?>
						<?php $this->feedback_page(); ?>
					</div>
				</div>
			</div>
		<?php
	}

	function welcome_page() {
		?>
		<div id="dashboard-sl-tab" class="tab active">
			<div class="head__title_tab">
				<div class="row__col">
					<div class="col__60">
						<h2 class="title__tab">
							<span class="__line_bottom">
								<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
										<path d="M5.11007 1.13281H1.83764C1.38581 1.13281 1.01953 1.49909 1.01953 1.95092V5.22335C1.01953 5.67518 1.38581 6.04146 1.83764 6.04146H5.11007C5.5619 6.04146 5.92818 5.67518 5.92818 5.22335V1.95092C5.92818 1.49909 5.5619 1.13281 5.11007 1.13281Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M13.2898 1.13281H10.0173C9.5655 1.13281 9.19922 1.49909 9.19922 1.95092V5.22335C9.19922 5.67518 9.5655 6.04146 10.0173 6.04146H13.2898C13.7416 6.04146 14.1079 5.67518 14.1079 5.22335V1.95092C14.1079 1.49909 13.7416 1.13281 13.2898 1.13281Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M5.11007 9.31348H1.83764C1.38581 9.31348 1.01953 9.67976 1.01953 10.1316V13.404C1.01953 13.8558 1.38581 14.2221 1.83764 14.2221H5.11007C5.5619 14.2221 5.92818 13.8558 5.92818 13.404V10.1316C5.92818 9.67976 5.5619 9.31348 5.11007 9.31348Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
										<path d="M13.2898 9.31348H10.0173C9.5655 9.31348 9.19922 9.67976 9.19922 10.1316V13.404C9.19922 13.8558 9.5655 14.2221 10.0173 14.2221H13.2898C13.7416 14.2221 14.1079 13.8558 14.1079 13.404V10.1316C14.1079 9.67976 13.7416 9.31348 13.2898 9.31348Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								</svg>
								<span>Dashboard</span>
							</span>
						</h2>
						<h3 class="sub_head__tab">
							Manage Your Multisite Website Systems -
							<span>with One Click</span>
						</h3>
					</div>
					<div class="col__40">
						<img src="<?php echo plugin_dir_url(__FILE__); ?>assets/img/dashboard.svg" class="w__90" alt="">
					</div>
				</div>
			</div>
			<div class="__container_tab">
					<div class="row__col br__radius __bg_box mt__3 center__items">
						<div class="col__40">
							<img src="<?php echo plugin_dir_url(__FILE__); ?>assets/img/easy-document.png" alt="" class="w__90">
						</div>
						<div class="col__60">
							<h2 class="_title__content">Easy Documentation</h2>
							<p>
							With Easy Documentation, you’ll never feel lost—everything you need is right at your fingertips, ensuring that you can make the most of the Sitelets plugin with minimal effort!
							</p>
							<div class="__btn__container">
								<a href="#" class="__btn_sl">First steps</a>
							</div>
						</div>
					</div>
					<div class="row__col br__radius __bg_box mt__3 center__items reverse__mobile">
						<div class="col__60">
							<h2 class="_title__content">Friendly and attentive assistance.</h2>
							<p>
							With friendly customer support and expert guidance, Sitelets makes your multisite-building experience seamless and enjoyable. Whether you need help setting up or customizing features, our team is here to provide first-class assistance every step of the way.
							</p>
							<div class="__btn__container">
								<a href="#" class="__btn_sl">Support</a>
							</div>
						</div>
						<div class="col__30">
							<img src="<?php echo plugin_dir_url(__FILE__); ?>assets/img/friendly.png" alt="">
						</div>
					</div>
					<div class="row__col br__radius __bg_box mt__3 center__items">
						<div class="col__30">
							<img src="<?php echo plugin_dir_url(__FILE__); ?>assets/img/woman-smartphone.png" alt="" class="w__90">
						</div>
						<div class="col__60">
							<h2 class="_title__content">Satisfied with our experience?</h2>
							<p>
							We'd love to hear your feedback! You can rate our Sitelets plugin and let us know how we’re doing. Your insights help us improve and continue delivering the best service possible. Rate us now and help shape the future of Sitelets.
							</p>
							<div class="__btn__container">
								<a href="#" class="__btn_sl">Rate Sitelets</a>
							</div>
						</div>
					</div>

					<div class="mt__3"></div>
			</div>

		</div>
		<?php
	}

	public function widget_settings_page() {
		$widgets = $this->editor_controller->get_all_widgets();
        $options = get_option( MULTISITE_SITELETS_PERMISSIONS_SLUG . '_elementor_widgets_restrictor_options', [] );

		// put 'basic' at beginnin of $widgets[]
		$basic = $widgets['basic'];
		unset($widgets['basic']);
		$widgets = array_merge(['basic' => $basic], $widgets);

		$widget_id = 1;

		?>
		<div id="widgets-sl-tab" class="tab">
			<form method="post" action="options.php#widgets-sl" class="w__100">
				<?php settings_fields( MULTISITE_SITELETS_PERMISSIONS_SLUG . '_elementor_widgets_restrictor' ); ?>

				<div class="head__title_tab __line_bottom space__between">
					<h2 class="title__tab m__0">
						<svg width="17" height="16" viewBox="0 0 17 16" fill="none" xmlns="http://www.w3.org/2000/svg">
								<path d="M7.335 1.23136L1.74612 3.97677C1.41275 4.13365 1.41275 4.60429 1.74612 4.78078L7.335 7.5262C7.9233 7.82035 8.60966 7.82035 9.17835 7.5262L14.7672 4.78078C15.1006 4.6239 15.1006 4.15326 14.7672 3.97677L9.17835 1.23136C8.59004 0.937204 7.90369 0.937204 7.335 1.23136Z" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								<path d="M1.55078 11.0361L7.33576 13.8796C7.92406 14.1737 8.61041 14.1737 9.19872 13.8796L14.9837 11.0361" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
								<path d="M1.55078 7.85938L7.33576 10.7028C7.92406 10.997 8.61041 10.997 9.19872 10.7028L14.9837 7.85938" stroke="#2962FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
						</svg>
						<span>Widgets</span>
					</h2>
					<div class="__action__btn_tabs">
						<div class="__flex_act_tabs">
							<a href="#!" class="disabled__all __all_act">Disable All</a>
							<div class="__check__animate">
								
								<input type="checkbox" name="selected__all_tabs" id="selected__all_tabs">
								<label for="selected__all_tabs">
									<div class="__act_checkbox_tabs">
										<div class="element__check_act">
											<div class="__text_act __text_on">ON</div>
											<div class="__icon__act_check">
												<span class="__icon__act_on">
													<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
														<path d="M0 4H10" stroke="#2962FF"/>
														<path d="M7 1L10 4L7 7" stroke="#2962FF"/>
													</svg>
												</span>
												<span class="__icon__act_off">
													<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
														<path d="M11 4L1 4" stroke="white"/>
														<path d="M4 7L1 4L4 1" stroke="white"/>
													</svg>
												</span>
											</div>
											<div class="__text_act __text_off">OFF</div>
										</div>
									</div>
								</label>
							</div>
							<a href="#!" class="enable__all __all_act">Enable All</a>
						</div>
						<button type="submit" class="__btn_sl">Save</button>
					</div>
				</div>
				<div class="__container_tab">
					<div class="row__col">
						<div class="col__60">
							<p>You can easily enable or disable widgets that you are not using on your sites. This will not only help you maintain a more organized environment, but will also significantly improve the loading speed of your site.</p>
						</div>
					</div>
					<?php foreach ( $widgets as $category => $widgets ) : ?>
						<!--- Basic section -->
						<section class="section__widget">
							<div class="row__col">
								<div class="col__100">
									<div class="flex__action_head_box">
										<h2><?php echo esc_html( ucwords($category) ); ?></h2>
										<div class="__flex_act_tabs">
											<a href="#!" class="disabled__all __all_act">Disable All</a>
											<div class="__check__animate">
												<input type="checkbox" name="selected__all_<?php echo esc_html($category); ?>" id="selected__all_<?php echo esc_html($category); ?>">
												<label for="selected__all_<?php echo esc_html($category); ?>">
													<div class="__act_checkbox_tabs">
														<div class="element__check_act">
															<div class="__text_act __text_on">ON</div>
															<div class="__icon__act_check">
																<span class="__icon__act_on">
																	<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
																		<path d="M0 4H10" stroke="#2962FF"/>
																		<path d="M7 1L10 4L7 7" stroke="#2962FF"/>
																	</svg>
																</span>
																<span class="__icon__act_off">
																	<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
																		<path d="M11 4L1 4" stroke="white"/>
																		<path d="M4 7L1 4L4 1" stroke="white"/>
																	</svg>
																</span>
															</div>
															<div class="__text_act __text_off">OFF</div>
														</div>
													</div>
												</label>
											</div>
											<a href="#!" class="enable__all __all_act">Enable All</a>
										</div>
									</div>
								</div>
							</div>

							<div class="row__col">
								<?php foreach ( $widgets as $widget ) : ?>
									<div class="col__33 col__tb_50">
										<div class="__box_act__checkbox">
											<div class="__check__animate">
												<input type="checkbox" name="<?php echo MULTISITE_SITELETS_PERMISSIONS_SLUG; ?>_elementor_widgets_restrictor_options[]" id="<?php echo esc_html($category); ?>__<?php echo $widget_id; ?>" value="<?php echo esc_attr( $widget ); ?>" <?php checked( !$options || in_array( $widget, $options, true ) ); ?>>
												<label for="<?php echo esc_html($category); ?>__<?php echo $widget_id; ?>">
													<div class="__text_box_act_checkbox"><?php echo esc_html( $widget ); ?></div>
													<div class="__act_checkbox_tabs">
														<div class="element__check_act">
															<div class="__text_act __text_on">ON</div>
															<div class="__icon__act_check">
																<span class="__icon__act_on">
																	<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
																		<path d="M0 4H10" stroke="#2962FF"/>
																		<path d="M7 1L10 4L7 7" stroke="#2962FF"/>
																	</svg>
																</span>
																<span class="__icon__act_off">
																	<svg width="11" height="8" viewBox="0 0 11 8" fill="none" xmlns="http://www.w3.org/2000/svg">
																		<path d="M11 4L1 4" stroke="white"/>
																		<path d="M4 7L1 4L4 1" stroke="white"/>
																	</svg>
																</span>
															</div>
															<div class="__text_act __text_off">OFF</div>
														</div>
													</div>
												</label>
											</div>
										</div>
									</div>
								<?php $widget_id++; endforeach; ?>
							</div>
						</section>
					<?php endforeach; ?>
				</div>

				<!-- Footer box -->
				<div class="row__col footer__content_tab __line_top flex__end mt__3">
				
					<button type="submit" class="__btn_sl mt__2">Save</button>
				</div>

			</form>
		</div>
		<?php
	}

	public function feedback_page() {
		$current_user = wp_get_current_user();
		$user_role = implode(', ', $current_user->roles);
		$site_domain = parse_url(get_home_url(), PHP_URL_HOST);
		$user_email = $current_user->user_email; // Get the current user's email
		$plugins = get_plugins();
        $installed_plugins = implode(", ", array_keys($plugins));

		?>
		<div id="feedback-sl-tab" class="tab">
			<h2>Submit Feedback or a Bug Report</h2>
            <p>Use the form below to submit feedback or a bug report. Please provide as much detail as possible.</p>
			
			<!-- Bug Report Form -->
			<form id="bug-report-form">
				<input type="hidden" id="installed-plugins" value="<?php echo esc_attr($installed_plugins); ?>">

				<table class="form-table">
					<tr>
						<th><label for="bug-title">Subject</label></th>
						<td><input type="text" id="bug-title" name="title" class="regular-text" required></td>
					</tr>
					<tr>
						<th><label for="bug-description">Description</label></th>
						<td><textarea id="bug-description" name="description" class="large-text" rows="5" required></textarea></td>
					</tr>
					<tr>
						<th><label for="bug-type">Type of Report</label></th>
						<td>
							<select id="bug-type" name="type" class="regular-text" required>
								<option value="bug">Bug</option>
								<option value="feature">Feature Request</option>
								<option value="feedback">Feedback</option>
								<option value="other">Other</option>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="bug-severity">Severity</label></th>
						<td>
							<select id="bug-severity" name="severity" class="regular-text" required>
								<option value="low">Low</option>
								<option value="medium">Medium</option>
								<option value="high">High</option>
								<option value="critical">Critical</option>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="user-email">Email</label></th>
						<td><input type="email" id="user-email" name="email" value="<?php echo esc_attr($user_email); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label>User</label></th>
						<td><input type="text" id="user-name" value="<?php echo esc_attr($current_user->user_login); ?>" class="regular-text" readonly></td>
					</tr>
					<tr>
						<th><label>User Role</label></th>
						<td><input type="text" id="user-role" value="<?php echo esc_attr($user_role); ?>" class="regular-text" readonly></td>
					</tr>
					<tr>
						<th><label>Site Domain</label></th>
						<td><input type="text" id="site-domain" value="<?php echo esc_attr($site_domain); ?>" class="regular-text" readonly></td>
					</tr>
				</table>
				<div class="__btn__container" id="submit_feedback_link">
					<a href="#" class="__btn_sl">Submit Feedback</a>
				</div>
			</form>

			<script language="javascript">
				// Submit form when link clicked
				jQuery('#submit_feedback_link > a').click(function(e) {
					e.preventDefault();
					
					jQuery('#bug-report-form').submit();
				});
			</script>
			
			<div id="bug-report-message" style="margin-top: 20px;"></div>
		</div>
		<?php
	}



    // Custom post type for sitelets
	public function post_type() {

		register_taxonomy_for_object_type('category', MULTISITE_SITELETS_CUSTOM_POST_TYPE);
		register_taxonomy_for_object_type('post_tag', MULTISITE_SITELETS_CUSTOM_POST_TYPE);
	
        $args = array(
            'labels' => array(
                'name'          => __('Sitelet Pages', 'textdomain'),
                'singular_name' => __('Sitelet Page', 'textdomain'),
				'menu_name' => 'Sitelets',
				'all_items' => 'Sitelet Pages',
            ),
            'menu_icon'     => 'dashicons-list-view',
            'menu_position' => 20,
            'public'        => true,
            'has_archive'   => false,
            //'rewrite'       => array('slug' => '/sitelet_pages_slug','with_front' => false, 'pages' => true),
            'supports'      => array( 'title', 'author', 'thumbnail', 'excerpt', 'custom-fields', 'page-attributes', 'elementor' ),
            'show_in_rest'  => true,
            'map_meta_cap'  => true,
            'show_in_menu'  => true,
            'show_in_nav_menus' => true,
            'capability_type' => array(MULTISITE_SITELETS_CUSTOM_POST_TYPE, MULTISITE_SITELETS_CUSTOM_POST_TYPE.'s'),
            'capabilities' => array( 'create_posts' => 'create_sitelet_pages' ),
            'hierarchical' => true,
        );
        
		register_post_type(MULTISITE_SITELETS_CUSTOM_POST_TYPE,$args);

		flush_rewrite_rules();

        $wp_roles = wp_roles();

        foreach($wp_roles->roles as $role_name => $role) {
            $role = get_role( $role_name );

            $role->add_cap( 'edit_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE );
            $role->add_cap( 'edit_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE . 's' );
            $role->add_cap( 'edit_others_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE . 's' );
            $role->add_cap( 'publish_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE . 's' );
            $role->add_cap( 'read_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE );
            $role->add_cap( 'read_private_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE . 's' );
            //$role->add_cap( 'delete_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE );
            //$role->add_cap( 'delete_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE . 's' );
            $role->add_cap( 'edit_published_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE . 's' );
            //$role->add_cap( 'delete_published_' . MULTISITE_SITELETS_CUSTOM_POST_TYPE . 's' );
        }
	}

	public function sitelet_publish($post_id, $post) {
		if(is_admin() && is_main_site()) {
			
		}
	}
	

	public function enable_custom_post_type_for_user($user_id) {
	    $meta_value = get_user_option('metaboxhidden_nav-menus', $user_id);

		if (is_array($meta_value)) {
			$index = array_search('add-post-type-' . MULTISITE_SITELETS_CUSTOM_POST_TYPE, $meta_value);
			if ($index !== false) {
				unset($meta_value[$index]);
				update_user_option($user_id, 'metaboxhidden_nav-menus', $meta_value, true);
			}
		}
	}

	public function media_type() {
		// $args = array(
		// 	'labels' => array(
		// 		'name'          => __('Sitelet Media', 'textdomain')
		// 	),
		// 	'menu_icon' => 'dashicons-media-default',
		// 	'public'      => true,
		// 	'has_archive' => true,
		// 	'rewrite'	  => array('slug' => 'sitelet-media'),
		// 	'supports' => array('title', 'editor', 'thumbnail'),
		// 	'exclude_from_search' => false,
     	// 	'capability_type' => 'post',
		// 	'hierarchical' => false,
		// 	'has_archive' => true,
		// );

		// if(MULTISITE_SITELETS_MODE === 'sitelet')
		// 	$args['capabilities'] = array(
		// 		'delete_posts' => 'do_not_allow',
		// 		'create_posts' => 'do_not_allow',
		// 		'elementor' => true
		// 	);
		// else
		// 	$args['capabilities'] = array(
		// 		'elementor' => true
		// 	);

		// register_post_type(self::$custom_media_type,$args);

		// flush_rewrite_rules();
	}

	public function include_custom_post_type_in_query($query) {
		if (!is_admin() && $query->is_main_query() && $query->is_single()) {
			$current_post_types = (array) $query->get('post_type');
			if (!in_array('sitelet_page', $current_post_types)) {
				$current_post_types[] = 'sitelet_page';
			}
			if (!in_array('post', $current_post_types)) {
				$current_post_types[] = 'post';
			}
			if (!in_array('page', $current_post_types)) {
				$current_post_types[] = 'page';
			}
			$query->set('post_type', $current_post_types);
		}

		$orderby = $query->get('orderby');

		if($orderby == 'sitelet_publish') {
			$meta_query = array(
				'relation' => 'OR',
				array(
					'key' => '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_published_date',
					'compare' => 'NOT EXISTS', // see note above
				),
				array(
					'key' => '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_published_date',
				),
			);
	
			$query->set( 'meta_query', $meta_query );
			$query->set( 'orderby', 'meta_value' );
		}
	}

	// Add sitelet specific commands to page lists
	public function post_row_actions( $actions, $post ) {
		if($post->post_type == MULTISITE_SITELETS_CUSTOM_POST_TYPE) {
			$new_actions = array();

            $new_actions['edit'] = $actions['edit'];

			if($post->post_status != 'trash') {
				// if (isset($actions['edit_with_elementor'])) {
				// 	$new_actions['edit_with_elementor'] = $actions['edit_with_elementor'];

				// 	// Remove the 'Edit with Elementor' action
				// 	unset($actions['edit_with_elementor']);
				// }
				// else
				// {
				// 	$elementor_url = add_query_arg([
				// 		'post'   => $post->ID,
				// 		'action' => 'elementor',
				// 	], admin_url('post.php'));

				// 	$new_actions['edit_with_elementor'] = '<a href="' . esc_url($elementor_url) . '">' . __('Edit with Elementor', 'text-domain') . '</a>';
				// }

				if(isset($actions['inline hide-if-no-js'])) {
					$new_actions['inline hide-if-no-js'] = $actions['inline hide-if-no-js'];
					unset($actions['inline hide-if-no-js']);
				}
			}

			if(isset($actions['trash'])) {
				if(MULTISITE_SITELETS_MODE === 'admin')
					$new_actions['trash'] = $actions['trash'];

				unset($actions['trash']);
			}

			if(isset($actions['view'])) {
				//$new_actions['view'] = $actions['view'];
				$slug = $post->post_name;
				$new_actions['view'] = '<a href="' . esc_url(home_url('/' . $slug)) . '" target="_blank">' . __('View') . '</a>';
				unset($actions['view']);
			}

			if(isset($actions['preview'])) {
				$new_actions['preview'] = $actions['preview'];
				unset($actions['preview']);
			}

			if($post->post_status == 'publish' && MULTISITE_SITELETS_MODE === 'admin')
			{
				//$new_actions['publish_to_sitelets'] = '<a href="' . esc_url(add_query_arg('publish_to_sitelets', $post->ID)) . '">Publish to Sitelets</a>';
				// Add link with nonce
				$new_actions['publish_to_sitelets'] = '<a href="' . esc_url(add_query_arg(array('publish_to_sitelets' => $post->ID, '_wpnonce' => wp_create_nonce('publish_to_sitelets')))) . '">Publish to Sitelets</a>';
			}

			if(MULTISITE_SITELETS_MODE === 'sitelet')
			{
				//$new_actions['compare_to_main_site'] = '<a href="' . esc_url(add_query_arg('compare_to_main_site', $post->ID)) . '">Compare to Main Site</a>';
			}

			$new_actions = array_merge($new_actions, $actions);
		}
		else {
			$new_actions = $actions;

			if($post->post_type == 'post' || $post->post_type == 'page') {
				// Verify post is correctly formatted for editor and is editable by current user
				if(MULTISITE_SITELETS_MODE === 'admin' && $this->editor_controller->can_be_copied_to_sitelet_pages($post->ID)) {
					$new_actions['copy_to_sitelet_pages'] = '<a href="' . esc_url(add_query_arg(array('copy_to_sitelet_pages' => $post->ID, '_wpnonce' => wp_create_nonce('copy_to_sitelet_pages')))) . '">Copy to Sitelet Pages</a>';
				}
			}
		}

		return $new_actions;
	}

	public function wp_initialize_site( $site) {
		if( $this->license_controller->activate_site($site->blog_id) )
			$this->sync_sitelet_pages_to_new_site($site);
	}

	public function sync_sitelet_pages_to_new_site( $site ) {

		switch_to_blog($site->blog_id);

		// 'Hello World!' post
		wp_delete_post( 1, true );

		// 'Sample page' page
		wp_delete_post( 2, true );

		// switch to the multisite main site
		switch_to_blog( get_main_site_id() );

		// Get all published posts of the custom post type
		$posts = get_posts( array(
			'post_type'      => MULTISITE_SITELETS_CUSTOM_POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
		) );

		// Check if there are any posts to sync
		if ( $posts ) {
			$this->update_sitelet_posts($posts, $site->blog_id);
		}

		// Copy standard posts and pages from the main site
		$this->sync_main_posts_to_site($site->blog_id);

		switch_to_blog( get_main_site_id() );

		$default_kit = get_option( 'elementor_active_kit', false );

		// Get all published posts of the custom post type
		$main_templates = get_posts( array(
			'post_type'      => 'elementor_library',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
		) );

		if($main_templates) {
			$new_ids = $this->update_sitelet_posts($main_templates, $site->blog_id);

			if($default_kit) {
				switch_to_blog($site->blog_id);

				update_option( 'elementor_active_kit', $new_ids[$default_kit] );
			}
		}

		// Restore current blog in case it hasn't already been
		restore_current_blog();
	}

	public function sync_main_posts_to_site($blog_id) {
		switch_to_blog( get_main_site_id() );

		$posts = get_posts( array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1
		) );

		foreach($posts as $k => $post) {
			$sitelet_permissions = get_post_meta($post->ID, 'sitelet_permissions', true);

			if(!$sitelet_permissions)
				unset($posts[$k]);
		}

		$pages = get_posts( array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => -1
		) );

		foreach($pages as $k => $post) {
			$sitelet_permissions = get_post_meta($post->ID, 'sitelet_permissions', true);

			if(!$sitelet_permissions)
				unset($pages[$k]);
		}


		// Switch to new site
		switch_to_blog( $blog_id );

		// Copy posts to new site
		foreach($posts as $post) {
			$post_id = wp_insert_post( array(
				'post_author'  => $post->post_author,
				'post_content' => $post->post_content,
				'post_title'   => $post->post_title,
				'post_name'    => $post->post_name,
				'post_excerpt' => $post->post_excerpt,
				'post_status'  => $post->post_status,
				'post_type'    => $post->post_type,
				'post_date'    => $post->post_date,
				'post_date_gmt' => $post->post_date_gmt,
			) );
		}

		foreach($pages as $post) {
			$post_id = wp_insert_post( array(
				'post_author'  => $post->post_author,
				'post_content' => $post->post_content,
				'post_title'   => $post->post_title,
				'post_name'    => $post->post_name,
				'post_excerpt' => $post->post_excerpt,
				'post_status'  => $post->post_status,
				'post_type'    => $post->post_type,
				'post_date'    => $post->post_date,
				'post_date_gmt' => $post->post_date_gmt,
			) );
		}
	}

	// Insert or update posts in subsite
	public function update_sitelet_posts($posts, $blog_id) {
		$time = current_time('mysql');

		$ids = array();

		// Loop through each post and add it to the specified site
		foreach ( $posts as $post ) {
			$postarr = array(
				'post_author'  => $post->post_author,
				'post_content' => $post->post_content,
				'post_title'   => $post->post_title,
				'post_name'    => $post->post_name,
				'post_excerpt' => $post->post_excerpt,
				'post_status'  => $post->post_status,
				'post_type'    => $post->post_type,
				'post_date'    => $time,
				'post_date_gmt' => current_time('mysql', 1),
			);

			// switch to the multisite main site
			switch_to_blog( get_main_site_id() );

			$orig_meta = get_post_meta($post->ID);
			$revision_id = wp_get_latest_revision_id_and_total_count($post->ID)['latest_id'];

			// Switch to the specified site
			switch_to_blog( $blog_id );

			// Check if the post already exists using the original post ID
			$existing_posts = get_posts( array(
				'post_type'      => MULTISITE_SITELETS_CUSTOM_POST_TYPE,
				'posts_per_page' => -1
			) );

			$existing_post = false;

			foreach($existing_posts as $k => $epost) {
				$original_id = get_post_meta($epost->ID, '_original_post_id', true);
	
				if($original_id == $post->ID)
				{
					$existing_post = $epost;
					break;
				}
			}

			// If the post already exists, update it
			if ( $existing_post ) {
				// What should happen here?
				$post_id = $postarr['ID'] = $existing_post->ID;

				wp_update_post( $postarr );
				wp_cache_flush();
			} else {
				// Insert the post into the specified site
				$post_id = wp_insert_post( $postarr );

				if(!$post_id) {
					continue;
				}

				// store original post ID and set revision
				update_post_meta( $post_id, '_original_post_id', $post->ID );
			}

			$ids[$post->ID] = $post_id;
				
			update_post_meta( $post_id, '_original_post_revision', $revision_id );
			update_post_meta( $post_id, '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_published_date', $time );
			update_post_meta( $post_id, '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_published_by', get_current_user_id() );

			// WP Meta data
			// if( isset($orig_meta['_wp_page_template']) ) {
			// 	update_post_meta( $post_id, '_wp_page_template', $orig_meta['_wp_page_template'][0] );
			// }

			// Update the post meta
			foreach($orig_meta as $key => $value) {
				update_post_meta( $post_id, $key, $value[0] );
			}

			// Editor Specific Meta
			$this->editor_controller->update_meta_for_publish($post_id, $orig_meta);
		}

		// Restore original site
		restore_current_blog();

		return $ids;
	}

	// Add bulk action for publishing
	public function bulk_action_sitelet($bulk_actions) {
		if(is_main_site()) {
			$bulk_actions['sitelets_publish'] = 'Publish to Sitelets';
		}
		return $bulk_actions;
	}

	public function bulk_action($bulk_actions) {
		if(is_main_site()) {
			$bulk_actions['copy_to_sitelet_pages'] = 'Copy to Sitelet Pages';
		}
		return $bulk_actions;
	}

	// Push the posts to the sub sites
	public function bulk_action_handler($redirect_to, $doaction, $post_ids) {
		switch($doaction) {
			case 'sitelets_publish':
				// Get all published posts of the custom post type
				$posts = get_posts( array(
					'post_type'      => MULTISITE_SITELETS_CUSTOM_POST_TYPE,
					'posts_per_page' => -1,
					'post__in'       => $post_ids,
				) );

				// Check if there are any posts to sync
				if ( $posts ) {
					// Get the site IDs
					$blog_ids = get_sites( array( 'fields' => 'ids' ) );

					// Loop through each site
					foreach ( $blog_ids as $blog_id ) {
						// Skip the main site
						if ( get_current_blog_id() === $blog_id ) {
							continue;
						}

						$this->update_sitelet_posts($posts, $blog_id);
					}
				}
				break;
			case 'copy_to_sitelet_pages':
				// Get all published posts of the custom post type
				$posts = get_posts( array(
					'post_type'      => 'post',
					'posts_per_page' => -1,
					'post__in'       => $post_ids,
				) );

				// Check if there are any posts to sync
				if ( $posts ) {
					$this->duplicate_post_to_sitelet_pages($post_ids);
				}
				break;
			default:
				return $redirect_to;
		}
	}

	public function handle_publish_to_sitelets() {
		if (isset($_GET['publish_to_sitelets'])) {
			if (!isset($_REQUEST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])), 'publish_to_sitelets')) {
				exit;
			}
	
			$post_id = intval($_GET['publish_to_sitelets']);
	
			$post = get_post($post_id);

			if($post->post_type != MULTISITE_SITELETS_CUSTOM_POST_TYPE)
				return;

			update_post_meta( $post_id, '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_published_date', current_time('mysql') );
			update_post_meta( $post_id, '_' . MULTISITE_SITELETS_PERMISSIONS_SLUG . '_published_by', get_current_user_id() );


			// Check if there are any posts to sync
			if ( $post && $post->post_type === MULTISITE_SITELETS_CUSTOM_POST_TYPE ) {
				// Get the site IDs
				$blog_ids = get_sites( array( 'fields' => 'ids' ) );

				// Loop through each site
				foreach ( $blog_ids as $blog_id ) {
					// Skip the main site
					if ( get_current_blog_id() === $blog_id ) {
						continue;
					}

					$this->update_sitelet_posts(array($post), $blog_id);
				}
			}
			else // Display an error
			{
				// Add an error message
				add_settings_error(
					'publish_to_sitelets',
					'publish_to_sitelets_error',
					'Invalid post ID',
					'error'
				);
			}
	
			// Redirect to avoid duplicate actions on page refresh
			wp_redirect(remove_query_arg('publish_to_sitelets'));
			exit;
		}
	}

	public function handle_copy_to_sitelet_pages() {
		if (isset($_GET['copy_to_sitelet_pages'])) {
			if (!isset($_REQUEST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])), 'copy_to_sitelet_pages')) {
				exit;
			}

			$post_id = intval($_GET['copy_to_sitelet_pages']);

			$post = get_post($post_id);

			// Check if there are any posts to sync
			if ( $post && ($post->post_type == 'post' || $post->post_type == 'page') && $this->editor_controller->can_be_copied_to_sitelet_pages($post_id)) {
				$this->duplicate_post_to_sitelet_pages($post_id);
			}
			else // Display an error
			{
				// Add an error message
				add_settings_error(
					'copy_to_sitelet_pages',
					'copy_to_sitelet_pages_error',
					'Invalid post ID',
					'error'
				);
			}
	
			// Redirect to avoid duplicate actions on page refresh
			wp_redirect(remove_query_arg('_wpnonce', remove_query_arg('copy_to_sitelet_pages')));
			exit;
		}
	}

	function duplicate_post_to_sitelet_pages(int $post_id): int
	{
		$old_post = get_post($post_id);
		if (!$old_post) {
			// Invalid post ID, return early.
			return 0;
		}

		$title = $old_post->post_title;

		// Create new post array.
		$new_post = [
			'post_title'  => $title,
			'post_name'   => sanitize_title($title . '-' . str_replace('_','-',MULTISITE_SITELETS_CUSTOM_POST_TYPE)),
			'post_author'  => $old_post->post_author,
			'post_excerpt' => $old_post->post_excerpt,
			'post_status' => $old_post->post_status,
			'post_type'   => MULTISITE_SITELETS_CUSTOM_POST_TYPE
		];

		// Insert new post.
		$new_post_id = wp_insert_post($new_post);

		// Copy post meta.
		$post_meta = get_post_custom($post_id);

		$post_meta['_elementor_template_type'] = ['wp-page'];

		foreach ($post_meta as $key => $values) {
			if($key == '_edit_lock' || $key == '_edit_last')
				continue;

			foreach ($values as $value) {
				// determine if $value is json encoded
				$value = maybe_unserialize( $value);

				if($key == '_elementor_data') {
					add_post_meta($new_post_id, $key, wp_slash($value));
				} else {
					add_post_meta($new_post_id, $key, $value);
				}
			}
		}

		// Copy post taxonomies.
		$taxonomies = get_post_taxonomies($post_id);
		foreach ($taxonomies as $taxonomy) {
			$term_ids = wp_get_object_terms($post_id, $taxonomy, ['fields' => 'ids']);
			wp_set_object_terms($new_post_id, $term_ids, $taxonomy);
		}

		// Return new post ID.
		return $new_post_id;
	}

	public function handle_compare_to_main_site() {
		
		// if (isset($_GET['compare_to_main_site'])) {
		// 	$post_id = intval($_GET['compare_to_main_site']);
	
		// 	// Get post data
		// 	$post = get_post($post_id);

		// 	// if post type is not sitelet_page, return
		// 	if($post->post_type != MULTISITE_SITELETS_CUSTOM_POST_TYPE)
		// 		return;

		// 	// Check if there are any posts to sync
		// 	if ( $post && $post->post_type === MULTISITE_SITELETS_CUSTOM_POST_TYPE ) {
		// 		// Get the site IDs
		// 		$blog_ids = get_sites( array( 'fields' => 'ids' ) );

		// 		// Loop through each site
		// 		foreach ( $blog_ids as $blog_id ) {
		// 			// Skip the main site
		// 			if ( get_current_blog_id() === $blog_id ) {
		// 				continue;
		// 			}

		// 			$this->update_sitelet_posts(array($post), $blog_id);
		// 		}
		// 	}
		// 	else // Display an error
		// 	{
		// 		// Add an error message
		// 		add_settings_error(
		// 			'publish_to_sitelets',
		// 			'publish_to_sitelets_error',
		// 			'Invalid post ID',
		// 			'error'
		// 		);
		// 	}
	
		// 	// Redirect to avoid duplicate actions on page refresh
		// 	wp_redirect(remove_query_arg('publish_to_sitelets'));
		// 	exit;
		// }
	}

	// Display an admin notice after the bulk action is completed
	public function bulk_action_admin_notice() {
		if (!isset($_REQUEST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])), 'publish_to_sitelets')) {
			return;
		}

		if (!empty($_REQUEST['sitelets_publish_done'])) {
			$count = intval($_REQUEST['sitelets_publish_done']);
			echo(esc_html("<div class=\"notice notice-success is-dismissible\"><p>$count pages have been pushed to the sitelets.</p></div>"));
		}
	}

    public function delete_multisite_posts_with_original_id($post_id) {
		static $deleting_multisite_page = false;

		// Prevent infinite loop
		if ( $deleting_multisite_page ) {
			return;
		}

		$deleting_multisite_page = true;

		// Get the post
		$post = get_post( $post_id );

		// Check if the post is of the custom post type
		if ( $post && $post->post_type === MULTISITE_SITELETS_CUSTOM_POST_TYPE ) {
			// Get the site IDs
			$blog_ids = get_sites( array( 'fields' => 'ids' ) );

			// Loop through each site
			foreach ( $blog_ids as $blog_id ) {
				// Skip the main site
				if ( get_current_blog_id() === $blog_id ) {
					continue;
				}

				// Switch to the specified site
				switch_to_blog( $blog_id );

				// Get the post with the original post ID
				$posts = get_posts( array(
					'post_type'      => MULTISITE_SITELETS_CUSTOM_POST_TYPE,
					'posts_per_page' => -1,
					// 'meta_key'       => '_original_post_id',
					// 'meta_value'     => $post_id,
					'post_status'    => 'any'
				) );

				$existing_post = false;

				foreach($posts as $k => $epost) {
					$original_id = get_post_meta($epost->ID, '_original_post_id', true);
		
					if(!$original_id == $post->ID)
					{
						$existing_post = $epost;
						break;
					}
				}

				// If the post exists, delete it
				if ( $existing_post ) {
					wp_delete_post( $existing_post->ID, true );
				}

				// Restore original site
				restore_current_blog();
			}
		}

		$deleting_multisite_page = false;
	}

	// Set Elementor to default editor upon sitelet page creation
	public function main_site_save_post($post_id, $post, $update) {
		if( get_post_type( $post_id ) == MULTISITE_SITELETS_CUSTOM_POST_TYPE && !$update) {
			update_post_meta($post_id, '_elementor_edit_mode', 'builder');
		}
	}

    public function sitelet_save_post($post_id, $post, $update) {
		// Ensure we are not in an autosave or auto-draft process
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
			return $post_id;
		}

		if(isset($_REQUEST['action']) && $_REQUEST['action'] == 'trash') {
			return $post_id;
		}

		if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'update-post_' . $post_id)) {
			return $post_id;
		}

		// Only execute for certain post types, if needed (e.g. not 'post' or 'page')
		$post_type = get_post_type($post_id);
		if ($post_type != MULTISITE_SITELETS_CUSTOM_POST_TYPE) {
			return $post_id;
		}

		// Fetch all existing meta data for the post
		$meta_data = get_post_meta($post_id);

		if(empty($meta_data))
			return $post_id;

		// Prepare the data for a single query
		$values = [];
		foreach ($meta_data as $key => $meta_values) {
			// Skip if the meta field already has '_sitelet' appended
			if (strpos($key, '_sitelet') !== false) {
				continue;
			}

			// Create new meta key with '_sitelet' appended
			$new_key = $key . '_sitelet';
			
			// Copy each value of the original meta key to the new meta key
			foreach ($meta_values as $value) {
				$values[$new_key] = $value;
			}
		}

		// If there are values to insert, do a single insert query
		if (!empty($values)) {
			wp_update_post(array(
				'ID' => $post_id,
				'meta_input' => $values
			));
		}

		return $post_id;
	}

    public function register_activation_hook() {
		if(!is_multisite())
			die('This plugin is only for Multisite installations.');

		flush_rewrite_rules();

		$this->enable_custom_post_type_for_all_users();
	}

	public function enable_custom_post_type_for_all_users() {
		// Get all users
		$users = get_users();

		// Loop through each user
		foreach ( $users as $user ) {
			// Enable the custom post type for the user
			$this->enable_custom_post_type_for_user( $user->ID );
		}
	}

	public function custom_post_type() {
		return MULTISITE_SITELETS_CUSTOM_POST_TYPE;
	}

    function is_user_admin_on_main_site($user_id = 0) {
		if (!$user_id) {
			$user_id = get_current_user_id();
		}
	
		// Get the ID of the main site
		$main_site_id = get_network()->site_id;
	
		// Switch to the main site
		switch_to_blog($main_site_id);
	
		// Check if the user has the 'administrator' role on the main site
		$is_admin = user_can($user_id, 'administrator');
	
		// Restore the current site
		restore_current_blog();
	
		return $is_admin;
	}

    function sitelet_dashboard_widget() {
		wp_add_dashboard_widget(
			'sitelet_widget',
			'Sitelets Activity',
			array($this,'sitelet_dashboard_widget_content')
		);
	}
	
	function sitelet_dashboard_widget_content() {
		echo '<h3>New Pages</h3>';

		$this->display_new_sitelet_pages_widget_content();

		echo '<h3>Recently Published</h3>';

		$this->display_recent_sitelet_changes_widget_content();
	}

	function display_new_sitelet_pages_widget_content() {
		global $wpdb;
		global $post;

		$new_pages = $wpdb->get_results("
			SELECT p.*
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm1 ON p.ID = pm1.post_id
			WHERE p.post_type = '" . MULTISITE_SITELETS_CUSTOM_POST_TYPE . "'
			AND p.post_status = 'publish'
			AND pm1.meta_key = '_" . MULTISITE_SITELETS_PERMISSIONS_SLUG . "_published_date'
			AND pm1.meta_value = p.post_modified
		");

		if ($new_pages) {
			echo '<ul>';
	
			foreach($new_pages as $post) {
				setup_postdata($post);

				$post_id = $post->ID;
				//$author_id = get_post_field('post_author', $post_id);
				//$author_name = get_the_author_meta('display_name', $author_id);
				$modified_date = get_the_modified_date('M jS');
				$modified_time = get_the_modified_time('g:i a');
	
				echo '<li style="display: grid;grid-template-columns: clamp(160px, calc(2vw + 140px), 200px) auto;column-gap: 10px;">';
				echo '<span>' . esc_html($modified_date) . ', ' . esc_html($modified_time). '</span>';
				echo '<a href="' . esc_url(get_edit_post_link($post_id)) . '">' . esc_html(get_the_title()) . '</a>';
				
				echo '</li>';
			}
	
			echo '</ul>';
		} else {
			echo '<p>No new sitelet pages.</p>';
		}
	
		// Reset post data
		wp_reset_postdata();
	}

	function display_recent_sitelet_changes_widget_content() {
		// Query the 5 most recently modified 'sitelet_page' posts
		$recent_pages = new \WP_Query(array(
			'post_type'      => 'sitelet_page',
			'posts_per_page' => 5,
			'orderby'        => 'modified',
			'order'          => 'DESC'
		));
	
		if ($recent_pages->have_posts()) {
			echo '<ul>';
	
			while ($recent_pages->have_posts()) {
				$recent_pages->the_post();
				$post_id = get_the_ID();
				//$author_id = get_post_field('post_author', $post_id);
				//$author_name = get_the_author_meta('display_name', $author_id);
				$modified_date = get_the_modified_date('M jS');
				$modified_time = get_the_modified_time('g:i a');
	
				echo '<li style="display: grid;grid-template-columns: clamp(160px, calc(2vw + 140px), 200px) auto;column-gap: 10px;">';
				echo '<span>' . esc_html($modified_date) . ', ' . esc_html($modified_time). '</span>';
				echo '<a href="' . esc_url(get_edit_post_link($post_id)) . '">' . esc_html(get_the_title()) . '</a>';
				
				echo '</li>';
			}
	
			echo '</ul>';
		} else {
			echo '<p>No recent changes found for Sitelet Pages.</p>';
		}
	
		// Reset post data
		wp_reset_postdata();
	}

    function remove_editor_button_for_custom_post_type() {
        global $post;
        
        if ($post && $post->post_type === MULTISITE_SITELETS_CUSTOM_POST_TYPE) {
            echo '<style>
            #elementor-switch-mode .elementor-switch-mode-on {
                display: none;    
            }
            body.elementor-editor-active #elementor-switch-mode-button {
                visibility: hidden;
            }
            body.elementor-editor-active #elementor-switch-mode-button:hover {
                visibility: hidden;
            }
            </style>';
        }
    }

	function fetch_notifications() {
		// Check for valid nonce to secure the request
		check_ajax_referer('receiver_notification_nonce', 'security');
	
		// Make a server-side request to SENDER_API_URL
		$response = wp_remote_get(MULTISITE_SITELETS_NOTIFICATION_URL, [
			'timeout' => 10,
		]);
	
		if (is_wp_error($response)) {
			wp_send_json_error(array('message' => 'Failed to load notifications: ' . $response->get_error_message()));
		} else {
			$notifications = json_decode(wp_remote_retrieve_body($response), true);
			if (json_last_error() !== JSON_ERROR_NONE) {
				wp_send_json_error(array('message' => 'Failed to decode notifications.'));
			} else {
				wp_send_json_success($notifications);
			}
		}
	
		// Stop further execution
		wp_die();
	}

	function change_canonical_tag($canonical) {
		if (is_single()) {
			global $post;
	
			// Get the main site post ID stored in 'origin_id'
			$origin_post_id = get_post_meta($post->ID, '_original_post_id', true);
	
			if ($origin_post_id) {
				// Switch to the main site
				switch_to_blog(1);
	
				// Get the permalink for the main site post
				$origin_url = get_permalink($origin_post_id);
	
				// Restore the current site context
				restore_current_blog();
	
				if ($origin_url) {
					return esc_url($origin_url);
				}
			}
		}

		// Return the default canonical if no custom URL is found
		return $canonical;
	}

	function add_canonical_tag() {
		if (is_single()) {
			global $post;
	
			// Retrieve the main site post ID from 'origin_id'
			$origin_post_id = get_post_meta($post->ID, '_original_post_id', true);
	
			if ($origin_post_id) {
				// Switch to the main site
				switch_to_blog(1);
	
				// Get the permalink for the main site post
				$origin_url = get_permalink($origin_post_id);
	
				// Restore the current blog
				restore_current_blog();
	
				if ($origin_url) {
					// Output the custom canonical tag
					echo '<link rel="canonical" href="' . esc_url($origin_url) . '" />' . "\n";
				}
			}
		}
	}
}

new SiteletsWP_Admin_Menus();