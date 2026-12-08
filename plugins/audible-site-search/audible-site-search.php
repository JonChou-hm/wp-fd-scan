<?php
/**
 * Plugin Name:       Audible Site Search
 * Plugin URI:        https://wordpress.org/plugins/audible-site-search/
 * Description:       Adds voice-powered search and live search suggestions to your WordPress site.
 * Version:           1.5
 * Requires at least: 5.0
 * Requires PHP:      7.2
 * Author:            OYM
 * Author URI:        https://www.onyourmark.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       audible-site-search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AUDISISE_VERSION', '1.5' );
define( 'AUDISISE_URL', plugin_dir_url( __FILE__ ) );

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

/**
 * Public post types that can appear in suggestions.
 *
 * Attachments are left out because they never have the "publish" status.
 *
 * @return string[]
 */
function audisise_allowed_post_types() {
	$types = get_post_types( array( 'public' => true ) );
	unset( $types['attachment'] );

	/**
	 * Filters the post types that Audible Site Search is allowed to search.
	 *
	 * @param string[] $types Post type names.
	 */
	return array_values( (array) apply_filters( 'audisise_allowed_post_types', $types ) );
}

/**
 * Turns a comma separated list into a safe list of public post types.
 *
 * An empty value means "all allowed post types". Unknown or non-public
 * types are dropped, so visitors can never search private post types.
 *
 * @param string|string[] $raw Raw value.
 * @return string[]
 */
function audisise_sanitize_post_types( $raw ) {
	if ( is_array( $raw ) ) {
		$raw = implode( ',', $raw );
	}

	$requested = array_filter( array_map( 'sanitize_key', explode( ',', (string) $raw ) ) );
	$allowed   = audisise_allowed_post_types();

	if ( empty( $requested ) ) {
		return $allowed;
	}

	return array_values( array_intersect( $requested, $allowed ) );
}

/**
 * Site language in the BCP 47 format the Web Speech API expects (en-US).
 *
 * @return string
 */
function audisise_default_lang() {
	return str_replace( '_', '-', get_locale() );
}

/* -------------------------------------------------------------------------
 * Front end assets (loaded only on pages that use the shortcode)
 * ---------------------------------------------------------------------- */

function audisise_register_assets() {
	wp_register_style(
		'audisise-style',
		AUDISISE_URL . 'assets/css/voice-search.css',
		array(),
		AUDISISE_VERSION
	);

	wp_register_script(
		'audisise-script',
		AUDISISE_URL . 'assets/js/voice-search.js',
		array(),
		AUDISISE_VERSION,
		true
	);

	wp_localize_script(
		'audisise-script',
		'audisiseSettings',
		array(
			'restUrl'  => esc_url_raw( rest_url( 'audisise/v1/suggest' ) ),
			'minChars' => 3,
			'i18n'     => array(
				/* translators: %s: search term */
				'seeAll'    => __( 'See all results for "%s"', 'audible-site-search' ),
				'noResults' => __( 'No suggestions found', 'audible-site-search' ),
				/* translators: %d: number of suggestions */
				'results'   => __( '%d suggestions available. Use the up and down arrow keys to choose one.', 'audible-site-search' ),
				'listening' => __( 'Listening…', 'audible-site-search' ),
				'noSpeech'  => __( 'We did not catch that. Please try again.', 'audible-site-search' ),
				'micDenied' => __( 'Microphone access is blocked. Please allow it in your browser to search by voice.', 'audible-site-search' ),
				'micError'  => __( 'Voice search could not start. Please type your search instead.', 'audible-site-search' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'audisise_register_assets' );

/* -------------------------------------------------------------------------
 * Shortcode: [audisise_voice_search]
 * ---------------------------------------------------------------------- */

function audisise_search_shortcode( $atts ) {
	static $instance = 0;
	$instance++;

	$atts = shortcode_atts(
		array(
			'post_types'  => '',
			'placeholder' => __( 'Type or speak to search...', 'audible-site-search' ),
			'results'     => 5,
			'lang'        => '',
			'auto_submit' => 'no',
		),
		$atts,
		'audisise_voice_search'
	);

	// Only limit post types when the attribute is used.
	$post_types = '' !== trim( (string) $atts['post_types'] ) ? audisise_sanitize_post_types( $atts['post_types'] ) : array();
	$results    = max( 1, min( 10, absint( $atts['results'] ) ) );
	$lang       = '' !== $atts['lang'] ? sanitize_text_field( $atts['lang'] ) : audisise_default_lang();
	$auto       = in_array( strtolower( (string) $atts['auto_submit'] ), array( 'yes', 'true', '1' ), true );

	// Make sure assets are registered even if a theme renders the shortcode early.
	if ( ! wp_script_is( 'audisise-script', 'registered' ) ) {
		audisise_register_assets();
	}
	wp_enqueue_style( 'audisise-style' );
	wp_enqueue_script( 'audisise-script' );

	/*
	 * The first search bar keeps the element IDs used up to version 1.4
	 * (#voice-search-container, #voice-search-input, ...) so custom CSS that
	 * sites already wrote for them keeps working after the update.
	 */
	$legacy = ( 1 === $instance );
	$ids    = $legacy
		? array(
			'form'    => 'voice-search-container',
			'input'   => 'voice-search-input',
			'mic'     => 'voice-search-button',
			'submit'  => 'search-button',
			'results' => 'voice-search-results',
		)
		: array(
			'form'    => 'audisise-' . $instance . '-form',
			'input'   => 'audisise-' . $instance . '-input',
			'mic'     => 'audisise-' . $instance . '-mic',
			'submit'  => 'audisise-' . $instance . '-submit',
			'results' => 'audisise-' . $instance . '-results',
		);

	ob_start();
	?>
	<div class="audisise"
		data-post-types="<?php echo esc_attr( implode( ',', $post_types ) ); ?>"
		data-results="<?php echo esc_attr( $results ); ?>"
		data-lang="<?php echo esc_attr( $lang ); ?>"
		data-auto-submit="<?php echo $auto ? '1' : '0'; ?>">
		<form id="<?php echo esc_attr( $ids['form'] ); ?>" class="audisise__form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<label class="audisise-sr-only" for="<?php echo esc_attr( $ids['input'] ); ?>"><?php esc_html_e( 'Search for:', 'audible-site-search' ); ?></label>
			<input type="text"
				id="<?php echo esc_attr( $ids['input'] ); ?>"
				class="audisise__input"
				enterkeyhint="search"
				name="s"
				value="<?php echo esc_attr( get_search_query() ); ?>"
				placeholder="<?php echo esc_attr( $atts['placeholder'] ); ?>"
				autocomplete="off"
				role="combobox"
				aria-autocomplete="list"
				aria-expanded="false"
				aria-controls="<?php echo esc_attr( $ids['results'] ); ?>">
			<?php foreach ( $post_types as $type ) : ?>
				<input type="hidden" name="post_type[]" value="<?php echo esc_attr( $type ); ?>">
			<?php endforeach; ?>
			<button type="button" id="<?php echo esc_attr( $ids['mic'] ); ?>" class="audisise__mic voice-icon" aria-label="<?php esc_attr_e( 'Search by voice', 'audible-site-search' ); ?>" aria-pressed="false" hidden>
				<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 14a3 3 0 0 0 3-3V5a3 3 0 0 0-6 0v6a3 3 0 0 0 3 3zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.92V21h2v-3.08A7 7 0 0 0 19 11h-2z"/></svg>
			</button>
			<button type="submit" id="<?php echo esc_attr( $ids['submit'] ); ?>" class="audisise__submit search-icon" aria-label="<?php esc_attr_e( 'Search', 'audible-site-search' ); ?>">
				<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M10 2a8 8 0 0 1 6.32 12.9l5.39 5.39-1.42 1.42-5.39-5.39A8 8 0 1 1 10 2zm0 2a6 6 0 1 0 0 12 6 6 0 0 0 0-12z"/></svg>
			</button>
		</form>
		<ul class="audisise__results" id="<?php echo esc_attr( $ids['results'] ); ?>" role="listbox" aria-label="<?php esc_attr_e( 'Search suggestions', 'audible-site-search' ); ?>" hidden></ul>
		<div class="audisise__status audisise-sr-only" role="status" aria-live="polite"></div>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'audisise_voice_search', 'audisise_search_shortcode' );

/* -------------------------------------------------------------------------
 * REST endpoint for suggestions: /wp-json/audisise/v1/suggest?q=term
 *
 * Public and read only, so no nonce. This keeps it working on sites that
 * use page caching, where a nonce in the page would expire.
 * ---------------------------------------------------------------------- */

function audisise_register_rest_route() {
	register_rest_route(
		'audisise/v1',
		'/suggest',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'audisise_rest_suggest',
			'permission_callback' => '__return_true',
			'args'                => array(
				'q'          => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'post_types' => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'per_page'   => array(
					'type'    => 'integer',
					'default' => 5,
					'minimum' => 1,
					'maximum' => 10,
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'audisise_register_rest_route' );

function audisise_rest_suggest( WP_REST_Request $request ) {
	$query_text = trim( (string) $request->get_param( 'q' ) );

	if ( mb_strlen( $query_text ) < 2 ) {
		return rest_ensure_response( array() );
	}
	$query_text = mb_substr( $query_text, 0, 100 );

	$post_types = audisise_sanitize_post_types( $request->get_param( 'post_types' ) );
	if ( empty( $post_types ) ) {
		return rest_ensure_response( array() );
	}

	$args = array(
		's'                      => $query_text,
		'post_type'              => $post_types,
		'post_status'            => 'publish',
		'has_password'           => false,
		'posts_per_page'         => (int) $request->get_param( 'per_page' ),
		'ignore_sticky_posts'    => true,
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	);

	/**
	 * Filters the WP_Query arguments used for suggestions.
	 *
	 * @param array           $args    Query arguments.
	 * @param WP_REST_Request $request The request.
	 */
	$query = new WP_Query( apply_filters( 'audisise_query_args', $args, $request ) );

	$charset = get_bloginfo( 'charset' );
	$items   = array();

	foreach ( $query->posts as $post ) {
		$type_object = get_post_type_object( $post->post_type );
		$items[]     = array(
			'title' => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, $charset ),
			'url'   => esc_url_raw( get_permalink( $post ) ),
			'type'  => $type_object ? $type_object->labels->singular_name : '',
		);
	}

	return rest_ensure_response( $items );
}

/* -------------------------------------------------------------------------
 * Admin: one-time usage notice on the Plugins screen, for admins only
 * ---------------------------------------------------------------------- */

function audisise_should_show_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id ) {
		return false;
	}
	return ! get_user_meta( get_current_user_id(), 'audisise_notice_dismissed', true );
}

function audisise_admin_notice() {
	if ( ! audisise_should_show_notice() ) {
		return;
	}
	?>
	<div class="notice notice-success is-dismissible audisise-notice" data-nonce="<?php echo esc_attr( wp_create_nonce( 'audisise_dismiss_notice' ) ); ?>">
		<p>
			<?php
			printf(
				/* translators: %s: shortcode */
				esc_html__( 'Audible Site Search is active. Add the search bar to any page, post or widget with the shortcode %s.', 'audible-site-search' ),
				'<code>[audisise_voice_search]</code>'
			);
			?>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'audisise_admin_notice' );

function audisise_admin_notice_script() {
	if ( ! audisise_should_show_notice() ) {
		return;
	}
	$script = "document.addEventListener('click',function(e){var b=e.target.closest('.audisise-notice .notice-dismiss');if(!b){return;}var n=b.closest('.audisise-notice');var d=new FormData();d.append('action','audisise_dismiss_notice');d.append('nonce',n.getAttribute('data-nonce'));fetch(ajaxurl,{method:'POST',credentials:'same-origin',body:d});});";
	wp_add_inline_script( 'common', $script );
}
add_action( 'admin_enqueue_scripts', 'audisise_admin_notice_script' );

function audisise_dismiss_notice() {
	check_ajax_referer( 'audisise_dismiss_notice', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( null, 403 );
	}
	update_user_meta( get_current_user_id(), 'audisise_notice_dismissed', 1 );
	wp_send_json_success();
}
add_action( 'wp_ajax_audisise_dismiss_notice', 'audisise_dismiss_notice' );

/* -------------------------------------------------------------------------
 * Privacy policy text (Settings > Privacy > Policy Guide)
 * ---------------------------------------------------------------------- */

function audisise_privacy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$content = __( 'When a visitor uses the microphone button in the site search, their browser converts speech to text using the Web Speech API. In some browsers, such as Google Chrome and Microsoft Edge, the audio is sent to the browser maker\'s speech recognition service to be processed. This site does not receive or store the audio. Only the resulting text is used to run the search.', 'audible-site-search' );
	wp_add_privacy_policy_content( 'Audible Site Search', wp_kses_post( wpautop( $content, false ) ) );
}
add_action( 'admin_init', 'audisise_privacy_content' );

/* -------------------------------------------------------------------------
 * Plugins screen: quick "How to use" link
 * ---------------------------------------------------------------------- */

function audisise_action_links( $links ) {
	$links[] = '<a href="https://wordpress.org/plugins/audible-site-search/#installation" target="_blank" rel="noopener noreferrer">' . esc_html__( 'How to use', 'audible-site-search' ) . '</a>';
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'audisise_action_links' );
