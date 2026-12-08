<?php
/**
 * Lead capture from the form plugins' own success hooks, and the
 * generate_lead event.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates one lead record per successful submission of a Contact Form 7,
 * WPForms, Gravity Forms or Elementor Pro form, from the hook each plugin
 * fires after a successful submission. Field values are never read.
 *
 * The page script adds four hidden fields to a lead form as it is submitted
 * (names starting with an underscore, which Contact Form 7 leaves out of the
 * submitted data): a random token, and the visitor's ad_user_data,
 * ad_personalization and ad_storage consent as Google's tags hold them.
 *
 * A Google Ads click id is kept only when the page script reported
 * ad_storage as granted, or reported that the page uses no consent mode at
 * all. Without a report (no JavaScript), or with consent mode in use and
 * ad_storage denied or not known, the lead is stored without click ids.
 *
 * generate_lead reaches the page once per submission:
 * - in the form plugin's own AJAX reply where it lets other code add to it
 *   (Contact Form 7, WPForms, Elementor Pro): the page pushes it from that
 *   reply, and the lead's token is used up;
 * - otherwise (Gravity Forms, and forms that reload the page) the page asks
 *   once with its token (POST admin-ajax.php?action=aeff_lead_event). The
 *   token reaches the next page through the form's own reply when the form
 *   shows its confirmation on the page it posted to, or in the fragment
 *   (#aeff_lead=) of the form plugin's redirect: a fragment is never sent
 *   to a server, so it is in no Referer header and no access log, and a
 *   script printed first in the head takes it out of the address before any
 *   tag runs. The lead row keeps only
 *   the token's SHA-256 hash, which a conditional UPDATE clears, so only one
 *   request gets the event, and only within ten minutes.
 */
class AEFF_Lead_Capture {

	/**
	 * Script handle.
	 */
	const HANDLE = 'aeff-leads';

	/**
	 * The admin-ajax.php action of the event request.
	 */
	const EVENT_ACTION = 'aeff_lead_event';

	/**
	 * Key in the URL fragment that carries a token through a redirect.
	 */
	const URL_PARAM = 'aeff_lead';

	/**
	 * What the page script reports as ad_storage when the page uses no
	 * consent mode at all: no consent default and no consent update was ever
	 * given to Google's tags. Not the same as "unknown".
	 */
	const NO_CONSENT_MODE = 'not_in_use';

	/**
	 * Id of the head script that takes the token out of the address.
	 */
	const FRAGMENT_SCRIPT_ID = 'aeff-lead-fragment-js';

	/**
	 * Accepted token: 128 random bits in hex.
	 */
	const TOKEN_PATTERN = '/^[0-9a-f]{32}$/';

	/**
	 * Leads created in this request: row and the page's token (or '').
	 *
	 * @var array[]
	 */
	private $created = array();

	/**
	 * Hook in.
	 */
	public function hook() {
		add_action( 'wpcf7_submit', $this->guarded( 'on_cf7' ), 10, 2 );
		add_filter( 'wpcf7_feedback_response', $this->guarded( 'add_to_reply' ), 10, 1 );
		add_action( 'wpforms_process_complete', $this->guarded( 'on_wpforms' ), 10, 4 );
		add_filter( 'wpforms_ajax_submit_success_response', $this->guarded( 'add_to_reply' ), 10, 1 );
		add_filter( 'wpforms_ajax_submit_redirect', $this->guarded( 'add_to_reply' ), 10, 1 );
		add_action( 'gform_after_submission', $this->guarded( 'on_gravityforms' ), 10, 2 );
		add_action( 'elementor_pro/forms/new_record', $this->guarded( 'on_elementor' ), 10, 2 );
		add_filter( 'wp_redirect', $this->guarded( 'add_to_redirect' ), 10, 1 );
		add_action( 'wp_ajax_' . self::EVENT_ACTION, $this->guarded( 'ajax_event' ) );
		add_action( 'wp_ajax_nopriv_' . self::EVENT_ACTION, $this->guarded( 'ajax_event' ) );
		add_action( 'wp_head', $this->guarded( 'print_fragment_script' ), PHP_INT_MIN );
		add_action( 'wp_enqueue_scripts', $this->guarded( 'enqueue' ) );
		add_filter( 'wp_script_attributes', $this->guarded( 'script_attributes' ) );
		add_filter( 'wp_inline_script_attributes', $this->guarded( 'script_attributes' ) );
	}

	/**
	 * A hook callback that runs one of this class's methods through
	 * AEFF_Guard: capturing a lead must never break a form submission.
	 *
	 * @param string $method Method name.
	 * @return Closure
	 */
	private function guarded( $method ) {
		return AEFF_Guard::wrap( array( $this, $method ), 'lead_' . $method );
	}

	/**
	 * The form plugins that are active.
	 *
	 * @return string[] Form sources.
	 */
	public static function forms_detected() {
		$found = array();
		if ( defined( 'WPCF7_VERSION' ) ) {
			$found[] = 'cf7';
		}
		if ( function_exists( 'wpforms' ) ) {
			$found[] = 'wpforms';
		}
		if ( class_exists( 'GFForms' ) ) {
			$found[] = 'gravityforms';
		}
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$found[] = 'elementor';
		}
		return $found;
	}

	/**
	 * Contact Form 7: wpcf7_submit fires once per submission with the
	 * result; only mail_sent is a successful submission.
	 *
	 * @param object $contact_form WPCF7_ContactForm.
	 * @param array  $result       Submission result.
	 */
	public function on_cf7( $contact_form, $result = array() ) {
		if ( ! is_array( $result ) || ! isset( $result['status'] ) || 'mail_sent' !== $result['status'] ) {
			return;
		}
		if ( ! is_object( $contact_form ) || ! method_exists( $contact_form, 'id' ) ) {
			return;
		}
		$title = method_exists( $contact_form, 'title' ) ? $contact_form->title() : '';
		$this->record( 'cf7', $contact_form->id(), $title, '' );
	}

	/**
	 * WPForms: wpforms_process_complete fires after a successful submission.
	 * Only the form's id, its title and the entry id are read.
	 *
	 * @param array $fields    Fields (not read).
	 * @param array $entry     Entry (not read).
	 * @param array $form_data Form data.
	 * @param int   $entry_id  Entry id (0 when entries are not stored).
	 */
	public function on_wpforms( $fields = array(), $entry = array(), $form_data = array(), $entry_id = 0 ) {
		unset( $fields, $entry );
		if ( ! is_array( $form_data ) || ! isset( $form_data['id'] ) ) {
			return;
		}
		$title = isset( $form_data['settings']['form_title'] ) ? $form_data['settings']['form_title'] : '';
		$this->record( 'wpforms', $form_data['id'], $title, absint( $entry_id ) ? absint( $entry_id ) : '' );
	}

	/**
	 * Gravity Forms: gform_after_submission fires once the entry is saved.
	 * Entries Gravity Forms marked as spam are skipped. Only the entry id is
	 * read from the entry.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 */
	public function on_gravityforms( $entry = array(), $form = array() ) {
		if ( ! is_array( $entry ) || ! is_array( $form ) || ! isset( $form['id'] ) ) {
			return;
		}
		if ( isset( $entry['status'] ) && 'spam' === $entry['status'] ) {
			return;
		}
		$title = isset( $form['title'] ) ? $form['title'] : '';
		$this->record( 'gravityforms', $form['id'], $title, isset( $entry['id'] ) ? absint( $entry['id'] ) : '' );
	}

	/**
	 * Elementor Pro: elementor_pro/forms/new_record fires for each
	 * submission the form accepted. Only the form's settings (its element id
	 * and name) are read, and the event is added to Elementor's own reply.
	 *
	 * @param object $record       Form_Record.
	 * @param object $ajax_handler Ajax_Handler.
	 */
	public function on_elementor( $record, $ajax_handler = null ) {
		if ( ! is_object( $record ) || ! method_exists( $record, 'get_form_settings' ) ) {
			return;
		}
		$id = $record->get_form_settings( 'id' );
		if ( ! is_scalar( $id ) || '' === (string) $id ) {
			return;
		}
		$this->record( 'elementor', $id, $record->get_form_settings( 'form_name' ), '' );
		if ( is_object( $ajax_handler ) && method_exists( $ajax_handler, 'add_response_data' ) ) {
			$event = $this->take_reply_event();
			if ( $event ) {
				$ajax_handler->add_response_data( 'aeff_lead', $event );
			}
		}
	}

	/**
	 * A value of one of the hidden fields the page script adds.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private static function posted( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read during the form plugin's own submission handling, which checks its own nonce; the values are validated against fixed patterns.
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
	}

	/**
	 * The path of the page the form was submitted from: the referrer when it
	 * is on this site, else this request's own path unless it is an AJAX or
	 * REST endpoint. Never the query string, and only the path of a real
	 * page (see real_path()).
	 *
	 * @return string
	 */
	public static function landing_path() {
		$home    = wp_parse_url( home_url(), PHP_URL_HOST );
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		if ( '' !== $referer && wp_parse_url( $referer, PHP_URL_HOST ) === $home ) {
			return self::real_path( AEFF_Leads::clean_path( $referer ) );
		}
		if ( wp_doing_ajax() || wp_is_json_request() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '';
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return self::real_path( AEFF_Leads::clean_path( $uri ) );
	}

	/**
	 * A path the visitor's browser sent, as the path of a real page: the
	 * home page's path, or the permalink path of the post or page the path
	 * leads to. Anything else (a path that could carry what someone typed,
	 * an archive, a search) gives ''.
	 *
	 * @param string $path Path, already cleaned.
	 * @return string
	 */
	public static function real_path( $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home = '' === $home ? '/' : $home;
		if ( untrailingslashit( $path ) === untrailingslashit( $home ) ) {
			return $home;
		}
		$parts  = wp_parse_url( home_url() );
		$origin = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . ( isset( $parts['host'] ) ? $parts['host'] : '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$post   = url_to_postid( $origin . $path );
		if ( ! $post ) {
			return '';
		}
		return AEFF_Leads::clean_path( (string) get_permalink( $post ) );
	}

	/**
	 * Whether this plugin's own consent defaults are on: a container is set
	 * and the consent defaults setting is not Off.
	 *
	 * @return bool
	 */
	public static function sets_consent_defaults() {
		return '' !== AEFF_Settings::container_id() && AEFF_Settings::CONSENT_OFF !== AEFF_Settings::get( 'consent_mode' );
	}

	/**
	 * Create the lead of a successful submission.
	 *
	 * @param string $source   Form source.
	 * @param mixed  $form_id  The form's id.
	 * @param mixed  $title    The form's title.
	 * @param mixed  $entry_id The form plugin's entry id, or ''.
	 */
	private function record( $source, $form_id, $title, $entry_id ) {
		if ( ! is_scalar( $form_id ) || '' === (string) $form_id ) {
			return;
		}
		// A click id is kept only when the page script reported ad_storage as
		// granted, or that the page uses no consent mode. No report (no
		// JavaScript), denied or unknown: none, even if a cookie is there.
		$click    = array();
		$reported = self::posted( '_aeff_as' );
		// "No consent mode" cannot be true while this plugin itself gives
		// Google's tags consent defaults: such a report counts as unknown.
		if ( self::NO_CONSENT_MODE === $reported && self::sets_consent_defaults() ) {
			$reported = 'unknown';
		}
		if ( in_array( $reported, array( 'granted', self::NO_CONSENT_MODE ), true ) ) {
			$click = AEFF_Click_Ids::from_cookies( $_COOKIE, time() );
		}
		$token = self::posted( '_aeff_token' );
		$token = preg_match( self::TOKEN_PATTERN, $token ) ? $token : '';
		$row   = AEFF_Leads::create(
			array(
				'form_source'  => $source,
				'form_id'      => (string) $form_id,
				'form_title'   => $title,
				'entry_id'     => $entry_id,
				'landing_path' => self::landing_path(),
				'click'        => $click,
				'consent'      => array(
					'ad_user_data'       => self::posted( '_aeff_aud' ),
					'ad_personalization' => self::posted( '_aeff_ap' ),
				),
				'event_token'  => '' === $token ? null : hash( 'sha256', $token ),
			)
		);
		if ( $row ) {
			$this->created[] = array(
				'row'   => $row,
				'token' => $token,
			);
		}
	}

	/**
	 * The event of the lead this request created, for the form plugin's
	 * AJAX reply. Its token is used up first, so the event cannot also be
	 * fetched with it.
	 *
	 * @return array|null
	 */
	private function take_reply_event() {
		$lead = array_pop( $this->created );
		if ( ! $lead ) {
			return null;
		}
		if ( '' === $lead['token'] ) {
			return AEFF_Leads::event( $lead['row'] );
		}
		$row = AEFF_Leads::take_event( hash( 'sha256', $lead['token'] ) );
		return $row ? AEFF_Leads::event( $row ) : null;
	}

	/**
	 * Add the event to a form plugin's AJAX reply (Contact Form 7's REST
	 * reply, WPForms' success and redirect replies).
	 *
	 * @param mixed $response Reply.
	 * @return mixed
	 */
	public function add_to_reply( $response ) {
		if ( ! is_array( $response ) || ! $this->created ) {
			return $response;
		}
		$event = $this->take_reply_event();
		if ( $event ) {
			$response['aeff_lead'] = $event;
		}
		return $response;
	}

	/**
	 * A form plugin redirects after a submission that reloads the page: the
	 * token goes along in the URL's fragment, which browsers keep to
	 * themselves, so the next page can ask for the event. Only on this site,
	 * never in AJAX or REST replies.
	 *
	 * @param mixed $location Redirect target.
	 * @return mixed
	 */
	public function add_to_redirect( $location ) {
		if ( ! is_string( $location ) || ! $this->created || wp_doing_ajax() || wp_is_json_request() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $location;
		}
		$host = wp_parse_url( $location, PHP_URL_HOST );
		if ( null !== $host && wp_parse_url( home_url(), PHP_URL_HOST ) !== $host ) {
			return $location;
		}
		$lead = end( $this->created );
		if ( '' === $lead['token'] ) {
			return $location;
		}
		$has_fragment = false !== strpos( $location, '#' );
		if ( $has_fragment && false !== strpos( $location, self::URL_PARAM . '=' ) ) {
			return $location;
		}
		return $location . ( $has_fragment ? '&' : '#' ) . self::URL_PARAM . '=' . $lead['token'];
	}

	/**
	 * First in the head, before the Tag Manager snippet and any other tag: a
	 * token in the address's fragment is kept for the page script and taken
	 * out of the address, so no tag reads it from there.
	 */
	public function print_fragment_script() {
		if ( ! AEFF_Context::is_page_view() || ! self::forms_detected() ) {
			return;
		}
		$script = '(function(w){try{var h=w.location.hash,m=/(^#|&)' . self::URL_PARAM . '=([0-9a-f]{32})(?=&|$)/.exec(h);if(!m){return;}'
			. '(w.aeffLeadTokens=w.aeffLeadTokens||[]).push(m[2]);'
			. 'var r=(h.slice(0,m.index)+h.slice(m.index+m[0].length)).replace(/^#?&/,"#");if("#"===r){r="";}'
			. 'if(w.history&&w.history.replaceState){w.history.replaceState(w.history.state,"",w.location.pathname+w.location.search+r);}else{w.location.hash=r;}'
			. '}catch(e){}})(window);';
		wp_print_inline_script_tag( $script, array( 'id' => self::FRAGMENT_SCRIPT_ID ) + AEFF_Tag::AS_IS );
	}

	/**
	 * POST admin-ajax.php?action=aeff_lead_event: the page's token for its
	 * lead's generate_lead event, once. Answers only the site's own page
	 * script.
	 */
	public function ajax_event() {
		nocache_headers();
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'post' !== $method || ! AEFF_Context::is_same_origin_script_request() ) {
			wp_send_json( array( 'event' => null ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The token is the page's own random secret, checked against a hash.
		$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
		$row   = preg_match( self::TOKEN_PATTERN, $token ) ? AEFF_Leads::take_event( hash( 'sha256', $token ) ) : null;
		wp_send_json( array( 'event' => $row ? AEFF_Leads::event( $row ) : null ) );
	}

	/**
	 * Load the page script on front-end page views while a supported form
	 * plugin is active.
	 */
	public function enqueue() {
		if ( ! AEFF_Context::is_page_view() || ! self::forms_detected() ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/js/aeff-leads.js', AEFF_FILE ),
			array(),
			AEFF_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$tokens = array();
		foreach ( $this->created as $lead ) {
			if ( '' !== $lead['token'] ) {
				$tokens[] = $lead['token'];
			}
		}
		$config = array(
			'endpoint' => admin_url( 'admin-ajax.php' ),
			'action'   => self::EVENT_ACTION,
			'param'    => self::URL_PARAM,
			'push'     => AEFF_Context::should_output(),
			'tokens'   => $tokens,
		);
		wp_add_inline_script( self::HANDLE, 'window.aeffLeads = ' . AEFF_Tag::json( $config ) . ';', 'before' );
	}

	/**
	 * Mark the page script and its data like the plugin's other scripts, so
	 * optimisers and consent tools leave them as they are.
	 *
	 * @param mixed $attributes Script tag attributes.
	 * @return mixed
	 */
	public function script_attributes( $attributes ) {
		if ( is_array( $attributes ) && isset( $attributes['id'] ) && in_array( $attributes['id'], array( self::HANDLE . '-js', self::HANDLE . '-js-before', self::FRAGMENT_SCRIPT_ID ), true ) ) {
			$attributes += AEFF_Tag::AS_IS;
		}
		return $attributes;
	}
}
