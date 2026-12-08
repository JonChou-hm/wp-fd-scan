<?php 
/**
 * Plugin Name: AA Block country with redirect
 * Plugin URI: https://wordpress.org/plugins/aa-block-country-with-redirect/
 * Description: It's a nice plugin with which you can redirect your visitor according to their country. You just include country code by settings.
 * Version: 1.0.1
 * Author: Syed Ashik Mahmud
 * Author URI: https://aaextensions.com
 * License: GPL2
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 **/
	
// 1. GET USER IP
function aa_block_country_get_user_ip() {
    $client  = $_SERVER['HTTP_CLIENT_IP'] ?? '';
    $forward = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    $remote  = $_SERVER['REMOTE_ADDR'] ?? '';

    if ( filter_var( $client, FILTER_VALIDATE_IP ) ) {
        return $client;
    } elseif ( filter_var( $forward, FILTER_VALIDATE_IP ) ) {
        return $forward;
    } else {
        return $remote;
    }
}

// 2. REDIRECT BASED ON COUNTRY
function aa_block_country_check_and_redirect() {
    if ( is_admin() ) return;

    $ip = aa_block_country_get_user_ip();
    $country_code = get_option( 'aa_block_fallback_country', 'ZZ' );

    if ( get_option( 'aa_block_use_ip_api', '1' ) === '1' ) {
        $response = wp_remote_get( "http://ip-api.com/json/" . $ip );
        if ( is_array( $response ) && ! is_wp_error( $response ) ) {
            $body = json_decode( wp_remote_retrieve_body( $response ) );
            if ( isset( $body->countryCode ) ) {
                $country_code = sanitize_text_field( $body->countryCode );
            }
        }
    }

    $redirect_url = esc_url( get_option( 'aa_block_redirect_url', site_url() ) );

    // Per-post or custom post type logic
    if ( is_singular() ) {
        $post_id = get_queried_object_id();
        $enabled = get_post_meta( $post_id, '_aa_block_enable', true );
        $custom_blocked = get_post_meta( $post_id, '_aa_block_countries', true );
        $custom_blocked = array_filter( array_map( 'trim', explode( ',', $custom_blocked ) ) );

        if ( $enabled === '1' && in_array( $country_code, $custom_blocked, true ) ) {
            wp_redirect( $redirect_url );
            exit;
        }
    }

    // Global fallback
    if ( get_option( 'aa_block_enabled', '1' ) === '1' ) {
        $global_blocked = array_map( 'trim', explode( ',', get_option( 'aa_block_countries', '' ) ) );
        if ( in_array( $country_code, $global_blocked, true ) ) {
            wp_redirect( $redirect_url );
            exit;
        }
    }
}
add_action( 'template_redirect', 'aa_block_country_check_and_redirect' );

// 3. META BOX FOR POSTS, PAGES, CUSTOM POST TYPES
function aa_block_country_add_meta_box() {
    $post_types = get_post_types( [ 'public' => true ], 'names' );
    foreach ( $post_types as $post_type ) {
        add_meta_box(
            'aa_block_country_meta',
            'AA Country Block Options',
            'aa_block_country_meta_callback',
            $post_type,
            'side'
        );
    }
}
add_action( 'add_meta_boxes', 'aa_block_country_add_meta_box' );

function aa_block_country_meta_callback( $post ) {
    $enabled = get_post_meta( $post->ID, '_aa_block_enable', true );
    $countries = get_post_meta( $post->ID, '_aa_block_countries', true );

    wp_nonce_field( 'aa_block_country_meta_box', 'aa_block_country_meta_box_nonce' );
    ?>
    <p>
        <label>
            <input type="checkbox" name="aa_block_enable" value="1" <?php checked( $enabled, '1' ); ?> />
            Enable Country Blocking for this Post/Page
        </label>
    </p>
    <p>
        <label for="aa_block_countries">Blocked Country Codes</label>
        <input type="text" name="aa_block_countries" id="aa_block_countries"
               value="<?php echo esc_attr( $countries ); ?>" class="widefat" />
        <small>Comma-separated country codes (e.g., US,IN,FR)</small>
    </p>
    <?php
}

function aa_block_country_save_meta_box( $post_id ) {
    if ( ! isset( $_POST['aa_block_country_meta_box_nonce'] ) ) return;
    if ( ! wp_verify_nonce( $_POST['aa_block_country_meta_box_nonce'], 'aa_block_country_meta_box' ) ) return;
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
    if ( ! current_user_can( 'edit_post', $post_id ) ) return;

    $enabled = isset( $_POST['aa_block_enable'] ) ? '1' : '';
    $countries = isset( $_POST['aa_block_countries'] ) ? sanitize_text_field( $_POST['aa_block_countries'] ) : '';

    update_post_meta( $post_id, '_aa_block_enable', $enabled );
    update_post_meta( $post_id, '_aa_block_countries', $countries );
}
add_action( 'save_post', 'aa_block_country_save_meta_box' );
		
		
