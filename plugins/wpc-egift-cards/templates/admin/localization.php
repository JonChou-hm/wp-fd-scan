<?php
/**
 * Admin: Localization page.
 *
 * @var array $settings Current localization settings
 * @package WPC_Gift_Cards
 */
defined( 'ABSPATH' ) || exit;
?>

<form method="post" action="options.php">
	<?php settings_fields( 'wpcgc_localization_group' ); ?>

	<div class="wpcgc-card">
		<h2 class="wpcgc-card-title"><?php esc_html_e( 'Localization', 'wpc-egift-cards' ); ?></h2>
		<p class="wpcgc-card-desc"><?php esc_html_e( 'Customize frontend text labels. Leave blank to use default translations.', 'wpc-egift-cards' ); ?></p>

		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="wpcgc-archive-btn-text"><?php esc_html_e( 'Archive Button Text', 'wpc-egift-cards' ); ?></label>
				</th>
				<td>
					<input type="text" id="wpcgc-archive-btn-text" name="wpcgc_localization[archive_btn_text]"
					       value="<?php echo esc_attr( $settings['archive_btn_text'] ?? '' ); ?>"
					       class="regular-text" placeholder="<?php esc_attr_e( 'Read more', 'wpc-egift-cards' ); ?>" />
					<p class="description"><?php esc_html_e( 'Text for the Add to Cart button on shop/archive pages.', 'wpc-egift-cards' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Gift Card (Preview)', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_gift_card]" value="<?php echo esc_attr( $settings['loc_gift_card'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Gift Card', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'From (Preview)', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_preview_from]" value="<?php echo esc_attr( $settings['loc_preview_from'] ?? '' ); ?>" class="regular-text" placeholder="<?php /* translators: %s: sender name */
				esc_attr_e( 'From: %s', 'wpc-egift-cards' ); ?>" />
				<p class="description"><?php /* translators: %s: placeholder token for name */ esc_html_e( 'Use %s where the name should appear.', 'wpc-egift-cards' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'To (Preview)', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_preview_to]" value="<?php echo esc_attr( $settings['loc_preview_to'] ?? '' ); ?>" class="regular-text" placeholder="<?php /* translators: %s: recipient name */
				esc_attr_e( 'To: %s', 'wpc-egift-cards' ); ?>" />
				<p class="description"><?php /* translators: %s: placeholder token for name */ esc_html_e( 'Use %s where the name should appear.', 'wpc-egift-cards' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'GIFT CODE (Preview)', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_gift_code]" value="<?php echo esc_attr( $settings['loc_gift_code'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'GIFT CODE', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Preview Gift Card (Cart)', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_preview_gift_card]" value="<?php echo esc_attr( $settings['loc_preview_gift_card'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Preview Gift Card', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Choose a Header Image', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_choose_image]" value="<?php echo esc_attr( $settings['loc_choose_image'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Choose a Header Image', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Upload', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_upload]" value="<?php echo esc_attr( $settings['loc_upload'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Upload', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Select Amount', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_select_amount]" value="<?php echo esc_attr( $settings['loc_select_amount'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Select Amount', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Custom', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_custom]" value="<?php echo esc_attr( $settings['loc_custom'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Custom', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Recipient Details', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_recipient_details]" value="<?php echo esc_attr( $settings['loc_recipient_details'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Recipient Details', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Recipient Name Placeholder', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_recipient_name]" value="<?php echo esc_attr( $settings['loc_recipient_name'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Recipient name', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Recipient Email Placeholder', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_recipient_email]" value="<?php echo esc_attr( $settings['loc_recipient_email'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Recipient email *', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Personal Message', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_personal_message]" value="<?php echo esc_attr( $settings['loc_personal_message'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Personal Message', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( '(optional)', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_optional]" value="<?php echo esc_attr( $settings['loc_optional'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'optional', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Message Placeholder', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_message_placeholder]" value="<?php echo esc_attr( $settings['loc_message_placeholder'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Write a heartfelt message...', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Your Name', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_your_name]" value="<?php echo esc_attr( $settings['loc_your_name'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Your Name', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Your Name Placeholder', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_your_name_placeholder]" value="<?php echo esc_attr( $settings['loc_your_name_placeholder'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Your name', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Delivery Date', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_delivery_date]" value="<?php echo esc_attr( $settings['loc_delivery_date'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Delivery Date', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Send Immediately Placeholder', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_send_immediately]" value="<?php echo esc_attr( $settings['loc_send_immediately'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Send immediately', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php esc_html_e( 'Individual Use Only', 'wpc-egift-cards' ); ?></label></th>
				<td><input type="text" name="wpcgc_localization[loc_individual_use]" value="<?php echo esc_attr( $settings['loc_individual_use'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Individual use only (cannot be combined with other coupons).', 'wpc-egift-cards' ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label><?php /* translators: %s: discounted price the customer will pay */ esc_html_e( 'You\'ll pay %s', 'wpc-egift-cards' ); ?></label></th>
				<td>
					<input type="text" name="wpcgc_localization[loc_you_pay]" value="<?php echo esc_attr( $settings['loc_you_pay'] ?? '' ); ?>" class="regular-text" placeholder="<?php /* translators: %s: discounted price the customer will pay */
					esc_attr_e( 'You\'ll pay %s', 'wpc-egift-cards' ); ?>" />
					<p class="description"><?php /* translators: %s: placeholder token for price value */ esc_html_e( 'Use %s where the price should appear.', 'wpc-egift-cards' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label><?php /* translators: %s: number of days the gift card is valid */ esc_html_e( 'Valid for %s days...', 'wpc-egift-cards' ); ?></label></th>
				<td>
					<input type="text" name="wpcgc_localization[loc_valid_for]" value="<?php echo esc_attr( $settings['loc_valid_for'] ?? '' ); ?>" class="regular-text" placeholder="<?php /* translators: %s: number of days the gift card is valid */
					esc_attr_e( 'Valid for %s days after purchase or delivery date.', 'wpc-egift-cards' ); ?>" />
					<p class="description"><?php /* translators: %s: placeholder token for number of days */ esc_html_e( 'Use %s where the number of days should appear.', 'wpc-egift-cards' ); ?></p>
				</td>
			</tr>
		</table>
	</div>

	<div class="wpcgc-submit-row">
        <?php
        submit_button( esc_html__( 'Save Changes', 'wpc-egift-cards' ), 'primary', 'submit', false );

        if ( function_exists( 'wpc_last_saved' ) ) {
            wpc_last_saved( get_option( 'wpcgc_localization', [] ) );
        }
        ?>
		<a class="wpclever_export wpcgc-export-btn"
		   data-key="wpcgc_localization"
		   data-name="localization"
		   href="#"><span class="dashicons dashicons-database-export"></span> <?php esc_html_e( 'Import / Export', 'wpc-egift-cards' ); ?></a>
	</div>
</form>
