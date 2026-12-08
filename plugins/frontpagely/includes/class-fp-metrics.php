<?php
/**
 * SeenRate metrics surface in wp-admin (§7). Read-only: pulls visibility
 * snapshots from the Frontpagely public API with the stored key (a plugin key
 * reads `/v1/widget`; a restricted API key reads `/v1/visibility`), caches in a transient, and renders the dashboard widget
 * + the "Frontpagely" admin page. Fix-plan actions deep-link into the app.
 *
 * Honesty rules (§7): the `V` expected-verification band is rendered distinctly
 * (never as a confirmed score), and a marker is drawn wherever the
 * score_methodology_version changes between adjacent trend points.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FRONTPAGELY_Metrics {

	const CACHE_KEY = 'frontpagely_metrics_snapshots';
	const CACHE_TTL = HOUR_IN_SECONDS;
	const TREND_LIMIT = 12;

	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_widget' ) );
	}

	public static function register_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'frontpagely_seenrate', __( 'Frontpagely — SeenRate', 'frontpagely' ), array( __CLASS__, 'render_widget' ) );
	}

	// ------------------------------------------------------------- fetching

	/**
	 * Fetch visibility snapshots (cached). Newest-first list, plus the extras a
	 * plugin key's widget payload carries (confidence, top fixes).
	 *
	 * @param bool $force Bypass the transient.
	 * @return array{data:array,extra:array,error:string,configured:bool}
	 */
	public static function snapshots( $force = false ) {
		$entity = (string) FRONTPAGELY_Settings::get( 'entity_id', '' );
		$key    = (string) FRONTPAGELY_Settings::get( 'metrics_key', '' );

		if ( '' === $entity || '' === $key ) {
			return array( 'data' => array(), 'extra' => array(), 'error' => '', 'configured' => false );
		}

		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) && isset( $cached['v'] ) && 2 === $cached['v'] ) {
				return array( 'data' => (array) $cached['data'], 'extra' => (array) $cached['extra'], 'error' => '', 'configured' => true );
			}
		}

		$req = self::request( $entity, $key, self::TREND_LIMIT );
		if ( '' !== $req['error'] ) {
			return array( 'data' => array(), 'extra' => array(), 'error' => $req['error'], 'configured' => true );
		}

		set_transient( self::CACHE_KEY, array( 'v' => 2, 'data' => $req['data'], 'extra' => $req['extra'] ), self::CACHE_TTL );
		return array( 'data' => $req['data'], 'extra' => $req['extra'], 'error' => '', 'configured' => true );
	}

	/**
	 * A plugin key may only read /v1/widget (its own business); a restricted API
	 * key reads /v1/visibility. Plugin keys look like
	 * `frontpagely_live_pk_…` (older ones `prearrive_live_pk_…`): the type sits
	 * after the mode, so a plain `pk_` prefix check never matched a real key and
	 * sent plugin keys to /v1/visibility, which needs entities:read (403).
	 *
	 * @param string $key
	 * @return bool
	 */
	public static function is_plugin_key( $key ) {
		return 1 === preg_match( '/^(?:(?:frontpagely|prearrive)_(?:live|test)_)?pk_/', trim( (string) $key ) );
	}

	/**
	 * Raw API call.
	 *
	 * @param string $entity ent_… public id.
	 * @param string $key    Plugin key (pk_…) or restricted read key (rk_…).
	 * @param int    $limit
	 * @return array{code:int,data:array,extra:array,error:string}
	 */
	private static function request( $entity, $key, $limit ) {
		$base   = untrailingslashit( (string) FRONTPAGELY_Settings::get( 'metrics_api_base', 'https://api.frontpagely.com' ) );
		$widget = self::is_plugin_key( $key );
		$url    = $widget
			? $base . '/v1/widget'
			: add_query_arg(
				array( 'tracked_entity_id' => rawurlencode( $entity ), 'limit' => (int) $limit ),
				$base . '/v1/visibility'
			);

		$res = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
			)
		);

		if ( is_wp_error( $res ) ) {
			$out = array( 'code' => 0, 'data' => array(), 'extra' => array(), 'error' => self::plain_error( 0, $res->get_error_message() ) );
			self::remember_status( $out );
			return $out;
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );

		if ( $code >= 400 ) {
			$msg = is_array( $body ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : '';
			$out = array( 'code' => $code, 'data' => array(), 'extra' => array(), 'error' => self::plain_error( $code, FRONTPAGELY_Logger::redact( $msg ) ) );
			self::remember_status( $out );
			return $out;
		}

		if ( $widget ) {
			$out = array_merge( array( 'code' => $code, 'error' => '' ), self::from_widget( is_array( $body ) ? $body : array() ) );
		} else {
			$data = ( is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ) ? $body['data'] : array();
			$out  = array( 'code' => $code, 'data' => $data, 'extra' => array(), 'error' => '' );
		}
		self::remember_status( $out );
		return $out;
	}

	/**
	 * Map a /v1/widget payload onto the snapshot list the screens render.
	 *
	 * @param array $w Widget payload.
	 * @return array{data:array,extra:array}
	 */
	public static function from_widget( array $w ) {
		$data    = array();
		$trend   = isset( $w['trend'] ) && is_array( $w['trend'] ) ? $w['trend'] : array();
		$version = 0;
		foreach ( $trend as $pt ) {
			if ( ! is_array( $pt ) || ! isset( $pt['seenrate'] ) || null === $pt['seenrate'] ) {
				continue;
			}
			if ( ! empty( $pt['method_changed'] ) ) {
				++$version;
			}
			$data[] = array(
				'seenrate'                  => (float) $pt['seenrate'],
				'created_at'                => (string) ( $pt['measured_at'] ?? '' ),
				'score_methodology_version' => (string) $version,
			);
		}
		$data = array_reverse( $data ); // newest first, like /v1/visibility.

		if ( isset( $w['seenrate'] ) && null !== $w['seenrate'] ) {
			$latest = array(
				'seenrate'          => (float) $w['seenrate'],
				'per_engine_scores' => isset( $w['per_engine_scores'] ) && is_array( $w['per_engine_scores'] ) ? $w['per_engine_scores'] : array(),
				'created_at'        => (string) ( $w['measured_at'] ?? '' ),
				'confidence'        => isset( $w['confidence'] ) ? (string) $w['confidence'] : '',
			);
			if ( ! empty( $data ) ) {
				$data[0] = array_merge( $data[0], $latest );
			} else {
				$data[] = $latest;
			}
		}

		return array(
			'data'  => $data,
			'extra' => array(
				'name'       => isset( $w['name'] ) ? (string) $w['name'] : '',
				'open_fixes' => isset( $w['open_fixes'] ) ? (int) $w['open_fixes'] : null,
				'top_fixes'  => isset( $w['top_fixes'] ) && is_array( $w['top_fixes'] ) ? array_slice( $w['top_fixes'], 0, 3 ) : array(),
			),
		);
	}

	/**
	 * Turn an API failure into one plain sentence that says what to do.
	 *
	 * @param int    $code HTTP status (0 = network error).
	 * @param string $raw  Upstream message (already redacted).
	 * @return string
	 */
	public static function plain_error( $code, $raw = '' ) {
		switch ( (int) $code ) {
			case 0:
				/* translators: %s: network error from the HTTP request. */
				return sprintf( __( 'This server could not reach Frontpagely (%s). Try again in a minute; if it keeps failing, your host may block outgoing requests.', 'frontpagely' ), $raw );
			case 401:
				return __( 'Frontpagely did not accept the plugin key. Press Connect to Frontpagely again to get a fresh one.', 'frontpagely' );
			case 402:
			case 403:
				return __( 'That key cannot read SeenRate. Press Connect to Frontpagely again; it sets the right plugin key (frontpagely_live_pk_…) for you.', 'frontpagely' );
			case 404:
				return __( 'Frontpagely could not find that business. If it was removed, press Connect to Frontpagely again and pick the business.', 'frontpagely' );
			case 429:
				return __( 'Frontpagely is getting too many requests from this key. It will work again in a minute.', 'frontpagely' );
		}
		if ( $code >= 500 ) {
			return __( 'Frontpagely had a problem answering. Nothing is wrong on your site; try again in a few minutes.', 'frontpagely' );
		}
		/* translators: 1: HTTP status, 2: message. */
		return trim( sprintf( __( 'Frontpagely answered with code %1$d. %2$s', 'frontpagely' ), $code, $raw ) );
	}

	/**
	 * Keep the latest read outcome (for the settings screen's step-2 state).
	 *
	 * @param array $out request() result.
	 */
	private static function remember_status( array $out ) {
		set_transient(
			'frontpagely_metrics_status',
			array(
				'ok'     => '' === $out['error'],
				'detail' => (string) $out['error'],
				'at'     => time(),
				'key'    => substr( md5( (string) FRONTPAGELY_Settings::get( 'metrics_key', '' ) . '|' . (string) FRONTPAGELY_Settings::get( 'entity_id', '' ) ), 0, 12 ),
			),
			WEEK_IN_SECONDS
		);
	}

	/**
	 * Latest read outcome for the CURRENT key + entity, or null when unknown.
	 *
	 * @return array{ok:bool,detail:string,at:int}|null
	 */
	public static function last_status() {
		$st = get_transient( 'frontpagely_metrics_status' );
		if ( ! is_array( $st ) ) {
			return null;
		}
		$now = substr( md5( (string) FRONTPAGELY_Settings::get( 'metrics_key', '' ) . '|' . (string) FRONTPAGELY_Settings::get( 'entity_id', '' ) ), 0, 12 );
		return ( isset( $st['key'] ) && $st['key'] === $now ) ? $st : null;
	}

	/**
	 * Lightweight probe for the settings "Test connection" button (§10).
	 *
	 * @return array{ok:bool,status:int,detail:string,configured:bool}
	 */
	public static function test_fetch() {
		$entity = (string) FRONTPAGELY_Settings::get( 'entity_id', '' );
		$key    = (string) FRONTPAGELY_Settings::get( 'metrics_key', '' );
		if ( '' === $entity || '' === $key ) {
			return array( 'ok' => false, 'status' => 0, 'configured' => false, 'detail' => __( 'Not connected yet: press Connect to Frontpagely.', 'frontpagely' ) );
		}
		$req = self::request( $entity, $key, 1 );
		return array(
			'ok'         => ( '' === $req['error'] ),
			'status'     => (int) $req['code'],
			'configured' => true,
			'detail'     => ( '' === $req['error'] ) ? __( 'This dashboard can read your SeenRate from Frontpagely.', 'frontpagely' ) : $req['error'],
		);
	}

	// --------------------------------------------------------------- shaping

	/**
	 * Newest snapshot, or null.
	 *
	 * @param array $data
	 * @return array|null
	 */
	public static function latest( array $data ) {
		return ! empty( $data ) ? $data[0] : null;
	}

	/**
	 * Oldest→newest for the sparkline.
	 *
	 * @param array $data
	 * @return array
	 */
	public static function trend( array $data ) {
		$t = $data;
		return array_reverse( $t );
	}

	/**
	 * Decompose the headline into measured base + expected verification band (§7).
	 *
	 * NOTE: /v1/visibility exposes `components` as the score breakdown
	 * ({M,P,SV,C,O}); the base/bonus split (`baseSeenRate`/`verifiedBonus`) is
	 * only present on the session dashboard payload. When those fields are
	 * absent we fall back to the headline with an honest "may include expected
	 * bonus" caveat rather than presenting it as confirmed.
	 *
	 * @param array $snapshot
	 * @return array{overall:float,measured:?float,expected:?float,decomposed:bool}
	 */
	public static function v_band( array $snapshot ) {
		$overall    = isset( $snapshot['seenrate'] ) ? (float) $snapshot['seenrate'] : 0.0;
		$components = isset( $snapshot['components'] ) && is_array( $snapshot['components'] ) ? $snapshot['components'] : array();

		if ( array_key_exists( 'baseSeenRate', $components ) && array_key_exists( 'verifiedBonus', $components ) ) {
			return array(
				'overall'    => $overall,
				'measured'   => (float) $components['baseSeenRate'],
				'expected'   => (float) $components['verifiedBonus'],
				'decomposed' => true,
			);
		}

		return array( 'overall' => $overall, 'measured' => null, 'expected' => null, 'decomposed' => false );
	}

	/**
	 * Trust/confidence label for a snapshot.
	 *
	 * @param array $snapshot
	 * @return array{label:string,confident:bool}
	 */
	public static function confidence( array $snapshot ) {
		// Plugin-key (widget) payloads carry the platform's own label.
		if ( isset( $snapshot['confidence'] ) && '' !== (string) $snapshot['confidence'] ) {
			return 'confirmed' === $snapshot['confidence']
				? array( 'label' => __( 'Confirmed', 'frontpagely' ), 'confident' => true )
				: array( 'label' => __( 'Directional', 'frontpagely' ), 'confident' => false );
		}
		$n           = isset( $snapshot['n_effective'] ) ? (float) $snapshot['n_effective'] : 0.0;
		$trust       = $snapshot['trust'] ?? null;
		$directional = $snapshot['directional'] ?? null;

		// The platform stamps low confidence directly on the snapshot's directional
		// object (`lowConfidence` — set when n_effective < N_MIN_CONFIDENT). Honor it;
		// the null-trust and n<1 checks remain as a defensive floor (§7).
		$low_conf = is_array( $directional ) && ! empty( $directional['lowConfidence'] );
		if ( $low_conf || null === $trust || $n < 1 ) {
			return array( 'label' => __( 'Directional', 'frontpagely' ), 'confident' => false );
		}
		return array( 'label' => __( 'Confirmed', 'frontpagely' ), 'confident' => true );
	}

	/**
	 * Indices in the (oldest→newest) trend where methodology changed (§7).
	 *
	 * @param array $trend
	 * @return array<int,int>
	 */
	public static function methodology_markers( array $trend ) {
		$marks = array();
		$prev  = null;
		foreach ( $trend as $i => $snap ) {
			$v = isset( $snap['score_methodology_version'] ) ? (string) $snap['score_methodology_version'] : '';
			if ( null !== $prev && $v !== $prev ) {
				$marks[] = $i;
			}
			$prev = $v;
		}
		return $marks;
	}

	/**
	 * Deep link into the Frontpagely app for fix-plan actions (§7).
	 *
	 * @return string
	 */
	public static function app_link() {
		$base   = untrailingslashit( (string) FRONTPAGELY_Settings::get( 'app_base', 'https://frontpagely.com' ) );
		$entity = (string) FRONTPAGELY_Settings::get( 'entity_id', '' );
		$url    = $base . '/app?view=fixes';
		if ( '' !== $entity ) {
			$url = add_query_arg( 'entity', rawurlencode( $entity ), $url );
		}
		return $url;
	}

	/**
	 * Inline sparkline SVG from a trend of seenrate values.
	 *
	 * @param array $trend oldest→newest
	 * @param int   $w
	 * @param int   $h
	 * @return string Escaped-safe SVG markup.
	 */
	public static function sparkline( array $trend, $w = 240, $h = 40 ) {
		$vals = array();
		foreach ( $trend as $s ) {
			$vals[] = isset( $s['seenrate'] ) ? (float) $s['seenrate'] : 0.0;
		}
		if ( count( $vals ) < 2 ) {
			return '';
		}
		$max   = 100.0;
		$min   = 0.0;
		$range = max( 1.0, $max - $min );
		$n     = count( $vals );
		$pts   = array();
		foreach ( $vals as $i => $v ) {
			$x     = ( $i / ( $n - 1 ) ) * ( $w - 4 ) + 2;
			$y     = $h - 2 - ( ( $v - $min ) / $range ) * ( $h - 4 );
			$pts[] = round( $x, 1 ) . ',' . round( $y, 1 );
		}
		$points = implode( ' ', $pts );
		$area   = '2,' . ( $h - 2 ) . ' ' . $points . ' ' . ( $w - 2 ) . ',' . ( $h - 2 );
		$last   = explode( ',', end( $pts ) );

		return sprintf(
			'<svg class="fp-spark" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d" role="img" aria-label="%3$s" preserveAspectRatio="none" style="overflow:visible"><polygon fill="#2F46DB" fill-opacity="0.08" points="%5$s"/><polyline fill="none" stroke="#2F46DB" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="%4$s"/><circle cx="%6$s" cy="%7$s" r="3" fill="#2F46DB"/></svg>',
			(int) $w,
			(int) $h,
			esc_attr(
				sprintf(
					/* translators: 1: number of measurements, 2: first score, 3: latest score. */
					__( 'SeenRate trend over %1$d measurements, from %2$s to %3$s', 'frontpagely' ),
					$n,
					number_format_i18n( $vals[0], 0 ),
					number_format_i18n( $vals[ $n - 1 ], 0 )
				)
			),
			esc_attr( $points ),
			esc_attr( $area ),
			esc_attr( $last[0] ),
			esc_attr( $last[1] )
		);
	}

	/**
	 * Display name for an engine key.
	 *
	 * @param string $engine
	 * @return string
	 */
	public static function engine_label( $engine ) {
		$map = array(
			'chatgpt'    => 'ChatGPT',
			'openai'     => 'ChatGPT',
			'perplexity' => 'Perplexity',
			'gemini'     => 'Gemini',
			'claude'     => 'Claude',
			'google_aio' => 'Google AI Overviews',
			'aio'        => 'Google AI Overviews',
			'copilot'    => 'Copilot',
		);
		$k = strtolower( (string) $engine );
		return isset( $map[ $k ] ) ? $map[ $k ] : ucfirst( str_replace( '_', ' ', (string) $engine ) );
	}

	/**
	 * Change between the latest score and the one before it.
	 *
	 * @param array $data Newest-first snapshots.
	 * @return float|null
	 */
	public static function delta( array $data ) {
		if ( count( $data ) < 2 || ! isset( $data[0]['seenrate'], $data[1]['seenrate'] ) ) {
			return null;
		}
		return (float) $data[0]['seenrate'] - (float) $data[1]['seenrate'];
	}

	// -------------------------------------------------------------- rendering

	/**
	 * Dashboard widget (markup in admin/dashboard-widget.php).
	 */
	public static function render_widget() {
		$snap = self::snapshots();
		require FRONTPAGELY_PLUGIN_DIR . 'admin/dashboard-widget.php';
	}

	/**
	 * Full "Frontpagely" admin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'frontpagely' ) );
		}

		$force = isset( $_GET['frontpagely_refresh'] ) && check_admin_referer( 'frontpagely_refresh_metrics' );
		if ( $force ) {
			delete_transient( self::CACHE_KEY );
		}
		$snap        = self::snapshots( $force );
		$refresh_url = wp_nonce_url( add_query_arg( array( 'page' => FRONTPAGELY_Settings::MENU_SLUG, 'frontpagely_refresh' => 1 ), admin_url( 'admin.php' ) ), 'frontpagely_refresh_metrics' );

		require FRONTPAGELY_PLUGIN_DIR . 'admin/seenrate-page.php';
	}
}
