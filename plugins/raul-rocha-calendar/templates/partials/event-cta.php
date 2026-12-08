<?php
/**
 * Event CTA partial.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raul_rocha_calendar_event      = isset( $raul_rocha_calendar_event ) && is_array( $raul_rocha_calendar_event ) ? $raul_rocha_calendar_event : array();
$raul_rocha_calendar_cta_text   = (string) ( $raul_rocha_calendar_event['cta_text'] ?? '' );
$raul_rocha_calendar_cta_url    = (string) ( $raul_rocha_calendar_event['cta_url'] ?? '' );
$raul_rocha_calendar_cta_target = raul_rocha_calendar_sanitize_select( (string) ( $raul_rocha_calendar_event['cta_target'] ?? '_self' ), raul_rocha_calendar_get_cta_targets(), '_self' );

if ( '' === $raul_rocha_calendar_cta_text || '' === $raul_rocha_calendar_cta_url ) {
	return;
}
?>

<div class="rrcal-cta">
	<a class="rrcal-cta-link" href="<?php echo esc_url( $raul_rocha_calendar_cta_url ); ?>" target="<?php echo esc_attr( $raul_rocha_calendar_cta_target ); ?>"<?php echo '_blank' === $raul_rocha_calendar_cta_target ? ' rel="noopener noreferrer"' : ''; ?>>
		<?php echo esc_html( $raul_rocha_calendar_cta_text ); ?>
	</a>
</div>
