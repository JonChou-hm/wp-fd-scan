<?php
/**
 * SMSTunnel Notifications for Elementor Forms - SMS Action Classes
 *
 * Loaded on Elementor Pro's elementor_pro/forms/actions/register hook, so only while Elementor Pro is active.
 * The methods are declared as in Elementor's developer docs (developers.elementor.com/docs/form-actions/),
 * return types included, so the classes load whether or not Elementor Pro's base class declares them.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What both actions share: the numbers, the words and the sending.
 */
final class SMSTunnel_Elementor_Texts {

    /**
     * Longest text handed to SMSTunnel, in characters.
     */
    const MAX_LENGTH = 1600;

    /**
     * A number written with its country code, as "+" and digits, or '' when it has none.
     *
     * The same reading as smstunnel_sanitize_recipient() in SMSTunnel 1.0.23: "+" or "00" in front means the
     * country code follows. A number written the national way ("0712 345 678", "202 555 0143") does not say
     * its country, so it is skipped rather than guessed: up to SMSTunnel 1.0.22 a "+" was put in front of it,
     * and the text went to whichever country its first digits named.
     *
     * @param mixed $phone Number as typed.
     * @return string "+" and digits, or ''.
     */
    public static function international_number($phone) {
        if (!is_string($phone) && !is_numeric($phone)) {
            return '';
        }
        $phone = (string) $phone;
        // "+49 (0) 170 1234567": the (0) is the trunk prefix written for local callers, not a digit to dial.
        $phone = (string) preg_replace('/\(\s*0\s*\)/', ' ', $phone);
        $digits = (string) preg_replace('/[^0-9]/', '', $phone);

        // A "+" before the first digit: "+40 712…", "(+40) 712…", "tel:+40…".
        if (preg_match('/^[^0-9]*\+/', $phone) === 1) {
            return '+' . $digits;
        }

        // "0040 712 345 678": 00 is the international prefix, the same as "+".
        if (strpos($digits, '00') === 0) {
            $number = '+' . substr($digits, 2);
            // "0011 44 …" is Australia's international prefix, not "00" and a 1: no North American number
            // starts with 0 or 1 after the +1.
            return preg_match('/^\+1[01]/', $number) === 1 ? '' : $number;
        }

        return '';
    }

    /**
     * The number to text, or '' to skip it: written with its country code, valid (E.164), not premium-rate.
     *
     * @param mixed $phone Number as typed.
     * @return string E.164 number, or ''.
     */
    public static function recipient($phone) {
        $number = self::international_number($phone);
        if ($number === '') {
            return '';
        }

        // Only "+" and digits reach the shared check, which every SMSTunnel version reads the same way.
        return smstunnel_satellite_validate_recipient($number);
    }

    /**
     * Text as it should read in an SMS. Form values arrive with HTML entities (a "<" typed in a form is kept
     * as &lt;, and form engines may also encode &, quotes and apostrophes).
     *
     * @param mixed $value Value.
     * @return string Plain text.
     */
    public static function plain($value) {
        return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * The fields of a submission (field ID => id, type, title, value, ...), as Elementor Pro's form record gives them.
     *
     * @param object $record Form record.
     * @return array
     */
    public static function fields($record) {
        $fields = $record->get('fields');
        return is_array($fields) ? $fields : array();
    }

    /**
     * Put the submitted values in place of [field id="..."] and [all-fields], in one pass, so a value
     * that contains a shortcode stays as it was typed.
     *
     * @param string $text   Setting.
     * @param array  $fields Fields of the submission.
     * @return string Plain text.
     */
    public static function fill($text, $fields) {
        // Elementor writes [field id="name"]; [field title="Name" id="name"] and an unquoted id work too.
        return (string) preg_replace_callback(
            '/\[(?:all-fields|field\b[^\]]*?\bid=(["\']?)([\w-]+)\1[^\]]*)\]/i',
            function ($match) use ($fields) {
                if (!isset($match[2]) || $match[2] === '') {
                    return self::all_fields($fields);
                }
                return isset($fields[$match[2]]['value']) ? self::value($fields[$match[2]]['value']) : '';
            },
            self::plain($text)
        );
    }

    /**
     * The text to send, at most MAX_LENGTH characters, or '' when nothing is left.
     *
     * @param string $template Message setting.
     * @param array  $fields   Fields of the submission.
     * @return string
     */
    public static function message($template, $fields) {
        return trim(mb_substr(trim(self::fill($template, $fields)), 0, self::MAX_LENGTH));
    }

    /**
     * Hand the text to SMSTunnel, once per number.
     *
     * @param string[] $numbers E.164 numbers.
     * @param string   $message Text.
     * @param string   $source  Source shown in SMSTunnel's history.
     */
    public static function send($numbers, $message, $source) {
        foreach ($numbers as $number) {
            smstunnel_send_sms($number, $message, array(
                'source' => $source,
            ));
        }
    }

    /**
     * One submitted value as text.
     *
     * @param mixed $value Value.
     * @return string
     */
    private static function value($value) {
        if (is_array($value)) {
            $value = implode(', ', array_filter($value, 'is_scalar'));
        }
        return is_scalar($value) ? self::plain($value) : '';
    }

    /**
     * Every answered field, one "Label: value" line each.
     *
     * @param array $fields Fields of the submission.
     * @return string
     */
    private static function all_fields($fields) {
        $lines = array();
        foreach ($fields as $id => $field) {
            $value = isset($field['value']) ? self::value($field['value']) : '';
            if (trim($value) === '') {
                continue;
            }
            $label = !empty($field['title']) ? self::plain($field['title']) : $id;
            $lines[] = $label . ': ' . $value;
        }
        return implode("\n", $lines);
    }
}

/**
 * SMS Action for Elementor Forms
 */
class SMSTunnel_Elementor_SMS_Action extends \ElementorPro\Modules\Forms\Classes\Action_Base {

    /**
     * Get action name
     */
    public function get_name(): string {
        return 'smstunnel_sms';
    }

    /**
     * Get action label
     */
    public function get_label(): string {
        return esc_html__('SMSTunnel SMS', 'smstunnel-notifications-for-elementor-forms');
    }

    /**
     * Register action controls (settings)
     *
     * @param \Elementor\Widget_Base $widget Form widget.
     */
    public function register_settings_section($widget): void {
        $widget->start_controls_section(
            'section_smstunnel_sms',
            array(
                'label'     => esc_html__('SMSTunnel SMS', 'smstunnel-notifications-for-elementor-forms'),
                'condition' => array(
                    'submit_actions' => $this->get_name(),
                ),
            )
        );

        $widget->add_control(
            'smstunnel_sms_recipient',
            array(
                'label'       => esc_html__('Recipient Phone Number(s)', 'smstunnel-notifications-for-elementor-forms'),
                'type'        => \Elementor\Controls_Manager::TEXT,
                'placeholder' => '+40712345678',
                'description' => esc_html__('Enter phone number(s) in international format, starting with + or 00 and the country code; other numbers are skipped. Separate multiple numbers with commas. Use [field id="phone"] to get value from form field.', 'smstunnel-notifications-for-elementor-forms'),
                'label_block' => true,
            )
        );

        $widget->add_control(
            'smstunnel_sms_body',
            array(
                'label'       => esc_html__('Message Body', 'smstunnel-notifications-for-elementor-forms'),
                'type'        => \Elementor\Controls_Manager::TEXTAREA,
                'default'     => __("New form submission:\n[all-fields]", 'smstunnel-notifications-for-elementor-forms'),
                'description' => esc_html__('Use [field id="field_id"] to include form data. Use [all-fields] for all fields. Maximum 1600 characters.', 'smstunnel-notifications-for-elementor-forms'),
                'rows'        => 6,
            )
        );

        $widget->add_control(
            'smstunnel_sms_shortcodes_help',
            array(
                'type'            => \Elementor\Controls_Manager::RAW_HTML,
                'raw'             => '<strong>' . esc_html__('Available shortcodes:', 'smstunnel-notifications-for-elementor-forms') . '</strong><br>'
                    . '<code>[field id="field_id"]</code> - ' . esc_html__('Field value', 'smstunnel-notifications-for-elementor-forms') . '<br>'
                    . '<code>[all-fields]</code> - ' . esc_html__('All submitted fields', 'smstunnel-notifications-for-elementor-forms'),
                'content_classes' => 'elementor-descriptor',
            )
        );

        $widget->add_control(
            'smstunnel_sms_app_note',
            array(
                'type'            => \Elementor\Controls_Manager::RAW_HTML,
                'raw'             => SMSTunnel_Elementor_Forms::app_note(),
                'content_classes' => 'elementor-descriptor',
            )
        );

        $widget->end_controls_section();
    }

    /**
     * Run action on form submission
     *
     * @param \ElementorPro\Modules\Forms\Classes\Form_Record  $record       Submission.
     * @param \ElementorPro\Modules\Forms\Classes\Ajax_Handler $ajax_handler Form handler.
     */
    public function run($record, $ajax_handler): void {
        // Check if SMSTunnel is available
        if (!function_exists('smstunnel_send_sms')) {
            return;
        }

        $settings = $record->get('form_settings');

        $recipient = isset($settings['smstunnel_sms_recipient']) ? (string) $settings['smstunnel_sms_recipient'] : '';
        $body = isset($settings['smstunnel_sms_body']) ? (string) $settings['smstunnel_sms_body'] : '';

        // Check if we have recipient and body
        if (trim($recipient) === '' || trim($body) === '') {
            return;
        }

        $fields = SMSTunnel_Elementor_Texts::fields($record);

        // The list is split at the commas before the form values go in, so a form field gives one number
        // even when a visitor types several.
        $numbers = array();
        foreach (explode(',', $recipient) as $part) {
            $number = SMSTunnel_Elementor_Texts::recipient(SMSTunnel_Elementor_Texts::fill($part, $fields));
            // Skip invalid, premium-rate and national numbers, and text each number once.
            if ($number !== '' && !in_array($number, $numbers, true)) {
                $numbers[] = $number;
            }
        }

        $message = SMSTunnel_Elementor_Texts::message($body, $fields);
        if (!$numbers || $message === '') {
            return;
        }

        SMSTunnel_Elementor_Texts::send($numbers, $message, 'elementor-forms');
    }

    /**
     * On export
     *
     * Elementor Pro passes the whole form widget, with its settings under 'settings'.
     *
     * @param array $element Exported element.
     * @return array
     */
    public function on_export($element): array {
        $element = is_array($element) ? $element : array();
        foreach (array('smstunnel_sms_recipient', 'smstunnel_sms_body') as $control) {
            unset($element['settings'][$control], $element[$control]);
        }
        return $element;
    }
}

/**
 * SMS (2) Autoresponder Action for Elementor Forms
 */
class SMSTunnel_Elementor_SMS_2_Action extends \ElementorPro\Modules\Forms\Classes\Action_Base {

    /**
     * Get action name
     */
    public function get_name(): string {
        return 'smstunnel_sms_2';
    }

    /**
     * Get action label
     */
    public function get_label(): string {
        return esc_html__('SMSTunnel SMS (2) Autoresponder', 'smstunnel-notifications-for-elementor-forms');
    }

    /**
     * Register action controls (settings)
     *
     * @param \Elementor\Widget_Base $widget Form widget.
     */
    public function register_settings_section($widget): void {
        $widget->start_controls_section(
            'section_smstunnel_sms_2',
            array(
                'label'     => esc_html__('SMSTunnel SMS (2) Autoresponder', 'smstunnel-notifications-for-elementor-forms'),
                'condition' => array(
                    'submit_actions' => $this->get_name(),
                ),
            )
        );

        $widget->add_control(
            'smstunnel_sms_2_description',
            array(
                'type'            => \Elementor\Controls_Manager::RAW_HTML,
                'raw'             => '<p>' . esc_html__('SMS (2) is used to send a confirmation message to the form submitter.', 'smstunnel-notifications-for-elementor-forms') . '</p>',
                'content_classes' => 'elementor-descriptor',
            )
        );

        $widget->add_control(
            'smstunnel_sms_2_recipient',
            array(
                'label'       => esc_html__('Recipient Phone Number', 'smstunnel-notifications-for-elementor-forms'),
                'type'        => \Elementor\Controls_Manager::TEXT,
                'placeholder' => '[field id="phone"]',
                'description' => esc_html__('Use [field id="phone"] to get the phone number from a form field. Only numbers that start with + or 00 and the country code get a text, so ask for that format in the phone field (for example +40712345678).', 'smstunnel-notifications-for-elementor-forms'),
                'label_block' => true,
            )
        );

        $widget->add_control(
            'smstunnel_sms_2_body',
            array(
                'label'       => esc_html__('Confirmation Message', 'smstunnel-notifications-for-elementor-forms'),
                'type'        => \Elementor\Controls_Manager::TEXTAREA,
                'default'     => __("Thank you for contacting us!\nWe have received your message and will get back to you soon.", 'smstunnel-notifications-for-elementor-forms'),
                'description' => esc_html__('Confirmation message sent to the form submitter. Maximum 1600 characters.', 'smstunnel-notifications-for-elementor-forms'),
                'rows'        => 5,
            )
        );

        $widget->add_control(
            'smstunnel_sms_2_app_note',
            array(
                'type'            => \Elementor\Controls_Manager::RAW_HTML,
                'raw'             => SMSTunnel_Elementor_Forms::app_note(),
                'content_classes' => 'elementor-descriptor',
            )
        );

        $widget->end_controls_section();
    }

    /**
     * Run action on form submission
     *
     * @param \ElementorPro\Modules\Forms\Classes\Form_Record  $record       Submission.
     * @param \ElementorPro\Modules\Forms\Classes\Ajax_Handler $ajax_handler Form handler.
     */
    public function run($record, $ajax_handler): void {
        // Check if SMSTunnel is available
        if (!function_exists('smstunnel_send_sms')) {
            return;
        }

        $settings = $record->get('form_settings');

        $recipient = isset($settings['smstunnel_sms_2_recipient']) ? (string) $settings['smstunnel_sms_2_recipient'] : '';
        $body = isset($settings['smstunnel_sms_2_body']) ? (string) $settings['smstunnel_sms_2_body'] : '';

        // Check if we have recipient and body
        if (trim($recipient) === '' || trim($body) === '') {
            return;
        }

        $fields = SMSTunnel_Elementor_Texts::fields($record);

        // One number, typed by the visitor: with its country code, valid, and not premium-rate.
        $number = SMSTunnel_Elementor_Texts::recipient(SMSTunnel_Elementor_Texts::fill($recipient, $fields));
        if ($number === '') {
            return;
        }

        $message = SMSTunnel_Elementor_Texts::message($body, $fields);
        if ($message === '') {
            return;
        }

        SMSTunnel_Elementor_Texts::send(array($number), $message, 'elementor-forms-autoresponder');
    }

    /**
     * On export
     *
     * Elementor Pro passes the whole form widget, with its settings under 'settings'.
     *
     * @param array $element Exported element.
     * @return array
     */
    public function on_export($element): array {
        $element = is_array($element) ? $element : array();
        foreach (array('smstunnel_sms_2_recipient', 'smstunnel_sms_2_body') as $control) {
            unset($element['settings'][$control], $element[$control]);
        }
        return $element;
    }
}

if (!function_exists('smstunnel_satellite_validate_recipient')) {
    /**
     * Validate / normalize a recipient phone number from a public form field.
     *
     * Shared by the SMSTunnel add-ons (the first one loaded defines it). The number must name its country,
     * with "+" or "00" and the country code; one that does not is skipped, never given a "+". Then the core
     * SMSTunnel checks apply (E.164, premium-rate), or a minimal inline E.164 check without the core plugin.
     *
     * @param string $phone Raw phone value.
     * @return string Valid E.164 number, or '' if invalid / disallowed.
     */
    function smstunnel_satellite_validate_recipient($phone) {
        $phone = SMSTunnel_Elementor_Texts::international_number(is_string($phone) ? trim($phone) : $phone);
        if ($phone === '') {
            return '';
        }

        if (function_exists('smstunnel_sanitize_recipient')) {
            return smstunnel_sanitize_recipient($phone);
        }

        if (function_exists('smstunnel_validate_e164')) {
            if (!smstunnel_validate_e164($phone)) {
                return '';
            }
        } elseif (!preg_match('/^\+[1-9]\d{6,14}$/', $phone)) {
            return '';
        }

        if (function_exists('smstunnel_is_premium_number') && smstunnel_is_premium_number($phone)) {
            return '';
        }

        return $phone;
    }
}
