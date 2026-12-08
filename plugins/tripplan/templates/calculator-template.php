<?php
/**
 * Template for the calculator shortcode.
 *
 * @package    TripPlan
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

// Process field values from shortcode attributes
$fieldA_display = '';
$fieldA_data = '';
if (!empty($atts['fieldA'])) {
    $fieldA_json = json_decode($atts['fieldA'], true);
    if ($fieldA_json) {
        // Get the appropriate display value based on field type
        if (!empty($fieldA_json['title'])) {
            $fieldA_display = $fieldA_json['title'];
        } elseif (!empty($fieldA_json['value'])) {
            $fieldA_display = $fieldA_json['value'];
        } elseif (!empty($fieldA_json['name'])) {
            $fieldA_display = $fieldA_json['name'];
        }
        $fieldA_data = $atts['fieldA'];
    }
}

$fieldB_display = '';
$fieldB_data = '';
if (!empty($atts['fieldB'])) {
    $fieldB_json = json_decode($atts['fieldB'], true);
    if ($fieldB_json) {
        // Get the appropriate display value based on field type
        if (!empty($fieldB_json['title'])) {
            $fieldB_display = $fieldB_json['title'];
        } elseif (!empty($fieldB_json['value'])) {
            $fieldB_display = $fieldB_json['value'];
        } elseif (!empty($fieldB_json['name'])) {
            $fieldB_display = $fieldB_json['name'];
        }
        $fieldB_data = $atts['fieldB'];
    }
}

$fieldC_value = !empty($atts['fieldC']) ? $atts['fieldC'] : '';
?>

<div id="<?php echo esc_attr($calculator_id); ?>" class="tripplan-calculator" style="<?php echo esc_attr($container_style); ?>" data-calculator-id="<?php echo esc_attr($calculator_id); ?>">
    <div class="tripplan-header">
        <h3 class="tripplan-title">
            <?php 
            $title = 'Trip Calculators';
            if (!empty($atts['type'])) {
                $calculator_type = $this->calculator->get_calculator_by_slug($atts['type']);
                if ($calculator_type) {
                    $title = $calculator_type['title'];
                }
            }
            echo esc_html($title); 
            ?>
        </h3>
    </div>

    <div class="tripplan-body">
        <div class="tripplan-field tripplan-field-type">
            <label for="<?php echo esc_attr($calculator_id); ?>-type">
                <?php esc_html_e('Calculator Type', 'tripplan'); ?>
            </label>
            <select id="<?php echo esc_attr($calculator_id); ?>-type" class="tripplan-calculator-type" name="calculatorType">
                <?php 
                $calculator_types = $this->calculator->get_calculator_types();
                foreach ($calculator_types as $type) {
                    $selected = ($atts['type'] === $type['slug']) ? 'selected' : '';
                    echo '<option value="' . esc_attr($type['slug']) . '" ' . esc_attr($selected) . '>' . esc_html($type['title']) . '</option>';
                }
                ?>
            </select>
        </div>

        <div class="tripplan-fields-container">
            <div class="tripplan-field tripplan-field-a" style="display: none;">
                <label for="<?php echo esc_attr($calculator_id); ?>-field-a" class="tripplan-field-a-label">
                    <?php esc_html_e('Origin', 'tripplan'); ?>
                </label>
                <input type="text" id="<?php echo esc_attr($calculator_id); ?>-field-a" class="tripplan-field-input tripplan-field-a-input" 
                    name="fieldA" data-field-type="" value="<?php echo esc_attr($fieldA_display); ?>" />
                <input type="hidden" class="tripplan-field-a-data" name="fieldAData" value="<?php echo esc_attr($fieldA_data); ?>" />
            </div>

            <div class="tripplan-field tripplan-field-b" style="display: none;">
                <label for="<?php echo esc_attr($calculator_id); ?>-field-b" class="tripplan-field-b-label">
                    <?php esc_html_e('Destination', 'tripplan'); ?>
                </label>
                <input type="text" id="<?php echo esc_attr($calculator_id); ?>-field-b" class="tripplan-field-input tripplan-field-b-input" 
                    name="fieldB" data-field-type="" value="<?php echo esc_attr($fieldB_display); ?>" />
                <input type="hidden" class="tripplan-field-b-data" name="fieldBData" value="<?php echo esc_attr($fieldB_data); ?>" />
            </div>

            <div class="tripplan-field tripplan-field-c" style="display: none;">
                <label for="<?php echo esc_attr($calculator_id); ?>-field-c" class="tripplan-field-c-label">
                    <?php esc_html_e('Amount', 'tripplan'); ?>
                </label>
                <input type="number" id="<?php echo esc_attr($calculator_id); ?>-field-c" class="tripplan-field-input tripplan-field-c-input" 
                    name="fieldC" data-field-type="" value="<?php echo esc_attr($fieldC_value); ?>" step="0.01" min="0" />
            </div>
        </div>

        <div class="tripplan-button-container">
            <button type="button" class="tripplan-calculate-button button disabled" style="<?php echo esc_attr($button_style); ?>" disabled>
                <?php esc_html_e('Calculate', 'tripplan'); ?>
            </button>
        </div>

        <div class="tripplan-result-container" style="display: none;">
            <div class="tripplan-result-content"></div>
        </div>

        <div class="tripplan-loading" style="display: none;">
            <span class="tripplan-spinner"></span>
            <span class="tripplan-loading-text"><?php esc_html_e('Calculating...', 'tripplan'); ?></span>
        </div>

        <div class="tripplan-error-message" style="display: none;"></div>
    </div>

    <style>
        .tripplan-calculate-button.disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
    </style>

</div>
