<?php
/**
 * Google Business Profile API Class
 *
 * Connects to the Google Business Profile (formerly Google My Business) APIs
 * to read the connected account's locations, business details, and reviews,
 * and to keep the plugin's Local SEO / LocalBusiness schema in sync with the
 * data the business has published on Google.
 *
 * Reuses the existing Google OAuth connection (scope business.manage).
 *
 * @package RuxoSEO\API
 * @since 16.10.0
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Google Business Profile class.
 */
class Google_Business_Profile
{
    /**
     * Account Management API base (lists accounts).
     */
    const ACCOUNT_API = 'https://mybusinessaccountmanagement.googleapis.com/v1';

    /**
     * Business Information API base (lists / reads locations).
     */
    const INFO_API = 'https://mybusinessbusinessinformation.googleapis.com/v1';

    /**
     * Legacy v4 API base (still used for reviews).
     */
    const V4_API = 'https://mybusiness.googleapis.com/v4';

    /**
     * OAuth instance.
     *
     * @var Google_OAuth
     */
    private $oauth;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->oauth = new Google_OAuth();
    }

    /**
     * Whether the Google account is connected (OAuth authenticated).
     *
     * @return bool
     */
    public function is_connected()
    {
        return $this->oauth->is_authenticated();
    }

    /**
     * Perform an authenticated GET request against a Google API.
     *
     * @param string $url Full request URL.
     * @return array|\WP_Error Decoded body array, or WP_Error on failure.
     */
    private function request($url)
    {
        $access_token = $this->oauth->get_access_token();
        if (empty($access_token)) {
            return new \WP_Error('no_token', __('Not connected to Google. Please connect your account first.', 'ruxoseo'));
        }

        $response = wp_remote_get($url, [
            'timeout' => 20,
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Accept'        => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300) {
            $message = isset($body['error']['message']) ? $body['error']['message'] : __('Google Business Profile API request failed.', 'ruxoseo');
            return new \WP_Error('gbp_api_error', $message, ['status' => $code]);
        }

        return is_array($body) ? $body : [];
    }

    /**
     * List the Business Profile accounts the connected user can manage.
     *
     * @return array|\WP_Error Array of accounts ([{name, accountName, type}], ...) or WP_Error.
     */
    public function list_accounts()
    {
        // Cache briefly to avoid hammering the API / hitting quota.
        $cached = get_transient('ruxoseo_gbp_accounts');
        if (is_array($cached)) {
            return $cached;
        }

        $result = $this->request(self::ACCOUNT_API . '/accounts');
        if (is_wp_error($result)) {
            return $result;
        }

        $accounts = isset($result['accounts']) && is_array($result['accounts']) ? $result['accounts'] : [];
        set_transient('ruxoseo_gbp_accounts', $accounts, 6 * HOUR_IN_SECONDS);

        return $accounts;
    }

    /**
     * List locations for a given account.
     *
     * @param string $account_name Account resource name, e.g. "accounts/123".
     * @return array|\WP_Error Array of locations, or WP_Error.
     */
    public function list_locations($account_name)
    {
        $account_name = sanitize_text_field($account_name);
        if (empty($account_name)) {
            return new \WP_Error('no_account', __('No Business Profile account selected.', 'ruxoseo'));
        }

        // Request the fields we actually use for Local SEO.
        $read_mask = 'name,title,storefrontAddress,phoneNumbers,regularHours,websiteUri,latlng,categories';
        $url = self::INFO_API . '/' . rawurlencode($account_name) . '/locations?readMask=' . rawurlencode($read_mask) . '&pageSize=100';

        $result = $this->request($url);
        if (is_wp_error($result)) {
            return $result;
        }

        return isset($result['locations']) && is_array($result['locations']) ? $result['locations'] : [];
    }

    /**
     * Fetch a single location's full details.
     *
     * @param string $location_name Location resource name, e.g. "locations/123".
     * @return array|\WP_Error
     */
    public function get_location($location_name)
    {
        $location_name = sanitize_text_field($location_name);
        if (empty($location_name)) {
            return new \WP_Error('no_location', __('No location specified.', 'ruxoseo'));
        }

        $read_mask = 'name,title,storefrontAddress,phoneNumbers,regularHours,websiteUri,latlng,categories';
        $url = self::INFO_API . '/' . rawurlencode($location_name) . '?readMask=' . rawurlencode($read_mask);

        return $this->request($url);
    }

    /**
     * Get review summary (average rating + count) for a location.
     *
     * Uses the legacy v4 reviews endpoint, which requires the full path
     * "accounts/{id}/locations/{id}".
     *
     * @param string $account_name  e.g. "accounts/123".
     * @param string $location_id   Bare location id (without the "locations/" prefix).
     * @return array|\WP_Error [ 'average' => float, 'total' => int ] or WP_Error.
     */
    public function get_review_summary($account_name, $location_id)
    {
        $account_name = sanitize_text_field($account_name);
        $location_id  = sanitize_text_field($location_id);

        if (empty($account_name) || empty($location_id)) {
            return new \WP_Error('missing_params', __('Account and location are required.', 'ruxoseo'));
        }

        // Normalise: location_id may arrive as "locations/123"; keep only the id.
        $location_id = str_replace('locations/', '', $location_id);

        $url = self::V4_API . '/' . rawurlencode($account_name) . '/locations/' . rawurlencode($location_id) . '/reviews';

        $result = $this->request($url);
        if (is_wp_error($result)) {
            return $result;
        }

        return [
            'average' => isset($result['averageRating']) ? (float) $result['averageRating'] : 0.0,
            'total'   => isset($result['totalReviewCount']) ? (int) $result['totalReviewCount'] : 0,
        ];
    }

    /**
     * Import a Business Profile location's details into the plugin's Local SEO
     * options, so the LocalBusiness schema reflects what's on Google.
     *
     * @param array $location Location array as returned by the API.
     * @return bool True on success.
     */
    public function import_location_to_local_seo($location)
    {
        if (!is_array($location) || empty($location)) {
            return false;
        }

        // Business name.
        if (!empty($location['title'])) {
            update_option('ruxoseo_local_name', sanitize_text_field($location['title']));
        }

        // Address.
        if (!empty($location['storefrontAddress']) && is_array($location['storefrontAddress'])) {
            $addr = $location['storefrontAddress'];

            $street = '';
            if (!empty($addr['addressLines']) && is_array($addr['addressLines'])) {
                $street = implode(', ', array_map('sanitize_text_field', $addr['addressLines']));
            }
            if ($street !== '') {
                update_option('ruxoseo_local_address', $street);
            }
            if (!empty($addr['locality'])) {
                update_option('ruxoseo_local_city', sanitize_text_field($addr['locality']));
            }
            if (!empty($addr['postalCode'])) {
                update_option('ruxoseo_local_postal_code', sanitize_text_field($addr['postalCode']));
            }
        }

        // Phone.
        if (!empty($location['phoneNumbers']['primaryPhone'])) {
            update_option('ruxoseo_local_phone', sanitize_text_field($location['phoneNumbers']['primaryPhone']));
        }

        // Opening hours -> compact schema.org string (e.g. "Mo-Fr 09:00-17:00").
        if (!empty($location['regularHours']['periods']) && is_array($location['regularHours']['periods'])) {
            $hours = $this->format_opening_hours($location['regularHours']['periods']);
            if ($hours !== '') {
                update_option('ruxoseo_local_opening_hours', $hours);
            }
        }

        // Store the resource name so we can refresh later.
        if (!empty($location['name'])) {
            update_option('ruxoseo_gbp_location', sanitize_text_field($location['name']));
        }

        return true;
    }

    /**
     * Convert GBP regularHours periods into a schema.org openingHours string.
     *
     * @param array $periods Periods from the API.
     * @return string e.g. "Mo-Fr 09:00-17:00".
     */
    private function format_opening_hours($periods)
    {
        $day_map = [
            'MONDAY'    => 'Mo',
            'TUESDAY'   => 'Tu',
            'WEDNESDAY' => 'We',
            'THURSDAY'  => 'Th',
            'FRIDAY'    => 'Fr',
            'SATURDAY'  => 'Sa',
            'SUNDAY'    => 'Su',
        ];

        $parts = [];
        foreach ($periods as $period) {
            if (empty($period['openDay']) || !isset($day_map[$period['openDay']])) {
                continue;
            }
            $day = $day_map[$period['openDay']];

            $open  = $this->format_time($period['openTime'] ?? null);
            $close = $this->format_time($period['closeTime'] ?? null);

            if ($open === '' || $close === '') {
                continue;
            }

            $parts[] = $day . ' ' . $open . '-' . $close;
        }

        return implode(', ', $parts);
    }

    /**
     * Format a GBP time object/string into HH:MM.
     *
     * @param mixed $time Either an array {hours, minutes} or a string.
     * @return string
     */
    private function format_time($time)
    {
        if (is_array($time)) {
            $h = isset($time['hours']) ? (int) $time['hours'] : 0;
            $m = isset($time['minutes']) ? (int) $time['minutes'] : 0;
            return sprintf('%02d:%02d', $h, $m);
        }

        if (is_string($time) && preg_match('/^(\d{1,2}):(\d{2})/', $time, $mm)) {
            return sprintf('%02d:%02d', (int) $mm[1], (int) $mm[2]);
        }

        return '';
    }
}
