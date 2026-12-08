<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://wbcomdesigns.com/
 * @since      1.0.0
 *
 * @package    Bp_Checkins
 * @subpackage Bp_Checkins/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $bpchk_globals;
$bpchk_apikey = $bpchk_globals->apikey;

// Newest first, only the places this viewer may see (no spam for anyone), so pages and the tab count agree.
$bpchk_fav_places = bpchk_get_visible_fav_places( bp_displayed_user_id() );

// Define how many check-ins to display per page.
$bpchk_checkins_per_page = apply_filters( 'bpchk_activity_listing_per_page_user_profile', 10 );

// Get the total number of check-ins.
$bpchk_total_checkins = count( $bpchk_fav_places );

/*
 * Cast to int. ceil() returns a FLOAT, and the pagination below compares the current
 * page against this with ===, so 3 === 3.0 was false and the last page link never got
 * its "current" class or aria-current. $bpchk_total_checkins is a count() and can never
 * be null, so the old is_null() guard was dead too.
 */
$bpchk_total_pages = (int) ceil( $bpchk_total_checkins / $bpchk_checkins_per_page );

// Current page from the URL, kept between 1 and the last page so an
// out-of-range link shows the last page instead of the empty state.
$bpchk_current_page = isset( $_GET['page'] ) ? max( 1, intval( $_GET['page'] ) ) : 1; //phpcs:ignore WordPress.Security.NonceVerification.Recommended
$bpchk_current_page = min( $bpchk_current_page, max( 1, $bpchk_total_pages ) );

// Calculate the offset for the query.
$bpchk_offset = ( $bpchk_current_page - 1 ) * $bpchk_checkins_per_page;

// Slice the check-ins array to get the current page's check-ins.
$bpchk_current_checkins = array_slice( $bpchk_fav_places, $bpchk_offset, $bpchk_checkins_per_page );

// The page's activities in one query (dates), keyed by ID.
$bpchk_is_own_list    = bp_loggedin_user_id() === bp_displayed_user_id();
$bpchk_activity_dates = array();
$bpchk_activity_ids   = array_filter( array_map( 'absint', wp_list_pluck( $bpchk_current_checkins, 'activity_id' ) ) );
if ( $bpchk_activity_ids ) {
	$bpchk_page_activities = bp_activity_get_specific(
		array(
			'activity_ids'     => $bpchk_activity_ids,
			'display_comments' => false,
		)
	);
	foreach ( (array) $bpchk_page_activities['activities'] as $bpchk_page_activity ) {
		$bpchk_activity_dates[ (int) $bpchk_page_activity->id ] = $bpchk_page_activity->date_recorded;
	}
}

// The map box only helps when at least one row on this page has a pin.
$bpchk_has_pin = false;
foreach ( $bpchk_current_checkins as $bpchk_fav_place ) {
	if ( bpchk_valid_coords( $bpchk_fav_place['latitude'] ?? '', $bpchk_fav_place['longitude'] ?? '' ) ) {
		$bpchk_has_pin = true;
		break;
	}
}

if ( $bpchk_current_checkins ) {
	?>
	<div class="bpchk-activity-checkins-section">
		<?php if ( $bpchk_apikey && $bpchk_has_pin ) : ?>
			<!-- Map of the member's check-ins; needs a Google Maps key and at least one pinned place. -->
			<div id="bpchk-checkins-map"></div>
		<?php endif; ?>
		
		<div class="bpchk-activity-checkins-list">
			<?php // The screen's own heading (BuddyPress screens use h2); "My" only on the member's own tab. ?>
			<h2 class="screen-heading"><?php echo esc_html( $bpchk_is_own_list ? __( 'My Check-ins Listing', 'bp-check-in' ) : bpchk_checkin_tab_name() ); ?></h2>
			<form method="post" action="<?php echo esc_url( remove_query_arg( 'page' ) ); ?>">
				<table class="">
					<thead>
						<tr>
							<?php if ( $bpchk_is_own_list ) { ?>
								<th class="bpchk-col-select"><label class="bpchk-check-target"><input type="checkbox" id="bpchk-select-all-contact" aria-label="<?php esc_attr_e( 'Select all check-ins', 'bp-check-in' ); ?>"/></label></th>
							<?php } ?>
							<th class="bpchk-col-location"><?php esc_html_e( 'Location', 'bp-check-in' ); ?></th>
							<th class="bpchk-col-date"><?php esc_html_e( 'Date', 'bp-check-in' ); ?></th>
							<th class="bpchk-col-actions"><?php esc_html_e( 'Action', 'bp-check-in' ); ?></th>
						</tr>
					</thead>
					<tbody>							
					<?php foreach ( $bpchk_current_checkins as $bpchk_key => $bpchk_fav_place ) : ?>
							<?php
							// Places saved before coordinate validation can hold INF or out-of-range values; those get no pin.
							$bpchk_pin = bpchk_valid_coords( $bpchk_fav_place['latitude'] ?? '', $bpchk_fav_place['longitude'] ?? '' ) ?? array( '', '' );
							?>
							<tr class="bpchk-checkins-location"
								data-latitude="<?php echo esc_attr( $bpchk_pin[0] ); ?>"
								data-longitude="<?php echo esc_attr( $bpchk_pin[1] ); ?>"
								data-address="<?php echo esc_attr( $bpchk_fav_place['formatted_address'] ); ?>"
								data-act-id="<?php echo esc_attr( $bpchk_fav_place['activity_id'] ); ?>">
								<?php
								$bpchk_row_activity = (int) $bpchk_fav_place['activity_id'];
								$bpchk_row_place    = $bpchk_fav_place['formatted_address'];
								?>
								<?php if ( $bpchk_is_own_list ) { ?>
									<td class="bpchk-col-select"><label class="bpchk-check-target"><input type="checkbox" name="bpchk_activities[]" class="bpchk-all-check" value="<?php echo esc_attr( $bpchk_row_activity ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: place name */ __( 'Select check-in at %s', 'bp-check-in' ), $bpchk_row_place ) ); ?>"/></label></td>
								<?php } ?>
								<td class="bpchk-col-location bpchk-checkins-address"><bdi><?php echo esc_html( $bpchk_row_place ); ?></bdi></td>
								<td class="bpchk-col-date"><span class="bpchk-checkins-visit-date"><?php echo isset( $bpchk_activity_dates[ $bpchk_row_activity ] ) ? esc_html( bp_core_time_since( $bpchk_activity_dates[ $bpchk_row_activity ] ) ) : esc_html__( 'Date/Time record not found.', 'bp-check-in' ); ?></span></td>
								<td class="bpchk-col-actions">
									<?php if ( ! empty( $bpchk_fav_place['activity_id'] ) ) : ?>
										<div class="bpchk-checkins-location-view">
											<!-- Link to view the check-in activity -->
											<a href="<?php echo esc_url( bp_activity_get_permalink( $bpchk_row_activity ) ); ?>" class="bpchk-checkin-view bp-tooltip" data-bp-tooltip-pos="up" data-bp-tooltip="<?php esc_attr_e( 'View', 'bp-check-in' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: place name */ __( 'View check-in at %s', 'bp-check-in' ), $bpchk_row_place ) ); ?>">
												<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
											</a>
											<?php if ( $bpchk_is_own_list ) : ?>
												<button type="button" class="bpchk-trash-checkin bp-tooltip" data-bp-tooltip-pos="up" data-bp-tooltip="<?php esc_attr_e( 'Remove from my check-ins', 'bp-check-in' ); ?>" data-activity-id="<?php echo esc_attr( $bpchk_row_activity ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: place name */ __( 'Remove %s from my check-ins', 'bp-check-in' ), $bpchk_row_place ) ); ?>">
													<span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
												</button>
											<?php endif; ?>
										</div>
									<?php endif; ?>
								</td>
							</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<div class="bpchk-list-navigation-wrapper">
				<?php if ( $bpchk_is_own_list ) { ?>
					<!-- Bulk actions for logged-in users -->
					<div class="bpchk-contact-options-nav">
						<div class="select-wrap">
							<label class="bp-screen-reader-text" for="bpchk-select">
								<?php esc_html_e( 'Select Bulk Action', 'bp-check-in' ); ?>
							</label>
							<select name="bpchk_activity_bulk_action" id="bpchk-select">
								<option value="" selected="selected"><?php esc_html_e( 'Bulk Actions', 'bp-check-in' ); ?></option>
								<option value="delete"><?php esc_html_e( 'Remove from my check-ins', 'bp-check-in' ); ?></option>
							</select>
						</div>
						<input type="submit" id="bpchk-bulk-manage" class="button action" value="<?php esc_attr_e( 'Apply', 'bp-check-in' ); ?>">
					</div>
				<?php } ?>
				<?php if ( $bpchk_total_pages > 1 ) : ?>
					<div class="bpchk-list-pagination">
						<?php
						// Show "Prev" button if not on the first page.
						if ( $bpchk_current_page > 1 ) {
							$bpchk_prev_page = $bpchk_current_page - 1;
							echo '<a href="' . esc_url( add_query_arg( 'page', $bpchk_prev_page ) ) . '" class="prev">' . esc_html__( 'Prev', 'bp-check-in' ) . '</a>';
						}

						// Show pagination only when there are more than 1 page.
						if ( $bpchk_total_pages > 1 ) {

							if ( $bpchk_total_pages <= 6 ) {
								for ( $bpchk_i = 1; $bpchk_i <= $bpchk_total_pages; $bpchk_i++ ) {
									echo '<a href="' . esc_url( add_query_arg( 'page', $bpchk_i ) ) . '" class="' . ( $bpchk_i === $bpchk_current_page ? 'current' : '' ) . '"' . ( $bpchk_i === $bpchk_current_page ? ' aria-current="page"' : '' ) . '>' . esc_html( $bpchk_i ) . '</a>';
								}
							} else {
								// Modified to show ellipses when there are more than 5 pages.
								echo '<a href="' . esc_url( add_query_arg( 'page', 1 ) ) . '" class="' . ( 1 === $bpchk_current_page ? 'current' : '' ) . '"' . ( 1 === $bpchk_current_page ? ' aria-current="page"' : '' ) . '>1</a>';
								echo '<a href="' . esc_url( add_query_arg( 'page', 2 ) ) . '" class="' . ( 2 === $bpchk_current_page ? 'current' : '' ) . '"' . ( 2 === $bpchk_current_page ? ' aria-current="page"' : '' ) . '>2</a>';

								if ( $bpchk_current_page > 4 ) {
									echo '<span>...</span>';
								}

								for ( $bpchk_i = max( 3, $bpchk_current_page - 1 ); $bpchk_i <= min( $bpchk_current_page + 1, $bpchk_total_pages - 1 ); $bpchk_i++ ) {
									echo '<a href="' . esc_url( add_query_arg( 'page', $bpchk_i ) ) . '" class="' . ( $bpchk_i === $bpchk_current_page ? 'current' : '' ) . '"' . ( $bpchk_i === $bpchk_current_page ? ' aria-current="page"' : '' ) . '>' . esc_html( $bpchk_i ) . '</a>';
								}

								if ( $bpchk_current_page < $bpchk_total_pages - 3 ) {
									echo '<span>...</span>';
								}

								echo '<a href="' . esc_url( add_query_arg( 'page', $bpchk_total_pages ) ) . '" class="' . ( $bpchk_current_page === $bpchk_total_pages ? 'current' : '' ) . '"' . ( $bpchk_current_page === $bpchk_total_pages ? ' aria-current="page"' : '' ) . '>' . esc_html( $bpchk_total_pages ) . '</a>';
							}
						}

						// Show "Next" button if not on the last page.
						if ( $bpchk_current_page < $bpchk_total_pages ) {
							$bpchk_next_page = $bpchk_current_page + 1;
							echo '<a href="' . esc_url( add_query_arg( 'page', $bpchk_next_page ) ) . '" class="next">' . esc_html__( 'Next', 'bp-check-in' ) . '</a>';
						}
						?>
					</div>
				<?php endif; ?>
			</div>
			</form>
		</div>
	</div>
	<?php
} else {
	?>
	<aside class="bp-feedback bp-messages info">
		<span class="bp-icon" aria-hidden="true"></span>
		<p><?php echo esc_html( $bpchk_is_own_list ? __( 'No check-ins yet. Start exploring and sharing your locations!', 'bp-check-in' ) : __( 'This member has no check-ins to show yet.', 'bp-check-in' ) ); ?></p>
	</aside>
	<?php
}
