<?php

namespace SlopeWidgets\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use SlopeWidgets\Enums\CardLayout;
use SlopeWidgets\Enums\FontWeight;
use SlopeWidgets\Enums\TextAlignment;
use SlopeWidgets\Helpers\LanguageResolver;
use SlopeWidgets\Settings\GlobalSettingsProvider;
use SlopeWidgets\Settings\PromotionsSettingsProvider;
use SlopeWidgets\Validation\Rules\HexColor;
use SlopeWidgets\Validation\Rules\InArray;
use SlopeWidgets\Validation\Rules\Range;
use SlopeWidgets\Validation\Validator;
use SlopeWidgets\Validation\InputSanitizer;

class Promotions
{
    // This is the name of the AJAX action that will be used to fetch promotions. It is also used as the nonce name for
    // security reasons.
    const AJAX_ACTION_NAME = 'slp_fetch_promotions';
    const PROMOTIONS_SHORTCODE = 'slope-promo';

    /** @var LanguageResolver $languageResolver */
    private $languageResolver;

    public function __construct()
    {
        add_action('admin_menu', [$this, 'registerPageOnAdminMenu']);
        add_action('admin_init', [$this, 'registerOptions']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);

        add_shortcode(self::PROMOTIONS_SHORTCODE, [$this, 'slope_promotions_shortcode']);

        // AJAX action for fetching promotions must be registered for both logged-in and non-logged-in users
        add_action('wp_ajax_nopriv_' . self::AJAX_ACTION_NAME, [$this, 'fetchPromotions']);
        add_action('wp_ajax_' . self::AJAX_ACTION_NAME, [$this, 'fetchPromotions']);

        $this->languageResolver = new LanguageResolver();
    }

    public function enqueueAssets()
    {
        $this->buildCustomStyle();
        $this->buildCustomLayout();

        // Pass the ajax URL and nonce to the script
        wp_localize_script(
            'slope_js',
            'slpWidgetObj',
            [
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce(self::AJAX_ACTION_NAME),
            ]
        );

        wp_enqueue_script(
            'slope_promo',
            plugins_url('slope-widgets/js/slope-promotions.js', SLOPE_WIDGETS_PATH),
            [],
            SLOPE_WIDGETS_CACHE_BUST_VERSION,
            true
        );
    }

    public function registerPageOnAdminMenu()
    {
        $slug = 'slope-widgets/slope-widgets.php';
        add_submenu_page(
            $slug,
            'Promotions',
            'Promotions',
            'manage_options',
            'slope_promo',
            [$this, 'renderSettingsPage']
        );
    }

    public function renderSettingsPage()
    {
        slope_include_file(SLOPE_WIDGETS_PATH . 'includes/pages/promotions/index.php');
    }

    public function fetchPromotions()
    {
        // Ensure the request is valid
        check_ajax_referer(self::AJAX_ACTION_NAME);

        $establishmentId = GlobalSettingsProvider::getEstablishmentId();

        if ($establishmentId === null || $establishmentId === '') {
            wp_send_json_error(['error' => __('Id Struttura non impostato', 'slope-widgets')]);
            return;
        }

        $languageFromRequest = isset($_POST['language'])
            ? sanitize_text_field(wp_unslash($_POST['language']))
            : null;
        $language = $this->languageResolver->resolveLanguage($languageFromRequest);

        $cache_key = sprintf(
            'slope_promotions_data_%s_%s',
            $establishmentId,
            $language
        );
        $cached_data = get_transient($cache_key);

        if ($cached_data) {
            wp_send_json_success($cached_data);
        }

        $slope_url = sprintf(
            "%s/widgets/promotions/json/v1/%s?language=%s",
            SLOPE_BOOKING_ENGINE_BASE_URL,
            $establishmentId,
            $language
        );

        $response = wp_remote_get(esc_url_raw($slope_url));

        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            $error_message = 'Si è verificato un errore durante il recupero delle promozioni. Riprovare più tardi.';

            wp_send_json_error(['error' => $error_message]);
            return;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        // NOTE: If response is empty, we return an empty array
        if ($data === null) {
            $data = [];
        }

        $html = getHtmlFragmentForFrontEnd($data, $language);

        $promotions = [
            'html' => $html,
        ];

        // NOTE: An expiration time of 0 means the cache will not expire!
        if (SLOPE_PROMOTIONS_CACHE_EXPIRATION_SECONDS !== 0) {
            set_transient($cache_key, $promotions, SLOPE_PROMOTIONS_CACHE_EXPIRATION_SECONDS);
        }
        wp_send_json_success($promotions);
    }

    /**
     * Returns the content displayed by the shortcode
     *
     * @param mixed[]|string $atts The shortcode attributes
     */
    function slope_promotions_shortcode($atts): string
    {
        $uuid = GlobalSettingsProvider::getEstablishmentId();
        $bookTarget = GlobalSettingsProvider::shouldOpenLinksOnANewTab() ? ' data-open-new-tab="true"' : '';
        // Try to get the language from the shortcode attribute
        $shortcodeAttributes = shortcode_atts(
            [
                'lang' => '',
            ],
            // TODO: $atts should always be an array, but when no attributes are passed it can be a string.
            //  This has been fixed in later versions of WordPress (>=6.5), so we can remove this check in the future
            //  and enforce $atts type to be always an array.
            //  see: https://core.trac.wordpress.org/changeset/57597
            is_array($atts) ? $atts : []
        );

        $uuid = esc_attr($uuid);

        $languageAttribute = $shortcodeAttributes['lang']
            ? ' data-lang="' . esc_attr($shortcodeAttributes['lang']) . '"'
            : '';

        return '<div data-role="slope-promo" class="slope-promo-container" ' . $bookTarget . ' data-id="' . $uuid . '"' . $languageAttribute . '>' .
            '<div class="slp-loading-indicator">' .
            '<div class="slp-loading-spinner"></div>' .
            '</div>' .
            '</div>';
    }

    function registerOptions()
    {
        // Slope promotions
        register_setting('slope_promo', 'slope_promo', [$this, 'validateOptions']);
        add_settings_section(
            'promo_section',
            '',
            [$this, 'getSlopePromotionsSettingForm'],
            'slope_promo_page'
        );
    }

    function getSlopePromotionsSettingForm()
    {
        slope_include_file(SLOPE_WIDGETS_PATH . 'includes/pages/promotions/partials/style-section.php');
        slope_include_file(SLOPE_WIDGETS_PATH . 'includes/pages/promotions/partials/layout-section.php');
    }

    /**
     * @param mixed[] $input The input data to validate.
     * @return mixed[] The validated data.
     */
    function validateOptions(array $input): array
    {
        $validator = new Validator();

        // NOTE: We accept a generic error message for all the properties. This is because the values are almost all
        // dropdowns and the user can only select a value from the list. So if one of the values is invalid, we can
        // assume that the user has edited the DOM and changed the value to something invalid. We may revisit this
        // decision in the future but for now we will keep it simple.
        $genericErrorMessage = __(
            'Una delle proprietà non è valida, controllare i valori e riprovare',
            'slope-widgets'
        );

        // Validate title properties
        $validator->addRules(
            'title_weight',
            [new InArray(FontWeight::all())],
            $genericErrorMessage,
            PromotionsSettingsProvider::getTitleWeight()
        )->addRules(
            'title_alignment',
            [new InArray(TextAlignment::all())],
            $genericErrorMessage,
            PromotionsSettingsProvider::getTitleAlignment()
        )->addRules(
            'title_size',
            [new Range(16, 28)],
            $genericErrorMessage,
            PromotionsSettingsProvider::getTitleSize()
        )->addRules(
            'title_color',
            [new HexColor()],
            $genericErrorMessage,
            PromotionsSettingsProvider::getTitleColor()
        );

        // Container validation rules
        $validator->addRules(
            'container_background_color',
            [new HexColor()],
            $genericErrorMessage,
            PromotionsSettingsProvider::getCardBackgroundColor()
        )->addRules(
            'container_border_radius', [new Range(0, 24)],
            $genericErrorMessage,
            PromotionsSettingsProvider::getCardBorderRadius()
        );

        // Description validation rules
        $validator->addRules(
            'text_color',
            [new HexColor()],
            $genericErrorMessage,
            PromotionsSettingsProvider::getTextColor()
        )->addRules(
            'description_font_size',
            [new Range(12, 20)],
            $genericErrorMessage,
            PromotionsSettingsProvider::getDescriptionFontSize()
        )->addRules(
            'description_font_weight',
            [new InArray(FontWeight::all())],
            $genericErrorMessage,
            PromotionsSettingsProvider::getDescriptionFontWeight()
        )->addRules(
            'description_text_alignment',
            [new InArray(TextAlignment::all())],
            $genericErrorMessage,
            PromotionsSettingsProvider::getDescriptionTextAlignment()
        )->addRules(
            'description_max_rows',
            [new Range(1, 24)],
            $genericErrorMessage,
            PromotionsSettingsProvider::getDescriptionMaxRows()
        );

        // Button validation rules
        $validator->addRules(
            'button_background_color',
            [new HexColor()],
            $genericErrorMessage,
            PromotionsSettingsProvider::getButtonBackgroundColor()
        )->addRules(
            'button_text_color',
            [new HexColor()],
            $genericErrorMessage,
            PromotionsSettingsProvider::getButtonTextColor()
        )->addRules(
            'button_font_weight',
            [new InArray(FontWeight::all())],
            $genericErrorMessage,
            PromotionsSettingsProvider::getButtonFontWeight()
        );

        // Layout validation rules
        $validator->addRules(
            'card_layout_alignment',
            [new InArray([CardLayout::HORIZONTAL_ALIGN, CardLayout::VERTICAL_ALIGN])],
            $genericErrorMessage,
            PromotionsSettingsProvider::getCardLayoutAlignment()
        )->addRules(
            'number_of_promotions_per_row',
            [new Range(1, 4)],
            $genericErrorMessage,
            PromotionsSettingsProvider::getNumberOfPromotionsPerRow()
        );

        $validatedData = $validator->validate($input);

        // WARNING: Only validated data will be saved. Fields not included in the validation or failing validation will
        // be omitted. As `hide_description` is a checkbox it is not present in the input if it is not checked.
        // So we need to set it to false if it is not present in the input.
        $validatedData['hide_description'] = InputSanitizer::normalizeCheckbox($validatedData, 'hide_description');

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

    private function buildCustomStyle()
    {
        $promotionsBgColor = PromotionsSettingsProvider::getCardBackgroundColor();
        $promotionsBorderRadius = PromotionsSettingsProvider::getCardBorderRadius();
        $promotionsButtonBgColor = PromotionsSettingsProvider::getButtonBackgroundColor();
        $promotionsButtonColor = PromotionsSettingsProvider::getButtonTextColor();
        $promotionsButtonWeight = PromotionsSettingsProvider::getButtonFontWeight();
        $promotionsTextColor = PromotionsSettingsProvider::getTextColor();
        $promotionsTitleColor = PromotionsSettingsProvider::getTitleColor();
        $promotionsTitleSize = PromotionsSettingsProvider::getTitleSize();
        $promotionsTitleWeight = PromotionsSettingsProvider::getTitleWeight();
        $promotionsTitleAlign = PromotionsSettingsProvider::getTitleAlignment();

        $promotionsDescriptionSize = PromotionsSettingsProvider::getDescriptionFontSize();
        $promotionsDescriptionAlign = PromotionsSettingsProvider::getDescriptionTextAlignment();
        $promotionsDescriptionWeight = PromotionsSettingsProvider::getDescriptionFontWeight();
        $promotionsIsDescriptionHidden = PromotionsSettingsProvider::isDescriptionHidden();
        $promotionsDescriptionMaxRows = PromotionsSettingsProvider::getDescriptionMaxRows();
        ?>
        <style>
            .slp-reserve-button {
                background: <?php echo esc_attr($promotionsButtonBgColor) ?> !important;
                color: <?php echo esc_attr($promotionsButtonColor) ?> !important;
                font-weight: <?php echo esc_attr($promotionsButtonWeight) ?> !important;
            }

            .slp-promotion-expiration-date {
                background-color: <?php echo esc_attr($promotionsBgColor) ?> !important;
                color: <?php echo esc_attr($promotionsTitleColor) ?> !important;
            }

            .slp-promotion-title {
                color: <?php echo esc_attr($promotionsTitleColor) ?> !important;
                font-size: <?php echo esc_attr($promotionsTitleSize) ?>px !important;
                font-weight: <?php echo esc_attr($promotionsTitleWeight) ?> !important;
                text-align: <?php echo esc_attr($promotionsTitleAlign) ?> !important;
            }

            .slp-promotion-description {
                color: <?php echo esc_attr($promotionsTextColor) ?> !important;
                font-size: <?php echo esc_attr($promotionsDescriptionSize) ?>px !important;
                text-align: <?php echo esc_attr($promotionsDescriptionAlign) ?> !important;
                font-weight: <?php echo esc_attr($promotionsDescriptionWeight) ?> !important;
            }

            .slp-promotion-description-preview {
                line-clamp: <?php echo esc_attr($promotionsDescriptionMaxRows) ?> !important;
                -webkit-line-clamp: <?php echo esc_attr($promotionsDescriptionMaxRows) ?> !important;
            }

            .slp-promotion-card {
                background: <?php echo esc_attr($promotionsBgColor) ?> !important;
            }

            .slp-promotion-card,
            a.slp-promotion-card {
                border-radius: <?php echo esc_attr($promotionsBorderRadius) ?>px !important;
            }

            .slp-promotion-image {
                border-radius: <?php echo esc_attr($promotionsBorderRadius) ?>px <?php echo esc_attr($promotionsBorderRadius) ?>px 0 0 !important;
            }

            .slp-see-details {
                color: <?php echo esc_attr($promotionsButtonBgColor) ?> !important;
            }

            .slp-modal-promotion-details {
                color: <?php echo esc_attr($promotionsTextColor) ?> !important;
                font-weight: <?php echo esc_attr($promotionsDescriptionWeight) ?> !important;
            }

            .slp-close-modal-button {
                color: <?php echo esc_attr($promotionsTitleColor) ?> !important;
                background-color: <?php echo esc_attr($promotionsBgColor) ?> !important;
            }

            .slp-modal-promotion-container {
                background-color: <?php echo esc_attr($promotionsBgColor) ?> !important;
            }

            <?php if ($promotionsIsDescriptionHidden): ?>
            .slp-promotion-description-preview {
                display: none !important;
            }

            <?php endif; ?>
        </style>
        <?php
    }

    private function buildCustomLayout()
    {
        $cardLayout = PromotionsSettingsProvider::getCardLayoutAlignment();
        $promotionsPerRow = PromotionsSettingsProvider::getNumberOfPromotionsPerRow();
        $isUsingHorizontalLayout = $cardLayout == CardLayout::HORIZONTAL_ALIGN;

        ?>
        <style>
            .slope-promo {
                margin: auto !important;
                display: grid !important;
                gap: 24px !important;
                /* To keep the layout responsive, we set the default number of columns to 1 (mobile) */
                grid-template-columns: 1fr !important;
            }

            /* For tablets and larger screens  we use the number of promotions per row as defined in the settings */
            @media screen and (min-width: 1280px) {
                .slope-promo {
                    grid-template-columns: repeat(<?php echo esc_attr($promotionsPerRow); ?>, <?php echo $isUsingHorizontalLayout ? '6fr' : '1fr'; ?>) !important;
                }
            }

            .slp-promotion-card {
                width: 100% !important;
                height: 100% !important;
                margin: auto !important;
            <?php if ($isUsingHorizontalLayout): ?>
                display: flex !important;
                flex-direction: row !important;
                padding-bottom: 0 !important;
            <?php else: ?>
                margin-bottom: 20px !important;
            <?php endif; ?>
            }

            <?php if ($isUsingHorizontalLayout): ?>
            .slp-promotion-image {
                /* NOTE: To improve the layout we use a smaller width for the image when there is only one promotion per
                 row and a larger width when there are two promotions per row */
                width: <?php echo esc_attr($promotionsPerRow === 1 ? '30%' : '40%'); ?> !important;
                border-radius: <?php echo esc_attr(PromotionsSettingsProvider::getCardBorderRadius()); ?>px 0 0 <?php echo esc_attr(PromotionsSettingsProvider::getCardBorderRadius()); ?>px !important;
            }

            @media screen and (max-width: 640px) {
                .slp-promotion-card {
                    flex-direction: column !important;
                    min-height: auto !important;
                    padding-right: 0 !important;
                }

                .slp-promotion-image {
                    border-radius: <?php echo esc_attr(PromotionsSettingsProvider::getCardBorderRadius()); ?>px <?php echo esc_attr(PromotionsSettingsProvider::getCardBorderRadius()); ?>px 0 0 !important;
                }
            }

            <?php endif; ?>
        </style>
        <?php
    }
}
