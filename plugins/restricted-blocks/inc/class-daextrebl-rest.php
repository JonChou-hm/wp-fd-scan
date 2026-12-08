<?php
/**
 * Here the REST API endpoint of the plugin are registered.
 *
 * @package restricted-blocks
 */

/**
 * This class should be used to work with the REST API endpoints of the plugin.
 */
class Daextrebl_Rest {

	/**
	 * The singleton instance of the class.
	 *
	 * @var null
	 */
	protected static $instance = null;

	/**
	 * An instance of the shared class.
	 *
	 * @var Daextrebl_Shared|null
	 */
	private $shared = null;

	/**
	 * Constructor.
	 */
	private function __construct() {

		// Assign an instance of the shared class.
		$this->shared = Daextrebl_Shared::get_instance();

		/**
		 * Add custom routes to the Rest API.
		 */
		add_action( 'rest_api_init', array( $this, 'rest_api_register_route' ) );
	}

	/**
	 * Create a singleton instance of the class.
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
	 * Add custom routes to the Rest API.
	 *
	 * @return void
	 */
	public function rest_api_register_route() {

		// Add the GET 'restricted-blocks/v1/options' endpoint to the Rest API.
		register_rest_route(
			'restricted-blocks/v1',
			'/read-options/',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_api_daext_restricted_blocks_read_options_callback' ),
				'permission_callback' => array( $this, 'rest_api_daext_restricted_blocks_read_options_callback_permission_check' ),
			)
		);

		// Add the POST 'restricted-blocks/v1/options' endpoint to the Rest API.
		register_rest_route(
			'restricted-blocks/v1',
			'/options',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_api_daext_restricted_blocks_update_options_callback' ),
				'permission_callback' => array( $this, 'rest_api_daext_restricted_blocks_update_options_callback_permission_check' ),

			)
		);
	}

	/**
	 * Callback for the GET 'restricted-blocks/v1/options' endpoint of the Rest API.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_api_daext_restricted_blocks_read_options_callback() {

		// Generate the response.
		$response = array();
		foreach ( $this->shared->get( 'options' ) as $key => $value ) {
			$response[ $key ] = get_option( $key );
		}

		// Prepare the response.
		$response = new WP_REST_Response( $response );

		return $response;
	}

	/**
	 * Check the user capability.
	 *
	 * @return true|WP_Error
	 */
	public function rest_api_daext_restricted_blocks_read_options_callback_permission_check() {

		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_read_error',
				'Sorry, you are not allowed to read the Restricted Blocks options.',
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Callback for the POST 'restricted-blocks/v1/options' endpoint of the Rest API.
	 *
	 * This method is in the following contexts:
	 *
	 *  - To update the plugin options in the "Options" menu.
	 *
	 * @param object $request The request data.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_api_daext_restricted_blocks_update_options_callback( $request ) {

		$options = array();

		// Get and sanitize data --------------------------------------------------------------------------------------.

		// Style - Tab -----------------------------------------------------------------------------------------------.

		// Typography - Section --------------------------------------------------------------------------------------.
		$options['daextrebl_font_family']                         = $request->get_param( 'daextrebl_font_family' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_font_family' ) ) : null;
		$options['daextrebl_container_background_color']          = $request->get_param( 'daextrebl_container_background_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_container_background_color' ) ) : null;
		$options['daextrebl_title_font_color']                    = $request->get_param( 'daextrebl_title_font_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_title_font_color' ) ) : null;
		$options['daextrebl_description_font_color']              = $request->get_param( 'daextrebl_description_font_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_description_font_color' ) ) : null;
		$options['daextrebl_validation_message_background_color'] = $request->get_param( 'daextrebl_validation_message_background_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_validation_message_background_color' ) ) : null;
		$options['daextrebl_validation_message_font_color']       = $request->get_param( 'daextrebl_validation_message_font_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_validation_message_font_color' ) ) : null;
		$options['daextrebl_controls_label_color']                = $request->get_param( 'daextrebl_controls_label_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_controls_label_color' ) ) : null;
		$options['daextrebl_borders_color']                       = $request->get_param( 'daextrebl_borders_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_borders_color' ) ) : null;
		$options['daextrebl_buttons_background_color']            = $request->get_param( 'daextrebl_buttons_background_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_buttons_background_color' ) ) : null;
		$options['daextrebl_buttons_font_color']                  = $request->get_param( 'daextrebl_buttons_font_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_buttons_font_color' ) ) : null;
		$options['daextrebl_controls_background_color']           = $request->get_param( 'daextrebl_controls_background_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_controls_background_color' ) ) : null;
		$options['daextrebl_controls_font_color']                 = $request->get_param( 'daextrebl_controls_font_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_controls_font_color' ) ) : null;
		$options['daextrebl_controls_highlight_color']            = $request->get_param( 'daextrebl_controls_highlight_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_controls_highlight_color' ) ) : null;
		$options['daextrebl_controls_scrollbar_color']            = $request->get_param( 'daextrebl_controls_scrollbar_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_controls_scrollbar_color' ) ) : null;
		$options['daextrebl_controls_scrollbar_selection_color']  = $request->get_param( 'daextrebl_controls_scrollbar_selection_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_controls_scrollbar_selection_color' ) ) : null;
		$options['daextrebl_icons_color']  = $request->get_param( 'daextrebl_icons_color' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_icons_color' ) ) : null;
		$options['daextrebl_margin_top']                          = $request->get_param( 'daextrebl_margin_top' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_margin_top' ) ) : null;
		$options['daextrebl_margin_bottom']                       = $request->get_param( 'daextrebl_margin_bottom' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_margin_bottom' ) ) : null;

		// General - Section --------------------------------------------------------------------------------------.
		$options['daextrebl_maxmind_database_file_path'] = $request->get_param( 'daextrebl_maxmind_database_file_path' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_maxmind_database_file_path' ) ) : null;

		// Advanced - Tab -----------------------------------------------------------------------------------------------.

		// General - Section --------------------------------------------------------------------------------------.
		$options['daextrebl_google_font_url']              = $request->get_param( 'daextrebl_google_font_url' ) !== null ? sanitize_text_field( $request->get_param( 'daextrebl_google_font_url' ) ) : null;
		$options['daextrebl_responsive_breakpoint']        = $request->get_param( 'daextrebl_responsive_breakpoint' ) !== null ? intval( $request->get_param( 'daextrebl_responsive_breakpoint' ), 10 ) : null;
		$options['daextrebl_cookie_expiration']            = $request->get_param( 'daextrebl_cookie_expiration' ) !== null ? intval( $request->get_param( 'daextrebl_cookie_expiration' ), 10 ) : null;

		// Update the options -----------------------------------------------------------------------------------------.
		foreach ( $options as $key => $option ) {
			if ( null !== $option ) {
				update_option( $key, $option );
			}
		}

		/**
		 * Write the custom-[blog_id].css file or die if the file can't be created or modified.
		 */
		if ( $this->shared->write_custom_css() === false ) {
			die( "The plugin can't write files in the upload directory." );
		}

		return new WP_REST_Response( 'Data successfully added.', '200' );
	}

	/**
	 * Check the user capability.
	 *
	 * @return true|WP_Error
	 */
	public function rest_api_daext_restricted_blocks_update_options_callback_permission_check() {

		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_update_error',
				'Sorry, you are not allowed to update the options.',
				array( 'status' => 403 )
			);
		}

		return true;
	}
}
