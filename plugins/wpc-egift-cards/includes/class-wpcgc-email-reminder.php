<?php
defined( 'ABSPATH' ) || exit;

/**
 * Gift Card Reminder Email.
 *
 * Sends an expiration reminder to the recipient.
 */
class Wpcgc_Email_Reminder extends WC_Email {

	/**
	 * Card object from DB.
	 *
	 * @var object|null
	 */
	public $card = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'wpcgc_gift_card_reminder';
		$this->title          = __( 'WPC eGift Cards: Gift Card Reminder', 'wpc-egift-cards' );
		$this->description    = __( 'This email is sent to the recipient to remind them before their gift card expires.', 'wpc-egift-cards' );
		$this->template_html  = 'emails/gift-card-reminder.php';
		$this->template_plain = 'emails/plain/gift-card-reminder.php';
		$this->template_base  = WPCGC_DIR . 'templates/';
		$this->placeholders   = [
			'{sender_name}'    => '',
			'{recipient_name}' => '',
			'{card_code}'      => '',
			'{card_balance}'   => '',
		];

		$this->customer_email = true;

		// Trigger hook
		add_action( 'wpcgc_send_reminder_email', [ $this, 'trigger' ], 10, 1 );

		// Call parent constructor
		parent::__construct();
	}

	/**
	 * Get email subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Your gift card from {sender_name} is expiring soon!', 'wpc-egift-cards' );
	}

	/**
	 * Get email heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Don\'t forget your Gift Card!', 'wpc-egift-cards' );
	}

	/**
	 * Trigger the email.
	 *
	 * @param int $card_id Card ID.
	 */
	public function trigger( $card_id ) {
		$this->setup_locale();

		$card = Wpcgc_Card_Manager::get( $card_id );

		if ( ! $card || empty( $card->recipient_email ) ) {
			$this->restore_locale();
			return;
		}

		$this->card      = $card;
		$this->recipient = $card->recipient_email;

		$this->placeholders['{sender_name}']    = $card->sender_name ?: __( 'someone special', 'wpc-egift-cards' );
		$this->placeholders['{recipient_name}'] = $card->recipient_name;
		$this->placeholders['{card_code}']      = Wpcgc_Card_Manager::format_code( $card->code );
		$this->placeholders['{card_balance}']   = wp_strip_all_tags( wc_price( $card->current_balance, [ 'currency' => $card->currency ] ) );

		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send(
				$this->get_recipient(),
				$this->get_subject(),
				$this->get_content(),
				$this->get_headers(),
				$this->get_attachments()
			);
		}

		$this->restore_locale();
	}

	/**
	 * Get content HTML.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			[
				'card'         => $this->card,
				'email'        => $this,
				'email_heading' => $this->get_heading(),
				'sent_to_admin' => false,
				'plain_text'   => false,
			],
			'',
			$this->template_base
		);
	}

	/**
	 * Get content plain text.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			[
				'card'         => $this->card,
				'email'        => $this,
				'email_heading' => $this->get_heading(),
				'sent_to_admin' => false,
				'plain_text'   => true,
			],
			'',
			$this->template_base
		);
	}

	/**
	 * Get email attachments.
	 *
	 * @return array
	 */
	public function get_attachments() {
		$attachments = parent::get_attachments();

		if ( Wpcgc::is_pdf_enabled() && ! empty( $this->card ) && class_exists( 'Wpcgc_Pdf' ) ) {
			$pdf_path = Wpcgc_Pdf::generate_pdf_file( $this->card );
			if ( $pdf_path ) {
				$attachments[] = $pdf_path;
			}
		}

		return $attachments;
	}

	/**
	 * Initialise settings form fields.
	 */
	public function init_form_fields() {
		$placeholder_text = sprintf(
			/* translators: %s: list of available placeholders */
			__( 'Available placeholders: %s', 'wpc-egift-cards' ),
			'<code>{sender_name}</code>, <code>{recipient_name}</code>, <code>{card_code}</code>, <code>{card_balance}</code>, <code>{site_title}</code>'
		);

		$this->form_fields = [
			'enabled' => [
				'title'   => __( 'Enable/Disable', 'wpc-egift-cards' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable this email notification', 'wpc-egift-cards' ),
				'default' => 'yes',
			],
			'subject' => [
				'title'       => __( 'Subject', 'wpc-egift-cards' ),
				'type'        => 'text',
				'desc_tip'    => true,
				'description' => $placeholder_text,
				'placeholder' => $this->get_default_subject(),
				'default'     => '',
			],
			'heading' => [
				'title'       => __( 'Email heading', 'wpc-egift-cards' ),
				'type'        => 'text',
				'desc_tip'    => true,
				'description' => $placeholder_text,
				'placeholder' => $this->get_default_heading(),
				'default'     => '',
			],
			'email_type' => [
				'title'       => __( 'Email type', 'wpc-egift-cards' ),
				'type'        => 'select',
				'description' => __( 'Choose which format of email to send.', 'wpc-egift-cards' ),
				'default'     => 'html',
				'class'       => 'email_type wc-enhanced-select',
				'options'     => $this->get_email_type_options(),
				'desc_tip'    => true,
			],
		];
	}
}
