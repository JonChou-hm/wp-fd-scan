<?php
/**
 * Plugin Name:       LaunchFriend Booking
 * Description:       Add your LaunchFriend booking calendar and a "Book now" button to any page. Bookings, deposits and reminders are handled by your LaunchFriend account.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            LaunchFriend
 * Author URI:        https://launchfriend.co
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       launchfriend-booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LAUNCHFRIEND_ORIGIN', 'https://launchfriend.co' );
define( 'LAUNCHFRIEND_VERSION', '1.0.0' );

/** Business IDs are lowercase letters, numbers and dashes, like the embed code's data-business. */
function launchfriend_clean_business( $raw ) {
	$raw = strtolower( trim( (string) $raw ) );
	// Accept a pasted booking link or embed code too: pull the ID out of it.
	if ( preg_match( '~/book/([a-z0-9-]+)~', $raw, $m ) || preg_match( '~data-business="([a-z0-9-]+)"~', $raw, $m ) ) {
		$raw = $m[1];
	}
	return substr( preg_replace( '/[^a-z0-9-]/', '', $raw ), 0, 100 );
}

function launchfriend_business( $override = '' ) {
	$slug = launchfriend_clean_business( $override );
	return $slug ? $slug : launchfriend_clean_business( get_option( 'launchfriend_business', '' ) );
}

function launchfriend_booking_url( $slug ) {
	return LAUNCHFRIEND_ORIGIN . '/book/' . rawurlencode( $slug );
}

/** The calendar: an iframe of the business's booking page, sized by assets/frame.js. */
function launchfriend_render_booking( $atts = array() ) {
	$atts = shortcode_atts( array( 'business' => '' ), (array) $atts, 'launchfriend_booking' );
	$slug = launchfriend_business( $atts['business'] );
	if ( ! $slug ) {
		return current_user_can( 'manage_options' )
			? '<p><em>' . esc_html__( 'LaunchFriend: add your business ID under Settings → LaunchFriend.', 'launchfriend-booking' ) . '</em></p>'
			: '';
	}
	wp_enqueue_script( 'launchfriend-frame' );
	return sprintf(
		'<iframe class="launchfriend-booking" src="%s" title="%s" loading="lazy" allow="payment" style="display:block;width:100%%;max-width:560px;margin:0 auto;border:0;height:760px;background:transparent;"></iframe>',
		esc_url( launchfriend_booking_url( $slug ) . '?embed=1' ),
		esc_attr__( 'Book online', 'launchfriend-booking' )
	);
}

/** A plain "Book now" link to the hosted booking page. */
function launchfriend_render_button( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'business' => '',
			'text'     => __( 'Book now', 'launchfriend-booking' ),
			'color'    => '#1885B7',
		),
		(array) $atts,
		'launchfriend_button'
	);
	$slug = launchfriend_business( $atts['business'] );
	if ( ! $slug ) {
		return '';
	}
	$color = sanitize_hex_color( $atts['color'] );
	return sprintf(
		'<a class="launchfriend-button" href="%s" target="_blank" rel="noopener" style="display:inline-block;padding:12px 22px;border-radius:999px;background:%s;color:#fff;font-weight:700;text-decoration:none;">%s</a>',
		esc_url( launchfriend_booking_url( $slug ) ),
		esc_attr( $color ? $color : '#1885B7' ),
		esc_html( $atts['text'] )
	);
}

add_action(
	'init',
	function () {
		// Shipped inside the plugin: WordPress.org doesn't allow loading code from our server.
		wp_register_script( 'launchfriend-frame', plugins_url( 'assets/frame.js', __FILE__ ), array(), LAUNCHFRIEND_VERSION, true );
		wp_register_script(
			'launchfriend-blocks',
			plugins_url( 'assets/blocks.js', __FILE__ ),
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
			LAUNCHFRIEND_VERSION,
			true
		);

		add_shortcode( 'launchfriend_booking', 'launchfriend_render_booking' );
		add_shortcode( 'launchfriend_button', 'launchfriend_render_button' );

		if ( function_exists( 'register_block_type' ) ) {
			register_block_type(
				'launchfriend/booking',
				array(
					'editor_script'   => 'launchfriend-blocks',
					'render_callback' => 'launchfriend_render_booking',
					'attributes'      => array( 'business' => array( 'type' => 'string', 'default' => '' ) ),
				)
			);
			register_block_type(
				'launchfriend/button',
				array(
					'editor_script'   => 'launchfriend-blocks',
					'render_callback' => 'launchfriend_render_button',
					'attributes'      => array(
						'business' => array( 'type' => 'string', 'default' => '' ),
						'text'     => array( 'type' => 'string', 'default' => 'Book now' ),
						'color'    => array( 'type' => 'string', 'default' => '#1885B7' ),
					),
				)
			);
		}
	}
);

// --- Settings → LaunchFriend ------------------------------------------------

add_action(
	'admin_init',
	function () {
		register_setting(
			'launchfriend',
			'launchfriend_business',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'launchfriend_clean_business',
				'default'           => '',
			)
		);
	}
);

add_action(
	'admin_menu',
	function () {
		add_options_page( 'LaunchFriend', 'LaunchFriend', 'manage_options', 'launchfriend', 'launchfriend_settings_page' );
	}
);

function launchfriend_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$slug = launchfriend_business();
	?>
	<div class="wrap">
		<h1>LaunchFriend Booking</h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'launchfriend' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="launchfriend_business">Business ID</label></th>
					<td>
						<input name="launchfriend_business" id="launchfriend_business" type="text" class="regular-text" value="<?php echo esc_attr( $slug ); ?>" placeholder="acme-pools" />
						<p class="description">In your LaunchFriend dashboard: Website tab → Website setup → "I have my own website". Paste your booking link or embed code here, or just the ID.</p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php if ( $slug ) : ?>
			<h2>Add it to a page</h2>
			<p>In the block editor, add the <strong>LaunchFriend Booking</strong> or <strong>LaunchFriend Book Now Button</strong> block. Or use a shortcode:</p>
			<p><code>[launchfriend_booking]</code> &nbsp; <code>[launchfriend_button text="Book now"]</code></p>
			<p><a href="<?php echo esc_url( launchfriend_booking_url( $slug ) ); ?>" target="_blank" rel="noopener">Preview your booking page</a></p>
		<?php endif; ?>
	</div>
	<?php
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=launchfriend' ) ) . '">Settings</a>' );
		return $links;
	}
);
