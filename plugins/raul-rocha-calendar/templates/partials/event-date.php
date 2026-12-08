<?php
/**
 * Event date partial.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raul_rocha_calendar_event      = isset( $raul_rocha_calendar_event ) && is_array( $raul_rocha_calendar_event ) ? $raul_rocha_calendar_event : array();
$raul_rocha_calendar_date_label = (string) ( $raul_rocha_calendar_event['date_label'] ?? '' );
$raul_rocha_calendar_start_date = raul_rocha_calendar_sanitize_date( (string) ( $raul_rocha_calendar_event['start_date'] ?? '' ) );

if ( '' === $raul_rocha_calendar_date_label ) {
	return;
}
?>

<div class="rrcal-date">
	<?php if ( '' !== $raul_rocha_calendar_start_date ) : ?>
		<time datetime="<?php echo esc_attr( $raul_rocha_calendar_start_date ); ?>"><?php echo esc_html( $raul_rocha_calendar_date_label ); ?></time>
	<?php else : ?>
		<span><?php echo esc_html( $raul_rocha_calendar_date_label ); ?></span>
	<?php endif; ?>
</div>
