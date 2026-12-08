<?php
/**
 * Settings > AstroBlob admin page.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings API registration, sanitization, cache refresh and live preview.
 */
final class Astroblob_Settings {

	/**
	 * Admin page slug.
	 */
	const PAGE = 'astroblob-banners';

	/**
	 * Settings group.
	 */
	const GROUP = 'astroblob_settings_group';

	/**
	 * Admin-post action used by the "Refresh list" button.
	 */
	const REFRESH_ACTION = 'astroblob_refresh_clubs';

	/**
	 * Hook suffix of the settings page.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Wire admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_' . self::REFRESH_ACTION, array( __CLASS__, 'handle_refresh' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ASTROBLOB_BANNERS_FILE ), array( __CLASS__, 'action_links' ) );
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
	 * Add Settings > AstroBlob.
	 *
	 * @return void
	 */
	public static function add_page() {
		$hook = add_options_page(
			__( 'AstroBlob Banners', 'astroblob-banners' ),
			__( 'AstroBlob', 'astroblob-banners' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);

		if ( $hook ) {
			self::$hook_suffix = $hook;
			add_action( 'load-' . $hook, array( __CLASS__, 'on_load' ) );
		}
	}

	/**
	 * Runs only when the settings page is loaded.
	 *
	 * @return void
	 */
	public static function on_load() {
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift(
				$links,
				sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'astroblob-banners' ) )
			);
		}

		return $links;
	}

	/**
	 * Register the option, sections and fields.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			self::GROUP,
			Astroblob_Options::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => Astroblob_Options::defaults(),
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'astroblob_section_association',
			__( 'Association', 'astroblob-banners' ),
			array( __CLASS__, 'section_association' ),
			self::PAGE
		);

		add_settings_field(
			'astroblob_field_club',
			__( 'Association', 'astroblob-banners' ),
			array( __CLASS__, 'field_club' ),
			self::PAGE,
			'astroblob_section_association',
			array( 'label_for' => 'astroblob-club' )
		);

		add_settings_section(
			'astroblob_section_defaults',
			__( 'Banner defaults', 'astroblob-banners' ),
			array( __CLASS__, 'section_defaults' ),
			self::PAGE
		);

		add_settings_field(
			'astroblob_field_format',
			__( 'Default format', 'astroblob-banners' ),
			array( __CLASS__, 'field_select' ),
			self::PAGE,
			'astroblob_section_defaults',
			array(
				'label_for' => 'astroblob-format',
				'key'       => 'format',
				'choices'   => Astroblob_Options::format_labels(),
			)
		);

		add_settings_field(
			'astroblob_field_theme',
			__( 'Default theme', 'astroblob-banners' ),
			array( __CLASS__, 'field_select' ),
			self::PAGE,
			'astroblob_section_defaults',
			array(
				'label_for' => 'astroblob-theme',
				'key'       => 'theme',
				'choices'   => Astroblob_Options::theme_labels(),
			)
		);

		add_settings_field(
			'astroblob_field_font',
			__( 'Default font', 'astroblob-banners' ),
			array( __CLASS__, 'field_select' ),
			self::PAGE,
			'astroblob_section_defaults',
			array(
				'label_for' => 'astroblob-font',
				'key'       => 'font',
				'choices'   => Astroblob_Options::font_labels(),
			)
		);

		add_settings_field(
			'astroblob_field_text_size',
			__( 'Default text size', 'astroblob-banners' ),
			array( __CLASS__, 'field_select' ),
			self::PAGE,
			'astroblob_section_defaults',
			array(
				'label_for' => 'astroblob-text-size',
				'key'       => 'text_size',
				'choices'   => Astroblob_Options::text_size_labels(),
			)
		);

		add_settings_field(
			'astroblob_field_campaign',
			__( 'Default campaign', 'astroblob-banners' ),
			array( __CLASS__, 'field_campaign' ),
			self::PAGE,
			'astroblob_section_defaults',
			array( 'label_for' => 'astroblob-campaign' )
		);

		add_settings_section(
			'astroblob_section_gallery',
			__( 'Gallery defaults', 'astroblob-banners' ),
			array( __CLASS__, 'section_gallery' ),
			self::PAGE
		);

		add_settings_field(
			'astroblob_field_gallery_font',
			__( 'Gallery font', 'astroblob-banners' ),
			array( __CLASS__, 'field_select' ),
			self::PAGE,
			'astroblob_section_gallery',
			array(
				'label_for' => 'astroblob-gallery-font',
				'key'       => 'gallery_font',
				'choices'   => Astroblob_Options::font_labels(),
			)
		);

		add_settings_field(
			'astroblob_field_gallery_text_size',
			__( 'Gallery text size', 'astroblob-banners' ),
			array( __CLASS__, 'field_select' ),
			self::PAGE,
			'astroblob_section_gallery',
			array(
				'label_for' => 'astroblob-gallery-text-size',
				'key'       => 'gallery_text_size',
				'choices'   => Astroblob_Options::text_size_labels(),
			)
		);
	}

	/**
	 * Sanitize callback for the settings option.
	 *
	 * The chosen club's name and links are looked up server-side in the cached
	 * directory, never taken from the request, and stored so the front end can
	 * render without calling the API.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = Astroblob_Options::get();
		$out   = Astroblob_Options::defaults();

		$club = isset( $input['club'] ) && is_scalar( $input['club'] ) ? strtolower( sanitize_text_field( (string) $input['club'] ) ) : Astroblob_Options::DEFAULT_CLUB;
		if ( Astroblob_Options::DEFAULT_CLUB !== $club && ! preg_match( '/^[a-z0-9-]{1,63}$/', $club ) ) {
			$club = Astroblob_Options::DEFAULT_CLUB;
		}

		$entry = Astroblob_Api::find_club( Astroblob_Api::get_clubs(), $club );

		if ( is_array( $entry ) ) {
			$out['club']      = $club;
			$out['club_name'] = Astroblob_Options::DEFAULT_CLUB === $club ? '' : sanitize_text_field( $entry['name'] );
			$out['links']     = self::sanitize_links( $entry['links'] );
		} elseif ( $club === $old['club'] ) {
			// Directory unavailable: keep what was stored for this club.
			$out['club']      = $old['club'];
			$out['club_name'] = sanitize_text_field( (string) $old['club_name'] );
			$out['links']     = self::sanitize_links( $old['links'] );
		} else {
			add_settings_error(
				Astroblob_Options::OPTION,
				'astroblob_unknown_club',
				__( 'The selected association is not in the AstroBlob directory. The banner will link to AstroBlob instead.', 'astroblob-banners' )
			);
			$default          = Astroblob_Api::default_entry();
			$out['club']      = Astroblob_Options::DEFAULT_CLUB;
			$out['club_name'] = '';
			$out['links']     = self::sanitize_links( $default['links'] );
		}

		$out['format'] = Astroblob_Options::pick( isset( $input['format'] ) ? $input['format'] : '', Astroblob_Options::formats(), 'horizontal' );
		$out['theme']  = Astroblob_Options::pick( isset( $input['theme'] ) ? $input['theme'] : '', Astroblob_Options::themes(), 'dark' );

		$out['font']              = Astroblob_Options::pick( isset( $input['font'] ) ? $input['font'] : '', Astroblob_Options::fonts(), 'system' );
		$out['text_size']         = Astroblob_Options::pick( isset( $input['text_size'] ) ? $input['text_size'] : '', Astroblob_Options::text_sizes(), 'normal' );
		$out['gallery_font']      = Astroblob_Options::pick( isset( $input['gallery_font'] ) ? $input['gallery_font'] : '', Astroblob_Options::fonts(), 'site' );
		$out['gallery_text_size'] = Astroblob_Options::pick( isset( $input['gallery_text_size'] ) ? $input['gallery_text_size'] : '', Astroblob_Options::text_sizes(), 'normal' );

		$campaign        = Astroblob_Options::sanitize_campaign( isset( $input['campaign'] ) ? $input['campaign'] : '' );
		$out['campaign'] = '' !== $campaign ? $campaign : 'banner';

		return $out;
	}

	/**
	 * Sanitize a links array.
	 *
	 * @param mixed $links Raw links.
	 * @return array{go:string,register:string,login:string}
	 */
	private static function sanitize_links( $links ) {
		$links = is_array( $links ) ? $links : array();
		$clean = array();
		foreach ( array( 'go', 'register', 'login' ) as $key ) {
			$clean[ $key ] = isset( $links[ $key ] ) && is_string( $links[ $key ] ) ? esc_url_raw( $links[ $key ], array( 'https', 'http' ) ) : '';
		}
		if ( '' === $clean['go'] ) {
			$clean['go'] = Astroblob_Options::FALLBACK_GO_URL;
		}

		return $clean;
	}

	/**
	 * Handle the "Refresh list" button.
	 *
	 * @return void
	 */
	public static function handle_refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'astroblob-banners' ), 403 );
		}
		check_admin_referer( self::REFRESH_ACTION );

		Astroblob_Api::flush_cache();
		$directory = Astroblob_Api::get_clubs( true );
		$result    = 'remote' === $directory['source'] ? 'ok' : 'error';

		wp_safe_redirect( add_query_arg( 'astroblob_refreshed', $result, self::page_url() ) );
		exit;
	}

	/**
	 * Enqueue assets on the settings page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ) {
		if ( '' === self::$hook_suffix || $hook_suffix !== self::$hook_suffix ) {
			return;
		}

		wp_enqueue_style( Astroblob_Renderer::STYLE_HANDLE );
		wp_enqueue_style(
			'astroblob-admin',
			ASTROBLOB_BANNERS_URL . 'assets/css/admin.css',
			array( Astroblob_Renderer::STYLE_HANDLE ),
			ASTROBLOB_BANNERS_VERSION
		);
		wp_enqueue_script(
			'astroblob-admin',
			ASTROBLOB_BANNERS_URL . 'assets/js/admin.js',
			array(),
			ASTROBLOB_BANNERS_VERSION,
			true
		);
		wp_add_inline_script(
			'astroblob-admin',
			'window.astroblobAdmin = ' . wp_json_encode(
				array(
					'logoOnDark'  => ASTROBLOB_BANNERS_URL . 'assets/images/astroblob-mascot-on-dark.svg',
					'logoOnLight' => ASTROBLOB_BANNERS_URL . 'assets/images/astroblob-mascot-on-light.svg',
					'fallbackGo'  => Astroblob_Options::FALLBACK_GO_URL,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Admin notices on the settings page.
	 *
	 * @return void
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag set by our own redirect; it only selects which notice to display.
		$refreshed = isset( $_GET['astroblob_refreshed'] ) ? sanitize_key( wp_unslash( $_GET['astroblob_refreshed'] ) ) : '';

		if ( 'ok' === $refreshed ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html__( 'The list of associations has been refreshed.', 'astroblob-banners' )
			);
		}

		$error = Astroblob_Api::get_last_error();
		if ( '' === $error ) {
			return;
		}

		$last_good = get_option( Astroblob_Options::LAST_GOOD_OPTION );
		if ( is_array( $last_good ) && ! empty( $last_good['fetched_at'] ) ) {
			$fallback = sprintf(
				/* translators: %s: date and time of the last successful update. */
				__( 'Showing the list saved on %s.', 'astroblob-banners' ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last_good['fetched_at'] )
			);
		} else {
			$fallback = __( 'Only "No association (AstroBlob)" is available until the list can be downloaded. Existing banners keep working.', 'astroblob-banners' );
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p>%3$s</p></div>',
			esc_html__( 'The AstroBlob API could not be reached.', 'astroblob-banners' ),
			esc_html( $fallback ),
			/* translators: %s: error message. */
			esc_html( sprintf( __( 'Details: %s', 'astroblob-banners' ), $error ) )
		);
	}

	/**
	 * Association section intro and directory status / refresh form placeholder.
	 *
	 * @return void
	 */
	public static function section_association() {
		echo '<p>' . esc_html__( 'Choose the astronomy association your banners link to. Visitors who click a banner land on that association\'s AstroBlob page.', 'astroblob-banners' ) . '</p>';
	}

	/**
	 * Defaults section intro.
	 *
	 * @return void
	 */
	public static function section_defaults() {
		echo '<p>' . esc_html__( 'Used by every banner unless the shortcode or block sets its own value.', 'astroblob-banners' ) . '</p>';
	}

	/**
	 * Gallery section intro.
	 *
	 * @return void
	 */
	public static function section_gallery() {
		echo '<p>' . esc_html__( 'Used by every gallery unless the shortcode or block sets its own value. "Website font" makes the gallery blend in with your theme.', 'astroblob-banners' ) . '</p>';
	}

	/**
	 * Association dropdown.
	 *
	 * @return void
	 */
	public static function field_club() {
		$settings  = Astroblob_Options::get();
		$directory = Astroblob_Api::get_clubs();
		$default   = isset( $directory['default'] ) ? $directory['default'] : Astroblob_Api::default_entry();
		$current   = (string) $settings['club'];
		$found     = Astroblob_Options::DEFAULT_CLUB === $current;

		printf(
			'<select id="astroblob-club" name="%s[club]" class="astroblob-club-select">',
			esc_attr( Astroblob_Options::OPTION )
		);

		printf(
			'<option value="%1$s" data-name="" data-go="%2$s"%3$s>%4$s</option>',
			esc_attr( Astroblob_Options::DEFAULT_CLUB ),
			esc_url( $default['links']['go'] ),
			selected( $current, Astroblob_Options::DEFAULT_CLUB, false ),
			esc_html__( 'No association (AstroBlob)', 'astroblob-banners' )
		);

		foreach ( $directory['clubs'] as $club ) {
			if ( $club['subdomain'] === $current ) {
				$found = true;
			}
			printf(
				'<option value="%1$s" data-name="%2$s" data-go="%3$s"%4$s>%5$s</option>',
				esc_attr( $club['subdomain'] ),
				esc_attr( $club['name'] ),
				esc_url( $club['links']['go'] ),
				selected( $current, $club['subdomain'], false ),
				esc_html( $club['name'] )
			);
		}

		if ( ! $found ) {
			// Keep the saved association selectable while the directory is unavailable.
			printf(
				'<option value="%1$s" data-name="%2$s" data-go="%3$s" selected="selected">%4$s</option>',
				esc_attr( $current ),
				esc_attr( $settings['club_name'] ),
				esc_url( $settings['links']['go'] ),
				esc_html( '' !== $settings['club_name'] ? $settings['club_name'] : $current )
			);
		}

		echo '</select>';

		$count = count( $directory['clubs'] );
		echo '<p class="description">';
		if ( ! empty( $directory['fetched_at'] ) ) {
			printf(
				/* translators: 1: number of associations, 2: date and time. */
				esc_html( _n( '%1$s association available, list updated on %2$s.', '%1$s associations available, list updated on %2$s.', $count, 'astroblob-banners' ) ),
				esc_html( number_format_i18n( $count ) ),
				esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $directory['fetched_at'] ) )
			);
			echo ' ';
		}
		esc_html_e( 'Is your association missing? Ask AstroBlob to list it, then refresh the list.', 'astroblob-banners' );
		echo '</p>';
	}

	/**
	 * Generic select field.
	 *
	 * @param array $args Field args: key, choices, label_for.
	 * @return void
	 */
	public static function field_select( $args ) {
		$settings = Astroblob_Options::get();
		$key      = $args['key'];

		printf(
			'<select id="%1$s" name="%2$s[%3$s]" class="astroblob-%3$s-select">',
			esc_attr( $args['label_for'] ),
			esc_attr( Astroblob_Options::OPTION ),
			esc_attr( $key )
		);
		foreach ( $args['choices'] as $value => $label ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $settings[ $key ], $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Campaign text field.
	 *
	 * @return void
	 */
	public static function field_campaign() {
		$settings = Astroblob_Options::get();

		printf(
			'<input type="text" id="astroblob-campaign" name="%1$s[campaign]" value="%2$s" class="regular-text" maxlength="50" pattern="[a-z0-9_\-]*" />',
			esc_attr( Astroblob_Options::OPTION ),
			esc_attr( $settings['campaign'] )
		);
		echo '<p class="description">' . esc_html__( 'Sent to AstroBlob as utm_campaign so you can tell your banners apart in your referral statistics. Lowercase letters, numbers, hyphens and underscores.', 'astroblob-banners' ) . '</p>';
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap astroblob-admin">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="astroblob-admin__layout">
				<div class="astroblob-admin__main">
					<form action="options.php" method="post">
						<?php
						settings_fields( self::GROUP );
						do_settings_sections( self::PAGE );
						submit_button();
						?>
					</form>

					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="astroblob-admin__refresh">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::REFRESH_ACTION ); ?>" />
						<?php wp_nonce_field( self::REFRESH_ACTION ); ?>
						<p>
							<?php submit_button( __( 'Refresh list', 'astroblob-banners' ), 'secondary', 'astroblob-refresh', false ); ?>
							<span class="description"><?php esc_html_e( 'Downloads the list of associations from AstroBlob again. It is otherwise cached for 12 hours.', 'astroblob-banners' ); ?></span>
						</p>
					</form>
				</div>

				<div class="astroblob-admin__side">
					<h2><?php esc_html_e( 'Preview', 'astroblob-banners' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Updates as you change the settings. Save to apply them to your site.', 'astroblob-banners' ); ?></p>
					<div class="astroblob-admin__preview" id="astroblob-preview">
						<?php echo Astroblob_Renderer::render( array( 'new_tab' => 'yes' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes every value. ?>
					</div>

					<h2><?php esc_html_e( 'How to add a banner', 'astroblob-banners' ); ?></h2>
					<p><?php esc_html_e( 'Use the "AstroBlob Banner" block in the editor, or paste this shortcode anywhere:', 'astroblob-banners' ); ?></p>
					<p><code>[astroblob_banner]</code></p>
					<p><?php esc_html_e( 'Every attribute is optional:', 'astroblob-banners' ); ?></p>
					<p><code>[astroblob_banner format="card" theme="auto" align="center" title="..." description="..." button="..." new_tab="yes" campaign="sidebar" font="site" text_size="small"]</code></p>
					<ul class="astroblob-admin__list">
						<li><code>format</code>: horizontal, square, vertical, button, card</li>
						<li><code>theme</code>: dark, light, auto</li>
						<li><code>align</code>: left, center, right</li>
						<li><code>new_tab</code>: yes, no</li>
						<li><code>font</code>: site, system</li>
						<li><code>text_size</code>: normal, small</li>
					</ul>

					<h2><?php esc_html_e( 'How to add a gallery', 'astroblob-banners' ); ?></h2>
					<p><?php esc_html_e( 'Show astrophotos that members of your association published on AstroBlob and allowed on your website. Use the "AstroBlob Gallery" block, or this shortcode:', 'astroblob-banners' ); ?></p>
					<p><code>[astroblob_gallery]</code></p>
					<p><code>[astroblob_gallery format="mosaic" columns="4" count="12" sort="latest" title="..."]</code></p>
					<p><?php esc_html_e( 'Photo of the month:', 'astroblob-banners' ); ?></p>
					<p><code>[astroblob_gallery format="spotlight" sort="popular" period="30"]</code></p>
					<ul class="astroblob-admin__list">
						<li><code>format</code>: grid, mosaic, carousel, strip, spotlight</li>
						<li><code>sort</code>: latest, popular</li>
						<li><code>period</code>: 30, 90, 365, all</li>
						<li><code>count</code>: 1-30</li>
						<li><code>columns</code>: 2-6 (grid, mosaic)</li>
						<li><code>show_title</code>: yes, no</li>
						<li><code>show_details</code>: yes, no</li>
						<li><code>theme</code>: dark, light, auto</li>
						<li><code>font</code>: site, system</li>
						<li><code>text_size</code>: normal, small</li>
					</ul>
					<p class="description"><?php esc_html_e( 'The images are copied to your uploads folder and refreshed every hour, so visitors never connect to AstroBlob. Images that their authors stop sharing are deleted.', 'astroblob-banners' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}
}
