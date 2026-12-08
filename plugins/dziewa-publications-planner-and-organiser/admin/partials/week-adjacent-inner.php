<?php
/**
 * Zawartość panelu podglądu tygodnia (pasek + tabela) — wspólne dla szablonu i REST.
 *
 * Zmienne: $label_week_ui, $url_jump, $aria_table, $frame_title, $columns, $by_day.
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/week-table.php';
?>
<div class="dpc-week-panel__bar">
	<span class="dpc-week-panel__lbl"><?php echo esc_html( $label_week_ui ); ?></span>
	<a class="button button-small" href="<?php echo esc_url( $url_jump ); ?>"><?php echo esc_html( __('Go to this week', 'dziewa-publications-planner-and-organiser') ); ?></a>
</div>
<div class="dpc-week-strip dpc-week-strip--preview">
	<div
		class="dpc-preview-week-frame"
		title="<?php echo esc_attr( $frame_title ); ?>"
	>
		<div class="dpc-week-outer">
		<?php
		DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_render_week_table_markup(
			array(
				'table_class' => 'dpc-week-table--preview',
				'aria_label'  => $aria_table,
				'columns'     => $columns,
				'by_day'      => $by_day,
			)
		);
		?>
		</div>
	</div>
</div>
