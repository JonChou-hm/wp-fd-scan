<?php
/**
 * Support / FAQ partial.
 *
 * Ports the legacy admin/includes/bp-checkins-support-settings.php FAQ
 * content into the card panel. Accordions are driven by assets/js/admin.js.
 *
 * @package Bp_Checkins
 * @since   2.5.0
 */

defined( 'ABSPATH' ) || exit;

$bpchk_faqs = array(
	array(
		'q' => __( 'Does this plugin work with BuddyPress and BuddyBoss?', 'bp-check-in' ),
		'a' => __( 'Yes, this plugin is compatible with both the BuddyPress and BuddyBoss platforms.', 'bp-check-in' ),
	),
	array(
		'q' => __( 'What is the API key used for?', 'bp-check-in' ),
		'a' => __( 'The API key enables Google Places autocomplete, allowing members to check in to locations and display them on a map.', 'bp-check-in' ),
	),
	array(
		'q' => __( 'Does this plugin require location services?', 'bp-check-in' ),
		'a' => __( 'Yes, members must enable location services in their browser to use the check-in functionality.', 'bp-check-in' ),
	),
	array(
		'q' => __( 'How do members check in with this plugin?', 'bp-check-in' ),
		'a' => __( 'Members can check in by selecting a location using the autocomplete feature on the activity post form. The selected location is then displayed on a map.', 'bp-check-in' ),
	),
	array(
		'q' => __( 'Where can I view all check-ins?', 'bp-check-in' ),
		'a' => __( 'Check-ins can be viewed by selecting the "Check-ins" filter from the activity stream dropdown menu.', 'bp-check-in' ),
	),
	array(
		'q' => __( 'Does the plugin support profile location fields?', 'bp-check-in' ),
		'a' => __( 'Yes, the plugin includes an xProfile field that allows members to add location data to their profiles.', 'bp-check-in' ),
	),
);
?>
<div class="bpchk-card">
	<div class="bpchk-card__head">
		<p class="bpchk-card__title"><?php esc_html_e( 'Frequently Asked Questions', 'bp-check-in' ); ?></p>
		<p class="bpchk-card__desc"><?php esc_html_e( 'Quick answers to the most common Check-ins questions.', 'bp-check-in' ); ?></p>
	</div>
	<div class="bpchk-card__body">
		<div class="bpchk-faq">
			<?php foreach ( $bpchk_faqs as $bpchk_i => $bpchk_faq ) : ?>
				<div class="bpchk-faq-item">
					<button type="button" class="bpchk-faq-trigger" aria-expanded="false" aria-controls="bpchk-faq-panel-<?php echo esc_attr( $bpchk_i ); ?>">
						<span class="bpchk-faq-trigger__text"><?php echo esc_html( $bpchk_faq['q'] ); ?></span>
						<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
					</button>
					<div class="bpchk-faq-panel" id="bpchk-faq-panel-<?php echo esc_attr( $bpchk_i ); ?>" hidden>
						<p><?php echo esc_html( $bpchk_faq['a'] ); ?></p>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</div>

<div class="bpchk-card">
	<div class="bpchk-card__head">
		<p class="bpchk-card__title"><?php esc_html_e( 'Still Need Help?', 'bp-check-in' ); ?></p>
	</div>
	<div class="bpchk-card__body">
		<p style="margin: 0 0 12px;"><?php esc_html_e( 'Our documentation covers every feature, and our support team is ready if you need a hand.', 'bp-check-in' ); ?></p>
		<div class="bpchk-save-bar" style="flex-wrap: wrap;">
			<a href="https://docs.wbcomdesigns.com/bp-family/buddypress-checkins/" class="bpchk-btn bpchk-btn-secondary" target="_blank" rel="noopener noreferrer">
				<span class="dashicons dashicons-book" aria-hidden="true"></span>
				<?php esc_html_e( 'Documentation', 'bp-check-in' ); ?>
			</a>
			<a href="https://wbcomdesigns.com/contact/" class="bpchk-btn bpchk-btn-secondary" target="_blank" rel="noopener noreferrer">
				<span class="dashicons dashicons-email" aria-hidden="true"></span>
				<?php esc_html_e( 'Contact Support', 'bp-check-in' ); ?>
			</a>
		</div>
	</div>
</div>
