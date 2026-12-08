<?php
/**
 * Admin: Settings page.
 *
 * @var array $settings Current settings
 * @package WPC_Gift_Cards
 */
defined( 'ABSPATH' ) || exit;
?>

<form method="post" action="options.php">
	<?php settings_fields( 'wpcgc_settings_group' ); ?>

	<!-- Code Settings -->
	<div class="wpcgc-card">
		<h2 class="wpcgc-card-title"><?php esc_html_e( 'Gift Card Codes', 'wpc-egift-cards' ); ?></h2>
		<p class="wpcgc-card-desc"><?php esc_html_e( 'Control how gift card codes are generated and formatted.', 'wpc-egift-cards' ); ?></p>

		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="wpcgc-code-length"><?php esc_html_e( 'Code Length', 'wpc-egift-cards' ); ?></label>
				</th>
				<td>
					<input type="number" id="wpcgc-code-length" name="wpcgc_settings[code_length]"
					       value="<?php echo esc_attr( $settings['code_length'] ); ?>"
					       min="8" max="20" class="small-text" />
					<p class="description"><?php esc_html_e( 'Number of characters in generated codes (8-20).', 'wpc-egift-cards' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="wpcgc-code-prefix"><?php esc_html_e( 'Prefix', 'wpc-egift-cards' ); ?></label>
				</th>
				<td>
					<input type="text" id="wpcgc-code-prefix" name="wpcgc_settings[code_prefix]"
					       value="<?php echo esc_attr( $settings['code_prefix'] ); ?>"
					       class="small-text" maxlength="6" placeholder="e.g. GC" />
					<p class="description"><?php esc_html_e( 'Optional prefix prepended to all codes. Grouped: PREFIX-XXXX-XXXX. Plain: PREFIXXXXXXXX.', 'wpc-egift-cards' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="wpcgc-code-format"><?php esc_html_e( 'Code Format', 'wpc-egift-cards' ); ?></label>
				</th>
				<td>
					<select id="wpcgc-code-format" name="wpcgc_settings[code_format]">
						<option value="grouped" <?php selected( $settings['code_format'], 'grouped' ); ?>>
							<?php esc_html_e( 'Grouped (XXXX-XXXX-XXXX)', 'wpc-egift-cards' ); ?>
						</option>
						<option value="plain" <?php selected( $settings['code_format'], 'plain' ); ?>>
							<?php esc_html_e( 'Plain (XXXXXXXXXXXX)', 'wpc-egift-cards' ); ?>
						</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="wpcgc-message-max-length"><?php esc_html_e( 'Message Max Length', 'wpc-egift-cards' ); ?></label>
				</th>
				<td>
					<input type="number" id="wpcgc-message-max-length" name="wpcgc_settings[message_max_length]"
					       value="<?php echo esc_attr( $settings['message_max_length'] ); ?>"
					       min="1" max="500" class="small-text" />
					<p class="description"><?php esc_html_e( 'Maximum number of characters allowed in the gift card message (max 500).', 'wpc-egift-cards' ); ?></p>
				</td>
			</tr>
		</table>
	</div>

	<!-- Features -->
	<div class="wpcgc-card">
		<h2 class="wpcgc-card-title"><?php esc_html_e( 'Features', 'wpc-egift-cards' ); ?></h2>
		<p class="wpcgc-card-desc"><?php esc_html_e( 'Enable or disable premium gift card features.', 'wpc-egift-cards' ); ?></p>

		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Scheduled Delivery', 'wpc-egift-cards' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="wpcgc_settings[enable_scheduling]" value="yes"
							<?php checked( $settings['enable_scheduling'], 'yes' ); ?> />
						<?php esc_html_e( 'Allow customers to choose a future delivery date.', 'wpc-egift-cards' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Display Preview in Gallery', 'wpc-egift-cards' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="wpcgc_settings[preview_in_gallery]" value="yes"
							<?php checked( $settings['preview_in_gallery'] ?? 'no', 'yes' ); ?> />
						<?php esc_html_e( 'Move the gift card live preview into the product image gallery area.', 'wpc-egift-cards' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Auto-select First Amount', 'wpc-egift-cards' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="wpcgc_settings[auto_select_amount]" value="yes"
							<?php checked( $settings['auto_select_amount'] ?? 'no', 'yes' ); ?> />
						<?php esc_html_e( 'Automatically select the first predefined amount when opening the product page.', 'wpc-egift-cards' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Coupon Restrictions', 'wpc-egift-cards' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="wpcgc_settings[disable_coupons]" value="yes"
							<?php checked( $settings['disable_coupons'] ?? 'no', 'yes' ); ?> />
						<?php esc_html_e( 'Prevent customers from applying discount coupons when purchasing gift cards.', 'wpc-egift-cards' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Use Gift Card to Buy Gift Card', 'wpc-egift-cards' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="wpcgc_settings[allow_gc_purchase]" value="yes"
							<?php checked( $settings['allow_gc_purchase'] ?? 'no', 'yes' ); ?> />
						<?php esc_html_e( 'Allow customers to use gift cards when purchasing gift card products.', 'wpc-egift-cards' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Disabled by default to prevent buying gift cards with gift cards to extend expiration dates.', 'wpc-egift-cards' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wpcgc-reminder-days"><?php esc_html_e( 'Expiration Reminder', 'wpc-egift-cards' ); ?></label>
				</th>
				<td>
					<select id="wpcgc-reminder-days" name="wpcgc_settings[reminder_days]">
						<option value="disable" <?php selected( $settings['reminder_days'] ?? 'disable', 'disable' ); ?>><?php esc_html_e( 'Disable', 'wpc-egift-cards' ); ?></option>
						<option value="7" <?php selected( $settings['reminder_days'] ?? 'disable', '7' ); ?>><?php esc_html_e( '7 days before', 'wpc-egift-cards' ); ?></option>
						<option value="5" <?php selected( $settings['reminder_days'] ?? 'disable', '5' ); ?>><?php esc_html_e( '5 days before', 'wpc-egift-cards' ); ?></option>
						<option value="3" <?php selected( $settings['reminder_days'] ?? 'disable', '3' ); ?>><?php esc_html_e( '3 days before', 'wpc-egift-cards' ); ?></option>
						<option value="1" <?php selected( $settings['reminder_days'] ?? 'disable', '1' ); ?>><?php esc_html_e( '1 day before', 'wpc-egift-cards' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Send an email reminder to the recipient before the gift card expires.', 'wpc-egift-cards' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'QR Code', 'wpc-egift-cards' ); ?></th>
				<td>
					<label class="wpcgc-disabled">
						<input type="checkbox" name="wpcgc_settings[enable_qr]" value="yes" disabled="disabled" />
						<?php esc_html_e( 'Enable QR code for gift cards to allow easy redemption.', 'wpc-egift-cards' ); ?>
					</label>
					<span class="wpcgc-premium-notice">(<?php echo wp_kses_post( __( 'Available in <a href="https://wpclever.net/downloads/wpc-gift-cards/" target="_blank">Premium</a>', 'wpc-egift-cards' ) ); ?>)</span>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'PDF Gift Card', 'wpc-egift-cards' ); ?></th>
				<td>
					<label class="wpcgc-disabled">
						<input type="checkbox" name="wpcgc_settings[enable_pdf]" value="yes" disabled="disabled" />
						<?php esc_html_e( 'Attach a PDF version of the gift card to emails and allow downloading.', 'wpc-egift-cards' ); ?>
					</label>
					<span class="wpcgc-premium-notice">(<?php echo wp_kses_post( __( 'Available in <a href="https://wpclever.net/downloads/wpc-gift-cards/" target="_blank">Premium</a>', 'wpc-egift-cards' ) ); ?>)</span>
				</td>
			</tr>
		</table>
	</div>

	<div class="wpcgc-submit-row">
        <?php
        submit_button( esc_html__( 'Save Changes', 'wpc-egift-cards' ), 'primary', 'submit', false );

        if ( function_exists( 'wpc_last_saved' ) ) {
            wpc_last_saved( get_option( 'wpcgc_settings', [] ) );
        }
        ?>
		<a class="wpclever_export wpcgc-export-btn"
		   data-key="wpcgc_settings"
		   data-name="settings"
		   href="#"><span class="dashicons dashicons-database-export"></span> <?php esc_html_e( 'Import / Export', 'wpc-egift-cards' ); ?></a>
	</div>
</form>
