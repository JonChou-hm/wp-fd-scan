<?php
namespace GSTEAM;

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Finds the posts that use each shortcode, for the Used On column.
 *
 * Covers the [gsteam] shortcode in post content (classic editor, WPBakery and
 * shortcode widgets inside posts), the Gutenberg block, the Divi 5 module and
 * the Elementor widget. Widget areas and other page builders are not scanned.
 */
class Shortcode_Usage {

    const CACHE_KEY = 'gsteam_shortcode_usage';

    /**
     * Blocks that save a shortcode id: the Gutenberg block and the Divi 5 module.
     */
    const BLOCKS = [ 'gsteam/shortcodes', 'gsteam/team-shortcode' ];

    public function __construct() {
        add_action( 'wp_ajax_gsteam_get_shortcode_usage', [ $this, 'send_usage' ] );
        add_action( 'save_post', [ $this, 'clear_cache' ] );
        add_action( 'deleted_post', [ $this, 'clear_cache' ] );
        add_action( 'trashed_post', [ $this, 'clear_cache' ] );
        add_action( 'untrashed_post', [ $this, 'clear_cache' ] );
        add_action( 'gs_team_shortcode_created', [ $this, 'clear_cache' ] );
    }

    public function clear_cache() {
        delete_transient( self::CACHE_KEY );
    }

    public function send_usage() {

        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( __( 'Unauthorised Request', 'gsteam' ), 401 );

        $usage = get_transient( self::CACHE_KEY );

        if ( ! is_array( $usage ) ) {
            $usage = $this->find_usage();
            set_transient( self::CACHE_KEY, $usage, HOUR_IN_SECONDS );
        }

        wp_send_json_success( (object) $usage );
    }

    private function find_usage() {

        $found = [];

        foreach ( $this->get_content_rows() as $row ) {
            foreach ( $this->ids_in_content( $row->post_content ) as $shortcode_id ) {
                $found[ $shortcode_id ][ $row->ID ] = true;
            }
        }

        foreach ( $this->get_elementor_rows() as $row ) {
            foreach ( $this->ids_in_elementor( json_decode( $row->meta_value, true ) ) as $shortcode_id ) {
                $found[ $shortcode_id ][ $row->post_id ] = true;
            }
        }

        $usage = [];

        foreach ( $found as $shortcode_id => $post_ids ) {
            $usage[ $shortcode_id ] = array_map( [ $this, 'describe_post' ], array_keys( $post_ids ) );
        }

        return $usage;
    }

    private function statuses_sql() {
        return "'publish', 'future', 'draft', 'pending', 'private'";
    }

    private function get_content_rows() {

        global $wpdb;

        $likes = [ '%' . $wpdb->esc_like( '[gsteam' ) . '%' ];

        foreach ( self::BLOCKS as $block ) {
            $likes[] = '%' . $wpdb->esc_like( '<!-- wp:' . $block ) . '%';
        }

        $where = implode( ' OR ', array_fill( 0, count( $likes ), 'post_content LIKE %s' ) );

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT ID, post_content FROM {$wpdb->posts}
            WHERE post_status IN ( {$this->statuses_sql()} )
            AND post_type NOT IN ( 'revision', 'attachment', 'nav_menu_item' )
            AND ( {$where} )",
            $likes
        ) );
    }

    private function get_elementor_rows() {

        global $wpdb;

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m
            INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
            WHERE m.meta_key = '_elementor_data'
            AND p.post_status IN ( {$this->statuses_sql()} )
            AND p.post_type <> 'revision'
            AND m.meta_value LIKE %s",
            '%' . $wpdb->esc_like( '"widgetType":"gs-team-members"' ) . '%'
        ) );
    }

    private function ids_in_content( $content ) {

        $ids = [];

        // [gsteam id=5], [gsteam id="5"]; also matches WPBakery's saved shortcode.
        if ( preg_match_all( '/\[gsteam\b[^\]]*?\bid=["\']?(\d+)/', $content, $matches ) ) {
            $ids = $matches[1];
        }

        foreach ( self::BLOCKS as $block ) {

            if ( ! preg_match_all( '/<!-- wp:' . preg_quote( $block, '/' ) . '(?:\s+(\{.*?\}))?\s*\/?-->/s', $content, $blocks ) ) continue;

            foreach ( $blocks[1] as $attributes ) {

                $attributes = json_decode( $attributes, true );
                $value      = $attributes['shortcode'] ?? '';

                // Divi 5 keeps it as shortcode.innerContent.desktop.value.
                if ( is_array( $value ) ) $value = $value['innerContent']['desktop']['value'] ?? '';

                $ids[] = ! empty( $value ) ? $value : $this->default_id();
            }
        }

        return array_filter( array_map( 'absint', $ids ) );
    }

    private function ids_in_elementor( $elements ) {

        $ids = [];

        if ( ! is_array( $elements ) ) return $ids;

        foreach ( $elements as $element ) {

            // The widget has no default, so an empty setting renders nothing.
            if ( isset( $element['widgetType'] ) && 'gs-team-members' === $element['widgetType'] && ! empty( $element['settings']['gs_team_shortcode'] ) ) {
                $ids[] = absint( $element['settings']['gs_team_shortcode'] );
            }

            if ( ! empty( $element['elements'] ) ) {
                $ids = array_merge( $ids, $this->ids_in_elementor( $element['elements'] ) );
            }
        }

        return array_filter( $ids );
    }

    /**
     * The block and Divi module fall back to the first shortcode when none is picked.
     */
    private function default_id() {

        static $default_id = null;

        if ( null === $default_id ) {
            $shortcodes = array_values( (array) get_shortcodes() );
            $default_id = empty( $shortcodes ) ? 0 : absint( $shortcodes[0]['id'] );
        }

        return $default_id;
    }

    private function describe_post( $post_id ) {

        $type = get_post_type_object( get_post_type( $post_id ) );

        return [
            'id'       => $post_id,
            'title'    => get_the_title( $post_id ) ?: __( '(no title)', 'gsteam' ),
            'type'     => $type ? $type->labels->singular_name : '',
            'edit_url' => get_edit_post_link( $post_id, 'raw' ),
        ];
    }

}
