<?php

namespace SoftminalCache\App\Ai;

use SoftminalCache\App\Admin\AdminPage;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * One email per approval request, to the admin who owns the connection (switch "Email me when an AI app
 * asks" on the AI tab, on by default). Plain words, a link to the Approvals section, and nothing secret:
 * the summary was already passed through Redact, and no token, address of the endpoint or argument
 * dump is included.
 *
 * @phpstan-import-type Request from ApprovalStore
 */
final class ApprovalMail
{
    /**
     * @param Request $request
     */
    public static function send(array $request): void
    {
        if (!Access::notify()) {
            return;
        }
        $user = get_userdata($request['user_id']);
        if (!$user instanceof \WP_User || !user_can($user, Gate::CAPABILITY) || !is_email($user->user_email)) {
            return;
        }

        $site    = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
        $message = self::message($request, admin_url('admin.php?page=' . AdminPage::SLUG . '#ai/approvals'));

        /* translators: %s: site name */
        $subject = sprintf(__('[%s] An AI app asks for your OK', 'softminal-cache'), $site);

        wp_mail($user->user_email, $subject, $message);
    }

    /**
     * The mail text.
     *
     * @param Request $request
     */
    public static function message(array $request, string $link): string
    {
        $lines = [
            // The name may be one the app chose for itself (sign-in), so it is reported, not vouched
            // for: the same wording as the permission page ("an app that says it is …").
            /* translators: %s: the name the AI app gave itself, e.g. "Claude" */
            sprintf(__('An AI app that says it is %s asks to do this on your site:', 'softminal-cache'), $request['token_name']),
            '',
            $request['summary'],
        ];
        // Every line, never a part: the owner approves exactly what they read.
        foreach ($request['details'] as $detail) {
            $lines[] = '- ' . $detail;
        }
        $lines[] = '';
        $lines[] = __('Nothing happens until you say yes. To approve or deny, open:', 'softminal-cache');
        $lines[] = $link;
        $lines[] = '';
        $lines[] = __('The request waits for 24 hours. If you did not expect it, deny it and revoke the app under Connected apps.', 'softminal-cache');
        $lines[] = '';
        $lines[] = __('You get this email because you connected an AI app to Softminal Cache. You can switch these emails off on the AI tab, under Connect.', 'softminal-cache');

        return implode("\n", $lines);
    }
}
