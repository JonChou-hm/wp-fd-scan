<?php
/**
 * Event meta partial.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raul_rocha_calendar_event      = isset( $raul_rocha_calendar_event ) && is_array( $raul_rocha_calendar_event ) ? $raul_rocha_calendar_event : array();
$raul_rocha_calendar_time_label = (string) ( $raul_rocha_calendar_event['time_label'] ?? '' );
$raul_rocha_calendar_venue_name = (string) ( $raul_rocha_calendar_event['venue_name'] ?? '' );
$raul_rocha_calendar_type_label = (string) ( $raul_rocha_calendar_event['type_label'] ?? '' );

if ( '' === $raul_rocha_calendar_time_label && '' === $raul_rocha_calendar_venue_name && '' === $raul_rocha_calendar_type_label ) {
	return;
}
?>

<div class="rrcal-meta">
	<?php if ( '' !== $raul_rocha_calendar_time_label ) : ?>
		<span class="rrcal-meta-time"><?php echo esc_html( $raul_rocha_calendar_time_label ); ?></span>
	<?php endif; ?>

	<?php if ( '' !== $raul_rocha_calendar_venue_name ) : ?>
		<span class="rrcal-meta-venue"><?php echo esc_html( $raul_rocha_calendar_venue_name ); ?></span>
	<?php endif; ?>

	<?php if ( '' !== $raul_rocha_calendar_type_label ) : ?>
		<span class="rrcal-meta-type"><?php echo esc_html( $raul_rocha_calendar_type_label ); ?></span>
	<?php endif; ?>
</div>
