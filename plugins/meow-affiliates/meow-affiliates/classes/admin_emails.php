<?php

defined( 'ABSPATH' ) || exit;

/**
 * The Emails tab: each email with its switch, subject and text, shown exactly as it is sent (filled with the
 * latest sale), a test send, and who the emails come from.
 */
class Meow_MWAFF_Admin_Emails {

	const SENDER = 'sender';

	private $admin;
	private $core;

	public function __construct( $admin ) {
		$this->admin = $admin;
		$this->core  = $admin->core;
		add_action( 'admin_post_mwaff_email', array( $this, 'do_email' ) );
		add_action( 'admin_post_mwaff_email_sender', array( $this, 'do_sender' ) );
	}

	/** The latest real sale and its affiliate, or the newest affiliate: what the preview and the test are filled with. */
	private function sample() {
		global $wpdb;
		$referral  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE status IN ('unpaid', 'paid') ORDER BY created DESC LIMIT 1", $wpdb->mwaff_referrals ) );
		$affiliate = $this->core->db->get_affiliate( $referral ? (int) $referral->affiliate_id : (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM %i", $wpdb->mwaff_affiliates ) ) );
		return array( $affiliate, $referral );
	}

	public function do_email() {
		$this->admin->guard( 'email' );
		$key = sanitize_key( $this->admin->posted( 'email' ) );
		if ( ! $this->core->emails->get( $key ) ) {
			wp_die( esc_html__( 'Unknown email.', 'meow-affiliates' ) );
		}
		$emails         = (array) $this->core->get_option( 'emails', array() );
		$emails[ $key ] = array(
			'on'      => '' !== $this->admin->posted( 'enabled' ),
			'subject' => $this->admin->posted( 'subject' ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
			'body'    => isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '',
		);
		$this->core->update_options( array( 'emails' => $emails ) );

		$notice = 'saved';
		if ( 'test' === $this->admin->posted( 'do' ) ) {
			list( $affiliate, $referral ) = $this->sample();
			$notice = $this->core->emails->send( $key, $affiliate, $referral, wp_get_current_user()->user_email ) ? 'test-sent' : 'test-failed';
		}
		$this->admin->redirect( array( 'tab' => 'emails', 'email' => $key, 'notice' => $notice ) );
	}

	public function do_sender() {
		$this->admin->guard( 'email_sender' );
		$this->core->update_options( array(
			'from_name'     => $this->admin->posted( 'from_name' ),
			'from_email'    => sanitize_email( $this->admin->posted( 'from_email' ) ),
			'manager_email' => sanitize_email( $this->admin->posted( 'manager_email' ) ),
			'email_logo'    => esc_url_raw( $this->admin->posted( 'email_logo' ) ),
			'email_plain'   => 'plain' === $this->admin->posted( 'email_look' ),
		) );
		$this->admin->redirect( array( 'tab' => 'emails', 'email' => self::SENDER, 'notice' => 'saved' ) );
	}

	public function render() {
		$emails  = $this->core->emails->all();
		$current = sanitize_key( $this->admin->param( 'email' ) );
		if ( self::SENDER !== $current && ! isset( $emails[ $current ] ) ) {
			$current = key( $emails );
		}
		$groups = array( 'affiliate' => __( 'To the affiliate', 'meow-affiliates' ), 'you' => __( 'To you', 'meow-affiliates' ) );
		?>
		<div class="maff-mail">
			<nav class="mhq-panel maff-mail-nav">
				<?php foreach ( $groups as $to => $title ) : ?>
					<h3><?php echo esc_html( $title ); ?></h3>
					<?php foreach ( $emails as $key => $email ) : ?>
						<?php
						if ( $email['to'] !== $to ) {
							continue;
						}
						$on = $this->core->emails->get( $key )['on'];
						?>
						<a class="<?php echo $key === $current ? 'is-active' : ''; ?>" href="<?php echo esc_url( $this->admin->url( array( 'tab' => 'emails', 'email' => $key ) ) ); ?>"><?php echo esc_html( $email['label'] ); ?><span class="maff-dot<?php echo $on ? ' is-on' : ''; ?>" title="<?php echo esc_attr( $on ? __( 'Sent', 'meow-affiliates' ) : __( 'Off', 'meow-affiliates' ) ); ?>"></span></a>
					<?php endforeach; ?>
				<?php endforeach; ?>
				<h3><?php esc_html_e( 'All emails', 'meow-affiliates' ); ?></h3>
				<a class="<?php echo self::SENDER === $current ? 'is-active' : ''; ?>" href="<?php echo esc_url( $this->admin->url( array( 'tab' => 'emails', 'email' => self::SENDER ) ) ); ?>"><?php esc_html_e( 'Sender and look', 'meow-affiliates' ); ?></a>
			</nav>
			<?php
			if ( self::SENDER === $current ) {
				$this->sender_form();
			} else {
				$this->editor( $current );
			}
			?>
		</div>
		<?php
	}

	private function editor( $key ) {
		$mailer = $this->core->emails;
		$email  = $mailer->get( $key );
		list( $affiliate, $referral ) = $this->sample();
		list( $subject, $body )       = $mailer->render( $key, $affiliate, $referral );
		if ( $this->core->get_option( 'email_plain' ) ) {
			$body = '<pre style="font:14px/1.5 sans-serif;white-space:pre-wrap;margin:16px">' . esc_html( $body ) . '</pre>';
		}
		$to = 'you' === $email['to'] ? $mailer->manager_email() : ( $affiliate ? $this->core->db->email_of( $affiliate ) : '' );
		$this->admin->form_start( 'email', 'mhq-panel maff-form maff-mail-edit' );
		?>
			<input type="hidden" name="email" value="<?php echo esc_attr( $key ); ?>">
			<div class="maff-mail-head">
				<div><h3><?php echo esc_html( $email['label'] ); ?> <span class="mhq-note"><?php echo esc_html( 'you' === $email['to'] ? __( 'to you', 'meow-affiliates' ) : __( 'to the affiliate', 'meow-affiliates' ) ); ?></span></h3><p><?php echo esc_html( $email['when'] ); ?></p></div>
				<?php echo wp_kses( $this->admin->switch_html( 'enabled', $email['on'] ), Meow_MWAFF_Admin::HTML ); ?>
			</div>
			<div class="maff-field"><label for="mwaff-mail-subject"><?php esc_html_e( 'Subject', 'meow-affiliates' ); ?></label><input type="text" id="mwaff-mail-subject" name="subject" value="<?php echo esc_attr( $email['subject'] ); ?>"></div>
			<div class="maff-field"><label for="mwaff-mail-body"><?php esc_html_e( 'Text', 'meow-affiliates' ); ?></label><textarea id="mwaff-mail-body" name="body" rows="12"><?php echo esc_textarea( $email['body'] ); ?></textarea></div>
			<div class="maff-tags"><span><?php esc_html_e( 'Click to insert:', 'meow-affiliates' ); ?></span>
				<?php foreach ( $email['tags'] as $tag ) : ?><button type="button">{<?php echo esc_html( $tag ); ?>}</button><?php endforeach; ?>
			</div>
			<div class="maff-edit-actions">
				<button class="button" name="do" value="test" title="<?php /* translators: %s: an email address. */ echo esc_attr( sprintf( __( 'Saves, then sends this email to %s', 'meow-affiliates' ), wp_get_current_user()->user_email ) ); ?>"><?php esc_html_e( 'Save and send me a test', 'meow-affiliates' ); ?></button>
				<button class="button button-primary" name="do" value="save"><?php esc_html_e( 'Save', 'meow-affiliates' ); ?></button>
			</div>
		</form>
		<section class="mhq-panel maff-mail-preview">
			<dl>
				<dt><?php esc_html_e( 'From', 'meow-affiliates' ); ?></dt><dd><?php echo esc_html( $mailer->from_name() . ' <' . $mailer->from_email() . '>' ); ?></dd>
				<dt><?php esc_html_e( 'To', 'meow-affiliates' ); ?></dt><dd><?php echo esc_html( $to ); ?></dd>
				<dt><?php esc_html_e( 'Subject', 'meow-affiliates' ); ?></dt><dd><strong><?php echo esc_html( $subject ); ?></strong></dd>
			</dl>
			<iframe sandbox title="<?php esc_attr_e( 'Email preview', 'meow-affiliates' ); ?>" srcdoc="<?php echo esc_attr( $body ); ?>"></iframe>
			<p class="mhq-note"><?php echo esc_html( $affiliate ? /* translators: %s: an affiliate's name. */ sprintf( __( 'The saved text, filled with the data of %s. Save to refresh.', 'meow-affiliates' ), $this->core->db->name_of( $affiliate ) ) : __( 'No affiliate yet to fill the tags with.', 'meow-affiliates' ) ); ?></p>
		</section>
		<?php
	}

	private function sender_form() {
		$mailer = $this->core->emails;
		$rows   = array(
			'from_name'     => array( 'text', __( 'From name', 'meow-affiliates' ), '', $mailer->from_name() ),
			'from_email'    => array( 'email', __( 'From address', 'meow-affiliates' ), '', $mailer->from_email() ),
			'manager_email' => array( 'email', __( 'Manager', 'meow-affiliates' ), __( 'Receives the emails "to you".', 'meow-affiliates' ), $mailer->manager_email() ),
			'email_logo'    => array( 'url', __( 'Logo', 'meow-affiliates' ), __( 'Address of an image shown at the top of every email.', 'meow-affiliates' ), '' ),
		);
		$this->admin->form_start( 'email_sender', 'mhq-panel maff-card maff-mail-sender' );
		?>
			<h3><span class="dashicons dashicons-email-alt"></span><?php esc_html_e( 'Sender and look', 'meow-affiliates' ); ?></h3>
			<?php foreach ( $rows as $key => $row ) : ?>
				<div class="maff-row"><div class="maff-row-text"><label for="mwaff-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $row[1] ); ?></label><?php echo $row[2] ? '<p>' . esc_html( $row[2] ) . '</p>' : ''; ?></div>
					<div class="maff-row-control"><input type="<?php echo esc_attr( $row[0] ); ?>" id="mwaff-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $this->core->get_option( $key ) ); ?>" placeholder="<?php echo esc_attr( $row[3] ); ?>"></div></div>
			<?php endforeach; ?>
			<div class="maff-row"><div class="maff-row-text"><label for="mwaff-email_look"><?php esc_html_e( 'Look', 'meow-affiliates' ); ?></label><p><?php esc_html_e( 'Designed, or plain text with no logo.', 'meow-affiliates' ); ?></p></div><div class="maff-row-control">
				<select id="mwaff-email_look" name="email_look"><option value="designed"><?php esc_html_e( 'Designed', 'meow-affiliates' ); ?></option><option value="plain"<?php selected( (bool) $this->core->get_option( 'email_plain' ) ); ?>><?php esc_html_e( 'Plain text', 'meow-affiliates' ); ?></option></select></div></div>
			<div class="maff-edit-actions"><button class="button button-primary"><?php esc_html_e( 'Save', 'meow-affiliates' ); ?></button></div>
		</form>
		<?php
	}
}
