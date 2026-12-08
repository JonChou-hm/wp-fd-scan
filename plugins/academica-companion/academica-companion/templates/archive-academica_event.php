<?php
/**
 * Events archive: upcoming events by default, /events/past/ for past events
 * and /events/calendar/ for a month calendar.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academica_past     = academica_school_kit_is_past_view();
$academica_calendar = academica_school_kit_is_calendar_view();
$academica_term = is_tax( 'academica_event_category' ) ? get_queried_object() : null;
$academica_cats = get_terms(
	array(
		'taxonomy'   => 'academica_event_category',
		'hide_empty' => true,
	)
);

if ( $academica_calendar ) {
	$academica_title = $academica_term
		/* translators: %s: event category. */
		? sprintf( __( '%s events calendar', 'academica-companion' ), $academica_term->name )
		: __( 'Events calendar', 'academica-companion' );
	$academica_upcoming_url = $academica_term ? get_term_link( $academica_term ) : get_post_type_archive_link( 'academica_event' );
} elseif ( $academica_term ) {
	$academica_title = $academica_past
		/* translators: %s: event category. */
		? sprintf( __( 'Past %s events', 'academica-companion' ), $academica_term->name )
		/* translators: %s: event category. */
		: sprintf( __( 'Upcoming %s events', 'academica-companion' ), $academica_term->name );
	$academica_upcoming_url = get_term_link( $academica_term );
} else {
	$academica_title        = $academica_past ? __( 'Past events', 'academica-companion' ) : __( 'Upcoming events', 'academica-companion' );
	$academica_upcoming_url = get_post_type_archive_link( 'academica_event' );
}
$academica_past_url     = academica_school_kit_past_events_url( $academica_term );
$academica_calendar_url = academica_school_kit_calendar_url( $academica_term );

get_header(); ?>

<div id="content" class="clearfix ask-school-content">

	<div class="column column-title">
		<?php academica_school_kit_breadcrumbs(); ?>

		<header class="ask-archive-header">
			<h1 class="title-header"><?php echo esc_html( $academica_title ); ?></h1>
			<?php if ( $academica_term && $academica_term->description ) : ?>
				<div class="ask-archive-intro"><?php echo wp_kses_post( wpautop( $academica_term->description ) ); ?></div>
			<?php elseif ( ! $academica_past && ! $academica_calendar ) : ?>
				<p class="ask-archive-intro"><?php esc_html_e( 'What\'s coming up. Add any event to your own calendar from its page.', 'academica-companion' ); ?></p>
			<?php endif; ?>
		</header>

		<nav class="ask-event-nav" aria-label="<?php esc_attr_e( 'Event views', 'academica-companion' ); ?>">
			<ul class="ask-tabs">
				<li><a href="<?php echo esc_url( $academica_upcoming_url ); ?>" <?php echo $academica_past || $academica_calendar ? '' : 'aria-current="page"'; ?>><?php esc_html_e( 'Upcoming', 'academica-companion' ); ?></a></li>
				<li><a href="<?php echo esc_url( $academica_calendar_url ); ?>" <?php echo $academica_calendar ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Calendar', 'academica-companion' ); ?></a></li>
				<li><a href="<?php echo esc_url( $academica_past_url ); ?>" <?php echo $academica_past ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Past events', 'academica-companion' ); ?></a></li>
			</ul>

			<?php if ( $academica_cats && ! is_wp_error( $academica_cats ) && count( $academica_cats ) > 1 ) : ?>
				<ul class="ask-chips">
					<?php
					$academica_month_now = $academica_calendar ? academica_school_kit_calendar_month( (string) get_query_var( 'event_month' ) ) : '';
					$academica_month_now = wp_date( 'Y-m' ) === $academica_month_now ? '' : $academica_month_now;
					if ( $academica_calendar ) {
						$academica_all = academica_school_kit_calendar_url( null, $academica_month_now );
					} else {
						$academica_all = $academica_past ? academica_school_kit_past_events_url() : get_post_type_archive_link( 'academica_event' );
					}
					?>
					<li><a href="<?php echo esc_url( $academica_all ); ?>" <?php echo $academica_term ? '' : 'aria-current="page"'; ?>><?php esc_html_e( 'All', 'academica-companion' ); ?></a></li>
					<?php foreach ( $academica_cats as $academica_cat ) : ?>
						<?php
						if ( $academica_calendar ) {
							$academica_cat_url = academica_school_kit_calendar_url( $academica_cat, $academica_month_now );
						} else {
							$academica_cat_url = $academica_past ? academica_school_kit_past_events_url( $academica_cat ) : get_term_link( $academica_cat );
						}
						$academica_current = $academica_term && (int) $academica_term->term_id === (int) $academica_cat->term_id;
						?>
						<li><a href="<?php echo esc_url( $academica_cat_url ); ?>" <?php echo $academica_current ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $academica_cat->name ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</nav>
	</div><!-- end .column-title -->

	<div id="column-content" class="column column-content column-last ask-full">

		<?php if ( $academica_calendar ) : ?>

			<?php
			echo academica_school_kit_render_calendar( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function.
				array(
					'month'    => (string) get_query_var( 'event_month' ),
					'category' => $academica_term ? $academica_term->slug : '',
					'id'       => 'ask-calendar',
					'url'      => function ( $month ) use ( $academica_term ) {
						return academica_school_kit_calendar_url( $academica_term, $month );
					},
				)
			);
			?>

		<?php elseif ( have_posts() ) : ?>

			<?php
			$academica_month = '';
			while ( have_posts() ) :
				the_post();
				$academica_event   = academica_school_kit_get_event( get_the_ID() );
				$academica_month_n = wp_date( 'F Y', $academica_event['start']->getTimestamp() );
				if ( $academica_month_n !== $academica_month ) {
					if ( $academica_month ) {
						echo '</div></section>';
					}
					$academica_month = $academica_month_n;
					echo '<section class="ask-month"><h2 class="ask-month__title">' . esc_html( $academica_month ) . '</h2><div class="ask-event-list ask-layout-list">';
				}
				echo academica_school_kit_render_event_card( get_the_ID(), array( 'heading_level' => 3 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in function.
			endwhile;
			echo '</div></section>';

			the_posts_pagination(
				array(
					'prev_text' => __( '&larr; Previous', 'academica-companion' ),
					'next_text' => __( 'Next &rarr;', 'academica-companion' ),
				)
			);
			?>

		<?php else : ?>

			<div class="ask-empty-state">
				<?php echo academica_school_kit_icon( 'calendar-alt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
				<p>
					<?php
					echo esc_html(
						$academica_past
							? __( 'There are no past events to show yet.', 'academica-companion' )
							: __( 'There are no upcoming events right now. Please check back soon.', 'academica-companion' )
					);
					?>
				</p>
				<?php if ( ! $academica_past ) : ?>
					<p><a href="<?php echo esc_url( $academica_past_url ); ?>"><?php esc_html_e( 'Browse past events', 'academica-companion' ); ?></a></p>
				<?php endif; ?>
				<?php if ( current_user_can( 'edit_posts' ) ) : ?>
					<p><a class="ask-button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=academica_event' ) ); ?>"><?php esc_html_e( 'Add an event', 'academica-companion' ); ?></a></p>
				<?php endif; ?>
			</div>

		<?php endif; ?>

	</div><!-- end .column-content -->

</div><!-- end #content -->

<?php
get_footer();
