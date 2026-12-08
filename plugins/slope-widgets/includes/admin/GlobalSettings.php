<?php
declare(strict_types=1);

namespace SlopeWidgets\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use SlopeWidgets\Settings\GlobalSettingsProvider;
use SlopeWidgets\Validation\InputSanitizer;
use SlopeWidgets\Validation\Rules\Uuid;
use SlopeWidgets\Validation\Validator;

class GlobalSettings
{
    public function __construct()
    {
        add_action('admin_menu', [$this, 'addSettingsPage']);
        add_action('admin_init', [$this, 'registerOptions']);
    }

    public function addSettingsPage()
    {
        $slug = 'slope-widgets/slope-widgets.php';

        // According to WordPress this comment in the codex the best way to add a menu icon is to use a base64 encoded
        // SVG image: https://developer.wordpress.org/reference/functions/add_menu_page/#comment-5845
        $svg = file_get_contents(SLOPE_WIDGETS_PATH . '/images/icon.svg');

        add_menu_page(
            esc_html__('Impostazioni di Slope Widgets', 'slope-widgets'),
            'Slope Widgets',
            'slope_settings',
            $slug,
            [$this, 'renderSettingsPage'],
            'data:image/svg+xml;base64,'.base64_encode($svg)
        );

        add_submenu_page(
            $slug,
            'Settings',
            'Settings',
            'manage_options',
            'slope_settings',
            [$this, 'renderSettingsPage']
        );
    }

    function registerOptions()
    {
        register_setting('slope_global_settings', 'slope_global_settings', [$this, 'validateOptions']);
        add_settings_section(
            'settings_section',
            '',
            [$this, 'getSlopeSettingForm'],
            'slope_settings_page'
        );
    }

    function getSlopeSettingForm()
    {
        slope_include_file(SLOPE_WIDGETS_PATH . 'includes/pages/global-settings/partials/form.php');
    }

    public function renderSettingsPage()
    {
        slope_include_file(SLOPE_WIDGETS_PATH . 'includes/pages/global-settings/index.php');
    }

    /**
     * @param mixed[] $input The input data to validate.
     * @return mixed[] The validated data.
     */
    public function validateOptions(array $input): array
    {
        $validator = new Validator();

        $validator->addRules(
            'uuid',
            [new Uuid()],
            __('L\'ID Struttura non è valido.', 'slope-widgets'),
            // Reuse the existing establishment ID as the default value (if any)
            GlobalSettingsProvider::getEstablishmentId()
        );

        $validatedData = $validator->validate($input);

        // WARNING: Only validated data will be saved. Fields not included in the validation or failing validation will
        // be omitted. As `book_target` is a checkbox it is not present in the input if it is not checked. So we need to
        // set it to false if it is not present in the input.
        $validatedData['book_target'] = InputSanitizer::normalizeCheckbox($input, 'book_target');

        if ($validator->hasErrors()) {
            foreach ($validator->getErrors() as $field => $errorMessage) {
                add_settings_error(
                    'slope_promo',
                    $field,
                    $errorMessage,
                    'error'
                );
            }
        }

        return $validatedData;
    }
}
