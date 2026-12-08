<?php
if (!defined('ABSPATH')) {
    exit;
}

use SlopeWidgets\Settings\PromotionsSettingsProvider;
use SlopeWidgets\Enums\FontWeight;
use SlopeWidgets\Enums\TextAlignment;

$borderRadius = PromotionsSettingsProvider::getCardBorderRadius();
$radiusOptions = [0, 4, 8, 12, 16, 24];

$titleSize = PromotionsSettingsProvider::getTitleSize();

//NOTE: Remember to update validation rules in Promotions.php
$titleFontSizeOptions = [16, 18, 20, 24, 28];
$bodyFontSizeOptions = [12, 14, 16, 18, 20];

$titleAlignment = PromotionsSettingsProvider::getTitleAlignment();
$alignLabels = [
    TextAlignment::LEFT => esc_html__('Sinistra', 'slope-widgets'),
    TextAlignment::CENTER => esc_html__('Centro', 'slope-widgets'),
    TextAlignment::RIGHT => esc_html__('Destra', 'slope-widgets'),
];

$titleWeight = PromotionsSettingsProvider::getTitleWeight();
$fontWeightLabels = [
    FontWeight::LIGHT => esc_html__('Leggero', 'slope-widgets'),
    FontWeight::REGULAR => esc_html__('Normale', 'slope-widgets'),
    FontWeight::MEDIUM => esc_html__('Medio', 'slope-widgets'),
    FontWeight::SEMIBOLD => esc_html__('Grassetto Leggero', 'slope-widgets'),
    FontWeight::BOLD => esc_html__('Grassetto', 'slope-widgets'),
];

$descriptionSize = PromotionsSettingsProvider::getDescriptionFontSize();
$descriptionWeight = PromotionsSettingsProvider::getDescriptionFontWeight();
$descriptionAlignment = PromotionsSettingsProvider::getDescriptionTextAlignment();

$buttonWeight = PromotionsSettingsProvider::getButtonFontWeight();
?>
<div class='slope-style-container-promotions'>
    <div class="slp-container slp-settings-container slp-bg-white slp-padding-bottom-24px">
        <!-- CONTAINER SETTINGS -->
        <div class="slp-row">
            <div class="col-12">
                <h1><?php esc_html_e('Contenitore', 'slope-widgets'); ?></h1>
            </div>
        </div>
        <div class="slp-row">
            <div class="col-3">
                <?php esc_html_e('Colore dello sfondo', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <input name='slope_promo[container_background_color]' type='text'
                       data-role='slope-color-picker'
                       value='<?php echo esc_attr(PromotionsSettingsProvider::getCardBackgroundColor()); ?>'>
            </div>
            <div class="col-3">
                <div class="slp-margin-top-20px">
                    <?php esc_html_e('Raggio dei bordi', 'slope-widgets'); ?>
                </div>
            </div>
            <div class="col-9">
                <div id="slp-settings-border-radius-container" class="slp-flex-row">
                    <select class='slp-select' name='slope_promo[container_border_radius]'>
                        <?php
                        foreach ($radiusOptions as $option) {
                            printf(
                                '<option value="%1$s" %2$s>%1$s px</option>',
                                esc_attr($option),
                                selected($borderRadius, $option, false)
                            );
                        }
                        ?>
                    </select>
                    <p>
                        <?php esc_html_e('Seleziona il raggio di arrotondamento degli angoli delle schede promozioni. Ad un raggio più alto corrisponde un arrotondamento degli angoli maggiore.', 'slope-widgets'); ?>
                    </p>
                </div>
            </div>
        </div>

        <div class='slp-divider'></div>

        <div class="slp-row">
            <!-- TITLE SETTINGS -->
            <div class="col-12">
                <h1><?php esc_html_e('Titolo', 'slope-widgets'); ?></h1>
            </div>
        </div>
        <div class="slp-row">
            <div class="col-3">
                <div class="slp-margin-top-5px">
                    <?php esc_html_e('Colore del testo', 'slope-widgets'); ?>
                </div>
            </div>
            <div class="col-9">
                <input name='slope_promo[title_color]'
                       type='text' data-role='slope-color-picker'
                       value='<?php echo esc_attr(PromotionsSettingsProvider::getTitleColor()); ?>'>
            </div>

            <div class="col-3">
                <?php esc_html_e('Dimensione del testo', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <select class='slp-select' name='slope_promo[title_size]'>
                    <?php
                    foreach ($titleFontSizeOptions as $option) {
                        printf(
                            '<option value="%1$s" %2$s>%1$s px</option>',
                            esc_attr($option),
                            selected($titleSize, $option, false)
                        );
                    }
                    ?>
                </select>
            </div>

            <div class="col-3">
                <?php esc_html_e('Peso del testo', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <select id="title_weight" class='slp-select' name='slope_promo[title_weight]'>
                    <?php
                    foreach ($fontWeightLabels as $weight => $label) {
                        printf(
                            '<option value="%1$s" %2$s>%3$s</option>',
                            esc_attr($weight),
                            selected($titleWeight, $weight, false),
                            esc_html($label)
                        );
                    }
                    ?>
                </select>
            </div>

            <div class="col-3">
                <?php esc_html_e('Allineamento del titolo', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <select class='slp-select' name='slope_promo[title_alignment]'>
                    <?php
                    foreach ($alignLabels as $alignPosition => $label) {
                        printf(
                            '<option value="%1$s" %2$s>%3$s</option>',
                            esc_attr($alignPosition),
                            selected($titleAlignment, $alignPosition, false),
                            esc_html($label)
                        );
                    }
                    ?>
                </select>
            </div>
        </div>

        <div class='slp-divider'></div>

        <!-- DESCRIPTION SETTINGS -->
        <div class="slp-row">
            <div class="col-12">
                <h1><?php esc_html_e('Descrizione', 'slope-widgets'); ?></h1>
            </div>
        </div>

        <div class="slp-row">
            <div class="col-3">
                <div class="slp-margin-top-5px">
                    <?php esc_html_e('Colore del testo', 'slope-widgets'); ?>
                </div>
            </div>
            <div class="col-9">
                <input name='slope_promo[text_color]'
                       type='text' data-role='slope-color-picker'
                       value='<?php echo esc_attr(PromotionsSettingsProvider::getTextColor()); ?>'>
            </div>

            <div class="col-3">
                <?php esc_html_e('Dimensione del testo', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <select class='slp-select' name='slope_promo[description_font_size]'>
                    <?php
                    foreach ($bodyFontSizeOptions as $option) {
                        printf(
                            '<option value="%1$s" %2$s>%1$s px</option>',
                            esc_attr($option),
                            selected($descriptionSize, $option, false)
                        );
                    }
                    ?>
                </select>
            </div>

            <div class="col-3">
                <?php esc_html_e('Peso del testo', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <select class='slp-select' name='slope_promo[description_font_weight]'>
                    <?php
                    foreach ($fontWeightLabels as $weight => $label) {
                        printf(
                            '<option value="%1$s" %2$s>%3$s</option>',
                            esc_attr($weight),
                            selected($descriptionWeight, $weight, false),
                            esc_html($label)
                        );
                    }
                    ?>
                </select>
            </div>

            <div class="col-3">
                <?php esc_html_e('Allineamento del testo', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <select class='slp-select' name='slope_promo[description_text_alignment]'>
                    <?php
                    foreach ($alignLabels as $alignPosition => $label) {
                        printf(
                            '<option value="%1$s" %2$s>%3$s</option>',
                            esc_attr($alignPosition),
                            selected($descriptionAlignment, $alignPosition, false),
                            esc_html($label)
                        );
                    }
                    ?>
                </select>
            </div>
        </div>

        <div class='slp-divider'></div>

        <!-- BUTTON SETTINGS -->
        <div class="slp-row">
            <div class="col-12">
                <h1><?php esc_html_e('Pulsante', 'slope-widgets'); ?></h1>
            </div>
        </div>

        <div class="slp-row">
            <div class="col-3">
                <div class="slp-margin-top-5px">
                    <?php esc_html_e('Colore di sfondo', 'slope-widgets'); ?>
                </div>
            </div>
            <div class="col-9">
                <input name='slope_promo[button_background_color]'
                       type='text' data-role='slope-color-picker'
                       value='<?php echo esc_attr(PromotionsSettingsProvider::getButtonBackgroundColor()); ?>'>
            </div>

            <div class="col-3">
                <div class="slp-margin-top-5px">
                    <?php esc_html_e('Colore del testo', 'slope-widgets'); ?>
                </div>
            </div>
            <div class="col-9">
                <input name='slope_promo[button_text_color]'
                       type='text' data-role='slope-color-picker'
                       value='<?php echo esc_attr(PromotionsSettingsProvider::getButtonTextColor()); ?>'>
            </div>

            <div class="col-3">
                <?php esc_html_e('Peso del testo', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <select class='slp-select' name='slope_promo[button_font_weight]'>
                    <?php
                    foreach ($fontWeightLabels as $weight => $label) {
                        printf(
                            '<option value="%1$s" %2$s>%3$s</option>',
                            esc_attr($weight),
                            selected($buttonWeight, $weight, false),
                            esc_html($label)
                        );
                    }
                    ?>
                </select>
            </div>
        </div>
    </div>
</div>
