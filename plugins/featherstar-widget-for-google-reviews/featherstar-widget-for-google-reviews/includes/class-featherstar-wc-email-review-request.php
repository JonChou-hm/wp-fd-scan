<?php
/**
 * The review request as a WooCommerce email: listed under WooCommerce → Settings → Emails, sent in the shop's own
 * email template (header, colours, footer), with subject, heading, extra text and HTML/plain format set there.
 * Loaded from the woocommerce_email_classes filter, when WC_Email exists.
 *
 * @package Featherstar
 */

defined( 'ABSPATH' ) || exit;

class Featherstar_WC_Email_Review_Request extends WC_Email {

	/** @var string Google review link of this request. */
	public $link = '';

	/** @var string Customer's first name, or ''. */
	public $first_name = '';

	/** @var string Language code of the built-in texts (en, de, fr, es, it, pt, pl, nl, hu). */
	public $lang = 'en';

	/** @var string Signed unsubscribe link for the recipient. */
	public $unsubscribe_url = '';

	/** @var array|null The unsaved settings while the preview is being built (featherstar_preview()). */
	public $featherstar_preview = null;

	public function __construct() {
		$this->id             = Featherstar_Review_Requests::EMAIL_ID;
		$this->customer_email = true;
		$this->title          = __( 'Google review request', 'featherstar-widget-for-google-reviews' );
		$this->description    = __( 'Sent once, some days after an order is completed, asking the customer for an honest Google review with your review link (Featherstar Widget). The built-in text follows the order\'s language.', 'featherstar-widget-for-google-reviews' );
		$this->template_base  = FEATHERSTAR_DIR . 'templates/';
		$this->template_html  = 'emails/featherstar-review-request.php';
		$this->template_plain = 'emails/plain/featherstar-review-request.php';
		$this->placeholders   = array(
			'{shop_name}'    => '',
			'{first_name}'   => '',
			'{order_number}' => '',
			'{review_link}'  => '',
		);
		parent::__construct();

		// Example values for WooCommerce's email preview; send_request() replaces them.
		$this->lang            = Featherstar_Review_Requests::lang( get_locale() );
		$this->link            = 'https://search.google.com/local/writereview?placeid=EXAMPLE';
		$this->unsubscribe_url = home_url( '/' );
	}

	public function get_default_subject() {
		return Featherstar_Review_Requests::TEXTS[ $this->lang ]['subject'];
	}

	public function get_default_heading() {
		return Featherstar_Review_Requests::TEXTS[ $this->lang ]['heading'];
	}

	public function get_default_additional_content() {
		return '';
	}

	/**
	 * The shop's own subject or heading, or ''. Read from the saved settings, because WooCommerce caches the default of
	 * an empty field in $this->settings, which would keep the first email's language for every later one.
	 */
	private function custom( $key ) {
		if ( is_array( $this->featherstar_preview ) ) {
			return trim( (string) ( $this->featherstar_preview[ $key ] ?? '' ) );
		}
		$saved = get_option( $this->get_option_key(), array() );
		return is_array( $saved ) ? trim( (string) ( $saved[ $key ] ?? '' ) ) : '';
	}

	public function get_subject() {
		$custom = $this->custom( 'subject' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as in every WooCommerce email.
		return apply_filters( 'woocommerce_email_subject_' . $this->id, $this->format_string( '' !== $custom ? $custom : $this->get_default_subject() ), $this->object, $this );
	}

	public function get_heading() {
		$custom = $this->custom( 'heading' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as in every WooCommerce email.
		return apply_filters( 'woocommerce_email_heading_' . $this->id, $this->format_string( '' !== $custom ? $custom : $this->get_default_heading() ), $this->object, $this );
	}

	/** WooCommerce's fields (on/off, subject, heading, extra text, format) plus timing and permission. */
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields['enabled']['default'] = 'no';
		$builtin                                 = ' ' . __( 'Leave empty for the built-in text in the order\'s language (English, German, French, Spanish, Italian, Portuguese, Polish, Dutch or Hungarian; others get English).', 'featherstar-widget-for-google-reviews' );
		$this->form_fields['subject']['description'] = trim( ( $this->form_fields['subject']['description'] ?? '' ) . $builtin . ' {shop_name}, {first_name}, {order_number}' );
		$this->form_fields['heading']['description'] = trim( ( $this->form_fields['heading']['description'] ?? '' ) . $builtin );
		$extra = array(
			'delay'   => array(
				'title'             => __( 'Days after completion', 'featherstar-widget-for-google-reviews' ),
				'type'              => 'number',
				'default'           => '7',
				'custom_attributes' => array(
					'min' => 1,
					'max' => 30,
				),
				'description'       => __( 'The request goes out this many days after the order is marked completed (1–30).', 'featherstar-widget-for-google-reviews' ),
			),
			'consent' => array(
				'title'       => __( 'Who gets it', 'featherstar-widget-for-google-reviews' ),
				'type'        => 'select',
				'class'       => 'wc-enhanced-select',
				'default'     => 'existing_customer',
				'options'     => array(
					'existing_customer' => __( 'All customers, with an unsubscribe link', 'featherstar-widget-for-google-reviews' ),
					'checkbox'          => __( 'Only customers who tick a consent box at checkout', 'featherstar-widget-for-google-reviews' ),
				),
				'description' => __( 'Every email has a one-click unsubscribe link. If your country\'s rules need consent for review requests by email (in Germany, for example), choose the second option: it adds an optional, unticked box to the classic and the block checkout. Everyone gets the same link and nothing is offered in return: Google does not allow review gating or incentives.', 'featherstar-widget-for-google-reviews' ),
			),
			'design'      => array(
				'title'       => __( 'Design', 'featherstar-widget-for-google-reviews' ),
				'type'        => 'select',
				'class'       => 'wc-enhanced-select',
				'default'     => 'featherstar',
				'options'     => array(
					'featherstar' => __( 'Featherstar card (customise it below)', 'featherstar-widget-for-google-reviews' ),
					'woocommerce' => __( 'Your WooCommerce email template', 'featherstar-widget-for-google-reviews' ),
				),
				'description' => __( 'The Featherstar card is a light, centred card with your logo, a row of stars and a big button. The WooCommerce template uses the header, colours and footer of your other shop emails. The options below apply to the Featherstar card.', 'featherstar-widget-for-google-reviews' ),
			),
			'logo'        => array(
				'title'       => __( 'Logo', 'featherstar-widget-for-google-reviews' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => 'https://',
				'description' => __( 'Address of your logo image (Media Library → copy URL), shown at the top, at most 48 px high. Leave empty to use the WooCommerce email header image, or your shop name in text.', 'featherstar-widget-for-google-reviews' ),
			),
			'accent'      => array(
				'title'       => __( 'Accent colour', 'featherstar-widget-for-google-reviews' ),
				'type'        => 'color',
				'default'     => '#b8740f',
				'css'         => 'width:6em;',
				'description' => __( 'The button and the stars.', 'featherstar-widget-for-google-reviews' ),
			),
			'background'  => array(
				'title'   => __( 'Background colour', 'featherstar-widget-for-google-reviews' ),
				'type'    => 'color',
				'default' => '#f5f1ea',
				'css'     => 'width:6em;',
			),
			'button_text' => array(
				'title'       => __( 'Button text', 'featherstar-widget-for-google-reviews' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => self::builtin_text( 'button' ),
				'description' => __( 'Leave empty for the built-in text in the order\'s language.', 'featherstar-widget-for-google-reviews' ),
			),
			'stars'       => array(
				'title'   => __( 'Stars', 'featherstar-widget-for-google-reviews' ),
				'type'    => 'checkbox',
				'label'   => __( 'Show five stars above the button (they all open the same Google link)', 'featherstar-widget-for-google-reviews' ),
				'default' => 'yes',
			),
			'credit'      => array(
				'title'   => __( 'Credit', 'featherstar-widget-for-google-reviews' ),
				'type'    => 'checkbox',
				'label'   => __( 'Add a small "Sent with Featherstar" line at the bottom', 'featherstar-widget-for-google-reviews' ),
				'default' => 'no',
			),
		);
		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '10.8', '>=' ) ) {
			// WooCommerce 10.8+ has its own review request (product reviews); without this, customers could get two.
			$with_woocommerce = array(
				'with_woocommerce' => array(
					'title'       => __( 'WooCommerce\'s own review request', 'featherstar-widget-for-google-reviews' ),
					'type'        => 'select',
					'class'       => 'wc-enhanced-select',
					'default'     => 'combine',
					'options'     => array(
						'combine' => __( 'When it is on, add the Google button to it instead of sending this email (recommended)', 'featherstar-widget-for-google-reviews' ),
						'both'    => __( 'Send both emails', 'featherstar-widget-for-google-reviews' ),
					),
					'description' => __( 'WooCommerce can send its own review request, which asks for product reviews on your site (WooCommerce → Settings → Advanced → Features → Customer review request). When it is on, customers could get two review emails. With the first option they get one: WooCommerce\'s email, on its timing, with your Google button and an unsubscribe link added for the customers this email would have gone to. Orders WooCommerce sends no review email for still get this one.', 'featherstar-widget-for-google-reviews' ),
				),
			);
			$at    = array_search( 'consent', array_keys( $extra ), true ) + 1;
			$extra = array_slice( $extra, 0, $at, true ) + $with_woocommerce + array_slice( $extra, $at, null, true );
		}
		$this->form_fields = array_slice( $this->form_fields, 0, 1, true ) + $extra + array_slice( $this->form_fields, 1, null, true );
	}

	/**
	 * Sends one request. Featherstar_Review_Requests decides who gets one; this only builds and sends it.
	 *
	 * @return bool Whether wp_mail accepted it.
	 */
	public function send_request( $recipient, $first_name, $order_number, $link, $lang, $order = null ) {
		$this->setup_locale();
		$this->object          = $order;
		$this->recipient       = $recipient;
		$this->first_name      = (string) $first_name;
		$this->lang            = Featherstar_Review_Requests::lang( $lang );
		$this->link            = $link;
		$this->unsubscribe_url = Featherstar_Review_Requests::unsubscribe_url( $recipient );
		$this->placeholders['{shop_name}']    = $this->get_blogname();
		$this->placeholders['{first_name}']   = $this->first_name;
		$this->placeholders['{order_number}'] = (string) $order_number;
		$this->placeholders['{review_link}']  = $link;
		$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();
		return (bool) $sent;
	}

	/**
	 * The email as it would go out with the settings in $post (the fields of Featherstar → Review requests, checked
	 * like on saving, and not saved), for the preview beside them. To the admin's own name, in the admin's language.
	 *
	 * @param array $post The posted form, as in $_POST.
	 * @return array { subject, html }
	 */
	public function featherstar_preview( $post ) {
		$settings = array();
		foreach ( $this->get_form_fields() as $key => $field ) {
			try {
				$settings[ $key ] = $this->get_field_value( $key, $field, $post );
			} catch ( Exception $e ) {
				$settings[ $key ] = $this->get_option( $key );
			}
		}
		$this->init_settings();
		$kept                      = $this->settings;
		$this->settings            = $settings;
		$this->featherstar_preview = $settings;
		$user                      = wp_get_current_user();
		$link                      = Featherstar_Review_Requests::review_url();
		$this->object              = null;
		$this->recipient           = $user->user_email;
		$this->first_name          = (string) $user->first_name;
		$this->lang                = Featherstar_Review_Requests::lang( get_user_locale() );
		$this->link                = '' !== $link ? $link : 'https://search.google.com/local/writereview?placeid=EXAMPLE';
		$this->unsubscribe_url     = home_url( '/' );
		$this->placeholders['{shop_name}']    = $this->get_blogname();
		$this->placeholders['{first_name}']   = $this->first_name;
		$this->placeholders['{order_number}'] = '1234';
		$this->placeholders['{review_link}']  = $this->link;
		$subject = $this->get_subject();
		if ( 'plain' === ( $settings['email_type'] ?? '' ) ) {
			$html = '<pre style="margin:0;padding:20px;white-space:pre-wrap;font:14px/1.6 monospace;color:#222;background:#fff">' . esc_html( $this->get_content_plain() ) . '</pre>';
		} else {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as when it sends the email.
			$html = apply_filters( 'woocommerce_mail_content', $this->style_inline( $this->get_content_html() ) );
		}
		$this->settings            = $kept;
		$this->featherstar_preview = null;
		return array(
			'subject' => $subject,
			'html'    => $html,
		);
	}

	/** A built-in text in the site's language, for placeholders in the settings form. */
	private static function builtin_text( $key ) {
		return Featherstar_Review_Requests::TEXTS[ Featherstar_Review_Requests::lang( get_locale() ) ][ $key ];
	}

	/** True for the Featherstar card, false for the shop's WooCommerce template. */
	public function featherstar_design() {
		return 'woocommerce' !== $this->get_option( 'design', 'featherstar' );
	}

	/** A colour setting, or its default when it is not a #rrggbb value. */
	private function colour( $key, $fallback ) {
		$c = (string) $this->get_option( $key, $fallback );
		return preg_match( '/^#[0-9a-f]{6}$/i', $c ) ? $c : $fallback;
	}

	private function template_args( $plain_text ) {
		$t        = Featherstar_Review_Requests::TEXTS[ $this->lang ];
		$greeting = ( '' !== trim( $this->first_name ) && '' !== $t['named'] ) ? $t['named'] : $t['greeting'];
		$button   = trim( (string) $this->custom( 'button_text' ) );
		$logo     = trim( (string) $this->get_option( 'logo', '' ) );
		if ( '' === $logo ) {
			$logo = (string) get_option( 'woocommerce_email_header_image', '' );
		}
		$this->placeholders['{shop_name}']   = $this->get_blogname();
		$this->placeholders['{review_link}'] = $this->link;
		return array(
			'order'              => $this->object,
			'email_heading'      => $this->get_heading(),
			'greeting'           => $this->format_string( $greeting ),
			'body'               => $this->format_string( $t['body'] ),
			'review_link'        => $this->link,
			'button'             => '' !== $button ? $this->format_string( $button ) : $t['button'],
			'footer'             => $t['footer'],
			'unsubscribe_url'    => $this->unsubscribe_url,
			'additional_content' => $this->get_additional_content(),
			'shop_name'          => $this->get_blogname(),
			'logo'               => 0 === strpos( $logo, 'https://' ) || 0 === strpos( $logo, 'http://' ) ? $logo : '',
			'accent'             => $this->colour( 'accent', '#b8740f' ),
			'background'         => $this->colour( 'background', '#f5f1ea' ),
			'stars'              => 'no' !== $this->get_option( 'stars', 'yes' ),
			'credit'             => 'yes' === $this->get_option( 'credit', 'no' ),
			'lang'               => $this->lang,
			'sent_to_admin'      => false,
			'plain_text'         => $plain_text,
			'email'              => $this,
		);
	}

	public function get_content_html() {
		$template = $this->featherstar_design() ? 'emails/featherstar-review-request-card.php' : $this->template_html;
		return wc_get_template_html( $template, $this->template_args( false ), '', $this->template_base );
	}

	/** The Featherstar card carries its own inline styles; WooCommerce's email CSS is only for its own template. */
	public function style_inline( $content ) {
		return $this->featherstar_design() ? $content : parent::style_inline( $content );
	}

	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}
}
