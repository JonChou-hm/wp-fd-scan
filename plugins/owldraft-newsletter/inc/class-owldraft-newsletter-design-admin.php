<?php
/**
 * Owldraft Newsletter > Email Design: options on the left, a live preview on the
 * right.
 *
 * The preview is the real email, built by Owldraft_Newsletter_Email from a real post
 * with the unsaved options laid over the saved ones, so what shows is what
 * subscribers get. Desktop and Mobile switch the preview's width, and the
 * email's own phone styles then apply.
 *
 * Send test email mails that same email, unsaved options and all, to one
 * inbox through Resend, to check it in a real mail client before saving.
 *
 * Saving posts through Owldraft_Newsletter_Admin, like every form on the Owldraft Newsletter
 * screen.
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Design_Admin {

	const TAB = 'email-design';

	const PREVIEW = 'owldraft_newsletter_design_preview';

	const TEST = 'owldraft_newsletter_design_test';

	/** One nonce for both: the same screen, the same user. */
	const NONCE = 'owldraft_newsletter_design';

	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::PREVIEW, array( $this, 'preview' ) );
		add_action( 'wp_ajax_' . self::TEST, array( $this, 'test' ) );
	}

	/** @return bool On this tab. */
	private static function is_screen() {
		// phpcs:disable WordPress.Security.NonceVerification -- read-only check.
		return isset( $_GET['page'], $_GET['tab'] ) && Owldraft_Newsletter_Admin::SLUG === $_GET['page'] && self::TAB === $_GET['tab'];
		// phpcs:enable
	}

	/* ---------------------------------------------------------------------
	 * Save, from Owldraft_Newsletter_Admin::handle_post().
	 * ------------------------------------------------------------------ */

	/** @return string What was done, for the notice. */
	public static function save( $reset ) {
		if ( $reset ) {
			Owldraft_Newsletter_Email_Design::reset();
			return __( 'Email Design reset to the defaults.', 'owldraft-newsletter' );
		}

		$input = isset( $_POST['owldraft_newsletter_design'] ) && is_array( $_POST['owldraft_newsletter_design'] ) ? wp_unslash( $_POST['owldraft_newsletter_design'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- checked in handle_post(), sanitized by Owldraft_Newsletter_Email_Design.
		Owldraft_Newsletter_Email_Design::update( $input );

		return __( 'Email Design saved. Every newsletter from now on uses it.', 'owldraft-newsletter' );
	}

	/* ---------------------------------------------------------------------
	 * Preview: the form's unsaved values in, the email out.
	 * ------------------------------------------------------------------ */

	public function preview() {
		$email = self::requested_email( 'preview' );

		wp_send_json_success(
			array(
				'html'      => $email['html'],
				'subject'   => $email['subject'],
				'preheader' => $email['preheader'],
			)
		);
	}

	/** The same email, to one inbox, through Resend. */
	public function test() {
		// Checks the nonce and the user first.
		$email = self::requested_email( 'test' );
		$to    = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked in requested_email().
		$from  = Owldraft_Newsletter_Addresses::get( 'nl' );

		if ( '' === Owldraft_Newsletter_Resend::key() || '' === $from ) {
			wp_send_json_error( array( 'message' => __( 'Connect Resend and set the newsletter address in Setup first.', 'owldraft-newsletter' ) ), 400 );
		}

		if ( ! is_email( $to ) ) {
			wp_send_json_error( array( 'message' => __( 'Type the email address to send the test to.', 'owldraft-newsletter' ) ), 400 );
		}

		$id = Owldraft_Newsletter_Resend::send_email(
			array(
				'from'    => $from,
				'to'      => $to,
				/* translators: %s: email subject. */
				'subject' => sprintf( __( '[Test] %s', 'owldraft-newsletter' ), $email['subject'] ),
				'html'    => $email['html'],
				'text'    => $email['text'],
			)
		);

		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'message' => $id->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				/* translators: %s: email address. */
				'message' => sprintf( __( 'Sent to %s. Check the inbox, and the spam folder too.', 'owldraft-newsletter' ), $to ),
				'url'     => Owldraft_Newsletter_Resend::email_url( $id ),
			)
		);
	}

	/**
	 * The email for the post and unsaved options the screen sent. Ends the
	 * request with an error when they do not add up.
	 *
	 * @param string $mode preview or test.
	 * @return array Owldraft_Newsletter_Email::build()'s.
	 */
	private static function requested_email( $mode ) {
		check_ajax_referer( self::NONCE );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'owldraft-newsletter' ) ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification -- checked above.
		$input = isset( $_POST['owldraft_newsletter_design'] ) && is_array( $_POST['owldraft_newsletter_design'] ) ? wp_unslash( $_POST['owldraft_newsletter_design'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized by Owldraft_Newsletter_Email_Design.
		$id    = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		// phpcs:enable

		$post = $id ? get_post( $id ) : null;

		if ( ! $post || 'post' !== $post->post_type || ! current_user_can( 'read_post', $post->ID ) ) {
			wp_send_json_error( array( 'message' => __( 'Pick a post to preview with.', 'owldraft-newsletter' ) ), 400 );
		}

		return Owldraft_Newsletter_Email::build(
			$post,
			array(
				'mode'   => $mode,
				'design' => $input,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Assets.
	 * ------------------------------------------------------------------ */

	public function enqueue() {
		if ( ! self::is_screen() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'owldraft-newsletter-design', OWLDRAFT_NEWSLETTER_URL . 'assets/design.css', array( 'owldraft-newsletter-admin' ), OWLDRAFT_NEWSLETTER_VERSION );
		wp_enqueue_script( 'owldraft-newsletter-design', OWLDRAFT_NEWSLETTER_URL . 'assets/email-design.js', array(), OWLDRAFT_NEWSLETTER_VERSION, true );
		wp_add_inline_script(
			'owldraft-newsletter-design',
			'window.owldraftNewsletterDesign = ' . wp_json_encode(
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'preview' => self::PREVIEW,
					'test'    => self::TEST,
					'nonce'   => wp_create_nonce( self::NONCE ),
					'i18n'    => array(
						'pickLogo'  => __( 'Choose a logo', 'owldraft-newsletter' ),
						'useLogo'   => __( 'Use this image', 'owldraft-newsletter' ),
						'failed'    => __( 'The preview could not be built.', 'owldraft-newsletter' ),
						'reset'     => __( 'Reset every option to the default? This cannot be undone.', 'owldraft-newsletter' ),
						'leave'     => __( 'You have unsaved changes.', 'owldraft-newsletter' ),
						'sending'   => __( 'Sending…', 'owldraft-newsletter' ),
						'seeIt'     => __( 'See it at Resend.com ↗', 'owldraft-newsletter' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/* ---------------------------------------------------------------------
	 * Render.
	 * ------------------------------------------------------------------ */

	public static function render() {
		$t     = Owldraft_Newsletter_Email_Design::get();
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 30,
				'no_found_rows'  => true,
			)
		);
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$from  = Owldraft_Newsletter_Addresses::get( 'nl' );
		$can   = '' !== Owldraft_Newsletter_Resend::key() && '' !== $from;

		?>
		<p class="owldraft-newsletter-design-intro"><?php esc_html_e( 'How every newsletter looks in the inbox. The preview on the right is the real email, built from one of your posts.', 'owldraft-newsletter' ); ?></p>

		<div class="owldraft-newsletter-design" data-device="desktop">

			<form id="owldraft-newsletter-design-form" class="owldraft-newsletter-design-options" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off">
				<input type="hidden" name="action" value="<?php echo esc_attr( Owldraft_Newsletter_Admin::ACTION ); ?>" />
				<?php wp_nonce_field( Owldraft_Newsletter_Admin::ACTION ); ?>

				<?php self::section_open( __( 'Header', 'owldraft-newsletter' ) ); ?>
					<?php
					$logo = $t['logo'] ? wp_get_attachment_image_url( $t['logo'], 'medium' ) : '';
					?>
					<div class="owldraft-newsletter-field">
						<span class="owldraft-newsletter-label"><?php esc_html_e( 'Logo', 'owldraft-newsletter' ); ?></span>
						<div class="owldraft-newsletter-logo <?php echo $logo ? 'has-logo' : ''; ?>">
							<input type="hidden" name="owldraft_newsletter_design[logo]" value="<?php echo esc_attr( $t['logo'] ); ?>" />
							<button type="button" class="owldraft-newsletter-logo-pick">
								<img src="<?php echo esc_url( $logo ); ?>" alt="" />
								<span><?php esc_html_e( 'Choose a logo', 'owldraft-newsletter' ); ?></span>
							</button>
							<button type="button" class="button-link button-link-delete owldraft-newsletter-logo-remove"><?php esc_html_e( 'Remove', 'owldraft-newsletter' ); ?></button>
						</div>
						<p class="description"><?php esc_html_e( 'Without one, the site icon shows. A PNG or JPG: Gmail and Outlook do not show SVG.', 'owldraft-newsletter' ); ?></p>
					</div>
					<?php self::range_field( 'logo_width', __( 'Logo width', 'owldraft-newsletter' ), $t, 40, Owldraft_Newsletter_Email::WIDTH - 2 * Owldraft_Newsletter_Email::PAD, 'owldraft-newsletter-needs-logo' ); ?>
					<?php self::check_field( 'site_name', __( 'Show the site name', 'owldraft-newsletter' ), $t ); ?>
				<?php self::section_close(); ?>

				<?php self::section_open( __( 'Color', 'owldraft-newsletter' ) ); ?>
					<?php self::color_field( 'brand_color', __( 'Brand color', 'owldraft-newsletter' ), $t ); ?>
					<p class="description"><?php esc_html_e( 'Links, categories and buttons: the Read more button and any Buttons block in a post.', 'owldraft-newsletter' ); ?></p>
				<?php self::section_close(); ?>

				<div class="owldraft-newsletter-design-save">
					<button type="submit" class="button button-primary" name="owldraft_newsletter_do" value="email_design"><?php esc_html_e( 'Save design', 'owldraft-newsletter' ); ?></button>
					<span class="owldraft-newsletter-dirty" hidden><?php esc_html_e( 'Unsaved changes', 'owldraft-newsletter' ); ?></span>
					<button type="submit" class="button-link owldraft-newsletter-design-reset" name="owldraft_newsletter_do" value="email_design_reset" formnovalidate><?php esc_html_e( 'Reset to defaults', 'owldraft-newsletter' ); ?></button>
				</div>
			</form>

			<div class="owldraft-newsletter-design-preview">
				<div class="owldraft-newsletter-preview-bar">
					<div class="owldraft-newsletter-devices" role="tablist" aria-label="<?php esc_attr_e( 'Preview size', 'owldraft-newsletter' ); ?>">
						<button type="button" role="tab" aria-selected="true" data-device="desktop"><span class="dashicons dashicons-desktop" aria-hidden="true"></span> <?php esc_html_e( 'Desktop', 'owldraft-newsletter' ); ?></button>
						<button type="button" role="tab" aria-selected="false" data-device="mobile"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span> <?php esc_html_e( 'Mobile', 'owldraft-newsletter' ); ?></button>
					</div>
					<?php if ( $posts ) : ?>
						<label class="owldraft-newsletter-preview-post">
							<span><?php esc_html_e( 'Post', 'owldraft-newsletter' ); ?></span>
							<select id="owldraft-newsletter-preview-post">
								<?php foreach ( $posts as $post ) : ?>
									<option value="<?php echo esc_attr( $post->ID ); ?>"><?php echo esc_html( wp_trim_words( get_the_title( $post ), 8 ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php endif; ?>
					<span class="owldraft-newsletter-preview-status" aria-live="polite"></span>
				</div>

				<?php if ( $posts ) : ?>
					<div class="owldraft-newsletter-test">
						<?php if ( $can ) : ?>
							<label for="owldraft-newsletter-test-to" class="screen-reader-text"><?php esc_html_e( 'Send the test to', 'owldraft-newsletter' ); ?></label>
							<input type="email" id="owldraft-newsletter-test-to" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" spellcheck="false" />
							<button type="button" class="button owldraft-newsletter-test-send"><?php esc_html_e( 'Send test email', 'owldraft-newsletter' ); ?></button>
							<span class="owldraft-newsletter-test-result" aria-live="polite"></span>
						<?php else : ?>
							<span class="description">
								<?php
								printf(
									/* translators: %s: link to the Setup tab. */
									esc_html__( 'To send a test email, %s first.', 'owldraft-newsletter' ),
									'<a href="' . esc_url( Owldraft_Newsletter_Admin::url( 'setup', array(), 'owldraft-newsletter-resend' ) ) . '">' . esc_html__( 'connect Resend and set the newsletter address', 'owldraft-newsletter' ) . '</a>'
								);
								?>
							</span>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $posts ) : ?>
					<div class="owldraft-newsletter-screen">
						<div class="owldraft-newsletter-inbox">
							<span class="owldraft-newsletter-avatar" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( $site, 0, 1 ) ) ); ?></span>
							<div>
								<div class="owldraft-newsletter-inbox-from">
									<strong><?php echo esc_html( $site ); ?></strong>
									<?php if ( '' !== $from ) : ?>
										<span>&lt;<?php echo esc_html( $from ); ?>&gt;</span>
									<?php endif; ?>
								</div>
								<div class="owldraft-newsletter-inbox-subject"></div>
								<div class="owldraft-newsletter-inbox-preheader"></div>
							</div>
						</div>
						<iframe class="owldraft-newsletter-frame" title="<?php esc_attr_e( 'Email preview', 'owldraft-newsletter' ); ?>" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>
					</div>
				<?php else : ?>
					<p class="owldraft-newsletter-screen owldraft-newsletter-no-posts"><?php esc_html_e( 'Publish a post to see the preview: it is built from a real one.', 'owldraft-newsletter' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/* -- Fields ----------------------------------------------------------- */

	private static function section_open( $title ) {
		echo '<fieldset class="owldraft-newsletter-section"><legend>' . esc_html( $title ) . '</legend>';
	}

	private static function section_close() {
		echo '</fieldset>';
	}

	private static function range_field( $key, $label, array $t, $min, $max, $class = '' ) {
		?>
		<div class="owldraft-newsletter-field owldraft-newsletter-range <?php echo esc_attr( $class ); ?>">
			<label class="owldraft-newsletter-label" for="owldraft-newsletter-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="range" id="owldraft-newsletter-<?php echo esc_attr( $key ); ?>" name="owldraft_newsletter_design[<?php echo esc_attr( $key ); ?>]" min="<?php echo (int) $min; ?>" max="<?php echo (int) $max; ?>" value="<?php echo (int) $t[ $key ]; ?>" />
			<output><?php echo (int) $t[ $key ]; ?>px</output>
		</div>
		<?php
	}

	private static function color_field( $key, $label, array $t ) {
		?>
		<div class="owldraft-newsletter-field owldraft-newsletter-color">
			<label class="owldraft-newsletter-label" for="owldraft-newsletter-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="color" id="owldraft-newsletter-<?php echo esc_attr( $key ); ?>" name="owldraft_newsletter_design[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $t[ $key ] ); ?>" />
			<code><?php echo esc_html( $t[ $key ] ); ?></code>
		</div>
		<?php
	}

	private static function check_field( $key, $label, array $t ) {
		?>
		<label class="owldraft-newsletter-check-field">
			<input type="hidden" name="owldraft_newsletter_design[<?php echo esc_attr( $key ); ?>]" value="0" />
			<input type="checkbox" name="owldraft_newsletter_design[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $t[ $key ] ); ?> />
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}
}
