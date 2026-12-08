<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap of4301-wrap">
	<?php require __DIR__ . '/partials/header.php'; ?>

	<div class="of4301-stats-grid">
		<div class="of4301-stat-card of4301-stat-card--blue">
			<div class="of4301-stat-icon"><?php OF4301_Icons::render( 'logs', 28 ); ?></div>
			<div class="of4301-stat-body">
				<div class="of4301-stat-value"><?php echo number_format_i18n( $stats['total'] ); ?></div>
				<div class="of4301-stat-label"><?php esc_html_e( 'Total 404 Hits', 'onlinefotka-404-to-301-redirect' ); ?></div>
			</div>
		</div>
		<div class="of4301-stat-card of4301-stat-card--green">
			<div class="of4301-stat-icon"><?php OF4301_Icons::render( 'chart', 28 ); ?></div>
			<div class="of4301-stat-body">
				<div class="of4301-stat-value"><?php echo number_format_i18n( $stats['today'] ); ?></div>
				<div class="of4301-stat-label"><?php esc_html_e( 'Today', 'onlinefotka-404-to-301-redirect' ); ?></div>
			</div>
		</div>
		<div class="of4301-stat-card of4301-stat-card--orange">
			<div class="of4301-stat-icon"><?php OF4301_Icons::render( 'chart', 28 ); ?></div>
			<div class="of4301-stat-body">
				<div class="of4301-stat-value"><?php echo number_format_i18n( $stats['this_week'] ); ?></div>
				<div class="of4301-stat-label"><?php esc_html_e( 'Last 7 Days', 'onlinefotka-404-to-301-redirect' ); ?></div>
			</div>
		</div>
		<div class="of4301-stat-card of4301-stat-card--purple">
			<div class="of4301-stat-icon"><?php OF4301_Icons::render( 'redirects', 28 ); ?></div>
			<div class="of4301-stat-body">
				<div class="of4301-stat-value"><?php echo number_format_i18n( count( OF4301_Redirects::get_all() ) ); ?></div>
				<div class="of4301-stat-label"><?php esc_html_e( 'Redirect Rules', 'onlinefotka-404-to-301-redirect' ); ?></div>
			</div>
		</div>
	</div>

	<div class="of4301-row">
		<div class="of4301-card" style="flex:2;">
			<div class="of4301-card-header">
				<h3><?php esc_html_e( '404 Errors — Last 30 Days', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			</div>
			<div class="of4301-card-body--padded">
				<canvas id="of4301-chart" height="220"></canvas>
			</div>
		</div>
		<div class="of4301-card" style="flex:1;">
			<div class="of4301-card-header">
				<h3><?php esc_html_e( 'Top Referrers', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			</div>
			<div class="of4301-card-body--padded">
				<?php if ( $stats['top_referrers'] ) : ?>
					<ul class="of4301-simple-list">
						<?php foreach ( $stats['top_referrers'] as $ref ) : ?>
							<li>
								<span class="of4301-list-url" title="<?php echo esc_attr( $ref['referrer'] ); ?>">
									<?php echo esc_html( $ref['referrer'] ?: __( '(direct)', 'onlinefotka-404-to-301-redirect' ) ); ?>
								</span>
								<span class="of4301-list-count"><?php echo number_format_i18n( $ref['cnt'] ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="of4301-empty"><?php esc_html_e( 'No referrer data yet.', 'onlinefotka-404-to-301-redirect' ); ?></p>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<div class="of4301-card">
		<div class="of4301-card-header">
			<h3><?php esc_html_e( 'Top 10 Most-Missed URLs', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=of4301-logs' ) ); ?>" class="of4301-link">
				<?php esc_html_e( 'View all logs →', 'onlinefotka-404-to-301-redirect' ); ?>
			</a>
		</div>
		<?php if ( $stats['top_urls'] ) : ?>
			<div class="of4301-table-wrap">
				<table class="of4301-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'URL', 'onlinefotka-404-to-301-redirect' ); ?></th>
							<th style="width:80px;text-align:right;"><?php esc_html_e( 'Hits', 'onlinefotka-404-to-301-redirect' ); ?></th>
							<th style="width:140px;"></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $stats['top_urls'] as $row ) : ?>
							<tr>
								<td class="of4301-url-cell"><code><?php echo esc_html( $row['url'] ); ?></code></td>
								<td style="text-align:right;font-weight:700;"><?php echo number_format_i18n( $row['hits'] ); ?></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=of4301-redirects&prefill=' . urlencode( $row['url'] ) ) ); ?>"
									   class="of4301-btn of4301-btn--secondary of4301-btn--sm">
										<?php OF4301_Icons::render( 'plus', 13 ); ?>
										<?php esc_html_e( 'Add Redirect', 'onlinefotka-404-to-301-redirect' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<div class="of4301-empty-state">
				<div class="of4301-empty-state-icon"><?php OF4301_Icons::render( 'logs', 40 ); ?></div>
				<p><?php esc_html_e( 'No 404 errors logged yet.', 'onlinefotka-404-to-301-redirect' ); ?></p>
				<p class="of4301-empty-state-sub"><?php esc_html_e( 'Logging is active — errors will appear here when they occur.', 'onlinefotka-404-to-301-redirect' ); ?></p>
			</div>
		<?php endif; ?>
	</div>
</div>

<?php
wp_add_inline_script(
	'of4301-chartjs',
	'document.addEventListener("DOMContentLoaded",function(){' .
	'var d=' . wp_json_encode( $stats['chart'] ) . ';' .
	'if(!d.length||!window.Chart)return;' .
	'new Chart(document.getElementById("of4301-chart").getContext("2d"),{' .
	'type:"bar",' .
	'data:{labels:d.map(function(r){return r.day;}),datasets:[{' .
	'label:' . wp_json_encode( __( '404 Errors', 'onlinefotka-404-to-301-redirect' ) ) . ',' .
	'data:d.map(function(r){return parseInt(r.hits);}),backgroundColor:"rgba(30,64,175,.7)",borderRadius:4,borderSkipped:false}]},' .
	'options:{responsive:true,plugins:{legend:{display:false}},scales:{x:{grid:{display:false}},y:{beginAtZero:true,ticks:{precision:0}}}}' .
	'});});'
);
?>
