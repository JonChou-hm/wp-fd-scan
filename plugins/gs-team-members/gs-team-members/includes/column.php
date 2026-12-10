<?php

namespace GSTEAM;

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Column {

    public function __construct() {
        add_filter( 'manage_edit-gs_team_columns', [ $this, 'screen_columns' ] );
        add_action( 'manage_posts_custom_column', [ $this, 'columns_content' ], 10, 2 );
        add_action( 'manage_posts_custom_column', [ $this, 'populate_columns' ] );
        add_filter( 'manage_edit-gs_team_sortable_columns', [ $this, 'sort' ] );        
    }

    function get_tax_option( $key ) {
        return plugin()->builder->get_tax_option( $key );
    }

    function screen_columns( $columns ) {

        $is_enabled_group_tax       = $this->get_tax_option('enable_group_tax') === 'on';
        $is_enabled_tag_tax         = $this->get_tax_option('enable_tag_tax') === 'on';
        $is_enabled_language_tax    = gtm_fs()->is_paying_or_trial() && $this->get_tax_option('enable_language_tax') === 'on';
        $is_enabled_location_tax    = gtm_fs()->is_paying_or_trial() && $this->get_tax_option('enable_location_tax') === 'on';
        $is_enabled_gender_tax      = gtm_fs()->is_paying_or_trial() && $this->get_tax_option('enable_gender_tax') === 'on';
        $is_enabled_specialty_tax   = gtm_fs()->is_paying_or_trial() && $this->get_tax_option('enable_specialty_tax') === 'on';
        $is_enabled_extra_one_tax   = gtm_fs()->is_paying_or_trial() && $this->get_tax_option('enable_extra_one_tax') === 'on';
        $is_enabled_extra_two_tax   = gtm_fs()->is_paying_or_trial() && $this->get_tax_option('enable_extra_two_tax') === 'on';
        $is_enabled_extra_three_tax = gtm_fs()->is_paying_or_trial() && $this->get_tax_option('enable_extra_three_tax') === 'on';
        $is_enabled_extra_four_tax  = gtm_fs()->is_paying_or_trial() && $this->get_tax_option('enable_extra_four_tax') === 'on';
        $is_enabled_extra_five_tax  = gtm_fs()->is_paying_or_trial() && $this->get_tax_option('enable_extra_five_tax') === 'on';

        unset( $columns['date'] );

        if ( $is_enabled_group_tax ) unset( $columns['taxonomy-gs_team_group'] );
        if ( $is_enabled_tag_tax ) unset( $columns['taxonomy-gs_team_tag'] );
        if ( $is_enabled_language_tax ) unset( $columns['taxonomy-gs_team_language'] );
        if ( $is_enabled_location_tax ) unset( $columns['taxonomy-gs_team_location'] );
        if ( $is_enabled_gender_tax ) unset( $columns['taxonomy-gs_team_gender'] );
        if ( $is_enabled_specialty_tax ) unset( $columns['taxonomy-gs_team_specialty'] );
        if ( $is_enabled_extra_one_tax ) unset( $columns['taxonomy-gs_team_extra_one'] );
        if ( $is_enabled_extra_two_tax ) unset( $columns['taxonomy-gs_team_extra_two'] );
        if ( $is_enabled_extra_three_tax ) unset( $columns['taxonomy-gs_team_extra_three'] );
        if ( $is_enabled_extra_four_tax ) unset( $columns['taxonomy-gs_team_extra_four'] );
        if ( $is_enabled_extra_five_tax ) unset( $columns['taxonomy-gs_team_extra_five'] );

        $columns['title']                           = __( 'Member Name', 'gsteam' );
        $columns['gsteam_featured_image']           = __( 'Member Image', 'gsteam' );
        $columns['_gs_com']                         = __( 'Company', 'gsteam' );
        $columns['_gs_des']                         = __( 'Designation', 'gsteam' );

        if ( $is_enabled_group_tax ) $columns['taxonomy-gs_team_group'] = $this->get_tax_option('group_tax_plural_label');
        if ( $is_enabled_tag_tax ) $columns['taxonomy-gs_team_tag'] = $this->get_tax_option('tag_tax_plural_label');
        if ( $is_enabled_language_tax ) $columns['taxonomy-gs_team_language'] = $this->get_tax_option('language_tax_plural_label');
        if ( $is_enabled_location_tax ) $columns['taxonomy-gs_team_location'] = $this->get_tax_option('location_tax_plural_label');
        if ( $is_enabled_gender_tax ) $columns['taxonomy-gs_team_gender'] = $this->get_tax_option('gender_tax_plural_label');
        if ( $is_enabled_specialty_tax ) $columns['taxonomy-gs_team_specialty'] = $this->get_tax_option('specialty_tax_plural_label');
        if ( $is_enabled_extra_one_tax ) $columns['taxonomy-gs_team_extra_one'] = $this->get_tax_option('extra_one_tax_plural_label');
        if ( $is_enabled_extra_two_tax ) $columns['taxonomy-gs_team_extra_two'] = $this->get_tax_option('extra_two_tax_plural_label');
        if ( $is_enabled_extra_three_tax ) $columns['taxonomy-gs_team_extra_three'] = $this->get_tax_option('extra_three_tax_plural_label');
        if ( $is_enabled_extra_four_tax ) $columns['taxonomy-gs_team_extra_four'] = $this->get_tax_option('extra_four_tax_plural_label');
        if ( $is_enabled_extra_five_tax ) $columns['taxonomy-gs_team_extra_five'] = $this->get_tax_option('extra_five_tax_plural_label');

        $columns['date'] = __( 'Date', 'gsteam' );

        return $columns;
    }

    function featured_image( $post_ID ) {

        $post_thumbnail_id = get_post_thumbnail_id( $post_ID );

        if ( ! $post_thumbnail_id ) return '';

        // The attachment may have been deleted while the member still points to it.
        $post_thumbnail_img = wp_get_attachment_image_src( $post_thumbnail_id );

        return ( is_array( $post_thumbnail_img ) && ! empty( $post_thumbnail_img[0] ) ) ? $post_thumbnail_img[0] : '';
    }

    function columns_content( $column_name, $post_ID ) {

        if ( 'gsteam_featured_image' !== $column_name ) return;

        $post_featured_image = $this->featured_image( $post_ID );

        if ( ! $post_featured_image ) {
            printf( '<span class="dashicons dashicons-admin-users" style="width:34px;height:34px;font-size:34px;color:#c3c4c7;" role="img" aria-label="%s"></span>', esc_attr__( 'No image', 'gsteam' ) );
            return;
        }

        printf( '<img src="%s" width="34" alt="%s"/>', esc_url( $post_featured_image ), esc_attr( get_the_title( $post_ID ) ) );
    }

    function populate_columns( $column ) {

        if ( ! in_array( $column, [ '_gs_des', '_gs_com' ], true ) ) return;

        $value = get_post_meta( get_the_ID(), $column, true );

        // Empty or non-text values show WordPress's usual dash.
        if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
            echo '<span aria-hidden="true">&#8212;</span>';
            return;
        }

        echo esc_html( $value );
    }

    function sort( $columns ) {
        $columns['taxonomy-gs_team_group'] = 'taxonomy-gs_team_group';
        return $columns;
    }

}