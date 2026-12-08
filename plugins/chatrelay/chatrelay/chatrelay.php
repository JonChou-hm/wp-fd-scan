<?php
/**
 * Plugin Name:       ChatRelay
 * Description:       Puts your ChatRelay chat box on every page of your site. Enquiries land in WhatsApp, Telegram, Slack, email or the ChatRelay app, and you reply from there.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            ChatRelay
 * Author URI:        https://chatrelay.co.uk/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chatrelay
 *
 * @package ChatRelay
 */

defined( 'ABSPATH' ) || exit;

define( 'CHATRELAY_VERSION', '1.0.0' );
define( 'CHATRELAY_OPTION', 'chatrelay_settings' );

// THE SAME ADDRESS AS THE INSTALL LINE, with no query string. The loader works
// out the site from the Referer and the data-id, and a ?ver= on the end would
// make every WordPress site a different address for the same file.
define( 'CHATRELAY_SRC', 'https://chatrelay.co.uk/c.js' );

// WHERE AN OWNER IS SENT FOR HELP. Customer help pages on our own site, opened
// in a new tab; wp-admin itself never calls out to us.
define( 'CHATRELAY_HELP_ID', 'https://chatrelay.co.uk/help#wordpress' );
define( 'CHATRELAY_HELP_STATUS', 'https://chatrelay.co.uk/help#status' );

/**
 * The saved settings, always with both keys, so callers never check.
 *
 * @return array{id: string, hide: int[]}
 */
function chatrelay_settings() {
	$saved = get_option( CHATRELAY_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();

	// CHECKED AGAIN ON THE WAY OUT, not only by the form: an ID set some other
	// way, like WP-CLI or a settings import, must not put a broken tag on the site.
	$id = isset( $saved['id'] ) && is_string( $saved['id'] ) ? chatrelay_parse_id( $saved['id'] ) : false;

	return array(
		'id'   => false !== $id ? $id : '',
		'hide' => isset( $saved['hide'] ) && is_array( $saved['hide'] ) ? array_map( 'absint', $saved['hide'] ) : array(),
	);
}

/**
 * Reads a website ID out of whatever the owner pasted.
 *
 * ONE ID, HOWEVER IT ARRIVES. Owners copy from their setup email, so they paste
 * the ID, the ID with a space in it, or the whole install line. All three are
 * the same answer. IDs are Crockford base32 (lib/ids.js in the app), which has
 * no I, L, O or U, so an O typed for a zero, or an I or L for a one, is read the
 * way Crockford reads them rather than refused.
 *
 * @param string $raw What was typed or pasted.
 * @return string|false The ID in capitals, or false when it is not one.
 */
function chatrelay_parse_id( $raw ) {
	$raw = (string) $raw;

	// Mail apps turn straight quotes into curly ones, so either kind is fine.
	if ( preg_match( '/data-id\s*=\s*["\'\x{201C}\x{201D}\x{2018}\x{2019}]?\s*([0-9A-Za-z][0-9A-Za-z \-]*)/u', $raw, $found ) ) {
		$raw = $found[1];
	} else {
		$raw = sanitize_text_field( $raw );
	}

	$id = strtoupper( preg_replace( '/[\s\-]+/', '', $raw ) );
	$id = strtr( $id, 'OIL', '011' );

	return preg_match( '/^[0-9A-HJKMNP-TV-Z]{12}$/', $id ) ? $id : false;
}

/*
 * THE FRONT END. wp_enqueue_scripts never runs in wp-admin or on the login
 * page, so the chat box only ever goes on the pages visitors see.
 */

/**
 * Whether this front-end request shows the chat box.
 *
 * HIDDEN PAGES ARE PAGES, CHECKED AS PAGES. The hide list holds page IDs, and a
 * category or tag has an ID of its own that can be the same number, so the list
 * is only read on a page, on the page WordPress uses for the blog, and on
 * WooCommerce's Shop page, which WordPress treats as a list of products rather
 * than as the page it is.
 *
 * @return bool
 */
function chatrelay_shows_here() {
	$settings = chatrelay_settings();

	if ( '' === $settings['id'] ) {
		return false;
	}
	if ( ! $settings['hide'] ) {
		return true;
	}

	$page = 0;
	if ( is_page() || is_home() ) {
		$page = get_queried_object_id();
	} elseif ( function_exists( 'is_shop' ) && function_exists( 'wc_get_page_id' ) && is_shop() ) {
		$page = (int) wc_get_page_id( 'shop' );
	}
	return ! ( $page > 0 && in_array( $page, $settings['hide'], true ) );
}

/**
 * Adds the chat box script, deferred, in the footer.
 */
function chatrelay_enqueue() {
	if ( ! chatrelay_shows_here() ) {
		return;
	}
	// A null version, so WordPress adds no ?ver= (see CHATRELAY_SRC).
	wp_enqueue_script(
		'chatrelay',
		CHATRELAY_SRC,
		array(),
		null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'chatrelay_enqueue' );

/**
 * Gives the script tag the same attributes as the install line.
 *
 * THE SAME TAG AS THE INSTALL LINE. data-id tells the loader whose chat box it
 * is. The rest keep caching and speed-up tools from bundling, delaying or
 * rewriting it, which is the usual reason a chat box goes missing on WordPress:
 * data-cfasync for Cloudflare's Rocket Loader (it must come before src, so it
 * goes straight after "<script"), data-no-optimize and data-no-defer for
 * LiteSpeed and Autoptimize, data-nowprocket for WP Rocket.
 *
 * @param string $tag    The script tag WordPress made.
 * @param string $handle The script's handle.
 * @return string
 */
function chatrelay_script_tag( $tag, $handle ) {
	if ( 'chatrelay' !== $handle ) {
		return $tag;
	}
	$settings = chatrelay_settings();
	$extra    = ' data-cfasync="false" data-id="' . esc_attr( $settings['id'] ) . '" data-no-optimize="1" data-no-defer="1" data-nowprocket';

	// DEFERRED, ALWAYS, as the install line is. WordPress drops its own defer
	// when another plugin adds an inline script after ours, and nothing needs
	// to run after the loader, so the attribute goes back on.
	if ( ! preg_match( '/\sdefer[\s>=]/', $tag ) ) {
		$extra .= ' defer';
	}

	// Only our own tag, in case anything else rode along on this handle.
	return preg_replace( '/<script(?=[^>]*\sid=(["\'])chatrelay-js\1)/', '<script' . $extra, $tag, 1 );
}
add_filter( 'script_loader_tag', 'chatrelay_script_tag', 10, 2 );

/*
 * WP-ADMIN. One page under Settings, for people who can manage options.
 */

/**
 * Registers the one option, with its sanitiser.
 */
function chatrelay_register_setting() {
	register_setting(
		'chatrelay',
		CHATRELAY_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'chatrelay_sanitize',
			'default'           => array(
				'id'   => '',
				'hide' => array(),
			),
			'show_in_rest'      => false,
		)
	);
}
add_action( 'admin_init', 'chatrelay_register_setting' );

/**
 * Cleans what the settings form sent.
 *
 * RUN TWICE ON THE FIRST SAVE, BY WORDPRESS. When the option does not exist
 * yet, update_option hands it to add_option, which sanitises it again. So this
 * takes its own output back unchanged, and says a thing is wrong only once.
 *
 * A WRONG ID KEEPS THE OLD ONE. A typo should not take a working chat box off
 * the site, so the saved ID stays and the owner is told what to fix.
 *
 * @param mixed $input The submitted values.
 * @return array{id: string, hide: int[]}
 */
function chatrelay_sanitize( $input ) {
	static $told = false;

	$input = is_array( $input ) ? $input : array();
	$old   = chatrelay_settings();
	$clean = array(
		'id'   => $old['id'],
		'hide' => array(),
	);

	$raw = isset( $input['id'] ) && is_scalar( $input['id'] ) ? trim( (string) $input['id'] ) : '';
	$id  = chatrelay_parse_id( $raw );

	if ( '' === $raw ) {
		$clean['id'] = '';
	} elseif ( false !== $id ) {
		$clean['id'] = $id;
	} elseif ( ! $told ) {
		$told = true;
		add_settings_error(
			CHATRELAY_OPTION,
			'chatrelay-id',
			__( 'That is not a website ID, so it was not saved. A website ID is 12 letters and numbers, like K3F8P2QW7NRT, and it is in your setup email.', 'chatrelay' )
		);
	}

	if ( isset( $input['hide'] ) && is_array( $input['hide'] ) ) {
		foreach ( $input['hide'] as $page ) {
			$page = absint( $page );
			if ( $page && chatrelay_is_page( $page ) ) {
				$clean['hide'][] = $page;
			}
		}
		$clean['hide'] = array_values( array_unique( $clean['hide'] ) );
	}

	return $clean;
}

/**
 * Adds Settings, then ChatRelay.
 */
function chatrelay_add_page() {
	add_options_page(
		__( 'ChatRelay', 'chatrelay' ),
		__( 'ChatRelay', 'chatrelay' ),
		'manage_options',
		'chatrelay',
		'chatrelay_render_page'
	);
}
add_action( 'admin_menu', 'chatrelay_add_page' );

/**
 * The settings page's few styles, on that page only.
 *
 * @param string $hook The admin page being loaded.
 */
function chatrelay_admin_style( $hook ) {
	if ( 'settings_page_chatrelay' !== $hook ) {
		return;
	}
	// A handle with no file, so the styles go inline and nothing is fetched.
	wp_register_style( 'chatrelay-admin', false, array(), CHATRELAY_VERSION );
	wp_enqueue_style( 'chatrelay-admin' );
	wp_add_inline_style(
		'chatrelay-admin',
		'.chatrelay-pages{max-height:16em;overflow:auto;padding:8px 12px;border:1px solid #c3c4c7;background:#fff;max-width:32em}'
		. '.chatrelay-pages label{display:block;margin:4px 0}'
		. '.chatrelay-dot{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:8px;vertical-align:middle}'
		. '.chatrelay-dot-on{background:#00a32a}.chatrelay-dot-off{background:#8c8f94}'
	);
}
add_action( 'admin_enqueue_scripts', 'chatrelay_admin_style' );

/**
 * A Settings link on the Plugins screen, where people look first.
 *
 * @param string[] $links The plugin's action links.
 * @return string[]
 */
function chatrelay_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=chatrelay' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'chatrelay' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'chatrelay_action_links' );

/**
 * Whether a post ID is a page, for the hide list.
 *
 * @param int $id A post ID.
 * @return bool
 */
function chatrelay_is_page( $id ) {
	return 'page' === get_post_type( $id );
}

/**
 * The status line, worked out on this site alone.
 *
 * NO CALL TO US FROM HERE. ChatRelay has no public way to ask whether a chat
 * box has loaded, on purpose: one that answered for any website ID would tell
 * strangers which IDs exist. So this says what the plugin itself knows, that
 * the line is on the site, and points to /status, which knows when it last
 * loaded.
 *
 * @param array{id: string, hide: int[]} $settings The saved settings.
 */
function chatrelay_render_status( $settings ) {
	if ( '' === $settings['id'] ) {
		echo '<p><span class="chatrelay-dot chatrelay-dot-off" aria-hidden="true"></span>';
		esc_html_e( 'Not on your site yet. Add your website ID above and save.', 'chatrelay' );
		echo '</p>';
		return;
	}

	// Only pages still there: a hidden page deleted since is not one.
	$hidden = count( array_filter( $settings['hide'], 'chatrelay_is_page' ) );

	echo '<p><span class="chatrelay-dot chatrelay-dot-on" aria-hidden="true"></span>';
	if ( $hidden ) {
		echo esc_html(
			sprintf(
				/* translators: %d: how many pages the chat box is hidden on. */
				_n(
					'Your chat box is on every page of your site, apart from %d hidden page.',
					'Your chat box is on every page of your site, apart from %d hidden pages.',
					$hidden,
					'chatrelay'
				),
				$hidden
			)
		);
	} else {
		esc_html_e( 'Your chat box is on every page of your site.', 'chatrelay' );
	}
	echo '</p><p class="description">';
	echo wp_kses(
		__( 'To see when it last loaded, send <code>/status</code> in the chat where you manage ChatRelay. The first time it loads on your website, you get a message to say it is on.', 'chatrelay' ),
		array( 'code' => array() )
	);
	echo ' <a href="' . esc_url( CHATRELAY_HELP_STATUS ) . '" target="_blank" rel="noopener noreferrer">';
	esc_html_e( 'Is everything working?', 'chatrelay' );
	echo '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'chatrelay' ) . '</span></a>';
	echo ' &middot; <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">';
	esc_html_e( 'Open your site', 'chatrelay' );
	echo '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'chatrelay' ) . '</span></a></p>';
}

/**
 * The settings page.
 */
function chatrelay_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings = chatrelay_settings();
	$pages    = get_pages(
		array(
			'post_status' => 'publish,private,draft,future,pending',
			'sort_column' => 'menu_order,post_title',
		)
	);
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<p><?php esc_html_e( 'Your chat box goes on every page of your site. Messages from it land wherever you chose when you signed up.', 'chatrelay' ); ?></p>

		<form method="post" action="options.php">
			<?php settings_fields( 'chatrelay' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="chatrelay-id"><?php esc_html_e( 'Website ID', 'chatrelay' ); ?></label></th>
					<td>
						<input name="<?php echo esc_attr( CHATRELAY_OPTION ); ?>[id]" id="chatrelay-id" type="text" class="regular-text code" value="<?php echo esc_attr( $settings['id'] ); ?>" placeholder="K3F8P2QW7NRT" maxlength="400" autocomplete="off" spellcheck="false" aria-describedby="chatrelay-id-help">
						<p class="description" id="chatrelay-id-help">
							<?php esc_html_e( '12 letters and numbers, in your setup email. It is the data-id in your line, and pasting the whole line works too.', 'chatrelay' ); ?>
							<a href="<?php echo esc_url( CHATRELAY_HELP_ID ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Where do I find this?', 'chatrelay' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'chatrelay' ); ?></span></a>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Hide it on', 'chatrelay' ); ?></th>
					<td>
						<?php if ( $pages ) : ?>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Pages that do not show the chat box', 'chatrelay' ); ?></legend>
								<div class="chatrelay-pages">
									<?php foreach ( $pages as $page ) : ?>
										<label>
											<input type="checkbox" name="<?php echo esc_attr( CHATRELAY_OPTION ); ?>[hide][]" value="<?php echo esc_attr( (string) $page->ID ); ?>" <?php checked( in_array( (int) $page->ID, $settings['hide'], true ) ); ?>>
											<?php
											$title = '' !== $page->post_title ? $page->post_title : __( '(no title)', 'chatrelay' );
											echo esc_html( str_repeat( '— ', count( get_post_ancestors( $page ) ) ) . $title );
											?>
										</label>
									<?php endforeach; ?>
								</div>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Optional. Tick any page that should not show the chat box, like a checkout. Every other page shows it.', 'chatrelay' ); ?></p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'Your site has no pages yet, so there is nothing to hide it on.', 'chatrelay' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'chatrelay' ); ?></th>
					<td><?php chatrelay_render_status( $settings ); ?></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
