<?php
/**
 * Functions
 *
 * @package GamiPress\OpenBadges\Functions
 * @since 1.0.0
 */
// Exit if accessed directly
if( !defined( 'ABSPATH' ) ) exit;

/**
 * Generate Open Badge for a user earning.
 *
 * @since 1.0.0
 *
 * @param object $user_earning User earning object.
 *
 * @return string|false Generated badge JSON or false.
 */
function gamipress_openbadges_generate_badge( $user_earning ) {

    if ( ! (bool) gamipress_get_option( 'openbadges_enable', false ) ) return false;

    // Validate user earning.
    if ( ! is_object( $user_earning ) || empty( $user_earning->user_earning_id )
        || empty( $user_earning->post_id )
        || empty( $user_earning->user_id )
    )
        return false;

    $user_earning_id = absint( $user_earning->user_earning_id );
    $achievement_id = absint( $user_earning->post_id );
    $user_id = absint( $user_earning->user_id );

    // Check achievement type.
    if ( ! in_array( gamipress_get_post_field( 'post_type', $achievement_id ), gamipress_get_achievement_types_slugs(), true ) )
        return false;

    // Check if badge already exists.
    $existing_badge = gamipress_openbadges_get_badge_by_earning_id( $user_earning_id );

    if ( ! empty( $existing_badge ) ) return $existing_badge;

    // Get achievement post.
    $achievement = gamipress_get_post( $achievement_id );

    if ( ! $achievement ) return false;

    $badge_name = $achievement->post_title;
    $badge_description = sanitize_text_field( $achievement->post_content );

    $credential_id = home_url( '/credentials/' . $user_earning_id );
    $achievement_badge_id = get_permalink( $achievement_id );

    // Get achievement criteria.
    $achievement_steps = gamipress_get_achievement_steps( $achievement_id );

    $criteria = array();

    foreach ( $achievement_steps as $step ) {
        $criteria[] = $step->post_title;
    }

    $criteria = trim( implode( '<br>', $criteria ) );

    // Get credential recipient.
    $credential_recipient = gamipress_openbadges_create_credential_recipient( $user_id );

    // Get achievement image.
    $image_url = get_the_post_thumbnail_url( $achievement_id, 'full' );

    // Build badge.
    $openbadge = gamipress_openbadges_build_open_badge(
        $credential_id,
        $credential_recipient,
        $achievement_badge_id,
        $badge_name,
        $badge_description,
        $criteria,
        $image_url
    );

    // Save badge for this earning.
    gamipress_openbadges_save_badge_for_earning( $user_earning_id, $openbadge );

    return $openbadge;
}

/**
 * Format a JSON string for safe display inside an HTML <pre> block.
 *
 * Adds indentation and line breaks so the JSON is human-readable,
 * then escapes it for safe output inside <pre><code> tags.
 *
 * @param string $json JSON string (e.g. output of json_encode()).
 * @return string HTML-safe formatted JSON wrapped in <pre><code>.
 */
function gamipress_openbadges_format_json_for_html( string $json ): string {

    // Decode to validate the JSON and normalize its structure.
    $decoded = json_decode( $json, true );

    if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {

        // If it's not valid JSON, show the original string escaped with a note.
        $escaped = htmlspecialchars( $json, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );

        return '<pre><code class="language-json">' . $escaped . '</code></pre>';
    }

    // Pretty-print with indentation, line breaks and preserved unicode/slashes.
    $pretty = json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

    if ( false === $pretty ) $pretty = $json;

    // Escape for safe HTML output inside <pre>.
    $escaped = htmlspecialchars( $pretty, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );

    return sprintf( '<pre><code class="language-json">%s</code></pre>', $escaped );
}

/**
 * Create credential subject
 *
 * @since 1.0.0
 *
 * @param int       $user_id
 * 
 * @return array    $credential_recipient
 */
function gamipress_openbadges_create_credential_recipient( $user_id ) {

    $user = get_userdata( $user_id );

    if ( $user ) {
        $recipient_email = $user->user_email;
    }

    $salt = wp_generate_password( 32, false );

    $raw_hash = hash(
        'sha256',
        $recipient_email . $salt
    );

    // With algorithm prefix
    $identity_hash = 'sha256$' . $raw_hash;

    $credential_recipient = array(
        'type'      => 'email',
        'hashed'    => true,
        'salt'      => $salt,
        'identity'  => $identity_hash,
    );

    return $credential_recipient;

}

/**
 * Get issuer
 *
 * @since 1.0.0
 * 
 * @return array    $issuer
 */
function gamipress_openbadges_get_issuer() {

    $issuer_name = gamipress_get_option( 'openbadges_issuer_name', false );
    $issuer_url = gamipress_get_option( 'openbadges_issuer_url', false );
    $issuer_email = gamipress_get_option( 'openbadges_issuer_email', false );

    $issuer_name = ! empty( $issuer_name ) ? $issuer_name : get_bloginfo( 'name' );
    $issuer_url = ! empty( $issuer_url ) ? $issuer_url : home_url();
    $issuer_email = ! empty( $issuer_email ) ? $issuer_email : get_option( 'admin_email' );

    $issuer = array(
        'type' => 'Issuer',
        'id' => $issuer_url . '/issuer',
        'name' => $issuer_name,
        'url' => $issuer_url,
        'email' => $issuer_email,
    );

    return $issuer;

}

/**
 * Build the Open Badge
 *
 * @since 1.0.0
 * 
 * @return string
 */
function gamipress_openbadges_build_open_badge( $credential_id, $credential_recipient, $achievement_badge_id, $badge_name, $badge_description, $criteria, $image_url ) {

    $now = (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

    $openbadge_array = array(
        '@context' => 'https://w3id.org/openbadges/v2',
        'id' => $credential_id,
        'type' => 'Assertion',
        'name' => $badge_name,
        'recipient' => $credential_recipient,
        'badge' => array(
            'type' => 'BadgeClass',
            'id' => $achievement_badge_id,
            'name' => $badge_name,
            'description' => $badge_description,
            'image' => $image_url,
            'criteria' => array(
                'narrative' => $criteria,
            ),
            'issuer' => gamipress_openbadges_get_issuer(),
        ),
        'verification' => array(
            'type' => 'hosted',
        ),
        'issuedOn' => $now,
        'image' => $image_url,
    );

    // Generate Open Badge json
    $openbadge = wp_json_encode( $openbadge_array, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
    
    return $openbadge;
}

/**
 * Open Badges text used on single templates
 *
 * @since  7.9.8
 *
 * @param  int $post_id Achievement ID.
 * @param  int $user_id User ID.
 *
 * @return string       HTML Markup.
 */
function gamipress_get_openbadges_header_text( $post_id = 0, $user_id = 0 ) {

    if ( ! (bool) gamipress_get_option( 'openbadges_enable', false ) ) return '';

    $user_earning = null;

    // Check if function called as gamipress_get_credential_text( $user_earning )
    if( gettype( $post_id ) === 'object' && property_exists( $post_id, 'user_earning_id' ) )
        $user_earning = $post_id;

    if( $user_earning === null )
        $user_earning = gamipress_get_last_earning( array( 'post_id' => $post_id, 'user_id' => $user_id ) );

    if( $user_earning === null ) return '';

    $post_id = $user_earning->post_id;
    $user_id = $user_earning->user_id;

    $user = get_user_by( 'id', $user_id );

    if ( $user ) {

        $verified_message = '&#10003; ' . __( 'Verified - This is an authentic badge', 'gamipress');

        $openbadges_verified_display = '<div class="gamipress-message-success">'
                    . '<div class="gamipress-message-success-content">'
                        . $verified_message
                    . '</div>'
                . '</div>';

        $issuer_name = gamipress_get_option( 'openbadges_issuer_name', false );
        $issuer_name = ! empty( $issuer_name ) ? $issuer_name : get_bloginfo( 'name' );
    
        $issued_by = '<p>' . esc_html__( 'Issued by ', 'gamipress' ). '<strong>' . $issuer_name . '</strong></p>';

        $openbadges_header = $openbadges_verified_display . $issued_by;

        return $openbadges_header;
    }
}

/**
 * Open Badges text used on single templates
 *
 * @since  7.9.8
 *
 * @param int|stdClass  $post_id Achievement ID or User Earning.
 * @param int           $user_id User ID.
 *
 * @return string       HTML Markup.
 */
function gamipress_get_openbadges_footer_text( $post_id = 0, $user_id = 0 ) {

    if ( ! (bool) gamipress_get_option( 'openbadges_enable', false ) ) return '';

    $user_earning = null;

    // Check if function called as gamipress_get_openbadges_footer_text( $user_earning )
    if( gettype( $post_id ) === 'object' && property_exists( $post_id, 'user_earning_id' ) ) {
        $user_earning = $post_id;
    }

    if( $user_earning === null )
        $user_earning = gamipress_get_last_earning( array( 'post_id' => $post_id, 'user_id' => $user_id ) );

    if( $user_earning === null ) return '';

    $post_id = $user_earning->post_id;
    $user_id = $user_earning->user_id;

    $user = get_user_by( 'id', $user_id );

    if ( ! $user ) return '';

    // Generate Open Badge if it doesn't exist.
    $json = gamipress_openbadges_generate_badge( $user_earning );

    if ( ! $json ) return '';

    $filename = gamipress_encode_credential_id( absint( $user_earning->user_earning_id ) ) . '.json';

    ob_start();
    ?>
    <div class="gamipress-openbadge-actions">
        <button href="button" class="button gamipress-openbadge-toggle">
            <?php echo __('View Open Badge'); ?>
        </button>
        <button type="button" class="button gamipress-openbadge-download" data-json="<?php echo esc_attr( $json ); ?>" data-filename="<?php echo esc_attr( $filename ); ?>">
            <?php echo esc_html__( 'Download Open Badge (JSON)' ); ?>
        </button>
        <div class="gamipress-openbadge-json" style="display: none;"><?php echo gamipress_openbadges_format_json_for_html( $json ); ?></div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Get the saved Open Badge.
 *
 * @param int  $user_earning_id
 * @param bool $as_array
 * @return string|array|false
 */
function gamipress_openbadges_get_badge_by_earning_id( $user_earning_id, $as_array = false ) {

    $user_earning_id = absint( $user_earning_id );

    if ( ! $user_earning_id ) return false;

    $badge_json = gamipress_get_user_earning_meta( $user_earning_id, '_gamipress_openbadge_json', true );

    if ( empty( $badge_json ) ) return false;

    if ( $as_array ) {
        $decoded = json_decode( $badge_json, true );
        return ( json_last_error() === JSON_ERROR_NONE ) ? $decoded : false;
    }

    return $badge_json;
}

/**
 * Save the JSON Open Badge
 *
 * @param int    $user_earning_id
 * @param string $badge_json
 * @return int|bool
 */
function gamipress_openbadges_save_badge_for_earning( $user_earning_id, $badge_json ) {

    $user_earning_id = absint( $user_earning_id );

    if ( ! $user_earning_id || empty( $badge_json ) ) return false;

    return gamipress_update_user_earning_meta( $user_earning_id, '_gamipress_openbadge_json', $badge_json );
}