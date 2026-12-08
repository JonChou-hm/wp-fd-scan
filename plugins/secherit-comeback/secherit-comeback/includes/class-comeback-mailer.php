<?php
/**
 * Builds and sends win-back emails with an optional one-time coupon, and
 * handles the unsubscribe link in every email.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Comeback_Mailer {

    public static function init() {
        add_action( 'template_redirect', array( __CLASS__, 'maybe_unsubscribe' ) );
    }

    public static function store_name() {
        return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    }

    public static function first_name( $row ) {
        $parts = preg_split( '/\s+/', trim( (string) $row->name ) );
        return ( $parts && '' !== $parts[0] ) ? $parts[0] : __( 'there', 'secherit-comeback' );
    }

    private static function token( $email ) {
        return substr( hash_hmac( 'sha256', strtolower( $email ), wp_salt( 'auth' ) . 'comeback' ), 0, 32 );
    }

    public static function unsubscribe_url( $email ) {
        return add_query_arg( array( 'comeback_unsubscribe' => rawurlencode( $email ), 'token' => self::token( $email ) ), home_url( '/' ) );
    }

    /** Coupon text shown in the email, or '' when coupons are off. */
    public static function coupon_text( $s, $code ) {
        if ( ! $code ) { return ''; }
        $amount = 'percent' === $s['coupon_type'] ? wc_format_decimal( $s['coupon_amount'], 0 ) . '%' : html_entity_decode( wp_strip_all_tags( wc_price( (float) $s['coupon_amount'] ) ), ENT_QUOTES, 'UTF-8' );
        /* translators: 1: discount, for example "10%", 2: coupon code, 3: number of days. */
        return sprintf( __( 'As a thank you, here is %1$s off your next order with the code %2$s. It is personal to you and valid for %3$d days.', 'secherit-comeback' ), $amount, $code, (int) $s['coupon_days'] );
    }

    /** Replaces the merge tags in a template. */
    public static function render( $template, $row, $code, $s ) {
        $tags = array(
            '{first_name}'   => self::first_name( $row ),
            '{store_name}'   => self::store_name(),
            '{shop_url}'     => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
            '{coupon_code}'  => (string) $code,
            '{coupon_block}' => self::coupon_text( $s, $code ),
        );
        return strtr( (string) $template, $tags );
    }

    /** Subject, heading and HTML body for preview and sending. */
    public static function compose( $row, $code, $s = null, $context = array() ) {
        $s = $s ?: Comeback_Store::settings();
        $context = wp_parse_args( $context, array( 'type' => 'winback', 'token' => '', 'unsubscribe_email' => '' ) );
        $subject = self::render( $s['subject'], $row, $code, $s );
        $heading = self::render( $s['heading'], $row, $code, $s );
        $text = self::render( $s['body'], $row, $code, $s );
        $html = wpautop( esc_html( $text ) );
        if ( $code ) {
            $html = str_replace( esc_html( $code ), '<strong style="font-size:18px;letter-spacing:1px">' . esc_html( $code ) . '</strong>', $html );
        }
        $shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
        /** Lets the Premium add-on track clicks on the shop button. */
        $shop = apply_filters( 'comeback_email_shop_url', $shop, $row, $context );
        $html .= '<p style="margin:24px 0"><a href="' . esc_url( $shop ) . '" style="display:inline-block;padding:12px 22px;border-radius:6px;background:#2271b1;color:#ffffff;text-decoration:none;font-weight:600">' . esc_html__( 'Visit the shop', 'secherit-comeback' ) . '</a></p>';
        $html .= '<p style="font-size:12px;color:#777">' . sprintf(
            /* translators: %s: unsubscribe link. */
            esc_html__( 'You receive this email because you have ordered from us before. %s', 'secherit-comeback' ),
            '<a href="' . esc_url( self::unsubscribe_url( $context['unsubscribe_email'] ? $context['unsubscribe_email'] : $row->email ) ) . '" style="color:#777">' . esc_html__( 'Do not send me these emails', 'secherit-comeback' ) . '</a>'
        ) . '</p>';
        $mail = array( 'subject' => $subject, 'heading' => $heading, 'html' => $html );
        return apply_filters( 'comeback_email', $mail, $row, $context );
    }

    /** Creates a single-use coupon locked to the customer's email. */
    public static function create_coupon( $row, $s, $type = 'winback' ) {
        $code = 'COMEBACK-' . strtoupper( wp_generate_password( 6, false, false ) );
        $coupon = new WC_Coupon();
        $coupon->set_code( $code );
        $coupon->set_discount_type( 'percent' === $s['coupon_type'] ? 'percent' : 'fixed_cart' );
        $coupon->set_amount( (float) $s['coupon_amount'] );
        $coupon->set_individual_use( true );
        $coupon->set_usage_limit( 1 );
        $coupon->set_usage_limit_per_user( 1 );
        $coupon->set_email_restrictions( array( $row->email ) );
        $coupon->set_date_expires( time() + max( 1, (int) $s['coupon_days'] ) * DAY_IN_SECONDS );
        /* translators: %s: customer email. */
        $coupon->set_description( sprintf( __( 'Comeback win-back coupon for %s', 'secherit-comeback' ), $row->email ) );
        $coupon->update_meta_data( '_comeback_type', sanitize_key( $type ) );
        $coupon->save();
        return $coupon->get_id() ? $code : '';
    }

    /**
     * Sends the win-back email to one customer.
     *
     * @return true|WP_Error
     */
    /**
     * @param object $row  Customer row.
     * @param array  $args Optional. 'type' (winback, followup, second_order, vip...), 'settings' (subject, heading, body and
     *                     coupon_* keys overriding the saved win-back email), 'winback' (true when the email should count
     *                     as a win-back attempt for the "won back" result).
     */
    public static function send( $row, $args = array() ) {
        if ( ! $row || ! is_email( $row->email ) ) { return new WP_Error( 'comeback_bad_customer', __( 'This customer has no valid email address.', 'secherit-comeback' ) ); }
        if ( (int) $row->unsubscribed ) { return new WP_Error( 'comeback_unsubscribed', __( 'This customer has asked not to receive these emails.', 'secherit-comeback' ) ); }
        $args = wp_parse_args( $args, array( 'type' => 'winback', 'settings' => array(), 'winback' => true ) );
        $s = array_merge( Comeback_Store::settings(), (array) $args['settings'] );
        $context = array( 'type' => sanitize_key( $args['type'] ), 'token' => strtolower( wp_generate_password( 24, false, false ) ) );
        $code = ! empty( $s['coupon_enabled'] ) ? self::create_coupon( $row, $s, $context['type'] ) : '';
        $mail = self::compose( $row, $code, $s, $context );
        $mailer = WC()->mailer();
        $body = $mailer->wrap_message( $mail['heading'], $mail['html'] );
        $unsubscribe = self::unsubscribe_url( $row->email );
        $headers = array( 'Content-Type: text/html; charset=UTF-8', 'List-Unsubscribe: <' . esc_url_raw( $unsubscribe ) . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' );
        $sent = $mailer->send( $row->email, $mail['subject'], $body, $headers );
        if ( ! $sent ) {
            if ( $code ) {
                $id = wc_get_coupon_id_by_code( $code );
                if ( $id ) { wp_delete_post( $id, true ); }
            }
            return new WP_Error( 'comeback_mail_failed', __( 'WordPress could not send the email. Check that your site can send email, for example with an SMTP plugin.', 'secherit-comeback' ) );
        }
        if ( $args['winback'] ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->update( Comeback_Store::table(), array(
                'emailed_at' => current_time( 'mysql', true ), 'email_count' => (int) $row->email_count + 1,
                'coupon_code' => $code, 'won_back_at' => null, 'won_back_value' => 0,
            ), array( 'id' => (int) $row->id ) );
            Comeback_Store::flush_summary();
        }
        /** Fires after a Comeback email was sent. */
        do_action( 'comeback_email_sent', $row, $context, $code );
        return true;
    }

    /**
     * Sends a test of the email to the shop owner. Uses an example coupon code; no coupon is created.
     *
     * @return true|WP_Error
     */
    public static function send_test( $row, $to ) {
        if ( ! is_email( $to ) ) { return new WP_Error( 'comeback_bad_email', __( 'Your user account has no valid email address.', 'secherit-comeback' ) ); }
        $s = Comeback_Store::settings();
        $code = ! empty( $s['coupon_enabled'] ) ? 'COMEBACK-TEST01' : '';
        // The test goes to the shop owner, so its unsubscribe link must never unsubscribe the customer.
        $mail = self::compose( $row, $code, $s, array( 'type' => 'test', 'unsubscribe_email' => $to ) );
        $mailer = WC()->mailer();
        /* translators: %s: email subject. */
        $subject = sprintf( __( '[Test] %s', 'secherit-comeback' ), $mail['subject'] );
        $note = '<p style="padding:10px 12px;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;font-size:13px">' . esc_html__( 'This is a test sent to you. The coupon code is an example and does not work.', 'secherit-comeback' ) . '</p>';
        $sent = $mailer->send( $to, $subject, $mailer->wrap_message( $mail['heading'], $note . $mail['html'] ), array( 'Content-Type: text/html; charset=UTF-8' ) );
        return $sent ? true : new WP_Error( 'comeback_mail_failed', __( 'WordPress could not send the test email. Your site may not be able to send email yet. Installing an SMTP plugin, such as WP Mail SMTP, usually fixes this.', 'secherit-comeback' ) );
    }

    public static function maybe_unsubscribe() {
        if ( empty( $_GET['comeback_unsubscribe'] ) || empty( $_GET['token'] ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Signed link from an email.
        $email = strtolower( sanitize_email( wp_unslash( $_GET['comeback_unsubscribe'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $token = sanitize_text_field( wp_unslash( $_GET['token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! is_email( $email ) || ! hash_equals( self::token( $email ), $token ) ) {
            wp_die( esc_html__( 'This link is not valid.', 'secherit-comeback' ), esc_html__( 'Unsubscribe', 'secherit-comeback' ), array( 'response' => 400 ) );
        }
        // A plain visit only asks for confirmation, so link scanners in mail programs cannot unsubscribe people.
        // A POST (the button below, or one-click unsubscribe from the mail program) unsubscribes.
        if ( 'POST' !== strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) ) {
            $action = self::unsubscribe_url( $email );
            wp_die(
                '<p>' . esc_html( sprintf( /* translators: %s: shop name. */ __( 'Click the button to stop receiving these emails from %s.', 'secherit-comeback' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ) . '</p>'
                . '<form method="post" action="' . esc_url( $action ) . '"><p><button type="submit" style="padding:10px 18px;font-size:15px;cursor:pointer">' . esc_html__( 'Yes, unsubscribe', 'secherit-comeback' ) . '</button></p></form>'
                . '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the shop', 'secherit-comeback' ) . '</a></p>',
                esc_html__( 'Stop these emails?', 'secherit-comeback' ),
                array( 'response' => 200 )
            );
        }
        global $wpdb;
        $table = Comeback_Store::table();
        if ( Comeback_Store::get_customer( $email ) ) {
            $wpdb->update( $table, array( 'unsubscribed' => 1 ), array( 'email' => $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        } else {
            $wpdb->insert( $table, array( 'email' => $email, 'unsubscribed' => 1, 'updated_at' => current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        Comeback_Store::flush_summary();
        wp_die(
            '<p>' . esc_html__( 'You will not receive these emails from us again. Your orders and account are not affected.', 'secherit-comeback' ) . '</p><p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the shop', 'secherit-comeback' ) . '</a></p>',
            esc_html__( 'You are unsubscribed', 'secherit-comeback' ),
            array( 'response' => 200 )
        );
    }
}
