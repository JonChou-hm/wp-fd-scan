<?php
/**
 * Dashboard.
 *
 * Server-rendered from one cached API read. No island here on purpose: this
 * screen is looked at, not interacted with, and it should paint instantly.
 *
 * The five-pillar scorecard is the thing to notice. Every competitor shows one
 * "Content Score" — a number that tells you nothing about what to fix first
 * and hides the case where a page is technically perfect and completely
 * invisible to an answer engine.
 *
 * @var SMSEO_Plugin $plugin
 * @var array        $quota
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

// "Finish setup": connect Google and Bing without hunting through Settings.
$setup       = SMSEO_Admin::setup_state();
$gsc_ready   = $setup['gsc_ready'];
$gsc_done    = $setup['gsc_done'];
$bing_done   = $setup['bing_done'];
$bing_oauth  = $setup['bing_oauth'];
$push_done   = $setup['push_done'];
$needs_setup = $setup['needs_setup'];

if ( ! SMSEO_License::is_connected() ) {
	smseo_connect_notice( __( 'The service crawls and analyses the site: the score, the problems found, your Google Search numbers and the task list come from it.', 'studiometa-seo-audit-fix' ) );
	if ( $needs_setup ) {
		include __DIR__ . '/partials/setup-card.php';
	}
	include __DIR__ . '/partials/recent-changes.php';
	return;
}

$latest = $plugin->api->get( '/plugin/audit/latest' );
$audit  = $latest['ok'] && ! empty( $latest['data']['audit'] ) ? $latest['data']['audit'] : null;
$trend  = $latest['ok'] ? (array) ( $latest['data']['trend'] ?? array() ) : array();
$counts = $latest['ok'] ? (array) ( $latest['data']['issue_counts'] ?? array() ) : array();
$search  = $latest['ok'] ? (array) ( $latest['data']['search'] ?? array() ) : array();
$pending = $latest['ok'] ? ( $latest['data']['audit_pending'] ?? null ) : null;
$results = $latest['ok'] ? (array) ( $latest['data']['results'] ?? array() ) : array();
$ap_now  = $latest['ok'] ? ( $latest['data']['autopilot'] ?? null ) : null;

if ( $needs_setup ) {
	include __DIR__ . '/partials/setup-card.php';
}

if ( ! $audit ) {
	echo smseo_empty_state( // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside the helper.
		__( 'No audit yet', 'studiometa-seo-audit-fix' ),
		__( 'Run your first audit to see where this site stands. It crawls your published pages, scores them, and writes the fixes for the problems it finds.', 'studiometa-seo-audit-fix' ),
		__( 'Run the first audit', 'studiometa-seo-audit-fix' ),
		'#smseo-run'
	);
	include __DIR__ . '/partials/recent-changes.php';
	return;
}

$pillars = smseo_pillar_labels();

// The fixes and links written for the customer, waiting for a yes, counted
// the way their screens list them: only cards that can be applied from here.
// Counting every proposed draft said "3 ready" over a queue whose only cards
// were heading changes a page builder owns.
$waiting       = SMSEO_Tasks::waiting();
$waiting_count = $waiting['fixes'] + $waiting['links'];

// The first few tasks, with who does each: the answer to "what now?".
$task_list = SMSEO_Tasks::fetch( $waiting );
$next      = is_wp_error( $task_list ) ? array() : array_slice(
	array_values(
		array_filter(
			$task_list['tasks'],
			static function ( $x ) {
				return 'open' === $x['status'];
			}
		)
	),
	0,
	4
);
$task_open = is_wp_error( $task_list ) ? 0 : (int) ( $task_list['summary']['plugin'] + $task_list['summary']['you'] + $task_list['summary']['outside'] );
$owner_tag = array(
	'plugin'  => __( 'The plugin does it', 'studiometa-seo-audit-fix' ),
	'you'     => __( 'You do it', 'studiometa-seo-audit-fix' ),
	'outside' => __( 'Outside the site', 'studiometa-seo-audit-fix' ),
);
?>

<div class="smseo-grid smseo-grid-dashboard">

	<?php // The guided run is the way through everything below; say so first. ?>
	<section class="smseo-card smseo-card-wide smseo-improve-cta">
		<div>
			<h2><?php esc_html_e( 'Improve your site, step by step', 'studiometa-seo-audit-fix' ); ?></h2>
			<p class="smseo-muted">
				<?php esc_html_e( 'One run checks the site, finds the searches you should win, outlines what a complete page for each search covers, writes what your site is missing, and waits for you to submit.', 'studiometa-seo-audit-fix' ); ?>
			</p>
		</div>
		<a class="smseo-btn smseo-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=improve' ) ); ?>">
			<?php esc_html_e( 'Open Improve', 'studiometa-seo-audit-fix' ); ?>
		</a>
	</section>

	<section class="smseo-card smseo-card-score">
		<div class="smseo-card-head">
			<h2><?php esc_html_e( 'Site score', 'studiometa-seo-audit-fix' ); ?></h2>
			<span class="smseo-muted">
				<?php
				printf(
					/* translators: %s: human-readable time difference, e.g. "2 hours" */
					esc_html__( 'Updated %s ago', 'studiometa-seo-audit-fix' ),
					esc_html( human_time_diff( strtotime( $audit['finished_at'] ?? $audit['started_at'] ) ) )
				);
				?>
			</span>
		</div>

		<?php if ( $pending ) : ?>
			<p class="smseo-muted smseo-small smseo-score-pending">
				<?php esc_html_e( 'The site is being checked again; the score updates when it finishes.', 'studiometa-seo-audit-fix' ); ?>
			</p>
		<?php endif; ?>

		<div class="smseo-score-row">
			<?php echo smseo_score_dial( (int) $audit['score_overall'], '', 132 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>

			<ul class="smseo-pillars">
				<?php foreach ( $pillars as $key => $label ) : ?>
					<?php
					$value = isset( $audit[ 'score_' . $key ] ) ? (int) $audit[ 'score_' . $key ] : null;
					// The multilingual pillar is weighted to zero on a
					// single-language site, so showing a score for it would
					// be reporting on a problem the customer does not have.
					// It is still stored there (95 on studiometa.io), so the
					// weight decides, not whether a value exists.
					$weights = (array) ( $audit['weights'] ?? array() );
					if ( null === $value || ( isset( $weights[ $key ] ) && 0.0 === (float) $weights[ $key ] ) ) {
						continue;
					}
					?>
					<li class="smseo-pillar smseo-pillar-<?php echo esc_attr( smseo_score_band( $value ) ); ?>">
						<span class="smseo-pillar-label"><?php echo esc_html( $label ); ?></span>
						<span class="smseo-pillar-bar" aria-hidden="true">
							<span style="width:<?php echo (int) $value; ?>%"></span>
						</span>
						<span class="smseo-pillar-value"><?php echo (int) $value; ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</section>

	<section class="smseo-card">
		<div class="smseo-card-head">
			<h2><?php esc_html_e( 'What needs attention', 'studiometa-seo-audit-fix' ); ?></h2>
			<a class="smseo-link" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=audit' ) ); ?>">
				<?php esc_html_e( 'See all', 'studiometa-seo-audit-fix' ); ?>
			</a>
		</div>

		<ul class="smseo-severity-list">
			<?php
			$severities = array(
				'critical' => __( 'Critical', 'studiometa-seo-audit-fix' ),
				'high'     => __( 'High', 'studiometa-seo-audit-fix' ),
				'medium'   => __( 'Medium', 'studiometa-seo-audit-fix' ),
				'low'      => __( 'Low', 'studiometa-seo-audit-fix' ),
			);
			foreach ( $severities as $key => $label ) :
				$n = isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;
				?>
				<li class="smseo-severity smseo-severity-<?php echo esc_attr( $key ); ?><?php echo 0 === $n ? ' is-zero' : ''; ?>">
					<span class="smseo-severity-count"><?php echo (int) $n; ?></span>
					<span class="smseo-severity-label"><?php echo esc_html( $label ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="smseo-card-foot">
			<?php if ( $waiting_count > 0 ) : ?>
				<a class="smseo-btn smseo-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=fixes' ) ); ?>">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of suggested changes waiting for approval */
							_n( '%d change ready for your approval', '%d changes ready for your approval', $waiting_count, 'studiometa-seo-audit-fix' ),
							$waiting_count
						)
					);
					?>
				</a>
			<?php else : ?>
				<?php // Most findings are not the plugin's to write; Tasks says whose each one is. ?>
				<a class="smseo-btn smseo-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=tasks' ) ); ?>">
					<?php esc_html_e( 'See who does what', 'studiometa-seo-audit-fix' ); ?>
				</a>
			<?php endif; ?>
		</p>
	</section>

	<?php if ( $next ) : ?>
		<section class="smseo-card smseo-card-wide smseo-next-card">
			<div class="smseo-card-head">
				<h2><?php esc_html_e( 'What to do next', 'studiometa-seo-audit-fix' ); ?></h2>
				<a class="smseo-link" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=tasks' ) ); ?>">
					<?php
					printf(
						/* translators: %s: number of open tasks */
						esc_html__( 'All tasks (%s)', 'studiometa-seo-audit-fix' ),
						esc_html( number_format_i18n( $task_open ) )
					);
					?>
				</a>
			</div>
			<ul class="smseo-next-list">
				<?php foreach ( $next as $task ) : ?>
					<li class="is-<?php echo esc_attr( $task['owner'] ); ?>">
						<span class="smseo-tag<?php echo ! empty( $task['ready'] ) ? ' smseo-tag-ready' : ''; ?>">
							<?php echo esc_html( ! empty( $task['ready'] ) ? __( 'Waiting for your OK', 'studiometa-seo-audit-fix' ) : $owner_tag[ $task['owner'] ] ); ?>
						</span>
						<span class="smseo-next-title" dir="auto"><?php echo esc_html( $task['title'] ); ?></span>
						<?php if ( ! empty( $task['count_label'] ) ) : ?>
							<span class="smseo-muted smseo-small"><?php echo esc_html( $task['count_label'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $task['action_url'] ) ) : ?>
							<a class="smseo-link" href="<?php echo esc_url( $task['action_url'] ); ?>"<?php echo ! empty( $task['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
								<?php echo esc_html( $task['action_label'] ); ?>
							</a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $ap_now ) : ?>
				<p class="smseo-card-foot smseo-muted smseo-small">
					<?php echo esc_html( SMSEO_Autopilot::summary_line( $ap_now ) ); ?>
					<a class="smseo-link" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=settings#smseo-autopilot' ) ); ?>"><?php esc_html_e( 'Autopilot settings', 'studiometa-seo-audit-fix' ); ?></a>
				</p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php
	/*
	 * Google's own numbers. The score above is this plugin's measure; what a
	 * customer asks about is Google, and the two can move apart (studiometa.io:
	 * impressions doubled in a month while the score stood at 84).
	 */
	$search_on = ! empty( $search['connected'] );
	$search_at = $search_on && ! empty( $search['through'] ) ? (string) $search['through'] : '';
	$close     = $search_at ? (array) ( $search['close'] ?? array() ) : array();
	?>
	<section class="smseo-card smseo-card-wide smseo-search-card">
		<div class="smseo-card-head">
			<h2>
				<?php
				printf(
					/* translators: %s: number of days, e.g. 28 */
					esc_html__( 'Google Search, last %s days', 'studiometa-seo-audit-fix' ),
					esc_html( number_format_i18n( (int) ( $search['days'] ?? 28 ) ) )
				);
				?>
			</h2>
			<?php if ( $search_at ) : ?>
				<span class="smseo-muted">
					<?php
					printf(
						/* translators: %s: date of the last day Search Console has data for */
						esc_html__( 'Through %s', 'studiometa-seo-audit-fix' ),
						esc_html( date_i18n( get_option( 'date_format' ), strtotime( $search_at ) ) )
					);
					?>
				</span>
			<?php endif; ?>
		</div>

		<?php if ( ! $search_on ) : ?>
			<p class="smseo-muted">
				<?php esc_html_e( 'Connect Search Console to see here how many people find this site on Google, and the searches it is close to winning.', 'studiometa-seo-audit-fix' ); ?>
			</p>
			<p class="smseo-card-foot">
				<a class="smseo-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=settings' ) ); ?>">
					<?php esc_html_e( 'Connect Search Console', 'studiometa-seo-audit-fix' ); ?>
				</a>
			</p>
		<?php elseif ( ! $search_at ) : ?>
			<p class="smseo-muted">
				<?php esc_html_e( 'Search Console is connected. The first numbers arrive after its next sync.', 'studiometa-seo-audit-fix' ); ?>
			</p>
		<?php else : ?>
			<?php
			$stats = array(
				array( __( 'Clicks', 'studiometa-seo-audit-fix' ), (int) $search['clicks'], (int) $search['clicks_prev'], 0 ),
				array( __( 'Times shown', 'studiometa-seo-audit-fix' ), (int) $search['impressions'], (int) $search['impressions_prev'], 0 ),
				array( __( 'Average position', 'studiometa-seo-audit-fix' ), $search['position'], $search['position_prev'], 1 ),
			);
			?>
			<ul class="smseo-search-stats">
				<?php foreach ( $stats as $i => $stat ) : ?>
					<?php
					list( $stat_label, $stat_now, $stat_prev, $stat_dec ) = $stat;
					$stat_now_txt  = null === $stat_now ? '–' : number_format_i18n( (float) $stat_now, $stat_dec );
					$stat_prev_txt = null === $stat_prev ? '' : number_format_i18n( (float) $stat_prev, $stat_dec );
					?>
					<li class="smseo-search-stat">
						<span class="smseo-search-stat-label"><?php echo esc_html( $stat_label ); ?></span>
						<span class="smseo-search-stat-value"><?php echo esc_html( $stat_now_txt ); ?></span>
						<span class="smseo-muted smseo-small">
							<?php
							if ( '' !== $stat_prev_txt ) {
								printf(
									/* translators: %s: the same number for the 28 days before */
									esc_html__( 'was %s', 'studiometa-seo-audit-fix' ),
									esc_html( $stat_prev_txt )
								);
							}
							if ( 2 === $i ) {
								echo ' · ' . esc_html__( 'lower is better', 'studiometa-seo-audit-fix' );
							}
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>

			<?php if ( $close ) : ?>
				<h3 class="smseo-search-close-title"><?php esc_html_e( 'Searches you are close to winning', 'studiometa-seo-audit-fix' ); ?></h3>
				<ul class="smseo-search-close">
					<?php foreach ( $close as $row ) : ?>
						<?php $row_path = ! empty( $row['url'] ) ? (string) wp_parse_url( (string) $row['url'], PHP_URL_PATH ) : ''; ?>
						<li>
							<bdi class="smseo-search-query"><?php echo esc_html( (string) $row['query'] ); ?></bdi>
							<span class="smseo-muted smseo-small">
								<?php
								printf(
									/* translators: 1: average position on Google, 2: how many times it was shown */
									esc_html__( 'position %1$s, shown %2$s times', 'studiometa-seo-audit-fix' ),
									esc_html( number_format_i18n( (float) $row['position'], 1 ) ),
									esc_html( number_format_i18n( (int) $row['impressions'] ) )
								);
								?>
							</span>
							<?php if ( $row_path ) : ?>
								<bdi dir="ltr" class="smseo-search-path"><?php echo esc_html( urldecode( $row_path ) ); ?></bdi>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="smseo-card-foot">
					<span class="smseo-muted smseo-small">
						<?php esc_html_e( 'Improve takes these from Search Console, outlines what a complete page for the search covers, and writes what your page is missing.', 'studiometa-seo-audit-fix' ); ?>
					</span>
					<a class="smseo-link" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=improve' ) ); ?>">
						<?php esc_html_e( 'Open Improve', 'studiometa-seo-audit-fix' ); ?>
					</a>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<?php
	/*
	 * Did the changes help. Judged three weeks on by how often the page was
	 * shown (against the rest of the site) and its position on the same
	 * searches, which move on a small site long before clicks do.
	 */
	$res_counts = (array) ( $results['counts'] ?? array() );
	$res_recent = (array) ( $results['recent'] ?? array() );
	$res_total  = array_sum( array_map( 'intval', $res_counts ) );
	$res_labels = array(
		'improved'     => array( __( 'Helped', 'studiometa-seo-audit-fix' ), 'good' ),
		'flat'         => array( __( 'No clear effect', 'studiometa-seo-audit-fix' ), 'muted' ),
		'regressed'    => array( __( 'Hurt', 'studiometa-seo-audit-fix' ), 'bad' ),
		'inconclusive' => array( __( 'Too little traffic to tell', 'studiometa-seo-audit-fix' ), 'muted' ),
		'measuring'    => array( __( 'Being measured', 'studiometa-seo-audit-fix' ), 'muted' ),
	);
	?>
	<?php if ( $res_total > 0 ) : ?>
		<section class="smseo-card smseo-card-wide smseo-results-card">
			<div class="smseo-card-head">
				<h2><?php esc_html_e( 'Did the changes help?', 'studiometa-seo-audit-fix' ); ?></h2>
				<span class="smseo-muted smseo-small"><?php esc_html_e( 'Last 90 days', 'studiometa-seo-audit-fix' ); ?></span>
			</div>
			<ul class="smseo-result-counts">
				<?php foreach ( $res_labels as $key => $label ) : ?>
					<?php if ( ! empty( $res_counts[ $key ] ) ) : ?>
						<li class="is-<?php echo esc_attr( $label[1] ); ?>">
							<span class="smseo-result-count"><?php echo esc_html( number_format_i18n( (int) $res_counts[ $key ] ) ); ?></span>
							<span class="smseo-result-label"><?php echo esc_html( $label[0] ); ?></span>
						</li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
			<?php if ( $res_recent ) : ?>
				<ul class="smseo-result-rows">
					<?php foreach ( $res_recent as $r ) : ?>
						<?php $r_label = $res_labels[ $r['outcome'] ] ?? array( $r['outcome'], 'muted' ); ?>
						<li>
							<span class="smseo-tag smseo-result-tag is-<?php echo esc_attr( $r_label[1] ); ?>"><?php echo esc_html( $r_label[0] ); ?></span>
							<bdi dir="ltr" class="smseo-search-path"><?php echo esc_html( urldecode( (string) wp_parse_url( (string) $r['url'], PHP_URL_PATH ) ) ); ?></bdi>
							<span class="smseo-muted smseo-small">
								<?php
								echo esc_html(
									SMSEO_Report::field_label( $r['field'] ) . ' · ' . sprintf(
										/* translators: 1: times shown before, 2: after, 3: position before, 4: after */
										__( 'shown %1$s → %2$s times · position %3$s → %4$s', 'studiometa-seo-audit-fix' ),
										number_format_i18n( (int) $r['impressions_before'] ),
										number_format_i18n( (int) $r['impressions_after'] ),
										isset( $r['position_before'] ) ? number_format_i18n( (float) $r['position_before'], 1 ) : '–',
										isset( $r['position_after'] ) ? number_format_i18n( (float) $r['position_after'], 1 ) : '–'
									)
								);
								?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p class="smseo-muted smseo-small smseo-card-foot">
				<?php esc_html_e( 'Three weeks after a change: how often the page was shown, against the rest of the site, and its position on the same searches.', 'studiometa-seo-audit-fix' ); ?>
			</p>
		</section>
	<?php endif; ?>

	<section class="smseo-card smseo-card-wide">
		<div class="smseo-card-head">
			<h2><?php esc_html_e( 'Score over time', 'studiometa-seo-audit-fix' ); ?></h2>
		</div>

		<?php if ( count( $trend ) < 2 ) : ?>
			<p class="smseo-muted">
				<?php esc_html_e( 'The trend appears after your second audit.', 'studiometa-seo-audit-fix' ); ?>
			</p>
		<?php else : ?>
			<?php
			/*
			 * A hand-drawn sparkline rather than a chart library. It is two
			 * dozen lines of SVG, it needs no JavaScript on a server-rendered
			 * tab, and shipping a charting bundle for one line would undo the
			 * point of the islands architecture.
			 *
			 * A ruleset change is marked, because a score that moved because
			 * the rules changed is not a score that moved.
			 */
			$points   = array();
			$count    = count( $trend );
			$ruleset  = null;
			$markers  = array();
			foreach ( array_values( $trend ) as $i => $row ) {
				$x = $count > 1 ? ( $i / ( $count - 1 ) ) * 100 : 0;
				$y = 100 - (int) $row['score_overall'];
				$points[] = round( $x, 2 ) . ',' . round( $y, 2 );
				if ( null !== $ruleset && $ruleset !== ( $row['ruleset_version'] ?? null ) ) {
					$markers[] = round( $x, 2 );
				}
				$ruleset = $row['ruleset_version'] ?? null;
			}
			?>
			<svg class="smseo-spark" viewBox="0 0 100 100" preserveAspectRatio="none" role="img"
				aria-label="<?php esc_attr_e( 'Site score over recent audits', 'studiometa-seo-audit-fix' ); ?>">
				<?php foreach ( $markers as $mx ) : ?>
					<line class="smseo-spark-marker" x1="<?php echo esc_attr( $mx ); ?>" y1="0"
						x2="<?php echo esc_attr( $mx ); ?>" y2="100" />
				<?php endforeach; ?>
				<polyline class="smseo-spark-line" points="<?php echo esc_attr( implode( ' ', $points ) ); ?>" />
			</svg>
			<div class="smseo-spark-axis">
				<span><?php echo esc_html( (int) $trend[0]['score_overall'] ); ?></span>
				<span><?php echo esc_html( (int) $trend[ $count - 1 ]['score_overall'] ); ?></span>
			</div>
			<?php if ( $markers ) : ?>
				<p class="smseo-muted smseo-small">
					<?php esc_html_e( 'A dashed line marks a scoring update. Scores either side of it are not directly comparable.', 'studiometa-seo-audit-fix' ); ?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<?php include __DIR__ . '/partials/recent-changes.php'; ?>
</div>

<?php include __DIR__ . '/partials/voice-card.php'; ?>
