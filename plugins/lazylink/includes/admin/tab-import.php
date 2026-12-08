<?php
/**
 * LazyLink – "Import from ThirstyAffiliates" tab: TA migration wizard
 * (click-table config -> pre-migrate check -> link import -> click-history
 * seeding) plus the <ta> -> <tx> content-conversion tool.
 *
 * Wizard state that must survive across separate page loads (config,
 * exclude list, ID map) is stored in wp_options. Results of an action just
 * run (dry-run report, import summary) are only needed for the response
 * that follows it, so those are passed via $GLOBALS rather than persisted.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lazylink_handle_import_actions() {
	if ( empty( $_POST['lazylink_action'] ) ) {
		return '';
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Unauthorized.' );
	}

	$action = sanitize_key( $_POST['lazylink_action'] );

	if ( 'ta_save_click_config' === $action ) {
		if ( ! check_admin_referer( 'lazylink_ta_click_config' ) ) {
			wp_die( 'Security check failed.' );
		}

		$table     = sanitize_text_field( wp_unslash( $_POST['lazylink_click_table'] ?? '' ) );
		$id_col    = sanitize_text_field( wp_unslash( $_POST['lazylink_click_id_col'] ?? '' ) );
		$date_col  = sanitize_text_field( wp_unslash( $_POST['lazylink_click_date_col'] ?? '' ) );
		$meta_key  = sanitize_text_field( wp_unslash( $_POST['lazylink_url_meta_key'] ?? '' ) );

		if ( '' !== $table ) {
			$cols = lazylink_db_table_columns( $table );
			if ( empty( $cols ) ) {
				return 'That table does not exist — configuration not saved.';
			}
			if ( ! in_array( $id_col, $cols, true ) || ! in_array( $date_col, $cols, true ) ) {
				return 'Selected columns were not found on that table — configuration not saved.';
			}
		} else {
			$id_col   = '';
			$date_col = '';
		}

		if ( '' === $meta_key || ! in_array( $meta_key, lazylink_ta_detect_meta_keys(), true ) ) {
			return 'Please choose a valid destination-URL meta key — configuration not saved.';
		}

		update_option( 'lazylink_ta_click_table', $table );
		update_option( 'lazylink_ta_click_id_col', $id_col );
		update_option( 'lazylink_ta_click_date_col', $date_col );
		update_option( 'lazylink_ta_url_meta_key', $meta_key );

		return 'Configuration saved. Review the pre-migrate check below.';
	}

	if ( 'ta_save_precheck' === $action ) {
		if ( ! check_admin_referer( 'lazylink_ta_precheck' ) ) {
			wp_die( 'Security check failed.' );
		}

		$keep = isset( $_POST['lazylink_keep'] ) ? array_map( 'intval', (array) $_POST['lazylink_keep'] ) : array();
		$low_activity_ids = isset( $_POST['lazylink_low_activity_ids'] )
			? array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_POST['lazylink_low_activity_ids'] ) ) ) )
			: array();

		$exclude = array_values( array_diff( $low_activity_ids, $keep ) );
		update_option( 'lazylink_ta_exclude_ids', $exclude, false );

		return sprintf( 'Saved. %d low-activity link(s) will be skipped, %d kept despite low activity.', count( $exclude ), count( $keep ) );
	}

	if ( 'ta_run_import' === $action ) {
		if ( ! check_admin_referer( 'lazylink_ta_run_import' ) ) {
			wp_die( 'Security check failed.' );
		}

		// Guards against duplicate imports from a resubmitted form (browser
		// back/refresh) even if the UI's disabled button is bypassed — the
		// map is only ever written by a successful import, so a non-empty
		// map means one already ran. Use Reset + a fresh import isn't
		// supported; this step is designed to run once per site.
		if ( ! empty( get_option( 'lazylink_ta_id_map', array() ) ) ) {
			return 'Links were already imported earlier — skipped to avoid creating duplicates. See the summary below.';
		}

		$meta_key    = get_option( 'lazylink_ta_url_meta_key', '' );
		$click_table = get_option( 'lazylink_ta_click_table', '' );
		$id_col      = get_option( 'lazylink_ta_click_id_col', '' );
		$date_col    = get_option( 'lazylink_ta_click_date_col', '' );
		$exclude     = get_option( 'lazylink_ta_exclude_ids', array() );

		$ta_links = lazylink_ta_get_links( $meta_key, $click_table, $id_col, $date_col );
		$result   = lazylink_ta_import_links( $ta_links, $exclude );

		return sprintf( 'Import complete: %d link(s) imported, %d skipped.', $result['imported'], $result['skipped'] );
	}

	if ( 'ta_seed_clicks' === $action ) {
		if ( ! check_admin_referer( 'lazylink_ta_seed' ) ) {
			wp_die( 'Security check failed.' );
		}

		// Guards against double-counting clicks from a resubmitted form —
		// the aggregation below is additive (count = count + ...), so
		// running it twice would inflate every imported link's totals.
		if ( ! empty( get_option( 'lazylink_ta_seed_stats', array() ) ) ) {
			return 'Click history was already seeded earlier — skipped to avoid double-counting. See the summary below.';
		}

		$click_table = get_option( 'lazylink_ta_click_table', '' );
		$id_col      = get_option( 'lazylink_ta_click_id_col', '' );
		$date_col    = get_option( 'lazylink_ta_click_date_col', '' );
		$map         = get_option( 'lazylink_ta_id_map', array() );

		if ( '' === $click_table ) {
			return 'No click table configured — nothing to seed. Link import still succeeded.';
		}

		$result = lazylink_ta_seed_click_history( $click_table, $id_col, $date_col, $map );

		if ( isset( $result['error'] ) ) {
			return 'Seeding failed: ' . $result['error'];
		}

		return sprintf( 'Click history seeded: %d daily row(s), %d link total(s) updated.', $result['days_seeded'], $result['totals_seeded'] );
	}

	if ( 'ta_reset_migration' === $action ) {
		if ( ! check_admin_referer( 'lazylink_ta_reset' ) ) {
			wp_die( 'Security check failed.' );
		}
		foreach ( array( 'lazylink_ta_click_table', 'lazylink_ta_click_id_col', 'lazylink_ta_click_date_col', 'lazylink_ta_url_meta_key', 'lazylink_ta_exclude_ids' ) as $opt ) {
			delete_option( $opt );
		}
		return 'Migration configuration reset. The link ID map was kept (needed for content conversion).';
	}

	if ( 'ta_convert_dry_run' === $action ) {
		if ( ! check_admin_referer( 'lazylink_convert_dry_run' ) ) {
			wp_die( 'Security check failed.' );
		}
		$map = get_option( 'lazylink_ta_id_map', array() );
		if ( empty( $map ) ) {
			return 'No link ID mapping found yet — run the link import step first.';
		}
		$excluded_map = get_option( 'lazylink_ta_excluded_destinations', array() );
		$GLOBALS['lazylink_convert_report'] = lazylink_convert_dry_run( $map, $excluded_map );
		return 'Dry run complete — review the report below before running the real conversion.';
	}

	if ( 'ta_convert_run_one' === $action ) {
		if ( ! check_admin_referer( 'lazylink_convert_run_one' ) ) {
			wp_die( 'Security check failed.' );
		}
		$post_id = isset( $_POST['lazylink_post_id'] ) ? (int) $_POST['lazylink_post_id'] : 0;
		if ( ! $post_id ) {
			return 'No post selected.';
		}
		$map = get_option( 'lazylink_ta_id_map', array() );
		if ( empty( $map ) ) {
			return 'No link ID mapping found yet — run the link import step first.';
		}
		$excluded_map = get_option( 'lazylink_ta_excluded_destinations', array() );
		$result = lazylink_convert_run( $map, $excluded_map, $post_id );
		$GLOBALS['lazylink_convert_run_one_result'] = $result;
		if ( $result['updated'] > 0 ) {
			return 'Test post converted — see the link to open it in the editor below.';
		}
		return 'Nothing was changed on that post (its tags may already be unresolved or excluded — see the report below).';
	}

	if ( 'ta_convert_run' === $action ) {
		if ( ! check_admin_referer( 'lazylink_convert_run' ) ) {
			wp_die( 'Security check failed.' );
		}
		if ( empty( $_POST['lazylink_backup_confirmed'] ) ) {
			return 'You must confirm you have a database backup before running the real conversion.';
		}
		$map = get_option( 'lazylink_ta_id_map', array() );
		if ( empty( $map ) ) {
			return 'No link ID mapping found yet — run the link import step first.';
		}
		$excluded_map = get_option( 'lazylink_ta_excluded_destinations', array() );

		// One batch per request, well under a typical max_execution_time even
		// on slow hosts — see lazylink_convert_run_batch(). A fresh run's queue
		// and running totals are (re)initialized here; a resumed run (queue
		// already in progress, e.g. after a previous request timed out or the
		// admin navigated away) just keeps adding to the existing totals.
		$starting_fresh = ! lazylink_convert_run_in_progress();
		if ( $starting_fresh ) {
			update_option( 'lazylink_ta_convert_run_totals', array( 'updated' => 0, 'flagged' => array() ), false );
		}

		$batch  = lazylink_convert_run_batch( $map, $excluded_map );
		$totals = get_option( 'lazylink_ta_convert_run_totals', array( 'updated' => 0, 'flagged' => array() ) );
		$totals['updated'] += $batch['updated'];
		$totals['flagged']  = array_merge( $totals['flagged'], $batch['flagged'] );
		update_option( 'lazylink_ta_convert_run_totals', $totals, false );

		$GLOBALS['lazylink_convert_run_result'] = $totals;
		$GLOBALS['lazylink_convert_remaining']  = $batch['remaining'];

		if ( $batch['remaining'] > 0 ) {
			return sprintf( 'Converting… %d post(s) updated so far, %d left. Continuing automatically — leave this tab open.', $totals['updated'], $batch['remaining'] );
		}

		delete_option( 'lazylink_ta_convert_run_totals' );
		return sprintf( '%d post(s) updated. %d tag(s) could not be resolved by any means and were left untouched.', $totals['updated'], count( $totals['flagged'] ) );
	}

	return '';
}

/**
 * Renders the numbered step header used throughout this wizard. Numbering
 * is meaningful here (unlike a decorative 01/02/03) — these steps have a
 * real, enforced order: each one is disabled until the last is done.
 *
 * @param string $state 'done' | 'current' | '' (not yet reachable).
 */
function lazylink_step_header( $num, $title, $state, $meta = '' ) {
	?>
	<div class="lazylink-step lazylink-step--<?php echo esc_attr( $state ?: 'pending' ); ?>">
		<div class="lazylink-step__num"><?php echo 'done' === $state ? '&#10003;' : (int) $num; ?></div>
		<div>
			<h3 class="lazylink-step__title"><?php echo esc_html( $title ); ?></h3>
			<?php if ( $meta ) : ?><p class="lazylink-step__meta"><?php echo esc_html( $meta ); ?></p><?php endif; ?>
		</div>
	</div>
	<?php
}

function lazylink_render_import_tab() {
	if ( ! lazylink_ta_is_present() ) {
		echo '<h2 style="margin-top:0;">Import from ThirstyAffiliates</h2>';
		echo '<p>ThirstyAffiliates does not appear to be active on this site (the <code>thirstylink</code> post type was not found). Activate it (deactivating is fine, just don\'t delete its data) before running this tool.</p>';
		return;
	}

	$link_count  = lazylink_ta_link_count();
	$meta_key    = get_option( 'lazylink_ta_url_meta_key', '' );
	$click_table = get_option( 'lazylink_ta_click_table', '' );
	$id_col      = get_option( 'lazylink_ta_click_id_col', '' );
	$date_col    = get_option( 'lazylink_ta_click_date_col', '' );
	$map         = get_option( 'lazylink_ta_id_map', array() );

	?>
	<h2 style="margin-top:0;">Import from ThirstyAffiliates</h2>
	<p><?php echo (int) $link_count; ?> published <code>thirstylink</code> link(s) found.</p>

	<?php lazylink_step_header( 1, 'Configuration', $meta_key ? 'done' : 'current', 'Auto-detected from your ThirstyAffiliates install and verified against the live database — review and save, no need to know the internals.' ); ?>
	<?php lazylink_render_import_config_form( $meta_key, $click_table, $id_col, $date_col ); ?>

	<?php if ( '' === $meta_key ) : ?>
		<p style="color:#a00;">Complete step 1 before continuing.</p>
		<?php return; ?>
	<?php endif; ?>

	<hr>
	<?php lazylink_step_header( 2, 'Pre-migrate check', 'current', 'Decide which low-activity links to leave behind — everything else imports automatically.' ); ?>
	<?php lazylink_render_import_precheck( $meta_key, $click_table, $id_col, $date_col ); ?>

	<div class="lazylink-callout lazylink-callout--danger">
		<p><strong>Whatever you leave unchecked here will not be imported — and will lose its link entirely.</strong> When you run the
		content conversion below, its <code>&lt;ta&gt;</code> tags are removed and only the plain text is kept (never left as a
		broken/dead link, but no longer a link at all). If you're unsure, leave it checked.</p>
	</div>

	<hr>
	<?php
	lazylink_step_header( 3, 'Import links', empty( $map ) ? 'current' : 'done', 'Imports every eligible link (all active ones, plus any low-activity ones you chose to keep above) into LazyLink and records an old-ID → new-ID map used by the content-conversion tool below.' );
	$import_stats = get_option( 'lazylink_ta_import_stats', array() );
	?>
	<form method="post" onsubmit="return confirm('Import ThirstyAffiliates links into LazyLink now?');">
		<?php wp_nonce_field( 'lazylink_ta_run_import' ); ?>
		<input type="hidden" name="lazylink_action" value="ta_run_import">
		<button type="submit" class="button button-primary"<?php disabled( ! empty( $map ) ); ?>>Import Links Now</button>
	</form>
	<?php if ( ! empty( $import_stats ) ) : ?>
		<p>
			<?php echo (int) $import_stats['imported']; ?> imported, <?php echo (int) $import_stats['skipped']; ?> skipped
			<?php echo ! empty( $import_stats['when'] ) ? 'on ' . esc_html( gmdate( 'Y-m-d H:i', strtotime( $import_stats['when'] ) ) ) : ''; ?>.
		</p>
	<?php elseif ( ! empty( $map ) ) : ?>
		<p><?php echo (int) count( $map ); ?> link(s) imported previously.</p>
	<?php endif; ?>
	<?php if ( ! empty( $map ) ) : ?>
		<p class="description">Already imported — the button above is disabled to avoid creating duplicate links.</p>
	<?php endif; ?>

	<hr>
	<?php
	$seed_stats = get_option( 'lazylink_ta_seed_stats', array() );
	lazylink_step_header( 4, 'Seed click history', ! empty( $seed_stats ) ? 'done' : ( empty( $map ) ? '' : 'current' ), 'Aggregates the last 90 days of TA click data into LazyLink\'s daily table, and adds each link\'s all-time TA click count onto its lifetime total. Raw per-click rows are not imported.' );
	?>
	<form method="post" onsubmit="return confirm('Seed click history from ThirstyAffiliates now?');">
		<?php wp_nonce_field( 'lazylink_ta_seed' ); ?>
		<input type="hidden" name="lazylink_action" value="ta_seed_clicks">
		<button type="submit" class="button"<?php disabled( empty( $map ) || ! empty( $seed_stats ) ); ?>>Seed Click History Now</button>
	</form>
	<?php if ( empty( $map ) ) : ?>
		<p style="color:#888;">Run Step 3 first.</p>
	<?php elseif ( ! empty( $seed_stats ) ) : ?>
		<?php if ( ! empty( $seed_stats['manual'] ) ) : ?>
			<p>Marked as already seeded on <?php echo esc_html( gmdate( 'Y-m-d H:i', strtotime( $seed_stats['when'] ) ) ); ?> — counts weren't recorded because this ran before tracking was added.</p>
		<?php else : ?>
			<p>
				<?php echo (int) $seed_stats['days_seeded']; ?> daily row(s) seeded, <?php echo (int) $seed_stats['totals_seeded']; ?> link total(s) updated
				on <?php echo esc_html( gmdate( 'Y-m-d H:i', strtotime( $seed_stats['when'] ) ) ); ?>.
			</p>
		<?php endif; ?>
		<p class="description">Already seeded — the button above is disabled to avoid double-counting clicks.</p>
	<?php endif; ?>

	<hr>
	<?php
	$category_count = count( lazylink_get_categories() );
	lazylink_step_header( 5, 'Set up categories', $category_count > 0 ? 'done' : ( empty( $map ) ? '' : 'current' ), 'Import categories from the links you just brought in — Amazon-like names are set to Direct automatically, everything else to Cloaked.' );
	?>
	<?php if ( empty( $map ) ) : ?>
		<p style="color:#888;">Run Step 3 first.</p>
	<?php else : ?>
		<p>Go to <a href="<?php echo esc_url( admin_url( 'admin.php?page=lazylink&tab=categories' ) ); ?>">Categories</a> and click "Import categories from existing links". Review the result — anything that looks like Amazon but wasn't caught can be flagged Direct by hand and bulk-applied with "Apply to existing links".</p>
		<p>
			<?php if ( $category_count > 0 ) : ?>
				<strong><?php echo (int) $category_count; ?></strong> categor<?php echo 1 === $category_count ? 'y' : 'ies'; ?> set up so far.
			<?php else : ?>
				No categories yet.
			<?php endif; ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=lazylink&tab=categories' ) ); ?>">Review categories →</a>
		</p>
	<?php endif; ?>

	<hr>
	<h3>Reset</h3>
	<form method="post" onsubmit="return confirm('Reset migration configuration? The link ID map is kept.');">
		<?php wp_nonce_field( 'lazylink_ta_reset' ); ?>
		<input type="hidden" name="lazylink_action" value="ta_reset_migration">
		<button type="submit" class="button">Reset configuration</button>
	</form>

	<hr>
	<h2>Content conversion: <code>&lt;ta&gt;</code> → <code>&lt;tx&gt;</code></h2>
	<p>
		Scans <code>post_content</code> across every post type for ThirstyAffiliates' <code>&lt;ta href="..." linkid="X"&gt;text&lt;/ta&gt;</code>
		tags and rewrites every one of them so nothing is left dead once ThirstyAffiliates is deactivated:
	</p>
	<ul style="list-style:disc;margin-left:24px;">
		<li>Linked to an <strong>imported</strong> link → becomes <code>&lt;tx linkid="Y"&gt;text&lt;/tx&gt;</code>, tracked by LazyLink.</li>
		<li>Linked to a link you <strong>excluded</strong> in Step 2 → the tag is removed and only its text is kept — no link at all, so nothing is left pointing at ThirstyAffiliates.</li>
		<li>A <code>linkid</code> unknown to ThirstyAffiliates' own data (rare — a corrupted tag, or a link deleted outside the normal flow) is left untouched and flagged for manual review.</li>
	</ul>
	<p style="color:#a00;"><strong>Note:</strong> this only scans <code>wp_posts.post_content</code> — classic (options-based) widgets are not covered and need a manual check.</p>

	<?php lazylink_render_convert_section( $map ); ?>
	<?php
}

function lazylink_render_import_config_form( $meta_key, $click_table, $id_col, $date_col ) {
	$already_configured = ( '' !== $meta_key );
	$recommended        = lazylink_ta_detect_defaults();

	// Nothing saved yet — pre-fill the form from what we auto-detected so
	// the admin only has to review and click Save, not know the internals.
	if ( ! $already_configured ) {
		$meta_key    = $recommended['meta_key'];
		$click_table = $recommended['table'];
		$id_col      = $recommended['id_col'];
		$date_col    = $recommended['date_col'];
	}

	$meta_keys     = lazylink_ta_detect_meta_keys();
	$click_tables  = lazylink_ta_detect_click_tables();
	// Fall back to the recommended table's columns so the id/date column
	// selects are already populated even before anything's been saved.
	$columns_table = $click_table ?: $recommended['table'];
	$table_columns = $columns_table ? lazylink_db_table_columns( $columns_table ) : array();

	$found_meta  = '' !== $recommended['meta_key'];
	$found_click = '' !== $recommended['table'];
	?>

	<?php if ( ! $already_configured && ( $found_meta || $found_click ) ) : ?>
		<div class="notice notice-info" style="margin:0 0 12px;padding:8px 12px;">
			<p style="margin:0;">
				<strong>Detected a standard ThirstyAffiliates setup</strong> — these are ThirstyAffiliates' own fixed field/table
				names (not something that varies per install), verified against your database just now.
				<?php if ( ! $found_meta ) : ?><br>Couldn't confirm the destination-URL field though — please pick it manually below.<?php endif; ?>
				<?php if ( ! $found_click ) : ?><br>Couldn't confirm a click-log table either — click history will be skipped unless you pick one below.<?php endif; ?>
				Review and click Save to continue.
			</p>
		</div>
	<?php elseif ( ! $already_configured ) : ?>
		<div class="notice notice-warning" style="margin:0 0 12px;padding:8px 12px;">
			<p style="margin:0;">Couldn't auto-detect these — this looks like an unusual ThirstyAffiliates setup (very old version, or customized). Pick them manually below; if you're not sure, ask whoever manages the site's database.</p>
		</div>
	<?php endif; ?>

	<form method="post" style="max-width:640px;">
		<?php wp_nonce_field( 'lazylink_ta_click_config' ); ?>
		<input type="hidden" name="lazylink_action" value="ta_save_click_config">

		<table class="form-table">
			<tr>
				<th scope="row"><label for="lazylink_url_meta_key">Destination URL meta key</label></th>
				<td>
					<select id="lazylink_url_meta_key" name="lazylink_url_meta_key" required>
						<option value="">— choose —</option>
						<?php foreach ( $meta_keys as $k ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $meta_key, $k ); ?>><?php echo esc_html( $k ); ?><?php echo '_ta_destination_url' === $k ? ' (recommended)' : ''; ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( $meta_key ) :
						$samples = lazylink_ta_sample_meta_values( $meta_key );
						?>
						<p class="description">Sample values: <?php echo esc_html( implode( ' · ', array_slice( $samples, 0, 3 ) ) ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lazylink_click_table">Click log table (optional)</label></th>
				<td>
					<select id="lazylink_click_table" name="lazylink_click_table">
						<option value="">— none / skip click history —</option>
						<?php foreach ( $click_tables as $t ) : ?>
							<option value="<?php echo esc_attr( $t ); ?>" <?php selected( $click_table, $t ); ?>><?php echo esc_html( $t ); ?><?php echo $t === $recommended['table'] ? ' (recommended)' : ''; ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<?php if ( $columns_table && $table_columns ) : ?>
				<tr>
					<th scope="row"><label for="lazylink_click_id_col">Link ID column</label></th>
					<td>
						<select id="lazylink_click_id_col" name="lazylink_click_id_col">
							<?php foreach ( $table_columns as $c ) : ?>
								<option value="<?php echo esc_attr( $c ); ?>" <?php selected( $id_col, $c ); ?>><?php echo esc_html( $c ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">The column storing the <code>thirstylink</code> post ID for each click.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="lazylink_click_date_col">Click timestamp column</label></th>
					<td>
						<select id="lazylink_click_date_col" name="lazylink_click_date_col">
							<?php foreach ( $table_columns as $c ) : ?>
								<option value="<?php echo esc_attr( $c ); ?>" <?php selected( $date_col, $c ); ?>><?php echo esc_html( $c ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			<?php elseif ( $click_table ) : ?>
				<tr><td colspan="2"><p style="color:#a00;">Could not read columns for that table.</p></td></tr>
			<?php endif; ?>
		</table>
		<p class="submit"><button type="submit" class="button button-primary">Save Configuration</button></p>
	</form>
	<?php
}

/**
 * Links created within this many months are always treated as active
 * (never flagged as low-activity), regardless of click history — a brand
 * new post naturally hasn't accumulated clicks yet, and that's not the
 * same thing as being stale.
 */
define( 'LAZYLINK_TA_NEW_LINK_GRACE_MONTHS', 3 );

function lazylink_render_import_precheck( $meta_key, $click_table, $id_col, $date_col ) {
	if ( '' === $click_table ) {
		echo '<p>No click table configured, so click history is unknown for all links — every active link will be imported, and none can be flagged as low-activity automatically.</p>';
		return;
	}

	$allowed_windows = array( 3, 6, 12 );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookback-window view state, no state change.
	$months          = isset( $_GET['precheck_months'] ) ? absint( wp_unslash( $_GET['precheck_months'] ) ) : 3;
	if ( ! in_array( $months, $allowed_windows, true ) ) {
		$months = 3;
	}
	$cutoff_ts        = strtotime( "-{$months} months" );
	$new_link_cutoff  = strtotime( '-' . LAZYLINK_TA_NEW_LINK_GRACE_MONTHS . ' months' );
	$ta_links         = lazylink_ta_get_links( $meta_key, $click_table, $id_col, $date_col );

	$low_activity = array_filter(
		$ta_links,
		function ( $l ) use ( $cutoff_ts, $new_link_cutoff ) {
			// Recently created — always treat as active, hasn't had time to earn clicks yet.
			if ( ! empty( $l['created'] ) && strtotime( $l['created'] ) >= $new_link_cutoff ) {
				return false;
			}
			if ( empty( $l['last_click'] ) ) {
				return true;
			}
			return strtotime( $l['last_click'] ) < $cutoff_ts;
		}
	);

	// Widening the window mostly drops "clicked, but not recently" links out
	// of this list (a wider window is more lenient), so a wide window's
	// list skews toward — or becomes entirely — links that were NEVER
	// clicked. That's expected, but it can look like the list has silently
	// changed meaning, so the counts below make it explicit. Ever-clicked
	// rows are also sorted first, so they're not buried among never-clicked
	// ones.
	$with_click_count = count( array_filter( $low_activity, function ( $l ) { return ! empty( $l['last_click'] ); } ) );

	// Everything not on the low-activity list auto-imports without ever
	// appearing below, so this page needs to say so explicitly — otherwise
	// the low-activity count alone looks like it's missing most of the site's
	// links. Split into *why* each one qualifies as active so the totals are
	// traceable: mirrors the two return points in the array_filter() above,
	// so every active link lands in exactly one bucket (no double-counting).
	// Must run before usort() below re-indexes $low_activity's keys, or this
	// key-based diff against $ta_links silently pairs up the wrong rows.
	$total_count   = count( $ta_links );
	$active_links  = array_diff_key( $ta_links, $low_activity );
	$active_new    = 0;
	$active_recent = 0;
	foreach ( $active_links as $l ) {
		if ( ! empty( $l['created'] ) && strtotime( $l['created'] ) >= $new_link_cutoff ) {
			$active_new++;
		} else {
			$active_recent++;
		}
	}

	usort( $low_activity, function ( $a, $b ) { return ( $b['last_click'] ? 1 : 0 ) <=> ( $a['last_click'] ? 1 : 0 ); } );

	$never_clicked_count = count( $low_activity ) - $with_click_count;
	$bar_total           = max( 1, $total_count );

	?>
	<p>
		Lookback window:
		<?php foreach ( $allowed_windows as $w ) :
			$url = add_query_arg( 'precheck_months', $w, admin_url( 'admin.php?page=lazylink&tab=import' ) );
			?>
			<a href="<?php echo esc_url( $url ); ?>" class="button button-small <?php echo $months === $w ? 'button-primary' : ''; ?>"><?php echo (int) $w; ?> months</a>
		<?php endforeach; ?>
		<span class="description">— seasonal content (e.g. holiday gift guides) can go quiet for months and still be worth keeping; a longer window catches fewer false positives.</span>
	</p>

	<div class="lazylink-composition">
		<p class="lazylink-composition__total"><strong><?php echo (int) $total_count; ?></strong> ThirstyAffiliates link(s) total, split below by what happens to each on import:</p>
		<div class="lazylink-composition__bar">
			<?php foreach ( array(
				array( 'active-recent', $active_recent ),
				array( 'active-new', $active_new ),
				array( 'review-warm', $with_click_count ),
				array( 'review-cold', $never_clicked_count ),
			) as $seg ) : ?>
				<?php if ( $seg[1] > 0 ) : ?>
					<div class="lazylink-composition__segment lazylink-composition__segment--<?php echo esc_attr( $seg[0] ); ?>" style="width:<?php echo esc_attr( round( $seg[1] / $bar_total * 100, 2 ) ); ?>%"></div>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<ul class="lazylink-composition__legend">
			<li><span class="lazylink-composition__swatch lazylink-composition__swatch--active-recent"></span> <span class="count"><?php echo (int) $active_recent; ?></span> clicked in the last <?php echo (int) $months; ?> mo <span class="note">— imports automatically</span></li>
			<li><span class="lazylink-composition__swatch lazylink-composition__swatch--active-new"></span> <span class="count"><?php echo (int) $active_new; ?></span> added in the last <?php echo (int) LAZYLINK_TA_NEW_LINK_GRACE_MONTHS; ?> mo <span class="note">— imports automatically</span></li>
			<li><span class="lazylink-composition__swatch lazylink-composition__swatch--review-warm"></span> <span class="count"><?php echo (int) $with_click_count; ?></span> clicked before, not recently <span class="note">— excluded unless you keep it below</span></li>
			<li><span class="lazylink-composition__swatch lazylink-composition__swatch--review-cold"></span> <span class="count"><?php echo (int) $never_clicked_count; ?></span> never clicked <span class="note">— excluded unless you keep it below</span></li>
		</ul>
	</div>

	<?php if ( empty( $low_activity ) ) : ?>
		<p>Nothing to review — every link has recent activity or was created recently.</p>
		<?php return; ?>
	<?php endif; ?>

	<p style="font-weight:600;">Review the <?php echo (int) count( $low_activity ); ?> link(s) below — the amber and gray groups above. Check any you want to keep anyway; everything else stays unchecked.</p>

	<p>
		<button type="button" class="button button-small" id="lazylink-select-clicked" <?php disabled( 0 === $with_click_count ); ?>>Select all with click history (<?php echo (int) $with_click_count; ?>)</button>
		<button type="button" class="button button-small" id="lazylink-select-none">Clear all</button>
		<?php if ( 0 === $with_click_count ) : ?>
			<span class="description">— none of the links in this list have ever been clicked, so there's nothing for this button to select.</span>
		<?php endif; ?>
	</p>

	<?php
	// Reflect the last saved decision back into the checkboxes — without
	// this, "Save Selection" looks like it does nothing, because every
	// checkbox re-renders unchecked regardless of what was just saved.
	// `false` (option never saved) means every row defaults unchecked, same
	// as before any save has happened; a saved array means checked = kept
	// last time (i.e. its ta_id is NOT in the saved exclude list).
	$saved_exclude = get_option( 'lazylink_ta_exclude_ids', false );
	?>

	<?php if ( is_array( $saved_exclude ) ) : ?>
		<p class="description">Showing your last saved selection — re-save below if you change anything.</p>
	<?php endif; ?>

	<form method="post">
		<?php wp_nonce_field( 'lazylink_ta_precheck' ); ?>
		<input type="hidden" name="lazylink_action" value="ta_save_precheck">
		<input type="hidden" name="lazylink_low_activity_ids" value="<?php echo esc_attr( implode( ',', wp_list_pluck( $low_activity, 'ta_id' ) ) ); ?>">

		<table class="wp-list-table widefat fixed striped" style="max-width:900px;">
			<thead>
				<tr><th style="width:40px;">Keep</th><th>Name</th><th>Slug</th><th>Category</th><th>Created</th><th>Last click</th></tr>
			</thead>
			<tbody>
				<?php foreach ( $low_activity as $l ) :
					$kept = is_array( $saved_exclude ) && ! in_array( $l['ta_id'], $saved_exclude, true );
					?>
					<tr>
						<td><input type="checkbox" name="lazylink_keep[]" value="<?php echo (int) $l['ta_id']; ?>" <?php checked( $kept ); ?> <?php echo $l['last_click'] ? 'data-has-click="1"' : ''; ?>></td>
						<td><?php echo esc_html( $l['name'] ); ?></td>
						<td><code><?php echo esc_html( $l['slug'] ); ?></code></td>
						<td><?php echo esc_html( $l['category'] ); ?></td>
						<td><?php echo $l['created'] ? esc_html( gmdate( 'Y-m-d', strtotime( $l['created'] ) ) ) : '—'; ?></td>
						<td>
							<?php if ( $l['last_click'] ) : ?>
								<span class="lazylink-badge lazylink-badge--warm"><?php echo esc_html( gmdate( 'Y-m-d', strtotime( $l['last_click'] ) ) ); ?></span>
							<?php else : ?>
								<span class="lazylink-badge lazylink-badge--cold">Never clicked</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="submit"><button type="submit" class="button button-primary">Save Selection</button></p>
	</form>
	<?php
}

function lazylink_render_convert_section( $map ) {
	?>
	<h3>Dry run</h3>
	<form method="post">
		<?php wp_nonce_field( 'lazylink_convert_dry_run' ); ?>
		<input type="hidden" name="lazylink_action" value="ta_convert_dry_run">
		<button type="submit" class="button"<?php disabled( empty( $map ) ); ?>>Run Dry Run</button>
	</form>

	<?php if ( isset( $GLOBALS['lazylink_convert_report'] ) ) :
		$report = $GLOBALS['lazylink_convert_report'];
		?>
		<?php if ( empty( $report ) ) : ?>
			<p>No <code>&lt;ta&gt;</code> tags found.</p>
		<?php else :
			$tags_found            = 0;
			$tags_resolved         = 0;
			$tags_stripped         = 0;
			$posts_will_change     = 0;
			$posts_unresolved_only = 0;
			foreach ( $report as $r ) {
				$tags_found    += $r['found'];
				$tags_resolved += $r['resolved'];
				$tags_stripped += $r['stripped'];
				if ( $r['resolved'] > 0 || $r['stripped'] > 0 ) {
					$posts_will_change++;
				} else {
					$posts_unresolved_only++;
				}
			}
			?>
			<p>
				<?php echo count( $report ); ?> post(s) contain a <code>&lt;ta&gt;</code> tag —
				<?php echo (int) $posts_will_change; ?> will actually be changed by the real run.
				<?php if ( $posts_unresolved_only > 0 ) : ?>
					<strong style="color:#a00;"><?php echo (int) $posts_unresolved_only; ?> post(s)</strong> have only unresolved (unknown linkid) tags and will be left untouched.
				<?php endif; ?>
				<br>
				<?php echo (int) $tags_found; ?> tag(s) found:
				<?php echo (int) $tags_resolved; ?> resolved (→ <code>&lt;tx&gt;</code>),
				<?php echo (int) $tags_stripped; ?> stripped (→ text only),
				<?php echo (int) ( $tags_found - $tags_resolved - $tags_stripped ); ?> unresolved.
			</p>
			<table class="wp-list-table widefat fixed striped" style="max-width:900px;margin-top:12px;">
				<thead>
					<tr><th>Post</th><th>Type</th><th>Found</th><th>→ tx (imported)</th><th>→ text only (excluded)</th><th>Unresolved linkids</th><th>Test</th></tr>
				</thead>
				<tbody>
					<?php foreach ( $report as $r ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( get_edit_post_link( $r['ID'] ) ); ?>"><?php echo esc_html( $r['post_title'] ); ?></a></td>
							<td><?php echo esc_html( $r['post_type'] ); ?></td>
							<td><?php echo (int) $r['found']; ?></td>
							<td><?php echo (int) $r['resolved']; ?></td>
							<td><?php echo (int) $r['stripped']; ?></td>
							<td><?php echo $r['unresolved'] ? esc_html( implode( ', ', $r['unresolved'] ) ) : '—'; ?></td>
							<td>
								<?php if ( $r['resolved'] > 0 || $r['stripped'] > 0 ) : ?>
									<form method="post" onsubmit="return confirm('Convert just this one post now? You can review the result before running the site-wide conversion.');">
										<?php wp_nonce_field( 'lazylink_convert_run_one' ); ?>
										<input type="hidden" name="lazylink_action" value="ta_convert_run_one">
										<input type="hidden" name="lazylink_post_id" value="<?php echo (int) $r['ID']; ?>">
										<button type="submit" class="button button-small">Convert this post</button>
									</form>
								<?php else : ?>
									—
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( isset( $GLOBALS['lazylink_convert_run_one_result'] ) ) :
		$one = $GLOBALS['lazylink_convert_run_one_result'];
		?>
		<div class="notice notice-<?php echo $one['updated'] > 0 ? 'success' : 'warning'; ?>" style="margin:16px 0;padding:8px 12px;max-width:900px;">
			<?php if ( $one['updated'] > 0 ) :
				$edited_id = $one['updated_ids'][0];
				?>
				<p style="margin:0;">Test conversion applied to 1 post. <a href="<?php echo esc_url( get_edit_post_link( $edited_id, 'raw' ) ); ?>" target="_blank" rel="noopener"><strong>Open the post in the editor</strong></a> to check the result before running the real conversion on the whole site.</p>
			<?php else : ?>
				<p style="margin:0;">Nothing was changed on that post — its tags were already unresolved or excluded, so there was nothing to convert.</p>
			<?php endif; ?>
			<?php if ( ! empty( $one['flagged'] ) ) : ?>
				<p style="margin:4px 0 0;">Unresolved linkid(s) on that post, left untouched: <?php echo esc_html( implode( ', ', wp_list_pluck( $one['flagged'], 'linkid' ) ) ); ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php
	// Reflects state *after* lazylink_handle_import_actions() has already run
	// for this request, so it's accurate whether this page load just
	// finished a batch, just kicked one off, or is a plain GET landing on a
	// run that was interrupted earlier (browser closed, request timed out).
	$queue_in_progress = lazylink_convert_run_in_progress();
	$auto_continue     = isset( $GLOBALS['lazylink_convert_remaining'] ) && $GLOBALS['lazylink_convert_remaining'] > 0;
	?>

	<h3 style="margin-top:24px;">Real run</h3>
	<p style="color:#a00;">This rewrites <code>post_content</code> across the entire site. Take a database backup first.</p>
	<p class="description">Runs in batches of <?php echo (int) LAZYLINK_CONVERT_BATCH_SIZE; ?> post(s) per request so large sites don't hit a PHP timeout. Progress is saved after every batch — if a batch doesn't finish (page closed, request timed out), nothing is lost; clicking the button again continues from where it left off instead of starting over or double-converting anything.</p>

	<?php if ( $queue_in_progress && ! $auto_continue ) : ?>
		<div class="notice notice-warning" style="margin:0 0 12px;padding:8px 12px;max-width:900px;">
			<p style="margin:0;">A previous real run didn't finish — <?php echo (int) count( get_option( 'lazylink_ta_convert_queue', array() ) ); ?> post(s) still queued. Click below to resume; it picks up where it stopped.</p>
		</div>
	<?php endif; ?>

	<form method="post" id="lazylink-convert-run-form" onsubmit="return confirm('This will rewrite post_content site-wide. You confirmed a backup exists. Proceed?');">
		<?php wp_nonce_field( 'lazylink_convert_run' ); ?>
		<input type="hidden" name="lazylink_action" value="ta_convert_run">
		<label>
			<input type="checkbox" name="lazylink_backup_confirmed" value="1" required>
			I have taken a full database backup.
		</label>
		<p class="submit"><button type="submit" class="button button-primary"<?php disabled( empty( $map ) ); ?>><?php echo $queue_in_progress ? 'Resume Real Conversion' : 'Run Real Conversion'; ?></button></p>
	</form>

	<?php if ( isset( $GLOBALS['lazylink_convert_run_result'] ) ) :
		$result    = $GLOBALS['lazylink_convert_run_result'];
		$remaining = isset( $GLOBALS['lazylink_convert_remaining'] ) ? $GLOBALS['lazylink_convert_remaining'] : 0;
		?>
		<?php if ( $auto_continue ) : ?>
			<div class="notice notice-info" style="margin:16px 0;padding:8px 12px;max-width:900px;">
				<p style="margin:0;"><?php echo (int) $result['updated']; ?> post(s) updated so far, <?php echo (int) $remaining; ?> left — converting automatically, please keep this tab open…</p>
			</div>
			<form method="post" id="lazylink-convert-continue-form" style="display:none;">
				<?php wp_nonce_field( 'lazylink_convert_run' ); ?>
				<input type="hidden" name="lazylink_action" value="ta_convert_run">
				<input type="hidden" name="lazylink_backup_confirmed" value="1">
			</form>
		<?php else : ?>
			<p><?php echo (int) $result['updated']; ?> post(s) updated<?php echo $queue_in_progress ? '' : ' — conversion complete.'; ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $result['flagged'] ) ) : ?>
			<p style="color:#a00;">Unresolved tags (left untouched):</p>
			<ul>
				<?php foreach ( $result['flagged'] as $f ) : ?>
					<li>Post <a href="<?php echo esc_url( get_edit_post_link( $f['post_id'] ) ); ?>">#<?php echo (int) $f['post_id']; ?></a> — linkid <?php echo (int) $f['linkid']; ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	<?php endif; ?>
	<?php
}
