<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns the HTML that is fetched by the shortcode of the promotions widget.
 *
 * @param mixed[] $data
 */
function getHtmlFragmentForFrontEnd(array $data, string $language): string
{
    if (empty($data['promotions']) || !is_array($data['promotions'])) {
        $noPromotionsAvailableText = __('Non sono presenti promozioni disponibili.', 'slope-widgets');
        return '<p class="slp-error-message">' . $noPromotionsAvailableText . '</p>';
    }

    $translatedMessages = slope_get_promotion_translations($language);

    // TODO: This is not the best way to build the HTML but it is the fastest way at the moment. Maybe we should
    //  use a template engine like TWIG or Blade in the future.
    $html = "<div class=\"slope-promo\">";
    foreach ($data['promotions'] as $promotion) {
        $promotionId = $promotion["id"];
        $promotionName = $promotion["name"];
        // NOTE: Promotion description may be empty, so we use a fallback to avoid PHP warnings.
        $promotionDescription = nl2br($promotion["description"] ?? '');
        $promotionUrl = $promotion["url"];

        $bookabilityPeriodsCount = count($promotion["formattedBookabilityPeriods"]);
        $bookabilityPeriodListHtml = '';

        $bookabilityLabel = $bookabilityPeriodsCount > 1
            ? str_replace('%num%', $bookabilityPeriodsCount, $translatedMessages['available_in_%num%_periods'])
            : $promotion["formattedBookabilityPeriods"][0];

        foreach ($promotion['formattedBookabilityPeriods'] as $bookabilityPeriod) {
            $bookabilityPeriodListHtml .= "<li>" . esc_html($bookabilityPeriod) . "</li>";
        }

        $imageUrl = isset($promotion["image"]) && isset($promotion["image"]["thumbnailUrl"])
            ? $promotion["image"]["thumbnailUrl"]
            : '';
        $arrowIconUrl = plugins_url('/slope-widgets/images/arrow.svg', SLOPE_WIDGETS_PATH);

        $lodgingsTypesHtml = slope_get_lodging_types_html($promotion, $translatedMessages);

        $html .= slope_build_promotion_card_html(
            $promotionId,
            $imageUrl,
            $bookabilityLabel,
            $promotionName,
            $promotionDescription,
            $arrowIconUrl,
            $promotionUrl,
            $translatedMessages,
            $lodgingsTypesHtml,
            $bookabilityPeriodListHtml
        );
    }

    $html .= "</div>";

    return $html;
}

/**
 * Get translations for the promotions widget
 *
 * @return string[] Translated messages
 */
function slope_get_promotion_translations(string $language): array
{
    switch ($language) {
        case 'fr':
            return [
                'see_additional_details' => 'Voir les détails supplémentaires',
                'book_now' => 'Réserver',
                'available_in_%num%_periods' => 'Disponible en %num% périodes',
                'available_lodgings' => 'Chambres disponibles',
                'available_periods' => 'Périodes disponibles',
            ];
        case 'de':
            return [
                'see_additional_details' => 'Weitere Details anzeigen',
                'book_now' => 'Buchen',
                'available_in_%num%_periods' => 'Verfügbar in %num% Zeiträumen',
                'available_lodgings' => 'Verfügbare Unterkünfte',
                'available_periods' => 'Verfügbare Zeiträume',
            ];
        case 'it':
            return [
                'see_additional_details' => 'Mostra dettagli aggiuntivi',
                'book_now' => 'Prenota ora',
                'available_in_%num%_periods' => 'Disponibile in %num% periodi',
                'available_lodgings' => 'Alloggi disponibili',
                'available_periods' => 'Periodi disponibili',
            ];
        case 'en':
        default:
            return [
                'see_additional_details' => 'See additional details',
                'book_now' => 'Book now',
                'available_in_%num%_periods' => 'Available in %num% periods',
                'available_lodgings' => 'Available lodgings',
                'available_periods' => 'Available periods',
            ];
    }
}

/**
 * Build the promotion card HTML
 *
 * @param mixed[] $translatedMessages
 */
function slope_build_promotion_card_html(
    string $promotionId,
    string $imageUrl,
    string $bookabilityLabel,
    string $promotionName,
    string $promotionDescription,
    string $arrowIconUrl,
    string $promotionUrl,
    array $translatedMessages,
    string $lodgingsTypesHtml,
    string $bookabilityPeriodListHtml
): string {
    $seeAdditionalDetailsLabel = esc_html($translatedMessages['see_additional_details']);
    $bookNowText = esc_html($translatedMessages['book_now']);
    $availablePeriodsLabel = esc_html($translatedMessages['available_periods']);

    // Escape the promotion description allowing only HTML tags that are safe for the post content
    $escapedDescription = wp_kses($promotionDescription, wp_kses_allowed_html('post'));
    ob_start();
    ?>
    <div class="slp-promotion-card" data-promotion-id="<?php echo esc_attr($promotionId); ?>">
        <div class="slp-promotion-image slp-bg-gray slp-cursor-pointer"
             data-action="open-modal"
             style="background-image: url('<?php echo esc_url($imageUrl); ?>');"
             role="button" tabindex="0"
             aria-label="<?php echo esc_attr($promotionName); ?> - <?php echo esc_attr($seeAdditionalDetailsLabel); ?>">
            <div class="slp-promotion-expiration-date"><?php echo esc_html($bookabilityLabel); ?></div>
        </div>
        <div class="slp-promotion-container slp-box-sizing-border-box slp-width-full slp-padding-24px">
            <div class="slp-cursor-pointer" data-action="open-modal" role="button" tabindex="0">
                <h3 class="slp-promotion-title slp-margin-0"><?php echo esc_html($promotionName); ?></h3>
                <p class="slp-promotion-description slp-promotion-description-preview">
                    <?php echo $escapedDescription; ?>
                </p>
            </div>
            <div class="slp-promotion-actions slp-width-full">
                <p class="slp-see-details slp-cursor-pointer"
                   data-action="open-modal"
                   role="button"
                   tabindex="0">
                    <?php echo esc_html($seeAdditionalDetailsLabel); ?>
                    <img src="<?php echo esc_url($arrowIconUrl); ?>" alt="" aria-hidden="true" id="slp-arrow-icon">
                </p>
                <a href="<?php echo esc_url($promotionUrl); ?>" class="slp-reserve-button slp-width-full"><?php echo esc_html($bookNowText); ?></a>
            </div>
        </div>
    </div>

    <div id="modal-<?php echo esc_attr($promotionId); ?>" class="slp-modal slp-modal-hidden" role="dialog" aria-labelledby="promotion-title-<?php echo esc_attr($promotionId); ?>">
        <div class="slp-modal-container slp-padding-24px slp-bg-gray" style="background-image: url('<?php echo esc_url($imageUrl); ?>');">
            <span class="slp-close-modal-button slp-cursor-pointer"
                  role="button" tabindex="0"
                  aria-label="Close">&times;</span>
            <div class="slp-modal-overlay"></div>
            <div class="slp-modal-promotion-container slp-padding-24px">
                <h3 id="promotion-title-<?php echo esc_attr($promotionId); ?>" class="slp-promotion-title slp-margin-0 slp-margin-bottom-10px">
                    <?php echo esc_html($promotionName); ?>
                </h3>
                <div class="slp-modal-promotion-details">
                    <p class="slp-promotion-description">
                        <?php echo $escapedDescription; ?>
                    </p>
                    <div class="slp-divider"></div>
                    <?php echo wp_kses_post($lodgingsTypesHtml); ?>
                    <div class="modal-availability-periods">
                        <p class='slp-font-semibold slp-promotion-description slp-margin-bottom-0 slp-margin-top-20px'><?php echo esc_html($availablePeriodsLabel); ?></p>
                        <ul class='slp-margin-0 slp-promotion-description'><?php echo wp_kses_post($bookabilityPeriodListHtml); ?></ul>
                    </div>
                </div>
                <a href="<?php echo esc_url($promotionUrl); ?>" class="slp-reserve-button slp-margin-auto slp-width-full"><?php echo esc_html($bookNowText); ?></a>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Generate HTML for lodging types list
 *
 * @param mixed[] $promotion
 * @param string[] $translatedMessages
 */
function slope_get_lodging_types_html(array $promotion, array $translatedMessages): string
{
    if (empty($promotion['lodgingTypes']) || !is_array($promotion['lodgingTypes'])) {
        return '';
    }

    $availableLodgingsLabel = esc_html($translatedMessages['available_lodgings']);
    $lodgingsList = '';

    $count = count($promotion['lodgingTypes']);
    foreach ($promotion['lodgingTypes'] as $index => $lodgingType) {
        if (isset($lodgingType['name'])) {
            $lodgingName = esc_html($lodgingType['name']);
            $lodgingsList .= $lodgingName;

            // Add comma and space only if not the last item
            if ($index < $count - 1) {
                $lodgingsList .= ", ";
            }
        }
    }

    if (empty($lodgingsList)) {
        return '';
    }

return '<div>' .
    '<p class="slp-font-semibold slp-promotion-description slp-margin-bottom-0 slp-margin-top-20px">' . $availableLodgingsLabel . '</p>' .
    '<p class="slp-margin-0 slp-promotion-description">' . $lodgingsList . '</p>' .
    '</div>';
}
