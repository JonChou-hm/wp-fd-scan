<?php
/**
 * The report tab. $model comes from StockAsOf_Admin::report_model().
 *
 * @package StockAsOf
 * @var array $model
 */

defined( 'ABSPATH' ) || exit;

$stockasof_r       = $model['result'];
$stockasof_sum     = $stockasof_r['summary'];
$stockasof_day     = StockAsOf_Admin::day_label( $model['day'] );
$stockasof_has_set = in_array( $stockasof_r['mode'], array( 'recorded', 'estimate' ), true ) && $stockasof_sum['products'] > 0;
$stockasof_link    = function ( array $args ) use ( $model ) {
	return StockAsOf_Admin::url(
		array_merge(
			array(
				'date'    => $model['day'],
				's'       => '' === $model['search'] ? null : $model['search'],
				'nocost'  => $model['no_cost'] ? 1 : null,
				'orderby' => $model['orderby'],
				'order'   => $model['order'],
			),
			$args
		)
	);
};
?>
<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="stockasof-filters">
	<input type="hidden" name="page" value="<?php echo esc_attr( StockAsOf_Admin::PAGE ); ?>" />
	<div class="stockasof-field">
		<label for="stockasof-date"><?php esc_html_e( 'Date', 'stockasof' ); ?></label>
		<input type="date" id="stockasof-date" name="date" value="<?php echo esc_attr( $model['day'] ); ?>" max="<?php echo esc_attr( $model['today'] ); ?>" required aria-describedby="stockasof-date-help" />
	</div>
	<div class="stockasof-field">
		<label for="stockasof-search"><?php esc_html_e( 'Search by name or SKU', 'stockasof' ); ?></label>
		<input type="search" id="stockasof-search" name="s" value="<?php echo esc_attr( $model['search'] ); ?>" />
	</div>
	<div class="stockasof-field stockasof-check">
		<input type="checkbox" id="stockasof-nocost" name="nocost" value="1" <?php checked( $model['no_cost'] ); ?> />
		<label for="stockasof-nocost"><?php esc_html_e( 'Only products without a cost', 'stockasof' ); ?></label>
	</div>
	<div class="stockasof-field">
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Show', 'stockasof' ); ?></button>
	</div>
	<p id="stockasof-date-help" class="description stockasof-help">
		<?php
		/* translators: %s: the store's time zone, such as "Europe/London". */
		echo esc_html( sprintf( __( 'Stock at the end of that day, in the store\'s time zone (%s).', 'stockasof' ), $model['tz_label'] ) );
		?>
	</p>
</form>

<nav class="stockasof-quick" aria-label="<?php esc_attr_e( 'Recent month ends', 'stockasof' ); ?>">
	<span class="stockasof-quick-label"><?php esc_html_e( 'Month ends:', 'stockasof' ); ?></span>
	<ul>
		<?php foreach ( $model['quick'] as $stockasof_end ) : ?>
			<li><a href="<?php echo esc_url( StockAsOf_Admin::url( array( 'date' => $stockasof_end ) ) ); ?>"<?php echo $stockasof_end === $model['day'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( StockAsOf_Admin::day_label( $stockasof_end ) ); ?></a></li>
		<?php endforeach; ?>
	</ul>
</nav>

<?php if ( $model['invalid'] ) : ?>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'That date was not valid, so today is shown.', 'stockasof' ); ?></p></div>
<?php endif; ?>

<?php if ( 'future' === $stockasof_r['mode'] ) : ?>
	<div class="notice notice-info inline"><p><?php esc_html_e( 'That day has not ended yet. Pick today or an earlier day.', 'stockasof' ); ?></p></div>
<?php elseif ( 'before' === $stockasof_r['mode'] ) : ?>
	<div class="notice notice-info inline">
		<p>
			<?php
			if ( null === $stockasof_r['started_day'] ) {
				esc_html_e( 'StockAsOf has not recorded anything yet. Its first check runs in the background shortly after it is switched on.', 'stockasof' );
			} else {
				/* translators: %s: the day StockAsOf began recording. */
				echo esc_html( sprintf( __( 'StockAsOf began recording on %s, so it has no record of earlier days. WooCommerce itself keeps only today\'s stock.', 'stockasof' ), StockAsOf_Admin::day_label( $stockasof_r['started_day'] ) ) );
			}
			?>
		</p>
		<?php if ( ! empty( $model['estimate_days'] ) ) : ?>
			<p><?php esc_html_e( 'Estimated month ends before that:', 'stockasof' ); ?></p>
			<ul class="stockasof-estimate-days">
				<?php foreach ( array_slice( $model['estimate_days'], 0, 24 ) as $stockasof_est ) : ?>
					<li><a href="<?php echo esc_url( StockAsOf_Admin::url( array( 'date' => $stockasof_est ) ) ); ?>"><?php echo esc_html( StockAsOf_Admin::day_label( $stockasof_est ) ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php if ( $model['show_pro'] ) : ?>
		<div class="stockasof-pro">
			<p>
				<?php esc_html_e( 'Need month ends from before you installed StockAsOf? StockAsOf Pro, a paid add-on, estimates them from your WooCommerce order notes, marked as estimates, and can email each month-end file to your accountant.', 'stockasof' ); ?>
				<a href="<?php echo esc_url( StockAsOf_Admin::PRO_URL ); ?>"><?php esc_html_e( 'About StockAsOf Pro', 'stockasof' ); ?></a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="stockasof_hide_pro" />
				<?php wp_nonce_field( 'stockasof_hide_pro', 'stockasof_hide_pro_nonce' ); ?>
				<button type="submit" class="button-link"><?php esc_html_e( 'Do not show this again', 'stockasof' ); ?></button>
			</form>
		</div>
	<?php endif; ?>
<?php endif; ?>

<?php if ( 'estimate' === $stockasof_r['mode'] ) : ?>
	<div class="notice notice-warning inline">
		<p><strong><?php esc_html_e( 'These are estimates, not records.', 'stockasof' ); ?></strong> <?php esc_html_e( 'StockAsOf Pro worked them out from your order notes, which show each product\'s stock before and after each order. Stock you received or changed by hand is only seen when a later order shows the new level; rows where that happened say so. Costs are the ones recorded on the first day of recording.', 'stockasof' ); ?></p>
	</div>
<?php endif; ?>

<?php foreach ( $stockasof_r['off'] as $stockasof_off ) : ?>
	<div class="notice notice-warning inline">
		<p>
			<?php
			if ( null === $stockasof_off[1] ) {
				/* translators: %s: date and time StockAsOf was switched off. */
				echo esc_html( sprintf( __( 'StockAsOf has been switched off since %s. Changes made since then are not in these values.', 'stockasof' ), StockAsOf_Admin::time_label( StockAsOf_Dates::utc( $stockasof_off[0] ) ) ) );
			} else {
				/* translators: 1: date and time StockAsOf was switched off, 2: when it was switched on again. */
				echo esc_html( sprintf( __( 'StockAsOf was switched off from %1$s to %2$s. Changes made in that time are not in these values.', 'stockasof' ), StockAsOf_Admin::time_label( StockAsOf_Dates::utc( $stockasof_off[0] ) ), StockAsOf_Admin::time_label( StockAsOf_Dates::utc( $stockasof_off[1] ) ) ) );
			}
			?>
		</p>
	</div>
<?php endforeach; ?>

<?php if ( 'recorded' === $stockasof_r['mode'] && $stockasof_r['started_day'] === $model['day'] && null !== $model['started_at'] ) : ?>
	<div class="notice notice-info inline">
		<p>
			<?php
			/* translators: %s: date and time recording began. */
			echo esc_html( sprintf( __( 'Recording began on this day, at %s. Values are as recorded then and after.', 'stockasof' ), StockAsOf_Admin::time_label( StockAsOf_Dates::utc( $model['started_at'] ) ) ) );
			?>
		</p>
	</div>
<?php endif; ?>

<?php if ( $stockasof_has_set ) : ?>
	<section class="stockasof-summary" aria-labelledby="stockasof-summary-title">
		<h2 id="stockasof-summary-title">
			<?php
			/* translators: %s: a date. */
			echo esc_html( sprintf( __( 'Stock value at the end of %s', 'stockasof' ), $stockasof_day ) );
			?>
		</h2>
		<dl class="stockasof-totals">
			<div>
				<dt><?php esc_html_e( 'Total value', 'stockasof' ); ?></dt>
				<dd><?php echo wp_kses_post( StockAsOf_Admin::money( $stockasof_sum['value'] ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Units in stock', 'stockasof' ); ?></dt>
				<dd><?php echo esc_html( StockAsOf_Admin::qty( $stockasof_sum['units'] ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Products', 'stockasof' ); ?></dt>
				<dd><?php echo esc_html( number_format_i18n( $stockasof_sum['products'] ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Without a cost', 'stockasof' ); ?></dt>
				<dd>
					<?php echo esc_html( number_format_i18n( $stockasof_sum['no_cost'] ) ); ?>
					<?php if ( $stockasof_sum['no_cost'] > 0 && ! $model['no_cost'] ) : ?>
						<a class="stockasof-small" href="<?php echo esc_url( $stockasof_link( array( 'nocost' => 1 ) ) ); ?>"><?php esc_html_e( 'Show them', 'stockasof' ); ?></a>
					<?php endif; ?>
				</dd>
			</div>
		</dl>
		<p class="description">
			<?php esc_html_e( 'Value is the quantity times the unit cost recorded at the time. Products without a cost are not in the total. Negative quantities (backorders) count as zero.', 'stockasof' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="stockasof-export">
			<input type="hidden" name="action" value="stockasof_export" />
			<input type="hidden" name="date" value="<?php echo esc_attr( $model['day'] ); ?>" />
			<?php wp_nonce_field( 'stockasof_export', 'stockasof_export_nonce' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Download CSV for this day', 'stockasof' ); ?></button>
		</form>
	</section>

	<?php
	$stockasof_cols = array(
		'name'  => __( 'Product', 'stockasof' ),
		'sku'   => __( 'SKU', 'stockasof' ),
		'qty'   => __( 'Quantity', 'stockasof' ),
		'cost'  => __( 'Unit cost', 'stockasof' ),
		'value' => __( 'Value', 'stockasof' ),
		'at'    => __( 'Recorded', 'stockasof' ),
	);
	$stockasof_sortable = array( 'name', 'qty', 'value' );
	$stockasof_page     = $model['page'];
	?>
	<h2 id="stockasof-products-title"><?php esc_html_e( 'Products', 'stockasof' ); ?></h2>
	<?php if ( 0 === $stockasof_page['total'] ) : ?>
		<p><?php esc_html_e( 'No products match.', 'stockasof' ); ?></p>
	<?php else : ?>
		<p class="stockasof-count">
			<?php
			/* translators: 1: number of products, 2: page number, 3: number of pages. */
			echo esc_html( sprintf( _n( '%1$s product, page %2$s of %3$s', '%1$s products, page %2$s of %3$s', $stockasof_page['total'], 'stockasof' ), number_format_i18n( $stockasof_page['total'] ), number_format_i18n( $stockasof_page['page'] ), number_format_i18n( $stockasof_page['pages'] ) ) );
			?>
		</p>
		<div class="stockasof-table-wrap" role="region" aria-labelledby="stockasof-table-caption" tabindex="0">
			<table class="widefat striped stockasof-table">
				<caption id="stockasof-table-caption">
					<?php
					/* translators: %s: a date. */
					echo esc_html( sprintf( __( 'Products at the end of %s', 'stockasof' ), $stockasof_day ) );
					?>
				</caption>
				<thead>
					<tr>
						<?php foreach ( $stockasof_cols as $stockasof_key => $stockasof_label ) : ?>
							<?php
							$stockasof_num    = in_array( $stockasof_key, array( 'qty', 'cost', 'value' ), true );
							$stockasof_sorted = ( $model['orderby'] === $stockasof_key );
							$stockasof_aria   = $stockasof_sorted ? ( 'asc' === $model['order'] ? ' aria-sort="ascending"' : ' aria-sort="descending"' ) : '';
							?>
							<th scope="col" class="<?php echo $stockasof_num ? 'num' : ''; ?>"<?php echo $stockasof_aria; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute. ?>>
								<?php if ( in_array( $stockasof_key, $stockasof_sortable, true ) ) : ?>
									<?php
									$stockasof_next = ( $stockasof_sorted && 'asc' === $model['order'] ) ? 'desc' : 'asc';
									if ( ! $stockasof_sorted && 'name' !== $stockasof_key ) {
										$stockasof_next = 'desc';
									}
									?>
									<a href="<?php echo esc_url( $stockasof_link( array( 'orderby' => $stockasof_key, 'order' => $stockasof_next, 'paged' => null ) ) ); ?>">
										<?php echo esc_html( $stockasof_label ); ?>
										<span class="screen-reader-text">
											<?php
											if ( 'name' === $stockasof_key ) {
												echo esc_html( 'asc' === $stockasof_next ? __( '(sort A to Z)', 'stockasof' ) : __( '(sort Z to A)', 'stockasof' ) );
											} else {
												echo esc_html( 'asc' === $stockasof_next ? __( '(sort low to high)', 'stockasof' ) : __( '(sort high to low)', 'stockasof' ) );
											}
											?>
										</span>
									</a>
								<?php else : ?>
									<?php echo esc_html( $stockasof_label ); ?>
								<?php endif; ?>
							</th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $stockasof_page['rows'] as $stockasof_row ) : ?>
						<tr>
							<th scope="row">
								<?php echo esc_html( '' === $stockasof_row['name'] ? '#' . $stockasof_row['product_id'] : $stockasof_row['name'] ); ?>
								<?php if ( 'estimate' === $stockasof_row['kind'] ) : ?>
									<span class="stockasof-tag"><?php esc_html_e( 'Estimate', 'stockasof' ); ?></span>
								<?php endif; ?>
								<?php if ( ! empty( $stockasof_row['note'] ) ) : ?>
									<span class="stockasof-note"><?php echo esc_html( $stockasof_row['note'] ); ?></span>
								<?php endif; ?>
							</th>
							<td><?php echo esc_html( $stockasof_row['sku'] ); ?></td>
							<td class="num">
								<?php echo esc_html( StockAsOf_Admin::qty( $stockasof_row['qty'] ) ); ?>
								<?php if ( $stockasof_row['negative'] ) : ?>
									<span class="stockasof-note"><?php esc_html_e( 'Backordered: counts as zero', 'stockasof' ); ?></span>
								<?php endif; ?>
							</td>
							<td class="num">
								<?php if ( $stockasof_row['no_cost'] ) : ?>
									<span class="stockasof-missing"><?php esc_html_e( 'No cost', 'stockasof' ); ?></span>
								<?php else : ?>
									<?php echo wp_kses_post( StockAsOf_Admin::money( (float) $stockasof_row['unit_cost'] ) ); ?>
									<span class="stockasof-note"><?php echo esc_html( StockAsOf_Costs::label( (string) $stockasof_row['cost_source'] ) ); ?></span>
								<?php endif; ?>
							</td>
							<td class="num"><?php echo null === $stockasof_row['value'] ? '<span class="stockasof-missing">' . esc_html__( 'Not counted', 'stockasof' ) . '</span>' : wp_kses_post( StockAsOf_Admin::money( $stockasof_row['value'] ) ); ?></td>
							<td><?php echo esc_html( StockAsOf_Admin::time_label( (string) $stockasof_row['recorded_at'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php if ( $stockasof_page['pages'] > 1 ) : ?>
			<nav class="stockasof-pages" aria-label="<?php esc_attr_e( 'Pages of products', 'stockasof' ); ?>">
				<?php if ( $stockasof_page['page'] > 1 ) : ?>
					<a class="button" href="<?php echo esc_url( $stockasof_link( array( 'paged' => $stockasof_page['page'] - 1 ) ) ); ?>"><?php esc_html_e( 'Previous page', 'stockasof' ); ?></a>
				<?php endif; ?>
				<span>
					<?php
					/* translators: 1: page number, 2: number of pages. */
					echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'stockasof' ), number_format_i18n( $stockasof_page['page'] ), number_format_i18n( $stockasof_page['pages'] ) ) );
					?>
				</span>
				<?php if ( $stockasof_page['page'] < $stockasof_page['pages'] ) : ?>
					<a class="button" href="<?php echo esc_url( $stockasof_link( array( 'paged' => $stockasof_page['page'] + 1 ) ) ); ?>"><?php esc_html_e( 'Next page', 'stockasof' ); ?></a>
				<?php endif; ?>
			</nav>
		<?php endif; ?>
	<?php endif; ?>
<?php elseif ( in_array( $stockasof_r['mode'], array( 'recorded', 'estimate' ), true ) ) : ?>
	<p class="stockasof-empty"><?php esc_html_e( 'No products held stock at the end of that day. StockAsOf records products and variations whose "Manage stock" box is ticked.', 'stockasof' ); ?></p>
<?php endif; ?>
