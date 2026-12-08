<?php
/**
 * This class should be used to stores properties and methods shared by the
 * admin and public side of WordPress.
 *
 * @package restricted-blocks
 */

/**
 * This class should be used to stores properties and methods shared by the
 * admin and public side of WordPress.
 */
class Daextrebl_Shared {

	/**
	 * The singleton instance of the class.
	 *
	 * @var Daexthrmal_Shared
	 */
	protected static $instance = null;

	/**
	 * The data of the plugin.
	 *
	 * @var array
	 */
	private $data = array();

	/**
	 * Constructor.
	 */
	private function __construct() {

		$this->data['slug'] = 'daextrebl';
		$this->data['ver']  = '1.13';
		$this->data['dir']  = substr( plugin_dir_path( __FILE__ ), 0, - 7 );
		$this->data['url']  = substr( plugin_dir_url( __FILE__ ), 0, - 7 );

		// Here are stored the plugin option with the related default values.
		$this->data['options'] = array(

			// Database Version (not available in the options UI).
			$this->get( 'slug' ) . '_database_version'     => '0',

			// Options version (not available in the options UI).
			$this->get( 'slug' ) . '_options_version'      => '0',

			// General ------------------------------------------------------------------------------------------------.

			// Style --------------------------------------------------------------------------------------------------.
			$this->get( 'slug' ) . '_font_family'          => "'Open Sans', sans-serif",
			$this->get( 'slug' ) . '_container_background_color' => '#ffffff',
			$this->get( 'slug' ) . '_title_font_color'     => '#272729',
			$this->get( 'slug' ) . '_description_font_color' => '#76808c',
			$this->get( 'slug' ) . '_validation_message_background_color' => '#fff2f9',
			$this->get( 'slug' ) . '_validation_message_font_color' => '#9c7388',
			$this->get( 'slug' ) . '_controls_label_color' => '#76808c',
			$this->get( 'slug' ) . '_borders_color'        => '#d3daf0',
			$this->get( 'slug' ) . '_buttons_background_color' => '#265cff',
			$this->get( 'slug' ) . '_buttons_font_color'   => '#ffffff',
			$this->get( 'slug' ) . '_controls_background_color' => '#ffffff',
			$this->get( 'slug' ) . '_controls_font_color'  => '#1f2021',
			$this->get( 'slug' ) . '_controls_highlight_color' => '#f2f6ff',
			$this->get( 'slug' ) . '_controls_scrollbar_color' => '#f2f6ff',
			$this->get( 'slug' ) . '_controls_scrollbar_selection_color' => '#265cff',
			$this->get( 'slug' ) . '_icons_color'          => '#76808c',
			$this->get( 'slug' ) . '_margin_top'           => '20',
			$this->get( 'slug' ) . '_margin_bottom'        => '20',

			// Advanced -----------------------------------------------------------------------------------------------.
			$this->get( 'slug' ) . '_google_font_url'      => 'https://fonts.googleapis.com/css2?family=Open+Sans:wght@300;400;600;700&display=swap',
			$this->get( 'slug' ) . '_responsive_breakpoint' => '480',
			$this->get( 'slug' ) . '_cookie_expiration'    => '7',

		);

	}

	/**
	 * Get the singleton instance of the class.
	 *
	 * @return Daexthrmal_Shared|self|null
	 */
	public static function get_instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Retrieve data.
	 *
	 * @param string $index The index of the data to retrieve.
	 *
	 * @return mixed
	 */
	public function get( $index ) {
		return $this->data[ $index ];
	}

	/**
	 * Get the plugin upload path.
	 *
	 * @return string The plugin updload path
	 */
	public function get_plugin_upload_path() {

		$upload_path = WP_CONTENT_DIR . '/uploads/daextrebl_uploads/';

		return $upload_path;
	}

	/**
	 * Generate the HTML of a block associated with a restriction of type "Device".
	 *
	 * @param Object $restriction_obj The restriction object.
	 * @param String $block_content The block content.
	 *
	 * @return string
	 */
	public function apply_restriction_device( $restriction_obj, $block_content ) {

		require_once $this->get( 'dir' ) . '/vendor/autoload.php';
		$mobile_detect = new Detection\MobileDetect();

		if ( intval( $restriction_obj->device, 10 ) === 0 && ! $mobile_detect->isMobile() ) {

			$display_block = true;

		} elseif ( intval( $restriction_obj->device, 10 ) === 0 && $mobile_detect->isMobile() ) {

			$display_block = false;

		} elseif ( intval( $restriction_obj->device, 10 ) === 1 && ! $mobile_detect->isMobile() ) {

			$display_block = false;

		} elseif ( intval( $restriction_obj->device, 10 ) === 1 && $mobile_detect->isMobile() ) {

			$display_block = true;

		}

		return $this->generate_output( $block_content, $display_block, $restriction_obj );
	}

	/**
	 * Generate the HTML of a block associated with a restriction of type "Fixed".
	 *
	 * @param Object $restriction_obj The restriction object.
	 *
	 * @return string
	 */
	public function apply_restriction_fixed( $restriction_obj ) {

		return $this->generate_restricted_block_output( $restriction_obj );
	}

	/**
	 * Generate the HTML of a block associated with a restriction of type "Time Range".
	 *
	 * The restriction of type "Time Range" generates the original block content only if the user is visiting the page
	 * with the block in a data/time included between the start_date and the end_date defined in the restriction.
	 *
	 * @param Object $restriction_obj The restriction object.
	 * @param String $block_content The block content.
	 *
	 * @return string
	 */
	public function apply_restriction_time_range( $restriction_obj, $block_content ) {

		// Get current time.
		$current_time = current_time( 'mysql' );

		// Get all the times in unix timestamp.
		$current_time = strtotime( $current_time );
		$start_date   = strtotime( $restriction_obj->start_date );
		$end_date     = strtotime( $restriction_obj->end_date );

		// Remove the time part by calculating the start of the day for the start date.
		$start_date = strtotime( 'midnight', $start_date );

		// Remove the time part by calculating the end of the day for the end date.
		$end_date = strtotime( 'midnight', $end_date );

		/**
		 * Add 24 hours (24 * 60 * 60 seconds) and subtract 1 second to the end date to include the end date in the
		 * range.
		 */
		$modified_end_date = $end_date + ( 24 * 60 * 60 ) - 1;

		if ( $current_time >= $start_date && $current_time <= $modified_end_date ) {
			$display_block = true;
		} else {
			$display_block = false;
		}

		return $this->generate_output( $block_content, $display_block, $restriction_obj );
	}

	/**
	 * Generate the HTML of a block associated with a restriction of type "Capability".
	 *
	 * A restriction of type "Capability" generates the original block content only if the user that is visiting the page
	 * has at least one of the capabilities defined with the "Capabilities" field of the restriction.
	 *
	 * @param Object $restriction_obj The restriction object.
	 * @param String $block_content The block content.
	 *
	 * @return string
	 */
	public function apply_restriction_capability( $restriction_obj, $block_content ) {

		// Init.
		$display_block = false;

		// Generate an array with the capabilities defined in the restriction.
		$capabilities_a = preg_split( '/\r\n|[\r\n]/', $restriction_obj->capabilities );

		// Verify if the users owns at least one of the capabilities defined in the restriction.
		if ( is_array( $capabilities_a ) ) {
			foreach ( $capabilities_a as $key => $capability ) {
				if ( current_user_can( $capability ) ) {
					$display_block = true;
					break;
				}
			}
		}

		// Return the HTML.
		return $this->generate_output( $block_content, $display_block, $restriction_obj );
	}

	/**
	 * Generate the HTML of a block associated with a restriction of type "IP Address".
	 *
	 * A restriction of type "IP Address" generates the original block content only if the user that is visiting the page
	 * has one of the IP Address defined with the "IP Address" field of the restriction.
	 *
	 * @param Object $restriction_obj The restriction object.
	 * @param String $block_content The block content.
	 *
	 * @return string
	 */
	public function apply_restriction_ip_address( $restriction_obj, $block_content ) {

		// Init.
		$display_block   = false;
		$user_ip_address = $this->get_ip_address();

		// Generate an array with the IP Address defined in the restriction.
		$ip_address_a = preg_split( '/\r\n|[\r\n]/', $restriction_obj->ip_address );

		// Verify if the users has one of the IP Address defined in the restriction.
		if ( is_array( $ip_address_a ) ) {
			foreach ( $ip_address_a as $key => $ip_address ) {
				if ( $ip_address === $user_ip_address ) {
					$display_block = true;
					break;
				}
			}
		}

		// Return the HTML.
		return $this->generate_output( $block_content, $display_block, $restriction_obj );
	}

	/**
	 * Generate the HTML of a block associated with a restriction of type "Cookie".
	 *
	 * A restriction of type "Cookie" generates the original block content only if the user that is visiting the page
	 * has a cookie with name and value defined with the "Cookie Name" and "Cookie value" fields of the restriction.
	 *
	 * @param Object $restriction_obj The restriction object.
	 * @param String $block_content The block content.
	 *
	 * @return string
	 */
	public function apply_restriction_cookie( $restriction_obj, $block_content ) {

		// Init.
		$display_block = false;

		// If the cookie with the defined cookie name exists, then get its value.
		if ( isset( $_COOKIE[ $restriction_obj->cookie_name ] ) ) {
			$cookie_value = sanitize_text_field( wp_unslash( $_COOKIE[ $restriction_obj->cookie_name ] ) );
		} else {
			$cookie_value = null;
		}

		// Generate an array with the cookie values defined in the restriction.
		$cookie_value_a = preg_split( '/\r\n|[\r\n]/', $restriction_obj->cookie_value );

		/**
		 * If the value of the cookie match on of the values defined in the "Cookie Value" field of the restriction,
		 * then display the block.
		 */
		if ( is_array( $cookie_value_a ) ) {
			foreach ( $cookie_value_a as $cookie_value_single ) {
				if ( $cookie_value_single === $cookie_value ) {
					$display_block = true;
					break;
				}
			}
		}

		// Return the HTML.
		return $this->generate_output( $block_content, $display_block, $restriction_obj );
	}

	/**
	 * Generate the HTML of a block associated with a restriction of type "HTTP Header".
	 *
	 * A restriction of type "HTTP Header" generates the original block content only if the user that is visiting the
	 * page has a header with the name defined with the "Cookie Name" that includes one of the values defined with the
	 * "Cookie Value" field.
	 *
	 * @param Object $restriction_obj The restriction object.
	 * @param String $block_content The block content.
	 *
	 * @return string
	 */
	public function apply_restriction_http_headers( $restriction_obj, $block_content ) {

		// Init.
		$display_block = false;

		// Get the HTTP Header of this request.
		$headers_raw = $this->get_all_headers();
		$headers     = array();

		// Change all the indexes names of the $headers array to lowercase.
		foreach ( $headers_raw as $key => $header ) {
			$headers[ strtolower( $key ) ] = $header;
		}

		// Get the HTTP Header name defined in the restriction.
		$header_name = $restriction_obj->header_name;

		// Generate an array with the HTTP Header values defined in the restriction.
		$header_value_a = preg_split( '/\r\n|[\r\n]/', $restriction_obj->header_value );

		/**
		 * Verify if the request has the header defined in the restriction and one of the values defined in the
		 * restriction.
		 */
		if ( is_array( $header_value_a ) ) {
			foreach ( $header_value_a as $key => $header_value ) {
				if ( isset( $headers[ $header_name ] ) && strtolower( $headers[ $header_name ] ) === strtolower( $header_value ) ) {
					$display_block = true;
					break;
				}
			}
		}

		// Return the HTML.
		return $this->generate_output( $block_content, $display_block, $restriction_obj );
	}

	/**
	 * Generate the HTML of a block associated with a restriction of type "Password".
	 *
	 * A restriction of type "Password" generates the original block content only if the user submit the correct password
	 * in the provided form.
	 *
	 * The success of the password submission is stored with the $cookie_name cookie.
	 *
	 * @param Object $restriction_obj The restriction object.
	 * @param String $block_content The block content.
	 *
	 * @return string
	 */
	public function apply_restriction_password( $restriction_obj, $block_content ) {

		/**
		 * Get the value of the cookie used to store a flag used to determine if the password has been already
		 * successfully submitted.
		 */
		$cookie_value = null;
		$cookie_name  = 'daextrebl-password-' . intval( $restriction_obj->restriction_id, 10 );
		if ( isset( $_COOKIE[ $cookie_name ] ) ) {
			$cookie_value = sanitize_key( $_COOKIE[ $cookie_name ] );
		}

		/**
		 * If the password has been already successfully submitted then display the original block content, otherwise
		 * generate the restricted block.
		 */
		$correct_cookie_value = hash( 'sha512', wp_json_encode( $restriction_obj->restriction_id . $restriction_obj->password ) );
		if ( $cookie_value === $correct_cookie_value ) {

			return $block_content;

		} else {

			// Turn on output buffer.
			ob_start();

			?>

			<div class="daextrebl-form daextrebl-password-form"
				data-restriction-id="<?php echo esc_attr( $restriction_obj->restriction_id ); ?>">
				<div class="daextrebl-form-row daextrebl-form-row-password">
					<div class="daextrebl-password-label"><?php esc_html_e( 'Password', 'restricted-blocks'); ?></div>
					<input type="password" class="daextrebl-password">
					<div class="daextrebl-password-toggle">
						<?php

						$eye_visible_svg = '<?xml version="1.0" encoding="utf-8"?>
						<svg class="daextrebl-eye-visible" version="1.1" id="visible" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px"
							 viewBox="0 0 16 16" style="enable-background:new 0 0 16 16;" xml:space="preserve">
						<path class="daextrebl-eye-visible-elements" d="M8,11c-1.7,0-3-1.3-3-3s1.3-3,3-3s3,1.3,3,3S9.7,11,8,11z M8,6C6.9,6,6,6.9,6,8c0,1.1,0.9,2,2,2
							c1.1,0,2-0.9,2-2C10,6.9,9.1,6,8,6z"/>
						<path class="daextrebl-eye-visible-elements" d="M8,13c-3.2,0-6.1-1.9-7.3-4.8L0.6,8l0.1-0.2C1.9,4.9,4.8,3,8,3s6.1,1.9,7.3,4.8L15.4,8l-0.1,0.2
							C14.1,11.1,11.2,13,8,13z M1.7,8c1.2,2.4,3.6,4,6.3,4c2.7,0,5.2-1.6,6.3-4C13.2,5.6,10.7,4,8,4S2.8,5.6,1.7,8z"/>
						</svg>';

						$allowed_tags = array(
							'svg'   => array(
								'style'       => true,
								'version'     => true,
								'xmlns'       => true,
								'xmlns:xlink' => true,
								'class'       => true,
							),
							'style' => array(
								'type' => true,
							),
							'path'  => array(
								'd'     => true,
								'class' => true,
							),
							'rect'  => array(
								'x'         => true,
								'y'         => true,
								'transform' => true,
								'class'     => true,
								'width'     => true,
								'height'    => true,
							),
						);

						echo wp_kses( $eye_visible_svg, $allowed_tags );

						$eye_invisible_svg = '<?xml version="1.0" encoding="utf-8"?>
						<svg class="daextrebl-eye-invisible" version="1.1" id="invisible_00000032631936253525700070000014680941554054917271_"
							 xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 16 16"
							 style="enable-background:new 0 0 16 16;" xml:space="preserve">
						<path class="daextrebl-eye-invisible-elements" d="M6,7.9c0.1-1,0.9-1.8,1.9-1.9l0.9-0.9C8.5,5,8.3,5,8,5C6.3,5,5,6.3,5,8c0,0.3,0,0.5,0.1,0.8L6,7.9z"/>
						<path class="daextrebl-eye-invisible-elements" d="M10,8.1c-0.1,1-0.9,1.8-1.9,1.9l-0.9,0.9C7.5,11,7.7,11,8,11c1.7,0,3-1.3,3-3c0-0.3,0-0.5-0.1-0.8L10,8.1z"/>
						<path class="daextrebl-eye-invisible-elements" d="M2.8,11.1l0.7-0.7C2.8,9.7,2.1,8.9,1.7,8C2.8,5.6,5.3,4,8,4c0.6,0,1.1,0.1,1.7,0.2l0.8-0.8C9.7,3.1,8.9,3,8,3
							C4.8,3,1.9,4.9,0.7,7.8L0.6,8l0.1,0.2C1.2,9.3,1.9,10.3,2.8,11.1z"/>
						<path class="daextrebl-eye-invisible-elements" d="M13.2,4.9l-0.7,0.7c0.8,0.6,1.4,1.4,1.8,2.4c-1.2,2.4-3.6,4-6.3,4c-0.6,0-1.1-0.1-1.7-0.2l-0.8,0.8
							C6.3,12.9,7.1,13,8,13c3.2,0,6.1-1.9,7.3-4.8L15.4,8l-0.1-0.2C14.8,6.7,14.1,5.7,13.2,4.9z"/>
						<rect x="-2.6" y="7.5" transform="matrix(0.7071 -0.7071 0.7071 0.7071 -3.3137 8)" class="daextrebl-eye-invisible-elements" width="21.2" height="1"/>
						</svg>';

						$allowed_tags = array(
							'svg'  => array(
								'style'       => true,
								'version'     => true,
								'xmlns'       => true,
								'xmlns:xlink' => true,
								'class'       => true,
							),
							'path' => array(
								'd'     => true,
								'class' => true,
							),
							'rect' => array(
								'x'         => true,
								'y'         => true,
								'transform' => true,
								'class'     => true,
								'width'     => true,
								'height'    => true,
							),
						);

						echo wp_kses( $eye_invisible_svg, $allowed_tags );

						?>
					</div>
				</div>
				<div class="daextrebl-form-row">
					<button class="daextrebl-password-form-submit"><?php echo esc_html( stripslashes( $restriction_obj->output_button ) ); ?></button>
				</div>
				<div class="daextrebl-form-row">
					<div class="daextrebl-password-invalid"><?php echo esc_html( stripslashes( $restriction_obj->output_validation ) ); ?></div>
				</div>
			</div>

			<?php

			$form_html = ob_get_clean();

			// Return the HTML.
			return $this->generate_restricted_block_output( $restriction_obj, $form_html );

		}
	}

	/**
	 * Get the IP address of the user. If the retrieved IP address is not valid an empty string is returned.
	 *
	 * @return string
	 */
	public function get_ip_address() {

		$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null;

		if ( rest_is_ip_address( $ip_address ) ) {
			return $ip_address;
		} else {
			return '';
		}
	}

	/**
	 * Generate the complete output of the restricted block based on the provided $restriction_obj and $form_html.
	 *
	 * @param Object $restriction_obj The restriction object.
	 * @param string $form_html The HTML of the form.
	 *
	 * @return false|string
	 */
	public function generate_restricted_block_output( $restriction_obj, $form_html = '' ) {

		/**
		 * If the "Output Behavior" options is set to "0" then return an empty string to hide the block, otherwise
		 *  return the restricted block.
		 */
		if ( intval( $restriction_obj->output_behavior, 10 ) === 0 ) {

			return '';

		} else {

			ob_start();

			?>

			<?php if ( strlen( trim( $restriction_obj->output_image ) ) > 0 ) : ?>
				<img class="daextrebl-restricted-block-icon"
					src="<?php echo esc_url( stripslashes( $restriction_obj->output_image ) ); ?>">
			<?php endif; ?>
			<?php if ( strlen( trim( $restriction_obj->output_title ) ) > 0 ) : ?>
				<div class="daextrebl-restricted-block-title"><?php echo esc_html( stripslashes( $restriction_obj->output_title ) ); ?></div>
			<?php endif; ?>
			<?php if ( strlen( trim( $restriction_obj->output_description ) ) > 0 ) : ?>
				<div class="daextrebl-restricted-block-description"><?php echo esc_html( stripslashes( $restriction_obj->output_description ) ); ?></div>
			<?php endif; ?>

			<?php

			$html = '<div class="daextrebl-restricted-block-container">' . ob_get_clean() . $form_html . '</div>';

			// Return the HTML.
			return $html;

		}
	}

	/**
	 * Get the name of the type of restriction based on the provided ID.
	 *
	 * @param Int $restriction_type A numeric code indicating the type of restriction.
	 *
	 * @return string|void
	 */
	public function get_restriction_type_name( $restriction_type ) {

		switch ( $restriction_type ) {

			case 0:
				$name = __( 'Fixed', 'restricted-blocks');
				break;

			case 1:
				$name = __( 'Password', 'restricted-blocks');
				break;

			case 2:
				$name = __( 'Device', 'restricted-blocks');
				break;

			case 3:
				$name = __( 'Time Range', 'restricted-blocks');
				break;

			case 4:
				$name = __( 'Capability', 'restricted-blocks');
				break;

			case 5:
				$name = __( 'IP Address', 'restricted-blocks');
				break;

			case 6:
				$name = __( 'Cookie', 'restricted-blocks');
				break;

			case 7:
				$name = __( 'HTTP Header', 'restricted-blocks');
				break;

		}

		return $name;
	}

	/**
	 * Generated the output of the block based on the provided values.
	 *
	 * @param String $block_content The default content of the block.
	 * @param Bool   $display_block Whether to display or not the default content of the block.
	 * @param Object $restriction_obj The restriction object associated with the block.
	 *
	 * @return false|string
	 */
	public function generate_output( $block_content, $display_block, $restriction_obj ) {

		// Invert the result if the "Mode" option is set to "Exclude".
		if ( intval( $restriction_obj->mode, 10 ) === 1 ) {
			$display_block = ! $display_block;
		}

		// Return the original block content or the restricted block based on the value of $display_block.
		if ( $display_block ) {
			return $block_content;
		} else {
			return $this->generate_restricted_block_output( $restriction_obj );
		}
	}

	/**
	 * Echo the SVG icon specified by the $icon_name parameter.
	 *
	 * @param string $icon_name The name of the icon to echo.
	 *
	 * @return void
	 */
	public function echo_icon_svg( $icon_name ) {

		switch ( $icon_name ) {

			case 'file-06':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M14 2.26953V6.40007C14 6.96012 14 7.24015 14.109 7.45406C14.2049 7.64222 14.3578 7.7952 14.546 7.89108C14.7599 8.00007 15.0399 8.00007 15.6 8.00007H19.7305M16 13H8M16 17H8M10 9H8M14 2H8.8C7.11984 2 6.27976 2 5.63803 2.32698C5.07354 2.6146 4.6146 3.07354 4.32698 3.63803C4 4.27976 4 5.11984 4 6.8V17.2C4 18.8802 4 19.7202 4.32698 20.362C4.6146 20.9265 5.07354 21.3854 5.63803 21.673C6.27976 22 7.11984 22 8.8 22H15.2C16.8802 22 17.7202 22 18.362 21.673C18.9265 21.3854 19.3854 20.9265 19.673 20.362C20 19.7202 20 18.8802 20 17.2V8L14 2Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'check-done-02':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M16 8V5.2C16 4.0799 16 3.51984 15.782 3.09202C15.5903 2.71569 15.2843 2.40973 14.908 2.21799C14.4802 2 13.9201 2 12.8 2H5.2C4.0799 2 3.51984 2 3.09202 2.21799C2.71569 2.40973 2.40973 2.71569 2.21799 3.09202C2 3.51984 2 4.0799 2 5.2V12.8C2 13.9201 2 14.4802 2.21799 14.908C2.40973 15.2843 2.71569 15.5903 3.09202 15.782C3.51984 16 4.0799 16 5.2 16H8M12 15L14 17L18.5 12.5M11.2 22H18.8C19.9201 22 20.4802 22 20.908 21.782C21.2843 21.5903 21.5903 21.2843 21.782 20.908C22 20.4802 22 19.9201 22 18.8V11.2C22 10.0799 22 9.51984 21.782 9.09202C21.5903 8.71569 21.2843 8.40973 20.908 8.21799C20.4802 8 19.9201 8 18.8 8H11.2C10.0799 8 9.51984 8 9.09202 8.21799C8.71569 8.40973 8.40973 8.71569 8.21799 9.09202C8 9.51984 8 10.0799 8 11.2V18.8C8 19.9201 8 20.4802 8.21799 20.908C8.40973 21.2843 8.71569 21.5903 9.09202 21.782C9.51984 22 10.0799 22 11.2 22Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'edit-05':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M11 3.99998H6.8C5.11984 3.99998 4.27976 3.99998 3.63803 4.32696C3.07354 4.61458 2.6146 5.07353 2.32698 5.63801C2 6.27975 2 7.11983 2 8.79998V17.2C2 18.8801 2 19.7202 2.32698 20.362C2.6146 20.9264 3.07354 21.3854 3.63803 21.673C4.27976 22 5.11984 22 6.8 22H15.2C16.8802 22 17.7202 22 18.362 21.673C18.9265 21.3854 19.3854 20.9264 19.673 20.362C20 19.7202 20 18.8801 20 17.2V13M7.99997 16H9.67452C10.1637 16 10.4083 16 10.6385 15.9447C10.8425 15.8957 11.0376 15.8149 11.2166 15.7053C11.4184 15.5816 11.5914 15.4086 11.9373 15.0627L21.5 5.49998C22.3284 4.67156 22.3284 3.32841 21.5 2.49998C20.6716 1.67156 19.3284 1.67155 18.5 2.49998L8.93723 12.0627C8.59133 12.4086 8.41838 12.5816 8.29469 12.7834C8.18504 12.9624 8.10423 13.1574 8.05523 13.3615C7.99997 13.5917 7.99997 13.8363 7.99997 14.3255V16Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'shield-plus':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
							<path d="M12 14.4999V8.49987M9 11.4999H15M20 11.9999C20 16.9083 14.646 20.4783 12.698 21.6147C12.4766 21.7439 12.3659 21.8085 12.2097 21.842C12.0884 21.868 11.9116 21.868 11.7903 21.842C11.6341 21.8085 11.5234 21.7439 11.302 21.6147C9.35396 20.4783 4 16.9083 4 11.9999V7.21747C4 6.41796 4 6.0182 4.13076 5.67457C4.24627 5.37101 4.43398 5.10015 4.67766 4.8854C4.9535 4.64231 5.3278 4.50195 6.0764 4.22122L11.4382 2.21054C11.6461 2.13258 11.75 2.0936 11.857 2.07815C11.9518 2.06444 12.0482 2.06444 12.143 2.07815C12.25 2.0936 12.3539 2.13258 12.5618 2.21054L17.9236 4.22122C18.6722 4.50195 19.0465 4.64231 19.3223 4.8854C19.566 5.10015 19.7537 5.37101 19.8692 5.67457C20 6.0182 20 6.41796 20 7.21747V11.9999Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
							</svg>
							';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'shield-zap':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M13 7.49987L10 10.4999L14 12.4999L11 15.4999M20 11.9999C20 16.9083 14.646 20.4783 12.698 21.6147C12.4766 21.7439 12.3659 21.8085 12.2097 21.842C12.0884 21.868 11.9116 21.868 11.7903 21.842C11.6341 21.8085 11.5234 21.7439 11.302 21.6147C9.35396 20.4783 4 16.9083 4 11.9999V7.21747C4 6.41796 4 6.0182 4.13076 5.67457C4.24627 5.37101 4.43398 5.10015 4.67766 4.8854C4.9535 4.64231 5.3278 4.50195 6.0764 4.22122L11.4382 2.21054C11.6461 2.13258 11.75 2.0936 11.857 2.07815C11.9518 2.06444 12.0482 2.06444 12.143 2.07815C12.25 2.0936 12.3539 2.13258 12.5618 2.21054L17.9236 4.22122C18.6722 4.50195 19.0465 4.64231 19.3223 4.8854C19.566 5.10015 19.7537 5.37101 19.8692 5.67457C20 6.0182 20 6.41796 20 7.21747V11.9999Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'rows-01':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
<path d="M17.8 10C18.9201 10 19.4802 10 19.908 9.78201C20.2843 9.59027 20.5903 9.28431 20.782 8.90798C21 8.48016 21 7.92011 21 6.8V6.2C21 5.0799 21 4.51984 20.782 4.09202C20.5903 3.7157 20.2843 3.40973 19.908 3.21799C19.4802 3 18.9201 3 17.8 3L6.2 3C5.0799 3 4.51984 3 4.09202 3.21799C3.71569 3.40973 3.40973 3.71569 3.21799 4.09202C3 4.51984 3 5.07989 3 6.2L3 6.8C3 7.9201 3 8.48016 3.21799 8.90798C3.40973 9.28431 3.71569 9.59027 4.09202 9.78201C4.51984 10 5.07989 10 6.2 10L17.8 10Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
<path d="M17.8 21C18.9201 21 19.4802 21 19.908 20.782C20.2843 20.5903 20.5903 20.2843 20.782 19.908C21 19.4802 21 18.9201 21 17.8V17.2C21 16.0799 21 15.5198 20.782 15.092C20.5903 14.7157 20.2843 14.4097 19.908 14.218C19.4802 14 18.9201 14 17.8 14L6.2 14C5.0799 14 4.51984 14 4.09202 14.218C3.71569 14.4097 3.40973 14.7157 3.21799 15.092C3 15.5198 3 16.0799 3 17.2L3 17.8C3 18.9201 3 19.4802 3.21799 19.908C3.40973 20.2843 3.71569 20.5903 4.09202 20.782C4.51984 21 5.07989 21 6.2 21H17.8Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'rows-02':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
<path d="M3 12H21M7.8 3H16.2C17.8802 3 18.7202 3 19.362 3.32698C19.9265 3.6146 20.3854 4.07354 20.673 4.63803C21 5.27976 21 6.11984 21 7.8V16.2C21 17.8802 21 18.7202 20.673 19.362C20.3854 19.9265 19.9265 20.3854 19.362 20.673C18.7202 21 17.8802 21 16.2 21H7.8C6.11984 21 5.27976 21 4.63803 20.673C4.07354 20.3854 3.6146 19.9265 3.32698 19.362C3 18.7202 3 17.8802 3 16.2V7.8C3 6.11984 3 5.27976 3.32698 4.63803C3.6146 4.07354 4.07354 3.6146 4.63803 3.32698C5.27976 3 6.11984 3 7.8 3Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'divider':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
<path d="M3 12H3.01M7.5 12H7.51M16.5 12H16.51M12 12H12.01M21 12H21.01M21 21V20.2C21 19.0799 21 18.5198 20.782 18.092C20.5903 17.7157 20.2843 17.4097 19.908 17.218C19.4802 17 18.9201 17 17.8 17H6.2C5.0799 17 4.51984 17 4.09202 17.218C3.7157 17.4097 3.40973 17.7157 3.21799 18.092C3 18.5198 3 19.0799 3 20.2V21M21 3V3.8C21 4.9201 21 5.48016 20.782 5.90798C20.5903 6.28431 20.2843 6.59027 19.908 6.78201C19.4802 7 18.9201 7 17.8 7H6.2C5.0799 7 4.51984 7 4.09202 6.78201C3.71569 6.59027 3.40973 6.28431 3.21799 5.90798C3 5.48016 3 4.92011 3 3.8V3" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'rows-03':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
<path d="M3 9H21M3 15H21M7.8 3H16.2C17.8802 3 18.7202 3 19.362 3.32698C19.9265 3.6146 20.3854 4.07354 20.673 4.63803C21 5.27976 21 6.11984 21 7.8V16.2C21 17.8802 21 18.7202 20.673 19.362C20.3854 19.9265 19.9265 20.3854 19.362 20.673C18.7202 21 17.8802 21 16.2 21H7.8C6.11984 21 5.27976 21 4.63803 20.673C4.07354 20.3854 3.6146 19.9265 3.32698 19.362C3 18.7202 3 17.8802 3 16.2V7.8C3 6.11984 3 5.27976 3.32698 4.63803C3.6146 4.07354 4.07354 3.6146 4.63803 3.32698C5.27976 3 6.11984 3 7.8 3Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'list':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M21 12L9 12M21 6L9 6M21 18L9 18M5 12C5 12.5523 4.55228 13 4 13C3.44772 13 3 12.5523 3 12C3 11.4477 3.44772 11 4 11C4.55228 11 5 11.4477 5 12ZM5 6C5 6.55228 4.55228 7 4 7C3.44772 7 3 6.55228 3 6C3 5.44772 3.44772 5 4 5C4.55228 5 5 5.44772 5 6ZM5 18C5 18.5523 4.55228 19 4 19C3.44772 19 3 18.5523 3 18C3 17.4477 3.44772 17 4 17C4.55228 17 5 17.4477 5 18Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'tool-02':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M6 6L10.5 10.5M6 6H3L2 3L3 2L6 3V6ZM19.259 2.74101L16.6314 5.36863C16.2354 5.76465 16.0373 5.96265 15.9632 6.19098C15.8979 6.39183 15.8979 6.60817 15.9632 6.80902C16.0373 7.03735 16.2354 7.23535 16.6314 7.63137L16.8686 7.86863C17.2646 8.26465 17.4627 8.46265 17.691 8.53684C17.8918 8.6021 18.1082 8.6021 18.309 8.53684C18.5373 8.46265 18.7354 8.26465 19.1314 7.86863L21.5893 5.41072C21.854 6.05488 22 6.76039 22 7.5C22 10.5376 19.5376 13 16.5 13C16.1338 13 15.7759 12.9642 15.4298 12.8959C14.9436 12.8001 14.7005 12.7521 14.5532 12.7668C14.3965 12.7824 14.3193 12.8059 14.1805 12.8802C14.0499 12.9501 13.919 13.081 13.657 13.343L6.5 20.5C5.67157 21.3284 4.32843 21.3284 3.5 20.5C2.67157 19.6716 2.67157 18.3284 3.5 17.5L10.657 10.343C10.919 10.081 11.0499 9.95005 11.1198 9.81949C11.1941 9.68068 11.2176 9.60347 11.2332 9.44681C11.2479 9.29945 11.1999 9.05638 11.1041 8.57024C11.0358 8.22406 11 7.86621 11 7.5C11 4.46243 13.4624 2 16.5 2C17.5055 2 18.448 2.26982 19.259 2.74101ZM12.0001 14.9999L17.5 20.4999C18.3284 21.3283 19.6716 21.3283 20.5 20.4999C21.3284 19.6715 21.3284 18.3283 20.5 17.4999L15.9753 12.9753C15.655 12.945 15.3427 12.8872 15.0408 12.8043C14.6517 12.6975 14.2249 12.7751 13.9397 13.0603L12.0001 14.9999Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'code-browser':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M22 9H2M14 17.5L16.5 15L14 12.5M10 12.5L7.5 15L10 17.5M2 7.8L2 16.2C2 17.8802 2 18.7202 2.32698 19.362C2.6146 19.9265 3.07354 20.3854 3.63803 20.673C4.27976 21 5.11984 21 6.8 21H17.2C18.8802 21 19.7202 21 20.362 20.673C20.9265 20.3854 21.3854 19.9265 21.673 19.362C22 18.7202 22 17.8802 22 16.2V7.8C22 6.11984 22 5.27977 21.673 4.63803C21.3854 4.07354 20.9265 3.6146 20.362 3.32698C19.7202 3 18.8802 3 17.2 3L6.8 3C5.11984 3 4.27976 3 3.63803 3.32698C3.07354 3.6146 2.6146 4.07354 2.32698 4.63803C2 5.27976 2 6.11984 2 7.8Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'toggle-02-right':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M13.9995 16H6C3.79086 16 2 14.2091 2 12C2 9.79086 3.79086 8 6 8H13.9995M21.9995 12C21.9995 14.7614 19.7609 17 16.9995 17C14.2381 17 11.9995 14.7614 11.9995 12C11.9995 9.23858 14.2381 7 16.9995 7C19.7609 7 21.9995 9.23858 21.9995 12Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'palette':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M2 12C2 17.5228 6.47715 22 12 22C13.6569 22 15 20.6569 15 19V18.5C15 18.0356 15 17.8034 15.0257 17.6084C15.2029 16.2622 16.2622 15.2029 17.6084 15.0257C17.8034 15 18.0356 15 18.5 15H19C20.6569 15 22 13.6569 22 12C22 6.47715 17.5228 2 12 2C6.47715 2 2 6.47715 2 12Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					<path d="M7 13C7.55228 13 8 12.5523 8 12C8 11.4477 7.55228 11 7 11C6.44772 11 6 11.4477 6 12C6 12.5523 6.44772 13 7 13Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					<path d="M16 9C16.5523 9 17 8.55228 17 8C17 7.44772 16.5523 7 16 7C15.4477 7 15 7.44772 15 8C15 8.55228 15.4477 9 16 9Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					<path d="M10 8C10.5523 8 11 7.55228 11 7C11 6.44772 10.5523 6 10 6C9.44772 6 9 6.44772 9 7C9 7.55228 9.44772 8 10 8Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'book-open-01':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M12 21L11.8999 20.8499C11.2053 19.808 10.858 19.287 10.3991 18.9098C9.99286 18.5759 9.52476 18.3254 9.02161 18.1726C8.45325 18 7.82711 18 6.57482 18H5.2C4.07989 18 3.51984 18 3.09202 17.782C2.71569 17.5903 2.40973 17.2843 2.21799 16.908C2 16.4802 2 15.9201 2 14.8V6.2C2 5.07989 2 4.51984 2.21799 4.09202C2.40973 3.71569 2.71569 3.40973 3.09202 3.21799C3.51984 3 4.07989 3 5.2 3H5.6C7.84021 3 8.96031 3 9.81596 3.43597C10.5686 3.81947 11.1805 4.43139 11.564 5.18404C12 6.03968 12 7.15979 12 9.4M12 21V9.4M12 21L12.1001 20.8499C12.7947 19.808 13.142 19.287 13.6009 18.9098C14.0071 18.5759 14.4752 18.3254 14.9784 18.1726C15.5467 18 16.1729 18 17.4252 18H18.8C19.9201 18 20.4802 18 20.908 17.782C21.2843 17.5903 21.5903 17.2843 21.782 16.908C22 16.4802 22 15.9201 22 14.8V6.2C22 5.07989 22 4.51984 21.782 4.09202C21.5903 3.71569 21.2843 3.40973 20.908 3.21799C20.4802 3 19.9201 3 18.8 3H18.4C16.1598 3 15.0397 3 14.184 3.43597C13.4314 3.81947 12.8195 4.43139 12.436 5.18404C12 6.03968 12 7.15979 12 9.4" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'target-03':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M22 12H18M6 12H2M12 6V2M12 22V18M20 12C20 16.4183 16.4183 20 12 20C7.58172 20 4 16.4183 4 12C4 7.58172 7.58172 4 12 4C16.4183 4 20 7.58172 20 12ZM15 12C15 13.6569 13.6569 15 12 15C10.3431 15 9 13.6569 9 12C9 10.3431 10.3431 9 12 9C13.6569 9 15 10.3431 15 12Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'share-05':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M21 6H17.8C16.1198 6 15.2798 6 14.638 6.32698C14.0735 6.6146 13.6146 7.07354 13.327 7.63803C13 8.27976 13 9.11984 13 10.8V12M21 6L18 3M21 6L18 9M10 3H7.8C6.11984 3 5.27976 3 4.63803 3.32698C4.07354 3.6146 3.6146 4.07354 3.32698 4.63803C3 5.27976 3 6.11984 3 7.8V16.2C3 17.8802 3 18.7202 3.32698 19.362C3.6146 19.9265 4.07354 20.3854 4.63803 20.673C5.27976 21 6.11984 21 7.8 21H16.2C17.8802 21 18.7202 21 19.362 20.673C19.9265 20.3854 20.3854 19.9265 20.673 19.362C21 18.7202 21 17.8802 21 16.2V14" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'settings-01':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M12 15C13.6569 15 15 13.6569 15 12C15 10.3431 13.6569 9 12 9C10.3431 9 9 10.3431 9 12C9 13.6569 10.3431 15 12 15Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				<path d="M18.7273 14.7273C18.6063 15.0015 18.5702 15.3056 18.6236 15.6005C18.6771 15.8954 18.8177 16.1676 19.0273 16.3818L19.0818 16.4364C19.2509 16.6052 19.385 16.8057 19.4765 17.0265C19.568 17.2472 19.6151 17.4838 19.6151 17.7227C19.6151 17.9617 19.568 18.1983 19.4765 18.419C19.385 18.6397 19.2509 18.8402 19.0818 19.0091C18.913 19.1781 18.7124 19.3122 18.4917 19.4037C18.271 19.4952 18.0344 19.5423 17.7955 19.5423C17.5565 19.5423 17.3199 19.4952 17.0992 19.4037C16.8785 19.3122 16.678 19.1781 16.5091 19.0091L16.4545 18.9545C16.2403 18.745 15.9682 18.6044 15.6733 18.5509C15.3784 18.4974 15.0742 18.5335 14.8 18.6545C14.5311 18.7698 14.3018 18.9611 14.1403 19.205C13.9788 19.4489 13.8921 19.7347 13.8909 20.0273V20.1818C13.8909 20.664 13.6994 21.1265 13.3584 21.4675C13.0174 21.8084 12.5549 22 12.0727 22C11.5905 22 11.1281 21.8084 10.7871 21.4675C10.4461 21.1265 10.2545 20.664 10.2545 20.1818V20.1C10.2475 19.7991 10.1501 19.5073 9.97501 19.2625C9.79991 19.0176 9.55521 18.8312 9.27273 18.7273C8.99853 18.6063 8.69437 18.5702 8.39947 18.6236C8.10456 18.6771 7.83244 18.8177 7.61818 19.0273L7.56364 19.0818C7.39478 19.2509 7.19425 19.385 6.97353 19.4765C6.7528 19.568 6.51621 19.6151 6.27727 19.6151C6.03834 19.6151 5.80174 19.568 5.58102 19.4765C5.36029 19.385 5.15977 19.2509 4.99091 19.0818C4.82186 18.913 4.68775 18.7124 4.59626 18.4917C4.50476 18.271 4.45766 18.0344 4.45766 17.7955C4.45766 17.5565 4.50476 17.3199 4.59626 17.0992C4.68775 16.8785 4.82186 16.678 4.99091 16.5091L5.04545 16.4545C5.25503 16.2403 5.39562 15.9682 5.4491 15.6733C5.50257 15.3784 5.46647 15.0742 5.34545 14.8C5.23022 14.5311 5.03887 14.3018 4.79497 14.1403C4.55107 13.9788 4.26526 13.8921 3.97273 13.8909H3.81818C3.33597 13.8909 2.87351 13.6994 2.53253 13.3584C2.19156 13.0174 2 12.5549 2 12.0727C2 11.5905 2.19156 11.1281 2.53253 10.7871C2.87351 10.4461 3.33597 10.2545 3.81818 10.2545H3.9C4.2009 10.2475 4.49273 10.1501 4.73754 9.97501C4.98236 9.79991 5.16883 9.55521 5.27273 9.27273C5.39374 8.99853 5.42984 8.69437 5.37637 8.39947C5.3229 8.10456 5.18231 7.83244 4.97273 7.61818L4.91818 7.56364C4.74913 7.39478 4.61503 7.19425 4.52353 6.97353C4.43203 6.7528 4.38493 6.51621 4.38493 6.27727C4.38493 6.03834 4.43203 5.80174 4.52353 5.58102C4.61503 5.36029 4.74913 5.15977 4.91818 4.99091C5.08704 4.82186 5.28757 4.68775 5.50829 4.59626C5.72901 4.50476 5.96561 4.45766 6.20455 4.45766C6.44348 4.45766 6.68008 4.50476 6.9008 4.59626C7.12152 4.68775 7.32205 4.82186 7.49091 4.99091L7.54545 5.04545C7.75971 5.25503 8.03183 5.39562 8.32674 5.4491C8.62164 5.50257 8.9258 5.46647 9.2 5.34545H9.27273C9.54161 5.23022 9.77093 5.03887 9.93245 4.79497C10.094 4.55107 10.1807 4.26526 10.1818 3.97273V3.81818C10.1818 3.33597 10.3734 2.87351 10.7144 2.53253C11.0553 2.19156 11.5178 2 12 2C12.4822 2 12.9447 2.19156 13.2856 2.53253C13.6266 2.87351 13.8182 3.33597 13.8182 3.81818V3.9C13.8193 4.19253 13.906 4.47834 14.0676 4.72224C14.2291 4.96614 14.4584 5.15749 14.7273 5.27273C15.0015 5.39374 15.3056 5.42984 15.6005 5.37637C15.8954 5.3229 16.1676 5.18231 16.3818 4.97273L16.4364 4.91818C16.6052 4.74913 16.8057 4.61503 17.0265 4.52353C17.2472 4.43203 17.4838 4.38493 17.7227 4.38493C17.9617 4.38493 18.1983 4.43203 18.419 4.52353C18.6397 4.61503 18.8402 4.74913 19.0091 4.91818C19.1781 5.08704 19.3122 5.28757 19.4037 5.50829C19.4952 5.72901 19.5423 5.96561 19.5423 6.20455C19.5423 6.44348 19.4952 6.68008 19.4037 6.9008C19.3122 7.12152 19.1781 7.32205 19.0091 7.49091L18.9545 7.54545C18.745 7.75971 18.6044 8.03183 18.5509 8.32674C18.4974 8.62164 18.5335 8.9258 18.6545 9.2V9.27273C18.7698 9.54161 18.9611 9.77093 19.205 9.93245C19.4489 10.094 19.7347 10.1807 20.0273 10.1818H20.1818C20.664 10.1818 21.1265 10.3734 21.4675 10.7144C21.8084 11.0553 22 11.5178 22 12C22 12.4822 21.8084 12.9447 21.4675 13.2856C21.1265 13.6266 20.664 13.8182 20.1818 13.8182H20.1C19.8075 13.8193 19.5217 13.906 19.2778 14.0676C19.0339 14.2291 18.8425 14.4584 18.7273 14.7273Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'settings-02':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M9.3951 19.3711L9.97955 20.6856C10.1533 21.0768 10.4368 21.4093 10.7958 21.6426C11.1547 21.8759 11.5737 22.0001 12.0018 22C12.4299 22.0001 12.8488 21.8759 13.2078 21.6426C13.5667 21.4093 13.8503 21.0768 14.024 20.6856L14.6084 19.3711C14.8165 18.9047 15.1664 18.5159 15.6084 18.26C16.0532 18.0034 16.5678 17.8941 17.0784 17.9478L18.5084 18.1C18.9341 18.145 19.3637 18.0656 19.7451 17.8713C20.1265 17.6771 20.4434 17.3763 20.6573 17.0056C20.8715 16.635 20.9735 16.2103 20.9511 15.7829C20.9286 15.3555 20.7825 14.9438 20.5307 14.5978L19.684 13.4344C19.3825 13.0171 19.2214 12.5148 19.224 12C19.2239 11.4866 19.3865 10.9864 19.6884 10.5711L20.5351 9.40778C20.787 9.06175 20.933 8.65007 20.9555 8.22267C20.978 7.79528 20.8759 7.37054 20.6618 7C20.4479 6.62923 20.131 6.32849 19.7496 6.13423C19.3681 5.93997 18.9386 5.86053 18.5129 5.90556L17.0829 6.05778C16.5722 6.11141 16.0577 6.00212 15.6129 5.74556C15.17 5.48825 14.82 5.09736 14.6129 4.62889L14.024 3.31444C13.8503 2.92317 13.5667 2.59072 13.2078 2.3574C12.8488 2.12408 12.4299 1.99993 12.0018 2C11.5737 1.99993 11.1547 2.12408 10.7958 2.3574C10.4368 2.59072 10.1533 2.92317 9.97955 3.31444L9.3951 4.62889C9.18803 5.09736 8.83798 5.48825 8.3951 5.74556C7.95032 6.00212 7.43577 6.11141 6.9251 6.05778L5.49066 5.90556C5.06499 5.86053 4.6354 5.93997 4.25397 6.13423C3.87255 6.32849 3.55567 6.62923 3.34177 7C3.12759 7.37054 3.02555 7.79528 3.04804 8.22267C3.07052 8.65007 3.21656 9.06175 3.46844 9.40778L4.3151 10.5711C4.61704 10.9864 4.77964 11.4866 4.77955 12C4.77964 12.5134 4.61704 13.0137 4.3151 13.4289L3.46844 14.5922C3.21656 14.9382 3.07052 15.3499 3.04804 15.7773C3.02555 16.2047 3.12759 16.6295 3.34177 17C3.55589 17.3706 3.8728 17.6712 4.25417 17.8654C4.63554 18.0596 5.06502 18.1392 5.49066 18.0944L6.92066 17.9422C7.43133 17.8886 7.94587 17.9979 8.39066 18.2544C8.83519 18.511 9.18687 18.902 9.3951 19.3711Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				<path d="M12 15C13.6568 15 15 13.6569 15 12C15 10.3431 13.6568 9 12 9C10.3431 9 8.99998 10.3431 8.99998 12C8.99998 13.6569 10.3431 15 12 15Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'file-code-01':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M14 2.26953V6.40007C14 6.96012 14 7.24015 14.109 7.45406C14.2049 7.64222 14.3578 7.7952 14.546 7.89108C14.7599 8.00007 15.0399 8.00007 15.6 8.00007H19.7305M14 17.5L16.5 15L14 12.5M10 12.5L7.5 15L10 17.5M20 9.98822V17.2C20 18.8802 20 19.7202 19.673 20.362C19.3854 20.9265 18.9265 21.3854 18.362 21.673C17.7202 22 16.8802 22 15.2 22H8.8C7.11984 22 6.27976 22 5.63803 21.673C5.07354 21.3854 4.6146 20.9265 4.32698 20.362C4 19.7202 4 18.8802 4 17.2V6.8C4 5.11984 4 4.27976 4.32698 3.63803C4.6146 3.07354 5.07354 2.6146 5.63803 2.32698C6.27976 2 7.11984 2 8.8 2H12.0118C12.7455 2 13.1124 2 13.4577 2.08289C13.7638 2.15638 14.0564 2.27759 14.3249 2.44208C14.6276 2.6276 14.887 2.88703 15.4059 3.40589L18.5941 6.59411C19.113 7.11297 19.3724 7.3724 19.5579 7.67515C19.7224 7.94356 19.8436 8.2362 19.9171 8.5423C20 8.88757 20 9.25445 20 9.98822Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'file-code-02':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
<path d="M5 18.5C5 18.9644 5 19.1966 5.02567 19.3916C5.2029 20.7378 6.26222 21.7971 7.60842 21.9743C7.80337 22 8.03558 22 8.5 22H16.2C17.8802 22 18.7202 22 19.362 21.673C19.9265 21.3854 20.3854 20.9265 20.673 20.362C21 19.7202 21 18.8802 21 17.2V9.98822C21 9.25445 21 8.88757 20.9171 8.5423C20.8436 8.2362 20.7224 7.94356 20.5579 7.67515C20.3724 7.3724 20.113 7.11296 19.5941 6.59411L16.4059 3.40589C15.887 2.88703 15.6276 2.6276 15.3249 2.44208C15.0564 2.27759 14.7638 2.15638 14.4577 2.08289C14.1124 2 13.7455 2 13.0118 2H8.5C8.03558 2 7.80337 2 7.60842 2.02567C6.26222 2.2029 5.2029 3.26222 5.02567 4.60842C5 4.80337 5 5.03558 5 5.5M9 14.5L11.5 12L9 9.5M5 9.5L2.5 12L5 14.5" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'trash-01':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M16 6V5.2C16 4.0799 16 3.51984 15.782 3.09202C15.5903 2.71569 15.2843 2.40973 14.908 2.21799C14.4802 2 13.9201 2 12.8 2H11.2C10.0799 2 9.51984 2 9.09202 2.21799C8.71569 2.40973 8.40973 2.71569 8.21799 3.09202C8 3.51984 8 4.0799 8 5.2V6M10 11.5V16.5M14 11.5V16.5M3 6H21M19 6V17.2C19 18.8802 19 19.7202 18.673 20.362C18.3854 20.9265 17.9265 21.3854 17.362 21.673C16.7202 22 15.8802 22 14.2 22H9.8C8.11984 22 7.27976 22 6.63803 21.673C6.07354 21.3854 5.6146 20.9265 5.32698 20.362C5 19.7202 5 18.8802 5 17.2V6" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'trash-03':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M9 3H15M3 6H21M19 6L18.2987 16.5193C18.1935 18.0975 18.1409 18.8867 17.8 19.485C17.4999 20.0118 17.0472 20.4353 16.5017 20.6997C15.882 21 15.0911 21 13.5093 21H10.4907C8.90891 21 8.11803 21 7.49834 20.6997C6.95276 20.4353 6.50009 20.0118 6.19998 19.485C5.85911 18.8867 5.8065 18.0975 5.70129 16.5193L5 6M10 10.5V15.5M14 10.5V15.5" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'grid-01':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M8.4 3H4.6C4.03995 3 3.75992 3 3.54601 3.10899C3.35785 3.20487 3.20487 3.35785 3.10899 3.54601C3 3.75992 3 4.03995 3 4.6V8.4C3 8.96005 3 9.24008 3.10899 9.45399C3.20487 9.64215 3.35785 9.79513 3.54601 9.89101C3.75992 10 4.03995 10 4.6 10H8.4C8.96005 10 9.24008 10 9.45399 9.89101C9.64215 9.79513 9.79513 9.64215 9.89101 9.45399C10 9.24008 10 8.96005 10 8.4V4.6C10 4.03995 10 3.75992 9.89101 3.54601C9.79513 3.35785 9.64215 3.20487 9.45399 3.10899C9.24008 3 8.96005 3 8.4 3Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				<path d="M19.4 3H15.6C15.0399 3 14.7599 3 14.546 3.10899C14.3578 3.20487 14.2049 3.35785 14.109 3.54601C14 3.75992 14 4.03995 14 4.6V8.4C14 8.96005 14 9.24008 14.109 9.45399C14.2049 9.64215 14.3578 9.79513 14.546 9.89101C14.7599 10 15.0399 10 15.6 10H19.4C19.9601 10 20.2401 10 20.454 9.89101C20.6422 9.79513 20.7951 9.64215 20.891 9.45399C21 9.24008 21 8.96005 21 8.4V4.6C21 4.03995 21 3.75992 20.891 3.54601C20.7951 3.35785 20.6422 3.20487 20.454 3.10899C20.2401 3 19.9601 3 19.4 3Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				<path d="M19.4 14H15.6C15.0399 14 14.7599 14 14.546 14.109C14.3578 14.2049 14.2049 14.3578 14.109 14.546C14 14.7599 14 15.0399 14 15.6V19.4C14 19.9601 14 20.2401 14.109 20.454C14.2049 20.6422 14.3578 20.7951 14.546 20.891C14.7599 21 15.0399 21 15.6 21H19.4C19.9601 21 20.2401 21 20.454 20.891C20.6422 20.7951 20.7951 20.6422 20.891 20.454C21 20.2401 21 19.9601 21 19.4V15.6C21 15.0399 21 14.7599 20.891 14.546C20.7951 14.3578 20.6422 14.2049 20.454 14.109C20.2401 14 19.9601 14 19.4 14Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				<path d="M8.4 14H4.6C4.03995 14 3.75992 14 3.54601 14.109C3.35785 14.2049 3.20487 14.3578 3.10899 14.546C3 14.7599 3 15.0399 3 15.6V19.4C3 19.9601 3 20.2401 3.10899 20.454C3.20487 20.6422 3.35785 20.7951 3.54601 20.891C3.75992 21 4.03995 21 4.6 21H8.4C8.96005 21 9.24008 21 9.45399 20.891C9.64215 20.7951 9.79513 20.6422 9.89101 20.454C10 20.2401 10 19.9601 10 19.4V15.6C10 15.0399 10 14.7599 9.89101 14.546C9.79513 14.3578 9.64215 14.2049 9.45399 14.109C9.24008 14 8.96005 14 8.4 14Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'chevron-up':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M18 15L12 9L6 15" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'chevron-down':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M6 9L12 15L18 9" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'chevron-left':
				$xml = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M15 18L9 12L15 6" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'chevron-left-double':
				$xml = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M18 17L13 12L18 7M11 17L6 12L11 7" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'chevron-right':
				$xml = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M9 18L15 12L9 6" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'chevron-right-double':
				$xml = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M6 17L11 12L6 7M13 17L18 12L13 7" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'arrow-up-right':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M7 17L17 7M17 7H7M17 7V17" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'plus':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M12 5V19M5 12H19" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'check-circle-broken':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M22 11.0857V12.0057C21.9988 14.1621 21.3005 16.2604 20.0093 17.9875C18.7182 19.7147 16.9033 20.9782 14.8354 21.5896C12.7674 22.201 10.5573 22.1276 8.53447 21.3803C6.51168 20.633 4.78465 19.2518 3.61096 17.4428C2.43727 15.6338 1.87979 13.4938 2.02168 11.342C2.16356 9.19029 2.99721 7.14205 4.39828 5.5028C5.79935 3.86354 7.69279 2.72111 9.79619 2.24587C11.8996 1.77063 14.1003 1.98806 16.07 2.86572M22 4L12 14.01L9 11.01" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'log-in-04':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M12 8L16 12M16 12L12 16M16 12H3M3.33782 7C5.06687 4.01099 8.29859 2 12 2C17.5228 2 22 6.47715 22 12C22 17.5228 17.5228 22 12 22C8.29859 22 5.06687 19.989 3.33782 17" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'log-out-04':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M18 8L22 12M22 12L18 16M22 12H9M15 4.20404C13.7252 3.43827 12.2452 3 10.6667 3C5.8802 3 2 7.02944 2 12C2 16.9706 5.8802 21 10.6667 21C12.2452 21 13.7252 20.5617 15 19.796" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'clipboard-icon-svg':
				$xml = '<?xml version="1.0" encoding="utf-8"?>
				<svg version="1.1" id="Layer_3" xmlns="http://www.w3.org/2000/svg" x="0px" y="0px"
					 viewBox="0 0 20 20" style="enable-background:new 0 0 20 20;" xml:space="preserve">
				<path d="M14,18H8c-1.1,0-2-0.9-2-2V7c0-1.1,0.9-2,2-2h6c1.1,0,2,0.9,2,2v9C16,17.1,15.1,18,14,18z M8,7v9h6V7H8z"/>
				<path d="M5,4h6V2H5C3.9,2,3,2.9,3,4v9h2V4z"/>
				</svg>';

				$allowed_html = array(
					'svg'  => array(
						'version' => array(),
						'id'      => array(),
						'xmlns'   => array(),
						'x'       => array(),
						'y'       => array(),
						'viewbox' => array(),
						'style'   => array(),
					),
					'path' => array(
						'd' => array(),
					),
				);

				break;

			case 'x':
				$xml = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M17 7L7 17M7 7L17 17" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'version' => array(),
						'id'      => array(),
						'xmlns'   => array(),
						'x'       => array(),
						'y'       => array(),
						'viewbox' => array(),
						'style'   => array(),
					),
					'path' => array(
						'd' => array(),
					),
				);

				break;

			case 'diamond-01':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M2.49954 9H21.4995M9.99954 3L7.99954 9L11.9995 20.5L15.9995 9L13.9995 3M12.6141 20.2625L21.5727 9.51215C21.7246 9.32995 21.8005 9.23885 21.8295 9.13717C21.8551 9.04751 21.8551 8.95249 21.8295 8.86283C21.8005 8.76114 21.7246 8.67005 21.5727 8.48785L17.2394 3.28785C17.1512 3.18204 17.1072 3.12914 17.0531 3.09111C17.0052 3.05741 16.9518 3.03238 16.8953 3.01717C16.8314 3 16.7626 3 16.6248 3H7.37424C7.2365 3 7.16764 3 7.10382 3.01717C7.04728 3.03238 6.99385 3.05741 6.94596 3.09111C6.89192 3.12914 6.84783 3.18204 6.75966 3.28785L2.42633 8.48785C2.2745 8.67004 2.19858 8.76114 2.16957 8.86283C2.144 8.95249 2.144 9.04751 2.16957 9.13716C2.19858 9.23885 2.2745 9.32995 2.42633 9.51215L11.385 20.2625C11.596 20.5158 11.7015 20.6424 11.8279 20.6886C11.9387 20.7291 12.0603 20.7291 12.1712 20.6886C12.2975 20.6424 12.4031 20.5158 12.6141 20.2625Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'eye':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M2.42012 12.7132C2.28394 12.4975 2.21584 12.3897 2.17772 12.2234C2.14909 12.0985 2.14909 11.9015 2.17772 11.7766C2.21584 11.6103 2.28394 11.5025 2.42012 11.2868C3.54553 9.50484 6.8954 5 12.0004 5C17.1054 5 20.4553 9.50484 21.5807 11.2868C21.7169 11.5025 21.785 11.6103 21.8231 11.7766C21.8517 11.9015 21.8517 12.0985 21.8231 12.2234C21.785 12.3897 21.7169 12.4975 21.5807 12.7132C20.4553 14.4952 17.1054 19 12.0004 19C6.8954 19 3.54553 14.4952 2.42012 12.7132Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				<path d="M12.0004 15C13.6573 15 15.0004 13.6569 15.0004 12C15.0004 10.3431 13.6573 9 12.0004 9C10.3435 9 9.0004 10.3431 9.0004 12C9.0004 13.6569 10.3435 15 12.0004 15Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			case 'key-01':
				$xml = '<svg class="untitled-ui-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M17 8.99994C17 8.48812 16.8047 7.9763 16.4142 7.58579C16.0237 7.19526 15.5118 7 15 7M15 15C18.3137 15 21 12.3137 21 9C21 5.68629 18.3137 3 15 3C11.6863 3 9 5.68629 9 9C9 9.27368 9.01832 9.54308 9.05381 9.80704C9.11218 10.2412 9.14136 10.4583 9.12172 10.5956C9.10125 10.7387 9.0752 10.8157 9.00469 10.9419C8.937 11.063 8.81771 11.1823 8.57913 11.4209L3.46863 16.5314C3.29568 16.7043 3.2092 16.7908 3.14736 16.8917C3.09253 16.9812 3.05213 17.0787 3.02763 17.1808C3 17.2959 3 17.4182 3 17.6627V19.4C3 19.9601 3 20.2401 3.10899 20.454C3.20487 20.6422 3.35785 20.7951 3.54601 20.891C3.75992 21 4.03995 21 4.6 21H7V19H9V17H11L12.5791 15.4209C12.8177 15.1823 12.937 15.063 13.0581 14.9953C13.1843 14.9248 13.2613 14.8987 13.4044 14.8783C13.5417 14.8586 13.7588 14.8878 14.193 14.9462C14.4569 14.9817 14.7263 15 15 15Z" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
				';

				$allowed_html = array(
					'svg'  => array(
						'class'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewbox' => array(),
						'fill'    => array(),
						'xmlns'   => array(),
					),
					'path' => array(
						'd'               => array(),
						'stroke'          => array(),
						'stroke-width'    => array(),
						'stroke-linecap'  => array(),
						'stroke-linejoin' => array(),
					),
				);

				break;

			default:
				$xml = '';

				break;

		}

		echo wp_kses( $xml, $allowed_html );
	}

	/**
	 * Display the dismissible notices stored in the "daim_dismissible_notice_a" option.
	 *
	 * Note that the dismissible notice will be displayed only once to the user.
	 *
	 * The dismissable notice is first displayed (only to the same user with which has been generated) and then it is
	 * removed from the "daim_dismissible_notice_a" option.
	 *
	 * @return void
	 */
	public function display_dismissible_notices() {

		$dismissible_notice_a = get_option( 'daim_dismissible_notice_a' );

		// Iterate over the dismissible notices with the user id of the same user.
		if ( is_array( $dismissible_notice_a ) ) {
			foreach ( $dismissible_notice_a as $key => $dismissible_notice ) {

				// If the user id of the dismissible notice is the same as the current user id, display the message.
				if ( get_current_user_id() === $dismissible_notice['user_id'] ) {

					$message = $dismissible_notice['message'];
					$class   = $dismissible_notice['class'];

					?>
					<div class="<?php echo esc_attr( $class ); ?> notice">
						<p><?php echo esc_html( $message ); ?></p>
						<div class="notice-dismiss-button"><?php $this->echo_icon_svg( 'x' ); ?></div>
					</div>

					<?php

					// Remove the echoed dismissible notice from the "daim_dismissible_notice_a" WordPress option.
					unset( $dismissible_notice_a[ $key ] );

					update_option( 'daim_dismissible_notice_a', $dismissible_notice_a );

				}
			}
		}
	}

	/**
	 * Save a dismissible notice in the "daim_dismissible_notice_a" WordPress.
	 *
	 * @param string $message The message of the dismissible notice.
	 * @param string $element_class The class of the dismissible notice.
	 *
	 * @return void
	 */
	public function save_dismissible_notice( $message, $element_class ) {

		$dismissible_notice = array(
			'user_id' => get_current_user_id(),
			'message' => $message,
			'class'   => $element_class,
		);

		// Get the current option value.
		$dismissible_notice_a = get_option( 'daim_dismissible_notice_a' );

		// If the option is not an array, initialize it as an array.
		if ( ! is_array( $dismissible_notice_a ) ) {
			$dismissible_notice_a = array();
		}

		// Add the dismissible notice to the array.
		$dismissible_notice_a[] = $dismissible_notice;

		// Save the dismissible notice in the "daim_dismissible_notice_a" WordPress option.
		update_option( 'daim_dismissible_notice_a', $dismissible_notice_a );
	}

	/**
	 * Returns an array with the data used by React to initialize the options.
	 *
	 * @return array[]
	 */
	public function menu_options_configuration() {

		$configuration = array(
			array(
				'title'       => __( 'Style', 'restricted-blocks'),
				'description' => __( 'Set typography, colors, and spacing options.', 'restricted-blocks'),
				'cards'       => array(
					array(
						'title'   => __( 'Typography', 'restricted-blocks'),
						'options' => array(
							array(
								'name'    => 'daextrebl_font_family',
								'label'   => __( 'Font Family', 'restricted-blocks'),
								'type'    => 'text',
								'tooltip' => __(
									'The font family used in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Enter the font family used in the restricted block.', 'restricted-blocks'),
							),
						),
					),
					array(
						'title'   => __( 'Colors', 'restricted-blocks'),
						'options' => array(
							array(
								'name'    => 'daextrebl_container_background_color',
								'label'   => __( 'Container Background Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the background color of the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the background color of the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_title_font_color',
								'label'   => __( 'Title Font Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the font color of the restricted block title.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the font color of the restricted block title.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_description_font_color',
								'label'   => __( 'Description Font Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the font color of the restricted block description.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the font color of the restricted block description.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_validation_message_background_color',
								'label'   => __( 'Validation Message Background Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the background color of the restricted block validation message.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the background color of the restricted block validation message.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_validation_message_font_color',
								'label'   => __( 'Validation Message Font Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the font color of the restricted block validation message.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the font color of the restricted block validation message.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_controls_label_color',
								'label'   => __( 'Controls Label Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the font color of the labels displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the font color of the labels displayed in the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_borders_color',
								'label'   => __( 'Borders Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the color of the borders displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the color of the borders displayed in the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_buttons_background_color',
								'label'   => __( 'Buttons Background Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the background color of the button displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the background color of the button displayed in the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_buttons_font_color',
								'label'   => __( 'Buttons Font Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the font color of the button displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the font color of the button displayed in the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_controls_background_color',
								'label'   => __( 'Controls Background Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the background color of the controls displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the background color of the controls displayed in the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_controls_font_color',
								'label'   => __( 'Controls Font Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the font color of the controls displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the font color of the controls displayed in the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_controls_highlight_color',
								'label'   => __( 'Controls Highlight Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the highlight color used in the controls displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the highlight color used in the controls displayed in the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_controls_scrollbar_color',
								'label'   => __( 'Controls Scrollbar Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the scrollbar color used in the controls displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the scrollbar color used in the controls displayed in the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_controls_scrollbar_selection_color',
								'label'   => __( 'Controls Scrollbar Selection Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the scrollbar selection color used in the controls displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the scrollbar selection color used in the controls displayed in the restricted block.', 'restricted-blocks'),
							),
							array(
								'name'    => 'daextrebl_icons_color',
								'label'   => __( 'Icons Color', 'restricted-blocks'),
								'type'    => 'color-picker',
								'tooltip' => __(
									'This option determines the color of the icons displayed in the restricted block.',
									'restricted-blocks'
								),
								'help'    => __( 'Select the color of the icons displayed in the restricted block.', 'restricted-blocks'),
							),
						),
					),
					array(
						'title'   => __( 'Spacing', 'restricted-blocks'),
						'options' => array(
							array(
								'name'      => 'daextrebl_margin_top',
								'label'     => __( 'Margin Top', 'restricted-blocks'),
								'type'      => 'range',
								'tooltip'   => __(
									'This option determines the top margin of the restricted block.',
									'restricted-blocks'
								),
								'help'      => __( 'Set the top margin of the restricted block.', 'restricted-blocks'),
								'rangeMin'  => 0,
								'rangeMax'  => 400,
								'rangeStep' => 1,
							),
							array(
								'name'      => 'daextrebl_margin_bottom',
								'label'     => __( 'Margin Bottom', 'restricted-blocks'),
								'type'      => 'range',
								'tooltip'   => __(
									'This option determines the bottom margin of the restricted block.',
									'restricted-blocks'
								),
								'help'      => __( 'Set the bottom margin of the restricted block.', 'restricted-blocks'),
								'rangeMin'  => 0,
								'rangeMax'  => 400,
								'rangeStep' => 1,
							),
						),
					),
				),
			),
			array(
				'title'       => __( 'Advanced', 'restricted-blocks'),
				'description' => __( 'Manage advanced plugin settings.', 'restricted-blocks'),
				'cards'       => array(
					array(
						'title'   => __( 'General', 'restricted-blocks'),
						'options' => array(
							array(
								'name'    => 'daextrebl_google_font_url',
								'label'   => __( 'Google Font URL', 'restricted-blocks'),
								'type'    => 'text',
								'tooltip' => __(
									'The URL provided in the "Embed Code" section of the Google Fonts site.',
									'restricted-blocks'
								),
								'help'    => __( 'Load a font from Google Fonts on the front end of your site by entering the embed code URL.', 'restricted-blocks'),
							),
							array(
								'name'      => 'daextrebl_responsive_breakpoint',
								'label'     => __( 'Responsive Breakpoint', 'restricted-blocks'),
								'type'      => 'range',
								'tooltip'   => __(
									'When the browser viewport width goes below this value, the plugin will use the mobile version of the restricted block.',
									'restricted-blocks'
								),
								'help'      => __( 'Set the responsive breakpoint used to enable the mobile version of the restricted block.', 'restricted-blocks'),
								'rangeMin'  => 0,
								'rangeMax'  => 3840,
								'rangeStep' => 1,
							),
							array(
								'name'          => 'daextrebl_cookie_expiration',
								'label'         => __( 'Cookie Expiration', 'restricted-blocks'),
								'type'          => 'select',
								'tooltip'       => __(
									'The amount of time the cookies used to save the state of the restrictions of type "Password" and "Age" should be stored.',
									'restricted-blocks'
								),
								'help'          => __( 'Select the amount of time the cookies used to save the state of the restrictions of type "Password" and "Age" should be stored.', 'restricted-blocks'),
								'selectOptions' => array(
									array(
										'value' => '0',
										'text'  => __( 'Unlimited', 'restricted-blocks'),
									),
									array(
										'value' => '1',
										'text'  => __( 'One Hour', 'restricted-blocks'),
									),
									array(
										'value' => '2',
										'text'  => __( 'One Day', 'restricted-blocks'),
									),
									array(
										'value' => '3',
										'text'  => __( 'One Week', 'restricted-blocks'),
									),
									array(
										'value' => '4',
										'text'  => __( 'One Month', 'restricted-blocks'),
									),
									array(
										'value' => '5',
										'text'  => __( 'Three Months', 'restricted-blocks'),
									),
									array(
										'value' => '6',
										'text'  => __( 'Six Months', 'restricted-blocks'),
									),
									array(
										'value' => '7',
										'text'  => __( 'One Year', 'restricted-blocks'),
									),
								),
							),
						),
					),
				),
			),
		);

		return $configuration;
	}

	/**
	 * Generate the custom.css file based on the values of the options and write them down in the custom.css file.
	 *
	 * @return void
	 */
	public function write_custom_css() {

		// Turn on output buffering.
		ob_start();

		// Font family.
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- htmlspecialchars() with the ENT_COMPAT option has been used on purpose as an alternative to the built-in WordPress escaping function to allow single quotes for font families composed of multiple words. E.g. 'Open Sans', sans-serif
		echo '.daextrebl-restricted-block-container,
        .daextrebl-restricted-block-container *,
        .select2-container,
        .select2-container *{font-family: ' . htmlspecialchars(
			get_option( 'daextrebl_font_family' ),
			ENT_COMPAT
		) . ' !important; }';

		// Container Background Color.
		echo '.daextrebl-restricted-block-container{ background: ' . esc_attr( get_option( 'daextrebl_container_background_color' ) ) . ' !important;}';

		// Title font color.
		echo '.daextrebl-restricted-block-title{ color: ' . esc_attr( get_option( 'daextrebl_title_font_color' ) ) . ' !important;}';

		// Description font color.
		echo '.daextrebl-restricted-block-description{ color: ' . esc_attr( get_option( 'daextrebl_description_font_color' ) ) . ' !important;}';

		// Validation Message Background Color.
		echo '.daextrebl-age-restriction-form .daextrebl-validation-message,
		.daextrebl-password-invalid{ background: ' . esc_attr( get_option( 'daextrebl_validation_message_background_color' ) ) . ' !important;}';

		// Validation Message Font Color.
		echo '.daextrebl-age-restriction-form .daextrebl-validation-message,
		.daextrebl-password-invalid{ color: ' . esc_attr( get_option( 'daextrebl_validation_message_font_color' ) ) . ' !important;}';

		// Controls Label Color.
		echo '.daextrebl-password-label{ color: ' . esc_attr( get_option( 'daextrebl_controls_label_color' ) ) . ' !important;}';

		// Borders Color.
		echo '.daextrebl-password,
		.daextrebl-restricted-block-container,
		.daextrebl-age-restriction-form .select2-container--default .select2-selection--single,
        .select2-dropdown{ border-color: ' . esc_attr( get_option( 'daextrebl_borders_color' ) ) . ' !important;}';
		// Buttons Background Color.
		echo '.daextrebl-form-row button{ background: ' . esc_attr( get_option( 'daextrebl_buttons_background_color' ) ) . ' !important;}';

		// Buttons Font Color.
		echo '.daextrebl-form-row button{ color: ' . esc_attr( get_option( 'daextrebl_buttons_font_color' ) ) . ' !important;}';

		// Controls Background Color.
		echo '.daextrebl-password,
        .daextrebl-restricted-block-container .daextrebl-password,
        .daextrebl-age-restriction-form .select2-container--default .select2-selection--single,
        .select2-dropdown,
        .select2-container--default .select2-results__option[aria-selected=true],
        .select2-container--default .select2-results__option--selected.select2-results__option--selectable{ background-color: ' . esc_attr( get_option( 'daextrebl_controls_background_color' ) ) . ' !important;}';

		// Controls Font Color.
		echo '.daextrebl-password,
		.select2-container--default .select2-selection--single .select2-selection__rendered,
		.select2-results__option,
		.select2-container--default .select2-results__option.select2-results__option--highlighted,
		.select2-container--default .select2-results__option.select2-results__option--highlighted.select2-results__option--selectable,
		.select2-container--default .select2-results__option.select2-results__option--selectable{ color: ' . esc_attr( get_option( 'daextrebl_controls_font_color' ) ) . ' !important;}';

		// Controls Highlight Color.
		echo '.select2-container--default .select2-results__option.select2-results__option--highlighted,
		.select2-container--default .select2-results__option.select2-results__option--highlighted.select2-results__option--selectable{ background: ' . esc_attr( get_option( 'daextrebl_controls_highlight_color' ) ) . ' !important;}';

		// Controls Scrollbar Color.
		echo '.select2-results__options::-webkit-scrollbar-track{ background-color: ' . esc_attr( get_option( 'daextrebl_controls_scrollbar_color' ) ) . ' !important;}';

		// Controls Scrollbar Selection Color.
		echo '.select2-results__options::-webkit-scrollbar-thumb{ background-color: ' . esc_attr( get_option( 'daextrebl_controls_scrollbar_selection_color' ) ) . ' !important;}';

		// Icons Color.
		echo '.select2-selection__arrow::before{ border-color: ' . esc_attr( get_option( 'daextrebl_icons_color' ) ) . ' !important;}';
		echo '.daextrebl-eye-visible-elements, .daextrebl-eye-invisible-elements{ fill: ' . esc_attr( get_option( 'daextrebl_icons_color' ) ) . ' !important;}';

		// Margin Top.
		echo '.daextrebl-restricted-block-container{ margin-top: ' . esc_attr( get_option( 'daextrebl_margin_top' ) ) . 'px !important;}';

		// Margin Bottom.
		echo '.daextrebl-restricted-block-container{ margin-bottom: ' . esc_attr( get_option( 'daextrebl_margin_bottom' ) ) . 'px !important;}';

		?>

		/* Responsive ----------------------------------------------------------------------------------------------- */
		@media screen and (max-width: <?php echo intval( get_option( 'daextrebl_responsive_breakpoint' ), 10 ); ?>px) {

		.daextrebl-age-restriction-form .daextrebl-form-row{
		display: block !important;
		}

		.daextrebl-age-restriction-form .daextrebl-age-restriction-day-container .select2-container,
		.daextrebl-age-restriction-form .daextrebl-age-restriction-month-container .select2-container {
		width: 100% !important;
		margin-bottom: 24px !important;
		}

		}

		<?php

		$custom_css_string = ob_get_clean();

		// Get the upload directory path and the file path.
		$upload_dir_path  = $this->get_plugin_upload_path();
		$upload_file_path = $this->get_plugin_upload_path() . 'custom-' . get_current_blog_id() . '.css';

		global $wp_filesystem;
		require_once ABSPATH . '/wp-admin/includes/file.php';
		WP_Filesystem();

		// If the plugin upload directory doesn't exist create it.
		if ( ! $wp_filesystem->is_dir( $upload_dir_path ) ) {
			$wp_filesystem->mkdir( $upload_dir_path );
		}

		// Write the custom css file.
		$wp_filesystem->put_contents( $upload_file_path, $custom_css_string );
	}

	/**
	 * Returns true if there are exportable data or false if here are no exportable data.
	 */
	public function exportable_data_exists() {

		$exportable_data = false;
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total_items = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}daextrebl_restriction" );
		if ( $total_items > 0 ) {
			$exportable_data = true;
		}

		return $exportable_data;
	}

	/**
	 * Generates the XML version of the data of the table.
	 *
	 * @param string $db_table_name The name of the db table without the prefix.
	 * @param string $db_table_primary_key The name of the primary key of the table.
	 */
	public function convert_db_table_to_xml( $db_table_name, $db_table_primary_key ) {

		// Get the data from the db table.
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $db_table_name is sanitized.
		$data_a = $wpdb->get_results(
			'SELECT * FROM ' . $wpdb->prefix . 'daextrebl_' . sanitize_key( $db_table_name ) . ' ORDER BY ' . sanitize_key( $db_table_primary_key ) . ' ASC',
			ARRAY_A
		);
		// phpcs:enable

		// Generate the data of the db table.
		foreach ( $data_a as $record ) {

			echo '<' . esc_attr( $db_table_name ) . '>';

			// Get all the indexes of the $data array.
			$record_keys = array_keys( $record );

			// Cycle through all the indexes of the single record and create all the XML tags.
			foreach ( $record_keys as $key ) {
				echo '<' . esc_attr( $key ) . '>' . esc_attr( $record[ $key ] ) . '</' . esc_attr( $key ) . '>';
			}

			echo '</' . esc_attr( $db_table_name ) . '>';

		}
	}

	/**
	 * Reset the plugin options.
	 *
	 * Set the initial value to all the plugin options.
	 */
	public function reset_plugin_options() {

		$options = $this->get( 'options' );
		foreach ( $options as $option_name => $default_option_value ) {

			/**
			 * If the option name is different from 'daextrebl_database_version' and 'daextrebl_options_version' reset
			 * the option.
			 */
			if ( 'daextrebl_database_version' !== $option_name && 'daextrebl_options_version' !== $option_name ) {
				update_option( $option_name, $default_option_value );
			}
		}
	}

	/**
	 * Remove the time part from a datetime string.
	 *
	 * @param String $datetime The datetime string.
	 *
	 * @return string
	 */
	public function remove_time_from_datetime( $datetime ) {
		$date = new DateTime( $datetime );
		return $date->format( 'Y-m-d' ); // Returns only the date part.
	}

	/**
	 * Get the number of seconds associated with the provided identifier of a time period defined with the "Cookie
	 * Expiration" option.
	 *
	 * @param string $period The time period defined with the "Cookie Expiration" option.
	 *
	 * @return float|int
	 */
	public function get_cookie_expiration_seconds( $period ) {

		switch ( intval( $period, 10 ) ) {

			// Unlimited.
			case 0:
				$expiration = 3153600000;
				break;

			// One Hour.
			case 1:
				$expiration = 3600;
				break;

			// One Day.
			case 2:
				$expiration = 3600 * 24;
				break;

			// One Week.
			case 3:
				$expiration = 3600 * 24 * 7;
				break;

			// One Month.
			case 4:
				$expiration = 3600 * 24 * 30;
				break;

			// Three Months.
			case 5:
				$expiration = 3600 * 2490;
				break;

			// Six Months.
			case 6:
				$expiration = 3600 * 24 * 180;
				break;

			// One Year.
			case 7:
				$expiration = 3600 * 24 * 365;
				break;

			// Default (used for backward compatibility).
			default:
				$expiration = 3600 * 24 * 365;
				break;

		}

		return $expiration;
	}

	/**
	 * Get the header data.
	 *
	 * @return array|false|string
	 */
	private function get_all_headers() {

		/**
		 * Manually generate the data of the getallheaders() function if it's not available.
		 *
		 * Ref: https://www.php.net/manual/en/function.apache-request-headers.php
		 * Ref: https://stackoverflow.com/questions/541430/how-do-i-read-any-request-header-in-php
		 */
		if ( function_exists( 'getallheaders' ) ) {

			$headers = getallheaders();

		} else {

			$headers = array();
			foreach ( $_SERVER as $key => $value ) {
				if ( substr( $key, 0, 5 ) !== 'HTTP_' ) {
					continue;
				}
				$header             = str_replace(
					' ',
					'-',
					ucwords( str_replace( '_', ' ', strtolower( substr( $key, 5 ) ) ) )
				);
				$headers[ $header ] = $value;
			}
		}

		return $headers;
	}

}