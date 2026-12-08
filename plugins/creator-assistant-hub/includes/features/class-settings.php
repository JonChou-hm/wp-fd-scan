<?php
/**
 * Settings.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features;

use Closure;
use CreatorAssistantHub\Assets\Backend;
use CreatorAssistantHub\Clients\OpenAi_Client;
use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Collection_Names;
use CreatorAssistantHub\Utils\Language_Helper;
use CreatorAssistantHub\Utils\Settings_Tabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class responsible for managing the Creator Assistant Hub settings.
 */
class Settings {
	const OPTION_GROUP     = 'creator_assistant_hub_settings';
	const OPTION_NAME      = 'creator_assistant_hub_options';
	const MENU_SLUG        = 'creator-assistant-hub';
	const PAGE             = 'creator-assistant-hub';
	const TOS_SECTION      = 'creator_assistant_hub_tos_section';
	const OPENAI_SECTION   = 'creator_assistant_hub_openai_section';
	const QDRANT_SECTION   = 'creator_assistant_hub_qdrant_section';
	const CACHE_SECTION    = 'creator_assistant_hub_cache_section';
	const TOOLS_SECTION    = 'creator_assistant_hub_tools_section';
	const SERVICES_SECTION = 'creator_assistant_hub_services_section';

	const OPENAI_API_KEY_FIELD   = 'openai_api_key';
	const QDRANT_API_KEY_FIELD   = 'qdrant_api_key';
	const QDRANT_ENDPOINT_FIELD  = 'qdrant_endpoint';
	const CACHE_EXPIRATION_FIELD = 'cache_expiration';
	const ACCEPT_TOS_FIELD       = 'accept_tos';

	/**
	 * Absolute path to the main plugin file, used to resolve asset URLs.
	 *
	 * @var string
	 */
	private static string $plugin_file = '';

	/**
	 * Initialize the settings page.
	 *
	 * @param string $plugin_file Absolute path to the main plugin file.
	 *
	 * @return void
	 */
	public static function init( string $plugin_file ): void {
		self::$plugin_file = $plugin_file;

		add_action( 'admin_menu', Closure::fromCallable( array( __CLASS__, 'add_settings_page' ) ) );
		add_action( 'admin_init', Closure::fromCallable( array( __CLASS__, 'require_tos_acceptance' ) ) );
		add_action( 'admin_init', Closure::fromCallable( array( __CLASS__, 'register_settings' ) ) );
		add_action( 'admin_init', Closure::fromCallable( array( __CLASS__, 'register_assets' ) ) );
		add_action( 'wp_ajax_creator_assistant_hub_reset_all', Closure::fromCallable( array( __CLASS__, 'handle_ajax_reset_all' ) ) );
		add_action( 'wp_ajax_creator_assistant_hub_force_reindex', Closure::fromCallable( array( __CLASS__, 'handle_ajax_force_reindex' ) ) );
		add_action( 'wp_ajax_creator_assistant_hub_regenerate_namespace', Closure::fromCallable( array( __CLASS__, 'handle_ajax_regenerate_namespace' ) ) );

		// The Qdrant self-test is a developer diagnostic: register it only when
		// WP_DEBUG is enabled so it is never reachable on production sites.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			add_action( 'wp_ajax_creator_assistant_hub_qdrant_selftest', Closure::fromCallable( array( __CLASS__, 'handle_ajax_qdrant_selftest' ) ) );
		}
	}

	/**
	 * Registers the admin-settings script and style so they are available for enqueueing.
	 *
	 * The actual screen binding (enqueue_on_screen) is done in add_settings_page() where
	 * the page-hook suffix returned by add_menu_page() is available.
	 *
	 * @return void
	 */
	private static function register_assets(): void {
		// The shared tab assets are declared as dependencies, so binding this one
		// handle to the screen pulls them in too.
		Backend::register_script( self::$plugin_file, 'creator-assistant-hub__admin-settings', 'admin-settings.js', array( Settings_Tabs::ASSET_HANDLE ), array( 'strategy' => 'defer' ) );
		Backend::register_style( self::$plugin_file, 'creator-assistant-hub__admin-settings', 'admin-settings.css', array( Settings_Tabs::ASSET_HANDLE ) );

		// Localise AJAX URL and nonce for the Tools tab buttons.
		wp_localize_script(
			'creator-assistant-hub__admin-settings',
			'caHubTools',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'creator_assistant_hub_tools' ),
				'i18n'    => array(
					'confirmReset'      => __( 'This will permanently delete all Qdrant vector collections and remove all vectorization timestamps. All content will be re-indexed from scratch by the hourly cron. This cannot be undone. Continue?', 'creator-assistant-hub' ),
					'confirmRegenerate' => __( 'This gives this site a new Qdrant namespace. Every collection gets a new name and starts empty, and all content is re-indexed by the hourly cron. The old collections are left in Qdrant, where you can delete them. Continue?', 'creator-assistant-hub' ),
					'confirmReindex'    => __( 'This will clear all vectorization timestamps. Existing Qdrant vectors stay in place and are replaced post by post as the hourly cron runs. Continue?', 'creator-assistant-hub' ),
					'working'           => __( 'Working\u2026', 'creator-assistant-hub' ),
					'error'             => __( 'An unexpected error occurred. Please try again.', 'creator-assistant-hub' ),
				),
			)
		);
	}

	/**
	 * Add a settings page under a Settings menu.
	 *
	 * The hook suffix returned by add_menu_page() is used directly to bind the
	 * admin-settings assets to this screen, avoiding a hardcoded string.
	 *
	 * @return void
	 */
	private static function add_settings_page(): void {
		// Use the custom SVG icon from assets/icon.svg.
		// The icon uses black fills so WordPress can apply its CSS color-scheme
		// filters (desaturate + tint) depending on the active admin palette.
		$icon = plugin_dir_path( self::$plugin_file ) . 'assets/menu-icon.svg';
		if ( ! file_exists( $icon ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- Local plugin asset, not a remote request.
		$icon_data = file_get_contents( $icon );
		if ( false === $icon_data ) {
			return;
		}

		$icon = 'data:image/svg+xml;base64,' . base64_encode( $icon_data );

		$page_hook = add_menu_page(
			__( 'Creator Assistant', 'creator-assistant-hub' ),
			__( 'Creator Assistant', 'creator-assistant-hub' ),
			'manage_options',
			self::MENU_SLUG,
			'',
			$icon,
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Creator Assistant Hub - Configuration', 'creator-assistant-hub' ),
			__( 'Hub', 'creator-assistant-hub' ),
			'manage_options',
			self::MENU_SLUG,
			Closure::fromCallable(
				array(
					__CLASS__,
					'render_settings_page',
				)
			),
		);

		if ( $page_hook ) {
			Backend::enqueue_on_screen( $page_hook, array( 'creator-assistant-hub__admin-settings' ) );
		}
	}

	/**
	 * Registers the TOS settings section and field so acceptance is always visible.
	 *
	 * @return void
	 */
	private static function require_tos_acceptance(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => Closure::fromCallable( array( __CLASS__, 'sanitize_settings' ) ),
			)
		);

		add_settings_section(
			self::TOS_SECTION,
			__( 'Terms of Service', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_tos_section_info' ) ),
			self::PAGE
		);

		add_settings_field(
			self::ACCEPT_TOS_FIELD,
			__( 'Accept Terms of Service and Privacy Policy', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_tos_field' ) ),
			self::PAGE,
			self::TOS_SECTION,
			array(
				'label_for' => self::ACCEPT_TOS_FIELD,
			)
		);
	}

	/**
	 * Renders the descriptive text for the Terms of Service section.
	 *
	 * @return void
	 */
	private static function render_tos_section_info(): void {
		?>
		<p>
			<?php
			esc_html_e(
				'To use all Creator Assistant features, you must accept the Terms of Service and the Privacy Policy.',
				'creator-assistant-hub'
			);
			?>
		</p>
		<p>
			<?php
			esc_html_e(
				'Please review the Terms of Service and our Privacy Policy.',
				'creator-assistant-hub'
			);
			?>
		</p>
		<p>
			<a
				href="https://www.creator-assistant.it/terms-of-service"
				target="_blank"
				rel="noopener noreferrer"
				style="margin-right:12px;"
			>
				<?php esc_html_e( 'Terms of Service', 'creator-assistant-hub' ); ?>
			</a>
			<a
				href="https://www.creator-assistant.it/privacy-policy"
				target="_blank"
				rel="noopener noreferrer"
			>
				<?php esc_html_e( 'Privacy Policy', 'creator-assistant-hub' ); ?>
			</a>
		</p>
		<?php
	}

	/**
	 * Register settings and fields.
	 *
	 * @return void
	 */
	private static function register_settings(): void {
		if ( self::get( self::ACCEPT_TOS_FIELD ) !== true ) {
			return;
		}

		add_settings_section(
			self::OPENAI_SECTION,
			__( 'OpenAI Configuration', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_openai_section_info' ) ),
			self::PAGE
		);

		add_settings_field(
			self::OPENAI_API_KEY_FIELD,
			__( 'API Key', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_openai_api_key_field' ) ),
			self::PAGE,
			self::OPENAI_SECTION,
			array(
				'label_for' => self::OPENAI_API_KEY_FIELD,
			)
		);

		add_settings_section(
			self::QDRANT_SECTION,
			__( 'Qdrant Configuration', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_qdrant_section_info' ) ),
			self::PAGE
		);

		add_settings_field(
			self::QDRANT_API_KEY_FIELD,
			__( 'API Key', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_qdrant_api_key_field' ) ),
			self::PAGE,
			self::QDRANT_SECTION,
			array(
				'label_for' => self::QDRANT_API_KEY_FIELD,
			)
		);

		add_settings_field(
			self::QDRANT_ENDPOINT_FIELD,
			__( 'Endpoint URL', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_qdrant_endpoint_field' ) ),
			self::PAGE,
			self::QDRANT_SECTION,
			array(
				'label_for' => self::QDRANT_ENDPOINT_FIELD,
			)
		);

		add_settings_section(
			self::CACHE_SECTION,
			__( 'Cache Configuration', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_cache_section_info' ) ),
			self::PAGE
		);

		add_settings_field(
			self::CACHE_EXPIRATION_FIELD,
			__( 'Cache Expiration', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_cache_expiration_field' ) ),
			self::PAGE,
			self::CACHE_SECTION,
			array(
				'label_for' => self::CACHE_EXPIRATION_FIELD,
			)
		);

		add_settings_section(
			self::TOOLS_SECTION,
			__( 'Tools', 'creator-assistant-hub' ),
			Closure::fromCallable( array( __CLASS__, 'render_tools_section' ) ),
			self::PAGE
		);

		/**
		 * Fires after all Hub settings sections and fields have been registered.
		 *
		 * Addons (e.g. Hub Pro) can hook here to register their own settings
		 * sections and fields on the Hub settings page. TOS acceptance is
		 * already verified at this point.
		 */
		do_action( 'creator_assistant_hub_after_register_settings' );

		if ( Language_Helper::is_user_locale_italian() ) {
			add_settings_section(
				self::SERVICES_SECTION,
				'',
				Closure::fromCallable( array( __CLASS__, 'render_services_tab' ) ),
				self::PAGE
			);
		}
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array|null $input Input settings.
	 *
	 * @return array Sanitized settings.
	 */
	private static function sanitize_settings( ?array $input ): array {
		$input = null === $input ? array() : $input;

		$sanitized                           = self::get_all();
		$sanitized[ self::ACCEPT_TOS_FIELD ] = isset( $input[ self::ACCEPT_TOS_FIELD ] ) && $input[ self::ACCEPT_TOS_FIELD ];

		// Both key fields render blank (never the real stored value, see
		// render_openai_api_key_field()/render_qdrant_api_key_field()), so an
		// empty submission means "left untouched", not "clear the key" — the
		// $sanitized base already has the previously saved value from
		// self::get_all() above, so a blank submission is simply skipped
		// rather than overwriting it with ''.
		if ( isset( $input[ self::OPENAI_API_KEY_FIELD ] ) ) {
			$openai_api_key = sanitize_text_field( $input[ self::OPENAI_API_KEY_FIELD ] );

			if ( '' !== $openai_api_key ) {
				$sanitized[ self::OPENAI_API_KEY_FIELD ] = $openai_api_key;
			}
		}

		if ( isset( $input[ self::QDRANT_API_KEY_FIELD ] ) ) {
			$qdrant_api_key = sanitize_text_field( $input[ self::QDRANT_API_KEY_FIELD ] );

			if ( '' !== $qdrant_api_key ) {
				$sanitized[ self::QDRANT_API_KEY_FIELD ] = $qdrant_api_key;
			}
		}

		if ( isset( $input[ self::QDRANT_ENDPOINT_FIELD ] ) ) {
			$sanitized[ self::QDRANT_ENDPOINT_FIELD ] = esc_url_raw( $input[ self::QDRANT_ENDPOINT_FIELD ] );
		}

		if ( isset( $input[ self::CACHE_EXPIRATION_FIELD ] ) ) {
			$sanitized[ self::CACHE_EXPIRATION_FIELD ] = (int) $input[ self::CACHE_EXPIRATION_FIELD ];
		}

		$filtered = apply_filters( 'creator_assistant_hub_sanitize_settings', array(), $input );

		return array_merge( $sanitized, $filtered );
	}

	/**
	 * Render section info.
	 *
	 * @return void
	 */
	private static function render_openai_section_info(): void {
		if ( OpenAi_Client::ready() ) {
			?>
			<div class="notice notice-success inline">
				<p>
				<?php
				esc_html_e(
					'Connected and ready.',
					'creator-assistant-hub'
				);
				?>
					</p>
			</div>
			<?php
		} else {
			?>
			<div class="notice notice-error inline">
				<p>
				<?php
				esc_html_e(
					'Connection failed. Please review your settings.',
					'creator-assistant-hub'
				);
				?>
					</p>
			</div>
			<?php
		}

		?>
		<p>
			<?php
			esc_html_e(
				'To enable OpenAI features, you need an OpenAI API key.',
				'creator-assistant-hub'
			);
			?>
		</p>

		<p>
			<?php
			esc_html_e(
				'Create an API key in your OpenAI account and paste it in the field below.',
				'creator-assistant-hub'
			);
			?>
		</p>

		<p>
			<a
				href="https://platform.openai.com/api-keys"
				class="button button-secondary"
				target="_blank"
				rel="noopener noreferrer"
				style="margin-right:8px;"
			>
				<?php esc_html_e( 'Get an API key', 'creator-assistant-hub' ); ?>
			</a>

			<a
				href="https://platform.openai.com/docs"
				class="button button-secondary"
				target="_blank"
				rel="noopener noreferrer"
			>
				<?php esc_html_e( 'API documentation', 'creator-assistant-hub' ); ?>
			</a>
		</p>
		<?php
	}

	/**
	 * Renders the connection-status notice and descriptive text for the Qdrant section.
	 *
	 * @return void
	 */
	private static function render_qdrant_section_info(): void {
		if ( Qdrant_Client::ready() ) {
			?>
			<div class="notice notice-success inline">
				<p>
				<?php
				esc_html_e(
					'Connected and ready.',
					'creator-assistant-hub'
				);
				?>
					</p>
			</div>
			<?php
		} else {
			?>
			<div class="notice notice-error inline">
				<p>
				<?php
				esc_html_e(
					'Connection failed. Please review your settings.',
					'creator-assistant-hub'
				);
				?>
					</p>
			</div>
			<?php
		}
		?>
		<p>
			<?php
			esc_html_e(
				'Qdrant is used to store and search vector embeddings.',
				'creator-assistant-hub'
			);
			?>
		</p>

		<p>
			<?php
			esc_html_e(
				'Provide your Qdrant endpoint and API key to enable vector storage and retrieval.',
				'creator-assistant-hub'
			);
			?>
		</p>

		<p>
			<a
				href="https://cloud.qdrant.io/"
				class="button button-secondary"
				target="_blank"
				rel="noopener noreferrer"
				style="margin-right:8px;"
			>
				<?php esc_html_e( 'Get Qdrant credentials', 'creator-assistant-hub' ); ?>
			</a>

			<a
				href="https://qdrant.tech/documentation/cloud/create-cluster/"
				class="button button-secondary"
				target="_blank"
				rel="noopener noreferrer"
			>
				<?php esc_html_e( 'Qdrant documentation', 'creator-assistant-hub' ); ?>
			</a>
		</p>
		<?php
	}

	/**
	 * Renders the descriptive text for the Cache section.
	 *
	 * @return void
	 */
	private static function render_cache_section_info(): void {
		?>
		<p>
			<?php
			esc_html_e(
				'Configure how long the client responses should be cached.',
				'creator-assistant-hub'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Render OpenAI API Key field. Never echoes the real stored key back into
	 * the page (a "type=password" input still puts its value in the HTML
	 * source/DOM in plain text, readable via "View source" or a browser's
	 * own "reveal password" control — the input type alone is not real
	 * protection): a saved key shows a placeholder instead, and
	 * sanitize_settings() treats a blank submission as "left untouched", not
	 * as "clear the key" — see its own comment for that half.
	 *
	 * @param array $args Field arguments.
	 *
	 * @return void
	 */
	private static function render_openai_api_key_field( array $args ): void {
		$has_saved_key = '' !== self::get( self::OPENAI_API_KEY_FIELD, '' );
		?>
		<input type="password"
				id="<?php echo esc_attr( $args['label_for'] ); ?>"
				autocomplete="off"
				name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( self::OPENAI_API_KEY_FIELD ); ?>]"
				value=""
				placeholder="<?php echo esc_attr( $has_saved_key ? __( 'Key already saved. Leave blank to keep it.', 'creator-assistant-hub' ) : '' ); ?>"
				class="regular-text"/>
		<p class="description">
			<?php
			esc_html_e(
				'Paste your OpenAI API key here. This key is secret and should not be shared.',
				'creator-assistant-hub'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Renders the TOS acceptance checkbox field.
	 *
	 * @param array $args Field arguments passed by WordPress, including 'label_for'.
	 *
	 * @return void
	 */
	private static function render_tos_field( array $args ): void {
		$value = self::get( self::ACCEPT_TOS_FIELD, false );
		?>
		<label for="<?php echo esc_attr( $args['label_for'] ); ?>">
			<input
				type="checkbox"
				id="<?php echo esc_attr( $args['label_for'] ); ?>"
				name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( self::ACCEPT_TOS_FIELD ); ?>]"
				value="1"
				<?php checked( $value ); ?>
			/>
			<?php
			esc_html_e(
				'I have read and agree to the Terms of Service and the Privacy Policy.',
				'creator-assistant-hub'
			);
			?>
		</label>
		<?php
	}

	/**
	 * Render Qdrant API Key field. Same reasoning as
	 * render_openai_api_key_field() for never echoing the real stored value.
	 *
	 * @param array $args Field arguments.
	 *
	 * @return void
	 */
	private static function render_qdrant_api_key_field( array $args ): void {
		$has_saved_key = '' !== self::get( self::QDRANT_API_KEY_FIELD, '' );
		?>
		<input type="password"
				id="<?php echo esc_attr( $args['label_for'] ); ?>"
				autocomplete="off"
				name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( self::QDRANT_API_KEY_FIELD ); ?>]"
				value=""
				placeholder="<?php echo esc_attr( $has_saved_key ? __( 'Key already saved. Leave blank to keep it.', 'creator-assistant-hub' ) : '' ); ?>"
				class="regular-text"/>

		<p class="description">
			<?php
			esc_html_e(
				'Paste your Qdrant API key here. This key is secret and should not be shared.',
				'creator-assistant-hub'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Render Qdrant Endpoint field.
	 *
	 * @param array $args Field arguments.
	 *
	 * @return void
	 */
	private static function render_qdrant_endpoint_field( array $args ): void {
		$value = self::get( self::QDRANT_ENDPOINT_FIELD, '' );
		?>
		<input type="url"
				id="<?php echo esc_attr( $args['label_for'] ); ?>"
				name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( self::QDRANT_ENDPOINT_FIELD ); ?>]"
				value="<?php echo esc_attr( $value ); ?>"
				class="regular-text"
				placeholder="https://your-cluster.qdrant.io"/>
		<p class="description">
			<?php
			esc_html_e(
				'Enter your Qdrant endpoint URL (for example, https://xxxx.aws.cloud.qdrant.io:6333).',
				'creator-assistant-hub'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Render Cache Expiration field.
	 *
	 * @param array $args Field arguments.
	 *
	 * @return void
	 */
	private static function render_cache_expiration_field( array $args ): void {
		$value = self::get( self::CACHE_EXPIRATION_FIELD, 0 );
		?>
		<select id="<?php echo esc_attr( $args['label_for'] ); ?>"
				name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( self::CACHE_EXPIRATION_FIELD ); ?>]">
			<option value="0" <?php selected( $value, 0 ); ?>><?php esc_html_e( 'Disabled', 'creator-assistant-hub' ); ?></option>
			<option value="<?php echo esc_attr( (string) MINUTE_IN_SECONDS ); ?>" <?php selected( $value, MINUTE_IN_SECONDS ); ?>><?php esc_html_e( '1 Minute', 'creator-assistant-hub' ); ?></option>
			<option value="<?php echo esc_attr( (string) ( 15 * MINUTE_IN_SECONDS ) ); ?>" <?php selected( $value, 15 * MINUTE_IN_SECONDS ); ?>><?php esc_html_e( '15 Minutes', 'creator-assistant-hub' ); ?></option>
			<option value="<?php echo esc_attr( (string) ( 30 * MINUTE_IN_SECONDS ) ); ?>" <?php selected( $value, 30 * MINUTE_IN_SECONDS ); ?>><?php esc_html_e( '30 Minutes', 'creator-assistant-hub' ); ?></option>
			<option value="<?php echo esc_attr( (string) HOUR_IN_SECONDS ); ?>" <?php selected( $value, HOUR_IN_SECONDS ); ?>><?php esc_html_e( '1 Hour', 'creator-assistant-hub' ); ?></option>
			<option value="<?php echo esc_attr( (string) DAY_IN_SECONDS ); ?>" <?php selected( $value, DAY_IN_SECONDS ); ?>><?php esc_html_e( '1 Day', 'creator-assistant-hub' ); ?></option>
			<option value="<?php echo esc_attr( (string) WEEK_IN_SECONDS ); ?>" <?php selected( $value, WEEK_IN_SECONDS ); ?>><?php esc_html_e( '1 Week', 'creator-assistant-hub' ); ?></option>
		</select>
		<p class="description">
			<?php
			esc_html_e(
				'Select how long the API responses should be cached. Choose "Disabled" to turn off caching.',
				'creator-assistant-hub'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Renders the Tools tab content: two action buttons with descriptions.
	 *
	 * The buttons use type="button" so they never submit the settings form.
	 * JavaScript (admin-settings.js) handles confirmation dialogs and AJAX calls.
	 *
	 * @return void
	 */
	private static function render_tools_section(): void {
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Reset All Data', 'creator-assistant-hub' ); ?></th>
				<td>
					<button type="button" class="button button-primary" id="creator-assistant-hub-reset-all">
						<?php esc_html_e( 'Reset All', 'creator-assistant-hub' ); ?>
					</button>
					<p class="description">
						<?php esc_html_e( 'Deletes all Qdrant vector collections and clears all vectorization timestamps. All content will be re-indexed from scratch by the hourly cron. Add-ons (e.g. Search Pro) will also reset their own vector data via the creator_assistant_hub_reset_all action.', 'creator-assistant-hub' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Force Reindex', 'creator-assistant-hub' ); ?></th>
				<td>
					<button type="button" class="button button-secondary" id="creator-assistant-hub-force-reindex">
						<?php esc_html_e( 'Force Reindex All', 'creator-assistant-hub' ); ?>
					</button>
					<p class="description">
						<?php esc_html_e( 'Clears all vectorization timestamps without touching Qdrant. Existing vectors remain in place and are replaced post by post as the hourly cron re-processes each one.', 'creator-assistant-hub' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Qdrant Namespace', 'creator-assistant-hub' ); ?></th>
				<td>
					<code><?php echo esc_html( Collection_Names::id() ); ?></code>
					<p>
						<button type="button" class="button button-secondary" id="creator-assistant-hub-regenerate-namespace">
							<?php esc_html_e( 'Generate a new namespace', 'creator-assistant-hub' ); ?>
						</button>
					</p>
					<p class="description">
						<?php esc_html_e( 'Every Qdrant collection of this site carries this identifier, so several WordPress sites can share one Qdrant cluster without mixing their data. It is created once and does not change when the domain does. Generate a new one only on a copy of the site (a staging site made from a database copy would otherwise write into the collections of the original): the copy starts with empty collections and re-indexes its content.', 'creator-assistant-hub' ); ?>
					</p>
				</td>
			</tr>
			<?php if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Qdrant Self-Test', 'creator-assistant-hub' ); ?></th>
					<td>
						<button type="button" class="button button-secondary" id="creator-assistant-hub-qdrant-selftest">
							<?php esc_html_e( 'Run Qdrant Self-Test', 'creator-assistant-hub' ); ?>
						</button>
						<p class="description">
							<?php esc_html_e( 'Runs a full lifecycle check against a temporary, isolated Qdrant collection (creator_assistant_hub_selftest) using synthetic vectors: create, index, upsert, retrieve, vector query, RRF query, delete, and cleanup. No real content is touched. Shown only while WP_DEBUG is enabled.', 'creator-assistant-hub' ); ?>
						</p>
					</td>
				</tr>
			<?php endif; ?>
		</table>
		<div id="creator-assistant-hub-tools-result" style="margin-top:12px; display:none;"></div>
		<?php
	}

	/**
	 * AJAX handler for "Reset All Data".
	 *
	 * Resets all Qdrant collections and post meta via Post_Vectorizer,
	 * then fires creator_assistant_hub_reset_all so add-ons can clean up
	 * their own vector data (e.g. Search Pro deletes creator_assistant_search_pro_searches and
	 * truncates the analytics tables).
	 *
	 * @return void
	 */
	private static function handle_ajax_reset_all(): void {
		if ( ! check_ajax_referer( 'creator_assistant_hub_tools', 'nonce', false ) ) {
			wp_send_json_error( __( 'Security check failed.', 'creator-assistant-hub' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'creator-assistant-hub' ) );
		}

		Post_Vectorizer::reset_all_vectors();

		/**
		 * Fires after Hub has reset all Qdrant collections and post meta.
		 *
		 * Add-ons should hook here to delete their own vector collections
		 * and reset any related persistent data (e.g. analytics tables).
		 * The action fires after the Hub reset so add-ons can rely on Hub
		 * infrastructure being clean when their callback runs.
		 */
		do_action( 'creator_assistant_hub_reset_all' );

		Plugin::log( '[creator-assistant-hub] Settings::handle_ajax_reset_all: full reset completed via admin UI.' );

		wp_send_json_success( __( 'Reset complete. All content will be re-indexed by the hourly cron.', 'creator-assistant-hub' ) );
	}

	/**
	 * AJAX handler for "Generate a new namespace".
	 *
	 * The new identifier renames every collection; the listeners of
	 * creator_assistant_hub_qdrant_namespace_changed (Hub itself, and the add-ons
	 * that own collections) start their content again.
	 *
	 * @return void
	 */
	private static function handle_ajax_regenerate_namespace(): void {
		if ( ! check_ajax_referer( 'creator_assistant_hub_tools', 'nonce', false ) ) {
			wp_send_json_error( __( 'Security check failed.', 'creator-assistant-hub' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'creator-assistant-hub' ) );
		}

		$new = Collection_Names::regenerate();

		Plugin::log( '[creator-assistant-hub] Settings::handle_ajax_regenerate_namespace: new Qdrant namespace ' . $new );

		wp_send_json_success(
			sprintf(
				/* translators: %s: the new namespace identifier. */
				__( 'New namespace: %s. All content will be re-indexed by the hourly cron.', 'creator-assistant-hub' ),
				$new
			)
		);
	}

	/**
	 * AJAX handler for "Force Reindex All".
	 *
	 * Clears all vectorization post meta without touching Qdrant, then fires
	 * creator_assistant_hub_force_reindex_all for add-ons. The hourly cron
	 * picks up every post as pending and re-vectorizes them; each vectorizer
	 * (Post_Chunk, Post_Summary) deletes its own old points before inserting
	 * new ones, so no stale Qdrant data accumulates.
	 *
	 * @return void
	 */
	private static function handle_ajax_force_reindex(): void {
		if ( ! check_ajax_referer( 'creator_assistant_hub_tools', 'nonce', false ) ) {
			wp_send_json_error( __( 'Security check failed.', 'creator-assistant-hub' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'creator-assistant-hub' ) );
		}

		Post_Vectorizer::clear_all_post_meta();

		/**
		 * Fires after Hub has cleared all vectorization post meta.
		 *
		 * Add-ons can hook here to schedule their own re-indexing tasks
		 * or reset auxiliary data that depends on the vectorization state.
		 */
		do_action( 'creator_assistant_hub_force_reindex_all' );

		Plugin::log( '[creator-assistant-hub] Settings::handle_ajax_force_reindex: post meta cleared, cron will re-vectorize all content.' );

		wp_send_json_success( __( 'Done. All content will be re-indexed by the hourly cron.', 'creator-assistant-hub' ) );
	}

	/**
	 * AJAX handler for the Qdrant self-test (developer diagnostic).
	 *
	 * Gated behind WP_DEBUG, a valid nonce and the manage_options capability.
	 * Delegates the actual checks to Qdrant_Self_Test and returns an HTML report
	 * that admin-settings.js renders verbatim (rawHtml mode).
	 *
	 * @return void
	 */
	private static function handle_ajax_qdrant_selftest(): void {
		if ( ! check_ajax_referer( 'creator_assistant_hub_tools', 'nonce', false ) ) {
			wp_send_json_error( esc_html__( 'Security check failed.', 'creator-assistant-hub' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( esc_html__( 'Insufficient permissions.', 'creator-assistant-hub' ) );
		}

		// Defence in depth: the action is only registered under WP_DEBUG, but re-check
		// here so the handler can never run in production even if invoked directly.
		if ( ! ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			wp_send_json_error( esc_html__( 'The self-test is only available in debug mode.', 'creator-assistant-hub' ) );
		}

		$result = Qdrant_Self_Test::run();
		$html   = self::render_selftest_result( $result );

		if ( $result['passed'] ) {
			wp_send_json_success( $html );
		}

		wp_send_json_error( $html );
	}

	/**
	 * Builds the HTML report for a Qdrant self-test result.
	 *
	 * Every dynamic value is escaped here so the output is safe to inject directly
	 * into the DOM by the client.
	 *
	 * @param array{steps: array<int, array{label: string, ok: bool, detail: string}>, passed: bool} $result Self-test result.
	 *
	 * @return string Escaped HTML fragment.
	 */
	private static function render_selftest_result( array $result ): string {
		$items = '';
		foreach ( $result['steps'] as $step ) {
			$icon   = $step['ok'] ? '&#10003;' : '&#10007;';
			$color  = $step['ok'] ? '#008a20' : '#d63638';
			$detail = '' !== $step['detail'] ? ' &mdash; ' . esc_html( $step['detail'] ) : '';

			$items .= '<li style="color:' . esc_attr( $color ) . ';">' . $icon . ' ' . esc_html( $step['label'] ) . $detail . '</li>';
		}

		$summary = $result['passed']
			? esc_html__( 'All Qdrant self-test checks passed.', 'creator-assistant-hub' )
			: esc_html__( 'Some Qdrant self-test checks failed.', 'creator-assistant-hub' );

		return '<p><strong>' . $summary . '</strong></p><ul style="margin:0 0 0 1.2em; list-style:disc;">' . $items . '</ul>';
	}

	/**
	 * Return the tab → sections mapping for the settings page.
	 *
	 * @return array<string, array{label: string, sections: string[]}>
	 */
	private static function get_settings_tabs(): array {
		$tabs = array(
			'general' => array(
				'label'    => __( 'General', 'creator-assistant-hub' ),
				'sections' => array( self::TOS_SECTION ),
			),
			'openai'  => array(
				'label'    => __( 'OpenAI', 'creator-assistant-hub' ),
				'sections' => array( self::OPENAI_SECTION ),
			),
			'qdrant'  => array(
				'label'    => __( 'Qdrant', 'creator-assistant-hub' ),
				'sections' => array( self::QDRANT_SECTION ),
			),
			'cache'   => array(
				'label'    => __( 'Cache', 'creator-assistant-hub' ),
				'sections' => array( self::CACHE_SECTION ),
			),
			'tools'   => array(
				'label'       => __( 'Tools', 'creator-assistant-hub' ),
				'sections'    => array( self::TOOLS_SECTION ),
				// No saveable fields: the shared script hides the submit button
				// while this tab is active, instead of hard-coding the slug.
				'hide_submit' => true,
			),
		);

		/**
		 * Filters the settings-page tab definitions.
		 *
		 * Addons (e.g. Hub Pro) can add their own tabs here.
		 *
		 * @param array $tabs Tab slug => { label, sections[] }.
		 */
		$filtered = apply_filters( 'creator_assistant_hub_settings_tabs', $tabs );
		$tabs     = Settings_Tabs::normalize( $filtered, $tabs );

		if ( Language_Helper::is_user_locale_italian() ) {
			$tabs['services'] = array(
				'label'       => __( 'Support', 'creator-assistant-hub' ),
				'sections'    => array( self::SERVICES_SECTION ),
				'hide_submit' => true,
			);
		}

		return $tabs;
	}

	/**
	 * Render the support tab content.
	 *
	 * @return void
	 */
	public static function render_services_tab(): void {
		$forum_url       = 'https://wordpress.org/support/plugin/creator-assistant-hub/';
		$plugin_page_url = 'https://wordpress.org/plugins/creator-assistant-hub/';

		include __DIR__ . '/../templates/services-tab.php';
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	private static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tos_accepted = self::get( self::ACCEPT_TOS_FIELD ) === true;
		$tabs         = self::get_settings_tabs();
		$option_group = self::OPTION_GROUP;
		$page         = self::PAGE;
		$render_tabs  = static function ( string $page, array $tabs ): void {
			Settings_Tabs::render_sections( $page, $tabs );
		};

		settings_errors( 'creator_assistant_hub_messages' );

		include __DIR__ . '/../templates/settings-page.php';
	}

	/**
	 * Check whether the Hub service is fully active.
	 *
	 * The service is considered active when the TOS have been accepted
	 * and both the OpenAI and Qdrant clients are ready.
	 *
	 * Design decision: the answer of the two clients is kept for 5 minutes,
	 * the active one and the inactive one. The cron asks before every batch
	 * and Post_Vectorizer before every post, and each answer cost a request to
	 * OpenAI and one to Qdrant (up to 10 seconds each): a site draining its
	 * backlog made several a second. The transient name contains a hash of
	 * the credentials, so new keys are checked at once; the terms are read on
	 * every call, so withdrawing them stops the next request. The settings
	 * page and the Qdrant keep-alive call ready() directly, uncached.
	 *
	 * @return bool
	 */
	public static function is_service_active(): bool {
		if ( self::get( self::ACCEPT_TOS_FIELD ) !== true ) {
			return false;
		}

		// Without its key the client answers no request: not cached, or on the
		// request that accepts the terms (the client gets its key only on the
		// next one) the "inactive" answer would stop the indexing for 5 minutes.
		if ( ! OpenAi_Client::is_configured() ) {
			return false;
		}

		$transient = self::service_status_transient();
		$cached    = get_transient( $transient );

		if ( 'active' === $cached || 'inactive' === $cached ) {
			return 'active' === $cached;
		}

		$ready = OpenAi_Client::ready() && Qdrant_Client::ready();
		set_transient( $transient, $ready ? 'active' : 'inactive', 5 * MINUTE_IN_SECONDS );

		return $ready;
	}

	/**
	 * Deletes the cached answer of is_service_active() for the current
	 * credentials.
	 *
	 * @return void
	 */
	public static function forget_service_status(): void {
		delete_transient( self::service_status_transient() );
	}

	/**
	 * Name of the transient that keeps the answer of is_service_active() for
	 * the current credentials.
	 *
	 * @return string The transient name.
	 */
	private static function service_status_transient(): string {
		$credentials = implode(
			'|',
			array(
				(string) self::get( self::OPENAI_API_KEY_FIELD, '' ),
				(string) self::get( self::QDRANT_API_KEY_FIELD, '' ),
				(string) self::get( self::QDRANT_ENDPOINT_FIELD, '' ),
			)
		);

		return 'creator_assistant_hub_service_status_' . md5( $credentials ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_md5 -- Non-cryptographic cache key, no security implications.
	}

	/**
	 * Get option value.
	 *
	 * @param string $key Option key.
	 * @param mixed  $default_value Default value.
	 *
	 * @return mixed Option value.
	 */
	public static function get( string $key, $default_value = null ) {
		$options = self::get_all();

		return $options[ $key ] ?? $default_value;
	}

	/**
	 * Returns all stored plugin options as an associative array.
	 *
	 * @return array All stored options, or an empty array if none exist.
	 */
	public static function get_all(): array {
		return get_option( self::OPTION_NAME, array() );
	}

	/**
	 * Delete the option.
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function uninstall_plugin(): bool {
		return delete_option( self::OPTION_NAME );
	}
}
