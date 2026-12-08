<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$groups = Quickout_Admin::get_manageable_field_groups();
$saved  = Quickout_Checkout_Fields::get_settings();
settings_errors( 'quickout' );
?>
<div class="wrap quickout-wrap">
	<?php
	Quickout_Admin::render_banner(
		'dashicons-forms',
		__( 'Checkout Fields', 'quickout' ),
		__( 'Enable, require, relabel, or hide WooCommerce checkout fields — applies to every Quickout checkout.', 'quickout' )
	);
	?>

	<div class="quickout-layout">
		<div>
			<form method="post">
				<?php wp_nonce_field( 'quickout_checkout_fields', 'quickout_checkout_fields_nonce' ); ?>

				<div class="quickout-card">
					<p>
						<?php esc_html_e( 'Leave "Custom Label" blank to keep WooCommerce\'s default text, or type any text in any language to replace it.', 'quickout' ); ?>
						<?php esc_html_e( 'The coupon field is a per-funnel setting now — turn it on/off from each Funnel\'s Products box.', 'quickout' ); ?>
					</p>
				</div>

				<?php foreach ( array( 'billing', 'shipping' ) as $group_key ) : ?>
					<?php if ( empty( $groups[ $group_key ] ) ) { continue; } ?>
					<div class="quickout-card">
						<h2 style="text-transform:capitalize;"><?php echo esc_html( $group_key ); ?></h2>
						<table class="widefat striped quickout-fields-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Field', 'quickout' ); ?></th>
									<th><?php esc_html_e( 'Custom Label', 'quickout' ); ?></th>
									<th><?php esc_html_e( 'Enabled', 'quickout' ); ?></th>
									<th><?php esc_html_e( 'Required', 'quickout' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $groups[ $group_key ] as $field_key => $field ) : ?>
									<?php
									$field_saved  = isset( $saved[ $group_key ][ $field_key ] ) ? $saved[ $group_key ][ $field_key ] : array();
									$enabled      = array_key_exists( 'enabled', $field_saved ) ? $field_saved['enabled'] : true;
									$required     = array_key_exists( 'required', $field_saved ) ? $field_saved['required'] : ! empty( $field['required'] );
									$custom_label = isset( $field_saved['label'] ) ? $field_saved['label'] : '';
									?>
									<tr>
										<td><strong><?php echo esc_html( isset( $field['label'] ) ? $field['label'] : $field_key ); ?></strong></td>
										<td>
											<input type="text" class="regular-text" placeholder="<?php echo esc_attr( isset( $field['label'] ) ? $field['label'] : $field_key ); ?>" name="quickout_fields[<?php echo esc_attr( $group_key ); ?>][<?php echo esc_attr( $field_key ); ?>][label]" value="<?php echo esc_attr( $custom_label ); ?>" />
										</td>
										<td>
											<label class="quickout-toggle">
												<input type="checkbox" name="quickout_fields[<?php echo esc_attr( $group_key ); ?>][<?php echo esc_attr( $field_key ); ?>][enabled]" <?php checked( $enabled ); ?> />
											</label>
										</td>
										<td>
											<label class="quickout-toggle">
												<input type="checkbox" name="quickout_fields[<?php echo esc_attr( $group_key ); ?>][<?php echo esc_attr( $field_key ); ?>][required]" <?php checked( $required ); ?> />
											</label>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endforeach; ?>

				<?php submit_button( __( 'Save Field Settings', 'quickout' ) ); ?>
			</form>
		</div>

		<div>
			<?php Quickout_Admin::render_sidebar(); ?>
		</div>
	</div>
</div>
