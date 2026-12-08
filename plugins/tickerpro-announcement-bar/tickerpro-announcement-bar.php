<?php
/**
 * Plugin Name:       TickerPro Announcement Bar
 * Plugin URI:        https://ticker-pro.com/wordpress-announcement-bar
 * Description:       Shows the announcement bars, scrolling tickers and countdowns you publish in your Ticker dashboard on every public page of this site.
 * Version:           1.0.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Ticker
 * Author URI:        https://ticker-pro.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tickerpro-announcement-bar
 *
 * @package TickerPro
 */

/*
 * The plugin adds one tag to the public pages of the site:
 *
 *     <script src="https://tickerpro.online/s/<token>.js" async></script>
 *
 * It is the same tag the Ticker dashboard gives for manual installation. The script of any bar
 * of a site loads all bars the owner publishes for that site, so one code per site is enough.
 * The plugin stores only the token and the address it was checked against, never the pasted HTML.
 */

defined( 'ABSPATH' ) || exit;

define( 'TICKERPRO_VERSION', '1.0.1' );

/** Name of the single option with the plugin settings. */
define( 'TICKERPRO_OPTION', 'tickerpro_settings' );

/** Slug of the settings page and name of the settings group. */
define( 'TICKERPRO_PAGE', 'tickerpro' );

/** User meta set when the user dismisses the setup reminder. */
define( 'TICKERPRO_NOTICE_META', 'tickerpro_notice_dismissed' );

/** Where the Ticker script is served from. */
define( 'TICKERPRO_SCRIPT_ORIGIN', 'https://tickerpro.online' );

/** Ticker website and dashboard. */
define( 'TICKERPRO_SITE_URL', 'https://ticker-pro.com' );

/** Token in the script address: /s/<token>.js. */
define( 'TICKERPRO_TOKEN_PATTERN', '[A-Za-z0-9_-]{8,64}' );

/** Longest input the settings field accepts; the real code is about 90 characters. */
define( 'TICKERPRO_MAX_INPUT', 2000 );

/**
 * Settings with defaults filled in and every stored value re-checked.
 *
 * @return array{token: string, origin: string, enabled: bool}
 */
function tickerpro_get_settings() {
	$stored = get_option( TICKERPRO_OPTION, array() );
	return tickerpro_normalize_settings( is_array( $stored ) ? $stored : array() );
}

/**
 * Keeps only known keys with valid values.
 *
 * @param array $settings Settings as stored.
 * @return array{token: string, origin: string, enabled: bool}
 */
function tickerpro_normalize_settings( array $settings ) {
	$token  = isset( $settings['token'] ) && is_string( $settings['token'] ) ? $settings['token'] : '';
	$origin = isset( $settings['origin'] ) && is_string( $settings['origin'] ) ? tickerpro_normalize_origin( $settings['origin'] ) : '';

	if ( ! preg_match( '/^' . TICKERPRO_TOKEN_PATTERN . '$/', $token ) || '' === $origin ) {
		$token  = '';
		$origin = '';
	}

	return array(
		'token'   => $token,
		'origin'  => $origin,
		'enabled' => array_key_exists( 'enabled', $settings ) ? (bool) $settings['enabled'] : true,
	);
}

/**
 * Addresses the script may be loaded from.
 *
 * Only the Ticker production address by default. The filter exists for testing the plugin
 * against a staging or local copy of Ticker, for example:
 *
 *     add_filter( 'tickerpro_script_origins', function ( $origins ) {
 *         $origins[] = 'http://localhost:3001';
 *         return $origins;
 *     } );
 *
 * @return string[] Normalized origins such as https://tickerpro.online.
 */
function tickerpro_allowed_origins() {
	$origins = (array) apply_filters( 'tickerpro_script_origins', array( TICKERPRO_SCRIPT_ORIGIN ) );
	$clean   = array();
	foreach ( $origins as $origin ) {
		$origin = tickerpro_normalize_origin( $origin );
		if ( '' !== $origin ) {
			$clean[] = $origin;
		}
	}
	return array_values( array_unique( $clean ) );
}

/**
 * Brings an origin to the form scheme://host[:port].
 *
 * @param mixed $url Origin such as https://tickerpro.online.
 * @return string Normalized origin, or an empty string if this is not a bare http(s) origin.
 */
function tickerpro_normalize_origin( $url ) {
	if ( ! is_string( $url ) ) {
		return '';
	}
	$parts = wp_parse_url( trim( $url ) );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
		return '';
	}
	if ( isset( $parts['path'] ) && '' !== trim( $parts['path'], '/' ) ) {
		return '';
	}

	$scheme = strtolower( $parts['scheme'] );
	$host   = strtolower( $parts['host'] );
	if ( ( 'https' !== $scheme && 'http' !== $scheme ) || ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
		return '';
	}

	$origin = $scheme . '://' . $host;
	if ( isset( $parts['port'] ) ) {
		$port    = (int) $parts['port'];
		$default = 'https' === $scheme ? 443 : 80;
		if ( $port !== $default ) {
			$origin .= ':' . $port;
		}
	}
	return $origin;
}

/**
 * Reads what the owner pasted: the whole tag from the dashboard, the script address or the token.
 *
 * @param string $input Pasted text.
 * @return array{token: string, origin: string, dropped: string[]}|WP_Error Token and origin; `dropped` lists ignored tag attributes.
 */
function tickerpro_parse_code( $input ) {
	$input = trim( $input );

	if ( '' === $input ) {
		return array(
			'token'   => '',
			'origin'  => '',
			'dropped' => array(),
		);
	}

	if ( strlen( $input ) > TICKERPRO_MAX_INPUT ) {
		return new WP_Error( 'tickerpro_too_long', __( 'This is longer than a Ticker code. Paste only the code from the Install tab of your bar.', 'tickerpro-announcement-bar' ) );
	}

	// The iFrame and HTML codes from the dashboard are made for other platforms.
	if ( preg_match( '#<iframe\b|/b/' . TICKERPRO_TOKEN_PATTERN . '\.js|/embed/#i', $input ) ) {
		return new WP_Error( 'tickerpro_iframe', __( 'This is the iFrame code. In your Ticker dashboard, open the Install tab of your bar and copy the code from the Script tab.', 'tickerpro-announcement-bar' ) );
	}

	// Just the token.
	if ( preg_match( '/^' . TICKERPRO_TOKEN_PATTERN . '$/', $input ) ) {
		return array(
			'token'   => $input,
			'origin'  => TICKERPRO_SCRIPT_ORIGIN,
			'dropped' => array(),
		);
	}

	// The whole tag: exactly one empty <script> element and nothing else.
	if ( preg_match( '#^<script\b([^<>]*)>\s*</script\s*>$#i', $input, $match ) ) {
		$src     = '';
		$dropped = array();
		foreach ( wp_kses_hair( $match[1], array( 'http', 'https' ) ) as $name => $attribute ) {
			if ( 'src' === $name ) {
				$src = $attribute['value'];
			} elseif ( 'async' !== $name ) {
				$dropped[] = $name;
			}
		}
		if ( '' === $src ) {
			return tickerpro_unknown_code_error();
		}
		$parsed = tickerpro_parse_script_url( $src );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$parsed['dropped'] = $dropped;
		return $parsed;
	}

	// The script address.
	if ( preg_match( '#^(https?:)?//#i', $input ) ) {
		$parsed = tickerpro_parse_script_url( $input );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$parsed['dropped'] = array();
		return $parsed;
	}

	return tickerpro_unknown_code_error();
}

/**
 * Checks a script address: an allowed origin and the path /s/<token>.js, nothing more.
 *
 * @param string $url Script address.
 * @return array{token: string, origin: string}|WP_Error
 */
function tickerpro_parse_script_url( $url ) {
	$url = trim( $url );
	if ( 0 === strpos( $url, '//' ) ) {
		$url = 'https:' . $url;
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || empty( $parts['path'] ) ) {
		return tickerpro_unknown_code_error();
	}
	if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
		return tickerpro_unknown_code_error();
	}

	$origin = tickerpro_normalize_origin( $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) );
	if ( '' === $origin || ! in_array( $origin, tickerpro_allowed_origins(), true ) ) {
		return new WP_Error(
			'tickerpro_host',
			sprintf(
				/* translators: %s: address the Ticker script is served from, such as https://tickerpro.online */
				__( 'This code does not load from Ticker. A Ticker code loads a script from %s.', 'tickerpro-announcement-bar' ),
				TICKERPRO_SCRIPT_ORIGIN
			)
		);
	}

	if ( ! preg_match( '#^/s/(' . TICKERPRO_TOKEN_PATTERN . ')\.js$#', $parts['path'], $match ) ) {
		return tickerpro_unknown_code_error();
	}

	return array(
		'token'  => $match[1],
		'origin' => $origin,
	);
}

/**
 * Error for text that is not a Ticker code.
 *
 * @return WP_Error
 */
function tickerpro_unknown_code_error() {
	return new WP_Error( 'tickerpro_unknown', __( 'This does not look like a Ticker code. In your Ticker dashboard, open your bar, go to the Install tab and copy the code from the Script tab.', 'tickerpro-announcement-bar' ) );
}

/**
 * Script address built from checked settings.
 *
 * @param array $settings Normalized settings.
 * @return string Address, or an empty string if there is no valid code.
 */
function tickerpro_script_src( array $settings ) {
	if ( '' === $settings['token'] || ! in_array( $settings['origin'], tickerpro_allowed_origins(), true ) ) {
		return '';
	}
	return $settings['origin'] . '/s/' . $settings['token'] . '.js';
}

/**
 * Adds the Ticker script to public pages: in the footer, loaded with `async`, like the tag from the dashboard.
 */
function tickerpro_enqueue_script() {
	$settings = tickerpro_get_settings();
	if ( ! $settings['enabled'] ) {
		return;
	}
	$src = tickerpro_script_src( $settings );
	if ( '' === $src ) {
		return;
	}
	wp_enqueue_script(
		'tickerpro',
		$src,
		array(),
		null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The address must stay exactly as in the Ticker dashboard; the service versions the script itself.
		array(
			'in_footer' => true,
			'strategy'  => 'async',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'tickerpro_enqueue_script' );

/**
 * Registers the setting and the fields of the settings page.
 */
function tickerpro_register_settings() {
	register_setting(
		TICKERPRO_PAGE,
		TICKERPRO_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'tickerpro_sanitize_settings',
			'show_in_rest'      => false,
			'default'           => array(
				'token'   => '',
				'origin'  => '',
				'enabled' => true,
			),
		)
	);

	add_settings_section( 'tickerpro_main', '', '__return_false', TICKERPRO_PAGE );

	add_settings_field(
		'tickerpro_code',
		__( 'Ticker code', 'tickerpro-announcement-bar' ),
		'tickerpro_render_code_field',
		TICKERPRO_PAGE,
		'tickerpro_main',
		array( 'label_for' => 'tickerpro-code' )
	);

	add_settings_field(
		'tickerpro_enabled',
		__( 'Show on site', 'tickerpro-announcement-bar' ),
		'tickerpro_render_enabled_field',
		TICKERPRO_PAGE,
		'tickerpro_main',
		array( 'label_for' => 'tickerpro-enabled' )
	);
}
add_action( 'admin_init', 'tickerpro_register_settings' );

/**
 * Sanitizes the settings form. Settings API has already checked the nonce and the
 * manage_options capability in options.php before calling this.
 *
 * WordPress also passes already stored settings through this callback (when it adds the
 * option for the first time), so a value without the `code` key is only re-checked.
 *
 * @param mixed $value Form input, or stored settings.
 * @return array{token: string, origin: string, enabled: bool}
 */
function tickerpro_sanitize_settings( $value ) {
	$current = tickerpro_get_settings();
	if ( ! is_array( $value ) ) {
		return $current;
	}
	if ( ! array_key_exists( 'code', $value ) ) {
		return tickerpro_normalize_settings( $value );
	}

	$settings            = $current;
	$settings['enabled'] = ! empty( $value['enabled'] );

	// Validated against strict patterns below; only the token and the origin are stored.
	$parsed = tickerpro_parse_code( is_string( $value['code'] ) ? $value['code'] : '' );
	if ( is_wp_error( $parsed ) ) {
		add_settings_error( TICKERPRO_OPTION, $parsed->get_error_code(), $parsed->get_error_message(), 'error' );
		return $settings;
	}

	$settings['token']  = $parsed['token'];
	$settings['origin'] = $parsed['origin'];

	if ( $parsed['dropped'] ) {
		add_settings_error(
			TICKERPRO_OPTION,
			'tickerpro_dropped',
			sprintf(
				/* translators: %s: list of HTML attributes, such as data-promo */
				__( 'The code is saved without these attributes: %s. The plugin adds the standard Ticker code only.', 'tickerpro-announcement-bar' ),
				implode( ', ', $parsed['dropped'] )
			),
			'warning'
		);
	}

	return $settings;
}

/**
 * Adds Settings → (plugin) to the admin menu.
 */
function tickerpro_add_settings_page() {
	add_options_page(
		'TickerPro',
		'TickerPro',
		'manage_options',
		TICKERPRO_PAGE,
		'tickerpro_render_settings_page'
	);
}
add_action( 'admin_menu', 'tickerpro_add_settings_page' );

/**
 * Adds a Settings link to the plugin row on the Plugins screen.
 *
 * @param string[] $links Links under the plugin name.
 * @return string[]
 */
function tickerpro_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=' . TICKERPRO_PAGE );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'tickerpro-announcement-bar' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'tickerpro_action_links' );

/**
 * Reminder to finish the setup while there is no code: only on the Dashboard and Plugins
 * screens, only to users who can change the settings, and only until they dismiss it.
 */
function tickerpro_setup_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
		return;
	}
	if ( '' !== tickerpro_script_src( tickerpro_get_settings() ) || get_user_meta( get_current_user_id(), TICKERPRO_NOTICE_META, true ) ) {
		return;
	}
	$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=tickerpro_dismiss_notice' ), 'tickerpro_dismiss_notice' );
	?>
	<div class="notice notice-info">
		<p>
			<strong><?php echo esc_html( 'TickerPro Announcement Bar' ); ?>:</strong>
			<?php esc_html_e( 'one step left. Create a free Ticker account, make a bar and paste its code to show it on your site.', 'tickerpro-announcement-bar' ); ?>
		</p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'options-general.php?page=' . TICKERPRO_PAGE ) ); ?>"><?php esc_html_e( 'Finish setup', 'tickerpro-announcement-bar' ); ?></a>
			&nbsp;
			<a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'tickerpro-announcement-bar' ); ?></a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'tickerpro_setup_notice' );

/**
 * Hides the setup reminder for the current user.
 */
function tickerpro_dismiss_notice() {
	check_admin_referer( 'tickerpro_dismiss_notice' );
	if ( current_user_can( 'manage_options' ) ) {
		update_user_meta( get_current_user_id(), TICKERPRO_NOTICE_META, 1 );
	}
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}
add_action( 'admin_post_tickerpro_dismiss_notice', 'tickerpro_dismiss_notice' );

/**
 * Link to a page of the Ticker website, marked so Ticker knows the visit came from the plugin.
 *
 * @param string $path Path on ticker-pro.com.
 * @return string
 */
function tickerpro_site_link( $path ) {
	return add_query_arg(
		array(
			'utm_source' => 'wordpress',
			'utm_medium' => 'plugin',
		),
		TICKERPRO_SITE_URL . $path
	);
}

/**
 * Link that opens in a new tab, with a note for screen readers.
 *
 * @param string $url   Address.
 * @param string $text  Link text.
 * @param string $class CSS classes.
 */
function tickerpro_external_link( $url, $text, $class = '' ) {
	printf(
		'<a href="%1$s" class="%2$s" target="_blank" rel="noopener noreferrer">%3$s<span class="screen-reader-text"> %4$s</span><span aria-hidden="true" class="dashicons dashicons-external" style="font-size:16px;width:16px;height:16px;margin-left:2px;vertical-align:-3px;"></span></a>',
		esc_url( $url ),
		esc_attr( $class ),
		esc_html( $text ),
		esc_html__( '(opens in a new tab)', 'tickerpro-announcement-bar' )
	);
}

/**
 * Settings page.
 */
function tickerpro_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = tickerpro_get_settings();
	$src      = tickerpro_script_src( $settings );
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<p style="max-width:760px;">
			<?php esc_html_e( 'Show the announcement bars, scrolling tickers and countdowns you publish in your Ticker dashboard on every public page of this site. Paste the code once: you design and change bars in the dashboard, and new bars for this site appear here on their own.', 'tickerpro-announcement-bar' ); ?>
		</p>
		<?php if ( '' === $src ) : ?>
			<div class="card" style="max-width:760px;">
				<h2 class="title"><?php esc_html_e( 'Get started', 'tickerpro-announcement-bar' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Create a free Ticker account. No card required.', 'tickerpro-announcement-bar' ); ?></li>
					<li><?php esc_html_e( 'Make a bar from a ready template or from scratch and publish it.', 'tickerpro-announcement-bar' ); ?></li>
					<li><?php esc_html_e( 'In the bar, go to the Install tab, copy the code from the Script tab and paste it below.', 'tickerpro-announcement-bar' ); ?></li>
				</ol>
				<p>
					<?php tickerpro_external_link( tickerpro_site_link( '/register' ), __( 'Create a free account', 'tickerpro-announcement-bar' ), 'button button-primary' ); ?>
					&nbsp;
					<?php tickerpro_external_link( tickerpro_site_link( '/tickers' ), __( 'I have an account: get my code', 'tickerpro-announcement-bar' ) ); ?>
				</p>
				<p class="description">
					<?php esc_html_e( 'Ticker starts with a free trial. The trial begins when a bar is first shown on your site, so you can take your time designing it. To keep bars on your site after the trial, choose a paid plan.', 'tickerpro-announcement-bar' ); ?>
					<?php tickerpro_external_link( tickerpro_site_link( '/pricing' ), __( 'Plans and prices', 'tickerpro-announcement-bar' ) ); ?>
				</p>
			</div>
		<?php else : ?>
			<p>
				<?php tickerpro_external_link( tickerpro_site_link( '/home' ), __( 'Open dashboard', 'tickerpro-announcement-bar' ), 'button button-secondary' ); ?>
				&nbsp;
				<?php tickerpro_external_link( tickerpro_site_link( '/tickers' ), __( 'Get your code', 'tickerpro-announcement-bar' ) ); ?>
			</p>
			<?php if ( $settings['enabled'] ) : ?>
				<div class="notice notice-success inline"><p>
					<?php esc_html_e( 'Ticker is on: your bars for this site are shown on its public pages.', 'tickerpro-announcement-bar' ); ?>
					<?php tickerpro_external_link( home_url( '/' ), __( 'View site', 'tickerpro-announcement-bar' ) ); ?>
				</p></div>
			<?php else : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Paused: Ticker bars are hidden from this site. The code is kept.', 'tickerpro-announcement-bar' ); ?></p></div>
			<?php endif; ?>
		<?php endif; ?>

		<form action="options.php" method="post">
			<?php
			settings_fields( TICKERPRO_PAGE );
			do_settings_sections( TICKERPRO_PAGE );
			submit_button();
			?>
		</form>

		<?php if ( '' !== $src ) : ?>
			<h2><?php esc_html_e( 'Where to find the code', 'tickerpro-announcement-bar' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Sign in to your Ticker dashboard and open any bar made for this site.', 'tickerpro-announcement-bar' ); ?></li>
				<li><?php esc_html_e( 'Go to the Install tab and copy the code from the Script tab.', 'tickerpro-announcement-bar' ); ?></li>
				<li><?php esc_html_e( 'Paste it above and save. One code is enough: it shows every bar you publish for this site.', 'tickerpro-announcement-bar' ); ?></li>
			</ol>
		<?php endif; ?>
		<p class="description" style="max-width:760px;margin-top:12px;">
			<?php esc_html_e( 'While you are signed in to WordPress, its toolbar covers the top of the page, including part of a bar placed at the top. Visitors do not see the toolbar: to see the site as they do, open it in a private window.', 'tickerpro-announcement-bar' ); ?>
		</p>
		<p class="description" style="max-width:760px;margin-top:12px;">
			<?php
			printf(
				/* translators: %s: address the Ticker script is served from */
				esc_html__( 'While the plugin is on, visitors’ browsers load the Ticker script from %s on every public page. Which bars appear, where and when is set in the dashboard.', 'tickerpro-announcement-bar' ),
				esc_html( TICKERPRO_SCRIPT_ORIGIN )
			);
			?>
			<?php tickerpro_external_link( tickerpro_site_link( '/privacy' ), __( 'Privacy policy', 'tickerpro-announcement-bar' ) ); ?>
		</p>
	</div>
	<?php
}

/**
 * Field with the code. After saving it shows the address of the script the plugin adds,
 * rebuilt from the stored token: the field accepts it back as is.
 */
function tickerpro_render_code_field() {
	$settings = tickerpro_get_settings();
	$src      = tickerpro_script_src( $settings );
	?>
	<textarea id="tickerpro-code" name="<?php echo esc_attr( TICKERPRO_OPTION ); ?>[code]" rows="3" class="large-text code" spellcheck="false" autocomplete="off" placeholder="<?php esc_attr_e( 'Paste the Script code from your Ticker dashboard', 'tickerpro-announcement-bar' ); ?>"><?php echo esc_textarea( $src ); ?></textarea>
	<p class="description">
		<?php esc_html_e( 'Paste the Script code from the Install tab of your bar. The script address or the code token alone also works. After saving, the field shows the address of the Ticker script the plugin adds. Leave empty and save to remove the code.', 'tickerpro-announcement-bar' ); ?>
	</p>
	<?php
}

/**
 * On/off switch.
 */
function tickerpro_render_enabled_field() {
	$settings = tickerpro_get_settings();
	?>
	<label for="tickerpro-enabled">
		<input type="checkbox" id="tickerpro-enabled" name="<?php echo esc_attr( TICKERPRO_OPTION ); ?>[enabled]" value="1" <?php checked( $settings['enabled'] ); ?> />
		<?php esc_html_e( 'Show Ticker bars on this site', 'tickerpro-announcement-bar' ); ?>
	</label>
	<p class="description"><?php esc_html_e( 'Turn off to hide all bars from the site without removing the code.', 'tickerpro-announcement-bar' ); ?></p>
	<?php
}
