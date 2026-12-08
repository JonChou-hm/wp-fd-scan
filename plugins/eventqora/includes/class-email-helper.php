<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

class EVQRA_Email_Helper {

    /**
     * Send an email based on the configured email type.
     *
     * @param string $type Email type key (e.g., 'booking_confirmation').
     * @param string|array $to Recipient email(s).
     * @param array $placeholders Associative array of placeholder keys and values.
     * @param bool $is_admin Whether the email is to an admin (used for global disabling).
     */
    public static function send_email($type, $to, $placeholders = [], $is_admin = false) {
        // Check global disable settings
        if ($is_admin && get_option('evqra_disable_admin_emails')) {
            return;
        }

        if (!$is_admin && get_option('evqra_disable_frontend_emails')) {
            return;
        }

        // Fetch email settings
        $settings = get_option('evqra_event_email_settings', []);
        if (empty($settings[$type]['enabled'])) {
            return;
        }

        $subject = $settings[$type]['subject'] ?? '';
        $content = $settings[$type]['content'] ?? '';

        // Always provide the common site-level placeholders, then apply caller values.
        $placeholders = array_merge([
            'site_name' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            'site_url' => home_url('/'),
        ], is_array($placeholders) ? $placeholders : []);

        foreach ($placeholders as $key => $value) {
            $value = is_scalar($value) ? (string) $value : '';
            $subject = str_replace('{' . $key . '}', $value, $subject);
            $content = str_replace('{' . $key . '}', $value, $content);
        }

        // Filter for developers
        $subject = apply_filters('evqra_email_subject', $subject, $type, $to, $placeholders);
        $content = apply_filters('evqra_email_content', $content, $type, $to, $placeholders);
        $to = apply_filters('evqra_email_recipient', $to, $type, $placeholders);
        $recipients = is_array($to) ? $to : preg_split('/[,;]+/', (string) $to);
        $recipients = array_values(array_filter(array_map('sanitize_email', (array) $recipients), 'is_email'));
        if (!$recipients || $subject === '') {
            return false;
        }

        $headers = apply_filters('evqra_email_headers', [], $type, $placeholders, $is_admin);
        if (!is_array($headers)) {
            $headers = [];
        }
        // Keep EventQora messages as plain text by default; extensions may opt into HTML.
        $headers = array_merge(['Content-Type: text/plain; charset=UTF-8'], $headers);

        $sent = wp_mail($recipients, $subject, $content, $headers);
        if (!$sent && defined('WP_DEBUG') && WP_DEBUG) {
            EVQRA_Core::debug_log( 'EventQora email dispatch failed for type: ' . sanitize_key($type));
        }
        return (bool) $sent;
    }

    /**
     * Utility: get default placeholders for a user and event.
     *
     * @param WP_User $user
     * @param array $event (optional)
     * @return array
     */
    public static function get_default_placeholders($user, $event = []) {
        return [
            'user_name'   => $user->display_name ?? '',
            'user_email'  => $user->user_email ?? '',
            'event_name'  => $event['name'] ?? '',
            'event_date'  => $event['date'] ?? '',
            'booking_id'  => $event['booking_id'] ?? '',
        ];
    }

}
