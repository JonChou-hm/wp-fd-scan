<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Formelya_Email {
    public static function init() {}

    public static function completed($entry_id) {
        global $wpdb;

        $entry = Formelya_Core::get_entry($entry_id);
        if (!$entry || $entry->status !== 'completed') {
            return;
        }

        $form = Formelya_Core::get_form($entry->form_id);
        if (!$form) {
            return;
        }

        $settings = Formelya_Core::settings();
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        if ($settings['notify_admin'] === 'yes' && $settings['notification_email'] && !$entry->notification_sent_at) {
            /* translators: %s: questionnaire title. */
            $subject = sprintf(__('Nouveau questionnaire complété – %s', 'formelya'), $form->title);
            $view = admin_url('admin.php?page=formelya-entries&view=' . $entry->id);
            $body = '<h2>' . esc_html__('Nouveau questionnaire complété', 'formelya') . '</h2>';
            $body .= '<p><strong>' . esc_html__('Questionnaire :', 'formelya') . '</strong> ' . esc_html($form->title) . '</p>';
            $body .= '<p><strong>' . esc_html__('Répondant :', 'formelya') . '</strong> ' . esc_html($entry->respondent_email ?: __('Non renseigné', 'formelya')) . '</p>';
            $body .= '<p><a href="' . esc_url($view) . '" style="display:inline-block;background:#111827;color:#fff;padding:12px 18px;text-decoration:none;border-radius:8px">' . esc_html__('Voir les réponses', 'formelya') . '</a></p>';
            if (wp_mail($settings['notification_email'], $subject, $body, $headers)) {
                $wpdb->update(Formelya_Core::entries_table(), ['notification_sent_at' => current_time('mysql')], ['id' => $entry->id]);
            }
        }

        if ($settings['confirmation_email'] === 'yes' && $entry->respondent_email && is_email($entry->respondent_email)) {
            /* translators: %s: questionnaire title. */
            $subject = sprintf(__('Questionnaire bien reçu – %s', 'formelya'), $form->title);
            $body = '<p>' . esc_html__('Bonjour,', 'formelya') . '</p>';
            /* translators: %s: questionnaire title. */
            $confirmation_text = esc_html__(
                'Votre questionnaire %s a bien été enregistré et transmis.',
                'formelya'
            );

            $body .= '<p>' . sprintf(
                $confirmation_text,
                '<strong>' . esc_html($form->title) . '</strong>'
            ) . '</p>';
            $body .= '<p>' . esc_html__('Merci.', 'formelya') . '</p>';
            wp_mail($entry->respondent_email, $subject, $body, $headers);
        }
    }
}
