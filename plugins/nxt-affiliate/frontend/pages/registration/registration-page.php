<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Registration form markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Registration_Page
 */
class NXTAF_Registration_Page {

	/**
	 * Render the registration form.
	 *
	 * @param array $view_data Registration view data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$values            = isset( $view_data['values'] ) && is_array( $view_data['values'] ) ? $view_data['values'] : array();
		$errors            = isset( $view_data['errors'] ) && is_array( $view_data['errors'] ) ? $view_data['errors'] : array();
		$success           = ! empty( $view_data['success'] );
		$message           = isset( $view_data['message'] ) ? $view_data['message'] : '';
		$country_options   = isset( $view_data['country_region_options'] ) && is_array( $view_data['country_region_options'] ) ? $view_data['country_region_options'] : array();
		$gender_options    = isset( $view_data['gender_options'] ) && is_array( $view_data['gender_options'] ) ? $view_data['gender_options'] : array();
		$promotion_methods = isset( $view_data['promotion_methods'] ) && is_array( $view_data['promotion_methods'] ) ? $view_data['promotion_methods'] : array();
		$selected_methods  = isset( $values['promotion_methods'] ) && is_array( $values['promotion_methods'] ) ? $values['promotion_methods'] : array();
		$render_mode       = isset( $view_data['render_mode'] ) ? (string) $view_data['render_mode'] : 'form';
		$status_title      = isset( $view_data['status_title'] ) ? (string) $view_data['status_title'] : '';
		$status_message    = isset( $view_data['status_message'] ) ? (string) $view_data['status_message'] : '';
		$action_label      = isset( $view_data['action_label'] ) ? (string) $view_data['action_label'] : '';
		$action_url        = isset( $view_data['action_url'] ) ? (string) $view_data['action_url'] : '';
		$lock_email        = ! empty( $view_data['lock_email'] );
		?>
		<div class="nxtaf-registration-wrap">
			<div class="nxtaf-registration-card">
				<?php if ( '' !== $message ) : ?>
					<div class="nxtaf-registration-notice <?php echo esc_attr( $success ? 'nxtaf-registration-notice--success' : 'nxtaf-registration-notice--error' ); ?>">
						<?php echo esc_html( $message ); ?>
					</div>
				<?php endif; ?>

				<?php if ( $success ) : ?>
					<div class="nxtaf-registration-success">
						<h2><?php esc_html_e( 'Application received', 'nxt-affiliate' ); ?></h2>
						<p><?php esc_html_e( 'Thank you for your interest. Our team will review your affiliate application and follow up in a future step.', 'nxt-affiliate' ); ?></p>
					</div>
				<?php elseif ( 'form' !== $render_mode ) : ?>
					<?php self::render_status_state( $status_title, $status_message, $action_label, $action_url ); ?>
				<?php else : ?>
					<form class="nxtaf-registration-form" method="post" novalidate>
						<input type="hidden" name="nxtaf_registration_action" value="submit" />
						<?php wp_nonce_field( 'nxtaf_registration_submit', 'nxtaf_registration_nonce' ); ?>

						<div class="nxtaf-form-intro">
							<h2><?php esc_html_e( 'Affiliate Registration', 'nxt-affiliate' ); ?></h2>
							<p><?php esc_html_e( 'Complete the form below to apply to your affiliate program. Required fields are marked with *.', 'nxt-affiliate' ); ?></p>
							<?php if ( ! empty( $errors['form'] ) ) : ?>
								<p class="nxtaf-inline-error nxtaf-inline-error--form"><?php echo esc_html( $errors['form'] ); ?></p>
							<?php endif; ?>
						</div>

						<section class="nxtaf-form-section">
							<h3><?php esc_html_e( 'Personal Information', 'nxt-affiliate' ); ?></h3>
							<div class="nxtaf-form-grid">
								<?php self::render_input_field( 'full_name', __( 'Full Name *', 'nxt-affiliate' ), 'text', $values, $errors ); ?>
								<?php self::render_input_field( 'email', __( 'Email *', 'nxt-affiliate' ), 'email', $values, $errors, $lock_email ? array( 'readonly' => true ) : array() ); ?>
								<?php self::render_select_field( 'gender', __( 'Gender *', 'nxt-affiliate' ), $gender_options, $values, $errors ); ?>
								<?php self::render_input_field( 'phone_number', __( 'Phone Number', 'nxt-affiliate' ), 'text', $values, $errors ); ?>
								<?php self::render_input_field( 'whatsapp_number', __( 'WhatsApp Number', 'nxt-affiliate' ), 'text', $values, $errors ); ?>
								<?php self::render_input_field( 'website_profile_url', __( 'Website / Profile URL', 'nxt-affiliate' ), 'url', $values, $errors ); ?>
							</div>
						</section>

						<fieldset class="nxtaf-form-group">
							<legend><?php esc_html_e( 'Address', 'nxt-affiliate' ); ?></legend>
							<div class="nxtaf-form-grid">
								<?php self::render_input_field( 'address_line_1', __( 'Address Line 1', 'nxt-affiliate' ), 'text', $values, $errors ); ?>
								<?php self::render_input_field( 'address_line_2', __( 'Address Line 2', 'nxt-affiliate' ), 'text', $values, $errors ); ?>
								<?php self::render_input_field( 'town_city', __( 'Town / City', 'nxt-affiliate' ), 'text', $values, $errors ); ?>
								<?php self::render_input_field( 'state_county', __( 'State / County *', 'nxt-affiliate' ), 'text', $values, $errors ); ?>
								<?php self::render_select_field( 'country_region', __( 'Country / Region *', 'nxt-affiliate' ), $country_options, $values, $errors ); ?>
								<?php self::render_input_field( 'postcode_zip', __( 'Postcode / ZIP', 'nxt-affiliate' ), 'text', $values, $errors ); ?>
							</div>
						</fieldset>

						<fieldset class="nxtaf-form-group">
							<legend><?php esc_html_e( 'Promotion Plan', 'nxt-affiliate' ); ?></legend>
							<div class="nxtaf-field <?php echo esc_attr( self::has_error( 'promotion_methods', $errors ) ? 'nxtaf-field--error' : '' ); ?>">
								<fieldset>
									<legend><?php esc_html_e( 'How will you promote us? *', 'nxt-affiliate' ); ?></legend>
									<div class="nxtaf-checkbox-grid">
										<?php foreach ( $promotion_methods as $method_key => $method_label ) : ?>
											<label class="nxtaf-checkbox">
												<span class="nxtaf-checkbox__control">
													<input
														type="checkbox"
														name="promotion_methods[]"
														value="<?php echo esc_attr( $method_key ); ?>"
														<?php checked( in_array( $method_key, $selected_methods, true ) ); ?>
													/>
												</span>
												<span class="nxtaf-checkbox__label"><?php echo esc_html( $method_label ); ?></span>
											</label>
										<?php endforeach; ?>
									</div>
								</fieldset>
								<?php self::render_error( 'promotion_methods', $errors ); ?>
							</div>

							<div class="nxtaf-field nxtaf-other-details <?php echo esc_attr( ! empty( $values['other_selected'] ) ? '' : 'nxtaf-is-hidden' ); ?> <?php echo esc_attr( self::has_error( 'other_promotion_details', $errors ) ? 'nxtaf-field--error' : '' ); ?>">
								<label for="nxtaf-other-promotion-details"><?php esc_html_e( 'Other Promotion Details *', 'nxt-affiliate' ); ?></label>
								<textarea id="nxtaf-other-promotion-details" name="other_promotion_details" rows="5"><?php echo esc_textarea( isset( $values['other_promotion_details'] ) ? $values['other_promotion_details'] : '' ); ?></textarea>
								<?php self::render_error( 'other_promotion_details', $errors ); ?>
							</div>
						</fieldset>

						<section class="nxtaf-form-section">
							<h3><?php esc_html_e( 'Consent', 'nxt-affiliate' ); ?></h3>
							<div class="nxtaf-field nxtaf-field--checkbox <?php echo esc_attr( self::has_error( 'terms_accepted', $errors ) ? 'nxtaf-field--error' : '' ); ?>">
								<label class="nxtaf-checkbox">
									<span class="nxtaf-checkbox__control">
										<input type="checkbox" name="terms_accepted" value="1" <?php checked( ! empty( $values['terms_accepted'] ) ); ?> />
									</span>
									<span class="nxtaf-checkbox__label"><?php self::render_terms_label( $view_data ); ?></span>
								</label>
								<?php self::render_error( 'terms_accepted', $errors ); ?>
							</div>
						</section>

						<div class="nxtaf-form-actions">
							<button type="submit" class="nxtaf-submit-button"><?php esc_html_e( 'Submit Application', 'nxt-affiliate' ); ?></button>
						</div>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a non-form registration state.
	 *
	 * @param string $title State title.
	 * @param string $message State message.
	 * @param string $action_label Optional action label.
	 * @param string $action_url Optional action URL.
	 * @return void
	 */
	protected static function render_status_state( $title, $message, $action_label = '', $action_url = '' ) {
		?>
		<div class="nxtaf-registration-success">
			<h2><?php echo esc_html( '' !== $title ? $title : __( 'Affiliate Registration', 'nxt-affiliate' ) ); ?></h2>
			<p><?php echo esc_html( $message ); ?></p>
			<?php if ( '' !== $action_label && '' !== $action_url ) : ?>
				<div class="nxtaf-form-actions">
					<a class="nxtaf-submit-button" href="<?php echo esc_url( $action_url ); ?>">
						<?php echo esc_html( $action_label ); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a text input field.
	 *
	 * @param string $name Field name.
	 * @param string $label Field label.
	 * @param string $type Input type.
	 * @param array  $values Current values.
	 * @param array  $errors Current errors.
	 * @return void
	 */
	protected static function render_input_field( $name, $label, $type, $values, $errors, $attributes = array() ) {
		$value = isset( $values[ $name ] ) ? $values[ $name ] : '';
		$attributes = is_array( $attributes ) ? $attributes : array();
		$attribute_markup = '';

		foreach ( $attributes as $attribute_name => $attribute_value ) {
			$attribute_name = sanitize_key( (string) $attribute_name );

			if ( '' === $attribute_name ) {
				continue;
			}

			if ( true === $attribute_value ) {
				$attribute_markup .= ' ' . esc_attr( $attribute_name );
				continue;
			}

			$attribute_markup .= sprintf(
				' %1$s="%2$s"',
				esc_attr( $attribute_name ),
				esc_attr( (string) $attribute_value )
			);
		}
		?>
		<div class="nxtaf-field <?php echo esc_attr( self::has_error( $name, $errors ) ? 'nxtaf-field--error' : '' ); ?>">
			<label for="nxtaf-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
			<input
				type="<?php echo esc_attr( $type ); ?>"
				id="nxtaf-<?php echo esc_attr( $name ); ?>"
				name="<?php echo esc_attr( $name ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				<?php echo $attribute_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute markup is escaped during construction. ?>
			/>
			<?php self::render_error( $name, $errors ); ?>
		</div>
		<?php
	}

	/**
	 * Render a select field.
	 *
	 * @param string $name Field name.
	 * @param string $label Field label.
	 * @param array  $options Options.
	 * @param array  $values Current values.
	 * @param array  $errors Current errors.
	 * @return void
	 */
	protected static function render_select_field( $name, $label, $options, $values, $errors ) {
		$current_value = isset( $values[ $name ] ) ? $values[ $name ] : '';
		?>
		<div class="nxtaf-field <?php echo esc_attr( self::has_error( $name, $errors ) ? 'nxtaf-field--error' : '' ); ?>">
			<label for="nxtaf-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
			<select id="nxtaf-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>">
				<option value=""><?php esc_html_e( 'Select', 'nxt-affiliate' ); ?></option>
				<?php foreach ( $options as $option_key => $option_label ) : ?>
					<option value="<?php echo esc_attr( $option_key ); ?>" <?php selected( $current_value, $option_key ); ?>>
						<?php echo esc_html( $option_label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<?php self::render_error( $name, $errors ); ?>
		</div>
		<?php
	}

	/**
	 * Render an error message.
	 *
	 * @param string $name Field name.
	 * @param array  $errors Errors.
	 * @return void
	 */
	protected static function render_error( $name, $errors ) {
		$message = isset( $errors[ $name ] ) ? $errors[ $name ] : '';
		?>
		<p class="nxtaf-inline-error" <?php echo '' === $message ? 'hidden' : ''; ?>>
			<?php echo esc_html( $message ); ?>
		</p>
		<?php
	}

	/**
	 * Determine whether a field has an error.
	 *
	 * @param string $name Field name.
	 * @param array  $errors Errors.
	 * @return bool
	 */
	protected static function has_error( $name, $errors ) {
		return ! empty( $errors[ $name ] );
	}

	/**
	 * Render the consent label with optional linked terms page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	protected static function render_terms_label( $view_data ) {
		$terms_page_url = isset( $view_data['terms_page_url'] ) ? (string) $view_data['terms_page_url'] : '';

		echo esc_html__( 'I agree to the ', 'nxt-affiliate' );

		if ( '' !== $terms_page_url ) {
			printf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( $terms_page_url ),
				esc_html__( 'Terms and Conditions', 'nxt-affiliate' )
			);
		} else {
			esc_html_e( 'Terms and Conditions', 'nxt-affiliate' );
		}

		echo esc_html__( ' *', 'nxt-affiliate' );
	}
}
