<?php

if (!defined('ABSPATH')) exit;

/**
 * Shared "mentor not found" notice for the insights shortcodes below.
 */
function mhmb_insights_invalid_mentor_notice() {
    return '<div class="notice notice-error"><p><strong>' . esc_html__( 'Mentor does not exist,', 'moustafahesham-mentor-bookings' ) . '</strong> ' . esc_html__( 'check the provided ID.', 'moustafahesham-mentor-bookings' ) . '</p></div>';
}

/**
 * Resolve the mentor_id shortcode attribute into an MHMB_Mentor, or null if invalid.
 *
 * @param array $atts
 * @return MHMB_Mentor|null
 */
function mhmb_insights_get_mentor_from_atts( $atts ) {
    $atts = shortcode_atts( array(
        'mentor_id' => get_the_ID(),
    ), $atts );

    $mentor_post = get_post( intval( $atts['mentor_id'] ) );

    if ( ! $mentor_post || $mentor_post->post_type !== 'mhmb_mentor' ) {
        return null;
    }

    return MHMB_Mentor::get_mentor( $mentor_post->ID );
}

/**
 * Ratio of two session counts as a percentage, clamped to 0-100.
 *
 * @param int $numerator
 * @param int $denominator
 * @return float
 */
function mhmb_insights_percentage( $numerator, $denominator ) {
    if ( ! $denominator ) {
        return 0;
    }

    $percentage = ( $numerator / $denominator ) * 100;
    $percentage = min( 100, max( 0, $percentage ) );

    return round( $percentage, 2 );
}

add_shortcode( 'mhmb_sessions_pending', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    return esc_html( $mentor->get_sessions_by_status( 'pending' ) );
});

add_shortcode( 'mhmb_sessions_payment', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    return esc_html( $mentor->get_sessions_by_status( 'payment' ) );
});

add_shortcode( 'mhmb_sessions_confirmed', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    return esc_html( $mentor->get_sessions_by_status( 'confirmed' ) );
});

add_shortcode( 'mhmb_sessions_cancelled', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    return esc_html( $mentor->get_sessions_by_status( 'cancelled' ) );
});

add_shortcode( 'mhmb_sessions_completed', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    return esc_html( $mentor->get_sessions_by_status( 'completed' ) );
});

add_shortcode( 'mhmb_payment_pending', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    $percentage = mhmb_insights_percentage( $mentor->get_sessions_by_status( 'payment' ), $mentor->get_sessions_by_status( 'pending' ) );
    return esc_html( $percentage . '%' );
});

add_shortcode( 'mhmb_confirmed_pending', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    $percentage = mhmb_insights_percentage( $mentor->get_sessions_by_status( 'confirmed' ), $mentor->get_sessions_by_status( 'pending' ) );
    return esc_html( $percentage . '%' );
});

add_shortcode( 'mhmb_cancelled_pending', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    $percentage = mhmb_insights_percentage( $mentor->get_sessions_by_status( 'cancelled' ), $mentor->get_sessions_by_status( 'pending' ) );
    return esc_html( $percentage . '%' );
});

add_shortcode( 'mhmb_completed_pending', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    $percentage = mhmb_insights_percentage( $mentor->get_sessions_by_status( 'completed' ), $mentor->get_sessions_by_status( 'pending' ) );
    return esc_html( $percentage . '%' );
});

add_shortcode( 'mhmb_confirmed_payment', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    $percentage = mhmb_insights_percentage( $mentor->get_sessions_by_status( 'confirmed' ), $mentor->get_sessions_by_status( 'payment' ) );
    return esc_html( $percentage . '%' );
});

add_shortcode( 'mhmb_completed_payment', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    $percentage = mhmb_insights_percentage( $mentor->get_sessions_by_status( 'completed' ), $mentor->get_sessions_by_status( 'payment' ) );
    return esc_html( $percentage . '%' );
});

add_shortcode( 'mhmb_completed_confirmed', function( $atts ) {
    $mentor = mhmb_insights_get_mentor_from_atts( $atts );
    if ( ! $mentor ) {
        return mhmb_insights_invalid_mentor_notice();
    }
    $percentage = mhmb_insights_percentage( $mentor->get_sessions_by_status( 'completed' ), $mentor->get_sessions_by_status( 'confirmed' ) );
    return esc_html( $percentage . '%' );
});
