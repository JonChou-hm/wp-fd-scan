<?php
/**
 * Pro Features upsell partial.
 *
 * The legacy admin exposed Map Settings, xProfile Location, Group Location,
 * Members Mashup, and BP Groups Directory as separate "(PRO)" tabs whose
 * forms posted to options.php but did nothing in the free build (no
 * Bp_Checkins_Pro class). They are consolidated here into one honest upsell
 * panel so the free sidebar is not padded with non-functional settings tabs.
 *
 * IMPORTANT - every bullet below must name something the FREE build does NOT
 * do. Before adding one, grep the free code first. The legacy "xProfile
 * Location" tab is deliberately NOT listed: the free build fully implements
 * the profile Location field (auto-creates the field in
 * Bp_Checkins_Public::bpchk_add_location_xprofile_field(), binds Google
 * autocomplete, saves place/lat/lng over AJAX, and renders it as a Maps link),
 * gated by the free "Profile location field" setting. readme.txt documents it
 * as a free feature. Selling it here told site owners to pay for something
 * they already have.
 *
 * "Place-type check-ins" was removed in 2.5.2: Pro defines
 * bpchkpro_place_type() but nothing calls it and nothing queries Google Places
 * by type, so the feature does not exist. Re-add it only once Pro ships it.
 *
 * @package Bp_Checkins
 * @since   2.5.0
 */

defined( 'ABSPATH' ) || exit;

$bpchk_pro_features = array(
	array(
		'icon'  => 'dashicons-groups',
		'title' => __( 'Group locations', 'bp-check-in' ),
		'desc'  => __( 'Give BuddyPress groups a location and address, and show them on a map.', 'bp-check-in' ),
	),
	array(
		'icon'  => 'dashicons-grid-view',
		'title' => __( 'Members & groups map directory', 'bp-check-in' ),
		'desc'  => __( 'Plot members and groups on an interactive map directory with filtering.', 'bp-check-in' ),
	),
);
?>
<div class="bpchk-card">
	<div class="bpchk-card__head">
		<p class="bpchk-card__title"><?php printf( /* translators: %s: product or brand name. */ esc_html__( 'Unlock with %s', 'bp-check-in' ), esc_html( 'Check-ins Pro' ) ); ?></p>
		<p class="bpchk-card__desc"><?php printf( /* translators: %s: product or brand name. */ esc_html__( 'These features are available in %s. Activating Pro replaces this free plugin automatically.', 'bp-check-in' ), esc_html( 'BuddyPress Check-ins Pro' ) ); ?></p>
	</div>
	<div class="bpchk-card__body">
		<div class="bpchk-stats-grid">
			<?php foreach ( $bpchk_pro_features as $bpchk_feature ) : ?>
				<div class="bpchk-stat">
					<dl class="bpchk-stat__dl">
						<dt class="bpchk-stat__label">
							<span class="dashicons <?php echo esc_attr( $bpchk_feature['icon'] ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( wp_strip_all_tags( $bpchk_feature['title'] ) ); ?>
						</dt>
						<dd class="bpchk-stat__trend"><?php echo esc_html( wp_strip_all_tags( $bpchk_feature['desc'] ) ); ?></dd>
					</dl>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="bpchk-save-bar">
			<a href="https://wbcomdesigns.com/downloads/buddypress-check-ins-pro/" class="bpchk-btn bpchk-btn-primary" target="_blank" rel="noopener noreferrer">
				<span class="dashicons dashicons-star-filled" aria-hidden="true"></span>
				<?php printf( /* translators: %s: product or brand name. */ esc_html__( 'Get %s', 'bp-check-in' ), esc_html( 'Check-ins Pro' ) ); ?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'bp-check-in' ); ?></span>
			</a>
		</div>
	</div>
</div>
