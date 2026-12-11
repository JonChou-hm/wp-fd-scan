<?php
/**
 * Admin General Settings
 *
 * @package     GamiPress\Admin\Settings\General
 * @author      GamiPress <contact@gamipress.com>, Ruben Garcia <rubengcdev@gmail.com>
 * @since       1.3.7
 */
// Exit if accessed directly
if( !defined( 'ABSPATH' ) ) exit;

/**
 * General Open Badges 2.0 meta boxes
 *
 * @since  1.0.0
 *
 * @param array $meta_boxes
 *
 * @return array
 */
function gamipress_openbadges_settings_meta_boxes( $meta_boxes ) {

    $meta_boxes['gamipress-openbadges-settings'] = array(
        'title' => gamipress_dashicon( 'awards' ) . __( 'Open Badges 2.0', 'gamipress' ),
        'fields' => apply_filters( 'gamipress_openbadges_settings_fields', array(
            'openbadges_enable' => array(
                'name' => __( 'Enable Open Badges 2.0', 'gamipress' ),
                'tooltip' => __( 'Enable the issuance of Open Badges 2.0 upon awarding an achievement.', 'gamipress' ),
                'label_cb' => 'cmb_tooltip_label_cb',
                'type' => 'checkbox',
                'classes' => 'gamipress-switch',
            ),
        ) ),
    );

    return $meta_boxes;

}
add_filter( 'gamipress_settings_openbadges_meta_boxes', 'gamipress_openbadges_settings_meta_boxes', 20 );

/**
 * General Open Badges 2.0 meta boxes
 *
 * @since  1.0.0
 *
 * @param array $meta_boxes
 *
 * @return array
 */
function gamipress_openbadges_issuer_details_meta_boxes( $meta_boxes ) {

    $meta_boxes['gamipress-openbadges-issuer-details'] = array(
        'title' => gamipress_dashicon( 'awards' ) . __( 'Issuer details', 'gamipress' ),
        'fields' => apply_filters( 'gamipress_openbadges_issuer_details_fields', array(
            'openbadges_issuer_name' => array(
                'name' => __( 'Issuer name', 'gamipress' ),
                'tooltip' => __( 'Issuer name. By default the site name.', 'gamipress' ),
                'label_cb' => 'cmb_tooltip_label_cb',               
                'type' => 'text',
                'default' => get_bloginfo( 'name' ),
            ),
            'openbadges_issuer_url' => array(
                'name' => __( 'Issuer URL', 'gamipress' ),
                'tooltip' => __( 'Issuer URL. By default the site URL.', 'gamipress' ),
                'label_cb' => 'cmb_tooltip_label_cb',               
                'type' => 'text',
                'default' => home_url(),
            ),
            'openbadges_issuer_email' => array(
                'name' => __( 'Issuer email', 'gamipress' ),
                'tooltip' => __( 'Issuer email. By default the admin email.', 'gamipress' ),
                'label_cb' => 'cmb_tooltip_label_cb',               
                'type' => 'text',
                'default' => get_option( 'admin_email' ),
            ),
        ) ),
    );

    return $meta_boxes;

}
add_filter( 'gamipress_settings_openbadges_meta_boxes', 'gamipress_openbadges_issuer_details_meta_boxes', 30 );