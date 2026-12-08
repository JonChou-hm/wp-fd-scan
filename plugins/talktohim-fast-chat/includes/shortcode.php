<?php
/**
 * Shortcode [talktohim_fast_chat] for TalkToHim Fast Chat.
 *
 * Usage:
 *   [talktohim_fast_chat]
 *   [talktohim_fast_chat prefix="39" message="Hello!"]
 *
 * @package TalkToHimFastChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the TalkToHim Fast Chat tool as a shortcode.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML output.
 */
function wsnm277_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'prefix'  => get_option( 'wsnm277_default_prefix', '1' ),
			'message' => get_option( 'wsnm277_default_message', '' ),
		),
		$atts,
		'talktohim_fast_chat'
	);

	$prefix  = sanitize_text_field( $atts['prefix'] );
	$message = sanitize_textarea_field( $atts['message'] );

	wsnm277_enqueue_frontend_assets();

	$country_list = wsnm277_get_country_list();

	ob_start();
	?>
	<div class="wsnm277-frontend-wrap">
		<div class="wsnm277-frontend-card">

			<div class="wsnm277-frontend-header">
				<svg width="32" height="32" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">
					<rect width="36" height="36" rx="8" fill="#2563eb"/>
					<path d="M10 12c0-2.21 1.79-4 4-4h8c2.21 0 4 1.79 4 4v4.5c0 2.21-1.79 4-4 4h-4.5L11 25v-5.1c-.63-.73-1-1.67-1-2.7V12z" fill="white"/><path d="M14 14h8M14 17h5" stroke="#2563eb" stroke-width="2" stroke-linecap="round"/>
				</svg>
				<div>
					<strong><?php esc_html_e( 'Fast Chat Link', 'talktohim-fast-chat' ); ?></strong>
					<span><?php esc_html_e( 'No need to save the contact', 'talktohim-fast-chat' ); ?></span>
				</div>
			</div>

			<div class="wsnm277-frontend-field">
				<label><?php esc_html_e( 'Phone Number', 'talktohim-fast-chat' ); ?></label>
				<div class="wsnm277-frontend-phone-row">
					<select class="wsnm277-sc-prefix wsnm277-select">
						<?php foreach ( $country_list as $code => $label ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $prefix, $code ); ?>>
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<input
						type="tel"
						class="wsnm277-sc-phone wsnm277-input"
						placeholder="<?php esc_attr_e( 'e.g. 320 123 4567', 'talktohim-fast-chat' ); ?>"
						inputmode="numeric"
					/>
				</div>
			</div>

			<div class="wsnm277-frontend-field">
				<label><?php esc_html_e( 'Message', 'talktohim-fast-chat' ); ?> <span class="wsnm277-optional"><?php esc_html_e( '(optional)', 'talktohim-fast-chat' ); ?></span></label>
				<textarea
					class="wsnm277-sc-msg wsnm277-textarea"
					rows="3"
					placeholder="<?php esc_attr_e( 'Hi! I am writing because…', 'talktohim-fast-chat' ); ?>"
				><?php echo esc_textarea( $message ); ?></textarea>
			</div>

			<div class="wsnm277-sc-error wsnm277-error wsnm277-is-hidden">
				<?php esc_html_e( 'Please enter a valid phone number.', 'talktohim-fast-chat' ); ?>
			</div>

			<button class="wsnm277-sc-btn wsnm277-btn">
				<svg width="18" height="18" viewBox="0 0 28 28" fill="none">
					<path d="M6 8.5C6 6.57 7.57 5 9.5 5h9C20.43 5 22 6.57 22 8.5v5C22 15.43 20.43 17 18.5 17H14l-5 4v-4.25C7.28 16.5 6 15.03 6 13.25V8.5z" fill="white"/><path d="M10 10h8M10 13h5" stroke="#2563eb" stroke-width="1.8" stroke-linecap="round"/>
				</svg>
				<?php esc_html_e( 'Open Chat Link', 'talktohim-fast-chat' ); ?>
			</button>
		</div>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'talktohim_fast_chat', 'wsnm277_shortcode' );
