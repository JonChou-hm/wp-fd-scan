<?php
/**
 * Jedna tabela tygodnia (7 kolumn).
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderuje markup tabeli tygodnia.
 *
 * @param array $args {
 *     @type string              $table_class CSS klasy dodatkowe dla table.
 *     @type string              $aria_label  Etykieta aria dla table.
 *     @type array<int, mixed>   $columns     Kolumny z DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::get_week_columns.
 *     @type array<string, mixed> $by_day     Grupa wpisów po dniu Y-m-d.
 * }
 * @return void
 */
function DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_render_week_table_markup( array $args ) {
	$table_class = isset( $args['table_class'] ) ? (string) $args['table_class'] : '';
	$aria_label  = isset( $args['aria_label'] ) ? (string) $args['aria_label'] : '';
	$columns     = isset( $args['columns'] ) && is_array( $args['columns'] ) ? $args['columns'] : array();
	$by_day      = isset( $args['by_day'] ) && is_array( $args['by_day'] ) ? $args['by_day'] : array();
	?>
<table class="widefat dpc-week-table<?php echo $table_class ? ' ' . esc_attr( $table_class ) : ''; ?>" role="table"<?php echo '' !== $aria_label ? ' aria-label="' . esc_attr( $aria_label ) . '"' : ''; ?>>
	<thead>
	<tr>
	<?php
	foreach ( $columns as $kp_col ) :
		$kp_day         = $kp_col['key'];
		$kp_is_today_th = ( wp_date( 'Y-m-d', time(), wp_timezone() ) === $kp_day );
		?>
		<th scope="col" class="dpc-th<?php echo $kp_is_today_th ? ' dpc-th--today' : ''; ?>">
			<div class="dpc-th-inner">
				<span class="dpc-dow"><?php echo esc_html( $kp_col['label_short'] ); ?></span>
				<span class="dpc-dom"><?php echo esc_html( $kp_col['date_label'] ); ?></span>
			</div>
		</th>
	<?php endforeach; ?>
	</tr>
	</thead>
	<tbody>
	<tr>
	<?php
	foreach ( $columns as $kp_col ) :
		$kp_day         = $kp_col['key'];
		$kp_items       = isset( $by_day[ $kp_day ] ) ? $by_day[ $kp_day ] : array();
		$kp_is_today_td = ( wp_date( 'Y-m-d', time(), wp_timezone() ) === $kp_day );
		?>
		<td class="dpc-td<?php echo $kp_is_today_td ? ' dpc-td--today' : ''; ?>" data-dpc-day="<?php echo esc_attr( $kp_day ); ?>">
			<div class="dpc-col-body" data-dpc-day="<?php echo esc_attr( $kp_day ); ?>" tabindex="0" aria-label="<?php echo esc_attr( $kp_col['label_short'] . ' ' . $kp_col['date_label'] ); ?>">
				<?php if ( empty( $kp_items ) ) : ?>
					<p class="dpc-empty">—</p>
				<?php else : ?>
					<?php
					foreach ( $kp_items as $kp_p ) {
						if ( $kp_p instanceof WP_Post ) {
							DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Item_Render::article( $kp_p, (string) $kp_day, false );
						}
					}
					?>
				<?php endif; ?>
			</div>
		</td>
	<?php endforeach; ?>
	</tr>
	</tbody>
</table>
	<?php
}
