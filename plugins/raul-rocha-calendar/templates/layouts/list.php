<?php
/**
 * List layout template.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raul_rocha_calendar_settings = isset( $raul_rocha_calendar_settings ) && is_array( $raul_rocha_calendar_settings ) ? $raul_rocha_calendar_settings : array();
$raul_rocha_calendar_events   = isset( $raul_rocha_calendar_events ) && is_array( $raul_rocha_calendar_events ) ? $raul_rocha_calendar_events : array();
$raul_rocha_calendar_id       = absint( $raul_rocha_calendar_settings['id'] ?? 0 );
$raul_rocha_calendar_title    = (string) ( $raul_rocha_calendar_settings['title'] ?? '' );
$raul_rocha_calendar_style    = raul_rocha_calendar_sanitize_select( (string) ( $raul_rocha_calendar_settings['card_style'] ?? 'default' ), raul_rocha_calendar_get_calendar_card_styles(), 'default' );
?>

<div class="rrcal-calendar rrcal-calendar-layout-list" data-rrcal-calendar-id="<?php echo esc_attr( $raul_rocha_calendar_id ); ?>" data-rrcal-layout="list" data-rrcal-card-style="<?php echo esc_attr( $raul_rocha_calendar_style ); ?>">
	<?php if ( '' !== $raul_rocha_calendar_title ) : ?>
		<div class="rrcal-calendar-header">
			<h2 class="rrcal-calendar-title"><?php echo esc_html( $raul_rocha_calendar_title ); ?></h2>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $raul_rocha_calendar_settings['show_filters'] ) ) : ?>
		<?php include RAUL_ROCHA_CALENDAR_PATH . 'templates/partials/filters-basic.php'; ?>
	<?php endif; ?>

	<?php if ( empty( $raul_rocha_calendar_events ) ) : ?>
		<?php include RAUL_ROCHA_CALENDAR_PATH . 'templates/partials/event-empty.php'; ?>
	<?php else : ?>
		<div class="rrcal-list">
			<?php foreach ( $raul_rocha_calendar_events as $raul_rocha_calendar_event ) : ?>
				<?php
				if ( ! is_array( $raul_rocha_calendar_event ) ) {
					continue;
				}

				include RAUL_ROCHA_CALENDAR_PATH . 'templates/partials/event-list-item.php';
				?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
