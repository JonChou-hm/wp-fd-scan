<?php
/**
 * Single Event template — lightweight layout shell.
 *
 * Section markup lives in Zeventra\Frontend\Event_Single.
 * Sidebars remain here by design.
 *
 * @package Zeventra
 */

use Zeventra\Frontend\Event_Single;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

if ( function_exists( 'zozo_event_custom_title_section' ) ) {
	zozo_event_custom_title_section();
}

$post_id = get_the_ID();

$zozo_template_id = 0;

if ( has_filter( 'zozo_event_active_template_id' ) ) {
	$zozo_template_id = apply_filters( 'zozo_event_active_template_id', 0 );
}

if ( $zozo_template_id ) {

	$zozo_eb_original_post = $GLOBALS['post'];

	$GLOBALS['post'] = get_post( $zozo_template_id );
	setup_postdata( $GLOBALS['post'] );
	?>

	<div class="zozo-event-single-template">
		<?php the_content(); ?>
	</div>

	<?php

	$GLOBALS['post'] = $zozo_eb_original_post;
	setup_postdata( $GLOBALS['post'] );

	get_footer();
	exit;
}

$zozo_ctx = Event_Single::get_context( $post_id );

?>
<div class="zozo-event-single-wrap">
    <?php
    /**
     * Full-width event header (always outside the content container).
     */
    Event_Single::get_event_header( $post_id );
    ?>
    <div class="zozo-event-single-content">
        <div class="<?php echo esc_attr( trim( $zozo_ctx['container_class'] . ' ' . $zozo_ctx['layout_class'] ) ); ?>">
            <div class="row zozo-event-layout sidebar-<?php echo esc_attr( $zozo_ctx['sidebar_position'] ); ?>">
                <?php Event_Single::get_event_ended_notice( $post_id ); ?>
                <?php if ( $zozo_ctx['has_left_sidebar'] ) : ?>
                    <aside class="col-12 col-lg-<?php echo $zozo_ctx['sidebar_position'] == 'both' ? 3 : 4; ?> zozo-event-sidebar align-left order-lg-1 order-2">
                        <?php
                        if ( function_exists( 'zozo_eb_render_event_sidebar_widgets' ) ) {
                            zozo_eb_render_event_sidebar_widgets( 'left', $zozo_ctx['sidebar_left_widgets'] );
                        }
                        ?>
                    </aside>
                <?php endif; ?>
                <main class="col-12 <?php echo esc_attr( $zozo_ctx['main_col'] ); ?> zozo-event-single">
                    <?php if ( have_posts() ) : ?>
                        <?php
                        while ( have_posts() ) :
                            the_post();
                            ?>

                            <article id="post-<?php the_ID(); ?>" <?php post_class( 'zozo-event-article zozo-single-event-layout' ); ?>>
                                <div class="zozo-event-content-wrap">
                                    <div class="row zozo-single-layout">
                                        <div class="col-12 zozo-full-content">
                                            <?php Event_Single::render_page_sections( $post_id ); ?>
                                        </div>
                                    </div>
                                </div>
                            </article>

                        <?php endwhile; ?>
                    <?php endif; ?>

                </main>

                <?php if ( $zozo_ctx['has_right_sidebar'] ) : ?>
                    <aside class="col-12 col-lg-<?php echo $zozo_ctx['sidebar_position'] == 'both' ? 3 : 4; ?> zozo-event-sidebar order-lg-3 order-3">
                        <?php
                        if ( function_exists( 'zozo_eb_render_event_sidebar_widgets' ) ) {
                            zozo_eb_render_event_sidebar_widgets( 'right', $zozo_ctx['sidebar_right_widgets'] );
                        }
                        ?>
                    </aside>
                <?php endif; ?>

            </div>

        </div>

    </div>
    <?php Event_Single::get_related_events( $post_id ); ?>
</div>
<?php
get_footer();
