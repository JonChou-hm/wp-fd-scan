<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_enqueue_scripts', function() {
	if ( is_admin() ) return;

	$ver = '2.1.0';
	wp_enqueue_style( 'zerocookiepc-style', ZEROCOOKIEPC_PLUGIN_URL . 'zerocookie.css', array(), $ver );
	wp_enqueue_script( 'zerocookiepc-script', ZEROCOOKIEPC_PLUGIN_URL . 'zerocookie.js', array(), $ver, true );
} );

function zerocookiepc_render_shield() {
	if ( is_admin() ) return;

	static $shield_rendered = false;
	if ( $shield_rendered || ! zerocookiepc_should_render_shield() ) return;

	$shield_rendered = true;

	$opts         = get_option( ZEROCOOKIEPC_OPT_NAME, zerocookiepc_defaults() );
	$shield_position = isset( $opts['shield_position'] ) ? sanitize_key( $opts['shield_position'] ) : 'lower_left';
	if ( ! in_array( $shield_position, array( 'lower_left', 'lower_right', 'hidden' ), true ) ) $shield_position = 'lower_left';
	if ( 'hidden' === $shield_position ) return;
	$privacy      = zerocookiepc_privacy_url();
	$logo         = ZEROCOOKIEPC_PLUGIN_URL . 'images/header-image.png';
	$shield       = ZEROCOOKIEPC_PLUGIN_URL . 'images/shield.png';
	$bgimg        = ZEROCOOKIEPC_PLUGIN_URL . 'images/popup-background.png';
	$overlay      = isset( $opts['overlay_rgba'] ) && $opts['overlay_rgba'] !== '' ? $opts['overlay_rgba'] : 'rgba(0,0,0,0.35)';
	$status_raw  = zerocookiepc_get_billing_status();
	$scan_status = zerocookiepc_get_scan_status();
	$scan_clean  = function_exists( 'zerocookiepc_scan_status_is_clean' )
		? zerocookiepc_scan_status_is_clean( $scan_status )
		: in_array( strtolower( trim( (string) $scan_status ) ), array( 'pass', 'passing', 'clean' ), true );

	if ( ! $scan_clean ) {
		$shield_state = 'red';
	} elseif ( in_array( $status_raw, array( 'past_due', 'trial_expired', 'grace_period' ), true ) ) {
		$shield_state = 'silver';
	} elseif ( in_array( $status_raw, array( 'active', 'trial', 'paid', 'current' ), true ) ) {
		$shield_state = 'platinum';
	} else {
		$shield_state = 'red';
	}

	$message_tpl = isset( $opts['message'] ) && $opts['message'] !== '' ? $opts['message'] : zerocookiepc_defaults()['message'];
	$message_tpl = str_replace( '%PRIVACY_URL%', esc_url( $privacy ), $message_tpl );
	$message_tpl = str_replace( '%LOGO_PATH%', esc_url( $logo ), $message_tpl );

	$allowed = array(
		'div'    => array( 'class' => array(), 'style' => array() ),
		'span'   => array( 'class' => array(), 'style' => array() ),
		'p'      => array( 'class' => array(), 'style' => array() ),
		'strong' => array(),
		'em'     => array(),
		'br'     => array(),
		'a'      => array( 'href' => array(), 'target' => array(), 'rel' => array(), 'class' => array(), 'style' => array() ),
		'img'    => array( 'src' => array(), 'alt' => array(), 'class' => array(), 'style' => array(), 'width' => array(), 'height' => array() ),
	);
	$message_html = wp_kses( $message_tpl, $allowed );

	$wrapper_classes = array(
		'zerocookiepc-shield-wrapper',
		'zerocookiepc-shield-' . sanitize_html_class( $shield_state ),
		'zerocookiepc-billing-' . sanitize_html_class( $status_raw ),
		'zerocookiepc-scan-' . sanitize_html_class( $scan_status ),
		'zerocookiepc-position-' . sanitize_html_class( str_replace( '_', '-', $shield_position ) ),
	);

	if ( 'red' === $shield_state ) {
		$tooltip_text = __( 'ZeroCookie.NET™ privacy status needs attention.', 'zerocookie-privacy-compliance' );
	} elseif ( 'silver' === $shield_state ) {
		$tooltip_text = __( 'The latest privacy scan is clean. Account status needs attention.', 'zerocookie-privacy-compliance' );
	} else {
		$tooltip_text = __( 'ZeroCookie.NET™ Shield — Privacy First.', 'zerocookie-privacy-compliance' );
	}
	?>
	<style id="zerocookiepc-shield-position-css">
		/* Position */
		.zerocookiepc-position-lower-left #zerocookiepc-trigger {
			left: 20px !important;
			right: auto !important;
		}
		.zerocookiepc-position-lower-left #zerocookiepc-widget {
			left: 20px !important;
			right: auto !important;
		}
		.zerocookiepc-position-lower-right #zerocookiepc-trigger {
			right: 20px !important;
			left: auto !important;
		}
		.zerocookiepc-position-lower-right #zerocookiepc-widget {
			right: 20px !important;
			left: auto !important;
		}

		/* Compact Shield popup */
		#zerocookiepc-widget {
			inset: auto !important;
			bottom: 88px !important;
			width: min(340px, calc(100vw - 28px)) !important;
			max-width: 340px !important;
			max-height: min(520px, calc(100vh - 110px)) !important;
			border-radius: 14px !important;
			border: 1px solid rgba(105, 225, 228, 0.28) !important;
			box-shadow: 0 16px 42px rgba(0,0,0,0.42) !important;
			background: #07111b !important;
			overflow: auto !important;
		}
		#zerocookiepc-widget .zerocookiepc-content {
			min-height: 0 !important;
			line-height: 1.5 !important;
		}
		#zerocookiepc-widget .zerocookiepc-bg {
			opacity: 0.16 !important;
		}
		#zerocookiepc-widget .zerocookiepc-overlay {
			background: rgba(5, 13, 22, 0.91) !important;
		}
		#zerocookiepc-widget .zerocookiepc-inner {
			padding: 22px 22px 18px !important;
			text-align: left !important;
			color: #f4f7fb !important;
			text-shadow: none !important;
			font-size: 15px !important;
			line-height: 1.5 !important;
		}
		#zerocookiepc-widget .zerocookiepc-inner * {
			color: inherit !important;
			text-shadow: none !important;
		}
		#zerocookiepc-widget .zerocookiepc-headline {
			margin: 0 34px 12px 0 !important;
			font-size: 20px !important;
			line-height: 1.15 !important;
			letter-spacing: 1.4px !important;
			color: #70e2e5 !important;
		}
		#zerocookiepc-widget p {
			margin: 0 0 12px !important;
			font-size: 15px !important;
			line-height: 1.5 !important;
			max-width: none !important;
		}
		#zerocookiepc-widget strong {
			color: #ffffff !important;
			font-weight: 700 !important;
		}
		#zerocookiepc-widget a,
		#zerocookiepc-widget a.zerocookiepc-privacy-link {
			color: #aeb7ff !important;
			font-weight: 650 !important;
			text-decoration-thickness: 1px !important;
			text-underline-offset: 3px !important;
		}
		#zerocookiepc-widget .zerocookiepc-powered {
			margin-top: 14px !important;
			padding-top: 12px !important;
			border-top: 1px solid rgba(255,255,255,0.12) !important;
			text-align: center !important;
		}
		#zerocookiepc-widget .zerocookiepc-logo {
			width: auto !important;
			max-width: 125px !important;
			max-height: 34px !important;
			margin: 0 auto 5px !important;
		}
		#zerocookiepc-widget .zerocookiepc-powered-caption {
			font-size: 11px !important;
			line-height: 1.3 !important;
			color: #c9d0dc !important;
		}
		#zerocookiepc-close {
			top: 9px !important;
			right: 10px !important;
			width: 30px !important;
			height: 30px !important;
			border-radius: 50% !important;
			background: rgba(255,255,255,0.08) !important;
			color: #ffffff !important;
			font-size: 24px !important;
			line-height: 28px !important;
			text-shadow: none !important;
		}

		@media (max-width: 480px) {
			.zerocookiepc-position-lower-left #zerocookiepc-trigger {
				left: 14px !important;
			}
			.zerocookiepc-position-lower-left #zerocookiepc-widget {
				left: 14px !important;
			}
			.zerocookiepc-position-lower-right #zerocookiepc-trigger {
				right: 14px !important;
			}
			.zerocookiepc-position-lower-right #zerocookiepc-widget {
				right: 14px !important;
			}
			#zerocookiepc-widget {
				bottom: 82px !important;
				width: calc(100vw - 28px) !important;
				max-width: calc(100vw - 28px) !important;
			}
			#zerocookiepc-widget .zerocookiepc-inner {
				padding: 20px 18px 16px !important;
			}
		}
	</style>
	<div class="<?php echo esc_attr( implode( ' ', $wrapper_classes ) ); ?>"
		data-license-status="<?php echo esc_attr( $status_raw ); ?>"
		data-scan-status="<?php echo esc_attr( $scan_status ); ?>"
		data-shield-state="<?php echo esc_attr( $shield_state ); ?>">

		<?php if ( 'red' === $shield_state ) : ?>
			<div class="zerocookiepc-shield-overlay">
				<span><?php esc_html_e( 'STATUS ALERT', 'zerocookie-privacy-compliance' ); ?></span>
				<div class="zerocookiepc-license-tooltip"><?php echo esc_html( $tooltip_text ); ?></div>
			</div>
		<?php endif; ?>

		<div id="zerocookiepc-trigger" class="zerocookiepc-trigger"
			aria-label="<?php echo esc_attr__( 'Open privacy information', 'zerocookie-privacy-compliance' ); ?>"
			role="button" tabindex="0" aria-controls="zerocookiepc-widget" aria-expanded="false"
			title="<?php echo esc_attr( $tooltip_text ); ?>">
			<img src="<?php echo esc_url( $shield ); ?>" alt="<?php echo esc_attr__( 'ZeroCookie.NET™', 'zerocookie-privacy-compliance' ); ?>">
		</div>

		<div id="zerocookiepc-widget" class="zerocookiepc-widget" aria-hidden="true" role="dialog" aria-modal="false"
			data-bg="<?php echo esc_url( $bgimg ); ?>"
			data-overlay="<?php echo esc_attr( $overlay ); ?>">
			<button id="zerocookiepc-close" class="zerocookiepc-close" aria-label="<?php echo esc_attr__( 'Close', 'zerocookie-privacy-compliance' ); ?>">&times;</button>
			<div class="zerocookiepc-content">
				<div class="zerocookiepc-bg"></div>
				<div class="zerocookiepc-overlay"></div>
				<div class="zerocookiepc-inner"><?php echo wp_kses_post( $message_html ); ?></div>
			</div>
		</div>
	</div>
	<?php
}

add_action( 'wp_footer', 'zerocookiepc_render_shield', 99 );
add_action( 'wp_body_open', 'zerocookiepc_render_shield', 99 );

function zerocookiepc_shield_shortcode() {
	ob_start();
	zerocookiepc_render_shield();
	return ob_get_clean();
}
add_shortcode( 'zerocookiepc_shield', 'zerocookiepc_shield_shortcode' );
