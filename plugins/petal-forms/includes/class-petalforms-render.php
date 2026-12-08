<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a form's HTML on the front end and validates submitted data
 * server-side (never trust the browser).
 */
class PetalForms_Render {

	/**
	 * @param array $form Row from PetalForms_DB::get_form().
	 */
	public static function render_form( $form ) {
		if ( empty( $form ) || empty( $form['fields'] ) ) {
			return '<p>' . esc_html__( 'This form has no fields yet.', 'petal-forms' ) . '</p>';
		}

		$form_id = (int) $form['id'];
		ob_start();
		?>
		<form class="petalforms-form" method="post" novalidate
			data-form-id="<?php echo esc_attr( $form_id ); ?>"
			enctype="multipart/form-data">

			<div class="petalforms-message" style="display:none;"></div>

			<?php foreach ( $form['fields'] as $field ) : ?>
				<?php echo self::render_field( $field, $form_id ); // phpcs:ignore ?>
			<?php endforeach; ?>

			<?php
			// Honeypot — hidden from humans via CSS, bots tend to fill every input.
			?>
			<div class="petalforms-hp-wrap" aria-hidden="true">
				<label for="qf_hp_<?php echo esc_attr( $form_id ); ?>"><?php esc_html_e( 'Leave this field empty', 'petal-forms' ); ?></label>
				<input type="text" tabindex="-1" autocomplete="off"
					id="qf_hp_<?php echo esc_attr( $form_id ); ?>"
					name="petalforms_hp" value="">
			</div>

			<input type="hidden" name="petalforms_form_id" value="<?php echo esc_attr( $form_id ); ?>">
			<?php wp_nonce_field( 'petalforms_submit_' . $form_id, 'petalforms_nonce' ); ?>

			<?php
			$qf_options = get_option( 'petalforms_settings', array() );
			if ( ! empty( $qf_options['recaptcha_site_key'] ) ) :
				?>
				<div class="g-recaptcha" data-sitekey="<?php echo esc_attr( $qf_options['recaptcha_site_key'] ); ?>"></div>
			<?php endif; ?>

			<button type="submit" class="petalforms-submit-btn">
				<?php echo esc_html( $form['settings']['submit_label'] ?? __( 'Submit', 'petal-forms' ) ); ?>
			</button>
		</form>
		<?php
		return ob_get_clean();
	}

	public static function render_field( $field, $form_id ) {
		$type       = $field['type'] ?? 'text';
		$key        = $field['id'];
		$name       = 'petalforms_field[' . $key . ']';
		$field_id   = 'qf_' . $form_id . '_' . $key;
		$label      = $field['label'] ?? '';
		$required   = ! empty( $field['required'] );
		$placeholder = $field['placeholder'] ?? '';

		ob_start();
		?>
		<div class="petalforms-field petalforms-field-<?php echo esc_attr( $type ); ?>" data-field-id="<?php echo esc_attr( $key ); ?>">
			<?php if ( 'html' !== $type && 'hidden' !== $type ) : ?>
				<label for="<?php echo esc_attr( $field_id ); ?>">
					<?php echo esc_html( $label ); ?>
					<?php if ( $required ) : ?><span class="petalforms-required">*</span><?php endif; ?>
				</label>
			<?php endif; ?>

			<?php switch ( $type ) :
				case 'textarea': ?>
					<textarea id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
						placeholder="<?php echo esc_attr( $placeholder ); ?>" rows="5"
						<?php echo $required ? 'required' : ''; ?>></textarea>
					<?php break;

				case 'dropdown': ?>
					<select id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php echo $required ? 'required' : ''; ?>>
						<option value=""><?php esc_html_e( '— Select —', 'petal-forms' ); ?></option>
						<?php foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) : ?>
							<option value="<?php echo esc_attr( $choice ); ?>"><?php echo esc_html( $choice ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php break;

				case 'radio': ?>
					<div class="petalforms-choices">
						<?php foreach ( (array) ( $field['choices'] ?? array() ) as $i => $choice ) : ?>
							<label class="petalforms-choice">
								<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $choice ); ?>"
									<?php echo ( $required && 0 === $i ) ? 'required' : ''; ?>>
								<?php echo esc_html( $choice ); ?>
							</label>
						<?php endforeach; ?>
					</div>
					<?php break;

				case 'checkbox': ?>
					<div class="petalforms-choices">
						<?php foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) : ?>
							<label class="petalforms-choice">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $choice ); ?>">
								<?php echo esc_html( $choice ); ?>
							</label>
						<?php endforeach; ?>
					</div>
					<?php break;

				case 'file': ?>
					<input type="file" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
						<?php echo $required ? 'required' : ''; ?>>
					<?php break;

				case 'hidden': ?>
					<input type="hidden" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
						value="<?php echo esc_attr( $field['default'] ?? '' ); ?>">
					<?php break;

				case 'html': ?>
					<div class="petalforms-html-block"><?php echo wp_kses_post( $field['content'] ?? '' ); ?></div>
					<?php break;

				case 'date': ?>
					<input type="date" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
						<?php echo $required ? 'required' : ''; ?>>
					<?php break;

				case 'time': ?>
					<input type="time" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
						<?php echo $required ? 'required' : ''; ?>>
					<?php break;

				case 'number': ?>
					<input type="number" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"
						<?php echo isset( $field['min'] ) && '' !== $field['min'] ? 'min="' . esc_attr( $field['min'] ) . '"' : ''; ?>
						<?php echo isset( $field['max'] ) && '' !== $field['max'] ? 'max="' . esc_attr( $field['max'] ) . '"' : ''; ?>
						<?php echo $required ? 'required' : ''; ?>>
					<?php break;

				case 'phone': ?>
					<input type="tel" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
						placeholder="<?php echo esc_attr( $placeholder ?: '(555) 555-5555' ); ?>"
						pattern="^[0-9+()\-\s.]{7,20}$"
						<?php echo $required ? 'required' : ''; ?>>
					<?php break;

				case 'email': ?>
					<input type="email" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"
						<?php echo $required ? 'required' : ''; ?>>
					<?php break;

				default: ?>
					<input type="text" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"
						<?php echo $required ? 'required' : ''; ?>>
					<?php break;
			endswitch; ?>
			<div class="petalforms-field-error" role="alert"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Validate + sanitize posted data against the form definition.
	 *
	 * @return array { valid: bool, errors: array<field_id,string>, data: array<field_id,mixed> }
	 */
	public static function validate_submission( $form, $posted ) {
		$errors = array();
		$data   = array();

		foreach ( $form['fields'] as $field ) {
			$key      = $field['id'];
			$type     = $field['type'] ?? 'text';
			$required = ! empty( $field['required'] );
			$label    = $field['label'] ?? $key;
			$raw      = $posted[ $key ] ?? '';

			if ( 'hidden' === $type ) {
				$data[ $key ] = sanitize_text_field( wp_unslash( $raw ) );
				continue;
			}
			if ( 'html' === $type ) {
				continue; // Nothing to collect.
			}

			if ( 'checkbox' === $type ) {
				$vals = is_array( $raw ) ? array_map( 'sanitize_text_field', wp_unslash( $raw ) ) : array();
				if ( $required && empty( $vals ) ) {
					$errors[ $key ] = sprintf( __( '%s is required.', 'petal-forms' ), $label );
				}
				$data[ $key ] = $vals;
				continue;
			}

			$value = is_array( $raw ) ? '' : sanitize_text_field( wp_unslash( $raw ) );

			if ( $required && '' === trim( (string) $value ) ) {
				$errors[ $key ] = sprintf( __( '%s is required.', 'petal-forms' ), $label );
				$data[ $key ]   = $value;
				continue;
			}

			if ( '' !== $value ) {
				switch ( $type ) {
					case 'email':
						if ( ! is_email( $value ) ) {
							$errors[ $key ] = sprintf( __( 'Please enter a valid email for %s.', 'petal-forms' ), $label );
						}
						break;
					case 'phone':
						if ( ! preg_match( '/^[0-9+()\-\s.]{7,20}$/', $value ) ) {
							$errors[ $key ] = sprintf( __( 'Please enter a valid phone number for %s.', 'petal-forms' ), $label );
						}
						break;
					case 'number':
						if ( ! is_numeric( $value ) ) {
							$errors[ $key ] = sprintf( __( '%s must be a number.', 'petal-forms' ), $label );
						} else {
							if ( isset( $field['min'] ) && '' !== $field['min'] && (float) $value < (float) $field['min'] ) {
								$errors[ $key ] = sprintf( __( '%1$s must be at least %2$s.', 'petal-forms' ), $label, $field['min'] );
							}
							if ( isset( $field['max'] ) && '' !== $field['max'] && (float) $value > (float) $field['max'] ) {
								$errors[ $key ] = sprintf( __( '%1$s must be at most %2$s.', 'petal-forms' ), $label, $field['max'] );
							}
						}
						break;
					case 'date':
						if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
							$errors[ $key ] = sprintf( __( 'Please enter a valid date for %s.', 'petal-forms' ), $label );
						}
						break;
					case 'time':
						if ( ! preg_match( '/^\d{2}:\d{2}(:\d{2})?$/', $value ) ) {
							$errors[ $key ] = sprintf( __( 'Please enter a valid time for %s.', 'petal-forms' ), $label );
						}
						break;
					case 'dropdown':
					case 'radio':
						$choices = (array) ( $field['choices'] ?? array() );
						if ( ! in_array( $value, $choices, true ) ) {
							$errors[ $key ] = sprintf( __( 'Please choose a valid option for %s.', 'petal-forms' ), $label );
						}
						break;
					case 'textarea':
						$value = sanitize_textarea_field( wp_unslash( $raw ) );
						break;
				}
			}

			$data[ $key ] = $value;
		}

		return array(
			'valid'  => empty( $errors ),
			'errors' => $errors,
			'data'   => $data,
		);
	}
}
