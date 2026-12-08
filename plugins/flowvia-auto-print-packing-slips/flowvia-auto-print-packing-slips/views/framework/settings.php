<?php
/**
 * Generic settings form rendered by Framework\Admin\SettingsPage.
 *
 * @var \Flowvia\AutoPrintPackingSlips\Framework\Admin\SettingsPage $flowvia_auto_print_packing_slips_page
 * @var string                                        $flowvia_auto_print_packing_slips_title
 * @var array                                         $flowvia_auto_print_packing_slips_sections
 * @var \Flowvia\AutoPrintPackingSlips\Framework\Settings           $flowvia_auto_print_packing_slips_settings
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap fv-wrap">
	<?php $flowvia_auto_print_packing_slips_page->brand_header( $flowvia_auto_print_packing_slips_page->title() ); ?>

	<form method="post" action="">
		<?php $flowvia_auto_print_packing_slips_page->nonce_html(); ?>

		<?php foreach ( $flowvia_auto_print_packing_slips_sections as $flowvia_auto_print_packing_slips_section_id => $flowvia_auto_print_packing_slips_section ) : ?>
			<h2 class="title"><?php echo esc_html( $flowvia_auto_print_packing_slips_section['title'] ); ?></h2>
			<?php if ( ! empty( $flowvia_auto_print_packing_slips_section['description'] ) ) : ?>
				<p><?php echo wp_kses_post( $flowvia_auto_print_packing_slips_section['description'] ); ?></p>
			<?php endif; ?>

			<table class="form-table" role="presentation">
				<?php
				foreach ( $flowvia_auto_print_packing_slips_section['fields'] as $flowvia_auto_print_packing_slips_key => $flowvia_auto_print_packing_slips_field ) :
					$flowvia_auto_print_packing_slips_type  = $flowvia_auto_print_packing_slips_field['type'] ?? 'text';
					$flowvia_auto_print_packing_slips_id    = 'fv-field-' . $flowvia_auto_print_packing_slips_key;
					$flowvia_auto_print_packing_slips_name  = $flowvia_auto_print_packing_slips_page->field_name( $flowvia_auto_print_packing_slips_key );
					$flowvia_auto_print_packing_slips_value = $flowvia_auto_print_packing_slips_settings->get( $flowvia_auto_print_packing_slips_key, $flowvia_auto_print_packing_slips_field['default'] ?? '' );
					?>
					<tr>
						<th scope="row">
							<label for="<?php echo esc_attr( $flowvia_auto_print_packing_slips_id ); ?>"><?php echo esc_html( $flowvia_auto_print_packing_slips_field['label'] ?? $flowvia_auto_print_packing_slips_key ); ?></label>
						</th>
						<td>
							<?php if ( 'checkbox' === $flowvia_auto_print_packing_slips_type ) : ?>
								<input type="hidden" name="<?php echo esc_attr( $flowvia_auto_print_packing_slips_name ); ?>" value="0">
								<label>
									<input type="checkbox" id="<?php echo esc_attr( $flowvia_auto_print_packing_slips_id ); ?>" name="<?php echo esc_attr( $flowvia_auto_print_packing_slips_name ); ?>" value="1" <?php checked( (bool) $flowvia_auto_print_packing_slips_value ); ?>>
									<?php echo esc_html( $flowvia_auto_print_packing_slips_field['checkbox_label'] ?? '' ); ?>
								</label>
							<?php elseif ( 'select' === $flowvia_auto_print_packing_slips_type ) : ?>
								<select id="<?php echo esc_attr( $flowvia_auto_print_packing_slips_id ); ?>" name="<?php echo esc_attr( $flowvia_auto_print_packing_slips_name ); ?>">
									<?php foreach ( $flowvia_auto_print_packing_slips_field['options'] ?? array() as $flowvia_auto_print_packing_slips_option_value => $flowvia_auto_print_packing_slips_option_label ) : ?>
										<option value="<?php echo esc_attr( (string) $flowvia_auto_print_packing_slips_option_value ); ?>" <?php selected( (string) $flowvia_auto_print_packing_slips_value, (string) $flowvia_auto_print_packing_slips_option_value ); ?>><?php echo esc_html( $flowvia_auto_print_packing_slips_option_label ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php elseif ( 'textarea' === $flowvia_auto_print_packing_slips_type ) : ?>
								<textarea class="large-text" rows="5" id="<?php echo esc_attr( $flowvia_auto_print_packing_slips_id ); ?>" name="<?php echo esc_attr( $flowvia_auto_print_packing_slips_name ); ?>"><?php echo esc_textarea( (string) $flowvia_auto_print_packing_slips_value ); ?></textarea>
							<?php elseif ( $flowvia_auto_print_packing_slips_settings->is_secret( $flowvia_auto_print_packing_slips_key ) || 'password' === $flowvia_auto_print_packing_slips_type ) : ?>
								<input type="password" class="regular-text" autocomplete="new-password" id="<?php echo esc_attr( $flowvia_auto_print_packing_slips_id ); ?>" name="<?php echo esc_attr( $flowvia_auto_print_packing_slips_name ); ?>" value=""
									placeholder="<?php echo $flowvia_auto_print_packing_slips_settings->has( $flowvia_auto_print_packing_slips_key ) ? esc_attr__( '•••••••• (saved – leave blank to keep)', 'flowvia-auto-print-packing-slips' ) : ''; ?>">
							<?php else : ?>
								<input type="<?php echo esc_attr( $flowvia_auto_print_packing_slips_type ); ?>" class="regular-text" id="<?php echo esc_attr( $flowvia_auto_print_packing_slips_id ); ?>" name="<?php echo esc_attr( $flowvia_auto_print_packing_slips_name ); ?>"
									value="<?php echo esc_attr( (string) $flowvia_auto_print_packing_slips_value ); ?>"
									<?php foreach ( array( 'placeholder', 'min', 'max', 'step' ) as $flowvia_auto_print_packing_slips_attribute ) : ?>
										<?php if ( isset( $flowvia_auto_print_packing_slips_field[ $flowvia_auto_print_packing_slips_attribute ] ) ) : ?>
											<?php echo esc_attr( $flowvia_auto_print_packing_slips_attribute ); ?>="<?php echo esc_attr( (string) $flowvia_auto_print_packing_slips_field[ $flowvia_auto_print_packing_slips_attribute ] ); ?>"
										<?php endif; ?>
									<?php endforeach; ?>>
							<?php endif; ?>

							<?php if ( ! empty( $flowvia_auto_print_packing_slips_field['description'] ) ) : ?>
								<p class="description"><?php echo wp_kses_post( $flowvia_auto_print_packing_slips_field['description'] ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
		<?php endforeach; ?>

		<?php submit_button(); ?>
	</form>
</div>
