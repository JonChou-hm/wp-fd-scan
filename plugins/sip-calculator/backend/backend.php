<?php
// Hook into the admin_menu action to add the settings page
add_action('admin_menu', 'sip_add_settings_page');

function sip_add_settings_page() {
    add_menu_page(
        'SIP Calculator Settings',       // Page title
        'SIP Settings',                  // Menu title
        'manage_options',                // Capability
        'sip_calculator_settings',       // Menu slug
        'sip_settings_page_callback',    // Callback function to render the page
        'dashicons-calculator',          // Icon
        60                               // Position in the menu
    );
}

// Render the settings page with tabs
function sip_settings_page_callback() {
    ?>
    <div class="wrap">
        <h1>SIP Calculator Settings</h1>
        <!-- Support Banner Section -->
        
            <div  class="support-banner-main">
                <div class="support-banner">
                    <h2>Need Help?</h2>
                    <p>If you need assistance configuring the SIP Calculator settings, please visit our <a href="https://appcalculate.com/contact-us/" target="_blank" >Support Page</a>.</p>
                </div>
            
                <div  class="support-banner">
                    <h3>Shortcode Information</h3>
                    <p>You can use the following shortcode to display the plugin on any page or post:</p>
                    <pre>[sip_calculator]</pre>
                    <p>Simply copy and paste the above shortcode where you want the calculator to appear.</p>
                </div>
            </div>
        
        <!-- Tab Navigation -->
            <h2 class="nav-tab-wrapper">
                <a href="#general_settings" class="nav-tab nav-tab-active" data-tab="general_settings">General Settings</a>
                <a href="#translation_settings" class="nav-tab" data-tab="translation_settings">Translation Settings</a>
                <a href="#appearance_settings" class="nav-tab" data-tab="appearance_settings">Appearance Settings</a>
                <a href="#advanced_settings" class="nav-tab" data-tab="advanced_settings">Advanced Settings</a>
                
            </h2>

        <!-- Tab Content -->
        <form method="post" action="options.php">
            <?php settings_fields('sip_settings_group'); ?>

            <!-- General Settings -->
            <div id="general_settings" class="tab-content" style="display: block;">
                <?php do_settings_sections('sip_calculator_settings_general'); ?>
            </div>

            <!-- Appearance Settings -->
            <div id="appearance_settings" class="tab-content" style="display: none;">
                <?php do_settings_sections('sip_calculator_settings_appearance'); ?>
            </div>

            <!-- Advanced Settings -->
            <div id="advanced_settings" class="tab-content" style="display: none;">
                <?php do_settings_sections('sip_calculator_settings_advanced'); ?>
            </div>

             <!-- Translation Settings -->
             <div id="translation_settings" class="tab-content" style="display: none;">
                <?php do_settings_sections('sip_calculator_settings_translation'); ?>
            </div>

            <?php submit_button(); ?>
        </form>
    </div>

    <!-- JavaScript to Switch Tabs -->
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const tabs = document.querySelectorAll(".nav-tab");
            const tabContents = document.querySelectorAll(".tab-content");

            tabs.forEach(tab => {
                tab.addEventListener("click", function(e) {
                    e.preventDefault();

                    // Remove active class from all tabs
                    tabs.forEach(t => t.classList.remove("nav-tab-active"));
                    tab.classList.add("nav-tab-active");

                    // Hide all tab contents
                    tabContents.forEach(content => content.style.display = "none");

                    // Show the selected tab content
                    const selectedTab = tab.getAttribute("data-tab");
                    document.getElementById(selectedTab).style.display = "block";
                });
            });
        });
    </script>
    <style>
        .tab-content { margin-top: 20px; }
        .nav-tab-wrapper { border-bottom: 1px solid #ccc; }
        .nav-tab-active { color: #0073aa; }
         /* Optional: Styling for the support banner */
         .support-banner-main{
            display: flex;
            gap: 20px;
         }
        .support-banner {
            background-color: #f8f9fa;
            border: 1px solid #ccc;
            padding: 15px;
            margin-bottom: 0;
            font-size: 16px;
        }

        .support-banner a {
            color: #0073aa;
        }
    </style>
    <?php
}

// Hook to initialize settings
add_action('admin_init', 'sip_register_settings');


function sip_register_settings() {
    // Define settings using key-value arrays with default values
    $general_fields = [
        
        'default_invested_amount' => ['label' => 'Default Invested Amount', 'type' => 'number'],
        'min_invested_amount' => ['label' => 'Minimum Invested Amount', 'type' => 'number'],
        'max_invested_amount' => ['label' => 'Maximum Invested Amount', 'type' => 'number'],
        'default_investment_period' => ['label' => 'Default Investment Period', 'type' => 'number'],
        'min_investment_period' => ['label' => 'Minimum Investment Period', 'type' => 'number'],
        'max_investment_period' => ['label' => 'Maximum Investment Period', 'type' => 'number']
       
    ];

    
    $translation_fields = [
         'sip_title' => ['label' => 'Calculator Title', 'type' => 'text'],
         'sip_currency_symbol' => ['label' => 'Currency Symbol', 'type' => 'text'],
         'invested_amount_label' => ['label' => 'Invested Amount Text', 'type' => 'text'],
         'investment_type_label' => ['label' => 'Investment Type Text', 'type' => 'text'],
         'investment_period_label' => ['label' => 'Investment Period Text', 'type' => 'text'],
         'expected_annual_return_label' => ['label' => 'Expected Anual Return Text', 'type' => 'text'],
         'adjust_Inflation_label' => ['label' => 'Adjust inflation Text', 'type' => 'text'],
        
     ];

    $appearance_fields = [
       
        'sip_title_color' => ['label' => 'Title Color', 'type' => 'color'],
        'sip_title_font' => ['label' => 'Title Font Size', 'type' => 'number'],
        'sip_slider_activ_color' => ['label' => 'Slider Active Color', 'type' => 'color'],
        'sip_slider_progress_color' => ['label' => 'Slider Progress Color', 'type' => 'color'],
        'sip_slider_thumb_back_color' => ['label' => 'Slider Thumb Back Color', 'type' => 'color'],
        'sip_expexted_amt_label_color' => ['label' => 'Expected Amount label  Color', 'type' => 'color'],
        'sip_time_back_color' => ['label' => 'Time Back Color', 'type' => 'color'],
        'sip_time_text_color' => ['label' => 'Time Text Color', 'type' => 'color'],
        'sip_result_head_back_color' => ['label' => 'Result Header Background Color', 'type' => 'color'],
        'sip_result_head_text_color' => ['label' => 'Result Header Text Color', 'type' => 'color'],
        'sip_result_body_bg_color' => ['label' => 'Result Body Background Color', 'type' => 'color'],
        'sip_result_body_text_color' => ['label' => 'Result Body Text Color', 'type' => 'color'],
        'sip_investamount_color' => ['label' => 'Chart Investment Color', 'type' => 'color'],
        'sip_profitamount_color' => ['label' => 'Chart Profile Color', 'type' => 'color'],
        'sip_result_body_hover_bg_color' => ['label' => 'Result Body Hover Background Color', 'type' => 'color'],
       
    ];

    $advanced_fields = [
        'sip_enable_chart' => ['label' => 'Enable Chart', 'type' => 'checkbox'],
        'sip_enable_table' => ['label' => 'Enable Table', 'type' => 'checkbox'],
        'sip_chart_type' => [
            'label' => 'Chart Type', 
            'type' => 'select', 
            'options' => [
                'doughnut_chart' => 'Doughnut Chart',
                'bar_chart' => 'Bar Chart',
                'polar_area_chart' => 'Polar Area Chart',
                'pie_chart' => 'Pie Chart'
            ]
        ],
        'default_expected_annual' => ['label' => 'Default Expected Annual Return(%)', 'type' => 'number'],
        'min_expected_annual' => ['label' => 'Minimum Expected Annual Return(%)', 'type' => 'number'],
        'max_expected_annual' => ['label' => 'Maximum Expected Annual Return(%)', 'type' => 'number']
       
    ];

    // Register sections and fields
    sip_register_section_fields('sip_calculator_settings_general', 'sip_general_section', 'General Settings', $general_fields);
    sip_register_section_fields('sip_calculator_settings_translation', 'sip_general_translation', 'Translation Settings', $translation_fields);
    sip_register_section_fields('sip_calculator_settings_appearance', 'sip_appearance_section', 'Appearance Settings', $appearance_fields);
    sip_register_section_fields('sip_calculator_settings_advanced', 'sip_advanced_section', 'Advanced Settings', $advanced_fields);
}

// Helper function to register sections and fields dynamically
function sip_register_section_fields($page, $section_id, $section_title, $fields) {
    add_settings_section(
        $section_id,
        $section_title,
        function() use ($section_title) { echo "<p>Configure the $section_title.</p>"; },
        $page
    );

        foreach ($fields as $field_key => $field_data) {
            // Prepare the args array
            $args = ['label_for' => $field_key, 'type' => $field_data['type']];

            // If the field type is 'select', add the 'options' array to the args
            if (isset($field_data['options']) && is_array($field_data['options'])) {
                $args['options'] = $field_data['options'];
            }

            // Register the setting
            register_setting('sip_settings_group', $field_key);

            // Add the settings field
            add_settings_field(
                $field_key,                 // Field ID
                $field_data['label'],       // Field label
                'sip_field_callback',       // Callback function to render the field
                $page,                      // Settings page
                $section_id,                // Section ID
                $args                       // Additional arguments, including 'options' if it's a select
            );
        }
    }


    
//callback function
    function sip_field_callback($args) {
        $field_id = $args['label_for'];
        $type = $args['type'];
        $value = sip_get_setting($field_id, ''); // Retrieve the saved value

        // Define the fields that should be disabled
        $disabled_fields = ['sip_currency_symbol',
                            'sip_title',
                            'invested_amount_label',
                            'investment_type_label',
                            'investment_period_label',
                            'expected_annual_return_label',
                            'adjust_Inflation_label',

                            ]; // Add field IDs to disable

        // Check if the field should be disabled
        $is_disabled = in_array($field_id, $disabled_fields);
        $disabled_attr = $is_disabled ? 'disabled' : '';
        
        $pro_version_url = "https://appcalculate.com/product/sip-calculator/";

        // Render the field based on its type
        if ($type === 'text' || $type === 'number' || $type === 'color') {
            echo "<input type='{$type}' id='{$field_id}' name='{$field_id}' value='" . esc_attr($value) . "' {$disabled_attr} />";
        } elseif ($type === 'select' && isset($args['options'])) {
            echo "<select id='{$field_id}' name='{$field_id}' {$disabled_attr}>";
            foreach ($args['options'] as $key => $label) {
                printf(
                    '<option value="%s" %s>%s</option>',
                    esc_attr($key),
                    selected($value, $key, false),
                    esc_html($label)
                );
            }
            echo "</select>";
        } elseif ($type === 'checkbox') {
            $checked = checked($value, '1', false); // Check if value is '1'
            echo "<input type='checkbox' id='{$field_id}' name='{$field_id}' value='1' {$checked} {$disabled_attr} />";
        }

        // Hidden input field to store value for disabled fields
        if ($is_disabled) {
            if ($type === 'checkbox') {
                echo "<input type='hidden' name='{$field_id}' value='" . esc_attr($value ? '1' : '') . "' />";
            } else {
                echo "<input type='hidden' name='{$field_id}' value='" . esc_attr($value) . "' />";
            }
            echo " <span style='color: black;'>This Option Available in <a href='{$pro_version_url}' target='_blank' text-decoration: underline;'>Pro Version</a></span>";
        }
    }
