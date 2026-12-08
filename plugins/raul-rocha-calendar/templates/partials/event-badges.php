<?php
/**
 * Event badges partial.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raul_rocha_calendar_event      = isset( $raul_rocha_calendar_event ) && is_array( $raul_rocha_calendar_event ) ? $raul_rocha_calendar_event : array();
$raul_rocha_calendar_categories = isset( $raul_rocha_calendar_event['category_names'] ) && is_array( $raul_rocha_calendar_event['category_names'] ) ? $raul_rocha_calendar_event['category_names'] : array();

if ( empty( $raul_rocha_calendar_categories ) ) {
	return;
}
?>

<div class="rrcal-card-category">
	<?php foreach ( $raul_rocha_calendar_categories as $raul_rocha_calendar_category_name ) : ?>
		<?php $raul_rocha_calendar_category_name = sanitize_text_field( (string) $raul_rocha_calendar_category_name ); ?>
		<?php if ( '' === $raul_rocha_calendar_category_name ) : ?>
			<?php continue; ?>
		<?php endif; ?>
		<span class="rrcal-badge"><?php echo esc_html( $raul_rocha_calendar_category_name ); ?></span>
	<?php endforeach; ?>
</div>
