<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

// Load Title Section.
if ( function_exists( 'zozo_event_custom_title_section' ) ) {
	zozo_event_custom_title_section();
}

$post_id = get_the_ID();

// Load global settings.
$zozo_opts = get_option( 'zozo_eventcalendar', [] );

$zozo_eb_layout = $zozo_opts['zozo_taxonomy_events_layout'] ?? 'slider';
$zozo_eb_limit  = intval( $zozo_opts['zozo_taxonomy_events_limit'] ?? 6 );

// Slider Options.
$zozo_eb_autoplay       = ! empty( $zozo_opts['zozo_taxonomy_slider_autoplay'] );
$zozo_eb_autoplay_delay = intval( $zozo_opts['zozo_taxonomy_slider_autoplay_delay'] ?? 3300 );
$zozo_eb_slider_effect  = $zozo_opts['zozo_taxonomy_slider_effect'] ?? 'coverflow';
$zozo_eb_pause_on_hover = isset( $zozo_opts['zozo_taxonomy_slider_pause_on_hover'] )
	? (bool) $zozo_opts['zozo_taxonomy_slider_pause_on_hover']
	: true;
$zozo_eb_direction = $zozo_opts['zozo_taxonomy_slider_autoplay_direction'] ?? 'next';

// Grid Options.
$zozo_eb_grid_gap = $zozo_opts['zozo_taxonomy_grid_gap'] ?? [
	'top'    => '15px',
	'right'  => '15px',
	'bottom' => '15px',
	'left'   => '15px',
];

$zozo_eb_grid_size = $zozo_opts['zozo_taxonomy_grid_item_size'] ?? [
	'width'  => '300px',
	'height' => 'auto',
];

$zozo_eb_grid_columns = intval(
	$zozo_opts['zozo_taxonomy_grid_columns'] ?? 3
);

$zozo_eb_thumb_height = $zozo_opts['zozo_taxonomy_thumb_height'] ?? '250px';

// General.
$zozo_eb_alignment = $zozo_opts['zozo_taxonomy_alignment'] ?? 'center';

$zozo_eb_section_title = $zozo_opts['zozo_taxonomy_section_title']
	?? __( 'Events', 'zeventra' );

// ---------------------------------------------------------
// Event Query (search + sidebar filters)
// ---------------------------------------------------------

$paged = class_exists( 'Zeventra_EB_Archive_Filters' )
	? Zeventra_EB_Archive_Filters::get_current_paged()
	: 1;

$zozo_eb_filters = class_exists( 'Zeventra_EB_Archive_Filters' )
	? Zeventra_EB_Archive_Filters::parse_request()
	: array(
		's'        => '',
		'location' => '',
		'cat'      => array(),
		'tag'      => array(),
		'venue'    => array(),
		'org'      => array(),
		'free'     => false,
		'min'      => null,
		'max'      => null,
		'day'      => array(),
		'time'     => array(),
		'city'     => '',
		'state'    => '',
		'view'     => 'grid',
	);

// Archive header toggle selects grid|list (defaults to grid). Admin slider option
// remains for contexts without the toggle; on this archive page the toggle wins.
if ( class_exists( 'Zeventra_EB_Archive_Filters' ) ) {
	$zozo_eb_layout = Zeventra_EB_Archive_Filters::get_view_layout( $zozo_eb_filters );
}
?>

<div class="zozo-event-archive-page" data-ze-archive="1" data-ze-paged="<?php echo esc_attr( (string) $paged ); ?>">

	<div class="container zozo-container">

		<?php
		if ( class_exists( 'Zeventra_EB_Archive_Filters' ) ) {
			Zeventra_EB_Archive_Filters::render_search_header( $zozo_eb_filters );
		}
		?>

		<div class="row zozo-archive-layout">

			<?php if ( class_exists( 'Zeventra_EB_Archive_Filters' ) ) : ?>
				<div class="col-lg-3 col-md-12 zozo-archive-sidebar">
					<?php Zeventra_EB_Archive_Filters::render_sidebar( $zozo_eb_filters ); ?>
				</div>
			<?php endif; ?>

			<main class="col-lg-9 col-md-12 zozo-archive-main">

				<section
					class="zozo-archive-events"
					id="zozo-archive-events"
					aria-live="polite"
					aria-busy="false"
				>
					<div class="zozo-archive-results__status screen-reader-text" role="status" aria-live="polite"></div>

					<div class="zozo-archive-results-inner">
						<?php
						if ( class_exists( 'Zeventra_EB_Archive_Filters' ) ) {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML from Templates renderer (escaped internally).
							echo Zeventra_EB_Archive_Filters::render_results_html(
								$zozo_eb_filters,
								absint( $paged ),
								absint( $zozo_eb_limit ),
								2
							);
						} else {
							\Zeventra\Frontend\Templates::render_archive_events(
								[
									'context'    => 'archive',
									'layout'     => $zozo_eb_layout,
									'columns'    => 2,
									'query_args' => [
										'post_type'      => 'zozo_event',
										'posts_per_page' => $zozo_eb_limit,
										'paged'          => $paged,
										'post_status'    => 'publish',
									],
									'pagination' => true,
								]
							);
						}
						?>
					</div>

					<div class="zozo-archive-loading" hidden>
						<div class="zozo-archive-loading__overlay" aria-hidden="true"></div>
						<div class="zozo-archive-loading__panel">
							<span class="zozo-archive-loading__spinner" aria-hidden="true"></span>
							<span class="zozo-archive-loading__text"><?php esc_html_e( 'Loading events…', 'zeventra' ); ?></span>
						</div>
					</div>

					<div class="zozo-archive-error" hidden>
						<p class="zozo-archive-error__message"></p>
						<button type="button" class="zozo-archive-error__retry"><?php esc_html_e( 'Retry', 'zeventra' ); ?></button>
					</div>
				</section>

			</main>

		</div>

	</div>

</div>

<?php get_footer(); ?>
