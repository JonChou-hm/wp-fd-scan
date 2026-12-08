<?php

/**
 * Provide a public-facing view for the plugin
 *
 * This file is used to markup the public-facing aspects of the plugin.
 *
 * @link       https://jointmedia.de
 * @since      1.0.0
 *
 * @package    C2spdf
 * @subpackage C2spdf/public/partials
 */


class C2spdf_Public_Display {

	/**
	 * Prepares the html for services html
	 *
	 * @since    1.0.0
	 *
	 * @return   string html for services html.
	 */
	public static function show_services_output_html( $services, $settings ) {

		if ( empty( $services ) ) {
			return '';
		}

		$html = '<div class="c2spdf-content-block ">
                    <div class="c2spdf-alertbar">' . __( 'Thank you!', 'click2selectpdf' ) . '<span class="c2spdf-alert-close">&times;</span></div>
                    <div class="c2spdf-head">
                        <button class="c2spdf-accordion" >
                            <div id="c2spdf-cart" class="c2spdf-cart" data-totalitems="0">
                                <span class="c2spdf-load-arrow"></span>
                                <img src="' . C2SPDF_PLUGIN_URL . '/public/css/c2spdf-icon.png" alt="pdf-icon"/>
                            </div>
                        </button>
                        <div class="c2spdf-panel">
                            <div class="c2spdf-panel-body" style="position:relative">
                                <span class="c2spdf-panel-close"><img src="' . C2SPDF_PLUGIN_URL . '/public/css/c2spdf-close-icon.png" alt="X"/></span>
                                <form id="c2spdf-sendMail" class="c2spdf-post-request-block" style="position:relative" method="post">
                                <input name="c2spdf-nonce" id="c2spdf-nonce" type="hidden" value="' . wp_create_nonce( 'c2spdf_send_services_request_mail' ) . '">
                                <input name="c2spdf-page-url" id="c2spdf-page-url" type="hidden" value="' . get_permalink() . '">
                                    <div class="c2spdf-panel-block1 c2spdf-inner-block">';
		if ( ! empty( $settings['c2spdf_h3_text_over_pdf'] ) ) {
			$html .= '<h3 class="c2spdf-heading">' . wp_unslash( sanitize_text_field( $settings ['c2spdf_h3_text_over_pdf'] ) ) . '</h3>';
		}
		if ( ! empty( $settings['c2spdf_p_text_over_pdf'] ) ) {
			$html .= '<p>' . wp_unslash( sanitize_text_field( $settings['c2spdf_p_text_over_pdf'] ) ) . '</p>';
		}
										$html .= '<div class="c2spdf-slectedPDF">
                                            <ul id="slectedPDF">
                                            </ul>
                                            <input type="hidden" name="services" id="c2spdf-services-pdf" />
                                        </div>
                                        <div class="c2spdf-services-pdf-error c2spdf-error" >*' . __( 'Please add services', 'click2selectpdf' ) . '.</div>';
		if ( ! empty( $settings['c2spdf_terms_use_text'] ) ) {
			$html .= '<div class="c2spdf-tandc">
                                                    <input type="checkbox" name="terms" id="terms" />  
                                                    <label>' . wp_unslash( $settings['c2spdf_terms_use_text'] ) . '</label>
                                                    <div class="c2spdf-terms-error c2spdf-error" >*' . __( 'Please check the box', 'click2selectpdf' ) . '.</div>
                                                  </div>';
		}
									$html .= '</div>
                                             <div class="c2spdf-panel-block2 c2spdf-inner-block">';
		if ( ! empty( $settings['c2spdf_terms_use_text'] ) ) {
			$html .= '<h4 class="c2spdf-heading">' . wp_unslash( sanitize_text_field( $settings ['c2spdf_h4_text_over_form'] ) ) . '</h4>';
		}
		if ( ! empty( $settings['c2spdf_form_fields'] ) ) {
			$html       .= '<div class="c2spdf-sendPdf">';
			$form_fields = $settings['c2spdf_form_fields'];
			foreach ( $form_fields as $field ) {
				switch ( $field ) {
					case 'EMail':
						$html .= '  <div class="fields">
                                                                    <input name="email" type="email" id="email" placeholder="' . __( 'Email', 'click2selectpdf' ) . ':" />
                                                                </div>  
                                                                <div class="c2spdf-email-error c2spdf-error" >*' . __( 'Email must be valid', 'click2selectpdf' ) . '.</div>';
						break;

					case 'First Name':
						$html .= '  <div class="fields">
                                                                    <input name="firstname" type="text" id="firstname" placeholder="' . __( 'First Name', 'click2selectpdf' ) . ':" />
                                                                </div>
                                                                <div class="c2spdf-firstname-error c2spdf-error" >*' . __( 'First name cannot be empty', 'click2selectpdf' ) . '.</div>';
						break;

					case 'Last Name':
						$html .= '  <div class="fields">
                                                                    <input name="lastname" type="text" id="lastname" placeholder="' . __( 'Last Name', 'click2selectpdf' ) . ':" />
                                                                </div>  
                                                                <div class="c2spdf-lastname-error c2spdf-error" >*' . __( 'Last name cannot be empty', 'click2selectpdf' ) . '.</div>';
						break;

					case 'Street':
						$html .= '  <div class="fields">
                                                                    <input name="street" type="text" id="street" placeholder="' . __( 'Street', 'click2selectpdf' ) . ':" />
                                                                </div>
                                                                <div class="c2spdf-street-error c2spdf-error" >*' . __( 'Street name cannot be empty', 'click2selectpdf' ) . '.</div>';
						break;

					case 'Pincode':
						$html .= '  <div class="fields">
                                                                    <input name="pincode" type="text" id="pincode" placeholder="' . __( 'Pincode', 'click2selectpdf' ) . ':" />
                                                                </div>
                                                                <div class="c2spdf-pincode-error c2spdf-error" >*' . __( 'Pincode must be valid', 'click2selectpdf' ) . '.</div>';
						break;

					case 'City':
						$html .= '  <div class="fields">
                                                                    <input name="city" type="text" id="city" placeholder="' . __( 'City', 'click2selectpdf' ) . ':" />
                                                                </div>
                                                                <div class="c2spdf-city-error c2spdf-error" >*' . __( 'City cannot be empty', 'click2selectpdf' ) . '.</div>';
						break;

					case 'Country':
						$html .= '<div class="fields">
                                                                <input name="country" type="text" id="country" placeholder="' . __( 'Country', 'click2selectpdf' ) . ':" />
                                                              </div>
                                                              <div class="c2spdf-country-error c2spdf-error" >*' . __( 'Country cannot be empty', 'click2selectpdf' ) . '.</div>';
						break;

					default:
						$html .= '  <div class="fields">
                                                                    <input name="firstname" type="text" id="firstname" placeholder="' . __( 'First Name', 'click2selectpdf' ) . ':" />
                                                                </div>
                                                                <div class="c2spdf-firstname-error c2spdf-error" >*' . __( 'First name cannot be empty', 'click2selectpdf' ) . '.</div>';
				}
			}
			$html .= '<div class="sendButton">
                                                <button class="c2spdf-sendMail" type="button">' . wp_unslash( sanitize_text_field( $settings ['c2spdf_send_button_text'] ) ) . '</button>
                                            </div>
                                        </div>';
		}

					$html        .= '</div>
                                </div>
                            </form>  
                        </div>
                    </div>
                    <h1 class="c2spdf-heading">' . wp_unslash( sanitize_text_field( $settings['c2spdf_h1_text_heading'] ) ) . '</h1>
                    <div class="c2spdf-post-request-block c2spdf-services-list">';
					$columns      = ( ( ! empty( $settings['c2spdf_column_amount'] ) ) ? wp_unslash( sanitize_text_field( $settings['c2spdf_column_amount'] ) ) : '' );
					$column_class = ' th' . $columns . '-block';
		foreach ( $services as $service ) {
			$html                 .= '<div class="c2spdf-post-block c2spdf-inner-block' . $column_class . '">';
			$c2spdf_image_position = get_post_meta( $service->ID, 'c2spdf_image_position', true );
			if ( has_post_thumbnail( $service->ID ) && ! empty( $c2spdf_image_position ) ) {
				$image = wp_get_attachment_url( get_post_thumbnail_id( $service->ID ), 'thumbnail' );
				switch ( $c2spdf_image_position ) {
					case 1:
						$html .= ' <img class="c2spdf-img" src="' . $image . '" />
                                                <h2>' . $service->post_title . '</h2>
                                                <p>' . $service->post_content . '</p>
                                              ';
						break;
					case 2:
						$html .= '  <h2>' . $service->post_title . '</h2>
                                                <div class="c2spdf-image-left">
                                                    <img class="c2spdf-img" src="' . $image . '" />
                                                    <p>' . $service->post_content . '</p>
                                                </div>
                                             ';
						break;
					case 3:
						$html .= '  <h2>' . $service->post_title . '</h2>
                                                <div class="c2spdf-image-right">
                                                    <img class="c2spdf-img" src="' . $image . '" />
                                                    <p>' . $service->post_content . '</p>
                                                </div>
                                              ';
						break;
					case 4:
						$html .= ' <h2>' . $service->post_title . '</h2>
                                                <p>' . $service->post_content . '</p>                                              
                                                <img class="c2spdf-img" src="' . $image . '" />
                                              ';
						break;
					default:
						$html .= ' <h2>' . $service->post_title . '</h2>
                                                <p>' . $service->post_content . '</p>
                                              ';
						break;
				}
			} else {
				$html .= ' <h2>' . $service->post_title . '</h2>
                                                <p>' . $service->post_content . '</p>
                                              ';
			}
			if ( ! empty( $settings['c2spdf_add_request'] ) ) {
				$html .= '  <button class="c2spdf-addtocart" data-pdfid="' . $service->ID . '" data-pdf="' . $service->post_title . '">' . wp_unslash( sanitize_text_field( $settings['c2spdf_add_request'] ) ) . '<span class="c2spdf-cart-item"></span></button>
                                </div>';
			}
		}
					$html .= '</div>
                </div>';
		return $html;

	}

}
