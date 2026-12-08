<?php
/**
 * The eleven site checks.
 *
 * Every check starts from this site's own address (home_url / site_url), and redirects are
 * followed only while they stay on it. Apart from the WordPress.org checksum lookup (the core
 * file check), nothing is sent anywhere else, except to weio.ai by the optional outside-in
 * check when the admin opted in.
 *
 * @package WeioSiteCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs the checks within a time budget.
 */
class Weio_SC_Checks {

	/** User agent for normal fetches of the site's own pages. */
	const UA = 'Mozilla/5.0 (compatible; WeioSiteCheck/1.0; +https://weio.ai)';

	/** Googlebot user agent, used to compare what search engines are shown. */
	const UA_GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

	/** A regular desktop browser user agent, used to confirm a suspected difference. */
	const UA_BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0.0.0 Safari/537.36';

	/** File extensions that a web server may execute as PHP. */
	const PHP_EXT = '/\.(?:php\d?|phtml|pht|phar)$/i';

	/**
	 * Context: 'manual' or 'cron'.
	 *
	 * @var string
	 */
	private $context;

	/**
	 * Whether the admin opted in to the outside-in check.
	 *
	 * @var bool
	 */
	private $outside;

	/**
	 * Optional Weio API key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Start time (microtime).
	 *
	 * @var float
	 */
	private $start;

	/**
	 * Time after which no new network request starts.
	 *
	 * @var float
	 */
	private $deadline;

	/**
	 * Parsed home URL parts.
	 *
	 * @var array
	 */
	private $home;

	/**
	 * Cached homepage fetch.
	 *
	 * @var array|null
	 */
	private $homepage = null;

	/**
	 * Constructor.
	 *
	 * @param string $context 'manual' or 'cron'.
	 * @param bool   $outside Outside-in check opt-in.
	 * @param string $api_key Optional API key.
	 */
	public function __construct( $context, $outside, $api_key ) {
		$this->context = ( 'cron' === $context ) ? 'cron' : 'manual';
		$this->outside = (bool) $outside;
		$this->api_key = (string) $api_key;
		$this->start   = microtime( true );

		$budget = ( 'cron' === $this->context ) ? 120 : 25;
		$max    = (int) ini_get( 'max_execution_time' );
		if ( $max > 0 ) {
			$budget = min( $budget, max( 10, $max - 5 ) );
		}
		$this->deadline = $this->start + $budget;

		$parts      = wp_parse_url( home_url( '/' ) );
		$this->home = array(
			'scheme' => isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'http',
			'host'   => isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '',
			'port'   => isset( $parts['port'] ) ? (int) $parts['port'] : 0,
		);
	}

	/**
	 * Seconds since the run started.
	 *
	 * @return float
	 */
	public function elapsed() {
		return round( microtime( true ) - $this->start, 1 );
	}

	/**
	 * Seconds left in the time budget.
	 *
	 * @return float
	 */
	private function remaining() {
		return $this->deadline - microtime( true );
	}

	/**
	 * Titles and explanations of all checks, in display order.
	 *
	 * @return array<string,array{title:string,why:string}>
	 */
	public static function definitions() {
		return array(
			'https_settings'  => array(
				'title' => __( 'HTTPS in WordPress settings', 'weio-site-check' ),
				'why'   => __( 'If the WordPress addresses start with http://, browsers label your pages "Not secure" and logins and form entries travel unencrypted.', 'weio-site-check' ),
			),
			'http_redirect'   => array(
				'title' => __( 'Redirect from http:// to https://', 'weio-site-check' ),
				'why'   => __( 'Old links, bookmarks and people typing your address arrive on http://. A permanent (301) redirect sends them, and search engines, to the secure version.', 'weio-site-check' ),
			),
			'ssl_certificate' => array(
				'title' => __( 'SSL certificate', 'weio-site-check' ),
				'why'   => __( 'An expired certificate, or one issued for a different name, makes browsers show a full-page "Your connection is not private" warning that most visitors will not click past.', 'weio-site-check' ),
			),
			'outside_ssl'     => array(
				'title' => __( 'Outside-in HTTPS check (optional, uses weio.ai)', 'weio-site-check' ),
				'why'   => __( 'This optional check asks the Weio service to load your domain and its www twin from the public internet, the way a visitor would. It also tests the www version of your address, which the local checks do not, and it classifies what a visitor sees, such as a "Not secure" label. Its view can differ from your server\'s when your host resolves your own domain to itself or blocks the site from loading itself.', 'weio-site-check' ),
			),
			'mixed_content'   => array(
				'title' => __( 'Mixed content', 'weio-site-check' ),
				'why'   => __( 'Scripts, styles or frames loaded over http:// on an https page are blocked by browsers and can break the layout or features. Images and media over http:// cost you the padlock.', 'weio-site-check' ),
			),
			'core_integrity'  => array(
				'title' => __( 'WordPress core files', 'weio-site-check' ),
				'why'   => __( 'Attackers often hide code by editing core files or adding PHP files among them. Comparing every core file with the official checksums from WordPress.org shows what changed.', 'weio-site-check' ),
			),
			'uploads_php'     => array(
				'title' => __( 'PHP files in the uploads folder', 'weio-site-check' ),
				'why'   => __( 'The uploads folder is meant for images and documents. A PHP file there is a common sign of a backdoor, although a few plugins create harmless helper files.', 'weio-site-check' ),
			),
			'seo_spam'        => array(
				'title' => __( 'Spam and cloaking signs', 'weio-site-check' ),
				'why'   => __( 'A common hack injects casino, pharmacy or other spam text, links and pages into a site, often hidden from visitors and shown only to search engines. That can get the site flagged or dropped from search results.', 'weio-site-check' ),
			),
			'admin_users'     => array(
				'title' => __( 'New administrator accounts', 'weio-site-check' ),
				'why'   => __( 'An administrator account you did not create is one of the clearest signs that someone else has access to your site.', 'weio-site-check' ),
			),
			'woocommerce'     => array(
				'title' => __( 'WooCommerce store pages', 'weio-site-check' ),
				'why'   => __( 'If the cart or checkout page is missing, unpublished or broken, or no payment method is enabled, customers cannot buy.', 'weio-site-check' ),
			),
			'response_time'   => array(
				'title' => __( 'Homepage response time and size', 'weio-site-check' ),
				'why'   => __( 'Slow or heavy pages lose visitors, especially on phones, and page speed is one of the signals search engines use.', 'weio-site-check' ),
			),
		);
	}

	/**
	 * Run all checks.
	 *
	 * @return array<string,array> Results keyed by check id, in display order.
	 */
	public function run_all() {
		// Execution order: quick local checks first, the optional remote check last.
		$order   = array( 'https_settings', 'http_redirect', 'ssl_certificate', 'response_time', 'mixed_content', 'admin_users', 'uploads_php', 'core_integrity', 'woocommerce', 'seo_spam', 'outside_ssl' );
		$results = array();
		foreach ( $order as $id ) {
			try {
				$results[ $id ] = call_user_func( array( $this, 'check_' . $id ) );
			} catch ( Throwable $e ) {
				$results[ $id ] = $this->result(
					'skipped',
					/* translators: %s: error message. */
					sprintf( __( 'This check stopped with an error: %s', 'weio-site-check' ), $e->getMessage() )
				);
			}
		}
		$out = array();
		foreach ( self::definitions() as $id => $def ) {
			$out[ $id ] = array_merge(
				array(
					'id'    => $id,
					'title' => $def['title'],
					'why'   => $def['why'],
				),
				$results[ $id ]
			);
		}
		return $out;
	}

	/**
	 * Build one result.
	 *
	 * @param string $status  pass, warning, problem or skipped.
	 * @param string $finding Plain-English finding.
	 * @param string $fix     How to fix it yourself.
	 * @param array  $details Extra lines (file names, URLs, dates).
	 * @param string $service Key of the matching Weio fix service, if any.
	 * @param array  $links   Extra links: list of array{label:string,url:string}.
	 * @return array
	 */
	private function result( $status, $finding, $fix = '', $details = array(), $service = '', $links = array() ) {
		return array(
			'status'  => $status,
			'finding' => $finding,
			'fix'     => $fix,
			'details' => array_values( array_map( 'strval', $details ) ),
			'service' => $service,
			'links'   => $links,
		);
	}

	/**
	 * GET a URL on this site within the time budget.
	 *
	 * Redirects are not left to WordPress, which would follow them to any public host. They are
	 * followed here, up to 'redirection' hops (default 3), and only while they stay on this
	 * site's own host (or its www / bare twin; with the Googlebot user agent only the exact host).
	 * A redirect anywhere else is not fetched: the 3xx response is returned with an extra
	 * 'weio_sc_offsite' key holding the target URL.
	 *
	 * @param string $url  URL.
	 * @param array  $args Request arguments.
	 * @param int    $want Preferred timeout in seconds.
	 * @return array|WP_Error Response with an extra 'weio_sc_time' key (seconds, all hops).
	 */
	private function get( $url, $args = array(), $want = 6 ) {
		$args = wp_parse_args(
			$args,
			array(
				'redirection'         => 3,
				'user-agent'          => self::UA,
				'limit_response_size' => 3 * MB_IN_BYTES,
				'headers'             => array(),
			)
		);
		$hops                = max( 0, (int) $args['redirection'] );
		$args['redirection'] = 0;
		$exact               = ( self::UA_GOOGLEBOT === $args['user-agent'] );
		$total               = 0.0;
		for ( $hop = 0; ; $hop++ ) {
			$left = $this->remaining();
			if ( $left < 3 ) {
				return new WP_Error( 'weio_sc_time', __( 'skipped to keep the check within its time limit', 'weio-site-check' ) );
			}
			$args['timeout'] = min( $want, (int) floor( $left - 1 ) );
			$t               = microtime( true );
			$response        = wp_safe_remote_get( $url, $args );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$total                   += microtime( true ) - $t;
			$response['weio_sc_time'] = $total;
			$code                     = (int) wp_remote_retrieve_response_code( $response );
			if ( $code < 300 || $code >= 400 || ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
				return $response;
			}
			$location = $this->location( $response, $url );
			if ( '' === $location || $hop >= $hops ) {
				return $response;
			}
			if ( ! $this->is_own_url( $location, $exact ) ) {
				$response['weio_sc_offsite'] = $location;
				return $response;
			}
			$url = $location;
		}
	}

	/**
	 * Whether a URL is on this site's own host (http or https), so it may be fetched.
	 *
	 * @param string $url   Absolute URL.
	 * @param bool   $exact Require the exact home host (no www / bare twin).
	 * @return bool
	 */
	private function is_own_url( $url, $exact = false ) {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) {
			return false;
		}
		return $exact ? ( $host === $this->home['host'] ) : Weio_SC_Spam::is_own_host( $host, $this->home['host'] );
	}

	/**
	 * Home URL with the given scheme and the site's host and port.
	 *
	 * @param string $scheme Scheme.
	 * @return string
	 */
	private function home_url_with( $scheme ) {
		$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return $scheme . '://' . $this->home['host'] . ( $this->home['port'] ? ':' . $this->home['port'] : '' ) . ( is_string( $path ) && '' !== $path ? $path : '/' );
	}

	/**
	 * Fetch the homepage once (shared by the mixed content, speed and spam checks).
	 *
	 * @return array{ok:bool,error:string,code:int,body:string,time:float,size:int,truncated:bool,offsite:string}
	 */
	private function homepage() {
		if ( null !== $this->homepage ) {
			return $this->homepage;
		}
		$response = $this->get( home_url( '/' ), array(), 8 );
		if ( is_wp_error( $response ) ) {
			$this->homepage = array(
				'ok'        => false,
				'error'     => $response->get_error_message(),
				'code'      => 0,
				'body'      => '',
				'time'      => 0.0,
				'size'      => 0,
				'truncated' => false,
				'offsite'   => '',
			);
			return $this->homepage;
		}
		$body           = (string) wp_remote_retrieve_body( $response );
		$code           = (int) wp_remote_retrieve_response_code( $response );
		$this->homepage = array(
			'ok'        => ( $code >= 200 && $code < 300 ),
			/* translators: %d: HTTP status code. */
			'error'     => sprintf( __( 'the server answered with HTTP status %d', 'weio-site-check' ), $code ),
			'code'      => $code,
			'body'      => $body,
			'time'      => (float) $response['weio_sc_time'],
			'size'      => strlen( $body ),
			'truncated' => strlen( $body ) >= 3 * MB_IN_BYTES,
			'offsite'   => $this->offsite_host( $response ),
		);
		return $this->homepage;
	}

	/**
	 * Standard sentence for a homepage that could not be loaded.
	 *
	 * @return string
	 */
	private function homepage_error() {
		$page = $this->homepage();
		if ( '' !== $page['offsite'] ) {
			return sprintf(
				/* translators: %s: host name. */
				__( 'Your homepage redirects to another site (%s). This plugin only loads your own site, so it did not follow the redirect and this check was skipped.', 'weio-site-check' ),
				$page['offsite']
			);
		}
		return sprintf(
			/* translators: %s: reason, for example an error message. */
			__( 'Your server could not load its own homepage (%s). Some hosts block a site from loading itself; this check was skipped.', 'weio-site-check' ),
			$page['error']
		);
	}

	/**
	 * 1. Home and site addresses use https.
	 *
	 * @return array
	 */
	private function check_https_settings() {
		$home    = (string) get_option( 'home' );
		$siteurl = (string) get_option( 'siteurl' );
		$home_s  = ( 'https' === wp_parse_url( $home, PHP_URL_SCHEME ) );
		$site_s  = ( 'https' === wp_parse_url( $siteurl, PHP_URL_SCHEME ) );
		$details = array(
			/* translators: %s: URL. */
			sprintf( __( 'Site Address (URL): %s', 'weio-site-check' ), $home ),
			/* translators: %s: URL. */
			sprintf( __( 'WordPress Address (URL): %s', 'weio-site-check' ), $siteurl ),
		);
		$fix     = __( 'First make sure your site opens with https:// and a valid certificate (most hosts offer a free Let\'s Encrypt certificate in their control panel). Then back up the site, change both addresses in Settings > General to start with https://, and update old http:// links in your content with a search-and-replace plugin.', 'weio-site-check' );

		if ( $home_s && $site_s ) {
			return $this->result( 'pass', __( 'Both WordPress addresses use https://.', 'weio-site-check' ), '', $details );
		}
		if ( ! $home_s && ! $site_s ) {
			return $this->result( 'problem', __( 'Your site address uses http://, so browsers show "Not secure" next to it.', 'weio-site-check' ), $fix, $details, 'https' );
		}
		return $this->result( 'problem', __( 'One WordPress address uses https:// and the other uses http://. This mismatch can cause redirect loops, login problems and mixed content.', 'weio-site-check' ), $fix, $details, 'https' );
	}

	/**
	 * 2. http:// redirects permanently to https://.
	 *
	 * @return array
	 */
	private function check_http_redirect() {
		if ( 'https' !== $this->home['scheme'] ) {
			return $this->result( 'skipped', __( 'Your site does not use https:// yet (see the first check), so there is nothing to redirect to.', 'weio-site-check' ) );
		}
		if ( $this->home['port'] ) {
			return $this->result( 'skipped', __( 'Your site address uses a non-standard port, so the plain http:// version cannot be tested.', 'weio-site-check' ) );
		}
		$url      = $this->home_url_with( 'http' );
		$response = $this->get( $url, array( 'redirection' => 0 ), 6 );
		if ( is_wp_error( $response ) ) {
			return $this->result(
				'skipped',
				/* translators: 1: URL, 2: error message. */
				sprintf( __( 'Your server could not load %1$s (%2$s). Some hosts block a site from loading itself. Open that address in a browser to confirm it switches to https://.', 'weio-site-check' ), $url, $response->get_error_message() )
			);
		}
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$location = $this->location( $response, $url );
		$details  = array(
			/* translators: 1: URL, 2: HTTP status code. */
			sprintf( __( '%1$s answered with HTTP status %2$d', 'weio-site-check' ), $url, $code ),
		);
		if ( '' !== $location ) {
			/* translators: %s: URL. */
			$details[] = sprintf( __( 'Redirects to: %s', 'weio-site-check' ), $location );
		}
		$fix_perm = __( 'Ask your host to turn on a permanent (301) http-to-https redirect, or enable "Force HTTPS" in your hosting control panel. On Apache hosts it can be added to the .htaccess file.', 'weio-site-check' );

		if ( $code >= 300 && $code < 400 ) {
			$to_https = ( 0 === stripos( $location, 'https://' ) );
			if ( ! $to_https ) {
				return $this->result( 'warning', __( 'The http:// address redirects, but not straight to https://. Visitors may still pass through an insecure page first.', 'weio-site-check' ), $fix_perm, $details, 'https' );
			}
			if ( 301 === $code || 308 === $code ) {
				return $this->result( 'pass', __( 'http:// permanently redirects to https://.', 'weio-site-check' ), '', $details );
			}
			return $this->result( 'warning', __( 'http:// redirects to https://, but with a temporary redirect. Search engines may keep the http:// address in their results.', 'weio-site-check' ), __( 'Change the redirect type from 302/307 to 301 (permanent) in your host\'s redirect settings or .htaccess file.', 'weio-site-check' ), $details, 'https' );
		}
		if ( $code >= 200 && $code < 300 ) {
			return $this->result( 'problem', __( 'The http:// address shows your site without switching to https://. Visitors who type your address or follow old links see "Not secure".', 'weio-site-check' ), $fix_perm, $details, 'https' );
		}
		/* translators: %d: HTTP status code. */
		return $this->result( 'warning', sprintf( __( 'The http:// address answered with an unexpected HTTP status (%d).', 'weio-site-check' ), $code ), $fix_perm, $details, 'https' );
	}

	/**
	 * Location header of a response, made absolute.
	 *
	 * @param array  $response Response.
	 * @param string $base     URL that was requested (defaults to the home URL).
	 * @return string
	 */
	private function location( $response, $base = '' ) {
		$location = wp_remote_retrieve_header( $response, 'location' );
		if ( is_array( $location ) ) {
			$location = reset( $location );
		}
		$location = trim( (string) $location );
		if ( '' === $location || preg_match( '#^[a-z][a-z0-9+.-]*:#i', $location ) ) {
			return $location;
		}
		if ( '' === $base ) {
			$base = $this->home_url_with( $this->home['scheme'] );
		}
		if ( 0 === strpos( $location, '//' ) ) {
			return strtolower( (string) wp_parse_url( $base, PHP_URL_SCHEME ) ) . ':' . $location;
		}
		return WP_Http::make_absolute_url( $location, $base );
	}

	/**
	 * Host of the off-site redirect target of a response, or '' when there is none.
	 *
	 * @param array|WP_Error $response Response from get().
	 * @return string
	 */
	private function offsite_host( $response ) {
		if ( is_wp_error( $response ) || empty( $response['weio_sc_offsite'] ) ) {
			return '';
		}
		$host = wp_parse_url( $response['weio_sc_offsite'], PHP_URL_HOST );
		return is_string( $host ) && '' !== $host ? strtolower( $host ) : (string) $response['weio_sc_offsite'];
	}

	/**
	 * 3. Certificate expiry, name match and trust, as served on port 443 to a connection from this server.
	 *
	 * @return array
	 */
	private function check_ssl_certificate() {
		if ( ! function_exists( 'openssl_x509_parse' ) || ! function_exists( 'stream_socket_client' ) ) {
			return $this->result( 'skipped', __( 'The PHP OpenSSL extension is not available on this server, so the certificate cannot be read. The outside-in check can test it instead.', 'weio-site-check' ) );
		}
		$host  = $this->home['host'];
		$https = ( 'https' === $this->home['scheme'] );
		if ( '' === $host || filter_var( $host, FILTER_VALIDATE_IP ) || 'localhost' === $host ) {
			return $this->result( 'skipped', __( 'Your site address is an IP address or localhost. Certificates are issued for domain names, so there is nothing to check.', 'weio-site-check' ) );
		}
		if ( ! $https && $this->home['port'] ) {
			return $this->result( 'skipped', __( 'Your site does not use https:// and runs on a non-standard port, so there is no certificate to check.', 'weio-site-check' ) );
		}
		$port = ( $https && $this->home['port'] ) ? $this->home['port'] : 443;

		$trusted = $this->tls_probe( $host, $port, true );
		$probe   = $trusted['cert'] ? $trusted : $this->tls_probe( $host, $port, false );
		if ( ! $probe['cert'] ) {
			if ( ! $https ) {
				return $this->result( 'skipped', __( 'Your site does not use https:// and no certificate answered on port 443.', 'weio-site-check' ), __( 'Ask your host to install a free SSL certificate (for example Let\'s Encrypt), then switch your site to https://.', 'weio-site-check' ), array(), 'https' );
			}
			return $this->result(
				'problem',
				/* translators: 1: host:port, 2: error message. */
				sprintf( __( 'Could not open a secure connection to %1$s (%2$s).', 'weio-site-check' ), $host . ':' . $port, $probe['error'] ),
				__( 'Ask your host to check that an SSL certificate is installed for this domain and that port 443 is open.', 'weio-site-check' ),
				array(),
				'https'
			);
		}

		$cert    = $probe['cert'];
		$expires = isset( $cert['validTo_time_t'] ) ? (int) $cert['validTo_time_t'] : 0;
		$days    = (int) floor( ( $expires - time() ) / DAY_IN_SECONDS );
		$names   = $this->cert_names( $cert );
		$matches = $this->name_matches( $host, $names );
		$issuer  = '';
		if ( isset( $cert['issuer']['O'] ) ) {
			$issuer = is_array( $cert['issuer']['O'] ) ? implode( ', ', $cert['issuer']['O'] ) : $cert['issuer']['O'];
		} elseif ( isset( $cert['issuer']['CN'] ) ) {
			$issuer = is_array( $cert['issuer']['CN'] ) ? implode( ', ', $cert['issuer']['CN'] ) : $cert['issuer']['CN'];
		}
		$self_signed = isset( $cert['issuer'], $cert['subject'] ) && $cert['issuer'] === $cert['subject'];

		$details = array(
			/* translators: %s: list of domain names. */
			sprintf( __( 'Issued for: %s', 'weio-site-check' ), implode( ', ', array_slice( $names, 0, 6 ) ) . ( count( $names ) > 6 ? ' ...' : '' ) ),
			/* translators: %s: certificate authority name. */
			sprintf( __( 'Issued by: %s', 'weio-site-check' ), '' !== $issuer ? $issuer : __( 'unknown', 'weio-site-check' ) ),
			/* translators: %s: date. */
			sprintf( __( 'Expires: %s', 'weio-site-check' ), $expires ? wp_date( get_option( 'date_format' ), $expires ) : __( 'unknown', 'weio-site-check' ) ),
		);
		$renew = __( 'Renew the certificate in your hosting control panel or ask your host to. Free Let\'s Encrypt certificates renew automatically every 60 to 90 days when auto-renewal works; if it failed, the host can usually re-issue it in minutes.', 'weio-site-check' );

		if ( $expires && $days < 0 ) {
			/* translators: %d: number of days. */
			return $this->result( 'problem', sprintf( _n( 'The certificate expired %d day ago. Visitors see a full-page security warning.', 'The certificate expired %d days ago. Visitors see a full-page security warning.', -$days, 'weio-site-check' ), -$days ), $renew, $details, 'https' );
		}
		if ( ! $matches ) {
			return $this->result(
				'problem',
				/* translators: %s: domain name. */
				sprintf( __( 'The certificate is not issued for %s, so browsers show a full-page security warning.', 'weio-site-check' ), $host ),
				__( 'Ask your host to issue a certificate that covers both your domain and its www version. If you use a CDN or proxy, check its SSL settings for this domain.', 'weio-site-check' ),
				$details,
				'https'
			);
		}
		if ( ! $trusted['cert'] ) {
			$finding = $self_signed
				? __( 'The certificate is self-signed, so browsers do not trust it and show a full-page security warning.', 'weio-site-check' )
				: __( 'The certificate is not trusted: it may be missing its intermediate certificate (incomplete chain) or come from an unknown authority. Some browsers and phones will show a security warning.', 'weio-site-check' );
			return $this->result( 'problem', $finding, __( 'Ask your host to install a certificate from a public authority such as Let\'s Encrypt, including the full certificate chain.', 'weio-site-check' ), $details, 'https' );
		}
		if ( $days < 14 ) {
			/* translators: %d: number of days. */
			return $this->result( 'problem', sprintf( _n( 'The certificate expires in %d day.', 'The certificate expires in %d days.', $days, 'weio-site-check' ), $days ), $renew, $details, 'https' );
		}
		if ( $days < 30 ) {
			/* translators: %d: number of days. */
			return $this->result( 'warning', sprintf( __( 'The certificate expires in %d days. If it renews automatically, this will clear on its own in the next week or two.', 'weio-site-check' ), $days ), $renew, $details, 'https' );
		}
		$finding = sprintf(
			/* translators: %d: number of days. */
			__( 'The certificate is valid, trusted, matches your domain and has %d days left.', 'weio-site-check' ),
			$days
		);
		if ( ! $https ) {
			$finding .= ' ' . __( 'Your site is not using it yet: see the first check.', 'weio-site-check' );
		}
		return $this->result( 'pass', $finding, '', $details );
	}

	/**
	 * Open a TLS connection and capture the peer certificate.
	 *
	 * @param string $host   Host name.
	 * @param int    $port   Port.
	 * @param bool   $verify Verify the chain and name against WordPress's CA bundle.
	 * @return array{cert:array|null,error:string}
	 */
	private function tls_probe( $host, $port, $verify ) {
		$left = $this->remaining();
		if ( $left < 3 ) {
			return array(
				'cert'  => null,
				'error' => __( 'skipped to keep the check within its time limit', 'weio-site-check' ),
			);
		}
		$options = array(
			'capture_peer_cert' => true,
			'verify_peer'       => $verify,
			'verify_peer_name'  => $verify,
			'allow_self_signed' => ! $verify,
			'peer_name'         => $host,
			'SNI_enabled'       => true,
		);
		$bundle = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
		if ( $verify && is_readable( $bundle ) ) {
			$options['cafile'] = $bundle;
		}
		$context = stream_context_create( array( 'ssl' => $options ) );
		$errno   = 0;
		$errstr  = '';
		// Connection warnings are expected for broken certificates; they are reported in the result instead.
		set_error_handler( array( __CLASS__, 'ignore_error' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Temporarily silences expected TLS handshake warnings; restored right after.
		$stream = stream_socket_client( 'ssl://' . $host . ':' . (int) $port, $errno, $errstr, min( 6, max( 1, (int) floor( $left - 1 ) ) ), STREAM_CLIENT_CONNECT, $context );
		restore_error_handler();
		if ( ! $stream ) {
			return array(
				'cert'  => null,
				'error' => '' !== $errstr ? $errstr : __( 'connection failed', 'weio-site-check' ),
			);
		}
		$params = stream_context_get_params( $stream );
		stream_socket_shutdown( $stream, STREAM_SHUT_RDWR );
		$cert = null;
		if ( isset( $params['options']['ssl']['peer_certificate'] ) ) {
			$parsed = openssl_x509_parse( $params['options']['ssl']['peer_certificate'] );
			$cert   = is_array( $parsed ) ? $parsed : null;
		}
		return array(
			'cert'  => $cert,
			'error' => $cert ? '' : __( 'no certificate received', 'weio-site-check' ),
		);
	}

	/**
	 * Error handler that swallows a warning (used only around the TLS handshake).
	 *
	 * @return bool
	 */
	public static function ignore_error() {
		return true;
	}

	/**
	 * DNS names a certificate covers.
	 *
	 * @param array $cert Parsed certificate.
	 * @return string[]
	 */
	private function cert_names( $cert ) {
		$names = array();
		if ( ! empty( $cert['extensions']['subjectAltName'] ) ) {
			foreach ( explode( ',', $cert['extensions']['subjectAltName'] ) as $entry ) {
				$entry = trim( $entry );
				if ( 0 === stripos( $entry, 'DNS:' ) ) {
					$names[] = strtolower( trim( substr( $entry, 4 ) ) );
				}
			}
		}
		if ( ! $names && ! empty( $cert['subject']['CN'] ) && is_string( $cert['subject']['CN'] ) ) {
			$names[] = strtolower( $cert['subject']['CN'] );
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Whether a host matches one of the certificate names (wildcards cover one label).
	 *
	 * @param string   $host  Host.
	 * @param string[] $names Certificate names.
	 * @return bool
	 */
	private function name_matches( $host, $names ) {
		$host = strtolower( rtrim( $host, '.' ) );
		foreach ( $names as $name ) {
			if ( $name === $host ) {
				return true;
			}
			if ( 0 === strpos( $name, '*.' ) ) {
				$suffix = substr( $name, 1 );
				$dot    = strpos( $host, '.' );
				if ( false !== $dot && substr( $host, $dot ) === $suffix ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * 4. Optional outside-in HTTPS check through the Weio API.
	 *
	 * @return array
	 */
	private function check_outside_ssl() {
		$buy_url = Weio_SC_Plugin::utm( 'https://weio.ai/services/site-check-api.html', 'site-check-api' );
		if ( ! $this->outside ) {
			return $this->result( 'skipped', __( 'Off. Turn on "Outside-in HTTPS check" in the settings below to have weio.ai test your domain from the public internet. Only your domain name is sent, and only when you run the checks.', 'weio-site-check' ) );
		}
		$host = $this->home['host'];
		if ( preg_match( '/[^\x20-\x7e]/', $host ) && function_exists( 'idn_to_ascii' ) ) {
			$ascii = idn_to_ascii( $host, 0, defined( 'INTL_IDNA_VARIANT_UTS46' ) ? INTL_IDNA_VARIANT_UTS46 : 0 );
			$host  = is_string( $ascii ) ? strtolower( $ascii ) : $host;
		}
		if ( $this->home['port'] || ! preg_match( '/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host ) ) {
			return $this->result(
				'skipped',
				/* translators: %s: site host. */
				sprintf( __( 'Your site address (%s) is not a public domain name on the standard ports, so it cannot be tested from outside. Nothing was sent.', 'weio-site-check' ), $this->home['host'] )
			);
		}

		$keyed   = ( '' !== $this->api_key );
		$cached  = get_transient( Weio_SC_Plugin::OUTSIDE_CACHE );
		$max_age = ( 'cron' === $this->context ) ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS;
		$data    = null;
		$note    = '';
		if ( is_array( $cached ) && isset( $cached['host'], $cached['time'], $cached['data'] ) && $cached['host'] === $host && ( time() - (int) $cached['time'] ) < $max_age ) {
			$data = $cached['data'];
			/* translators: %s: time difference, for example "20 mins". */
			$note = sprintf( __( 'Result from %s ago, reused to save checks (results are kept for up to an hour for manual runs).', 'weio-site-check' ), human_time_diff( (int) $cached['time'] ) );
		}

		if ( null === $data ) {
			$timeout = (int) floor( min( ( 'cron' === $this->context ) ? 60 : 20, $this->remaining() - 1 ) );
			if ( $timeout < 8 ) {
				return $this->result( 'skipped', __( 'Not enough time was left in this run for the outside check, so nothing was sent. Run the checks again.', 'weio-site-check' ) );
			}
			$headers = array( 'Accept' => 'application/json' );
			if ( $keyed ) {
				$headers['Authorization'] = 'Bearer ' . $this->api_key;
			}
			$response = wp_safe_remote_get(
				add_query_arg( 'd', rawurlencode( $host ), Weio_SC_Plugin::API_URL ),
				array(
					'timeout'             => $timeout,
					'redirection'         => 0,
					'user-agent'          => 'WeioSiteCheck/' . WEIO_SC_VERSION . ' (WordPress plugin)',
					'headers'             => $headers,
					'limit_response_size' => 65536,
				)
			);
			if ( is_wp_error( $response ) ) {
				return $this->result(
					'skipped',
					/* translators: %s: error message. */
					sprintf( __( 'Could not reach weio.ai (%s). The service may be busy or your host may block outgoing requests. Try again later.', 'weio-site-check' ), $response->get_error_message() )
				);
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( 200 === $code && is_array( $json ) && ! empty( $json['ok'] ) && isset( $json['results'] ) && is_array( $json['results'] ) ) {
				$data = $json;
				set_transient(
					Weio_SC_Plugin::OUTSIDE_CACHE,
					array(
						'host' => $host,
						'time' => time(),
						'data' => $data,
					),
					12 * HOUR_IN_SECONDS
				);
			} else {
				return $this->outside_error( $code, is_array( $json ) ? $json : array(), $keyed, $buy_url );
			}
		}

		return $this->outside_interpret( $data, $note, $keyed, $buy_url, $host );
	}

	/**
	 * Explain an unsuccessful answer from the Weio API.
	 *
	 * @param int    $code    HTTP status.
	 * @param array  $json    Decoded body.
	 * @param bool   $keyed   Whether an API key was sent.
	 * @param string $buy_url API key page.
	 * @return array
	 */
	private function outside_error( $code, $json, $keyed, $buy_url ) {
		$message = ( isset( $json['error'] ) && is_string( $json['error'] ) ) ? substr( sanitize_text_field( $json['error'] ), 0, 200 ) : '';
		$details = array();
		if ( '' !== $message ) {
			/* translators: %s: message text from the service. */
			$details[] = sprintf( __( 'Message from weio.ai: %s', 'weio-site-check' ), $message );
		}
		$key_link = array(
			array(
				'label' => __( 'About Weio API keys ($9 for 1,000 checks, valid 12 months)', 'weio-site-check' ),
				'url'   => $buy_url,
			),
		);
		if ( 503 === $code && isset( $json['buy'] ) ) {
			return $this->result(
				'skipped',
				__( 'The free outside check has reached its daily limit. Without a key it runs on a small shared allowance per server address plus a daily pool shared by everyone using it for free, and that has been used up for today. Nothing is wrong with your site.', 'weio-site-check' ),
				__( 'Run the checks again tomorrow. If you want to run it more often, you can add a Weio API key in the settings below: a key costs $9 for 1,000 checks, is valid for 12 months and is not subject to the shared free limit. All other checks keep working without a key.', 'weio-site-check' ),
				$details,
				'',
				$key_link
			);
		}
		if ( 503 === $code || 429 === $code ) {
			return $this->result( 'skipped', __( 'The Weio service is busy or too many checks came from your server in the last minute. Try again in a minute.', 'weio-site-check' ), '', $details );
		}
		if ( 401 === $code && $keyed ) {
			return $this->result( 'skipped', __( 'The saved API key was not accepted (it may be mistyped or revoked).', 'weio-site-check' ), __( 'Check the key in the settings below, or remove it to use the free shared limit. For a lost or revoked key, email sales@weio.ai.', 'weio-site-check' ), $details, '', $key_link );
		}
		if ( 402 === $code && $keyed ) {
			return $this->result( 'skipped', __( 'The saved API key has expired or has no checks left.', 'weio-site-check' ), __( 'Remove the key in the settings below to go back to the free shared limit, or get a new key.', 'weio-site-check' ), $details, '', $key_link );
		}
		if ( 400 === $code ) {
			return $this->result( 'skipped', __( 'weio.ai could not use your site address, so it was not checked.', 'weio-site-check' ), '', $details );
		}
		/* translators: %d: HTTP status code. */
		return $this->result( 'skipped', sprintf( __( 'weio.ai gave an unexpected answer (HTTP status %d). Try again later.', 'weio-site-check' ), $code ), '', $details );
	}

	/**
	 * Turn the Weio API answer into a result.
	 *
	 * @param array  $data      Decoded successful answer.
	 * @param string $note      Note about caching.
	 * @param bool   $keyed     Whether a key was used.
	 * @param string $buy_url   API key page.
	 * @param string $site_host The host that was checked (ASCII form).
	 * @return array
	 */
	private function outside_interpret( $data, $note, $keyed, $buy_url, $site_host ) {
		$rank    = array(
			'pass'    => 0,
			'warning' => 1,
			'problem' => 2,
		);
		$worst   = 'pass';
		$details = array();
		$labels  = array(
			'ok'           => __( 'visitors see no browser warning', 'weio-site-check' ),
			'interstitial' => __( 'visitors see a full-page "Your connection is not private" warning', 'weio-site-check' ),
			'not_secure'   => __( 'visitors see a "Not secure" label in the address bar', 'weio-site-check' ),
			'unknown'      => __( 'the check could not tell what visitors see', 'weio-site-check' ),
		);
		$findings  = array();
		$site_host = strtolower( (string) $site_host );
		foreach ( $data['results'] as $row ) {
			if ( ! is_array( $row ) || empty( $row['host'] ) || ! is_string( $row['host'] ) ) {
				continue;
			}
			$host    = sanitize_text_field( $row['host'] );
			$cause   = isset( $row['cause'] ) ? sanitize_key( (string) $row['cause'] ) : 'unknown';
			$visible = isset( $row['visible'] ) ? sanitize_key( (string) $row['visible'] ) : 'unknown';
			$plain   = ( isset( $row['plain'] ) && is_string( $row['plain'] ) ) ? sanitize_text_field( $row['plain'] ) : '';
			$days    = ( isset( $row['expired_days'] ) && is_numeric( $row['expired_days'] ) ) ? -(int) $row['expired_days'] : null;

			// The API also tests www.<your host>. When that name does not exist (normal for subdomains such as
			// shop.example.com, and for sites that never use www), it is reported as a note, not a warning.
			$no_www = ( 'unreachable' === $cause && 0 !== strpos( $site_host, 'www.' ) && strtolower( $host ) === 'www.' . $site_host );

			$status = 'pass';
			if ( $no_www ) {
				$status = 'pass'; // Reported as a note below.
			} elseif ( 'interstitial' === $visible || in_array( $cause, array( 'expired', 'wrong_cert', 'self_signed', 'no_https' ), true ) ) {
				$status = 'problem';
			} elseif ( 'not_secure' === $visible || in_array( $cause, array( 'www_missing', 'platform', 'unreachable' ), true ) ) {
				$status = 'warning';
			}
			if ( null !== $days && 'ok' === $cause ) {
				if ( $days < 14 ) {
					$status = 'problem';
				} elseif ( $days < 30 && 'pass' === $status ) {
					$status = 'warning';
				}
			}
			if ( $rank[ $status ] > $rank[ $worst ] ) {
				$worst = $status;
			}

			if ( $no_www ) {
				$details[] = sprintf(
					/* translators: %s: host name. */
					__( '%s does not exist or does not answer. That is normal for a subdomain, or for a site that does not use a www address; nobody can reach your site there by mistake.', 'weio-site-check' ),
					$host
				);
				continue;
			}
			$line = sprintf(
				/* translators: 1: host name, 2: what visitors see, for example "visitors see no browser warning". */
				__( '%1$s: %2$s.', 'weio-site-check' ),
				$host,
				isset( $labels[ $visible ] ) ? $labels[ $visible ] : $labels['unknown']
			);
			if ( '' !== $plain ) {
				$line .= ' ' . $plain;
			}
			if ( null !== $days && 'ok' === $cause ) {
				/* translators: %d: number of days. */
				$line .= ' ' . sprintf( __( 'Certificate has %d days left.', 'weio-site-check' ), $days );
			}
			if ( ! empty( $row['provider'] ) && is_string( $row['provider'] ) ) {
				/* translators: %s: hosting provider name. */
				$line .= ' ' . sprintf( __( 'Host detected: %s.', 'weio-site-check' ), sanitize_text_field( $row['provider'] ) );
			}
			$details[] = $line;
			if ( 'pass' !== $status && '' !== $plain ) {
				$findings[] = $host . ': ' . $plain;
			}
		}
		if ( ! $details ) {
			return $this->result( 'skipped', __( 'weio.ai returned no results for your domain.', 'weio-site-check' ) );
		}
		if ( $keyed && isset( $data['credits_remaining'] ) && is_numeric( $data['credits_remaining'] ) ) {
			/* translators: %d: number of checks. */
			$details[] = sprintf( __( 'Checks left on your API key: %d', 'weio-site-check' ), (int) $data['credits_remaining'] );
		}
		if ( '' !== $note ) {
			$details[] = $note;
		}
		if ( 'pass' === $worst ) {
			return $this->result( 'pass', __( 'From the public internet, your address loads over https:// without browser warnings (and so does its www twin, where it exists).', 'weio-site-check' ), '', $details );
		}
		$finding = ( 'problem' === $worst )
			? __( 'From the public internet, visitors to at least one version of your address get a security warning or a certificate that is about to expire.', 'weio-site-check' )
			: __( 'From the public internet, one version of your address has an HTTPS issue worth fixing.', 'weio-site-check' );
		if ( $findings ) {
			$finding .= ' ' . implode( ' ', array_slice( $findings, 0, 2 ) );
		}
		return $this->result(
			$worst,
			$finding,
			__( 'Ask your host (or your CDN, if you use one) to issue a certificate that covers both your domain and its www version, and to redirect every version of the address to your main https:// address. If "platform" is mentioned, the certificate is controlled by your site builder and only they can fix it.', 'weio-site-check' ),
			$details,
			'https'
		);
	}

	/**
	 * 5. Mixed content on the homepage.
	 *
	 * @return array
	 */
	private function check_mixed_content() {
		if ( 'https' !== $this->home['scheme'] ) {
			return $this->result( 'skipped', __( 'Your site does not use https:// yet, so mixed content does not apply.', 'weio-site-check' ) );
		}
		$page = $this->homepage();
		if ( ! $page['ok'] ) {
			return $this->result( 'skipped', $this->homepage_error() );
		}
		$html    = preg_replace( '#<!--.*?-->#s', ' ', $page['body'] );
		$active  = array();
		$passive = array();
		if ( preg_match_all( '#<(script|img|iframe|link|source|video|audio|embed)\b([^>]*)>#i', (string) $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $tag ) {
				$name = strtolower( $tag[1] );
				$urls = array();
				if ( 'link' === $name ) {
					if ( ! preg_match( '/\bstylesheet\b/i', Weio_SC_Spam::attr( $tag[2], 'rel' ) ) ) {
						continue;
					}
					$urls[] = Weio_SC_Spam::attr( $tag[2], 'href' );
				} else {
					$urls[] = Weio_SC_Spam::attr( $tag[2], 'src' );
					if ( 'video' === $name ) {
						$urls[] = Weio_SC_Spam::attr( $tag[2], 'poster' );
					}
					$srcset = Weio_SC_Spam::attr( $tag[2], 'srcset' );
					if ( '' !== $srcset ) {
						foreach ( explode( ',', $srcset ) as $candidate ) {
							$bits   = preg_split( '/\s+/', trim( $candidate ) );
							$urls[] = $bits[0];
						}
					}
				}
				foreach ( $urls as $url ) {
					if ( 0 !== stripos( $url, 'http://' ) ) {
						continue;
					}
					$url = esc_url_raw( $url );
					if ( in_array( $name, array( 'script', 'iframe', 'link', 'embed' ), true ) ) {
						$active[ $url ] = $url;
					} else {
						$passive[ $url ] = $url;
					}
				}
			}
		}
		$details = array_slice( array_merge( array_values( $active ), array_values( $passive ) ), 0, 10 );
		$total   = count( $active ) + count( $passive );
		if ( $total > 10 ) {
			/* translators: %d: number of addresses. */
			$details[] = sprintf( __( '...and %d more.', 'weio-site-check' ), $total - 10 );
		}
		$fix = __( 'Change these addresses from http:// to https:// where they are set (theme or page builder settings, widgets, menus, post content). A search-and-replace plugin can update old http:// links in the database; back up first. Resources that do not exist on https:// should be removed or replaced.', 'weio-site-check' );
		if ( $active ) {
			/* translators: %d: number of addresses. */
			return $this->result( 'problem', sprintf( _n( 'Your homepage loads %d script, style or frame over http://. Browsers block it, which can break parts of the page.', 'Your homepage loads %d scripts, styles or frames over http://. Browsers block them, which can break parts of the page.', count( $active ), 'weio-site-check' ), count( $active ) ), $fix, $details, 'https' );
		}
		if ( $passive ) {
			/* translators: %d: number of addresses. */
			return $this->result( 'warning', sprintf( _n( 'Your homepage loads %d image or media file over http://, so browsers may not show the padlock.', 'Your homepage loads %d images or media files over http://, so browsers may not show the padlock.', count( $passive ), 'weio-site-check' ), count( $passive ) ), $fix, $details, 'https' );
		}
		return $this->result( 'pass', __( 'No http:// scripts, styles, frames, images or media were found in your homepage HTML. (Other pages, and files added later by JavaScript, are not checked.)', 'weio-site-check' ) );
	}

	/**
	 * 6. Core files against the official WordPress.org checksums.
	 *
	 * @return array
	 */
	private function check_core_integrity() {
		if ( $this->remaining() < 5 ) {
			return $this->result( 'skipped', __( 'Skipped to keep the run within its time limit. Run the checks again.', 'weio-site-check' ) );
		}
		$version = get_bloginfo( 'version' );
		$locale  = get_locale();
		$sums    = $this->core_checksums( $version, $locale );
		if ( is_array( $sums ) && ! $sums && 'en_US' !== $locale ) {
			// Only an empty answer is retried; a network error would just fail again.
			$sums = $this->core_checksums( $version, 'en_US' );
		}
		if ( ! is_array( $sums ) || ! $sums ) {
			return $this->result(
				'skipped',
				/* translators: %s: WordPress version. */
				sprintf( __( 'Could not get the official checksums for WordPress %s from api.wordpress.org. The service may be unreachable from your server, or this may be a development version. Try again later.', 'weio-site-check' ), $version ),
				'',
				is_wp_error( $sums ) ? array( $sums->get_error_message() ) : array()
			);
		}

		// Files that site owners often delete on purpose; their absence is harmless.
		$optional    = array( 'readme.html', 'license.txt', 'wp-config-sample.php', 'wp-admin/install.php', 'xmlrpc.php' );
		$modified    = array();
		$missing     = array();
		$suspicious  = array();
		$checked     = 0;
		$out_of_time = false;
		foreach ( $sums as $file => $md5 ) {
			if ( microtime( true ) > $this->deadline ) {
				$out_of_time = true;
				break;
			}
			$file = (string) $file;
			if ( 0 === strpos( $file, 'wp-content/' ) || false !== strpos( $file, '..' ) ) {
				continue;
			}
			++$checked;
			$path = ABSPATH . $file;
			if ( ! is_file( $path ) ) {
				if ( ! in_array( $file, $optional, true ) ) {
					$missing[] = $file;
				}
				continue;
			}
			$actual = md5_file( $path );
			$expect = is_array( $md5 ) ? $md5 : array( $md5 );
			if ( ! in_array( $actual, $expect, true ) ) {
				$modified[] = $file;
				if ( $this->looks_malicious( $path ) ) {
					$suspicious[] = $file;
				}
			}
		}

		// Unexpected PHP files among the core folders.
		$unexpected = array();
		$capped     = '';
		$base_len   = strlen( ABSPATH );
		if ( ! $out_of_time ) {
			foreach ( array( ABSPATH . 'wp-admin', ABSPATH . WPINC ) as $dir ) {
				foreach ( $this->walk( $dir, 20000, $capped, self::PHP_EXT ) as $path ) {
					$rel = str_replace( '\\', '/', substr( $path, $base_len ) );
					if ( ! isset( $sums[ $rel ] ) ) {
						$unexpected[] = $rel;
						if ( $this->looks_malicious( $path ) ) {
							$suspicious[] = $rel;
						}
					}
				}
				if ( '' !== $capped ) {
					break;
				}
			}
		}
		$out_of_time = $out_of_time || 'time' === $capped;

		$details = array();
		foreach ( array_slice( $modified, 0, 20 ) as $file ) {
			/* translators: %s: file path. */
			$details[] = sprintf( __( 'Modified: %s', 'weio-site-check' ), $file );
		}
		foreach ( array_slice( $missing, 0, 20 ) as $file ) {
			/* translators: %s: file path. */
			$details[] = sprintf( __( 'Missing: %s', 'weio-site-check' ), $file );
		}
		foreach ( array_slice( $unexpected, 0, 20 ) as $file ) {
			/* translators: %s: file path. */
			$details[] = sprintf( __( 'Not part of WordPress: %s', 'weio-site-check' ), $file );
		}
		foreach ( array_slice( array_unique( $suspicious ), 0, 20 ) as $file ) {
			/* translators: %s: file path. */
			$details[] = sprintf( __( 'Contains code patterns typical of malware: %s', 'weio-site-check' ), $file );
		}
		if ( $out_of_time ) {
			/* translators: %d: number of files. */
			$details[] = sprintf( __( 'The check stopped at the time limit after comparing %d core files; the rest, and the search for extra files, may be incomplete.', 'weio-site-check' ), $checked );
		} elseif ( 'count' === $capped ) {
			$details[] = __( 'The search for extra files stopped after 20,000 files in one of the folders wp-admin or wp-includes.', 'weio-site-check' );
		}
		$counts = sprintf(
			/* translators: 1: number of modified files, 2: number of missing files, 3: number of extra PHP files. */
			__( '%1$d modified, %2$d missing, %3$d extra PHP files in wp-admin and wp-includes.', 'weio-site-check' ),
			count( $modified ),
			count( $missing ),
			count( $unexpected )
		);
		$fix = __( 'Reinstall WordPress from Dashboard > Updates ("Reinstall version ..."): this replaces core files with clean copies and does not touch your content, themes or plugins. Delete extra PHP files in wp-admin and wp-includes only after checking what they are. If any file contains malware patterns, assume the site is compromised: change all passwords and check the other results on this page.', 'weio-site-check' );

		if ( $modified || $suspicious ) {
			return $this->result( 'problem', __( 'Some WordPress core files differ from the official copies.', 'weio-site-check' ) . ' ' . $counts, $fix, $details, 'hacked' );
		}
		if ( $missing || $unexpected ) {
			return $this->result( 'warning', __( 'Core files match the official copies, but some are missing or extra PHP files are present. Extra files can be left over from old updates, or be planted by an attacker; they are worth a look.', 'weio-site-check' ) . ' ' . $counts, $fix, $details );
		}
		if ( $out_of_time ) {
			return $this->result( 'skipped', __( 'The run reached its time limit before all core files were compared. No differences were found in the files that were compared. Run the checks again.', 'weio-site-check' ), '', $details );
		}
		if ( 'count' === $capped ) {
			return $this->result( 'warning', __( 'All core files match the official checksums, but the search for extra PHP files in wp-admin and wp-includes stopped before the end, so part of those folders was not checked.', 'weio-site-check' ), '', $details );
		}
		return $this->result(
			'pass',
			/* translators: 1: number of files, 2: WordPress version. */
			sprintf( __( 'All %1$d core files match the official WordPress %2$s checksums, and no extra PHP files were found in wp-admin or wp-includes.', 'weio-site-check' ), count( $sums ), $version )
		);
	}

	/**
	 * Official core checksums from api.wordpress.org, within the run's time budget.
	 *
	 * Fetched directly instead of with get_core_checksums(), which uses its own 30 s timeout
	 * under WP-Cron and retries over plain http://. Only the version and locale are sent.
	 *
	 * @param string $version WordPress version.
	 * @param string $locale  Locale.
	 * @return array|WP_Error Checksums keyed by file (empty when WordPress.org has none), or an error.
	 */
	private function core_checksums( $version, $locale ) {
		$url      = 'https://api.wordpress.org/core/checksums/1.0/?' . http_build_query(
			array(
				'version' => $version,
				'locale'  => $locale,
			),
			'',
			'&'
		);
		$response = $this->get(
			$url,
			array(
				'redirection'         => 0,
				'limit_response_size' => 2 * MB_IN_BYTES,
			),
			10
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'weio_sc_checksums', sprintf( __( 'HTTP status %d', 'weio-site-check' ), $code ) );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return ( is_array( $body ) && isset( $body['checksums'] ) && is_array( $body['checksums'] ) ) ? $body['checksums'] : array();
	}

	/**
	 * Walk a folder without following symbolic links, within the run's time budget.
	 *
	 * @param string $dir     Folder.
	 * @param int    $limit   Maximum number of files to visit (matching or not).
	 * @param string $capped  Set to 'count' when the visit limit was reached, 'time' when the time budget ran out.
	 * @param string $pattern Optional regular expression; only matching paths are returned.
	 * @return string[] File paths.
	 */
	private function walk( $dir, $limit, &$capped, $pattern = '' ) {
		$files = array();
		if ( ! is_dir( $dir ) || ! is_readable( $dir ) ) {
			return $files;
		}
		$visited = 0;
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY,
				RecursiveIteratorIterator::CATCH_GET_CHILD
			);
			foreach ( $iterator as $info ) {
				if ( $visited >= $limit ) {
					$capped = 'count';
					break;
				}
				if ( 0 === $visited % 200 && microtime( true ) > $this->deadline ) {
					$capped = 'time';
					break;
				}
				++$visited;
				$path = $info->getPathname();
				if ( '' !== $pattern && ! preg_match( $pattern, $path ) ) {
					continue;
				}
				if ( $info->isLink() || ! $info->isFile() ) {
					continue;
				}
				$files[] = $path;
			}
		} catch ( Exception $e ) {
			return $files;
		}
		return $files;
	}

	/**
	 * Whether the start of a PHP file contains code patterns typical of backdoors.
	 *
	 * These are plain detection patterns that only read the file; nothing is executed.
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	private function looks_malicious( $path ) {
		if ( ! is_readable( $path ) ) {
			return false;
		}
		$code = file_get_contents( $path, false, null, 0, 262144 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local file read-only.
		if ( ! is_string( $code ) || '' === $code ) {
			return false;
		}
		$patterns = array(
			// Decoding a payload and executing it in one step.
			'/\beval\s*\(\s*(?:base64_decode|gzinflate|gzuncompress|str_rot13|strrev)\s*\(/i',
			// Executing code straight from a request.
			'/\bassert\s*\(\s*\$_(?:POST|GET|REQUEST|COOKIE)/i',
			// Calling a function whose name comes from a request variable.
			'/\$\w+\s*\(\s*\$_(?:POST|GET|REQUEST|COOKIE)\s*\[/i',
			// Long runs of hex-escaped characters (hidden strings).
			'/(?:\\\\x[0-9a-f]{2}){20,}/i',
			// A very long base64 string being decoded.
			'/base64_decode\s*\(\s*[\'"][A-Za-z0-9+\/=]{200,}/',
		);
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $code ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 7. PHP files in the uploads folder.
	 *
	 * @return array
	 */
	private function check_uploads_php() {
		$uploads = wp_upload_dir( null, false );
		$base    = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		if ( '' === $base || ! is_dir( $base ) ) {
			return $this->result( 'skipped', __( 'The uploads folder was not found.', 'weio-site-check' ) );
		}
		$capped     = '';
		$files      = $this->walk( $base, 200000, $capped, self::PHP_EXT );
		$base_len   = strlen( trailingslashit( $base ) );
		$found      = array();
		$suspicious = array();
		foreach ( $files as $path ) {
			if ( $this->is_guard_file( $path ) ) {
				continue;
			}
			$rel     = str_replace( '\\', '/', substr( $path, $base_len ) );
			$found[] = $rel;
			if ( count( $suspicious ) < 50 && $this->looks_malicious( $path ) ) {
				$suspicious[] = $rel;
			}
		}
		$scanned = '';
		if ( 'count' === $capped ) {
			$scanned = __( 'The scan stopped after 200,000 files; the rest of the uploads folder was not checked.', 'weio-site-check' );
		} elseif ( 'time' === $capped ) {
			$scanned = __( 'The scan stopped at the run\'s time limit; the rest of the uploads folder was not checked.', 'weio-site-check' );
		}
		if ( ! $found ) {
			if ( '' !== $capped ) {
				return $this->result( 'warning', __( 'No PHP files were found in the part of the uploads folder that was scanned, but the scan did not reach the end, so this is not a full all-clear.', 'weio-site-check' ), __( 'Run the checks again. If it keeps stopping early, ask your host to list .php files in wp-content/uploads for you.', 'weio-site-check' ), array( $scanned ) );
			}
			return $this->result( 'pass', __( 'No PHP files were found in the uploads folder.', 'weio-site-check' ) );
		}
		$details = array();
		foreach ( array_slice( $found, 0, 10 ) as $rel ) {
			$details[] = in_array( $rel, $suspicious, true )
				/* translators: %s: file path. */
				? sprintf( __( '%s (contains code patterns typical of malware)', 'weio-site-check' ), $rel )
				: $rel;
		}
		if ( count( $found ) > 10 ) {
			/* translators: %d: number of files. */
			$details[] = sprintf( __( '...and %d more.', 'weio-site-check' ), count( $found ) - 10 );
		}
		if ( '' !== $scanned ) {
			$details[] = $scanned;
		}
		$fix = __( 'Download a copy of each file and look at it, or ask your host. If you do not know which plugin created a file, it is most likely planted: delete it, change all passwords and look at the other results on this page. To stop PHP from running in uploads, ask your host to block it for that folder.', 'weio-site-check' );
		if ( $suspicious ) {
			/* translators: %d: number of files. */
			return $this->result( 'problem', sprintf( _n( '%d PHP file in the uploads folder contains code patterns typical of malware.', '%d PHP files in the uploads folder contain code patterns typical of malware.', count( $suspicious ), 'weio-site-check' ), count( $suspicious ) ), $fix, $details, 'hacked' );
		}
		/* translators: %d: number of files. */
		return $this->result( 'warning', sprintf( _n( '%d PHP file was found in the uploads folder. Some plugins create harmless ones, but it is worth a look.', '%d PHP files were found in the uploads folder. Some plugins create harmless ones, but they are worth a look.', count( $found ), 'weio-site-check' ), count( $found ) ), $fix, $details );
	}

	/**
	 * Whether a file is a harmless "Silence is golden" style index.php.
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	private function is_guard_file( $path ) {
		if ( 'index.php' !== strtolower( basename( $path ) ) ) {
			return false;
		}
		$size = filesize( $path );
		if ( false === $size || $size > 300 ) {
			return false;
		}
		$code = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a small local file read-only.
		if ( ! is_string( $code ) ) {
			return false;
		}
		// Only an opening tag, comments and optionally exit/die.
		$rest = preg_replace( '#/\*.*?\*/|//[^\n]*|\#[^\n]*#s', '', $code );
		$rest = preg_replace( '/\s+/', '', (string) $rest );
		return (bool) preg_match( '/^<\?php(?:(?:exit|die)(?:\(\))?;)?(?:\?>)?$/i', (string) $rest );
	}

	/**
	 * 8. Spam text, hidden spam, cloaking, search-only redirects, spam sitemap URLs and spam posts.
	 *
	 * @return array
	 */
	private function check_seo_spam() {
		$host   = $this->home['host'];
		$lang   = Weio_SC_Spam::site_lang();
		$strong = array();
		$weak   = array();
		$notes  = array();
		$home   = home_url( '/' );

		// (a) Normal view, as a visitor.
		$page   = $this->homepage();
		$normal = null;
		if ( $page['ok'] ) {
			$normal = Weio_SC_Spam::analyse_page( $page['body'], $host, $lang );
			$strong = array_merge( $strong, $normal['strong'] );
			$weak   = array_merge( $weak, $normal['weak'] );
		}

		if ( ! $normal && '' !== $page['offsite'] ) {
			$weak[] = sprintf(
				/* translators: %s: host name. */
				__( 'Your homepage redirects every visitor to another site (%s). That is normal after a planned move to a new address; if you did not set it up, it can be a sign of a hack. The other site was not loaded.', 'weio-site-check' ),
				$page['offsite']
			);
		}

		// (a) Googlebot view: flag only what search engines see and visitors do not.
		$compared = false;
		if ( $normal && ! $normal['challenge'] ) {
			// Sent only to this site's exact host; a redirect elsewhere is reported, not followed.
			$response = $this->get( $home, array( 'user-agent' => self::UA_GOOGLEBOT ), 6 );
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$gbot     = ( 200 === $code ) ? Weio_SC_Spam::analyse_page( (string) wp_remote_retrieve_body( $response ), $host, $lang ) : null;
			$gbot_off = $this->offsite_host( $response );
			if ( '' !== $gbot_off && Weio_SC_Spam::base_domain( $gbot_off ) !== Weio_SC_Spam::base_domain( $host ) ) {
				$compared = true;
				$strong[] = sprintf(
					/* translators: %s: host name. */
					__( 'A Googlebot user agent is redirected to another site (%s), while visitors are not. The other site was not loaded.', 'weio-site-check' ),
					$gbot_off
				);
			} elseif ( ! $gbot || $gbot['challenge'] ) {
				$notes[] = is_wp_error( $response )
					/* translators: %s: error message. */
					? sprintf( __( 'The Googlebot view could not be loaded (%s), so cloaking was not compared.', 'weio-site-check' ), $response->get_error_message() )
					/* translators: %d: HTTP status code. */
					: sprintf( __( 'Your site answered the Googlebot view with HTTP status %d or a bot check, so cloaking was not compared. Firewalls often block fake Googlebots; that is not a problem by itself.', 'weio-site-check' ), $code );
			} else {
				$compared   = true;
				$only_terms = array_values( array_diff( $gbot['terms'], $normal['terms'] ) );
				$only_links = array_values( array_diff( $gbot['strong_links'], $normal['strong_links'] ) );
				$only_grade = Weio_SC_Spam::grade( implode( ' | ', $only_terms ), $lang );
				if ( 'strong' === $only_grade['level'] || $only_links ) {
					// Confirm with a second fetch as a regular browser before calling it cloaking.
					$confirm   = $this->get( $home, array( 'user-agent' => self::UA_BROWSER ), 6 );
					$confirmed = true;
					if ( ! is_wp_error( $confirm ) && 200 === (int) wp_remote_retrieve_response_code( $confirm ) ) {
						$second     = Weio_SC_Spam::analyse_page( (string) wp_remote_retrieve_body( $confirm ), $host, $lang );
						$only_terms = array_values( array_diff( $only_terms, $second['terms'] ) );
						$only_links = array_values( array_diff( $only_links, $second['strong_links'] ) );
						$confirmed  = ( $only_terms || $only_links );
					}
					if ( $confirmed ) {
						$strong[] = sprintf(
							/* translators: %s: spam phrases or links. */
							__( 'Possible cloaking: your homepage shows Googlebot spam that normal visitors do not see: %s', 'weio-site-check' ),
							implode( ', ', array_slice( array_merge( $only_terms, $only_links ), 0, 8 ) )
						);
					}
				} elseif ( $only_terms ) {
					$weak[] = sprintf(
						/* translators: %s: words. */
						__( 'Googlebot is shown a few words that visitors are not (may be legitimate, for example rotating content): %s', 'weio-site-check' ),
						implode( ', ', array_slice( $only_terms, 0, 8 ) )
					);
				}

				// (c) Japanese keyword hack: kana text only for Googlebot on a site that is not in Japanese.
				if ( 'ja' !== $lang && $gbot['kana'] >= 40 && $normal['kana'] < 5 ) {
					$strong[] = __( 'Googlebot is shown Japanese text that visitors do not see. This is the typical sign of the "Japanese keyword hack".', 'weio-site-check' );
				}
			}
		} elseif ( $normal && $normal['challenge'] ) {
			$notes[] = __( 'Your homepage answered with a bot check or firewall page, so the spam comparison was limited.', 'weio-site-check' );
		}
		if ( $normal && 'ja' !== $lang && ! in_array( $lang, array( 'zh', 'ko' ), true ) && $normal['kana'] >= 40 ) {
			$weak[] = __( 'Your homepage contains Japanese text although the site language is not Japanese.', 'weio-site-check' );
		}

		// Search-only redirect: visitors arriving from Google sent to another site.
		if ( $normal ) {
			$from_google = $this->get(
				$home,
				array(
					'user-agent'  => self::UA_BROWSER,
					'redirection' => 0,
					'headers'     => array( 'Referer' => 'https://www.google.com/' ),
				),
				6
			);
			if ( ! is_wp_error( $from_google ) ) {
				$code = (int) wp_remote_retrieve_response_code( $from_google );
				if ( $code >= 300 && $code < 400 ) {
					$target = wp_parse_url( $this->location( $from_google ), PHP_URL_HOST );
					if ( is_string( $target ) && '' !== $target && Weio_SC_Spam::base_domain( $target ) !== Weio_SC_Spam::base_domain( $host ) ) {
						$plain       = $this->get( $home, array( 'redirection' => 0 ), 6 );
						$plain_host  = is_wp_error( $plain ) ? '' : wp_parse_url( $this->location( $plain ), PHP_URL_HOST );
						$also_plain  = is_string( $plain_host ) && '' !== $plain_host && Weio_SC_Spam::base_domain( $plain_host ) === Weio_SC_Spam::base_domain( $target );
						if ( ! $also_plain ) {
							/* translators: %s: host name. */
							$strong[] = sprintf( __( 'Visitors arriving from Google search are redirected to another site (%s), while direct visitors are not.', 'weio-site-check' ), $target );
						}
					}
				} elseif ( 200 === $code ) {
					$extra = array_diff( Weio_SC_Spam::script_redirects( (string) wp_remote_retrieve_body( $from_google ), $host ), $normal['redirects'] );
					if ( $extra ) {
						/* translators: %s: host names. */
						$strong[] = sprintf( __( 'The page sent to visitors from Google contains a redirect to another site that direct visitors do not get: %s', 'weio-site-check' ), implode( ', ', array_slice( $extra, 0, 3 ) ) );
					}
				}
			}
		}

		// (b) Sitemap URLs (skipped when the site cannot load its own pages).
		$sitemap = array(
			'strong' => array(),
			'weak'   => array(),
			'cjk'    => array(),
		);
		if ( $normal ) {
			$sitemap = $this->scan_sitemaps( $lang );
			$notes[] = $sitemap['note'];
		}
		if ( count( $sitemap['strong'] ) >= 3 ) {
			/* translators: 1: number of URLs, 2: example URLs. */
			$strong[] = sprintf( __( '%1$d sitemap URLs look like spam pages, for example: %2$s', 'weio-site-check' ), count( $sitemap['strong'] ), implode( ', ', array_slice( $sitemap['strong'], 0, 5 ) ) );
		} elseif ( $sitemap['strong'] ) {
			/* translators: %s: URLs. */
			$weak[] = sprintf( __( 'Sitemap URLs that look like spam: %s', 'weio-site-check' ), implode( ', ', $sitemap['strong'] ) );
		}
		if ( count( $sitemap['cjk'] ) >= 4 ) {
			/* translators: 1: number of URLs, 2: example URLs. */
			$strong[] = sprintf( __( '%1$d sitemap URLs contain Japanese or Chinese text on a site in another language (typical of the Japanese keyword hack), for example: %2$s', 'weio-site-check' ), count( $sitemap['cjk'] ), implode( ', ', array_slice( $sitemap['cjk'], 0, 3 ) ) );
		} elseif ( $sitemap['cjk'] ) {
			/* translators: %s: URLs. */
			$weak[] = sprintf( __( 'Sitemap URLs with Japanese or Chinese text on a site in another language: %s', 'weio-site-check' ), implode( ', ', $sitemap['cjk'] ) );
		}
		if ( $sitemap['weak'] ) {
			/* translators: %s: URLs. */
			$weak[] = sprintf( __( 'Sitemap URLs with gambling or pharmacy words (often legitimate, for example a charity poker night): %s', 'weio-site-check' ), implode( ', ', array_slice( $sitemap['weak'], 0, 5 ) ) );
		}

		// Published posts and pages with spam titles.
		$posts = $this->spam_posts( $lang );
		if ( $posts['skipped'] ) {
			$notes[] = __( 'The search of published posts for spam titles was skipped or cut short to keep the run within its time limit.', 'weio-site-check' );
		}
		if ( $posts['strong'] || count( $posts['titled'] ) >= 2 ) {
			/* translators: %s: post titles. */
			$strong[] = sprintf( __( 'Published posts or pages with spam titles: %s', 'weio-site-check' ), implode( '; ', array_slice( array_merge( $posts['strong'], $posts['titled'] ), 0, 5 ) ) );
		} elseif ( $posts['titled'] ) {
			/* translators: %s: post titles. */
			$weak[] = sprintf( __( 'A published post or page has a title that spam often uses: %s', 'weio-site-check' ), implode( '; ', $posts['titled'] ) );
		}

		if ( ! $normal && '' === $page['offsite'] ) {
			$notes[] = $this->homepage_error();
		}
		$details = array_merge( $strong, $weak, array_filter( $notes ) );
		$fix     = __( 'Open the pages, links and posts listed above and look for text you did not write. To see what Google sees, use the URL Inspection tool in Google Search Console. If you find injected spam: change all passwords, update WordPress, themes and plugins, remove plugins and admin users you do not recognise, then restore a clean backup or have the site cleaned.', 'weio-site-check' );
		if ( $strong ) {
			return $this->result( 'problem', __( 'Found strong signs of injected spam or cloaking. These are signs worth a look, not proof of a hack.', 'weio-site-check' ), $fix, $details, 'hacked' );
		}
		if ( $weak ) {
			return $this->result( 'warning', __( 'Found a few weak signs, such as single words that spam often uses. They are often legitimate; they are worth a quick look, not proof of a hack.', 'weio-site-check' ), $fix, $details, 'hacked' );
		}
		if ( ! $normal ) {
			return $this->result( 'skipped', $this->homepage_error() );
		}
		$finding = $compared
			? __( 'No spam text, hidden spam, spam links, pages shown only to a Googlebot user agent, search-only redirects or spam sitemap URLs were found on the homepage and sitemap.', 'weio-site-check' )
			: __( 'No spam text, hidden spam, spam links, search-only redirects or spam sitemap URLs were found on the homepage and sitemap. The Googlebot view could not be compared (see below).', 'weio-site-check' );
		$finding .= ' ' . __( 'Cloaking that checks the visitor\'s IP address, not only the user agent, cannot be seen from your own server.', 'weio-site-check' );
		return $this->result( 'pass', $finding, '', array_filter( $notes ) );
	}

	/**
	 * Read the site's sitemap (index plus up to five child sitemaps, at most 2,000 URLs).
	 *
	 * @param string $lang Site language.
	 * @return array{strong:string[],weak:string[],cjk:string[],note:string}
	 */
	private function scan_sitemaps( $lang ) {
		$out  = array(
			'strong' => array(),
			'weak'   => array(),
			'cjk'    => array(),
			'note'   => __( 'No sitemap was found at wp-sitemap.xml, sitemap_index.xml or sitemap.xml.', 'weio-site-check' ),
		);
		$root = null;
		foreach ( array( 'wp-sitemap.xml', 'sitemap_index.xml', 'sitemap.xml' ) as $name ) {
			$response = $this->get( home_url( '/' . $name ), array( 'limit_response_size' => 2 * MB_IN_BYTES ), 5 );
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				continue;
			}
			$body = (string) wp_remote_retrieve_body( $response );
			if ( false !== stripos( $body, '<urlset' ) || false !== stripos( $body, '<sitemapindex' ) ) {
				$root = $body;
				break;
			}
		}
		if ( null === $root ) {
			return $out;
		}
		$urls = array();
		if ( false !== stripos( $root, '<sitemapindex' ) ) {
			$children = 0;
			foreach ( $this->locs( $root ) as $child ) {
				if ( $children >= 5 || count( $urls ) >= 2000 ) {
					break;
				}
				$child_host = wp_parse_url( $child, PHP_URL_HOST );
				if ( ! is_string( $child_host ) || ! Weio_SC_Spam::is_own_host( strtolower( $child_host ), $this->home['host'] ) || preg_match( '/\.gz$/i', $child ) ) {
					continue;
				}
				++$children;
				$response = $this->get( $child, array( 'limit_response_size' => 2 * MB_IN_BYTES ), 5 );
				if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
					continue;
				}
				$urls = array_merge( $urls, $this->locs( (string) wp_remote_retrieve_body( $response ) ) );
			}
		} else {
			$urls = $this->locs( $root );
		}
		$urls = array_slice( array_unique( $urls ), 0, 2000 );
		foreach ( $urls as $url ) {
			$class = Weio_SC_Spam::sitemap_url( $url, $lang );
			if ( '' !== $class ) {
				$out[ $class ][] = esc_url_raw( $url );
			}
		}
		/* translators: %d: number of URLs. */
		$out['note']   = sprintf( __( 'Sitemap URLs checked: %d', 'weio-site-check' ), count( $urls ) );
		$out['strong'] = array_slice( $out['strong'], 0, 50 );
		$out['weak']   = array_slice( $out['weak'], 0, 50 );
		$out['cjk']    = array_slice( $out['cjk'], 0, 50 );
		return $out;
	}

	/**
	 * URLs inside <loc> elements.
	 *
	 * @param string $xml Sitemap XML.
	 * @return string[]
	 */
	private function locs( $xml ) {
		if ( ! preg_match_all( '#<loc>\s*(?:<!\[CDATA\[)?\s*(.*?)\s*(?:\]\]>)?\s*</loc>#is', $xml, $m ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[1] as $url ) {
			$url = html_entity_decode( trim( $url ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
			if ( preg_match( '#^https?://#i', $url ) ) {
				$out[] = $url;
			}
		}
		return $out;
	}

	/**
	 * Published posts and pages whose title or slug looks like spam.
	 *
	 * WordPress search matches substrings ("cialis" finds "specialist"), so every hit is
	 * graded again on its title and slug only.
	 *
	 * @param string $lang Site language.
	 * @return array{strong:string[],titled:string[],skipped:bool}
	 */
	private function spam_posts( $lang ) {
		$out   = array(
			'strong'  => array(),
			'titled'  => array(),
			'skipped' => false,
		);
		$seen  = array();
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		if ( ! $types ) {
			return $out;
		}
		foreach ( array( 'casino', 'slot', 'viagra', 'betting' ) as $term ) {
			// Each search scans the posts table, so stop when the run's time is nearly used up.
			if ( $this->remaining() < 3 ) {
				$out['skipped'] = true;
				break;
			}
			$query = new WP_Query(
				array(
					's'                      => $term,
					'post_type'              => $types,
					'post_status'            => 'publish',
					'posts_per_page'         => 20,
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'fields'                 => 'ids',
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			foreach ( $query->posts as $post_id ) {
				$post_id = (int) $post_id;
				if ( isset( $seen[ $post_id ] ) ) {
					continue;
				}
				$seen[ $post_id ] = true;
				$title            = wp_strip_all_tags( (string) get_post_field( 'post_title', $post_id ) );
				$slug             = Weio_SC_Spam::url_words( '', (string) get_post_field( 'post_name', $post_id ) );
				$grade            = Weio_SC_Spam::grade( Weio_SC_Spam::lower( $title ) . ' | ' . $slug, $lang );
				$label            = ( '' !== $title ? $title : '#' . $post_id ) . ' (ID ' . $post_id . ')';
				if ( 'strong' === $grade['level'] ) {
					$out['strong'][] = $label;
				} elseif ( 'weak' === $grade['level'] && $grade['planted'] ) {
					$out['titled'][] = $label;
				}
			}
		}
		return $out;
	}

	/**
	 * 9. Administrator accounts created in the last 30 days.
	 *
	 * @return array
	 */
	private function check_admin_users() {
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'fields' => array( 'ID', 'user_login', 'user_registered' ),
				'number' => 500,
			)
		);
		$since  = time() - 30 * DAY_IN_SECONDS;
		$recent = array();
		foreach ( $admins as $user ) {
			$registered = strtotime( $user->user_registered . ' UTC' );
			if ( $registered && $registered >= $since ) {
				/* translators: 1: user login, 2: registration date. */
				$recent[] = sprintf( __( '%1$s (registered %2$s)', 'weio-site-check' ), $user->user_login, wp_date( get_option( 'date_format' ), $registered ) );
			}
		}
		$total = count( $admins );
		if ( $recent ) {
			return $this->result(
				'warning',
				/* translators: 1: number of new accounts, 2: total number of administrators. */
				sprintf( _n( '%1$d administrator account was created in the last 30 days (%2$d administrators in total). Make sure you know who it belongs to.', '%1$d administrator accounts were created in the last 30 days (%2$d administrators in total). Make sure you know who they belong to.', count( $recent ), 'weio-site-check' ), count( $recent ), $total ),
				__( 'In Users > All Users, filter by Administrator. If you do not recognise an account, delete it (attribute its content to your own account), change all passwords, and check the other results on this page. Give helpers the lowest role they need instead of Administrator.', 'weio-site-check' ),
				$recent
			);
		}
		return $this->result(
			'pass',
			/* translators: %d: number of administrators. */
			sprintf( _n( 'No administrator accounts were created in the last 30 days. Your site has %d administrator.', 'No administrator accounts were created in the last 30 days. Your site has %d administrators.', $total, 'weio-site-check' ), $total )
		);
	}

	/**
	 * 10. WooCommerce store pages, checkout reachability and payment methods.
	 *
	 * @return array
	 */
	private function check_woocommerce() {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) || ! function_exists( 'wc_get_page_id' ) ) {
			return $this->result( 'skipped', __( 'WooCommerce is not active on this site.', 'weio-site-check' ) );
		}
		$problems = array();
		$warnings = array();
		$details  = array();
		$labels   = array(
			'cart'      => __( 'Cart', 'weio-site-check' ),
			'checkout'  => __( 'Checkout', 'weio-site-check' ),
			'myaccount' => __( 'My account', 'weio-site-check' ),
		);
		$ok_pages = array();
		foreach ( $labels as $page => $label ) {
			$page_id = (int) wc_get_page_id( $page );
			if ( $page_id <= 0 || ! get_post( $page_id ) ) {
				/* translators: %s: page name. */
				$problems[] = sprintf( __( 'The %s page is not set in WooCommerce > Settings > Advanced.', 'weio-site-check' ), $label );
			} elseif ( 'publish' !== get_post_status( $page_id ) ) {
				/* translators: %s: page name. */
				$problems[] = sprintf( __( 'The %s page is not published.', 'weio-site-check' ), $label );
			} else {
				$ok_pages[ $page ] = $page_id;
				/* translators: 1: page name, 2: URL. */
				$details[] = sprintf( __( '%1$s page: %2$s', 'weio-site-check' ), $label, get_permalink( $page_id ) );
			}
		}

		if ( isset( $ok_pages['checkout'] ) ) {
			$checkout = wc_get_checkout_url();
			$response = $this->get( $checkout, array( 'redirection' => 0 ), 6 );
			if ( is_wp_error( $response ) ) {
				/* translators: %s: error message. */
				$warnings[] = sprintf( __( 'Your server could not load the checkout page as a guest (%s). Open it in a private browser window to confirm it works.', 'weio-site-check' ), $response->get_error_message() );
			} else {
				$code = (int) wp_remote_retrieve_response_code( $response );
				if ( $code >= 200 && $code < 300 ) {
					if ( 0 === stripos( $checkout, 'https://' ) ) {
						$details[] = __( 'Checkout loads for a guest over https://.', 'weio-site-check' );
					} else {
						$problems[] = __( 'The checkout page loads over http://, so customers see "Not secure" while entering their details.', 'weio-site-check' );
					}
				} elseif ( $code >= 300 && $code < 400 ) {
					$location = $this->location( $response, $checkout );
					$cart     = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
					$norm     = static function ( $url ) {
						return untrailingslashit( (string) preg_replace( '#^https?://#i', '', (string) $url ) );
					};
					if ( '' !== $cart && $norm( $location ) === $norm( $cart ) ) {
						$details[] = __( 'Checkout redirects a guest with an empty cart to the cart page. That is normal WooCommerce behaviour.', 'weio-site-check' );
						if ( 0 !== stripos( $checkout, 'https://' ) ) {
							$problems[] = __( 'The checkout page address uses http://, so customers see "Not secure" while entering their details.', 'weio-site-check' );
						}
					} elseif ( $norm( $location ) === $norm( $checkout ) && 0 === stripos( $location, 'https://' ) ) {
						$details[] = __( 'Checkout redirects from http:// to https://.', 'weio-site-check' );
					} else {
						/* translators: 1: HTTP status code, 2: URL. */
						$warnings[] = sprintf( __( 'The checkout page redirects a guest (HTTP %1$d) to %2$s. Make sure this is intended.', 'weio-site-check' ), $code, $location );
					}
				} else {
					/* translators: %d: HTTP status code. */
					$problems[] = sprintf( __( 'The checkout page answered a guest with HTTP status %d, so customers may not be able to pay.', 'weio-site-check' ), $code );
				}
			}
		}

		$enabled = array();
		$gateway_api = WC()->payment_gateways();
		if ( $gateway_api && method_exists( $gateway_api, 'payment_gateways' ) ) {
			foreach ( (array) $gateway_api->payment_gateways() as $gateway ) {
				if ( is_object( $gateway ) && isset( $gateway->enabled ) && 'yes' === $gateway->enabled ) {
					$enabled[] = method_exists( $gateway, 'get_title' ) ? wp_strip_all_tags( (string) $gateway->get_title() ) : (string) $gateway->id;
				}
			}
		}
		if ( $enabled ) {
			/* translators: %s: payment method names. */
			$details[] = sprintf( __( 'Enabled payment methods: %s', 'weio-site-check' ), implode( ', ', $enabled ) );
		} else {
			$problems[] = __( 'No payment method is enabled in WooCommerce > Settings > Payments, so customers cannot pay.', 'weio-site-check' );
		}

		if ( 'yes' === get_option( 'woocommerce_coming_soon' ) ) {
			$details[] = __( 'Note: the store is in "Coming soon" mode (WooCommerce > Settings > Site visibility), so visitors cannot shop yet.', 'weio-site-check' );
		}

		$fix = __( 'In WooCommerce > Settings > Advanced, assign published Cart, Checkout and My account pages (WooCommerce > Status > Tools can recreate missing pages). In WooCommerce > Settings > Payments, enable at least one payment method. Then place a test order in a private browser window.', 'weio-site-check' );
		if ( $problems ) {
			return $this->result( 'problem', implode( ' ', $problems ), $fix, array_merge( $warnings, $details ) );
		}
		if ( $warnings ) {
			return $this->result( 'warning', implode( ' ', $warnings ), $fix, $details );
		}
		return $this->result( 'pass', __( 'Cart, checkout and account pages are set and published, checkout loads for guests, and at least one payment method is enabled.', 'weio-site-check' ), '', $details );
	}

	/**
	 * 11. Homepage response time and HTML size, measured from the server itself.
	 *
	 * @return array
	 */
	private function check_response_time() {
		$page = $this->homepage();
		if ( ! $page['ok'] ) {
			return $this->result( 'skipped', $this->homepage_error() );
		}
		$time    = round( $page['time'], 2 );
		$size    = size_format( $page['size'], 1 );
		$slow    = $page['time'] > 1.5;
		$heavy   = $page['size'] > 1.5 * MB_IN_BYTES;
		$finding = sprintf(
			/* translators: 1: seconds, 2: size such as "120 KB". */
			__( 'Your server returned the homepage HTML in %1$s seconds (%2$s). This is measured from your own server, so it leaves out network time and the images, scripts and styles a phone must also download.', 'weio-site-check' ),
			number_format_i18n( $time, 2 ),
			$page['truncated'] ? '> ' . $size : $size
		);
		$links = array(
			array(
				'label' => __( 'Free mobile speed report from Weio (you enter your address on weio.ai; this plugin sends nothing)', 'weio-site-check' ),
				'url'   => Weio_SC_Plugin::utm( 'https://weio.ai/services/wp-speed-fix.html#report', 'wp-speed-report' ),
			),
		);
		if ( $slow || $heavy ) {
			return $this->result(
				'warning',
				$finding
				. ( $slow ? ' ' . __( 'More than 1.5 seconds to deliver the HTML usually means no page caching or a slow server.', 'weio-site-check' ) : '' )
				. ( $heavy ? ' ' . __( 'More than 1.5 MB of HTML usually means a page builder or inline data is bloating the page.', 'weio-site-check' ) : '' ),
				__( 'Turn on page caching (many hosts include it, or use a caching plugin), remove plugins you do not use, and keep the homepage lean. Test on a phone with a free tool such as PageSpeed Insights.', 'weio-site-check' ),
				array(),
				'speed',
				$links
			);
		}
		return $this->result( 'pass', $finding );
	}
}
