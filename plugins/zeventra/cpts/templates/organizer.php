<?php
/**
 * Organizer Single Template
 *
 * @package Zeventra
 * @since 1.0.0
 */

use Zeventra\Helper;
use Zeventra\Frontend\Templates;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$zozo_event_term_id = get_queried_object_id();

get_header();

if ( function_exists( 'zozo_event_custom_title_section' ) ) {
	zozo_event_custom_title_section();
}

$zozo_event_header_left_class  = '';
$zozo_event_header_right_class = 'col-lg-12';
$zozo_event_has_thumb          = false;
$zozo_event_has_skills         = false;

$zozo_event_helper = new Helper();

$zozo_event_thumbnail    = get_term_meta( $zozo_event_term_id, 'organizer_thumbnail', true );
$zozo_event_desgination  = get_term_meta( $zozo_event_term_id, 'organizer_designation', true );
$zozo_event_email        = get_term_meta( $zozo_event_term_id, 'organizer_email', true );
$zozo_event_mobile       = get_term_meta( $zozo_event_term_id, 'organizer_tel', true );
$zozo_event_website      = get_term_meta( $zozo_event_term_id, 'organizer_page_url', true );
$zozo_event_experience   = get_term_meta( $zozo_event_term_id, 'organizer_experience', true );
$zozo_event_facebook     = get_term_meta( $zozo_event_term_id, 'organizer_facebook', true );
$zozo_event_twitter      = get_term_meta( $zozo_event_term_id, 'organizer_twitter', true );
$zozo_event_instagram    = get_term_meta( $zozo_event_term_id, 'organizer_instagram', true );
$zozo_event_linkedin     = get_term_meta( $zozo_event_term_id, 'organizer_linkedin', true );
$zozo_event_skills       = get_term_meta( $zozo_event_term_id, 'organizer_skills', true );
$zozo_event_working_days = get_term_meta( $zozo_event_term_id, 'organizer_working_days', true );

/**
 * Normalize section visibility from the multicheck option.
 *
 * @param mixed $raw Saved option value.
 * @return array List of enabled section keys.
 */
$zozo_eb_normalize_organizer_sections = static function ( $raw ) {
	$defaults = array(
		'org-thum',
		'org-name',
		'designation',
		'email',
		'phone',
		'experience',
		'working_days',
		'website',
		'facebook',
		'instagram',
		'twitter',
		'linkedin',
		'description',
		'skills',
		'events',
		'navigation',
	);

	if ( empty( $raw ) || ! is_array( $raw ) || isset( $raw['enabled'] ) ) {
		return $defaults;
	}

	$sections = array();
	foreach ( $raw as $key ) {
		if ( is_string( $key ) && '' !== $key ) {
			$sections[] = $key;
		}
	}

	$sections = array_values( array_unique( $sections ) );

	return ! empty( $sections ) ? $sections : $defaults;
};

$zozo_event_enable_organizer_items = $zozo_eb_normalize_organizer_sections(
	$zozo_event_helper->get_options(
		'zozo_organizer_section_order',
		array(
			'org-thum',
			'org-name',
			'designation',
			'email',
			'phone',
			'experience',
			'working_days',
			'website',
			'facebook',
			'instagram',
			'twitter',
			'linkedin',
			'description',
			'skills',
			'events',
			'navigation',
		)
	)
);

if ( $zozo_event_helper->find_in_array( 'org-thum', $zozo_event_enable_organizer_items ) && $zozo_event_thumbnail && ! empty( $zozo_event_thumbnail ) ) {
	$zozo_event_header_left_class  = 'col-lg-5 organizer-thumb-wrapper';
	$zozo_event_header_right_class = 'col-lg-7 organizer-content-wrapper';
	$zozo_event_has_thumb          = true;
}

if ( isset( $zozo_event_skills ) && ! empty( $zozo_event_skills ) ) {
	$zozo_event_skills = explode( ',', $zozo_event_skills );
}

if ( ! empty( $zozo_event_skills ) && is_array( $zozo_event_skills ) ) {
	$zozo_event_has_skills = true;
}

$zozo_event_layout_width   = $zozo_event_helper->get_options( 'zozo_org_layout_width', 'boxed' );
$zozo_event_event_title    = $zozo_event_helper->get_options( 'zozo_org_events_title', 'Events Organized' );
$zozo_event_sidebar_layout = $zozo_event_helper->get_options( 'zozo_org_sidebar_alignment', 'none' );
$zozo_event_enable_skills  = $zozo_event_helper->find_in_array( 'skills', $zozo_event_enable_organizer_items );

if ( ! $zozo_event_enable_skills ) {
	$zozo_event_has_skills = false;
}

$zozo_event_layout_width_class  = $zozo_event_layout_width === 'boxed' ? 'container' : 'container-fluid';
$zozo_event_row_class           = $zozo_event_sidebar_layout === 'none' ? 'no-sidebar' : $zozo_event_sidebar_layout . '-sidebar';
$zozo_event_content_side_class  = 'col-lg-12';
$zozo_event_sidebar_side_class  = 'col-lg-4';

if ( $zozo_event_sidebar_layout !== 'none' ) {
	$zozo_event_content_side_class = ( $zozo_event_sidebar_layout == 'both' ) ? 'col-lg-6' : 'col-lg-8';
	$zozo_event_sidebar_side_class = ( $zozo_event_sidebar_layout == 'both' ) ? 'col-lg-3' : 'col-lg-4';
}

$zozo_event_right_sidebar = $zozo_event_helper->get_options( 'zozo_org_sidebar_right_widgets', 'none' );
$zozo_event_left_sidebar  = $zozo_event_helper->get_options( 'zozo_org_sidebar_left_widgets', 'none' );

$zozo_event_enable_nav  = $zozo_event_helper->find_in_array( 'navigation', $zozo_event_enable_organizer_items );

$zozo_event_show_events = $zozo_event_helper->find_in_array( 'events', $zozo_event_enable_organizer_items );

$zozo_event_prev = $zozo_event_helper->get_adjacent_term( $zozo_event_term_id, 'zozo_organizer', false );
$zozo_event_next = $zozo_event_helper->get_adjacent_term( $zozo_event_term_id, 'zozo_organizer', true );

$zozo_event_show_website = $zozo_event_helper->find_in_array( 'website', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_website );
$zozo_event_show_social  = (
	( $zozo_event_helper->find_in_array( 'facebook', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_facebook ) )
	|| ( $zozo_event_helper->find_in_array( 'twitter', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_twitter ) )
	|| ( $zozo_event_helper->find_in_array( 'instagram', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_instagram ) )
	|| ( $zozo_event_helper->find_in_array( 'linkedin', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_linkedin ) )
);
$zozo_event_show_social_wrap = $zozo_event_show_website || $zozo_event_show_social;

$zozo_event_show_details_table = (
	( $zozo_event_helper->find_in_array( 'email', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_email ) )
	|| ( $zozo_event_helper->find_in_array( 'phone', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_mobile ) )
	|| ( $zozo_event_helper->find_in_array( 'experience', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_experience ) )
	|| ( $zozo_event_helper->find_in_array( 'working_days', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_working_days ) )
);
?>

<div class="zozo-event-content zozo-organizer-content">
	<div class="organizer-content-inner">
		<div class="<?php echo esc_attr( $zozo_event_layout_width_class ); ?>">
			<div class="main-content-wrapper">
				<div class="organizer-header-wrapper">
					<div class="row gy-4">
						<?php if ( $zozo_event_has_thumb ) : ?>
							<div class="<?php echo esc_attr( $zozo_event_header_left_class ); ?>">
								<?php echo wp_get_attachment_image( $zozo_event_thumbnail, 'full', false, array( 'class' => 'img-fluid organizer-thumb' ) ); ?>
							</div>
						<?php endif; ?>
						<div class="<?php echo esc_attr( $zozo_event_header_right_class ); ?>">
							<div class="organizer-header-content">
								<?php if ( $zozo_event_helper->find_in_array( 'org-name', $zozo_event_enable_organizer_items ) ) : ?>
									<h3 class="organizer-title"><?php echo wp_kses_post( get_term_field( 'name', $zozo_event_term_id ) ); ?></h3>
								<?php endif; ?>
								<?php if ( $zozo_event_helper->find_in_array( 'designation', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_desgination ) ) : ?>
									<div class="organizer-designation"><?php echo esc_html( $zozo_event_desgination ); ?></div>
								<?php endif; ?>
								<?php if ( $zozo_event_show_details_table ) : ?>
									<div class="organizer-details-table-wrapper">
										<table class="organizer-details-table">
											<tbody>
												<?php if ( $zozo_event_helper->find_in_array( 'email', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_email ) ) : ?>
													<tr>
														<td><i class="fa-solid fa-envelope plugin-color me-2"></i><?php esc_html_e( 'Email : ', 'zeventra' ); ?></td>
														<td><a class="plugin-color" href="mailto:<?php echo esc_attr( $zozo_event_email ); ?>"><?php echo esc_html( $zozo_event_email ); ?></a></td>
													</tr>
												<?php endif; ?>
												<?php if ( $zozo_event_helper->find_in_array( 'phone', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_mobile ) ) : ?>
													<tr>
														<td><i class="fa-solid fa-phone plugin-color me-2"></i><?php esc_html_e( 'Mobile : ', 'zeventra' ); ?></td>
														<td><a class="plugin-color" href="tel:<?php echo esc_attr( $zozo_event_mobile ); ?>"><?php echo esc_html( $zozo_event_mobile ); ?></a></td>
													</tr>
												<?php endif; ?>
												<?php if ( $zozo_event_helper->find_in_array( 'experience', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_experience ) ) : ?>
													<tr>
														<td><i class="fa-solid fa-briefcase plugin-color me-2"></i><?php esc_html_e( 'Experience : ', 'zeventra' ); ?></td>
														<td><?php echo esc_html( $zozo_event_experience ); ?></td>
													</tr>
												<?php endif; ?>
												<?php if ( $zozo_event_helper->find_in_array( 'working_days', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_working_days ) ) : ?>
													<tr>
														<td><i class="fa-solid fa-calendar-days plugin-color me-2"></i><?php esc_html_e( 'Working Days : ', 'zeventra' ); ?></td>
														<td><?php echo esc_html( $zozo_event_working_days ); ?></td>
													</tr>
												<?php endif; ?>
											</tbody>
										</table>
									</div>
								<?php endif; ?>
								<?php if ( $zozo_event_show_social_wrap ) : ?>
									<div class="organizer-social-share-wrapper">
										<div class="organizer-social-share-inner">
											<?php if ( $zozo_event_show_website ) : ?>
												<span class="organizer-social-share-title">
													<a class="plugin-color" href="<?php echo esc_url( $zozo_event_website ); ?>" target="_blank">
														<i class="fa-solid fa-globe plugin-color me-1"></i>
														<?php esc_html_e( 'Visit Website', 'zeventra' ); ?>
													</a>
												</span>
											<?php endif; ?>
											<?php if ( $zozo_event_show_social ) : ?>
												<div class="organizer-social-share-links">
													<?php if ( $zozo_event_helper->find_in_array( 'facebook', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_facebook ) ) : ?>
														<a href="<?php echo esc_url( $zozo_event_facebook ); ?>" target="_blank"><i class="fa-brands fa-facebook-f"></i></a>
													<?php endif; ?>
													<?php if ( $zozo_event_helper->find_in_array( 'twitter', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_twitter ) ) : ?>
														<a href="<?php echo esc_url( $zozo_event_twitter ); ?>" target="_blank"><i class="fa-brands fa-twitter"></i></a>
													<?php endif; ?>
													<?php if ( $zozo_event_helper->find_in_array( 'instagram', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_instagram ) ) : ?>
														<a href="<?php echo esc_url( $zozo_event_instagram ); ?>" target="_blank"><i class="fa-brands fa-instagram"></i></a>
													<?php endif; ?>
													<?php if ( $zozo_event_helper->find_in_array( 'linkedin', $zozo_event_enable_organizer_items ) && ! empty( $zozo_event_linkedin ) ) : ?>
														<a href="<?php echo esc_url( $zozo_event_linkedin ); ?>" target="_blank"><i class="fa-brands fa-linkedin-in"></i></a>
													<?php endif; ?>
												</div>
											<?php endif; ?>
										</div>
									</div>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</div>
				<div class="organizer-content-row row <?php echo esc_attr( $zozo_event_row_class ); ?>">
					<?php if ( $zozo_event_sidebar_layout == 'left' || $zozo_event_sidebar_layout == 'both' ) : ?>
						<div class="organizer-left-sidebar zozo-event-sidebar event-left-sidebar <?php echo esc_attr( $zozo_event_sidebar_side_class ); ?>">
							<?php if ( $zozo_event_left_sidebar !== 'none' ) : ?>
								<?php dynamic_sidebar( $zozo_event_left_sidebar ); ?>
							<?php endif; ?>
						</div>
					<?php endif; ?>
					<div class="organizer-content-content-side <?php echo esc_attr( $zozo_event_content_side_class ); ?>">
						<div class="organizer-content-wrapper-inner">
							<?php if ( $zozo_event_helper->find_in_array( 'description', $zozo_event_enable_organizer_items ) || ( $zozo_event_has_skills && $zozo_event_enable_skills ) ) : ?>
								<div class="organizer-content-inner-content">
									<div class="row gy-5">
										<?php if ( $zozo_event_helper->find_in_array( 'description', $zozo_event_enable_organizer_items ) ) : ?>
											<div class="col-lg-<?php echo $zozo_event_has_skills ? '8' : '12'; ?>">
												<h5 class="organizer-content-title"><?php esc_html_e( 'About', 'zeventra' ); ?></h5>
												<?php echo wp_kses_post( get_term_field( 'description', $zozo_event_term_id ) ); ?>
											</div>
										<?php endif; ?>
										<?php if ( $zozo_event_has_skills && $zozo_event_enable_skills ) : ?>
											<div class="col-lg-<?php echo $zozo_event_helper->find_in_array( 'description', $zozo_event_enable_organizer_items ) ? '4' : '12'; ?>">
												<div class="organizer-skills-wrapper<?php echo $zozo_event_helper->find_in_array( 'description', $zozo_event_enable_organizer_items ) ? ' ps-lg-4' : ''; ?>">
													<h5 class="organizer-content-title"><?php esc_html_e( 'Skills', 'zeventra' ); ?></h5>
													<div class="organizer-skills-list">
														<?php foreach ( $zozo_event_skills as $zozo_event_skill ) : ?>
															<span class="organizer-skill"><i class="fa-solid fa-star plugin-color me-1"></i><?php echo esc_html( $zozo_event_skill ); ?></span>
														<?php endforeach; ?>
													</div>
												</div>
											</div>
										<?php endif; ?>
									</div>
								</div>
							<?php endif; ?>
							<?php if ( $zozo_event_show_events ) : ?>
								<section class="zozo-organizer-events org-swiper">
									<h2><?php echo esc_html( $zozo_event_event_title ); ?></h2>

									<?php
									$zozo_ec_layout  = $zozo_event_helper->get_options( 'zozo_organizer_events_layout', 'grid' );
									$zozo_ec_limit   = (int) $zozo_event_helper->get_options( 'zozo_organizer_events_limit', 6 );
									$zozo_ec_columns = (int) $zozo_event_helper->get_options( 'zozo_organizer_grid_columns', 2 );

									// Keep slider options available for existing frontend scripts.
									$zozo_ec_autoplay           = $zozo_event_helper->get_options( 'zozo_organizer_slider_autoplay' );
									$zozo_ec_autoplay_delay     = $zozo_event_helper->get_options( 'zozo_organizer_slider_autoplay_delay', 3300 );
									$zozo_ec_slider_effect      = $zozo_event_helper->get_options( 'zozo_organizer_slider_effect', 'coverflow' );
									$zozo_ec_pause_on_hover     = $zozo_event_helper->get_options( 'zozo_organizer_slider_pause_on_hover' );
									$zozo_ec_autoplay_direction = $zozo_event_helper->get_options( 'zozo_organizer_slider_autoplay_direction', 'next' );

									global $zozo_shortcode_organizer_term;
									$term = $zozo_shortcode_organizer_term ?: get_queried_object();

									Templates::render_archive_events(
										array(
											'context'    => 'organizer',
											'layout'     => $zozo_ec_layout,
											'columns'    => $zozo_ec_columns,
											'query_args' => array(
												'post_type'      => 'zozo_event',
												'posts_per_page' => $zozo_ec_limit,
												// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required for organizer term filter.
												'tax_query'      => array(
													array(
														'taxonomy' => 'zozo_organizer',
														'field'    => 'slug',
														'terms'    => $term->slug,
													),
												),
											),
										)
									);
									?>

								</section>
							<?php endif; ?>
						</div>
						<?php if ( $zozo_event_enable_nav ) : ?>
							<div class="organizer-footer-wrapper">
								<div class="organizer-footer-inner">
								<div class="organizer-post-navigation event-post-navigation">
									<div class="event-post-previous">
										<?php
										if ( $zozo_event_prev instanceof \WP_Term ) :
											$zozo_event_prev_link = get_term_link( $zozo_event_prev );
											if ( ! is_wp_error( $zozo_event_prev_link ) ) :
										?>
											<a href="<?php echo esc_url( $zozo_event_prev_link ); ?>" class="event-post-previous-link">
												<i class="fa-solid fa-chevron-left"></i>
												<?php echo esc_html( $zozo_event_prev->name ); ?>
											</a>
										<?php
											endif;
										endif;
										?>
									</div>
									<div class="event-post-next">
										<?php
										if ( $zozo_event_next instanceof \WP_Term ) :
											$zozo_event_next_link = get_term_link( $zozo_event_next );
											if ( ! is_wp_error( $zozo_event_next_link ) ) :
										?>
											<a href="<?php echo esc_url( $zozo_event_next_link ); ?>" class="event-post-next-link">
												<?php echo esc_html( $zozo_event_next->name ); ?>
												<i class="fa-solid fa-chevron-right"></i>
											</a>
										<?php
											endif;
										endif;
										?>
									</div>
								</div>
								</div>
							</div>
						<?php endif; ?>
					</div>
					<?php if ( $zozo_event_sidebar_layout == 'right' || $zozo_event_sidebar_layout == 'both' ) : ?>
						<div class="organizer-right-sidebar zozo-event-sidebar event-right-sidebar <?php echo esc_attr( $zozo_event_sidebar_side_class ); ?>">
							<?php if ( $zozo_event_right_sidebar !== 'none' ) : ?>
								<?php dynamic_sidebar( $zozo_event_right_sidebar ); ?>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</div>

<?php
get_footer();
