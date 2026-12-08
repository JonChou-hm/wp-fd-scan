<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MeadowPages_Admin {

	protected static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	protected function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_meadowpages_save_page', array( $this, 'ajax_save_page' ) );
		add_action( 'admin_post_meadowpages_delete_page', array( $this, 'handle_delete_page' ) );
		add_action( 'admin_post_meadowpages_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_meadowpages_export_subscribers', array( $this, 'handle_export_subscribers' ) );
		add_action( 'admin_post_meadowpages_delete_subscriber', array( $this, 'handle_delete_subscriber' ) );
	}

	public function register_menu() {
		add_menu_page(
			__( 'Meadow Pages', 'meadow-pages' ),
			__( 'Meadow Pages', 'meadow-pages' ),
			'edit_others_posts',
			'meadowpages',
			array( $this, 'render_pages_list' ),
			'dashicons-layout',
			27
		);
		add_submenu_page( 'meadowpages', __( 'All Pages', 'meadow-pages' ), __( 'All Pages', 'meadow-pages' ), 'edit_others_posts', 'meadowpages', array( $this, 'render_pages_list' ) );
		add_submenu_page( 'meadowpages', __( 'Add New', 'meadow-pages' ), __( 'Add New', 'meadow-pages' ), 'edit_others_posts', 'meadowpages-builder', array( $this, 'render_builder' ) );
		add_submenu_page( 'meadowpages', __( 'Subscribers', 'meadow-pages' ), __( 'Subscribers', 'meadow-pages' ), 'edit_others_posts', 'meadowpages-subscribers', array( $this, 'render_subscribers' ) );
		add_submenu_page( 'meadowpages', __( 'Settings', 'meadow-pages' ), __( 'Settings', 'meadow-pages' ), 'manage_options', 'meadowpages-settings', array( $this, 'render_settings' ) );
	}

	public function enqueue_assets( $hook ) {
		if ( strpos( $hook, 'meadowpages' ) === false ) {
			return;
		}

		$admin_css_path = MEADOWPAGES_PLUGIN_DIR . 'assets/css/admin.css';
		wp_enqueue_style( 'meadowpages-admin', MEADOWPAGES_PLUGIN_URL . 'assets/css/admin.css', array(), (string) filemtime( $admin_css_path ) );

		if ( false !== strpos( $hook, 'meadowpages-builder' ) ) {
			$builder_js_path = MEADOWPAGES_PLUGIN_DIR . 'assets/js/builder.js';
			wp_enqueue_script( 'meadowpages-builder', MEADOWPAGES_PLUGIN_URL . 'assets/js/builder.js', array(), (string) filemtime( $builder_js_path ), true );

			$page_id  = isset( $_GET['page_id'] ) ? (int) $_GET['page_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$sections = $page_id ? MeadowPages_Post_Type::get_sections( $page_id ) : array();

			wp_localize_script(
				'meadowpages-builder',
				'MeadowPagesBuilder',
				array(
					'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
					'nonce'        => wp_create_nonce( 'meadowpages_save_page' ),
					'pageId'       => $page_id,
					'pageTitle'    => $page_id ? get_the_title( $page_id ) : __( 'Untitled Page', 'meadow-pages' ),
					'accent'       => $page_id ? MeadowPages_Post_Type::get_accent_color( $page_id ) : '#3F6B4A',
					'previewUrl'   => $page_id ? get_permalink( $page_id ) : '',
					'sections'     => $sections,
					'sectionTypes' => MeadowPages_Sections::get_types(),
					'listUrl'      => admin_url( 'admin.php?page=meadowpages' ),
				)
			);
		}
	}

	public function render_pages_list() {
		$pages = get_posts(
			array(
				'post_type'      => MeadowPages_Post_Type::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		include MEADOWPAGES_PLUGIN_DIR . 'includes/views/pages-list.php';
	}

	public function render_builder() {
		include MEADOWPAGES_PLUGIN_DIR . 'includes/views/builder.php';
	}

	public function render_subscribers() {
		$filter_page_id = isset( $_GET['page_id'] ) ? (int) $_GET['page_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$subscribers    = MeadowPages_DB::get_subscribers( $filter_page_id );
		$pages          = get_posts(
			array(
				'post_type'      => MeadowPages_Post_Type::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
			)
		);
		include MEADOWPAGES_PLUGIN_DIR . 'includes/views/subscribers.php';
	}

	public function render_settings() {
		$pages = get_posts(
			array(
				'post_type'      => MeadowPages_Post_Type::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
			)
		);
		include MEADOWPAGES_PLUGIN_DIR . 'includes/views/settings.php';
	}

	public function ajax_save_page() {
		check_ajax_referer( 'meadowpages_save_page', 'nonce' );

		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'meadow-pages' ) ), 403 );
		}

		$page_id = isset( $_POST['page_id'] ) ? (int) $_POST['page_id'] : 0;
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : __( 'Untitled Page', 'meadow-pages' );
		$accent  = isset( $_POST['accent'] ) ? sanitize_hex_color( wp_unslash( $_POST['accent'] ) ) : '#3F6B4A';
		$raw     = isset( $_POST['sections'] ) ? wp_unslash( $_POST['sections'] ) : '[]';
		$sections = json_decode( $raw, true );

		if ( ! is_array( $sections ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not read the page sections.', 'meadow-pages' ) ), 400 );
		}

		$sections = $this->sanitize_sections( $sections );

		$postarr = array(
			'post_type'   => MeadowPages_Post_Type::POST_TYPE,
			'post_title'  => $title,
			'post_status' => 'publish',
		);

		if ( $page_id ) {
			$postarr['ID'] = $page_id;
			wp_update_post( $postarr );
		} else {
			$page_id = wp_insert_post( $postarr );
		}

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			wp_send_json_error( array( 'message' => __( 'Could not save the page.', 'meadow-pages' ) ), 500 );
		}

		MeadowPages_Post_Type::save_sections( $page_id, $sections );
		MeadowPages_Post_Type::save_accent_color( $page_id, $accent );

		wp_send_json_success(
			array(
				'pageId'     => $page_id,
				'editUrl'    => admin_url( 'admin.php?page=meadowpages-builder&page_id=' . $page_id ),
				'previewUrl' => get_permalink( $page_id ),
			)
		);
	}

	/**
	 * Strips each section down to only the keys its type actually declares,
	 * and runs plain text through sanitize_text_field / textarea fields
	 * through sanitize_textarea_field. Only the `html` section type's
	 * `content` is allowed post-level markup (wp_kses_post on output, in
	 * MeadowPages_Render), everything else is treated as plain text.
	 */
	protected function sanitize_sections( $sections ) {
		$types = MeadowPages_Sections::get_types();
		$clean = array();

		foreach ( $sections as $section ) {
			$type = isset( $section['type'] ) ? sanitize_key( $section['type'] ) : '';
			if ( ! isset( $types[ $type ] ) ) {
				continue;
			}

			$settings = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
			$clean_settings = array();

			foreach ( $types[ $type ]['fields'] as $key => $field ) {
				if ( ! array_key_exists( $key, $settings ) ) {
					continue;
				}
				$clean_settings[ $key ] = $this->sanitize_field_value( $field['type'], $settings[ $key ] );
			}

			$clean[] = array(
				'id'       => isset( $section['id'] ) ? sanitize_key( $section['id'] ) : wp_generate_uuid4(),
				'type'     => $type,
				'settings' => $clean_settings,
			);
		}

		return $clean;
	}

	protected function sanitize_field_value( $field_type, $value ) {
		switch ( $field_type ) {
			case 'toggle':
				return (bool) $value;
			case 'textarea':
				return sanitize_textarea_field( $value );
			case 'code':
				return wp_kses_post( $value );
			case 'datetime':
				return preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value ) ? sanitize_text_field( $value ) : '';
			case 'stat_list':
			case 'feature_list':
			case 'faq_list':
				if ( ! is_array( $value ) ) {
					return array();
				}
				return array_map(
					function ( $row ) {
						return is_array( $row ) ? array_map( 'sanitize_text_field', $row ) : array();
					},
					$value
				);
			default:
				return sanitize_text_field( $value );
		}
	}

	public function handle_delete_page() {
		$page_id = isset( $_GET['page_id'] ) ? (int) $_GET['page_id'] : 0;
		check_admin_referer( 'meadowpages_delete_page_' . $page_id );

		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'meadow-pages' ) );
		}

		if ( $page_id ) {
			wp_trash_post( $page_id );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=meadowpages&deleted=1' ) );
		exit;
	}

	public function handle_export_subscribers() {
		check_admin_referer( 'meadowpages_export_subscribers' );

		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'meadow-pages' ) );
		}

		$page_id     = isset( $_GET['page_id'] ) ? (int) $_GET['page_id'] : 0;
		$subscribers = MeadowPages_DB::get_subscribers( $page_id );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="meadow-pages-subscribers.csv"' );

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Email', 'Page', 'Date' ) );
		foreach ( $subscribers as $row ) {
			fputcsv(
				$out,
				array(
					$row->email,
					get_the_title( $row->page_id ),
					$row->created_at,
				)
			);
		}
		fclose( $out );
		exit;
	}

	public function handle_delete_subscriber() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		check_admin_referer( 'meadowpages_delete_subscriber_' . $id );

		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'meadow-pages' ) );
		}

		if ( $id ) {
			MeadowPages_DB::delete_subscriber( $id );
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=meadowpages-subscribers' ) );
		exit;
	}

	public function handle_save_settings() {
		check_admin_referer( 'meadowpages_save_settings' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'meadow-pages' ) );
		}

		update_option( 'meadowpages_maintenance_enabled', ! empty( $_POST['maintenance_enabled'] ) ? 1 : 0 );
		update_option( 'meadowpages_maintenance_page_id', isset( $_POST['maintenance_page_id'] ) ? (int) $_POST['maintenance_page_id'] : 0 );

		wp_safe_redirect( admin_url( 'admin.php?page=meadowpages-settings&saved=1' ) );
		exit;
	}
}
