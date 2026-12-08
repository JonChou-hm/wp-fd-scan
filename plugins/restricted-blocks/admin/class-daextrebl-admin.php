<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @package restricted-blocks
 */

/**
 * This class should be used to work with the administrative side of WordPress.
 */
class Daextrebl_Admin {

	/**
	 * The instance of this class.
	 *
	 * @var null
	 */
	protected static $instance = null;

	/**
	 * The instance of the shared class.
	 *
	 * @var Dahm_Shared|null
	 */
	private $shared = null;

	/**
	 * The screen id of the "Restrictions" menu.
	 *
	 * @var null
	 */
	private $screen_id_restrictions = null;

	/**
	 * The screen id of the "Tools" menu.
	 *
	 * @var null
	 */
	private $screen_id_tools = null;

	/**
	 * The screen id of the "Maintenance" menu.
	 *
	 * @var null
	 */
	private $screen_id_maintenance = null;

	/**
	 * The screen id of the "Options" menu.
	 *
	 * @var null
	 */
	private $screen_id_options = null;

	/**
	 * Instance of the class used to generate the back-end menus.
	 *
	 * @var null
	 */
	private $menu_elements = null;

	/**
	 * Constructor.
	 */
	private function __construct() {

		// Assign an instance of the plugin info.
		$this->shared = Daextrebl_Shared::get_instance();

		// Load admin stylesheets and JavaScript.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

		// Add the admin menu.
		add_action( 'admin_menu', array( $this, 'me_add_admin_menu' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce non-necessary for menu selection.
		$page_query_param = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : null;

		// Require and instantiate the class used to register the menu options.
		if ( null !== $page_query_param ) {

			$config = array(
				'admin_toolbar' => array(
					'items'      => array(
						array(
							'link_text' => __( 'Restrictions', 'restricted-blocks'),
							'link_url'  => admin_url( 'admin.php?page=daextrebl-restrictions' ),
							'icon'      => 'shield-zap',
							'menu_slug' => 'daextrebl-restriction',
						),
						array(
							'link_text' => __( 'Tools', 'restricted-blocks'),
							'link_url'  => admin_url( 'admin.php?page=daextrebl-tools' ),
							'icon'      => 'tool-02',
							'menu_slug' => 'daextrebl-tool',
						),
						array(
							'link_text' => __( 'Maintenance', 'restricted-blocks'),
							'link_url'  => admin_url( 'admin.php?page=daextrebl-maintenance' ),
							'icon'      => 'settings-02',
							'menu_slug' => 'daextrebl-maintenance',
						),
					),
					'more_items' => array(
						array(
							'link_text' => __( 'Age Verification', 'restricted-blocks'),
							'link_url'  => 'https://daext.com/restricted-blocks/',
							'pro_badge' => true,
						),
						array(
							'link_text' => __( 'Geolocation-Based Visibility', 'restricted-blocks'),
							'link_url'  => 'https://daext.com/restricted-blocks/',
							'pro_badge' => true,
						),
						array(
							'link_text' => __( 'Import & Export', 'restricted-blocks'),
							'link_url'  => 'https://daext.com/restricted-blocks/',
							'pro_badge' => true,
						),
						array(
							'link_text' => __( 'Configure Capabilities', 'restricted-blocks'),
							'link_url'  => 'https://daext.com/restricted-blocks/',
							'pro_badge' => true,
						),
						array(
							'link_text' => __( 'Options', 'restricted-blocks'),
							'link_url'  => admin_url( 'admin.php?page=daextrebl-options' ),
							'pro_badge' => false,
						),
					),
				),
			);

			// The parent class.
			require_once $this->shared->get( 'dir' ) . 'admin/inc/menu/class-daextrebl-menu-elements.php';

			// Use the correct child class based on the page query parameter.
			if ( 'daextrebl-restrictions' === $page_query_param ) {
				require_once $this->shared->get( 'dir' ) . 'admin/inc/menu/child/class-daextrebl-restrictions-menu-elements.php';
				$this->menu_elements = new Daextrebl_Restrictions_Menu_Elements( $this->shared, $page_query_param, $config );
			}
			if ( 'daextrebl-tools' === $page_query_param ) {
				require_once $this->shared->get( 'dir' ) . 'admin/inc/menu/child/class-daextrebl-tools-menu-elements.php';
				$this->menu_elements = new Daextrebl_Tools_Menu_Elements( $this->shared, $page_query_param, $config );
			}
			if ( 'daextrebl-maintenance' === $page_query_param ) {
				require_once $this->shared->get( 'dir' ) . 'admin/inc/menu/child/class-daextrebl-maintenance-menu-elements.php';
				$this->menu_elements = new Daextrebl_Maintenance_Menu_Elements( $this->shared, $page_query_param, $config );
			}
			if ( 'daextrebl-options' === $page_query_param ) {
				require_once $this->shared->get( 'dir' ) . 'admin/inc/menu/child/class-daextrebl-options-menu-elements.php';
				$this->menu_elements = new Daextrebl_Options_Menu_Elements( $this->shared, $page_query_param, $config );
			}
		}
	}

	/**
	 * Return an instance of this class.
	 *
	 * @return self|null
	 */
	public static function get_instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Enqueue admin-specific styles.
	 *
	 * @return void
	 */
	public function enqueue_admin_styles() {

		$screen = get_current_screen();

		// General.
		wp_enqueue_script( $this->shared->get( 'slug' ) . '-general', $this->shared->get( 'url' ) . 'admin/assets/js/general.js', array( 'jquery' ), $this->shared->get( 'ver' ), true );

		// Menu restrictions.
		if ( $screen->id === $this->screen_id_restrictions ) {

			wp_enqueue_style( $this->shared->get( 'slug' ) . '-framework-menu', $this->shared->get( 'url' ) . 'admin/assets/css/framework-menu/main.css', array(), $this->shared->get( 'ver' ) );

			// Select2.
			wp_enqueue_style(
				$this->shared->get( 'slug' ) . '-select2',
				$this->shared->get( 'url' ) . 'shared/assets/inc/select2/css/select2.min.css',
				array(),
				$this->shared->get( 'ver' )
			);

		}

		// Menu Tools.
		if ( $screen->id === $this->screen_id_tools ) {

			wp_enqueue_style( $this->shared->get( 'slug' ) . '-framework-menu', $this->shared->get( 'url' ) . 'admin/assets/css/framework-menu/main.css', array(), $this->shared->get( 'ver' ) );

		}

		// menu Maintenance.
		if ( $screen->id === $this->screen_id_maintenance ) {

			wp_enqueue_style( $this->shared->get( 'slug' ) . '-framework-menu', $this->shared->get( 'url' ) . 'admin/assets/css/framework-menu/main.css', array(), $this->shared->get( 'ver' ) );

			// Select2.
			wp_enqueue_style(
				$this->shared->get( 'slug' ) . '-select2',
				$this->shared->get( 'url' ) . 'shared/assets/inc/select2/css/select2.min.css',
				array(),
				$this->shared->get( 'ver' )
			);

			// jQuery UI Dialog.
			wp_enqueue_style(
				$this->shared->get( 'slug' ) . '-jquery-ui-dialog',
				$this->shared->get( 'url' ) . 'admin/assets/css/jquery-ui-dialog.css',
				array(),
				$this->shared->get( 'ver' )
			);

		}

		// Menu options.
		if ( $screen->id === $this->screen_id_options ) {

			wp_enqueue_style( $this->shared->get( 'slug' ) . '-framework-menu', $this->shared->get( 'url' ) . 'admin/assets/css/framework-menu/main.css', array( 'wp-components' ), $this->shared->get( 'ver' ) );

		}
	}

	/**
	 * Enqueue admin-specific JavaScript.
	 *
	 * @return void
	 */
	public function enqueue_admin_scripts() {

		$wp_localize_script_data = array(
			'deleteText'         => esc_html__( 'Delete', 'restricted-blocks'),
			'cancelText'         => esc_html__( 'Cancel', 'restricted-blocks'),
			'chooseAnOptionText' => esc_html__( 'Choose an Option ...', 'restricted-blocks'),
		);

		$screen = get_current_screen();

		// Menu Restrictions.
		if ( $screen->id === $this->screen_id_restrictions ) {

			wp_enqueue_script( $this->shared->get( 'slug' ) . '-menu', $this->shared->get( 'url' ) . 'admin/assets/js/framework-menu/menu.js', array( 'jquery' ), $this->shared->get( 'ver' ), true );

			wp_enqueue_script( 'jquery-ui-datepicker' );

			// Select2.
			wp_enqueue_script(
				$this->shared->get( 'slug' ) . '-select2',
				$this->shared->get( 'url' ) . 'shared/assets/inc/select2/js/select2.min.js',
				array( 'jquery' ),
				$this->shared->get( 'ver' ),
				true
			);

			// Media Uploader.
			wp_enqueue_media();
			wp_enqueue_script(
				$this->shared->get( 'slug' ) . '-media-uploader',
				$this->shared->get( 'url' ) . 'admin/assets/js/media-uploader.js',
				array( 'jquery' ),
				$this->shared->get( 'ver' ),
				true
			);

			// Menu Restrictions.
			wp_enqueue_script(
				$this->shared->get( 'slug' ) . '-menu-restrictions',
				$this->shared->get( 'url' ) . 'admin/assets/js/menu-restrictions.js',
				array(
					'jquery',
					'daextrebl-select2',
				),
				$this->shared->get( 'ver' ),
				true
			);

			wp_localize_script(
				$this->shared->get( 'slug' ) . '-menu-restrictions',
				'objectL10n',
				$wp_localize_script_data
			);

			// Store the JavaScript parameters in the window.DAEXTREBL_PARAMETERS object.
			$script  = 'window.DAEXTREBL_PARAMETERS = {';
			$script .= 'adminUrl: "' . get_admin_url() . '",';
			$script .= '};';
			wp_add_inline_script( $this->shared->get( 'slug' ) . '-menu-restrictions', $script, 'before' );

		}

		// Menu Tools.
		if ( $screen->id === $this->screen_id_tools ) {

			wp_enqueue_script( $this->shared->get( 'slug' ) . '-menu', $this->shared->get( 'url' ) . 'admin/assets/js/framework-menu/menu.js', array( 'jquery' ), $this->shared->get( 'ver' ), true );

		}

		// Menu Maintenance.
		if ( $screen->id === $this->screen_id_maintenance ) {

			// Select2.
			wp_enqueue_script(
				$this->shared->get( 'slug' ) . '-select2',
				$this->shared->get( 'url' ) . 'shared/assets/inc/select2/js/select2.min.js',
				array( 'jquery' ),
				$this->shared->get( 'ver' ),
				true
			);

			wp_enqueue_script( $this->shared->get( 'slug' ) . '-menu', $this->shared->get( 'url' ) . 'admin/assets/js/framework-menu/menu.js', array( 'jquery' ), $this->shared->get( 'ver' ), true );

			// Maintenance Menu.
			wp_enqueue_script(
				$this->shared->get( 'slug' ) . '-menu-maintenance',
				$this->shared->get( 'url' ) . 'admin/assets/js/menu-maintenance.js',
				array( 'jquery', 'jquery-ui-dialog', $this->shared->get( 'slug' ) . '-select2' ),
				$this->shared->get( 'ver' ),
				true
			);
			wp_localize_script(
				$this->shared->get( 'slug' ) . '-menu-maintenance',
				'objectL10n',
				$wp_localize_script_data
			);

		}

		// Menu Options.
		if ( $screen->id === $this->screen_id_options ) {

			// Store the JavaScript parameters in the window.DAEXTDALN_PARAMETERS object.
			$initialization_script  = 'window.DAEXTREBL_PARAMETERS = {';
			$initialization_script .= 'options_configuration_pages: ' . wp_json_encode( $this->shared->menu_options_configuration() );
			$initialization_script .= '};';

			wp_enqueue_script(
				$this->shared->get( 'slug' ) . '-menu-options',
				$this->shared->get( 'url' ) . 'admin/react/options-menu/build/index.js',
				array( 'wp-element', 'wp-api-fetch', 'wp-i18n', 'wp-components' ),
				$this->shared->get( 'ver' ),
				true
			);

			wp_add_inline_script( $this->shared->get( 'slug' ) . '-menu-options', $initialization_script, 'before' );

			wp_enqueue_script( $this->shared->get( 'slug' ) . '-menu', $this->shared->get( 'url' ) . 'admin/assets/js/framework-menu/menu.js', array( 'jquery' ), $this->shared->get( 'ver' ), true );

		}

		/**
		 * When the editor file is loaded (only in the post editor) add the names and IDs of all the restrictions as
		 * json data in a property of the window.DAEXTREBL_PARAMETERS object.
		 *
		 * These data are used to populate the "Restrictions" selector available in the inspector of all the blocks.
		 */
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$restriction_a = $wpdb->get_results(
			"SELECT restriction_id, name FROM {$wpdb->prefix}daextrebl_restriction ORDER BY restriction_id DESC",
			ARRAY_A
		);

		$restriction_a_alt   = array();
		$restriction_a_alt[] = array(
			'value' => 0,
			'label' => __( 'None', 'restricted-blocks'),
		);
		foreach ( $restriction_a as $key => $value ) {
			$restriction_a_alt[] = array(
				'value' => intval( $value['restriction_id'], 10 ),
				'label' => stripslashes( $value['name'] ),
			);
		}

		// Store the JavaScript parameters in the window.DAEXTREBL_PARAMETERS object.
		$initialization_script  = 'window.DAEXTREBL_PARAMETERS = {';
		$initialization_script .= 'restrictions: ' . wp_json_encode( $restriction_a_alt );
		$initialization_script .= '};';
		wp_add_inline_script( $this->shared->get( 'slug' ) . '-editor-js', $initialization_script, 'before' );
	}

	/**
	 * Plugin activation.
	 *
	 * @param bool $networkwide True if the plugin is being activated network-wide.
	 *
	 * @return void
	 */
	public function ac_activate( $networkwide ) {

		// Create options and tables for all the sites in the network.
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {

			// If this is a "Network Activation" create the options and tables for each blog.
			if ( $networkwide ) {

				// Get the current blog id.
				global $wpdb;
				$current_blog = $wpdb->blogid;

				// Create an array with all the blog ids.

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$blogids = $wpdb->get_col( "SELECT blog_id FROM $wpdb->blogs" );

				// Iterate through all the blogs.
				foreach ( $blogids as $blog_id ) {

					// Switch to the iterated blog.
					switch_to_blog( $blog_id );

					// Create options and tables for the iterated blog.
					self::ac_initialize_options();
					self::ac_create_database_tables();
					self::ac_initialize_custom_css();

				}

				// Switch to the current blog.
				switch_to_blog( $current_blog );

			} else {

				// If this is not a "Network Activation" create options and tables only for the current blog.
				self::ac_initialize_options();
				self::ac_create_database_tables();
				self::ac_initialize_custom_css();

			}
		} else {

			// If this is not a multisite installation create options and tables only for the current blog.
			self::ac_initialize_options();
			self::ac_create_database_tables();
			self::ac_initialize_custom_css();

		}
	}

	/**
	 * Create the options and tables for the newly created blog.
	 *
	 * @param int $blog_id The id of the blog.
	 *
	 * @return void
	 */
	public function new_blog_create_options_and_tables( $blog_id ) {

		global $wpdb;

		/*
		 * if the plugin is "Network Active" create the options and tables for
		 * this new blog
		 */
		if ( is_plugin_active_for_network( 'league-table/init.php' ) ) {

			// Get the id of the current blog.
			$current_blog = $wpdb->blogid;

			// Switch to the blog that is being activated.
			switch_to_blog( $blog_id );

			// Create options and database tables for the new blog.
			self::ac_initialize_options();
			self::ac_create_database_tables();
			self::ac_initialize_custom_css();

			// Switch to the current blog.
			switch_to_blog( $current_blog );

		}
	}

	/**
	 * Delete options and tables for the deleted blog.
	 *
	 * @param int $blog_id The id of the blog.
	 *
	 * @return void
	 */
	public function delete_blog_delete_options_and_tables( $blog_id ) {

		global $wpdb;

		// Get the id of the current blog.
		$current_blog = $wpdb->blogid;

		// Switch to the blog that is being activated.
		switch_to_blog( $blog_id );

		// Create options and database tables for the new blog.
		$this->un_delete_options();
		$this->un_delete_database_tables();

		// Switch to the current blog.
		switch_to_blog( $current_blog );
	}

	/**
	 * Initialize plugin options.
	 *
	 * @return void
	 */
	public static function ac_initialize_options() {

		if ( intval( get_option( 'daextrebl_options_version' ), 10 ) < 1 ) {

			// Assign an instance of Daextrebl_Shared.
			$shared = Daextrebl_Shared::get_instance();

			foreach ( $shared->get( 'options' ) as $key => $value ) {
				add_option( $key, $value );
			}

			// Update options version.
			update_option( 'daextrebl_options_version', '1' );

		}
	}

	/**
	 * Create the plugin database tables.
	 *
	 * @return void
	 */
	public static function ac_create_database_tables() {

		global $wpdb;

		// Get the database character collate that will be appended at the end of each query.
		$charset_collate = $wpdb->get_charset_collate();

		// Check database version and create the database.
		if ( intval( get_option( 'daextrebl_database_version' ), 10 ) < 1 ) {

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$sql = "CREATE TABLE {$wpdb->prefix}daextrebl_restriction (
                restriction_id bigint(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name text NOT NULL DEFAULT '',
                description text NOT NULL DEFAULT '',
                type tinyint(1) UNSIGNED DEFAULT NULL,
                mode tinyint(1) UNSIGNED DEFAULT NULL,
                device tinyint(1) UNSIGNED DEFAULT NULL,
                start_date datetime DEFAULT NULL,
                end_date datetime DEFAULT NULL,
                capabilities text NOT NULL DEFAULT '',
                ip_address text NOT NULL DEFAULT '',
                cookie_name text NOT NULL DEFAULT '',
                cookie_value text NOT NULL DEFAULT '',
                output_behavior tinyint(1) UNSIGNED DEFAULT NULL,	
                output_image text NOT NULL DEFAULT '',
                output_title text NOT NULL DEFAULT '',
                output_description text NOT NULL DEFAULT '',
                output_button text NOT NULL DEFAULT '',
                output_validation text NOT NULL DEFAULT '',
                header_name text NOT NULL DEFAULT '',
                header_value text NOT NULL DEFAULT '',
                password text NOT NULL DEFAULT ''
            ) $charset_collate";
			dbDelta( $sql );

			// Update database version.
			update_option( 'daextrebl_database_version', '1' );

		}
	}

	/**
	 * Plugin delete.
	 *
	 * @return void
	 */
	public static function un_delete() {

		// Delete options and tables for all the sites in the network.
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {

			// Get the current blog id.
			global $wpdb;
			$current_blog = $wpdb->blogid;

			// Create an array with all the blog ids.

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$blogids = $wpdb->get_col( "SELECT blog_id FROM $wpdb->blogs" );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery

			// Iterate through all the blogs.
			foreach ( $blogids as $blog_id ) {

				// Switch to the iterated blog.
				switch_to_blog( $blog_id );

				// Create options and tables for the iterated blog.
				self::un_delete_options();
				self::un_delete_database_tables();

			}

			// Switch to the current blog.
			switch_to_blog( $current_blog );

		} else {

			// If this is not a multisite installation delete options and tables only for the current blog.
			self::un_delete_options();
			self::un_delete_database_tables();

		}
	}

	/**
	 * Delete plugin options.
	 *
	 * @return void
	 */
	public static function un_delete_options() {

		// Assign an instance of Daextrebl_Shared.
		$shared = Daextrebl_Shared::get_instance();

		foreach ( $shared->get( 'options' ) as $key => $value ) {
			delete_option( $key );
		}
	}

	/**
	 * Delete plugin database tables.
	 *
	 * @return void
	 */
	public static function un_delete_database_tables() {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE {$wpdb->prefix}daextrebl_restriction" );
	}

	/**
	 * Register the admin menu.
	 *
	 * @return void
	 */
	public function me_add_admin_menu() {

		$icon_svg = '<?xml version="1.0" encoding="UTF-8"?>
		<svg xmlns="http://www.w3.org/2000/svg" version="1.1" viewBox="0 0 256 256">
		  <defs>
		    <style>
		      .cls-1 {
		        fill: #98a3b3;
		      }
		    </style>
		  </defs>
		  <!-- Generator: Adobe Illustrator 28.7.3, SVG Export Plug-In . SVG Version: 1.2.0 Build 164)  -->
		  <g>
		    <g id="icon">
		      <path class="cls-1" d="M128,16c29.9,0,58,11.6,79.2,32.8,21.1,21.1,32.8,49.3,32.8,79.2s-11.6,58-32.8,79.2c-21.1,21.1-49.3,32.8-79.2,32.8s-58-11.6-79.2-32.8c-21.1-21.1-32.8-49.3-32.8-79.2s11.6-58,32.8-79.2c21.2-21.1,49.3-32.8,79.2-32.8M128,0C57.3,0,0,57.3,0,128s57.3,128,128,128,128-57.3,128-128S198.7,0,128,0h0Z"/>
		      <path class="cls-1" d="M152,56c-26.5,0-48,21.5-48,48v4.7l-37.7,37.7c-1.5,1.5-2.3,3.5-2.3,5.7v32c0,4.4,3.6,8,8,8h32c4.4,0,8-3.6,8-8v-8h8c4.4,0,8-3.6,8-8v-8h8c2.1,0,4.2-.8,5.7-2.3l5.7-5.7h4.7c26.5,0,48-21.5,48-48s-21.5-48-48-48ZM152,136h-8c-2.1,0-4.2.8-5.7,2.3l-5.7,5.7h-12.7c-4.4,0-8,3.6-8,8v8h-8c-4.4,0-8,3.6-8,8v8h-16v-20.7l37.7-37.7c1.5-1.5,2.3-3.5,2.3-5.7v-8c0-17.6,14.4-32,32-32s32,14.4,32,32-14.4,32-32,32Z"/>
		      <path class="cls-1" d="M152,80c-4.4,0-8,3.6-8,8s3.6,8,8,8,2.3.1,4.4,1.2,3.6,2.4,3.6,6.8,3.6,8,8,8,8-3.6,8-8c0-17.6-14.4-24-24-24Z"/>
		    </g>
		  </g>
		</svg>';

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Base64 encoding is used to embed the SVG in the HTML.
		$icon_svg = 'data:image/svg+xml;base64,' . base64_encode( $icon_svg );

		add_menu_page(
			esc_html__( 'PB', 'restricted-blocks'),
			esc_html__( 'Restrictions', 'restricted-blocks'),
			'manage_options',
			$this->shared->get( 'slug' ) . '-restrictions',
			array( $this, 'me_display_menu_restrictions' ),
			$icon_svg
		);

		$this->screen_id_restrictions = add_submenu_page(
			$this->shared->get( 'slug' ) . '-restrictions',
			esc_html__( 'RB - Restrictions', 'restricted-blocks'),
			esc_html__( 'Restrictions', 'restricted-blocks'),
			'manage_options',
			$this->shared->get( 'slug' ) . '-restrictions',
			array( $this, 'me_display_menu_restrictions' )
		);

		$this->screen_id_tools = add_submenu_page(
			$this->shared->get( 'slug' ) . '-restrictions',
			esc_html__( 'RB - Tools', 'restricted-blocks'),
			esc_html__( 'Tools', 'restricted-blocks'),
			'manage_options',
			$this->shared->get( 'slug' ) . '-tools',
			array( $this, 'me_display_menu_tools' )
		);

		$this->screen_id_maintenance = add_submenu_page(
			$this->shared->get( 'slug' ) . '-restrictions',
			esc_html__( 'RB - Maintenance', 'restricted-blocks'),
			esc_html__( 'Maintenance', 'restricted-blocks'),
			'manage_options',
			$this->shared->get( 'slug' ) . '-maintenance',
			array( $this, 'me_display_menu_maintenance' )
		);

		$this->screen_id_options = add_submenu_page(
			$this->shared->get( 'slug' ) . '-restrictions',
			esc_html__( 'RB - Options', 'restricted-blocks'),
			esc_html__( 'Options', 'restricted-blocks'),
			'manage_options',
			$this->shared->get( 'slug' ) . '-options',
			array( $this, 'me_display_menu_options' )
		);

		add_submenu_page(
			$this->shared->get( 'slug' ) . '-restrictions',
			esc_html__( 'Help & Support', 'restricted-blocks'),
			esc_html__( 'Help & Support', 'restricted-blocks') . '<i class="dashicons dashicons-external" style="font-size:12px;vertical-align:-2px;height:10px;"></i>',
			'manage_options',
			'https://daext.com/doc/restricted-blocks/',
		);
	}

	/**
	 * Includes the restrictions view.
	 *
	 * @return void
	 */
	public function me_display_menu_restrictions() {
		include_once 'view/restrictions.php';
	}

	/**
	 * Includes the tools menu.
	 *
	 * @return void
	 */
	public function me_display_menu_tools() {
		include_once 'view/tools.php';
	}

	/**
	 * Includes the maintenance menu.
	 *
	 * @return void
	 */
	public function me_display_menu_maintenance() {
		include_once 'view/maintenance.php';
	}

	/**
	 * Includes the Options view.
	 *
	 * @return void
	 */
	public function me_display_menu_options() {
		include_once 'view/options.php';
	}

	/**
	 * Initialize the custom-[blog_id].css file.
	 *
	 * @return void
	 */
	public static function ac_initialize_custom_css() {

		// assign an instance of Daexthefup_Shared.
		$shared = Daextrebl_Shared::get_instance();

		/**
		 * Write the custom-[blog_id].css file or die if the file can't be created or modified.
		 */
		if ( $shared->write_custom_css() === false ) {
			die( "The plugin can't write files in the upload directory." );
		}
	}

}
