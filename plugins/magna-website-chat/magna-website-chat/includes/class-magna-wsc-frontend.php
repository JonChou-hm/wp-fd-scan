<?php
/**
 * Front end: the chat bubble.
 *
 * Only a tiny loader (about 2 KB) runs on page load. The chat window's CSS and JS
 * load from this plugin's own folder when the visitor hovers, focuses or taps the bubble.
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front end.
 */
class Magna_WSC_Frontend {

	/**
	 * Hooks run on init.
	 */
	public static function init() {
		wp_register_style( 'magna-wsc-launcher', MAGNA_WSC_URL . 'assets/css/launcher.css', array(), MAGNA_WSC_VERSION );
		wp_register_script(
			'magna-wsc-loader',
			MAGNA_WSC_URL . 'assets/js/loader.js',
			array(),
			MAGNA_WSC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 5 );
	}

	/**
	 * Whether the bubble shows on this request.
	 *
	 * @return bool
	 */
	public static function should_render() {
		static $show = null;
		if ( null !== $show ) {
			return $show;
		}
		$show = false;
		$s    = Magna_WSC_Settings::get();
		if ( empty( $s['enabled'] ) || is_admin() || is_feed() || is_embed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $show;
		}
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/';
		foreach ( array_filter( explode( "\n", (string) $s['hide_paths'] ) ) as $prefix ) {
			$prefix = trim( $prefix );
			if ( '' !== $prefix && 0 === strpos( $path, $prefix ) ) {
				return $show;
			}
		}
		/**
		 * Filters whether the chat bubble shows on the current page.
		 *
		 * @param bool $show Show.
		 */
		$show = (bool) apply_filters( 'magna_wsc_show_widget', true );
		return $show;
	}

	/**
	 * Hours in the shape the chat window uses: [ day => [ open minutes, close minutes ] ] for open days.
	 *
	 * @return array
	 */
	private static function hours_for_js() {
		$out = array();
		foreach ( (array) Magna_WSC_Settings::value( 'hours' ) as $day => $row ) {
			if ( ! empty( $row['on'] ) ) {
				$open          = explode( ':', $row['open'] );
				$close         = explode( ':', $row['close'] );
				$out[ $day ][] = (int) $open[0] * 60 + (int) $open[1];
				$out[ $day ][] = (int) $close[0] * 60 + (int) $close[1];
			}
		}
		return (object) $out;
	}

	/**
	 * Strings used by the chat window.
	 *
	 * @return array
	 */
	public static function strings() {
		return array(
			'open'        => __( 'Open chat', 'magna-website-chat' ),
			'close'       => __( 'Close chat', 'magna-website-chat' ),
			'online'      => __( 'Online now', 'magna-website-chat' ),
			'away'        => __( 'Away right now', 'magna-website-chat' ),
			'placeholder' => __( 'Type your message…', 'magna-website-chat' ),
			'send'        => __( 'Send', 'magna-website-chat' ),
			'you'         => __( 'You', 'magna-website-chat' ),
			'team'        => __( 'Team', 'magna-website-chat' ),
			'auto'        => __( 'Automatic answer', 'magna-website-chat' ),
			'quick'       => __( 'Quick answers', 'magna-website-chat' ),
			'name'        => __( 'Your name', 'magna-website-chat' ),
			'email'       => __( 'Email', 'magna-website-chat' ),
			'phone'       => __( 'Phone (optional)', 'magna-website-chat' ),
			'startTitle'  => __( 'Before we start', 'magna-website-chat' ),
			'awayTitle'   => __( 'Where should we reply?', 'magna-website-chat' ),
			'startBtn'    => __( 'Start chat', 'magna-website-chat' ),
			'leaveBtn'    => __( 'Send message', 'magna-website-chat' ),
			'askEmail'    => __( 'Want a reply by email in case you leave the page?', 'magna-website-chat' ),
			'save'        => __( 'Save', 'magna-website-chat' ),
			'saved'       => __( 'Thanks! We will reply by email too.', 'magna-website-chat' ),
			'noThanks'    => __( 'No thanks', 'magna-website-chat' ),
			'needContact' => __( 'Please add your email so we can reply.', 'magna-website-chat' ),
			'needName'    => __( 'Please add your name and email so we can reply.', 'magna-website-chat' ),
			'badEmail'    => __( 'That email address does not look right.', 'magna-website-chat' ),
			'busy'        => __( 'You have sent a lot of messages quickly. Please wait a few minutes and try again.', 'magna-website-chat' ),
			'failed'      => __( 'Your message did not send. Please check your connection and try again.', 'magna-website-chat' ),
			'retry'       => __( 'Try again', 'magna-website-chat' ),
			'closed'      => __( 'This conversation was closed. Send a message to start a new one.', 'magna-website-chat' ),
			'newChat'     => __( 'Start a new conversation', 'magna-website-chat' ),
			'privacy'     => __( 'Privacy policy', 'magna-website-chat' ),
			'call'        => __( 'Call us', 'magna-website-chat' ),
			'emailUs'     => __( 'Email us', 'magna-website-chat' ),
			'unread'      => __( 'New reply', 'magna-website-chat' ),
			'typing'      => __( 'Sending…', 'magna-website-chat' ),
			'language'    => __( 'Language', 'magna-website-chat' ),
			'whoTo'       => __( 'Who would you like to talk to?', 'magna-website-chat' ),
		);
	}

	/**
	 * Settings for the chat window.
	 *
	 * @return array
	 */
	public static function config() {
		$s    = Magna_WSC_Settings::get();
		$faqs = array();
		foreach ( (array) $s['faqs'] as $faq ) {
			$faqs[] = array(
				'q' => $faq['q'],
				'a' => Magna_WSC_Chat::fill( $faq['a'] ),
			);
		}
		$tz  = wp_timezone_string();
		$cfg = array(
			'v'          => MAGNA_WSC_VERSION,
			'api'        => esc_url_raw( rest_url( Magna_WSC_REST::NS . '/' ) ),
			'css'        => MAGNA_WSC_URL . 'assets/css/chat.css?ver=' . MAGNA_WSC_VERSION,
			'js'         => MAGNA_WSC_URL . 'assets/js/chat.js?ver=' . MAGNA_WSC_VERSION,
			'business'   => $s['business_name'],
			'title'      => $s['title'],
			'greeting'   => $s['greeting'],
			'replyTime'  => $s['reply_time'],
			'awayText'   => $s['away_message'],
			'avatar'     => (string) get_site_icon_url( 96 ),
			'accent'     => $s['accent'],
			'position'   => $s['position'],
			'mobile'     => (int) $s['show_mobile'],
			'useHours'   => (int) $s['use_hours'],
			'hours'      => self::hours_for_js(),
			'tz'         => preg_match( '/^[A-Za-z_]+\/[A-Za-z_\/\-]+$|^UTC$/', $tz ) ? $tz : '',
			'tzOffset'   => (int) round( (float) get_option( 'gmt_offset', 0 ) * 60 ),
			'online'     => Magna_WSC_Hours::is_open(),
			'offline'    => $s['offline_mode'],
			'contact'    => $s['contact_mode'],
			'askPhone'   => (int) $s['ask_phone'],
			'phone'      => $s['phone'],
			'email'      => $s['public_email'],
			'faqs'       => $faqs,
			'consent'    => $s['consent_note'],
			'privacyUrl' => (string) get_privacy_policy_url(),
			'notices'    => array(),
			'langs'      => new stdClass(),
			'depts'      => array(),
			'i18n'       => self::strings(),
		);
		/**
		 * Filters the chat window settings. Add-ons add languages, departments and notices here.
		 *
		 * @param array $cfg Settings.
		 */
		return (array) apply_filters( 'magna_wsc_widget_config', $cfg );
	}

	/**
	 * Loads the tiny launcher CSS and loader JS.
	 */
	public static function enqueue() {
		if ( ! self::should_render() ) {
			return;
		}
		$s = Magna_WSC_Settings::get();
		wp_enqueue_style( 'magna-wsc-launcher' );
		wp_add_inline_style( 'magna-wsc-launcher', '#magna-wsc{--mwsc-accent:' . sanitize_hex_color( $s['accent'] ) . ';--mwsc-on:' . self::text_on( $s['accent'] ) . '}' );
		wp_enqueue_script( 'magna-wsc-loader' );
	}

	/**
	 * Black or white text, whichever reads better on the main color.
	 *
	 * @param string $hex Color like #1f4fd8.
	 * @return string
	 */
	public static function text_on( $hex ) {
		$hex = ltrim( (string) sanitize_hex_color( $hex ), '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $weight * $c;
		}
		return $lum > 0.36 ? '#111111' : '#ffffff';
	}

	/**
	 * Prints the bubble.
	 */
	public static function render() {
		if ( ! self::should_render() ) {
			return;
		}
		$cfg     = self::config();
		$classes = array( 'mwsc-root', 'mwsc-' . ( 'left' === $cfg['position'] ? 'left' : 'right' ) );
		if ( empty( $cfg['mobile'] ) ) {
			$classes[] = 'mwsc-no-mobile';
		}
		if ( empty( $cfg['online'] ) && 'hide' === $cfg['offline'] ) {
			$classes[] = 'mwsc-hidden';
		}
		?>
		<div id="magna-wsc" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-cfg="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>">
			<button type="button" class="mwsc-launch" aria-label="<?php echo esc_attr( $cfg['i18n']['open'] ); ?>" aria-haspopup="dialog" aria-expanded="false" aria-controls="magna-wsc-panel">
				<svg class="mwsc-i-chat" width="28" height="28" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 3C6.9 3 3 6.5 3 10.9c0 2.4 1.2 4.5 3 6l-.7 3.3c-.1.5.4.9.9.7l3.8-1.8c.6.1 1.3.2 2 .2 5.1 0 9-3.5 9-7.9S17.1 3 12 3Z"/></svg>
				<svg class="mwsc-i-x" width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
				<span class="mwsc-badge" aria-hidden="true"></span>
			</button>
		</div>
		<?php
	}
}
