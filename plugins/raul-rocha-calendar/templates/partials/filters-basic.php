<?php
/**
 * Basic filters partial.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raul_rocha_calendar_settings       = isset( $raul_rocha_calendar_settings ) && is_array( $raul_rocha_calendar_settings ) ? $raul_rocha_calendar_settings : array();
$raul_rocha_calendar_filters        = isset( $raul_rocha_calendar_filters ) && is_array( $raul_rocha_calendar_filters ) ? $raul_rocha_calendar_filters : array();
$raul_rocha_calendar_filter_options = isset( $raul_rocha_calendar_filter_options ) && is_array( $raul_rocha_calendar_filter_options ) ? $raul_rocha_calendar_filter_options : array();
$raul_rocha_calendar_names          = isset( $raul_rocha_calendar_filter_options['field_names'] ) && is_array( $raul_rocha_calendar_filter_options['field_names'] ) ? $raul_rocha_calendar_filter_options['field_names'] : array();
$raul_rocha_calendar_categories     = isset( $raul_rocha_calendar_filter_options['categories'] ) && is_array( $raul_rocha_calendar_filter_options['categories'] ) ? $raul_rocha_calendar_filter_options['categories'] : array();
$raul_rocha_calendar_types          = isset( $raul_rocha_calendar_filter_options['types'] ) && is_array( $raul_rocha_calendar_filter_options['types'] ) ? $raul_rocha_calendar_filter_options['types'] : array();
$raul_rocha_calendar_periods        = isset( $raul_rocha_calendar_filter_options['periods'] ) && is_array( $raul_rocha_calendar_filter_options['periods'] ) ? $raul_rocha_calendar_filter_options['periods'] : array();
$raul_rocha_calendar_preserved      = isset( $raul_rocha_calendar_filter_options['preserved_query_args'] ) && is_array( $raul_rocha_calendar_filter_options['preserved_query_args'] ) ? $raul_rocha_calendar_filter_options['preserved_query_args'] : array();
$raul_rocha_calendar_calendar_id    = absint( $raul_rocha_calendar_settings['id'] ?? 0 );
$raul_rocha_calendar_keyword        = (string) ( $raul_rocha_calendar_filters['keyword'] ?? '' );
$raul_rocha_calendar_category_id    = absint( $raul_rocha_calendar_filters['category_id'] ?? 0 );
$raul_rocha_calendar_type           = (string) ( $raul_rocha_calendar_filters['type'] ?? '' );
$raul_rocha_calendar_period         = (string) ( $raul_rocha_calendar_filters['period'] ?? '' );

if ( empty( $raul_rocha_calendar_names ) ) {
	return;
}
?>

<form class="rrcal-filters" method="get">
	<?php foreach ( $raul_rocha_calendar_preserved as $raul_rocha_calendar_preserved_key => $raul_rocha_calendar_preserved_value ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $raul_rocha_calendar_preserved_key ); ?>" value="<?php echo esc_attr( $raul_rocha_calendar_preserved_value ); ?>">
	<?php endforeach; ?>

	<input type="hidden" name="<?php echo esc_attr( $raul_rocha_calendar_names['calendar'] ?? 'rrcal_filter_calendar' ); ?>" value="<?php echo esc_attr( $raul_rocha_calendar_calendar_id ); ?>">

	<div class="rrcal-filter-keyword">
		<label for="rrcal-filter-keyword-<?php echo esc_attr( $raul_rocha_calendar_calendar_id ); ?>"><?php esc_html_e( 'Search event', 'raul-rocha-calendar' ); ?></label>
		<input type="search" id="rrcal-filter-keyword-<?php echo esc_attr( $raul_rocha_calendar_calendar_id ); ?>" name="<?php echo esc_attr( $raul_rocha_calendar_names['keyword'] ?? 'rrcal_keyword' ); ?>" value="<?php echo esc_attr( $raul_rocha_calendar_keyword ); ?>">
	</div>

	<div class="rrcal-filter-category">
		<label for="rrcal-filter-category-<?php echo esc_attr( $raul_rocha_calendar_calendar_id ); ?>"><?php esc_html_e( 'Category', 'raul-rocha-calendar' ); ?></label>
		<select id="rrcal-filter-category-<?php echo esc_attr( $raul_rocha_calendar_calendar_id ); ?>" name="<?php echo esc_attr( $raul_rocha_calendar_names['category'] ?? 'rrcal_category' ); ?>">
			<option value="0"><?php esc_html_e( 'All categories', 'raul-rocha-calendar' ); ?></option>
			<?php foreach ( $raul_rocha_calendar_categories as $raul_rocha_calendar_category ) : ?>
				<?php if ( ! $raul_rocha_calendar_category instanceof WP_Term ) : ?>
					<?php continue; ?>
				<?php endif; ?>
				<option value="<?php echo esc_attr( $raul_rocha_calendar_category->term_id ); ?>" <?php selected( $raul_rocha_calendar_category_id, $raul_rocha_calendar_category->term_id ); ?>>
					<?php echo esc_html( $raul_rocha_calendar_category->name ); ?>
				</option>
			<?php endforeach; ?>
		</select>
	</div>

	<div class="rrcal-filter-type">
		<label for="rrcal-filter-type-<?php echo esc_attr( $raul_rocha_calendar_calendar_id ); ?>"><?php esc_html_e( 'Event type', 'raul-rocha-calendar' ); ?></label>
		<select id="rrcal-filter-type-<?php echo esc_attr( $raul_rocha_calendar_calendar_id ); ?>" name="<?php echo esc_attr( $raul_rocha_calendar_names['type'] ?? 'rrcal_type' ); ?>">
			<option value=""><?php esc_html_e( 'All types', 'raul-rocha-calendar' ); ?></option>
			<?php foreach ( $raul_rocha_calendar_types as $raul_rocha_calendar_type_value => $raul_rocha_calendar_type_label ) : ?>
				<option value="<?php echo esc_attr( $raul_rocha_calendar_type_value ); ?>" <?php selected( $raul_rocha_calendar_type, $raul_rocha_calendar_type_value ); ?>>
					<?php echo esc_html( $raul_rocha_calendar_type_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
	</div>

	<div class="rrcal-filter-period">
		<label for="rrcal-filter-period-<?php echo esc_attr( $raul_rocha_calendar_calendar_id ); ?>"><?php esc_html_e( 'Period', 'raul-rocha-calendar' ); ?></label>
		<select id="rrcal-filter-period-<?php echo esc_attr( $raul_rocha_calendar_calendar_id ); ?>" name="<?php echo esc_attr( $raul_rocha_calendar_names['period'] ?? 'rrcal_period' ); ?>">
			<?php foreach ( $raul_rocha_calendar_periods as $raul_rocha_calendar_period_value => $raul_rocha_calendar_period_label ) : ?>
				<option value="<?php echo esc_attr( $raul_rocha_calendar_period_value ); ?>" <?php selected( $raul_rocha_calendar_period, $raul_rocha_calendar_period_value ); ?>>
					<?php echo esc_html( $raul_rocha_calendar_period_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
	</div>

	<div class="rrcal-filter-submit">
		<button type="submit"><?php esc_html_e( 'Filter', 'raul-rocha-calendar' ); ?></button>
	</div>
</form>
