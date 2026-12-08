<?php
/**
 * Dashboard widget markup. Rendered by FRONTPAGELY_Metrics::render_widget(), which
 * supplies $snap = { data, extra, error, configured }.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var array $snap */

$frontpagely_settings_url = admin_url( 'admin.php?page=' . FRONTPAGELY_Settings::SETTINGS_SLUG );
?>
<div class="fp-admin fp-widget">
<?php
if ( empty( $snap['configured'] ) ) :
	?>
	<p><?php esc_html_e( 'See how often ChatGPT, Perplexity, Gemini and Google name this business, right here.', 'frontpagely' ); ?></p>
	<p><a class="button button-primary" href="<?php echo esc_url( $frontpagely_settings_url . '#fp-connect' ); ?>"><?php esc_html_e( 'Connect Frontpagely', 'frontpagely' ); ?></a></p>
</div>
	<?php
	return;
endif;

if ( ! empty( $snap['error'] ) ) :
	?>
	<p><span class="fp-pill is-bad"><?php esc_html_e( 'Not loading', 'frontpagely' ); ?></span></p>
	<p class="fp-help"><?php echo esc_html( (string) $snap['error'] ); ?></p>
	<p><a href="<?php echo esc_url( $frontpagely_settings_url . '#fp-connect' ); ?>"><?php esc_html_e( 'Check the connection', 'frontpagely' ); ?></a></p>
</div>
	<?php
	return;
endif;

$frontpagely_data   = isset( $snap['data'] ) && is_array( $snap['data'] ) ? $snap['data'] : array();
$frontpagely_latest = FRONTPAGELY_Metrics::latest( $frontpagely_data );

if ( ! $frontpagely_latest ) :
	?>
	<p><?php esc_html_e( 'Connected. Your first SeenRate shows up here after the first measurement, usually within a day.', 'frontpagely' ); ?></p>
</div>
	<?php
	return;
endif;

$frontpagely_band  = FRONTPAGELY_Metrics::v_band( $frontpagely_latest );
$frontpagely_conf  = FRONTPAGELY_Metrics::confidence( $frontpagely_latest );
$frontpagely_delta = FRONTPAGELY_Metrics::delta( $frontpagely_data );
$frontpagely_extra = isset( $snap['extra'] ) && is_array( $snap['extra'] ) ? $snap['extra'] : array();
?>
	<div class="fp-card-head" style="margin-bottom:0">
		<div class="fp-score" style="margin:0">
			<span class="fp-score-num"><?php echo esc_html( number_format_i18n( $frontpagely_band['overall'], 0 ) ); ?></span>
			<span class="fp-score-of"><?php esc_html_e( '/ 100 SeenRate', 'frontpagely' ); ?></span>
		</div>
		<span class="fp-pill <?php echo $frontpagely_conf['confident'] ? 'is-ok' : 'is-directional'; ?>"><?php echo esc_html( $frontpagely_conf['label'] ); ?></span>
	</div>
	<?php if ( null !== $frontpagely_delta ) : ?>
		<?php
		$frontpagely_r   = (int) round( $frontpagely_delta );
		$frontpagely_cls = $frontpagely_r > 0 ? 'is-up' : ( $frontpagely_r < 0 ? 'is-down' : 'is-flat' );
		?>
		<p class="fp-delta <?php echo esc_attr( $frontpagely_cls ); ?>" style="margin:4px 0 0">
			<?php
			if ( 0 === $frontpagely_r ) {
				esc_html_e( 'No change since last run', 'frontpagely' );
			} else {
				printf(
					/* translators: %s: signed change in points, e.g. "+4". */
					esc_html__( '%s since last run', 'frontpagely' ),
					esc_html( ( $frontpagely_r > 0 ? '+' : '−' ) . number_format_i18n( abs( $frontpagely_r ) ) )
				);
			}
			?>
		</p>
	<?php endif; ?>

	<?php
	$frontpagely_spark = FRONTPAGELY_Metrics::sparkline( FRONTPAGELY_Metrics::trend( $frontpagely_data ), 300, 48 );
	if ( '' !== $frontpagely_spark ) {
		echo $frontpagely_spark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr internally.
	}
	?>

	<p class="fp-help">
		<?php
		if ( ! $frontpagely_conf['confident'] ) {
			esc_html_e( 'Directional: read it as a direction, not an exact score.', 'frontpagely' );
		} elseif ( ! $frontpagely_band['decomposed'] ) {
			esc_html_e( 'May include an expected bonus for fixes not confirmed yet.', 'frontpagely' );
		}
		if ( isset( $frontpagely_extra['open_fixes'] ) && null !== $frontpagely_extra['open_fixes'] && (int) $frontpagely_extra['open_fixes'] > 0 ) {
			echo ' ';
			printf(
				/* translators: %d: number of open fixes. */
				esc_html( _n( '%d open fix in your plan.', '%d open fixes in your plan.', (int) $frontpagely_extra['open_fixes'], 'frontpagely' ) ),
				(int) $frontpagely_extra['open_fixes']
			);
		}
		?>
	</p>

	<p class="fp-actions">
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . FRONTPAGELY_Settings::MENU_SLUG ) ); ?>"><?php esc_html_e( 'Details', 'frontpagely' ); ?></a>
		<a class="button button-primary" href="<?php echo esc_url( FRONTPAGELY_Metrics::app_link() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Fix plan', 'frontpagely' ); ?><span class="fp-sr-only"> <?php esc_html_e( '(opens in a new tab)', 'frontpagely' ); ?></span></a>
	</p>
</div>
