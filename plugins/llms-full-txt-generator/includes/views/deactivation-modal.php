<?php
/**
 * Deactivation feedback modal (Acowebs feedback UI kit v1.0.0).
 *
 * Variables: $prefix, $plugin_name, $user_name, $user_email, $reasons.
 *
 * @package LLMS_Full_TXT_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$llms_id = 'acofb-' . $prefix;
?>
<div class="acofb acofb-overlay" id="<?php echo esc_attr( $llms_id ); ?>-deactivation" data-acofb="deactivation" hidden>
	<div class="acofb-modal" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $llms_id ); ?>-dx-title" aria-describedby="<?php echo esc_attr( $llms_id ); ?>-dx-desc">
		<form class="acofb-modal-form" novalidate>
			<div class="acofb-modal-head">
				<span class="acofb-badge" aria-hidden="true"><?php LLMS_Feedback::view( 'acowebs-logo' ); ?></span>
				<div>
					<h2 class="acofb-title" id="<?php echo esc_attr( $llms_id ); ?>-dx-title">
						<?php
						/* translators: %s: plugin name */
						echo esc_html( sprintf( __( 'Quick question before you deactivate %s', 'llms-full-txt-generator' ), $plugin_name ) );
						?>
					</h2>
					<p class="acofb-sub" id="<?php echo esc_attr( $llms_id ); ?>-dx-desc"><?php esc_html_e( 'If you have a moment, tell us why. The Acowebs team reads every answer and uses it to improve the plugin.', 'llms-full-txt-generator' ); ?></p>
				</div>
			</div>

			<div class="acofb-modal-body">
				<p class="llms-acofb-warning" role="note"><?php esc_html_e( 'Deactivating this plugin will delete the generated llms.txt and llms-full.txt files.', 'llms-full-txt-generator' ); ?></p>

				<fieldset class="acofb-reasons" data-api-field="reason">
					<legend class="acofb-sr">
						<?php
						/* translators: %s: plugin name */
						echo esc_html( sprintf( __( 'Why are you deactivating %s?', 'llms-full-txt-generator' ), $plugin_name ) );
						?>
					</legend>

					<?php
					$llms_i = 0;
					foreach ( $reasons as $llms_value => $llms_reason ) :
						++$llms_i;
						?>
						<div class="acofb-reason">
							<input class="acofb-radio" type="radio" name="reason" id="<?php echo esc_attr( $llms_id . '-r' . $llms_i ); ?>" value="<?php echo esc_attr( $llms_value ); ?>" required>
							<label class="acofb-reason-card" for="<?php echo esc_attr( $llms_id . '-r' . $llms_i ); ?>"><?php echo esc_html( $llms_reason['label'] ); ?></label>
							<div class="acofb-details" data-api-field="reason_details">
								<label class="acofb-sr" for="<?php echo esc_attr( $llms_id . '-d' . $llms_i ); ?>"><?php esc_html_e( 'Tell us more (optional)', 'llms-full-txt-generator' ); ?></label>
								<textarea class="acofb-textarea" id="<?php echo esc_attr( $llms_id . '-d' . $llms_i ); ?>" name="reason_details" rows="3" maxlength="5000" placeholder="<?php echo esc_attr( $llms_reason['placeholder'] ); ?>"></textarea>
							</div>
						</div>
					<?php endforeach; ?>
				</fieldset>

				<div class="acofb-contact">
					<input class="acofb-check" type="checkbox" name="consent" id="<?php echo esc_attr( $llms_id ); ?>-contact" value="1" checked>
					<label class="acofb-check-label" for="<?php echo esc_attr( $llms_id ); ?>-contact" data-api-field="consent"><?php esc_html_e( 'Acowebs can contact me about this feedback', 'llms-full-txt-generator' ); ?></label>
					<div class="acofb-contact-fields">
						<div class="acofb-field" data-api-field="name">
							<label class="acofb-label" for="<?php echo esc_attr( $llms_id ); ?>-name"><?php esc_html_e( 'Name', 'llms-full-txt-generator' ); ?></label>
							<input class="acofb-input" type="text" id="<?php echo esc_attr( $llms_id ); ?>-name" name="name" value="<?php echo esc_attr( $user_name ); ?>" maxlength="255" autocomplete="name">
						</div>
						<div class="acofb-field" data-api-field="email">
							<label class="acofb-label" for="<?php echo esc_attr( $llms_id ); ?>-email"><?php esc_html_e( 'Email', 'llms-full-txt-generator' ); ?></label>
							<input class="acofb-input" type="email" id="<?php echo esc_attr( $llms_id ); ?>-email" name="email" value="<?php echo esc_attr( $user_email ); ?>" maxlength="320" autocomplete="email">
						</div>
					</div>
				</div>

				<p class="acofb-privacy">
					<svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 1a3.5 3.5 0 0 0-3.5 3.5V6H4a1.5 1.5 0 0 0-1.5 1.5v6A1.5 1.5 0 0 0 4 15h8a1.5 1.5 0 0 0 1.5-1.5v-6A1.5 1.5 0 0 0 12 6h-.5V4.5A3.5 3.5 0 0 0 8 1Zm2 5V4.5a2 2 0 1 0-4 0V6h4Z"/></svg>
					<span>
						<?php esc_html_e( 'We only send this if you click Send: your answer, your site address, name and language, the plugin version and your WordPress, WooCommerce and PHP versions. Your name and email are included only while the box above is ticked.', 'llms-full-txt-generator' ); ?>
						<a class="acofb-link" href="<?php echo esc_url( 'https://acowebs.com/privacy-policy/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'llms-full-txt-generator' ); ?><span class="acofb-sr"> <?php esc_html_e( '(opens in a new tab)', 'llms-full-txt-generator' ); ?></span></a>
					</span>
				</p>
			</div>

			<div class="acofb-modal-foot">
				<button type="submit" class="acofb-btn acofb-btn--primary acofb-btn--send" data-acofb-action="send"><?php esc_html_e( 'Send & deactivate', 'llms-full-txt-generator' ); ?></button>
				<button type="button" class="acofb-btn acofb-btn--text" data-acofb-action="skip"><?php esc_html_e( 'Skip & deactivate', 'llms-full-txt-generator' ); ?></button>
				<button type="button" class="acofb-btn acofb-btn--text acofb-btn--cancel" data-acofb-action="cancel"><?php esc_html_e( 'Cancel', 'llms-full-txt-generator' ); ?></button>
			</div>
		</form>
	</div>
</div>
