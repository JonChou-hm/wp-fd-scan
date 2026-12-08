<?php
/**
 * HTML report template.
 *
 * @package Agency_Maintenance_Activity_Reports
 *
 * @var array<string, mixed>  $report
 * @var bool                  $for_email
 * @var array<string, string> $amar_style_attrs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$amar_settings = $report['settings'];
$amar_site     = $report['site'];
$amar_grouped  = $report['grouped'];
$amar_brand    = ! empty( $amar_settings['brand_color'] ) ? $amar_settings['brand_color'] : '#2271b1';
$amar_client   = ! empty( $amar_settings['client_name'] ) ? $amar_settings['client_name'] : $amar_site['name'];
$amar_sections = array(
	'core_update'        => __( 'WordPress Core Updates', 'agency-maintenance-activity-reports' ),
	'plugin_update'      => __( 'Plugin Updates', 'agency-maintenance-activity-reports' ),
	'theme_update'       => __( 'Theme Updates', 'agency-maintenance-activity-reports' ),
	'plugin_activated'   => __( 'Plugins Activated', 'agency-maintenance-activity-reports' ),
	'plugin_deactivated' => __( 'Plugins Deactivated', 'agency-maintenance-activity-reports' ),
	'theme_switched'     => __( 'Theme Changes', 'agency-maintenance-activity-reports' ),
	'manual_note'        => __( 'Manual Maintenance Notes', 'agency-maintenance-activity-reports' ),
);
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php
		/* translators: 1: agency name */
		echo esc_html( sprintf( __( '%1$s — Website Maintenance Report', 'agency-maintenance-activity-reports' ), $amar_settings['agency_name'] ) );
	?></title>
	<?php if ( ! $for_email ) : ?>
		<?php wp_print_styles( 'amar-report' ); ?>
	<?php endif; ?>
</head>
<body<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'body' ); ?>>
	<div class="amar-report"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'report' ); ?>>
		<div class="amar-report-header"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'header' ); ?>>
			<?php if ( ! empty( $amar_settings['agency_logo_url'] ) ) : ?>
				<img src="<?php echo esc_url( $amar_settings['agency_logo_url'] ); ?>" alt="<?php echo esc_attr( $amar_settings['agency_name'] ); ?>"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'header_logo' ); ?>>
			<?php endif; ?>
			<h1<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'header_title' ); ?>><?php echo esc_html( $amar_settings['agency_name'] ); ?></h1>
			<p<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'header_text' ); ?>><?php
				/* translators: 1: client name */
				echo esc_html( sprintf( __( 'Website Maintenance Report for %1$s', 'agency-maintenance-activity-reports' ), $amar_client ) );
			?></p>
			<p<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'header_text' ); ?>><?php echo esc_html( $report['range']['label'] ); ?> · <?php echo esc_html( $amar_site['report_date'] ); ?></p>
		</div>

		<div class="amar-report-body"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'body_wrap' ); ?>>
			<p><?php echo esc_html( $amar_settings['report_intro'] ); ?></p>

			<div class="amar-summary"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'summary' ); ?>>
				<div class="amar-summary-item"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'summary_item' ); ?>>
					<span<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'summary_value' ); ?>><?php echo esc_html( number_format_i18n( $report['event_count'] ) ); ?></span>
					<?php esc_html_e( 'Activities Logged', 'agency-maintenance-activity-reports' ); ?>
				</div>
				<div class="amar-summary-item"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'summary_item' ); ?>>
					<span<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'summary_value' ); ?>><?php echo esc_html( number_format_i18n( count( $amar_grouped['plugin_update'] ) ) ); ?></span>
					<?php esc_html_e( 'Plugin Updates', 'agency-maintenance-activity-reports' ); ?>
				</div>
				<div class="amar-summary-item"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'summary_item' ); ?>>
					<span<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'summary_value' ); ?>><?php echo esc_html( number_format_i18n( count( $amar_grouped['manual_note'] ) ) ); ?></span>
					<?php esc_html_e( 'Manual Notes', 'agency-maintenance-activity-reports' ); ?>
				</div>
			</div>

			<div class="amar-meta-grid">
				<div class="amar-meta-box"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'meta_box' ); ?>>
					<strong<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'meta_label' ); ?>><?php esc_html_e( 'Website', 'agency-maintenance-activity-reports' ); ?></strong>
					<?php echo esc_html( $amar_site['name'] ); ?><br>
					<?php echo esc_html( $amar_site['url'] ); ?>
				</div>
				<div class="amar-meta-box"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'meta_box' ); ?>>
					<strong<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'meta_label' ); ?>><?php esc_html_e( 'Environment', 'agency-maintenance-activity-reports' ); ?></strong>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: WordPress version, 2: PHP version */
							__( 'WordPress %1$s · PHP %2$s', 'agency-maintenance-activity-reports' ),
							$amar_site['wp_version'],
							$amar_site['php_version']
						)
					);
					?>
				</div>
				<div class="amar-meta-box"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'meta_box' ); ?>>
					<strong<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'meta_label' ); ?>><?php esc_html_e( 'Active Theme', 'agency-maintenance-activity-reports' ); ?></strong>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: theme name, 2: theme version */
							__( '%1$s (%2$s)', 'agency-maintenance-activity-reports' ),
							$amar_site['theme_name'],
							$amar_site['theme_version']
						)
					);
					?>
				</div>
				<div class="amar-meta-box"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'meta_box' ); ?>>
					<strong<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'meta_label' ); ?>><?php esc_html_e( 'Active Plugins', 'agency-maintenance-activity-reports' ); ?></strong>
					<?php echo esc_html( number_format_i18n( $amar_site['plugin_count'] ) ); ?>
				</div>
			</div>

			<?php foreach ( $amar_sections as $type => $title ) : ?>
				<div class="amar-section"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'section' ); ?>>
					<h2<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'section_title' ); ?>><?php echo esc_html( $title ); ?></h2>
					<?php if ( empty( $amar_grouped[ $type ] ) ) : ?>
						<p class="amar-empty"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'empty' ); ?>><?php esc_html_e( 'No activity recorded for this period.', 'agency-maintenance-activity-reports' ); ?></p>
					<?php else : ?>
						<table class="amar-report-table"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'table' ); ?>>
							<thead>
								<tr>
									<th<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'table_head' ); ?>><?php esc_html_e( 'Date', 'agency-maintenance-activity-reports' ); ?></th>
									<th<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'table_head' ); ?>><?php esc_html_e( 'Item', 'agency-maintenance-activity-reports' ); ?></th>
									<th<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'table_head' ); ?>><?php esc_html_e( 'Details', 'agency-maintenance-activity-reports' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $amar_grouped[ $type ] as $amar_event ) : ?>
									<tr>
										<td<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'table_cell' ); ?>><?php echo esc_html( mysql2date( get_option( 'date_format' ), $amar_event->created_at ) ); ?></td>
										<td<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'table_cell' ); ?>><?php echo esc_html( $amar_event->object_name ); ?></td>
										<td<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'table_cell' ); ?>>
											<?php
											$amar_details = array();
											if ( ! empty( $amar_event->new_version ) ) {
												$amar_details[] = sprintf(
													/* translators: %s: version number */
													__( 'Version %s', 'agency-maintenance-activity-reports' ),
													$amar_event->new_version
												);
											}
											if ( ! empty( $amar_event->notes ) ) {
												$amar_details[] = $amar_event->notes;
											}
											echo esc_html( implode( ' — ', $amar_details ) );
											?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="amar-footer"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'footer' ); ?>>
			<p><?php echo esc_html( $amar_settings['report_footer'] ); ?></p>
			<?php if ( empty( $amar_settings['hide_plugin_branding'] ) ) : ?>
				<p class="amar-powered"<?php AMAR_Report::print_style_attr( $amar_style_attrs, 'powered' ); ?>><?php esc_html_e( 'Report generated with Agency Maintenance Activity Reports.', 'agency-maintenance-activity-reports' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
</body>
</html>
