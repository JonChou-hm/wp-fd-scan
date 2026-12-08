<?php
if (!defined('ABSPATH')) {
    exit;
}

use SlopeWidgets\Settings\ReservationsSettingsProvider;

$italianButtonText = ReservationsSettingsProvider::getCallToActionButtonItalianLabel();
$englishButtonText = ReservationsSettingsProvider::getCallToActionButtonEnglishLabel();
$frenchButtonText = ReservationsSettingsProvider::getCallToActionButtonFrenchLabel();
$deutschButtonText = ReservationsSettingsProvider::getCallToActionButtonGermanLabel();
$checkedBold = ReservationsSettingsProvider::isCallToActionButtonLabelUsingBold() ? ' checked="checked" ' : '';
$childrenMaxAge = ReservationsSettingsProvider::getMaximumAgeForChildren();
$childrenMinAge = ReservationsSettingsProvider::getMinimumAgeForChildren();
$minResidenceDays = ReservationsSettingsProvider::getMinimumSuggestedStay();
$reservationsMainColor = ReservationsSettingsProvider::getBackgroundColor();
$checkedChildren = ReservationsSettingsProvider::isChildrenPickerDisplayed() ? ' checked="checked" ' : '';
$forceMobileLayout = ReservationsSettingsProvider::isMobileLayoutForced() ? ' checked="checked" ' : '';
$reservationsTextColor = ReservationsSettingsProvider::getTextColor();
?>

<div class='slp-container slp-settings-container slp-bg-white slp-padding-bottom-24px'>
    <div class='slp-row'>
        <div class="col-12">
            <h1><?php esc_html_e('Pulsante', 'slope-widgets'); ?></h1>
        </div>
        <div class="col-3">
            <?php echo esc_html__('Testo del pulsante in italiano', 'slope-widgets'); ?>
        </div>
        <div class="col-9">
            <input id='slope_button_value' name='slope_options[button_value]' size='15' type='text' value='<?php echo esc_attr($italianButtonText); ?>' placeholder='<?php echo esc_attr__('Es: Prenota', 'slope-widgets'); ?>'>
        </div>

        <div class="col-3"><?php echo esc_html__('Testo del pulsante in inglese', 'slope-widgets'); ?></div>
        <div class="col-9">
            <input id='slope_button_value_en' name='slope_options[button_value_en]' size='15' type='text' value='<?php echo esc_attr($englishButtonText); ?>' placeholder='<?php echo esc_attr__('Es: Book now', 'slope-widgets'); ?>'>
        </div>

        <div class="col-3"><?php echo esc_html__('Testo del pulsante in francese', 'slope-widgets'); ?></div>
        <div class="col-9">
            <input id='slope_button_value_fr' name='slope_options[button_value_fr]' size='15' type='text' value='<?php echo esc_attr($frenchButtonText); ?>' placeholder='<?php echo esc_attr__('Es: Réserver', 'slope-widgets'); ?>'>
        </div>

        <div class="col-3"><?php echo esc_html__('Testo del pulsante in tedesco', 'slope-widgets'); ?></div>
        <div class="col-9">
            <input id='slope_button_value_de' name='slope_options[button_value_de]' size='15' type='text' value='<?php echo esc_attr($deutschButtonText); ?>' placeholder='<?php echo esc_attr__('Es: Buchen', 'slope-widgets'); ?>'>
        </div>

        <div class="col-3"><?php echo esc_html__('Testo del pulsante in grassetto', 'slope-widgets'); ?></div>
        <div class="col-9">
            <input <?php echo esc_attr($checkedBold); ?> id='slope_select_font_weight' name='slope_options[select_font_weight]' type='checkbox'>
        </div>
    </div>

    <div class='slp-divider'></div>
    <div class="slp-row">
        <div class="col-12">
            <h1><?php esc_html_e('Aspetto', 'slope-widgets'); ?></h1>
        </div>

        <div class="col-3">
            <div class="slp-margin-top-5px">
                <?php echo esc_html__('Colore di sfondo', 'slope-widgets'); ?>
            </div>
        </div>
        <div class="col-9">
            <input name='slope_options[main_color]' type='text' data-role='slope-color-picker' value='<?php echo esc_attr($reservationsMainColor); ?>'>
        </div>

        <div class="col-3">
            <div class="slp-margin-top-5px">
                <?php echo esc_html__('Colore del testo', 'slope-widgets'); ?>
            </div>
        </div>
        <div class="col-9">
            <input name='slope_options[text_color]' type='text' data-role='slope-color-picker' value='<?php echo esc_attr($reservationsTextColor); ?>'>
        </div>
        <div class="col-3"><?php echo esc_html__('Mostra selezione bambini', 'slope-widgets'); ?></div>
        <div class="col-9">
            <input <?php echo esc_attr($checkedChildren); ?> id='slope_show_children' name='slope_options[show_children]' type='checkbox'>
        </div>

        <div class="col-3"><?php echo esc_html__('Visualizza il widget su due righe', 'slope-widgets'); ?></div>
        <div class="col-9">
            <input <?php echo esc_attr($forceMobileLayout); ?> id='slope_force_mobile_layout' name='slope_options[force_mobile_layout]' type='checkbox'>
        </div>
    </div>

    <div class='slp-divider'></div>

    <!-- DESCRIPTION SETTINGS -->
    <div class="slp-row">
        <div class="col-12">
            <h1><?php esc_html_e('Filtri', 'slope-widgets'); ?></h1>
        </div>

        <div class="col-3"><?php echo esc_html__('Età minima dei bambini (in anni)', 'slope-widgets'); ?></div>
        <div class="col-9">
            <input id='slope_children_age_min' name='slope_options[children_age_min]' type='number' step='1' min='0' max='18' size='7' value='<?php echo esc_attr($childrenMinAge); ?>' placeholder='<?php echo esc_attr__('Es: 0', 'slope-widgets'); ?>'>
        </div>

        <div class="col-3"><?php echo esc_html__('Età massima dei bambini (in anni)', 'slope-widgets'); ?></div>
        <div class="col-9">
            <input id='slope_children_age_max' name='slope_options[children_age_max]' type='number' step='1' min='1' max='18' size='7' value='<?php echo esc_attr($childrenMaxAge); ?>' placeholder='<?php echo esc_attr__('Es: 12', 'slope-widgets'); ?>'>
        </div>

        <div class="col-3"><?php echo esc_html__('Soggiorno minimo suggerito', 'slope-widgets'); ?></div>
        <div class="col-9">
            <input id='slope_min_days' name='slope_options[min_days]' size='7' type='number' step='1' min='1' value='<?php echo esc_attr($minResidenceDays); ?>' placeholder='<?php echo esc_attr__('Es: 3', 'slope-widgets'); ?>'>
        </div>
    </div>

</div>
