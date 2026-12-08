<?php
/**
 * Event list item partial.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raul_rocha_calendar_event     = isset( $raul_rocha_calendar_event ) && is_array( $raul_rocha_calendar_event ) ? $raul_rocha_calendar_event : array();
$raul_rocha_calendar_title     = (string) ( $raul_rocha_calendar_event['title'] ?? '' );
$raul_rocha_calendar_permalink = (string) ( $raul_rocha_calendar_event['permalink'] ?? '' );
$raul_rocha_calendar_excerpt   = wp_strip_all_tags( (string) ( $raul_rocha_calendar_event['excerpt'] ?? '' ) );
?>

<article class="rrcal-list-item">
	<?php require RAUL_ROCHA_CALENDAR_PATH . 'templates/partials/event-date.php'; ?>

	<?php if ( '' !== $raul_rocha_calendar_title ) : ?>
		<h3 class="rrcal-title">
			<?php if ( '' !== $raul_rocha_calendar_permalink ) : ?>
				<a href="<?php echo esc_url( $raul_rocha_calendar_permalink ); ?>"><?php echo esc_html( $raul_rocha_calendar_title ); ?></a>
			<?php else : ?>
				<?php echo esc_html( $raul_rocha_calendar_title ); ?>
			<?php endif; ?>
		</h3>
	<?php endif; ?>

	<?php require RAUL_ROCHA_CALENDAR_PATH . 'templates/partials/event-meta.php'; ?>

	<?php if ( '' !== $raul_rocha_calendar_excerpt ) : ?>
		<div class="rrcal-excerpt">
			<p><?php echo esc_html( $raul_rocha_calendar_excerpt ); ?></p>
		</div>
	<?php endif; ?>

	<?php require RAUL_ROCHA_CALENDAR_PATH . 'templates/partials/event-cta.php'; ?>
</article>
