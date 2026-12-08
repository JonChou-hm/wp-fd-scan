<?php
/**
 * Reusable frontend AJAX rendering router.
 *
 * Components register allowlisted render callbacks. Clients may only request
 * registered component IDs — never arbitrary PHP callables.
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Frontend_Ajax' ) ) {

	/**
	 * Shared AJAX render endpoint + script localization.
	 */
	class Zeventra_EB_Frontend_Ajax {

		const AJAX_ACTION  = 'zeventra_frontend_render';
		const NONCE_ACTION = 'zeventra_frontend_ajax';
		const SCRIPT_HANDLE = 'zeventra-frontend-ajax';

		/**
		 * Allowlisted component renderers (id => callable).
		 *
		 * @var array<string,callable>
		 */
		private static $components = array();

		/**
		 * Whether hooks were registered.
		 *
		 * @var bool
		 */
		private static $booted = false;

		/**
		 * Whether the shared script should load on this request.
		 *
		 * @var bool
		 */
		private static $needs_script = false;

		/**
		 * Sequence for pagination URL query keys on the current request.
		 *
		 * First framework component uses plugin-specific `ze_paged` (never WP's
		 * reserved `paged` / `page`, which trigger /page/N/ canonical redirects).
		 * Additional instances use `ze_paged_2`, `ze_paged_3`, …
		 *
		 * @var int
		 */
		private static $paged_param_seq = 0;

		/**
		 * Frontend page URL for building pagination hrefs during AJAX.
		 *
		 * @var string
		 */
		private static $paginate_page_url = '';

		/**
		 * Boot hooks once.
		 *
		 * @return void
		 */
		public static function init() {
			if ( self::$booted ) {
				return;
			}
			self::$booted = true;

			add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'handle_request' ) );
			add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( __CLASS__, 'handle_request' ) );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 30 );
			add_action( 'wp_footer', array( __CLASS__, 'maybe_enqueue_late' ), 1 );
		}

		/**
		 * Register an allowlisted component renderer.
		 *
		 * Callback signature: function( array $request ): array|WP_Error
		 * Request keys: component, paged, context (array), instance (string).
		 * Success array should include at least `html` (string). Optional:
		 * `pagination`, `paged`, `message`, `max_pages`.
		 *
		 * @param string   $component_id Component slug.
		 * @param callable $callback     Server-side renderer.
		 * @return void
		 */
		public static function register( $component_id, $callback ) {
			$component_id = sanitize_key( (string) $component_id );
			if ( '' === $component_id || ! is_callable( $callback ) ) {
				return;
			}
			self::$components[ $component_id ] = $callback;
		}

		/**
		 * Whether a component ID is registered.
		 *
		 * @param string $component_id Component slug.
		 * @return bool
		 */
		public static function has_component( $component_id ) {
			$component_id = sanitize_key( (string) $component_id );
			return isset( self::$components[ $component_id ] );
		}

		/**
		 * Mark the shared script as needed (call from shortcode render).
		 *
		 * @return void
		 */
		public static function request_script() {
			self::$needs_script = true;
		}

		/**
		 * Allocate a stable pagination query parameter for one component instance.
		 *
		 * @return string Query arg name (`ze_paged` or `ze_paged_N`).
		 */
		public static function allocate_paged_param() {
			self::$paged_param_seq++;
			if ( 1 === self::$paged_param_seq ) {
				return 'ze_paged';
			}
			return 'ze_paged_' . self::$paged_param_seq;
		}

		/**
		 * Resolve the current page number from the request for a URL param key.
		 *
		 * Does not read WordPress main-query `paged` / `page` query vars — those
		 * belong to core archives, not Zeventra component pagination.
		 *
		 * @param string $param Query arg name.
		 * @return int
		 */
		public static function resolve_paged_from_request( $param = 'ze_paged' ) {
			$param = sanitize_key( (string) $param );
			if ( '' === $param ) {
				$param = 'ze_paged';
			}

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public listing pagination.
			if ( isset( $_GET[ $param ] ) && '' !== $_GET[ $param ] ) {
				return max( 1, absint( wp_unslash( $_GET[ $param ] ) ) );
			}
			// phpcs:enable

			return 1;
		}

		/**
		 * Build paginate_links() args that use a Zeventra URL param (not WP `paged`).
		 *
		 * @param string $paged_param Query arg name (`ze_paged` or `ze_paged_N`).
		 * @param int    $paged       Current page.
		 * @param int    $max_pages   Total pages.
		 * @param array  $extra       Optional overrides (prev_text, next_text, …).
		 * @return array
		 */
		public static function build_paginate_links_args( $paged_param, $paged, $max_pages, array $extra = array() ) {
			$paged_param = sanitize_key( (string) $paged_param );
			if ( '' === $paged_param ) {
				$paged_param = 'ze_paged';
			}

			$paged     = max( 1, absint( $paged ) );
			$max_pages = max( 1, absint( $max_pages ) );

			$remove = array( 'paged', 'page', 'ze_paged', $paged_param );
			for ( $i = 2; $i <= 20; $i++ ) {
				$remove[] = 'ze_paged_' . $i;
			}

			/*
			 * Prefer an explicit frontend page URL (AJAX posts page_url). During
			 * admin-ajax.php requests, remove_query_arg() alone would target
			 * admin-ajax.php and produce unusable pagination hrefs.
			 */
			$clean = '';
			if ( '' !== self::$paginate_page_url ) {
				$clean = remove_query_arg( $remove, self::$paginate_page_url );
			}
			if ( '' === $clean && wp_doing_ajax() ) {
				$referer = wp_get_referer();
				if ( $referer ) {
					$clean = remove_query_arg( $remove, $referer );
				}
			}
			if ( '' === $clean ) {
				// Current request URL without pagination args (public listing; no nonce).
				$clean = remove_query_arg( $remove );
			}

			// Insert a numeric placeholder, escape, then swap to %#% (esc_url treats # specially).
			$placeholder = 999999999;
			$base        = add_query_arg( $paged_param, $placeholder, $clean );
			$base        = esc_url_raw( $base );
			$base        = str_replace( (string) $placeholder, '%#%', $base );

			$args = array(
				'base'    => $base,
				'format'  => '',
				'total'   => $max_pages,
				'current' => $paged,
			);

			return array_merge( $args, $extra );
		}

		/**
		 * Reset URL param sequence (tests only).
		 *
		 * @return void
		 */
		public static function reset_paged_param_sequence_for_tests() {
			self::$paged_param_seq = 0;
		}

		/**
		 * Late enqueue when a shortcode rendered after wp_enqueue_scripts.
		 *
		 * @return void
		 */
		public static function maybe_enqueue_late() {
			if ( ! self::$needs_script ) {
				return;
			}
			if ( wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ) || wp_script_is( self::SCRIPT_HANDLE, 'done' ) ) {
				return;
			}
			self::enqueue_assets();
		}

		/**
		 * Register/enqueue frontend AJAX script when requested or shortcode present.
		 *
		 * @return void
		 */
		public static function enqueue_assets() {
			if ( is_admin() ) {
				return;
			}

			$needed = self::$needs_script;
			if ( ! $needed && class_exists( '\Zeventra\Assets' ) ) {
				$assets = \Zeventra\Assets::get_instance();
				$needed = $assets->content_has_shortcode( 'zeventra_grid_view' )
					|| $assets->content_has_shortcode( 'zeventra_list_view' );
			}

			if ( ! $needed ) {
				return;
			}

			if ( wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ) ) {
				return;
			}

			$ver  = defined( 'ZEVENTRA_VERSION' ) ? ZEVENTRA_VERSION : '1.0.0';
			$base = defined( 'ZEVENTRA_PLUGIN_URL' ) ? ZEVENTRA_PLUGIN_URL : '';

			wp_register_script(
				self::SCRIPT_HANDLE,
				$base . 'assets/js/frontend-ajax.js',
				array(),
				$ver,
				true
			);

			wp_localize_script(
				self::SCRIPT_HANDLE,
				'zeventraFrontendAjax',
				array(
					'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
					'action'       => self::AJAX_ACTION,
					'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
					/* Default true: components opt out via data-ze-scroll="0" or Api options.scroll=false. */
					'scroll'       => true,
					/* Optional fixed offset in px; omit/null to auto-detect sticky chrome. */
					'scrollOffset' => null,
					/* Sync pagination into the address bar via History API. */
					'history'      => true,
					'i18n'         => array(
						'loading' => __( 'Loading events…', 'zeventra' ),
						'error'   => __( 'Could not update results. Please try again.', 'zeventra' ),
						'retry'   => __( 'Retry', 'zeventra' ),
					),
				)
			);

			wp_enqueue_script( self::SCRIPT_HANDLE );
		}

		/**
		 * AJAX entry point.
		 *
		 * @return void
		 */
		public static function handle_request() {
			if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Security check failed. Please refresh and try again.', 'zeventra' ),
					),
					403
				);
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
			$raw = isset( $_POST ) && is_array( $_POST ) ? wp_unslash( $_POST ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// phpcs:enable

			$component = isset( $raw['component'] ) ? sanitize_key( (string) $raw['component'] ) : '';
			if ( '' === $component || ! isset( self::$components[ $component ] ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Unknown component.', 'zeventra' ),
					),
					400
				);
			}

			$paged = isset( $raw['paged'] ) ? absint( $raw['paged'] ) : 1;
			$paged = max( 1, $paged );

			$paged_param = isset( $raw['paged_param'] ) ? sanitize_key( (string) $raw['paged_param'] ) : 'ze_paged';
			if ( '' === $paged_param || ! preg_match( '/^ze_paged(_\d+)?$/', $paged_param ) ) {
				$paged_param = 'ze_paged';
			}

			self::$paginate_page_url = '';
			if ( isset( $raw['page_url'] ) && is_string( $raw['page_url'] ) ) {
				$candidate = esc_url_raw( $raw['page_url'] );
				// Same-origin path or absolute URL only (no javascript: / data:).
				if ( $candidate && ( 0 === strpos( $candidate, '/' ) || 0 === strpos( $candidate, home_url( '/' ) ) ) ) {
					self::$paginate_page_url = $candidate;
				}
			}

			$instance = isset( $raw['instance'] ) ? sanitize_text_field( (string) $raw['instance'] ) : '';

			$context = array();
			if ( isset( $raw['context'] ) ) {
				if ( is_array( $raw['context'] ) ) {
					$context = $raw['context'];
				} elseif ( is_string( $raw['context'] ) && '' !== $raw['context'] ) {
					$decoded = json_decode( $raw['context'], true );
					if ( is_array( $decoded ) ) {
						$context = $decoded;
					}
				}
			}

			$request = array(
				'component'   => $component,
				'paged'       => $paged,
				'paged_param' => $paged_param,
				'instance'    => $instance,
				'context'     => $context,
			);

			try {
				$result = call_user_func( self::$components[ $component ], $request );
			} catch ( Exception $e ) {
				wp_send_json_error(
					array(
						'message' => __( 'Could not update results. Please try again.', 'zeventra' ),
					),
					500
				);
			}

			if ( is_wp_error( $result ) ) {
				wp_send_json_error(
					array(
						'message' => $result->get_error_message(),
					),
					400
				);
			}

			if ( ! is_array( $result ) || ! isset( $result['html'] ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Invalid component response.', 'zeventra' ),
					),
					500
				);
			}

			$data = array(
				'html'  => (string) $result['html'],
				'paged' => isset( $result['paged'] ) ? absint( $result['paged'] ) : $paged,
			);

			if ( isset( $result['pagination'] ) ) {
				$data['pagination'] = $result['pagination'];
			}
			if ( isset( $result['max_pages'] ) ) {
				$data['max_pages'] = absint( $result['max_pages'] );
			}
			if ( isset( $result['message'] ) ) {
				$data['message'] = sanitize_text_field( (string) $result['message'] );
			}

			self::$paginate_page_url = '';
			wp_send_json_success( $data );
		}
	}
}
