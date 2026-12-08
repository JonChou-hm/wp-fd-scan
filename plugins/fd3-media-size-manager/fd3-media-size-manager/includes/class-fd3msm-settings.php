<?php
/**
 * Image Size Settings and Generation Control Handler
 *
 * @package FD3MediaSizeManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FD3MSM_Settings {

	/**
	 * Option key for disabled image sizes.
	 */
	const OPTION_DISABLED_SIZES = 'fd3msm_disabled_image_sizes';

	/**
	 * Option key for big image threshold setting.
	 */
	const OPTION_DISABLE_BIG_IMAGE = 'fd3msm_disable_big_image_threshold';

	/**
	 * Constructor. Register filters and action hooks.
	 */
	public function __construct() {
		// Intercept intermediate image size generation on upload
		add_filter( 'intermediate_image_sizes_advanced', array( $this, 'filter_intermediate_image_sizes' ), 10, 3 );

		// Filter the big image threshold (2560px scaled image)
		add_filter( 'big_image_size_threshold', array( $this, 'filter_big_image_size_threshold' ), 10, 4 );

		// Handle settings form submissions
		add_action( 'admin_post_fd3msm_save_settings', array( $this, 'handle_save_settings' ) );
	}

	/**
	 * Filter intermediate sizes to omit any sizes the administrator disabled.
	 *
	 * @param array $sizes Array of associative arrays of image sub-sizes.
	 * @param array $metadata Current attachment metadata.
	 * @param int   $attachment_id Attachment post ID.
	 * @return array
	 */
	public function filter_intermediate_image_sizes( $sizes, $metadata, $attachment_id ) {
		$disabled_sizes = $this->get_disabled_sizes();

		if ( empty( $disabled_sizes ) || ! is_array( $disabled_sizes ) ) {
			return $sizes;
		}

		foreach ( $disabled_sizes as $size_key ) {
			if ( isset( $sizes[ $size_key ] ) ) {
				unset( $sizes[ $size_key ] );
			}
		}

		return $sizes;
	}

	/**
	 * Filter big image threshold (scaled image generator).
	 *
	 * @param int|false $threshold The threshold value in pixels. Default 2560.
	 * @param array     $imagesize Array of image width and height.
	 * @param string    $file Full path to the image file.
	 * @param int       $attachment_id Attachment post ID.
	 * @return int|false
	 */
	public function filter_big_image_size_threshold( $threshold, $imagesize, $file, $attachment_id ) {
		if ( $this->is_big_image_threshold_disabled() ) {
			return false; // Returning false disables WordPress automatic -scaled image generation
		}
		return $threshold;
	}

	/**
	 * Get array of disabled image size keys.
	 *
	 * @return array
	 */
	public function get_disabled_sizes() {
		$disabled = get_option( self::OPTION_DISABLED_SIZES, array() );
		return is_array( $disabled ) ? $disabled : array();
	}

	/**
	 * Check whether big image threshold is disabled.
	 *
	 * @return bool
	 */
	public function is_big_image_threshold_disabled() {
		return (bool) get_option( self::OPTION_DISABLE_BIG_IMAGE, false );
	}

	/**
	 * Discover all registered image sizes on the WordPress site.
	 *
	 * @return array
	 */
	public function get_registered_image_sizes() {
		global $_wp_additional_image_sizes;

		$sizes      = array();
		$core_sizes = array( 'thumbnail', 'medium', 'medium_large', 'large', '1536x1536', '2048x2048' );

		// Check using modern WordPress function if available
		if ( function_exists( 'wp_get_registered_image_subsizes' ) ) {
			$registered = wp_get_registered_image_subsizes();
			foreach ( $registered as $key => $data ) {
				$source        = in_array( $key, $core_sizes, true ) ? __( 'WordPress Core', 'fd3-media-size-manager' ) : __( 'Theme / Plugin', 'fd3-media-size-manager' );
				$sizes[ $key ] = array(
					'key'    => $key,
					'name'   => ucwords( str_replace( array( '_', '-' ), ' ', $key ) ),
					'width'  => isset( $data['width'] ) ? (int) $data['width'] : 0,
					'height' => isset( $data['height'] ) ? (int) $data['height'] : 0,
					'crop'   => ! empty( $data['crop'] ),
					'source' => $source,
				);
			}
		} else {
			// Fallback for older environments
			$intermediate_sizes = get_intermediate_image_sizes();
			foreach ( $intermediate_sizes as $key ) {
				$source = in_array( $key, $core_sizes, true ) ? __( 'WordPress Core', 'fd3-media-size-manager' ) : __( 'Theme / Plugin', 'fd3-media-size-manager' );
				$width  = 0;
				$height = 0;
				$crop   = false;

				if ( in_array( $key, array( 'thumbnail', 'medium', 'medium_large', 'large' ), true ) ) {
					$width  = (int) get_option( "{$key}_size_w" );
					$height = (int) get_option( "{$key}_size_h" );
					$crop   = (bool) get_option( "{$key}_crop" );
				} elseif ( isset( $_wp_additional_image_sizes[ $key ] ) ) {
					$width  = (int) $_wp_additional_image_sizes[ $key ]['width'];
					$height = (int) $_wp_additional_image_sizes[ $key ]['height'];
					$crop   = ! empty( $_wp_additional_image_sizes[ $key ]['crop'] );
				}

				$sizes[ $key ] = array(
					'key'    => $key,
					'name'   => ucwords( str_replace( array( '_', '-' ), ' ', $key ) ),
					'width'  => $width,
					'height' => $height,
					'crop'   => $crop,
					'source' => $source,
				);
			}
		}

		return $sizes;
	}

	/**
	 * Handle saving settings securely.
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'fd3-media-size-manager' ) );
		}

		check_admin_referer( 'fd3msm_save_settings_nonce', 'fd3msm_nonce' );

		$disabled_sizes = array();
		if ( isset( $_POST['fd3msm_disabled_sizes'] ) && is_array( $_POST['fd3msm_disabled_sizes'] ) ) {
			$submitted = array_map( 'sanitize_text_field', wp_unslash( $_POST['fd3msm_disabled_sizes'] ) );
			// Only keep sizes that are actually registered on this site.
			$disabled_sizes = array_values( array_intersect( $submitted, array_keys( $this->get_registered_image_sizes() ) ) );
		}

		$disable_big_image = isset( $_POST['fd3msm_disable_big_image'] ) ? 1 : 0;

		update_option( self::OPTION_DISABLED_SIZES, $disabled_sizes );
		update_option( self::OPTION_DISABLE_BIG_IMAGE, $disable_big_image );

		// Redirect back with success message
		$redirect_url = add_query_arg(
			array(
				'page'    => 'fd3-media-size-manager',
				'tab'     => 'sizes',
				'updated' => '1',
			),
			admin_url( 'upload.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}
}
