<?php

declare(strict_types=1);

namespace MailerPress\Actions\Contacts;

\defined('ABSPATH') || exit;

use DI\DependencyException;
use DI\NotFoundException;
use MailerPress\Core\Attributes\Action;
use MailerPress\Core\EmailManager\EmailServiceManager;
use MailerPress\Core\Enums\Tables;
use MailerPress\Core\Kernel;
use MailerPress\Models\Contacts;

class ContactCreated
{
    private Contacts $contacts;

    public function __construct(Contacts $contacts)
    {
        $this->contacts = $contacts;
    }

    /**
     * @throws DependencyException
     * @throws NotFoundException
     * @throws \Exception
     */
    #[Action(['mailerpress_contact_created', 'mailerpress_contact_confirmation_requested'], priority: 10)]
    public function handleContactCreated($contactId): void
    {
        // Convertir en int car Contacts::get() attend un int
        $contactId = (int) $contactId;
        $contactEntity = $this->contacts->get($contactId);

        if (!$contactEntity) {
            return;
        }

        if (
            'pending' === $contactEntity->subscription_status &&
            ('manual' !== $contactEntity->opt_in_source && 'batch_import_file' !== $contactEntity->opt_in_source)
        ) {
            $this->sendConfirmationEmail(
                $contactEntity,
                $contactId,
                home_url(
                    \sprintf(
                        '?mailpress-pages=mailerpress&action=confirm&cid=%s&data=%s',
                        esc_attr($contactEntity->access_token),
                        esc_attr($contactEntity->unsubscribe_token),
                    )
                ),
                true
            );
        }
    }

    /**
     * Asks the owner of an existing contact to confirm the changes a public
     * "My Lists" signup requested for their address.
     */
	#[Action( 'mailerpress_my_lists_change_requested', priority: 10, acceptedArgs: 3 )]
	public function handleMyListsChangeRequested( $contactId, $activationLink, string $details = '' ): void
    {
        $contactId = (int) $contactId;
        $contactEntity = $this->contacts->get($contactId);

        if (!$contactEntity || !\is_string($activationLink) || '' === $activationLink) {
            return;
        }

		// The double opt-in template warns that unconfirmed contacts stop
		// receiving emails, which is wrong for someone already subscribed.
		if ( 'subscribed' === $contactEntity->subscription_status ) {
			$this->sendChangeRequestEmail( $contactEntity, $contactId, $activationLink, $details );
			return;
		}

		$this->sendConfirmationEmail( $contactEntity, $contactId, $activationLink, false, $details );
    }

	private function sendChangeRequestEmail( object $contactEntity, int $contactId, string $activationLink, string $details ): void
	{
		$contactLang = $this->getContactLanguage( $contactId );
		if ( $contactLang ) {
			$shortLang = substr( $contactLang, 0, 2 );
			switch_to_locale( $shortLang . '_' . strtoupper( $shortLang ) );
			if ( has_filter( 'wpml_switch_language' ) ) {
				do_action( 'wpml_switch_language', $shortLang );
			}
		}

		$siteName = wp_strip_all_tags( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		/* translators: %s: site name */
		$subject = sprintf( __( 'Confirm the changes to your subscription at %s', 'mailerpress' ), $siteName );
		$body = '<p>' . esc_html__( 'Someone asked to update your subscription with the details below. Nothing changes until you confirm.', 'mailerpress' ) . '</p>'
			. ( '' !== $details ? '<p>' . nl2br( esc_html( $details ) ) . '</p>' : '' )
			. '<p><a href="' . esc_url( $activationLink ) . '">' . esc_html__( 'Review the changes', 'mailerpress' ) . '</a></p>'
			. '<p>' . esc_html__( 'If several requests were made, choose the one you intended. If you did not ask for this, ignore this email: your subscription stays as it is.', 'mailerpress' ) . '</p>';

		$this->deliver( (string) $contactEntity->email, $subject, $body );

		if ( $contactLang ) {
			restore_previous_locale();
			if ( has_filter( 'wpml_switch_language' ) ) {
				do_action( 'wpml_switch_language', null );
			}
		}
	}

	private function sendConfirmationEmail( object $contactEntity, int $contactId, string $activationLink, bool $scheduleReminder, string $details = '' ): void
    {
        // Switch to the subscriber's language so get_option returns WPML-translated values
        $contactLang = $this->getContactLanguage($contactId);
        $langSwitched = false;
        if ($contactLang) {
            $shortLang = substr($contactLang, 0, 2);
            // Switch WordPress locale for __() translations
            $wpLocale = $shortLang . '_' . strtoupper($shortLang);
            switch_to_locale($wpLocale);
            // Switch WPML language for admin-texts option translations
            if (has_filter('wpml_switch_language')) {
                do_action('wpml_switch_language', $shortLang);
            }
            $langSwitched = true;
        }

        $signupConfirmationOption = mailerpress_get_signup_confirmation_option();

        if ($contactEntity && $signupConfirmationOption) {
            if (is_string($signupConfirmationOption)) {
                $signupConfirmationOption = json_decode($signupConfirmationOption, true);
            }
            $content = $signupConfirmationOption['emailContent'];
            $subject = $signupConfirmationOption['emailSubject'];
            $contact = [
                'email' => $contactEntity->email,
                'first_name' => $contactEntity->first_name,
                'last_name' => $contactEntity->last_name,
                'activation_link' => wp_unslash($activationLink),
            ];

            $site = [
                'title' => get_bloginfo('name'),
                'home_url' => home_url('/'),
            ];

            // Try to use the MJML campaign HTML if available and enabled
            $campaignId = $signupConfirmationOption['campaign_id'] ?? null;
            $useDesignedEmail = !empty($signupConfirmationOption['useDesignedEmail']);
            $campaignHtml = null;
            if ($campaignId && $useDesignedEmail) {
                $campaignHtml = get_option("mailerpress_batch_{$campaignId}_html");
            }

            $content = $signupConfirmationOption['emailContent'] ?? '';

            if (!empty($campaignHtml)) {
                // Split content around [activation_link] BEFORE variable replacement
                // (the button block in the MJML template handles it via {{activation_link}})
                [$beforeText, $afterText] = $this->splitAroundActivationLink($content);
                $buttonLabel = $this->extractActivationLinkLabel($content);
                $beforeHtml = $this->replaceDynamicVariables($beforeText, $contact, $site, true, true);
                $afterHtml = $this->replaceDynamicVariables($afterText, $contact, $site, true, true);
                $body = $this->injectContentIntoTemplate($campaignHtml, $beforeHtml, $afterHtml);

                // Replace the button label with the translated one (before {{activation_link}} is resolved)
                if ($buttonLabel) {
                    $body = $this->replaceButtonLabel($body, $buttonLabel);
                }
                // Replace editor merge tags in the campaign HTML (e.g. {{activation_link}} in button href)
                $body = $this->replaceDynamicVariables($body, $contact, $site, false, true);
            } else {
                // Simple text email (keeps [activation_link] for inline <a> rendering)
                $body = $this->replaceDynamicVariables($content, $contact, $site);
			}

			if ( '' !== $details ) {
				$summary = '<p><strong>' . esc_html__( 'Requested changes', 'mailerpress' ) . '</strong><br>' . nl2br( esc_html( $details ) ) . '</p><p>'
					. esc_html__( 'Open the confirmation page to review these changes. If several requests were made, choose the one you intended.', 'mailerpress' ) . '</p>';
				$end = stripos( $body, '</body>' );
				$body = false === $end ? $body . $summary : substr_replace( $body, $summary, $end, 0 );
            }

            $subject = wp_strip_all_tags(html_entity_decode($this->replaceDynamicVariables($subject, $contact, $site, false, false, false), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            $this->deliver((string) $contactEntity->email, $subject, $body);

            // Schedule reminder email if enabled
            if ($scheduleReminder && !empty($signupConfirmationOption['enableReminders'])) {
                $reminderIntervalDays = (int) ($signupConfirmationOption['reminderIntervalDays'] ?? 7);
                $reminderTimestamp = time() + ($reminderIntervalDays * DAY_IN_SECONDS);

                // Schedule single action for this specific contact
                if (\function_exists('as_schedule_single_action')) {
                    as_schedule_single_action(
                        $reminderTimestamp,
                        'mailerpress_send_confirmation_reminder',
                        [$contactId],
                        'mailerpress'
                    );
                }
            }
        }

        // Restore locale and WPML language
        if ($langSwitched) {
            restore_previous_locale();
            if (has_filter('wpml_switch_language')) {
                do_action('wpml_switch_language', null);
            }
        }
    }

    private function deliver(string $to, string $subject, string $body): void
    {
        $mailer = Kernel::getContainer()->get(EmailServiceManager::class)->getActiveService();
        $config = $mailer->getConfig();

        if (
            empty($config['conf']['default_email'])
            || empty($config['conf']['default_name'])
        ) {
            $defaultSettings = get_option('mailerpress_default_settings', []);
            if (is_string($defaultSettings)) {
                $defaultSettings = json_decode($defaultSettings, true) ?: [];
            }

            if (!empty($defaultSettings['fromAddress']) && !empty($defaultSettings['fromName'])) {
                $config['conf']['default_email'] = $defaultSettings['fromAddress'];
                $config['conf']['default_name'] = $defaultSettings['fromName'];
            } else {
                $globalSender = get_option('mailerpress_global_email_senders');
                if (is_string($globalSender)) {
                    $globalSender = json_decode($globalSender, true);
                }
                if (is_array($globalSender)) {
                    $config['conf']['default_email'] = $globalSender['fromAddress'] ?? '';
                    $config['conf']['default_name'] = $globalSender['fromName'] ?? '';
                }
            }
        }

        // Récupérer les paramètres Reply to depuis les paramètres par défaut
        $defaultSettings = get_option('mailerpress_default_settings', []);
        if (is_string($defaultSettings)) {
            $defaultSettings = json_decode($defaultSettings, true) ?: [];
        }

        // Déterminer les valeurs Reply to (utiliser From si Reply to est vide)
        $replyToName = !empty($defaultSettings['replyToName'])
            ? $defaultSettings['replyToName']
            : ($config['conf']['default_name'] ?? '');
        $replyToAddress = !empty($defaultSettings['replyToAddress'])
            ? $defaultSettings['replyToAddress']
            : ($config['conf']['default_email'] ?? '');

        try {
            $mailer->sendEmail([
                'to' => $to,
                'html' => true,
                'body' => $body,
                'subject' => $subject,
                'sender_name' => $config['conf']['default_name'],
                'sender_to' => $config['conf']['default_email'],
                'reply_to_name' => $replyToName,
                'reply_to_address' => $replyToAddress,
                'apiKey' => $config['conf']['api_key'] ?? '',
            ]);

        } catch (\Exception $e) {
        }
    }

    /**
     * Extract the label from [activation_link]Label[/activation_link].
     */
    private function extractActivationLinkLabel(string $content): ?string
    {
        if (preg_match('/\[activation_link\](.*?)\[\/activation_link\]/s', $content, $matches)) {
            return trim($matches[1]);
        }
        return null;
    }

    /**
     * Replace the button label in the campaign HTML.
     * Targets <a> tags whose href contains {{activation_link}} (before merge tag resolution).
     */
    private function replaceButtonLabel(string $html, string $newLabel): string
    {
        return preg_replace(
            '/(<a\b[^>]*href=["\'][^"\']*\{\{activation_link\}\}[^"\']*["\'][^>]*>)(.*?)(<\/a>)/s',
            '${1}' . htmlspecialchars($newLabel, ENT_QUOTES, 'UTF-8') . '${3}',
            $html
        );
    }

    /**
     * Split textarea content around the [activation_link] shortcode.
     * Returns [beforeText, afterText] with the shortcode removed.
     */
    private function splitAroundActivationLink(string $content): array
    {
        // Complete pair: [activation_link]...[/activation_link]
        if (preg_match('/\[activation_link\].*?\[\/activation_link\]/s', $content)) {
            $parts = preg_split('/\[activation_link\].*?\[\/activation_link\]/s', $content);
            return [trim($parts[0] ?? ''), trim($parts[1] ?? '')];
        }
        // Orphan opening tag only (translator omitted closing tag)
        if (str_contains($content, '[activation_link]')) {
            $parts = explode('[activation_link]', $content, 2);
            return [trim($parts[0] ?? ''), trim($parts[1] ?? '')];
        }
        return [$content, ''];
    }

    private function injectContentIntoTemplate(string $html, string $beforeContent, string $afterContent = ''): string
    {
        $wrapStyle = 'padding: 16px 10px; font-size: 16px; line-height: 1.6; color: #333333;';

        // Replace BEFORE marker
        $beforePattern = '/<!-- MAILERPRESS_EMAIL_CONTENT_BEFORE_START -->.*?<!-- MAILERPRESS_EMAIL_CONTENT_BEFORE_END -->/s';
        if (preg_match($beforePattern, $html)) {
            $html = preg_replace($beforePattern, '<div style="' . $wrapStyle . '">' . $beforeContent . '</div>', $html);
        }

        // Replace AFTER marker
        $afterPattern = '/<!-- MAILERPRESS_EMAIL_CONTENT_AFTER_START -->.*?<!-- MAILERPRESS_EMAIL_CONTENT_AFTER_END -->/s';
        if (preg_match($afterPattern, $html)) {
            $html = preg_replace($afterPattern, '<div style="' . $wrapStyle . '">' . $afterContent . '</div>', $html);
        }

        // Legacy fallback: single marker
        $legacyPattern = '/<!-- MAILERPRESS_EMAIL_CONTENT_START -->.*?<!-- MAILERPRESS_EMAIL_CONTENT_END -->/s';
        if (preg_match($legacyPattern, $html)) {
            $fullContent = trim($beforeContent . "\n" . $afterContent);
            $html = preg_replace($legacyPattern, '<div style="' . $wrapStyle . '">' . $fullContent . '</div>', $html);
        }

        return $html;
    }

    private function replaceDynamicVariables(string $content, array $contact, array $site, bool $applyNl2br = true, bool $stripActivationLink = false, bool $escapeContactValues = true): string
    {
        // When using MJML template, strip activation_link shortcodes entirely
        // (the button block handles it via {{activation_link}})
        if ($stripActivationLink) {
            // Strip complete shortcode pair
            $content = preg_replace('/\[activation_link\].*?\[\/activation_link\]/s', '', $content);
            // Strip orphan tags (translator may omit the closing tag)
            $content = str_replace(['[activation_link]', '[/activation_link]'], '', $content);
        }

        // Old textarea format placeholders
        $placeholders = [
            '[contact:email]' => $escapeContactValues ? esc_html((string) ($contact['email'] ?? '')) : ($contact['email'] ?? ''),
            '[contact:firstName]' => $escapeContactValues ? esc_html((string) ($contact['first_name'] ?? '')) : ($contact['first_name'] ?? ''),
            '[contact:lastName]' => $escapeContactValues ? esc_html((string) ($contact['last_name'] ?? '')) : ($contact['last_name'] ?? ''),
            '[site:title]' => $site['title'] ?? '',
            '[activation_link]' => '<a href="' . ($contact['activation_link'] ?? '#') . '">',
            '[/activation_link]' => '</a>',
            '[site:homeURL]' => $site['home_url'] ?? '',
        ];

        $content = str_replace(array_keys($placeholders), array_values($placeholders), $content);

        // Editor merge tag format: strip merge-tag spans then replace {{variable}}
        $content = preg_replace_callback(
            '#<span[^>]*(?:class=["\'][^"\']*\bmerge-tag-span\b[^"\']*["\']|data-merge-tag-id=["\'][^"\']*["\'])[^>]*>(.*?)</span>#is',
            fn($m) => $m[1] ?? '',
            $content
        );

        $editorPlaceholders = [
            '{{contact_first_name}}' => $escapeContactValues ? esc_html((string) ($contact['first_name'] ?? '')) : ($contact['first_name'] ?? ''),
            '{{contact_last_name}}' => $escapeContactValues ? esc_html((string) ($contact['last_name'] ?? '')) : ($contact['last_name'] ?? ''),
            '{{contact_email}}' => $escapeContactValues ? esc_html((string) ($contact['email'] ?? '')) : ($contact['email'] ?? ''),
            '{{site_title}}' => $site['title'] ?? '',
            '{{site_url}}' => $site['home_url'] ?? '',
            '{{activation_link}}' => $contact['activation_link'] ?? '#',
        ];

        $content = str_replace(array_keys($editorPlaceholders), array_values($editorPlaceholders), $content);

        return $applyNl2br ? nl2br($content) : $content;
    }

    private function getContactLanguage(int $contactId): ?string
    {
        global $wpdb;
        $cfTable = Tables::get(Tables::MAILERPRESS_CONTACT_CUSTOM_FIELDS);
        return $wpdb->get_var($wpdb->prepare(
            "SELECT field_value FROM {$cfTable} WHERE contact_id = %d AND field_key = '_language' ORDER BY field_id DESC LIMIT 1",
            $contactId
        ));
    }
}
