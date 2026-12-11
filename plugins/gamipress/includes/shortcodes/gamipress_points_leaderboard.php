<?php
/**
 * GamiPress Points Leaderboard Shortcode
 *
 * @package     GamiPress\Shortcodes\Shortcode\GamiPress_Points_Leaderboard
 * @author      GamiPress <contact@gamipress.com>, Ruben Garcia <rubengcdev@gmail.com>
 * @since       1.0.0
 */
// Exit if accessed directly
if( !defined( 'ABSPATH' ) ) exit;

/**
 * Register [gamipress_points_leaderboard] shortcode
 *
 * @since 1.0.0
 */
function gamipress_register_points_leaderboard_shortcode() {

    gamipress_register_shortcode( 'gamipress_points_leaderboard', array(
        'name'              => __( 'Leaderboard', 'gamipress' ),
        'description'       => __( 'Display a leaderboard of users ranked by points.', 'gamipress' ),
        'icon' 	            => 'leaderboard',
        'group' 	        => 'gamipress',
        'output_callback'   => 'gamipress_points_leaderboard_shortcode',
        'fields'      => array(
            'type' => array(
                'name'              => __( 'Points Type', 'gamipress' ),
                'tooltip'           => __( 'Points type used to rank users in the leaderboard.', 'gamipress' ),
                'label_cb'          => 'cmb_tooltip_label_cb',
                'shortcode_desc'    => __( 'The points type slug.', 'gamipress' ),
                'type'              => 'select',
                'classes' 	        => 'gamipress-selector',
                'attributes' 	    => array(
                    'data-placeholder' => __( 'Choose a points type', 'gamipress' ),
                ),
                'options_cb'        => 'gamipress_options_cb_points_types',
                'default'           => '',
                'option_none'       => true,
                'option_all'        => false,
            ),
            'users' => array(
                'name'      => __( 'Number of Users', 'gamipress' ),
                'tooltip'   => __( 'Number of users to display in the leaderboard. Accepts a number between 1 and 10. By default, 10.', 'gamipress' ),
                'label_cb'  => 'cmb_tooltip_label_cb',
                'type'      => 'text',
                'default'   => '10',
                'attributes' => array(
                    'type' => 'number',
                )
            ),
        ),
    ) );

}
add_action( 'init', 'gamipress_register_points_leaderboard_shortcode' );

/**
 * Site Points Shortcode.
 *
 * @since  1.0.0
 *
 * @param  array    $atts       Shortcode attributes
 * @param  string   $content    Shortcode content
 *
 * @return string 	   HTML markup
 */
function gamipress_points_leaderboard_shortcode( $atts = array(), $content = '' ) {

    global $gamipress_template_args;

    // Initialize GamiPress template args global
    $gamipress_template_args = array();

    $shortcode = 'gamipress_points_leaderboard';

    $atts = shortcode_atts( array(
        // Points atts
        'type'       => '',
        'users'             => 10,
    ), $atts, $shortcode );

    // Sanitize users
    $atts['users'] = absint( $atts['users'] );

    if( $atts['users'] < 1 || $atts['users'] > 10 ) $atts['users'] = 10;

    // ---------------------------
    // Shortcode Errors
    // ---------------------------

    // Check if points type is valid
    if ( ! in_array( $atts['type'], gamipress_get_points_types_slugs() ) ) {
        return gamipress_shortcode_error( __( 'The type provided isn\'t a valid registered points type.', 'gamipress' ), $shortcode );
    }

    // ---------------------------
    // Shortcode Processing
    // ---------------------------

    // Enqueue assets
    gamipress_enqueue_scripts();

    // GamiPress template args global
    $gamipress_template_args = $atts;
    $gamipress_template_args['user_id'] = get_current_user_id();

    $gamipress_template_args['columns'] = array();
    $gamipress_template_args['columns']['position']     = __( '#', 'gamipress' );
    $gamipress_template_args['columns']['user_id']      = __( 'User', 'gamipress' );
    $gamipress_template_args['columns']['points']       = gamipress_get_points_type_plural( $atts['type'] );

    $gamipress_template_args['results'] = gamipress_points_leaderboard_get_results( $atts['type'], $atts['users'] );

    // Get the results

    if( ! is_array( $gamipress_template_args['results'] ) )
        $gamipress_template_args['results'] = array();

    // Template rendering
    ob_start();
    gamipress_get_template_part( 'points-leaderboard', $atts['type'] );
    $output = ob_get_clean();

    /**
     * Filter to override shortcode output
     *
     * @since 1.6.5
     *
     * @param string    $output     Final output
     * @param array     $atts       Shortcode attributes
     * @param string    $content    Shortcode content
     */
    return apply_filters( 'gamipress_points_leaderboard_shortcode_output', $output, $atts, $content );

}

/**
 * Get the points leaderboard results
 *
 * @since
 *
 * @param string    $points_type
 * @param int       $limit
 *
 * @return array
 */
function gamipress_points_leaderboard_get_results( $points_type = '', $limit = 10 ) {

    global $wpdb;

    if( $limit < 1 || $limit > 10 ) $limit = 10;

    if ( ! in_array( $points_type, gamipress_get_points_types_slugs() ) )
        return array();

    gamipress_get_cache( 'points_leaderboard_type', $points_type );

    $cache = gamipress_get_cache( 'gamipress_points_leaderboard_results', array(), false );
    if( ! is_array( $cache ) ) $cache = array();

    // If result already cached, return it
    if( isset( $cache[$points_type] ) ) return $cache[$points_type];

    // Query users
    $results = $wpdb->get_results( $wpdb->prepare( "
        SELECT pl.position, pl.user_id, pl.points
        FROM (
            SELECT
                ROW_NUMBER() OVER ( ORDER BY CAST( um.meta_value AS SIGNED ) DESC, um.user_id ASC) AS position,
                um.user_id,
                CAST(um.meta_value AS SIGNED) AS points
            FROM {$wpdb->usermeta} AS um
            INNER JOIN {$wpdb->users} AS u ON u.ID = um.user_id
            WHERE um.meta_key = %s
        ) AS pl
        ORDER BY pl.position ASC
        LIMIT %d OFFSET 0",
        '_gamipress_' . $points_type . '_points',
        $limit
    ), ARRAY_A );

    // Cache result
    $cache[$points_type] = $results;
    gamipress_set_cache( 'gamipress_points_leaderboard_results', $cache );

    return $results;

}
