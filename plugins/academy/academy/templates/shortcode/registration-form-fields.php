<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
?>

<?php
foreach ( $fields as $academy_field ) {
	?>
	<div class="academy-row">
	<?php
	foreach ( $academy_field['fields'] as $academy_col ) {
		// Check if the field is marked as pro and Academy Pro is not active
		if ( count( $allow_fields ) && ! in_array( $academy_col['name'], $allow_fields, true ) ) {
			continue; // Skip this field
		}
		?>
			<div class="academy-col academy-form-group">
			<?php if ( isset( $academy_col['type'] ) && in_array( $academy_col['type'], $common_fields, true ) ) : ?>
					<label for="academy_<?php echo esc_attr( $academy_col['name'] ); ?>">
						<?php echo esc_html( $academy_col['label'] ); ?>
						<?php if ( ! empty( $academy_col['add_link'] ) && ! empty( $academy_col['link_label'] ) && ! empty( $academy_col['link_url'] ) ) : ?>
							<a href="<?php echo esc_url( $academy_col['link_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="academy-field-link">
								<?php echo esc_html( $academy_col['link_label'] ); ?>
							</a>
						<?php endif; ?>
					</label>
					<div>
						<input
								id="academy_<?php echo esc_attr( $academy_col['name'] ); ?>"
								class="academy-form-control<?php echo esc_attr( 'file' === $academy_col['type'] ? '-file' : '' ); ?>"
								type="<?php echo esc_attr( $academy_col['type'] ); ?>"
								name="<?php echo esc_attr( $academy_col['name'] ); ?>"
								placeholder="<?php echo esc_attr( $academy_col['placeholder'] ); ?>"
							<?php if ( $academy_col['is_required'] ) :
								?> required <?php endif; ?>
						/>
						<?php if ( ( 'password' === $academy_col['type'] ) && ( 'password' === $academy_col['name'] ) ) : ?>
							<span id="password-icon" class="toggle-password academy-icon academy-icon--eye"></span>
						<?php endif; ?>
						<?php if ( ( 'password' === $academy_col['type'] ) && ( 'confirm-password' === $academy_col['name'] ) ) : ?>
							<span id="confirm-password-icon" class="toggle-password academy-icon academy-icon--eye"></span>
						<?php endif; ?>
					</div>
				<?php elseif ( isset( $academy_col['type'] ) && 'textarea' === $academy_col['type'] ) : ?>
					<label for="academy_<?php echo esc_attr( $academy_col['name'] ); ?>">
						<?php echo esc_html( $academy_col['label'] ); ?>
						<?php if ( ! empty( $academy_col['add_link'] ) && ! empty( $academy_col['link_label'] ) && ! empty( $academy_col['link_url'] ) ) : ?>
							<a href="<?php echo esc_url( $academy_col['link_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="academy-field-link">
								<?php echo esc_html( $academy_col['link_label'] ); ?>
							</a>
						<?php endif; ?>
					</label>
					<textarea
							id="academy_<?php echo esc_attr( $academy_col['name'] ); ?>"
							class="academy-form-control"
							name="<?php echo esc_attr( $academy_col['name'] ); ?>"
							placeholder="<?php echo esc_attr( $academy_col['placeholder'] ); ?>"
							<?php if ( $academy_col['is_required'] ) :
								?> required <?php endif; ?>
						></textarea>

				<?php elseif ( isset( $academy_col['type'] ) && 'checkbox' === $academy_col['type'] ) : ?>
					<label for="academy_<?php echo esc_attr( $academy_col['name'] ); ?>">
						<?php echo esc_html( $academy_col['label'] ); ?>
						<?php if ( ! empty( $academy_col['add_link'] ) && ! empty( $academy_col['link_label'] ) && ! empty( $academy_col['link_url'] ) ) : ?>
							<a href="<?php echo esc_url( $academy_col['link_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="academy-field-link">
								<?php echo esc_html( $academy_col['link_label'] ); ?>
							</a>
						<?php endif; ?>
					</label>
					<?php
					if ( ! empty( $academy_col['options'] ) ) :
						foreach ( $academy_col['options'] as $academy_option ) : ?>
								<div class="academy-form-check">
									<label class="academy-form-check-label">
										<input class="academy-form-check-input"
										type="checkbox"
										value="<?php echo esc_attr( $academy_option['value'] ); ?>"
										id="<?php echo esc_attr( $academy_option['value'] ); ?>"
										name="<?php echo esc_attr( $academy_col['name'] ); ?>"
										>
										<?php echo esc_attr( $academy_option['label'] ); ?>
									</label>
								</div>
							<?php
							endforeach;
						endif;
					?>


				<?php elseif ( isset( $academy_col['type'] ) && 'radio' === $academy_col['type'] ) : ?>
					<label for="academy_<?php echo esc_attr( $academy_col['name'] ); ?>">
						<?php echo esc_html( $academy_col['label'] ); ?>
						<?php if ( ! empty( $academy_col['add_link'] ) && ! empty( $academy_col['link_label'] ) && ! empty( $academy_col['link_url'] ) ) : ?>
							<a href="<?php echo esc_url( $academy_col['link_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="academy-field-link">
								<?php echo esc_html( $academy_col['link_label'] ); ?>
							</a>
						<?php endif; ?>
					</label>
					<?php foreach ( $academy_col['options'] as $academy_option ) : ?>
						<div class="academy-form-check">
							<label class="academy-form-check-label">
								<input class="academy-form-check-input"
								type="radio"
								value="<?php echo esc_attr( $academy_option['value'] ); ?>"
								id="<?php echo esc_attr( $academy_option['value'] ); ?>"
								name="<?php echo esc_attr( $academy_col['name'] ); ?>"
								>
								<?php echo esc_attr( $academy_option['label'] ); ?>
							</label>
						</div>
					<?php endforeach; ?>

				<?php elseif ( isset( $academy_col['type'] ) && 'select' === $academy_col['type'] ) : ?>
					<label for="academy_<?php echo esc_attr( $academy_col['name'] ); ?>">
						<?php echo esc_html( $academy_col['label'] ); ?>
						<?php if ( ! empty( $academy_col['add_link'] ) && ! empty( $academy_col['link_label'] ) && ! empty( $academy_col['link_url'] ) ) : ?>
							<a href="<?php echo esc_url( $academy_col['link_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="academy-field-link">
								<?php echo esc_html( $academy_col['link_label'] ); ?>
							</a>
						<?php endif; ?>
					</label>
					<select class="academy-custom-select"
							name="<?php echo esc_attr( $academy_col['name'] ); ?>"
							>
						<?php foreach ( $academy_col['options'] as $academy_option ) : ?>
							<option value="<?php echo esc_attr( $academy_option['value'] ); ?>">
								<?php echo esc_attr( $academy_option['label'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php elseif ( isset( $academy_col['type'] ) && 'button' === $academy_col['type'] ) : ?>
					<?php do_action( 'academy/templates/' . $type . '_reg_form_before_submit' ); ?>
					<button class="academy-btn academy-btn--bg-purple"
					type="submit"><?php echo esc_html( $academy_col['label'] ); ?></button>
				<?php endif; ?>
			</div>
			<?php
	}//end foreach
	?>
	</div>
	<?php
}//end foreach
