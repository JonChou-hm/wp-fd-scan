<?php
/**
 * Download-resistant delivery with split-on-delivery + ephemeral ECDH key transport.
 *
 * The real media stays on the server in a private directory (see BitSplit_Media).
 * On each view the server encodes it with bitsplit *on the fly* and serves only
 * the keyless block. The 128-bit key is delivered to the browser over an
 * ephemeral ECDH channel (P-256 → HKDF → AES-256-GCM, session-bound). The browser
 * reassembles the file into an in-memory blob with bitsplit.js.
 *
 * Result: the public web root never contains the finished media file. Generic
 * downloaders and hotlinks must reproduce the client reconstruction flow.
 *
 * Not absolute DRM: a viewer can still screen-capture what their browser renders.
 *
 * @package BitSplit_WP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- HTTP Range delivery requires native seekable streams.
// phpcs:disable WordPress.Security.NonceVerification -- Public delivery endpoints use an ECDH nonce plus session-bound HMAC tokens instead of form nonces.

class BitSplit_Secure {

	const SESSION_TTL  = 3600;
	const TOKEN_TTL     = 3600;
	const ACCESS_OPTION = 'bitsplit_access_mode';
	const HKDF_SALT     = 'ecdh-key-derivation';
	const HKDF_INFO     = 'aes-key';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'route' ) );

		// Route rendered <img> tags: real image for admins, hydrated placeholder for visitors.
		add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'filter_image_attributes' ), 20, 3 );
		add_filter( 'wp_calculate_image_srcset', array( __CLASS__, 'filter_srcset' ), 20, 5 );
		add_filter( 'render_block', array( __CLASS__, 'filter_render_block' ), 20, 2 );
		add_filter( 'the_content', array( __CLASS__, 'filter_content_images' ), 20 );
		// Media Library grid / block editor picker render via JS - route those URLs for admins too.
		add_filter( 'wp_prepare_attachment_for_js', array( __CLASS__, 'filter_prepare_for_js' ), 20, 3 );
		add_shortcode( 'bitsplit', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor' ) );
	}

	/** Delivery policy: public friction, or authenticated members only. */
	public static function access_mode() {
		return 'logged_in' === get_option( self::ACCESS_OPTION, 'public' ) ? 'logged_in' : 'public';
	}

	private static function delivery_allowed() {
		return 'public' === self::access_mode() || is_user_logged_in();
	}

	// -----------------------------------------------------------------
	// Front-end assets
	// -----------------------------------------------------------------

	public static function enqueue() {
		$dir  = plugin_dir_path( dirname( __FILE__ ) ) . 'assets/';
		$base = plugin_dir_url( dirname( __FILE__ ) ) . 'assets/';
		$vd   = file_exists( $dir . 'bitsplit.js' ) ? filemtime( $dir . 'bitsplit.js' ) : BITSPLIT_WP_VERSION;
		$vs   = file_exists( $dir . 'bitsplit-secure.js' ) ? filemtime( $dir . 'bitsplit-secure.js' ) : BITSPLIT_WP_VERSION;
		wp_enqueue_script( 'bitsplit-decoder', $base . 'bitsplit.js', array(), $vd, true );
		wp_enqueue_script( 'bitsplit-secure', $base . 'bitsplit-secure.js', array( 'bitsplit-decoder' ), $vs, true );
		wp_localize_script(
			'bitsplit-secure',
			'BITSPLIT_CFG',
			array(
				'base'  => home_url( '/' ),
				'nonce' => wp_create_nonce( 'bitsplit_ecdh' ),
			)
		);
	}

	/** Replace protected core media previews inside Gutenberg without changing saved URLs. */
	public static function enqueue_editor() {
		global $post;
		if ( ! $post || ! current_user_can( 'upload_files' ) ) {
			return;
		}

		$ids = array();
		self::collect_block_attachment_ids( parse_blocks( $post->post_content ), $ids );
		if ( preg_match_all( '/\[bitsplit\b[^\]]*\bid=["\']?(\d+)/i', $post->post_content, $matches ) ) {
			$ids = array_merge( $ids, array_map( 'absint', $matches[1] ) );
		}
		$ids  = array_values( array_unique( array_filter( $ids ) ) );
		$data = array();
		foreach ( $ids as $id ) {
			if ( ! BitSplit_Media::is_protected( $id ) ) {
				continue;
			}
			$size = BitSplit_Media::resolve_public_size( $id, 'full' );
			$data[ (string) $id ] = array(
				'id'    => $id,
				'mime'  => BitSplit_Media::mime_of( $id, $size ),
				'title' => get_the_title( $id ),
				'url'   => self::admin_url_for( $id, $size ),
			);
		}

		$dir    = plugin_dir_path( dirname( __FILE__ ) ) . 'assets/';
		$base   = plugin_dir_url( dirname( __FILE__ ) ) . 'assets/';
		$ver = file_exists( $dir . 'bitsplit-editor.js' ) ? filemtime( $dir . 'bitsplit-editor.js' ) : BITSPLIT_WP_VERSION;
		wp_enqueue_script( 'bitsplit-editor', $base . 'bitsplit-editor.js', array( 'wp-hooks', 'wp-element', 'wp-compose', 'wp-block-editor' ), $ver, true );
		wp_add_inline_script( 'bitsplit-editor', 'window.BITSPLIT_EDITOR_MEDIA=' . wp_json_encode( $data ) . ';', 'before' );
		wp_enqueue_style( 'bitsplit-editor', $base . 'bitsplit-editor.css', array(), $ver );
	}

	private static function collect_block_attachment_ids( $blocks, &$ids ) {
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['blockName'] ) && in_array( $block['blockName'], self::supported_blocks(), true ) && ! empty( $block['attrs']['id'] ) ) {
				$ids[] = absint( $block['attrs']['id'] );
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::collect_block_attachment_ids( $block['innerBlocks'], $ids );
			}
		}
	}

	/** Block types handled by the plugin. */
	private static function supported_blocks() {
		return array( 'core/image', 'core/video', 'core/audio' );
	}

	// -----------------------------------------------------------------
	// Rendering
	// -----------------------------------------------------------------

	private static function placeholder( $w = 1, $h = 1 ) {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . (int) $w . '" height="' . (int) $h . '"></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	private static function admin_url_for( $id, $size ) {
		return add_query_arg(
			array(
				'bitsplit_admin' => $id,
				's'              => $size,
			),
			home_url( '/' )
		);
	}

	public static function filter_image_attributes( $attr, $attachment, $size ) {
		$attachment_id = is_object( $attachment ) ? $attachment->ID : 0;
		$size_key      = BitSplit_Media::resolve_public_size( $attachment_id, $size );
		if ( ! $size_key ) {
			return $attr;
		}
		unset( $attr['srcset'], $attr['sizes'] );

		// Admins/editors see the real image (capability-gated endpoint).
		if ( is_admin() && current_user_can( 'upload_files' ) ) {
			$attr['src'] = self::admin_url_for( $attachment_id, $size_key );
			return $attr;
		}

		// Visitors get a placeholder hydrated in the browser via ECDH.
		$w                          = isset( $attr['width'] ) ? $attr['width'] : 1;
		$h                          = isset( $attr['height'] ) ? $attr['height'] : 1;
		$attr['src']                = self::placeholder( $w, $h );
		$attr['data-bitsplit-id']   = $attachment_id;
		$attr['data-bitsplit-size'] = $size_key;
		$attr['class']              = ( isset( $attr['class'] ) ? $attr['class'] . ' ' : '' ) . 'bitsplit-protected';
		return $attr;
	}

	/** Never leak public derivative URLs through srcset for protected media. */
	public static function filter_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
		return BitSplit_Media::is_protected( $attachment_id ) ? false : $sources;
	}

	/** Replace protected Gutenberg media while preserving block wrappers/captions. */
	public static function filter_render_block( $content, $block ) {
		if ( empty( $block['blockName'] ) || empty( $block['attrs']['id'] ) || ! in_array( $block['blockName'], self::supported_blocks(), true ) ) {
			return $content;
		}
		$id = absint( $block['attrs']['id'] );
		if ( ! BitSplit_Media::is_protected( $id ) ) {
			return $content;
		}
		$size = ! empty( $block['attrs']['sizeSlug'] ) ? sanitize_key( $block['attrs']['sizeSlug'] ) : 'full';
		if ( 'core/image' === $block['blockName'] ) {
			return self::replace_first_image( $content, $id, $size );
		}
		return self::replace_first_media( $content, $block, $id );
	}

	/** Cover classic content and page builders that output wp-image-ID classes. */
	public static function filter_content_images( $content ) {
		if ( false === stripos( $content, 'wp-image-' ) ) {
			return $content;
		}
		return preg_replace_callback(
			'/<img\b[^>]*\bclass=["\'][^"\']*wp-image-(\d+)[^"\']*["\'][^>]*>/i',
			function ( $match ) {
				$id = absint( $match[1] );
				if ( ! BitSplit_Media::is_protected( $id ) || false !== strpos( $match[0], 'data-bitsplit-id' ) ) {
					return $match[0];
				}
				$image = wp_get_attachment_image( $id, 'full' );
				return $image ? $image : $match[0];
			},
			$content
		);
	}

	/** Replace the media element of a protected video or audio block. */
	private static function replace_first_media( $content, $block, $id ) {
		$size = BitSplit_Media::resolve_public_size( $id, 'full' );
		if ( ! $size ) {
			return $content;
		}
		$element = self::media_element(
			BitSplit_Media::mime_of( $id, $size ),
			'bitsplit-protected',
			'data-bitsplit-id="' . esc_attr( $id ) . '" data-bitsplit-size="' . esc_attr( $size ) . '"'
		);
		$tag = 'core/video' === $block['blockName'] ? 'video' : 'audio';
		return preg_replace( '/<' . $tag . '\b[^>]*>.*?<\/' . $tag . '>/is', $element, $content, 1 );
	}

	private static function replace_first_image( $content, $id, $size ) {
		$image = wp_get_attachment_image( $id, $size );
		if ( ! $image ) {
			return $content;
		}
		return preg_replace( '/<img\b[^>]*>/i', $image, $content, 1 );
	}

	/**
	 * Media Library grid / attachment modal / block editor picker are rendered by
	 * JS from this response. For protected attachments, point the URLs at the
	 * capability-gated admin endpoint so privileged users see the real image.
	 */
	public static function filter_prepare_for_js( $response, $attachment, $meta ) {
		$attachment_id = is_object( $attachment ) ? $attachment->ID : 0;
		if ( ! BitSplit_Media::is_protected( $attachment_id ) ) {
			return $response;
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'upload_files' ) ) {
			return $response;
		}
		$full = BitSplit_Media::resolve_public_size( $attachment_id, 'full' );
		if ( $full ) {
			$response['url'] = self::admin_url_for( $attachment_id, $full );
			if ( empty( $response['icon'] ) || false !== strpos( (string) $response['icon'], '/wp-content/uploads/' ) ) {
				$response['icon'] = self::admin_url_for( $attachment_id, $full );
			}
		}
		if ( ! empty( $response['sizes'] ) && is_array( $response['sizes'] ) ) {
			foreach ( $response['sizes'] as $name => $size_data ) {
				$key = BitSplit_Media::resolve_public_size( $attachment_id, $name );
				if ( $key ) {
					$response['sizes'][ $name ]['url'] = self::admin_url_for( $attachment_id, $key );
				}
			}
		}
		return $response;
	}

	/**
	 * [bitsplit id="123" size="full"] - protected images hydrated in the browser.
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'size'  => 'full',
				'class' => '',
			),
			$atts,
			'bitsplit'
		);
		$id   = absint( $atts['id'] );
		$size = BitSplit_Media::resolve_public_size( $id, $atts['size'] );
		if ( ! $id || ! $size ) {
			return '';
		}
		return self::protected_element( $id, $size, $atts['class'] );
	}

	private static function protected_element( $id, $size, $extra_class = '' ) {
		$mime  = BitSplit_Media::mime_of( $id, $size );
		$class = esc_attr( trim( 'bitsplit-protected ' . $extra_class ) );
		$data  = 'data-bitsplit-id="' . esc_attr( $id ) . '" data-bitsplit-size="' . esc_attr( $size ) . '"';

		return self::media_element( $mime, $class, $data );
	}

	/** Build the placeholder element the browser hydrates for a protected attachment. */
	private static function media_element( $mime, $class, $data ) {
		if ( $mime && 0 === strpos( $mime, 'video/' ) ) {
			return '<video class="' . $class . '" ' . $data . ' controls playsinline style="max-width:100%"></video>';
		}
		if ( $mime && 0 === strpos( $mime, 'audio/' ) ) {
			return '<audio class="' . $class . '" ' . $data . ' controls style="width:100%"></audio>';
		}
		return '<img class="' . $class . '" ' . $data . ' src="' . esc_attr( self::placeholder() ) . '" alt="" style="max-width:100%" />';
	}

	// -----------------------------------------------------------------
	// Endpoints
	// -----------------------------------------------------------------

	public static function route() {
		if ( isset( $_GET['bitsplit_block'] ) ) {
			self::serve_block();
		} elseif ( isset( $_GET['bitsplit_admin'] ) ) {
			self::serve_admin();
		} elseif ( isset( $_GET['bitsplit_ecdh'] ) ) {
			self::handle_ecdh( sanitize_key( wp_unslash( $_GET['bitsplit_ecdh'] ) ) );
		} elseif ( isset( $_GET['bitsplit_sw'] ) ) {
			self::serve_service_worker();
		}
	}

	/** Serve the Service Worker that streams reconstructed video and audio. */
	private static function serve_service_worker() {
		$file = plugin_dir_path( dirname( __FILE__ ) ) . 'assets/bitsplit-sw.js';
		if ( ! file_exists( $file ) ) {
			status_header( 404 );
			exit;
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		status_header( 200 );
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: /' );
		header( 'Cache-Control: no-cache' );
		readfile( $file );
		exit;
	}

	private static function json_out( $data, $status = 200 ) {
		nocache_headers();
		status_header( $status );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( $data );
		exit;
	}

	private static function read_json_body() {
		$raw = file_get_contents( 'php://input' );
		if ( false === $raw || strlen( $raw ) > 65536 ) {
			return array();
		}
		$d = json_decode( $raw, true );
		return is_array( $d ) ? $d : array();
	}

	private static function same_origin_request() {
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( $origin ) {
			$expected = wp_parse_url( home_url( '/' ) );
			$actual   = wp_parse_url( $origin );
			if ( empty( $expected['host'] ) || empty( $actual['host'] ) || strtolower( $expected['host'] ) !== strtolower( $actual['host'] ) ) {
				return false;
			}
		}
		$site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) ) : '';
		return ! $site || in_array( $site, array( 'same-origin', 'same-site', 'none' ), true );
	}

	private static function rate_limited( $bucket, $limit, $window ) {
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$user = get_current_user_id();
		$key  = 'bitsplit_rl_' . md5( $bucket . '|' . $ip . '|' . $user );
		$data = get_transient( $key );
		$data = is_array( $data ) ? $data : array( 'count' => 0 );
		$data['count']++;
		set_transient( $key, $data, $window );
		return $data['count'] > $limit;
	}

	private static function block_token( $id, $size, $session_id, $expires ) {
		$payload = absint( $id ) . '|' . sanitize_key( $size ) . '|' . $session_id . '|' . absint( $expires );
		return hash_hmac( 'sha256', $payload, wp_salt( 'nonce' ) );
	}

	private static function valid_block_token( $id, $size ) {
		$session = isset( $_GET['bsid'] ) ? sanitize_key( wp_unslash( $_GET['bsid'] ) ) : '';
		$expires = isset( $_GET['bsexp'] ) ? absint( wp_unslash( $_GET['bsexp'] ) ) : 0;
		$token   = isset( $_GET['bst'] ) ? sanitize_key( wp_unslash( $_GET['bst'] ) ) : '';
		if ( ! $session || ! $token || $expires < time() || ! get_transient( 'bitsplit_ecdh_' . $session ) ) {
			return false;
		}
		return hash_equals( self::block_token( $id, $size, $session, $expires ), $token );
	}

	/** Public: stream the keyless block from private storage, with HTTP Range. */
	private static function serve_block() {
		// The block is only fetched by the page script. Refuse a
		// direct address-bar open (top-level navigation) as defense-in-depth.
		$fetch_mode = isset( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ) : '';
		if ( 'navigate' === $fetch_mode ) {
			status_header( 403 );
			exit;
		}
		$id   = isset( $_GET['bitsplit_block'] ) ? absint( wp_unslash( $_GET['bitsplit_block'] ) ) : 0;
		$size = isset( $_GET['s'] ) ? sanitize_key( wp_unslash( $_GET['s'] ) ) : 'full';
		if ( ! self::delivery_allowed() || ! self::same_origin_request() || ! self::valid_block_token( $id, $size ) ) {
			status_header( 403 );
			exit;
		}
		$plan = BitSplit_Media::block_stream_plan( $id, $size );
		if ( null === $plan ) {
			status_header( 404 );
			exit;
		}
		$length = $plan['length'];
		$start  = 0;
		$end    = $length - 1;
		$status = 200;

		$range = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		if ( $range && preg_match( '/bytes=(\d*)-(\d*)/', $range, $m ) ) {
			$req_start = '' === $m[1] ? null : (int) $m[1];
			$req_end   = '' === $m[2] ? null : (int) $m[2];
			if ( null === $req_start ) {
				if ( null !== $req_end && $req_end > 0 ) {
					$start = max( 0, $length - $req_end );
				}
			} else {
				$start = $req_start;
				if ( null !== $req_end ) {
					$end = min( $req_end, $length - 1 );
				}
			}
			if ( $start > $end || $start >= $length ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $length );
				exit;
			}
			$status = 206;
		}

		while ( ob_get_level() ) {
			ob_end_clean();
		}
		if ( 206 === $status ) {
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $length );
		} else {
			status_header( 200 );
		}
		header( 'Content-Type: application/octet-stream' );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . ( $end - $start + 1 ) );
		header( 'Cache-Control: private, max-age=3600' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'wb' );
		if ( isset( $plan['stream_file'] ) ) {
			$fh = fopen( $plan['stream_file'], 'rb' );
			if ( $start > 0 ) {
				fseek( $fh, $start );
			}
			stream_copy_to_stream( $fh, $out, $end - $start + 1 );
			fclose( $fh );
		} elseif ( isset( $plan['encode_file'] ) ) {
			BitSplit::stream_block_range( $plan['encode_file'], $start, $end, $out );
		} else {
			fwrite( $out, substr( $plan['data'], $start, $end - $start + 1 ) );
		}
		fclose( $out );
		exit;
	}

	/** Admin-only: stream the real original so wp-admin shows normal thumbnails. */
	private static function serve_admin() {
		if ( ! is_user_logged_in() || ! current_user_can( 'upload_files' ) ) {
			status_header( 403 );
			exit;
		}
		// Only serve as an embedded resource inside wp-admin - refuse a bare,
		// directly-opened URL so the original can't be pulled up as a document.
		$dest = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '';
		if ( '' !== $dest ) {
			if ( ! in_array( $dest, array( 'image', 'video', 'audio' ), true ) ) {
				status_header( 403 );
				exit;
			}
		} else {
			$referer = wp_get_referer();
			if ( ! $referer || 0 !== strpos( $referer, admin_url() ) ) {
				status_header( 403 );
				exit;
			}
		}
		$id   = isset( $_GET['bitsplit_admin'] ) ? absint( wp_unslash( $_GET['bitsplit_admin'] ) ) : 0;
		$size = isset( $_GET['s'] ) ? sanitize_key( wp_unslash( $_GET['s'] ) ) : 'full';
		$mime = BitSplit_Media::mime_of( $id, $size ) ?: 'application/octet-stream';

		// Move mode: the private file IS the original — stream it with Range (seeking).
		$path = BitSplit_Media::original_file_path( $id, $size );
		if ( null !== $path ) {
			self::stream_file( $path, $mime );
		}

		// Encode / legacy: reconstruct in memory, then serve with Range.
		$data = BitSplit_Media::original_bytes( $id, $size );
		if ( null === $data ) {
			status_header( 404 );
			exit;
		}
		self::stream( $data, $mime );
	}

	private static function handle_ecdh( $action ) {
		if ( ! function_exists( 'openssl_pkey_derive' ) ) {
			self::json_out( array( 'error' => 'openssl ECDH unavailable' ), 500 );
		}
		if ( ! self::delivery_allowed() || ! self::same_origin_request() ) {
			self::json_out( array( 'error' => 'delivery not allowed' ), 403 );
		}
		$body = self::read_json_body();
		$nonce = isset( $body['nonce'] ) ? sanitize_text_field( (string) $body['nonce'] ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'bitsplit_ecdh' ) ) {
			self::json_out( array( 'error' => 'bad nonce' ), 403 );
		}
		if ( self::rate_limited( sanitize_key( $action ), 'exchange' === $action ? 30 : 120, 60 ) ) {
			self::json_out( array( 'error' => 'rate limited' ), 429 );
		}
		if ( 'exchange' === $action ) {
			self::ecdh_exchange( $body );
		} elseif ( 'key' === $action ) {
			self::ecdh_key( $body );
		}
		self::json_out( array( 'error' => 'unknown action' ), 400 );
	}

	private static function der_to_pem( $der ) {
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}

	private static function pem_to_der( $pem ) {
		$pem = preg_replace( '/-----[^-]+-----/', '', $pem );
		return base64_decode( str_replace( array( "\r", "\n", ' ' ), '', $pem ) );
	}

	private static function ecdh_exchange( $body ) {
		$client_key = isset( $body['clientPublicKey'] ) ? preg_replace( '/[^A-Za-z0-9+\/=]/', '', (string) $body['clientPublicKey'] ) : '';
		$client_der = $client_key ? base64_decode( $client_key, true ) : false;
		if ( ! $client_der ) {
			self::json_out( array( 'error' => 'invalid client key' ), 400 );
		}
		$client_pub = openssl_pkey_get_public( self::der_to_pem( $client_der ) );
		if ( ! $client_pub ) {
			self::json_out( array( 'error' => 'client key parse failed' ), 400 );
		}
		$server_priv = openssl_pkey_new(
			array(
				'curve_name'       => 'prime256v1',
				'private_key_type' => OPENSSL_KEYTYPE_EC,
			)
		);
		if ( ! $server_priv ) {
			self::json_out( array( 'error' => 'server key gen failed' ), 500 );
		}
		$secret = openssl_pkey_derive( $client_pub, $server_priv, 32 );
		if ( ! $secret ) {
			self::json_out( array( 'error' => 'derive failed' ), 500 );
		}
		$session_id = wp_generate_uuid4();
		set_transient( 'bitsplit_ecdh_' . $session_id, bin2hex( $secret ), self::SESSION_TTL );

		$details = openssl_pkey_get_details( $server_priv );
		self::json_out(
			array(
				'sessionId'       => $session_id,
				'serverPublicKey' => base64_encode( self::pem_to_der( $details['key'] ) ),
				'expiresIn'       => self::SESSION_TTL,
			)
		);
	}

	private static function ecdh_key( $body ) {
		$session_id = isset( $body['sessionId'] ) ? sanitize_text_field( preg_replace( '/[^a-f0-9\-]/', '', (string) $body['sessionId'] ) ) : '';
		$id         = isset( $body['id'] ) ? absint( $body['id'] ) : 0;
		$size       = isset( $body['s'] ) ? sanitize_key( $body['s'] ) : 'full';

		$secret_hex = get_transient( 'bitsplit_ecdh_' . $session_id );
		if ( ! $secret_hex ) {
			self::json_out( array( 'error' => 'session expired' ), 401 );
		}
		$key = BitSplit_Media::key_string( $id, $size );
		if ( null === $key ) {
			self::json_out( array( 'error' => 'not found' ), 404 );
		}

		$aes_key = hash_hkdf( 'sha256', hex2bin( $secret_hex ), 32, self::HKDF_INFO, self::HKDF_SALT );
		$iv      = random_bytes( 12 );
		$tag     = '';
		$ct      = openssl_encrypt( $key, 'aes-256-gcm', $aes_key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
		if ( false === $ct ) {
			self::json_out( array( 'error' => 'encrypt failed' ), 500 );
		}
		$expires = time() + self::TOKEN_TTL;
		self::json_out(
			array(
				'encrypted' => bin2hex( $iv . $ct . $tag ),
				'mime'      => BitSplit_Media::mime_of( $id, $size ) ?: 'application/octet-stream',
				'blockToken' => self::block_token( $id, $size, $session_id, $expires ),
				'blockExpires' => $expires,
			)
		);
	}

	// -----------------------------------------------------------------
	// Streaming (admin endpoint) with HTTP Range support
	// -----------------------------------------------------------------

	/**
	 * Stream a file to the browser with HTTP Range support, chunked (flat memory).
	 */
	private static function stream_file( $path, $mime ) {
		$length = filesize( $path );
		$start  = 0;
		$end    = $length - 1;
		$status = 200;

		$range = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		if ( $range && preg_match( '/bytes=(\d*)-(\d*)/', $range, $m ) ) {
			$req_start = '' === $m[1] ? null : (int) $m[1];
			$req_end   = '' === $m[2] ? null : (int) $m[2];
			if ( null === $req_start ) {
				if ( null !== $req_end && $req_end > 0 ) {
					$start = max( 0, $length - $req_end );
				}
			} else {
				$start = $req_start;
				if ( null !== $req_end ) {
					$end = min( $req_end, $length - 1 );
				}
			}
			if ( $start > $end || $start >= $length ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $length );
				exit;
			}
			$status = 206;
		}

		$out_len = $end - $start + 1;
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		if ( 206 === $status ) {
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $length );
		} else {
			status_header( 200 );
		}
		header( 'Content-Type: ' . $mime );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . $out_len );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'X-Content-Type-Options: nosniff' );

		$fh = fopen( $path, 'rb' );
		if ( $start > 0 ) {
			fseek( $fh, $start );
		}
		$remaining = $out_len;
		$chunk     = 1 << 20;
		while ( $remaining > 0 && ! feof( $fh ) ) {
			$read = fread( $fh, (int) min( $chunk, $remaining ) );
			if ( false === $read || '' === $read ) {
				break;
			}
			echo $read; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$remaining -= strlen( $read );
			flush();
		}
		fclose( $fh );
		exit;
	}

	private static function stream( $data, $mime ) {
		$length = strlen( $data );
		$start  = 0;
		$end    = $length - 1;
		$status = 200;

		$range = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		if ( $range && preg_match( '/bytes=(\d*)-(\d*)/', $range, $m ) ) {
			$req_start = '' === $m[1] ? null : (int) $m[1];
			$req_end   = '' === $m[2] ? null : (int) $m[2];
			if ( null === $req_start ) {
				if ( null !== $req_end && $req_end > 0 ) {
					$start = max( 0, $length - $req_end );
				}
			} else {
				$start = $req_start;
				if ( null !== $req_end ) {
					$end = min( $req_end, $length - 1 );
				}
			}
			if ( $start > $end || $start >= $length ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $length );
				exit;
			}
			$status = 206;
		}

		$out_len = $end - $start + 1;
		if ( 206 === $status ) {
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $length );
		} else {
			status_header( 200 );
		}
		header( 'Content-Type: ' . $mime );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . $out_len );
		// Never let the browser keep the decoded original in its cache.
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'X-Content-Type-Options: nosniff' );
		echo 0 === $start && $out_len === $length ? $data : substr( $data, $start, $out_len ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
