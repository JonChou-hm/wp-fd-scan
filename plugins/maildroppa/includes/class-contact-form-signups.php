<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Contact_Form_Signups
{
    public const META_KEY = '_maildroppa_contact_form_signup';
    public const EVENT_KEY = 'wordpress.contact_form_signup';
    private const TAG = 'maildroppa_optin';

    private Api_Client $apiClient;
    private Settings $settings;
    private WordPress_Event_Deliveries $deliveries;
    private array $mailSkipped = [];
    private array $outcomes = [];
    private array $pendingConfigurations = [];

    public function __construct(Api_Client $apiClient, Settings $settings, WordPress_Event_Deliveries $deliveries)
    {
        $this->apiClient = $apiClient;
        $this->settings = $settings;
        $this->deliveries = $deliveries;
    }

    public function register(): void
    {
        add_action('wpcf7_init', function (): void {
            wpcf7_add_form_tag(self::TAG, [$this, 'render']);
        });
        add_filter('wpcf7_editor_panels', [$this, 'panels']);
        add_action('wpcf7_save_contact_form', [$this, 'save'], 10, 2);
        add_action('wpcf7_after_save', [$this, 'saved']);
        add_filter('wpcf7_validate', [$this, 'validate'], 20);
        add_filter('wpcf7_skip_mail', [$this, 'mail_skipped'], PHP_INT_MAX, 2);
        add_action('wpcf7_mail_sent', [$this, 'mail_sent']);
        add_filter('wpcf7_feedback_response', [$this, 'response']);
    }

    public function panels(array $panels): array
    {
        if (current_user_can('manage_options')) {
            $panels['maildroppa-panel'] = ['title' => 'Maildroppa', 'callback' => [$this, 'panel']];
        }
        return $panels;
    }

    public function panel(\WPCF7_ContactForm $form): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }
        $configuration = get_post_meta($form->id(), self::META_KEY, true);
        $configuration = is_array($configuration) ? $configuration : [];
        $fields = $this->apiClient->get_fields();
        $topics = $this->apiClient->get_topics();
        if (! $fields['ok'] || ! $topics['ok']) {
            echo '<p>' . esc_html__('Connect Maildroppa to configure newsletter signups.', 'maildroppa') . '</p>';
            return;
        }
        if (! $this->apiClient->wordpress_signup_available()) {
            echo '<p>' . esc_html__('The Maildroppa server needs the WordPress signup API before this integration can be enabled.', 'maildroppa') . '</p>';
            return;
        }
        $definitions = $fields['data']['fields'];
        $availableTopics = $topics['data']['topics'];
        $tags = $this->input_tags($form);
        include MAILDROPPA_PLUGIN_DIR . 'templates/contact-form-signups.php';
    }

    private function input_tags(\WPCF7_ContactForm $form): array
    {
        return array_values(array_filter($form->scan_form_tags(), static fn ($tag): bool =>
            $tag->name !== '' && in_array($tag->basetype, ['email', 'text', 'tel', 'url', 'number', 'date', 'checkbox', 'select', 'radio'], true)
        ));
    }

    public function save(\WPCF7_ContactForm $form, array $data): void
    {
        if (! isset($data['maildroppa_signup']) || ! current_user_can('manage_options')) {
            return;
        }
        if (! isset($data['maildroppa_nonce']) || ! is_string($data['maildroppa_nonce'])
            || ! wp_verify_nonce($data['maildroppa_nonce'], 'maildroppa_contact_form_' . $form->id())) {
            wp_die(esc_html__('Invalid request.', 'maildroppa'));
        }
        $input = $data['maildroppa_signup'];
        if (! is_array($input)) {
            wp_die(esc_html__('Invalid request.', 'maildroppa'));
        }
        if (($input['enabled'] ?? '') !== '1') {
            $this->pendingConfigurations[spl_object_id($form)] = null;
            return;
        }
        try {
            $configuration = $this->configuration($form, $input);
        } catch (\UnexpectedValueException $exception) {
            wp_die(esc_html($exception->getMessage()), 'Maildroppa', ['back_link' => true]);
        }
        $this->pendingConfigurations[spl_object_id($form)] = $configuration;
    }

    public function saved(\WPCF7_ContactForm $form): void
    {
        $key = spl_object_id($form);
        if (! array_key_exists($key, $this->pendingConfigurations)) return;
        $configuration = $this->pendingConfigurations[$key];
        unset($this->pendingConfigurations[$key]);
        if ($configuration === null) {
            delete_post_meta($form->id(), self::META_KEY);
        } else {
            update_post_meta($form->id(), self::META_KEY, $configuration);
        }
    }

    // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Configuration errors are escaped by save() before wp_die().
    private function configuration(\WPCF7_ContactForm $form, array $input): array
    {
        $fields = $this->apiClient->get_fields();
        $topics = $this->apiClient->get_topics();
        if (! $fields['ok'] || ! $topics['ok']) {
            throw new \UnexpectedValueException(__('Connect Maildroppa to configure newsletter signups.', 'maildroppa'));
        }
        if (! $this->apiClient->wordpress_signup_available()) {
            throw new \UnexpectedValueException(__('The Maildroppa server needs the WordPress signup API before this integration can be enabled.', 'maildroppa'));
        }
        $consent = $input['consent'] ?? null;
        $mapping = $input['mapping'] ?? null;
        $topicIds = $input['topics'] ?? null;
        if (! is_string($consent) || trim($consent) === '' || ! is_array($mapping) || ! is_array($topicIds) || $topicIds === []) {
            throw new \UnexpectedValueException(__('Choose an email field, subscription topics and consent text.', 'maildroppa'));
        }
        foreach ($topicIds as $topicId) {
            if (! is_string($topicId)) {
                throw new \UnexpectedValueException(__('Choose active subscription topics.', 'maildroppa'));
            }
        }
        $hasOptIn = count($form->scan_form_tags(['type' => self::TAG])) === 1;
        if (! $hasOptIn || $form->is_true('demo_mode') || $form->is_true('skip_mail')) {
            throw new \UnexpectedValueException(__('Add exactly one [maildroppa_optin] tag and enable contact email delivery.', 'maildroppa'));
        }
        $definitions = [];
        foreach ($fields['data']['fields'] as $field) {
            if (! $field['active'] || $field['internal']) continue;
            $reference = $field;
            $key = $reference['type'] === 'BUILT_IN' ? strtolower($reference['builtInField']) : $reference['fieldId'];
            $definitions[$key] = $field;
        }
        $mapped = [];
        $targets = [];
        foreach ($this->input_tags($form) as $tag) {
            $target = $mapping[$tag->name] ?? '';
            if ($target === '') continue;
            if (! is_string($target) || ! isset($definitions[$target]) || isset($targets[$target])
                || ($target === 'email' && $tag->basetype !== 'email')) {
                throw new \UnexpectedValueException(__('Choose a distinct Maildroppa field for each mapped input.', 'maildroppa'));
            }
            if (! self::can_map($tag, $definitions[$target])) {
                throw new \UnexpectedValueException(__('Choose compatible fields. Choice labels must match the Maildroppa options.', 'maildroppa'));
            }
            $mapped[$tag->name] = ['target' => $target, 'definition' => $definitions[$target]];
            $targets[$target] = true;
        }
        if (! isset($targets['email'])) {
            throw new \UnexpectedValueException(__('Choose an email field, subscription topics and consent text.', 'maildroppa'));
        }
        $selectedTopics = [];
        foreach ($topics['data']['topics'] as $topic) {
            if ($topic['status'] === 'ACTIVE' && in_array($topic['id'], $topicIds, true)) {
                $selectedTopics[] = ['id' => $topic['id'], 'name' => $topic['label']];
            }
        }
        if (count($selectedTopics) !== count(array_unique($topicIds))) {
            throw new \UnexpectedValueException(__('Choose active subscription topics.', 'maildroppa'));
        }
        return ['accountIdentity' => $this->settings->account_identity(), 'apiBaseUrl' => $this->settings->get_api_base_url(), 'siteUrl' => home_url('/'), 'mapping' => $mapped,
            'topics' => $selectedTopics, 'consent' => sanitize_textarea_field($consent)];
    }

    // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

    public function render(): string
    {
        $form = \WPCF7_ContactForm::get_current();
        $configuration = get_post_meta($form->id(), self::META_KEY, true);
        if (! is_array($configuration) || ! $this->settings->has_valid_api_key()
            || $configuration['accountIdentity'] !== $this->settings->account_identity()
            || $configuration['apiBaseUrl'] !== $this->settings->get_api_base_url() || $configuration['siteUrl'] !== home_url('/')) {
            return '';
        }
        wp_enqueue_script('maildroppa-form-signups', MAILDROPPA_PLUGIN_URL . 'assets/js/form-signups.js', ['jquery'], MAILDROPPA_VERSION, true);
        $consent = $this->consent($configuration);
        return '<div class="maildroppa-contact-signup"><label><input type="checkbox" name="maildroppa_optin" data-maildroppa-optin value="1" disabled> '
            . esc_html($consent) . '</label><input type="hidden" name="maildroppa_context" value="'
            . esc_attr($this->context($form->id(), $configuration)) . '"><input type="hidden" name="maildroppa_submission" data-maildroppa-submission value="">'
            . '<p data-maildroppa-signup-result role="status"></p></div>';
    }

    private function consent(array $configuration): string
    {
        return $configuration['consent'] . ' (' . implode(', ', array_column($configuration['topics'], 'name')) . ')';
    }

    private function context(int $formId, array $configuration): string
    {
        return hash_hmac('sha256', $formId . ':' . wp_json_encode($configuration), Settings::site_encryption_key());
    }

    public function mail_skipped(bool $skip, \WPCF7_ContactForm $form): bool
    {
        $this->mailSkipped[$form->id()] = $skip;
        return $skip;
    }

    public function validate(\WPCF7_Validation $result): \WPCF7_Validation
    {
        $submission = \WPCF7_Submission::get_instance();
        if ($submission->get_posted_data('maildroppa_optin') !== '1') return $result;
        $form = \WPCF7_ContactForm::get_current();
        $configuration = get_post_meta($form->id(), self::META_KEY, true);
        if (! is_array($configuration)) return $result;
        foreach ($configuration['mapping'] as $source => $mapping) {
            if ($mapping['target'] !== 'email') continue;
            $email = $submission->get_posted_data($source);
            if (! is_string($email) || ! is_email($email)) {
                $result->invalidate($source, __('A valid email is required.', 'maildroppa'));
            }
        }
        return $result;
    }

    public function mail_sent(\WPCF7_ContactForm $form): void
    {
        $submission = \WPCF7_Submission::get_instance();
        if ($submission->get_posted_data('maildroppa_optin') !== '1') return;
        $this->outcomes[$form->id()] = __('Your message was sent, but the newsletter signup could not be saved. Use the newsletter form on this website.', 'maildroppa');
        $configuration = get_post_meta($form->id(), self::META_KEY, true);
        $context = $submission->get_posted_data('maildroppa_context');
        $requestId = $submission->get_posted_data('maildroppa_submission');
        if (! is_array($configuration) || ($this->mailSkipped[$form->id()] ?? true)
            || $form->is_true('demo_mode') || ! $this->settings->has_valid_api_key()
            || $configuration['accountIdentity'] !== $this->settings->account_identity()
            || $configuration['apiBaseUrl'] !== $this->settings->get_api_base_url() || $configuration['siteUrl'] !== home_url('/')
            || ! is_string($context) || ! hash_equals($this->context($form->id(), $configuration), $context)
            || ! is_string($requestId) || ! wp_is_uuid($requestId, 4)) return;
        try {
            $signup = ['fields' => [], 'topicIds' => array_column($configuration['topics'], 'id'),
                'gdprAgreement' => $this->consent($configuration),
                'consentSource' => 'Contact Form 7: ' . home_url('/') . ' form ' . $form->id()];
            foreach ($configuration['mapping'] as $source => $mapping) {
                $value = $submission->get_posted_data($source);
                if ($mapping['target'] === 'email' || $mapping['target'] === 'first_name') {
                    if (! is_string($value)) throw new \UnexpectedValueException('Invalid signup field.');
                    $signup[$mapping['target'] === 'email' ? 'email' : 'firstName'] = $value;
                } else {
                    $typed = Signup_Field_Values::typed($mapping['definition'], $value);
                    if ($typed !== null) $signup['fields'][] = ['fieldId' => $mapping['target'], 'value' => $typed];
                }
            }
            $this->deliveries->queue_signup($requestId, $form->id(), $context, $signup);
            $this->outcomes[$form->id()] = __('Your newsletter signup is queued. Confirmation is completed by email.', 'maildroppa');
        } catch (\RuntimeException $exception) {
            // The contact email has already been sent. A signup failure must not ask the visitor to send it again.
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational queue failure; deliberately excludes contact data and exception details.
            error_log('Maildroppa: contact form newsletter signup could not be queued.');
        }
    }

    public static function still_enabled(array $payload, Settings $settings): bool
    {
        if (! class_exists('WPCF7_ContactForm')) return false;
        $form = \WPCF7_ContactForm::get_instance($payload['contactFormId']);
        if (! $form || $form->is_true('demo_mode') || $form->is_true('skip_mail')
            || count($form->scan_form_tags(['type' => self::TAG])) !== 1) return false;
        $configuration = get_post_meta($payload['contactFormId'], self::META_KEY, true);
        return is_array($configuration) && $configuration['accountIdentity'] === $settings->account_identity()
            && $configuration['apiBaseUrl'] === $settings->get_api_base_url() && $configuration['siteUrl'] === home_url('/')
            && hash_equals(hash_hmac('sha256', $payload['contactFormId'] . ':' . wp_json_encode($configuration), Settings::site_encryption_key()), $payload['context']);
    }

    public static function can_map(\WPCF7_FormTag $tag, array $field): bool
    {
        $compatible = match ($field['fieldType']) {
            'EMAIL' => $tag->basetype === 'email',
            'TEXT', 'LONG_TEXT' => in_array($tag->basetype, ['text', 'tel', 'url', 'email'], true),
            'NUMBER' => $tag->basetype === 'number',
            'DATE' => $tag->basetype === 'date',
            'BOOLEAN' => $tag->basetype === 'checkbox' && count($tag->values) === 1,
            'SINGLE_CHOICE' => $tag->basetype === 'radio' || ($tag->basetype === 'select' && ! $tag->has_option('multiple')),
            'MULTI_CHOICE' => $tag->basetype === 'checkbox' || ($tag->basetype === 'select' && $tag->has_option('multiple')),
            default => false,
        };
        if (! $compatible || ! in_array($field['fieldType'], ['SINGLE_CHOICE', 'MULTI_CHOICE'], true)) return $compatible;
        $labels = array_column(array_filter($field['options'], static fn (array $option): bool => $option['active']), 'label');
        return array_diff($tag->values, $labels) === [];
    }

    public function response(array $response): array
    {
        if (isset($this->outcomes[$response['contact_form_id']])) {
            $response['maildroppaSignup'] = $this->outcomes[$response['contact_form_id']];
        }
        return $response;
    }

}
