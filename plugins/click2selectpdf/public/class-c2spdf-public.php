<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://jointmedia.de
 * @since      1.0.0
 *
 * @package    C2spdf
 * @subpackage C2spdf/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    C2spdf
 * @subpackage C2spdf/public
 * @author     jointMedia Deutschland GmbH <felix.zimmermann@jointmedia.de>
 */
class C2spdf_Public {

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
	 * @param      string    $plugin_name       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version     = $version;

	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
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

		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/c2spdf-public.css', array(), $this->version, 'all' );

	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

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

		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/c2spdf-public.js', array( 'jquery' ), $this->version, false );
		wp_localize_script(
			$this->plugin_name,
			C2SPDF_PLUGIN_PREFIX . '_ajax',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( C2SPDF_PLUGIN_PREFIX . '-ajax-nonce' ),
			)
		);

	}
	//enqueing stylesheet and script file
	public function c2spdf_style_script_enqueue() {
		global $post;
		if ( has_shortcode( $post->post_content, 'c2spdf-services' ) ) {
			$this->enqueue_styles();
			$this->enqueue_scripts();
		}

	}

	/**
	 *
	 * Public function to get all services for shortcode.
	 *
	*/
	public function get_all_services( $atts = array() ) {
		// This doesnt applies to admin
		if ( is_admin() ) {
			return;
		}
		if ( isset( $_GET['opt'] ) ) {
			$ciphering      = 'AES-128-CTR';
			$options        = 0;
			$decryption_iv  = '1234567891011121';
			$decryption_key = 'c2spdf';
			$unique_id      = openssl_decrypt( rawurldecode( sanitize_text_field( wp_unslash( $_GET['opt'] ) ) ), $ciphering, $decryption_key, $options, $decryption_iv );
			$row            = C2spdf_Mail_Model::get_row( 'unique_id', $unique_id );
			if ( $row ) {
				//send email to customer.
				if ( ! empty( $row->customer_body ) && ! empty( $row->customer_subject ) ) {
					$body    = preg_replace( "/\r\n|\r|\n/", '<br/>', $row->customer_body );
					$details = array(
						'to'          => $row->email,
						'subject'     => $row->customer_subject,
						'message'     => $body,
						'attachments' => json_decode( $row->attachments ),
					);
					$this->send_email_to_admin_customer( $details );
				}

				//send email to admin
				if ( ! empty( $row->admin_body ) && ! empty( $row->admin_subject ) ) {
					$body    = preg_replace( "/\r\n|\r|\n/", '<br/>', $row->admin_body );
					$details = array(
						'to'          => get_option( 'admin_email' ),
						'subject'     => $row->admin_subject,
						'message'     => $body,
						'attachments' => array(),
					);
					$this->send_email_to_admin_customer( $details );
				}

				C2spdf_Mail_Model::delete( $row->id );
			} else {
				wp_safe_redirect( home_url() );
				exit;
			}
			echo "	<div style='text-align:center;'>
					<h4>" . esc_html__( 'Thank you for the confirmation.', 'click2selectpdf' ) . '</h4>
					<p>' . esc_html__( 'Your PDF files will be sent shortly.', 'click2selectpdf' ) . '</p>
				 </div>';
			exit;
		}
		$service_data = get_posts(
			array(
				'post_type'   => 'service',
				'post_status' => 'publish',
				'numberposts' => 1,
				'order'       => 'ASC',
			)
		);

		$services = array();
		if ( ! empty( $service_data ) ) {
			$services = $service_data;
		}

		$settings = get_option( 'c2spdf_service_setting_json' );

		return C2spdf_Public_Display::show_services_output_html( $services, $settings );
	}

	public function c2spdf_send_email() {
		// Init response data array.
		$response      = array(
			'status'  => false,
			'message' => __( 'Invalid Request', 'click2selectpdf' ),
		);
		$form_data     = array();
		$wp_upload_dir = wp_upload_dir();
		parse_str( $_POST['form_data'], $form_data );

		if ( ! empty( $form_data['c2spdf-nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $form_data['c2spdf-nonce'] ) ), 'c2spdf_send_services_request_mail' ) ) {

			array_walk_recursive(
				$form_data,
				function( $item, $key ) {
					switch ( $key ) {
						case 'email':
							$item = sanitize_email( $item );
							break;
						case 'services':
							$item = $item;
							break;

						default:
							$item = sanitize_text_field( $item );
					}
				}
			);

			$errors = array();

			if ( isset( $form_data['email'] ) && ! empty( sanitize_text_field( $form_data['email'] ) ) ) {
				$email = sanitize_text_field( $form_data['email'] );
			} elseif ( ! filter_var( $form_data['email'], FILTER_VALIDATE_EMAIL ) ) {
				$errors['email_err'] = __( 'Invalid email', 'click2selectpdf' );
			} else {
				$errors['email'] = __( 'Email cannot be empty.', 'click2selectpdf' );
			}

			if ( isset( $form_data['firstname'] ) ) {
				if ( ! empty( sanitize_text_field( $form_data['firstname'] ) ) ) {
					$firstname = sanitize_text_field( $form_data['firstname'] );
				} else {
					$errors['firstname'] = __( 'First Name cannot be empty.', 'click2selectpdf' );
				}
			}

			if ( isset( $form_data['lastname'] ) ) {
				if ( ! empty( sanitize_text_field( $form_data['lastname'] ) ) ) {
					$lastname = sanitize_text_field( $form_data['lastname'] );
				} else {
					$errors['lastname'] = __( 'Last Name cannot cbe empty.', 'click2selectpdf' );
				}
			}

			if ( isset( $form_data['street'] ) ) {
				if ( ! empty( sanitize_text_field( $form_data['street'] ) ) ) {
					$street = sanitize_text_field( $form_data['street'] );
				} else {
					$errors['street'] = __( 'Street Name cannot be empty.', 'click2selectpdf' );
				}
			}

			if ( isset( $form_data['pincode'] ) ) {
				if ( ! empty( sanitize_text_field( $form_data['pincode'] ) ) ) {
					$pincode = sanitize_text_field( $form_data['pincode'] );
				} else {
					$errors['pincode'] = __( 'Pincode cannot be empty.', 'click2selectpdf' );
				}
			}

			if ( isset( $form_data['country'] ) ) {
				if ( ! empty( sanitize_text_field( $form_data['country'] ) ) ) {
					$country = sanitize_text_field( $form_data['country'] );
				} else {
					$errors['country'] = __( 'Country Name cannot be empty.', 'click2selectpdf' );
				}
			}

			if ( isset( $form_data['city'] ) ) {
				if ( ! empty( sanitize_text_field( $form_data['city'] ) ) ) {
					$city = sanitize_text_field( $form_data['city'] );
				} else {
					$errors['city'] = __( 'City Name cannot be empty.', 'click2selectpdf' );
				}
			}

			if ( isset( $form_data['services'] ) && ! empty( $form_data['services'] ) ) {
				$services = $form_data['services'];
			} else {
				$errors['services'] = __( 'No services requested.', 'click2selectpdf' );
			}
		}

		if ( empty( $errors ) ) {
			$attachments = array();
			$settings    = get_option( 'c2spdf_service_setting_json' );
			foreach ( explode( ',', $services ) as $id ) {
				$c2spdf_pdf_attachment = get_post_meta( $id, 'c2spdf_pdf_attachment', true );
				if ( ! empty( $c2spdf_pdf_attachment ) ) {
					$attachments[] = $wp_upload_dir['basedir'] . $c2spdf_pdf_attachment;
				}
			}

			//send confirmation email.
			if ( ! empty( $settings['c2spdf_confirm_email_subject'] )
					&& ! empty( $settings['c2spdf_confirm_email_body'] ) ) {
				$confirm_email_body = $settings['c2spdf_confirm_email_body'];

				$mail_data = array();
				//email to customer data
				if ( ! empty( $settings['c2spdf_customer_email_subject'] )
						&& ! empty( $settings['c2spdf_customer_email_body'] ) ) {
					$mail_data['customer_subject'] = $settings['c2spdf_customer_email_subject'];
					$mail_data['customer_body']    = $settings['c2spdf_customer_email_body'];
					$mail_data['email']            = $email;
					$mail_data['attachments']      = wp_json_encode( $attachments );
				}

				//email to admin data
				if ( ! $settings['c2spdf_disable_admin_mail']
					&& ! empty( $settings['c2spdf_admin_email_subject'] )
					&& ! empty( $settings['c2spdf_admin_email_body'] ) ) {

					$email_body = $settings['c2spdf_admin_email_body'];
					if ( isset( $email ) ) {
						$email_body = str_replace( '[email]', $email, $email_body );
					} else {
						$email_body = str_replace( '[email]', '', $email_body );
					}
					if ( isset( $firstname ) ) {
						$email_body = str_replace( '[firstname]', $firstname, $email_body );
					} else {
						$email_body = str_replace( '[firstname]', '', $firstname );
					}
					if ( isset( $lastname ) ) {
						$email_body = str_replace( '[lastname]', $lastname, $email_body );
					} else {
						$email_body = str_replace( '[lastname]', '', $email_body );
					}
					if ( isset( $city ) ) {
						$email_body = str_replace( '[city]', $city, $email_body );
					} else {
						$email_body = str_replace( '[city]', '', $email_body );
					}
					if ( isset( $country ) ) {
						$email_body = str_replace( '[country]', $country, $email_body );
					} else {
						$email_body = str_replace( '[country]', '', $email_body );
					}
					if ( isset( $street ) ) {
						$email_body = str_replace( '[street]', $street, $email_body );
					} else {
						$email_body = str_replace( '[street]', '', $email_body );
					}
					if ( isset( $pincode ) ) {
						$email_body = str_replace( '[pincode]', $pincode, $email_body );
					} else {
						$email_body = str_replace( '[pincode]', '', $email_body );
					}

					$mail_data['admin_subject'] = $settings['c2spdf_admin_email_subject'];
					$mail_data['admin_body']    = $email_body;
				}

				// Insert into table.
				$unique_id              = current_datetime()->format( 'Y-m-d H:i:s' ) . $email;
				$mail_data['unique_id'] = $unique_id;
				$col_id                 = C2spdf_Mail_Model::insert( $mail_data );
				$ciphering              = 'AES-128-CTR';
				$options                = 0;
				$encryption_iv          = '1234567891011121';
				$encryption_key         = 'c2spdf';
				$encryp_value           = rawurlencode( openssl_encrypt( $unique_id, $ciphering, $encryption_key, $options, $encryption_iv ) );
				if ( $col_id && isset( $email ) ) {
					$confirm_email_body = preg_replace( "/\r\n|\r|\n/", '<br/>', $confirm_email_body );
					$link               = esc_url( "{$form_data['c2spdf-page-url']}?opt={$encryp_value}" );
					$anchor_href        = '<a href="' . $link . '" target="_blank">' . $link . '</a>';
					$confirm_email_body = str_replace( '[link]', $anchor_href, $confirm_email_body );
					$details            = array(
						'to'      => $email,
						'subject' => $settings['c2spdf_confirm_email_subject'],
						'message' => $confirm_email_body,
					);
					$this->send_email_to_admin_customer( $details );
					$response = array(
						'status'  => true,
						'message' => __( 'Mail Sent Successfully!', 'click2selectpdf' ),
					);
				} else {
					$confirm_email_body = str_replace( '[link]', '', $confirm_email_body );
				}
			}
		} else {
			$response = array(
				'status'  => false,
				'message' => __( 'Invalid Request', 'click2selectpdf' ),
				'errors'  => $errors,
			);
		}
		echo wp_json_encode( $response );
		wp_die();
	}


	private function send_email_to_admin_customer( $details = array() ) {
		$headers = array(
			'From:' . get_option( 'blogname' ) . '<' . get_option( 'admin_email' ) . '>',
			'Content-Type: text/html; charset=UTF-8',
		);
		wp_mail(
			$details['to'],
			$details['subject'],
			$details['message'],
			$headers,
			$details['attachments']
		);
	}

}
