<?php
defined( 'ABSPATH' ) || exit;

/** Primo Reservations → Emails: branding, wording, live preview and test sends. */
class Primores_Email_Admin {

	public static function init() {
		add_action( 'admin_post_primores_save_emails', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_primores_test_email', array( __CLASS__, 'test' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( Primores_REST::NS, '/manage/email-preview', array(
				'methods'             => 'POST',
				'permission_callback' => array( 'Primores_REST', 'can_manage' ),
				'callback'            => array( __CLASS__, 'rest_preview' ),
			) );
		} );
	}

	public static function rest_preview( WP_REST_Request $req ) {
		$p    = $req->get_json_params() ?: array();
		$type = in_array( $p['type'] ?? '', array( 'confirm', 'cancel', 'staff' ), true ) ? $p['type'] : 'confirm';
		$o    = wp_parse_args( Primores_Emails::sanitize( (array) ( $p['settings'] ?? array() ) ), Primores_Emails::defaults() );
		$r    = Primores_Emails::sample();
		if ( 'cancel' === $type ) {
			$r['status'] = 'cancelled';
		}
		$subject = 'staff' === $type ? __( 'New online reservation', 'primo-reservations' ) . ': Jamie Rivera (4)' : strtr( 'cancel' === $type ? $o['subject_cancel'] : $o['subject_confirm'], array(
			'{first_name}' => 'Jamie', '{last_name}' => 'Rivera', '{restaurant}' => Primores_Settings::get( 'restaurant_name' ), '{date}' => Primores_Emails::nice_date( $r['date'] ),
			'{time}' => Primores_Emails::nice_time( $r['time'] ), '{party}' => '4', '{code}' => $r['code'], '{phone}' => (string) Primores_Settings::get( 'phone' ),
		) );
		return rest_ensure_response( array( 'html' => Primores_Emails::render( $type, $r, 'preview-token', $o ), 'subject' => $subject ) );
	}

	public static function save() {
		if ( ! current_user_can( Primores_Install::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'Not allowed.', 'primo-reservations' ), 403 );
		}
		check_admin_referer( 'primores_save_emails' );
		update_option( 'primores_email', Primores_Emails::sanitize( isset( $_POST['em'] ) ? (array) wp_unslash( $_POST['em'] ) : array() ), false ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every field is sanitized in Primores_Emails::sanitize().
		wp_safe_redirect( admin_url( 'admin.php?page=primores-emails&hl_msg=saved' ) );
		exit;
	}

	public static function test() {
		if ( ! current_user_can( Primores_Install::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'Not allowed.', 'primo-reservations' ), 403 );
		}
		check_admin_referer( 'primores_test_email' );
		$to   = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'confirm';
		$type = in_array( $type, array( 'confirm', 'cancel', 'staff' ), true ) ? $type : 'confirm';
		$r    = Primores_Emails::sample();
		$o    = Primores_Emails::opts();
		$subj = 'staff' === $type ? '[Test] New online reservation: Jamie Rivera (4)' : '[Test] ' . strtr( 'cancel' === $type ? $o['subject_cancel'] : $o['subject_confirm'], array( '{first_name}' => 'Jamie', '{restaurant}' => Primores_Settings::get( 'restaurant_name' ), '{date}' => Primores_Emails::nice_date( $r['date'] ), '{time}' => Primores_Emails::nice_time( $r['time'] ), '{party}' => '4', '{code}' => $r['code'], '{last_name}' => 'Rivera', '{phone}' => (string) Primores_Settings::get( 'phone' ) ) );
		$ok   = is_email( $to ) && Primores_Emails::send( $to, $subj, $type, $r, 'cancel' === $type ? '' : 'test-token', 'confirm' === $type );
		wp_safe_redirect( add_query_arg( array( 'page' => 'primores-emails', 'hl_msg' => $ok ? 'sent' : 'failed' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function page() {
		if ( ! current_user_can( Primores_Install::CAP_MANAGE ) ) {
			return;
		}
		$o    = Primores_Emails::opts();
		$msg  = isset( $_GET['hl_msg'] ) ? sanitize_key( wp_unslash( $_GET['hl_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
		$user = wp_get_current_user();
		$text = function ( $k, $label, $type = 'text', $placeholder = '' ) use ( $o ) {
			printf( '<p><label>%s<br><input type="%s" name="em[%s]" value="%s" class="large-text" placeholder="%s"></label></p>', esc_html( $label ), esc_attr( $type ), esc_attr( $k ), esc_attr( $o[ $k ] ), esc_attr( $placeholder ) );
		};
		$area = function ( $k, $label, $rows = 3 ) use ( $o ) {
			printf( '<p><label>%s<br><textarea name="em[%s]" rows="%d" class="large-text">%s</textarea></label></p>', esc_html( $label ), esc_attr( $k ), (int) $rows, esc_textarea( $o[ $k ] ) );
		};
		$color = function ( $k, $label ) use ( $o ) {
			printf( '<div class="hle-color"><span class="hle-color-label">%s</span><input type="text" class="hl-color" name="em[%s]" value="%s" data-default-color="%s" aria-label="%s"></div>', esc_html( $label ), esc_attr( $k ), esc_attr( $o[ $k ] ), esc_attr( Primores_Emails::defaults()[ $k ] ), esc_attr( $label ) );
		};
		?>
		<div class="wrap hl-admin hle">
			<h1><?php esc_html_e( 'Guest Emails', 'primo-reservations' ); ?></h1>
			<?php if ( 'saved' === $msg ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Email design saved.', 'primo-reservations' ); ?></p></div><?php endif; ?>
			<?php if ( 'sent' === $msg ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Test email sent. Check your inbox (and spam folder, the first time).', 'primo-reservations' ); ?></p></div><?php endif; ?>
			<?php if ( 'failed' === $msg ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'The test email could not be sent. Check the address, or set up an SMTP plugin so WordPress can send mail reliably.', 'primo-reservations' ); ?></p></div><?php endif; ?>
			<?php if ( ! Primores_Settings::get( 'guest_emails' ) ) : ?><div class="notice notice-warning"><p><?php esc_html_e( 'Guest emails are currently turned off under Primo Reservations → Settings.', 'primo-reservations' ); ?></p></div><?php endif; ?>

			<div class="hle-grid">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="hle-form">
					<input type="hidden" name="action" value="primores_save_emails">
					<?php wp_nonce_field( 'primores_save_emails' ); ?>

					<div class="hl-box">
						<h2><?php esc_html_e( 'Branding', 'primo-reservations' ); ?></h2>
						<div class="hl-img-field">
							<span class="hl-img-label"><?php esc_html_e( 'Logo', 'primo-reservations' ); ?></span>
							<input type="hidden" name="em[logo_id]" id="hle-logo-id" value="<?php echo (int) $o['logo_id']; ?>">
							<div id="hle-logo-preview" class="hle-logo" style="background:<?php echo esc_attr( $o['header_bg'] ); ?>"><?php echo $o['logo_id'] ? wp_get_attachment_image( $o['logo_id'], 'medium' ) : ''; ?></div>
							<button type="button" class="button" id="hle-logo-pick"><?php echo $o['logo_id'] ? esc_html__( 'Change logo', 'primo-reservations' ) : esc_html__( 'Choose logo', 'primo-reservations' ); ?></button>
							<button type="button" class="button-link hl-del" id="hle-logo-remove" <?php echo $o['logo_id'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'primo-reservations' ); ?></button>
							<p class="description"><?php esc_html_e( 'A PNG with a transparent background works best. Without a logo, your restaurant name is shown in the header.', 'primo-reservations' ); ?></p>
						</div>
						<p><label><?php esc_html_e( 'Logo width', 'primo-reservations' ); ?> <input type="range" min="60" max="400" step="10" name="em[logo_width]" value="<?php echo (int) $o['logo_width']; ?>" oninput="this.nextElementSibling.textContent=this.value+'px'"> <span><?php echo (int) $o['logo_width']; ?>px</span></label></p>
						<div class="hle-colors">
							<?php $color( 'header_bg', __( 'Header background', 'primo-reservations' ) ); ?>
							<?php $color( 'accent', __( 'Buttons & accents', 'primo-reservations' ) ); ?>
							<?php $color( 'page_bg', __( 'Email background', 'primo-reservations' ) ); ?>
						</div>
					</div>

					<div class="hl-box">
						<h2><?php esc_html_e( 'Confirmation email', 'primo-reservations' ); ?></h2>
						<?php $text( 'subject_confirm', __( 'Subject', 'primo-reservations' ) ); ?>
						<?php $text( 'heading_confirm', __( 'Headline', 'primo-reservations' ) ); ?>
						<?php $area( 'intro_confirm', __( 'Message (each line becomes a paragraph)', 'primo-reservations' ) ); ?>
						<p><label><input type="checkbox" name="em[calendar]" value="1" <?php checked( $o['calendar'] ); ?>> <?php esc_html_e( 'Show an “Add to calendar” button', 'primo-reservations' ); ?></label><br>
							<label><input type="checkbox" name="em[ics]" value="1" <?php checked( $o['ics'] ); ?>> <?php esc_html_e( 'Attach a calendar invite (.ics) — works with Apple, Outlook and Google calendars', 'primo-reservations' ); ?></label></p>
					</div>

					<div class="hl-box">
						<h2><?php esc_html_e( 'Cancellation email', 'primo-reservations' ); ?></h2>
						<?php $text( 'subject_cancel', __( 'Subject', 'primo-reservations' ) ); ?>
						<?php $text( 'heading_cancel', __( 'Headline', 'primo-reservations' ) ); ?>
						<?php $area( 'intro_cancel', __( 'Message', 'primo-reservations' ), 2 ); ?>
					</div>

					<div class="hl-box">
						<h2><?php esc_html_e( 'Footer & links', 'primo-reservations' ); ?></h2>
						<?php $text( 'address', __( 'Street address (adds a “Get directions” button)', 'primo-reservations' ) ); ?>
						<?php $text( 'website', __( 'Website', 'primo-reservations' ), 'url' ); ?>
						<div class="hle-two">
							<?php $text( 'instagram', __( 'Instagram link', 'primo-reservations' ), 'url', 'https://instagram.com/…' ); ?>
							<?php $text( 'facebook', __( 'Facebook link', 'primo-reservations' ), 'url', 'https://facebook.com/…' ); ?>
						</div>
						<?php $area( 'footer', __( 'Small print (hours, parking, policies…)', 'primo-reservations' ), 3 ); ?>
					</div>

					<div class="hl-box">
						<h2><?php esc_html_e( 'Sender', 'primo-reservations' ); ?></h2>
						<div class="hle-two">
							<?php $text( 'from_name', __( 'From name', 'primo-reservations' ), 'text', Primores_Settings::get( 'restaurant_name' ) ); ?>
							<?php $text( 'from_email', __( 'From email', 'primo-reservations' ), 'email', get_option( 'admin_email' ) ); ?>
						</div>
						<?php $text( 'reply_to', __( 'Replies go to', 'primo-reservations' ), 'email', __( 'Same as From email', 'primo-reservations' ) ); ?>
						<p class="description"><?php esc_html_e( 'Use an address on your own domain (e.g. reservations@yourrestaurant.com) so emails don’t land in spam. An SMTP plugin (e.g. WP Mail SMTP) makes delivery much more reliable.', 'primo-reservations' ); ?></p>
					</div>

					<p class="description hle-tags"><?php esc_html_e( 'You can use these in subjects, headlines and messages:', 'primo-reservations' ); ?>
						<code>{first_name}</code> <code>{last_name}</code> <code>{restaurant}</code> <code>{date}</code> <code>{time}</code> <code>{party}</code> <code>{code}</code> <code>{phone}</code><?php foreach ( (array) apply_filters( 'primores_email_placeholders', array() ) as $tag ) { echo ' <code>' . esc_html( $tag ) . '</code>'; } ?></p>
					<?php submit_button( __( 'Save email design', 'primo-reservations' ) ); ?>
				</form>

				<div class="hle-preview">
					<div class="hle-sticky">
						<div class="hle-tabs">
							<button type="button" class="on" data-type="confirm"><?php esc_html_e( 'Confirmation', 'primo-reservations' ); ?></button>
							<button type="button" data-type="cancel"><?php esc_html_e( 'Cancellation', 'primo-reservations' ); ?></button>
							<button type="button" data-type="staff"><?php esc_html_e( 'Staff notice', 'primo-reservations' ); ?></button>
							<span class="hle-size">
								<button type="button" class="on" data-w="100%"><?php esc_html_e( 'Desktop', 'primo-reservations' ); ?></button>
								<button type="button" data-w="390px"><?php esc_html_e( 'Phone', 'primo-reservations' ); ?></button>
							</span>
						</div>
						<div class="hle-subject"><span><?php esc_html_e( 'Subject:', 'primo-reservations' ); ?></span> <strong id="hle-subject"></strong></div>
						<div class="hle-frame-wrap"><iframe id="hle-frame" title="<?php esc_attr_e( 'Email preview', 'primo-reservations' ); ?>"></iframe></div>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hle-test">
							<input type="hidden" name="action" value="primores_test_email">
							<input type="hidden" name="type" value="confirm" id="hle-test-type">
							<?php wp_nonce_field( 'primores_test_email' ); ?>
							<input type="email" name="to" value="<?php echo esc_attr( $user->user_email ); ?>" required>
							<button class="button"><?php esc_html_e( 'Send test email', 'primo-reservations' ); ?></button>
							<span class="description"><?php esc_html_e( 'Sends the saved design — save first.', 'primo-reservations' ); ?></span>
						</form>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
