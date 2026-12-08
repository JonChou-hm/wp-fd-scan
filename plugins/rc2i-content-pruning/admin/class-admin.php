<?php
// Empêcher l'accès direct
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-specific functionality of the plugin.
 *
 * @package    Outbound_Links_Manager
 * @subpackage Outbound_Links_Manager/admin
 */

class Outbound_Links_Manager_Admin {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param    string    $plugin_name    The name of this plugin.
	 * @param    string    $version        The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version = $version;
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {
		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/admin.css', array(), $this->version, 'all' );
		wp_enqueue_style( $this->plugin_name . '-inline', plugin_dir_url( __FILE__ ) . 'css/admin-inline.css', array(), $this->version, 'all' );
	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {
		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/admin.js', array( 'jquery' ), $this->version, true );
		wp_enqueue_script( $this->plugin_name . '-inline', plugin_dir_url( __FILE__ ) . 'js/admin-inline.js', array( 'jquery', $this->plugin_name ), $this->version, true );

		// Localize script for AJAX
		wp_localize_script( $this->plugin_name, 'contpr_ajax', array(
			'ajax_url'      => admin_url( 'admin-ajax.php' ),
			'nonce'         => wp_create_nonce( 'contpr_ajax_nonce' ),
			'edit_post_url' => admin_url( 'post.php?action=edit&post=' ),
		));

		// Localize script for i18n strings
		wp_localize_script( $this->plugin_name, 'contpr_i18n', array(
			// Scan
			'scan_complete'            => __( 'Scan completed!', 'rc2i-content-pruning' ),
			'error_processing_batch'   => __( 'Error processing batch', 'rc2i-content-pruning' ),
			// Purge
			'purge_confirm'            => __( 'WARNING: This will delete ALL links from the database and restart a full scan. Continue?', 'rc2i-content-pruning' ),
			'purging'                  => __( 'Purging...', 'rc2i-content-pruning' ),
			'scanning'                 => __( 'Scanning...', 'rc2i-content-pruning' ),
			'error_init_scan'          => __( 'Error initializing scan:', 'rc2i-content-pruning' ),
			'purge_and_rescan'         => __( 'Purge and rescan', 'rc2i-content-pruning' ),
			'error_purge'              => __( 'Error during purge:', 'rc2i-content-pruning' ),
			'ajax_error_purge'         => __( 'AJAX error during purge. Check the console for details.', 'rc2i-content-pruning' ),
			'ajax_error_purge_short'   => __( 'AJAX error during purge.', 'rc2i-content-pruning' ),
			'purge_scan_complete'      => __( 'Purge and scan completed!', 'rc2i-content-pruning' ),
			// Edit modal
			'error_retrieving_link'    => __( 'Error retrieving the link.', 'rc2i-content-pruning' ),
			'link_updated'             => __( 'Link updated successfully.', 'rc2i-content-pruning' ),
			'error_prefix'             => __( 'Error:', 'rc2i-content-pruning' ),
			// Delete link
			'delete_link_confirm'      => __( 'Are you sure you want to delete this link? The anchor text will be kept.', 'rc2i-content-pruning' ),
			'deleting'                 => __( 'Deleting...', 'rc2i-content-pruning' ),
			'delete_btn'               => __( 'Delete', 'rc2i-content-pruning' ),
			'error_deleting_link'      => __( 'Error deleting the link. Check the console.', 'rc2i-content-pruning' ),
			// Internal scan
			'internal_scan_complete'   => __( 'Internal links scan completed!', 'rc2i-content-pruning' ),
			'internal_links_prefix'    => __( 'Internal links -', 'rc2i-content-pruning' ),
			'empty_anchor'             => __( '(empty)', 'rc2i-content-pruning' ),
			'error_loading_links'      => __( 'Error loading links.', 'rc2i-content-pruning' ),
			// Traffic delete
			'error_deleting'           => __( 'Error during deletion.', 'rc2i-content-pruning' ),
			// Debug
			'enter_post_id'            => __( 'Please enter a post ID', 'rc2i-content-pruning' ),
			'analyzing'                => __( 'Analyzing...', 'rc2i-content-pruning' ),
			'analyze'                  => __( 'Analyze', 'rc2i-content-pruning' ),
			'ajax_error_debug'         => __( 'AJAX error during debug.', 'rc2i-content-pruning' ),
			// Debug labels
			'post_label'               => __( 'Post:', 'rc2i-content-pruning' ),
			'site_domain'              => __( 'Site domain:', 'rc2i-content-pruning' ),
			'content_length'           => __( 'Content length:', 'rc2i-content-pruning' ),
			'characters'               => __( 'characters', 'rc2i-content-pruning' ),
			'total_length_meta'        => __( 'Total length (with meta):', 'rc2i-content-pruning' ),
			'meta_fields'              => __( 'Meta fields:', 'rc2i-content-pruning' ),
			'links_found'              => __( 'Links found:', 'rc2i-content-pruning' ),
			'external_links_count'     => __( 'External links:', 'rc2i-content-pruning' ),
			'excluded_blacklisted'     => __( 'Excluded links (blacklisted domains):', 'rc2i-content-pruning' ),
			'internal_links_ignored'   => __( 'Internal links (ignored):', 'rc2i-content-pruning' ),
			'excluded_domains_config'  => __( 'Configured excluded domains:', 'rc2i-content-pruning' ),
			'external_links_detected'  => __( 'External links detected:', 'rc2i-content-pruning' ),
			'link_not_saved'           => __( 'This link will not be saved (excluded domain)', 'rc2i-content-pruning' ),
			'internal_links_not_saved' => __( 'Internal links (not saved):', 'rc2i-content-pruning' ),
			/* translators: %d: number of additional items */
			'and_n_others'             => __( '... and %d others', 'rc2i-content-pruning' ),
			'url_label'                => __( 'URL:', 'rc2i-content-pruning' ),
			'anchor_label'             => __( 'Anchor:', 'rc2i-content-pruning' ),
			'type_label'               => __( 'Type:', 'rc2i-content-pruning' ),
			'status_label'             => __( 'Status:', 'rc2i-content-pruning' ),
			'date_label'               => __( 'Date:', 'rc2i-content-pruning' ),
			// Delete comments
			'delete_comments_confirm'  => __( "WARNING: This will PERMANENTLY delete ALL comments on your site.\n\nAre you ABSOLUTELY SURE you want to continue?\n\nType \"DELETE\" to confirm:", 'rc2i-content-pruning' ),
			'delete_keyword'           => 'DELETE',
			'delete_cancelled'         => __( 'Action cancelled. You must type exactly "DELETE" to confirm.', 'rc2i-content-pruning' ),
			'ajax_error_comments'      => __( 'AJAX error during comments deletion.', 'rc2i-content-pruning' ),
			// Check links
			'check_links_confirm'      => __( 'This will check the HTTP status of all outbound links. This may take several minutes. Continue?', 'rc2i-content-pruning' ),
			'checking'                 => __( 'Checking...', 'rc2i-content-pruning' ),
			'error_init_check'         => __( 'Error initializing check:', 'rc2i-content-pruning' ),
			'check_http_status'        => __( 'Check HTTP status', 'rc2i-content-pruning' ),
			'ajax_error_check'         => __( 'AJAX error during check.', 'rc2i-content-pruning' ),
			'check_complete'           => __( 'Check completed!', 'rc2i-content-pruning' ),
			'error_checking_batch'     => __( 'Error checking batch', 'rc2i-content-pruning' ),
			// Delete broken links
			'delete_broken_confirm'    => __( "WARNING: This will permanently delete all links with errors:\n- 301 (permanent redirect)\n- 400, 401, 403, 404, 410 (client errors)\n- 500, 502, 503, 504 (server errors)\n\nAre you sure you want to continue?\n\nType \"DELETE\" to confirm:", 'rc2i-content-pruning' ),
			// Traffic sync
			'sync_confirm'             => __( 'This will sync traffic data from Google Search Console. Continue?', 'rc2i-content-pruning' ),
			'syncing'                  => __( 'Syncing...', 'rc2i-content-pruning' ),
			'sync_traffic_data'        => __( 'Sync traffic data', 'rc2i-content-pruning' ),
			'ajax_error_sync'          => __( 'AJAX error during sync.', 'rc2i-content-pruning' ),
			'unknown_error'            => __( 'Unknown error', 'rc2i-content-pruning' ),
			// Google
			'google_disconnect_confirm' => __( 'Are you sure you want to disconnect your Google account?', 'rc2i-content-pruning' ),
			'disconnecting'            => __( 'Disconnecting...', 'rc2i-content-pruning' ),
			'google_disconnected'      => __( 'Successfully disconnected from Google', 'rc2i-content-pruning' ),
			'disconnect'               => __( 'Disconnect', 'rc2i-content-pruning' ),
			'ajax_error_disconnect'    => __( 'AJAX error during disconnection.', 'rc2i-content-pruning' ),
			// Google API test
			'testing'                  => __( 'Testing...', 'rc2i-content-pruning' ),
			'test_api_connection'      => __( 'Test API connection', 'rc2i-content-pruning' ),
			'ajax_error_test'          => __( 'AJAX error during test.', 'rc2i-content-pruning' ),
			'wp_site_url'              => __( 'WordPress site URL:', 'rc2i-content-pruning' ),
			'search_console_url'       => __( 'Configured Search Console URL:', 'rc2i-content-pruning' ),
			'total_urls_gsc'           => __( 'Total URLs found in GSC:', 'rc2i-content-pruning' ),
			'urls_with_traffic'        => __( 'URLs with traffic', 'rc2i-content-pruning' ),
			'tested_page'              => __( 'Tested page:', 'rc2i-content-pruning' ),
			'relative_url'             => __( 'Relative URL:', 'rc2i-content-pruning' ),
			'full_url'                 => __( 'Full URL:', 'rc2i-content-pruning' ),
			'period_label'             => __( 'Period:', 'rc2i-content-pruning' ),
			'to'                       => __( 'to', 'rc2i-content-pruning' ),
			'results_for_url'          => __( 'Results for this URL:', 'rc2i-content-pruning' ),
			'error_label'              => __( 'Error:', 'rc2i-content-pruning' ),
			'impressions'              => __( 'Impressions:', 'rc2i-content-pruning' ),
			'clicks'                   => __( 'Clicks:', 'rc2i-content-pruning' ),
			'no_data_returned'         => __( 'No data returned', 'rc2i-content-pruning' ),
			'no_data_cause_url'        => __( 'WordPress site URL does not match the one configured in Search Console', 'rc2i-content-pruning' ),
			'no_data_cause_index'      => __( 'The tested page is not indexed or has not received traffic in the last 28 days', 'rc2i-content-pruning' ),
			'no_data_cause_delay'      => __( 'Search Console data delay (2-3 days)', 'rc2i-content-pruning' ),
			'no_data_cause_check'      => __( 'Check that the URL matches exactly what is in Search Console', 'rc2i-content-pruning' ),
			'possible_causes'          => __( 'Possible causes:', 'rc2i-content-pruning' ),
			'api_success'              => __( 'API connection successful!', 'rc2i-content-pruning' ),
			'data_retrieved'           => __( 'Data was retrieved.', 'rc2i-content-pruning' ),
			// Incoming links
			'incoming_links_to'        => __( 'Incoming links to:', 'rc2i-content-pruning' ),
			'no_anchor'                => __( 'no anchor', 'rc2i-content-pruning' ),
			'error_loading'            => __( 'Error loading.', 'rc2i-content-pruning' ),
			// Keywords
			'keywords_title'           => __( 'Search Console keywords:', 'rc2i-content-pruning' ),
			'loading_keywords'         => __( 'Loading keywords...', 'rc2i-content-pruning' ),
			'no_keywords_found'        => __( 'No keywords found for this page in Search Console (last 28 days).', 'rc2i-content-pruning' ),
			'keyword_header'           => __( 'Keyword', 'rc2i-content-pruning' ),
			'clicks_header'            => __( 'Clicks', 'rc2i-content-pruning' ),
			'impressions_header'       => __( 'Impressions', 'rc2i-content-pruning' ),
			'ctr_header'               => __( 'CTR', 'rc2i-content-pruning' ),
			'position_header'          => __( 'Position', 'rc2i-content-pruning' ),
			'last_28_days'             => __( 'Last 28 days data', 'rc2i-content-pruning' ),
			'error_loading_keywords'   => __( 'Error loading keywords.', 'rc2i-content-pruning' ),
			// Copy
			'copied'                   => __( 'Copied!', 'rc2i-content-pruning' ),
		));
	}

	/**
	 * Register the administration menu for this plugin into the WordPress Dashboard menu.
	 *
	 * @since    1.0.0
	 */
	public function add_plugin_admin_menu() {
		add_menu_page(
			esc_html__( 'Rc2i Content Pruning', 'rc2i-content-pruning' ),
			esc_html__( 'Content Pruning', 'rc2i-content-pruning' ),
			'manage_options',
			$this->plugin_name,
			array( $this, 'display_plugin_admin_page' ),
			'dashicons-editor-unlink',
			30
		);
	}

	/**
	 * Render the generic administration page for this plugin.
	 *
	 * @since    1.0.0
	 */
	public function display_plugin_admin_page() {
		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'outbound';

		// Get statistics
		$stats = $this->get_scan_statistics();

		if ( $active_tab == 'outbound' ) {
			require_once plugin_dir_path( __FILE__ ) . 'class-list-table.php';
			$contpr_list_table = new Outbound_Links_Manager_List_Table();
			$contpr_list_table->prepare_items();
		} elseif ( $active_tab == 'internal' ) {
			require_once plugin_dir_path( __FILE__ ) . 'class-internal-list-table.php';
			$contpr_internal_list_table = new Outbound_Links_Manager_Internal_List_Table();
			$contpr_internal_list_table->prepare_items();
		} elseif ( $active_tab == 'incoming' ) {
			require_once plugin_dir_path( __FILE__ ) . 'class-incoming-list-table.php';
			$contpr_incoming_list_table = new Outbound_Links_Manager_Incoming_List_Table();
			$contpr_incoming_list_table->prepare_items();
		} elseif ( $active_tab == 'traffic' ) {
			require_once plugin_dir_path( __FILE__ ) . 'class-traffic-list-table.php';
			$contpr_traffic_list_table = new Outbound_Links_Manager_Traffic_List_Table();
			$contpr_traffic_list_table->prepare_items();
		} elseif ( $active_tab == 'pruning' ) {
			require_once plugin_dir_path( __FILE__ ) . 'class-pruning-list-table.php';
			$contpr_pruning_list_table = new Outbound_Links_Manager_Pruning_List_Table();
			$contpr_pruning_list_table->prepare_items();
		}

		include_once 'partials/admin-display.php';
	}

	/**
	 * Process admin actions before output (hooked to admin_init).
	 *
	 * Handles settings save, bulk delete, and OAuth callback
	 * so that wp_redirect() works (before headers are sent).
	 *
	 * @since    1.0.6
	 */
	public function maybe_process_admin_actions() {
		if ( ! isset( $_GET['page'] ) || sanitize_text_field( wp_unslash( $_GET['page'] ) ) !== $this->plugin_name ) {
			return;
		}

		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'outbound';

		// Save settings.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified inside save_settings().
		if ( $active_tab === 'settings' && isset( $_POST['contpr_save_settings'] ) ) {
			$this->save_settings();
		}

		// Bulk delete.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified inside handle_bulk_delete().
		if ( isset( $_POST['action'] ) && sanitize_text_field( wp_unslash( $_POST['action'] ) ) === 'bulk-delete' ) {
			$this->handle_bulk_delete();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified inside handle_bulk_delete().
		if ( isset( $_POST['action2'] ) && sanitize_text_field( wp_unslash( $_POST['action2'] ) ) === 'bulk-delete' ) {
			$this->handle_bulk_delete();
		}

		// Google OAuth callback.
		if ( $active_tab === 'settings' && isset( $_GET['google_auth'] ) && sanitize_text_field( wp_unslash( $_GET['google_auth'] ) ) === 'callback' ) {
			$this->handle_google_oauth_callback();
		}
	}

	/**
	 * Save plugin settings
	 *
	 * @since    1.0.0
	 */
	private function save_settings() {
		// Verify nonce
		if ( ! isset( $_POST['contpr_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['contpr_settings_nonce'] ) ), 'contpr_save_settings' ) ) {
			wp_die( esc_html__( 'Security check failed', 'rc2i-content-pruning' ) );
		}

		// Check permissions
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		// Save excluded domains
		if ( isset( $_POST['contpr_excluded_domains'] ) ) {
			$excluded_domains = sanitize_textarea_field( wp_unslash( $_POST['contpr_excluded_domains'] ) );
			update_option( 'contpr_excluded_domains', $excluded_domains );
		}

		// Save excluded paths
		if ( isset( $_POST['contpr_excluded_paths'] ) ) {
			$excluded_paths = sanitize_textarea_field( wp_unslash( $_POST['contpr_excluded_paths'] ) );
			update_option( 'contpr_excluded_paths', $excluded_paths );
		}

		// Save Google API settings.
		if ( isset( $_POST['contpr_google_search_console_url'] ) ) {
			$search_console_url = esc_url_raw( wp_unslash( $_POST['contpr_google_search_console_url'] ) );
			update_option( 'contpr_google_search_console_url', $search_console_url );
		}

		if ( isset( $_POST['contpr_traffic_date_range'] ) ) {
			$allowed_ranges = array( '7', '14', '28', '90', '180', '365' );
			$date_range = sanitize_text_field( wp_unslash( $_POST['contpr_traffic_date_range'] ) );
			if ( in_array( $date_range, $allowed_ranges, true ) ) {
				update_option( 'contpr_traffic_date_range', $date_range );
			}
		}

		// Redirect with success message
		wp_safe_redirect( add_query_arg(
			array(
				'page' => $this->plugin_name,
				'tab' => 'settings',
				'settings-updated' => 'true'
			),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/**
	 * Get scan statistics
	 *
	 * @since    1.0.0
	 * @return   array  Statistics data
	 */
	private function get_scan_statistics() {
		global $wpdb;

		$stats = array();

		// Outbound links statistics
		$outbound_table = $wpdb->prefix . 'contpr_outbound_links';
		$stats['total_outbound_links'] = $wpdb->get_var( "SELECT COUNT(*) FROM $outbound_table" );
		$stats['posts_with_outbound'] = $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM $outbound_table" );
		$stats['unique_outbound_urls'] = $wpdb->get_var( "SELECT COUNT(DISTINCT url) FROM $outbound_table" );

		// Internal links statistics (exclude attachments)
		$internal_table = $wpdb->prefix . 'contpr_internal_links_stats';
		$posts_table = $wpdb->prefix . 'posts';
		$stats['posts_scanned_internal'] = $wpdb->get_var( "SELECT COUNT(*) FROM $internal_table s INNER JOIN $posts_table p ON s.post_id = p.ID WHERE p.post_type != 'attachment'" );
		$stats['total_internal_links'] = $wpdb->get_var( "SELECT SUM(s.internal_links_count) FROM $internal_table s INNER JOIN $posts_table p ON s.post_id = p.ID WHERE p.post_type != 'attachment'" );
		$stats['posts_without_internal'] = $wpdb->get_var( "SELECT COUNT(*) FROM $internal_table s INNER JOIN $posts_table p ON s.post_id = p.ID WHERE s.internal_links_count = 0 AND p.post_type != 'attachment'" );

		// Total posts on site
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		$post_types_sql = "'" . implode( "','", array_map( 'esc_sql', $post_types ) ) . "'";
		$stats['total_posts_site'] = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->prefix}posts WHERE post_status = 'publish' AND post_type IN ($post_types_sql)"
		);

		// Traffic statistics (exclude media files /wp-content/uploads/)
		$traffic_table = $wpdb->prefix . 'contpr_page_traffic';
		$no_uploads = "url NOT LIKE '%/wp-content/uploads/%'";
		$stats['traffic_total_pages'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $traffic_table WHERE $no_uploads" );
		$stats['traffic_pages_with_impressions'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $traffic_table WHERE impressions > 0 AND $no_uploads" );
		$stats['traffic_pages_without_impressions'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $traffic_table WHERE impressions = 0 AND $no_uploads" );
		$stats['traffic_pages_without_clicks'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $traffic_table WHERE impressions > 0 AND clicks = 0 AND $no_uploads" );
		// Pruning stats (same exclusion)
		$stats['pruning_without_impressions'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $traffic_table WHERE impressions = 0 AND $no_uploads" );
		$stats['pruning_without_clicks'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $traffic_table WHERE impressions > 0 AND clicks = 0 AND $no_uploads" );
		$stats['traffic_total_clicks'] = (int) $wpdb->get_var( "SELECT COALESCE(SUM(clicks), 0) FROM $traffic_table WHERE $no_uploads" );
		$stats['traffic_total_impressions'] = (int) $wpdb->get_var( "SELECT COALESCE(SUM(impressions), 0) FROM $traffic_table WHERE $no_uploads" );

		// Incoming links statistics (exclude attachments)
		$details_table = $wpdb->prefix . 'contpr_internal_links_details';
		$stats['incoming_total_pages'] = (int) $stats['posts_scanned_internal'];
		$stats['incoming_pages_with'] = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT s.post_id) FROM $internal_table s
			 INNER JOIN $details_table d ON s.post_id = d.target_post_id
			 INNER JOIN $posts_table p ON s.post_id = p.ID
			 WHERE d.target_post_id IS NOT NULL AND d.target_post_id > 0 AND p.post_type != 'attachment'"
		);
		$stats['incoming_pages_without'] = $stats['incoming_total_pages'] - $stats['incoming_pages_with'];
		$stats['incoming_total_links'] = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM $details_table d
			 INNER JOIN $posts_table p ON d.target_post_id = p.ID
			 WHERE d.target_post_id IS NOT NULL AND d.target_post_id > 0 AND p.post_type != 'attachment'"
		);

		return $stats;
	}

	/**
	 * Handle bulk delete action
	 *
	 * @since    1.0.0
	 */
	private function handle_bulk_delete() {
		// Vérifier les permissions
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		// Vérifier le nonce
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'bulk-links' ) ) {
			wp_die( esc_html__( 'Security check failed', 'rc2i-content-pruning' ) );
		}

		// Récupérer les IDs sélectionnés
		$link_ids = isset( $_POST['bulk-delete'] ) ? array_map( 'intval', $_POST['bulk-delete'] ) : array();

		if ( empty( $link_ids ) ) {
			return;
		}

		// Supprimer chaque lien
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-link-manager.php';
		$manager = new Outbound_Links_Manager_Link_Manager();
		
		$success_count = 0;
		$error_count = 0;

		foreach ( $link_ids as $link_id ) {
			$result = $manager->delete_link( $link_id );
			if ( is_wp_error( $result ) ) {
				$error_count++;
			} else {
				$success_count++;
			}
		}

		// Afficher un message de résultat
		$message = sprintf(
			/* translators: %d: number of successfully deleted links */
			__( '%d link(s) deleted successfully.', 'rc2i-content-pruning' ),
			$success_count
		);

		if ( $error_count > 0 ) {
			$message .= sprintf(
				/* translators: %d: number of errors encountered */
				' ' . __( '%d error(s) encountered.', 'rc2i-content-pruning' ),
				$error_count
			);
		}

		// Rediriger avec un message
		wp_safe_redirect( add_query_arg(
			array(
				'page' => $this->plugin_name,
				'bulk_delete_success' => $success_count,
				'bulk_delete_error' => $error_count
			),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/**
	 * AJAX: Start Scan - Calculate total batches
	 */
	public function ajax_start_scan() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );
		
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$scanner = new Outbound_Links_Manager_Scanner();
		$total_posts = $scanner->get_total_posts_count();
		$batch_size = Outbound_Links_Manager_Scanner::BATCH_SIZE;
		$total_batches = ceil( $total_posts / $batch_size );

		wp_send_json_success( array( 
			'total_posts' => $total_posts,
			'total_batches' => $total_batches 
		) );
	}

	/**
	 * AJAX: Process Batch
	 */
	public function ajax_process_scan_batch() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$batch = isset( $_POST['batch'] ) ? intval( $_POST['batch'] ) : 1;
		$scanner = new Outbound_Links_Manager_Scanner();
		$links_found = $scanner->scan_batch( $batch );
		wp_send_json_success( array( 'links_found' => $links_found ) );
	}

	/**
	 * AJAX: Get Link Details
	 */
	public function ajax_get_link() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );
		
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}
		
		$id = isset( $_GET['id'] ) ? intval( $_GET['id'] ) : 0;
		$manager = new Outbound_Links_Manager_Link_Manager();
		$link = $manager->get_link( $id );
		
		if ( $link ) {
			wp_send_json_success( $link );
		} else {
			wp_send_json_error( __( 'Link not found', 'rc2i-content-pruning' ) );
		}
	}

	/**
	 * AJAX: Update Link
	 */
	public function ajax_update_link() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );
		
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
		$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$anchor = isset( $_POST['anchor'] ) ? sanitize_text_field( wp_unslash( $_POST['anchor'] ) ) : '';
		$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		$rel = isset( $_POST['rel'] ) ? sanitize_text_field( wp_unslash( $_POST['rel'] ) ) : ''; // array? 
		// Simple implementation: single string for rel or specific handling needed? 
		// Spec says checkboxes: sponsored, ugc. Admin UI will send array or comma separated.
		// Let's assume frontend sends a string 'nofollow sponsored' or array.
		// For simplicity, let's treat it as a string that we pass to 'rel' attribute.
		
		$nofollow = isset( $_POST['nofollow'] ) && $_POST['nofollow'] === 'true' ? true : false;
		
		// Construct attributes
		$rels = array();
		if ( $nofollow ) $rels[] = 'nofollow';
		if ( ! empty( $rel ) ) $rels[] = $rel; // add other rels if passed
		
		$new_data = array(
			'url' => $url,
			'anchor' => $anchor,
			'attributes' => array(
				'target' => $target,
				'rel'    => implode( ' ', $rels )
			)
		);

		$manager = new Outbound_Links_Manager_Link_Manager();
		$result = $manager->update_link( $id, $new_data );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		} else {
			wp_send_json_success( __( 'Link updated.', 'rc2i-content-pruning' ) );
		}
	}

	/**
	 * AJAX: Delete Link (remove <a> tag but keep anchor text)
	 */
	public function ajax_delete_link() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );
		
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;

		$manager = new Outbound_Links_Manager_Link_Manager();
		$result = $manager->delete_link( $id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		} else {
			wp_send_json_success( __( 'Link deleted successfully. The text has been kept.', 'rc2i-content-pruning' ) );
		}
	}

	/**
	 * AJAX: Start Internal Links Scan - Calculate total batches
	 */
	public function ajax_start_internal_scan() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );
		
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$scanner = new Outbound_Links_Manager_Internal_Scanner();
		$total_posts = $scanner->get_total_posts_count();
		$batch_size = Outbound_Links_Manager_Internal_Scanner::BATCH_SIZE;
		$total_batches = ceil( $total_posts / $batch_size );

		wp_send_json_success( array( 
			'total_posts' => $total_posts,
			'total_batches' => $total_batches 
		) );
	}

	/**
	 * AJAX: Process Internal Links Batch
	 */
	public function ajax_process_internal_scan_batch() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$batch = isset( $_POST['batch'] ) ? intval( $_POST['batch'] ) : 1;
		$scanner = new Outbound_Links_Manager_Internal_Scanner();
		$posts_processed = $scanner->scan_batch( $batch );
		wp_send_json_success( array( 'posts_processed' => $posts_processed ) );
	}

	/**
	 * AJAX: Get Internal Links Details for a post
	 */
	public function ajax_get_internal_links() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$post_id = isset( $_GET['post_id'] ) ? intval( $_GET['post_id'] ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( __( 'Invalid post ID', 'rc2i-content-pruning' ) );
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'contpr_internal_links_details';

		$links = $wpdb->get_results( $wpdb->prepare(
			"SELECT target_url, anchor_text FROM $table_name WHERE post_id = %d ORDER BY id ASC",
			$post_id
		), ARRAY_A );

		wp_send_json_success( array( 'links' => $links ) );
	}

	/**
	 * AJAX: Get Incoming Links Details for a post (pages that link TO this post)
	 */
	public function ajax_get_incoming_links() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$post_id = isset( $_GET['post_id'] ) ? intval( $_GET['post_id'] ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( __( 'Invalid post ID', 'rc2i-content-pruning' ) );
		}

		global $wpdb;
		$details_table = $wpdb->prefix . 'contpr_internal_links_details';
		$posts_table = $wpdb->prefix . 'posts';

		$links = $wpdb->get_results( $wpdb->prepare(
			"SELECT d.post_id AS source_post_id, d.anchor_text, p.post_title AS source_title
			 FROM $details_table d
			 LEFT JOIN $posts_table p ON d.post_id = p.ID
			 WHERE d.target_post_id = %d
			 ORDER BY p.post_title ASC",
			$post_id
		), ARRAY_A );

		wp_send_json_success( array( 'links' => $links ) );
	}

	/**
	 * AJAX: Purge all links
	 */
	public function ajax_purge_links() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		global $wpdb;
		$scanner = new Outbound_Links_Manager_Scanner();
		$result = $scanner->purge_all_links();

		// Log any database errors
		if ( $wpdb->last_error ) {
			wp_send_json_error( __( 'SQL Error: ', 'rc2i-content-pruning' ) . $wpdb->last_error );
		}

		if ( $result !== false ) {
			// Get count of deleted rows
			$table_name = $wpdb->prefix . 'contpr_outbound_links';
			$remaining = $wpdb->get_var( "SELECT COUNT(*) FROM $table_name" );
			wp_send_json_success( array(
				'message' => __( 'Database purged successfully.', 'rc2i-content-pruning' ),
				'remaining' => $remaining
			) );
		} else {
			wp_send_json_error( __( 'Error while purging the database.', 'rc2i-content-pruning' ) );
		}
	}

	/**
	 * AJAX: Debug single post scan
	 */
	public function ajax_debug_post_scan() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$post_id = isset( $_GET['post_id'] ) ? intval( $_GET['post_id'] ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( __( 'Invalid post ID', 'rc2i-content-pruning' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			wp_send_json_error( __( 'Post not found', 'rc2i-content-pruning' ) );
		}

		// Get scanner instance with debug method
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-scanner.php';
		$scanner = new Outbound_Links_Manager_Scanner();
		$debug_info = $scanner->debug_scan_post( $post_id );

		wp_send_json_success( $debug_info );
	}

	/**
	 * AJAX: Delete all comments
	 *
	 * @since    1.0.0
	 */
	public function ajax_delete_all_comments() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		global $wpdb;

		// Compter tous les commentaires avant suppression
		$total_comments = $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->comments" );

		if ( $total_comments == 0 ) {
			wp_send_json_success( array(
				'message' => __( 'No comments to delete.', 'rc2i-content-pruning' ),
				'deleted' => 0
			) );
		}

		// Supprimer tous les commentaires et leurs métadonnées
		$wpdb->query( "DELETE FROM $wpdb->commentmeta" );
		$wpdb->query( "DELETE FROM $wpdb->comments" );

		// Réinitialiser le compteur auto-increment
		$wpdb->query( "ALTER TABLE $wpdb->comments AUTO_INCREMENT = 1" );

		// Mettre à jour le compteur de commentaires pour tous les posts
		$wpdb->query( "UPDATE $wpdb->posts SET comment_count = 0" );

		wp_send_json_success( array(
			/* translators: %d: number of deleted comments */
			'message' => sprintf( __( '%d comment(s) deleted successfully.', 'rc2i-content-pruning' ), $total_comments ),
			'deleted' => $total_comments
		) );
	}

	/**
	 * AJAX: Start link status check
	 *
	 * @since    1.0.0
	 */
	public function ajax_start_link_check() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-link-checker.php';
		$checker = new Outbound_Links_Manager_Link_Checker();
		$total_links = $checker->get_total_links_count();
		$batch_size = Outbound_Links_Manager_Link_Checker::BATCH_SIZE;
		$total_batches = ceil( $total_links / $batch_size );

		wp_send_json_success( array(
			'total_links' => $total_links,
			'total_batches' => $total_batches
		) );
	}

	/**
	 * AJAX: Process link check batch
	 *
	 * @since    1.0.0
	 */
	public function ajax_process_link_check_batch() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$batch = isset( $_POST['batch'] ) ? intval( $_POST['batch'] ) : 1;

		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-link-checker.php';
		$checker = new Outbound_Links_Manager_Link_Checker();
		$result = $checker->check_batch( $batch );

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: Delete links by HTTP status
	 *
	 * @since    1.0.0
	 */
	public function ajax_delete_links_by_status() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$statuses = isset( $_POST['statuses'] ) ? array_map( 'intval', $_POST['statuses'] ) : array();

		if ( empty( $statuses ) ) {
			wp_send_json_error( __( 'No status specified', 'rc2i-content-pruning' ) );
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'contpr_outbound_links';

		// Créer les placeholders pour la requête préparée
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%d' ) );

		// Compter les liens à supprimer
		$count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM $table_name WHERE http_status IN ($placeholders)",
			$statuses
		) );

		if ( $count == 0 ) {
			wp_send_json_success( array(
				'message' => __( 'No links to delete with these statuses.', 'rc2i-content-pruning' ),
				'deleted' => 0
			) );
		}

		// Supprimer les liens
		$deleted = $wpdb->query( $wpdb->prepare(
			"DELETE FROM $table_name WHERE http_status IN ($placeholders)",
			$statuses
		) );

		wp_send_json_success( array(
			/* translators: %d: number of deleted links */
			'message' => sprintf( __( '%d link(s) deleted successfully.', 'rc2i-content-pruning' ), $deleted ),
			'deleted' => $deleted
		) );
	}

	/**
	 * AJAX: Synchronize traffic data
	 *
	 * @since    1.0.0
	 */
	public function ajax_sync_traffic_data() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-traffic-sync.php';
		$sync = new Outbound_Links_Manager_Traffic_Sync();
		$days = intval( get_option( 'contpr_traffic_date_range', '28' ) );
		$result = $sync->sync_traffic_data( $days );

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result['message'] );
		}
	}

	/**
	 * AJAX: Delete a traffic page entry
	 *
	 * @since    1.0.2
	 */
	public function ajax_delete_traffic_page() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$id = isset( $_POST['id'] ) ? intval( $_POST['id'] ) : 0;
		$redirect_url = isset( $_POST['redirect_url'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_url'] ) ) : home_url( '/' );

		if ( ! $id ) {
			wp_send_json_error( __( 'Invalid ID', 'rc2i-content-pruning' ) );
		}

		if ( empty( $redirect_url ) ) {
			$redirect_url = home_url( '/' );
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'contpr_page_traffic';
		$redirections_table = $wpdb->prefix . 'contpr_redirections';

		// Récupérer les infos de la page avant suppression
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT post_id, url FROM $table_name WHERE id = %d",
			$id
		) );

		if ( ! $row ) {
			wp_send_json_error( __( 'Traffic entry not found.', 'rc2i-content-pruning' ) );
		}

		// Construire l'URL source pour la redirection
		$source_url = $row->url;
		if ( strpos( $source_url, 'http' ) !== 0 ) {
			// URL relative, on la garde telle quelle (le hook front comparera les paths)
			$source_url = '/' . ltrim( $source_url, '/' );
		} else {
			// URL absolue, extraire le path
			$parsed = wp_parse_url( $source_url );
			$source_url = isset( $parsed['path'] ) ? $parsed['path'] : '/';
		}

		// Enregistrer la redirection 301
		$wpdb->replace(
			$redirections_table,
			array(
				'source_url' => $source_url,
				'target_url' => $redirect_url,
				'http_code'  => 301,
				'hits'       => 0,
			),
			array( '%s', '%s', '%d', '%d' )
		);

		// Supprimer la page WordPress (mise à la corbeille)
		$post_trashed = false;
		if ( $row->post_id ) {
			$post = get_post( $row->post_id );
			if ( $post ) {
				$post_trashed = wp_trash_post( $row->post_id );
			}
		}

		// Supprimer l'entrée de la table de trafic
		$wpdb->delete( $table_name, array( 'id' => $id ), array( '%d' ) );

		$message = $post_trashed
			/* translators: %s: redirect URL */
			? sprintf( __( 'Page moved to trash with 301 redirect to %s', 'rc2i-content-pruning' ), $redirect_url )
			/* translators: %s: redirect URL */
			: sprintf( __( 'Entry deleted with 301 redirect to %s', 'rc2i-content-pruning' ), $redirect_url );

		wp_send_json_success( $message );
	}

	/**
	 * AJAX: Get Search Console keywords for a specific page
	 */
	public function ajax_get_page_keywords() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$post_id = isset( $_GET['post_id'] ) ? intval( $_GET['post_id'] ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( __( 'Invalid post ID', 'rc2i-content-pruning' ) );
		}

		$post_url = get_permalink( $post_id );
		if ( ! $post_url ) {
			wp_send_json_error( __( 'URL not found for this post', 'rc2i-content-pruning' ) );
		}

		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-google-api.php';
		$google_api = new Outbound_Links_Manager_Google_API();

		if ( ! $google_api->is_authenticated() ) {
			if ( $google_api->is_configured() ) {
				$refresh = $google_api->refresh_access_token();
				if ( is_wp_error( $refresh ) ) {
					wp_send_json_error( __( 'Google API token expired. Please reconnect in Settings.', 'rc2i-content-pruning' ) );
				}
			} else {
				wp_send_json_error( __( 'Google API not connected. Configure your credentials in Settings.', 'rc2i-content-pruning' ) );
			}
		}

		$days = intval( get_option( 'contpr_traffic_date_range', '28' ) );
		$keywords = $google_api->get_keywords_for_url( $post_url, $days );

		if ( is_wp_error( $keywords ) ) {
			wp_send_json_error( $keywords->get_error_message() );
		}

		wp_send_json_success( array( 'keywords' => $keywords, 'url' => $post_url ) );
	}

	/**
	 * Handle Google OAuth callback
	 *
	 * @since    1.0.0
	 */
	private function handle_google_oauth_callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		// Verify OAuth state parameter for CSRF protection.
		if ( ! isset( $_GET['state'] ) ) {
			wp_die( esc_html__( 'Missing security token.', 'rc2i-content-pruning' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce value is only verified, not stored.
		$raw_state = sanitize_text_field( wp_unslash( $_GET['state'] ) );

		// State can be a plain nonce (advanced mode) or base64-encoded JSON (simple mode).
		$state_data = json_decode( base64_decode( $raw_state, true ), true );
		if ( is_array( $state_data ) && isset( $state_data['nonce'] ) ) {
			$nonce = $state_data['nonce'];
		} else {
			$nonce = $raw_state;
		}

		if ( ! wp_verify_nonce( $nonce, 'contpr_google_oauth' ) ) {
			wp_die( esc_html__( 'Invalid or expired security token. Please try connecting again.', 'rc2i-content-pruning' ) );
		}

		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-google-api.php';
		$google_api = new Outbound_Links_Manager_Google_API();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce already verified above via state parameter.
		if ( 'simple' === $google_api->get_auth_mode() && isset( $_GET['exchange_token'] ) ) {
			// Simple mode: relay sent an exchange_token (not the raw Google code).
			$token_or_code = sanitize_text_field( wp_unslash( $_GET['exchange_token'] ) );
		} elseif ( isset( $_GET['code'] ) ) {
			// Advanced mode: Google sent the authorization code directly.
			$token_or_code = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		} else {
			wp_safe_redirect( add_query_arg(
				array(
					'page' => $this->plugin_name,
					'tab' => 'settings',
					'google_auth' => 'error',
				),
				admin_url( 'admin.php' )
			) );
			exit;
		}

		$result = $google_api->exchange_code_for_token( $token_or_code );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg(
				array(
					'page' => $this->plugin_name,
					'tab' => 'settings',
					'google_auth' => 'error',
					'error_message' => urlencode( $result->get_error_message() ),
				),
				admin_url( 'admin.php' )
			) );
		} else {
			wp_safe_redirect( add_query_arg(
				array(
					'page' => $this->plugin_name,
					'tab' => 'settings',
					'google_auth' => 'success',
				),
				admin_url( 'admin.php' )
			) );
		}
		exit;
	}

	/**
	 * AJAX: Disconnect Google API
	 *
	 * @since    1.0.0
	 */
	public function ajax_google_disconnect() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-google-api.php';
		$google_api = new Outbound_Links_Manager_Google_API();
		$google_api->disconnect();

		wp_send_json_success( __( 'Successfully disconnected from Google', 'rc2i-content-pruning' ) );
	}

	/**
	 * AJAX: List unique meta keys (custom fields without _ prefix)
	 *
	 * @since    1.0.9
	 */
	public function ajax_list_meta_keys() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		global $wpdb;

		// Only show meta keys whose values contain at least one URL
		$results = $wpdb->get_results(
			"SELECT meta_key, COUNT(*) as post_count
			 FROM {$wpdb->postmeta}
			 WHERE meta_key NOT LIKE '\_%'
			   AND (meta_value LIKE '%http://%' OR meta_value LIKE '%https://%')
			 GROUP BY meta_key
			 ORDER BY meta_key ASC",
			ARRAY_A
		);

		$excluded_raw = get_option( 'contpr_excluded_meta_keys', '' );
		$excluded_list = array_filter( array_map( 'trim', explode( "\n", $excluded_raw ) ) );

		$meta_keys = array();
		foreach ( $results as $row ) {
			$meta_keys[] = array(
				'key'      => $row['meta_key'],
				'count'    => (int) $row['post_count'],
				'excluded' => in_array( $row['meta_key'], $excluded_list, true ),
			);
		}

		wp_send_json_success( array( 'meta_keys' => $meta_keys ) );
	}

	/**
	 * AJAX: Save excluded meta keys
	 *
	 * @since    1.0.9
	 */
	public function ajax_save_excluded_meta_keys() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$keys = isset( $_POST['excluded_meta_keys'] ) ? array_map( 'sanitize_text_field', (array) $_POST['excluded_meta_keys'] ) : array();
		$value = implode( "\n", $keys );
		update_option( 'contpr_excluded_meta_keys', $value );

		wp_send_json_success( array(
			'message' => __( 'Settings saved. Run a new scan to apply the changes.', 'rc2i-content-pruning' ),
		) );
	}

	/**
	 * AJAX: Delete meta keys from wp_postmeta
	 *
	 * @since    1.0.9
	 */
	public function ajax_delete_meta_keys() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		$keys = isset( $_POST['meta_keys'] ) ? array_map( 'sanitize_text_field', (array) $_POST['meta_keys'] ) : array();

		if ( empty( $keys ) ) {
			wp_send_json_error( __( 'No meta key selected.', 'rc2i-content-pruning' ) );
		}

		// Block deletion of internal meta keys (prefixed with _)
		$keys = array_filter( $keys, function( $k ) {
			return strpos( $k, '_' ) !== 0;
		});

		if ( empty( $keys ) ) {
			wp_send_json_error( __( 'Cannot delete internal meta fields.', 'rc2i-content-pruning' ) );
		}

		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ($placeholders)",
				...$keys
			)
		);

		// Also remove from exclusion list
		$excluded_raw = get_option( 'contpr_excluded_meta_keys', '' );
		$excluded_list = array_filter( array_map( 'trim', explode( "\n", $excluded_raw ) ) );
		$excluded_list = array_diff( $excluded_list, $keys );
		update_option( 'contpr_excluded_meta_keys', implode( "\n", $excluded_list ) );

		wp_send_json_success( array(
			/* translators: %d: number of deleted entries */
			'message' => sprintf( __( '%d entry(ies) deleted from the database.', 'rc2i-content-pruning' ), $deleted ),
			'deleted' => $deleted,
		) );
	}

	/**
	 * AJAX: Test Google API Connection
	 *
	 * @since    1.0.0
	 */
	public function ajax_test_google_api() {
		check_ajax_referer( 'contpr_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied', 'rc2i-content-pruning' ) );
		}

		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-google-api.php';
		$google_api = new Outbound_Links_Manager_Google_API();

		$wp_site_url = get_site_url();
		$configured_sc_url = get_option( 'contpr_google_search_console_url', '' );
		$sc_url = ! empty( $configured_sc_url ) ? $configured_sc_url : $wp_site_url;

		// NOUVELLE APPROCHE: Récupérer les URLs directement depuis Search Console
		$urls_data = $google_api->get_all_urls_from_search_console( 28, 10 );

		if ( is_wp_error( $urls_data ) ) {
			wp_send_json_error( __( 'API Error: ', 'rc2i-content-pruning' ) . $urls_data->get_error_message() );
			return;
		}

		if ( empty( $urls_data ) ) {
			$debug_info = array(
				'wordpress_site_url' => $wp_site_url,
				'search_console_url_configured' => ! empty( $configured_sc_url ) ? $configured_sc_url : __( 'Not configured (uses WordPress URL)', 'rc2i-content-pruning' ),
				'error' => __( 'No URL returned by Search Console. Check the configured URL above.', 'rc2i-content-pruning' ),
				'impressions' => 0,
				'clicks' => 0,
				'period' => __( 'Last 28 days', 'rc2i-content-pruning' ),
				'start_date' => gmdate( 'Y-m-d', strtotime( '-28 days' ) ),
				'end_date' => gmdate( 'Y-m-d' ),
			);
			wp_send_json_success( $debug_info );
			return;
		}

		// Prendre la première URL avec du trafic
		$test_url_data = $urls_data[0];
		$url = $test_url_data['url'];
		$full_url = $test_url_data['full_url'];

		// Essayer de trouver le titre de la page WordPress correspondante
		$post_id = url_to_postid( $full_url );
		$page_title = $post_id ? get_the_title( $post_id ) : __( 'Page not associated with WordPress (but present in GSC)', 'rc2i-content-pruning' );

		$debug_info = array(
			'wordpress_site_url' => $wp_site_url,
			'search_console_url_configured' => ! empty( $configured_sc_url ) ? $configured_sc_url : __( 'Not configured (uses WordPress URL)', 'rc2i-content-pruning' ),
			'tested_page' => $page_title,
			'relative_url' => $url,
			'full_url' => $full_url,
			'impressions' => $test_url_data['impressions'],
			'clicks' => $test_url_data['clicks'],
			'period' => __( 'Last 28 days', 'rc2i-content-pruning' ),
			'start_date' => gmdate( 'Y-m-d', strtotime( '-28 days' ) ),
			'end_date' => gmdate( 'Y-m-d' ),
			'total_urls_gsc' => count( $urls_data )
		);

		wp_send_json_success( $debug_info );
	}
}
