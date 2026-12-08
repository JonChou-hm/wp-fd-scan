<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://jointmedia.de
 * @since      1.0.0
 *
 * @package    C2spdf
 * @subpackage C2spdf/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    C2spdf
 * @subpackage C2spdf/admin
 * @author     jointMedia Deutschland GmbH <felix.zimmermann@jointmedia.de>
 */
class C2spdf_Admin {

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
	 * @param      string    $plugin_name       The name of this plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version     = $version;

	}


	/**
	 * Handles all init hooks.
	 *
	 * @since    1.0.0
	 */
	public function admin_plugin_init() {

		// Create new post type.
		$this->create_posttype();
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in C2spdf_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The C2spdf_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/c2spdf-admin.css', array(), $this->version, 'all' );

	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts( $hook ) {
		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in C2spdf_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The C2spdf_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */
		if ( in_array( $hook, array( 'service_page_service-settings' ), true ) ) {

			wp_enqueue_script( 'jquery' );
			wp_enqueue_script( 'jquery-ui-core' );
			wp_enqueue_script( 'jquery-ui-sortable' );
			wp_enqueue_script( 'jquery-ui-accordion' );

			wp_enqueue_script(
				$this->plugin_name,
				plugin_dir_url( __FILE__ ) . 'js/c2spdf-admin.js',
				array( 'jquery' ),
				$this->version,
				false
			);
		}
	}

	/**
	 * Creating custom post types.
	 *
	 * @since    1.0.0
	 */
	public function create_posttype() {

		$c2spdf_controller = new C2spdf_Cpt_Controller();

		// Post type for service.
		$c2spdf_controller->create_cpt(
			'service',          // post type.
			'Service',          // Post type text name.
			'',                 // Show in menu.
			'Click2selectPDF',  // Post type title.
			'dashicons-pdf', // post type image.
			''                  // order by.
		);
	}

	public function c2spdf_meta_boxes() {

		// Define the custom attachment for services
		add_meta_box(
			'c2spdf_pdf_attachment',
			__( 'PDF Attachment', 'click2selectpdf' ),
			array( $this, 'c2spdf_pdf_attachment' ),
			'service',
			'side'
		);

		// Define the position of images for services
		add_meta_box(
			'c2spdf_image_position',
			__( 'Image Position', 'click2selectpdf' ),
			array( $this, 'c2spdf_image_position' ),
			'service',
		);
	}

	public function c2spdf_save_update_meta_data( $id ) {

		if ( ! empty( $_POST['c2spdf_pdf_attachment_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['c2spdf_pdf_attachment_nonce'] ) ), '_c2spdf_attachment_nonce' ) ) {

			// Make sure the file array isn't empty
			if ( ! empty( $_FILES['c2spdf_pdf_attachment']['name'] ) ) {

				WP_Filesystem();
				global $wp_filesystem;
				// Setup the array of supported file types. In this case, it's just PDF.
				$supported_types = array( 'application/pdf' );
				$upload_dir      = wp_upload_dir();

				// Get the file type of the upload
				$arr_file_type = wp_check_filetype( basename( sanitize_text_field( $_FILES['c2spdf_pdf_attachment']['name'] ) ) );
				$uploaded_type = $arr_file_type['type'];

				// Check if the type is supported. If not, throw an error.
				if ( in_array( $uploaded_type, $supported_types, true ) ) {

					// Use the WordPress API to upload the file
					$upload   = wp_upload_bits(
						sanitize_text_field( $_FILES['c2spdf_pdf_attachment']['name'] ),
						null,
						$wp_filesystem->get_contents(
							sanitize_text_field( $_FILES['c2spdf_pdf_attachment']['tmp_name'] )
						)
					);
					$pdf_path = str_replace( $upload_dir['baseurl'], '', $upload['url'] );

					if ( false === $upload['error'] ) {
						// unlink the old file if any
						$old_file = get_post_meta( $id, 'c2spdf_pdf_attachment', true );
						if ( $old_file ) {
							wp_delete_file( $upload_dir['basedir'] . $old_file );
						}
						update_post_meta( $id, 'c2spdf_pdf_attachment', $pdf_path );
					} else {
						wp_die( esc_html( 'There was an error uploading your file. The error is: ' . $upload['error'] ) );
					}
				} else {
					wp_die( esc_html__( "The file type that you've uploaded is not a PDF.", 'click2selectpdf' ) );
				}
			}
		}
		// image positions save
		if ( ! empty( $_POST['c2spdf_image_position_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['c2spdf_image_position_nonce'] ) ), '_c2spdf_image_position_nonce' ) ) {

			$new_meta_value = ( isset( $_POST['c2spdf_image_position'] ) ? sanitize_html_class( $_POST['c2spdf_image_position'] ) : '' );

			// Update the meta field in the database.
			update_post_meta( $id, 'c2spdf_image_position', $new_meta_value );

		}
	}

	public function c2spdf_add_services_submenu() {

		add_submenu_page(
			'edit.php?post_type=service',        //$parent_slug
			__( 'Service Settings', 'click2selectpdf' ),  //$page_title
			__( 'Settings', 'click2selectpdf' ),          //$menu_title
			'manage_options',                    //$capability
			'service-settings',                  //$menu_slug
			array( $this, 'c2spdf_settings_options' ), //$function
		);

	}

	// Callback function to add form tag.
	public function post_edit_form_tag() {
		echo ' enctype="multipart/form-data"';
	}

	public function c2spdf_pdf_attachment( $post ) {
		c2spdf_pdf_attachment( $post );
	}

	public function c2spdf_image_position( $post ) {
		c2spdf_image_position( $post );
	}

	public function c2spdf_settings_options() {
		c2spdf_settings_subpage_display();
	}
	public function add_notification_to_admin_page() {
		$screen = get_current_screen();

		if ( $screen && ( 'dashboard' === $screen->id || 'service' === $screen->post_type ) ) {
			c2spdf_display_custom_notification();
		}
	}

}
