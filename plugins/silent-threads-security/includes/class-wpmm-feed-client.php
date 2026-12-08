<?php
if (!defined('ABSPATH')) exit;

class WPMM_Feed_Client {

    const MAX_PAYLOAD = 4194304;

    public static function fetch($feed, $have_version, $require_paid = false, $have_audience = '') {
        if (!preg_match('/^[a-z\-]{3,32}$/', $feed)) return new WP_Error('wpmm_feed', 'Invalid feed name.');
        if (!class_exists('WPMM_License') || !WPMM_License::is_valid()) return new WP_Error('wpmm_feed', 'An active license is required to receive updates.');
        if (!WPMM_License::public_key_configured()) return new WP_Error('wpmm_feed', 'Updates need the release signing key, which is not configured.');

        $res = WPMM_License::api_request('/feed/' . $feed, ['have_version' => (int) $have_version, 'have_audience' => (string) $have_audience, 'accepts_paid' => (bool) apply_filters('wpmm_feed_accept_paid', false, $feed)]);
        if (is_wp_error($res)) return $res;
        if (!empty($res['up_to_date'])) return ['up_to_date' => true];

        $payload = isset($res['payload']) && is_string($res['payload']) ? $res['payload'] : '';
        $sig = isset($res['signature']) && is_string($res['signature']) ? $res['signature'] : '';
        if ($payload === '' || $sig === '') return new WP_Error('wpmm_feed', 'The feed response was incomplete.');
        if (strlen($payload) > self::MAX_PAYLOAD) return new WP_Error('wpmm_feed', 'The feed was larger than allowed.');
        if (!WPMM_License::verify_release_signature('wpmm-feed|' . $feed . '|' . $payload, $sig)) {
            return new WP_Error('wpmm_feed', 'The feed was not signed by the official release key and was ignored.');
        }

        $data = json_decode($payload, true);
        if (!is_array($data) || ($data['feed'] ?? '') !== $feed || !isset($data['version'])) return new WP_Error('wpmm_feed', 'The feed format was not recognised.');
        $audience = ($data['audience'] ?? 'free') === 'paid' ? 'paid' : 'free';
        // Free and paid feeds are numbered separately: after a plan change the other feed is taken as new.
        $same_feed = $have_audience === '' || $have_audience === $audience;
        if ($same_feed && (int) $data['version'] <= (int) $have_version) return new WP_Error('wpmm_feed', 'An older or repeated feed was received and ignored.');

        // The free plugin on its own only accepts the free (public) feed. Richer feeds are an add-on
        // service: the Pro add-on hooks this filter and allows them for licensed paid plans.
        $is_paid = (bool) apply_filters('wpmm_feed_accept_paid', false, $feed);
        if (($audience === 'paid' || $require_paid) && !$is_paid) return new WP_Error('wpmm_feed', 'A paid-plan feed was received on a site without a paid plan and was ignored.');

        $data['audience'] = $audience;
        return $data;
    }
}
