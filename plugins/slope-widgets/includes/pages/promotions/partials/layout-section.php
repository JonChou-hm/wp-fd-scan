<?php
if (!defined('ABSPATH')) {
    exit;
}

use SlopeWidgets\Settings\PromotionsSettingsProvider;
use SlopeWidgets\Enums\CardLayout;

$promotionsPerRow = PromotionsSettingsProvider::getNumberOfPromotionsPerRow();
?>

<div class='slope-layout-container-promotions'>

    <div class="slp-container slp-settings-container slp-bg-white slp-padding-bottom-24px">
        <!-- CONTAINER SETTINGS -->
        <div class="slp-row">
            <div class="col-12">
                <h1><?php esc_html_e('Layout', 'slope-widgets'); ?></h1>
            </div>
        </div>
        <div class="slp-row">
            <div class="col-3">
                <?php esc_html_e('Orientamento scheda', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <div class='slp-radio-options'>
                    <?php
                    $layoutOption = PromotionsSettingsProvider::getCardLayoutAlignment();
                    $cardLayoutLabels = [
                        CardLayout::HORIZONTAL_ALIGN => esc_html__('Orizzontale', 'slope-widgets'),
                        CardLayout::VERTICAL_ALIGN => esc_html__('Verticale', 'slope-widgets'),
                    ];
                    foreach ($cardLayoutLabels as $layout => $label) {
                        printf(
                            '
    <label class="slp-radio">
        <input %1$s value="%2$s" name="slope_promo[card_layout_alignment]" type="radio" onclick="toggleChangePromotionsLayout()" />
        %3$s
    </label>',
                            checked($layoutOption, $layout, false),
                            esc_attr($layout),
                            esc_html($label)
                        );
                    }
                    ?>
                </div>
            </div>
            <div class="col-3">
                <div class="slp-margin-top-20px">
                    <?php esc_html_e('Numero di promozioni per riga', 'slope-widgets'); ?></div>
            </div>
            <div class="col-9">
                <div id="slp-settings-border-radius-container">
                    <div class="slp-flex-row slp-gap-10px">
                        <!--
                        NOTE: We render 2 select because we want different values for vertical and horizontal layout.
                        JavaScript will handle the logic to show/hide the selects based on the selected layout and fill
                        the hidden input with the selected value.
                         -->
                        <select class='slp-select' id='vertical-row-select'>
                            <?php
                            for ($i = 1; $i <= 4; $i++) {
                                printf(
                                    '<option value="%1$d" %2$s>%1$d</option>',
                                    esc_attr($i),
                                    selected($promotionsPerRow, $i, false)
                                );
                            }
                            ?>
                        </select>
                        <select class='slp-select' id='horizontal-row-select'>
                            <?php
                            for ($i = 1; $i <= 2; $i++) {
                                printf(
                                    '<option value="%1$d" %2$s>%1$d</option>',
                                    esc_attr($i),
                                    selected($promotionsPerRow, $i, false)
                                );
                            }
                            ?>
                        </select>
                        <input type='hidden' id='promotions-per-row-value'
                               name='slope_promo[number_of_promotions_per_row]'
                               value='<?php echo esc_attr($promotionsPerRow); ?>'>
                        <p>
                            <?php esc_html_e('Specifica il numero di promozioni massime da mostrare in ogni riga in schermi più larghi di 1024px. Nel layout orizzontale è possibile selezionare un massimo di 2 colonne ogni riga.', 'slope-widgets'); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class='slp-divider'></div>

        <!-- DESCRIPTION SETTINGS -->
        <div class="slp-row">
            <div class="col-12">
                <h1><?php esc_html_e('Descrizioni', 'slope-widgets'); ?></h1>
            </div>
        </div>
        <div class="slp-row">
            <div class="col-3">
                <?php esc_html_e('Nascondi descrizione delle promozioni', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <input <?php checked(!PromotionsSettingsProvider::isDescriptionHidden(), false); ?>
                    id='slope_promotions_is_description_hidden'
                    name='slope_promo[hide_description]'
                    type='checkbox'
                    value="1">
            </div>
            <div class="col-3">
                <?php esc_html_e('Massimo di righe per la descrizione delle promozioni', 'slope-widgets'); ?>
            </div>
            <div class="col-9">
                <input type='number'
                       id='slope_promotions_description_max_rows'
                       name='slope_promo[description_max_rows]'
                       value='<?php echo esc_attr(PromotionsSettingsProvider::getDescriptionMaxRows()); ?>'
                       placeholder='<?php echo esc_attr('5'); ?>'>
            </div>
        </div>
    </div>
</div>

<script>
    function toggleChangePromotionsLayout() {
        const verticalSelect = document.getElementById('vertical-row-select');
        const horizontalSelect = document.getElementById('horizontal-row-select');
        const cardLayoutAlignment = document.querySelector('input[name="slope_promo[card_layout_alignment]"]:checked').value;
        const hiddenInput = document.getElementById('promotions-per-row-value');

        if (cardLayoutAlignment === 'SLOPE_PROMOTIONS_LAYOUT_VERTICAL_ALIGN') {
            verticalSelect.style.display = '';
            horizontalSelect.style.display = 'none';
            hiddenInput.value = document.getElementById('vertical-row-select').value;
        } else {
            verticalSelect.style.display = 'none';
            horizontalSelect.style.display = '';
            hiddenInput.value = document.getElementById('horizontal-row-select').value;
        }
    }

    function renderRowSelectFromChosenLayout() {
        document.getElementById('vertical-row-select').addEventListener('change', function() {
            if (document.querySelector('input[name="slope_promo[card_layout_alignment]"]:checked').value === 'SLOPE_PROMOTIONS_LAYOUT_VERTICAL_ALIGN') {
                document.getElementById('promotions-per-row-value').value = this.value;
            }
        });

        document.getElementById('horizontal-row-select').addEventListener('change', function() {
            if (document.querySelector('input[name="slope_promo[card_layout_alignment]"]:checked').value !== 'SLOPE_PROMOTIONS_LAYOUT_VERTICAL_ALIGN') {
                document.getElementById('promotions-per-row-value').value = this.value;
            }
        });

        const radioButtons = document.querySelectorAll('input[name="slope_promo[card_layout_alignment]"]');
        radioButtons.forEach(radio => {
            radio.addEventListener('change', toggleChangePromotionsLayout);
        });

        toggleChangePromotionsLayout();
    }

    window.addEventListener('load', function() {
        renderRowSelectFromChosenLayout();
    });
</script>
