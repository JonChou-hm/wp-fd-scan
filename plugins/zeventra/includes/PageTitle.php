<?php

use Zeventra\Helper;

if ( ! defined( 'ABSPATH' ) ) exit;

function zozo_event_custom_title_section() {

    $post_id = get_the_ID();
    $helper = new Helper();

    /*
     * Show / Hide Page Title
     *
     * - Single events: global Event Single `zozo_event_show_page_title`, or
     *   per-event override when Zeventra Event Settings → Event Settings Option = Custom.
     * - Taxonomy archives: per-taxonomy "Enable Page Title" toggles.
     * Missing option keys are treated as enabled (backward compatible).
     */
    $taxonomy_page_title_keys = array(
        'zozo_organizer'      => 'zozo_org_show_page_title',
        'zozo_speaker'        => 'zozo_speaker_show_page_title',
        'zozo_location'       => 'zozo_location_show_page_title',
        'zozo_event_category' => 'zozo_categories_show_page_title',
        'zozo_event_tag'      => 'zozo_tags_show_page_title',
        'zozo_event_label'    => 'zozo_label_show_page_title',
    );

    $queried_object   = get_queried_object();
    $current_taxonomy = ( $queried_object && ! empty( $queried_object->taxonomy ) ) ? $queried_object->taxonomy : '';

    $is_title_enabled = function( $key ) use ( $helper ) {
        $val = $helper->get_options( $key );
        return ! empty( $val ) && $val !== 'false' && $val !== '0';
    };

    if ( is_singular( 'zozo_event' ) ) {
        /*
         * Event Settings Option = Default → global zozo_event_show_page_title.
         * Event Settings Option = Custom  → per-event value in _zozo_event_options
         * (falls back to global when the custom key is unset).
         * Missing values are treated as enabled (backward compatible).
         */
        $meta_opts = get_post_meta( $post_id, '_zozo_event_options', true );
        if ( ! is_array( $meta_opts ) ) {
            $meta_opts = array();
        }

        $use_custom = (
            isset( $meta_opts['zozo_event_settings_option'] ) &&
            'custom' === $meta_opts['zozo_event_settings_option']
        );

        if ( $use_custom && array_key_exists( 'zozo_event_show_page_title', $meta_opts ) ) {
            $val = $meta_opts['zozo_event_show_page_title'];
        } else {
            $val = $helper->get_options( 'zozo_event_show_page_title' );
        }

        // null/unset = enabled (BC); 0 / '0' / 'false' / empty = hidden.
        if ( null === $val ) {
            $show_title = true;
        } else {
            $show_title = ! empty( $val ) && 'false' !== (string) $val && '0' !== (string) $val;
        }
    } elseif ( $current_taxonomy && isset( $taxonomy_page_title_keys[ $current_taxonomy ] ) ) {
        $tax_title_key = $taxonomy_page_title_keys[ $current_taxonomy ];
        $show_title    = $is_title_enabled( $tax_title_key );
    } else {
        $show_title = $helper->get_options( 'show_page_title' );
    }

    if ( ! $show_title ) {
        return;
    }

    $overlay_enabled = $helper->get_options( 'enable_overlay' );
    $page_title_alignment = $helper->get_options( 'zozo_page_title_alignment', 'center' );

    if ( is_singular( array( 'zozo_event', 'zozo_schedule' ) ) ) {

        $title = zozo_eb_get_plain_post_title( $post_id );

    } elseif ( is_tax() ) {

        $title = single_term_title( '', false );

    } elseif ( is_post_type_archive( 'zozo_event' ) ) {

        /*
        * `s` is a read-only WordPress search query parameter.
        * No state-changing operation is performed, so nonce verification
        * is not applicable.
        */
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $search_query = isset( $_GET['s'] )
            ? sanitize_text_field( wp_unslash( $_GET['s'] ) )
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( ! empty( $search_query ) ) {
            $title = sprintf(
                /* translators: %s: search keyword. */
                __( 'Search Results for: %s', 'zeventra' ),
                $search_query
            );
        } else {
            $title = __( 'All Events', 'zeventra' );
        }

    } else {

        $title = zozo_eb_get_plain_post_title( get_the_ID() );

    }
?>

<section class="zozo-page-title align-<?php echo esc_attr( $page_title_alignment ); ?>">
    <?php if ( $overlay_enabled ) : ?>
        <div class="zozo-page-title-overlay"></div>
    <?php endif; ?>
    <div class="container">
        <h1 class="title-heading">
            <?php echo esc_html( $title ); ?>
        </h1>
        <div class="zozo-event-breadcrumb">
            <a href="<?php echo esc_url( home_url( '/' ) ); ?>">
                <?php esc_html_e( 'Home', 'zeventra' ); ?>
            </a>
            <span class="separator"><i class="fa-solid fa-angle-right"></i></span>
            <?php if ( is_singular( 'zozo_event' ) ) : ?>
                <a href="<?php echo esc_url( get_post_type_archive_link( 'zozo_event' ) ); ?>">
                    <?php esc_html_e( 'Events', 'zeventra' ); ?>
                </a>
                <span class="separator"><i class="fa-solid fa-angle-right"></i></span>
                <span class="current">
                    <?php the_title(); ?>
                </span>
            <?php elseif ( is_tax( 'zozo_organizer' ) ) : ?>
                <a href="<?php echo esc_url( get_post_type_archive_link( 'zozo_event' ) ); ?>">
                    <?php esc_html_e( 'Organizer', 'zeventra' ); ?>
                </a>
                <span class="separator"><i class="fa-solid fa-angle-right"></i></span>
                <span class="current">
                    <?php single_term_title(); ?>
                </span>
            <?php elseif ( is_tax( 'zozo_location' ) ) : ?>
                <a href="<?php echo esc_url( get_post_type_archive_link( 'zozo_event' ) ); ?>">
                    <?php esc_html_e( 'Location', 'zeventra' ); ?>
                </a>
                <span class="separator"><i class="fa-solid fa-angle-right"></i></span>
                <span class="current">
                    <?php single_term_title(); ?>
                </span>
            <?php elseif ( is_tax( 'zozo_event_category' ) ) : ?>
                <a href="<?php echo esc_url( get_post_type_archive_link( 'zozo_event' ) ); ?>">
                    <?php esc_html_e( 'Category', 'zeventra' ); ?>
                </a>
                <span class="separator"><i class="fa-solid fa-angle-right"></i></span>
                <span class="current">
                    <?php single_term_title(); ?>
                </span>
            <?php elseif ( is_tax( 'zozo_event_tag' ) ) : ?>
                <a href="<?php echo esc_url( get_post_type_archive_link( 'zozo_event' ) ); ?>">
                    <?php esc_html_e( 'Tag', 'zeventra' ); ?>
                </a>
                <span class="separator"><i class="fa-solid fa-angle-right"></i></span>
                <span class="current">
                    <?php single_term_title(); ?>
                </span>
            <?php elseif ( is_tax( 'zozo_event_label' ) ) : ?>
                <a href="<?php echo esc_url( get_post_type_archive_link( 'zozo_event' ) ); ?>">
                    <?php esc_html_e( 'Label', 'zeventra' ); ?>
                </a>
                <span class="separator"><i class="fa-solid fa-angle-right"></i></span>
                <span class="current">
                    <?php single_term_title(); ?>
                </span>
            <?php elseif ( is_post_type_archive( 'zozo_event' ) ) : ?>
                <span class="current">
                    <?php esc_html_e( 'All Events', 'zeventra' ); ?>
                </span>
            <?php else : ?>
                <span class="current">
                    <?php echo esc_html( $title ); ?>
                </span>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php
}