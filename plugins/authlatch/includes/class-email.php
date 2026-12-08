<?php
/**
 * Email templates.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Email
{
    public function send_magic_link(\WP_User $user, string $link, string $expires_at): bool
    {
        $options = options();
        $replacements = [
            '{site_name}' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            '{display_name}' => $user->display_name ?: $user->user_login,
            '{email}' => $user->user_email,
            '{login_link}' => $link,
            '{expires_at}' => get_date_from_gmt($expires_at, get_option('date_format') . ' ' . get_option('time_format')),
        ];

        $subject = strtr((string) $options['email_subject'], $replacements);
        $body = strtr((string) $options['email_body'], $replacements);

        $sent = wp_mail($user->user_email, $subject, $body, ['Content-Type: text/plain; charset=UTF-8']);
        audit($sent ? 'magic_email_sent' : 'magic_email_failed', (int) $user->ID);

        return $sent;
    }
}
