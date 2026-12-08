<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Generator_Page {

	const SLUG = 'flow-assistant-seo-generate';

	private static $hook = '';

	public static function init() {
		// After the plugin menu (priority 10), so that it comes just after Settings.
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 11 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function add_menu() {
		if ( ! Access::can_generate() ) {
			return;
		}
		self::$hook = add_submenu_page(
			Settings::SLUG,
			__( 'Generate an article', 'flow-assistant-seo' ),
			__( 'Generate an article', 'flow-assistant-seo' ),
			'edit_posts',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * The three AI providers and their four main models. Model names come from
	 * the documentation of each provider (checked on 2026-09-21).
	 * They change often: the field under the choices accepts any other name.
	 * 'price': approximate public price in US dollars per million tokens (input,
	 * output), used only for the indicative cost shown in the generator. Checked
	 * on 2026-12-05; prices change, the invoice of the provider is the reference.
	 */
	public static function providers() {
		$most     = __( 'Most capable', 'flow-assistant-seo' );
		$strong   = __( 'Very capable', 'flow-assistant-seo' );
		$balanced = __( 'Balanced (recommended)', 'flow-assistant-seo' );
		$fast     = __( 'Fast and economical', 'flow-assistant-seo' );
		$stable   = __( 'Fast, economical and reliable (recommended)', 'flow-assistant-seo' );
		$paid     = __( 'Needs a paid API plan (billing enabled with Google).', 'flow-assistant-seo' );
		$busy     = __( 'Recent model: it may be busy and answer with an error. Try again later or choose another model.', 'flow-assistant-seo' );

		return array(
			array(
				'id'           => 'anthropic',
				'label'        => __( 'Claude (Anthropic)', 'flow-assistant-seo' ),
				'enabled'      => true,
				'defaultModel' => 'claude-sonnet-5',
				'models'       => array(
					array(
						'id'    => 'claude-fable-5-1',
						'label' => 'Claude Fable 5.1',
						'tier'  => $most,
						'price' => array( 10, 50 ),
					),
					array(
						'id'    => 'claude-opus-5',
						'label' => 'Claude Opus 5',
						'tier'  => $strong,
						'price' => array( 5, 25 ),
					),
					array(
						'id'    => 'claude-sonnet-5',
						'label' => 'Claude Sonnet 5',
						'tier'  => $balanced,
						'price' => array( 2, 10 ),
					),
					array(
						'id'    => 'claude-haiku-4-5-20251001',
						'label' => 'Claude Haiku 4.5',
						'tier'  => $fast,
						'price' => array( 1, 5 ),
					),
				),
			),
			array(
				'id'           => 'openai',
				'label'        => __( 'OpenAI', 'flow-assistant-seo' ),
				'enabled'      => true,
				'defaultModel' => 'gpt-5.6-terra',
				'models'       => array(
					array(
						'id'    => 'gpt-6-astra',
						'label' => 'GPT-6 Astra',
						'tier'  => $most,
						'price' => array( 10, 50 ),
					),
					array(
						'id'    => 'gpt-5.6-sol',
						'label' => 'GPT-5.6 Sol',
						'tier'  => $strong,
						'price' => array( 5, 30 ),
					),
					array(
						'id'    => 'gpt-5.6-terra',
						'label' => 'GPT-5.6 Terra',
						'tier'  => $balanced,
						'price' => array( 2, 12 ),
					),
					array(
						'id'    => 'gpt-5.6-luna',
						'label' => 'GPT-5.6 Luna',
						'tier'  => $fast,
						'price' => array( 0.2, 1.2 ),
					),
				),
			),
			array(
				'id'           => 'gemini',
				'label'        => __( 'Gemini (Google)', 'flow-assistant-seo' ),
				'enabled'      => true,
				'defaultModel' => 'gemini-3.5-flash-lite',
				'models'       => array(
					array(
						'id'    => 'gemini-3.1-pro-preview',
						'label' => 'Gemini 3.1 Pro (preview)',
						'tier'  => $most,
						'price' => array( 2, 12 ),
						'note'  => $paid,
					),
					array(
						'id'    => 'gemini-3.8-flash',
						'label' => 'Gemini 3.8 Flash',
						'tier'  => $strong,
						'price' => array( 1.5, 7.5 ),
						'note'  => $busy,
					),
					array(
						'id'    => 'gemini-3.6-flash',
						'label' => 'Gemini 3.6 Flash',
						'tier'  => $strong,
						'price' => array( 1.5, 7.5 ),
						'note'  => $busy,
					),
					array(
						'id'    => 'gemini-3.5-flash-lite',
						'label' => 'Gemini 3.5 Flash-Lite',
						'tier'  => $stable,
						'price' => array( 0.25, 1.5 ),
					),
				),
			),
		);
	}

	/**
	 * Scripts that call the AI from the browser, shared by the generator and
	 * the SEO box of the post edit screen. The key never leaves the browser.
	 */
	const AI_SCRIPTS = array( 'flow-assistant-seo-key-store', 'flow-assistant-seo-errors', 'flow-assistant-seo-prompt', 'flow-assistant-seo-retry', 'flow-assistant-seo-anthropic', 'flow-assistant-seo-openai', 'flow-assistant-seo-gemini' );

	public static function register_ai_scripts() {
		$base = FLOW_ASSISTANT_SEO_URL . 'admin/assets/js/';
		$ver  = FLOW_ASSISTANT_SEO_VERSION;
		wp_register_script( 'flow-assistant-seo-key-store', $base . 'key-store.js', array(), $ver, true );
		foreach ( array( 'errors', 'prompt', 'retry' ) as $name ) {
			wp_register_script( 'flow-assistant-seo-' . $name, $base . $name . '.js', array( 'flow-assistant-seo-key-store' ), $ver, true );
		}
		foreach ( array( 'anthropic', 'openai', 'gemini' ) as $name ) {
			wp_register_script( 'flow-assistant-seo-' . $name, $base . 'providers/' . $name . '.js', array( 'flow-assistant-seo-key-store' ), $ver, true );
		}
	}

	/**
	 * Messages about the calls to the AI providers, shared by the generator
	 * and the SEO box.
	 */
	public static function ai_texts() {
		return array(
			'cancelled'      => __( 'Generation cancelled.', 'flow-assistant-seo' ),
			'truncated'      => __( 'The article was cut off because it was too long. Choose a shorter length and try again.', 'flow-assistant-seo' ),
			'noResult'       => __( 'The AI did not return a usable article. Try again.', 'flow-assistant-seo' ),
			/* translators: 1: error code, 2: number of seconds */
			'retrying'       => __( 'The provider is busy (%1$s). New attempt in %2$s seconds... A failed attempt costs nothing.', 'flow-assistant-seo' ),
			'freeTier'       => __( 'Your account is on the free plan of the provider, which does not include this model (429). Enable billing with the provider, or choose another model.', 'flow-assistant-seo' ),
			'modelNotFound'  => __( 'This model is not available for your account (404). Choose another model.', 'flow-assistant-seo' ),
			'invalidKey'     => __( 'The provider rejected this API key. Check that it is correct and still active.', 'flow-assistant-seo' ),
			'forbidden'      => __( 'The provider denied access (403). Check the permissions of this key.', 'flow-assistant-seo' ),
			'rateLimit'      => __( 'Too many requests, or no credit left (429). Check your account with the provider.', 'flow-assistant-seo' ),
			/* translators: %s: HTTP error code */
			'serverError'    => __( 'The provider is temporarily unavailable (%s). Try again later.', 'flow-assistant-seo' ),
			/* translators: %s: HTTP error code */
			'geminiBusy'     => __( 'This Gemini model is overloaded at Google (%s), even after several attempts. Choose Gemini 3.5 Flash-Lite or another provider (Claude, OpenAI), then start again. What you entered is kept.', 'flow-assistant-seo' ),
			/* translators: %s: HTTP error code */
			'unexpected'     => __( 'Unexpected answer from the provider (%s).', 'flow-assistant-seo' ),
			'network'        => __( 'Could not reach the provider. Check your internet connection, or a firewall or security policy that blocks the request.', 'flow-assistant-seo' ),
		);
	}

	public static function enqueue( $hook ) {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}

		$base = FLOW_ASSISTANT_SEO_URL . 'admin/assets/';
		$ver  = FLOW_ASSISTANT_SEO_VERSION;

		wp_enqueue_style( 'flow-assistant-seo-admin', $base . 'css/admin.css', array(), $ver );

		self::register_ai_scripts();
		wp_register_script( 'flow-assistant-seo-connection', $base . 'js/connection-panel.js', self::AI_SCRIPTS, $ver, true );
		wp_enqueue_media();
		wp_register_script( 'flow-assistant-seo-cost', $base . 'js/cost.js', array( 'flow-assistant-seo-key-store' ), $ver, true );
		wp_register_script( 'flow-assistant-seo-generator', $base . 'js/generator.js', array( 'flow-assistant-seo-connection', 'flow-assistant-seo-cost', 'media-editor' ), $ver, true );

		$detected = Seo_Adapter::detected();
		if ( $detected && ! Seo_Adapter::fills() ) {
			/* translators: %s: name(s) of the SEO plugin(s) */
			$seo_none = sprintf( __( 'Values kept in the Flow Assistant SEO box of the article: copy them into %s with the "Copy" buttons. Automatic filling is included in the Pro version.', 'flow-assistant-seo' ), implode( ', ', $detected ) );
		} else {
			$seo_none = __( 'No supported SEO plugin detected. The values are kept in the Flow Assistant SEO box of the article.', 'flow-assistant-seo' );
		}

		$settings   = Settings::get();
		$categories = array();
		foreach ( array_slice( get_categories( array( 'hide_empty' => false ) ), 0, 200 ) as $category ) {
			$categories[] = array(
				'id'   => (int) $category->term_id,
				'name' => wp_specialchars_decode( $category->name, ENT_QUOTES ),
			);
		}

		wp_localize_script(
			'flow-assistant-seo-key-store',
			'FlowAssistantSEO',
			array(
				'userId'    => get_current_user_id(),
				'providers' => self::providers(),
				'rest'      => array(
					'url'   => Rest_Endpoints::url(),
					'nonce' => wp_create_nonce( 'wp_rest' ),
				),
				'form'      => array(
					'tone'       => $settings['tone'],
					'languages'  => Settings::languages(),
					'categories' => $categories,
				),
				'i18n'      => array_merge(
					self::ai_texts(),
					array(
						/* translators: %s: number of seconds since the start */
						'generating'     => __( 'Generating the article... %s s. Keep this page open.', 'flow-assistant-seo' ),
						'needKey'        => __( 'Save or enter your API key in the AI connection panel first.', 'flow-assistant-seo' ),
						'needModel'      => __( 'Choose a model in the AI connection panel first.', 'flow-assistant-seo' ),
						'needKeyword'    => __( 'Enter a main keyword.', 'flow-assistant-seo' ),
						'imageTitle'     => __( 'Choose the featured image', 'flow-assistant-seo' ),
						'imageUse'       => __( 'Use this image', 'flow-assistant-seo' ),
						'imageLandscape' => __( 'Please choose a landscape image (wider than tall).', 'flow-assistant-seo' ),
						'imageNone'      => __( 'None', 'flow-assistant-seo' ),
						'imageSet'       => __( 'Set as featured image', 'flow-assistant-seo' ),
						'mediaMissing'   => __( 'The media library could not be loaded. Reload the page.', 'flow-assistant-seo' ),
						'needSource'     => __( 'For a news analysis, paste the text of the news article in the "Source" field (at least 300 characters), not only the alert title.', 'flow-assistant-seo' ),
						'saving'         => __( 'Creating the draft...', 'flow-assistant-seo' ),
						/* translators: %s: error message */
						'saveError'      => __( 'The article was generated but the draft could not be created: %s. Use "Try saving again".', 'flow-assistant-seo' ),
						'done'           => __( 'Draft created. Review it before publishing.', 'flow-assistant-seo' ),
						/* translators: %s: name of the SEO plugin */
						'seoSent'        => __( 'Values written into %s', 'flow-assistant-seo' ),
						'seoNone'        => $seo_none,
						'testing'        => __( 'Testing the connection...', 'flow-assistant-seo' ),
						'modelOk'        => __( 'Listed for your key', 'flow-assistant-seo' ),
						'modelMissing'   => __( 'Not listed for this key', 'flow-assistant-seo' ),
						/* translators: %s: name of the AI provider */
						'modelMismatch'  => __( 'This model name does not belong to %s. Click one of the cards, or type a valid model name.', 'flow-assistant-seo' ),
						/* translators: %d: number of AI models available */
						'testOk'         => __( 'Connection successful. Models available: %d.', 'flow-assistant-seo' ),
						'noKey'          => __( 'Enter an API key first.', 'flow-assistant-seo' ),
						'savedLocal'     => __( 'Key saved in this browser.', 'flow-assistant-seo' ),
						'savedSession'   => __( 'Key saved for this browser session only.', 'flow-assistant-seo' ),
						'saveFailed'     => __( 'Your browser refused to store the key. Check that site data is not blocked.', 'flow-assistant-seo' ),
						'cleared'        => __( 'Key erased from this browser.', 'flow-assistant-seo' ),
						'hasKey'         => __( 'A key is saved in this browser for this provider.', 'flow-assistant-seo' ),
						'hasKeySession'  => __( 'A key is saved for this browser session only.', 'flow-assistant-seo' ),
						'hasNoKey'       => __( 'No key saved in this browser for this provider.', 'flow-assistant-seo' ),
						/* translators: 1: name of the AI model, 2: low amount, 3: high amount */
						'costEstimate'   => __( 'Estimated cost of this article with %1$s: about %2$s to %3$s, billed by your AI provider on your account. Indicative: the exact amount is on the invoice of your provider.', 'flow-assistant-seo' ),
						/* translators: 1: name of the AI model, 2: an amount (one cent) */
						'costTiny'       => __( 'Estimated cost of this article with %1$s: less than %2$s, billed by your AI provider on your account.', 'flow-assistant-seo' ),
						'costUnknown'    => __( 'No cost estimate for this model: see the price list of your AI provider.', 'flow-assistant-seo' ),
						/* translators: %s: an amount */
						'costActual'     => __( 'About %s, calculated from the tokens used and the public prices of the provider (indicative).', 'flow-assistant-seo' ),
						'costNone'       => __( 'Not available for this model.', 'flow-assistant-seo' ),
					)
				),
			)
		);

		wp_enqueue_script( 'flow-assistant-seo-connection' );
		wp_enqueue_script( 'flow-assistant-seo-generator' );
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	public static function render() {
		if ( ! Access::can_generate() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'flow-assistant-seo' ) );
		}
		delete_option( Settings::WELCOME_OPTION );
		include FLOW_ASSISTANT_SEO_DIR . 'admin/views/generator.php';
	}
}
