<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Signup_Form_Widget extends \WP_Widget
{
    private static ?Hosted_Signup_Forms $hostedSignupForms = null;

    private static ?Shortcode $shortcode = null;

    public static function configure(Hosted_Signup_Forms $hostedSignupForms, Shortcode $shortcode): void
    {
        self::$hostedSignupForms = $hostedSignupForms;
        self::$shortcode         = $shortcode;
    }

    public function __construct()
    {
        parent::__construct(
            'maildroppa_signup_form',
            __('Maildroppa Signup Form', 'maildroppa'),
            [
                'classname'   => 'maildroppa-signup-form-widget',
                'description' => __('Display an active inline Maildroppa signup form in a classic WordPress widget area.', 'maildroppa'),
            ]
        );
    }

    public function widget($args, $instance): void
    {
        $formId = sanitize_text_field((string) ($instance['form_id'] ?? ''));

        if ($formId === '' || self::$hostedSignupForms === null || self::$shortcode === null) {
            return;
        }

        try {
            $form = self::$hostedSignupForms->find_for_placement(
                $formId,
                Hosted_Signup_Form_Placement::WIDGET
            );
        } catch (\UnexpectedValueException $exception) {
            return;
        }

        if ($form === null) {
            return;
        }

        echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo self::$shortcode->render_form_container($form['id'], Hosted_Signup_Form_Placement::WIDGET); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    public function form($instance): void
    {
        $selectedFormId = sanitize_text_field((string) ($instance['form_id'] ?? ''));
        $contractSupported = true;

        try {
            $forms = self::$hostedSignupForms !== null
                ? self::$hostedSignupForms->for_placement(Hosted_Signup_Form_Placement::WIDGET)
                : [];
        } catch (\UnexpectedValueException $exception) {
            $forms = [];
            $contractSupported = false;
        }
        ?>
        <?php if (! $contractSupported) : ?>
            <p><?php echo esc_html__('Maildroppa returned an unsupported signup-form contract. Update the plugin before selecting a form.', 'maildroppa'); ?></p>
        <?php endif; ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('form_id')); ?>">
                <?php echo esc_html__('Maildroppa form', 'maildroppa'); ?>
            </label>
            <select
                class="widefat"
                id="<?php echo esc_attr($this->get_field_id('form_id')); ?>"
                name="<?php echo esc_attr($this->get_field_name('form_id')); ?>"
            >
                <option value=""><?php echo esc_html__('Choose a form…', 'maildroppa'); ?></option>
                <?php foreach ($forms as $form) : ?>
                    <option value="<?php echo esc_attr($form['id']); ?>" <?php selected($selectedFormId, $form['id']); ?>>
                        <?php echo esc_html($form['name'] !== '' ? $form['name'] : $form['id']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>
        <?php
    }

    /**
     * @param array<string,mixed> $newInstance
     * @param array<string,mixed> $oldInstance
     * @return array<string,string>
     */
    public function update($newInstance, $oldInstance): array
    {
        $formId = isset($newInstance['form_id']) && is_string($newInstance['form_id'])
            ? sanitize_text_field(trim($newInstance['form_id']))
            : '';

        if ($formId === '' || self::$hostedSignupForms === null) {
            return [
                'form_id' => '',
            ];
        }

        try {
            $form = self::$hostedSignupForms->find_for_placement(
                $formId,
                Hosted_Signup_Form_Placement::WIDGET
            );
        } catch (\UnexpectedValueException $exception) {
            return is_array($oldInstance) ? $oldInstance : [];
        }

        return [
            'form_id' => $form !== null ? $form['id'] : '',
        ];
    }
}
