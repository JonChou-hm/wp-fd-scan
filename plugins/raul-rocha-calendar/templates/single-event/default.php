<?php
/**
 * Default single event template.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raul_rocha_calendar_post = get_queried_object();

if ( ! $raul_rocha_calendar_post instanceof WP_Post || RaulRochaCalendar_Events_CPT::POST_TYPE !== $raul_rocha_calendar_post->post_type ) {
	get_header();
	get_footer();
	return;
}

$raul_rocha_calendar_view_model = new RaulRochaCalendar_Events_View_Model();
$raul_rocha_calendar_event      = $raul_rocha_calendar_view_model->normalize( $raul_rocha_calendar_post );

$raul_rocha_calendar_title             = (string) ( $raul_rocha_calendar_event['title'] ?? '' );
$raul_rocha_calendar_content           = (string) ( $raul_rocha_calendar_event['content'] ?? '' );
$raul_rocha_calendar_image_url         = (string) ( $raul_rocha_calendar_event['image_url'] ?? '' );
$raul_rocha_calendar_date_label        = (string) ( $raul_rocha_calendar_event['date_label'] ?? '' );
$raul_rocha_calendar_time_label        = (string) ( $raul_rocha_calendar_event['time_label'] ?? '' );
$raul_rocha_calendar_type_label        = (string) ( $raul_rocha_calendar_event['type_label'] ?? '' );
$raul_rocha_calendar_status_label      = (string) ( $raul_rocha_calendar_event['status_label'] ?? '' );
$raul_rocha_calendar_venue_name        = (string) ( $raul_rocha_calendar_event['venue_name'] ?? '' );
$raul_rocha_calendar_venue_address     = (string) ( $raul_rocha_calendar_event['venue_address'] ?? '' );
$raul_rocha_calendar_venue_map_url     = (string) ( $raul_rocha_calendar_event['venue_map_url'] ?? '' );
$raul_rocha_calendar_organizer_name    = (string) ( $raul_rocha_calendar_event['organizer_name'] ?? '' );
$raul_rocha_calendar_organizer_contact = (string) ( $raul_rocha_calendar_event['organizer_contact'] ?? '' );
$raul_rocha_calendar_cta_text          = (string) ( $raul_rocha_calendar_event['cta_text'] ?? '' );
$raul_rocha_calendar_cta_url           = (string) ( $raul_rocha_calendar_event['cta_url'] ?? '' );
$raul_rocha_calendar_cta_target        = raul_rocha_calendar_sanitize_select( (string) ( $raul_rocha_calendar_event['cta_target'] ?? '_self' ), raul_rocha_calendar_get_cta_targets(), '_self' );
$raul_rocha_calendar_ical_url          = (string) ( $raul_rocha_calendar_event['ical_url'] ?? '' );
$raul_rocha_calendar_category_names    = isset( $raul_rocha_calendar_event['category_names'] ) && is_array( $raul_rocha_calendar_event['category_names'] ) ? $raul_rocha_calendar_event['category_names'] : array();
$raul_rocha_calendar_tag_names         = isset( $raul_rocha_calendar_event['tag_names'] ) && is_array( $raul_rocha_calendar_event['tag_names'] ) ? $raul_rocha_calendar_event['tag_names'] : array();
$raul_rocha_calendar_has_location      = '' !== $raul_rocha_calendar_venue_name || '' !== $raul_rocha_calendar_venue_address || '' !== $raul_rocha_calendar_venue_map_url;

get_header();
?>

<main class="rrcal-single-event" id="primary">
	<article class="rrcal-single-article">
		<header class="rrcal-single-hero">
			<?php if ( '' !== $raul_rocha_calendar_image_url ) : ?>
				<div class="rrcal-single-image">
					<img src="<?php echo esc_url( $raul_rocha_calendar_image_url ); ?>" alt="<?php echo esc_attr( $raul_rocha_calendar_title ); ?>">
				</div>
			<?php endif; ?>

			<div class="rrcal-single-heading">
				<?php if ( ! empty( $raul_rocha_calendar_category_names ) || ! empty( $raul_rocha_calendar_tag_names ) ) : ?>
					<div class="rrcal-single-taxonomies" aria-label="<?php echo esc_attr__( 'Event classifications', 'raul-rocha-calendar' ); ?>">
						<?php foreach ( $raul_rocha_calendar_category_names as $raul_rocha_calendar_category_name ) : ?>
							<span class="rrcal-single-category"><?php echo esc_html( (string) $raul_rocha_calendar_category_name ); ?></span>
						<?php endforeach; ?>

						<?php foreach ( $raul_rocha_calendar_tag_names as $raul_rocha_calendar_tag_name ) : ?>
							<span class="rrcal-single-tag"><?php echo esc_html( (string) $raul_rocha_calendar_tag_name ); ?></span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<h1 class="rrcal-single-title"><?php echo esc_html( $raul_rocha_calendar_title ); ?></h1>

				<?php if ( '' !== $raul_rocha_calendar_date_label || '' !== $raul_rocha_calendar_time_label || '' !== $raul_rocha_calendar_venue_name || '' !== $raul_rocha_calendar_organizer_name || '' !== $raul_rocha_calendar_type_label || '' !== $raul_rocha_calendar_status_label ) : ?>
					<div class="rrcal-single-meta">
						<?php if ( '' !== $raul_rocha_calendar_date_label ) : ?>
							<div class="rrcal-single-meta-item">
								<span class="rrcal-single-meta-label"><?php esc_html_e( 'Date', 'raul-rocha-calendar' ); ?></span>
								<span class="rrcal-single-meta-value"><?php echo esc_html( $raul_rocha_calendar_date_label ); ?></span>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $raul_rocha_calendar_time_label ) : ?>
							<div class="rrcal-single-meta-item">
								<span class="rrcal-single-meta-label"><?php esc_html_e( 'Time', 'raul-rocha-calendar' ); ?></span>
								<span class="rrcal-single-meta-value"><?php echo esc_html( $raul_rocha_calendar_time_label ); ?></span>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $raul_rocha_calendar_venue_name ) : ?>
							<div class="rrcal-single-meta-item">
								<span class="rrcal-single-meta-label"><?php esc_html_e( 'Venue', 'raul-rocha-calendar' ); ?></span>
								<span class="rrcal-single-meta-value"><?php echo esc_html( $raul_rocha_calendar_venue_name ); ?></span>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $raul_rocha_calendar_organizer_name ) : ?>
							<div class="rrcal-single-meta-item">
								<span class="rrcal-single-meta-label"><?php esc_html_e( 'Organizer', 'raul-rocha-calendar' ); ?></span>
								<span class="rrcal-single-meta-value"><?php echo esc_html( $raul_rocha_calendar_organizer_name ); ?></span>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $raul_rocha_calendar_type_label ) : ?>
							<div class="rrcal-single-meta-item">
								<span class="rrcal-single-meta-label"><?php esc_html_e( 'Type', 'raul-rocha-calendar' ); ?></span>
								<span class="rrcal-single-meta-value"><?php echo esc_html( $raul_rocha_calendar_type_label ); ?></span>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $raul_rocha_calendar_status_label ) : ?>
							<div class="rrcal-single-meta-item">
								<span class="rrcal-single-meta-label"><?php esc_html_e( 'Status', 'raul-rocha-calendar' ); ?></span>
								<span class="rrcal-single-meta-value"><?php echo esc_html( $raul_rocha_calendar_status_label ); ?></span>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</header>

		<?php if ( '' !== $raul_rocha_calendar_content ) : ?>
			<section class="rrcal-single-content" aria-label="<?php echo esc_attr__( 'Event description', 'raul-rocha-calendar' ); ?>">
				<?php echo wp_kses_post( $raul_rocha_calendar_content ); ?>
			</section>
		<?php endif; ?>

		<?php if ( '' !== $raul_rocha_calendar_cta_text && '' !== $raul_rocha_calendar_cta_url ) : ?>
			<section class="rrcal-single-cta" aria-label="<?php echo esc_attr__( 'Event action', 'raul-rocha-calendar' ); ?>">
				<a class="rrcal-single-cta-link" href="<?php echo esc_url( $raul_rocha_calendar_cta_url ); ?>" target="<?php echo esc_attr( $raul_rocha_calendar_cta_target ); ?>"<?php echo '_blank' === $raul_rocha_calendar_cta_target ? ' rel="noopener noreferrer"' : ''; ?>>
					<?php echo esc_html( $raul_rocha_calendar_cta_text ); ?>
				</a>
			</section>
		<?php endif; ?>

		<?php if ( '' !== $raul_rocha_calendar_ical_url ) : ?>
			<section class="rrcal-single-calendar" aria-label="<?php echo esc_attr__( 'Calendar download', 'raul-rocha-calendar' ); ?>">
				<a class="rrcal-single-calendar-link" href="<?php echo esc_url( $raul_rocha_calendar_ical_url ); ?>">
					<?php esc_html_e( 'Add to calendar', 'raul-rocha-calendar' ); ?>
				</a>
			</section>
		<?php endif; ?>

		<?php if ( $raul_rocha_calendar_has_location ) : ?>
			<section class="rrcal-single-location" aria-label="<?php echo esc_attr__( 'Event location', 'raul-rocha-calendar' ); ?>">
				<h2 class="rrcal-single-section-title"><?php esc_html_e( 'Location', 'raul-rocha-calendar' ); ?></h2>

				<?php if ( '' !== $raul_rocha_calendar_venue_name ) : ?>
					<p class="rrcal-single-venue-name"><?php echo esc_html( $raul_rocha_calendar_venue_name ); ?></p>
				<?php endif; ?>

				<?php if ( '' !== $raul_rocha_calendar_venue_address ) : ?>
					<p class="rrcal-single-venue-address"><?php echo esc_html( $raul_rocha_calendar_venue_address ); ?></p>
				<?php endif; ?>

				<?php if ( '' !== $raul_rocha_calendar_venue_map_url ) : ?>
					<a class="rrcal-single-map-link" href="<?php echo esc_url( $raul_rocha_calendar_venue_map_url ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Open map', 'raul-rocha-calendar' ); ?>
					</a>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<?php if ( '' !== $raul_rocha_calendar_organizer_name || '' !== $raul_rocha_calendar_organizer_contact ) : ?>
			<section class="rrcal-single-organizer" aria-label="<?php echo esc_attr__( 'Event organizer', 'raul-rocha-calendar' ); ?>">
				<h2 class="rrcal-single-section-title"><?php esc_html_e( 'Organizer', 'raul-rocha-calendar' ); ?></h2>

				<?php if ( '' !== $raul_rocha_calendar_organizer_name ) : ?>
					<p class="rrcal-single-organizer-name"><?php echo esc_html( $raul_rocha_calendar_organizer_name ); ?></p>
				<?php endif; ?>

				<?php if ( '' !== $raul_rocha_calendar_organizer_contact ) : ?>
					<p class="rrcal-single-organizer-contact"><?php echo esc_html( $raul_rocha_calendar_organizer_contact ); ?></p>
				<?php endif; ?>
			</section>
		<?php endif; ?>
	</article>
</main>

<?php
get_footer();
