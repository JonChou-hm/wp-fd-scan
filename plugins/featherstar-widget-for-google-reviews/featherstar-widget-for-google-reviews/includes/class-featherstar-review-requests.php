<?php
/**
 * WooCommerce review requests: some days after an order is completed, one polite email asks the customer for a
 * Google review. The shop sends it as a WooCommerce email (its own template and mail setup); Featherstar's servers are
 * not involved and store nothing.
 *
 * Rules that cannot be switched off: everyone gets the same Google link (no gating), nothing is offered in return,
 * at most one request per address in 12 months, and an unsubscribe link in every email.
 *
 * WooCommerce 10.8+ can send its own review request (product reviews on the shop's site). When it is on, the Google
 * request rides along in that email by default instead of going out as a second one.
 *
 * @package Featherstar
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Review_Requests {

	const EMAIL_ID    = 'featherstar_review_request';  // WooCommerce → Settings → Emails; settings in woocommerce_{id}_settings
	const LOG_OPTION  = 'featherstar_review_requests_log';   // sha256(email) => last request time
	const UNSUB       = 'featherstar_review_requests_unsub'; // sha256(email) => unsubscribe time
	const STATS       = 'featherstar_review_requests_stats';
	const HOOK        = 'featherstar_send_review_request';
	const CONSENT_KEY = '_featherstar_review_consent';
	const YEAR        = 31536000;
	const BLOCK_FIELD = 'featherstar/review-consent';
	const WC_EMAIL_ID = 'customer_review_request';         // WooCommerce's own review request email (10.8+)
	const WC_HOOK     = 'woocommerce_send_review_request'; // its Action Scheduler hook, args array( order id )
	const WC_PLAIN    = 'emails/plain/customer-review-request.php';

	/**
	 * Product types of booking plugins: WooCommerce Bookings and YITH Booking (booking), Accommodation Bookings,
	 * WooCommerce Appointments, YITH Event Tickets (ticket-event).
	 */
	const BOOKING_TYPES = array( 'booking', 'accommodation-booking', 'appointment', 'ticket-event' );

	/** @var array The Google part for WooCommerce's review request, decided once per order: order id => array|null. */
	private static $wc_parts = array();

	/** @var WC_Email|null WooCommerce's review request while its plain-text version is being rendered. */
	private static $wc_plain = null;

	/**
	 * Built-in texts for shops, in the dashboard's request-kit languages. Not gettext: the email goes out in the
	 * order's language, whatever language the admin or the cron run uses. Polish keeps the plain greeting, as its
	 * forms of address depend on gender.
	 */
	const TEXTS = array(
		'en' => array(
			'subject'  => 'How was your order from {shop_name}?',
			'heading'  => 'We\'d love your feedback',
			'button'   => 'Write a review on Google',
			'greeting' => 'Hi,',
			'named'    => 'Hi {first_name},',
			'body'     => "Thank you for your order. We'd love to hear what you think – a short, honest review on Google helps others decide:\n{review_link}\n\nThank you!\n{shop_name}",
			'footer'   => "You received this email because you ordered from us. Don't want such emails? Unsubscribe: %s",
			'consent'  => 'You may email me once to ask for a Google review of my purchase.',
			'also'     => 'We\'d also be grateful for a short, honest review on Google – it helps others find us.',
			'qr'       => 'How was your order? Scan the code to leave us an honest review on Google.',
		),
		'de' => array(
			'subject'  => 'Wie zufrieden sind Sie mit Ihrer Bestellung bei {shop_name}?',
			'heading'  => 'Ihre Meinung ist uns wichtig',
			'button'   => 'Bewertung auf Google schreiben',
			'greeting' => 'Hallo,',
			'named'    => 'Hallo {first_name},',
			'body'     => "vielen Dank für Ihre Bestellung. Wir freuen uns über Ihre ehrliche Meinung – eine kurze Bewertung auf Google hilft anderen bei der Entscheidung:\n{review_link}\n\nVielen Dank!\n{shop_name}",
			'footer'   => 'Sie erhalten diese E-Mail, weil Sie bei uns bestellt haben. Keine solchen E-Mails mehr? Abmelden: %s',
			'consent'  => 'Sie dürfen mich einmalig per E-Mail um eine Google-Bewertung meines Einkaufs bitten.',
			'also'     => 'Über eine kurze, ehrliche Bewertung auf Google würden wir uns ebenfalls sehr freuen – sie hilft anderen, uns zu finden.',
			'qr'       => 'Wie war Ihre Bestellung? Scannen Sie den Code und bewerten Sie uns ehrlich auf Google.',
		),
		'fr' => array(
			'subject'  => 'Votre commande chez {shop_name} vous a-t-elle plu ?',
			'heading'  => 'Votre avis compte pour nous',
			'button'   => 'Écrire un avis sur Google',
			'greeting' => 'Bonjour,',
			'named'    => 'Bonjour {first_name},',
			'body'     => "Merci pour votre commande. Votre avis sincère nous ferait très plaisir – quelques mots sur Google aident d’autres clients à faire leur choix :\n{review_link}\n\nMerci beaucoup !\n{shop_name}",
			'footer'   => 'Vous recevez cet e-mail parce que vous avez commandé chez nous. Vous ne souhaitez plus recevoir ce type d’e-mail ? Se désabonner : %s',
			'consent'  => 'Vous pouvez m’envoyer un e-mail une seule fois pour me demander un avis Google sur mon achat.',
			'also'     => 'Un court avis sincère sur Google nous ferait aussi très plaisir – il aide d’autres personnes à nous trouver.',
			'qr'       => "Comment s’est passée votre commande\u{00A0}? Scannez le code pour laisser un avis sincère sur Google.",
		),
		'es' => array(
			'subject'  => '¿Qué tal su pedido de {shop_name}?',
			'heading'  => 'Su opinión nos importa',
			'button'   => 'Escribir una reseña en Google',
			'greeting' => 'Hola:',
			'named'    => 'Hola, {first_name}:',
			'body'     => "Gracias por su pedido. Nos encantaría conocer su opinión sincera – una breve reseña en Google ayuda a otras personas a decidirse:\n{review_link}\n\n¡Muchas gracias!\n{shop_name}",
			'footer'   => 'Recibe este correo porque ha hecho un pedido con nosotros. ¿No quiere recibir más correos como este? Darse de baja: %s',
			'consent'  => 'Pueden enviarme un correo una sola vez para pedirme una reseña en Google sobre mi compra.',
			'also'     => 'También le agradeceríamos una breve reseña sincera en Google: ayuda a otras personas a encontrarnos.',
			'qr'       => '¿Qué tal su pedido? Escanee el código para dejarnos una reseña sincera en Google.',
		),
		'it' => array(
			'subject'  => 'Com’è andato il Suo ordine da {shop_name}?',
			'heading'  => 'La Sua opinione è importante per noi',
			'button'   => 'Scrivi una recensione su Google',
			'greeting' => 'Gentile cliente,',
			'named'    => 'Gentile {first_name},',
			'body'     => "grazie per il Suo ordine. Ci farebbe molto piacere conoscere la Sua opinione sincera – una breve recensione su Google aiuta altre persone a scegliere:\n{review_link}\n\nGrazie di cuore!\n{shop_name}",
			'footer'   => 'Riceve questa e-mail perché ha effettuato un ordine da noi. Non desidera più e-mail di questo tipo? Annulli l’iscrizione: %s',
			'consent'  => 'Potete inviarmi una sola e-mail per chiedermi una recensione su Google del mio acquisto.',
			'also'     => 'Le saremmo grati anche per una breve recensione sincera su Google: aiuta altre persone a trovarci.',
			'qr'       => 'Com’è andato il Suo ordine? Scansioni il codice per lasciarci una recensione sincera su Google.',
		),
		'pt' => array(
			'subject'  => 'Como correu a sua encomenda de {shop_name}?',
			'heading'  => 'A sua opinião é importante para nós',
			'button'   => 'Escrever uma avaliação no Google',
			'greeting' => 'Olá,',
			'named'    => 'Olá, {first_name},',
			'body'     => "Obrigado pela sua encomenda. Gostávamos muito de saber a sua opinião sincera – uma breve avaliação no Google ajuda outras pessoas a decidir:\n{review_link}\n\nMuito obrigado!\n{shop_name}",
			'footer'   => 'Recebeu este e-mail porque fez uma encomenda connosco. Não quer receber e-mails destes? Cancelar: %s',
			'consent'  => 'Podem enviar-me um e-mail uma única vez a pedir uma avaliação no Google da minha compra.',
			'also'     => 'Agradecíamos também uma breve avaliação sincera no Google – ajuda outras pessoas a encontrar-nos.',
			'qr'       => 'Como correu a sua encomenda? Leia o código para nos deixar uma avaliação sincera no Google.',
		),
		'pl' => array(
			'subject'  => 'Prosimy o opinię o zamówieniu – {shop_name}',
			'heading'  => 'Państwa opinia jest dla nas ważna',
			'button'   => 'Napisz opinię w Google',
			'greeting' => 'Dzień dobry,',
			'named'    => '',
			'body'     => "dziękujemy za zamówienie. Będzie nam bardzo miło, jeśli podzielą się Państwo szczerą opinią – krótka recenzja w Google pomaga innym w wyborze:\n{review_link}\n\nSerdecznie dziękujemy!\n{shop_name}",
			'footer'   => 'Otrzymują Państwo tę wiadomość, ponieważ złożyli Państwo u nas zamówienie. Nie chcą Państwo takich wiadomości? Wypisz się: %s',
			'consent'  => 'Wyrażam zgodę na jednorazową prośbę e-mailową o opinię w Google o moim zakupie.',
			'also'     => 'Będziemy też wdzięczni za krótką, szczerą opinię w Google – pomaga ona innym nas znaleźć.',
			'qr'       => 'Jak oceniają Państwo zamówienie? Prosimy zeskanować kod i wystawić nam szczerą opinię w Google.',
		),
		'nl' => array(
			'subject'  => 'Hoe bevalt uw bestelling bij {shop_name}?',
			'heading'  => 'Uw mening is belangrijk voor ons',
			'button'   => 'Schrijf een review op Google',
			'greeting' => 'Hallo,',
			'named'    => 'Hallo {first_name},',
			'body'     => "Bedankt voor uw bestelling. We horen graag uw eerlijke mening – een korte review op Google helpt anderen bij hun keuze:\n{review_link}\n\nHartelijk dank!\n{shop_name}",
			'footer'   => 'U ontvangt deze e-mail omdat u bij ons heeft besteld. Wilt u zulke e-mails niet meer ontvangen? Afmelden: %s',
			'consent'  => 'U mag mij één keer per e-mail om een Google-review van mijn aankoop vragen.',
			'also'     => 'We zouden ook erg blij zijn met een korte, eerlijke review op Google – zo vinden anderen ons makkelijker.',
			'qr'       => 'Hoe was uw bestelling? Scan de code en laat een eerlijke review voor ons achter op Google.',
		),
		'hu' => array(
			'subject'  => 'Milyen volt a rendelése? – {shop_name}',
			'heading'  => 'Kíváncsiak vagyunk a véleményére',
			'button'   => 'Értékelés írása a Google-on',
			'greeting' => 'Kedves Vásárlónk!',
			'named'    => 'Kedves {first_name}!',
			'body'     => "Köszönjük a rendelését. Szívesen olvasnánk az őszinte véleményét – egy rövid Google-értékelés sokat segít másoknak a döntésben:\n{review_link}\n\nKöszönjük!\n{shop_name}",
			'footer'   => 'Azért kapta ezt a levelet, mert rendelt tőlünk. Nem szeretne ilyen leveleket kapni? Leiratkozás: %s',
			'consent'  => 'Megkereshettek e-mailben, hogy értékeljem a vásárlást a Google-on.',
			'also'     => 'Egy rövid, őszinte Google-értékelésnek is nagyon örülnénk – ezzel másoknak is segít ránk találni.',
			'qr'       => 'Milyen volt a rendelése? Olvassa be a kódot, és értékeljen minket őszintén a Google-on.',
		),
	);

	/**
	 * The texts that differ in requests after appointments (Amelia, Bookly, LatePoint; see Featherstar_Booking_Requests).
	 * Heading, button and greeting are the same as above.
	 */
	const BOOKING_TEXTS = array(
		'en' => array(
			'subject' => 'How was your appointment with {shop_name}?',
			'body'    => "Thank you for choosing us. We'd love to hear what you think – a short, honest review on Google helps others decide:\n{review_link}\n\nThank you!\n{shop_name}",
			'footer'  => "You received this email because you booked an appointment with us. Don't want such emails? Unsubscribe: %s",
			'consent' => 'You may email me once to ask for a Google review of my appointment.',
		),
		'de' => array(
			'subject' => 'Wie war Ihr Termin bei {shop_name}?',
			'body'    => "vielen Dank, dass Sie sich für uns entschieden haben. Wir freuen uns über Ihre ehrliche Meinung – eine kurze Bewertung auf Google hilft anderen bei der Entscheidung:\n{review_link}\n\nVielen Dank!\n{shop_name}",
			'footer'  => 'Sie erhalten diese E-Mail, weil Sie bei uns einen Termin gebucht haben. Keine solchen E-Mails mehr? Abmelden: %s',
			'consent' => 'Sie dürfen mich einmalig per E-Mail um eine Google-Bewertung meines Termins bitten.',
		),
		'fr' => array(
			'subject' => 'Comment s’est passé votre rendez-vous chez {shop_name} ?',
			'body'    => "Merci de nous avoir choisis. Votre avis sincère nous ferait très plaisir – quelques mots sur Google aident d’autres clients à faire leur choix :\n{review_link}\n\nMerci beaucoup !\n{shop_name}",
			'footer'  => 'Vous recevez cet e-mail parce que vous avez pris rendez-vous chez nous. Vous ne souhaitez plus recevoir ce type d’e-mail ? Se désabonner : %s',
			'consent' => 'Vous pouvez m’envoyer un e-mail une seule fois pour me demander un avis Google sur mon rendez-vous.',
		),
		'es' => array(
			'subject' => '¿Qué tal su cita en {shop_name}?',
			'body'    => "Gracias por elegirnos. Nos encantaría conocer su opinión sincera – una breve reseña en Google ayuda a otras personas a decidirse:\n{review_link}\n\n¡Muchas gracias!\n{shop_name}",
			'footer'  => 'Recibe este correo porque reservó una cita con nosotros. ¿No quiere recibir más correos como este? Darse de baja: %s',
			'consent' => 'Pueden enviarme un correo una sola vez para pedirme una reseña en Google sobre mi cita.',
		),
		'it' => array(
			'subject' => 'Com’è andato il Suo appuntamento da {shop_name}?',
			'body'    => "grazie per averci scelto. Ci farebbe molto piacere conoscere la Sua opinione sincera – una breve recensione su Google aiuta altre persone a scegliere:\n{review_link}\n\nGrazie di cuore!\n{shop_name}",
			'footer'  => 'Riceve questa e-mail perché ha prenotato un appuntamento da noi. Non desidera più e-mail di questo tipo? Annulli l’iscrizione: %s',
			'consent' => 'Potete inviarmi una sola e-mail per chiedermi una recensione su Google del mio appuntamento.',
		),
		'pt' => array(
			'subject' => 'Como correu a sua marcação em {shop_name}?',
			'body'    => "Obrigado pela sua preferência. Gostávamos muito de saber a sua opinião sincera – uma breve avaliação no Google ajuda outras pessoas a decidir:\n{review_link}\n\nMuito obrigado!\n{shop_name}",
			'footer'  => 'Recebeu este e-mail porque fez uma marcação connosco. Não quer receber e-mails destes? Cancelar: %s',
			'consent' => 'Podem enviar-me um e-mail uma única vez a pedir uma avaliação no Google da minha marcação.',
		),
		'pl' => array(
			'subject' => 'Prosimy o opinię o wizycie – {shop_name}',
			'body'    => "dziękujemy za wizytę. Będzie nam bardzo miło, jeśli podzielą się Państwo szczerą opinią – krótka recenzja w Google pomaga innym w wyborze:\n{review_link}\n\nSerdecznie dziękujemy!\n{shop_name}",
			'footer'  => 'Otrzymują Państwo tę wiadomość, ponieważ umówili się Państwo u nas na wizytę. Nie chcą Państwo takich wiadomości? Wypisz się: %s',
			'consent' => 'Wyrażam zgodę na jednorazową prośbę e-mailową o opinię w Google o mojej wizycie.',
		),
		'nl' => array(
			'subject' => 'Hoe was uw afspraak bij {shop_name}?',
			'body'    => "Bedankt dat u voor ons hebt gekozen. We horen graag uw eerlijke mening – een korte review op Google helpt anderen bij hun keuze:\n{review_link}\n\nHartelijk dank!\n{shop_name}",
			'footer'  => 'U ontvangt deze e-mail omdat u een afspraak bij ons heeft gemaakt. Wilt u zulke e-mails niet meer ontvangen? Afmelden: %s',
			'consent' => 'U mag mij één keer per e-mail om een Google-review van mijn afspraak vragen.',
		),
		'hu' => array(
			'subject' => 'Milyen volt nálunk? – {shop_name}',
			'body'    => "Köszönjük, hogy minket választott. Szívesen olvasnánk az őszinte véleményét – egy rövid Google-értékelés sokat segít másoknak a döntésben:\n{review_link}\n\nKöszönjük!\n{shop_name}",
			'footer'  => 'Azért kapta ezt a levelet, mert időpontot foglalt nálunk. Nem szeretne ilyen leveleket kapni? Leiratkozás: %s',
			'consent' => 'Megkereshettek e-mailben, hogy értékeljem a szolgáltatást a Google-on.',
		),
	);

	/** 'de_DE' → 'de'; languages without built-in texts fall back to English. */
	public static function lang( $locale ) {
		$code = strtolower( substr( (string) $locale, 0, 2 ) );
		return isset( self::TEXTS[ $code ] ) ? $code : 'en';
	}

	/**
	 * Text colour for a background: $dark on light colours, $light on dark ones. The same rule as WooCommerce's
	 * wc_light_or_dark(), which requests after appointments cannot count on.
	 *
	 * @param string $hex   Background, #rrggbb.
	 * @param string $dark  Colour for light backgrounds.
	 * @param string $light Colour for dark backgrounds.
	 */
	public static function on_colour( $hex, $dark, $light ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			return $light;
		}
		$brightness = ( hexdec( substr( $hex, 0, 2 ) ) * 299 + hexdec( substr( $hex, 2, 2 ) ) * 587 + hexdec( substr( $hex, 4, 2 ) ) * 114 ) / 1000;
		return $brightness > 155 ? $dark : $light;
	}

	/**
	 * The built-in texts in a language: after an order, or with $booking after an appointment.
	 *
	 * @param string $lang    A language code of TEXTS.
	 * @param bool   $booking Texts for requests after appointments.
	 */
	public static function texts( $lang, $booking = false ) {
		$lang = self::lang( $lang );
		return $booking ? array_merge( self::TEXTS[ $lang ], self::BOOKING_TEXTS[ $lang ] ) : self::TEXTS[ $lang ];
	}

	/** The order's language: WPML or Polylang if present, else the site language. */
	public static function order_lang( $order ) {
		$l = $order ? (string) $order->get_meta( 'wpml_language' ) : '';
		if ( '' === $l && $order && function_exists( 'pll_get_post_language' ) ) {
			$l = (string) pll_get_post_language( $order->get_id() );
		}
		return self::lang( '' !== $l ? $l : get_locale() );
	}

	/** @var bool Whether the shared parts are hooked in (init_shared). */
	private static $shared = false;

	/** WooCommerce orders. Requests after appointments are in Featherstar_Booking_Requests. */
	public static function init() {
		self::init_shared();
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register_email' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'schedule' ) );
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'checkout_checkbox' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_consent' ), 10, 2 );
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatibility' ) );
		add_action( 'woocommerce_init', array( __CLASS__, 'register_block_field' ) );
		add_action( 'woocommerce_set_additional_field_value', array( __CLASS__, 'save_block_consent' ), 10, 4 );
		// WooCommerce's own review request (10.8+): the Google part rides along, and unsubscribes apply to it too.
		add_action( 'woocommerce_email_footer', array( __CLASS__, 'wc_email_footer' ), 5 );
		add_action( 'woocommerce_before_template_part', array( __CLASS__, 'wc_plain_start' ), 10, 4 );
		add_action( 'woocommerce_after_template_part', array( __CLASS__, 'wc_plain_end' ) );
		add_filter( 'woocommerce_email_footer_text', array( __CLASS__, 'wc_plain_footer_text' ), 5 );
		add_action( 'woocommerce_email_sent', array( __CLASS__, 'wc_email_sent' ), 10, 3 );
		add_filter( 'woocommerce_should_send_review_request', array( __CLASS__, 'wc_should_send' ), 10, 2 );
		add_filter( 'woocommerce_email_recipient_' . self::WC_EMAIL_ID, array( __CLASS__, 'wc_recipient' ), 10, 2 );
		// The page with the test email and the QR code is Featherstar → Review requests (Featherstar_Admin::requests_page()).
		if ( is_admin() ) {
			add_action( 'admin_post_featherstar_review_request_test', array( __CLASS__, 'send_test' ) );
			add_action( 'admin_post_featherstar_review_request_save', array( __CLASS__, 'save_settings' ) );
			add_action( 'wp_ajax_featherstar_email_preview', array( __CLASS__, 'ajax_preview' ) );
		}
	}

	/**
	 * What requests after orders and after appointments share, hooked in once: the unsubscribe link, personal data
	 * export and erasure, and the suggested privacy policy text. The request log and the unsubscribe list are shared
	 * too, so one address gets at most one request a year, whether it ordered, booked or both.
	 */
	public static function init_shared() {
		if ( self::$shared ) {
			return;
		}
		self::$shared = true;
		add_action( 'init', array( __CLASS__, 'maybe_unsubscribe' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
		}
	}

	/** WooCommerce email instance, registered in WooCommerce → Settings → Emails. */
	public static function register_email( $emails ) {
		require_once FEATHERSTAR_DIR . 'includes/class-featherstar-wc-email-review-request.php';
		$emails['Featherstar_WC_Email_Review_Request'] = new Featherstar_WC_Email_Review_Request();
		return $emails;
	}

	/** The registered email object, or null without WooCommerce's mailer. */
	public static function email() {
		if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			return null;
		}
		$emails = WC()->mailer()->get_emails();
		return $emails['Featherstar_WC_Email_Review_Request'] ?? null;
	}

	/** Settings from the email's page in WooCommerce. Off until the shop turns it on. */
	public static function settings() {
		$s = get_option( 'woocommerce_' . self::EMAIL_ID . '_settings', array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'enabled' => 'yes' === ( $s['enabled'] ?? 'no' ),
			'delay'   => max( 1, min( 30, (int) ( $s['delay'] ?? 7 ) ) ),
			// Who gets it: every customer by default ('existing_customer'; every email has an unsubscribe link), or only
			// customers who tick the consent box the plugin then adds to the checkout ('checkbox', an option since 0.5.1).
			'consent' => ( isset( $s['consent'] ) && 'checkbox' === $s['consent'] ) ? 'checkbox' : 'existing_customer',
			// With WooCommerce's own review request on: 'combine' adds the Google part to it, 'both' sends two emails.
			'with_wc' => ( isset( $s['with_woocommerce'] ) && 'both' === $s['with_woocommerce'] ) ? 'both' : 'combine',
		);
	}

	/** WooCommerce's own review request email, registered only while its "Customer review request" feature is on. */
	private static function woocommerce_request_email() {
		if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			return null;
		}
		$emails = WC()->mailer()->get_emails();
		return $emails['WC_Email_Customer_Review_Request'] ?? null;
	}

	/**
	 * WooCommerce's own review request: 'off'; 'on'; or 'block' when it is on but WooCommerce builds its emails with
	 * the block email editor, where Featherstar cannot add its button yet.
	 */
	public static function woocommerce_request_state() {
		$email = self::woocommerce_request_email();
		if ( ! $email || ! $email->is_enabled() ) {
			return 'off';
		}
		return empty( $email->block_email_editor_enabled ) ? 'on' : 'block';
	}

	/** Whether Google requests ride along in WooCommerce's own review request instead of going out separately. */
	public static function combined() {
		$s = self::settings();
		return 'combine' === $s['with_wc'] && 'on' === self::woocommerce_request_state();
	}

	/** Link to the email's settings in WooCommerce. */
	public static function settings_url() {
		return admin_url( 'admin.php?page=wc-settings&tab=email&section=featherstar_wc_email_review_request' );
	}

	/** HPOS compatibility. The block checkout gets its own consent field (register_block_field). */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FEATHERSTAR_FILE, true );
		}
	}

	/** The Google review link of the widget chosen on the Featherstar settings page. */
	public static function review_url() {
		$id   = Featherstar_Plugin::default_widget_id();
		$snap = '' !== $id ? Featherstar_Snapshot::get( $id ) : null;
		$url  = is_array( $snap ) ? (string) ( $snap['source']['review_url'] ?? '' ) : '';
		/**
		 * Filters the Google review link used in review requests, for example to point to another location.
		 *
		 * @param string $url       The review link of the chosen widget, or ''.
		 * @param string $widget_id The widget chosen on the Featherstar settings page.
		 */
		$url = (string) apply_filters( 'featherstar_review_request_link', $url, $id );
		return 0 === strpos( $url, 'https://' ) ? $url : '';
	}

	private static function hash( $email ) {
		return hash( 'sha256', strtolower( trim( (string) $email ) ) );
	}

	/** Order completed: schedule one request after the configured delay. */
	public static function schedule( $order_id ) {
		$s = self::settings();
		if ( empty( $s['enabled'] ) ) {
			return;
		}
		$when = time() + DAY_IN_SECONDS * max( 1, min( 30, (int) $s['delay'] ) );
		$args = array( (int) $order_id );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( ! as_has_scheduled_action( self::HOOK, $args, 'featherstar' ) ) {
				as_schedule_single_action( $when, self::HOOK, $args, 'featherstar' );
			}
		} elseif ( ! wp_next_scheduled( self::HOOK, $args ) ) {
			wp_schedule_single_event( $when, self::HOOK, $args );
		}
	}

	/** Whether this order may get a request now, and to which address. Returns the email or ''. */
	public static function eligible( $order ) {
		if ( ! $order || ! is_a( $order, 'WC_Order' ) || 'completed' !== $order->get_status() || self::ticket_or_booking( $order ) ) {
			return '';
		}
		$email = (string) $order->get_billing_email();
		if ( ! is_email( $email ) ) {
			return '';
		}
		$s = self::settings();
		$consent = 'yes' === $order->get_meta( self::CONSENT_KEY ) || wc_string_to_bool( (string) $order->get_meta( '_wc_other/' . self::BLOCK_FIELD ) );
		if ( 'checkbox' === $s['consent'] && ! $consent ) {
			return '';
		}
		return '' === self::blocked( $email ) ? $email : '';
	}

	/**
	 * Why an address may not get a request now: 'unsubscribed', 'recent' (it got one in the last 12 months, after an
	 * order or an appointment), or '' when it may.
	 */
	public static function blocked( $email ) {
		if ( self::unsubscribed( $email ) ) {
			return 'unsubscribed';
		}
		$h   = self::hash( $email );
		$log = (array) get_option( self::LOG_OPTION, array() );
		return isset( $log[ $h ] ) && time() - (int) $log[ $h ] < self::YEAR ? 'recent' : '';
	}

	/**
	 * Orders with event tickets or bookings get no request: 1 to 30 days after the purchase, the event or the stay may
	 * still be ahead. Recognises Eventin orders, Event Tickets Plus, FooEvents and Tickera ticket products, and the
	 * product types in BOOKING_TYPES. Shops can leave out other orders with the featherstar_review_request_skip_order
	 * filter (or let these through).
	 */
	public static function ticket_or_booking( $order ) {
		$skip = '' !== (string) $order->get_meta( 'eventin_order_id' );
		foreach ( $skip ? array() : $order->get_items() as $item ) {
			$product = is_a( $item, 'WC_Order_Item_Product' ) ? wc_get_product( $item->get_product_id() ) : null;
			if ( $product && (
				in_array( $product->get_type(), self::BOOKING_TYPES, true )
				|| '' !== (string) $product->get_meta( '_tribe_wooticket_for_event' )
				|| 'Event' === $product->get_meta( 'WooCommerceEventsEvent' )
				|| 'yes' === $product->get_meta( '_tc_is_ticket' )
			) ) {
				$skip = true;
				break;
			}
		}
		/**
		 * Filters whether an order gets no Google review request.
		 *
		 * @param bool     $skip  True for orders with event tickets or bookings.
		 * @param WC_Order $order The completed order.
		 */
		return (bool) apply_filters( 'featherstar_review_request_skip_order', $skip, $order );
	}

	/** Whether this address used the unsubscribe link of a review request. */
	private static function unsubscribed( $email ) {
		if ( '' === trim( (string) $email ) ) {
			return false;
		}
		$unsub = (array) get_option( self::UNSUB, array() );
		return isset( $unsub[ self::hash( $email ) ] );
	}

	/** Scheduled action: check again, then send through the shop's own mail. */
	public static function send( $order_id ) {
		$s = self::settings();
		if ( empty( $s['enabled'] ) || ! function_exists( 'wc_get_order' ) || self::wait_for_woocommerce( (int) $order_id ) ) {
			return;
		}
		$order  = wc_get_order( $order_id );
		$email  = self::eligible( $order );
		$link   = self::review_url();
		$mailer = self::email();
		if ( '' === $email || '' === $link || ! $mailer ) {
			return;
		}
		$sent = $mailer->send_request( $email, (string) $order->get_billing_first_name(), (string) $order->get_order_number(), $link, self::order_lang( $order ), $order );
		if ( $sent ) {
			self::record( $order, $email, __( 'Featherstar: Google review request sent.', 'featherstar-widget-for-google-reviews' ) );
		}
	}

	/**
	 * Combined with WooCommerce's own review request: while WooCommerce's email for this order is still queued, the
	 * separate request waits until an hour after it. By then WooCommerce's email has asked for the Google review too
	 * (the request log then stops a second ask), or it went out without it or was dropped (no reviewable products),
	 * and the separate request goes out as usual. Returns true when it was put off.
	 */
	private static function wait_for_woocommerce( $order_id ) {
		if ( ! function_exists( 'as_next_scheduled_action' ) || ! self::combined() ) {
			return false;
		}
		$next = as_next_scheduled_action( self::WC_HOOK, array( $order_id ) );
		if ( false === $next ) {
			return false;
		}
		$next = is_int( $next ) ? $next : time(); // true: running right now.
		if ( $next < time() - DAY_IN_SECONDS ) {
			return false; // WooCommerce's queue looks stuck: don't wait for it forever.
		}
		as_schedule_single_action( max( time(), $next ) + HOUR_IN_SECONDS, self::HOOK, array( $order_id ), 'featherstar' );
		return true;
	}

	/** A request went out: log the address for the once-a-year rule, count it, and note it on the order. */
	private static function record( $order, $email, $note ) {
		self::log_request( $email );
		$order->add_order_note( $note );
	}

	/**
	 * A request went out, after an order or an appointment: log the address for the once-a-year rule and count it.
	 * The count of all requests is 'sent'; 'bookings' counts those after appointments.
	 *
	 * @param string $email   Recipient.
	 * @param bool   $booking After an appointment (Featherstar_Booking_Requests).
	 */
	public static function log_request( $email, $booking = false ) {
		$log                         = (array) get_option( self::LOG_OPTION, array() );
		$log[ self::hash( $email ) ] = time();
		// Keep the log small: entries older than a year no longer block anything.
		$log = array_filter(
			$log,
			static function ( $t ) {
				return time() - (int) $t < self::YEAR;
			}
		);
		update_option( self::LOG_OPTION, $log, false );
		$stats = self::stats();
		update_option(
			self::STATS,
			array(
				'sent'     => $stats['sent'] + 1,
				'last'     => time(),
				'bookings' => $stats['bookings'] + ( $booking ? 1 : 0 ),
			),
			false
		);
	}

	/** Requests sent so far: 'sent' (all), 'bookings' (after appointments), 'orders' (after orders), 'last' (Unix time). */
	public static function stats() {
		$s = wp_parse_args( (array) get_option( self::STATS, array() ), array( 'sent' => 0, 'last' => 0, 'bookings' => 0 ) );
		$s = array_map( 'intval', $s );
		return array(
			'sent'     => $s['sent'],
			'last'     => $s['last'],
			'bookings' => $s['bookings'],
			'orders'   => max( 0, $s['sent'] - $s['bookings'] ),
		);
	}

	/**
	 * The Google part for WooCommerce's own review request, or null. Only in "add to WooCommerce's email" mode, and
	 * only for customers the separate request would have gone to (permission, unsubscribes, once a year). In
	 * WooCommerce's email preview it always shows, so the shop sees what customers get.
	 */
	private static function wc_part( $email ) {
		if ( ! is_a( $email, 'WC_Email' ) || self::WC_EMAIL_ID !== $email->id || ! empty( $email->block_email_editor_enabled ) ) {
			return null;
		}
		$s = self::settings();
		if ( empty( $s['enabled'] ) || 'combine' !== $s['with_wc'] ) {
			return null;
		}
		$order   = is_a( $email->object, 'WC_Order' ) ? $email->object : null;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter: is this an email preview?
		$preview = (bool) apply_filters( 'woocommerce_is_email_preview', false );
		$key     = $preview ? 'preview' : ( $order ? $order->get_id() : 0 );
		if ( ! array_key_exists( $key, self::$wc_parts ) ) {
			$link = self::review_url();
			$to   = $preview ? 'preview@example.com' : self::eligible( $order );
			if ( $preview && '' === $link ) {
				$link = 'https://search.google.com/local/writereview?placeid=EXAMPLE';
			}
			$lang = $order ? self::order_lang( $order ) : self::lang( get_locale() );

			self::$wc_parts[ $key ] = ( '' === $to || '' === $link ) ? null : array(
				'to'          => $to,
				'link'        => $link,
				'lang'        => $lang,
				'button'      => self::button_text( $lang, $order ),
				'unsubscribe' => self::unsubscribe_url( $to ),
				'preview'     => $preview,
			);
		}
		return self::$wc_parts[ $key ];
	}

	/** The button text: the shop's own from the Google review request settings, or the built-in one. */
	private static function button_text( $lang, $order ) {
		$saved  = get_option( 'woocommerce_' . self::EMAIL_ID . '_settings', array() );
		$custom = is_array( $saved ) ? trim( (string) ( $saved['button_text'] ?? '' ) ) : '';
		if ( '' === $custom ) {
			return self::TEXTS[ $lang ]['button'];
		}
		return strtr(
			$custom,
			array(
				'{shop_name}'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'{first_name}'   => $order ? (string) $order->get_billing_first_name() : '',
				'{order_number}' => $order ? (string) $order->get_order_number() : '',
			)
		);
	}

	/** WooCommerce's review request, HTML: the Google part, just above the shop's email footer. */
	public static function wc_email_footer( $email = null ) {
		$p = self::wc_part( $email );
		if ( ! $p ) {
			return;
		}
		$t    = self::TEXTS[ $p['lang'] ];
		$base = (string) get_option( 'woocommerce_email_base_color', '#7f54b3' );
		$on   = function_exists( 'wc_light_or_dark' ) ? wc_light_or_dark( $base, '#202020', '#ffffff' ) : '#ffffff';
		echo '<p>' . esc_html( $t['also'] ) . '</p>';
		echo '<p><a href="' . esc_url( $p['link'] ) . '" style="display:inline-block;margin:4px 0 8px;padding:12px 22px;border-radius:6px;background:' . esc_attr( $base ) . ';color:' . esc_attr( $on ) . ';font-weight:bold;text-decoration:none;">' . esc_html( $p['button'] ) . '</a></p>';
		// "You received this email because ... Unsubscribe: %s" → the sentence, then the last words as the link.
		if ( preg_match( '/^(.*[?.!])\s*(.+?)\s*:\s*%s$/u', $t['footer'], $m ) ) {
			echo '<p style="font-size:12px;color:#888;">' . esc_html( $m[1] ) . ' <a href="' . esc_url( $p['unsubscribe'] ) . '" style="color:#888;">' . esc_html( $m[2] ) . '</a></p>';
		} else {
			echo '<p style="font-size:12px;color:#888;">' . esc_html( sprintf( $t['footer'], $p['unsubscribe'] ) ) . '</p>';
		}
	}

	/** WooCommerce's review request, plain text: remember the email while its template renders. */
	public static function wc_plain_start( $template_name, $template_path = '', $located = '', $args = array() ) {
		if ( self::WC_PLAIN === $template_name ) {
			self::$wc_plain = is_array( $args ) && isset( $args['email'] ) ? $args['email'] : null;
		}
	}

	public static function wc_plain_end( $template_name ) {
		if ( self::WC_PLAIN === $template_name ) {
			self::$wc_plain = null;
		}
	}

	/** Plain text: the Google part goes before the shop's footer text, the only hook that template has. */
	public static function wc_plain_footer_text( $text ) {
		$p              = self::$wc_plain ? self::wc_part( self::$wc_plain ) : null;
		self::$wc_plain = null;
		if ( ! $p ) {
			return $text;
		}
		$t = self::TEXTS[ $p['lang'] ];
		return $t['also'] . "\n" . $p['button'] . ': ' . $p['link'] . "\n\n" . sprintf( $t['footer'], $p['unsubscribe'] ) . "\n\n----------------------------------------\n\n" . $text;
	}

	/** WooCommerce's review request went out: if it carried the Google part, log it like a separate request. */
	public static function wc_email_sent( $sent, $id = '', $email = null ) {
		if ( self::WC_EMAIL_ID !== $id || ! is_a( $email, 'WC_Email' ) || ! is_a( $email->object, 'WC_Order' ) ) {
			return;
		}
		$key = $email->object->get_id();
		$p   = self::$wc_parts[ $key ] ?? null;
		unset( self::$wc_parts[ $key ] );
		if ( $sent && $p && empty( $p['preview'] ) ) {
			self::record( $email->object, $p['to'], __( 'Featherstar: Google review button added to WooCommerce\'s review request email.', 'featherstar-widget-for-google-reviews' ) );
		}
	}

	/** Addresses that unsubscribed from review requests get none from WooCommerce's own review email either. */
	public static function wc_should_send( $should, $order = null ) {
		return $should && ! ( is_a( $order, 'WC_Order' ) && self::unsubscribed( $order->get_billing_email() ) );
	}

	/** The same at send time, when the order may have unsubscribed during the delay. */
	public static function wc_recipient( $recipient, $order = null ) {
		return is_a( $order, 'WC_Order' ) && self::unsubscribed( $order->get_billing_email() ) ? '' : $recipient;
	}

	private static function token( $email ) {
		return hash_hmac( 'sha256', self::hash( $email ), wp_salt( 'auth' ) );
	}

	public static function unsubscribe_url( $email ) {
		return add_query_arg(
			array(
				'featherstar_unsub' => self::hash( $email ),
				'token'             => self::token( $email ),
			),
			home_url( '/' )
		);
	}

	/** Unsubscribe link: a signed hash of the address, so the address never appears in the URL. */
	public static function maybe_unsubscribe() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- signed link from an email, not a form.
		if ( empty( $_GET['featherstar_unsub'] ) || empty( $_GET['token'] ) ) {
			return;
		}
		$h     = sanitize_text_field( wp_unslash( $_GET['featherstar_unsub'] ) );
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		// phpcs:enable
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $h ) || ! hash_equals( hash_hmac( 'sha256', $h, wp_salt( 'auth' ) ), $token ) ) {
			return;
		}
		$unsub       = (array) get_option( self::UNSUB, array() );
		$unsub[ $h ] = time();
		update_option( self::UNSUB, $unsub, false );
		wp_die(
			esc_html__( "You're unsubscribed. You won't get review requests from us again.", 'featherstar-widget-for-google-reviews' ),
			esc_html( get_bloginfo( 'name' ) ),
			array( 'response' => 200 )
		);
	}

	/** Classic checkout: an optional, unticked consent box (shown only in checkbox mode). */
	public static function checkout_checkbox() {
		$s = self::settings();
		if ( empty( $s['enabled'] ) || 'checkbox' !== $s['consent'] ) {
			return;
		}
		echo '<p class="form-row featherstar-review-consent"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">'
			. '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="featherstar_review_consent" value="yes"> '
			. '<span>' . esc_html( self::TEXTS[ self::lang( determine_locale() ) ]['consent'] ) . '</span>'
			. '</label></p>';
	}

	public static function save_consent( $order, $data ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce.
		$yes = isset( $_POST['featherstar_review_consent'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['featherstar_review_consent'] ) );
		$order->update_meta_data( self::CONSENT_KEY, $yes ? 'yes' : 'no' );
	}

	/**
	 * Keeps why a test email failed, for the notice on the page the admin is sent back to.
	 *
	 * @param string $why  'link', 'mailer', 'mail' or ''.
	 * @param string $said What the site's mail setup said, if anything.
	 */
	public static function keep_test_failure( $why, $said = '' ) {
		set_transient( 'featherstar_test_failed_' . get_current_user_id(), array( 'why' => $why, 'said' => sanitize_text_field( $said ) ), 5 * MINUTE_IN_SECONDS );
	}

	/** Why the last test email of this user failed, as keep_test_failure() kept it for five minutes. */
	public static function test_failure() {
		$key  = 'featherstar_test_failed_' . get_current_user_id();
		$kept = get_transient( $key );
		delete_transient( $key );
		$why  = is_array( $kept ) && isset( $kept['why'] ) ? $kept['why'] : '';
		$said = is_array( $kept ) && isset( $kept['said'] ) ? trim( (string) $kept['said'] ) : '';
		if ( 'link' === $why ) {
			return __( 'The test email was not sent: there is no Google review link yet. Choose a widget with reviews from Google under Featherstar → Reviews widget first.', 'featherstar-widget-for-google-reviews' );
		}
		if ( 'mailer' === $why ) {
			return __( 'The test email was not sent: WooCommerce\'s emails could not be loaded. Check that WooCommerce is active and up to date.', 'featherstar-widget-for-google-reviews' );
		}
		if ( 'mail' === $why && '' !== $said ) {
			/* translators: %s: the error message of the site's mail setup */
			return sprintf( __( 'Your site could not send the test email. Its mail setup said: “%s”. This is your site\'s email setup, not Featherstar: other emails of your shop fail the same way until it is fixed.', 'featherstar-widget-for-google-reviews' ), $said );
		}
		if ( 'mail' === $why ) {
			return __( 'Your site could not send the test email, and its mail setup did not say why. Check your site\'s email setup (for example the settings and the log of your SMTP plugin): other emails of your shop may fail the same way.', 'featherstar-widget-for-google-reviews' );
		}
		return __( 'The test email could not be sent. Check the review link below and your site\'s email setup.', 'featherstar-widget-for-google-reviews' );
	}

	/** "Send a test to myself": the admin's own address, never a customer. */
	public static function send_test() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( 'featherstar_review_request_test' );
		$user = wp_get_current_user();
		$link = self::review_url();
		$mailer = self::email();
		// Why WordPress could not send it, as the site's mail setup says it (wp_mail_failed), for the notice.
		$said  = '';
		$catch = static function ( $error ) use ( &$said ) {
			if ( is_wp_error( $error ) ) {
				$said = $error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $catch );
		$ok = '' !== $link && $mailer && $mailer->send_request( $user->user_email, (string) $user->first_name, '1234', $link, get_user_locale() );
		remove_action( 'wp_mail_failed', $catch );
		if ( ! $ok ) {
			self::keep_test_failure( '' === $link ? 'link' : ( $mailer ? 'mail' : 'mailer' ), $said );
		}
		wp_safe_redirect( add_query_arg( 'featherstar_test', $ok ? 'sent' : 'failed', Featherstar_Admin::url( Featherstar_Admin::REQUESTS ) ) );
		exit;
	}

	/**
	 * Saves the email's settings from Featherstar → Review requests: the same fields, checks and option as
	 * WooCommerce → Settings → Emails → Google review request (WC_Email::process_admin_options()).
	 */
	public static function save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'featherstar-widget-for-google-reviews' ) );
		}
		check_admin_referer( 'featherstar_review_request_save' );
		$mailer = self::email();
		$ok     = false;
		if ( $mailer ) {
			$mailer->process_admin_options();
			$ok = ! $mailer->get_errors();
		}
		wp_safe_redirect( add_query_arg( 'featherstar_saved', $ok ? 'yes' : 'failed', Featherstar_Admin::url( Featherstar_Admin::REQUESTS ) ) );
		exit;
	}

	/** Block checkout: the same optional, unticked box through the Additional Checkout Fields API (WooCommerce 8.9+). */
	public static function register_block_field() {
		$s = self::settings();
		if ( empty( $s['enabled'] ) || 'checkbox' !== $s['consent'] || ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::BLOCK_FIELD,
				'label'    => self::TEXTS[ self::lang( determine_locale() ) ]['consent'],
				'location' => 'order',
				'type'     => 'checkbox',
				'required' => false,
			)
		);
	}

	/** Mirrors the block checkout answer into the same order meta the classic checkout writes. */
	public static function save_block_consent( $key, $value, $group, $wc_object ) {
		if ( self::BLOCK_FIELD === $key && is_a( $wc_object, 'WC_Order' ) ) {
			$wc_object->update_meta_data( self::CONSENT_KEY, $value ? 'yes' : 'no' );
		}
	}

	/**
	 * Suggested text for the site's privacy policy (Settings → Privacy), matching the "Who gets it" settings: a sentence
	 * for orders with WooCommerce, one for appointments with a booking plugin, then what both share.
	 */
	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$first = array();
		if ( class_exists( 'WooCommerce' ) ) {
			$s       = self::settings();
			$first[] = 'checkbox' === $s['consent']
				? __( 'If you agreed at checkout, we send you one email some days after your order is completed, asking for a review on Google.', 'featherstar-widget-for-google-reviews' )
				: __( 'Some days after your order is completed, we send you one email asking for a review on Google.', 'featherstar-widget-for-google-reviews' );
		}
		if ( Featherstar_Booking_Requests::sources() ) {
			$b       = Featherstar_Booking_Requests::settings();
			$first[] = 'checkbox' === $b['consent']
				? __( 'If you agreed when booking, we send you one email some days after your appointment, asking for a review on Google.', 'featherstar-widget-for-google-reviews' )
				: __( 'Some days after your appointment, we send you one email asking for a review on Google.', 'featherstar-widget-for-google-reviews' );
		}
		wp_add_privacy_policy_content(
			__( 'Featherstar review requests', 'featherstar-widget-for-google-reviews' ),
			'<p>' . esc_html( implode( ' ', $first ) ) . ' ' . esc_html__( 'We send it ourselves; no third party receives your address. To send no more than one request a year and to respect unsubscribes, we keep a one-way hash of your email address with the date of the last request for up to 12 months, and the hash of addresses that unsubscribed for as long as we send such emails. Every email has an unsubscribe link.', 'featherstar-widget-for-google-reviews' ) . '</p>'
		);
	}

	public static function register_exporter( $exporters ) {
		$exporters['featherstar-review-requests'] = array(
			'exporter_friendly_name' => __( 'Featherstar review requests', 'featherstar-widget-for-google-reviews' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['featherstar-review-requests'] = array(
			'eraser_friendly_name' => __( 'Featherstar review requests', 'featherstar-widget-for-google-reviews' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/** Personal data export: when the last request went out and whether the address unsubscribed. */
	public static function export( $email, $page = 1 ) {
		$h     = self::hash( $email );
		$log   = (array) get_option( self::LOG_OPTION, array() );
		$unsub = (array) get_option( self::UNSUB, array() );
		$fmt   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$data  = array();
		if ( isset( $log[ $h ] ) ) {
			$data[] = array( 'name' => __( 'Last Google review request', 'featherstar-widget-for-google-reviews' ), 'value' => wp_date( $fmt, (int) $log[ $h ] ) );
		}
		if ( isset( $unsub[ $h ] ) ) {
			$data[] = array( 'name' => __( 'Unsubscribed from review requests', 'featherstar-widget-for-google-reviews' ), 'value' => wp_date( $fmt, (int) $unsub[ $h ] ) );
		}
		$items = array();
		if ( $data ) {
			$items[] = array(
				'group_id'    => 'featherstar-review-requests',
				'group_label' => __( 'Review requests', 'featherstar-widget-for-google-reviews' ),
				'item_id'     => 'featherstar-review-request-' . substr( $h, 0, 12 ),
				'data'        => $data,
			);
		}
		return array( 'data' => $items, 'done' => true );
	}

	/** Personal data erasure: removes the request log entry; keeps the unsubscribe record so no request is sent again. */
	public static function erase( $email, $page = 1 ) {
		$h       = self::hash( $email );
		$log     = (array) get_option( self::LOG_OPTION, array() );
		$unsub   = (array) get_option( self::UNSUB, array() );
		$removed = isset( $log[ $h ] );
		if ( $removed ) {
			unset( $log[ $h ] );
			update_option( self::LOG_OPTION, $log, false );
		}
		$retained = isset( $unsub[ $h ] );
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $retained ? array( __( 'The unsubscribe record (a hash of the address) is kept, so that no more review requests are sent to it.', 'featherstar-widget-for-google-reviews' ) ) : array(),
			'done'           => true,
		);
	}

	/** On the status page: how the Google request and WooCommerce's own review request (10.8+) go together. */
	private static function woocommerce_request_notice( $s ) {
		$state = self::woocommerce_request_state();
		if ( 'off' === $state || empty( $s['enabled'] ) ) {
			return;
		}
		$wc_url  = admin_url( 'admin.php?page=wc-settings&tab=email&section=wc_email_customer_review_request' );
		$wc_link = __( 'WooCommerce\'s review request settings', 'featherstar-widget-for-google-reviews' );
		if ( 'block' === $state ) {
			$class = 'notice-warning';
			$text  = __( 'WooCommerce\'s own review request email is on too, and your shop builds its emails with the block email editor, where Featherstar cannot add its Google button yet. Customers who get both will receive two review emails. To avoid that, turn one of them off.', 'featherstar-widget-for-google-reviews' );
		} elseif ( 'combine' === $s['with_wc'] ) {
			$class   = 'notice-info';
			$text    = __( 'WooCommerce\'s own review request email is on. Your Google review button and an unsubscribe link are added to it, so customers get one review email, not two, on WooCommerce\'s timing. Orders WooCommerce sends no review email for still get the separate Google request: that is the email the test button below sends.', 'featherstar-widget-for-google-reviews' );
			$wc_link = __( 'Preview the combined email, or send it to yourself, in WooCommerce', 'featherstar-widget-for-google-reviews' );
		} else {
			$class = 'notice-warning';
			$text  = __( 'WooCommerce\'s own review request email is on too, and you chose to send both: customers will receive two review emails. To send one, choose "add the Google button to it" in the settings.', 'featherstar-widget-for-google-reviews' );
		}
		echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . esc_html( $text ) . ' <a href="' . esc_url( $wc_url ) . '">' . esc_html( $wc_link ) . '</a></p></div>';
	}

	/**
	 * Featherstar → Review requests, after orders, as a small builder: the switch, when it goes out, the design and
	 * the texts on the left, the email itself on the right (assets/requests.js draws it again from the form on every
	 * change, through ajax_preview()), the rarely changed options folded away, and the packing slip QR code below.
	 * The fields are the email's own WooCommerce settings under their own names, saved by save_settings() into the
	 * same option as WooCommerce → Settings → Emails. Featherstar_Admin::requests_page() prints the heading.
	 */
	public static function page() {
		$s      = self::settings();
		$link   = self::review_url();
		$stats  = self::stats();
		$mailer = self::email();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$test = isset( $_GET['featherstar_test'] ) ? sanitize_key( wp_unslash( $_GET['featherstar_test'] ) ) : '';
		if ( 'sent' === $test ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Test email sent to your own address.', 'featherstar-widget-for-google-reviews' ) . '</p></div>';
		} elseif ( 'failed' === $test ) {
			echo '<div class="notice notice-error"><p>' . esc_html( self::test_failure() ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$saved = isset( $_GET['featherstar_saved'] ) ? sanitize_key( wp_unslash( $_GET['featherstar_saved'] ) ) : '';
		if ( 'yes' === $saved ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'featherstar-widget-for-google-reviews' ) . '</p></div>';
		} elseif ( 'failed' === $saved ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Some settings could not be saved. Check the fields below and save again.', 'featherstar-widget-for-google-reviews' ) . '</p></div>';
		}
		self::link_notice( $link );
		self::woocommerce_request_notice( $s );
		if ( ! $mailer ) {
			echo '<div class="fs-card"><p>' . esc_html__( 'WooCommerce\'s emails could not be loaded, so the settings cannot be shown here.', 'featherstar-widget-for-google-reviews' ) . ' <a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Open them in WooCommerce', 'featherstar-widget-for-google-reviews' ) . '</a></p></div>';
			return;
		}
		$fields = $mailer->get_form_fields();
		$stored = get_option( $mailer->get_option_key(), array() );
		$stored = is_array( $stored ) ? $stored : array();
		$done   = array();
		$name   = static function ( $key ) use ( $mailer, &$done ) {
			$done[ $key ] = true;
			return $mailer->get_field_key( $key );
		};
		$val    = static function ( $key ) use ( $stored, $fields ) {
			return (string) ( $stored[ $key ] ?? ( $fields[ $key ]['default'] ?? '' ) );
		};
		$text   = static function ( $key, $label, $placeholder = '', $wide = false ) use ( $name, $val ) {
			$n = $name( $key );
			echo '<p class="fs-f' . ( $wide ? ' fs-f-wide' : '' ) . '"><label for="' . esc_attr( $n ) . '">' . esc_html( $label ) . '</label><input type="text" id="' . esc_attr( $n ) . '" name="' . esc_attr( $n ) . '" value="' . esc_attr( $val( $key ) ) . '" placeholder="' . esc_attr( $placeholder ) . '"></p>';
		};
		$select = static function ( $key, $label, $hint = '' ) use ( $name, $val, $fields ) {
			$n = $name( $key );
			echo '<p class="fs-f fs-f-wide"><label for="' . esc_attr( $n ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $n ) . '" name="' . esc_attr( $n ) . '">';
			foreach ( (array) ( $fields[ $key ]['options'] ?? array() ) as $option => $option_label ) {
				echo '<option value="' . esc_attr( $option ) . '"' . selected( (string) $option, $val( $key ), false ) . '>' . esc_html( $option_label ) . '</option>';
			}
			echo '</select>' . ( '' !== $hint ? '<span class="fs-hint">' . esc_html( $hint ) . '</span>' : '' ) . '</p>';
		};
		$tick   = static function ( $key, $label ) use ( $name, $val ) {
			$n = $name( $key );
			echo '<label class="fs-tick"><input type="checkbox" name="' . esc_attr( $n ) . '" value="1"' . checked( 'yes', $val( $key ), false ) . '> ' . esc_html( $label ) . '</label>';
		};
		$colour = static function ( $key, $label, $fallback ) use ( $name, $val ) {
			$n = $name( $key );
			$c = preg_match( '/^#[0-9a-f]{6}$/i', $val( $key ) ) ? $val( $key ) : $fallback;
			echo '<p class="fs-f"><label for="' . esc_attr( $n ) . '">' . esc_html( $label ) . '</label><input type="color" id="' . esc_attr( $n ) . '" name="' . esc_attr( $n ) . '" value="' . esc_attr( $c ) . '"></p>';
		};
		$t      = self::TEXTS[ self::lang( get_user_locale() ) ];

		echo '<div class="fs-grid fs-has-side fs-even fs-builder"><div class="fs-main"><div class="fs-card">';
		echo '<form method="post" id="featherstar-email-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-preview="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="featherstar_review_request_save">';
		wp_nonce_field( 'featherstar_review_request_save' );

		// On or off, and when.
		echo '<div class="fs-row"><h2>' . esc_html__( 'Email after an order', 'featherstar-widget-for-google-reviews' ) . '</h2>';
		if ( '' === $link ) {
			// Locked and shown off. What was saved stays (a hidden field), so the email is on again once the widget is chosen.
			$n = $name( 'enabled' );
			if ( 'yes' === $val( 'enabled' ) ) {
				echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="1">';
			}
			echo '<label class="fs-switch fs-switch-locked" title="' . esc_attr__( 'Needs your Google review link first', 'featherstar-widget-for-google-reviews' ) . '"><input type="checkbox" disabled aria-label="' . esc_attr__( 'Email after an order', 'featherstar-widget-for-google-reviews' ) . '"><span class="fs-switch-knob" aria-hidden="true"></span><span>' . esc_html__( 'Off', 'featherstar-widget-for-google-reviews' ) . '</span></label></div>';
		} else {
			echo '<label class="fs-switch"><input type="checkbox" name="' . esc_attr( $name( 'enabled' ) ) . '" value="1"' . checked( 'yes', $val( 'enabled' ), false ) . '><span class="fs-switch-knob" aria-hidden="true"></span><span class="fs-switch-text" data-on="' . esc_attr__( 'On', 'featherstar-widget-for-google-reviews' ) . '" data-off="' . esc_attr__( 'Off', 'featherstar-widget-for-google-reviews' ) . '">' . ( 'yes' === $val( 'enabled' ) ? esc_html__( 'On', 'featherstar-widget-for-google-reviews' ) : esc_html__( 'Off', 'featherstar-widget-for-google-reviews' ) ) . '</span></label></div>';
		}
		echo '<p class="fs-sub">' . esc_html__( 'Your shop emails each customer once after their order, asking for an honest Google review. Orders with event tickets or bookings are skipped.', 'featherstar-widget-for-google-reviews' ) . '</p>';
		$days = '<input type="number" class="small-text" min="1" max="30" name="' . esc_attr( $name( 'delay' ) ) . '" value="' . esc_attr( (string) max( 1, min( 30, (int) $val( 'delay' ) ) ) ) . '" aria-label="' . esc_attr__( 'Days after completion', 'featherstar-widget-for-google-reviews' ) . '">';
		/* translators: %s: a number field (1 to 30) */
		echo '<p class="fs-when">' . sprintf( esc_html__( 'Send it %s days after the order is completed.', 'featherstar-widget-for-google-reviews' ), $days ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $days is built above with esc_attr().

		// Design.
		echo '<h3 class="fs-step">' . esc_html__( 'Design', 'featherstar-widget-for-google-reviews' ) . '</h3>';
		$designs = array(
			'featherstar' => __( 'Featherstar card', 'featherstar-widget-for-google-reviews' ),
			'woocommerce' => __( 'Your shop\'s email template', 'featherstar-widget-for-google-reviews' ),
		);
		$design  = isset( $designs[ $val( 'design' ) ] ) ? $val( 'design' ) : 'featherstar';
		$n       = $name( 'design' );
		echo '<div class="fs-choice" role="radiogroup" aria-label="' . esc_attr__( 'Design', 'featherstar-widget-for-google-reviews' ) . '">';
		foreach ( $designs as $key => $label ) {
			echo '<label><input type="radio" name="' . esc_attr( $n ) . '" value="' . esc_attr( $key ) . '"' . checked( $key, $design, false ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		echo '</div>';
		echo '<div class="fs-fields" data-fs-card>';
		$text( 'logo', __( 'Logo', 'featherstar-widget-for-google-reviews' ), __( 'https://… (empty: your shop\'s email logo, or its name)', 'featherstar-widget-for-google-reviews' ), true );
		$colour( 'accent', __( 'Button and stars', 'featherstar-widget-for-google-reviews' ), '#b8740f' );
		$colour( 'background', __( 'Background', 'featherstar-widget-for-google-reviews' ), '#f5f1ea' );
		echo '<p class="fs-f fs-f-wide fs-ticks">';
		$tick( 'stars', __( 'Five stars above the button', 'featherstar-widget-for-google-reviews' ) );
		$tick( 'credit', __( '“Sent with Featherstar” at the bottom', 'featherstar-widget-for-google-reviews' ) );
		echo '</p></div>';

		// Text.
		echo '<h3 class="fs-step">' . esc_html__( 'Text', 'featherstar-widget-for-google-reviews' ) . '</h3><div class="fs-fields">';
		$text( 'subject', __( 'Subject', 'featherstar-widget-for-google-reviews' ), $t['subject'], true );
		$text( 'heading', __( 'Heading', 'featherstar-widget-for-google-reviews' ), $t['heading'] );
		$text( 'button_text', __( 'Button', 'featherstar-widget-for-google-reviews' ), $t['button'] );
		$n = $name( 'additional_content' );
		echo '<p class="fs-f fs-f-wide"><label for="' . esc_attr( $n ) . '">' . esc_html__( 'Extra text at the end', 'featherstar-widget-for-google-reviews' ) . '</label><textarea id="' . esc_attr( $n ) . '" name="' . esc_attr( $n ) . '" rows="2">' . esc_textarea( $val( 'additional_content' ) ) . '</textarea></p>';
		echo '</div>';
		echo '<p class="fs-hint">' . esc_html__( 'An empty field uses the built-in text, in the customer\'s language. You can write {first_name}, {shop_name} and {order_number}.', 'featherstar-widget-for-google-reviews' ) . '</p>';

		// The rest, folded away.
		echo '<details class="fs-more"><summary>' . esc_html__( 'More options', 'featherstar-widget-for-google-reviews' ) . '</summary><div class="fs-fields">';
		$select( 'consent', __( 'Who gets it', 'featherstar-widget-for-google-reviews' ), __( 'Every email has an unsubscribe link. Where review requests need consent (in Germany, for example), choose the consent box: an optional, unticked box at checkout.', 'featherstar-widget-for-google-reviews' ) );
		if ( isset( $fields['with_woocommerce'] ) ) {
			$select( 'with_woocommerce', __( 'WooCommerce\'s own review request', 'featherstar-widget-for-google-reviews' ), __( 'WooCommerce can ask for product reviews in an email of its own. Added to it, customers get one email instead of two.', 'featherstar-widget-for-google-reviews' ) );
		}
		if ( isset( $fields['email_type'] ) ) {
			$select( 'email_type', __( 'Format', 'featherstar-widget-for-google-reviews' ) );
		}
		foreach ( array( 'cc' => __( 'Cc', 'featherstar-widget-for-google-reviews' ), 'bcc' => __( 'Bcc', 'featherstar-widget-for-google-reviews' ) ) as $key => $label ) {
			if ( isset( $fields[ $key ] ) ) {
				$text( $key, $label );
			}
		}
		echo '</div></details>';
		// A setting this page does not know (a later WooCommerce's): kept as it is, because saving writes every field.
		foreach ( $fields as $key => $field ) {
			if ( isset( $done[ $key ] ) || in_array( $field['type'] ?? '', array( 'title', 'sectionend' ), true ) ) {
				continue;
			}
			if ( 'checkbox' !== ( $field['type'] ?? '' ) || 'yes' === $val( $key ) ) {
				echo '<input type="hidden" name="' . esc_attr( $mailer->get_field_key( $key ) ) . '" value="' . esc_attr( 'checkbox' === ( $field['type'] ?? '' ) ? '1' : $val( $key ) ) . '">';
			}
		}
		echo '<div class="fs-save">';
		submit_button( __( 'Save Changes', 'featherstar-widget-for-google-reviews' ) );
		// The same test as under the preview, here where the settings are saved: it belongs to the form below.
		echo '<button type="submit" class="button" form="featherstar-test-form">' . esc_html__( 'Send a test to myself', 'featherstar-widget-for-google-reviews' ) . '</button>';
		echo '<span class="fs-hint" id="featherstar-email-unsaved" hidden>' . esc_html__( 'Not saved yet.', 'featherstar-widget-for-google-reviews' ) . '</span></div>';
		echo '</form></div></div>';

		// The email itself.
		echo '<div class="fs-side"><div class="fs-card"><h2>' . esc_html__( 'Preview', 'featherstar-widget-for-google-reviews' ) . '</h2>';
		echo '<p class="fs-sub">' . esc_html__( 'The email as your customer gets it. It follows your changes before you save them.', 'featherstar-widget-for-google-reviews' ) . '</p>';
		echo '<div class="fs-mail"><p class="fs-mail-subject"><span>' . esc_html__( 'Subject', 'featherstar-widget-for-google-reviews' ) . '</span> <strong id="featherstar-email-subject"></strong></p>';
		echo '<iframe id="featherstar-email-preview" title="' . esc_attr__( 'Email preview', 'featherstar-widget-for-google-reviews' ) . '" sandbox="allow-same-origin" tabindex="-1"></iframe></div>';
		echo '<form class="fs-actions" id="featherstar-test-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="featherstar_review_request_test">';
		wp_nonce_field( 'featherstar_review_request_test' );
		submit_button( __( 'Send a test to myself', 'featherstar-widget-for-google-reviews' ), 'secondary', 'submit', false );
		echo '<span class="fs-hint">' . esc_html(
			sprintf(
				/* translators: %d: number of requests sent */
				_n( 'Sends the saved version. %d request sent so far.', 'Sends the saved version. %d requests sent so far.', $stats['orders'], 'featherstar-widget-for-google-reviews' ),
				$stats['orders']
			)
		) . '</span></form>';
		echo '</div></div></div>';

		echo '<div class="fs-card fs-qr">';
		Featherstar_Review_QR::section( $link );
		echo '</div>';
	}

	/**
	 * Says why the email cannot be switched on while the site has no Google review link, on both tabs of
	 * Featherstar → Review requests, with a button to where the widget is chosen.
	 *
	 * @param string $link The review link, or ''.
	 */
	public static function link_notice( $link ) {
		if ( '' !== $link ) {
			return;
		}
		// The link comes from the site's widget, and the widget from a Featherstar account: until then the email
		// cannot be switched on (the switch below is locked), and nothing is sent.
		$why = Featherstar_Account::get()
			? __( 'This email needs your Google review link, and it comes from your widget. Choose your widget under Featherstar → Reviews widget; until then the email stays off.', 'featherstar-widget-for-google-reviews' )
			: __( 'This email needs your Google review link, and it comes from your Featherstar widget. Connect your free Featherstar account under Featherstar → Reviews widget and choose your widget; until then the email stays off.', 'featherstar-widget-for-google-reviews' );
		echo '<div class="notice notice-warning inline fs-notice-act"><p>' . esc_html( $why ) . '</p>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p><a class="button button-primary" href="' . esc_url( Featherstar_Admin::url() ) . '">' . esc_html__( 'Open Reviews widget', 'featherstar-widget-for-google-reviews' ) . '</a></p>';
		}
		echo '</div>';
	}

	/** The preview of Featherstar → Review requests: the email with the form's settings, not saved (assets/requests.js). */
	public static function ajax_preview() {
		check_ajax_referer( 'featherstar_review_request_save' );
		$mailer = current_user_can( 'manage_woocommerce' ) ? self::email() : null;
		if ( ! $mailer ) {
			wp_send_json_error( null, 403 );
		}
		// The email class checks each field as on saving (get_field_value()).
		wp_send_json_success( $mailer->featherstar_preview( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
	}

}
