<?php
namespace Zeventra_Event_Builder\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Event_Query_Helper {

    /* 
     * Authors
     */
    public function get_authors() {
        $users = get_users( [
            'has_published_posts' => true,
            'fields'              => [ 'ID', 'display_name' ],
        ] );

        return ! empty( $users )
            ? wp_list_pluck( $users, 'display_name', 'ID' )
            : [];
    }

    /* 
     * Generic Taxonomy Terms
     */
    public function get_categories( $taxonomy = 'zozo_event_category', $type = 'term_id' ) {
        $terms = get_terms( [
            'taxonomy'   => $taxonomy,
            'hide_empty' => true,
        ] );

        if ( empty( $terms ) || is_wp_error( $terms ) ) {
            return [];
        }

        $options = [];
        foreach ( $terms as $term ) {
            $options[ $term->{$type} ] = $term->name;
        }

        return $options;
    }

    /* 
     * Organizers
     */
    public function get_organizers( $type = 'term_id' ) {
        return $this->get_categories( 'zozo_organizer', $type );
    }

    /* 
     * Locations
     */
    public function get_locations( $type = 'term_id' ) {
        return $this->get_categories( 'zozo_location', $type );
    }

    /* 
     * Event Categories
     */
    public function get_event_categories( $type = 'term_id' ) {
        return $this->get_categories( 'zozo_event_category', $type );
    }

    /* 
     * Event Tags
     */
    public function get_event_tags( $type = 'term_id' ) {
        return $this->get_categories( 'zozo_event_tag', $type );
    }

    /* 
     * Event Labels
     */
    public function get_event_labels( $type = 'term_id' ) {
        return $this->get_categories( 'zozo_event_label', $type );
    }

    /* 
     * Posts
     */
    public function get_posts( $post_type = 'zozo_event' ) {
        $posts = get_posts( [
            'post_type'      => $post_type,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
        ] );

        return ! empty( $posts )
            ? wp_list_pluck( $posts, 'post_title', 'ID' )
            : [];
    }

    /* 
     * Order By
    */
    public function get_orderby_options() {
        return [
            'ID'            => esc_html__( 'Event ID', 'zeventra' ),
            'title'         => esc_html__( 'Title', 'zeventra' ),
            'date'          => esc_html__( 'Date', 'zeventra' ),
            'latest'        => esc_html__( 'Latest Events', 'zeventra' ),
            'upcomming'     => esc_html__( 'Upcomming Events', 'zeventra' ),
    
        ];
    }
}