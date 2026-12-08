<?php
defined( 'ABSPATH' ) || exit;
// This file is a template included into a method scope, not the global scope.
// Variables here are local to the method. The prefix rule does not apply.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="wrap cyclone-wrap">
	<h1>
	  <img src="<?php echo esc_url( CYCLONE_PLUGIN_URL . 'assets/logo.svg' ); ?>" alt="Cyclone Static" class="cyclone-logo" />
	  <span class="cyclone-version">v<?php echo esc_html( CYCLONE_VERSION ); ?></span>
	</h1>

	<?php
	$enabled     = Cyclone_Options::is_enabled();
	$stats       = Cyclone_Stats::get_stats();
	$htaccess_ok = Cyclone_Htaccess::block_exists();
	$pending     = Cyclone_Queue::count_pending();
	$failed      = Cyclone_Queue::count_failed();
	$log         = Cyclone_Stats::get_log( 15 );
	?>

	<!-- Status bar -->
	<div class="cyclone-statusbar <?php echo esc_attr( $enabled && $htaccess_ok ? 'cyclone-status-active' : ( $enabled ? 'cyclone-status-warn' : 'cyclone-status-off' ) ); ?>">
		<div class="cyclone-status-left">
			<span class="cyclone-status-dot"></span>
			<span>
				<?php if ( $enabled && $htaccess_ok ) : ?>
					<strong><?php esc_html_e( 'Static caching is active', 'cyclone-static' ); ?></strong> — <?php esc_html_e( 'pages are being served directly by Apache.', 'cyclone-static' ); ?>
				<?php elseif ( $enabled && ! $htaccess_ok ) : ?>
					<strong><?php esc_html_e( 'Enabled, but .htaccess rules are missing', 'cyclone-static' ); ?></strong> — <?php esc_html_e( 'pages are not yet being served statically.', 'cyclone-static' ); ?>
				<?php else : ?>
					<strong><?php esc_html_e( 'Static caching is paused', 'cyclone-static' ); ?></strong> — <?php esc_html_e( 'pages are served by WordPress normally.', 'cyclone-static' ); ?>
				<?php endif; ?>
			</span>
		</div>
		<div class="cyclone-status-right">
			<button id="cyclone-toggle" class="button <?php echo esc_attr( $enabled ? 'button-secondary' : 'button-primary' ); ?>">
				<?php echo $enabled ? esc_html__( 'Pause Caching', 'cyclone-static' ) : esc_html__( 'Enable Caching', 'cyclone-static' ); ?>
			</button>
		</div>
	</div>

	<!-- Stats cards -->
	<div class="cyclone-cards">
		<div class="cyclone-card">
			<div class="cyclone-card-number" id="stat-files"><?php echo esc_html( $stats['total_files'] ); ?></div>
			<div class="cyclone-card-label"><?php esc_html_e( 'Cached Items', 'cyclone-static' ); ?></div>
		</div>
		<?php
		$cache_bytes      = (int) $stats['total_bytes'];
		$disk             = Cyclone_Stats::get_disk_info();
		$warn_pct         = (int) Cyclone_Options::get( 'disk_warn_pct',     20 );
		$critical_pct     = (int) Cyclone_Options::get( 'disk_critical_pct', 10 );
		$size_class       = '';
		$size_hint        = '';
		if ( $disk['free_bytes'] !== null && $disk['total_bytes'] !== null && $disk['total_bytes'] > 0 ) {
			$pct_free = $disk['free_bytes'] / $disk['total_bytes'] * 100;
			if ( $pct_free <= $critical_pct ) {
				$size_class = ' cyclone-card-warn';
				$size_hint  = sprintf(
					/* translators: %s: percent free disk space */
					__( 'Only %s%% disk space free — critical!', 'cyclone-static' ),
					round( $pct_free, 1 )
				);
			} elseif ( $pct_free <= $warn_pct ) {
				$size_class = ' cyclone-card-caution';
				$size_hint  = sprintf(
					/* translators: %s: percent free disk space */
					__( '%s%% disk space free — running low', 'cyclone-static' ),
					round( $pct_free, 1 )
				);
			}
		}
		?>
		<div class="cyclone-card<?php echo esc_attr( $size_class ); ?>">
			<div class="cyclone-card-number" id="stat-size"><?php echo esc_html( Cyclone_Stats::format_bytes( $cache_bytes ) ); ?></div>
			<div class="cyclone-card-label"><?php esc_html_e( 'Cache Size', 'cyclone-static' ); ?></div>
			<?php if ( $size_hint ) : ?>
				<div class="cyclone-card-hint"><?php echo esc_html( $size_hint ); ?></div>
			<?php endif; ?>
		</div>
		<div class="cyclone-card">
			<div class="cyclone-card-number" id="stat-newest">
				<?php
				/* translators: %s: human-readable time difference, e.g. "5 minutes" */
				echo $stats['newest_mtime'] ? esc_html( sprintf( __( '%s ago', 'cyclone-static' ), human_time_diff( $stats['newest_mtime'] ) ) ) : '—';
				?>
			</div>
			<div class="cyclone-card-label"><?php esc_html_e( 'Last Generated', 'cyclone-static' ); ?></div>
		</div>
		<div class="cyclone-card <?php echo esc_attr( $pending > 0 ? 'cyclone-card-active' : '' ); ?>">
			<div class="cyclone-card-number" id="stat-queue"><?php echo esc_html( $pending ); ?></div>
			<div class="cyclone-card-label"><?php esc_html_e( 'Queue Depth', 'cyclone-static' ); ?></div>
		</div>
		<?php if ( $failed > 0 ) : ?>
		<div class="cyclone-card cyclone-card-warn">
			<div class="cyclone-card-number" id="stat-failed"><?php echo esc_html( $failed ); ?></div>
			<div class="cyclone-card-label"><?php esc_html_e( 'Failed Items', 'cyclone-static' ); ?></div>
		</div>
		<?php endif; ?>
	</div>

	<!-- Action buttons -->
	<div class="cyclone-actions">
		<button id="cyclone-generate-all" class="button button-primary cyclone-action-btn">
			&#8635; <?php esc_html_e( 'Generate All (Posts & Pages)', 'cyclone-static' ); ?>
		</button>
		<button id="cyclone-discover-sitemap" class="button button-primary cyclone-action-btn">
			&#128269; <?php esc_html_e( 'Discover from Sitemap', 'cyclone-static' ); ?>
		</button>
		<button id="cyclone-process-now" class="button cyclone-action-btn">
			&#9654; <?php esc_html_e( 'Process Queue Now', 'cyclone-static' ); ?>
		</button>
		<button id="cyclone-clear-all" class="button cyclone-action-btn cyclone-btn-danger">
			&#10005; <?php esc_html_e( 'Clear All Cache', 'cyclone-static' ); ?>
		</button>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=cyclone-static-pages' ) ); ?>" class="button cyclone-action-btn">
			&#9776; <?php esc_html_e( 'View Posts & Pages', 'cyclone-static' ); ?>
		</a>
	</div>

	<p class="description" style="margin-top:-10px;">
		<strong><?php esc_html_e( 'Generate All', 'cyclone-static' ); ?></strong> <?php esc_html_e( 'queues posts & pages from the WordPress database.', 'cyclone-static' ); ?>
		<strong><?php esc_html_e( 'Discover from Sitemap', 'cyclone-static' ); ?></strong> <?php esc_html_e( 'also finds pagination pages, tag archives, author pages, and anything else in your Yoast sitemap — recommended for the initial full-site generation.', 'cyclone-static' ); ?>
		<?php
		$batch     = (int) Cyclone_Options::get( 'cron_batch_size', 20 );
		$interval  = (int) Cyclone_Options::get( 'cron_interval', 30 );
		$per_min   = $interval > 0 ? round( $batch / ( $interval / 60 ), 0 ) : $batch;
		$post_cnt  = wp_count_posts( 'post' );
		$page_cnt  = wp_count_posts( 'page' );
		$total     = (int) $post_cnt->publish + (int) $page_cnt->publish + 1; // +1 for home page
		$hrs_est   = ( $per_min > 0 && $total > 0 ) ? round( $total / $per_min / 60, 1 ) : '?';
		echo wp_kses(
			sprintf(
				/* translators: 1: batch size, 2: interval seconds, 3: total post count, 4: hours estimate */
				__( 'At current settings (%1$d items every %2$ds), your %3$d posts and pages will take roughly <strong>%4$s hours</strong> for initial generation.', 'cyclone-static' ),
				$batch,
				$interval,
				$total,
				$hrs_est
			),
			[ 'strong' => [] ]
		);
		?>
		<?php esc_html_e( 'Increase', 'cyclone-static' ); ?> <em><?php esc_html_e( 'Batch Size', 'cyclone-static' ); ?></em> <?php esc_html_e( 'in Settings to speed this up.', 'cyclone-static' ); ?>
	</p>

	<div id="cyclone-feedback" class="cyclone-feedback" style="display:none;"></div>

	<!-- System info -->
	<div class="cyclone-section">
		<h2><?php esc_html_e( 'System Info', 'cyclone-static' ); ?></h2>
		<table class="widefat striped" style="max-width:600px;">
			<tbody>
				<tr>
					<td><strong><?php esc_html_e( 'Cache Directory', 'cyclone-static' ); ?></strong></td>
					<td><code><?php echo esc_html( Cyclone_Options::get_cache_dir() ); ?></code></td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( '.htaccess Rules', 'cyclone-static' ); ?></strong></td>
					<td>
						<?php if ( $htaccess_ok ) : ?>
							<span style="color:#46b450;">&#10003; <?php esc_html_e( 'Installed', 'cyclone-static' ); ?></span>
						<?php else : ?>
							<span style="color:#dc3232;">&#10007; <?php esc_html_e( 'Not found', 'cyclone-static' ); ?></span>
							— <a href="<?php echo esc_url( admin_url( 'admin.php?page=cyclone-static&action=reinstall_htaccess&_wpnonce=' . wp_create_nonce( 'cyclone_reinstall_htaccess' ) ) ); ?>"><?php esc_html_e( 'Install now', 'cyclone-static' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'W3 Total Cache', 'cyclone-static' ); ?></strong></td>
					<td>
						<?php echo function_exists( 'w3tc_flush_url' ) ? '<span style="color:#46b450;">&#10003; ' . esc_html__( 'Detected (CDN purge via W3TC)', 'cyclone-static' ) . '</span>' : '<span style="color:#888;">' . esc_html__( 'Not detected', 'cyclone-static' ) . '</span>'; ?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'CDN Provider', 'cyclone-static' ); ?></strong></td>
					<td>
						<?php
						if ( function_exists( 'w3tc_flush_url' ) ) {
							echo '<span style="color:#46b450;">&#10003; ' . esc_html__( 'W3 Total Cache (active, takes priority)', 'cyclone-static' ) . '</span>';
						} else {
							$provider = Cyclone_Options::get( 'cdn_provider', 'none' );
							$labels   = [ 'none' => __( 'None configured', 'cyclone-static' ), 'bunny' => 'Bunny.net', 'cloudflare' => 'Cloudflare', 'keycdn' => 'KeyCDN' ];
							$label    = $labels[ $provider ] ?? $provider;
							echo $provider !== 'none'
								? '<span style="color:#46b450;">&#10003; ' . esc_html( $label ) . '</span>'
								: '<span style="color:#888;">' . esc_html( $label ) . '</span>';
						}
						?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'Cron Schedule', 'cyclone-static' ); ?></strong></td>
					<td>
						<?php
						$next = wp_next_scheduled( Cyclone_Cron::QUEUE_HOOK );
						if ( $next ) {
							if ( $next > time() ) {
								/* translators: %s: human-readable time until next cron run */
								echo esc_html( sprintf( __( 'Next run in %s', 'cyclone-static' ), human_time_diff( $next ) ) );
							} else {
								echo esc_html( __( 'Overdue — WordPress will run it shortly', 'cyclone-static' ) );
							}
						} else {
							echo '<span style="color:#dc3232;">' . esc_html__( 'Not scheduled — try deactivating and reactivating the plugin.', 'cyclone-static' ) . '</span>';
						}
						?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'PHP Version', 'cyclone-static' ); ?></strong></td>
					<td><?php echo esc_html( PHP_VERSION ); ?></td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'Gzip Compression', 'cyclone-static' ); ?></strong></td>
					<td>
						<?php
						$gz_available = function_exists( 'gzencode' );
						if ( $gz_available ) {
							$cache_dir = Cyclone_Options::get_cache_dir();
							$gz_files  = $cache_dir && is_dir( $cache_dir )
								? (bool) glob( $cache_dir . '/**/*.gz', GLOB_NOSORT )
								: false;
							echo '<span style="color:#46b450;">&#9632;</span> ';
							echo esc_html__( 'Available (PHP zlib)', 'cyclone-static' );
							echo ' &mdash; ';
							echo $gz_files
								? '<span style="color:#46b450;">' . esc_html__( 'Active (cached .gz files found)', 'cyclone-static' ) . '</span>'
								: '<span style="color:#888;">' . esc_html__( 'Inactive (no cached files yet)', 'cyclone-static' ) . '</span>';
						} else {
							echo '<span style="color:#dc3232;">&#9632;</span> ';
							echo esc_html__( 'Unavailable — enable the PHP zlib extension', 'cyclone-static' );
						}
						?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'Brotli Compression', 'cyclone-static' ); ?></strong></td>
					<td>
						<?php
						$br_available = function_exists( 'brotli_compress' );
						if ( $br_available ) {
							$cache_dir = Cyclone_Options::get_cache_dir();
							$br_files  = $cache_dir && is_dir( $cache_dir )
								? (bool) glob( $cache_dir . '/**/*.br', GLOB_NOSORT )
								: false;
							echo '<span style="color:#46b450;">&#9632;</span> ';
							echo esc_html__( 'Available (php-brotli)', 'cyclone-static' );
							echo ' &mdash; ';
							echo $br_files
								? '<span style="color:#46b450;">' . esc_html__( 'Active (cached .br files found)', 'cyclone-static' ) . '</span>'
								: '<span style="color:#888;">' . esc_html__( 'Inactive (no cached files yet)', 'cyclone-static' ) . '</span>';
						} else {
							echo '<span style="color:#f0ad4e;">&#9632;</span> ';
							echo wp_kses(
								__( 'Pre-compression not available (PHP <code>brotli_compress</code> extension not installed). To enable: on cPanel/EasyApache use WHM &rarr; EasyApache 4 &rarr; PHP Extensions; otherwise <code>pecl install brotli</code>. Note: if Apache <code>mod_brotli</code> is active, Brotli is still being delivered dynamically &mdash; pre-compression just avoids repeating that work on every request.', 'cyclone-static' ),
								[ 'code' => [] ]
							);
						}
						?>
					</td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'Disk Space', 'cyclone-static' ); ?></strong></td>
					<td>
						<?php
						$disk = Cyclone_Stats::get_disk_info();
						if ( $disk['free_bytes'] !== null && $disk['total_bytes'] !== null ) {
							$pct_free  = round( $disk['free_bytes'] / $disk['total_bytes'] * 100, 1 );
							$_warn     = (int) Cyclone_Options::get( 'disk_warn_pct',     20 );
							$_crit     = (int) Cyclone_Options::get( 'disk_critical_pct', 10 );
							$color     = $pct_free <= $_crit ? '#dc3232' : ( $pct_free <= $_warn ? '#f0ad4e' : '#46b450' );
							echo '<span style="color:' . esc_attr( $color ) . ';">&#9632;</span> '
								. sprintf(
									/* translators: 1: free disk space, 2: total disk space, 3: percent free */
									esc_html__( '%1$s free of %2$s total (%3$s%% free)', 'cyclone-static' ),
									esc_html( Cyclone_Stats::format_bytes( $disk['free_bytes'] ) ),
									esc_html( Cyclone_Stats::format_bytes( $disk['total_bytes'] ) ),
									esc_html( (string) $pct_free )
								);
						} else {
							echo '<span style="color:#888;">' . esc_html__( 'Unavailable', 'cyclone-static' ) . '</span>';
						}
						?>
					</td>
				</tr>
			</tbody>
		</table>
	</div>

	<!-- Activity log -->
	<?php if ( ! empty( $log ) ) : ?>
	<div class="cyclone-section">
		<h2><?php esc_html_e( 'Recent Activity', 'cyclone-static' ); ?> <small style="font-weight:normal;font-size:13px;"><?php
	/* translators: %d: number of log entries shown */
	echo esc_html( sprintf( __( '(last %d entries)', 'cyclone-static' ), count( $log ) ) ); ?></small></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th style="width:160px;"><?php esc_html_e( 'Time', 'cyclone-static' ); ?></th>
					<th style="width:70px;"><?php esc_html_e( 'Status', 'cyclone-static' ); ?></th>
					<th><?php esc_html_e( 'URL', 'cyclone-static' ); ?></th>
					<th><?php esc_html_e( 'Message', 'cyclone-static' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $log as $entry ) : ?>
				<tr>
					<td><?php echo esc_html( gmdate( 'M j H:i:s', $entry['time'] ) ); ?></td>
					<td>
						<?php if ( $entry['success'] ) : ?>
							<span style="color:#46b450;">&#10003; <?php esc_html_e( 'OK', 'cyclone-static' ); ?></span>
						<?php else : ?>
							<span style="color:#dc3232;">&#10007; <?php esc_html_e( 'Fail', 'cyclone-static' ); ?></span>
						<?php endif; ?>
					</td>
					<td><code style="word-break:break-all;"><?php echo esc_html( wp_parse_url( $entry['url'], PHP_URL_PATH ) ?: $entry['url'] ); ?></code></td>
					<td><?php echo esc_html( $entry['message'] ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>

	<!-- Failed queue items -->
	<?php $failed_items = Cyclone_Queue::get_failed( 10 ); ?>
	<?php if ( ! empty( $failed_items ) ) : ?>
	<div class="cyclone-section">
		<h2 style="color:#b32d2e;"><?php esc_html_e( 'Failed Queue Items', 'cyclone-static' ); ?></h2>
		<p><?php esc_html_e( 'These URLs failed to generate after 3 attempts. Fix the underlying issue and use &quot;Generate All&quot; or the Pages list to retry.', 'cyclone-static' ); ?></p>
		<table class="widefat striped">
			<thead>
				<tr><th><?php esc_html_e( 'URL', 'cyclone-static' ); ?></th><th><?php esc_html_e( 'Attempts', 'cyclone-static' ); ?></th><th><?php esc_html_e( 'Last Error', 'cyclone-static' ); ?></th></tr>
			</thead>
			<tbody>
				<?php foreach ( $failed_items as $item ) : ?>
				<tr>
					<td><code><?php echo esc_html( $item['url'] ); ?></code></td>
					<td><?php echo esc_html( $item['attempts'] ); ?></td>
					<td><?php echo esc_html( $item['last_error'] ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>

</div><!-- .cyclone-wrap -->
