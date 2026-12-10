<?php

class LSD_Element_Abuse extends LSD_Element
{
    public $key = 'abuse';
    public $label;
    protected $args;

    public function __construct(array $args = [])
    {
        parent::__construct();

        $this->label = esc_html__('Report Abuse', 'listdom');
        $this->args = $args;
    }

    public function get($post_id = null)
    {
        if (is_null($post_id))
        {
            global $post;
            $post_id = $post->ID;
        }

        // Generate output
        ob_start();
        include lsd_template('elements/abuse.php');

        return $this->content(
            ob_get_clean(),
            $this,
            [
                'post_id' => $post_id,
            ]
        );
    }

    public static function report(array $args, string $source = 'website')
    {
        $listing = get_post(absint($args['post_id'] ?? 0));
        $email = sanitize_email($args['email'] ?? '');
        if (!$listing || $listing->post_type !== LSD_Base::PTYPE_LISTING || $listing->post_status !== 'publish' || !is_email($email)) return new WP_Error('lsd_report_invalid', __('Invalid report.', 'listdom'), ['status' => 400]);

        // Use the existing moderation model so website and API reports share one queue.
        return wp_insert_post(wp_slash([
            'post_type' => self::PTYPE_REPORT,
            'post_status' => 'private',
            'post_title' => sprintf(__('Report: %s', 'listdom'), $listing->post_title),
            'post_content' => sanitize_textarea_field($args['message'] ?? ''),
            'post_author' => get_current_user_id(),
            'meta_input' => [
                '_lsd_report_kind' => 'listing',
                '_lsd_report_target' => $listing->ID,
                '_lsd_report_source' => $source,
                '_lsd_report_name' => sanitize_text_field($args['name'] ?? ''),
                '_lsd_report_email' => $email,
                '_lsd_report_phone' => sanitize_text_field($args['phone'] ?? ''),
                '_lsd_report_consent' => !empty($args['consent']),
                '_lsd_report_consent_log' => $args['consent_log'] ?? [],
            ],
        ]), true);
    }

    protected function general_settings(array $data): string
    {
        return '<div class="lsd-elements-section">
            <div class="lsd-elements-subsection">
                <h4 class="lsd-m-0">' . esc_html__('Form Fields', 'listdom') . '</h4>
                <div class="lsd-elements-fields">
                    <div class="lsd-elements-' . esc_attr($this->key) . '-field-options">
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_name_field">' . esc_html__('Name Field', 'listdom') . '</label>
                        ' . LSD_Form::switcher([
                            'id' => 'lsd_elements_' . esc_attr($this->key) . '_name_field',
                            'name' => 'lsd[elements][' . esc_attr($this->key) . '][name_field]',
                            'value' => $data['name_field'] ?? 1,
                        ]) . '
                    </div>
                    <div class="lsd-elements-' . esc_attr($this->key) . '-field-options">
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_phone_field">' . esc_html__('Phone Field', 'listdom') . '</label>
                        ' . LSD_Form::switcher([
                            'id' => 'lsd_elements_' . esc_attr($this->key) . '_phone_field',
                            'name' => 'lsd[elements][' . esc_attr($this->key) . '][phone_field]',
                            'value' => $data['phone_field'] ?? 1,
                        ]) . '
                    </div>
                </div>
            </div>
            <div class="lsd-elements-subsection">
                <h4 class="lsd-m-0">' . esc_html__('Privacy Consent', 'listdom') . '</h4>
                <div class="lsd-elements-fields">
                    <div class="lsd-elements-' . esc_attr($this->key) . '-field-options">
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_pc_enabled">' . esc_html__('Privacy Consent', 'listdom') . '</label>
                        ' . LSD_Form::switcher([
                            'id' => 'lsd_elements_' . esc_attr($this->key) . '_pc_enabled',
                            'name' => 'lsd[elements][' . esc_attr($this->key) . '][pc_enabled]',
                            'value' => $data['pc_enabled'],
                            'toggle' => '.lsd-elements-' . esc_attr($this->key) . '-privacy-consent-label',
                        ]) . '
                    </div>
                    <div class="lsd-w-full lsd-elements-' . esc_attr($this->key) . '-field-options lsd-elements-' . esc_attr($this->key) . '-privacy-consent-label ' . ($data['pc_enabled'] ? '' : 'lsd-util-hide') . '">
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_pc_label">' . esc_html__('Consent Label', 'listdom') . '</label>
                        ' . LSD_Form::text([
                            'id' => 'lsd_elements_' . esc_attr($this->key) . '_pc_label',
                            'name' => 'lsd[elements][' . esc_attr($this->key) . '][pc_label]',
                            'value' => $data['pc_label'],
                            'class' => 'lsd-admin-input',
                        ]) . '
                        <p class="lsd-admin-description-tiny lsd-mb-0 lsd-mt-2">' . esc_html__('Leave empty to use the default label. Use {{privacy_policy}} to automatically include the default privacy policy page link.', 'listdom') . '</p>
                    </div>
                </div>
            </div>
        </div>';
    }
}
