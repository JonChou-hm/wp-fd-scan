<?php
/**
 * Event card partial.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raul_rocha_calendar_event      = isset( $raul_rocha_calendar_event ) && is_array( $raul_rocha_calendar_event ) ? $raul_rocha_calendar_event : array();
$raul_rocha_calendar_title      = (string) ( $raul_rocha_calendar_event['title'] ?? '' );
$raul_rocha_calendar_permalink  = (string) ( $raul_rocha_calendar_event['permalink'] ?? '' );
$raul_rocha_calendar_image_url  = (string) ( $raul_rocha_calendar_event['image_url'] ?? '' );
$raul_rocha_calendar_date_label = (string) ( $raul_rocha_calendar_event['date_label'] ?? '' );
$raul_rocha_calendar_start_date = raul_rocha_calendar_sanitize_date( (string) ( $raul_rocha_calendar_event['start_date'] ?? '' ) );
$raul_rocha_calendar_time_label = (string) ( $raul_rocha_calendar_event['time_label'] ?? '' );
$raul_rocha_calendar_venue_name = (string) ( $raul_rocha_calendar_event['venue_name'] ?? '' );
$raul_rocha_calendar_cta_text   = (string) ( $raul_rocha_calendar_event['cta_text'] ?? '' );
$raul_rocha_calendar_cta_url    = (string) ( $raul_rocha_calendar_event['cta_url'] ?? '' );
$raul_rocha_calendar_cta_target = raul_rocha_calendar_sanitize_select( (string) ( $raul_rocha_calendar_event['cta_target'] ?? '_self' ), raul_rocha_calendar_get_cta_targets(), '_self' );
?>

<article class="rrcal-card">
	<?php if ( '' !== $raul_rocha_calendar_image_url ) : ?>
		<div class="rrcal-card-image">
			<?php if ( '' !== $raul_rocha_calendar_permalink ) : ?>
				<a href="<?php echo esc_url( $raul_rocha_calendar_permalink ); ?>">
					<img src="<?php echo esc_url( $raul_rocha_calendar_image_url ); ?>" alt="<?php echo esc_attr( $raul_rocha_calendar_title ); ?>" loading="lazy">
				</a>
			<?php else : ?>
				<img src="<?php echo esc_url( $raul_rocha_calendar_image_url ); ?>" alt="<?php echo esc_attr( $raul_rocha_calendar_title ); ?>" loading="lazy">
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $raul_rocha_calendar_date_label ) : ?>
		<div class="rrcal-card-date">
			<?php if ( '' !== $raul_rocha_calendar_start_date ) : ?>
				<time datetime="<?php echo esc_attr( $raul_rocha_calendar_start_date ); ?>"><?php echo esc_html( $raul_rocha_calendar_date_label ); ?></time>
			<?php else : ?>
				<span><?php echo esc_html( $raul_rocha_calendar_date_label ); ?></span>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php require RAUL_ROCHA_CALENDAR_PATH . 'templates/partials/event-badges.php'; ?>

	<?php if ( '' !== $raul_rocha_calendar_title ) : ?>
		<h3 class="rrcal-card-title">
			<?php if ( '' !== $raul_rocha_calendar_permalink ) : ?>
				<a href="<?php echo esc_url( $raul_rocha_calendar_permalink ); ?>"><?php echo esc_html( $raul_rocha_calendar_title ); ?></a>
			<?php else : ?>
				<?php echo esc_html( $raul_rocha_calendar_title ); ?>
			<?php endif; ?>
		</h3>
	<?php endif; ?>

	<?php if ( '' !== $raul_rocha_calendar_time_label || '' !== $raul_rocha_calendar_venue_name ) : ?>
		<div class="rrcal-card-meta">
			<?php if ( '' !== $raul_rocha_calendar_time_label ) : ?>
				<span class="rrcal-card-time"><?php echo esc_html( $raul_rocha_calendar_time_label ); ?></span>
			<?php endif; ?>

			<?php if ( '' !== $raul_rocha_calendar_venue_name ) : ?>
				<span class="rrcal-card-venue"><?php echo esc_html( $raul_rocha_calendar_venue_name ); ?></span>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $raul_rocha_calendar_cta_text && '' !== $raul_rocha_calendar_cta_url ) : ?>
		<div class="rrcal-card-cta">
			<a class="rrcal-card-cta-link" href="<?php echo esc_url( $raul_rocha_calendar_cta_url ); ?>" target="<?php echo esc_attr( $raul_rocha_calendar_cta_target ); ?>"<?php echo '_blank' === $raul_rocha_calendar_cta_target ? ' rel="noopener noreferrer"' : ''; ?>>
				<?php echo esc_html( $raul_rocha_calendar_cta_text ); ?>
			</a>
		</div>
	<?php endif; ?>
</article>
