<?php
if (!defined('ABSPATH')) exit;

class MimaMenu_Page_Restaurant_Profile {

    public function handle_post() {
        if (!mimamenu_user_can_manage_plugin()) {
            return;
        }

        if (empty($_POST['mimamenu_restaurant_profile_save'])) {
            return;
        }

        check_admin_referer('mimamenu_restaurant_profile_save', 'mimamenu_restaurant_profile_nonce');

        $raw_profile = isset($_POST['restaurant_profile']) && is_array($_POST['restaurant_profile']) ? map_deep(wp_unslash($_POST['restaurant_profile']), 'sanitize_text_field') : [];
        $profile = $this->sanitize_profile($raw_profile);
        update_option('mimamenu_restaurant_profile', $profile, false);

        $timezone = isset($_POST['mimamenu_timezone']) ? sanitize_text_field(wp_unslash($_POST['mimamenu_timezone'])) : '';
        if ($timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
            update_option('mimamenu_timezone', $timezone, false);
        }

        wp_safe_redirect(add_query_arg(['ezm_notice' => 'saved', 'tab' => isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'basic'], menu_page_url('mimamenu_restaurant_profile', false)));
        exit;
    }


    private function get_defaults() {
        return [
            'name'          => '',
            'business_type' => 'restaurant',
            'description'   => '',
            'logo_id'     => 0,
            'phone'       => '',
            'whatsapp'    => '',
            'email'       => '',
            'website'     => '',
            'address'     => '',
            'lat'         => '',
            'lng'         => '',
        ];
    }

    private function get_profile() {
        $saved = get_option('mimamenu_restaurant_profile', []);
        if (!is_array($saved)) {
            $saved = [];
        }

        return wp_parse_args($saved, $this->get_defaults());
    }


    private function get_business_type_options() {
        return [
            'restaurant'       => __('Restaurant', 'mima-menu-builder'),
            'cafe'             => __('Cafe / Coffee Shop', 'mima-menu-builder'),
            'cafeteria'        => __('Cafeteria', 'mima-menu-builder'),
            'fast_food'        => __('Fast Food', 'mima-menu-builder'),
            'food_truck'       => __('Food Truck', 'mima-menu-builder'),
            'bakery'           => __('Bakery', 'mima-menu-builder'),
            'dessert_shop'     => __('Dessert Shop', 'mima-menu-builder'),
            'ice_cream_shop'   => __('Ice Cream Shop', 'mima-menu-builder'),
            'juice_bar'        => __('Juice Bar', 'mima-menu-builder'),
            'tea_house'        => __('Tea House', 'mima-menu-builder'),
            'cloud_kitchen'    => __('Cloud Kitchen', 'mima-menu-builder'),
            'catering'         => __('Catering', 'mima-menu-builder'),
            'hotel_restaurant' => __('Hotel Restaurant', 'mima-menu-builder'),
            'food_court_stall' => __('Food Court Stall', 'mima-menu-builder'),
            'home_kitchen'     => __('Home Kitchen', 'mima-menu-builder'),
            'other'            => __('Other', 'mima-menu-builder'),
        ];
    }

    private function get_current_timezone() {
        if (class_exists('MimaMenu_Working_Hours') && is_callable(['MimaMenu_Working_Hours', 'get_timezone_string'])) {
            return MimaMenu_Working_Hours::get_timezone_string();
        }

        $timezone = get_option('mimamenu_timezone', '');
        if (is_string($timezone) && $timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
            return $timezone;
        }

        $wp_timezone = wp_timezone_string();
        return $wp_timezone ? $wp_timezone : 'UTC';
    }

    private function get_country_name($country_code) {
        $countries = [
            'AD' => __('Andorra', 'mima-menu-builder'),
            'AE' => __('United Arab Emirates', 'mima-menu-builder'),
            'AF' => __('Afghanistan', 'mima-menu-builder'),
            'AG' => __('Antigua and Barbuda', 'mima-menu-builder'),
            'AI' => __('Anguilla', 'mima-menu-builder'),
            'AL' => __('Albania', 'mima-menu-builder'),
            'AM' => __('Armenia', 'mima-menu-builder'),
            'AO' => __('Angola', 'mima-menu-builder'),
            'AQ' => __('Antarctica', 'mima-menu-builder'),
            'AR' => __('Argentina', 'mima-menu-builder'),
            'AS' => __('American Samoa', 'mima-menu-builder'),
            'AT' => __('Austria', 'mima-menu-builder'),
            'AU' => __('Australia', 'mima-menu-builder'),
            'AW' => __('Aruba', 'mima-menu-builder'),
            'AX' => __('Åland Islands', 'mima-menu-builder'),
            'AZ' => __('Azerbaijan', 'mima-menu-builder'),
            'BA' => __('Bosnia and Herzegovina', 'mima-menu-builder'),
            'BB' => __('Barbados', 'mima-menu-builder'),
            'BD' => __('Bangladesh', 'mima-menu-builder'),
            'BE' => __('Belgium', 'mima-menu-builder'),
            'BF' => __('Burkina Faso', 'mima-menu-builder'),
            'BG' => __('Bulgaria', 'mima-menu-builder'),
            'BH' => __('Bahrain', 'mima-menu-builder'),
            'BI' => __('Burundi', 'mima-menu-builder'),
            'BJ' => __('Benin', 'mima-menu-builder'),
            'BL' => __('Saint Barthélemy', 'mima-menu-builder'),
            'BM' => __('Bermuda', 'mima-menu-builder'),
            'BN' => __('Brunei Darussalam', 'mima-menu-builder'),
            'BO' => __('Bolivia', 'mima-menu-builder'),
            'BQ' => __('Bonaire, Sint Eustatius and Saba', 'mima-menu-builder'),
            'BR' => __('Brazil', 'mima-menu-builder'),
            'BS' => __('Bahamas', 'mima-menu-builder'),
            'BT' => __('Bhutan', 'mima-menu-builder'),
            'BV' => __('Bouvet Island', 'mima-menu-builder'),
            'BW' => __('Botswana', 'mima-menu-builder'),
            'BY' => __('Belarus', 'mima-menu-builder'),
            'BZ' => __('Belize', 'mima-menu-builder'),
            'CA' => __('Canada', 'mima-menu-builder'),
            'CC' => __('Cocos (Keeling) Islands', 'mima-menu-builder'),
            'CD' => __('Congo, The Democratic Republic of the', 'mima-menu-builder'),
            'CF' => __('Central African Republic', 'mima-menu-builder'),
            'CG' => __('Congo', 'mima-menu-builder'),
            'CH' => __('Switzerland', 'mima-menu-builder'),
            'CI' => __('Côte d\'Ivoire', 'mima-menu-builder'),
            'CK' => __('Cook Islands', 'mima-menu-builder'),
            'CL' => __('Chile', 'mima-menu-builder'),
            'CM' => __('Cameroon', 'mima-menu-builder'),
            'CN' => __('China', 'mima-menu-builder'),
            'CO' => __('Colombia', 'mima-menu-builder'),
            'CR' => __('Costa Rica', 'mima-menu-builder'),
            'CU' => __('Cuba', 'mima-menu-builder'),
            'CV' => __('Cabo Verde', 'mima-menu-builder'),
            'CW' => __('Curaçao', 'mima-menu-builder'),
            'CX' => __('Christmas Island', 'mima-menu-builder'),
            'CY' => __('Cyprus', 'mima-menu-builder'),
            'CZ' => __('Czechia', 'mima-menu-builder'),
            'DE' => __('Germany', 'mima-menu-builder'),
            'DJ' => __('Djibouti', 'mima-menu-builder'),
            'DK' => __('Denmark', 'mima-menu-builder'),
            'DM' => __('Dominica', 'mima-menu-builder'),
            'DO' => __('Dominican Republic', 'mima-menu-builder'),
            'DZ' => __('Algeria', 'mima-menu-builder'),
            'EC' => __('Ecuador', 'mima-menu-builder'),
            'EE' => __('Estonia', 'mima-menu-builder'),
            'EG' => __('Egypt', 'mima-menu-builder'),
            'EH' => __('Western Sahara', 'mima-menu-builder'),
            'ER' => __('Eritrea', 'mima-menu-builder'),
            'ES' => __('Spain', 'mima-menu-builder'),
            'ET' => __('Ethiopia', 'mima-menu-builder'),
            'FI' => __('Finland', 'mima-menu-builder'),
            'FJ' => __('Fiji', 'mima-menu-builder'),
            'FK' => __('Falkland Islands (Malvinas)', 'mima-menu-builder'),
            'FM' => __('Micronesia, Federated States of', 'mima-menu-builder'),
            'FO' => __('Faroe Islands', 'mima-menu-builder'),
            'FR' => __('France', 'mima-menu-builder'),
            'GA' => __('Gabon', 'mima-menu-builder'),
            'GB' => __('United Kingdom', 'mima-menu-builder'),
            'GD' => __('Grenada', 'mima-menu-builder'),
            'GE' => __('Georgia', 'mima-menu-builder'),
            'GF' => __('French Guiana', 'mima-menu-builder'),
            'GG' => __('Guernsey', 'mima-menu-builder'),
            'GH' => __('Ghana', 'mima-menu-builder'),
            'GI' => __('Gibraltar', 'mima-menu-builder'),
            'GL' => __('Greenland', 'mima-menu-builder'),
            'GM' => __('Gambia', 'mima-menu-builder'),
            'GN' => __('Guinea', 'mima-menu-builder'),
            'GP' => __('Guadeloupe', 'mima-menu-builder'),
            'GQ' => __('Equatorial Guinea', 'mima-menu-builder'),
            'GR' => __('Greece', 'mima-menu-builder'),
            'GS' => __('South Georgia and the South Sandwich Islands', 'mima-menu-builder'),
            'GT' => __('Guatemala', 'mima-menu-builder'),
            'GU' => __('Guam', 'mima-menu-builder'),
            'GW' => __('Guinea-Bissau', 'mima-menu-builder'),
            'GY' => __('Guyana', 'mima-menu-builder'),
            'HK' => __('Hong Kong', 'mima-menu-builder'),
            'HM' => __('Heard Island and McDonald Islands', 'mima-menu-builder'),
            'HN' => __('Honduras', 'mima-menu-builder'),
            'HR' => __('Croatia', 'mima-menu-builder'),
            'HT' => __('Haiti', 'mima-menu-builder'),
            'HU' => __('Hungary', 'mima-menu-builder'),
            'ID' => __('Indonesia', 'mima-menu-builder'),
            'IE' => __('Ireland', 'mima-menu-builder'),
            'IL' => __('Israel', 'mima-menu-builder'),
            'IM' => __('Isle of Man', 'mima-menu-builder'),
            'IN' => __('India', 'mima-menu-builder'),
            'IO' => __('British Indian Ocean Territory', 'mima-menu-builder'),
            'IQ' => __('Iraq', 'mima-menu-builder'),
            'IR' => __('Iran', 'mima-menu-builder'),
            'IS' => __('Iceland', 'mima-menu-builder'),
            'IT' => __('Italy', 'mima-menu-builder'),
            'JE' => __('Jersey', 'mima-menu-builder'),
            'JM' => __('Jamaica', 'mima-menu-builder'),
            'JO' => __('Jordan', 'mima-menu-builder'),
            'JP' => __('Japan', 'mima-menu-builder'),
            'KE' => __('Kenya', 'mima-menu-builder'),
            'KG' => __('Kyrgyzstan', 'mima-menu-builder'),
            'KH' => __('Cambodia', 'mima-menu-builder'),
            'KI' => __('Kiribati', 'mima-menu-builder'),
            'KM' => __('Comoros', 'mima-menu-builder'),
            'KN' => __('Saint Kitts and Nevis', 'mima-menu-builder'),
            'KP' => __('North Korea', 'mima-menu-builder'),
            'KR' => __('South Korea', 'mima-menu-builder'),
            'KW' => __('Kuwait', 'mima-menu-builder'),
            'KY' => __('Cayman Islands', 'mima-menu-builder'),
            'KZ' => __('Kazakhstan', 'mima-menu-builder'),
            'LA' => __('Laos', 'mima-menu-builder'),
            'LB' => __('Lebanon', 'mima-menu-builder'),
            'LC' => __('Saint Lucia', 'mima-menu-builder'),
            'LI' => __('Liechtenstein', 'mima-menu-builder'),
            'LK' => __('Sri Lanka', 'mima-menu-builder'),
            'LR' => __('Liberia', 'mima-menu-builder'),
            'LS' => __('Lesotho', 'mima-menu-builder'),
            'LT' => __('Lithuania', 'mima-menu-builder'),
            'LU' => __('Luxembourg', 'mima-menu-builder'),
            'LV' => __('Latvia', 'mima-menu-builder'),
            'LY' => __('Libya', 'mima-menu-builder'),
            'MA' => __('Morocco', 'mima-menu-builder'),
            'MC' => __('Monaco', 'mima-menu-builder'),
            'MD' => __('Moldova', 'mima-menu-builder'),
            'ME' => __('Montenegro', 'mima-menu-builder'),
            'MF' => __('Saint Martin (French part)', 'mima-menu-builder'),
            'MG' => __('Madagascar', 'mima-menu-builder'),
            'MH' => __('Marshall Islands', 'mima-menu-builder'),
            'MK' => __('North Macedonia', 'mima-menu-builder'),
            'ML' => __('Mali', 'mima-menu-builder'),
            'MM' => __('Myanmar', 'mima-menu-builder'),
            'MN' => __('Mongolia', 'mima-menu-builder'),
            'MO' => __('Macao', 'mima-menu-builder'),
            'MP' => __('Northern Mariana Islands', 'mima-menu-builder'),
            'MQ' => __('Martinique', 'mima-menu-builder'),
            'MR' => __('Mauritania', 'mima-menu-builder'),
            'MS' => __('Montserrat', 'mima-menu-builder'),
            'MT' => __('Malta', 'mima-menu-builder'),
            'MU' => __('Mauritius', 'mima-menu-builder'),
            'MV' => __('Maldives', 'mima-menu-builder'),
            'MW' => __('Malawi', 'mima-menu-builder'),
            'MX' => __('Mexico', 'mima-menu-builder'),
            'MY' => __('Malaysia', 'mima-menu-builder'),
            'MZ' => __('Mozambique', 'mima-menu-builder'),
            'NA' => __('Namibia', 'mima-menu-builder'),
            'NC' => __('New Caledonia', 'mima-menu-builder'),
            'NE' => __('Niger', 'mima-menu-builder'),
            'NF' => __('Norfolk Island', 'mima-menu-builder'),
            'NG' => __('Nigeria', 'mima-menu-builder'),
            'NI' => __('Nicaragua', 'mima-menu-builder'),
            'NL' => __('Netherlands', 'mima-menu-builder'),
            'NO' => __('Norway', 'mima-menu-builder'),
            'NP' => __('Nepal', 'mima-menu-builder'),
            'NR' => __('Nauru', 'mima-menu-builder'),
            'NU' => __('Niue', 'mima-menu-builder'),
            'NZ' => __('New Zealand', 'mima-menu-builder'),
            'OM' => __('Oman', 'mima-menu-builder'),
            'PA' => __('Panama', 'mima-menu-builder'),
            'PE' => __('Peru', 'mima-menu-builder'),
            'PF' => __('French Polynesia', 'mima-menu-builder'),
            'PG' => __('Papua New Guinea', 'mima-menu-builder'),
            'PH' => __('Philippines', 'mima-menu-builder'),
            'PK' => __('Pakistan', 'mima-menu-builder'),
            'PL' => __('Poland', 'mima-menu-builder'),
            'PM' => __('Saint Pierre and Miquelon', 'mima-menu-builder'),
            'PN' => __('Pitcairn', 'mima-menu-builder'),
            'PR' => __('Puerto Rico', 'mima-menu-builder'),
            'PS' => __('Palestine, State of', 'mima-menu-builder'),
            'PT' => __('Portugal', 'mima-menu-builder'),
            'PW' => __('Palau', 'mima-menu-builder'),
            'PY' => __('Paraguay', 'mima-menu-builder'),
            'QA' => __('Qatar', 'mima-menu-builder'),
            'RE' => __('Réunion', 'mima-menu-builder'),
            'RO' => __('Romania', 'mima-menu-builder'),
            'RS' => __('Serbia', 'mima-menu-builder'),
            'RU' => __('Russian Federation', 'mima-menu-builder'),
            'RW' => __('Rwanda', 'mima-menu-builder'),
            'SA' => __('Saudi Arabia', 'mima-menu-builder'),
            'SB' => __('Solomon Islands', 'mima-menu-builder'),
            'SC' => __('Seychelles', 'mima-menu-builder'),
            'SD' => __('Sudan', 'mima-menu-builder'),
            'SE' => __('Sweden', 'mima-menu-builder'),
            'SG' => __('Singapore', 'mima-menu-builder'),
            'SH' => __('Saint Helena, Ascension and Tristan da Cunha', 'mima-menu-builder'),
            'SI' => __('Slovenia', 'mima-menu-builder'),
            'SJ' => __('Svalbard and Jan Mayen', 'mima-menu-builder'),
            'SK' => __('Slovakia', 'mima-menu-builder'),
            'SL' => __('Sierra Leone', 'mima-menu-builder'),
            'SM' => __('San Marino', 'mima-menu-builder'),
            'SN' => __('Senegal', 'mima-menu-builder'),
            'SO' => __('Somalia', 'mima-menu-builder'),
            'SR' => __('Suriname', 'mima-menu-builder'),
            'SS' => __('South Sudan', 'mima-menu-builder'),
            'ST' => __('Sao Tome and Principe', 'mima-menu-builder'),
            'SV' => __('El Salvador', 'mima-menu-builder'),
            'SX' => __('Sint Maarten (Dutch part)', 'mima-menu-builder'),
            'SY' => __('Syria', 'mima-menu-builder'),
            'SZ' => __('Eswatini', 'mima-menu-builder'),
            'TC' => __('Turks and Caicos Islands', 'mima-menu-builder'),
            'TD' => __('Chad', 'mima-menu-builder'),
            'TF' => __('French Southern Territories', 'mima-menu-builder'),
            'TG' => __('Togo', 'mima-menu-builder'),
            'TH' => __('Thailand', 'mima-menu-builder'),
            'TJ' => __('Tajikistan', 'mima-menu-builder'),
            'TK' => __('Tokelau', 'mima-menu-builder'),
            'TL' => __('Timor-Leste', 'mima-menu-builder'),
            'TM' => __('Turkmenistan', 'mima-menu-builder'),
            'TN' => __('Tunisia', 'mima-menu-builder'),
            'TO' => __('Tonga', 'mima-menu-builder'),
            'TR' => __('Türkiye', 'mima-menu-builder'),
            'TT' => __('Trinidad and Tobago', 'mima-menu-builder'),
            'TV' => __('Tuvalu', 'mima-menu-builder'),
            'TW' => __('Taiwan', 'mima-menu-builder'),
            'TZ' => __('Tanzania', 'mima-menu-builder'),
            'UA' => __('Ukraine', 'mima-menu-builder'),
            'UG' => __('Uganda', 'mima-menu-builder'),
            'UM' => __('United States Minor Outlying Islands', 'mima-menu-builder'),
            'US' => __('United States', 'mima-menu-builder'),
            'UY' => __('Uruguay', 'mima-menu-builder'),
            'UZ' => __('Uzbekistan', 'mima-menu-builder'),
            'VA' => __('Holy See (Vatican City State)', 'mima-menu-builder'),
            'VC' => __('Saint Vincent and the Grenadines', 'mima-menu-builder'),
            'VE' => __('Venezuela', 'mima-menu-builder'),
            'VG' => __('Virgin Islands, British', 'mima-menu-builder'),
            'VI' => __('Virgin Islands, U.S.', 'mima-menu-builder'),
            'VN' => __('Vietnam', 'mima-menu-builder'),
            'VU' => __('Vanuatu', 'mima-menu-builder'),
            'WF' => __('Wallis and Futuna', 'mima-menu-builder'),
            'WS' => __('Samoa', 'mima-menu-builder'),
            'YE' => __('Yemen', 'mima-menu-builder'),
            'YT' => __('Mayotte', 'mima-menu-builder'),
            'ZA' => __('South Africa', 'mima-menu-builder'),
            'ZM' => __('Zambia', 'mima-menu-builder'),
            'ZW' => __('Zimbabwe', 'mima-menu-builder'),
        ];

        return isset($countries[$country_code]) ? $countries[$country_code] : $country_code;
    }

    private function get_timezone_label($timezone) {
        if ($timezone === 'UTC') {
            return __('UTC', 'mima-menu-builder');
        }

        $city = $timezone;
        if (strpos($timezone, '/') !== false) {
            $parts = explode('/', $timezone);
            $city = end($parts);
        }
        $city = str_replace('_', ' ', (string) $city);

        try {
            $location = timezone_location_get(new DateTimeZone($timezone));
            $country_code = isset($location['country_code']) ? (string) $location['country_code'] : '';
            $country = ($country_code !== '' && $country_code !== '??') ? $this->get_country_name($country_code) : '';
        } catch (Exception $e) {
            $country = '';
        }

        if ($country !== '' && strcasecmp($country, $city) === 0) {
            return $country;
        }

        if ($country !== '') {
            return sprintf('%s — %s', $country, $city);
        }

        return $city;
    }

    private function get_timezone_options() {
        $options = [];
        foreach (timezone_identifiers_list() as $timezone) {
            $options[] = [
                'value' => $timezone,
                'label' => $this->get_timezone_label($timezone),
                'search' => strtolower($this->get_timezone_label($timezone) . ' ' . str_replace('_', ' ', $timezone)),
            ];
        }

        usort($options, function($a, $b) {
            return strcasecmp($a['label'], $b['label']);
        });

        return $options;
    }

    private function sanitize_profile($raw) {
        $profile = $this->get_profile();

        if (isset($raw['name'])) {
            $profile['name'] = sanitize_text_field(wp_unslash($raw['name']));
        }
        if (isset($raw['business_type'])) {
            $business_type = sanitize_key(wp_unslash($raw['business_type']));
            $profile['business_type'] = array_key_exists($business_type, $this->get_business_type_options()) ? $business_type : 'other';
        }
        if (isset($raw['description'])) {
            $profile['description'] = sanitize_textarea_field(wp_unslash($raw['description']));
        }
        if (isset($raw['logo_id'])) {
            $profile['logo_id'] = absint($raw['logo_id']);
        }
        if (isset($raw['phone'])) {
            $profile['phone'] = sanitize_text_field(wp_unslash($raw['phone']));
        }
        if (isset($raw['whatsapp'])) {
            $profile['whatsapp'] = sanitize_text_field(wp_unslash($raw['whatsapp']));
        }
        if (isset($raw['email'])) {
            $profile['email'] = sanitize_email(wp_unslash($raw['email']));
        }
        if (isset($raw['website'])) {
            $profile['website'] = esc_url_raw(wp_unslash($raw['website']));
        }
        if (isset($raw['address'])) {
            $profile['address'] = sanitize_textarea_field(wp_unslash($raw['address']));
        }
        if (isset($raw['lat'])) {
            $profile['lat'] = sanitize_text_field(wp_unslash($raw['lat']));
        }
        if (isset($raw['lng'])) {
            $profile['lng'] = sanitize_text_field(wp_unslash($raw['lng']));
        }

        if ($profile['lat'] !== '' && !is_numeric($profile['lat'])) {
            $profile['lat'] = '';
        }
        if ($profile['lng'] !== '' && !is_numeric($profile['lng'])) {
            $profile['lng'] = '';
        }

        if ($profile['lat'] !== '') {
            $profile['lat'] = (string) max(-90, min(90, (float) $profile['lat']));
        }
        if ($profile['lng'] !== '') {
            $profile['lng'] = (string) max(-180, min(180, (float) $profile['lng']));
        }

        return $profile;
    }

    private function get_profile_tabs() {
        return [
            'basic' => __('Basic Info', 'mima-menu-builder'),
            'location' => __('Location', 'mima-menu-builder'),
            'timezone' => __('Timezone', 'mima-menu-builder'),
            'languages' => __('Languages', 'mima-menu-builder'),
            'currency' => __('Currency', 'mima-menu-builder'),
        ];
    }

    private function get_active_tab() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only profile tab parameter.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'basic';
        $tabs = $this->get_profile_tabs();
        return isset($tabs[$tab]) ? $tab : 'basic';
    }

    private function render_profile_tabs($active_tab) {
        $base_url = menu_page_url('mimamenu_restaurant_profile', false);
        echo '<div class="em-profile-tabs nav-tab-wrapper">';
        foreach ($this->get_profile_tabs() as $key => $label) {
            $class = 'nav-tab' . ($active_tab === $key ? ' nav-tab-active' : '');
            echo '<a class="' . esc_attr($class) . '" href="' . esc_url(add_query_arg('tab', $key, $base_url)) . '">' . esc_html($label) . '</a>';
        }
        echo '</div>';
    }

    private function render_profile_save_button($active_tab) {
        if (in_array($active_tab, ['languages', 'currency'], true)) {
            return;
        }
        echo '<button type="submit" form="em-restaurant-profile-form" class="em-btn em-btn-primary">' . esc_html__('Save', 'mima-menu-builder') . '</button>';
    }

    private function render_basic_tab($profile, $logo_url) {
        ?>
        <form method="post" id="em-restaurant-profile-form">
            <?php wp_nonce_field('mimamenu_restaurant_profile_save', 'mimamenu_restaurant_profile_nonce'); ?>
            <input type="hidden" name="mimamenu_restaurant_profile_save" value="1">

            <div class="mimamenu-card">
                <div class="mimamenu-card-title"><?php echo esc_html__('Basic Info', 'mima-menu-builder'); ?></div>

                <div class="em-basic-top-row">
                    <div class="em-field em-field-logo">
                        <label><?php echo esc_html__('Logo', 'mima-menu-builder'); ?></label>
                        <div class="em-logo-picker">
                            <input type="hidden" name="restaurant_profile[logo_id]" id="em-restaurant-logo-id" value="<?php echo esc_attr((string) $profile['logo_id']); ?>">
                            <div class="em-logo-preview <?php echo $logo_url ? 'has-image' : ''; ?>" id="em-restaurant-logo-preview">
                                <?php if ($logo_url): ?>
                                    <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr__('Business logo', 'mima-menu-builder'); ?>">
                                <?php else: ?>
                                    <span><?php echo esc_html__('No logo selected', 'mima-menu-builder'); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="em-logo-actions">
                                <button type="button" class="em-logo-btn em-logo-btn-upload" id="em-restaurant-logo-upload"><?php echo esc_html__('Upload logo', 'mima-menu-builder'); ?></button>
                                <button type="button" class="em-logo-btn em-logo-btn-remove<?php echo $logo_url ? '' : ' is-hidden'; ?>" id="em-restaurant-logo-remove"><?php echo esc_html__('Remove', 'mima-menu-builder'); ?></button>
                            </div>
                        </div>
                    </div>

                    <div class="em-basic-info-fields">
                        <div class="em-field em-field-name">
                            <label for="em-restaurant-name"><?php echo esc_html__('Business Name', 'mima-menu-builder'); ?></label>
                            <input id="em-restaurant-name" class="regular-text" type="text" name="restaurant_profile[name]" value="<?php echo esc_attr($profile['name']); ?>" placeholder="<?php echo esc_attr__('Business name', 'mima-menu-builder'); ?>">
                        </div>

                        <div class="em-field em-field-business-type">
                            <label for="em-restaurant-business-type"><?php echo esc_html__('Business Type', 'mima-menu-builder'); ?></label>
                            <select id="em-restaurant-business-type" name="restaurant_profile[business_type]">
                                <?php foreach ($this->get_business_type_options() as $type_key => $type_label): ?>
                                    <option value="<?php echo esc_attr($type_key); ?>" <?php selected($profile['business_type'], $type_key); ?>><?php echo esc_html($type_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="em-field-hint"><?php echo esc_html__('This helps optimize your menu layout and labels inside the plugin.', 'mima-menu-builder'); ?></p>
                        </div>

                        <div class="em-field em-field-description">
                            <label for="em-restaurant-description"><?php echo esc_html__('Short Description', 'mima-menu-builder'); ?></label>
                            <textarea id="em-restaurant-description" name="restaurant_profile[description]" rows="4" placeholder="<?php echo esc_attr__('Short description about your business', 'mima-menu-builder'); ?>"><?php echo esc_textarea($profile['description']); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mimamenu-card">
                <div class="mimamenu-card-title"><?php echo esc_html__('Contact Info', 'mima-menu-builder'); ?></div>

                <div class="em-form-grid em-form-grid-2">
                    <div class="em-field">
                        <label for="em-restaurant-phone"><?php echo esc_html__('Phone', 'mima-menu-builder'); ?></label>
                        <input id="em-restaurant-phone" class="regular-text" type="text" name="restaurant_profile[phone]" value="<?php echo esc_attr($profile['phone']); ?>" placeholder="<?php echo esc_attr__('Phone number', 'mima-menu-builder'); ?>">
                    </div>

                    <div class="em-field">
                        <label for="em-restaurant-whatsapp"><?php echo esc_html__('WhatsApp', 'mima-menu-builder'); ?></label>
                        <input id="em-restaurant-whatsapp" class="regular-text" type="text" name="restaurant_profile[whatsapp]" value="<?php echo esc_attr($profile['whatsapp']); ?>" placeholder="<?php echo esc_attr__('WhatsApp number', 'mima-menu-builder'); ?>">
                    </div>

                    <div class="em-field">
                        <label for="em-restaurant-email"><?php echo esc_html__('Email', 'mima-menu-builder'); ?></label>
                        <input id="em-restaurant-email" class="regular-text" type="email" name="restaurant_profile[email]" value="<?php echo esc_attr($profile['email']); ?>" placeholder="<?php echo esc_attr__('Email address', 'mima-menu-builder'); ?>">
                    </div>

                    <div class="em-field">
                        <label for="em-restaurant-website"><?php echo esc_html__('Website', 'mima-menu-builder'); ?></label>
                        <input id="em-restaurant-website" class="regular-text" type="url" name="restaurant_profile[website]" value="<?php echo esc_attr($profile['website']); ?>" placeholder="<?php echo esc_attr__('Website URL', 'mima-menu-builder'); ?>">
                    </div>
                </div>
            </div>
        </form>
        <?php
    }

    private function render_location_tab($profile) {
        ?>
        <form method="post" id="em-restaurant-profile-form">
            <?php wp_nonce_field('mimamenu_restaurant_profile_save', 'mimamenu_restaurant_profile_nonce'); ?>
            <input type="hidden" name="mimamenu_restaurant_profile_save" value="1">

            <div class="mimamenu-card em-location-card">
                <div class="mimamenu-card-title"><?php echo esc_html__('Address & Location', 'mima-menu-builder'); ?></div>

                <div class="em-field">
                    <label for="em-restaurant-address"><?php echo esc_html__('Full Address', 'mima-menu-builder'); ?></label>
                    <textarea id="em-restaurant-address" name="restaurant_profile[address]" rows="3" placeholder="<?php echo esc_attr__('Full address', 'mima-menu-builder'); ?>"><?php echo esc_textarea($profile['address']); ?></textarea>
                </div>

                <input id="em-restaurant-lat" type="hidden" name="restaurant_profile[lat]" value="<?php echo esc_attr($profile['lat']); ?>">
                <input id="em-restaurant-lng" type="hidden" name="restaurant_profile[lng]" value="<?php echo esc_attr($profile['lng']); ?>">

                <div class="em-map-toolbar">
                    <button type="button" class="button button-secondary" id="em-locate-me"><?php echo esc_html__('Locate me', 'mima-menu-builder'); ?></button>
                    <span class="em-map-status" id="em-map-status"><?php echo esc_html__('Click on the map or drag the marker to set the exact business location.', 'mima-menu-builder'); ?></span>
                </div>

                <div class="em-map-wrap">
                    <div id="em-restaurant-map" class="em-restaurant-map" aria-label="<?php echo esc_attr__('Business location map', 'mima-menu-builder'); ?>"></div>
                </div>
            </div>
        </form>
        <?php
    }

    private function render_timezone_tab($current_timezone, $timezone_options) {
        ?>
        <form method="post" id="em-restaurant-profile-form">
            <?php wp_nonce_field('mimamenu_restaurant_profile_save', 'mimamenu_restaurant_profile_nonce'); ?>
            <input type="hidden" name="mimamenu_restaurant_profile_save" value="1">

            <div class="mimamenu-card em-timezone-card">
                <div class="mimamenu-card-title"><?php echo esc_html__('Timezone', 'mima-menu-builder'); ?></div>

                <div class="em-field em-timezone-field">
                    <label for="em-restaurant-timezone-search"><?php echo esc_html__('Country / Timezone', 'mima-menu-builder'); ?></label>
                    <div class="em-timezone-combobox" id="em-restaurant-timezone-combobox">
                        <input id="em-restaurant-timezone-search" class="regular-text em-timezone-search" type="text" value="<?php echo esc_attr($this->get_timezone_label($current_timezone)); ?>" placeholder="<?php echo esc_attr__('Search country or timezone', 'mima-menu-builder'); ?>" autocomplete="off" aria-expanded="false" aria-controls="em-restaurant-timezone-menu">
                        <input id="em-restaurant-timezone" type="hidden" name="mimamenu_timezone" value="<?php echo esc_attr($current_timezone); ?>">
                        <div class="em-timezone-menu" id="em-restaurant-timezone-menu" role="listbox">
                            <?php foreach ($timezone_options as $timezone_option): ?>
                                <button type="button" class="em-timezone-option<?php echo $current_timezone === $timezone_option['value'] ? ' is-selected' : ''; ?>" data-value="<?php echo esc_attr($timezone_option['value']); ?>" data-label="<?php echo esc_attr($timezone_option['label']); ?>" data-search="<?php echo esc_attr($timezone_option['search']); ?>" role="option" aria-selected="<?php echo $current_timezone === $timezone_option['value'] ? 'true' : 'false'; ?>">
                                    <?php echo esc_html($timezone_option['label']); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="em-timezone-selected" id="em-timezone-selected">
                        <span class="em-timezone-selected-label"><?php echo esc_html__('Selected timezone', 'mima-menu-builder'); ?></span>
                        <strong><?php echo esc_html($this->get_timezone_label($current_timezone)); ?></strong>
                        <code><?php echo esc_html($current_timezone); ?></code>
                    </div>
                </div>
            </div>
        </form>
        <?php
    }

    private function render_languages_tab() {
        require MIMAMENU_PATH . 'includes/languages-page.php';
    }

    private function render_currency_tab() {
        $active_currencies = get_option('mimamenu_active_currencies', ['USD']);
        if (empty($active_currencies) || !is_array($active_currencies)) {
            $active_currencies = ['USD'];
        }

        $currencies = json_decode(file_get_contents(MIMAMENU_PATH . 'assets/currencies.json'), true);
        if (!is_array($currencies)) {
            $currencies = [];
        }
        ?>
        <div class="mimamenu-box em-profile-embedded-box">
            <h1><?php echo esc_html__('Manage Menu Currency', 'mima-menu-builder'); ?></h1>

            <form method="post" id="currency-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ezm_save_currencies">
                <input type="hidden" name="mimamenu_redirect_to_profile" value="1">
                <?php wp_nonce_field('ezm_save_currencies'); ?>

                <label for="currency_select" style="margin-bottom:8px;display:block;"><strong><?php echo esc_html__('Active Currencies', 'mima-menu-builder'); ?></strong></label>

                <div class="mimamenu-actions-row">
                    <select id="currency_select" class="mimamenu-select">
                        <option value=""><?php echo esc_html__('Search or select a currency', 'mima-menu-builder'); ?></option>
                        <?php foreach ($currencies as $code => $name): ?>
                            <option value="<?php echo esc_attr($code); ?>">
                                <?php echo esc_html($code . ' — ' . $name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="mimamenu-btn-primary" id="add_currency" disabled><?php echo esc_html__('Add', 'mima-menu-builder'); ?></button>
                </div>

                <div id="active-currencies-list" style="margin-bottom:10px;">
                    <?php foreach ((array) $active_currencies as $currency): ?>
                        <div class="mimamenu-currency-row">
                            <span><?php $name = $currencies[$currency] ?? ''; echo esc_html(trim($currency . ' — ' . $name, ' —')); ?></span>
                            <input type="hidden" name="mimamenu_active_currencies[]" value="<?php echo esc_attr($currency); ?>">
                            <button type="button" class="mimamenu-btn-outline remove-currency-btn"><?php echo esc_html__('Remove', 'mima-menu-builder'); ?></button>
                        </div>
                    <?php endforeach; ?>
                </div>

                <span id="em-curr-save-status" class="em-inline-status" aria-live="polite" style="display:block;margin:6px 0 0;color:#6b7280;"></span>

                <div class="mimamenu-help-text" style="color:#70819b; font-size:12px; margin-top:6px; line-height:1.4;">
                    <?php echo esc_html__('Search, add, remove, or drag to reorder currencies. The first currency is the default.', 'mima-menu-builder'); ?>
                </div>

                <button type="submit" class="mimamenu-btn-green"><?php echo esc_html__('Save Currency', 'mima-menu-builder'); ?></button>
            </form>
        </div>
        <?php
    }

    public function render() {
        if (!mimamenu_user_can_manage_plugin()) {
            echo '<div class="notice notice-error"><p>Access denied.</p></div>';
            return;
        }

        $profile = $this->get_profile();
        $logo_url = $profile['logo_id'] ? wp_get_attachment_image_url((int) $profile['logo_id'], 'medium') : '';
        $current_timezone = $this->get_current_timezone();
        $timezone_options = $this->get_timezone_options();
        $active_tab = $this->get_active_tab();
        ?>
        <div class="wrap mimamenu-page-wrap mimamenu-restaurant-profile-page">
            <div class="mimamenu-page-header">
                <div>
                    <h1 class="mimamenu-page-title"><?php echo esc_html__('Business Profile', 'mima-menu-builder'); ?></h1>
                    <div class="mimamenu-subhint"><?php echo esc_html__('Set your main business information, contact details, timezone, languages, currency, and location.', 'mima-menu-builder'); ?></div>
                </div>
                <div class="mimamenu-toolbar">
                    <?php $this->render_profile_save_button($active_tab); ?>
                </div>
            </div>

            <?php $this->render_profile_tabs($active_tab); ?>

            <div class="em-profile-tab-panel em-profile-tab-<?php echo esc_attr($active_tab); ?>">
                <?php
                if ($active_tab === 'basic') {
                    $this->render_basic_tab($profile, $logo_url);
                } elseif ($active_tab === 'location') {
                    $this->render_location_tab($profile);
                } elseif ($active_tab === 'timezone') {
                    $this->render_timezone_tab($current_timezone, $timezone_options);
                } elseif ($active_tab === 'languages') {
                    $this->render_languages_tab();
                } elseif ($active_tab === 'currency') {
                    $this->render_currency_tab();
                }
                ?>
            </div>
        </div>
        <?php
    }

}
