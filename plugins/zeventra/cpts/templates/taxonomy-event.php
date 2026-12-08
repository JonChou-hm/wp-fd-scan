<?php

use Zeventra\Helper;

if ( ! defined( 'ABSPATH' ) ) exit;

get_header();

// Custom title section
if ( function_exists('zozo_event_custom_title_section') ) {
    zozo_event_custom_title_section();
}

// Get Framework options
global $zozo_shortcode_term;
$term = $zozo_shortcode_term ?: get_queried_object();
$taxonomy = $term->taxonomy;

$zozo_event_helper = new Helper();

$zozo_event_prev = $zozo_event_helper->get_adjacent_term( $term->term_id, $taxonomy, false );
$zozo_event_next = $zozo_event_helper->get_adjacent_term( $term->term_id, $taxonomy, true );

// Load global options only
$zozo_opts = get_option( 'zozo_eventcalendar', [] );
$zozo_eb_columns = 2; // default
switch ($taxonomy) {
    case 'zozo_event_category':
        $zozo_eb_layout        = $zozo_opts['zozo_categories_events_layout'] ?? 'slider';
        $zozo_eb_limit         = intval($zozo_opts['zozo_categories_events_limit'] ?? 6);
        $zozo_eb_autoplay      = !empty($zozo_opts['zozo_categories_slider_autoplay']);
        $zozo_eb_autoplay_delay = !empty($zozo_opts['zozo_categories_slider_autoplay_delay'])? intval($zozo_opts['zozo_categories_slider_autoplay_delay']): 3300;
        $zozo_eb_slider_effect = isset($zozo_opts['zozo_categories_slider_effect']) ? $zozo_opts['zozo_categories_slider_effect'] : 'coverflow';
        $zozo_eb_pause_on_hover = isset($zozo_opts['zozo_categories_slider_pause_on_hover']) ? (bool) $zozo_opts['zozo_categories_slider_pause_on_hover'] : true;
        $zozo_eb_autoplay_direction = isset($zozo_opts['zozo_categories_slider_autoplay_direction']) ? $zozo_opts['zozo_categories_slider_autoplay_direction'] : 'next';
        $zozo_eb_grid_gap      = $zozo_opts['categories_grid_gap'] ?? ['top'=>'15px','right'=>'15px','bottom'=>'15px','left'=>'15px'];
        $zozo_eb_grid_size     = $zozo_opts['zozo_categories_grid_item_size'] ?? ['width'=>'300px','height'=>'auto'];
        $zozo_eb_section_title = __('Events in this Category', 'zeventra');
        $zozo_eb_alignment     = $zozo_opts['zozo_categories_alignment'] ?? 'center';
        $zozo_eb_columns    = $zozo_opts['zozo_categories_grid_columns'] ?? 2; 
        $zozo_eb_thumb_h    = $zozo_opts['zozo_categories_thumb_height'] ?? '250px'; 
        break;

    case 'zozo_event_tag':
        $zozo_eb_layout        = $zozo_opts['zozo_tags_events_layout'] ?? 'slider';
        $zozo_eb_limit         = intval($zozo_opts['zozo_tags_events_limit'] ?? 6);
        $zozo_eb_autoplay      = !empty($zozo_opts['zozo_tags_slider_autoplay']);
        $zozo_eb_autoplay_delay = !empty($zozo_opts['zozo_tags_slider_autoplay_delay'])? intval($zozo_opts['zozo_tags_slider_autoplay_delay']): 3300;
        $zozo_eb_slider_effect = isset($zozo_opts['zozo_tags_slider_effect']) ? $zozo_opts['zozo_tags_slider_effect'] : 'coverflow';
        $zozo_eb_pause_on_hover = isset($zozo_opts['zozo_tags_slider_pause_on_hover']) ? (bool) $zozo_opts['zozo_tags_slider_pause_on_hover'] : true;
        $zozo_eb_autoplay_direction = isset($zozo_opts['zozo_tags_slider_autoplay_direction']) ? $zozo_opts['zozo_tags_slider_autoplay_direction'] : 'next';
        $zozo_eb_grid_gap      = $zozo_opts['tags_grid_gap'] ?? ['top'=>'15px','right'=>'15px','bottom'=>'15px','left'=>'15px'];
        $zozo_eb_grid_size     = $zozo_opts['zozo_tags_grid_item_size'] ?? ['width'=>'300px','height'=>'auto'];
        $zozo_eb_section_title = __('Events with this Tag', 'zeventra');
        $zozo_eb_alignment     = $zozo_opts['zozo_tags_alignment'] ?? 'center';
        $zozo_eb_columns    = $zozo_opts['zozo_tags_grid_columns'] ?? 2; 
        $zozo_eb_thumb_h    = $zozo_opts['zozo_tags_thumb_height'] ?? '250px'; 
        break;

    case 'zozo_event_label':
        $zozo_eb_layout        = $zozo_opts['zozo_label_events_layout'] ?? 'slider';
        $zozo_eb_limit         = intval($zozo_opts['zozo_label_events_limit'] ?? 6);
        $zozo_eb_autoplay      = !empty($zozo_opts['zozo_label_slider_autoplay']);
        $zozo_eb_autoplay_delay = !empty($zozo_opts['zozo_label_slider_autoplay_delay'])? intval($zozo_opts['zozo_label_slider_autoplay_delay']): 3300;
        $zozo_eb_slider_effect = isset($zozo_opts['zozo_label_slider_effect']) ? $zozo_opts['zozo_label_slider_effect'] : 'coverflow';
        $zozo_eb_pause_on_hover = isset($zozo_opts['zozo_label_slider_pause_on_hover']) ? (bool) $zozo_opts['zozo_label_slider_pause_on_hover'] : true;
        $zozo_eb_autoplay_direction = isset($zozo_opts['zozo_label_slider_autoplay_direction']) ? $zozo_opts['zozo_label_slider_autoplay_direction'] : 'next';
        $zozo_eb_grid_gap      = $zozo_opts['label_grid_gap'] ?? ['top'=>'15px','right'=>'15px','bottom'=>'15px','left'=>'15px'];
        $zozo_eb_grid_size     = $zozo_opts['zozo_event_label_grid_item_size'] ?? ['width'=>'300px','height'=>'auto'];
        $zozo_eb_section_title = __('Events with this Label', 'zeventra');
        $zozo_eb_alignment     = $zozo_opts['zozo_label_alignment'] ?? 'center';
        $zozo_eb_columns    = $zozo_opts['zozo_label_grid_columns'] ?? 2; 
        $zozo_eb_thumb_h    = $zozo_opts['zozo_event_label_thumb_height'] ?? '250px'; 
        break;

    default:
        $zozo_eb_layout        = 'grid';
        $zozo_eb_limit         = 6;
        $zozo_eb_autoplay      = true;
        $zozo_eb_grid_gap      = ['top'=>'15px','right'=>'15px','bottom'=>'15px','left'=>'15px'];
        $zozo_eb_grid_size     = ['width'=>'300px','height'=>'auto'];
        $zozo_eb_section_title = __('Events', 'zeventra');
        $zozo_eb_alignment     = 'left';
        break;
}

/* Sidebar settings per taxonomy */
$zozo_eb_sidebar_context = 'category';
switch ( $taxonomy ) {
    case 'zozo_event_tag':
        $zozo_eb_sidebar_context = 'tag';
        break;
    case 'zozo_event_label':
        $zozo_eb_sidebar_context = 'label';
        break;
    default:
        $zozo_eb_sidebar_context = 'category';
        break;
}

$zozo_eb_sidebar = function_exists( 'zozo_eb_get_tax_single_sidebar_config' )
    ? zozo_eb_get_tax_single_sidebar_config( $zozo_eb_sidebar_context, $zozo_opts )
    : array(
        'enabled'         => false,
        'position'        => 'right',
        'has_left'        => false,
        'has_right'       => false,
        'left_widgets'    => 'zozo-event-left-sidebar',
        'right_widgets'   => 'zozo-event-right-sidebar',
        'active_widgets'  => 'zozo-event-right-sidebar',
        'main_col'        => 'col-lg-12',
        'container_class' => 'no-sidebar',
    );

$zozo_eb_show_sidebar      = ! empty( $zozo_eb_sidebar['enabled'] );
$zozo_eb_sidebar_alignment = $zozo_eb_sidebar['position'] ?? 'right';
$zozo_eb_has_left_sidebar  = ! empty( $zozo_eb_sidebar['has_left'] );
$zozo_eb_has_right_sidebar = ! empty( $zozo_eb_sidebar['has_right'] );
$zozo_eb_sidebar_left_widgets  = $zozo_eb_sidebar['left_widgets'] ?? 'zozo-event-left-sidebar';
$zozo_eb_sidebar_right_widgets = $zozo_eb_sidebar['right_widgets'] ?? 'zozo-event-right-sidebar';
$zozo_eb_active_sidebar_widgets = $zozo_eb_sidebar['active_widgets'] ?? $zozo_eb_sidebar_right_widgets;

/**
 * Normalize taxonomy section visibility from the multicheck option.
 *
 * @param mixed $raw      Saved option.
 * @param array $defaults Default enabled keys.
 * @return array
 */
$zozo_eb_normalize_taxonomy_sections = static function ( $raw, $defaults ) {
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

$zozo_eb_section_defaults = array(
	'description',
	'event_count',
	'events',
	'navigation',
);
$zozo_eb_name_key  = 'cat-name';
$zozo_eb_thumb_key = 'cat-thum';
$zozo_eb_order_key = 'zozo_category_section_order';

switch ( $taxonomy ) {
	case 'zozo_event_tag':
		$zozo_eb_name_key  = 'tag-name';
		$zozo_eb_thumb_key = 'tag-thum';
		$zozo_eb_order_key = 'zozo_tag_section_order';
		$zozo_eb_section_defaults = array_merge( array( 'tag-name' ), $zozo_eb_section_defaults );
		break;

	case 'zozo_event_label':
		$zozo_eb_name_key  = 'label-name';
		$zozo_eb_thumb_key = 'label-thum';
		$zozo_eb_order_key = 'zozo_label_section_order';
		$zozo_eb_section_defaults = array_merge( array( 'label-name' ), $zozo_eb_section_defaults );
		break;

	case 'zozo_event_category':
	default:
		$zozo_eb_name_key  = 'cat-name';
		$zozo_eb_thumb_key = 'cat-thum';
		$zozo_eb_order_key = 'zozo_category_section_order';
		$zozo_eb_section_defaults = array_merge( array( 'cat-name' ), $zozo_eb_section_defaults );
		break;
}

$zozo_eb_layout_sections = $zozo_eb_normalize_taxonomy_sections(
	$zozo_opts[ $zozo_eb_order_key ] ?? array(),
	$zozo_eb_section_defaults
);

$zozo_eb_show_name       = in_array( $zozo_eb_name_key, $zozo_eb_layout_sections, true );
$zozo_eb_show_thumb      = in_array( $zozo_eb_thumb_key, $zozo_eb_layout_sections, true );
$zozo_eb_show_description = in_array( 'description', $zozo_eb_layout_sections, true );
$zozo_eb_show_event_count = in_array( 'event_count', $zozo_eb_layout_sections, true );
$zozo_eb_show_events      = in_array( 'events', $zozo_eb_layout_sections, true );
$zozo_eb_show_navigation  = in_array( 'navigation', $zozo_eb_layout_sections, true );

/* Bootstrap layout classes */
$zozo_eb_main_class    = ( $zozo_eb_show_sidebar ? 'col-lg-8' : 'col-lg-12' ) . ' col-md-12';
$zozo_eb_sidebar_class = 'col-lg-4 col-md-12 zozo-event-sidebar';

/* Left sidebar = swap order on desktop */
if ( $zozo_eb_has_left_sidebar ) {
    $zozo_eb_main_class    .= ' order-lg-2';
    $zozo_eb_sidebar_class .= ' order-lg-1';
}

$zozo_eb_events_config = [
    'context'    => 'taxonomy',
    'query_args' => [
        'post_type'      => 'zozo_event',
        'posts_per_page' => $zozo_eb_limit,
        'tax_query'      => [ 
            [
                'taxonomy' => $taxonomy,
                'field'    => 'slug',
                'terms'    => $term->slug,
            ],
        ],
    ],
];

$zozo_eb_events = null;
if ( $zozo_eb_show_event_count || $zozo_eb_show_events ) {
    $zozo_eb_events = \Zeventra\Frontend\Templates::get_events_query( $zozo_eb_events_config );
}
$zozo_eb_events_found = ( $zozo_eb_events instanceof \WP_Query ) ? (int) $zozo_eb_events->found_posts : 0;

$zozo_eb_term_id   = $term->term_id;
$zozo_eb_term_icon = get_term_meta( $zozo_eb_term_id, 'term_icon', true );
$zozo_eb_image_id = get_term_meta( $zozo_eb_term_id, 'term_image_id', true );
$zozo_eb_image_url =$zozo_eb_image_id ? wp_get_attachment_image_url( $zozo_eb_image_id, 'medium' ) : '';

?>

<div class="container taxnomy-container">
  <div class="row">  
    <main class="<?php echo esc_attr( $zozo_eb_main_class ); ?> zozo-taxnomy-main">
        <?php
            $zozo_has_media = $zozo_eb_show_thumb;
        ?>
        <div class="zozo-taxonomy-card <?php echo $zozo_has_media ? 'has-media' : 'no-media'; ?>" style="text-align: <?php echo esc_attr( $zozo_eb_alignment ); ?>;">

            <?php
            // Term Navigation
            $zozo_eb_current_term = get_queried_object();
            global $zozo_shortcode_term;
            $zozo_eb_current_term = $zozo_shortcode_term ?: get_queried_object();
            $taxonomy = $term->taxonomy;

            // Get all terms in the same taxonomy
            $zozo_eb_terms = get_terms([
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
                'orderby'    => 'name',
                'order'      => 'ASC',
            ]);

            // Find current term position
            $zozo_eb_term_ids = wp_list_pluck($zozo_eb_terms, 'term_id');
            $zozo_eb_current_index = array_search($zozo_eb_current_term->term_id, $zozo_eb_term_ids);

            // Determine previous and next terms
            $zozo_eb_prev_term = isset($zozo_eb_terms[$zozo_eb_current_index - 1]) ? $zozo_eb_terms[$zozo_eb_current_index - 1] : null;
            $zozo_eb_next_term = isset($zozo_eb_terms[$zozo_eb_current_index + 1]) ? $zozo_eb_terms[$zozo_eb_current_index + 1] : null;
            ?>

            <div class="zozo-taxonomy-content">

                <?php if ( $zozo_eb_show_name ) : ?>
                    <?php
                    $zozo_taxonomy_badge = '';

                    switch ( $term->taxonomy ) {

                        case 'zozo_event_category':
                            $zozo_taxonomy_badge = esc_html__( 'Category', 'zeventra' );
                            break;

                        case 'zozo_event_tag':
                            $zozo_taxonomy_badge = esc_html__( 'Tag', 'zeventra' );
                            break;

                        case 'zozo_event_label':
                            $zozo_taxonomy_badge = esc_html__( 'Label', 'zeventra' );
                            break;
                    }
                    ?>

                    <div class="zozo-taxonomy-header">

                        <?php if ( ! empty( $zozo_taxonomy_badge ) ) : ?>
                            <span class="zozo-taxonomy-badge">
                                <?php echo esc_html( $zozo_taxonomy_badge ); ?>
                            </span>
                        <?php endif; ?>

                        <h2 class="zozo-taxonomy-title">
                            <?php echo esc_html( $term->name ); ?>
                        </h2>

                    </div>
                <?php endif; ?>

                <?php if ( $zozo_eb_show_description && ! empty( $term->description ) ) : ?>
                    <div class="zozo-taxonomy-description">
                        <?php echo wp_kses_post( wpautop( $term->description ) ); ?>
                    </div>
                <?php endif; ?>

            <?php if ( $zozo_eb_show_event_count ) : ?>

                <span class="zozo-taxonomy-count">

                    <?php echo intval( $zozo_eb_events_found ); ?>

                    <?php echo intval( $zozo_eb_events_found ) === 1
                        ? esc_html__( ' Event', 'zeventra' )
                        : esc_html__( ' Events', 'zeventra' ); ?>

                </span>

            <?php endif; ?>

            </div>

            <div class="zozo-taxonomy-media">

                <?php if ( $zozo_eb_show_thumb && $zozo_eb_image_url ) : ?>
                    <div class="zozo-taxonomy-image">
                        <img
                            src="<?php echo esc_url( $zozo_eb_image_url ); ?>"
                            alt="<?php echo esc_attr( $term->name ); ?>"
                        >
                    </div>
                <?php endif; ?>

            </div>

        </div>


    </main>
            <?php if ( $zozo_eb_show_events || $zozo_eb_show_navigation ) : ?>
            <section class="zozo-taxonomy-events">

            <?php if ( $zozo_eb_show_events ) : ?>
            <div class="zozo-taxonomy-events-top">
                <h2><?php echo esc_html($zozo_eb_section_title); ?></h2>
            </div>

            <?php
            $zozo_eb_after_grid = '';
            if ( 'grid' === $zozo_eb_layout ) {
                ob_start();
                ?>
                <div class="zozo-no-events-message" style="display:none;">
                    <div class="zozo-empty-state">
                        <span class="zozo-empty-icon">
                            <i class="fa-regular fa-calendar-xmark"></i>
                        </span>
                        <h4 class="zozo-empty-title">
                            <?php esc_html_e( 'No Events Found', 'zeventra' ); ?>
                        </h4>
                        <p class="zozo-empty-desc"></p>
                    </div>
                </div>
                <?php
                $zozo_eb_after_grid = ob_get_clean();
            }

            \Zeventra\Frontend\Templates::render_archive_events(
                array(
                    'context'           => 'taxonomy',
                    'layout'            => $zozo_eb_layout,
                    'columns'           => (int) $zozo_eb_columns,
                    'query'             => $zozo_eb_events,
                    'query_args'        => $zozo_eb_events_config['query_args'],
                    'after_grid_markup' => $zozo_eb_after_grid,
                )
            );
            ?>
            <?php endif; ?>

        <?php if ( $zozo_eb_show_navigation ) : ?>
            <div class="taxonomy-footer-wrapper">
                <div class="taxonomy-footer-inner">
                    <div class="taxonomy-post-navigation event-post-navigation">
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
        </section>
            <?php endif; ?>

 </div>  
</div>


<?php get_footer(); ?>