<?php
/**
 * Gift card purchase form on single product page.
 *
 * Variables available:
 * @var array  $amounts      Available denominations
 * @var bool   $allow_custom Whether custom amounts are allowed
 * @var string $custom_min   Minimum custom amount
 * @var string $custom_max   Maximum custom amount
 *
 * @package WPC_Gift_Cards
 */

defined('ABSPATH') || exit;

$product_id = get_the_ID();
$header_images = get_post_meta($product_id, '_wpcgc_header_images', true) ?: [];
$allow_upload = get_post_meta($product_id, '_wpcgc_allow_upload', true) === 'yes';
$first_img_url = '';
if (!empty($header_images)) {
	$first_img_url = wp_get_attachment_image_url($header_images[0], 'large') ?: '';
}
$is_quickview = wp_doing_ajax() || isset($_GET['wc-ajax']) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wpcgc-gift-card-form" data-product-id="<?php echo esc_attr($product_id); ?>" data-is-quickview="<?php echo esc_attr($is_quickview); ?>">
	<!-- Live Preview -->
	<div class="wpcgc-preview-wrap" id="wpcgc-preview-wrap" data-product-id="<?php echo esc_attr($product_id); ?>">
		<div class="wpcgc-preview-card" id="wpcgc-preview-card">
			<div class="wpcgc-preview-banner" id="wpcgc-preview-banner">
				<?php if ($first_img_url): ?>
					<img src="<?php echo esc_url($first_img_url); ?>" alt="" class="wpcgc-preview-banner-img"
						id="wpcgc-preview-banner-img" />
				<?php else: ?>
					<div class="wpcgc-preview-banner-placeholder" id="wpcgc-preview-banner-placeholder">🎁</div>
				<?php endif; ?>
			</div>
			<div class="wpcgc-preview-body">
				<div class="wpcgc-preview-header-row">
					<span class="wpcgc-preview-label"><?php echo esc_html( Wpcgc::t( 'loc_gift_card', __( 'Gift Card', 'wpc-egift-cards' ) ) ); ?></span>
					<span class="wpcgc-preview-amount"
						id="wpcgc-preview-amount"><?php echo wp_kses_post(wc_price(0)); ?></span>
				</div>
				<div class="wpcgc-preview-details">
					<div class="wpcgc-preview-from-to">
						<span class="wpcgc-preview-row" id="wpcgc-preview-from"></span>
						<span class="wpcgc-preview-row" id="wpcgc-preview-to"></span>
					</div>
					<div class="wpcgc-preview-row wpcgc-preview-row--msg" id="wpcgc-preview-message"></div>
				</div>
				<div class="wpcgc-preview-code-wrap">
					<div class="wpcgc-preview-code">
						<span
							class="wpcgc-preview-code-label"><?php echo esc_html( Wpcgc::t( 'loc_gift_code', __( 'GIFT CODE', 'wpc-egift-cards' ) ) ); ?></span>
						<span class="wpcgc-preview-code-value">XXXX-XXXX-XXXX</span>
					</div>
					<?php
					if ( Wpcgc::is_qr_enabled() ) :
					?>
					<svg class="wpcgc-preview-qr" viewBox="0 0 56 56" fill="none" xmlns="http://www.w3.org/2000/svg">
						<!-- QR top-left finder -->
						<rect x="2" y="2" width="18" height="18" rx="2" stroke="currentColor" stroke-width="2"
							fill="none" />
						<rect x="6" y="6" width="10" height="10" rx="1" fill="currentColor" />
						<!-- QR top-right finder -->
						<rect x="36" y="2" width="18" height="18" rx="2" stroke="currentColor" stroke-width="2"
							fill="none" />
						<rect x="40" y="6" width="10" height="10" rx="1" fill="currentColor" />
						<!-- QR bottom-left finder -->
						<rect x="2" y="36" width="18" height="18" rx="2" stroke="currentColor" stroke-width="2"
							fill="none" />
						<rect x="6" y="40" width="10" height="10" rx="1" fill="currentColor" />
						<!-- QR data dots -->
						<rect x="24" y="4" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="24" y="12" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="30" y="8" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="24" y="24" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="30" y="24" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="36" y="24" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="24" y="30" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="44" y="24" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="24" y="36" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="30" y="36" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="36" y="36" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="44" y="36" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="36" y="44" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="44" y="44" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="48" y="48" width="4" height="4" rx="0.5" fill="currentColor" />
						<rect x="30" y="48" width="4" height="4" rx="0.5" fill="currentColor" />
					</svg>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>

	<!-- Header Image Chooser -->
	<?php if (!empty($header_images) || $allow_upload): ?>
		<div class="wpcgc-form-section">
			<label class="wpcgc-form-label"><?php echo esc_html( Wpcgc::t( 'loc_choose_image', __( 'Choose a Header Image', 'wpc-egift-cards' ) ) ); ?></label>
			<div class="wpcgc-design-gallery">
				<?php foreach ($header_images as $i => $img_id):
					$img_url = wp_get_attachment_image_url($img_id, 'medium');
					if (!$img_url)
						continue;
					?>
					<div class="wpcgc-design-item<?php echo $i === 0 ? ' wpcgc-design-item--active' : ''; ?>"
						data-img-url="<?php echo esc_url(wp_get_attachment_image_url($img_id, 'large')); ?>"
						data-img-id="<?php echo esc_attr($img_id); ?>">
						<div class="wpcgc-design-swatch">
							<img src="<?php echo esc_url($img_url); ?>" alt="" />
						</div>
					</div>
				<?php endforeach; ?>

				<?php if ($allow_upload): ?>
					<div class="wpcgc-design-item wpcgc-design-item--upload" id="wpcgc-upload-trigger">
						<div class="wpcgc-design-swatch wpcgc-design-swatch--upload">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5"
								stroke-linecap="round" stroke-linejoin="round">
								<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
								<polyline points="17 8 12 3 7 8" />
								<line x1="12" y1="3" x2="12" y2="15" />
							</svg>
							<span class="wpcgc-design-name"><?php echo esc_html( Wpcgc::t( 'loc_upload', __( 'Upload', 'wpc-egift-cards' ) ) ); ?></span>
						</div>
					</div>
					<input type="file" id="wpcgc-upload-input" accept="image/*" class="wpcgc-upload-hidden" />
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>
	<input type="hidden" name="wpcgc_image_id"
		value="<?php echo esc_attr(!empty($header_images) ? $header_images[0] : 0); ?>" />

	<!-- Amount Selection -->
	<div class="wpcgc-form-section">
		<label class="wpcgc-form-label"><?php echo esc_html( Wpcgc::t( 'loc_select_amount', __( 'Select Amount', 'wpc-egift-cards' ) ) ); ?></label>
		<div class="wpcgc-amounts">
			<?php foreach ($amounts as $amount => $price): ?>
				<label class="wpcgc-amount-option">
					<input type="radio" name="wpcgc_amount" value="<?php echo esc_attr($amount); ?>"
						class="wpcgc-amount-radio" data-price="<?php echo esc_attr($price); ?>" />
					<span class="wpcgc-amount-label">
						<?php if ($amount != $price): ?>
							<del><?php echo wp_kses_post(wc_price($amount)); ?></del>
							<ins><?php echo wp_kses_post(wc_price($price)); ?></ins>
						<?php else: ?>
							<?php echo wp_kses_post(wc_price($amount)); ?>
						<?php endif; ?>
					</span>
				</label>
			<?php endforeach; ?>

			<?php if ($allow_custom): ?>
				<label class="wpcgc-amount-option wpcgc-amount-option--custom">
					<input type="radio" name="wpcgc_amount" value="custom" class="wpcgc-amount-radio" data-custom="1" />
					<span class="wpcgc-amount-label"><?php echo esc_html( Wpcgc::t( 'loc_custom', __( 'Custom', 'wpc-egift-cards' ) ) ); ?></span>
					<span class="wpcgc-custom-inline" style="display:none;">
						<!-- Add currency symbol -->
						<span class="wpcgc-custom-currency"><?php echo esc_html( get_woocommerce_currency_symbol() ); ?></span>
						<input type="number" name="wpcgc_custom_amount" class="wpcgc-custom-amount-input"
							placeholder="<?php esc_attr_e('0', 'wpc-egift-cards'); ?>"
							min="<?php echo esc_attr($custom_min ?: '1'); ?>"
							max="<?php echo esc_attr($custom_max ?: ''); ?>" step="0.01" />
					</span>
					<?php $custom_discount = get_post_meta($product_id, '_wpcgc_custom_discount', true); ?>
					<?php if ($custom_discount > 0 && $custom_discount <= 100): ?>
						<div class="wpcgc-custom-discount-notice" style="display:none;" data-discount="<?php echo esc_attr($custom_discount); ?>">
							<?php /* translators: %s: discounted price the customer will pay */ ?>
							<?php printf(esc_html(Wpcgc::t('loc_you_pay', __("You'll pay %s", 'wpc-egift-cards'))), '<strong class="wpcgc-discounted-price"></strong>'); ?>
						</div>
					<?php endif; ?>
				</label>
			<?php endif; ?>
		</div>
	</div>

	<!-- Recipient Details -->
	<div class="wpcgc-form-section">
		<label class="wpcgc-form-label"><?php echo esc_html( Wpcgc::t( 'loc_recipient_details', __( 'Recipient Details', 'wpc-egift-cards' ) ) ); ?></label>

		<div class="wpcgc-form-row">
			<div class="wpcgc-form-field">
				<input type="text" name="wpcgc_recipient_name" class="wpcgc-input"
					placeholder="<?php echo esc_attr( Wpcgc::t( 'loc_recipient_name', __( 'Recipient name', 'wpc-egift-cards' ) ) ); ?>" />
			</div>
			<div class="wpcgc-form-field">
				<input type="email" name="wpcgc_recipient_email" class="wpcgc-input"
					placeholder="<?php echo esc_attr( Wpcgc::t( 'loc_recipient_email', __( 'Recipient email *', 'wpc-egift-cards' ) ) ); ?>" required />
			</div>
		</div>
	</div>

	<?php
	// Pre-fill with logged-in user data
	$current_user = wp_get_current_user();
	$default_name = $current_user->ID ? $current_user->display_name : '';
	$settings = get_option('wpcgc_settings', []);
	$enable_scheduling = $settings['enable_scheduling'] ?? 'yes';
	$max_length = absint($settings['message_max_length'] ?? 500);
	?>

	<!-- Personal Message -->
	<div class="wpcgc-form-section">
		<label class="wpcgc-form-label"><?php echo esc_html( Wpcgc::t( 'loc_personal_message', __( 'Personal Message', 'wpc-egift-cards' ) ) ); ?> <span
				class="wpcgc-optional">(<?php echo esc_html( Wpcgc::t( 'loc_optional', __( 'optional', 'wpc-egift-cards' ) ) ); ?>)</span></label>
		<textarea name="wpcgc_message" class="wpcgc-textarea" rows="3"
			maxlength="<?php echo esc_attr($max_length); ?>"
			placeholder="<?php echo esc_attr( Wpcgc::t( 'loc_message_placeholder', __( 'Write a heartfelt message...', 'wpc-egift-cards' ) ) ); ?>"></textarea>
		<span class="wpcgc-char-count"><span
				class="wpcgc-char-current">0</span>/<?php echo esc_html($max_length); ?></span>
	</div>

	<!-- Sender & Delivery Date -->
	<div class="wpcgc-form-section">
		<div class="wpcgc-form-row">
			<div class="wpcgc-form-field">
				<label class="wpcgc-form-label"><?php echo esc_html( Wpcgc::t( 'loc_your_name', __( 'Your Name', 'wpc-egift-cards' ) ) ); ?></label>
				<input type="text" name="wpcgc_sender_name" class="wpcgc-input"
					value="<?php echo esc_attr($default_name); ?>"
					placeholder="<?php echo esc_attr( Wpcgc::t( 'loc_your_name_placeholder', __( 'Your name', 'wpc-egift-cards' ) ) ); ?>" />
			</div>

			<?php if ('yes' === $enable_scheduling): ?>
				<div class="wpcgc-form-field">
					<label class="wpcgc-form-label"><?php echo esc_html( Wpcgc::t( 'loc_delivery_date', __( 'Delivery Date', 'wpc-egift-cards' ) ) ); ?> <span
							class="wpcgc-optional">(<?php echo esc_html( Wpcgc::t( 'loc_optional', __( 'optional', 'wpc-egift-cards' ) ) ); ?>)</span></label>
					<input type="date" name="wpcgc_delivery_date" class="wpcgc-input wpcgc-date-input wpcgc-delivery-date-input"
						min="<?php echo esc_attr(gmdate('Y-m-d')); ?>"
						placeholder="<?php echo esc_attr( Wpcgc::t( 'loc_send_immediately', __( 'Send immediately', 'wpc-egift-cards' ) ) ); ?>" />
				</div>
			<?php endif; ?>
		</div>
	</div>

	<!-- Additional Information -->
	<?php
	$expires_in = get_post_meta($product_id, '_wpcgc_expires_days', true);
	$individual_use = get_post_meta($product_id, '_wpcgc_individual_use', true) === 'yes';

	if ($expires_in || $individual_use):
		?>
		<div class="wpcgc-form-section wpcgc-form-notices wpcgc-delivery-notice">
			<?php if ($expires_in): ?>
				<p class="wpcgc-notice-text">
					<svg class="wpcgc-notice-icon" viewBox="0 0 24 24"
						fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<circle cx="12" cy="12" r="10"></circle>
						<polyline points="12 6 12 12 16 14"></polyline>
					</svg>
					<?php /* translators: %s: number of days the gift card is valid */ ?>
					<?php printf(esc_html(Wpcgc::t('loc_valid_for', __('Valid for %s days after purchase or delivery date.', 'wpc-egift-cards'))), esc_html($expires_in)); ?>
				</p>
			<?php endif; ?>
			<?php if ($individual_use): ?>
				<p class="wpcgc-notice-text">
					<svg class="wpcgc-notice-icon" viewBox="0 0 24 24"
						fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<circle cx="12" cy="12" r="10"></circle>
						<line x1="12" y1="8" x2="12" y2="12"></line>
						<line x1="12" y1="16" x2="12.01" y2="16"></line>
					</svg>
					<?php echo esc_html( Wpcgc::t( 'loc_individual_use', __( 'Individual use only (cannot be combined with other coupons).', 'wpc-egift-cards' ) ) ); ?>
				</p>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>