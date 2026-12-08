<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Reports page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Reports_Page
 */
class NXTAF_Reports_Page {

	/**
	 * Render the Reports page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$page_slug      = isset( $view_data['page_slug'] ) ? (string) $view_data['page_slug'] : NXTAF_Config::get_reports_page_slug();
		$page_title     = isset( $view_data['page_title'] ) ? (string) $view_data['page_title'] : __( 'Reports', 'nxt-affiliate' );
		$tabs           = isset( $view_data['tabs'] ) && is_array( $view_data['tabs'] ) ? $view_data['tabs'] : NXTAF_Config::get_report_tabs();
		$active_tab     = isset( $view_data['active_tab'] ) ? (string) $view_data['active_tab'] : 'overview';
		$filters        = isset( $view_data['filters'] ) && is_array( $view_data['filters'] ) ? $view_data['filters'] : array();
		$filter_options = isset( $view_data['filter_options'] ) && is_array( $view_data['filter_options'] ) ? $view_data['filter_options'] : array();
		$report         = isset( $view_data['report'] ) && is_array( $view_data['report'] ) ? $view_data['report'] : array();
		?>
		<div class="wrap nxtaf-reports-page nxtaf-reports-page--<?php echo esc_attr( $active_tab ); ?>">
			<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Review read-only analytics built from tracking attribution, commission earnings, and payment settlement history.', 'nxt-affiliate' ); ?>
			</p>

			<?php self::render_tabs( $page_slug, $tabs, $active_tab, $filters ); ?>
			<?php self::render_filter_bar( $page_slug, $active_tab, $filters, $filter_options ); ?>
			<?php self::render_cards( isset( $report['cards'] ) ? $report['cards'] : array() ); ?>
			<?php self::render_charts( isset( $report['charts'] ) ? $report['charts'] : array() ); ?>
			<?php self::render_tables( isset( $report['tables'] ) ? $report['tables'] : array() ); ?>
		</div>
		<?php
	}

	/**
	 * Render report tabs.
	 *
	 * @param string $page_slug Page slug.
	 * @param array  $tabs Tabs.
	 * @param string $active_tab Active tab.
	 * @param array  $filters Current filters.
	 * @return void
	 */
	protected static function render_tabs( $page_slug, $tabs, $active_tab, $filters ) {
		?>
		<nav class="nav-tab-wrapper nxtaf-reports-tabs" aria-label="<?php esc_attr_e( 'Reports tabs', 'nxt-affiliate' ); ?>">
			<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
				<?php
				$tab_url = add_query_arg(
					array_merge(
						array(
							'page' => $page_slug,
							'tab'  => $tab_key,
						),
						self::build_filter_query_args( $filters )
					),
					admin_url( 'admin.php' )
				);
				?>
				<a href="<?php echo esc_url( $tab_url ); ?>" class="nav-tab <?php echo esc_attr( $active_tab === $tab_key ? 'nav-tab-active' : '' ); ?>">
					<?php echo esc_html( $tab_label ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Render the filter toolbar.
	 *
	 * @param string $page_slug Page slug.
	 * @param string $active_tab Active tab.
	 * @param array  $filters Current filters.
	 * @param array  $options Filter options.
	 * @return void
	 */
	protected static function render_filter_bar( $page_slug, $active_tab, $filters, $options ) {
		$date_presets      = isset( $options['date_presets'] ) && is_array( $options['date_presets'] ) ? $options['date_presets'] : array();
		$affiliate_options = isset( $options['affiliate_options'] ) && is_array( $options['affiliate_options'] ) ? $options['affiliate_options'] : array();
		$status_options    = isset( $options['status_options'] ) && is_array( $options['status_options'] ) ? $options['status_options'] : array();
		$reason_codes      = isset( $options['reason_codes'] ) && is_array( $options['reason_codes'] ) ? $options['reason_codes'] : array();
		$source_types      = isset( $options['source_types'] ) && is_array( $options['source_types'] ) ? $options['source_types'] : array();
		$payment_statuses  = isset( $options['payment_statuses'] ) && is_array( $options['payment_statuses'] ) ? $options['payment_statuses'] : array();
		$payment_methods   = isset( $options['payment_methods'] ) && is_array( $options['payment_methods'] ) ? $options['payment_methods'] : array();
		$currency_options  = isset( $options['currency_options'] ) && is_array( $options['currency_options'] ) ? $options['currency_options'] : array();
		$visible_filters   = isset( $options['visible_filters'] ) && is_array( $options['visible_filters'] ) ? $options['visible_filters'] : array();
		$is_custom_range   = isset( $filters['date_range'] ) && 'custom' === $filters['date_range'];
		?>
		<form class="nxtaf-toolbar nxtaf-reports-toolbar" method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr( $page_slug ); ?>" />
			<input type="hidden" name="tab" value="<?php echo esc_attr( $active_tab ); ?>" />
			<input type="hidden" name="nxtaf_reports_filter" value="1" />
			<?php wp_nonce_field( 'nxtaf_filter_reports', 'nxtaf_reports_nonce', false ); ?>

			<div class="nxtaf-toolbar__filters">
				<select id="nxtaf-report-date-range" name="date_range">
					<?php foreach ( $date_presets as $preset_key => $preset_label ) : ?>
						<option value="<?php echo esc_attr( $preset_key ); ?>" <?php selected( isset( $filters['date_range'] ) ? $filters['date_range'] : '', $preset_key ); ?>>
							<?php echo esc_html( $preset_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>

				<div class="nxtaf-reports-toolbar__custom-dates <?php echo esc_attr( $is_custom_range ? 'is-visible' : '' ); ?>" data-custom-dates-wrap <?php echo $is_custom_range ? '' : 'hidden'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static hidden attribute only. ?>>
					<input type="date" name="date_from" value="<?php echo esc_attr( isset( $filters['date_from'] ) ? $filters['date_from'] : '' ); ?>" />
					<input type="date" name="date_to" value="<?php echo esc_attr( isset( $filters['date_to'] ) ? $filters['date_to'] : '' ); ?>" />
				</div>

				<select name="affiliate_id">
					<option value="0"><?php esc_html_e( 'Any affiliate', 'nxt-affiliate' ); ?></option>
					<?php foreach ( $affiliate_options as $affiliate_option ) : ?>
						<option value="<?php echo esc_attr( (string) $affiliate_option['id'] ); ?>" <?php selected( isset( $filters['affiliate_id'] ) ? absint( $filters['affiliate_id'] ) : 0, $affiliate_option['id'] ); ?>>
							<?php echo esc_html( $affiliate_option['label'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>

				<?php if ( ! empty( $visible_filters['status'] ) ) : ?>
					<select name="status">
						<option value=""><?php esc_html_e( 'Any status', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $status_options as $status_key => $status_label ) : ?>
							<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $filters['status'] ) ? $filters['status'] : '', $status_key ); ?>>
								<?php echo esc_html( $status_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>

				<?php if ( ! empty( $visible_filters['reason_code'] ) ) : ?>
					<select name="reason_code">
						<option value=""><?php esc_html_e( 'Any reason code', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $reason_codes as $reason_key => $reason_label ) : ?>
							<option value="<?php echo esc_attr( $reason_key ); ?>" <?php selected( isset( $filters['reason_code'] ) ? $filters['reason_code'] : '', $reason_key ); ?>>
								<?php echo esc_html( $reason_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>

				<?php if ( ! empty( $visible_filters['source_type'] ) ) : ?>
					<select name="source_type">
						<option value=""><?php esc_html_e( 'Any source', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $source_types as $source_key => $source_label ) : ?>
							<option value="<?php echo esc_attr( $source_key ); ?>" <?php selected( isset( $filters['source_type'] ) ? $filters['source_type'] : '', $source_key ); ?>>
								<?php echo esc_html( $source_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>

				<?php if ( ! empty( $visible_filters['currency'] ) ) : ?>
					<select name="currency">
						<?php foreach ( $currency_options as $currency_key => $currency_label ) : ?>
							<option value="<?php echo esc_attr( $currency_key ); ?>" <?php selected( isset( $filters['currency'] ) ? $filters['currency'] : '', $currency_key ); ?>>
								<?php echo esc_html( $currency_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>

				<?php if ( ! empty( $visible_filters['payment_status'] ) ) : ?>
					<select name="payment_status">
						<option value=""><?php esc_html_e( 'Any payment status', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $payment_statuses as $status_key => $status_label ) : ?>
							<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $filters['payment_status'] ) ? $filters['payment_status'] : '', $status_key ); ?>>
								<?php echo esc_html( $status_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>

				<?php if ( ! empty( $visible_filters['payment_method'] ) ) : ?>
					<select name="payment_method">
						<option value=""><?php esc_html_e( 'Any payment method', 'nxt-affiliate' ); ?></option>
						<?php foreach ( $payment_methods as $method_key => $method_label ) : ?>
							<option value="<?php echo esc_attr( $method_key ); ?>" <?php selected( isset( $filters['payment_method'] ) ? $filters['payment_method'] : '', $method_key ); ?>>
								<?php echo esc_html( $method_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>

				<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply Filters', 'nxt-affiliate' ); ?></button>
				<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => $page_slug, 'tab' => $active_tab ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></a>
			</div>
		</form>
		<?php
	}

	/**
	 * Render summary cards.
	 *
	 * @param array $cards Card definitions.
	 * @return void
	 */
	protected static function render_cards( $cards ) {
		if ( empty( $cards ) ) {
			return;
		}
		?>
		<div class="nxtaf-reports-cards">
			<?php foreach ( $cards as $card ) : ?>
				<div class="nxtaf-report-card nxtaf-report-card--<?php echo esc_attr( isset( $card['tone'] ) ? $card['tone'] : 'blue' ); ?>">
					<p class="nxtaf-report-card__label"><?php echo esc_html( isset( $card['label'] ) ? $card['label'] : '' ); ?></p>
					<p class="nxtaf-report-card__value"><?php echo esc_html( isset( $card['value'] ) ? $card['value'] : '' ); ?></p>
					<?php if ( ! empty( $card['description'] ) ) : ?>
						<p class="nxtaf-report-card__description"><?php echo esc_html( $card['description'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render report charts.
	 *
	 * @param array $charts Chart definitions.
	 * @return void
	 */
	protected static function render_charts( $charts ) {
		if ( empty( $charts ) ) {
			return;
		}
		?>
		<div class="nxtaf-reports-charts">
			<?php foreach ( $charts as $chart ) : ?>
				<div class="nxtaf-report-panel nxtaf-report-chart-panel">
					<div class="nxtaf-report-panel__header">
						<h2><?php echo esc_html( isset( $chart['title'] ) ? $chart['title'] : '' ); ?></h2>
						<?php if ( ! empty( $chart['description'] ) ) : ?>
							<p class="description"><?php echo esc_html( $chart['description'] ); ?></p>
						<?php endif; ?>
					</div>
					<div
						class="nxtaf-report-chart"
						data-chart="<?php echo esc_attr( wp_json_encode( isset( $chart['dataset'] ) ? $chart['dataset'] : array() ) ); ?>"
					></div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render report tables.
	 *
	 * @param array $tables Table definitions.
	 * @return void
	 */
	protected static function render_tables( $tables ) {
		if ( empty( $tables ) ) {
			return;
		}
		?>
		<div class="nxtaf-reports-tables">
			<?php foreach ( $tables as $table ) : ?>
				<div class="nxtaf-report-panel">
					<div class="nxtaf-report-panel__header">
						<h2><?php echo esc_html( isset( $table['title'] ) ? $table['title'] : '' ); ?></h2>
					</div>
					<div class="nxtaf-table-wrap">
						<table class="wp-list-table widefat striped table-view-list nxtaf-table nxtaf-report-table">
							<thead>
								<tr>
									<?php foreach ( isset( $table['columns'] ) ? $table['columns'] : array() as $column_label ) : ?>
										<th scope="col"><?php echo esc_html( $column_label ); ?></th>
									<?php endforeach; ?>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $table['rows'] ) ) : ?>
									<tr>
										<td colspan="<?php echo esc_attr( (string) count( isset( $table['columns'] ) ? $table['columns'] : array() ) ); ?>" class="nxtaf-empty-state">
											<?php echo esc_html( isset( $table['empty_message'] ) ? $table['empty_message'] : __( 'No report data is available for the selected filters.', 'nxt-affiliate' ) ); ?>
										</td>
									</tr>
								<?php else : ?>
									<?php foreach ( $table['rows'] as $row ) : ?>
										<tr>
											<?php foreach ( array_keys( isset( $table['columns'] ) ? $table['columns'] : array() ) as $column_key ) : ?>
												<td><?php echo esc_html( isset( $row[ $column_key ] ) ? $row[ $column_key ] : '' ); ?></td>
											<?php endforeach; ?>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Build filter query args for tab URLs.
	 *
	 * @param array $filters Current filters.
	 * @return array<string, mixed>
	 */
	protected static function build_filter_query_args( $filters ) {
		return array(
			'date_range'     => isset( $filters['date_range'] ) ? $filters['date_range'] : 'last_30_days',
			'date_from'      => isset( $filters['date_from'] ) ? $filters['date_from'] : '',
			'date_to'        => isset( $filters['date_to'] ) ? $filters['date_to'] : '',
			'affiliate_id'   => isset( $filters['affiliate_id'] ) ? absint( $filters['affiliate_id'] ) : 0,
			'status'         => isset( $filters['status'] ) ? $filters['status'] : '',
			'reason_code'    => isset( $filters['reason_code'] ) ? $filters['reason_code'] : '',
			'source_type'    => isset( $filters['source_type'] ) ? $filters['source_type'] : '',
			'payment_status' => isset( $filters['payment_status'] ) ? $filters['payment_status'] : '',
			'payment_method' => isset( $filters['payment_method'] ) ? $filters['payment_method'] : '',
			'currency'       => isset( $filters['currency'] ) ? $filters['currency'] : '',
		);
	}
}
