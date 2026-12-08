<?php
/**
 * Settings > WalnutPOS: the ordering page link, the button text and the floating button switch.
 *
 * @package WalnutPOS_Online_Ordering
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The saved settings before anything is saved.
 *
 * An empty text means "use the default text", so the default stays translatable.
 *
 * @return array{link: string, text: string, floating: bool}
 */
function walnutpos_ordering_defaults() {
	return array(
		'link'     => '',
		'text'     => '',
		'floating' => false,
	);
}

/**
 * The saved settings, with every key present.
 *
 * @return array{link: string, text: string, floating: bool}
 */
function walnutpos_ordering_get_settings() {
	$saved    = get_option( WALNUTPOS_ORDERING_OPTION, array() );
	$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), walnutpos_ordering_defaults() );

	return array(
		'link'     => (string) $settings['link'],
		'text'     => (string) $settings['text'],
		'floating' => (bool) $settings['floating'],
	);
}

/**
 * Turns what the owner pasted into the ordering page link, or '' when it isn't one.
 *
 * WalnutPOS's Copy link gives https://walnutpos.com/order/{business}/{store}. The bare
 * domain redirects to www, so the link is saved with www to skip that hop. A missing
 * https://, http://, a trailing slash, a query or a fragment are all accepted and dropped.
 *
 * @param string $raw What was pasted.
 * @return string The link as https://www.walnutpos.com/order/{business}/{store}, or ''.
 */
function walnutpos_ordering_normalize_link( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}
	if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $raw ) ) {
		$raw = 'https://' . ltrim( $raw, '/' );
	}

	$parts = wp_parse_url( $raw );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	if ( isset( $parts['port'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return '';
	}

	$scheme = strtolower( $parts['scheme'] );
	$host   = strtolower( $parts['host'] );
	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		return '';
	}
	if ( 'walnutpos.com' !== $host && 'www.walnutpos.com' !== $host ) {
		return '';
	}

	$path = isset( $parts['path'] ) ? strtolower( $parts['path'] ) : '';
	if ( ! preg_match( '#^/order/([a-z0-9-]+)/([a-z0-9-]+)/?$#', $path, $matches ) ) {
		return '';
	}

	return 'https://www.walnutpos.com/order/' . $matches[1] . '/' . $matches[2];
}

/**
 * Shows a problem with the saved settings on the settings screen.
 *
 * WordPress can run the sanitize callback twice in one save (when the option doesn't exist yet),
 * so only the first problem is shown. Outside wp-admin, for example when the option is saved
 * from WP-CLI, there is no settings screen and nothing is shown.
 *
 * @param string $code    Error code.
 * @param string $message The message.
 */
function walnutpos_ordering_report( $code, $message ) {
	if ( ! function_exists( 'add_settings_error' ) || get_settings_errors( WALNUTPOS_ORDERING_OPTION ) ) {
		return;
	}
	add_settings_error( WALNUTPOS_ORDERING_OPTION, $code, $message );
}

/**
 * Settings API sanitize callback.
 *
 * A link that isn't a WalnutPOS ordering page is refused and the saved link is kept.
 * An empty link is saved, which hides the button everywhere.
 *
 * @param mixed $input The submitted values (already unslashed by options.php).
 * @return array{link: string, text: string, floating: bool}
 */
function walnutpos_ordering_sanitize_settings( $input ) {
	$output = walnutpos_ordering_get_settings();
	$input  = is_array( $input ) ? $input : array();

	$raw_link = isset( $input['link'] ) ? sanitize_text_field( (string) $input['link'] ) : '';
	$link     = walnutpos_ordering_normalize_link( $raw_link );

	if ( '' === $raw_link ) {
		$output['link'] = '';
		walnutpos_ordering_report(
			'walnutpos-ordering-link-empty',
			__( 'Paste your WalnutPOS ordering page link. The button stays hidden until there is one.', 'walnutpos-online-ordering' )
		);
	} elseif ( '' === $link ) {
		$message = __( 'That isn\'t a WalnutPOS ordering page link. It looks like https://walnutpos.com/order/your-restaurant/your-restaurant.', 'walnutpos-online-ordering' );
		if ( '' !== $output['link'] ) {
			$message .= ' ' . __( 'Your previous link is kept.', 'walnutpos-online-ordering' );
		}
		walnutpos_ordering_report( 'walnutpos-ordering-link-invalid', $message );
	} else {
		$output['link'] = $link;
	}

	$text           = isset( $input['text'] ) ? sanitize_text_field( (string) $input['text'] ) : '';
	$output['text'] = mb_substr( $text, 0, 40 );

	$output['floating'] = ! empty( $input['floating'] );

	return $output;
}

/**
 * Registers the setting, its section and its three fields.
 */
function walnutpos_ordering_register_settings() {
	register_setting(
		'walnutpos_ordering',
		WALNUTPOS_ORDERING_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'walnutpos_ordering_sanitize_settings',
			'default'           => walnutpos_ordering_defaults(),
			'show_in_rest'      => false,
		)
	);

	add_settings_section(
		'walnutpos_ordering_main',
		'',
		'walnutpos_ordering_render_section',
		WALNUTPOS_ORDERING_PAGE
	);

	add_settings_field(
		'walnutpos_ordering_link',
		__( 'Your ordering page link', 'walnutpos-online-ordering' ),
		'walnutpos_ordering_render_link_field',
		WALNUTPOS_ORDERING_PAGE,
		'walnutpos_ordering_main',
		array( 'label_for' => 'walnutpos-ordering-link' )
	);

	add_settings_field(
		'walnutpos_ordering_text',
		__( 'Button text', 'walnutpos-online-ordering' ),
		'walnutpos_ordering_render_text_field',
		WALNUTPOS_ORDERING_PAGE,
		'walnutpos_ordering_main',
		array( 'label_for' => 'walnutpos-ordering-text' )
	);

	add_settings_field(
		'walnutpos_ordering_floating',
		__( 'Floating button', 'walnutpos-online-ordering' ),
		'walnutpos_ordering_render_floating_field',
		WALNUTPOS_ORDERING_PAGE,
		'walnutpos_ordering_main'
	);
}
add_action( 'admin_init', 'walnutpos_ordering_register_settings' );

/**
 * The line above the fields.
 */
function walnutpos_ordering_render_section() {
	echo '<p>' . esc_html__( 'The button opens your restaurant\'s WalnutPOS ordering page, where customers place their order.', 'walnutpos-online-ordering' ) . '</p>';
}

/**
 * The ordering page link field.
 */
function walnutpos_ordering_render_link_field() {
	$settings = walnutpos_ordering_get_settings();

	printf(
		'<input type="text" inputmode="url" id="walnutpos-ordering-link" name="%1$s[link]" value="%2$s" class="large-text code" style="max-width: 42em;" placeholder="%3$s" autocomplete="off" spellcheck="false" required aria-describedby="walnutpos-ordering-link-help" />',
		esc_attr( WALNUTPOS_ORDERING_OPTION ),
		esc_attr( $settings['link'] ),
		esc_attr( 'https://walnutpos.com/order/your-restaurant/your-restaurant' )
	);
	echo '<p class="description" id="walnutpos-ordering-link-help">';
	esc_html_e( 'In WalnutPOS, open Settings › Store & online ordering. Under "Your ordering page", press Copy link, then paste it here. The link shows there once online ordering is switched on and saved.', 'walnutpos-online-ordering' );
	echo '</p>';
}

/**
 * The button text field.
 */
function walnutpos_ordering_render_text_field() {
	$settings = walnutpos_ordering_get_settings();

	printf(
		'<input type="text" id="walnutpos-ordering-text" name="%1$s[text]" value="%2$s" class="regular-text" maxlength="40" placeholder="%3$s" aria-describedby="walnutpos-ordering-text-help" />',
		esc_attr( WALNUTPOS_ORDERING_OPTION ),
		esc_attr( $settings['text'] ),
		esc_attr__( 'Order online', 'walnutpos-online-ordering' )
	);
	echo '<p class="description" id="walnutpos-ordering-text-help">';
	esc_html_e( 'Leave it empty to use "Order online".', 'walnutpos-online-ordering' );
	echo '</p>';
}

/**
 * The floating button checkbox.
 */
function walnutpos_ordering_render_floating_field() {
	$settings = walnutpos_ordering_get_settings();

	printf(
		'<label for="walnutpos-ordering-floating"><input type="checkbox" id="walnutpos-ordering-floating" name="%1$s[floating]" value="1" %2$s /> %3$s</label>',
		esc_attr( WALNUTPOS_ORDERING_OPTION ),
		checked( $settings['floating'], true, false ),
		esc_html__( 'Show a floating Order online button on every page', 'walnutpos-online-ordering' )
	);
	echo '<p class="description">';
	esc_html_e( 'It sits in the bottom right corner of every page on your site.', 'walnutpos-online-ordering' );
	echo '</p>';
}

/**
 * Adds Settings > WalnutPOS.
 */
function walnutpos_ordering_add_settings_page() {
	add_options_page(
		__( 'WalnutPOS Online Ordering', 'walnutpos-online-ordering' ),
		__( 'WalnutPOS', 'walnutpos-online-ordering' ),
		'manage_options',
		WALNUTPOS_ORDERING_PAGE,
		'walnutpos_ordering_render_settings_page'
	);
}
add_action( 'admin_menu', 'walnutpos_ordering_add_settings_page' );

/**
 * Settings > WalnutPOS.
 */
function walnutpos_ordering_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<form action="options.php" method="post">
			<?php
			settings_fields( 'walnutpos_ordering' );
			do_settings_sections( WALNUTPOS_ORDERING_PAGE );
			submit_button();
			?>
		</form>

		<h2><?php esc_html_e( 'Add the button to your site', 'walnutpos-online-ordering' ); ?></h2>
		<ul class="ul-disc">
			<li><?php esc_html_e( 'In the block editor, add the "WalnutPOS order button" block.', 'walnutpos-online-ordering' ); ?></li>
			<li>
				<?php
				printf(
					/* translators: %s: the shortcode. */
					esc_html__( 'Anywhere that takes shortcodes, use %s.', 'walnutpos-online-ordering' ),
					'<code>[walnutpos_order_button]</code>'
				);
				?>
			</li>
			<li>
				<?php
				printf(
					/* translators: %s: the shortcode with its text attribute. */
					esc_html__( 'To change the text in one place: %s.', 'walnutpos-online-ordering' ),
					'<code>[walnutpos_order_button text="Order for collection"]</code>'
				);
				?>
			</li>
		</ul>
	</div>
	<?php
}

/**
 * Puts a Settings link beside Deactivate on the Plugins screen.
 *
 * @param string[] $links The plugin's action links.
 * @return string[]
 */
function walnutpos_ordering_action_links( $links ) {
	$settings_link = sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( admin_url( 'options-general.php?page=' . WALNUTPOS_ORDERING_PAGE ) ),
		esc_html__( 'Settings', 'walnutpos-online-ordering' )
	);
	array_unshift( $links, $settings_link );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( WALNUTPOS_ORDERING_FILE ), 'walnutpos_ordering_action_links' );
