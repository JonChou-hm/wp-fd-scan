<?php
/**
 * Shortcode, assets and chat AJAX endpoint.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Frontend
 */
class Kinedio_Frontend {

	/**
	 * Instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Whether the current request may see agent-loop iteration counts in the chat UI and payload.
	 *
	 * Default: WP_DEBUG + WP_DEBUG_LOG and an administrator (manage_options).
	 * Override via {@see 'kinedio_chat_show_iterations_meta'}.
	 *
	 * @return bool
	 */
	public static function should_show_iterations_meta() {
		$default = defined( 'WP_DEBUG' ) && WP_DEBUG
			&& defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG
			&& current_user_can( 'manage_options' );

		return (bool) apply_filters( 'kinedio_chat_show_iterations_meta', $default );
	}

	/**
	 * Idempotency flag for chat assets (style + script + localize done once per request).
	 *
	 * @var bool
	 */
	private $assets_enqueued = false;

	/**
	 * Whether lazy floating launcher assets were enqueued on this request.
	 *
	 * @var bool
	 */
	private $lazy_assets_enqueued = false;

	/**
	 * Whether inline chat (shortcode/block) is present on this request.
	 *
	 * @var bool
	 */
	private $inline_chat_on_page = false;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		add_shortcode( 'kinedio_chat', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_floating_assets' ), 20 );
		add_filter( 'script_loader_tag', array( $this, 'add_defer_to_floating_launcher' ), 10, 2 );
		add_action( 'wp_footer', array( $this, 'maybe_render_global_floating' ), 30 );
		add_action( 'wp_ajax_kinedio_chat', array( $this, 'ajax_chat' ) );
		add_action( 'wp_ajax_nopriv_kinedio_chat', array( $this, 'ajax_chat' ) );
		add_action( 'wp_ajax_kinedio_chat_progress', array( $this, 'ajax_chat_progress' ) );
		add_action( 'wp_ajax_nopriv_kinedio_chat_progress', array( $this, 'ajax_chat_progress' ) );
		add_action( 'wp_ajax_kinedio_card_add_to_cart', array( $this, 'ajax_card_add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_kinedio_card_add_to_cart', array( $this, 'ajax_card_add_to_cart' ) );
	}

	/**
	 * Register scripts (loaded only when the shortcode is present or manually enqueued).
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_style(
			'kinedio-chat',
			KINEDIO_PLUGIN_URL . 'assets/css/chat.css',
			array(),
			KINEDIO_VERSION
		);
		wp_register_script(
			'kinedio-chat',
			KINEDIO_PLUGIN_URL . 'assets/js/chat.js',
			array( 'jquery' ),
			KINEDIO_VERSION,
			true
		);
		wp_register_script(
			'kinedio-floating-launcher',
			KINEDIO_PLUGIN_URL . 'assets/js/floating-launcher.js',
			array(),
			KINEDIO_VERSION,
			false
		);
	}

	/**
	 * Inline chat shortcode. The shortcode now renders ONLY inline mode; the floating
	 * chat is configured globally from the admin (Usage tab) and rendered via wp_footer.
	 *
	 * @param array|string $atts Attributes (or empty string when missing).
	 * @return string
	 */
	public function shortcode( $atts ) {
		Kinedio_Frontend_Options::prime_caches();

		if ( ! Kinedio_Availability::is_available_for_current_user() ) {
			$notice = Kinedio_Availability::notice_html();
			if ( '' !== $notice ) {
				wp_enqueue_style( 'kinedio-chat' );
			}
			return $notice;
		}

		if ( ! is_array( $atts ) ) {
			$atts = array();
		}
		$title_provided = array_key_exists( 'title', $atts );
		$atts           = shortcode_atts(
			array(
				'button_text'      => __( 'Send', 'kinedio-personal-shopper' ),
				'title'            => '',
				'title_fullscreen' => '',
				'title_heading'    => '3',
				'welcome_message'  => '',
				'placeholder'      => __( 'Write a message…', 'kinedio-personal-shopper' ),
			),
			$atts,
			'kinedio_chat'
		);

		$atts['position']         = 'inline';
		$atts['button_text']      = sanitize_text_field( (string) $atts['button_text'] );
		$atts['title']            = sanitize_text_field( (string) $atts['title'] );
		$atts['title_fullscreen'] = sanitize_text_field( (string) $atts['title_fullscreen'] );
		$atts['title_heading']    = max( 1, min( 6, absint( $atts['title_heading'] ) ) );
		$atts['show_title']       = $title_provided && '' !== $atts['title'];
		$atts['welcome_message']  = sanitize_textarea_field( (string) $atts['welcome_message'] );
		$atts['placeholder']      = sanitize_text_field( (string) $atts['placeholder'] );
		if ( '' === $atts['button_text'] ) {
			$atts['button_text'] = __( 'Send', 'kinedio-personal-shopper' );
		}
		if ( '' === $atts['placeholder'] ) {
			$atts['placeholder'] = __( 'Write a message…', 'kinedio-personal-shopper' );
		}

		$this->inline_chat_on_page = true;
		$this->enqueue_chat_assets();

		$kinedio_atts = $atts;
		ob_start();
		include KINEDIO_PLUGIN_DIR . 'templates/chat-container.php';
		return (string) ob_get_clean();
	}

	/**
	 * Enqueue floating-chat assets early when the global floating is going to render.
	 * Decoupled from maybe_render_global_floating() so styles land in <head> and the
	 * script appears in the footer naturally.
	 *
	 * @return void
	 */
	public function maybe_enqueue_floating_assets() {
		if ( ! class_exists( 'Kinedio_Floating_Config' ) ) {
			return;
		}
		if ( ! Kinedio_Floating_Config::is_visible_on_current_request() ) {
			return;
		}
		$this->enqueue_floating_frontend_assets();
	}

	/**
	 * Render the global floating chat at the end of the page (one launcher + closed panel).
	 *
	 * @return void
	 */
	public function maybe_render_global_floating() {
		if ( ! class_exists( 'Kinedio_Floating_Config' ) ) {
			return;
		}
		if ( ! Kinedio_Floating_Config::is_visible_on_current_request() ) {
			return;
		}

		$cfg = Kinedio_Floating_Config::get_all();

		$kinedio_atts = array(
			'position'        => 'floating',
			'title'           => '' !== $cfg['title'] ? $cfg['title'] : __( 'Product assistant', 'kinedio-personal-shopper' ),
			'button_text'     => '' !== $cfg['button_text'] ? $cfg['button_text'] : __( 'Send', 'kinedio-personal-shopper' ),
			'placeholder'     => '' !== $cfg['placeholder'] ? $cfg['placeholder'] : __( 'Write a message…', 'kinedio-personal-shopper' ),
			'welcome_message' => $cfg['welcome_message'],
		);

		$this->enqueue_floating_frontend_assets();

		if ( $this->should_use_floating_lazy_load() ) {
			$kinedio_open_label = __( 'Open chat', 'kinedio-personal-shopper' );
			include KINEDIO_PLUGIN_DIR . 'templates/floating-launcher.php';
		}

		include KINEDIO_PLUGIN_DIR . 'templates/chat-container.php';
	}

	/**
	 * Enqueue the chat style + script and emit localize/inline CSS once per request,
	 * regardless of how many entry points (shortcode, global floating) ask for them.
	 *
	 * @return void
	 */
	private function enqueue_chat_assets() {
		$this->enqueue_full_chat_assets();
	}

	/**
	 * Enqueue floating assets: lazy launcher when eligible, otherwise full chat bundle.
	 *
	 * @return void
	 */
	private function enqueue_floating_frontend_assets() {
		if ( $this->should_use_floating_lazy_load() ) {
			$this->enqueue_lazy_floating_assets();
			return;
		}
		$this->enqueue_full_chat_assets();
	}

	/**
	 * Whether the floating widget should defer chat.js until the shopper opens it.
	 *
	 * Skipped when inline chat is on the page (shortcode, block, or rendered during the request).
	 *
	 * @return bool
	 */
	private function should_use_floating_lazy_load() {
		if ( $this->inline_chat_on_page || $this->current_page_has_inline_chat() ) {
			return false;
		}

		/**
		 * Filter whether the floating widget should use deferred script loading.
		 *
		 * Deferred loading is the default: jQuery and chat.js load when the shopper opens
		 * the floating panel. It is skipped automatically when inline chat is on the page.
		 *
		 * @param bool $use_lazy Current decision.
		 */
		return (bool) apply_filters( 'kinedio_floating_lazy_load', true );
	}

	/**
	 * Detect inline chat in the current singular post content (block or shortcode).
	 *
	 * @return bool
	 */
	private function current_page_has_inline_chat() {
		if ( ! is_singular() ) {
			return false;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		if ( function_exists( 'has_block' ) && has_block( 'kinedio/chat', $post ) ) {
			return true;
		}
		return has_shortcode( $post->post_content, 'kinedio_chat' );
	}

	/**
	 * Enqueue lightweight floating launcher assets (CSS + deferred vanilla JS).
	 *
	 * @return void
	 */
	private function enqueue_lazy_floating_assets() {
		if ( ! wp_style_is( 'kinedio-chat', 'registered' ) || ! wp_script_is( 'kinedio-floating-launcher', 'registered' ) ) {
			$this->register_assets();
		}

		wp_enqueue_style( 'kinedio-chat' );
		if ( ! $this->lazy_assets_enqueued ) {
			$this->lazy_assets_enqueued = true;
			wp_add_inline_style( 'kinedio-chat', $this->build_custom_chat_css_vars() );
		}

		wp_enqueue_script( 'kinedio-floating-launcher' );

		if ( ! $this->assets_enqueued ) {
			$this->assets_enqueued = true;
			wp_localize_script( 'kinedio-floating-launcher', 'kinedioChat', $this->get_chat_localize_data() );
		}

		$script_urls   = $this->get_jquery_script_urls_for_lazy_load();
		$script_urls[] = add_query_arg( 'ver', KINEDIO_VERSION, KINEDIO_PLUGIN_URL . 'assets/js/chat.js' );

		wp_localize_script(
			'kinedio-floating-launcher',
			'kinedioFloatingLauncher',
			array(
				'lazyLoad'      => true,
				'scriptUrls'    => $script_urls,
				'chatScriptUrl' => add_query_arg( 'ver', KINEDIO_VERSION, KINEDIO_PLUGIN_URL . 'assets/js/chat.js' ),
				'scriptVersion' => KINEDIO_VERSION,
			)
		);
	}

	/**
	 * Enqueue the full chat bundle (jQuery + chat.js) and localize kinedioChat.
	 *
	 * @return void
	 */
	private function enqueue_full_chat_assets() {
		if ( $this->lazy_assets_enqueued ) {
			wp_dequeue_script( 'kinedio-floating-launcher' );
			$this->lazy_assets_enqueued = false;
		}

		// Dynamic block rendering in template-canvas can run before wp_enqueue_scripts.
		// Ensure handles are registered before enqueue/localize in that execution path.
		if ( ! wp_style_is( 'kinedio-chat', 'registered' ) || ! wp_script_is( 'kinedio-chat', 'registered' ) ) {
			$this->register_assets();
		}

		wp_enqueue_style( 'kinedio-chat' );
		wp_enqueue_script( 'kinedio-chat' );
		if ( $this->assets_enqueued ) {
			return;
		}
		$this->assets_enqueued = true;
		wp_add_inline_style( 'kinedio-chat', $this->build_custom_chat_css_vars() );

		wp_localize_script(
			'kinedio-chat',
			'kinedioChat',
			$this->get_chat_localize_data()
		);
	}

	/**
	 * Localized configuration for the storefront chat script.
	 *
	 * @return array<string,mixed>
	 */
	private function get_chat_localize_data() {
		$show_iterations_meta = self::should_show_iterations_meta();

		return array(
			'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
			'nonce'                => wp_create_nonce( 'kinedio_chat' ),
			'progressNonce'        => wp_create_nonce( 'kinedio_chat_progress' ),
			'cardNonce'            => wp_create_nonce( 'kinedio_card_add_to_cart' ),
			'showIterationsMeta'   => $show_iterations_meta,
			'turnProgressEnabled'  => Kinedio_Turn_Progress::is_enabled(),
			'mentionResultCounts'  => (bool) get_option( 'kinedio_mention_result_counts', true ),
			'turnProgressInterval' => (int) apply_filters( 'kinedio_turn_progress_poll_interval_ms', 400 ),
			'speechLang'           => $this->get_speech_recognition_lang(),
			'strings'              => array(
				'errorGeneric'                           => __( 'Something went wrong. Please wait a few seconds and try again.', 'kinedio-personal-shopper' ),
				'errorNetwork'                           => __( 'Connection missing or unstable. Check your network and try again.', 'kinedio-personal-shopper' ),
				'errorSession'                           => Kinedio_Chat_User_Messages::nonce_invalid(),
				'errorAssistantRetry'                    => __( 'We could not process the request. Please try again; if the problem persists, reload the page.', 'kinedio-personal-shopper' ),
				'errorRateLimitedFew'                    => __( 'Too many requests. Please try again in a few seconds.', 'kinedio-personal-shopper' ),
				/* translators: %d: seconds until the shopper can send another message */
				'errorRateLimitedSeconds'                => __( 'Too many requests. Please try again in %d seconds.', 'kinedio-personal-shopper' ),
				'viewProduct'                            => __( 'View product', 'kinedio-personal-shopper' ),
				'exploreInStore'                         => __( 'Explore in the store', 'kinedio-personal-shopper' ),
				/* translators: appended (visually hidden) to links that open in a new browser tab. */
				'newTabHint'                             => __( '(opens in a new tab)', 'kinedio-personal-shopper' ),
				'defaultTitle'                           => __( 'Product assistant', 'kinedio-personal-shopper' ),
				'iterationsLabel'                        => __( 'Iterations:', 'kinedio-personal-shopper' ),
				'ariaExpandFullscreen'                   => __( 'Expand chat to fullscreen', 'kinedio-personal-shopper' ),
				'ariaExitFullscreen'                     => __( 'Exit fullscreen chat', 'kinedio-personal-shopper' ),
				'announceFullscreenOn'                   => __( 'Fullscreen view active. Press Escape to exit.', 'kinedio-personal-shopper' ),
				'announceFullscreenOff'                  => __( 'Fullscreen view closed.', 'kinedio-personal-shopper' ),
				'ariaOpenChat'                           => __( 'Open chat', 'kinedio-personal-shopper' ),
				'ariaCloseChat'                          => __( 'Close chat', 'kinedio-personal-shopper' ),
				'cardAddToCart'                          => __( 'Add to cart', 'kinedio-personal-shopper' ),
				'cardAddToCartLoading'                   => __( 'Adding…', 'kinedio-personal-shopper' ),
				'cardAddToCartSuccess'                   => __( 'Added to cart', 'kinedio-personal-shopper' ),
				'cardAddToCartError'                     => __( 'Could not add to cart. Please try again.', 'kinedio-personal-shopper' ),
				/* translators: %s: product title */
				'cardAddedAnnounce'                      => __( '%s added to cart', 'kinedio-personal-shopper' ),
				/* translators: %s: product title */
				'cardAddFailedAnnounce'                  => __( 'Could not add %s to cart', 'kinedio-personal-shopper' ),
				'cardAddToCartStale'                     => __( 'Card no longer active', 'kinedio-personal-shopper' ),
				'cardAddToCartStaleVariationTooltip'     => __( 'You picked a different option: use the updated card below.', 'kinedio-personal-shopper' ),
				'cardAddToCartStaleLockedTooltip'        => __( 'Ask the assistant again to add this product.', 'kinedio-personal-shopper' ),
				'progressThinking'                       => __( 'Thinking…', 'kinedio-personal-shopper' ),
				'progressToolGeneric'                    => __( 'Working on your request…', 'kinedio-personal-shopper' ),
				'progressSearchCatalog'                  => __( 'Searching the catalog…', 'kinedio-personal-shopper' ),
				/* translators: %d: number of products found */
				'progressSearchCatalogCount'             => __( 'Found %d products…', 'kinedio-personal-shopper' ),
				'progressGetProductRecommendations'      => __( 'Finding recommendations…', 'kinedio-personal-shopper' ),
				/* translators: %d: number of products */
				'progressGetProductRecommendationsCount' => __( 'Found %d recommendations…', 'kinedio-personal-shopper' ),
				'progressGetProductDetails'              => __( 'Loading product details…', 'kinedio-personal-shopper' ),
				'progressGetCart'                        => __( 'Checking your cart…', 'kinedio-personal-shopper' ),
				/* translators: %d: number of cart items */
				'progressGetCartCount'                   => __( 'Cart has %d items…', 'kinedio-personal-shopper' ),
				'progressAddToCart'                      => __( 'Adding to cart…', 'kinedio-personal-shopper' ),
				'progressModifyCartItem'                 => __( 'Updating your cart…', 'kinedio-personal-shopper' ),
				'progressClearCart'                      => __( 'Clearing the cart…', 'kinedio-personal-shopper' ),
				'progressResolveVariation'               => __( 'Checking product options…', 'kinedio-personal-shopper' ),
				'progressListTaxonomies'                 => __( 'Loading store categories…', 'kinedio-personal-shopper' ),
				'progressFinalizeShopReply'              => __( 'Preparing the reply…', 'kinedio-personal-shopper' ),
				'ariaStartDictation'                     => __( 'Dictate message', 'kinedio-personal-shopper' ),
				'ariaStopDictation'                      => __( 'Stop dictation', 'kinedio-personal-shopper' ),
				'voiceListening'                         => __( 'Listening…', 'kinedio-personal-shopper' ),
				'voiceErrorGeneric'                      => __( 'Dictation is unavailable. You can still type.', 'kinedio-personal-shopper' ),
				'voiceErrorPermission'                   => __( 'Allow microphone access to dictate, or type your message.', 'kinedio-personal-shopper' ),
				'voiceErrorNetwork'                      => __( 'Dictation needs a network connection. You can still type.', 'kinedio-personal-shopper' ),
				'voiceErrorCapture'                      => __( 'Could not access the microphone. You can still type.', 'kinedio-personal-shopper' ),
			),
		);
	}

	/**
	 * BCP 47 language tag for the browser Web Speech API.
	 *
	 * @return string
	 */
	private function get_speech_recognition_lang() {
		$locale = preg_replace( '/@.*$/', '', (string) determine_locale() );
		$parts  = array_values( array_filter( explode( '_', str_replace( '-', '_', $locale ) ) ) );
		$lang   = isset( $parts[0] ) ? strtolower( (string) $parts[0] ) : 'en';
		if ( isset( $parts[1] ) ) {
			return $lang . '-' . strtoupper( (string) $parts[1] );
		}
		return $lang;
	}

	/**
	 * Resolve a registered script URL (absolute, with version query arg).
	 *
	 * @param string $handle Script handle.
	 * @return string
	 */
	private function get_registered_script_url( $handle ) {
		$scripts = wp_scripts();
		if ( ! $scripts || ! isset( $scripts->registered[ $handle ] ) ) {
			return '';
		}

		$registered = $scripts->registered[ $handle ];
		if ( empty( $registered->src ) ) {
			return '';
		}

		$src = (string) $registered->src;
		if ( str_starts_with( $src, '//' ) ) {
			$src = ( is_ssl() ? 'https:' : 'http:' ) . $src;
		} elseif ( ! preg_match( '#^(https?:)?//#', $src ) ) {
			$src = $scripts->base_url . $src;
		}

		if ( ! empty( $registered->ver ) ) {
			$src = add_query_arg( 'ver', $registered->ver, $src );
		}

		return esc_url_raw( $src );
	}

	/**
	 * Returns jQuery script URLs for dynamic loading (core + migrate when registered).
	 *
	 * @return string[]
	 */
	private function get_jquery_script_urls_for_lazy_load() {
		if ( function_exists( 'wp_scripts' ) ) {
			wp_scripts();
		}

		$urls = array();
		foreach ( array( 'jquery-core', 'jquery-migrate' ) as $handle ) {
			$url = $this->get_registered_script_url( $handle );
			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}

		return $urls;
	}

	/**
	 * Add defer to the lightweight floating launcher script (lazy mode).
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public function add_defer_to_floating_launcher( $tag, $handle ) {
		if ( 'kinedio-floating-launcher' !== $handle || ! $this->lazy_assets_enqueued ) {
			return $tag;
		}
		if ( false !== strpos( $tag, ' defer' ) ) {
			return $tag;
		}
		return str_replace( ' src=', ' defer src=', $tag );
	}

	/**
	 * AJAX: run a single agent turn.
	 *
	 * @return void
	 */
	public function ajax_chat() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'kinedio_chat' ) ) {
			wp_send_json_error(
				array(
					'message' => Kinedio_Chat_User_Messages::nonce_invalid(),
					'code'    => 'invalid_session',
				),
				403
			);
		}

		if ( ! Kinedio_Availability::is_available_for_current_user() ) {
			Kinedio_Availability::log_chat_unavailable_rejection();
			wp_send_json_error(
				array(
					'message' => Kinedio_Availability::ajax_error_message(),
					'code'    => Kinedio_Availability::blocked_reason() ? Kinedio_Availability::blocked_reason() : 'unavailable',
				),
				503
			);
		}

		$limiter = new Kinedio_Rate_Limiter();
		$check   = $limiter->check( 'chat' );
		if ( empty( $check['allowed'] ) ) {
			$retry_after = isset( $check['retry_after'] ) ? max( 1, (int) $check['retry_after'] ) : 1;
			if ( class_exists( 'Kinedio_Turn_Logger' ) && method_exists( 'Kinedio_Turn_Logger', 'log_rate_limited' ) ) {
				Kinedio_Turn_Logger::log_rate_limited(
					array(
						'action'      => 'chat',
						'user_id'     => get_current_user_id(),
						'retry_after' => $retry_after,
					)
				);
			}
			if ( ! headers_sent() ) {
				header( 'Retry-After: ' . $retry_after );
			}
			wp_send_json_error(
				array(
					'message'     => Kinedio_Chat_User_Messages::rate_limited( $retry_after ),
					'code'        => 'rate_limited',
					'retry_after' => $retry_after,
				),
				429
			);
		}

		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		if ( '' === $message ) {
			wp_send_json_error(
				array(
					'message' => Kinedio_Chat_User_Messages::empty_message(),
					'code'    => 'empty_message',
				),
				400
			);
		}

		$history = array();
		if ( ! empty( $_POST['history'] ) ) {
			// Nonce verified above. Structured round-trip state: the decoded array is validated/sanitized field-by-field
			// during hydration (Kinedio_Agent_Loop::sanitize_client_history_for_turn); it is only sent to the model, never echoed.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded JSON is validated/sanitized field-by-field before use (context hydration and the agent loop) and is only sent to the Anthropic API, never echoed to output.
			$raw = is_string( $_POST['history'] ) ? wp_unslash( $_POST['history'] ) : '';
			$dec = '' !== $raw ? json_decode( $raw, true ) : null;
			if ( is_array( $dec ) ) {
				$history = $dec;
			}
		}

		$catalog_session = null;
		if ( ! empty( $_POST['catalog_session'] ) && is_string( $_POST['catalog_session'] ) ) {
			// Nonce verified above. Structured round-trip state: validated/sanitized field-by-field during hydration
			// (Kinedio_Agent_Context::hydrate_catalog_session_from_client). Must stay raw here so the inner filters_json string survives json_decode.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded JSON is validated/sanitized field-by-field before use (context hydration and the agent loop) and is only sent to the Anthropic API, never echoed to output.
			$raw_cs = wp_unslash( $_POST['catalog_session'] );
			$dec_cs = json_decode( $raw_cs, true );
			if ( is_array( $dec_cs ) ) {
				$catalog_session = $dec_cs;
			}
		}

		$products_context = null;
		if ( ! empty( $_POST['products_context'] ) && is_string( $_POST['products_context'] ) ) {
			// Nonce verified above. Structured round-trip state: validated/sanitized field-by-field during hydration
			// (Kinedio_Agent_Context::hydrate_products_context_from_client / sanitize_cart_snapshot).
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded JSON is validated/sanitized field-by-field before use (context hydration and the agent loop) and is only sent to the Anthropic API, never echoed to output.
			$raw_pc = wp_unslash( $_POST['products_context'] );
			$dec_pc = json_decode( $raw_pc, true );
			if ( is_array( $dec_pc ) ) {
				$products_context = $dec_pc;
			}
		}

		if ( ! function_exists( 'wc_load_cart' ) ) {
			include_once WC_ABSPATH . 'includes/wc-cart-functions.php';
		}
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}

		$progress_token = null;
		if ( ! empty( $_POST['client_turn_token'] ) && is_string( $_POST['client_turn_token'] ) ) {
			$progress_token = sanitize_text_field( wp_unslash( $_POST['client_turn_token'] ) );
		}

		$handler = new Kinedio_Chat_Handler();
		$result  = $handler->run_turn( $message, $history, $catalog_session, $products_context, $progress_token );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => Kinedio_Chat_User_Messages::for_wp_error( $result ),
					'code'    => $result->get_error_code(),
				),
				500
			);
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: poll turn progress (lightweight transient read).
	 *
	 * @return void
	 */
	public function ajax_chat_progress() {
		if ( ! Kinedio_Turn_Progress::is_enabled() ) {
			wp_send_json_success(
				array(
					'enabled' => false,
					'state'   => null,
				)
			);
		}

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'kinedio_chat_progress' ) ) {
			wp_send_json_error(
				array(
					'message' => Kinedio_Chat_User_Messages::nonce_invalid(),
					'code'    => 'invalid_session',
				),
				403
			);
		}

		$token = '';
		if ( ! empty( $_POST['client_turn_token'] ) && is_string( $_POST['client_turn_token'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Kinedio_Turn_Progress::sanitize_client_token().
			$token = Kinedio_Turn_Progress::sanitize_client_token( wp_unslash( $_POST['client_turn_token'] ) );
		}

		if ( '' === $token ) {
			wp_send_json_success(
				array(
					'enabled' => true,
					'state'   => null,
				)
			);
		}

		wp_send_json_success(
			array(
				'enabled' => true,
				'state'   => Kinedio_Turn_Progress::read_state( $token ),
			)
		);
	}

	/**
	 * AJAX: storefront card "Add to cart".
	 *
	 * Simple products can be added from any storefront card; variable products require a variation
	 * confirmed in the chat session. Validates the request, adds to WooCommerce cart, and returns
	 * native WC fragments so storefront mini-cart widgets refresh inline.
	 *
	 * @return void
	 */
	public function ajax_card_add_to_cart() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'kinedio_card_add_to_cart' ) ) {
			wp_send_json_error(
				array(
					'message' => Kinedio_Chat_User_Messages::nonce_invalid(),
					'code'    => 'invalid_session',
				),
				403
			);
		}

		if ( (bool) get_option( 'kinedio_catalog_only_mode', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Cart actions are disabled on this store.', 'kinedio-personal-shopper' ),
					'code'    => 'catalog_only',
				),
				403
			);
		}

		$limiter = new Kinedio_Rate_Limiter();
		$check   = $limiter->check( 'card_add_to_cart' );
		if ( empty( $check['allowed'] ) ) {
			$retry_after = isset( $check['retry_after'] ) ? max( 1, (int) $check['retry_after'] ) : 1;
			if ( ! headers_sent() ) {
				header( 'Retry-After: ' . $retry_after );
			}
			wp_send_json_error(
				array(
					'message'     => Kinedio_Chat_User_Messages::rate_limited( $retry_after ),
					'code'        => 'rate_limited',
					'retry_after' => $retry_after,
				),
				429
			);
		}

		$product_id   = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$variation_id = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
		$quantity     = isset( $_POST['quantity'] ) ? max( 1, min( 99, absint( wp_unslash( $_POST['quantity'] ) ) ) ) : 1;

		if ( $product_id <= 0 ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid product.', 'kinedio-personal-shopper' ),
					'code'    => 'invalid_product',
				),
				400
			);
		}

		if ( ! function_exists( 'wc_load_cart' ) ) {
			include_once WC_ABSPATH . 'includes/wc-cart-functions.php';
		}
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! WC()->cart ) {
			wp_send_json_error(
				array(
					'message' => __( 'Cart is not available right now. Please try again.', 'kinedio-personal-shopper' ),
					'code'    => 'cart_unavailable',
				),
				500
			);
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== get_post_status( $product_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid product.', 'kinedio-personal-shopper' ),
					'code'    => 'invalid_product',
				),
				400
			);
		}
		if ( 'hidden' === $product->get_catalog_visibility() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid product.', 'kinedio-personal-shopper' ),
					'code'    => 'invalid_product',
				),
				400
			);
		}

		$card_context = $this->build_card_request_context();

		$auth = $this->authorize_card_add_to_cart( $product_id, $variation_id, $card_context );
		if ( is_wp_error( $auth ) ) {
			$status = (int) ( $auth->get_error_data( 'status' ) ?? 403 );
			if ( $status < 400 || $status > 599 ) {
				$status = 403;
			}
			wp_send_json_error(
				array(
					'message' => $auth->get_error_message(),
					'code'    => $auth->get_error_code(),
				),
				$status
			);
		}

		$variation_attributes = array();
		if ( $product->is_type( 'variable' ) ) {
			if ( $variation_id <= 0 ) {
				wp_send_json_error(
					array(
						'message' => __( 'Please choose product options before adding to the cart.', 'kinedio-personal-shopper' ),
						'code'    => 'variation_required',
					),
					400
				);
			}
			$vp = wc_get_product( $variation_id );
			if ( ! $vp || ! $vp->is_type( 'variation' ) || (int) $vp->get_parent_id() !== $product_id ) {
				wp_send_json_error(
					array(
						'message' => __( 'Invalid product variant.', 'kinedio-personal-shopper' ),
						'code'    => 'invalid_variation',
					),
					400
				);
			}
			if ( ! $vp->is_purchasable() || ! $vp->is_in_stock() ) {
				wp_send_json_error(
					array(
						'message' => __( 'This item is not currently available.', 'kinedio-personal-shopper' ),
						'code'    => 'not_available',
					),
					409
				);
			}
			$attrs = $vp->get_variation_attributes();
			// "Any" variations leave per-taxonomy slugs empty: WooCommerce then requires the shopper's
			// concrete choice at add-to-cart time. Recover it from the variation resolved in chat
			// (round-tripped via products_context), otherwise the add silently fails (add_failed).
			$resolved_attrs = $card_context->get_resolved_variation_link_attributes_for_product( $product_id );
			if ( is_array( $attrs ) ) {
				foreach ( $attrs as $tax_name => $term_slug ) {
					$key_attr = 0 === strpos( $tax_name, 'attribute_' ) ? $tax_name : 'attribute_' . $tax_name;
					$slug     = (string) $term_slug;
					if ( '' === $slug ) {
						$taxonomy = substr( $key_attr, strlen( 'attribute_' ) );
						if ( isset( $resolved_attrs[ $taxonomy ] ) ) {
							$slug = (string) $resolved_attrs[ $taxonomy ];
						}
					}
					if ( '' === $slug ) {
						continue;
					}
					$variation_attributes[ $key_attr ] = $slug;
				}
			}
		} else {
			$variation_id = 0;
			if ( ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				wp_send_json_error(
					array(
						'message' => __( 'This item is not currently available.', 'kinedio-personal-shopper' ),
						'code'    => 'not_available',
					),
					409
				);
			}
		}

		try {
			$cart_item_key = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation_attributes );
		} catch ( Exception $e ) {
			self::log_card_add_to_cart_failure( $product_id, $variation_id, $quantity, $variation_attributes, $e->getMessage() );
			wp_send_json_error(
				array(
					'message' => __( 'Could not add to cart. Please try again.', 'kinedio-personal-shopper' ),
					'code'    => 'add_failed',
				),
				500
			);
		}

		if ( ! $cart_item_key ) {
			self::log_card_add_to_cart_failure( $product_id, $variation_id, $quantity, $variation_attributes, '' );
			wp_send_json_error(
				array(
					'message' => __( 'Could not add to cart. Please try again.', 'kinedio-personal-shopper' ),
					'code'    => 'add_failed',
				),
				500
			);
		}

		$response = array(
			'ok'           => true,
			'line_key'     => (string) $cart_item_key,
			'product_id'   => $product_id,
			'variation_id' => $variation_id,
			'quantity'     => $quantity,
			'cart_count'   => (int) WC()->cart->get_cart_contents_count(),
			'cart_hash'    => (string) WC()->cart->get_cart_hash(),
			'cart_url'     => (string) wc_get_cart_url(),
			'checkout_url' => (string) wc_get_checkout_url(),
		);

		$fragments = Kinedio_Cart_Fragments::get_refreshed();
		if ( ! empty( $fragments ) ) {
			$response['fragments'] = $fragments;
		}

		wp_send_json_success( $response );
	}

	/**
	 * Diagnostic logging for failed inline card add-to-cart (WC()->cart->add_to_cart returned false
	 * or threw). WooCommerce records the real reason in error notices, which the AJAX response drops;
	 * this surfaces those notices (plus any exception message) to debug.log so the cause is visible.
	 *
	 * Gated on WP_DEBUG + WP_DEBUG_LOG (and a filter), so it is silent on production by default.
	 *
	 * @param int    $product_id           Parent product ID.
	 * @param int    $variation_id         Variation ID (0 for simple).
	 * @param int    $quantity             Quantity requested.
	 * @param array  $variation_attributes Attributes passed to add_to_cart.
	 * @param string $exception_message    Exception message when add_to_cart threw, else ''.
	 * @return void
	 */
	private static function log_card_add_to_cart_failure( $product_id, $variation_id, $quantity, array $variation_attributes, $exception_message ) {
		$default = defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		if ( ! (bool) apply_filters( 'kinedio_debug_log_card_add_to_cart', $default ) ) {
			return;
		}

		$notices = array();
		if ( function_exists( 'wc_get_notices' ) ) {
			$raw = wc_get_notices( 'error' );
			if ( is_array( $raw ) ) {
				foreach ( $raw as $n ) {
					$notices[] = is_array( $n ) && isset( $n['notice'] ) ? wp_strip_all_tags( (string) $n['notice'] ) : wp_strip_all_tags( (string) $n );
				}
			}
		}

		$snapshot = array(
			'event'                => 'card_add_to_cart_failed',
			'product_id'           => (int) $product_id,
			'variation_id'         => (int) $variation_id,
			'quantity'             => (int) $quantity,
			'variation_attributes' => $variation_attributes,
			'exception'            => (string) $exception_message,
			'wc_error_notices'     => $notices,
		);

		$json = wp_json_encode( $snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			$json = '{"event":"card_add_to_cart_failed","json":"encode_failed"}';
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG_LOG / explicit filter.
		error_log( '[kinedio-personal-shopper] ' . $json );
	}

	/**
	 * Build an agent context hydrated from the request's products_context (inline card add-to-cart).
	 *
	 * Caller must verify the nonce before invoking this (done in ajax_card_add_to_cart).
	 *
	 * @return Kinedio_Agent_Context
	 */
	private function build_card_request_context() {
		$context = new Kinedio_Agent_Context();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in ajax_card_add_to_cart.
		if ( isset( $_POST['products_context'] ) ) {
			// Nonce verified in ajax_card_add_to_cart. Structured round-trip state: validated/sanitized field-by-field
			// during hydration (Kinedio_Agent_Context::hydrate_products_context_from_client).
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded JSON is validated/sanitized field-by-field before use (context hydration and the agent loop) and is only sent to the Anthropic API, never echoed to output.
			$raw = wp_unslash( $_POST['products_context'] );
			if ( is_string( $raw ) && '' !== $raw ) {
				$decoded = json_decode( $raw, true );
				if ( is_array( $decoded ) ) {
					$context->hydrate_products_context_from_client( $decoded );
				}
			}
		}
		return $context;
	}

	/**
	 * Server-side gate for storefront card quick-add.
	 *
	 * Simple products are allowed without decision_unlocked. Variable parents require
	 * decision_unlocked and the exact variation_id confirmed via resolve_variation.
	 *
	 * @param int                        $product_id   Parent product ID.
	 * @param int                        $variation_id Variation ID (0 for simple).
	 * @param Kinedio_Agent_Context|null $context      Context hydrated from the request (built here when null).
	 * @return true|WP_Error
	 */
	private function authorize_card_add_to_cart( $product_id, $variation_id, ?Kinedio_Agent_Context $context = null ) {
		$product_id   = absint( $product_id );
		$variation_id = absint( $variation_id );

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error(
				'invalid_product',
				__( 'Invalid product.', 'kinedio-personal-shopper' ),
				array( 'status' => 400 )
			);
		}

		if ( ! $product->is_type( 'variable' ) ) {
			if ( $variation_id > 0 ) {
				return new WP_Error(
					'invalid_variation',
					__( 'Invalid product variant.', 'kinedio-personal-shopper' ),
					array( 'status' => 400 )
				);
			}
			return true;
		}

		if ( null === $context ) {
			$context = $this->build_card_request_context();
		}

		if ( ! $context->is_product_decision_unlocked( $product_id ) ) {
			return new WP_Error(
				'decision_locked',
				__( 'Quick add from chat is not available for this product yet. Ask the assistant about it first.', 'kinedio-personal-shopper' ),
				array( 'status' => 403 )
			);
		}

		$allowed_vid = $context->get_resolved_variation_id_for_product( $product_id );
		if ( $allowed_vid <= 0 || $allowed_vid !== $variation_id ) {
			return new WP_Error(
				'variation_not_confirmed',
				__( 'This variant was not confirmed in the chat session.', 'kinedio-personal-shopper' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * CSS variables built from the Appearance settings.
	 *
	 * @return string
	 */
	private function build_custom_chat_css_vars() {
		$map        = array(
			'--kinedio-primary'            => get_option( 'kinedio_color_primary', '' ),
			'--kinedio-link'               => get_option( 'kinedio_color_link', '' ),
			'--kinedio-success'            => get_option( 'kinedio_color_success', '' ),
			'--kinedio-inline-title-color' => get_option( 'kinedio_color_inline_title', '' ),
			'--kinedio-header'             => get_option( 'kinedio_color_header', '' ),
			'--kinedio-button'             => get_option( 'kinedio_color_button', '' ),
			'--kinedio-header-text'        => get_option( 'kinedio_color_header_text', '' ),
			'--kinedio-user-bubble'        => get_option( 'kinedio_color_user_bubble', '#4f5bd5' ),
			'--kinedio-user-bubble-text'   => get_option( 'kinedio_color_user_bubble_text', '#ffffff' ),
			'--kinedio-button-text'        => get_option( 'kinedio_color_button_text', '' ),
			'--kinedio-button-hover'       => get_option( 'kinedio_color_button_hover', '' ),
			'--kinedio-button-hover-text'  => get_option( 'kinedio_color_button_hover_text', '' ),
		);
		$btn_radius = absint( get_option( 'kinedio_button_radius', 24 ) );
		$win_radius = absint( get_option( 'kinedio_window_radius', 12 ) );
		$font_size  = (string) get_option( 'kinedio_font_size_base', '' );
		$align      = is_string( get_option( 'kinedio_inline_title_align', 'left' ) )
			? sanitize_key( get_option( 'kinedio_inline_title_align', 'left' ) )
			: 'left';
		if ( ! in_array( $align, array( 'left', 'center', 'right' ), true ) ) {
			$align = 'left';
		}
		$css = ':root{';
		foreach ( $map as $var => $value ) {
			$hex = sanitize_hex_color( (string) $value );
			if ( $hex ) {
				$css .= $var . ':' . $hex . ';';
			}
		}
		if ( preg_match( '/^(\d+(?:\.\d+)?)rem$/', $font_size ) ) {
			$css .= '--kinedio-font-size-base:' . $font_size . ';';
		}
		$css .= '--kinedio-inline-title-align:' . $align . ';';
		$css .= '--kinedio-button-radius:' . max( 0, min( 200, $btn_radius ) ) . 'px;';
		$css .= '--kinedio-window-radius:' . max( 0, min( 200, $win_radius ) ) . 'px;';
		$css .= '}';
		return $css;
	}
}
