<?php
/**
 * Plugin Name: Clicksora Click Fraud Protection
 * Plugin URI: https://clicksora.com/features
 * Description: Official WordPress integration for Clicksora. Automatically injects the click fraud tracking snippet into your site. Simply enter your Tracking ID and you're protected.
 * Version: 1.9.3
 * Requires at least: 5.2
 * Requires PHP: 7.4
 * Author: Clicksora
 * Author URI: https://clicksora.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: clicksora-click-fraud-protection
 * Domain Path: /languages
 *
 * @package ClicksoraClickFraudProtection
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'CLICKSORA_VERSION' ) ) {
	define( 'CLICKSORA_VERSION', '1.9.3' );
}

if ( ! defined( 'CLICKSORA_OPTION_NAME' ) ) {
	define( 'CLICKSORA_OPTION_NAME', 'clicksora_settings' );
}

if ( ! defined( 'CLICKSORA_SCRIPT_URL' ) ) {
	define( 'CLICKSORA_SCRIPT_URL', 'https://app.clicksora.com/t.js' );
}

if ( ! defined( 'CLICKSORA_PIXEL_URL' ) ) {
	define( 'CLICKSORA_PIXEL_URL', 'https://app.clicksora.com/api/track/pixel' );
}

/**
 * Whether a value has the shape of a real Clicksora Tracking ID.
 *
 * Clicksora mints tracking IDs as a URL-safe base64 string
 * (crypto.randomBytes(12) -> base64url), i.e. 16 characters drawn from
 * [A-Za-z0-9_-] with no fixed prefix. We validate that shape leniently
 * (16-64 chars of the base64url alphabet) so a well-formed ID reads as
 * "configured" while obvious junk (blank, too short, wrong characters)
 * does not. This is a format check only — it can never confirm that the
 * ID is linked to a live Clicksora account.
 *
 * @param mixed $tid Candidate tracking ID.
 * @return bool True when the value looks like a Clicksora Tracking ID.
 */
function clicksora_is_valid_tracking_id( $tid ) {
	return is_string( $tid ) && (bool) preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $tid );
}

/**
 * Register the Clicksora settings page under the Settings menu.
 *
 * @return void
 */
function clicksora_admin_menu() {
	add_options_page(
		__( 'Clicksora Settings', 'clicksora-click-fraud-protection' ),
		__( 'Clicksora', 'clicksora-click-fraud-protection' ),
		'manage_options',
		'clicksora-click-fraud-protection',
		'clicksora_options_page'
	);
}
add_action( 'admin_menu', 'clicksora_admin_menu' );

/**
 * Enqueue admin CSS for the Clicksora settings page.
 *
 * @param string $hook_suffix The current admin page hook suffix.
 * @return void
 */
function clicksora_admin_enqueue( $hook_suffix ) {
	if ( 'settings_page_clicksora-click-fraud-protection' !== $hook_suffix ) {
		return;
	}
	wp_enqueue_style(
		'clicksora-admin',
		plugin_dir_url( __FILE__ ) . 'css/admin.css',
		array(),
		CLICKSORA_VERSION
	);
}
add_action( 'admin_enqueue_scripts', 'clicksora_admin_enqueue' );

/**
 * Render the Clicksora settings page.
 *
 * @return void
 */
function clicksora_options_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$options     = get_option( CLICKSORA_OPTION_NAME, array( 'tracking_id' => '' ) );
	$tid         = isset( $options['tracking_id'] ) ? $options['tracking_id'] : '';
	$has_tid     = '' !== $tid;
	$well_formed = clicksora_is_valid_tracking_id( $tid );

	// Never claim "active" purely because a value is present. A blank field is
	// "Not Connected", a value that does not match the Tracking ID shape is a
	// warning, and a well-formed value is "Configured" but explicitly unverified
	// until the Test Connection check below confirms the tracker is reachable.
	if ( ! $has_tid ) {
		$status_class = 'clicksora-status-inactive';
	} elseif ( ! $well_formed ) {
		$status_class = 'clicksora-status-warning';
	} else {
		$status_class = 'clicksora-status-configured';
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

		<div id="clicksora-status-box" class="clicksora-status-box <?php echo esc_attr( $status_class ); ?>">
			<?php if ( ! $has_tid ) : ?>
				<strong class="clicksora-status-title clicksora-status-title--inactive"><?php esc_html_e( 'Not Connected', 'clicksora-click-fraud-protection' ); ?></strong>
				<p class="clicksora-status-desc"><?php esc_html_e( 'Enter your Tracking ID to start protecting your ads.', 'clicksora-click-fraud-protection' ); ?></p>
			<?php elseif ( ! $well_formed ) : ?>
				<strong class="clicksora-status-title clicksora-status-title--warning"><?php esc_html_e( 'Tracking ID Looks Invalid', 'clicksora-click-fraud-protection' ); ?></strong>
				<p class="clicksora-status-desc">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: tracking ID */
							__( 'The saved value <code>%s</code> does not look like a Clicksora Tracking ID (a 16-character code). Re-copy it from your dashboard.', 'clicksora-click-fraud-protection' ),
							esc_html( $tid )
						),
						array( 'code' => array() )
					);
					?>
				</p>
			<?php else : ?>
				<strong class="clicksora-status-title clicksora-status-title--configured"><?php esc_html_e( 'Protection Configured', 'clicksora-click-fraud-protection' ); ?></strong>
				<p class="clicksora-status-desc">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: tracking ID */
							__( 'Clicksora is set to track clicks on this site. Tracking ID: <code>%s</code>', 'clicksora-click-fraud-protection' ),
							esc_html( $tid )
						),
						array( 'code' => array() )
					);
					?>
				</p>
				<p class="clicksora-status-note"><?php esc_html_e( 'The ID is well-formed but has not been verified against your account. Run a connection test to confirm the tracker is reachable.', 'clicksora-click-fraud-protection' ); ?></p>
			<?php endif; ?>

			<?php if ( $has_tid ) : ?>
				<p class="clicksora-test-wrap">
					<button type="button" class="button button-secondary" id="clicksora-test-btn"><?php esc_html_e( 'Test Connection', 'clicksora-click-fraud-protection' ); ?></button>
					<span id="clicksora-test-result" class="clicksora-test-result" role="status" aria-live="polite"></span>
				</p>
			<?php endif; ?>
		</div>

		<p>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: dashboard URL */
					__( 'Find your Tracking ID in the <a href="%s" target="_blank" rel="noopener noreferrer">Clicksora Dashboard</a> &rarr; Settings &rarr; Protected Domains.', 'clicksora-click-fraud-protection' ),
					esc_url( 'https://app.clicksora.com/dashboard/settings' )
				),
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
				)
			);
			?>
		</p>

		<div class="clicksora-form-wrap">
			<form action="options.php" method="post">
				<?php
				settings_fields( 'clicksora_settings_group' );
				do_settings_sections( 'clicksora_settings' );
				submit_button( __( 'Save Tracking ID', 'clicksora-click-fraud-protection' ) );
				?>
			</form>
		</div>

		<div class="clicksora-howto-box">
			<h3 class="clicksora-howto-title"><?php esc_html_e( 'How It Works', 'clicksora-click-fraud-protection' ); ?></h3>
			<ol class="clicksora-howto-list">
				<li><?php echo wp_kses( __( 'Enter your Tracking ID above (a 16-character code such as <code>aB3dEf6hJ9kLmN2p</code>)', 'clicksora-click-fraud-protection' ), array( 'code' => array() ) ); ?></li>
				<li><?php esc_html_e( 'The tracking script loads automatically on every page', 'clicksora-click-fraud-protection' ); ?></li>
				<li><?php esc_html_e( 'Clicks from ads are analyzed in real-time', 'clicksora-click-fraud-protection' ); ?></li>
				<li><?php esc_html_e( 'Fraudulent IPs are blocked and synced to your Google Ads', 'clicksora-click-fraud-protection' ); ?></li>
				<li>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: dashboard URL */
							__( 'View everything in the <a href="%s" target="_blank" rel="noopener noreferrer">Clicksora Dashboard</a>', 'clicksora-click-fraud-protection' ),
							esc_url( 'https://app.clicksora.com' )
						),
						array(
							'a' => array(
								'href'   => array(),
								'target' => array(),
								'rel'    => array(),
							),
						)
					);
					?>
				</li>
			</ol>
		</div>

		<p class="clicksora-footer">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %1$s: version, %2$s: privacy URL, %3$s: email */
					__( 'Clicksora v%1$s | <a href="%2$s" target="_blank" rel="noopener noreferrer">Privacy Policy</a> | <a href="mailto:%3$s">Support</a>', 'clicksora-click-fraud-protection' ),
					esc_html( CLICKSORA_VERSION ),
					esc_url( 'https://clicksora.com/privacy' ),
					'support@clicksora.com'
				),
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
				)
			);
			?>
		</p>
		<script>
		( function () {
			var btn = document.getElementById( 'clicksora-test-btn' );
			if ( ! btn ) {
				return;
			}
			var out = document.getElementById( 'clicksora-test-result' );
			btn.addEventListener( 'click', function () {
				btn.disabled = true;
				out.className = 'clicksora-test-result';
				out.textContent = <?php echo wp_json_encode( __( 'Testing…', 'clicksora-click-fraud-protection' ) ); ?>;
				var data = new FormData();
				data.append( 'action', 'clicksora_test' );
				data.append( 'nonce', <?php echo wp_json_encode( wp_create_nonce( 'clicksora_test' ) ); ?> );
				fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
					method: 'POST',
					credentials: 'same-origin',
					body: data
				} ).then( function ( r ) {
					return r.json();
				} ).then( function ( res ) {
					btn.disabled = false;
					var ok = !! ( res && res.success && res.data && res.data.reachable && res.data.well_formed );
					out.textContent = ( res && res.data && res.data.message ) ? res.data.message : <?php echo wp_json_encode( __( 'Test failed.', 'clicksora-click-fraud-protection' ) ); ?>;
					out.className = 'clicksora-test-result ' + ( ok ? 'clicksora-test-ok' : 'clicksora-test-fail' );
				} ).catch( function () {
					btn.disabled = false;
					out.textContent = <?php echo wp_json_encode( __( 'Could not run the test. Please try again.', 'clicksora-click-fraud-protection' ) ); ?>;
					out.className = 'clicksora-test-result clicksora-test-fail';
				} );
			} );
		} )();
		</script>
	</div>
	<?php
}

/**
 * Register plugin settings with the WordPress Settings API.
 *
 * @return void
 */
function clicksora_admin_init() {
	register_setting(
		'clicksora_settings_group',
		CLICKSORA_OPTION_NAME,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'clicksora_sanitize_options',
			'default'           => array( 'tracking_id' => '' ),
		)
	);

	add_settings_section(
		'clicksora_main_section',
		__( 'Account Setup', 'clicksora-click-fraud-protection' ),
		'clicksora_section_callback',
		'clicksora_settings'
	);

	add_settings_field(
		'clicksora_tracking_id',
		__( 'Tracking ID', 'clicksora-click-fraud-protection' ),
		'clicksora_tracking_id_field',
		'clicksora_settings',
		'clicksora_main_section'
	);
}
add_action( 'admin_init', 'clicksora_admin_init' );

/**
 * Callback for the main settings section. Outputs nothing.
 *
 * @return void
 */
function clicksora_section_callback() {
	// Section description intentionally left empty.
}

/**
 * Sanitize plugin options. Only allow safe characters in tracking IDs.
 *
 * @param array $input Raw input from the form submission.
 * @return array Sanitized options array.
 */
function clicksora_sanitize_options( $input ) {
	$sanitized = array( 'tracking_id' => '' );

	// A crafted POST can deliver tracking_id as an array; calling trim()/
	// preg_replace() on a non-scalar throws a TypeError under PHP 8. Treat
	// anything that is not a plain scalar as empty.
	if ( is_array( $input ) && isset( $input['tracking_id'] ) && is_scalar( $input['tracking_id'] ) ) {
		$raw                      = wp_unslash( (string) $input['tracking_id'] );
		$cleaned                  = preg_replace( '/[^a-zA-Z0-9_-]/', '', trim( $raw ) );
		$sanitized['tracking_id'] = sanitize_text_field( $cleaned );
	}

	return $sanitized;
}

/**
 * Render the Tracking ID input field.
 *
 * @return void
 */
function clicksora_tracking_id_field() {
	$options = get_option( CLICKSORA_OPTION_NAME, array( 'tracking_id' => '' ) );
	$current = isset( $options['tracking_id'] ) ? $options['tracking_id'] : '';
	?>
	<input
		type="text"
		id="clicksora_tracking_id"
		name="<?php echo esc_attr( CLICKSORA_OPTION_NAME ); ?>[tracking_id]"
		value="<?php echo esc_attr( $current ); ?>"
		placeholder="<?php esc_attr_e( 'e.g. aB3dEf6hJ9kLmN2p', 'clicksora-click-fraud-protection' ); ?>"
		class="regular-text"
		autocomplete="off"
	/>
	<p class="description">
		<?php esc_html_e( 'Enter the Tracking ID provided by Clicksora for this domain.', 'clicksora-click-fraud-protection' ); ?>
	</p>
	<?php
}

/**
 * Enqueue the Clicksora tracking script on the frontend.
 *
 * The script MUST load in <head> without defer/async to capture
 * fast-bouncing ad visitors before they leave the page.
 *
 * @return void
 */
function clicksora_enqueue_tracking_script() {
	// AMP pages run a curated JS runtime that strips arbitrary <script> tags, so
	// enqueuing t.js there is wasted markup and can trip AMP validation. The
	// <noscript><img> pixel below is valid AMP and still covers those views.
	if ( ( function_exists( 'amp_is_request' ) && amp_is_request() ) || ( function_exists( 'is_amp_endpoint' ) && is_amp_endpoint() ) ) {
		return;
	}

	$options     = get_option( CLICKSORA_OPTION_NAME, array() );
	$tracking_id = ! empty( $options['tracking_id'] ) ? $options['tracking_id'] : '';

	if ( empty( $tracking_id ) ) {
		return;
	}

	// NOTE: We intentionally do NOT skip output for logged-in admins here. Under
	// any full-page cache (WP Rocket / W3TC / LiteSpeed / Cloudflare APO) the
	// first visitor to prime the cache fixes the HTML for everyone — if that
	// visitor were an admin, the tracker would be stripped site-wide. the site
	// owner lists their own address under Internal IPs in the Clicksora dashboard
	// instead (marked internal server-side), so the emitted HTML never varies by
	// login state.

	// NOTE: Subresource Integrity (the integrity= attribute) is deliberately
	// omitted. t.js is a mutable, versioned remote script that Clicksora updates
	// in place; a pinned SRI hash would break tracking on every tracker update.
	wp_enqueue_script(
		'clicksora-tracking',
		CLICKSORA_SCRIPT_URL,
		array(),
		CLICKSORA_VERSION,
		false // Load in <head>, not footer.
	);
}
add_action( 'wp_enqueue_scripts', 'clicksora_enqueue_tracking_script' );

/**
 * Filter script tag to add data-id attribute for Clicksora tracking.
 *
 * @param string $tag    The script tag HTML.
 * @param string $handle The script handle name.
 * @param string $src    The script source URL.
 * @return string Modified script tag.
 */
function clicksora_add_script_data_attribute( $tag, $handle, $src ) {
	if ( 'clicksora-tracking' !== $handle ) {
		return $tag;
	}

	$options     = get_option( CLICKSORA_OPTION_NAME, array() );
	$tracking_id = ! empty( $options['tracking_id'] ) ? sanitize_text_field( $options['tracking_id'] ) : '';

	if ( empty( $tracking_id ) ) {
		return $tag;
	}

	$tag = str_replace( ' src=', ' data-id="' . esc_attr( $tracking_id ) . '" src=', $tag );
	return $tag;
}
add_filter( 'script_loader_tag', 'clicksora_add_script_data_attribute', 10, 3 );

/**
 * Output the noscript tracking pixel fallback.
 *
 * Hooked to wp_body_open so the pixel is placed after the opening <body> tag,
 * which is the correct location for noscript content with images.
 *
 * @return void
 */
function clicksora_noscript_pixel() {
	$options     = get_option( CLICKSORA_OPTION_NAME, array() );
	$tracking_id = ! empty( $options['tracking_id'] ) ? $options['tracking_id'] : '';

	if ( empty( $tracking_id ) ) {
		return;
	}

	// Same rationale as the script enqueue: no admin-skip here, because a
	// page-varying pixel would be broken by full-page caching. Self-clicks are
	// filtered server-side.

	$tid_safe  = sanitize_text_field( $tracking_id );
	$pixel_url = CLICKSORA_PIXEL_URL . '?id=' . rawurlencode( $tid_safe );
	// referrerpolicy="no-referrer-when-downgrade" restores the full Referer
	// (path + query) on this cross-origin image request. The pixel route reads
	// gclid/utm from that Referer to attribute no-JS ad clicks; the modern
	// default (strict-origin-when-cross-origin) would strip the query and lose
	// the attribution.
	?>
<noscript><img src="<?php echo esc_url( $pixel_url ); ?>" alt="" width="1" height="1" referrerpolicy="no-referrer-when-downgrade" style="display:none;visibility:hidden;" /></noscript>
	<?php
}
add_action( 'wp_body_open', 'clicksora_noscript_pixel', 10 );

/**
 * Fallback: output noscript pixel in wp_footer if wp_body_open is not supported.
 *
 * @return void
 */
function clicksora_noscript_pixel_fallback() {
	if ( did_action( 'wp_body_open' ) > 0 ) {
		return;
	}
	clicksora_noscript_pixel();
}
add_action( 'wp_footer', 'clicksora_noscript_pixel_fallback', 10 );

/**
 * Add a Settings link to the plugin's action links on the Plugins page.
 *
 * @param array $links Existing action links.
 * @return array Modified action links with Settings prepended.
 */
function clicksora_add_settings_link( $links ) {
	$settings = '<a href="' . esc_url( admin_url( 'options-general.php?page=clicksora-click-fraud-protection' ) ) . '">' . esc_html__( 'Settings', 'clicksora-click-fraud-protection' ) . '</a>';
	array_unshift( $links, $settings );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'clicksora_add_settings_link' );

/**
 * Fire a Clicksora purchase conversion on the WooCommerce order-received page.
 *
 * Emits a tiny inline script that calls window.alm.purchase( total, currency,
 * order_id ) once the tracker (t.js) has defined the window.alm conversion API.
 * Entirely self-contained and inert when WooCommerce is not installed.
 *
 * @param int $order_id The completed order ID.
 * @return void
 */
function clicksora_woocommerce_purchase( $order_id ) {
	if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_order' ) ) {
		return;
	}

	$options     = get_option( CLICKSORA_OPTION_NAME, array() );
	$tracking_id = ! empty( $options['tracking_id'] ) ? $options['tracking_id'] : '';
	if ( empty( $tracking_id ) ) {
		return;
	}

	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return;
	}

	// Do not count failed payments as purchases.
	if ( $order->has_status( 'failed' ) ) {
		return;
	}

	// Fire once per order — the thank-you page can be reloaded, and t.js already
	// de-dupes within a session, but a persisted flag avoids inflating totals
	// across sessions/devices.
	if ( $order->get_meta( '_clicksora_purchase_tracked' ) ) {
		return;
	}
	$order->update_meta_data( '_clicksora_purchase_tracked', '1' );
	$order->save();

	$total    = floatval( $order->get_total() );
	$currency = $order->get_currency();
	$oid      = (string) $order->get_id();
	?>
	<script>
	( function () {
		var value    = <?php echo wp_json_encode( $total ); ?>;
		var currency = <?php echo wp_json_encode( $currency ); ?>;
		var orderId  = <?php echo wp_json_encode( $oid ); ?>;
		var tries    = 0;
		function fire() {
			if ( window.alm && typeof window.alm.purchase === 'function' ) {
				window.alm.purchase( value, currency, orderId );
			} else if ( tries++ < 40 ) {
				setTimeout( fire, 300 );
			}
		}
		fire();
	} )();
	</script>
	<?php
}
add_action( 'woocommerce_thankyou', 'clicksora_woocommerce_purchase', 10, 1 );

/**
 * Admin-only AJAX connection test.
 *
 * Server-side fetches the Clicksora tracker (t.js) to confirm it is reachable
 * from this host, and reports whether the saved Tracking ID is well-formed.
 *
 * IMPORTANT: /api/track/config returns HTTP 200 for both valid and invalid IDs,
 * so there is no honest way to confirm an ID is linked to a live account from
 * here. This check is deliberately scoped to "tracker reachable" + "ID
 * well-formed" and the UI says so.
 *
 * @return void
 */
function clicksora_ajax_test() {
	check_ajax_referer( 'clicksora_test', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error(
			array( 'message' => __( 'You do not have permission to run this test.', 'clicksora-click-fraud-protection' ) ),
			403
		);
	}

	$options     = get_option( CLICKSORA_OPTION_NAME, array() );
	$tracking_id = ! empty( $options['tracking_id'] ) ? $options['tracking_id'] : '';
	$well_formed = clicksora_is_valid_tracking_id( $tracking_id );

	$response = wp_remote_get(
		CLICKSORA_SCRIPT_URL,
		array(
			'timeout'     => 10,
			'redirection' => 3,
			'sslverify'   => true,
		)
	);

	if ( is_wp_error( $response ) ) {
		wp_send_json_success(
			array(
				'reachable'   => false,
				'well_formed' => $well_formed,
				'message'     => sprintf(
					/* translators: %s: error message */
					__( 'Could not reach the Clicksora tracker (t.js): %s', 'clicksora-click-fraud-protection' ),
					$response->get_error_message()
				),
			)
		);
	}

	$code      = (int) wp_remote_retrieve_response_code( $response );
	$reachable = ( $code >= 200 && $code < 300 );

	if ( ! $reachable ) {
		$message = sprintf(
			/* translators: %d: HTTP status code */
			__( 'The Clicksora tracker responded with HTTP %d. It may be temporarily unavailable — please try again shortly.', 'clicksora-click-fraud-protection' ),
			$code
		);
	} elseif ( ! $well_formed ) {
		$message = __( 'The Clicksora tracker is reachable, but your saved Tracking ID does not look valid (a 16-character code is expected). Re-copy it from your dashboard.', 'clicksora-click-fraud-protection' );
	} else {
		$message = __( 'Success: the Clicksora tracker is reachable and your Tracking ID is well-formed. Note: this confirms the tracker loads, not that the ID is linked to your account — check your dashboard to be sure.', 'clicksora-click-fraud-protection' );
	}

	wp_send_json_success(
		array(
			'reachable'   => $reachable,
			'well_formed' => $well_formed,
			'http_code'   => $code,
			'message'     => $message,
		)
	);
}
add_action( 'wp_ajax_clicksora_test', 'clicksora_ajax_test' );
