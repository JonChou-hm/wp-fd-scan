<?php
/**
 * The settings tab. $model comes from StockAsOf_Admin::settings_model().
 *
 * @package StockAsOf
 * @var array $model
 */

defined( 'ABSPATH' ) || exit;

$stockasof_s      = $model['settings'];
$stockasof_counts = $model['meta_counts'];
$stockasof_years  = array(
	1  => __( '1 year', 'stockasof' ),
	2  => __( '2 years', 'stockasof' ),
	3  => __( '3 years', 'stockasof' ),
	5  => __( '5 years', 'stockasof' ),
	7  => __( '7 years', 'stockasof' ),
	10 => __( '10 years', 'stockasof' ),
	0  => __( 'Always', 'stockasof' ),
);
$stockasof_found  = function ( $key ) use ( $stockasof_counts ) {
	$n = isset( $stockasof_counts[ $key ] ) ? (int) $stockasof_counts[ $key ] : 0;
	/* translators: %s: number of products. */
	return 0 === $n ? __( 'not found on any product', 'stockasof' ) : sprintf( _n( 'found on %s product', 'found on %s products', $n, 'stockasof' ), number_format_i18n( $n ) );
};
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="stockasof-settings">
	<input type="hidden" name="action" value="stockasof_save_settings" />
	<?php wp_nonce_field( 'stockasof_save_settings', 'stockasof_save_settings_nonce' ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="stockasof-check-time"><?php esc_html_e( 'Daily check at', 'stockasof' ); ?></label></th>
			<td>
				<select id="stockasof-check-time" name="check_time" aria-describedby="stockasof-check-time-help">
					<?php foreach ( StockAsOf_Settings::time_choices() as $stockasof_t ) : ?>
						<option value="<?php echo esc_attr( $stockasof_t ); ?>" <?php selected( $stockasof_s['check_time'], $stockasof_t ); ?>><?php echo esc_html( $stockasof_t ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description" id="stockasof-check-time-help">
					<?php
					/* translators: %s: the store's time zone. */
					echo esc_html( sprintf( __( 'Store time (%s). StockAsOf records each stock change as it happens; once a day it also checks every product, to catch changes made some other way and changes of cost.', 'stockasof' ), $model['tz_label'] ) );
					?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="stockasof-keep"><?php esc_html_e( 'Keep history for', 'stockasof' ); ?></label></th>
			<td>
				<select id="stockasof-keep" name="keep_years" aria-describedby="stockasof-keep-help">
					<?php foreach ( $stockasof_years as $stockasof_y => $stockasof_label ) : ?>
						<option value="<?php echo esc_attr( (string) $stockasof_y ); ?>" <?php selected( (int) $stockasof_s['keep_years'], $stockasof_y ); ?>><?php echo esc_html( $stockasof_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description" id="stockasof-keep-help"><?php esc_html_e( 'Older changes are deleted after each daily check, but every product keeps its last value from before, so its stock on any kept day is still right. StockAsOf stores only changes, so history stays small.', 'stockasof' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="stockasof-key"><?php esc_html_e( 'Your own cost field', 'stockasof' ); ?></label></th>
			<td>
				<input type="text" id="stockasof-key" name="cost_meta_key" class="regular-text code" value="<?php echo esc_attr( $stockasof_s['cost_meta_key'] ); ?>" pattern="[A-Za-z0-9_\-]{1,100}" aria-describedby="stockasof-key-help" spellcheck="false" autocomplete="off" />
				<p class="description" id="stockasof-key-help"><?php esc_html_e( 'Optional. If you keep what each unit cost you in a product field (custom field) of your own, enter its name here, for example _purchase_price. Letters, digits, underscores and hyphens only.', 'stockasof' ); ?></p>
			</td>
		</tr>
	</table>
	<?php submit_button( __( 'Save settings', 'stockasof' ) ); ?>
</form>

<h2><?php esc_html_e( 'Where unit costs come from', 'stockasof' ); ?></h2>
<p><?php esc_html_e( 'StockAsOf takes the first of these that has a cost above zero. A variation without a cost of its own takes its parent product\'s.', 'stockasof' ); ?></p>
<ol class="stockasof-sources">
	<li>
		<?php esc_html_e( 'WooCommerce\'s own cost of goods', 'stockasof' ); ?>:
		<strong><?php echo esc_html( $model['core_enabled'] ? __( 'on', 'stockasof' ) : __( 'off (WooCommerce, Settings, Advanced, Features)', 'stockasof' ) ); ?></strong>
	</li>
	<?php if ( '' !== $stockasof_s['cost_meta_key'] ) : ?>
		<li>
			<?php
			/* translators: %s: a field name. */
			echo esc_html( sprintf( __( 'Your own cost field, %s', 'stockasof' ), $stockasof_s['cost_meta_key'] ) );
			?>
			: <?php echo esc_html( $stockasof_found( $stockasof_s['cost_meta_key'] ) ); ?>
		</li>
	<?php endif; ?>
	<li><?php esc_html_e( 'The Cost of Goods plugin\'s field (_wc_cog_cost)', 'stockasof' ); ?>: <?php echo esc_html( $stockasof_found( '_wc_cog_cost' ) ); ?></li>
	<li><?php esc_html_e( 'The Cost of Goods for WooCommerce plugin\'s field (_alg_wc_cog_cost)', 'stockasof' ); ?>: <?php echo esc_html( $stockasof_found( '_alg_wc_cog_cost' ) ); ?></li>
	<li>
		<?php esc_html_e( 'StockAsOf\'s own field, "Cost for stock value", on each product\'s Inventory tab', 'stockasof' ); ?>
		<?php if ( $model['core_enabled'] ) : ?>
			<?php esc_html_e( '(hidden while WooCommerce\'s own cost of goods is on; use that field instead)', 'stockasof' ); ?>
		<?php endif; ?>
	</li>
</ol>

<h2><?php esc_html_e( 'Status', 'stockasof' ); ?></h2>
<dl class="stockasof-status">
	<div>
		<dt><?php esc_html_e( 'Recording since', 'stockasof' ); ?></dt>
		<dd><?php echo esc_html( null === $model['started_at'] ? __( 'Not yet', 'stockasof' ) : StockAsOf_Admin::time_label( StockAsOf_Dates::utc( $model['started_at'] ) ) ); ?></dd>
	</div>
	<div>
		<dt><?php esc_html_e( 'Last check of every product', 'stockasof' ); ?></dt>
		<dd>
			<?php
			if ( null === $model['last'] ) {
				esc_html_e( 'None yet', 'stockasof' );
			} else {
				/* translators: 1: date and time, 2: number of products checked, 3: number of changes written. */
				echo esc_html( sprintf( __( '%1$s: %2$s products checked, %3$s changes written', 'stockasof' ), StockAsOf_Admin::time_label( StockAsOf_Dates::utc( $model['last']['at'] ) ), number_format_i18n( $model['last']['checked'] ), number_format_i18n( $model['last']['written'] ) ) );
			}
			?>
		</dd>
	</div>
	<div>
		<dt><?php esc_html_e( 'Next daily check', 'stockasof' ); ?></dt>
		<dd><?php echo esc_html( null === $model['next'] ? __( 'Not scheduled yet (it is scheduled when this page loads with WooCommerce active)', 'stockasof' ) : StockAsOf_Admin::time_label( StockAsOf_Dates::utc( $model['next'] ) ) ); ?></dd>
	</div>
	<?php if ( null !== $model['running'] ) : ?>
		<div>
			<dt><?php esc_html_e( 'Check in progress', 'stockasof' ); ?></dt>
			<dd>
				<?php
				/* translators: %s: number of products checked so far. */
				echo esc_html( sprintf( __( '%s products checked so far', 'stockasof' ), number_format_i18n( $model['running']['checked'] ) ) );
				?>
			</dd>
		</div>
	<?php endif; ?>
	<div>
		<dt><?php esc_html_e( 'History rows stored', 'stockasof' ); ?></dt>
		<dd><?php echo esc_html( number_format_i18n( $model['rows'] ) ); ?></dd>
	</div>
</dl>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="stockasof_check_now" />
	<?php wp_nonce_field( 'stockasof_check_now', 'stockasof_check_now_nonce' ); ?>
	<button type="submit" class="button"><?php esc_html_e( 'Check every product now', 'stockasof' ); ?></button>
</form>

<h2><?php esc_html_e( 'Removing StockAsOf', 'stockasof' ); ?></h2>
<p><?php esc_html_e( 'Deactivating StockAsOf pauses recording; the report then says which days may be out of date. Deleting it deletes its whole history and its cost field. Download the CSV files you need first.', 'stockasof' ); ?></p>
