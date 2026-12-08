<?php
/**
 * SeenRate screen. Rendered by FRONTPAGELY_Metrics::render_page(), which supplies
 * $snap = { data, extra, error, configured } and $refresh_url.
 *
 * Honesty rules (§7): Directional scores are labelled as such, the expected
 * verification band is never shown as confirmed, and a note appears when the
 * measurement method changed inside the trend.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var array $snap */
/** @var string $refresh_url */

$frontpagely_current = 'seenrate';
$frontpagely_title   = __( 'SeenRate', 'frontpagely' );
$frontpagely_settings_url = admin_url( 'admin.php?page=' . FRONTPAGELY_Settings::SETTINGS_SLUG );
?>
<div class="wrap fp-admin">
	<?php require FRONTPAGELY_PLUGIN_DIR . 'admin/header.php'; ?>

	<?php if ( empty( $snap['configured'] ) ) : ?>
		<?php $frontpagely_site_ready = FRONTPAGELY_Settings::is_connected(); ?>
		<section class="fp-card fp-empty" aria-labelledby="fp-empty-title">
			<svg class="fp-logo" viewBox="0 0 64 64" aria-hidden="true" focusable="false">
				<rect x="2" y="2" width="60" height="60" rx="15" fill="#EEF1FD"/>
				<rect x="18" y="17" width="28" height="7.667" rx="3.833" fill="#2F46DB"/>
				<rect x="18" y="29.333" width="21.667" height="4.833" rx="2.417" fill="#2F46DB" opacity="0.6"/>
				<rect x="18" y="37.667" width="15" height="4.833" rx="2.417" fill="#2F46DB" opacity="0.6"/>
			</svg>
			<h2 id="fp-empty-title"><?php esc_html_e( 'See how often AI answers mention this business', 'frontpagely' ); ?></h2>
			<p><?php esc_html_e( 'SeenRate is the share of ChatGPT, Perplexity, Gemini and Google answers that name your business when people ask about what you do. Connect this site to Frontpagely to see the score, its trend and your next fixes right here.', 'frontpagely' ); ?></p>
			<div class="fp-actions">
				<a class="button button-primary" href="<?php echo esc_url( $frontpagely_settings_url . '#fp-connect' ); ?>">
					<?php echo $frontpagely_site_ready ? esc_html__( 'Finish connecting', 'frontpagely' ) : esc_html__( 'Connect this site', 'frontpagely' ); ?>
				</a>
				<a class="button fp-ext" href="<?php echo esc_url( FRONTPAGELY_Settings::app_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Frontpagely', 'frontpagely' ); ?><span class="fp-sr-only"> <?php esc_html_e( '(opens in a new tab)', 'frontpagely' ); ?></span></a>
			</div>
		</section>
	</div>
		<?php
		return;
	endif;

	$frontpagely_data   = isset( $snap['data'] ) && is_array( $snap['data'] ) ? $snap['data'] : array();
	$frontpagely_extra  = isset( $snap['extra'] ) && is_array( $snap['extra'] ) ? $snap['extra'] : array();
	$frontpagely_latest = FRONTPAGELY_Metrics::latest( $frontpagely_data );
	?>

	<?php if ( '' !== $snap['error'] ) : ?>
		<div class="notice notice-error inline">
			<p><strong><?php esc_html_e( 'Could not load your SeenRate.', 'frontpagely' ); ?></strong> <?php echo esc_html( $snap['error'] ); ?></p>
			<p><a href="<?php echo esc_url( $frontpagely_settings_url . '#fp-connect' ); ?>"><?php esc_html_e( 'Check the connection', 'frontpagely' ); ?></a></p>
		</div>
	<?php endif; ?>

	<?php if ( ! $frontpagely_latest ) : ?>
		<?php if ( '' === $snap['error'] ) : ?>
			<section class="fp-card fp-empty">
				<h2><?php esc_html_e( 'Connected. Waiting for the first measurement', 'frontpagely' ); ?></h2>
				<p><?php esc_html_e( 'Frontpagely asks the AI engines your customers’ questions and scores the answers. Your first SeenRate appears here as soon as that run finishes, usually within a day.', 'frontpagely' ); ?></p>
				<div class="fp-actions">
					<a class="button" href="<?php echo esc_url( $refresh_url ); ?>"><?php esc_html_e( 'Check again', 'frontpagely' ); ?></a>
					<a class="button button-primary fp-ext" href="<?php echo esc_url( FRONTPAGELY_Metrics::app_link() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Frontpagely', 'frontpagely' ); ?><span class="fp-sr-only"> <?php esc_html_e( '(opens in a new tab)', 'frontpagely' ); ?></span></a>
				</div>
			</section>
		<?php endif; ?>
	</div>
		<?php
		return;
	endif;

	$frontpagely_band       = FRONTPAGELY_Metrics::v_band( $frontpagely_latest );
	$frontpagely_conf       = FRONTPAGELY_Metrics::confidence( $frontpagely_latest );
	$frontpagely_trend      = FRONTPAGELY_Metrics::trend( $frontpagely_data );
	$frontpagely_delta      = FRONTPAGELY_Metrics::delta( $frontpagely_data );
	$frontpagely_per_engine = isset( $frontpagely_latest['per_engine_scores'] ) && is_array( $frontpagely_latest['per_engine_scores'] ) ? $frontpagely_latest['per_engine_scores'] : array();
	$frontpagely_measured   = ! empty( $frontpagely_latest['created_at'] ) ? strtotime( (string) $frontpagely_latest['created_at'] ) : 0;
	arsort( $frontpagely_per_engine );
	?>

	<div class="fp-grid">
		<section class="fp-card" aria-labelledby="fp-score-title">
			<div class="fp-card-head">
				<div>
					<h2 id="fp-score-title"><?php esc_html_e( 'Your SeenRate', 'frontpagely' ); ?></h2>
					<?php if ( ! empty( $frontpagely_extra['name'] ) ) : ?>
						<p class="fp-card-sub"><?php echo esc_html( (string) $frontpagely_extra['name'] ); ?></p>
					<?php endif; ?>
				</div>
				<span class="fp-pill <?php echo $frontpagely_conf['confident'] ? 'is-ok' : 'is-directional'; ?>"><?php echo esc_html( $frontpagely_conf['label'] ); ?></span>
			</div>
			<div class="fp-score">
				<span class="fp-score-num"><?php echo esc_html( number_format_i18n( $frontpagely_band['overall'], 0 ) ); ?></span>
				<span class="fp-score-of"><?php esc_html_e( '/ 100', 'frontpagely' ); ?></span>
				<?php if ( null !== $frontpagely_delta ) : ?>
					<?php
					$frontpagely_rounded = (int) round( $frontpagely_delta );
					$frontpagely_cls     = $frontpagely_rounded > 0 ? 'is-up' : ( $frontpagely_rounded < 0 ? 'is-down' : 'is-flat' );
					?>
					<span class="fp-delta <?php echo esc_attr( $frontpagely_cls ); ?>">
						<?php
						if ( 0 === $frontpagely_rounded ) {
							esc_html_e( 'no change since last run', 'frontpagely' );
						} else {
							printf(
								/* translators: %s: signed change in points, e.g. "+4". */
								esc_html__( '%s since last run', 'frontpagely' ),
								esc_html( ( $frontpagely_rounded > 0 ? '+' : '−' ) . number_format_i18n( abs( $frontpagely_rounded ) ) )
							);
						}
						?>
					</span>
				<?php endif; ?>
			</div>
			<div class="fp-meter" aria-hidden="true"><span style="width:<?php echo esc_attr( (string) max( 0, min( 100, (int) round( $frontpagely_band['overall'] ) ) ) ); ?>%"></span></div>
			<p class="fp-help">
				<?php
				if ( $frontpagely_conf['confident'] ) {
					esc_html_e( 'Confirmed: enough AI answers were collected to trust this number.', 'frontpagely' );
				} else {
					esc_html_e( 'Directional: too few usable answers this run to be sure. Read it as a direction, not an exact score.', 'frontpagely' );
				}
				?>
			</p>
			<p class="fp-help">
				<?php
				if ( $frontpagely_band['decomposed'] ) {
					printf(
						/* translators: 1: measured score, 2: expected bonus. */
						esc_html__( 'Measured %1$s, +%2$s expected once recent fixes are confirmed.', 'frontpagely' ),
						esc_html( number_format_i18n( (float) $frontpagely_band['measured'], 0 ) ),
						esc_html( number_format_i18n( (float) $frontpagely_band['expected'], 0 ) )
					);
				} else {
					esc_html_e( 'May include an expected bonus for fixes that are not confirmed yet.', 'frontpagely' );
				}
				?>
			</p>
			<?php if ( $frontpagely_measured ) : ?>
				<p class="fp-help">
					<?php
					printf(
						/* translators: %s: "3 hours ago". */
						esc_html__( 'Measured %s.', 'frontpagely' ),
						esc_html( FRONTPAGELY_Settings::ago( $frontpagely_measured ) )
					);
					?>
				</p>
			<?php endif; ?>
		</section>

		<section class="fp-card" aria-labelledby="fp-trend-title">
			<div class="fp-card-head">
				<h2 id="fp-trend-title"><?php esc_html_e( 'Trend', 'frontpagely' ); ?></h2>
				<span class="fp-pill is-plain">
					<?php
					printf(
						/* translators: %d: number of measurements. */
						esc_html( _n( '%d run', '%d runs', count( $frontpagely_trend ), 'frontpagely' ) ),
						(int) count( $frontpagely_trend )
					);
					?>
				</span>
			</div>
			<?php
			$frontpagely_spark = FRONTPAGELY_Metrics::sparkline( $frontpagely_trend, 320, 96 );
			if ( '' !== $frontpagely_spark ) {
				echo $frontpagely_spark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr internally.
			} else {
				echo '<p class="fp-help">' . esc_html__( 'The trend line appears after the second measurement.', 'frontpagely' ) . '</p>';
			}
			if ( ! empty( FRONTPAGELY_Metrics::methodology_markers( $frontpagely_trend ) ) ) {
				echo '<p class="fp-help">' . esc_html__( 'Frontpagely improved how it measures during this period, so older points are not exactly comparable.', 'frontpagely' ) . '</p>';
			}
			?>
		</section>

		<?php if ( ! empty( $frontpagely_per_engine ) ) : ?>
			<section class="fp-card" aria-labelledby="fp-engines-title">
				<div class="fp-card-head">
					<h2 id="fp-engines-title"><?php esc_html_e( 'By AI engine', 'frontpagely' ); ?></h2>
				</div>
				<ul class="fp-engines">
					<?php foreach ( $frontpagely_per_engine as $frontpagely_engine => $frontpagely_score ) : ?>
						<?php $frontpagely_pct = max( 0, min( 100, (int) round( (float) $frontpagely_score ) ) ); ?>
						<li>
							<div class="fp-engine-row">
								<span><?php echo esc_html( FRONTPAGELY_Metrics::engine_label( (string) $frontpagely_engine ) ); ?></span>
								<b><?php echo esc_html( number_format_i18n( (float) $frontpagely_score, 0 ) ); ?></b>
							</div>
							<div class="fp-meter" aria-hidden="true"><span style="width:<?php echo esc_attr( (string) $frontpagely_pct ); ?>%"></span></div>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>
	</div>

	<section class="fp-card" aria-labelledby="fp-fixes-title">
		<div class="fp-card-head">
			<div>
				<h2 id="fp-fixes-title"><?php esc_html_e( 'Top fixes', 'frontpagely' ); ?></h2>
				<p class="fp-card-sub">
					<?php
					if ( isset( $frontpagely_extra['open_fixes'] ) && null !== $frontpagely_extra['open_fixes'] ) {
						printf(
							/* translators: %d: number of open fixes. */
							esc_html( _n( '%d open fix in your plan. These matter most:', '%d open fixes in your plan. These matter most:', (int) $frontpagely_extra['open_fixes'], 'frontpagely' ) ),
							(int) $frontpagely_extra['open_fixes']
						);
					} else {
						esc_html_e( 'Your fix plan lists what to change to be named more often.', 'frontpagely' );
					}
					?>
				</p>
			</div>
			<a class="button button-primary fp-ext" href="<?php echo esc_url( FRONTPAGELY_Metrics::app_link() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the fix plan', 'frontpagely' ); ?><span class="fp-sr-only"> <?php esc_html_e( '(opens in a new tab)', 'frontpagely' ); ?></span></a>
		</div>
		<?php
		$frontpagely_fixes  = isset( $frontpagely_extra['top_fixes'] ) && is_array( $frontpagely_extra['top_fixes'] ) ? $frontpagely_extra['top_fixes'] : array();
		$frontpagely_impact = array(
			'high' => array( __( 'High impact', 'frontpagely' ), 'is-bad' ),
			'med'  => array( __( 'Medium impact', 'frontpagely' ), 'is-warn' ),
			'low'  => array( __( 'Low impact', 'frontpagely' ), 'is-plain' ),
		);
		?>
		<?php if ( ! empty( $frontpagely_fixes ) ) : ?>
			<ol class="fp-fixes">
				<?php foreach ( $frontpagely_fixes as $frontpagely_fix ) : ?>
					<?php
					if ( ! is_array( $frontpagely_fix ) || empty( $frontpagely_fix['title'] ) ) {
						continue;
					}
					$frontpagely_lvl = isset( $frontpagely_fix['impact'], $frontpagely_impact[ $frontpagely_fix['impact'] ] ) ? $frontpagely_impact[ $frontpagely_fix['impact'] ] : null;
					?>
					<li>
						<?php if ( $frontpagely_lvl ) : ?>
							<span class="fp-pill <?php echo esc_attr( $frontpagely_lvl[1] ); ?>"><?php echo esc_html( $frontpagely_lvl[0] ); ?></span>
						<?php else : ?>
							<span class="fp-pill is-plain"><?php esc_html_e( 'Fix', 'frontpagely' ); ?></span>
						<?php endif; ?>
						<div>
							<div class="fp-fix-title"><?php echo esc_html( (string) $frontpagely_fix['title'] ); ?></div>
							<?php if ( ! empty( $frontpagely_fix['page_url'] ) ) : ?>
								<div class="fp-fix-url"><?php echo esc_html( (string) $frontpagely_fix['page_url'] ); ?></div>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php elseif ( isset( $frontpagely_extra['open_fixes'] ) && 0 === (int) $frontpagely_extra['open_fixes'] ) : ?>
			<p class="fp-help"><?php esc_html_e( 'No open fixes right now. Nice work.', 'frontpagely' ); ?></p>
		<?php else : ?>
			<p class="fp-help"><?php esc_html_e( 'Open the fix plan in Frontpagely to see and approve what to change next.', 'frontpagely' ); ?></p>
		<?php endif; ?>
	</section>

	<p>
		<a class="button" href="<?php echo esc_url( $refresh_url ); ?>"><?php esc_html_e( 'Refresh now', 'frontpagely' ); ?></a>
		<span class="fp-help"><?php esc_html_e( 'Numbers refresh on their own every hour.', 'frontpagely' ); ?></span>
	</p>
</div>
