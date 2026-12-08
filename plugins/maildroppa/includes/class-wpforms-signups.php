<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) { exit; }

final class WPForms_Signups
{
    public const META_KEY = '_maildroppa_wpforms_signup';
    public const EVENT_KEY = 'wordpress.wpforms_signup';
    private array $pendingConfigurations = [];
    private array $outcomes = [];

    public function __construct(private Api_Client $apiClient, private Settings $settings, private WordPress_Event_Deliveries $deliveries)
    {
    }

    public function register(): void
    {
        add_filter('wpforms_builder_settings_sections', [$this, 'sections']);
        add_action('wpforms_form_settings_panel_content', [$this, 'panel']);
        add_filter('wpforms_save_form_args', [$this, 'save'], 20, 2);
        add_action('wpforms_save_form', [$this, 'saved']);
        add_action('wpforms_display_submit_before', [$this, 'render']);
        add_action('wpforms_process', [$this, 'validate'], 20, 3);
        add_action('wpforms_process_complete', [$this, 'submitted'], 20, 3);
        add_filter('wpforms_frontend_confirmation_message', [$this, 'confirmation'], 20, 2);
    }

    public function sections(array $sections): array
    {
        if (current_user_can('manage_options')) $sections['maildroppa'] = 'Maildroppa';
        return $sections;
    }

    public function panel(\WPForms_Builder_Panel_Settings $panel): void
    {
        if (! current_user_can('manage_options')) return;
        $formData = $panel->form_data;
        $formId = (int) $formData['id'];
        $configuration = get_post_meta($formId, self::META_KEY, true);
        $configuration = is_array($configuration) ? $configuration : [];
        echo '<div class="wpforms-panel-content-section wpforms-panel-content-section-maildroppa" data-panel="maildroppa">';
        $fields = $this->apiClient->get_fields();
        $topics = $this->apiClient->get_topics();
        if (! $fields['ok'] || ! $topics['ok']) {
            echo '<p>' . esc_html__('Connect Maildroppa to configure newsletter signups.', 'maildroppa') . '</p>';
        } elseif (! $this->apiClient->wordpress_signup_available()) {
            echo '<p>' . esc_html__('The Maildroppa server needs the WordPress signup API before this integration can be enabled.', 'maildroppa') . '</p>';
        } else {
            $definitions = $fields['data']['fields'];
            $availableTopics = $topics['data']['topics'];
            $inputs = self::inputs($formData);
            include MAILDROPPA_PLUGIN_DIR . 'templates/wpforms-signups.php';
        }
        echo '</div>';
    }

    public function save(array $post, array $formData): array
    {
        $input = $formData['settings']['maildroppa_signup'] ?? null;
        if ($input === null) return $post;
        // Account-bound settings belong in Maildroppa metadata, never in WPForms exports or duplicates.
        unset($formData['settings']['maildroppa_signup']);
        $post['post_content'] = wpforms_encode($formData);
        if (! current_user_can('manage_options')) return $post;
        $formId = (int) $post['ID'];
        if (! is_array($input) || ! isset($input['nonce']) || ! is_string($input['nonce'])
            || ! wp_verify_nonce($input['nonce'], 'maildroppa_wpforms_' . $formId)) {
            $this->save_error(__('Invalid request.', 'maildroppa'));
        }
        try {
            $this->pendingConfigurations[$formId] = ($input['enabled'] ?? '') === '1' ? $this->configuration($formData, $input) : null;
        } catch (\UnexpectedValueException $exception) {
            $this->save_error($exception->getMessage());
        }
        return $post;
    }

    private function save_error(string $message): never
    {
        if (wp_doing_ajax()) wp_send_json_error(esc_html($message));
        wp_die(esc_html($message), 'Maildroppa', ['back_link' => true]);
    }

    public function saved(int $formId): void
    {
        if (! array_key_exists($formId, $this->pendingConfigurations)) return;
        $configuration = $this->pendingConfigurations[$formId];
        unset($this->pendingConfigurations[$formId]);
        if ($configuration === null) delete_post_meta($formId, self::META_KEY);
        else update_post_meta($formId, self::META_KEY, $configuration);
    }

    // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Configuration errors are escaped by save_error().
    private function configuration(array $formData, array $input): array
    {
        $fields = $this->apiClient->get_fields();
        $topics = $this->apiClient->get_topics();
        if (! $fields['ok'] || ! $topics['ok']) throw new \UnexpectedValueException(__('Connect Maildroppa to configure newsletter signups.', 'maildroppa'));
        if (! $this->apiClient->wordpress_signup_available()) throw new \UnexpectedValueException(__('The Maildroppa server needs the WordPress signup API before this integration can be enabled.', 'maildroppa'));
        $consent = $input['consent'] ?? null;
        $mapping = $input['mapping'] ?? null;
        $topicIds = $input['topics'] ?? null;
        if (! is_string($consent) || trim(sanitize_textarea_field($consent)) === '' || ! is_array($mapping) || ! is_array($topicIds) || $topicIds === []) {
            throw new \UnexpectedValueException(__('Choose an email field, subscription topics and consent text.', 'maildroppa'));
        }
        foreach ($topicIds as $topicId) {
            if (! is_string($topicId)) throw new \UnexpectedValueException(__('Choose active subscription topics.', 'maildroppa'));
        }
        $definitions = [];
        foreach ($fields['data']['fields'] as $field) {
            if (! $field['active'] || $field['internal']) continue;
            $key = $field['type'] === 'BUILT_IN' ? strtolower($field['builtInField']) : $field['fieldId'];
            $definitions[$key] = $field;
        }
        $mapped = [];
        $targets = [];
        $inputs = self::inputs($formData);
        foreach ($mapping as $source => $target) {
            if ($target === '') continue;
            if (! is_string($target) || ! isset($inputs[$source], $definitions[$target]) || isset($targets[$target])) {
                throw new \UnexpectedValueException(__('Choose a distinct Maildroppa field for each mapped input.', 'maildroppa'));
            }
            if (! self::can_map($inputs[$source], $definitions[$target])) {
                throw new \UnexpectedValueException(__('Choose compatible fields. Choice labels must match the Maildroppa options.', 'maildroppa'));
            }
            $mapped[$source] = ['target' => $target, 'definition' => $definitions[$target], 'input' => self::input_definition($inputs[$source])];
            $targets[$target] = true;
        }
        if (! isset($targets['email'])) throw new \UnexpectedValueException(__('Choose an email field, subscription topics and consent text.', 'maildroppa'));
        $selectedTopics = [];
        foreach ($topics['data']['topics'] as $topic) {
            if ($topic['status'] === 'ACTIVE' && in_array($topic['id'], $topicIds, true)) $selectedTopics[] = ['id' => $topic['id'], 'name' => $topic['label']];
        }
        if (count($selectedTopics) !== count(array_unique($topicIds))) throw new \UnexpectedValueException(__('Choose active subscription topics.', 'maildroppa'));
        return ['accountIdentity' => $this->settings->account_identity(), 'apiBaseUrl' => $this->settings->get_api_base_url(), 'siteUrl' => home_url('/'),
            'mapping' => $mapped, 'topics' => $selectedTopics, 'consent' => sanitize_textarea_field($consent)];
    }
    // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

    private static function inputs(array $formData): array
    {
        return array_filter($formData['fields'] ?? [], static fn (array $field): bool =>
            in_array($field['type'], ['email', 'text', 'name', 'number', 'phone', 'url', 'checkbox', 'select', 'radio'], true)
            && empty($field['dynamic_choices'])
        );
    }

    private static function input_definition(array $field): array
    {
        return array_intersect_key($field, array_flip(['id', 'type', 'label', 'format', 'required', 'choices', 'show_values', 'multiple', 'dynamic_choices', 'conditional_logic']));
    }

    public static function can_map(array $input, array $field): bool
    {
        $type = $input['type'];
        $compatible = match ($field['fieldType']) {
            'EMAIL' => $type === 'email',
            'TEXT', 'LONG_TEXT' => in_array($type, ['text', 'name', 'phone', 'url', 'email'], true),
            'NUMBER' => $type === 'number',
            'BOOLEAN' => $type === 'checkbox' && count($input['choices'] ?? []) === 1,
            'SINGLE_CHOICE' => $type === 'radio' || ($type === 'select' && empty($input['multiple'])),
            'MULTI_CHOICE' => $type === 'checkbox' || ($type === 'select' && ! empty($input['multiple'])),
            default => false,
        };
        if (! $compatible || ! in_array($field['fieldType'], ['SINGLE_CHOICE', 'MULTI_CHOICE'], true)) return $compatible;
        $labels = array_column(array_filter($field['options'], static fn (array $option): bool => $option['active']), 'label');
        $choices = array_map('sanitize_text_field', array_column($input['choices'], 'label'));
        return array_diff($choices, $labels) === [] && count(array_unique($choices)) === count($choices);
    }

    private static function active(array $formData, array $configuration, Settings $settings): bool
    {
        if (! $settings->has_valid_api_key() || $configuration['accountIdentity'] !== $settings->account_identity()
            || $configuration['apiBaseUrl'] !== $settings->get_api_base_url() || $configuration['siteUrl'] !== home_url('/')) return false;
        $inputs = self::inputs($formData);
        foreach ($configuration['mapping'] as $source => $mapping) {
            if (! isset($inputs[$source]) || self::input_definition($inputs[$source]) !== $mapping['input']) return false;
        }
        return true;
    }

    public static function context(int $formId, array $configuration): string
    {
        return hash_hmac('sha256', $formId . ':' . wp_json_encode($configuration), Settings::site_encryption_key());
    }

    private function consent(array $configuration): string
    {
        return $configuration['consent'] . ' (' . implode(', ', array_column($configuration['topics'], 'name')) . ')';
    }

    public function render(array $formData): void
    {
        $formId = (int) $formData['id'];
        $configuration = get_post_meta($formId, self::META_KEY, true);
        if (! is_array($configuration) || ! self::active($formData, $configuration, $this->settings)) return;
        wp_enqueue_script('maildroppa-form-signups', MAILDROPPA_PLUGIN_URL . 'assets/js/form-signups.js', ['jquery'], MAILDROPPA_VERSION, true);
        $checkboxId = wp_unique_id('maildroppa-optin-');
        echo '<div class="maildroppa-contact-signup wpforms-field wpforms-field-checkbox"><ul><li><input type="checkbox" id="' . esc_attr($checkboxId)
            . '" name="wpforms[maildroppa_optin]" data-maildroppa-optin value="1" disabled><label class="wpforms-field-label-inline" for="' . esc_attr($checkboxId) . '">'
            . esc_html($this->consent($configuration)) . '</label></li></ul><input type="hidden" name="wpforms[maildroppa_context]" value="'
            . esc_attr(self::context($formId, $configuration)) . '"><input type="hidden" name="wpforms[maildroppa_submission]" data-maildroppa-submission value=""></div>';
    }

    public function validate(array $fields, array $entry, array $formData): void
    {
        if (($entry['maildroppa_optin'] ?? '') !== '1' || ! empty($formData['spam_reason'])) return;
        $configuration = get_post_meta((int) $formData['id'], self::META_KEY, true);
        if (! is_array($configuration)) return;
        foreach ($configuration['mapping'] as $source => $mapping) {
            if ($mapping['target'] === 'email' && (! isset($fields[$source]['value']) || ! is_email($fields[$source]['value']))) {
                wpforms()->obj('process')->errors[$formData['id']][$source] = esc_html__('A valid email is required.', 'maildroppa');
            }
        }
    }

    public function submitted(array $fields, array $entry, array $formData): void
    {
        if (($entry['maildroppa_optin'] ?? '') !== '1' || ! empty($formData['spam_reason'])) return;
        $formId = (int) $formData['id'];
        $this->outcomes[$formId] = __('Newsletter signup could not be saved.', 'maildroppa');
        $configuration = get_post_meta($formId, self::META_KEY, true);
        $context = $entry['maildroppa_context'] ?? null;
        $requestId = $entry['maildroppa_submission'] ?? null;
        if (! is_array($configuration) || ! self::active($formData, $configuration, $this->settings)
            || ! is_string($context) || ! hash_equals(self::context($formId, $configuration), $context)
            || ! is_string($requestId) || ! wp_is_uuid($requestId, 4)) return;
        try {
            $signup = ['fields' => [], 'topicIds' => array_column($configuration['topics'], 'id'), 'gdprAgreement' => $this->consent($configuration),
                'consentSource' => 'WPForms: ' . home_url('/') . ' form ' . $formId];
            foreach ($configuration['mapping'] as $source => $mapping) {
                $field = $fields[$source] ?? null;
                // WPForms Pro omits fields hidden by conditional logic; an unchecked visible checkbox still has a formatted field.
                if ($field === null && $mapping['target'] !== 'email') continue;
                $value = $field['value'] ?? null;
                if ($mapping['target'] === 'first_name' && $mapping['input']['type'] === 'name' && ($mapping['input']['format'] ?? 'first-last') !== 'simple') {
                    $value = $field['first'] ?? null;
                }
                if ($mapping['target'] === 'email') {
                    if (! is_string($value) || ! is_email($value)) throw new \UnexpectedValueException('Invalid signup email.');
                    $signup['email'] = $value;
                } elseif ($mapping['target'] === 'first_name') {
                    if ($value !== null && $value !== '') $signup['firstName'] = $value;
                } else {
                    if ($mapping['definition']['fieldType'] === 'MULTI_CHOICE' && is_string($value) && $value !== '') $value = explode("\n", $value);
                    $typed = Signup_Field_Values::typed($mapping['definition'], $value);
                    if ($typed !== null) $signup['fields'][] = ['fieldId' => $mapping['target'], 'value' => $typed];
                }
            }
            $this->deliveries->queue_wpforms_signup($requestId, $formId, $context, $signup);
            $this->outcomes[$formId] = __('Your newsletter signup is queued. Confirmation is completed by email.', 'maildroppa');
        } catch (\RuntimeException $exception) {
            // The form is already submitted; never invite a duplicate contact message.
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Deliberately excludes submitted values and exception details.
            error_log('Maildroppa: WPForms newsletter signup could not be queued.');
        }
    }

    public function confirmation(string $message, array $formData): string
    {
        return isset($this->outcomes[$formData['id']]) ? $message . '<p role="status" data-maildroppa-signup-result>' . esc_html($this->outcomes[$formData['id']]) . '</p>' : $message;
    }

    public static function still_enabled(array $payload, Settings $settings): bool
    {
        if (! function_exists('wpforms')) return false;
        $form = get_post($payload['wpformsFormId']);
        if (! $form || $form->post_type !== 'wpforms' || $form->post_status !== 'publish') return false;
        $configuration = get_post_meta($form->ID, self::META_KEY, true);
        $formData = wpforms_decode($form->post_content);
        return is_array($configuration) && is_array($formData) && self::active($formData, $configuration, $settings)
            && hash_equals(self::context($form->ID, $configuration), $payload['context']);
    }
}
