<?php
/**
 * Smarfle Instant Quote: a price calculator from the business's Smarfle prices (from the weekly business info, so
 * pricing costs no call), with Book it (the business's Smarfle booking page, filled in) and Get this quote (sent to
 * the Smarfle Inbox, priced again by Smarfle). Block, Elementor widget and shortcode, one renderer.
 *
 * @package Smarfle_Instant_Quote
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-smarfle-iq-render.php';

/**
 * The plugin.
 */
final class Smarfle_Instant_Quote {

	const SLUG = 'smarfle-instant-quote';

	/**
	 * Hooks, once the shared core has loaded.
	 */
	public static function init() {
		$core = class_exists( 'Smarfle_Core', false ) ? Smarfle_Core::instance() : null;
		if ( ! $core ) {
			return;
		}
		$core->register_plugin(
			self::SLUG,
			array(
				'name'            => 'Instant Quote',
				'version'         => SMARFLE_INSTANT_QUOTE_VERSION,
				'section'         => array( __CLASS__, 'render_section' ),
				'credit_question' => array( __CLASS__, 'credit_question' ),
			)
		);
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SMARFLE_INSTANT_QUOTE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * The question asked before the "Powered by Smarfle" line can show under this plugin's blocks.
	 *
	 * @return string
	 */
	public static function credit_question() {
		return __( 'Show a small "Powered by Smarfle" line under your Smarfle instant quote?', 'smarfle-instant-quote' );
	}

	/**
	 * "Settings" next to Deactivate on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . Smarfle_Core::PAGE ) ) . '">' . esc_html__( 'Settings', 'smarfle-instant-quote' ) . '</a>' );
		return $links;
	}

	/* ------------------------------------------------------------------ Blocks, shortcode, Elementor */

	/**
	 * Registers the block (drawn on the server) and the shortcode.
	 */
	public static function register_blocks() {
		$url = plugins_url( 'assets/', SMARFLE_INSTANT_QUOTE_FILE );
		$min = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		wp_register_style( 'smarfle-instant-quote', $url . 'instant-quote' . $min . '.css', array(), SMARFLE_INSTANT_QUOTE_VERSION );
		wp_register_script( 'smarfle-instant-quote', $url . 'instant-quote' . $min . '.js', array(), SMARFLE_INSTANT_QUOTE_VERSION, array( 'in_footer' => true ) );
		wp_register_script(
			'smarfle-iq-editor',
			$url . 'editor' . $min . '.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
			SMARFLE_INSTANT_QUOTE_VERSION,
			array( 'in_footer' => true )
		);
		if ( is_admin() ) {
			wp_add_inline_script( 'smarfle-iq-editor', 'window.smarfleInstantQuote = ' . wp_json_encode( Smarfle_IQ_Render::editor_data() ) . ';', 'before' );
		}
		wp_set_script_translations( 'smarfle-iq-editor', 'smarfle-instant-quote' );
		register_block_type( SMARFLE_INSTANT_QUOTE_DIR . '/blocks/instant-quote', array( 'render_callback' => array( 'Smarfle_IQ_Render', 'block' ) ) );
		add_shortcode( 'smarfle_quote', array( 'Smarfle_IQ_Render', 'shortcode' ) );
	}

	/**
	 * Elementor widget (only when Elementor is active).
	 *
	 * @param object $widgets_manager Elementor's widgets manager.
	 */
	public static function register_elementor( $widgets_manager ) {
		require_once __DIR__ . '/elementor/class-smarfle-iq-elementor.php';
		$widgets_manager->register( new Smarfle_IQ_Elementor() );
	}

	/* ------------------------------------------------------------------ The site's own endpoint */

	/**
	 * POST /wp-json/smarfle/v1/quote. Public by design (any visitor can ask for a quote); checks in
	 * Smarfle_Visitor_Guard. The browser never talks to Smarfle and never sees the site key.
	 */
	public static function register_routes() {
		register_rest_route(
			'smarfle/v1',
			'/quote',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'quote' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * A text parameter.
	 *
	 * @param WP_REST_Request $r   Request.
	 * @param string          $key Name.
	 * @param int             $max Max length.
	 * @return string
	 */
	private static function text( $r, $key, $max = 200 ) {
		$v = $r->get_param( $key );
		return is_scalar( $v ) ? substr( sanitize_text_field( (string) $v ), 0, $max ) : '';
	}

	/**
	 * Sends the quote to Smarfle (which prices it again from its own catalog), or emails it to the owner.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function quote( $r ) {
		$reply = function ( $data, $status = 200 ) {
			$res = new WP_REST_Response( $data, $status );
			$res->header( 'Cache-Control', 'no-store' );
			return $res;
		};
		$guard = Smarfle_Visitor_Guard::check( $r, 'quote' );
		if ( 'spam' === $guard ) {
			return $reply( array( 'ok' => true ) );
		}
		if ( 'too_many' === $guard ) {
			return $reply(
				array(
					'ok'      => false,
					'message' => __( 'Too many requests from this device. Please try again later or call us.', 'smarfle-instant-quote' ),
				),
				429
			);
		}
		$name    = self::text( $r, 'name', 120 );
		$email   = sanitize_email( self::text( $r, 'email', 200 ) );
		$phone   = self::text( $r, 'phone', 40 );
		$message = substr( sanitize_textarea_field( (string) $r->get_param( 'message' ) ), 0, 2000 );
		$items   = self::items( $r->get_param( 'items' ) );
		if ( '' === $name || ! is_email( $email ) || empty( $items ) ) {
			return $reply(
				array(
					'ok'      => false,
					'message' => __( 'Please fill in your name and a valid email.', 'smarfle-instant-quote' ),
				),
				400
			);
		}
		$core    = Smarfle_Core::instance();
		$site    = $core->site_data();
		$version = self::text( $r, 'consent_version', 40 );
		$consent = '' !== $phone && (bool) $r->get_param( 'sms_consent' ) && isset( $site['consent']['version'] ) && $version === $site['consent']['version'];
		$page    = esc_url_raw( self::text( $r, 'page_url', 500 ) );
		$page    = $page && wp_parse_url( $page, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ? $page : '';
		$payload = array(
			'form'            => 'Instant quote',
			'fields'          => array(
				'name'    => $name,
				'email'   => $email,
				'phone'   => $phone,
				'message' => $message,
			),
			'quote'           => array( 'items' => $items ),
			'page_url'        => $page,
			'page_title'      => self::text( $r, 'page_title', 200 ),
			'utm_source'      => self::text( $r, 'utm_source', 80 ),
			'utm_medium'      => self::text( $r, 'utm_medium', 80 ),
			'utm_campaign'    => self::text( $r, 'utm_campaign', 120 ),
			'sms_consent'     => $consent,
			'consent_version' => $consent ? $version : '',
		) + Smarfle_Visitor_Guard::consent_proof( $consent );
		if ( Smarfle_Fallback::send( '/lead', $payload, 'quotes' ) ) {
			return $reply( array( 'ok' => true ) );
		}
		$emailed = Smarfle_Fallback::email_owner(
			/* translators: %s: visitor's name. */
			sprintf( __( 'Instant quote request from %s', 'smarfle-instant-quote' ), $name ),
			array(
				__( 'Name', 'smarfle-instant-quote' )    => $name,
				__( 'Email', 'smarfle-instant-quote' )   => $email,
				__( 'Phone', 'smarfle-instant-quote' )   => $phone,
				__( 'Quote', 'smarfle-instant-quote' )   => Smarfle_IQ_Render::quote_text( $items, $site ),
				__( 'Message', 'smarfle-instant-quote' ) => $message,
				__( 'Page', 'smarfle-instant-quote' )    => $page,
			),
			$email
		);
		return $reply( array( 'ok' => $emailed ), $emailed ? 200 : 500 );
	}

	/**
	 * The priced items: service id, how many, size (Smarfle prices them again).
	 *
	 * @param mixed $raw Items from the browser.
	 * @return array
	 */
	private static function items( $raw ) {
		$out = array();
		foreach ( is_array( $raw ) ? array_slice( $raw, 0, 10 ) : array() as $it ) {
			if ( ! is_array( $it ) || empty( $it['service'] ) || ! preg_match( '/^[0-9a-f-]{36}$/i', (string) $it['service'] ) ) {
				continue;
			}
			$size  = isset( $it['size'] ) ? (string) $it['size'] : '';
			$out[] = array(
				'service_id' => (string) $it['service'],
				'quantity'   => max( 1, min( 999, absint( isset( $it['quantity'] ) ? $it['quantity'] : 1 ) ) ),
				'size'       => preg_match( '/^\d{1,4}(\.\d{1,2})?x\d{1,4}(\.\d{1,2})?$/', $size ) ? $size : '',
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------------ The Smarfle page */

	/**
	 * The Instant Quote checklist.
	 *
	 * @param Smarfle_Core $core The core.
	 */
	public static function render_section( $core ) {
		$priced = Smarfle_IQ_Render::services( $core->site_data() );
		echo '<h2>' . esc_html__( 'Instant Quote', 'smarfle-instant-quote' ) . '</h2><ol class="smarfle-checklist">';
		echo '<li><strong>' . esc_html__( 'Your prices', 'smarfle-instant-quote' ) . '</strong><br>';
		if ( ! $core->is_connected() ) {
			echo esc_html__( 'Connect to Smarfle above: the calculator uses the prices of your Smarfle services.', 'smarfle-instant-quote' );
		} elseif ( empty( $priced ) ) {
			echo esc_html__( 'None of your website services has a price in Smarfle yet.', 'smarfle-instant-quote' ) . ' <a href="' . esc_url( $core->app_url( '/services' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Add prices in Smarfle', 'smarfle-instant-quote' ) . '</a>, ' . esc_html__( 'then press Refresh now.', 'smarfle-instant-quote' );
		} else {
			echo '<span class="smarfle-checklist__done">' . esc_html(
				sprintf(
					/* translators: %d: number of services with a price. */
					_n( '%d service with a price is ready.', '%d services with a price are ready.', count( $priced ), 'smarfle-instant-quote' ),
					count( $priced )
				)
			) . '</span> ' . esc_html__( 'Per visit, per item (for example per window) and per square foot prices all work.', 'smarfle-instant-quote' );
		}
		echo '</li><li><strong>' . esc_html__( 'Add the calculator', 'smarfle-instant-quote' ) . '</strong><br>';
		echo esc_html__( 'Add the "Smarfle instant quote" block (or Elementor widget, or the [smarfle_quote] shortcode) to a page. In the block, pick which services show (all priced ones by default) and whether the price reads "Your price" or "Prices start at".', 'smarfle-instant-quote' );
		echo '</li><li><strong>' . esc_html__( 'What visitors can do', 'smarfle-instant-quote' ) . '</strong><br>';
		echo esc_html__( 'Book it opens your Smarfle booking page with the service and size filled in (when online booking is on). Get this quote sends the quote to your Smarfle Inbox, priced again by Smarfle from your own prices.', 'smarfle-instant-quote' );
		echo '</li></ol>';
	}
}
