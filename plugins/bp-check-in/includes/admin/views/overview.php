<?php
/**
 * Overview dashboard partial: rendered inside shell.php.
 *
 * @package Bp_Checkins
 * @since   2.5.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parent view provides $settings + $page_url.
 *
 * @var array  $settings bpchk_general_settings already loaded by render_page().
 * @var string $page_url Base admin URL.
 */

global $bpchk_globals, $wpdb;

$bpchk_apikey         = isset( $bpchk_globals->apikey ) ? $bpchk_globals->apikey : ( isset( $settings['apikey'] ) ? $settings['apikey'] : '' );
$bpchk_tab_visibility = isset( $bpchk_globals->tab_visibility ) ? (string) $bpchk_globals->tab_visibility : ( isset( $settings['tab_visibility'] ) ? (string) $settings['tab_visibility'] : '1' );
$bpchk_tab_name       = bpchk_checkin_tab_name();
$bpchk_enable_loc     = isset( $bpchk_globals->enable_location_field ) ? (string) $bpchk_globals->enable_location_field : ( isset( $settings['enable_location_field'] ) ? (string) $settings['enable_location_field'] : '1' );

$bpchk_apikey_verified = 'yes' === bp_get_option( 'bpchk_apikey_verified' );

// Members who have saved at least one favourite check-in place.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$bpchk_members_with_checkins = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value != ''",
		'bpchk_fav_places'
	)
);

$bpchk_general_url = $page_url . '&tab=general';
$bpchk_bp_active   = function_exists( 'bp_is_active' ) && bp_is_active( 'activity' );
?>

<?php if ( ! $bpchk_bp_active ) : ?>
	<div class="bpchk-notice bpchk-notice--warn">
		<span class="dashicons dashicons-warning" aria-hidden="true"></span>
		<span><?php esc_html_e( 'The BuddyPress Activity component is not active. Check-ins needs it to record locations on activity posts.', 'bp-check-in' ); ?></span>
	</div>
<?php elseif ( empty( $bpchk_apikey ) ) : ?>
	<div class="bpchk-notice bpchk-notice--warn">
		<span class="dashicons dashicons-warning" aria-hidden="true"></span>
		<span>
			<?php esc_html_e( 'No Google Maps API key set yet - location lookups and maps will not work until you add one.', 'bp-check-in' ); ?>
			<a href="<?php echo esc_url( $bpchk_general_url ); ?>"><?php esc_html_e( 'Add a key', 'bp-check-in' ); ?></a>
		</span>
	</div>
<?php endif; ?>

<div class="bpchk-stats-grid">
	<div class="bpchk-stat">
		<dl class="bpchk-stat__dl">
			<dt class="bpchk-stat__label"><?php esc_html_e( 'Members Checked In', 'bp-check-in' ); ?></dt>
			<dd class="bpchk-stat__value"><?php echo esc_html( number_format_i18n( $bpchk_members_with_checkins ) ); ?></dd>
			<dd class="bpchk-stat__trend"><?php esc_html_e( 'Members with saved check-in places', 'bp-check-in' ); ?></dd>
		</dl>
	</div>
	<div class="bpchk-stat">
		<dl class="bpchk-stat__dl">
			<dt class="bpchk-stat__label"><?php esc_html_e( 'Profile Tab', 'bp-check-in' ); ?></dt>
			<dd class="bpchk-stat__value"><?php echo '1' === $bpchk_tab_visibility ? esc_html__( 'On', 'bp-check-in' ) : esc_html__( 'Off', 'bp-check-in' ); ?></dd>
			<dd class="bpchk-stat__trend"><?php echo esc_html( $bpchk_tab_name ); ?></dd>
		</dl>
	</div>
	<div class="bpchk-stat">
		<dl class="bpchk-stat__dl">
			<dt class="bpchk-stat__label"><?php esc_html_e( 'API Key', 'bp-check-in' ); ?></dt>
			<dd class="bpchk-stat__value">
				<?php
				if ( empty( $bpchk_apikey ) ) {
					esc_html_e( 'Missing', 'bp-check-in' );
				} elseif ( $bpchk_apikey_verified ) {
					esc_html_e( 'Verified', 'bp-check-in' );
				} else {
					esc_html_e( 'Set', 'bp-check-in' );
				}
				?>
			</dd>
			<dd class="bpchk-stat__trend"><?php esc_html_e( 'Google Maps connection', 'bp-check-in' ); ?></dd>
		</dl>
	</div>
</div>

<div class="bpchk-card">
	<div class="bpchk-card__head">
		<p class="bpchk-card__title"><?php esc_html_e( 'Current Configuration', 'bp-check-in' ); ?></p>
		<p class="bpchk-card__desc"><?php esc_html_e( 'What members see and do with Check-ins right now.', 'bp-check-in' ); ?></p>
	</div>
	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Profile Check-ins tab', 'bp-check-in' ); ?></th>
			<td>
				<?php if ( '1' === $bpchk_tab_visibility ) : ?>
					<span style="color: var(--bpchk-admin-success); font-weight: 600;">
						<?php
						/* translators: %s: the configured tab label. */
						printf( esc_html__( 'On: members see the "%s" tab on their profile', 'bp-check-in' ), esc_html( $bpchk_tab_name ) );
						?>
					</span>
				<?php else : ?>
					<span style="color: var(--bpchk-admin-text-3);"><?php esc_html_e( 'Off', 'bp-check-in' ); ?></span>
					<a href="<?php echo esc_url( $bpchk_general_url ); ?>" class="bpchk-inline-hint"><?php esc_html_e( 'Turn on', 'bp-check-in' ); ?></a>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Profile location field', 'bp-check-in' ); ?></th>
			<td>
				<?php if ( '1' === $bpchk_enable_loc ) : ?>
					<span style="color: var(--bpchk-admin-success); font-weight: 600;"><?php esc_html_e( 'On: the Location field shows on member profiles', 'bp-check-in' ); ?></span>
				<?php else : ?>
					<span style="color: var(--bpchk-admin-text-3);"><?php esc_html_e( 'Off', 'bp-check-in' ); ?></span>
					<a href="<?php echo esc_url( $bpchk_general_url ); ?>" class="bpchk-inline-hint"><?php esc_html_e( 'Turn on', 'bp-check-in' ); ?></a>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Google Maps API key', 'bp-check-in' ); ?></th>
			<td>
				<?php if ( empty( $bpchk_apikey ) ) : ?>
					<span style="color: var(--bpchk-admin-danger); font-weight: 600;"><?php esc_html_e( 'Not set: location lookups are paused', 'bp-check-in' ); ?></span>
					<a href="<?php echo esc_url( $bpchk_general_url ); ?>" class="bpchk-inline-hint"><?php esc_html_e( 'Add a key', 'bp-check-in' ); ?></a>
				<?php elseif ( $bpchk_apikey_verified ) : ?>
					<span style="color: var(--bpchk-admin-success); font-weight: 600;"><?php esc_html_e( 'Verified and ready to use', 'bp-check-in' ); ?></span>
				<?php else : ?>
					<span style="color: var(--bpchk-admin-warn); font-weight: 600;"><?php esc_html_e( 'Set but not verified', 'bp-check-in' ); ?></span>
					<a href="<?php echo esc_url( $bpchk_general_url ); ?>" class="bpchk-inline-hint"><?php esc_html_e( 'Verify now', 'bp-check-in' ); ?></a>
				<?php endif; ?>
			</td>
		</tr>
	</table>
</div>

<div class="bpchk-card">
	<div class="bpchk-card__head">
		<p class="bpchk-card__title"><?php esc_html_e( 'Quick Actions', 'bp-check-in' ); ?></p>
	</div>
	<div class="bpchk-card__body">
		<div class="bpchk-save-bar" style="flex-wrap: wrap;">
			<a href="<?php echo esc_url( $bpchk_general_url ); ?>" class="bpchk-btn bpchk-btn-secondary">
				<span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>
				<?php esc_html_e( 'General Settings', 'bp-check-in' ); ?>
			</a>
			<a href="<?php echo esc_url( $page_url . '&tab=support' ); ?>" class="bpchk-btn bpchk-btn-secondary">
				<span class="dashicons dashicons-sos" aria-hidden="true"></span>
				<?php esc_html_e( 'Support & FAQ', 'bp-check-in' ); ?>
			</a>
		</div>
	</div>
</div>
