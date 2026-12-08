<?php

namespace SlopeWidgets\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use SlopeWidgets\Helpers\LanguageResolver;
use SlopeWidgets\Settings\GlobalSettingsProvider;
use SlopeWidgets\Settings\ReservationsSettingsProvider;
use SlopeWidgets\Validation\InputSanitizer;
use SlopeWidgets\Validation\Rules\GreaterThanOrEqual;
use SlopeWidgets\Validation\Rules\HexColor;
use SlopeWidgets\Validation\Rules\LessThanOrEqual;
use SlopeWidgets\Validation\Validator;

class Reservations
{
    const RESERVATIONS_SHORTCODE = 'slope-reservations';

    public function __construct()
    {
        add_action('admin_menu', [$this, 'registerPageOnAdminMenu']);
        add_action('admin_init', [$this, 'registerOptions']);

        add_shortcode(self::RESERVATIONS_SHORTCODE, [$this, 'getShortcodeContent']);
    }

    public function registerPageOnAdminMenu()
    {
        $slug = 'slope-widgets/slope-widgets.php';
        add_submenu_page(
            $slug,
            'Reservations',
            'Reservations',
            'manage_options',
            'slope_reservations',
            [$this, 'renderPage']
        );
    }

    public function renderPage()
    {
        slope_include_file(SLOPE_WIDGETS_PATH . 'includes/pages/reservations/index.php');
    }

    public function registerOptions()
    {
        // Slope reservations
        // NOTE: The key 'slope_options' is used to store settings about the reservations widget
        register_setting('slope_options', 'slope_options', [$this, 'validateOptions']);
        add_settings_section('reservations_section', '', [$this, 'getSlopeReservationsSettingForm'], 'slope_reservations_page');
    }

    public function getSlopeReservationsSettingForm()
    {
        slope_include_file(SLOPE_WIDGETS_PATH . 'includes/pages/reservations/partials/form.php');
    }

    /**
     * Returns the content displayed by the shortcode
     *
     * @param mixed[]|string $atts The shortcode attributes
     */
    public function getShortcodeContent($atts): string
    {
        $languageResolver = new LanguageResolver();
        // Verify if the option to open the booking engine in a new tab is marked and sets the 'target' in the variable '$book_target'.
        // By default booking engine opens up in the same tab.
        $bookTarget = GlobalSettingsProvider::shouldOpenLinksOnANewTab() ? '_blank' : '_self';

        // Try to get the language from the shortcode attribute
        $shortcodeAttributes = shortcode_atts(
            [
                'lang' => null,
            ],
            // TODO: $atts should always be an array, but when no attributes are passed it can be a string.
            //  This has been fixed in later versions of WordPress (>=6.5), so we can remove this check in the future
            //  and enforce $atts type to be always an array.
            //  see: https://core.trac.wordpress.org/changeset/57597
            is_array($atts) ? $atts : []
        );

        $lang = $languageResolver->resolveLanguage($shortcodeAttributes['lang']);

        // Strings mapping for languages
        switch ($lang) {
            case 'en':
            default: // In case of unsupported language, fall back to English
                $translatedMessages = [
                    'adults' => 'Adults',
                    'check-in' => 'Check-In',
                    'check-out' => 'Check-Out',
                    'children' => 'Children',
                    'guests' => 'Guests',
                    'lang_code' => 'en',
                    'lodging' => 'Lodging',
                    'lodgings' => 'Lodgings',
                    'save' => 'Save',
                    'cancel' => 'Cancel',
                    'years' => 'years',
                ];
                $translatedMessages['button_value'] = ReservationsSettingsProvider::getCallToActionButtonEnglishLabel();
                break;
            case 'fr':
                $translatedMessages = [
                    'adults' => 'Adulte',
                    'check-in' => 'Arrivée',
                    'check-out' => 'Départ',
                    'children' => 'Enfants',
                    'guests' => 'Client',
                    'lang_code' => 'fr',
                    'lodging' => 'Hébergement',
                    'lodgings' => 'Hébergements',
                    'save' => 'Sauver',
                    'cancel' => 'Annuler',
                    'years' => 'âge',
                ];
                $translatedMessages['button_value'] = ReservationsSettingsProvider::getCallToActionButtonFrenchLabel();
                break;
            case 'de':
                $translatedMessages = [
                    'adults' => 'Erwachsene',
                    'check-in' => 'Ankunft',
                    'check-out' => 'Abreise',
                    'children' => 'Kinder',
                    'guests' => 'Gäste',
                    'lang_code' => 'de',
                    'lodging' => 'Unterkunft',
                    'lodgings' => 'Unterkünfte',
                    'save' => 'Speichern',
                    'cancel' => 'Stornieren',
                    'years' => 'alter',
                ];
                $translatedMessages['button_value'] = ReservationsSettingsProvider::getCallToActionButtonGermanLabel();
                break;
            case 'it':
                $translatedMessages = [
                    'adults' => 'Adulti',
                    'check-in' => 'Check-In',
                    'check-out' => 'Check-Out',
                    'children' => 'Bambini',
                    'guests' => 'Ospiti',
                    'lang_code' => 'it',
                    'lodging' => 'Alloggio',
                    'lodgings' => 'Alloggi',
                    'save' => 'Salva',
                    'cancel' => 'Annulla',
                    'years' => 'anni',
                ];
                $translatedMessages['button_value'] = ReservationsSettingsProvider::getCallToActionButtonItalianLabel();
                break;
        }

        $mainColor = ReservationsSettingsProvider::getBackgroundColor();
        $fontColor = ReservationsSettingsProvider::getTextColor();
        $childrenMinAge = ReservationsSettingsProvider::getMinimumAgeForChildren();
        $childrenMaxAge = ReservationsSettingsProvider::getMaximumAgeForChildren();
        $childrenPickerDisplayed = ReservationsSettingsProvider::isChildrenPickerDisplayed();
        $minDays = ReservationsSettingsProvider::getMinimumSuggestedStay();
        $widgetLayoutType = ReservationsSettingsProvider::isMobileLayoutForced() ? 'slp-force-mobile-layout' : 'slp-responsive-layout';

        $bookingEngineActionURL = sprintf(
            "%s/widgets/wordpress/search/%s?/%s",
            SLOPE_BOOKING_ENGINE_BASE_URL,
            esc_attr(GlobalSettingsProvider::getEstablishmentId()),
            $lang
        );

        ob_start();
        ?>

        <style>
            .slope-block {
                background-color: <?php echo esc_attr($mainColor) ?>;
                color: <?php echo esc_attr($fontColor) ?>;
            }

            .slope-block input[type="text"] {
                color: <?php echo esc_attr($fontColor) ?>;
            }

            .slope-stepper-container {
                color: <?php echo esc_attr($fontColor) ?>;
                background-color: <?php echo esc_attr($mainColor) ?>;
            }

            .slope-stepper-value {
                color: <?php echo esc_attr($fontColor) ?> !important;
            }

            .slope-stepper-container .slope-increment-button,
            .slope-stepper-container .slope-decrement-button {
                color: <?php echo esc_attr($fontColor) ?> !important;
                border: 2px solid <?php echo esc_attr($fontColor) ?> !important;
            }

            .slope-guests-buttons-container[data-container="stepper-container-buttons"] {
                background: <?php echo esc_attr($mainColor) ?>!important;
            }

            .slope-save-guests {
                background-color: <?php echo esc_attr($fontColor) ?> !important;
                border: 1px solid <?php echo esc_attr($fontColor) ?>;
                color: <?php echo esc_attr($mainColor) ?>;
            }

            .slope-cancel-guests {
                background: <?php echo esc_attr($mainColor) ?>  !important;
                border: 1px solid <?php echo esc_attr($fontColor) ?>;
                color: <?php echo esc_attr($fontColor) ?>;
            }

            .slope-flatpickr-calendar.flatpickr-calendar {
                background-color: <?php echo esc_attr($mainColor) ?>;
            }

            .slope-flatpickr-calendar .flatpickr-day.inRange {
                color: <?php echo esc_attr($fontColor) ?>;
            }

            .slope-flatpickr-calendar .flatpickr-current-month,
            .slope-flatpickr-calendar span.flatpickr-weekday,
            .slope-flatpickr-calendar .flatpickr-day {
                color: <?php echo esc_attr($fontColor) ?>;
            }

            .slope-flatpickr-calendar .flatpickr-day.selected,
            .slope-flatpickr-calendar .flatpickr-day.startRange:focus,
            .slope-flatpickr-calendar .flatpickr-day.endRange:focus,
            .slope-flatpickr-calendar .flatpickr-day.selected:hover,
            .slope-flatpickr-calendar .flatpickr-day.endRange:hover,
            .slope-flatpickr-calendar .flatpickr-day.startRange:hover {
                background: <?php echo esc_attr($fontColor) ?>;
                border-color: <?php echo esc_attr($fontColor) ?>;
                color: <?php echo esc_attr($mainColor) ?>;
            }

            .slope-flatpickr-calendar .flatpickr-day.flatpickr-disabled:hover {
                color: <?php echo esc_attr($fontColor) ?>;
            }

            .slope-flatpickr-calendar .flatpickr-day.selected,
            .slope-flatpickr-calendar .flatpickr-day.startRange,
            .slope-flatpickr-calendar .flatpickr-day.endRange,
            .slope-flatpickr-calendar .flatpickr-day.selected.inRange,
            .slope-flatpickr-calendar .flatpickr-day.startRange.inRange,
            .slope-flatpickr-calendar .flatpickr-day.endRange.inRange,
            .slope-flatpickr-calendar .flatpickr-day.selected:focus,
            .slope-flatpickr-calendar .flatpickr-day.startRange:focus,
            .slope-flatpickr-calendar .flatpickr-day.endRange:focus,
            .slope-flatpickr-calendar .flatpickr-day.selected:hover,
            .slope-flatpickr-calendar .flatpickr-day.startRange:hover,
            .slope-flatpickr-calendar .flatpickr-day.endRange:hover,
            .slope-flatpickr-calendar .flatpickr-day.selected.prevMonthDay,
            .slope-flatpickr-calendar .flatpickr-day.startRange.prevMonthDay,
            .slope-flatpickr-calendar .flatpickr-day.endRange.prevMonthDay,
            .slope-flatpickr-calendar .flatpickr-day.selected.nextMonthDay,
            .slope-flatpickr-calendar .flatpickr-day.startRange.nextMonthDay,
            .slope-flatpickr-calendar .flatpickr-day.endRange.nextMonthDay {
                background: <?php echo esc_attr($fontColor) ?>;
                color: <?php echo esc_attr($mainColor) ?>;
                border-color: <?php echo esc_attr($fontColor) ?>;
            }

            .slope-flatpickr-calendar .flatpickr-day.selected.startRange + .endRange:not(:nth-child(7n+1)),
            .slope-flatpickr-calendar .flatpickr-day.startRange.startRange + .endRange:not(:nth-child(7n+1)),
            .slope-flatpickr-calendar .flatpickr-day.endRange.startRange + .endRange:not(:nth-child(7n+1)) {
                box-shadow: -10px 0 0 <?php echo esc_attr($fontColor) ?>;
            }

            .slope-flatpickr-calendar .flatpickr-day.today {
                border-color: <?php echo esc_attr($fontColor) ?>;
            }

            .slope-flatpickr-calendar .flatpickr-months .flatpickr-prev-month svg,
            .slope-flatpickr-calendar .flatpickr-months .flatpickr-next-month svg,
            .slope-flatpickr-calendar .flatpickr-months .flatpickr-prev-month:hover svg,
            .slope-flatpickr-calendar .flatpickr-months .flatpickr-next-month:hover svg,
            .slope-flatpickr-calendar .slope-reservation-dates .slope-reservation-icon-container svg {
                fill: <?php echo esc_attr($fontColor) ?> !important;
                color: <?php echo esc_attr($fontColor) ?> !important;
            }
        </style>

        <div id="slope-widgets-config" data-language="<?php echo esc_attr($shortcodeAttributes['lang']) ?>" data-min-days="<?php echo esc_attr($minDays) ?>"></div>
        <div class="slope-widgets-container" data-widget-count>
        <form action="<?php echo esc_url($bookingEngineActionURL) ?>" method="POST">
            <div class="<?php echo esc_attr($widgetLayoutType); ?> slope-block">
                <div class="slope-reservation-dates slope-width-100" data-min-days="<?php echo esc_attr($minDays) ?>">
                    <div class="slope-reservation-section-container slope-highlight" data-lang="<?php echo esc_attr($translatedMessages['lang_code']); ?>">
                        <div class="slope-check-in-wrapper">
                            <span class="slope-check-in-label"><?php echo esc_html($translatedMessages['check-in']); ?></span>
                            <span class="slope-check-in-date"></span>
                            <input class="slope-check-in-input" name="reservation[stay][arrival]">
                        </div>
                    </div>
                    <div class="slope-reservation-icon-container">
                        <svg style="width: 30px; height: 30px;" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 17 17"><g></g><path d="M13.207 8.472l-7.854 7.854-0.707-0.707 7.146-7.146-7.146-7.148 0.707-0.707 7.854 7.854z"></path></svg>
                    </div>
                    <div class="slope-reservation-section-container slope-justify-flex-end slope-highlight" data-lang="<?php echo esc_attr($translatedMessages['lang_code']); ?>">
                        <div class="slope-check-out-wrapper slope-justify-flex-end">
                            <span class="slope-check-out-label"><?php echo esc_html($translatedMessages['check-out']); ?></span>
                            <span class="slope-check-out-date"></span>
                            <input class="slope-check-out-input" name="reservation[stay][departure]">
                        </div>
                    </div>
                </div>
                <div class="slope-vertical-divider"></div>
                <div class="slope-horizontal-separator slope-width-100"></div>
                <div class="slope-guests-and-button-container slope-width-100">
                    <div class="slope-reservation-section-container slope-highlight" data-lang="<?php echo esc_attr($translatedMessages['lang_code']); ?>">
                        <div class="slope-guests-wrapper">
                            <input class="slope-stepper-value" type="hidden" data-input="adults" value="2">
                            <input class="slope-stepper-value" type="hidden" data-input="children" value="<?php echo esc_attr($childrenMaxAge) ?>">
                            <div class="slope-rooms-count-container">
                                <span class="slope-rooms-label"><?php echo esc_html($translatedMessages['lodgings']); ?></span>
                                <span class="slope-rooms-count" data-sync-value="rooms"></span>
                            </div>
                            <div class="slope-guests-count-container">
                                <span class="slope-guests-label"><?php echo esc_html($translatedMessages['guests']); ?></span>
                                <span class="slope-adults-count" data-sync-value="adults"></span>
                                <span class="slope-guests-adults"><?php echo esc_html($translatedMessages['adults']); ?></span>

                                <?php if (ReservationsSettingsProvider::isChildrenPickerDisplayed()): ?>
                                    <span style="font-size: 16px"> - </span><span class="slope-children-count" data-sync-value="children"></span>
                                    <span class="slope-guests-children"><?php echo esc_html($translatedMessages['children']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="slope-stepper-container">
                            <div class="slope-rooms-stepper-container" data-container="room">
                                <span class="slope-rooms-label"><?php echo esc_html($translatedMessages['lodgings']); ?></span>
                                <div class="slope-rooms-stepper">
                                    <div class="slope-decrement-button" data-decrement="rooms"><span>-</span></div>
                                    <input class="slope-stepper-value" readonly type="text" data-sync-trigger="rooms" value="1" min="1" max="99">
                                    <div class="slope-increment-button" data-increment="rooms"><span>+</span></div>
                                </div>
                            </div>
                            <div class="slope-room-container" data-container="guests">
                                <div class="slope-horizontal-separator slope-width-100"></div>
                                <label class="slope-room-label" data-label="room"><?php echo esc_html($translatedMessages['lodging']); ?> 1</label>
                                <div class="slope-guests-count-row slope-padding-top">
                                    <span class="slope-adults-label"><?php echo esc_html($translatedMessages['adults']); ?></span>
                                    <div class="slope-guests-stepper">
                                        <div class="slope-decrement-button" data-decrement="adults"><span>-</span></div>
                                        <input class="slope-stepper-value" readonly type="text" data-sync-trigger="adults" value="2" min="1" max="99">
                                        <div class="slope-increment-button" data-increment="adults"><span>+</span></div>
                                    </div>
                                </div>
                                <div class="slope-guests-count-row" <?php if (!$childrenPickerDisplayed): ?>hidden<?php endif; ?>>
                                    <div><span class="slope-children-label"><?php echo esc_html($translatedMessages['children']); ?></span><span class="slope-children-age"> (<?php echo esc_attr($childrenMinAge) ?> - <?php echo esc_attr($childrenMaxAge) ?> <?php echo esc_html($translatedMessages['years']); ?>)</span></div>
                                    <div class="slope-guests-stepper">
                                        <div class="slope-decrement-button" data-decrement="children"><span>-</span></div>
                                        <input class="slope-stepper-value" readonly type="text" data-sync-trigger="children" value="0" min="0" max="99">
                                        <div class="slope-increment-button" data-increment="children"><span>+</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="slope-horizontal-separator slope-width-100" data-separator="buttons"></div>
                            <div class="slope-guests-buttons-container" data-container="stepper-container-buttons">
                                <button type="button" class="slope-cancel-guests"><?php echo esc_html($translatedMessages['cancel']); ?></button>
                                <button type="button" class="slope-save-guests"><?php echo esc_html($translatedMessages['save']); ?></button>
                            </div>
                        </div>
                    </div>
                    <div class="slope-reservation-section-container slope-submit-section slope-width-100">
                        <input class="slope-reservation-submit slope-width-100"
                               type="submit"
                               formtarget="<?php echo esc_attr($bookTarget) ?>"
                           value="<?php echo esc_attr($translatedMessages['button_value']); ?>"
                           style="background:<?php echo esc_attr($fontColor) ?>; color:<?php echo esc_attr($mainColor) ?>;<?php if (ReservationsSettingsProvider::isCallToActionButtonLabelUsingBold()): ?>font-weight:800;<?php endif; ?>"
                        >
                    </div>
                </div>
            </div>
        </form>
        </div>
        <?php

        return ob_get_clean();
    }

    /**
     * @param mixed[] $input The input data to validate.
     * @return mixed[] The validated data.
     */
    function validateOptions(array $input): array
    {
        $validator = new Validator();

        // NOTE: At the moment we are using a generic error message for all the fields, but in the future we might want
        // to customize it for each field.
        $genericErrorMessage = __(
            'Una delle proprietà non è valida, controllare i valori e riprovare',
            'slope-widgets'
        );

        // "Style" validation rules
        $validator->addRules(
            'main_color',
            [new HexColor()],
            $genericErrorMessage,
            ReservationsSettingsProvider::getBackgroundColor()
        )->addRules(
            'text_color',
            [new HexColor()],
            $genericErrorMessage,
            ReservationsSettingsProvider::getTextColor()
        );

        // "Filters" validation rules
        $validator->addRules(
            'children_age_max',
            [new GreaterThanOrEqual(intval($input['children_age_min']) ?? ReservationsSettingsProvider::getMinimumAgeForChildren())],
            $genericErrorMessage,
            ReservationsSettingsProvider::DEFAULT_MAXIMUM_AGE_FOR_CHILDREN
        )->addRules(
            'children_age_min',
            [new LessThanOrEqual(intval($input['children_age_max']) ?? ReservationsSettingsProvider::getMaximumAgeForChildren())],
            $genericErrorMessage,
            ReservationsSettingsProvider::DEFAULT_MINIMUM_AGE_FOR_CHILDREN
        )->addRules(
            'min_days',
            [new GreaterThanOrEqual(0)],
            $genericErrorMessage,
            ReservationsSettingsProvider::DEFAULT_MINIMUM_SUGGESTED_STAY
        );

        $validatedData = $validator->validate($input);

        // WARNING: Only validated data will be saved. Fields not included in the validation or failing validation will
        // be omitted.
        // As these fields do not have specific validation rules, we need to sanitize them manually and add them to the
        // validated data.
        $validatedData['button_value'] = InputSanitizer::sanitizeText($input, 'button_value');
        $validatedData['button_value_en'] = InputSanitizer::sanitizeText($input, 'button_value_en');
        $validatedData['button_value_fr'] = InputSanitizer::sanitizeText($input, 'button_value_fr');
        $validatedData['button_value_de'] = InputSanitizer::sanitizeText($input, 'button_value_de');
        $validatedData['show_children'] = InputSanitizer::normalizeCheckbox($input, 'show_children');
        $validatedData['force_mobile_layout'] = InputSanitizer::normalizeCheckbox($input, 'force_mobile_layout');
        $validatedData['select_font_weight'] = InputSanitizer::normalizeCheckbox($input, 'select_font_weight');

        if ($validator->hasErrors()) {
            foreach ($validator->getErrors() as $field => $errorMessage) {
                add_settings_error(
                    'slope_promo',
                    $field,
                    $errorMessage,
                    'error'
                );
                // NOTE: As we are using the same error message for all the fields, we can break the loop after the
                // first error.
                break;
            }
        }

        return $validatedData;
    }
}
