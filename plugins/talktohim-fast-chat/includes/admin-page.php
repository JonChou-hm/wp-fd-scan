<?php
/**
 * Admin page rendering for TalkToHim Fast Chat.
 *
 * @package TalkToHimFastChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the main admin tool page.
 */
function wsnm277_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'talktohim-fast-chat' ) );
	}

	$default_prefix  = esc_attr( get_option( 'wsnm277_default_prefix', '1' ) );
	$default_message = esc_textarea( get_option( 'wsnm277_default_message', '' ) );

	$country_list = wsnm277_get_country_list();
	?>
	<div class="wsnm277-wrap wsnm277-admin-unified wsnm277-send-page">

		<?php // Hide all other plugins' admin notices on this page. ?>
		<div class="wsnm277-header">
			<div class="wsnm277-header__text">
				<h1 class="wsnm277-title"><span class="wsnm277-title-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M6 4C4.89543 4 4 4.89543 4 6V14C4 15.1046 4.89543 16 6 16H8V20L13 16H18C19.1046 16 20 15.1046 20 14V6C20 4.89543 19.1046 4 18 4H6Z" fill="#2563eb"/></svg></span><?php esc_html_e( 'Send Message', 'talktohim-fast-chat' ); ?></h1>
				<p><?php esc_html_e( 'Want to send a WhatsApp message without saving the phone number to your contacts? Simply enter the number below and click "Open WhatsApp Chat" to start the conversation.', 'talktohim-fast-chat' ); ?></p>
			</div>
		</div>

		<div class="wsnm277-layout">

			<!-- LEFT: Tool -->
			<div class="wsnm277-card wsnm277-tool">
				<h2 class="wsnm277-card__title"><?php esc_html_e( 'Send a Message', 'talktohim-fast-chat' ); ?></h2>

				<div class="wsnm277-phone-row">
					<div class="wsnm277-phone-group wsnm277-phone-group--prefix">
						<label for="wsnm277-prefix" class="wsnm277-label"><?php esc_html_e( 'Country', 'talktohim-fast-chat' ); ?></label>
						<select id="wsnm277-prefix" class="wsnm277-select">
							<?php foreach ( $country_list as $code => $label ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $default_prefix, $code ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="wsnm277-phone-group wsnm277-phone-group--number">
						<label for="wsnm277-phone" class="wsnm277-label"><?php esc_html_e( 'Phone Number', 'talktohim-fast-chat' ); ?></label>
						<input
							type="tel"
							id="wsnm277-phone"
							class="wsnm277-input"
							placeholder="<?php esc_attr_e( 'e.g. 320 123 4567', 'talktohim-fast-chat' ); ?>"
							inputmode="numeric"
							autocomplete="off"
						/>
					</div>
				</div>

				<div class="wsnm277-field wsnm277-field--message">
					<label for="wsnm277-msg" class="wsnm277-label">
						<?php esc_html_e( 'Pre-filled Message', 'talktohim-fast-chat' ); ?>
						<span class="wsnm277-optional"><?php esc_html_e( '(optional)', 'talktohim-fast-chat' ); ?></span>
					</label>
					<textarea
						id="wsnm277-msg"
						class="wsnm277-textarea"
						rows="3"
						placeholder="<?php esc_attr_e( 'Hi! I am writing because…', 'talktohim-fast-chat' ); ?>"
					><?php echo esc_textarea( $default_message ); ?></textarea>
				</div>

				<div id="wsnm277-error" class="wsnm277-error wsnm277-is-hidden">
					<?php esc_html_e( 'Please enter a valid phone number (digits only, 6–15 characters).', 'talktohim-fast-chat' ); ?>
				</div>

				<button id="wsnm277-send-btn" class="wsnm277-btn">
					<svg width="20" height="20" viewBox="0 0 28 28" fill="none">
						<path d="M6 8.5C6 6.57 7.57 5 9.5 5h9C20.43 5 22 6.57 22 8.5v5C22 15.43 20.43 17 18.5 17H14l-5 4v-4.25C7.28 16.5 6 15.03 6 13.25V8.5z" fill="white"/><path d="M10 10h8M10 13h5" stroke="#2563eb" stroke-width="1.8" stroke-linecap="round"/>
					</svg>
					<?php esc_html_e( 'Open Whatsapp Chat', 'talktohim-fast-chat' ); ?>
				</button>

				<!-- Recent numbers -->
				<div id="wsnm277-history-wrap" class="wsnm277-history wsnm277-is-hidden">
					<div class="wsnm277-history__title"><?php esc_html_e( 'Recent Numbers', 'talktohim-fast-chat' ); ?></div>
					<div id="wsnm277-history-list"></div>
				</div>
			</div>

			<!-- RIGHT: How to use + Shortcode info -->
			<div class="wsnm277-sidebar">

				<div class="wsnm277-card">
					<h2 class="wsnm277-card__title"><?php esc_html_e( 'How to Use', 'talktohim-fast-chat' ); ?></h2>
					<ol class="wsnm277-steps">
						<li>
							<span class="wsnm277-step-num">1</span>
							<div>
								<strong><?php esc_html_e( 'Select the country', 'talktohim-fast-chat' ); ?></strong>
								<p><?php esc_html_e( 'Choose the country code from the dropdown on the left. It sets the international dialling prefix automatically.', 'talktohim-fast-chat' ); ?></p>
							</div>
						</li>
						<li>
							<span class="wsnm277-step-num">2</span>
							<div>
								<strong><?php esc_html_e( 'Enter the phone number', 'talktohim-fast-chat' ); ?></strong>
								<p><?php esc_html_e( 'Type the number without the country code, spaces or dashes (e.g. 3201234567).', 'talktohim-fast-chat' ); ?></p>
							</div>
						</li>
						<li>
							<span class="wsnm277-step-num">3</span>
							<div>
								<strong><?php esc_html_e( 'Add an optional message', 'talktohim-fast-chat' ); ?></strong>
								<p><?php esc_html_e( 'Write a pre-filled text that will appear automatically in the Whatsapp chat input when the link opens.', 'talktohim-fast-chat' ); ?></p>
							</div>
						</li>
						<li>
							<span class="wsnm277-step-num">4</span>
							<div>
								<strong><?php esc_html_e( 'Click "Open Whatsapp Chat"', 'talktohim-fast-chat' ); ?></strong>
								<p><?php esc_html_e( 'The compatible web or desktop Whatsapp chat experience will open directly in a new tab — no need to save the contact.', 'talktohim-fast-chat' ); ?></p>
							</div>
						</li>
					</ol>
				</div>

				<div class="wsnm277-card wsnm277-shortcode-card">
					<h2 class="wsnm277-card__title"><?php esc_html_e( 'Embed on Your Site', 'talktohim-fast-chat' ); ?></h2>
					<p><?php esc_html_e( 'Use the shortcode below to display the tool on any page or post:', 'talktohim-fast-chat' ); ?></p>
					<div class="wsnm277-shortcode-box">
						<code>[talktohim_fast_chat]</code>
						<button class="wsnm277-copy-btn" data-copy="[talktohim_fast_chat]" title="<?php esc_attr_e( 'Copy shortcode', 'talktohim-fast-chat' ); ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
							</svg>
						</button>
					</div>
					<p class="wsnm277-shortcode-note">
						<?php esc_html_e( 'You can also pass custom attributes:', 'talktohim-fast-chat' ); ?>
					</p>
					<div class="wsnm277-shortcode-box">
						<code>[talktohim_fast_chat prefix="39" message="Hello!"]</code>
					</div>
					<p class="wsnm277-settings-note">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . WSNM277_SLUG . '-settings' ) ); ?>" class="wsnm277-settings-link">
							⚙️ <?php esc_html_e( 'Configure default prefix and message', 'talktohim-fast-chat' ); ?>
						</a>
					</p>
				</div>

			</div>
		</div>
	</div>
	<?php
}

/**
 * Returns the list of supported countries.
 *
 * @return array<string,string>
 */
function wsnm277_get_country_list() {
	return array(
		'1'   => '🇺🇸 +1 — USA / Canada',
		'7'   => '🇷🇺 +7 — Russia',
		'20'  => '🇪🇬 +20 — Egypt',
		'27'  => '🇿🇦 +27 — South Africa',
		'30'  => '🇬🇷 +30 — Greece',
		'31'  => '🇳🇱 +31 — Netherlands',
		'32'  => '🇧🇪 +32 — Belgium',
		'33'  => '🇫🇷 +33 — France',
		'34'  => '🇪🇸 +34 — Spain',
		'39'  => '🇮🇹 +39 — Italy',
		'41'  => '🇨🇭 +41 — Switzerland',
		'43'  => '🇦🇹 +43 — Austria',
		'44'  => '🇬🇧 +44 — United Kingdom',
		'48'  => '🇵🇱 +48 — Poland',
		'49'  => '🇩🇪 +49 — Germany',
		'51'  => '🇵🇪 +51 — Peru',
		'52'  => '🇲🇽 +52 — Mexico',
		'54'  => '🇦🇷 +54 — Argentina',
		'55'  => '🇧🇷 +55 — Brazil',
		'56'  => '🇨🇱 +56 — Chile',
		'57'  => '🇨🇴 +57 — Colombia',
		'81'  => '🇯🇵 +81 — Japan',
		'82'  => '🇰🇷 +82 — South Korea',
		'86'  => '🇨🇳 +86 — China',
		'90'  => '🇹🇷 +90 — Turkey',
		'91'  => '🇮🇳 +91 — India',
		'351' => '🇵🇹 +351 — Portugal',
		'380' => '🇺🇦 +380 — Ukraine',
		'966' => '🇸🇦 +966 — Saudi Arabia',
		'971' => '🇦🇪 +971 — UAE',
	);
}
