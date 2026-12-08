<?php
/**
 * Design preview links for order/cart items.
 *
 * Renders the product + uploaded design on WordPress (no dependency on
 * Odoo website templates), using the Odoo preview image endpoint.
 *
 * @package PrintIntegrator
 */

defined( 'ABSPATH' ) || exit;

class StoreCanvas_Design_Preview {

	/**
	 * Boot hooks.
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle_preview_request' ), 1 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( __CLASS__, 'format_order_item_preview_meta' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_raw_preview_meta' ) );
	}

	/**
	 * Show a WordPress page with the product and uploaded design.
	 *
	 * Capability for this public URL is the Design Studio session access token.
	 * Session id alone is never enough — token is required and verified server-side.
	 */
	public static function handle_preview_request(): void {
		$session_id = 0;
		if ( ! empty( $_GET['storecanvas_design_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public preview; access controlled by Design Studio token verified below.
			$session_id = absint( wp_unslash( $_GET['storecanvas_design_preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( ! empty( $_GET['pi_design_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$session_id = absint( wp_unslash( $_GET['pi_design_preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} else {
			return;
		}

		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $session_id ) {
			wp_die( esc_html__( 'Missing design session.', 'printintegrator-sync' ), '', array( 'response' => 400 ) );
		}

		if ( '' === $token ) {
			wp_die( esc_html__( 'Missing design access token.', 'printintegrator-sync' ), '', array( 'response' => 403 ) );
		}

		if ( ! self::verify_design_session_token( $session_id, $token ) ) {
			wp_die( esc_html__( 'Invalid or expired design access token.', 'printintegrator-sync' ), '', array( 'response' => 403 ) );
		}

		$image_url = self::build_odoo_preview_image_url( $session_id, $token );
		if ( ! $image_url ) {
			wp_die( esc_html__( 'Design Studio URL is not configured.', 'printintegrator-sync' ), '', array( 'response' => 503 ) );
		}

		$title = sprintf(
			/* translators: %d: design session id */
			__( 'Design #%d', 'printintegrator-sync' ),
			$session_id
		);

		wp_register_style(
			'storecanvas-design-preview',
			STORECANVAS_PLUGIN_URL . 'assets/css/storecanvas-design-preview.css',
			array(),
			STORECANVAS_VERSION
		);
		wp_enqueue_style( 'storecanvas-design-preview' );

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $title ); ?></title>
	<?php wp_print_styles( 'storecanvas-design-preview' ); ?>
</head>
<body class="storecanvas-design-preview">
	<div class="storecanvas-preview-wrap">
		<div class="storecanvas-preview-eyebrow"><?php esc_html_e( 'Custom design preview', 'printintegrator-sync' ); ?></div>
		<h1><?php echo esc_html( $title ); ?></h1>
		<div class="storecanvas-preview-meta"><?php esc_html_e( 'Product with your uploaded artwork', 'printintegrator-sync' ); ?></div>
		<div class="storecanvas-preview-stage">
			<img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" />
		</div>
		<div class="storecanvas-preview-actions">
			<a class="storecanvas-btn-primary" href="<?php echo esc_url( $image_url ); ?>" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Open full image', 'printintegrator-sync' ); ?>
			</a>
			<a class="storecanvas-btn-secondary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=shop_order' ) ); ?>">
				<?php esc_html_e( 'Back to orders', 'printintegrator-sync' ); ?>
			</a>
		</div>
	</div>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Confirm session id + token with Design Studio before exposing preview media.
	 *
	 * @param int    $session_id Session ID.
	 * @param string $token      Access token.
	 * @return bool
	 */
	private static function verify_design_session_token( int $session_id, string $token ): bool {
		$session_id = absint( $session_id );
		$token      = sanitize_text_field( $token );
		if ( ! $session_id || '' === $token ) {
			return false;
		}

		$opts = self::get_odoo_settings();
		$base = rtrim( (string) ( $opts['odoo_url'] ?? '' ), '/' );
		$db   = (string) ( $opts['odoo_db'] ?? '' );
		if ( ! $base ) {
			return false;
		}

		$api_url = add_query_arg(
			array_filter(
				array(
					'token' => $token,
					'db'    => $db,
				)
			),
			sprintf( '%s/wordpress/design/session/%d', $base, $session_id )
		);

		$sslverify = apply_filters(
			'storecanvas_ssl_verify',
			0 === strpos( $base, 'https://' )
		);

		$response = wp_remote_get(
			$api_url,
			array(
				'timeout'   => 15,
				'headers'   => array_filter(
					array(
						'X-Odoo-Database' => $db,
					)
				),
				'sslverify' => $sslverify,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['success'] ) ) {
			return false;
		}

		// Ensure the API acknowledged this session id when present.
		if ( isset( $body['session_id'] ) && absint( $body['session_id'] ) !== $session_id ) {
			return false;
		}

		return true;
	}

	/**
	 * Odoo image endpoint for a design session.
	 *
	 * @param int    $session_id Design session ID.
	 * @param string $token      Access token (required).
	 * @return string
	 */
	public static function build_odoo_preview_image_url( int $session_id, string $token = '' ): string {
		$token = sanitize_text_field( $token );
		if ( ! $session_id || '' === $token ) {
			return '';
		}
		$opts = self::get_odoo_settings();
		$base = rtrim( (string) ( $opts['odoo_url'] ?? '' ), '/' );
		if ( ! $base ) {
			return '';
		}
		$db = (string) ( $opts['odoo_db'] ?? '' );
		$url = sprintf( '%s/wordpress/preview/%d/image', $base, $session_id );
		$args = array( 'token' => $token );
		if ( $db ) {
			$args['db'] = $db;
		}
		return add_query_arg( $args, $url );
	}

	/**
	 * Full Odoo HTML preview page URL (fallback / optional).
	 *
	 * @param int    $session_id Design session ID.
	 * @param string $token      Access token (required).
	 * @return string
	 */
	public static function build_odoo_preview_url( int $session_id, string $token = '' ): string {
		$token = sanitize_text_field( $token );
		if ( ! $session_id || '' === $token ) {
			return '';
		}
		$opts = self::get_odoo_settings();
		$base = rtrim( (string) ( $opts['odoo_url'] ?? '' ), '/' );
		if ( ! $base ) {
			return '';
		}
		$db = (string) ( $opts['odoo_db'] ?? '' );
		$url = sprintf( '%s/wordpress/preview/%d', $base, $session_id );
		$args = array( 'token' => $token );
		if ( $db ) {
			$args['db'] = $db;
		}
		return add_query_arg( $args, $url );
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function get_odoo_settings(): array {
		$opts = get_option( 'storecanvas_settings', array() );
		if ( empty( $opts['odoo_url'] ) ) {
			$opts = get_option( 'odoo_wc_sync_settings', array() );
		}
		return is_array( $opts ) ? $opts : array();
	}

	/**
	 * Stable WordPress preview link used in order meta.
	 * Always includes the access token so the public handler can verify it.
	 *
	 * @param int    $session_id Session ID.
	 * @param string $token      Token.
	 * @param string $fallback   Existing preview URL if any.
	 * @return string
	 */
	public static function resolve_preview_url( int $session_id, string $token = '', string $fallback = '' ): string {
		$session_id = absint( $session_id );
		$token      = sanitize_text_field( $token );
		if ( $session_id && '' !== $token ) {
			return add_query_arg(
				array(
					'storecanvas_design_preview' => $session_id,
					'token'                      => $token,
				),
				home_url( '/' )
			);
		}
		return $fallback;
	}

	/**
	 * Show a friendly clickable "View design" value in the order admin UI.
	 *
	 * @param array         $formatted Formatted meta.
	 * @param WC_Order_Item $item      Order item.
	 * @return array
	 */
	public static function format_order_item_preview_meta( $formatted, $item ) {
		$session_id = absint( $item->get_meta( '_odoo_design_session' ) );
		$token      = (string) $item->get_meta( '_odoo_design_token' );
		$preview    = (string) $item->get_meta( '_odoo_preview_url' );

		if ( ! $session_id && ! $preview ) {
			return $formatted;
		}

		$url = self::resolve_preview_url( $session_id, $token, $preview );
		if ( ! $url ) {
			$url = $preview;
		}

		foreach ( $formatted as $meta_id => $meta ) {
			$key = isset( $meta->key ) ? (string) $meta->key : '';
			if ( in_array( $key, array( '_odoo_preview_url', 'odoo_preview_url' ), true ) ) {
				$formatted[ $meta_id ]->display_key   = __( 'Design preview', 'printintegrator-sync' );
				$formatted[ $meta_id ]->display_value = sprintf(
					'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
					esc_url( $url ),
					esc_html__( 'Open product with uploaded design', 'printintegrator-sync' )
				);
			}
		}

		return $formatted;
	}

	/**
	 * Keep technical meta hidden when we already show a friendly preview link.
	 *
	 * @param string[] $hidden Hidden keys.
	 * @return string[]
	 */
	public static function hide_raw_preview_meta( $hidden ) {
		$hidden[] = '_odoo_design_token';
		return $hidden;
	}
}

StoreCanvas_Design_Preview::init();
