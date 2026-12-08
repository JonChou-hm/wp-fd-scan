<?php
/**
 * Settings screen.
 *
 * @package ChatInCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → ChatInCart page, notices and plugin links.
 */
class ChatInCart_Admin {

	const PAGE = 'chatincart';

	/**
	 * Hook into WordPress admin.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'activation_redirect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CHATINCART_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * URL of the settings page.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Outbound link to chatincart.com, tagged so we know it came from the plugin.
	 *
	 * @param string $path    Path on chatincart.com.
	 * @param string $content utm_content value.
	 * @return string
	 */
	public static function site_url( $path, $content ) {
		return add_query_arg(
			array(
				'utm_source'   => 'wordpress',
				'utm_medium'   => 'plugin',
				'utm_campaign' => 'wp-plugin',
				'utm_content'  => $content,
			),
			'https://www.chatincart.com' . $path
		);
	}

	/**
	 * Register the settings page.
	 */
	public static function add_page() {
		add_options_page(
			__( 'ChatInCart', 'chatincart' ),
			__( 'ChatInCart', 'chatincart' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register the option, sections and fields.
	 */
	public static function register_settings() {
		register_setting(
			'chatincart',
			CHATINCART_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => ChatInCart_Options::defaults(),
				'show_in_rest'      => false,
			)
		);

		add_settings_section( 'chatincart_connect', __( 'Connect your AI agent', 'chatincart' ), array( __CLASS__, 'render_connect_intro' ), self::PAGE );
		add_settings_field( 'agent_url', __( 'Agent URL or embed code', 'chatincart' ), array( __CLASS__, 'field_agent_url' ), self::PAGE, 'chatincart_connect', array( 'label_for' => 'chatincart_agent_url' ) );

		add_settings_section( 'chatincart_display', __( 'Where the chat shows', 'chatincart' ), '__return_false', self::PAGE );
		add_settings_field( 'enabled', __( 'Chat widget', 'chatincart' ), array( __CLASS__, 'field_enabled' ), self::PAGE, 'chatincart_display' );
		add_settings_field( 'visibility', __( 'Show to', 'chatincart' ), array( __CLASS__, 'field_visibility' ), self::PAGE, 'chatincart_display', array( 'label_for' => 'chatincart_visibility' ) );
		add_settings_field( 'position', __( 'Position', 'chatincart' ), array( __CLASS__, 'field_position' ), self::PAGE, 'chatincart_display', array( 'label_for' => 'chatincart_position' ) );
		add_settings_field( 'exclude_ids', __( 'Hide on these pages', 'chatincart' ), array( __CLASS__, 'field_exclude_ids' ), self::PAGE, 'chatincart_display', array( 'label_for' => 'chatincart_exclude_ids' ) );

		add_settings_section( 'chatincart_visitors', __( 'Visitors', 'chatincart' ), '__return_false', self::PAGE );
		add_settings_field( 'track_pages', __( 'Page views', 'chatincart' ), array( __CLASS__, 'field_track_pages' ), self::PAGE, 'chatincart_visitors' );
		add_settings_field( 'identify_users', __( 'Logged-in users', 'chatincart' ), array( __CLASS__, 'field_identify_users' ), self::PAGE, 'chatincart_visitors' );
	}

	/**
	 * Sanitize and validate submitted settings.
	 *
	 * @param mixed $input Raw form values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ) {
		$current = ChatInCart_Options::get();
		$input   = is_array( $input ) ? $input : array();
		$clean   = ChatInCart_Options::defaults();

		$raw_url = isset( $input['agent_url'] ) ? (string) $input['agent_url'] : '';
		$url     = ChatInCart_Options::normalize_agent_url( $raw_url );

		if ( false === $url ) {
			self::notice(
				CHATINCART_OPTION,
				'chatincart_bad_url',
				__( 'That doesn’t look like a ChatInCart agent address. Paste the embed code from your ChatInCart dashboard, or an address like https://yourstore.chatincart.com.', 'chatincart' )
			);
			$clean['agent_url'] = $current['agent_url'];
		} else {
			$clean['agent_url'] = $url;
			if ( '' !== $url && $url !== $current['agent_url'] ) {
				self::verify_agent( $url );
			}
		}

		$clean['enabled']        = empty( $input['enabled'] ) ? 0 : 1;
		$clean['identify_users'] = empty( $input['identify_users'] ) ? 0 : 1;
		$clean['track_pages']    = empty( $input['track_pages'] ) ? 0 : 1;

		$visibility          = isset( $input['visibility'] ) ? sanitize_key( $input['visibility'] ) : 'everyone';
		$clean['visibility'] = in_array( $visibility, array( 'everyone', 'logged_out', 'logged_in' ), true ) ? $visibility : 'everyone';

		$position          = isset( $input['position'] ) ? sanitize_key( $input['position'] ) : '';
		$clean['position'] = in_array( $position, array( 'bottom-right', 'bottom-left' ), true ) ? $position : '';

		$ids                  = ChatInCart_Options::parse_ids( isset( $input['exclude_ids'] ) ? sanitize_text_field( $input['exclude_ids'] ) : '' );
		$clean['exclude_ids'] = implode( ', ', $ids );

		return $clean;
	}

	/**
	 * Add a settings message once, even though core may run sanitize twice per save.
	 *
	 * @param string $setting Setting slug.
	 * @param string $code    Message code.
	 * @param string $message Message text.
	 * @param string $type    error, warning, success or info.
	 */
	private static function notice( $setting, $code, $message, $type = 'error' ) {
		foreach ( get_settings_errors( $setting ) as $existing ) {
			if ( $existing['code'] === $code ) {
				return;
			}
		}
		add_settings_error( $setting, $code, $message, $type );
	}

	/**
	 * Check that an agent answers at the given address and warn if not.
	 *
	 * An unknown agent address redirects to chatincart.com; a live one returns 200.
	 * The setting is saved either way so the user is never blocked.
	 *
	 * @param string $origin Agent origin.
	 */
	private static function verify_agent( $origin ) {
		static $checked = array();
		if ( isset( $checked[ $origin ] ) ) {
			return;
		}
		$checked[ $origin ] = true;

		$response = wp_safe_remote_get(
			$origin . '/',
			array(
				'timeout'     => 8,
				'redirection' => 0,
			)
		);

		if ( is_wp_error( $response ) ) {
			self::notice(
				CHATINCART_OPTION,
				'chatincart_unreachable',
				sprintf(
					/* translators: %s: agent address */
					__( 'Saved, but we couldn’t reach %s from your server to check it. Open your site to make sure the chat button appears.', 'chatincart' ),
					esc_html( $origin )
				),
				'warning'
			);
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 300 && $code < 400 ) {
			self::notice(
				CHATINCART_OPTION,
				'chatincart_not_found',
				sprintf(
					/* translators: %s: agent address */
					__( 'Saved, but we couldn’t find an active agent at %s. Check the address in your ChatInCart dashboard, and make sure the agent and its chat widget are turned on.', 'chatincart' ),
					esc_html( $origin )
				),
				'warning'
			);
			return;
		}

		self::notice(
			CHATINCART_OPTION,
			'chatincart_connected',
			sprintf(
				/* translators: %s: agent address */
				__( 'Connected to %s. Your chat widget is live.', 'chatincart' ),
				esc_html( $origin )
			),
			'success'
		);
	}

	/**
	 * Intro text above the agent URL field.
	 */
	public static function render_connect_intro() {
		echo '<p>';
		printf(
			wp_kses(
				/* translators: 1: sign-up link, 2: dashboard link */
				__( 'New to ChatInCart? <a href="%1$s" target="_blank" rel="noopener">Create a free account</a> and add your website so the AI can learn from it. Already have one? Open your agent in the <a href="%2$s" target="_blank" rel="noopener">ChatInCart dashboard</a> and copy the embed code from the install card.', 'chatincart' ),
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
				)
			),
			esc_url( self::site_url( '/login', 'signup' ) ),
			esc_url( self::site_url( '/dashboard', 'dashboard' ) )
		);
		echo '</p>';
	}

	/**
	 * Agent URL field.
	 */
	public static function field_agent_url() {
		$settings = ChatInCart_Options::get();
		printf(
			'<input type="text" class="regular-text code" id="chatincart_agent_url" name="%1$s[agent_url]" value="%2$s" placeholder="https://yourstore.chatincart.com" autocomplete="off" spellcheck="false" />',
			esc_attr( CHATINCART_OPTION ),
			esc_attr( $settings['agent_url'] )
		);
		echo '<p class="description">' . esc_html__( 'Paste the embed code, the agent address, or just its name (for example “yourstore”). Custom domains work too.', 'chatincart' ) . '</p>';
	}

	/**
	 * Enabled checkbox.
	 */
	public static function field_enabled() {
		$settings = ChatInCart_Options::get();
		printf(
			'<label><input type="checkbox" name="%1$s[enabled]" value="1" %2$s /> %3$s</label>',
			esc_attr( CHATINCART_OPTION ),
			checked( 1, (int) $settings['enabled'], false ),
			esc_html__( 'Show the chat widget on my site', 'chatincart' )
		);
	}

	/**
	 * Visibility select.
	 */
	public static function field_visibility() {
		$settings = ChatInCart_Options::get();
		$options  = array(
			'everyone'   => __( 'Everyone', 'chatincart' ),
			'logged_out' => __( 'Only visitors who are not logged in', 'chatincart' ),
			'logged_in'  => __( 'Only logged-in users', 'chatincart' ),
		);
		printf( '<select id="chatincart_visibility" name="%s[visibility]">', esc_attr( CHATINCART_OPTION ) );
		foreach ( $options as $value => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $settings['visibility'], $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Position select.
	 */
	public static function field_position() {
		$settings = ChatInCart_Options::get();
		$options  = array(
			''             => __( 'Use my ChatInCart dashboard setting', 'chatincart' ),
			'bottom-right' => __( 'Bottom right', 'chatincart' ),
			'bottom-left'  => __( 'Bottom left', 'chatincart' ),
		);
		printf( '<select id="chatincart_position" name="%s[position]">', esc_attr( CHATINCART_OPTION ) );
		foreach ( $options as $value => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $settings['position'], $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Colors, greeting and icon are set in your ChatInCart dashboard.', 'chatincart' ) . '</p>';
	}

	/**
	 * Excluded post IDs.
	 */
	public static function field_exclude_ids() {
		$settings = ChatInCart_Options::get();
		printf(
			'<input type="text" class="regular-text" id="chatincart_exclude_ids" name="%1$s[exclude_ids]" value="%2$s" placeholder="12, 345" />',
			esc_attr( CHATINCART_OPTION ),
			esc_attr( $settings['exclude_ids'] )
		);
		echo '<p class="description">' . esc_html__( 'Page, post or product IDs, separated by commas. Leave empty to show the chat everywhere.', 'chatincart' ) . '</p>';
	}

	/**
	 * Page view tracking checkbox.
	 */
	public static function field_track_pages() {
		$settings = ChatInCart_Options::get();
		printf(
			'<label><input type="checkbox" name="%1$s[track_pages]" value="1" %2$s /> %3$s</label>',
			esc_attr( CHATINCART_OPTION ),
			checked( 1, (int) $settings['track_pages'], false ),
			esc_html__( 'Show which pages visitors view and who is on the site now, in your ChatInCart inbox', 'chatincart' )
		);
		echo '<p class="description">' . esc_html__( 'Uses an anonymous ID in the browser, no cookies. Turn off if you only want data from visitors who start a chat.', 'chatincart' ) . '</p>';
	}

	/**
	 * Identify logged-in users checkbox.
	 */
	public static function field_identify_users() {
		$settings = ChatInCart_Options::get();
		printf(
			'<label><input type="checkbox" name="%1$s[identify_users]" value="1" %2$s /> %3$s</label>',
			esc_attr( CHATINCART_OPTION ),
			checked( 1, (int) $settings['identify_users'], false ),
			esc_html__( 'Send the name and email of logged-in users to ChatInCart, so your team knows who they’re talking to', 'chatincart' )
		);
		echo '<p class="description">' . esc_html__( 'Off by default. Turn it on only if your privacy policy covers sharing this with ChatInCart. Includes WooCommerce customers who are logged in.', 'chatincart' ) . '</p>';
	}

	/**
	 * Render the settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = ChatInCart_Options::get();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'ChatInCart', 'chatincart' ); ?></h1>
			<?php // Settings messages are printed by core's options-head.php on Settings pages. ?>

			<?php if ( ChatInCart_Options::is_configured() ) : ?>
				<div class="card" style="max-width:none;margin:16px 0;">
					<h2 class="title" style="margin-top:0;">
						<?php if ( ! empty( $settings['enabled'] ) ) : ?>
							<span class="dashicons dashicons-yes-alt" style="color:#00a32a;" aria-hidden="true"></span>
							<?php esc_html_e( 'Chat is on', 'chatincart' ); ?>
						<?php else : ?>
							<span class="dashicons dashicons-hidden" aria-hidden="true"></span>
							<?php esc_html_e( 'Chat is turned off', 'chatincart' ); ?>
						<?php endif; ?>
					</h2>
					<p>
						<?php
						printf(
							/* translators: %s: agent address */
							esc_html__( 'Connected to %s', 'chatincart' ),
							'<code>' . esc_html( $settings['agent_url'] ) . '</code>'
						);
						?>
					</p>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View your site', 'chatincart' ); ?></a>
						<a class="button" href="<?php echo esc_url( self::site_url( '/dashboard', 'status-card' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open inbox & train your AI', 'chatincart' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'chatincart' );
				do_settings_sections( self::PAGE );
				submit_button( ChatInCart_Options::is_configured() ? __( 'Save changes', 'chatincart' ) : __( 'Connect', 'chatincart' ) );
				?>
			</form>

			<p class="description">
				<?php
				printf(
					wp_kses(
						/* translators: 1: privacy policy URL, 2: terms URL */
						__( 'The chat widget is loaded from ChatInCart’s servers. See the ChatInCart <a href="%1$s" target="_blank" rel="noopener">privacy policy</a> and <a href="%2$s" target="_blank" rel="noopener">terms</a>.', 'chatincart' ),
						array(
							'a' => array(
								'href'   => array(),
								'target' => array(),
								'rel'    => array(),
							),
						)
					),
					esc_url( 'https://www.chatincart.com/privacy' ),
					esc_url( 'https://www.chatincart.com/terms' )
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Send the admin to the settings page right after activation.
	 */
	public static function activation_redirect() {
		if ( ! get_transient( 'chatincart_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'chatincart_activation_redirect' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of a core query arg.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Remind admins to connect an agent until they do.
	 */
	public static function setup_notice() {
		if ( ChatInCart_Options::is_configured() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'ChatInCart is installed. Connect your AI agent to show the chat on your site.', 'chatincart' ),
			esc_url( self::page_url() ),
			esc_html__( 'Connect now', 'chatincart' )
		);
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'chatincart' ) )
		);
		return $links;
	}
}
