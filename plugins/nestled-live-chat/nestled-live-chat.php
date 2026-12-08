<?php
/**
 * Plugin Name:       Nestled Live Chat
 * Plugin URI:        https://nestled.chat/for/woocommerce
 * Description:       Adds the Nestled chat widget to your site. AI answers the questions you get every day from answers you wrote yourself, and hands anything else to a person.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Nestled
 * Author URI:        https://nestled.chat
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nestled-live-chat
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * What this plugin is, and what it deliberately is not.
 *
 * It is the snippet, with a form to hold the key. Nothing else. No dashboard, no
 * analytics, no tracking of its own, no admin notices, no bundled libraries — the
 * product lives at nestled.chat and duplicating any of it here would be a second
 * copy to keep in step.
 *
 * The whole reason it exists is that "paste this before </body>" is a theme edit,
 * and a theme edit is where a WordPress install stalls: the customer either does
 * not have the access, does not want to touch a child theme, or loses it at the
 * next theme update. One field and an Activate button is a different experience
 * to the same two minutes of work.
 * ─────────────────────────────────────────────────────────────────────────────
 */

// No direct file access. Standard guard: without it, hitting this file's URL
// executes it outside WordPress, with none of the constants or guards below.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NESTLED_LC_VERSION       = '1.0.0';
const NESTLED_LC_OPTION_KEY    = 'nestled_lc_website_key';
const NESTLED_LC_OPTION_SRC    = 'nestled_lc_embed_src';
const NESTLED_LC_DEFAULT_SRC   = 'https://widget.nestled.chat/embed.js';
const NESTLED_LC_OPTION_GROUP  = 'nestled_lc_settings';

/**
 * The website key's exact shape, as minted by the Nestled server:
 * `nst_` followed by 24 base64url characters.
 *
 * Validated rather than merely sanitised, because the failure it prevents is silent.
 * A key with a stray space or a truncated tail produces a page that loads the script,
 * finds no such website, and renders nothing at all — and the site owner has no way to
 * tell that apart from the plugin being broken. Better to refuse it in the form, where
 * there is somewhere to put the explanation.
 */
const NESTLED_LC_KEY_PATTERN = '/^nst_[A-Za-z0-9_-]{24}$/';

/**
 * Print the widget loader in the footer of the public site.
 *
 * ── Why the key rides on the tag, not in a global ────────────────────────────
 *
 * The documented snippet sets `window.NestledId` in an inline script. `embed.js` also
 * accepts `data-website-id` on its own tag, and that is the better fit here: it is one
 * element instead of two, WordPress's own script loader owns it (so caching and
 * combining plugins treat it like any other enqueued script), and there is no inline
 * JavaScript for a security plugin or a strict Content-Security-Policy to object to.
 *
 * The small `window.Nestled` stub IS still printed, before the loader. It is the command
 * queue: `embed.js` defines the real function when it arrives and drains anything queued
 * in the meantime, so without the stub a theme calling `Nestled('reset')` early throws
 * instead of being replayed. Nothing in this plugin needs it; somebody's theme might.
 */
function nestled_lc_enqueue() {
	// Admin, login, feeds and REST all go through other entry points; this hook only
	// fires on the front end. The remaining case worth excluding is the block editor's
	// iframe preview, where a chat widget over the editing surface helps nobody.
	if ( is_admin() || is_feed() ) {
		return;
	}

	$key = nestled_lc_key();
	if ( '' === $key ) {
		return;
	}

	$src = nestled_lc_embed_src();

	// The version argument is null on purpose, and Plugin Check warns about it.
	//
	// A version appends `?ver=` to the URL, and the URL here is not ours to version: it is
	// Nestled's loader, released on its own schedule and already served `Cache-Control:
	// no-cache` by the server that owns it. Stamping it with the PLUGIN's version would pin a
	// browser to whatever copy it fetched until this plugin next updates — freshness handed
	// from the party that knows to the party that does not.
	//
	// `null` rather than `false`, which would append WordPress's own version instead.
	wp_enqueue_script( 'nestled-live-chat', $src, array(), null, true );

	wp_add_inline_script(
		'nestled-live-chat',
		'window.Nestled=window.Nestled||function(){(Nestled.q=Nestled.q||[]).push(arguments)};',
		'before'
	);
}
add_action( 'wp_enqueue_scripts', 'nestled_lc_enqueue' );

/**
 * Add `data-website-id` to our own tag, and only ours.
 *
 * `script_loader_tag` runs for every enqueued script on the page, so the handle check is
 * not a nicety — without it this would rewrite other plugins' tags.
 *
 * `async` too: the widget must never be on the critical path of somebody else's site. It
 * is appended rather than set through `wp_enqueue_script`'s strategy argument so this
 * keeps working on WordPress below 6.3, which the plugin still supports.
 */
function nestled_lc_script_tag( $tag, $handle ) {
	if ( 'nestled-live-chat' !== $handle ) {
		return $tag;
	}

	$key = nestled_lc_key();
	if ( '' === $key ) {
		return $tag;
	}

	$attributes = sprintf( ' async data-website-id="%s"', esc_attr( $key ) );

	// Only the tag that actually loads the file.
	//
	// WordPress hands this filter every tag it printed for the handle in one string, and the
	// inline command-queue stub added by `wp_add_inline_script` is one of them. A plain
	// `str_replace( '<script ', ... )` decorated that too — `async` on an inline script means
	// nothing, and a website key on a tag that never fetches anything is just noise for the
	// next person reading the page source. The lookahead picks the tag carrying `src`.
	//
	// `preg_replace_callback` rather than `preg_replace`: the replacement is built from stored
	// input, and a callback cannot misread a `$` in it as a backreference.
	$replaced = preg_replace_callback(
		'/<script(?=[^>]*\ssrc=)/',
		static function () use ( $attributes ) {
			return '<script' . $attributes;
		},
		$tag,
		1
	);

	// preg_replace_callback returns null on failure; never ship a blank script tag.
	return null === $replaced ? $tag : $replaced;
}
add_filter( 'script_loader_tag', 'nestled_lc_script_tag', 10, 2 );

/** The stored key, or an empty string when unset or somehow invalid. */
function nestled_lc_key() {
	$key = (string) get_option( NESTLED_LC_OPTION_KEY, '' );

	// Re-checked on read, not only on save: an option can also arrive from an import,
	// WP-CLI or another plugin, none of which go through the settings form.
	return preg_match( NESTLED_LC_KEY_PATTERN, $key ) ? $key : '';
}

/**
 * Where the loader is fetched from.
 *
 * Almost nobody changes this. It exists because Nestled can be self-hosted, and a
 * self-hosted install serves its own `embed.js` from its own domain — with this
 * hardcoded, those customers could not use the plugin at all.
 */
function nestled_lc_embed_src() {
	$src = (string) get_option( NESTLED_LC_OPTION_SRC, '' );
	$src = esc_url_raw( $src );

	return '' !== $src ? $src : NESTLED_LC_DEFAULT_SRC;
}

/* ─────────────────────────────────────────────────────────────────────────────
 * Settings
 * ──────────────────────────────────────────────────────────────────────────── */

function nestled_lc_settings_menu() {
	add_options_page(
		__( 'Nestled Live Chat', 'nestled-live-chat' ),
		__( 'Nestled Live Chat', 'nestled-live-chat' ),
		'manage_options',
		'nestled-live-chat',
		'nestled_lc_settings_page'
	);
}
add_action( 'admin_menu', 'nestled_lc_settings_menu' );

/**
 * Registered through the Settings API rather than a hand-rolled form, which is what
 * supplies the nonce, the capability check and the "Settings saved" notice. Rolling
 * those by hand is how a settings page ends up with a CSRF hole.
 */
function nestled_lc_register_settings() {
	register_setting(
		NESTLED_LC_OPTION_GROUP,
		NESTLED_LC_OPTION_KEY,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'nestled_lc_sanitize_key',
			'default'           => '',
		)
	);

	register_setting(
		NESTLED_LC_OPTION_GROUP,
		NESTLED_LC_OPTION_SRC,
		array(
			'type'              => 'string',
			'sanitize_callback' => 'nestled_lc_sanitize_src',
			'default'           => '',
		)
	);
}
add_action( 'admin_init', 'nestled_lc_register_settings' );

/**
 * Keep the previous value when the new one is not a key.
 *
 * Returning '' on a bad paste would switch the widget off across the site because
 * somebody fat-fingered the field — a destructive outcome from a typo. The error
 * message says what was expected.
 */
function nestled_lc_sanitize_key( $value ) {
	$value = trim( sanitize_text_field( (string) $value ) );

	if ( '' === $value ) {
		return '';
	}

	if ( ! preg_match( NESTLED_LC_KEY_PATTERN, $value ) ) {
		add_settings_error(
			NESTLED_LC_OPTION_KEY,
			'nestled_lc_bad_key',
			__( 'That does not look like a Nestled website key. It starts with “nst_” and is 28 characters long — copy it from Websites → Install in your Nestled dashboard.', 'nestled-live-chat' ),
			'error'
		);

		return (string) get_option( NESTLED_LC_OPTION_KEY, '' );
	}

	return $value;
}

/** Only an https URL ending in a .js file. Empty means "use the default". */
function nestled_lc_sanitize_src( $value ) {
	$value = trim( (string) $value );

	if ( '' === $value ) {
		return '';
	}

	$clean = esc_url_raw( $value, array( 'https' ) );

	// The `.js` check is not about security — `esc_url_raw` has already done that work —
	// it catches the likelier mistake of pasting the dashboard URL into this field, which
	// would otherwise enqueue an HTML page as a script.
	if ( '' === $clean || ! preg_match( '/\.js$/i', wp_parse_url( $clean, PHP_URL_PATH ) ?? '' ) ) {
		add_settings_error(
			NESTLED_LC_OPTION_SRC,
			'nestled_lc_bad_src',
			__( 'The loader URL must be an https address ending in .js. Leave it empty unless you run Nestled on your own server.', 'nestled-live-chat' ),
			'error'
		);

		return (string) get_option( NESTLED_LC_OPTION_SRC, '' );
	}

	return $clean;
}

function nestled_lc_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$key    = (string) get_option( NESTLED_LC_OPTION_KEY, '' );
	$src    = (string) get_option( NESTLED_LC_OPTION_SRC, '' );
	$is_set = '' !== nestled_lc_key();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Nestled Live Chat', 'nestled-live-chat' ); ?></h1>

		<?php if ( $is_set ) : ?>
			<div class="notice notice-success inline">
				<p><?php esc_html_e( 'The chat is live on your site. Open your site in a new tab to see it.', 'nestled-live-chat' ); ?></p>
			</div>
		<?php else : ?>
			<div class="notice notice-info inline">
				<p>
					<?php
					printf(
						/* translators: %s: link to the Nestled dashboard */
						esc_html__( 'Paste your website key below to switch the chat on. You will find it in %s in your Nestled dashboard.', 'nestled-live-chat' ),
						'<strong>' . esc_html__( 'Websites → Install', 'nestled-live-chat' ) . '</strong>'
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( NESTLED_LC_OPTION_GROUP ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="nestled_lc_website_key"><?php esc_html_e( 'Website key', 'nestled-live-chat' ); ?></label>
					</th>
					<td>
						<input
							type="text"
							id="nestled_lc_website_key"
							name="<?php echo esc_attr( NESTLED_LC_OPTION_KEY ); ?>"
							value="<?php echo esc_attr( $key ); ?>"
							class="regular-text code"
							placeholder="nst_…"
							autocomplete="off"
							spellcheck="false"
						/>
						<p class="description">
							<?php esc_html_e( 'One key per website. Leave it empty to switch the chat off without deactivating the plugin.', 'nestled-live-chat' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="nestled_lc_embed_src"><?php esc_html_e( 'Loader URL', 'nestled-live-chat' ); ?></label>
					</th>
					<td>
						<input
							type="url"
							id="nestled_lc_embed_src"
							name="<?php echo esc_attr( NESTLED_LC_OPTION_SRC ); ?>"
							value="<?php echo esc_attr( $src ); ?>"
							class="regular-text code"
							placeholder="<?php echo esc_attr( NESTLED_LC_DEFAULT_SRC ); ?>"
							autocomplete="off"
							spellcheck="false"
						/>
						<p class="description">
							<?php
							printf(
								/* translators: %s: the default loader URL */
								esc_html__( 'Only if you run Nestled on your own server. Empty uses %s.', 'nestled-live-chat' ),
								'<code>' . esc_html( NESTLED_LC_DEFAULT_SRC ) . '</code>'
							);
							?>
						</p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Where the key comes from', 'nestled-live-chat' ); ?></h2>
		<ol>
			<li>
				<?php
				printf(
					/* translators: %s: link to nestled.chat */
					wp_kses( __( 'Create a free account at %s — fourteen days with everything switched on, no card.', 'nestled-live-chat' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ),
					'<a href="https://nestled.chat" target="_blank" rel="noopener noreferrer">nestled.chat</a>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'Add your website. The key is shown on the Install screen.', 'nestled-live-chat' ); ?></li>
			<li><?php esc_html_e( 'Paste it above and save. The Install screen tells you the moment it sees your site.', 'nestled-live-chat' ); ?></li>
		</ol>
	</div>
	<?php
}

/** A Settings link on the plugins list, so the first thing to do after activating is one click away. */
function nestled_lc_action_links( $links ) {
	$settings = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'options-general.php?page=nestled-live-chat' ) ),
		esc_html__( 'Settings', 'nestled-live-chat' )
	);

	array_unshift( $links, $settings );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'nestled_lc_action_links' );
