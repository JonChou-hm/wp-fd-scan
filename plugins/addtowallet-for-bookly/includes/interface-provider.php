<?php
/**
 * What a booking plugin has to supply for wallet passes to work.
 *
 * Everything downstream — the pass builder, the API client, the REST endpoint, the
 * button — is provider-agnostic and talks only in terms of the normalised booking array
 * returned by find_booking().
 */

if (!defined('ABSPATH')) {
    exit;
}

interface ATW_Bookly_Provider {

    /** Stable machine id, e.g. 'bookly'. Used in settings and the JS config. */
    public function id();

    /** Human label for the settings screen. */
    public function label();

    /** Is the underlying booking plugin actually installed and active? */
    public function is_available();

    /**
     * Should the front-end script load on the post currently being rendered?
     * Providers detect their own shortcodes and blocks.
     *
     * @param WP_Post $post
     * @return bool
     */
    public function should_enqueue($post);

    /**
     * Look up a booking and prove the caller is entitled to it.
     *
     * Implementations MUST verify $token against something only the person who made the
     * booking could know, and MUST read the pass contents from the booking plugin's own
     * storage rather than trusting anything supplied by the caller. Returning a booking
     * for an unverified token would let anyone enumerate booking ids and mint passes
     * carrying other customers' names and email addresses.
     *
     * @param int    $booking_id
     * @param string $token
     * @return array|WP_Error|null Normalised booking, WP_Error on refusal, null if absent.
     *
     * The normalised booking:
     *   status         string  lowercase, compared against the allowed-status setting
     *   customer_name  string
     *   customer_email string
     *   customer_phone string
     *   service_name   string
     *   type           string  always appointment
     *   service_id     int     Bookly service id; 0 for a hand-made custom service
     *   hero_key       string  "service:<id>", for hero image variations
     *   location_address string may be ''
     *   timezone       string  the zone booking_start/booking_end are in
     *   price          float|null total for the booking
     *   persons        int
     *   meeting_url    string  web meeting link, may be ''
     *   provider_name  string  staff member, may be ''
     *   location_name  string  may be ''
     *   booking_start  string  'Y-m-d H:i:s' in site time, or null
     *   booking_end    string  'Y-m-d H:i:s' in site time, or null
     *   booking_id     int     also used as the barcode value
     */
    public function find_booking($booking_id, $token);

    /**
     * Recent bookings for the admin list, newest first.
     *
     * Admin-side only — the caller has already checked manage_options, so no token is
     * involved. Returns the same normalised shape as find_booking(), minus the token.
     *
     * @param int    $limit
     * @param int    $offset
     * @param string $search Optional free text; matches customer name, email, service
     *                       or booking id. Empty returns everything.
     * @return array[]
     */
    public function list_bookings($limit, $offset, $search = '');

    /**
     * Total bookings, for paging the admin list.
     *
     * @param string $search Same filter as list_bookings(), so the pager counts the
     *                       filtered set rather than the whole table.
     */
    public function count_bookings($search = '');
}
