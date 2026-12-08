<?php
/**
 * Single event.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header(); ?>

<div id="content" class="clearfix ask-school-content">

	<div class="column column-title">
		<?php academica_school_kit_breadcrumbs(); ?>
	</div><!-- end .column-title -->

	<div class="column column-content column-last ask-full">

		<?php
		while ( have_posts() ) :
			the_post();
			$academica_event = academica_school_kit_get_event( get_the_ID() );
			$academica_when  = academica_school_kit_event_when( $academica_event );
			$academica_cats  = get_the_terms( get_the_ID(), 'academica_event_category' );
			$academica_label = $academica_event['url_label'] ? $academica_event['url_label'] : __( 'Register / more info', 'academica-companion' );
			?>

			<article id="post-<?php the_ID(); ?>" <?php post_class( 'ask-event-single' ); ?>>

				<header class="ask-event-hero">
					<?php echo academica_school_kit_date_badge( $academica_event, 'large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function. ?>
					<div class="ask-event-hero__text">
						<?php if ( $academica_cats && ! is_wp_error( $academica_cats ) ) : ?>
							<ul class="ask-chips ask-chips--small">
								<?php foreach ( $academica_cats as $academica_cat ) : ?>
									<li><a href="<?php echo esc_url( get_term_link( $academica_cat ) ); ?>"><?php echo esc_html( $academica_cat->name ); ?></a></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<?php the_title( '<h1 class="title-header">', '</h1>' ); ?>
						<p class="ask-event-hero__when"><?php echo wp_kses_post( $academica_when['date'] ); ?> &middot; <?php echo wp_kses_post( $academica_when['time'] ); ?></p>
					</div>
				</header>

				<?php if ( $academica_event['is_past'] ) : ?>
					<p class="ask-notice"><?php esc_html_e( 'This event has already taken place.', 'academica-companion' ); ?></p>
				<?php endif; ?>

				<div class="ask-event-layout">
					<div class="ask-event-main entry-content clearfix">
						<?php
						if ( has_post_thumbnail() ) {
							the_post_thumbnail( 'large', array( 'class' => 'ask-event-image' ) );
						}
						the_content();
						edit_post_link( __( 'Edit event', 'academica-companion' ), '<p class="edit-link">', '</p>' );
						?>
					</div>

					<div class="ask-event-details" role="group" aria-label="<?php esc_attr_e( 'Event details', 'academica-companion' ); ?>">
						<h2 class="ask-event-details__title"><?php esc_html_e( 'Event details', 'academica-companion' ); ?></h2>
						<dl>
							<dt><?php echo academica_school_kit_icon( 'calendar-alt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php esc_html_e( 'Date', 'academica-companion' ); ?></dt>
							<dd><time datetime="<?php echo esc_attr( $academica_event['start']->format( 'c' ) ); ?>"><?php echo wp_kses_post( $academica_when['date'] ); ?></time></dd>
							<dt><?php echo academica_school_kit_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php esc_html_e( 'Time', 'academica-companion' ); ?></dt>
							<dd><?php echo wp_kses_post( $academica_when['time'] ); ?></dd>
							<?php if ( $academica_event['location'] ) : ?>
								<dt><?php echo academica_school_kit_icon( 'location' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php esc_html_e( 'Location', 'academica-companion' ); ?></dt>
								<dd><?php echo esc_html( $academica_event['location'] ); ?></dd>
							<?php endif; ?>
						</dl>
						<div class="ask-event-actions">
							<?php if ( $academica_event['url'] && ! $academica_event['is_past'] ) : ?>
								<a class="ask-button" href="<?php echo esc_url( $academica_event['url'] ); ?>"><?php echo esc_html( $academica_label ); ?></a>
							<?php endif; ?>
							<?php if ( ! $academica_event['is_past'] ) : ?>
								<a class="ask-button ask-button--outline" href="<?php echo esc_url( add_query_arg( 'ical', '1', get_permalink() ) ); ?>" download>
									<?php echo academica_school_kit_icon( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php esc_html_e( 'Add to calendar', 'academica-companion' ); ?>
								</a>
							<?php endif; ?>
						</div>
					</div>
				</div>

			</article>

			<?php
			$academica_more = academica_school_kit_query_events(
				array(
					'count'   => 3,
					'exclude' => array( get_the_ID() ),
				)
			);
			if ( $academica_more->have_posts() ) :
				?>
				<section class="ask-more-events">
					<h2><?php esc_html_e( 'More upcoming events', 'academica-companion' ); ?></h2>
					<div class="ask-event-list ask-layout-grid">
						<?php
						foreach ( $academica_more->posts as $academica_more_post ) {
							echo academica_school_kit_render_event_card( $academica_more_post->ID, array( 'show_excerpt' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function.
						}
						?>
					</div>
				</section>
			<?php endif; ?>

			<p class="ask-back-link"><a href="<?php echo esc_url( get_post_type_archive_link( 'academica_event' ) ); ?>"><span aria-hidden="true">&larr;</span> <?php esc_html_e( 'All events', 'academica-companion' ); ?></a></p>

		<?php endwhile; ?>

	</div><!-- end .column-content -->

</div><!-- end #content -->

<?php
get_footer();
