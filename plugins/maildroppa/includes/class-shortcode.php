<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Shortcode
{
    /** Maildroppa accepts at most 255 characters for single-line text and email field values. */
    private const TEXT_MAX_LENGTH = 255;

    /** Maildroppa accepts at most 16000 characters for long-text field values. */
    private const LONG_TEXT_MAX_LENGTH = 16000;

    private Settings $settings;

    private Hosted_Signup_Forms $hostedSignupForms;

    private WordPress_Signup_Forms $wordpressSignupForms;

    public function __construct(
        Settings $settings,
        Hosted_Signup_Forms $hostedSignupForms,
        WordPress_Signup_Forms $wordpressSignupForms
    ) {
        $this->settings             = $settings;
        $this->hostedSignupForms    = $hostedSignupForms;
        $this->wordpressSignupForms = $wordpressSignupForms;
    }

    public function register(): void
    {
        add_shortcode('maildroppa_signup', [$this, 'render_shortcode']);
        add_action('wp_footer', [$this, 'render_global_forms']);
    }

    /**
     * @param array<string,mixed>|string $atts
     */
    public function render_shortcode($atts = [], ?string $content = null, string $shortcodeTag = ''): string
    {
        if (Form_Preview::active()) { return ''; }
        if (! is_array($atts)) {
            $atts = [];
        }

        $atts = shortcode_atts([
            'form_id' => '',
            'key'     => '',
        ], $atts, 'maildroppa_signup');

        $formId = (string) $atts['form_id'];
        $key    = (string) $atts['key'];

        if (trim($formId) !== '' && trim($key) !== '') {
            return $this->render_signup_unavailable();
        }

        if (trim($key) !== '') {
            return $this->render_wordpress_signup_form($key);
        }

        return $this->render_form_container((string) $atts['form_id']);
    }

    public function render_form_container(
        string $formId,
        string $placement = Hosted_Signup_Form_Placement::SHORTCODE
    ): string
    {
        if (Form_Preview::active()) { return ''; }
        $formId = trim($formId);

        if ($formId === '') {
            return $this->render_signup_unavailable();
        }

        try {
            $form = $this->hostedSignupForms->find_for_placement($formId, $placement);
        } catch (\UnexpectedValueException $exception) {
            return $this->render_signup_unavailable();
        }

        if ($form === null) {
            return $this->render_signup_unavailable();
        }

        $this->enqueue_form_loader();

        return sprintf(
            '<div data-md-form="%s" data-md-placement-id="%s"></div>',
            esc_attr($form['id']), esc_attr(Website_Signups::placement('HOSTED', $form['id'], $form['id']))
        );
    }

    public function render_global_forms(): void
    {
        if (is_admin() || Form_Preview::active()) {
            return;
        }

        $globalFormIds = $this->settings->get_global_form_ids();

        if ($globalFormIds === []) {
            return;
        }

        try {
            $forms = $this->hostedSignupForms->for_placement(Hosted_Signup_Form_Placement::GLOBAL_WEBSITE);
        } catch (\UnexpectedValueException $exception) {
            return;
        }

        $formsById = [];

        foreach ($forms as $form) {
            $formsById[$form['id']] = $form;
        }

        $placedForms = [];

        foreach ($globalFormIds as $formId) {
            if (isset($formsById[$formId]) && Form_Display_Rules::shows_here($formId)) {
                $placedForms[] = $formsById[$formId];
            }
        }

        if ($placedForms === []) {
            return;
        }

        $this->enqueue_form_loader();

        foreach ($placedForms as $form) {
            printf(
                '<div data-md-form="%s" data-md-placement-id="%s"></div>',
                esc_attr($form['id']), esc_attr(Website_Signups::placement('HOSTED', $form['id'], $form['id']))
            );
        }
    }

    private function enqueue_form_loader(): void
    {
        wp_enqueue_script(
            'maildroppa-form-loader',
            $this->settings->get_public_form_loader_url(),
            [],
            MAILDROPPA_VERSION,
            true
        );
    }

    private function render_wordpress_signup_form(string $key): string
    {
        $form = $this->wordpressSignupForms->get($key);

        if ($form === null) {
            return $this->render_signup_unavailable();
        }

        if ($form['maildroppaFormId'] === '') {
            return $this->render_signup_unavailable();
        }

        $this->enqueue_wordpress_form_assets();
        return $this->render_form_definition($form, false);
    }

    /** @param array<string,mixed> $form */
    public function render_preview_form(array $form): string
    {
        return $this->render_form_definition($form, true);
    }

    /** @param array<string,mixed> $form */
    private function render_form_definition(array $form, bool $preview): string
    {
        $instanceId = wp_unique_id('maildroppa-wordpress-signup-');
        $honeypotFieldId = $instanceId . '-company';
        $publicFormBaseUrl = untrailingslashit($this->settings->get_api_base_url());

        ob_start();
        ?>
        <div
            class="maildroppa-wordpress-signup-root"
            <?php if (! $preview) : ?>data-maildroppa-wordpress-form<?php endif; ?>
            data-instance-id="<?php echo esc_attr($instanceId); ?>"
            data-form-id="<?php echo esc_attr($form['maildroppaFormId']); ?>"
            data-placement-id="<?php echo esc_attr(Website_Signups::placement('NATIVE', $form['key'], $form['maildroppaFormId'])); ?>"
            data-public-form-url="<?php echo esc_url($publicFormBaseUrl . '/form/' . rawurlencode($form['maildroppaFormId'])); ?>"
            data-submit-url="<?php echo esc_url($publicFormBaseUrl . '/subscribe'); ?>"
        >
            <form class="maildroppa-wordpress-signup-form" method="post" action="">
                <?php if ($form['headline'] !== '') : ?>
                    <h3 class="maildroppa-wordpress-signup-title"><?php echo esc_html($form['headline']); ?></h3>
                <?php endif; ?>

                <?php if ($form['description'] !== '') : ?>
                    <div class="maildroppa-wordpress-signup-copy">
                        <?php echo wp_kses_post(wpautop(esc_html($form['description']))); ?>
                    </div>
                <?php endif; ?>

                <div class="maildroppa-wordpress-signup-fields">
                    <?php foreach ($form['fields'] as $field) : ?>
                        <?php echo wp_kses($this->render_wordpress_signup_field($field, $instanceId), $this->wordpress_signup_allowed_html()); ?>
                    <?php endforeach; ?>
                </div>

                <div class="maildroppa-wordpress-signup-topics" data-maildroppa-topics></div>

                <div class="maildroppa-wordpress-honeypot" aria-hidden="true">
                    <label for="<?php echo esc_attr($honeypotFieldId); ?>">
                        <span><?php echo esc_html__('Company', 'maildroppa'); ?></span>
                        <input
                            id="<?php echo esc_attr($honeypotFieldId); ?>"
                            type="text"
                            name="company"
                            autocomplete="off"
                            tabindex="-1"
                        >
                    </label>
                </div>

                <div class="maildroppa-wordpress-signup-agreement-container" data-maildroppa-agreement></div>

                <div class="maildroppa-wordpress-signup-legal-footer" data-maildroppa-legal-footer></div>

                <button type="submit" class="maildroppa-wordpress-signup-submit" disabled>
                    <?php echo esc_html($form['submitLabel'] !== '' ? $form['submitLabel'] : __('Subscribe', 'maildroppa')); ?>
                </button>

                <div class="maildroppa-wordpress-signup-result" aria-live="polite" role="status"></div>
                <noscript><?php echo esc_html__('JavaScript is required to submit this signup form.', 'maildroppa'); ?></noscript>
            </form>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * @param array<string,mixed> $field
     */
    private function render_wordpress_signup_field(array $field, string $instanceId): string
    {
        $personalizationTagName = (string) $field['personalizationTagName'];
        $fieldType = (string) $field['fieldType'];
        $inputControl = (string) $field['inputControl'];
        $rawLabel = sanitize_text_field((string) $field['label']);
        $fieldLabel = $rawLabel !== ''
            ? $rawLabel
            : $personalizationTagName;
        $placeholder = sanitize_text_field((string) $field['placeholder']);
        $isRequired = ! empty($field['isRequired']) || ! empty($field['isMandatory']);
        $optionValues = $field['optionValues'];
        $fieldInputName = 'maildroppa-wordpress-field-' . sanitize_html_class($personalizationTagName);
        $fieldIdBase = sanitize_html_class($instanceId) . '-' . sanitize_html_class($personalizationTagName);
        $requiredAttribute = $isRequired ? ' required' : '';
        $requiredMarker = $isRequired ? '<span class="maildroppa-wordpress-required">*</span>' : '';
        $fieldHtml = '<div class="maildroppa-wordpress-field" data-personalization-tag-name="' . esc_attr($personalizationTagName) . '" data-field-type="' . esc_attr($fieldType) . '" data-input-control="' . esc_attr($inputControl) . '" data-required="' . ($isRequired ? '1' : '0') . '">';

        if ($inputControl === 'TEXTAREA') {
            $fieldHtml .= sprintf(
                '<label class="maildroppa-wordpress-field-label" for="%1$s">%2$s%3$s</label><textarea id="%1$s" class="maildroppa-wordpress-input" name="%4$s" rows="4" maxlength="%5$d" placeholder="%6$s"%7$s></textarea>',
                esc_attr($fieldIdBase),
                esc_html($fieldLabel),
                $requiredMarker,
                esc_attr($fieldInputName),
                self::LONG_TEXT_MAX_LENGTH,
                esc_attr($placeholder),
                $requiredAttribute
            );
        } elseif ($inputControl === 'SELECT' || $inputControl === 'SELECT_MULTIPLE') {
            $fieldHtml .= sprintf(
                '<label class="maildroppa-wordpress-field-label" for="%1$s">%2$s%3$s</label>',
                esc_attr($fieldIdBase),
                esc_html($fieldLabel),
                $requiredMarker
            );
            $multipleAttribute = $inputControl === 'SELECT_MULTIPLE' ? ' multiple' : '';
            $fieldHtml .= '<select id="' . esc_attr($fieldIdBase) . '" class="maildroppa-wordpress-input" name="' . esc_attr($fieldInputName) . '"' . $multipleAttribute . $requiredAttribute . '>';
            if ($inputControl === 'SELECT') {
                $fieldHtml .= '<option value="">' . esc_html__('--', 'maildroppa') . '</option>';
            }
            foreach ($optionValues as $optionValue) {
                // Option values are submitted and compared verbatim, so they are escaped but never rewritten.
                $fieldHtml .= sprintf(
                    '<option value="%s">%s</option>',
                    htmlspecialchars($optionValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true),
                    htmlspecialchars($optionValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true)
                );
            }
            $fieldHtml .= '</select>';
        } elseif ($inputControl === 'CHECKBOX') {
            $fieldHtml .= sprintf(
                '<label class="maildroppa-wordpress-option maildroppa-wordpress-field-label" for="%1$s"><input id="%1$s" type="checkbox" name="%2$s" value="true"%3$s><span>%4$s%5$s</span></label>',
                esc_attr($fieldIdBase),
                esc_attr($fieldInputName),
                $requiredAttribute,
                esc_html($fieldLabel),
                $requiredMarker
            );
        } elseif ($inputControl === 'RADIO_GROUP' || $inputControl === 'CHECKBOX_GROUP') {
            $fieldHtml .= sprintf(
                '<fieldset class="maildroppa-wordpress-option-group"><legend class="maildroppa-wordpress-field-label">%s%s</legend><div class="maildroppa-wordpress-option-list">',
                esc_html($fieldLabel),
                $requiredMarker
            );
            foreach ($optionValues as $index => $optionValue) {
                $value = $optionValue;
                $optionId = $fieldIdBase . '-' . $index;
                $fieldHtml .= sprintf(
                    '<label class="maildroppa-wordpress-option" for="%1$s"><input id="%1$s" type="%2$s" name="%3$s%4$s" value="%5$s"%6$s><span>%7$s</span></label>',
                    esc_attr($optionId),
                    $inputControl === 'CHECKBOX_GROUP' ? 'checkbox' : 'radio',
                    esc_attr($fieldInputName),
                    $inputControl === 'CHECKBOX_GROUP' ? '[]' : '',
                    htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true),
                    $inputControl === 'RADIO_GROUP' && $isRequired && $index === 0 ? ' required' : '',
                    htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true)
                );
            }
            $fieldHtml .= '</div></fieldset>';
        } else {
            $inputType = match ($inputControl) {
                'TEXT_INPUT'   => 'text',
                'EMAIL_INPUT'  => 'email',
                'NUMBER_INPUT' => 'number',
                'DATE_INPUT'   => 'date',
                default        => throw new \UnexpectedValueException('Native signup form input control is unsupported.'),
            };

            $typeAttributes = match ($inputType) {
                'number'        => ' step="any"',
                'text', 'email' => sprintf(' maxlength="%d"', self::TEXT_MAX_LENGTH),
                default         => '',
            };

            $fieldHtml .= sprintf(
                '<label class="maildroppa-wordpress-field-label" for="%1$s">%2$s%3$s</label><input id="%1$s" class="maildroppa-wordpress-input" name="%4$s" type="%5$s" placeholder="%6$s"%7$s%8$s>',
                esc_attr($fieldIdBase),
                esc_html($fieldLabel),
                $requiredMarker,
                esc_attr($fieldInputName),
                esc_attr($inputType),
                esc_attr($placeholder),
                $requiredAttribute,
                $typeAttributes
            );
        }

        return $fieldHtml . '</div>';
    }

    private function enqueue_wordpress_form_assets(): void
    {
        wp_enqueue_style(
            'maildroppa-wordpress-signup',
            MAILDROPPA_PLUGIN_URL . 'assets/css/frontend.css',
            [],
            MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/css/frontend.css')
        );

        wp_enqueue_script(
            'maildroppa-wordpress-signup',
            MAILDROPPA_PLUGIN_URL . 'assets/js/frontend-signup.js',
            ['wp-i18n'],
            MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/js/frontend-signup.js'),
            true
        );
        Translations::register_script('maildroppa-wordpress-signup', 'assets/js/frontend-signup.js');
    }

    private function render_signup_unavailable(): string
    {
        wp_enqueue_style(
            'maildroppa-wordpress-signup',
            MAILDROPPA_PLUGIN_URL . 'assets/css/frontend.css',
            [],
            MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/css/frontend.css')
        );

        return sprintf(
            '<div class="maildroppa-signup-error" role="alert">%s</div>',
            esc_html__('This signup form is currently unavailable. Please try again later.', 'maildroppa')
        );
    }

    /**
     * @return array<string,array<string,bool>>
     */
    private function wordpress_signup_allowed_html(): array
    {
        $allowed = wp_kses_allowed_html('post');

        $allowed['button'] = [
            'class' => true,
            'type'  => true,
        ];
        $allowed['div'] = [
            'aria-hidden'                  => true,
            'aria-live'                    => true,
            'class'                        => true,
            'data-field-type'              => true,
            'data-input-control'           => true,
            'data-personalization-tag-name' => true,
            'data-required'                => true,
            'role'                         => true,
        ];
        $allowed['fieldset'] = [
            'class' => true,
        ];
        $allowed['form'] = [
            'class' => true,
        ];
        $allowed['h3'] = [
            'class' => true,
        ];
        $allowed['input'] = [
            'autocomplete'       => true,
            'class'              => true,
            'data-maildroppa-gdpr' => true,
            'id'                 => true,
            'maxlength'          => true,
            'name'               => true,
            'placeholder'        => true,
            'required'           => true,
            'tabindex'           => true,
            'step'               => true,
            'type'               => true,
            'value'              => true,
        ];
        $allowed['label'] = [
            'class' => true,
            'for'   => true,
        ];
        $allowed['legend'] = [
            'class' => true,
        ];
        $allowed['option'] = [
            'value' => true,
        ];
        $allowed['select'] = [
            'class'    => true,
            'id'       => true,
            'multiple' => true,
            'name'     => true,
            'required' => true,
        ];
        $allowed['span'] = [
            'class' => true,
        ];
        $allowed['textarea'] = [
            'class'       => true,
            'id'          => true,
            'maxlength'   => true,
            'name'        => true,
            'placeholder' => true,
            'required'    => true,
            'rows'        => true,
        ];

        return $allowed;
    }
}
