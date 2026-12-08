<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Terminals
{
    public const ALPHABET = array(
        'a' => 1,
        'ā' => 2,
        'ą' => 3,
        'b' => 4,
        'c' => 5,
        'č' => 6,
        'd' => 7,
        'e' => 8,
        'ē' => 9,
        'ę' => 10,
        'ė' => 11,
        'f' => 12,
        'g' => 13,
        'ģ' => 14,
        'h' => 15,
        'i' => 16,
        'ī' => 17,
        'į' => 18,
        'j' => 19,
        'k' => 20,
        'ķ' => 21,
        'l' => 22,
        'ļ' => 23,
        'm' => 24,
        'n' => 25,
        'ņ' => 26,
        'o' => 27,
        'p' => 28,
        'r' => 29,
        's' => 30,
        'š' => 31,
        't' => 32,
        'u' => 33,
        'ų' => 34,
        'ū' => 35,
        'v' => 36,
        'z' => 37,
        'ž' => 38,
    );

    /* File cache for faster repeated file access */
    private static $countries_file;
    private static $terminals_file_lt;
    private static $terminals_file_lv;
    private static $post_file_lv;
    private static $post_file_lt;
    private static $terminals_file2;
    private static $ext_terminals_file;

    public static function pasts_express_add_terminal_to_session()
    {
        if (!check_ajax_referer('pasts_express_terminal_session_nonce', 'security', false)) {
            wp_send_json_error(array('message' => esc_html__('Invalid nonce', 'pasts-expresspasts')), 403);
        }

        $terminal_id = isset($_POST['terminal_id']) ? sanitize_text_field(wp_unslash($_POST['terminal_id'])) : '';
        if ($terminal_id !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $terminal_id)) {
            WC()->session->set('post_terminal_id', $terminal_id);
            wp_send_json_success();
        }

        wp_send_json_error(array('message' => esc_html__('Invalid terminal id', 'pasts-expresspasts')), 400);
    }

    public static function get_terminals_list($get_list)
    {
        if ($get_list === 'post') {
            $terminals = self::read_terminals_file1();
        } else {
            $terminals = self::read_terminals_file();
        }

        $grouped_options = array();
        if (is_array($terminals)) {
            foreach ($terminals as $c => $ct) {
                $country = mb_strtoupper($c);
                foreach ($ct as $terminal) {
                    if (isset($terminal['area'])) { // CircleK and LV Post Customer Service Locations and terminals
                        $nov = ($terminal['area'] !== 'NULL') ? $terminal['area'] : $terminal['city'];
                    } elseif (!empty($terminal['city'])) { //LT terminals
                        $nov = $terminal['city'];
                    } else { //LT Post Customer Service Locations
                        $nov = '';
                    }

                    $title = $terminal['title'] ?? $terminal['label'] ?? $terminal['name'] ?? '';
                    if (isset($terminal['postal_code'])) { // format LT terminals
                        if (isset($terminal['city'])) {
                            $title = $terminal['city'] . ' - ' . $title;
                        }
                        $title .= ', ' . $terminal['street'];
                        $title .= ', ' . $terminal['postal_code'];
                    }

                    $id = $terminal['id'] ?? $terminal['code'];

                    $grouped_options[$country][$nov][$id] = $title;
                }
            }
        }

        if ($get_list !== 'post') {
            $ext_terminals = self::read_ext_terminals_file();

            if (is_array($ext_terminals)) {
                foreach ($ext_terminals as $terminal) {
                    if (!isset($terminal['country'])) {
                        continue;
                    }
                    $country = mb_strtoupper($terminal['country']);
                    $nov = $terminal['city'] ?? '';

                    $title = '';
                    if (!empty($nov)) {
                        $title .= $nov;
                    }
                    if (isset($terminal['title'])) {
                        if (empty($title)) {
                            $title .= $terminal['title'];
                        } else {
                            $title .= ' - ' . $terminal['title'];
                        }
                    }
                    if (isset($terminal['address'])) {
                        if (empty($title)) {
                            $title .= $terminal['address'];
                        } else {
                            $title .= ' - ' . $terminal['address'];
                        }
                    }
                    if (isset($terminal['zipcode'])) {
                        $title .= ', ' . $terminal['zipcode'];
                    }
                    if (isset($terminal['type'])) {
                        $title .= ' (' . $terminal['type'] . ')';
                    }

                    $id = $terminal['id'] ?? $terminal['code'];

                    $grouped_options[$country][$nov][$id] = $title;
                }
            }
        }

        return self::sort_terminals_list($grouped_options);
    }

    public static function get_terminals_list_single($country = 'ALL', $get_list = 'terminals')
    {
        $terminals_list = array();

        if ($get_list === 'post') {
            if ($country === 'LV') {
                $terminal = self::read_terminals_file1();
                $terminals = $terminal['lv'];
            }
            if ($country == 'LT') {
                $terminal = self::read_terminals_file1();
                $terminals = $terminal['lt'];
            }
        } elseif ($get_list === 'terminals') {
            if ($country === 'LV') {
                $terminal = self::read_terminals_file();
                $terminals = $terminal['lv'];
            }

            $ext_terminals = self::read_ext_terminals_file();
            if (is_array($ext_terminals)) {
                $ext_terminals = array_filter($ext_terminals, function ($terminal) use ($country) {
                    return isset($terminal['country']) && mb_strtoupper($terminal['country']) === $country;
                });

                $terminals = array_merge($terminals ?? array(), $ext_terminals);
            }
        }

        $is_post = $get_list === 'post';

        if (is_array($terminals ?? null)) {
            usort($terminals, 'Pasts_Express_Terminals::compare_terminals');

            foreach ($terminals as $terminal) {
                $address = $terminal['address'] ?? '';
                $location = $terminal['location'] ?? '';

                if ($is_post) {
                    $title = $terminal['label'] ?? '';
                } else {
                    $title = $terminal['name'] ?? '';
                }

                if (!empty($address)) {
                    $title .= ' - ' . $address;
                }

                if (!empty($location) && $location === 'T/C telpās') {
                    $title .= ' - ' . $location;
                }

                if ($is_post && $country === 'LT') {
                    if (!empty($terminal['area'])) {
                        $title = $terminal['area'] . ' - ' . $title;
                    }
                }

                // regular LT terminals
                if (!$is_post && !isset($terminal['id']) || substr($terminal['id'], 0, 4) !== 'ext_') {
                    if ($country === 'LT') {
                        if (!empty($terminal['postal_code'])) {
                            if (!empty($terminal['city'])) {
                                $title = $terminal['city'] . ' - ' . $title;
                            }
                            $title .= ', ' . $terminal['street'];
                            $title .= ', ' . $terminal['postal_code'];
                        }
                    }
                }

                // External terminals
                if (!$is_post && isset($terminal['id']) && substr($terminal['id'], 0, 4) === 'ext_') {
                    if (!empty($terminal['city'])) {
                        $title = $terminal['city'] . ' - ' . $title;
                    }
                    if (!empty($terminal['zipcode'])) {
                        $title .= ', ' . $terminal['zipcode'];
                    }
                }

                $terminal['label'] = $title;
                $terminals_list[] = $terminal;
            }
        }

        return $terminals_list;
    }


    public static function get_terminal_area($terminal)
    {
        if (!empty($terminal['city'])) {
            return $terminal['city'];
        }
        if (!empty($terminal['area'])) {
            return $terminal['area'];
        }
        return null;
    }

    public static function compare_terminals($a, $b)
    {
        $area_a = self::get_terminal_area($a);
        $area_b = self::get_terminal_area($b);
        if (!isset($area_a) || !isset($area_b)) {
            return 0;
        }

        $area_a = mb_strtolower($area_a);
        $area_b = mb_strtolower($area_b);

        if ($area_a == $area_b) {
            return 0;
        }

        for ($i = 0; $i <= strlen($area_a) || $i <= strlen($area_b); $i++) {
            $character_a = mb_substr($area_a, $i, 1);
            $character_b = mb_substr($area_b, $i, 1);
            if ($character_a === '' || !isset(self::ALPHABET[$character_a])) {
                return 0;
            }
            if ($character_b === '' || !isset(self::ALPHABET[$character_b])) {
                return 0;
            }
            if (self::ALPHABET[$character_a] === self::ALPHABET[$character_b]) {
                continue;
            }
            if (self::ALPHABET[$character_a] < self::ALPHABET[$character_b]) {
                return -1;
            } else {
                return 1;
            }
        }

        return 0;
    }

    public static function get_terminals_options($selected = '', $country = 'ALL', $get_list = 'terminals')
    {
        if ($get_list === 'post') {
            $terminals = self::read_terminals_file1();
            if ($country === 'LV') {
                $terminals = $terminals['lv'];
            } elseif ($country == 'LT') {
                $terminals = $terminals['lt'];
            }

            $list_options = array(
                'list'         => 'post',
                'type'         => 1,
                'txt_select'   => __('Select Post Customer Service Location', 'pasts-expresspasts'),
                'txt_show_map' => __('Show Post Customer Service Locations map', 'pasts-expresspasts'),
            );
        } elseif ($get_list === 'terminals') {
            if ($country === 'LV') {
                $terminals = self::read_terminals_file();
                $terminals = $terminals['lv'];
            }

            $ext_terminals = self::read_ext_terminals_file();
            if (is_array($ext_terminals)) {
                $ext_terminals = array_filter($ext_terminals, function ($terminal) use ($country) {
                    return isset($terminal['country']) && mb_strtoupper($terminal['country']) === $country;
                });

                $terminals = array_merge($terminals ?? array(), $ext_terminals);
            }

            $list_options = array(
                'list'         => 'terminal',
                'type'         => 0,
                'txt_select'   => __('Select parcel terminal', 'pasts-expresspasts'),
                'txt_show_map' => __('Show parcel terminals map', 'pasts-expresspasts'),
            );
        } else {
            return '';
        }

        $parcel_terminals = '';
        if (is_array($terminals ?? null)) {
            usort($terminals, 'Pasts_Express_Terminals::compare_terminals');

            $grouped_options = array();
            foreach ($terminals as $terminal) {
                if (isset($terminal['id']) && substr($terminal['id'], 0, 4) === 'ext_') {
                    $id = $terminal['id'];

                    if (isset($terminal['city'])) {
                        $city = $terminal['city'] !== 'NULL' ? $terminal['city'] : null;
                    }

                    $title = '';
                    if (isset($city)) {
                        $title .= $city;
                    }
                    if (isset($terminal['title'])) {
                        if (empty($title)) {
                            $title .= $terminal['title'];
                        } else {
                            $title .= ' - ' . $terminal['title'];
                        }
                    }
                    if (isset($terminal['address'])) {
                        if (empty($title)) {
                            $title .= $terminal['address'];
                        } else {
                            $title .= ' - ' . $terminal['address'];
                        }
                    }
                    if (isset($terminal['zipcode'])) {
                        $title .= ', ' . $terminal['zipcode'];
                    }
                    if (isset($terminal['type'])) {
                        $title .= ' (' . $terminal['type'] . ')';
                    }
                    if (!empty($terminal['additional_information']) && !in_array($terminal['additional_information'], array('Komentaras EN', 'en', 'EN'))) {
                        $title .= ' (' . trim(trim($terminal['additional_information']), '-') . ')';
                    }

                    if (isset($city)) {
                        $grouped_options[(string)$city][(string)$id] = $title;
                    } else {
                        $grouped_options[(string)$id] = $title;
                    }
                } elseif (isset($terminal['city'])) {
                    $code = $terminal['code'] ?? '';
                    $pcode = $terminal['postal_code'] ?? '';
                    $address = $terminal['address'] ?? '';
                    if ((strpos($code, $country) === false && strpos($pcode, $country) === false && strpos($address, $country) === false) && $country != "ALL") {
                        continue;
                    }

                    if (!isset($grouped_options[$terminal['city']])) $grouped_options[(string)$terminal['city']] = array();
                    if (isset($terminal['additional_information'])) {
                        $label = $terminal['address'] . '(' . $terminal['additional_information'] . ')';
                    } else {
                        $label = $terminal['title'] ?? $terminal['label'] ?? $terminal['name'] ?? '';
                    }

                    $id = $terminal['id'] ?? $terminal['code'];
                    $grouped_options[(string)$terminal['city']][(string)$id] = $label;
                } else {
                    if (!isset($terminal['title']) && !isset($terminal['additional_information'])) {
                        $label = $terminal['label'];
                    }
                    $id = $terminal['id'] ?? $terminal['code'];

                    $grouped_options[(string)$id] = $label ?? $terminal['address'];
                }
            }

            if (!empty($grouped_options)) {
                $counter = 0;
                foreach ($grouped_options as $city => $locs) {
                    if (is_array($locs)) {
                        $parcel_terminals .= '<optgroup data-id="' . esc_attr((string)$counter) . '" label="' . esc_attr((string)$city) . '">';

                        foreach ($locs as $key => $loc) {
                            $parcel_terminals .= '<option value="' . esc_attr((string)$key) . '" ' . selected((string)$key, (string)$selected, false) . '>' . esc_html((string)$loc) . '</option>';
                        }

                        $parcel_terminals .= '</optgroup>';
                    } else {
                        $parcel_terminals .= '<option value="' . esc_attr((string)$city) . '" ' . selected((string)$city, (string)$selected, false) . '>' . esc_html((string)$locs) . '</option>';
                    }
                    $counter++;
                }
            }
        }
        $nonce = wp_create_nonce('pasts_express_terminals_json_nonce');
        $post_settings = get_option(Pasts_Express_Core::get_configs('settings_key'));
        $parcel_terminals = '<option value="">' . esc_html($list_options['txt_select']) . '</option>' . $parcel_terminals;
        $set_autoselect = (isset($post_settings['auto_select'])) ? $post_settings['auto_select'] : 'yes';

        $script = "<script style='display:none;'>
            var postTerminals = JSON.stringify(" . wp_json_encode(self::get_terminals_for_map($country, $get_list)) . ");
            var post_current_country = " . wp_json_encode((string)$country) . ";
            var postSettings = {
            auto_select:" . wp_json_encode((string)$set_autoselect) . "
            };
            
            var post_type = " . wp_json_encode((string)$get_list) . ";
            var post_current_terminal = " . wp_json_encode((string)$selected) . ";
            jQuery('document').ready(function($){        
            $('.post_terminal').post();
            $(document).trigger('post.checkpostcode');
            });
        </script>";

        $button = '';

        return '<div class="terminal-container"><select class="post_terminal" name="post_terminal">' . $parcel_terminals . '</select>
      ' . $button . ' </div>' . $script;
    }

    public static function get_terminals_for_map($country = 'LV', $get_list = 'terminals')
    {
        if ($get_list === 'post') {
            if ($country === 'LV') {
                $terminal = self::read_terminals_file1();
                $terminals = $terminal['lv'];
            }
            if ($country == 'LT') {
                $terminal = self::read_terminals_file1();
                $terminals = $terminal['lt'];
            }
        } elseif ($get_list === 'terminals') {
            if ($country === 'LV') {
                $terminal = self::read_terminals_file();
                $terminals = $terminal['lv'];
            }

            $ext_terminals = self::read_ext_terminals_file();
            if (is_array($ext_terminals)) {
                $ext_terminals = array_filter($ext_terminals, function ($terminal) use ($country) {
                    return isset($terminal['country']) && mb_strtoupper($terminal['country']) === $country;
                });

                $terminals = array_merge($terminals ?? array(), $ext_terminals);
            }
        }

        $terminalsList = array();
        if (is_array($terminals ?? null)) {
            usort($terminals, 'Pasts_Express_Terminals::compare_terminals');

            foreach ($terminals as $terminal) {
                $title = '';
                if (!empty($terminal['name'])) {
                    $title .= $terminal['name'];
                }
                if (!empty($terminal['address'])) {
                    if (!empty($title)) {
                        $title .= ' - ' . $terminal['address'];
                    } else {
                        $title .= $terminal['address'];
                    }
                }
                if (!empty($terminal['location']) && $terminal['location'] === 'T/C telpās') {
                    $title .= ' - (' . $terminal['location'] . ')';
                }
                if (in_array($country, ['LT', 'EE']) && !empty($terminal['zipcode'])) {
                    $title .= ', ' . $terminal['zipcode'];
                }

                $lat = $terminal['lat'] ?? 1;
                $long = $terminal['long'] ?? 1;
                $zipcode = $terminal['zipcode'] ?? $terminal['postal_code'] ?? '';
                $area = $terminal['area'] ?? '';
                $city = $terminal['city'] ?? '';
                $id = $terminal['id'] ?? $terminal['code'] ?? '';

                $terminalsList[] = array($title, $lat, $long, $zipcode, $area, $city, '', $id);
            }
        }

        return $terminalsList;
    }


    public static function get_terminal_name($terminal_code, $shipping_method_id, $country)
    {
        $terminals = self::read_terminals_file();
        if ($shipping_method_id === 'post_pt') {
            if ($country == 'LV') {
                $terminals = self::read_terminals_file_lv();
            } else {
                $terminals = self::read_terminals_file_lt();
            }

            $ext_terminals = self::read_ext_terminals_file();
            if (is_array($ext_terminals)) {
                $ext_terminals = array_filter($ext_terminals, function ($terminal) use ($country) {
                    return isset($terminal['country']) && mb_strtoupper($terminal['country']) === $country;
                });

                $terminals = array_merge($terminals ?? array(), $ext_terminals);
            }
        }
        if ($shipping_method_id === 'post_po') {
            if ($country == 'LV') {
                $terminals = self::read_post_file_lv();
            } else {
                $terminals = self::read_post_file_lt();
            }
        }
        if ($shipping_method_id === 'post_ck') {
            $terminals = self::read_terminals_file2();
        }

        if (is_array($terminals)) {
            foreach ($terminals as $terminal) {
                $id = $terminal['id'] ?? $terminal['code'];
                if ($id == $terminal_code) {
                    if (isset($terminal['city'])) {
                        $city = $terminal['city'] !== 'NULL' ? $terminal['city'] : '';
                    } else {
                        $city = '';
                    }

                    // Format external terminals
                    if (isset($terminal['id']) && substr($terminal['id'], 0, 4) === 'ext_') {
                        $title = '';
                        if (!empty($city)) {
                            $title .= $city;
                        }
                        if (isset($terminal['title'])) {
                            if (empty($title)) {
                                $title .= $terminal['title'];
                            } else {
                                $title .= ' - ' . $terminal['title'];
                            }
                        }
                        if (isset($terminal['address'])) {
                            if (empty($title)) {
                                $title .= $terminal['address'];
                            } else {
                                $title .= ' - ' . $terminal['address'];
                            }
                        }
                        if (isset($terminal['zipcode'])) {
                            $title .= ', ' . $terminal['zipcode'];
                        }
                        if (isset($terminal['type'])) {
                            $title .= ' (' . $terminal['type'] . ')';
                        }
                        if (!empty($terminal['additional_information']) && !in_array($terminal['additional_information'], array('Komentaras EN', 'en', 'EN'))) {
                            $title .= ' (' . trim(trim($terminal['additional_information']), '-') . ')';
                        }
                    } else {
                        // Format post terminals
                        $postal_code = $terminal['postal_code'] ?? '';
                        $code = $terminal['code'] ?? 0;
                        $title = $terminal['title'] ?? $terminal['label'] ?? $terminal['name'] ?? '';
                        if ($country == 'LT' && ($code > 1000 || substr($postal_code, 0, 2) === 'LT')) {
                            if (isset($terminal['postal_code'])) { // format LT terminals
                                if (isset($terminal['city'])) {
                                    $title = $terminal['city'] . ' - ' . $title;
                                }
                                $title .= ', ' . $terminal['street'];
                                $title .= ', ' . $terminal['postal_code'];
                            }
                        } else {
                            $additional_information = array();
                            foreach (array('additional_information', 'business_place', 'comments') as $info_type) {
                                if (!empty($terminal[$info_type])) {
                                    $info_value = trim(trim($terminal[$info_type]), '-');
                                    if (!empty($info_value)) {
                                        $additional_information[] = $info_value;
                                    }
                                }
                            }
                            if (!empty($additional_information)) {
                                $title .= ' (' . implode(', ', $additional_information) . ')';
                            }
                        }
                    }
                    return $title;
                }
            }
        }
        return false;
    }

    public static function get_terminal_address($order)
    {
        $configs_meta = Pasts_Express_Core::get_configs('meta_keys');
        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() || $order instanceof WC_Order) {
            $shipping_method_id = $order->get_meta('_pasts_express_method');
            $terminal_id = $order->get_meta($configs_meta['terminal_id']);
        } else {
            $shipping_method_id = get_post_meta($order->get_id(), '_pasts_express_method', true);
            $terminal_id = get_post_meta($order->get_id(), $configs_meta['terminal_id'], true);
        }

        $country = $order->get_shipping_country();
        if (empty($country)) {
            $country = $order->get_billing_country();
        }
        $country = mb_strtoupper($country);
        $terminal_name = self::get_terminal_name($terminal_id, $shipping_method_id, $country);
        if (!$terminal_name) {
            $terminal_name = __('Location not found!!!', 'pasts-expresspasts');
        }

        return $terminal_name;
    }

    public static function terminals_modal()
    {
        return '
    <div id="PostModal" class="modal">
        <div class="pasts-express-modal-content">
            <div class="pasts-express-modal-header">
            <span class="close" id="terminalsModal">&times;</span>
            <h5 id="post_modal_title" style="display: inline">' . __('Pasts parcel lockers', 'pasts-expresspasts') . '</h5>
            </div>
            <div class="pasts-express-modal-body" style="/*overflow: hidden;*/">
                <div class="pasts-express-search-bar" >
                    <h4 id="post_modal_search" style="margin-top: 0;">' . __('Parcel terminals addresses', 'pasts-expresspasts') . '</h4>
                    <div id="post-search">
                    <form>
                    <input type = "text" placeholder = "' . __('Enter postcode', 'pasts-expresspasts') . '"/>
                    <button type = "submit" id="map-search-button"></button>
                    </form>                    
                    <div class="pasts-express-autocomplete scrollbar" style = "display:none;"><ul></ul></div>
                    </div>
                    <div class = "pasts-express-back-to-list" style = "display:none;">' . __('Back', 'pasts-expresspasts') . '</div>
                    <div class="found_terminals1 scrollbar" id="style-8">
                      <ul>
                      
                      </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>';
    }

    public static function check_terminals_json_file()
    {
        if (!Pasts_Express_Uploads_Files::file_exists('terminals', 'countries.json', PASTS_EXPRESS_DIR . 'countries.json')) {
            Pasts_Express_Cronjob::pasts_express_generate_locations_file();
        }
    }

    public static function pasts_express_get_terminals_json()
    {
        $nonce = sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'pasts_express_terminals_json_nonce')) {
            wp_send_json_error(array('message' => esc_html__('Not allowed', 'pasts-expresspasts')), 403);
        }

        $term = sanitize_text_field(wp_unslash($_REQUEST['q'] ?? ''));
        $country = sanitize_text_field(wp_unslash($_REQUEST['country'] ?? 'ALL'));
        $terminals_json = self::generate_terminals_json($term, $country);
        wp_send_json($terminals_json);
    }

    public static function read_countries_file()
    {
        if (isset(self::$countries_file)) {
            return self::$countries_file;
        }

        $countries_list = Pasts_Express_Uploads_Files::read_json_file('terminals', 'countries.json', PASTS_EXPRESS_DIR . 'countries.json');
        $normalized_countries = array();

        if (is_array($countries_list)) {
            foreach ($countries_list as $country) {
                if (!is_array($country)) {
                    continue;
                }
                $normalized_countries[] = $country;
            }
        }

        usort($normalized_countries, static function ($country_a, $country_b) {
            $title_a = isset($country_a['title_en']) ? (string) $country_a['title_en'] : '';
            $title_b = isset($country_b['title_en']) ? (string) $country_b['title_en'] : '';
            return strcasecmp($title_a, $title_b);
        });

        self::$countries_file = $normalized_countries;
        return $normalized_countries;
    }

    public static function read_terminals_file_lv()
    {
        if (isset(self::$terminals_file_lv)) {
            return self::$terminals_file_lv;
        }

        $terminals_list = Pasts_Express_Uploads_Files::read_json_file('terminals', 'locations.json', PASTS_EXPRESS_DIR . 'locations.json');
        self::$terminals_file_lv = $terminals_list;
        return $terminals_list;
    }

    public static function read_terminals_file_lt()
    {
        if (isset(self::$terminals_file_lt)) {
            return self::$terminals_file_lt;
        }

        $terminals_list = Pasts_Express_Uploads_Files::read_json_file('terminals', 'locations_lt.json', PASTS_EXPRESS_DIR . 'locations_lt.json');
        self::$terminals_file_lt = $terminals_list;
        return $terminals_list;
    }

    public static function read_post_file_lv()
    {
        if (isset(self::$post_file_lv)) {
            return self::$post_file_lv;
        }

        $terminals_list = Pasts_Express_Uploads_Files::read_json_file('terminals', 'locations_office.json', PASTS_EXPRESS_DIR . 'locations_office.json');
        self::$post_file_lv = $terminals_list;
        return $terminals_list;
    }

    public static function read_post_file_lt()
    {
        if (isset(self::$post_file_lt)) {
            return self::$post_file_lt;
        }

        $terminals_list = Pasts_Express_Uploads_Files::read_json_file('terminals', 'locations_office_lt.json', PASTS_EXPRESS_DIR . 'locations_office_lt.json');
        self::$post_file_lt = $terminals_list;
        return $terminals_list;
    }

    public static function read_terminals_file()
    {
        return array_merge(array('lv' => self::read_terminals_file_lv()));
    }

    public static function read_terminals_file1()
    {
        return array_merge(array('lv' => self::read_post_file_lv()), array('lt' => self::read_post_file_lt()));
    }

    public static function read_terminals_file2()
    {
        if (isset(self::$terminals_file2)) {
            return self::$terminals_file2;
        }

        $terminals_list = Pasts_Express_Uploads_Files::read_json_file('terminals', 'circle_locations.json', PASTS_EXPRESS_DIR . 'circle_locations.json');
        self::$terminals_file2 = $terminals_list;
        return $terminals_list;
    }

    public static function read_ext_terminals_file()
    {
        if (isset(self::$ext_terminals_file)) {
            return self::$ext_terminals_file;
        }

        $terminals_list = Pasts_Express_Uploads_Files::read_json_file('terminals', 'ext_locations.json', PASTS_EXPRESS_DIR . 'ext_locations.json');
        foreach ($terminals_list as $key => $terminal) {
            if (!isset($terminal['id'])) {
                unset($terminals_list[$key]);
                continue;
            }
            $terminals_list[$key]['id'] = 'ext_' . $terminal['id'];
        }
        self::$ext_terminals_file = $terminals_list;
        return $terminals_list;
    }

    private static function generate_terminals_json($term = "", $country = "ALL", $get_list = 'terminal')
    {
        $c_p = false;
        if (strlen($term) >= 4 && strlen($term)) {
            $c_p = self::search_postcode($term, $country);
        }
        if (in_array($country, array('LT', 'EE'))) {
            $terminals = self::read_ext_terminals_file();
        } else {
            $terminals = self::read_terminals_file();
        }
        $parcel_terminals = array();

        if (is_array($terminals)) {
            $grouped_options = array();
            foreach ($terminals as $terminal) {
                if (
                    strpos($terminal['code'] ?? '', $country) === false
                    && strpos($terminal['postal_code'] ?? '', $country) === false
                    && ($terminal['country'] ?? '') !== $country
                    && $country !== "ALL"
                ) {
                    continue;
                }

                if (!isset($grouped_options[$terminal['region']])) $grouped_options[(string)$terminal['area']] = array();
                $grouped_options[(string)$terminal['region']][(string)$terminal['zipcode']] = $terminal;
            }
            foreach ($grouped_options as $city => $locs) {
                $group = array("text" => $city, "children" => array());
                $group_distance = false;
                foreach ($locs as $key => $loc) {
                    if ($term != "" && !$c_p && stripos($loc['label'], $term) !== false) {
                        $group['children'][] = array("id" => $key, "text" => $loc['label'], "distance" => 0);
                    } elseif (is_array($c_p)) {
                        $distance = self::calc_distance($c_p[0], $c_p[1], $loc['Y_COORDINATE'], $loc['X_COORDINATE']);
                        $group['children'][] = array("id" => $key, "text" => $loc['label'], "distance" => $distance);
                        if (!$group_distance || $group_distance > $distance) {
                            $group_distance = $distance;
                        }
                    } elseif ($term == "") {
                        $group['children'][] = array("id" => $key, "text" => $loc['label'], "distance" => 0);
                    }
                }
                $group['distance'] = $group_distance;
                if (count($group['children']) && $c_p == false) {
                    $parcel_terminals[] = $group;
                } elseif (count($group['children'])) {
                    $parcel_terminals = array_merge($parcel_terminals, $group['children']);
                }
            }
        }
        if ($c_p != false) {
            usort($parcel_terminals, function ($a, $b) {
                return $b['distance'] > $a['distance'] ? -1 : 1;
            });
            return array_slice($parcel_terminals, 0, 8);
        }
        return $parcel_terminals;
    }

    private static function search_postcode($postcode, $country)
    {
        if ($postcode == "") return false;
        $postcode = urlencode($postcode);
        $response = wp_remote_get("https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/findAddressCandidates?singleLine=" . $postcode . "," . $country . "&category=&outFields=Postal&maxLocations=1&forStorage=false&f=pjson");
        if (is_wp_error($response)) {
            return false;
        }
        $data = wp_remote_retrieve_body($response);
        if ($data) {
            $data = json_decode($data);
        } else {
            return false;
        }
        if (isset($data->candidates) && count($data->candidates)) {
            if ($data->candidates[0]->score > 90) {
                return array($data->candidates[0]->location->y, $data->candidates[0]->location->x);
            }
        }
        return false;
    }

    private static function calc_distance($latitudeFrom, $longitudeFrom, $latitudeTo, $longitudeTo, $earthRadius = 6371000)
    {
        // convert from degrees to radians
        $latFrom = deg2rad($latitudeFrom);
        $lonFrom = deg2rad($longitudeFrom);
        $latTo = deg2rad($latitudeTo);
        $lonTo = deg2rad($longitudeTo);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)));

        return round($angle * $earthRadius / 1000, 2);
    }

    private static function sort_terminals_list($list)
    {
        $sorted_list = array();
        foreach ($list as $key => $elem) {
            ksort($elem);
            $sorted_list[$key] = $elem;
        }

        return $sorted_list;
    }
}
