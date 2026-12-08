<?php
/**
 * Admin settings for Malvyn AI Sheet Music Generator.
 *
 * One settings page (administrators only): API connection, who-can-
 * transcribe role, and the widget's design controls. Also serves
 * the "Test connection" AJAX endpoint and the cached live balance
 * display. Sheet Music is the only service this plugin offers —
 * there is deliberately no services switch.
 *
 * @package Malvyn_AI_Sheet_Music_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page and admin-side helpers.
 */
class Masm_Admin {

	/**
	 * Transient key for the cached account payload (balance display).
	 */
	const ACCOUNT_TRANSIENT = 'masm_account_cache';

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function default_options() {
		return array(
			'api_key'      => '',
			'api_base_url' => MASM_DEFAULT_API_BASE,
			'min_role'     => 'editor',
			'accent_color' => '#3858e9',
			'button_label' => __( 'Create', 'malvyn-ai-sheet-music-generator' ),
			'layout'       => 'standard',
		);
	}

	/**
	 * Merged settings (stored values over defaults).
	 *
	 * @return array
	 */
	public static function get_options() {
		$stored = get_option( MASM_OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::default_options(), $stored );
	}

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_masm_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'updated_option', array( __CLASS__, 'maybe_clear_account_cache' ) );
	}

	/**
	 * Top-level menu + Settings submenu. (The Jobs submenu is added by
	 * Masm_Jobs.)
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'Malvyn AI Sheet Music', 'malvyn-ai-sheet-music-generator' ),
			__( 'Malvyn AI Sheet Music', 'malvyn-ai-sheet-music-generator' ),
			'manage_options',
			'malvyn-ai-sheet-music-generator',
			array( __CLASS__, 'render_settings_page' ),
			'dashicons-format-audio',
			58
		);
		add_submenu_page(
			'malvyn-ai-sheet-music-generator',
			__( 'Malvyn AI Sheet Music Settings', 'malvyn-ai-sheet-music-generator' ),
			__( 'Settings', 'malvyn-ai-sheet-music-generator' ),
			'manage_options',
			'malvyn-ai-sheet-music-generator',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Register the single options array with the Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'masm_settings_group',
			MASM_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_options' ),
				'default'           => self::default_options(),
			)
		);

		add_settings_section(
			'masm_connection',
			__( 'Connection', 'malvyn-ai-sheet-music-generator' ),
			array( __CLASS__, 'render_connection_section' ),
			'malvyn-ai-sheet-music-generator'
		);
		add_settings_field(
			'masm_api_key',
			__( 'API key', 'malvyn-ai-sheet-music-generator' ),
			array( __CLASS__, 'field_api_key' ),
			'malvyn-ai-sheet-music-generator',
			'masm_connection'
		);
		add_settings_field(
			'masm_api_base_url',
			__( 'Service address', 'malvyn-ai-sheet-music-generator' ),
			array( __CLASS__, 'field_api_base_url' ),
			'malvyn-ai-sheet-music-generator',
			'masm_connection'
		);

		add_settings_section(
			'masm_access',
			__( 'Access', 'malvyn-ai-sheet-music-generator' ),
			'__return_false',
			'malvyn-ai-sheet-music-generator'
		);
		add_settings_field(
			'masm_min_role',
			__( 'Who can transcribe', 'malvyn-ai-sheet-music-generator' ),
			array( __CLASS__, 'field_min_role' ),
			'malvyn-ai-sheet-music-generator',
			'masm_access'
		);

		add_settings_section(
			'masm_design',
			__( 'Widget design', 'malvyn-ai-sheet-music-generator' ),
			'__return_false',
			'malvyn-ai-sheet-music-generator'
		);
		add_settings_field(
			'masm_accent_color',
			__( 'Accent colour', 'malvyn-ai-sheet-music-generator' ),
			array( __CLASS__, 'field_accent_color' ),
			'malvyn-ai-sheet-music-generator',
			'masm_design'
		);
		add_settings_field(
			'masm_button_label',
			__( 'Action button label', 'malvyn-ai-sheet-music-generator' ),
			array( __CLASS__, 'field_button_label' ),
			'malvyn-ai-sheet-music-generator',
			'masm_design'
		);
		add_settings_field(
			'masm_layout',
			__( 'Layout', 'malvyn-ai-sheet-music-generator' ),
			array( __CLASS__, 'field_layout' ),
			'malvyn-ai-sheet-music-generator',
			'masm_design'
		);
	}

	/**
	 * Sanitize the whole options array on save.
	 *
	 * @param mixed $input Raw submitted values.
	 * @return array
	 */
	public static function sanitize_options( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::default_options();
		$clean    = $defaults;

		$clean['api_key'] = isset( $input['api_key'] ) ? sanitize_text_field( trim( (string) $input['api_key'] ) ) : '';

		$base = isset( $input['api_base_url'] ) ? esc_url_raw( trim( (string) $input['api_base_url'] ) ) : '';
		$clean['api_base_url'] = '' !== $base ? untrailingslashit( $base ) : $defaults['api_base_url'];

		$role = isset( $input['min_role'] ) ? (string) $input['min_role'] : '';
		$clean['min_role'] = in_array( $role, array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ), true ) ? $role : 'editor';

		$color = isset( $input['accent_color'] ) ? sanitize_hex_color( (string) $input['accent_color'] ) : null;
		$clean['accent_color'] = $color ? $color : $defaults['accent_color'];

		$label = isset( $input['button_label'] ) ? sanitize_text_field( (string) $input['button_label'] ) : '';
		$clean['button_label'] = '' !== $label ? $label : $defaults['button_label'];

		$layout = isset( $input['layout'] ) ? (string) $input['layout'] : '';
		$clean['layout'] = in_array( $layout, array( 'standard', 'compact' ), true ) ? $layout : 'standard';

		delete_transient( self::ACCOUNT_TRANSIENT );
		return $clean;
	}

	/**
	 * Clear the cached account when our options change (key edits).
	 *
	 * @param string $option Option name that was updated.
	 */
	public static function maybe_clear_account_cache( $option ) {
		if ( MASM_OPTION_KEY === $option ) {
			delete_transient( self::ACCOUNT_TRANSIENT );
		}
	}

	/**
	 * Enqueue admin assets on our settings page only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'toplevel_page_malvyn-ai-sheet-music-generator' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_style(
			'masm-admin',
			MASM_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			MASM_VERSION
		);
		wp_enqueue_script(
			'masm-admin',
			MASM_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-color-picker' ),
			MASM_VERSION,
			true
		);
		wp_localize_script(
			'masm-admin',
			'masmAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'masm_admin_nonce' ),
				'strings' => array(
					'testing' => __( 'Testing…', 'malvyn-ai-sheet-music-generator' ),
					'failed'  => __( 'Connection test failed.', 'malvyn-ai-sheet-music-generator' ),
				),
			)
		);
	}

	/**
	 * Account payload, cached in a transient for five minutes so the
	 * settings screen and balance display don't call the service on
	 * every page load.
	 *
	 * @param bool $force_refresh Skip the cache and call the service.
	 * @return array|WP_Error
	 */
	public static function get_account_cached( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::ACCOUNT_TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$account = Masm_API::get_account();
		if ( ! is_wp_error( $account ) ) {
			set_transient( self::ACCOUNT_TRANSIENT, $account, 5 * MINUTE_IN_SECONDS );
		}
		return $account;
	}

	/**
	 * AJAX: test the saved key and report account name + balance.
	 * Administrators only, nonce checked.
	 */
	public static function ajax_test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'malvyn-ai-sheet-music-generator' ) ), 403 );
		}
		check_ajax_referer( 'masm_admin_nonce', 'nonce' );

		$account = self::get_account_cached( true );
		if ( is_wp_error( $account ) ) {
			wp_send_json_error( array( 'message' => $account->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'account_name'    => isset( $account['account_name'] ) ? (string) $account['account_name'] : '',
				'balance_credits' => isset( $account['balance_credits'] ) ? (int) $account['balance_credits'] : 0,
			)
		);
	}

	/**
	 * Whether the current user may use the transcription widget. The
	 * minimum role setting maps to a capability; the resolved
	 * capability passes through the `masm_generate_capability`
	 * filter so site owners can override it in code.
	 *
	 * @return bool
	 */
	public static function current_user_can_generate() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$options   = self::get_options();
		$role_caps = array(
			'administrator' => 'manage_options',
			'editor'        => 'edit_others_posts',
			'author'        => 'publish_posts',
			'contributor'   => 'edit_posts',
			'subscriber'    => 'read',
		);
		$cap = isset( $role_caps[ $options['min_role'] ] ) ? $role_caps[ $options['min_role'] ] : 'edit_posts';
		/**
		 * Filter the capability required to use the transcription widget.
		 *
		 * @param string $cap Capability name.
		 */
		$cap = apply_filters( 'masm_generate_capability', $cap );
		return current_user_can( $cap );
	}

	// -----------------------------------------------------------------
	// Settings page rendering
	// -----------------------------------------------------------------

	/**
	 * The settings page.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'malvyn-ai-sheet-music-generator' ) );
		}
		$options = self::get_options();
		?>
		<div class="wrap masm-settings">
			<h1><?php esc_html_e( 'Malvyn AI Sheet Music Generator', 'malvyn-ai-sheet-music-generator' ); ?></h1>
			<?php self::render_balance_panel( $options ); ?>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'masm_settings_group' );
				do_settings_sections( 'malvyn-ai-sheet-music-generator' );
				submit_button();
				?>
			</form>
			<p class="masm-privacy-note">
				<?php esc_html_e( 'How it works: the recording you submit is sent to the Malvyn generation service, where our studio notation engine writes down its melody and chords. The finished lead sheet (PDF), MusicXML and MIDI files are downloaded back and stored in this site\'s own Media Library. If a job fails, its credits are refunded in full, automatically.', 'malvyn-ai-sheet-music-generator' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Connection status + live balance panel above the form.
	 *
	 * @param array $options Current options.
	 */
	protected static function render_balance_panel( $options ) {
		?>
		<div class="masm-balance-panel">
			<?php if ( ! Masm_API::is_connected() ) : ?>
				<p><strong><?php esc_html_e( 'Not connected yet.', 'malvyn-ai-sheet-music-generator' ); ?></strong>
				<?php esc_html_e( 'Paste your API key below and save, then test the connection.', 'malvyn-ai-sheet-music-generator' ); ?></p>
			<?php else : ?>
				<?php
				$account = self::get_account_cached();
				if ( is_wp_error( $account ) ) :
					?>
					<p><strong><?php esc_html_e( 'Connected key saved, but the service could not be reached:', 'malvyn-ai-sheet-music-generator' ); ?></strong>
					<?php echo esc_html( $account->get_error_message() ); ?></p>
				<?php else : ?>
					<p>
						<strong><?php esc_html_e( 'Account:', 'malvyn-ai-sheet-music-generator' ); ?></strong>
						<?php echo esc_html( isset( $account['account_name'] ) ? (string) $account['account_name'] : '' ); ?>
						&nbsp;·&nbsp;
						<strong><?php esc_html_e( 'Balance:', 'malvyn-ai-sheet-music-generator' ); ?></strong>
						<?php
						printf(
							/* translators: %d: credit balance. */
							esc_html__( '%d credits', 'malvyn-ai-sheet-music-generator' ),
							isset( $account['balance_credits'] ) ? (int) $account['balance_credits'] : 0
						);
						?>
					</p>
					<p class="masm-rates">
						<?php
						printf(
							/* translators: %d: Sheet Music rate in credits per song. */
							esc_html__( 'Sheet Music rate: %d credits per song, flat — one price for any recording up to 6 minutes (10 MB). A failed job is refunded in full, automatically.', 'malvyn-ai-sheet-music-generator' ),
							isset( $account['rates']['sheetmusic_per_song'] ) ? (int) $account['rates']['sheetmusic_per_song'] : 5
						);
						?>
					</p>
				<?php endif; ?>
				<p>
					<button type="button" class="button" id="masm-test-connection"><?php esc_html_e( 'Test connection', 'malvyn-ai-sheet-music-generator' ); ?></button>
					<span id="masm-test-result" role="status" aria-live="polite"></span>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Intro text for the connection section.
	 */
	public static function render_connection_section() {
		echo '<p>' . esc_html__( 'Connect this site to your Malvyn account with an API key. Keys are created and revoked in your account on the service; keep this key private — it spends your credits.', 'malvyn-ai-sheet-music-generator' ) . '</p>';
	}

	/**
	 * API key field (password input; the stored value is shown so the
	 * administrator can confirm which key is in use).
	 */
	public static function field_api_key() {
		$options = self::get_options();
		printf(
			'<input type="password" class="regular-text" name="%1$s[api_key]" value="%2$s" autocomplete="off" spellcheck="false" />',
			esc_attr( MASM_OPTION_KEY ),
			esc_attr( $options['api_key'] )
		);
		echo '<p class="description">' . esc_html__( 'Stored in this site\'s options, visible only to administrators.', 'malvyn-ai-sheet-music-generator' ) . '</p>';
	}

	/**
	 * Service address field (advanced; rarely changed).
	 */
	public static function field_api_base_url() {
		$options = self::get_options();
		printf(
			'<input type="url" class="regular-text" name="%1$s[api_base_url]" value="%2$s" spellcheck="false" />',
			esc_attr( MASM_OPTION_KEY ),
			esc_attr( $options['api_base_url'] )
		);
		echo '<p class="description">' . esc_html__( 'Leave this at the default unless you have been given a different service address.', 'malvyn-ai-sheet-music-generator' ) . '</p>';
	}

	/**
	 * Who-can-transcribe role select.
	 */
	public static function field_min_role() {
		$options = self::get_options();
		$choices = array(
			'administrator' => __( 'Administrators only', 'malvyn-ai-sheet-music-generator' ),
			'editor'        => __( 'Editors and above', 'malvyn-ai-sheet-music-generator' ),
			'author'        => __( 'Authors and above', 'malvyn-ai-sheet-music-generator' ),
			'contributor'   => __( 'Contributors and above', 'malvyn-ai-sheet-music-generator' ),
			'subscriber'    => __( 'Any signed-in user', 'malvyn-ai-sheet-music-generator' ),
		);
		printf( '<select name="%s[min_role]">', esc_attr( MASM_OPTION_KEY ) );
		foreach ( $choices as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $options['min_role'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Transcribing spends account credits, so the default is editors and above.', 'malvyn-ai-sheet-music-generator' ) . '</p>';
	}

	/**
	 * Accent colour field (WordPress colour picker).
	 */
	public static function field_accent_color() {
		$options = self::get_options();
		printf(
			'<input type="text" class="masm-color-picker" name="%1$s[accent_color]" value="%2$s" data-default-color="%3$s" />',
			esc_attr( MASM_OPTION_KEY ),
			esc_attr( $options['accent_color'] ),
			esc_attr( self::default_options()['accent_color'] )
		);
	}

	/**
	 * Action button label field.
	 */
	public static function field_button_label() {
		$options = self::get_options();
		printf(
			'<input type="text" class="regular-text" name="%1$s[button_label]" value="%2$s" />',
			esc_attr( MASM_OPTION_KEY ),
			esc_attr( $options['button_label'] )
		);
		echo '<p class="description">' . esc_html__( 'The label on the widget\'s action button. "Create" is the default.', 'malvyn-ai-sheet-music-generator' ) . '</p>';
	}

	/**
	 * Layout select.
	 */
	public static function field_layout() {
		$options = self::get_options();
		$choices = array(
			'standard' => __( 'Standard', 'malvyn-ai-sheet-music-generator' ),
			'compact'  => __( 'Compact', 'malvyn-ai-sheet-music-generator' ),
		);
		printf( '<select name="%s[layout]">', esc_attr( MASM_OPTION_KEY ) );
		foreach ( $choices as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $options['layout'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}
}
