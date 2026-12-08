<?php
/**
 * Plugin Name:       DekorGenie Embed
 * Description:       Connect WordPress / WooCommerce to the DekorGenie cloud service: room-design embed and catalog sync.
 * Version:           1.2.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            DekorGenie
 * Author URI:        https://dekorgenie.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dekorgenie-embed
 * Domain Path:       /languages
 *
 * @package DekorGenie_Embed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DEKORGENIE_EMBED_VERSION', '1.2.1' );
define( 'DEKORGENIE_EMBED_OPTION', 'dekorgenie_embed_settings' );
define( 'DEKORGENIE_EMBED_PLUGIN_FILE', __FILE__ );

/**
 * Load translations.
 */
function dekorgenie_embed_load_textdomain() {
	load_plugin_textdomain(
		'dekorgenie-embed',
		false,
		dirname( plugin_basename( DEKORGENIE_EMBED_PLUGIN_FILE ) ) . '/languages'
	);
}
add_action( 'plugins_loaded', 'dekorgenie_embed_load_textdomain' );

/**
 * Suggest privacy policy text (Settings → Privacy).
 */
function dekorgenie_embed_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$content = sprintf(
		'<p>%s</p><p>%s</p><p>%s</p>',
		esc_html__(
			'If you use the DekorGenie Embed plugin, connection settings (including an API key) are stored in your WordPress database and used only to communicate with the DekorGenie service URLs you configure.',
			'dekorgenie-embed'
		),
		esc_html__(
			'When WooCommerce catalog sync is enabled, product information such as name, product page URL, images, categories, and prices is sent to DekorGenie so it can appear in your DekorGenie catalog.',
			'dekorgenie-embed'
		),
		esc_html__(
			'Visitors who use the embedded design widget interact with DekorGenie\'s hosted application. See https://dekorgenie.com for DekorGenie\'s privacy practices.',
			'dekorgenie-embed'
		)
	);
	wp_add_privacy_policy_content( 'DekorGenie Embed', wp_kses_post( $content ) );
}
add_action( 'admin_init', 'dekorgenie_embed_privacy_policy_content' );

/**
 * Allowed WooCommerce hooks for PDP auto-embed.
 *
 * @return string[]
 */
function dekorgenie_embed_woo_hooks() {
	return array(
		'woocommerce_after_add_to_cart_button',
		'woocommerce_single_product_summary',
		'woocommerce_after_single_product_summary',
	);
}

/**
 * Default settings.
 *
 * @return array<string, string>
 */
function dekorgenie_embed_default_settings() {
	return array(
		'site_url'                      => 'https://dekorgenie.com',
		'api_url'                       => 'https://api.dekorgenie.com',
		'path_key'                      => '',
		'api_key'                       => '',
		'presentation'                  => 'modal',
		'button_text'                   => 'Design your room',
		'min_height'                    => '640',
		'woo_auto_embed'                => '0',
		'woo_hook'                      => 'woocommerce_after_add_to_cart_button',
		'woo_hook_priority'             => '35',
		'catalog_sync_on_save'          => '1',
		'catalog_request_ai_enrichment' => '0',
		'last_sync_message'             => '',
	);
}

/**
 * Allow only http(s) absolute URLs (service endpoints).
 *
 * @param string $url Raw URL.
 * @return string Sanitized URL or empty string.
 */
function dekorgenie_embed_sanitize_service_url( $url ) {
	$url = untrailingslashit( esc_url_raw( trim( (string) $url ) ) );
	if ( $url === '' ) {
		return '';
	}
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	$scheme = strtolower( $parts['scheme'] );
	if ( $scheme !== 'http' && $scheme !== 'https' ) {
		return '';
	}
	return $url;
}

/**
 * Public site origin for Allowed origins (scheme + host [+ port]).
 *
 * @return string
 */
function dekorgenie_embed_site_origin() {
	$home  = home_url( '/' );
	$parts = wp_parse_url( $home );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return untrailingslashit( $home );
	}
	$origin = $parts['scheme'] . '://' . $parts['host'];
	if ( ! empty( $parts['port'] ) ) {
		$origin .= ':' . $parts['port'];
	}
	return $origin;
}

/**
 * Register shortcode.
 */
function dekorgenie_embed_register_shortcode() {
	add_shortcode( 'dekorgenie_embed', 'dekorgenie_embed_render_shortcode' );
}
add_action( 'init', 'dekorgenie_embed_register_shortcode' );

/**
 * Data attributes applied to the hosted embed script tag.
 *
 * @param array<string, string>|null $set Attributes to store, or null to read.
 * @return array<string, string>
 */
function dekorgenie_embed_script_attributes( $set = null ) {
	static $attributes = array();
	if ( is_array( $set ) ) {
		$attributes = $set;
	}
	return $attributes;
}

/**
 * Enqueue the hosted DekorGenie embed script.
 *
 * The widget is a hosted application served from the DekorGenie Site URL
 * configured in Settings; see readme.txt "External service".
 *
 * @param string               $site_url   Sanitized service origin.
 * @param array<string,string> $attributes data-* attributes for the script tag.
 */
function dekorgenie_embed_enqueue_script( $site_url, array $attributes ) {
	if ( wp_script_is( 'dekorgenie-embed', 'registered' ) ) {
		return;
	}
	wp_register_script(
		'dekorgenie-embed',
		$site_url . '/embed.js',
		array(),
		null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- remote service script; a ver query would break service caching.
		true
	);
	dekorgenie_embed_script_attributes( $attributes );
	wp_enqueue_script( 'dekorgenie-embed' );
}

/**
 * Add the data-* / async attributes to the enqueued embed script tag.
 *
 * @param string $tag    Script tag HTML.
 * @param string $handle Script handle.
 * @return string
 */
function dekorgenie_embed_filter_script_tag( $tag, $handle ) {
	if ( $handle !== 'dekorgenie-embed' ) {
		return $tag;
	}
	$extra = ' async';
	foreach ( dekorgenie_embed_script_attributes() as $name => $value ) {
		if ( $value === '' ) {
			continue;
		}
		$extra .= sprintf( ' %s="%s"', esc_attr( $name ), esc_attr( $value ) );
	}
	return str_replace( ' src=', $extra . ' src=', $tag );
}
add_filter( 'script_loader_tag', 'dekorgenie_embed_filter_script_tag', 10, 2 );

/**
 * Render shortcode. Loads DekorGenie hosted embed.js from the configured Site URL (documented external service).
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function dekorgenie_embed_render_shortcode( $atts ) {
	$settings = wp_parse_args( get_option( DEKORGENIE_EMBED_OPTION, array() ), dekorgenie_embed_default_settings() );

	$atts = shortcode_atts(
		array(
			'path'         => '',
			'path_key'     => '',
			'presentation' => $settings['presentation'],
			'api_url'      => $settings['api_url'],
			'site_url'     => $settings['site_url'],
			'button_text'  => $settings['button_text'],
			'min_height'   => $settings['min_height'],
			'product_url'  => '',
		),
		$atts,
		'dekorgenie_embed'
	);

	$path_key = trim( $atts['path'] !== '' ? $atts['path'] : $atts['path_key'] );
	if ( $path_key === '' && ! empty( $settings['path_key'] ) ) {
		$path_key = trim( $settings['path_key'] );
	}
	if ( $path_key === '' ) {
		if ( current_user_can( 'edit_posts' ) ) {
			return '<p class="dekorgenie-embed-error"><strong>DekorGenie:</strong> '
				. esc_html__( 'shortcode requires path="your_path_key" or set Path key under Settings → DekorGenie Embed.', 'dekorgenie-embed' )
				. '</p>';
		}
		return '';
	}

	$site_url     = dekorgenie_embed_sanitize_service_url( $atts['site_url'] );
	$api_url      = dekorgenie_embed_sanitize_service_url( $atts['api_url'] );
	$presentation = in_array( $atts['presentation'], array( 'inline', 'modal' ), true )
		? $atts['presentation']
		: 'modal';
	$button_text  = sanitize_text_field( $atts['button_text'] );
	$min_height   = absint( $atts['min_height'] );
	if ( $min_height < 320 ) {
		$min_height = 640;
	}
	$product_url = $atts['product_url'] !== ''
		? dekorgenie_embed_sanitize_service_url( $atts['product_url'] )
		: '';

	if ( $site_url === '' || $api_url === '' ) {
		if ( current_user_can( 'edit_posts' ) ) {
			return '<p class="dekorgenie-embed-error"><strong>DekorGenie:</strong> '
				. esc_html__( 'set valid http(s) Site URL and API URL under Settings → DekorGenie Embed.', 'dekorgenie-embed' )
				. '</p>';
		}
		return '';
	}

	$iframe_src = $site_url . '/embed/' . rawurlencode( $path_key );
	if ( $product_url !== '' && $presentation === 'inline' ) {
		$iframe_src = add_query_arg( 'productUrl', rawurlencode( $product_url ), $iframe_src );
	}

	dekorgenie_embed_enqueue_script(
		$site_url,
		array(
			'data-path-key'     => $path_key,
			'data-api-url'      => $api_url,
			'data-presentation' => $presentation,
			'data-button-text'  => $button_text,
			'data-product-url'  => $product_url,
		)
	);

	$inner = '';
	if ( $presentation === 'inline' ) {
		$inner = sprintf(
			'<div class="dg-embed-host" style="position:relative;width:100%%;height:100%%;min-height:%dpx;overflow:hidden;"><iframe src="%s" title="%s" style="position:absolute;inset:0;width:100%%;height:100%%;border:0;border-radius:12px;display:block;" allow="clipboard-write" loading="lazy"></iframe></div>',
			$min_height,
			esc_url( $iframe_src ),
			esc_attr__( 'DekorGenie', 'dekorgenie-embed' )
		);
	}

	return '<div class="dg-embed-root">' . $inner . '</div>';
}

/**
 * Settings menu.
 */
function dekorgenie_embed_admin_menu() {
	add_options_page(
		__( 'DekorGenie Embed', 'dekorgenie-embed' ),
		__( 'DekorGenie Embed', 'dekorgenie-embed' ),
		'manage_options',
		'dekorgenie-embed',
		'dekorgenie_embed_render_settings_page'
	);
}
add_action( 'admin_menu', 'dekorgenie_embed_admin_menu' );

/**
 * Register settings.
 */
function dekorgenie_embed_register_settings() {
	register_setting(
		'dekorgenie_embed',
		DEKORGENIE_EMBED_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'dekorgenie_embed_sanitize_settings',
			'default'           => dekorgenie_embed_default_settings(),
			'show_in_rest'      => false,
		)
	);
}
add_action( 'admin_init', 'dekorgenie_embed_register_settings' );

/**
 * @param array $input Raw options.
 * @return array<string, string>
 */
function dekorgenie_embed_sanitize_settings( $input ) {
	$defaults = dekorgenie_embed_default_settings();
	if ( ! is_array( $input ) ) {
		return $defaults;
	}
	$prev = wp_parse_args( get_option( DEKORGENIE_EMBED_OPTION, array() ), $defaults );
	$out  = array();

	$site            = isset( $input['site_url'] ) ? dekorgenie_embed_sanitize_service_url( $input['site_url'] ) : '';
	$api             = isset( $input['api_url'] ) ? dekorgenie_embed_sanitize_service_url( $input['api_url'] ) : '';
	$out['site_url'] = $site !== '' ? $site : $defaults['site_url'];
	$out['api_url']  = $api !== '' ? $api : $defaults['api_url'];
	$out['path_key'] = isset( $input['path_key'] )
		? sanitize_text_field( $input['path_key'] )
		: $defaults['path_key'];
	if ( isset( $input['api_key'] ) && $input['api_key'] !== '' ) {
		$out['api_key'] = sanitize_text_field( $input['api_key'] );
	} else {
		$out['api_key'] = isset( $prev['api_key'] ) ? $prev['api_key'] : '';
	}
	$pres                  = isset( $input['presentation'] ) ? sanitize_text_field( $input['presentation'] ) : 'modal';
	$out['presentation']   = in_array( $pres, array( 'inline', 'modal' ), true ) ? $pres : 'modal';
	$out['button_text']    = isset( $input['button_text'] )
		? sanitize_text_field( $input['button_text'] )
		: $defaults['button_text'];
	$out['min_height']     = isset( $input['min_height'] )
		? (string) max( 320, absint( $input['min_height'] ) )
		: $defaults['min_height'];
	$out['woo_auto_embed'] = ! empty( $input['woo_auto_embed'] ) ? '1' : '0';
	$hook                  = isset( $input['woo_hook'] ) ? sanitize_text_field( $input['woo_hook'] ) : $defaults['woo_hook'];
	$out['woo_hook']       = in_array( $hook, dekorgenie_embed_woo_hooks(), true ) ? $hook : $defaults['woo_hook'];
	$priority              = isset( $input['woo_hook_priority'] ) ? absint( $input['woo_hook_priority'] ) : 35;
	if ( $priority < 1 ) {
		$priority = 35;
	}
	if ( $priority > 999 ) {
		$priority = 999;
	}
	$out['woo_hook_priority']             = (string) $priority;
	$out['catalog_sync_on_save']          = ! empty( $input['catalog_sync_on_save'] ) ? '1' : '0';
	$out['catalog_request_ai_enrichment'] = ! empty( $input['catalog_request_ai_enrichment'] ) ? '1' : '0';
	$out['last_sync_message']             = isset( $prev['last_sync_message'] )
		? sanitize_text_field( $prev['last_sync_message'] )
		: '';
	return $out;
}

/**
 * Settings page.
 */
function dekorgenie_embed_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if (
		isset( $_POST['dekorgenie_sync_all'] )
		&& check_admin_referer( 'dekorgenie_sync_all' )
	) {
		$msg = dekorgenie_embed_sync_all_products();
		echo '<div class="notice notice-info"><p>' . esc_html( $msg ) . '</p></div>';
	}

	if (
		isset( $_POST['dekorgenie_test_connection'] )
		&& check_admin_referer( 'dekorgenie_test_connection' )
	) {
		$msg = dekorgenie_embed_test_connection();
		$ok  = strpos( $msg, 'OK' ) === 0;
		echo '<div class="notice ' . ( $ok ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $msg ) . '</p></div>';
	}

	$settings    = wp_parse_args( get_option( DEKORGENIE_EMBED_OPTION, array() ), dekorgenie_embed_default_settings() );
	$site_origin = dekorgenie_embed_site_origin();
	$woo_active  = class_exists( 'WooCommerce' );
	$opt         = DEKORGENIE_EMBED_OPTION;
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'DekorGenie Embed', 'dekorgenie-embed' ); ?></h1>
		<p>
			<?php
			echo esc_html__(
				'This plugin connects to the DekorGenie cloud service. You need a partner account, path key, and API key from https://dekorgenie.com',
				'dekorgenie-embed'
			);
			?>
		</p>
		<p><?php echo esc_html__( 'Shortcode:', 'dekorgenie-embed' ); ?>
			<code>[dekorgenie_embed path="YOUR_PATH_KEY"]</code>
		</p>
		<p>
			<?php echo esc_html__( 'Add this site origin to Allowed origins in the DekorGenie partner dashboard:', 'dekorgenie-embed' ); ?>
			<code><?php echo esc_html( $site_origin ); ?></code>
		</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'dekorgenie_embed' ); ?>
			<h2><?php esc_html_e( 'Connection', 'dekorgenie-embed' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="dg_site_url"><?php esc_html_e( 'DekorGenie Site URL', 'dekorgenie-embed' ); ?></label></th>
					<td>
						<input name="<?php echo esc_attr( $opt ); ?>[site_url]" type="url" id="dg_site_url" value="<?php echo esc_attr( $settings['site_url'] ); ?>" class="regular-text" required />
						<p class="description"><?php esc_html_e( 'Hosts embed.js and the design widget iframe (https recommended).', 'dekorgenie-embed' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dg_api_url"><?php esc_html_e( 'DekorGenie API URL', 'dekorgenie-embed' ); ?></label></th>
					<td>
						<input name="<?php echo esc_attr( $opt ); ?>[api_url]" type="url" id="dg_api_url" value="<?php echo esc_attr( $settings['api_url'] ); ?>" class="regular-text" required />
						<p class="description"><?php esc_html_e( 'Used for catalog sync and connection test.', 'dekorgenie-embed' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dg_path_key"><?php esc_html_e( 'Path key', 'dekorgenie-embed' ); ?></label></th>
					<td><input name="<?php echo esc_attr( $opt ); ?>[path_key]" type="text" id="dg_path_key" value="<?php echo esc_attr( $settings['path_key'] ); ?>" class="regular-text" autocomplete="off" placeholder="pbk_" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="dg_api_key"><?php esc_html_e( 'API key', 'dekorgenie-embed' ); ?></label></th>
					<td>
						<input name="<?php echo esc_attr( $opt ); ?>[api_key]" type="password" id="dg_api_key" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( $settings['api_key'] !== '' ? __( '(unchanged — enter to replace)', 'dekorgenie-embed' ) : 'dg_' ); ?>" />
						<p class="description"><?php esc_html_e( 'Stored in WordPress options. Used only for server-side catalog sync — never output on the public site.', 'dekorgenie-embed' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dg_presentation"><?php esc_html_e( 'Default presentation', 'dekorgenie-embed' ); ?></label></th>
					<td>
						<select name="<?php echo esc_attr( $opt ); ?>[presentation]" id="dg_presentation">
							<option value="modal" <?php selected( $settings['presentation'], 'modal' ); ?>><?php esc_html_e( 'Modal launcher', 'dekorgenie-embed' ); ?></option>
							<option value="inline" <?php selected( $settings['presentation'], 'inline' ); ?>><?php esc_html_e( 'Inline iframe', 'dekorgenie-embed' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dg_button_text"><?php esc_html_e( 'Modal button text', 'dekorgenie-embed' ); ?></label></th>
					<td><input name="<?php echo esc_attr( $opt ); ?>[button_text]" type="text" id="dg_button_text" value="<?php echo esc_attr( $settings['button_text'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="dg_min_height"><?php esc_html_e( 'Inline iframe min height (px)', 'dekorgenie-embed' ); ?></label></th>
					<td><input name="<?php echo esc_attr( $opt ); ?>[min_height]" type="number" min="320" id="dg_min_height" value="<?php echo esc_attr( $settings['min_height'] ); ?>" class="small-text" /></td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'WooCommerce product page embed', 'dekorgenie-embed' ); ?></h2>
			<?php if ( ! $woo_active ) : ?>
				<p class="description"><?php esc_html_e( 'WooCommerce is not active.', 'dekorgenie-embed' ); ?></p>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Auto-embed on product pages', 'dekorgenie-embed' ); ?></th>
					<td>
						<label>
							<input name="<?php echo esc_attr( $opt ); ?>[woo_auto_embed]" type="checkbox" value="1" <?php checked( $settings['woo_auto_embed'], '1' ); ?> <?php disabled( ! $woo_active ); ?> />
							<?php esc_html_e( 'Show the design button / widget and pass the product permalink as product_url', 'dekorgenie-embed' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dg_woo_hook"><?php esc_html_e( 'Product page hook', 'dekorgenie-embed' ); ?></label></th>
					<td>
						<select name="<?php echo esc_attr( $opt ); ?>[woo_hook]" id="dg_woo_hook" <?php disabled( ! $woo_active ); ?>>
							<?php foreach ( dekorgenie_embed_woo_hooks() as $hook_name ) : ?>
								<option value="<?php echo esc_attr( $hook_name ); ?>" <?php selected( $settings['woo_hook'], $hook_name ); ?>><?php echo esc_html( $hook_name ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dg_woo_priority"><?php esc_html_e( 'Hook priority', 'dekorgenie-embed' ); ?></label></th>
					<td><input name="<?php echo esc_attr( $opt ); ?>[woo_hook_priority]" type="number" min="1" max="999" id="dg_woo_priority" value="<?php echo esc_attr( $settings['woo_hook_priority'] ); ?>" class="small-text" <?php disabled( ! $woo_active ); ?> /></td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'WooCommerce catalog sync', 'dekorgenie-embed' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Pushes product data to your DekorGenie cloud catalog. Sync itself is free. Optional AI enrichment is a DekorGenie cloud feature that may use organization credits if enabled for your account by DekorGenie — it does not lock this plugin.', 'dekorgenie-embed' ); ?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Sync on product save', 'dekorgenie-embed' ); ?></th>
					<td>
						<label>
							<input name="<?php echo esc_attr( $opt ); ?>[catalog_sync_on_save]" type="checkbox" value="1" <?php checked( $settings['catalog_sync_on_save'], '1' ); ?> <?php disabled( ! $woo_active ); ?> />
							<?php esc_html_e( 'Push product to DekorGenie when created or updated', 'dekorgenie-embed' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Request AI enrichment', 'dekorgenie-embed' ); ?></th>
					<td>
						<label>
							<input name="<?php echo esc_attr( $opt ); ?>[catalog_request_ai_enrichment]" type="checkbox" value="1" <?php checked( $settings['catalog_request_ai_enrichment'], '1' ); ?> <?php disabled( ! $woo_active ); ?> />
							<?php esc_html_e( 'Ask DekorGenie to run cloud AI enrichment on sync (optional; may use DekorGenie credits)', 'dekorgenie-embed' ); ?>
						</label>
					</td>
				</tr>
			</table>
			<?php if ( ! empty( $settings['last_sync_message'] ) ) : ?>
				<p><strong><?php esc_html_e( 'Last sync / connection:', 'dekorgenie-embed' ); ?></strong> <?php echo esc_html( $settings['last_sync_message'] ); ?></p>
			<?php endif; ?>
			<?php submit_button(); ?>
		</form>

		<p>
			<form method="post" style="display:inline;">
				<?php wp_nonce_field( 'dekorgenie_test_connection' ); ?>
				<button type="submit" name="dekorgenie_test_connection" class="button" value="1">
					<?php esc_html_e( 'Test connection', 'dekorgenie-embed' ); ?>
				</button>
			</form>
			<?php if ( $woo_active ) : ?>
				<form method="post" style="display:inline;margin-left:8px;">
					<?php wp_nonce_field( 'dekorgenie_sync_all' ); ?>
					<button type="submit" name="dekorgenie_sync_all" class="button button-secondary" value="1">
						<?php esc_html_e( 'Sync all products now', 'dekorgenie-embed' ); ?>
					</button>
				</form>
			<?php endif; ?>
		</p>
		<p class="description"><?php esc_html_e( 'Save settings before testing. Test connection calls the DekorGenie API (catalog list) and checks that embed.js is reachable.', 'dekorgenie-embed' ); ?></p>
	</div>
	<?php
}

/**
 * Register WooCommerce hooks.
 */
function dekorgenie_embed_register_woo_hooks() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	$settings = wp_parse_args( get_option( DEKORGENIE_EMBED_OPTION, array() ), dekorgenie_embed_default_settings() );
	if ( ! empty( $settings['woo_auto_embed'] ) && $settings['woo_auto_embed'] === '1' && trim( $settings['path_key'] ) !== '' ) {
		$hook     = in_array( $settings['woo_hook'], dekorgenie_embed_woo_hooks(), true )
			? $settings['woo_hook']
			: 'woocommerce_after_add_to_cart_button';
		$priority = max( 1, absint( $settings['woo_hook_priority'] ) );
		add_action( $hook, 'dekorgenie_embed_render_on_product', $priority );
	}

	if ( ! empty( $settings['catalog_sync_on_save'] ) && $settings['catalog_sync_on_save'] === '1' ) {
		add_action( 'woocommerce_new_product', 'dekorgenie_embed_sync_product_by_id', 20, 1 );
		add_action( 'woocommerce_update_product', 'dekorgenie_embed_sync_product_by_id', 20, 1 );
		add_action( 'wp_trash_post', 'dekorgenie_embed_maybe_sync_trashed_product', 20, 1 );
	}
}
add_action( 'init', 'dekorgenie_embed_register_woo_hooks', 20 );

/**
 * Output shortcode on single product.
 */
function dekorgenie_embed_render_on_product() {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}
	$settings = wp_parse_args( get_option( DEKORGENIE_EMBED_OPTION, array() ), dekorgenie_embed_default_settings() );
	$path_key = trim( $settings['path_key'] );
	if ( $path_key === '' ) {
		return;
	}
	$presentation = in_array( $settings['presentation'], array( 'inline', 'modal' ), true )
		? $settings['presentation']
		: 'modal';
	$product_url  = get_permalink();
	if ( ! $product_url ) {
		return;
	}
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- do_shortcode returns escaped markup from our renderer.
	echo do_shortcode(
		sprintf(
			'[dekorgenie_embed path="%s" presentation="%s" product_url="%s"]',
			esc_attr( $path_key ),
			esc_attr( $presentation ),
			esc_url( $product_url )
		)
	);
}

/**
 * @param int $product_id Product ID.
 */
function dekorgenie_embed_sync_product_by_id( $product_id ) {
	$product_id = absint( $product_id );
	if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) {
		return;
	}
	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		return;
	}
	dekorgenie_embed_push_products( array( dekorgenie_embed_product_to_payload( $product ) ) );
}

/**
 * @param int $post_id Post ID.
 */
function dekorgenie_embed_maybe_sync_trashed_product( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 || get_post_type( $post_id ) !== 'product' || ! function_exists( 'wc_get_product' ) ) {
		return;
	}
	$product = wc_get_product( $post_id );
	if ( ! $product ) {
		return;
	}
	$payload           = dekorgenie_embed_product_to_payload( $product );
	$payload['active'] = false;
	$payload['status'] = 'trash';
	dekorgenie_embed_push_products( array( $payload ) );
}

/**
 * @param WC_Product $product Product.
 * @return array<string, mixed>
 */
function dekorgenie_embed_product_to_payload( $product ) {
	$cats = array();
	foreach ( $product->get_category_ids() as $tid ) {
		$term = get_term( $tid, 'product_cat' );
		if ( $term && ! is_wp_error( $term ) ) {
			$cats[] = array(
				'id'   => (int) $term->term_id,
				'name' => $term->name,
				'slug' => $term->slug,
			);
		}
	}

	$images   = array();
	$image_id = $product->get_image_id();
	if ( $image_id ) {
		$src = wp_get_attachment_url( $image_id );
		if ( $src ) {
			$images[] = array(
				'src' => $src,
				'alt' => (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ),
			);
		}
	}
	foreach ( $product->get_gallery_image_ids() as $gid ) {
		$src = wp_get_attachment_url( $gid );
		if ( $src ) {
			$images[] = array(
				'src' => $src,
				'alt' => (string) get_post_meta( $gid, '_wp_attachment_image_alt', true ),
			);
		}
	}

	return array(
		'id'                => $product->get_id(),
		'name'              => $product->get_name(),
		'permalink'         => $product->get_permalink(),
		'description'       => $product->get_description(),
		'short_description' => $product->get_short_description(),
		'status'            => $product->get_status(),
		'sku'               => $product->get_sku(),
		'regular_price'     => $product->get_regular_price(),
		'price'             => $product->get_price(),
		'categories'        => $cats,
		'images'            => $images,
		'active'            => $product->get_status() === 'publish',
	);
}

/**
 * @return string Status message (starts with OK on success).
 */
function dekorgenie_embed_test_connection() {
	$settings = wp_parse_args( get_option( DEKORGENIE_EMBED_OPTION, array() ), dekorgenie_embed_default_settings() );
	$api_url  = dekorgenie_embed_sanitize_service_url( $settings['api_url'] );
	$path_key = trim( $settings['path_key'] );
	$api_key  = trim( $settings['api_key'] );
	$site_url = dekorgenie_embed_sanitize_service_url( $settings['site_url'] );

	if ( $api_url === '' || $path_key === '' || $api_key === '' ) {
		return __( 'Missing API URL, path key, or API key. Save settings first.', 'dekorgenie-embed' );
	}

	$catalog_url = $api_url . '/api/public/v1/' . rawurlencode( $path_key ) . '/api/catalog/items?limit=1';
	$response    = wp_remote_get(
		$catalog_url,
		array(
			'timeout' => 20,
			'headers' => array(
				'Accept'        => 'application/json',
				'X-API-Key'     => $api_key,
				'Authorization' => 'ApiKey ' . $api_key,
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return __( 'Connection failed:', 'dekorgenie-embed' ) . ' ' . $response->get_error_message();
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( $code === 200 && is_array( $data ) && array_key_exists( 'items', $data ) ) {
		$total    = isset( $data['total'] ) ? (int) $data['total'] : count( $data['items'] );
		$embed_ok = '';
		if ( $site_url !== '' ) {
			$embed_js = wp_remote_get( $site_url . '/embed.js', array( 'timeout' => 10 ) );
			if ( ! is_wp_error( $embed_js ) && (int) wp_remote_retrieve_response_code( $embed_js ) === 200 ) {
				$embed_ok = ' ' . __( 'embed.js reachable.', 'dekorgenie-embed' );
			} else {
				$embed_ok = ' ' . __( 'Warning: embed.js not reachable at Site URL.', 'dekorgenie-embed' );
			}
		}
		$msg = sprintf(
			/* translators: %d: catalog item count */
			__( 'OK — API key + path key accepted. Catalog items total=%d.', 'dekorgenie-embed' ),
			$total
		) . $embed_ok;
		dekorgenie_embed_store_sync_message( $msg );
		return $msg;
	}

	$detail = '';
	if ( is_array( $data ) && ! empty( $data['message'] ) ) {
		$detail = ' — ' . sanitize_text_field( (string) $data['message'] );
	} elseif ( is_array( $data ) && ! empty( $data['error'] ) ) {
		$detail = ' — ' . sanitize_text_field( (string) $data['error'] );
	}
	$msg = sprintf(
		/* translators: %d: HTTP status code */
		__( 'Failed HTTP %d', 'dekorgenie-embed' ),
		$code
	) . $detail;
	dekorgenie_embed_store_sync_message( $msg );
	return $msg;
}

/**
 * @param array<int, array<string, mixed>> $products Product payloads.
 * @return string Status message.
 */
function dekorgenie_embed_push_products( array $products ) {
	$settings = wp_parse_args( get_option( DEKORGENIE_EMBED_OPTION, array() ), dekorgenie_embed_default_settings() );
	$api_url  = dekorgenie_embed_sanitize_service_url( $settings['api_url'] );
	$path_key = trim( $settings['path_key'] );
	$api_key  = trim( $settings['api_key'] );
	if ( $api_url === '' || $path_key === '' || $api_key === '' ) {
		$msg = __( 'Catalog sync skipped: set API URL, path key, and API key.', 'dekorgenie-embed' );
		dekorgenie_embed_store_sync_message( $msg );
		return $msg;
	}

	$url  = $api_url . '/api/public/v1/' . rawurlencode( $path_key ) . '/api/catalog/upsert';
	$body = array(
		'products'     => $products,
		'enrichWithAi' => ! empty( $settings['catalog_request_ai_enrichment'] ) && $settings['catalog_request_ai_enrichment'] === '1',
	);

	$response = wp_remote_post(
		$url,
		array(
			'timeout' => 60,
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'X-API-Key'     => $api_key,
				'Authorization' => 'ApiKey ' . $api_key,
			),
			'body'    => wp_json_encode( $body ),
		)
	);

	if ( is_wp_error( $response ) ) {
		$msg = __( 'Catalog sync failed:', 'dekorgenie-embed' ) . ' ' . $response->get_error_message();
		dekorgenie_embed_store_sync_message( $msg );
		return $msg;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) ) {
		$msg = sprintf(
			/* translators: %d: HTTP status */
			__( 'Catalog sync HTTP %d (invalid JSON)', 'dekorgenie-embed' ),
			$code
		);
		dekorgenie_embed_store_sync_message( $msg );
		return $msg;
	}

	$msg = sprintf(
		/* translators: 1: HTTP status code, 2: inserted count, 3: updated count, 4: skipped count, 5: AI status, 6: credits charged */
		__( 'Sync HTTP %1$d — inserted=%2$s updated=%3$s skipped=%4$s ai=%5$s charged=%6$s', 'dekorgenie-embed' ),
		$code,
		isset( $data['inserted'] ) ? $data['inserted'] : '?',
		isset( $data['updated'] ) ? $data['updated'] : '?',
		isset( $data['skipped'] ) ? $data['skipped'] : '?',
		isset( $data['ai']['status'] ) ? $data['ai']['status'] : '?',
		isset( $data['ai']['chargedCredits'] ) ? $data['ai']['chargedCredits'] : '?'
	);
	if ( ! empty( $data['errors'] ) && is_array( $data['errors'] ) ) {
		$first = $data['errors'][0];
		if ( is_array( $first ) && ! empty( $first['message'] ) ) {
			$msg .= ' — ' . sanitize_text_field( (string) $first['message'] );
		}
	}
	dekorgenie_embed_store_sync_message( $msg );
	return $msg;
}

/**
 * @param string $msg Message.
 */
function dekorgenie_embed_store_sync_message( $msg ) {
	$settings                      = wp_parse_args( get_option( DEKORGENIE_EMBED_OPTION, array() ), dekorgenie_embed_default_settings() );
	$settings['last_sync_message'] = sanitize_text_field( substr( (string) $msg, 0, 500 ) );
	update_option( DEKORGENIE_EMBED_OPTION, $settings, false );
}

/**
 * @return string
 */
function dekorgenie_embed_sync_all_products() {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return __( 'WooCommerce not available.', 'dekorgenie-embed' );
	}
	$page      = 1;
	$batch     = 40;
	$total_msg = array();
	do {
		$products = wc_get_products(
			array(
				'limit'  => $batch,
				'page'   => $page,
				'status' => array( 'publish', 'draft', 'private' ),
				'return' => 'objects',
			)
		);
		if ( empty( $products ) ) {
			break;
		}
		$payloads = array();
		foreach ( $products as $product ) {
			$payloads[] = dekorgenie_embed_product_to_payload( $product );
		}
		foreach ( array_chunk( $payloads, 50 ) as $chunk ) {
			$total_msg[] = dekorgenie_embed_push_products( $chunk );
		}
		++$page;
	} while ( count( $products ) === $batch );

	if ( empty( $total_msg ) ) {
		$msg = __( 'No products to sync.', 'dekorgenie-embed' );
		dekorgenie_embed_store_sync_message( $msg );
		return $msg;
	}
	return end( $total_msg );
}
