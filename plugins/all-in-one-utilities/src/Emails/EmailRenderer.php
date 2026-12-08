<?php
/**
 * Accordion markup for one managed email.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Emails;

use WordTenance\AllInOneUtilities\Admin\Settings\SettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders an `email` settings field: a header row with the on/off switch
 * (usable without opening anything) and the email's name, recipient, and
 * status, expanding into Subject, an HTML Body editor, and the "Available
 * variables" list. The Body editor (TinyMCE with Visual/Code tabs) is only
 * initialized when a panel is first opened -- see `admin-settings.js` --
 * so a page of a dozen emails doesn't boot a dozen editors up front.
 */
final class EmailRenderer {

	/**
	 * Render the field.
	 *
	 * @param Email  $email The email.
	 * @param mixed  $value Saved value.
	 * @param string $name  Input name prefix, e.g. `aiou_settings_emails[user_emails][password_reset]`.
	 * @param string $id    HTML id base.
	 * @return void
	 */
	public static function render( Email $email, $value, string $name, string $id ): void {

		// WordPress's own editor scripts, for the Body's Visual/Code tabs --
		// printed in the footer, so enqueuing mid-render is fine (it's what
		// wp_editor() itself does).
		if ( function_exists( 'wp_enqueue_editor' ) ) {
			wp_enqueue_editor();
		}

		$value      = array_merge( $email->defaults(), is_array( $value ) ? $value : array() );
		$panel_id   = $id . '-panel';
		$enabled    = ! $email->can_disable() || ! empty( $value['enabled'] );
		$customized = trim( (string) $value['subject'] ) !== $email->default_subject()
			|| self::normalize( (string) $value['body'] ) !== self::normalize( $email->default_body() );

		?>
		<div class="aiou-email<?php echo $enabled ? '' : ' is-disabled'; ?>" data-aiou-email>
			<div class="aiou-email__header">
				<label class="aiou-toggle aiou-email__switch">
					<input
						type="checkbox"
						id="<?php echo esc_attr( $id ); ?>"
						name="<?php echo esc_attr( $name ); ?>[enabled]"
						value="1"
						<?php checked( $enabled ); ?>
						<?php disabled( ! $email->can_disable() ); ?>
						aria-label="<?php echo esc_attr( sprintf( /* translators: %s: email name */ __( 'Send the "%s" email', 'all-in-one-utilities' ), $email->title() ) ); ?>"
					/>
					<span class="aiou-toggle-track" aria-hidden="true"><span class="aiou-toggle-thumb"></span></span>
				</label>
				<?php if ( ! $email->can_disable() ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" />
				<?php endif; ?>

				<button type="button" class="aiou-email__expand" aria-expanded="false" aria-controls="<?php echo esc_attr( $panel_id ); ?>">
					<span class="aiou-email__heading">
						<span class="aiou-email__title"><?php echo esc_html( $email->title() ); ?></span>
						<?php SettingsPage::render_owner_badge( $email->owner() ); ?>
						<?php if ( ! $email->can_disable() ) : ?>
							<span class="aiou-email__tag"><?php esc_html_e( 'Always sent', 'all-in-one-utilities' ); ?></span>
						<?php endif; ?>
						<?php if ( $customized ) : ?>
							<span class="aiou-email__tag aiou-email__tag--custom"><?php esc_html_e( 'Customized', 'all-in-one-utilities' ); ?></span>
						<?php endif; ?>
					</span>
					<span class="aiou-email__meta">
						<?php
						/* translators: %s: who receives the email */
						echo esc_html( sprintf( __( 'To: %s', 'all-in-one-utilities' ), $email->recipient_label() ) );
						if ( '' !== $email->description() ) {
							echo ' &middot; ' . esc_html( $email->description() );
						}
						?>
					</span>
					<span class="aiou-email__chevron" aria-hidden="true"></span>
				</button>
			</div>

			<div class="aiou-email__panel" id="<?php echo esc_attr( $panel_id ); ?>" hidden>
				<div class="aiou-email__fields">

					<?php if ( $email->has_recipient_field() ) : ?>
						<p class="aiou-email__row">
							<label for="<?php echo esc_attr( $id ); ?>-recipient"><?php esc_html_e( 'Send to', 'all-in-one-utilities' ); ?></label>
							<input type="text" class="large-text" id="<?php echo esc_attr( $id ); ?>-recipient" name="<?php echo esc_attr( $name ); ?>[recipient]" value="<?php echo esc_attr( (string) $value['recipient'] ); ?>" placeholder="<?php echo esc_attr( $email->default_recipient() ); ?>" />
							<span class="description"><?php esc_html_e( 'One or more addresses, separated by commas.', 'all-in-one-utilities' ); ?></span>
						</p>
					<?php endif; ?>

					<p class="aiou-email__row">
						<label for="<?php echo esc_attr( $id ); ?>-subject"><?php esc_html_e( 'Subject', 'all-in-one-utilities' ); ?></label>
						<input type="text" class="large-text aiou-email__subject" id="<?php echo esc_attr( $id ); ?>-subject" name="<?php echo esc_attr( $name ); ?>[subject]" value="<?php echo esc_attr( (string) $value['subject'] ); ?>" />
					</p>

					<div class="aiou-email__row">
						<label for="<?php echo esc_attr( $id ); ?>-body"><?php esc_html_e( 'Body', 'all-in-one-utilities' ); ?></label>
						<textarea class="large-text aiou-email__body" id="<?php echo esc_attr( $id ); ?>-body" name="<?php echo esc_attr( $name ); ?>[body]" rows="12"><?php echo esc_textarea( (string) $value['body'] ); ?></textarea>
						<span class="description"><?php esc_html_e( 'HTML is supported. Blank lines become paragraphs, and web addresses become links.', 'all-in-one-utilities' ); ?></span>
					</div>

					<p class="aiou-email__row">
						<button
							type="button"
							class="button-link aiou-email__restore"
							data-default-subject="<?php echo esc_attr( $email->default_subject() ); ?>"
							data-default-body="<?php echo esc_attr( $email->default_body() ); ?>"
						><?php esc_html_e( 'Restore the default subject and body', 'all-in-one-utilities' ); ?></button>
					</p>
				</div>

				<aside class="aiou-email__vars" aria-labelledby="<?php echo esc_attr( $id ); ?>-vars-title">
					<h4 id="<?php echo esc_attr( $id ); ?>-vars-title"><?php esc_html_e( 'Available variables', 'all-in-one-utilities' ); ?></h4>
					<p class="aiou-email__vars-hint"><?php esc_html_e( 'Click one to insert it where your cursor is.', 'all-in-one-utilities' ); ?></p>
					<ul>
						<?php foreach ( $email->all_variables() as $tag => $variable ) : ?>
							<li>
								<button type="button" class="aiou-email__var" data-aiou-var="<?php echo esc_attr( '{' . $tag . '}' ); ?>"><?php echo esc_html( '{' . $tag . '}' ); ?></button>
								<span class="aiou-email__var-desc"><?php echo esc_html( (string) ( $variable['description'] ?? '' ) ); ?></span>
								<?php if ( ( $variable['owner'] ?? $email->owner() ) !== $email->owner() ) : ?>
									<?php SettingsPage::render_owner_badge( (string) $variable['owner'] ); ?>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</aside>
			</div>
		</div>
		<?php
	}

	/**
	 * Compare bodies ignoring what the editor itself re-serializes
	 * (paragraph/line-break tags and whitespace), but not real formatting.
	 *
	 * @param string $body Body HTML.
	 * @return string
	 */
	private static function normalize( string $body ): string {
		$body = (string) preg_replace( '#</?p[^>]*>|<br\s*/?>#i', ' ', $body );
		return trim( (string) preg_replace( '/\s+/', ' ', $body ) );
	}
}
