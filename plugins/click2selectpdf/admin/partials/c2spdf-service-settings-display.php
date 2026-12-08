<?php

/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       https://jointmedia.de
 * @since      1.0.0
 *
 * @package    C2spdf
 * @subpackage C2spdf/admin/partials
 */
?>
<?php
	/* This file should primarily consist of HTML with a little bit of PHP. */

function c2spdf_settings_subpage_display() {

	$allowed_tags = wp_kses_allowed_html( 'post' );

	// check if submit
	if ( isset( $_POST['submit'] ) ) {

		// check nounce for security
		$retrieved_nonce = sanitize_key( $_POST['_wpnonce'] );

		if ( ! wp_verify_nonce( $retrieved_nonce, 'c2spdf_save_service_settings_nonce' ) ) {
			wp_die( esc_html__( 'Failed security check!!', 'click2selectpdf' ) );
		} else {
			//server side validation
			$error = array();
			if ( isset( $_POST['c2spdf-add-h1-heading'] ) && ! empty( sanitize_text_field( $_POST['c2spdf-add-h1-heading'] ) ) ) {
				$c2spdf_h1_text_heading = sanitize_text_field( $_POST['c2spdf-add-h1-heading'] );
			} else {
				$error['c2spdf_h1_text_heading_error'] = __( 'H1 text heading can not be left blank.', 'click2selectpdf' );
			}

			if ( isset( $_POST['c2spdf-add-request'] ) && ! empty( sanitize_text_field( $_POST['c2spdf-add-request'] ) ) ) {
				$c2spdf_add_request = sanitize_text_field( $_POST['c2spdf-add-request'] );
			} else {
				$error['c2spdf_add_request_error'] = __( 'Add request can not be left blank.', 'click2selectpdf' );
			}

			if ( isset( $_POST['c2spdf-column-amount'] ) && ! empty( sanitize_text_field( $_POST['c2spdf-column-amount'] ) ) ) {
				$c2spdf_column_amount = sanitize_text_field( $_POST['c2spdf-column-amount'] );
			} else {
				$error['c2spdf_column_amount_error'] = __( 'Please select amount of columns.', 'click2selectpdf' );
			}

			if ( isset( $_POST['c2spdf-h3-text-over-pdf'] ) && ! empty( sanitize_text_field( $_POST['c2spdf-h3-text-over-pdf'] ) ) ) {
				$c2spdf_h3_text_over_pdf = sanitize_text_field( $_POST['c2spdf-h3-text-over-pdf'] );
			} else {
				$error['c2spdf_h3_text_over_pdf_error'] = __( 'H3 text over pdf cannot be left blank.', 'click2selectpdf' );
			}

			if ( isset( $_POST['c2spdf-p-text-over-pdf'] ) && ! empty( sanitize_textarea_field( $_POST['c2spdf-p-text-over-pdf'] ) ) ) {
				$c2spdf_p_text_over_pdf = sanitize_textarea_field( $_POST['c2spdf-p-text-over-pdf'] );
			} else {
				$error['c2spdf_p_text_over_pdf_error'] = __( 'P text over pdf cannot be left blank.', 'click2selectpdf' );
			}

			if ( isset( $_POST['c2spdf-h4-text-over-form'] ) && ! empty( sanitize_text_field( $_POST['c2spdf-h4-text-over-form'] ) ) ) {
				$c2spdf_h4_text_over_form = sanitize_text_field( $_POST['c2spdf-h4-text-over-form'] );
			} else {
				$error['c2spdf_h4_text_over_form_error'] = __( 'H4 text over form cannot be left blank.', 'click2selectpdf' );
			}

			if ( isset( $_POST['c2spdf-send-button-text'] ) && ! empty( sanitize_text_field( $_POST['c2spdf-send-button-text'] ) ) ) {
				$c2spdf_send_button_text = sanitize_text_field( $_POST['c2spdf-send-button-text'] );
			} else {
				$error['c2spdf_send_button_text_error'] = __( 'Send button text cannot be left blank.', 'click2selectpdf' );
			}

			if ( isset( $_POST['c2spdf-terms-use-text'] ) && ! empty( sanitize_text_field( $_POST['c2spdf-terms-use-text'] ) ) ) {
				$c2spdf_terms_use_text = wp_kses( $_POST['c2spdf-terms-use-text'], $allowed_tags );
			} else {
				$error['c2spdf_terms_use_text_error'] = __( 'Terms use text cannot be left blank.', 'click2selectpdf' );
			}

			if ( isset( $_POST['c2spdf_form'] ) && ! empty( $_POST['c2spdf_form'] ) ) {
				$c2spdf_form_fields = array_map( 'sanitize_text_field', $_POST['c2spdf_form'] );
			} else {
				$error['c2spdf_form_fields_error'] = __( 'Please select the form fields.', 'click2selectpdf' );
			}

			$mail_value                    = get_option( 'c2spdf_service_setting_mail' );
			$c2spdf_confirm_email_subject  = $mail_value['c2spdf_confirm_email_subject'];
			$c2spdf_confirm_email_body     = $mail_value['c2spdf_confirm_email_body'];
			$c2spdf_customer_email_subject = $mail_value['c2spdf_customer_email_subject'];
			$c2spdf_customer_email_body    = $mail_value['c2spdf_customer_email_body'];
			$c2spdf_admin_email_subject    = $mail_value['c2spdf_admin_email_subject'];
			$c2spdf_admin_email_body       = $mail_value['c2spdf_admin_email_body'];

			if ( isset( $_POST['c2spdf-disable-admin-mail'] ) && ! empty( sanitize_text_field( $_POST['c2spdf-disable-admin-mail'] ) ) ) {
				$c2spdf_disable_admin_mail = 1;
			} else {
				$c2spdf_disable_admin_mail = 0;
			}

			if ( empty( $error ) ) {
				$c2spdf_service_setting_json = array(
					'c2spdf_column_amount'          => $c2spdf_column_amount,
					'c2spdf_h1_text_heading'        => $c2spdf_h1_text_heading,
					'c2spdf_add_request'            => $c2spdf_add_request,
					'c2spdf_h3_text_over_pdf'       => $c2spdf_h3_text_over_pdf,
					'c2spdf_p_text_over_pdf'        => $c2spdf_p_text_over_pdf,
					'c2spdf_h4_text_over_form'      => $c2spdf_h4_text_over_form,
					'c2spdf_send_button_text'       => $c2spdf_send_button_text,
					'c2spdf_terms_use_text'         => $c2spdf_terms_use_text,
					'c2spdf_confirm_email_subject'  => $c2spdf_confirm_email_subject,
					'c2spdf_confirm_email_body'     => $c2spdf_confirm_email_body,
					'c2spdf_customer_email_subject' => $c2spdf_customer_email_subject,
					'c2spdf_customer_email_body'    => $c2spdf_customer_email_body,
					'c2spdf_admin_email_subject'    => $c2spdf_admin_email_subject,
					'c2spdf_admin_email_body'       => $c2spdf_admin_email_body,
					'c2spdf_disable_admin_mail'     => $c2spdf_disable_admin_mail,
					'c2spdf_form_fields'            => $c2spdf_form_fields,
				);
				update_option( 'c2spdf_service_setting_json', $c2spdf_service_setting_json );
			}
		}
	}

	$form_value = get_option( 'c2spdf_service_setting_json' );
	if ( empty( $form_value ) ) {
		$mail_value = get_option( 'c2spdf_service_setting_mail' );
		$form_value = array(
			'c2spdf_column_amount'          => empty( $c2spdf_column_amount ) ? null : $c2spdf_column_amount,
			'c2spdf_h1_text_heading'        => empty( $c2spdf_h1_text_heading ) ? null : $c2spdf_h1_text_heading,
			'c2spdf_add_request'            => empty( $c2spdf_add_request ) ? null : $c2spdf_add_request,
			'c2spdf_h3_text_over_pdf'       => empty( $c2spdf_h3_text_over_pdf ) ? null : $c2spdf_h3_text_over_pdf,
			'c2spdf_p_text_over_pdf'        => empty( $c2spdf_p_text_over_pdf ) ? null : $c2spdf_p_text_over_pdf,
			'c2spdf_h4_text_over_form'      => empty( $c2spdf_h4_text_over_form ) ? null : $c2spdf_h4_text_over_form,
			'c2spdf_send_button_text'       => empty( $c2spdf_send_button_text ) ? null : $c2spdf_send_button_text,
			'c2spdf_terms_use_text'         => empty( $c2spdf_terms_use_text ) ? null : $c2spdf_terms_use_text,
			'c2spdf_confirm_email_subject'  => $mail_value['c2spdf_confirm_email_subject'],
			'c2spdf_confirm_email_body'     => $mail_value['c2spdf_confirm_email_body'],
			'c2spdf_customer_email_subject' => $mail_value['c2spdf_customer_email_subject'],
			'c2spdf_customer_email_body'    => $mail_value['c2spdf_customer_email_body'],
			'c2spdf_admin_email_subject'    => $mail_value['c2spdf_admin_email_subject'],
			'c2spdf_admin_email_body'       => $mail_value['c2spdf_admin_email_body'],
			'c2spdf_disable_admin_mail'     => empty( $c2spdf_disable_admin_mail ) ? 0 : $c2spdf_disable_admin_mail,
			'c2spdf_form_fields'            => empty( $c2spdf_form_fields ) ? null : $c2spdf_form_fields,
		);
	}

	$c2spdf_all_fields = array( 'First Name', 'Last Name', 'Street', 'Pincode', 'City', 'Country', 'EMail' );

	if ( ! empty( $form_value['c2spdf_form_fields'] ) && isset( $form_value['c2spdf_form_fields'] ) ) {
		$c2spdf_field_left = array_diff( $c2spdf_all_fields, $form_value['c2spdf_form_fields'] );
	} else {
		$c2spdf_field_left = $c2spdf_all_fields;
	}
	?>
	
	<form name="c2spdf-save-service-settings" action="#" method="post">
		<!-- Add an nonce field so we can check for it later. -->
		<?php wp_nonce_field( 'c2spdf_save_service_settings_nonce' ); ?>
		
		<h2><?php esc_html_e( 'General settings:', 'click2selectpdf' ); ?></h2>
		<fieldset>
			<label class="c2spdf-radio-label" style="font-weight:bolder; padding-right:5%;" ><?php esc_html_e( 'Amount of column to display on frontend page', 'click2selectpdf' ); ?><span style="font-size:10px; color:red;">*</span></label>
			<input type="radio" class="radio" name="c2spdf-column-amount" value="1" <?php echo ( isset( $form_value['c2spdf_column_amount'] ) ? checked( sanitize_text_field( $form_value['c2spdf_column_amount'] ), '1' ) : ' ' ); ?> required /><label style="font-weight:400; padding-right:2%;">1</label>
			<input type="radio" class="radio" name="c2spdf-column-amount" value="2" <?php echo ( isset( $form_value['c2spdf_column_amount'] ) ? checked( sanitize_text_field( $form_value['c2spdf_column_amount'] ), '2' ) : ' ' ); ?> /><label style="font-weight:400; padding-right:2%;">2</label>
			<input type="radio" class="radio" name="c2spdf-column-amount" value="3" <?php echo ( isset( $form_value['c2spdf_column_amount'] ) ? checked( sanitize_text_field( $form_value['c2spdf_column_amount'] ), '3' ) : ' ' ); ?> /><label style="font-weight:400; padding-right:2%;">3</label>
			<input type="radio" class="radio" name="c2spdf-column-amount" value="4" <?php echo ( isset( $form_value['c2spdf_column_amount'] ) ? checked( sanitize_text_field( $form_value['c2spdf_column_amount'] ), '4' ) : ' ' ); ?> /><label style="font-weight:400; padding-right:2%;">4</label>                
			<input type="radio" class="radio" name="c2spdf-column-amount" value="5" <?php echo ( isset( $form_value['c2spdf_column_amount'] ) ? checked( sanitize_text_field( $form_value['c2spdf_column_amount'] ), '5' ) : ' ' ); ?> /><label style="font-weight:400; padding-right:2%;">5</label>
			<input type="radio" class="radio" name="c2spdf-column-amount" value="6" <?php echo ( isset( $form_value['c2spdf_column_amount'] ) ? checked( sanitize_text_field( $form_value['c2spdf_column_amount'] ), '6' ) : ' ' ); ?>/><label style="font-weight:400; padding-right:2%;">6</label>
		</fieldset>
		<?php
		if ( isset( $error['c2spdf_column_amount_error'] ) ) {
			c2spdf_form_error_message( $error['c2spdf_column_amount_error'] );
		}
		?>
		<br><br>
		<div style="float:left;  width:49%; padding-right:1%;">
			<input type="text" name="c2spdf-add-h1-heading" placeholder= "h1-Text Heading" style="width: 99%;" value="<?php echo ( isset( $form_value['c2spdf_h1_text_heading'] ) ? esc_html( wp_unslash( sanitize_text_field( $form_value['c2spdf_h1_text_heading'] ) ) ) : null ); ?>" required />
			<?php
			if ( isset( $error['c2spdf_h1_text_heading_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_h1_text_heading_error'] );
			}
			?>
		</div>
		<div style="float:left;  width:49%; padding-left:1%;">
			<input type="text" name="c2spdf-add-request" placeholder= "Add to request" style="width: 99%;" value="<?php echo ( isset( $form_value['c2spdf_add_request'] ) ? esc_html( wp_unslash( sanitize_text_field( $form_value['c2spdf_add_request'] ) ) ) : null ); ?>" required />
			<?php
			if ( isset( $error['c2spdf_add_request_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_add_request_error'] );
			}
			?>
		</div>
		<br><br>
 
		<div style="float:left;  width:49%; padding-right:1%;">
			<h4><?php esc_html_e( 'TEXT BEFORE THE FORM', 'click2selectpdf' ); ?><span style="font-size:11px; color:red;">*</span></h4>
			
			<input type="text" name="c2spdf-h3-text-over-pdf" placeholder= "h3-Text over PDF's" style="width: 99%;" value="<?php echo ( isset( $form_value['c2spdf_h3_text_over_pdf'] ) ? esc_html( wp_unslash( sanitize_text_field( $form_value['c2spdf_h3_text_over_pdf'] ) ) ) : null ); ?>" required />
			<?php
			if ( isset( $error['c2spdf_h3_text_over_pdf_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_h3_text_over_pdf_error'] );
			}
			?>
			<br><br>

			<?php
			wp_editor( ( isset( $form_value['c2spdf_p_text_over_pdf'] ) ? wp_kses( wp_unslash( $form_value['c2spdf_p_text_over_pdf'] ), $allowed_tags ) : __( 'p-Text over PDF', 'click2selectpdf' ) ), 'c2spdf-p-text-over-pdf', $settings = array( 'textarea_rows' => '5' ) );
			if ( isset( $error['c2spdf_p_text_over_pdf_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_p_text_over_pdf_error'] );
			}
			?>
			<br><br>
			
			<input type="text" name="c2spdf-h4-text-over-form" placeholder= "h4-Text over form" style="width: 99%;" value="<?php echo ( isset( $form_value['c2spdf_h4_text_over_form'] ) ? esc_html( wp_unslash( sanitize_text_field( $form_value['c2spdf_h4_text_over_form'] ) ) ) : null ); ?>" required />
			<?php
			if ( isset( $error['c2spdf_h4_text_over_form_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_h4_text_over_form_error'] );
			}
			?>
			<br><br>
		</div>

		<div style="float:left;  width:49%; padding-left:1%;">
			<h4><?php esc_html_e( 'KIND OF THE FORM', 'click2selectpdf' ); ?><span style="font-size:11px; color:red;">*</span></h4>

			<ul class="menu" id="c2spdf-form-field-list">
				<?php
				if ( ! empty( $form_value['c2spdf_form_fields'] ) && isset( $form_value['c2spdf_form_fields'] ) ) {
					foreach ( $form_value['c2spdf_form_fields'] as $field ) {
						?>
						<li class="menu-item">
							<div class="menu-item-bar">
								<div class="menu-item-handle" style="background:#fff;">
									<span class="item-title">
										<span class="menu-item-title">
											<input type="checkbox" name="c2spdf_form[]" value="<?php echo esc_attr( $field ); ?>" class="c2spdf-<?php echo esc_attr( $field ); ?>" checked/>
											<label>
												<?php echo esc_html( $field ); ?>
											</label>  
										</span>
									</span>
								</div>
							</div> 
						</li>
						<?php
					}
				}
				foreach ( $c2spdf_field_left as $field ) {
					?>
					<li class="menu-item">
						<div class="menu-item-bar">
							<div class="menu-item-handle" style="background:#fff;">
								<span class="item-title">
									<span class="menu-item-title">
										<input type="checkbox" name="c2spdf_form[]" value="<?php echo esc_attr( $field ); ?>" class="c2spdf-<?php echo esc_attr( $field ); ?>" />
										<label>
											<?php echo esc_html( $field ); ?>
										</label>  
									</span>
								</span>
							</div>
						</div> 
					</li>
					<?php
				}
				?>
			</ul> 
			<?php
			if ( isset( $error['c2spdf_form_fields_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_form_fields_error'] );
			}
			?>
							<br><br>
		</div>

		<div style="float:left;  width:49%; padding-right:1%;">
			<h4><?php esc_html_e( 'TEXT IN SEND BUTTON AND TERMS USE LINK', 'click2selectpdf' ); ?><span style="font-size:11px; color:red;">*</span></h4>
			
			<input type="text" name="c2spdf-send-button-text" placeholder="Send button text" style="width: 99%;" value="<?php echo ( isset( $form_value['c2spdf_send_button_text'] ) ? esc_html( wp_unslash( sanitize_text_field( $form_value['c2spdf_send_button_text'] ) ) ) : null ); ?>" required />
			<?php
			if ( isset( $error['c2spdf_send_button_text_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_send_button_text_error'] );
			}
			?>
						
			<?php
				wp_editor( ( isset( $form_value['c2spdf_terms_use_text'] ) ? wp_kses( wp_unslash( $form_value['c2spdf_terms_use_text'] ), $allowed_tags ) : 'Terms of use text' ), 'c2spdf-terms-use-text', $settings = array( 'textarea_rows' => '5' ) );

			if ( isset( $error['c2spdf_terms_use_text_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_terms_use_text_error'] );
			}
			?>
						<br><br>
		</div>

		<div style="float:left; width:49%; padding-right:1%;">
			<h4><?php esc_html_e( 'CONFIRMATION E-MAIL TO THE CUSTOMER', 'click2selectpdf' ); ?></h4>

			<input type="text" name="c2spdf-confirm-email-subject" placeholder= "E-Mail Subject" style="width: 99%;" value="<?php echo ( isset( $form_value['c2spdf_confirm_email_subject'] ) ? esc_html( wp_unslash( sanitize_text_field( $form_value['c2spdf_confirm_email_subject'] ) ) ) : null ); ?>" disabled /> 
			<?php
			if ( isset( $error['c2spdf_confirm_email_subject_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_confirm_email_subject_error'] );
			}
			?>
						<br><br>
			
			<?php
			wp_editor( ( isset( $form_value['c2spdf_confirm_email_body'] ) ? wp_kses( wp_unslash( $form_value['c2spdf_confirm_email_body'] ), $allowed_tags ) : __( 'E-Mail Body Text', 'click2selectpdf' ) ), 'c2spdf-confirm-email-body', $settings = array( 'textarea_rows' => '5' ) );
			if ( isset( $error['c2spdf_confirm_email_body_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_confirm_email_body_error'] );
			}
			?>
						<br><br>
		</div>        
		
		<div style="float:left; width:49%; padding-right:1%;">
			<h4><?php esc_html_e( 'E-MAIL TO THE CUSTOMER', 'click2selectpdf' ); ?></h4>

			<input type="text" name="c2spdf-customer-email-subject" placeholder= "E-Mail Subject" style="width: 99%;" value="<?php echo ( isset( $form_value['c2spdf_customer_email_subject'] ) ? esc_html( wp_unslash( sanitize_text_field( $form_value['c2spdf_customer_email_subject'] ) ) ) : null ); ?>" disabled /> 
			<?php
			if ( isset( $error['c2spdf_customer_email_subject_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_customer_email_subject_error'] );
			}
			?>
						<br><br>

			<?php
			wp_editor( ( isset( $form_value['c2spdf_customer_email_body'] ) ? wp_kses( wp_unslash( $form_value['c2spdf_customer_email_body'] ), $allowed_tags ) : __( 'E-Mail Body Text', 'click2selectpdf' ) ), 'c2spdf-customer-email-body', $settings = array( 'textarea_rows' => '5' ) );
			if ( isset( $error['c2spdf_customer_email_body_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_customer_email_body_error'] );
			}
			?>
						<br><br>
		</div>

		<div style="float:left; width:49%; padding-left:1%;">
			<h4><?php esc_html_e( 'E-MAIL TO THE ADMIN', 'click2selectpdf' ); ?></h4>
			
			<input type="text" name="c2spdf-admin-email-subject" placeholder= "E-Mail Subject" style="width: 99%;" value="<?php echo ( isset( $form_value['c2spdf_admin_email_subject'] ) ? esc_html( wp_unslash( sanitize_text_field( $form_value['c2spdf_admin_email_subject'] ) ) ) : null ); ?>" disabled />
			<?php
			if ( isset( $error['c2spdf_admin_email_subject_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_admin_email_subject_error'] );
			}
			?>
								<br><br>

			<?php
			wp_editor( ( isset( $form_value['c2spdf_admin_email_body'] ) ? wp_kses( wp_unslash( $form_value['c2spdf_admin_email_body'] ), $allowed_tags ) : __( 'E-Mail Body Text', 'click2selectpdf' ) ), 'c2spdf-admin-email-body', $settings = array( 'textarea_rows' => '5' ) );
			if ( isset( $error['c2spdf_admin_email_body_error'] ) ) {
				c2spdf_form_error_message( $error['c2spdf_admin_email_body_error'] );
			}
			?>
						<div style="float:left; width:49%; padding:1%;">
				<label class="c2spdf-radio-label" for="c2spdfdisable-admin-mail" style="font-weight:bolder; padding-right:5%;"><?php esc_html_e( 'Deactivate Admin email', 'click2selectpdf' ); ?></label>
				<input id="c2spdf-disable-admin-mail" name="c2spdf-disable-admin-mail" type="checkbox" <?php echo ( isset( $form_value['c2spdf_disable_admin_mail'] ) && sanitize_text_field( $form_value['c2spdf_disable_admin_mail'] ) === 1 ) ? 'checked' : ''; ?>>
			</div>
			<br><br>
		</div>
		
		<?php submit_button( __( 'Save', 'click2selectpdf' ), 'primary' ); ?>

	</form>
	<?php
}

function c2spdf_form_error_message( $error ) {
	echo '<div class="error" style="width:40%;">' . esc_html( $error ) . '</div>';
}
