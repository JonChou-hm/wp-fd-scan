<?php
/**
 * Monthly consolidated report: every section the plugin can report on for
 * one month, rendered server-side and styled for printing.
 *
 * The PDF deliverable is the browser's own "Print → Save as PDF" on this
 * page. That keeps the plugin free of a PDF engine (and of embedding a
 * Cyrillic-capable font for one), and the print stylesheet is the seam a
 * future white-label export restyles — see
 * ABDS_SEO_Monthly_Report_Builder's docblock.
 *
 * Generating this page never spends the user's API balance: the paid
 * sections come from cache or are marked as not collected.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wrapped in an immediately-invoked closure so every variable below is a
 * genuine function-local — see dashboard-page.php's identical docblock.
 */
( function () {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only period selector on an admin-only screen; the value is re-validated by resolve_period(), which falls back to the last complete month for anything malformed.
	$requested = isset( $_GET['period'] ) ? sanitize_text_field( wp_unslash( $_GET['period'] ) ) : '';

	$report = ( new ABDS_SEO_Monthly_Report() )->generate( $requested );
	$period = $report['period']['period'];

	// Twelve complete months back, newest first.
	$choices = array();
	for ( $i = 1; $i <= 12; $i++ ) {
		$stamp     = (int) gmmktime( 0, 0, 0, (int) gmdate( 'n' ) - $i, 1, (int) gmdate( 'Y' ) );
		$choices[] = array(
			'value' => gmdate( 'Y-m', $stamp ),
			'label' => gmdate( 'F Y', $stamp ),
		);
	}

	$csv_url = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'abds_seo_export_monthly_csv',
				'period' => $period,
			),
			admin_url( 'admin-post.php' )
		),
		'abds_seo_export_monthly_csv'
	);
	?>
	<div class="wrap abds-seo-wrap abds-seo-monthly-report">
		<h1><?php esc_html_e( 'Monthly report', 'abds-seo' ); ?></h1>

		<form method="get" class="abds-seo-no-print">
			<input type="hidden" name="page" value="abds-seo-monthly" />
			<label for="abds-seo-period"><?php esc_html_e( 'Period:', 'abds-seo' ); ?></label>
			<select name="period" id="abds-seo-period">
				<?php foreach ( $choices as $choice ) : ?>
					<option value="<?php echo esc_attr( $choice['value'] ); ?>" <?php selected( $choice['value'], $period ); ?>>
						<?php echo esc_html( $choice['label'] ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Show', 'abds-seo' ), 'secondary', '', false ); ?>
			<a href="<?php echo esc_url( $csv_url ); ?>" class="button">
				<?php esc_html_e( 'Export CSV', 'abds-seo' ); ?>
			</a>
			<button type="button" class="button" onclick="window.print()">
				<?php esc_html_e( 'Print / save PDF', 'abds-seo' ); ?>
			</button>
		</form>

		<div class="abds-seo-bento abds-seo-bento--reports">
			<div class="abds-seo-report-header abds-seo-bento-card abds-seo-bento-card--full">
				<h2 class="abds-seo-bento-card__title"><?php echo esc_html( $report['branding']['site_name'] ); ?></h2>
				<p>
					<?php echo esc_html( $report['branding']['site_url'] ); ?><br />
					<?php
					printf(
						/* translators: 1: period label, 2: generation timestamp. */
						esc_html__( 'Period: %1$s · Generated: %2$s', 'abds-seo' ),
						esc_html( $report['period']['label'] ),
						esc_html( $report['generated_at'] )
					);
					?>
				</p>
			</div>

			<?php
			/**
			 * Fires before the report's sections, inside the card grid, for a
			 * licensed site. The Pro add-on prints its period comparison here.
			 *
			 * @since 0.15.0
			 *
			 * @param array $report The generated report.
			 */
			do_action( 'abds_seo_monthly_report_before_sections', $report );
			?>

			<?php foreach ( $report['sections'] as $section ) : ?>
				<section class="abds-seo-report-section abds-seo-bento-card abds-seo-bento-card--full">
					<h3 class="abds-seo-bento-card__title"><?php echo esc_html( $section['title'] ); ?></h3>

					<?php if ( '' !== $section['note'] ) : ?>
						<p class="abds-seo-bento-card__desc"><?php echo esc_html( $section['note'] ); ?></p>
					<?php endif; ?>

					<?php if ( array() !== $section['rows'] ) : ?>
						<table class="widefat striped">
							<thead>
								<tr>
									<?php foreach ( $section['columns'] as $label ) : ?>
										<th><?php echo esc_html( $label ); ?></th>
									<?php endforeach; ?>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $section['rows'] as $row ) : ?>
									<tr>
										<?php foreach ( array_keys( $section['columns'] ) as $field ) : ?>
											<td>
												<?php
												// null is "not measured", which must not render as 0.
												echo esc_html( null === ( $row[ $field ] ?? null ) ? '—' : (string) $row[ $field ] );
												?>
											</td>
										<?php endforeach; ?>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
} )();
