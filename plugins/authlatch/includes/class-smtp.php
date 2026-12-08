<?php
/**
 * Built-in SMTP transport for wp_mail().
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class SMTP
{
    public function hooks(): void
    {
        add_action('phpmailer_init', [$this, 'configure']);
        add_filter('wp_mail_from', [$this, 'mail_from']);
        add_filter('wp_mail_from_name', [$this, 'mail_from_name']);
    }

    public function configure($phpmailer): void
    {
        $options = options();
        if (empty($options['enable_smtp']) || empty($options['smtp_host']) || ! method_exists($phpmailer, 'isSMTP')) {
            return;
        }

        $phpmailer->isSMTP();
        $phpmailer->Host = (string) $options['smtp_host'];
        $phpmailer->Port = (int) $options['smtp_port'];
        $phpmailer->SMTPAuth = ! empty($options['smtp_auth']);
        $phpmailer->Timeout = (int) $options['smtp_timeout'];
        $phpmailer->SMTPDebug = 0;
        $phpmailer->Debugoutput = 'error_log';
        $phpmailer->SMTPOptions = [
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ];

        $encryption = (string) $options['smtp_encryption'];
        $phpmailer->SMTPSecure = $encryption === 'none' ? '' : $encryption;
        $phpmailer->SMTPAutoTLS = $encryption !== 'none';

        if ($phpmailer->SMTPAuth) {
            $phpmailer->Username = (string) $options['smtp_username'];
            $phpmailer->Password = decrypt_secret((string) $options['smtp_password']);
        }

        $from_email = sanitize_email((string) $options['smtp_from_email']);
        $from_name = sanitize_text_field((string) $options['smtp_from_name']);
        if ($from_email !== '' && is_email($from_email)) {
            $phpmailer->setFrom($from_email, $from_name ?: wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), false);
        }
    }

    public function mail_from(string $email): string
    {
        $options = options();
        $from = sanitize_email((string) ($options['smtp_from_email'] ?? ''));
        return ! empty($options['enable_smtp']) && is_email($from) ? $from : $email;
    }

    public function mail_from_name(string $name): string
    {
        $options = options();
        $from_name = sanitize_text_field((string) ($options['smtp_from_name'] ?? ''));
        return ! empty($options['enable_smtp']) && $from_name !== '' ? $from_name : $name;
    }

    public static function is_configured(): bool
    {
        $options = options();
        if (empty($options['enable_smtp']) || empty($options['smtp_host'])) {
            return false;
        }

        if (! empty($options['smtp_auth']) && ((string) $options['smtp_username'] === '' || decrypt_secret((string) $options['smtp_password']) === '')) {
            return false;
        }

        return true;
    }
}
