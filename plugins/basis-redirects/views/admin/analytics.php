<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Admin Analytics page.
 *
 * @package BasisRedirects
 */


use BasisRedirects\Model\LogRepository;
use BasisRedirects\Model\RedirectRepository;

$logs               = new LogRepository();
$redirects          = new RedirectRepository();
$analytics_nonce_ok = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'basis_redirects_analytics' );
$days               = ( $analytics_nonce_ok && isset( $_GET['days'] ) ) ? max( 1, absint( wp_unslash( $_GET['days'] ) ) ) : 14;
$limit              = ( $analytics_nonce_ok && isset( $_GET['limit'] ) ) ? max( 1, absint( wp_unslash( $_GET['limit'] ) ) ) : 10;
$hitsByDay          = $logs->hits_by_day( $days );
$top                = $logs->top_redirects( $limit, $days );

?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Analytics', 'basis-redirects' ); ?></h1>

	<div class="basisr-card">
		<form method="get" class="basisr-form basis-filters">
			<input type="hidden" name="page" value="basis-redirects-analytics" />
			<label class="basisr-label"><?php echo esc_html__( 'Days', 'basis-redirects' ); ?>
				<input type="number" min="1" max="365" name="days" value="<?php echo esc_attr( (string) $days ); ?>" />
			</label>
			<label class="basisr-label"><?php echo esc_html__( 'Top N', 'basis-redirects' ); ?>
				<input type="number" min="1" max="100" name="limit" value="<?php echo esc_attr( (string) $limit ); ?>" />
			</label>
			<?php
				wp_nonce_field( 'basis_redirects_analytics' );
				submit_button( esc_html__( 'Update', 'basis-redirects' ), 'secondary', '', false );
			?>
		</form>
	</div>

	<div class="basisr-card">
		<h2 class="basisr-card__title"><?php echo esc_html__( 'Hits by Day', 'basis-redirects' ); ?></h2>
		<?php
		// Build simple inline SVG line chart (no deps)
		$maxHits = 0;
		foreach ( $hitsByDay as $row ) {
			$maxHits = max( $maxHits, (int) $row['hits'] ); }
		$w       = 480;
		$h       = 120;
		$padding = 20;
		if ( ! empty( $hitsByDay ) ) {
			$n      = count( $hitsByDay );
			$points = array();
			for ( $i = 0; $i < $n; $i++ ) {
				$x        = $padding + ( $i * ( $w - 2 * $padding ) / max( 1, $n - 1 ) );
				$y        = $h - $padding - ( $maxHits > 0 ? ( (int) $hitsByDay[ $i ]['hits'] / $maxHits ) * ( $h - 2 * $padding ) : 0 );
				$points[] = $x . ',' . $y;
			}
			?>
		<svg width="<?php echo esc_attr( (string) $w ); ?>" height="<?php echo esc_attr( (string) $h ); ?>" role="img" aria-label="<?php echo esc_attr__( 'Hits by Day chart', 'basis-redirects' ); ?>">
		<polyline fill="none" stroke="#0073aa" stroke-width="2" points="<?php echo esc_attr( implode( ' ', $points ) ); ?>" />
		</svg>
		<?php } else { ?>
		<p class="description"><?php echo esc_html__( 'No data for chart.', 'basis-redirects' ); ?></p>
		<?php } ?>

		<table class="widefat striped" style="margin-top:1em;">
		<thead><tr><th><?php echo esc_html__( 'Date', 'basis-redirects' ); ?></th><th><?php echo esc_html__( 'Hits', 'basis-redirects' ); ?></th></tr></thead>
		<tbody>
			<?php
			if ( $hitsByDay ) :
				foreach ( $hitsByDay as $row ) :
					?>
			<tr><td><?php echo esc_html( $row['day'] ); ?></td><td><?php echo esc_html( (string) $row['hits'] ); ?></td></tr>
						<?php endforeach; else : ?>
			<tr><td colspan="2">—</td></tr>
			<?php endif; ?>
		</tbody>
		</table>
	</div>

	<h2 style="margin-top:2em;">&nbsp;</h2>
	<div class="basisr-card">
		<h2 class="basisr-card__title"><?php echo esc_html__( 'Top Redirects', 'basis-redirects' ); ?></h2>
		<table class="widefat striped">
		<thead><tr>
			<th><?php echo esc_html__( 'Redirect ID', 'basis-redirects' ); ?></th>
			<th><?php echo esc_html__( 'Source', 'basis-redirects' ); ?></th>
			<th><?php echo esc_html__( 'Target', 'basis-redirects' ); ?></th>
			<th><?php echo esc_html__( 'Hits', 'basis-redirects' ); ?></th>
		</tr></thead>
		<tbody>
			<?php
			if ( $top ) :
				foreach ( $top as $row ) :
					$r = $redirects->get_by_id( (int) $row['redirect_id'] );
					?>
			<tr>
				<td><?php echo esc_html( (string) $row['redirect_id'] ); ?></td>
				<td><?php echo $r ? esc_html( $r['source'] ) : '—'; ?></td>
				<td><?php echo $r ? esc_html( $r['target'] ) : '—'; ?></td>
				<td><?php echo esc_html( (string) $row['hits'] ); ?></td>
			</tr>
						<?php endforeach; else : ?>
			<tr><td colspan="4">—</td></tr>
			<?php endif; ?>
		</tbody>
		</table>
	</div>>

	<?php
	$referrers = $logs->top_referrers( 10, $days );
	$browsers  = $logs->breakdown_browser( $days );
	$oses      = $logs->breakdown_os( $days );
	$devices   = $logs->breakdown_device( $days );
	$conv      = $logs->conversions_count( $days );
	?>

	<div class="basisr-card">
		<h2 class="basisr-card__title"><?php echo esc_html__( 'Top Referrers', 'basis-redirects' ); ?></h2>
		<table class="widefat striped">
		<thead><tr><th><?php echo esc_html__( 'Referrer', 'basis-redirects' ); ?></th><th><?php echo esc_html__( 'Hits', 'basis-redirects' ); ?></th></tr></thead>
		<tbody>
			<?php
			if ( $referrers ) :
				foreach ( $referrers as $row ) :
					?>
			<tr><td><a href="<?php echo esc_url( $row['referrer'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $row['referrer'] ); ?></a></td><td><?php echo esc_html( (string) $row['hits'] ); ?></td></tr>
						<?php endforeach; else : ?>
			<tr><td colspan="2">—</td></tr>
			<?php endif; ?>
		</tbody>
		</table>
	</div>

	<div style="display:flex; gap:24px; margin-top:24px; flex-wrap:wrap;">
	<div style="flex:1; min-width:260px;">
		<div class="basisr-card">
			<h3 class="basisr-card__title"><?php echo esc_html__( 'Browsers', 'basis-redirects' ); ?></h3>
			<table class="widefat striped"><thead><tr><th><?php echo esc_html__( 'Browser', 'basis-redirects' ); ?></th><th><?php echo esc_html__( 'Hits', 'basis-redirects' ); ?></th></tr></thead>
			<tbody>
			<?php
			if ( $browsers ) :
				foreach ( $browsers as $row ) :
					?>
				<tr><td><?php echo esc_html( $row['label'] ); ?></td><td><?php echo esc_html( (string) $row['hits'] ); ?></td></tr>
						<?php
			endforeach; else :
				?>
						<tr><td colspan="2">—</td></tr><?php endif; ?>
			</tbody>
			</table>
		</div>
	</div>
	<div style="flex:1; min-width:260px;">
		<div class="basisr-card">
			<h3 class="basisr-card__title"><?php echo esc_html__( 'Operating Systems', 'basis-redirects' ); ?></h3>
			<table class="widefat striped"><thead><tr><th><?php echo esc_html__( 'OS', 'basis-redirects' ); ?></th><th><?php echo esc_html__( 'Hits', 'basis-redirects' ); ?></th></tr></thead>
			<tbody>
			<?php
			if ( $oses ) :
				foreach ( $oses as $row ) :
					?>
				<tr><td><?php echo esc_html( $row['label'] ); ?></td><td><?php echo esc_html( (string) $row['hits'] ); ?></td></tr>
						<?php
			endforeach; else :
				?>
						<tr><td colspan="2">—</td></tr><?php endif; ?>
			</tbody>
			</table>
		</div>
	</div>
	<div style="flex:1; min-width:260px;">
		<div class="basisr-card">
			<h3 class="basisr-card__title"><?php echo esc_html__( 'Devices', 'basis-redirects' ); ?></h3>
			<table class="widefat striped"><thead><tr><th><?php echo esc_html__( 'Device', 'basis-redirects' ); ?></th><th><?php echo esc_html__( 'Hits', 'basis-redirects' ); ?></th></tr></thead>
			<tbody>
			<?php
			if ( $devices ) :
				foreach ( $devices as $row ) :
					?>
				<tr><td><?php echo esc_html( $row['label'] ); ?></td><td><?php echo esc_html( (string) $row['hits'] ); ?></td></tr>
						<?php
			endforeach; else :
				?>
						<tr><td colspan="2">—</td></tr><?php endif; ?>
			</tbody>
			</table>
		</div>
	</div>
	</div>

	<div class="basisr-card" style="margin-top:24px;">
		<h3 class="basisr-card__title"><?php echo esc_html__( 'Conversions', 'basis-redirects' ); ?></h3>
		<?php /* translators: 1: number of days, 2: number of conversions */ ?>
		<p><?php echo esc_html( sprintf( __( 'Conversions in last %1$d days: %2$d', 'basis-redirects' ), $days, $conv ) ); ?></p>
	</div>
</div>
