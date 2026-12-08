<?php
/**
 * LazyLink – Stats tab: a "story at a glance" overview (period switch, stat
 * tiles, ranked "where the clicks went" list) plus a compact 7d/30d/90d/total
 * table, and a link through to the per-link detail view.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options, and the table name itself is always the fixed,
// internally-built `{$wpdb->prefix}lazylink_links` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

/**
 * Valid overview/table windows for the Stats tab. Keys double as the
 * whitelist for the ?period= GET param.
 */
function lazylink_stats_period_options() {
	return array(
		7  => '7 days',
		30 => '30 days',
		90 => '90 days',
	);
}

/**
 * Renders the glanceable overview: period switch, three stat tiles (this
 * period + delta vs previous period, all-time, top performer), and a ranked
 * "where the clicks went" bar list for the top 4 links in the selected
 * period. Uses aggregate queries only — never loads every link row.
 *
 * @param int   $days      Selected window (7|30|90).
 * @param array $list_args Per-link table state to keep when switching period.
 */
function lazylink_render_stats_overview( $days, $list_args = array() ) {
	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';

	$key = 7 === $days ? 'last7' : ( 90 === $days ? 'last90' : 'last30' );

	$cmp        = lazylink_get_period_comparison( $days );
	$cur_total  = (int) $cmp['current_total'];
	$prev_total = (int) $cmp['previous_total'];
	if ( $prev_total > 0 ) {
		$delta = (int) round( ( ( $cur_total - $prev_total ) / $prev_total ) * 100 );
	} else {
		$delta = $cur_total > 0 ? 100 : 0;
	}
	$dir   = $delta > 0 ? 'up' : ( $delta < 0 ? 'down' : 'flat' );
	$arrow = 'up' === $dir ? "\u{2191}" : ( 'down' === $dir ? "\u{2193}" : "\u{2022}" );

	$agg        = $wpdb->get_row( "SELECT COUNT(*) AS link_count, COALESCE(SUM(total_clicks),0) AS all_time FROM {$links_table}" );
	$all_time   = (int) $agg->all_time;
	$link_count = (int) $agg->link_count;

	$top_result = lazylink_query_links( array( 'orderby' => $key, 'order' => 'DESC', 'per_page' => 4 ) );
	$top        = $top_result['items'];
	$top_v      = $top ? (int) $top[0]->{$key} : 0;
	$max_v = max( 1, $top_v );
	?>

	<div class="lazylink-section-head">
		<h2>Overview</h2>
		<div class="lazylink-period-switch">
			<?php foreach ( lazylink_stats_period_options() as $d => $label ) :
				$url = lazylink_admin_list_url( array_merge( array( 'tab' => 'stats' ), $list_args, array( 'period' => $d ) ) );
				?>
				<a href="<?php echo esc_url( $url ); ?>" class="button button-small <?php echo $d === $days ? 'button-primary' : ''; ?>"><?php echo (int) $d; ?>d</a>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="lazylink-stat-grid">
		<div class="lazylink-stat-tile lazylink-stat-tile--primary">
			<div class="lazylink-stat-label">Clicks &middot; last <?php echo (int) $days; ?> days</div>
			<div class="lazylink-stat-figure-row">
				<div class="lazylink-stat-figure"><?php echo number_format( $cur_total ); ?></div>
				<span class="lazylink-delta lazylink-delta--<?php echo esc_attr( $dir ); ?>"><?php echo esc_html( $arrow ); ?> <?php echo absint( abs( $delta ) ); ?>%</span>
			</div>
			<div class="lazylink-stat-foot">vs previous <?php echo (int) $days; ?> days &middot; <?php echo number_format( $prev_total ); ?></div>
		</div>

		<div class="lazylink-stat-tile">
			<div class="lazylink-stat-label">All-time clicks</div>
			<div class="lazylink-stat-figure"><?php echo number_format( $all_time ); ?></div>
			<div class="lazylink-stat-foot">across <?php echo esc_html( number_format_i18n( $link_count ) ); ?> links</div>
		</div>

		<div class="lazylink-stat-tile">
			<div class="lazylink-stat-label">Top performer</div>
			<div class="lazylink-stat-figure" style="font-size:19px;"><?php echo $top ? esc_html( $top[0]->name ) : '&mdash;'; ?></div>
			<div class="lazylink-stat-foot" style="color:var(--tx-accent);font-weight:600;">
				<?php echo number_format( $top_v ); ?> clicks &middot; <?php echo (int) $days; ?>d
			</div>
		</div>
	</div>

	<?php if ( $cur_total > 0 && $top ) : ?>
	<div class="lazylink-top">
		<div class="lazylink-top__title">Where the clicks went</div>
		<?php foreach ( $top as $i => $l ) :
			$v     = (int) $l->{$key};
			$bar   = (int) round( ( $v / $max_v ) * 100 );
			$share = $cur_total > 0 ? (int) round( ( $v / $cur_total ) * 100 ) : 0;
			?>
			<div class="lazylink-top__row">
				<span class="lazylink-top__rank"><?php echo (int) ( $i + 1 ); ?></span>
				<div class="lazylink-top__name"><?php echo esc_html( $l->name ); ?></div>
				<div class="lazylink-top__meter"><span style="width:<?php echo (int) $bar; ?>%"></span></div>
				<div class="lazylink-top__val"><?php echo number_format( $v ); ?></div>
				<div class="lazylink-top__share"><?php echo (int) $share; ?>%</div>
			</div>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>
	<?php
}

function lazylink_render_stats_tab() {
	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';

	$periods = lazylink_stats_period_options();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only period-switch view state, no state change.
	$days    = isset( $_GET['period'] ) ? absint( wp_unslash( $_GET['period'] ) ) : 30;
	if ( ! isset( $periods[ $days ] ) ) {
		$days = 30;
	}

	$has_links = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$links_table}" );
	if ( ! $has_links ) {
		echo '<p>No links to show stats for.</p>';
		return;
	}

	$state     = lazylink_get_list_state( 'total', 'DESC' );
	$result    = lazylink_query_links(
		array(
			'search'  => $state['search'],
			'orderby' => $state['orderby'],
			'order'   => $state['order'],
			'paged'   => $state['paged'],
		)
	);
	$links     = $result['items'];
	$base_args = lazylink_list_base_args( 'stats', $state, array( 'period' => $days, 'cat' => '' ) );

	lazylink_render_stats_overview( $days, array_merge( $base_args, array( 'paged' => $state['paged'] > 1 ? $state['paged'] : '' ) ) );

	lazylink_render_stats_export_card();

	?>
	<div class="lazylink-section-head">
		<h2>Per-link stats</h2>
		<span class="lazylink-count"><?php echo esc_html( number_format_i18n( $result['total'] ) ); ?> link<?php echo 1 === $result['total'] ? '' : 's'; ?><?php echo '' !== $state['search'] ? ' found' : ''; ?></span>
	</div>

	<form method="get" class="lazylink-toolbar">
		<input type="hidden" name="page" value="lazylink">
		<input type="hidden" name="tab" value="stats">
		<input type="hidden" name="period" value="<?php echo (int) $days; ?>">
		<input type="hidden" name="orderby" value="<?php echo esc_attr( $state['orderby'] ); ?>">
		<input type="hidden" name="order" value="<?php echo esc_attr( $state['order'] ); ?>">
		<?php lazylink_render_search_field( $state ); ?>
		<?php if ( '' !== $state['search'] || 'total' !== $state['orderby'] || 'DESC' !== $state['order'] ) : ?>
			<a href="<?php echo esc_url( lazylink_admin_list_url( array( 'tab' => 'stats', 'period' => $days ) ) ); ?>" class="lazylink-toolbar__clear">Clear filters</a>
		<?php endif; ?>
	</form>

	<?php if ( empty( $links ) ) : ?>
		<p>No links match your search.</p>
		<?php
		return;
	endif;
	?>

	<table class="wp-list-table widefat fixed striped lazylink-stats-table">
		<colgroup>
			<col style="width:38%">
			<col style="width:10%">
			<col style="width:10%">
			<col style="width:10%">
			<col style="width:12%">
			<col style="width:20%">
		</colgroup>
		<thead>
			<tr>
				<?php
				lazylink_sortable_th( 'Link', 'name', $state, $base_args );
				lazylink_sortable_th( '7d', 'last7', $state, $base_args, 'lazylink-col-num' );
				lazylink_sortable_th( '30d', 'last30', $state, $base_args, 'lazylink-col-num' );
				lazylink_sortable_th( '90d', 'last90', $state, $base_args, 'lazylink-col-num' );
				lazylink_sortable_th( 'Total', 'total', $state, $base_args, 'lazylink-col-num' );
				?>
				<th></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $links as $link ) :
				$detail_url = admin_url( 'admin.php?page=lazylink&tab=stats&link_id=' . $link->id );
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( $link->name ); ?></strong><br>
						<code class="lazylink-slug-muted"><?php echo esc_html( $link->slug ); ?></code>
					</td>
					<td class="lazylink-col-num"><?php echo esc_html( number_format_i18n( (int) $link->last7 ) ); ?></td>
					<td class="lazylink-col-num"><?php echo esc_html( number_format_i18n( (int) $link->last30 ) ); ?></td>
					<td class="lazylink-col-num"><?php echo esc_html( number_format_i18n( (int) $link->last90 ) ); ?></td>
					<td class="lazylink-col-num"><?php echo esc_html( number_format_i18n( (int) $link->total_clicks ) ); ?></td>
					<td class="lazylink-actions"><a href="<?php echo esc_url( $detail_url ); ?>" class="button button-small">Detail</a></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php lazylink_render_pagination( $result, $base_args ); ?>
	<p class="lazylink-table-footnote">
		"Total" is the lifetime counter and survives raw click-data pruning.
	</p>
	<?php
}

function lazylink_render_link_detail_tab() {
	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only link lookup, no state change.
	$link_id     = isset( $_GET['link_id'] ) ? absint( wp_unslash( $_GET['link_id'] ) ) : 0;
	$link        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$links_table} WHERE id = %d", $link_id ) );

	$back_url = admin_url( 'admin.php?page=lazylink&tab=stats' );

	if ( ! $link ) {
		echo '<p>Link not found.</p>';
		echo '<p><a href="' . esc_url( $back_url ) . '" class="button">&larr; Back to Stats</a></p>';
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only window-switch view state, no state change.
	$window = isset( $_GET['days'] ) ? max( 7, min( 365, absint( wp_unslash( $_GET['days'] ) ) ) ) : 90;
	$counts = lazylink_get_click_counts( $link->id, $link->total_clicks );
	$breakdown = lazylink_get_link_daily_breakdown( $link->id, $window );

	?>
	<p><a href="<?php echo esc_url( $back_url ); ?>">&larr; Back to Stats</a></p>
	<h2 style="margin-top:0;"><?php echo esc_html( $link->name ); ?>
		<code style="font-size:13px;font-weight:400;"><?php echo esc_html( $link->slug ); ?></code>
	</h2>

	<p>
		<strong>Total (all-time):</strong> <?php echo number_format( $counts['total'] ); ?>
		&nbsp;&middot;&nbsp;
		<strong>Last 7 days:</strong> <?php echo number_format( $counts['last7'] ); ?>
		&nbsp;&middot;&nbsp;
		<strong>Last 30 days:</strong> <?php echo number_format( $counts['last30'] ); ?>
	</p>

	<p>
		Window:
		<?php foreach ( array( 30, 90, 180, 365 ) as $d ) :
			$url = admin_url( 'admin.php?page=lazylink&tab=stats&link_id=' . $link->id . '&days=' . $d );
			?>
			<a href="<?php echo esc_url( $url ); ?>" class="button button-small <?php echo $window === $d ? 'button-primary' : ''; ?>">
				<?php echo (int) $d; ?>d
			</a>
		<?php endforeach; ?>
	</p>

	<table class="wp-list-table widefat fixed striped lazylink-detail-table">
		<thead>
			<tr><th>Date</th><th>Clicks</th></tr>
		</thead>
		<tbody>
			<?php foreach ( array_reverse( $breakdown, true ) as $date => $count ) : ?>
				<tr>
					<td><?php echo esc_html( $date ); ?></td>
					<td><?php echo $count > 0 ? (int) $count : '–'; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}
