<?php
/**
 * Plugin Name: INFOS10 Affiliate Cards
 * Description: Create responsive affiliate product boxes with country-specific links, automatic product popups, layouts and click tracking.
 * Version: 1.6.1
 * Author: INFOS10
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class INFOS10_Product_Box {
    const POST_TYPE = 'infos10_product';
    const NONCE = 'infos10_product_box_nonce';


    public static function country_options() {
        return array(
            'AF' => 'Afghanistan',
            'AL' => 'Albania',
            'DZ' => 'Algeria',
            'AS' => 'American Samoa',
            'AD' => 'Andorra',
            'AO' => 'Angola',
            'AI' => 'Anguilla',
            'AQ' => 'Antarctica',
            'AG' => 'Antigua and Barbuda',
            'AR' => 'Argentina',
            'AM' => 'Armenia',
            'AW' => 'Aruba',
            'AU' => 'Australia',
            'AT' => 'Austria',
            'AZ' => 'Azerbaijan',
            'BS' => 'Bahamas',
            'BH' => 'Bahrain',
            'BD' => 'Bangladesh',
            'BB' => 'Barbados',
            'BY' => 'Belarus',
            'BE' => 'Belgium',
            'BZ' => 'Belize',
            'BJ' => 'Benin',
            'BM' => 'Bermuda',
            'BT' => 'Bhutan',
            'BO' => 'Bolivia, Plurinational State of',
            'BQ' => 'Bonaire, Sint Eustatius and Saba',
            'BA' => 'Bosnia and Herzegovina',
            'BW' => 'Botswana',
            'BV' => 'Bouvet Island',
            'BR' => 'Brazil',
            'IO' => 'British Indian Ocean Territory',
            'BN' => 'Brunei Darussalam',
            'BG' => 'Bulgaria',
            'BF' => 'Burkina Faso',
            'BI' => 'Burundi',
            'CV' => 'Cabo Verde',
            'KH' => 'Cambodia',
            'CM' => 'Cameroon',
            'CA' => 'Canada',
            'KY' => 'Cayman Islands',
            'CF' => 'Central African Republic',
            'TD' => 'Chad',
            'CL' => 'Chile',
            'CN' => 'China',
            'CX' => 'Christmas Island',
            'CC' => 'Cocos (Keeling) Islands',
            'CO' => 'Colombia',
            'KM' => 'Comoros',
            'CG' => 'Congo',
            'CD' => 'Congo, The Democratic Republic of the',
            'CK' => 'Cook Islands',
            'CR' => 'Costa Rica',
            'HR' => 'Croatia',
            'CU' => 'Cuba',
            'CW' => 'Curaçao',
            'CY' => 'Cyprus',
            'CZ' => 'Czechia',
            'CI' => "Côte d'Ivoire",
            'DK' => 'Denmark',
            'DJ' => 'Djibouti',
            'DM' => 'Dominica',
            'DO' => 'Dominican Republic',
            'EC' => 'Ecuador',
            'EG' => 'Egypt',
            'SV' => 'El Salvador',
            'GQ' => 'Equatorial Guinea',
            'ER' => 'Eritrea',
            'EE' => 'Estonia',
            'SZ' => 'Eswatini',
            'ET' => 'Ethiopia',
            'FK' => 'Falkland Islands (Malvinas)',
            'FO' => 'Faroe Islands',
            'FJ' => 'Fiji',
            'FI' => 'Finland',
            'FR' => 'France',
            'GF' => 'French Guiana',
            'PF' => 'French Polynesia',
            'TF' => 'French Southern Territories',
            'GA' => 'Gabon',
            'GM' => 'Gambia',
            'GE' => 'Georgia',
            'DE' => 'Germany',
            'GH' => 'Ghana',
            'GI' => 'Gibraltar',
            'GR' => 'Greece',
            'GL' => 'Greenland',
            'GD' => 'Grenada',
            'GP' => 'Guadeloupe',
            'GU' => 'Guam',
            'GT' => 'Guatemala',
            'GG' => 'Guernsey',
            'GN' => 'Guinea',
            'GW' => 'Guinea-Bissau',
            'GY' => 'Guyana',
            'HT' => 'Haiti',
            'HM' => 'Heard Island and McDonald Islands',
            'VA' => 'Holy See (Vatican City State)',
            'HN' => 'Honduras',
            'HK' => 'Hong Kong',
            'HU' => 'Hungary',
            'IS' => 'Iceland',
            'IN' => 'India',
            'ID' => 'Indonesia',
            'IR' => 'Iran, Islamic Republic of',
            'IQ' => 'Iraq',
            'IE' => 'Ireland',
            'IM' => 'Isle of Man',
            'IL' => 'Israel',
            'IT' => 'Italy',
            'JM' => 'Jamaica',
            'JP' => 'Japan',
            'JE' => 'Jersey',
            'JO' => 'Jordan',
            'KZ' => 'Kazakhstan',
            'KE' => 'Kenya',
            'KI' => 'Kiribati',
            'KP' => "Korea, Democratic People's Republic of",
            'KR' => 'Korea, Republic of',
            'KW' => 'Kuwait',
            'KG' => 'Kyrgyzstan',
            'LA' => "Lao People's Democratic Republic",
            'LV' => 'Latvia',
            'LB' => 'Lebanon',
            'LS' => 'Lesotho',
            'LR' => 'Liberia',
            'LY' => 'Libya',
            'LI' => 'Liechtenstein',
            'LT' => 'Lithuania',
            'LU' => 'Luxembourg',
            'MO' => 'Macao',
            'MG' => 'Madagascar',
            'MW' => 'Malawi',
            'MY' => 'Malaysia',
            'MV' => 'Maldives',
            'ML' => 'Mali',
            'MT' => 'Malta',
            'MH' => 'Marshall Islands',
            'MQ' => 'Martinique',
            'MR' => 'Mauritania',
            'MU' => 'Mauritius',
            'YT' => 'Mayotte',
            'MX' => 'Mexico',
            'FM' => 'Micronesia, Federated States of',
            'MD' => 'Moldova, Republic of',
            'MC' => 'Monaco',
            'MN' => 'Mongolia',
            'ME' => 'Montenegro',
            'MS' => 'Montserrat',
            'MA' => 'Morocco',
            'MZ' => 'Mozambique',
            'MM' => 'Myanmar',
            'NA' => 'Namibia',
            'NR' => 'Nauru',
            'NP' => 'Nepal',
            'NL' => 'Netherlands',
            'NC' => 'New Caledonia',
            'NZ' => 'New Zealand',
            'NI' => 'Nicaragua',
            'NE' => 'Niger',
            'NG' => 'Nigeria',
            'NU' => 'Niue',
            'NF' => 'Norfolk Island',
            'MK' => 'North Macedonia',
            'MP' => 'Northern Mariana Islands',
            'NO' => 'Norway',
            'OM' => 'Oman',
            'PK' => 'Pakistan',
            'PW' => 'Palau',
            'PS' => 'Palestine, State of',
            'PA' => 'Panama',
            'PG' => 'Papua New Guinea',
            'PY' => 'Paraguay',
            'PE' => 'Peru',
            'PH' => 'Philippines',
            'PN' => 'Pitcairn',
            'PL' => 'Poland',
            'PT' => 'Portugal',
            'PR' => 'Puerto Rico',
            'QA' => 'Qatar',
            'RO' => 'Romania',
            'RU' => 'Russian Federation',
            'RW' => 'Rwanda',
            'RE' => 'Réunion',
            'BL' => 'Saint Barthélemy',
            'SH' => 'Saint Helena, Ascension and Tristan da Cunha',
            'KN' => 'Saint Kitts and Nevis',
            'LC' => 'Saint Lucia',
            'MF' => 'Saint Martin (French part)',
            'PM' => 'Saint Pierre and Miquelon',
            'VC' => 'Saint Vincent and the Grenadines',
            'WS' => 'Samoa',
            'SM' => 'San Marino',
            'ST' => 'Sao Tome and Principe',
            'SA' => 'Saudi Arabia',
            'SN' => 'Senegal',
            'RS' => 'Serbia',
            'SC' => 'Seychelles',
            'SL' => 'Sierra Leone',
            'SG' => 'Singapore',
            'SX' => 'Sint Maarten (Dutch part)',
            'SK' => 'Slovakia',
            'SI' => 'Slovenia',
            'SB' => 'Solomon Islands',
            'SO' => 'Somalia',
            'ZA' => 'South Africa',
            'GS' => 'South Georgia and the South Sandwich Islands',
            'SS' => 'South Sudan',
            'ES' => 'Spain',
            'LK' => 'Sri Lanka',
            'SD' => 'Sudan',
            'SR' => 'Suriname',
            'SJ' => 'Svalbard and Jan Mayen',
            'SE' => 'Sweden',
            'CH' => 'Switzerland',
            'SY' => 'Syrian Arab Republic',
            'TW' => 'Taiwan, Province of China',
            'TJ' => 'Tajikistan',
            'TZ' => 'Tanzania, United Republic of',
            'TH' => 'Thailand',
            'TL' => 'Timor-Leste',
            'TG' => 'Togo',
            'TK' => 'Tokelau',
            'TO' => 'Tonga',
            'TT' => 'Trinidad and Tobago',
            'TN' => 'Tunisia',
            'TM' => 'Turkmenistan',
            'TC' => 'Turks and Caicos Islands',
            'TV' => 'Tuvalu',
            'TR' => 'Türkiye',
            'UG' => 'Uganda',
            'UA' => 'Ukraine',
            'AE' => 'United Arab Emirates',
            'GB' => 'United Kingdom',
            'US' => 'United States',
            'UM' => 'United States Minor Outlying Islands',
            'UY' => 'Uruguay',
            'UZ' => 'Uzbekistan',
            'VU' => 'Vanuatu',
            'VE' => 'Venezuela, Bolivarian Republic of',
            'VN' => 'Viet Nam',
            'VG' => 'Virgin Islands, British',
            'VI' => 'Virgin Islands, U.S.',
            'WF' => 'Wallis and Futuna',
            'EH' => 'Western Sahara',
            'YE' => 'Yemen',
            'ZM' => 'Zambia',
            'ZW' => 'Zimbabwe',
            'AX' => 'Åland Islands',
        );
    }

    public function __construct() {
        add_action( 'init', array( $this, 'register_post_type' ) );
        add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
        add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_product_meta' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
        add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'admin_columns' ) );
        add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'admin_column_content' ), 10, 2 );
        add_shortcode( 'infos10_product', array( $this, 'render_shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ) );
        add_action( 'wp_footer', array( $this, 'render_automatic_popups' ), 20 );
        add_action( 'wp_ajax_infos10_product_click', array( $this, 'track_click' ) );
        add_action( 'wp_ajax_nopriv_infos10_product_click', array( $this, 'track_click' ) );
        add_action( 'admin_menu', array( $this, 'add_plugin_settings_page' ) );
        add_action( 'admin_init', array( $this, 'register_plugin_settings' ) );
        add_action( 'init', array( $this, 'register_product_block' ) );
        add_action( 'rest_api_init', array( $this, 'register_product_rest_route' ) );
    }

    public function add_plugin_settings_page() {
        add_submenu_page( 'edit.php?post_type=' . self::POST_TYPE, 'INFOS10 Affiliate Cards Settings', 'Settings', 'manage_options', 'infos10-affiliate-cards', array( $this, 'render_plugin_settings_page' ) );
    }

    public function register_plugin_settings() {
        register_setting( 'infos10_affiliate_cards_settings', 'infos10_affiliate_cards_settings', array( $this, 'sanitize_plugin_settings' ) );
    }

    public function sanitize_plugin_settings( $input ) {
        $input = is_array( $input ) ? $input : array();
        $frequency = isset( $input['frequency'] ) ? sanitize_key( $input['frequency'] ) : '24h';
        $allowed = array( 'every', 'session', 'per_post', '24h', '3d', 'once' );
        return array(
            'frequency' => in_array( $frequency, $allowed, true ) ? $frequency : '24h',
            'all_posts' => ! empty( $input['all_posts'] ) ? 1 : 0,
            'clean_uninstall' => ! empty( $input['clean_uninstall'] ) ? 1 : 0,
        );
    }

    public function render_plugin_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $settings = get_option( 'infos10_affiliate_cards_settings', array() );
        $frequency = isset( $settings['frequency'] ) ? $settings['frequency'] : '24h';
        $all_posts = ! isset( $settings['all_posts'] ) || ! empty( $settings['all_posts'] );
        $clean = ! empty( $settings['clean_uninstall'] );
        ?>
        <div class="wrap"><h1>INFOS10 Affiliate Cards Settings</h1>
        <form method="post" action="options.php">
        <?php settings_fields( 'infos10_affiliate_cards_settings' ); ?>
        <table class="form-table" role="presentation">
        <tr><th scope="row"><label for="i10_global_frequency">Global Popup Frequency</label></th><td>
        <select id="i10_global_frequency" name="infos10_affiliate_cards_settings[frequency]">
        <option value="every" <?php selected( $frequency, 'every' ); ?>>Every Visit – one popup on each eligible page visit</option>
        <option value="session" <?php selected( $frequency, 'session' ); ?>>Once per Session – one popup per browser session</option>
        <option value="per_post" <?php selected( $frequency, 'per_post' ); ?>>Once per Post – each post can show one popup once</option>
        <option value="24h" <?php selected( $frequency, '24h' ); ?>>Once per 24 Hours – one popup site-wide</option>
        <option value="3d" <?php selected( $frequency, '3d' ); ?>>Once per 3 Days – one popup site-wide</option>
        <option value="once" <?php selected( $frequency, 'once' ); ?>>Once Only – one popup ever for this browser</option>
        </select><p class="description">The limit applies across all products and pages. Products rotate so the next eligible popup uses the next product.</p></td></tr>
        <tr><th scope="row">Popup placement</th><td><label><input type="checkbox" name="infos10_affiliate_cards_settings[all_posts]" value="1" <?php checked( $all_posts ); ?>> Allow enabled automatic popups on all posts and pages</label><p class="description">When unchecked, each product popup will only appear on the Post IDs specified in that product's settings.</p></td></tr>
        <tr><th scope="row">Clean data on uninstall</th><td><label><input type="checkbox" name="infos10_affiliate_cards_settings[clean_uninstall]" value="1" <?php checked( $clean ); ?>> Delete all INFOS10 Affiliate Cards data when the plugin is deleted</label><p class="description"><strong>Warning:</strong> this permanently deletes all product boxes, their settings and click counts. It also removes this plugin's product blocks from post content. Keep this unchecked to preserve data if you may reinstall later.</p></td></tr>
        </table><?php submit_button(); ?></form></div>
        <?php
    }

    public function register_product_rest_route() {
        register_rest_route( 'infos10/v1', '/products', array(
            'methods' => 'GET', 'permission_callback' => function() { return current_user_can( 'edit_posts' ); },
            'callback' => function( $request ) {
                $search = sanitize_text_field( $request->get_param( 'search' ) );
                $args = array( 'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC' );
                if ( $search ) { $args['s'] = $search; }
                $posts = get_posts( $args ); $out = array();
                foreach ( $posts as $post ) { $out[] = array( 'id' => $post->ID, 'title' => get_the_title( $post ), 'url' => get_permalink( $post ) ); }
                return rest_ensure_response( $out );
            }
        ) );
    }

    public function register_product_block() {
        register_block_type( 'infos10/product-box', array(
            'api_version' => 2,
            'editor_script' => 'infos10-product-box-block',
            'render_callback' => array( $this, 'render_product_block' ),
            'attributes' => array( 'productId' => array( 'type' => 'integer', 'default' => 0 ) ),
        ) );
        wp_register_script( 'infos10-product-box-block', plugins_url( 'assets/product-block.js', __FILE__ ), array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-data' ), '1.6.1', true );
        wp_localize_script( 'infos10-product-box-block', 'i10ProductBlock', array( 'restUrl' => esc_url_raw( rest_url( 'infos10/v1/products' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
    }

    public function render_product_block( $attributes ) {
        $id = isset( $attributes['productId'] ) ? absint( $attributes['productId'] ) : 0;
        if ( ! $id || self::POST_TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) { return ''; }
        return $this->render_shortcode( array( 'id' => $id ) );
    }

    public function register_post_type() {
        register_post_type( self::POST_TYPE, array(
            'labels' => array(
                'name' => 'INFOS10 Products',
                'singular_name' => 'Product Box',
                'add_new' => 'Add New Product',
                'add_new_item' => 'Add New Product Box',
                'edit_item' => 'Edit Product Box',
                'new_item' => 'New Product Box',
                'search_items' => 'Search Products',
                'not_found' => 'No product boxes found',
                'menu_name' => 'INFOS10 Products',
            ),
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_in_rest' => false,
            'exclude_from_search' => true,
            'publicly_queryable' => false,
            'has_archive' => false,
            'supports' => array( 'title' ),
            'menu_icon' => 'dashicons-cart',
        ) );
    }

    public function add_meta_boxes() {
        add_meta_box( 'infos10_product_details', 'Product Details & Design', array( $this, 'render_meta_box' ), self::POST_TYPE, 'normal', 'high' );
    }

    public function render_meta_box( $post ) {
        wp_nonce_field( self::NONCE, self::NONCE );
        $description = get_post_meta( $post->ID, '_infos10_description', true );
        $image_id = absint( get_post_meta( $post->ID, '_infos10_image_id', true ) );
        $image_alt = get_post_meta( $post->ID, '_infos10_image_alt', true );
        $url = get_post_meta( $post->ID, '_infos10_affiliate_url', true );
        $country_links = get_post_meta( $post->ID, '_infos10_country_links', true );
        $country_links = is_array( $country_links ) ? $country_links : array();
        $country_options = self::country_options();
        $button = get_post_meta( $post->ID, '_infos10_button_text', true );
        $disclosure = get_post_meta( $post->ID, '_infos10_disclosure', true );
        $layout = get_post_meta( $post->ID, '_infos10_layout', true );
        $layout = in_array( $layout, array( 'horizontal', 'compact', 'vertical' ), true ) ? $layout : 'horizontal';
        $mobile_layout = get_post_meta( $post->ID, '_infos10_mobile_layout', true );
        $mobile_layout = in_array( $mobile_layout, array( 'horizontal', 'compact', 'vertical' ), true ) ? $mobile_layout : 'compact';
        $button_color = get_post_meta( $post->ID, '_infos10_button_color', true );
        $button_color = $button_color ? $button_color : '#087f5b';
        $eyebrow = get_post_meta( $post->ID, '_infos10_eyebrow', true );
        $width_mode = get_post_meta( $post->ID, '_infos10_width_mode', true );
        $width_mode = in_array( $width_mode, array( 'auto', 'full', 'custom' ), true ) ? $width_mode : 'auto';
        $max_width = absint( get_post_meta( $post->ID, '_infos10_max_width', true ) );
        $max_width = $max_width ? min( 1200, max( 280, $max_width ) ) : 680;
        $alignment = get_post_meta( $post->ID, '_infos10_alignment', true );
        $alignment = in_array( $alignment, array( 'left', 'center', 'right' ), true ) ? $alignment : 'left';
        $track = get_post_meta( $post->ID, '_infos10_track_clicks', true );
        $track = ( '' === $track ) ? '1' : $track;
        $clicks = absint( get_post_meta( $post->ID, '_infos10_click_count', true ) );
        $popup_enabled = get_post_meta( $post->ID, '_infos10_popup_enabled', true );
        $popup_post_ids = get_post_meta( $post->ID, '_infos10_popup_post_ids', true );
        $popup_delay = get_post_meta( $post->ID, '_infos10_popup_delay', true );
        $popup_delay = ( '' === $popup_delay ) ? 10 : min( 300, absint( $popup_delay ) );
        $popup_frequency = get_post_meta( $post->ID, '_infos10_popup_frequency', true );
        $popup_frequency = in_array( $popup_frequency, array( 'every', 'session', '24h' ), true ) ? $popup_frequency : 'session';
        $popup_position = get_post_meta( $post->ID, '_infos10_popup_position', true );
        $popup_position = in_array( $popup_position, array( 'center', 'bottom-left', 'bottom-right' ), true ) ? $popup_position : 'center';
        $popup_devices = get_post_meta( $post->ID, '_infos10_popup_devices', true );
        $popup_devices = is_array( $popup_devices ) ? $popup_devices : array( 'desktop', 'tablet', 'mobile' );
        $popup_countries = get_post_meta( $post->ID, '_infos10_popup_countries', true );
        $popup_countries = is_array( $popup_countries ) ? $popup_countries : array();
        $image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';
        ?>


        <div class="i10-admin-grid">
          <div>
            <div class="i10-field">
              <label for="i10_eyebrow">Optional small heading (e.g. Recommended Product)</label>
              <input type="text" id="i10_eyebrow" name="i10_eyebrow" value="<?php echo esc_attr( $eyebrow ); ?>" placeholder="Recommended Product">
            </div>
            <div class="i10-field">
              <label for="i10_description">Product Description</label>
              <textarea id="i10_description" name="i10_description" rows="4"><?php echo esc_textarea( $description ); ?></textarea>
            </div>
            <div class="i10-field">
              <label>Product Image</label>
              <input type="hidden" id="i10_image_id" name="i10_image_id" value="<?php echo esc_attr( $image_id ); ?>">
              <img id="i10_image_preview" class="i10-image-preview" src="<?php echo esc_url( $image_url ); ?>" alt="" <?php echo $image_url ? '' : 'style="display:none"'; ?>>
              <button type="button" class="button" id="i10_select_image">Choose / Change Image</button>
              <button type="button" class="button" id="i10_remove_image">Remove Image</button>
            </div>
            <div class="i10-field">
              <label for="i10_image_alt">Image ALT Text</label>
              <input type="text" id="i10_image_alt" name="i10_image_alt" value="<?php echo esc_attr( $image_alt ); ?>" placeholder="Describe the product image">
            </div>
            <div class="i10-field">
              <label for="i10_affiliate_url">Affiliate URL</label>
              <input type="url" id="i10_affiliate_url" name="i10_affiliate_url" value="<?php echo esc_attr( $url ); ?>" placeholder="https://example.com/affiliate-link" required>
            </div>
            <div class="i10-field i10-country-links-field">
              <label>Country-Specific Affiliate Links (All Countries)</label>
              <p class="description">Add a country and its affiliate URL. Visitors will automatically receive the matching link. If no matching link exists, the main Affiliate URL above will be used.</p>
              <div id="i10_country_links_rows"><?php foreach ( $country_links as $country_code => $country_url ) : if ( ! isset( $country_options[ $country_code ] ) ) { continue; } ?>
                <div class="i10-country-row" style="display:flex;gap:8px;margin:8px 0;align-items:center">
                  <select name="i10_country_codes[]" style="width:35%"><option value="">Select country</option>
                    <?php foreach ( $country_options as $code => $name ) : ?><option value="<?php echo esc_attr( $code ); ?>" <?php selected( $country_code, $code ); ?>><?php echo esc_html( $name . ' (' . $code . ')' ); ?></option><?php endforeach; ?>
                  </select>
                  <input type="url" name="i10_country_urls[]" value="<?php echo esc_url( $country_url ); ?>" placeholder="https://example.com/affiliate-link" style="flex:1;min-width:0">
                  <button type="button" class="button i10-remove-country">Remove</button>
                </div>
              <?php endforeach; ?>
              </div>
              <button type="button" class="button" id="i10_add_country_link">+ Add Country Link</button>
              <template id="i10_country_row_template"><div class="i10-country-row" style="display:flex;gap:8px;margin:8px 0;align-items:center"><select name="i10_country_codes[]" style="width:35%"><option value="">Select country</option><?php foreach ( $country_options as $code => $name ) : ?><option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $name . ' (' . $code . ')' ); ?></option><?php endforeach; ?></select><input type="url" name="i10_country_urls[]" placeholder="https://example.com/affiliate-link" style="flex:1;min-width:0"><button type="button" class="button i10-remove-country">Remove</button></div></template>
            </div>
            <div class="i10-field">
              <label for="i10_button_text">Button Text</label>
              <input type="text" id="i10_button_text" name="i10_button_text" value="<?php echo esc_attr( $button ? $button : 'Check Price' ); ?>" placeholder="Check Price">
            </div>
            <div class="i10-field">
              <label for="i10_button_color">Button Color</label>
              <input type="color" id="i10_button_color" name="i10_button_color" value="<?php echo esc_attr( $button_color ); ?>">
            </div>
            <div class="i10-field">
              <label for="i10_layout">Desktop / Tablet Design</label>
              <select id="i10_layout" name="i10_layout">
                <option value="horizontal" <?php selected( $layout, 'horizontal' ); ?>>Horizontal – image left, details right</option>
                <option value="compact" <?php selected( $layout, 'compact' ); ?>>Compact – smaller box</option>
                <option value="vertical" <?php selected( $layout, 'vertical' ); ?>>Vertical – image above details</option>
              </select>
            </div>
            <div class="i10-field">
              <label for="i10_mobile_layout">Mobile Design</label>
              <select id="i10_mobile_layout" name="i10_mobile_layout">
                <option value="horizontal" <?php selected( $mobile_layout, 'horizontal' ); ?>>Horizontal – image left, details right</option>
                <option value="compact" <?php selected( $mobile_layout, 'compact' ); ?>>Compact – smaller box</option>
                <option value="vertical" <?php selected( $mobile_layout, 'vertical' ); ?>>Vertical – image above details</option>
              </select>
              <p class="description">Choose a separate layout for phones. Desktop / tablet keeps its own design.</p>
            </div>
            <div class="i10-field">
              <label for="i10_width_mode">Product Box Width</label>
              <select id="i10_width_mode" name="i10_width_mode">
                <option value="auto" <?php selected( $width_mode, 'auto' ); ?>>Auto – fit content</option>
                <option value="full" <?php selected( $width_mode, 'full' ); ?>>Full width</option>
                <option value="custom" <?php selected( $width_mode, 'custom' ); ?>>Custom maximum width</option>
              </select>
            </div>
            <div class="i10-field" id="i10_custom_width_field" <?php echo 'custom' !== $width_mode ? 'style="display:none"' : ''; ?>>
              <label for="i10_max_width">Maximum width (pixels)</label>
              <input type="number" min="280" max="1200" step="10" id="i10_max_width" name="i10_max_width" value="<?php echo esc_attr( $max_width ); ?>">
            </div>
            <div class="i10-field">
              <label for="i10_alignment">Box Alignment</label>
              <select id="i10_alignment" name="i10_alignment">
                <option value="left" <?php selected( $alignment, 'left' ); ?>>Left</option>
                <option value="center" <?php selected( $alignment, 'center' ); ?>>Centre</option>
                <option value="right" <?php selected( $alignment, 'right' ); ?>>Right</option>
              </select>
            </div>
            <hr><h3>Automatic Product Popup</h3>
            <div class="i10-field"><label><input type="checkbox" name="i10_popup_enabled" value="1" <?php checked( $popup_enabled, '1' ); ?>> Enable automatic popup for this product</label></div>
            <div class="i10-field"><label for="i10_popup_post_ids">Post IDs</label><input type="text" id="i10_popup_post_ids" name="i10_popup_post_ids" value="<?php echo esc_attr( $popup_post_ids ); ?>" placeholder="e.g. 123, 456, 789"><p class="description">Leave empty to show on all eligible frontend pages and posts. Enter comma-separated IDs to restrict it.</p></div>
            <div class="i10-field">
              <label for="i10_popup_country_search">Show popup in these countries</label>
              <input type="search" id="i10_popup_country_search" placeholder="Search country..." autocomplete="off" style="width:100%;max-width:420px;margin-bottom:8px">
              <div style="margin:0 0 8px;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <button type="button" class="button" id="i10_popup_country_select_all">Select All</button>
                <button type="button" class="button" id="i10_popup_country_clear_all">Clear All</button>
                <span id="i10_popup_country_count" class="description" aria-live="polite"></span>
              </div>
              <div id="i10_popup_country_list" style="width:100%;max-width:420px;max-height:230px;overflow-y:auto;border:1px solid #c3c4c7;background:#fff;padding:8px;box-sizing:border-box">
                <?php foreach ( $country_options as $code => $name ) : ?>
                  <label class="i10-popup-country-option" data-search="<?php echo esc_attr( strtolower( $name . ' ' . $code ) ); ?>" style="display:flex;align-items:center;gap:7px;font-weight:400;margin:0;padding:4px 2px">
                    <input type="checkbox" name="i10_popup_countries[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $popup_countries, true ) ); ?>>
                    <span><?php echo esc_html( $name . ' (' . $code . ')' ); ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
              <p class="description">Select one or more countries. Leave all countries unchecked to show the popup in every country. Country is detected from Cloudflare CF-IPCountry.</p>
            </div>
            <div class="i10-field"><label for="i10_popup_delay">Popup delay (seconds)</label><input type="number" min="0" max="300" id="i10_popup_delay" name="i10_popup_delay" value="<?php echo esc_attr( $popup_delay ); ?>"></div>
            <div class="i10-field"><label for="i10_popup_frequency">Display frequency</label><select id="i10_popup_frequency" name="i10_popup_frequency"><option value="every" <?php selected( $popup_frequency, 'every' ); ?>>Every page visit</option><option value="session" <?php selected( $popup_frequency, 'session' ); ?>>Once per session</option><option value="24h" <?php selected( $popup_frequency, '24h' ); ?>>Once every 24 hours</option></select></div>
            <div class="i10-field"><label for="i10_popup_position">Popup position</label><select id="i10_popup_position" name="i10_popup_position"><option value="center" <?php selected( $popup_position, 'center' ); ?>>Center</option><option value="bottom-left" <?php selected( $popup_position, 'bottom-left' ); ?>>Bottom-left</option><option value="bottom-right" <?php selected( $popup_position, 'bottom-right' ); ?>>Bottom-right</option></select></div>
            <div class="i10-field"><label>Devices</label><?php foreach ( array( 'desktop' => 'Desktop', 'tablet' => 'Tablet', 'mobile' => 'Mobile' ) as $device_key => $device_label ) : ?><label style="display:inline-block;margin-right:15px;font-weight:400"><input type="checkbox" name="i10_popup_devices[]" value="<?php echo esc_attr( $device_key ); ?>" <?php checked( in_array( $device_key, $popup_devices, true ) ); ?>> <?php echo esc_html( $device_label ); ?></label><?php endforeach; ?><p class="description">Popup includes an accessible close button and affiliate disclosure.</p></div>
            <hr>
            <div class="i10-field">
              <label><input type="checkbox" name="i10_disclosure" value="1" <?php checked( $disclosure, '1' ); ?>> Show affiliate disclosure below the product box</label>
              <label><input type="checkbox" name="i10_track_clicks" value="1" <?php checked( $track, '1' ); ?>> Track button clicks</label>
            </div>
            <p><strong>Total recorded clicks:</strong> <?php echo esc_html( number_format_i18n( $clicks ) ); ?></p>
          </div>

          <div class="i10-preview-wrap">
            <strong>Live Preview</strong>
            <div id="i10_preview_stage" class="i10-preview-stage" style="justify-content:<?php echo esc_attr( 'center' === $alignment ? 'center' : ( 'right' === $alignment ? 'flex-end' : 'flex-start' ) ); ?>">
            <div id="i10_preview" class="i10-preview-card i10-layout-<?php echo esc_attr( $layout ); ?>" style="width:<?php echo esc_attr( 'full' === $width_mode ? '100%' : ( 'custom' === $width_mode ? '100%' : 'fit-content' ) ); ?>;max-width:<?php echo esc_attr( 'custom' === $width_mode ? $max_width . 'px' : '100%' ); ?>">
              <img id="i10_preview_img" class="i10-p-image" src="<?php echo esc_url( $image_url ); ?>" alt="" <?php echo $image_url ? '' : 'style="display:none"'; ?>>
              <div class="i10-p-content">
                <small id="i10_preview_eyebrow"><?php echo esc_html( $eyebrow ); ?></small>
                <h3 class="i10-p-title" id="i10_preview_title"><?php echo esc_html( get_the_title( $post ) ? get_the_title( $post ) : 'Product Title' ); ?></h3>
                <p class="i10-p-desc" id="i10_preview_desc"><?php echo esc_html( $description ? $description : 'Your product description will appear here.' ); ?></p>
                <span class="i10-p-button" id="i10_preview_button" style="background:<?php echo esc_attr( $button_color ); ?>"><?php echo esc_html( $button ? $button : 'Check Price' ); ?></span>
              </div>
            </div>
            </div>
            <p class="description">Preview updates as you edit. Final appearance may vary slightly with your theme.</p>
          </div>
        </div>
        <?php
    }

    public function save_product_meta( $post_id ) {
        if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) { return; }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
        if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }

        $fields = array(
            '_infos10_description' => isset( $_POST['i10_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['i10_description'] ) ) : '',
            '_infos10_image_id' => isset( $_POST['i10_image_id'] ) ? absint( $_POST['i10_image_id'] ) : 0,
            '_infos10_image_alt' => isset( $_POST['i10_image_alt'] ) ? sanitize_text_field( wp_unslash( $_POST['i10_image_alt'] ) ) : '',
            '_infos10_affiliate_url' => isset( $_POST['i10_affiliate_url'] ) ? esc_url_raw( wp_unslash( $_POST['i10_affiliate_url'] ) ) : '',
            '_infos10_button_text' => isset( $_POST['i10_button_text'] ) ? sanitize_text_field( wp_unslash( $_POST['i10_button_text'] ) ) : 'Check Price',
            '_infos10_button_color' => isset( $_POST['i10_button_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['i10_button_color'] ) ) : '#087f5b',
            '_infos10_layout' => isset( $_POST['i10_layout'] ) && in_array( $_POST['i10_layout'], array( 'horizontal', 'compact', 'vertical' ), true ) ? sanitize_key( $_POST['i10_layout'] ) : 'horizontal',
            '_infos10_mobile_layout' => isset( $_POST['i10_mobile_layout'] ) && in_array( $_POST['i10_mobile_layout'], array( 'horizontal', 'compact', 'vertical' ), true ) ? sanitize_key( $_POST['i10_mobile_layout'] ) : 'compact',
            '_infos10_eyebrow' => isset( $_POST['i10_eyebrow'] ) ? sanitize_text_field( wp_unslash( $_POST['i10_eyebrow'] ) ) : '',
            '_infos10_width_mode' => isset( $_POST['i10_width_mode'] ) && in_array( $_POST['i10_width_mode'], array( 'auto', 'full', 'custom' ), true ) ? sanitize_key( $_POST['i10_width_mode'] ) : 'auto',
            '_infos10_max_width' => isset( $_POST['i10_max_width'] ) ? min( 1200, max( 280, absint( $_POST['i10_max_width'] ) ) ) : 680,
            '_infos10_alignment' => isset( $_POST['i10_alignment'] ) && in_array( $_POST['i10_alignment'], array( 'left', 'center', 'right' ), true ) ? sanitize_key( $_POST['i10_alignment'] ) : 'left',
            '_infos10_disclosure' => isset( $_POST['i10_disclosure'] ) ? '1' : '0',
            '_infos10_track_clicks' => isset( $_POST['i10_track_clicks'] ) ? '1' : '0',
        );
        $country_links = array();
        $codes = isset( $_POST['i10_country_codes'] ) ? (array) wp_unslash( $_POST['i10_country_codes'] ) : array();
        $urls  = isset( $_POST['i10_country_urls'] ) ? (array) wp_unslash( $_POST['i10_country_urls'] ) : array();
        $allowed_countries = self::country_options();
        foreach ( $codes as $index => $code ) {
            $code = strtoupper( sanitize_text_field( $code ) );
            $country_url = isset( $urls[ $index ] ) ? esc_url_raw( $urls[ $index ] ) : '';
            if ( isset( $allowed_countries[ $code ] ) && $country_url && in_array( wp_parse_url( $country_url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) {
                $country_links[ $code ] = $country_url;
            }
        }
        update_post_meta( $post_id, '_infos10_country_links', $country_links );
        $popup_devices = isset( $_POST['i10_popup_devices'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['i10_popup_devices'] ) ) : array();
        $popup_devices = array_values( array_intersect( $popup_devices, array( 'desktop', 'tablet', 'mobile' ) ) );
        $popup_post_ids = isset( $_POST['i10_popup_post_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['i10_popup_post_ids'] ) ) : '';
        $popup_post_ids = implode( ',', array_filter( array_map( 'absint', preg_split( '/[,\s]+/', $popup_post_ids ) ) ) );
        $popup_countries = isset( $_POST['i10_popup_countries'] ) ? array_map( 'strtoupper', array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['i10_popup_countries'] ) ) ) : array();
        $popup_countries = array_values( array_intersect( $popup_countries, array_keys( self::country_options() ) ) );
        update_post_meta( $post_id, '_infos10_popup_countries', $popup_countries );
        update_post_meta( $post_id, '_infos10_popup_enabled', isset( $_POST['i10_popup_enabled'] ) ? '1' : '0' );
        update_post_meta( $post_id, '_infos10_popup_post_ids', $popup_post_ids );
        update_post_meta( $post_id, '_infos10_popup_delay', isset( $_POST['i10_popup_delay'] ) ? min( 300, absint( $_POST['i10_popup_delay'] ) ) : 10 );
        $frequency = isset( $_POST['i10_popup_frequency'] ) ? sanitize_key( $_POST['i10_popup_frequency'] ) : 'session';
        update_post_meta( $post_id, '_infos10_popup_frequency', in_array( $frequency, array( 'every', 'session', '24h' ), true ) ? $frequency : 'session' );
        $position = isset( $_POST['i10_popup_position'] ) ? sanitize_key( $_POST['i10_popup_position'] ) : 'center';
        update_post_meta( $post_id, '_infos10_popup_position', in_array( $position, array( 'center', 'bottom-left', 'bottom-right' ), true ) ? $position : 'center' );
        update_post_meta( $post_id, '_infos10_popup_devices', $popup_devices );
        foreach ( $fields as $key => $value ) {
            update_post_meta( $post_id, $key, $value );
        }
    }

    public function admin_assets( $hook ) {
        $screen = get_current_screen();
        if ( ! $screen || self::POST_TYPE !== $screen->post_type ) { return; }
        wp_enqueue_media();
        wp_enqueue_style( 'infos10-affiliate-cards-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), '1.6.0' );
        $admin_js = <<<'I10ADMINJS'
jQuery(function($){
  function updatePopupCountryCount(){
    var total = $('#i10_popup_country_list input[type=checkbox]').length;
    var selected = $('#i10_popup_country_list input[type=checkbox]:checked').length;
    $('#i10_popup_country_count').text(selected + ' of ' + total + ' selected');
  }
  $('#i10_popup_country_search').on('input', function(){
    var query = String($(this).val() || '').toLowerCase().trim();
    $('#i10_popup_country_list .i10-popup-country-option').each(function(){
      var haystack = String($(this).attr('data-search') || '');
      $(this).toggle(!query || haystack.indexOf(query) !== -1);
    });
  });
  $('#i10_popup_country_select_all').on('click', function(){
    $('#i10_popup_country_list input[type=checkbox]').prop('checked', true);
    updatePopupCountryCount();
  });
  $('#i10_popup_country_clear_all').on('click', function(){
    $('#i10_popup_country_list input[type=checkbox]').prop('checked', false);
    updatePopupCountryCount();
  });
  $('#i10_popup_country_list').on('change', 'input[type=checkbox]', updatePopupCountryCount);
  updatePopupCountryCount();
  $('#i10_add_country_link').on('click', function(){
    var template = document.getElementById('i10_country_row_template');
    if (template) { $('#i10_country_links_rows').append(template.innerHTML); }
  });
  $(document).on('click', '.i10-remove-country', function(){ $(this).closest('.i10-country-row').remove(); });
  var frame;
  $('#i10_select_image').on('click', function(e){
    e.preventDefault();
    if (frame) { frame.open(); return; }
    frame = wp.media({title:'Choose Product Image', button:{text:'Use this image'}, multiple:false});
    frame.on('select', function(){
      var attachment = frame.state().get('selection').first().toJSON();
      $('#i10_image_id').val(attachment.id);
      $('#i10_image_preview, #i10_preview_img').attr('src', attachment.url).show();
      if (!$('#i10_image_alt').val()) {
        $('#i10_image_alt').val(attachment.alt || '');
      }
    });
    frame.open();
  });
  $('#i10_remove_image').on('click', function(){
    $('#i10_image_id').val('');
    $('#i10_image_preview, #i10_preview_img').attr('src', '').hide();
  });
  function updatePreview(){
    $('#i10_preview_title').text($('#title').val() || 'Product Title');
    $('#i10_preview_desc').text($('#i10_description').val() || 'Your product description will appear here.');
    $('#i10_preview_button').text($('#i10_button_text').val() || 'Check Price').css('background', $('#i10_button_color').val());
    $('#i10_preview_eyebrow').text($('#i10_eyebrow').val());
    $('#i10_preview').removeClass('i10-layout-horizontal i10-layout-compact i10-layout-vertical')
      .addClass('i10-layout-' + $('#i10_layout').val());
    var mode = $('#i10_width_mode').val();
    $('#i10_custom_width_field').toggle(mode === 'custom');
    $('#i10_preview').css({
      width: mode === 'full' ? '100%' : (mode === 'custom' ? '100%' : 'fit-content'),
      maxWidth: mode === 'custom' ? (Math.max(280, Math.min(1200, parseInt($('#i10_max_width').val(), 10) || 680)) + 'px') : '100%'
    });
    var align = $('#i10_alignment').val();
    $('#i10_preview_stage').css('justify-content', align === 'center' ? 'center' : (align === 'right' ? 'flex-end' : 'flex-start'));
  }
  $('#title, #i10_description, #i10_button_text, #i10_button_color, #i10_eyebrow, #i10_layout, #i10_width_mode, #i10_max_width, #i10_alignment')
    .on('input change', updatePreview);
  $(document).on('click', '.i10-copy-shortcode', function(){
    var button = this;
    var shortcode = button.getAttribute('data-shortcode') || '';
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(shortcode).then(function(){
        button.textContent = 'Copied';
      });
    } else {
      window.prompt('Copy shortcode:', shortcode);
    }
  });
});
I10ADMINJS;
        wp_add_inline_script( 'jquery', $admin_js );
    }

    public function admin_columns( $columns ) {
        $columns['infos10_shortcode'] = 'Shortcode';
        $columns['infos10_clicks'] = 'Clicks';
        return $columns;
    }

    public function admin_column_content( $column, $post_id ) {
        if ( 'infos10_shortcode' === $column ) {
            $shortcode = '[infos10_product id="' . absint( $post_id ) . '"]';
            echo '<code>' . esc_html( $shortcode ) . '</code> ';
            echo '<button type="button" class="button button-small i10-copy-shortcode" data-shortcode="' . esc_attr( $shortcode ) . '">Copy</button>';
        }
        if ( 'infos10_clicks' === $column ) {
            echo esc_html( number_format_i18n( absint( get_post_meta( $post_id, '_infos10_click_count', true ) ) ) );
        }
    }

    public function register_frontend_assets() {
        wp_register_style( 'infos10-affiliate-cards', plugins_url( 'assets/frontend.css', __FILE__ ), array(), '1.6.0' );
        wp_enqueue_style( 'infos10-affiliate-cards' );
        $css = '
        .infos10-product-wrap{display:flex;width:100%;margin:24px 0;box-sizing:border-box}
        .infos10-product-wrap.i10-align-left{justify-content:flex-start}
        .infos10-product-wrap.i10-align-center{justify-content:center}
        .infos10-product-wrap.i10-align-right{justify-content:flex-end}
        .infos10-product-card{display:flex;align-items:center;gap:18px;width:fit-content;max-width:100%;box-sizing:border-box;padding:14px;margin:0;background:#fff;border:1px solid #e5e7eb;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,.05)}
        .infos10-product-card.i10-width-full{width:100%}
        .infos10-product-card.i10-width-custom{width:100%}
        .infos10-product-card *{box-sizing:border-box}
        .infos10-product-card .infos10-product-image{display:block;position:relative;width:150px;min-width:150px;height:150px;overflow:hidden;border-radius:10px!important;background:#fff;isolation:isolate;flex-shrink:0}
        .infos10-product-card .infos10-product-image img{display:block!important;width:100%!important;height:100%!important;max-width:none!important;object-fit:contain!important;border:0!important;border-radius:0!important;clip-path:none!important;margin:0!important;padding:0!important}
        .infos10-product-card .infos10-product-content{flex:0 1 auto;min-width:0;max-width:520px}
        .infos10-product-card .infos10-product-eyebrow{display:block;font-size:11px;letter-spacing:.04em;text-transform:uppercase;color:#777;margin:0 0 5px}
        .infos10-product-card h3{font-size:19px;line-height:1.4;margin:0 0 9px;color:#172b24}
        .infos10-product-card p{font-size:14px;line-height:1.6;margin:0 0 13px;color:#555}
        .infos10-product-card .infos10-product-button{display:inline-block;padding:10px 20px;background:var(--i10-button-color,#087f5b);color:#fff!important;text-decoration:none!important;border-radius:6px;font-size:14px;font-weight:600;line-height:1.4}
        .infos10-product-card .infos10-product-button:hover{filter:brightness(.92);color:#fff!important}
        .infos10-product-card .infos10-affiliate-note{display:block;font-size:11px;line-height:1.5;color:#777;margin-top:9px}
        .infos10-product-card.i10-compact{gap:10px;padding:10px}
        .infos10-product-card.i10-compact .infos10-product-image{width:100px;min-width:100px;height:100px}
        .infos10-product-card.i10-compact h3{font-size:16px;margin-bottom:5px}
        .infos10-product-card.i10-compact p{font-size:12px;line-height:1.45;margin-bottom:8px}
        .infos10-product-card.i10-compact .infos10-product-button{font-size:12px;padding:8px 12px}
        .infos10-product-card.i10-vertical{display:block;text-align:center;width:fit-content;max-width:100%}
        .infos10-product-card.i10-width-full.i10-vertical,.infos10-product-card.i10-width-custom.i10-vertical{width:100%}
        .infos10-product-card.i10-vertical .infos10-product-image{width:100%;height:210px;margin:0 auto 12px;border-radius:10px!important;overflow:hidden}
        .infos10-product-card.i10-vertical .infos10-product-content{text-align:center;max-width:100%}
        @media(max-width:600px){
          .infos10-product-card{gap:12px;padding:10px;margin:0;max-width:100%}
          .infos10-product-card.i10-horizontal,.infos10-product-card.i10-compact{width:100%}
          .infos10-product-card .infos10-product-content{max-width:none;min-width:0;flex:1 1 auto}
          .infos10-product-card .infos10-product-image{width:105px;min-width:105px;height:115px}
          .infos10-product-card h3{font-size:16px;margin-bottom:6px}
          .infos10-product-card p{font-size:12px;line-height:1.5;margin-bottom:9px}
          .infos10-product-card .infos10-product-button{padding:9px 12px;font-size:12px}
          .infos10-product-card.i10-compact .infos10-product-image{width:82px;min-width:82px;height:88px}
          .infos10-product-card.i10-vertical .infos10-product-image{width:100%;height:180px}

          /* Mobile layout is independent from the desktop/tablet layout. */
          .infos10-product-card.i10-mobile-horizontal{display:flex;flex-direction:row;align-items:center;text-align:left;width:100%}
          .infos10-product-card.i10-mobile-horizontal .infos10-product-image{width:105px;min-width:105px;height:115px;margin:0}
          .infos10-product-card.i10-mobile-horizontal .infos10-product-content{flex:1 1 auto;min-width:0;text-align:left}
          .infos10-product-card.i10-mobile-compact{display:flex;flex-direction:row;align-items:center;text-align:left;width:100%;gap:10px;padding:9px}
          .infos10-product-card.i10-mobile-compact .infos10-product-image{width:82px;min-width:82px;height:88px;margin:0}
          .infos10-product-card.i10-mobile-compact .infos10-product-content{flex:1 1 auto;min-width:0;text-align:left}
          .infos10-product-card.i10-mobile-compact h3{font-size:15px;margin-bottom:5px}
          .infos10-product-card.i10-mobile-compact p{font-size:12px;line-height:1.45;margin-bottom:8px}
          .infos10-product-card.i10-mobile-compact .infos10-product-button{font-size:12px;padding:8px 11px}
          .infos10-product-card.i10-mobile-vertical{display:block;text-align:center;width:100%}
          .infos10-product-card.i10-mobile-vertical .infos10-product-image{display:block;width:100%;height:180px;min-width:0;margin:0 auto 10px;border-radius:10px!important;overflow:hidden}
          .infos10-product-card.i10-mobile-vertical .infos10-product-content{display:block;max-width:none;text-align:center!important}
        }';
        wp_add_inline_style( 'infos10-affiliate-cards', $css );
    }

    public function render_automatic_popups() {
        if ( is_admin() || is_feed() || is_preview() ) { return; }
        $products = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'menu_order date', 'order' => 'ASC', 'meta_key' => '_infos10_popup_enabled', 'meta_value' => '1' ) );
        if ( empty( $products ) ) { return; }
        $page_id = is_singular() ? get_queried_object_id() : 0;
        $items = array();
        $global_settings = get_option( 'infos10_affiliate_cards_settings', array() );
        $global_frequency = isset( $global_settings['frequency'] ) ? $global_settings['frequency'] : '24h';
        $global_all_posts = ! isset( $global_settings['all_posts'] ) || ! empty( $global_settings['all_posts'] );
        foreach ( $products as $product ) {
            $ids_raw = (string) get_post_meta( $product->ID, '_infos10_popup_post_ids', true );
            $ids = array_filter( array_map( 'absint', preg_split( '/[,\s]+/', $ids_raw ) ) );
            if ( ! $global_all_posts && ( empty( $ids ) || ! $page_id || ! in_array( $page_id, $ids, true ) ) ) { continue; }
            $popup_countries = get_post_meta( $product->ID, '_infos10_popup_countries', true );
            $popup_countries = is_array( $popup_countries ) ? $popup_countries : array();
            if ( ! empty( $popup_countries ) ) {
                $visitor_country = isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) ) : '';
                if ( ! preg_match( '/^[A-Z]{2}$/', $visitor_country ) || ! in_array( $visitor_country, $popup_countries, true ) ) { continue; }
            }
            $devices = get_post_meta( $product->ID, '_infos10_popup_devices', true );
            $devices = is_array( $devices ) ? array_values( array_intersect( $devices, array( 'desktop', 'tablet', 'mobile' ) ) ) : array( 'desktop', 'tablet', 'mobile' );
            if ( empty( $devices ) ) { continue; }
            $html = $this->render_shortcode( array( 'id' => $product->ID ) );
            if ( ! $html ) { continue; }
            // Popups always display an affiliate disclosure, regardless of the inline-box disclosure setting.
            if ( false === strpos( $html, 'infos10-affiliate-note' ) ) {
                $note = '<span class="infos10-affiliate-note">As an affiliate, we may earn a commission from qualifying purchases.</span>';
                $html = preg_replace( '/(<\/div>\s*<\/div>\s*<\/div>)\s*$/', $note . '$1', $html );
            }
            $items[] = array(
                'id' => (int) $product->ID,
                'delay' => min( 300, absint( get_post_meta( $product->ID, '_infos10_popup_delay', true ) ) ),
                'frequency' => $global_frequency,
                'position' => get_post_meta( $product->ID, '_infos10_popup_position', true ) ?: 'center',
                'devices' => $devices,
                'html' => $html,
            );
        }
        if ( empty( $items ) ) { return; }
        wp_enqueue_style( 'infos10-affiliate-cards' );
        wp_enqueue_script( 'infos10-affiliate-cards-popup' );
        ?>

        <div id="i10-auto-popup" data-global-frequency="<?php echo esc_attr( $global_frequency ); ?>" data-popup-items="<?php echo esc_attr( wp_json_encode( $items ) ); ?>" role="dialog" aria-modal="true" aria-label="Recommended product"><div class="i10-popup-panel"><button type="button" class="i10-popup-close" aria-label="Close popup">&times;</button><div class="i10-popup-content"></div></div></div>
<?php
    }

    public function track_click() {
        check_ajax_referer( 'infos10_product_click', 'nonce' );
        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        if ( ! $product_id || self::POST_TYPE !== get_post_type( $product_id ) ) {
            wp_send_json_error();
        }
        $enabled = get_post_meta( $product_id, '_infos10_track_clicks', true );
        if ( '1' !== $enabled ) {
            wp_send_json_success();
        }
        $count = absint( get_post_meta( $product_id, '_infos10_click_count', true ) );
        update_post_meta( $product_id, '_infos10_click_count', $count + 1 );
        wp_send_json_success();
    }

    public function render_shortcode( $atts ) {
        $atts = shortcode_atts( array( 'id' => 0 ), $atts, 'infos10_product' );
        $id = absint( $atts['id'] );
        if ( ! $id || self::POST_TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) { return ''; }

        $title = get_the_title( $id );
        $description = get_post_meta( $id, '_infos10_description', true );
        $image_id = absint( get_post_meta( $id, '_infos10_image_id', true ) );
        $alt = get_post_meta( $id, '_infos10_image_alt', true );
        $url = get_post_meta( $id, '_infos10_affiliate_url', true );
        $country_code = isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) ) : '';
        $country_links = get_post_meta( $id, '_infos10_country_links', true );
        if ( is_array( $country_links ) && preg_match( '/^[A-Z]{2}$/', $country_code ) && isset( $country_links[ $country_code ] ) ) {
            $url = $country_links[ $country_code ];
        }
        $button = get_post_meta( $id, '_infos10_button_text', true );
        $disclosure = get_post_meta( $id, '_infos10_disclosure', true );
        $layout = get_post_meta( $id, '_infos10_layout', true );
        $layout = in_array( $layout, array( 'horizontal', 'compact', 'vertical' ), true ) ? $layout : 'horizontal';
        $mobile_layout = get_post_meta( $id, '_infos10_mobile_layout', true );
        $mobile_layout = in_array( $mobile_layout, array( 'horizontal', 'compact', 'vertical' ), true ) ? $mobile_layout : 'compact';
        $color = get_post_meta( $id, '_infos10_button_color', true );
        $color = sanitize_hex_color( $color ) ? $color : '#087f5b';
        $eyebrow = get_post_meta( $id, '_infos10_eyebrow', true );
        $width_mode = get_post_meta( $id, '_infos10_width_mode', true );
        $width_mode = in_array( $width_mode, array( 'auto', 'full', 'custom' ), true ) ? $width_mode : 'auto';
        $max_width = absint( get_post_meta( $id, '_infos10_max_width', true ) );
        $max_width = $max_width ? min( 1200, max( 280, $max_width ) ) : 680;
        $alignment = get_post_meta( $id, '_infos10_alignment', true );
        $alignment = in_array( $alignment, array( 'left', 'center', 'right' ), true ) ? $alignment : 'left';
        $track = get_post_meta( $id, '_infos10_track_clicks', true );
        $image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'medium_large' ) : '';
        if ( ! $image_url || ! $url ) { return ''; }

        $nonce = wp_create_nonce( 'infos10_product_click' );
        ob_start();
        ?>
        <div class="infos10-product-wrap i10-align-<?php echo esc_attr( $alignment ); ?>">
        <div class="infos10-product-card i10-<?php echo esc_attr( $layout ); ?> i10-mobile-<?php echo esc_attr( $mobile_layout ); ?> i10-width-<?php echo esc_attr( $width_mode ); ?>" style="--i10-button-color:<?php echo esc_attr( $color ); ?>;<?php if ( 'custom' === $width_mode ) : ?>max-width:<?php echo esc_attr( $max_width ); ?>px;<?php endif; ?>">
          <div class="infos10-product-image">
            <img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $alt ? $alt : $title ); ?>" loading="lazy" decoding="async">
          </div>
          <div class="infos10-product-content">
            <?php if ( $eyebrow ) : ?><span class="infos10-product-eyebrow"><?php echo esc_html( $eyebrow ); ?></span><?php endif; ?>
            <h3><?php echo esc_html( $title ); ?></h3>
            <?php if ( $description ) : ?><p><?php echo esc_html( $description ); ?></p><?php endif; ?>
            <a class="infos10-product-button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="sponsored nofollow noopener noreferrer" <?php if ( '1' === $track ) : ?>data-i10-track="1" data-product-id="<?php echo esc_attr( $id ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>"<?php endif; ?>><?php echo esc_html( $button ? $button : 'Check Price' ); ?></a>
            <?php if ( '1' === $disclosure ) : ?><span class="infos10-affiliate-note">As an affiliate, we may earn a commission from qualifying purchases.</span><?php endif; ?>
          </div>
        </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

new INFOS10_Product_Box();

add_action( 'wp_enqueue_scripts', function() {
    wp_register_script( 'infos10-affiliate-cards-popup', plugins_url( 'assets/popup.js', __FILE__ ), array(), '1.6.1', true );
    wp_register_script( 'infos10-affiliate-cards-tracking', plugins_url( 'assets/tracking.js', __FILE__ ), array(), '1.6.1', true );
    wp_enqueue_script( 'infos10-affiliate-cards-tracking' );
    wp_add_inline_script( 'infos10-affiliate-cards-tracking', 'window.i10AffiliateCards = ' . wp_json_encode( array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ) ) . ';', 'before' );
} );

