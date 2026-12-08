<?php
/**
 * Avra — what Pro adds (shown only when the Pro features are not running),
 * and the optional "Powered by Avra" credit.
 *
 * WordPress.org rule: no credit link on the public site without the owner's
 * permission, so the credit is off until the owner switches it on.
 *
 * @package Avra
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'gfb_assistant_defaults',
	function ( $d ) {
		$d['credit'] = 0;
		return $d;
	}
);

add_filter(
	'gfb_assistant_sanitize',
	function ( $out, $in ) {
		$out['credit'] = empty( $in['credit'] ) ? 0 : 1;
		return $out;
	},
	10,
	2
);

add_action(
	'gfb_assistant_appearance_after',
	function ( $o, $n ) {
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Credit', 'avra-ai' ); ?></th>
				<td>
					<input type="hidden" name="<?php echo esc_attr( $n ); ?>[credit]" value="0">
					<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[credit]" value="1" <?php checked( ! empty( $o['credit'] ) ); ?>> <?php esc_html_e( 'Show a small "Powered by Avra" link under the chat', 'avra-ai' ); ?></label>
					<?php gfb_assistant_help( __( 'Optional and off by default. It helps other property owners find the plugin. Thank you!', 'avra-ai' ) ); ?>
				</td>
			</tr>
		</table>
		<?php
	},
	20,
	2
);

add_filter(
	'gfb_assistant_widget_config',
	function ( $c, $o ) {
		if ( ! empty( $o['credit'] ) ) {
			$c['credit'] = array(
				'text' => 'Powered by Avra',
				'url'  => AVRA_SITE_URL,
			);
		}
		return $c;
	},
	10,
	2
);

/**
 * Whether to show the "what Pro adds" tab: when the Pro features are not running.
 *
 * @return bool
 */
function avra_show_upsell() {
	return ! defined( 'GFB_ASSISTANT_PRO' );
}

add_filter(
	'gfb_assistant_admin_tabs',
	function ( $tabs ) {
		if ( avra_show_upsell() ) {
			$tabs['pro'] = __( 'Avra Pro', 'avra-ai' );
		}
		return $tabs;
	},
	50
);

add_action(
	'gfb_assistant_standalone_panels',
	function () {
		if ( ! avra_show_upsell() ) {
			return;
		}
		$features = array(
			__( 'Availability from your Airbnb / Booking.com calendars', 'avra-ai' ) => __( 'Guests check dates and number of guests right in the chat; if the dates are taken, Avra suggests the nearest free ones.', 'avra-ai' ),
			__( 'Indicative prices and length-of-stay discounts', 'avra-ai' ) => __( 'Price per night by season and unit, extra guests, discounts for longer stays — shown with the availability result and in the chat.', 'avra-ai' ),
			__( 'Booking requests', 'avra-ai' )             => __( 'A request with the dates already filled in, checked against your calendar, emailed to you, with a list to track each request.', 'avra-ai' ),
			__( 'WhatsApp and Viber', 'avra-ai' )           => __( 'One tap to message you, with the dates and guests already written.', 'avra-ai' ),
			__( 'Design', 'avra-ai' )                       => __( 'Five ready-made themes with live preview, the assistant\'s name, picture and font, header photo, chat button styles, invitation bubble, dark mode.', 'avra-ai' ),
			__( 'Statistics and weekly report', 'avra-ai' ) => __( 'Conversations, clicks and popular questions, plus a weekly email with AI suggestions for new quick answers.', 'avra-ai' ),
			__( 'Create from my pages', 'avra-ai' )         => __( 'The AI drafts your property information from your site\'s pages; you review it before it is used.', 'avra-ai' ),
		);
		?>
		<section id="gfb-tab-pro" class="gfb-panel" data-tab="pro">
			<h2><?php esc_html_e( 'Avra Pro: turn questions into bookings', 'avra-ai' ); ?></h2>
			<p class="gfb-lead"><?php esc_html_e( 'The free version answers your guests. Pro also checks your calendar, shows prices and takes booking requests — directly, without commission.', 'avra-ai' ); ?></p>
			<div class="gfb-pro-grid">
				<?php foreach ( $features as $title => $text ) : ?>
					<div class="gfb-card">
						<h3><?php echo esc_html( $title ); ?></h3>
						<p><?php echo esc_html( $text ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
			<p>
				<a class="button button-primary button-hero" href="<?php echo esc_url( avra_upgrade_url() ); ?>"<?php echo function_exists( 'avra_fs' ) ? '' : ' target="_blank" rel="noopener"'; ?>><?php esc_html_e( 'Get Avra Pro', 'avra-ai' ); ?></a>
			</p>
		</section>
		<?php
	}
);
